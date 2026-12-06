<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cache/advancedCache.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

include __DIR__ . '/wpc-shim.php';

include_once __DIR__ . '/wpc-fs.php';
if (!function_exists('wpc_crit_keep_stores') && is_file(__DIR__ . '/wpc-keep.php')) {
    include_once __DIR__ . '/wpc-keep.php';
}
define('WPS_IC_CACHE', WP_CONTENT_DIR . '/cache/wp-cio/');



if (!function_exists('wpc_edge_swr')) {
    
    
    function wpc_edge_swr()
    {
        try {
            return max(0, (int) apply_filters('wpc_html_swr', 0));
        } catch (\Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('wpc_cc_freshness')) {
    function wpc_cc_freshness($maxAge, $sMaxAge, $swr)
    {
        $cc = 'public, max-age=' . (int) $maxAge;
        if ((int) $sMaxAge > 0) {
            return $cc . ', s-maxage=' . (int) $sMaxAge . ', stale-while-revalidate=86400';
        }
        return $cc . ((int) $swr > 0 ? ', stale-while-revalidate=' . (int) $swr : ', must-revalidate');
    }
}

if (!function_exists('wpc_stale_serve_plan')) {
    function wpc_stale_serve_plan($dir, $prefix = '')
    {
        try {
            $dir = rtrim((string) $dir, '/') . '/';
            if (!@is_file($dir . $prefix . 'index.html') && !@is_file($dir . $prefix . 'index.html_gzip')) {
                $stale_mtime = 0;
                foreach (['stale.html_gzip', 'stale.html'] as $stale_file) {
                    $stale_file_mtime = (int) @filemtime($dir . $prefix . $stale_file);
                    if ($stale_file_mtime > $stale_mtime) {
                        $stale_mtime = $stale_file_mtime;
                    }
                }
                if ($stale_mtime > 0) {
                    $stale_max_age = defined('WPC_STALE_SERVE_MAX') ? (int) WPC_STALE_SERVE_MAX : 86400;
                    if ($stale_max_age > 0 && (time() - $stale_mtime) > $stale_max_age) {
                        return 'miss';
                    }
                    $stale_rewarm_file = $dir . $prefix . 'wpc-rewarm43.txt';
                    $stale_rewarm_count = (@is_file($stale_rewarm_file) && (int) @filemtime($stale_rewarm_file) >= $stale_mtime) ? (int) @file_get_contents($stale_rewarm_file) : 0;
                    if ($stale_rewarm_count >= 4) {
                        return 'miss';
                    }
                    return wpc_stale_assets_ok($dir, $prefix) ? 'stale' : 'miss';
                }
            }
            if (!defined('WPS_IC_CACHE')) {
                return 'fresh';
            }
            $stale_marker_file = rtrim(WPS_IC_CACHE, '/') . '/wpc-stale43.txt';
            if (!@is_file($stale_marker_file)) {
                return 'fresh';
            }
            $stale_epoch = (int) @file_get_contents($stale_marker_file);
            if ($stale_epoch <= 0) {
                return 'fresh';
            }
            $dir = rtrim((string) $dir, '/') . '/';
            $index_mtime = 0;
            foreach (['index.html_gzip', 'index.html'] as $index_file) {
                $index_file_mtime = (int) @filemtime($dir . $prefix . $index_file);
                if ($index_file_mtime > $index_mtime) {
                    $index_mtime = $index_file_mtime;
                }
            }
            if ($index_mtime === 0 || $index_mtime >= $stale_epoch) {
                return 'fresh';
            }
            $marked_max_age = defined('WPC_STALE_SERVE_MAX') ? (int) WPC_STALE_SERVE_MAX : 86400;
            if ($marked_max_age > 0 && (time() - $stale_epoch) > $marked_max_age) {
                return 'miss';
            }
            $rewarm_file = $dir . $prefix . 'wpc-rewarm43.txt';
            $rewarm_count = (@is_file($rewarm_file) && (int) @filemtime($rewarm_file) >= $stale_epoch) ? (int) @file_get_contents($rewarm_file) : 0;
            if ($rewarm_count >= 4) {
                return 'miss';
            }
            return wpc_stale_assets_ok($dir, $prefix) ? 'stale' : 'miss';
        } catch (\Throwable $e) {
            return 'fresh';
        }
    }

    function wpc_stale_assets_ok($dir, $prefix = '')
    {
        if (!wpc_forced_dncp_copy_ok(rtrim((string) $dir, '/') . '/' . $prefix . 'stale.html_gzip')) {
            return false;
        }
        if (!function_exists('wpc_cache_p1_flag') || !wpc_cache_p1_flag()) {
            return true;
        }
        $missing = wpc_copy_assets_missing($dir, $prefix);
        if ($missing !== [] && function_exists('wpc_fs_log')) {
            wpc_fs_log('stale-assets-missing', basename(rtrim((string) $dir, '/')), ['variant' => (string) $prefix, 'missing' => $missing]);
        }
        return $missing === [];
    }

    function wpc_stale_unlink_copies($dir, $prefix = '')
    {
        $dir = rtrim((string) $dir, '/') . '/';
        if (defined('WPS_IC_CACHE') && function_exists('wpc_fs_link_below') && wpc_fs_link_below(WPS_IC_CACHE, $dir)) {
            return;
        }
        wpc_copy_unlink_all($dir, $prefix);
    }
}

class wps_advancedCache
{

    private $siteUrl;
    private $urlKey = '';
    private $cacheCopy;

    private $host;
    private $cachePath;
    private $pageIdentity = '';
    private $userFolder = '';
    private $url_key_class;

    public function __construct()
    {
        $this->url_key_class = new wps_ic_url_key();
        $this->urlKey = method_exists($this->url_key_class, 'requestCacheHost') ? $this->url_key_class->setup() : '';
        if ($this->urlKey === '') {
            return;
        }
        if (!is_dir(WPS_IC_CACHE)) {
            @mkdir(rtrim(WPS_IC_CACHE, '/'));
        }

	    $this->userFolder = wps_ic_url_key::userFolder();
	    $this->cachePath = WPS_IC_CACHE . $this->userFolder . $this->urlKey . wps_ic_url_key::cookieSuffix() . '/';
	    $this->pageIdentity = wps_ic_url_key::pageIdentity();

    }

    



    public static function isPageBuilderFE()
    {
        if (class_exists('BT_BB_Root')) {
            if (is_user_logged_in() && !is_admin()) {
                return true;
            }
        }

        return false;
    }

    public function init()
    {
        return '';
    }

    public function cacheEnabled()
    {
        return true;
    }

    public function cacheValid($prefix = '')
    {
        return true;

        $cacheFile = $this->cachePath . $prefix . 'index.html';

        if ((!file_exists($cacheFile) || filesize($cacheFile) <= 0) && (!file_exists($cacheFile . '_gzip') || filesize($cacheFile . '_gzip') <= 0)) {
            return false;
        }

        return true;
    }


    public function cacheExpired($prefix = '')
    {

        return false;

        if (!empty($prefix)) {
            $prefix = $prefix . '_';
        }

        $cacheFile = $this->cachePath . $prefix . 'index.html';

        if (!file_exists($cacheFile . '_gzip') && !file_exists($cacheFile)) {
            return true;
        }

        
        $expireInterval = $this->options['cache']['expire'] * 60 * 60;
        $fileModifiedTime = filemtime($cacheFile);

        if ($fileModifiedTime + $expireInterval < time()) {
            unlink($cacheFile);
            return true;
        } else {
            return false;
        }
    }


    public function isWooFragments()
    {

        if (!empty($_GET['action']) && $_GET['action'] == 'get_wdtable') {
            return true;
        }

        if (isset($_GET['wc-ajax']) && $_GET['wc-ajax'] !== 'get_refreshed_fragments' ) {
            return true;
        }

        if ((isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], 'wc-ajax=get_refreshed_fragments') !== false) ||
            (isset($_GET['wc-ajax']) && $_GET['wc-ajax'] === 'get_refreshed_fragments')) {
            return true;
        }

        return false;
    }


    public function byPass()
    {
        if (defined('WPC_NO_PAGE_CACHE') && WPC_NO_PAGE_CACHE) {
            return wpc_miss_note('nostore-disabled');
        }

        if ((string) $this->urlKey === '') {
            return wpc_miss_note('nostore-nokey');
        }

        if (wps_ic_url_key::userFolderDead()) {
            return wpc_miss_note('nostore-userfolder');
        }

        
        
        
        
        
        
        if (!class_exists('wps_ic_url_key') || !method_exists('wps_ic_url_key', 'personalCookieMatch')
            || wps_ic_url_key::personalCookieMatch() !== '') {
            return wpc_miss_note('cookie');
        }

        
        if ($this->isWooFragments()) {
            return wpc_miss_note('excluded');
        }

        
        $excluded_pages = ['cart', 'checkout', 'my-account'];
        $request_uri = trim($_SERVER['REQUEST_URI']);
        $is_excluded_page = false;

        if (!empty($request_uri) && $request_uri !== '/') {
            $query_at = strpos($request_uri, '?');
            $path_part = $query_at === false ? $request_uri : substr($request_uri, 0, $query_at);
            $query_part = $query_at === false ? '' : substr($request_uri, $query_at);
            $is_excluded_page = preg_match('#(?:^|/)(?:cart|checkout|my-account)(?:/|$)#', $path_part) === 1;
            if (!$is_excluded_page) {
                foreach ($excluded_pages as $page) {
                    if (str_contains($query_part, $page)) {
                        $is_excluded_page = true;
                        break;
                    }
                }
            }
        }

        
        if ($is_excluded_page || str_contains($request_uri, 'wc-ajax')) {
            return wpc_miss_note('excluded');
        }

        if (method_exists('wps_ic_url_key', 'mandatoryCookieMissing') && (wps_ic_url_key::mandatoryCookieMissing() || wps_ic_url_key::excludedCookieName() !== '')) {
            return wpc_miss_note('cookie');
        }

        return false;
    }


    public function cacheExists($prefix = '', $trace = false)
    {
        $this->cacheCopy = null;
        if ($this->urlKey === '' || wpc_crit_mode_pending() || (method_exists('wps_ic_url_key', 'serveRefusal') && wps_ic_url_key::serveRefusal() !== '')) {
            return false;
        }
        if (!empty($prefix)) {
            $prefix = $prefix . '_';
        }

        if (wpc_warm_request()) {
            if (function_exists('ignore_user_abort')) {
                @wpc_host_call('ignore_user_abort', true);
            }
            return false;
        }
        if (wpc_identity_foreign($this->cachePath, $this->pageIdentity)) {
            return false;
        }
        
        
        $family = wpc_copy_family_on_disk($this->cachePath, $prefix);
        $stale = wpc_stale_serve_plan($this->cachePath, $prefix . $family);
        if ($stale === 'miss') {
            wpc_stale_unlink_copies($this->cachePath, $prefix . $family);
            return false;
        }
        if ($stale === 'stale' && wpc_stale_skip_newer_post($this->cachePath, $prefix . $family, (string) $this->urlKey)) {
            return false;
        }
        if (!$trace && !$this->cacheableQuery()) {
            return false;
        }
        $brotli = !$trace && (strpos($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'br') !== false
            || (isset($_SERVER['HTTP_CF_RAY']) && (!function_exists('apply_filters') || apply_filters('wpc_br_cf_passthrough', true))));
        $this->cacheCopy = wpc_admit_cached_page($this->cachePath, $prefix, $family, $stale === 'stale', $trace, $brotli);
        return $this->cacheCopy !== null;
    }

    private function cacheableQuery()
    {
        
        
        
        
        
        $queryString = isset($_SERVER['QUERY_STRING']) ? (string) $_SERVER['QUERY_STRING'] : '';
        if ($queryString !== '') {
            if (class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'queryIsCacheable')) {
                if (!wps_ic_url_key::queryIsCacheable($queryString)) {
                    wpc_miss_note('query');
                    return false;
                }
            } else {
                parse_str($queryString, $queryParams);
                foreach (array_keys((array) $queryParams) as $queryKey) {
                    $queryKey = strtolower((string) $queryKey);
                    if (strpos($queryKey, 'utm_') !== 0
                        && !in_array($queryKey, ['fbclid', 'gclid', 'gclsrc', 'dclid', 'msclkid', 'mc_cid', 'mc_eid', 'ref', '_ga', 'igshid', 'ttclid'], true)) {
                        return false;
                    }
                }
            }
        }
        return true;
    }

    public function getCache($prefix = '')
    {
        $copy = $this->cacheCopy;
        if ($copy === null || !wpc_forced_dncp_copy_ok($copy['path'])) {
            return false;
        }

        try {
            
            
            
            
            $cronHeartbeatStamp = $this->cachePath ? dirname(rtrim($this->cachePath, '/')) . '/wpc-cron-heartbeat.stamp' : '';
            if ($cronHeartbeatStamp && wpc_cron_heartbeat_claim($cronHeartbeatStamp)) {
                $cronTarget = wpc_loopback_target(wpc_loopback_install_url('wp-cron.php') . '?doing_wp_cron');
                if ($cronTarget !== [] && strpos($cronTarget['host'], ':') === false) {
                    $cronSocket = @fsockopen(($cronTarget['https'] ? 'ssl://' : '') . $cronTarget['host'], $cronTarget['https'] ? 443 : 80, $cronErrorNumber, $cronErrorText, 0.3);
                    if ($cronSocket) {
                        @stream_set_blocking($cronSocket, false);
                        @fwrite($cronSocket, wpc_loopback_request($cronTarget, []));
                        @fclose($cronSocket);
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        wpc_serve_cache_copy($copy + ['public' => $this->userFolder === ''], function () use ($copy) {
            $ages = $this->setupCacheHeaders($copy['path'], $copy['type'], $copy['family'], $copy);
            wpc_hit_kick((string) $this->urlKey);
            if ($copy['stale']) {
                $private = $this->userFolder !== '' || ($copy['until'] !== 0 && $ages === null);
                wpc_serve_stale_copy($this->cachePath, $copy['prefix'], $private);
            }
            return $ages;
        });
        return false;
    }

    
    
    
    
    public function serveTraceCopy($script)
    {
        try {
            if (!is_string($script) || $script === '') {
                return false;
            }
            if ($this->byPass()) {
                return false;
            }
            $isMobile = $this->is_mobile();
            $acceptsWebp = (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'image/webp') !== false);
            $devicePrefix = '';
            if ($isMobile && $acceptsWebp) { $devicePrefix = 'mobile-webp'; }
            elseif ($isMobile) { $devicePrefix = 'mobile'; }
            elseif ($acceptsWebp) { $devicePrefix = 'webp'; }
            if (!$this->cacheExists($devicePrefix, true) || $this->cacheExpired() || !$this->cacheValid()) {
                return false;
            }
            $html = $this->cacheCopy['html'] ?? wpc_cache_copy_html($this->cacheCopy);
            if (!is_string($html) || stripos($html, '</html>') === false) {
                return false;
            }
            $headAt = stripos($html, '<head');
            $headTagEnd = $headAt !== false ? strpos($html, '>', $headAt) : false;
            if ($headTagEnd === false) {
                return false;
            }
            $out = substr($html, 0, $headTagEnd + 1) . "\n" . $script . substr($html, $headTagEnd + 1);
            if (!headers_sent()) {
                if ($this->cacheCopy['until'] !== 0) {
                    wpc_drop_cache_control_overrides();
                    wpc_remove_header('Expires');
                    wpc_send_header('X-LiteSpeed-Cache-Control: no-cache');
                }
                header('Content-Type: text/html; charset=UTF-8');
                header('Cache-Control: private, no-store, max-age=0', true);
                wpc_cache_reason_set('hit', wpc_cache_verdict::HIT_TRACE);
                if (function_exists('wpc_plan_header_send_copy') && !empty($this->cacheCopy['path'])) {
                    wpc_plan_header_send_copy($this->cacheCopy['path']);
                }
                header('X-Cache-By: Advanced Cache - Trace');
            }
            echo $out;
            exit;
        } catch (\Throwable $e) {
            if (!headers_sent() && function_exists('wpc_serve_fault_strip')) {
                wpc_serve_fault_strip();
            }
            if (function_exists('wpc_serve_fault_note')) {
                wpc_serve_fault_note($e);
            }
            return false;
        }
    }

    






    public function setupCacheHeaders($cache_filepath, $type = 'gzip', $family = '', array $copy = [])
    {
        if (!wpc_forced_dncp_copy_ok($cache_filepath)) { return null; }
        $wpc_signed_in_copy = $this->userFolder !== '';
        $wpc_localonly = (string) $family !== '' || $wpc_signed_in_copy;
        $deadline = $copy['until'] ?? 0;
        if ($deadline !== 0) {
            wpc_drop_cache_control_overrides();
        }
        
        
        if (function_exists('header_remove')) {
            @header_remove('Set-Cookie');
        }
        wpc_send_header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $copy['mtime'] ?? filemtime($cache_filepath)) . ' GMT');


        $wpc_forced_dncp = !$wpc_signed_in_copy && wpc_copy_reason_label($cache_filepath) === 'forced-dncp';
        if ($wpc_forced_dncp) {
            $wpc_localonly = true;
            wpc_drop_cache_control_overrides(true);
            wpc_remove_header('Cache-Tag');
            wpc_remove_header('Pragma');
            wpc_send_header('X-WPC-CC: forced-dncp');
            wpc_send_header('X-LiteSpeed-Cache-Control: no-cache');
        }

        $browserMaxAge = max(0, (int) apply_filters('wpc_html_max_age', 300));
        
        $edgeMaxAge = 0;
        
        
        
        
        
        if (function_exists('get_option')) {
            
            
            
            
            $cloudflareSettings = get_option(defined('WPS_IC_CF') ? WPS_IC_CF : 'wps-ic-cf');
            if (is_array($cloudflareSettings) && !empty($cloudflareSettings['token']) && !empty($cloudflareSettings['zone'])
                && apply_filters('wpc_edge_smaxage_on', true)) {
                $edgeMaxAge = max(0, (int) apply_filters('wpc_cf_html_edge_ttl', 86400));
            }
        }
        if ($wpc_localonly) {
            wpc_send_header('Cache-Control: ' . WPC_CC_LOCAL_ONLY);
            wpc_send_header('Expires: ' . gmdate('D, d M Y H:i:s') . ' GMT');
            
            wpc_send_header('X-WPC-CC: ' . ($wpc_forced_dncp ? 'forced-dncp' : 'local-only-' . ($wpc_signed_in_copy ? 'signed-in' : wpc_copy_reason_label($cache_filepath))));
        } elseif ($deadline === 0) {
            $now = time();
            wpc_send_header('Cache-Control: ' . wpc_cc_freshness($browserMaxAge, $edgeMaxAge, wpc_edge_swr()));
            wpc_send_header('Expires: ' . gmdate('D, d M Y H:i:s', $now + $browserMaxAge) . ' GMT');
        }
        
        
        
        
        
        wpc_send_header('Vary: Accept-Encoding');


        $tagHost = strtolower((string) preg_replace('/:\d+$/', '', isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : ''));
        if (strpos($tagHost, 'www.') === 0) { $tagHost = substr($tagHost, 4); }
        $tagPath = (string) (parse_url(isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH) ?: '/');
        $tagPath = '/' . trim($tagPath, '/');
        if ($tagPath !== '/') { $tagPath .= '/'; }
        if ($tagHost !== '' && !$wpc_localonly) {
            wpc_send_header('Cache-Tag: wpc-html,wpc-u-' . substr(md5($tagHost . $tagPath), 0, 20), false);
        }


        
        wpc_cache_reason_set('hit', $wpc_localonly ? wpc_cache_verdict::HIT_LOCAL_ONLY : wpc_cache_verdict::HIT_STORED);
        $wpc_cohort_stamp = $wpc_localonly ? '' : ($copy['cohort']['stamp'] ?? wpc_copy_cohort_stamp($cache_filepath));
        if ($wpc_cohort_stamp !== '') {
            wpc_send_header('Server-Timing: wpc-coh;desc=' . $wpc_cohort_stamp, false);
        }

		    $headerCacheFile = $this->cachePath . 'headers.json';
		    
		    
		    $wpc_edge_directives = $wpc_localonly ? ['cache-tag' => 1, 'cache-control' => 1, 'cdn-cache-control' => 1, 'surrogate-control' => 1, 'expires' => 1] : [];
		    $wpc_edge_directives['set-cookie'] = 1;
		    
		    if ($wpc_signed_in_copy) {
			    $wpc_edge_directives += ['surrogate-key' => 1, 'x-litespeed-cache-control' => 1, 'x-litespeed-tag' => 1, 'x-accel-expires' => 1, 'xkey' => 1, 'x-cache-tags' => 1];
		    }
            if ($deadline !== 0) {
                $wpc_edge_directives += ['cache-control' => 1, 'expires' => 1];
            }
		    
		    if (file_exists($headerCacheFile)) {

			    $cachedHeadersJson = file_get_contents($headerCacheFile);
			    $cachedHeaders = json_decode($cachedHeadersJson, true);

			    
			    $existingHeaders = array();
			    foreach (wpc_header_lines() as $header) {
				    $parts = explode(':', $header, 2);
				    if (count($parts) == 2) {
					    $existingHeaders[strtolower(trim($parts[0]))] = true;
				    }
			    }

			    
			    if (is_array($cachedHeaders)) {
				    foreach ($cachedHeaders as $name => $value) {
					    if (!isset($existingHeaders[strtolower(trim((string) $name))]) && !isset($wpc_edge_directives[strtolower((string) $name)])
                            && ($deadline === 0 || !wpc_cache_control_override((string) $name))) {
						    wpc_send_header($name . ': ' . $value);
					    }
				    }
			    }
		    }

        if ($deadline === 0 && !$wpc_localonly && function_exists('wpc_link_headers_send_copy')) {
            wpc_link_headers_send_copy($cache_filepath, null, $copy);
        }
        if (function_exists('wpc_plan_header_send_copy')) {
            wpc_plan_header_send_copy($cache_filepath);
        }

        wpc_send_header('X-Cache-By: Advanced Cache - ' . $type);
        if ($deadline !== 0 && !$wpc_localonly) {
            return [$browserMaxAge, $edgeMaxAge];
        }
    }

    public function is_mobile()
    {
        if (!empty($_GET['simulate_mobile'])) {
            return true;
        }
        return isset($_SERVER['HTTP_USER_AGENT']) && wpc_ua_mobile_match((string) $_SERVER['HTTP_USER_AGENT']);
    }


    public function removeCacheFiles($post_id)
    {
        if (wpc_purge_scope_all($post_id)) {
            self::removeDirectory(WPS_IC_CACHE);
            return;
        }

        if ($post_id != 0) {
            $url = get_permalink($post_id);
        } else {
            $url = home_url();
        }

        $urlKey = $this->url_key_class->setup($url);
        self::removeDirectory(WPS_IC_CACHE . $urlKey);
        if (class_exists('wps_ic_cache_integrations')) {
            wps_ic_cache_integrations::purgeVariantFolders($urlKey);
        }
    }

    public static function wipeCriticalKeepStores($dir)
    {
        $dir = rtrim((string) $dir, '/');
        foreach ((array) @scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..' || in_array($entry, wpc_crit_keep_stores(), true)) {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                self::removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
    }

    public static function removeDirectory($path)
    {
        wpc_fs_remove_tree($path);
    }

    public function removeCombinedFiles($post_id)
    {
        
        
        
        
        
        
        
        
        if (wpc_purge_scope_all($post_id)) {
            update_option('wpc_combine_stale_epoch', time(), false);
            return;
        }

        if ($post_id != 0) {
            $url = get_permalink($post_id);
        } else {
            $url = home_url();
        }

        $urlKey = $this->url_key_class->setup($url);
        wpc_fs_put(WPS_IC_COMBINE . $urlKey . '/.wpc-stale', (string) time());
    }

    public function removeCriticalFiles($post_id)
    {


        if (function_exists('wpc_cache_first_log')) {
            $wpc_tw_via = [];
            foreach (array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 9), 1, 7) as $wpc_tw_f) {
                $wpc_tw_via[] = (isset($wpc_tw_f['class']) ? $wpc_tw_f['class'] . '::' : '') . ($wpc_tw_f['function'] ?? '?');
            }
            wpc_cache_first_log('crit-wipe', is_scalar($post_id) ? (string) $post_id : gettype($post_id), '', [
                'hook' => function_exists('current_action') ? (string) current_action() : '',
                'via'  => implode('<', $wpc_tw_via),
            ]);
        }
        if (wpc_purge_scope_all($post_id)) {


            if (class_exists('wps_ic_cache_integrations') && method_exists('wps_ic_cache_integrations', 'wipeCriticalPreservingStores')) {
                wps_ic_cache_integrations::wipeCriticalPreservingStores(WPS_IC_CRITICAL);
            } else {
                self::wipeCriticalKeepStores(WPS_IC_CRITICAL);
            }
            global $wpdb;
            $options_table = $wpdb->options;

            $wpdb->query("DELETE FROM $options_table
             WHERE option_name LIKE '_transient_wpc_critical_key_%'
             OR option_name LIKE '_transient_timeout_wpc_critical_key_%'
             OR option_name LIKE '_transient_wpc_critical_uuid_%'
             OR option_name LIKE '_transient_timeout_wpc_critical_uuid_%'
             OR option_name LIKE '_transient_wpc_critical_ajax_%'
             OR option_name LIKE '_transient_timeout_wpc_critical_ajax_%'
             OR option_name LIKE '_transient_wpc_push_nope_%'
             OR option_name LIKE '_transient_timeout_wpc_push_nope_%'
             OR option_name LIKE '_transient_wpc_push_domain_%'
             OR option_name LIKE '_transient_timeout_wpc_push_domain_%'");


            if (function_exists('wpc_land_cooldown_clear')) { wpc_land_cooldown_clear('all'); }

            return;
        }

        if ($post_id != 0) {
            $url = get_permalink($post_id);
        } else {
            $url = home_url();
        }

        $urlKey = $this->url_key_class->setup($url);


        if (class_exists('wps_ic_cache_integrations') && method_exists('wps_ic_cache_integrations', 'removeFiles')) {
            wps_ic_cache_integrations::removeFiles(WPS_IC_CRITICAL . $urlKey);
        } else {
            self::removeDirectory(WPS_IC_CRITICAL . $urlKey);
        }


        if (function_exists('wpc_land_cooldown_clear')) { wpc_land_cooldown_clear($urlKey); }
    }

    
    public function recursiveDelete($folder)
    {
        wpc_fs_remove_tree($folder, true);
    }

}

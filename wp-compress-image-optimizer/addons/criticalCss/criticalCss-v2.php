<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/criticalCss/criticalCss-v2.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
if (is_file(__DIR__ . '/../cache/wpc-shim.php')) {
    include __DIR__ . '/../cache/wpc-shim.php';
}

if (!class_exists('wps_ic_url_key')) {
    include_once WPS_IC_DIR . 'traits/url_key.php';
}

if (!function_exists('wpc_crit_meta_write')) {

    function wpc_crit_meta_write($path, $value)
    {
        try {
            return wpc_fs_put($path, (string) $value) !== false;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

class wps_criticalCss
{
    static public $API_URL = WPS_IC_CRITICAL_API_URL;
    static public $API_ASSETS_URL = WPS_IC_CRITICAL_API_ASSETS_URL;
    public static $url;
    private static $maxRetries = 5;
    public $urlKey;
    public $borrowedFrom = '';
    public $serverRequest;
    public $url_key_class;
    public $lastPointer = [];
    public $lastPullRefusal = [];
    public $landRefusal = '';
    public $withheldWhy = '';

    private function normalizeUrl($url) {
        $homeUrl = rtrim(home_url(), '/');
        $homeHost = parse_url($homeUrl, PHP_URL_HOST);
        $httpHost = $_SERVER['HTTP_HOST'] ?? '';

        if (!$homeHost || !$httpHost || $httpHost === $homeHost) {

            if (strpos($url, 'http') !== 0 && strpos($url, '/') === 0) {
                return $homeUrl . $url;
            }
            return $url;
        }

        $parsed = parse_url($url);

        if (!empty($parsed['scheme']) && !empty($parsed['host'])) {

            if ($parsed['host'] === $homeHost) {

                return $url;
            }

            return $homeUrl . ($parsed['path'] ?? '/') . (!empty($parsed['query']) ? '?' . $parsed['query'] : '');
        }

        $path = $url;
        if (strpos($path, $httpHost) === 0) {
            $path = substr($path, strlen($httpHost));
        }
        return $homeUrl . '/' . ltrim($path, '/');
    }

    public function __construct($url = '')
    {
        $urlFromRequest = empty($url);
        if (empty($url)) {
            $url = $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
        }

        $url = $this->normalizeUrl($url);

        self::$url = $url;

        if (!empty($_GET['debugCritical_replace'])) {
            $url = explode('?', $url);
            $url = $url[0];
        }

        $this->serverRequest = $url;

        $this->url_key_class = new wps_ic_url_key();
        $this->urlKey = $this->url_key_class->setup($url);
        $this->urlKey = ltrim($this->urlKey, '/');

        try {
            if ($urlFromRequest
                && strpos($url, '?') !== false
                && !isset($_GET['wpc_nocrit'])
                && !(isset($_GET['crit']) && (string) $_GET['crit'] === '0')
                && apply_filters('wpc_unknown_param_crit', true)
                && defined('WPS_IC_CRITICAL')
                && !@file_exists(WPS_IC_CRITICAL . $this->urlKey . '/critical_desktop.css')) {
                parse_str((string) substr((string) strstr($url, '?'), 1), $queryParams);
                $contentParamDenylist = apply_filters('wpc_content_param_denylist', ['p', 'page_id', 's', 'cat', 'tag', 'm', 'paged', 'attachment_id', 'preview', 'preview_id', 'preview_nonce', 'elementor-preview', 'lang', 'product', 'post_type', 'name', 'author', 'currency', 'add-to-cart', 'orderby', 'min_price', 'max_price']);

                $contentQueryVars = (isset($GLOBALS['wp']) && is_object($GLOBALS['wp']) && !empty($GLOBALS['wp']->public_query_vars))
                    ? (array) $GLOBALS['wp']->public_query_vars : [];
                $paramsSafe = !empty($queryParams);
                foreach (array_keys((array) $queryParams) as $paramKey) {
                    if (in_array(strtolower((string) $paramKey), (array) $contentParamDenylist, true)
                        || in_array((string) $paramKey, $contentQueryVars, true)
                        || stripos((string) $paramKey, 'preview') !== false
                        || stripos((string) $paramKey, 'filter') === 0) {
                        $paramsSafe = false;
                        break;
                    }
                }
                if ($paramsSafe) {
                    $canonicalKey = ltrim((string) (new wps_ic_url_key())->setup((string) strtok($url, '?')), '/');
                    if ($canonicalKey !== '' && $canonicalKey !== $this->urlKey
                        && @file_exists(WPS_IC_CRITICAL . $canonicalKey . '/critical_desktop.css')) {
                        $this->borrowedFrom = $this->urlKey;
                        $this->urlKey = $canonicalKey;
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        $this->createDirectory();

    }

    public function createDirectory()
    {
        if (!file_exists(WPS_IC_CRITICAL)) {
            mkdir(WPS_IC_CRITICAL);
        }
    }

    public function criticalRunning($id = false)
    {
		if ($id === false){
			$url = self::$url;
		} else {
			if ($id === 'home' || $id == 0) {
				$url = wpc_home_page_url();
			} else {
				$url = get_permalink($id);
			}
		}

        $running = get_transient('wpc_critical_key_' . $this->url_key_class->setup($url));
        if (empty($running) || !$running) {
            return false;
        } else {
            return true;
        }
    }

    public function generateCriticalCSS($postID = 0)
    {

        if ($postID === 'home' || !$postID || $postID == 0) {
            $url = wpc_home_page_url();
        } else {
            $url = get_permalink($postID);
        }

        if (empty($url)) {
            return;
        }

        $url_key = $this->url_key_class->setup($url);

        if ($this->criticalExists()) {

        } else {
            $url = rtrim($url, '?');
            $this->initCritical($postID, $url, $url_key, 'meta');
        }
    }

    public function isHomeURL()
    {
        $home_url = rtrim(home_url(), '/');
        $current_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
        $current_url = rtrim($current_url, '/');
        $current_url = explode('?', $current_url);
        $current_url = $current_url[0];
        $home_url = rtrim($home_url, '/');
        $current_url = rtrim($current_url, '/');

        return $home_url === $current_url;
    }

    public function criticalExists($returnDir = false)
    {
        if (!empty($_GET['debugCritical_replace'])) {
            return [WPS_IC_CRITICAL, $this->urlKey, 'file' => WPS_IC_CRITICAL . $this->urlKey . '/critical_desktop.css', 'exists' => file_exists(WPS_IC_CRITICAL . $this->urlKey . '/critical_desktop.css')];
        }

        $state = self::inlineState((string) $this->urlKey, $returnDir, true);

        return $state['blocker'] === '' ? $state['paths'] : false;
    }

    public static function inlineBlocker($urlKey)
    {
        $urlKey = ltrim((string) $urlKey, '/');
        if ($urlKey === '' || !defined('WPS_IC_CRITICAL')) {
            return '';
        }
        if (function_exists('wpc_crit_generation_off') && wpc_crit_generation_off($urlKey)) {
            return 'crit-off';
        }
        $state = self::inlineState($urlKey, false, false);

        return $state['blocker'];
    }

    private static function inlineState($urlKey, $returnDir, $log)
    {

        if (function_exists('wpc_crit_bypass_active') && wpc_crit_bypass_active($urlKey)) {
            return ['blocker' => 'bypass-window', 'paths' => []];
        }

        $epochMin = (int) get_option('wpc_crit_epoch_min', 0);
        if ($epochMin > 0 && defined('WPS_IC_CRITICAL')) {
            $epochFile = WPS_IC_CRITICAL . $urlKey . '/crit_epoch.txt';
            $artifactEpoch = @is_file($epochFile) ? (int) trim((string) @file_get_contents($epochFile)) : 0;
            if ($artifactEpoch < $epochMin) {
                if ($log && function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('crit-epoch-stale', (string) $urlKey, '', [
                        'have' => $artifactEpoch, 'min' => $epochMin,
                    ]);
                }
                return ['blocker' => 'epoch-floor', 'paths' => []];
            }
        }

        $return = [];

        $desktopFilePath = WPS_IC_CRITICAL . $urlKey . '/critical_desktop.css';
        $mobileFilePath = WPS_IC_CRITICAL . $urlKey . '/critical_mobile.css';

        $desktopFileUrl = WPS_IC_CRITICAL_URL . $urlKey . '/critical_desktop.css';
        $mobileFileUrl = WPS_IC_CRITICAL_URL . $urlKey . '/critical_mobile.css';

        if (file_exists($desktopFilePath) && filesize($desktopFilePath) > 0) {
            $content = file_get_contents($desktopFilePath);
            $isHtml = preg_match('/<body\b[^>]*>/', $content);

            if ($isHtml) {
                return ['blocker' => 'desktop-not-css', 'paths' => []];
            }

            $return['desktop_path'] = $desktopFilePath;
            $return['dir']          = dirname($desktopFilePath) . '/';
            if ($returnDir) {
                $return['desktop'] = $desktopFilePath;
            } else {
                $return['desktop'] = $desktopFileUrl;
            }
        }

        if (file_exists($mobileFilePath) && filesize($mobileFilePath) > 0) {
            $content = file_get_contents($mobileFilePath);
            $isHtml = preg_match('/<body\b[^>]*>/', $content);

            if ($isHtml) {
                return ['blocker' => 'mobile-not-css', 'paths' => []];
            }

$return['mobile_path'] = $mobileFilePath;
                        if ($returnDir) {
                $return['mobile'] = $mobileFilePath;
            } else {
                $return['mobile'] = $mobileFileUrl;
            }
        }

        if (empty($return['desktop']) || empty($return['mobile'])) {
            return ['blocker' => empty($return['desktop']) ? 'desktop-missing' : 'mobile-missing', 'paths' => []];
        }

        return ['blocker' => '', 'paths' => $return];
    }

    public function initCritical($postID, $url, $url_key, $type, $timeout = 120)
    {
        if (function_exists('is_404') && function_exists('did_action') && did_action('template_redirect') && is_404()) {
            return true;
        }

        if (function_exists('did_action') && did_action('template_redirect')
            && function_exists('wpc_is_low_value_page') && wpc_is_low_value_page()) {
            return true;
        }
        $requests = new wps_ic_requests();

        $url = trim($url);
        if (empty($url) || empty(get_option(WPS_IC_OPTIONS)['api_key'])) {
            return false;
        }

        $url = $this->normalizeUrl($url);
        $url_key = $this->url_key_class->setup($url);
        if ((string) $url_key === '') {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('gen-dispatch-refused', '', (string) $url, ['why' => 'no-key', 'path' => 'initCritical']);
            }
            return false;
        }

        if (apply_filters('wpc_gen_requires_consume', true) && empty($_GET['forceCritical'])
            && !(function_exists('wp_doing_ajax') && wp_doing_ajax()
                && function_exists('current_user_can') && current_user_can('manage_options'))) {
            if (!function_exists('wpc_crit_generation_off') || wpc_crit_generation_off((string) $url_key, (string) $url)) {
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('gen-skip-consume-off', (string) $url_key, (string) $url, []);
                }
                return true;
            }
        }

        if (!(function_exists('did_action') && did_action('template_redirect'))
            && function_exists('wpc_url_is_low_value') && wpc_url_is_low_value($url)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('gen-skip-low-value-url', (string) $url_key, (string) $url, []);
            }
            return true;
        }

        if (method_exists('wps_ic_url_key', 'persistKeyUrl')) {
            wps_ic_url_key::persistKeyUrl($url_key, $url);
        }

        $uuid_key    = 'wpc_critical_uuid_' . $url_key;
        $pendingUuid = get_transient($uuid_key);

        if (!$pendingUuid) {
            global $wpdb;
            $dbVal = $wpdb->get_var($wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
                '_transient_' . $uuid_key
            ));
            if ($dbVal) {
                $pendingUuid = maybe_unserialize($dbVal);
            }
        }

        if (!$pendingUuid && defined('WPS_IC_CRITICAL')) {
            $wpc_uf = WPS_IC_CRITICAL . $url_key . '/uuid.txt';
            if (@is_readable($wpc_uf)) {

                if (!@is_readable(WPS_IC_CRITICAL . $url_key . '/dispatch_ts.txt')) {
                    @unlink($wpc_uf);
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('uuid-no-dispatch-stamp', (string) $url_key, '', []);
                    }
                } elseif ((time() - (int) @filemtime($wpc_uf)) > 6 * 3600
                    && !@is_readable(WPS_IC_CRITICAL . $url_key . '/land_uuid.txt')) {

                    @unlink($wpc_uf);
                } else {
                    $wpc_disk_uuid = preg_replace('/[^A-Za-z0-9-]/', '', trim((string) @file_get_contents($wpc_uf)));
                    if ($wpc_disk_uuid !== '' && !(function_exists('wpc_crit_purge_stale_home') && wpc_crit_purge_stale_home((string) $url_key))) {
                        $pendingUuid = $wpc_disk_uuid;
                    }
                }
            }
        }

        $wpc_background_lane = (function_exists('wp_doing_ajax') && wp_doing_ajax())
            || (defined('DOING_CRON') && DOING_CRON)
            || wpc_warm_request();
        if ($pendingUuid && !$wpc_background_lane) {

            if (function_exists('wpc_pipeline_admission_ok') && !wpc_pipeline_admission_ok()) {
                $pendingUuid = false;
            } elseif (!get_transient('wpc_stpoll_' . md5($url_key)) && !get_transient('wpc_kick_budget30')) {
                set_transient('wpc_kick_budget30', 1, 30);
                set_transient('wpc_stpoll_' . md5($url_key), 1, 60);
                if (function_exists('wpc_kick_once_per_request')) {
                    wpc_kick_once_per_request($url_key, 'pending-poll');
                }
            }
            $pendingUuid = false;
        }

        if ($pendingUuid) {
            $statusUrl = wpc_crit_service_read_url('/status', ['uuid' => (string) $pendingUuid], (string) $url_key);
            $response  = wp_remote_get($statusUrl, ['timeout' => 3]);

            if (!is_wp_error($response)) {
                if (wp_remote_retrieve_response_code($response) === 200) {
                    $data = json_decode(wp_remote_retrieve_body($response), true);
                    if (function_exists('wpc_crit_status_foreign') && wpc_crit_status_foreign($data, (string) $url_key, 'status-poll')) {
                        $data = null;
                    }

                    if (!empty($data['status']) && $data['status'] === 'success') {
                        $criticalCSS = new wps_criticalCss();
                        $saveResult = $criticalCSS->saveCriticalCss($url_key, [
                            'url' => [
                                'desktop' => $data['desktop_url'],
                                'mobile'  => $data['mobile_url'],
                            ],

                            'lcp_url' => !empty($data['lcp_url']) ? $data['lcp_url'] : '',
                            'lcp_src' => 'poll',
                            'via'     => 'status',
                            'epoch'   => isset($data['epoch']) ? $data['epoch'] : null,

                            'delay_url' => !empty($data['delay_url']) ? $data['delay_url'] : '',

                            'used_css_url' => !empty($data['used_css_url']) ? $data['used_css_url'] : '',
                            'tpl_key'      => !empty($data['tpl_key']) ? $data['tpl_key'] : '',
                            'corpus_id'    => !empty($data['corpus_id']) ? $data['corpus_id'] : '',
                        ], 'meta', $url);

                        if (is_array($saveResult) && ($saveResult['critical-css'] ?? '') === 'purge-stale-kept') {
                            delete_transient($uuid_key);
                            delete_transient('wpc_critical_key_' . $url_key);
                            return false;
                        }

                        if (function_exists('wpc_consume_fonts_artifact')) {
                            $wpc_poll_fonts = (!empty($data['fonts']) && is_array($data['fonts'])) ? $data['fonts'] : [];
                            if (empty($wpc_poll_fonts) && !empty($data['fonts_url'])) {
                                if (defined('WPS_IC_CRITICAL')) { wpc_crit_meta_write(rtrim(WPS_IC_CRITICAL, '/') . '/' . $url_key . '/fonts_url.txt', trim((string) $data['fonts_url'])); }

                                if ($wpc_background_lane) {
                                    $wpc_ff = wp_remote_get((string) $data['fonts_url'], ['timeout' => 6]);
                                    if (!is_wp_error($wpc_ff) && wp_remote_retrieve_response_code($wpc_ff) === 200) {
                                        $wpc_fj = json_decode(wp_remote_retrieve_body($wpc_ff), true);
                                        if (is_array($wpc_fj)) {
                                            $wpc_poll_fonts = (!empty($wpc_fj['fonts']) && is_array($wpc_fj['fonts'])) ? $wpc_fj['fonts'] : $wpc_fj;
                                        }
                                    }
                                }
                            }
                            if (!empty($wpc_poll_fonts)) {
                                wpc_consume_fonts_artifact($wpc_poll_fonts, $url_key);
                            }
                        }

                        if (defined('WPS_IC_CRITICAL')
                            && !@is_readable(rtrim(WPS_IC_CRITICAL, '/') . '/' . $url_key . '/font-subsets.css')) {
                            if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                                && !wp_next_scheduled('wpc_combine_fonts_fetch', [$url_key, 1])) {
                                wpc_pl_sched(time() + 50, 'wpc_combine_fonts_fetch', [$url_key, 1]);
                            }
                            wpc_spawn_cron();
                        }

                        $pageUrlKey = (new wps_ic_url_key())->setup($url);

                        $landLeftServedAlone = is_array($saveResult) && isset($saveResult['purged']) && !$saveResult['purged'];

                        if ($landLeftServedAlone) {

                        } elseif (function_exists('wpc_cache_first_enabled') && wpc_cache_first_enabled()
                            && method_exists('wps_ic_cache_integrations', 'purgeUrlHtml')) {
                            function_exists('wpc_land_purge_coalesced') ? wpc_land_purge_coalesced($pageUrlKey, $url, 'crit-land-poll') : wps_ic_cache_integrations::purgeUrlHtml($pageUrlKey, $url, ['context' => 'crit-land-poll']);
                        } else {

                            wps_ic_cache_integrations::purgeCacheFiles($pageUrlKey);

                            if (isset($GLOBALS['kinsta_cache']) && !empty($GLOBALS['kinsta_cache']->kinsta_cache_purge)) {
                                if (method_exists($GLOBALS['kinsta_cache']->kinsta_cache_purge, 'purge_url')) {
                                    $GLOBALS['kinsta_cache']->kinsta_cache_purge->purge_url($url);
                                } else {
                                    $GLOBALS['kinsta_cache']->kinsta_cache_purge->purge_complete_caches();
                                }
                            }

                            wpc_purge_foreign_caches($pageUrlKey, 'crit-v2');
                        }

                        delete_transient($uuid_key);
                        delete_transient('wpc_critical_key_' . $url_key);
                        return false;
                    }

                    $goneAnswer = function_exists('wpc_gen_status_gone') ? wpc_gen_status_gone($data, (string) $url_key, (string) $pendingUuid) : '';
                    if ($goneAnswer !== '') {
                        $droppedNow = wpc_gen_forget_gone((string) $url_key, (string) $pendingUuid, $goneAnswer);
                        delete_transient($uuid_key);
                        delete_transient('wpc_critical_key_' . $url_key);
                        if ($droppedNow && function_exists('wpc_cache_first_log')) {
                            if ($goneAnswer === 'superseded') {
                                wpc_cache_first_log('crit-epoch-superseded', (string) $url_key, '', ['uuid' => substr((string) $pendingUuid, 0, 8), 'via' => 'status']);
                            } else {
                                wpc_cache_first_log('uuid-cleared-' . $goneAnswer, (string) $url_key, '', ['uuid' => substr((string) $pendingUuid, 0, 8), 'via' => 'status',
                                    'type' => substr((string) (is_array($data) ? ($data['error_type'] ?? ($data['reason'] ?? '')) : ''), 0, 32)]);
                            }
                        }
                        if (wpc_gen_dispatch_class() === 'automatic') {
                            return true;
                        }
                    }
                }
            }
        }

        if (function_exists('wpc_gen_backoff_active') && wpc_gen_backoff_active()) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('gen-backoff-deferred', (string) $url_key, (string) $url, ['path' => 'initCritical']);
            }
            return true;
        }

        $wpc_force_requested = !empty($_GET['forceCritical']) || !empty($GLOBALS['wpc_critical_generate_forced']);

        if (!$wpc_force_requested && function_exists('wpc_gen_landless_parked') && wpc_gen_landless_parked((string) $url_key)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('gen-parked-deferred', (string) $url_key, (string) $url, ['path' => 'initCritical']);
            }
            return true;
        }

        if (!$wpc_force_requested && function_exists('wpc_land_cooldown_active') && wpc_land_cooldown_active($url_key)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('land-cooldown-deferred', (string) $url_key, (string) $url, ['path' => 'initCritical']);
            }
            return true;
        }
        if (!$wpc_force_requested && function_exists('wpc_gen_served_hold_remaining') && ($servedHoldLeft = wpc_gen_served_hold_remaining((string) $url_key)) > 0) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('gen-hold-deferred', (string) $url_key, (string) $url, ['path' => 'initCritical', 'left' => $servedHoldLeft]);
            }
            return true;
        }

        $transient_name = 'wpc_critical_key_' . $url_key; 
        $critTransient = get_transient($transient_name);

        if (!empty($critTransient) && !$wpc_force_requested) {

            return true;
        }

        if (apply_filters('wpc_gen_single_flight', true) && empty($_GET['forceCritical'])) {

            if (defined('WPS_IC_CRITICAL')) {
                static $wpc_genlk = [];
                $wpc_lkf = rtrim(WPS_IC_CRITICAL, '/') . '/.genlock-' . md5((string) $url_key) . '.lock';
                if (!isset($wpc_genlk[$wpc_lkf])) {
                    $wpc_fh = @fopen($wpc_lkf, 'c');
                    if ($wpc_fh) {
                        if (!@flock($wpc_fh, LOCK_EX | LOCK_NB)) {
                            @fclose($wpc_fh);
                            if (function_exists('wpc_cache_first_log')) {
                                wpc_cache_first_log('gen-flock-busy', $url_key, '', []);
                            }
                            return true;
                        }
                        $wpc_genlk[$wpc_lkf] = $wpc_fh; 
                    }
                }
            }

            $wpc_sf = 'wpc_gen_sf_' . $url_key;
            $wpc_sf_human = 'wpc_gen_sf_human_' . $url_key;
            if ($wpc_force_requested) {
                $wpc_sfh_at = (int) get_transient($wpc_sf_human);
                if ($wpc_sfh_at && (time() - $wpc_sfh_at) < 15) {
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('gen-single-flight', $url_key, '', ['skip' => 1, 'human' => 1]);
                    }
                    return true;
                }
                set_transient($wpc_sf_human, time(), 15);
                update_option($wpc_sf, time(), false);
            } elseif (function_exists('wpc_gen_repush_holds') && wpc_gen_repush_holds($url_key)) {
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('gen-single-flight', $url_key, '', ['skip' => 1, 'repush' => 1]);
                }
                return true;
            } elseif (!add_option($wpc_sf, time(), '', 'no')) {
                $wpc_sf_at = (int) get_option($wpc_sf);
                if ($wpc_sf_at && (time() - $wpc_sf_at) < 120) {
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('gen-single-flight', $url_key, '', ['skip' => 1]);
                    }
                    return true;
                }
                update_option($wpc_sf, time());
            }
        }

        $wpc_build_init = function ($uuid) use ($url, $url_key, $postID, $transient_name) {
            set_transient($transient_name, true, 60 * 5);

            $options = get_option(WPS_IC_OPTIONS);
            $apikey  = $options['api_key'] ?? '';

            $args = [
                'url'     => function_exists('wpc_canonical_url') ? wpc_canonical_url($url) : $url,
                'source'  => 'crit-v2',
                'version' => (defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : (class_exists('wps_ic') ? wps_ic::$version : '')),
                'apikey'  => $apikey,
            ];

            $wpc_v3set = function_exists('wpc_levered_settings') ? wpc_levered_settings(get_option(WPS_IC_SETTINGS)) : get_option(WPS_IC_SETTINGS);
            if (is_array($wpc_v3set) && !empty($wpc_v3set['delay-js-v2']) && $wpc_v3set['delay-js-v2'] == '1'
                && (!isset($wpc_v3set['delay-js-v3']) || $wpc_v3set['delay-js-v3'] != '0')
                && apply_filters('wpc_delay_manifest_capability', true)) {

                $args['capabilities'] = ['delay_manifest' => 1, 'consolidated_callback' => 1, 'delay_inline' => 1, 'lcp_inline' => 1];
            }
            if (function_exists('wpc_bg_mobile_edge_rung_capability')) {
                wpc_bg_mobile_edge_rung_capability($args);
            }
            if (function_exists('wpc_hero_rendition_capability')) {
                wpc_hero_rendition_capability($args);
            }
            if (function_exists('wpc_hero_lqip_capability')) {
                wpc_hero_lqip_capability($args);
            }
            if (function_exists('wpc_img_lqip_capability')) {
                wpc_img_lqip_capability($args);
            }
            if (function_exists('wpc_signed_artifacts_capability')) {
                wpc_signed_artifacts_capability($args);
            }

            $wpc_ucss_armed = false;
            if (function_exists('wpc_used_css_apply_demand')) {
                $wpc_ucss_armed = wpc_used_css_apply_demand($args, $url_key);
            }
            if (function_exists('wpc_atf_faces_apply_capability')) {
                wpc_atf_faces_apply_capability($args);
            }

            if (empty($args['tpl_key']) && function_exists('wpc_dispatch_tpl_key')
                && apply_filters('wpc_send_tpl_key_always', true)) {
                $wpc_dtk = wpc_dispatch_tpl_key($url_key);
                if ($wpc_dtk !== '') { $args['tpl_key'] = $wpc_dtk; }
            }

            if (function_exists('wpc_dispatch_post_mtime') && apply_filters('wpc_send_post_modified', true)) {
                $wpc_pm = wpc_dispatch_post_mtime($postID, $url);
                if ($wpc_pm !== '') { $args['post_modified'] = $wpc_pm; }
            }

            if (function_exists('wpc_visitor_kind') && apply_filters('wpc_send_visitor_fields', true)) {
                $args['visitor']   = wpc_visitor_kind((string) $url_key);
                $args['views_24h'] = function_exists('wpc_views_24h') ? wpc_views_24h((string) $url_key) : 0;
                if (function_exists('wpc_site_counts_due_today') && wpc_site_counts_due_today()) {
                    $args = array_merge($args, wpc_site_counts());
                }
            }

            $args = $this->wpc_push_corpus($args, (string) $url_key);
            if (!empty($args['html']) && function_exists('wpc_font_localizer_faces')) {
                $wpc_font_faces = wpc_font_localizer_faces();
                if (!empty($wpc_font_faces)) { $args['fonts'] = $wpc_font_faces; }
            }

            return [
                'args'      => $args,

                'transport' => ['timeout' => 2, 'blocking' => false],
                'receipt'   => [
                    'caps'     => isset($args['capabilities']) && is_array($args['capabilities']) ? implode(',', array_keys($args['capabilities'])) : '',
                    'used_css' => $wpc_ucss_armed ? 1 : 0,
                    'tpl'      => !empty($args['tpl_key']) ? 1 : 0,
                ],
            ];
        };

        $wpc_dispatch = wpc_gen_dispatch((string) $url_key, 'initCritical', $wpc_build_init);
        if (!$wpc_dispatch['sent']) {
            if (!empty($wpc_dispatch['built'])) {
                delete_transient($transient_name);
            }
            return true;
        }

        if (function_exists('wpc_crit_collector_arm')) {
            wpc_crit_collector_arm((string) $url_key);
        }

        return;
    }

    private function wpc_push_corpus(array $args, $urlKey, $corpusRetry = false)
    {
        $urlKey = ltrim((string) $urlKey, '/');
        $htmlAt = 0;
        $mobileAt = 0;
        $desktopLanes = [];
        $mobileLanes = [];
        $anonymous = $corpusRetry || wpc_dispatch_after_response_on();
        $html = function_exists('wpc_saved_page_read') ? wpc_saved_page_read($urlKey, false, $htmlAt, $desktopLanes, $anonymous) : '';
        $mobile = function_exists('wpc_saved_page_read') ? wpc_saved_page_read($urlKey, true, $mobileAt, $mobileLanes, $anonymous) : '';
        $cap = (int) apply_filters('wpc_push_corpus_cap', 8388608);
        $receipt = ['src' => 'saved', 'html_b' => strlen($html), 'html_m_b' => 0, 'css_b' => 0];
        $miss = $html === '' ? 'no-page' : '';
        if (function_exists('wpc_saved_page_stale') && function_exists('wpc_saved_page_source_mtime')
            && ($html !== '' || $mobile !== '')) {
            $sourceMtime = wpc_saved_page_source_mtime(isset($args['url']) ? (string) $args['url'] : '');
            $drops = [];
            foreach (['desktop' => [$html, $htmlAt], 'mobile' => [$mobile, $mobileAt]] as $device => $copy) {
                if ($copy[0] === '') {
                    continue;
                }
                $stale = wpc_saved_page_stale($urlKey, $device === 'mobile', $copy[0], $sourceMtime, $copy[1]);
                if ($stale['gone'] !== '' && !isset($receipt['gone_first'])) {
                    $receipt['gone_first'] = $stale['gone'];
                }
                if ($stale['kept']) {
                    $receipt['gone_kept'] = 1;
                }
                if ($stale['why'] === '') {
                    continue;
                }
                $drops[$device] = $stale['why'];
                if ($device === 'desktop') {
                    $html = '';
                    $miss = $stale['why'];
                } else {
                    $mobile = '';
                }
                if (!isset($receipt['dropped'])) {
                    $receipt['dropped'] = $stale['why'];
                }
            }
            if ($drops !== [] && function_exists('wpc_saved_page_drop')) {
                wpc_saved_page_drop($urlKey, $drops, count($drops) === 2 ? null : isset($drops['mobile']));
            }
        }
        if ($html === '' && $mobile !== '' && strlen($mobile) <= $cap
            && function_exists('wpc_policy_cohort') && wpc_policy_cohort('phone_only_corpus') === 1) {
            unset($args['html'], $args['html_mobile'], $args['css'], $args['corpus_id']);
            $args['url_only'] = 1;
            if (!isset($args['visitor'])) {
                $args['visitor'] = function_exists('wpc_visitor_kind') ? wpc_visitor_kind($urlKey) : 'bot';
            }
            if (!isset($args['views_24h'])) {
                $args['views_24h'] = function_exists('wpc_views_24h') ? wpc_views_24h($urlKey) : 0;
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('push-corpus', $urlKey, '', ['src' => '', 'html_b' => 0, 'miss' => 'no-page',
                    'sent' => 'url-only', 'html_m_b' => strlen($mobile)]
                    + array_intersect_key($receipt, ['gone_first' => 1, 'gone_kept' => 1, 'dropped' => 1]));
            }
            return $args;
        }
        if ($html === '' || strlen($html) > $cap) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('push-corpus', $urlKey, '', ['src' => '', 'html_b' => 0, 'miss' => $html === '' ? $miss : 'cap']
                    + array_intersect_key($receipt, ['gone_first' => 1, 'gone_kept' => 1, 'dropped' => 1]));
            }
            return $args;
        }
        if ($mobile === '' && function_exists('wpc_device_conditional_marker') && function_exists('wpc_phone_wait_step')
            && !(function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_phone_copy_defer') === 1)
            && ($phoneMarker = wpc_device_conditional_marker($html)) !== '') {
            $receipt['phone_wait'] = function_exists('wpc_gen_dispatch_class') && wpc_gen_dispatch_class() !== 'automatic'
                ? 'human'
                : wpc_phone_wait_step($urlKey, isset($args['url']) ? (string) $args['url'] : '', $phoneMarker);
            if ($receipt['phone_wait'] === 'pending') {
                unset($args['html'], $args['html_mobile'], $args['css'], $args['corpus_id']);
                $args['phone_pending'] = 1;
                return $args;
            }
        }
        $args['html'] = $html;
        $used = strlen($html);
        $corpusId = '';
        if (function_exists('wpc_crit_corpus_record')) {
            $stampParts = function_exists('wpc_crit_corpus_stamp_parts') ? wpc_crit_corpus_stamp_parts(wpc_crit_corpus_record($urlKey, $html, 'desktop')) : [];
            $corpusId = $stampParts !== [] ? (string) $stampParts['id'] : '';
        }
        if ($corpusId === '' && function_exists('wpc_crit_corpus_id')) {
            $corpusId = wpc_crit_corpus_id($html);
        }
        if ($corpusId !== '') {
            $args['corpus_id'] = $corpusId;
        }
        $corpusOn = (bool) apply_filters('wpc_push_css_corpus', true);
        if ($corpusOn && !class_exists('wps_ic_crit_corpus') && function_exists('wpc_cron_lane_load_core')) {
            wpc_cron_lane_load_core();
        }
        if ($corpusOn && class_exists('wps_ic_crit_corpus')) {
            $css = '';
            $sheets = [];
            try {
                $corpus = new wps_ic_crit_corpus();
                $css = (string) $corpus->corpus_from_html($html, min(4.0, $this->wpc_push_timeout()), (string) ($args['url'] ?? ''));
                $sheets = (array) $corpus->corpus_sheets;
            } catch (\Throwable $e) {
                $css = '';
            }
            foreach (['read', 'empty', 'missing', 'left-out'] as $state) {
                $receipt[$state === 'left-out' ? 'left_out' : $state] = count(array_keys($sheets, $state, true));
            }
            foreach (['missing', 'empty'] as $state) {
                $first = array_search($state, $sheets, true);
                if ($first !== false) {
                    $receipt[$state . '_first'] = substr((string) strtok((string) $first, '?'), 0, 160);
                }
            }
            if ($css !== '' && $used + strlen($css) <= $cap) {
                $args['css'] = $css;
                $used += strlen($css);
            }
        }
        $savedAt = $htmlAt;
        if ($mobile !== '' && $mobile !== $html && $used + strlen($mobile) <= $cap) {
            $args['html_mobile'] = $mobile;
            $args['saved_at_mobile'] = $mobileAt;
            $used += strlen($mobile);
            $mobileId = function_exists('wpc_crit_corpus_id') ? wpc_crit_corpus_id($mobile) : '';
            if ($mobileId !== '' && $mobileId !== $corpusId) {
                $args['corpus_id_mobile'] = $mobileId;
            }
        }
        if (!isset($args['html_mobile'])) {
            if ($mobile === '') {
                $args['html_device'] = 'desktop';
            } elseif ($mobile === $html) {
                $args['html_device'] = 'both_identical';
            }
        }
        if ($savedAt > 0) {
            $args['saved_at'] = $savedAt;
        }
        $lanes = ['v' => 1];
        if ($desktopLanes !== []) { $lanes['desktop'] = ['saved_at' => $htmlAt] + $desktopLanes; }
        if (isset($args['html_mobile']) && $mobileLanes !== []) { $lanes['mobile'] = ['saved_at' => $mobileAt] + $mobileLanes; }
        if (count($lanes) > 1 && $used + strlen((string) json_encode($lanes)) <= $cap) { $args['css_lanes'] = $lanes; }
        if (function_exists('wpc_menu_candidates_on') && wpc_menu_candidates_on() && class_exists('wps_ic_js_delay_v3')) {
            $candidates = wps_ic_js_delay_v3::wpc_menu_push_candidates($urlKey, $html, isset($args['html_mobile']) ? $mobile : '');
            if ($candidates !== [] && $used + strlen((string) json_encode($candidates)) <= $cap) {
                $args['menu_toggle_candidates'] = $candidates;
            }
        }
        if (function_exists('wpc_cache_first_log')) {
            $receipt['html_m_b'] = isset($args['html_mobile']) ? strlen($args['html_mobile']) : 0;
            $receipt['html_device'] = isset($args['html_device']) ? $args['html_device'] : '';
            $receipt['css_b'] = isset($args['css']) ? strlen((string) $args['css']) : 0;
            $receipt['saved_at'] = $savedAt;
            wpc_cache_first_log('push-corpus', $urlKey, '', $receipt);
        }
        return $args;
    }

    private function wpc_push_timeout()
    {
        $humanAdminAjax = function_exists('wp_doing_ajax') && wp_doing_ajax()
            && function_exists('is_user_logged_in') && is_user_logged_in()
            && function_exists('current_user_can') && current_user_can('manage_options');
        $backgroundRequest = wpc_warm_request()
            || (function_exists('wp_doing_cron') && wp_doing_cron());
        return (float) apply_filters('wpc_push_html_timeout', $humanAdminAjax ? 5 : ($backgroundRequest ? 15 : 1.5));
    }

    public function sendCriticalUrl($realUrl = '', $postID = 0, $timeout = 20)
    {
        wpc_close_output_buffers(false);

        ob_start();
        $type = 'meta';

        if (empty($realUrl)) {
            if ($postID === 'home' || !$postID || $postID == 0) {

                $homePage = get_option('page_on_front');
                $blogPage = get_option('page_for_posts');

                if (!$homePage) {
                    $url = home_url();
                } else {
                    $url = get_permalink($homePage);
                }

                $pages[$postID] = urldecode($url);

                if ($blogPage !== 0 && $blogPage !== '0' && $blogPage !== $homePage) {
                    $url = get_permalink($blogPage);
                }

                $pages[$postID] = urldecode($url);
            } else {
                $url = get_permalink($postID);
                $pages[$postID] = urldecode($url);
            }

            $url_key = $this->url_key_class->setup($url);
        } else {
            $pages[$postID] = urldecode($realUrl);
            $url_key = $this->url_key_class->setup($realUrl);
            $url = $realUrl;
        }

        if ($this->criticalExists()) {
            wp_send_json_success('Exists');
        }

        $url = rtrim($url, '?');
        $this->initCritical($postID, $url, $url_key, $type, $pages);
    }

    public function saveBenchmark($urlKey, $uuid)
    {

        $this->debugPageSpeed('start benchmark inside');

        $parsedData = [];
        $jobStatus = [];
        $critical_path = WPS_IC_CRITICAL . $urlKey . '/';
        $cache = new wps_ic_cache_integrations();

        if (!function_exists('download_url')) {
            require_once(ABSPATH . 'wp-admin/includes/file.php');
        }

        $stats = get_option(WPS_IC_TESTS);
        $attempt = 0;

        $this->debugPageSpeed(WPS_IC_PAGESPEED_RESULTS_HOME . $uuid);

        do {
            $results = wp_remote_get(WPS_IC_PAGESPEED_RESULTS_HOME . $uuid, [
                'headers' => ['user-agent' => WPS_IC_API_USERAGENT]
            ]);

            $this->debugPageSpeed(print_r($results,true));

            if (is_wp_error($results)) {
                $jobStatus['benchmark-failed'] = true;
                break;
            }

            $body = wp_remote_retrieve_body($results);
            $data = json_decode($body, true);

            $this->debugPageSpeed('----');
            $this->debugPageSpeed(print_r($data,true));

            if (json_last_error() !== JSON_ERROR_NONE || empty($data)) {
                $jobStatus['benchmark-failed'] = true;
                break;
            }

            $statusGiven = isset($data['status']);
            $psiStatus = $statusGiven ? (string) $data['status'] : 'complete';
            if ((int) wp_remote_retrieve_response_code($results) === 404 || isset($data['error'])
                || in_array($psiStatus, ['failed', 'error'], true)) {
                $this->forgetPsiUuid($uuid);
                $jobStatus['benchmark-lost'] = $psiStatus;
                break;
            }

            if ($psiStatus !== 'complete') {
                $jobStatus['benchmark-pending'] = $psiStatus;
                $this->armPsiPoll($urlKey, $uuid, $attempt);
                $jobStatus['benchmark-pending-rescheduled'] = true;
                break;
            }

            $parsedData['desktop']['before']['performanceScore'] = $data['desktop']['beforeScore'] ?? null;
            $parsedData['desktop']['after']['performanceScore'] = $data['desktop']['afterScore'] ?? null;

            $parsedData['desktop']['before']['pageSize'] = $data['desktop']['beforePageSize'] ?? null;
            $parsedData['desktop']['after']['pageSize'] = $data['desktop']['afterPageSize'] ?? null;

            $parsedData['desktop']['before']['requests'] = $data['desktop']['beforeRequests'] ?? null;
            $parsedData['desktop']['after']['requests'] = $data['desktop']['afterRequests'] ?? null;

            $parsedData['desktop']['before']['ttfb'] = $data['desktop']['beforeTTFB'] ?? null;
            $parsedData['desktop']['after']['ttfb'] = $data['desktop']['afterTTFB'] ?? null;

            $parsedData['mobile']['before']['performanceScore'] = $data['mobile']['beforeScore'] ?? null;
            $parsedData['mobile']['after']['performanceScore'] = $data['mobile']['afterScore'] ?? null;

            $parsedData['mobile']['before']['pageSize'] = $data['mobile']['beforePageSize'] ?? null;
            $parsedData['mobile']['after']['pageSize'] = $data['mobile']['afterPageSize'] ?? null;

            $parsedData['mobile']['before']['requests'] = $data['mobile']['beforeRequests'] ?? null;
            $parsedData['mobile']['after']['requests'] = $data['mobile']['afterRequests'] ?? null;

            $parsedData['mobile']['before']['ttfb'] = $data['mobile']['beforeTTFB'] ?? null;
            $parsedData['mobile']['after']['ttfb'] = $data['mobile']['afterTTFB'] ?? null;

            $this->debugPageSpeed(print_r($parsedData,true));

            $scoresPresent = is_numeric($parsedData['desktop']['before']['performanceScore'])
                && is_numeric($parsedData['desktop']['after']['performanceScore'])
                && is_numeric($parsedData['mobile']['before']['performanceScore'])
                && is_numeric($parsedData['mobile']['after']['performanceScore']);
            if (!$scoresPresent && !$statusGiven) {
                $jobStatus['benchmark-pending'] = 'no-status';
                $this->armPsiPoll($urlKey, $uuid, $attempt);
                $jobStatus['benchmark-pending-rescheduled'] = true;
                break;
            }
            if (!$scoresPresent) {
                $this->forgetPsiUuid($uuid);
                $jobStatus['benchmark-lost'] = 'no-scores';
                break;
            }

            $stats['home'] = $parsedData;
            update_option(WPS_IC_TESTS, $stats);
            delete_transient('wpc_initial_test');
            update_option(WPS_IC_LITE_GPS, ['result' => $parsedData, 'failed' => false, 'lastRun' => time()]);
            $jobStatus['benchmark-success'] = true;
            break;

        } while ($attempt <= 3);

        return $jobStatus;
    }

    private function armPsiPoll($urlKey, $uuid, $attempt)
    {
        if ($attempt === 0 && function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
            && !wp_next_scheduled('wpc_psi_poll', [$urlKey, $uuid])) {
            wp_schedule_single_event(time() + 45, 'wpc_psi_poll', [$urlKey, $uuid]);
        }
    }

    private function forgetPsiUuid($uuid)
    {
        if ((string) get_transient('wpc_psi_uuid') === (string) $uuid) {
            delete_transient('wpc_psi_uuid');
            delete_transient('wpc_psi_dispatched_at');
        }
    }

    public function debugPageSpeed($message)
    {
        if (get_option('wps_ps_debug') == 'true') {
            $log_file = WPS_IC_LOG . 'pagespeed-log-' . date('d-m-Y') . '.txt';
            $time = current_time('mysql');

            if (!touch($log_file)) {
                error_log("Failed to create log file: $log_file");
            }

            $log = file_get_contents($log_file);
            $log .= '[' . $time . '] - ' . $message . "\r\n";
            wpc_fs_put($log_file, $log);
        }
    }

    public function criticalExistsAjax($url = '')
    {

        if (!empty($url)) {
            $this->urlKey = $this->url_key_class->setup($url);
        }

        if (file_exists(WPS_IC_CRITICAL . $this->urlKey . '/critical_desktop.css')) {
            return WPS_IC_CRITICAL . $this->urlKey . '/critical_desktop.css';
        } else {
            return false;
        }
    }

    public function sendCriticalUrlGetAssets($url = '', $postID = 0)
    {
        global $post;
        $type = 'post_meta';

        if ($postID === 'home') {
            $url = home_url();
            $type = 'option';
        } elseif (!$postID || $postID == 0) {

            $homePage = get_option('page_on_front');
            $blogPage = get_option('page_for_posts');

            if (!$homePage) {
                $post['post_name'] = 'Home';
                $post = (object)$post;
                $url = home_url();
            } else {
                $post = get_post($homePage);
                $url = get_permalink($homePage);
            }

            if ($blogPage !== 0 && $blogPage !== '0' && $blogPage !== $homePage) {
                $post = get_post($blogPage);
                $url = get_permalink($blogPage);
            }
        } else {
            $post = get_post($postID);
            $url = get_permalink($postID);
        }

        $args = ['url' => $url];

        $interactive = function_exists('wp_doing_ajax') && wp_doing_ajax()
            && !wpc_warm_request()
            && function_exists('current_user_can') && current_user_can('manage_options');

        if (get_transient('wpc_v1_assets_down515')) {
            return false;
        }
        $call = wpc_tls_request('wp_remote_post', self::$API_ASSETS_URL, ['timeout' => (int) apply_filters('wpc_gen_dispatch_timeout', $interactive ? 45 : 12), 'body' => $args, 'user-agent' => WPS_IC_API_USERAGENT]);

        if (is_wp_error($call)) {
            if ($call->get_error_code() !== 'wpc_net_breaker') {
                set_transient('wpc_v1_assets_down515', 1, (int) apply_filters('wpc_v1_assets_breaker_s', 900));
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('v2-assets-unreachable', '', '', ['err' => substr((string) $call->get_error_message(), 0, 80)]);
            }
            return false;
        }

        $body = wp_remote_retrieve_body($call);
        if (!empty($body)) {

            if ($type == 'post_meta') {
                update_post_meta($post->ID, 'wpc_critical_assets', $body);
            } else {
                update_option('wpc_critical_assets_home', $body);
            }

            return $body;
        } else {

            if ($type == 'post_meta') {
                update_post_meta($post->ID, 'wpc_critical_assets', 'unable');
            } else {
                update_option('wpc_critical_assets_home', 'unable');
            }

            return json_encode(['img' => 0, 'js' => 0, 'css' => 0]);
        }
    }

    public function generateCriticalAjax($sync = false, $via = 'generateCriticalAjax', $policyGeneration = '', $corpusRetry = '')
    {

        $wpc_force_query = $policyGeneration === '' && !empty($_GET['forceCritical']);
        $wpc_forced_by_human = $wpc_force_query || ($policyGeneration === '' && !empty($GLOBALS['wpc_critical_generate_forced']));
        if (!$wpc_forced_by_human && function_exists('wpc_gen_backoff_active') && wpc_gen_backoff_active()) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('gen-backoff-deferred', (string) $this->urlKey, '', ['path' => 'kick']);
            }
            return ['sent' => false, 'refused' => 'backoff'];
        }

        if (!$wpc_forced_by_human && function_exists('wpc_gen_landless_parked') && wpc_gen_landless_parked((string) $this->urlKey)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('gen-parked-deferred', (string) $this->urlKey, '', ['path' => 'kick']);
            }
            return ['sent' => false, 'refused' => 'parked'];
        }

        if (!$wpc_forced_by_human && function_exists('wpc_land_cooldown_active') && wpc_land_cooldown_active($this->urlKey)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('land-cooldown-deferred', (string) $this->urlKey, '', ['path' => 'kick']);
            }
            return ['sent' => false, 'refused' => 'land-cooldown'];
        }
        if (!$wpc_forced_by_human && function_exists('wpc_gen_served_hold_remaining') && ($servedHoldLeft = wpc_gen_served_hold_remaining((string) $this->urlKey)) > 0) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('gen-hold-deferred', (string) $this->urlKey, '', ['path' => 'kick', 'left' => $servedHoldLeft]);
            }
            return ['sent' => false, 'refused' => 'served-hold'];
        }

        if (apply_filters('wpc_gen_single_flight', true) && !$wpc_force_query && !empty($this->urlKey)) {
            $wpc_ksf = 'wpc_gen_sf_' . $this->urlKey;
            if (!$wpc_forced_by_human && function_exists('wpc_gen_repush_holds') && wpc_gen_repush_holds((string) $this->urlKey)) {
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('gen-single-flight', (string) $this->urlKey, '', ['path' => 'kick', 'skip' => 1, 'repush' => 1]);
                }
                return ['sent' => false, 'refused' => 'single-flight'];
            }
            if (!add_option($wpc_ksf, time(), '', 'no')) {
                $wpc_ksf_at = (int) get_option($wpc_ksf);
                if ($wpc_ksf_at && (time() - $wpc_ksf_at) < ($wpc_forced_by_human ? 15 : 120)) {
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('gen-single-flight', (string) $this->urlKey, '', ['path' => 'kick', 'skip' => 1]);
                    }
                    return ['sent' => false, 'refused' => 'single-flight'];
                }
                update_option($wpc_ksf, time());
            }
        }

        $wpc_interactive = $wpc_forced_by_human && !empty($GLOBALS['wpc_critical_generate_forced'])
            && function_exists('wp_doing_ajax') && wp_doing_ajax()
            && !wpc_warm_request()
            && function_exists('current_user_can') && current_user_can('manage_options');
        $wpc_dtimeout = (int) apply_filters('wpc_gen_dispatch_timeout', $wpc_interactive ? 45 : 5);

        $wpc_build_ajax = function ($uuid) use ($sync, $wpc_dtimeout, $corpusRetry) {
            $args = ['url' => urldecode($this->serverRequest), 'version' => (defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : (class_exists('wps_ic') ? wps_ic::$version : ''))];
            $wpc_options = get_option(WPS_IC_OPTIONS);
            if (is_array($wpc_options) && !empty($wpc_options['api_key'])) {
                $args['apikey'] = (string) $wpc_options['api_key'];
            }

            if ($sync) {
                $args['sync'] = 1;
            }

            $delay_settings = function_exists('wpc_levered_settings') ? wpc_levered_settings(get_option(WPS_IC_SETTINGS)) : get_option(WPS_IC_SETTINGS);
            if (is_array($delay_settings) && !empty($delay_settings['delay-js-v2']) && $delay_settings['delay-js-v2'] == '1'
                && (!isset($delay_settings['delay-js-v3']) || $delay_settings['delay-js-v3'] != '0')
                && apply_filters('wpc_delay_manifest_capability', true)) {

                $args['capabilities'] = ['delay_manifest' => 1, 'consolidated_callback' => 1, 'delay_inline' => 1, 'lcp_inline' => 1];
            }
            if (function_exists('wpc_bg_mobile_edge_rung_capability')) {
                wpc_bg_mobile_edge_rung_capability($args);
            }
            if (function_exists('wpc_hero_rendition_capability')) {
                wpc_hero_rendition_capability($args);
            }
            if (function_exists('wpc_hero_lqip_capability')) {
                wpc_hero_lqip_capability($args);
            }
            if (function_exists('wpc_img_lqip_capability')) {
                wpc_img_lqip_capability($args);
            }
            if (function_exists('wpc_signed_artifacts_capability')) {
                wpc_signed_artifacts_capability($args);
            }

            $wpc_ucss_armed = false;
            if (function_exists('wpc_used_css_apply_demand') && !empty($this->urlKey)) {
                $wpc_ucss_armed = wpc_used_css_apply_demand($args, $this->urlKey);
            }
            if (function_exists('wpc_atf_faces_apply_capability')) {
                wpc_atf_faces_apply_capability($args);
            }

            if (empty($args['tpl_key']) && !empty($this->urlKey) && function_exists('wpc_dispatch_tpl_key')
                && apply_filters('wpc_send_tpl_key_always', true)) {
                $wpc_dtk = wpc_dispatch_tpl_key($this->urlKey);
                if ($wpc_dtk !== '') { $args['tpl_key'] = $wpc_dtk; }
            }

            if (function_exists('wpc_dispatch_post_mtime') && apply_filters('wpc_send_post_modified', true)) {
                $post_mtime = wpc_dispatch_post_mtime(0, urldecode($this->serverRequest));
                if ($post_mtime !== '') { $args['post_modified'] = $post_mtime; }
            }

            if (function_exists('wpc_visitor_kind') && apply_filters('wpc_send_visitor_fields', true)) {
                $args['visitor']   = wpc_visitor_kind((string) $this->urlKey);
                $args['views_24h'] = function_exists('wpc_views_24h') ? wpc_views_24h((string) $this->urlKey) : 0;
                if (function_exists('wpc_site_counts_due_today') && wpc_site_counts_due_today()) {
                    $args = array_merge($args, wpc_site_counts());
                }
            }

            $args = $this->wpc_push_corpus($args, (string) $this->urlKey, $corpusRetry !== '');
            if (empty($args['fonts']) && function_exists('wpc_font_localizer_faces')) {
                $wpc_font_faces = wpc_font_localizer_faces();
                if (!empty($wpc_font_faces)) { $args['fonts'] = $wpc_font_faces; }
            }
            return [
                'args'      => $args,
                'form'      => true,
                'transport' => ['timeout' => $wpc_dtimeout, 'sslverify' => wpc_service_sslverify(self::$API_URL), 'user-agent' => WPS_IC_API_USERAGENT],
                'receipt'   => [
                    'caps'     => isset($args['capabilities']) && is_array($args['capabilities']) ? implode(',', array_keys($args['capabilities'])) : '',
                    'used_css' => $wpc_ucss_armed ? 1 : 0,
                    'tpl'      => !empty($args['tpl_key']) ? 1 : 0,
                ],
            ];
        };

        $wpc_dispatch = wpc_gen_dispatch((string) $this->urlKey, (string) $via, $wpc_build_ajax, $policyGeneration, $corpusRetry);
        if (!$wpc_dispatch['sent']) {
            return ['sent' => false, 'refused' => (string) $wpc_dispatch['refused']];
        }
        $call = $wpc_dispatch['response'];
        $body = $wpc_dispatch['body'];

        $dispatch_code = is_wp_error($call) ? 0 : (int) wp_remote_retrieve_response_code($call);
        if ($wpc_interactive && !empty($this->urlKey) && ($dispatch_code === 0 || $dispatch_code >= 500) && strlen((string) $body) < 32) {
            $fail_lock_key = 'wpc_gen_sf_' . $this->urlKey;
            if (get_option($fail_lock_key) !== false) {
                update_option($fail_lock_key, time() - 100); 
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('gen-lock-shortened', (string) $this->urlKey, '', ['code' => $dispatch_code]);
            }
        }

        $body = trim((string) $body);
        $dispatchAck = $body !== '' && $body[0] === '{' ? json_decode($body, true) : null;

        if (is_array($dispatchAck) && !empty($dispatchAck['artifact']) && is_string($dispatchAck['artifact'])) {
            $body = trim($dispatchAck['artifact']);
        }

        $serviceUuid = '';
        foreach (['pending_uuid', 'crit_uuid', 'uuid'] as $ackKey) {
            if (is_array($dispatchAck) && !empty($dispatchAck[$ackKey])) {
                $serviceUuid = preg_replace('/[^A-Za-z0-9-]/', '', (string) $dispatchAck[$ackKey]);
                break;
            }
        }
        if ($serviceUuid !== '' && !empty($this->urlKey)) {
            set_transient('wpc_critical_uuid_' . $this->urlKey, $serviceUuid, 60 * 30);
            if (defined('WPS_IC_CRITICAL')) {
                $critDir = WPS_IC_CRITICAL . $this->urlKey . '/';
                if (!is_dir($critDir)) {
                    @mkdir($critDir, 0777, true);
                }
                wpc_crit_meta_write($critDir . 'uuid.txt', $serviceUuid);
            }
            if ((string) wp_remote_retrieve_header($call, 'x-wpc-debounced') !== '' && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('gen-debounced-repoint', (string) $this->urlKey, '', ['uuid' => substr($serviceUuid, 0, 8)]);
            }
        }
        if ($body !== '' && $body[0] !== '{'
            && preg_match('#([0-9a-f]{4})/([0-9a-f-]{16,})-(?:desktop|mobile)\.css#i', $body, $wpc_pm)) {
            $wpc_up  = $wpc_pm[1];
            $wpc_uid = $wpc_pm[2];
            $wpc_base = (function_exists('wpc_crit_artifact_base') ? wpc_crit_artifact_base() : 'https://critical-css-mc.b-cdn.net/') . $wpc_up . '/' . $wpc_uid;
            $wpc_sync_epoch = (string) wp_remote_retrieve_header($call, 'x-wpc-epoch');
            $this->saveCriticalCss($this->urlKey, [
                'url'   => ['desktop' => $wpc_base . '-desktop.css', 'mobile' => $wpc_base . '-mobile.css'],
                'uuid'  => $wpc_uid,
                'via'   => 'sync',
                'epoch' => $wpc_sync_epoch !== '' ? $wpc_sync_epoch : null,
                'corpus_id' => is_array($dispatchAck) && !empty($dispatchAck['corpus_id']) ? $dispatchAck['corpus_id'] : '',
            ], 'meta', urldecode((string) $this->serverRequest));
        } elseif (strlen($body) > 128 && empty($wpc_dispatch['answer']['refused'])
            && !(is_array($dispatchAck) && !empty($dispatchAck['error_type']))
            && ($body[0] !== '{' || (is_array($dispatchAck) && !empty($dispatchAck['url'])))) {
            $this->saveCriticalCss($this->urlKey, $body);
        }

        $dispatchLanded = false;
        if (!empty($this->urlKey) && defined('WPS_IC_CRITICAL')) {
            $collectDir = rtrim(WPS_IC_CRITICAL, '/') . '/' . $this->urlKey . '/';
            $dispatchLanded = @filesize($collectDir . 'critical_desktop.css') > 64
                && trim((string) @file_get_contents($collectDir . 'land_uuid.txt')) !== ''
                && trim((string) @file_get_contents($collectDir . 'land_uuid.txt')) === trim((string) @file_get_contents($collectDir . 'uuid.txt'));
            if (!$dispatchLanded && function_exists('wpc_crit_collector_arm')) {
                wpc_crit_collector_arm((string) $this->urlKey);
            }
        }
        return [
            'sent'   => true,
            'uuid'   => $serviceUuid !== '' ? $serviceUuid : (string) $wpc_dispatch['uuid'],
            'answer' => (array) $wpc_dispatch['answer'],
            'landed' => $dispatchLanded,
        ];
    }

    private function pullRefused($urlKey, $uuid, $uuidSource, $why, array $ptr = [])
    {
        $uuid = preg_replace('/[^a-f0-9-]/i', '', (string) $uuid);
        $this->lastPullRefusal = ['uuid' => $uuid, 'why' => $why];
        if ($uuidSource === 'pointer' && strlen($uuid) >= 8 && function_exists('wpc_crit_pull_refused')) {
            if ($ptr === [] && (string) ($this->lastPointer['crit_uuid'] ?? '') === $uuid) {
                $ptr = $this->lastPointer;
            }
            wpc_crit_pull_refused((string) $urlKey, $uuid, $why, $ptr);
        }
        return false;
    }

    private function saveRefusalWhy($saved)
    {
        $saved = is_array($saved) ? $saved : [];
        if ($this->landRefusal !== '') {
            return $this->landRefusal;
        }
        $map = ['purge-stale-kept' => 'stale_home_kept', 'duplicate' => 'duplicate', 'older-skipped' => 'older_skipped'];
        if (isset($map[(string) ($saved['critical-css'] ?? '')])) {
            return $map[(string) $saved['critical-css']];
        }
        return !empty($saved['critical-failed']['shape']) ? 'refused_shape' : 'land_not_written';
    }

    public function fetchLatestPointerUuid($urlKey)
    {
        $this->lastPointer = [];
        if (!function_exists('get_option') || !defined('WPS_IC_OPTIONS')) {
            return '';
        }
        $opts   = get_option(WPS_IC_OPTIONS);
        $apikey = is_array($opts) && !empty($opts['api_key']) ? (string) $opts['api_key'] : '';
        if ($apikey === '') {
            return '';
        }
        $u = defined('WPS_IC_CRITICAL') ? trim((string) @file_get_contents(rtrim(WPS_IC_CRITICAL, '/') . '/' . $urlKey . '/url.txt')) : '';
        if ($u === '' && class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'getUrlFromKey')) {
            $u = (string) wps_ic_url_key::getUrlFromKey($urlKey);
        }
        if ($u === '' && function_exists('home_url')) {

            if (ltrim((string) (new wps_ic_url_key())->setup(home_url('/')), '/') === ltrim((string) $urlKey, '/')) {
                $u = home_url('/');
            } else {
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('pointer-unresolvable-key', (string) $urlKey, '', []);
                }
                return '';
            }
        }

        $ptr = wpc_crit_pointer_url($apikey, $u);
        if ($ptr === '') {
            return '';
        }
        $r = wp_remote_get($ptr, ['timeout' => 3, 'user-agent' => WPS_IC_API_USERAGENT]);
        if (is_wp_error($r) || (int) wp_remote_retrieve_response_code($r) !== 200) {
            if (!is_wp_error($r) && (int) wp_remote_retrieve_response_code($r) === 404 && function_exists('wpc_warm_home_pointer_note')) {
                wpc_warm_home_pointer_note($urlKey, false);
            }
            return '';
        }
        $j = json_decode((string) wp_remote_retrieve_body($r), true);
        if (!is_array($j)) {
            return '';
        }
        if (function_exists('wpc_warm_home_pointer_note')) {
            wpc_warm_home_pointer_note($urlKey, !empty($j['crit_uuid']));
        }
        if (function_exists('wpc_crit_latest_key_foreign') && wpc_crit_latest_key_foreign($j, $u)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('crit-latest-key-mismatch', (string) $urlKey, (string) $u, ['via' => 'pointer']);
            }
            $this->pullRefused($urlKey, preg_replace('/[^a-f0-9-]/i', '', (string) ($j['crit_uuid'] ?? '')), 'pointer', 'key_mismatch', ['pull_refused' => !empty($j['pull_refused']) ? 1 : 0, 'at' => (int) ($j['at'] ?? 0)]);
            return '';
        }

        if (isset($j['crit_epoch_min'])) {
            $epochFloor = (int) $j['crit_epoch_min'];
            if ($epochFloor !== (int) get_option('wpc_crit_epoch_min', 0)) {
                update_option('wpc_crit_epoch_min', $epochFloor, false);
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('crit-epoch-floor', (string) $urlKey, '', ['min' => $epochFloor]);
                }
            }
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('crit-pointer-resolve', (string) $urlKey, '', ['ready' => (int) ($j['ready'] ?? 0)]);
        }

        $this->lastPointer = [
            'obs' => preg_replace('/[^a-f0-9-]/i', '', (string) ($j['obs_uuid'] ?? '')),
            'sha' => (isset($j['rest_sha256']) && is_array($j['rest_sha256'])) ? $j['rest_sha256'] : [],
            'crit_uuid' => preg_replace('/[^a-f0-9-]/i', '', (string) ($j['crit_uuid'] ?? '')),
            'pull_refused' => !empty($j['pull_refused']) ? 1 : 0,
            'at' => (int) ($j['at'] ?? 0),
        ];
        if (function_exists('wpc_used_css_observation_on') && wpc_used_css_observation_on()) {
            $this->lastPointer = wpc_used_css_observation_opts($this->lastPointer, $j);
            $this->lastPointer['observation_lanes'] = [];
            foreach (['union' => 'used_css', 'mobile' => 'used_css_mobile', 'desktop' => 'used_css_desktop'] as $lane => $artifact) {
                if (!empty($j['artifacts'][$artifact]) && is_string($j['artifacts'][$artifact])) { $this->lastPointer['observation_lanes'][$lane] = $j['artifacts'][$artifact]; }
            }
        }
        return preg_replace('/[^a-f0-9-]/i', '', (string) ($j['crit_uuid'] ?? ''));
    }

    public function pullDerivedArtifacts($urlKey = '', $uuid = '', $force = false, $rev = 0, array $channel = [])
    {
        $this->lastPullRefusal = [];
        if (empty($urlKey)) {
            $urlKey = (string) $this->urlKey;
        }
        if (empty($urlKey) || !defined('WPS_IC_CRITICAL')) {
            return false;
        }
        $cd = rtrim(WPS_IC_CRITICAL, '/') . '/' . $urlKey . '/';

        if (@is_file($cd . 'stale.txt')) {
            $force = true;
            if (function_exists('wpc_crit_purge_stale_home') && wpc_crit_purge_stale_home((string) $urlKey)) {
                return $this->pullRefused($urlKey, $uuid, (($channel['via'] ?? '') === 'pointer') ? 'pointer' : 'caller', 'stale_home_kept');
            }
        }
        if (!$force && @filesize($cd . 'critical_desktop.css') > 64 && @filesize($cd . 'critical_mobile.css') > 64) {
            $this->pullRefused($urlKey, (string) ($this->lastPointer['crit_uuid'] ?? ''), 'pointer', 'pull_not_forced_files_present');
            return true; 
        }

        $uuidSource = (isset($channel['via']) && $channel['via'] === 'pointer') ? 'pointer' : 'caller';
        if (empty($uuid)) {
            $uuidSource = 'held';
            $uuid = (string) get_transient('wpc_critical_uuid_' . $urlKey);
            if ($uuid === '') {

                if (@is_readable($cd . 'dispatch_ts.txt')) {
                    $uuid = trim((string) @file_get_contents($cd . 'uuid.txt'));
                } elseif (@is_readable($cd . 'uuid.txt')) {
                    @unlink($cd . 'uuid.txt');
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('uuid-no-dispatch-stamp', (string) $urlKey, '', ['path' => 'pull']);
                    }
                }
            }
        }
        $uuid = preg_replace('/[^a-f0-9-]/i', '', (string) $uuid);
        if (strlen($uuid) < 8) {

            $uuid = $this->fetchLatestPointerUuid($urlKey);
            $uuidSource = 'pointer';
            if (strlen($uuid) < 8) {
                return false;
            }
        }

        if ($force && ($channel['via'] ?? '') !== 'amendment' && !@is_file($cd . 'stale.txt')
            && @filesize($cd . 'critical_desktop.css') > 64 && @filesize($cd . 'critical_mobile.css') > 64
            && trim((string) @file_get_contents($cd . 'land_uuid.txt')) === $uuid
            && (int) $rev <= max(1, (int) @file_get_contents($cd . 'land_rev.txt'))) {
            return true;
        }

        if (@is_file($cd . 'stale.txt') && trim((string) @file_get_contents($cd . 'land_uuid.txt')) === $uuid) {
            $pointerUuid = $this->fetchLatestPointerUuid($urlKey);
            if ($pointerUuid === '' || $pointerUuid === $uuid) {

                if ($pointerUuid === $uuid
                    && (time() - (int) @file_get_contents($cd . 'dispatch_ts.txt')) > (int) apply_filters('wpc_stale_moot_after_s', 600)) {
                    @unlink($cd . 'stale.txt');
                    if (function_exists('wp_next_scheduled') && function_exists('wpc_pl_sched')
                        && !wp_next_scheduled('wpc_crit_redispatch', [(string) $urlKey])) {
                        wpc_pl_sched(time() + 30, 'wpc_crit_redispatch', [(string) $urlKey]);
                    }
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('stale-moot-heal', (string) $urlKey, '', ['uuid' => substr($uuid, 0, 8)]);
                    }
                    return true;
                }
                return false;
            }
            $uuid = $pointerUuid;
            $uuidSource = 'pointer';
        }

        if (function_exists('wpc_under_pressure') && wpc_under_pressure()) {
            return $this->pullRefused($urlKey, $uuid, $uuidSource, 'under_pressure');
        }

        $askService = ($channel['via'] ?? '') !== 'webhook';
        if ($askService && $this->serviceWithholdsGeneration((string) $urlKey, $uuid, $uuidSource, $channel, $cd)) {
            return $this->pullRefused($urlKey, $uuid, $uuidSource, $this->withheldWhy);
        }
        $askedUuid = $uuid;
        $base = (function_exists('wpc_crit_artifact_href') ? wpc_crit_artifact_href($uuid, '') : 'https://critical-css-mc.b-cdn.net/' . substr($uuid, 0, 4) . '/' . $uuid);

        $cacheBust = '?t=' . time();
        $getOnly = !empty($channel['get_only']);
        $head = $getOnly ? null : wp_remote_head($base . '-mobile.css' . $cacheBust, ['timeout' => 3, 'user-agent' => WPS_IC_API_USERAGENT]);
        if (!$getOnly && (is_wp_error($head) || (int) wp_remote_retrieve_response_code($head) !== 200)) {

            $pointerUuidAfterMiss = $this->fetchLatestPointerUuid($urlKey);
            if ($pointerUuidAfterMiss === '' || $pointerUuidAfterMiss === $uuid) {
                return $this->pullRefused($urlKey, $pointerUuidAfterMiss !== '' ? $pointerUuidAfterMiss : $uuid, $pointerUuidAfterMiss !== '' ? 'pointer' : $uuidSource, 'mobile_head_miss');
            }
            $base = (function_exists('wpc_crit_artifact_href') ? wpc_crit_artifact_href($pointerUuidAfterMiss, '') : 'https://critical-css-mc.b-cdn.net/' . substr($pointerUuidAfterMiss, 0, 4) . '/' . $pointerUuidAfterMiss);
            $head = wp_remote_head($base . '-mobile.css' . $cacheBust, ['timeout' => 3, 'user-agent' => WPS_IC_API_USERAGENT]);
            if (is_wp_error($head) || (int) wp_remote_retrieve_response_code($head) !== 200) {
                return $this->pullRefused($urlKey, $pointerUuidAfterMiss, 'pointer', 'mobile_head_miss');
            }
            $uuid = $pointerUuidAfterMiss;
            $uuidSource = 'pointer';
        }
        if ($askService && $uuid !== $askedUuid && $this->serviceWithholdsGeneration((string) $urlKey, $uuid, $uuidSource, $channel, $cd)) {
            return $this->pullRefused($urlKey, $uuid, $uuidSource, $this->withheldWhy);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('crit-db-free-pull', (string) $urlKey, '', ['uuid' => substr($uuid, 0, 8)]);
        }

        $this->landRefusal = '';
        $saved = $this->saveCriticalCss($urlKey, array_intersect_key($channel, ['via' => 1, 'epoch' => 1]) + [
            'url'  => ['desktop' => $base . '-desktop.css' . $cacheBust, 'mobile' => $base . '-mobile.css' . $cacheBust],
            'uuid' => $uuid,
            'wire_rev' => (int) $rev,
        ], 'meta');
        if (($channel['via'] ?? '') === 'amendment' && ($saved['critical-css'] ?? '') !== 'success') {
            return $this->pullRefused($urlKey, $uuid, $uuidSource, $this->saveRefusalWhy($saved));
        }
        if (trim((string) @file_get_contents($cd . 'land_uuid.txt')) !== $uuid) {
            $this->pullRefused($urlKey, $uuid, $uuidSource, $this->saveRefusalWhy($saved));
        }
        $landedDesktop = @filesize($cd . 'critical_desktop.css') > 64;
        if (!$getOnly && $landedDesktop && !@is_readable($cd . 'used_tpl.txt')
            && function_exists('wpc_lcp_repull_handler') && function_exists('get_transient')
            && !get_transient(WPC_USED_CSS_BACKFILL_ONCE_PREFIX . md5((string) $urlKey))) {
            set_transient(WPC_USED_CSS_BACKFILL_ONCE_PREFIX . md5((string) $urlKey), 1, 60);
            try {
                wpc_lcp_repull_handler((string) $urlKey, 1);
            } catch (\Throwable $e) {
            }
        }
        if ($landedDesktop && function_exists('wpc_pl_sched') && function_exists('wp_next_scheduled')) {
            $lcpNoneAt = (int) @filemtime($cd . 'lcp_none.txt');
            $lcpOwed = !@is_readable($cd . 'lcp.json')
                && !($lcpNoneAt > 0 && (time() - $lcpNoneAt) < (int) apply_filters('wpc_lcp_none_ttl', 3600));
            if ($lcpOwed || !@is_readable($cd . 'delay.json')) {
                $repullPending = false;
                $repullMax = (int) apply_filters('wpc_repull_max_attempts', 8);
                for ($repullAttempt = 1; $repullAttempt <= $repullMax && !$repullPending; $repullAttempt++) {
                    $repullPending = (bool) wp_next_scheduled('wpc_lcp_repull', [(string) $urlKey, $repullAttempt]);
                }
                if (!$repullPending) {
                    wpc_pl_sched(time() + 60, 'wpc_lcp_repull', [(string) $urlKey, 1]);
                }
            }
        }
        return $landedDesktop;
    }

    private function serviceWithholdsGeneration($urlKey, $uuid, $source, array &$channel, $critDir)
    {
        $why = '';
        if (function_exists('wpc_crit_removal_unacked') && wpc_crit_removal_unacked($urlKey)) {
            $why = 'unacked-removal';
            $this->withheldWhy = 'withheld_unacked_removal';
        } else {
            $removed = $this->serviceRemovedGeneration($urlKey, $uuid, $source, $channel, $critDir);
            if ($removed !== null) {
                $this->withheldWhy = 'superseded';
                return $removed;
            }
            $why = 'status-unreachable';
            $this->withheldWhy = 'withheld_status_unreachable';
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('crit-land-withheld', $urlKey, '', ['uuid' => substr($uuid, 0, 8), 'why' => $why, 'via' => $source]);
        }
        return true;
    }

    private function serviceRemovedGeneration($urlKey, $uuid, $source, array &$channel, $critDir)
    {
        $statusAnswer = wp_remote_get(wpc_crit_service_read_url('/status', ['uuid' => $uuid], $urlKey), ['timeout' => 3]);
        $statusJson = (!is_wp_error($statusAnswer) && (int) wp_remote_retrieve_response_code($statusAnswer) === 200)
            ? json_decode((string) wp_remote_retrieve_body($statusAnswer), true) : null;
        if (!is_array($statusJson) || (function_exists('wpc_crit_status_foreign') && wpc_crit_status_foreign($statusJson, (string) $urlKey, 'status-removed'))) {
            return null;
        }
        $superseded = ($statusJson['error_type'] ?? '') === 'epoch_superseded' || ($statusJson['status'] ?? '') === 'epoch_superseded';
        $unrecorded = $source === 'held' && (int) ($statusJson['epoch'] ?? 0) === 0;
        if (!$superseded || $unrecorded) {
            if (isset($statusJson['epoch']) && is_numeric($statusJson['epoch']) && (int) $statusJson['epoch'] > 0 && !array_key_exists('epoch', $channel)) {
                $channel['epoch'] = (int) $statusJson['epoch'];
            }
            return false;
        }
        if ((string) get_transient('wpc_critical_uuid_' . $urlKey) === $uuid) {
            delete_transient('wpc_critical_uuid_' . $urlKey);
        }
        if (trim((string) @file_get_contents($critDir . 'uuid.txt')) === $uuid) {
            @unlink($critDir . 'uuid.txt');
        }
        if (function_exists('wpc_gen_pending_forget')) {
            wpc_gen_pending_forget($urlKey, $uuid);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('crit-land-refused-superseded', $urlKey, '', ['uuid' => substr($uuid, 0, 8), 'via' => $source,
                'epoch_min' => isset($statusJson['epoch_min']) ? (int) $statusJson['epoch_min'] : 0]);
        }
        if (trim((string) @file_get_contents($critDir . 'land_uuid.txt')) === $uuid && function_exists('wpc_crit_invalidate')) {
            wpc_crit_invalidate($urlKey, 'service-removed', 'wipe');

            if (function_exists('wpc_land_purge_coalesced')) {
                wpc_land_purge_coalesced($urlKey, '', 'crit-service-removed');
            }
        }
        return true;
    }

    public function dropWithdrawnGeneration($urlKey, array $latestNotFound = [])
    {
        if (empty($urlKey) || !defined('WPS_IC_CRITICAL')) {
            return false;
        }
        $critDir = rtrim(WPS_IC_CRITICAL, '/') . '/' . $urlKey . '/';
        $landedUuid = (string) @file_get_contents($critDir . 'land_uuid.txt');
        if (array_key_exists('withdrawn_uuid', $latestNotFound)
            && ($latestNotFound['withdrawn_uuid'] !== $landedUuid
                || preg_match('/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/i', $landedUuid) !== 1)) {
            return false;
        }
        $landedUuid = preg_replace('/[^a-f0-9-]/i', '', trim($landedUuid));
        if (strlen($landedUuid) < 8) {
            return false;
        }
        $channel = [];
        return $this->serviceRemovedGeneration((string) $urlKey, $landedUuid, 'landed', $channel, $critDir) === true;
    }

    private static function landShapeOk($json)
    {
        if (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_land_shape') === 1) {
            return true;
        }
        return is_array($json) && isset($json['url']) && is_array($json['url'])
            && isset($json['url']['desktop'], $json['url']['mobile'])
            && is_string($json['url']['desktop']) && is_string($json['url']['mobile'])
            && preg_match('#^https?://#i', $json['url']['desktop']) === 1 && preg_match('#^https?://#i', $json['url']['mobile']) === 1;
    }

    private function markPointerTwinsDue($urlKey, $uuid, $pageUrl, $landUuidWritten)
    {
        if ($uuid === '' || $urlKey === '' || !function_exists('wpc_pointer_mark_due')) {
            return;
        }
        $root = rtrim(WPS_IC_CRITICAL, '/') . '/';
        $home = home_url();
        $landedUrl = trim((string) $pageUrl);
        if ($landedUrl === '') {
            $landedUrl = trim((string) @file_get_contents($root . $urlKey . '/url.txt'));
        }
        if (!preg_match('#^https?://#', $landedUrl)) {
            $landedUrl = 'https://' . ltrim($landedUrl, '/');
        }
        $url = wps_ic_url_key::sanitizeSameHostUrl($landedUrl, $home);
        $pointer = wpc_crit_pointer_key($url);
        if ($pointer === '') {
            return;
        }

        $parts = parse_url($landedUrl);
        $host = strtolower($parts['host']);
        $hasWww = strpos($host, 'www.') === 0;
        $prefixKey = $hasWww ? substr($urlKey, 4) : 'www-' . $urlKey;
        $toggledUrl = $parts['scheme'] . '://' . ($hasWww ? substr($host, 4) : 'www.' . $host)
            . (isset($parts['port']) ? ':' . $parts['port'] : '') . ($parts['path'] ?? '/')
            . (isset($parts['query']) ? '?' . $parts['query'] : '');
        $toggledKey = $this->url_key_class->keyFor($toggledUrl);

        foreach (array_unique([$prefixKey, $toggledKey]) as $twin) {
            $twinDir = $root . $twin . '/';
            if ($twin === '' || $twin === $urlKey || !@is_dir($twinDir)) {
                continue;
            }
            $twinUrl = wps_ic_url_key::sanitizeSameHostUrl((string) @file_get_contents($twinDir . 'url.txt'), $home);
            if (wpc_crit_pointer_key($twinUrl) !== $pointer) {
                continue;
            }
            $twinUuid = trim((string) @file_get_contents($twinDir . 'land_uuid.txt'));
            if ($twinUuid === '' || $twinUuid === $uuid) {
                continue;
            }
            if (!$landUuidWritten && !wpc_crit_meta_write($root . $urlKey . '/land_uuid.txt', $uuid)) {
                return;
            }
            $landUuidWritten = true;
            wpc_pointer_mark_due($twin);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('land-twin-due', $urlKey, '', ['twin' => $twin, 'uuid8' => substr($uuid, 0, 8)]);
            }
        }
    }

    public function saveCriticalCss($urlKey, $CSS, $type = 'meta', $pageUrl = '')
    {
        if (!self::landShapeOk(is_array($CSS) ? $CSS : json_decode((string) $CSS, true))) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('land-refused-shape', (string) $urlKey, (string) $pageUrl, ['len' => is_string($CSS) ? strlen($CSS) : -1]);
            }
            return ['critical-failed' => ['shape' => true]];
        }

        if (function_exists('wpc_crit_purge_stale_home') && wpc_crit_purge_stale_home((string) $urlKey)) {
            return ['critical-css' => 'purge-stale-kept', 'purged' => 0];
        }

        if (function_exists('delete_option') && !empty($urlKey)) {
            delete_option('wpc_gen_sf_' . $urlKey);
        }
        $jobStatus = [];
        $critical_path = WPS_IC_CRITICAL . $urlKey . '/';
        $cache = new wps_ic_cache_integrations();

        if (!empty($pageUrl) && class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'persistKeyUrl')) {
            wps_ic_url_key::persistKeyUrl($urlKey, $pageUrl);
        }

        if (is_array($CSS)) {
            $json = $CSS;
        } else {
            $json = json_decode($CSS, true);
        }

        $wpc_landing_uuid = !empty($json['uuid']) ? (string) $json['uuid'] : '';
        if ($wpc_landing_uuid === '' && !empty($json['url']['desktop']) && is_string($json['url']['desktop'])
            && preg_match('#/([A-Za-z0-9-]{8,})-(?:desktop|mobile|combined)\.css#i', (string) $json['url']['desktop'], $wpc_uidm)) {
            $wpc_landing_uuid = $wpc_uidm[1];
        }
        if ($wpc_landing_uuid === '' && function_exists('get_transient')) {
            $wpc_landing_uuid = (string) get_transient('wpc_critical_uuid_' . $urlKey);
        }

        $wpc_land_via = !empty($json['via']) ? (string) $json['via'] : (!empty($json['lcp_src']) ? (string) $json['lcp_src'] : (string) $type);
        $wpc_land_epoch = (isset($json['epoch']) && is_numeric($json['epoch'])) ? (int) $json['epoch'] : null;
        if ($wpc_land_epoch !== null && function_exists('wpc_cache_first_log')) {
            $wpc_site_epoch = (int) get_option('wpc_crit_site_epoch', 0);
            $wpc_page_epoch = 0;
            if (function_exists('wpc_gen_landless_read')) {
                $wpc_page_record = wpc_gen_landless_read((string) $urlKey);
                $wpc_page_epoch = (int) ($wpc_page_record['kept']['page_epoch'] ?? 0);
            }
            if ($wpc_land_epoch < max($wpc_site_epoch, $wpc_page_epoch)) {
                wpc_cache_first_log('crit-land-epoch-mismatch', (string) $urlKey, (string) $pageUrl, [
                    'uuid' => substr(preg_replace('/[^A-Za-z0-9-]/', '', $wpc_landing_uuid), 0, 8), 'via' => $wpc_land_via,
                    'epoch' => $wpc_land_epoch, 'site' => $wpc_site_epoch, 'page' => $wpc_page_epoch,
                ]);
            }
        }

        $wpc_landed_uuid = trim((string) @file_get_contents($critical_path . 'land_uuid.txt'));
        $wpc_landing_clean = preg_replace('/[^A-Za-z0-9-]/', '', (string) $wpc_landing_uuid);
        $wpc_derived_ok = function_exists('wpc_crit_derived_pending') && function_exists('wpc_crit_derived_done')
            && function_exists('wpc_crit_derived_replace') && function_exists('wpc_crit_used_css_setting_on');
        $wpc_replaces_generation = $wpc_derived_ok && $wpc_landed_uuid !== '' && $wpc_landing_clean !== '' && $wpc_landed_uuid !== $wpc_landing_clean;
        $wpc_pending_derived = !$wpc_derived_ok ? null : ($wpc_replaces_generation ? [] : wpc_crit_derived_pending($critical_path, $wpc_landing_clean));
        if ($wpc_replaces_generation) {
            foreach (['delay', 'lcp'] as $artifact) {
                if (@is_readable($critical_path . $artifact . '.json')) {
                    $wpc_pending_derived[] = $artifact;
                }
            }
            if (wpc_crit_used_css_setting_on()) {
                $wpc_pending_derived[] = 'used_css';
            }
        }
        $wpc_refreshes_derived = $wpc_replaces_generation || $wpc_pending_derived !== null;
        $wpc_landing_rev = (int) (isset($json['wire_rev']) ? $json['wire_rev'] : (isset($json['rev']) ? $json['rev'] : 1));
        $wpc_landing_reannounce = $wpc_land_via === 'amendment' || (isset($json['ready']) && (string) $json['ready'] === 'reannounce');
        $wpc_landing_carries = false;
        foreach (['delay_url', 'lcp_url', 'used_css_url', 'tpl_key', 'prescriptions_url', 'fonts', 'fonts_url', 'crit_combined', 'crit_combined_url'] as $wpc_field) {
            if (!empty($json[$wpc_field])) { $wpc_landing_carries = true; }
        }
        if ($wpc_landing_clean !== '' && $wpc_landed_uuid === $wpc_landing_clean && !$wpc_landing_carries && !$wpc_landing_reannounce
            && $wpc_landing_rev <= max(1, (int) @file_get_contents($critical_path . 'land_rev.txt'))
            && !@is_file($critical_path . 'stale.txt')
            && @filesize($critical_path . 'critical_desktop.css') > 5 && @filesize($critical_path . 'critical_mobile.css') > 5) {
            if (function_exists('wpc_gen_landed')) {
                wpc_gen_landed((string) $urlKey, $wpc_landing_clean);
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('crit-land-duplicate', (string) $urlKey, (string) $pageUrl, ['uuid' => substr($wpc_landing_clean, 0, 8)]);
            }
            if (isset($GLOBALS['wpc_pointer_sweep_purges'])) {
                $GLOBALS['wpc_pointer_sweep_purges'][$urlKey] = [(string) $urlKey, (string) $pageUrl, 'duplicate-mirror'];
                return ['critical-css' => 'duplicate', 'purged' => 0];
            }
            $wpc_mirror_purged = function_exists('wpc_land_purge_mirror') ? wpc_land_purge_mirror($urlKey, $pageUrl, true) : [];
            if ($wpc_mirror_purged) {
                return ['critical-css' => 'duplicate', 'purged' => 0, 'mirror_purged' => $wpc_mirror_purged];
            }
            return ['critical-css' => 'duplicate', 'purged' => 0];
        }

        if (function_exists('wpc_gen_dispatched_before') && wpc_gen_dispatched_before((string) $urlKey, $wpc_landing_clean, $wpc_landed_uuid)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('crit-land-older-skipped', (string) $urlKey, (string) $pageUrl, [
                    'uuid' => substr($wpc_landing_clean, 0, 8), 'current' => substr($wpc_landed_uuid, 0, 8), 'via' => $wpc_land_via]);
            }
            return ['critical-css' => 'older-skipped', 'purged' => 0];
        }

        if (!function_exists('download_url')) {
            require_once(ABSPATH . 'wp-admin/includes/file.php');
        }

        if (!empty($json['server'])) {
            echo $json['server'];
        }

        if (!empty($json['hostname'])) {
            echo $json['hostname'];
        }

        $artifactArgs = ['headers' => ['user-agent' => WPS_IC_API_USERAGENT]];
        if ($wpc_land_via === 'manifest') {
            $artifactHosts = wpc_crit_artifact_hosts();
            $desktop = wpc_asset_fetch_get($json['url']['desktop'], $artifactArgs, $artifactHosts);
            $mobile = wpc_asset_fetch_get($json['url']['mobile'], $artifactArgs, $artifactHosts);
        } else {
            $desktop = wp_remote_get($json['url']['desktop'], $artifactArgs);
            $mobile = wp_remote_get($json['url']['mobile'], $artifactArgs);
        }

        $wpc_land_fail = function ($why, $detail, $side) use ($urlKey, $pageUrl) {
            $this->landRefusal = 'fetch_fail_' . $side . '_' . $why;

            if ($why === 'fetch' && function_exists('wpc_gen_note_failure')) {
                wpc_gen_note_failure('land-' . $why, (string) $urlKey);
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('land-fail-' . $why, (string) $urlKey, (string) $pageUrl, ['d' => substr((string) $detail, 0, 120)]);
            }
            if (!empty($urlKey) && function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                && !wp_next_scheduled('wpc_lcp_repull', [$urlKey, 1])) {
                wpc_pl_sched(time() + 60, 'wpc_lcp_repull', [$urlKey, 1]);
            }
        };
        if (is_wp_error($desktop) || is_wp_error($mobile)) {
            $wpc_land_fail('fetch', is_wp_error($desktop) ? $desktop->get_error_message() : $mobile->get_error_message(), is_wp_error($desktop) ? 'desktop' : 'mobile');
            return ['critical-failed' => array('desktop' => is_wp_error($desktop), 'mobile' => is_wp_error($mobile))];
        }

        $response_code = wp_remote_retrieve_response_code($desktop);
        if ($response_code !== 200) {
            $wpc_land_fail('http', 'desktop=' . $response_code, 'desktop');
            return ['critical-failed' => array('desktop' => '404')];
        }

        $response_code = wp_remote_retrieve_response_code($mobile);
        if ($response_code !== 200) {
            $wpc_land_fail('http', 'mobile=' . $response_code, 'mobile');
            return ['critical-failed' => array('mobile' => '404')];
        }

        $content_type = wp_remote_retrieve_header( $desktop, 'content-type' );
        if ( strpos( $content_type, 'text/css' ) === false ) {
            $wpc_land_fail('ctype', 'desktop=' . $content_type, 'desktop');
            return ['critical-failed' => array('desktop' => 'not-css')];
        }

        $content_type = wp_remote_retrieve_header( $mobile, 'content-type' );
        if ( strpos( $content_type, 'text/css' ) === false ) {
            $wpc_land_fail('ctype', 'mobile=' . $content_type, 'mobile');
            return ['critical-failed' => array('desktop' => 'not-css')];
        }

        if (!file_exists($critical_path)) {
            mkdir($critical_path, 0777, true);
        }

        $servedFingerprint = function () use ($critical_path) {
            $desktopCss = (string) @file_get_contents($critical_path . 'critical_desktop.css');
            $mobileCss = (string) @file_get_contents($critical_path . 'critical_mobile.css');
            if (strlen($desktopCss) <= 5 || strlen($mobileCss) <= 5) {
                return '';
            }
            return md5($desktopCss) . md5($mobileCss) . md5((string) @file_get_contents($critical_path . 'critical_combined.css'));
        };
        $servedBefore = $servedFingerprint();
        $servedWasStale = @is_file($critical_path . 'stale.txt');
        foreach ([['critical_desktop.css', wp_remote_retrieve_body($desktop)], ['critical_mobile.css', wp_remote_retrieve_body($mobile)]] as $wpc_w) {
            $wpc_tmp = $critical_path . $wpc_w[0] . '.tmp.' . wpc_host_call('getmypid') . '.' . substr(md5(uniqid('', true)), 0, 6);
            if (wpc_crit_meta_write($wpc_tmp, $wpc_w[1]) !== false) {
                if (!@rename($wpc_tmp, $critical_path . $wpc_w[0])) {
                    @unlink($wpc_tmp);
                } elseif (hash('sha256', (string) @file_get_contents($critical_path . $wpc_w[0])) !== hash('sha256', (string) $wpc_w[1])) {
                    @unlink($critical_path . $wpc_w[0]);
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('crit-save-sha-mismatch', (string) $urlKey, '', ['f' => $wpc_w[0]]);
                    }
                }
            }
        }

        $wpc_combined_css = '';
        if (!empty($json['url']['desktop']) && is_string($json['url']['desktop'])) {
            $wpc_combined_url = str_replace('-desktop.css', '-combined.css', (string) $json['url']['desktop']);
            if ($wpc_combined_url !== (string) $json['url']['desktop']) {
                $wpc_combined_response = wp_remote_get($wpc_combined_url . ((function_exists('wpc_crit_artifact_signed') && wpc_crit_artifact_signed($wpc_combined_url)) ? '' : (strpos($wpc_combined_url, '?') === false ? '?' : '&') . 't=' . time()),
                    ['headers' => ['user-agent' => WPS_IC_API_USERAGENT], 'timeout' => 6]);
                if (!is_wp_error($wpc_combined_response) && (int) wp_remote_retrieve_response_code($wpc_combined_response) === 200) {
                    $wpc_combined_css = (string) wp_remote_retrieve_body($wpc_combined_response);
                }
            }
        }
        if (strlen($wpc_combined_css) > 1024 && stripos($wpc_combined_css, '@media') !== false
            && stripos($wpc_combined_css, '<script') === false && stripos($wpc_combined_css, '</style') === false) {
            $wpc_combined_tmp = $critical_path . 'critical_combined.css.tmp.' . wpc_tmp_token();
            if (wpc_crit_meta_write($wpc_combined_tmp, $wpc_combined_css) !== false && !@rename($wpc_combined_tmp, $critical_path . 'critical_combined.css')) {
                @unlink($wpc_combined_tmp);
            }
        } else {
            @unlink($critical_path . 'critical_combined.css');
        }

        foreach (['lcp', 'delay'] as $wpc_derived_kind) {
            if (!$wpc_refreshes_derived || !@is_readable($critical_path . $wpc_derived_kind . '.json')) {
                @unlink($critical_path . $wpc_derived_kind . '_url.txt');
            }
        }
        if (!$wpc_refreshes_derived || !@is_readable($critical_path . 'lcp.json')) {
            @unlink($critical_path . 'lcp_src.txt');
        }
        @unlink($critical_path . 'lcp_heal.json');
        if (file_exists($critical_path . 'fonts_url.txt')) { @unlink($critical_path . 'fonts_url.txt'); }
        $wpc_uid_fresh = !empty($json['uuid']) ? (string) $json['uuid'] : (string) get_transient('wpc_critical_uuid_' . $urlKey);
        if ($wpc_uid_fresh !== '') { wpc_crit_meta_write($critical_path . 'uuid.txt', preg_replace('/[^A-Za-z0-9-]/', '', $wpc_uid_fresh)); }

        if (file_exists(WPS_IC_COMBINE . $urlKey)) {
            $files = scandir(WPS_IC_COMBINE . $urlKey);
            if (!empty($files)) {
                foreach ($files as $file) {
                    if ($file != "." && $file != "..") {
                        $subdir = WPS_IC_COMBINE . $urlKey . "/" . $file;
                        if (is_dir($subdir) && strpos($file, "criticalCombine") !== false) {
                            $this->removeDirectory($subdir);
                        }
                    }
                }
            }
        }

        if (function_exists('wpc_gen_landed')
            && ((@filesize($critical_path . 'critical_desktop.css') > 5)
                || (@filesize($critical_path . 'critical_mobile.css') > 5))) {
            wpc_gen_landed((string) $urlKey, preg_replace('/[^A-Za-z0-9-]/', '', (string) $wpc_landing_uuid));
        }
        if (file_exists($critical_path . 'critical_desktop.css') && filesize($critical_path . 'critical_desktop.css') > 5) {
            if (file_exists($critical_path . 'critical_mobile.css') && filesize($critical_path . 'critical_mobile.css') > 5) {

                @unlink($critical_path . 'stale.txt');

                if ($type == 'meta') {
                    update_post_meta(sanitize_title($urlKey), 'wpc_critical_css', $critical_path . 'critical.css');
                }

                $jobStatus['critical-css'] = 'success';

                if (function_exists('wpc_gen_note_success')) {
                    wpc_gen_note_success();
                }

                if (function_exists('wpc_land_cooldown_stamp')) {
                    wpc_land_cooldown_stamp($urlKey);
                }

                $wpc_dispatch_ts = (int) @file_get_contents($critical_path . 'dispatch_ts.txt');
                wpc_crit_meta_write($critical_path . 'land_ts.txt', (string) time());

                $corpusPairing = wpc_crit_corpus_land($critical_path, (string) $wpc_uid_fresh);
                if ($corpusPairing['why'] !== '' && function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('crit-land-corpus-unknown', (string) $urlKey, '', ['why' => $corpusPairing['why']]);
                }
                @unlink($critical_path . 'dom_ids54.txt');

                $wpc_crit_epoch = 0;
                foreach (['critical_desktop.css', 'critical_mobile.css', 'critical_combined.css'] as $wpc_epoch_file) {
                    $wpc_epoch_head = (string) @file_get_contents($critical_path . $wpc_epoch_file, false, null, 0, 128);
                    if ($wpc_epoch_head !== '' && preg_match('~/\*wpc-epoch:(\d+)\*/~', $wpc_epoch_head, $wpc_epoch_match)) {
                        $wpc_crit_epoch = (int) $wpc_epoch_match[1];
                        break;
                    }
                }
                wpc_crit_meta_write($critical_path . 'crit_epoch.txt', (string) $wpc_crit_epoch);
                @unlink($critical_path . 'inline_why.txt');
                $wpc_land_uuid_written = $wpc_uid_fresh === '' ? null
                    : wpc_crit_meta_write($critical_path . 'land_uuid.txt', $wpc_landing_clean);
                if ($wpc_land_uuid_written !== false) {
                    if ($wpc_land_uuid_written !== null && $wpc_replaces_generation
                        && trim((string) @file_get_contents($critical_path . 'land_uuid.txt')) === $wpc_landing_clean) {
                        @unlink($critical_path . 'pointer_failures.txt');
                    }
                    $this->markPointerTwinsDue((string) $urlKey, $wpc_landing_clean, $pageUrl, $wpc_land_uuid_written);
                }
                wpc_crit_meta_write($critical_path . 'land_rev.txt',
                    (string) max(1, (int) (isset($json['wire_rev']) ? $json['wire_rev'] : (isset($json['rev']) ? $json['rev'] : 1))));
                if ($wpc_dispatch_ts > 0 && function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('crit-land-latency', (string) $urlKey, (string) $pageUrl, ['s' => max(0, time() - $wpc_dispatch_ts)]);
                }

                $landChangedServed = $servedWasStale || $servedBefore === '' || $servedFingerprint() !== $servedBefore;
                $jobStatus['purged'] = $landChangedServed ? 1 : 0;
                if (function_exists('wpc_cache_first_log')) {
                    $landLayers = ['via' => $wpc_land_via, 'epoch' => $wpc_land_epoch,
                        'uuid' => substr((string) $wpc_landing_clean, 0, 8), 'purged' => $landChangedServed ? 1 : 0,
                        'corpus' => $corpusPairing['by'] !== '' ? $corpusPairing['by'] : 'none'];
                    if (!$landChangedServed) {
                        $landLayers['why'] = 'unchanged';
                    }
                    $landLayers += wpc_crit_corpus_echo($critical_path, isset($json['corpus_id']) ? $json['corpus_id'] : '', (string) $wpc_uid_fresh, $corpusPairing['by'] !== '');
                    wpc_cache_first_log('land-saved', (string) $urlKey, (string) $pageUrl, $landLayers);
                }
                if ($landChangedServed) {
                    if (isset($GLOBALS['wpc_pointer_sweep_purges'])) {
                        wpc_land_purge_coalesced($urlKey, $pageUrl, 'crit-land');
                    } elseif (function_exists('wpc_cache_first_enabled') && wpc_cache_first_enabled()
                        && method_exists('wps_ic_cache_integrations', 'purgeUrlHtml')) {
                        function_exists('wpc_land_purge_coalesced') ? wpc_land_purge_coalesced($urlKey, $pageUrl, 'crit-land') : wps_ic_cache_integrations::purgeUrlHtml($urlKey, $pageUrl, ['context' => 'crit-land', 'warm' => true]);
                    } else {
                        if (function_exists('wpc_cache_first_log')) {
                            wpc_cache_first_log('land-purge-legacy', (string) $urlKey, (string) $pageUrl, []);
                        }
                        $cache::purgeAll($urlKey, false, true, false);
                        if (function_exists('wpc_landing_check_arm')) {
                            wpc_landing_check_arm($urlKey, 'crit-land');
                        }
                    }
                }
                if (function_exists('wpc_plan_accept_land')) {
                    wpc_plan_accept_land($critical_path, $landChangedServed);
                }
                $wpc_mirror_purged = $landChangedServed && !isset($GLOBALS['wpc_pointer_sweep_purges']) && function_exists('wpc_land_purge_mirror')
                    ? wpc_land_purge_mirror($urlKey, $pageUrl) : [];
                if ($wpc_mirror_purged) {
                    $jobStatus['mirror_purged'] = $wpc_mirror_purged;
                }

                if ($wpc_replaces_generation && $wpc_pending_derived
                    && trim((string) @file_get_contents($critical_path . 'land_uuid.txt')) === $wpc_landing_clean) {
                    wpc_crit_meta_write($critical_path . 'derived_repull.txt', implode(' ', array_merge([$wpc_landing_clean], $wpc_pending_derived)));
                    delete_transient('wpc_v2l_' . md5((string) $urlKey));
                    if (function_exists('wp_next_scheduled') && !wp_next_scheduled('wpc_lcp_repull', [$urlKey, 1])) {
                        wpc_pl_sched(time() + 60, 'wpc_lcp_repull', [$urlKey, 1]);
                    }
                }

                $wpc_lcp_url_stash = '';
                if (!empty($json['lcp_url']))        { $wpc_lcp_url_stash = (string) $json['lcp_url']; }
                elseif (!empty($json['url']['lcp']))  { $wpc_lcp_url_stash = (string) $json['url']['lcp']; }

                if ($wpc_refreshes_derived && @is_readable($critical_path . 'delay.json') && !empty($json['delay_url']) && is_string($json['delay_url'])) {
                    $wpc_delay_url = trim($json['delay_url']);
                    if (in_array('delay', $wpc_pending_derived, true) && preg_match('#^https?://#i', $wpc_delay_url)) {
                        wpc_crit_derived_replace($critical_path, 'delay', $wpc_delay_url, $urlKey, 'new-generation', $wpc_landing_clean);
                    }
                } elseif (!empty($json['delay_url']) && is_string($json['delay_url'])) {
                    wpc_crit_meta_write($critical_path . 'delay_url.txt', trim($json['delay_url']));

                    if (!@is_readable($critical_path . 'delay.json')) {
                        $wpc_dresp = wp_remote_get(trim($json['delay_url']), ['headers' => ['user-agent' => WPS_IC_API_USERAGENT], 'timeout' => 5]);
                        $wpc_dbody = (!is_wp_error($wpc_dresp) && (int) wp_remote_retrieve_response_code($wpc_dresp) === 200) ? wp_remote_retrieve_body($wpc_dresp) : '';
                        if (is_string($wpc_dbody) && $wpc_dbody !== '' && is_array(json_decode($wpc_dbody, true))) {
                            wpc_crit_meta_write($critical_path . 'delay.json', $wpc_dbody);

                            function_exists('wpc_delay_manifest_off_clear') && wpc_delay_manifest_off_clear();
                            delete_option('wpc_delay_v3_promoted');
                            if (function_exists('wpc_delay_aggr_rearm')) {
                                wpc_delay_aggr_rearm();
                            }
                        } elseif (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                            && !wp_next_scheduled('wpc_lcp_repull', [$urlKey, 1])) {
                            wpc_pl_sched(time() + 45, 'wpc_lcp_repull', [$urlKey, 1]);
                        }
                    }
                }

                if (!empty($json['prescriptions_url']) && is_string($json['prescriptions_url'])
                    && preg_match('#^https?://#i', trim($json['prescriptions_url']))) {
                    wpc_crit_meta_write($critical_path . 'prescriptions_url.txt', trim($json['prescriptions_url']));
                }
                if (!isset($GLOBALS['wpc_pointer_sweep_purges']) && function_exists('wpc_presc_on_land')) {
                    wpc_presc_on_land($urlKey);
                }

                if (function_exists('wpc_used_css_echo_note')) {
                    wpc_used_css_echo_note('callback', $json);
                }
                if (!empty($json['used_css_url']) && is_string($json['used_css_url'])
                    && !empty($json['tpl_key']) && function_exists('wpc_used_css_key_valid')
                    && wpc_used_css_key_valid((string) $json['tpl_key'])) {
                    $wpc_obs_tpl = (!empty($json['obs_tpl_key']) && is_string($json['obs_tpl_key']) && wpc_used_css_key_valid(trim($json['obs_tpl_key'])))
                        ? trim($json['obs_tpl_key']) : '';
                    $wpc_obs_foreign = $wpc_obs_tpl !== '' && $wpc_obs_tpl !== (string) $json['tpl_key'];
                    $wpc_ucss_settings = get_option(WPS_IC_SETTINGS);
                    $wpc_ucss_enabled  = is_array($wpc_ucss_settings) && !empty($wpc_ucss_settings['used-css']) && $wpc_ucss_settings['used-css'] == '1';
                    $wpc_ucss_lands    = $wpc_ucss_enabled && function_exists('wpc_used_css_land_generation') && function_exists('wpc_used_css_fetch') && function_exists('wpc_used_css_path');
                    $wpc_obs_new_to_page = !function_exists('wpc_used_css_url_obs')
                        || wpc_used_css_url_obs(trim($json['used_css_url'])) !== wpc_used_css_url_obs(trim((string) @file_get_contents($critical_path . 'used_css_url.txt')));
                    if (!$wpc_obs_foreign) {
                        if (!$wpc_ucss_lands) { wpc_crit_meta_write($critical_path . 'used_css_url.txt', trim($json['used_css_url'])); }
                        wpc_crit_meta_write($critical_path . 'used_tpl.txt', (string) $json['tpl_key']);
                    }

                    if (function_exists('wpc_r2_on_artifact_land')) { wpc_r2_on_artifact_land(); }

                    if (!$wpc_obs_foreign && function_exists('wpc_autopurge_on_land')) { wpc_autopurge_on_land($critical_path); }

                    if (!$wpc_obs_foreign && !empty($json['used_css_sheets']) && is_array($json['used_css_sheets']) && function_exists('wpc_used_css_store_sheets')) {
                        wpc_used_css_store_sheets((string) $json['tpl_key'], $json['used_css_sheets']);
                    }
                    if (!empty($json['used_css_sheets_url']) && is_string($json['used_css_sheets_url'])) {
                        wpc_crit_meta_write($critical_path . 'used_css_sheets_url.txt', trim($json['used_css_sheets_url']));
                    }
                    if (!empty($json['crit_combined_url']) && is_string($json['crit_combined_url'])) {
                        wpc_crit_meta_write($critical_path . 'crit_combined_url.txt', trim($json['crit_combined_url']));
                        @unlink($critical_path . 'crit_combined_src.txt');
                    }
                    if (!empty($json['crit_combined']) && is_string($json['crit_combined'])
                        && strlen($json['crit_combined']) > 1024 && stripos($json['crit_combined'], '@media') !== false
                        && stripos($json['crit_combined'], '<script') === false && stripos($json['crit_combined'], '</style') === false) {
                        wpc_fs_put($critical_path . 'critical_combined.css', (string) $json['crit_combined'], LOCK_EX);
                    }

                    foreach (['mobile', 'desktop'] as $wpc_device) {
                        $wpc_used_css_key = 'used_css_' . $wpc_device . '_url';
                        if (!$wpc_ucss_lands && !$wpc_obs_foreign && !empty($json[$wpc_used_css_key]) && is_string($json[$wpc_used_css_key])) {
                            wpc_crit_meta_write($critical_path . $wpc_used_css_key . '.txt', trim($json[$wpc_used_css_key]));
                        }
                    }

                    $wpc_ucss_land = null;
                    if ($wpc_ucss_lands) {
                        $wpc_ucss_lanes = ['union' => trim($json['used_css_url'])];
                        foreach (['mobile', 'desktop'] as $wpc_device) {
                            $wpc_used_css_key = 'used_css_' . $wpc_device . '_url';
                            $wpc_ucss_lanes[$wpc_device] = (!empty($json[$wpc_used_css_key]) && is_string($json[$wpc_used_css_key])) ? trim($json[$wpc_used_css_key]) : '';
                        }
                        $wpc_ucss_land_opts = ['key' => (string) $urlKey, 'via' => 'callback', 'fresh' => $wpc_obs_new_to_page];
                        if (function_exists('wpc_used_css_observation_on') && wpc_used_css_observation_on()) { $wpc_ucss_land_opts = wpc_used_css_observation_opts($wpc_ucss_land_opts, $json); }
                        if ($wpc_obs_tpl !== '') { $wpc_ucss_land_opts['obs_tpl_key'] = $wpc_obs_tpl; }
                        $wpc_ucss_land = wpc_used_css_land_generation($critical_path, (string) $json['tpl_key'], $wpc_ucss_lanes, $wpc_ucss_land_opts);
                        if (in_array('used_css', $wpc_pending_derived ?? [], true) && !empty($wpc_ucss_land['tpl'])
                            && empty($wpc_ucss_land['failed']) && empty($wpc_ucss_land['pending']) && !isset($wpc_ucss_land['retry'])) {
                            wpc_crit_derived_done($critical_path, $wpc_landing_clean, ['used_css']);
                        }
                    }
                    if (is_array($wpc_ucss_land) && !isset($wpc_ucss_land['retry']) && !empty($wpc_ucss_land['failed']) && empty($wpc_ucss_land['foreign']) && function_exists('wpc_used_css_url_obs')) {
                        $wpc_fresh_obs = wpc_used_css_url_obs(trim($json['used_css_url']));
                        if ($wpc_fresh_obs !== '') {
                            $wpc_fresh_store = [];
                            foreach (['union' => '', 'mobile' => 'mobile', 'desktop' => 'desktop'] as $wpc_fresh_lane => $wpc_fresh_device) {
                                $wpc_fresh_held = function_exists('wpc_used_css_obs_recall') ? wpc_used_css_obs_recall((string) $json['tpl_key'], $wpc_fresh_device) : ['obs' => ''];
                                $wpc_fresh_store[$wpc_fresh_lane] = (string) $wpc_fresh_held['obs'];
                            }
                            wpc_crit_meta_write($critical_path . 'repull_force.txt', $wpc_fresh_obs . '|' . md5((string) json_encode([])) . "\n" . json_encode([]) . "\n" . json_encode(['store' => $wpc_fresh_store, 'urls' => array_filter($wpc_ucss_lanes), 'tpl' => (string) $json['tpl_key']]));
                        }
                    }
                    if (($wpc_ucss_land === null || (!isset($wpc_ucss_land['retry']) && !empty($wpc_ucss_land['failed'])))
                        && function_exists('wpc_used_css_fetch')
                        && function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                        && !wp_next_scheduled('wpc_lcp_repull', [$urlKey, 1])) {

                        wpc_pl_sched(time() + 45, 'wpc_lcp_repull', [$urlKey, 1]);
                    }
                }
                if (function_exists('wpc_used_css_observation_on') && wpc_used_css_observation_on()
                    && (!empty($wpc_ucss_land['pending']) || (!isset($wpc_ucss_land)
                        && !empty($json['obs_tpl_key']) && !empty($json['obs_uuid']) && !empty($json['rest_sha256'])))
                    && wpc_crit_used_css_setting_on() && function_exists('wpc_pl_sched') && function_exists('wp_next_scheduled')
                    && empty(wpc_used_css_observation_retry((string) ($json['obs_tpl_key'] ?? ''), (string) ($json['obs_uuid'] ?? ''))['giveup'])
                    && !wp_next_scheduled('wpc_pointer_tick_run', [(string) $urlKey])) {
                    wpc_pl_sched(time() + 60, 'wpc_pointer_tick_run', [(string) $urlKey]);
                }
                if ($wpc_lcp_url_stash !== '' && $wpc_refreshes_derived && @is_readable($critical_path . 'lcp.json')) {
                    if (in_array('lcp', $wpc_pending_derived, true) && preg_match('#^https?://#i', trim($wpc_lcp_url_stash))
                        && wpc_crit_derived_replace($critical_path, 'lcp', trim($wpc_lcp_url_stash), $urlKey, 'new-generation', $wpc_landing_clean)) {
                        wpc_crit_meta_write($critical_path . 'lcp_src.txt', !empty($json['lcp_src']) ? (string) $json['lcp_src'] : 'unknown');
                    }
                } elseif ($wpc_lcp_url_stash !== '') {
                    wpc_crit_meta_write($critical_path . 'lcp_url.txt', $wpc_lcp_url_stash);

                    wpc_crit_meta_write($critical_path . 'lcp_src.txt', !empty($json['lcp_src']) ? (string) $json['lcp_src'] : 'unknown');
                }

                $wpc_pu = !empty($json['uuid']) ? (string) $json['uuid'] : (string) get_transient('wpc_critical_uuid_' . $urlKey);
                if (!isset($GLOBALS['wpc_pointer_sweep_purges']) && $wpc_pu !== '' && ($wpc_lcp_url_stash === '' || (empty($json['fonts']) && empty($json['fonts_url'])))
                    && defined('WPS_IC_CRITICAL_API_URL') && apply_filters('wpc_status_poll_rescue', true)) {
                    $wpc_su  = wpc_crit_service_read_url('/status', ['uuid' => $wpc_pu], (string) $urlKey);
                    $wpc_sr  = wp_remote_get($wpc_su, ['timeout' => 5]);
                    if (!is_wp_error($wpc_sr) && (int) wp_remote_retrieve_response_code($wpc_sr) === 200) {
                        $wpc_sd = json_decode((string) wp_remote_retrieve_body($wpc_sr), true);
                        if (function_exists('wpc_crit_status_foreign') && wpc_crit_status_foreign($wpc_sd, (string) $urlKey, 'status-rescue')) {
                            $wpc_sd = null;
                        }
                        if (is_array($wpc_sd)) {
                            if ($wpc_lcp_url_stash === '' && !empty($wpc_sd['lcp_url'])) {
                                $wpc_status_lcp = trim((string) $wpc_sd['lcp_url']);
                                if ($wpc_refreshes_derived && @is_readable($critical_path . 'lcp.json')) {
                                    $wpc_status_lcp_written = in_array('lcp', $wpc_pending_derived, true) && preg_match('#^https?://#i', $wpc_status_lcp)
                                        && wpc_crit_derived_replace($critical_path, 'lcp', $wpc_status_lcp, $urlKey, 'new-generation', $wpc_landing_clean);
                                } else {
                                    $wpc_status_lcp_written = wpc_crit_meta_write($critical_path . 'lcp_url.txt', $wpc_status_lcp);
                                }
                                if ($wpc_status_lcp_written) {
                                    wpc_crit_meta_write($critical_path . 'lcp_src.txt', 'status-poll');
                                }
                                if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                                    && !wp_next_scheduled('wpc_lcp_repull', [$urlKey, 1])) {
                                    wpc_pl_sched(time() + 30, 'wpc_lcp_repull', [$urlKey, 1]);
                                }
                            }
                            if (empty($json['fonts']) && !empty($wpc_sd['fonts_url']) && function_exists('wpc_consume_fonts_artifact')) {
                                wpc_crit_meta_write($critical_path . 'fonts_url.txt', trim((string) $wpc_sd['fonts_url']));
                                $wpc_ff = wp_remote_get((string) $wpc_sd['fonts_url'], ['timeout' => 6]);
                                if (!is_wp_error($wpc_ff) && (int) wp_remote_retrieve_response_code($wpc_ff) === 200) {
                                    $wpc_fj = json_decode((string) wp_remote_retrieve_body($wpc_ff), true);
                                    $wpc_fa = (is_array($wpc_fj) && !empty($wpc_fj['fonts']) && is_array($wpc_fj['fonts'])) ? $wpc_fj['fonts'] : (is_array($wpc_fj) ? $wpc_fj : []);
                                    if (!empty($wpc_fa)) { wpc_consume_fonts_artifact($wpc_fa, $urlKey); }
                                }
                            }

                            if (!empty($wpc_sd['delay_url'])) {
                                $wpc_status_delay = trim((string) $wpc_sd['delay_url']);
                                if (!@is_readable($critical_path . 'delay.json')) {
                                    wpc_crit_meta_write($critical_path . 'delay_url.txt', $wpc_status_delay);
                                } elseif (in_array('delay', $wpc_pending_derived ?? [], true) && empty($json['delay_url']) && preg_match('#^https?://#i', $wpc_status_delay)) {
                                    wpc_crit_derived_replace($critical_path, 'delay', $wpc_status_delay, $urlKey, 'new-generation', $wpc_landing_clean);
                                }
                            }
                            if (function_exists('wpc_cache_first_log')) {
                                wpc_cache_first_log('status-poll-rescue', $urlKey, '', ['lcp' => !empty($wpc_sd['lcp_url']) ? 1 : 0, 'fonts' => !empty($wpc_sd['fonts_url']) ? 1 : 0]);
                            }

                            if (apply_filters('wpc_sync_complete_land', true) && function_exists('wpc_lcp_repull_handler')
                                && (!@is_readable($critical_path . 'lcp.json') || !@is_readable($critical_path . 'delay.json') || !@is_readable($critical_path . 'font-subsets.css'))) {
                                wpc_lcp_repull_handler($urlKey, 1);
                            }
                        }
                    }
                }
            }
        }

        return $jobStatus;
    }

    public static function removeDirectory($path)
    {
        wpc_fs_remove_tree($path);
    }

}

if (!function_exists('has_action') || !has_action('wpc_psi_poll')) {
    add_action('wpc_psi_poll', function ($urlKey, $uuid) {
        if (function_exists('wpc_psi_poll_run')) {
            wpc_psi_poll_run($urlKey, $uuid);
        }
    }, 10, 2);
}

add_action('wpc_psi_dispatch_due', function () {
    if (function_exists('wpc_psi_dispatch_due')) {
        wpc_psi_dispatch_due();
    }
});

<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: traits/url_key.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */










if (!function_exists('str_contains')) {
    function str_contains($haystack, $needle)
    {
        $needle = (string) $needle;
        return $needle === '' || strpos((string) $haystack, $needle) !== false;
    }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with($haystack, $needle)
    {
        $needle = (string) $needle;
        return $needle === '' || strncmp((string) $haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with($haystack, $needle)
    {
        $needle = (string) $needle;
        return $needle === '' || substr((string) $haystack, -strlen($needle)) === $needle;
    }
}


if (!function_exists('wpc_cache_host_config')) {
    function wpc_cache_host_config($network = false, $baseUrls = null)
    {
        $home = function_exists('home_url') ? home_url('/') : '';
        $install = function_exists('site_url') ? site_url('/') : '';
        $hosts = [];
        $add = static function ($url) use (&$hosts) {
            $parts = parse_url((string) $url);
            $scheme = strtolower($parts['scheme'] ?? '');
            $host = strtolower($parts['host'] ?? '');
            if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
                return;
            }
            if (preg_match('/[^\x00-\x7f]/', $host) && function_exists('idn_to_ascii')) {
                $host = defined('INTL_IDNA_VARIANT_UTS46') ? @idn_to_ascii($host, 0, INTL_IDNA_VARIANT_UTS46) : @idn_to_ascii($host);
            }
            $ipv6 = is_string($host) && filter_var(trim($host, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);
            if (!$ipv6 && (!is_string($host) || !preg_match('/^[a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?$/iD', $host))) {
                return;
            }
            $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
            if ($port < 1) {
                return;
            }
            $names = [strtolower($host)];
            if (!$ipv6 && strpos($host, '.') !== false && !filter_var($host, FILTER_VALIDATE_IP)) {
                $names[] = strpos($host, 'www.') === 0 ? substr($host, 4) : 'www.' . $host;
            }
            foreach ($names as $name) {
                $origin = $scheme . '://' . $name . (isset($parts['port']) ? ':' . $port : '');
                $hosts[$name] = $hosts[$name] ?? $origin;
                $hosts[$name . ':' . $port] = $origin;
            }
        };
        foreach ($baseUrls ?? [$home, $install] as $url) {
            $add($url);
        }
        if ($baseUrls !== null) {
            return ['hosts' => $hosts];
        }
        $scheme = parse_url((string) $home, PHP_URL_SCHEME) === 'http' ? 'http' : 'https';
        if (function_exists('get_option')) {
            foreach ([defined('WPS_IC_CF_CNAME') ? WPS_IC_CF_CNAME : 'wps-ic-cf-cname', 'ic_custom_cname'] as $option) {
                $alias = get_option($option);
                if (is_string($alias) && $alias !== '') {
                    $add(strpos($alias, '://') !== false ? $alias : $scheme . '://' . $alias);
                }
            }
        }
        foreach (wps_ic_url_key::languageDomains() as $domain) {
            $add($scheme . '://' . $domain);
        }
        $multisite = function_exists('is_multisite') && is_multisite();
        if ($multisite && $network && function_exists('get_sites')) {
            $query = ['number' => 0, 'archived' => 0, 'spam' => 0, 'deleted' => 0];
            if (function_exists('get_current_network_id')) {
                $query['network_id'] = get_current_network_id();
            }
            foreach ((array) get_sites($query) as $site) {
                if (!empty($site->domain)) {
                    $add($scheme . '://' . $site->domain);
                }
            }
        } elseif ($multisite && function_exists('get_site')) {
            $site = get_site();
            if (!empty($site->domain)) {
                $add($scheme . '://' . $site->domain);
            }
        }
        ksort($hosts);
        return ['hosts' => $hosts, 'install' => $install, 'multisite' => $multisite];
    }
}

if (!function_exists('wpc_cache_host_origin')) {
    function wpc_cache_host_origin($authority, $config = null)
    {
        if (!is_string($authority) || $authority === '') {
            return '';
        }
        if ($config === null) {
            $config = function_exists('home_url') ? wpc_cache_host_config()
                : (defined('WPC_CACHE_HOST_CONFIG') ? WPC_CACHE_HOST_CONFIG : []);
        }
        return $config['hosts'][strtolower($authority)] ?? '';
    }
}

if (is_file(dirname(__DIR__) . '/addons/cache/host-admission.php')) {
    require_once dirname(__DIR__) . '/addons/cache/host-admission.php';
}

class wps_ic_url_key
{
    
    const USER_FOLDER_IDLE_SECONDS = 1209600;

    public $urlKey;
    public $url;
    public $trp_active;
    public $trp_settings;
	private static $url_mappings = [];

    





    private static $captured_request_url = null;
    private static $captured_request_host = null;

    




    public static function captureRequestUrl()
    {
        if (self::$captured_request_url === null) {
            $host = $_SERVER['HTTP_HOST'] ?? '';
            self::$captured_request_host = $host;
            $uri  = $_SERVER['REQUEST_URI'] ?? '';
            self::$captured_request_url = $host . $uri;
        }
    }

    public function __construct()
    {
        $this->trp_active = 0;

        if (class_exists('TRP_Translate_Press')) {
            $this->trp_active = 1;
            $this->trp_settings = get_option('trp_settings');
        }
    }

    








    public static function requestUrl()
    {
        if (self::$captured_request_url !== null) {
            return self::$captured_request_url;
        }

        return ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '');
    }

    public static function cookieSegment($value)
    {
        if (is_array($value)) {
            $value = json_encode($value);
        }
        $value = (string) $value;
        if (preg_match('/^[A-Za-z0-9_-]{1,64}\z/', $value) === 1) {
            return $value;
        }

        return 'x' . substr(md5($value), 0, 16);
    }

    




    public static function variantSeparator()
    {
        return '~';
    }

    




    private static function cookieListFromSettings($rowKey, $filter)
    {
        $list = [];
        if ($rowKey !== '' && function_exists('get_option') && defined('WPS_IC_SETTINGS')) {
            $settings = get_option(WPS_IC_SETTINGS);
            if (is_array($settings) && !empty($settings['cache']['cookies']) && $settings['cache']['cookies'] == 1) {
                $stored = get_option('wps_ic_cache_cookies', []);
                if (is_array($stored) && !empty($stored[$rowKey])) {
                    $list = $stored[$rowKey];
                }
            }
        }
        if (function_exists('apply_filters')) {
            $list = apply_filters($filter, $list);
        }

        $names = [];
        foreach ((array) $list as $name) {
            if (is_scalar($name)) {
                $names[] = (string) $name;
            }
        }

        return $names;
    }

    



    public static function cacheCookiesFromSettings()
    {
        return self::cookieListFromSettings('cookies', 'wps_ic_cache_cookies');
    }

    
    public static function excludeCookiesFromSettings()
    {
        return self::cookieListFromSettings('exclude_cookies', 'wps_ic_exclude_cookies');
    }

    
    public static function mandatoryCookiesFromSettings()
    {
        return self::cookieListFromSettings('', 'wps_ic_mandatory_cookies');
    }

    




    public static function cacheCookies()
    {
        if (defined('WPC_CACHE_COOKIES')) {
            return WPC_CACHE_COOKIES === false ? [] : (array) WPC_CACHE_COOKIES;
        }

        return self::cacheCookiesFromSettings();
    }

    
    public static function excludeCookies()
    {
        if (defined('WPC_EXCLUDE_COOKIES')) {
            return WPC_EXCLUDE_COOKIES === false ? [] : (array) WPC_EXCLUDE_COOKIES;
        }

        return self::excludeCookiesFromSettings();
    }

    
    public static function mandatoryCookies()
    {
        if (defined('WPC_MANDATORY_COOKIES')) {
            return WPC_MANDATORY_COOKIES === false ? [] : (array) WPC_MANDATORY_COOKIES;
        }

        return self::mandatoryCookiesFromSettings();
    }

    





    public static function loginCookieName()
    {
        if (defined('LOGGED_IN_COOKIE') && is_string(LOGGED_IN_COOKIE) && LOGGED_IN_COOKIE !== '' && isset($_COOKIE[LOGGED_IN_COOKIE])) {
            return LOGGED_IN_COOKIE;
        }
        foreach ((array) $_COOKIE as $name => $value) {
            if (strpos((string) $name, 'wordpress_logged_in_') === 0) {
                return (string) $name;
            }
        }

        return '';
    }

    









    public static function userFolder()
    {
        if (!defined('WPC_CACHE_LOGGED_IN') || !WPC_CACHE_LOGGED_IN) {
            return '';
        }
        $name = self::loginCookieName();
        if ($name === '' || !is_string($_COOKIE[$name]) || $_COOKIE[$name] === '') {
            return '';
        }

        return substr(hash('sha256', $name . "\0" . $_COOKIE[$name]), 0, 32) . '/';
    }

    




    public static function loginCookieExpiry($value)
    {
        if (!is_string($value)) {
            return 0;
        }
        $fields = explode('|', $value);
        if (count($fields) !== 4 || preg_match('/^[0-9]{1,12}\z/', $fields[1]) !== 1) {
            return 0;
        }

        return (int) $fields[1];
    }

    





    public static function userFolderDead()
    {
        if (self::userFolder() === '') {
            return false;
        }

        return self::loginCookieExpiry($_COOKIE[self::loginCookieName()]) < time();
    }

    



    public static function excludedCookieName()
    {
        $excludeCookies = self::excludeCookies();
        if (!$excludeCookies) {
            return '';
        }
        foreach (array_keys((array) $_COOKIE) as $cookieName) {
            foreach ($excludeCookies as $excludedCookie) {
                $matches = substr($excludedCookie, -1) === '_'
                    ? stripos((string) $cookieName, $excludedCookie) === 0
                    : strcasecmp((string) $cookieName, $excludedCookie) === 0;
                if ($matches) {
                    return (string) $cookieName;
                }
            }
        }

        return '';
    }

    
    public static function mandatoryCookieMissing()
    {
        foreach (self::mandatoryCookies() as $mandatoryCookie) {
            $found = false;
            if (substr($mandatoryCookie, -1) === '_') {
                foreach ((array) $_COOKIE as $cookieName => $cookieValue) {
                    if (strpos((string) $cookieName, $mandatoryCookie) === 0 && !empty($cookieValue)) {
                        $found = true;
                        break;
                    }
                }
            } else {
                $found = !empty($_COOKIE[$mandatoryCookie]);
            }
            if (!$found) {
                return true;
            }
        }

        return false;
    }

    








    public static function serveRefusal($signedIn = null)
    {
        if (self::userFolderDead()) {
            return 'userfolder';
        }
        $folder = self::userFolder();
        if ($signedIn === null) {
            $loginName = self::loginCookieName();
            if ($folder === '' && $loginName !== '' && is_string($_COOKIE[$loginName]) && $_COOKIE[$loginName] !== '') {
                return 'logged-in-unkeyed';
            }
        } elseif ($signedIn && $folder === '') {
            return 'logged-in-unkeyed';
        } elseif (!$signedIn && $folder !== '') {
            return 'login-cookie-unverified';
        }
        if (self::excludedCookieName() !== '') {
            return 'excluded-cookie';
        }
        if (self::mandatoryCookieMissing()) {
            return 'mandatory-cookie';
        }

        return '';
    }

    private static function variantSegments()
    {
        $cookies = self::cacheCookies();
        $rows = [];
        if (!$cookies) {
            return $rows;
        }
        foreach ($cookies as $cookie_name) {
            if (substr($cookie_name, -1) === '_') {
                foreach ($_COOKIE as $actual_cookie_name => $cookie_value) {
                    if (strpos($actual_cookie_name, $cookie_name) === 0 && !empty($cookie_value)) {
                        $suffix = substr($actual_cookie_name, strlen($cookie_name));
                        $rows[] = [(string) $actual_cookie_name, $cookie_value, self::cookieSegment($cookie_value) . '_' . substr(hash('md5', $suffix), 0, 7)];
                    }
                }
            } elseif (isset($_COOKIE[$cookie_name]) && !empty($_COOKIE[$cookie_name])) {
                $rows[] = [(string) $cookie_name, $_COOKIE[$cookie_name], self::cookieSegment($_COOKIE[$cookie_name])];
            }
        }

        return $rows;
    }

    public static function cookieSuffix()
    {
        $segments = array_column(self::variantSegments(), 2);
        $separator = self::variantSeparator();

        return $segments ? $separator . implode($separator, $segments) : '';
    }

    public static function variantValuesOn()
    {
        return (!function_exists('wpc_policy_cohort') || (int) wpc_policy_cohort('off_variant_values') !== 1)
            && (!function_exists('apply_filters') || apply_filters('wpc_variant_values', true) !== false);
    }

    public static function variantValueState($name, $value)
    {
        if (!self::variantValuesOn()) {
            return 'unknown';
        }
        $declared = function_exists('apply_filters') ? apply_filters('wpc_variant_cookie_values', []) : [];
        if (is_array($declared) && isset($declared[$name]) && is_array($declared[$name])) {
            if (!is_scalar($value)) {
                return 'refused';
            }
            foreach ($declared[$name] as $allowed) {
                if (is_scalar($allowed) && (string) $allowed === (string) $value) {
                    return 'vouched';
                }
            }

            return 'refused';
        }
        if ($name === 'pll_language' || $name === 'wp-wpml_current_language' || $name === 'wcml_client_currency_language') {
            $members = self::variantLanguageMembers($name);
            if (!$members) {
                return 'unknown';
            }

            return is_string($value) && in_array($value, $members, true) ? 'vouched' : 'refused';
        }

        return 'unknown';
    }

    public static function variantLanguageMembers($name)
    {
        $members = [];
        if ($name === 'pll_language') {
            if (function_exists('pll_languages_list')) {
                foreach ((array) pll_languages_list(['fields' => 'slug']) as $slug) {
                    if (is_scalar($slug)) {
                        $members[] = (string) $slug;
                    }
                }
            }
        } elseif (function_exists('apply_filters')) {
            $wpml = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);
            foreach (is_array($wpml) ? array_keys($wpml) : [] as $code) {
                $members[] = (string) $code;
            }
        }
        if (function_exists('apply_filters')) {
            foreach ((array) apply_filters('wpc_served_languages', []) as $code) {
                if (is_scalar($code)) {
                    $members[] = (string) $code;
                }
            }
        }

        return $members;
    }

    public static function variantFolderCap()
    {
        $cap = defined('WPC_VARIANT_FOLDER_CAP') ? (int) WPC_VARIANT_FOLDER_CAP : 24;
        if (function_exists('apply_filters')) {
            $cap = (int) apply_filters('wpc_variant_folder_cap', $cap);
        }

        return max(1, $cap);
    }

    




    public static function variantFolderOverCap($cacheRoot, $urlKey, $suffix)
    {
        if ($suffix === '' || (string) $urlKey === '' || @is_dir($cacheRoot . $urlKey . $suffix)) {
            return false;
        }
        $prefix = $urlKey . self::variantSeparator();
        $count = 0;
        $handle = @opendir($cacheRoot);
        if ($handle === false) {
            return false;
        }
        while (($name = readdir($handle)) !== false) {
            if (strpos($name, $prefix) === 0 && @is_dir($cacheRoot . $name)) {
                $count++;
            }
        }
        closedir($handle);
        $cap = self::variantFolderCap();

        return $count >= $cap ? ['count' => $count, 'cap' => $cap] : false;
    }

    public static function variantStoreRefusal($cacheRoot, $urlKey)
    {
        $rows = self::variantSegments();
        if (!$rows) {
            return false;
        }
        $bounded = true;
        foreach ($rows as $row) {
            $state = self::variantValueState($row[0], $row[1]);
            if ($state === 'refused') {
                return ['reason' => 'variant-value', 'cookie' => $row[0]];
            }
            if ($state !== 'vouched') {
                $bounded = false;
            }
        }
        if ($bounded) {
            return false;
        }
        $over = self::variantFolderOverCap($cacheRoot, $urlKey, self::cookieSuffix());

        return $over === false ? false : ['reason' => 'variant-cap'] + $over;
    }

    public static function requestCacheHost()
    {
        return wpc_cache_host_origin($_SERVER['HTTP_HOST'] ?? '') !== ''
            && (self::$captured_request_url === null || self::$captured_request_host === ($_SERVER['HTTP_HOST'] ?? '')
                || wpc_cache_host_origin(self::$captured_request_host) !== '');
    }

    public static function critRequestKey($clean = false)
    {
        $admitted = function_exists('wpc_kick_admit') && function_exists('wpc_crit_request_host_is_home')
            ? wpc_request_host_is_home()
            : self::requestCacheHost();
        if (!$admitted) {
            return '';
        }
        $url = self::requestUrl();
        if ($clean) {
            $url = strstr($url, '?', true);
        }
        return $url ? (new self())->setup($url) : '';
    }

    public function setup($url = '')
    {
      if (empty($url)) {
          if (!self::requestCacheHost()) {
              return $this->urlKey = '';
          }
          
          
          $url = self::requestUrl();
      }

	    $original_url = $url;

        $this->urlKey = $this->keyFor($url);

	    
	    if ($this->urlKey !== '') {
	        self::$url_mappings[$this->urlKey] = $original_url;
	    }

        return $this->urlKey;
    }

    




    public function keyFor($url)
    {
        $url = $this->keyUrl($url);
        if ($url === null) {
            return '';
        }
        $url = str_replace(['?'], '', $url);
        $url = str_replace(['='], '-', $url);
        $url = str_replace(['&'], '_', $url);

        return $this->createUrlKey($url);
    }

    private function keyUrl($url)
    {
        $url = str_replace(['https://', 'http://'], '', (string) $url);
        $queryAt = strpos($url, '?');
        $rawQuery = $queryAt === false ? '' : (string) substr($url, $queryAt + 1);
        $fragmentAt = strpos($rawQuery, '#');
        if ($fragmentAt !== false) {
            $rawQuery = substr($rawQuery, 0, $fragmentAt);
        }
        if ($rawQuery !== '' && !self::queryIsPlain($rawQuery)) {
            return null;
        }
        $url = rtrim($url, '?');
        $url = rtrim($url, '/');
        $url = str_replace('wpc_visitor_mode=true', '', $url);
        $url = str_replace('?remote_generate_critical=true', '', $url);
        $url = str_replace('dbgCache=true', '', $url);
        $url = str_replace('forceCritical=true', '', $url);
        $url = str_replace('removeCritical=true', '', $url);
        $url = preg_replace('/&?forceRecombine=true.*/', '', $url);

        $url = $this->removeTrackingParams($url);

        $url = rtrim($url, '?');
        $url = rtrim($url, '/');

        return $url;
    }

    
    public static function pageIdentity($url = '', $pairs = null)
    {
        $keyUrl = (new self())->keyUrl((string) $url === '' ? self::requestUrl() : $url);
        if ($keyUrl === null) {
            return '';
        }
        $cut = strcspn($keyUrl, '?#');
        $path = rtrim(urldecode(substr($keyUrl, 0, $cut)), '/') . urldecode(substr($keyUrl, $cut));
        if (preg_match('/[\x80-\xFF]/', $path) !== 1) {
            $path = strtolower($path);
        } elseif (preg_match('//u', $path) !== 1) {
            $path = "\xFF";
        } elseif (function_exists('mb_strtolower')) {
            $path = mb_strtolower($path, 'UTF-8');
        } else {
            $path = strtr($path, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
        }
        $path = preg_replace('#/{2,}#', '/', $path);
        $pairs = $pairs === null ? self::variantPairs() : array_values((array) $pairs);

        return substr(sha1($path . "\n" . implode("\n", $pairs)), 0, 32);
    }

    public static function variantPairs()
    {
        $pairs = [];
        foreach (self::variantSegments() as $row) {
            $value = is_array($row[1]) ? json_encode($row[1]) : (string) $row[1];
            $pairs[] = $row[0] . '=' . $value;
        }
        sort($pairs, SORT_STRING);

        return $pairs;
    }

    






    
    
    
    
    
    public static function cleanRequestKey()
    {
        try {
            $url = self::$captured_request_url;
            if ($url === null) {
                $url = ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '');
            }
            $url = (string) $url;
            if ($url === '' || strpos($url, '?') === false || !self::requestCacheHost()) {
                return '';
            }
            return (string) (new self())->setup(strtok($url, '?'));
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function trackingParams()
    {
        return ['disable_cache', 'wpcnc', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_expid', 'utm_term', 'utm_content', 'mtm_source', 'mtm_medium', 'mtm_campaign', 'mtm_keyword', 'mtm_cid', 'mtm_content', 'pk_source', 'pk_medium', 'pk_campaign', 'pk_keyword', 'pk_cid', 'pk_content', 'fb_action_ids', 'fb_action_types', 'fb_source', 'fbclid', 'campaignid', 'adgroupid', 'adid', 'gclid', 'age-verified', 'ao_noptimize', 'usqp', 'cn-reloaded', '_ga', 'sscid', 'gclsrc', '_gl', 'mc_cid', 'mc_eid', '_bta_tid', '_bta_c', 'trk_contact', 'trk_msg', 'trk_module', 'trk_sid', 'gdfms', 'gdftrk', 'gdffi', '_ke', 'redirect_log_mongo_id', 'redirect_mongo_id', 'sb_referer_host', 'mkwid', 'pcrid', 'ef_id', 's_kwcid', 'msclkid', 'dm_i', 'epik', 'pp', 'gbraid', 'wbraid', 'gad_source', 'gad_campaignid', 'srsltid', 'utm_id', 'wpc_key',
            
            
            'wpc_stages', 'stop_before', 'stop_after', 'no_rewriter'];
    }

    














    public static function controlParams()
    {
        return ['disable_cache', 'wpcnc', 'ao_noptimize', 'age-verified', 'cn-reloaded', 'usqp',
            'disablewpc', 'wpc_visitor_mode', 'remote_generate_critical', 'dbgcache',
            'forcecritical', 'removecritical', 'forcerecombine', 'crit', 'cdn', 'nocache',
            'wpc_no_buffer', 'wpc_smoke', 'wpcdoc', 'wpc_perf_debug', 'wpc_img_debug',
            'wpc_tier', 'wpc_key', 'wpc_stages', 'stop_before', 'stop_after', 'no_rewriter', 'apikey', 'wpc_sig', 'wpc_exp'];
    }

    public static function tierNames()
    {
        return ['control', 'free', 'local', 'edge'];
    }

    






















    public static function personalCookieNames()
    {
        $defaults = ['simplefavorites', 'wp-postpass_', 'comment_author_',
            'woocommerce_cart_hash', 'woocommerce_items_in_cart'];
        $pluginsLoaded = function_exists('did_action') && did_action('plugins_loaded');
        if (!$pluginsLoaded && defined('WPC_PERSONAL_COOKIES') && is_array(WPC_PERSONAL_COOKIES)) {
            return WPC_PERSONAL_COOKIES;
        }
        $names = function_exists('apply_filters') ? apply_filters('wpc_personal_cookies', $defaults) : $defaults;
        return is_array($names) ? array_values($names) : [];
    }

    














    public static function personalCookieMatch()
    {
        $requestCookieNames = self::requestCookieNames();
        if (!$requestCookieNames) {
            return '';
        }
        $personalNames = self::personalCookieNames();
        foreach ($requestCookieNames as $cookieName) {
            $cookieName = (string) $cookieName;
            foreach ($personalNames as $personalName) {
                $personalName = (string) $personalName;
                if ($personalName === '') {
                    continue;
                }
                if (substr($personalName, -1) === '_') {
                    if (stripos($cookieName, $personalName) === 0) {
                        return $cookieName;
                    }
                } elseif (strcasecmp($cookieName, $personalName) === 0) {
                    return $cookieName;
                }
            }
        }
        return '';
    }

    public static function sessionCookieMatch()
    {
        $personal = self::personalCookieMatch();
        foreach (self::requestCookieNames() as $name) {
            if (preg_match('/^(?:sbjs_|_hjSession|_hj|pys_|ajs_)|^(?:_pin_unauth|cli_user_preference|wordpress_test_cookie)$/i', $name)) { continue; }
            if ($name === $personal || preg_match('/^(?:sid|connect[._]sid|tinv_wishlistkey|yith_wcwl_products|woocommerce_recently_viewed)$|^(?:_shopify_|bp-|pmpro_|simple_wp_membership_sec_|mepr_|learndash|phpbb)|session|sess|cart|token|auth|login|user|wordpress_|wp-postpass|comment_author/i', $name)) { return $name; }
        }
        return '';
    }

    





    private static function requestCookieNames()
    {
        $names = [];
        $cookieHeader = isset($_SERVER['HTTP_COOKIE']) ? (string) $_SERVER['HTTP_COOKIE'] : '';
        if ($cookieHeader !== '') {
            foreach (explode(';', $cookieHeader) as $pair) {
                $equalsAt = strpos($pair, '=');
                $name = trim($equalsAt === false ? $pair : substr($pair, 0, $equalsAt));
                if ($name !== '') {
                    $names[$name] = true;
                }
            }
        }
        if (!empty($_COOKIE) && is_array($_COOKIE)) {
            foreach (array_keys($_COOKIE) as $name) {
                $names[(string) $name] = true;
            }
        }
        return array_map('strval', array_keys($names));
    }

    



















    public static function cacheQueryParams()
    {
        $varying  = defined('WPC_CACHE_QUERY_PARAMS') ? ((WPC_CACHE_QUERY_PARAMS === false) ? [] : (array) WPC_CACHE_QUERY_PARAMS) : null;
        $ignored  = defined('WPC_IGNORE_QUERY_PARAMS') ? ((WPC_IGNORE_QUERY_PARAMS === false) ? [] : (array) WPC_IGNORE_QUERY_PARAMS) : null;

        if (($varying === null || $ignored === null) && function_exists('get_option')) {
            $stored = get_option('wps_ic_cache_query_params', []);
            $stored = is_array($stored) ? $stored : [];
            if ($varying === null) {
                $varying = (!empty($stored['params']) && is_array($stored['params'])) ? $stored['params'] : [];
            }
            if ($ignored === null) {
                $ignored = (!empty($stored['exclude_params']) && is_array($stored['exclude_params'])) ? $stored['exclude_params'] : [];
            }
        }

        
        
        
        $normalise = function ($list) {
            $clean = [];
            foreach ((array) $list as $name) {
                if (!is_string($name) && !is_numeric($name)) {
                    continue;
                }
                $name = strtolower(trim((string) $name));
                if ($name === '' || $name[0] === '#') {
                    continue;
                }
                $clean[$name] = true;
            }

            return array_keys($clean);
        };

        return ['params' => $normalise($varying), 'exclude_params' => $normalise($ignored)];
    }

    








    public static function tierKey($mint = true)
    {
        if (defined('WPC_TIER_KEY') && (string) WPC_TIER_KEY !== '') {
            return (string) WPC_TIER_KEY;
        }
        if (!function_exists('get_option')) {
            return '';
        }
        $tierKey = (string) get_option('wpc_tier_key', '');
        if ($tierKey !== '' || !$mint) {
            return $tierKey;
        }
        if (function_exists('random_bytes')) {
            try { $tierKey = bin2hex(random_bytes(16)); } catch (\Throwable $e) { $tierKey = ''; }
        }
        if ($tierKey === '' && function_exists('wp_generate_password')) {
            $tierKey = (string) wp_generate_password(32, false, false);
        }
        if ($tierKey !== '' && function_exists('update_option')) {
            update_option('wpc_tier_key', $tierKey, false);
        }
        return $tierKey;
    }

    





    public static function tierCacheOn()
    {
        
        
        
        return defined('WPC_TIER_CACHE') && WPC_TIER_CACHE;
    }

    






    public static function tierWriteBlocked()
    {
        $queryString = isset($_SERVER['QUERY_STRING']) ? (string) $_SERVER['QUERY_STRING'] : '';
        if ($queryString === '' || stripos($queryString, 'wpc_tier') === false) {
            return false;
        }
        return !(defined('WPC_TIER_ACTIVE') && WPC_TIER_ACTIVE);
    }

    













    public static function queryIsCacheable($queryString, $context = 'read')
    {
        $queryString = (string) $queryString;
        if (trim($queryString) === '') {
            return true;
        }
        if (!self::queryIsPlain($queryString)) {
            return false;
        }
        $controlParams = array_flip(self::controlParams());
        $allowedParams = array_flip(array_map('strtolower', self::trackingParams()));
        
        
        foreach (['dclid', 'ref', 'igshid', 'ttclid'] as $legacyParam) {
            $allowedParams[$legacyParam] = 1;
        }
        
        
        
        
        
        $wpc_query_lists = self::cacheQueryParams();
        foreach (array_merge($wpc_query_lists['params'], $wpc_query_lists['exclude_params']) as $wpc_site_param) {
            $allowedParams[$wpc_site_param] = 1;
        }
        $queryArgs = [];
        parse_str($queryString, $queryArgs);
        
        
        
        
        
        
        if (self::tierCacheOn()) {
            $tierArm = '';
            foreach ((array) $queryArgs as $argName => $argValue) {
                if (strtolower((string) $argName) === 'wpc_tier') { $tierArm = (string) $argValue; }
            }
            if ($tierArm !== '') {
                $tierName = strtolower(preg_replace('/[^A-Za-z]/', '', $tierArm));
                if (!in_array($tierName, self::tierNames(), true)) {
                    return false;
                }
                if ($context === 'write' && !(defined('WPC_TIER_ACTIVE') && WPC_TIER_ACTIVE)) {
                    return false;
                }
                foreach (array_keys((array) $queryArgs) as $argName) {
                    if (in_array(strtolower((string) $argName), ['wpc_tier', 'wpc_key'], true)) {
                        unset($queryArgs[$argName]);
                    }
                }
            }
        }
        foreach (array_keys((array) $queryArgs) as $paramName) {
            $paramName = strtolower((string) $paramName);
            if (isset($controlParams[$paramName]) || strpos($paramName, 'wpc_lever_') === 0) {
                return false;
            }
            
            
            if (strpos($paramName, 'utm_') === 0 || strpos($paramName, 'mtm_') === 0
                || strpos($paramName, 'pk_') === 0) {
                continue;
            }
            if (!isset($allowedParams[$paramName])) {
                return false;
            }
        }
        return true;
    }

    public function removeTrackingParams($url)
    {
        if (empty($url) || !$url) return;


        $trackingParams = self::trackingParams();

        $parts = parse_url($url);

        if (!isset($parts['query'])) {
            return $url; 
        }

        parse_str($parts['query'], $query);

        foreach ($trackingParams as $param) {
            unset($query[$param]);
        }

        
        
        
        
        $ignoredParams = self::cacheQueryParams()['exclude_params'];
        if (!empty($ignoredParams)) {
            $ignoredParams = array_flip($ignoredParams);
            foreach (array_keys($query) as $queryParam) {
                if (isset($ignoredParams[strtolower((string) $queryParam)])) {
                    unset($query[$queryParam]);
                }
            }
        }

        $queryString = http_build_query($query);

        
        $cleanUrl = '';

        if (isset($parts['scheme'])) {
            $cleanUrl .= $parts['scheme'] . '://';
        }

        if (isset($parts['user'])) {
            $cleanUrl .= $parts['user'];
            if (isset($parts['pass'])) {
                $cleanUrl .= ':' . $parts['pass'];
            }
            $cleanUrl .= '@';
        }

        if (isset($parts['host'])) {
            $cleanUrl .= $parts['host'];
        }

        if (isset($parts['port'])) {
            $cleanUrl .= ':' . $parts['port'];
        }

        if (isset($parts['path'])) {
            $cleanUrl .= $parts['path'];
        }

        if ($queryString) {
            $cleanUrl .= '?' . $queryString;
        }

        if (isset($parts['fragment'])) {
            $cleanUrl .= '#' . $parts['fragment'];
        }

        return $cleanUrl;
    }

    public function createUrlKey($url)
    {
        $url = str_replace(['http://', 'https://'], '', $url);

        if (strpos($url, '?testCritical') !== false) {
            $url = explode('?', $url)[0];
        }

        if (strpos($url, '?dbgCache') !== false) {
            $url = explode('?', $url)[0];
        }

        if (strpos($url, '?dbg_') !== false) {
            $url = explode('?', $url)[0];
        }

        return $this->sanitize_title(urldecode(rtrim($url, '/')));
    }

    private function sanitize_title($title, $fallback_title = '', $context = 'save')
    {
        $raw_title = $title;

        if ('save' === $context) {
            $title = $this->remove_accents($title);
        }

        $title = $this->sanitize_title_with_dashes($title);

        if ('' === $title || false === $title) {
            $title = $fallback_title;
        }

        return $title;
    }

    private function remove_accents($string)
    {
        if (!preg_match('/[\x80-\xff]/', $string)) {
            return $string;
        }

        if ($this->seems_utf8($string)) {
            return strtr($string, $this->utf8_char_map());
        } else {
            return $string; 
        }
    }

    private function seems_utf8($str)
    {
        $this->mbstring_binary_safe_encoding();
        $length = strlen($str);
        $this->reset_mbstring_encoding();
        for ($i = 0; $i < $length; $i++) {
            $c = ord($str[$i]);
            if ($c < 0x80) {
                $n = 0;
            } elseif (($c & 0xE0) == 0xC0) {
                $n = 1;
            } elseif (($c & 0xF0) == 0xE0) {
                $n = 2;
            } elseif (($c & 0xF8) == 0xF0) {
                $n = 3;
            } elseif (($c & 0xFC) == 0xF8) {
                $n = 4;
            } elseif (($c & 0xFE) == 0xFC) {
                $n = 5;
            } else {
                return false;
            }
            for ($j = 0; $j < $n; $j++) {
                if ((++$i == $length) || ((ord($str[$i]) & 0xC0) != 0x80)) {
                    return false;
                }
            }
        }
        return true;
    }

    private function mbstring_binary_safe_encoding($reset = false)
    {
        static $encodings = [];
        static $overloaded = null;

        if (is_null($overloaded)) {
            $overloaded = function_exists('mb_internal_encoding');
        }

        if (false === $overloaded) {
            return;
        }

        if (!$reset) {
            $encoding = mb_internal_encoding();
            array_push($encodings, $encoding);
            mb_internal_encoding('ISO-8859-1');
        }

        if ($reset && $encodings) {
            $encoding = array_pop($encodings);
            mb_internal_encoding($encoding);
        }
    }

    private function reset_mbstring_encoding()
    {
        $this->mbstring_binary_safe_encoding(true);
    }

    private function utf8_char_map()
    {
        return ['À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A', 'Æ' => 'AE', 'Ç' => 'C', 'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ð' => 'D', 'Ñ' => 'N', 'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ø' => 'O', 'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ý' => 'Y', 'Þ' => 'TH', 'ß' => 's', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'æ' => 'ae', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ð' => 'd', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'þ' => 'th', 'ÿ' => 'y'
        ];
    }

    private function sanitize_title_with_dashes($title, $context = 'display')
    {
        $title = strip_tags($title);

        $title = preg_replace('|%([a-fA-F0-9][a-fA-F0-9])|', '---$1---', $title);
        $title = str_replace('%', '', $title);
        $title = preg_replace('|---([a-fA-F0-9][a-fA-F0-9])---|', '%$1', $title);

        if ($this->seems_utf8($title)) {
            if (function_exists('mb_strtolower')) {
                $title = mb_strtolower($title, 'UTF-8');
            }
            $title = $this->utf8_uri_encode($title, 200);
        }

        $title = strtolower($title);

        if ('save' === $context) {
            $title = str_replace(['%c2%a0', '%e2%80%93', '%e2%80%94'], '-', $title);
            $title = str_replace(['&nbsp;', '&#160;', '&ndash;', '&#8211;', '&mdash;', '&#8212;'], '-', $title);
            $title = str_replace('/', '-', $title);

            $title = str_replace(['%c2%ad', '%c2%a1', '%c2%bf', '%c2%ab', '%c2%bb', '%e2%80%b9', '%e2%80%ba', '%e2%80%98', '%e2%80%99', '%e2%80%9c', '%e2%80%9d', '%e2%80%9a', '%e2%80%9b', '%e2%80%9e', '%e2%80%9f', '%e2%80%a2', '%c2%a9', '%c2%ae', '%c2%b0', '%e2%80%a6', '%e2%84%a2', '%c2%b4', '%cb%8a', '%cc%81', '%cd%81', '%cc%80', '%cc%84', '%cc%8c'], '', $title);

            $title = str_replace('%c3%97', 'x', $title);
        }

        $title = preg_replace('/&.+?;/', '', $title);
        $title = str_replace('.', '-', $title);

        $title = preg_replace('/[^%a-z0-9 _-]/', '', $title);
        $title = preg_replace('/\s+/', '-', $title);
        $title = preg_replace('|-+|', '-', $title);
        $title = trim($title, '-');

        return $title;
    }

    private function utf8_uri_encode($utf8_string, $length = 0)
    {
        $unicode = '';
        $values = [];
        $num_octets = 1;
        $unicode_length = 0;

        $this->mbstring_binary_safe_encoding();
        $string_length = strlen($utf8_string);
        $this->reset_mbstring_encoding();

        for ($i = 0; $i < $string_length; $i++) {
            $value = ord($utf8_string[$i]);

            if ($value < 128) {
                if ($length && ($unicode_length >= $length)) {
                    break;
                }
                $unicode .= chr($value);
                $unicode_length++;
            } else {
                if (count($values) == 0) {
                    if ($value < 224) {
                        $num_octets = 2;
                    } elseif ($value < 240) {
                        $num_octets = 3;
                    } else {
                        $num_octets = 4;
                    }
                }

                $values[] = $value;

                if ($length && ($unicode_length + ($num_octets * 3)) > $length) {
                    break;
                }
                if (count($values) == $num_octets) {
                    foreach ($values as $val) {
                        $unicode .= '%' . dechex($val);
                    }
                    $unicode_length += $num_octets * 3;
                    $values = [];
                    $num_octets = 1;
                }
            }
        }

        return $unicode;
    }

    public function is_external($url)
    {
        if (empty($url)) {
            return false;
        }

        $site_url = home_url();
        $url = str_replace(['https://', 'http://'], '', $url);
        $site_url = str_replace(['https://', 'http://'], '', $site_url);

        if (strpos($url, '/') === 0 && strpos($url, '//') === false) {
            
            return false;
        } elseif (strpos($url, $site_url) === false || strpos($url, '//') === 0) {
            return true;
        } else {
            return false;
        }
    }

    public function removeUrl($url)
    {
        $siteUrl = home_url();
        $noUrl = str_replace($siteUrl, '', $url);

        $noUrl = str_replace('&remote_generate_critical=1', '', $noUrl);
        $noUrl = str_replace('&apikey=' . get_option(WPS_IC_OPTIONS)['api_key'], '', $noUrl);

        if ($this->trp_active) {
            global $TRP_LANGUAGE;

            if ($TRP_LANGUAGE == $this->trp_settings['default-language']) {
                if (isset($this->trp_settings['add-subdirectory-to-default-language']) && $this->trp_settings['add-subdirectory-to-default-language'] == 'yes') {
                    $pos = strpos($noUrl, $this->trp_settings['url-slugs'][$TRP_LANGUAGE] . '/');
                    if ($pos !== false) {
                        $noUrl = substr_replace($noUrl, '', $pos, strlen($this->trp_settings['url-slugs'][$TRP_LANGUAGE] . '/'));
                    }
                }
            } else {
                $pos = strpos($noUrl, $this->trp_settings['url-slugs'][$TRP_LANGUAGE] . '/');
                if ($pos !== false) {
                    $noUrl = substr_replace($noUrl, '', $pos, strlen($this->trp_settings['url-slugs'][$TRP_LANGUAGE] . '/'));
                }
            }
        }

        return $noUrl;
    }

    public function get_allowed_params()
    {
        return ['lang', 'wpc_visitor_mode'];
    }

    





    public static function servedLanguages()
    {
        $codes = [];
        $add = function ($code) use (&$codes) {
            $code = strtolower(str_replace('_', '-', trim((string) $code)));
            $primary = preg_split('/[-@]/', $code, 2)[0];
            if (preg_match('/^[a-z]{2,3}$/', $primary) !== 1) {
                return;
            }
            $codes[$primary] = true;
            if (preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/', $code) === 1) {
                $codes[$code] = true;
            }
        };
        if (function_exists('apply_filters')) {
            $wpml = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);
            foreach (is_array($wpml) ? $wpml : [] as $code => $language) {
                $add($code);
                if (is_array($language) && isset($language['default_locale'])) { $add($language['default_locale']); }
            }
        }
        if (function_exists('pll_languages_list')) {
            foreach (['slug', 'locale'] as $field) {
                foreach ((array) pll_languages_list(['fields' => $field]) as $code) { $add($code); }
            }
        }
        if (!empty($GLOBALS['q_config']['enabled_languages']) && is_array($GLOBALS['q_config']['enabled_languages'])) {
            foreach ($GLOBALS['q_config']['enabled_languages'] as $code) { $add($code); }
        }
        if (function_exists('get_locale')) { $add(get_locale()); }
        if (function_exists('get_option')) { $add(get_option('WPLANG')); }
        if (function_exists('get_available_languages')) {
            foreach ((array) get_available_languages() as $code) { $add($code); }
        }
        if (function_exists('apply_filters')) {
            foreach ((array) apply_filters('wpc_served_languages', []) as $code) { $add($code); }
        }
        return $codes;
    }

    



    public static function languageServed($value)
    {
        if (!is_string($value)) {
            return false;
        }
        $code = strtolower(str_replace('_', '-', trim($value)));
        return $code !== '' && isset(self::servedLanguages()[$code]);
    }

    




    public static function queryIsPlain($rawQuery)
    {
        $seen = [];
        foreach (explode('&', (string) $rawQuery) as $segment) {
            $cut = strpos($segment, '=');
            $rawName = $cut === false ? $segment : substr($segment, 0, $cut);
            $name = urldecode($rawName);
            $open = strpos($name, '[');
            if ($open !== false) {
                $name = substr($name, 0, $open);
            }
            $name = strtr($name, [' ' => '_', '.' => '_']);
            if ($name === '') {
                continue;
            }
            if ($rawName !== $name) {
                return false;
            }
            $folded = strtolower($name);
            if (isset($seen[$folded])) {
                return false;
            }
            $seen[$folded] = true;
            if (($name === 'wpc_visitor_mode' || $name === 'remote_generate_critical') && ($cut === false ? '' : substr($segment, $cut + 1)) !== 'true') {
                return false;
            }
        }
        return true;
    }

    




    public static function allowedParamValuesOk(array $query, $rawQuery)
    {
        if (!self::queryIsPlain($rawQuery)) {
            return false;
        }
        if (array_key_exists('wpc_visitor_mode', $query) && $query['wpc_visitor_mode'] !== 'true') {
            return false;
        }
        if (array_key_exists('lang', $query) && !self::languageServed($query['lang'])) {
            return false;
        }
        return true;
    }

	public static function getUrlFromKey($url_key, $home = null, $cacheFolder = true, $record = true)
	{
		if (isset(self::$url_mappings[$url_key])) {
			return self::$url_mappings[$url_key];
		}


		if (!empty($url_key) && is_string($url_key) && strpos($url_key, '/') === false && strpos($url_key, '..') === false) {
			$candidates = [];
			if (defined('WPS_IC_CRITICAL')) {
				$candidates[] = rtrim(WPS_IC_CRITICAL, '/') . '/' . $url_key . '/url.txt';
			}
			if ($cacheFolder && defined('WPS_IC_CACHE')) {
				$candidates[] = rtrim(WPS_IC_CACHE, '/') . '/' . $url_key . '/url.txt';
			}
			foreach ($candidates as $file) {
				if (@is_readable($file)) {
					$clean = self::sanitizeSameHostUrl((string) @file_get_contents($file), $home);
					if ($clean !== '') {
						if ($record) { self::$url_mappings[$url_key] = $clean; }
						return $clean;
					}
				}
			}
		}
		return '';
	}


	







	public static function isPageUrl($url)
	{
		$path = (string) parse_url((string) $url, PHP_URL_PATH);
		if ($path === '') {
			return true;
		}
		return !preg_match(
			'#(?:^|/)(?:wp-admin(?:/|$)|wp-json(?:/|$)|wp-login\.php|wp-cron\.php|xmlrpc\.php'
			. '|admin-ajax\.php|wp-comments-post\.php|wp-signup\.php|wp-activate\.php'
			. '|wp-trackback\.php|wp-mail\.php|wp-links-opml\.php)#i',
			$path
		);
	}

	public static function persistKeyUrl($url_key, $url)
	{
		if (empty($url_key) || !is_string($url_key) || empty($url) || !defined('WPS_IC_CRITICAL')
			|| strpos($url_key, '/') !== false || strpos($url_key, '..') !== false) {
			return false;
		}
		$clean = self::sanitizeSameHostUrl($url);
		if ($clean === '' || !self::isPageUrl($clean)) {
			return false;
		}
		$dir  = rtrim(WPS_IC_CRITICAL, '/') . '/' . $url_key . '/';
		$file = $dir . 'url.txt';
		if (@is_readable($file) && trim((string) @file_get_contents($file)) === $clean) {
			return true;
		}
		if (!is_dir($dir)) {
			if (!function_exists('wp_mkdir_p') || !wp_mkdir_p($dir)) {
				return false;
			}
		}
		$tmp = $file . '.' . uniqid('tmp', true);
		if (wpc_fs_put($tmp, $clean) === false) {
			return false;
		}
		if (!@rename($tmp, $file)) {
			@unlink($tmp);
			return false;
		}
		return true;
	}

	








	public static function isSitePage($url)
	{
		$clean = self::sanitizeSameHostUrl((string) $url);
		self::$refusal = 'endpoint';
		if ($clean === '' || !self::isPageUrl($clean) || !function_exists('wpc_address_identity') || !function_exists('home_url')) {
			return false;
		}
		self::$refusal = 'not-a-page';
		self::$languageDirectories = self::languageDirectories();
		$paged = 0;
		$base = $clean;
		if (preg_match('#^(.*/)page/([1-9][0-9]{0,5})/?$#', $clean, $pagedParts) === 1) {
			$base = $pagedParts[1];
			$paged = (int) $pagedParts[2];
		}
		$forms = self::addressForms($base);
		$listing = function (array $postTypes, $count = null) use ($paged, $clean) {
			if ($paged === 0 || ($paged >= 2 && $paged <= self::listingMaxPages($postTypes, $count, $clean))) {
				return true;
			}
			self::$refusal = 'page-number';
			return false;
		};
		$staticFront = function_exists('get_option') && get_option('show_on_front') === 'page';
		if (self::anyAddress($forms, home_url('/'))) {
			if ($paged > 0 && $staticFront) {
				self::$refusal = 'page-number';
				return false;
			}
			return $listing(['post']);
		}
		$postsPage = $staticFront ? (int) get_option('page_for_posts') : 0;
		if ($postsPage > 0 && function_exists('get_permalink') && function_exists('get_post_status') && get_post_status($postsPage) === 'publish'
			&& self::anyAddress($forms, get_permalink($postsPage))) {
			return $listing(['post']);
		}
		$claim = self::dateShape($forms);
		if ($claim !== null) {
			self::$refusal = 'date-shape';
			return self::datePeriodValid($claim) && self::anyAddress($forms, self::datePeriodLink($claim)) && self::datePeriodPosts($claim, false) > 0
				&& $listing(['post'], function () use ($claim) { return self::datePeriodPosts($claim, true); });
		}
		if ($paged === 0 && self::isSingularAddress($clean, $forms)) {
			return true;
		}
		$slug = rawurldecode((string) basename(trim((string) parse_url($base, PHP_URL_PATH), '/')));
		if ($slug !== '' && function_exists('get_taxonomies') && function_exists('get_term_by') && function_exists('get_term_link')) {
			foreach ((array) get_taxonomies(['public' => true], 'names') as $taxonomy) {
				$term = get_term_by('slug', $slug, $taxonomy);
				if (!is_object($term) || !self::anyAddress($forms, get_term_link($term))) {
					continue;
				}
				$taxonomyObject = function_exists('get_taxonomy') ? get_taxonomy($taxonomy) : null;
				$types = is_object($taxonomyObject) && !empty($taxonomyObject->object_type) ? (array) $taxonomyObject->object_type : ['post'];
				$flat = function_exists('is_taxonomy_hierarchical') && !is_taxonomy_hierarchical($taxonomy) && isset($term->count);
				return $listing($types, $flat ? (int) $term->count : null);
			}
		}
		if (function_exists('get_post_types') && function_exists('get_post_type_archive_link')) {
			foreach ((array) get_post_types(['public' => true, 'has_archive' => true], 'names') as $postType) {
				if (self::anyAddress($forms, get_post_type_archive_link($postType))) {
					return $listing([$postType]);
				}
			}
		}
		if ($slug !== '' && function_exists('get_user_by') && function_exists('get_author_posts_url')) {
			$author = get_user_by('slug', $slug);
			if (is_object($author) && !empty($author->ID) && self::anyAddress($forms, get_author_posts_url($author->ID))) {
				return $listing(['post'], function_exists('count_user_posts') ? function () use ($author) { return (int) count_user_posts($author->ID, 'post', true); } : null);
			}
		}
		return function_exists('apply_filters') && apply_filters('wpc_url_is_site_page', false, $clean) === true;
	}

	
	private static $refusal = '';

	public static function lastRefusal()
	{
		return self::$refusal;
	}

	
	private static $languageDirectories = [];

	




	private static function languageDirectories()
	{
		$directories = [];
		if (function_exists('apply_filters') && (int) apply_filters('wpml_setting', 0, 'language_negotiation_type') === 1) {
			$active = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);
			foreach (is_array($active) ? array_keys($active) : [] as $code) {
				$directories[] = (string) $code;
			}
		}
		if (function_exists('pll_languages_list') && function_exists('get_option')) {
			$polylang = get_option('polylang');
			if (is_array($polylang) && isset($polylang['force_lang']) && (int) $polylang['force_lang'] === 1) {
				foreach ((array) pll_languages_list(['fields' => 'slug']) as $slug) {
					$directories[] = (string) $slug;
				}
			}
		}
		if (class_exists('TRP_Translate_Press') && function_exists('get_option')) {
			$translatePress = get_option('trp_settings');
			foreach (is_array($translatePress) && !empty($translatePress['url-slugs']) ? (array) $translatePress['url-slugs'] : [] as $slug) {
				$directories[] = (string) $slug;
			}
		}
		if (function_exists('apply_filters')) {
			$directories = (array) apply_filters('wpc_language_directories', $directories);
		}
		return array_values(array_unique(array_filter(array_map(function ($name) { return strtolower(trim((string) $name, '/')); }, $directories), function ($name) { return $name !== ''; })));
	}

	
	private static function addressForms($address)
	{
		$forms = [(string) $address];
		$parts = parse_url((string) $address);
		if (empty($parts['scheme']) || empty($parts['host'])) {
			return $forms;
		}
		$path = isset($parts['path']) ? (string) $parts['path'] : '/';
		$home = rtrim(self::homePath(), '/');
		if ($home !== '' && strpos($path, $home . '/') !== 0) {
			return $forms;
		}
		$relative = ltrim((string) substr($path, strlen($home)), '/');
		$cut = strpos($relative, '/');
		$first = $cut === false ? $relative : substr($relative, 0, $cut);
		if ($first !== '' && in_array(strtolower($first), self::$languageDirectories, true)) {
			$forms[] = $parts['scheme'] . '://' . $parts['host'] . $home . '/' . ($cut === false ? '' : substr($relative, $cut + 1));
		}
		return $forms;
	}

	
	private static function anyAddress(array $forms, $link)
	{
		foreach ($forms as $form) {
			if (self::sameAddress($form, $link)) {
				return true;
			}
		}
		return false;
	}

	
	private static function sameAddress($a, $b)
	{
		if (!is_string($a) || !is_string($b) || $a === '' || $b === '') {
			return false;
		}
		return strtolower(wpc_address_identity($a)) === strtolower(wpc_address_identity($b));
	}

	
	private static function isSingularAddress($clean, array $forms)
	{
		if (!function_exists('url_to_postid') || !function_exists('get_permalink') || !function_exists('get_post_status') || !function_exists('get_post_type')) {
			return false;
		}
		$numbered = preg_match('#^(.*/)([2-9]|[1-9][0-9]{1,5})/?$#', $clean, $numberParts) === 1;
		$ids = [];
		foreach ($forms as $candidate) {
			$id = (int) url_to_postid($candidate);
			if ($id > 0) {
				$ids[$id] = true;
			}
		}
		foreach (array_keys($ids) as $id) {
			if (get_post_status($id) !== 'publish' || get_post_type($id) === 'attachment') {
				continue;
			}
			$link = get_permalink($id);
			if (self::anyAddress($forms, $link)) {
				return true;
			}
			if ($numbered && self::anyAddress(self::addressForms($numberParts[1]), $link) && (int) $numberParts[2] <= self::postPages($id)) {
				return true;
			}
		}
		return false;
	}

	
	private static function postPages($postId)
	{
		return function_exists('get_post_field') ? substr_count((string) get_post_field('post_content', $postId), '<!--nextpage-->') + 1 : 1;
	}

	
	private static function dateFront()
	{
		if (!function_exists('get_year_link')) {
			return null;
		}
		$path = self::pathUnderHome((string) get_year_link(1999));
		return $path !== null && preg_match('#^(.*?)1999$#', $path, $parts) === 1 ? $parts[1] : null;
	}

	
	private static function pathUnderHome($address)
	{
		$path = trim((string) parse_url((string) $address, PHP_URL_PATH), '/');
		$home = trim(rtrim(self::homePath(), '/'), '/');
		if ($home === '') {
			return $path;
		}
		if ($path === $home) {
			return '';
		}
		return strpos($path, $home . '/') === 0 ? substr($path, strlen($home) + 1) : null;
	}

	




	private static function dateShape(array $forms)
	{
		$front = self::dateFront();
		if ($front === null) {
			return null;
		}
		foreach ($forms as $form) {
			$path = self::pathUnderHome($form);
			if ($path !== null && preg_match('#^' . preg_quote($front, '#') . '([0-9]{4})(?:/([0-9]{1,2}))?(?:/([0-9]{1,2}))?$#', $path, $parts) === 1) {
				return [(int) $parts[1], isset($parts[2]) ? (int) $parts[2] : 0, isset($parts[3]) ? (int) $parts[3] : 0];
			}
		}
		return null;
	}

	
	private static function datePeriodValid(array $period)
	{
		$month = $period[1] > 0 ? $period[1] : 1;
		$day = $period[2] > 0 ? $period[2] : 1;
		return $period[0] >= 1970 && ($period[2] === 0 || $period[1] > 0) && checkdate($month, $day, $period[0]) && gmmktime(0, 0, 0, $month, $day, $period[0]) <= time() + 86400;
	}

	
	private static function datePeriodLink(array $period)
	{
		if ($period[2] > 0) {
			return function_exists('get_day_link') ? get_day_link($period[0], $period[1], $period[2]) : '';
		}
		if ($period[1] > 0) {
			return function_exists('get_month_link') ? get_month_link($period[0], $period[1]) : '';
		}
		return function_exists('get_year_link') ? get_year_link($period[0]) : '';
	}

	



	private static function datePeriodPosts(array $period, $count)
	{
		if (!class_exists('WP_Query')) {
			return 0;
		}
		$month = $period[1] > 0 ? $period[1] : 1;
		$first = sprintf('%04d-%02d-%02d', $period[0], $period[1] > 0 ? $period[1] : 1, $period[2] > 0 ? $period[2] : 1);
		$lastDay = $period[2] > 0 ? $period[2] : ($period[1] > 0 ? (int) gmdate('t', gmmktime(0, 0, 0, $month, 1, $period[0])) : 31);
		$last = sprintf('%04d-%02d-%02d', $period[0], $period[1] > 0 ? $period[1] : 12, $lastDay);
		$query = new WP_Query([
			'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => !$count, 'orderby' => 'none',
			'ignore_sticky_posts' => true, 'suppress_filters' => true, 'update_post_meta_cache' => false, 'update_post_term_cache' => false,
			'date_query' => [['after' => $first . ' 00:00:00', 'before' => $last . ' 23:59:59', 'inclusive' => true]],
		]);
		return $count ? (int) $query->found_posts : count((array) $query->posts);
	}

	




	private static function listingMaxPages(array $postTypes, $count, $url)
	{
		$max = 50;
		if ($count instanceof Closure) {
			$count = $count();
		}
		if ($count !== null || function_exists('wp_count_posts')) {
			$total = $count !== null ? (int) $count : 0;
			if ($count === null) {
				foreach ($postTypes as $postType) {
					$counts = wp_count_posts((string) $postType);
					$total += is_object($counts) && isset($counts->publish) ? (int) $counts->publish : 0;
				}
			}
			$perPage = max(1, (int) (function_exists('get_option') ? get_option('posts_per_page', 10) : 10));
			if (in_array('product', $postTypes, true) && function_exists('get_option') && function_exists('apply_filters')) {
				$perPage = max(1, (int) apply_filters('loop_shop_per_page', max(1, (int) get_option('woocommerce_catalog_columns', 4)) * max(1, (int) get_option('woocommerce_catalog_rows', 4))));
			}
			$max = max(1, (int) ceil($total / $perPage));
		}
		return function_exists('apply_filters') ? (int) apply_filters('wpc_site_page_max_pages', $max, (string) $url) : $max;
	}

	
	public static function languageDomainHosts()
	{
		return array_map('strval', array_keys(self::languageDomains()));
	}

	
	public static function languageDomains()
	{
		if (!function_exists('apply_filters') || !function_exists('get_option')) {
			return [];
		}
		$domains = [];
		if ((int) apply_filters('wpml_setting', 0, 'language_negotiation_type') === 2) {
			$domains = array_merge($domains, array_values((array) apply_filters('wpml_setting', [], 'language_domains')));
		}
		$polylang = get_option('polylang');
		if (function_exists('pll_languages_list') && is_array($polylang) && (int) ($polylang['force_lang'] ?? 0) === 3) {
			$domains = array_merge($domains, array_values((array) ($polylang['domains'] ?? [])));
		}
		$hosts = [];
		foreach ($domains as $domain) {
			$domain = trim((string) $domain);
			$host = strtolower((string) parse_url(strpos($domain, '//') === false ? '//' . $domain : $domain, PHP_URL_HOST));
			if ($host !== '') {
				$hosts += [(strpos($host, 'www.') === 0 ? substr($host, 4) : $host) => $host];
			}
		}
		return $hosts;
	}

	





	public static function sanitizeSameHostUrl($url, $home = null)
	{
		$url = trim((string) $url);
		if ($url === '' || !function_exists('home_url')) {
			return '';
		}
		if (strpos($url, 'http://') !== 0 && strpos($url, 'https://') !== 0) {
			$url = 'https://' . ltrim($url, '/');
		}
		if (!filter_var($url, FILTER_VALIDATE_URL)) {
			return '';
		}
		$parts = parse_url($url);
		if (empty($parts['host'])) {
			return '';
		}
		$home = $home === null ? (string) home_url() : (string) $home;
		$homeHost = strtolower((string) parse_url($home, PHP_URL_HOST));
		$urlHost  = strtolower($parts['host']);
		$stripWww = function ($h) {
			return (strpos($h, 'www.') === 0) ? substr($h, 4) : $h;
		};
		if ($homeHost === '' || ($stripWww($homeHost) !== $stripWww($urlHost) && !in_array($stripWww($urlHost), self::languageDomainHosts(), true))) {
			return '';
		}
		$homeScheme = (string) parse_url($home, PHP_URL_SCHEME);
		$scheme     = ($homeScheme === 'http') ? 'http' : 'https';
		$path       = isset($parts['path']) && $parts['path'] !== '' ? $parts['path'] : '/';
		return $scheme . '://' . $urlHost . $path;
	}

	public static function requestHostPath($url = null)
	{
		$url = preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', (string) ($url === null ? self::requestUrl() : $url));
		return explode('#', explode('?', (string) $url, 2)[0], 2)[0];
	}

	public static function requestQuery($url = null)
	{
		$url = (string) ($url === null ? self::requestUrl() : $url);
		$cut = strpos($url, '?');
		return $cut === false ? '' : explode('#', (string) substr($url, $cut + 1), 2)[0];
	}

	public static function homePath()
	{
		if (!function_exists('home_url')) {
			return '/';
		}
		$path = (string) parse_url((string) home_url('/'), PHP_URL_PATH);
		return '/' . ltrim($path === '' ? '/' : $path, '/');
	}

	public static function excludeHost($host)
	{
		$host = strtolower(trim((string) $host));
		$host = preg_replace('/:\d+$/', '', $host);
		$host = rtrim((string) $host, '.');
		return (strpos($host, 'www.') === 0) ? (string) substr($host, 4) : (string) $host;
	}

	public static function excludeMatch($pattern, $hostPath, $homePath = '/')
	{
		$pattern = trim((string) $pattern);
		if ($pattern === '' || $pattern[0] === '#') {
			return false;
		}

		$hostPath = preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', (string) $hostPath);
		$hostPath = explode('?', (string) $hostPath, 2)[0];
		$cut  = strcspn($hostPath, '/');
		$host = self::excludeHost(substr($hostPath, 0, $cut));
		$path = rawurldecode((string) substr($hostPath, $cut));
		if ($path === '') {
			$path = '/';
		}

		$sited = false;
		if (preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//([^/?\#]*)(.*)$#is', $pattern, $m)) {
			if ($host === '' || self::excludeHost($m[1]) !== $host) {
				return false;
			}
			$pattern = $m[2];
			$sited = true;
		} else {
			$first = strcspn($pattern, '/');
			$lead  = (string) substr($pattern, 0, $first);
			if ($host !== '' && strpos($lead, '.') !== false && self::excludeHost($lead) === $host) {
				$pattern = (string) substr($pattern, $first);
				$sited = true;
			}
		}
		if ($sited) {
			$pattern = preg_split('/[?#]/', $pattern, 2)[0];
		}
		$pattern = rawurldecode((string) $pattern);

		$homePath = '/' . trim(rawurldecode((string) $homePath), '/');
		$homePath = ($homePath === '/') ? '/' : $homePath . '/';
		$atHome = (rtrim(strtolower($path), '/') . '/') === strtolower($homePath);
		if ($pattern === '' || $pattern === '/') {
			return $atHome;
		}
		if ($sited && (rtrim(strtolower($pattern), '/') . '/') === strtolower($homePath)) {
			return $atHome;
		}

		if (strpos($pattern, '*') !== false || strpos($pattern, '?') !== false) {
			$regex = str_replace(['\\*\\*', '\\*', '\\?'], ['.*', '[^/]*', '.'], preg_quote($pattern, '#'));
			if (@preg_match('#' . $regex . '#i', $path) === 1) {
				return true;
			}
			return $host !== '' && stripos($pattern, $host) !== false
				&& @preg_match('#' . $regex . '#i', $host . $path) === 1;
		}

		return stripos($path, $pattern) !== false || stripos(rtrim($path, '/') . '/', $pattern) !== false;
	}

	public static function queryExcludeMatch($pattern, $hostPath, $query)
	{
		$pattern = trim((string) $pattern);
		$query = (string) $query;
		if ($query === '' || $pattern === '' || $pattern[0] === '#' || trim($pattern, '/') === '') {
			return false;
		}
		$hostPath = preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', (string) $hostPath);
		$path = (string) substr($hostPath, strcspn($hostPath, '/'));
		$path = $path === '' ? '/' : $path;
		$uri = $path . '?' . $query;
		$queryAt = strlen($path);
		for ($at = strpos($uri, $pattern); $at !== false; $at = strpos($uri, $pattern, $at + 1)) {
			if ($at + strlen($pattern) > $queryAt) {
				return true;
			}
		}
		return false;
	}

	public static function cacheExcludeMatch($pattern, $hostPath, $query = '', $homePath = '/')
	{
		return self::excludeMatch($pattern, $hostPath, $homePath) || self::queryExcludeMatch($pattern, $hostPath, $query);
	}

	public static function cacheExcludedBy($patterns, $hostPath, $query = '', $homePath = null)
	{
		if ($homePath === null) {
			$homePath = self::homePath();
		}
		if (is_string($patterns)) {
			$patterns = explode("\n", $patterns);
		}
		if (!is_array($patterns)) {
			return false;
		}
		foreach ($patterns as $pattern) {
			if (is_scalar($pattern) && self::cacheExcludeMatch((string) $pattern, $hostPath, $query, $homePath)) {
				return trim((string) $pattern);
			}
		}
		return false;
	}

	public static function requestCacheExcludedBy($patterns, $url = null)
	{
		return self::cacheExcludedBy($patterns, self::requestHostPath($url), self::requestQuery($url));
	}

	public static function excludedBy($patterns, $hostPath, $homePath = null)
	{
		if ($homePath === null) {
			$homePath = self::homePath();
		}
		if (is_string($patterns)) {
			$patterns = explode("\n", $patterns);
		}
		if (!is_array($patterns)) {
			return false;
		}
		foreach ($patterns as $pattern) {
			if (is_scalar($pattern) && self::excludeMatch((string) $pattern, $hostPath, $homePath)) {
				return trim((string) $pattern);
			}
		}
		return false;
	}
}

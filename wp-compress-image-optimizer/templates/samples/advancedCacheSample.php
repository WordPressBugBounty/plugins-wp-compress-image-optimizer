<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: templates/samples/advancedCacheSample.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */

defined('ABSPATH') || exit;
define('WP_COMPRESS_ADVANCED_CACHE', true);

#WPC_CACHE_DEVELOPER_MODE_START
 
#WPC_CACHE_DEVELOPER_MODE_END

#WPC_CACHE_LOGGED_IN_START
define('WPC_CACHE_LOGGED_IN', false);
#WPC_CACHE_LOGGED_IN_END

#WPC_CACHE_HOST_CONFIG_START
define('WPC_CACHE_HOST_CONFIG', []);
#WPC_CACHE_HOST_CONFIG_END

#WPC_CACHE_COOKIES_START
define('WPC_CACHE_COOKIES', false);
#WPC_CACHE_COOKIES_END

#WPC_EXCLUDE_COOKIES_START
define('WPC_EXCLUDE_COOKIES', false);
#WPC_EXCLUDE_COOKIES_END

#WPC_MANDATORY_COOKIES_START
define('WPC_MANDATORY_COOKIES', false);
#WPC_MANDATORY_COOKIES_END

#WPC_PERSONAL_COOKIES_START
define('WPC_PERSONAL_COOKIES', false);
#WPC_PERSONAL_COOKIES_END

#WPC_CACHE_QUERY_PARAMS_START
define('WPC_CACHE_QUERY_PARAMS', false);
#WPC_CACHE_QUERY_PARAMS_END

#WPC_IGNORE_QUERY_PARAMS_START
define('WPC_IGNORE_QUERY_PARAMS', false);
#WPC_IGNORE_QUERY_PARAMS_END

#WPC_URL_EXCLUDES_START
define('WPC_URL_EXCLUDES', false);
#WPC_URL_EXCLUDES_END

#WPC_CACHE_EXCLUDES_START
define('WPC_CACHE_EXCLUDES', false);
#WPC_CACHE_EXCLUDES_END

#WPC_HOME_PATH_START
define('WPC_HOME_PATH', false);
#WPC_HOME_PATH_END

#WPC_TIER_CACHE_START
define('WPC_TIER_CACHE', false);
#WPC_TIER_CACHE_END

$pluginExists = __DIR__ . '/plugins/wp-compress-image-optimizer/';
$pluginCachePath = __DIR__ . '/cache/wp-cio/';


if (version_compare(PHP_VERSION, '7.2', '<')
  || !file_exists($pluginExists)
  || !file_exists($pluginCachePath)) {
  define('WP_COMPRESS_CACHE_PROBLEM', true);
  return;
}

$wpc_dropin_boot = $pluginExists . 'wp-compress-boot.php';
if (!function_exists('wpc_plugin_boot_load') && is_readable($wpc_dropin_boot)) {
    try {
        include_once $wpc_dropin_boot;
    } catch (\Throwable $wpc_dropin_boot_error) {
    }
}
if (!function_exists('wpc_plugin_boot_load')
    || !wpc_plugin_boot_ready()
    || !wpc_plugin_boot_load(['traits/url_key.php', 'classes/config.class.php', 'addons/cache/advancedCache.php'])) {
    return;
}

if (class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'loginCookieName')) {
  $wpc_signed_in = wps_ic_url_key::loginCookieName() !== '';
} else {
  $wpc_signed_in = (bool) preg_grep('/^wordpress_logged_in_/', array_keys($_COOKIE));
}
if ($wpc_signed_in && !WPC_CACHE_LOGGED_IN) {
  return; 
}


if (defined('WPC_EXCLUDE_COOKIES')) {
    if (WPC_EXCLUDE_COOKIES !== false && is_array(WPC_EXCLUDE_COOKIES)) {
        foreach ($_COOKIE as $cookieName => $cookieValue) {
            foreach (WPC_EXCLUDE_COOKIES as $excludedCookie) {

                
                if (substr($excludedCookie, -1) === '_') {
                    if (stripos($cookieName, $excludedCookie) === 0) {
                        define('DONOTCACHEPAGE', true);
                        return; 
                    }
                } else {
                    
                    if (strcasecmp($cookieName, $excludedCookie) === 0) {
                        define('DONOTCACHEPAGE', true);
                        return; 
                    }
                }
            }
        }
    }
}


if (defined('WPC_MANDATORY_COOKIES')) {
    if (WPC_MANDATORY_COOKIES !== false && is_array(WPC_MANDATORY_COOKIES)) {
        foreach (WPC_MANDATORY_COOKIES as $mandatoryCookie) {
            
            if (substr($mandatoryCookie, -1) === '_') {
                $found = false;
                foreach ($_COOKIE as $cookieName => $cookieValue) {
                    if (strpos($cookieName, $mandatoryCookie) === 0 && !empty($cookieValue)) {
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $GLOBALS['wpc_cache_only'] = 'mandatory-cookie';
                    return; 
                }
            } else {
                if (empty($_COOKIE[$mandatoryCookie])) {
                    $GLOBALS['wpc_cache_only'] = 'mandatory-cookie';
                    return; 
                }
            }
        }
    }
}


if (!empty($_SERVER['REQUEST_METHOD'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' || $_SERVER['REQUEST_METHOD'] === 'HEAD') {
        return;
    }
}


if (isset($_SERVER['HTTP_CRITICALCOMBINE']) || isset($_SERVER['HTTP_DISABLEWPC']) || !empty($_GET['disableWPC'])) {
    return;
}




$check_url = ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '');
$check_query = (strpos($check_url, '?') !== false) ? explode('#', (string) substr($check_url, strpos($check_url, '?') + 1))[0] : '';
$check_url = explode('?', $check_url)[0];

$wpc_home_path = (defined('WPC_HOME_PATH') && is_string(WPC_HOME_PATH) && WPC_HOME_PATH !== '') ? WPC_HOME_PATH : '/';
$wpc_match_pattern = function ($url, $pattern) use ($wpc_home_path) {
    if (class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'excludeMatch')) {
        return wps_ic_url_key::excludeMatch($pattern, $url, $wpc_home_path);
    }
    $pattern = trim($pattern);
    if ($pattern === '' || $pattern[0] === '#') return false;
    $pattern = ltrim($pattern, '/');
    if (strpos($pattern, '*') !== false || strpos($pattern, '?') !== false) {
        $regex = preg_quote($pattern, '#');
        $regex = str_replace(['\\*\\*', '\\*', '\\?'], ['.*', '[^/]*', '.'], $regex);
        return (bool) @preg_match('#' . $regex . '#i', $url);
    }
    return stripos($url, $pattern) !== false;
};


$wpc_url_excludes_list   = defined('WPC_URL_EXCLUDES')   ? ((WPC_URL_EXCLUDES   === false) ? [] : WPC_URL_EXCLUDES)   : null;
$wpc_cache_excludes_list = defined('WPC_CACHE_EXCLUDES') ? ((WPC_CACHE_EXCLUDES === false) ? [] : WPC_CACHE_EXCLUDES) : null;

if (($wpc_url_excludes_list === null || $wpc_cache_excludes_list === null) && isset($GLOBALS['wpdb'])) {
    if ($wpc_url_excludes_list === null) {
        $raw = $GLOBALS['wpdb']->get_var("SELECT option_value FROM {$GLOBALS['wpdb']->options} WHERE option_name = 'wpc-url-excludes'");
        $u = !empty($raw) ? @maybe_unserialize($raw) : [];
        $wpc_url_excludes_list = (!empty($u['exclude-url-from-all']) && is_array($u['exclude-url-from-all'])) ? $u['exclude-url-from-all'] : [];
    }
    if ($wpc_cache_excludes_list === null) {
        $raw = $GLOBALS['wpdb']->get_var("SELECT option_value FROM {$GLOBALS['wpdb']->options} WHERE option_name = 'wpc-excludes'");
        $c = !empty($raw) ? @maybe_unserialize($raw) : [];
        $wpc_cache_excludes_list = (!empty($c['cache']) && is_array($c['cache'])) ? $c['cache'] : [];
    }
}

if (is_array($wpc_url_excludes_list)) {
    foreach ($wpc_url_excludes_list as $pattern) {
        if ($wpc_match_pattern($check_url, $pattern)) {
            return; 
        }
    }
}
if (is_array($wpc_cache_excludes_list)) {
    foreach ($wpc_cache_excludes_list as $pattern) {
        if ($wpc_match_pattern($check_url, $pattern)
            || (class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'queryExcludeMatch') && wps_ic_url_key::queryExcludeMatch($pattern, $check_url, $check_query))) {
            return; 
        }
    }
}


if (defined('DONOTCACHEPAGE') && DONOTCACHEPAGE){
	return;
}

$prefix = '';
$cache = new wps_advancedCache();







if ($cache->is_mobile()) $prefix = 'mobile';

if (!defined('WPC_DROPIN_DOOR_RETURNS')) {
  define('WPC_DROPIN_DOOR_RETURNS', true);
}
try {
if (!$cache->byPass() && $cache->cacheExists($prefix)) {
  $isCacheExpired = $cache->cacheExpired();

  
  $isCacheValid = $cache->cacheValid();

  if (!$isCacheExpired && $isCacheValid) {
    $cache->getCache($prefix);
  }
}
} catch (\Throwable $wpc_fault) {
  if (function_exists('wpc_serve_fault_note')) {
    wpc_serve_fault_note($wpc_fault);
  }
}


function wps_ic_early_buffer_callback($html) {
		global $wps_ic_cdn_instance;

		if (empty($GLOBALS['wpc_plugin_tree_incomplete']) && isset($wps_ic_cdn_instance) && method_exists($wps_ic_cdn_instance, 'saveCache')) {
			return $wps_ic_cdn_instance->saveCache($html);
		}

		return $html;
}



define('WPS_IC_CACHE_BUFFER_STARTED', true);
ob_start('wps_ic_early_buffer_callback');

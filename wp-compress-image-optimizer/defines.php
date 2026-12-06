<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: defines.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (!defined('ABSPATH')) { exit; }
include __DIR__ . '/addons/cache/wpc-shim.php';
include_once __DIR__ . '/addons/cache/wpc-fs.php';
if (is_file(__DIR__ . '/addons/cache/wpc-tls.php')) {
    require_once __DIR__ . '/addons/cache/wpc-tls.php';
}
add_filter('pre_http_request', 'wpc_upgrade_http_guard', PHP_INT_MAX, 3);
add_filter('upgrader_pre_install', 'wpc_upgrade_begin', PHP_INT_MAX, 2);
add_action('upgrader_process_complete', 'wpc_upgrade_complete', PHP_INT_MAX, 2);
include_once __DIR__ . '/addons/cache/settings-save.php';
include_once __DIR__ . '/addons/criticalCss/css-lanes.php';
define('WPS_IC_TEXTDOMAIN', 'wp-compress-image-optimizer');

if (!function_exists('wpc_dncp_checkpoint')) {
    function wpc_dncp_checkpoint($hook, $plugin = '')
    {
        if (!empty($GLOBALS['wpc_dncp_source'])) { return; }
        $previous = $GLOBALS['wpc_dncp_checkpoint'] ?? 'request start';
        if (defined('DONOTCACHEPAGE')) {
            if ($hook === 'plugin_loaded' && $plugin !== '') {
                $source = function_exists('plugin_basename') ? plugin_basename($plugin) : preg_replace('~^.*?/wp-content/(?:mu-)?plugins/~', '', str_replace('\\', '/', $plugin));
            } else {
                $source = 'between ' . $previous . ' and ' . $hook;
                if ($hook === 'after_setup_theme' && function_exists('get_stylesheet')) { $source .= ' (theme: ' . get_stylesheet() . ')'; }
            }
            $GLOBALS['wpc_dncp_source'] = substr((string) $source, 0, 240);
        }
        $GLOBALS['wpc_dncp_checkpoint'] = $hook;
    }

    function wpc_crit_ignore_dncp()
    {
        return function_exists('wpc_policy_cohort') ? wpc_policy_cohort('crit_input_ignore_dncp') === 1
            : (int) (wpc_policy_snapshot()['cohorts']['crit_input_ignore_dncp'] ?? 0) === 1;
    }

    function wpc_dncp_fields($includeOwn = false, $forced = false)
    {
        if (!$forced && !wpc_crit_ignore_dncp()) { return []; }
        if ($includeOwn && defined('DONOTCACHEPAGE') && DONOTCACHEPAGE && wpc_render_unshared_why() !== '') { return ['origin' => 'own']; }
        if (!wpc_render_dncp_foreign() || wpc_render_unshared_why() !== '') { return []; }
        if (empty($GLOBALS['wpc_dncp_source'])) { wpc_dncp_checkpoint('crit/store verdict'); }
        return ['origin' => 'foreign', 'source' => (string) ($GLOBALS['wpc_dncp_source'] ?? '')];
    }

    wpc_dncp_checkpoint('wp-compress load');
    foreach (['plugin_loaded', 'muplugins_loaded', 'plugins_loaded', 'after_setup_theme', 'init', 'wp_loaded', 'wp', 'template_redirect', 'wp_head', 'wp_footer', 'shutdown'] as $wpcDncpHook) {
        add_action($wpcDncpHook, static function ($plugin = '') use ($wpcDncpHook) {
            wpc_dncp_checkpoint($wpcDncpHook, $wpcDncpHook === 'plugin_loaded' ? (string) $plugin : '');
        }, PHP_INT_MAX, 1);
    }
    unset($wpcDncpHook);
}

if (!function_exists('wpc_crit_meta_write')) {
    






    function wpc_crit_meta_write($path, $value, $purgeHtml = true)
    {
        try {
            $refresh_html = $purgeHtml && substr((string) $path, -9) === '/lcp.json'
                && function_exists('wpc_policy_cohort') && wpc_policy_cohort('lcp_record_purge') === 1
                && class_exists('wps_ic_cache_integrations') && method_exists('wps_ic_cache_integrations', 'purgeUrlHtml')
                && (string) @file_get_contents($path) !== (string) $value;
            $wpc_mt = $path . '.tmp.' . wpc_host_call('getmypid') . '.' . substr(md5(uniqid('', true)), 0, 6);
            if (wpc_fs_put($wpc_mt, (string) $value) === false) {
                
                
                $wpc_md = dirname((string) $path);
                if (!is_dir($wpc_md)) {
                    @mkdir($wpc_md, 0777, true);
                }
                if (wpc_fs_put($wpc_mt, (string) $value) === false) {
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('meta-write-fail', basename($wpc_md), '', ['f' => basename((string) $path)]);
                    }
                    return false;
                }
            }
            if (!@rename($wpc_mt, $path)) {
                @unlink($wpc_mt);
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('meta-write-fail', basename(dirname((string) $path)), '', ['f' => basename((string) $path), 'op' => 'rename']);
                }
                return false;
            }
            if ($refresh_html) {
                wps_ic_cache_integrations::purgeUrlHtml(basename(dirname((string) $path)), '', ['context' => 'lcp-record', 'force' => true, 'warm' => false]);
            }
            if (substr((string) $path, -9) === '/lcp.json' && function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('hero_land_first') === 1 && class_exists('wps_ic_hero_land')) {
                wps_ic_hero_land::onLcpLanded(dirname((string) $path));
            }
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('wpc_error_debug_capture')) {
    



    function wpc_error_debug_capture($label, $file, $line, $message)
    {
        static $hooked = false;
        $key = $file . ':' . $line . ':' . $message;
        if (isset(wpc_error_debug_lines()[$key]) || count(wpc_error_debug_lines()) >= 50) {
            return;
        }
        wpc_error_debug_lines($key, date('Y-m-d H:i:s') . ' | ' . $label . ' | ' . basename((string) $file) . ':' . $line . ' | ' . $message);
        if (!$hooked && function_exists('register_shutdown_function')) {
            $hooked = true;
            register_shutdown_function('wpc_error_debug_flush');
        }
    }

    function wpc_error_debug_lines($key = null, $line = null)
    {
        static $buffer = [];
        if ($key === false) {
            $out = $buffer;
            $buffer = [];
            return array_values($out);
        }
        if ($key !== null) {
            $buffer[$key] = (string) $line;
        }
        return $buffer;
    }

    function wpc_error_debug_flush()
    {
        try {
            $lines = wpc_error_debug_lines(false);
            if (!$lines || !function_exists('get_option') || !function_exists('update_option') || !defined('WPS_IC_LOG')) {
                return;
            }
            $dir = rtrim((string) WPS_IC_LOG, '/');
            if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
                return;
            }
            $gate = $dir . '/error-log-gate.txt';
            clearstatcache(true, $gate);
            $at = @filemtime($gate);
            if ($at !== false && time() - $at < 60) {
                return;
            }
            @touch($gate);
            $log = get_option('wpc_error_debug_log', []);
            if (!is_array($log)) {
                $log = [];
            }
            $known = [];
            foreach ($log as $old) {
                $known[substr((string) $old, strpos((string) $old, ' | ') + 3)] = true;
            }
            $fresh = [];
            foreach ($lines as $line) {
                if (!isset($known[substr($line, strpos($line, ' | ') + 3)])) {
                    $fresh[] = $line;
                }
            }
            if (!$fresh) {
                return;
            }
            update_option('wpc_error_debug_log', array_slice(array_merge($log, $fresh), -50), false);
        } catch (\Throwable $e) {
        }
    }
}

if (!function_exists('wpc_crit_meta_files')) {
    





    function wpc_crit_meta_files()
    {
        return ['url.txt', 'uuid.txt', 'land_uuid.txt', 'pointer_checked.txt', 'pointer_fast.txt', 'dispatch_ts.txt', 'land_ts.txt',
            'stale.txt', 'tpl.txt', 'used_tpl.txt', 'lcp_url.txt', 'lcp_src.txt',
            'delay_url.txt', 'fonts_url.txt', 'used_css_url.txt', 'used_css_mobile_url.txt',
            'used_css_desktop_url.txt', 'used_css_sheets_url.txt', 'crit_combined_url.txt',
            'crit_combined_src.txt', 'font-preload.txt', 'font-below-fold.json', 'corpus.txt', 'land_corpus.txt', 'dom_ids54.txt',
            'dispatch_record.json', 'land_url_key.txt', 'latest_404.txt', 'status_ok.txt', 'delay_404.txt',
            'lcp_404.txt', 'presc_404.txt', 'inline_why.txt', 'reland_obs.txt', 'repull_force.txt', 'page_dropped.txt', 'page_mobile_dropped.txt',
            'page.html_gzip.css_lanes.json', 'page_mobile.html_gzip.css_lanes.json', 'page.html_gzip.lock', 'page_mobile.html_gzip.lock',
            'tpl_canon.txt', 'tpl_owed.txt', 'lcp_owed.txt'];
    }
}

define('WPS_IC_MAXWIDTH', 3000);
define('WPS_IC_QUEUE_EXECUTION_TIME', 360);
define('WPS_IC_LOCAL_V', 4);







define('WPC_UPLOADS_HARDEN_VERSION_OPTION', 'wpc_uploads_harden649');
define('WPC_RUM_SAMPLE_RATE_OPTION', 'wpc_rum_sample46');
define('WPC_BULK_INFLIGHT_OPTION', 'wpc_bulk_inflight199');
define('WPC_LANDED_PURGE_LOCK_OPTION', 'wpc_landed_purge_lock88');
define('WPC_LANDED_PURGE_DRAIN_HOOK', 'wpc_landed_purge_drain88');
define('WPC_LANDED_PAGES_DRAIN_HOOK', 'wpc_landed_pages_drain26');
define('WPC_POLICY_OPTION', 'wpc_policy23');
define('WPC_POLICY_LOCAL_OPTION', 'wpc_policy23_local');
define('WPC_DISPATCH_REMOVE_OPTION', 'wpc_dispatch_after_response_remove');
define('WPC_DISPATCH_EPOCH_OPTION', 'wpc_dispatch_after_response_epoch');
define('WPC_POLICY_MATERIALIZE_HOOK', 'wpc_policy23_materialize');
define('WPC_POLICY_RESYNC_HOOK', 'wpc_policy23_resync');
define('WPC_VARIANT_FORGET_HOOK', 'wpc_v2_variant_forget23');
define('WPC_FORGET_SPOOL_OPTION', 'wpc_forget_spool');
define('WPC_FORGET_SPOOL_LOCK_OPTION', 'wpc_forget_spool_lock');
define('WPC_FORGET_HOLD_OPTION', 'wpc_forget_hold');
define('WPC_TWIN_BYTES_OPTION', 'wpc_twin_bytes29');
define('WPC_SIZED_TRIGGER_DRAIN_HOOK', 'wpc_szt_drain79');
define('WPC_THUMB_REGEN_SWEEP_HOOK', 'wpc_regen_sweep12');
define('WPC_CF_VARY_IMAGES_OPTION', 'wpc_cf_vary_images_ok');


define('WPC_NEGOTIATED_PUBLIC_SETTING', 'htaccess-negotiated-public');

if (!function_exists('wpc_policy_defaults')) {
    function wpc_policy_defaults()
    {
        $s = function_exists('get_option') ? get_option(WPS_IC_SETTINGS, []) : [];
        $s = is_array($s) ? $s : [];
        $live = !empty($s['live-cdn']) && (string) $s['live-cdn'] === '1';
        $ceiling = 'avif';
        if (class_exists('WPC_Delivery_Resolver') && method_exists('WPC_Delivery_Resolver', 'mode_ceiling')) {
            $c = (string) WPC_Delivery_Resolver::mode_ceiling($s);
            if ($c === 'webp' || $c === 'avif' || $c === 'off') {
                $ceiling = $c;
            }
        }
        return [
            'serve'   => $live ? 'edge' : 'origin',
            'land'    => 'on',
            'scope'   => 'site',
            'formats' => $ceiling,
            'budget'  => 0,
            'version' => 0,
            'source'  => 'derived',
            'cohorts' => array_fill_keys(wpc_policy_plugin_default_cohorts(), 1),
        ];
    }
}

if (!function_exists('wpc_policy_stored')) {
    function wpc_policy_stored(&$inputs = null)
    {
        $o = function_exists('get_option') ? wpc_delivery_read_option($inputs, WPC_POLICY_OPTION, null) : null;
        return is_array($o) ? $o : null;
    }
}

if (!function_exists('wpc_policy_builtin_cohort_names')) {
    function wpc_policy_builtin_cohort_names()
    {
        return ['after_hero', 'atf_faces', 'bg_hero_match', 'body_js_ext', 'cache_p1', 'cache_p2',
            'click_serviced', 'crit_after_global', 'crit_input_ignore_dncp', 'crit_retire', 'css_order', 'css_release_idle', 'delay_trusted', 'embed_hold',
            'encode_on_view', 'faces_first_screen', 'fetchpriority_hero', 'first_party_typed', 'font_display_declared',
            'form_submit_hold', 'hero_fold', 'hero_lqip', 'icon_font_preload_drop', 'img_after_hero', 'img_hold_first_screen',
            'inline_data_pct', 'late_faces_below_fold', 'late_faces_handover', 'menu_early', 'menu_fix', 'menu_toggle_live',
            'phone_hero', 'plain_paths', 'plan_obey', 'plan_preload', 'plan_priority',
            'plan_swap_img', 'plan_swap_media', 'plan_swap_font', 'plan_swap_css', 'plan_swap_script', 'plan_swap_url',
            'plan_copy', 'plan_asset', 'plan_when', 'plan_attr', 'plan_head', 'plan_css', 'plan_loader', 'plan_first_frame',
            'release_needs_gesture', 'release_no_transition', 'release_on_lcp_entry',
            'rest_swap_hold', 'safe_delay', 'slice_page_sheets', 'swap_no_transition'];
    }
}

if (!function_exists('wpc_policy_builtin_cohorts_for_site')) {
    function wpc_policy_builtin_cohorts_for_site()
    {
        if (!function_exists('get_option') || !defined('WPC_POLICY_OPTION')) {
            return [];
        }
        $stored = get_option(WPC_POLICY_OPTION, null);
        if ($stored !== null && $stored !== false && $stored !== '' && $stored !== []) {
            return [];
        }
        if (defined('WPC_BUILTIN_COHORTS_KILL') && WPC_BUILTIN_COHORTS_KILL) {
            return [];
        }
        $at = get_option('wpc_connected_at', null);
        if (is_string($at) && preg_match('/^[0-9]{1,12}$/', $at)) {
            $at = (int) $at;
        }
        if (!is_int($at) || $at < 1792879800) {
            return [];
        }
        if (function_exists('apply_filters') && apply_filters('wpc_builtin_cohorts_enabled', true) === false) {
            return [];
        }
        return array_fill_keys(array_values(array_filter(wpc_policy_builtin_cohort_names(), function ($name) { return strpos($name, 'plan_') !== 0; })), 1);
    }
}

if (!function_exists('wpc_policy_plugin_default_cohorts')) {
    function wpc_policy_plugin_default_cohorts()
    {
        if (defined('WPC_BUILTIN_COHORTS_KILL') && WPC_BUILTIN_COHORTS_KILL) {
            return [];
        }
        $names = ['crit_input_ignore_dncp'];
        if (function_exists('apply_filters')) {
            $f = apply_filters('wpc_plugin_default_cohorts', $names);
            $names = is_array($f) ? array_values(array_filter($f, 'is_string')) : [];
        }
        return $names;
    }
}

if (!function_exists('wpc_policy_with_default_cohorts')) {
    function wpc_policy_with_default_cohorts($cohorts)
    {
        if (!is_array($cohorts)) {
            return $cohorts;
        }
        foreach (wpc_policy_plugin_default_cohorts() as $dn) {
            if (!array_key_exists($dn, $cohorts)) {
                $cohorts[$dn] = 1;
            }
        }
        return $cohorts;
    }
}

if (!function_exists('wpc_policy_local')) {
    function wpc_policy_local(&$inputs = null)
    {
        $o = function_exists('get_option') ? wpc_delivery_read_option($inputs, WPC_POLICY_LOCAL_OPTION, []) : [];
        return is_array($o) ? $o : [];
    }
}

if (!function_exists('wpc_policy_snapshot')) {
    function wpc_policy_snapshot($refresh = false, &$inputs = null)
    {
        static $memo = null;
        static $memo_inputs = [];
        static $memoBlog = null;
        $blog = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 0;
        if ($refresh || $memoBlog !== $blog) {
            $memo = null;
        }
        if ($memo !== null) {
            if ($inputs !== null) $inputs = array_merge($inputs, $memo_inputs);
            return $memo;
        }
        $memo_inputs = [];
        $p = wpc_policy_defaults();
        $stored = wpc_policy_stored($memo_inputs);
        if (is_array($stored)) {
            foreach (['serve', 'land', 'scope', 'formats', 'budget', 'version', 'cohorts', 'wpc_levers', 'wpc_lists', 'wpc_trial'] as $k) {
                if (array_key_exists($k, $stored)) {
                    $p[$k] = $stored[$k];
                }
            }
            $p['source'] = 'orchestrator';
        }
        if (!is_array($stored) || $stored === []) {
            $builtin = function_exists('wpc_policy_builtin_cohorts') ? wpc_policy_builtin_cohorts() : wpc_policy_builtin_cohorts_for_site();
            if ($builtin !== []) {
                $p['cohorts'] = $builtin;
                $p['source'] = 'builtin';
            }
        }
        if (isset($p['source']) && ($p['source'] === 'orchestrator' || $p['source'] === 'builtin') && isset($p['cohorts']) && is_array($p['cohorts'])) {
            $p['cohorts'] = wpc_policy_with_default_cohorts($p['cohorts']);
        }
        $local = wpc_policy_local($memo_inputs);
        if (isset($local['serve']) && $local['serve'] === 'origin') {
            $p['serve'] = 'origin';
        }
        if (isset($local['land']) && $local['land'] === 'on') {
            $p['land'] = 'on';
        }
        $f = apply_filters(WPC_POLICY_OPTION, $p);
        if ($f === null || $f === false) {
            $f = wpc_policy_defaults();
        }
        $memo = is_array($f) ? $f : $p;
        $memoBlog = $blog;
        if ($inputs !== null) $inputs = array_merge($inputs, $memo_inputs);
        return $memo;
    }
}

if (!function_exists('wpc_policy_cohort_stored')) {
    





    function wpc_policy_cohort_stored($name)
    {
        $policy = function_exists('get_option') ? get_option(defined('WPC_POLICY_OPTION') ? WPC_POLICY_OPTION : 'wpc_policy23', []) : [];
        return is_array($policy) && isset($policy['cohorts'][$name]) && (int) $policy['cohorts'][$name] === 1;
    }
}

if (!function_exists('wpc_dispatch_after_response_on')) {
    function wpc_dispatch_after_response_on()
    {
        if (function_exists('doing_filter') && doing_filter(WPC_POLICY_OPTION)) {
            return false;
        }
        if (function_exists('wpc_policy_cohort')) {
            return wpc_policy_cohort('dispatch_after_response') === 1;
        }
        if (function_exists('has_filter')
            && (has_filter(WPC_POLICY_OPTION) !== false || has_filter('wpc_plugin_default_cohorts') !== false)) {
            $cohorts = wpc_policy_snapshot()['cohorts'] ?? [];
            return is_array($cohorts) && (int) ($cohorts['dispatch_after_response'] ?? 0) === 1;
        }
        return wpc_policy_cohort_stored('dispatch_after_response');
    }
}

if (!function_exists('wpc_dispatch_after_response_background')) {
    function wpc_dispatch_after_response_background()
    {
        return !empty($GLOBALS['wpc_response_released'])
            || (function_exists('wp_doing_cron') && wp_doing_cron())
            || (function_exists('wp_doing_ajax') && wp_doing_ajax())
            || (function_exists('is_admin') && is_admin())
            || (defined('WP_CLI') && WP_CLI)
            || (PHP_SAPI === 'cli' && !isset($_SERVER['REQUEST_METHOD']));
    }
}

if (!function_exists('wpc_delivery_read_option')) {
    function wpc_delivery_read_option(&$inputs, $name, ...$fallback)
    {
        $value = get_option($name, ...$fallback);
        wpc_delivery_record_option($inputs, $name, $value);
        return $value;
    }

    function wpc_delivery_record_option(&$inputs, $name, $value, $keys = null, $network = false)
    {
        if ($inputs !== null) {
            $inputs[] = ['option' => $name, 'value' => $keys !== null && is_array($value) ? array_intersect_key($value, $keys) : $value,
                'keys' => $keys, 'network' => $network];
        }
    }

    function wpc_delivery_record_decision(&$inputs, $hook, $baseline, $value)
    {
        if ($inputs !== null) {
            $inputs[] = ['filter' => $hook, 'baseline' => $baseline, 'value' => $value];
        }
    }

    function wpc_delivery_stored_options(array $names, $network = false)
    {
        global $wpdb;
        if (!isset($wpdb->options) || !method_exists($wpdb, 'get_results') || !function_exists('maybe_unserialize')) return null;
        $names = array_values(array_unique($names));
        if (!$names) return [];
        $placeholders = implode(', ', array_fill(0, count($names), '%s'));
        if ($network) {
            if (!isset($wpdb->sitemeta) || !function_exists('get_current_network_id')) return null;
            $query = "SELECT meta_key AS option_name, meta_value AS option_value FROM {$wpdb->sitemeta} WHERE meta_key IN ($placeholders) AND site_id = %d";
            $names[] = get_current_network_id();
        } else {
            $query = "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN ($placeholders)";
        }
        $rows = $wpdb->get_results($wpdb->prepare($query, ...$names), ARRAY_A);
        if (!is_array($rows) || !empty($wpdb->last_error)) return null;
        $stored = [];
        foreach ($rows as $row) {
            $stored[$row['option_name']] = maybe_unserialize($row['option_value']);
        }
        return $stored;
    }

    function wpc_delivery_option_values_match($effective, $stored)
    {
        if (is_scalar($effective) && is_scalar($stored)) {
            return (string) $effective === (string) $stored;
        }
        return $effective === $stored;
    }

    function wpc_delivery_stored_transient($key, array $rows, $object_cache)
    {
        if ($object_cache) return wp_cache_get($key, 'transient', true);
        $timeout = $rows['_transient_timeout_' . $key] ?? null;
        if ($timeout !== null && (int) $timeout < time()) return false;
        return $rows['_transient_' . $key] ?? false;
    }

    function wpc_delivery_context_settled()
    {
        return !((defined('WP_CLI') && WP_CLI)
            || (defined('WP_INSTALLING') && WP_INSTALLING)
            || (function_exists('wp_installing') && wp_installing())
            || (defined('WP_SANDBOX_SCRAPING') && WP_SANDBOX_SCRAPING)
            || (function_exists('doing_action') && (doing_action('activate_plugin') || doing_action('activated_plugin')
                || (defined('WPC_CC_PLUGIN_FILE') && function_exists('plugin_basename')
                    && doing_action('activate_' . plugin_basename(WPC_CC_PLUGIN_FILE)))))
            || (defined('WPC_TIER_ACTIVE') && WPC_TIER_ACTIVE)
            || (isset($_GET['wpcnc'], $_GET['cdn']) && (string) $_GET['cdn'] === '0'));
    }
}

if (empty($_GET['min_debug'])) {
  define('WPS_IC_MIN', '.min'); 
} else {
  define('WPS_IC_MIN', ''); 
}

define('WPS_IC_CF', 'wps-ic-cf');
define('WPS_IC_CF_CNAME', 'wps-ic-cf-cname');
define('WPS_IC_GB', 1000000000);
define('WPC_IC_CACHE_EXPIRE', 86400); 
define('WPS_IC_ACCOUNT_STATUS_MEMORY', 60*60); 


if (!function_exists('wpc_fonts_base_url')) {
    function wpc_fonts_base_url()
    {
        $tail = 'cache/wp-cio-fonts/';
        if (!function_exists('content_url')) {
            return WP_CONTENT_URL . '/' . $tail;
        }
        $url = (string) content_url($tail);
        $scheme = (function_exists('is_ssl') && is_ssl())
            ? 'https'
            : strtolower((string) parse_url((string) (function_exists('get_option') ? get_option('home') : ''), PHP_URL_SCHEME));
        return ($scheme === 'http' || $scheme === 'https') ? (string) preg_replace('~^https?:~i', $scheme . ':', $url) : $url;
    }
}
define('WPS_IC_FONTS_DIR', WP_CONTENT_DIR . '/cache/wp-cio-fonts/');
define('WPS_IC_FONTS_URL', wpc_fonts_base_url());
define('WPS_IC_FONTS_MAP', 'wps_ic_fonts_map');


define('WPS_IC_API_USERAGENT', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/129.0.0.0 Safari/537.36');

define('WPS_IC_APIURL', 'https://legacy-eu.wpcompress.com/');
define('WPS_IC_KEYSURL', 'https://keys.wpmediacompress.com/');


define('WPS_IC_CRITICAL_API_URL', 'https://crit-push.zapwp.net/generate');
define('WPS_IC_CRITICAL_API_URL_HOME', 'https://crit-push.zapwp.net/generate');
define('WPS_IC_PAGESPEED_API_URL_HOME', 'https://pagespeed.zapwp.net/run-pagespeed');
define('WPS_IC_PAGESPEED_RESULTS_HOME', 'https://pagespeed.zapwp.net/get-results/');
define('WPS_IC_PAGESPEED_PROGRESS_HOME', 'https://pagespeed.zapwp.net/progress/');


if (!defined('WPS_IC_OPTIMIZE_API_URL')) {


    define('WPS_IC_OPTIMIZE_API_URL', 'https://pagespeed.zapwp.net/optimize');
}
if (!defined('WPS_IC_OPTIMIZE_STATUS_API_URL')) {
    define('WPS_IC_OPTIMIZE_STATUS_API_URL', 'https://pagespeed.zapwp.net/optimize-status');
}


define('WPS_IC_PAGESPEED_API_URL', 'https://pagespeed.zapwp.net/run-pagespeed');
define('WPS_IC_PAGESPEED_RESULTS', 'https://pagespeed.zapwp.net/get-results/');
define('WPS_IC_JOB_TRANSIENT', 'wps_ic_job_transient');

define('WPS_IC_CRITICAL_API_ASSETS_URL', 'https://loadbalancer-critical.zapwp.net/assets.php');
define('WPS_IC_PRELOADER_API_URL', 'https://preloader.wpcompress.com/v2/index.php');

define('WPS_IC_IN_BULK', 'wps_ic_in_bulk');
define('WPS_IC_MU_SETTINGS', 'wps_ic_mu_settings');



define('WPS_IC_TEST_FAILURES', 80);


define('WPS_IC_TESTS', 'wpc-tests');
define('WPS_IC_LITE_GPS_HISTORY', 'wps_ic_initial_gps_history');
define('WPS_IC_LITE_GPS', 'wps_ic_initial_gps');
define('WPS_IC_GUI', 'wps_ic_gui');
define('WPS_IC_SETTINGS', 'wps_ic_settings');
if (!defined('WPS_IC_CACHE')) {
	define('WPS_IC_CACHE', WP_CONTENT_DIR . '/cache/wp-cio/');
}

define('WPS_IC_CSS', WP_CONTENT_DIR . '/cache/wp-cio/css');
define('WPS_IC_CSS_URL', WP_CONTENT_URL . '/cache/wp-cio/css');


define('WPS_IC_CACHE_URL', WP_CONTENT_URL . '/cache/wp-cio/');

define('WPS_IC_PRESET', 'wps_ic_preset_setting');
define('WPS_IC_OPTIONS', 'wps_ic');
define('WPS_IC_OPTIONS_V2', 'wps_ic_options');

define('WPS_IC_BULK', 'wps_ic_bulk');

$plugin_dir = str_replace(site_url('/', 'https'), '', WP_PLUGIN_URL);
$plugin_dir = str_replace(site_url('/', 'http'), '', $plugin_dir);




if (!defined('WPS_IC_URI')) {
	define('WPS_IC_URI', plugin_dir_url(__FILE__));
}
if (!defined('WPS_IC_DIR')) {
	define('WPS_IC_DIR', realpath(plugin_dir_path(__FILE__)) . '/');
}
define('WPS_IC_ASSETS', WPS_IC_URI . 'assets');


define('WPC_API_WHITELIST', WPS_IC_DIR . 'whitelist-ip.txt');

define('WPS_IC_IMAGES', $plugin_dir . '/wp-compress-image-optimizer/assets/images');
define('WPS_IC_TEMPLATES', plugin_dir_path(__FILE__) . 'templates/');

define('WPS_IC_UPLOADS_DIR', WP_CONTENT_DIR . '/uploads');

define('WPS_IC_CRITICAL', WP_CONTENT_DIR . '/cache/critical/');
define('WPS_IC_CRITICAL_URL', WP_CONTENT_URL . '/cache/critical/');

define('WPS_IC_COMBINE', WP_CONTENT_DIR . '/cache/combine/');
define('WPS_IC_COMBINE_URL', WP_CONTENT_URL . '/cache/combine/');

$wpc_log_folder = function_exists('get_option') ? get_option('wpc_log_dir', '') : '';
if (!is_string($wpc_log_folder) || !preg_match('/^[a-f0-9]{16}$/', $wpc_log_folder)) {
  $wpc_log_folder = '';
  if (function_exists('add_option') && function_exists('random_bytes')) {
    try {
      $wpc_log_minted = bin2hex(random_bytes(8));
      if (add_option('wpc_log_dir', $wpc_log_minted, '', true)) {
        $wpc_log_folder = $wpc_log_minted;
      } else {
        $wpc_log_stored = get_option('wpc_log_dir', '');
        $wpc_log_folder = is_string($wpc_log_stored) && preg_match('/^[a-f0-9]{16}$/', $wpc_log_stored) ? $wpc_log_stored : '';
      }
    } catch (\Throwable $e) {
      $wpc_log_folder = '';
    }
  }
}
define('WPS_IC_LOG', WP_CONTENT_DIR . '/cache/logs/' . ($wpc_log_folder !== '' ? $wpc_log_folder . '/' : ''));
define('WPS_IC_LOG_URL', WP_CONTENT_URL . '/cache/logs/' . ($wpc_log_folder !== '' ? $wpc_log_folder . '/' : ''));
unset($wpc_log_folder, $wpc_log_minted, $wpc_log_stored);
define('WPC_WARMUP_LOG_SETTING', 'wps_ic_warmup_log');

if (!file_exists(WP_CONTENT_DIR . '/cache')) {
  mkdir(WP_CONTENT_DIR . '/cache');
}

if (!file_exists(rtrim(WPS_IC_CACHE, '/'))) {
  mkdir(rtrim(WPS_IC_CACHE, '/'));
}

if (!file_exists(rtrim(WPS_IC_CRITICAL, '/'))) {
  mkdir(rtrim(WPS_IC_CRITICAL, '/'));
}

if (!file_exists(rtrim(WPS_IC_LOG, '/'))) {
  @mkdir(rtrim(WPS_IC_LOG, '/'), 0755, true);
}


define('WPS_IC_STATS_BULK_FILES', 'wps_ic_stats_bulk_files');
define('WPS_IC_STATS_BULK_TOTAL_FILES', 'wps_ic_stats_bulk_total_files');
define('WPS_IC_STATS_BULK_SAVINGS', 'wps_ic_stats_bulk_savings');
define('WPS_IC_STATS_BULK_AVG', 'wps_ic_stats_bulk_avg');
define('WPS_IC_STATS_FILES', 'wps_ic_files_processed');
define('WPS_IC_STATS_BYTES', 'wps_ic_bytes_saved');
define('WPS_IC_STATS_AVG_REDUCTION', 'wps_ic_avg_reduction');


















if (!function_exists('wpc_opcache_refresh')) {
    function wpc_opcache_refresh($ctx = '') {
        if (function_exists('apply_filters') && apply_filters('wpc_opcache_full_reset', false, $ctx)) {
            $wpc_or = function_exists('opcache_reset') ? (int) (bool) @opcache_reset() : 0;
            if (function_exists('wpc_purge_record')) {
                wpc_purge_record('opcache', 'reset_full', 'pool', 1, (bool) $wpc_or, (string) $ctx);
            }
            return $wpc_or;
        }
        if (!function_exists('opcache_invalidate') || !defined('WPS_IC_DIR')) {
            return 0;
        }
        $invalidated_count = 0;
        $invalidate_cap = function_exists('apply_filters')
            ? (int) apply_filters('wpc_opcache_invalidate_cap', 1200) : 1200;
        try {
            $file_iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(WPS_IC_DIR, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            foreach ($file_iterator as $file_info) {
                if ($invalidated_count >= $invalidate_cap) {
                    break;
                }
                $file_path = (string) $file_info;
                if (substr($file_path, -4) !== '.php') {
                    continue;
                }
                @opcache_invalidate($file_path, true);
                $invalidated_count++;
            }
        } catch (\Throwable $e) {
        }
        
        
        if (defined('WP_CONTENT_DIR') && @is_file(WP_CONTENT_DIR . '/advanced-cache.php')) {
            @opcache_invalidate(WP_CONTENT_DIR . '/advanced-cache.php', true);
            $invalidated_count++;
        }
        
        
        
        if (function_exists('wpc_v2_fast404_file')) {
            $fast404_file = (string) wpc_v2_fast404_file();
            if ($fast404_file !== '' && @is_file($fast404_file)) {
                @opcache_invalidate($fast404_file, true);
                $invalidated_count++;
            }
        }
        return $invalidated_count;
    }
}






if (!function_exists('wpc_diag_sleep')) {
    function wpc_diag_sleep($seconds, $ctx = '') {
        $seconds = (float) $seconds;
        if ($seconds <= 0) {
            return 0.0;
        }
        if (function_exists('wpc_under_pressure') && wpc_under_pressure()) {
            return 0.0;
        }
        if (function_exists('wpc_safe_mode') && wpc_safe_mode()) {
            return 0.0;
        }
        $per_call_cap = function_exists('apply_filters')
            ? (float) apply_filters('wpc_diag_sleep_cap_s', 3.0, $ctx) : 3.0;
        $request_budget = function_exists('apply_filters')
            ? (float) apply_filters('wpc_diag_sleep_budget_s', 4.0, $ctx) : 4.0;
        if ($per_call_cap <= 0 || $request_budget <= 0) {
            return 0.0;
        }
        $used_seconds = isset($GLOBALS['wpc_diagnostic_sleep_seconds_used']) ? (float) $GLOBALS['wpc_diagnostic_sleep_seconds_used'] : 0.0;
        $remaining_seconds = $request_budget - $used_seconds;
        if ($remaining_seconds <= 0) {
            return 0.0;
        }
        $sleep_seconds = min($seconds, $per_call_cap, $remaining_seconds);
        if ($sleep_seconds <= 0) {
            return 0.0;
        }
        $GLOBALS['wpc_diagnostic_sleep_seconds_used'] = $used_seconds + $sleep_seconds;
        usleep((int) round($sleep_seconds * 1000000));
        return $sleep_seconds;
    }
}
if (!function_exists('wpc_litespeed_purge_url')) {
    function wpc_litespeed_purge_url($url)
    {
        $purge = null;
        if (class_exists('LiteSpeed\\Purge')) {
            if (is_callable(['LiteSpeed\\Purge', 'cls'])) {
                $purge = \LiteSpeed\Purge::cls();
            } elseif (is_callable(['LiteSpeed\\Purge', 'get_instance'])) {
                $purge = \LiteSpeed\Purge::get_instance();
            }
        }
        if (is_object($purge) && method_exists($purge, 'purge_url')) {
            $purge->purge_url($url, false, true);
            return;
        }
        do_action('litespeed_purge_url', $url);
    }
}











if (!function_exists('wpc_object_cache_flush')) {
    function wpc_object_cache_flush($ctx = '') {
        if (!function_exists('wp_cache_flush')) { return false; }
        if (function_exists('apply_filters') && !apply_filters('wpc_object_cache_flush_on', true, $ctx)) {
            return false;
        }
        $cron_lock = function_exists('get_transient') ? get_transient('doing_cron') : false;
        $flushed = (bool) @wp_cache_flush();
        if ($cron_lock !== false && function_exists('set_transient')) {
            set_transient('doing_cron', $cron_lock);
        }
        if (function_exists('wpc_purge_record')) {
            wpc_purge_record('object-cache', 'flush', 'site', 1, $flushed, (string) $ctx);
        }
        return $flushed;
    }
}
function wpc_service_request_allowed($url, array $frames)
{
    $options = get_option(WPS_IC_OPTIONS);
    if (!empty($options['api_key'])) {
        return true;
    }
    $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
    foreach ([home_url(), site_url()] as $local) {
        if ($host !== '' && $host === strtolower((string) parse_url($local, PHP_URL_HOST))) {
            return true;
        }
    }
    $own = rtrim(str_replace('\\', '/', __DIR__), '/') . '/';
    $entry = -1;
    foreach ($frames as $i => $frame) {
        $function = isset($frame['function']) ? $frame['function'] : '';
        if (in_array($function, ['wp_remote_get', 'wp_remote_post', 'wp_remote_head', 'wp_remote_request', 'wp_safe_remote_get', 'wp_safe_remote_post', 'wp_safe_remote_head', 'wp_safe_remote_request', 'download_url'], true)
            || ((isset($frame['class']) ? $frame['class'] : '') === 'WP_Http' && in_array($function, ['request', 'get', 'post', 'head'], true))) {
            $entry = $i;
            break;
        }
    }
    if ($entry >= 0) {
        $frames = array_slice($frames, $entry);
        $core = [];
        foreach ([ABSPATH . WPINC, ABSPATH . 'wp-admin'] as $dir) {
            foreach (array_unique([$dir, (string) realpath($dir)]) as $path) {
                if ($path !== '') {
                    $core[] = rtrim(str_replace('\\', '/', $path), '/') . '/';
                }
            }
        }
        $caller = '';
        foreach ($frames as $frame) {
            $file = isset($frame['file']) ? str_replace('\\', '/', $frame['file']) : '';
            $inCore = false;
            foreach ($core as $dir) {
                if (strpos($file, $dir) === 0) {
                    $inCore = true;
                    break;
                }
            }
            if ($file !== '' && !$inCore) {
                $caller = $file;
                break;
            }
        }
        if ($caller === '' || strpos($caller, $own) !== 0 || strpos($caller, $own . 'tests/') === 0) {
            return true;
        }
    }
    $owned = false;
    $viaNewSite = false;
    $viaAutoconnect = false;
    foreach ($frames as $frame) {
        $class = isset($frame['class']) ? $frame['class'] : '';
        $function = isset($frame['function']) ? $frame['function'] : '';
        if ($class === 'wps_ic_mu' && $function === 'new_mu_site') {
            $viaNewSite = true;
        }
        if ($class === 'wps_ic_mu' && $function === 'mu_autoconnect_site') {
            $viaAutoconnect = true;
        }
        if ($host === 'keys.wpmediacompress.com' && $class === 'wps_ic_connect'
            && in_array($function, ['connectLite', 'connectWithKey'], true)) {
            return true;
        }
        if (in_array($host, ['keys.wpmediacompress.com', 'app.wpcompress.com'], true) && $class === 'wps_ic_mu'
            && in_array($function, ['mu_connect', 'mu_connect_sites', 'mu_connect_single_site'], true)
            && current_user_can('manage_wpc_settings')
            && wp_verify_nonce(isset($_POST['wps_ic_nonce']) ? $_POST['wps_ic_nonce'] : '', 'wps_ic_nonce_action')) {
            return true;
        }
        $file = isset($frame['file']) ? str_replace('\\', '/', $frame['file']) : '';
        if ($file !== '' && strpos($file, $own) === 0 && strpos($file, $own . 'tests/') !== 0) {
            $owned = true;
        }
    }
    if ($host === 'keys.wpmediacompress.com' && $viaNewSite && $viaAutoconnect && doing_action('wp_initialize_site') && function_exists('get_blog_option')) {
        $muSettings = get_blog_option(1, WPS_IC_MU_SETTINGS);
        if (is_array($muSettings) && !empty($muSettings['autoconnect']) && $muSettings['autoconnect'] == '1' && !empty($muSettings['token'])) {
            return true;
        }
    }
    return !$owned;
}

function wpc_service_http_consent($response, $args, $url)
{
    $options = get_option(WPS_IC_OPTIONS);
    if (!empty($options['api_key'])) {
        return $response;
    }
    if (!wpc_service_request_allowed($url, debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS))) {
        return new WP_Error('wpc_not_connected', __('Connect WP Compress before using external services.', 'wp-compress-image-optimizer'));
    }
    return $response;
}

function wpc_service_http_args($args, $url, array $frames = [])
{
    $options = get_option(WPS_IC_OPTIONS);
    if (!empty($options['api_key'])) {
        return $args;
    }
    if (!$frames) {
        $frames = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
    }
    if (!wpc_service_request_allowed('', $frames)) {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
        foreach ([home_url(), site_url()] as $local) {
            if ($host !== '' && $host === strtolower((string) parse_url($local, PHP_URL_HOST))) {
                $args['redirection'] = 0;
            }
        }
    }
    return $args;
}

add_filter('pre_http_request', 'wpc_service_http_consent', PHP_INT_MAX, 3);
add_filter('http_request_args', 'wpc_service_http_args', PHP_INT_MAX, 2);

if (!function_exists('wpc_service_sslverify')) {
    function wpc_service_sslverify($url = '')
    {
        $policy = wpc_policy_stored();
        $verify = ($policy['cohorts']['tls_verify'] ?? null) !== 0;
        return function_exists('apply_filters') ? (bool) apply_filters('wpc_service_sslverify', $verify, (string) $url) : $verify;
    }
}
if (!function_exists('wpc_tls_service_host')) {
    
    function wpc_tls_service_host($host)
    {
        $host = strtolower((string) $host);
        foreach (['wpcompress.com', 'wpmediacompress.com', 'zapwp.net'] as $domain) {
            if ($host === $domain || substr($host, -(strlen($domain) + 1)) === '.' . $domain) {
                return true;
            }
        }
        return false;
    }
}
if (!function_exists('wpc_tls_verify_watch')) {
    





    function wpc_tls_verify_watch($response, $context = '', $class = '', $args = [], $url = '')
    {
        if (!is_wp_error($response) || !is_array($args) || empty($args['sslverify'])) {
            return;
        }
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
        if (!wpc_tls_service_host($host)) {
            return;
        }
        $message = (string) $response->get_error_message();
        $number = preg_match('/cURL error (\d+)/i', $message, $found) ? $found[1] : '';
        if ($number !== '' ? !in_array($number, ['35', '51', '58', '60', '77'], true) : stripos($message, 'ssl') === false) {
            return;
        }
        $gate = 'wpc_tls_fail_' . md5($host);
        if (get_transient($gate)) {
            return;
        }
        set_transient($gate, 1, HOUR_IN_SECONDS);
        $code = $number !== '' ? $number : 'ssl';
        update_option('wpc_tls_verify_fail', ['host' => $host, 'code' => $code, 'at' => time()], false);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('tls-verify-fail', '', '', ['host' => $host, 'code' => $code]);
        }
    }
    if (function_exists('add_action')) {
        add_action('http_api_debug', 'wpc_tls_verify_watch', 10, 5);
    }
}
if (!function_exists('wpc_lock_name')) {
    function wpc_lock_name($logical) {
        global $wpdb;
        $prefix = (isset($wpdb) && is_object($wpdb)) ? $wpdb->prefix : '';
        $db     = defined('DB_NAME') ? DB_NAME : '';
        return 'wl' . substr(md5($db . '|' . $prefix . '|' . (string) $logical), 0, 20);
    }
}
if (!function_exists('wpc_worker_lock')) {
    function wpc_worker_lock($logical, $budget_ms = null) {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) { return false; }
        if ($budget_ms === null) {
            $budget_ms = function_exists('apply_filters') ? (int) apply_filters('wpc_worker_lock_budget_ms', 500) : 500;
        }
        $name = wpc_lock_name($logical);
        $t0 = microtime(true);
        $deadline = $t0 + max(0, (int) $budget_ms) / 1000;
        for (;;) {
            $got = $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 0)", $name));
            if ($got === '1' || $got === 1) {
                if (function_exists('wpc_prof_mark')) { wpc_prof_mark('lock:' . $logical, $t0); }
                return true;
            }
            if (microtime(true) >= $deadline) {
                
                if (function_exists('wpc_prof_mark')) { wpc_prof_mark('LOCKFAIL:' . $logical, $t0); }
                return false;
            }
            usleep(30000); 
        }
    }
}
if (!function_exists('wpc_worker_unlock')) {
    function wpc_worker_unlock($logical) {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) { return; }
        $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", wpc_lock_name($logical)));
    }
}

if (!function_exists('wpc_icon_faces_after_hero_on')) {
    function wpc_icon_faces_after_hero_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_icon_faces_after_hero') !== 1;
    }
}

if (!function_exists('wpc_icon_scoped_hold_on')) {
    function wpc_icon_scoped_hold_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_icon_scoped_hold') !== 1;
    }
}

if (!function_exists('wpc_icon_kit_after_hero_on')) {
    function wpc_icon_kit_after_hero_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('icon_kit_after_hero') === 1;
    }
}

if (!function_exists('wpc_css_is_icon_font')) {
    





    function wpc_css_is_icon_font($family)
    {
        $f = strtolower(trim((string) $family, " \t\"'"));
        if ($f === '') { return false; }
        return (bool) preg_match(
            '/icon|awesome|fa[- 0-9]|material|dashicon|glyphicon|icomoon|ionicon|line.?awesome|themify|elegant|feather|simple\.?line|etmodules|et-?modules|divi/i',
            $f
        );
    }
}

if (!function_exists('wpc_font_preload_icon_family')) {
    





    function wpc_font_preload_icon_family($family)
    {
        $name = strtolower(trim((string) $family, " \t\r\n\"'"));
        if ($name === '') { return false; }
        if (in_array($name, ['star', 'woocommerce', 'astra'], true)) { return true; }
        return wpc_css_is_icon_font(preg_replace('/(?<=[a-z])fa(?=[- 0-9])/', 'f_a', $name))
            && (bool) preg_match('/(?:^|[^a-z])(?:fa|icons?|awesome|fontawesome|dashicons|glyphicons|icomoon|ionicons|themify|feather|etmodules|et-modules|lineawesome|line awesome|divi|symbols)(?:[^a-z]|$)|icons(?:[^a-z]|$)/', $name);
    }
}

if (!function_exists('wpc_font_remote_range_auto_key')) {
    






    function wpc_font_remote_range_auto_key($fontEntry)
    {
        if (!is_array($fontEntry) || empty($fontEntry['weight_auto']) || empty($fontEntry['family'])) { return ''; }
        $span = trim(preg_replace('/\s+/', ' ', preg_replace('/[^0-9 ]/', ' ', (string) ($fontEntry['weight'] ?? ''))));
        if (!preg_match('/^(\d{2,4}) (\d{2,4})$/', $span, $spanMatch) || (int) $spanMatch[1] >= (int) $spanMatch[2]) { return ''; }
        $family = strtolower(trim(str_replace(["'", '"', '\\', "\r", "\n", '<', '>'], '', (string) $fontEntry['family'])));
        if ($family === '') { return ''; }
        $style = (strtolower((string) ($fontEntry['style'] ?? 'normal')) === 'italic') ? 'italic' : 'normal';
        return $family . '|auto=' . $spanMatch[1] . ' ' . $spanMatch[2] . '|' . $style;
    }
}

if (!function_exists('wpc_ua_is_mobile')) {
    
    
    
    
    
    
    function wpc_ua_is_mobile()
    {
        if (!empty($_GET['simulate_mobile'])) {
            return true;
        }
        return isset($_SERVER['HTTP_USER_AGENT']) && wpc_ua_mobile_match((string) $_SERVER['HTTP_USER_AGENT']);
    }
}









function wpc_kick_dead_mark($key)
{
    $key = (string) $key;
    if ($key === '' || !function_exists('get_option')) {
        return;
    }
    $dead = get_option('wpc_kick_dead');
    $dead = is_array($dead) ? $dead : [];
    $dead[md5($key)] = time();
    if (count($dead) > 64) {
        asort($dead);
        $dead = array_slice($dead, -64, null, true);
    }
    update_option('wpc_kick_dead', $dead, true);
}


function wpc_kick_is_dead($key)
{
    $key = (string) $key;
    if ($key === '' || !function_exists('get_option')) {
        return false;
    }
    $dead = get_option('wpc_kick_dead');
    if (!is_array($dead) || empty($dead[md5($key)])) {
        return false;
    }
    
    return (time() - (int) $dead[md5($key)]) < 21600;
}


function wpc_kick_dead_until($key)
{
    if (!wpc_kick_is_dead($key)) {
        return 0;
    }
    $dead = get_option('wpc_kick_dead');
    return (int) $dead[md5((string) $key)] + 21600;
}








function wpc_kick_dead_clear($scope, $reason = '')
{
    if (!function_exists('get_option')) {
        return 0;
    }
    $dead = get_option('wpc_kick_dead');
    if (!is_array($dead) || $dead === []) {
        return 0;
    }
    $scope = (string) $scope === 'all' ? 'all' : ltrim((string) $scope, '/');
    if ($scope === 'all') {
        $cleared = count($dead);
        delete_option('wpc_kick_dead');
    } else {
        if (!isset($dead[md5($scope)])) {
            return 0;
        }
        unset($dead[md5($scope)]);
        $cleared = 1;
        update_option('wpc_kick_dead', $dead, true);
    }
    if (function_exists('wpc_cache_first_log')) {
        wpc_cache_first_log('kick-dead-cleared', $scope === 'all' ? '' : $scope, '', ['scope' => $scope, 'n' => $cleared, 'reason' => (string) $reason]);
    }
    return $cleared;
}








if (!defined('WPC_WARM_BATCH_MAX')) {
    define('WPC_WARM_BATCH_MAX', 6);
}
if (!defined('WPC_WARM_RUN_MAX_HOURS')) {
    define('WPC_WARM_RUN_MAX_HOURS', 24);
}
























if (!defined('WPC_INPUT_STALE_HOLD_MAX')) {
    define('WPC_INPUT_STALE_HOLD_MAX', 3600);
}
if (!defined('WPC_GEN_SERVED_HOLD_PREFIX')) {
    define('WPC_GEN_SERVED_HOLD_PREFIX', 'wpc_gen_hold61_');
}
if (!defined('WPC_KICK_PRESSURE_BACKOFF_PREFIX')) {
    define('WPC_KICK_PRESSURE_BACKOFF_PREFIX', 'wpc_kick_pressure360_');
}
if (!defined('WPC_USED_CSS_BACKFILL_ONCE_PREFIX')) {
    define('WPC_USED_CSS_BACKFILL_ONCE_PREFIX', 'wpc_ucbf188_');
}

function wpc_gen_service_hold_enabled()
{
    return !defined('WPC_GEN_SERVICE_HOLD') || WPC_GEN_SERVICE_HOLD;
}


function wpc_gen_hold_scope($errorType, $holdScope = '')
{
    if (in_array((string) $holdScope, ['request', 'url', 'domain', 'key', 'version'], true)) {
        return (string) $holdScope;
    }
    $byScope = [
        'request' => ['bad_request', 'push_optimized_html', 'server_busy', 'degraded', 'epoch_superseded', 'epoch_raise_throttled'],
        'domain'  => ['blocked_domain', 'domain_circuit', 'domain_capped', 'fetch_blocked', 'crit_limited', 'crit_wall_limited',
                      'not_consuming', 'interior_allowance'],
        'key'     => ['apikey_blocked', 'apikey_saturated', 'rate_limited', 'refusal_storm'],
        'version' => ['bad_version'],
    ];
    foreach ($byScope as $scope => $types) {
        if (in_array((string) $errorType, $types, true)) {
            return $scope;
        }
    }
    return 'url';
}





function wpc_gen_hold_passable($errorType, array $answer)
{
    if (!empty($answer['needs_corpus'])) {
        return true;
    }
    return !isset($answer['hold_scope']) && in_array((string) $errorType, ['blocked_url', 'blocked_domain', 'domain_circuit'], true);
}







function wpc_install_roots(&$parents = null)
{
    static $memo = [];
    $uploads = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : (function_exists('wp_upload_dir') ? wp_upload_dir(null, false) : []);
    $raw = [
        defined('ABSPATH') ? (string) ABSPATH : '',
        defined('WP_CONTENT_DIR') ? (string) WP_CONTENT_DIR : '',
        defined('WP_PLUGIN_DIR') ? (string) WP_PLUGIN_DIR : '',
        defined('WPMU_PLUGIN_DIR') ? (string) WPMU_PLUGIN_DIR : '',
        function_exists('get_theme_root') ? (string) get_theme_root() : '',
        (is_array($uploads) && !empty($uploads['basedir']) && is_string($uploads['basedir'])) ? $uploads['basedir'] : '',
    ];
    $signature = implode('|', $raw);
    if (isset($memo[$signature])) {
        $parents = $memo[$signature][1];
        return $memo[$signature][0];
    }
    $real = [];
    $missing = false;
    foreach ($raw as $index => $path) {
        $resolved = $path !== '' ? @realpath($path) : false;
        $missing = $missing || ($path !== '' && $resolved === false && $index !== 3);
        $real[$index] = (is_string($resolved) && $resolved !== '' && dirname($resolved) !== $resolved) ? $resolved : '';
    }
    $found = [array_values(array_unique(array_filter($real))), array_values(array_unique(array_filter(array_slice($real, 1, 4))))];
    if (!$missing) {
        $memo[$signature] = $found;
    }
    $parents = $found[1];
    return $found[0];
}







function wpc_install_file_real($file)
{
    $real = (is_string($file) && $file !== '' && strpos($file, "\0") === false) ? @realpath($file) : false;
    if (!is_string($real) || $real === '') {
        return '';
    }
    $parents = [];
    foreach (wpc_install_roots($parents) as $root) {
        if (strpos($real, rtrim($root, '/\\') . DIRECTORY_SEPARATOR) === 0) {
            return $real;
        }
    }
    $at = $file;
    for ($depth = 0; $depth < 24; $depth++) {
        $up = dirname($at);
        if ($up === $at || $up === '.') {
            break;
        }
        if (@is_link($at) && @is_dir($at)) {
            $holder = @realpath($up);
            $target = @realpath($at);
            if (is_string($holder) && in_array($holder, $parents, true) && is_string($target) && $target !== ''
                && strpos($real, rtrim($target, '/\\') . DIRECTORY_SEPARATOR) === 0) {
                return $real;
            }
        }
        $at = $up;
    }
    return '';
}










function wpc_hmwp_prefixes()
{
    $found = [];
    $tools = 'HMWP_Classes_Tools';
    if (!class_exists($tools) || !is_callable([$tools, 'getOption']) || !is_callable([$tools, 'getDefault'])) {
        return $found;
    }
    try {
        $raw = function ($key) use ($tools) { return WPC_Callbacks::callWithValue([$tools, 'getOption'], $key); };
        $opt = function ($key) use ($raw) { $v = $raw($key); return is_scalar($v) ? trim((string) $v, '/') : ''; };
        $def = function ($key) use ($tools) { $v = WPC_Callbacks::callWithValue([$tools, 'getDefault'], $key); return is_scalar($v) ? trim((string) $v, '/') : ''; };
        if ($opt('hmwp_mode') === 'default') {
            return $found;
        }
        $pairs = [];
        $add = function ($renamed, $real) use (&$pairs) {
            $renamed = trim((string) $renamed, '/');
            $real = trim((string) $real, '/');
            if ($renamed === '' || $real === '' || strcasecmp($renamed, $real) === 0
                || strpos($renamed, '..') !== false || strpos($real, '..') !== false) {
                return;
            }
            $pairs[strtolower($renamed)] = [$renamed, $real];
        };
        $pluginsOpt = $opt('hmwp_plugin_url');
        $pluginsDef = $def('hmwp_plugin_url');
        $themesOpt = $opt('hmwp_themes_url');
        $themesDef = $def('hmwp_wp-content_url') . '/' . $def('hmwp_themes_url');
        $themeStyleOpt = $opt('hmwp_themes_style');
        $themeStyleDef = $def('hmwp_themes_style');
        foreach ([['hmwp_hide_plugins', 'hmwp_plugins', $pluginsOpt, $pluginsDef, '', ''], ['hmwp_hide_themes', 'hmwp_themes', $themesOpt, $themesDef, $themeStyleOpt, $themeStyleDef]] as $set) {
            $names = $raw($set[1]);
            if (!$raw($set[0]) || !is_array($names) || empty($names['from']) || empty($names['to'])
                || !is_array($names['from']) || !is_array($names['to'])) {
                continue;
            }
            foreach ($names['to'] as $index => $hash) {
                $from = isset($names['from'][$index]) && is_string($names['from'][$index]) ? trim(str_replace('+', ' ', $names['from'][$index]), '/') : '';
                if (!is_string($hash) || trim($hash, '/') === '' || $from === '' || $from === '.') {
                    continue;
                }
                $renamedDir = $set[2] . '/' . trim($hash, '/');
                $realDir = $set[3] . '/' . $from;
                if ($set[4] !== '' && $set[5] !== '' && $set[4] !== $set[5]) {
                    $add($renamedDir . '/' . $set[4], $realDir . '/' . $set[5]);
                }
                $add($renamedDir, $realDir);
            }
        }
        $add($pluginsOpt, $pluginsDef);
        $add($themesOpt, $themesDef);
        if (!defined('UPLOADS')) {
            $add($opt('hmwp_upload_url'), $def('hmwp_wp-content_url') . '/' . $def('hmwp_upload_url'));
        }
        $add($opt('hmwp_wp-content_url'), $def('hmwp_wp-content_url'));
        $add($opt('hmwp_wp-includes_url'), $def('hmwp_wp-includes_url'));
    } catch (\Throwable $e) {
        return $found;
    }
    $pairs = array_values($pairs);
    usort($pairs, function ($a, $b) { return strlen($b[0]) - strlen($a[0]); });
    return $pairs;
}








function wpc_hmwp_real_path($path, $siteUrl, array $prefixes)
{
    $path = (string) $path;
    if ($path === '' || strpos($path, "\0") !== false || strpos($path, '..') !== false || $prefixes === []) {
        return $path;
    }
    $lead = ltrim($path, '/');
    $head = '';
    $home = trim((string) parse_url((string) $siteUrl, PHP_URL_PATH), '/');
    if ($home !== '' && stripos($lead, $home . '/') === 0) {
        $head = substr($lead, 0, strlen($home) + 1);
        $lead = substr($lead, strlen($home) + 1);
    }
    foreach ($prefixes as $pair) {
        $len = strlen($pair[0]);
        if (strncasecmp($lead, $pair[0], $len) === 0 && (strlen($lead) === $len || $lead[$len] === '/')) {
            return $head . $pair[1] . substr($lead, $len);
        }
    }
    return $path;
}











function wpc_uploads_rel($urlOrPath)
{
    $raw = (string) preg_replace('/[?#].*$/', '', (string) $urlOrPath);
    $base = wpc_uploads_base_path();
    if ($raw === '' || $base === null) {
        return '';
    }
    
    
    
    
    
    if (preg_match('~^[a-z][a-z0-9+.-]*://~i', $raw)) {
        $paths = [(string) parse_url($raw, PHP_URL_PATH)];
    } elseif (strpos($raw, '//') === 0) {
        $paths = [$raw, (string) parse_url($raw, PHP_URL_PATH)];
    } else {
        $paths = [$raw];
    }
    foreach ($paths as $path) {
        $rel = wpc_uploads_rel_of_path($path, $base);
        if ($rel !== '') {
            return $rel;
        }
    }
    return '';
}

if (!function_exists('wpc_path_has_dot_segment')) {
    function wpc_path_has_dot_segment($path)
    {
        foreach (preg_split('~[/\\\\]+~', (string) $path) as $segment) {
            if ($segment === '..' || $segment === '.') {
                return true;
            }
        }
        return false;
    }
}






function wpc_uploads_rel_of_path($path, $base)
{
    $path = (string) $path;
    if ($path === '' || strpos($path, "\0") !== false || strpos($path, '\\') !== false || wpc_path_has_dot_segment($path)) {
        return '';
    }
    $path = '/' . ltrim((string) preg_replace('~/{2,}~', '/', $path), '/');
    $rel = wpc_uploads_strip_base($path, $base);
    if ($rel === '' && function_exists('site_url')) {
        $real = '/' . ltrim(wpc_hmwp_real_path($path, site_url(), wpc_hmwp_prefixes()), '/');
        if ($real !== $path) {
            $rel = wpc_uploads_strip_base($real, $base);
        }
    }
    return $rel;
}






function wpc_uploads_public_paths($rel)
{
    $rel = ltrim((string) $rel, '/');
    $base = wpc_uploads_base_path();
    if ($rel === '' || $base === null) {
        return [];
    }
    $known = $base . '/' . $rel;
    $paths = [$known];
    $pairs = wpc_hmwp_prefixes();
    if ($pairs === [] || !function_exists('site_url')) {
        return $paths;
    }
    $home = trim((string) parse_url((string) site_url(), PHP_URL_PATH), '/');
    $lead = ltrim($known, '/');
    $head = '';
    if ($home !== '' && stripos($lead, $home . '/') === 0) {
        $head = substr($lead, 0, strlen($home) + 1);
        $lead = substr($lead, strlen($home) + 1);
    }
    usort($pairs, function ($a, $b) { return strlen($b[1]) - strlen($a[1]); });
    foreach ($pairs as $pair) {
        $len = strlen($pair[1]);
        if (strncasecmp($lead, $pair[1], $len) === 0 && isset($lead[$len]) && $lead[$len] === '/') {
            $paths[] = '/' . $head . $pair[0] . substr($lead, $len);
            break;
        }
    }
    return $paths;
}







function wpc_uploads_base_path()
{
    if (!function_exists('wp_get_upload_dir')) {
        return null;
    }
    $up = wp_get_upload_dir();
    if (!is_array($up) || empty($up['baseurl'])) {
        return null;
    }
    $base = trim((string) parse_url((string) $up['baseurl'], PHP_URL_PATH), '/');
    return $base === '' ? '' : '/' . $base;
}


function wpc_uploads_strip_base($path, $base)
{
    $len = strlen($base);
    if (strncmp($path, $base . '/', $len + 1) !== 0) {
        return '';
    }
    return ltrim(substr($path, $len + 1), '/');
}


include_once __DIR__ . '/addons/cache/wpc-trace.php';



function wpc_home_page_url()
{
    if (!function_exists('home_url')) {
        return '';
    }
    $front = ((string) get_option('show_on_front') === 'page') ? (int) get_option('page_on_front') : 0;
    $url = ($front > 0 && function_exists('get_permalink')) ? get_permalink($front) : '';
    return (is_string($url) && $url !== '') ? $url : (string) home_url();
}


function wpc_home_page_key()
{
    $url = wpc_home_page_url();
    if ($url === '' || !class_exists('wps_ic_url_key')) {
        return '';
    }
    static $keys = [];
    if (!isset($keys[$url])) {
        $keys[$url] = ltrim((string) (new wps_ic_url_key())->setup($url), '/');
    }
    return $keys[$url];
}


function wpc_gen_service_is_home_key($urlKey)
{
    $urlKey = ltrim((string) $urlKey, '/');
    $home = $urlKey === '' ? '' : wpc_home_page_key();
    return $home !== '' && $home === $urlKey;
}






function wpc_gen_hold_learn($urlKey, $errorType, $retryAfter, array $answer = [])
{
    $errorType = substr((string) $errorType, 0, 32);
    $urlKey = ltrim((string) $urlKey, '/');
    if ($errorType === '' || !function_exists('update_option')) {
        return '';
    }
    $scope = wpc_gen_hold_scope($errorType, isset($answer['hold_scope']) ? $answer['hold_scope'] : '');
    if (($scope === 'domain' || $scope === 'key') && !wpc_gen_service_hold_enabled()) {
        $scope = 'url';
    }
    if ($scope === 'request' || ($scope === 'url' && $urlKey === '')) {
        return $scope;
    }
    $retryAfter = (int) $retryAfter;
    if ($retryAfter <= 0 && isset($answer['retry_after_s'])) {
        $retryAfter = (int) $answer['retry_after_s'];
    }
    $wait = ($retryAfter <= 0 && $errorType === 'unrenderable_url') ? 30 * 86400 : min(172800, max(60, $retryAfter > 0 ? $retryAfter : 300));
    $until = time() + $wait;
    $home = $urlKey !== '' && wpc_gen_service_is_home_key($urlKey);
    $pass = wpc_gen_hold_passable($errorType, $answer);
    if ($scope === 'version') {
        if (!defined('WPC_PLUGIN_VERSION')) {
            return $scope;
        }
        update_option('wpc_gen_version_hold', ['version' => (string) WPC_PLUGIN_VERSION, 'type' => $errorType, 't' => time()], false);
        $until = 0;
    } elseif ($scope === 'url') {
        set_transient('wpc_gen_url_hold_' . md5($urlKey), ['until' => $until, 'type' => $errorType, 'pass' => $pass ? 1 : 0,
            'human' => wpc_gen_hold_human_passable($errorType) ? 1 : 0], $wait);
    } else {
        $holds = get_option('wpc_gen_site_holds', []);
        $holds = is_array($holds) ? $holds : [];
        $slot = ($home ? 'home' : 'interior') . ($pass ? '-corpus' : '');
        if (isset($holds[$slot]['until']) && (int) $holds[$slot]['until'] > $until) {
            $until = (int) $holds[$slot]['until'];
        } else {
            $holds[$slot] = ['until' => $until, 'type' => $errorType, 'scope' => $scope, 'home' => $home ? 1 : 0, 'pass' => $pass ? 1 : 0];
            update_option('wpc_gen_site_holds', $holds, false);
        }
    }
    if (function_exists('wpc_cache_first_log')) {
        wpc_cache_first_log('gen-hold-set', $urlKey, '', ['scope' => $scope, 'type' => $errorType, 'ra' => $retryAfter,
            'until' => $until, 'home' => $home ? 1 : 0, 'corpus' => $pass ? 1 : 0]);
    }
    return $scope;
}








function wpc_gen_hold_human_passable($errorType)
{
    return (string) $errorType === 'demand_deferred';
}





function wpc_gen_human_evidence($urlKey)
{
    $urlKey = ltrim((string) $urlKey, '/');
    return $urlKey !== '' && !empty($GLOBALS['wpc_gen_human_evidence'][$urlKey]);
}







function wpc_gen_holds_for($urlKey = null, $humanEvidence = null, $sheetset = null)
{
    $holds = [];
    if (!function_exists('get_option')) {
        return $holds;
    }
    $now = time();
    $version = get_option('wpc_gen_version_hold');
    if (is_array($version) && defined('WPC_PLUGIN_VERSION') && (string) ($version['version'] ?? '') === (string) WPC_PLUGIN_VERSION) {
        $holds[] = ['scope' => 'version', 'type' => (string) ($version['type'] ?? ''), 'until' => PHP_INT_MAX, 'pass' => false];
    }
    $home = $urlKey !== null && wpc_gen_service_is_home_key($urlKey);
    if (wpc_gen_service_hold_enabled()) {
        $site = get_option('wpc_gen_site_holds', []);
        foreach (is_array($site) ? $site : [] as $hold) {
            if (!is_array($hold) || (int) ($hold['until'] ?? 0) <= $now || ($home && empty($hold['home']))) {
                continue;
            }
            $holds[] = ['scope' => (string) ($hold['scope'] ?? 'domain'), 'type' => (string) ($hold['type'] ?? ''),
                'until' => (int) $hold['until'], 'pass' => !empty($hold['pass'])];
        }
    }
    $urlKey = ltrim((string) $urlKey, '/');
    if ($urlKey !== '' && function_exists('get_transient')) {
        $hold = get_transient('wpc_gen_url_hold_' . md5($urlKey));
        if (is_array($hold) && (int) ($hold['until'] ?? 0) > $now
            && !(!empty($hold['human']) && ($humanEvidence ?? wpc_gen_human_evidence($urlKey)))
            && !((string) ($hold['type'] ?? '') === 'input_stale' && wpc_input_stale_lifted($urlKey, $sheetset))) {
            $holds[] = ['scope' => 'url', 'type' => (string) ($hold['type'] ?? ''), 'until' => (int) $hold['until'], 'pass' => !empty($hold['pass']),
                'human' => !empty($hold['human'])];
        }
    }
    return $holds;
}





function wpc_gen_service_hold_until($urlKey = null, $withPassable = false, $humanEvidence = null)
{
    $until = 0;
    foreach (wpc_gen_holds_for($urlKey, $humanEvidence) as $hold) {
        if ($withPassable || !$hold['pass']) {
            $until = max($until, (int) $hold['until']);
        }
    }
    return $until;
}

function wpc_gen_service_hold_active($urlKey = null)
{
    return wpc_gen_service_hold_until($urlKey) > 0;
}


function wpc_gen_hold_on_body($urlKey, array $args)
{
    foreach (wpc_gen_holds_for($urlKey, null, wpc_input_stale_sheetset(isset($args['html']) ? (string) $args['html'] : '')) as $hold) {
        if (!$hold['pass'] || empty($args['html']) || empty($args['css'])) {
            return $hold;
        }
    }
    return null;
}


function wpc_gen_service_hold_note($urlKey, $via, $hold = null)
{
    $sample = 'wpc_gen_held_' . md5((string) $urlKey);
    if (!function_exists('wpc_cache_first_log') || (function_exists('get_transient') && get_transient($sample))) {
        return;
    }
    if (function_exists('set_transient')) {
        set_transient($sample, 1, 120);
    }
    if (!is_array($hold)) {
        foreach (wpc_gen_holds_for($urlKey) as $candidate) {
            if (!$candidate['pass'] && (!is_array($hold) || $candidate['until'] > $hold['until'])) {
                $hold = $candidate;
            }
        }
    }
    wpc_cache_first_log('gen-service-hold', (string) $urlKey, '', ['via' => substr((string) $via, 0, 32),
        'scope' => is_array($hold) ? $hold['scope'] : '', 'type' => is_array($hold) ? $hold['type'] : '',
        'until' => is_array($hold) ? min((int) $hold['until'], 2147483647) : 0]);
}


function wpc_gen_hold_forget_url($urlKey)
{
    $urlKey = ltrim((string) $urlKey, '/');
    if ($urlKey !== '' && function_exists('delete_transient')) {
        delete_transient('wpc_gen_url_hold_' . md5($urlKey));
    }
}


function wpc_input_stale_echo_on()
{
    return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('input_stale_echo') === 1
        && apply_filters('wpc_input_stale_echo', true) !== false;
}


function wpc_input_stale_hold_max()
{
    $max = (int) WPC_INPUT_STALE_HOLD_MAX;
    if (function_exists('wpc_policy_get')) {
        $levers = wpc_policy_get('wpc_levers', null);
        $lever = is_array($levers) && isset($levers['levers']['input_stale_hold_max']) ? $levers['levers']['input_stale_hold_max'] : null;
        if (is_numeric($lever) && !is_bool($lever)) {
            $max = max($max, (int) $lever);
        }
    }
    return max(60, min(86400, (int) apply_filters('wpc_input_stale_hold_max', $max)));
}


function wpc_input_stale_cause_valid($cause)
{
    return is_string($cause) && preg_match('/^ic1:[0-9a-f]{40}$/', $cause) ? $cause : '';
}


function wpc_input_stale_sheetset($html)
{
    $html = (string) $html;
    if ($html === '' || !wpc_input_stale_echo_on()) {
        return '';
    }
    $home = function_exists('home_url') ? strtolower((string) parse_url((string) home_url(), PHP_URL_HOST)) : '';
    $home = strpos($home, 'www.') === 0 ? substr($home, 4) : $home;
    $set = [];
    if (preg_match_all('/<link\b[^>]*>/i', $html, $tags)) {
        foreach ($tags[0] as $tag) {
            if (!preg_match('/\brel\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $rel) || stripos(($rel[1] ?? "") . ($rel[2] ?? "") . ($rel[3] ?? ""), 'stylesheet') === false) {
                continue;
            }
            if (!preg_match('/\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $href)) {
                continue;
            }
            $url = trim(html_entity_decode(($href[1] ?? "") . ($href[2] ?? "") . ($href[3] ?? "")));
            $url = preg_split('/[?#]/', $url, 2)[0];
            if ($url === '') {
                continue;
            }
            $host = strtolower((string) parse_url(strpos($url, '//') === 0 ? 'https:' . $url : $url, PHP_URL_HOST));
            $host = strpos($host, 'www.') === 0 ? substr($host, 4) : $host;
            if ($host === '' || $host === $home) {
                $set[$url] = 1;
            }
        }
    }
    $set = array_keys($set);
    sort($set, SORT_STRING);
    return sha1(implode("\n", $set));
}


function wpc_input_stale_records()
{
    $records = function_exists('get_option') ? get_option('wpc_gen_stale_causes', []) : [];
    return is_array($records) ? $records : [];
}


function wpc_input_stale_keep($urlKey, $cause, $sheetset)
{
    $urlKey = ltrim((string) $urlKey, '/');
    $cause = wpc_input_stale_cause_valid($cause);
    if ($urlKey === '' || $cause === '' || (string) $sheetset === '' || !function_exists('update_option')) {
        return;
    }
    $now = time();
    $records = [];
    foreach (wpc_input_stale_records() as $id => $record) {
        if (is_array($record) && $now - (int) ($record['at'] ?? 0) < 2 * 86400) {
            $records[$id] = $record;
        }
    }
    $id = md5($urlKey);
    unset($records[$id]);
    $records[$id] = ['cause' => $cause, 'sheetset' => (string) $sheetset, 'at' => $now];
    update_option('wpc_gen_stale_causes', array_slice($records, -500, null, true), false);
    $hold = get_transient('wpc_gen_url_hold_' . $id);
    $until = $now + wpc_input_stale_hold_max();
    if (!is_array($hold) || ((string) ($hold['type'] ?? '') === 'input_stale' && (int) ($hold['until'] ?? 0) < $until)) {
        set_transient('wpc_gen_url_hold_' . $id, ['until' => $until, 'type' => 'input_stale', 'pass' => 0, 'human' => 0], $until - $now);
    }
}


function wpc_input_stale_forget($urlKey)
{
    $id = md5(ltrim((string) $urlKey, '/'));
    $records = wpc_input_stale_records();
    if (isset($records[$id]) && function_exists('update_option')) {
        unset($records[$id]);
        update_option('wpc_gen_stale_causes', $records, false);
    }
}


function wpc_input_stale_record($urlKey)
{
    if (!wpc_input_stale_echo_on()) {
        return null;
    }
    $records = wpc_input_stale_records();
    $record = $records[md5(ltrim((string) $urlKey, '/'))] ?? null;
    return is_array($record) && wpc_input_stale_cause_valid($record['cause'] ?? '') !== '' ? $record : null;
}


function wpc_input_stale_cause_for($urlKey)
{
    $record = wpc_input_stale_record($urlKey);
    return $record === null ? '' : (string) $record['cause'];
}






function wpc_input_stale_lifted($urlKey, $sheetset = null)
{
    $record = wpc_input_stale_record($urlKey);
    if ($record === null) {
        return false;
    }
    if (time() - (int) ($record['at'] ?? 0) >= wpc_input_stale_hold_max()) {
        return true;
    }
    if ($sheetset === null || $sheetset === '') {
        static $seen = [];
        $key = ltrim((string) $urlKey, '/');
        $file = function_exists('wpc_saved_page_file') && defined('WPS_IC_CRITICAL') && $key !== '' && strpos($key, '..') === false ? wpc_saved_page_file($key, false) : '';
        if ($file === '') {
            return false;
        }
        clearstatcache(true, $file);
        $stamp = $key . '|' . (int) @filemtime($file) . '|' . (int) @filesize($file);
        if (!isset($seen[$stamp])) {
            $seen = [$stamp => function_exists('wpc_saved_page_read') ? wpc_input_stale_sheetset(wpc_saved_page_read($key, false)) : ''];
        }
        $sheetset = $seen[$stamp];
    }
    return $sheetset !== '' && $sheetset !== (string) ($record['sheetset'] ?? '');
}


function wpc_input_stale_echo_state()
{
    $cap = wpc_input_stale_hold_max();
    $held = 0;
    $newest = null;
    foreach (wpc_input_stale_records() as $record) {
        if (!is_array($record) || wpc_input_stale_cause_valid($record['cause'] ?? '') === '') {
            continue;
        }
        if (time() - (int) $record['at'] < $cap) {
            $held++;
        }
        if ($newest === null || (int) $record['at'] >= (int) $newest['at']) {
            $newest = ['cause' => (string) $record['cause'], 'at' => (int) $record['at']];
        }
    }
    return ['cohort' => function_exists('wpc_policy_cohort') ? (int) wpc_policy_cohort('input_stale_echo') : 0, 'on' => wpc_input_stale_echo_on(),
        'cap' => $cap, 'held' => $held, 'newest' => $newest];
}










function wpc_gen_hold_forget_deferred($scope, array $keys, $reason = '')
{
    if (!function_exists('get_transient') || !function_exists('delete_transient')) {
        return 0;
    }
    $names = [];
    foreach ($keys as $key) {
        $key = ltrim((string) $key, '/');
        if ($key !== '') {
            $names[] = 'wpc_gen_url_hold_' . md5($key);
        }
    }
    global $wpdb;
    if ((string) $scope === 'all' && isset($wpdb) && is_object($wpdb) && method_exists($wpdb, 'get_col') && isset($wpdb->options)) {
        foreach ((array) $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_wpc_gen_url_hold_') . '%')) as $optionName) {
            $names[] = substr((string) $optionName, strlen('_transient_'));
        }
    }
    $gone = 0;
    foreach (array_unique($names) as $name) {
        $hold = get_transient($name);
        if (is_array($hold) && wpc_gen_hold_human_passable($hold['type'] ?? '') && delete_transient($name)) {
            $gone++;
        }
    }
    if ($gone > 0 && function_exists('wpc_cache_first_log')) {
        wpc_cache_first_log('gen-hold-forgotten', (string) $scope === 'all' ? '' : (string) $scope, '', ['n' => $gone, 'type' => 'demand_deferred',
            'reason' => substr((string) $reason, 0, 32)]);
    }
    return $gone;
}





function wpc_counter_rows_sweep()
{
    global $wpdb;
    if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'query') || !method_exists($wpdb, 'get_var') || !isset($wpdb->options)) {
        return 0;
    }
    $likes = [];
    foreach (['wpc_v24_', 'wpc_site_v46_', 'wpc_site_h46_', 'wpc_site_np46_', 'wpc_cpk_'] as $prefix) {
        $likes[] = $wpdb->esc_like('_transient_' . $prefix) . '%';
        $likes[] = $wpdb->esc_like('_transient_timeout_' . $prefix) . '%';
    }
    $where = implode(' OR ', array_fill(0, count($likes), 'option_name LIKE %s'));
    if ($wpdb->get_var($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE {$where} LIMIT 1", ...$likes)) === null) {
        return 0;
    }
    return (int) $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE {$where} LIMIT 500", ...$likes));
}


function wpc_expired_rows_prefixes()
{
    return ['wps_ic_heartbeat_', 'wpc_v2_announced_', 'wpc_gen_url_hold_', 'wpc_v2_phase_a_done_', 'wpc_v2_pending_', 'wpc_v2_warming_',
        'wpc_v2_avif_prediction_', 'wpc_v2_last_envelope_', 'wpc_v2_path2id_'];
}


function wpc_expired_rows_sweep()
{
    global $wpdb;
    if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'query') || !method_exists($wpdb, 'get_col') || !isset($wpdb->options)) {
        return 0;
    }
    $likes = [];
    foreach (wpc_expired_rows_prefixes() as $prefix) {
        $likes[] = $wpdb->esc_like('_transient_timeout_' . $prefix) . '%';
    }
    $where = implode(' OR ', array_fill(0, count($likes), 'option_name LIKE %s'));
    $names = (array) $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE ({$where}) AND CAST(option_value AS UNSIGNED) < %d LIMIT 200", ...array_merge($likes, [time()])));
    $rows = [];
    foreach ($names as $name) {
        $name = (string) $name;
        if (strpos($name, '_transient_timeout_') === 0) {
            $rows[] = $name;
            $rows[] = '_transient_' . substr($name, strlen('_transient_timeout_'));
        }
    }
    if ($rows === []) {
        return 0;
    }
    return (int) $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name IN (" . implode(',', array_fill(0, count($rows), '%s')) . ')', ...$rows));
}

function wpc_flight_rows_sweep()
{
    global $wpdb;
    if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'query') || !method_exists($wpdb, 'get_col') || !isset($wpdb->options)) {
        return 0;
    }
    $before = time() - 86400;
    $names = (array) $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d LIMIT 200", $wpdb->esc_like('wpc_gen_sf_') . '%', $before));
    $full = count($names) >= 200;
    $names = array_values(array_diff(array_map('strval', $names), ['wpc_gen_sf_global']));
    if ($names === []) {
        return 0;
    }
    $args = $names;
    $args[] = $before;
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name IN (" . implode(',', array_fill(0, count($names), '%s')) . ') AND CAST(option_value AS UNSIGNED) < %d', ...$args));
    if (function_exists('wp_cache_delete')) {
        foreach ($names as $name) {
            wp_cache_delete($name, 'options');
        }
    }
    return $full ? 200 : count($names);
}


function wpc_counter_files_prune()
{
    $gate = function_exists('wpc_counter_file') ? wpc_counter_file('otick') : '';
    if ($gate === '') {
        return 0;
    }
    $dir = dirname($gate);
    $deny = $dir . '/.htaccess';
    if (@is_dir($dir) && !@is_file($deny) && function_exists('wpc_fs_put')) {
        wpc_fs_put($deny, "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    $now = time();
    $gone = 0;
    foreach ((array) @glob($dir . '/c24_*.txt', GLOB_NOSORT) as $file) {
        if ($gone >= 2000) { break; }
        if ((int) @filemtime($file) < $now - DAY_IN_SECONDS && @unlink($file)) { $gone++; }
    }
    $keep = [gmdate('Ymd', $now), gmdate('Ymd', $now - DAY_IN_SECONDS)];
    foreach ((array) @glob($dir . '/site46_*.txt', GLOB_NOSORT) as $file) {
        if (!in_array(substr(basename($file, '.txt'), 7, 8), $keep, true) && @unlink($file)) { $gone++; }
    }
    return $gone;
}





function wpc_options_tick()
{
    $file = function_exists('wpc_counter_file') ? wpc_counter_file('otick') : '';
    if ($file === '' || !defined('WPC_PLUGIN_VERSION')) {
        return false;
    }
    $version = (string) WPC_PLUGIN_VERSION;
    $now = time();
    $read = explode(' ', trim((string) @file_get_contents($file, false, null, 0, 64)));
    $due = function ($read) use ($version, $now) {
        return wpc_options_tick_state_due($read, $version, $now);
    };
    if (!$due($read)) {
        return false;
    }
    if (!@is_dir(dirname($file))) {
        @mkdir(dirname($file), 0777, true);
    }
    $fh = @fopen($file, 'cb+');
    if (!$fh) {
        return false;
    }
    $claimed = false;
    if (@flock($fh, LOCK_EX | LOCK_NB)) {
        $read = explode(' ', trim((string) @stream_get_contents($fh, 64)));
        if ($due($read)) {
            $claimed = true;
            @ftruncate($fh, 0);
            @rewind($fh);
            @fwrite($fh, $version . ' more ' . $now);
        }
        @flock($fh, LOCK_UN);
    }
    @fclose($fh);
    if (!$claimed) {
        return false;
    }
    $legacy = ($read[0] ?? '') !== $version || ($read[1] ?? '') === 'more' ? wpc_counter_rows_sweep() : 0;
    wpc_expired_rows_sweep();
    $flights = wpc_flight_rows_sweep();
    wpc_counter_files_prune();
    wpc_fs_put($file, $version . ($legacy >= 500 || $flights >= 200 ? ' more ' : ' done ') . time());
    return true;
}

function wpc_options_tick_state_due($read, $version, $now)
{
    $age = $now - (int) ($read[2] ?? 0);
    return ($read[0] ?? '') !== $version || $age >= 600 || (($read[1] ?? '') === 'more' && $age >= 30);
}

function wpc_options_tick_shutdown()
{
    if (!function_exists('wpc_dispatch_after_response_background') || !defined('WPC_PLUGIN_VERSION')) {
        return;
    }
    $file = function_exists('wpc_counter_file') ? wpc_counter_file('otick') : '';
    if ($file === '' || !wpc_options_tick_state_due(explode(' ', trim((string) @file_get_contents($file, false, null, 0, 64))), (string) WPC_PLUGIN_VERSION, time())) {
        return;
    }
    if (!wpc_dispatch_after_response_background() && !(function_exists('wpc_finish_request') && wpc_finish_request())) {
        return;
    }
    wpc_host_call('ignore_user_abort', true);
    wpc_options_tick();
}
if (function_exists('add_action')) {
    add_action('shutdown', 'wpc_options_tick_shutdown', 99);
}





function wpc_gen_holds_upgrade()
{
    if (!function_exists('delete_option')) {
        return 0;
    }
    $names = ['wpc_gen_service_wait_until', 'wpc_gen_service_wait_home_until'];
    $previous = (string) get_option('wpc_core_version', '');
    if ($previous !== '') {
        $names[] = 'wpc_gen_unretryable_' . $previous;
    }
    global $wpdb;
    if (isset($wpdb) && is_object($wpdb) && method_exists($wpdb, 'get_col') && isset($wpdb->options)) {
        $names = array_merge($names, (array) $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('wpc_gen_unretryable_') . '%')));
    }
    $version = get_option('wpc_gen_version_hold');
    if (is_array($version) && (!defined('WPC_PLUGIN_VERSION') || (string) ($version['version'] ?? '') !== (string) WPC_PLUGIN_VERSION)) {
        $names[] = 'wpc_gen_version_hold';
    }
    $gone = 0;
    foreach (array_unique($names) as $name) {
        if (get_option($name) !== false && delete_option($name)) {
            $gone++;
        }
    }
    if ($gone > 0 && function_exists('wpc_cache_first_log')) {
        wpc_cache_first_log('gen-holds-upgrade', '', '', ['n' => $gone, 'from' => substr($previous, 0, 16)]);
    }
    return $gone;
}












function wpc_render_slot_acquire($probe = false)
{
    if (!function_exists('wpc_worker_lock')) {
        return true; 
    }
    $cores = function_exists('wpc_box_cores') ? max(1, (int) wpc_box_cores()) : 4;
    $n = (int) (function_exists('apply_filters') ? apply_filters('wpc_render_slots', min(4, $cores)) : min(4, $cores));
    if ($n <= 0) {
        return true;
    }
    for ($i = 1; $i <= $n; $i++) {
        if (wpc_worker_lock('rslot' . $i, 0)) {
            if ($probe) {
                wpc_worker_unlock('rslot' . $i);
                return true;
            }
            $GLOBALS['wpc_render_slot_index'] = $i;
            
            if (function_exists('register_shutdown_function')) {
                register_shutdown_function(function () use ($i) {
                    if (function_exists('wpc_worker_unlock')) {
                        wpc_worker_unlock('rslot' . $i);
                    }
                });
            }
            return true;
        }
    }
    return false;
}










function wpc_is_low_value_page()
{
    if (function_exists('is_attachment') && is_attachment()) {
        return true;
    }
    if (function_exists('is_search') && is_search()) {
        return true;
    }
    if (function_exists('is_feed') && is_feed()) {
        return true;
    }
    if (function_exists('is_trackback') && is_trackback()) {
        return true;
    }
    if (function_exists('is_robots') && is_robots()) {
        return true;
    }
    if (function_exists('is_favicon') && is_favicon()) {
        return true;
    }
    
    
    
    
    
    
    
    
    if (function_exists('is_404') && function_exists('did_action')
        && did_action('template_redirect') && is_404()
        && (!function_exists('apply_filters') || apply_filters('wpc_low_value_404', true))) {
        return true;
    }
    return (bool) (function_exists('apply_filters') ? apply_filters('wpc_low_value_page', false) : false);
}









function wpc_prof_mark($label, $start)
{
    if (!isset($GLOBALS['wpc_profiler_pass_totals'])) {
        $GLOBALS['wpc_profiler_pass_totals'] = [];
    }
    $ms = (microtime(true) - (float) $start) * 1000;
    if (!isset($GLOBALS['wpc_profiler_pass_totals'][$label])) {
        $GLOBALS['wpc_profiler_pass_totals'][$label] = ['ms' => 0.0, 'n' => 0];
    }
    $GLOBALS['wpc_profiler_pass_totals'][$label]['ms'] += $ms;
    $GLOBALS['wpc_profiler_pass_totals'][$label]['n']++;
    return $ms;
}


function wpc_prof_dump($min_ms = 25)
{
    
    
    if (isset($GLOBALS['wpc_profiler_checkpoint_start'], $GLOBALS['wpc_profiler_checkpoint_label'])) {
        wpc_prof_mark($GLOBALS['wpc_profiler_checkpoint_label'], $GLOBALS['wpc_profiler_checkpoint_start']);
        unset($GLOBALS['wpc_profiler_checkpoint_start'], $GLOBALS['wpc_profiler_checkpoint_label']);
    }
    if (empty($GLOBALS['wpc_profiler_pass_totals']) || !is_array($GLOBALS['wpc_profiler_pass_totals'])) {
        return '';
    }
    $rows = $GLOBALS['wpc_profiler_pass_totals'];
    uasort($rows, function ($a, $b) {
        return ($b['ms'] == $a['ms']) ? 0 : (($b['ms'] < $a['ms']) ? -1 : 1);
    });
    $out = [];
    foreach ($rows as $k => $v) {
        if ($v['ms'] < $min_ms) {
            continue;
        }
        $out[] = $k . ':' . (int) $v['ms'] . '/' . (int) $v['n'];
        if (count($out) >= 12) {
            break;
        }
    }
    return implode(' ', $out);
}








class Wpc_Profiler_Span
{
    private $label;
    private $t0;
    public function __construct($label)
    {
        $this->label = $label;
        $this->t0    = microtime(true);
    }
    public function __destruct()
    {
        if (function_exists('wpc_prof_mark')) {
            wpc_prof_mark($this->label, $this->t0);
        }
    }
}










function wpc_suppress_self_cron()
{
    if (!wpc_warm_request()) {
        return false; 
    }
    if (!function_exists('remove_action') || !function_exists('apply_filters')) {
        return false;
    }
    if (!apply_filters('wpc_suppress_self_cron_enabled', true)) {
        return false;
    }
    remove_action('init', 'wp_cron');
    
    add_filter('pre_transient_doing_cron', function ($v) {
        return ($v === false || $v === null) ? microtime(true) : $v;
    }, 9999);
    return true;
}


if (function_exists('add_action')) {
    add_action('plugins_loaded', 'wpc_suppress_self_cron', 0);
}


function wpc_prof_cp($label)
{
    $now = microtime(true);
    if (isset($GLOBALS['wpc_profiler_checkpoint_start'])) {
        wpc_prof_mark($GLOBALS['wpc_profiler_checkpoint_label'], $GLOBALS['wpc_profiler_checkpoint_start']);
    }
    $GLOBALS['wpc_profiler_checkpoint_start']      = $now;
    $GLOBALS['wpc_profiler_checkpoint_label'] = 'rx:' . $label;
}










function wpc_bound_socket_timeout()
{
    if (!function_exists('ini_get') || !function_exists('ini_set')) {
        return;
    }
    $cur = (int) @ini_get('default_socket_timeout');
    $max = (int) apply_filters('wpc_socket_timeout_ceiling', 5);
    if ($cur <= $max || $max <= 0) {
        return;
    }
    @ini_set('default_socket_timeout', (string) $max);
    
    
    
    
    if (function_exists('stream_context_set_default')) {
        @stream_context_set_default([
            'http'  => ['timeout' => $max, 'follow_location' => 0, 'max_redirects' => 0,
                        'ignore_errors' => true],
            'https' => ['timeout' => $max, 'follow_location' => 0, 'max_redirects' => 0,
                        'ignore_errors' => true],
        ]);
    }
    if (function_exists('register_shutdown_function')) {
        register_shutdown_function(function () use ($cur) {
            @ini_set('default_socket_timeout', (string) $cur);
        });
    }
}






wpc_bound_socket_timeout();
if (function_exists('add_action')) {
    add_action('plugins_loaded', 'wpc_bound_socket_timeout', 0);
}

if (!function_exists('wpc_atf_glyphs_read')) {
    

















    function wpc_atf_glyphs_read($critDir, $device = null)
    {
        $dir = rtrim((string) $critDir, '/') . '/';
        foreach (['delay.json', 'lcp.json'] as $wpc_fn) {
            if (!@is_readable($dir . $wpc_fn)) {
                continue;
            }
            $j = json_decode((string) @file_get_contents($dir . $wpc_fn), true);
            if (!is_array($j)) {
                continue;
            }
            if ($device !== null) {
                $wpc_device = (string) $device;
                if (isset($j[$wpc_device]['atf_glyphs']) && is_array($j[$wpc_device]['atf_glyphs']) && !empty($j[$wpc_device]['atf_glyphs'])) {
                    return $j[$wpc_device]['atf_glyphs'];
                }
                if (isset($j['atf_glyphs']) && is_array($j['atf_glyphs']) && !empty($j['atf_glyphs'])) {
                    return $j['atf_glyphs'];
                }
                continue;
            }
            if (isset($j['atf_glyphs']) && is_array($j['atf_glyphs']) && !empty($j['atf_glyphs'])) {
                return $j['atf_glyphs'];
            }
            foreach ($j as $wpc_v) {
                if (is_array($wpc_v) && isset($wpc_v['atf_glyphs']) && is_array($wpc_v['atf_glyphs'])
                    && !empty($wpc_v['atf_glyphs'])) {
                    return $wpc_v['atf_glyphs'];
                }
            }
        }
        return [];
    }
}


if (!function_exists('wpc_atf_faces_contract_holds')) {
    





    function wpc_atf_faces_contract_holds()
    {
        if (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('atf_faces') !== 1) {
            return false;
        }
        if (!class_exists('wps_rewriteLogic') || !method_exists('wps_rewriteLogic', 'wpc_combined_crit_on')
            || wps_rewriteLogic::wpc_combined_crit_on()) {
            return false;
        }

        return (bool) apply_filters('wpc_atf_faces_contract', true);
    }
}

if (!function_exists('wpc_atf_faces_apply_capability')) {
    
    function wpc_atf_faces_apply_capability(&$args)
    {
        if (!is_array($args) || !wpc_atf_faces_contract_holds()) {
            return false;
        }
        if (!isset($args['capabilities']) || !is_array($args['capabilities'])) {
            $args['capabilities'] = [];
        }
        $args['capabilities']['atf_faces'] = 1;

        return true;
    }
}

if (!function_exists('wpc_link_header_without_font_preloads')) {
    





    function wpc_link_header_without_font_preloads($value, $drop = null)
    {
        $value = (string) $value;
        if (stripos($value, 'preload') === false || stripos($value, 'font') === false) {
            return $value;
        }
        $kept = [];
        $dropped = 0;
        foreach (preg_split('/,(?=\s*<)/', $value) as $entry) {
            if (preg_match('/;\s*rel\s*=\s*"?[^;,"]*\bpreload\b/i', $entry) && preg_match('/;\s*as\s*=\s*"?font\b/i', $entry)
                && ($drop === null || (preg_match('/^\s*<([^>]*)>/', $entry, $address) && WPC_Callbacks::callWithValue($drop, $address[1])))) {
                $dropped++;
                continue;
            }
            $kept[] = trim($entry);
        }

        return ($drop !== null && $dropped === 0) ? $value : implode(', ', $kept);
    }
}

if (!function_exists('wpc_response_header_lines')) {
    
    function wpc_response_header_lines()
    {
        return (function_exists('headers_list') && !headers_sent()) ? headers_list() : [];
    }
}

if (!function_exists('wpc_strip_font_preload_link_headers')) {
    





    function wpc_strip_font_preload_link_headers($lines = null, $drop = null)
    {
        return wpc_edit_link_headers(function ($value) use ($drop) {
            return wpc_link_header_without_font_preloads($value, $drop);
        }, $lines);
    }
}

if (!function_exists('wpc_edit_link_headers')) {
    function wpc_edit_link_headers($edit, $lines = null)
    {
        if ($lines === null) {
            $lines = wpc_response_header_lines();
        }
        $values = [];
        foreach ((array) $lines as $line) {
            if (stripos((string) $line, 'link:') === 0) {
                $values[] = trim(substr((string) $line, 5));
            }
        }
        $kept = [];
        foreach ($values as $value) {
            $kept[] = $edit($value);
        }
        if ($kept === $values) {
            return 0;
        }
        wpc_remove_header('Link');
        if (wpc_header_remains('Link')) {
            return 0;
        }
        foreach ($kept as $value) {
            if ($value !== '') {
                if (function_exists('wpc_send_header')) {
                    wpc_send_header('Link: ' . $value, false);
                } else {
                    header('Link: ' . $value, false);
                }
            }
        }

        return count(array_diff_assoc($values, $kept));
    }
}

if (!function_exists('wpc_strip_link_headers')) {
    function wpc_strip_link_headers($drop, $lines = null)
    {
        return wpc_edit_link_headers(function ($value) use ($drop) {
            $entries = preg_split('/,(?=\s*<)/', $value);
            $kept = [];
            foreach ($entries as $entry) {
                $address = '';
                $attrs = [];
                if (preg_match('/^\s*<([^>]*)>(.*)$/s', $entry, $link)) {
                    $address = $link[1];
                    preg_match_all('/;\s*([\w-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s;]+))/', $link[2], $params, PREG_SET_ORDER);
                    foreach ($params as $param) {
                        $attrs[strtolower($param[1])] = strtolower($param[count($param) - 1]);
                    }
                }
                if (!$drop($address, preg_split('/\s+/', trim($attrs['rel'] ?? '')), $attrs['as'] ?? '')) {
                    $kept[] = trim($entry);
                }
            }
            return count($entries) === count($kept) ? $value : implode(', ', $kept);
        }, $lines);
    }
}

if (!function_exists('wpc_default_cdn_excludes')) {
    





















    function wpc_default_cdn_excludes()
    {
        return ['wp-admin', 'redditstatic', 'ai-uncode', 'gtm', 'instagram.com', 'fbcdn.net', 'twitter', 'google', 'coinbase', 'cookie', 'schema', 'recaptcha', 'data:image', 'stats.jpg'];
    }
}













if (!function_exists('wpc_purge_ledger_file')) {
    function wpc_purge_ledger_file()
    {
        $wpc_dir = defined('WPS_IC_LOG') ? WPS_IC_LOG : (defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/cache/logs/' : '');
        if ($wpc_dir === '') {
            return '';
        }
        if (!is_dir($wpc_dir)) {
            @mkdir($wpc_dir, 0755, true);
        }
        return is_dir($wpc_dir) && is_writable($wpc_dir) ? wpc_ledger_path(rtrim($wpc_dir, '/') . '/purge-ledger.php') : '';
    }
}

if (!function_exists('wpc_ledger_path')) {
    
    function wpc_ledger_path($file)
    {
        if (!@is_file($file) || (int) @filesize($file) === 0) {
            wpc_fs_put($file, WPC_CFLOG_HEADER);
        }
        return $file;
    }
}

if (!function_exists('wpc_ledger_body')) {
    
    function wpc_ledger_body($file)
    {
        $body = (string) @file_get_contents($file);
        return strpos($body, WPC_CFLOG_HEADER) === 0 ? substr($body, strlen(WPC_CFLOG_HEADER)) : $body;
    }
}

if (!function_exists('wpc_logs_written_by_plugin')) {
    
    function wpc_logs_written_by_plugin($path)
    {
        if (@is_link($path)) {
            return false;
        }
        if (@is_file($path)) {
            return preg_match('/\.(?:txt|log|jsonl)$/', $path) === 1;
        }
        if (!@is_dir($path)) {
            return false;
        }
        $entries = array_diff((array) @scandir($path), ['.', '..']);
        if (empty($entries)) {
            return false;
        }
        foreach ($entries as $entry) {
            if (!is_string($entry) || !preg_match('/\.log$/', $entry) || @is_link($path . '/' . $entry) || !@is_file($path . '/' . $entry)) {
                return false;
            }
        }
        return true;
    }
}

if (!function_exists('wpc_logs_harden')) {
    
    function wpc_logs_harden()
    {
        try {
            $ver = defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '';
            if (!defined('WPS_IC_LOG') || !function_exists('get_option') || get_option('wpc_logs_harden') === $ver) {
                return;
            }
            if (defined('WP_CONTENT_DIR') && @is_file(WP_CONTENT_DIR . '/cachePurging.txt')) {
                @unlink(WP_CONTENT_DIR . '/cachePurging.txt');
            }
            $dir = rtrim(WPS_IC_LOG, '/');
            if (!@is_dir($dir) || !@is_writable($dir)) {
                return;
            }
            $parent = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/cache/logs' : $dir;
            $dirs = array_unique([$parent, $dir]);
            $deny = "# BEGIN WP Compress Logs\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n# END WP Compress Logs\n";
            foreach ($dirs as $closed) {
                if (!@is_dir($closed) || !@is_writable($closed)) {
                    continue;
                }
                foreach ((array) @scandir($closed) as $old) {
                    if (is_string($old) && preg_match('/ledger.*\.jsonl/', $old) && @is_file($closed . '/' . $old)) {
                        @unlink($closed . '/' . $old);
                    }
                }
                $htaccess = $closed . '/.htaccess';
                if (strpos((string) @file_get_contents($htaccess), '# BEGIN WP Compress Logs') === false) {
                    wpc_fs_put($htaccess, $deny, @is_file($htaccess) ? FILE_APPEND : 0);
                }
                if (!@is_file($closed . '/index.php')) {
                    wpc_fs_put($closed . '/index.php', "<?php\n");
                }
            }
            if ($parent !== $dir && @is_dir($parent)) {
                $folder = basename($dir);
                foreach ((array) @scandir($parent) as $old) {
                    if (!is_string($old) || in_array($old, ['.', '..', '.htaccess', 'index.php', $folder], true)
                        || preg_match('/^[a-f0-9]{16}$/', $old) || @file_exists($dir . '/' . $old)
                        || !wpc_logs_written_by_plugin($parent . '/' . $old)) {
                        continue;
                    }
                    @rename($parent . '/' . $old, $dir . '/' . $old);
                }
            }
            update_option('wpc_logs_harden', $ver, true);
        } catch (\Throwable $e) {
        }
    }
    if (function_exists('add_action')) {
        add_action('init', 'wpc_logs_harden', 99);
    }
}




if (!function_exists('wpc_purge_ledger_why')) {
    function wpc_purge_ledger_why()
    {
        $wpc_w = ['at' => '', 'by' => '', 'stack' => '', 'hook' => '', 'src' => 'web', 'ref' => ''];
        try {
            if (function_exists('wp_doing_cron') && wp_doing_cron()) {
                $wpc_w['src'] = 'cron';
            } elseif (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
                $wpc_w['src'] = 'ajax';
                $wpc_w['ref'] = isset($_REQUEST['action']) ? substr((string) $_REQUEST['action'], 0, 40) : '';
            } elseif (defined('WP_CLI') && WP_CLI) {
                $wpc_w['src'] = 'cli';
            } elseif (defined('REST_REQUEST') && REST_REQUEST) {
                $wpc_w['src'] = 'rest';
            }
            
            
            if (!empty($GLOBALS['wp_current_filter']) && is_array($GLOBALS['wp_current_filter'])) {
                $wpc_hooks = array_slice($GLOBALS['wp_current_filter'], -3);
                $wpc_w['hook'] = substr(implode('>', $wpc_hooks), 0, 90);
            }
            if ($wpc_w['ref'] === '' && !empty($_SERVER['REQUEST_URI'])) {
                $wpc_w['ref'] = substr((string) preg_replace('/[?#].*$/s', '', (string) $_SERVER['REQUEST_URI']), 0, 60);
            }
            if (!function_exists('debug_backtrace')) {
                return $wpc_w;
            }
            $wpc_bt    = @debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12);
            $wpc_names = [];
            foreach ((array) $wpc_bt as $wpc_f) {
                $wpc_file = isset($wpc_f['file']) ? (string) $wpc_f['file'] : '';
                $wpc_fn   = isset($wpc_f['function']) ? (string) $wpc_f['function'] : '';
                
                
                
                
                
                
                if (stripos($wpc_fn, 'ledger') !== false
                    || $wpc_fn === 'wpc_purge_record'
                    || $wpc_fn === 'wpc_purge_ledger_add') {
                    continue;
                }
                if (!empty($wpc_f['class']) && stripos($wpc_f['class'], 'CloudflareAPI') !== false) {
                    continue;
                }
                if ($wpc_file !== '' && basename($wpc_file) === 'defines.php') {
                    continue;
                }
                $wpc_names[] = (!empty($wpc_f['class']) ? $wpc_f['class'] . '::' : '') . $wpc_fn;
                if ($wpc_w['at'] === '' && $wpc_file !== '') {
                    
                    
                    $wpc_w['at'] = basename($wpc_file) . ':' . (isset($wpc_f['line']) ? (int) $wpc_f['line'] : 0);
                    $wpc_w['by'] = end($wpc_names);
                }
            }
            $wpc_w['stack'] = substr(implode('<', array_slice($wpc_names, 0, 5)), 0, 140);
        } catch (\Throwable $e) {
        }
        return $wpc_w;
    }
}














if (!function_exists('wpc_settings_ledger_file')) {
    function wpc_settings_ledger_file()
    {
        $wpc_dir = defined('WPS_IC_LOG') ? WPS_IC_LOG : (defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/cache/logs/' : '');
        if ($wpc_dir === '') {
            return '';
        }
        if (!is_dir($wpc_dir)) {
            @mkdir($wpc_dir, 0755, true);
        }
        return is_dir($wpc_dir) && is_writable($wpc_dir) ? wpc_ledger_path(rtrim($wpc_dir, '/') . '/settings-ledger.php') : '';
    }
}

if (!function_exists('wpc_settings_diff')) {
    
    function wpc_settings_diff($old, $new)
    {
        $wpc_d = ['changed' => [], 'added' => [], 'gone' => []];
        if (!is_array($old) || !is_array($new)) {
            return $wpc_d;
        }
        $wpc_flat = function ($wpc_v) {
            if (is_scalar($wpc_v) || $wpc_v === null) {
                return (string) $wpc_v;
            }
            return @json_encode($wpc_v);
        };
        foreach ($new as $wpc_k => $wpc_v) {
            if (!array_key_exists($wpc_k, $old)) {
                $wpc_d['added'][] = (string) $wpc_k;
            } elseif ($wpc_flat($old[$wpc_k]) !== $wpc_flat($wpc_v)) {
                $wpc_d['changed'][] = (string) $wpc_k;
            }
        }
        foreach ($old as $wpc_k => $wpc_v) {
            if (!array_key_exists($wpc_k, $new)) {
                $wpc_d['gone'][] = (string) $wpc_k;
            }
        }
        return $wpc_d;
    }
}

if (!function_exists('wpc_settings_ledger_record')) {
    function wpc_settings_ledger_record($new, $old, $option = '')
    {
        try {
            if (!apply_filters('wpc_settings_ledger', true)) {
                return $new;
            }
            $wpc_d = wpc_settings_diff($old, $new);
            
            if (!$wpc_d['changed'] && !$wpc_d['added'] && !$wpc_d['gone']) {
                return $new;
            }
            $wpc_why = function_exists('wpc_purge_ledger_why')
                ? wpc_purge_ledger_why()
                : ['at' => '', 'by' => '', 'stack' => '', 'hook' => '', 'src' => '', 'ref' => ''];
            $wpc_row = [
                't' => time(),
                'opt' => (string) $option,
                'at' => $wpc_why['at'],
                'by' => $wpc_why['by'],
                'hook' => $wpc_why['hook'],
                'src' => $wpc_why['src'],
                'ref' => $wpc_why['ref'],
                'stack' => $wpc_why['stack'],
                'n_old' => is_array($old) ? count($old) : -1,
                'n_new' => is_array($new) ? count($new) : -1,
                
                'gone' => array_slice($wpc_d['gone'], 0, 40),
                'changed' => array_slice($wpc_d['changed'], 0, 25),
                'added' => array_slice($wpc_d['added'], 0, 25),
                'verb' => $wpc_d['gone'] ? 'REPLACE' : 'set',
            ];
            
            $wpc_watch = (array) apply_filters('wpc_settings_ledger_watch',
                ['emoji-remove', 'force-delay-jquery', 'delay_js', 'critical', 'cache', 'preset', 'mode']);
            foreach ($wpc_watch as $wpc_wk) {
                if (in_array($wpc_wk, $wpc_d['changed'], true) || in_array($wpc_wk, $wpc_d['gone'], true)) {
                    $wpc_ov = (is_array($old) && array_key_exists($wpc_wk, $old)) ? $old[$wpc_wk] : null;
                    $wpc_nv = (is_array($new) && array_key_exists($wpc_wk, $new)) ? $new[$wpc_wk] : null;
                    $wpc_row['w'][$wpc_wk] = substr((string) (is_scalar($wpc_ov) ? $wpc_ov : @json_encode($wpc_ov)), 0, 24)
                        . '=>' . substr((string) (is_scalar($wpc_nv) ? $wpc_nv : @json_encode($wpc_nv)), 0, 24);
                }
            }
            $wpc_f = wpc_settings_ledger_file();
            if ($wpc_f !== '') {
                
                
                if (@filesize($wpc_f) > (int) apply_filters('wpc_settings_ledger_max', 262144)) {
                    wpc_fs_put($wpc_f, WPC_CFLOG_HEADER);
                }
                $line = @json_encode(wpc_cflog_mask($wpc_row)) . "\n";
                $saving = wpc_settings_save_active();
                if (wpc_fs_put($wpc_f, $line, FILE_APPEND | LOCK_EX | ($saving ? LOCK_NB : 0)) === false && $saving) {
                    wpc_settings_save_queue('settings-ledger', [$line]);
                }
            }
            if ($wpc_d['gone'] && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('settings-wholesale-replace', (string) $wpc_row['at'], '', [
                    'gone' => count($wpc_d['gone']),
                    'by' => $wpc_row['by'],
                    'hook' => $wpc_row['hook'],
                    'src' => $wpc_row['src'],
                ]);
            }
        } catch (\Throwable $e) {
        }
        return $new;
    }
}










if (function_exists('add_filter') && defined('WPS_IC_SETTINGS')) {
    add_filter('pre_update_option_' . WPS_IC_SETTINGS, 'wpc_settings_ledger_record', 10, 3);
    if (function_exists('add_action')) {
        add_action('add_option_' . WPS_IC_SETTINGS, function ($option_name, $option_value) {
            wpc_settings_ledger_record($option_value, [], (string) $option_name . ':add');
        }, 10, 2);
        add_action('delete_option', function ($option_name) {
            if ((string) $option_name !== WPS_IC_SETTINGS) {
                return;
            }
            $current_settings = function_exists('get_option') ? get_option(WPS_IC_SETTINGS) : [];
            wpc_settings_ledger_record([], is_array($current_settings) ? $current_settings : [],
                (string) $option_name . ':delete');
        }, 10, 1);
    }
}


if (!function_exists('wpc_settings_write_scope')) {
    function wpc_settings_write_scope($set = null)
    {
        static $scope = '';
        if ($set !== null) {
            $scope = (string) $set;
        }
        return $scope;
    }
}

if (!function_exists('wpc_settings_written_as')) {
    function wpc_settings_written_as($origin, callable $work)
    {
        $previous = wpc_settings_write_scope();
        wpc_settings_write_scope((string) $origin);
        try {
            return $work();
        } finally {
            wpc_settings_write_scope($previous);
        }
    }
}

if (!function_exists('wpc_settings_submitted_keys')) {
    function wpc_settings_submitted_keys($set = null)
    {
        static $keys = [];
        if ($set !== null) {
            $keys = [];
            foreach ((array) $set as $key) {
                if (is_string($key) && $key !== '') {
                    $keys[] = str_replace(',', '.', $key);
                }
            }
        }
        return $keys;
    }
}

if (!function_exists('wpc_settings_submitted_as')) {
    function wpc_settings_submitted_as($keys, callable $work)
    {
        $previous = wpc_settings_submitted_keys();
        wpc_settings_submitted_keys((array) $keys);
        try {
            return $work();
        } finally {
            wpc_settings_submitted_keys($previous);
        }
    }
}

if (!function_exists('wpc_settings_request_mode')) {
    function wpc_settings_request_mode()
    {
        foreach (['mode', 'value'] as $field) {
            if (isset($_POST[$field]) && is_string($_POST[$field])) {
                return strtolower(trim($_POST[$field]));
            }
        }
        if (isset($_GET['form']) && is_string($_GET['form'])) {
            $form = json_decode(stripslashes($_GET['form']), true);
            if (is_array($form) && isset($form['mode']) && is_string($form['mode'])) {
                return strtolower(trim($form['mode']));
            }
        }
        return '';
    }
}

if (!function_exists('wpc_settings_write_origin')) {
    function wpc_settings_write_origin()
    {
        $scope = wpc_settings_write_scope();
        if ($scope !== '') {
            return ['by' => in_array($scope, ['plan', 'link_safe_mode', 'crit'], true) ? $scope : 'other', 'person' => false];
        }
        $human = function_exists('wpc_purge_human_save') ? wpc_purge_human_save() : '';
        if ($human === '') {
            return ['by' => 'other', 'person' => false];
        }
        if ($human === 'ajax:wpc_link_safe_mode' || $human === 'relay:linkSafeMode') {
            return ['by' => 'link_safe_mode', 'person' => false];
        }
        $presets = ['ajax:wps_ic_save_mode', 'ajax:wpc_ic_set_mode', 'ajax:wpc_auto_mode_set', 'ajax:wpc_auto_mode_revert',
            'ajax:wps_ic_set_default_settings', 'relay:save_mode', 'relay:autoModeSet', 'relay:autoModeRevert'];
        if (in_array($human, $presets, true)) {
            $mode = wpc_settings_request_mode();
            return ['by' => $mode === 'safe' ? 'preset_safe' : ($mode === 'lite' ? 'preset_lite' : 'other'), 'person' => false];
        }
        return ['by' => strpos($human, 'relay:') === 0 ? 'portal' : 'customer', 'person' => true];
    }
}

if (!function_exists('wpc_settings_chosen_record')) {
    function wpc_settings_chosen_record($new, $old)
    {
        try {
            if (!is_array($new) || !is_array($old) || wpc_settings_write_origin()['by'] === 'crit') {
                return $new;
            }
            if (function_exists('wpc_page_cache_blocked_settings')) {
                $old = wpc_page_cache_blocked_settings($old);
            }
            $d = wpc_settings_diff($old, $new);
            $keys = array_merge($d['changed'], $d['added'], $d['gone']);
            if (empty($keys)) {
                return $new;
            }
            foreach ($d['changed'] as $k) {
                if (isset($old[$k], $new[$k]) && is_array($old[$k]) && is_array($new[$k])) {
                    foreach (wpc_settings_diff($old[$k], $new[$k]) as $sub) {
                        foreach ($sub as $s) {
                            $keys[] = $k . '.' . $s;
                        }
                    }
                }
            }
            $person = wpc_settings_write_origin()['person'];
            $rec = get_option('wpc_settings_chosen', []);
            $rec = is_array($rec) ? $rec : [];
            $now = time();
            foreach (array_unique($keys) as $k) {
                $rec[$k] = $person ? $now : 0;
            }
            update_option('wpc_settings_chosen', $rec, false);
        } catch (\Throwable $e) {
        }
        return $new;
    }
}

if (!function_exists('wpc_settings_path_value')) {
    function wpc_settings_path_value($settings, $path)
    {
        $node = $settings;
        foreach (explode('.', (string) $path) as $seg) {
            if (!is_array($node) || !array_key_exists($seg, $node)) {
                return [false, null];
            }
            $node = $node[$seg];
        }
        return [true, $node];
    }
}

if (!function_exists('wpc_setting_chosen')) {
    function wpc_setting_chosen($key, &$inputs = null)
    {
        $key = (string) $key;
        $rec = wpc_delivery_read_option($inputs, 'wpc_settings_chosen', []);
        if (is_array($rec) && array_key_exists($key, $rec)) {
            return (int) $rec[$key] > 0;
        }
        $settings = wpc_delivery_read_option($inputs, WPS_IC_SETTINGS, []);
        list($has, $stored) = wpc_settings_path_value($settings, $key);
        if (!$has) {
            return false;
        }
        static $defaults = [];
        $mode = (string) wpc_delivery_read_option($inputs, WPS_IC_PRESET, '');
        if (!isset($defaults[$mode])) {
            if (!class_exists('wps_ic_options') && defined('WPS_IC_DIR') && is_file(WPS_IC_DIR . 'classes/options.class.php')) {
                include_once WPS_IC_DIR . 'classes/options.class.php';
            }
            $defaults[$mode] = [];
            if (class_exists('wps_ic_options')) {
                $options = new wps_ic_options();
                $preset = in_array($mode, ['recommended', 'aggressive', 'safe', 'lite'], true) ? $options->get_preset($mode) : $options->getDefault();
                $defaults[$mode] = is_array($preset) ? $preset : [];
            }
        }
        list($has_default, $default) = wpc_settings_path_value($defaults[$mode], $key);
        $flat = function ($v) {
            return is_scalar($v) || $v === null ? (string) $v : (string) @json_encode($v);
        };
        return !$has_default || $flat($stored) !== $flat($default);
    }
}

if (!function_exists('wpc_bulk_compress_error')) {
    function wpc_bulk_compress_error()
    {
        return function_exists('wpc_get_optimization_mode') && wpc_get_optimization_mode() === 'lazy_cdn'
            ? __('Smart Delivery optimizes images as visitors view them; bulk is not needed', WPS_IC_TEXTDOMAIN)
            : '';
    }
}

if (!function_exists('wpc_settings_preserve_optimization_mode')) {
    function wpc_settings_preserve_optimization_mode($new, $old)
    {
        if (is_array($new) && is_array($old) && !array_key_exists('wpc_optimization_mode', $new)
            && array_key_exists('wpc_optimization_mode', $old)) {
            $new['wpc_optimization_mode'] = $old['wpc_optimization_mode'];
        }
        return $new;
    }
}

if (!function_exists('wpc_sd_admin_request')) {
    function wpc_sd_admin_request()
    {
        return function_exists('current_user_can')
            && (current_user_can('manage_options') || current_user_can('manage_wpc_settings'));
    }
}

if (!function_exists('wpc_sd_trusted_context')) {
    function wpc_sd_trusted_context()
    {
        return (wpc_sd_admin_request()
            || (function_exists('wp_doing_cron') && wp_doing_cron())
            || (defined('DOING_CRON') && DOING_CRON))
            && wpc_sd_entitled();
    }
}

if (!function_exists('wpc_sd_entitled')) {
    function wpc_sd_entitled($keyless_ok = false)
    {
        if (!$keyless_ok && (!function_exists('wpc_v2_get_apikey') || wpc_v2_get_apikey() === '')) {
            return false;
        }
        if (class_exists('wps_ic_plan') && !wps_ic_plan::allows('smart_delivery')) {
            return false;
        }
        return true;
    }
}

if (!function_exists('wpc_sd_writer_allowed')) {
    function wpc_sd_writer_allowed($keyless_ok = false)
    {
        return wpc_sd_admin_request() && wpc_sd_entitled($keyless_ok);
    }
}

if (!function_exists('wpc_sd_claim')) {
    function wpc_sd_claim($name)
    {
        $version = defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '';
        return (bool) add_option('wpc_sd_claim_' . sanitize_key((string) $name . '_' . $version), time(), '', 'no');
    }
}

if (!function_exists('wpc_upgrade_nextgen_settings')) {
    function wpc_upgrade_nextgen_settings($settings)
    {
        if (!is_array($settings)) {
            return $settings;
        }
        $ng = isset($settings['wpc_nextgen']) ? strtolower((string) $settings['wpc_nextgen']) : '';
        $gwOn = !empty($settings['generate_webp']) && (string) $settings['generate_webp'] === '1';
        $paOn = !empty($settings['picture_avif']) && (string) $settings['picture_avif'] === '1';
        if (!$gwOn || ($ng !== '' && $ng !== 'auto') || $paOn || wpc_setting_chosen('picture_avif')) {
            return $settings;
        }
        $settings['picture_avif'] = '1';
        if (empty($settings['picture_webp'])) {
            $settings['picture_webp'] = '1';
        }
        $settings['wpc_nextgen'] = 'auto';
        return $settings;
    }
}

if (!function_exists('wpc_settings_crit_on')) {
    function wpc_settings_crit_on($settings)
    {
        return is_array($settings) && isset($settings['critical']) && is_array($settings['critical'])
            && isset($settings['critical']['css']) && (string) $settings['critical']['css'] === '1';
    }
}

if (!function_exists('wpc_crit_off_record')) {
    function wpc_crit_off_record($new, $old)
    {
        try {
            if (!is_array($new) || !is_array($old) || wpc_settings_write_origin()['by'] === 'crit') {
                return $new;
            }
            if (wpc_settings_crit_on($old) && !wpc_settings_crit_on($new)) {
                update_option('wpc_crit_off', ['by' => wpc_settings_write_origin()['by'], 'at' => time()], false);
            } elseif (wpc_settings_crit_on($new) && get_option('wpc_crit_off', null) !== null) {
                delete_option('wpc_crit_off');
            } elseif (isset($new['critical']['css']) && !wpc_settings_crit_on($new) && wpc_settings_write_origin()['person']
                && in_array('critical.css', wpc_settings_submitted_keys(), true)
                && function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('critical_css_on') === 1) {
                $held = get_option('wpc_crit_off', null);
                if (!is_array($held) || !isset($held['by']) || $held['by'] === 'other' || wpc_crit_setting_on($new)) {
                    update_option('wpc_crit_off', ['by' => wpc_settings_write_origin()['by'], 'at' => time()], false);
                }
            }
        } catch (\Throwable $e) {
        }
        return $new;
    }
}

if (!function_exists('wpc_crit_off_state')) {
    function wpc_crit_off_state()
    {
        if (wpc_settings_crit_on(get_option(WPS_IC_SETTINGS, []))) {
            return null;
        }
        $r = get_option('wpc_crit_off', null);
        return is_array($r) && isset($r['by'], $r['at']) ? ['by' => (string) $r['by'], 'at' => (int) $r['at']] : null;
    }
}

if (!function_exists('wpc_crit_owner_off')) {
    function wpc_crit_owner_off()
    {
        if (!defined('WPS_IC_SETTINGS')) {
            return false;
        }
        if (wpc_settings_crit_on(get_option(WPS_IC_SETTINGS, []))) {
            return false;
        }
        if ((string) get_option('wpc_link_safe_mode', '') === '1') {
            return true;
        }
        $off = wpc_crit_off_state();
        if (is_array($off)) {
            return !in_array($off['by'], ['plan', 'other'], true);
        }
        $chosen = get_option('wpc_settings_chosen', []);
        $stamps = [];
        foreach (['critical.css', 'critical'] as $key) {
            if (is_array($chosen) && array_key_exists($key, $chosen)) {
                $stamps[] = (int) $chosen[$key];
            }
        }
        return $stamps === [] || max($stamps) > 0;
    }
}

if (!function_exists('wpc_crit_setting_on')) {
    function wpc_crit_setting_on($settings)
    {
        if (wpc_settings_crit_on($settings)) {
            return true;
        }
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('critical_css_on') === 1 && !wpc_crit_owner_off()
            && (!class_exists('wps_ic_plan') || wps_ic_plan::allows('crit'));
    }
}

if (!function_exists('wpc_crit_shown_settings')) {
    function wpc_crit_shown_settings($settings)
    {
        if (!is_array($settings) || wpc_settings_crit_on($settings) || !wpc_crit_setting_on($settings)) {
            return $settings;
        }
        $settings['critical'] = isset($settings['critical']) && is_array($settings['critical']) ? $settings['critical'] : [];
        $settings['critical']['css'] = '1';
        return $settings;
    }
}

if (!function_exists('wpc_crit_shown_unchanged')) {
    function wpc_crit_shown_unchanged($new, $old)
    {
        try {
            if (!is_array($new) || !is_array($old) || !wpc_settings_crit_on($new) || wpc_settings_crit_on($old)
                || !wpc_settings_write_origin()['person'] || !wpc_settings_crit_on(wpc_crit_shown_settings($old))) {
                return $new;
            }
            $written = function_exists('wpc_lite_apply_pillar_riders') ? wpc_lite_apply_pillar_riders($old, ['critical', 'css'], '1') : [];
            foreach ($written as $key => $value) {
                if ($key === 'critical' || !isset($new[$key]) || !is_scalar($new[$key]) || !is_scalar($value) || (string) $new[$key] !== (string) $value) {
                    continue;
                }
                if (!array_key_exists($key, $old)) {
                    unset($new[$key]);
                } elseif ($old[$key] !== $value) {
                    $new[$key] = $old[$key];
                }
            }
            if (isset($old['critical']) && is_array($old['critical']) && array_key_exists('css', $old['critical'])) {
                $new['critical']['css'] = $old['critical']['css'];
            } else {
                unset($new['critical']['css']);
                if (!array_key_exists('critical', $old) && $new['critical'] === []) {
                    unset($new['critical']);
                }
            }
            wpc_settings_submitted_keys(array_values(array_diff(wpc_settings_submitted_keys(), ['critical.css'])));
        } catch (\Throwable $e) {
        }
        return $new;
    }
}

if (!function_exists('wpc_crit_effective')) {
    function wpc_crit_effective()
    {
        $settings = defined('WPS_IC_SETTINGS') ? get_option(WPS_IC_SETTINGS, []) : [];
        $off = wpc_crit_off_state();
        if (wpc_settings_crit_on($settings)) {
            $on = true;
            $why = 'setting';
        } elseif (wpc_crit_owner_off()) {
            $on = false;
            $why = 'owner_off';
        } elseif (wpc_crit_setting_on($settings)) {
            $on = true;
            $why = 'switch';
        } else {
            $on = false;
            $why = is_array($off) && $off['by'] === 'plan' ? 'plan' : 'setting';
        }
        if ($on && class_exists('wps_ic_plan')) {
            $features = wps_ic_plan::features();
            if (empty($features['crit'])) {
                $on = wps_ic_plan::allows('crit');
                $why = 'plan';
            }
        }
        return ['on' => $on, 'why' => $why];
    }
}

if (!function_exists('wpc_folder_state')) {
    function wpc_folder_state($dir)
    {
        $dir = rtrim((string) $dir, '/\\');
        if ($dir === '' || !@is_dir($dir)) {
            return 'missing';
        }
        return @is_writable($dir) ? 'writable' : 'not_writable';
    }
}

if (!function_exists('wpc_crit_state')) {
    function wpc_crit_state()
    {
        if (!defined('WPS_IC_SETTINGS')) {
            return 'off_user';
        }
        if (wpc_crit_setting_on(get_option(WPS_IC_SETTINGS, []))) {
            return (class_exists('wps_ic_plan') && !wps_ic_plan::allows('crit')) ? 'off_plan' : 'on';
        }
        $off = wpc_crit_off_state();
        if (is_array($off)) {
            if ($off['by'] === 'link_safe_mode' || $off['by'] === 'preset_safe') {
                return 'safe_mode';
            }
            if ($off['by'] === 'plan') {
                return 'off_plan';
            }
        }
        return 'off_user';
    }
}

if (!function_exists('wpc_connected_at')) {
    function wpc_connected_at()
    {
        return (int) get_option('wpc_connected_at', 0);
    }
}

if (!function_exists('wpc_connected_stamp')) {
    function wpc_connected_stamp($old, $new)
    {
        $was = is_array($old) && !empty($old['api_key']) ? (string) $old['api_key'] : '';
        $now = is_array($new) && !empty($new['api_key']) ? (string) $new['api_key'] : '';
        if ($now !== $was && function_exists('wpc_policy_forget_service_keys')) {
            wpc_policy_forget_service_keys();
        }
        if ($now !== '' && $now !== $was) {
            update_option('wpc_connected_at', time(), false);
            if (function_exists('wpc_policy')) {
                wpc_policy(true);
            }
        }
    }
}

if (!function_exists('wpc_page_cache_blocked')) {
    function wpc_page_cache_blocked()
    {
        return defined('WPC_NO_PAGE_CACHE') && WPC_NO_PAGE_CACHE;
    }
}

if (!function_exists('wpc_advanced_cache_dropin_state')) {
    function wpc_advanced_cache_dropin_state($path = '')
    {
        if ($path === '') {
            $path = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/advanced-cache.php' : '';
        }
        if ($path === '' || !@is_file($path)) {
            return 'absent';
        }
        $head = @file_get_contents($path, false, null, 0, 4096);
        if (!is_string($head) || $head === '') {
            return 'empty';
        }
        if (stripos($head, 'wp-compress') !== false || stripos($head, 'wps_ic') !== false
            || stripos($head, 'wpc_') !== false || stripos($head, 'advancedCache') !== false) {
            return 'ours';
        }
        return 'foreign';
    }
}

if (!function_exists('wpc_page_cache_blocked_settings')) {
    function wpc_page_cache_blocked_settings($settings)
    {
        if (!wpc_page_cache_blocked() || !is_array($settings) || !isset($settings['cache']) || !is_array($settings['cache'])
            || empty($settings['cache']['advanced'])) {
            return $settings;
        }
        $settings['cache']['advanced'] = 0;
        return $settings;
    }
}

if (!function_exists('wpc_settings_keep_site_key')) {
    function wpc_settings_keep_site_key($new, $old = null)
    {
        if (!is_array($new) || !array_key_exists('api_key', $new)) {
            return $new;
        }
        $incoming = is_scalar($new['api_key']) ? (string) $new['api_key'] : null;
        if ($incoming === '') {
            return $new;
        }
        $canonical = get_option(WPS_IC_OPTIONS);
        $canonicalKey = is_array($canonical) && isset($canonical['api_key']) && is_string($canonical['api_key']) ? $canonical['api_key'] : '';
        $storedKey = is_array($old) && isset($old['api_key']) && is_scalar($old['api_key']) ? (string) $old['api_key'] : '';
        if ($incoming !== null && ($incoming === $storedKey || ($canonicalKey !== '' && $incoming === $canonicalKey))) {
            return $new;
        }
        if (is_array($old) && array_key_exists('api_key', $old)) {
            $new['api_key'] = $old['api_key'];
        } else {
            unset($new['api_key']);
        }
        return $new;
    }
}

if (function_exists('add_filter') && defined('WPS_IC_SETTINGS')) {
    add_filter('pre_update_option_' . WPS_IC_SETTINGS, 'wpc_settings_keep_site_key', 1, 2);
    if (defined('WPS_IC_OPTIONS_V2')) {
        add_filter('pre_update_option_' . WPS_IC_OPTIONS_V2, 'wpc_settings_keep_site_key', 1, 2);
    }
    add_filter('pre_update_option_' . WPS_IC_SETTINGS, 'wpc_page_cache_blocked_settings', 1, 1);
    add_filter('pre_update_option_' . WPS_IC_SETTINGS, 'wpc_settings_preserve_optimization_mode', 2, 2);
    add_filter('pre_update_option_' . WPS_IC_SETTINGS, 'wpc_crit_shown_unchanged', 3, 2);
    if (wpc_page_cache_blocked()) {
        add_filter('option_' . WPS_IC_SETTINGS, 'wpc_page_cache_blocked_settings', 1, 1);
    }
    add_filter('pre_update_option_' . WPS_IC_SETTINGS, 'wpc_settings_chosen_record', 9999, 2);
    add_filter('pre_update_option_' . WPS_IC_SETTINGS, 'wpc_crit_off_record', 10000, 2);
}
if (function_exists('add_action') && defined('WPS_IC_OPTIONS')) {
    add_action('update_option_' . WPS_IC_OPTIONS, function ($old, $new) {
        wpc_connected_stamp($old, $new);
    }, 10, 2);
    add_action('add_option_' . WPS_IC_OPTIONS, function ($option, $value) {
        wpc_connected_stamp([], $value);
    }, 10, 2);
}





if (!function_exists('wpc_purge_tag_remember')) {
    function wpc_purge_tag_remember($tag, $url)
    {
        if (!isset($GLOBALS['wpc_purge_tagmap'])) {
            $GLOBALS['wpc_purge_tagmap'] = [];
        }
        if (count($GLOBALS['wpc_purge_tagmap']) > 200) {
            $GLOBALS['wpc_purge_tagmap'] = array_slice($GLOBALS['wpc_purge_tagmap'], -100, null, true);
        }
        $GLOBALS['wpc_purge_tagmap'][(string) $tag] = substr((string) $url, 0, 120);
    }
}

if (!function_exists('wpc_purge_tag_resolve')) {
    function wpc_purge_tag_resolve($sample)
    {
        $wpc_s = (string) $sample;
        if ($wpc_s === '' || empty($GLOBALS['wpc_purge_tagmap'])) {
            return $wpc_s;
        }
        $wpc_out = [];
        foreach (explode(' ', $wpc_s) as $wpc_one) {
            $wpc_out[] = isset($GLOBALS['wpc_purge_tagmap'][$wpc_one])
                ? $GLOBALS['wpc_purge_tagmap'][$wpc_one] . ' (' . $wpc_one . ')'
                : $wpc_one;
        }
        return implode(' ', $wpc_out);
    }
}



if (!function_exists('wpc_purge_record')) {
    function wpc_purge_record($surface, $method, $scope = '', $count = 1, $ok = true, $sample = '')
    {
        try {
            $wpc_w   = wpc_purge_ledger_why();
            $wpc_row = [
                't'   => time(),
                'sf'  => (string) $surface,
                'm'   => (string) $method,
                'sc'  => (string) $scope,
                'n'   => (int) $count,
                'ok'  => $ok ? 1 : 0,
                'src' => $wpc_w['src'],
                'at'  => $wpc_w['at'],
                'by'  => substr($wpc_w['by'], 0, 48),
                'hk'  => $wpc_w['hook'],
                'st'  => $wpc_w['stack'],
                'rf'  => $wpc_w['ref'],
                'u'   => substr(wpc_purge_tag_resolve($sample), 0, 200),
                'pid' => (isset($_REQUEST['post']) && is_scalar($_REQUEST['post'])) ? (int) $_REQUEST['post'] : 0,
            ];
            $wpc_f = wpc_purge_ledger_file();
            if ($wpc_f !== '') {
                
                if (@filesize($wpc_f) > 2097152) {
                    @rename($wpc_f, substr($wpc_f, 0, -4) . '-1.php');
                    wpc_ledger_path($wpc_f);
                }
                wpc_fs_put($wpc_f, wp_json_encode(wpc_cflog_mask($wpc_row)) . "\n", FILE_APPEND | LOCK_EX);
                return;
            }
            if (!function_exists('get_option')) {
                return;
            }
            $wpc_led = get_option('wpc_purge_ledger', []);
            if (!is_array($wpc_led)) {
                $wpc_led = [];
            }
            $wpc_led[] = $wpc_row;
            update_option('wpc_purge_ledger', array_slice($wpc_led, -300), false);
        } catch (\Throwable $e) {
        }
    }
}


if (!function_exists('wpc_purge_ledger_add')) {
    function wpc_purge_ledger_add($method, $scope, $count, $ok, $sample = '')
    {
        wpc_purge_record('cf', $method, $scope, $count, $ok, $sample);
    }
}

if (!function_exists('wpc_purge_ledger_rows')) {
    function wpc_purge_ledger_rows($limit = 2000)
    {
        $wpc_f = wpc_purge_ledger_file();
        if ($wpc_f === '' || !@is_readable($wpc_f)) {
            $wpc_o = get_option('wpc_purge_ledger', []);
            return is_array($wpc_o) ? $wpc_o : [];
        }
        $wpc_rows = [];
        $wpc_h    = @fopen($wpc_f, 'r');
        if (!$wpc_h) {
            return [];
        }
        while (($wpc_l = fgets($wpc_h)) !== false) {
            $wpc_d = json_decode(trim($wpc_l), true);
            if (is_array($wpc_d)) {
                $wpc_rows[] = $wpc_d;
            }
        }
        fclose($wpc_h);
        return array_slice($wpc_rows, -$limit);
    }
}



if (!function_exists('wpc_purge_ledger_report')) {
    function wpc_purge_ledger_report()
    {
        $wpc_led = wpc_purge_ledger_rows();
        if (empty($wpc_led)) {
            return ['rows' => 0];
        }
        $wpc_now = time();
        $wpc_1h  = 0;
        $wpc_24h = 0;
        $wpc_fail = 0;
        $wpc_meth = $wpc_by = $wpc_src = $wpc_sf = $wpc_hk = $wpc_at = [];
        $wpc_gaps = [];
        $wpc_prev = 0;
        $wpc_secs = [];
        foreach ($wpc_led as $wpc_r) {
            $wpc_t = isset($wpc_r['t']) ? (int) $wpc_r['t'] : 0;
            if ($wpc_now - $wpc_t <= 3600)  { $wpc_1h++; }
            if ($wpc_now - $wpc_t <= 86400) { $wpc_24h++; }
            if (empty($wpc_r['ok'])) { $wpc_fail++; }
            $wpc_bump = function (&$arr, $key) {
                $key = ($key === '' || $key === null) ? '(none)' : $key;
                $arr[$key] = (isset($arr[$key]) ? $arr[$key] : 0) + 1;
            };
            $wpc_bump($wpc_sf,   isset($wpc_r['sf']) ? $wpc_r['sf'] : '?');
            $wpc_bump($wpc_meth, (isset($wpc_r['sf']) ? $wpc_r['sf'] : '?') . ':' . (isset($wpc_r['m']) ? $wpc_r['m'] : '?'));
            $wpc_bump($wpc_by,   isset($wpc_r['by']) ? $wpc_r['by'] : '');
            $wpc_bump($wpc_at,   isset($wpc_r['at']) ? $wpc_r['at'] : '');
            $wpc_bump($wpc_src,  isset($wpc_r['src']) ? $wpc_r['src'] : '?');
            $wpc_bump($wpc_hk,   isset($wpc_r['hk']) ? $wpc_r['hk'] : '');
            $wpc_secs[$wpc_t] = (isset($wpc_secs[$wpc_t]) ? $wpc_secs[$wpc_t] : 0) + 1;
            if ($wpc_prev && $wpc_t > $wpc_prev) {
                $wpc_gaps[] = $wpc_t - $wpc_prev;
            }
            $wpc_prev = $wpc_t;
        }
        $wpc_dupe = 0;
        foreach ($wpc_secs as $wpc_c) {
            if ($wpc_c > 1) { $wpc_dupe += $wpc_c - 1; }
        }
        arsort($wpc_meth); arsort($wpc_by); arsort($wpc_at); arsort($wpc_hk); arsort($wpc_sf);
        sort($wpc_gaps);
        return [
            'rows'         => count($wpc_led),
            'last_1h'      => $wpc_1h,
            'last_24h'     => $wpc_24h,
            'failed'       => $wpc_fail,
            'same_second'  => $wpc_dupe,
            'median_gap_s' => $wpc_gaps ? $wpc_gaps[intdiv(count($wpc_gaps), 2)] : 0,
            'by_surface'   => $wpc_sf,
            'by_method'    => array_slice($wpc_meth, 0, 10, true),
            'by_line'      => array_slice($wpc_at, 0, 10, true),
            'by_caller'    => array_slice($wpc_by, 0, 10, true),
            'by_hook'      => array_slice($wpc_hk, 0, 10, true),
            'by_trigger'   => $wpc_src,
            'oldest'       => isset($wpc_led[0]['t']) ? (int) $wpc_led[0]['t'] : 0,
            'file'         => wpc_purge_ledger_file(),
        ];
    }
}



















if (!function_exists('wpc_cf_cname_verified_ok')) {
    function wpc_cf_cname_verified_ok(&$inputs = null)
    {
        $v = function_exists('get_option') ? wpc_delivery_read_option($inputs, 'wpc_cf_cname_verified', 'legacy') : 'legacy';
        if (function_exists('wpc_cf_cname_gate_legacy') && wpc_cf_cname_gate_legacy()) {
            return !($v === '0' || $v === 0);
        }
        return $v === '1' || $v === 1 || $v === true;
    }
}

if (!function_exists('wpc_custom_cname_witness')) {
    function wpc_custom_cname_witness($host)
    {
        $w = function_exists('get_option') ? get_option('wpc_custom_cname_witness') : false;
        if (!is_array($w) || !isset($w['host'], $w['v']) || strtolower((string) $w['host']) !== strtolower(trim((string) $host))) {
            return null;
        }
        return (int) $w['v'] === 1;
    }

    function wpc_custom_cname_witness_note($host)
    {
        static $noted = [];
        $host = strtolower(trim((string) $host));
        if ($host === '') {
            return;
        }
        $witness = wpc_custom_cname_witness($host);
        if ($witness === true || isset($noted[$host]) || !function_exists('get_transient') || !function_exists('wpc_cache_first_log')) {
            return;
        }
        $noted[$host] = true;
        $k = 'wpc_ccw_note_' . substr(md5($host), 0, 12);
        if (get_transient($k)) {
            return;
        }
        set_transient($k, 1, DAY_IN_SECONDS);
        wpc_cache_first_log('custom-cname-unverified', '', '', ['host' => $host, 'witness' => $witness === null ? 'none' : 'false', 'served' => 1]);
    }
}

if (!function_exists('wpc_cdn_custom_host')) {
    function wpc_cdn_custom_host_pick(&$host_inputs, &$cf_cname = '')
    {
        $cf_option = wpc_delivery_read_option($host_inputs, WPS_IC_CF);
        $cf_cname = trim((string) wpc_delivery_read_option($host_inputs, WPS_IC_CF_CNAME));
        return (is_array($cf_option) && !empty($cf_option['settings']['cdn']) && $cf_cname !== '' && wpc_cf_cname_verified_ok($host_inputs))
            ? $cf_cname
            : trim((string) wpc_delivery_read_option($host_inputs, 'ic_custom_cname'));
    }

    function wpc_cdn_custom_host(&$inputs = null)
    {
        if (!function_exists('get_option')) {
            return '';
        }
        $host_inputs = [];
        try {
            $host = wpc_cdn_custom_host_pick($host_inputs, $cf_cname);
            if ($host !== '' && !wpc_cdn_cname_is_reachable($host, $host_inputs)) {
                return '';
            }
            if ($host !== '' && $host !== $cf_cname) {
                wpc_custom_cname_witness_note($host);
            }
            return $host;
        } catch (\Throwable $e) {
            return '';
        } finally {
            if ($inputs !== null) $inputs = array_merge($inputs, $host_inputs);
        }
    }
}

if (!function_exists('wpc_cdn_host')) {
    function wpc_cdn_host(&$inputs = null)
    {
        if (!function_exists('get_option')) {
            return '';
        }
        try {
            $host = wpc_cdn_custom_host($inputs);
            return $host !== '' ? $host : trim((string) wpc_delivery_read_option($inputs, 'ic_cdn_zone_name'));
        } catch (\Throwable $e) {
            return '';
        }
    }
}


if (!function_exists('wpc_image_plain_resolve')) {
    function wpc_image_plain_resolve($what = 'on', $flush = false)
    {
        static $memo = [];
        if ($flush) {
            $memo = [];
            return false;
        }
        if (array_key_exists($what, $memo)) {
            return $memo[$what];
        }
        $names = false;
        $on = false;
        $inputs = [];
        $cohort = function_exists('wpc_policy_cohort') ? (int) wpc_policy_cohort('plain_paths', $inputs) : null;
        $settings_reader = function_exists('get_option') && defined('WPS_IC_SETTINGS');
        $settled = $cohort !== null && $settings_reader;
        $settings = null;
        if ($cohort === 1 && $settings_reader) {
            $host = function_exists('wpc_cdn_host') ? wpc_cdn_host($inputs) : '';
            $cfCname = defined('WPS_IC_CF_CNAME') ? trim((string) wpc_delivery_read_option($inputs, WPS_IC_CF_CNAME, '')) : '';
            $settings = get_option(WPS_IC_SETTINGS);
            wpc_delivery_record_option($inputs, WPS_IC_SETTINGS, $settings,
                ['live-cdn' => true, 'serve' => true, 'serve_formats_split' => true]);
            $live = is_array($settings) && !empty($settings['live-cdn']) && (string) $settings['live-cdn'] === '1';
            $settled = $settled && isset($settings['live-cdn']) && (!$live || ($host !== ''
                && defined('WPS_IC_CF_CNAME') && is_array($settings['serve'] ?? null)
                && array_intersect(['jpg', 'png', 'gif', 'svg'], array_keys($settings['serve'])) !== []
                && function_exists('wpc_v2_zone_cdn_suppressed')));
            $names = $host !== ''
                && $live
                && !(function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed($inputs));
            if ($names) {
                if (!class_exists('WPC_Negotiated_Delivery') && defined('WPS_IC_DIR') && @file_exists(WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php')) {
                    require_once WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php';
                }
                $settled = $settled && class_exists('WPC_Negotiated_Delivery');
                $names = class_exists('WPC_Negotiated_Delivery') && WPC_Negotiated_Delivery::cdn_images_enabled($settings);
            }
            $on = $names && !($cfCname !== '' && strcasecmp($host, $cfCname) === 0);
        }
        $memo['names'] = $names;
        $memo['on'] = $on;
        $memo['stored_inputs'] = $settled ? ['cohort' => $cohort, 'options' => $inputs, 'on' => $on] : null;
        if ($what === 'edge') {
            $memo['edge'] = $on && WPC_Negotiated_Delivery::is_active() && !WPC_Negotiated_Delivery::edge_origin_active();
        }
        return $memo[$what];
    }
}

if (!function_exists('wpc_retina_on')) {
    



    function wpc_retina_on($settings = null, $key = 'retina')
    {
        if ($settings === null) {
            if (!function_exists('get_option') || !defined('WPS_IC_SETTINGS')) {
                return false;
            }
            $settings = get_option(WPS_IC_SETTINGS);
        }
        return is_array($settings) && !empty($settings[$key]) && $settings[$key] == '1';
    }
}

if (!function_exists('wpc_image_plain_on')) {
    function wpc_image_plain_on()
    {
        return wpc_image_plain_resolve('on');
    }
}

if (!function_exists('wpc_image_names_nw')) {
    function wpc_image_names_nw()
    {
        return wpc_image_plain_resolve('names');
    }
}

if (!function_exists('wpc_image_plain_edge_on')) {
    function wpc_image_plain_edge_on()
    {
        return wpc_image_plain_resolve('edge');
    }
}

if (!function_exists('wpc_image_plain_flush')) {
    function wpc_image_plain_flush()
    {
        wpc_image_plain_resolve('on', true);
    }
}

if (!function_exists('wpc_asset_native_on')) {
    
    function wpc_asset_native_on($flush = false)
    {
        static $memo = null;
        if ($flush) {
            $memo = null;
            return false;
        }
        if ($memo !== null) {
            return $memo;
        }
        if (!function_exists('wpc_policy_cohort') || !function_exists('get_option') || !defined('WPS_IC_SETTINGS')) {
            return false;
        }
        $on = false;
        if ((int) wpc_policy_cohort('native_assets') === 1
            && !(defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL)
            && apply_filters('wpc_natural_assets_enabled', true)) {
            $host = function_exists('wpc_cdn_host') ? wpc_cdn_host() : '';
            $cfCname = defined('WPS_IC_CF_CNAME') ? trim((string) get_option(WPS_IC_CF_CNAME, '')) : '';
            $origin = function_exists('home_url') ? (string) wp_parse_url(home_url(), PHP_URL_HOST) : '';
            $settings = get_option(WPS_IC_SETTINGS);
            $on = $host !== '' && strpos($host, '/') === false
                && is_array($settings) && !empty($settings['live-cdn']) && (string) $settings['live-cdn'] === '1'
                && !(function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed())
                && !($cfCname !== '' && strcasecmp($host, $cfCname) === 0)
                && ($origin === '' || strcasecmp($host, $origin) !== 0);
        }
        $memo = $on;
        return $on;
    }
}

if (!function_exists('wpc_asset_native_flush')) {
    function wpc_asset_native_flush()
    {
        wpc_asset_native_on(true);
    }
}

if (!function_exists('wpc_asset_fragment_kept')) {
    
    function wpc_asset_fragment_kept($path)
    {
        return (bool) preg_match('/\.svg$/i', (string) $path);
    }
}

if (!function_exists('wpc_asset_native_tail')) {
    
    function wpc_asset_native_tail(array $parts, $keepEmptyQuery = false, $anyFragment = false)
    {
        $tail = (string) $parts['path'];
        if (isset($parts['query']) && ($keepEmptyQuery || (string) $parts['query'] !== '')) {
            $tail .= '?' . $parts['query'];
        }
        if (isset($parts['fragment']) && (string) $parts['fragment'] !== '' && ($anyFragment || wpc_asset_fragment_kept($parts['path']))) {
            $tail .= '#' . $parts['fragment'];
        }
        return $tail;
    }
}

if (!function_exists('wpc_asset_sprite_fragment')) {
    
    function wpc_asset_sprite_fragment($url)
    {
        $url = (string) $url;
        $hash = strpos($url, '#');
        if ($hash === false || strlen($url) === $hash + 1) {
            return '';
        }
        $head = substr($url, 0, $hash);
        $query = strpos($head, '?');
        return wpc_asset_fragment_kept($query === false ? $head : substr($head, 0, $query)) ? substr($url, $hash) : '';
    }
}

if (!function_exists('wpc_asset_native_form')) {
    
    function wpc_asset_native_form($zone, $payload)
    {
        $zone = (string) $zone;
        $payload = (string) $payload;
        if ($zone === '' || strpos($zone, '/') !== false || !preg_match('#^https?://#i', $payload)) {
            return '';
        }
        $parts = wp_parse_url($payload);
        if (!is_array($parts) || empty($parts['host']) || empty($parts['path']) || $parts['path'][0] !== '/') {
            return '';
        }
        $sites = [];
        foreach (['home_url', 'site_url'] as $siteFn) {
            $siteHost = function_exists($siteFn) ? strtolower((string) preg_replace('/^www\./i', '', (string) wp_parse_url($siteFn(), PHP_URL_HOST))) : '';
            if ($siteHost !== '') {
                $sites[$siteHost] = true;
            }
        }
        $host = strtolower((string) preg_replace('/^www\./i', '', (string) $parts['host']));
        if (strcasecmp((string) $parts['host'], $zone) !== 0 && !isset($sites[$host])) {
            return '';
        }
        $path = (string) $parts['path'];
        if (preg_match('#/(?:wp-admin|wp-json)(?:/|$)#i', $path) || preg_match('/\.php$/i', $path)) {
            return '';
        }
        return 'https://' . $zone . wpc_asset_native_tail($parts, false, true);
    }
}

if (!function_exists('wpc_tag_pins_integrity')) {
    
    function wpc_tag_pins_integrity($tag)
    {
        return is_string($tag) && preg_match('/\sintegrity\s*=/i', $tag) === 1;
    }
}

if (!function_exists('wpc_asset_zone_url')) {
    
    function wpc_asset_zone_url($zone, $transform, $payload, $original)
    {
        if (!wpc_asset_native_on()) {
            return 'https://' . $zone . '/' . $transform . '/a:' . $payload;
        }
        $native = wpc_asset_native_form($zone, $payload);
        return $native !== '' ? $native : $original;
    }
}

if (!function_exists('wpc_encode_on_view_cohort')) {
    function wpc_encode_on_view_cohort()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('encode_on_view') === 1;
    }
}

if (!function_exists('wpc_encode_on_view_on')) {
    function wpc_encode_on_view_on()
    {
        if (!function_exists('get_option') || !function_exists('wpc_policy_get') || !function_exists('wpc_encode_on_view_decide')) {
            return false;
        }
        return wpc_encode_on_view_decide(
            wpc_policy_get('cohorts', []),
            class_exists('wps_ic_plan') && wps_ic_plan::is_lite(),
            function_exists('is_multisite') && is_multisite(),
            get_option('ic_cdn_zone_name')
        );
    }
}

if (!function_exists('wpc_cdn_active')) {
    

















    function wpc_cdn_active($page_excludes = null, $site_only = false)
    {
        $settings = (function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? get_option(WPS_IC_SETTINGS) : false;
        if (!is_array($settings)) {
            $settings = [];
        }
        $render = is_array($page_excludes);
        $pageOff = $render && isset($page_excludes['cdn']) && $page_excludes['cdn'] == '0';
        $pageOn = $render && isset($page_excludes['cdn']) && $page_excludes['cdn'] == '1';
        $intent = isset($settings['live-cdn']) && $settings['live-cdn'] == '1';
        $cf = (function_exists('get_option') && defined('WPS_IC_CF')) ? get_option(WPS_IC_CF) : false;
        $cfLive = is_array($cf) && isset($cf['settings']) && is_array($cf['settings'])
            && ($cf['settings']['assets'] ?? null) == '1' && ($cf['settings']['cdn'] ?? null) == '0';
        $accountLive = function_exists('get_option') && get_option('wps_ic_allow_live');
        $suppressed = $site_only
            ? (function_exists('wpc_v2_zone_cdn_suppressed_site') && wpc_v2_zone_cdn_suppressed_site())
            : (function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed());

        $on = $intent;
        $why = $intent ? 'on' : 'live-cdn-off';
        $lanes = [];
        $lanesAll = function ($value) {
            return ['css' => $value, 'js' => $value, 'jpg' => $value, 'png' => $value, 'gif' => $value, 'svg' => $value];
        };
        $off = function ($reason) use (&$on, &$why) {
            $on = false;
            if ($why === 'on') {
                $why = $reason;
            }
        };

        if ($pageOff || $cfLive || !$accountLive) {
            $off($pageOff ? 'page-exclude' : ($cfLive ? 'cf-live' : 'allow-live'));
            $lanes = $lanesAll(0);
        } elseif ($pageOn && $intent) {
            $lanes = $lanesAll(1);
        }

        $serve = (isset($settings['serve']) && is_array($settings['serve'])) ? $settings['serve'] : [];
        $laneValues = array_merge(['css' => $settings['css'] ?? null, 'js' => $settings['js'] ?? null, 'jpg' => $serve['jpg'] ?? null,
            'png' => $serve['png'] ?? null, 'gif' => $serve['gif'] ?? null, 'svg' => $serve['svg'] ?? null], $lanes);
        $anyLane = !empty($settings['fonts']);
        if (class_exists('WPC_Negotiated_Delivery') && WPC_Negotiated_Delivery::images_master_readers_on()) {
            $laneSettings = $settings;
            $laneSettings['serve'] = $serve;
            foreach (['jpg', 'png', 'gif', 'svg'] as $imageLane) {
                if (isset($laneValues[$imageLane])) {
                    $laneSettings['serve'][$imageLane] = $laneValues[$imageLane];
                }
            }
            $anyLane = $anyLane || WPC_Negotiated_Delivery::cdn_images_enabled($laneSettings);
            unset($laneValues['jpg'], $laneValues['png'], $laneValues['gif'], $laneValues['svg']);
        }
        foreach ($laneValues as $value) {
            $anyLane = $anyLane || (!empty($value) && $value != 0);
        }
        if (!$anyLane) {
            $off('lanes-off');
        }

        if ($render && (!empty($_GET['criticalCombine']) || (function_exists('wpcGetHeader') && !empty(wpcGetHeader('criticalCombine'))))) {
            $off('crit-combine');
            $lanes = $lanesAll(0);
        }

        if ($suppressed) {
            $off('suppressed');
        }

        return ['on' => $on, 'why' => $why, 'lanes' => $lanes, 'suppressed' => $suppressed];
    }
}

if (!function_exists('wpc_cdn_drives_images')) {
    
    function wpc_cdn_drives_images()
    {
        return wpc_cdn_active()['on']
            && (!class_exists('WPC_Negotiated_Delivery') || WPC_Negotiated_Delivery::cdn_images_enabled(get_option(WPS_IC_SETTINGS)));
    }
}

if (!function_exists('wpc_encode_on_view_origin_images')) {
    function wpc_encode_on_view_origin_images()
    {
        $origin_serving = function_exists('wpc_policy_serve') && wpc_policy_serve() === 'origin';
        return !wpc_cdn_drives_images() || $origin_serving;
    }
}

if (!function_exists('wpc_sized_report_door_ready')) {
    
    function wpc_sized_report_door_ready()
    {
        return !function_exists('apply_filters') || (bool) apply_filters('wpc_sized_report', true);
    }
}

if (!function_exists('wpc_sized_report_unarmed_reason')) {
    
    function wpc_sized_report_unarmed_reason()
    {
        if (!function_exists('wpc_encode_on_view_on') || !wpc_encode_on_view_on()) {
            return 'cohort';
        }
        if (wpc_cdn_drives_images()) {
            return 'cdn';
        }
        if (!function_exists('wpc_encode_on_view_format_now') || wpc_encode_on_view_format_now() === 'off') {
            return 'formats';
        }
        return wpc_sized_report_door_ready() ? '' : 'door';
    }
}

if (!function_exists('wpc_sized_report_grace_open')) {
    
    function wpc_sized_report_grace_open()
    {
        $key = function_exists('wpc_sized_report_proof_key') ? wpc_sized_report_proof_key() : '';
        $held = get_option('wpc_szr_since', []);
        $now = time();
        if (!is_array($held) || (string) ($held['k'] ?? '') !== $key || empty($held['at'])) {
            update_option('wpc_szr_since', ['k' => $key, 'at' => $now], false);
            return true;
        }
        $proof = defined('WPC_SIZED_REPORT_PROOF_OPTION') ? get_option(WPC_SIZED_REPORT_PROOF_OPTION, []) : [];
        if (is_array($proof) && (string) ($proof['k'] ?? '') === $key && !empty($proof['at']) && defined('WPC_SIZED_REPORT_PROOF_DAYS')) {
            $expired = (int) $proof['at'] + WPC_SIZED_REPORT_PROOF_DAYS * DAY_IN_SECONDS;
            if ($now > $expired && (int) $held['at'] < $expired) {
                update_option('wpc_szr_since', ['k' => $key, 'at' => $now], false);
                return true;
            }
        }
        return $now - (int) $held['at'] <= DAY_IN_SECONDS;
    }
}

if (!function_exists('wpc_sized_report_state')) {
    
    function wpc_sized_report_state()
    {
        $reason = wpc_sized_report_unarmed_reason();
        if ($reason !== '') {
            return $reason;
        }
        if (function_exists('wpc_sized_report_proven') && wpc_sized_report_proven()) {
            return '';
        }
        return wpc_sized_report_grace_open() ? 'awaiting_proof' : 'grace_expired';
    }
}

if (!function_exists('wpc_sized_report_armed')) {
    
    function wpc_sized_report_armed()
    {
        $state = wpc_sized_report_state();
        return $state === '' || $state === 'awaiting_proof';
    }
}

if (!function_exists('wpc_sized_report_arm_settle')) {
    






    function wpc_sized_report_arm_settle()
    {
        if (wpc_sized_report_unarmed_reason() !== '' || !function_exists('wpc_sized_report_proof_key')) {
            return false;
        }
        $key = wpc_sized_report_proof_key();
        if ($key === '' || (string) get_option('wpc_szr_armed', '') === $key) {
            return false;
        }
        update_option('wpc_szr_armed', $key, false);
        $purged = false;
        if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
            try {
                wps_ic_cache::removeHtmlCacheFiles('all', '', '', 'soft');
                $purged = true;
            } catch (\Throwable $e) {
            }
        }
        if (!$purged) {
            delete_option('wpc_szr_armed');
            return false;
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('sized-report-armed', '', '', ['k' => $key]);
        }
        return true;
    }
}

if (!function_exists('wpc_encode_on_view_formats_off')) {
    function wpc_encode_on_view_formats_off($reason)
    {
        if (!in_array((string) $reason, ['upload', 'bulk'], true) || !wpc_encode_on_view_on() || !function_exists('wpc_setting_chosen')
            || !function_exists('wpc_policy_cohort') || wpc_policy_cohort('eov_formats_off') !== 1) {
            return false;
        }
        foreach (['wpc_optimization_mode', 'on-upload'] as $key) {
            if (wpc_setting_chosen($key)) {
                return false;
            }
        }
        if (function_exists('wpc_encode_on_view_format_now') && wpc_encode_on_view_format_now() === 'off') {
            return false;
        }
        return function_exists('wpc_sized_report_proven') && wpc_sized_report_proven() && (bool) get_option('wpc_v2_direct_entry_healthy', false);
    }
}

if (!function_exists('wpc_image_src_is_attachment_file')) {
    function wpc_image_src_is_attachment_file($src, $attachment_id, $meta = null)
    {
        $attachment_id = (int) $attachment_id;
        $src = html_entity_decode((string) $src, ENT_QUOTES);
        if ($attachment_id <= 0 || $src === '') {
            return false;
        }
        if (preg_match('~/u:(https?://[^?#\s]+)~', $src, $wrapped)) {
            $src = $wrapped[1];
        }
        $path = (string) parse_url(preg_replace('/[?#].*$/', '', $src), PHP_URL_PATH);
        if ($path === '') {
            return false;
        }
        if ($meta === null) {
            $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($attachment_id) : false;
        }
        if (!is_array($meta) || empty($meta['file'])) {
            return false;
        }
        $stem = static function ($file) {
            return (string) preg_replace('/(?:\.(?:jpe?g|png|gif|webp|avif|bmp|tiff?|svg))+$/i', '', (string) $file);
        };
        $dir = dirname((string) $meta['file']);
        $dir = ($dir === '.' || $dir === '') ? '' : trim($dir, '/') . '/';
        $upload = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        $basePath = !empty($upload['baseurl']) ? rtrim((string) parse_url((string) $upload['baseurl'], PHP_URL_PATH), '/') : '';
        $relative = ($basePath !== '' && strpos($path, $basePath . '/') === 0) ? substr($path, strlen($basePath) + 1) : '';
        $candidate = $stem($relative !== '' ? $relative : basename($path));
        $own = [$stem($meta['file'])];
        if (!empty($meta['original_image'])) {
            $own[] = $dir . $stem($meta['original_image']);
        }
        foreach ((isset($meta['sizes']) && is_array($meta['sizes'])) ? $meta['sizes'] : [] as $size) {
            if (!is_array($size)) {
                continue;
            }
            if (!empty($size['file'])) {
                $own[] = $dir . $stem($size['file']);
            }
            foreach ((isset($size['sources']) && is_array($size['sources'])) ? $size['sources'] : [] as $source) {
                if (is_array($source) && !empty($source['file'])) {
                    $own[] = $dir . $stem($source['file']);
                }
            }
        }
        foreach ((isset($meta['sources']) && is_array($meta['sources'])) ? $meta['sources'] : [] as $source) {
            if (is_array($source) && !empty($source['file'])) {
                $own[] = $dir . $stem($source['file']);
            }
        }
        $backups = function_exists('get_post_meta') ? get_post_meta($attachment_id, '_wp_attachment_backup_sizes', true) : [];
        foreach (is_array($backups) ? $backups : [] as $backup) {
            if (is_array($backup) && !empty($backup['file'])) {
                $own[] = $dir . $stem($backup['file']);
            }
        }
        if ($relative === '') {
            $own = array_map('basename', $own);
        }
        if (in_array($candidate, $own, true)) {
            return true;
        }
        $mainStem = (string) preg_replace('/-scaled$/', '', $stem($relative !== '' ? $meta['file'] : basename((string) $meta['file'])));
        $originalStem = !empty($meta['original_image']) ? $stem($relative !== '' ? $dir . $meta['original_image'] : $meta['original_image']) : '';
        foreach (array_unique(array_filter([$mainStem, $originalStem])) as $base) {
            if (strlen($candidate) <= strlen($base) || strpos($candidate, $base) !== 0) {
                continue;
            }
            $rest = substr($candidate, strlen($base));
            if (preg_match('/^-(\d+)w$/', $rest)) {
                return true;
            }
            if (preg_match('/^-(\d+)x(\d+)$/', $rest, $box)) {
                $mw = isset($meta['width']) ? (int) $meta['width'] : 0;
                $mh = isset($meta['height']) ? (int) $meta['height'] : 0;
                $w = (int) $box[1];
                $h = (int) $box[2];
                if ($mw > 0 && $mh > 0 && $w > 0 && $h > 0
                    && (abs($h - $w * $mh / $mw) <= 1.5 || abs($w - $h * $mw / $mh) <= 1.5)) {
                    return true;
                }
            }
        }
        return false;
    }
}

if (!function_exists('wpc_image_attachment_for')) {
    function wpc_image_attachment_for($src, $class = '')
    {
        if (!preg_match('/\bwp-image-(\d+)\b/', (string) $class, $id) || (int) $id[1] <= 0) {
            return 0;
        }
        if (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_attach_match') === 1) {
            return (int) $id[1];
        }
        $named = trim(html_entity_decode((string) $src, ENT_QUOTES));
        if ($named === '' || $named[0] === '#' || preg_match('/^(?:data|about|blob):/i', $named)) {
            return (int) $id[1];
        }
        return wpc_image_src_is_attachment_file($named, (int) $id[1]) ? (int) $id[1] : 0;
    }
}

if (!function_exists('wpc_avif_switch')) {
    function wpc_avif_switch($kill)
    {
        return !(function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort($kill) === 1);
    }
}

if (!function_exists('wpc_ladder_rung_width')) {
    function wpc_ladder_rung_width($descriptor, $url) {
        if (preg_match('/^\s*(\d+)w\s*$/', (string) $descriptor, $dm)) return (int) $dm[1];
        return preg_match('/-(\d+)x\d+\.\w+$/', preg_replace('/[?#].*$/', '', (string) $url), $um) ? (int) $um[1] : 0;
    }
}

if (!function_exists('wpc_avif_rung_width')) {
    function wpc_avif_rung_width($descriptor, $url) {
        return wpc_ladder_rung_width($descriptor, $url);
    }
}

if (!function_exists('wpc_ladder_gaps')) {
    function wpc_ladder_gaps(array $need, array $have, $kill = '') {
        if ($kill !== '' && !wpc_avif_switch($kill)) return [];
        $gaps = [];
        foreach ($need as $w) {
            $w = (int) $w;
            $covered = false;
            foreach ($have as $h) {
                if ($w > 0 && (int) $h >= $w) { $covered = true; break; }
            }
            if (!$covered) $gaps[] = $w;
        }
        return $gaps;
    }
}

if (!function_exists('wpc_avif_ladder_gaps')) {
    function wpc_avif_ladder_gaps(array $need, array $have) {
        return wpc_ladder_gaps($need, $have, 'off_avif_disk_only');
    }
}

if (!function_exists('wpc_avif_ask_class_listed')) {
    function wpc_avif_ask_class_listed($tag)
    {
        return preg_match('/\b(alignfull|alignwide|wp-block-cover|elementor|brz-|brxe-|et_pb)\b/i', (string) $tag) === 1;
    }
}

if (!function_exists('wpc_picture_why')) {
    function wpc_picture_why($code = '', $n = 1)
    {
        static $counts = [];
        static $codes = ['no-attachment', 'not-optimized', 'no-variants', 'hard-crop', 'crop-offered', 'skip-img', 'svg-gif-ico', 'class-list', 'picture-off', 'ceiling-off', 'no-source', 'css-parent'];
        if ($code === 'reset') {
            $counts = [];
            return [];
        }
        if ($code !== '' && in_array($code, $codes, true)) {
            $counts[$code] = min(9999, (isset($counts[$code]) ? $counts[$code] : 0) + max(1, (int) $n));
        }
        return $counts;
    }
}







if (!function_exists('wpc_url_is_low_value')) {
    




    function wpc_url_is_low_value($wpc_url, $lookupPost = true)
    {
        $wpc_url = (string) $wpc_url;
        if ($wpc_url === '') {
            return false;
        }
        static $wpc_seen = [];
        $wpc_memo = ($lookupPost ? '1|' : '0|') . $wpc_url;
        if (isset($wpc_seen[$wpc_memo])) {
            return $wpc_seen[$wpc_memo];
        }
        $wpc_low = false;
        $wpc_path = (string) parse_url($wpc_url, PHP_URL_PATH);
        $wpc_qs   = (string) parse_url($wpc_url, PHP_URL_QUERY);
        if ($wpc_path !== '' && preg_match('#/(?:feed|embed|trackback)/?$#i', $wpc_path)) {
            $wpc_low = true;
        }
        
        
        
        
        
        
        
        
        
        
        
        if (!$wpc_low && $wpc_path !== ''
            && preg_match('/\.(?:pdf|zip|rar|7z|tar|gz|tgz'
                . '|jpe?g|png|gif|webp|avif|svg|ico|bmp|tiff?'
                . '|mp4|webm|mov|avi|mkv|mp3|wav|ogg|m4a'
                . '|css|js|mjs|map|woff2?|ttf|otf|eot'
                . '|docx?|xlsx?|pptx?|csv|rtf|psd|ai|eps)$/i', $wpc_path)) {
            $wpc_low = true;
        }
        
        
        
        
        if (!$wpc_low && $wpc_path !== '' && preg_match('#(?:^|/)graphql/?$#i', $wpc_path)) {
            $wpc_low = true;
        }
        if (!$wpc_low && $wpc_path !== ''
            && preg_match('#(?:^|/)wp-(?:admin|json|content|includes)/'
                . '|(?:^|/)(?:wp-login|wp-cron|wp-signup|wp-activate|wp-trackback|wp-comments-post|xmlrpc)\.php$'
                . '|\.(?:xml|txt|json)$#i', $wpc_path)) {
            $wpc_low = true;
        }
        if (!$wpc_low && $wpc_qs !== '') {
            parse_str($wpc_qs, $wpc_q);
            
            
            if (isset($wpc_q['s']) || isset($wpc_q['attachment_id']) || !empty($wpc_q['feed']) || isset($wpc_q['rest_route'])) {
                $wpc_low = true;
            }
        }
        if (!$wpc_low && $lookupPost && function_exists('url_to_postid') && function_exists('get_post_type')) {
            $wpc_pid = (int) url_to_postid($wpc_url);
            if ($wpc_pid > 0 && get_post_type($wpc_pid) === 'attachment') {
                $wpc_low = true;
            }
        }
        $wpc_low = (bool) (function_exists('apply_filters') ? apply_filters('wpc_url_low_value', $wpc_low, $wpc_url) : $wpc_low);
        if (count($wpc_seen) > 500) {
            $wpc_seen = [];
        }
        return $wpc_seen[$wpc_memo] = $wpc_low;
    }
}

if (!function_exists('wpc_request_is_not_page')) {
    











    function wpc_request_is_not_page()
    {
        if ((defined('REST_REQUEST') && REST_REQUEST) || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)
            || (defined('DOING_CRON') && DOING_CRON) || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
            return true;
        }
        if (function_exists('headers_list')) {
            foreach ((array) headers_list() as $header) {
                if (stripos((string) $header, 'content-type:') === 0) {
                    return stripos((string) $header, 'text/html') === false;
                }
            }
        }
        $requestUrl = class_exists('wps_ic_url_key') ? (string) wps_ic_url_key::requestUrl()
            : (isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '') . (isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '');
        if ($requestUrl !== '' && wpc_url_is_low_value('https://' . preg_replace('#^https?://#i', '', $requestUrl), false)) {
            return true;
        }
        return function_exists('did_action') && did_action('template_redirect') && wpc_is_low_value_page();
    }
}


if (!function_exists('wpc_used_css_provenance_twin')) {
    function wpc_used_css_provenance_twin($dir, $current_template)
    {
        try {
            if (!apply_filters('wpc_used_css_provenance_twin', true) || !function_exists('wpc_compute_tpl_key')
                || empty($GLOBALS['wp_styles']) || empty($GLOBALS['wp_styles']->done)) {
                return '';
            }
            $template_file = rtrim((string) $dir, '/') . '/used_tpl.txt';
            $stored_template = @is_readable($template_file) ? trim((string) @file_get_contents($template_file)) : '';
            if ($stored_template === '' || $stored_template === trim((string) $current_template)
                || (function_exists('wpc_used_css_key_valid') && !wpc_used_css_key_valid($stored_template))) {
                return '';
            }
            $match = trim((string) wpc_compute_tpl_key()) === $stored_template ? 'now' : '';
            foreach ((array) apply_filters('wpc_tpl_twin_handles', ['wp-emoji-styles']) as $handle) {
                if ($match !== '' || !is_string($handle) || $handle === '') {
                    continue;
                }
                $registered = isset($GLOBALS['wp_styles']->registered[$handle]) ? $GLOBALS['wp_styles']->registered[$handle] : null;
                if ($registered && !empty($registered->src)) {
                    continue;
                }
                if (trim((string) wpc_compute_tpl_key($handle)) === $stored_template) {
                    $match = $handle;
                }
            }
            if ($match === '') {
                return '';
            }
            if (function_exists('wpc_render_belt_note')) {
                wpc_render_belt_note('used-css-provenance-twin', [
                    'used_tpl' => substr($stored_template, 0, 24),
                    'cur_tpl'  => substr(trim((string) $current_template), 0, 24),
                    'via'      => substr($match, 0, 32),
                ]);
            }
            return $stored_template;
        } catch (\Throwable $e) {
            return '';
        }
    }
}






if (!function_exists('wpc_fonts_htaccess_body')) {
    function wpc_fonts_htaccess_body($wpc_deny_php = true)
    {
        $wpc_cache = "<IfModule mod_headers.c>\n<FilesMatch \"\\.(css|woff2?|ttf)$\">\nHeader set Cache-Control \"public, max-age=31536000, immutable\"\n</FilesMatch>\n</IfModule>\n";
        if (!$wpc_deny_php) {
            return $wpc_cache;
        }
        return $wpc_cache . '<FilesMatch "(?i)\.(php[0-9]*|phtml|phar)(\.|$)">' . "\n"
            . "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\nOrder Allow,Deny\nDeny from all\n</IfModule>\n"
            . "</FilesMatch>\n";
    }

    function wpc_fonts_htaccess_ensure($wpc_dir)
    {
        $wpc_dir = rtrim((string) $wpc_dir, '/');
        if ($wpc_dir === '' || !@is_dir($wpc_dir)) {
            return false;
        }
        $wpc_deny_php = defined('WPS_IC_FONTS_DIR') && $wpc_dir === rtrim(WPS_IC_FONTS_DIR, '/');
        $wpc_body = wpc_fonts_htaccess_body($wpc_deny_php);
        $wpc_file = $wpc_dir . '/.htaccess';
        if (strpos((string) @file_get_contents($wpc_file), $wpc_body) !== false) {
            return true;
        }
        $wpc_cache = wpc_fonts_htaccess_body(false);
        list($wpc_ok) = wpc_fs_update($wpc_file, static function ($wpc_current) use ($wpc_body, $wpc_cache) {
            if (strpos($wpc_current, $wpc_body) !== false) {
                return null;
            }
            $wpc_current = str_replace($wpc_cache, '', $wpc_current);
            return $wpc_current . ($wpc_current === '' || substr($wpc_current, -1) === "\n" ? '' : "\n") . $wpc_body;
        });
        return $wpc_ok;
    }

    






    function wpc_fonts_htaccess_ensure_all()
    {
        $dirs = [];
        if (defined('WPS_IC_FONTS_DIR')) {
            $dirs[] = WPS_IC_FONTS_DIR;
        }
        if (function_exists('wp_get_upload_dir')) {
            $uploads = wp_get_upload_dir();
            if (!empty($uploads['basedir'])) {
                $dirs[] = rtrim((string) $uploads['basedir'], '/') . '/elementor/google-fonts';
            }
        }
        foreach ($dirs as $dir) {
            wpc_fonts_htaccess_ensure($dir);
        }
    }
}
















if (!function_exists('wpc_font_carrier_file')) {
    function wpc_font_carrier_file()
    {
        
        
        
        
        
        try {
            if (function_exists('wp_upload_dir')) {
                $upload_dir = wp_upload_dir(null, false);
                if (empty($upload_dir['error']) && !empty($upload_dir['basedir'])) {
                    $assets_dir = rtrim($upload_dir['basedir'], '/') . '/wpc-assets/';
                    $carrier_path = $assets_dir . 'font-carrier.css';
                    if (!@is_file($carrier_path) && defined('WPS_IC_CACHE')
                        && @is_file(WPS_IC_CACHE . 'font-carrier.css')) {
                        if (!is_dir($assets_dir)) {
                            @mkdir($assets_dir, 0755, true);
                        }
                        @copy(WPS_IC_CACHE . 'font-carrier.css', $carrier_path);
                    }
                    if (is_dir($assets_dir)) {
                        return $carrier_path;
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        return defined('WPS_IC_CACHE') ? WPS_IC_CACHE . 'font-carrier.css' : '';
    }
}

if (!function_exists('wpc_font_carrier_key')) {
    function wpc_font_carrier_key($block)
    {
        $fam = preg_match('/font-family\s*:\s*["\']?([^"\';}]+)/i', $block, $m)
            ? strtolower(trim($m[1], " \t\"'")) : '';
        if ($fam === '') { return ''; }
        $w = preg_match('/font-weight\s*:\s*([^;}]+)/i', $block, $m2) ? strtolower(trim($m2[1])) : '400';
        $s = preg_match('/font-style\s*:\s*(italic|oblique)/i', $block) ? 'i' : 'n';
        $r = preg_match('/unicode-range\s*:\s*([^;}]+)/i', $block, $m3) ? strtolower(trim($m3[1])) : '';
        return $fam . '|' . $w . '|' . $s . '|' . substr(md5($r), 0, 8);
    }
}








if (!function_exists('wpc_font_carrier_host_allowed')) {
    function wpc_font_carrier_host_allowed($url)
    {
        $h = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
        if ($h === '') { return true; }
        static $ok = null;
        if ($ok === null) {
            $ok = [];
            if (function_exists('home_url')) {
                $ok[strtolower((string) parse_url(home_url('/'), PHP_URL_HOST))] = 1;
            }
            if (function_exists('get_option')) {
                foreach (['ic_custom_cname', 'ic_cdn_zone_name'] as $k) {
                    $v = strtolower(trim((string) get_option($k)));
                    if ($v !== '') { $ok[$v] = 1; }
                }
            }
            unset($ok['']);
        }
        if (isset($ok[$h]) || substr($h, -10) === '.zapwp.com') { return true; }
        if (isset($ok['www.' . $h]) || (strpos($h, 'www.') === 0 && isset($ok[substr($h, 4)]))) { return true; }
        return (bool) apply_filters('wpc_font_carrier_thirdparty', false, $h);
    }
}
if (!function_exists('wpc_font_carrier_drop_foreign_faces')) {
    function wpc_font_carrier_drop_foreign_faces($css)
    {
        if (!is_string($css) || $css === '' || stripos($css, 'url(') === false) { return $css; }
        $dropped = 0;
        $out = preg_replace_callback('/@font-face\s*\{[^{}]*\}/is', function ($m) use (&$dropped) {
            if (preg_match_all('/url\(\s*["\']?(https?:\/\/[^)"\'\s]+)/i', $m[0], $u)) {
                foreach ($u[1] as $one) {
                    if (!wpc_font_carrier_host_allowed($one)) {
                        $dropped++;
                        if (preg_match('/font-family\s*:\s*["\']?([^"\';}]+)/i', $m[0], $f)) {
                            $GLOBALS['wpc_dropped_third_party_font_families'][strtolower(trim($f[1]))] = 1;
                        }
                        return '';
                    }
                }
            }
            return $m[0];
        }, $css);
        if (!is_string($out)) { return $css; }
        
        
        
        if ($dropped > 0 && function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('font-carrier-thirdparty-dropped', ['n' => $dropped], true);
        }
        return $out;
    }
}

if (!function_exists('wpc_font_carrier_record')) {
    function wpc_font_carrier_record($css)
    {
        try {
            if (!is_string($css) || $css === '' || stripos($css, '@font-face') === false) { return false; }
            if (function_exists('wpc_font_carrier_drop_foreign_faces')) {
                $css = wpc_font_carrier_drop_foreign_faces($css);
                if (!is_string($css) || stripos($css, '@font-face') === false) { return false; }
            }
            $file = wpc_font_carrier_file();
            if ($file === '') { return false; }
            if (!apply_filters('wpc_font_carrier_record', true)) { return false; }
            if (!preg_match_all('/@font-face\s*\{[^{}]*\}/is', $css, $m)) { return false; }
            $have = @is_readable($file) ? (string) @file_get_contents($file) : '';
            $seen = [];
            if ($have !== '' && preg_match_all('/@font-face\s*\{[^{}]*\}/is', $have, $hm)) {
                foreach ($hm[0] as $hb) {
                    $k = wpc_font_carrier_key($hb);
                    if ($k !== '') { $seen[$k] = $hb; }
                }
            }
            $added = 0;
            $cap = (int) apply_filters('wpc_font_carrier_cap', 98304);
            foreach ($m[0] as $blk) {
                $k = wpc_font_carrier_key($blk);
                if ($k === '' || isset($seen[$k])) { continue; }
                $seen[$k] = $blk;
                $added++;
            }
            if ($added === 0) { return false; }
            $out = '';
            foreach ($seen as $blk) {
                if (strlen($out) + strlen($blk) > $cap) {
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('font-carrier-capped', '', '', ['cap' => $cap]);
                    }
                    break;
                }
                $out .= $blk;
            }
            if ($out === '') { return false; }
            if (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_heal_css_host_twin')) {
                $healed = (string) wps_cdn_rewrite::wpc_heal_css_host_twin($out);
                
                
                if ($healed !== $out && function_exists('wpc_render_belt_note')) {
                    wpc_render_belt_note('font-carrier-host-healed', $healed === '' ? ['record' => 1, 'emptied' => 1] : ['record' => 1], true);
                }
                $out = $healed;
                if ($out === '') { return false; }
            }
            $tmp = $file . '.tmp' . wpc_tmp_token();
            if (wpc_fs_put($tmp, $out, LOCK_EX) === false) { return false; }
            if (!@rename($tmp, $file)) { @unlink($tmp); return false; }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('font-carrier-recorded', '', '', ['added' => $added, 'bytes' => strlen($out)]);
            }
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('wpc_font_carrier_is_needed')) {
    function wpc_font_carrier_is_needed()
    {
        if (is_admin()
            || (function_exists('wp_doing_ajax') && wp_doing_ajax())
            || (defined('REST_REQUEST') && REST_REQUEST)
            || (function_exists('is_feed') && is_feed())) {
            return false;
        }
        
        
        
        
        
        
        return (bool) apply_filters('wpc_font_carrier_force', true);
    }
}

if (!function_exists('wpc_font_preload_postpaint_tag')) {
    











    function wpc_font_preload_postpaint_tag($entries, $marker = '')
    {
        if (!apply_filters('wpc_font_preload_postpaint', true)) {
            return '';
        }
        $list = [];
        $delivery = null;
        foreach ((array) $entries as $e) {
            $u = is_array($e) ? (string) ($e[0] ?? '') : (string) $e;
            $t = is_array($e) && !empty($e[1]) ? (string) $e[1] : 'font/woff2';
            
            
            
            
            
            $f = is_array($e) && !empty($e[2]) ? strtolower(trim((string) $e[2], " \t\"'")) : '';
            if ($u === '') { continue; }
            $u = html_entity_decode($u, ENT_QUOTES);
            if (class_exists('wps_ic_fonts') && wps_ic_fonts::fontFileMissing($u, 'preload')) { continue; }
            if (class_exists('wps_cdn_rewrite')) {
                $delivery = $delivery ?? wps_cdn_rewrite::font_delivery_policy();
                $u = wps_cdn_rewrite::font_delivery_url($u, '', $delivery, $f === '' ? null : wpc_css_is_icon_font($f));
            }
            if (stripos($u, 'http') !== 0) { continue; }
            $list[$u] = $f !== '' ? [$u, $t, $f] : [$u, $t];
        }
        if (!$list) { return ''; }
        $json = wp_json_encode(array_values(array_slice($list, 0, 6)), JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || $json === '') { return ''; }
        $json = str_replace('</', '<\/', $json);
        
        
        
        
        
        $mk = $marker !== '' ? ' data-wpc-fpm="' . esc_attr($marker) . '"' : '';
        
        
        
        
        
        
        
        $delay_engine_on = false;
        try {
            if (class_exists('wps_ic_js_delay_v3') && function_exists('get_option') && defined('WPS_IC_SETTINGS')
                && is_callable(['wps_ic_js_delay_v3', 'wpc_delay_master_on'])) {
                $delay_engine_on = (bool) wps_ic_js_delay_v3::wpc_delay_master_on(function_exists('wpc_levered_settings') ? wpc_levered_settings(get_option(WPS_IC_SETTINGS)) : get_option(WPS_IC_SETTINGS));
            }
        } catch (\Throwable $e) {
            $delay_engine_on = false;
        }
        $warm_script = 'var g=function(){window.__wpcFPB=window.__wpcFPB||{};'
            . 'var used=null,uf=function(f){if(used===null){used={};try{var els=document.querySelectorAll("body *"),n=0;for(var k=0;k<els.length&&n<400;k++){var r=els[k].getBoundingClientRect();if(!r.width||r.top>innerHeight*2)continue;n++;var ff=getComputedStyle(els[k]).fontFamily.split(",")[0].replace(/["\']/g,"").trim().toLowerCase();if(ff)used[ff]=1}}catch(x){used=false}}return used===false||!f||!!used[f]};'
            . 'for(var i=0;i<u.length;i++){if(window.__wpcFPB[u[i][0]])continue;if(!uf(u[i][2]))continue;window.__wpcFPB[u[i][0]]=1;'
            . 'var l=document.createElement("link");l.rel="preload";l.as="font";l.type=u[i][1];'
            . 'l.crossOrigin="anonymous";l.href=u[i][0];document.head.appendChild(l)}};';
        if ($delay_engine_on) {
            
            
            return '<script data-nodefer="1" data-wpc-fpb="1"' . $mk . '>(function(){var u=' . $json . ';'
                . $warm_script
                . 'var hu=0,hf=function(){if(!hu){hu=1;setTimeout(g,50)}};'
                . '["pointerdown","keydown","touchstart","wheel","scroll","mousemove"].forEach(function(e){window.addEventListener(e,hf,{once:true,passive:true,capture:true})});'
                . '})();</script>';
        }
        
        
        return '<script data-nodefer="1" data-wpc-fpb="1"' . $mk . '>(function(){var u=' . $json . ';'
            . $warm_script
            . 'requestAnimationFrame(function(){setTimeout(function(){g()},0)})})();</script>';
    }
}

if (!function_exists('wpc_unify_fallback_face_locals')) {
    











    function wpc_unify_fallback_face_locals($css)
    {
        if (!is_string($css) || $css === '' || stripos($css, 'Fallback') === false) {
            return is_string($css) ? $css : '';
        }
        if (!preg_match_all('/@font-face\s*\{[^{}]*\}/is', $css, $face_blocks)) {
            return $css;
        }
        $canonical_local = function ($name) {
            $plain = preg_replace('/(?:[ -](?:Bold|Italic|Light|Medium|Semibold|Regular|Oblique|Thin)(?:MT|PS)?)+$/i', '', trim($name));
            return ($plain === null || $plain === '') ? trim($name) : $plain;
        };
        $local_counts = [];
        foreach ($face_blocks[0] as $face_block) {
            if (!preg_match('/font-family\s*:\s*["\']?([^"\';}]+?)\s*["\']?\s*;/i', $face_block, $family_match)) {
                continue;
            }
            $family = trim($family_match[1]);
            if (substr(strtolower($family), -9) !== ' fallback') {
                continue;
            }
            if (!preg_match('/src\s*:\s*local\(\s*["\']?([^"\')]+?)["\']?\s*\)/i', $face_block, $local_match)) {
                continue;
            }
            $local_name = $canonical_local($local_match[1]);
            if ($local_name === '' || strcasecmp($local_name, 'Arial') === 0 || strcasecmp($local_name, 'Helvetica') === 0) {
                continue;
            }
            $family_key = strtolower($family);
            if (!isset($local_counts[$family_key])) {
                $local_counts[$family_key] = [];
            }
            if (!isset($local_counts[$family_key][$local_name])) {
                $local_counts[$family_key][$local_name] = 0;
            }
            $local_counts[$family_key][$local_name]++;
        }
        if (!$local_counts) {
            return $css;
        }
        $winning_locals = [];
        foreach ($local_counts as $family_key => $counts) {
            arsort($counts);
            $names = array_keys($counts);
            $winning_locals[$family_key] = $names[0];
        }
        
        
        
        
        
        
        $unifiedAway = 0;
        $unified_css = preg_replace_callback('/@font-face\s*\{[^{}]*\}/is', function ($face_match) use ($winning_locals, $canonical_local, &$unifiedAway) {
            $block = $face_match[0];
            if (!preg_match('/font-family\s*:\s*["\']?([^"\';}]+?)\s*["\']?\s*;/i', $block, $family_match_inner)) {
                return $block;
            }
            $family_key = strtolower(trim($family_match_inner[1]));
            if (!isset($winning_locals[$family_key])) {
                return $block;
            }
            if (!preg_match('/src\s*:\s*local\(\s*["\']?([^"\')]+?)["\']?\s*\)/i', $block, $local_name)) {
                return $block;
            }
            if (strcasecmp($canonical_local($local_name[1]), $winning_locals[$family_key]) === 0) {
                return $block;
            }
            $unifiedAway++;
            return '';
        }, $css);
        
        
        
        if (is_string($unified_css) && $unifiedAway > 0 && function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('fallback-faces-unified', ['dropped' => $unifiedAway], true);
        }
        return is_string($unified_css) ? $unified_css : $css;
    }
}

if (!function_exists('wpc_font_carrier_emit')) {
    function wpc_font_carrier_emit()
    {
        static $done = false;
        try {
            if ($done || !wpc_font_carrier_is_needed()) { return; }
            $done = true;
            if (function_exists('wpc_font_carrier_seed')) {
                wpc_font_carrier_seed();
            }
            $file = wpc_font_carrier_file();
            if ($file === '' || !@is_readable($file)) { return; }
            $css = (string) @file_get_contents($file);
            if ($css === '' || stripos($css, '@font-face') === false) { return; }
            if (function_exists('wpc_font_carrier_drop_foreign_faces')) {
                $css = (string) wpc_font_carrier_drop_foreign_faces($css);
                
                
                if ($css === '' || stripos($css, '@font-face') === false) {
                    if (function_exists('wpc_render_belt_note')) {
                        wpc_render_belt_note('font-carrier-skipped', ['why' => 'all-foreign'], true);
                    }
                    return;
                }
            }
            if (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_heal_css_host_twin')) {
                $healed = (string) wps_cdn_rewrite::wpc_heal_css_host_twin($css);
                
                
                if ($healed !== $css && function_exists('wpc_render_belt_note')) {
                    wpc_render_belt_note('font-carrier-host-healed', $healed === '' ? ['emit' => 1, 'emptied' => 1] : ['emit' => 1], true);
                }
                $css = $healed;
                if ($css === '') { return; }
            }
            
            
            
            if (strlen($css) > 16384) {
                $url_faces_css = preg_replace('/@font-face\s*\{[^{}]*data:[^{}]*\}/is', '', $css, -1, $dataFacesDropped);
                if (is_string($url_faces_css) && stripos($url_faces_css, '@font-face') !== false) {
                    $css = $url_faces_css;
                    
                    
                    if ($dataFacesDropped > 0 && function_exists('wpc_render_belt_note')) {
                        wpc_render_belt_note('font-carrier-trimmed', ['data_faces' => (int) $dataFacesDropped], true);
                    }
                }
            }
            
            
            $settings = (function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? get_option(WPS_IC_SETTINGS) : [];
            $font_display_off = (is_array($settings) && !empty($settings['font-display'])
                && strtolower((string) $settings['font-display']) === 'off')
                || (function_exists('wpc_font_display_site_kept') && wpc_font_display_site_kept(is_array($settings) && isset($settings['font-display']) ? $settings['font-display'] : ''));
            $css = (string) preg_replace_callback('/@font-face\s*\{[^{}]*\}/is', function ($m) use ($font_display_off) {
                if (stripos($m[0], 'font-display') !== false) { return $m[0]; }
                $icon = preg_match('/font-family\s*:\s*["\']?([^"\';}]+)/i', $m[0], $f)
                    && function_exists('wpc_css_is_icon_font') && wpc_css_is_icon_font($f[1]);
                if (!$icon && $font_display_off) { return $m[0]; }
                return preg_replace('/\{/', '{font-display:' . ($icon ? 'block' : 'swap') . ';', $m[0], 1);
            }, $css);
            if ($css === '' || $css === null) { return; }
            if (function_exists('wpc_unify_fallback_face_locals')) {
                $css = wpc_unify_fallback_face_locals($css);
            }
            
            
            
            
            echo "\n" . '<style id="wpc-font-carrier">' . $css . '</style>' . "\n";
            if (function_exists('wpc_cache_first_log') && !get_transient('wpc_fc602_log')) {
                set_transient('wpc_fc602_log', 1, 3600);
                wpc_cache_first_log('font-carrier-emitted', '', '', ['bytes' => strlen($css)]);
            }
        } catch (\Throwable $e) {
        }
    }
    if (function_exists('add_action')) {
        add_action('wp_head', 'wpc_font_carrier_emit', 2);
    }
}




























if (!function_exists('wpc_heal_changed_home_host')) {
    function wpc_heal_changed_home_host()
    {
        try {
            if (!function_exists('home_url') || !function_exists('get_option')
                || !function_exists('update_option') || !defined('WPS_IC_FONTS_DIR')) {
                return;
            }
            if (!apply_filters('wpc_host_heal', true)) {
                return;
            }
            $home_host = strtolower((string) parse_url((string) home_url('/'), PHP_URL_HOST));
            if ($home_host === '') {
                return;
            }
            $stamped_host = (string) get_option('wpc_home_host32', '');
            if ($stamped_host === $home_host) {
                return;
            }
            $host_changed = false;
            $reason = '';
            $known_hosts = get_option('wpc_home_hosts32', []);
            if (!is_array($known_hosts)) {
                $known_hosts = [];
            }
            if ($stamped_host !== '') {
                if (!in_array($home_host, $known_hosts, true)
                    && time() - (int) get_option('wpc_host_heal_ts32', 0) > 21600) {
                    $host_changed = true;
                    $reason = 'stamp:' . $stamped_host;
                }
            } elseif (!(function_exists('is_multisite') && is_multisite())) {
                $scan_files = [];
                $font_sheets = @glob(rtrim(WPS_IC_FONTS_DIR, '/') . '/*/*.css');
                if (is_array($font_sheets)) {
                    $scan_files = array_slice($font_sheets, 0, 40);
                }
                $carrier_file = function_exists('wpc_font_carrier_file') ? (string) wpc_font_carrier_file() : '';
                if ($carrier_file !== '' && @is_file($carrier_file)) {
                    $scan_files[] = $carrier_file;
                }
                foreach ($scan_files as $scan_file) {
                    $file_bytes = @file_get_contents($scan_file, false, null, 0, 262144);
                    if (!is_string($file_bytes) || $file_bytes === '') {
                        continue;
                    }
                    if (preg_match_all('~https?://([a-z0-9.\-]+)(?::\d+)?/[^"\')\s]*cache/wp-cio-fonts/~i', $file_bytes, $host_matches)) {
                        foreach ($host_matches[1] as $font_host) {
                            if (strtolower($font_host) !== $home_host) {
                                $host_changed = true;
                                $reason = 'bytes:' . strtolower($font_host);
                                break 2;
                            }
                        }
                    }
                }
            }
            if ($host_changed) {
                $deleted_count = 0;
                $fonts_root = rtrim(WPS_IC_FONTS_DIR, '/');
                $font_dirs = @glob($fonts_root . '/*', GLOB_ONLYDIR);
                foreach (is_array($font_dirs) ? $font_dirs : [] as $font_dir) {
                    if (@is_link($font_dir)) {
                        wpc_fs_remove_link($font_dir);
                        continue;
                    }
                    $dir_entries = @glob($font_dir . '/*');
                    foreach (is_array($dir_entries) ? $dir_entries : [] as $entry) {
                        if (is_file($entry) && @unlink($entry)) {
                            $deleted_count++;
                        }
                        if ($deleted_count > 4000) {
                            break 2;
                        }
                    }
                    @rmdir($font_dir);
                }
                $loose_entries = @glob($fonts_root . '/*');
                foreach (is_array($loose_entries) ? $loose_entries : [] as $loose_entry) {
                    if (is_file($loose_entry) && @unlink($loose_entry)) {
                        $deleted_count++;
                    }
                }
                if (defined('WPS_IC_CACHE') && @is_file(WPS_IC_CACHE . 'font-carrier.css')) {
                    @unlink(WPS_IC_CACHE . 'font-carrier.css');
                }
                if (function_exists('wpc_font_carrier_file')) {
                    $carrier_path = (string) wpc_font_carrier_file();
                    if ($carrier_path !== '' && @is_file($carrier_path)) {
                        @unlink($carrier_path);
                    }
                }
                if (defined('WPS_IC_CRITICAL')) {
                    $crit_files = @glob(rtrim(WPS_IC_CRITICAL, '/') . '/critical_*.css');
                    foreach (is_array($crit_files) ? $crit_files : [] as $crit_file) {
                        @unlink($crit_file);
                    }
                    $used_css_files = @glob(rtrim(WPS_IC_CRITICAL, '/') . '/used-css/*');
                    foreach (is_array($used_css_files) ? $used_css_files : [] as $used_css_file) {
                        if (is_file($used_css_file)) {
                            @unlink($used_css_file);
                        }
                    }
                }
                if (function_exists('wpc_crit_invalidate')) {
                    wpc_crit_invalidate('all', 'host-heal', 'stale');
                }
                if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'purgeAllCache')) {
                    wps_ic_cache::purgeAllCache();
                }
                update_option('wpc_host_heal_ts32', time(), false);
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('host-heal', $home_host, '', ['why' => $reason, 'files' => $deleted_count]);
                }
            }
            if (!in_array($home_host, $known_hosts, true)) {
                $known_hosts[] = $home_host;
                update_option('wpc_home_hosts32', array_slice($known_hosts, -8), false);
            }
            update_option('wpc_home_host32', $home_host, true);
        } catch (\Throwable $e) {
        }
    }
    if (function_exists('add_action')) {
        add_action('init', 'wpc_heal_changed_home_host', 99);
    }
}























if (!function_exists('wpc_purge_first_party')) {
    




    function wpc_purge_first_party(callable $purge)
    {
        $GLOBALS['wpc_purge_first_party_depth'] = (int) ($GLOBALS['wpc_purge_first_party_depth'] ?? 0) + 1;
        try {
            return $purge();
        } finally {
            $GLOBALS['wpc_purge_first_party_depth']--;
        }
    }
}

if (!function_exists('wpc_purge_is_first_party')) {
    function wpc_purge_is_first_party()
    {
        return !empty($GLOBALS['wpc_purge_first_party_depth']);
    }
}

if (!function_exists('wpc_purge_request_allowed')) {
    function wpc_purge_request_allowed($what = '')
    {
        if (wpc_purge_is_first_party()) {
            return true;
        }
        try {
            
            
            $action = isset($_REQUEST['action']) ? strtolower((string) $_REQUEST['action']) : '';
            if ($action === 'heartbeat') {
                return (bool) apply_filters('wpc_purge_allow_heartbeat', false, $what);
            }
            
            
            if ($action !== ''
                && strpos($action, 'wpc') !== 0
                && strpos($action, 'wps_ic') !== 0
                && strpos($action, 'ic_') !== 0) {
                return (bool) apply_filters('wpc_purge_allow_foreign_ajax', false, $what);
            }
            
            
            if (function_exists('did_action') && did_action('template_redirect')) {
                if ((function_exists('is_404') && is_404())
                    || (function_exists('wpc_is_low_value_page') && wpc_is_low_value_page())) {
                    return (bool) apply_filters('wpc_purge_allow_low_value', false, $what);
                }
            }
            return true;
        } catch (\Throwable $e) {
            return true;
        }
    }
}

if (!function_exists('wpc_log_purge_gate')) {
    function wpc_log_purge_gate($what)
    {
        if (!function_exists('wpc_cache_first_log')) {
            return;
        }
        $wpc_act = isset($_REQUEST['action']) ? substr((string) $_REQUEST['action'], 0, 40) : '';
        if ($wpc_act === '' && !empty($_SERVER['REQUEST_URI'])) {
            $wpc_act = substr((string) $_SERVER['REQUEST_URI'], 0, 60);
        }
        wpc_cache_first_log('purge-gated', '', '', ['what' => (string) $what, 'rf' => $wpc_act]);
    }
}






if (!function_exists('wpc_prune_pagespeed_logs')) {
    function wpc_prune_pagespeed_logs()
    {
        try {
            if (!defined('WPS_IC_LOG')) {
                return 0;
            }
            $wpc_keep = (int) apply_filters('wpc_pagespeed_log_keep_days', 14);
            if ($wpc_keep < 1) {
                return 0;
            }
            $wpc_cut = time() - ($wpc_keep * DAY_IN_SECONDS);
            $wpc_n   = 0;
            $wpc_cap = (int) apply_filters('wpc_pagespeed_log_prune_cap', 200);
            foreach ((array) @glob(rtrim(WPS_IC_LOG, '/') . '/pagespeed-log-*.txt') as $wpc_f) {
                if ($wpc_n >= $wpc_cap) {
                    break;
                }
                $wpc_mt = (int) @filemtime($wpc_f);
                if ($wpc_mt > 0 && $wpc_mt < $wpc_cut && @unlink($wpc_f)) {
                    $wpc_n++;
                }
            }
            if ($wpc_n > 0 && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('pagespeed-log-pruned', '', '', ['n' => $wpc_n, 'keep' => $wpc_keep]);
            }
            return $wpc_n;
        } catch (\Throwable $e) {
            return 0;
        }
    }
    if (function_exists('add_action')) {
        add_action('wpc_autopurge_sweep', 'wpc_prune_pagespeed_logs', 30);
    }
}





















if (!function_exists('wpc_used_css_provenance_ok')) {
    function wpc_used_css_provenance_ok($dir, $current_template)
    {
        try {
            if (!apply_filters('wpc_used_css_provenance_gate', true)) {
                return true;
            }
            $dir = (string) $dir;
            $current_template = trim((string) $current_template);
            if ($dir === '' || $current_template === '') {
                return true;
            }
            $template_file = rtrim($dir, '/') . '/used_tpl.txt';
            if (!@is_readable($template_file)) {
                return true;
            }
            $stored_template = trim((string) @file_get_contents($template_file));
            if ($stored_template === '' || $stored_template === $current_template) {
                return true;
            }
            
            
            
            
            if (function_exists('wpc_render_belt_note')) {
                wpc_render_belt_note('used-css-provenance-mismatch', [
                    'used_tpl' => substr($stored_template, 0, 24),
                    'cur_tpl'  => substr($current_template, 0, 24),
                ]);
            } elseif (function_exists('wpc_cache_first_log') && !get_transient('wpc_ucssprov_log')) {
                set_transient('wpc_ucssprov_log', 1, 600);
                wpc_cache_first_log('used-css-provenance-mismatch', '', '', [
                    'used_tpl' => substr($stored_template, 0, 24),
                    'cur_tpl'  => substr($current_template, 0, 24),
                ]);
            }
            return false;
        } catch (\Throwable $e) {
            return true;
        }
    }
}

















if (!function_exists('wpc_helper_layer_on')) {
    function wpc_helper_layer_on()
    {
        return apply_filters('wpc_helper_layer', true)
            && !(function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_helper_layer') === 1);
    }
}

if (!function_exists('wpc_helper_layer_exempt_ids')) {
    function wpc_helper_layer_exempt_ids()
    {
        return ['wpc-critical-css', 'wpc-header-css-slice', 'wpc-cv-containers', 'wpc-posts-pair', 'wpc-picture-css',
            'wpc-picture-inherit', 'wpc-picture-contract', 'wpc-picture-pct', 'wpc-modern-picture-css', 'wpc-nav-hover-guard',
            'wpc-slider-settle', 'wpc-swiper-preinit-guard', 'wpc-flatsome-grid-guard', 'wpc-lazy-thumb-bgfix', 'wpc-bgvideo-contain'];
    }
}

if (!function_exists('wpc_helper_layer_is_exempt')) {
    function wpc_helper_layer_is_exempt($id)
    {
        $id = strtolower((string) $id);
        return in_array($id, wpc_helper_layer_exempt_ids(), true) || preg_match('/^wpc-(?:cls|presc)-reserve(?![\w])/', $id) === 1;
    }
}

if (!function_exists('wpc_helper_layer_sets_layout')) {
    function wpc_helper_layer_sets_layout($css)
    {
        return (bool) preg_match('/(?<![\w-])(?:height|min-height|max-height|width|min-width|max-width|aspect-ratio|object-fit|object-position|background|background-color|color|display|position|top|right|bottom|left|inset|inset-[a-z-]+|margin|margin-[a-z-]+|padding|padding-[a-z-]+|overflow|overflow-[xy]|float|clip|clip-path|visibility|opacity|transform|fill|flex|flex-[a-z-]+|border|border-[a-z-]+|line-height|vertical-align|z-index)\s*:/i', (string) $css);
    }
}

if (!function_exists('wpc_helper_layer_split')) {
    function wpc_helper_layer_split($css)
    {
        $normal = '';
        $important = '';
        $length = strlen($css);
        $i = 0;
        while ($i < $length) {
            while ($i < $length && ctype_space($css[$i])) {
                $i++;
            }
            if ($i >= $length) {
                break;
            }
            $open = -1;
            $paren = 0;
            for ($j = $i; $j < $length; $j++) {
                $c = $css[$j];
                if ($c === '"' || $c === "'") {
                    for ($j++; $j < $length && $css[$j] !== $c; $j++) {
                        if ($css[$j] === '\\') {
                            $j++;
                        }
                    }
                } elseif ($c === '(') {
                    $paren++;
                } elseif ($c === ')') {
                    $paren--;
                } elseif ($paren === 0 && $c === ';') {
                    return null;
                } elseif ($paren === 0 && $c === '{') {
                    $open = $j;
                    break;
                }
            }
            if ($open < 0) {
                return null;
            }
            $depth = 1;
            $paren = 0;
            for ($j = $open + 1; $j < $length && $depth > 0; $j++) {
                $c = $css[$j];
                if ($c === '"' || $c === "'") {
                    for ($j++; $j < $length && $css[$j] !== $c; $j++) {
                        if ($css[$j] === '\\') {
                            $j++;
                        }
                    }
                } elseif ($c === '(') {
                    $paren++;
                } elseif ($c === ')') {
                    $paren--;
                } elseif ($paren === 0 && $c === '{') {
                    $depth++;
                } elseif ($paren === 0 && $c === '}') {
                    $depth--;
                }
            }
            if ($depth !== 0) {
                return null;
            }
            $prelude = trim(substr($css, $i, $open - $i));
            $body = substr($css, $open + 1, $j - $open - 2);
            $i = $j;
            if ($prelude === '') {
                return null;
            }
            if ($prelude[0] === '@') {
                if (preg_match('/^@(?:media|supports|container)\b/i', $prelude)) {
                    $inner = wpc_helper_layer_split($body);
                    if ($inner === null) {
                        return null;
                    }
                    $normal .= $inner[0] === '' ? '' : $prelude . '{' . $inner[0] . '}';
                    $important .= $inner[1] === '' ? '' : $prelude . '{' . $inner[1] . '}';
                } elseif (preg_match('/^@(?:-[a-z]+-)?keyframes\b|^@font-face\b/i', $prelude)) {
                    $normal .= $prelude . '{' . $body . '}';
                } else {
                    return null;
                }
                continue;
            }
            if (strpos($body, '{') !== false || strpos($body, '}') !== false) {
                return null;
            }
            $plain = [];
            $forced = [];
            $start = 0;
            $paren = 0;
            $size = strlen($body);
            for ($j = 0; $j <= $size; $j++) {
                $c = $j < $size ? $body[$j] : ';';
                if ($c === '"' || $c === "'") {
                    for ($j++; $j < $size && $body[$j] !== $c; $j++) {
                        if ($body[$j] === '\\') {
                            $j++;
                        }
                    }
                } elseif ($c === '(') {
                    $paren++;
                } elseif ($c === ')') {
                    $paren--;
                } elseif ($paren === 0 && $c === ';') {
                    $declaration = trim(substr($body, $start, $j - $start));
                    $start = $j + 1;
                    if ($declaration === '') {
                        continue;
                    }
                    if (preg_match('/!\s*important\s*$/i', $declaration)) {
                        $forced[] = $declaration;
                    } else {
                        $plain[] = $declaration;
                    }
                }
            }
            if ($plain) {
                $normal .= $prelude . '{' . implode(';', $plain) . '}';
            }
            if ($forced) {
                $important .= $prelude . '{' . implode(';', $forced) . '}';
            }
        }
        return [$normal, $important];
    }
}

if (!function_exists('wpc_helper_layer_pass')) {
    function wpc_helper_layer_pass($html)
    {
        if (!is_string($html) || $html === '' || strpos($html, 'id="wpc-layer-order"') !== false
            || !preg_match('/<head\b[^>]*>/i', $html, $head, PREG_OFFSET_CAPTURE)) {
            return $html;
        }
        $wrapped = 0;
        $out = preg_replace_callback(
            '~(?:<!--.*?-->|<script\b[^>]*>.*?</script\s*>|<template\b[^>]*>.*?</template\s*>|<textarea\b[^>]*>.*?</textarea\s*>)(*SKIP)(*F)|(<style\b([^>]*)>)(.*?)(</style\s*>)~is',
            function ($m) use (&$wrapped) {
                if (!preg_match('/\bid\s*=\s*(["\'])(wpc-[^"\']*)\1/i', $m[2], $id) || wpc_helper_layer_is_exempt($id[2])
                    || preg_match('/\btype\s*+=\s*+(?!["\']?text\/css\b)|\bmedia\s*=\s*["\']?not\s+all/i', $m[2])
                    || strpos($m[3], '@layer') !== false) {
                    return $m[0];
                }
                $normal = $m[3];
                $forced = '';
                if (stripos($m[3], 'important') !== false) {
                    $split = strpos($m[3], '/*') === false ? wpc_helper_layer_split($m[3]) : null;
                    if ($split === null) {
                        return $m[0];
                    }
                    list($normal, $forced) = $split;
                }
                if ($normal === '' || !wpc_helper_layer_sets_layout($normal)) {
                    return $m[0];
                }
                $wrapped++;
                return $m[1] . '@layer wpc-helpers{' . $normal . '}' . $forced . $m[4];
            },
            $html
        );
        if (!is_string($out) || $wrapped === 0) {
            return $html;
        }
        if (!preg_match('/<head\b[^>]*>/i', $out, $head, PREG_OFFSET_CAPTURE)) {
            return $html;
        }
        $at = $head[0][1] + strlen($head[0][0]);
        if (preg_match(
            '~(?:<!--.*?-->|<script\b[^>]*>.*?</script\s*>|<template\b[^>]*>.*?</template\s*>|<textarea\b[^>]*>.*?</textarea\s*>)(*SKIP)(*F)|<link\b[^>]*(?:\brel\s*=\s*["\']?[^>"\']*stylesheet|\bas\s*=\s*["\']?style)[^>]*>|<style\b(?:[^>]*\btype\s*=\s*["\']?wpc-stylesheet[^>]*>|[^>]*>(?=(?:(?!</style).)*(?:@layer|@import)))~is',
            $out,
            $block,
            PREG_OFFSET_CAPTURE,
            $at
        )) {
            $at = $block[0][1];
        }
        return substr($out, 0, $at) . '<style id="wpc-layer-order">@layer wpc-helpers;</style>' . substr($out, $at);
    }
}

if (!function_exists('wpc_body_background_rules')) {
    function wpc_body_background_rules($css, $nested = false)
    {
        $rules = [];
        $depth = 0;
        $start = 0;
        $prelude = '';
        $length = strlen($css);
        for ($i = 0; $i < $length; $i++) {
            if ($css[$i] === '"' || $css[$i] === "'") {
                $quote = $css[$i];
                for ($i++; $i < $length && $css[$i] !== $quote; $i++) {
                    if ($css[$i] === '\\') {
                        $i++;
                    }
                }
                continue;
            }
            if ($css[$i] === '{') {
                if ($depth === 0) {
                    $prelude = trim(substr($css, $start, $i - $start));
                    $start = $i + 1;
                }
                $depth++;
            } elseif ($css[$i] === '}' && $depth > 0) {
                $depth--;
                if ($depth > 0) {
                    continue;
                }
                $inner = substr($css, $start, $i - $start);
                $start = $i + 1;
                $prelude = trim(preg_replace('/^(?:@(?:import|charset|namespace)\b[^;]*;\s*)+/i', '', $prelude));
                if ($prelude !== '' && $prelude[0] === '@') {
                    $rules = array_merge($rules, wpc_body_background_rules($inner, $nested || !preg_match('/^@media\s+(?:only\s+)?all$/i', $prelude)));
                    continue;
                }
                if (!preg_match_all('/(?<![-\w])(background(?:-color)?)\s*:\s*([^;}]+)/i', $inner, $declared)) {
                    continue;
                }
                foreach (explode(',', $prelude) as $selector) {
                    $selector = trim($selector);
                    if (preg_match('/(?<![\w.#\[-])body(?![\w-])[^\s>+~]*$/i', $selector)) {
                        $rules[] = ['selector' => $selector, 'property' => strtolower((string) end($declared[1])),
                            'value' => trim(preg_replace('/!\s*important\s*$/i', '', (string) end($declared[2]))), 'nested' => $nested];
                    }
                }
            }
        }
        return $rules;
    }
}

if (!function_exists('wpc_body_winning_background')) {
    function wpc_body_winning_background($crit_css, $html)
    {
        $classes = [];
        if (preg_match('/<body\b[^>]*\bclass\s*=\s*(["\'])(.*?)\1/is', (string) $html, $body_tag)) {
            $classes = array_flip(preg_split('/\s+/', trim($body_tag[2]), -1, PREG_SPLIT_NO_EMPTY));
        }
        $blocks = [(string) $crit_css];
        if ($html !== '' && preg_match_all('~<style\b(?![^>]*\bid\s*=\s*["\']wpc-body-guard)[^>]*>(.*?)</style\s*>~is', $html, $styles)) {
            $blocks = array_merge($blocks, $styles[1]);
        }
        $best = '';
        $best_spec = -1;
        $unclassified = [];
        foreach ($blocks as $block) {
            $block = preg_replace('~/\*.*?\*/~s', '', (string) $block);
            if (!is_string($block) || stripos($block, 'body') === false) {
                continue;
            }
            foreach (wpc_body_background_rules($block) as $rule) {
                if (!preg_match('/^body((?:\.[\w-]+)*)$/i', $rule['selector'], $compound)) {
                    $unclassified[] = preg_replace('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', '#$1$1$2$2$3$3', strtolower(trim($rule['value'])));
                    continue;
                }
                $needed = array_filter(explode('.', $compound[1]), 'strlen');
                foreach ($needed as $class) {
                    if (!isset($classes[$class])) {
                        continue 2;
                    }
                }
                $value = $rule['value'];
                if ($rule['nested'] || $value === '' || preg_match('/url\(|gradient|[<>{}"\']/i', $value)
                    || ($rule['property'] === 'background' && preg_match('/\s/', preg_replace('/\([^()]*(?:\([^()]*\)[^()]*)*\)/', '', $value)))) {
                    return '';
                }
                if (count($needed) >= $best_spec) {
                    $best_spec = count($needed);
                    $best = $value;
                }
            }
        }
        if ($best_spec < 1 && isset($classes['custom-background'])) {
            return '';
        }
        foreach ($unclassified as $value) {
            if ($value !== preg_replace('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', '#$1$1$2$2$3$3', strtolower(trim($best)))) {
                return '';
            }
        }
        return $best;
    }
}

if (!function_exists('wpc_body_bg_class_yield_on')) {
    function wpc_body_bg_class_yield_on()
    {
        if (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_body_guard_bg') === 1) {
            return false;
        }
        return apply_filters('wpc_body_bg_class_yield', true) !== false;
    }
}

if (!function_exists('wpc_css_media_always')) {
    function wpc_css_media_always($query)
    {
        foreach (explode(',', (string) $query) as $branch) {
            if (preg_match('/^\s*(?:only\s+)?(?:all|screen)\s*$|^\s*not\s+print\s*$/i', $branch)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('wpc_css_flat_scan')) {
    function wpc_css_flat_scan(array &$rules, $css, $from, $to, $conditional, $level)
    {
        if ($level > 16) {
            return;
        }
        $depth = 0;
        $paren = 0;
        $start = $from;
        $prelude = '';
        $nested = false;
        $i = $from;
        while ($i < $to) {
            $i += strcspn($css, '"\'{};()/\\', $i, $to - $i);
            if ($i >= $to) {
                break;
            }
            $c = $css[$i];
            if ($c === '\\') {
                $i++;
            } elseif ($c === '"' || $c === "'") {
                for ($i++; $i < $to && $css[$i] !== $c; $i++) {
                    if ($css[$i] === '\\') {
                        $i++;
                    }
                }
            } elseif ($c === '/') {
                if ($i + 1 < $to && $css[$i + 1] === '*') {
                    $end = strpos($css, '*/', $i + 2);
                    $i = ($end === false || $end + 1 >= $to) ? $to : $end + 1;
                }
            } elseif ($c === '(') {
                $paren++;
            } elseif ($c === ')') {
                $paren = max(0, $paren - 1);
            } elseif ($c === ';') {
                if ($depth === 0 && $paren === 0) {
                    $start = $i + 1;
                }
            } elseif ($c === '{') {
                if ($depth === 0) {
                    $prelude = substr($css, $start, $i - $start);
                    $start = $i + 1;
                    $nested = false;
                } else {
                    $nested = true;
                }
                $paren = 0;
                $depth++;
            } elseif ($depth > 0) {
                $paren = 0;
                $depth--;
                if ($depth === 0) {
                    $prelude = trim($prelude);
                    if ($prelude !== '' && $prelude[0] === '@') {
                        if (preg_match('/^@layer\b/i', $prelude)) {
                            $nest = $conditional;
                        } elseif (preg_match('/^@media\b(.*)$/is', $prelude, $media)) {
                            $nest = $conditional || !wpc_css_media_always($media[1]);
                        } else {
                            $nest = true;
                        }
                        wpc_css_flat_scan($rules, $css, $start, $i, $nest, $level + 1);
                    } elseif ($nested) {
                        wpc_css_flat_scan($rules, $css, $start, $i, $conditional, $level + 1);
                    } else {
                        $rules[] = ['selector' => $prelude, 'body' => substr($css, $start, $i - $start), 'conditional' => $conditional];
                    }
                    $start = $i + 1;
                }
            }
            $i++;
        }
    }
}

if (!function_exists('wpc_css_flat_rules')) {
    function wpc_css_flat_rules($css, $conditional = false)
    {
        $rules = [];
        $css = (string) $css;
        wpc_css_flat_scan($rules, $css, 0, strlen($css), (bool) $conditional, 0);
        return $rules;
    }
}

if (!function_exists('wpc_body_class_background_outranks')) {
    function wpc_body_class_background_outranks($crit_css, $html, $background)
    {
        if (!preg_match('/<body\b[^>]*\bclass\s*=\s*(["\'])(.*?)\1/is', (string) $html, $body_tag)) {
            return false;
        }
        $classes = array_flip(preg_split('/\s+/', trim($body_tag[2]), -1, PREG_SPLIT_NO_EMPTY));
        $blocks = [[(string) $crit_css, false]];
        if (preg_match_all('~<style\b((?![^>]*\bid\s*=\s*["\']wpc-body-guard)[^>]*)>(.*?)</style\s*>~is', (string) $html, $styles, PREG_SET_ORDER)) {
            foreach ($styles as $style) {
                $media = preg_match('/\bmedia\s*=\s*(["\'])(.*?)\1/is', $style[1], $media_attr) && trim($media_attr[2]) !== ''
                    && !wpc_css_media_always($media_attr[2]);
                $blocks[] = [$style[2], $media];
            }
        }
        $norm = function ($v) {
            return preg_replace('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', '#$1$1$2$2$3$3', strtolower(trim(preg_replace('/!\s*important\s*$/i', '', (string) $v))));
        };
        $mine = $norm($background);
        foreach ($blocks as $block) {
            $block_css = (string) preg_replace('~/\*.*?\*/~s', '', (string) $block[0]);
            foreach (wpc_css_flat_rules($block_css, $block[1]) as $rule) {
                if ($rule['conditional']) {
                    continue;
                }
                if (!preg_match_all('/(?<![-\w])background(?:-color)?\s*:\s*([^;}]+)/i', $rule['body'], $declared)) {
                    continue;
                }
                foreach (explode(',', $rule['selector']) as $selector) {
                    if (!preg_match('/^\s*((?:\.[\w-]+)+)\s*$/', $selector, $compound)) {
                        continue;
                    }
                    foreach (array_filter(explode('.', $compound[1]), 'strlen') as $class) {
                        if (!isset($classes[$class])) {
                            continue 2;
                        }
                    }
                    if ($norm(end($declared[1])) !== $mine) {
                        return true;
                    }
                }
            }
        }
        return false;
    }
}

if (!function_exists('wpc_body_scope_guard_css')) {
    function wpc_body_scope_guard_css($crit_css = '', $used_css_on = true, $html = '')
    {
        try {
            if (!apply_filters('wpc_body_scope_guard', true)) {
                return '';
            }
            
            
            
            
            
            
            if (!$used_css_on) {
                return '';
            }
            $guard_css = '';
            $crit_position = '';
            if (is_string($crit_css) && $crit_css !== ''
                && preg_match_all('/(?<![\w.#\[-])body\s*\{([^{}]{0,600})\}/i', $crit_css, $body_rules)) {
                foreach ($body_rules[1] as $body_rule) {
                    if (preg_match('/(?<![-\w])position\s*:\s*(static|relative|absolute|fixed|sticky)/i', $body_rule, $position_match)) {
                        $crit_position = strtolower($position_match[1]);
                    }
                }
            }
            
            if (apply_filters('wpc_body_position_guard', true)) {
                $guard_css .= 'body{position:' . ($crit_position !== '' ? $crit_position : 'static') . '!important}';
            }
            
            
            $crit_background = '';
            if (function_exists('wpc_helper_layer_on') && wpc_helper_layer_on()) {
                $crit_background = wpc_body_winning_background((string) $crit_css, (string) $html);
            } elseif (is_string($crit_css) && $crit_css !== ''
                && preg_match_all('/(?<![\w.#\[-])body\s*\{([^{}]{0,600})\}/i', $crit_css, $background_rules)) {
                foreach ($background_rules[1] as $background_rule) {
                    if (preg_match('/background(?:-color)?\s*:\s*([^;!}]+)/i', $background_rule, $background_match)) {
                        $background_value = trim($background_match[1]);
                        if ($background_value !== '' && stripos($background_value, 'url(') === false) {
                            $crit_background = $background_value;
                        }
                    }
                }
            }
            if ($crit_background !== '' && wpc_body_bg_class_yield_on()
                && wpc_body_class_background_outranks((string) $crit_css, (string) $html, $crit_background)) {
                $crit_background = '';
            }
            $crit_background = (string) apply_filters('wpc_body_bg_guard', $crit_background, $crit_css);
            if ($crit_background !== '' && !preg_match('/[<>{}"\']/', $crit_background)) {
                $guard_css .= 'body{background-color:' . $crit_background . '!important}';
            }
            if ($guard_css === '') {
                return '';
            }
            return "\r\n" . '<style id="wpc-body-guard">' . $guard_css . '</style>';
        } catch (\Throwable $e) {
            return '';
        }
    }
}
















if (!function_exists('wpc_canon_is_same_host')) {
    function wpc_canon_is_same_host($url_a, $url_b)
    {
        $host_a = strtolower((string) parse_url((string) $url_a, PHP_URL_HOST));
        $host_b = strtolower((string) parse_url((string) $url_b, PHP_URL_HOST));
        if ($host_a === '' || $host_b === '') { return false; }
        $strip_www = function ($wpc_h) { return strpos($wpc_h, 'www.') === 0 ? substr($wpc_h, 4) : $wpc_h; };
        return $strip_www($host_a) === $strip_www($host_b);
    }
}

if (!function_exists('wpc_canonical_url')) {
    function wpc_canonical_url($url)
    {
        try {
            $url = trim((string) $url);
            if ($url === '' || !function_exists('get_option')) { return $url; }
            if (!apply_filters('wpc_canonical_loopback', true)) { return $url; }
            $canon_map = get_option('wpc_canon_map', []);
            if (is_array($canon_map)) {
                $map_key = md5($url);
                if (!empty($canon_map[$map_key]['u'])
                    && wpc_canon_is_same_host($url, $canon_map[$map_key]['u'])) {
                    return (string) $canon_map[$map_key]['u'];
                }
            }
            $path = (string) parse_url($url, PHP_URL_PATH);
            $query = (string) parse_url($url, PHP_URL_QUERY);
            
            
            if ($path === '' || $query !== '' || preg_match('/\.[A-Za-z0-9]{1,8}$/', $path)) {
                return $url;
            }
            if (!function_exists('user_trailingslashit')) { return $url; }
            $slashed_path = user_trailingslashit($path);
            if (!is_string($slashed_path) || $slashed_path === '' || $slashed_path === $path) { return $url; }
            return str_replace($path, $slashed_path, $url);
        } catch (\Throwable $e) {
            return (string) $url;
        }
    }
}

if (!function_exists('wpc_crit_pointer_key')) {
    


    function wpc_crit_pointer_key($pageUrl)
    {
        $u = trim((string) $pageUrl);
        if ($u === '') { return ''; }
        if (strpos($u, '://') === false) { $u = 'https://' . ltrim($u, '/'); }
        $host = strtolower((string) parse_url($u, PHP_URL_HOST));
        if (strpos($host, 'www.') === 0) { $host = substr($host, 4); }
        if ($host === '') { return ''; }
        $path = (string) parse_url($u, PHP_URL_PATH);
        if ($path === '') { $path = '/'; }
        if (strlen($path) > 1 && substr($path, -1) === '/') { $path = substr($path, 0, -1); }
        return $host . $path;
    }
}

if (!function_exists('wpc_is_public_ip')) {
    function wpc_is_public_ip($ip)
    {
        $ip = (string) $ip;
        if (!filter_var($ip, FILTER_VALIDATE_IP) || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (strpos($ip, ':') === false) {
            $long = ip2long($ip);
            if ($long === false) {
                return false;
            }
            foreach ([['0.0.0.0', 8], ['127.0.0.0', 8], ['100.64.0.0', 10], ['169.254.0.0', 16], ['192.0.0.0', 24], ['192.0.2.0', 24], ['198.18.0.0', 15], ['198.51.100.0', 24], ['203.0.113.0', 24], ['224.0.0.0', 4], ['240.0.0.0', 4]] as $net) {
                $mask = -1 << (32 - $net[1]);
                if (($long & $mask) === (ip2long($net[0]) & $mask)) {
                    return false;
                }
            }
            return true;
        }
        $packed = @inet_pton($ip);
        if (!is_string($packed) || strlen($packed) !== 16) {
            return false;
        }
        $hex = bin2hex($packed);
        if ($packed === str_repeat("\0", 16) || $packed === str_repeat("\0", 15) . "\1" || (ord($packed[0]) & 0xfe) === 0xfc || ord($packed[0]) === 0xff
            || (ord($packed[0]) === 0xfe && (ord($packed[1]) & 0x80) === 0x80) || strpos($hex, '20010db8') === 0 || strpos($hex, '20010000') === 0
            || strpos($hex, '0100000000000000') === 0 || strpos($hex, '0064ff9b0001') === 0 || strpos($hex, '2001001') === 0 || strpos($hex, '2001002') === 0
            || strpos($hex, '5f00') === 0 || strpos($hex, '3fff0') === 0) {
            return false;
        }
        if (strpos($hex, '00000000000000000000ffff') === 0 || strpos($hex, '000000000000000000000000') === 0 || strpos($hex, '0064ff9b0000000000000000') === 0) {
            return wpc_is_public_ip(inet_ntop(substr($packed, 12, 4)));
        }
        if (strpos($hex, '2002') === 0) {
            return wpc_is_public_ip(inet_ntop(substr($packed, 2, 4)));
        }
        return true;
    }
}

if (!function_exists('wpc_asset_fetch_url')) {
    function wpc_asset_fetch_url($url, ?array $hosts = null)
    {
        if (!is_string($url) || preg_match('/[\\\\\x00-\x20\x7f]/', $url)) { return ''; }
        if (strncmp($url, '//', 2) === 0) { $url = 'https:' . $url; }
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return '';
        }
        if ($hosts === null) {
            $hosts = [];
            foreach ([(string) parse_url(home_url('/'), PHP_URL_HOST), (string) parse_url(site_url('/'), PHP_URL_HOST)] as $own) {
                $own = strtolower(rtrim($own, '.'));
                if ($own === '') { continue; }
                $hosts[] = $own;
                $hosts[] = strpos($own, 'www.') === 0 ? substr($own, 4) : 'www.' . $own;
            }
            $cdn = function_exists('wpc_site_cdn_hosts') ? array_keys(wpc_site_cdn_hosts()) : [];
            $hosts = array_merge($hosts, $cdn, (array) apply_filters('wpc_asset_fetch_hosts', []));
        }
        foreach ($hosts as $allowed) {
            if (is_string($allowed) && strcasecmp(rtrim($host, '.'), rtrim(trim($allowed), '.')) === 0) {
                return $url;
            }
        }
        return '';
    }

    function wpc_asset_fetch_addresses($host)
    {
        $literal = trim($host, '[]');
        if (filter_var($literal, FILTER_VALIDATE_IP)) { return [$literal]; }
        if (!preg_match('/^(?:[a-z0-9-]+\.)+[a-z0-9-]+\.?$/iD', $host)
            || preg_match('/^(?:0x[0-9a-f]*|[0-9]+)(?:\.(?:0x[0-9a-f]*|[0-9]+))*\.?$/iD', $host)) {
            return [];
        }
        $addresses = apply_filters('wpc_asset_fetch_addresses', null, $host);
        if (is_array($addresses)) { return $addresses; }
        $records = function_exists('dns_get_record') ? @dns_get_record($host, DNS_A | DNS_AAAA) : false;
        if (!is_array($records)) { return []; }
        $addresses = function_exists('gethostbynamel') ? (@gethostbynamel($host) ?: []) : [];
        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if ($ip !== null) { $addresses[] = $ip; }
        }
        return array_values(array_unique($addresses));
    }

    function wpc_asset_fetch_get($url, array $args, ?array $hosts = null)
    {
        $refused = new WP_Error('wpc_asset_fetch_refused', 'Asset URL refused.');
        $url = wpc_asset_fetch_url($url, $hosts);
        if ($url === '' || !function_exists('wp_safe_remote_get')) { return $refused; }
        if (($GLOBALS['wpc_render_net_guard']['mode'] ?? '') === 'block'
            && has_filter('pre_http_request', 'wpc_render_guard_filter') !== false) {
            $guard = wpc_render_guard_filter(false, $args, $url);
            if (is_wp_error($guard)) { return $guard; }
        }
        $parts = parse_url($url);
        $host = strtolower($parts['host']);
        $addresses = wpc_asset_fetch_addresses($host);
        if ($addresses === []) { return $refused; }
        $own = false;
        foreach ([(string) get_option('home', '') ?: home_url('/'), (string) get_option('siteurl', '') ?: site_url('/')] as $ownUrl) {
            $ownHost = strtolower((string) parse_url((string) $ownUrl, PHP_URL_HOST));
            if ($ownHost !== '' && rtrim($ownHost, '.') === rtrim($host, '.')) { $own = true; }
        }
        $private = false;
        foreach ($addresses as $address) {
            if (!is_string($address) || filter_var(trim($address, '[]'), FILTER_VALIDATE_IP) === false) { return $refused; }
            if (!wpc_is_public_ip($address)) {
                if (!$own) { return $refused; }
                $private = true;
            }
        }
        $address = trim(reset($addresses), '[]');
        if (strpos($address, ':') !== false) { $address = '[' . $address . ']'; }
        $scheme = strtolower($parts['scheme']);
        $defaultPort = $scheme === 'https' ? 443 : 80;
        $port = $parts['port'] ?? $defaultPort;
        $pin = static function ($target, $headers, $data, $method, &$options) use ($host, $scheme, $defaultPort, $port, $address) {
            $parts = parse_url($target);
            if (rtrim(strtolower($parts['host'] ?? ''), '.') !== rtrim($host, '.') || strtolower($parts['scheme'] ?? '') !== $scheme
                || ($parts['port'] ?? $defaultPort) !== $port) { return; }
            $curl = \WpOrg\Requests\Transport\Curl::class;
            if (!defined('CURLOPT_CONNECT_TO') || !class_exists($curl) || !$curl::test(['ssl' => true])) {
                throw new \RuntimeException('Asset address could not be pinned.');
            }
            $options['transport'] = $curl;
            $options['follow_redirects'] = false;
            if (!is_string($options['verify']) || !is_readable($options['verify'])) {
                $options['verify'] = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
            }
            $options['verifyname'] = true;
            $options['hooks']->register('curl.before_send', static function ($handle) use ($port, $address) {
                if (!curl_setopt($handle, CURLOPT_CONNECT_TO, [":$port:$address:$port"])) {
                    throw new \RuntimeException('Asset address could not be pinned.');
                }
            }, PHP_INT_MAX);
        };
        add_filter('requests-requests.before_request', $pin, PHP_INT_MAX, 5);
        $external = static function ($is, $checked = '') use ($host) {
            return $is || strcasecmp(rtrim((string) $checked, '.'), rtrim($host, '.')) === 0;
        };
        if ($private) { add_filter('http_request_host_is_external', $external, PHP_INT_MAX, 2); }
        try {
            return wp_safe_remote_get($url, ['redirection' => 0, 'sslverify' => true] + $args);
        } catch (\RuntimeException $e) {
            return $refused;
        } finally {
            remove_filter('requests-requests.before_request', $pin, PHP_INT_MAX);
            if ($private) { remove_filter('http_request_host_is_external', $external, PHP_INT_MAX); }
        }
    }
}

if (!function_exists('wpc_crit_artifact_base')) {

    function wpc_crit_artifact_base()
    {
        return 'https://critical-css-mc.b-cdn.net/';
    }

    function wpc_crit_artifact_hosts()
    {
        $hosts = ['critical-css-mc.b-cdn.net'];
        $more = function_exists('apply_filters') ? apply_filters('wpc_crit_artifact_hosts', $hosts) : $hosts;
        foreach (is_array($more) ? $more : [] as $host) {
            $host = strtolower(trim((string) $host));
            if ($host !== '' && preg_match('/^[a-z0-9.-]+$/', $host) && !in_array($host, $hosts, true)) {
                $hosts[] = $host;
            }
        }
        return $hosts;
    }

    function wpc_crit_artifact_host_ok($host)
    {
        $host = (string) $host;
        if (strpos($host, '://') !== false) {
            $host = (string) parse_url($host, PHP_URL_HOST);
        }
        if ($host === '') {
            return false;
        }
        foreach (wpc_crit_artifact_hosts() as $allowed) {
            if (strcasecmp(rtrim($host, '.'), (string) $allowed) === 0) {
                return true;
            }
        }
        return false;
    }

    function wpc_crit_artifact_signed($url)
    {
        $url = trim((string) $url);
        if ($url === '' || !preg_match('#^https://#i', $url)) {
            return false;
        }
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        return (isset($query['token']) && is_string($query['token']) && $query['token'] !== '')
            || stripos((string) parse_url($url, PHP_URL_PATH), '/bcdn_token=') !== false;
    }

    function wpc_crit_artifact_href($uuid, $suffix, $dir = '')
    {
        $uuid = (string) $uuid;
        $suffix = (string) $suffix;
        $meta = ['.delay.json' => 'delay_url.txt', '.lcp.json' => 'lcp_url.txt', '.fonts.json' => 'fonts_url.txt', '.wire.json' => 'wire_url.txt',
            '.used.css' => 'used_css_url.txt', '.used-mobile.css' => 'used_css_mobile_url.txt', '.used-desktop.css' => 'used_css_desktop_url.txt'];
        $tail = '/' . substr($uuid, 0, 4) . '/' . $uuid . $suffix;
        if ((string) $dir !== '' && $uuid !== '' && isset($meta[$suffix])) {
            $file = rtrim((string) $dir, '/') . '/' . $meta[$suffix];
            $stored = @is_readable($file) ? trim((string) @file_get_contents($file)) : '';
            if ($stored !== '' && wpc_crit_artifact_signed($stored) && wpc_crit_artifact_host_ok($stored)
                && substr((string) parse_url($stored, PHP_URL_PATH), -strlen($tail)) === $tail) {
                return $stored;
            }
        }
        return rtrim(wpc_crit_artifact_base(), '/') . $tail;
    }
}

if (!function_exists('wpc_crit_pointer_url')) {
    


    function wpc_crit_pointer_url($apikey, $pageUrl)
    {
        $key = wpc_crit_pointer_key($pageUrl);
        if ($key === '' || (string) $apikey === '') { return ''; }
        return (function_exists('wpc_crit_artifact_base') ? wpc_crit_artifact_base() : 'https://critical-css-mc.b-cdn.net/') . 'latest/' . substr(sha1((string) $apikey), 0, 16)
            . '/' . substr(sha1($key), 0, 16) . '.json?t=' . time();
    }
}

if (!function_exists('wpc_canon_learn_redirect')) {
    function wpc_canon_learn_redirect($from_url, $to_url)
    {
        try {
            $from_url = trim((string) $from_url);
            $to_url   = trim((string) $to_url);
            if ($from_url === '' || $to_url === '' || $from_url === $to_url) { return false; }
            if (!function_exists('get_option') || !wpc_canon_is_same_host($from_url, $to_url)) { return false; }
            $canon_map = get_option('wpc_canon_map', []);
            if (!is_array($canon_map)) { $canon_map = []; }
            $map_key = md5($from_url);
            if (isset($canon_map[$map_key]['u']) && $canon_map[$map_key]['u'] === $to_url) { return false; }
            $now = time();
            foreach ($canon_map as $entry_key => $entry) {
                if (!is_array($entry) || ($now - (int) ($entry['t'] ?? 0)) > 7 * DAY_IN_SECONDS) {
                    unset($canon_map[$entry_key]);
                }
            }
            $map_cap = (int) apply_filters('wpc_canon_map_cap', 200);
            if (count($canon_map) >= $map_cap) { $canon_map = array_slice($canon_map, -($map_cap - 1), null, true); }
            $canon_map[$map_key] = ['u' => $to_url, 't' => $now];
            update_option('wpc_canon_map', $canon_map, false);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('canon-url-learned', '', $from_url, ['to' => substr($to_url, 0, 90)]);
            }
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('wpc_response_final_url')) {
    
    function wpc_response_final_url($response)
    {
        try {
            if (!is_array($response) || empty($response['http_response'])
                || !is_object($response['http_response'])
                || !method_exists($response['http_response'], 'get_response_object')) {
                return '';
            }
            $response_object = $response['http_response']->get_response_object();
            return (is_object($response_object) && !empty($response_object->url)) ? (string) $response_object->url : '';
        } catch (\Throwable $e) {
            return '';
        }
    }
}





























if (!function_exists('wpc_device_blind_decide')) {
    function wpc_device_blind_decide($signals, $breeze, $rocket)
    {
        $signals = is_array($signals) ? $signals : [];
        
        if (!empty($signals['breeze'])) {
            $desk = is_array($breeze) && !empty($breeze['breeze-desktop-cache']) && $breeze['breeze-desktop-cache'] == '1';
            $mob  = is_array($breeze) && !empty($breeze['breeze-mobile-cache']) && $breeze['breeze-mobile-cache'] == '1';
            if ($desk && !$mob) { return true; }
        }
        
        if (!empty($signals['wp-rocket'])) {
            $aware = is_array($rocket) && !empty($rocket['cache_mobile']) && !empty($rocket['do_caching_mobile_files']);
            if (!$aware) { return true; }
        }
        
        
        foreach (['litespeed', 'w3tc', 'wp-super-cache', 'wp-fastest-cache', 'cache-enabler', 'comet-cache'] as $wpc_k) {
            if (!empty($signals[$wpc_k])) { return true; }
        }
        return false;
    }
}
if (!function_exists('wpc_foreign_device_blind_cache')) {
    function wpc_foreign_device_blind_cache()
    {
        if (!function_exists('get_option')) { return false; }
        $signals = [
            'breeze'           => defined('BREEZE_VERSION'),
            'wp-rocket'        => defined('WP_ROCKET_VERSION'),
            'litespeed'        => defined('LSCWP_V'),
            'w3tc'             => defined('W3TC'),
            'wp-super-cache'   => defined('WPCACHEHOME'),
            'wp-fastest-cache' => defined('WPFC_MAIN_PATH'),
            'cache-enabler'    => defined('CACHE_ENABLER_VERSION'),
            'comet-cache'      => defined('COMET_CACHE_PLUGIN_FILE'),
        ];
        $breeze = !empty($signals['breeze']) ? get_option('breeze_basic_settings') : [];
        $rocket = !empty($signals['wp-rocket']) ? get_option('wp_rocket_settings') : [];
        $blind  = wpc_device_blind_decide($signals, is_array($breeze) ? $breeze : [], is_array($rocket) ? $rocket : []);
        return (bool) apply_filters('wpc_foreign_device_blind_cache', $blind);
    }
}
if (!function_exists('wpc_cf_fronted_html')) {
    









    function wpc_cf_fronted_html()
    {
        $cf_headers_seen = (!empty($_SERVER['HTTP_CF_RAY']) || !empty($_SERVER['HTTP_CF_VISITOR']));
        if ($cf_headers_seen) {
            if (function_exists('get_option') && function_exists('update_option')
                && !get_option('wpc_cf_fronted_seen', 0)) {
                update_option('wpc_cf_fronted_seen', 1, false);
            }
            return (bool) apply_filters('wpc_cf_fronted_html', true);
        }
        $cf_seen_before = function_exists('get_option') ? !empty(get_option('wpc_cf_fronted_seen', 0)) : false;
        return (bool) apply_filters('wpc_cf_fronted_html', $cf_seen_before);
    }
}
if (!function_exists('wpc_cf_deploy_combined')) {
    function wpc_cf_deploy_combined($settings = null)
    {
        $s = is_array($settings) ? $settings
            : (function_exists('get_option') ? get_option(defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings') : []);
        $cc = (is_array($s) && isset($s['combined-crit'])) ? (string) $s['combined-crit'] : '';
        if ($cc === '1') { return true; }
        if ($cc === '0') { return false; }
        if (apply_filters('wpc_split_default_on', true)) { return false; }
        $cf = function_exists('get_option') ? get_option(defined('WPS_IC_CF') ? WPS_IC_CF : 'wps-ic-cf') : [];
        return is_array($cf) && !empty($cf['token']) && !empty($cf['zone'])
            && !(is_array($s) && !empty($s['minimal-mobile-css']) && $s['minimal-mobile-css'] == '1');
    }
}
if (!function_exists('wpc_cf_devkey_proof')) {
    function wpc_cf_devkey_current_write($refresh = true)
    {
        if ($refresh && function_exists('wp_cache_delete')) {
            wp_cache_delete('wpc_cf_devkey_write_id', 'options');
            wp_cache_delete('notoptions', 'options');
        }
        return function_exists('get_option') ? (string) get_option('wpc_cf_devkey_write_id', '') : '';
    }

    function wpc_cf_devkey_proof()
    {
        $cf = function_exists('get_option') ? get_option(defined('WPS_IC_CF') ? WPS_IC_CF : 'wps-ic-cf') : [];
        $stamp = function_exists('get_option') ? get_option('wpc_cf_devkey_verified', []) : [];
        $stamp = is_array($stamp) ? $stamp : [];
        $zone = (string) ($cf['zone'] ?? '');
        $host = function_exists('home_url') ? strtolower((string) parse_url(home_url('/'), PHP_URL_HOST)) : '';
        $now = time();
        $cutoff = $now - 26 * 3600;
        $readAt = (int) ($stamp['t'] ?? 0);
        $edgeAt = (int) ($stamp['edge_t'] ?? 0);

        if ($zone === '' || empty($cf['token'])) {
            $why = 'no-integration';
        } elseif (!apply_filters('wpc_cf_devkey_trust', true)) {
            $why = 'kill-switch';
        } elseif (($stamp['src'] ?? '') !== 'readback' || ($stamp['write_id'] ?? '') !== wpc_cf_devkey_current_write(false)) {
            $why = 'devkey-unproved';
        } elseif (($stamp['zone'] ?? '') !== $zone) {
            $why = 'zone-mismatch';
        } elseif ($readAt < $cutoff || $readAt > $now) {
            $why = 'readback-stale';
        } elseif (!empty($stamp['overridden'])) {
            $why = 'overridden';
        } elseif ((int) ($stamp['devkey'] ?? 0) !== 1 || ($stamp['want'] ?? '') !== 'split' || $host === ''
            || !in_array($host, (array) ($stamp['hosts'] ?? []), true)) {
            $why = 'devkey-unproved';
        } elseif ($edgeAt <= 0 || ($stamp['edge_zone'] ?? '') !== $zone
            || ($stamp['edge'] ?? 'ok') !== 'ok' || ($stamp['edge_host'] ?? $host) !== $host
            || ($stamp['edge_id'] ?? '') !== get_option('wpc_cf_devkey_edge_id', '')) {
            $why = 'edge-unproven';
        } elseif ($edgeAt < $cutoff || $edgeAt > $now) {
            $why = 'edge-stale';
        } else {
            $why = 'ok';
        }
        return ['ok' => $why === 'ok', 'why' => $why];
    }
}

if (!function_exists('wpc_devblind_edge')) {
    function wpc_devblind_edge()
    {
        return wpc_cf_fronted_html() && !wpc_cf_devkey_proof()['ok'];
    }
}

if (!function_exists('wpc_purge_foreign_caches')) {
    













    function wpc_purge_foreign_caches($purge_arg = false, $ctx = '', $unthrottled = false)
    {
        if (wpc_settings_save_active()) {
            return wpc_settings_save_queue('foreign-purge', [$purge_arg, $ctx, $unthrottled, wpc_save_is_crit_enable_only()]);
        }
        try {
            if (!function_exists('do_action')) { return false; }
            if (!apply_filters('wpc_foreign_purge_enabled', true, $ctx)) { return false; }
            
            
            $purge_scope = ($purge_arg === false || $purge_arg === null || $purge_arg === '')
                ? 'site' : 'url:' . md5((string) $purge_arg);
            $throttle_window = (int) apply_filters('wpc_foreign_purge_window_s', 120, $purge_scope, $ctx);
            $worker = !empty($GLOBALS['wpc_settings_save_foreign_purge']);
            if (!$worker && $purge_scope === 'site' && !empty($GLOBALS['wpc_foreign_purge_delivered_unthrottled'])) {
                return false;
            }
            if ($unthrottled && $purge_scope === 'site') {
                if (!$worker) {
                    $GLOBALS['wpc_foreign_purge_delivered_unthrottled'] = true;
                }
                if ($throttle_window > 0 && function_exists('set_transient')) {
                    set_transient('wpc_fp610_' . md5($purge_scope), 1, $throttle_window);
                }
            } elseif (!$worker && $throttle_window > 0 && function_exists('get_transient')) {
                $throttle_key = 'wpc_fp610_' . md5($purge_scope);
                if (get_transient($throttle_key)) {
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('foreign-purge-throttled', '', '', [
                            'scope' => $purge_scope, 'ctx' => (string) $ctx, 'win' => $throttle_window,
                        ]);
                    }
                    return false;
                }
                set_transient($throttle_key, 1, $throttle_window);
            }
            if ($purge_scope !== 'site') {
                
                
                
                
                
                
                
                $page_key = '';
                $page_url = '';
                if (class_exists('wps_ic_url_key')) {
                    if (strpos((string) $purge_arg, '/') !== false) {
                        $page_url = wps_ic_url_key::sanitizeSameHostUrl((string) $purge_arg);
                        $page_key = $page_url !== '' ? (string) (new wps_ic_url_key())->keyFor($page_url) : '';
                    } else {
                        $page_key = (string) $purge_arg;
                        $page_url = wps_ic_url_key::sanitizeSameHostUrl(wps_ic_url_key::getUrlFromKey($page_key));
                    }
                }
                
                
                $owner_runs = $page_url !== '' && class_exists('wps_ic_cache_integrations')
                    && method_exists('wps_ic_cache_integrations', 'purgeExternalLayers');
                if (function_exists('wpc_purge_record')) {
                    wpc_purge_record('foreign', 'url', $purge_scope, 1, $owner_runs, (string) $ctx);
                }
                if ($owner_runs) {
                    $layers = wps_ic_cache_integrations::purgeExternalLayers($page_url, $page_key, ['context' => (string) $ctx, 'varnish' => true]);
                    if ($worker && in_array(false, $layers, true)) {
                        return false;
                    }
                }
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('foreign-purge-url', $page_key, $page_url, [
                        'ctx' => (string) $ctx, 'via' => $owner_runs ? 'purgeExternalLayers' : 'no-url',
                    ]);
                }
                return $owner_runs;
            }
            if (function_exists('wpc_purge_record')) {
                wpc_purge_record('foreign', 'purge_all', $purge_scope, 1, true, (string) $ctx);
            }
            do_action('wps_ic_purge_all_cache', $purge_arg);
            return true;
        } catch (\Throwable $e) {
            if (!empty($GLOBALS['wpc_settings_save_foreign_purge'])) {
                throw $e;
            }
            return false;
        }
    }
}














if (!function_exists('wpc_dispatch_day_key')) {
    function wpc_dispatch_day_key() { return 'wpc_disp611_' . gmdate('Ymd'); }
}

if (!function_exists('wpc_dispatch_is_allowed')) {
    function wpc_dispatch_is_allowed($url, $burst = false)
    {
        try {
            if (!function_exists('get_option')) { return true; }
            if (!apply_filters('wpc_dispatch_budget', true, $url)) { return true; }
            $url = (string) $url;
            
            
            $dead_urls = get_option('wpc_disp_dead611', []);
            if (is_array($dead_urls) && !empty($dead_urls[md5($url)])) {
                wpc_dispatch_log('dispatch-skip-dead', $url, []);
                return false;
            }
            $in_flight = (int) get_transient('wpc_disp_conc611');
            $max_concurrent = (int) apply_filters('wpc_dispatch_max_concurrent', 2);
            if ($max_concurrent > 0 && $in_flight >= $max_concurrent) {
                wpc_dispatch_log('dispatch-skip-concurrent', $url, ['n' => $in_flight]);
                return false;
            }
            $daily_cap = (int) apply_filters('wpc_dispatch_daily_cap', $burst ? 100 : 20, $burst);
            $used_today = (int) get_option(wpc_dispatch_day_key(), 0);
            if ($daily_cap > 0 && $used_today >= $daily_cap) {
                wpc_dispatch_log('dispatch-skip-budget', $url, ['used' => $used_today, 'cap' => $daily_cap]);
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            return true;
        }
    }
}

if (!function_exists('wpc_dispatch_log')) {
    function wpc_dispatch_log($event, $url, $extra = [])
    {
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log((string) $event, '', (string) $url, (array) $extra);
        }
    }
}

if (!function_exists('wpc_dispatch_count_against_budget')) {
    
    function wpc_dispatch_count_against_budget($url)
    {
        try {
            if (!function_exists('get_option')) { return; }
            $day_key = wpc_dispatch_day_key();
            update_option($day_key, ((int) get_option($day_key, 0)) + 1, false);
            $concurrency_hold = (int) apply_filters('wpc_dispatch_concurrency_hold_s', 120);
            set_transient('wpc_disp_conc611', ((int) get_transient('wpc_disp_conc611')) + 1, max(10, $concurrency_hold));
        } catch (\Throwable $e) {
        }
    }
}

if (!function_exists('wpc_dispatch_jitter_seconds')) {
    
    function wpc_dispatch_jitter_seconds($max_seconds = 0)
    {
        $max_seconds = (int) ($max_seconds > 0 ? $max_seconds : apply_filters('wpc_dispatch_jitter_s', 180));
        if ($max_seconds < 1) { return 0; }
        
        $seed = function_exists('home_url') ? home_url('/') : (string) ($_SERVER['HTTP_HOST'] ?? 'x');
        return (int) (hexdec(substr(md5((string) $seed), 0, 6)) % ($max_seconds + 1));
    }
}

if (!function_exists('wpc_dispatch_classify_response')) {
    






    function wpc_dispatch_classify_response($url, $code, $body = '', $headers = [])
    {
        $verdict = ['drop' => false, 'cool_s' => 0, 'site_fault' => false, 'retry' => true, 'class' => ''];
        try {
            $code = (int) $code;
            $body_lower = strtolower((string) $body);
            $retry_after = 0;
            if (is_array($headers)) {
                foreach ($headers as $header_name => $header_value) {
                    if (strtolower((string) $header_name) === 'retry-after') {
                        $retry_after = max(0, min(3600, (int) $header_value));
                    }
                }
            }
            if ($code === 400 || strpos($body_lower, 'unrenderable_url') !== false) {
                
                
                $verdict['drop'] = true; $verdict['retry'] = false;
                $verdict['class'] = 'unrenderable';
                if (function_exists('get_option')) {
                    $dead_urls = get_option('wpc_disp_dead611', []);
                    if (!is_array($dead_urls)) { $dead_urls = []; }
                    if (count($dead_urls) > 500) { $dead_urls = array_slice($dead_urls, -400, null, true); }
                    $dead_urls[md5((string) $url)] = time();
                    update_option('wpc_disp_dead611', $dead_urls, false);
                }
            } elseif ($code === 429 || $code === 503) {
                $verdict['cool_s'] = $retry_after > 0 ? $retry_after : 60;
                $verdict['class'] = 'busy';
            } elseif (strpos($body_lower, 'fetch_blocked') !== false
                || strpos($body_lower, 'css_stub') !== false || strpos($body_lower, 'css_empty') !== false) {
                $verdict['site_fault'] = true;
                $verdict['cool_s'] = $retry_after > 0 ? $retry_after : 300;
                $verdict['class'] = 'origin';
            } elseif (strpos($body_lower, 'server_error') !== false
                || strpos($body_lower, 'generation_failed') !== false || $code >= 500) {
                
                $verdict['cool_s'] = $retry_after > 0 ? $retry_after : 30;
                $verdict['class'] = 'service';
            } elseif ($code >= 200 && $code < 300) {
                $verdict['class'] = 'accepted';
            }
            if ($verdict['cool_s'] > 0 && function_exists('set_transient')) {
                set_transient('wpc_disp_cool611', 1, $verdict['cool_s']);
            }
            wpc_dispatch_log('dispatch-note', (string) $url, [
                'code' => $code, 'class' => $verdict['class'],
                'drop' => $verdict['drop'] ? 1 : 0, 'cool' => $verdict['cool_s'],
                'site_fault' => $verdict['site_fault'] ? 1 : 0,
            ]);
            return $verdict;
        } catch (\Throwable $e) {
            return $verdict;
        }
    }
}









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



















if (!function_exists('wpc_lane_handle_from_id')) {
    function wpc_lane_handle_from_id($element_id)
    {
        $element_id = (string) $element_id;
        return substr($element_id, -3) === '-js' ? substr($element_id, 0, -3) : $element_id;
    }
}

if (!function_exists('wpc_lane_is_library')) {
    






    function wpc_lane_is_library($handle)
    {
        $handle = strtolower((string) $handle);
        $libraries = (array) apply_filters('wpc_lane_libraries', [
            'jquery', 'jquery-core', 'jquery-migrate', 'jquery-ui-core', 'underscore', 'backbone',
            'wp-polyfill', 'wp-hooks', 'wp-i18n', 'wp-util', 'lodash', 'moment', 'react', 'react-dom',
        ]);
        foreach ($libraries as $library) {
            if ($handle === strtolower((string) $library)) { return true; }
        }
        return strpos($handle, 'jquery-ui-') === 0;
    }
}

if (!function_exists('wpc_lane_detect_split')) {
    function wpc_lane_detect_split($html)
    {
        try {
            
            $is_warm_render = wpc_warm_request()
                || (defined('DOING_CRON') && DOING_CRON);
            if (!$is_warm_render) { return; }
            if (!apply_filters('wpc_lane_split_detect', true)) { return; }
            if (!is_string($html) || strlen($html) < 1024) { return; }
            if (!function_exists('get_transient') || get_transient('wpc_lane_split613')) { return; }
            if (!function_exists('wp_scripts')) { return; }
            $scripts_registry = wp_scripts();
            if (!is_object($scripts_registry) || empty($scripts_registry->registered)) { return; }
            set_transient('wpc_lane_split613', 1, (int) apply_filters('wpc_lane_split_period_s', DAY_IN_SECONDS));

            
            $delayed_handles = [];
            if (preg_match_all('/"id"\s*:\s*"([A-Za-z0-9_\-]+)"/', $html, $delayed_id_matches)) {
                foreach ($delayed_id_matches[1] as $delayed_id) { $delayed_handles[wpc_lane_handle_from_id($delayed_id)] = 1; }
            }
            
            
            
            
            
            
            $sync_handles = [];
            if (preg_match_all('/<script\b[^>]*>/i', $html, $script_tags)) {
                foreach ($script_tags[0] as $script_tag) {
                    if (stripos($script_tag, ' src=') === false) { continue; }
                    if (stripos($script_tag, 'data-wpc-defer') !== false) { continue; }
                    if (stripos($script_tag, 'wpc-delay') !== false) { continue; }
                    if (!preg_match('/\bid=["\']([A-Za-z0-9_\-]+)["\']/i', $script_tag, $id_match)) { continue; }
                    $sync_handles[wpc_lane_handle_from_id($id_match[1])] = 1;
                }
            }
            
            foreach (array_keys($delayed_handles) as $delayed_handle) { unset($sync_handles[$delayed_handle]); }
            if (empty($delayed_handles) || empty($sync_handles)) { return; }

            $quiet_splits = [];
            $hard_splits  = [];
            foreach ($scripts_registry->registered as $handle => $script) {
                $deps = (is_object($script) && !empty($script->deps) && is_array($script->deps))
                    ? $script->deps : [];
                if (empty($deps)) { continue; }
                foreach ($deps as $dep) {
                    
                    if (isset($delayed_handles[$handle]) && isset($sync_handles[$dep])
                        && !wpc_lane_is_library($dep)) {
                        $quiet_splits[] = $handle . '<' . $dep;
                    }
                    
                    if (isset($sync_handles[$handle]) && isset($delayed_handles[$dep])) {
                        $hard_splits[] = $handle . '<' . $dep;
                    }
                }
            }
            if (empty($quiet_splits) && empty($hard_splits)) { return; }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('lane-split', '', (string) ($_SERVER['REQUEST_URI'] ?? ''), [
                    'quiet' => count($quiet_splits),
                    'hard'  => count($hard_splits),
                    'q'     => substr(implode(',', array_slice(array_unique($quiet_splits), 0, 6)), 0, 200),
                    'h'     => substr(implode(',', array_slice(array_unique($hard_splits), 0, 6)), 0, 200),
                ]);
            }
        } catch (\Throwable $e) {
        }
    }
}




if (!function_exists('wpc_atf_section_ids')) {
    function wpc_atf_section_ids($html)
    {
        if (!is_string($html) || $html === '') {
            return [];
        }
        
        
        $content_pos = stripos($html, 'data-elementor-type="wp-p');
        if ($content_pos === false) {
            return [];
        }
        if (!preg_match_all('/data-id="([a-f0-9]{6,8})"/', substr($html, $content_pos, 60000), $matches)) {
            return [];
        }
        
        
        
        return array_slice(array_values(array_unique($matches[1])), 0, 12);
    }
}
if (!function_exists('wpc_artifact_covers_atf')) {
    function wpc_artifact_covers_atf($css, $ids)
    {
        
        
        if (!is_string($css) || strlen($css) < 1024 || !is_array($ids) || count($ids) < 2) {
            return true;
        }
        
        
        foreach ($ids as $section_id) {
            if (strpos($css, (string) $section_id) !== false) {
                return true;
            }
        }
        return false;
    }
}









if (!function_exists('wpc_crit_own_hosts')) {
    
    function wpc_crit_own_hosts()
    {
        $hosts = [];
        if (function_exists('home_url')) {
            $homeHost = strtolower((string) parse_url(home_url('/'), PHP_URL_HOST));
            if ($homeHost !== '') {
                $hosts[$homeHost] = 1;
            }
        }
        if (class_exists('wps_rewriteLogic') && !empty(wps_rewriteLogic::$zoneName)) {
            $hosts[strtolower((string) wps_rewriteLogic::$zoneName)] = 1;
        }
        foreach (['ic_custom_cname', 'ic_cdn_zone_name'] as $zoneOption) {
            $zoneHost = function_exists('get_option') ? strtolower(trim((string) get_option($zoneOption))) : '';
            if ($zoneHost !== '') {
                $hosts[$zoneHost] = 1;
            }
        }
        return array_keys($hosts);
    }
}

if (!defined('WPC_CRIT_CORPUS_ID_FORMAT')) {
    define('WPC_CRIT_CORPUS_ID_FORMAT', 'h');
}
if (!function_exists('wpc_crit_corpus_id')) {
    






































    function wpc_crit_corpus_id($html)
    {
        try {
            if (!is_string($html) || $html === '' || !preg_match_all('/<link\b[^>]*>/i', $html, $linkTags)) {
                return '';
            }
            $docRoot = defined('ABSPATH') ? rtrim(ABSPATH, '/') : '';
            $tuples = [];
            foreach ($linkTags[0] as $linkTag) {
                if (!preg_match('/\bhref=(["\'])([^"\']+)\1/i', $linkTag, $hrefMatch)) {
                    continue;
                }
                $href = html_entity_decode((string) $hrefMatch[2]);
                $hrefParts = parse_url($href);
                if (!is_array($hrefParts)) {
                    continue;
                }
                $sheetPath = isset($hrefParts['path']) ? (string) $hrefParts['path'] : '';
                if (substr(strtolower($sheetPath), -4) !== '.css') {
                    continue;
                }
                if (!preg_match('#^/(?:wp-content|wp-includes)/#', $sheetPath) || strpos($sheetPath, '..') !== false) {
                    continue;
                }
                if (preg_match('#/cache/(?:critical|wpc-hostfix)/|/wpc-assets/|/used-css/#', $sheetPath)) {
                    continue;
                }
                if ($docRoot === '') {
                    continue;
                }
                $sheetFile = $docRoot . $sheetPath;
                if (wpc_install_file_real($sheetFile) === '') {
                    continue;
                }
                if (strpos($sheetPath, '/cache/wp-cio/css/') !== false) {
                    $copySource = wpc_processed_copy_source_path($sheetFile);
                    if ($copySource !== '' && wpc_install_file_real($copySource) === '') {
                        continue;
                    }
                    if ($copySource !== '') {
                        $sheetFile = $copySource;
                    }
                }
                wpc_crit_corpus_tuple($sheetFile, $tuples);
            }
            if (empty($tuples)) {
                return '';
            }
            ksort($tuples);
            return WPC_CRIT_CORPUS_ID_FORMAT . ':' . sha1(implode("\n", $tuples)) . ':' . count($tuples);
        } catch (\Throwable $e) {
            return '';
        }
    }
}
if (!function_exists('wpc_processed_copy_source_trailer')) {
    







    function wpc_processed_copy_source_trailer($sourceRelativePath)
    {
        $sourceRelativePath = ltrim(str_replace(DIRECTORY_SEPARATOR, '/', (string) $sourceRelativePath), '/');
        if ($sourceRelativePath === '' || strpos($sourceRelativePath, '..') !== false
            || !preg_match('#^[A-Za-z0-9_./@+~-]+\.css$#', $sourceRelativePath)) {
            return '';
        }
        return "\n/*wpc-source:" . $sourceRelativePath . "*/\n";
    }
}
if (!function_exists('wpc_processed_copy_source_name')) {
    




    function wpc_processed_copy_source_name($copyAbsolutePath)
    {
        if (!@is_file($copyAbsolutePath)) {
            return '';
        }
        $handle = @fopen($copyAbsolutePath, 'rb');
        if (!$handle) {
            return '';
        }
        $size = (int) @filesize($copyAbsolutePath);
        if ($size > 512) {
            @fseek($handle, -512, SEEK_END);
        }
        $tail = (string) @fread($handle, 512);
        @fclose($handle);
        if (!preg_match('#/\*wpc-source:([A-Za-z0-9_./@+~-]+\.css)\*/\s*$#', $tail, $sourceMatch)
            || strpos($sourceMatch[1], '..') !== false) {
            return '';
        }
        return ltrim($sourceMatch[1], '/');
    }
}
if (!function_exists('wpc_processed_copy_source_path')) {
    






    function wpc_processed_copy_source_path($copyAbsolutePath)
    {
        if (!defined('ABSPATH')) {
            return '';
        }
        $sourceName = wpc_processed_copy_source_name($copyAbsolutePath);
        if ($sourceName === '') {
            return '';
        }
        $sourcePath = rtrim(ABSPATH, '/') . '/' . $sourceName;
        return @is_file($sourcePath) ? $sourcePath : '';
    }
}
if (!function_exists('wpc_crit_corpus_tuple')) {
    










    function wpc_crit_corpus_tuple($absolutePath, &$tuples)
    {
        if (isset($tuples[$absolutePath]) || !@is_file($absolutePath)) {
            return;
        }
        $hash = wpc_crit_sheet_hash($absolutePath);
        if ($hash === '') {
            return;
        }
        $tuples[$absolutePath] = $absolutePath . '|' . $hash;
    }
}
if (!function_exists('wpc_crit_sheet_hash')) {
    






    function wpc_crit_sheet_hash($absolutePath)
    {
        static $known = null, $dirty = false, $registered = false;
        $mtime = (int) @filemtime($absolutePath);
        $size = (int) @filesize($absolutePath);
        if ($known === null) {
            $known = function_exists('get_option') ? get_option('wpc_crit_sheet_hashes', []) : [];
            if (!is_array($known)) {
                $known = [];
            }
        }
        $key = str_replace(DIRECTORY_SEPARATOR, '/', (string) $absolutePath);
        if (isset($known[$key]) && is_string($known[$key])) {
            $parts = explode('|', $known[$key], 3);
            if (count($parts) === 3 && (int) $parts[0] === $mtime && (int) $parts[1] === $size && $parts[2] !== '') {
                return $parts[2];
            }
        }
        $hash = @sha1_file($absolutePath);
        if (!is_string($hash) || $hash === '') {
            return '';
        }
        unset($known[$key]);
        $known[$key] = $mtime . '|' . $size . '|' . $hash;
        $max = defined('WPC_CRIT_SHEET_HASHES_MAX') ? (int) WPC_CRIT_SHEET_HASHES_MAX : 600;
        while (count($known) > $max) {
            reset($known);
            unset($known[key($known)]);
        }
        $dirty = true;
        if (!$registered && function_exists('update_option')) {
            $registered = true;
            $save = function () use (&$known, &$dirty) {
                if ($dirty) {
                    $dirty = false;
                    update_option('wpc_crit_sheet_hashes', $known, false);
                }
            };
            if (function_exists('add_action')) {
                add_action('shutdown', $save, 0);
            } else {
                $save();
            }
        }
        return $hash;
    }
}
if (!function_exists('wpc_crit_corpus_device')) {
    

    function wpc_crit_corpus_device()
    {
        return (function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile()) ? 'mobile' : 'desktop';
    }
}
if (!function_exists('wpc_crit_push_params')) {
    




    function wpc_crit_push_params()
    {
        return ['criticalcombine', 'testcompliant'];
    }
}
if (!function_exists('wpc_crit_push_url_key')) {
    
















    function wpc_crit_push_url_key($pageUrl = '')
    {
        try {
            if (!class_exists('wps_ic_url_key')) {
                return '';
            }
            $pageUrl = (string) $pageUrl;
            if ($pageUrl === '' && method_exists('wps_ic_url_key', 'requestUrl')) {
                $pageUrl = (string) wps_ic_url_key::requestUrl();
            }
            if ($pageUrl === '') {
                return '';
            }
            $urlParts = explode('?', $pageUrl, 2);
            $query = isset($urlParts[1]) ? (string) $urlParts[1] : '';
            if ($query !== '') {
                $queryArgs = [];
                parse_str($query, $queryArgs);
                foreach (array_keys($queryArgs) as $name) {
                    if (in_array(strtolower((string) $name), wpc_crit_push_params(), true)) {
                        unset($queryArgs[$name]);
                    }
                }
                $query = http_build_query($queryArgs);
            }
            $pageUrl = $urlParts[0] . ($query !== '' ? '?' . $query : '');

            return ltrim((string) (new wps_ic_url_key())->setup($pageUrl), '/');
        } catch (\Throwable $e) {
            return '';
        }
    }
}
if (!function_exists('wpc_crit_personal_path')) {
    function wpc_crit_personal_path($url)
    {
        $path = rawurldecode((string) parse_url((string) $url, PHP_URL_PATH));
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '' || $segment === '.') { continue; }
            if ($segment === '..') { array_pop($parts); continue; }
            $parts[] = strtolower($segment);
        }
        return '/' . implode('/', $parts) . '/';
    }

    function wpc_crit_personal_page($url = '')
    {
        $current = (string) (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/');
        $url = $url !== '' ? (string) $url : $current;
        $path = wpc_crit_personal_path($url);
        if ($path === wpc_crit_personal_path($current)) {
            foreach (['is_account_page', 'is_checkout', 'is_cart', 'is_checkout_pay_page', 'is_order_received_page'] as $condition) {
                if (function_exists($condition) && $condition()) { return true; }
            }
        }
        $homePath = function_exists('home_url') ? wpc_crit_personal_path(home_url('/')) : '//';
        $prefixes = [];
        foreach (['my-account', 'account', 'checkout', 'cart', 'order', 'orders', 'order-pay', 'order-received', 'view-order'] as $name) {
            $prefixes[] = rtrim($homePath, '/') . '/' . $name . '/';
        }
        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        foreach (['myaccount', 'checkout', 'cart'] as $page) {
            if (function_exists('wc_get_page_id')) {
                $id = (int) wc_get_page_id($page);
                if ($id > 0 && isset($query['page_id']) && is_scalar($query['page_id']) && (string) $query['page_id'] === (string) $id) {
                    return true;
                }
            }
            if (function_exists('wc_get_page_permalink')) {
                $permalink = (string) wc_get_page_permalink($page);
                if ($permalink !== '' && wpc_crit_personal_path($permalink) !== $homePath) {
                    $prefixes[] = wpc_crit_personal_path($permalink);
                }
            }
        }
        if (function_exists('wpc_policy_cohort') && wpc_policy_cohort('crit_personal_paths') === 1 && function_exists('wpc_policy_list')) {
            foreach (wpc_policy_list('crit_personal_paths') as $extra) {
                $prefixes[] = wpc_crit_personal_path(rtrim($homePath, '/') . '/' . $extra);
            }
        }
        foreach ($prefixes as $prefix) {
            if (strpos($path, $prefix) === 0) { return true; }
        }
        return false;
    }
}

if (!function_exists('wpc_saved_page_read')) {
    



















    
    function wpc_saved_page_file($urlKey, $mobile = false)
    {
        return rtrim(WPS_IC_CRITICAL, '/') . '/' . ltrim((string) $urlKey, '/') . '/' . ($mobile ? 'page_mobile' : 'page') . '.html_gzip';
    }

    
    function wpc_saved_page_current($mtime)
    {
        $mtime = (int) $mtime;
        $maxAge = (int) apply_filters('wpc_saved_page_max_age', 7 * 86400);
        return $mtime > 0 && $mtime > (int) get_option('wpc_saved_pages_retired_at', 0)
            && ($maxAge <= 0 || time() - $mtime <= $maxAge);
    }

    




    function wpc_saved_page_read($urlKey, $mobile = false, &$mtime = null, &$cssLanes = null, $anonymous = false)
    {
        $mtime = 0;
        $cssLanes = [];
        $lock = false;
        try {
            $urlKey = ltrim((string) $urlKey, '/');
            if ($urlKey === '' || strpos($urlKey, '..') !== false || !defined('WPS_IC_CRITICAL') || !function_exists('gzdecode')) {
                return '';
            }
            $pageUrl = class_exists('wps_ic_url_key') ? (string) wps_ic_url_key::getUrlFromKey($urlKey) : '';
            if ($pageUrl !== '' && wpc_crit_personal_page($pageUrl)) { return ''; }
            $file = wpc_saved_page_file($urlKey, $mobile);
            if (func_num_args() >= 4 && is_dir(dirname($file))) {
                $lock = @fopen($file . '.lock', 'c');
                if ($lock && !@flock($lock, LOCK_SH | LOCK_NB)) { @fclose($lock); $lock = false; }
            }
            for ($attempt = 0; $attempt < 2; $attempt++) {
                clearstatcache(true, $file);
                $before = (int) @filemtime($file);
                if (!wpc_saved_page_current($before)) {
                    return '';
                }
                $gzip = (string) @file_get_contents($file);
                if ($anonymous && !wpc_saved_page_anonymous_bytes($gzip)) {
                    return '';
                }
                $html = (string) @gzdecode($gzip);
                clearstatcache(true, $file);
                if ((int) @filemtime($file) !== $before) {
                    continue;
                }
                if (stripos($html, '<body') === false || stripos($html, '</html>') === false) {
                    return '';
                }
                $mtime = $before;
                if ($lock) {
                    $meta = json_decode((string) @file_get_contents(wpc_saved_page_lanes_file($urlKey, $mobile)), true);
                    if (is_array($meta) && isset($meta['hash'], $meta['value']) && $meta['hash'] === sha1($html) && is_array($meta['value'])) { $cssLanes = $meta['value']; }
                }
                return $html;
            }
            return '';
        } catch (\Throwable $e) {
            return '';
        } finally {
            if ($lock) { @flock($lock, LOCK_UN); @fclose($lock); }
        }
    }

    
    function wpc_saved_page_cookies_ok($variants = false)
    {
        if (class_exists('wps_cacheHtml') && method_exists('wps_cacheHtml', 'wpc_matched_personal_cookie')
            && wps_cacheHtml::wpc_matched_personal_cookie() !== '') {
            return false;
        }
        if (!class_exists('wps_ic_url_key')) {
            return !$variants;
        }
        $excluded = wps_ic_url_key::excludeCookies();
        foreach (array_keys((array) $_COOKIE) as $name) {
            foreach ($excluded as $cookie) {
                $matches = substr((string) $cookie, -1) === '_'
                    ? stripos((string) $name, (string) $cookie) === 0
                    : strcasecmp((string) $name, (string) $cookie) === 0;
                if ($matches) {
                    return false;
                }
            }
        }
        if (!$variants || empty($_COOKIE)) {
            return true;
        }
        if (wps_ic_url_key::cookieSuffix() !== '') {
            return false;
        }
        foreach (array_merge(wps_ic_url_key::mandatoryCookies(), wps_ic_url_key::cacheCookies()) as $cookie) {
            foreach (array_keys((array) $_COOKIE) as $name) {
                if (substr((string) $cookie, -1) === '_'
                    ? strpos((string) $name, (string) $cookie) === 0 : (string) $name === (string) $cookie) {
                    return false;
                }
            }
        }
        return true;
    }

    
    function wpc_saved_page_anonymous_bytes($gzip)
    {
        return substr($gzip, 0, 4) === "\x1f\x8b\x08\x10" && substr($gzip, 10, 14) === "wpc-anonymous\0";
    }

    
    function wpc_render_unshared_why()
    {
        return isset($GLOBALS['wpc_render_unshared']) ? (string) $GLOBALS['wpc_render_unshared'] : '';
    }

    
    function wpc_render_cache_only_why()
    {
        return isset($GLOBALS['wpc_cache_only']) ? (string) $GLOBALS['wpc_cache_only'] : '';
    }

    



    function wpc_cache_only_mark($why)
    {
        if (!isset($GLOBALS['wpc_cache_only']) || (string) $GLOBALS['wpc_cache_only'] === '') {
            $GLOBALS['wpc_cache_only'] = (string) $why;
        }
        if (empty($GLOBALS['wpc_cache_only_armed']) && function_exists('add_action')) {
            $GLOBALS['wpc_cache_only_armed'] = true;
            add_action('shutdown', 'wpc_cache_only_publish', PHP_INT_MIN);
        }
    }

    



    function wpc_cache_only_publish()
    {
        if (wpc_render_cache_only_why() === '' || defined('DONOTCACHEPAGE')) {
            return;
        }
        define('DONOTCACHEPAGE', true);
        $GLOBALS['wpc_cache_only_published'] = true;
    }

    
    function wpc_render_dncp_foreign()
    {
        return defined('DONOTCACHEPAGE') && DONOTCACHEPAGE && empty($GLOBALS['wpc_cache_only_published']);
    }

    
    function wpc_render_store_refused()
    {
        return ((defined('DONOTCACHEPAGE') && DONOTCACHEPAGE) || wpc_render_cache_only_why() !== '')
            && !wpc_render_force_dncp();
    }

    function wpc_force_dncp_allowed($url = '')
    {
        if (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('cache_force_dncp') !== 1
            || !function_exists('wpc_policy_list') || !class_exists('wps_ic_url_key')
            || wps_ic_url_key::sessionCookieMatch() !== '' || !wpc_saved_page_cookies_ok(true)
            || (function_exists('is_user_logged_in') && is_user_logged_in())
            || (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] !== 'GET')) {
            return false;
        }
        $lists = wpc_policy_get('wpc_lists', null);
        $raw = is_array($lists) ? ($lists['cache_force_dncp_urls'] ?? null) : null;
        if (!is_array($raw) || $raw === []) { return false; }
        $home = parse_url((string) home_url('/'));
        foreach ($raw as $entry) {
            if (!wpc_policy_list_entry_ok('cache_force_dncp_urls', $entry)) { return false; }
            $parts = parse_url($entry);
            if (($parts['scheme'] ?? '') !== 'https'
                || strtolower((string) ($parts['host'] ?? '')) !== strtolower((string) ($home['host'] ?? ''))
                || isset($parts['query']) || isset($parts['fragment'])) { return false; }
        }
        if ($url === '') {
            if (!empty($_SERVER['QUERY_STRING']) || strpos((string) ($_SERVER['REQUEST_URI'] ?? ''), '?') !== false
                || !function_exists('wpc_request_host_is_home') || !wpc_request_host_is_home()) { return false; }
        } else {
            $parts = parse_url($url);
            if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
                || strtolower((string) ($parts['host'] ?? '')) !== strtolower((string) ($home['host'] ?? ''))
                || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) { return false; }
        }
        $reader = new wps_ic_url_key();
        $key = ltrim((string) $reader->setup($url), '/');
        foreach (wpc_policy_list('cache_force_dncp_urls') as $entry) {
            if ($key !== '' && $key === ltrim((string) $reader->setup($entry), '/')) { return true; }
        }
        return false;
    }

    function wpc_render_force_dncp()
    {
        return function_exists('did_action') && did_action('wp') && wpc_force_dncp_allowed()
            && wpc_render_dncp_foreign() && wpc_render_unshared_why() === '' && wpc_render_cache_only_why() === ''
            && !wpc_crit_personal_page() && !wpc_crit_foreign_personal_page();
    }

    function wpc_crit_foreign_personal_page()
    {
        foreach (['is_order_received_page', 'edd_is_checkout', 'edd_is_success_page', 'edd_is_failed_transaction_page', 'edd_is_purchase_history_page'] as $condition) {
            if (function_exists($condition) && $condition()) { return true; }
        }
        if (!function_exists('edd_get_option')) { return false; }
        $path = wpc_crit_personal_path($_SERVER['REQUEST_URI'] ?? '/');
        $homePath = function_exists('home_url') ? wpc_crit_personal_path(home_url('/')) : '//';
        $query = [];
        parse_str((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_QUERY), $query);
        foreach (['purchase_page', 'success_page', 'failure_page', 'purchase_history_page'] as $name) {
            $id = (int) edd_get_option($name, 0);
            if ($id < 1) { continue; }
            if (isset($query['page_id']) && is_scalar($query['page_id']) && (string) $query['page_id'] === (string) $id) { return true; }
            if (function_exists('get_permalink')) {
                $permalink = (string) get_permalink($id);
                if ($permalink !== '' && wpc_crit_personal_path($permalink) !== $homePath && wpc_crit_personal_path($permalink) === $path) { return true; }
            }
        }
        return false;
    }

    function wpc_crit_input_refusal($variants = false)
    {
        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
        if ($method !== 'GET') {
            return 'method';
        }
        if (function_exists('wpc_lever_test_active') && wpc_lever_test_active()) {
            return 'lever-test';
        }
        if (wpc_render_unshared_why() !== '') {
            return 'unshared:' . wpc_render_unshared_why();
        }
        if (function_exists('wpc_request_host_is_home') && !wpc_request_host_is_home()) {
            return 'foreign-host';
        }
        if (function_exists('is_user_logged_in') && is_user_logged_in()) {
            return 'logged-in';
        }
        if (wpc_crit_personal_page()) {
            return 'personal';
        }
        if (function_exists('wpc_pipeline_admission_ok') && !wpc_pipeline_admission_ok()) {
            return 'query';
        }
        if (!wpc_saved_page_cookies_ok($variants)) {
            return 'cookie';
        }
        if (wpc_render_dncp_foreign()) {
            if (!wpc_crit_ignore_dncp()) { return 'donotcachepage'; }
            if (wps_ic_url_key::sessionCookieMatch() !== '') { return 'cookie'; }
            if (wpc_crit_foreign_personal_page()) { return 'personal'; }
        }
        return '';
    }

    








    function wpc_saved_page_keep($urlKey)
    {
        $lock = false;
        try {
            $urlKey = ltrim((string) $urlKey, '/');
            $html = isset($GLOBALS['wpc_pristine_buffer_html']) ? $GLOBALS['wpc_pristine_buffer_html'] : '';
            if ($urlKey === '' || strpos($urlKey, '..') !== false || !is_string($html) || strlen($html) < 1024
                || stripos($html, '<body') === false || stripos($html, '</html>') === false
                || strlen($html) > (int) apply_filters('wpc_push_corpus_cap', 8388608)
                || !defined('WPS_IC_CRITICAL') || !function_exists('gzencode') || !class_exists('wps_ic_url_key')) {
                return false;
            }
            $afterResponse = function_exists('wpc_dispatch_after_response_on') && wpc_dispatch_after_response_on();
            $refused = wpc_crit_input_refusal($afterResponse);
            if ($refused === 'foreign-host') {
                wpc_saved_page_refused_note($urlKey, 'foreign-host', [
                    'host' => substr((string) preg_replace('/[^a-z0-9.:\[\]_-]/', '', strtolower((string) (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : ''))), 0, 80),
                    'forwarded' => substr((string) preg_replace('/[^a-z0-9.:,\[\]_ -]/', '', strtolower((string) (isset($_SERVER['HTTP_X_FORWARDED_HOST']) ? $_SERVER['HTTP_X_FORWARDED_HOST'] : ''))), 0, 80),
                ]);
                return false;
            }
            if ($refused !== '') {
                $fields = wpc_dncp_fields(true);
                if (($refused === 'donotcachepage' || ($fields !== [] && (($fields['origin'] ?? '') === 'own' || in_array($refused, ['cookie', 'personal'], true))))
                    && ltrim(wps_ic_url_key::critRequestKey(), '/') === $urlKey) {
                    $why = ($fields['origin'] ?? '') === 'own' ? 'donotcachepage' : $refused;
                    wpc_saved_page_refused_note($urlKey, $why, ['key' => $urlKey] + $fields);
                }
                return false;
            }
            if (ltrim(wps_ic_url_key::critRequestKey(), '/') !== $urlKey) {
                return false;
            }
            $mobile = function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile();
            $file = wpc_saved_page_file($urlKey, $mobile);
            $written = (int) @filemtime($file);
            if ($written > 0 && time() - $written < 60 && wpc_saved_page_current($written)) {
                if ($afterResponse) {
                    wpc_dispatch_after_response_render($urlKey, $mobile);
                }
                return false;
            }
            $dir = dirname($file);
            if (!is_dir($dir) && !@mkdir($dir, 0777, true)) {
                return false;
            }
            $lock = @fopen($file . '.lock', 'c');
            if (!$lock || !@flock($lock, LOCK_EX | LOCK_NB)) { return false; }
            $tmp = $file . '.tmp.' . wpc_host_call('getmypid') . '.' . substr(md5(uniqid('', true)), 0, 8);
            $gzip = gzencode($html, 6);
            if ($afterResponse && is_string($gzip)) {
                $gzip[3] = "\x10";
                $gzip = substr($gzip, 0, 10) . "wpc-anonymous\0" . substr($gzip, 10);
            }
            if (wpc_fs_put($tmp, $gzip) === false || !@rename($tmp, $file)) {
                @unlink($tmp);
                return false;
            }
            $lanesFile = wpc_saved_page_lanes_file($urlKey, $mobile);
            @unlink($lanesFile);
            if (!empty($GLOBALS['wpc_css_lanes_render']['active'])) {
                $GLOBALS['wpc_css_lanes_render']['saved'][] = ['key' => $urlKey, 'mobile' => $mobile, 'hash' => sha1($html), 'lock' => $lock];
                $lock = false;
            }
            if (!@is_file($dir . '/tpl.txt') && function_exists('wpc_compute_tpl_key') && function_exists('wpc_crit_meta_write')) {
                $tplKey = trim((string) wpc_compute_tpl_key());
                if ($tplKey !== '' && (!function_exists('wpc_used_css_key_valid') || wpc_used_css_key_valid($tplKey))) {
                    wpc_crit_meta_write($dir . '/tpl.txt', $tplKey);
                }
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('page-saved', $urlKey, '', ['device' => $mobile ? 'mobile' : 'desktop', 'bytes' => strlen($html)] + wpc_dncp_fields());
            }
            
            @unlink(wpc_saved_page_missing_file($urlKey));
            if ($mobile) {
                @unlink(wpc_phone_wait_file($urlKey));
                wpc_phone_wait_saved($urlKey);
            }
            $dropNote = wpc_saved_page_dropped_file($urlKey, $mobile);
            if ($dropNote !== '' && @is_file($dropNote)) {
                $dropped = wpc_saved_page_dropped_note($urlKey, $mobile);
                if (!($dropped !== [] && $dropped['why'] === 'sheet-gone' && wpc_saved_page_gone_sheets($html) !== [])) {
                    @unlink($dropNote);
                }
            }
            $refusal = get_option('wpc_saved_page_refusal', false);
            if ($refusal !== false && (!is_array($refusal) || !isset($refusal['key']) || $refusal['key'] === $urlKey)) {
                delete_option('wpc_saved_page_refusal');
            }
            if (function_exists('wpc_home_first_saved')) {
                wpc_home_first_saved($urlKey);
            }
            if ($afterResponse) {
                wpc_dispatch_after_response_render($urlKey, $mobile);
            }
            return true;
        } catch (\Throwable $e) {
            return false;
        } finally {
            if ($lock) { @flock($lock, LOCK_UN); @fclose($lock); }
        }
    }

    








    function wpc_saved_page_refused_note($urlKey, $why, array $layers = [])
    {
        if (!function_exists('update_option') || !function_exists('wpc_fs_update') || !defined('WPS_IC_CACHE')) {
            return;
        }
        $now = time();
        $note = ['why' => (string) $why, 't' => $now] + array_intersect_key($layers, ['host' => 1, 'forwarded' => 1, 'key' => 1, 'origin' => 1, 'source' => 1]);
        if (in_array($layers['origin'] ?? '', ['own', 'foreign'], true) && wpc_crit_ignore_dncp()) {
            $GLOBALS['wpc_saved_page_refusal_request'][get_current_blog_id()] = $note;
        }
        $held = get_option('wpc_saved_page_refusal', []);
        if (is_array($held) && !empty($held['why']) && $held['why'] !== $why
            && ($why === 'donotcachepage' || $held['why'] === 'foreign-host') && (int) ($held['t'] ?? 0) > $now - DAY_IN_SECONDS) {
            return;
        }
        $dir = function_exists('wpc_belt_rx_dir') ? wpc_belt_rx_dir() : '';
        if ($dir === '') {
            return;
        }
        $clock = $dir . '/save-refused-' . md5((string) $why);
        if ($why === 'donotcachepage') {
            $seen = explode(' ', trim((string) @file_get_contents($clock)));
            if (count($seen) === 2 && ctype_digit($seen[0]) && ctype_digit($seen[1]) && $now - (int) $seen[0] < HOUR_IN_SECONDS) {
                return;
            }
        }
        if (!@is_dir($dir) && !@mkdir($dir, 0755, true) && !@is_dir($dir)) {
            return;
        }
        $optionDue = !is_array($held) || (int) ($held['t'] ?? 0) <= $now - HOUR_IN_SECONDS
            || ($why === 'foreign-host' && ($held['why'] ?? '') !== 'foreign-host');
        list($stored, $count) = wpc_fs_update($clock, function ($current) use ($now) {
            $parts = explode(' ', trim((string) $current));
            $valid = count($parts) === 2 && ctype_digit($parts[0]) && ctype_digit($parts[1]);
            $lineAt = $valid ? (int) $parts[0] : 0;
            $count = ($valid ? (int) $parts[1] : 0) + 1;
            return $now - $lineAt >= HOUR_IN_SECONDS ? [$now . ' 0', $count] : [$lineAt . ' ' . $count, 0];
        }, true);
        if (!$stored || (int) $count < 1) {
            return;
        }
        if ($optionDue) {
            update_option('wpc_saved_page_refusal', $note, false);
            unset($GLOBALS['wpc_saved_page_refusal_request'][get_current_blog_id()]);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('page-save-refused', (string) $urlKey, '', ['why' => (string) $why, 'n' => (int) $count] + array_diff_key($layers, ['key' => 1]));
        }
    }

    function wpc_saved_page_refusal_read($urlKey = '')
    {
        $request = $GLOBALS['wpc_saved_page_refusal_request'][get_current_blog_id()] ?? [];
        if (wpc_crit_ignore_dncp() && !empty($request['key'])
            && ($urlKey === '' || $request['key'] === ltrim((string) $urlKey, '/'))) {
            return $request;
        }
        return get_option('wpc_saved_page_refusal', []);
    }

    









    function wpc_saved_page_absent_why($urlKey)
    {
        $urlKey = ltrim((string) $urlKey, '/');
        if ($urlKey !== '' && strpos($urlKey, '..') === false && defined('WPS_IC_CRITICAL')) {
            foreach ([false, true] as $mobile) {
                $mtime = (int) @filemtime(wpc_saved_page_file($urlKey, $mobile));
                if ($mtime > 0) {
                    if (!wpc_saved_page_current($mtime)) {
                        return $mtime <= (int) get_option('wpc_saved_pages_retired_at', 0) ? 'retired' : 'aged';
                    }
                    return wpc_saved_page_read($urlKey, $mobile) === '' ? 'unreadable' : 'present';
                }
                $dropped = wpc_saved_page_dropped_note($urlKey, $mobile);
                if ($dropped !== []) {
                    return 'dropped:' . $dropped['why'];
                }
            }
        }
        $refusal = wpc_saved_page_refusal_read($urlKey);
        if (is_array($refusal) && !empty($refusal['why']) && (int) ($refusal['t'] ?? 0) > time() - DAY_IN_SECONDS
            && (!isset($refusal['key']) || $refusal['key'] === $urlKey)) {
            return 'refused:' . $refusal['why'];
        }
        return 'unsaved';
    }

    function wpc_saved_page_refusal_fields($urlKey = '')
    {
        if (!wpc_crit_ignore_dncp()) { return []; }
        $note = wpc_saved_page_refusal_read($urlKey);
        if (!is_array($note) || !in_array($note['why'] ?? '', ['donotcachepage', 'cookie', 'personal'], true)
            || !in_array($note['origin'] ?? '', ['own', 'foreign'], true)) { return []; }
        $urlKey = $urlKey !== '' ? ltrim((string) $urlKey, '/') : (string) ($note['key'] ?? '');
        $saved = 'refused:' . $note['why'];
        if ($urlKey === '' || wpc_saved_page_absent_why($urlKey) !== $saved) { return []; }
        return ['saved' => $saved, 'origin' => $note['origin']] + array_intersect_key($note, ['source' => 1]);
    }

    
    function wpc_saved_pages_retire($why)
    {
        if (!function_exists('update_option')) {
            return;
        }
        update_option('wpc_saved_pages_retired_at', time(), false);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('saved-pages-retired', '', '', ['why' => substr((string) $why, 0, 32)]);
        }
    }

    
    function wpc_saved_pages_on_post_status($newStatus, $oldStatus, $post)
    {
        if (($newStatus !== 'publish' && $oldStatus !== 'publish') || !is_object($post) || !isset($post->post_type)) {
            return;
        }
        $template = class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'wpc_template_post_types')
            && in_array((string) $post->post_type, (array) wps_ic_cache::wpc_template_post_types(), true);
        if (!$template && function_exists('is_post_type_viewable') && !is_post_type_viewable($post->post_type)) {
            return;
        }
        wpc_saved_pages_retire('post-' . $newStatus);
    }

    
    function wpc_device_conditional_marker($html)
    {
        foreach (['jedv-enabled--yes'] as $marker) {
            if (preg_match('/\bclass\s*=\s*["\'][^"\']*(?<![\w-])' . preg_quote($marker, '/') . '(?![\w-])/i', (string) $html) === 1) {
                return $marker;
            }
        }
        return '';
    }

    function wpc_phone_wait_file($urlKey)
    {
        $urlKey = ltrim((string) $urlKey, '/');
        if ($urlKey === '' || strpos($urlKey, '..') !== false || !defined('WPS_IC_CRITICAL')) {
            return '';
        }
        return rtrim(WPS_IC_CRITICAL, '/') . '/' . $urlKey . '/phone_wait.txt';
    }

    







    function wpc_phone_wait_bound()
    {
        return 1500;
    }

    
    function wpc_phone_wait_saved($urlKey)
    {
        $urlKey = ltrim((string) $urlKey, '/');
        $record = function_exists('wpc_gen_repush_records') ? (wpc_gen_repush_records()[$urlKey] ?? null) : null;
        if ($urlKey === '' || !is_array($record) || strpos((string) ($record['k'] ?? ''), 'p') === false || isset($record['f'])) {
            return;
        }
        $at = time() + 5 + (int) (hexdec(substr(md5($urlKey), 0, 4)) % 25);
        $existing = (int) wp_next_scheduled('wpc_crit_redispatch', [$urlKey]);
        if ($existing > $at) {
            wp_unschedule_event($existing, 'wpc_crit_redispatch', [$urlKey]);
            wp_schedule_single_event($at, 'wpc_crit_redispatch', [$urlKey]);
            $records = wpc_gen_repush_records();
            $records[$urlKey]['at'] = $at;
            wpc_gen_repush_save($records);
        }
    }

    function wpc_phone_wait_step($urlKey, $url, $marker)
    {
        $urlKey = ltrim((string) $urlKey, '/');
        $file = wpc_phone_wait_file($urlKey);
        if ($file === '') {
            return '';
        }
        $now = time();
        $state = json_decode((string) @file_get_contents($file), true);
        if (!is_array($state) || $now - (int) ($state['t'] ?? 0) > DAY_IN_SECONDS) {
            $state = ['t' => $now, 'n' => 0];
        }
        $state['n'] = (int) ($state['n'] ?? 0);
        $bound = $now - (int) $state['t'] > wpc_phone_wait_bound();
        if (!$bound) {
            $state['n']++;
            if (!is_dir(dirname($file))) {
                @mkdir(dirname($file), 0777, true);
            }
            if (function_exists('wpc_crit_meta_write')) {
                wpc_crit_meta_write($file, (string) json_encode($state));
            }
            wpc_saved_page_phone_wanted($urlKey, (string) $url);
            if (function_exists('wpc_gen_repush_defer')) {
                wpc_gen_repush_defer($urlKey, $now + 240 + (int) (hexdec(substr(md5($urlKey), 0, 4)) % 20), 'phone-wait', 'p');
            }
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('phone-wait', $urlKey, '', ['state' => $bound ? 'bound' : 'pending', 'n' => $state['n'], 'marker' => $marker]);
        }
        return $bound ? 'bound' : 'pending';
    }

    
    function wpc_saved_page_phone_wanted($urlKey, $url = '')
    {
        $urlKey = ltrim((string) $urlKey, '/');
        if ($urlKey === '' || strpos($urlKey, '..') !== false || get_transient('wpc_phone_wanted_' . md5($urlKey))) {
            return;
        }
        set_transient('wpc_phone_wanted_' . md5($urlKey), 1, 600);
        if (defined('WPS_IC_CACHE') && class_exists('wps_cacheHtml') && method_exists('wps_cacheHtml', 'wpc_stale_mark_page')) {
            wps_cacheHtml::wpc_stale_mark_page($urlKey);
        }
        if ((string) $url !== '' && function_exists('wpc_warm_url_queue')) {
            wpc_warm_url_queue((string) $url, 'phone-copy');
        }
    }

    





    function wpc_saved_page_wanted($urlKey)
    {
        try {
            $urlKey = ltrim((string) $urlKey, '/');
            if ($urlKey === '' || strpos($urlKey, '..') !== false
                || (function_exists('get_transient') && get_transient('wpc_page_wanted_' . md5($urlKey)))) {
                return;
            }
            if (function_exists('set_transient')) {
                set_transient('wpc_page_wanted_' . md5($urlKey), 1, 600);
            }
            $copies = 0;
            $mirror = 0;
            if (defined('WPS_IC_CACHE') && class_exists('wps_cacheHtml') && method_exists('wps_cacheHtml', 'wpc_stale_mark_page')) {
                $marked = wps_cacheHtml::wpc_stale_mark_page($urlKey);
                $copies = (int) $marked['renamed'];
                $mirror = (int) $marked['mirror'];
            }
            $crit = defined('WPS_IC_CRITICAL') && @is_file(rtrim(WPS_IC_CRITICAL, '/') . '/' . $urlKey . '/critical_desktop.css');
            if ($crit && function_exists('wpc_crit_invalidate')) {
                wpc_crit_invalidate($urlKey, 'no-page', 'stale');
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('page-wanted', $urlKey, '', ['copies' => $copies, 'mirror' => $mirror, 'crit' => $crit ? 1 : 0]);
            }
        } catch (\Throwable $e) {
        }
    }

    
    function wpc_saved_page_dropped_file($urlKey, $mobile = false)
    {
        $urlKey = ltrim((string) $urlKey, '/');
        if ($urlKey === '' || strpos($urlKey, '..') !== false || !defined('WPS_IC_CRITICAL')) {
            return '';
        }
        return rtrim(WPS_IC_CRITICAL, '/') . '/' . $urlKey . '/' . ($mobile ? 'page_mobile_dropped.txt' : 'page_dropped.txt');
    }

    
    function wpc_saved_page_dropped_note($urlKey, $mobile = false)
    {
        $file = wpc_saved_page_dropped_file($urlKey, $mobile);
        $parts = $file === '' ? [] : explode(' ', trim((string) @file_get_contents($file)));
        if (count($parts) !== 2 || $parts[0] === '' || !ctype_digit($parts[1])) {
            return [];
        }
        return ['why' => $parts[0], 'at' => (int) $parts[1]];
    }

    









    function wpc_saved_page_drop($urlKey, $why, $mobile = null)
    {
        try {
            $urlKey = ltrim((string) $urlKey, '/');
            if ($urlKey === '' || strpos($urlKey, '..') !== false || !defined('WPS_IC_CRITICAL')) {
                return;
            }
            $reasons = is_array($why) ? $why : ['desktop' => $why, 'mobile' => $why];
            $first = '';
            foreach ($mobile === null ? [false, true] : [(bool) $mobile] as $device) {
                $reason = isset($reasons[$device ? 'mobile' : 'desktop']) ? $reasons[$device ? 'mobile' : 'desktop'] : reset($reasons);
                $reason = substr((string) preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $reason)), 0, 32);
                if ($reason === '') {
                    $reason = 'unknown';
                }
                $file = wpc_saved_page_file($urlKey, $device);
                if (!@is_file($file)) { continue; }
                $pageLock = @fopen($file . '.lock', 'c');
                try {
                    if (!$pageLock || !@flock($pageLock, LOCK_EX | LOCK_NB) || !@unlink($file)) { continue; }
                    @unlink(wpc_saved_page_lanes_file($urlKey, $device));
                    $first = $first === '' ? $reason : $first;
                    if (function_exists('wpc_crit_meta_write')) {
                        wpc_crit_meta_write(wpc_saved_page_dropped_file($urlKey, $device), $reason . ' ' . time());
                    }
                } finally {
                    if ($pageLock) { @flock($pageLock, LOCK_UN); @fclose($pageLock); }
                }
            }
            $why = $first;
            if (function_exists('delete_transient')) {
                delete_transient('wpc_page_wanted_' . md5($urlKey));
            }
            if ($why !== '' && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('saved-page-dropped', $urlKey, '', ['why' => $why, 'device' => $mobile === null ? 'both' : ($mobile ? 'mobile' : 'desktop')]);
            }
            wpc_saved_page_wanted($urlKey);
        } catch (\Throwable $e) {
        }
    }

    




    function wpc_saved_page_source_mtime($url)
    {
        $url = (string) strtok((string) $url, '?');
        if ($url === '' || !function_exists('get_post_modified_time') || !function_exists('get_post_status')) {
            return 0;
        }
        $postId = 0;
        if (function_exists('home_url') && rtrim($url, '/') === rtrim((string) home_url('/'), '/')) {
            $postId = get_option('show_on_front') === 'page' ? (int) get_option('page_on_front') : 0;
        } elseif (function_exists('url_to_postid')) {
            $postId = (int) url_to_postid($url);
        }
        if ($postId <= 0 || get_post_status($postId) !== 'publish') {
            return 0;
        }
        return (int) get_post_modified_time('U', true, $postId);
    }

    







    function wpc_saved_page_gone_sheets($html)
    {
        $gone = [];
        try {
            if (!is_string($html) || stripos($html, '<link') === false || !class_exists('wps_ic_crit_corpus')
                || !function_exists('content_url') || !defined('WP_CONTENT_DIR')
                || !preg_match_all('/<link\b[^>]*>/i', $html, $tags)) {
                return [];
            }
            $storePath = '/' . trim((string) parse_url((string) content_url('cache/'), PHP_URL_PATH), '/') . '/';
            $storeLinks = !function_exists('wpc_cmb_kill_on') || !wpc_cmb_kill_on();
            $corpus = null;
            $seen = [];
            foreach ($tags[0] as $tag) {
                if (!preg_match_all('/([a-z][a-z0-9:_-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $tag, $pairs, PREG_SET_ORDER)) {
                    continue;
                }
                $attrs = [];
                foreach ($pairs as $pair) {
                    $name = strtolower($pair[1]);
                    if (!isset($attrs[$name])) {
                        $attrs[$name] = isset($pair[4]) && $pair[4] !== '' ? $pair[4] : (isset($pair[3]) && $pair[3] !== '' ? $pair[3] : $pair[2]);
                    }
                }
                $rel = preg_split('/\s+/', strtolower(trim(isset($attrs['rel']) ? $attrs['rel'] : '')));
                $style = in_array('stylesheet', $rel, true)
                    || (in_array('preload', $rel, true) && isset($attrs['as']) && strtolower(trim($attrs['as'])) === 'style')
                    || ($storeLinks && preg_grep('/^wpc-[a-z]+-stylesheet$/', $rel) !== []);
                $sheetHref = '';
                foreach ($storeLinks ? ['href', 'data-wpc-rest', 'data-wpc-lf-href'] : ['href'] as $hrefName) {
                    if (!empty($attrs[$hrefName])) {
                        $sheetHref = $attrs[$hrefName];
                        break;
                    }
                }
                if (!$style || $sheetHref === '') {
                    continue;
                }
                if ($corpus === null) {
                    $corpus = new wps_ic_crit_corpus();
                }
                $path = (string) strtok($corpus->corpus_own_path($sheetHref), '?');
                if ($path === '' || strpos($path, $storePath) !== 0 || isset($seen[$path])) {
                    continue;
                }
                $seen[$path] = 1;
                $inside = substr($path, strlen($storePath));
                if ($inside === '' || substr($inside, -1) === '/') {
                    continue;
                }
                if (!@is_file(rtrim(WP_CONTENT_DIR, '/') . '/cache/' . $inside)) {
                    $gone[] = $path;
                    if (count($gone) >= 3) {
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        return $gone;
    }

    









    function wpc_saved_page_stale($urlKey, $mobile, $html, $sourceMtime, $written)
    {
        $result = ['why' => '', 'gone' => '', 'kept' => 0];
        $written = (int) $written;
        $sourceMtime = (int) $sourceMtime;
        if ($written > 0 && $sourceMtime > 0 && $written <= $sourceMtime && $sourceMtime <= time()) {
            $result['why'] = 'edited';
            return $result;
        }
        $gone = wpc_saved_page_gone_sheets($html);
        if ($gone === []) {
            return $result;
        }
        $result['gone'] = substr($gone[0], 0, 160);
        $note = wpc_saved_page_dropped_note($urlKey, $mobile);
        if ($note !== [] && $note['why'] === 'sheet-gone' && $written > $note['at']) {
            $result['kept'] = 1;
            return $result;
        }
        $result['why'] = 'sheet-gone';
        return $result;
    }

    








    function wpc_saved_page_missing_file($urlKey)
    {
        if (!defined('WPS_IC_CRITICAL') || ltrim((string) $urlKey, '/') === '') {
            return '';
        }
        return rtrim(WPS_IC_CRITICAL, '/') . '/.kicklocks/np_' . md5(ltrim((string) $urlKey, '/'));
    }

    
    function wpc_saved_page_missing_mark($urlKey)
    {
        $file = wpc_saved_page_missing_file($urlKey);
        if ($file === '') {
            return;
        }
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0777, true);
        }
        @touch($file);
    }

    
    function wpc_saved_page_missing($urlKey)
    {
        $file = wpc_saved_page_missing_file($urlKey);
        return $file !== '' && @is_file($file);
    }

    if (function_exists('add_action')) {
        add_action('transition_post_status', 'wpc_saved_pages_on_post_status', 10, 3);
        add_action('activated_plugin', function () { wpc_saved_pages_retire('plugin-activated'); });
    }
}
if (isset($GLOBALS['wpc_cache_only']) && function_exists('wpc_cache_only_mark')) {
    wpc_cache_only_mark((string) $GLOBALS['wpc_cache_only']);
}
if (!function_exists('wpc_crit_dispatch_record_read')) {
    










    function wpc_crit_dispatch_record_read($critDir)
    {
        $file = rtrim((string) $critDir, '/') . '/dispatch_record.json';
        $record = @is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
        if (!is_array($record) || empty($record['uuid']) || !is_string($record['uuid'])) {
            return [];
        }
        return $record;
    }
}
if (!function_exists('wpc_crit_dispatch_record_served')) {
    









    function wpc_crit_dispatch_record_served($critDir, $mintedUuid, $servedUuid)
    {
        $servedUuid = preg_replace('/[^A-Za-z0-9-]/', '', (string) $servedUuid);
        $record = wpc_crit_dispatch_record_read($critDir);
        if ($servedUuid === '' || $record === [] || $record['uuid'] !== (string) $mintedUuid || $servedUuid === $record['uuid']) {
            return false;
        }
        $record['served'] = $servedUuid;
        return wpc_crit_meta_write(rtrim((string) $critDir, '/') . '/dispatch_record.json', json_encode($record));
    }
}
if (!function_exists('wpc_crit_corpus_stamp_parts')) {
    
    function wpc_crit_corpus_stamp_parts($stamp)
    {
        $parts = explode('|', trim((string) $stamp), 3);
        if (count($parts) < 2 || $parts[0] === '' || $parts[1] === '') {
            return [];
        }
        return ['device' => $parts[0], 'id' => $parts[1], 'uuid' => isset($parts[2]) ? $parts[2] : ''];
    }
}
if (!function_exists('wpc_crit_corpus_record')) {
    

















    function wpc_crit_corpus_record($urlKey, $html, $device = '')
    {
        try {
            $urlKey = (string) $urlKey;
            if ($urlKey === '' || !defined('WPS_IC_CRITICAL')) {
                return '';
            }
            if (function_exists('wpc_lever_test_active') && wpc_lever_test_active()) {
                return '';
            }
            $corpusId = wpc_crit_corpus_id($html);
            if ($corpusId === '') {
                return '';
            }
            $critDir = rtrim(WPS_IC_CRITICAL, '/') . '/' . ltrim($urlKey, '/') . '/';
            if (!@is_dir($critDir)) {
                return '';
            }
            $stamp = ($device !== '' ? (string) $device : wpc_crit_corpus_device()) . '|' . $corpusId;
            $dispatchRecord = wpc_crit_dispatch_record_read($critDir);
            if ($dispatchRecord !== []) {
                $stamp .= '|' . preg_replace('/[^A-Za-z0-9-]/', '', (string) $dispatchRecord['uuid']);
            }
            if ($device === '' && $dispatchRecord !== [] && function_exists('apply_filters') && apply_filters('wpc_crit_corpus_push_keep', true)) {
                $pushed = wpc_crit_corpus_stamp_parts((string) @file_get_contents($critDir . 'corpus.txt'));
                if ($pushed !== [] && $pushed['uuid'] !== '' && $pushed['uuid'] === preg_replace('/[^A-Za-z0-9-]/', '', (string) $dispatchRecord['uuid'])) {
                    if ($pushed['id'] !== $corpusId && function_exists('wpc_cache_first_log') && function_exists('wpc_fs_put')
                        && time() - (int) @filemtime($critDir . 'cpk.txt') >= 60) {
                        wpc_fs_put($critDir . 'cpk.txt', (string) time());
                        wpc_cache_first_log('corpus-push-kept', $urlKey, '', ['pushed' => substr($pushed['id'], 0, 12),
                            'render' => substr($corpusId, 0, 12), 'uuid' => substr($pushed['uuid'], 0, 8)]);
                    }
                    return '';
                }
            }
            wpc_crit_meta_write($critDir . 'corpus.txt', $stamp);
            return $stamp;
        } catch (\Throwable $e) {
            return '';
        }
    }
}
if (!function_exists('wpc_crit_corpus_land')) {
    
























    function wpc_crit_corpus_land($critDir, $landingUuid)
    {
        $critDir = rtrim((string) $critDir, '/') . '/';
        $landingUuid = preg_replace('/[^A-Za-z0-9-]/', '', (string) $landingUuid);
        $corpusFile = $critDir . 'corpus.txt';
        $landedFile = $critDir . 'land_corpus.txt';
        $corpusPresent = @is_file($corpusFile);
        $corpus = $corpusPresent ? wpc_crit_corpus_stamp_parts((string) @file_get_contents($corpusFile)) : [];
        $claim = function ($parts) use ($landedFile, $landingUuid) {
            wpc_crit_meta_write($landedFile, $parts['device'] . '|' . $parts['id'] . ($landingUuid !== '' ? '|' . $landingUuid : ''));
        };
        if ($landingUuid !== '') {
            if ($corpus !== [] && $corpus['uuid'] === $landingUuid) {
                $claim($corpus);
                return ['by' => 'uuid', 'why' => ''];
            }
            $landed = @is_file($landedFile) ? wpc_crit_corpus_stamp_parts((string) @file_get_contents($landedFile)) : [];
            if ($landed !== [] && $landed['uuid'] === $landingUuid) {
                return ['by' => 'kept', 'why' => ''];
            }
            if ($corpus !== [] && $corpus['uuid'] !== '') {
                @unlink($landedFile);
                $record = wpc_crit_dispatch_record_read($critDir);
                return ['by' => '', 'why' => (isset($record['served']) && $record['served'] === $landingUuid) ? 'served' : 'uuid'];
            }
        }
        $dispatchedAt = (int) @file_get_contents($critDir . 'dispatch_ts.txt');
        if ($corpus !== [] && (int) @filemtime($corpusFile) >= $dispatchedAt) {
            $claim($corpus);
            return ['by' => 'time', 'why' => ''];
        }
        @unlink($landedFile);

        return ['by' => '', 'why' => $corpusPresent ? 'stale' : 'absent'];
    }
}
if (!function_exists('wpc_crit_corpus_echo')) {
    





    function wpc_crit_corpus_echo($critDir, $serviceId, $uuid, $paired = false)
    {
        $serviceId = is_string($serviceId) ? substr((string) preg_replace('/[^A-Za-z0-9:._-]/', '', $serviceId), 0, 96) : '';
        if ($serviceId === '') {
            return [];
        }
        $critDir = rtrim((string) $critDir, '/') . '/';
        $uuid = preg_replace('/[^A-Za-z0-9-]/', '', (string) $uuid);
        $recorded = '';
        foreach (['land_corpus.txt', 'corpus.txt'] as $stampFile) {
            $parts = @is_file($critDir . $stampFile) ? wpc_crit_corpus_stamp_parts((string) @file_get_contents($critDir . $stampFile)) : [];
            if ($parts !== [] && (($uuid !== '' && $parts['uuid'] === $uuid) || ($paired && $stampFile === 'land_corpus.txt'))) {
                $recorded = $parts['id'];
                break;
            }
        }
        return ['svc_corpus_id' => $serviceId, 'corpus_agree' => $recorded !== '' && $recorded === $serviceId];
    }
}
if (!function_exists('wpc_crit_corpus_verdict')) {
    













    function wpc_crit_corpus_verdict($urlKey, $html)
    {
        $urlKey = (string) $urlKey;
        if (isset($GLOBALS['wpc_crit_corpus_verdict'][$urlKey])) {
            return (string) $GLOBALS['wpc_crit_corpus_verdict'][$urlKey];
        }
        $verdict = 'unknown';
        try {
            $landedFile = ($urlKey !== '' && defined('WPS_IC_CRITICAL'))
                ? rtrim(WPS_IC_CRITICAL, '/') . '/' . ltrim($urlKey, '/') . '/land_corpus.txt' : '';
            $landed = ($landedFile !== '' && @is_file($landedFile)) ? trim((string) @file_get_contents($landedFile)) : '';
            
            
            $landedParts = wpc_crit_corpus_stamp_parts($landed);
            $landedId = ($landedParts !== [] && $landedParts['device'] === wpc_crit_corpus_device())
                ? $landedParts['id'] : '';
            
            
            if ($landedId !== '' && strpos($landedId, WPC_CRIT_CORPUS_ID_FORMAT . ':') !== 0) {
                $landedId = '';
            }
            $renderId = $landedId === '' ? '' : wpc_crit_corpus_id($html);
            if ($landedId !== '' && $renderId !== '') {
                $verdict = $renderId === $landedId ? 'match' : 'drift';
                $GLOBALS['wpc_crit_corpus_ids'] = ['was' => $landedId, 'now' => $renderId];
            }
        } catch (\Throwable $e) {
            $verdict = 'unknown';
        }
        if (!isset($GLOBALS['wpc_crit_corpus_verdict']) || !is_array($GLOBALS['wpc_crit_corpus_verdict'])) {
            $GLOBALS['wpc_crit_corpus_verdict'] = [];
        }
        $GLOBALS['wpc_crit_corpus_verdict'][$urlKey] = $verdict;
        return $verdict;
    }
}
if (!function_exists('wpc_crit_corpus_drift_report')) {
    






    function wpc_crit_corpus_drift_report($urlKey)
    {
        try {
            $urlKey = (string) $urlKey;
            if ($urlKey === '' || !defined('WPS_IC_CRITICAL')) {
                return false;
            }
            if (function_exists('wpc_lever_test_active') && wpc_lever_test_active()) {
                return false;
            }
            $critDir = rtrim(WPS_IC_CRITICAL, '/') . '/' . ltrim($urlKey, '/') . '/';
            $dispatchedAt = (int) @file_get_contents($critDir . 'dispatch_ts.txt');
            $landedAt = (int) @file_get_contents($critDir . 'land_ts.txt');
            if ($dispatchedAt > 0 && $dispatchedAt >= $landedAt && (time() - $dispatchedAt) < 900) {
                return false;
            }
            $reportGate = 'wpc_cssdrift52_' . md5($urlKey);
            if (function_exists('get_transient') && get_transient($reportGate)) {
                return false;
            }
            if (function_exists('set_transient')) {
                set_transient($reportGate, 1, 120);
            }
            if (function_exists('wpc_cache_first_log')) {
                $ids = isset($GLOBALS['wpc_crit_corpus_ids']) ? $GLOBALS['wpc_crit_corpus_ids'] : ['was' => '', 'now' => ''];
                wpc_cache_first_log('crit-corpus-drift', $urlKey, '', [
                    'was' => substr((string) $ids['was'], 0, 12),
                    'now' => substr((string) $ids['now'], 0, 12),
                ]);
            }
            if (function_exists('wpc_crit_invalidate')) {
                wpc_crit_invalidate($urlKey, 'corpus-drift', 'stale');
            }
            if (function_exists('wpc_kick_once_per_request')) {
                wpc_kick_once_per_request($urlKey, 'corpus-drift');
            }
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}







if (!function_exists('wpc_lcp_crit_tag')) {
    function wpc_lcp_crit_tag($html)
    {
        if (!is_string($html)) {
            return null;
        }
        $end = stripos($html, '</head>');
        $head = preg_replace('~<(script|template|noscript)\b.*?</\1>~is', '', $end === false ? $html : substr($html, 0, $end));
        if (!is_string($head) || !preg_match('~<style\b([^>]*\bid="wpc-critical-css"[^>]*)>(.*?)</style>~is', $head, $tag)) {
            return null;
        }
        return ['attrs' => $tag[1], 'css' => $tag[2]];
    }
}
if (!function_exists('wpc_lcp_both_blobs')) {
    function wpc_lcp_both_blobs($html)
    {
        $tag = wpc_lcp_crit_tag($html);
        return $tag !== null && (strpos($tag['attrs'], 'data-wpc-cmb="1"') !== false
            || preg_match('~\bclass="[^"]*\bwpc-critical-css-combined\b~', $tag['attrs']) === 1);
    }
}
if (!function_exists('wpc_lcp_bg_inlined')) {
    function wpc_lcp_bg_inlined($html, $device)
    {
        if (!is_string($html) || ($device !== 'mobile' && $device !== 'desktop') || strpos($html, 'data-wpc-bgin=') === false
            || ($tag = wpc_lcp_crit_tag($html)) === null) {
            return false;
        }
        $leg = $device === 'mobile' ? 'm' : 'd';
        if (!preg_match('~\sdata-wpc-bgin="([md]{1,2})"~', $tag['attrs'], $receipt) || strpos($receipt[1], $leg) === false) {
            return false;
        }
        $css = $tag['css'];
        if (wpc_lcp_both_blobs($html) && class_exists('wps_rewriteLogic')) {
            $css = wps_rewriteLogic::wpc_crit_css_for_device($css, $device);
        }
        return preg_match('~background(?:-image)?\s*:[^;{}]*url\(\s*["\']?data:image/~i', $css) === 1;
    }
}
if (!function_exists('wpc_lcp_bg_preloaded')) {
    
    
    
    
    
    
    
    
    function wpc_lcp_bg_preloaded($html, $pictureUrl = null, $device = null, $observation = null)
    {
        if (!is_string($html)) {
            return false;
        }
        if (strpos($html, 'id="wpc-hero-lqip"') !== false && ($pictureUrl === null || $device === 'mobile')) {
            return true;
        }
        if ($pictureUrl !== null && ($device === 'mobile' || $device === 'desktop') && wpc_lcp_bg_inlined($html, $device)) {
            return true;
        }
        if ($pictureUrl !== null && class_exists('wps_ic_image_preload_set', false)) {
            $widthNames = class_exists('wps_ic_atf_observation', false) && wps_ic_atf_observation::phoneHeroOn();
            $key = wps_ic_image_preload_set::imageKey((string) $pictureUrl, $widthNames);
            $preloaded = wps_ic_image_preload_set::preloadedPictures($html, $widthNames);
            $device = $device === 'mobile' ? 'mobile' : 'desktop';
            if ($key !== '' && isset($preloaded[$device][$key])) {
                return true;
            }
            $named = class_exists('wps_ic_atf_observation', false)
                ? wps_ic_atf_observation::lcpBackgroundPreload($device, $html, $observation) : [];
            if ($named === [] || $key === '' || $key !== wps_ic_image_preload_set::imageKey($named['measured'], $widthNames)) {
                return false;
            }
            $address = wps_ic_image_preload_set::imageKey($named['href'], false, false, true);
            return isset(wps_ic_image_preload_set::preloadedPictures($html, false, true)[$device][$address]);
        }
        return strpos($html, 'wpc-lcp-bg-preload') !== false || strpos($html, 'wpc-lcp-hero-preload') !== false;
    }
}








if (!function_exists('wpc_font_carrier_seed')) {
    function wpc_font_carrier_seed()
    {
        try {
            if (!function_exists('wp_upload_dir') || !function_exists('get_option')) {
                return;
            }
            $upload_dir = wp_upload_dir(null, false);
            if (!empty($upload_dir['error']) || empty($upload_dir['basedir'])) {
                return;
            }
            $source_sheets = [];
            $kit_id = (int) get_option('elementor_active_kit', 0);
            if ($kit_id > 0) {
                $source_sheets[] = rtrim($upload_dir['basedir'], '/') . '/elementor/css/post-' . $kit_id . '.css';
            }
            $source_sheets[] = rtrim($upload_dir['basedir'], '/') . '/elementor/css/custom-fonts.css';
            $newest_mtime = 0;
            foreach ($source_sheets as $source_sheet) {
                if (@is_file($source_sheet)) {
                    $newest_mtime = max($newest_mtime, (int) @filemtime($source_sheet));
                }
            }
            if ($newest_mtime === 0) {
                return;
            }
            $carrier_path = function_exists('wpc_font_carrier_file') ? wpc_font_carrier_file() : '';
            
            if ($carrier_path === ''
                || (@is_file($carrier_path) && (int) @filemtime($carrier_path) >= $newest_mtime)) {
                return;
            }
            $face_blocks = '';
            foreach ($source_sheets as $source_sheet) {
                $sheet_css = @is_file($source_sheet) ? (string) @file_get_contents($source_sheet) : '';
                if ($sheet_css === '' || stripos($sheet_css, '@font-face') === false) {
                    continue;
                }
                if (preg_match_all('/@font-face\s*\{[^{}]*\}/is', $sheet_css, $face_matches)) {
                    foreach ($face_matches[0] as $face_block) {
                        
                        if (stripos($face_block, 'data:') === false) {
                            $face_blocks .= $face_block . "\n";
                        }
                    }
                }
            }
            if ($face_blocks !== '' && function_exists('wpc_font_carrier_record')) {
                wpc_font_carrier_record($face_blocks);
                @touch($carrier_path);
            }
        } catch (\Throwable $e) {
        }
    }
}


if (!function_exists('wpc_gen_apply_served_hold')) {
    function wpc_gen_apply_served_hold($urlKey, $call, $body)
    {
        try {
            if ((string) $urlKey === '' || (function_exists('is_wp_error') && is_wp_error($call))) {
                return 0;
            }
            $answerJson = json_decode((string) $body, true);
            if (!is_array($answerJson)) {
                return 0;
            }
            $served = strtolower(trim((string) (isset($answerJson['served']) ? $answerJson['served'] : (isset($answerJson['status']) ? $answerJson['status'] : ''))));
            if ($served !== 'debounced' && $served !== 'unchanged') {
                return 0;
            }
            $holdSeconds = isset($answerJson['retry_after']) ? (int) $answerJson['retry_after'] : 0;
            if ($holdSeconds <= 0 && function_exists('wp_remote_retrieve_header')) {
                $holdHeader = wp_remote_retrieve_header($call, 'retry-after');
                $holdSeconds = function_exists('wpc_v2_retry_after_seconds') ? wpc_v2_retry_after_seconds($holdHeader, 172800) : (int) $holdHeader;
            }
            if ($holdSeconds <= 0) {
                return 0;
            }
            $holdSeconds = min(172800, max(60, $holdSeconds));
            if (function_exists('set_transient')) {
                set_transient(WPC_GEN_SERVED_HOLD_PREFIX . md5((string) $urlKey), time() + $holdSeconds, $holdSeconds);
            }
            if ($served === 'debounced' && function_exists('wpc_pl_sched') && function_exists('wp_next_scheduled')
                && !wp_next_scheduled('wpc_crit_collect', [(string) $urlKey, 9])) {
                wpc_pl_sched(time() + $holdSeconds, 'wpc_crit_collect', [(string) $urlKey, 9]);
                if (function_exists('wpc_spawn_cron')) {
                    wpc_spawn_cron();
                }
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('dispatch-served-hold', (string) $urlKey, '', ['served' => $served, 'ra' => $holdSeconds]);
            }
            return $holdSeconds;
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
if (!function_exists('wpc_gen_served_hold_remaining')) {
    function wpc_gen_served_hold_remaining($urlKey)
    {
        if ((string) $urlKey === '' || !function_exists('get_transient')) {
            return 0;
        }
        $holdUntil = (int) get_transient(WPC_GEN_SERVED_HOLD_PREFIX . md5((string) $urlKey));
        return $holdUntil > time() ? $holdUntil - time() : 0;
    }
}

















if (!function_exists('wpc_ucss_union_is_ok')) {
    function wpc_ucss_union_is_ok($html, $dir, $atfPath)
    {
        return true;
    }
}

















if (!function_exists('wpc_pic_guard_struct_on')) {
    function wpc_pic_guard_struct_on()
    {
        if (defined('WPC_PIC_GUARD_STRUCT_OFF') && WPC_PIC_GUARD_STRUCT_OFF) {
            return false;
        }
        $on = function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('pic_guard_struct') === 1;
        return function_exists('apply_filters') ? (bool) apply_filters('wpc_pic_guard_struct', $on) : $on;
    }
}
if (!function_exists('wpc_picture_struct_entry')) {
    







    function wpc_picture_struct_entry($sel, $flat)
    {
        static $struct = '/:(?:first-child|last-child|only-child|first-of-type|last-of-type|only-of-type|nth-child|nth-last-child|nth-of-type|nth-last-of-type)(?![\w-])/i';
        if (strpos($sel, '::') !== false || !preg_match($struct, $sel)
            || !preg_match('/(?:^|[+~>\s])\s*([^\s+~>]+)\s*$/', $flat, $fm, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $cstart = $fm[1][1];
        $compound = substr($sel, $cstart);
        $prefix = substr($sel, 0, $cstart);
        if (!preg_match('/^img(?![\w-])/i', $compound) || preg_match('/(?<![\w.#\'"-])img(?![\w-])/i', $prefix)) {
            return null;
        }
        
        if (!preg_match_all('/\.[\w-]+|#[\w-]+|\[[^\]]*\]|:[\w-]+(?:\((?:[^()]|\([^()]*\))*\))?/', substr($compound, 3), $tm)
            || implode('', $tm[0]) !== substr($compound, 3)) {
            return null;
        }
        $p = '';
        $x = '';
        foreach ($tm[0] as $t) {
            if (preg_match('/^:(hover|focus-within|focus-visible|focus|active)$/i', $t)) {
                continue;
            }
            if (preg_match($struct, $t)) {
                $p .= $t;
            } else {
                $x .= $t;
            }
        }
        if ($p === '') {
            return null;
        }
        $drop = '/:(hover|focus-within|focus-visible|focus|active)(?![\w-])/i';
        $s = (string) preg_replace($drop, '', $prefix) . 'picture.wpc-picture' . $p;
        $o = (string) preg_replace($drop, '', $sel);
        if (strlen($o) > 300 || strlen($s) > 300) {
            return null;
        }
        return [$s, $x === '' ? '' : 'img' . $x, $o];
    }
}
if (!function_exists('wpc_picture_scan_css_selectors')) {

    function wpc_picture_scan_css_selectors($css)
    {
        $out = ['cls' => [], 'tags' => [], 'inh' => [], 'ihc' => [], 'pct' => [], 'pcc' => []];
        $structOn = wpc_pic_guard_struct_on();
        if ($structOn) {
            $out['st'] = [];
        }
        try {
            if (!is_string($css) || $css === '' || strlen($css) > 1572864) {
                return $out;
            }
            $css = (string) preg_replace('#/\*.*?\*/#s', ' ', $css);
            $stack = [];
            $off = 0;
            $n = strlen($css);
            $blocks = 0;
            while ($off < $n && $blocks < 6000) {
                $ob = strpos($css, '{', $off);
                $cb = strpos($css, '}', $off);
                if ($cb !== false && ($ob === false || $cb < $ob)) {
                    array_pop($stack);
                    $off = $cb + 1;
                    continue;
                }
                if ($ob === false) {
                    break;
                }
                $pre = trim(substr($css, $off, $ob - $off));
                $off = $ob + 1;
                $blocks++;
                if ($pre !== '' && $pre[0] === '@') {
                    $stack[] = (stripos($pre, '@media') === 0) ? ['m', trim(substr($pre, 6))] : ['b', ''];
                    continue;
                }
                $stack[] = ['b', ''];
                $media = '';
                foreach ($stack as $frame) {
                    if ($frame[0] === 'm' && $frame[1] !== '') {
                        $media = ($media === '') ? $frame[1] : $media . ' and ' . $frame[1];
                    }
                }
                $inheritDecls = '';
                $percentageSize = false;
                $bodyEnd = strpos($css, '}', $off);
                if ($bodyEnd !== false) {
                    $body = substr($css, $off, $bodyEnd - $off);
                    $percentageSize = strpos($body, '{') === false && preg_match('/(?:^|;)\s*(?:(?:max-|min-)?height|(?:min-)?width)\s*:\s*[^;{}]*\d%[^;{}]*(?=;|$)/i', $body);
                    if (stripos($body, 'inherit') !== false && strpos($body, '{') === false
                        && preg_match_all('/(?:^|;)\s*((?:max-|min-)?(?:height|width))\s*:\s*inherit\s*(!important)?\s*(?=;|$)/i', $body, $inheritMatches, PREG_SET_ORDER)) {
                        foreach ($inheritMatches as $inheritMatch) {
                            $inheritDecls .= strtolower($inheritMatch[1]) . ':inherit' . (empty($inheritMatch[2]) ? '' : '!important') . ';';
                        }
                    }
                }
                foreach (explode(',', $pre) as $sel) {
                    $sel = trim($sel);
                    if ($sel === '' || strlen($sel) > 240 || stripos($sel, 'picture') !== false
                        || stripos($sel, ':has(') !== false) {
                        continue;
                    }
                    
                    
                    $flat = (string) preg_replace_callback('/\[[^\]]*\]|\([^)]*\)/', function ($m) {
                        return str_repeat('_', strlen($m[0]));
                    }, $sel);
                    if (($inheritDecls !== '' || $percentageSize) && strpos($sel, '<') === false
                        && preg_match('/(?:^|[+~>\s])\s*([^\s+~>]+)\s*$/', $flat, $inheritFinal, PREG_OFFSET_CAPTURE)
                        && preg_match('/^(img)?((?:\.[A-Za-z0-9_-]+)*)$/i', substr($sel, $inheritFinal[1][1]), $inheritCompound)
                        && ($inheritCompound[1] !== '' || $inheritCompound[2] !== '')
                        && !preg_match('/(?<![\w.#\'"-])img(?![\w-])/i', substr($sel, 0, $inheritFinal[1][1]))) {
                        $inheritAttrs = '';
                        $inheritClasses = [];
                        if ($inheritCompound[2] !== '' && preg_match_all('/\.([A-Za-z0-9_-]+)/', $inheritCompound[2], $inheritClassMatches)) {
                            foreach ($inheritClassMatches[1] as $c) {
                                if (strpos($c, 'wpc') !== 0) {
                                    $inheritClasses[] = $c;
                                    $inheritAttrs .= '[data-wpc-ih~="' . $c . '"]';
                                }
                            }
                        }
                        if ($inheritCompound[2] === '' || $inheritClasses) {
                            if ($inheritDecls !== '') {
                                $out['inh'][] = ['s' => substr($sel, 0, $inheritFinal[1][1]) . 'picture.wpc-picture' . $inheritAttrs, 'm' => $media, 'd' => $inheritDecls];
                                $out['ihc'] = array_merge($out['ihc'], $inheritClasses);
                            }
                            if ($percentageSize) {
                                $out['pct'][] = ['s' => substr($sel, 0, $inheritFinal[1][1]) . 'picture.wpc-picture[data-wpc-mir]' . str_replace('data-wpc-ih', 'data-wpc-pct', $inheritAttrs), 'm' => $media];
                                $out['pcc'] = array_merge($out['pcc'], $inheritClasses);
                            }
                        }
                    }
                    if ($structOn && count($out['st']) < 40 && ($stEntry = wpc_picture_struct_entry($sel, $flat)) !== null) {
                        $out['st'][] = ['s' => $stEntry[0], 'x' => $stEntry[1], 'o' => $stEntry[2], 'm' => $media];
                    }
                    if (strpbrk($flat, '+~>') === false) {
                        continue;
                    }
                    
                    if (!preg_match('/([+~>\s])\s*([^\s+~>]+)\s*$/', $flat, $fm, PREG_OFFSET_CAPTURE)) {
                        continue;
                    }
                    $comb = $fm[1][0];
                    $cstart = $fm[2][1];
                    $compound = substr($sel, $cstart);
                    $isTagImg = preg_match('/^img(?![\w-])/i', $compound) === 1;
                    if ($comb !== '+' && $comb !== '~' && $comb !== '>') {
                        
                        
                        
                        continue;
                    }
                    if ($isTagImg) {
                        
                        if (preg_match_all('/\.([A-Za-z0-9_-]+)/', $compound, $ccm)) {
                            foreach ($ccm[1] as $c) {
                                if (strpos($c, 'wpc') !== 0) {
                                    $out['cls'][] = $c;
                                }
                            }
                        }
                        $sub = substr($sel, 0, $cstart) . 'picture.wpc-picture' . substr($compound, 3);
                        $variants = [$sub];
                        
                        $all = (string) preg_replace('/(?<![\w.#\'"-])img(?![\w-])/i', 'picture.wpc-picture', $sel);
                        if ($all !== $sub && strpos($all, 'picture.wpc-picture') !== false) {
                            $variants[] = $all;
                        }
                        foreach (array_slice($variants, 0, 2) as $v) {
                            
                            $v = (string) preg_replace('/:(hover|focus-within|focus-visible|focus|active)(?![\w-])/i', '', $v);
                            if ($v !== '' && strlen($v) <= 300) {
                                $out['tags'][] = ['s' => $v, 'm' => $media];
                            }
                        }
                    } elseif ($compound[0] === '.') {
                        if (preg_match_all('/\.([A-Za-z0-9_-]+)/', $compound, $ccm)) {
                            foreach ($ccm[1] as $c) {
                                if (strpos($c, 'wpc') !== 0) {
                                    $out['cls'][] = $c;
                                }
                            }
                        }
                    }
                }
            }
            $out['cls'] = array_values(array_unique($out['cls']));
            if (count($out['cls']) > 200) {
                $out['cls'] = array_slice($out['cls'], 0, 200);
            }
            if (count($out['tags']) > 40) {
                $out['tags'] = array_slice($out['tags'], 0, 40);
            }
            $out['ihc'] = array_slice(array_values(array_unique($out['ihc'])), 0, 100);
            $out['inh'] = array_slice($out['inh'], 0, 60);
            $out['pcc'] = array_slice(array_values(array_unique($out['pcc'])), 0, 100);
            $out['pct'] = array_slice($out['pct'], 0, 60);
        } catch (\Throwable $e) {
            return ['cls' => [], 'tags' => [], 'inh' => [], 'ihc' => [], 'pct' => [], 'pcc' => []];
        }
        return $out;
    }

    function wpc_picture_css_local_path($url)
    {
        $path = (string) parse_url(html_entity_decode((string) $url), PHP_URL_PATH);
        if ($path === '' || substr((string) strtok($path, '?'), -4) !== '.css') {
            return '';
        }
        if (($i = strpos($path, '/wp-content/')) !== false && defined('WP_CONTENT_DIR')) {
            $f = WP_CONTENT_DIR . substr($path, $i + 11);
        } elseif (($i = strpos($path, '/wp-includes/')) !== false && defined('ABSPATH')) {
            $f = rtrim(ABSPATH, '/') . substr($path, $i);
        } else {
            return '';
        }
        $real = wpc_install_file_real($f);
        return ($real !== '' && @is_file($real)) ? $real : '';
    }

    function wpc_picture_scan_sheet($path)
    {
        static $memo = [];
        $sz = (int) @filesize($path);
        if ($sz <= 0 || $sz > 1572864) {
            return ['cls' => [], 'tags' => [], 'inh' => [], 'ihc' => [], 'pct' => [], 'pcc' => []];
        }
        $key = md5($path . '|' . $sz . '|' . (int) @filemtime($path));
        if (isset($memo[$key])) {
            return $memo[$key];
        }
        $store = function_exists('get_option') ? get_option('wpc_pic_scan631', []) : [];
        if (!is_array($store)) {
            $store = [];
        }
        if (isset($store[$key]) && is_array($store[$key]) && isset($store[$key]['cls'], $store[$key]['tags'], $store[$key]['inh'], $store[$key]['ihc'], $store[$key]['pct'], $store[$key]['pcc'])
            && (isset($store[$key]['st']) || !wpc_pic_guard_struct_on())) {
            return $memo[$key] = $store[$key];
        }
        $r = wpc_picture_scan_css_selectors((string) @file_get_contents($path));
        if (function_exists('update_option')) {
            if (count($store) >= 80) {
                $store = [];
            }
            $store[$key] = $r;
            update_option('wpc_pic_scan631', $store, false);
        }
        return $memo[$key] = $r;
    }

    function wpc_picture_scan_page($html)
    {
        
        
        
        
        
        static $memo = [];
        $mk = strlen((string) $html) . ':' . md5(substr((string) $html, 0, 32768));
        if (isset($memo[$mk])) {
            return $memo[$mk];
        }
        $res = ['cls' => [], 'tags' => [], 'capped' => 0, 'inh' => [], 'ihc' => [], 'pct' => [], 'pcc' => []];
        try {
            if (!apply_filters('wpc_picture_fidelity', true)) {
                return $memo[$mk] = $res;
            }
            
            
            
            
            
            
            
            
            
            $style_count = preg_match_all(
                '#<style\b([^>]*)>([^<]*(?:<(?!/style)[^<]*)*)</style>#i',
                (string) $html, $style_matches, PREG_SET_ORDER
            );
            if ($style_count !== false && is_array($style_matches)) {
                $style_index = 0;
                foreach ($style_matches as $style_match) {
                    if ($style_index++ >= 200) {
                        break;
                    }
                    if (preg_match('/id=["\']wpc-/i', $style_match[1])) {
                        continue;
                    }
                    if (strlen($style_match[2]) > 262144 || strpos($style_match[2], '{') === false) {
                        continue;
                    }
                    $r = wpc_picture_scan_css_selectors($style_match[2]);
                    $res['cls'] = array_merge($res['cls'], $r['cls']);
                    foreach ($r['tags'] as $t) {
                        $res['tags'][] = $t;
                    }
                    $res['inh'] = array_merge($res['inh'], $r['inh']);
                    $res['ihc'] = array_merge($res['ihc'], $r['ihc']);
                    $res['pct'] = array_merge($res['pct'], $r['pct']);
                    $res['pcc'] = array_merge($res['pcc'], $r['pcc']);
                    if (!empty($r['st'])) {
                        $res['st'] = array_merge(isset($res['st']) ? $res['st'] : [], $r['st']);
                    }
                }
            }
            if (preg_match_all('/<link\b[^>]{0,600}?href=["\']([^"\']+\.css[^"\']*)["\'][^>]*>/i', (string) $html, $lm)) {
                $seen = [];
                foreach (array_slice($lm[1], 0, 60) as $u) {
                    $p = wpc_picture_css_local_path($u);
                    if ($p === '' || isset($seen[$p])) {
                        continue;
                    }
                    $seen[$p] = 1;
                    $r = wpc_picture_scan_sheet($p);
                    $res['cls'] = array_merge($res['cls'], $r['cls']);
                    foreach ($r['tags'] as $t) {
                        $res['tags'][] = $t;
                    }
                    $res['inh'] = array_merge($res['inh'], $r['inh']);
                    $res['ihc'] = array_merge($res['ihc'], $r['ihc']);
                    $res['pct'] = array_merge($res['pct'], $r['pct']);
                    $res['pcc'] = array_merge($res['pcc'], $r['pcc']);
                    if (!empty($r['st'])) {
                        $res['st'] = array_merge(isset($res['st']) ? $res['st'] : [], $r['st']);
                    }
                }
            }
            $res['cls'] = array_values(array_unique($res['cls']));
            
            
            $res['capped'] = 0;
            if (count($res['cls']) > 400) {
                $res['cls'] = array_slice($res['cls'], 0, 400);
                $res['capped'] = 1;
            }
            $unique_tags = [];
            foreach ($res['tags'] as $t) {
                $unique_tags[$t['s'] . '|' . $t['m']] = $t;
            }
            $res['tags'] = array_slice(array_values($unique_tags), 0, 40);
            $unique_inherits = [];
            foreach ($res['inh'] as $t) {
                $unique_inherits[$t['s'] . '|' . $t['m'] . '|' . $t['d']] = $t;
            }
            $res['inh'] = array_slice(array_values($unique_inherits), 0, 60);
            $res['ihc'] = array_slice(array_values(array_unique($res['ihc'])), 0, 100);
            $uniquePercentages = [];
            foreach ($res['pct'] as $t) {
                $uniquePercentages[$t['s'] . '|' . $t['m']] = $t;
            }
            $res['pct'] = array_slice(array_values($uniquePercentages), 0, 60);
            $res['pcc'] = array_slice(array_values(array_unique($res['pcc'])), 0, 100);
            if (!empty($res['st'])) {
                $unique_struct = [];
                foreach ($res['st'] as $t) {
                    $unique_struct[$t['o'] . '|' . $t['m']] = $t;
                }
                $res['st'] = array_slice(array_values($unique_struct), 0, 40);
            }
        } catch (\Throwable $e) {
            $res = ['cls' => [], 'tags' => [], 'capped' => 0, 'inh' => [], 'ihc' => [], 'pct' => [], 'pcc' => []];
        }
        if (count($memo) > 8) {
            $memo = [];
        }
        return $memo[$mk] = $res;
    }
}





if (!function_exists('wpc_store_touch_if_stale')) {
    function wpc_store_touch_if_stale($path)
    {
        try {
            if (is_string($path) && $path !== '' && @is_file($path)
                && (int) @filemtime($path) < time() - 86400) {
                @touch($path);
            }
        } catch (\Throwable $e) {
        }
    }
}








if (!function_exists('wpc_cdn_debug_is_allowed')) {
    function wpc_cdn_debug_is_allowed()
    {
        if (!function_exists('current_user_can') || !current_user_can('manage_options')) {
            return false;
        }
        $GLOBALS['wpc_render_unshared'] = $GLOBALS['wpc_render_unshared'] ?? 'cdn-debug';
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        return true;
    }
}






















if (!function_exists('wpc_perf_debug_token')) {
    






    function wpc_perf_debug_token($mint = true)
    {
        if (defined('WPC_PERF_DEBUG_TOKEN') && (string) WPC_PERF_DEBUG_TOKEN !== '') {
            return (string) WPC_PERF_DEBUG_TOKEN;
        }
        if (!function_exists('get_option')) {
            return '';
        }
        $token = (string) get_option('wpc_perf_debug_token', '');
        if ($token !== '' || !$mint) {
            return $token;
        }
        if (function_exists('random_bytes')) {
            try { $token = bin2hex(random_bytes(16)); } catch (\Throwable $e) { $token = ''; }
        }
        if ($token === '' && function_exists('wp_generate_password')) {
            $token = (string) wp_generate_password(32, false, false);
        }
        if ($token === '') {
            return '';
        }
        if (function_exists('update_option')) {
            update_option('wpc_perf_debug_token', $token, false);
        }
        return $token;
    }
}
if (!function_exists('wpc_perf_debug_is_allowed')) {
    function wpc_perf_debug_is_allowed()
    {
        if (defined('WPC_PERF_DEBUG_DISABLE') && WPC_PERF_DEBUG_DISABLE) {
            return false;
        }
        if (defined('WPC_PERF_DEBUG') && WPC_PERF_DEBUG) {
            return true;
        }
        if (!isset($_GET['wpc_perf_debug'])) {
            return false;
        }
        $allowed = (function_exists('current_user_can') && current_user_can('manage_options'));
        if (!$allowed && isset($_GET['t']) && function_exists('wpc_perf_debug_token')) {
            
            
            $token = wpc_perf_debug_token(false);
            $allowed = ($token !== '' && hash_equals($token, (string) $_GET['t']));
        }
        if (!$allowed) {
            return false;
        }
        $GLOBALS['wpc_render_unshared'] = $GLOBALS['wpc_render_unshared'] ?? 'perf-debug';
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        return true;
    }
}






if (!function_exists('wpc_finish_request')) {
    function wpc_finish_request($checkResult = false)
    {
        static $finishing = false;
        $checkResult = $checkResult || wpc_dispatch_after_response_on();
        if ($checkResult && !empty($GLOBALS['wpc_response_released'])) {
            return true;
        }
        $finish = function_exists('fastcgi_finish_request') ? 'fastcgi_finish_request'
            : (function_exists('litespeed_finish_request') ? 'litespeed_finish_request' : '');
        if ($finish === '' || $finishing) {
            return false;
        }
        if (!$checkResult) {
            $GLOBALS['wpc_response_released'] = true;
        }
        $finishing = $checkResult;
        try {
            if ($finish === 'litespeed_finish_request') {
                try {
                    wpc_close_output_buffers(true);
                    @flush();
                } catch (\Throwable $e) {
                }
            }
            if (@$finish() === false && $checkResult) {
                return false;
            }
            if ($checkResult) {
                $GLOBALS['wpc_response_released'] = true;
            }
            return true;
        } finally {
            $finishing = false;
        }
    }
}
if (!function_exists('wpc_render_self_started')) {
    







    function wpc_render_self_started()
    {
        if ((defined('DOING_CRON') && DOING_CRON) || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
            return '';
        }
        if (wpc_warm_request()) {
            return 'warm';
        }
        if (wpc_warm_request('diag')) {
            return 'diag';
        }
        if (function_exists('wpc_lever_test_active') && wpc_lever_test_active()) {
            return 'lever';
        }
        return '';
    }
}
if (!function_exists('wpc_lever_test_headers')) {
    function wpc_lever_test_headers()
    {
        if (!function_exists('wpc_lever_test_request') || !function_exists('wpc_send_header') || headers_sent()) {
            return;
        }
        $signed = wpc_lever_test_request();
        if ($signed === null) {
            return;
        }
        $stored = function_exists('wpc_policy_get') ? wpc_policy_get('wpc_levers', null) : null;
        $applied = [];
        $blocked = [];
        $unknown = [];
        foreach ($signed['levers'] as $name => $value) {
            if (function_exists('wpc_lever_blocked') && wpc_lever_blocked($name, $value)) {
                $blocked[] = $name;
            } elseif (!function_exists('wpc_lever_acting_names') || !in_array($name, wpc_lever_acting_names(), true)) {
                $unknown[] = $name;
            } elseif (wpc_lever($name) !== null) {
                $applied[] = $name . ':' . substr((string) preg_replace('/[^A-Za-z0-9._-]/', '', (string) $value), 0, 32);
            }
        }
        $line = 'X-WPC-Levers: rev=' . (is_array($stored) && isset($stored['rev']) ? (int) $stored['rev'] : 0)
            . ';test=' . (int) $signed['test'] . ';applied=' . implode(',', $applied)
            . ($unknown !== [] ? ';unknown=' . implode(',', $unknown) : '')
            . ($blocked !== [] ? ';blocked=' . implode(',', $blocked) : '');
        wpc_send_header('Cache-Control: private, no-store, max-age=0', true);
        wpc_send_header('Expires: ' . gmdate('D, d M Y H:i:s') . ' GMT', true);
        wpc_send_header($line, true);
    }
}
if (!function_exists('wpc_lever_test_begin')) {
    function wpc_lever_test_begin()
    {
        if (!function_exists('wpc_lever_test_active') || !wpc_lever_test_active()) {
            return false;
        }
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        wpc_lever_test_headers();
        if (function_exists('add_action')) {
            add_action('send_headers', 'wpc_lever_test_headers', 99);
        }
        return true;
    }
    if (function_exists('add_action')) {
        add_action('plugins_loaded', 'wpc_lever_test_begin', 0);
    }
}
if (!function_exists('wpc_render_guard_lane')) {
    function wpc_render_guard_lane($sapi = null)
    {
        if (($sapi === null ? PHP_SAPI : (string) $sapi) === 'cli' || (defined('WP_CLI') && WP_CLI)) {
            return '';
        }
        if ((defined('DOING_CRON') && DOING_CRON) || (defined('DOING_AJAX') && DOING_AJAX)
            || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) || (defined('REST_REQUEST') && REST_REQUEST)
            || (defined('WP_INSTALLING') && WP_INSTALLING)) {
            return '';
        }
        if (function_exists('is_admin') && is_admin()) {
            return '';
        }
        if (wpc_warm_request()) {
            return '';
        }
        $m = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
        if ($m !== 'GET' && $m !== 'HEAD') {
            return '';
        }
        $u = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        if ($u !== '' && preg_match('#/(?:wp-json|wp-admin|wp-login\.php|wp-cron\.php|xmlrpc\.php|admin-ajax\.php)(?:/|\?|$)#', $u)) {
            return '';
        }
        return 'visitor';
    }
}
if (!function_exists('wpc_policy_visit_page_view')) {
    function wpc_policy_visit_page_view()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || !did_action('template_redirect')
            || wpc_ua_is_robot() || is_404() || wpc_is_low_value_page()) {
            return false;
        }
        $status = http_response_code();
        if ($status && $status !== 200) {
            return false;
        }
        if ((isset($_SERVER['HTTP_SEC_FETCH_DEST']) && $_SERVER['HTTP_SEC_FETCH_DEST'] !== 'document')
            || (isset($_SERVER['HTTP_SEC_FETCH_MODE']) && $_SERVER['HTTP_SEC_FETCH_MODE'] !== 'navigate')
            || !empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            return false;
        }
        foreach (['HTTP_SEC_PURPOSE', 'HTTP_PURPOSE', 'HTTP_X_PURPOSE', 'HTTP_X_MOZ'] as $header) {
            if (isset($_SERVER[$header]) && preg_match('/\b(?:prefetch|prerender)\b/i', $_SERVER[$header])) {
                return false;
            }
        }
        return !wpc_request_is_not_page();
    }
}
if (!function_exists('wpc_render_guard_active')) {
    function wpc_render_guard_active()
    {
        return !empty($GLOBALS['wpc_render_net_guard']) && empty($GLOBALS['wpc_response_released'])
            && !(function_exists('wpc_server_door_authed') && wpc_server_door_authed() !== '');
    }
}
if (!defined('WPC_NET_DEFER_MAX')) {
    define('WPC_NET_DEFER_MAX', 16);
}
if (!function_exists('wpc_net_defer')) {
    
    function wpc_net_defer($id, $fn, $reserved = false)
    {
        if (!isset($GLOBALS['wpc_net_defer_queue']) || !is_array($GLOBALS['wpc_net_defer_queue'])) {
            $GLOBALS['wpc_net_defer_queue'] = [];
        }
        $id = (string) $id;
        $room = $reserved ? WPC_NET_DEFER_MAX : max(1, WPC_NET_DEFER_MAX - 1);
        if (count($GLOBALS['wpc_net_defer_queue']) >= $room && !isset($GLOBALS['wpc_net_defer_queue'][$id])) {
            return false;
        }
        $GLOBALS['wpc_net_defer_queue'][$id] = $fn;
        return true;
    }
}
if (!function_exists('wpc_net_defer_on_render_guard')) {
    function wpc_net_defer_on_render_guard($resp, $id, $fn, &$queued = null, $reserved = false)
    {
        if (!is_object($resp) || !is_a($resp, 'WP_Error') || !in_array($resp->get_error_code(), ['wpc_render_guard', 'wpc_net_breaker'], true)) {
            return false;
        }
        $queued = wpc_net_defer($id, $fn, $reserved);
        return true;
    }
}
if (!function_exists('wpc_script_opted_out')) {
    function wpc_script_opted_out($script)
    {
        if (is_array($script)) {
            foreach ($script as $name => $value) {
                $name = strtolower((string) $name);
                if ($name === 'data-nodefer' || $name === 'data-no-defer') {
                    return true;
                }
            }
            return false;
        }
        $script = (string) $script;
        if (preg_match('/^\s*<script\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/i', $script, $open)) {
            $script = $open[1];
        }
        $bare = (string) preg_replace('/(["\'])(?:(?!\1).)*\1/s', ' ', $script);
        return preg_match('/(?<![-\w=])data-no-?defer(?![-\w])/i', $bare) === 1;
    }
}
if (!function_exists('wpc_author_opted_out')) {
    function wpc_author_opted_out($script)
    {
        if (!wpc_script_opted_out($script)) {
            return false;
        }
        if (is_array($script)) {
            $attributes = array_change_key_case($script, CASE_LOWER);
            $id = isset($attributes['id']) ? (string) $attributes['id'] : '';
            $src = isset($attributes['src']) ? (string) $attributes['src'] : '';
            $names = array_keys($attributes);
        } else {
            $open = (string) $script;
            if (preg_match('/^\s*<script\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/i', $open, $found)) {
                $open = $found[1];
            }
            $id = preg_match('/(?<![-\w])id\s*=\s*["\']([^"\']*)["\']/i', $open, $found) ? $found[1] : '';
            $src = preg_match('/(?<![-\w])src\s*=\s*["\']([^"\']*)["\']/i', $open, $found) ? $found[1] : '';
            $bare = (string) preg_replace('/(["\'])(?:(?!\1).)*\1/s', ' ', $open);
            preg_match_all('/(?<![-\w=])(data-wpc-[\w-]+)(?![-\w])/i', $bare, $found);
            $names = $found[1];
        }
        $ownIds = ['wpc-after-hero', 'wpc-atf-handover', 'wpc-bgl255-arm', 'wpc-body-js', 'wpc-click-record', 'wpc-css-orb-fallback', 'wpc-defer-video', 'wpc-dev-check', 'wpc-ela', 'wpc-embed-loads', 'wpc-ga-bot-shield', 'wpc-hero-faces-go', 'wpc-hero-lqip-swap', 'wpc-hero-painted', 'wpc-icon-belt', 'wpc-img-after-hero', 'wpc-img-lqip', 'wpc-late-faces-flip', 'wpc-lf-flip924', 'wpc-loader-after-lcp', 'wpc-menu-live', 'wpc-rum-beacon', 'wpc-scripts-late', 'wpc-ucss-heal'];
        if ($id !== '' && in_array($id, $ownIds, true)) {
            return false;
        }
        foreach ($names as $name) {
            if (preg_match('/^data-wpc-(?:defer|fb|fpb?|menu|att|late-[\w-]+|endbody|md)$/i', (string) $name)) {
                return false;
            }
        }
        return preg_match('#delay-v3-loader|/wpc-assets/|wpc-yield-|vitals-collector#i', $src) !== 1;
    }
}
if (!function_exists('wpc_render_guard_own_frame')) {
    function wpc_render_guard_own_frame($trace)
    {
        static $dirs = null, $foreign = null;
        if ($dirs === null) {
            $norm = function ($p) { $p = rtrim((string) $p, '/'); $r = @realpath($p); $o = [$p . '/']; if (is_string($r) && $r !== '' && $r !== $p) { $o[] = rtrim($r, '/') . '/'; } return $o; };
            $dirs = $norm(__DIR__);
            if (defined('WPS_IC_DIR') && (string) WPS_IC_DIR !== '') {
                $dirs = array_values(array_unique(array_merge($dirs, $norm(WPS_IC_DIR))));
            }
            $foreign = [];
            foreach (['WP_PLUGIN_DIR', 'WPMU_PLUGIN_DIR'] as $c) {
                if (defined($c) && (string) constant($c) !== '') {
                    $foreign = array_merge($foreign, $norm(constant($c)));
                }
            }
            if (defined('WP_CONTENT_DIR') && (string) WP_CONTENT_DIR !== '') {
                $foreign = array_merge($foreign, $norm(rtrim((string) WP_CONTENT_DIR, '/') . '/themes'));
            }
        }
        $n = is_array($trace) ? count($trace) : 0;
        for ($i = 0; $i < $n; $i++) {
            if (empty($trace[$i]['file'])) {
                continue;
            }
            $f = (string) $trace[$i]['file'];
            foreach ($dirs as $d) {
                if (strpos($f, $d) !== 0) {
                    continue;
                }
                $fn = isset($trace[$i + 1]['function']) ? (string) $trace[$i + 1]['function'] : '';
                if (($fn === '' || $fn === '{closure}') && isset($trace[$i + 2]['function'])) {
                    $fn = (string) $trace[$i + 2]['function'];
                }
                return basename($f) . ':' . (int) (isset($trace[$i]['line']) ? $trace[$i]['line'] : 0) . ' ' . $fn;
            }
            foreach ($foreign as $d) {
                if (strpos($f, $d) === 0) {
                    return '';
                }
            }
        }
        return '';
    }
}
if (!function_exists('wpc_render_guard_self_fetch')) {
    








    function wpc_render_guard_self_fetch($url = null)
    {
        static $allowed = '';
        if ($url !== null) {
            $allowed = (string) $url;
        }

        return $allowed;
    }
}
if (!function_exists('wpc_render_guard_filter')) {
    function wpc_render_guard_filter($pre, $args, $url)
    {
        if ($pre !== false || !wpc_render_guard_active()) {
            return $pre;
        }
        $a = is_array($args) ? $args : [];
        if (isset($a['blocking']) && $a['blocking'] === false && isset($a['timeout']) && (float) $a['timeout'] <= 0.1) {
            return $pre;
        }
        $allowed = wpc_render_guard_self_fetch();
        if ($allowed !== '' && (string) $url === $allowed) {
            return $pre;
        }
        $own = wpc_render_guard_own_frame(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 18));
        if ($own === '') {
            return $pre;
        }
        $g = is_array($GLOBALS['wpc_render_net_guard']) ? $GLOBALS['wpc_render_net_guard'] : ['mode' => 'block', 'n' => 0, 'seen' => []];
        $g['n'] = (isset($g['n']) ? (int) $g['n'] : 0) + 1;
        $host = (string) parse_url((string) $url, PHP_URL_HOST);
        $sig = $own . '|' . $host;
        if (empty($g['seen'][$sig])) {
            $g['seen'][$sig] = 1;
            $tk = 'wpc_rg39_' . md5($sig);
            if (function_exists('wpc_cache_first_log') && function_exists('get_transient') && !get_transient($tk)) {
                set_transient($tk, 1, 600);
                wpc_cache_first_log($g['mode'] === 'block' ? 'render-net-blocked' : 'render-net-seen', $own, $host,
                    ['blocking' => isset($a['blocking']) ? (int) (bool) $a['blocking'] : 1, 'timeout' => isset($a['timeout']) ? (float) $a['timeout'] : 0]);
            }
        }
        $GLOBALS['wpc_render_net_guard'] = $g;
        if (isset($GLOBALS['wpc_sr_http']) && is_array($GLOBALS['wpc_sr_http'])) {
            $GLOBALS['wpc_sr_http']['blocked'] = (isset($GLOBALS['wpc_sr_http']['blocked']) ? (int) $GLOBALS['wpc_sr_http']['blocked'] : 0) + 1;
        }
        if ($g['mode'] !== 'block') {
            return $pre;
        }
        return new WP_Error('wpc_render_guard', 'WP Compress: outbound call deferred past the response');
    }
}
if (!function_exists('wpc_render_guard_arm')) {
    function wpc_render_guard_arm($sapi = null)
    {
        try {
            if (!empty($GLOBALS['wpc_render_net_guard'])) {
                return;
            }
            if (function_exists('wpc_dispatch_after_response_on') && wpc_dispatch_after_response_on()
                && wpc_dispatch_after_response_can_detach() && wpc_dispatch_after_response_request($sapi)) {
                add_action('template_redirect', 'wpc_dispatch_after_response_resume', 99);
            }
            if (defined('WPC_RENDER_NET_GUARD_OFF') && WPC_RENDER_NET_GUARD_OFF) {
                return;
            }
            if (function_exists('apply_filters') && !apply_filters('wpc_render_net_guard', true)) {
                return;
            }
            if (wpc_render_guard_lane(is_string($sapi) ? $sapi : null) !== 'visitor') {
                return;
            }
            $mode = (function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request')) ? 'block' : 'observe';
            if (function_exists('apply_filters')) {
                $mode = (string) apply_filters('wpc_render_net_guard_mode', $mode);
            }
            $GLOBALS['wpc_render_net_guard'] = ['mode' => $mode === 'observe' ? 'observe' : 'block', 'n' => 0, 'seen' => []];
            add_filter('pre_http_request', 'wpc_render_guard_filter', -2147483647, 3);
            add_action('shutdown', 'wpc_render_guard_release', 2);
        } catch (\Throwable $e) {
        }
    }
}
if (!function_exists('wpc_net_breaker_arm')) {
    function wpc_net_breaker_arm($sapi = null)
    {
        try {
            if (!function_exists('add_filter') || (defined('WPC_NET_BREAKER_OFF') && WPC_NET_BREAKER_OFF)) {
                return;
            }
            if (function_exists('apply_filters') && !apply_filters('wpc_net_breaker', true)) {
                return;
            }
            $s = $sapi === null ? PHP_SAPI : (string) $sapi;
            $lane = wpc_render_guard_lane($s);
            if ($lane === '' && $s !== 'cli' && !(defined('WP_CLI') && WP_CLI)
                && !(defined('DOING_AJAX') && DOING_AJAX) && !(defined('DOING_CRON') && DOING_CRON)
                && !(defined('REST_REQUEST') && REST_REQUEST) && !(defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)
                && !(defined('WP_INSTALLING') && WP_INSTALLING) && function_exists('is_admin') && is_admin()
                && in_array(isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET', ['GET', 'HEAD'], true)) {
                $lane = 'admin';
            }
            $GLOBALS['wpc_net_breaker_lane'] = $lane;
            add_filter('http_request_args', 'wpc_net_breaker_args', PHP_INT_MAX, 2);
            add_filter('pre_http_request', 'wpc_net_breaker_pre', -2147483646, 3);
            add_action('http_api_debug', 'wpc_net_breaker_record', 10, 5);
        } catch (\Throwable $e) {
        }
    }
    function wpc_net_breaker_render_lane()
    {
        $lane = isset($GLOBALS['wpc_net_breaker_lane']) ? (string) $GLOBALS['wpc_net_breaker_lane'] : '';
        if ($lane === '' || !empty($GLOBALS['wpc_response_released']) || (defined('REST_REQUEST') && REST_REQUEST)
            || (defined('DOING_CRON') && DOING_CRON)
            || (function_exists('wpc_server_door_authed') && wpc_server_door_authed() !== '')) {
            return '';
        }
        return $lane;
    }
    function wpc_net_breaker_host($url)
    {
        $host = strtolower(rtrim((string) parse_url((string) $url, PHP_URL_HOST), '.'));
        if ($host === '') {
            return '';
        }
        $own_urls = [];
        $own_urls[] = (string) (function_exists('get_option') ? get_option('home', '') : '') ?: (function_exists('home_url') ? home_url('/') : '');
        $own_urls[] = (string) (function_exists('get_option') ? get_option('siteurl', '') : '') ?: (function_exists('site_url') ? site_url('/') : '');
        foreach ($own_urls as $own_url) {
            if ($own_url === '') {
                continue;
            }
            if ($host === strtolower(rtrim((string) parse_url((string) $own_url, PHP_URL_HOST), '.'))) {
                return '';
            }
        }
        return $host;
    }
    function wpc_net_breaker_own($url)
    {
        $allowed = function_exists('wpc_render_guard_self_fetch') ? wpc_render_guard_self_fetch() : '';
        if ($allowed !== '' && (string) $url === $allowed) {
            return '';
        }
        return wpc_render_guard_own_frame(array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 19), 1));
    }
    function wpc_net_breaker_window()
    {
        return max(0, (int) (function_exists('apply_filters') ? apply_filters('wpc_net_breaker_window', 300) : 300));
    }
    function wpc_net_breaker_map()
    {
        static $repaired = false;
        $raw = get_option('wpc_net_breaker', null);
        if ($raw === null) {
            add_option('wpc_net_breaker', [], '', 'yes');
            $raw = [];
        } elseif (!is_array($raw)) {
            if (!$repaired) {
                $repaired = true;
                update_option('wpc_net_breaker', [], true);
            }
            $raw = [];
        }
        $cap = time() + wpc_net_breaker_window();
        $map = [];
        foreach ($raw as $host => $until) {
            if (is_string($host) && $host !== '' && is_numeric($until)) {
                $map[$host] = min((int) $until, $cap);
            }
        }
        return $map;
    }
    function wpc_net_breaker_put(array $map, $host = '', $until = null)
    {
        if ($host !== '') {
            if (function_exists('wp_cache_delete')) {
                wp_cache_delete('alloptions', 'options');
                wp_cache_delete('wpc_net_breaker', 'options');
            }
            $now = time();
            $map = wpc_net_breaker_map();
            if ($until === null) {
                unset($map[$host]);
            } elseif (empty($map[$host]) || $map[$host] <= $now) {
                $map[$host] = (int) $until;
            }
        }
        if (count($map) > 32) {
            asort($map);
            $map = array_slice($map, -32, null, true);
        }
        update_option('wpc_net_breaker', $map, true);
    }
    function wpc_net_breaker_args($args, $url)
    {
        if (!is_array($args) || (isset($args['blocking']) && $args['blocking'] === false)) {
            return $args;
        }
        $host = wpc_net_breaker_host($url);
        $own = $host === '' ? '' : wpc_net_breaker_own($url);
        if ($own === '') {
            return $args;
        }
        if (wpc_net_breaker_render_lane() === 'visitor') {
            $cap = (float) apply_filters('wpc_render_net_timeout_visitor', 3);
            $t = isset($args['timeout']) ? (float) $args['timeout'] : 5.0;
            if ($cap > 0 && ($t <= 0 || $t > $cap)) {
                $args['timeout'] = $cap;
            }
            if ($cap > 0) {
                unset($args['_wpc_wait_ms']);
            }
        }
        $args['_wpc_nb'] = [microtime(true), $own];
        return $args;
    }
    function wpc_net_breaker_pre($pre, $args, $url)
    {
        if ($pre !== false || wpc_net_breaker_render_lane() === '') {
            return $pre;
        }
        $a = is_array($args) ? $args : [];
        if (isset($a['blocking']) && $a['blocking'] === false && isset($a['timeout']) && (float) $a['timeout'] <= 0.1) {
            return $pre;
        }
        $host = wpc_net_breaker_host($url);
        if ($host === '') {
            return $pre;
        }
        $map = wpc_net_breaker_map();
        if (empty($map[$host]) || $map[$host] <= time() || wpc_net_breaker_own($url) === '') {
            return $pre;
        }
        return new WP_Error('wpc_net_breaker', 'WP Compress: ' . $host . ' did not answer in time; calls to it pause until ' . gmdate('H:i:s', $map[$host]) . ' UTC');
    }
    function wpc_net_breaker_until($url)
    {
        $host = wpc_net_breaker_host($url);
        if ($host === '') {
            return 0;
        }
        $map = wpc_net_breaker_map();
        return !empty($map[$host]) && $map[$host] > time() ? (int) $map[$host] : 0;
    }
    function wpc_net_breaker_refused($resp)
    {
        return is_wp_error($resp) && $resp->get_error_code() === 'wpc_net_breaker';
    }
    function wpc_net_breaker_record($response, $context = '', $class = '', $args = [], $url = '')
    {
        try {
            if (!is_array($args) || !isset($args['_wpc_nb'][0], $args['_wpc_nb'][1])) {
                return;
            }
            $host = wpc_net_breaker_host($url);
            if ($host === '') {
                return;
            }
            $ms = (int) round((microtime(true) - (float) $args['_wpc_nb'][0]) * 1000);
            $t = isset($args['timeout']) && (float) $args['timeout'] > 0 ? (float) $args['timeout'] : 5.0;
            $held = isset($args['_wpc_wait_ms']) ? max(0.0, min((float) $args['_wpc_wait_ms'], $t * 1000)) : 0.0;
            $why = '';
            if (is_wp_error($response)) {
                if (preg_match('/cURL error (35|51|58|60|77)\b|certificate/i', (string) $response->get_error_message())) {
                    return;
                }
                $why = preg_match('/cURL error 28\b|timed out|timeout/i', (string) $response->get_error_message()) ? 'timeout' : 'error';
                if ($why === 'timeout' && !empty($args['_wpc_nb_handoff']) && !preg_match('/Connection time|Resolving time/i', (string) $response->get_error_message())) {
                    return;
                }
            } elseif ($ms - $held >= max(2400.0, 800 * ($held > 0 ? max(1.0, $t - $held / 1000) : $t))) {
                $why = 'slow';
            }
            $map = wpc_net_breaker_map();
            $now = time();
            if ($why === '') {
                if (isset($map[$host])) {
                    unset($map[$host]);
                    wpc_net_breaker_put($map, $host);
                }
                return;
            }
            $win = wpc_net_breaker_window();
            if ($win <= 0 || (isset($map[$host]) && $map[$host] > $now)) {
                return;
            }
            $map[$host] = $now + $win;
            wpc_net_breaker_put($map, $host, $now + $win);
            if (function_exists('wpc_cache_first_log')) {
                $lane = wpc_net_breaker_render_lane();
                wpc_cache_first_log('net-breaker-open', (string) $args['_wpc_nb'][1], $host, ['why' => $why, 'ms' => $ms, 'lane' => $lane !== '' ? $lane : 'background']);
            }
        } catch (\Throwable $e) {
        }
    }
    if (function_exists('add_action')) {
        add_action('init', 'wpc_net_breaker_arm', -2147483646);
    }
}
if (!function_exists('wpc_net_ceiling_filter')) {
    
    
    
    
    
    
    function wpc_net_ceiling_filter($pre, $args, $url)
    {
        if ($pre !== false) {
            return $pre;
        }
        if (defined('WPC_NET_CEILING_OFF') && WPC_NET_CEILING_OFF) {
            return $pre;
        }
        $a = is_array($args) ? $args : [];
        if (isset($a['blocking']) && $a['blocking'] === false && isset($a['timeout']) && (float) $a['timeout'] <= 0.1) {
            return $pre;
        }
        $own = function_exists('wpc_render_guard_own_frame') ? wpc_render_guard_own_frame(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 18)) : '';
        if ($own === '') {
            return $pre;
        }
        $u = (string) $url;
        $path = (string) parse_url($u, PHP_URL_HOST) . (string) parse_url($u, PHP_URL_PATH);
        $c = (isset($GLOBALS['wpc_network_ceiling_counters']) && is_array($GLOBALS['wpc_network_ceiling_counters'])) ? $GLOBALS['wpc_network_ceiling_counters'] : ['n' => 0, 'p' => [], 'hit' => 0];
        $c['n'] = (int) $c['n'] + 1;
        $c['p'][$path] = (isset($c['p'][$path]) ? (int) $c['p'][$path] : 0) + 1;
        $same  = (int) apply_filters('wpc_net_ceiling_same_path', 120);
        $total = (int) apply_filters('wpc_net_ceiling_total', 1000);
        $over = ($same > 0 && $c['p'][$path] > $same) ? 'same-path' : (($total > 0 && $c['n'] > $total) ? 'total' : '');
        if ($over === '') {
            $GLOBALS['wpc_network_ceiling_counters'] = $c;
            return $pre;
        }
        if (empty($c['hit'])) {
            $c['hit'] = 1;
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('net-ceiling-hit', $own, $path, ['why' => $over, 'same' => (int) $c['p'][$path], 'total' => (int) $c['n']]);
            }
            error_log('[WPC NetCeiling] ' . $over . ' frame=' . $own . ' path=' . $path . ' same=' . (int) $c['p'][$path] . ' total=' . (int) $c['n']);
        }
        $GLOBALS['wpc_network_ceiling_counters'] = $c;
        return new WP_Error('wpc_net_ceiling', 'WP Compress: per-request outbound ceiling reached (' . $over . ')');
    }
    function wpc_net_ceiling_arm()
    {
        if (!function_exists('add_filter') || (defined('WPC_NET_CEILING_OFF') && WPC_NET_CEILING_OFF)) {
            return;
        }
        if (function_exists('apply_filters') && !apply_filters('wpc_net_ceiling', true)) {
            return;
        }
        add_filter('pre_http_request', 'wpc_net_ceiling_filter', -2147483646, 3);
    }
    if (function_exists('add_action')) {
        add_action('init', 'wpc_net_ceiling_arm', -2147483646);
    }
}
if (!function_exists('wpc_render_guard_release')) {
    function wpc_render_guard_release()
    {
        $g = $GLOBALS['wpc_render_net_guard'] ?? false;
        $dar = wpc_dispatch_after_response_on();
        if (!$g && !$dar) {
            return;
        }
        $q = (isset($GLOBALS['wpc_net_defer_queue']) && is_array($GLOBALS['wpc_net_defer_queue'])) ? $GLOBALS['wpc_net_defer_queue'] : [];
        if (!$dar) {
            $GLOBALS['wpc_net_defer_queue'] = [];
        }
        if (!$q) {
            $GLOBALS['wpc_render_net_guard'] = false;
            return;
        }
        $dispatchQueued = $dar || isset($q['dispatch-after-response']);
        $rel = $dispatchQueued ? (!empty($GLOBALS['wpc_response_released']) || wpc_finish_request(true)) : wpc_finish_request();
        if ($dar) {
            $q = $GLOBALS['wpc_net_defer_queue'];
            $GLOBALS['wpc_net_defer_queue'] = [];
        }
        $GLOBALS['wpc_render_net_guard'] = false;
        if (!$rel) {
            unset($q['dispatch-after-response']);
            if (!$q) {
                return;
            }
            if (isset($q['cname-probe']) && function_exists('wpc_cdn_cname_probe_schedule')) {
                wpc_cdn_cname_probe_schedule();
            }
            if ($g && function_exists('wpc_cache_first_log') && function_exists('get_transient') && !get_transient('wpc_rg39_undrained')) {
                set_transient('wpc_rg39_undrained', 1, 600);
                wpc_cache_first_log('render-net-undrained', '', '', ['n' => count($q), 'ids' => implode(',', array_slice(array_keys($q), 0, 6))]);
            }
            return;
        }
        if (function_exists('ignore_user_abort')) {
            @wpc_host_call('ignore_user_abort', true);
        }
        if (function_exists('set_time_limit')) {
            @wpc_host_call('set_time_limit', 60);
        }
        $n = 0;
        foreach ($q as $id => $deferred) {
            if (++$n > WPC_NET_DEFER_MAX) {
                break;
            }
            try {
                if (is_callable($deferred)) {
                    WPC_Callbacks::call($deferred);
                }
            } catch (\Throwable $e) {
            }
        }
        if ($g && function_exists('wpc_cache_first_log') && function_exists('get_transient') && !get_transient('wpc_rg39_drained')) {
            set_transient('wpc_rg39_drained', 1, 600);
            wpc_cache_first_log('render-net-drained', '', '', ['n' => $n, 'blocked' => isset($g['n']) ? (int) $g['n'] : 0, 'ids' => implode(',', array_slice(array_keys($q), 0, 6))]);
        }
    }
}
if (!function_exists('wpc_render_guard_disarm')) {
    function wpc_render_guard_disarm()
    {
        $wasArmed = !empty($GLOBALS['wpc_render_net_guard']);
        $GLOBALS['wpc_render_net_guard'] = false;
        if (function_exists('remove_filter')) {
            remove_filter('pre_http_request', 'wpc_render_guard_filter', -2147483647);
        }
        return $wasArmed;
    }
}
if (function_exists('add_action')) {
    add_action('init', 'wpc_render_guard_arm', -2147483647);
}






if (!function_exists('wpc_uploads_harden')) {
    function wpc_uploads_harden()
    {
        try {
            if (!apply_filters('wpc_uploads_harden', true) || !function_exists('wp_get_upload_dir')) {
                return;
            }
            if (get_option(WPC_UPLOADS_HARDEN_VERSION_OPTION) === '7.10.649') {
                return;
            }
            $dir = wp_get_upload_dir();
            $base = isset($dir['basedir']) ? (string) $dir['basedir'] : '';
            if ($base === '' || !@is_dir($base) || !@is_writable($base)) {
                return;
            }
            $file = rtrim($base, '/') . '/.htaccess';
            $lines = [
                '<Files ~ "\.(php|php3|php4|php5|php7|php8|phtml|phar)$">',
                '  <IfModule mod_authz_core.c>',
                '    Require all denied',
                '  </IfModule>',
                '  <IfModule !mod_authz_core.c>',
                '    Order allow,deny',
                '    Deny from all',
                '  </IfModule>',
                '</Files>',
            ];
            if (!@file_exists($file)) {
                wpc_fs_put($file, "# BEGIN WP Compress Security\n" . implode("\n", $lines) . "\n# END WP Compress Security\n");
            } else {
                if (!function_exists('insert_with_markers') && defined('ABSPATH') && @is_readable(ABSPATH . 'wp-admin/includes/misc.php')) {
                    require_once ABSPATH . 'wp-admin/includes/misc.php';
                }
                if (function_exists('insert_with_markers')) {
                    @insert_with_markers($file, 'WP Compress Security', $lines);
                }
            }
            update_option(WPC_UPLOADS_HARDEN_VERSION_OPTION, '7.10.649', false);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('uploads-hardened', '', '', ['exists' => @file_exists($file) ? 1 : 0]);
            }
        } catch (\Throwable $e) {
        }
    }
    add_action('admin_init', 'wpc_uploads_harden', 60);
}

if (!function_exists('wpc_device_hidden_image_set')) {
    
    
    
    
    
    
    
    function wpc_device_hidden_image_set($html, $is_mobile)
    {
        $set = [];
        try {
            if (!is_string($html) || $html === '' || strlen($html) > 3000000) {
                return $set;
            }
            $cls = ($is_mobile ? 'elementor-hidden-(?:mobile|phone)' : 'elementor-hidden-desktop') . '|mega-sub-menu|sub-menu|elementor-nav-menu--dropdown|dropdown-menu';
            $rx  = '/<(div|section|main|article|aside|header|footer|figure|ul|li|nav)\b[^>]*class="[^"]*\b(?:' . $cls . ')\b[^"]*"[^>]*>/i';
            if (function_exists('apply_filters')) {
                $rx = (string) apply_filters('wpc_device_hidden_container_regex', $rx, $is_mobile);
            }
            $set = wpc_hidden_subtree_image_set($html, $rx);
            if (stripos($html, 'aria-hidden="true"') !== false) {
                $slideRx = '/<(div|section|article|li|figure)\b(?=[^>]*\baria-hidden="true")(?=[^>]*\bclass="[^"]*(?<![a-z0-9])slide(?![a-z0-9]))[^>]*>/i';
                foreach (wpc_hidden_subtree_image_set($html, $slideRx) as $slideKey => $one) {
                    $set['slide:' . $slideKey] = 1;
                }
            }
            if (preg_match('/metaslider|flexslider|ml-slider/i', $html)) {
                $shownRx = '/<(div|section|article|li|figure)\b(?=[^>]*\bstyle="[^"]*(?<![a-z-])display\s*:\s*none(?![a-z0-9-]))(?=[^>]*\bclass="[^"]*(?<![a-z0-9])slide(?![a-z0-9]))[^>]*>/i';
                $sliderRx = '/<(div|section|ul|ol)\b[^>]*\b(?:id|class)="[^"]*(?:metaslider|flexslider|ml-slider)[^"]*"[^>]*>/i';
                foreach (wpc_hidden_subtree_image_set($html, $shownRx, $sliderRx) as $slideKey => $one) {
                    $set['slide:' . $slideKey] = 1;
                }
            }
        } catch (\Throwable $e) {
            return [];
        }
        return $set;
    }

    
    function wpc_hidden_subtree_image_ranges($html, $rx)
    {
        $ranges = [];
        try {
            if (!preg_match_all($rx, $html, $m, PREG_OFFSET_CAPTURE) || count($m[0]) > 120) {
                return $ranges;
            }
            foreach ($m[0] as $k => $hit) {
                $tag = strtolower($m[1][$k][0]);
                $pos = $hit[1] + strlen($hit[0]);
                $depth = 1;
                $cap = min(strlen($html), $pos + 400000);
                $cur = $pos;
                while ($depth > 0 && $cur < $cap) {
                    $o = stripos($html, '<' . $tag, $cur);
                    $c = stripos($html, '</' . $tag, $cur);
                    if ($c === false) {
                        $depth = -1;
                        break;
                    }
                    if ($o !== false && $o < $c) {
                        $nx = $o + 1 + strlen($tag);
                        $ch = isset($html[$nx]) ? $html[$nx] : '';
                        if ($ch === ' ' || $ch === '>' || $ch === "\t" || $ch === "\n" || $ch === '/') {
                            $depth++;
                        }
                        $cur = $o + 1;
                    } else {
                        $nx = $c + 2 + strlen($tag);
                        $ch = isset($html[$nx]) ? $html[$nx] : '';
                        if ($ch === '>' || $ch === ' ' || $ch === "\t" || $ch === "\n") {
                            $depth--;
                        }
                        $cur = $c + 1;
                    }
                }
                if ($depth === 0) {
                    $ranges[] = [$hit[1], $cur];
                }
            }
        } catch (\Throwable $e) {
            return [];
        }
        return $ranges;
    }

    
    
    
    function wpc_hidden_subtree_image_set($html, $rx, $within = '')
    {
        $set = [];
        try {
            $ranges = wpc_hidden_subtree_image_ranges($html, $rx);
            if ($within !== '' && !empty($ranges)) {
                $outer = wpc_hidden_subtree_image_ranges($html, $within);
                $ranges = array_values(array_filter($ranges, function ($r) use ($outer) {
                    foreach ($outer as $o) {
                        if ($r[0] > $o[0] && $r[0] < $o[1]) {
                            return true;
                        }
                    }
                    return false;
                }));
            }
            if (empty($ranges)) {
                return $set;
            }
            $seen_hidden = [];
            $seen_visible = [];
            if (preg_match_all(class_exists('wps_rewriteLogic') ? '/' . wps_rewriteLogic::openTag('img|source') . '/i' : '/<(?:img|source)\b[^>]*>/i', $html, $im, PREG_OFFSET_CAPTURE)) {
                foreach ($im[0] as $tagHit) {
                    $at = $tagHit[1];
                    $in = false;
                    foreach ($ranges as $r) {
                        if ($at >= $r[0] && $at < $r[1]) {
                            $in = true;
                            break;
                        }
                    }
                    if (!preg_match_all('/(src|data-src|data-cp-src|srcset|data-srcset)="([^"]+)"/i', $tagHit[0], $am)) {
                        continue;
                    }
                    foreach ($am[2] as $amAt => $val) {
                        foreach ((stripos($am[1][$amAt], 'srcset') !== false ? wpc_srcset_urls($val) : [$val]) as $cand) {
                            $u = trim(preg_replace('/\s+\d+(?:\.\d+)?[wx]$/', '', trim($cand)));
                            if ($u === '' || strpos($u, 'data:') === 0) {
                                continue;
                            }
                            $bn = basename((string) (parse_url($u, PHP_URL_PATH) ?: $u));
                            if ($in) {
                                $seen_hidden[$u] = 1;
                                if ($bn !== '') {
                                    $seen_hidden['b:' . $bn] = 1;
                                }
                            } else {
                                $seen_visible[$u] = 1;
                                if ($bn !== '') {
                                    $seen_visible['b:' . $bn] = 1;
                                }
                            }
                        }
                    }
                }
            }
            foreach ($seen_hidden as $k2 => $one) {
                if (!isset($seen_visible[$k2])) {
                    $set[$k2] = 1;
                }
            }
        } catch (\Throwable $e) {
            return [];
        }
        return $set;
    }
}

if (!function_exists('wpc_device_hidden_has')) {
    function wpc_device_hidden_has($set, $url)
    {
        if (empty($set) || !is_array($set) || !is_string($url) || $url === '') {
            return false;
        }
        if (isset($set[$url])) {
            return true;
        }
        $bn = basename((string) (parse_url($url, PHP_URL_PATH) ?: $url));
        return $bn !== '' && isset($set['b:' . $bn]);
    }
}

if (!function_exists('wpc_hidden_slide_has')) {
    function wpc_hidden_slide_has($set, $url)
    {
        if (empty($set) || !is_array($set) || !is_string($url) || $url === '') {
            return false;
        }
        if (isset($set['slide:' . $url])) {
            return true;
        }
        $bn = basename((string) (parse_url($url, PHP_URL_PATH) ?: $url));
        return $bn !== '' && isset($set['slide:b:' . $bn]);
    }
}

if (!function_exists('wpc_unzone_url')) {
    
    
    
    
    
    
    
    function wpc_unzone_url($url)
    {
        try {
            if (!is_string($url) || $url === '' || strpos($url, 'data:') === 0) {
                return $url;
            }
            if (preg_match('#/u:(https?://.+)$#i', $url, $zone_match)) {
                $url = $zone_match[1];
            }
            $home = function_exists('home_url') ? (string) home_url() : '';
            if ($home === '') {
                return $url;
            }
            $home_host = strtolower((string) parse_url($home, PHP_URL_HOST));
            $url_host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if ($url_host === '' || $home_host === '') {
                return $url;
            }
            $strip_www = function ($h) { return strpos($h, 'www.') === 0 ? substr($h, 4) : $h; };
            if ($strip_www($url_host) === $strip_www($home_host)) {
                return $url;
            }
            $path = (string) parse_url($url, PHP_URL_PATH);
            if ($path === '' || (strpos($path, '/wp-content/') !== 0 && strpos($path, '/wp-includes/') !== 0)) {
                return $url;
            }
            if (!defined('ABSPATH') || !@file_exists(rtrim(ABSPATH, '/') . $path)) {
                return $url;
            }
            $query = (string) parse_url($url, PHP_URL_QUERY);
            return rtrim($home, '/') . $path . ($query !== '' ? '?' . $query : '');
        } catch (\Throwable $e) {
            return $url;
        }
    }
}

if (!function_exists('wpc_svg_inline_data')) {
    
    
    
    
    function wpc_svg_inline_data($url)
    {
        static $memo = [];
        try {
            if (!is_string($url) || $url === '' || strpos($url, 'data:') === 0) {
                return '';
            }
            if (isset($memo[$url])) {
                return $memo[$url];
            }
            $memo[$url] = '';
            $u = function_exists('wpc_unzone_url') ? wpc_unzone_url($url) : $url;
            $wpc_home = function_exists('home_url') ? strtolower((string) parse_url((string) home_url(), PHP_URL_HOST)) : '';
            $wpc_uh = strtolower((string) parse_url($u, PHP_URL_HOST));
            $wpc_sw = function ($h) { return strpos($h, 'www.') === 0 ? substr($h, 4) : $h; };
            if ($wpc_home === '' || $wpc_uh === '' || $wpc_sw($wpc_uh) !== $wpc_sw($wpc_home)) {
                return '';
            }
            $p = (string) parse_url($u, PHP_URL_PATH);
            if (substr(strtolower($p), -4) !== '.svg'
                || (strpos($p, '/wp-content/') !== 0 && strpos($p, '/wp-includes/') !== 0)) {
                return '';
            }
            if (!defined('ABSPATH')) {
                return '';
            }
            $f = wpc_install_file_real(rtrim(ABSPATH, '/') . $p);
            
            
            
            $max = 8192;
            if (function_exists('apply_filters')) {
                $max = max(0, (int) apply_filters('wpc_svg_inline_max_bytes', 8192));
            }
            if ($f === '' || $max < 1 || !@is_readable($f) || (int) @filesize($f) > $max) {
                return '';
            }
            $b = (string) @file_get_contents($f);
            if ($b === '' || stripos($b, '<svg') === false || stripos($b, '<script') !== false
                || stripos($b, 'onload=') !== false || stripos($b, 'javascript:') !== false) {
                return '';
            }
            $memo[$url] = 'data:image/svg+xml;base64,' . base64_encode($b);
            return $memo[$url];
        } catch (\Throwable $e) {
            return '';
        }
    }
}

if (!function_exists('wpc_unzone_css')) {
    function wpc_unzone_css($css)
    {
        try {
            if (!is_string($css) || $css === '' || stripos($css, 'url(') === false) {
                return $css;
            }
            if (function_exists('apply_filters') && !apply_filters('wpc_unzone_enabled', true)) {
                return $css;
            }
            $out = preg_replace_callback('#url\(\s*(["\']?)(https?://[^)"\']+)\1\s*\)#i', function ($m) {
                return 'url(' . $m[1] . wpc_unzone_url($m[2]) . $m[1] . ')';
            }, $css);
            return is_string($out) ? $out : $css;
        } catch (\Throwable $e) {
            return $css;
        }
    }
}

if (!function_exists('wpc_csp_violation_fallback_on')) {
    
    function wpc_csp_violation_fallback_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('csp_violation_fallback') === 1
            && (!function_exists('apply_filters') || apply_filters('wpc_csp_violation_fallback', true) !== false);
    }
}

if (!function_exists('wpc_csp_carrier_attr')) {
    
    function wpc_csp_carrier_attr()
    {
        return wpc_csp_violation_fallback_on() ? ' data-wpc-carrier="1"' : '';
    }
}

if (!function_exists('wpc_csp_carrier_body')) {
    
    function wpc_csp_carrier_body($code)
    {
        $code = (string) $code;
        if (!wpc_csp_violation_fallback_on()) {
            return $code;
        }
        $flag = 'document.currentScript&&document.currentScript.setAttribute("data-wpc-ran","1");';
        $prologue = preg_match('/^\s*(?:(["\'])use strict\1\s*;?\s*)+/', $code, $match) === 1 ? $match[0] : '';
        return $prologue . $flag . substr($code, strlen($prologue));
    }
}

if (!function_exists('wpc_csp_fallback_script')) {
    
    function wpc_csp_fallback_script()
    {
        return '<script id="wpc-csp-fallback">(function(){var d=document,w=0;'
            . 'function b(u){var i=u.indexOf(","),p=u.slice(i+1);return/;base64$/i.test(u.slice(0,i))?decodeURIComponent(escape(atob(p))):decodeURIComponent(p)}'
            . 'function r(c){var u=c.getAttribute("src"),k=c.getAttribute("type"),t=0;'
            . 'if(w||!u||u.slice(0,5).toLowerCase()!=="data:"||(k&&!/^(?:text|application)\/(?:x-)?javascript$/i.test(k))||c.hasAttribute("data-wpc-ran")||c.hasAttribute("data-wpc-rec"))return;'
            . 'c.setAttribute("data-wpc-rec","1");try{t=d.createElement("script");t.text=b(u);c.parentNode.insertBefore(t,c.nextSibling)}catch(e){}'
            . 'if(!t||!t.hasAttribute("data-wpc-ran")){w=1;console.warn("[WPC] a script carrier refused by the page Content-Security-Policy could not be run inline either")}}'
            . 'd.addEventListener("error",function(e){var c=e.target;if(c&&c.nodeType===1&&c.tagName==="SCRIPT"&&c.hasAttribute("data-wpc-carrier"))r(c)},true)})();</script>';
    }
}

if (!function_exists('wpc_inject_before_body_close')) {
    function wpc_inject_before_body_close($html, $payload)
    {
        if (!is_string($html) || $html === '' || !is_string($payload) || $payload === '') {
            return $html;
        }
        $body_close_pos = strripos($html, '</body>');
        if ($body_close_pos === false) {
            return $html . $payload;
        }
        return substr($html, 0, $body_close_pos) . $payload . substr($html, $body_close_pos);
    }
}

if (!function_exists('wpc_legacy_levers')) {
    function wpc_legacy_levers()
    {
        return [
            'remove-srcset'             => 'Remove srcset',
            'add-image-sizes'           => 'Add Image Sizes',
            'force-natural'             => 'Force Natural URLs',
            'fold-split'                => 'Fold Split',
            'emit-src-hints-always'     => 'Always Emit Source Hints',
            'disable-trigger-dom-event' => 'Disable onLoad Event',
            'force-delay-captcha'       => 'Force Delay reCAPTCHA (test)',
            'force-delay-jquery'        => 'Force Delay jQuery (test)',
            'minimal-mobile-css'        => 'Minimal Mobile CSS (Beta)',
            'maximum-mobile'            => "Maximum Optimization \u{2014} Interaction-Only (Beta)",
        ];
    }
}

if (!function_exists('wpc_legacy_lever_active')) {
    function wpc_legacy_lever_active($key)
    {
        $levers = wpc_legacy_levers();
        if (!isset($levers[$key]) || !function_exists('get_option') || !defined('WPS_IC_SETTINGS')) {
            return false;
        }
        $settings = get_option(WPS_IC_SETTINGS);
        return is_array($settings) && !empty($settings[$key]) && (string) $settings[$key] === '1';
    }
}

if (!function_exists('wpc_legacy_lever_states')) {
    function wpc_legacy_lever_states()
    {
        $states = [];
        foreach (wpc_legacy_levers() as $lever_key => $label) {
            $states[$lever_key] = ['label' => $label, 'on' => wpc_legacy_lever_active($lever_key)];
        }
        return $states;
    }
}










if (!function_exists('wpc_delay_v3_autoheal')) {
    function wpc_delay_v3_autoheal()
    {
        if (!function_exists('get_option') || !defined('WPS_IC_SETTINGS')) {
            return;
        }
        $settings = get_option(WPS_IC_SETTINGS);
        if (!is_array($settings) || !isset($settings['delay-js-v2']) || (string) $settings['delay-js-v2'] !== '1') {
            return;
        }
        if (!isset($settings['delay-js-v3']) || (string) $settings['delay-js-v3'] !== '0') {
            return;
        }
        if (function_exists('apply_filters') && !apply_filters('wpc_delay_v3_auto', true)) {
            return;
        }
        if (function_exists('wpc_setting_chosen') && wpc_setting_chosen('delay-js-v3')) {
            return;
        }
        $settings['delay-js-v3'] = '1';
        update_option(WPS_IC_SETTINGS, $settings);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('delay-v3-autoheal', '', '', array());
        }
    }
}












if (!function_exists('wpc_delay_excludes_key')) {
    function wpc_delay_excludes_key($subset)
    {
        return ($subset === 'delay_js_v2' || $subset === 'delay_js_v3') ? 'delay_js_v3' : (string) $subset;
    }
}








if (!function_exists('wpc_delay_excludes_fold')) {
    function wpc_delay_excludes_fold($excludes)
    {
        if (!is_array($excludes) || !array_key_exists('delay_js_v2', $excludes)) {
            return $excludes;
        }
        $folded = [];
        $seen = [];
        $sources = [
            isset($excludes['delay_js_v3']) && is_array($excludes['delay_js_v3']) ? $excludes['delay_js_v3'] : [],
            is_array($excludes['delay_js_v2']) ? $excludes['delay_js_v2'] : [],
        ];
        foreach ($sources as $list) {
            foreach ($list as $pattern) {
                $pattern = trim((string) $pattern);
                $pattern_key = strtolower($pattern);
                if ($pattern === '' || isset($seen[$pattern_key])) {
                    continue;
                }
                $seen[$pattern_key] = true;
                $folded[] = $pattern;
            }
        }
        $excludes['delay_js_v3'] = $folded;
        unset($excludes['delay_js_v2']);
        return $excludes;
    }
}






if (!function_exists('wpc_url_excludes_import')) {
    function wpc_url_excludes_import($url_excludes)
    {
        if (!is_array($url_excludes)) {
            return null;
        }
        $lists = [];
        foreach ($url_excludes as $setting_name => $list) {
            if (!is_array($list)) {
                continue;
            }
            $entries = [];
            foreach ($list as $entry) {
                if (!is_scalar($entry)) {
                    continue;
                }
                $entry = trim((string) $entry);
                if ($entry !== '') {
                    $entries[] = $entry;
                }
            }
            $lists[(string) $setting_name] = $entries;
        }
        return $lists;
    }
}






if (!function_exists('wpc_cache_query_params_import')) {
    function wpc_cache_query_params_import($query_params)
    {
        if (!is_array($query_params)) {
            return null;
        }
        $stored = get_option('wps_ic_cache_query_params', []);
        $stored = is_array($stored) ? $stored : [];
        foreach (['params', 'exclude_params'] as $list_name) {
            if (!isset($query_params[$list_name]) || !is_array($query_params[$list_name])) {
                continue;
            }
            $entries = [];
            foreach ($query_params[$list_name] as $entry) {
                if (is_scalar($entry) && trim((string) $entry) !== '') {
                    $entries[] = trim(sanitize_text_field((string) $entry));
                }
            }
            $stored[$list_name] = $entries;
        }
        return $stored;
    }
}




if (!function_exists('wpc_rebake_advanced_cache_if_on')) {
    function wpc_rebake_advanced_cache_if_on()
    {
        $settings = get_option(WPS_IC_SETTINGS);
        if (empty($settings['cache']['advanced']) || $settings['cache']['advanced'] != '1') {
            return '';
        }
        if (!class_exists('wps_ic_htaccess')) {
            include_once WPS_IC_DIR . 'classes/htaccess.class.php';
        }
        $htaccess = new wps_ic_htaccess();
        return (string) $htaccess->setAdvancedCache();
    }
}

if (!function_exists('wpc_rebake_dropin_host_config')) {
    function wpc_rebake_dropin_host_config()
    {
        if (!defined('WP_COMPRESS_ADVANCED_CACHE') || defined('WPC_CACHE_HOST_CONFIG') || (defined('WP_CLI') && WP_CLI)) {
            return false;
        }
        if (function_exists('wpc_warm_request') && wpc_warm_request()) {
            return false;
        }
        $settings = get_option(WPS_IC_SETTINGS);
        if (empty($settings['cache']['advanced']) || $settings['cache']['advanced'] != '1') {
            return false;
        }
        $version = defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '';
        $claim = 'wpc_dropin_hostcfg_' . sanitize_key($version);
        $claimedAt = get_option($claim);
        if ($claimedAt !== false) {
            if (!is_numeric($claimedAt) || time() - (int) $claimedAt < 86400 || !delete_option($claim)) {
                return false;
            }
        }
        if (!add_option($claim, time(), '', 'yes')) {
            return false;
        }
        $verdict = wpc_rebake_advanced_cache_if_on();
        if (in_array($verdict, ['', 'written', 'unchanged', 'foreign', 'blocked'], true)) {
            update_option($claim, 'done', true);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('dropin-hostcfg-rebake', '', '', ['verdict' => $verdict]);
        }
        return $verdict;
    }
}

if (function_exists('add_action')) {
    add_action('shutdown', 'wpc_rebake_dropin_host_config', 5, 0);
    $wpc_queue_host_rebake = static function () {
        add_action('shutdown', 'wpc_rebake_advanced_cache_if_on', 5, 0);
    };
    foreach (['home', 'siteurl', WPS_IC_CF_CNAME, 'ic_custom_cname', 'icl_sitepress_settings', 'polylang'] as $wpc_host_option) {
        foreach (['add_option_', 'update_option_', 'delete_option_'] as $wpc_host_hook) {
            add_action($wpc_host_hook . $wpc_host_option, $wpc_queue_host_rebake, 10, 0);
        }
    }
    foreach (['wp_initialize_site', 'wp_update_site', 'wp_delete_site'] as $wpc_host_hook) {
        add_action($wpc_host_hook, $wpc_queue_host_rebake, 10, 0);
    }
    unset($wpc_queue_host_rebake, $wpc_host_option, $wpc_host_hook);
}


if (!function_exists('wpc_excludes_list_keys')) {
    function wpc_excludes_list_keys()
    {
        return ['cdn', 'lazy', 'adaptive', 'webp', 'critical_css', 'delay_js', 'delay_js_v2', 'delay_js_v3', 'cache', 'simple_caching', 'minify_html', 'defer_js', 'combine_js', 'js_minify', 'inline_js', 'font_display', 'css_combine', 'exclude-scripts-to-footer', 'lastLoadScript', 'deferScript'];
    }
}


if (!function_exists('wpc_excludes_shape')) {
    function wpc_excludes_shape($excludes)
    {
        if (!is_array($excludes)) {
            return [];
        }
        $reshaped = 0;
        foreach (wpc_excludes_list_keys() as $key) {
            if (isset($excludes[$key]) && !is_array($excludes[$key])) {
                $excludes[$key] = is_string($excludes[$key]) ? array_values(array_filter(array_map('trim', explode("\n", $excludes[$key])))) : [];
                $reshaped++;
            }
        }
        foreach (['page_excludes', 'page_excludes_files', 'per_page_settings'] as $key) {
            if (isset($excludes[$key]) && !is_array($excludes[$key])) {
                $excludes[$key] = [];
                $reshaped++;
            }
        }
        if ($reshaped && function_exists('wpc_belt_receipt')) {
            wpc_belt_receipt('excludes-reshaped', ['n' => $reshaped], true, '');
        }
        return $excludes;
    }
    if (function_exists('add_filter')) {
        add_filter('option_wpc-excludes', 'wpc_excludes_shape', 1, 1);
    }
}

if (!function_exists('wpc_purge_rules_shape')) {
    
    function wpc_purge_rules_shape($rules)
    {
        if (!is_array($rules)) {
            return [];
        }
        if (!empty($rules['scheduled']) && (!is_string($rules['scheduled']) || strtotime('today ' . $rules['scheduled']) === false)) {
            $rules['scheduled'] = '';
        }
        if (!empty($rules['hooks'])) {
            $rules['hooks'] = is_array($rules['hooks']) ? array_filter($rules['hooks'], 'is_string') : [];
        }
        foreach (['post-publish', 'type-lists'] as $key) {
            if (isset($rules[$key]) && !is_array($rules[$key])) {
                $rules[$key] = [];
            }
        }
        if (isset($rules['type-lists'])) {
            $rules['type-lists'] = array_filter($rules['type-lists'], 'is_array');
        }
        return $rules;
    }

    
    function wpc_purge_rules_read($rules)
    {
        $shaped = wpc_purge_rules_shape($rules);
        if ($shaped !== $rules && function_exists('wpc_belt_receipt')) {
            $keys = [];
            foreach ((array) $rules as $key => $value) {
                if (!array_key_exists($key, $shaped) || $shaped[$key] !== $value) {
                    $keys[] = $key;
                }
            }
            wpc_belt_receipt('purge-rules-reshaped', ['keys' => $keys], true, '');
        }
        return $shaped;
    }
    if (function_exists('add_filter')) {
        add_filter('option_wps_ic_purge_rules', 'wpc_purge_rules_read', 1, 1);
    }
}


if (!function_exists('wpc_import_groups_ok')) {
    function wpc_import_groups_ok($data)
    {
        if (!is_array($data)) {
            return false;
        }
        foreach (['settings', 'excludes', 'cache', 'cache_cookies'] as $group) {
            if (isset($data[$group]) && !is_array($data[$group])) {
                return false;
            }
        }
        if (isset($data['settings'])) {
            if (!$data['settings']) {
                return false;
            }
            $options = new wps_ic_options();
            foreach ($options::$recommendedSettings as $section => $default) {
                if (is_array($default) && isset($data['settings'][$section]) && !is_array($data['settings'][$section]) && $data['settings'][$section] !== false) {
                    return false;
                }
            }
        }
        if (isset($data['cache']) && wpc_purge_rules_shape($data['cache']) !== $data['cache']) {
            return false;
        }
        foreach (['cookies', 'exclude_cookies'] as $list) {
            if (isset($data['cache_cookies'][$list]) && !is_array($data['cache_cookies'][$list])) {
                return false;
            }
        }
        foreach (wpc_excludes_list_keys() as $key) {
            if (isset($data['excludes'][$key]) && is_array($data['excludes'][$key]) && array_filter($data['excludes'][$key], 'is_array')) {
                return false;
            }
        }
        return true;
    }
}






if (!function_exists('wpc_delay_excludes_migrate')) {
    function wpc_delay_excludes_migrate()
    {
        if (!function_exists('get_option')) {
            return;
        }
        $excludes = get_option('wpc-excludes');
        if (!is_array($excludes) || !array_key_exists('delay_js_v2', $excludes)) {
            return;
        }
        $before = isset($excludes['delay_js_v3']) && is_array($excludes['delay_js_v3']) ? count($excludes['delay_js_v3']) : 0;
        $v2_count = is_array($excludes['delay_js_v2']) ? count($excludes['delay_js_v2']) : 0;
        $unfolded = $excludes;
        $excludes = wpc_delay_excludes_fold($excludes);
        
        
        
        
        
        
        if (function_exists('wpc_delivery_config_stamped') && wpc_delivery_config_stamped($unfolded)) {
            update_option('wpc_dcv', wpc_delivery_config_signature($excludes), false);
        }
        update_option('wpc-excludes', $excludes);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('delay-excl-fold', '', '', array('v2' => $v2_count, 'v3_before' => $before, 'n' => count($excludes['delay_js_v3'])));
        }
    }
    if (function_exists('add_action')) {
        add_action('init', 'wpc_delay_excludes_migrate', 4);
    }
}



if (!function_exists('wpc_lazy_excludes_write')) {
    function wpc_lazy_excludes_write($entries)
    {
        $excludes = get_option('wpc-excludes');
        $excludes = is_array($excludes) ? $excludes : [];
        $list = [];
        foreach ((array) $entries as $entry) {
            $entry = trim((string) $entry);
            if ($entry !== '' && !in_array($entry, $list, true)) {
                $list[] = $entry;
            }
        }
        $excludes['lazy'] = $list;
        update_option('wpc-excludes', $excludes);
    }
}









if (!function_exists('wpc_lazy_excludes_migrate')) {
    function wpc_lazy_excludes_migrate()
    {
        if (!function_exists('get_option') || get_option('wpc_lazy_excludes_folded')) {
            return;
        }
        $oldEntries = get_option('wpc-ic-lazy-exclude');
        if (is_string($oldEntries)) {
            $oldEntries = preg_split('/\r\n|\r|\n/', $oldEntries);
        }
        $excludes = get_option('wpc-excludes');
        $excludes = is_array($excludes) ? $excludes : [];
        $list = isset($excludes['lazy']) && is_array($excludes['lazy']) ? array_values($excludes['lazy']) : [];
        $known = array_map('strtolower', array_map('trim', array_map('strval', $list)));
        $added = 0;
        foreach ((array) $oldEntries as $entry) {
            $entry = trim((string) $entry);
            if ($entry !== '' && !in_array(strtolower($entry), $known, true)) {
                $list[] = $entry;
                $known[] = strtolower($entry);
                $added++;
            }
        }
        if ($added > 0) {
            $unfolded = $excludes;
            $excludes['lazy'] = $list;
            
            
            if (function_exists('wpc_delivery_config_stamped') && wpc_delivery_config_stamped($unfolded)) {
                update_option('wpc_dcv', wpc_delivery_config_signature($excludes), false);
            }
            update_option('wpc-excludes', $excludes);
        }
        update_option('wpc_lazy_excludes_folded', 1);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('lazy-excl-fold', '', '', array('added' => $added, 'n' => count($list)));
        }
    }
    if (function_exists('add_action')) {
        add_action('init', 'wpc_lazy_excludes_migrate', 4);
    }
}

if (!function_exists('wpc_ucss_divi5_guard')) {
    
    
    
    
    
    
    function wpc_ucss_divi5_guard()
    {
        static $is_divi5 = null;
        if ($is_divi5 === null) {
            $is_divi5 = false;
            try {
                if (function_exists('wp_get_theme') && function_exists('get_template')) {
                    $theme = wp_get_theme(get_template());
                    if ($theme && stripos((string) $theme->get('Name'), 'divi') !== false
                        && (int) $theme->get('Version') >= 5) {
                        $is_divi5 = true;
                    }
                }
            } catch (\Throwable $e) {
                $is_divi5 = false;
            }
        }
        return (bool) apply_filters('wpc_ucss_divi5_guard', $is_divi5);
    }
    if (function_exists('add_action')) {
        add_action('after_switch_theme', function () {
        try {
            if (!wpc_ucss_divi5_guard()) { return; }
            $settings = get_option(WPS_IC_SETTINGS);
            if (is_array($settings) && !empty($settings['used-css']) && $settings['used-css'] == '1'
                && function_exists('wpc_r2_rollback')) {
                wpc_r2_rollback('divi5-store-guard-themeswitch');
            }
        } catch (\Throwable $e) {
        }
        });
    }
}














if (!function_exists('wpc_cdn_cname_is_reachable')) {
    function wpc_cdn_cname_spool_on()
    {
        if (function_exists('doing_filter') && defined('WPC_POLICY_OPTION') && doing_filter(WPC_POLICY_OPTION)) return false;
        $off = function_exists('wpc_policy_cohort') ? wpc_policy_cohort('off_cname_probe_spool') === 1 : wpc_policy_cohort_stored('off_cname_probe_spool');
        return !$off;
    }

    function wpc_cdn_cname_host_norm($host)
    {
        $host = strtolower(trim((string) preg_replace('#^https?://#', '', (string) $host)));
        return trim((string) strtok($host, '/'));
    }

    function wpc_cdn_cname_option_rows($name)
    {
        $raw = null;
        if (function_exists('wp_load_alloptions')) {
            $all = wp_load_alloptions();
            $raw = isset($all[$name]) ? (function_exists('maybe_unserialize') ? maybe_unserialize($all[$name]) : $all[$name]) : null;
        } elseif (function_exists('get_option')) {
            $raw = get_option($name, []);
        }
        return is_array($raw) ? $raw : [];
    }

    function wpc_cdn_cname_dns_ok($host)
    {
        $ok = false;
        if (function_exists('dns_get_record')) {
            $recs = @dns_get_record($host, DNS_A + DNS_AAAA + DNS_CNAME);
            $ok = is_array($recs) && count($recs) > 0;
        }
        if (!$ok && function_exists('gethostbyname')) {
            $ip = @gethostbyname($host);
            $ok = is_string($ip) && $ip !== '' && $ip !== $host;
        }
        return $ok;
    }

    function wpc_cdn_cname_note_outcome($ok, $host, $seen, $purged)
    {
        $corroborated = !$ok && $seen === $host;
        if ($ok) {
            if ($seen !== '') {
                delete_option('wpc_cname117_seen');
            }
        } elseif (!$corroborated) {
            update_option('wpc_cname117_seen', $host, false);
        } else {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('cdn-cname-unreachable', '', '', ['host' => $host]);
            }
            if ($purged !== $host && update_option('wpc_cname117_purged', $host, false)) {
                if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'purgeAllCache')) {
                    wps_ic_cache::purgeAllCache();
                }
            }
        }
    }

    function wpc_cdn_cname_transient_verdict($host)
    {
        if (!function_exists('get_transient') || !function_exists('wpc_delivery_stored_options')) return null;
        $k = 'wpc_cname117_' . substr(md5($host), 0, 16);
        $v = get_transient($k);
        if ($v !== 'ok' && $v !== 'down') return null;
        $rows = wpc_delivery_stored_options(['_transient_' . $k, '_transient_timeout_' . $k]);
        $object_cache = function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache();
        if ($rows === null || wpc_delivery_stored_transient($k, $rows, $object_cache) !== $v) return null;
        $now = time();
        $timeout = (int) ($rows['_transient_timeout_' . $k] ?? 0);
        return ['v' => $v, 't' => $now, 'x' => $timeout > $now ? $timeout : $now + ($v === 'ok' ? HOUR_IN_SECONDS : 600)];
    }

    function wpc_cdn_cname_adopt_transient($host, $hk)
    {
        $entry = wpc_cdn_cname_transient_verdict($host);
        if ($entry === null) return null;
        $verdicts = wpc_cdn_cname_option_rows('wpc_cname117_v');
        unset($verdicts[$hk]);
        $verdicts[$hk] = $entry;
        update_option('wpc_cname117_v', array_slice($verdicts, -4, null, true), true);
        return $entry;
    }

    function wpc_cdn_cname_probe_run($host)
    {
        try {
            if (!wpc_cdn_cname_spool_on() || !function_exists('update_option') || !function_exists('wpc_delivery_stored_options')) return null;
            $host = wpc_cdn_cname_host_norm($host);
            if ($host === '' || !wpc_delivery_context_settled() || !(bool) apply_filters('wpc_cdn_cname_probe', true)) return null;
            $stored = wpc_delivery_stored_options(['ic_custom_cname', WPS_IC_CF_CNAME, 'wpc_cname117_seen', 'wpc_cname117_purged']);
            if ($stored === null
                || !in_array($host, [wpc_cdn_cname_host_norm($stored['ic_custom_cname'] ?? ''), wpc_cdn_cname_host_norm($stored[WPS_IC_CF_CNAME] ?? '')], true)) {
                return null;
            }
            $hk = substr(md5($host), 0, 16);
            $claims = wpc_cdn_cname_option_rows('wpc_cname117_q');
            $claims[$hk] = time();
            update_option('wpc_cname117_q', array_slice($claims, -4, null, true), true);
            $ok = wpc_cdn_cname_dns_ok($host);
            $seen = (string) ($stored['wpc_cname117_seen'] ?? '');
            $now = time();
            $verdicts = wpc_cdn_cname_option_rows('wpc_cname117_v');
            $before = isset($verdicts[$hk]['v']) ? $verdicts[$hk]['v'] : ((wpc_cdn_cname_transient_verdict($host)['v'] ?? null));
            unset($verdicts[$hk]);
            $verdicts[$hk] = ['v' => $ok ? 'ok' : 'down', 't' => $now, 'x' => $now + ($ok ? 6 * HOUR_IN_SECONDS : (!$ok && $seen === $host ? HOUR_IN_SECONDS : 600))];
            update_option('wpc_cname117_v', array_slice($verdicts, -4, null, true), true);
            wpc_cdn_cname_note_outcome($ok, $host, $seen, (string) ($stored['wpc_cname117_purged'] ?? ''));
            if ($ok && $before !== 'ok' && class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'purgeAllCache')) {
                wps_ic_cache::purgeAllCache();
            }
            return $ok;
        } catch (\Throwable $e) {
            return null;
        }
    }

    function wpc_cdn_cname_probe_queue($host)
    {
        $claims = wpc_cdn_cname_option_rows('wpc_cname117_q');
        $hk = substr(md5($host), 0, 16);
        if (isset($claims[$hk]) && time() - (int) $claims[$hk] < 300) return false;
        if (function_exists('wpc_render_guard_active') && wpc_render_guard_active() && function_exists('wpc_net_defer')
            && wpc_net_defer('cname-probe', function () use ($host) { wpc_cdn_cname_probe_run($host); })) {
            return true;
        }
        return wpc_cdn_cname_probe_schedule();
    }

    function wpc_cdn_cname_probe_schedule()
    {
        if (!function_exists('wp_schedule_single_event') || !function_exists('wp_next_scheduled')) return false;
        if (wp_next_scheduled('wpc_cname_probe_due')) return true;
        return (bool) wp_schedule_single_event(time() + 30, 'wpc_cname_probe_due');
    }

    function wpc_delivery_event_held($hook, $holds = 0)
    {
        if ((int) $holds >= 12 || !wpc_cdn_cname_spool_on() || wpc_delivery_context_settled()) return false;
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')) return false;
        if ($hook === 'wpc_cname_probe_due') {
            if (!wp_next_scheduled('wpc_cname_probe_due')) wp_schedule_single_event(time() + 300, 'wpc_cname_probe_due');
            return true;
        }
        if ($hook === 'wpc_delivery_verify_run') {
            if (!wp_next_scheduled('wpc_delivery_verify_run')) wp_schedule_single_event(time() + 300, 'wpc_delivery_verify_run');
            return true;
        }
        return false;
    }

    function wpc_cdn_cname_probe_admin()
    {
        if (!function_exists('wp_next_scheduled') || !wp_next_scheduled('wpc_cname_probe_due')) return;
        wp_clear_scheduled_hook('wpc_cname_probe_due');
        wpc_cdn_cname_probe_due();
    }

    function wpc_cdn_cname_probe_now_or_queue($host)
    {
        $host = wpc_cdn_cname_host_norm($host);
        if ($host === '' || !wpc_cdn_cname_spool_on()) return null;
        if (function_exists('wpc_dispatch_after_response_background') && wpc_dispatch_after_response_background()) {
            return wpc_cdn_cname_probe_run($host);
        }
        wpc_cdn_cname_probe_queue($host);
        return null;
    }

    function wpc_cdn_cname_probe_due()
    {
        if (!wpc_cdn_cname_spool_on() || !function_exists('wpc_delivery_stored_options')) return;
        $stored = wpc_delivery_stored_options(['ic_custom_cname', WPS_IC_CF_CNAME]);
        $verdicts = wpc_cdn_cname_option_rows('wpc_cname117_v');
        $holds = (int) get_option('wpc_cname117_holds', 0);
        foreach ((array) $stored as $value) {
            $host = wpc_cdn_cname_host_norm($value);
            $e = $verdicts[substr(md5($host), 0, 16)] ?? null;
            if ($host !== '' && (!is_array($e) || (int) ($e['x'] ?? 0) < time())) {
                if (wpc_delivery_event_held('wpc_cname_probe_due', $holds)) {
                    update_option('wpc_cname117_holds', $holds + 1, false);
                    return;
                }
                wpc_cdn_cname_probe_run($host);
            }
        }
        if ($holds) delete_option('wpc_cname117_holds');
    }

    function wpc_cdn_cname_reachable_stored($host, &$inputs)
    {
        if (!wpc_delivery_context_settled()) {
            wpc_delivery_record_decision($inputs, 'wpc_cdn_cname_settled', true, false);
            return false;
        }
        $probe = (bool) apply_filters('wpc_cdn_cname_probe', true);
        wpc_delivery_record_decision($inputs, 'wpc_cdn_cname_probe', true, $probe);
        if (!$probe || (!function_exists('dns_get_record') && !function_exists('gethostbyname')) || !function_exists('get_transient')) {
            return true;
        }
        $hk = substr(md5($host), 0, 16);
        $verdicts = wpc_cdn_cname_option_rows('wpc_cname117_v');
        $e = $verdicts[$hk] ?? null;
        if (!is_array($e) || !in_array($e['v'] ?? '', ['ok', 'down'], true)) {
            $e = wpc_cdn_cname_adopt_transient($host, $hk);
            $verdicts = wpc_cdn_cname_option_rows('wpc_cname117_v');
            $e = $verdicts[$hk] ?? $e;
        }
        if (!is_array($e) || !in_array($e['v'] ?? '', ['ok', 'down'], true) || (int) ($e['x'] ?? 0) < time()) {
            wpc_cdn_cname_probe_now_or_queue($host);
            $verdicts = wpc_cdn_cname_option_rows('wpc_cname117_v');
            $e = $verdicts[$hk] ?? null;
        }
        if (!is_array($e) || !in_array($e['v'] ?? '', ['ok', 'down'], true)) {
            wpc_delivery_record_decision($inputs, 'wpc_cdn_cname_settled', true, false);
            return false;
        }
        wpc_delivery_record_option($inputs, 'wpc_cname117_v', $verdicts, [$hk => true]);
        return $e['v'] === 'ok';
    }

    function wpc_cdn_cname_resolution_rows(array $inputs, $key, $fresh = false)
    {
        global $wpdb;
        static $memo = [];
        $names = array_column($inputs, 'option');
        if ($names === [] || !wpc_delivery_context_settled()) return null;
        $names = array_merge($names, ['_transient_' . $key, '_transient_timeout_' . $key, 'wpc_cname117_purged', 'wpc_cname117_seen']);
        $memo_key = ($wpdb->options ?? '') . '|' . implode('|', $names) . '|' . md5(serialize([array_column($inputs, 'value'), function_exists('get_transient') ? get_transient($key) : null]));
        if ($fresh || !isset($memo[$memo_key])) {
            $memo[$memo_key] = wpc_delivery_stored_options($names);
        }
        $rows = $memo[$memo_key];
        if ($rows === null) return null;
        foreach ($inputs as $input) {
            if (!isset($input['option'])) continue;
            $name = $input['option'];
            if (array_key_exists($name, $rows) ? !wpc_delivery_option_values_match($input['value'], $rows[$name]) : $input['value'] !== false) {
                return null;
            }
        }
        return $rows;
    }

    function wpc_cdn_cname_is_reachable($host, &$inputs = null)
    {
        try {
            $host = strtolower(trim((string) preg_replace('#^https?://#', '', (string) $host)));
            $host = trim((string) strtok($host, '/'));
            if ($host === '') return true;
            if (wpc_cdn_cname_spool_on()) return wpc_cdn_cname_reachable_stored($host, $inputs);
            $k = 'wpc_cname117_' . substr(md5($host), 0, 16);
            $rows = $inputs !== null ? wpc_cdn_cname_resolution_rows($inputs, $k) : null;
            if ($inputs !== null && $rows === null) {
                wpc_delivery_record_decision($inputs, 'wpc_cdn_cname_settled', true, false);
                return false;
            }
            $probe = (bool) apply_filters('wpc_cdn_cname_probe', true);
            wpc_delivery_record_decision($inputs, 'wpc_cdn_cname_probe', true, $probe);
            if (!$probe
                || (!function_exists('dns_get_record') && !function_exists('gethostbyname'))
                || !function_exists('get_transient')) {
                return true;
            }
            if ($rows === null) return false;
            $object_cache = function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache();
            $v = get_transient($k);
            if ($v === false) $rows = wpc_cdn_cname_resolution_rows($inputs, $k, true);
            if ($rows === null || $v !== wpc_delivery_stored_transient($k, $rows, $object_cache)) {
                wpc_delivery_record_decision($inputs, 'wpc_cdn_cname_settled', true, false);
                return false;
            }
            if ($v !== false) {
                $inputs[] = ['transient' => $k, 'value' => $v];
                return $v === 'ok';
            }
            $ok = wpc_cdn_cname_dns_ok($host);
            $rows = wpc_cdn_cname_resolution_rows($inputs, $k, true);
            if ($rows === null || wpc_delivery_stored_transient($k, $rows, $object_cache) !== false) {
                wpc_delivery_record_decision($inputs, 'wpc_cdn_cname_settled', true, false);
                return false;
            }
            $seen = (string) ($rows['wpc_cname117_seen'] ?? '');
            $corroborated = !$ok && $seen === $host;
            $verdict = $ok ? 'ok' : 'down';
            set_transient($k, $verdict, $ok ? 6 * HOUR_IN_SECONDS : ($corroborated ? HOUR_IN_SECONDS : 600));
            $inputs[] = ['transient' => $k, 'value' => $verdict];
            wpc_cdn_cname_resolution_rows($inputs, $k, true);
            wpc_cdn_cname_note_outcome($ok, $host, $seen, (string) ($rows['wpc_cname117_purged'] ?? ''));
            return $ok;
        } catch (\Throwable $e) {
            wpc_delivery_record_decision($inputs, 'wpc_cdn_cname_settled', true, false);
            return false;
        }
    }
}

if (function_exists('add_action')) {
    add_action('wpc_cname_probe_due', 'wpc_cdn_cname_probe_due');
    add_action('admin_init', 'wpc_cdn_cname_probe_admin', 20);
    foreach (['ic_custom_cname', WPS_IC_CF_CNAME] as $wpc_cname_option) {
        add_action('update_option_' . $wpc_cname_option, function ($old, $new) {
            wpc_cdn_cname_probe_now_or_queue($new);
        }, 10, 2);
        add_action('add_option_' . $wpc_cname_option, function ($option, $value) {
            wpc_cdn_cname_probe_now_or_queue($value);
        }, 10, 2);
    }
    unset($wpc_cname_option);
}

if (!function_exists('wpc_fonts_origin_settings')) {
    







    function wpc_fonts_origin_settings($settings)
    {
        if (!is_array($settings)) {
            return $settings;
        }
        if (($settings['replace-fonts'] ?? '') === 'local' && get_option('wpc_font_localization_pending')) {
            $settings['replace-fonts'] = '';
            return $settings;
        }
        if (!function_exists('wpc_lever')) {
            return $settings;
        }
        $origin = wpc_lever('fonts_origin');
        if (in_array($origin, [1, '1', 'on', true], true)) {
            if (function_exists('wpc_font_localizer_present') && wpc_font_localizer_present() !== false) {
                return $settings;
            }
            $settings['replace-fonts'] = 'local';
        } elseif (in_array($origin, [0, '0', 'off', false], true)) {
            $settings['replace-fonts'] = '';
        }
        return $settings;
    }
}
if (!function_exists('wpc_levered_settings')) {
    




    function wpc_levered_settings($settings)
    {
        if (!is_array($settings)) {
            return $settings;
        }
        $settings = wpc_crit_shown_settings(wpc_fonts_origin_settings($settings));
        if (!function_exists('wpc_lever')) {
            return $settings;
        }
        $delay = wpc_lever('delay_js');
        if ($delay === null) {
            return $settings;
        }
        $on = in_array($delay, [1, '1', 'on', true], true);
        $off = in_array($delay, [0, '0', 'off', false], true);
        if ($on || $off) {
            foreach (['delay-js', 'delay-js-v2', 'delay-js-v3'] as $key) {
                $settings[$key] = $on ? '1' : '0';
            }
        }
        return $settings;
    }
}
if (!function_exists('wpc_menu_early_on')) {
    
    function wpc_menu_early_on()
    {
        $lever = function_exists('wpc_lever') ? wpc_lever('menu_early') : null;
        return in_array($lever, [1, '1', 'on', true], true);
    }
}
if (!function_exists('wpc_after_hero_on')) {
    
    function wpc_after_hero_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('after_hero') === 1 && apply_filters('wpc_after_hero', true);
    }
}
if (!function_exists('wpc_delay_host_rule_on')) {
    
    function wpc_delay_host_rule_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('delay_host_rule') === 1 && apply_filters('wpc_delay_host_rule', true);
    }
}
if (!function_exists('wpc_menu_early_wide_on')) {
    
    function wpc_menu_early_wide_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('menu_early_wide') === 1 && apply_filters('wpc_menu_early_wide', true);
    }
}
if (!function_exists('wpc_menu_binder_scan_on')) {
    
    function wpc_menu_binder_scan_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_menu_binder_scan') !== 1;
    }
}
if (!function_exists('wpc_menu_candidates_on')) {
    
    function wpc_menu_candidates_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_menu_candidates') !== 1;
    }
}
if (!function_exists('wpc_menu_native_hold_on')) {
    
    function wpc_menu_native_hold_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_menu_native_hold') !== 1;
    }
}
if (!function_exists('wpc_popup_interim_on')) {
    
    function wpc_popup_interim_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_popup_interim') !== 1;
    }
}
if (!function_exists('wpc_face_block_live_on')) {
    
    function wpc_face_block_live_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_wc_face_block_live') !== 1;
    }
}
if (!function_exists('wpc_deferred_needs_hero')) {
    
    function wpc_deferred_needs_hero()
    {
        if (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('deferred_needs_hero') !== 1) {
            return false;
        }
        if (!class_exists('wps_ic_atf_observation')) {
            return true;
        }
        $device = class_exists('wps_rewriteLogic') && !empty(wps_rewriteLogic::$isMobile) ? 'mobile' : 'desktop';
        $devices = class_exists('wps_rewriteLogic') && wps_rewriteLogic::wpc_combined_crit_on() ? ['mobile', 'desktop'] : [$device];
        foreach ($devices as $rendered) {
            if (wps_ic_atf_observation::lcpImageStem($rendered) === '' && wps_ic_atf_observation::lcpBackgroundUrl($rendered) === '') {
                return true;
            }
        }
        return false;
    }
}
if (!function_exists('wpc_deferred_after_lcp_on')) {
    
    function wpc_deferred_after_lcp_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('deferred_after_lcp') === 1
            && apply_filters('wpc_deferred_after_lcp', true) && !wpc_deferred_needs_hero();
    }
}
if (!function_exists('wpc_menu_toggle_live_on')) {
    
    function wpc_menu_toggle_live_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('menu_toggle_live') === 1 && apply_filters('wpc_menu_toggle_live', true);
    }
}
if (!function_exists('wpc_release_on_lcp_entry_on')) {
    
    function wpc_release_on_lcp_entry_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('release_on_lcp_entry') === 1 && apply_filters('wpc_release_on_lcp_entry', true);
    }
}
if (!function_exists('wpc_img_hold_first_screen_on')) {
    
    function wpc_img_hold_first_screen_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('img_hold_first_screen') === 1 && wpc_policy_cohort('img_after_hero') === 1 && apply_filters('wpc_img_hold_first_screen', true);
    }
}

if (!function_exists('wpc_bg_after_hero_on')) {
    
    function wpc_bg_after_hero_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('bg_after_hero') === 1 && wpc_policy_cohort('img_after_hero') === 1 && apply_filters('wpc_bg_after_hero', true);
    }
}
if (!function_exists('wpc_img_hold_text_lcp_on')) {
    
    function wpc_img_hold_text_lcp_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('img_hold_text_lcp') === 1 && wpc_policy_cohort('img_after_hero') === 1 && apply_filters('wpc_img_hold_text_lcp', true);
    }
}
if (!function_exists('wpc_img_hold_crit_box_on')) {
    
    function wpc_img_hold_crit_box_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('img_hold_crit_box') === 1 && wpc_policy_cohort('img_after_hero') === 1 && apply_filters('wpc_img_hold_crit_box', true);
    }
}
if (!function_exists('wpc_img_hold_receipt_on')) {
    
    function wpc_img_hold_receipt_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('img_hold_receipt') === 1 && wpc_policy_cohort('img_after_hero') === 1 && apply_filters('wpc_img_hold_receipt', true);
    }
}
if (!function_exists('wpc_fp_sync_on')) {
    
    function wpc_fp_sync_on()
    {
        return !function_exists('wpc_policy_cohort') || (wpc_policy_cohort('off_fp_sync') !== 1 && apply_filters('wpc_fp_sync', true));
    }
}
if (!function_exists('wpc_faces_after_lcp_on')) {
    
    function wpc_faces_after_lcp_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('faces_after_lcp') === 1 && apply_filters('wpc_faces_after_lcp', true);
    }
}
if (!function_exists('wpc_lazy_lane_after_lcp_on')) {
    
    function wpc_lazy_lane_after_lcp_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('lazy_lane_after_lcp') === 1 && apply_filters('wpc_lazy_lane_after_lcp', true) !== false;
    }
}
if (!function_exists('wpc_faces_after_lcp_all_on')) {
    
    function wpc_faces_after_lcp_all_on()
    {
        return wpc_faces_after_lcp_on() && wpc_policy_cohort('off_faces_after_lcp_all') !== 1;
    }
}
if (!function_exists('wpc_img_hold_teasers_on')) {
    
    function wpc_img_hold_teasers_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_img_hold_teasers') !== 1;
    }
}
if (!function_exists('wpc_hero_painted_on')) {
    
    function wpc_hero_painted_on()
    {
        return wpc_release_on_lcp_entry_on() || wpc_img_hold_first_screen_on() || wpc_faces_after_lcp_on()
            || (function_exists('wpc_policy_cohort') && wpc_policy_cohort('adaptive_after_hero') === 1
                && class_exists('wps_ic_enqueues') && wps_ic_enqueues::wpc_adaptive_enqueued());
    }
}
if (!function_exists('wpc_menu_early_field')) {
    




    function wpc_menu_early_field()
    {
        if (!wpc_menu_early_on() || !class_exists('wps_ic_atf_observation')) {
            return null;
        }
        $answer = wps_ic_atf_observation::interactive(function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile() ? 'mobile' : 'desktop');
        return $answer['state'] === 'measured' ? $answer : null;
    }
}
if (!function_exists('wpc_menu_early_patterns')) {
    






    function wpc_menu_early_patterns()
    {
        if (!wpc_menu_early_on() || wpc_menu_early_field() !== null) {
            return [];
        }
        $patterns = ['hello-elementor/assets/js/hello-frontend', 'astra/assets/js/minified/frontend', 'astra/assets/js/frontend.',
            'generatepress/assets/js/menu', 'kadence/assets/js/navigation', 'ct-footer-js'];
        if (function_exists('wpc_menu_early_wide_on') && wpc_menu_early_wide_on()) {
            $patterns = array_merge($patterns, ['jquery.meanmenu', 'meanmenu.min.js', 'meanmenu.js', 'superfish.min.js', 'superfish.js', 'superfish.args', 'jquery.superfish',
                'hoverIntent.min.js', 'hoverIntent.js', 'hoverintent-js', 'jquery.hoverIntent',
                'Divi/js/scripts.min.js', 'Divi/js/custom.unified.js', 'Extra/js/scripts.min.js']);
        }
        return array_values(array_filter((array) apply_filters('wpc_menu_early_scripts', $patterns), 'is_string'));
    }
}
if (!function_exists('wpc_visitor_kind')) {
    function wpc_visitor_kind($urlKey = null)
    {
        try {
            
            
            
            
            
            
            
            if ($urlKey !== null && function_exists('wpc_gen_human_evidence') && wpc_gen_human_evidence($urlKey)) {
                return 'human';
            }
            $visitor = $urlKey === null ? null : ($GLOBALS['wpc_dispatch_after_response_visitor'][ltrim((string) $urlKey, '/')] ?? null);
            if ($visitor !== null) {
                return $visitor;
            }
            return wpc_request_is_human() ? 'human' : 'bot';
        } catch (\Throwable $e) {
            return 'bot';
        }
    }
}
if (!function_exists('wpc_counter_bump')) {
    function wpc_counter_file($name)
    {
        $root = defined('WPS_IC_CRITICAL') ? WPS_IC_CRITICAL : (defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/cache/critical/' : '');
        if ($root === '') {
            return '';
        }
        $blog = function_exists('is_multisite') && is_multisite() && function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 1;
        return rtrim($root, '/') . '/.kicklocks/' . $name . ($blog > 1 ? '-b' . $blog : '') . '.txt';
    }

    function wpc_counter_read($file, $n)
    {
        $out = array_fill(0, $n, 0);
        $text = $file === '' ? '' : @file_get_contents($file, false, null, 0, 64);
        if (is_string($text) && $text !== '') {
            foreach (array_slice(explode(' ', trim($text)), 0, $n) as $i => $v) {
                $out[$i] = max(0, (int) $v);
            }
        }
        return $out;
    }

    
    function wpc_counter_bump($file, $n, callable $step)
    {
        if ($file === '') {
            return false;
        }
        $dir = dirname($file);
        if (!@is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $fh = @fopen($file, 'cb+');
        if (!$fh) {
            return false;
        }
        $done = false;
        if (@flock($fh, LOCK_EX | LOCK_NB)) {
            $text = (string) @stream_get_contents($fh, 64);
            $cur = array_fill(0, $n, 0);
            if ($text !== '') {
                foreach (array_slice(explode(' ', trim($text)), 0, $n) as $i => $v) {
                    $cur[$i] = max(0, (int) $v);
                }
            }
            $new = $step($cur);
            @ftruncate($fh, 0);
            @rewind($fh);
            $done = @fwrite($fh, implode(' ', array_map('intval', $new))) !== false;
            @flock($fh, LOCK_UN);
        }
        @fclose($fh);
        return $done;
    }

    function wpc_views_24h_file($url_key)
    {
        return wpc_counter_file('c24_' . md5((string) $url_key));
    }

    function wpc_site_day_file($ymd)
    {
        return wpc_counter_file('site46_' . preg_replace('/[^0-9]/', '', (string) $ymd));
    }

    
    function wpc_site_day_counts($ymd)
    {
        $c = wpc_counter_read(wpc_site_day_file($ymd), 3);
        if (function_exists('get_transient')) {
            $c[0] += (int) get_transient('wpc_site_v46_' . $ymd);
            $c[1] += (int) get_transient('wpc_site_h46_' . $ymd);
            $c[2] += (int) get_transient('wpc_site_np46_' . $ymd);
        }
        return $c;
    }
}
if (!function_exists('wpc_views_24h_key')) {
    function wpc_views_24h_key($url_key)
    {
        return 'wpc_v24_' . substr(md5((string) $url_key), 0, 20);
    }
}
if (!function_exists('wpc_views_24h_bump')) {
    function wpc_views_24h_bump($url_key)
    {
        try {
            if ((string) $url_key === '' || !function_exists('get_transient')) {
                return;
            }
            if (function_exists('wpc_lever_test_active') && wpc_lever_test_active()) {
                return;
            }
            $is_human = !(function_exists('wpc_visitor_kind') && wpc_visitor_kind() !== 'human');
            if (function_exists('wpc_site_views_bump')) {
                wpc_site_views_bump($is_human);
            }
            if (!$is_human) {
                return;
            }
            if (function_exists('wpc_site_noprescr_bump')) {
                wpc_site_noprescr_bump($url_key);
            }
            $now = time();
            wpc_counter_bump(wpc_views_24h_file($url_key), 2, function ($c) use ($now) {
                return $c[0] > 0 && $now - $c[0] <= DAY_IN_SECONDS ? [$c[0], $c[1] + 1] : [$now, 1];
            });
        } catch (\Throwable $e) {
        }
    }
}
if (!function_exists('wpc_site_views_bump')) {
    function wpc_site_views_bump($human)
    {
        try {
            if (!function_exists('get_transient')) {
                return;
            }
            if (function_exists('wpc_lever_test_active') && wpc_lever_test_active()) {
                return;
            }
            wpc_counter_bump(wpc_site_day_file(gmdate('Ymd')), 3, function ($c) use ($human) {
                return [$c[0] + 1, $c[1] + ($human ? 1 : 0), $c[2]];
            });
        } catch (\Throwable $e) {
        }
    }

    function wpc_site_noprescr_bump($url_key)
    {
        try {
            if (!function_exists('wpc_crit_dir') || !function_exists('get_transient')) {
                return;
            }
            $dir = wpc_crit_dir($url_key);
            if ($dir === '' || @is_readable($dir . 'lcp.json')) {
                return;
            }
            wpc_counter_bump(wpc_site_day_file(gmdate('Ymd')), 3, function ($c) {
                return [$c[0], $c[1], $c[2] + 1];
            });
        } catch (\Throwable $e) {
        }
    }

    function wpc_site_noprescr_counts()
    {
        $t = wpc_site_day_counts(gmdate('Ymd'));
        $y = wpc_site_day_counts(gmdate('Ymd', time() - DAY_IN_SECONDS));
        return [
            'views_seen'    => $t[1] + $y[1],
            'noprescr_seen' => $t[2] + $y[2],
        ];
    }

    function wpc_site_counts()
    {
        $t = wpc_site_day_counts(gmdate('Ymd'));
        $y = wpc_site_day_counts(gmdate('Ymd', time() - DAY_IN_SECONDS));
        return [
            'site_views_24h'  => $t[0] + $y[0],
            'site_humans_24h' => $t[1] + $y[1],
        ];
    }

    function wpc_site_counts_due_today()
    {
        $d = gmdate('Ymd');
        if ((string) get_option('wpc_site_counts_sent46', '') === $d) {
            return false;
        }
        update_option('wpc_site_counts_sent46', $d, false);
        return true;
    }

    function wpc_rum_sample_store($data)
    {
        if (!is_array($data) || !isset($data['rum_sample']) || !function_exists('update_option')) {
            return false;
        }
        $n = (int) $data['rum_sample'];
        if ($n < 1 || $n > 100000) {
            return false;
        }
        if ((int) get_option(WPC_RUM_SAMPLE_RATE_OPTION, 0) !== $n) {
            update_option(WPC_RUM_SAMPLE_RATE_OPTION, $n, false);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('rum-sample-landed', '', '', ['n' => $n]);
            }
        }
        return true;
    }

    function wpc_stored_rum_sample_rate()
    {
        $n = function_exists('get_option') ? (int) get_option(WPC_RUM_SAMPLE_RATE_OPTION, 0) : 0;
        return $n >= 1 ? $n : 50;
    }
}
if (!function_exists('wpc_rum_runtime_on')) {
    function wpc_rum_runtime_on()
    {
        return !function_exists('wpc_policy_cohort') || wpc_policy_cohort('off_rum_runtime') !== 1;
    }

    function wpc_armed_note(string $name)
    {
        if (!wpc_rum_runtime_on() || count($GLOBALS['wpc_armed'] ?? []) >= 64) {
            return;
        }
        $name = substr($name, 0, 64);
        if (preg_match('/\A[a-zA-Z0-9_-]+\z/', $name)) {
            $GLOBALS['wpc_armed'][$name] = $name;
        }
    }
}
if (!function_exists('wpc_views_24h')) {
    function wpc_views_24h($url_key)
    {
        try {
            if ((string) $url_key === '' || !function_exists('get_transient')) {
                return 0;
            }
            $n = (int) get_transient(wpc_views_24h_key($url_key));
            $c = wpc_counter_read(wpc_views_24h_file($url_key), 2);
            if ($c[0] > 0 && time() - $c[0] <= DAY_IN_SECONDS) {
                $n += $c[1];
            }
            if (function_exists('wpc_views_on_cache_hit_on') && wpc_views_on_cache_hit_on() && function_exists('wpc_hit_view_count')) {
                $n += wpc_hit_view_count((string) $url_key);
            }
            return $n;
        } catch (\Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('wpc_report_holds_raw')) {
    function wpc_report_holds_raw()
    {
        $rows = get_option('wpc_report_holds', []);
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('wpc_report_effect_hold_key')) {
    function wpc_report_effect_hold_key($kind, $key = '')
    {
        $key = (string) $key;
        return (string) $kind . ($key !== '' ? ':' . substr($key, 0, 160) : '');
    }
}

if (!function_exists('wpc_report_effect_held')) {
    
    function wpc_report_effect_held($kind, $key = '')
    {
        $holds = wpc_report_holds_raw();
        $row = $holds[wpc_report_effect_hold_key($kind, $key)] ?? null;
        return is_array($row) && (int) ($row['t'] ?? 0) > 0;
    }
}

if (!function_exists('wpc_report_effect_hold')) {
    
    function wpc_report_effect_hold($kind, $key = '')
    {
        $holds = wpc_report_holds_raw();
        $hold = wpc_report_effect_hold_key($kind, $key);
        unset($holds[$hold]);
        $holds[$hold] = ['t' => time(), 'u' => function_exists('get_current_user_id') ? (int) get_current_user_id() : 0];
        $kindOf = function ($name) { return (string) strtok((string) $name, ':'); };
        $count = function (array $rows) use ($kind, $kindOf) {
            return count(array_filter(array_keys($rows), function ($name) use ($kind, $kindOf) { return $kindOf($name) === (string) $kind; }));
        };
        foreach (array_keys($holds) as $name) {
            if ($count($holds) <= 8) {
                break;
            }
            if ($name !== $hold && $kindOf($name) === (string) $kind) {
                unset($holds[$name]);
            }
        }
        while (count($holds) > 20) {
            reset($holds);
            $first = key($holds);
            if ($first === $hold) {
                break;
            }
            unset($holds[$first]);
        }
        update_option('wpc_report_holds', $holds, false);
    }
}

if (!function_exists('wpc_report_effect_release')) {
    
    function wpc_report_effect_release($kind, $key = '')
    {
        $holds = wpc_report_holds_raw();
        $hold = wpc_report_effect_hold_key($kind, $key);
        if (!isset($holds[$hold])) {
            return false;
        }
        unset($holds[$hold]);
        if ($holds) {
            update_option('wpc_report_holds', $holds, false);
        } else {
            delete_option('wpc_report_holds');
        }
        return true;
    }
}

if (!function_exists('wpc_delay_manifest_off_clear')) {
    
    function wpc_delay_manifest_off_clear()
    {
        if (wpc_report_effect_held('manifest')) {
            return false;
        }
        delete_option('wpc_delay_v3_manifest_off');
        return true;
    }
}

if (!function_exists('wpc_report_effects_release_kind')) {
    
    function wpc_report_effects_release_kind($kind)
    {
        $holds = wpc_report_holds_raw();
        foreach (array_keys($holds) as $name) {
            if ((string) strtok((string) $name, ':') === (string) $kind) {
                unset($holds[$name]);
            }
        }
        if ($holds) {
            update_option('wpc_report_holds', $holds, false);
        } else {
            delete_option('wpc_report_holds');
        }
    }
}

if (!function_exists('wpc_doctrine_reconcile')) {
    function wpc_ucss_invalidate()
    {
        if (!defined('WPS_IC_CRITICAL')) { return 0; }
        $deleted_count = 0;
        $crit_root = rtrim(WPS_IC_CRITICAL, '/');
        foreach ((array) @glob($crit_root . '/used-css/*') as $file) {
            if (is_file($file) && @unlink($file)) { $deleted_count++; }
        }
        foreach ((array) @glob($crit_root . '/*/used_css*_url.txt') as $file) {
            if (!@is_link(dirname($file)) && @unlink($file)) { $deleted_count++; }
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('ucss-invalidate', (string) $deleted_count, '', []);
        }
        return $deleted_count;
    }

    function wpc_doctrine_reconcile($force = false)
    {
        $done_steps = [];
        if (!apply_filters('wpc_doctrine_reconcile', true)) {
            return $done_steps;
        }
        if (function_exists('wpc_delay_v3_autoheal')) {
            wpc_delay_v3_autoheal();
            $done_steps[] = 'v3-pair';
        }
        
        
        
        
        
        
        
        if (function_exists('wpc_heal_pillar_riders')) {
            $healed_riders = wpc_heal_pillar_riders();
            if ($healed_riders > 0) {
                $done_steps[] = 'pillar-riders:' . $healed_riders;
            }
        }
        if (function_exists('wpc_delay_excludes_migrate')) {
            wpc_delay_excludes_migrate();
            $done_steps[] = 'delay-excl-fold';
        }
        if (function_exists('wpc_lazy_excludes_migrate')) {
            wpc_lazy_excludes_migrate();
            $done_steps[] = 'lazy-excl-fold';
        }
        if (function_exists('wpc_embed_facade_migrate') && wpc_embed_facade_migrate()) {
            $done_steps[] = 'embed-facade-to-iframe-lazy';
        }
        if (function_exists('wpc_reset_parked_attempts')) {
            $parked_reset = (int) wpc_reset_parked_attempts();
            if ($parked_reset > 0) {
                $done_steps[] = 'park-reset:' . $parked_reset;
            }
        }
        if (function_exists('wpc_delay_aggr_rearm')) {
            wpc_delay_aggr_rearm();
            $done_steps[] = 'aggr-rearm';
        }
        
        
        if (function_exists('wpc_ucss_divi5_guard') && wpc_ucss_divi5_guard()) {
            $settings = get_option(WPS_IC_SETTINGS);
            if (is_array($settings) && !empty($settings['used-css']) && $settings['used-css'] == '1') {
                if (function_exists('wpc_r2_rollback')) {
                    wpc_r2_rollback('divi5-store-guard');
                } else {
                    $settings['used-css'] = '0';
                    update_option(WPS_IC_SETTINGS, $settings);
                    if (class_exists('wps_ic_cache_integrations')
                        && method_exists('wps_ic_cache_integrations', 'purgeAll')) {
                        wps_ic_cache_integrations::purgeAll(false, true, false, false, true);
                    }
                }
                $done_steps[] = 'divi5-ucss-guard';
            }
        }
        if ($force) {
            wpc_report_effects_release_kind('aggr');
            wpc_report_effects_release_kind('manifest');
            delete_option('wpc_delay_aggr_off');
            delete_option('wpc_delay_v3_bootfails');
            update_option('wpc_delay_aggr_fails', 0, false);
            delete_option('wpc_delay_v3_manifest_off');
            
            
            
            
            delete_option('wpc_css_passthrough');
            delete_option('wpc_loader_probe159');
            delete_transient('wpc_loader_probe_lock159');
            $done_steps[] = 'kill-switches-cleared';
            if (function_exists('wpc_ucss_invalidate')) {
                $done_steps[] = 'ucss-invalidated:' . wpc_ucss_invalidate();
            }
            
            
            
            
            
            if (function_exists('wpc_crit_invalidate') && function_exists('wpc_repull_kick_now')) {
                $stale_marked = (int) wpc_crit_invalidate('all', 'doctrine-reconcile', 'stale');
                wpc_repull_kick_now('', false, 'refresh');
                $done_steps[] = 'crit-stale-marked:' . $stale_marked;
                
                
                
                
                
                
                
                if (function_exists('do_action') && function_exists('home_url') && class_exists('wps_ic_url_key')) {
                    $home_key = ltrim((string) (new wps_ic_url_key())->setup(home_url('/')), '/');
                    if ($home_key !== '') {
                        do_action('wpc_crit_redispatch', $home_key, 0);
                        $done_steps[] = 'home-gen-inline';
                    }
                }
            }
            if (class_exists('wps_ic_cache_integrations')
                && method_exists('wps_ic_cache_integrations', 'purgeAll')) {
                wps_ic_cache_integrations::purgeAll(false, true, false, true, true);
                $done_steps[] = 'purge-forced';
            }
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('doctrine-reconcile', $force ? 'force' : 'auto', '', ['did' => implode(',', $done_steps)]);
        }
        return $done_steps;
    }
    
    
    
    
    function wpc_disable_emoji()
    {
        if (is_admin() || !apply_filters('wpc_disable_emoji', true)
            || (function_exists('wpc_request_excluded_from_plugin') && wpc_request_excluded_from_plugin() !== false)) {
            return;
        }
        $settings = function_exists('get_option') && defined('WPS_IC_SETTINGS') ? get_option(WPS_IC_SETTINGS) : [];
        $settings = function_exists('wpc_levered_settings') ? wpc_levered_settings($settings) : $settings;
        $delay_on = class_exists('wps_ic_js_delay_v3') && method_exists('wps_ic_js_delay_v3', 'wpc_delay_master_on')
            ? (bool) wps_ic_js_delay_v3::wpc_delay_master_on(is_array($settings) ? $settings : [])
            : (is_array($settings) && !empty($settings['delay-js']) && $settings['delay-js'] == '1');
        if (!$delay_on) {
            return;
        }
        remove_action('wp_head', 'print_emoji_detection_script', 7);
        remove_action('wp_print_styles', 'print_emoji_styles');
        add_filter('emoji_svg_url', '__return_false');
        add_filter('wp_resource_hints', 'wpc_drop_emoji_resource_hints', 10, 2);
    }
    function wpc_drop_emoji_resource_hints($urls, $relation)
    {
        if ($relation === 'dns-prefetch' && is_array($urls)) {
            foreach ($urls as $index => $url) {
                if (is_string($url) && strpos($url, 's.w.org') !== false) {
                    unset($urls[$index]);
                }
            }
        }
        return $urls;
    }
    if (function_exists('add_action')) {
        add_action('init', 'wpc_disable_emoji', 5);
    }
    function wpc_refresh_auto_mode_handler()
    {
        if (!current_user_can('manage_options') && !current_user_can('manage_wpc_settings')) {
            wp_send_json_error('forbidden', 403);
        }
        if (!check_ajax_referer('wps_ic_nonce_action', 'nonce', false)) {
            wp_send_json_error('bad_nonce', 403);
        }
        wp_send_json_success(['did' => wpc_doctrine_reconcile(true)]);
    }
    if (function_exists('add_action')) {
        add_action('wp_ajax_wpc_refresh_auto_mode', 'wpc_refresh_auto_mode_handler');
    }
}

if (!function_exists('wpc_logged_in_debug_receipt')) {
    
    
    
    
    
    function wpc_logged_in_debug_receipt()
    {
        if (empty($_GET['wpc_li_debug'])
            || !function_exists('is_user_logged_in') || !is_user_logged_in()
            || !function_exists('current_user_can')
            || (!current_user_can('manage_options') && !current_user_can('manage_wpc_settings'))) {
            return;
        }
        $s = function_exists('get_option') && defined('WPS_IC_SETTINGS') ? get_option(WPS_IC_SETTINGS) : [];
        $s = is_array($s) ? $s : [];
        $s = function_exists('wpc_levered_settings') ? wpc_levered_settings($s) : $s;
        $gate = isset($GLOBALS['wpc_logged_in_gate_state']) ? (string) $GLOBALS['wpc_logged_in_gate_state'] : 'none';
        $bits = [
            'ver='   . (defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '?'),
            'gate='  . $gate,
            'bypass_filter=' . (function_exists('apply_filters') && (bool) apply_filters('wpc_logged_in_bypass', true) ? '1' : '0'),
            'cache_serve=' . (isset($GLOBALS['wpc_cc_skip']) ? (string) $GLOBALS['wpc_cc_skip'] : 'n/a'),
            'live-cdn='      . (isset($s['live-cdn']) ? (string) $s['live-cdn'] : 'unset'),
            'used-css='      . (isset($s['used-css']) ? (string) $s['used-css'] : 'unset'),
            'crit='          . (isset($s['critical']['css']) ? (string) $s['critical']['css'] : 'unset'),
            'delay-v3='      . (isset($s['delay-js-v3']) ? (string) $s['delay-js-v3'] : 'unset'),
            'cache.advanced=' . (isset($s['cache']['advanced']) ? (string) $s['cache']['advanced'] : 'unset'),
            'replace-fonts=' . (isset($s['replace-fonts']) ? (string) $s['replace-fonts'] : 'unset'),
            'lane='          . (string) get_option('wpc_delivery_lane', 'cdn'),
            'css-passthrough=' . (string) get_option('wpc_css_passthrough', '0'),
        ];
        if (function_exists('admin_url') && function_exists('wp_create_nonce')) {
            $passthrough_next = get_option('wpc_css_passthrough', '0') === '1' ? '0' : '1';
            $bits[] = 'toggle-passthrough: ' . admin_url('admin-post.php?action=wpc_css_passthrough_toggle&on=' . $passthrough_next
                . '&_wpnonce=' . wp_create_nonce('wpc_css_passthrough_toggle'));
        }
        echo "\n<!-- wpc-li-debug " . esc_html(implode(' | ', $bits)) . " -->\n";
        
        
        
        if ((string) $_GET['wpc_li_debug'] !== '2' && (string) $_GET['wpc_li_debug'] !== '3') {
            return;
        }
        $safe = function ($v) { return str_replace('--', '- -', esc_html((string) $v)); };
        $state_bits = [];
        foreach (['wpc_update_window_until', 'wpc_delay_aggr_off', 'wpc_delay_aggr_fails',
            'wpc_artifact_refresh_v', 'wpc_delay_v3_auto', 'delay_js_v3', 'delay_js_v2'] as $optionName) {
            $state_bits[] = $optionName . '=' . var_export(get_option($optionName, 'unset'), true);
        }
        if (function_exists('get_transient')) {
            $state_bits[] = 'mc_down=' . var_export(get_transient('wpc_mc_down'), true);
        }
        if (function_exists('wpc_v2_zone_cdn_suppressed')) {
            $state_bits[] = 'zone_suppressed=' . (wpc_v2_zone_cdn_suppressed() ? '1' : '0');
        }
        if (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_natural_assets_reason')) {
            $state_bits[] = 'nat=' . wps_rewriteLogic::wpc_natural_assets_reason();
        }
        $url_key = '';
        if (class_exists('wps_ic_url_key')) {
            $request_url = function_exists('home_url') ? home_url(strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?')) : '';
            $url_key = ltrim((string) (new wps_ic_url_key())->setup($request_url), '/');
        }
        $state_bits[] = 'urlKey=' . $url_key;
        if ($url_key !== '' && defined('WPS_IC_CRITICAL')) {
            $critDir = rtrim(WPS_IC_CRITICAL, '/') . '/' . $url_key . '/';
            $crit_listing = [];
            foreach (array_slice((array) @glob($critDir . '*'), 0, 20) as $critFile) {
                $crit_listing[] = basename($critFile) . ':' . (int) @filesize($critFile);
            }
            $state_bits[] = 'critDir=' . (is_dir($critDir) ? (empty($crit_listing) ? 'EMPTY' : implode(',', $crit_listing)) : 'MISSING');
        }
        $journal_tail = '';
        if (defined('WPS_IC_CACHE')) {
            $journal_tail = function_exists('wpc_cflog_tail') ? trim(wpc_cflog_tail(8192)) : '';
            if ($journal_tail !== '') {
                $journal_tail = implode("\n", array_slice(explode("\n", $journal_tail), -30));
            }
        }
        echo "<!-- wpc-li-debug2\n" . $safe(implode(' | ', $state_bits)) . "\nJOURNAL TAIL:\n" . $safe($journal_tail) . "\n-->\n";
        
        
        
        
        
        
        if ((string) $_GET['wpc_li_debug'] !== '3' || !function_exists('wp_remote_get') || !function_exists('home_url')) {
            return;
        }
        $probe_page = function ($url) use ($safe) {
            $r = wp_remote_get($url, ['timeout' => 10, 'sslverify' => false,
                'headers' => ['user-agent' => 'Mozilla/5.0 (wpc-li-debug3)']]);
            if (is_wp_error($r)) { return 'FETCH-ERR: ' . $r->get_error_message(); }
            $h = (string) wp_remote_retrieve_body($r);
            $o = [];
            $o[] = 'http=' . wp_remote_retrieve_response_code($r) . ' bytes=' . strlen($h)
                 . ' st=' . implode(';', (array) wp_remote_retrieve_header($r, 'server-timing'))
                 . ' cc=' . (string) wp_remote_retrieve_header($r, 'x-wpc-cc');
            $lm = class_exists('wps_ic_js_delay_v3') ? wps_ic_js_delay_v3::wpc_loader_in_html($h) : null;
            $o[] = 'loader=' . ($lm !== null ? $lm['ver'] . ($lm['hash'] !== '' ? '.' . $lm['hash'] : '') : 'ABSENT');
            $o[] = 'crit=' . (strpos($h, 'wpc-critical-css') !== false ? 'yes' : 'NO')
                 . ' max-crit=' . (strpos($h, 'wpc-max-crit-served:') !== false ? 'served' : '-');
            $o[] = 'carriers: late-faces=' . (int) (strpos($h, 'wpc-late-faces') !== false)
                 . ' crit-faces=' . (int) (strpos($h, 'wpc-crit-faces') !== false)
                 . ' faces76=' . (int) (strpos($h, 'wpc-live-faces76') !== false)
                 . ' missing75=' . (int) (strpos($h, 'wpc-missing-faces75') !== false);
            $parked = [];
            if (preg_match_all('/<link\b[^>]*rel=["\x27]wpc-[a-z-]*stylesheet["\x27][^>]*href=["\x27]([^"\x27]+)["\x27]/i', $h, $pm)) {
                foreach (array_slice((array) $pm[1], 0, 10) as $pu) {
                    $bn = basename((string) parse_url(html_entity_decode($pu), PHP_URL_PATH));
                    $flag = '';
                    if (strpos($pu, '/et-cache/') !== false) { $flag .= '[ET-CACHE!]'; }
                    if (substr_count($bn, '.vars2.css') > 0) { $flag .= '[VARS2-CHAIN x' . substr_count($bn, '.vars2.css') . '!]'; }
                    $parked[] = $bn . $flag;
                }
            }
            $o[] = 'parked(' . count($parked) . '): ' . implode(', ', $parked);
            $dec = [];
            if (preg_match_all('/@font-face\s*\{[^}]*?font-family\s*:\s*["\x27]?([^;"\x27}]+)/is', $h, $dm)) {
                foreach ((array) $dm[1] as $d) { $dec[strtolower(trim($d))] = 1; }
            }
            $fb = [];
            foreach (array_keys($dec) as $d) {
                if (substr($d, -9) === ' fallback') { $fb[] = substr($d, 0, -9); unset($dec[$d]); }
            }
            $used = [];
            if (preg_match_all('/--[a-z0-9_-]*font[a-z0-9_-]*\s*:\s*["\x27]([^;"\x27}]{3,40})["\x27]/i', $h, $um)) {
                foreach ((array) $um[1] as $u) { $used[strtolower(trim($u))] = 1; }
            }
            $miss = array_keys(array_diff_key($used, $dec));
            $nofb = array_diff(array_keys($dec), $fb, ['fontawesome', 'font awesome 5 free', 'etmodules', 'phosphor', 'dashicons']);
            $o[] = 'faces: declared=' . implode(',', array_slice(array_keys($dec), 0, 8))
                 . ' | metric-fallback=' . implode(',', array_slice($fb, 0, 8))
                 . ' | UNDECLARED-USED=' . ($miss ? implode(',', $miss) : 'none')
                 . ' | NO-FALLBACK=' . ($nofb ? implode(',', array_slice($nofb, 0, 6)) : 'none');
            return implode("\n", array_map($safe, $o));
        };
        echo "<!-- wpc-li-debug3 PAGE PROBE\nCACHED COPY (" . $safe(home_url('/')) . "):\n" . $probe_page(home_url('/'))
           . "\nFRESH MINT (cache-busted):\n" . $probe_page(home_url('/?wpcdbg3=' . time())) . "\n-->\n";
    }
    if (function_exists('add_action')) {
        add_action('wp_footer', 'wpc_logged_in_debug_receipt', PHP_INT_MAX);









if (!function_exists('wpc_css_passthrough_toggle')) {
    function wpc_css_passthrough_toggle()
    {
        if (!function_exists('current_user_can') || !current_user_can('manage_options')
            || empty($_GET['_wpnonce']) || !wp_verify_nonce((string) $_GET['_wpnonce'], 'wpc_css_passthrough_toggle')) {
            wp_die('denied');
        }
        $passthrough_value = (isset($_GET['on']) && $_GET['on'] === '1') ? '1' : '0';
        $apply = function () use ($passthrough_value) {
            update_option('wpc_css_passthrough', $passthrough_value, false);
            if (class_exists('wps_ic_cache_integrations')) {
                wps_ic_cache_integrations::purgeAll(false, true, false, false, true);
            }
        };
        if (function_exists('wpc_purge_as_human_save')) {
            wpc_purge_as_human_save('css-passthrough', $apply);
        } else {
            $apply();
        }
        wp_die('wpc_css_passthrough=' . $passthrough_value . " \u{2014} caches purged. Reload the site.");
    }
    if (function_exists('add_action')) {
        add_action('admin_post_wpc_css_passthrough_toggle', 'wpc_css_passthrough_toggle');


    }
}







if (!function_exists('wpc_first_frame_recorder_script')) {
    function wpc_first_frame_recorder_script()
    {
        if (empty($_GET['wpc_ff_debug']) || (function_exists('is_admin') && is_admin())) {
            return;
        }
        $plugin_version = defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '?';
        echo '<script id="wpc-ff-debug">(function(){if(window.top!==window)return;var T0=performance.now(),S=[],EV=[],DONE=0;'
            . 'function probe(sel){var el=document.querySelector(sel);if(!el)return null;var cs=getComputedStyle(el);var w=0;'
            . 'try{var tw=document.createTreeWalker(el,NodeFilter.SHOW_TEXT),n;while((n=tw.nextNode())){if(n.textContent.trim().length>3){var r=document.createRange();r.selectNodeContents(n);w=Math.round(r.getBoundingClientRect().width*10)/10;break;}}}catch(e){}'
            . 'return[cs.fontSize,cs.fontFamily.split(",")[0].replace(/"/g,""),cs.fontWeight,w,el.offsetWidth];}'
            . 'var SELS=["h1","h2",".et_pb_text p, p",".et_pb_button, a.rs-btn","#top-menu a, nav a"];'
            . 'function carriers(){var W="wpc-",ids=[W+"critical-css",W+"late-faces",W+"crit-faces",W+"missing-faces75"],o={};'
            . 'for(var i=0;i<ids.length;i++){o[ids[i]]=!!document.getElementById(ids[i]);}'
            . 'o["faces76"]=!!document.querySelector("."+W+"live-faces76");o["used-css"]=!!document.querySelector("#"+W+"used-css-rest,[data-"+W+"ucss],[id^="+W+"used-css]");'
            . 'var pk=0,lv=0,ls=document.querySelectorAll("link[rel]");for(var j=0;j<ls.length;j++){var rl=ls[j].getAttribute("rel")||"";if(rl.indexOf("wpc-")===0)pk++;else if(rl==="stylesheet")lv++;}'
            . 'o.parked=pk;o.live=lv;return o;}'
            . 'var iv=setInterval(function(){var t=Math.round(performance.now());var row={t:t,p:SELS.map(probe)};'
            . 'var prev=S[S.length-1];if(!prev||JSON.stringify(prev.p)!==JSON.stringify(row.p))S.push(row);'
            . 'if(t-T0>10000){clearInterval(iv);DONE=1;render();}},50);'
            . 'try{new PerformanceObserver(function(l){l.getEntries().forEach(function(e){if(!e.hadRecentInput&&e.value>0.001){var src=[];try{(e.sources||[]).forEach(function(sc){var n=sc.node;if(!n)return;var d=(n.tagName||"?")+(n.id?"#"+n.id:"")+(n.className&&n.className.baseVal===undefined?"."+String(n.className).trim().split(/\\s+/).slice(0,2).join("."):"");var pr=sc.previousRect,cr=sc.currentRect;src.push(d+"["+pr.top+","+pr.height+"->"+cr.top+","+cr.height+"]");});}catch(x){}EV.push({t:Math.round(e.startTime),ls:Math.round(e.value*1000)/1000,src:src.slice(0,4)});}});}).observe({type:"layout-shift",buffered:true});}catch(e){}'
            . 'try{document.fonts.addEventListener("loadingdone",function(e){EV.push({t:Math.round(performance.now()),fonts:e.fontfaces.map(function(f){return f.family+"/"+f.weight+"/"+f.status;}).slice(0,8)});});}catch(e){}'
            . 'function render(){var rep={ver:"' . esc_js($plugin_version) . '",url:location.pathname+location.search,ua:navigator.userAgent.slice(0,60),carriers:carriers(),frames:S,events:EV};'
            . 'var d=document.createElement("div");d.style.cssText="position:fixed;bottom:8px;right:8px;z-index:2147483647;background:#111;color:#0f0;font:11px monospace;padding:10px;max-width:420px;max-height:45vh;overflow:auto;border:1px solid #0f0;border-radius:6px";'
            . 'var btn=document.createElement("button");btn.textContent="COPY WPC FIRST-FRAME REPORT";btn.style.cssText="display:block;margin-bottom:6px;padding:6px;cursor:pointer";'
            . 'var pre=document.createElement("pre");pre.style.whiteSpace="pre-wrap";pre.textContent=JSON.stringify(rep);'
            . 'btn.onclick=function(){try{navigator.clipboard.writeText(pre.textContent);btn.textContent="COPIED ' . "\u{2014}" . ' send to support";}catch(e){}};'
            . 'd.appendChild(btn);d.appendChild(pre);document.body.appendChild(d);window.__wpcFF=rep;}'
            . '})();</script>' . "\n";
    }
    if (function_exists('add_action')) {
        add_action('wp_head', 'wpc_first_frame_recorder_script', -2147483647);
    }
}

        add_action('admin_footer', 'wpc_logged_in_debug_receipt', PHP_INT_MAX);
    }
}


if (!function_exists('wpc_purge_human_save')) {
    





    function wpc_purge_human_save_actions()
    {
        return [
            'ajax' => [
                
                'wps_ic_ajax_v2_checkbox_batch', 'wps_ic_ajax_v2_checkbox', 'wps_ic_ajax_checkbox',
                'wps_ic_purge_after_save', 'wps_ic_settings_change', 'wpc_delivery_save',
                'wpc_legacy_lever', 'wpc_natural_force',
                
                'wps_ic_save_excludes_settings', 'wps_ic_save_per_page_settings',
                'wps_ic_save_page_excludes_popup', 'wps_ic_save_optimization_status',
                
                'wps_ic_save_mode', 'wpc_ic_set_mode', 'wpc_auto_mode_set', 'wpc_auto_mode_revert',
                'wpc_link_safe_mode', 'wps_ic_import_settings', 'wps_ic_set_default_settings',
                
                'wps_ic_save_cache_cookies_settings', 'wps_ic_save_cache_query_params_settings',
                'wps_ic_save_purge_hooks_settings',
                
                'wps_ic_save_cf_cdn', 'wpc_ic_setupCF', 'wpc_ic_refreshCFConnection',
                'wpc_ic_checkCFDisconnect', 'wps_ic_cname_add', 'wps_ic_remove_cname',
                'wpc_policy_tighten',
            ],
            'relay' => [
                'saveSettings', 'purgeAfterSave', 'change_setting', 'save_excludes', 'saveExcludes', 'save_mode',
                'importSettings', 'saveCacheCookies', 'saveCacheQueryParams', 'saveCFOption',
                'reEnableCDN', 'disableCDN', 'cnameAdd', 'cnameRemove', 'autoModeSet',
                'autoModeRevert', 'linkSafeMode',
            ],
        ];
    }

    






    function wpc_purge_as_human_save($origin, callable $work)
    {
        $previous = wpc_purge_human_save_scope();
        wpc_purge_human_save_scope((string) $origin);
        try {
            return $work();
        } finally {
            wpc_purge_human_save_scope($previous);
        }
    }

    
    function wpc_purge_human_save_scope($set = null)
    {
        static $scope = '';
        if ($set !== null) {
            $scope = (string) $set;
        }
        return $scope;
    }

    



























    function wpc_purge_human_save()
    {
        $scope = wpc_purge_human_save_scope();
        if ($scope !== '') {
            return $scope;
        }
        try {
            $actions = wpc_purge_human_save_actions();
            $relay_action = $_POST['comms_action'] ?? $_GET['comms_action'] ?? '';
            $relay_action = wpc_comms_action_named($relay_action);
            if (is_string($relay_action) && in_array($relay_action, $actions['relay'], true)) {
                $relay_key = wpc_front_key();
                return (wpc_comms_ajax_authed() === $relay_action || wpc_site_key_matches($relay_key)) ? 'relay:' . $relay_action : '';
            }
            if (!function_exists('current_user_can')
                || !(current_user_can('manage_wpc_settings') || current_user_can('manage_options'))) {
                return '';
            }
            $doing_ajax = function_exists('wp_doing_ajax') ? wp_doing_ajax() : (defined('DOING_AJAX') && DOING_AJAX);
            if ($doing_ajax) {
                $action = (isset($_REQUEST['action']) && is_string($_REQUEST['action'])) ? $_REQUEST['action'] : '';
                return in_array($action, $actions['ajax'], true) ? 'ajax:' . $action : '';
            }
            $settings_slug = (class_exists('wps_ic') && !empty(wps_ic::$slug)) ? (string) wps_ic::$slug : 'wpcompress';
            $settings_pages = [$settings_slug, 'wpcompress'];
            if (function_exists('wpc_settings_page_target')) {
                $settings_pages[] = wpc_settings_page_target()['slug'];
            }
            if (function_exists('is_admin') && is_admin()
                && (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST')
                && isset($_GET['page']) && in_array((string) $_GET['page'], $settings_pages, true)) {
                return 'settings-page';
            }
        } catch (\Throwable $e) {
        }
        return '';
    }
}








if (!function_exists('wpc_builder_file_clear_hooks')) {
    



















    function wpc_builder_file_clear_hooks()
    {
        return [
            'elementor/core/files/clear_cache' => ['callback' => 'wpc_elementor_css_cleared', 'reason' => 'elementor-css-clear', 'crit' => false],
            'fl_builder_cache_cleared'         => ['callback' => 'wpc_beaver_cache_cleared', 'reason' => 'beaver-cache-cleared', 'crit' => true],
            'uagb_delete_uag_asset_dir'        => ['callback' => 'wpc_spectra_assets_cleared', 'reason' => 'spectra-assets-cleared', 'crit' => false],
        ];
    }
}

if (!function_exists('wpc_save_is_crit_enable_only')) {
    function wpc_save_request_receipt($save = null)
    {
        static $receipt = null;
        if (func_num_args() > 0) {
            $receipt = $save;
        }
        return $receipt;
    }

    function wpc_save_settings_delta($old, $new)
    {
        try {
            $soft = false;
            if (is_array($old) && is_array($new)) {
                $before = $old;
                $after = $new;
                foreach ([['critical', 'css'], ['used-css']] as $path) {
                    $a = count($path) === 2 ? ($old[$path[0]][$path[1]] ?? null) : ($old[$path[0]] ?? null);
                    $b = count($path) === 2 ? ($new[$path[0]][$path[1]] ?? null) : ($new[$path[0]] ?? null);
                    if ($a !== $b && in_array($a, [null, 0, '0'], true) && in_array($b, [1, '1'], true)) {
                        $soft = true;
                        if (count($path) === 2) {
                            if ($a === null) {
                                unset($after[$path[0]][$path[1]]);
                                if (!isset($before[$path[0]]) && $after[$path[0]] === []) { unset($after[$path[0]]); }
                            } else {
                                $after[$path[0]][$path[1]] = $a;
                            }
                        } elseif ($a === null) {
                            unset($after[$path[0]]);
                        } else {
                            $after[$path[0]] = $a;
                        }
                    }
                }
                $sort = function ($value) use (&$sort) {
                    if (is_array($value)) {
                        ksort($value);
                        foreach ($value as $key => $item) { $value[$key] = $sort($item); }
                    }
                    return $value;
                };
                $soft = $soft && $sort($before) === $sort($after);
            }
            $save = [
                'soft' => $soft && !wpc_save_cf_changed(),
                'signature' => wpc_delivery_config_signature(),
                'cf' => md5(serialize(get_option(WPS_IC_CF))),
                'origin' => wpc_purge_human_save(),
                'expires' => time() + 300,
            ];
            update_option('wpc_crit_enable_save', $save, false);
            wpc_save_request_receipt($save);
        } catch (\Throwable $e) {
            try { delete_option('wpc_crit_enable_save'); } catch (\Throwable $ignored) {}
        }
    }

    function wpc_save_cf_changed($mark = false)
    {
        static $changed = false;
        if ($mark) { $changed = true; }
        return $changed;
    }

    function wpc_save_cf_delta()
    {
        wpc_save_cf_changed(true);
        delete_option('wpc_crit_enable_save');
    }

    function wpc_save_is_crit_enable_only()
    {
        if (!empty($GLOBALS['wpc_settings_save_keep_dependencies'])) {
            return true;
        }
        try {
            $origin = wpc_purge_human_save();
            $save = get_option('wpc_crit_enable_save');
            if ($origin === 'ajax:wps_ic_purge_after_save') {
                $keys = $_POST['changed_keys'] ?? [];
            } elseif ($origin === 'relay:purgeAfterSave') {
                $form = json_decode(stripslashes($_GET['form'] ?? '{}'), true);
                $keys = $form['changed_keys'] ?? [];
            }
            if (isset($keys) && (!is_array($keys) || !$keys || array_diff($keys, ['critical,css', 'used-css']))) {
                return false;
            }
            if (!isset($keys) && $save !== wpc_save_request_receipt()) {
                return false;
            }
            return $origin !== '' && is_array($save) && !empty($save['soft']) && isset($save['signature'], $save['origin'], $save['expires'])
                && (int) $save['expires'] > time() && (int) $save['expires'] <= time() + 300
                && array_key_exists('cf', $save) && $save['cf'] === md5(serialize(get_option(WPS_IC_CF))) && !wpc_save_cf_changed()
                && ($origin === $save['origin'] || in_array($origin, ['ajax:wps_ic_purge_after_save', 'relay:purgeAfterSave'], true))
                && $save['signature'] === wpc_delivery_config_signature();
        } catch (\Throwable $e) {
            return false;
        }
    }
    if (function_exists('add_action')) {
        foreach (['update_option_', 'add_option_', 'delete_option_'] as $event) {
            add_action($event . WPS_IC_CF, 'wpc_save_cf_delta', 19, 0);
        }
        add_action('update_option_' . (defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings'), 'wpc_save_settings_delta', 19, 2);
        add_action('add_option_' . (defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings'), 'wpc_save_settings_delta', 19, 2);
    }
}

if (!function_exists('wpc_listing_stale_on')) {
    
    function wpc_listing_stale_on()
    {
        return function_exists('wpc_policy_cohort') ? (int) wpc_policy_cohort('listing_stale') === 1
            : (function_exists('wpc_policy_cohort_stored') && wpc_policy_cohort_stored('listing_stale'));
    }
}

if (!function_exists('wpc_purge_is_soft')) {
    function wpc_purge_is_soft($explicit = null)
    {
        try {
            if ($explicit === 'hard' || $explicit === 'render-flip') {
                return false;
            }
            if (function_exists('current_action') && in_array((string) current_action(), ['switch_theme', 'deactivated_plugin'], true)
                && function_exists('wpc_cache_p1_on') && wpc_cache_p1_on()) {
                return false;
            }
            if ((wpc_settings_save_active() || wpc_purge_human_save() !== '') && !wpc_save_is_crit_enable_only()) {
                return false;
            }
            if (defined('WPC_PURGE_SERVE_STALE') && !WPC_PURGE_SERVE_STALE) {
                return false;
            }
            if (function_exists('apply_filters') && !apply_filters('wpc_purge_serve_stale', true)) {
                return false;
            }
            if (!defined('WPC_PLUGIN_VERSION') || !function_exists('get_option')
                || (string) get_option('wpc_stale43_ver', '') !== (string) WPC_PLUGIN_VERSION) {
                return false;
            }
            return defined('WPS_IC_CACHE') && @is_dir(WPS_IC_CACHE);
        } catch (\Throwable $e) {
            return false;
        }
    }

    function wpc_mark_site_stale()
    {
        if (!defined('WPS_IC_CACHE')) {
            return false;
        }
        return wpc_fs_put(rtrim(WPS_IC_CACHE, '/') . '/wpc-stale43.txt', (string) time()) !== false;
    }

    function wpc_purge_all_should_coalesce()
    {
        if (!function_exists('get_option') || !function_exists('update_option')) {
            return false;
        }
        if (defined('WPC_PURGE_COALESCE_OFF') && WPC_PURGE_COALESCE_OFF) {
            return false;
        }
        
        
        
        if (!empty($_REQUEST['wps_ic_nonce'])
            || (function_exists('wpc_purge_human_save') && wpc_purge_human_save() !== '')) {
            update_option('wpc_purge_all_at10', time(), false);
            return false;
        }
        $win = (int) apply_filters('wpc_purge_all_coalesce_window', 90);
        $last = (int) get_option('wpc_purge_all_at10', 0);
        $now = time();
        if ($win > 0 && $last > 0 && ($now - $last) < $win) {
            wpc_mark_site_stale();
            if (class_exists('wps_cacheHtml') && method_exists('wps_cacheHtml', 'wpc_stale_walk_after_response')) {
                wps_cacheHtml::wpc_stale_walk_after_response();
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('purge-local-all-coalesced', '', '', ['ago' => $now - $last, 'win' => $win]);
            }
            return true;
        }
        update_option('wpc_purge_all_at10', $now, false);
        return false;
    }

    




    function wpc_stale_hard_purge_done()
    {
        if (defined('WPS_IC_CACHE')) {
            @unlink(rtrim(WPS_IC_CACHE, '/') . '/wpc-stale43.txt');
        }
        $saving = wpc_settings_save_active();
        $preload = WP_CONTENT_DIR . '/cache/wp-preload';
        if (!wpc_cache_retire_entries($preload, [], false, true)) {
            if ($saving) {
                wpc_settings_save_purge_failed('html');
                return false;
            }
            wpc_fs_remove_tree($preload);
        }
        if ($saving) {
            if (!wpc_settings_save_keep_bundles()) {
                if (wpc_cmb_kill_on()) {
                    if (!wpc_cache_retire_entries(rtrim(WPS_IC_CRITICAL, '/') . '/combined', [], false, true)) {
                        wpc_settings_save_purge_failed('integration');
                        return false;
                    }
                } else {
                    wpc_delete_combined_bundles(true);
                }
            }
        } else {
            wpc_delete_combined_bundles(!wpc_cmb_kill_on());
        }
        
        
        
        
        
        if (function_exists('wpc_purge_foreign_caches')) {
            wpc_purge_foreign_caches(false, 'hard-purge', true);
        }
        if (defined('WPC_PLUGIN_VERSION') && function_exists('update_option')
            && (string) get_option('wpc_stale43_ver', '') !== (string) WPC_PLUGIN_VERSION) {
            update_option('wpc_stale43_ver', (string) WPC_PLUGIN_VERSION, false);
            if (function_exists('wpc_host_cache_purge_url') && function_exists('home_url')) {
                wpc_host_cache_purge_url(home_url('/'), 'plugin-version');
            }
        }
        if (function_exists('wpc_warm_url_queue') && function_exists('home_url') && empty($GLOBALS['wpc_hard_purge_warm'])) {
            $GLOBALS['wpc_hard_purge_warm'] = true;
            register_shutdown_function('wpc_hard_purge_warm_home');
        }
    }

    function wpc_hard_purge_warm_home()
    {
        try {
            if (function_exists('wpc_warm_url_queue') && function_exists('home_url')) {
                wpc_warm_url_queue(home_url('/'), 'hard-purge', time() + 5);
            }
        } catch (\Throwable $e) {
        }
    }

    function wpc_cmb_kill_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_cmb_fallback') === 1;
    }

    













    function wpc_cmb_families($bundleDir)
    {
        $families = [];
        foreach ((array) @scandir($bundleDir) as $name) {
            if (!preg_match('/^cmb-([0-9a-f]{32})[.-]/', (string) $name, $nameParts)) {
                continue;
            }
            $path = $bundleDir . '/' . $name;
            if (!@is_file($path) || @is_link($path)) {
                continue;
            }
            $family = $nameParts[1];
            if (!isset($families[$family])) {
                $families[$family] = ['m' => 0, 'f' => [], 'marked' => false];
            }
            $families[$family]['m'] = max($families[$family]['m'], (int) @filemtime($path));
            $families[$family]['f'][$path] = (int) @filesize($path);
            if (substr($name, -3) === '.fb') {
                $families[$family]['marked'] = true;
            }
        }
        return $families;
    }

    function wpc_delete_combined_bundles($unmarkedOnly = false)
    {
        if (!defined('WPS_IC_CRITICAL') || !class_exists('wps_ic_cache_integrations') || wpc_settings_save_keep_bundles()) {
            return 0;
        }
        $bundleDir = rtrim(WPS_IC_CRITICAL, '/') . '/combined';
        if (!@is_dir($bundleDir)) {
            return 0;
        }
        $bundleCount = 0;
        if ($unmarkedOnly) {
            foreach (wpc_cmb_families($bundleDir) as $family) {
                if ($family['marked']) {
                    continue;
                }
                foreach ($family['f'] as $path => $size) {
                    if (@unlink($path) && substr($path, -4) === '.css') {
                        $bundleCount++;
                    }
                }
            }
        } else {
            $bundleFiles = @glob($bundleDir . '/cmb-*.css');
            $bundleCount = is_array($bundleFiles) ? count($bundleFiles) : 0;
            wps_ic_cache_integrations::removeDirectory($bundleDir);
        }
        if (($bundleCount > 0 || !$unmarkedOnly) && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('combined-bundles-deleted', '', '', ['n' => $bundleCount]);
        }
        return $bundleCount;
    }

    function wpc_age_out_combined_bundles($dryRun = false)
    {
        if (!defined('WPS_IC_CRITICAL') || wpc_cmb_kill_on()) {
            return 0;
        }
        $bundleDir = rtrim(WPS_IC_CRITICAL, '/') . '/combined';
        if (!@is_dir($bundleDir)) {
            return 0;
        }
        $now = time();
        $oldest = $now - max(1, (int) apply_filters('wpc_combined_bundle_keep_days', 30)) * 86400;
        $maxBytes = (int) apply_filters('wpc_combined_bundle_max_bytes', 268435456);
        $families = wpc_cmb_families($bundleDir);
        $totalBytes = 0;
        foreach ($families as $family) {
            $totalBytes += array_sum($family['f']);
        }
        uasort($families, function ($a, $b) {
            return $a['m'] <=> $b['m'];
        });
        $deleted = 0;
        $deletedBytes = 0;
        foreach ($families as $family) {
            if (!$family['marked']) {
                continue;
            }
            $aged = $family['m'] < $oldest;
            $over = $totalBytes - $deletedBytes > $maxBytes && $family['m'] < $now - 7 * 86400;
            if (!$aged && !$over) {
                continue;
            }
            foreach ($family['f'] as $path => $size) {
                if ($dryRun || @unlink($path)) {
                    $deleted++;
                    $deletedBytes += $size;
                }
            }
        }
        return $deleted;
    }
}

if (!function_exists('wpc_delivery_config_signature')) {
    










    function wpc_delivery_config_signature($excludes = null, $renderPart = null)
    {
        $configParts = [
            function_exists('get_option') ? get_option(defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings') : null,
            $excludes !== null ? $excludes : (function_exists('get_option') ? get_option('wpc-excludes') : null),
            function_exists('get_option') ? get_option('wpc_css_passthrough') : null,
        ];
        $renderPart = $renderPart ?? (function_exists('wpc_policy_render_signature') ? wpc_policy_render_signature() : '');
        if ($renderPart !== '') {
            $configParts[] = $renderPart;
        }
        return substr(md5(serialize($configParts)), 0, 12);
    }
}
if (!function_exists('wpc_delivery_config_stamped')) {
    
    function wpc_delivery_config_stamped($excludes = null)
    {
        $stored = (string) get_option('wpc_dcv');
        if ($stored === wpc_delivery_config_signature($excludes)) {
            return true;
        }
        return $stored !== '' && function_exists('wpc_policy_render_signature')
            && $stored === wpc_delivery_config_signature($excludes, wpc_policy_render_signature('', true));
    }
}
if (!function_exists('wpc_delivery_config_version_flip')) {
    function wpc_delivery_config_version_flip($force = false, $hard = false)
    {
        try {
            $hard = $force === true && $hard === true;
            $config_signature = wpc_delivery_config_signature();
            if ($force !== true && wpc_delivery_config_stamped()) {
                if ((string) get_option('wpc_dcv') !== $config_signature) {
                    update_option('wpc_dcv', $config_signature, false);
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('dcv-restamp', $config_signature, '', []);
                    }
                }
                return;
            }
            $saving = wpc_settings_save_active();
            if (!$saving && !$hard) {
                update_option('wpc_dcv', $config_signature, false);
            }
            if (class_exists('wps_ic_cache_integrations')) {
                $mode = $hard || (function_exists('wpc_policy_cohort') && wpc_policy_cohort('render_flip_hard_purge') === 1) ? 'render-flip' : null;
                if (wps_ic_cache_integrations::purgeAll(false, true, false, true, true, false, $mode) === false) {
                    return;
                }
            } elseif ($hard) {
                return;
            }
            if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'purgeEdgeHtmlUrls') && function_exists('home_url')) {
                wps_ic_cache::purgeEdgeHtmlUrls([home_url('/'), home_url()]);
            }
            if (function_exists('wpc_host_cache_purge_url') && function_exists('home_url')) {
                wpc_host_cache_purge_url(home_url('/'), 'dcv-flip');
            }
            if ((!$saving && $hard) || ($saving && empty($GLOBALS['wpc_settings_save_failed']))) {
                update_option('wpc_dcv', $config_signature, false);
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('dcv-flip', $config_signature, '', []);
            }
            
            
            if (function_exists('wpc_processed_copy_gc_schedule')) {
                wpc_processed_copy_gc_schedule(time() + 2 * 86400 + 600);
            }
        } catch (\Throwable $e) {
            if (wpc_settings_save_active()) {
                wpc_settings_save_purge_failed('integration');
            }
        }
    }
    if (function_exists('add_action')) {
        add_action('update_option_' . (defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings'), 'wpc_delivery_config_version_flip', 20, 0);
        add_action('add_option_' . (defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings'), 'wpc_delivery_config_version_flip', 20, 0);
        add_action('update_option_wpc-excludes', 'wpc_delivery_config_version_flip', 20, 0);
        add_action('add_option_wpc-excludes', 'wpc_delivery_config_version_flip', 20, 0);
        add_action('update_option_wpc_css_passthrough', 'wpc_delivery_config_version_flip', 20, 0);
        add_action('add_option_wpc_css_passthrough', 'wpc_delivery_config_version_flip', 20, 0);
        add_action('delete_option_wpc_css_passthrough', 'wpc_delivery_config_version_flip', 20, 0);
    }
}

if (!function_exists('wpc_processed_copy_tag_seen')) {
    






    function wpc_processed_copy_tag_seen($tag)
    {
        static $recorded = [];
        $tag = strtolower((string) $tag);
        if (!preg_match('/^[a-f0-9]{4}$/', $tag) || isset($recorded[$tag]) || !function_exists('get_option')) {
            return;
        }
        $recorded[$tag] = true;
        $tags = get_option('wpc_processed_copy_tags', []);
        $tags = is_array($tags) ? $tags : [];
        $now = time();
        if (isset($tags[$tag]) && $now - (int) $tags[$tag] < 6 * 3600) {
            return;
        }
        $tags[$tag] = $now;
        foreach ($tags as $knownTag => $seenAt) {
            if ($now - (int) $seenAt > 30 * 86400) {
                unset($tags[$knownTag]);
            }
        }
        update_option('wpc_processed_copy_tags', $tags, true);
    }
}

if (!function_exists('wpc_html_copy_life_bound')) {
    





    function wpc_html_copy_life_bound()
    {
        $stale = defined('WPC_STALE_SERVE_MAX') ? max(0, (int) WPC_STALE_SERVE_MAX) : 86400;
        $edge = max(0, (int) apply_filters('wpc_cf_html_edge_ttl', 86400));
        $edge = $edge > 0 ? $edge + 86400 : 0;
        $browser = max(0, (int) apply_filters('wpc_html_max_age', 300)) + max(0, (int) apply_filters('wpc_html_swr', 0));
        return max(14 * 86400, $stale, $edge, $browser);
    }
}

if (!function_exists('wpc_stored_copies_survey')) {
    















    function wpc_stored_copies_survey()
    {
        $survey = ['complete' => false, 'why' => 'unreadable', 'refs' => [], 'bodies' => [], 'siblings' => [], 'heroext' => [], 'any' => false, 'unrecorded' => 0, 'sample' => '', 'copies' => 0, 'folders' => 0];
        if (!defined('WPS_IC_CACHE')) {
            return $survey;
        }
        $root = rtrim(WPS_IC_CACHE, '/') . '/';
        $entries = @scandir($root);
        if (!is_array($entries)) {
            return $survey;
        }
        $budget = (float) apply_filters('wpc_stored_copies_survey_budget', 20.0);
        $cap = (int) apply_filters('wpc_stored_copies_survey_cap', 100000);
        $started = microtime(true);
        $mirrorHost = class_exists('wps_cacheHtml') ? wps_cacheHtml::staticMirrorHost() : '';
        $stop = function () use (&$survey, $cap, $budget, $started) {
            if ($survey['folders'] > $cap) {
                $survey['why'] = 'cap';
                return true;
            }
            if (microtime(true) - $started > $budget) {
                $survey['why'] = 'time';
                return true;
            }
            return false;
        };
        $note = function ($record, $folder) use (&$survey) {
            $survey['copies']++;
            if ($record === null || !$record['complete']) {
                $survey['unrecorded']++;
                $survey['sample'] = $survey['sample'] === '' ? substr((string) $folder, 0, 120) : $survey['sample'];
                return;
            }
            $combined = 0;
            foreach ($record['tokens'] as $token) {
                if (preg_match('/^b:(wpc-body-[0-9a-f]{12}\.js)$/', $token, $body)) {
                    $survey['bodies'][$body[1]] = true;
                    continue;
                }
                if (preg_match('/^h:([0-9a-f]{40}-\d{2,4}\.avif|\*)$/', $token, $hero)) {
                    $survey['heroext'][$hero[1]] = true;
                    continue;
                }
                if (strncmp($token, 'k:', 2) === 0) {
                    $combined++;
                    if (strncmp($token, 'k:combine/', 10) === 0) {
                        $survey['refs'][substr($token, 2)] = true;
                    }
                    if ($combined >= 100) {
                        $survey['any'] = true;
                    }
                    continue;
                }
                if (preg_match('/^c:.+\.(?:no)?faces\.css$/', $token)) {
                    $survey['siblings'][substr($token, 2)] = true;
                    continue;
                }
                if (strncmp($token, 'w:', 2) !== 0 || strlen($token) <= 2) {
                    continue;
                }
                if ($token === 'w:*') {
                    $survey['any'] = true;
                } else {
                    $survey['refs'][substr($token, 2)] = true;
                }
            }
        };
        $pageFolder = function ($dir, $folder) use (&$survey, $note) {
            $names = @scandir($dir);
            if (!is_array($names)) {
                return false;
            }
            $copies = [];
            foreach ($names as $name) {
                if (preg_match('/^((?:(?:mobile-webp|mobile|webp)_)?(?:localonly_)?)(?:index|stale)\.html(?:_gzip|_br)?$/', $name, $parts)) {
                    $copies[$parts[1]] = true;
                }
            }
            foreach (array_keys($copies) as $prefix) {
                if (wpc_copy_reason_label($dir . $prefix . 'index.html_gzip') !== 'forced-dncp'
                    && function_exists('wpc_stale_serve_plan') && wpc_stale_serve_plan($dir, (string) $prefix) === 'miss') {
                    continue;
                }
                $note(wpc_copy_links_read($dir . $prefix . 'links.txt'), $folder);
            }
            return true;
        };
        $mirrorFolder = function ($dir, $folder, $depth) use (&$mirrorFolder, &$survey, $note, $stop) {
            if (++$survey['folders'] && $stop()) {
                return false;
            }
            $names = @scandir($dir);
            if (!is_array($names)) {
                return false;
            }
            foreach (['', 'mobile_'] as $prefix) {
                if (in_array($prefix . 'index.html_gzip', $names, true) || in_array($prefix . 'index.html', $names, true)) {
                    $note(wpc_copy_links_read($dir . $prefix . 'links.txt'), $folder);
                }
            }
            foreach ($names as $name) {
                if ($name === '.' || $name === '..' || $name[0] === '.' || strpos($name, 'wpc-static-selftest-') === 0) {
                    continue;
                }
                if (@is_link($dir . $name)) {
                    $survey['any'] = true;
                    continue;
                }
                if (@is_dir($dir . $name) && $depth < 16 && !$mirrorFolder($dir . $name . '/', $folder . '/' . $name, $depth + 1)) {
                    return false;
                }
            }
            return true;
        };
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.' || $entry === 'css' || $entry === 'js' || !@is_dir($root . $entry)) {
                continue;
            }
            if (@is_link($root . $entry)) {
                $survey['any'] = true;
                continue;
            }
            if (strpos($entry, '.') !== false || ($mirrorHost !== '' && $entry === $mirrorHost)) {
                if (!$mirrorFolder($root . $entry . '/', $entry, 0)) {
                    return $survey;
                }
                continue;
            }
            $folders = [$entry];
            if (preg_match('/^[a-f0-9]{32}$/', $entry)) {
                $children = @scandir($root . $entry);
                if (!is_array($children)) {
                    return $survey;
                }
                foreach ($children as $child) {
                    if ($child !== '.' && $child !== '..' && @is_dir($root . $entry . '/' . $child)) {
                        $folders[] = $entry . '/' . $child;
                    }
                }
            }
            foreach ($folders as $folder) {
                $survey['folders']++;
                if ($stop() || !$pageFolder($root . $folder . '/', $folder)) {
                    return $survey;
                }
            }
        }
        $survey['complete'] = true;
        $survey['why'] = '';
        return $survey;
    }
}

if (!function_exists('wpc_processed_copy_gc')) {
    
















    function wpc_processed_copy_gc()
    {
        if (!defined('WPS_IC_CACHE')) {
            return;
        }
        $now = time();
        $currentWindow = 2 * 86400;
        $tags = function_exists('get_option') ? get_option('wpc_processed_copy_tags', []) : [];
        $currentTags = [];
        $nextRunAt = 0;
        foreach ((is_array($tags) ? $tags : []) as $knownTag => $seenAt) {
            if ($now - (int) $seenAt <= $currentWindow) {
                $currentTags[(string) $knownTag] = true;
                
                
                if ($now - (int) $seenAt > 6 * 3600) {
                    $dueAt = (int) $seenAt + $currentWindow + 600;
                    $nextRunAt = $nextRunAt ? min($nextRunAt, $dueAt) : $dueAt;
                }
            }
        }
        $removed = 0;
        $kept = 0;
        $current = 0;
        $capped = false;
        $root = rtrim(WPS_IC_CACHE, '/');
        $plan = [];
        $stems = [];
        foreach (['css', 'js'] as $store) {
            $storeDir = $root . '/' . $store;
            if (!is_dir($storeDir)) {
                continue;
            }
            foreach (array_merge((array) @glob($storeDir . '/*'), (array) @glob($storeDir . '/*/*')) as $file) {
                if (!is_file($file)) {
                    continue;
                }
                $floor = 14 * 86400;
                $modifiedAt = (int) @filemtime($file);
                $item = ['file' => $file, 'key' => $store . '/' . substr($file, strlen($storeDir) + 1), 'mtime' => $modifiedAt, 'kind' => 'aged'];
                $isTaggedCopy = $store === 'css' && preg_match('/^(.+)-[a-f0-9]{6}([a-f0-9]{4})\.css$/i', basename($file), $nameMatch);
                if ($isTaggedCopy) {
                    if (isset($currentTags[strtolower($nameMatch[2])])) {
                        $stems[strtolower(dirname($file) . '/' . $nameMatch[1])][] = $item;
                        continue;
                    }
                    $floor = $currentWindow;
                }
                if ($now - $modifiedAt > $floor) {
                    $plan[] = $item;
                    continue;
                }
                $kept++;
                if ($isTaggedCopy) {
                    $dueAt = $modifiedAt + $floor + 600;
                    $nextRunAt = $nextRunAt ? min($nextRunAt, $dueAt) : $dueAt;
                }
            }
        }
        if (defined('WPS_IC_COMBINE')) {
            $combineRoot = rtrim(WPS_IC_COMBINE, '/');
            $manifests = [];
            foreach ((array) @glob($combineRoot . '/*/js/wpc-dependencies-*.js') as $file) {
                $keyName = basename(dirname(dirname($file)));
                $relative = 'combine/' . $keyName . '/js/' . basename($file);
                if (!is_file($file) || is_link($file) || !preg_match('#^[A-Za-z0-9._/-]{1,200}$#', $relative)) {
                    continue;
                }
                if (!isset($manifests[$keyName])) {
                    $recorded = json_decode((string) @file_get_contents($combineRoot . '/' . $keyName . '/wpc-dependencies.json'), true);
                    $manifests[$keyName] = is_array($recorded) && isset($recorded['files']) && is_array($recorded['files']) ? array_flip(array_filter($recorded['files'], 'is_string')) : null;
                }
                $modifiedAt = (int) @filemtime($file);
                if ($manifests[$keyName] === null || isset($manifests[$keyName][basename($file)])) {
                    $kept++;
                    continue;
                }
                if ($now - $modifiedAt <= $currentWindow) {
                    $kept++;
                    $dueAt = $modifiedAt + $currentWindow + 600;
                    $nextRunAt = $nextRunAt ? min($nextRunAt, $dueAt) : $dueAt;
                    continue;
                }
                $plan[] = ['file' => $file, 'key' => $relative, 'mtime' => $modifiedAt, 'kind' => 'superseded'];
            }
        }
        foreach ($stems as $group) {
            usort($group, function ($a, $b) {
                return $b['mtime'] <=> $a['mtime'] ?: strcmp($a['file'], $b['file']);
            });
            foreach ($group as $at => $item) {
                $newer = null;
                for ($j = $at - 1; $j >= 0; $j--) {
                    if ($group[$j]['mtime'] <= $item['mtime']) {
                        continue;
                    }
                    $newerSource = wpc_processed_copy_source_name($group[$j]['file']);
                    $source = wpc_processed_copy_source_name($item['file']);
                    if ($newerSource === '' ? $source === '' : ($source === '' || $source === $newerSource)) {
                        $newer = $group[$j];
                        break;
                    }
                }
                if ($newer === null) {
                    $current++;
                    continue;
                }
                $item['kind'] = 'superseded';
                $plan[] = $item;
            }
        }
        $marks = function_exists('get_option') ? get_option('wpc_processed_copy_unref', []) : [];
        $marks = is_array($marks) ? $marks : [];
        $newMarks = [];
        $linked = 0;
        $surveyed = 'none';
        $survey = ['copies' => 0, 'unrecorded' => 0, 'sample' => '', 'why' => ''];
        $siblings = function_exists('get_option') ? get_option('wpc_split_siblings', []) : [];
        $siblings = is_array($siblings) ? $siblings : [];
        $siblingsStored = $siblings;
        $siblings = wpc_split_siblings_discover($siblings);
        $siblingsLeft = $siblings;
        $siblingsRemoved = 0;
        if ($plan !== [] || $siblings !== []) {
            $survey = wpc_stored_copies_survey();
            $surveyed = $survey['complete'] ? 'complete' : 'incomplete';
            if (!$survey['complete']) {
                foreach ($plan as $item) {
                    $item['kind'] === 'aged' ? $kept++ : $current++;
                }
                $nextRunAt = $nextRunAt ? min($nextRunAt, $now + 86400) : $now + 86400;
            } else {
                $bound = wpc_html_copy_life_bound();
                $agedGrace = max(60, (int) apply_filters('wpc_processed_copy_gc_grace', 3600));
                foreach ($plan as $item) {
                    $referenced = isset($survey['refs'][$item['key']]) || $survey['any'] || $survey['unrecorded'] > 0;
                    if ($referenced) {
                        $linked++;
                        $item['kind'] === 'aged' ? $kept++ : $current++;
                        $recheckAt = $now + ($survey['unrecorded'] > 0 ? 86400 : 7 * 86400);
                        $nextRunAt = $nextRunAt ? min($nextRunAt, $recheckAt) : $recheckAt;
                        continue;
                    }
                    $first = isset($marks[$item['key']]) ? (int) $marks[$item['key']] : 0;
                    if ($first <= 0 || $first > $now) {
                        $first = $now;
                    }
                    $grace = $item['kind'] === 'superseded' ? $bound : $agedGrace;
                    if ($now - $first < $grace) {
                        $newMarks[$item['key']] = $first;
                        $item['kind'] === 'aged' ? $kept++ : $current++;
                        $dueAt = $first + $grace + 60;
                        $nextRunAt = $nextRunAt ? min($nextRunAt, $dueAt) : $dueAt;
                        continue;
                    }
                    if ($removed >= 500) {
                        $capped = true;
                        $newMarks[$item['key']] = $first;
                        $kept++;
                        continue;
                    }
                    clearstatcache(true, $item['file']);
                    if ((int) @filemtime($item['file']) === $item['mtime'] && @unlink($item['file'])) {
                        $removed++;
                    } else {
                        $newMarks[$item['key']] = $first;
                        $kept++;
                    }
                }
                if ($siblings !== []) {
                    $siblingsRemoved = wpc_split_siblings_collect($siblings, $siblingsLeft, $survey, $marks, $newMarks, $removed, $nextRunAt, $bound, $capped);
                    $removed += $siblingsRemoved;
                }
            }
        }
        if ($siblingsLeft !== $siblingsStored && function_exists('update_option')) {
            if ($siblingsLeft === []) {
                delete_option('wpc_split_siblings');
            } else {
                update_option('wpc_split_siblings', $siblingsLeft, false);
            }
        }
        if (count($newMarks) > 2000) {
            $newMarks = array_slice($newMarks, 0, 2000, true);
        }
        if ($newMarks !== $marks && function_exists('update_option')) {
            if ($newMarks === []) {
                delete_option('wpc_processed_copy_unref');
            } else {
                update_option('wpc_processed_copy_unref', $newMarks, false);
            }
        }
        $assets = function_exists('wp_upload_dir') ? wp_upload_dir(null, false) : [];
        if (!$capped && empty($assets['error']) && !empty($assets['basedir'])) {
            $keep = max(1, (int) apply_filters('wpc_body_js_keep_days', 35)) * 86400;
            $bodyOld = [];
            foreach ((array) @glob(rtrim($assets['basedir'], '/') . '/wpc-assets/wpc-body-*.js') as $file) {
                if (!is_file($file)) {
                    continue;
                }
                $modifiedAt = (int) @filemtime($file);
                if ($now - $modifiedAt > $keep) {
                    $bodyOld[basename($file)] = $file;
                    continue;
                }
                $kept++;
                $dueAt = $modifiedAt + $keep + 600;
                $nextRunAt = $nextRunAt ? min($nextRunAt, $dueAt) : $dueAt;
            }
            if ($bodyOld !== []) {
                $named = wpc_body_js_named(array_keys($bodyOld));
                if ($named === null) {
                    $kept += count($bodyOld);
                    $dueAt = $now + 3600;
                    $nextRunAt = $nextRunAt ? min($nextRunAt, $dueAt) : $dueAt;
                } else {
                    foreach ($bodyOld as $name => $file) {
                        if (isset($named[$name])) {
                            $kept++;
                        } elseif ($removed < 500 && @unlink($file)) {
                            $removed++;
                        }
                    }
                }
            }
        }
        if ($capped) {
            $nextRunAt = $now + 3600;
        }
        if ($nextRunAt > 0) {
            wpc_processed_copy_gc_schedule($nextRunAt);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('wpcio-css-gc', '', '', ['removed' => $removed, 'split' => $siblingsRemoved, 'kept' => $kept, 'current' => $current, 'linked' => $linked, 'marked' => count($newMarks),
                'survey' => $surveyed, 'why' => (string) $survey['why'], 'copies' => (int) $survey['copies'], 'unrecorded' => (int) $survey['unrecorded'], 'sample' => (string) $survey['sample']]);
        }
    }
}

if (!function_exists('wpc_split_sibling_note')) {
    
    function wpc_split_sibling_note($token, $path)
    {
        if (!function_exists('get_option') || !function_exists('update_option') || !is_string($token) || $token === '') {
            return;
        }
        $registry = get_option('wpc_split_siblings', []);
        $registry = is_array($registry) ? $registry : [];
        if ((isset($registry[$token]) && isset($registry[$token]['p']) && $registry[$token]['p'] === $path) || count($registry) >= 5000) {
            return;
        }
        $registry[$token] = ['p' => (string) $path, 'at' => time()];
        update_option('wpc_split_siblings', $registry, false);
        if (function_exists('wpc_processed_copy_gc_schedule') && function_exists('wpc_html_copy_life_bound')) {
            wpc_processed_copy_gc_schedule(time() + wpc_html_copy_life_bound() + 600);
        }
    }
}

if (!function_exists('wpc_split_siblings_discover')) {
    




    function wpc_split_siblings_discover(array $registry)
    {
        if (!defined('ABSPATH')) {
            return $registry;
        }
        $root = rtrim(str_replace('\\', '/', (string) ABSPATH), '/') . '/wp-content/';
        if (!is_dir($root)) {
            return $registry;
        }
        $deadline = microtime(true) + max(0.5, (float) apply_filters('wpc_split_siblings_discover_budget', 5.0));
        $skip = ['cache' => true, 'et-cache' => true, 'node_modules' => true, 'upgrade' => true];
        $stack = [[$root, 0]];
        while ($stack !== []) {
            list($dir, $depth) = array_pop($stack);
            if (microtime(true) > $deadline) {
                break;
            }
            $names = @scandir($dir);
            if (!is_array($names)) {
                continue;
            }
            foreach ($names as $name) {
                if ($name === '.' || $name === '..' || @is_link($dir . $name)) {
                    continue;
                }
                if (@is_dir($dir . $name)) {
                    if ($depth < 12 && !isset($skip[$name])) {
                        $stack[] = [$dir . $name . '/', $depth + 1];
                    }
                    continue;
                }
                if (!preg_match('/^(.+-[0-9a-f]{8})\.(?:no)?faces\.css$/', $name, $parts)) {
                    continue;
                }
                $token = substr($dir, strlen($root)) . $parts[1] . '.nofaces.css';
                if (!isset($registry[$token]) && count($registry) < 5000) {
                    $registry[$token] = ['p' => $dir . $parts[1] . '.nofaces.css', 'at' => time()];
                }
            }
        }
        return $registry;
    }
}

if (!function_exists('wpc_split_siblings_collect')) {
    




    function wpc_split_siblings_collect(array $siblings, array &$left, array $survey, array $marks, array &$newMarks, $removedSoFar, &$nextRunAt, $bound, &$capped)
    {
        $now = time();
        $gone = 0;
        $root = defined('ABSPATH') ? rtrim(str_replace('\\', '/', (string) ABSPATH), '/') . '/' : '';
        foreach ($siblings as $token => $entry) {
            $path = is_array($entry) && isset($entry['p']) ? str_replace('\\', '/', (string) $entry['p']) : '';
            $token = (string) $token;
            if ($root === '' || substr($path, -12) !== '.nofaces.css' || strpos($path, $root) !== 0 || strpos($path, '..') !== false || substr($token, -12) !== '.nofaces.css') {
                unset($left[$token]);
                continue;
            }
            $files = [$path, substr($path, 0, -12) . '.faces.css'];
            if (!is_file($files[0]) && !is_file($files[1])) {
                unset($left[$token]);
                continue;
            }
            if ($survey['any'] || $survey['unrecorded'] > 0 || isset($survey['siblings'][$token]) || isset($survey['siblings'][substr($token, 0, -12) . '.faces.css'])) {
                $recheckAt = $now + ($survey['unrecorded'] > 0 ? 86400 : 7 * 86400);
                $nextRunAt = $nextRunAt ? min($nextRunAt, $recheckAt) : $recheckAt;
                continue;
            }
            $key = 'n:' . $token;
            $first = isset($marks[$key]) ? (int) $marks[$key] : 0;
            if ($first <= 0 || $first > $now) {
                $first = $now;
            }
            if ($now - $first < $bound) {
                $newMarks[$key] = $first;
                $dueAt = $first + $bound + 60;
                $nextRunAt = $nextRunAt ? min($nextRunAt, $dueAt) : $dueAt;
                continue;
            }
            if ($removedSoFar + $gone >= 500) {
                $capped = true;
                $newMarks[$key] = $first;
                continue;
            }
            $left_over = false;
            foreach ($files as $file) {
                if (is_file($file)) {
                    if (@unlink($file)) {
                        $gone++;
                    } else {
                        $left_over = true;
                    }
                }
            }
            if ($left_over) {
                $newMarks[$key] = $first;
            } else {
                unset($left[$token]);
            }
        }
        return $gone;
    }
}

if (!function_exists('wpc_body_js_named')) {
    





    function wpc_body_js_named(array $names)
    {
        $survey = wpc_stored_copies_survey();
        if (!$survey['complete'] || $survey['unrecorded'] > 0 || $survey['any']) {
            return null;
        }
        return array_intersect_key($survey['bodies'], array_fill_keys(array_map('strval', $names), true));
    }
}

if (!function_exists('wpc_processed_copy_gc_schedule')) {
    
    function wpc_processed_copy_gc_schedule($runAt)
    {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')) {
            return;
        }
        $runAt = max(time() + 60, (int) $runAt);
        $pendingAt = (int) wp_next_scheduled('wpc_processed_copy_gc');
        if ($pendingAt && $pendingAt <= $runAt) {
            return;
        }
        if ($pendingAt && function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook('wpc_processed_copy_gc');
        }
        wp_schedule_single_event($runAt, 'wpc_processed_copy_gc');
    }
    if (function_exists('add_action')) {
        add_action('wpc_processed_copy_gc', 'wpc_processed_copy_gc');
    }
}












if (!function_exists('wpc_lite_apply_pillar_riders')) {
    function wpc_lite_apply_pillar_riders($settings, $key, $value)
    {
        if (!is_array($settings)) {
            $settings = [];
        }

        $on = ($value === '1' || $value === 1 || $value === true);
        $v  = $on ? '1' : '0';

        
        if (is_array($key)) {
            if (count($key) < 2) {
                return $settings;
            }
            $settings[$key[0]][$key[1]] = $v;

            if ($key[0] === 'serve' && $key[1] === 'jpg' && class_exists('WPC_Negotiated_Delivery')) {
                $settings = WPC_Negotiated_Delivery::mirror_images_master($settings);
            }

            
            if ($key[0] === 'critical' && $key[1] === 'css') {
                $settings['used-css'] = $v;
            }

            return $settings;
        }

        $settings[$key] = $v;

        switch ($key) {
            case 'imagesPreset':
                
                
                
                $settings['retina']            = $v;
                $settings['generate_adaptive'] = $v;
                $settings['generate_webp']     = $v;
                $settings['picture_webp']      = $v;
                $settings['picture_avif']      = $v;
                $settings['wpc_nextgen']       = $on ? 'auto' : 'off';
                break;

            case 'cdnAll':
                $settings['live-cdn'] = $v;
                $settings['serve']    = ['jpg' => $v, 'gif' => $v, 'png' => $v, 'svg' => $v];
                unset($settings['serve_formats_split']);
                $settings['css']      = $v;
                $settings['js']       = $v;
                $settings['fonts']    = $v;
                if ($on) {
                    
                    
                    $settings['qualityLevel'] = 'intelligent';
                }
                break;

            case 'delay-js-v2':
                
                
                $settings['delay-js']    = $v;
                $settings['delay-js-v3'] = $v;
                break;
        }

        return $settings;
    }
}

if (!function_exists('wpc_heal_pillar_riders')) {
    function wpc_heal_pillar_riders()
    {
        if (!function_exists('get_option') || !defined('WPS_IC_SETTINGS')) {
            return 0;
        }
        $set = get_option(WPS_IC_SETTINGS);
        if (!is_array($set)) {
            return 0;
        }
        $healed = 0;
        $map = [];
        $divi5_guard = function_exists('wpc_ucss_divi5_guard') && wpc_ucss_divi5_guard();
        if ((function_exists('wpc_crit_setting_on') ? wpc_crit_setting_on($set) : (!empty($set['critical']['css']) && $set['critical']['css'] == '1')) && !$divi5_guard) {
            $map['used-css'] = '1';
        }
        if (!empty($set['imagesPreset']) && $set['imagesPreset'] == '1') {
            $map += ['retina' => '1', 'generate_adaptive' => '1', 'generate_webp' => '1',
                'picture_webp' => '1', 'picture_avif' => '1'];
            if (!isset($set['wpc_nextgen'])) {
                $map['wpc_nextgen'] = 'auto';
            }
        }
        if (!empty($set['cdnAll']) && $set['cdnAll'] == '1') {
            $map += ['live-cdn' => '1', 'css' => '1', 'js' => '1', 'fonts' => '1'];
        }
        if (!empty($set['delay-js-v2']) && $set['delay-js-v2'] == '1') {
            $map += ['delay-js' => '1', 'delay-js-v3' => '1'];
        }
        foreach ($map as $k => $v) {
            if (!isset($set[$k])) {
                $set[$k] = $v;
                $healed++;
            }
        }
        if ($healed > 0) {
            $GLOBALS['wpc_used_css_flip_automatic'] = true;
            update_option(WPS_IC_SETTINGS, $set);
            unset($GLOBALS['wpc_used_css_flip_automatic']);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('pillar-rider-heal', '', '', ['n' => $healed]);
            }
        }
        return $healed;
    }
}

if (!function_exists('wpc_embed_facade_migrate')) {
    












    function wpc_embed_facade_migrate()
    {
        if (!function_exists('get_option') || !defined('WPS_IC_SETTINGS') || get_option('wpc_embed_facade_migrated', false) !== false) {
            return false;
        }
        $settings = get_option(WPS_IC_SETTINGS);
        $wrote = false;
        if (is_array($settings) && isset($settings['embed-facade']) && (string) $settings['embed-facade'] === '1') {
            $lazyWas = isset($settings['iframe-lazy']) ? (string) $settings['iframe-lazy'] : '';
            $kept = $lazyWas !== '' && $lazyWas !== '1';
            if ($kept) {
                update_option('wpc_embed_facade_kept', 1);
            } else {
                $settings['embed-facade'] = '0';
                $settings['iframe-lazy'] = '1';
                update_option(WPS_IC_SETTINGS, $settings);
                $wrote = true;
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('embed-facade-migrated', '', '', ['iframe_lazy_was' => $lazyWas, 'kept' => $kept ? 1 : 0]);
            }
        }
        update_option('wpc_embed_facade_migrated', time(), false);
        return $wrote;
    }
}

if (!function_exists('wpc_embed_facade_notice_sync')) {
    





    function wpc_embed_facade_notice_sync()
    {
        if (!function_exists('wpc_set_state_notice') || (function_exists('wp_doing_ajax') && wp_doing_ajax()) || !get_option('wpc_embed_facade_kept', false)) {
            return;
        }
        $settings = get_option(WPS_IC_SETTINGS);
        if (is_array($settings) && isset($settings['iframe-lazy']) && (string) $settings['iframe-lazy'] === '1') {
            delete_option('wpc_embed_facade_kept');
            wpc_clear_state_notice('embed_facade_kept');
            return;
        }
        wpc_set_state_notice('embed_facade_kept', 'warning',
            __('Embed facades are now controlled by Lazy Load iFrames, which is off on this site. Turn it on to defer Maps, YouTube and other embeds.', 'wp-compress-image-optimizer'),
            function_exists('wpc_settings_page_url') ? wpc_settings_page_url() : '', __('Review Lazy Load iFrames', 'wp-compress-image-optimizer'), 'manage_options');
    }
}





if (!function_exists('wpc_lite_is_pillar')) {
    function wpc_lite_is_pillar($key)
    {
        if (is_array($key)) {
            return count($key) >= 2 && $key[0] === 'critical' && $key[1] === 'css';
        }

        return in_array($key, ['imagesPreset', 'cdnAll', 'delay-js-v2'], true);
    }
}













if (!function_exists('wpc_cf_cname_persist')) {
    




    function wpc_cf_cname_persist($cname, $source)
    {
        $cname    = trim((string) $cname);
        $previous = trim((string) get_option(WPS_IC_CF_CNAME, ''));
        $changed  = ($cname !== $previous);
        if ($cname === '') {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('cname-persisted', '', '', ['source' => (string) $source, 'cname' => '', 'changed' => 0, 'refused' => 'empty']);
            }
            return false;
        }
        update_option(WPS_IC_CF_CNAME, $cname);
        if ($changed) {
            
            update_option('wpc_cf_cname_verified', '0', false);
        }
        if (defined('WPC_CNAME_OWNER_OFF') && WPC_CNAME_OWNER_OFF) {
            return $changed;
        }
        update_option('wpc_cf_cname_written', ['t' => time(), 'cname' => $cname, 'source' => (string) $source], false);
        update_option('wpc_v2_force_provision', 1, false);
        $scheduled = function_exists('wpc_v2_schedule_config_sync');
        if ($scheduled) {
            wpc_v2_schedule_config_sync();
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('cname-persisted', '', '', ['source' => (string) $source, 'cname' => $cname,
                'changed' => $changed ? 1 : 0, 'scheduled' => $scheduled ? 1 : 0]);
        }
        return $changed;
    }
}



if (!function_exists('wpc_cf_option_keep_settings')) {
    function wpc_cf_option_keep_settings($incoming, $stored)
    {
        if (!is_array($incoming)) {
            return $incoming;
        }
        if ((!isset($incoming['settings']) || !is_array($incoming['settings']))
            && is_array($stored) && isset($stored['settings']) && is_array($stored['settings'])) {
            $incoming['settings'] = $stored['settings'];
        }
        return $incoming;
    }
}

if (!function_exists('wpc_cf_panel_settings')) {
    function wpc_cf_panel_settings($stored)
    {
        $defaults = ['assets' => '1', 'edge-cache' => 'all', 'cdn' => '1'];
        if (!is_array($stored) || !isset($stored['settings']) || !is_array($stored['settings'])) {
            return $defaults;
        }
        $settings = $stored['settings'];
        foreach ($defaults as $key => $value) {
            if (isset($settings[$key]) && is_scalar($settings[$key])) {
                $settings[$key] = (string) $settings[$key];
            } else {
                $settings[$key] = $value;
            }
        }
        return $settings;
    }
}

if (!function_exists('wpc_cf_cname_emit_host')) {
    function wpc_cf_cname_emit_host(&$inputs = null)
    {
        $cname = defined('WPS_IC_CF_CNAME') ? trim((string) wpc_delivery_read_option($inputs, WPS_IC_CF_CNAME, '')) : '';
        $cf    = defined('WPS_IC_CF') ? wpc_delivery_read_option($inputs, WPS_IC_CF) : false;
        return ($cname !== '' && is_array($cf) && !empty($cf['settings']['cdn'])) ? $cname : '';
    }
}





if (!function_exists('wpc_cf_cname_sync_owed')) {
    function wpc_cf_cname_sync_owed()
    {
        $host = wpc_cf_cname_emit_host();
        if ($host === '') {
            return false;
        }
        $synced = get_option('wpc_cf_cname_synced');
        return !is_array($synced) || (string) ($synced['cname'] ?? '') !== $host;
    }
}




if (!function_exists('wpc_cf_cname_gate_legacy')) {
    function wpc_cf_cname_gate_legacy()
    {
        return defined('WPC_CF_CNAME_GATE_LEGACY') && WPC_CF_CNAME_GATE_LEGACY;
    }
}

if (!function_exists('wpc_request_path')) {
    
    function wpc_request_path($uri)
    {
        $parts = explode('?', (string) $uri, 2);
        return substr($parts[0], 0, 300);
    }
}

if (!function_exists('wpc_removal_log_text')) {
    




    function wpc_removal_log_text($option)
    {
        if (!function_exists('current_user_can') || !current_user_can('manage_options')) {
            return '';
        }
        $rows = get_option($option, []);
        if (!is_array($rows)) {
            return '';
        }
        foreach ($rows as $i => $row) {
            if (is_array($row) && isset($row['request_uri'])) {
                $rows[$i]['request_uri'] = wpc_request_path($row['request_uri']);
            }
        }
        return esc_html(print_r($rows, true));
    }
}

if (!function_exists('wpc_debug_tool_base_url')) {
    




    function wpc_debug_tool_base_url($slug)
    {
        if (function_exists('menu_page_url')) {
            $u = menu_page_url($slug, false);
            if (!empty($u)) {
                return $u;
            }
        }
        return admin_url('options-general.php?page=' . $slug);
    }
}

if (!function_exists('wpc_admin_switch_allowed')) {
    




    function wpc_admin_switch_allowed(array $get)
    {
        return !((defined('WPS_IC_AGENCY') && WPS_IC_AGENCY)
            || !function_exists('current_user_can') || !current_user_can('manage_options')
            || empty($get['wps_ic_nonce']) || !is_scalar($get['wps_ic_nonce'])
            || !wp_verify_nonce((string) $get['wps_ic_nonce'], 'wps_ic_nonce_action'));
    }
}

if (!function_exists('wpc_admin_nonce_ok')) {
    


    function wpc_admin_nonce_ok(array $get)
    {
        return function_exists('wp_verify_nonce') && !empty($get['wps_ic_nonce']) && is_scalar($get['wps_ic_nonce'])
            && (bool) wp_verify_nonce((string) $get['wps_ic_nonce'], 'wps_ic_nonce_action');
    }
}

if (!function_exists('wpc_admin_flag')) {
    





    function wpc_admin_flag($name)
    {
        if (empty($_GET[$name]) || !function_exists('current_user_can')
            || !(current_user_can('manage_options')
                || (function_exists('is_multisite') && is_multisite() && function_exists('is_super_admin') && is_super_admin()))) {
            return false;
        }

        return in_array($name, ['show_optimizer', 'show_wpcompress_plugin', 'testHistory'], true)
            || wpc_admin_nonce_ok($_GET);
    }
}

function wpc_bulk_reset_form()
{
    if (empty($_GET['reset']) || !current_user_can('manage_wpc_settings')) return;
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && wpc_admin_nonce_ok($_POST)) {
        delete_option('wps_ic_bulk_process');
        return;
    }
    echo '<form method="post">';
    wp_nonce_field('wps_ic_nonce_action', 'wps_ic_nonce');
    submit_button(__('Reset bulk process', WPS_IC_TEXTDOMAIN));
    echo '</form>';
}

if (!function_exists('wpc_get_string')) {
    




    function wpc_get_string($name)
    {
        return (isset($_GET[$name]) && is_string($_GET[$name])) ? $_GET[$name] : '';
    }
}

if (!function_exists('wpc_post_string')) {
    



    function wpc_post_string($name)
    {
        return (isset($_POST[$name]) && is_string($_POST[$name])) ? $_POST[$name] : '';
    }
}

if (!function_exists('wpc_site_key_stored')) {
    
    function wpc_site_key_stored()
    {
        $options = function_exists('get_option') ? get_option(defined('WPS_IC_OPTIONS') ? WPS_IC_OPTIONS : 'wps_ic') : [];
        return (is_array($options) && isset($options['api_key']) && (is_string($options['api_key']) || is_int($options['api_key']) || is_float($options['api_key'])))
            ? (string) $options['api_key'] : '';
    }
}

if (!defined('WPC_COMMS_AJAX_SKEW')) {
    define('WPC_COMMS_AJAX_SKEW', 300);
}

if (!defined('WPC_COMMS_AJAX_BODY_MAX')) {
    define('WPC_COMMS_AJAX_BODY_MAX', 262144);
}

if (!function_exists('wpc_comms_ajax_carries_key')) {
    





    function wpc_comms_ajax_carries_key($value, $depth = 0, &$nodes = 0)
    {
        if ($depth > 8 || ++$nodes > 4096) {
            return true;
        }
        if (is_string($value)) {
            $text = ltrim(wp_unslash($value));
            if (!in_array(substr($text, 0, 1), ['{', '['], true)) {
                return false;
            }
            $decoded = json_decode($text, true);
            return is_array($decoded) && wpc_comms_ajax_carries_key($decoded, $depth + 1, $nodes);
        }
        if (!is_array($value)) {
            return false;
        }
        foreach ($value as $name => $item) {
            if (strtolower(trim((string) $name)) === 'apikey' || wpc_comms_ajax_carries_key($item, $depth + 1, $nodes)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('wpc_comms_ajax_sign')) {
    
    function wpc_comms_ajax_sign($key, $ts, $action, $body)
    {
        return hash_hmac('sha256', $ts . "\n" . $action . "\n" . hash('sha256', $body), $key);
    }
}

if (!function_exists('wpc_comms_ajax_refusal')) {
    







    function wpc_comms_ajax_refusal()
    {
        $server = function ($name) {
            return isset($_SERVER[$name]) && is_string($_SERVER[$name]) ? trim($_SERVER[$name]) : '';
        };
        $sig = strtolower($server('HTTP_X_WPC_SIG'));
        if ($sig === '' || strtoupper($server('REQUEST_METHOD')) !== 'POST' || !isset($_GET['action']) || $_GET['action'] !== 'wpc_comms') {
            return 'request';
        }
        if (count((array) $_GET) !== 1) {
            return 'query';
        }

        $type = strtolower(trim(explode(';', $server('CONTENT_TYPE') !== '' ? $server('CONTENT_TYPE') : $server('HTTP_CONTENT_TYPE'), 2)[0]));
        if ($type !== 'application/x-www-form-urlencoded') {
            return 'content_type';
        }

        $ts = $server('HTTP_X_WPC_TS');
        $action = isset($_POST['comms_action']) && is_string($_POST['comms_action']) ? $_POST['comms_action'] : '';
        if ($ts === '' || strlen($ts) > 12 || !ctype_digit($ts) || !preg_match('/^[0-9a-f]{64}$/', $sig) || $action === '') {
            return 'request';
        }
        if (abs(time() - (int) $ts) > WPC_COMMS_AJAX_SKEW) {
            return 'stale';
        }

        $body = wpc_comms_ajax_raw_body();
        if (strlen($body) > WPC_COMMS_AJAX_BODY_MAX || ($body === '' && $_POST !== [])) {
            return 'body';
        }
        $key = wpc_site_key_stored();
        if (empty($key)) {
            return 'nokey';
        }
        if (!hash_equals(wpc_comms_ajax_sign($key, $ts, $action, $body), $sig)) {
            return 'signature';
        }
        if (wpc_comms_ajax_carries_key([(array) $_POST, (array) $_GET])) {
            return 'key_sent';
        }
        return '';
    }
}

if (!function_exists('wpc_comms_ajax_authed')) {
    








    function wpc_comms_ajax_authed($set = null)
    {
        static $action = null;
        static $lazy = null;
        if ($set !== null) {
            $action = $set === false ? null : (string) $set;
            $lazy = null;
        }
        if ($action !== null) {
            return $action;
        }
        if ($lazy === null || $lazy === false) {
            $lazy = (isset($_SERVER['HTTP_X_WPC_SIG']) && function_exists('wp_doing_ajax') && wp_doing_ajax()
                && isset($_REQUEST['action']) && $_REQUEST['action'] === 'wpc_comms'
                && !(class_exists('wps_ic_comms') && wps_ic_comms::ajax_blocked() !== '')
                && wpc_comms_ajax_refusal() === '' && !wpc_comms_ajax_claimed($_SERVER['HTTP_X_WPC_SIG']))
                ? wpc_comms_action_named((string) $_POST['comms_action']) : '';
            if (!function_exists('wp_salt')) {
                $now = $lazy;
                $lazy = false;
                return $now;
            }
        }
        return $lazy;
    }
}

if (!function_exists('wpc_comms_action_name')) {
    
    function wpc_comms_action_name($action)
    {
        if (!is_string($action) || $action === '' || !class_exists('wps_ic_comms')) {
            return '';
        }
        foreach (wps_ic_comms::ACTIONS as $name) {
            if (strcasecmp($name, $action) === 0) {
                return method_exists('wps_ic_comms', $name) && (new ReflectionMethod('wps_ic_comms', $name))->isPublic() ? $name : '';
            }
        }
        return '';
    }
}

if (!function_exists('wpc_comms_action_named')) {
    
    function wpc_comms_action_named($action)
    {
        $name = wpc_comms_action_name($action);
        return $name !== '' ? $name : $action;
    }
}

if (!function_exists('wpc_comms_ajax_claim_name')) {
    
    function wpc_comms_ajax_claim_name($sig)
    {
        return 'wpc_cas_' . substr(hash('sha256', strtolower(trim((string) $sig))), 0, 32);
    }
}

if (!function_exists('wpc_comms_ajax_claimed')) {
    
    function wpc_comms_ajax_claimed($sig)
    {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) {
            return true;
        }
        return (string) $wpdb->get_var($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", wpc_comms_ajax_claim_name($sig))) !== '';
    }
}

if (!function_exists('wpc_comms_ajax_claim')) {
    




    function wpc_comms_ajax_claim($sig, $ttl)
    {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) {
            return false;
        }
        $now = time();
        $name = wpc_comms_ajax_claim_name($sig);
        $won = (int) $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) $now)) === 1;
        if ($won) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d LIMIT 50", $wpdb->esc_like('wpc_cas_') . '%', $now - (int) $ttl));
        }
        return $won;
    }
}

if (!function_exists('wpc_comms_ajax_exit')) {
    
    function wpc_comms_ajax_exit()
    {
        exit;
    }
}

if (!function_exists('wpc_comms_ajax_raw_body')) {
    
    function wpc_comms_ajax_raw_body()
    {
        return (string) @file_get_contents('php://input', false, null, 0, WPC_COMMS_AJAX_BODY_MAX + 1);
    }
}

if (!function_exists('wpc_comms_client')) {
    function wpc_comms_client()
    {
        if (!function_exists('wp_salt')) {
            return '';
        }
        return substr(hash_hmac('sha256', isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '', wp_salt('auth')), 0, 16);
    }

    function wpc_comms_client_banned($client)
    {
        if ($client === '') {
            return false;
        }
        $rows = get_option('wpc_comms_ajax_bad', []);
        return is_array($rows) && isset($rows[$client]['b']) && (int) $rows[$client]['b'] > time();
    }

    function wpc_comms_client_bad($client)
    {
        if ($client === '') {
            return;
        }
        $now = time();
        $rows = get_option('wpc_comms_ajax_bad', []);
        $rows = is_array($rows) ? $rows : [];
        foreach ($rows as $id => $row) {
            if (!is_array($row) || max((int) ($row['b'] ?? 0), (int) ($row['s'] ?? 0) + 600) <= $now) {
                unset($rows[$id]);
            }
        }
        $row = isset($rows[$client]) ? $rows[$client] : ['n' => 0, 's' => $now, 'b' => 0];
        $row['n'] = (int) $row['n'] + 1;
        if ($row['n'] >= 20) {
            $row['b'] = $now + 600;
        }
        $rows[$client] = $row;
        if (count($rows) > 200) {
            uasort($rows, function ($a, $b) {
                return (int) $a['s'] <=> (int) $b['s'];
            });
            $rows = array_slice($rows, -200, null, true);
        }
        update_option('wpc_comms_ajax_bad', $rows, false);
    }
}

if (!function_exists('wpc_front_key')) {
    function wpc_front_key($query = 'apikey', array $json = [])
    {
        $body = $json['apikey'] ?? '';
        foreach ([$_SERVER['HTTP_X_WPC_KEY'] ?? null, $_POST['apikey'] ?? null, wpc_get_string($query),
            $_POST[$query] ?? null, is_scalar($body) ? (string) $body : ''] as $key) {
            if (is_string($key) && $key !== '') {
                return $key;
            }
        }
        return '';
    }

    function wpc_front_key_matches($key, $renders_page = false)
    {
        if ($key === '') {
            return false;
        }
        if (wpc_site_key_matches($key, $renders_page)) {
            return true;
        }
        $client = wpc_comms_client();
        if (wpc_comms_client_banned($client)) {
            status_header(429);
            return false;
        }
        wpc_comms_client_bad($client);
        return false;
    }
}

if (!function_exists('wpc_site_key_matches')) {
    






    function wpc_site_key_matches($given, $renders_page = false)
    {
        $stored = wpc_site_key_stored();

        $ok = $stored !== '' && is_string($given) && hash_equals($stored, $given);
        if ($ok && function_exists('wpc_cmd_census')) {
            wpc_cmd_census(wpc_cmd_door($given), wpc_cmd_key_form($given), $renders_page);
        }
        return $ok;
    }
}

require_once __DIR__ . '/addons/v2/v2-cmd-census.php';

if (!function_exists('wpc_hidden_menus_request')) {
    




    function wpc_hidden_menus_request(array $get)
    {
        if (empty($get['show_hidden_menus'])) {
            return 'none';
        }
        if (!is_scalar($get['show_hidden_menus']) || !wpc_admin_switch_allowed($get)) {
            return 'refused';
        }
        update_option('wpc_show_hidden_menus', sanitize_text_field((string) $get['show_hidden_menus']));
        return 'set';
    }
}

if (!function_exists('wpc_log_combine_request')) {
    




    function wpc_log_combine_request(array $get)
    {
        if (empty($get['log_critCombine'])) {
            return 'none';
        }
        if (!is_scalar($get['log_critCombine']) || !wpc_admin_switch_allowed($get)) {
            return 'refused';
        }
        if ((string) $get['log_critCombine'] === 'true') {
            update_option('wps_log_critCombine', 'true');
            return 'set';
        }
        delete_option('wps_log_critCombine');
        return 'cleared';
    }
}

if (!function_exists('wpc_record_key_removal')) {
    










    function wpc_record_key_removal($path, $context = [])
    {
        try {
            $options = get_option(WPS_IC_OPTIONS);
            if (!is_array($options) || empty($options['api_key'])) {
                return;
            }
            $user = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
            $entry = [
                'ts'          => gmdate('Y-m-d H:i:s') . ' UTC',
                'path'        => (string) $path,
                'key'         => substr((string) $options['api_key'], 0, 6) . "\u{2026}",
                'user'        => ($user && !empty($user->ID)) ? $user->user_login . ' (#' . $user->ID . ')' : '',
                'cron'        => (defined('DOING_CRON') && DOING_CRON) ? 1 : 0,
                'ajax'        => (defined('DOING_AJAX') && DOING_AJAX) ? 1 : 0,
                'request_uri' => isset($_SERVER['REQUEST_URI']) ? wpc_request_path($_SERVER['REQUEST_URI']) : '',
                'version'     => defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '',
            ];
            if (!empty($context) && is_array($context)) {
                $entry['context'] = $context;
            }
            $log = get_option('wps_ic_key_removal_log', []);
            if (!is_array($log)) {
                $log = [];
            }
            $log[] = $entry;
            update_option('wps_ic_key_removal_log', array_slice($log, -20), false);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('key-removed', '', '', ['path' => $entry['path'], 'user' => $entry['user'], 'cron' => $entry['cron']]);
            }
        } catch (\Throwable $e) {
        }
    }
}

if (!function_exists('wpc_v2_identity_clear')) {
    






    function wpc_v2_identity_clear()
    {
        $zone_ids = [];
        foreach (['wpc_v2_zone_id', 'wpc_zone_id', 'wpc_cdn_zone_id', 'wps_ic_zone_id'] as $zone_option) {
            $zone_id = (string) get_option($zone_option, '');
            if ($zone_id !== '') {
                $zone_ids[] = $zone_id;
            }
            delete_option($zone_option);
        }
        
        foreach (array_unique($zone_ids) as $zone_id) {
            $zone_key = sanitize_key($zone_id);
            foreach (['wpc_v2_orch_nav_', 'wpc_v2_orch_cdn_disabled_', 'wpc_v2_orch_src_hints_', 'wpc_v2_lazy_synced_on_'] as $prefix) {
                delete_option($prefix . $zone_key);
            }
        }
        foreach (['wpc_v2_force_provision', 'wpc_v2_force_provision_fails', 'wpc_v2_selfheal_attempts',
                     'wpc_v2_config_synced_at', 'wpc_v2_synced_image_config', 'wpc_v2_config_sync_pending', 'wpc_v2_settings_sync_pending',
                     'wpc_cf_cname_synced', 'wpc_v2_provisioned_site_url', 'wpc_v2_provisioned_fingerprint'] as $state_option) {
            delete_option($state_option);
        }
        
        update_option('wpc_cf_cname_verified', '0', false);
        foreach (['wpc_v2_selfheal_backoff', 'wpc_v2_config_force_backoff', 'wpc_v2_zone_resolve_backoff'] as $backoff) {
            delete_transient($backoff);
        }
    }
}

if (!function_exists('wpc_site_address_confirmed')) {
    




    function wpc_site_address_confirmed($sender)
    {
        if (class_exists('wps_ic') && method_exists('wps_ic', 'site_address_confirmed')) {
            return wps_ic::site_address_confirmed($sender);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('config-sync-refused', '', '', ['why' => 'checker-unloaded', 'sender' => (string) $sender]);
        }
        return false;
    }
}

if (!function_exists('wpc_updated_via_record')) {
    function wpc_updated_via_record($upgrader = null, $options = [])
    {
        if (!is_array($options) || empty($options['type']) || $options['type'] !== 'plugin' || !defined('WPC_PLUGIN_VERSION') || !function_exists('plugin_basename')) {
            return;
        }
        $ours = plugin_basename((defined('WPS_IC_DIR') ? rtrim(WPS_IC_DIR, '/') : __DIR__) . '/wp-compress.php');
        $touched = [];
        if (!empty($options['plugins']) && is_array($options['plugins'])) {
            $touched = $options['plugins'];
        } elseif (!empty($options['plugin'])) {
            $touched = [$options['plugin']];
        }
        if (isset($options['action']) && $options['action'] === 'install' && is_object($upgrader) && method_exists($upgrader, 'plugin_info')) {
            $touched[] = $upgrader->plugin_info();
        }
        if (!in_array($ours, $touched, true)) {
            return;
        }
        if (defined('WP_CLI') && WP_CLI) {
            $via = 'cli';
        } elseif (is_object($upgrader) && isset($upgrader->skin) && $upgrader->skin instanceof \Automatic_Upgrader_Skin) {
            $via = 'auto';
        } elseif (isset($_POST['mainwpsignature'])) {
            $via = 'remote';
        } elseif (isset($options['action']) && $options['action'] === 'install') {
            $via = 'upload';
        } elseif ((function_exists('is_admin') && is_admin()) || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
            $via = 'admin';
        } else {
            $via = 'unknown';
        }
        $via = (string) apply_filters('wpc_updated_via', $via, $upgrader, $options);
        if (!in_array($via, ['admin', 'auto', 'cli', 'upload', 'remote', 'unknown'], true)) {
            $via = 'unknown';
        }
        update_option('wpc_v2_updated_via', ['via' => $via, 'from' => (string) WPC_PLUGIN_VERSION, 't' => time()], false);
        if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_single_event') && !wp_next_scheduled('wpc_v2_postupdate_purge')) {
            wp_schedule_single_event(time() + 5, 'wpc_v2_postupdate_purge');
        }
    }
    if (function_exists('add_action')) {
        add_action('upgrader_process_complete', 'wpc_updated_via_record', 5, 2);
    }
}

if (!function_exists('wpc_site_address_change')) {
    



    function wpc_site_address_change()
    {
        $flag = get_option('wps_ic_url_changed');
        if (empty($flag)) {
            return null;
        }
        return [
            'registered' => is_array($flag) && isset($flag['registered']) ? (string) $flag['registered'] : '',
            'local'      => is_array($flag) && isset($flag['local']) ? (string) $flag['local'] : '',
        ];
    }
}

if (!function_exists('wpc_key_rejected_receipt')) {
    








    function wpc_key_rejected_receipt($path, $response)
    {
        if (!function_exists('wpc_cache_first_log')) {
            return;
        }
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        $error = is_array($body) && isset($body['error']) ? substr((string) $body['error'], 0, 80) : '';
        wpc_cache_first_log('key-rejected', '', '', ['path' => (string) $path, 'error' => $error]);
    }
}

if (!function_exists('wpc_origin_avif_mime_url')) {
    
    function wpc_origin_avif_mime_url($file)
    {
        if (!is_string($file) || !preg_match('/\.avif$/i', $file) || !is_file($file)) {
            return '';
        }
        $uploads = wp_upload_dir();
        $roots = [];
        if (defined('WP_CONTENT_DIR')) {
            $roots[rtrim(WP_CONTENT_DIR, '/')] = rtrim(content_url(), '/');
        }
        if (!empty($uploads['basedir']) && !empty($uploads['baseurl'])) {
            $roots[rtrim($uploads['basedir'], '/')] = rtrim($uploads['baseurl'], '/');
        }
        if (defined('ABSPATH')) {
            $roots[rtrim(ABSPATH, '/')] = rtrim(site_url(), '/');
        }
        foreach ($roots as $root => $base) {
            if (strpos($file, $root . '/') !== 0 || strcasecmp((string) wp_parse_url($base, PHP_URL_HOST), (string) wp_parse_url(site_url(), PHP_URL_HOST)) !== 0) {
                continue;
            }
            $relative = substr($file, strlen($root) + 1);
            if (in_array('..', explode('/', $relative), true)) {
                return '';
            }
            return $base . '/' . implode('/', array_map('rawurlencode', explode('/', $relative)));
        }
        return '';
    }
}
if (!function_exists('wpc_origin_avif_mime_ok')) {
    
    function wpc_origin_avif_mime_ok($file = '')
    {
        if (function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_avif_mime_probe') === 1) {
            return true;
        }
        $all = function_exists('wp_load_alloptions') ? wp_load_alloptions() : [];
        $stored = isset($all['wpc_origin_avif_mime']) ? maybe_unserialize($all['wpc_origin_avif_mime']) : [];
        $stored = is_array($stored) ? $stored : [];
        $version = defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '';
        $v = isset($stored['v']) ? (string) $stored['v'] : 'unknown';
        $ttl = $v === 'ok' ? 30 * DAY_IN_SECONDS : ($v === 'bad' ? 6 * HOUR_IN_SECONDS : 300);
        $fresh = isset($stored['pv'], $stored['t']) && (string) $stored['pv'] === $version
            && time() - (int) $stored['t'] < $ttl;
        $ok = (bool) apply_filters('wpc_origin_avif_mime_ok', $v !== 'bad');
        if (!$ok && function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('origin-avif-withheld', ['verdict' => $v], true);
        }
        if (!$fresh && ($ok || $v === 'bad')
            && wpc_render_guard_active() && empty($GLOBALS['wpc_net_defer_queue']['origin-avif-mime'])
            && wpc_origin_avif_mime_url($file) !== '') {
            wpc_net_defer('origin-avif-mime', function () use ($file) { wpc_origin_avif_mime_probe($file); });
        }
        return $ok;
    }
}
if (!function_exists('wpc_origin_avif_mime_probe')) {
    
    function wpc_origin_avif_mime_probe($file)
    {
        if ((function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_avif_mime_probe') === 1) || wpc_render_guard_active()) {
            return;
        }
        $url = wpc_origin_avif_mime_url($file);
        if ($url === '') {
            return;
        }
        $response = wp_remote_get($url, ['timeout' => 2, 'redirection' => 0, 'limit_response_size' => 1,
            'headers' => ['Accept' => 'image/avif,image/webp,*/*', 'Range' => 'bytes=0-0']]);
        $status = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
        $type = is_wp_error($response) ? '' : strtolower(trim(explode(';', (string) wp_remote_retrieve_header($response, 'content-type'))[0]));
        $options = is_wp_error($response) ? '' : strtolower(trim((string) wp_remote_retrieve_header($response, 'x-content-type-options')));
        wpc_origin_avif_mime_record($status, $type, $options, $file, $url);
    }
}
if (!function_exists('wpc_origin_avif_mime_record')) {
    
    function wpc_origin_avif_mime_record($status, $type, $options, $file, $url)
    {
        $nosniff = strpos($options, 'nosniff') !== false;
        $v = 'unknown';
        if ($status === 200 || $status === 206) {
            if ($type === 'image/avif') {
                $v = 'ok';
            } elseif ($type === 'text/html' || (strpos($type, 'image/') !== 0 && $nosniff)) {
                $v = 'bad';
            }
        } elseif (in_array($status, [404, 410], true) && is_file($file)) {
            $v = 'bad';
        }
        $old = get_option('wpc_origin_avif_mime', []);
        if ($v === 'unknown' && is_array($old) && isset($old['v']) && $old['v'] === 'bad') {
            $v = 'bad';
        }
        $record = ['v' => $v, 't' => time(), 'pv' => defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '',
            'status' => $status, 'type' => $type, 'nosniff' => $options];
        update_option('wpc_origin_avif_mime', $record, true);
        if ((isset($old['v']) ? $old['v'] : 'unknown') !== $v && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('origin-avif-mime', '', $url, ['v' => $v, 'type' => $type, 'nosniff' => $options, 'status' => $status]);
        }
    }
}
if (!function_exists('wpc_origin_avif_mime_state')) {
    
    function wpc_origin_avif_mime_state()
    {
        $stored = get_option('wpc_origin_avif_mime', []);
        $stored = is_array($stored) ? $stored : [];
        return ['v' => isset($stored['v']) ? (string) $stored['v'] : 'unknown', 'status' => isset($stored['status']) ? (int) $stored['status'] : 0,
            'type' => isset($stored['type']) ? (string) $stored['type'] : '', 'nosniff' => isset($stored['nosniff']) ? (string) $stored['nosniff'] : '',
            't' => isset($stored['t']) ? (int) $stored['t'] : 0];
    }
}
if (!function_exists('wpc_origin_avif_mime_forget')) {
    function wpc_origin_avif_mime_forget()
    {
        $stored = get_option('wpc_origin_avif_mime', []);
        if (is_array($stored) && isset($stored['v']) && $stored['v'] === 'bad') {
            update_option('wpc_origin_avif_mime', ['v' => 'bad', 't' => 0, 'pv' => defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '',
                'status' => 0, 'type' => '', 'nosniff' => ''], true);
        } else {
            delete_option('wpc_origin_avif_mime');
        }
        delete_option('wpc_avif_mime_heal_at');
    }
}
if (!function_exists('wpc_origin_avif_mime_heal_on')) {
    function wpc_origin_avif_mime_heal_on()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('avif_mime_heal') === 1 && apply_filters('wpc_avif_mime_heal', true) !== false;
    }
}
if (!function_exists('wpc_origin_avif_mime_heal')) {
    
    function wpc_origin_avif_mime_heal()
    {
        if (!wpc_origin_avif_mime_heal_on() || wpc_render_guard_active() || !(is_admin() && !(function_exists('wp_doing_ajax') && wp_doing_ajax()) && current_user_can('manage_wpc_settings'))) {
            return;
        }
        $state = wpc_origin_avif_mime_state();
        if ($state['v'] !== 'bad' || time() - (int) get_option('wpc_avif_mime_heal_at', 0) < DAY_IN_SECONDS) {
            return;
        }
        update_option('wpc_avif_mime_heal_at', time(), false);
        $log = function ($event, $layers) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log($event, '', '', $layers);
            }
        };
        $why = '';
        if ($state['status'] !== 0 || $state['t'] !== 0) {
            if (!in_array($state['status'], [200, 206], true)) {
                $why = in_array($state['status'], [404, 410], true) ? 'missing' : ($state['status'] >= 300 && $state['status'] < 400 ? 'redirect' : 'status');
            } elseif ($state['type'] === 'image/avif') {
                $why = 'type-avif';
            }
        }
        if ($why === '') {
            if (!class_exists('wps_ic_htaccess') && defined('WPS_IC_DIR')) {
                include_once WPS_IC_DIR . 'classes/htaccess.class.php';
            }
            $result = class_exists('wps_ic_htaccess') ? (new wps_ic_htaccess())->writeAvifMime() : 'no-writer';
            if ($result === 'written') {
                update_option('wpc_origin_avif_mime', ['v' => 'bad', 't' => 0, 'pv' => defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '',
                    'status' => 0, 'type' => '', 'nosniff' => ''], true);
                $log('origin-avif-heal', ['status' => $state['status'], 'type' => $state['type']]);
                return;
            }
            $why = $result;
        }
        $log('origin-avif-heal-skip', ['why' => $why, 'status' => $state['status'], 'type' => $state['type']]);
    }
}
if (!function_exists('wpc_nextgen_variant_exists')) {

    




















    function wpc_nextgen_variant_exists($path, $ext = '')
    {
        $path = (string) $path;
        if ($ext === '') {
            return @file_exists($path);
        }
        static $swapPattern = null;
        if ($swapPattern === null) {
            $swapPattern = '/\.(' . implode('|', array_unique(array_merge(array_map('strtolower', wpc_image_source_exts()), ['webp', 'avif']))) . ')(?=[?#]|$)/i';
        }
        $variant = preg_replace($swapPattern, '.' . $ext, $path);
        if (!@file_exists($variant)) {
            return false;
        }
        if ($ext === 'avif') {
            if (!wpc_cdn_drives_images() && !wpc_origin_avif_mime_ok($variant)) {
                return false;
            }
        }
        $rival = wpc_nextgen_rival_source($path);
        if ($rival === '') {
            return true;
        }
        $event = 'nextgen-sibling-withheld';
        $gate = function_exists('wpc_belt_rx_admit') ? wpc_belt_rx_admit([$event], $event . ':' . $variant) : ['admit' => [$event]];
        if (in_array($event, $gate['admit'], true) && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log($event, basename($variant), '', ['why' => 'rival', 'file' => basename($variant), 'source' => basename($path), 'rival' => basename($rival)]);
        }
        return false;
    }

    
    function wpc_nextgen_rival_source($path)
    {
        $path = (string) preg_replace('/[?#].*$/', '', (string) $path);
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        $kinds = ['png', 'jpg', 'jpeg', 'gif'];
        if (in_array($ext, ['webp', 'avif'], true)) {
            $earlier = $kinds;
        } elseif (in_array($ext, $kinds, true)) {
            $earlier = array_slice($kinds, 0, (int) array_search($ext, $kinds, true));
        } else {
            return '';
        }
        $stem = substr($path, 0, -(strlen($ext) + 1));
        if (!isset($GLOBALS['wpc_nextgen_rival_memo']) || !is_array($GLOBALS['wpc_nextgen_rival_memo'])) {
            $GLOBALS['wpc_nextgen_rival_memo'] = [];
        }
        $memo = &$GLOBALS['wpc_nextgen_rival_memo'];
        $key = $ext . '|' . $stem;
        if (isset($memo[$key])) {
            return $memo[$key];
        }
        $found = '';
        foreach (wpc_image_source_exts() as $spelling) {
            if (in_array(strtolower($spelling), $earlier, true) && @is_file($stem . '.' . $spelling)) {
                $found = $stem . '.' . $spelling;
                break;
            }
        }
        if (count($memo) < 2000) {
            $memo[$key] = $found;
        }
        return $found;
    }

    function wpc_nextgen_url_to_path($url)
    {
        $url = (string) preg_replace('/[?#].*$/', '', (string) $url);
        if ($url === '') {
            return '';
        }
        $abspath = defined('ABSPATH') ? rtrim((string) ABSPATH, '/') : '';
        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : (function_exists('wp_upload_dir') ? wp_upload_dir() : []);
        $basedir = !empty($up['basedir']) ? rtrim((string) $up['basedir'], '/') : '';
        foreach ([$basedir, $abspath] as $root) {
            if ($root !== '' && strpos($url, $root . '/') === 0) {
                return $url;
            }
        }
        $host = strtolower((string) preg_replace('/^www\./i', '', (string) parse_url($url, PHP_URL_HOST)));
        $path = (string) parse_url($url, PHP_URL_PATH);
        if ($path === '' || $path[0] !== '/') {
            return '';
        }
        $same_host = function ($base) use ($host) {
            $base_host = strtolower((string) preg_replace('/^www\./i', '', (string) parse_url((string) $base, PHP_URL_HOST)));
            return $host === '' || $base_host === '' || $host === $base_host;
        };
        $baseurl = !empty($up['baseurl']) ? (string) $up['baseurl'] : '';
        $base_path = rtrim((string) parse_url($baseurl, PHP_URL_PATH), '/');
        if ($basedir !== '' && $base_path !== '' && $same_host($baseurl) && strpos($path, $base_path . '/') === 0) {
            return $basedir . substr($path, strlen($base_path));
        }
        $site = function_exists('site_url') ? (string) site_url() : '';
        $site_path = rtrim((string) parse_url($site, PHP_URL_PATH), '/');
        if ($abspath !== '' && $site !== '' && $same_host($site) && strpos($path, $site_path . '/') === 0) {
            return $abspath . substr($path, strlen($site_path));
        }
        return '';
    }
}

if (!function_exists('wpc_clear_stamp')) {
    function wpc_clear_stamp($switch, $at = null)
    {
        $switch = (string) $switch;
        if (!in_array($switch, ['page', 'cdn', 'crit'], true)) {
            return 0;
        }
        $stamps = get_option('wpc_clear_stamps', []);
        $stamps = is_array($stamps) ? $stamps : [];
        if ($at !== null) {
            $stamps[$switch] = (int) $at;
            update_option('wpc_clear_stamps', $stamps, false);
        }
        return isset($stamps[$switch]) ? (int) $stamps[$switch] : 0;
    }

    function wpc_clear_ago($seconds)
    {
        $seconds = max(0, (int) $seconds);
        if ($seconds < 60) {
            return 'just now';
        }
        if ($seconds < 3600) {
            return floor($seconds / 60) . ' min ago';
        }
        if ($seconds < 86400) {
            return floor($seconds / 3600) . ' h ago';
        }
        return floor($seconds / 86400) . ' d ago';
    }

    function wpc_cdn_clear_throttle_secs()
    {
        if (defined('WPC_CDN_CLEAR_THROTTLE_OFF') && WPC_CDN_CLEAR_THROTTLE_OFF) {
            return 0;
        }
        return max(0, (int) apply_filters('wpc_cdn_clear_throttle', 600));
    }

    function wpc_cdn_clear_wait($now = null)
    {
        $secs = wpc_cdn_clear_throttle_secs();
        $at = wpc_clear_stamp('cdn');
        if ($secs < 1 || $at < 1) {
            return 0;
        }
        $now = $now === null ? time() : (int) $now;
        return max(0, $at + $secs - $now);
    }

    function wpc_clear_state($switch, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $at = wpc_clear_stamp($switch);
        $state = ['at' => $at, 'label' => $at > 0 ? 'Purged ' . wpc_clear_ago($now - $at) : '', 'wait' => 0];
        if ($switch === 'cdn') {
            $state['wait'] = wpc_cdn_clear_wait($now);
            if ($state['wait'] > 0) {
                $state['label'] .= " \u{00b7} again in " . max(1, (int) ceil($state['wait'] / 60)) . ' min';
            }
        }
        return $state;
    }
}

if (!function_exists('wpc_cdn_clear_confirm')) {
    function wpc_cdn_clear_confirm()
    {
        return ['title' => __('Purge the CDN?', WPS_IC_TEXTDOMAIN), 'body' => __('Every image, CSS and JS file is fetched again. Pages may load slower for a few minutes.', WPS_IC_TEXTDOMAIN), 'cancel' => __('Cancel', WPS_IC_TEXTDOMAIN), 'ok' => __('Purge CDN', WPS_IC_TEXTDOMAIN)];
    }
}

if (!function_exists('wpc_crit_dispatch_census')) {
    function wpc_crit_dispatch_census()
    {
        $pages = 0;
        $pending = 0;
        if (defined('WPS_IC_CRITICAL')) {
            $crit_root = rtrim(WPS_IC_CRITICAL, '/');
            $crit_entries = @scandir($crit_root);
            if (is_array($crit_entries)) {
                foreach ($crit_entries as $entry) {
                    if ($entry === '.' || $entry === '..' || $entry === 'used-css') {
                        continue;
                    }
                    $page_dir = $crit_root . '/' . $entry;
                    if (!@is_dir($page_dir)) {
                        continue;
                    }
                    if (@is_file($page_dir . '/critical_desktop.css') || @is_file($page_dir . '/critical_mobile.css')) {
                        $pages++;
                    }
                    $dispatched_at = (int) @filemtime($page_dir . '/dispatch_ts.txt');
                    $landed_at = (int) @filemtime($page_dir . '/land_ts.txt');
                    if ($dispatched_at > 0 && $dispatched_at > $landed_at && (time() - $dispatched_at) < 180) {
                        $pending++;
                    }
                }
            }
        }
        return ['pages' => $pages, 'pending' => $pending];
    }
}

if (!function_exists('wpc_memory_to_bytes')) {
    function wpc_memory_to_bytes($value)
    {
        if (function_exists('wp_convert_hr_to_bytes')) {
            return (int) wp_convert_hr_to_bytes((string) $value);
        }
        $value = strtolower(trim((string) $value));
        $num = (int) $value;
        switch (substr($value, -1)) {
            case 'g':
                $num *= 1024;
            case 'm':
                $num *= 1024;
            case 'k':
                $num *= 1024;
        }
        return $num;
    }
}

if (!function_exists('wpc_memory_raise_allowed')) {
    function wpc_memory_raise_allowed()
    {
        return !(defined('WPC_DISABLE_MEMORY_RAISE') && WPC_DISABLE_MEMORY_RAISE);
    }
}

if (!function_exists('wpc_raise_memory_limit')) {
    






    function wpc_raise_memory_limit($target)
    {
        if (!function_exists('ini_get') || !function_exists('ini_set')) {
            return false;
        }
        
        
        
        
        
        if (!wpc_memory_raise_allowed()) {
            return false;
        }
        $current = trim((string) @ini_get('memory_limit'));
        if ($current === '' || $current === '-1') {
            return false;
        }
        if (function_exists('apply_filters')) {
            
            $target = apply_filters('wpc_memory_limit_target', $target, $current);
        }
        $current_bytes = wpc_memory_to_bytes($current);
        $target_bytes = wpc_memory_to_bytes($target);
        if ($current_bytes <= 0 || $target_bytes <= $current_bytes) {
            return false;
        }
        return @ini_set('memory_limit', (string) $target) !== false;
    }
}

if (!function_exists('wpc_memory_guard_bytes')) {
    function wpc_memory_guard_bytes($ratio = 0.8)
    {
        $limit = function_exists('ini_get') ? wpc_memory_to_bytes((string) @ini_get('memory_limit')) : 0;
        if ($limit <= 0) {
            $limit = 536870912;
        }
        return (int) ($limit * $ratio);
    }
}

if (!function_exists('wpc_plugin_dependencies_ready') || !wpc_plugin_dependencies_ready(__DIR__)) {
    $_SERVER['HTTP_DISABLEWPC'] = '1';
    if (!defined('WPC_DECLARATIONS_ONLY')) {
        define('WPC_DECLARATIONS_ONLY', true);
    }
    if (empty($GLOBALS['wpc_plugin_dependency_failure']) && function_exists('wpc_plugin_tree_stand_down')) {
        $GLOBALS['wpc_plugin_dependency_failure'] = 'addons/cache/wpc-shim.php';
        wpc_plugin_tree_stand_down(['addons/cache/wpc-shim.php']);
    }
}

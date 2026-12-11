<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: wp-compress.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
/*
 * Plugin name: WP Compress – Instant Performance & Speed Optimization
 * Plugin URI: https://www.wpcompress.com
 * Author: WP Compress
 * Author URI: https://www.wpcompress.com
 * Version: 7.31.28
 * Description: Automatically compress and optimize images to shrink image file size, improve  times and boost SEO ranks - all without lifting a finger after setup.
 * Text Domain: wp-compress-image-optimizer
 * Domain Path: /languages
 */

if (!defined('WPC_PLUGIN_VERSION')) {
    define('WPC_PLUGIN_VERSION', '7.31.28');
}

if (!function_exists('wpc_tier_override_from_request')) {
    function wpc_tier_override_from_request($allow_capability = true)
    {
        if (!isset($_GET['wpc_tier']) || !is_string($_GET['wpc_tier'])) {
            return '';
        }
        $tier = strtolower(preg_replace('/[^A-Za-z]/', '', (string) $_GET['wpc_tier']));
        if (!in_array($tier, ['control', 'free', 'local', 'edge'], true)) {
            return '';
        }
        if (function_exists('apply_filters') && !apply_filters('wpc_tier_override_enabled', true)) {
            return '';
        }

        $authorised = ($allow_capability && function_exists('wp_get_current_user')
            && function_exists('current_user_can') && current_user_can('manage_options'));
        if (!$authorised && isset($_GET['wpc_key']) && is_string($_GET['wpc_key'])
            && class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'tierKey')) {

            $tier_key = wps_ic_url_key::tierKey(false);
            $authorised = ($tier_key !== '' && hash_equals($tier_key, $_GET['wpc_key']));
        }
        if (!$authorised) {
            return '';
        }
        if (!defined('WPC_TIER_ACTIVE')) {
            define('WPC_TIER_ACTIVE', true);
        }
        $tier_cache_on = (class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'tierCacheOn'))
            ? wps_ic_url_key::tierCacheOn() : false;
        if (!$tier_cache_on) {
            $GLOBALS['wpc_render_unshared'] = $GLOBALS['wpc_render_unshared'] ?? 'tier-render';
            if (!defined('DONOTCACHEPAGE')) {
                define('DONOTCACHEPAGE', true);
            }
        }
        if ($tier === 'control') {
            $_GET['disableWPC'] = 'true';
            return $tier;
        }
        if ($tier === 'free') {
            $_GET['crit'] = '0';
        }
        $tier_overrides = [
            'free'  => ['live-cdn' => '0', 'modern_image_delivery' => '0', 'used-css' => '0', 'picture_avif' => '0', 'generate_webp' => '0', 'generate_adaptive' => '0'],
            'local' => ['live-cdn' => '0', 'modern_image_delivery' => '1', 'used-css' => '1', 'picture_avif' => '1', 'generate_webp' => '1'],
            'edge'  => ['live-cdn' => '1', 'modern_image_delivery' => '1', 'used-css' => '1', 'picture_avif' => '1', 'generate_webp' => '1'],
        ];
        $overrides = $tier_overrides[$tier];
        $settings_option = defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings';
        add_filter('option_' . $settings_option, function ($settings) use ($overrides) {
            if (!is_array($settings)) {
                return $settings;
            }
            foreach ($overrides as $key => $value) {
                $settings[$key] = $value;
            }
            return $settings;
        }, PHP_INT_MAX);

        if ($tier !== 'edge') {

            add_filter('option_wps_ic_allow_live', function () { return '0'; }, PHP_INT_MAX);
            add_filter('default_option_wps_ic_allow_live', function () { return '0'; }, PHP_INT_MAX);
        }
        return $tier;
    }
}

if (!function_exists('wpc_request_is_https')) {
    function wpc_request_is_https()
    {
        if (function_exists('is_ssl') && is_ssl()) {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])
            && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
            return true;
        }
        if (!empty($_SERVER['HTTP_CF_VISITOR'])
            && strpos((string) $_SERVER['HTTP_CF_VISITOR'], 'https') !== false) {
            return true;
        }

        if (function_exists('home_url') && strpos((string) home_url(), 'https://') === 0) {
            return true;
        }
        return false;
    }
}
if (!function_exists('wpc_request_scheme')) {
    function wpc_request_scheme()
    {
        return wpc_request_is_https() ? 'https' : 'http';
    }
}
if (!function_exists('wpc_heal_mixed_content')) {

    function wpc_heal_mixed_content($html)
    {
        if (!is_string($html) || $html === '' || !wpc_request_is_https()) {
            return $html;
        }
        $hosts = [];
        if (function_exists('home_url')) {
            $h = parse_url((string) home_url(), PHP_URL_HOST);
            if ($h) {
                $hosts[] = $h;
            }
        }
        if (function_exists('site_url')) {
            $h = parse_url((string) site_url(), PHP_URL_HOST);
            if ($h) {
                $hosts[] = $h;
            }
        }
        if (!empty($_SERVER['HTTP_HOST'])) {
            $hosts[] = (string) $_SERVER['HTTP_HOST'];
        }
        $hosts = array_unique(array_filter($hosts));
        $healed = 0;
        foreach ($hosts as $host) {
            if (strpos($html, 'http://' . $host) !== false) {
                $html = str_replace('http://' . $host, 'https://' . $host, $html, $n);
                $healed += (int) $n;
            }
        }

        if ($healed > 0 && function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('mixed-content-healed', ['n' => $healed], true);
        }
        return $html;
    }
}

if (!function_exists('wpc_plugin_tree_incomplete_notice')) {
    function wpc_plugin_tree_incomplete_notice(array $missing)
    {
        if (is_readable(__DIR__ . '/classes/branding.php')) {
            include_once __DIR__ . '/classes/branding.php';
        }
        $name = function_exists('wpc_get_plugin_name') ? wpc_get_plugin_name() : __('The optimization plugin', 'wp-compress-image-optimizer');
        return sprintf(
            __('%1$s is not running because its plugin files are incomplete (missing: %2$s). Reinstall the plugin (delete it and install it again, or upload a fresh copy) to restore it.', 'wp-compress-image-optimizer'),
            $name,
            implode(', ', $missing)
        );
    }
}
if (!function_exists('wpc_plugin_tree_offer_repair')) {

    function wpc_plugin_tree_offer_repair($updates)
    {
        if (!((function_exists('is_admin') && is_admin()) || (function_exists('wp_doing_cron') && wp_doing_cron()) || (defined('WP_CLI') && WP_CLI))) {
            return $updates;
        }
        $file = plugin_basename(__FILE__);
        if (!is_object($updates) || !empty($updates->response[$file]->package) || empty($updates->no_update[$file]->package)
            || version_compare((string) ($updates->no_update[$file]->new_version ?? '0'), WPC_PLUGIN_VERSION, '<')) {
            return $updates;
        }
        if (empty($updates->response) || !is_array($updates->response)) {
            $updates->response = [];
        }
        $updates->response[$file] = $updates->no_update[$file];
        return $updates;
    }
}
if (!function_exists('wpc_plugin_tree_register_repair')) {

    function wpc_plugin_tree_register_repair(array $missing)
    {
        static $registered = false;
        if ($registered) {
            return;
        }
        $registered = true;

        if (!function_exists('wpcUninstall')) {
            function wpcUninstall()
            {
            }
        }
        if (empty($GLOBALS['wpc_plugin_tree_journaled'])
            && (!empty($GLOBALS['wpc_plugin_dependency_failure']) || (function_exists('is_admin') && is_admin()))) {
            if (@is_readable(__DIR__ . '/addons/cache/wpc-fs.php')) {
                include_once __DIR__ . '/addons/cache/wpc-fs.php';
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('plugin-tree-incomplete', '', '', ['missing' => $missing]);
            } else {
                error_log('[WPC] plugin-tree-incomplete, missing ' . implode(', ', $missing));
            }
            $GLOBALS['wpc_plugin_tree_journaled'] = true;
        }
        if (function_exists('add_action')) {
            $notice = function () use ($missing) {
                if (($GLOBALS['pagenow'] ?? '') !== 'plugins.php' || !current_user_can('activate_plugins')) {
                    return;
                }
                $repair = '';
                $file = plugin_basename(__FILE__);
                $offered = function_exists('get_site_transient') ? get_site_transient('update_plugins') : null;
                if (current_user_can('update_plugins') && is_object($offered) && !empty($offered->response[$file]->package)) {
                    $repair = ' <a href="' . esc_url(wp_nonce_url(self_admin_url('update.php?action=upgrade-plugin&plugin=' . urlencode($file)), 'upgrade-plugin_' . $file)) . '">'
                        . esc_html__('Repair now', 'wp-compress-image-optimizer') . '</a> '
                        . sprintf(esc_html__('(installs %s)', 'wp-compress-image-optimizer'), esc_html((string) ($offered->response[$file]->new_version ?? __('the listed version', 'wp-compress-image-optimizer'))));
                }
                echo '<div class="notice notice-error is-dismissible"><p>'
                    . esc_html(wpc_plugin_tree_incomplete_notice($missing)) . $repair . '</p></div>';
            };
            add_action('admin_notices', $notice);
            add_action('network_admin_notices', $notice);
        }
        if (function_exists('add_filter')) {
            add_filter('site_transient_update_plugins', 'wpc_plugin_tree_offer_repair');
        }
    }
}
if (!function_exists('wpc_plugin_tree_missing_files')) {

    function wpc_plugin_tree_missing_files($fresh = false)
    {
        return function_exists('wpc_plugin_boot_missing_files')
            ? wpc_plugin_boot_missing_files($fresh) : ['wp-compress-boot.php'];
    }
}
if (!function_exists('wpc_plugin_tree_stand_down')) {

    function wpc_plugin_tree_stand_down(array $missing)
    {
        if (function_exists('wpc_plugin_boot_stand_down')) {
            wpc_plugin_boot_stand_down($missing);
            return;
        }
        $GLOBALS['wpc_plugin_tree_incomplete'] = $missing;
        wpc_plugin_tree_register_repair($missing);
    }
}
if (!function_exists('wpc_plugin_boots_core')) {

    function wpc_plugin_boots_core()
    {
        return !isset($_SERVER['HTTP_DISABLEWPC']) && empty($_GET['disableWPC'])
            && !(defined('DOING_CRON') && DOING_CRON) && !(defined('WP_CLI') && WP_CLI) && !(defined('REST_REQUEST') && REST_REQUEST);
    }
}
if (!function_exists('wpc_vitals_early_ready')) {

    function wpc_vitals_early_ready()
    {
        if (!defined('DOING_AJAX') || !DOING_AJAX || !isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return false;
        }
        $action = isset($_POST['action']) ? $_POST['action'] : (isset($_GET['action']) ? $_GET['action'] : '');
        if ($action !== 'wpc_v' || (defined('WPC_VITALS_EARLY_OFF') && WPC_VITALS_EARLY_OFF)) {
            return false;
        }
        if (!wpc_plugin_boots_core() || !is_readable(__DIR__ . '/addons/vitals/v.php')
            || !function_exists('wpc_plugin_boot_ready') || !wpc_plugin_boot_ready('web')) {
            return false;
        }
        include_once __DIR__ . '/addons/cache/wpc-fs.php';
        if (!function_exists('wpc_request_body_head')) {
            return false;
        }
        $body = wpc_request_body_head(1024);
        if (strpos($body, 'fb=1') !== false || (isset($_POST['fb']) && $_POST['fb'] === '1')) {
            return false;
        }
        if (function_exists('get_option') && (get_option('pause_wpcompress_plugin') || get_option('pause_wpcompress_plugin_full_delete'))) {
            return false;
        }
        if (function_exists('wp_load_alloptions')) {
            $options = wp_load_alloptions();
            if (isset($options['wpc_vitals_early_off']) && $options['wpc_vitals_early_off'] === '1') {
                return false;
            }
        }
        if (!(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) && function_exists('_get_cron_array')) {
            $crons = _get_cron_array();
            if (is_array($crons) && $crons) {
                reset($crons);
                if ((int) key($crons) <= time()) {
                    $now = microtime(true);
                    $lock = function_exists('get_transient') ? (float) get_transient('doing_cron') : 0;
                    if ($lock > $now + 600) {
                        $lock = 0;
                    }
                    if ($lock + (defined('WP_CRON_LOCK_TIMEOUT') ? (int) WP_CRON_LOCK_TIMEOUT : 60) <= $now) {
                        return false;
                    }
                }
            }
        }
        return true;
    }
}
if (!function_exists('wpc_vitals_early_answer')) {

    function wpc_vitals_early_answer()
    {
        if (wpc_vitals_early_ready()) {
            include __DIR__ . '/addons/vitals/v.php';
            exit;
        }
    }
}
if (!function_exists('wpc_boot_warm_request_limits')) {

    function wpc_boot_warm_request_limits()
    {
        if (function_exists('wpc_warm_request') && wpc_warm_request()) {
            if (function_exists('ignore_user_abort') && function_exists('wpc_host_call')) {
                wpc_host_call('ignore_user_abort', true);
            }
            if (function_exists('set_time_limit') && function_exists('wpc_host_call')) {
                wpc_host_call('set_time_limit', 60);
            }
        }
    }
}
if (!function_exists('wpc_off_door_cache_headers')) {

    function wpc_off_door_cache_headers()
    {
        if (!isset($_SERVER['HTTP_DISABLEWPC']) && empty($_GET['disableWPC'])) {
            return [];
        }
        if (defined('WPC_TIER_ACTIVE') && class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'tierCacheOn') && wps_ic_url_key::tierCacheOn()) {
            return [];
        }
        return ['Cache-Control: no-store, private, max-age=0', 'Expires: ' . gmdate('D, d M Y H:i:s', 0) . ' GMT', 'X-LiteSpeed-Cache-Control: no-cache', 'Vary: DisableWPC'];
    }
}
if (!function_exists('wpc_off_door_no_store')) {

    function wpc_off_door_no_store()
    {
        $headers = wpc_off_door_cache_headers();
        if (!$headers) {
            return;
        }
        $GLOBALS['wpc_render_unshared'] = $GLOBALS['wpc_render_unshared'] ?? 'plugin-off';
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        if (function_exists('do_action')) {
            do_action('litespeed_control_set_nocache', 'wpc: plugin switched off for this request');
        }
        if (!headers_sent()) {
            foreach ($headers as $header) {
                header($header, stripos($header, 'Vary:') !== 0);
            }
        }
    }
}

if (!function_exists('wpc_plugin_boot_start') && is_readable(__DIR__ . '/wp-compress-boot.php')) {
    try {
        include_once __DIR__ . '/wp-compress-boot.php';
    } catch (\Throwable $wpcBootFileError) {
    }
}
if (defined('WPC_DECLARATIONS_ONLY') && WPC_DECLARATIONS_ONLY) {
    if (wpc_tier_override_from_request(false) === '' && function_exists('add_action')) {
        add_action('plugins_loaded', 'wpc_tier_override_from_request', 0);
    }
    if (is_readable(__DIR__ . '/addons/cache/wpc-shim.php')) {
        include __DIR__ . '/addons/cache/wpc-shim.php';
    }
    if (function_exists('wpc_host_standins')) {
        wpc_host_standins();
    }
    if (isset($_SERVER['HTTP_X_WPC_CACHE_WARM']) && !function_exists('wpc_warm_request')
        && is_readable(__DIR__ . '/addons/cache/wpc-fs.php')) {
        include_once __DIR__ . '/addons/cache/wpc-fs.php';
    }
    wpc_boot_warm_request_limits();
    return;
}

if (function_exists('add_filter')) {
    add_filter('cron_schedules', function ($schedules) {
        if (is_array($schedules) && !isset($schedules['wpc_v2_5min'])) {
            $schedules['wpc_v2_5min'] = ['interval' => 300, 'display' => 'Every 5 minutes (WPC v2)'];
        }
        return $schedules;
    });
}

if (!function_exists('wpc_plugin_boot_start')) {
    wpc_boot_warm_request_limits();
    wpc_plugin_tree_stand_down(['wp-compress-boot.php']);
    return;
}
if (!wpc_plugin_boot_start()) {
    wpc_plugin_tree_register_repair($GLOBALS['wpc_plugin_tree_incomplete']);
    return;
}

if (!empty($_SERVER['REQUEST_URI'])) {
    $wpc_req_uri = (string) $_SERVER['REQUEST_URI'];

    if (strpos($wpc_req_uri, '/wp-json/wpc/v2/bg_swap') !== false
        || strpos($wpc_req_uri, '/wp-json/wpc/v2/healthcheck') !== false
        || strpos($wpc_req_uri, 'rest_route=/wpc/v2/bg_swap') !== false
        || strpos($wpc_req_uri, 'rest_route=/wpc/v2/healthcheck') !== false
        || strpos($wpc_req_uri, 'rest_route=%2Fwpc%2Fv2%2Fbg_swap') !== false
        || strpos($wpc_req_uri, 'rest_route=%2Fwpc%2Fv2%2Fhealthcheck') !== false) {
        if (!defined('WPC_IS_BG_SWAP')) {
            define('WPC_IS_BG_SWAP', true);
        }
    }
    unset($wpc_req_uri);
}

if (!empty($_POST['action']) && is_string($_POST['action'])) {
    $wpc_ajax_action = $_POST['action'];

    if ($wpc_ajax_action === 'wps_ic_variant_count'
        || $wpc_ajax_action === 'wps_ic_media_library_heartbeat'
        || $wpc_ajax_action === 'wps_ic_bulkCompressHeartbeat'
        || $wpc_ajax_action === 'wps_ic_image_stats'
        || $wpc_ajax_action === 'wpc_ic_start_bulk_compress'
        || $wpc_ajax_action === 'wps_ic_compress_live') {
        if (!defined('WPC_IS_LIGHT_AJAX')) {
            define('WPC_IS_LIGHT_AJAX', true);
        }
    }
    unset($wpc_ajax_action);
}

$wpc_boot_error = null;
try {
    if (wpc_tier_override_from_request(false) === '' && function_exists('add_action')) {
        add_action('plugins_loaded', 'wpc_tier_override_from_request', 0);
    }

    include __DIR__ . '/addons/cache/wpc-shim.php';
    if (function_exists('wpc_host_standins')) {
        wpc_host_standins();
    }
    if (isset($_SERVER['HTTP_X_WPC_CACHE_WARM']) && !function_exists('wpc_warm_request')) {
        include_once __DIR__ . '/addons/cache/wpc-fs.php';
    }
    wpc_boot_warm_request_limits();
    if (!function_exists('wpc_plugin_dependencies_ready') || !wpc_plugin_dependencies_ready(__DIR__)) {
        $GLOBALS['wpc_plugin_dependency_failure'] = $GLOBALS['wpc_plugin_dependency_failure'] ?? 'addons/cache/wpc-shim.php';
        return;
    }

    $wpc_cron_lane = (defined('DOING_CRON') && DOING_CRON) || (defined('REST_REQUEST') && REST_REQUEST) || (defined('WP_CLI') && WP_CLI);
    if (!$wpc_cron_lane) {
        wpc_plugin_boot_ready('web');
    }
    wpc_vitals_early_answer();

    if (isset($_GET['wpc_script_graph'])) {
        include_once __DIR__ . '/classes/script_graph.class.php';
        wps_ic_script_graph::arm();
    }
    if (function_exists('add_action')) {
        add_action('send_headers', 'wpc_off_door_no_store', PHP_INT_MAX);
    }

    if (!isset($_SERVER['HTTP_DISABLEWPC']) && empty($_GET['disableWPC'])) {
        include __DIR__ . '/classes/cache-integrations.class.php';
        if ($wpc_cron_lane) {
            wpc_plugin_boot_ready('cron');
            include __DIR__ . '/wp-compress-cron.php';
        }
        if (defined('WP_CLI') && WP_CLI) {
            include __DIR__ . '/wp-compress-cli.php';
        }
    }

    if (wpc_plugin_boots_core()) {
        if (get_option('pause_wpcompress_plugin')) {
            add_action('admin_init', 'pause_wpcompress_plugin_deactivate_delete');
            if (is_admin() && !wp_doing_ajax()) {
                require_once ABSPATH . 'wp-includes/pluggable.php';
                wp_safe_redirect(admin_url('plugins.php'));
            }
        } else {
            $wpc_full_delete = get_option('pause_wpcompress_plugin_full_delete');
            if (!defined('WPC_CC_PLUGIN_FILE')) {
                define('WPC_CC_PLUGIN_FILE', __FILE__);
            }
            include_once __DIR__ . '/wp-compress-core.php';
            if ($wpc_full_delete) {
                add_action('admin_init', 'wpc_delete_and_remove_data');
            }
        }
    }
} catch (Throwable $caught) {
    $wpc_boot_error = $caught;
} finally {
    $wpc_booted = wpc_plugin_boot_finish($wpc_boot_error);
}

if ($wpc_booted && wpc_plugin_boots_core()) {
    function pause_wpcompress_plugin_deactivate_delete()
    {
        if (!function_exists('deactivate_plugins') || !function_exists('delete_plugins')) {
            require_once(ABSPATH . 'wp-admin/includes/plugin.php');
        }

        if (!defined('WPC_CC_PLUGIN_FILE')) {
            define('WPC_CC_PLUGIN_FILE', __FILE__);
        }
        if (!wpc_plugin_boot_load(['wp-compress-core.php'])) {
            return;
        }
        deactivate_plugins('wp-compress-image-optimizer/wp-compress.php');

        delete_plugins(['wp-compress-image-optimizer/wp-compress.php']);

        $active_plugins = get_option('active_plugins');
        $plugin_slug = 'wp-compress-image-optimizer/wp-compress.php';
        $key = array_search($plugin_slug, $active_plugins);
        if ($key !== false) {
            unset($active_plugins[$key]);
            update_option('active_plugins', $active_plugins);
        }

        delete_option('pause_wpcompress_plugin');
    }
}

<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: wp-compress.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.27
 */
/*
 * Plugin name: WP Compress – Instant Performance & Speed Optimization
 * Plugin URI: https://www.wpcompress.com
 * Author: WP Compress
 * Author URI: https://www.wpcompress.com
 * Version: 7.31.27
 * Description: Automatically compress and optimize images to shrink image file size, improve  times and boost SEO ranks - all without lifting a finger after setup.
 * Text Domain: wp-compress-image-optimizer
 * Domain Path: /languages
 */

if (!defined('WPC_PLUGIN_VERSION')) {
    define('WPC_PLUGIN_VERSION', '7.31.27');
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

    if (wpc_tier_override_from_request(false) === '' && function_exists('add_action')) {
        add_action('plugins_loaded', 'wpc_tier_override_from_request', 0);
    }
}

if (is_file(__DIR__ . '/addons/cache/wpc-shim.php')) {
    include __DIR__ . '/addons/cache/wpc-shim.php';
}
if (function_exists('wpc_host_standins')) {
    wpc_host_standins();
}

if (isset($_SERVER['HTTP_X_WPC_CACHE_WARM']) && !function_exists('wpc_warm_request') && @is_readable(__DIR__ . '/addons/cache/wpc-fs.php')) {
    include_once __DIR__ . '/addons/cache/wpc-fs.php';
}
if (function_exists('wpc_warm_request') && wpc_warm_request()) {
    if (function_exists('ignore_user_abort')) {
        @wpc_host_call('ignore_user_abort', true);
    }
    if (function_exists('set_time_limit')) {
        @wpc_host_call('set_time_limit', 60);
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

if (!function_exists('wpc_plugin_tree_missing_files')) {

    function wpc_plugin_tree_missing_files($fresh = false)
    {
        static $missing = null;
        if ($missing !== null && !$fresh) {
            return $missing;
        }
        if ($fresh) {
            clearstatcache();
        }
        $files = [
            'addons/bgLazy/bgLazy.class.php',
            'addons/cache/advancedCache.php',
            'addons/cache/beacon.php',
            'addons/cache/cacheHtml.php',
            'addons/cache/callbacks.php',
            'addons/cache/settings-save.php',
            'addons/cache/crit-leg-reopen.php',
            'addons/cache/gen-executor.php',
            'addons/cache/host-admission.php',
            'addons/cache/host-cache-purge.php',
            'addons/cache/host-capabilities.php',
            'addons/cache/host-io-capabilities.php',
            'addons/cache/html-br-land.php',
            'addons/cache/link-preset.php',
            'addons/cache/warm.php',
            'addons/cache/wpc-fs.php',
            'addons/cache/wpc-keep.php',
            'addons/cache/wpc-shim.php',
            'addons/cache/wpc-tls.php',
            'addons/cache/wpc-trace.php',
            'addons/cdn/atf-wire-clear.php',
            'addons/cdn/cdn-rewrite.php',
            'addons/cdn/corp-guard.php',
            'addons/cdn/csp-policy.php',
            'addons/cdn/css-url-zoneify.php',
            'addons/cdn/delivery-resolver.php',
            'addons/cdn/fast404-guard.php',
            'addons/cdn/img-lqip.php',
            'addons/cdn/modern-delivery.php',
            'addons/cdn/missing-family-faces.php',
            'addons/cdn/negotiated-delivery.php',
            'addons/cdn/render-pipeline.php',
            'addons/cdn/rewriteLogic.php',
            'addons/cdn/si-reserve.php',
            'addons/cf-sdk/cf-sdk.php',
            'addons/criticalCss/criticalCss-v2.php',
            'addons/criticalCss/criticalCss.php',
            'addons/criticalCss/css-lanes.php',
            'addons/debug/db-health.php',
            'addons/doctor/compartment.php',
            'addons/doctor/compartments/assets.php',
            'addons/doctor/compartments/cache.php',
            'addons/doctor/compartments/crit.php',
            'addons/doctor/compartments/logs.php',
            'addons/doctor/compartments/render.php',
            'addons/doctor/compartments/site.php',
            'addons/doctor/context.php',
            'addons/doctor/doctor.php',
            'addons/fonts/fonts.class.php',
            'addons/legacy/compress.php',
            'addons/legacy/restore-plan.php',
            'addons/minify/html.php',
            'addons/offloading/offloading.class.php',
            'addons/rail/rail.php',
            'addons/v2/origin-reach.php',
            'addons/v2/v2-bootstrap.php',
            'addons/v2/v2-callback.php',
            'addons/v2/v2-capabilities.php',
            'addons/v2/v2-client.php',
            'addons/v2/v2-cmd-census.php',
            'addons/v2/v2-concurrency.php',
            'addons/v2/v2-config-sync.php',
            'addons/v2/v2-customer-purge.php',
            'addons/v2/v2-delivery-verify.php',
            'addons/v2/v2-direct-entry.php',
            'addons/v2/v2-fast-404.php',
            'addons/v2/v2-html-cache-purge.php',
            'addons/v2/v2-inbound.php',
            'addons/v2/v2-journal.php',
            'addons/v2/v2-landed.php',
            'addons/v2/v2-lazy-cdn.php',
            'addons/v2/v2-lcp-health.php',
            'addons/v2/v2-lcp-nocache.php',
            'addons/v2/v2-level.php',
            'addons/v2/v2-local-trigger.php',
            'addons/v2/v2-natural-url-buffer.php',
            'addons/v2/v2-policy.php',
            'addons/v2/v2-pull-manifest.php',
            'addons/v2/v2-pull.php',
            'addons/v2/v2-recovery.php',
            'addons/v2/v2-rendered-width-beacon.php',
            'addons/v2/v2-report-stamp.php',
            'addons/v2/v2-rung-intercept.php',
            'addons/v2/v2-sd-activity.php',
            'addons/v2/v2-service.php',
            'addons/v2/v2-signed-header.php',
            'addons/v2/v2-sized-spool.php',
            'addons/v2/v2-sized-trigger.php',
            'addons/v2/v2-sse.php',
            'addons/v2/v2-store.php',
            'addons/v2/v2-telemetry.php',
            'addons/v2/v2-trigger-scanner.php',
            'addons/v2/v2-variant-identity.php',
            'addons/v2/v2-wake.php',
            'addons/vitals/vitals.php',
            'classes/ajax.class.php',
            'classes/amp.class.php',
            'classes/asset_version.class.php',
            'classes/atf_observation.class.php',
            'classes/branding.php',
            'classes/cache-integrations.class.php',
            'classes/cache.class.php',
            'classes/cf_rules.class.php',
            'classes/cname.class.php',
            'classes/combine_css.class.php',
            'classes/combine_js.class.php',
            'classes/comms.class.php',
            'classes/compress.class.php',
            'classes/config.class.php',
            'classes/connect.class.php',
            'classes/controller.class.php',
            'classes/crit_corpus.class.php',
            'classes/crit_snapshot.class.php',
            'classes/delay_v6_flags.php',
            'classes/delay_v7_atf.php',
            'classes/delay_v7_flags.php',
            'classes/enqueues.class.php',
            'classes/hero_land.class.php',
            'classes/htaccess.class.php',
            'classes/image_doctor.class.php',
            'classes/image_library.class.php',
            'classes/image_optimize.class.php',
            'classes/image_sizing.class.php',
            'classes/image_variants.class.php',
            'classes/integrations.class.php',
            'classes/jquery_dependency.class.php',
            'classes/js_delay.class.php',
            'classes/js_delay_v2.class.php',
            'classes/js_delay_v3.class.php',
            'classes/lazy_verdict.class.php',
            'classes/local.class.php',
            'classes/log.class.php',
            'classes/logger.class.php',
            'classes/mainwp.class.php',
            'classes/media_library_live.class.php',
            'classes/menu.class.php',
            'classes/modes.class.php',
            'classes/mu.class.php',
            'classes/notices.class.php',
            'classes/oEmbed.class.php',
            'classes/options.class.php',
            'classes/picture_wrap.class.php',
            'classes/plan.class.php',
            'classes/plan/evidence.php',
            'classes/plan/mask.php',
            'classes/plan/tag.php',
            'classes/plan/verb_attr.php',
            'classes/plan/verb_head.php',
            'classes/plan/verb_loader.php',
            'classes/plan/verb_u1.php',
            'classes/plan/verb_u2.php',
            'classes/plan/verb_u3.php',
            'classes/plan/verb_u7.php',
            'classes/plan/verb_u9.php',
            'classes/plan/verb_when.php',
            'classes/plan_dispatch.class.php',
            'classes/plan_envelope.class.php',
            'classes/plan_rules.class.php',
            'classes/plan_store.class.php',
            'classes/preload_warmup.class.php',
            'classes/queue.class.php',
            'classes/remote_restore.class.php',
            'classes/requests.class.php',
            'classes/script_graph.class.php',
            'classes/self_update.class.php',
            'classes/speculation_rules.class.php',
            'classes/stats.class.php',
            'classes/templates.class.php',
            'classes/upgrader.class.php',
            'classes/users.class.php',
            'classes/visitor_mode.class.php',
            'debug.php',
            'defines.php',
            'integrations/elementor.php',
            'integrations/themes/theme.integrations.php',
            'traits/agency.php',
            'traits/excludes.php',
            'traits/url_key.php',
            'wp-compress-cli.php',
            'wp-compress-core.php',
            'wp-compress-cron.php',
        ];
        $missing = [];
        foreach ($files as $file) {
            if (!is_readable(__DIR__ . '/' . $file)) {
                $missing[] = $file;
            }
        }
        return $missing;
    }
}
if (!function_exists('wpc_plugin_tree_incomplete_notice')) {
    function wpc_plugin_tree_incomplete_notice(array $missing)
    {
        if (is_readable(__DIR__ . '/classes/branding.php')) {
            require_once __DIR__ . '/classes/branding.php';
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
if (!function_exists('wpc_plugin_tree_stand_down')) {

    function wpc_plugin_tree_stand_down(array $missing)
    {
        if (!function_exists('wpcUninstall')) {
            function wpcUninstall()
            {
            }
        }
        if (!empty($GLOBALS['wpc_plugin_dependency_failure']) || (function_exists('is_admin') && is_admin())) {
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
if (!function_exists('wpc_plugin_boot_files_ready')) {
    function wpc_plugin_boot_files_ready()
    {
        foreach (['wp-compress-core.php', 'wp-compress-cron.php', 'wp-compress-cli.php', 'defines.php', 'debug.php', 'classes/branding.php', 'classes/cache-integrations.class.php', 'addons/v2/v2-bootstrap.php'] as $file) {
            clearstatcache(true, __DIR__ . '/' . $file);
            if (!is_readable(__DIR__ . '/' . $file)) {
                return false;
            }
        }
        return true;
    }
}
if (!function_exists('wpc_plugin_tree_torn_during_boot')) {
    function wpc_plugin_tree_torn_during_boot($error)
    {
        $missing = wpc_plugin_tree_missing_files(true);
        if ($missing === []) {
            return false;
        }
        $GLOBALS['wpc_plugin_tree_boot_error'] = $error instanceof Throwable ? $error->getMessage() : '';
        wpc_plugin_tree_stand_down($missing);
        return true;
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
        if (!wpc_plugin_boots_core() || !is_readable(__DIR__ . '/addons/vitals/v.php') || wpc_plugin_tree_missing_files()) {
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

if (defined('WPC_DECLARATIONS_ONLY') && WPC_DECLARATIONS_ONLY) {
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

wpc_vitals_early_answer();

if (function_exists('add_filter')) {
    add_filter('cron_schedules', function ($schedules) {
        if (is_array($schedules) && !isset($schedules['wpc_v2_5min'])) {
            $schedules['wpc_v2_5min'] = ['interval' => 300, 'display' => 'Every 5 minutes (WPC v2)'];
        }
        return $schedules;
    });
}

if ($wpc_missing_files = wpc_plugin_tree_missing_files()) {
    wpc_plugin_tree_stand_down($wpc_missing_files);
    return;
}

if (!function_exists('wpc_plugin_dependencies_ready') || !wpc_plugin_dependencies_ready(__DIR__)) {
    if (empty($GLOBALS['wpc_plugin_dependency_failure']) && function_exists('wpc_plugin_tree_stand_down')) {
        $GLOBALS['wpc_plugin_dependency_failure'] = 'addons/cache/wpc-shim.php';
        wpc_plugin_tree_stand_down(['addons/cache/wpc-shim.php']);
    }
    return;
}

if (isset($_GET['wpc_script_graph'])) {
    require_once __DIR__ . '/classes/script_graph.class.php';
    wps_ic_script_graph::arm();
}

if (function_exists('add_action')) {
    add_action('send_headers', 'wpc_off_door_no_store', PHP_INT_MAX);
}

if (!isset($_SERVER['HTTP_DISABLEWPC']) && empty($_GET['disableWPC'])){
    if (!wpc_plugin_boot_files_ready()) { return; }
    include __DIR__ . '/classes/cache-integrations.class.php';
}

if ((!isset($_SERVER['HTTP_DISABLEWPC']) && empty($_GET['disableWPC']) && ((defined('DOING_CRON') && DOING_CRON) || (defined('REST_REQUEST') && REST_REQUEST) || (defined('WP_CLI') && WP_CLI)))) {

    if (!wpc_plugin_boot_files_ready()) { return; }
    include __DIR__ . '/wp-compress-cron.php';
}

if (defined('WP_CLI') && WP_CLI && !isset($_SERVER['HTTP_DISABLEWPC']) && empty($_GET['disableWPC'])) {
    if (!wpc_plugin_boot_files_ready()) { return; }
    include __DIR__ . '/wp-compress-cli.php';
}

if (wpc_plugin_boots_core()) {

    if (get_option('pause_wpcompress_plugin')) {
        add_action('admin_init', 'pause_wpcompress_plugin_deactivate_delete');
        if (is_admin() && !wp_doing_ajax()) {
            require_once(ABSPATH . 'wp-includes/pluggable.php');
            wp_safe_redirect(admin_url('plugins.php'));
        }
    } else if (get_option('pause_wpcompress_plugin_full_delete')) {
        define('WPC_CC_PLUGIN_FILE', __FILE__);
        if (!wpc_plugin_boot_files_ready()) { return; }
        try {
            include_once __DIR__ . '/wp-compress-core.php';
        } catch (Error $wpcBootError) {
            if (!wpc_plugin_tree_torn_during_boot($wpcBootError)) {
                throw $wpcBootError;
            }
            return;
        }
        add_action('admin_init', 'wpc_delete_and_remove_data');
    } else {
        define('WPC_CC_PLUGIN_FILE', __FILE__);
        if (!wpc_plugin_boot_files_ready()) { return; }
        try {
            include_once __DIR__ . '/wp-compress-core.php';
        } catch (Error $wpcBootError) {
            if (!wpc_plugin_tree_torn_during_boot($wpcBootError)) {
                throw $wpcBootError;
            }
            return;
        }
    }

    function pause_wpcompress_plugin_deactivate_delete()
    {
        if (!function_exists('deactivate_plugins') || !function_exists('delete_plugins')) {
            require_once(ABSPATH . 'wp-admin/includes/plugin.php');
        }

        define('WPC_CC_PLUGIN_FILE', __FILE__);
        if (!wpc_plugin_boot_files_ready()) { return; }
        include_once __DIR__ . '/wp-compress-core.php';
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

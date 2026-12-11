<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: wp-compress-cron.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
include __DIR__ . '/addons/cache/wpc-shim.php';
if (!function_exists('wpc_plugin_dependencies_ready') || !wpc_plugin_dependencies_ready(__DIR__)) {
    if (empty($GLOBALS['wpc_plugin_dependency_failure']) && function_exists('wpc_plugin_tree_stand_down')) {
        $GLOBALS['wpc_plugin_dependency_failure'] = 'addons/cache/wpc-shim.php';
        wpc_plugin_tree_stand_down(['addons/cache/wpc-shim.php']);
    }
    return;
}

include __DIR__ . '/debug.php';
include_once __DIR__ . '/classes/branding.php';
include_once __DIR__ . '/defines.php';
include_once __DIR__ . '/addons/v2/v2-fast-404.php';
if (is_file(__DIR__ . '/addons/cache/wpc-tls.php')) {
    include_once __DIR__ . '/addons/cache/wpc-tls.php';
}

if (!function_exists('wpc_service_sslverify')) {
    function wpc_service_sslverify($url = '')
    {
        return (bool) apply_filters('wpc_service_sslverify', true, (string) $url);
    }
}

include_once __DIR__ . '/addons/cdn/delivery-resolver.php';

include_once __DIR__ . '/addons/cache/warm.php';
if (function_exists('wpc_wf_residue_sweep')) {
    add_action('wp_loaded', 'wpc_wf_residue_sweep', 20);
}
include_once __DIR__ . '/addons/rail/rail.php';
include_once __DIR__ . '/addons/vitals/vitals.php';

include_once __DIR__ . '/addons/cache/beacon.php';
include_once __DIR__ . '/addons/cache/host-cache-purge.php';
include_once __DIR__ . '/addons/cache/crit-leg-reopen.php';

include_once __DIR__ . '/addons/cache/link-preset.php';

if (!function_exists('wpc_cron_lane_load_core')) {

    function wpc_cron_lane_load_core()
    {
        if (!empty($GLOBALS['wpc_plugin_tree_incomplete'])) {
            return false;
        }
        if (class_exists('wps_ic', false)) {
            return true;
        }
        if (!defined('WPC_DECLARATIONS_ONLY')) {
            define('WPC_DECLARATIONS_ONLY', true);
        }
        if (!defined('WPC_CC_PLUGIN_FILE')) {
            define('WPC_CC_PLUGIN_FILE', __DIR__ . '/wp-compress.php');
        }
        if (function_exists('wpc_plugin_boot_load')) {
            return wpc_plugin_boot_load(['wp-compress-core.php']);
        }
        if (is_readable(__DIR__ . '/wp-compress-core.php')) {
            include_once __DIR__ . '/wp-compress-core.php';
        }
        return class_exists('wps_ic', false);
    }
}

foreach ([
    'wpc_v2_pull_cron', 'wpc_v2_wake_crit_cron', 'wpc_szt_drain79', 'wpc_landed_purge_drain88', 'wpc_landed_pages_drain26', 'wpc_policy23_resync', 'wpc_policy23_poll', 'wpc_policy23_materialize',
    'wpc_v2_variant_forget23', 'wpc_twin_floor_run', 'wpc_variant_identity_sweep', 'wpc_variant_identity_purge', 'wpc_variant_identity_quarantine', 'wpc_v2_journal_drain_cron',
    'wpc_v2_deferred_config_sync', 'wpc_zone_ready_probe', 'wpc_used_css_zoneify_resume', 'wpc_origin_reach_act', 'wpc_origin_reach_verify', 'wpc_plan_purge_drain', 'wpc_plan_signal_pull',
    'wpc_cf_audit', 'wpc_cf_rules_converge', 'wpc_cf_devkey_edge', 'wpc_critmode_purge',
    'wpc_upgrade_remote_lane', 'wpc_ladder_gen_cron', 'wpc_regen_sweep12', 'wpc_regen_thumbs', 'wpc_sweep_stale_backfill_locks',
    'wpc_critmode_purge',
    'wpc_v2_clock_check', 'wpc_v2_signed_header_refresh', 'wpc_crit_wipe_remote_run',
    'wpc_v2_postupdate_purge', 'wpc_v2_cdn_liveness_cron', 'wpc_autopurge_sweep', 'wpc_natural_converge_hook', 'wpc_pointer_sweep_purge', 'wpc_sd_restore_release', 'wpc_v2_master_protected_release',
] as $wpc_cron_lane_hook) {
    add_action($wpc_cron_lane_hook, 'wpc_cron_lane_load_core', 1);
}
unset($wpc_cron_lane_hook);

add_action('wpc_quota_status_refresh', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (class_exists('wps_ic', false)) {
        wps_ic::checkQuotaStatusRefresh();
    }
});

add_action('wpc_account_status_refresh', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (function_exists('wpc_account_status_refresh_run')) {
        wpc_account_status_refresh_run();
    }
});

add_action('wpc_apiv3_reconnect', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (function_exists('wpc_apiv3_reconnect_run')) {
        wpc_apiv3_reconnect_run();
    }
});

add_action('wpc_delivery_verify_run', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (function_exists('wpc_dv_cron')) {
        wpc_dv_cron();
    }
});

add_action('wpc_legacy_upgrade_lane', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    class_exists('wps_ic_upgrader');
}, 1);

add_action('wpc_update_hash_retry922', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (class_exists('wps_ic_cache', false)) {
        wps_ic_cache::updateCSSHash();
        wps_ic_cache::purgeCDNUpdate();
    }
});

add_action('wpc_purge_legacy_dated_copies', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (class_exists('wps_ic_cache_integrations', false)) {
        wps_ic_cache_integrations::runLegacyDatedCopyMigration();
    }
});

add_action('wpc_tpl_purge_all312_ev', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (class_exists('wps_ic_cache', false) && wps_ic_cache::purgeHooksArmed()) {
        wps_ic_cache::wpc_purge_all_on_template_change_event();
    }
});

add_action('wpc_static_serve_reprobe', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (!class_exists('wps_ic_htaccess', false) && is_readable(__DIR__ . '/classes/htaccess.class.php')) {
        include_once __DIR__ . '/classes/htaccess.class.php';
    }
    if (class_exists('wps_ic_htaccess', false)) {
        (new wps_ic_htaccess())->reprobeStaticServe();
    }
});

add_action('wpc_reoptimize_edited_image_event', function ($attachment_id) {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (class_exists('wps_local_compress', false)) {
        (new wps_local_compress())->wpc_run_edited_reoptimize($attachment_id);
    }
}, 10, 1);

add_action('runCronPreload', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (class_exists('wps_ic_preload_warmup', false) && wps_ic_preload_warmup::cronPreloadArmed()) {
        (new wps_ic_preload_warmup())->startOptimizationsCron();
    }
});

add_action('wpc_bulk_drain_cron', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (class_exists('wps_ic_ajax')) {
        wps_ic_ajax::wpc_bulk_drain_cron_run();
    }
});

add_action('wpc_compress_queue_cron', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (class_exists('wps_local_compress')) {
        wps_local_compress::queue_cron_run();
    }
});

add_action('wpc_delay_sidecar_trim_hook', function () {
    if (!class_exists('wps_ic_js_delay_v2', false)) {
        include_once __DIR__ . '/classes/js_delay_v2.class.php';
    }
    if (!class_exists('wps_ic_js_delay_v3', false)) {
        include_once __DIR__ . '/classes/js_delay_v3.class.php';
    }
    if (class_exists('wps_ic_js_delay_v3', false)) {
        wps_ic_js_delay_v3::wpc_registry_sidecar_trim();
    }
});

add_action('wpc_user_folder_sweep_hook', function () {
    if (function_exists('wpc_user_folder_sweep')) {
        wpc_user_folder_sweep();
    }
});

add_action('wpc_kicklocks_sweep_hook', function () {
    if (function_exists('wpc_kicklocks_sweep')) {
        wpc_kicklocks_sweep();
    }
});

add_action('wpc_state_sweep_hook', function () {
    if (function_exists('wpc_state_sweep')) {
        wpc_state_sweep();
    }
});

add_action('wpc_report_effects_sweep_hook', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (!class_exists('wps_ic_js_delay_v2', false)) {
        include_once __DIR__ . '/classes/js_delay_v2.class.php';
    }
    if (!class_exists('wps_ic_js_delay_v3', false)) {
        include_once __DIR__ . '/classes/js_delay_v3.class.php';
    }
    if (function_exists('wpc_report_effects_sweep')) {
        wpc_report_effects_sweep();
    }
});

add_action('wpc_psi_dispatch_due', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (function_exists('wpc_psi_dispatch_due')) {
        wpc_psi_dispatch_due();
    }
});

add_action('wpc_psi_poll', function ($urlKey, $uuid) {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (function_exists('wpc_psi_poll_run')) {
        wpc_psi_poll_run($urlKey, $uuid);
    }
}, 10, 2);

add_action('wpc_hero_land_scan', function ($key) {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (class_exists('wps_ic_hero_land')) {
        wps_ic_hero_land::scan($key);
    }
}, 10, 1);

add_action('wpc_hero_land_arm_walk', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (class_exists('wps_ic_hero_land')) {
        wps_ic_hero_land::armWalk();
    }
});

add_action('wpc_hero_land_tick', function ($id, $file, $phase) {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (class_exists('wps_ic_hero_land')) {
        wps_ic_hero_land::tick($id, $file, $phase);
    }
}, 10, 3);

add_action('wpc_si_reserve_drain', function () {
    if (!wpc_cron_lane_load_core()) {
        return;
    }
    if (class_exists('wps_ic_si_reserve')) {
        wps_ic_si_reserve::drain();
    }
});

add_filter('cron_schedules', function ($schedules) {
    if (!isset($schedules['wpc_v2_5min'])) {
        $schedules['wpc_v2_5min'] = ['interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'Every 5 minutes (WPC v2)'];
    }
    return $schedules;
});

class wps_ic_cron
{

    public $cache;

    public function __construct()
    {
        include_once __DIR__ . '/classes/cache-integrations.class.php';
        include_once __DIR__ . '/classes/cache.class.php';
        include_once __DIR__ . '/classes/requests.class.php';
        include_once __DIR__ . '/classes/preload_warmup.class.php';
        include_once __DIR__ . '/addons/cf-sdk/cf-sdk.php';
        include_once __DIR__ . '/addons/cache/cacheHtml.php';
        include_once __DIR__ . '/traits/url_key.php';

        $this->cache = new wps_ic_cache();
        $this->cache->init();

        if (!empty($_GET['runPurge'])) {
            $authorize = function () {
                if (wpc_front_key_matches(wpc_front_key('key'))) {
                    update_option('wpc_runpurge_at', time(), false);
                    add_action('plugins_loaded', [$this, 'purgeCache']);
                }
            };
            if (function_exists('wp_salt')) {
                $authorize();
            } else {
                add_action('plugins_loaded', $authorize, 0);
            }
        }

        add_action('transition_post_status', [$this->cache, 'purge_cache_on_post_changes'], 10, 3);

        add_action('wps_ic_scheduled_purge_hook', [$this, 'purgeCache']);

        add_action('save_post', [$this, 'purgeCacheDeferred']);
        $purge_rules = get_option('wps_ic_purge_rules');
        $date = null;
        if ($purge_rules && !empty($purge_rules['scheduled'])) {
            try {
                $date = new DateTime('today ' . $purge_rules['scheduled'], wp_timezone());
            } catch (\Throwable $e) {
                $date = null;
            }
        }
        if ($date) {

            $timestamp = $date->getTimestamp();
            if ($timestamp <= time()) {
                $timestamp += DAY_IN_SECONDS;
            }
            $nextRun = (int) wp_next_scheduled('wps_ic_scheduled_purge_hook');
            $keepSchedule = false;
            if ($nextRun > time()) {
                try {
                    $nextRunTime = (new DateTime('@' . $nextRun))->setTimezone(wp_timezone())->format('H:i');
                    $keepSchedule = ($nextRunTime === $date->format('H:i'));
                } catch (\Throwable $e) {
                }
            }
            if (!$keepSchedule) {
                wp_clear_scheduled_hook('wps_ic_scheduled_purge_hook');
                wp_schedule_event($timestamp, 'daily', 'wps_ic_scheduled_purge_hook');
            }
        } elseif (wp_next_scheduled('wps_ic_scheduled_purge_hook')) {
            wp_clear_scheduled_hook('wps_ic_scheduled_purge_hook');
        }

        add_action('wps_ic_check_key_hook', [$this, 'checkKey']);
        if (!wp_next_scheduled('wps_ic_check_key_hook')) {
            wp_schedule_event(time(), 'daily', 'wps_ic_check_key_hook');
        }

        if (!wp_next_scheduled('wpc_delay_sidecar_trim_hook')) {
            wp_schedule_event(time() + 600, 'daily', 'wpc_delay_sidecar_trim_hook');
        }

        if (!wp_next_scheduled('wpc_report_effects_sweep_hook')) {
            wp_schedule_event(time() + 1200, 'daily', 'wpc_report_effects_sweep_hook');
        }

        if (!wp_next_scheduled('wpc_user_folder_sweep_hook')) {
            wp_schedule_event(time() + 900, 'daily', 'wpc_user_folder_sweep_hook');
        }

        if (!wp_next_scheduled('wpc_kicklocks_sweep_hook')) {
            wp_schedule_event(time() + 1500, 'daily', 'wpc_kicklocks_sweep_hook');
        }

        if (!wp_next_scheduled('wpc_state_sweep_hook')) {
            wp_schedule_event(time() + 1800, 'daily', 'wpc_state_sweep_hook');
        }

        add_action('wpc_natural_converge_hook', [$this, 'naturalConverge']);
        if (!wp_next_scheduled('wpc_natural_converge_hook')) {
            wp_schedule_event(time(), 'hourly', 'wpc_natural_converge_hook');
        }

        add_action('et_core_page_resource_auto_clear', [$this, 'purgeCache']);
    }

    public function naturalConverge()
    {
        if (!apply_filters('wpc_natural_converge_cron', true)) { return; }
        if (!function_exists('wpc_v2_asset_mime_probe_run')) { return; }

        if ((string) get_option('wpc_v2_cf_asset_mime_ok', '') === '1') { return; }
        $settings = get_option(WPS_IC_SETTINGS);
        if (!is_array($settings) || empty($settings['live-cdn']) || (string) $settings['live-cdn'] !== '1') { return; }
        if (function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed()) { return; }
        $proven = wpc_v2_asset_mime_probe_run();

        if ($proven && class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
            wps_ic_cache::removeHtmlCacheFiles('all');
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('natural-converged', '', '', ['src' => 'cron']);
            }
        }
    }

    public function wpc_purgeCF($return = false)
    {
        $cfSettings = get_option(WPS_IC_CF);

        $zone = $cfSettings['zone'];
        $cfapi = new WPC_CloudflareAPI($cfSettings['token']);
        if ($cfapi) {
            $cfapi->purgeSiteHosts($zone);
        }

        if ($return) {
            return true;
        } else {
            wp_send_json_success();
        }
    }

    public function purgeCacheDeferred()
    {
        static $armed = false;
        if ($armed) {
            return;
        }
        $armed = true;
        if (!function_exists('apply_filters') || !apply_filters('wpc_save_purge_defer', true)) {
            $this->purgeCache();
            return;
        }
        $self = $this;
        add_action('shutdown', function () use ($self) {
            if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) {
                wpc_finish_request();
            }
            if (function_exists('ignore_user_abort')) {
                @wpc_host_call('ignore_user_abort', true);
            }
            if (function_exists('set_time_limit')) {
                @wpc_host_call('set_time_limit', 60);
            }
            $self->purgeCache();
        }, PHP_INT_MAX - 1);
    }

    public function purgeCache()
    {
        $options = get_option(WPS_IC_OPTIONS);

        if (empty($options['api_key'])) {
            if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
                wp_send_json_error('API Key empty!');
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('purge-skipped-no-key', '', '', ['src' => 'cron']);
            }
            return;
        }

        delete_transient('wps_ic_css_cache');
        delete_option('wps_ic_modified_css_cache');
        delete_option('wps_ic_css_combined_cache');

        $cache = new wps_ic_cache_integrations();
        $cache::purgeAll(false, true, false, false);

        $cache::purgeCombinedFiles();

        set_transient('wps_ic_purging_cdn', 'true', 30);

        if (defined('LSCWP_V')) {
            do_action('litespeed_purge_all');
        }

        if (defined('WPHB_VERSION')) {
            do_action('wphb_clear_page_cache');
        }

        $this->cache::removeHtmlCacheFiles('all', '', '', 'soft'); 
        $warmup_class = new wps_ic_preload_warmup();
        $warmup_class->cacheLocally('home');

        delete_transient('wps_ic_purging_cdn');
    }

    public function checkKey()
    {
        $options = get_option(WPS_IC_OPTIONS);

        $url = 'https://apiv3.wpcompress.com/api/site/credits';

        $apikey         = (is_array($options) && isset($options['api_key'])) ? $options['api_key'] : '';
        if ($apikey === '') {
            return;
        }
        $plugin_version = defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '';
        $call = wpc_tls_request('wp_remote_get', $url, ['timeout' => 30, 'sslverify' => wpc_service_sslverify($url), 'user-agent' => WPS_IC_API_USERAGENT, 'headers' => ['apikey' => $apikey, 'plugin-version' => $plugin_version]]);

        if (wp_remote_retrieve_response_code($call) == 401) {
            wpc_key_rejected_receipt('daily-key-check', $call);
        }
    }

}

$WPSIC_CRON = new wps_ic_cron();

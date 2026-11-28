<?php


if (!defined('ABSPATH')) {
    exit;
}


// The settings -> level map lives with the level reader (wpc_v2_level()).
require_once __DIR__ . '/v2-level.php';


if (!function_exists('wpc_v2_local_image_config')) {
    function wpc_v2_local_image_config()
    {
        $settings = get_option(WPS_IC_SETTINGS);
        if (!is_array($settings)) {
            $settings = [];
        }

        $quality = wpc_v2_local_quality();

        $max_width = (int) ($settings['maxWidth'] ?? 0);
        if ($max_width <= 0) {
            $max_width = 2560;
        }

        return [
            'local_quality'   => $quality,
            'local_max_width' => $max_width,
        ];
    }
}

if (!function_exists('wpc_v2_cdn_off_state')) {
    function wpc_v2_cdn_off_state()
    {
        $why = '';
        if (function_exists('wpc_cdn_active')) {
            $active = wpc_cdn_active(null, true);
            $why    = (is_array($active) && isset($active['why'])) ? (string) $active['why'] : '';
        }
        $preset = defined('WPS_IC_PRESET') ? (string) get_option(WPS_IC_PRESET, '') : '';
        if ($why === 'live-cdn-off' && class_exists('wps_ic_plan') && wps_ic_plan::is_lite()) {
            $preset = 'lite';
        }
        return ['cdn_why' => $why, 'preset' => $preset];
    }
}

if (!function_exists('wpc_v2_image_config_signature')) {
    function wpc_v2_image_config_signature(array $cfg, array $del)
    {
        return $cfg['local_quality'] . '|' . $cfg['local_max_width']
            . '|' . $del['delivery_mode'] . '|' . $del['host_lock_mode'] . '|' . $del['host_lock_allow']
            . ($del['redirect_target'] === 'origin' ? '|origin' : '')
            . '|ng:' . $del['nextgen'] . '|img:' . ($del['images_on'] ? '1' : '0')
            . '|why:' . $del['cdn_why'] . '|preset:' . $del['preset']
            . '|wv:' . ($del['writes_variants'] ? '1' : '0') . '|tier:' . $del['tier'] . '|lzf:' . $del['lzf'] . '|cname:' . $del['cname'];
    }
}

if (!function_exists('wpc_v2_delivery_config')) {

    function wpc_v2_delivery_config()
    {
        $settings = get_option(WPS_IC_SETTINGS);
        if (!is_array($settings)) {
            $settings = [];
        }

        $natural = (class_exists('WPC_Negotiated_Delivery')
            && method_exists('WPC_Negotiated_Delivery', 'emission_ready')
            && WPC_Negotiated_Delivery::emission_ready());

        $hl_mode = isset($settings['host_lock_mode']) ? sanitize_key((string) $settings['host_lock_mode']) : 'off';
        if (!in_array($hl_mode, ['off', 'lock', 'allow'], true)) {
            $hl_mode = 'off';
        }
        $hl_allow = isset($settings['host_lock_allow']) ? sanitize_text_field((string) $settings['host_lock_allow']) : '';


        $edge_origin = !empty($settings['wpc_edge_origin_bytes']) && (string) $settings['wpc_edge_origin_bytes'] === '1';
        $has_zone    = function_exists('get_option')
                       && (!empty(get_option('ic_cdn_zone_name')) || !empty(get_option('ic_custom_cname')));
        $redirect_target = ($edge_origin && $has_zone) ? 'origin' : 'samehost';


        $nextgen = isset($settings['wpc_nextgen']) ? (string) $settings['wpc_nextgen'] : 'auto';
        if (!in_array($nextgen, ['auto', 'webp', 'off'], true)) $nextgen = 'auto';
        if (class_exists('WPC_Delivery_Resolver') && method_exists('WPC_Delivery_Resolver', 'cohort_mode')) {
            $cohort_nextgen = WPC_Delivery_Resolver::cohort_mode($settings);
            if ($cohort_nextgen !== '') $nextgen = $cohort_nextgen;
        }
        $images_on = !class_exists('WPC_Negotiated_Delivery')
            || !method_exists('WPC_Negotiated_Delivery', 'cdn_images_enabled')
            || WPC_Negotiated_Delivery::cdn_images_enabled($settings);
        $tier = '';
        if (class_exists('WPC_Delivery_Resolver') && method_exists('WPC_Delivery_Resolver', 'resolve_verbose')) {
            $rv_dc = WPC_Delivery_Resolver::resolve_verbose();
            $tier  = isset($rv_dc['tier_name']) ? (string) $rv_dc['tier_name'] : '';
        }
        if (!empty($_SERVER['HTTP_CF_RAY']) || !empty($_SERVER['HTTP_CF_VISITOR'])) {
            update_option('wpc_v2_cf_seen_ts', time(), false);
        }
        $cf_seen_ts  = (int) get_option('wpc_v2_cf_seen_ts', 0);
        $cf_detected = $cf_seen_ts > 0 && (time() - $cf_seen_ts) < 7 * DAY_IN_SECONDS;


        $hints = wpc_v2_compute_probe_hints();


        $cfc = defined('WPS_IC_CF_CNAME') ? trim((string) get_option(WPS_IC_CF_CNAME)) : '';
        $cfs = defined('WPS_IC_CF') ? get_option(WPS_IC_CF) : false;
        if ($cfc !== '' && is_array($cfs) && !empty($cfs['settings']['cdn'])) {
            $cname = $cfc;                                   // CF-delivered → the real CF emit host
        } else {
            $cname = trim((string) get_option('ic_custom_cname'));
        }


        $cdn_off = wpc_v2_cdn_off_state();

        $opt_mode = function_exists('wpc_get_optimization_mode') ? (string) wpc_get_optimization_mode()
            : (function_exists('get_option') ? (string) get_option('wpc_optimization_mode', '') : '');
        $writes_variants = in_array($opt_mode, ['lazy_cdn', 'local'], true);

        // No site_url: the registered address is written once, by keys at connect. A database
        // copy on chop.lan sent its own and re-targeted the live zone's origin (ticket 12238).
        return [
            'cname'           => $cname,
            'delivery_mode'   => $natural ? 'natural_url' : 'transform_url',
            'writes_variants' => $writes_variants,
            'host_lock_mode'  => $hl_mode,
            'host_lock_allow' => $hl_allow,
            'redirect_target' => $redirect_target,
            'nextgen'         => $nextgen,
            'tier'            => $tier,
            'images_on'       => (bool) $images_on,  // Images tile master switch (intent)
            'cdn_why'         => $cdn_off['cdn_why'],
            'preset'          => $cdn_off['preset'],
            'cf_detected'     => (bool) $cf_detected, // CF-fronted (sticky 7d)
            'srcx'            => $hints['srcx'],
            'wpsz'            => $hints['wpsz'],
            'lzf'             => $hints['lzf'],
        ];
    }
}

if (!function_exists('wpc_v2_compute_probe_hints')) {
    /**
     * Returns ['srcx'=>csv, 'wpsz'=>csv, 'lzf'=>csv]. Zero scanning — every value is a
     * known config/registration fact. Filterable so a non-standard-storage host can override.
     * (Empty srcx is allowed and meaningful — see below.)
     */
    function wpc_v2_compute_probe_hints()
    {


        $widths = [];
        if (function_exists('wp_get_registered_image_subsizes')) {
            foreach ((array) wp_get_registered_image_subsizes() as $sz) {
                if (!empty($sz['width'])) $widths[] = (int) $sz['width'];
            }
        } elseif (function_exists('get_intermediate_image_sizes')) {
            // Pre-5.3 fallback — derive widths from the global size table.
            global $_wp_additional_image_sizes;
            foreach ((array) get_intermediate_image_sizes() as $name) {
                $w = (int) get_option($name . '_size_w');
                if ($w <= 0 && isset($_wp_additional_image_sizes[$name]['width'])) {
                    $w = (int) $_wp_additional_image_sizes[$name]['width'];
                }
                if ($w > 0) $widths[] = $w;
            }
        }
        $widths = array_values(array_unique(array_filter($widths)));
        sort($widths, SORT_NUMERIC);


        $srcx = 'jpg,png';
        if (function_exists('wp_get_upload_dir') && function_exists('home_url')) {
            $ud = wp_get_upload_dir();
            $up_host  = !empty($ud['baseurl']) ? wp_parse_url($ud['baseurl'], PHP_URL_HOST) : '';
            $org_host = wp_parse_url(home_url(), PHP_URL_HOST);
            if ($up_host && $org_host && strcasecmp($up_host, $org_host) !== 0) {
                $srcx = '';
            }
        }


        $set = function_exists('get_option') && defined('WPS_IC_SETTINGS') ? get_option(WPS_IC_SETTINGS) : [];
        $set = is_array($set) ? $set : [];
        $lzf = [];
        $formats_on = (string) get_option('wpc_envelope_formats_v2', '1') === '1';
        $images_on  = class_exists('WPC_Negotiated_Delivery') && WPC_Negotiated_Delivery::cdn_images_enabled($set);
        if ($formats_on && $images_on) {
            $bar_w_lzf = class_exists('WPC_Delivery_Resolver') && WPC_Delivery_Resolver::format_barred('webp', $set);
            $bar_a_lzf = class_exists('WPC_Delivery_Resolver') && WPC_Delivery_Resolver::format_barred('avif', $set);
            if (!$bar_w_lzf) $lzf[] = 'webp';

            $ceiling = '';
            if (class_exists('WPC_Delivery_Resolver') && method_exists('WPC_Delivery_Resolver', 'effective_ceiling')) {
                $ceiling = (string) WPC_Delivery_Resolver::effective_ceiling($set);
            }
            if ($ceiling !== 'webp' && !$bar_a_lzf) $lzf[] = 'avif';
        }
        $lzf = array_values(array_unique($lzf));

        $out = [
            'srcx' => (string) $srcx,
            'wpsz' => implode(',', $widths),
            'lzf'  => implode(',', $lzf),
        ];
        $out = (array) apply_filters('wpc_v2_probe_hints', $out, $set);


        $srcx_cap = (int) apply_filters('wpc_v2_srcx_cap', 32);
        if (isset($out['srcx']) && strlen((string) $out['srcx']) > $srcx_cap) {
            $out['srcx'] = '';
        }
        return $out;
    }
}

if (!function_exists('wpc_v2_upload_base_paths')) {

    function wpc_v2_upload_base_paths()
    {
        $paths = [];
        if (function_exists('wp_get_upload_dir')) {
            $ud = wp_get_upload_dir();
            $baseurl = (is_array($ud) && !empty($ud['baseurl'])) ? (string) $ud['baseurl'] : '';
            if ($baseurl !== '' && function_exists('wp_parse_url')) {
                $p = (string) wp_parse_url($baseurl, PHP_URL_PATH);
                if ($p !== '') $paths[] = '/' . trim($p, '/');
            }
        }
        $paths[] = '/wp-content/uploads';
        $paths[] = '/storage';
        $paths = array_values(array_unique(array_filter($paths)));
        return (array) apply_filters('wpc_v2_upload_paths', $paths);
    }
}


if (!function_exists('wpc_v2_detect_host')) {
    function wpc_v2_detect_host()
    {
        if (class_exists('WpeCommon')) return 'wpengine';
        if (isset($GLOBALS['kinsta_cache'])) return 'kinsta';
        if (defined('FLYWHEEL_CONFIG_DIR')) return 'flywheel';
        if (function_exists('pantheon_wp_clear_edge_all')) return 'pantheon';
        if (class_exists('\\WPaas\\Plugin')) return 'godaddy';
        $ab = defined('ABSPATH') ? ABSPATH : '';
        $dr = isset($_SERVER['DOCUMENT_ROOT']) ? (string) $_SERVER['DOCUMENT_ROOT'] : '';
        if (strpos($ab, 'cloudwaysapps.com') !== false || strpos($dr, 'cloudwaysapps.com') !== false) return 'cloudways';
        if (function_exists('is_plugin_active') && is_plugin_active('sg-cachepress/sg-cachepress.php')) return 'siteground';
        return '';
    }
}



if (!function_exists('wpc_v2_report_lifecycle_event')) {
    function wpc_v2_report_lifecycle_event($event, $extra = [])
    {
        if ($event !== 'activated' && $event !== 'deactivated' && $event !== 'updated') return false;
        $apikey   = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        $orch_url = function_exists('wpc_v2_orchestrator_url') ? wpc_v2_orchestrator_url() : '';
        if ($apikey === '' || $orch_url === '') return false;
        if (!wpc_site_address_confirmed('lifecycle')) return false;

        $body_payload = ['apikey' => $apikey, 'event' => $event];
        if (defined('WPC_PLUGIN_VERSION')) {
            $body_payload['plugin_version'] = (string) WPC_PLUGIN_VERSION;
            $body_payload['plan_version'] = class_exists('wps_ic_plan') ? wps_ic_plan::version() : '';
            $body_payload['crit_state'] = function_exists('wpc_crit_state') ? wpc_crit_state() : '';
            if (function_exists('wpc_policy_echo_fields')) {
                $body_payload = array_merge($body_payload, wpc_policy_echo_fields());
            }
        }
        if ($event === 'updated') {
            if (wpc_v2_updated_event_on()) {
                foreach (['from_version', 'php_version', 'updated_via'] as $field) {
                    $body_payload[$field] = is_array($extra) && isset($extra[$field]) ? (string) $extra[$field] : '';
                }
            } else {
                unset($body_payload['event']);
            }
        }
        $body_raw = wp_json_encode($body_payload);
        if ($body_raw === false) return false;
        $ts  = time();
        $sig = hash_hmac('sha256', $ts . '.' . hash('sha256', $body_raw), $apikey);

        // No ?sync=1 (don't await provisioning — it's just an event). blocking=false so activate/deactivate

        wp_remote_post(rtrim($orch_url, '/') . '/v2/config', [
            'timeout'     => 2,
            'blocking'    => false,
            'redirection' => 0,
            'sslverify'   => true,
            'headers'     => [
                'Content-Type' => 'application/json',
                'X-WPC-Sig'    => 't=' . $ts . ',v1=' . $sig,
                'User-Agent'   => 'WPCompress/' . (defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '7.05.1'),
            ],
            'body' => $body_raw,
        ]);
        return true;
    }
}

if (!defined('WPC_V2_UPDATED_SEEN_OPTION')) {
    define('WPC_V2_UPDATED_SEEN_OPTION', 'wpc_v2_updated_seen_ver');
}

if (!function_exists('wpc_v2_updated_event_on')) {
    function wpc_v2_updated_event_on()
    {
        return (!function_exists('wpc_policy_cohort') || (int) wpc_policy_cohort('off_updated_event') !== 1) && apply_filters('wpc_updated_event', true) !== false;
    }
}

if (!function_exists('wpc_v2_updated_run')) {
    function wpc_v2_updated_run()
    {
        if (!defined('WPC_PLUGIN_VERSION')) return;
        $cur  = (string) WPC_PLUGIN_VERSION;
        $seen = get_option(WPC_V2_UPDATED_SEEN_OPTION, '');
        $seen = is_string($seen) ? $seen : '';
        if ($seen === $cur) return;
        $from = substr($seen, 0, 32);
        if ($from === '') {
            $core = get_option('wpc_core_version', '');
            $from = (is_string($core) && preg_match('/^\d+(\.\d+)+$/', $core)) ? $core : '';
            if ($from === '' || $from === $cur) {
                update_option(WPC_V2_UPDATED_SEEN_OPTION, $cur, true);
                return;
            }
        }
        $claim = 'wpc_v2_updclaim_' . md5($from . '>' . $cur);
        $won = add_option($claim, time(), '', 'no');
        update_option(WPC_V2_UPDATED_SEEN_OPTION, $cur, true);
        if (!$won) return;
        $prev = get_option('wpc_v2_updclaim_prev', '');
        if (is_string($prev) && $prev !== '' && $prev !== $claim) {
            delete_option($prev);
        }
        update_option('wpc_v2_updclaim_prev', $claim, false);

        $via = 'unknown';
        $recorded = get_option('wpc_v2_updated_via', false);
        if ($recorded !== false) {
            if (is_array($recorded) && isset($recorded['via'], $recorded['from']) && (string) $recorded['from'] === $from
                && in_array($recorded['via'], ['admin', 'auto', 'cli', 'upload', 'remote'], true)) {
                $via = (string) $recorded['via'];
            }
            delete_option('wpc_v2_updated_via');
        }

        $sent = wpc_v2_report_lifecycle_event('updated', ['from_version' => $from, 'php_version' => PHP_VERSION, 'updated_via' => $via]);

        if (function_exists('wpc_v2_get_apikey') && wpc_v2_get_apikey() !== '') {
            if (function_exists('get_transient') && get_transient('wpc_v2_deferred_sync_lock')
                && function_exists('wp_next_scheduled') && function_exists('wp_schedule_single_event')
                && !wp_next_scheduled('wpc_v2_deferred_config_sync')) {
                wp_schedule_single_event(time() + 65, 'wpc_v2_deferred_config_sync');
            }
            if (function_exists('wpc_v2_schedule_config_sync')) {
                wpc_v2_schedule_config_sync();
            } elseif (function_exists('wp_next_scheduled') && !wp_next_scheduled('wpc_v2_deferred_config_sync')) {
                wp_schedule_single_event(time() + 30, 'wpc_v2_deferred_config_sync');
            }
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('lifecycle-updated', '', '', ['from' => $from, 'to' => $cur, 'via' => $via, 'sent' => $sent ? 1 : 0]);
        }
    }
}

if (!function_exists('wpc_v2_updated_check')) {
    function wpc_v2_updated_check()
    {
        if (!defined('WPC_PLUGIN_VERSION')) return;
        if (get_option(WPC_V2_UPDATED_SEEN_OPTION, '') === (string) WPC_PLUGIN_VERSION) return;
        if (function_exists('wpc_render_guard_active') && wpc_render_guard_active()) {
            if (function_exists('wpc_net_defer')) {
                wpc_net_defer('updated-event', 'wpc_v2_updated_run');
            }
        } elseif ((defined('DOING_CRON') && DOING_CRON) || (function_exists('is_admin') && is_admin() && !(function_exists('wp_doing_ajax') && wp_doing_ajax()))) {
            wpc_v2_updated_run();
            return;
        }
        if (!wp_next_scheduled('wpc_v2_postupdate_purge')) {
            wp_schedule_single_event(time() + 5, 'wpc_v2_postupdate_purge');
        }
    }
}

add_action('init', 'wpc_v2_updated_check', -2147483000);
add_action('wpc_v2_postupdate_purge', 'wpc_v2_updated_run', 12);

// Lifecycle hooks: report activate/deactivate once, at the moment it happens (precise net activations


if (defined('WPC_CC_PLUGIN_FILE')) {
    register_activation_hook(WPC_CC_PLUGIN_FILE, function () {
        wpc_v2_report_lifecycle_event('activated');
    });
    register_deactivation_hook(WPC_CC_PLUGIN_FILE, function () {
        wpc_v2_report_lifecycle_event('deactivated');
    });
}


if (!function_exists('wpc_v2_log_config_sync_result')) {
    function wpc_v2_log_config_sync_result($r, $t0)
    {
        if (!function_exists('wpc_cache_first_log') || !is_array($r)) {
            return $r;
        }
        $lane = (defined('DOING_CRON') && DOING_CRON) ? 'cron'
            : ((defined('REST_REQUEST') && REST_REQUEST) ? 'rest'
            : ((function_exists('wp_doing_ajax') && wp_doing_ajax()) ? 'ajax' : 'page'));
        if (function_exists('wpc_policy_lane_ok') && wpc_policy_lane_ok('visit')) {
            $lane = 'visit';
        }
        $last_sync_record = [
            'ok' => !empty($r['ok']) ? 1 : 0, 'reason' => isset($r['reason']) ? (string) $r['reason'] : '', 'http' => isset($r['http_code']) ? (int) $r['http_code'] : 0,
            'at' => time(), 'lane' => $lane, 'signed' => empty($GLOBALS['wpc_signed_wake_request']) ? 0 : 1,
        ];
        if (function_exists('update_option')) {
            update_option('wpc_v2_sync_last20', $last_sync_record, false);
        }
        wpc_cache_first_log(!empty($r['ok']) ? 'config-sync-ok' : 'config-sync-fail', '', '', [
            'reason' => isset($r['reason']) ? (string) $r['reason'] : '',
            'http'   => isset($r['http_code']) ? (int) $r['http_code'] : 0,
            'ms'     => (int) round((microtime(true) - $t0) * 1000),
            'lane'   => $lane,
            'signed' => empty($GLOBALS['wpc_signed_wake_request']) ? 0 : 1,
            'policy' => function_exists('wpc_policy_version') ? (int) wpc_policy_version() : -1,
        ]);
        return $r;
    }
}
if (!function_exists('wpc_v2_config_sync_zones')) {
    function wpc_v2_config_sync_zones(array $zones, $zoneless = false, ?array $claim = null)
    {
        $zoneless = (bool) $zoneless;
        if (empty($zones) && !$zoneless) {
            return ['ok' => false, 'http_code' => 0, 'reason' => 'no_zones_provided'];
        }
        return wpc_v2_config_sync_with_claim($claim, function (array $claim) use ($zones, $zoneless) {
            return wpc_v2_config_sync_zones_locked($zones, $zoneless, $claim);
        });
    }

    function wpc_v2_config_sync_busy($result)
    {
        return is_array($result) && empty($result['ok']) && in_array($result['reason'] ?? '', ['busy', 'claim_lost'], true);
    }

    function wpc_v2_config_sync_resend_owed()
    {
        update_option('wpc_v2_config_sync_pending', 1, false);
        if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_single_event')
            && !wp_next_scheduled('wpc_v2_deferred_config_sync')) {
            wp_schedule_single_event(time() + 65, 'wpc_v2_deferred_config_sync');
        }
    }

    function wpc_v2_config_sync_with_claim(?array $claim, callable $sync)
    {
        $acquire = $claim === null;
        if ($acquire) {
            $claim = wpc_policy_config_claim();
        }
        if ($claim === null) {
            wpc_v2_config_sync_resend_owed();
            return ['ok' => false, 'http_code' => 0, 'reason' => 'busy'];
        }
        try {
            if (!wpc_policy_config_owns($claim)) {
                wpc_v2_config_sync_resend_owed();
                return ['ok' => false, 'http_code' => 0, 'reason' => 'claim_lost'];
            }
            return $sync($claim);
        } finally {
            if ($acquire) {
                wpc_policy_config_release($claim);
            }
        }
    }

    function wpc_v2_config_sync_zones_locked(array $zones, $zoneless, array $claim)
    {
        // v7.10.517 — ADMISSION GUARD at the single chokepoint that makes the blocking
        // POST to /v2/config?sync=1 (8s cap off-cron). Five admin_init hooks can reach
        // here and only two checked wp_doing_ajax, so a THIRD-PARTY plugin's AJAX call
        // paid for our provisioning: measured 1,598ms inside pys_get_pbid, and the two
        // requests behind it queued at boot:2824 / boot:2761 with no HTTP of their own.
        // Our own actions still run inline — an operator pressing a button should wait.
        // Everything else reschedules, so the work still happens, just not on their dime.
        if (!(defined('DOING_CRON') && DOING_CRON)) {
            $defer_sync = false;
            if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
                $ajax_action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
                $defer_sync = (strpos($ajax_action, 'wps_ic_') !== 0 && strpos($ajax_action, 'wpc_') !== 0);
            } else {
                // v7.10.642 — the update path: the FIRST admin pageview after updating
                // paid this blocking POST inline (receipt: cURL 28 after 8002ms, 0 bytes, on staging right after
                // install). Inline is for explicit WPC interactions only — identified by
                // our nonce riding the request; a plain pageview reschedules (+5s cron),
                // so the sync still happens, just never on a pageview's dime.
                $visit = function_exists('wpc_policy_lane_ok') && wpc_policy_lane_ok('visit');
                $defer_sync = !$visit && empty($_REQUEST['wps_ic_nonce']) && empty($GLOBALS['wpc_signed_wake_request']);
            }
            $defer_reason = (function_exists('wp_doing_ajax') && wp_doing_ajax()) ? 'foreign-ajax' : 'pageview';
            if (!$defer_sync && empty($GLOBALS['wpc_signed_wake_request']) && function_exists('wpc_under_pressure') && wpc_under_pressure()) {
                $defer_sync = true;
                $defer_reason = 'pressure';
            }
            if ($defer_sync) {
                if (function_exists('update_option')) {
                    update_option('wpc_v2_config_sync_pending', 1, false);
                }
                if (function_exists('wpc_v2_schedule_config_sync')) {
                    wpc_v2_schedule_config_sync();
                } elseif (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                    && !wp_next_scheduled('wpc_v2_deferred_config_sync')) {
                    wp_schedule_single_event(time() + 5, 'wpc_v2_deferred_config_sync');
                }
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('config-sync-deferred', '', '', [
                        'why' => $defer_reason,
                    ]);
                }
                return ['ok' => false, 'http_code' => 0, 'reason' => 'deferred_off_request_path'];
            }
        }

        $apikey   = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        $orch_url = function_exists('wpc_v2_orchestrator_url') ? wpc_v2_orchestrator_url() : '';
        if ($apikey === '' || $orch_url === '') {
            return ['ok' => false, 'http_code' => 0, 'reason' => 'plugin_misconfigured'];
        }
        if (!wpc_site_address_confirmed(($claim['stage'] ?? '') === 'self-poll' ? 'config-sync-self-poll' : ($zoneless ? 'config-sync-zoneless' : 'config-sync'))) {
            return ['ok' => false, 'http_code' => 0, 'reason' => 'site_address_refused'];
        }


        $img_cfg = wpc_v2_local_image_config();
        $del_cfg = wpc_v2_delivery_config();

        // Normalize entries (zone_id required, lazy_enabled → strict bool) and reject
        // malformed ones BEFORE signing, so we never sign garbage.
        $clean = [];
        foreach ($zones as $z) {
            if (!is_array($z) || empty($z['zone_id'])) continue;
            $entry = [
                'zone_id'         => (string) $z['zone_id'],
                'lazy_enabled'    => !empty($z['lazy_enabled']),
                'local_quality'   => $img_cfg['local_quality'],
                'local_max_width' => $img_cfg['local_max_width'],
                'delivery_mode'   => $del_cfg['delivery_mode'],
                'writes_variants' => $del_cfg['writes_variants'],
                'host_lock_mode'  => $del_cfg['host_lock_mode'],
                'host_lock_allow' => $del_cfg['host_lock_allow'],
                'redirect_target' => $del_cfg['redirect_target'],
                'nextgen'         => $del_cfg['nextgen'],
                'tier'            => $del_cfg['tier'],
                'images_on'       => $del_cfg['images_on'],       // Images tile master switch (intent)
                'cdn_why'         => $del_cfg['cdn_why'],
                'preset'          => $del_cfg['preset'],
                'cf_detected'     => $del_cfg['cf_detected'],     // CF-fronted, sticky 7-day


                // v7.10.650 — the dedicated bg_swap signing secret, published over this
                // authenticated HTTPS channel only (never rendered, never in a URL).
                // Re-sent on every sync so a rotation propagates without a new endpoint.
                'cb_secret'    => function_exists('wpc_v2_callback_secret') ? wpc_v2_callback_secret() : '',

                'srcx'         => isset($del_cfg['srcx']) ? $del_cfg['srcx'] : '',
                'wpsz'         => isset($del_cfg['wpsz']) ? $del_cfg['wpsz'] : '',
                'lzf'          => isset($del_cfg['lzf']) ? $del_cfg['lzf'] : '',
                'upload_paths' => function_exists('wpc_v2_upload_base_paths') ? wpc_v2_upload_base_paths() : [],
            ];


            if ($del_cfg['cname'] !== '') {
                $entry['cname'] = $del_cfg['cname'];
            }
            $clean[] = $entry;
        }
        if (empty($clean) && !$zoneless) {
            return ['ok' => false, 'http_code' => 0, 'reason' => 'no_valid_zones'];
        }
        if (count($clean) > 100) {
            return ['ok' => false, 'http_code' => 0, 'reason' => 'too_many_zones'];
        }


        $wake_url = function_exists('rest_url') ? rest_url('wpc/v2/wake') : '';


        $body_payload = [
            'apikey' => $apikey,
            'zones'  => $clean,
        ];
        if (empty($clean)) {
            $body_payload['cb_secret'] = function_exists('wpc_v2_callback_secret') ? wpc_v2_callback_secret() : '';
        }


        if (defined('WPC_PLUGIN_VERSION')) {
            $body_payload['plugin_version'] = (string) WPC_PLUGIN_VERSION;
            $body_payload['plan_version'] = class_exists('wps_ic_plan') ? wps_ic_plan::version() : '';
            $body_payload['crit_state'] = function_exists('wpc_crit_state') ? wpc_crit_state() : '';
            if (function_exists('wpc_policy_echo_fields')) {
                $body_payload = array_merge($body_payload, wpc_policy_echo_fields());
            }
        }
        $body_payload['php_version'] = PHP_VERSION;
        if (function_exists('wpc_device_mix_echo')) {
            $body_payload['device_mix'] = wpc_device_mix_echo();
        }
        if (function_exists('wpc_cmd_census_echo')) {
            $cmd_census = wpc_cmd_census_echo();
            if ($cmd_census !== []) {
                $body_payload['cmd_census'] = $cmd_census;
            }
        }
        if (function_exists('get_bloginfo')) {
            $body_payload['wp_version'] = (string) get_bloginfo('version');
        }
        $wpc_host = function_exists('wpc_v2_detect_host') ? wpc_v2_detect_host() : '';
        if ($wpc_host !== '') {
            $body_payload['host'] = $wpc_host;
        }
        if ($wake_url !== '') {
            $body_payload['wake_url'] = $wake_url;
        }
        $body_payload['rest_base']      = function_exists('rest_url') ? (string) rest_url() : '';
        $body_payload['rest_form_seen'] = (string) get_option('wpc_v2_rest_form_seen', '');
        if (function_exists('wpc_cdn_drives_images')) {
            $body_payload['cdn'] = wpc_cdn_drives_images() ? 'on' : 'off';
        }

        // 'cdn_unhealthy_selfcheck' as a PROBE TRIGGER: verify fetch paths, flip the zone's
        // fetch_path, confirm the CDN host 200s, then un-suppress via the reconcile flow. The class


        if (function_exists('wpc_v2_zone_auto_disabled') && wpc_v2_zone_auto_disabled()
            && function_exists('wpc_v2_cdn_suppression_reason')) {
            $wpc_sr = wpc_v2_cdn_suppression_reason();
            if (is_array($wpc_sr) && !empty($wpc_sr['reason'])) {
                $body_payload['cdn_suppressed'] = [
                    'reason' => (string) $wpc_sr['reason'],
                    'class'  => (string) ($wpc_sr['class'] ?? ''),
                    'since'  => (int) ($wpc_sr['t'] ?? 0),
                ];
            }
        }
        $body_raw = wp_json_encode($body_payload);
        if ($body_raw === false) {
            return ['ok' => false, 'http_code' => 0, 'reason' => 'json_encode_failed'];
        }
        $ts  = time();
        $sig = hash_hmac('sha256', $ts . '.' . hash('sha256', $body_raw), $apikey);


        // MC circuit breaker: while the service is dark, skip instantly — a
        // timing-out sync held ADMIN pages 8s each (staging.wpcompress.com).
        $sync_start_t = microtime(true);
        if (function_exists('wpc_mc_up') && !wpc_mc_up()) {
            return wpc_v2_log_config_sync_result(['ok' => false, 'http_code' => 0, 'reason' => 'mc_breaker_open'], $sync_start_t);
        }
        if (!wpc_policy_config_owns($claim)) {
            return ['ok' => false, 'http_code' => 0, 'reason' => 'claim_lost'];
        }
        $url = rtrim($orch_url, '/') . '/v2/config?sync=1';
        $resp = wp_remote_post($url, [


            // (off the request) stays patient at 30s.
            'timeout'   => (defined('DOING_CRON') && DOING_CRON) ? 30 : 8,
            'sslverify' => true,
            'headers'   => [
                'Content-Type' => 'application/json',
                'X-WPC-Sig'    => 't=' . $ts . ',v1=' . $sig,
                'User-Agent'   => 'WPCompress/' . (defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '7.05.1'),
            ],
            'body' => $body_raw,
        ]);
        if (!wpc_policy_config_owns($claim)) {
            return ['ok' => false, 'http_code' => 0, 'reason' => 'claim_lost'];
        }
        if ($zoneless) {
            update_option('wpc_v2_zoneless_sync_at', time(), false);
        }
        if (is_wp_error($resp)) {
            error_log('[WPC ConfigSync] http_error: ' . $resp->get_error_message());
            if (function_exists('wpc_mc_trip') && preg_match('/timed? ?out|cURL error (?:28|7|6)|could not resolve/i', (string) $resp->get_error_message())) {
                wpc_mc_trip($resp->get_error_message());
            }
            return wpc_v2_log_config_sync_result(['ok' => false, 'http_code' => 0, 'reason' => 'http_error:' . substr((string) $resp->get_error_message(), 0, 60)], $sync_start_t);
        }
        $code = (int) wp_remote_retrieve_response_code($resp);


        if ($code === 202) {
            $b202 = json_decode((string) wp_remote_retrieve_body($resp), true);
            error_log(sprintf(
                '[WPC ConfigSync] 202 queued=%s status_url=%s (edge propagation async; DB committed)',
                is_array($b202) && isset($b202['queued']) ? (string) $b202['queued'] : '?',
                is_array($b202) && isset($b202['status_url']) ? (string) $b202['status_url'] : '?'
            ));
        }
        if (($code < 200 || $code >= 300) && $zoneless) {
            delete_option('wpc_v2_config_sync_pending');
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('config-sync-zoneless', '', '', ['status' => $code, 'ok' => 0]);
            }
            return ['ok' => false, 'http_code' => $code, 'reason' => 'zoneless_refused'];
        }
        if ($code < 200 || $code >= 300) {
            error_log(sprintf(
                '[WPC ConfigSync] http_%d resp=%s',
                $code, substr((string) wp_remote_retrieve_body($resp), 0, 200)
            ));
            return wpc_v2_log_config_sync_result(['ok' => false, 'http_code' => $code, 'reason' => 'http_non_2xx'], $sync_start_t);
        }


        $rbody = json_decode((string) wp_remote_retrieve_body($resp), true);

        if (is_array($rbody) && !empty($rbody['failed']) && is_array($rbody['failed'])) {
            $reasons = [];
            $db_deferred = false;
            $address_refused = null;
            foreach ($rbody['failed'] as $f) {
                $reason = is_array($f) ? (string) ($f['reason'] ?? $f['error'] ?? $f['code'] ?? '') : (string) $f;
                if ($reason !== '') $reasons[] = $reason;
                if (stripos($reason, 'db_error') === 0) $db_deferred = true;
                if ($reason === 'site_url_mismatch' && $address_refused === null) {
                    $address_refused = (is_array($f) && is_string($f['site_url_registered'] ?? null)) ? (string) $f['site_url_registered'] : '';
                }
            }
            // The orchestrator refused the entry because the zone's registered address is not
            // this site's: the same disconnect as a mismatching credits answer.
            if ($address_refused !== null && class_exists('wps_ic')) {
                if (wps_ic::site_address_matches_install($address_refused)) {
                    error_log('[WPC ConfigSync] site_url_mismatch refused, but the registered address ' . $address_refused . ' is this install\'s own address: not disconnecting');
                } else {
                    wps_ic::disconnect_for_site_address_change($address_refused, function_exists('site_url') ? (string) site_url() : '');
                }
            }
            error_log(sprintf(
                '[WPC ConfigSync] http_%d but failed=[%s] — NOT caching mirror (%s).',
                $code, implode(',', $reasons), $db_deferred ? 'deferred, will retry' : 'reported failure'
            ));
            if ($db_deferred && function_exists('update_option')) {
                // Persistent pending flag (an option, not a transient) so it survives across admin


                update_option('wpc_v2_config_sync_pending', 1, false);
            }
            return wpc_v2_log_config_sync_result(['ok' => false, 'http_code' => $code, 'reason' => ($db_deferred ? 'deferred:' : 'failed:') . implode(',', $reasons)], $sync_start_t);
        }


        $zones_said = is_array($rbody) && !empty($rbody['zones']) && is_array($rbody['zones']);
        $nav_by_zone = [];
        if (is_array($rbody) && !empty($rbody['zones']) && is_array($rbody['zones'])) {
            foreach ($rbody['zones'] as $rz) {
                if (is_array($rz) && !empty($rz['zone_id']) && array_key_exists('native_accept_vary', $rz)) {
                    $nav_by_zone[(string) $rz['zone_id']] = !empty($rz['native_accept_vary']);
                }
            }
        }


        $cdn_disabled_by_zone = [];
        if (is_array($rbody) && !empty($rbody['zones']) && is_array($rbody['zones'])) {
            foreach ($rbody['zones'] as $rz) {
                if (is_array($rz) && !empty($rz['zone_id']) && array_key_exists('cdn_disabled', $rz)) {
                    $cdn_disabled_by_zone[(string) $rz['zone_id']] = !empty($rz['cdn_disabled']);
                }
            }
        }


        $src_hints_by_zone = [];
        if (is_array($rbody) && !empty($rbody['zones']) && is_array($rbody['zones'])) {
            foreach ($rbody['zones'] as $rz) {
                if (is_array($rz) && !empty($rz['zone_id']) && array_key_exists('emit_src_hints', $rz)) {
                    $src_hints_by_zone[(string) $rz['zone_id']] = !empty($rz['emit_src_hints']);
                }
            }
        }

        $origin_reach_by_zone = [];
        if (is_array($rbody) && !empty($rbody['zones']) && is_array($rbody['zones'])) {
            foreach ($rbody['zones'] as $rz) {
                if (is_array($rz) && !empty($rz['zone_id']) && !empty($rz['origin_reach'])
                    && in_array((string) $rz['origin_reach'], ['ok', 'cf_challenged', 'waf_403', 'blocked'], true)) {
                    $origin_reach_by_zone[(string) $rz['zone_id']] = (string) $rz['origin_reach'];
                }
            }
        }

        // v7.21.15 — record what the echo actually delivered, per zone, for the debug panel.
        // "The consumer exists" and "the field arrived" are different claims; this is the receipt
        // for the second one, readable at /?wpc_cdn_debug=1 without service access.
        if (is_array($rbody) && !empty($rbody['zones']) && is_array($rbody['zones'])) {
            $echo_receipt = ['t' => time(), 'zones' => []];
            foreach ($rbody['zones'] as $rz) {
                if (!is_array($rz)) { continue; }
                $echo_receipt['zones'][] = [
                    'zone_id'        => isset($rz['zone_id']) ? (string) $rz['zone_id'] : '(none)',
                    'nav'            => array_key_exists('native_accept_vary', $rz) ? ($rz['native_accept_vary'] ? 1 : 0) : 'absent',
                    'cdn_disabled'   => array_key_exists('cdn_disabled', $rz) ? ($rz['cdn_disabled'] ? 1 : 0) : 'absent',
                    'cname_verified' => array_key_exists('cname_verified', $rz)
                        ? ($rz['cname_verified'] === null ? 'null' : ($rz['cname_verified'] ? 1 : 0)) : 'absent',
                ];
                if (count($echo_receipt['zones']) >= 5) { break; }
            }
            update_option('wpc_v2_last_echo2115', $echo_receipt, false);
        }

        // Rule: the emit gate's verdict comes from here only. The orchestrator answers
        // cname_verified per zone from the pull zone's own hostname list (Bunny API) for the host
        // this payload declared: true, false, or null while its check is in flight ("ask again
        // next sync"). The site's own probe through Cloudflare cannot stand in for it: it answered
        // 200 on sites whose agencySites row had no cname while the pods bounced every asset to
        // the origin (ticket 11975), and a challenged origin never passes it. The answer counts
        // only for a zone this payload carried the current host for; a flip purges the HTML,
        // since the emitted host changes.
        $cname_witness = null;
        $witness_host  = function_exists('wpc_cf_cname_emit_host') ? wpc_cf_cname_emit_host() : '';
        if ($witness_host !== '' && $del_cfg['cname'] === $witness_host
            && is_array($rbody) && !empty($rbody['zones']) && is_array($rbody['zones'])
            && apply_filters('wpc_cf_verified_witness', true)) {
            $carried_zone_ids = array_map(function ($entry) { return (string) $entry['zone_id']; }, $clean);
            foreach ($rbody['zones'] as $rz) {
                if (is_array($rz) && isset($rz['zone_id']) && in_array((string) $rz['zone_id'], $carried_zone_ids, true)
                    && array_key_exists('cname_verified', $rz) && $rz['cname_verified'] !== null) {
                    $cname_witness = (bool) $rz['cname_verified'];
                    break;
                }
            }
            $verified_before = get_option('wpc_cf_cname_verified');
            $was_verified    = ($verified_before === '1' || $verified_before === 1);
            $emitted_host_flipped = false;
            if ($cname_witness === true && !$was_verified) {
                update_option('wpc_cf_cname_verified', 1, false);
                delete_option('wpc_cf_verify_challenged2114');
                $emitted_host_flipped = true;
            } elseif ($cname_witness === false && $was_verified && !wpc_cf_cname_gate_legacy()) {
                update_option('wpc_cf_cname_verified', '0', false);
                $emitted_host_flipped = true;
            }
            if ($emitted_host_flipped) {
                if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
                    wps_ic_cache::removeHtmlCacheFiles('all');
                } elseif (function_exists('wpc_purge_foreign_caches')) {
                    wpc_purge_foreign_caches(false, 'config-sync');
                }
            }
        }

        $custom_host = trim((string) get_option('ic_custom_cname', ''));
        if ($witness_host === '' && $custom_host !== '' && $del_cfg['cname'] === $custom_host
            && is_array($rbody) && !empty($rbody['zones']) && is_array($rbody['zones'])) {
            $carried_zone_ids = array_map(function ($entry) { return (string) $entry['zone_id']; }, $clean);
            foreach ($rbody['zones'] as $rz) {
                if (is_array($rz) && isset($rz['zone_id']) && in_array((string) $rz['zone_id'], $carried_zone_ids, true)
                    && array_key_exists('cname_verified', $rz) && $rz['cname_verified'] !== null) {
                    update_option('wpc_custom_cname_witness', ['host' => $custom_host, 'v' => $rz['cname_verified'] ? 1 : 0, 't' => time()], false);
                    break;
                }
            }
        }

        // On success, mirror the zone state locally so the admin UI renders without a round-trip.
        // One option per zone — a typical install has 1, so the option count stays bounded.
        $cdn_disabled_changed = false;
        foreach ($clean as $z) {
            $zid = (string) $z['zone_id'];
            update_option(
                'wpc_v2_lazy_enabled_' . sanitize_key($zid),
                $z['lazy_enabled'] ? '1' : '0',
                false
            );


            $nav_key = 'wpc_v2_orch_nav_' . sanitize_key($zid);
            $nav_written = null;
            $nav_old     = function_exists('get_option') ? get_option($nav_key, null) : null;
            if (array_key_exists($zid, $nav_by_zone)) {
                $nav_written = $nav_by_zone[$zid] ? '1' : '0';
                update_option($nav_key, $nav_written, false);
            } elseif (count($clean) === 1 && count($nav_by_zone) === 1) {
                $nav_written = reset($nav_by_zone) ? '1' : '0';
                update_option($nav_key, $nav_written, false);
            } elseif ($zones_said && function_exists('delete_option')) {
                delete_option($nav_key);
            }


            if ($nav_written === '1') {
                if (function_exists('delete_option')) delete_option('wpc_v2_selfheal_attempts');


                if ((string) $nav_old !== '1'
                    && function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                    && !wp_next_scheduled('wpc_delivery_verify')) {
                    wp_schedule_single_event(time() + 20, 'wpc_delivery_verify');
                }
            }


            $cdn_key = 'wpc_v2_orch_cdn_disabled_' . sanitize_key($zid);
            $cdn_old = get_option($cdn_key, null);
            if (array_key_exists($zid, $cdn_disabled_by_zone)) {
                $cdn_new = $cdn_disabled_by_zone[$zid] ? '1' : '0';
                if ((string) $cdn_old !== $cdn_new) { $cdn_disabled_changed = true; }
                update_option($cdn_key, $cdn_new, false);
            } elseif (count($clean) === 1 && count($cdn_disabled_by_zone) === 1) {
                $cdn_new = reset($cdn_disabled_by_zone) ? '1' : '0';
                if ((string) $cdn_old !== $cdn_new) { $cdn_disabled_changed = true; }
                update_option($cdn_key, $cdn_new, false);
            } elseif ($zones_said && function_exists('delete_option')) {
                if ($cdn_old !== null && $cdn_old !== false) { $cdn_disabled_changed = true; }
                delete_option($cdn_key);
            }


            $sh_key = 'wpc_v2_orch_src_hints_' . sanitize_key($zid);
            if (array_key_exists($zid, $src_hints_by_zone)) {
                update_option($sh_key, $src_hints_by_zone[$zid] ? '1' : '0', false);
            } elseif (count($clean) === 1 && count($src_hints_by_zone) === 1) {
                update_option($sh_key, reset($src_hints_by_zone) ? '1' : '0', false);
            } elseif ($zones_said && function_exists('delete_option')) {
                delete_option($sh_key);
            }
        
            // origin_reach mirror — INERT ON ABSENCE by contract: null/missing changes nothing,
            // clears nothing, decides nothing. Freshness is carried in the stamp; readers apply
            // the TTL (24h ok / 1h bad states). A transition into a bad state schedules the
            // actor once; the actor carries its own guards.
            $origin_reach_key = 'wpc_v2_origin_reach_' . sanitize_key($zid);
            $origin_reach_new = null;
            if (array_key_exists($zid, $origin_reach_by_zone)) {
                $origin_reach_new = $origin_reach_by_zone[$zid];
            } elseif (count($clean) === 1 && count($origin_reach_by_zone) === 1) {
                $origin_reach_new = reset($origin_reach_by_zone);
            }
            if ($origin_reach_new !== null) {
                $origin_reach_old = get_option($origin_reach_key);
                update_option($origin_reach_key, ['v' => $origin_reach_new, 't' => time()], false);
                $origin_reach_old_value = is_array($origin_reach_old) ? (string) ($origin_reach_old['v'] ?? '') : '';
                if ($origin_reach_new !== 'ok' && $origin_reach_old_value !== $origin_reach_new
                    && function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                    && !wp_next_scheduled('wpc_origin_reach_act')) {
                    wp_schedule_single_event(time() + 30, 'wpc_origin_reach_act');
                }
                if ($origin_reach_new === 'ok' && function_exists('wpc_on_origin_reach_recovered')) {
                    wpc_on_origin_reach_recovered();
                }
            }
        }

        // v7.10.652 — the sender's migration declaration. The orchestrator sets cb_enforce
        // once ALL THREE of its bg_swap senders (orch + jpgwebp pod + avif pod) sign with
        // the dedicated secret. Sticky once true — a later response that omits the field
        // must not silently un-harden a site — and cleared only by an explicit cb_enforce=0.
        if (is_array($rbody) && array_key_exists('cb_enforce', $rbody)) {
            if (!empty($rbody['cb_enforce'])) {
                update_option('wpc_cb_enforce652', '1', false);
                if (function_exists('wpc_v2_maybe_harden_callback_auth')) {
                    wpc_v2_maybe_harden_callback_auth();
                }
            } else {
                delete_option('wpc_cb_enforce652');
                delete_option('wpc_cb_strict650');
            }
        }

        if (function_exists('wpc_policy_ingest')) {
            wpc_policy_ingest($rbody);
        }
        if (function_exists('wpc_v2_landed_ingest')) {
            wpc_v2_landed_ingest($rbody);
        }
        // Ops visibility: log per-zone cdn_disabled values when the field is present.
        if (!empty($cdn_disabled_by_zone)) {
            error_log('[WPC cdn_disabled] /v2/config echoed ' . count($cdn_disabled_by_zone)
                . ' zone(s): ' . wp_json_encode($cdn_disabled_by_zone));
        }
        // Ops visibility: log per-zone emit_src_hints values when the field is present (joint-test signal).
        if (!empty($src_hints_by_zone)) {
            error_log('[WPC emit_src_hints] /v2/config echoed ' . count($src_hints_by_zone)
                . ' zone(s): ' . wp_json_encode($src_hints_by_zone));
        }


        if ($cdn_disabled_changed) {
            if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
                wps_ic_cache::removeHtmlCacheFiles('all');
            } elseif (function_exists('do_action')) {
                wpc_purge_foreign_caches(false, 'config-sync');
            }
        }

        // Mirror the config we just pushed so the settings-save trigger can detect "already
        // in sync" and skip redundant POSTs. Site-global, one option.
        if (!$zoneless) {
            update_option(
                'wpc_v2_synced_image_config',
                wpc_v2_image_config_signature($img_cfg, $del_cfg),
                false
            );
        }

        // Sync succeeded (2xx, no failed[]) — clear any pending-retry flag from a prior deferral.
        if (function_exists('delete_option')) {
            delete_option('wpc_v2_config_sync_pending');
        }


        delete_option('wpc_wake_key_owed');
        update_option('wpc_v2_config_synced_at', time(), false);

        // The receipt that this sync carried a host into agencySites.cname; the provisioning
        // flag is cleared only against it (wpc_cf_cname_sync_owed).
        if (!$zoneless && $del_cfg['cname'] !== '') {
            $previous_sync = get_option('wpc_cf_cname_synced');
            $witness_asks  = (is_array($previous_sync) && (string) ($previous_sync['cname'] ?? '') === $del_cfg['cname']
                && array_key_exists('witness', $previous_sync) && $previous_sync['witness'] === null)
                ? (int) ($previous_sync['asks'] ?? 0) + 1 : 1;
            update_option('wpc_cf_cname_synced', ['t' => time(), 'cname' => $del_cfg['cname'],
                'witness' => $cname_witness, 'asks' => $witness_asks], false);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('cname-sync-carried', '', '', ['cname' => $del_cfg['cname'],
                    'witness' => $cname_witness === null ? 'null' : ($cname_witness ? 1 : 0)]);
            }
            // The orchestrator answers null for a host it has not checked yet and asks for the
            // next sync; without one the verdict waited for the daily heartbeat. Five asks, two
            // minutes apart, cover its check (an 8 s Bunny read behind a 300 s in-flight claim)
            // and stop on an orchestrator that never answers (CNAME_VERIFIED_OFF).
            if ($cname_witness === null && $del_cfg['cname'] === $witness_host && $witness_asks < 5
                && function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                && !wp_next_scheduled('wpc_v2_deferred_config_sync')) {
                wp_schedule_single_event(time() + 120, 'wpc_v2_deferred_config_sync');
            }
        }

        if ($zoneless && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('config-sync-zoneless', '', '', ['status' => $code, 'ok' => 1]);
        }

        return wpc_v2_log_config_sync_result(['ok' => true, 'http_code' => $code], $sync_start_t);
    }
}


if (!function_exists('wpc_v2_config_sync_lazy_enabled')) {
    function wpc_v2_config_sync_lazy_enabled($zone_id, $enabled, ?array $claim = null)
    {
        return wpc_v2_config_sync_with_claim($claim, function (array $claim) use ($zone_id, $enabled) {
            $sd_marker = 'wpc_v2_lazy_synced_on_' . sanitize_key((string) $zone_id);
            $sd_seen = get_option($sd_marker, null);
            if ($sd_seen === null) {
                $sd_mirror = (string) get_option('wpc_v2_lazy_enabled_' . sanitize_key((string) $zone_id), '');
                $sd_was_on = ($sd_mirror === '1');
            } else {
                $sd_was_on = (bool) $sd_seen;
            }

            $result = wpc_v2_config_sync_zones_locked([
                ['zone_id' => (string) $zone_id, 'lazy_enabled' => (bool) $enabled],
            ], false, $claim);

            if (!empty($result['ok'])
                && function_exists('wpc_customer_purge')
                && function_exists('wpc_v2_get_apikey')) {
                if ((bool) $enabled && !$sd_was_on) {
                    update_option($sd_marker, 1, false);
                    $sd_apikey = (string) wpc_v2_get_apikey();
                    if ($sd_apikey !== '') {
                        wpc_customer_purge($sd_apikey, 'all', [], 'config_changed', false);
                    }
                } elseif (!(bool) $enabled && $sd_was_on) {
                    update_option($sd_marker, 0, false);
                }
            }

            return $result;
        });
    }
}


if (!function_exists('wpc_v2_schedule_config_sync')) {
    function wpc_v2_schedule_config_sync()
    {
        if (wpc_settings_save_active() || wpc_settings_save_request()) {
            return wpc_settings_save_queue('config-sync');
        }
        $have_cron = function_exists('wp_next_scheduled') && function_exists('wp_schedule_single_event');
        $scheduled = false;
        if ($have_cron) {
            $scheduled = wp_next_scheduled('wpc_v2_deferred_config_sync')
                || wp_schedule_single_event(time(), 'wpc_v2_deferred_config_sync');
        }
        if (function_exists('admin_url')
            && function_exists('set_transient') && function_exists('get_transient')
            && !get_transient('wpc_v2_provision_loopback_sent')) {
            set_transient('wpc_v2_provision_loopback_sent', 1, 30);


            if (function_exists('wp_generate_password')) {
                $token = wp_generate_password(32, false);
            } elseif (function_exists('random_bytes')) {
                $token = bin2hex(random_bytes(16));
            } else {
                $token = sha1(uniqid('', true) . (function_exists('wp_rand') ? wp_rand() : mt_rand()));
            }
            set_transient('wpc_v2_provision_token', $token, 60);


            $sent = false;
            if (class_exists('wps_ic_ajax')
                && method_exists('wps_ic_ajax', 'wpc_loopback_open_socket')
                && function_exists('wp_parse_url')) {
                $url   = admin_url('admin-ajax.php');
                $parts = wp_parse_url($url);
                if (is_array($parts) && !empty($parts['host'])) {
                    $is_https = (!empty($parts['scheme']) && $parts['scheme'] === 'https');
                    // Honor an explicit non-standard port from admin_url (proxied/dev/staging), else
                    // the scheme's standard port.
                    $port = !empty($parts['port']) ? (int) $parts['port'] : ($is_https ? 443 : 80);
                    $host = (string) $parts['host'];


                    $path = (!empty($parts['path']) ? $parts['path'] : '/admin-ajax.php');

                    $body = http_build_query(['action' => 'wpc_v2_provision_now', 'token' => $token]);
                    $req  = "POST {$path} HTTP/1.1\r\n"
                          . "Host: {$host}\r\n"
                          . "Content-Type: application/x-www-form-urlencoded\r\n"
                          . "Content-Length: " . strlen($body) . "\r\n"
                          . "Connection: close\r\n"
                          . "User-Agent: WPCProvisionNow/1.0\r\n"
                          . "\r\n"
                          . $body;

                    // Connect-only LOCAL-vhost chain (127.0.0.1 → localhost → public host).
                    $fp = wps_ic_ajax::wpc_loopback_open_socket($host, $port, $is_https, 0.2);
                    if ($fp) {
                        @stream_set_timeout($fp, 0, 100000);
                        @fwrite($fp, $req);
                        @fclose($fp);
                        $sent = true;
                    } else {
                        error_log('[WPC ProvisionNow] loopback_connect_failed host=' . $host . ' port=' . $port . ' — cron+heartbeat backstops carry');
                    }
                }
            }
            // Loopback delivered OR best-effort attempted — cron + the admin_init heartbeat remain
            // the backstops. Return without running the sync inline on this admin request.
            if ($sent) {
                return;
            }
            // Helper/URL unavailable or every local rung missed — fall through to the inline
            // last-resort below (only runs when wp-cron is also unavailable).
        }

        // No cron API AND no loopback path — run inline so the sync isn't lost (last resort).
        if (!$have_cron) {
            wpc_v2_run_deferred_config_sync();
        }
    }
}


if (!function_exists('wpc_v2_provision_now_handler')) {
    function wpc_v2_provision_now_handler()
    {
        $token    = isset($_POST['token']) ? (string) (function_exists('wp_unslash') ? wp_unslash($_POST['token']) : $_POST['token']) : '';
        $expected = function_exists('get_transient') ? get_transient('wpc_v2_provision_token') : false;
        if ($token === '' || $expected === false || !hash_equals((string) $expected, $token)) {
            if (function_exists('status_header')) status_header(403);
            exit;
        }
        if (function_exists('delete_transient')) delete_transient('wpc_v2_provision_token');
        if (function_exists('wpc_v2_run_deferred_config_sync')) {
            $GLOBALS['wpc_signed_wake_request'] = true;
            wpc_v2_run_deferred_config_sync();
            unset($GLOBALS['wpc_signed_wake_request']);
        }
        if (function_exists('status_header')) status_header(200);
        exit;
    }
    add_action('wp_ajax_wpc_v2_provision_now', 'wpc_v2_provision_now_handler');
    add_action('wp_ajax_nopriv_wpc_v2_provision_now', 'wpc_v2_provision_now_handler');
}
if (!function_exists('wpc_v2_sync_zone_identity')) {
    function wpc_v2_sync_zone_identity()
    {
        $zone_id = function_exists('wpc_v2_get_zone_id') ? (string) wpc_v2_get_zone_id() : '';
        if ($zone_id !== '' && ctype_digit($zone_id)) {
            return $zone_id;
        }
        $cname = trim((string) get_option('ic_custom_cname'));
        if ($cname === '') {
            $cname = trim((string) get_option('ic_cdn_zone_name'));
        }
        if ($cname === '' && function_exists('wpc_cf_cname_emit_host')) {
            $cname = wpc_cf_cname_emit_host();
        }
        return $cname;
    }
}

if (!function_exists('wpc_v2_sync_is_zoneless')) {
    function wpc_v2_sync_is_zoneless()
    {
        return wpc_v2_sync_zone_identity() === '' && (!function_exists('wpc_v2_get_zone_id') || (string) wpc_v2_get_zone_id() === '');
    }
}

if (!function_exists('wpc_v2_config_sync_site')) {
    function wpc_v2_config_sync_site(?array $claim = null)
    {
        $zid = wpc_v2_sync_zone_identity();
        if ($zid === '' && function_exists('wpc_v2_get_zone_id')) {
            $zid = (string) wpc_v2_get_zone_id();
        }
        if ($zid !== '') {
            return wpc_v2_config_sync_lazy_enabled($zid, function_exists('wpc_v2_get_lazy_enabled') ? wpc_v2_get_lazy_enabled() : false, $claim);
        }
        if (!function_exists('wpc_v2_get_apikey') || (string) wpc_v2_get_apikey() === '') {
            return ['ok' => false, 'http_code' => 0, 'reason' => 'not_connected'];
        }
        return wpc_v2_config_sync_zones([], true, $claim);
    }
}

if (!function_exists('wpc_v2_run_deferred_config_sync')) {
    function wpc_v2_run_deferred_config_sync()
    {
        if (!function_exists('wpc_v2_get_zone_id') || !function_exists('wpc_v2_config_sync_lazy_enabled')) {
            return;
        }
        if (wpc_settings_save_active() || wpc_settings_save_request()) {
            wpc_v2_schedule_config_sync();
            return;
        }

        if (function_exists('get_transient') && get_transient('wpc_v2_deferred_sync_lock')) {
            if (get_option('wpc_v2_settings_sync_pending') && !wp_next_scheduled('wpc_v2_deferred_config_sync')) {
                wp_schedule_single_event(time() + 65, 'wpc_v2_deferred_config_sync');
            }
            return;
        }
        $claim = wpc_policy_config_claim();
        if ($claim === null) {
            if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                && !wp_next_scheduled('wpc_v2_deferred_config_sync')) {
                wp_schedule_single_event(time() + 60, 'wpc_v2_deferred_config_sync');
            }
            return;
        }

        $settings_sync = get_option('wpc_v2_settings_sync_pending');
        $retry_at = 0;
        if ($settings_sync && !wp_next_scheduled('wpc_v2_deferred_config_sync')) {
            $retry_at = time() + 120;
            wp_schedule_single_event($retry_at, 'wpc_v2_deferred_config_sync');
        }
        try {
            if (function_exists('set_transient')) {
                set_transient('wpc_v2_deferred_sync_lock', 1, 60);
            }
            if ($settings_sync && wpc_v2_get_zone_id() === '') {
                wpc_v2_resolve_zone_id();
            }
            $zid = wpc_v2_sync_zone_identity();
            if ($zid === '') {
                if (wpc_v2_sync_is_zoneless() && function_exists('wpc_v2_get_apikey') && (string) wpc_v2_get_apikey() !== '') {
                    $zoneless_before = (int) get_option('wpc_v2_config_synced_at', 0);
                    $result = wpc_v2_config_sync_zones([], true, $claim);
                    if ($settings_sync) {
                        wpc_v2_settings_sync_settle($settings_sync, $retry_at, !empty($result['ok']));
                    }
                    if ((int) get_option('wpc_v2_config_synced_at', 0) > $zoneless_before) {
                        delete_option('wpc_v2_force_provision');
                        delete_option('wpc_v2_force_provision_fails');
                    }
                } elseif ($settings_sync) {
                    wpc_v2_settings_sync_settle($settings_sync, $retry_at, true);
                }
                return;
            }

            $before = (int) get_option('wpc_v2_config_synced_at', 0);
            $result = wpc_v2_config_sync_lazy_enabled(
                $zid,
                function_exists('wpc_v2_get_lazy_enabled') ? wpc_v2_get_lazy_enabled() : false,
                $claim
            );
            if ($settings_sync) {
                wpc_v2_settings_sync_settle($settings_sync, $retry_at, !empty($result['ok']));
            }

            if ((int) get_option('wpc_v2_config_synced_at', 0) > $before) {
                if (!function_exists('wpc_cf_cname_sync_owed') || !wpc_cf_cname_sync_owed()) {
                    delete_option('wpc_v2_force_provision');
                }
                delete_option('wpc_v2_force_provision_fails');
            } elseif (($result['reason'] ?? '') !== 'claim_lost' && get_option('wpc_v2_force_provision')) {
                $fp_fails = (int) get_option('wpc_v2_force_provision_fails', 0) + 1;
                if ($fp_fails >= 3) {
                    delete_option('wpc_v2_force_provision');
                    delete_option('wpc_v2_force_provision_fails');
                    error_log('[WPC v2] force-provision circuit-breaker tripped after ' . $fp_fails . ' failed /v2/config attempts — backing off the inline admin_init retry (cron + manual refresh still retry).');
                } else {
                    update_option('wpc_v2_force_provision_fails', $fp_fails, false);
                }
            }
        } finally {
            wpc_policy_config_release($claim);
        }
    }
}
add_action('wpc_v2_deferred_config_sync', 'wpc_v2_run_deferred_config_sync');

function wpc_v2_settings_sync_settle($pending, $retry_at, $ok)
{
    wp_cache_delete('wpc_v2_settings_sync_pending', 'options');
    if (get_option('wpc_v2_settings_sync_pending') !== $pending) {
        return;
    }
    if ($ok) {
        delete_option('wpc_v2_settings_sync_pending');
        $cname = get_option('wpc_cf_cname_synced');
        if (is_array($cname) && array_key_exists('witness', $cname) && $cname['witness'] === null
            && ($cname['cname'] ?? '') === wpc_cf_cname_emit_host() && (int) ($cname['asks'] ?? 0) < 5) {
            return;
        }
    }
    if ($retry_at && ($ok || get_transient('wpc_v2_zone_resolve_backoff'))) {
        wp_unschedule_event($retry_at, 'wpc_v2_deferred_config_sync');
        if (!$ok) {
            wp_schedule_single_event(time() + 6 * HOUR_IN_SECONDS, 'wpc_v2_deferred_config_sync');
        }
    }
}


if (!function_exists('wpc_v2_zone_unprovisioned')) {

    // CF-direct (non-numeric cname) zones have no Bunny AVIF-Vary field → never flagged here (they use
    // the cname-verified lane), so they can't loop.
    function wpc_v2_zone_unprovisioned()
    {
        if (!function_exists('wpc_v2_get_zone_id') || !function_exists('get_option')) return false;
        $zid = (string) wpc_v2_get_zone_id();
        if ($zid === '' || !ctype_digit($zid)) return false;
        return get_option('wpc_v2_orch_nav_' . sanitize_key($zid)) !== '1';
    }
}

if (!function_exists('wpc_v2_provision_ensure_bg')) {


    function wpc_v2_provision_ensure_bg($reason)
    {
        if (!function_exists('wpc_v2_run_deferred_config_sync') || !function_exists('wpc_v2_get_zone_id')) {
            return false;
        }


        $force  = (bool) get_option('wpc_v2_force_provision');
        $unprov = wpc_v2_zone_unprovisioned();
        if (!$force && !$unprov) return false;

        $attempts = (int) get_option('wpc_v2_selfheal_attempts', 0);
        if ($attempts >= 12) return false;

        // Pace: at most one self-heal sync per 2 min (run_deferred's own 60s lock also guards races).
        if (function_exists('get_transient') && get_transient('wpc_v2_selfheal_backoff')) return false;
        if (function_exists('set_transient')) set_transient('wpc_v2_selfheal_backoff', 1, 120);

        update_option('wpc_v2_force_provision', 1, false);
        update_option('wpc_v2_selfheal_attempts', $attempts + 1, false);
        error_log(sprintf('[WPC v2 selfheal] ensure_bg reason=%s force=%d unprov=%d attempt=%d',
            (string) $reason, $force ? 1 : 0, $unprov ? 1 : 0, $attempts + 1));
        // Rule: a zone that is unprovisioned or owed a sync gets /v2/config re-sent, at
        // most twelve times. Each arm is logged; `last:1` marks the twelfth, after which the
        // heal stops asking and only a force-provision click or an upgrade resets it.
        if (function_exists('wpc_belt_receipt')) {
            wpc_belt_receipt('provision-ensure', ['reason' => (string) $reason, 'force' => $force ? 1 : 0,
                'unprov' => $unprov ? 1 : 0, 'attempt' => $attempts + 1,
                'last' => ($attempts + 1) >= 12 ? 1 : 0], false, '');
        }

        wpc_v2_run_deferred_config_sync();


        return true;
    }
}


if (function_exists('add_filter')) {
    add_filter('heartbeat_received', function ($response, $data) {
        if (function_exists('current_user_can') && current_user_can('manage_options')
            && function_exists('wpc_v2_provision_ensure_bg')) {
            wpc_v2_provision_ensure_bg('heartbeat');
        }
        return $response;
    }, 10, 2);
}

// Probe the CF custom cname; if live, PROMOTE the emit-gate (wpc_cf_cname_verified=1) so the front-end
// serves the cname. Only under WPC_CF_CNAME_GATE_LEGACY: the gate otherwise answers from the
// orchestrator's witness alone (wpc_cf_cname_verified_ok), and the site's own probe answered 200 on
// sites whose row had no cname while the pods bounced every asset (ticket 11975). Outside the switch
// the probe decided nothing and cost a 3 s request per caller, so it does not run.
// Bounded: 1 probe, 3s, throttled 2 min, no-op once verified.
if (!function_exists('wpc_v2_cf_cname_reverify')) {
    function wpc_v2_cf_cname_reverify($throttle = true)
    {
        if (!function_exists('get_option') || !wpc_cf_cname_gate_legacy()) return false;
        $v = get_option('wpc_cf_cname_verified');
        if ($v === '1' || $v === 1) return false;
        $cfc = defined('WPS_IC_CF_CNAME') ? trim((string) get_option(WPS_IC_CF_CNAME)) : '';
        if ($cfc === '') return false;
        $cf = defined('WPS_IC_CF') ? get_option(WPS_IC_CF) : false;
        if (!is_array($cf) || empty($cf['settings']['cdn'])) return false; // CF-delivered zones; token NOT required — verifyCfCnameLive is a pure HTTP probe
        if ($throttle && function_exists('get_transient') && get_transient('wpc_cf_reverify_bk')) return false;
        // Durable floor across ALL legs (incl. the externally-drivable healthcheck bypass)
        $wpc_rvat = (int) get_option('wpc_cf_reverify_at');
        if (time() - $wpc_rvat < 120) return false;
        update_option('wpc_cf_reverify_at', time(), false);
        if (function_exists('set_transient')) set_transient('wpc_cf_reverify_bk', 1, 120);
        if (!class_exists('WPC_CloudflareAPI') && defined('WPS_IC_DIR')) { @include_once WPS_IC_DIR . '/addons/cf-sdk/cf-sdk.php'; }
        if (!class_exists('WPC_CloudflareAPI')) return false;
        $api = new WPC_CloudflareAPI(isset($cf['token']) ? $cf['token'] : '');
        if ($api && $api->verifyCfCnameLive($cfc, 1, 3)) {
            update_option('wpc_cf_cname_verified', 1, false); // PROMOTE — emit-gate now serves the CF cname
            // Under the legacy switch a local probe, not the orchestrator's witness, promotes the
            // emit gate and purges every page: the one exit here that changes what pages emit.
            if (function_exists('wpc_belt_receipt')) {
                wpc_belt_receipt('cname-promoted', ['host' => $cfc, 'via' => 'legacy-selfprobe', 'purge' => 'all'], false, '');
            }


            if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
                wps_ic_cache::removeHtmlCacheFiles('all');
            } elseif (function_exists('do_action')) {
                wpc_purge_foreign_caches(false, 'config-sync');
            }
            return true;
        }
        return false;
    }
}


if (!function_exists('wpc_v2_get_zone_id')) {
    function wpc_v2_get_zone_id(&$inputs = null)
    {


        $z = (string) wpc_delivery_read_option($inputs, 'wpc_v2_zone_id', '');
        if ($z !== '') return $z;


        $legacy_keys = ['wpc_zone_id', 'wpc_cdn_zone_id', 'wps_ic_zone_id'];
        foreach ($legacy_keys as $k) {
            $v = (string) wpc_delivery_read_option($inputs, $k, '');
            if ($v !== '') return $v;
        }

        return '';
    }
}


if (!function_exists('wpc_v2_orch_witness_cname_keys')) {
    function wpc_v2_orch_witness_cname_keys(&$inputs = null)
    {
        if (!function_exists('get_option')) return [];
        $cands = [];

        // CF cname-save identity — the verified CF emit host.
        if (defined('WPS_IC_CF_CNAME')) {
            $cf = trim((string) wpc_delivery_read_option($inputs, WPS_IC_CF_CNAME));
            if ($cf !== '') $cands[] = $cf;
        }
        // Deferred-sync identity (wpc_v2_run_deferred_config_sync).
        $cc = trim((string) wpc_delivery_read_option($inputs, 'ic_custom_cname'));
        if ($cc !== '') {
            $cands[] = $cc;
        } else {
            $zn = trim((string) wpc_delivery_read_option($inputs, 'ic_cdn_zone_name'));
            if ($zn !== '') $cands[] = $zn;
        }

        return array_values(array_unique(array_filter($cands, 'strlen')));
    }
}


if (!function_exists('wpc_v2_zone_cdn_disabled')) {
    function wpc_v2_zone_cdn_disabled(&$inputs = null)
    {
        if (!function_exists('get_option') || !function_exists('wpc_v2_get_zone_id')) return false;
        $sk = function_exists('sanitize_key');
        // PRIMARY: numeric Bunny PZ / legacy zone_id. A numeric-PZ zone matches here and NEVER reaches
        // the cname fallback. Read returns the stored disabled value.
        $zone = (string) wpc_v2_get_zone_id($inputs);
        if ($zone !== '') {
            $v = wpc_delivery_read_option($inputs, 'wpc_v2_orch_cdn_disabled_' . ($sk ? sanitize_key($zone) : $zone), null);
            // A present primary witness is authoritative (incl. an explicit '0') — do NOT fall through.
            if ($v !== null) {
                return ($v === '1' || $v === 1 || $v === true);
            }
        }


        if (function_exists('wpc_v2_orch_witness_cname_keys')) {
            foreach (wpc_v2_orch_witness_cname_keys($inputs) as $cn) {
                $v = wpc_delivery_read_option($inputs, 'wpc_v2_orch_cdn_disabled_' . ($sk ? sanitize_key($cn) : $cn), null);
                if ($v !== null) {
                    return ($v === '1' || $v === 1 || $v === true);
                }
            }
        }
        return false;
    }
}

if (!function_exists('wpc_v2_zone_src_hints')) {

    function wpc_v2_zone_src_hints()
    {
        if (!function_exists('get_option') || !function_exists('wpc_v2_get_zone_id')) return null;
        $sk = function_exists('sanitize_key');
        $zone = (string) wpc_v2_get_zone_id();
        if ($zone !== '') {
            $v = get_option('wpc_v2_orch_src_hints_' . ($sk ? sanitize_key($zone) : $zone), null);
            if ($v !== null) return ($v === '1' || $v === 1 || $v === true);
        }
        if (function_exists('wpc_v2_orch_witness_cname_keys')) {
            foreach (wpc_v2_orch_witness_cname_keys() as $cn) {
                $v = get_option('wpc_v2_orch_src_hints_' . ($sk ? sanitize_key($cn) : $cn), null);
                if ($v !== null) return ($v === '1' || $v === 1 || $v === true);
            }
        }
        return null;
    }
}


if (!function_exists('wpc_v2_auto_disable_enabled')) {
    function wpc_v2_auto_disable_enabled(&$inputs = null)
    {
        // Hard opt-out for resource-constrained hosts (tiny VPS, low max_children) — define in
        // wp-config: define('WPC_DISABLE_AUTO_RESILIENCE', true); kills the probe + override entirely.
        if (defined('WPC_DISABLE_AUTO_RESILIENCE') && WPC_DISABLE_AUTO_RESILIENCE) return false;
        if (!function_exists('get_site_option')) return false;


        $stored = get_site_option('wpc_cdn_auto_disable', false);
        $enabled = (bool) apply_filters('wpc_cdn_auto_disable', (bool) $stored);
        if ($inputs !== null) {
            wpc_delivery_record_option($inputs, 'wpc_cdn_auto_disable', $stored, null, true);
            wpc_delivery_record_decision($inputs, 'wpc_cdn_auto_disable', (bool) $stored, $enabled);
        }
        return $enabled;
    }
}

if (!function_exists('wpc_v2_zone_auto_disabled')) {
    /** True when the liveness state machine has demoted this zone to origin-only ("down"). */
    function wpc_v2_zone_auto_disabled(&$inputs = null)
    {
        if (!wpc_v2_auto_disable_enabled($inputs) || !function_exists('wpc_v2_get_zone_id')) return false;
        $zone = (string) wpc_v2_get_zone_id($inputs);
        if ($zone === '') return false;
        $key = 'wpc_v2_auto_disable_' . (function_exists('sanitize_key') ? sanitize_key($zone) : $zone);
        return wpc_delivery_read_option($inputs, $key, 'up') === 'down';
    }
}

if (!function_exists('wpc_cdn_norm_host')) {
    /** Normalize a host for cross-site comparison: lowercase, trim, strip a leading "www." */
    function wpc_cdn_norm_host($h)
    {
        $h = strtolower(trim((string) $h));
        return preg_replace('/^www\./', '', $h);
    }
}

if (!function_exists('wpc_cdn_zone_naming_affinity_ok')) {

    function wpc_cdn_zone_naming_affinity_ok($zone, $host)
    {
        $label = strtok(strtolower((string) $zone), '.');
        if ($label === false || $label === '') return true;
        $host = strtolower(trim((string) $host));


        $bare = preg_replace('/^www\./', '', $host);
        $candidates = array_unique([
            preg_replace('/[^a-z0-9]/', '', $host),
            preg_replace('/[^a-z0-9]/', '', $bare),
            preg_replace('/[^a-z0-9]/', '', 'www' . $bare),
        ]);
        foreach ($candidates as $key) {
            if ((string) $key === '') continue;
            $n = min(strlen($label), strlen($key));
            $lcp = 0;
            while ($lcp < $n && $label[$lcp] === $key[$lcp]) $lcp++;
            if (!((strlen($label) - $lcp) > 10 && $lcp < 4)) return true;
        }
        return false;
    }
}

if (!function_exists('wpc_cdn_zone_is_foreign')) {

    function wpc_cdn_zone_is_foreign(&$inputs = null)
    {
        if (!function_exists('get_option') || !function_exists('home_url')) return false;
        $zone = strtolower(trim((string) wpc_delivery_read_option($inputs, 'ic_cdn_zone_name', '')));
        if ($zone === '' || !preg_match('/\.zapwp\.(?:com|net)$/', $zone)) return false;
        if (trim((string) wpc_delivery_read_option($inputs, 'ic_custom_cname', '')) !== '') return false;
        $cfc = defined('WPS_IC_CF_CNAME') ? trim((string) wpc_delivery_read_option($inputs, WPS_IC_CF_CNAME, '')) : '';
        $cf  = defined('WPS_IC_CF') ? wpc_delivery_read_option($inputs, WPS_IC_CF) : false;
        if ($cfc !== '' && is_array($cf) && !empty($cf['settings']['cdn'])) return false;
        $check = (bool) apply_filters('wpc_zone_affinity_check', true, $zone);
        if ($inputs !== null) wpc_delivery_record_decision($inputs, 'wpc_zone_affinity_check', true, $check);
        if (!$check) return false;
        $host_raw = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
        if ($host_raw === '') return false;
        $stamp = wpc_cdn_norm_host((string) wpc_delivery_read_option($inputs, 'ic_cdn_zone_name_host', ''));
        if ($stamp !== '') return ($stamp !== wpc_cdn_norm_host($host_raw));
        return !wpc_cdn_zone_naming_affinity_ok($zone, $host_raw);
    }
}

if (!function_exists('wpc_cf_cname_wait')) {
    /**
     * Whether the CDN waits for the Cloudflare cname: a CF-direct zone (the customer's own cdn.*
     * host on their Cloudflare zone) emits that host only once the orchestrator has answered
     * cname_verified for it, so until then the zone is suppressed and pages serve origin URLs.
     * The wait has no end of its own: a cname whose DNS record was never created answers false at
     * every sync for as long as the record is missing (mahala.rs, ticket 25276).
     */
    function wpc_cf_cname_wait(&$inputs = null)
    {
        $read = function ($name, ...$fallback) use (&$inputs) {
            return function_exists('wpc_delivery_read_option') ? wpc_delivery_read_option($inputs, $name, ...$fallback) : get_option($name, ...$fallback);
        };
        $cfc = (defined('WPS_IC_CF_CNAME') && function_exists('get_option')) ? trim((string) $read(WPS_IC_CF_CNAME, '')) : '';
        $cf  = (defined('WPS_IC_CF') && function_exists('get_option')) ? $read(WPS_IC_CF) : false;
        $ver = function_exists('get_option') ? $read('wpc_cf_cname_verified') : '1';
        return ($cfc !== '' && is_array($cf) && !empty($cf['settings']['cdn']) && $ver !== '1' && $ver !== 1);
    }
}

if (!function_exists('wpc_v2_zone_cdn_suppressed')) {

    function wpc_v2_zone_cdn_suppressed(&$inputs = null)
    {
        if (isset($_GET['cdn']) && (string) $_GET['cdn'] === '0' && isset($_GET['wpcnc'])) {
            return true;
        }
        return wpc_v2_zone_cdn_suppressed_site($inputs);
    }
}

if (!function_exists('wpc_v2_zone_cdn_suppressed_site')) {

    function wpc_v2_zone_cdn_suppressed_site(&$inputs = null)
    {
        if (function_exists('wpc_policy_serve') && wpc_policy_serve($inputs) === 'origin') {
            return true;
        }


        static $account_cdn_off = null;
        static $account_inputs = [];
        if ($account_cdn_off === null) {
            $allow_live = function_exists('get_option') ? wpc_delivery_read_option($account_inputs, 'wps_ic_allow_live', 'unset') : 'unset';
            $account_cdn_off = ($allow_live !== 'unset' && !$allow_live);
        }
        if ($inputs !== null) $inputs = array_merge($inputs, $account_inputs);
        if ($account_cdn_off) return true;


        static $cfwait = null;
        static $cf_inputs = [];
        if ($cfwait === null) {
            $cfwait = wpc_cf_cname_wait($cf_inputs);
        }
        if ($inputs !== null) $inputs = array_merge($inputs, $cf_inputs);
        if ($cfwait) return true;


        static $foreign = null;
        static $foreign_inputs = [];
        if ($foreign === null) {
            $foreign = (function_exists('wpc_cdn_zone_is_foreign') && wpc_cdn_zone_is_foreign($foreign_inputs));
        }
        if ($inputs !== null) $inputs = array_merge($inputs, $foreign_inputs);
        if ($foreign) return true;
        if (class_exists('WPC_Delivery_Resolver') && !WPC_Delivery_Resolver::zone_ready($inputs)) return true;
        return (function_exists('wpc_v2_zone_cdn_disabled') && wpc_v2_zone_cdn_disabled($inputs))
            || (function_exists('wpc_v2_zone_auto_disabled') && wpc_v2_zone_auto_disabled($inputs));
    }
}

if (!function_exists('wpc_v2_cdn_canary_url')) {

    function wpc_v2_cdn_canary_url()
    {
        $cached = get_option('wpc_v2_cdn_canary', '');
        if (is_string($cached) && $cached !== '') return $cached;
        $zone = (string) get_option('ic_cdn_zone_name', '');
        if ($zone === '' || !function_exists('get_posts')) return '';


        $ids = get_posts(['post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 20, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC', 'suppress_filters' => true]);
        foreach ((array) $ids as $id) {
            $path = function_exists('get_attached_file') ? get_attached_file($id) : '';
            if ($path && @is_file($path)) {
                $url = wp_get_attachment_url($id);
                if ($url) {
                    $canary = 'https://' . $zone . '/m:0/a:' . $url;
                    update_option('wpc_v2_cdn_canary', $canary, false);
                    return $canary;
                }
            }
        }
        return '';
    }
}

if (!function_exists('wpc_v2_auto_disable_purge')) {
    /**
     * Purges when the plugin stops or resumes emitting zone URLs. Stopping purges hard and reaches
     * every HTML layer (local copies, Varnish, the host caches that listen on wps_ic_purge_all_cache,
     * Cloudflare), whatever purge ran moments before (neither the fold into an earlier purge of
     * everything nor the foreign-cache throttle applies to it): a soft purge keeps serving the
     * stored copy while it rewarms, and that copy links the URLs the zone just failed on. An account
     * unsuspend purges hard the same way. Resuming zone URLs passes
     * null (soft): the stored copies link the origin, which still works while they rewarm, so only
     * the plugin's own copies are marked stale (removed, in the window after an update before a hard
     * purge has recorded the version: wpc_purge_is_soft); Varnish, the host caches that listen on
     * wps_ic_purge_all_cache and Cloudflare are not asked.
     */
    function wpc_v2_auto_disable_purge($mode = 'hard')
    {
        if ($mode === null) {
            if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
                wps_ic_cache::removeHtmlCacheFiles('all', '', '', null, false);
            }
        } elseif (function_exists('wpc_r2_purge_html_layers')) {
            $hard = $mode === 'hard';
            $everyLayer = function () {
                return 0;
            };
            if ($hard) {
                add_filter('wpc_purge_all_coalesce_window', $everyLayer, PHP_INT_MAX);
                add_filter('wpc_foreign_purge_window_s', $everyLayer, PHP_INT_MAX);
            }
            try {
                wpc_r2_purge_html_layers($mode);
            } finally {
                if ($hard) {
                    remove_filter('wpc_purge_all_coalesce_window', $everyLayer, PHP_INT_MAX);
                    remove_filter('wpc_foreign_purge_window_s', $everyLayer, PHP_INT_MAX);
                }
            }
        } elseif (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
            wps_ic_cache::removeHtmlCacheFiles('all', '', '', $mode);
        } elseif (function_exists('do_action')) {
            wpc_purge_foreign_caches(false, 'config-sync');
        }
    }
}

if (!function_exists('wpc_v2_record_liveness')) {

    function wpc_v2_record_liveness($zone, $ok, $class = '', $redirect_reason = '')
    {
        $zk = function_exists('sanitize_key') ? sanitize_key($zone) : $zone;
        $state_key   = 'wpc_v2_auto_disable_' . $zk;
        $fail_key    = 'wpc_v2_auto_disable_fails_' . $zk;
        $ok_key      = 'wpc_v2_auto_disable_oks_' . $zk;
        $flip_key    = 'wpc_v2_auto_disable_flipped_' . $zk;
        $lastfail_key = 'wpc_v2_auto_disable_lastfail_' . $zk;
        $reason_key  = 'wpc_v2_cdn_suppress_reason_' . $zk;
        $state = get_option($state_key, 'up');
        $now = time();
        // (OFPR) DEMOTE helper — one place sets state+reason+purge, so the N=1 fast-path and the
        // N=3 sustained path can't drift. $class is the probe classification (cdn_5xx / cdn_timeout /

        $wpc_demote = function () use ($state_key, $flip_key, $fail_key, $reason_key, $now, $zone, $class, $redirect_reason) {
            if (get_option($state_key, 'up') !== 'up') return;
            update_option($state_key, 'down', false);
            update_option($flip_key, $now, false);
            update_option($fail_key, 0, false);
            update_option($reason_key, ['reason' => 'cdn_unhealthy_selfcheck', 'class' => (string) $class, 'rr' => (string) $redirect_reason, 't' => $now], false);
            error_log('[WPC auto-disable] zone ' . $zone . ' DEMOTED to origin (cdn_unhealthy_selfcheck; class=' . (string) $class . ')');
            // Rule: a zone that fails its liveness canary serves from origin until it recovers.
            // The canary probes /m:0/a: on the zone host, not what pages emit, so each flip is logged.
            if (function_exists('wpc_belt_receipt')) {
                wpc_belt_receipt('cdn-liveness-demoted', ['zone' => (string) $zone, 'class' => (string) $class, 'rr' => (string) $redirect_reason], false, '');
            }
            wpc_v2_auto_disable_purge();
        };

        if ($ok) {
            update_option($fail_key, 0, false);
            if ($state === 'down') {
                $oks = (int) get_option($ok_key, 0) + 1;
                update_option($ok_key, $oks, false);
                $since_flip = $now - (int) get_option($flip_key, 0);
                $since_fail = $now - (int) get_option($lastfail_key, 0);


                if ($oks >= 2 && $since_flip >= 300 && $since_fail >= 300 && get_option($state_key, 'up') === 'down') {
                    update_option($state_key, 'up', false);
                    update_option($flip_key, $now, false);
                    update_option($ok_key, 0, false);
                    delete_option($reason_key); // (OFPR) clear the named reason on recovery
                    error_log('[WPC auto-disable] zone ' . $zone . ' RE-PROMOTED (CDN recovered)');
                    if (function_exists('wpc_belt_receipt')) {
                        wpc_belt_receipt('cdn-liveness-repromoted', ['zone' => (string) $zone, 'oks' => $oks, 'down_s' => $since_flip], false, '');
                    }
                    wpc_v2_auto_disable_purge(null);
                }
            }
        } else {
            update_option($ok_key, 0, false);
            $prev_fail = (int) get_option($lastfail_key, 0);
            update_option($lastfail_key, $now, false);


            if ($state === 'up' && $class === 'cdn_5xx' && apply_filters('wpc_liveness_hard5xx_fastpath', true)) {
                $wpc_demote();
                return;
            }


            if ($state === 'up' && ($now - $prev_fail) >= 60) {
                $fails = (int) get_option($fail_key, 0) + 1;
                update_option($fail_key, $fails, false);
                if ($fails >= 3) {
                    $wpc_demote();
                }
            }
        }
    }
}

if (!function_exists('wpc_v2_cdn_selfcheck_admin_notice')) {
    /**
     * (OFPR ask #2) wp-admin notice when the self-check floor has bypassed the CDN. Explains the
     * state (site working, served origin-local, not broken), that it auto-restores, and the
     * whitelist/pin path. Admin-only; shown only while actually suppressed via self-check.
     */
    function wpc_v2_cdn_selfcheck_admin_notice()
    {
        if (!function_exists('wpc_set_state_notice')) return;
        if (!function_exists('wpc_v2_zone_auto_disabled') || !wpc_v2_zone_auto_disabled() || !function_exists('wpc_v2_cdn_suppression_reason')) { wpc_clear_state_notice('cdn_bypass'); return; }
        $r = wpc_v2_cdn_suppression_reason();
        if (!is_array($r) || ($r['reason'] ?? '') !== 'cdn_unhealthy_selfcheck') { wpc_clear_state_notice('cdn_bypass'); return; }
        $class = isset($r['class']) ? (string) $r['class'] : '';
        $map = [
            'cdn_5xx'         => 'the CDN returned server errors',
            'cdn_timeout'     => 'the CDN was unreachable',
            'cdn_wrong_bytes' => 'the CDN returned non-image content (a firewall or challenge page)',
            'cdn_down'        => 'the CDN failed its health check',
        ];
        $why = isset($map[$class]) ? $map[$class] : 'the CDN failed its health check';
        wpc_set_state_notice('cdn_bypass', 'info', sprintf(__('CDN delivery is paused because %s. Images are served from this server meanwhile, and CDN delivery resumes on its own once the health check passes.', 'wp-compress-image-optimizer'), $why));
    }
    add_action('admin_init', 'wpc_v2_cdn_selfcheck_admin_notice', 30);
}

if (!function_exists('wpc_cf_verify_challenged_notice')) {
    /**
     * v7.21.14 — a challenged cname verification is surfaced in words, never held as a silent
     * cfwait forever-state. Shown only while: CF cname configured, still unverified, and the
     * probe recorded definitive challenge evidence in the last 48h.
     */
    function wpc_cf_verify_challenged_notice()
    {
        if (!function_exists('wpc_set_state_notice')) return;
        $cfc = defined('WPS_IC_CF_CNAME') ? trim((string) get_option(WPS_IC_CF_CNAME, '')) : '';
        $v = get_option('wpc_cf_cname_verified');
        $w = get_option('wpc_cf_verify_challenged2114');
        if ($cfc === '' || $v === '1' || $v === 1 || !is_array($w) || empty($w['t']) || (time() - (int) $w['t']) > 48 * 3600) { wpc_clear_state_notice('cf_challenge'); return; }
        $tokened = !empty($w['tokened']);
        $text = $tokened
            ? sprintf(__('Cloudflare is challenging verification of %s even with the bypass token attached. On a free Cloudflare plan this usually means Bot Fight Mode is on (Security > Bots); it honors no exception rules. Turn it off, or the site stays in origin-fallback mode (pages correct, delivery unoptimized).', 'wp-compress-image-optimizer'), $cfc)
            : sprintf(__('Cloudflare is challenging verification of %s. Press Refresh Connection so the bypass rule is written, then verification passes on its own. Until then the site runs in origin-fallback mode (pages correct, delivery unoptimized).', 'wp-compress-image-optimizer'), $cfc);
        wpc_set_state_notice('cf_challenge', 'warning', $text);
    }
    add_action('admin_init', 'wpc_cf_verify_challenged_notice', 30);
}

if (!function_exists('wpc_v2_cdn_suppression_reason')) {

    function wpc_v2_cdn_suppression_reason()
    {
        if (!function_exists('wpc_v2_get_zone_id')) return '';
        $zone = (string) wpc_v2_get_zone_id();
        if ($zone === '') return '';
        $zk = function_exists('sanitize_key') ? sanitize_key($zone) : $zone;
        $r = get_option('wpc_v2_cdn_suppress_reason_' . $zk, '');
        return is_array($r) ? $r : '';
    }
}

if (!function_exists('wpc_v2_maybe_probe_cdn_liveness')) {

    function wpc_v2_maybe_probe_cdn_liveness()
    {
        if (!wpc_v2_auto_disable_enabled() || !function_exists('wpc_v2_get_zone_id')) return;
        $zone = (string) wpc_v2_get_zone_id();
        if ($zone === '' || (string) get_option('ic_cdn_zone_name', '') === '') return;


        $s = defined('WPS_IC_SETTINGS') ? get_option(WPS_IC_SETTINGS) : [];
        if (!is_array($s) || empty($s['live-cdn']) || (string) $s['live-cdn'] !== '1') return;
        $zk = function_exists('sanitize_key') ? sanitize_key($zone) : $zone;
        if (get_transient('wpc_v2_cdn_liveness_check_' . $zk) !== false) return;

        // Yield to visitors: liveness probing can always wait for a calm box
        if (function_exists('wpc_under_pressure') && wpc_under_pressure()) {
            return;
        }

        // Durable belt: visitor path must not stampede probes on a flushed object cache
        $last_probe_at = (int) get_option('wpc_v2_liveness_probe_at');
        if (time() - $last_probe_at < 300) return;
        update_option('wpc_v2_liveness_probe_at', time(), false);

        $ttl = max(60, (int) apply_filters('wpc_liveness_lockout_ttl', 300)) + mt_rand(0, 120);
        $lv_honest = !function_exists('wpc_off_flag') || !wpc_off_flag('off_loopback_honest');
        if (!$lv_honest) {
            set_transient('wpc_v2_cdn_liveness_check_' . $zk, time(), $ttl);
        }
        $lv_sent = false;
        $lv_why = 'no-host';

        $lvp = wp_parse_url(admin_url('admin-ajax.php'));
        if (!empty($lvp['host'])) {
            $lv_https = (!empty($lvp['scheme']) && $lvp['scheme'] === 'https');
            $lv_port  = !empty($lvp['port']) ? (int) $lvp['port'] : ($lv_https ? 443 : 80);
            $lv_host  = (string) $lvp['host'];
            $lv_path  = (!empty($lvp['path']) ? $lvp['path'] : '/') . '?action=wpc_cdn_liveness_probe';
            $lv_body  = http_build_query(['zone_id' => $zone, 'nonce' => wp_create_nonce('wpc_cdn_liveness')]);
            $lv_req   = "POST {$lv_path} HTTP/1.1\r\nHost: {$lv_host}\r\nContent-Type: application/x-www-form-urlencoded\r\n"
                      . "Content-Length: " . strlen($lv_body) . "\r\nConnection: close\r\nUser-Agent: WPCLiveness/1.0\r\n\r\n" . $lv_body;
            // (OFPR) class_exists guard so the cron backstop below can call this in a DOING_CRON
            // context (wp-compress-cron.php loads instead of core) without fataling on an absent class.
            $lv_answers = [];
            $lv_have = class_exists('wps_ic_ajax') && method_exists('wps_ic_ajax', 'wpc_loopback_open_socket');
            $lv_fp = $lv_have ? wps_ic_ajax::wpc_loopback_open_socket($lv_host, $lv_port, $lv_https, 0.2, $lv_answers) : false;
            if ($lv_fp) { @stream_set_timeout($lv_fp, 0, 100000); @fwrite($lv_fp, $lv_req); @fclose($lv_fp); $lv_sent = true; }
            else { $lv_why = $lv_have ? wps_ic_ajax::loopback_unsent_reason($lv_answers) : 'no-socket-helper'; }
        }
        if ($lv_honest) {
            if ($lv_sent) {
                set_transient('wpc_v2_cdn_liveness_check_' . $zk, time(), $ttl);
            } elseif (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('liveness-unsent', '', '', ['zone' => $zone, 'reason' => $lv_why]);
            }
        }
    }
    add_action('template_redirect', 'wpc_v2_maybe_probe_cdn_liveness', 99);
}

if (!function_exists('wpc_v2_cdn_liveness_cron_boot')) {

    function wpc_v2_cdn_liveness_cron_boot()
    {
        if (!function_exists('wpc_v2_auto_disable_enabled') || !wpc_v2_auto_disable_enabled()) return;
        if (!wp_next_scheduled('wpc_v2_cdn_liveness_cron')) {
            wp_schedule_event(time() + 300, 'wpc_v2_15min', 'wpc_v2_cdn_liveness_cron');
        }
    }
    add_action('init', 'wpc_v2_cdn_liveness_cron_boot', 100);
    add_action('wpc_v2_cdn_liveness_cron', 'wpc_v2_maybe_probe_cdn_liveness');
    add_filter('cron_schedules', function ($s) {
        if (!isset($s['wpc_v2_15min'])) $s['wpc_v2_15min'] = ['interval' => 900, 'display' => 'WPC 15 min'];
        return $s;
    });
}

if (!function_exists('wpc_v2_cdn_liveness_probe_handler')) {
    /**
     * admin-ajax handler — runs OFF the visitor render path, so the blocking HEAD (2s cap) never
     * touches anyone's LCP. HEADs the canary; 5xx/error/timeout = a failure for the state machine.
     */
    function wpc_v2_cdn_liveness_probe_handler()
    {
        if (!wpc_v2_auto_disable_enabled()) wp_die('', '', ['response' => 200]);
        if (!check_ajax_referer('wpc_cdn_liveness', 'nonce', false)) wp_die('', '', ['response' => 200]);


        if (get_option('wpc_v2_loopback_ok', '0') !== '1') { update_option('wpc_v2_loopback_ok', '1', false); }
        $zone = isset($_POST['zone_id']) ? sanitize_text_field(wp_unslash($_POST['zone_id'])) : '';
        if ($zone === '') wp_die('', '', ['response' => 200]);
        $canary = wpc_v2_cdn_canary_url();
        if ($canary === '') wp_die('', '', ['response' => 200]);


        $timeout = (float) apply_filters('wpc_liveness_probe_timeout', 1.0);
        if ($timeout < 0.3) $timeout = 0.3;


        $r = wp_remote_get($canary, [
            'timeout'            => $timeout,
            'sslverify'          => false,
            'redirection'        => 0,
            'limit_response_size' => 2048,
        ]);
        $code  = (int) wp_remote_retrieve_response_code($r);
        $ctype = strtolower((string) wp_remote_retrieve_header($r, 'content-type'));
        $loc   = strtolower((string) wp_remote_retrieve_header($r, 'location'));
        $body  = (string) wp_remote_retrieve_body($r);
        $down  = is_wp_error($r) || $code >= 500 || $code === 0;


        $poison = '';
        if (!$down && $code !== 404) {
            $is_img    = (strpos($ctype, 'image/') === 0);
            $is_markup = ($ctype !== '' && (strpos($ctype, 'text/html') !== false || strpos($ctype, 'application/json') !== false));
            $chal_loc  = ($loc !== '' && (strpos($loc, '/.well-known/') !== false || strpos($loc, 'captcha') !== false || strpos($loc, 'challenge') !== false));
            $chal_body = ($body !== '' && (stripos($body, 'captcha') !== false || stripos($body, '.well-known') !== false || stripos($body, 'challenge') !== false || stripos($body, '"error"') !== false));
            if (!$is_img && ($is_markup || $chal_loc || $chal_body)) {
                $poison = $chal_loc ? 'challenge-redirect' : ($is_markup ? ('non-image-ctype:' . ($ctype !== '' ? $ctype : 'empty')) : 'challenge-body');
                $down   = true;
            }
        }
        if ($poison !== '') {
            update_option('wpc_v2_cdn_poison_reason', $poison, false);
        } elseif (!$down) {
            delete_option('wpc_v2_cdn_poison_reason');
        }

        // A 404 means the canary file was deleted (the edge IS up: it answered). Treat as alive, but
        // re-pick the canary after 3 consecutive 404s so the target self-heals.
        if (!$down && $code === 404) {
            $n404 = (int) get_option('wpc_v2_cdn_canary_404', 0) + 1;
            if ($n404 >= 3) { delete_option('wpc_v2_cdn_canary'); delete_option('wpc_v2_cdn_canary_404'); }
            else { update_option('wpc_v2_cdn_canary_404', $n404, false); }
        } elseif (!$down) {
            delete_option('wpc_v2_cdn_canary_404');
        }


        // WP_Error / code 0 (connect/timeout) = cdn_timeout. '' when alive.
        $wpc_class = '';
        if ($down) {
            if ($poison !== '')                       $wpc_class = 'cdn_wrong_bytes';
            elseif ($code >= 500)                     $wpc_class = 'cdn_5xx';
            elseif (is_wp_error($r) || $code === 0)   $wpc_class = 'cdn_timeout';
            else                                      $wpc_class = 'cdn_down';
        }
        // The CDN (cdn-mc) sets X-Redirect-Reason on every response since 2026-09-28
        // (shed_overloaded, never404_*, circuit_open_no_stale, ...), and it names why an answer was
        // not the asset; before it the record held only code and content type.
        wpc_v2_record_liveness($zone, !$down, $wpc_class, is_wp_error($r) ? '' : substr((string) wp_remote_retrieve_header($r, 'x-redirect-reason'), 0, 64));


        if (!get_transient('wpc_v2_foreign_cdn_checked') && function_exists('home_url')) {
            set_transient('wpc_v2_foreign_cdn_checked', 1, DAY_IN_SECONDS);
            $oh = wp_remote_head(home_url('/'), ['timeout' => 4, 'sslverify' => false, 'redirection' => 0, 'user-agent' => 'Mozilla/5.0 (WPCompress conflict-check)']);
            if (!is_wp_error($oh)) {
                $fc = '';
                if (wp_remote_retrieve_header($oh, 'x-sg-cdn') !== '')                $fc = 'SiteGround SG-CDN';
                elseif (wp_remote_retrieve_header($oh, 'cf-ray') !== '')              $fc = 'Cloudflare';
                elseif (wp_remote_retrieve_header($oh, 'x-amz-cf-id') !== '')         $fc = 'AWS CloudFront';
                elseif (wp_remote_retrieve_header($oh, 'x-fastly-request-id') !== '') $fc = 'Fastly';
                if ($fc !== '') { update_option('wpc_v2_foreign_cdn', $fc, false); }
                else { delete_option('wpc_v2_foreign_cdn'); }
            }
        }

        wp_die('', '', ['response' => 200]);
    }
    add_action('wp_ajax_nopriv_wpc_cdn_liveness_probe', 'wpc_v2_cdn_liveness_probe_handler');
    add_action('wp_ajax_wpc_cdn_liveness_probe', 'wpc_v2_cdn_liveness_probe_handler');
}

if (!function_exists('wpc_v2_asset_mime_probe_run')) {

    function wpc_v2_asset_mime_probe_run($probe_zone = '')
    {
        $probe_zone = preg_replace('#/.*$#', '', trim((string) $probe_zone));
        if ($probe_zone === '') {
            // No server-supplied zone (loopback handler path) → derive from config: CF cname (when CF
            // CDN on) → custom cname → pod zone. Same chain the render path resolves to.
            $cf_cname  = defined('WPS_IC_CF_CNAME') ? trim((string) get_option(WPS_IC_CF_CNAME, '')) : '';
            $cf_set    = defined('WPS_IC_CF') ? get_option(WPS_IC_CF) : false;
            $cf_cdn_on = is_array($cf_set) && !empty($cf_set['settings']['cdn']);
            $probe_zone = ($cf_cname !== '' && $cf_cdn_on)
                ? $cf_cname
                : (trim((string) get_option('ic_custom_cname', '')) ?: (string) get_option('ic_cdn_zone_name', ''));
            $probe_zone = preg_replace('#/.*$#', '', trim((string) $probe_zone));
        }
        if ($probe_zone === '') { delete_transient('wpc_v2_asset_probe_inflight'); return false; }
        // GET (not HEAD — pod HEAD handling unverified). 200 + text/css = a converged edge; image/css /
        // 403 / error = not yet. Body capped at 8KB.
        $probe_r  = wp_remote_get('https://' . $probe_zone . '/wp-includes/css/dist/block-library/style.min.css', ['timeout' => 3, 'sslverify' => false, 'redirection' => 2, 'limit_response_size' => 8192]);
        $probe_ct = is_wp_error($probe_r) ? '' : strtolower((string) wp_remote_retrieve_header($probe_r, 'content-type'));
        // v7.21.49 — A 200 WITH THE RIGHT MIME AND NO BYTES IS NOT A PROOF. ast.dei.so served
        // natural css paths as 200 text/css with EMPTY bodies (fonts 502) while unprovisioned:
        // header-only verdicts would have armed natural emission and every stylesheet on the
        // site would have loaded blank. The proof requires CSS-shaped bytes.
        $probe_body = is_wp_error($probe_r) ? '' : (string) wp_remote_retrieve_body($probe_r);
        $probe_css  = strlen($probe_body) >= 256 && strpos($probe_body, '{') !== false;
        $probe_ok = ((int) wp_remote_retrieve_response_code($probe_r) === 200) && (strpos($probe_ct, 'text/css') === 0) && $probe_css;
        delete_transient('wpc_v2_asset_probe_inflight');
        // RECORD THE REFUSAL, not just the verdict. The probe runs from the ORIGIN's egress IP,
        // which a CF zone may challenge even while every browser gets clean text/css — so "it
        // works when I curl it" and "the probe refuses" are both true and the difference is
        // invisible without the actual response. error_log is not readable from the panel.
        if (function_exists('update_option')) {
            update_option('wpc_v2_cf_asset_mime_last', [
                'at'   => time(),
                'zone' => $probe_zone,
                'code' => is_wp_error($probe_r) ? 0 : (int) wp_remote_retrieve_response_code($probe_r),
                'ct'   => $probe_ct,
                'err'  => is_wp_error($probe_r) ? substr((string) $probe_r->get_error_message(), 0, 120) : '',
                'srv'  => is_wp_error($probe_r) ? '' : substr((string) wp_remote_retrieve_header($probe_r, 'server'), 0, 40),
                // The CDN (cdn-mc) sets X-Redirect-Reason on every response since 2026-09-28
                // (shed_overloaded, never404_*, circuit_open_no_stale, ...), and it names why an answer was
                // not the asset; before it the record held only code and content type.
                'rr'   => is_wp_error($probe_r) ? '' : substr((string) wp_remote_retrieve_header($probe_r, 'x-redirect-reason'), 0, 64),
                'len'  => strlen($probe_body),
                'ok'   => $probe_ok ? 1 : 0,
            ], false);
        }
        if ($probe_ok) {
            update_option('wpc_v2_cf_asset_mime_ok', '1', true);
            update_option('wpc_v2_cf_asset_mime_ts', time(), true);
            delete_option('wpc_v2_cf_asset_mime_strikes');
            delete_transient('wpc_v2_cf_asset_mime_retry');
        } else {
            set_transient('wpc_v2_cf_asset_mime_retry', '0', 2 * HOUR_IN_SECONDS);
            // Revoke a STANDING proof only on a definitive answer from the edge — 4xx/5xx, or a 200
            // whose body is not CSS. A wp_error (local DNS/socket fault) proves nothing about the
            // zone and must never revoke. Two consecutive strikes, so one blip cannot flap the shape.
            $probe_code = is_wp_error($probe_r) ? 0 : (int) wp_remote_retrieve_response_code($probe_r);
            $probe_def  = ($probe_code >= 400) || ($probe_code === 200 && (strpos($probe_ct, 'text/css') !== 0 || !$probe_css));
            // A host's bot or country wall (an HTML page where a stylesheet was asked for, or 403 / 418
            // / 429) is not a blip: it answers every pull the same way, and the CDN may keep it as the
            // asset (gleninnesnews.com.au: SiteGround's sgcaptcha page held in Perma-Cache as a .css
            // and a .woff2, its 418 "Country Blocked" page served for the rest). One strike revokes it.
            $probe_challenged = in_array($probe_code, [403, 418, 429], true)
                || ($probe_code >= 200 && $probe_code < 300 && strpos($probe_ct, 'text/html') === 0);
            if ($probe_def && (string) get_option('wpc_v2_cf_asset_mime_ok', '') === '1') {
                $probe_strikes = (int) get_option('wpc_v2_cf_asset_mime_strikes', 0) + 1;
                if ($probe_challenged || $probe_strikes >= (int) apply_filters('wpc_natural_proof_strikes', 2)) {
                    delete_option('wpc_v2_cf_asset_mime_ok');
                    delete_option('wpc_v2_cf_asset_mime_ts');
                    delete_option('wpc_v2_cf_asset_mime_strikes');
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('natural-proof', '', '', ['revoked' => 1, 'code' => $probe_code, 'challenged' => $probe_challenged ? 1 : 0]);
                    }
                    // Revoking only changes what the next render emits. Every stored page still links its
                    // css/js/fonts on the zone, so without a purge the broken copies keep serving until
                    // something else clears them (gleninnesnews.com.au kept them until a manual purge).
                    wpc_v2_auto_disable_purge();
                } else {
                    update_option('wpc_v2_cf_asset_mime_strikes', $probe_strikes, false);
                }
            }
        }
        error_log('[WPC NaturalAssets] cf_asset_mime_probe ct=' . ($probe_ct !== '' ? $probe_ct : 'error') . ' ok=' . (int) $probe_ok);
        return (bool) $probe_ok;
    }
}

if (!function_exists('wpc_v2_asset_mime_probe_handler')) {
    /**
     * admin-ajax handler for the asset-MIME proof — runs in its OWN request (off the visitor render
     * path), so the ≤3s GET never touches anyone's TTFB. Fired by the non-blocking loopback in
     * wps_rewriteLogic::fire_asset_mime_probe_loopback() on a cold front-end render. The zone is derived
     * server-side inside the run fn; no client input is trusted.
     */
    function wpc_v2_asset_mime_probe_handler()
    {
        if (!check_ajax_referer('wpc_asset_mime', 'nonce', false)) wp_die('', '', ['response' => 200]);
        // Reaching here proves PHP-originated loopback to admin-ajax works on this host (ops signal).
        if (get_option('wpc_v2_loopback_ok', '0') !== '1') { update_option('wpc_v2_loopback_ok', '1', false); }
        wpc_v2_asset_mime_probe_run();
        wp_die('', '', ['response' => 200]);
    }
    add_action('wp_ajax_nopriv_wpc_asset_mime_probe', 'wpc_v2_asset_mime_probe_handler');
    add_action('wp_ajax_wpc_asset_mime_probe', 'wpc_v2_asset_mime_probe_handler');
}


if (!function_exists('wpc_v2_get_lazy_enabled')) {
    function wpc_v2_get_lazy_enabled()
    {


        if (!function_exists('wpc_get_optimization_mode')
            || wpc_get_optimization_mode() !== 'lazy_cdn') {
            return false;
        }
        $zone_id = function_exists('wpc_v2_get_zone_id') ? wpc_v2_get_zone_id() : '';
        return $zone_id !== '';
    }
}


/**
 * WP-CLI command: `wp wpc lazy-cdn enable` / `wp wpc lazy-cdn disable` /
 * `wp wpc lazy-cdn status`. For operators + canary customers + E2E testing
 * before the UI lands fully.
 */
if (defined('WP_CLI') && WP_CLI && !class_exists('WPC_V2_LazyCDN_CLI')) {
    class WPC_V2_LazyCDN_CLI
    {
        /**
         * Enable lazy_cdn delivery for this site's zone.
         *
         * ## EXAMPLES
         *     wp wpc lazy-cdn enable
         */
        public function enable()
        {
            $this->_toggle(true);
        }

        /**
         * Disable lazy_cdn delivery for this site's zone.
         */
        public function disable()
        {
            $this->_toggle(false);
        }

        /**
         * Show current state.
         */
        public function status()
        {
            $zone = wpc_v2_get_zone_id();
            $enabled = wpc_v2_get_lazy_enabled();
            \WP_CLI::log('zone_id:      ' . ($zone !== '' ? $zone : '(not configured)'));
            \WP_CLI::log('lazy_enabled: ' . ($enabled ? 'YES' : 'no'));
        }


        public function resync()
        {
            $zone = wpc_v2_get_zone_id();
            if ($zone === '') {
                \WP_CLI::error('No zone_id configured. Reconnect your API key first.');
                return;
            }
            $enabled = function_exists('wpc_v2_get_lazy_enabled') && wpc_v2_get_lazy_enabled();
            // Direct blocking POST (CLI has no UI to hang). wpc_v2_config_sync_lazy_enabled sends the
            // current lazy_enabled AND fires the config_changed apikey-cache purge on a 0→1 flip.
            $res = wpc_v2_config_sync_lazy_enabled($zone, $enabled);
            if (!empty($res['ok'])) {
                \WP_CLI::success(sprintf(
                    'Delivered lazy_enabled=%s for zone %s (orch HTTP %s). agencySites.lazy_cdn_active should now read %d.',
                    $enabled ? '1' : '0',
                    $zone,
                    isset($res['http_code']) ? $res['http_code'] : '2xx',
                    $enabled ? 1 : 0
                ));
            } elseif (wpc_v2_config_sync_busy($res)) {
                \WP_CLI::warning(sprintf(
                    'Re-sync busy, retry: a policy pull holds the shared claim (%s), so lazy_enabled=%s was not sent this time.',
                    $res['reason'],
                    $enabled ? '1' : '0'
                ));
            } else {
                \WP_CLI::error(sprintf(
                    'Re-sync did NOT land (orch %s / %s) — the orch never received lazy_enabled=%s. Retry, or check connectivity to the orchestrator.',
                    isset($res['http_code']) ? $res['http_code'] : '0',
                    isset($res['reason']) ? $res['reason'] : 'unknown',
                    $enabled ? '1' : '0'
                ));
            }
        }

        private function _toggle($enable)
        {
            $zone = wpc_v2_get_zone_id();
            if ($zone === '') {
                \WP_CLI::error('No zone_id configured. Reconnect your API key first.');
                return;
            }


            if (!defined('WPS_IC_SETTINGS')) {
                \WP_CLI::error('WPS_IC_SETTINGS not defined.');
                return;
            }
            $settings = get_option(WPS_IC_SETTINGS, []);
            if (!is_array($settings)) {
                $settings = [];
            }
            $was_lazy_cdn = (($settings['wpc_optimization_mode'] ?? '') === 'lazy_cdn');
            if ($enable && !wpc_sd_entitled()) {
                \WP_CLI::error('Smart Delivery is not available: it needs a connected site, a plan that includes it.');
                return;
            }
            if ($enable) {
                $settings['wpc_optimization_mode'] = 'lazy_cdn';
            } elseif ($was_lazy_cdn) {
                $settings['wpc_optimization_mode'] = 'legacy';
            }
            update_option(WPS_IC_SETTINGS, $settings);

            $now = function_exists('wpc_v2_get_lazy_enabled') && wpc_v2_get_lazy_enabled();
            \WP_CLI::success(
                ($enable ? 'Enabled' : 'Disabled') . ' lazy_cdn (Optimization Strategy) for zone '
                . $zone . ' — lazy_enabled now ' . ($now ? 'YES' : 'no')
                . '. Orch sync + pull handled by the settings hook.'
            );
        }
    }
    \WP_CLI::add_command('wpc lazy-cdn', 'WPC_V2_LazyCDN_CLI');
}


if (!function_exists('wpc_v2_maybe_sync_image_config')) {
    function wpc_v2_maybe_sync_image_config($old_value = null, $new_value = null)
    {


        $admin_ctx = wpc_settings_save_active() || (function_exists('is_admin') && is_admin())
            || (defined('WP_CLI') && WP_CLI)
            || (defined('DOING_CRON') && DOING_CRON);
        if (!$admin_ctx) {
            return;
        }
        if (!function_exists('wpc_v2_get_zone_id')) {
            return;
        }
        $cfg     = wpc_v2_local_image_config();
        $del     = wpc_v2_delivery_config();
        $new_sig = wpc_v2_image_config_signature($cfg, $del);
        $last    = (string) get_option('wpc_v2_synced_image_config', '');


        $lazy_was = is_array($old_value) && ((($old_value['wpc_optimization_mode'] ?? '')) === 'lazy_cdn');
        $lazy_now = is_array($new_value) && ((($new_value['wpc_optimization_mode'] ?? '')) === 'lazy_cdn');
        $lazy_changed = ($lazy_was !== $lazy_now);


        $sync_pending = (bool) get_option('wpc_v2_config_sync_pending', false);

        $cname_owed = function_exists('wpc_cf_cname_sync_owed') && wpc_cf_cname_sync_owed();

        if ($new_sig === $last && !$lazy_changed && !$sync_pending && !$cname_owed) {
            return;
        }
        $zone_id = wpc_v2_get_zone_id();
        $cf_direct_host = function_exists('wpc_cf_cname_emit_host') ? wpc_cf_cname_emit_host() : '';
        if (!ctype_digit((string) $zone_id) && $cf_direct_host === ''
            && ($zone_id !== '' || !wpc_v2_get_apikey())) {
            return;
        }
        if (wpc_settings_save_active() || $zone_id === '') {
            update_option('wpc_v2_settings_sync_pending', wp_generate_password(20, false, false), false);
            wpc_cache_first_log('config-sync-queued', '', '', ['resolve_zone' => $zone_id === '' ? 1 : 0]);
        }

        if ($lazy_now && !$lazy_was && !get_site_option('wpc_v2_pull_enabled', false)) {
            update_site_option('wpc_v2_pull_enabled', 1);
            error_log('[WPC ConfigSync] enabled wpc_v2_pull_enabled (lazy_cdn turned on via settings)');
        }


        if ($lazy_changed) {
            update_option('wpc_v2_force_provision', 1, false);
        }


        // The scheduled cron performs the same sync (reading the freshly-saved state) so the save returns
        // immediately, keeping full mirror/pending/retry bookkeeping.
        wpc_v2_schedule_config_sync();
    }
}
if (defined('WPS_IC_SETTINGS')) {
    add_action('update_option_' . WPS_IC_SETTINGS, 'wpc_v2_maybe_sync_image_config', 20, 2);
}
if (!function_exists('wpc_v2_auto_mode_sync')) {
    /** Auto Mode decides whether the service's default set reaches this site, so a change of it is owed to the service until a sync lands. */
    function wpc_v2_auto_mode_sync()
    {
        update_option('wpc_v2_config_sync_pending', 1, false);
        wpc_v2_schedule_config_sync();
    }
}
add_action('add_option_wpc_auto_mode', 'wpc_v2_auto_mode_sync', 20, 0);
add_action('update_option_wpc_auto_mode', 'wpc_v2_auto_mode_sync', 20, 0);

if (!function_exists('wpc_smart_delivery_serves_images')) {
    /**
     * Smart Delivery on means images are served: the save that turns the strategy on also turns
     * on the image types when all four are off, on a connected site whose plan allows images and
     * Smart Delivery, outside the local lane and any account CDN restriction. Later saves keep
     * whatever the user chose.
     */
    function wpc_smart_delivery_serves_images($value, $old_value)
    {
        if (wpc_settings_write_scope() === 'mode-default') {
            return $value;
        }
        if (!is_array($value) || ($value['wpc_optimization_mode'] ?? '') !== 'lazy_cdn') {
            return $value;
        }
        if (is_array($old_value) && ($old_value['wpc_optimization_mode'] ?? '') === 'lazy_cdn') {
            return $value;
        }
        if (!apply_filters('wpc_smart_delivery_serves_images', true)) {
            return $value;
        }
        if (class_exists('wps_ic_plan') && !wps_ic_plan::allows('images')) {
            return $value;
        }
        if (!wpc_sd_entitled()) {
            return $value;
        }
        if (get_option('wpc_delivery_lane') === 'local' && (string) ($value['live-cdn'] ?? '') !== '1') {
            return $value;
        }
        if (function_exists('wpc_caps_enabled') && is_array(get_option('wpc_caps')) && !wpc_caps_enabled('cdn')) {
            return $value;
        }
        $serve = (isset($value['serve']) && is_array($value['serve'])) ? $value['serve'] : [];
        if (!class_exists('WPC_Negotiated_Delivery') || WPC_Negotiated_Delivery::image_lane_on($value)) {
            return $value;
        }
        foreach (['jpg', 'png', 'gif', 'svg'] as $t) {
            $serve[$t] = '1';
        }
        $value['serve'] = $serve;
        $value['live-cdn'] = '1';
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('smart-delivery-images-on', '', '', []);
        }
        return $value;
    }
}
if (!function_exists('wpc_sd_mode_requires_plan')) {
    function wpc_sd_mode_requires_plan($value, $old_value)
    {
        if (!is_array($value) || ($value['wpc_optimization_mode'] ?? '') !== 'lazy_cdn') {
            return $value;
        }
        if (is_array($old_value) && ($old_value['wpc_optimization_mode'] ?? '') === 'lazy_cdn') {
            return $value;
        }
        if (!class_exists('wps_ic_plan') || wps_ic_plan::allows('smart_delivery')) {
            return $value;
        }
        if (is_array($old_value) && array_key_exists('wpc_optimization_mode', $old_value)) {
            $value['wpc_optimization_mode'] = $old_value['wpc_optimization_mode'];
        } else {
            unset($value['wpc_optimization_mode']);
        }
        return $value;
    }
}
if (defined('WPS_IC_SETTINGS')) {
    add_filter('pre_update_option_' . WPS_IC_SETTINGS, 'wpc_sd_mode_requires_plan', 4, 2);
    add_filter('pre_update_option_' . WPS_IC_SETTINGS, 'wpc_smart_delivery_serves_images', 5, 2);
}


if (!function_exists('wpc_v2_resolve_zone_id')) {
    function wpc_v2_resolve_zone_id()
    {
        // Already provisioned with a NUMERIC Bunny PZ id → nothing to do. A non-numeric value


        if (function_exists('wpc_v2_get_zone_id')) {
            $existing = wpc_v2_get_zone_id();
            if ($existing !== '' && ctype_digit((string) $existing)) {


                $host_foreign = function_exists('wpc_cdn_zone_is_foreign') && wpc_cdn_zone_is_foreign();
                if (!$host_foreign) return $existing;
                $hh_last = (int) get_option('ic_cdn_zone_hostheal_bk', 0);
                if ((time() - $hh_last) < 600) return $existing;
                update_option('ic_cdn_zone_hostheal_bk', time());
            }
        }

        $apikey   = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        $orch_url = function_exists('wpc_v2_orchestrator_url') ? wpc_v2_orchestrator_url() : '';
        if ($apikey === '' || $orch_url === '') return '';


        if (function_exists('get_transient') && get_transient('wpc_v2_zone_resolve_backoff')) {
            return '';
        }
        $backoff = function () {
            if (function_exists('set_transient')) {
                set_transient('wpc_v2_zone_resolve_backoff', 1, defined('HOUR_IN_SECONDS') ? 6 * HOUR_IN_SECONDS : 21600);
            }
        };

        // Same rule as the config sync: the zone is asked for only once a fresh credits answer
        // registers this address. A refusal backs off like a failed resolve, so an unanswered
        // check is not repeated on every admin page; a connect clears the back-off.
        if (!wpc_site_address_confirmed('zone-resolve')) {
            $backoff();
            return '';
        }

        $body_raw = wp_json_encode(['apikey' => $apikey]);
        if ($body_raw === false) { $backoff(); return ''; }
        $ts  = time();
        $sig = hash_hmac('sha256', $ts . '.' . hash('sha256', $body_raw), $apikey);

        $resp = wp_remote_post(rtrim($orch_url, '/') . '/v2/zone', [
            'timeout'   => 10,
            'sslverify' => true,
            'headers'   => [
                'Content-Type' => 'application/json',
                'X-WPC-Sig'    => 't=' . $ts . ',v1=' . $sig,
                'User-Agent'   => 'WPCompress/' . (defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '7.08.42'),
            ],
            'body' => $body_raw,
        ]);
        if (is_wp_error($resp)) { $backoff(); return ''; }
        $code = (int) wp_remote_retrieve_response_code($resp);
        if ($code < 200 || $code >= 300) { $backoff(); return ''; }

        $data = json_decode((string) wp_remote_retrieve_body($resp), true);
        $zone_id = '';
        if (is_array($data)) {
            // /v2/zone is FLAT (no zones[] array) and the id is an INT under zone_id (with zoneId/id
            // aliases). Cast to string; fall back to a zones[] shape only if a future response uses one.
            foreach (['zone_id', 'zoneId', 'id'] as $zk) {
                if (!empty($data[$zk])) { $zone_id = (string) $data[$zk]; break; }
            }
            if ($zone_id === '' && !empty($data['zones'][0]['zone_id'])) {
                $zone_id = (string) $data['zones'][0]['zone_id'];
            }
        }


        if (is_array($data)) {
            $zn = '';
            foreach (['zone_name', 'zone_hostname', 'hostname'] as $hk) {
                if (!empty($data[$hk]) && is_string($data[$hk])) { $zn = strtolower(trim($data[$hk])); break; }
            }


            $zn_src = isset($data['zone_name_source']) ? (string) $data['zone_name_source'] : '';
            if ($zn !== '' && $zn_src !== 'stored_fallback' && preg_match('~^[a-z0-9.-]+\.zapwp\.(?:com|net)$~', $zn)) {
                $cur_zone = strtolower(trim((string) get_option('ic_cdn_zone_name', '')));
                if ($zn !== $cur_zone) {
                    update_option('ic_cdn_zone_name', $zn);
                    error_log('[WPC ConfigSync] healed ic_cdn_zone_name ' . $cur_zone . ' -> ' . $zn . ' via /v2/zone (' . ($zn_src ?: 'authoritative') . ')');


                    if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'updateCSSHash')) {
                        wps_ic_cache::updateCSSHash(0);
                    } elseif (function_exists('do_action')) {
                        wpc_purge_foreign_caches(false, 'config-sync');
                    }
                }
                if (function_exists('home_url') && function_exists('wpc_cdn_norm_host')) {
                    update_option('ic_cdn_zone_name_host', wpc_cdn_norm_host((string) wp_parse_url(home_url(), PHP_URL_HOST)));
                }
            }
        }
        // Sanitize to the same shape sanitize_key() would accept downstream.
        $zone_id = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $zone_id);
        if ($zone_id === '') { $backoff(); return ''; }

        update_option('wpc_v2_zone_id', $zone_id, false);
        if (function_exists('delete_transient')) delete_transient('wpc_v2_zone_resolve_backoff');
        error_log('[WPC ConfigSync] auto-resolved zone_id=' . $zone_id . ' from apikey via /v2/zone');
        return $zone_id;
    }
}


// The deferred handler self-gates on a numeric zone_id, so it's a safe no-op on sites the healer couldn't fix.
add_action('admin_init', function () {
    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) return;
    $cur = defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '';
    if ($cur === '' || (string) get_option('wpc_v2_postupdate_sync_ver', '') === $cur) return;
    update_option('wpc_v2_postupdate_sync_ver', $cur, false);
    if (function_exists('delete_transient')) {
        delete_transient('wpc_v2_zone_resolve_backoff');
    }
    if (function_exists('wpc_v2_schedule_config_sync')) {
        wpc_v2_schedule_config_sync();
    } elseif (!wp_next_scheduled('wpc_v2_deferred_config_sync')) {
        wp_schedule_single_event(time() + 30, 'wpc_v2_deferred_config_sync');
    }
    // The post-update housekeeping (object-cache flush, asset-store GC, cron debloat) rides
    // its own event and also runs after this response is flushed, so the first admin request
    // after an update does not pay for it. The HTML layers are not purged here: the update
    // purged them hard already (wpc_upgrader_purge, or the version lane for an update the
    // upgrader never saw).
    if (!wp_next_scheduled('wpc_v2_postupdate_purge')) {
        wp_schedule_single_event(time() + 60, 'wpc_v2_postupdate_purge');
    }
    if (function_exists('spawn_cron')) {
        wpc_spawn_cron();
    }
    add_action('shutdown', 'wpc_v2_postupdate_purge_shutdown', PHP_INT_MAX);


    // Drop the stale option once so legacy 'failed' sites stop showing local-mode status display.
    if (function_exists('delete_option')) {
        delete_option('wpc-connectivity-status');
    }


    if (function_exists('get_option') && function_exists('update_option') && defined('WPS_IC_SETTINGS')) {
        $wpc_sh_set = get_option(WPS_IC_SETTINGS);
        if (is_array($wpc_sh_set) && !array_key_exists('emit-src-hints', $wpc_sh_set)) {
            $wpc_sh_set['emit-src-hints'] = '1';
            update_option(WPS_IC_SETTINGS, $wpc_sh_set);
        }
    }
    // v7.21.22 — the line carries its own cost receipt: a customer's "5-minute hang with
    // excessive memory" was unattributable because no upgrade-path line said how long IT took.
    error_log('[WPC ConfigSync] post-update one-shot (v' . $cur . '): healer backoff reset + deferred sync scheduled + object cache flushed (if persistent) + stale connectivity verdict cleared + src-hints baked-on backfill'
        . sprintf(' [t=%dms peak=%.0fM]',
            (int) round((microtime(true) - (isset($_SERVER['REQUEST_TIME_FLOAT']) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime(true))) * 1000),
            memory_get_peak_usage(true) / 1048576));
}, 19);

// Detached same-request runner: flush the response first, then purge in the dying worker.
// Only detachable SAPIs take this path — never risk a hanging admin tab elsewhere.
if (!function_exists('wpc_v2_postupdate_purge_shutdown')) {
    function wpc_v2_postupdate_purge_shutdown()
    {
        $fin = false;
        if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) {
            wpc_finish_request();
            $fin = true;
        } elseif (function_exists('litespeed_finish_request')) {
            @litespeed_finish_request();
            $fin = true;
        }
        if (!$fin) {
            return;
        }
        if (function_exists('ignore_user_abort')) {
            ignore_user_abort(true);
        }
        @set_time_limit(120);
        do_action('wpc_v2_postupdate_purge');
    }
}

// Post-update housekeeping, OFF the request path: object-cache flush, asset-store GC and cron
// debloat. The HTML layers, ours and the foreign page caches, are purged by the update's own
// owner (wpc_upgrader_purge / the version lane); this handler purged them all a second time.
add_action('wpc_v2_postupdate_purge', function () {
    try {
        // Collapse shutdown-runner + cron-event duplicates.
        $wpc_pp_at = (int) get_option('wpc_v2_pupurge_at', 0);
        if (time() - $wpc_pp_at < 120) {
            return;
        }
        update_option('wpc_v2_pupurge_at', time(), false);
        if (function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache() && function_exists('wp_cache_flush')) {
            if (function_exists('wpc_object_cache_flush')) { wpc_object_cache_flush('v2-postpurge'); } else { @wp_cache_flush(); }
        }
        // The asset stores under cache/wp-cio (css/js) have one collector; its rules are on
        // wpc_processed_copy_gc() (defines.php).
        if (function_exists('wpc_processed_copy_gc')) {
            wpc_processed_copy_gc();
        }
        // Cron debloat: drop accumulated per-URL pipeline events (chains re-arm
        // organically per visit; the cron row must stay small)
        if (function_exists('_get_cron_array') && function_exists('_set_cron_array')) {
            // ONE read, ONE write: wp_unschedule_event rewrites the whole cron blob per
            // call — on the bloated arrays this cleans, that was an O(N²) write burst
            $cron_array = (array) _get_cron_array();
            $cron_changed = false;
            $wpc_kept_warm = 0;
            foreach ($cron_array as $wpc_ts => $wpc_hooks) {
                foreach ((array) $wpc_hooks as $wpc_h => $wpc_events) {
                    // run_precache_cron_job: recurring event whose handler registration was
                    // removed (cache_warmup add_hooks is a stub) — fires forever into void
                    $wpc_drop_all = in_array($wpc_h, ['wpc_lcp_repull', 'wpc_combine_fonts_fetch', 'wpc_autopurge_check', 'run_precache_cron_job', 'wpc_v2_provheal_cron'], true);
                    $wpc_is_warm  = ($wpc_h === 'wpc_url_warm');
                    if (!$wpc_drop_all && !$wpc_is_warm) {
                        continue;
                    }
                    foreach ((array) $wpc_events as $wpc_sig => $wpc_ev) {
                        if ($wpc_is_warm && $wpc_kept_warm < 5 && (!function_exists('wpc_pipeline_key_junk') || empty($wpc_ev['args'][0]) || !wpc_pipeline_key_junk((string) $wpc_ev['args'][0]))) {
                            $wpc_kept_warm++;
                            continue;
                        }
                        unset($cron_array[$wpc_ts][$wpc_h][$wpc_sig]);
                        $cron_changed = true;
                        if (empty($cron_array[$wpc_ts][$wpc_h])) {
                            unset($cron_array[$wpc_ts][$wpc_h]);
                        }
                        if (empty($cron_array[$wpc_ts]) || (count($cron_array[$wpc_ts]) === 0)) {
                            unset($cron_array[$wpc_ts]);
                        }
                    }
                }
            }
            if ($cron_changed) {
                _set_cron_array($cron_array);
            }
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('postupdate-housekeeping', '', '', []);
        }
    } catch (\Throwable $e) {
    }
});


// Self-provision the zone on admin page loads (admin/admin-ajax context only — never a
// front-end visitor pageview). No-op the moment a zone_id exists; rate-limited on miss.
add_action('admin_init', function () {


    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) return;
    if (!function_exists('wpc_v2_get_zone_id')) return;
    if (get_option('wpc_v2_settings_sync_pending')) return;
    $z = (string) wpc_v2_get_zone_id();
    // Resolve when missing OR non-numeric: Bunny PZ ids are integers; a non-numeric value (test-mirror

    if ($z === '' || !ctype_digit($z)) {
        wpc_v2_resolve_zone_id();
        return;
    }


    if (function_exists('wpc_cdn_zone_is_foreign') && wpc_cdn_zone_is_foreign()) {
        wpc_v2_resolve_zone_id();
    }
}, 20);


add_action('admin_init', function () {
    if (!function_exists('wpc_v2_maybe_sync_image_config')) return;
    // Persistent pending flag set by a prior db_error deferral; cleared on the next clean success.
    if (!get_option('wpc_v2_config_sync_pending', false)) return;
    // Rate-limit re-attempts — the pending flag persists across admin loads, so throttle to ~15 min
    // (the backoff transient expiring just lets the next admin load try again; the flag never expires).
    if (function_exists('get_transient') && get_transient('wpc_v2_config_sync_retry_backoff')) return;
    if (function_exists('set_transient')) {
        set_transient('wpc_v2_config_sync_retry_backoff', 1, defined('MINUTE_IN_SECONDS') ? 15 * MINUTE_IN_SECONDS : 900);
    }
    wpc_v2_maybe_sync_image_config();
}, 21);


if (!function_exists('wpc_v2_config_heartbeat')) {
function wpc_v2_config_heartbeat()
{
    if (!function_exists('wpc_v2_config_sync_lazy_enabled') || !function_exists('wpc_v2_get_zone_id')) return;

    // Let the deferred-retry hook (priority 21) own the post-db_error case — don't double-POST.
    if (get_option('wpc_v2_config_sync_pending', false)) return;

    // Connected + a resolvable zone identity. Fire on apikey: a numeric Bunny PZ id OR a CF-fronted


    $apikey   = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
    $orch_url = function_exists('wpc_v2_orchestrator_url') ? wpc_v2_orchestrator_url() : '';
    if ($apikey === '' || $orch_url === '') return;
    $zone_id     = (string) wpc_v2_get_zone_id();
    $has_numeric = ($zone_id !== '' && ctype_digit($zone_id));
    $hb_cname    = trim((string) get_option('ic_custom_cname'));
    if ($hb_cname === '') $hb_cname = trim((string) get_option('ic_cdn_zone_name'));
    $zoneless = false;
    if (!$has_numeric && $hb_cname === '') {
        if (!function_exists('wpc_v2_sync_is_zoneless') || !wpc_v2_sync_is_zoneless()) return;
        $zoneless = true;
    }


    $force = $zoneless ? false : (bool) get_option('wpc_v2_force_provision', false);

    $ttl  = defined('DAY_IN_SECONDS') ? DAY_IN_SECONDS : 86400;
    $last = (int) get_option('wpc_v2_config_synced_at', 0);
    if ($zoneless) {
        $last = max($last, (int) get_option('wpc_v2_zoneless_sync_at', 0));
    }


    if (!$force && $last > 0 && (time() - $last) < $ttl) return;


    if ($force) {
        if (function_exists('get_transient') && get_transient('wpc_v2_config_force_backoff')) return;
        if (function_exists('set_transient')) {
            set_transient('wpc_v2_config_force_backoff', 1, defined('MINUTE_IN_SECONDS') ? 2 * MINUTE_IN_SECONDS : 120);
        }
    } else {
        if (function_exists('get_transient') && get_transient('wpc_v2_config_heartbeat_backoff')) return;
        if (function_exists('set_transient')) {
            set_transient('wpc_v2_config_heartbeat_backoff', 1, defined('HOUR_IN_SECONDS') ? HOUR_IN_SECONDS : 3600);
        }
    }

    // Force a re-POST (bypasses maybe_sync's unchanged-sig short-circuit). On 2xx it re-stamps


    wpc_v2_schedule_config_sync();
}
}
add_action('admin_init', 'wpc_v2_config_heartbeat', 22);


function wpc_v2_admin_cname_reverify($confirmed = false)
{
    // Rule: outside WPC_CF_CNAME_GATE_LEGACY the emit gate answers from the orchestrator's
    // witness alone, so this probe has nothing to promote. It ran anyway: a 3 s request every
    // 2 minutes for an admin while the cname was unverified, whose only results were a receipt
    // and the challenge witness (Connect, Refresh and the Cloudflare save still write that one).
    // wpc_v2_cf_cname_reverify() stopped probing outside the switch in 7.24.43; this is its copy.
    if (!wpc_cf_cname_gate_legacy()) return true;
    if (get_option('wpc_cf_cname_verified')) return true;
    $cfc = defined('WPS_IC_CF_CNAME') ? trim((string) get_option(WPS_IC_CF_CNAME)) : '';
    if ($cfc === '') return true;
    $cf = defined('WPS_IC_CF') ? get_option(WPS_IC_CF) : false;
    if (!is_array($cf) || empty($cf['settings']['cdn']) || empty($cf['token'])) return true;
    if (!$confirmed && function_exists('get_transient') && get_transient('wpc_cf_reverify_bk')) return;
    $last_reverify_at = (int) get_option('wpc_cf_reverify_at');
    if (!$confirmed && time() - $last_reverify_at < 120) return;
    if (wpc_settings_save_request()) {
        wpc_settings_save_queue('cname-reverify');
        return;
    }
    update_option('wpc_cf_reverify_at', time(), false);
    if (function_exists('set_transient')) {
        set_transient('wpc_cf_reverify_bk', 1, 120);
    }
    if (!class_exists('WPC_CloudflareAPI') && defined('WPS_IC_DIR')) {
        @include_once WPS_IC_DIR . '/addons/cf-sdk/cf-sdk.php';
    }
    if (!class_exists('WPC_CloudflareAPI')) return false;
    $wpc_cf_api = new WPC_CloudflareAPI($cf['token']);
    if ($wpc_cf_api && $wpc_cf_api->verifyCfCnameLive($cfc, 1, 3)) {
        update_option('wpc_cf_cname_verified', 1, false); // PROMOTE — emit-gate now serves the CF cname
        update_option('wpc_v2_force_provision', 1, false);
        $queued = true;
        if ($confirmed) {
            update_option('wpc_v2_config_sync_pending', 1, false);
            $queued = wpc_settings_save_queue('config-sync');
        } elseif (function_exists('wpc_v2_schedule_config_sync')) {
            wpc_v2_schedule_config_sync();
        }
        // Purge on CF-cname PROMOTE: the emitted markup flips origin→cname, so the cached HTML must be
        // invalidated or it keeps serving origin URLs.
        if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
            wps_ic_cache::removeHtmlCacheFiles('all');
        } elseif (function_exists('do_action')) {
            wpc_purge_foreign_caches(false, 'config-sync');
        }
        return $queued;
    }
    return false;
}
add_action('admin_init', 'wpc_v2_admin_cname_reverify', 23);


add_action('admin_init', function () {
    if (defined('REST_REQUEST') && REST_REQUEST) return;
    if (defined('DOING_AJAX') && DOING_AJAX) return;
    if (!function_exists('get_option') || !class_exists('WPC_Delivery_Resolver')) return;
    if (get_option('wpc_v2_force_provision', false)) return;
    if (!function_exists('wpc_v2_get_zone_id') || !wpc_v2_get_zone_id()) return;
    if (class_exists('wps_rewriteLogic') && wps_rewriteLogic::zone_is_cf()) return;   // CF promotes via cname path
    if (class_exists('WPC_Negotiated_Delivery') && WPC_Negotiated_Delivery::is_active()) return;
    if (function_exists('get_transient') && get_transient('wpc_v2_admin_reverify_bk')) return;   // 60s throttle
    if (method_exists('WPC_Delivery_Resolver', 'resolve_verbose')) {
        $rv = WPC_Delivery_Resolver::resolve_verbose();
        if (isset($rv['tier_name']) && $rv['tier_name'] === 'cdn-edge') return;
    }
    if (function_exists('set_transient')) set_transient('wpc_v2_admin_reverify_bk', 1, 60);
    add_action('shutdown', function () {
        if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) { wpc_finish_request(); }
        if (class_exists('WPC_Delivery_Resolver')) { WPC_Delivery_Resolver::resolve(true); }
    });
}, 24);


add_action('admin_init', function () {
    if (function_exists('wpc_v2_get_lazy_enabled') && wpc_v2_get_lazy_enabled()
        && !get_site_option('wpc_v2_pull_enabled', false)) {
        update_site_option('wpc_v2_pull_enabled', 1);
        error_log('[WPC ConfigSync] enabled wpc_v2_pull_enabled (lazy_cdn strategy active)');
    }
}, 23);


if (!function_exists('wpc_v2_migrate_lazy_strategy')) {
    function wpc_v2_migrate_lazy_strategy()
    {
        if (get_option('wpc_v2_lazy_strategy_migrated', false)) return;
        if (!function_exists('wpc_v2_get_zone_id') || !function_exists('wpc_get_optimization_mode')
            || !defined('WPS_IC_SETTINGS')) {
            return;
        }
        $settings = get_option(WPS_IC_SETTINGS, []);
        if (!is_array($settings) || !array_key_exists('serve', $settings)) {
            return;
        }
        $zone = (string) wpc_v2_get_zone_id();
        if ($zone === '') {
            return;
        }
        if (!wpc_sd_writer_allowed() || !wpc_sd_claim('lazy_strategy')) {
            return;
        }
        $flag_on = (get_option('wpc_v2_lazy_enabled_' . sanitize_key($zone), '0') === '1');
        if ($flag_on && wpc_get_optimization_mode() !== 'lazy_cdn' && !wpc_setting_chosen('wpc_optimization_mode')) {
            if (function_exists('wpc_smart_delivery_default_enabled') && wpc_smart_delivery_default_enabled($settings)) {
                $settings['wpc_optimization_mode'] = 'lazy_cdn';
                wpc_settings_written_as('mode-default', function () use ($settings) {
                    update_option(WPS_IC_SETTINGS, $settings);
                });
                wpc_bulk_stop_for_smart_delivery();
                error_log('[WPC ConfigSync] migrated legacy lazy flag → lazy_cdn strategy for zone ' . $zone);
            }
        }
        update_option('wpc_v2_lazy_strategy_migrated', 1, false);
    }
}
add_action('admin_init', 'wpc_v2_migrate_lazy_strategy', 21);


if (defined('WPC_RENDER_TIMING') && WPC_RENDER_TIMING
    && (!function_exists('wp_doing_ajax') || !wp_doing_ajax())
    && !(defined('DOING_CRON') && DOING_CRON)
    && function_exists('is_admin') && is_admin()
    && !defined('WPC_RTIME_BOOTED')) {

    define('WPC_RTIME_BOOTED', 1);
    $GLOBALS['wpc_rtime_t0']   = microtime(true);
    $GLOBALS['wpc_rtime_http'] = null;
    $GLOBALS['wpc_rtime_log']  = [];

    // PHP HTTP requests are synchronous + sequential (one in flight at a time), so a single start
    // stamp set in http_request_args and read in http_api_debug pairs each request to its duration.
    add_filter('http_request_args', function ($args, $url) {
        $GLOBALS['wpc_rtime_http'] = microtime(true);
        return $args;
    }, PHP_INT_MAX, 2);

    add_action('http_api_debug', function ($response, $type, $class, $args, $url) {
        if (!isset($GLOBALS['wpc_rtime_http']) || $GLOBALS['wpc_rtime_http'] === null) return;
        $ms = (int) round((microtime(true) - $GLOBALS['wpc_rtime_http']) * 1000);
        $GLOBALS['wpc_rtime_http'] = null;
        $err = (function_exists('is_wp_error') && is_wp_error($response)) ? ' [ERR]' : '';
        $GLOBALS['wpc_rtime_log'][] = sprintf('%7dms%s  %s', $ms, $err, is_string($url) ? $url : '(unknown url)');
    }, PHP_INT_MAX, 5);

    add_action('shutdown', function () {
        if (empty($GLOBALS['wpc_rtime_t0'])) return;
        $total = (int) round((microtime(true) - $GLOBALS['wpc_rtime_t0']) * 1000);
        $calls = isset($GLOBALS['wpc_rtime_log']) && is_array($GLOBALS['wpc_rtime_log']) ? $GLOBALS['wpc_rtime_log'] : [];
        $sum = 0;
        foreach ($calls as $c) { if (preg_match('/^\s*(\d+)ms/', $c, $m)) $sum += (int) $m[1]; }
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        $out = "[WPC render-timing] ===== " . $uri . "\n"
             . "[WPC render-timing] total render " . $total . "ms | " . count($calls)
             . " HTTP call(s) summing " . $sum . "ms | non-HTTP " . max(0, $total - $sum) . "ms";
        foreach ($calls as $c) { $out .= "\n[WPC render-timing]   " . $c; }
        error_log($out);
    }, PHP_INT_MAX);
}

// v7.10.652 — PERIODIC RE-PUBLISH (orchestrator response §3, their preferred option 2).
// Config sync fires only on change/activation events, so if the sender's copy of a site's
// cb_secret is lost — they measured a Redis stream reset on a neighbouring key, and their
// LibSQL token has no DDL grant for a durable column — a hardened site would reject every
// callback for an UNBOUNDED time, until someone happened to change a setting. A daily
// re-publish bounds that recovery window to ~24h without them building anything, and it
// costs one POST per site per day. Recovery is automatic: the secret is re-sent, the
// sender stores it again, callbacks resume.
if (!function_exists('wpc_v2_config_republish')) {
    function wpc_v2_config_republish()
    {
        try {
            if (!apply_filters('wpc_v2_config_republish', true)) {
                return;
            }
            $iv = (int) apply_filters('wpc_v2_config_republish_interval', DAY_IN_SECONDS);
            if ($iv < 3600) {
                $iv = 3600;
            }
            $last = (int) get_option('wpc_v2_config_republish_at', 0);
            if ($last > 0 && (time() - $last) < $iv) {
                return;
            }
            update_option('wpc_v2_config_republish_at', time(), false);
            // Reuse the ordinary deferred path — never inline on a pageview (the .642 law).
            if (function_exists('wpc_v2_schedule_config_sync')) {
                wpc_v2_schedule_config_sync();
            } elseif (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                && !wp_next_scheduled('wpc_v2_deferred_config_sync')) {
                wp_schedule_single_event(time() + 30, 'wpc_v2_deferred_config_sync');
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('cb-secret-republish', '', '', []);
            }
        } catch (\Throwable $e) {
        }
    }
    add_action('wpc_autopurge_sweep', 'wpc_v2_config_republish', 40);
}

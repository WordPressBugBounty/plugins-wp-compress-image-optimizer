<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-capabilities.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

include __DIR__ . '/../cache/wpc-shim.php';



if (!defined('ABSPATH')) {
    exit;
}

if (!is_file(__DIR__ . '/v2-service.php')) {
    if (function_exists('wpc_plugin_dependency_load')) {
        wpc_plugin_dependency_load('addons/v2/v2-service.php', 'callable', 'wpc_v2_orchestrator_url');
    }
    return;
}
require_once __DIR__ . '/v2-service.php';

if (!function_exists('wpc_use_v2_protocol')) {


if (!defined('WPC_V2_CAPS_CACHE_KEY'))     define('WPC_V2_CAPS_CACHE_KEY',     'wpc_v2_capabilities');
if (!defined('WPC_V2_CAPS_TTL'))           define('WPC_V2_CAPS_TTL',           86400);   


if (!function_exists('wpc_v2_get_apikey')) {
    function wpc_v2_get_apikey()
    {
        $canon = get_option('wps_ic');
        if (is_array($canon) && !empty($canon['api_key'])) {
            return (string) $canon['api_key'];
        }
        return '';
    }
}








function wpc_use_v2_protocol()
{
    return true;
}


function wpc_probe_orchestrator_capabilities($force = false)
{
    $cached = get_site_transient(WPC_V2_CAPS_CACHE_KEY);
    if (is_array($cached) && !$force) {
        return $cached;
    }

    $orchestrator_url = wpc_v2_orchestrator_url();
    if ($orchestrator_url === '') {
        return wpc_v2_safe_fallback_caps('no_orchestrator_url');
    }

    $response = wp_remote_get($orchestrator_url . '/capabilities', [
        'timeout' => 5,
        'headers' => ['Accept' => 'application/json'],
    ]);

    if (is_wp_error($response)) {
        error_log('[WPC V2Caps] probe transport failure: ' . $response->get_error_message());
        return is_array($cached) ? $cached : wpc_v2_safe_fallback_caps('transport_error');
    }
    $code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode(wp_remote_retrieve_body($response), true);
    if ($code !== 200 || !is_array($body)) {
        error_log('[WPC V2Caps] probe non-200: code=' . $code);
        return is_array($cached) ? $cached : wpc_v2_safe_fallback_caps('non_200');
    }

    $caps = [
        'v1_optimize'              => !empty($body['v1_optimize']),
        'v2_optimize'              => !empty($body['v2_optimize']),
        'v2_callback_endpoint'     => isset($body['v2_callback_endpoint']) ? (string) $body['v2_callback_endpoint'] : '/wpc/v2/bg_swap',
        'max_inline_bytes'         => isset($body['max_inline_bytes']) ? (int) $body['max_inline_bytes'] : 26214400,
        'max_callback_bytes'       => isset($body['max_callback_bytes']) ? (int) $body['max_callback_bytes'] : 4194304,
        'max_callbacks_per_second' => isset($body['max_callbacks_per_second']) ? (int) $body['max_callbacks_per_second'] : 10,
        
        
        'max_source_mp'            => isset($body['max_source_mp']) ? (float) $body['max_source_mp'] : 0.0,

        'status_poll_supported'    => !empty($body['status_poll_supported']),
        'source_cache_enabled'     => !empty($body['source_cache_enabled']),
        'signed_urls_supported'    => !empty($body['signed_urls_supported']),
        'redeliver_supported'      => !empty($body['redeliver_supported']),
        
        
        'variants_host'            => isset($body['variants_host']) ? (string) $body['variants_host'] : '',
        'probed_at'                => time(),
        'probe_source'             => 'live',
    ];

    set_site_transient(WPC_V2_CAPS_CACHE_KEY, $caps, WPC_V2_CAPS_TTL);
    return $caps;
}






function wpc_v2_safe_fallback_caps($reason)
{
    return [
        'v1_optimize'              => true,
        'v2_optimize'              => false,
        'v2_callback_endpoint'     => '/wpc/v2/bg_swap',
        'max_inline_bytes'         => 26214400,
        'max_callback_bytes'       => 4194304,
        'max_callbacks_per_second' => 10,
        'status_poll_supported'    => false,
        'source_cache_enabled'     => false,
        'signed_urls_supported'    => false,
        'redeliver_supported'      => false,
        'probed_at'                => time(),
        'probe_source'             => 'fallback',
        'fallback_reason'          => $reason,
    ];
}




function wpc_v2_invalidate_caps_on_upgrade($upgrader_object, $options)
{
    if (!is_array($options) || empty($options['action']) || $options['action'] !== 'update') return;
    if (empty($options['type']) || $options['type'] !== 'plugin') return;
    if (empty($options['plugins']) || !is_array($options['plugins'])) return;
    foreach ($options['plugins'] as $plugin) {
        if (strpos((string) $plugin, 'wp-compress') !== false) {
            delete_site_transient(WPC_V2_CAPS_CACHE_KEY);
            break;
        }
    }
}
add_action('upgrader_process_complete', 'wpc_v2_invalidate_caps_on_upgrade', 10, 2);


function wpc_v2_use_eager_compressed_flip()
{
    $opt = get_site_option('wpc_v2_eager_compressed_flip', false);
    return (bool) apply_filters('wpc_v2_eager_compressed_flip', !empty($opt));
}


if (!function_exists('wpc_get_optimization_mode')) {
    function wpc_get_optimization_mode()
    {


        $settings = get_option(WPS_IC_SETTINGS, []);
        $mode = is_array($settings) && !empty($settings['wpc_optimization_mode'])
            ? (string) $settings['wpc_optimization_mode']
            : (string) get_option('wpc_optimization_mode', 'legacy');
        if ($mode === 'lazy_full' || $mode === 'lazy_smart') {
            $mode = 'lazy_cdn';
        }
        $valid = ['manual', 'legacy', 'lazy_cdn'];
        if (!in_array($mode, $valid, true)) {
            $mode = 'legacy';
        }
        return (string) apply_filters('wpc_optimization_mode', $mode);
    }
}






if (!function_exists('wpc_lazy_mode_active')) {
    function wpc_lazy_mode_active()
    {
        return strpos(wpc_get_optimization_mode(), 'lazy_') === 0;
    }
}

if (!function_exists('wpc_sd_mode_on')) {
    function wpc_sd_mode_on()
    {
        return function_exists('wpc_get_optimization_mode') && wpc_get_optimization_mode() === 'lazy_cdn';
    }
}

if (!function_exists('wpc_sd_subtitle')) {
    function wpc_sd_subtitle()
    {
        return __("Optimized on demand as visitors view them \u{2014} the exact size and format each browser needs.", 'wp-compress-image-optimizer');
    }
}

if (!function_exists('wpc_sd_only_install')) {
    function wpc_sd_only_install()
    {
        if (!wpc_sd_mode_on() || (string) get_option('wpc_fresh_sd24', '') !== 'set') {
            return false;
        }
        return !apply_filters('wpc_show_optimization_strategies', false);
    }
}






if (!function_exists('wpc_auto_encoding_disabled')) {
    function wpc_auto_encoding_disabled()
    {
        if (class_exists('wps_ic_plan') && !wps_ic_plan::allows('on_upload')) {
            return true;
        }
        return wpc_get_optimization_mode() !== 'legacy';
    }
}


if (!function_exists('wpc_v2_lazy_cdn_use_original')) {
    function wpc_v2_lazy_cdn_use_original($attachment_id = 0)
    {
        
        if ($attachment_id > 0) {
            $override = get_post_meta($attachment_id, '_wpc_lazy_use_sub_size', true);
            if ($override === 'yes') {
                return (bool) apply_filters('wpc_v2_lazy_cdn_use_original', false, $attachment_id);
            }
        }
        
        $enabled = ((int) get_option('wpc_v2_lazy_cdn_use_original', 1) === 1);
        return (bool) apply_filters('wpc_v2_lazy_cdn_use_original', $enabled, $attachment_id);
    }
}


if (!function_exists('wpc_v2_store_broken_marker_path')) {
    function wpc_v2_store_broken_marker_path()
    {
        $up = wp_get_upload_dir();
        if (empty($up['basedir'])) return '';
        $dir = rtrim($up['basedir'], '/\\') . '/wpc-cache';
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
        }
        return $dir . '/wpc-store-broken.json';
    }

    function wpc_v2_note_store_broken($failed)
    {
        $p = wpc_v2_store_broken_marker_path();
        if ($p === '') return;
        if (!$failed) {
            if (@is_file($p)) @unlink($p);
            return;
        }
        $st = ['n' => 0, 'ts' => 0];
        if (@is_file($p)) {
            $j = json_decode((string) @file_get_contents($p), true);
            if (is_array($j)) $st = array_merge($st, $j);
        }
        $st['n']  = (int) $st['n'] + 1;
        $st['ts'] = time();
        wpc_fs_put($p, wp_json_encode($st), LOCK_EX);
        error_log('[WPC StoreVerify] marker_verify_failed consecutive=' . $st['n']);
    }

    function wpc_v2_is_store_broken_active()
    {
        $p = wpc_v2_store_broken_marker_path();
        if ($p === '' || !@is_file($p)) return false;
        $j = json_decode((string) @file_get_contents($p), true);
        if (!is_array($j)) return false;
        $n  = isset($j['n']) ? (int) $j['n'] : 0;
        $ts = isset($j['ts']) ? (int) $j['ts'] : 0;
        if (!($n >= 3 && (time() - $ts) < 12 * HOUR_IN_SECONDS)) {
            return false;
        }
        
        
        
        
        if (get_transient('wpc_store_probe51_at')) {
            return true;
        }
        set_transient('wpc_store_probe51_at', 1, 10 * MINUTE_IN_SECONDS);
        if (wpc_v2_probe_meta_readback()) {
            wpc_v2_note_store_broken(false);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('media-store-recovered', '', '', ['n' => $n, 'age' => time() - $ts]);
            }
            return false;
        }
        return true;
    }
    function wpc_v2_probe_meta_readback()
    {
        global $wpdb;
        try {
            $nonce = 'p51-' . (function_exists('wp_generate_password') ? wp_generate_password(12, false) : md5(uniqid('', true)));
            $id = isset($wpdb) ? (int) $wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' ORDER BY ID DESC LIMIT 1") : 0;
            if ($id > 0) {
                update_post_meta($id, '_wpc_store_probe51', $nonce);
                wp_cache_delete($id, 'post_meta');
                $rb = (string) get_post_meta($id, '_wpc_store_probe51', true);
                delete_post_meta($id, '_wpc_store_probe51');
                return $rb === $nonce;
            }
            update_option('wpc_store_probe51', $nonce, false);
            wp_cache_delete('wpc_store_probe51', 'options');
            $rbo = (string) get_option('wpc_store_probe51', '');
            delete_option('wpc_store_probe51');
            return $rbo === $nonce;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('wpc_reset_parked_attempts')) {
    function wpc_reset_parked_attempts()
    {
        if (!function_exists('delete_metadata') || !defined('WPC_PLUGIN_VERSION')) {
            return 0;
        }
        if ((string) get_option('wpc_park_reset52_v', '') === (string) WPC_PLUGIN_VERSION) {
            return 0;
        }
        update_option('wpc_park_reset52_v', WPC_PLUGIN_VERSION, false);
        $n = 0;
        global $wpdb;
        if (isset($wpdb)) {
            $n = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = 'ic_v2_attempts'");
        }
        delete_metadata('post', 0, 'ic_v2_attempts', '', true);
        $p = function_exists('wpc_v2_parked_list_path') ? wpc_v2_parked_list_path() : '';
        if ($p !== '' && @is_file($p)) {
            @unlink($p);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('media-park-reset', '', '', ['attempts_cleared' => $n]);
        }
        return $n;
    }
}
if (!function_exists('wpc_v2_parked_list_path')) {
    function wpc_v2_parked_list_path()
    {
        $up = wp_get_upload_dir();
        if (empty($up['basedir'])) return '';
        $dir = rtrim($up['basedir'], '/\\') . '/wpc-cache';
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
        }
        return $dir . '/wpc-parked-images.json';
    }

    function wpc_v2_parked_list()
    {
        $p = wpc_v2_parked_list_path();
        if ($p === '' || !@is_file($p)) return [];
        $j = json_decode((string) @file_get_contents($p), true);
        return is_array($j) ? array_map('intval', array_values($j)) : [];
    }

    function wpc_v2_set_parked($id, $add)
    {
        $p = wpc_v2_parked_list_path();
        if ($p === '') return;
        $list = wpc_v2_parked_list();
        $id   = (int) $id;
        if ($add) {
            if (!in_array($id, $list, true)) $list[] = $id;
            if (count($list) > 200) $list = array_slice($list, -200);
        } else {
            $list = array_values(array_diff($list, [$id]));
        }
        if (empty($list)) {
            if (@is_file($p)) @unlink($p);
            return;
        }
        wpc_fs_put($p, wp_json_encode($list), LOCK_EX);
    }
}

if (!function_exists('wpc_v2_retry_after_seconds')) {
    function wpc_v2_retry_after_seconds($value, $max = 3600)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return 0;
        }
        if (is_numeric($value)) {
            $seconds = ceil((float) $value);
        } elseif (($at = strtotime($value)) !== false) {
            $seconds = (float) ($at - time());
        } else {
            return 0;
        }
        return $seconds <= 0 ? 0 : (int) min((float) $max, $seconds);
    }
}

if (!function_exists('wpc_v2_take_busy_refund')) {
    function wpc_v2_take_busy_refund($attachment_id)
    {
        $attachment_id = (int) $attachment_id;
        $r    = get_post_meta($attachment_id, 'ic_v2_refunds', true);
        $n    = (is_array($r) && isset($r['n']))    ? (int) $r['n']    : 0;
        $last = (is_array($r) && isset($r['last'])) ? (int) $r['last'] : 0;
        if ($n > 0 && (time() - $last) > 7 * DAY_IN_SECONDS) {
            $n = 0;
        }
        if ($n >= (int) apply_filters('wpc_v2_busy_refund_cap', 3)) {
            return false;
        }
        update_post_meta($attachment_id, 'ic_v2_refunds', ['n' => $n + 1, 'last' => time()]);
        return true;
    }
}

if (!function_exists('wpc_v2_admit_optimize_attempt')) {
    
    function wpc_v2_attempt_wait($n)
    {
        $spacing = (array) apply_filters('wpc_v2_attempt_spacing', [600, 1800, 7200]);
        $wait    = isset($spacing[(int) $n - 1]) ? (int) $spacing[(int) $n - 1] : 7200;
        if (defined('WPC_LAB_HERO_LEASE_S') && (is_int(WPC_LAB_HERO_LEASE_S) || is_float(WPC_LAB_HERO_LEASE_S) || (is_string(WPC_LAB_HERO_LEASE_S) && is_numeric(WPC_LAB_HERO_LEASE_S))) && WPC_LAB_HERO_LEASE_S >= 1) {
            $wait = min($wait, (int) WPC_LAB_HERO_LEASE_S);
        }
        return $wait;
    }

    function wpc_v2_admit_optimize_attempt($attachment_id)
    {
        $attachment_id = (int) $attachment_id;
        
        
        
        
        
        $compressing_meta = get_post_meta($attachment_id, 'ic_compressing', true);
        if (is_array($compressing_meta) && !empty($compressing_meta['status'])
            && ($compressing_meta['status'] === 'optimizing' || $compressing_meta['status'] === 'queueing')
            && !empty($compressing_meta['time'])
            && (time() - (int) $compressing_meta['time']) > (int) apply_filters('wpc_v2_inflight_stale_secs', 7200)) {
            if (function_exists('wpc_v2_ic_compressing_set_status')) {
                wpc_v2_ic_compressing_set_status($attachment_id, 'failed');
            } else {
                update_post_meta($attachment_id, 'ic_compressing', ['status' => 'failed', 'time' => time()]);
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('media-stale-inflight-clear', (string) $attachment_id, '', ['age' => time() - (int) $compressing_meta['time']]);
            }
        }
        $a = get_post_meta($attachment_id, 'ic_v2_attempts', true);
        $n    = (is_array($a) && isset($a['n']))    ? (int) $a['n']    : 0;
        $last = (is_array($a) && isset($a['last'])) ? (int) $a['last'] : 0;
        if ($n <= 0) return true;
        if ((time() - $last) > 7 * DAY_IN_SECONDS) {
            delete_post_meta($attachment_id, 'ic_v2_attempts');
            wpc_v2_set_parked($attachment_id, false);
            return true;
        }
        $cap = (int) apply_filters('wpc_v2_attempt_cap', 4);
        if ($n >= $cap) {
            wpc_v2_set_parked($attachment_id, true);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('media-admit', (string) $attachment_id, '', ['v' => 'parked_attempt_cap', 'n' => $n]);
            }
            return 'parked_attempt_cap';
        }
        $wait = wpc_v2_attempt_wait($n);
        if ((time() - $last) < $wait) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('media-admit', (string) $attachment_id, '', ['v' => 'backoff_wait', 'n' => $n, 'wait_left' => $wait - (time() - $last)]);
            }
            return 'backoff_wait';
        }
        return true;
    }

    function wpc_v2_bump_attempts($attachment_id, $reason)
    {
        $attachment_id = (int) $attachment_id;
        $a = get_post_meta($attachment_id, 'ic_v2_attempts', true);
        $n = (is_array($a) && isset($a['n'])) ? (int) $a['n'] : 0;
        $n++;
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('media-attempt', (string) $attachment_id, '', ['n' => $n, 'why' => (string) $reason]);
        }
        update_post_meta($attachment_id, 'ic_v2_attempts', ['n' => $n, 'last' => time(), 'reason' => (string) $reason]);
        wp_cache_delete($attachment_id, 'post_meta');
        $rb = get_post_meta($attachment_id, 'ic_v2_attempts', true);
        if (!is_array($rb) || (int) ($rb['n'] ?? 0) !== $n) {
            wpc_v2_note_store_broken(true);
        }
        return $n;
    }

    function wpc_v2_reset_attempts($attachment_id)
    {
        $attachment_id = (int) $attachment_id;
        delete_post_meta($attachment_id, 'ic_v2_attempts');
        wpc_v2_set_parked($attachment_id, false);
    }
}

if (!function_exists('wpc_v2_render_landing_admin_notice')) {
    function wpc_v2_render_landing_admin_notice()
    {
        if (!function_exists('wpc_cache_first_log')) return;
        $hold = function_exists('wpc_is_admin_lane_held') && function_exists('wpc_hold_admin_lane');
        if (function_exists('wpc_v2_is_store_broken_active') && wpc_v2_is_store_broken_active()) {
            if (!$hold || !wpc_is_admin_lane_held('wpc_media_store_paused80')) {
                if ($hold) wpc_hold_admin_lane('wpc_media_store_paused80', DAY_IN_SECONDS);
                wpc_cache_first_log('media-store-paused', '', '', ['v' => 'markers_not_persisting']);
            }
        }
        $parked = function_exists('wpc_v2_parked_list') ? wpc_v2_parked_list() : [];
        if (!empty($parked) && (!$hold || !wpc_is_admin_lane_held('wpc_media_parked80'))) {
            if ($hold) wpc_hold_admin_lane('wpc_media_parked80', DAY_IN_SECONDS);
            wpc_cache_first_log('media-parked', '', '', ['n' => count($parked), 'ids' => implode(',', array_slice($parked, 0, 5))]);
        }
    }
    add_action('admin_init', 'wpc_v2_render_landing_admin_notice', 20);
}

if (!function_exists('wpc_lazy_trigger_v2')) {

    function wpc_lazy_trigger_v2($attachment_id, array $needed_widths = [], $upgrade_partial_lazy = false, array $trigger_opts = [])
    {
        if (function_exists('wpc_upgrade_in_progress') && wpc_upgrade_in_progress()) { return false; }
        $attachment_id = (int) $attachment_id;
        if ($attachment_id <= 0) return false;

        if (function_exists('wpc_v2_is_store_broken_active') && wpc_v2_is_store_broken_active()) {
            if (function_exists('wpc_local_trigger_refused')) {
                wpc_local_trigger_refused('store_broken');
            }
            return false;
        }
        $apikey = wpc_v2_get_apikey();
        if ($apikey === '') {
            if (function_exists('wpc_local_trigger_refused')) {
                wpc_local_trigger_refused('no_apikey');
            }
            return false;
        }
        
        
        $refused_by = wps_ic_image_optimize::refusal($attachment_id, 'lazy');
        if ($refused_by !== null) {
            error_log('[WPC LazyV2 trigger] image=' . $attachment_id . ' refused (' . $refused_by . ')');
            if (function_exists('wpc_local_trigger_refused')) {
                wpc_local_trigger_refused('gate_' . $refused_by);
            }
            return false;
        }


        $variants = get_post_meta($attachment_id, 'ic_local_variants', true);
        if (is_array($variants) && !empty($variants)) {


            if (!$upgrade_partial_lazy) {
                error_log('[WPC LazyV2 trigger] image=' . $attachment_id . ' bailed Gate 1 (variants exist count=' . count($variants) . ')');
                return false;
            }
            
            
            set_transient('wpc_lazy_v2_full_' . $attachment_id, 1, 600);
            error_log('[WPC LazyV2 trigger] image=' . $attachment_id . ' UPGRADE admit (variants=' . count($variants) . ') — full compress queued');
        }


        if (get_transient('wpc_lazy_v2_failbo_' . $attachment_id)) {
            if (function_exists('wpc_local_trigger_refused')) {
                wpc_local_trigger_refused('failure_backoff');
            }
            return false;
        }
        $lock_key = 'wpc_lazy_v2_trigger_' . $attachment_id;
        if (get_transient($lock_key)) {
            $compressing = get_post_meta($attachment_id, 'ic_compressing', true);
            if (!is_array($compressing) || empty($compressing['status'])) {
                delete_transient($lock_key);
                error_log('[WPC LazyV2 trigger] image=' . $attachment_id . ' cleared stale Gate 2 lock (no ic_compressing — orphaned)');

            } else {
                error_log('[WPC LazyV2 trigger] image=' . $attachment_id . ' bailed Gate 2 (lock held, ic_compressing=' . (string) $compressing['status'] . ')');
                return false;
            }
        }
        set_transient($lock_key, time(), 600);

        
        
        
        
        set_transient('wps_ic_compress_' . $attachment_id, [
            'imageID' => $attachment_id,
            'status'  => 'compressing',
            'time'    => time(),
        ], 300);


        $widths_clean = [];
        foreach ($needed_widths as $w) {
            $w = (int) $w;
            if ($w > 0) $widths_clean[] = $w;
        }
        if (!empty($widths_clean)) {
            $widths_clean = array_values(array_unique($widths_clean));
            set_transient('wpc_lazy_v2_widths_' . $attachment_id, $widths_clean, 600);
        } else {
            
            
            delete_transient('wpc_lazy_v2_widths_' . $attachment_id);
        }

        
        $trigger_ctx = [
            'reason' => isset($trigger_opts['reason']) && $trigger_opts['reason'] !== '' ? (string) $trigger_opts['reason'] : 'new',
        ];
        if (!empty($trigger_opts['formats']) && is_array($trigger_opts['formats'])) {
            $trigger_ctx['formats'] = array_values(array_map('strval', $trigger_opts['formats']));
        }
        set_transient('wpc_lazy_v2_ctx_' . $attachment_id, $trigger_ctx, 600);

        error_log('[WPC LazyV2] queued image=' . $attachment_id . ' mode=' . wpc_get_optimization_mode() . ' smart_widths=' . (empty($widths_clean) ? 'all' : implode(',', $widths_clean)));


        $nonce    = substr(hash('sha256', $apikey . '|' . $attachment_id . '|' . floor(time() / 60)), 0, 32);
        $ajax_url = admin_url('admin-ajax.php');


        $lzp = wp_parse_url($ajax_url);
        if (!empty($lzp['host'])) {
            $lz_https = (!empty($lzp['scheme']) && $lzp['scheme'] === 'https');
            $lz_port  = !empty($lzp['port']) ? (int) $lzp['port'] : ($lz_https ? 443 : 80);
            $lz_host  = (string) $lzp['host'];
            $lz_path  = (!empty($lzp['path']) ? $lzp['path'] : '/') . '?action=wpc_lazy_v2_drain';
            $lz_body  = http_build_query(['attachment_id' => $attachment_id, 'nonce' => $nonce]);
            $lz_req   = "POST {$lz_path} HTTP/1.1\r\nHost: {$lz_host}\r\nContent-Type: application/x-www-form-urlencoded\r\n"
                      . "Content-Length: " . strlen($lz_body) . "\r\nConnection: close\r\nUser-Agent: WPCLazyDrain/1.0\r\n\r\n" . $lz_body;

            
            
            $lz_fp = (class_exists('wps_ic_ajax') && method_exists('wps_ic_ajax', 'wpc_loopback_open_socket')) ? wps_ic_ajax::wpc_loopback_open_socket($lz_host, $lz_port, $lz_https, 0.2) : false;
            if ($lz_fp) { @stream_set_timeout($lz_fp, 0, 100000); @fwrite($lz_fp, $lz_req); @fclose($lz_fp); }
        }

        return true;
    }
}


if (!function_exists('wpc_v2_variants_all_lazy')) {
    




    function wpc_v2_variants_all_lazy($variants)
    {
        if (!is_array($variants) || empty($variants)) return false;
        foreach ($variants as $entry) {
            if (!is_array($entry) || empty($entry['lazy_cdn'])) return false;
        }
        return true;
    }
}

if (!function_exists('wpc_lazy_v2_drain_ajax')) {
    function wpc_lazy_v2_drain_ajax()
    {
        $attachment_id = isset($_POST['attachment_id']) ? (int) $_POST['attachment_id'] : 0;
        $nonce         = isset($_POST['nonce']) ? (string) $_POST['nonce'] : '';
        if ($attachment_id <= 0 || $nonce === '') {
            wp_die('invalid', 400);
        }


        $apikey = wpc_v2_get_apikey();
        if ($apikey === '') {
            wp_die('bad nonce', 403);
        }
        $now_min = floor(time() / 60);
        $valid = false;
        foreach ([$now_min, $now_min - 1] as $bucket) {
            $expected = substr(hash('sha256', $apikey . '|' . $attachment_id . '|' . $bucket), 0, 32);
            if (hash_equals($expected, $nonce)) { $valid = true; break; }
        }
        if (!$valid) {
            wp_die('bad nonce', 403);
        }
        if (function_exists('wpc_cmd_census')) { wpc_cmd_census(wpc_cmd_door(), 'self-hmac'); }


        $existing = get_post_meta($attachment_id, 'ic_local_variants', true);
        if (is_array($existing) && !empty($existing)) {
            $wpc_full_flag = get_transient('wpc_lazy_v2_full_' . $attachment_id);


            if ($wpc_full_flag) {
                delete_transient('wpc_lazy_v2_full_' . $attachment_id);
                error_log('[WPC LazyV2 drain] image=' . $attachment_id . ' UPGRADE admitted (variants=' . count($existing) . ')');
            } else {
                error_log('[WPC LazyV2 drain] image=' . $attachment_id . ' skipped — variants already present');
                wp_die('ok', 200);
            }
        }

        @wpc_host_call('ignore_user_abort', true);
        @wpc_host_call('set_time_limit', 180);


        if (class_exists('wps_local_compress')) {
            $compress = new wps_local_compress();
            if (method_exists($compress, 'backup_all_sizes')) {
                $compress->backup_all_sizes($attachment_id);
            }
        }


        $needed_widths = get_transient('wpc_lazy_v2_widths_' . $attachment_id);
        if (is_array($needed_widths) && !empty($needed_widths)) {
            delete_transient('wpc_lazy_v2_widths_' . $attachment_id);
            $option_overrides = ['needed_widths' => array_values(array_map('intval', $needed_widths))];
        } else {
            $option_overrides = [];
        }
        $option_overrides = wpc_lazy_v2_take_trigger_ctx($attachment_id, $option_overrides);

        $t_start = microtime(true);
        $result  = wps_ic_image_optimize::dispatch($attachment_id, 'lazy', $option_overrides);
        $wall_ms = (int) round((microtime(true) - $t_start) * 1000);
        error_log(sprintf(
            '[WPC LazyV2 drain] image=%d result=%s wall_ms=%d %s',
            $attachment_id,
            !empty($result['ok']) ? 'SUCCESS' : 'FAILED',
            $wall_ms,
            !empty($result['error']) ? 'error=' . $result['error'] : ''
        ));


        if (empty($result['ok'])) {
            if (!empty($result['refused'])) {
                
                
                error_log('[WPC LazyV2 drain] image=' . $attachment_id . ' refused: ' . $result['reason'] . ' — preserving state');
            } else {
                delete_transient('wpc_lazy_v2_trigger_' . $attachment_id);
                delete_post_meta($attachment_id, 'ic_compressing');
                delete_transient('wps_ic_compress_' . $attachment_id);


                set_transient('wpc_lazy_v2_failbo_' . $attachment_id, 1, 6 * HOUR_IN_SECONDS);
            }
        }

        wp_die('done', 200);
    }
}


add_action('wp_ajax_wpc_lazy_v2_drain',        'wpc_lazy_v2_drain_ajax');
add_action('wp_ajax_nopriv_wpc_lazy_v2_drain', 'wpc_lazy_v2_drain_ajax');







if (!function_exists('wpc_lazy_v2_take_trigger_ctx')) {
    
    function wpc_lazy_v2_take_trigger_ctx($attachment_id, array $option_overrides)
    {
        $ctx = get_transient('wpc_lazy_v2_ctx_' . $attachment_id);
        if (!is_array($ctx)) {
            return $option_overrides;
        }
        delete_transient('wpc_lazy_v2_ctx_' . $attachment_id);
        if (!empty($ctx['formats']) && is_array($ctx['formats'])) {
            $option_overrides['formats'] = array_values(array_map('strval', $ctx['formats']));
        }
        if (!empty($ctx['reason'])) {
            $option_overrides['resubmit_reason'] = (string) $ctx['reason'];
        }
        return $option_overrides;
    }
}

if (!function_exists('wpc_lazy_v2_compress_handler')) {
    function wpc_lazy_v2_compress_handler($attachment_id)
    {
        $attachment_id = (int) $attachment_id;
        if ($attachment_id <= 0) return;

        
        
        $variants = get_post_meta($attachment_id, 'ic_local_variants', true);
        if (is_array($variants) && !empty($variants)) {
            error_log('[WPC LazyV2] skipped image=' . $attachment_id . ' — variants now present');
            delete_transient('wpc_lazy_v2_trigger_' . $attachment_id);
            return;
        }

        if (class_exists('wps_local_compress')) {
            $compress = new wps_local_compress();
            if (method_exists($compress, 'backup_all_sizes')) {
                $compress->backup_all_sizes($attachment_id);
            }
        }

        
        $needed_widths = get_transient('wpc_lazy_v2_widths_' . $attachment_id);
        if (is_array($needed_widths) && !empty($needed_widths)) {
            delete_transient('wpc_lazy_v2_widths_' . $attachment_id);
            $option_overrides = ['needed_widths' => array_values(array_map('intval', $needed_widths))];
        } else {
            $option_overrides = [];
        }
        $option_overrides = wpc_lazy_v2_take_trigger_ctx($attachment_id, $option_overrides);

        $t_start = microtime(true);
        $result  = wps_ic_image_optimize::dispatch($attachment_id, 'lazy', $option_overrides);
        $wall_ms = (int) round((microtime(true) - $t_start) * 1000);

        error_log(sprintf(
            '[WPC LazyV2] image=%d result=%s wall_ms=%d %s',
            $attachment_id,
            !empty($result['ok']) ? 'SUCCESS' : 'FAILED',
            $wall_ms,
            !empty($result['error']) ? 'error=' . $result['error'] : ''
        ));


        if (empty($result['ok'])) {
            if (!empty($result['refused'])) {
                error_log('[WPC LazyV2] image=' . $attachment_id . ' refused: ' . $result['reason']);
            } else {
                delete_transient('wpc_lazy_v2_trigger_' . $attachment_id);
            }
        }
    }
}
add_action('wpc_lazy_v2_compress', 'wpc_lazy_v2_compress_handler', 10, 1);


function wpc_v2_probe_orchestrator_clock()
{
    $orchestrator_url = wpc_v2_orchestrator_url();
    if ($orchestrator_url === '') {
        return ['ok' => false, 'skew_s' => 0.0, 'reason' => 'no_orchestrator_url'];
    }

    $r = wpc_tls_request('wp_remote_get', rtrim($orchestrator_url, '/') . '/clock', [
        'timeout'   => 5,
    ]);
    if (is_wp_error($r)) {
        return ['ok' => false, 'skew_s' => 0.0, 'reason' => 'transport:' . $r->get_error_message()];
    }
    if ((int) wp_remote_retrieve_response_code($r) !== 200) {
        return ['ok' => false, 'skew_s' => 0.0, 'reason' => 'http_' . wp_remote_retrieve_response_code($r)];
    }

    $body = json_decode(wp_remote_retrieve_body($r), true);
    if (!is_array($body) || empty($body['unix_ms'])) {
        return ['ok' => false, 'skew_s' => 0.0, 'reason' => 'malformed_clock_response'];
    }

    $skew_s = abs(((float) $body['unix_ms'] / 1000.0) - (float) time());
    return ['ok' => true, 'skew_s' => $skew_s, 'reason' => ''];
}






function wpc_v2_clock_check_cron()
{
    $result = wpc_v2_probe_orchestrator_clock();
    if (!$result['ok']) {
        error_log('[WPC V2Clock] probe failed reason=' . $result['reason']);
        return;
    }
    $skew = (float) $result['skew_s'];
    if ($skew > 60) {
        error_log(sprintf('[WPC V2Clock ERROR] skew=%.1fs exceeds 60s HMAC window — callbacks WILL be rejected', $skew));
    } elseif ($skew > 30) {
        error_log(sprintf('[WPC V2Clock WARN] skew=%.1fs approaching 60s HMAC window', $skew));
    }
    
    set_site_transient('wpc_v2_clock_last', [
        'skew_s'  => $skew,
        'checked' => time(),
    ], DAY_IN_SECONDS * 2);
}
add_action('wpc_v2_clock_check', 'wpc_v2_clock_check_cron');





function wpc_v2_clock_check_schedule()
{
    if (!wp_next_scheduled('wpc_v2_clock_check')) {
        wp_schedule_event(time() + 60, 'daily', 'wpc_v2_clock_check');
    }
}
add_action('init', 'wpc_v2_clock_check_schedule');






function wpc_v2_invalidate_splash_count($meta_id, $object_id, $meta_key)
{
    if ($meta_key !== 'ic_local_variants' && $meta_key !== 'ic_status') return;

    $now_ms = (int) (microtime(true) * 1000);
    $last_write_ms = (int) get_option('wpc_v2_last_meta_write_at', 0);
    if (($now_ms - $last_write_ms) >= 500) {
        update_option('wpc_v2_last_meta_write_at', $now_ms, false);
    }
}
add_action('updated_post_meta', 'wpc_v2_invalidate_splash_count', 10, 3);
add_action('added_post_meta',   'wpc_v2_invalidate_splash_count', 10, 3);


function wpc_v2_formats_consumer_enabled()
{
    $override = apply_filters('wpc_v2_formats_consumer_enabled', null);
    if ($override !== null) return (bool) $override;
    return (bool) get_option('wpc_v2_formats_consumer_enabled', 0);
}


function wpc_v2_predictor_consumer_enabled()
{
    $override = apply_filters('wpc_v2_predictor_consumer_enabled', null);
    if ($override !== null) return (bool) $override;
    return (bool) get_option('wpc_v2_predictor_consumer_enabled', 0);
}


function wpc_v2_aimd_tuned_enabled()
{
    $override = apply_filters('wpc_v2_aimd_tuned_enabled', null);
    if ($override !== null) return (bool) $override;
    return (bool) get_option('wpc_v2_aimd_tuned_enabled', 0);
}


function wpc_v2_head_poll_enabled()
{
    $override = apply_filters('wpc_v2_head_poll_enabled', null);
    if ($override !== null) return (bool) $override;
    return (bool) get_option('wpc_v2_head_poll_enabled', 0);
}

}







if (!function_exists('wpc_canonicalize_apikey')) {
    function wpc_canonicalize_apikey()
    {
        try {
            if (!apply_filters('wpc_apikey_canonicalize', true)) {
                return;
            }
            $canonical_options = get_option('wps_ic');
            $canonical_key = (is_array($canonical_options) && !empty($canonical_options['api_key'])) ? (string) $canonical_options['api_key'] : '';
            if ($canonical_key === '') {
                return; 
            }
            $healed_fingerprints = [];
            foreach (['wps_ic_options', 'wps_ic_settings'] as $option_name) {
                $option_value = get_option($option_name);
                if (is_array($option_value) && isset($option_value['api_key'])
                    && $option_value['api_key'] !== '' && $option_value['api_key'] !== $canonical_key) {
                    $healed_fingerprints[$option_name] = substr(md5((string) $option_value['api_key']), 0, 8);
                    $option_value['api_key'] = $canonical_key;
                    update_option($option_name, $option_value, false);
                }
            }
            if (!empty($healed_fingerprints) && function_exists('wpc_cache_first_log')) {
                
                
                
                $healed_fingerprints['canon'] = substr(md5($canonical_key), 0, 8);
                wpc_cache_first_log('apikey-healed', '', '', $healed_fingerprints);
            }
        } catch (\Throwable $e) {
        }
    }
    add_action('wpc_autopurge_sweep', 'wpc_canonicalize_apikey', 5);
}







if (!function_exists('wpc_v2_callback_secret')) {
    function wpc_v2_callback_secret($create = true)
    {
        $s = (string) get_option('wpc_cb_secret650', '');
        if ($s === '' && $create) {
            try {
                $s = function_exists('random_bytes') ? bin2hex(random_bytes(32)) : '';
            } catch (\Throwable $e) {
                $s = '';
            }
            if ($s === '' && function_exists('wp_generate_password')) {
                $s = hash('sha256', wp_generate_password(64, true, true) . microtime(true));
            }
            if ($s !== '') {
                update_option('wpc_cb_secret650', $s, false);
                delete_option('wpc_cb_seen650');
                delete_option('wpc_cb_strict650');
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('cb-secret-minted', '', '', ['fp' => substr(hash('sha256', $s), 0, 8)]);
                }
            }
        }
        return $s;
    }

    






    












    function wpc_v2_is_callback_auth_strict()
    {
        if (!apply_filters('wpc_v2_hmac_allow_apikey_fallback', true)) {
            return true;
        }
        return get_option('wpc_cb_strict650') === '1';
    }

    function wpc_v2_maybe_harden_callback_auth()
    {
        if (get_option('wpc_cb_strict650') === '1') {
            return;
        }
        
        if (get_option('wpc_cb_enforce652') !== '1') {
            return;
        }
        
        $n = (int) get_option('wpc_cb_seen650', 0);
        if ($n < (int) apply_filters('wpc_v2_hmac_strict_after', 3)) {
            return;
        }
        update_option('wpc_cb_strict650', '1', false);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('cb-secret-strict', '', '', ['after' => $n, 'declared' => 1]);
        }
    }

    function wpc_v2_note_callback_secret_use()
    {
        if (get_option('wpc_cb_strict650') === '1') {
            return;
        }
        update_option('wpc_cb_seen650', (int) get_option('wpc_cb_seen650', 0) + 1, false);
        wpc_v2_maybe_harden_callback_auth();
    }
}

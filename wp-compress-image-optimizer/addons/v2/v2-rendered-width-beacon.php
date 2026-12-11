<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-rendered-width-beacon.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('wpc_v2_rendered_width_beacon_enabled')) {
    function wpc_v2_rendered_width_beacon_enabled()
    {
        if (wpc_v2_sizing_beacon_on()) {
            return true;
        }
        $opt = function_exists('get_option') ? get_option('wpc_v2_rendered_width_beacon_enabled', 0) : 0;
        return (bool) apply_filters('wpc_v2_rendered_width_beacon_enabled', !empty($opt));
    }
}

if (!function_exists('wpc_v2_sizing_beacon_on')) {
    function wpc_v2_sizing_beacon_on()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('sizing_beacon') === 1;
    }
}

if (!function_exists('wpc_v2_sizing_beacon_rows')) {
    function wpc_v2_sizing_beacon_rows(array $samples)
    {
        $rows = [];
        foreach ($samples as $sample) {
            if (!is_array($sample)) {
                continue;
            }
            $hash = $sample['path_hash'] ?? '';
            $width = $sample['css_px'] ?? 0;
            $dpr = $sample['dpr'] ?? 0;
            $kind = $sample['kind'] ?? '';
            if (!is_string($hash) || !preg_match('/\A[0-9a-f]{64}\z/', $hash)
                || !is_int($width) || $width < 1 || $width > 16384
                || (!is_int($dpr) && !is_float($dpr)) || $dpr < 0.1 || $dpr > 16
                || !in_array($kind, ['img', 'link'], true)) {
                continue;
            }
            $dpr = round($dpr, 2);
            $key = $hash . '/' . $width . '/' . $dpr . '/' . $kind;
            unset($rows[$key]);
            $rows[$key] = ['path_hash' => $hash, 'css_px' => $width, 'dpr' => $dpr, 'kind' => $kind];
        }
        return array_slice(array_values($rows), -100);
    }
}

if (!function_exists('wpc_v2_sizing_beacon_payload')) {
    function wpc_v2_sizing_beacon_payload()
    {
        if (!wpc_v2_sizing_beacon_on()) {
            return [];
        }
        return wpc_v2_sizing_beacon_rows((array) get_option('wpc_v2_sizing_beacon_aggregate', []));
    }
}

if (!function_exists('wpc_v2_rw_beacon_same_origin')) {
    function wpc_v2_rw_beacon_same_origin()
    {
        $origin = isset($_SERVER['HTTP_ORIGIN']) ? (string) $_SERVER['HTTP_ORIGIN'] : '';
        if ($origin === '' || $origin === 'null') {
            $origin = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
        }
        if ($origin === '' || $origin === 'null') {
            return strtolower(isset($_SERVER['HTTP_SEC_FETCH_SITE']) ? (string) $_SERVER['HTTP_SEC_FETCH_SITE'] : '') === 'same-origin';
        }
        $theirs = strtolower((string) parse_url($origin, PHP_URL_HOST));
        $ours = [strtolower((string) parse_url((string) get_option('home', ''), PHP_URL_HOST)), strtolower((string) parse_url((string) get_option('siteurl', ''), PHP_URL_HOST))];
        return $theirs !== '' && in_array($theirs, $ours, true);
    }
}

if (!function_exists('wpc_v2_rw_beacon_rate_take')) {
    function wpc_v2_rw_beacon_rate_take()
    {
        $now = time();
        $held = get_transient('wpc_v2_rw_beacon_rate');
        $held = is_array($held) && isset($held['w'], $held['n']) && $now - (int) $held['w'] < 60 ? $held : ['w' => $now, 'n' => 0];
        if ((int) $held['n'] >= (int) apply_filters('wpc_v2_rw_beacon_writes_per_minute', 20)) {
            return false;
        }
        $held['n'] = (int) $held['n'] + 1;
        set_transient('wpc_v2_rw_beacon_rate', $held, 120);
        return true;
    }
}

if (!function_exists('wpc_v2_rw_beacon_receive')) {

    function wpc_v2_rw_beacon_receive()
    {
        if (!wpc_v2_rendered_width_beacon_enabled()) {
            wp_send_json_error('disabled', 403);
        }

        if (!(function_exists('check_ajax_referer') && check_ajax_referer('wpc_rw_beacon', 'nonce', false)) && !wpc_v2_rw_beacon_same_origin()) {
            wp_send_json_error('origin', 403);
        }

        $raw     = isset($_POST['samples']) ? wp_unslash($_POST['samples']) : '';
        if (!is_string($raw) || strlen($raw) > 65536) {
            wp_send_json_error('too-large', 413);
        }
        $samples = json_decode((string) $raw, true);
        if (!is_array($samples) || empty($samples)) {
            wp_send_json_error('no-samples');
        }
        if (!wpc_v2_rw_beacon_rate_take()) {
            wp_send_json_error('busy', 429);
        }

        if (wpc_v2_sizing_beacon_on()) {
            $incoming = wpc_v2_sizing_beacon_rows(array_slice($samples, 0, 50));
            $aggregate = wpc_v2_sizing_beacon_rows(array_merge(wpc_v2_sizing_beacon_payload(), $incoming));
            update_option('wpc_v2_sizing_beacon_aggregate', $aggregate, false);
            wp_send_json_success(['stored' => count($incoming)]);
            return;
        }

        $store = get_option('wpc_v2_rw_beacon_samples', []);
        if (!is_array($store)) {
            $store = [];
        }

        $now   = time();
        $added = 0;
        foreach ($samples as $s) {
            if (!is_array($s)) {
                continue;
            }
            $url      = isset($s['u']) ? esc_url_raw((string) $s['u']) : '';
            $rendered = isset($s['r']) ? (int) $s['r'] : 0;
            $natural  = isset($s['n']) ? (int) $s['n'] : 0;
            $dpr      = isset($s['d']) ? round((float) $s['d'], 2) : 1.0;
            if ($url === '' || $rendered <= 0) {
                continue;
            }
            $store[] = ['u' => $url, 'r' => $rendered, 'n' => $natural, 'd' => $dpr, 't' => $now];
            if (++$added >= 50) {
                break;
            }
        }

        if (count($store) > 500) {
            $store = array_slice($store, -500);
        }
        update_option('wpc_v2_rw_beacon_samples', $store, false);

        wp_send_json_success(['stored' => $added]);
    }
}

add_action('wp_ajax_wpc_v2_rw_beacon', function () {
    if (wpc_v2_rendered_width_beacon_enabled()) {
        wpc_v2_rw_beacon_receive();
    }
}, 10, 0);
add_action('wp_ajax_nopriv_wpc_v2_rw_beacon', function () {
    if (wpc_v2_rendered_width_beacon_enabled()) {
        wpc_v2_rw_beacon_receive();
    }
}, 10, 0);

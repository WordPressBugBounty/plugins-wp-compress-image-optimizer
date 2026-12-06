<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cache/html-br-land.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


























if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('wpc_land_html_brotli_copy')) {
    function wpc_land_html_brotli_copy()
    {
        try {
            if (!apply_filters('wpc_html_br', true) || !defined('WPS_IC_CACHE') || (function_exists('wpc_page_cache_blocked') && wpc_page_cache_blocked())) {
                wp_send_json_error('off');
            }
            $posted_apikey = isset($_POST['apikey']) ? (string) $_POST['apikey'] : '';
            $site_apikey = function_exists('wpc_v2_get_apikey') ? (string) wpc_v2_get_apikey() : '';
            if ($posted_apikey === '' || $site_apikey === '' || !hash_equals($site_apikey, $posted_apikey)) {
                wp_send_json_error('auth');
            }
            if (function_exists('wpc_cmd_census')) {
                wpc_cmd_census('ajax:wpc_html_br_land', 'key-body');
            }
            $url_key = isset($_POST['url_key']) ? wpc_request_page_key($_POST['url_key']) : '';
            $html_md5 = isset($_POST['html_md5']) ? strtolower(trim((string) $_POST['html_md5'])) : '';
            $brotli_base64 = isset($_POST['br_b64']) ? (string) $_POST['br_b64'] : '';
            $device_prefix = wpc_copy_device_prefix(isset($_POST['device']) ? $_POST['device'] : 'desktop');
            if ($url_key === '' || !preg_match('/^[a-f0-9]{32}$/', $html_md5) || $brotli_base64 === '' || $device_prefix === null) {
                wp_send_json_error('args');
            }
            $page_dir = rtrim(WPS_IC_CACHE, '/') . '/' . $url_key . '/';
            $copy = wpc_copy_names($page_dir, $device_prefix, '');
            $device_note = $device_prefix === '' ? [] : ['device' => 'mobile'];
            $publish = wpc_page_copy_guard();
            if (!$publish) {
                wp_send_json_success(['mode' => 'stale-discard'] + $device_note);
            }
            $gzip = wpc_current_gzip_copy($copy['gzip']);
            $sidecar_md5 = strtolower(trim((string) @file_get_contents($copy['md5'])));
            if ($gzip === null || $gzip['until'] !== 0 || $sidecar_md5 !== $html_md5) {
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('br-stale-discard', $url_key, '', $device_note);
                }
                wp_send_json_success(['mode' => 'stale-discard'] + $device_note);
            }
            $brotli_bytes = base64_decode($brotli_base64, true);
            $gzip_size = $gzip['size'];
            if ($brotli_bytes === false || strlen($brotli_bytes) < 512
                || strlen($brotli_bytes) > 2097152 || ($gzip_size > 0 && strlen($brotli_bytes) >= $gzip_size)) {
                wp_send_json_error('size');
            }
            if (!function_exists('wpc_v2_store_bytes')) {
                @(include_once __DIR__ . '/../v2/v2-store.php');
            }
            if (!function_exists('wpc_v2_store_bytes')) {
                wp_send_json_error('write');
            }
            
            
            @unlink($copy['br'] . 'tail');
            $store_result = wpc_v2_store_bytes($brotli_bytes, $copy['br'], [
                'root' => WPS_IC_CACHE,
                'exts' => ['html_br'],
            ]);
            if (empty($store_result['ok'])) {
                wp_send_json_error('write');
            }
            
            
            $gzip = wpc_current_gzip_copy($copy['gzip']);
            if ($gzip === null || $gzip['until'] !== 0 || strtolower(trim((string) @file_get_contents($copy['md5']))) !== $html_md5) {
                @unlink($copy['br']);
                wp_send_json_success(['mode' => 'race-discard'] + $device_note);
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('br-land', $url_key, '', ['bytes' => strlen($brotli_bytes)] + $device_note);
            }
            wp_send_json_success(['mode' => 'landed', 'bytes' => strlen($brotli_bytes)] + $device_note);
        } catch (\Throwable $e) {
            wp_send_json_error('err');
        }
    }
    add_action('wp_ajax_nopriv_wpc_html_br_land', 'wpc_land_html_brotli_copy');
    add_action('wp_ajax_wpc_html_br_land', 'wpc_land_html_brotli_copy');
}

<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-report-stamp.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('wpc_report_stamp_door_key')) {
    








    function wpc_report_stamp_door_key($create = false)
    {
        $parts = [];
        foreach (['AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY'] as $name) {
            $value = defined($name) ? (string) constant($name) : '';
            if (strlen($value) >= 32 && stripos($value, 'put your unique phrase here') === false) {
                $parts[] = $value;
            }
        }
        if (count($parts) >= 2) {
            return hash_hmac('sha256', 'wpc-sized-stamp|v1', implode('|', $parts));
        }
        $secret = get_option('wpc_szr_secret', '');
        if (is_string($secret) && strlen($secret) >= 32) {
            return $secret;
        }
        if (!$create || !function_exists('add_option')) {
            return '';
        }
        if ($secret !== '' && function_exists('delete_option')) {
            delete_option('wpc_szr_secret');
        }
        try {
            add_option('wpc_szr_secret', bin2hex(random_bytes(32)), '', 'no');
        } catch (\Throwable $e) {
            return '';
        }
        $secret = get_option('wpc_szr_secret', '');
        return is_string($secret) && strlen($secret) >= 32 ? $secret : '';
    }
}

if (!function_exists('wpc_report_stamp_mac')) {
    






    function wpc_report_stamp_mac($label, $door = false)
    {
        if ($door) {
            $key = wpc_report_stamp_door_key();
            return $key === '' ? '' : substr(hash_hmac('sha256', (string) $label, $key), 0, 20);
        }
        $secret = function_exists('wp_salt') ? (string) wp_salt('nonce') : '';
        if ($secret === '' && function_exists('get_option') && defined('WPS_IC_OPTIONS')) {
            $opts = get_option(WPS_IC_OPTIONS);
            $secret = is_array($opts) && !empty($opts['api_key']) ? (string) $opts['api_key'] : '';
        }
        return substr(hash_hmac('sha256', (string) $label, $secret . '|' . ABSPATH), 0, 20);
    }
}

if (!function_exists('wpc_url_path_decode')) {
    
    function wpc_url_path_decode($s)
    {
        return rawurldecode($s);
    }
}

if (!function_exists('wpc_b64_decode_strict')) {
    
    function wpc_b64_decode_strict($s)
    {
        return base64_decode($s, true);
    }
}

if (!function_exists('wpc_b64_encode')) {
    
    function wpc_b64_encode($s)
    {
        return base64_encode($s);
    }
}

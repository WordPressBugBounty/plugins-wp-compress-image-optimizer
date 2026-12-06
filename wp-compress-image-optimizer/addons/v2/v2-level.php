<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-level.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */



if (!defined('ABSPATH')) {
    exit;
}





if (!function_exists('wpc_v2_level_for_setting')) {
    




    function wpc_v2_level_for_setting($raw)
    {
        switch (strtolower(trim((string) $raw))) {
            case 'lossless':
            case 'l':
            case '1':
                return 'lossless';
            case 'ultra':
            case 'u':
            case 'maximum':
            case '3':
                return 'ultra';
            case 'intelligent':
            case 'i':
            case '2':
                return 'intelligent';
        }
        return null;
    }
}

if (!function_exists('wpc_v2_normalize_quality')) {
    
    function wpc_v2_normalize_quality($raw)
    {
        $level = wpc_v2_level_for_setting($raw);
        return $level === null ? 'intelligent' : $level;
    }
}

if (!function_exists('wpc_v2_local_quality')) {
    
    function wpc_v2_local_quality()
    {
        $settings = get_option(defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings');
        if (!is_array($settings)) {
            $settings = [];
        }
        $raw = $settings['optimization'] ?? 'intelligent';
        return wpc_v2_normalize_quality(is_scalar($raw) ? $raw : 'intelligent');
    }
}

if (!function_exists('wpc_v2_service_quality')) {
    
    function wpc_v2_service_quality()
    {
        $signature = get_option('wpc_v2_synced_image_config', '');
        if (is_string($signature) && $signature !== '') {
            $head = explode('|', $signature, 2)[0];
            $level = wpc_v2_level_for_setting($head);
            if ($level !== null) {
                return $level;
            }
        }
        return wpc_v2_local_quality();
    }
}

if (!function_exists('wpc_cdn_quality_letter')) {
    
    function wpc_cdn_quality_letter($raw)
    {
        $letters = ['lossless' => 'l', 'intelligent' => 'i', 'ultra' => 'u'];
        $level = (is_string($raw) || is_int($raw)) ? wpc_v2_level_for_setting($raw) : null;
        return $level === null ? 'i' : $letters[$level];
    }
}

if (!function_exists('wpc_v2_level')) {
    




    function wpc_v2_level()
    {
        $settings = get_option(WPS_IC_SETTINGS);
        $raw = (is_array($settings) && isset($settings['optimization']) && is_scalar($settings['optimization']))
            ? (string) $settings['optimization'] : '';
        if ($raw === '') {
            return 'intelligent';
        }
        $level = wpc_v2_level_for_setting($raw);
        if ($level === null) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('v2-level-fallback', 'site', '', ['value' => substr($raw, 0, 32)]);
            }
            return 'intelligent';
        }
        return $level;
    }
}

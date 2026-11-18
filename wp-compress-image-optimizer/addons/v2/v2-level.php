<?php


if (!defined('ABSPATH')) {
    exit;
}

// The image-compression quality level: one settings reader for every consumer. The dispatch
// envelope (/optimize-v2 `level`) and the /v2/config sync (`local_quality`) both ask here, so the
// level the admin chose is the level every request carries.

if (!function_exists('wpc_v2_level_for_setting')) {
    /**
     * The orchestrator level a stored `optimization` setting names, or null when it names none.
     * The UI stores the name; older saves and the settings grid also store 1/2/3, and older
     * presets `maximum`.
     */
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
    /** The level for a setting value, `intelligent` when it names none (the /v2/config sync). */
    function wpc_v2_normalize_quality($raw)
    {
        $level = wpc_v2_level_for_setting($raw);
        return $level === null ? 'intelligent' : $level;
    }
}

if (!function_exists('wpc_v2_local_quality')) {
    /** The level the /v2/config sync sends as `local_quality`: the site's `optimization` setting normalised, `intelligent` when none is set. Read by the direct report entry too, where the plugin's constants are not loaded. */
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
    /** The level the service last acknowledged through the /v2/config sync: the first field of the stored synced-config signature, the site's own level (wpc_v2_local_quality) when none is stored or the field names no level. The level its encodes ran at, which can lag the live setting. Read by the direct report entry too. */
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
    /** The quality letter a CDN image URL carries: `l`, `i` or `u`, and `i` for a value that names no level. */
    function wpc_cdn_quality_letter($raw)
    {
        $letters = ['lossless' => 'l', 'intelligent' => 'i', 'ultra' => 'u'];
        $level = (is_string($raw) || is_int($raw)) ? wpc_v2_level_for_setting($raw) : null;
        return $level === null ? 'i' : $letters[$level];
    }
}

if (!function_exists('wpc_v2_level')) {
    /**
     * The level every /optimize-v2 request carries: the site's `optimization` setting, or
     * `intelligent` when none is set. A stored value that names no level falls back to
     * `intelligent` with a v2-level-fallback {value} receipt, so the mismatch is visible.
     */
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

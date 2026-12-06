<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/branding.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


if (!function_exists('wpc_wl_runtime_brand')) {
    function wpc_wl_runtime_brand()
    {
        return class_exists('whtlbl_whitelabel_plugin') || defined('WHITE_LABEL_DIR') || isset($GLOBALS['whtlbl'])
            || defined('WPC_BRAND_COLOR') || (function_exists('has_filter')
                && (false !== has_filter('wpc_brand_name') || false !== has_filter('add_whitelabel_page_to_enqueue')));
    }
}

if (!function_exists('wpc_wl_neutral_name')) {
    function wpc_wl_neutral_name()
    {
        return __('The optimization plugin', 'wp-compress-image-optimizer');
    }
}
if (!function_exists('wpc_get_plugin_name')) {
    function wpc_get_plugin_name()
    {
        $companion = class_exists('whtlbl_whitelabel_plugin');
        $white_label = wpc_wl_runtime_brand() || (function_exists('get_option') && (bool) get_option('hide_wpcompress_plugin'));
        $names = [];
        if ($companion) {
            try {
                $defaults = (new ReflectionClass('whtlbl_whitelabel_plugin'))->getDefaultProperties();
                if (!empty($defaults['whitelabel_menu_name']) && is_string($defaults['whitelabel_menu_name'])) {
                    $names[] = $defaults['whitelabel_menu_name'];
                }
            } catch (Throwable $e) {
            }
        }

        global $submenu;
        if (isset($submenu['options-general.php']) && class_exists('wps_ic')) {
            foreach ($submenu['options-general.php'] as $item) {
                if (isset($item[2]) && $item[2] === wps_ic::$slug) {
                    $names[] = $item[0];
                }
            }
        }

        $stored = function_exists('get_option') ? get_option('wpc_wl_menu_name') : '';
        $names[] = $stored === wpc_wl_neutral_name() ? '' : $stored;
        foreach ($names as $name) {
            if (!is_string($name)) {
                continue;
            }
            $name = trim(wp_strip_all_tags($name));
            if ($name !== '' && (!$white_label || !in_array($name, ['WP Compress', wpc_wl_neutral_name()], true))) {
                return $name;
            }
        }
        return $white_label
            ? wpc_wl_neutral_name() : __('WP Compress', 'wp-compress-image-optimizer');
    }
}

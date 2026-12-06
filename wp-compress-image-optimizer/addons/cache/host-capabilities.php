<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cache/host-capabilities.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

include __DIR__ . '/wpc-shim.php';
if (!function_exists('wpc_plugin_dependency_load') || !wpc_plugin_dependency_load('addons/cache/host-io-capabilities.php', 'function', 'wpc_df_io_list', [], __DIR__ . '/../..')) {
    if (empty($GLOBALS['wpc_plugin_dependency_failure']) && function_exists('wpc_plugin_tree_stand_down')) {
        $GLOBALS['wpc_plugin_dependency_failure'] = 'addons/cache/wpc-shim.php';
        wpc_plugin_tree_stand_down(['addons/cache/wpc-shim.php']);
    }
    return;
}

if (!function_exists('wpc_df_list')) {

    function wpc_df_list()
    {
        return [
            'fpassthru' => 'missing', 'tmpfile' => 'missing', 'ignore_user_abort' => 'missing', 'set_time_limit' => 'missing',
            'getmypid' => 'missing', 'opcache_reset' => 'disabled', 'opcache_invalidate' => 'disabled', 'opcache_get_status' => 'disabled',
        ] + wpc_df_io_list() + [
            'register_shutdown_function' => 'missing', 'fastcgi_finish_request' => 'disabled', 'glob' => 'missing',
            'tempnam' => 'missing', 'disk_free_space' => 'missing', 'php_uname' => 'missing',
        ];
    }
}

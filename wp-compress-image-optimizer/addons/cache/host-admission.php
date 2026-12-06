<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cache/host-admission.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


if (!function_exists('wpc_request_host_is_home')) {
    function wpc_request_host_is_home($cache = false, $authority = null)
    {
        if ($cache) {
            return function_exists('wpc_cache_host_origin')
                && wpc_cache_host_origin($authority ?? ($_SERVER['HTTP_HOST'] ?? '')) !== '';
        }
        return !function_exists('wpc_crit_request_host_is_home') || wpc_crit_request_host_is_home();
    }
}

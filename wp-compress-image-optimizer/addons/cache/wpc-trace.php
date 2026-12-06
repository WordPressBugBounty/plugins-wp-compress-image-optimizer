<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cache/wpc-trace.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (!function_exists('wpc_diag_window_open')) {
    function wpc_diag_window_open()
    {
        static $open = null;
        if ($open === null) {
            $open = function_exists('get_option') && (int) get_option('wpc_diag_until', 0) >= time();
        }
        return function_exists('apply_filters') ? (bool) apply_filters('wpc_diagnostic_log_enabled', $open) : $open;
    }
}

if (!function_exists('wpc_trace_log')) {
    function wpc_trace_log($line)
    {
        if (wpc_diag_window_open()) {
            error_log((string) $line);
        }
    }
}

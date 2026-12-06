<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cache/wpc-keep.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


if (!defined('WPC_PLAN_STORE_DIR')) {
    define('WPC_PLAN_STORE_DIR', 'plan-store');
}

if (!function_exists('wpc_crit_keep_stores')) {
    function wpc_crit_keep_stores()
    {
        return ['used-css', 'inv2', '.kicklocks', 'sidecar', 'combined', WPC_PLAN_STORE_DIR];
    }
}

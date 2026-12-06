<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: integrations/autoptimize.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (!defined('ABSPATH')) {
    exit; 
}

class wps_ic_autoptimize extends wps_ic_integrations {

    public function is_active() {
        return class_exists('autoptimizeCache');
    }

    public function do_checks() {
        
    }

    public function fix_setting($setting) {
        
    }

    public function add_admin_hooks() {
        return [
            'wps_ic_purge_all_cache' => [
                'callback' => 'purge_cache',
                'priority' => 10,
                'args' => 1
            ]
        ];
    }

    public function purge_cache($url_key = false) {
        try {
            if (function_exists('wpc_save_is_crit_enable_only') && wpc_save_is_crit_enable_only()) { return; }
        } catch (\Throwable $e) {
        }
        if (class_exists('autoptimizeCache')) {
            autoptimizeCache::clearall();
        }
    }

}

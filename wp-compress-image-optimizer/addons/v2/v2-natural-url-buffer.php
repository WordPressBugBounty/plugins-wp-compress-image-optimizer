<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-natural-url-buffer.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (!defined('ABSPATH')) exit;


if (!function_exists('wpc_v2_natural_url_buffer_cb')) {
    function wpc_v2_natural_url_buffer_cb($html)
    {
        if (!is_string($html) || $html === '') return $html;
        
        
        if (!empty($GLOBALS['wpc_pipeline_ran'])) {
            return $html;
        }
        
        $out = $html;
        $excluded = [];
        if (class_exists('wps_rewriteLogic')) {
            $out = wps_rewriteLogic::maskExcludedImageTags($out, $excluded);
        }
        $input = $out;
        if (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'plain_image_urls')) {
            $plain = wps_rewriteLogic::plain_image_urls($out);
            if (is_string($plain) && $plain !== '') {
                $out = $plain;
            }
        }
        $afterPlain = $out;
        if (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'natural_assets_on')
            && wps_rewriteLogic::natural_assets_on()) {
            if (strpos($out, '/a:') !== false) {
                $n = wps_rewriteLogic::naturalize_asset_urls($out);
                if (is_string($n)) $out = $n;
            }
            $naturalized = ($out !== $afterPlain);
            
            
            $beforeFailover = $out;
            if (method_exists('wps_cdn_rewrite', 'add_asset_failover')) {
                $fb = wps_cdn_rewrite::add_asset_failover($out);
                if (is_string($fb) && $fb !== '') $out = $fb;
            }
            
            
            
            if ($out !== $input && function_exists('wpc_render_belt_note') && function_exists('wpc_render_belt_flush')) {
                wpc_render_belt_note('natural-buffer-shed', ['naturalized' => $naturalized ? 1 : 0, 'failover' => $out !== $beforeFailover ? 1 : 0]);
                wpc_render_belt_flush();
            }
        }
        if (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_srcset_defect_pass')) {
            $cleaned = wps_cdn_rewrite::wpc_srcset_defect_pass($out);
            if (is_string($cleaned) && $cleaned !== $out) {
                $out = $cleaned;
                if (function_exists('wpc_render_belt_flush')) {
                    wpc_render_belt_flush();
                }
            }
        }
        return $excluded === [] ? $out : strtr($out, $excluded);
    }
}

if (!function_exists('wpc_v2_natural_url_buffer_start')) {
    function wpc_v2_natural_url_buffer_start()
    {
        if (is_admin()) return;
        if (defined('DOING_AJAX') && DOING_AJAX) return;
        if (defined('DOING_CRON') && DOING_CRON) return;
        if (defined('WP_CLI') && WP_CLI) return;
        if (defined('WPC_IS_BG_SWAP') && WPC_IS_BG_SWAP) return;
        if (!empty($_GET['wpc_no_buffer'])) return;
        if (function_exists('wpc_request_excluded_from_plugin') && wpc_request_excluded_from_plugin() !== false) return;
        if (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL) return;


        if (!class_exists('wps_rewriteLogic') || !method_exists('wps_rewriteLogic', 'natural_assets_on')) return;
        if (!wps_rewriteLogic::natural_assets_on()
            && (!method_exists('wps_rewriteLogic', 'plain_image_host') || wps_rewriteLogic::plain_image_host() === '')) return;
        ob_start('wpc_v2_natural_url_buffer_cb');
    }
}


add_action('plugins_loaded', 'wpc_v2_natural_url_buffer_start', 0);

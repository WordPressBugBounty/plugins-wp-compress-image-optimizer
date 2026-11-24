<?php
if (!defined('ABSPATH')) exit;


if (!function_exists('wpc_v2_natural_url_buffer_cb')) {
    function wpc_v2_natural_url_buffer_cb($html)
    {
        if (!is_string($html) || $html === '') return $html;
        // v7.24 — the render stage table is the last mutator: it ends with naturalize and
        // add_asset_failover, so a third copy here is a no-op on every pipeline render.
        if (!empty($GLOBALS['wpc_pipeline_ran'])) {
            return $html;
        }
        // Shed render (the pipeline never ran): keep the natural-URL guarantee on the raw buffer.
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
            // Regime-C: apply the onerror->origin failover even when there is no /a: to strip
            // (the tags may already be natural from an earlier pass). Idempotent via data-wpc-fb.
            $beforeFailover = $out;
            if (method_exists('wps_cdn_rewrite', 'add_asset_failover')) {
                $fb = wps_cdn_rewrite::add_asset_failover($out);
                if (is_string($fb) && $fb !== '') $out = $fb;
            }
            // A shed render never ran the pipeline, so enqueue-time transform URLs would reach the
            // visitor; this buffer naturalizes them and adds the failover. Never sampled: a shed is
            // the event. Written here because output buffers close after the shutdown hooks.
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

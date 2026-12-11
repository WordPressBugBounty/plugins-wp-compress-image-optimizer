<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-rung-intercept.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
if (!defined('ABSPATH')) exit;
if (is_file(__DIR__ . '/../cache/wpc-shim.php')) {
    include __DIR__ . '/../cache/wpc-shim.php';
}

include_once __DIR__ . '/v2-fast-404.php';
include_once dirname(__DIR__, 2) . '/wp-compress-boot.php';

if (!function_exists('wpc_v2_rung_attachment')) {
    function wpc_v2_rung_attachment(array $uploads, $stem)
    {
        if (empty($uploads['basedir']) || empty($uploads['baseurl']) || !function_exists('attachment_url_to_postid')) {
            return [0, '', ''];
        }

        $basedir = rtrim($uploads['basedir'], '/\\') . '/';
        $baseurl = rtrim($uploads['baseurl'], '/') . '/';
        $cached_lookup = class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_att_id');
        foreach (wpc_rung_originals_on_disk($basedir . $stem) as $suffix) {
            $file = $stem . $suffix;
            $url = $baseurl . $file;
            $id = $cached_lookup ? (int) wps_rewriteLogic::wpc_att_id($url) : (int) attachment_url_to_postid($url);
            if ($id > 0) {
                return [$id, $file, $url];
            }
        }
        return [0, '', ''];
    }
}

if (!function_exists('wpc_v2_rung_width_asked')) {
    function wpc_v2_rung_width_asked($att, $width, array $known, $meta = null, $source_url = '')
    {
        $width = (int) $width;
        if ($width <= 0) return false;
        if (isset($known[$width])) return true;
        $printed = get_post_meta((int) $att, 'wpc_printed_rungs', true);
        if (is_array($printed) && in_array($width, array_map('intval', $printed), true)) return true;
        if (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_nw_ladder_widths')
            && in_array($width, wps_rewriteLogic::wpc_nw_ladder_widths($meta, (string) $source_url), true)) return true;
        $asked = get_post_meta((int) $att, 'wpc_ideal_widths', true);
        return is_array($asked) && in_array($width, array_map('intval', $asked), true);
    }
}

if (!function_exists('wpc_v2_rung_bound_off')) {
    function wpc_v2_rung_bound_off()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_rung_bound') === 1;
    }
}

if (!function_exists('wpc_v2_rung_budget_open')) {
    function wpc_v2_rung_budget_open()
    {
        $limit = (int) apply_filters('wpc_rung_intercept_budget', 120);
        $hour = (int) floor(time() / 3600);
        $held = get_option('wpc_rung_budget', []);
        $held = (is_array($held) && (int) ($held['h'] ?? 0) === $hour) ? $held : ['h' => $hour, 'n' => 0, 's' => 0];
        if ((int) $held['n'] < $limit) return true;
        if (empty($held['s'])) {
            $held['s'] = 1;
            update_option('wpc_rung_budget', $held, false);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('rung-intercept-budget', '', '', ['limit' => $limit]);
            }
        }
        return false;
    }
}

if (!function_exists('wpc_v2_rung_budget_spend')) {
    function wpc_v2_rung_budget_spend()
    {
        $hour = (int) floor(time() / 3600);
        $held = get_option('wpc_rung_budget', []);
        $held = (is_array($held) && (int) ($held['h'] ?? 0) === $hour) ? $held : ['h' => $hour, 'n' => 0, 's' => 0];
        $held['n'] = (int) $held['n'] + 1;
        update_option('wpc_rung_budget', $held, false);
    }
}

if (!function_exists('wpc_v2_rung_intercept')) {
    function wpc_v2_rung_intercept()
    {
        if (!is_404()) return;
        if (defined('WPC_RUNG_INTERCEPT_OFF') && WPC_RUNG_INTERCEPT_OFF) return;

        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        $path = $uri !== '' ? (string) parse_url($uri, PHP_URL_PATH) : '';

        $rel = ($path !== '' && function_exists('wpc_uploads_rel')) ? rawurldecode(wpc_uploads_rel($path)) : '';
        if ($rel === '' || strpos($rel, "\0") !== false || strpos($rel, '\\') !== false || wpc_path_has_dot_segment($rel)) return;
        if (!preg_match('#^((?:.*/)?[^/]+)' . wpc_rung_name_pattern() . '#i', $rel, $m)) return;
        if (!apply_filters('wpc_rung_intercept_enabled', true)) return;

        $stem     = basename($m[1]);
        $want_w   = (int) $m[2];
        $req_ext  = strtolower($m[3]);

        $up = wp_get_upload_dir();
        list($att, $original_file, $original_url) = wpc_v2_rung_attachment($up, $m[1]);
        if ($att <= 0) return;

        $meta = wp_get_attachment_metadata($att);
        if (!is_array($meta) || empty($meta['file'])) return;

        $basedir = rtrim($up['basedir'], '/\\') . '/';
        $exact_abs = $basedir . $rel;
        if (@is_file($exact_abs) && !headers_sent()) {
            $mime = ['avif' => 'image/avif', 'webp' => 'image/webp', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
            status_header(200);
            header('Content-Type: ' . $mime[$req_ext === 'jpeg' ? 'jpg' : $req_ext]);
            header('Content-Length: ' . (string) filesize($exact_abs));
            header('Cache-Control: public, max-age=31536000, immutable');
            header('X-WPC-Rung: exact-stream');
            if (function_exists('wpc_send_file')) {
                wpc_send_file($exact_abs);
            } else {
                readfile($exact_abs);
            }
            exit;
        }
        $hard_crop = class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_nw_crop_kept')
            && wps_rewriteLogic::wpc_nw_crop_kept($path, $meta);
        if (strcasecmp($meta['file'], $original_file) !== 0 || @is_file($basedir . $meta['file'])) {
            $original_file = $meta['file'];
        }
        $subdir = (strpos($original_file, '/') !== false) ? substr($original_file, 0, strrpos($original_file, '/') + 1) : '';
        $base   = $basedir . $subdir;
        $crop_pick = '';
        if ($hard_crop) {
            $crop_base = preg_replace('/\.[^.]+$/', '', basename($rel));
            foreach (array_unique([strtolower((string) pathinfo((string) $meta['file'], PATHINFO_EXTENSION)), (string) pathinfo((string) $meta['file'], PATHINFO_EXTENSION), 'jpg', 'jpeg', 'png']) as $crop_ext) {
                if ($crop_ext !== '' && $crop_ext !== $req_ext && @is_file($base . $crop_base . '.' . $crop_ext)) {
                    $crop_pick = $subdir . $crop_base . '.' . $crop_ext;
                    break;
                }
            }
        }

        $widths = [];
        if (!empty($meta['sizes']) && is_array($meta['sizes'])) {
            foreach ($meta['sizes'] as $sz) {
                if (!empty($sz['file']) && !empty($sz['width'])) $widths[(int) $sz['width']] = basename((string) $sz['file']);
            }
        }
        $original_w = (int) ($meta['width'] ?? 0);
        if ($original_w > 0) $widths[$original_w] = basename($original_file);
        $lv = get_post_meta($att, 'ic_local_variants', true);
        if (is_array($lv)) {
            foreach ($lv as $lk => $unused) {
                if (preg_match('/^(\d+)x(\d+)(?:-[a-z0-9]+)?$/', (string) $lk, $am)) {
                    $aw = (int) $am[1];
                    if ($aw > 0 && !isset($widths[$aw])) $widths[$aw] = $stem . '-' . $am[1] . 'x' . $am[2] . '.x';
                } elseif (preg_match('/^(\d+)w(?:-[a-z0-9]+)?$/', (string) $lk, $am)) {
                    $aw = (int) $am[1];
                    if (function_exists('wpc_v2_sizing_rung_widths')
                        && !wpc_v2_sizing_rung_widths([$aw], (int) ($meta['width'] ?? 0))) continue;
                    if ($aw > 0 && !isset($widths[$aw])) $widths[$aw] = $stem . '-' . $am[1] . 'w.x';
                }
            }
        }
        if (empty($widths) && $crop_pick === '') return;
        ksort($widths);

        $stored_ext = (string) pathinfo($original_file, PATHINFO_EXTENSION);
        $orig_ext  = strtolower($stored_ext);
        $rung_ext  = $req_ext === 'jpeg' ? 'jpg' : $req_ext;
        $rung_exts = array_unique([$rung_ext, 'webp']);
        $size_exts = array_unique(array_merge($rung_exts, [$orig_ext, $stored_ext]));
        $original_exts = array_unique([
            ($orig_ext === $req_ext || $orig_ext === $rung_ext) ? $stored_ext : $rung_ext,
            $orig_ext === 'webp' ? $stored_ext : 'webp',
        ]);
        $pick      = '';
        foreach ([true, false] as $want_geq) {
            $ws = array_keys($widths);
            if (!$want_geq) rsort($ws);
            foreach ($ws as $w) {
                if ($want_geq ? ($w < $want_w) : ($w >= $want_w)) continue;
                $filename = $widths[$w];
                $fname_base = preg_replace('/\.[^.]+$/', '', $filename);
                foreach ($w === $original_w ? $original_exts : $size_exts as $xt) {
                    if ($xt !== '' && @is_file($base . $fname_base . '.' . $xt)) {
                        $pick = $subdir . $fname_base . '.' . $xt;
                        break 3;
                    }
                }
                if (substr($filename, -2) !== '.x' && @is_file($base . $filename)) {
                    $pick = $subdir . $filename;
                    break 2;
                }
            }
        }
        if ($crop_pick !== '') $pick = $crop_pick;
        if ($pick === '') return;

        if (function_exists('wpc_v2_sized_trigger_queue')
            && (!function_exists('wpc_v2_sizing_rung_widths') || wpc_v2_sizing_rung_widths([$want_w], (int) ($meta['width'] ?? 0)))) {
            if (wpc_v2_rung_bound_off()) {
                wpc_v2_sized_trigger_queue($att, $want_w, $want_w);
            } elseif (!get_transient('wpc_szt_' . $att . '_' . $want_w)
                && wpc_v2_rung_width_asked($att, $want_w, $widths, $meta, $original_url) && wpc_v2_rung_budget_open()
                && wpc_v2_sized_trigger_queue($att, $want_w, $want_w)) {
                wpc_v2_rung_budget_spend();
            }
        }
        if (!headers_sent()) {
            header('Cache-Control: no-store, max-age=0');
            header('X-WPC-Rung: ' . ($crop_pick !== '' ? 'crop' : 'nearest') . ';want=' . $want_w);

            $encoded_pick = implode('/', array_map('rawurlencode', explode('/', $pick)));
            $pick_paths = function_exists('wpc_uploads_public_paths') ? wpc_uploads_public_paths($encoded_pick) : [];
            $pick_path = $pick_paths ? (string) $pick_paths[0] : '';
            foreach ($pick_paths as $public) {
                if (rawurldecode(dirname($public)) === rawurldecode(dirname($path))) { $pick_path = $public; break; }
            }
            $origin = preg_match('#^(https?://[^/]+)#i', (string) $up['baseurl'], $om) ? $om[1] : '';
            wp_redirect($pick_path !== '' ? $origin . $pick_path : rtrim($up['baseurl'], '/') . '/' . ltrim($encoded_pick, '/'), 302);
            exit;
        }
    }
    add_action('template_redirect', 'wpc_v2_rung_intercept', 0);
}

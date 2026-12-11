<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-sized-trigger.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
include __DIR__ . '/../cache/wpc-shim.php';

if (!defined('ABSPATH')) exit;

if (!function_exists('wpc_plugin_dependency_load') || !wpc_plugin_dependency_load('addons/v2/v2-sized-spool.php', 'callable', 'wpc_sized_trigger_spool_live')) {
    return;
}

if (!function_exists('wpc_rung_flat_graphic')) {

    function wpc_rung_flat_graphic($file, $naturalWidth)
    {
        $naturalWidth = (int) $naturalWidth;
        if ($naturalWidth <= 0) return false;
        $ext = strtolower((string) pathinfo((string) parse_url((string) $file, PHP_URL_PATH), PATHINFO_EXTENSION));
        if ($ext !== 'png' && $ext !== 'gif') return false;
        return $naturalWidth <= (int) apply_filters('wpc_rung_flat_graphic_max_width', 400);
    }
}

if (!function_exists('wpc_rung_flat_graphic_url')) {

    function wpc_rung_flat_graphic_url($url)
    {
        static $memo = [];
        $url = (string) preg_replace('/[?#].*$/', '', (string) $url);
        if (isset($memo[$url])) return $memo[$url];
        $memo[$url] = false;
        if ($url === '' || !preg_match('/\.(?:png|gif)$/i', $url)) return false;
        $original = (string) preg_replace('/-\d+x\d+(\.[a-z]+)$/i', '$1', $url);
        $id = class_exists('wps_rewriteLogic') ? (int) wps_rewriteLogic::wpc_att_id($original)
            : (function_exists('attachment_url_to_postid') ? (int) attachment_url_to_postid($original) : 0);
        $meta = ($id > 0 && function_exists('wp_get_attachment_metadata')) ? wp_get_attachment_metadata($id) : false;
        if (is_array($meta) && !empty($meta['width']) && !empty($meta['file'])) {
            $memo[$url] = wpc_rung_flat_graphic($meta['file'], $meta['width']);
        }
        return $memo[$url];
    }
}

if (!function_exists('wpc_v2_ideal_targets_from_sizes')) {

    function wpc_v2_ideal_targets_from_sizes($sizes, $fallback_cap = 0)
    {
        $targets = [];
        $sizes = is_string($sizes) ? trim($sizes) : '';

        $auto_sub = ($sizes !== '' && stripos($sizes, 'auto') !== false
            && (!function_exists('apply_filters') || apply_filters('wpc_nd_auto_subtier_rungs', true)));
        if ($sizes !== '') {
            foreach (array_map('trim', explode(',', $sizes)) as $tier) {
                if ($tier === '' || strtolower($tier) === 'auto') continue;
                if (preg_match('/(\d+(?:\.\d+)?)vw/i', $tier, $vm)) {
                    $bp = preg_match('/max-width:\s*(\d+)px/i', $tier, $bm) ? (int) $bm[1] : 412;
                    $slot = (int) round(min($bp, 412) * ((float) $vm[1] / 100));
                    foreach ([1.75, 2, 3] as $d) $targets[] = (int) round($slot * $d);
                } elseif (preg_match('/(\d+)px\s*$/', $tier, $pm)) {
                    $slot = (int) $pm[1];
                    foreach ([1, 1.75, 2] as $d) $targets[] = (int) round($slot * $d);

                    if ($auto_sub) {
                        foreach ([0.66, 0.5, 0.33] as $f) $targets[] = (int) round($slot * $f);
                    }
                }
            }
        }
        if (empty($targets) && $fallback_cap > 0) {
            foreach ([(int) round(206 * 1.75), 412, (int) round(206 * 3), $fallback_cap, (int) round($fallback_cap * 1.75), $fallback_cap * 2] as $t) $targets[] = $t;
        }
        $targets = array_values(array_unique(array_filter(array_map('intval', $targets), function ($t) { return $t >= 200; })));
        sort($targets);
        $out = [];
        foreach ($targets as $t) {
            $near = false;
            foreach ($out as $o) { if (abs($o - $t) / max($o, $t) < 0.08) { $near = true; break; } }
            if (!$near) $out[] = $t;
        }
        return $out;
    }
}

if (!function_exists('wpc_szt_refuse')) {
    function wpc_szt_refuse($reason)
    {
        if (function_exists('wpc_local_trigger_refused')) {
            wpc_local_trigger_refused($reason, true);
        }
        return false;
    }
}

if (!function_exists('wpc_szt_target')) {
    function wpc_szt_target(array $meta, $width, $full_size)
    {
        $file = (string) $meta['file'];
        if (function_exists('wpc_v2_sizing_rung_widths') && !wpc_v2_sizing_rung_widths([$width], (int) ($meta['width'] ?? 0))) {
            $full_size = true;
        }
        return [
            'suffix' => $full_size ? '' : wpc_v2_adaptive_variant_suffix((int) $width, $meta),
            'subdir' => (strpos($file, '/') !== false) ? substr($file, 0, strrpos($file, '/') + 1) : '',
            'stem'   => $full_size
                ? preg_replace('/\.[^.]+$/', '', basename($file))
                : preg_replace('/(-scaled)?\.[^.]+$/', '', basename($file)),
        ];
    }
}

if (!function_exists('wpc_szt_batch_ref')) {
    function &wpc_szt_batch_ref()
    {
        static $batch = [];
        return $batch;
    }
}

if (!function_exists('wpc_szt_batch_count')) {
    function wpc_szt_batch_count()
    {
        return count(wpc_szt_batch_ref());
    }
}

if (!function_exists('wpc_v2_sized_trigger_queue')) {

    function wpc_v2_sized_trigger_queue($att, $width, $slot_w = 0, $unarmed = false, $format = '', $ask_first = false)
    {
        $batch = &wpc_szt_batch_ref();
        static $guards = [];
        static $hooked = false;

        $att   = (int) $att;
        $width = (int) $width;
        $format = $format === 'webp' || $format === 'avif' ? $format : '';
        if ($att <= 0 || $width <= 0) return false;
        if (!apply_filters('wpc_sized_trigger_enabled', true)) return wpc_szt_refuse('sized_trigger_off');
        if (!$unarmed && function_exists('wpc_sized_report_armed') && wpc_sized_report_armed()) return wpc_szt_refuse('sized_report_armed');

        $encode_on_view = function_exists('wpc_encode_on_view_on') && wpc_encode_on_view_on();
        if (!$encode_on_view && (!function_exists('wpc_v2_get_lazy_enabled') || !wpc_v2_get_lazy_enabled())) return wpc_szt_refuse(function_exists('wpc_cdn_drives_images') && wpc_cdn_drives_images() ? 'cdn_on_lane_off' : 'cdn_off_lane_off');

        $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($att) : false;
        if (!is_array($meta) || empty($meta['file']) || empty($meta['width']) || empty($meta['height'])) return wpc_szt_refuse('no_image_meta');

        $natural = (int) $meta['width'];
        if ($width < $natural && wpc_rung_flat_graphic($meta['file'], $natural)) return wpc_szt_refuse('flat_graphic');
        $full_size = function_exists('wpc_v2_sizing_rungs_on') && wpc_v2_sizing_rungs_on()
            ? !wpc_v2_sizing_rung_widths([$width], $natural) : $width >= $natural;
        if ($full_size) {
            if (!$encode_on_view) return wpc_szt_refuse('full_size_lane_off');
            $width = $natural;
            $slot_w = $natural;
        }

        if (!function_exists('wpc_v2_adaptive_variant_suffix')) return wpc_szt_refuse('no_rung_suffix');
        $target = wpc_szt_target($meta, $width, $full_size);
        $suffix = $target['suffix'];
        if ($suffix === '' && !$full_size) return wpc_szt_refuse('no_rung_suffix');

        if (!$full_size) {
            $iw_stash = get_post_meta($att, 'wpc_ideal_widths', true);
            $iw_stash = is_array($iw_stash) ? $iw_stash : [];
            if (!in_array($width, $iw_stash, true) && count($iw_stash) < 12) {
                $iw_stash[] = $width;
                update_post_meta($att, 'wpc_ideal_widths', $iw_stash);
            }
        }

        $origin_serving = function_exists('wpc_policy_serve') && wpc_policy_serve() === 'origin';
        if (!wpc_encode_on_view_origin_images()) {
            return wpc_szt_refuse('origin_images_off');
        }
        if (!$encode_on_view && !$origin_serving && (string) get_option('wpc_envelope_ideal_widths', '1') === '1'
            && get_post_meta($att, 'ic_status', true) !== 'compressed'
            && (!$ask_first || (class_exists('wps_ic_image_optimize') && wps_ic_image_optimize::compress_pending($att)))) {
            return wpc_szt_refuse('awaiting_compress');
        }

        $up = wp_get_upload_dir();
        if (empty($up['basedir']) || empty($up['baseurl'])) return wpc_szt_refuse('no_uploads_dir');
        $subdir = $target['subdir'];
        $stem   = $target['stem'];
        $ask_format = $format !== '' ? $format : ($encode_on_view ? wpc_encode_on_view_format_now() : 'avif');
        if (wpc_sized_encode_done(rtrim($up['basedir'], '/') . '/' . $subdir . $stem . $suffix, $ask_format)) return wpc_szt_refuse('no_new_images');

        $orig_ext = strtolower((string) pathinfo((string) $meta['file'], PATHINFO_EXTENSION));
        if ($orig_ext === '') $orig_ext = 'jpg';
        $origin_url = rtrim($up['baseurl'], '/') . '/' . $subdir . $stem . $suffix . '.' . $orig_ext;
        if (wpc_sized_kept_original_held($origin_url, $ask_format)) {
            wpc_sized_kept_skip_note();
            return wpc_szt_refuse('kept_original');
        }

        if (wpc_sized_trigger_spool_room() <= count($batch)) return wpc_szt_refuse('spool_full');

        $guard = 'wpc_szt_' . $att . '_' . $width . ($format === 'webp' ? '_webp' : '');
        if (get_transient($guard)) return wpc_szt_refuse('recently_asked');

        $gate_szt = wps_ic_image_optimize::refusal($att, 'sized-trigger');
        if ($gate_szt !== null) return wpc_szt_refuse('gate_' . $gate_szt);

        if (wpc_sized_trigger_tombstoned($origin_url)) return wpc_szt_refuse('tombstoned');

        $item = [
            'origin_url' => $origin_url,
            'sizeLabel'  => $width . 'w',
            'slot_w'     => ($slot_w > 0 ? (int) $slot_w : $width),
            'display_w'  => min((int) $width, ($slot_w > 0 ? (int) $slot_w : $width)),
        ] + ($format === 'webp' ? ['format' => 'webp'] : []);

        if (function_exists('did_action') && did_action('shutdown')) {
            $taken = [];
            wpc_sized_trigger_spool_add([$item], $taken);
            if (!in_array($origin_url, $taken, true)) return wpc_szt_refuse('spool_full');
            set_transient($guard, 1, 15 * MINUTE_IN_SECONDS);
            if (function_exists('wpc_local_trigger_refused')) {
                wpc_local_trigger_refused('spooled');
            }
            wpc_sized_trigger_schedule_drain();
            return true;
        }

        $batch[] = $item;
        $guards[$origin_url] = $guard;
        set_transient($guard, 1, 15 * MINUTE_IN_SECONDS);
        if (function_exists('wpc_local_trigger_refused')) {
            wpc_local_trigger_refused('spooled');
        }

        if (!$hooked) {
            $hooked = true;
            add_action('shutdown', function () use (&$batch, &$guards) {
                if (empty($batch)) {
                    return;
                }
                $taken = [];
                wpc_sized_trigger_spool_add($batch, $taken);
                foreach ($guards as $guard_url => $guard_key) {
                    if (!in_array($guard_url, $taken, true)) {
                        delete_transient($guard_key);
                    }
                }
                $batch = [];
                wpc_sized_trigger_after_spool();
            }, 1);
        }
        return true;
    }
}

if (!function_exists('wpc_sized_trigger_schedule_drain')) {
    function wpc_sized_trigger_schedule_drain($delay = 60)
    {
        $delay = max(60, min(3600, (int) $delay));
        if (!function_exists('wp_next_scheduled') || wp_next_scheduled(WPC_SIZED_TRIGGER_DRAIN_HOOK)) {
            return false;
        }
        if (function_exists('wpc_pl_sched') && wpc_pl_sched(time() + $delay, WPC_SIZED_TRIGGER_DRAIN_HOOK)) {
            return true;
        }
        if (function_exists('wp_schedule_single_event')) {
            wp_schedule_single_event(time() + $delay, WPC_SIZED_TRIGGER_DRAIN_HOOK);
            return true;
        }
        return false;
    }
}

if (!function_exists('wpc_sized_trigger_after_spool')) {
    function wpc_sized_trigger_after_spool()
    {
        $can_detach = apply_filters('wpc_szt_can_detach79', function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'));
        if ($can_detach && function_exists('wpc_render_guard_active') && wpc_render_guard_active() && function_exists('wpc_net_defer')) {
            wpc_net_defer('szt79', 'wpc_sized_trigger_drain');
            return;
        }
        register_shutdown_function('wpc_sized_trigger_after_response');
    }
}

if (!function_exists('wpc_sized_trigger_after_response')) {
    function wpc_sized_trigger_after_response()
    {
        $released = function_exists('wpc_finish_request') ? wpc_finish_request() : false;
        if ($released) {
            if (function_exists('ignore_user_abort')) {
                @wpc_host_call('ignore_user_abort', true);
            }
            wpc_sized_trigger_drain();
            return;
        }
        wpc_sized_trigger_schedule_drain();
    }
}

if (!function_exists('wpc_sized_trigger_log')) {
    function wpc_sized_trigger_log($what, $layers = [])
    {
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('sized-trigger', $what, '', $layers);
        }
    }
}

if (!function_exists('wpc_szt_rung_allowed')) {
    function wpc_szt_rung_allowed($url, $attachment)
    {
        if (!function_exists('wpc_v2_sizing_rungs_on') || !wpc_v2_sizing_rungs_on()
            || !function_exists('wp_get_attachment_metadata')
            || !preg_match('/^(.*)-(\d+)w(\.[^.\/?#]+)(?:[?#].*)?$/i', $url, $parts)) {
            return true;
        }
        $attachment = (int) $attachment;
        if ($attachment <= 0 && class_exists('wps_rewriteLogic')) {
            $attachment = wps_rewriteLogic::wpc_att_id($parts[1] . $parts[3])
                ?: wps_rewriteLogic::wpc_att_id($parts[1] . '-scaled' . $parts[3]);
        }
        $meta = $attachment > 0 ? wp_get_attachment_metadata($attachment) : false;
        if (basename((string) parse_url($url, PHP_URL_PATH)) === basename((string) ($meta['file'] ?? ''))) {
            return true;
        }
        return wpc_v2_sizing_rung_widths([(int) $parts[2]], (int) ($meta['width'] ?? 0)) !== [];
    }
}

if (!function_exists('wpc_sized_trigger_drain')) {
    function wpc_sized_trigger_drain()
    {
        if (function_exists('wpc_render_guard_active') && wpc_render_guard_active()) {
            if (function_exists('wpc_local_trigger_refused')) {
                wpc_local_trigger_refused('render_guard_busy');
            }
            wpc_sized_trigger_schedule_drain();
            return 0;
        }
        if (function_exists('wpc_should_shed_under_pressure') ? wpc_should_shed_under_pressure('trigger') : (function_exists('wpc_under_pressure') && wpc_under_pressure())) {
            wpc_sized_trigger_log('pressure', ['spool' => count((array) get_option('wpc_szt_spool79', []))]);
            if (function_exists('wpc_local_trigger_refused')) {
                wpc_local_trigger_refused('under_pressure');
            }
            wpc_sized_trigger_schedule_drain();
            return 0;
        }
        if (get_transient('wpc_szt_draining79')) {
            return 0;
        }
        set_transient('wpc_szt_draining79', 1, 60);
        $stored = get_option('wpc_szt_spool79', []);
        $spool = wpc_sized_trigger_spool_live($stored);
        if (is_array($stored) && count($spool) !== count($stored)) {
            update_option('wpc_szt_spool79', $spool, false);
        }
        if (empty($spool)) {
            delete_transient('wpc_szt_draining79');
            return 0;
        }
        $before = $spool;
        $now = time();
        $keys = [];
        foreach ($spool as $k => $entry) {
            if (!wpc_sized_trigger_entry_held($entry, $now)) {
                $keys[] = $k;
            }
        }
        if (empty($keys)) {
            delete_transient('wpc_szt_draining79');
            if (function_exists('wpc_local_trigger_refused')) {
                wpc_local_trigger_refused('held_back_off');
            }
            wpc_sized_trigger_schedule_drain(wpc_sized_trigger_next_delay($spool, $now));
            return 0;
        }
        $apikey = function_exists('wpc_v2_get_apikey') ? (string) wpc_v2_get_apikey() : '';
        $orch   = function_exists('wpc_v2_orchestrator_url') ? (string) wpc_v2_orchestrator_url() : '';
        if ($apikey === '' || $orch === '') {
            delete_transient('wpc_szt_draining79');
            if (function_exists('wpc_local_trigger_refused')) {
                wpc_local_trigger_refused('no_apikey_or_orchestrator_url');
            }
            return 0;
        }
        $sent = 0;
        $kept_tombs = wpc_sized_trigger_tombstones();
        $deadline = microtime(true) + 20;
        foreach (array_chunk($keys, 6) as $i => $chunk_keys) {
            if (microtime(true) > $deadline) {
                break;
            }
            if ($i > 0) {
                usleep(1000000);
            }
            $chunk = [];
            $sent_keys = [];
            foreach ($chunk_keys as $k) {
                if (!wpc_szt_rung_allowed($spool[$k]['origin_url'], $spool[$k]['att'] ?? 0)) {
                    unset($spool[$k]);
                    continue;
                }
                if (wpc_sized_kept_original_held($spool[$k]['origin_url'], isset($spool[$k]['format']) && $spool[$k]['format'] === 'webp' ? 'webp' : 'avif', $kept_tombs)) {
                    unset($spool[$k]);
                    wpc_sized_kept_skip_note();
                    continue;
                }
                if (!empty($spool[$k]['att']) && (!wpc_encode_on_view_on() || !wpc_encode_on_view_origin_images()
                    || wps_ic_image_optimize::refusal((int) $spool[$k]['att'], 'sized-trigger') !== null)) {
                    unset($spool[$k]);
                    continue;
                }
                if (!empty($spool[$k]['att'])) {
                    wps_ic_image_optimize::release_restored((int) $spool[$k]['att'], 'sized-trigger');
                }
                $chunk[] = ['origin_url' => $spool[$k]['origin_url'], 'sizeLabel' => $spool[$k]['sizeLabel'], 'slot_w' => $spool[$k]['slot_w']]
                    + (!empty($spool[$k]['display_w']) ? ['display_w' => (int) $spool[$k]['display_w']] : [])
                    + (isset($spool[$k]['format']) && $spool[$k]['format'] === 'webp' ? ['format' => 'webp'] : []);
                $sent_keys[] = $k;
            }
            if (empty($chunk)) {
                if (function_exists('wpc_local_trigger_refused')) {
                    wpc_local_trigger_refused('entries_refused');
                }
                continue;
            }
            $resp = wps_ic_image_optimize::dispatch_sized($chunk);
            if (is_wp_error($resp) && $resp->get_error_code() === 'wpc_encode') {
                foreach ($chunk_keys as $k) {
                    unset($spool[$k]);
                }
                continue;
            }
            $labels = implode(',', array_map(function ($it) { return $it['sizeLabel']; }, $chunk));
            $code = is_wp_error($resp) ? 0 : (int) wp_remote_retrieve_response_code($resp);
            if ($code >= 200 && $code < 300) {
                $outcomes = wpc_sized_trigger_outcomes(wp_remote_retrieve_body($resp), $chunk);
                if (is_string($outcomes)) {
                    foreach ($chunk_keys as $k) {
                        unset($spool[$k]);
                    }
                    $sent += count($chunk_keys);
                    wpc_sized_trigger_log($outcomes === 'mismatch' ? 'results-mismatch' : 'no-results', ['n' => count($chunk), 'labels' => $labels, 'http' => $code]);
                } else {
                    $noops = [];
                    $tombs = [];
                    $failed = 0;
                    $done = 0;
                    foreach ($sent_keys as $i => $k) {
                        if (!isset($spool[$k])) {
                            continue;
                        }
                        if ($outcomes[$i][0] === 'done') {
                            unset($spool[$k]);
                            $done++;
                        } elseif ($outcomes[$i][0] === 'noop') {
                            $reason = $outcomes[$i][1];
                            $noops[$reason] = (isset($noops[$reason]) ? $noops[$reason] : 0) + 1;
                            $origin_url = (string) $spool[$k]['origin_url'];
                            if (wpc_sized_trigger_noop_hold($spool, $k, time()) === 'dropped') {
                                $tombs[] = ['url' => $origin_url, 'reason' => 'no_op:' . $reason];
                                wpc_sized_trigger_log('dropped', ['n' => 1, 'reason' => 'no_op:' . $reason, 'http' => $code, 'spool' => count($spool)]);
                            } else {
                                wpc_sized_trigger_log('no-op', ['reason' => $reason, 'nn' => (int) $spool[$k]['nn'], 'spool' => count($spool)]);
                            }
                        } else {
                            $tries = (isset($spool[$k]['n']) ? (int) $spool[$k]['n'] : 0) + 1;
                            if ($tries >= WPC_SIZED_SPOOL_TRIES) {
                                unset($spool[$k]);
                                $failed++;
                            } else {
                                $spool[$k]['n'] = $tries;
                            }
                        }
                    }
                    $sent += $done;
                    if (!empty($tombs)) {
                        wpc_sized_trigger_tombstone_add($tombs);
                    }
                    wpc_sized_trigger_noop_count($noops);
                    if ($failed > 0) {
                        wpc_sized_trigger_log('dropped', ['n' => $failed, 'http' => $code, 'spool' => count($spool)]);
                    }
                }
                wpc_sized_trigger_log('dispatched', ['n' => count($chunk), 'labels' => $labels, 'http' => $code, 'spool' => count($spool)]);
                error_log('[WPC SizedTrigger] dispatched items=' . count($chunk) . ' [' . $labels . '] http=' . $code
                    . ' resp=' . substr(preg_replace('/\s+/', ' ', (string) wp_remote_retrieve_body($resp)), 0, 400));
                continue;
            }
            error_log('[WPC SizedTrigger] deferred items=' . count($chunk) . ' [' . $labels . '] '
                . (is_wp_error($resp) ? 'ERR=' . $resp->get_error_message() : 'http=' . $code) . ' spool=' . count($spool));
            $retry_after = wpc_v2_retry_after_seconds(wp_remote_retrieve_header($resp, 'retry-after'));
            wpc_sized_trigger_log('deferred', ['n' => count($chunk), 'labels' => $labels, 'http' => $code, 'err' => is_wp_error($resp) ? substr((string) $resp->get_error_message(), 0, 120) : '', 'spool' => count($spool), 'retry_after' => $retry_after]);
            if ($code === 429 || ($code === 503 && $retry_after > 0)) {
                $now = time();
                $wait = max(60, min(3600, $retry_after > 0 ? $retry_after : 300));
                foreach ($spool as $spool_key => $spool_entry) {
                    if (is_array($spool_entry)) {
                        $spool[$spool_key]['t'] = $now;
                        $spool[$spool_key]['next'] = max((int) ($spool_entry['next'] ?? 0), $now + $wait);
                    }
                }
                wpc_sized_trigger_spool_commit($before, $spool);
                delete_transient('wpc_szt_draining79');
                wpc_sized_trigger_schedule_drain($wait);
                return $sent;
            }
            if ($code >= 400 && $code < 500) {
                $dropped = 0;
                foreach ($chunk_keys as $k) {
                    if (!isset($spool[$k])) {
                        continue;
                    }
                    $tries = (isset($spool[$k]['n']) ? (int) $spool[$k]['n'] : 0) + 1;
                    if ($tries >= WPC_SIZED_SPOOL_TRIES) {
                        unset($spool[$k]);
                        $dropped++;
                    } else {
                        $spool[$k]['n'] = $tries;
                    }
                }
                if ($dropped > 0) {
                    wpc_sized_trigger_log('dropped', ['n' => $dropped, 'http' => $code, 'spool' => count($spool)]);
                }
                continue;
            }
            break;
        }
        $spool = wpc_sized_trigger_spool_commit($before, $spool);
        delete_transient('wpc_szt_draining79');
        if (!empty($spool)) {
            wpc_sized_trigger_schedule_drain(wpc_sized_trigger_next_delay($spool));
        }
        return $sent;
    }
}
if (!defined('WPC_LANDED_HEAL_OPTION')) {
    define('WPC_LANDED_HEAL_OPTION', 'wpc_v2_landed_heal');
}

if (!function_exists('wpc_v2_landed_heal_hold')) {
    function wpc_v2_landed_heal_hold()
    {
        if (function_exists('wpc_policy_land') && wpc_policy_land() === 'off') {
            return 'land_off';
        }
        if (!function_exists('wpc_v2_pull_enabled') || !wpc_v2_pull_enabled()) {
            return 'pull_off';
        }
        if (function_exists('wpc_v2_is_store_broken_active') && wpc_v2_is_store_broken_active()) {
            return 'store_broken';
        }
        return '';
    }
}

if (!function_exists('wpc_v2_landed_heal_formats')) {
    function wpc_v2_landed_heal_formats()
    {
        $now = function_exists('wpc_encode_on_view_format_now') ? wpc_encode_on_view_format_now() : 'off';
        if ($now === 'avif') {
            return ['avif', 'webp'];
        }
        return $now === 'webp' ? ['webp'] : [];
    }
}

if (!function_exists('wpc_v2_landed_heal_room_full')) {
    function wpc_v2_landed_heal_room_full()
    {
        return wpc_sized_trigger_spool_room() <= wpc_szt_batch_count();
    }
}

if (!function_exists('wpc_v2_landed_heal_target')) {
    function wpc_v2_landed_heal_target($meta, $width, $format)
    {
        if (!is_array($meta) || empty($meta['file']) || empty($meta['width']) || (int) $width <= 0
            || !function_exists('wpc_v2_adaptive_variant_suffix')) {
            return '';
        }
        $natural = (int) $meta['width'];
        $full_size = (int) $width >= $natural;
        $target = wpc_szt_target($meta, $full_size ? $natural : (int) $width, $full_size);
        if (!$full_size && $target['suffix'] === '') {
            return '';
        }
        return $target['subdir'] . $target['stem'] . $target['suffix'] . '.' . $format;
    }
}

if (!function_exists('wpc_v2_landed_heal_tick')) {
    function wpc_v2_landed_heal_tick()
    {
        global $wpdb;
        $fresh = ['done' => 0, 'at' => 0, 'ki' => 0, 'walked' => 0, 'missing' => 0, 'reasked' => 0, 'refused' => 0, 'unmatched' => 0, 'barred' => 0, 'held' => ''];
        add_option(WPC_LANDED_HEAL_OPTION, $fresh, '', 'no');
        $state = get_option(WPC_LANDED_HEAL_OPTION, []);
        $state = is_array($state) ? $state + $fresh : $fresh;
        if (!empty($state['done']) || !class_exists('wps_ic_image_variants') || !is_object($wpdb)) {
            return $state;
        }
        $hold = wpc_v2_landed_heal_hold();
        $allowed = wpc_v2_landed_heal_formats();
        if ($hold === '' && !$allowed) {
            $hold = 'nextgen_off';
        }
        if ($hold !== '') {
            if ($state['held'] !== $hold) {
                $state['held'] = $hold;
                update_option(WPC_LANDED_HEAL_OPTION, $state, false);
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('landed-heal', '', '', ['held' => $hold, 'walked' => (int) $state['walked'], 'missing' => (int) $state['missing'], 'reasked' => (int) $state['reasked']]);
                }
            }
            return $state;
        }
        $lease = WPC_LANDED_HEAL_OPTION . '_lease';
        if (!add_option($lease, time(), '', 'no')) {
            if ((int) get_option($lease, 0) > time() - 300) {
                return $state;
            }
            update_option($lease, time(), false);
        }
        try {
            $state['held'] = '';
            $asks = max(1, (int) apply_filters('wpc_landed_heal_asks', 20));
            $per = max(1, (int) apply_filters('wpc_landed_heal_ids', 200));
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id >= %d ORDER BY post_id ASC LIMIT %d",
                'ic_local_variants', (int) $state['at'], $per
            ));
            $ids = is_array($ids) ? $ids : [];
            $uploads = wp_get_upload_dir();
            $base = rtrim((string) $uploads['basedir'], '/') . '/';
            $sent = 0;
            $capped = false;
            foreach ($ids as $id) {
                $id = (int) $id;
                $set = wps_ic_image_variants::get($id);
                $keys = array_keys($set);
                $meta = wp_get_attachment_metadata($id);
                $count = count($keys);
                for ($i = $id === (int) $state['at'] ? (int) $state['ki'] : 0; $i < $count; $i++) {
                    if ($sent >= $asks) {
                        $state['at'] = $id;
                        $state['ki'] = $i;
                        $capped = true;
                        break 2;
                    }
                    $key = (string) $keys[$i];
                    $entry = $set[$keys[$i]];
                    if (!preg_match('/^.+-(avif|webp)$/', $key, $m) || !is_array($entry) || empty($entry['size'])
                        || !empty($entry['skipped']) || !empty($entry['bg_no_improvement'])) {
                        continue;
                    }
                    $state['walked']++;
                    if (!in_array($m[1], $allowed, true)) {
                        $state['barred']++;
                        continue;
                    }
                    $path = wps_ic_image_variants::local_path($entry, $uploads);
                    if ($path === '') {
                        continue;
                    }
                    clearstatcache(true, $path);
                    if (@is_file($path)) {
                        continue;
                    }
                    $state['missing']++;
                    if (wpc_v2_landed_heal_room_full()) {
                        $state['walked']--;
                        $state['missing']--;
                        $state['at'] = $id;
                        $state['ki'] = $i;
                        $capped = true;
                        break 2;
                    }
                    $width = (int) wps_ic_image_variants::width($id, $key, basename($path));
                    $target = wpc_v2_landed_heal_target($meta, $width, $m[1]);
                    if ($target === '' || $base . $target !== $path) {
                        $state['unmatched']++;
                        continue;
                    }
                    if (wpc_v2_sized_trigger_queue($id, $width, $width, true, $m[1])) {
                        $state['reasked']++;
                        $sent++;
                    } elseif (wpc_v2_landed_heal_room_full()) {
                        $state['walked']--;
                        $state['missing']--;
                        $state['at'] = $id;
                        $state['ki'] = $i;
                        $capped = true;
                        break 2;
                    } else {
                        $state['refused']++;
                    }
                }
                $state['at'] = $id + 1;
                $state['ki'] = 0;
            }
            if (!$capped && count($ids) < $per) {
                $state['done'] = time();
            }
            update_option(WPC_LANDED_HEAL_OPTION, $state, false);
            if (!empty($state['done']) && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('landed-heal', '', '', ['walked' => (int) $state['walked'], 'missing' => (int) $state['missing'], 'reasked' => (int) $state['reasked'], 'refused' => (int) $state['refused'], 'unmatched' => (int) $state['unmatched'], 'barred' => (int) $state['barred'], 'done' => 1]);
            }
            return $state;
        } finally {
            delete_option($lease);
        }
    }
}

if (function_exists('add_action')) {
    add_action(WPC_SIZED_TRIGGER_DRAIN_HOOK, 'wpc_sized_trigger_drain');
    add_action('wpc_v2_pull_cron', 'wpc_sized_trigger_drain', 20);
}


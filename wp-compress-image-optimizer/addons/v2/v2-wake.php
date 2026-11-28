<?php


if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('wpc_v2_wake_register_route')) {
    function wpc_v2_wake_register_route()
    {
        register_rest_route('wpc/v2', '/wake', [
            'methods'             => 'POST',
            'callback'            => 'wpc_v2_wake_handler',
            'permission_callback' => '__return_true',  // HMAC is the auth
        ]);
    }
}
add_action('rest_api_init', 'wpc_v2_wake_register_route');


if (!function_exists('wpc_v2_wake_bad_spent')) {
    function wpc_v2_wake_bad_spent()
    {
        return (int) get_transient('wpc_wake_bad') >= max(1, (int) apply_filters('wpc_v2_wake_bad_budget', 20));
    }
}

if (!function_exists('wpc_v2_wake_bad_note')) {
    function wpc_v2_wake_bad_note()
    {
        $count = (int) get_transient('wpc_wake_bad') + 1;
        set_transient('wpc_wake_bad', $count, 300);
        return $count;
    }
}


if (!function_exists('wpc_v2_wake_failed')) {
    /**
     * Rule: every way the wake cannot run leaves image-wake-failed {reason}. Observed failure:
     * a refused or undispatchable wake answered with an error_log line only, so a site whose
     * wakes never reached the drain looked, from the receipts, like a site that got none.
     */
    function wpc_v2_wake_failed($reason)
    {
        wpc_cache_first_log('image-wake-failed', '', '', ['reason' => (string) $reason]);
    }
}

if (!function_exists('wpc_v2_wake_note')) {
    // Remote wake observability: the last wake's outcome, kept by the pull-state owner for the healthcheck.


    function wpc_v2_wake_note($outcome, $extra = [])
    {
        if (function_exists('wpc_v2_pull_state_note')) {
            wpc_v2_pull_state_note('wake', array_merge(['outcome' => (string) $outcome, 'reason' => (string) $outcome], $extra));
        }
    }
}
if (!function_exists('wpc_v2_wake_policy_drain')) {
    /**
     * The policy pull a signed wake owes, run once per request after the response is released,
     * by the wake's last shutdown callback. The image-drain fallback before it hands control
     * back (wpc_pull_loop_inline) instead of exiting, so this callback always runs.
     */
    function wpc_v2_wake_policy_drain()
    {
        if (apply_filters('wpc_wake_ack_first', true) && empty($GLOBALS['wpc_response_released'])) { return; }
        if (!empty($GLOBALS['wpc_wake_policy_drained']) || !function_exists('wpc_policy_drain_owed')) {
            return;
        }
        $GLOBALS['wpc_wake_policy_drained'] = true;
        if (function_exists('wpc_finish_request')) {
            wpc_finish_request();
        }
        @ignore_user_abort(true);
        @set_time_limit(150);
        $GLOBALS['wpc_signed_wake_request'] = true;
        wpc_policy_drain_owed('wake');
        unset($GLOBALS['wpc_signed_wake_request']);
    }
}
if (!function_exists('wpc_v2_wake_prepare')) {
    function wpc_v2_wake_prepare()
    {
        delete_option('wpc_wake_pending_items');
        $t2_wake_ms = (int) (microtime(true) * 1000);
        if (function_exists('wpc_v2_pull_breaker_reset')) {
            wpc_v2_pull_breaker_reset();
        }


        if (function_exists('wpc_v2_pull_enabled')
            && !wpc_v2_pull_enabled()
            && get_site_option('wpc_v2_pull_enabled', null) === null) {
            update_site_option('wpc_v2_pull_enabled', 1);
            error_log('[WPC Wake] self_heal pull_enabled re-enabled (verified wake + option absent + gate-off = DB-wipe signature)');
            wpc_v2_wake_note('self_heal_pull_enabled');
        }

        $target_deadline = $t2_wake_ms + 60000;
        wp_cache_delete('wpc_v2_drain_alive_until_ms', 'options');
        $current_deadline = (int) get_option('wpc_v2_drain_alive_until_ms', 0);
        if ($target_deadline > $current_deadline) {
            update_option('wpc_v2_drain_alive_until_ms', $target_deadline, false);
        }
    }
}

if (!function_exists('wpc_v2_wake_dispatch')) {
    function wpc_v2_wake_dispatch($wake_items)
    {
        $start_t = microtime(true);
        wpc_v2_wake_prepare();
        $dispatched = false;
        if (function_exists('wpc_v2_pull_drain_fire')) {
            $dispatched = (bool) wpc_v2_pull_drain_fire($wake_items);
        }
        if (!$dispatched && function_exists('wpc_v2_pull_enabled') && !wpc_v2_pull_enabled()) {
            wpc_v2_wake_failed('pull-disabled');
        }
        $fire_reason = $dispatched ? 'dispatched' : 'no_fire';
        if (function_exists('wpc_v2_pull_state')) {
            $wake_ps = wpc_v2_pull_state();
            if (isset($wake_ps['fire']['reason']) && (int) $wake_ps['fire']['t'] >= (int) $start_t) {
                $fire_reason = (string) $wake_ps['fire']['reason'];
            }
        }
        wpc_v2_wake_note('ok', ['dispatched' => $dispatched, 'reason' => $fire_reason, 'items' => count($wake_items)]);
        return [$dispatched, $fire_reason];
    }
}

if (!function_exists('wpc_v2_wake_handler')) {
    function wpc_v2_wake_handler($request)
    {
        $start_t = microtime(true);

        $raw_body   = $request->get_body();
        $sig_header = $request->get_header('X-WPC-Sig');

        if (function_exists('wpc_front_door_selftest_claim') && wpc_front_door_selftest_claim($request)) {
            return wpc_front_door_selftest_answer($sig_header, $raw_body);
        }

        $verify = wpc_v2_inbound_verify('wake', $sig_header, $raw_body, ['window' => 300, 'auth_status' => 401]);
        if (!$verify['ok']) {
            wpc_v2_wake_failed((string) $verify['reason']);
            if ($verify['reason'] !== 'bad-signature') {
                return new WP_REST_Response(['error' => $verify['reason']], (int) $verify['status']);
            }
            if (wpc_v2_wake_bad_spent()) {
                wpc_v2_wake_failed('rate-limited');
                return new WP_REST_Response(['error' => 'rate_limited'], 429);
            }
            $bad = wpc_v2_wake_bad_note();
            error_log(sprintf(
                '[WPC Wake] hmac_fail reason=%s bad_in_window=%d',
                isset($verify['detail']) ? $verify['detail'] : 'unknown',
                $bad
            ));

            $reason = (string) $verify['detail'];
            if (in_array($reason, ['sig_mismatch', 'plugin_no_apikey'], true)) {
                update_option('wpc_wake_key_owed', 1, false);
            }
            return new WP_REST_Response(['error' => 'hmac_fail', 'reason' => $reason, 'server_time' => time()], 401);
        }


        $body_parsed = !empty($raw_body) ? json_decode($raw_body, true) : null;
        if (is_array($body_parsed) && !empty($body_parsed['noop'])) {
            return new WP_REST_Response(['ok' => true, 'noop' => true], 202);
        }

        if (function_exists('wpc_policy_note_wake')) {
            wpc_policy_note_wake();
        }
        if (is_array($body_parsed) && class_exists('wps_ic_hero_land')) {
            if (isset($body_parsed['avif_mime']) && is_array($body_parsed['avif_mime']) && function_exists('wpc_origin_avif_mime_record')) {
                $outside = $body_parsed['avif_mime'];
                wpc_origin_avif_mime_record((int) ($outside['status'] ?? 0), strtolower(substr(trim(explode(';', (string) ($outside['type'] ?? ''))[0]), 0, 60)), !empty($outside['nosniff']) ? 'nosniff' : '', '', '');
            }
            if (!empty($body_parsed['unland']) && is_array($body_parsed['unland'])) {
                wps_ic_hero_land::unland($body_parsed['unland']);
            }
        }


        $wake_items = [];
        $norm_item = function ($src) {
            return [
                'imageID'   => isset($src['imageID'])   ? (string) $src['imageID']   : '',
                'sizeLabel' => isset($src['sizeLabel']) ? (string) $src['sizeLabel'] : '',
                'format'    => isset($src['format'])    ? (string) $src['format']    : '',
                'trace_id'  => isset($src['trace_id'])  ? (string) $src['trace_id']  : '',
            ];
        };
        if (is_array($body_parsed) && !empty($body_parsed['items']) && is_array($body_parsed['items'])) {
            foreach ($body_parsed['items'] as $it) {
                if (is_array($it)) $wake_items[] = $norm_item($it);
            }
        } elseif (is_array($body_parsed) && (isset($body_parsed['imageID']) || isset($body_parsed['sizeLabel']))) {
            $wake_items[] = $norm_item($body_parsed);
        }
        // T2 telemetry reads the first item (back-compat with the prior single-event log line).
        $t2_imageID    = !empty($wake_items) ? $wake_items[0]['imageID']   : '';
        $t2_sizeLabel  = !empty($wake_items) ? $wake_items[0]['sizeLabel'] : '';
        $t2_format     = !empty($wake_items) ? $wake_items[0]['format']    : '';
        $t2_trace_id   = !empty($wake_items) ? $wake_items[0]['trace_id']  : '';
        $t2_wake_ms    = (int) (microtime(true) * 1000);  // T2 — wall-clock at handler arrival
        $t2_orch_trace = $request->get_header('X-Orch-Trace');


        $owed_items = get_option('wpc_wake_pending_items', null);
        if (is_array($owed_items) && $owed_items) {
            $merged_items = [];
            foreach (array_merge($owed_items, $wake_items) as $owed_item) {
                if (is_array($owed_item)) {
                    $merged_items[(isset($owed_item['imageID']) ? $owed_item['imageID'] : '') . '|' . (isset($owed_item['sizeLabel']) ? $owed_item['sizeLabel'] : '') . '|' . (isset($owed_item['format']) ? $owed_item['format'] : '')] = $owed_item;
                }
            }
            $wake_items = array_values($merged_items);
        }

        $ack_first = wpc_policy_cohort('off_wake_ack_first') !== 1 && (bool) apply_filters('wpc_wake_ack_first', true);
        $dispatched = false;
        $fire_reason = 'deferred';
        if ($ack_first) {
            $can_release = function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
            if (!$can_release) {
                list($dispatched, $fire_reason) = wpc_v2_wake_dispatch($wake_items);
                if ($dispatched) {
                    $wake_tick = wp_next_scheduled('wpc_v2_pull_cron', ['wake']);
                    if ($wake_tick !== false) { wp_unschedule_event($wake_tick, 'wpc_v2_pull_cron', ['wake']); }
                }
                wpc_policy_schedule_resync(5);
            }
            if (!$dispatched) {
                update_option('wpc_wake_pending_items', array_slice($wake_items, 0, 50), false);
                if (!wp_next_scheduled('wpc_v2_pull_cron', ['wake'])) {
                    wp_schedule_single_event(time() + 5, 'wpc_v2_pull_cron', ['wake']);
                }
            }
            if ($can_release) {
                add_action('shutdown', function () use ($wake_items) {
                    if (wpc_finish_request(true)) {
                        list($sent) = wpc_v2_wake_dispatch($wake_items);
                        $wake_tick = wp_next_scheduled('wpc_v2_pull_cron', ['wake']);
                        if ($sent) {
                            if ($wake_tick !== false) { wp_unschedule_event($wake_tick, 'wpc_v2_pull_cron', ['wake']); }
                        } else {
                            update_option('wpc_wake_pending_items', array_slice($wake_items, 0, 50), false);
                            if ($wake_tick === false) { wp_schedule_single_event(time() + 5, 'wpc_v2_pull_cron', ['wake']); }
                        }
                    }
                }, PHP_INT_MAX - 2);
            }
        } else {
            list($dispatched, $fire_reason) = wpc_v2_wake_dispatch($wake_items);
            wpc_policy_schedule_resync(5);
        }
        wpc_v2_wake_note('ok', ['dispatched' => $dispatched, 'reason' => $fire_reason, 'items' => count($wake_items)]);

        $can_work = !$ack_first || function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
        unset($GLOBALS['wpc_wake_policy_drained']);
        if ($can_work && function_exists('wpc_policy_drain_owed')) {
            add_action('shutdown', 'wpc_v2_wake_policy_drain', PHP_INT_MAX);
        }
        if (function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request')) {
            add_action('shutdown', function () {
                if (empty($GLOBALS['wpc_response_released']) || empty($GLOBALS['wpc_wake_policy_drained'])) { return; }
                if (class_exists('wps_ic_hero_land')) {
                    wps_ic_hero_land::runDue(['released' => true, 'ahead' => 60]);
                }
            }, PHP_INT_MAX);
        }

        if ($can_work && function_exists('wpc_v2_pull_drain_loop_handler')) {
            $wpc_wake_items_for_inline = $wake_items;
            add_action('shutdown', function () use ($wpc_wake_items_for_inline, $ack_first) {
                if ($ack_first && empty($GLOBALS['wpc_response_released'])) { return; }
                if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) {
                    wpc_finish_request();
                } elseif (function_exists('litespeed_finish_request')) {
                    @litespeed_finish_request();
                }

                if (get_transient('wpc_v2_inline_drain_pending')) {
                    wpc_v2_pull_state_note('inline', ['reason' => 'already_pending']);
                    return;
                }
                set_transient('wpc_v2_inline_drain_pending', 1, 8);
                @ignore_user_abort(true);
                @set_time_limit(150);
                wpc_diag_sleep(3, 'v2-wake');
                if (get_transient('wpc_v2_drain_worker_started')) {
                    wpc_v2_pull_state_note('inline', ['reason' => 'worker_started']);
                    return;
                }
                error_log('[WPC Wake] loopback_worker_never_started — running drain inline');
                $apikey_inline = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
                if ($apikey_inline === '') {
                    wpc_v2_wake_failed('no-apikey');
                    wpc_v2_pull_state_note('inline', ['reason' => 'no_apikey']);
                    return;
                }
                $_POST['t']   = (string) time();
                $_POST['src'] = 'inline';
                $_POST['sig'] = hash_hmac('sha256', 'wpc_v2_pull_drain.' . $_POST['t'], $apikey_inline);
                if (is_array($wpc_wake_items_for_inline) && !empty($wpc_wake_items_for_inline)) {
                    $items_inline = wp_json_encode(array_slice(array_values($wpc_wake_items_for_inline), 0, 50));
                    if (is_string($items_inline)) {
                        $_POST['items'] = $items_inline;
                    }
                }
                wpc_v2_pull_state_note('inline', ['reason' => 'ran']);
                $GLOBALS['wpc_pull_loop_inline'] = true;
                wpc_v2_pull_drain_loop_handler();
                unset($GLOBALS['wpc_pull_loop_inline']);
                delete_option('wpc_wake_pending_items');
                $wake_tick_after = wp_next_scheduled('wpc_v2_pull_cron', ['wake']);
                if ($wake_tick_after !== false) { wp_unschedule_event($wake_tick_after, 'wpc_v2_pull_cron', ['wake']); }
            }, PHP_INT_MAX - 1);
        }

        $wall_ms = (int) round((microtime(true) - $start_t) * 1000);

        // Legacy summary line — keep for back-compat with any log scraping
        error_log(sprintf(
            '[WPC Wake] ok dispatched=%d wall_ms=%d',
            $dispatched ? 1 : 0, $wall_ms
        ));


        // T1 (write completion). Diff(T2 - T1) is the cross-system race
        // window. If T2 < T1 anywhere, the await was bypassed.
        error_log(sprintf(
            '[WPC Wake] T2 wake_ms=%d trace_id=%s imageID=%s sizeLabel=%s format=%s dispatched=%d orch_trace_hdr=%s items=%d%s',
            $t2_wake_ms,
            $t2_trace_id !== '' ? $t2_trace_id : '(missing)',
            $t2_imageID !== '' ? $t2_imageID : '(missing)',
            $t2_sizeLabel !== '' ? $t2_sizeLabel : '(missing)',
            $t2_format !== '' ? $t2_format : '(missing)',
            $dispatched ? 1 : 0,
            $t2_orch_trace !== null ? $t2_orch_trace : '(missing)',
            count($wake_items),


            empty($wake_items) ? ' shape=old' : ' shape=new'
        ));

        $answer = [
            'accepted'   => true,
            'ok'         => true,
            'dispatched' => $dispatched,
            'wall_ms'    => $wall_ms,


            't2_wake_ms' => $t2_wake_ms,
            'trace_id'   => $t2_trace_id,
        ];
        if (!$dispatched) {
            $answer['reason'] = $fire_reason;
        }
        if (function_exists('wpc_v2_pull_state_last')) {
            $answer = array_merge($answer, wpc_v2_pull_state_last());
        }
        if (class_exists('wps_ic_hero_land')) {
            $heroLand = wps_ic_hero_land::wakeLast();
            if ($heroLand !== null) { $answer['hero_land'] = $heroLand; }
            $unsent = $heroLand !== null ? wps_ic_hero_land::warmUnsent() : [];
            if ($unsent !== []) { $answer['warm_unsent'] = $unsent; }
        }
        if (is_array($body_parsed) && isset($body_parsed['max_answer'])) {
            $cap = max(256, min(65536, (int) $body_parsed['max_answer']));
            $size = static function ($value) { return strlen((string) (function_exists('wp_json_encode') ? wp_json_encode($value) : json_encode($value))); };
            if ($size($answer) > $cap) {
                $answer['trunc'] = 1;
                $dropped = false;
                while ($size($answer) > $cap && (isset($answer['hero_land']) || isset($answer['warm_unsent']))) {
                    $lane = isset($answer['hero_land']) ? 'hero_land' : 'warm_unsent';
                    $dropped = true;
                    $list = $lane === 'hero_land' ? ($answer['hero_land']['rows'] ?? null) : $answer['warm_unsent'];
                    if (is_array($list) && $list !== []) {
                        array_pop($list);
                        if ($lane === 'hero_land') {
                            $answer['hero_land']['rows'] = $list;
                        } else {
                            $answer['warm_unsent'] = $list;
                        }
                    } else {
                        unset($answer[$lane]);
                    }
                }
                if (!$dropped) {
                    unset($answer['trunc']);
                }
            }
        }
        return new WP_REST_Response($answer, $ack_first ? 202 : 200);
    }
}

if (!function_exists('wpc_v2_crit_wipe_register_route')) {
    function wpc_v2_crit_wipe_register_route()
    {
        if (!apply_filters('wpc_crit_wipe_remote', true)) {
            return;
        }
        register_rest_route('wpc/v2', '/crit-wipe', [
            'methods'             => 'POST',
            'callback'            => 'wpc_v2_crit_wipe_handler',
            'permission_callback' => '__return_true',  // HMAC is the auth
        ]);
    }
}
add_action('rest_api_init', 'wpc_v2_crit_wipe_register_route');

if (!function_exists('wpc_v2_crit_wipe_log')) {
    function wpc_v2_crit_wipe_log($result, array $extra = [])
    {
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('crit-wipe-remote', '', '', ['result' => (string) $result] + $extra);
        }
    }
}

if (!function_exists('wpc_v2_crit_wipe_run')) {
    function wpc_v2_crit_wipe_run()
    {
        @ignore_user_abort(true);
        @set_time_limit(120);
        try {
            $marked = function_exists('wpc_crit_invalidate') ? (int) wpc_crit_invalidate('all', 'crit-wipe-remote', 'stale') : 0;
            $used = function_exists('wpc_crit_purge_used_css') ? wpc_crit_purge_used_css('crit-wipe-remote') : ['bundles' => 0, 'pointers' => 0];
            if (function_exists('wpc_crit_purge_redispatch')) {
                wpc_crit_purge_redispatch(false);
            }
            wpc_v2_crit_wipe_log('ran', ['marked' => $marked] + $used);
        } catch (\Throwable $e) {
            wpc_v2_crit_wipe_log('error', ['msg' => substr($e->getMessage(), 0, 120)]);
        }
    }
}
add_action('wpc_crit_wipe_remote_run', 'wpc_v2_crit_wipe_run');

if (!function_exists('wpc_v2_crit_wipe_schedule')) {
    function wpc_v2_crit_wipe_schedule()
    {
        if (!wp_next_scheduled('wpc_crit_wipe_remote_run')) {
            wp_schedule_single_event(time() + 5, 'wpc_crit_wipe_remote_run');
        }
        wpc_v2_crit_wipe_log('scheduled');
    }
}

if (!function_exists('wpc_v2_crit_wipe_after_response')) {
    function wpc_v2_crit_wipe_after_response()
    {
        if (!wpc_finish_request(true)) {
            wpc_v2_crit_wipe_schedule();
            return;
        }
        wpc_v2_crit_wipe_run();
    }
}

if (!function_exists('wpc_v2_crit_wipe_handler')) {
    function wpc_v2_crit_wipe_handler($request)
    {
        if (!apply_filters('wpc_crit_wipe_remote', true)) {
            return new WP_REST_Response(['error' => 'not_found'], 404);
        }
        $verify = wpc_v2_inbound_verify('crit-wipe', $request->get_header('X-WPC-Sig'), $request->get_body(), ['window' => 300, 'auth_status' => 401]);
        if (!$verify['ok']) {
            wpc_v2_crit_wipe_log('refused', ['reason' => (string) $verify['reason'], 'detail' => isset($verify['detail']) ? (string) $verify['detail'] : '']);
            if ($verify['reason'] !== 'bad-signature') {
                return new WP_REST_Response(['error' => $verify['reason']], (int) $verify['status']);
            }
            if (wpc_v2_wake_bad_spent()) {
                return new WP_REST_Response(['error' => 'rate_limited'], 429);
            }
            wpc_v2_wake_bad_note();
            return new WP_REST_Response(['error' => 'hmac_fail', 'reason' => (string) $verify['detail'], 'server_time' => time()], 401);
        }
        $signed = json_decode((string) $request->get_body(), true);
        if (!is_array($signed) || ($signed['action'] ?? null) !== 'crit-wipe') {
            wpc_v2_crit_wipe_log('refused', ['reason' => 'action', 'detail' => 'action']);
            if (wpc_v2_wake_bad_spent()) {
                return new WP_REST_Response(['error' => 'rate_limited'], 429);
            }
            wpc_v2_wake_bad_note();
            return new WP_REST_Response(['error' => 'hmac_fail', 'reason' => 'action', 'server_time' => time()], 401);
        }
        $last = (int) get_transient('wpc_crit_wipe_remote_at');
        if ($last > 0 && time() - $last < 10 * 60) {
            wpc_v2_crit_wipe_log('recent', ['age' => time() - $last]);
            return new WP_REST_Response(['accepted' => false, 'reason' => 'recent'], 202);
        }
        set_transient('wpc_crit_wipe_remote_at', time(), 10 * 60);
        if (function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request')) {
            add_action('shutdown', 'wpc_v2_crit_wipe_after_response', PHP_INT_MAX - 2);
        } else {
            wpc_v2_crit_wipe_schedule();
        }
        return new WP_REST_Response(['accepted' => true], 202);
    }
}

if (!function_exists('wpc_front_door_selftest_on')) {
    function wpc_front_door_selftest_on()
    {
        return apply_filters('wpc_front_door_selftest', true) !== false;
    }
}

if (!function_exists('wpc_front_door_state')) {
    function wpc_front_door_state()
    {
        $s = function_exists('wpc_policy_opt_fresh') ? wpc_policy_opt_fresh('wpc_front_door', null) : get_option('wpc_front_door', null);
        return is_array($s) && (int) ($s['at'] ?? 0) > 0 ? $s : null;
    }
}

if (!function_exists('wpc_front_door_echo')) {
    function wpc_front_door_echo()
    {
        $s = wpc_front_door_selftest_on() ? wpc_front_door_state() : null;
        return [
            'front_door_ok'   => $s === null ? null : !empty($s['ok']),
            'front_door_code' => $s === null || (int) ($s['code'] ?? 0) <= 0 ? null : (int) $s['code'],
            'front_door_at'   => $s === null ? null : gmdate('Y-m-d\TH:i:s\Z', (int) $s['at']),
        ];
    }
}

if (!function_exists('wpc_front_door_selftest_claim')) {
    function wpc_front_door_selftest_claim($request)
    {
        $given = (string) $request->get_header('X-WPC-Selftest');
        if ($given === '') {
            return false;
        }
        $token = get_transient('wpc_front_door_token');
        if (!is_string($token) || $token === '' || !hash_equals($token, $given)) {
            return false;
        }
        delete_transient('wpc_front_door_token');
        return true;
    }
}

if (!function_exists('wpc_front_door_selftest_answer')) {
    function wpc_front_door_selftest_answer($sig_header, $raw_body)
    {
        $GLOBALS['wpc_front_door_selftest_req'] = true;
        $v = wpc_v2_verify_hmac((string) $sig_header, (string) $raw_body, 300, '', 'v2:wake');
        unset($GLOBALS['wpc_front_door_selftest_req']);
        if (empty($v['ok'])) {
            return new WP_REST_Response(['error' => 'selftest_sig', 'reason' => (string) ($v['reason'] ?? '')], 401);
        }
        return new WP_REST_Response(['ok' => true, 'noop' => true], 202);
    }
}

if (!function_exists('wpc_front_door_selftest_run')) {
    function wpc_front_door_selftest_run()
    {
        $apikey = function_exists('wpc_v2_get_apikey') ? (string) wpc_v2_get_apikey() : '';
        foreach (['rest_url', 'wp_remote_post', 'wp_generate_password', 'wp_json_encode', 'set_transient', 'delete_transient', 'update_option'] as $needed) {
            if (!function_exists($needed)) {
                return false;
            }
        }
        if ($apikey === '') {
            return false;
        }
        $url   = (string) apply_filters('wpc_front_door_selftest_url', rest_url('wpc/v2/wake'));
        $token = wp_generate_password(24, false, false);
        set_transient('wpc_front_door_token', $token, 60);
        $body = wp_json_encode(['noop' => 1]);
        $ts   = time();
        $sig  = hash_hmac('sha256', $ts . '.' . hash('sha256', (string) $body), $apikey);
        $res  = wp_remote_post($url, [
            'timeout'     => 5,
            'redirection' => 0,
            'sslverify'   => true,
            'headers'     => [
                'Content-Type'    => 'application/json',
                'X-WPC-Sig'       => 't=' . $ts . ',v1=' . $sig,
                'X-WPC-Selftest'  => $token,
                'User-Agent'      => 'WPCompress/' . (defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '7'),
            ],
            'body'        => $body,
        ]);
        delete_transient('wpc_front_door_token');
        $code = 0;
        $err  = '';
        $ok   = false;
        if (is_wp_error($res)) {
            $err = substr(preg_replace('/[^A-Za-z0-9 _.:\-]/', '', (string) $res->get_error_message()), 0, 60);
        } else {
            $code = (int) wp_remote_retrieve_response_code($res);
            $json = json_decode((string) wp_remote_retrieve_body($res), true);
            $ok   = $code >= 200 && $code < 300 && is_array($json) && !empty($json['noop']);
            $err  = $ok ? '' : ($code >= 200 && $code < 300 ? 'not-wpc-answer' : 'http-' . $code);
        }
        update_option('wpc_front_door', ['ok' => $ok, 'code' => $code, 'at' => time(), 'err' => $err], false);
        return $ok;
    }
}

if (!function_exists('wpc_front_door_selftest_tick')) {
    function wpc_front_door_selftest_tick()
    {
        if (!wpc_front_door_selftest_on() || !function_exists('wpc_policy_lane_ok') || !wpc_policy_lane_ok('cron')) {
            return false;
        }
        if (function_exists('wpc_under_pressure') && wpc_under_pressure()) {
            return false;
        }
        $s = wpc_front_door_state();
        if ($s !== null && time() - (int) $s['at'] < DAY_IN_SECONDS) {
            return false;
        }
        if (get_transient('wpc_front_door_lock')) {
            return false;
        }
        set_transient('wpc_front_door_lock', 1, 120);
        try {
            return wpc_front_door_selftest_run();
        } finally {
            delete_transient('wpc_front_door_lock');
        }
    }
}
add_action('wpc_v2_pull_cron', 'wpc_front_door_selftest_tick', 24);

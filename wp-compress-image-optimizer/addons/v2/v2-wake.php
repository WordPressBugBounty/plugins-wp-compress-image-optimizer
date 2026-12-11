<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-wake.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
include __DIR__ . '/../cache/wpc-shim.php';

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('wpc_v2_wake_register_route')) {
    function wpc_v2_wake_register_route()
    {
        register_rest_route('wpc/v2', '/wake', [
            'methods'             => 'POST',
            'callback'            => 'wpc_v2_wake_handler',
            'permission_callback' => '__return_true',  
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

    function wpc_v2_wake_failed($reason)
    {
        wpc_cache_first_log('image-wake-failed', '', '', ['reason' => (string) $reason]);
    }
}

if (!function_exists('wpc_v2_wake_note')) {

    function wpc_v2_wake_note($outcome, $extra = [])
    {
        if (function_exists('wpc_v2_pull_state_note')) {
            wpc_v2_pull_state_note('wake', array_merge(['outcome' => (string) $outcome, 'reason' => (string) $outcome], $extra));
        }
    }
}
if (!function_exists('wpc_v2_wake_reasons')) {
    function wpc_v2_wake_reasons()
    {
        return ['dispatched', 'queued', 'noop', 'auth_refused', 'rate_limited', 'pull_disabled', 'cooloff', 'drain_busy', 'no_apikey', 'bad_admin_url', 'loopback_failed', 'not_dispatched'];
    }
}

if (!function_exists('wpc_v2_wake_reason_of')) {
    function wpc_v2_wake_reason_of($dispatched, $fireReason)
    {
        if ($dispatched) {
            return 'dispatched';
        }
        $map = [
            'deferred'                => 'queued',
            'pull_disabled'           => 'pull_disabled',
            'pull-disabled'           => 'pull_disabled',
            'cooloff_active'          => 'cooloff',
            'drain_running_lock_held' => 'drain_busy',
            'empty_apikey'            => 'no_apikey',
            'bad_admin_url'           => 'bad_admin_url',
            'fsockopen_failed'        => 'loopback_failed',
        ];
        return isset($map[(string) $fireReason]) ? $map[(string) $fireReason] : 'not_dispatched';
    }
}

if (!function_exists('wpc_v2_wake_seal')) {
    function wpc_v2_wake_seal($response, $reason)
    {
        $response->header('X-WPC-Wake', '1');
        $response->header('X-WPC-Wake-Reason', in_array($reason, wpc_v2_wake_reasons(), true) ? $reason : 'not_dispatched');
        return $response;
    }
}

if (!function_exists('wpc_v2_wake_fit')) {
    function wpc_v2_wake_fit(array $answer, $cap)
    {
        $size = static function ($value) { return strlen((string) (function_exists('wp_json_encode') ? wp_json_encode($value) : json_encode($value))); };
        if ($size($answer) <= $cap) {
            return $answer;
        }
        $answer['trunc'] = 1;
        $dropped = false;
        $order = ['hero_land', 'warm_unsent', 'unland', 'last_get', 'last_exit', 'wake_reason', 'reason', 'trace_id', 'pages'];
        while ($size($answer) > $cap) {
            $key = null;
            foreach ($order as $candidate) {
                if (array_key_exists($candidate, $answer)) { $key = $candidate; break; }
            }
            if ($key === null) { break; }
            $dropped = true;
            $list = null;
            if ($key === 'hero_land') {
                $list = is_array($answer['hero_land']) ? ($answer['hero_land']['rows'] ?? null) : null;
            } elseif ($key === 'warm_unsent' || $key === 'unland' || $key === 'pages') {
                $list = $answer[$key];
            }
            if (!is_array($list) || $list === []) {
                unset($answer[$key]);
                continue;
            }
            array_pop($list);
            if ($key === 'hero_land') {
                $answer['hero_land']['rows'] = $list;
            } elseif ($list === []) {
                unset($answer[$key]);
            } else {
                $answer[$key] = $list;
            }
        }
        if (!$dropped) {
            unset($answer['trunc']);
        }
        return $answer;
    }
}

if (!function_exists('wpc_v2_wake_refused_note')) {
    function wpc_v2_wake_refused_note($reason)
    {
        $last = get_option('wpc_wake_refused', null);
        $now  = time();
        if (is_array($last) && $now - (int) ($last['at'] ?? 0) < 60) {
            return;
        }
        update_option('wpc_wake_refused', ['reason' => (string) $reason, 'at' => $now], false);
    }
}

if (!function_exists('wpc_v2_wake_policy_drain')) {

    function wpc_v2_wake_policy_drain($clear_backoff = null)
    {
        if (!is_bool($clear_backoff)) {
            $clear_backoff = null;
        }
        if (empty($GLOBALS['wpc_response_released']) && ($clear_backoff !== null || apply_filters('wpc_wake_ack_first', true))) {
            if (wpc_policy_owed() > 0) {
                wpc_policy_schedule_resync(5, $clear_backoff === true);
            }
            return;
        }
        if (!empty($GLOBALS['wpc_wake_policy_drained']) || !function_exists('wpc_policy_drain_owed')) {
            return;
        }
        $GLOBALS['wpc_wake_policy_drained'] = true;
        @wpc_host_call('ignore_user_abort', true);
        @wpc_host_call('set_time_limit', 150);
        $GLOBALS['wpc_signed_wake_request'] = true;
        try {
            wpc_policy_drain_owed('wake', $clear_backoff);
        } finally {
            unset($GLOBALS['wpc_signed_wake_request']);
        }
    }
}

if (!function_exists('wpc_v2_wake_policy_backoff')) {
    function wpc_v2_wake_policy_backoff(array $item, $allow_bypass)
    {
        $raw = $item['policy_rev'] ?? null;
        if (!array_key_exists('policy_rev', $item) && preg_match('/(?:^|:)rev=([^:]*)(?=:|$)/', $item['trace_id'], $match)) {
            $raw = $match[1];
        }
        $rev = null;
        if ((is_int($raw) || is_string($raw)) && preg_match('/\A[0-9]+\z/', (string) $raw)) {
            $digits = ltrim((string) $raw, '0');
            if ($digits === '' || (string) (int) $digits === $digits) {
                $rev = (int) $digits;
            }
        }
        $seen = (int) (wpc_policy_get('wpc_levers', [])['rev'] ?? 0);
        $bypass = $allow_bypass && ($rev === null || $rev > $seen);
        wpc_cache_first_log('wake-policy-rev', '', '', ['rev' => $rev, 'seen' => $seen, 'bypass' => $bypass ? 1 : 0]);
        return $bypass;
    }
}

if (!function_exists('wpc_v2_wake_crit_land')) {
    function wpc_v2_wake_crit_page_hash($key, $home, $prefix, array $child_paths)
    {
        $url = wpc_land_page_url($key);
        $scoped = wps_ic_url_key::sanitizeSameHostUrl($url, $home);
        if ($scoped === '') {
            return '';
        }
        $path = rtrim((string) parse_url($scoped, PHP_URL_PATH), '/') . '/';
        if (strpos($path, $prefix) !== 0) {
            return '';
        }
        foreach ($child_paths as $child) {
            if (strpos($path, $child) === 0) {
                return '';
            }
        }
        return substr(sha1(wpc_crit_pointer_key($url)), 0, 16);
    }

    function wpc_v2_wake_crit_children($home, $prefix)
    {
        if (!is_multisite() || is_subdomain_install()) {
            return [];
        }
        $host = preg_replace('/^www\./', '', strtolower((string) parse_url($home, PHP_URL_HOST)));
        $site = get_site();
        $domains = array_unique([$host, 'www.' . $host, $site->domain ?? $host]);
        $children = [];
        foreach (get_sites(['number' => 0, 'domain__in' => $domains, 'site__not_in' => [get_current_blog_id()]]) as $other) {
            $path = rtrim($other->path, '/') . '/';
            if ($path !== $prefix && strpos($path, $prefix) === 0) {
                $children[] = $path;
            }
        }
        return $children;
    }

    function wpc_v2_wake_crit_index($root, $home, $prefix, array $child_paths, array $hashes)
    {
        clearstatcache(true, $root);
        $scope = [$home, $child_paths, $root, (int) @filemtime($root)];
        $cached = get_transient('wpc_wake_crit_index');
        if (is_array($cached) && $cached['scope'] === $scope && !array_diff_key($hashes, $cached['keys'])) {
            return $cached['keys'];
        }
        $keys = [];
        foreach (wpc_glob($root . '/*', GLOB_ONLYDIR) as $dir) {
            if (!is_file($dir . '/url.txt') && !is_file($dir . '/land_uuid.txt')) {
                continue;
            }
            $key = basename($dir);
            $hash = wpc_v2_wake_crit_page_hash($key, $home, $prefix, $child_paths);
            if ($hash !== '') {
                $keys[$hash][] = $key;
            }
        }
        set_transient('wpc_wake_crit_index', ['scope' => $scope, 'keys' => $keys], 300);
        return $keys;
    }

    function wpc_v2_wake_crit_land(array $traces, $released = false)
    {
        if (!defined('WPS_IC_CRITICAL') || !function_exists('wpc_land_page_url') || !class_exists('wps_ic_url_key')) {
            return;
        }
        $root = rtrim(WPS_IC_CRITICAL, '/');
        $home = home_url('/');
        $prefix = rtrim((string) parse_url($home, PHP_URL_PATH), '/') . '/';
        $child_paths = wpc_v2_wake_crit_children($home, $prefix);
        $requests = [];
        $hashes = [];
        foreach ($traces as $trace) {
            preg_match('/\Acrit_land:([a-f0-9]{8}[a-f0-9-]{0,56})(?::([a-f0-9]{16})?)?\z/i', $trace, $match);
            $hash = strtolower($match[2] ?? '');
            $requests[] = [$match[1] ?? '', $hash];
            if ($hash !== '') {
                $hashes[$hash] = true;
            }
        }
        $keys = wpc_v2_wake_crit_index($root, $home, $prefix, $child_paths, $hashes);

        $mark_all = false;
        $targets = [];
        foreach ($requests as [$uuid, $hash]) {
            $matched = false;
            foreach ($keys[$hash] ?? [] as $key) {
                if (wpc_v2_wake_crit_page_hash($key, $home, $prefix, $child_paths) === $hash) {
                    $targets[$key] = $uuid;
                    $matched = true;
                }
            }
            if (!$matched) {
                $mark_all = true;
                wpc_cache_first_log('wake-crit-land', 'none', '', ['uuid8' => substr($uuid, 0, 8), 'action' => 'marked']);
            }
        }
        $can_mark = function_exists('wpc_pointer_mark_due');
        if ($mark_all && $can_mark) {
            foreach ($keys as $pages) {
                foreach ($pages as $key) {
                    if (trim((string) @file_get_contents($root . '/' . $key . '/land_uuid.txt')) !== ''
                        && wpc_v2_wake_crit_page_hash($key, $home, $prefix, $child_paths) !== '') {
                        wpc_pointer_mark_due($key);
                    }
                }
            }
        }

        if ($released && $targets !== []) {
            @wpc_host_call('ignore_user_abort', true);
        }
        $count = 0;
        foreach ($targets as $key => $uuid) {
            $land_file = $root . '/' . $key . '/land_uuid.txt';
            $landed = trim((string) @file_get_contents($land_file));
            $action = 'marked';
            if ($landed === $uuid) {
                $action = 'current';
            } elseif (++$count <= 3) {
                if ($landed === '') {
                    wpc_v2_wake_crit_first_land($key);
                } elseif ($released || (function_exists('wp_doing_cron') && wp_doing_cron()
                    && (!function_exists('wpc_bg_lane_allowed') || wpc_bg_lane_allowed('wpc_pointer_tick_run')))) {
                    wpc_pull_on_storage_pointer_mismatch($key, true);
                } elseif (wp_next_scheduled('wpc_pointer_tick_run', [$key]) !== false
                    || wpc_pl_sched(time() + 5, 'wpc_pointer_tick_run', [$key])) {
                    $action = 'scheduled';
                }
                if ($action !== 'scheduled' && trim((string) @file_get_contents($land_file)) === $uuid) {
                    $action = 'pulled';
                }
            }
            if ($action === 'marked' && $can_mark) {
                wpc_pointer_mark_due($key);
            }
            wpc_cache_first_log('wake-crit-land', $key, '', ['uuid8' => substr($uuid, 0, 8), 'action' => $action]);
        }
    }

    function wpc_v2_wake_crit_first_land($key)
    {
        if (!apply_filters('wpc_pointer_tick', true) || wpc_under_pressure() || wpc_pipeline_key_junk($key)) {
            return;
        }
        if (!class_exists('wps_criticalCss') && defined('WPS_IC_DIR')) {
            include_once WPS_IC_DIR . 'addons/criticalCss/criticalCss-v2.php';
        }
        if (class_exists('wps_criticalCss')) {
            $crit = new wps_criticalCss();
            $uuid = $crit->fetchLatestPointerUuid($key);
            if (strlen($uuid) >= 8) {
                $crit->pullDerivedArtifacts($key, $uuid, true, 0, ['via' => 'pointer']);
            }
        }
    }

    function wpc_v2_wake_crit_schedule(array $traces)
    {
        $args = [array_values(array_unique($traces))];
        if (!wp_next_scheduled('wpc_v2_wake_crit_cron', $args)) {
            wp_schedule_single_event(time() + 5, 'wpc_v2_wake_crit_cron', $args);
        }
    }
}
add_action('wpc_v2_wake_crit_cron', 'wpc_v2_wake_crit_land');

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
            wpc_trace_log('[WPC Wake] self_heal pull_enabled re-enabled (verified wake + option absent + gate-off = DB-wipe signature)');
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

if (!function_exists('wpc_v2_wake_payload')) {
    function wpc_v2_wake_payload($payload, &$unland_report = null)
    {
        if (is_array($payload) && class_exists('wps_ic_hero_land')) {
            if (isset($payload['avif_mime']) && is_array($payload['avif_mime']) && function_exists('wpc_origin_avif_mime_record')) {
                $outside = $payload['avif_mime'];
                wpc_origin_avif_mime_record((int) ($outside['status'] ?? 0), strtolower(substr(trim(explode(';', (string) ($outside['type'] ?? ''))[0]), 0, 60)), !empty($outside['nosniff']) ? 'nosniff' : '', '', '');
            }
            if (!empty($payload['unland']) && is_array($payload['unland'])) {
                wps_ic_hero_land::unland($payload['unland'], $unland_report);
            }
        }
    }
}

if (!function_exists('wpc_v2_wake_payload_cron')) {
    function wpc_v2_wake_payload_cron($source = '', $payload = [])
    {
        if ($source === 'wake' && is_array($payload) && $payload !== []) {
            wpc_v2_wake_payload($payload);
        }
    }
}
add_action('wpc_v2_pull_cron', 'wpc_v2_wake_payload_cron', 5, 2);

if (!function_exists('wpc_v2_wake_handler')) {
    function wpc_v2_wake_handler($request)
    {
        $start_t = microtime(true);
        $unland_report = [];

        $raw_body   = $request->get_body();
        $sig_header = $request->get_header('X-WPC-Sig');

        if (function_exists('wpc_front_door_selftest_claim') && wpc_front_door_selftest_claim($request)) {
            return wpc_front_door_selftest_answer($sig_header, $raw_body);
        }

        $verify = wpc_v2_inbound_verify('wake', $sig_header, $raw_body, ['window' => 300, 'auth_status' => 401]);
        if (!$verify['ok']) {
            wpc_v2_wake_failed((string) $verify['reason']);
            if ($verify['reason'] !== 'bad-signature') {
                wpc_v2_wake_refused_note('auth_refused');
                return wpc_v2_wake_seal(new WP_REST_Response(['error' => $verify['reason']], (int) $verify['status']), 'auth_refused');
            }
            if (wpc_v2_wake_bad_spent()) {
                wpc_v2_wake_failed('rate-limited');
                wpc_v2_wake_refused_note('rate_limited');
                return wpc_v2_wake_seal(new WP_REST_Response(['error' => 'rate_limited'], 429), 'rate_limited');
            }
            $bad = wpc_v2_wake_bad_note();
            wpc_trace_log(sprintf(
                '[WPC Wake] hmac_fail reason=%s bad_in_window=%d',
                isset($verify['detail']) ? $verify['detail'] : 'unknown',
                $bad
            ));

            $reason = (string) $verify['detail'];
            if (in_array($reason, ['sig_mismatch', 'plugin_no_apikey'], true)) {
                update_option('wpc_wake_key_owed', 1, false);
            }
            wpc_v2_wake_refused_note('auth_refused');
            return wpc_v2_wake_seal(new WP_REST_Response(['error' => 'hmac_fail', 'reason' => $reason, 'server_time' => time()], 401), 'auth_refused');
        }

        if (get_option('wpc_wake_refused', null) !== null) {
            delete_option('wpc_wake_refused');
        }

        $body_parsed = !empty($raw_body) ? json_decode($raw_body, true) : null;
        if (is_array($body_parsed) && !empty($body_parsed['noop'])) {
            return wpc_v2_wake_seal(new WP_REST_Response(['ok' => true, 'noop' => true], 202), 'noop');
        }

        $recovery = wpc_policy_cohort('wake_recovery') === 1;
        if ($recovery && is_array($body_parsed)) {
            $payload = array_intersect_key($body_parsed, ['avif_mime' => true, 'unland' => true]);
            if ($payload !== []) {
                $payload_args = ['wake', $payload];
                if (!wp_next_scheduled('wpc_v2_pull_cron', $payload_args)) {
                    wp_schedule_single_event(time() + 5, 'wpc_v2_pull_cron', $payload_args);
                }
                if (function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request')) {
                    add_action('shutdown', function () use ($payload, $payload_args) {
                        if (!wpc_finish_request(true)) { return; }
                        wpc_v2_wake_payload($payload);
                        $tick = wp_next_scheduled('wpc_v2_pull_cron', $payload_args);
                        if ($tick !== false) { wp_unschedule_event($tick, 'wpc_v2_pull_cron', $payload_args); }
                    }, PHP_INT_MAX - 3);
                }
            }
        } else {
            wpc_v2_wake_payload($body_parsed, $unland_report);
        }

        $wake_items = [];
        $norm_item = function ($src) {
            $item = [
                'imageID'   => isset($src['imageID'])   ? (string) $src['imageID']   : '',
                'sizeLabel' => isset($src['sizeLabel']) ? (string) $src['sizeLabel'] : '',
                'format'    => isset($src['format'])    ? (string) $src['format']    : '',
                'trace_id'  => isset($src['trace_id'])  ? (string) $src['trace_id']  : '',
            ];
            if (array_key_exists('policy_rev', $src)) {
                $item['policy_rev'] = $src['policy_rev'];
            }
            return $item;
        };
        if (is_array($body_parsed) && !empty($body_parsed['items']) && is_array($body_parsed['items'])) {
            foreach ($body_parsed['items'] as $it) {
                if (is_array($it)) $wake_items[] = $norm_item($it);
            }
        } elseif (is_array($body_parsed) && (isset($body_parsed['imageID']) || isset($body_parsed['sizeLabel']))) {
            $wake_items[] = $norm_item($body_parsed);
        }

        $t2_imageID    = !empty($wake_items) ? $wake_items[0]['imageID']   : '';
        $t2_sizeLabel  = !empty($wake_items) ? $wake_items[0]['sizeLabel'] : '';
        $t2_format     = !empty($wake_items) ? $wake_items[0]['format']    : '';
        $t2_trace_id   = !empty($wake_items) ? $wake_items[0]['trace_id']  : '';
        $t2_wake_ms    = (int) (microtime(true) * 1000);  
        $t2_orch_trace = $request->get_header('X-Orch-Trace');

        $crit_items = [];
        $allow_bypass = null;
        $clear_backoff = false;
        foreach ($wake_items as $index => $item) {
            if ($item['imageID'] === 'crit:land') {
                $crit_items[] = $item['trace_id'];
                unset($wake_items[$index]);
            } elseif ($item['imageID'] === 'lazycdn:policy') {
                if ($allow_bypass === null) {
                    $allow_bypass = wpc_policy_claim('wpc_wake_policy_bypass_at', time(), 60);
                }
                $clear_backoff = wpc_v2_wake_policy_backoff($item, $allow_bypass) || $clear_backoff;
            }
        }
        $wake_items = array_values($wake_items);
        $crit_only = $crit_items !== [] && $wake_items === [];
        if (!$crit_only && function_exists('wpc_policy_note_wake')) {
            wpc_policy_note_wake();
        }

        $owed_items = $crit_only ? null : get_option('wpc_wake_pending_items', null);
        if (is_array($owed_items) && $owed_items) {
            $merged_items = [];
            foreach (array_merge($owed_items, $wake_items) as $owed_item) {
                if (is_array($owed_item) && ($owed_item['imageID'] ?? '') !== 'crit:land') {
                    $merged_items[(isset($owed_item['imageID']) ? $owed_item['imageID'] : '') . '|' . (isset($owed_item['sizeLabel']) ? $owed_item['sizeLabel'] : '') . '|' . (isset($owed_item['format']) ? $owed_item['format'] : '')] = $owed_item;
                }
            }
            $wake_items = array_values($merged_items);
        }
        $image_wake = !$crit_only;
        $wake_backoff = $allow_bypass ? $clear_backoff : null;
        if ($clear_backoff) {
            delete_option('wpc_policy23_pull_retry_at');
        }

        $ack_first = wpc_policy_cohort('off_wake_ack_first') !== 1 && (bool) apply_filters('wpc_wake_ack_first', true);
        $can_release = function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
        if (!$can_release && $crit_items !== []) {
            wpc_v2_wake_crit_schedule($crit_items);
        }
        $inline_policy = !$can_release && in_array('lazycdn:policy', array_column($wake_items, 'imageID'), true);
        if ($inline_policy && function_exists('wpc_policy_pull_run')) {
            $GLOBALS['wpc_signed_wake_request'] = true;
            try {
                wpc_policy_pull_run('wake', wpc_policy_clock() + 8.0, $wake_backoff);
            } finally {
                unset($GLOBALS['wpc_signed_wake_request']);
            }
        }
        $dispatched = false;
        $fire_reason = 'deferred';
        if ($image_wake && $ack_first) {
            if (!$can_release && !$recovery) {
                list($dispatched, $fire_reason) = wpc_v2_wake_dispatch($wake_items);
                if ($dispatched) {
                    $wake_tick = wp_next_scheduled('wpc_v2_pull_cron', ['wake']);
                    if ($wake_tick !== false) { wp_unschedule_event($wake_tick, 'wpc_v2_pull_cron', ['wake']); }
                }
            }
            if (!$dispatched) {
                update_option('wpc_wake_pending_items', array_slice($wake_items, 0, 50), false);
                if (!wp_next_scheduled('wpc_v2_pull_cron', ['wake'])) {
                    wp_schedule_single_event(time() + 5, 'wpc_v2_pull_cron', ['wake']);
                }
            }
        } elseif ($image_wake) {
            list($dispatched, $fire_reason) = wpc_v2_wake_dispatch($wake_items);
        }
        if (!$crit_only && (!$can_release || !$ack_first) && wpc_policy_owed() > 0) {
            wpc_policy_schedule_resync(5, $clear_backoff);
        }
        if ($can_release) {
            add_action('shutdown', function () use ($wake_items, $crit_items, $ack_first, $image_wake, $clear_backoff) {
                $released = wpc_finish_request(true);
                if (!$released && $image_wake && wpc_policy_owed() > 0) {
                    wpc_policy_schedule_resync(5, $clear_backoff);
                }
                if ($released && $ack_first && $image_wake) {
                    list($sent) = wpc_v2_wake_dispatch($wake_items);
                    $wake_tick = wp_next_scheduled('wpc_v2_pull_cron', ['wake']);
                    if ($sent) {
                        if ($wake_tick !== false) { wp_unschedule_event($wake_tick, 'wpc_v2_pull_cron', ['wake']); }
                    } else {
                        update_option('wpc_wake_pending_items', array_slice($wake_items, 0, 50), false);
                        if ($wake_tick === false) { wp_schedule_single_event(time() + 5, 'wpc_v2_pull_cron', ['wake']); }
                    }
                }
                if ($crit_items !== []) {
                    if ($released) {
                        wpc_v2_wake_crit_land($crit_items, true);
                    } else {
                        wpc_v2_wake_crit_schedule($crit_items);
                    }
                }
            }, PHP_INT_MAX - 2);
        }
        wpc_v2_wake_note('ok', ['dispatched' => $dispatched, 'reason' => $fire_reason, 'items' => count($wake_items)]);

        $can_work = !$ack_first || $can_release;
        unset($GLOBALS['wpc_wake_policy_drained']);
        if (!$crit_only && $can_work && !$inline_policy && function_exists('wpc_policy_drain_owed')) {
            if ($wake_backoff === null) {
                add_action('shutdown', 'wpc_v2_wake_policy_drain', PHP_INT_MAX);
            } else {
                add_action('shutdown', function () use ($wake_backoff) {
                    wpc_v2_wake_policy_drain($wake_backoff);
                }, PHP_INT_MAX);
            }
        }
        if (!$crit_only && $can_release) {
            add_action('shutdown', function () {
                if (empty($GLOBALS['wpc_response_released']) || empty($GLOBALS['wpc_wake_policy_drained'])) { return; }
                if (class_exists('wps_ic_hero_land')) {
                    wps_ic_hero_land::runDue(['released' => true, 'ahead' => 60]);
                }
            }, PHP_INT_MAX);
        }

        if ($image_wake && $can_work && function_exists('wpc_v2_pull_drain_loop_handler')) {
            $wpc_wake_items_for_inline = $wake_items;
            add_action('shutdown', function () use ($wpc_wake_items_for_inline, $ack_first, $can_release) {
                if (($ack_first || $can_release) && empty($GLOBALS['wpc_response_released'])) { return; }

                if (get_transient('wpc_v2_inline_drain_pending')) {
                    wpc_v2_pull_state_note('inline', ['reason' => 'already_pending']);
                    return;
                }
                set_transient('wpc_v2_inline_drain_pending', 1, 8);
                @wpc_host_call('ignore_user_abort', true);
                @wpc_host_call('set_time_limit', 150);
                wpc_diag_sleep(3, 'v2-wake');
                if (get_transient('wpc_v2_drain_worker_started')) {
                    wpc_v2_pull_state_note('inline', ['reason' => 'worker_started']);
                    return;
                }
                wpc_trace_log('[WPC Wake] loopback_worker_never_started — running drain inline');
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

        wpc_trace_log(sprintf(
            '[WPC Wake] ok dispatched=%d wall_ms=%d',
            $dispatched ? 1 : 0, $wall_ms
        ));

        wpc_trace_log(sprintf(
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
        if ($unland_report !== []) {
            $answer['unland'] = $unland_report;
        }
        if (class_exists('wps_ic_hero_land')) {
            $heroLand = wps_ic_hero_land::wakeLast();
            if ($heroLand !== null) { $answer['hero_land'] = $heroLand; }
            $unsent = $heroLand !== null ? wps_ic_hero_land::warmUnsent() : [];
            if ($unsent !== []) { $answer['warm_unsent'] = $unsent; }
        }
        if (function_exists('wpc_saved_page_refusal_fields')) {
            $refusal = wpc_saved_page_refusal_fields();
            $note = $refusal !== [] ? wpc_saved_page_refusal_read() : [];
            if (!empty($note['key'])) { $answer['pages'][(string) $note['key']] = $refusal; }
        }
        $wake_reason = wpc_v2_wake_reason_of($dispatched, $fire_reason);
        $answer['wake_reason'] = $wake_reason;
        if (is_array($body_parsed) && isset($body_parsed['max_answer'])) {
            $answer = wpc_v2_wake_fit($answer, max(256, min(65536, (int) $body_parsed['max_answer'])));
        }
        return wpc_v2_wake_seal(new WP_REST_Response($answer, $ack_first ? 202 : 200), $wake_reason);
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
            'permission_callback' => '__return_true',  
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
        @wpc_host_call('ignore_user_abort', true);
        @wpc_host_call('set_time_limit', 120);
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

if (!function_exists('wpc_front_door_reasons')) {
    function wpc_front_door_reasons()
    {
        return ['ok', 'no_apikey', 'timeout', 'unreachable', 'redirected', 'rest_blocked', 'route_missing', 'edge_refused', 'not_wpc_answer', 'auth_refused', 'wpc_error', 'receiver_missing'];
    }
}

if (!function_exists('wpc_front_door_classify')) {
    function wpc_front_door_classify($res)
    {
        if (is_wp_error($res)) {
            return preg_match('/timed out|timeout|cURL error 28/i', (string) $res->get_error_message()) ? 'timeout' : 'unreachable';
        }
        $code = (int) wp_remote_retrieve_response_code($res);
        $body = (string) wp_remote_retrieve_body($res);
        $json = json_decode($body, true);
        if ($code >= 300 && $code < 400) {
            return 'redirected';
        }
        if ((string) wp_remote_retrieve_header($res, 'x-wpc-wake') === '1') {
            if ($code >= 200 && $code < 300 && is_array($json) && !empty($json['noop'])) {
                return 'ok';
            }
            return $code === 401 ? 'auth_refused' : 'wpc_error';
        }
        if ($code >= 200 && $code < 300 && is_array($json) && !empty($json['noop'])) {
            return 'ok';
        }
        $restCode = is_array($json) && isset($json['code']) ? (string) $json['code'] : '';
        if ($restCode === 'rest_no_route') {
            return 'route_missing';
        }
        if (strpos($restCode, 'rest_') === 0) {
            return 'rest_blocked';
        }
        if ($code >= 200 && $code < 300) {
            return 'not_wpc_answer';
        }
        return $code === 401 || $code === 403 || $code === 429 || $code >= 500 ? 'edge_refused' : 'not_wpc_answer';
    }
}

if (!function_exists('wpc_front_door_echo')) {
    function wpc_front_door_echo()
    {
        $on = wpc_front_door_selftest_on();
        $s = $on ? wpc_front_door_state() : null;
        $refused = $on ? get_option('wpc_wake_refused', null) : null;
        $refused = is_array($refused) && (int) ($refused['at'] ?? 0) > 0 && in_array((string) ($refused['reason'] ?? ''), ['auth_refused', 'rate_limited'], true) ? $refused : null;
        return [
            'front_door_ok'     => $s === null ? null : !empty($s['ok']),
            'front_door_code'   => $s === null || (int) ($s['code'] ?? 0) <= 0 ? null : (int) $s['code'],
            'front_door_at'     => $s === null ? null : gmdate('Y-m-d\TH:i:s\Z', (int) $s['at']),
            'front_door_reason' => $s === null || !in_array((string) ($s['reason'] ?? ''), wpc_front_door_reasons(), true) ? null : (string) $s['reason'],
            'wake_refused'      => $refused === null ? null : (string) $refused['reason'],
            'wake_refused_at'   => $refused === null ? null : gmdate('Y-m-d\TH:i:s\Z', (int) $refused['at']),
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
            return wpc_v2_wake_seal(new WP_REST_Response(['error' => 'selftest_sig', 'reason' => (string) ($v['reason'] ?? '')], 401), 'auth_refused');
        }
        return wpc_v2_wake_seal(new WP_REST_Response(['ok' => true, 'noop' => true], 202), 'noop');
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
            update_option('wpc_front_door', ['ok' => false, 'code' => 0, 'at' => time(), 'err' => '', 'reason' => 'no_apikey'], false);
            return false;
        }
        $url   = (string) apply_filters('wpc_front_door_selftest_url', rest_url('wpc/v2/wake'));
        $token = wp_generate_password(24, false, false);
        set_transient('wpc_front_door_token', $token, 60);
        $body = wp_json_encode(['noop' => 1]);
        $ts   = time();
        $sig  = hash_hmac('sha256', $ts . '.' . hash('sha256', (string) $body), $apikey);
        $res  = wpc_tls_request('wp_remote_post', $url, [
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
        $reason = wpc_front_door_classify($res);
        if (is_wp_error($res)) {
            $err = substr(preg_replace('/[^A-Za-z0-9 _.:\-]/', '', (string) $res->get_error_message()), 0, 60);
        } else {
            $code = (int) wp_remote_retrieve_response_code($res);
            $ok   = $reason === 'ok';
            $err  = $ok ? '' : ($code >= 200 && $code < 300 ? 'not-wpc-answer' : 'http-' . $code);
        }
        update_option('wpc_front_door', ['ok' => $ok, 'code' => $code, 'at' => time(), 'err' => $err, 'reason' => $reason], false);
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
        if ($s !== null && time() - (int) $s['at'] < (!empty($s['ok']) ? DAY_IN_SECONDS : HOUR_IN_SECONDS)) {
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

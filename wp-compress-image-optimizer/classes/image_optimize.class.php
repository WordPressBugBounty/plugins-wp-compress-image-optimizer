<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/image_optimize.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (is_file(__DIR__ . '/../addons/cache/wpc-shim.php')) {
    include __DIR__ . '/../addons/cache/wpc-shim.php';
}







































class wps_ic_image_optimize
{
    const LOCK_STALE_SECONDS = 300;

    
    const DEDUPLICATED = 'deduplicated';

    



    const SERVICE_HOLD_OPTION = 'wpc_v2_service_hold';

    
    const INVALID_KEY_HOLD_SECONDS = 3600;
    const BUSY_EXHAUSTED = 'busy_retries_exhausted';

    











    const GATES = [
        'upload'        => ['not-attachment', 'source-missing', 'excluded', 'restored', 'service-hold', 'attempts', 'in-flight', 'parked', 'journal', 'job-pending', 'restoring'],
        'bulk'          => ['not-attachment', 'source-missing', 'service-hold', 'attempts', 'in-flight', 'parked', 'job-pending', 'restoring'],
        'lazy'          => ['not-attachment', 'source-missing', 'excluded', 'restored', 'service-hold', 'attempts', 'in-flight', 'parked', 'journal', 'job-pending', 'restoring'],
        
        
        
        
        
        'ladder'        => ['not-attachment', 'source-missing', 'ladder-retired'],
        'sized-trigger' => ['not-attachment', 'source-missing', 'excluded', 'restored', 'parked', 'journal', 'restoring'],
        'ml-button'     => ['not-attachment', 'source-missing', 'in-flight'],
        'hero'          => ['not-attachment', 'source-missing', 'excluded', 'restored', 'service-hold', 'attempts', 'in-flight', 'parked', 'journal', 'job-pending', 'restoring'],
        'edit'          => ['not-attachment', 'source-missing', 'in-flight'],
        'cli'           => ['not-attachment', 'source-missing', 'in-flight'],
    ];

    
    const INTENT_REASONS = ['bulk', 'ml-button', 'edit', 'cli'];

    
    const INTENT_META = 'wpc_reopt_intent';

    





    public static function dispatch($id, $reason, array $opts = [])
    {
        $id = (int) $id;
        $reason = (string) $reason;
        $gate = self::refusal($id, $reason);
        if ($gate !== null) {
            return self::refuse($id, $reason, $gate);
        }
        if (!self::take_lock($id)) {
            return self::refuse($id, $reason, 'in-flight');
        }
        try {
            $prep = self::prepare($id, $reason, $opts);
            if (empty($prep['ok'])) {
                return $prep;
            }
            $t0 = $prep['t0'];
            $result = $prep['client']->optimize($id, $prep['variants'], $prep['options']);
            $result = self::resend_scaled($id, $reason, $prep, $result);
            $wall_ms = (int) round((microtime(true) - $t0) * 1000);
            $result = self::after_answer($id, $reason, $result);
            if (empty($result['ok'])) {
                self::failed($id, $reason, $result);
                return [
                    'ok'        => false,
                    'error'     => $result['error'] ?? 'optimize_failed',
                    'detail'    => $result['detail'] ?? '',
                    'http_code' => $result['http_code'] ?? 0,
                    'wall_ms'   => $wall_ms,
                ];
            }
            if (self::answered($id, $reason, $result) === self::DEDUPLICATED) {
                
                
                if (function_exists('wpc_v2_pull_enabled') && wpc_v2_pull_enabled() && function_exists('wpc_v2_pull_drain_fire')) {
                    wpc_v2_pull_drain_fire();
                }
                return [
                    'ok'               => true,
                    'outcome'          => self::DEDUPLICATED,
                    'jobId'            => $result['jobId'] ?? '',
                    'wall_ms'          => $wall_ms,
                    'variants_written' => [],
                ];
            }
            return [
                'ok'               => true,
                'jobId'            => $result['jobId'] ?? '',
                'wall_ms'          => $wall_ms,
                'variants_written' => $result['write']['variants_written'] ?? [],
            ];
        } finally {
            delete_option(self::lock_key($id));
        }
    }

    





    public static function dispatch_batch(array $opts_by_id, $reason)
    {
        $reason = (string) $reason;
        $out = ['sent' => [], 'refused' => [], 'failed' => [], 'deduplicated' => []];
        $preps = [];
        try {
            foreach ($opts_by_id as $id => $opts) {
                $id = (int) $id;
                $gate = self::refusal($id, $reason);
                if ($gate === null && !self::take_lock($id)) {
                    $gate = 'in-flight';
                }
                if ($gate !== null) {
                    self::refuse($id, $reason, $gate);
                    $out['refused'][$id] = $gate;
                    continue;
                }
                $prep = self::prepare($id, $reason, is_array($opts) ? $opts : []);
                if (empty($prep['ok'])) {
                    delete_option(self::lock_key($id));
                    $out['failed'][$id] = (string) ($prep['error'] ?? 'prepare_failed');
                    continue;
                }
                $preps[$id] = $prep;
            }
            if (!empty($preps)) {
                foreach (self::send_batch($preps, $reason) as $id => $error) {
                    if ($error === '' || $error === self::DEDUPLICATED) {
                        $out['sent'][] = (int) $id;
                        if ($error === self::DEDUPLICATED) {
                            $out['deduplicated'][] = (int) $id;
                        }
                    } else {
                        $out['failed'][(int) $id] = $error;
                    }
                }
            }
        } finally {
            foreach (array_keys($preps) as $id) {
                delete_option(self::lock_key((int) $id));
            }
        }
        return $out;
    }

    




    public static function dispatch_sized(array $items)
    {
        $apikey = function_exists('wpc_v2_get_apikey') ? (string) wpc_v2_get_apikey() : '';
        $orch   = function_exists('wpc_v2_orchestrator_url') ? (string) wpc_v2_orchestrator_url() : '';
        if ($apikey === '' || $orch === '') {
            if (function_exists('wpc_local_trigger_refused')) {
                wpc_local_trigger_refused($apikey === '' ? 'no_apikey' : 'no_orchestrator_url');
            }
            return new WP_Error('wpc_no_service', 'no apikey or orchestrator url');
        }
        $body = ['apikey' => $apikey, 'items' => array_values($items)];
        if (function_exists('wpc_cdn_drives_images')) {
            $body['cdn'] = wpc_cdn_drives_images() ? 'on' : 'off';
        }
        $body_raw = wp_json_encode($body);
        if ($body_raw === false) {
            if (function_exists('wpc_local_trigger_refused')) {
                wpc_local_trigger_refused('items_do_not_encode');
            }
            return new WP_Error('wpc_encode', 'items do not encode');
        }
        $ts  = time();
        $sig = hash_hmac('sha256', $ts . '.' . hash('sha256', $body_raw), $apikey);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('image-dispatch', '', '', ['src' => 'sized-trigger', 'n' => count($items)]);
        }
        $answer = wpc_tls_request('wp_remote_post', rtrim($orch, '/') . '/v2/sized-trigger', [
            'timeout'   => 8,
            'blocking'  => true,
            'sslverify' => true,
            'headers'   => [
                'Content-Type' => 'application/json',
                'X-WPC-Sig'    => 't=' . $ts . ',v1=' . $sig,
                'User-Agent'   => 'WPCompress/' . (defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '?'),
            ],
            'body' => $body_raw,
        ]);
        if (function_exists('wpc_local_trigger_answered')) {
            wpc_local_trigger_answered(is_wp_error($answer) ? 0 : (int) wp_remote_retrieve_response_code($answer));
        }
        return $answer;
    }

    




    public static function refusal($id, $reason)
    {
        $id = (int) $id;
        if ($id <= 0) {
            return 'invalid-id';
        }
        if (!isset(self::GATES[$reason])) {
            return 'unknown-reason';
        }
        foreach (self::GATES[$reason] as $gate) {
            if (self::gate_refuses($id, $gate, $reason)) {
                return $gate === 'attempts' ? self::$attempt_verdict : $gate;
            }
        }
        return null;
    }

    





    public static function admit($id, $reason)
    {
        $gate = self::refusal($id, $reason);
        if ($gate !== null) {
            self::refuse($id, (string) $reason, $gate);
        }
        return $gate;
    }

    public static function compress_pending($id)
    {
        $id = (int) $id;
        return self::gate_refuses($id, 'in-flight') || self::gate_refuses($id, 'job-pending')
            || (string) get_post_meta($id, 'ic_status', true) === 'in_queue';
    }

    
    private static $attempt_verdict = 'attempts';

    private static function gate_refuses($id, $gate, $reason = '')
    {
        switch ($gate) {
            case 'ladder-retired':
                return true;
            case 'service-hold':
                return self::service_hold() !== null;
            case 'not-attachment':
                return get_post_type($id) !== 'attachment';
            case 'source-missing':
                $state = wps_ic_image_library::source_state($id);
                wps_ic_image_library::seen_source($id, $state);
                return $state === 'missing';
            case 'attempts':
                $verdict = function_exists('wpc_v2_admit_optimize_attempt') ? wpc_v2_admit_optimize_attempt($id) : true;
                self::$attempt_verdict = is_string($verdict) ? $verdict : 'attempts';
                return $verdict !== true;
            case 'excluded':
                return (string) get_post_meta($id, 'wps_ic_exclude_live', true) !== '';
            case 'restored':
                if ($reason === 'upload') {
                    return (string) get_post_meta($id, 'ic_status', true) === 'restored';
                }
                return self::restore_held($id);
            case 'in-flight':
                $held = (int) get_option(self::lock_key($id), 0);
                return $held > 0 && (time() - $held) <= self::LOCK_STALE_SECONDS;
            case 'parked':
                return function_exists('wpc_v2_parked_list') && in_array($id, array_map('intval', (array) wpc_v2_parked_list()), true);
            case 'journal':
                return function_exists('wpc_v2_journal_has_image') && wpc_v2_journal_has_image($id);
            case 'job-pending':
                
                
                
                
                wp_cache_delete($id, 'post_meta');
                $pending = get_transient('wpc_v2_pending_' . $id);
                if (is_array($pending) && !empty($pending['pending'])) {
                    return true;
                }
                $state = get_post_meta($id, 'ic_compressing', true);
                $status = is_array($state) && !empty($state['status']) ? (string) $state['status'] : '';
                $since = is_array($state) ? (int) ($state['time'] ?? 0) : 0;
                return ($status === 'optimizing' || $status === 'queueing')
                    && $since > 0 && (time() - $since) < (int) apply_filters('wpc_bulk_inflight_grace', 900);
            case 'restoring':
                return (bool) get_transient('wpc_restoring_' . $id);
        }
        return false;
    }

    




    public static function service_hold()
    {
        $hold = get_option(self::SERVICE_HOLD_OPTION, null);
        if (!is_array($hold) || (int) ($hold['until'] ?? 0) <= time()) {
            return null;
        }
        return $hold;
    }

    




    private static function after_answer($id, $reason, array $result)
    {
        $code = (int) ($result['http_code'] ?? (empty($result['ok']) ? 0 : 200));
        if (empty($result['ok']) && ($code < 200 || $code > 299)) {
            return self::hold_on_refusal($id, $reason, $result);
        }
        delete_post_meta($id, 'ic_v2_refunds');
        $hold = get_option(self::SERVICE_HOLD_OPTION, null);
        if (is_array($hold)) {
            delete_option(self::SERVICE_HOLD_OPTION);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('image-service-hold-cleared', (string) $id, '', ['reason' => (string) ($hold['reason'] ?? ''), 'id' => (int) $id, 'src' => (string) $reason]);
            }
        }
        return $result;
    }

    














    private static function hold_on_refusal($id, $reason, array $result)
    {
        $error = (string) ($result['error'] ?? '');
        if ($error === 'pool_full') {
            $retry_after = (int) ($result['retry_after'] ?? 0);
            $seconds = $retry_after > 0 ? max(10, min(3600, $retry_after)) : 30;
        } elseif ($error === 'invalid_apikey') {
            $retry_after = 0;
            $seconds = self::INVALID_KEY_HOLD_SECONDS;
        } else {
            return $result;
        }
        if (in_array('attempts', self::GATES[$reason] ?? [], true)) {
            if ($error === 'pool_full' && function_exists('wpc_v2_take_busy_refund') && !wpc_v2_take_busy_refund($id)) {
                $result['error'] = self::BUSY_EXHAUSTED;
            } else {
                self::refund_attempt($id);
            }
        }
        self::release_in_flight($id);
        $prev = get_option(self::SERVICE_HOLD_OPTION, null);
        $until = time() + $seconds;
        $running = is_array($prev) && (int) ($prev['until'] ?? 0) > time() && ($prev['reason'] ?? '') === $error;
        if ($running && (int) $prev['until'] >= $until) {
            return $result;
        }
        update_option(self::SERVICE_HOLD_OPTION, [
            'reason'      => $error,
            'until'       => $until,
            'since'       => $running ? (int) ($prev['since'] ?? time()) : time(),
            'http'        => (int) ($result['http_code'] ?? 0),
            'retry_after' => $retry_after,
        ], false);
        if (!$running && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('image-service-hold', (string) $id, '', [
                'reason' => $error, 'until' => $until, 'retry_after' => $retry_after,
                'http' => (int) ($result['http_code'] ?? 0), 'id' => (int) $id, 'src' => (string) $reason,
            ]);
        }
        return $result;
    }

    private static function release_in_flight($id)
    {
        $state = get_post_meta($id, 'ic_compressing', true);
        if (is_array($state) && ($state['status'] ?? '') === 'optimizing' && function_exists('wpc_v2_ic_compressing_set_status')) {
            wpc_v2_ic_compressing_set_status($id, 'failed');
            wp_cache_delete($id, 'post_meta');
        }
    }

    
    private static function refund_attempt($id)
    {
        $a = get_post_meta($id, 'ic_v2_attempts', true);
        $n = is_array($a) ? (int) ($a['n'] ?? 0) : 0;
        if ($n <= 1) {
            delete_post_meta($id, 'ic_v2_attempts');
            return;
        }
        $a['n'] = $n - 1;
        update_post_meta($id, 'ic_v2_attempts', $a);
    }

    










    private static function resend_scaled($id, $reason, array $prep, array $result)
    {
        if (!empty($result['ok']) || (int) ($result['http_code'] ?? 0) !== 413 || empty($result['use_scaled'])
            || !empty($prep['options']['use_scaled_source'])) {
            return $result;
        }
        $scaled = (string) get_attached_file($id);
        $original = function_exists('wp_get_original_image_path') ? (string) wp_get_original_image_path($id) : '';
        if ($scaled === '' || $scaled === $original || !is_file($scaled)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('image-dispatch-refused', (string) $id, '', ['id' => (int) $id, 'reason' => 'no-scaled-copy', 'src' => (string) $reason, 'http' => 413]);
            }
            return $result;
        }
        $options = $prep['options'];
        $options['use_scaled_source'] = true;
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('image-dispatch', (string) $id, '', ['id' => (int) $id, 'src' => (string) $reason, 'source' => 'scaled', 'after' => (string) ($result['service_error'] ?? 'source_too_large')]);
        }
        return $prep['client']->optimize($id, $prep['variants'], $options);
    }

    private static function lock_key($id)
    {
        return 'wpc_v2_inflight_' . (int) $id;
    }

    
    private static function take_lock($id)
    {
        $key = self::lock_key($id);
        if (add_option($key, time(), '', 'no')) {
            return true;
        }
        $held = (int) get_option($key, 0);
        if ($held > 0 && (time() - $held) <= self::LOCK_STALE_SECONDS) {
            return false;
        }
        delete_option($key);
        return (bool) add_option($key, time(), '', 'no');
    }

    







    private static function failed($id, $reason, array $result)
    {
        self::clear_intent($id, $reason);
        if (!function_exists('wpc_cache_first_log')) {
            return;
        }
        $body = $result['body'] ?? null;
        if (!is_string($body) || $body === '') {
            $body = isset($result['parsed']) && is_array($result['parsed']) ? (string) wp_json_encode($result['parsed']) : (string) ($result['detail'] ?? '');
        }
        wpc_cache_first_log('image-dispatch-failed', (string) $id, '', [
            'id'           => (int) $id,
            'src'          => (string) $reason,
            'error'        => (string) ($result['error'] ?? 'unknown'),
            'http_code'    => (int) ($result['http_code'] ?? 0),
            'body_snippet' => self::snippet($body),
        ]);
    }

    
    private static function clear_intent($id, $reason)
    {
        if (in_array((string) $reason, self::INTENT_REASONS, true) || self::releases((int) $id, (string) $reason)) {
            delete_post_meta((int) $id, self::INTENT_META);
        }
    }

    
    private static function restore_held($id)
    {
        if (class_exists('wps_ic_image_variants')) {
            return wps_ic_image_variants::restore_held($id);
        }
        return (string) get_post_meta($id, 'ic_status', true) === 'restored';
    }

    
    private static function releases($id, $reason)
    {
        return in_array($reason, ['lazy', 'sized-trigger', 'hero'], true)
            && (string) get_post_meta($id, 'ic_status', true) === 'restored'
            && !self::restore_held($id);
    }

    




    public static function release_restored($id, $reason)
    {
        $id = (int) $id;
        if (self::releases($id, (string) $reason)) {
            update_post_meta($id, self::INTENT_META, time());
        }
    }

    
    private static function snippet($text)
    {
        $text = (string) $text;
        $key = function_exists('wpc_v2_get_apikey') ? (string) wpc_v2_get_apikey() : '';
        if ($key !== '') {
            $text = str_replace($key, '[key]', $text);
        }
        $text = (string) preg_replace('/("?(?:api_?key|apikey|token|secret|sig|signature|password)"?\s*[:=]\s*"?)[^"&,;\s}]+/i', '$1[redacted]', $text);
        $text = (string) preg_replace('/\b[0-9a-f]{32,}\b/i', '[key]', $text);
        $text = trim((string) preg_replace('/\s+/', ' ', $text));
        return function_exists('mb_substr') ? mb_substr($text, 0, 160) : substr($text, 0, 160);
    }

    private static function refuse($id, $reason, $gate)
    {
        if ($gate === 'not-attachment' && function_exists('wpc_v2_reset_attempts')) {
            wpc_v2_reset_attempts($id);   
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('image-dispatch-refused', (string) $id, '', ['id' => (int) $id, 'reason' => (string) $gate, 'src' => (string) $reason]);
        }
        if (function_exists('wpc_local_trigger_refused')) {
            wpc_local_trigger_refused('gate_' . $gate);
        }
        return [
            'ok'      => false,
            'refused' => true,
            'reason'  => (string) $gate,
            'error'   => $gate === 'in-flight' ? 'already_in_flight' : (string) $gate,
            'imageID' => (int) $id,
        ];
    }

    



    private static function prepare($id, $reason, array $opts)
    {
        if (!class_exists('wps_ic_ajax') || !method_exists('wps_ic_ajax', 'prepare_v2_optimize')) {
            if (function_exists('wpc_local_trigger_refused')) {
                wpc_local_trigger_refused('handler_unavailable');
            }
            return ['ok' => false, 'error' => 'handler-unavailable'];
        }
        if (function_exists('wpc_encode_on_view_formats_off') && wpc_encode_on_view_formats_off($reason)
            && function_exists('wpc_should_rewrite_jpeg_inplace') && !wpc_should_rewrite_jpeg_inplace()) {
            if (function_exists('wpc_local_trigger_refused')) {
                wpc_local_trigger_refused('encode_on_view_formats_off');
            }
            return ['ok' => false, 'error' => 'encode_on_view'];
        }
        if (in_array('attempts', self::GATES[$reason], true) && function_exists('wpc_v2_bump_attempts')) {
            $why = isset($opts['resubmit_reason']) && $opts['resubmit_reason'] !== '' ? (string) $opts['resubmit_reason'] : 'new';
            $n = (int) wpc_v2_bump_attempts($id, $why);
            $opts['attempt'] = $n;
            if (!isset($opts['resubmit_reason']) || $opts['resubmit_reason'] === '') {
                $opts['resubmit_reason'] = $n > 1 ? 'retry_' . $n : 'new';
            }
        }
        $opts['dispatch_reason'] = $reason;
        $prep = wps_ic_ajax::prepare_v2_optimize($id, $opts);
        if (empty($prep['ok'])) {
            if (function_exists('wpc_local_trigger_refused')) {
                wpc_local_trigger_refused('prepare_' . (string) ($prep['error'] ?? 'failed'));
            }
            return $prep;
        }
        if (in_array($reason, self::INTENT_REASONS, true)) {
            update_post_meta($id, self::INTENT_META, time());
        } else {
            self::release_restored($id, $reason);
        }
        $variants_count = is_array($prep['variants']) ? count($prep['variants']) : 0;
        $formats = isset($prep['options']['formats']) && is_array($prep['options']['formats'])
            ? $prep['options']['formats']
            : ['jpeg', 'webp', 'avif'];
        if ($variants_count > 0 && function_exists('wpc_v2_ic_compressing_set_expected')) {
            wpc_v2_ic_compressing_set_expected($id, $variants_count * max(1, count($formats)));
        }
        if (function_exists('wpc_cache_first_log')) {
            $receipt = ['id' => (int) $id, 'src' => (string) $reason, 'level' => (string) ($prep['options']['level'] ?? '')];
            
            
            if (!in_array('journal', self::GATES[$reason], true) && function_exists('wpc_v2_journal_image_files')) {
                $pending = count(wpc_v2_journal_image_files($id));
                if ($pending > 0) {
                    $receipt['journal_pending'] = $pending;
                }
            }
            wpc_cache_first_log('image-dispatch', (string) $id, '', $receipt);
        }
        return $prep;
    }

    





    private static function answered($id, $reason, array $result)
    {
        if (($result['outcome'] ?? '') !== self::DEDUPLICATED) {
            return '';
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('image-dispatch', (string) $id, '', [
                'id'      => (int) $id,
                'src'     => (string) $reason,
                'outcome' => self::DEDUPLICATED,
                'dedupe'  => (string) ($result['dedupe'] ?? ''),
                'job'     => (string) ($result['jobId'] ?? ''),
                'pairs'   => (int) ($result['pairs'] ?? 0),
            ]);
        }
        return self::DEDUPLICATED;
    }

    




    private static function send_batch(array $preps, $reason)
    {
        $answers = [];
        if (!function_exists('curl_multi_init') || !function_exists('curl_multi_exec') || count($preps) < 2) {
            foreach ($preps as $id => $p) {
                $result = $p['client']->optimize($id, $p['variants'], $p['options']);
                $result = self::resend_scaled($id, $reason, $p, $result);
                $result = self::after_answer($id, $reason, $result);
                $answers[$id] = empty($result['ok']) ? (string) ($result['error'] ?? 'unknown') : self::answered($id, $reason, $result);
                if (empty($result['ok'])) {
                    self::failed($id, $reason, $result);
                    error_log('[WPC Bulk] FAILED image=' . $id . ' — ' . $answers[$id]);
                }
            }
            return $answers;
        }
        $mh = curl_multi_init();
        $handles = [];
        $retry_after_headers = [];
        foreach ($preps as $id => $p) {
            $env = $p['client']->build_envelope($id, $p['variants'], $p['options']);
            if (empty($env['ok'])) {
                error_log('[WPC Bulk] envelope_build_failed image=' . $id . ' — ' . ($env['error'] ?? 'unknown'));
                $answers[$id] = 'envelope_build_failed';
                self::clear_intent($id, $reason);
                continue;
            }
            $hdrs = [];
            foreach ($env['headers'] as $k => $v) {
                $hdrs[] = $k . ': ' . $v;
            }
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $env['url'],
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $env['body_json'],
                CURLOPT_HTTPHEADER     => $hdrs,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HEADERFUNCTION => function ($handle, $line) use (&$retry_after_headers, $id) {
                    if (stripos($line, 'HTTP/') === 0) {
                        $retry_after_headers[$id] = '';
                    } elseif (stripos($line, 'Retry-After:') === 0) {
                        $retry_after_headers[$id] = trim(substr($line, 12));
                    }
                    return strlen($line);
                },
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT      => 'WPCompress/7.02 bulk-multi',
            ]);
            curl_multi_add_handle($mh, $ch);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('media-wire-out', (string) $id, '', [
                    'transport' => (string) ($env['headers']['X-WPC-Source-Transport'] ?? '?'),
                    'bytes'     => strlen((string) $env['body_json']),
                    'lane'      => 'bulk',
                ]);
            }
            $handles[$id] = ['ch' => $ch, 'client' => $p['client'], 't0' => $p['t0'],
                'request' => ['formats' => $env['body_assoc']['formats'] ?? [], 'variants' => $env['body_assoc']['variants'] ?? []]];
        }
        $running = null;
        do {
            curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 0.5);
            }
        } while ($running > 0);
        foreach ($handles as $id => $h) {
            $body_raw  = curl_multi_getcontent($h['ch']);
            $http_code = (int) curl_getinfo($h['ch'], CURLINFO_HTTP_CODE);
            $wall_ms   = (int) round((microtime(true) - $h['t0']) * 1000);
            if (function_exists('wpc_local_trigger_answered')) {
                wpc_local_trigger_answered($http_code);
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('media-wire-in', (string) $id, '', [
                    'code' => $http_code, 'len' => strlen((string) $body_raw),
                    'ms' => $wall_ms, 'curl' => (string) curl_error($h['ch']), 'lane' => 'bulk',
                ]);
            }
            $result = $h['client']->process_response($id, $http_code, $body_raw, $retry_after_headers[$id] ?? '', $reason, $h['request']);
            if (empty($result['ok']) && $http_code !== 0) {
                $result = self::resend_scaled($id, $reason, $preps[$id], $result);
            }
            if ($http_code !== 0) {
                $result = self::after_answer($id, $reason, $result);
            }
            if (empty($result['ok'])) {
                if ($http_code === 0) {
                    
                    $result = ['ok' => false, 'error' => 'transport', 'http_code' => 0, 'detail' => (string) curl_error($h['ch'])];
                }
                self::failed($id, $reason, $result);
                $answers[$id] = (string) ($result['error'] ?? 'unknown');
                error_log(sprintf('[WPC Bulk] FAILED image=%d wall=%dms err=%s', $id, $wall_ms, $answers[$id]));
            } else {
                $answers[$id] = self::answered($id, $reason, $result);
            }
            curl_multi_remove_handle($mh, $h['ch']);
            curl_close($h['ch']);
        }
        curl_multi_close($mh);
        return $answers;
    }
}

<?php


if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/v2-service.php';

if (!function_exists('wpc_v2_pull_enabled')) {
    function wpc_v2_pull_enabled()
    {
        if (function_exists('wpc_policy_land') && wpc_policy_land() === 'off') {
            return (bool) apply_filters('wpc_v2_pull_enabled', false);
        }
        $opt = get_site_option('wpc_v2_pull_enabled', null);
        if ($opt === null) {
            return (bool) apply_filters('wpc_v2_pull_enabled', true);
        }
        return (bool) apply_filters('wpc_v2_pull_enabled', !empty($opt));
    }
}


if (!function_exists('wpc_v2_manifest_sign_get')) {
    function wpc_v2_manifest_sign_get($apikey, $since, $limit, $wait_ms)
    {
        $canonical = sprintf(
            'apikey=%s&since=%d&limit=%d&wait_ms=%d',
            (string) $apikey, (int) $since, (int) $limit, (int) $wait_ms
        );
        return wpc_v2_service_sign($apikey, $canonical);
    }
}
if (!function_exists('wpc_v2_manifest_sign_body')) {
    function wpc_v2_manifest_sign_body($apikey, $body_raw)
    {
        return wpc_v2_service_sign($apikey, (string) $body_raw);
    }
}


if (!function_exists('wpc_v2_pull_get_cursor')) {
    function wpc_v2_pull_get_cursor()
    {
        return (int) get_option('wpc_v2_pull_cursor_ms', 0);
    }
}
if (!function_exists('wpc_v2_pull_set_cursor')) {
    function wpc_v2_pull_set_cursor($ms)
    {
        $ms = (int) $ms;
        if ($ms <= 0) {
            return;
        }
        update_option('wpc_v2_pull_cursor_ms', $ms, false);
    }
}


if (!function_exists('wpc_v2_pull_walk_pages')) {
    /** Pages one manifest walk fetches at most. */
    function wpc_v2_pull_walk_pages()
    {
        return 20;
    }
    /** Entries one manifest page carries at most. */
    function wpc_v2_pull_walk_limit()
    {
        return 500;
    }
}

if (!function_exists('wpc_v2_pull_manifest_fetch')) {
    function wpc_v2_pull_manifest_fetch($since_ms = 0, $limit = 100, $wait_ms = 0)
    {
        $orch_url = function_exists('wpc_v2_orchestrator_url') ? wpc_v2_orchestrator_url() : '';
        $apikey   = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        if ($orch_url === '' || $apikey === '') {
            wpc_v2_pull_state_note('get', ['reason' => 'no_orch_or_apikey']);
            return ['ok' => false, 'variants' => [], 'cursor_high_water_ms' => 0, 'pages_fetched' => 0, 'error' => 'no_orch_or_apikey'];
        }

        $since_ms = max(0, (int) $since_ms);
        $limit    = max(1, min(wpc_v2_pull_walk_limit(), (int) $limit));

        // 0 = short-poll. Capped at 25s to stay under the shared-host 30s
        // max_execution_time default.
        $wait_ms  = max(0, min(25000, (int) $wait_ms));

        $orch_host = (string) parse_url((string) $orch_url, PHP_URL_HOST);

        $all_variants  = [];
        $high_water    = $since_ms;
        $pages_fetched = 0;
        $next_since    = $since_ms;
        // Safety cap on the paginated walk (20 pages × 500 = 10K/tick). More
        // than one tick should ever drain; the rest waits for next tick.
        $max_pages     = wpc_v2_pull_walk_pages();

        while ($pages_fetched < $max_pages) {
            // Only the first page long-polls; later pages drain immediately

            $page_wait_ms = ($pages_fetched === 0) ? $wait_ms : 0;


            $url = rtrim($orch_url, '/') . '/optimize-v2/manifest'
                 . '?apikey='  . rawurlencode($apikey)
                 . '&since='   . $next_since
                 . '&limit='   . $limit
                 . '&wait_ms=' . $page_wait_ms;

            // Timeout = wait_ms + 5s transport buffer; floor 8s for short-poll.
            $http_timeout = $page_wait_ms > 0
                ? (int) ceil(($page_wait_ms + 5000) / 1000)
                : 8;

            $sig_headers = wpc_v2_manifest_sign_get($apikey, $next_since, $limit, $page_wait_ms);

            $get_fields = ['page' => $pages_fetched, 'timeout_s' => $http_timeout, 'host' => $orch_host];
            wpc_v2_pull_state_note('getstart', $get_fields);
            $get_t0 = microtime(true);
            $resp = wp_remote_get($url, [
                'timeout' => $http_timeout,
                'headers' => array_merge([
                    'Accept' => 'application/json',
                ], $sig_headers),
            ]);
            $get_fields['ms'] = (int) round((microtime(true) - $get_t0) * 1000);

            if (is_wp_error($resp)) {
                $err_msg   = preg_replace('~apikey=[^&\s]*~i', 'apikey=*', (string) $resp->get_error_message());
                $err_class = preg_match('/cURL error (\d+)/', $err_msg, $err_m) ? 'curl_' . $err_m[1] : (string) $resp->get_error_code();
                error_log(sprintf('[WPC PullManifest] http_error since=%d page=%d ms=%d class=%s err=%s', $next_since, $pages_fetched, $get_fields['ms'], $err_class, $err_msg));
                wpc_v2_pull_state_note('get', ['reason' => 'http_error', 'err' => $err_msg, 'err_class' => $err_class] + $get_fields);
                return ['ok' => false, 'variants' => $all_variants, 'cursor_high_water_ms' => $high_water, 'pages_fetched' => $pages_fetched, 'error' => 'http_error'];
            }
            $code = (int) wp_remote_retrieve_response_code($resp);
            if ($code !== 200) {
                // Honor 429 with backoff — without it the drain self-chain

                // Set a cool-off lock; honor Retry-After if sent (clamped 10-300s).
                if ($code === 429) {
                    $retry_after = 60;
                    $hdr_wait = wpc_v2_retry_after_seconds(wp_remote_retrieve_header($resp, 'retry-after'), 300);
                    if ($hdr_wait > 0) {
                        $retry_after = max(10, $hdr_wait);
                    }
                    // Extending the drain-running transient's TTL pauses all
                    // drain dispatches (wpc_v2_pull_drain_fire checks it).
                    set_transient('wpc_v2_drain_running', time(), $retry_after);
                    error_log(sprintf(
                        '[WPC PullManifest] http_429_backoff retry_after=%ds since=%d',
                        $retry_after, $next_since
                    ));
                    wpc_v2_pull_state_note('get', ['reason' => 'rate_limited', 'code' => 429, 'retry_after' => $retry_after] + $get_fields);
                    return ['ok' => false, 'variants' => $all_variants, 'cursor_high_water_ms' => $high_water, 'pages_fetched' => $pages_fetched, 'error' => 'rate_limited', 'retry_after' => $retry_after];
                }
                error_log(sprintf('[WPC PullManifest] http_status=%d since=%d page=%d', $code, $next_since, $pages_fetched));
                wpc_v2_pull_state_note('get', ['reason' => 'http_status_' . $code, 'code' => $code] + $get_fields);
                return ['ok' => false, 'variants' => $all_variants, 'cursor_high_water_ms' => $high_water, 'pages_fetched' => $pages_fetched, 'error' => 'http_status_' . $code];
            }

            $body = json_decode(wp_remote_retrieve_body($resp), true);
            if (!is_array($body)) {
                wpc_v2_pull_state_note('get', ['reason' => 'invalid_json', 'code' => $code] + $get_fields);
                return ['ok' => false, 'variants' => $all_variants, 'cursor_high_water_ms' => $high_water, 'pages_fetched' => $pages_fetched, 'error' => 'invalid_json'];
            }

            $pages_fetched++;
            $variants = isset($body['variants']) && is_array($body['variants']) ? $body['variants'] : [];

            if (!empty($variants)) {
                foreach ($variants as $v) {
                    $all_variants[] = $v;
                }
            }
            if (isset($body['cursor_high_water_ms']) && (int) $body['cursor_high_water_ms'] > $high_water) {
                $high_water = (int) $body['cursor_high_water_ms'];
            }

            // Page via next_cursor_ms (oldest completed_at_ms in this page,
            // since entries are newest-first); continue only while has_more.
            if (empty($body['has_more']) || empty($body['next_cursor_ms'])) {
                break;
            }
            $next = (int) $body['next_cursor_ms'];

            if ($next <= $next_since) {
                break;
            }
            $next_since = $next;
        }

        wpc_v2_pull_state_note('get', ['reason' => 'ok', 'code' => 200, 'variants' => count($all_variants)] + $get_fields);
        return [
            'ok'                   => true,
            'variants'             => $all_variants,
            'cursor_high_water_ms' => $high_water,
            'pages_fetched'        => $pages_fetched,
        ];
    }
}


if (!function_exists('wpc_v2_pull_ingest_fail_why')) {
    /** The cause the lazy ingest noted for the entry just ingested, for a failed[] element: ['why' => cause name] and, for a non-200 fetch, ['code' => status]; [] when no cause was noted. The note's detail is never sent. */
    function wpc_v2_pull_ingest_fail_why()
    {
        $note = isset($GLOBALS['wpc_v2_lif_mem']) && is_array($GLOBALS['wpc_v2_lif_mem']) ? $GLOBALS['wpc_v2_lif_mem'] : [];
        $why = isset($note['reason']) ? (string) $note['reason'] : '';
        if (preg_match('/^[a-z0-9_]{1,48}$/', $why) !== 1) {
            return [];
        }
        $code = [];
        if ($why === 'bytes_fetch_non_200' && isset($note['detail']) && preg_match('/^code=(\d{3})$/', (string) $note['detail'], $m) === 1) {
            $code = ['code' => (int) $m[1]];
        }
        return ['why' => $why] + $code;
    }
}

if (!function_exists('wpc_v2_pull_manifest_queue_for_drain')) {
    function wpc_v2_pull_manifest_queue_for_drain(array $variants)
    {
        if (!function_exists('wpc_v2_journal_write_batch')) {
            wpc_v2_pull_state_note('queue', ['reason' => 'journal_writer_missing', 'seen' => count($variants)]);
            return ['queued' => 0, 'skipped_dedup' => 0, 'skipped_invalid' => 0, 'imageIDs' => []];
        }

        // Bucket by imageID. Each bucket becomes one journal file.
        $by_image        = [];
        $skipped_dedup   = 0;
        $skipped_invalid = 0;

        // Lazy-CDN ingest stats — separate from journal counts because lazy_cdn
        // entries skip the journal (direct disk write, no postmeta).
        $lazycdn_acked   = [];
        $lazycdn_failed  = 0;
        $lazycdn_ingested = 0;


        $min_failed_ms   = 0;
        $failed_entries = [];
        $record_failure = function ($v, $reason, array $more = []) use (&$failed_entries) {
            if (count($failed_entries) >= 50) return;
            $failed_entries[] = [
                'imageID'   => isset($v['imageID'])   ? (string) $v['imageID']   : '',
                'sizeLabel' => isset($v['sizeLabel']) ? (string) $v['sizeLabel'] : '',
                'format'    => isset($v['format'])    ? (string) $v['format']    : '',
                'reason'    => (string) $reason,
            ] + (!empty($v['sha256']) ? ['sha256' => (string) $v['sha256']] : []) + $more;
        };
        $refused_keys = [];

        try {
        foreach ($variants as $v) {


            if (function_exists('set_transient')
                && (!function_exists('wpc_v2_telemetry_throttle') || wpc_v2_telemetry_throttle('drain_running_refresh', 10))) {


                set_transient('wpc_v2_drain_running', time(), 40);
            }
            if (!is_array($v)) {
                $skipped_invalid++;
                continue;
            }


            $entry_source = '';
            $entry_imageID_str = isset($v['imageID']) ? (string) $v['imageID'] : '';
            if (isset($v['source'])) {
                $entry_source = (string) $v['source'];
            } elseif (isset($v['tags']['source'])) {
                $entry_source = (string) $v['tags']['source'];
            } elseif ($entry_imageID_str !== '' && strpos($entry_imageID_str, 'lazycdn') === 0) {
                $entry_source = 'lazycdn';
            }
            if ($entry_source === 'lazycdn') {
                // Hoist origin_url + origin_host to top-level — the ingest
                // function reads them from top-level only.
                if (!isset($v['origin_url']) && isset($v['tags']['origin_url'])) {
                    $v['origin_url'] = (string) $v['tags']['origin_url'];
                }
                if (!isset($v['origin_host']) && isset($v['tags']['origin_host'])) {
                    $v['origin_host'] = (string) $v['tags']['origin_host'];
                }
                if (function_exists('wpc_v2_lazy_cdn_ingest')) {
                    $sha_for_ack = isset($v['sha256']) ? (string) $v['sha256'] : '';
                    $key_for_ack = $sha_for_ack !== '' ? wpc_v2_pull_kept_original_key($v) : '';


                    $t_i0 = microtime(true);
                    $GLOBALS['wpc_v2_lif_mem'] = null;
                    $lazy_state = wpc_v2_lazy_cdn_ingest_state($v);
                    if ($lazy_state === 'refused') {
                        $lazycdn_failed++;
                        $record_failure($v, isset($GLOBALS['wpc_v2_lazy_last_outcome']) ? (string) $GLOBALS['wpc_v2_lazy_last_outcome'] : 'refused');
                        if ($key_for_ack !== '') $refused_keys[$key_for_ack] = true;
                    } elseif ($lazy_state === 'landed') {
                        $t_i_ms = (int) round((microtime(true) - $t_i0) * 1000);
                        if ($t_i_ms > 1500) {
                            error_log(sprintf('[WPC PullManifest] slow_ingest size=%s fmt=%s ms=%d',
                                isset($v['sizeLabel']) ? (string) $v['sizeLabel'] : '?',
                                isset($v['format']) ? (string) $v['format'] : '?', $t_i_ms));
                        }
                        if ($key_for_ack !== '') $lazycdn_acked[] = $key_for_ack;
                        $lazycdn_ingested++;
                        if (function_exists('wpc_v2_pull_failcount') && $key_for_ack !== '') { wpc_v2_pull_failcount($key_for_ack, 0); }


                    } else {
                        $lazycdn_failed++;
                        $record_failure($v, 'lazycdn_ingest_failed', wpc_v2_pull_ingest_fail_why());

                        $f_ms = isset($v['completed_at_ms']) ? (int) $v['completed_at_ms'] : 0;


                        $wpc_clamp = true;
                        if (function_exists('get_option')) {


                            $wpc_lif    = isset($GLOBALS['wpc_v2_lif_mem']) && is_array($GLOBALS['wpc_v2_lif_mem'])
                                          ? $GLOBALS['wpc_v2_lif_mem'] : get_option('wpc_v2_last_ingest_fail');
                            $wpc_reason = (is_array($wpc_lif) && isset($wpc_lif['reason'])) ? (string) $wpc_lif['reason'] : '';
                            $wpc_detail = (is_array($wpc_lif) && isset($wpc_lif['detail'])) ? (string) $wpc_lif['detail'] : '';


                            $wpc_perm   = (strpos($wpc_reason, 'bytes_fetch_non_200') === 0 && (strpos($wpc_detail, 'code=404') !== false || strpos($wpc_detail, 'code=410') !== false));
                            $wpc_age_ms = ($f_ms > 0) ? ((int) round(microtime(true) * 1000) - $f_ms) : 0;
                            if ($wpc_perm && $wpc_age_ms > 1800000) {
                                $wpc_clamp = false;
                                error_log('[WPC PullManifest] cursor-advance past stale permanent failure reason=' . $wpc_reason . ' ' . $wpc_detail . ' age_ms=' . $wpc_age_ms);
                            }
                        }


                        if ($wpc_clamp && $key_for_ack !== '' && function_exists('wpc_v2_pull_failcount')) {
                            $wpc_fc = wpc_v2_pull_failcount($key_for_ack, 1);
                            if ($wpc_fc >= (int) apply_filters('wpc_v2_pull_failcap', 10)) {
                                $wpc_clamp = false;
                                error_log('[WPC PullManifest] cursor-advance past PARKED entry sha=' . substr((string) $sha_for_ack, 0, 12) . ' fails=' . $wpc_fc);
                            }
                        }
                        if ($wpc_clamp && $f_ms > 0 && ($min_failed_ms === 0 || $f_ms < $min_failed_ms)) $min_failed_ms = $f_ms;
                    }
                } else {


                    $skipped_invalid++;
                }
                continue;
            }

            $imageID  = isset($v['imageID'])  ? (int) $v['imageID']  : 0;
            $size     = isset($v['sizeLabel']) ? (string) $v['sizeLabel'] : '';
            $format   = isset($v['format'])    ? (string) $v['format']    : '';
            $url      = isset($v['fetchUrl'])  ? (string) $v['fetchUrl']  : '';
            $size_b   = isset($v['bytes'])     ? (int) $v['bytes']        : 0;
            $sha256   = isset($v['sha256'])    ? (string) $v['sha256']    : '';

            if ($imageID <= 0 || $size === '' || $format === '' || $url === '' || $size_b <= 0 || $sha256 === '') {


                static $dbg_invalid_dumped = 0;
                if ($dbg_invalid_dumped < 3) {
                    error_log(sprintf(
                        '[WPC PullManifest] skip_invalid_entry keys=%s imageID=%s sizeLabel=%s format=%s fetchUrl_len=%d bytes=%s sha256_len=%d source=%s tags=%s',
                        is_array($v) ? implode(',', array_keys($v)) : 'not_array',
                        (string) ($v['imageID'] ?? '(missing)'),
                        (string) ($v['sizeLabel'] ?? '(missing)'),
                        (string) ($v['format'] ?? '(missing)'),
                        isset($v['fetchUrl']) ? strlen((string) $v['fetchUrl']) : -1,
                        (string) ($v['bytes'] ?? '(missing)'),
                        isset($v['sha256']) ? strlen((string) $v['sha256']) : -1,
                        isset($v['source']) ? (string) $v['source'] : '(no_source_tag)',
                        isset($v['tags']) ? wp_json_encode($v['tags']) : '(no_tags)'
                    ));
                    $dbg_invalid_dumped++;
                }
                $skipped_invalid++;
                $record_failure($v, 'invalid_entry');
                continue;
            }

            if (!wpc_v2_pull_fetch_allowed($url)) {
                error_log('[WPC PullManifest] foreign_fetch_host host=' . substr((string) parse_url($url, PHP_URL_HOST), 0, 80));
                $skipped_invalid++;
                $record_failure($v, 'foreign_fetch_host');
                if ($sha256 !== '') $refused_keys[wpc_v2_pull_kept_original_key($v)] = true;
                continue;
            }

            $abs_parent = get_attached_file($imageID);
            $entry_file = isset($v['filename']) ? basename((string) $v['filename']) : '';
            $entry_dest = ($abs_parent && $entry_file !== '') ? dirname($abs_parent) . '/' . $entry_file : '';

            // Already on disk (matching sha256)? The pull would be idempotent
            // but skipping it saves the bandwidth + round trip.
            $on_disk = wpc_v2_pull_manifest_disk_file($imageID, $size, $format, $sha256, $entry_dest);
            if ($on_disk !== '') {
                $skipped_dedup++;
                if (function_exists('wpc_v2_landed_receipt')) {
                    wpc_v2_landed_receipt($imageID, $size, $format, $on_disk, 'pull_manifest', isset($v['jobId']) ? (string) $v['jobId'] : '');
                }
                continue;
            }

            if (!$abs_parent) {
                $skipped_invalid++;
                $record_failure($v, 'no_attached_file');
                if ($sha256 !== '') $refused_keys[wpc_v2_pull_kept_original_key($v)] = true;
                continue;
            }
            $dest_dir = dirname($abs_parent);

            if (!isset($by_image[$imageID])) {
                $by_image[$imageID] = [
                    'jobId'   => isset($v['jobId']) ? (string) $v['jobId'] : '',
                    'entries' => [],
                    'keys'    => [],
                ];
            }

            $entry = [
                'sizeLabel'    => $size,
                'format'       => $format,
                'type'         => 'persisted_pending_bytes',
                'fetch_url'    => $url,
                'bytes_size'   => $size_b,
                'bytes_sha256' => $sha256,
                'filename'     => isset($v['filename']) ? (string) $v['filename'] : '',
                'dest_dir'     => $dest_dir,
                'originalSize' => isset($v['originalSize']) ? (int) $v['originalSize'] : 0,
                'ms'           => isset($v['completed_at_ms']) ? (int) $v['completed_at_ms'] : (int) round(microtime(true) * 1000),
                // Surfaced so journal-drain telemetry can split push vs
                // lazy_first_render vs backfill in logs.
                'delivery_method' => isset($v['delivery_method']) ? (string) $v['delivery_method'] : 'push',
                'source'       => 'pull_manifest',
            ] + wpc_v2_variant_claim_wire($v);

            $by_image[$imageID]['entries'][] = $entry;
            $by_image[$imageID]['keys'][]    = wpc_v2_pull_kept_original_key($v);
        }
        } finally {
            if (function_exists('wpc_v2_pull_failcount_flush')) { wpc_v2_pull_failcount_flush(); }
        }

        $queued    = 0;
        $imageIDs  = [];
        // Track sha256s whose journal write failed so the caller can EXCLUDE


        $journal_failed_keys = [];
        foreach ($by_image as $imageID => $group) {
            if (empty($group['entries'])) {
                continue;
            }
            if (wpc_v2_journal_write_batch($imageID, $group['jobId'], $group['entries'], 'pull_manifest')) {
                $queued     += count($group['entries']);
                $imageIDs[]  = $imageID;
            } else {
                // Journal write failed — mark all entries' sha256s do-not-ack.
                foreach ($group['entries'] as $entry_at => $entry) {

                    $record_failure(['imageID' => $imageID, 'sizeLabel' => $entry['sizeLabel'] ?? '', 'format' => $entry['format'] ?? ''], 'journal_write_failed');
                    if (!empty($entry['bytes_sha256']) && isset($group['keys'][$entry_at])) {
                        $journal_failed_keys[(string) $group['keys'][$entry_at]] = true;
                    }
                    // Retry-eligible failure: keep the cursor below it.
                    $f_ms = isset($entry['ms']) ? (int) $entry['ms'] : 0;
                    if ($f_ms > 0 && ($min_failed_ms === 0 || $f_ms < $min_failed_ms)) $min_failed_ms = $f_ms;
                }
            }
        }


        if (wpc_v2_ingest_diag_on() && wpc_v2_telemetry_throttle('drain_stats', 15)) {


            update_option('wpc_v2_last_drain_stats', [
                't'        => time(),
                'ingested' => $lazycdn_ingested,
                'failed'   => $lazycdn_failed,
                'seen'     => is_array($variants) ? count($variants) : 0,
            ], false);
        }

        if (!empty($variants)) {
            wpc_v2_pull_state_note('queue', [
                'reason'  => $queued > 0 ? 'queued' : 'queued_nothing',
                'seen'    => count($variants),
                'queued'  => $queued,
                'dedup'   => $skipped_dedup,
                'invalid' => $skipped_invalid,
                'lazycdn' => (int) $lazycdn_ingested,
                'jfailed' => count($journal_failed_keys),
            ]);
        }

        return [
            'queued'          => $queued,
            'skipped_dedup'   => $skipped_dedup,
            'skipped_invalid' => $skipped_invalid,
            'imageIDs'        => $imageIDs,
            // Lazy-CDN ack-allowlist: caller acks ONLY entries whose sha256 is
            // in lazycdn_acked_keys (ingest succeeded). Failed ones stay

            'lazycdn_ingested'      => $lazycdn_ingested,
            'lazycdn_failed'        => $lazycdn_failed,
            'lazycdn_acked_keys'    => array_values(array_unique($lazycdn_acked)),
            // Journal-write failures (same pattern) — caller excludes from ack.
            'journal_failed_keys'   => array_keys($journal_failed_keys),
            'refused_keys'          => array_keys($refused_keys),
            // Oldest retry-eligible failure ms (0 = none); caller clamps cursor below.
            'min_failed_completed_ms' => $min_failed_ms,
            'failed_entries197'       => $failed_entries,
        ];
    }
}


if (!function_exists('wpc_v2_pull_manifest_disk_file')) {
    /**
     * The file that proves a manifest entry is already landed, or '' when there is none: the set
     * records the entry's hash AND the file at $dest (when none is named, the set's own url
     * entry) exists and hashes to it. A variant the set remembers whose file is gone or changed
     * is not on disk, and the pull fetches it.
     */
    function wpc_v2_pull_manifest_disk_file($imageID, $size, $format, $sha256, $dest = '')
    {
        if ($sha256 === '') {
            return '';
        }
        $variants = get_post_meta($imageID, 'ic_local_variants', true);
        if (!is_array($variants) || empty($variants)) {
            return '';
        }
        // Canonical key (jpeg = no suffix, all sizes). Must match wpc_v2_variant_key().
        $key = function_exists('wpc_v2_variant_key')
            ? wpc_v2_variant_key($size, $format)
            : ($format === 'jpeg' || $format === 'jpg' ? $size : $size . '-' . $format);
        if (!isset($variants[$key]) || !is_array($variants[$key])) {
            return '';
        }
        $recorded_sha = isset($variants[$key]['bytes_sha256']) ? (string) $variants[$key]['bytes_sha256'] : '';
        if ($recorded_sha === '' || !hash_equals($recorded_sha, (string) $sha256)) {
            return '';
        }
        $dest = (string) $dest;
        if ($dest === '' && !empty($variants[$key]['url'])) {
            $up = wp_get_upload_dir();
            $base_url = isset($up['baseurl']) ? rtrim((string) $up['baseurl'], '/') . '/' : '';
            $url = preg_replace('/[?#].*$/', '', (string) $variants[$key]['url']);
            if ($base_url !== '/' && isset($up['basedir']) && strpos($url, $base_url) === 0) {
                $dest = rtrim((string) $up['basedir'], '/\\') . '/' . substr($url, strlen($base_url));
            }
        }
        if ($dest === '' || !@is_file($dest)) {
            return '';
        }
        $disk_sha = @hash_file('sha256', $dest);
        return ($disk_sha !== false && hash_equals(strtolower((string) $sha256), $disk_sha)) ? $dest : '';
    }
}


if (!function_exists('wpc_v2_pull_manifest_ack_refused_note')) {
    /** Journals once per request that the service did not take an ack that carried elements (http code, 0 for a transport error; the element count; the receipt's failed count); a receipt-only post is not journalled. */
    function wpc_v2_pull_manifest_ack_refused_note($http, array $acks, array $receipt)
    {
        if (empty($acks) || !empty($GLOBALS['wpc_v2_ack_refused_noted']) || !function_exists('wpc_cache_first_log')) {
            return;
        }
        $GLOBALS['wpc_v2_ack_refused_noted'] = true;
        wpc_cache_first_log('manifest-ack-refused', '', '', [
            'http'   => (int) $http,
            'acks'   => count($acks),
            'failed' => isset($receipt['failed']) && is_array($receipt['failed']) ? count($receipt['failed']) : 0,
        ]);
    }
}

if (!function_exists('wpc_v2_pull_manifest_ack')) {
    function wpc_v2_pull_manifest_ack(array $acks, array $receipt = [])
    {
        if (empty($acks) && empty($receipt)) {
            return true;
        }
        $orch_url = function_exists('wpc_v2_orchestrator_url') ? wpc_v2_orchestrator_url() : '';
        $apikey   = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        if ($orch_url === '' || $apikey === '') {
            return false;
        }

        // HMAC body signing — build the JSON once and sign those exact bytes;
        // re-encoding after signing would break the HMAC.
        $ack_body = ['acks' => array_values($acks)];
        if (!empty($receipt)) {
            $ack_body['receipt'] = $receipt;
        }
        $body_raw = wp_json_encode($ack_body);
        $sig_headers = wpc_v2_manifest_sign_body($apikey, $body_raw);

        $url = rtrim($orch_url, '/') . '/optimize-v2/manifest/ack?apikey=' . rawurlencode($apikey);
        $resp = wp_remote_post($url, [
            'timeout' => 4,
            'headers' => array_merge([
                'Content-Type' => 'application/json',
            ], $sig_headers),
            'body' => $body_raw,
        ]);
        if (is_wp_error($resp)) {
            error_log('[WPC PullManifest] ack_http_error: ' . preg_replace('~apikey=[^&\s]*~i', 'apikey=*', (string) $resp->get_error_message()));
            wpc_v2_pull_manifest_ack_refused_note(0, $acks, $receipt);
            return false;
        }
        $code = (int) wp_remote_retrieve_response_code($resp);
        if ($code >= 200 && $code < 300) {
            return true;
        }
        wpc_v2_pull_manifest_ack_refused_note($code, $acks, $receipt);
        return false;
    }
}


if (!function_exists('wpc_v2_pull_drain_fire')) {
    function wpc_v2_pull_drain_fire($wake_items = [])
    {


        if (!wpc_v2_pull_enabled()) {
            error_log('[WPC DrainFire] skip reason=pull_disabled');
            wpc_v2_pull_state_note('fire', ['dispatched' => 0, 'reason' => 'pull_disabled']);
            return false;
        }
        // Honor the rate-limit cool-off the drain loop sets on 429.
        if (($cooloff_ts = (int) get_transient('wpc_v2_pull_cooloff')) > 0) {
            error_log(sprintf('[WPC DrainFire] skip reason=cooloff_active until=%d', $cooloff_ts));
            wpc_v2_pull_state_note('fire', ['dispatched' => 0, 'reason' => 'cooloff_active', 'since' => $cooloff_ts]);
            return false;
        }
        // Skip if another drain worker is already running. Short TTL (15s)
        // ensures a queued/dropped worker doesn't permanently block.
        if (($lock_ts = (int) get_transient('wpc_v2_drain_running')) > 0) {


            set_transient('wpc_v2_redrain_pending', time(), 60);


            $wpc_skips = (int) get_transient('wpc_v2_drain_skips_win');
            if (!get_transient('wpc_v2_drain_skip_logged')) {
                set_transient('wpc_v2_drain_skip_logged', 1, 60);
                set_transient('wpc_v2_drain_skips_win', 0, 120);
                error_log(sprintf('[WPC DrainFire] skip reason=drain_running_lock_held since=%d age_s=%d redrain_pending=1 skips_last_window=%d (windowed 1/min)', $lock_ts, time() - $lock_ts, $wpc_skips));
            } else {
                set_transient('wpc_v2_drain_skips_win', $wpc_skips + 1, 120);
            }
            wpc_v2_pull_state_note('fire', ['dispatched' => 0, 'reason' => 'drain_running_lock_held', 'redrain_pending' => 1, 'lock_age_s' => time() - $lock_ts, 'skips_last_window' => $wpc_skips]);
            return false;
        }
        set_transient('wpc_v2_drain_running', time(), 15);

        $apikey = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        if ($apikey === '') {
            error_log('[WPC DrainFire] skip reason=empty_apikey');
            delete_transient('wpc_v2_drain_running');
            wpc_v2_pull_state_note('fire', ['dispatched' => 0, 'reason' => 'empty_apikey']);
            return false;
        }

        $ts  = time();
        $sig = hash_hmac('sha256', 'wpc_v2_pull_drain.' . $ts, $apikey);

        $url   = admin_url('admin-ajax.php');
        $parts = wp_parse_url($url);
        if (empty($parts['host'])) {
            error_log(sprintf('[WPC DrainFire] skip reason=bad_admin_url url=%s', $url));
            delete_transient('wpc_v2_drain_running');
            wpc_v2_pull_state_note('fire', ['dispatched' => 0, 'reason' => 'bad_admin_url']);
            return false;
        }
        $is_https = (!empty($parts['scheme']) && $parts['scheme'] === 'https');
        $port     = !empty($parts['port']) ? (int) $parts['port'] : ($is_https ? 443 : 80);
        $host     = (string) $parts['host'];
        $path     = (!empty($parts['path']) ? $parts['path'] : '/') . '?action=wpc_v2_pull_drain_loop';


        $body_params = ['t' => $ts, 'sig' => $sig, 'src' => 'fire'];
        if (is_array($wake_items) && !empty($wake_items)) {
            $items_json = wp_json_encode(array_slice(array_values($wake_items), 0, 50));
            if (is_string($items_json)) {
                $body_params['items'] = $items_json;
            }
        }
        $body = http_build_query($body_params);
        $req  = "POST {$path} HTTP/1.1\r\n"
              . "Host: {$host}\r\n"
              . "Content-Type: application/x-www-form-urlencoded\r\n"
              . "Content-Length: " . strlen($body) . "\r\n"
              . "Connection: close\r\n"
              . "User-Agent: WPCV2PullDrain/1.0\r\n"
              . "\r\n"
              . $body;


        $errno  = 0;
        $errstr = '';
        $fp     = false;
        if (class_exists('wps_ic_ajax') && method_exists('wps_ic_ajax', 'wpc_loopback_open_socket')) {
            $fp = wps_ic_ajax::wpc_loopback_open_socket($host, $port, $is_https, 0.2);
        } else {
            $pd_ctx = $is_https ? stream_context_create(['ssl' => ['peer_name' => $host, 'SNI_enabled' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]]) : null;
            foreach (['127.0.0.1', 'localhost', $host] as $pd_chost) {
                $pd_remote = ($is_https ? 'tls://' : 'tcp://') . $pd_chost . ':' . $port;
                $pd_sock   = $pd_ctx
                    ? @stream_socket_client($pd_remote, $errno, $errstr, 0.2, STREAM_CLIENT_CONNECT, $pd_ctx)
                    : @stream_socket_client($pd_remote, $errno, $errstr, 0.2);
                if ($pd_sock) { $fp = $pd_sock; break; }
            }
        }
        // Every drain start leaves image-drain-fire {dispatched, items}: the cron, the wake route
        // and the drain's own continuation are its only callers, so a receipt from a visitor's
        // request is the per-request trigger coming back.
        if (!$fp) {

            delete_transient('wpc_v2_drain_running');
            error_log('[WPC PullDrain] fsockopen_failed errno=' . $errno . ' err=' . $errstr);
            wpc_cache_first_log('image-drain-fire', '', '', ['dispatched' => 0, 'items' => is_array($wake_items) ? count($wake_items) : 0]);
            wpc_v2_pull_state_note('fire', ['dispatched' => 0, 'reason' => 'fsockopen_failed', 'errno' => (int) $errno, 'err' => (string) $errstr]);
            return false;
        }
        @stream_set_timeout($fp, 0, 100000);
        @fwrite($fp, $req);
        @fclose($fp);
        // Fresh worker dispatched — it covers any wake flagged while a previous
        // worker held the lock.
        delete_transient('wpc_v2_redrain_pending');
        wpc_cache_first_log('image-drain-fire', '', '', ['dispatched' => 1, 'items' => is_array($wake_items) ? count($wake_items) : 0]);
        wpc_v2_pull_state_note('fire', ['dispatched' => 1, 'reason' => 'dispatched', 'items' => is_array($wake_items) ? count($wake_items) : 0]);
        return true;
    }
}


// The deadline (drain_alive_until_ms) was meant to end the chain, but every chained worker
// RE-ARMS it (self-arm below), and needs_continuation() stays true forever on one stuck


if (!function_exists('wpc_v2_pull_state_file')) {
    function wpc_v2_pull_state_file() {
        $dir = wpc_v2_journal_root(true);
        return $dir !== '' ? $dir . '/.pull_state' : '';
    }
    function wpc_v2_pull_backoff_until() {
        $f = wpc_v2_pull_state_file();
        if ($f === '' || !@is_file($f)) return 0;
        $s = json_decode((string) @file_get_contents($f), true);
        return is_array($s) ? (int) (isset($s['until']) ? $s['until'] : 0) : 0;
    }
    function wpc_v2_pull_breaker_reset() {
        $f = wpc_v2_pull_state_file();
        if ($f !== '' && @is_file($f)) { @unlink($f); }
    }
    function wpc_v2_pull_note_progress($queued, $has_work) {
        $f = wpc_v2_pull_state_file();
        if ($f === '') return;
        if ((int) $queued > 0 || !$has_work) { @unlink($f); return; }
        $s = json_decode((string) @file_get_contents($f), true);
        $n = (is_array($s) ? (int) (isset($s['noprog']) ? $s['noprog'] : 0) : 0) + 1;
        $until = 0;
        if ($n >= 3) {
            $until = time() + (int) min(900 * pow(2, $n - 3), 7200);
            error_log(sprintf('[WPC PullDrain] no-progress x%d — backing off until %s', $n, gmdate('H:i:s', $until)));
        }
        wpc_fs_put($f, json_encode(['noprog' => $n, 'until' => $until]));
    }
}

if (!function_exists('wpc_v2_pull_state_note')) {
    /**
     * The one owner of the wake-to-manifest-GET trail. Each stage (wake, fire, inline, loop, tick,
     * get, queue, cron) keeps its last {t, reason, ...} in uploads/wpci-journal/.pull_notes, one
     * small JSON file beside .pull_state that the breaker reset never removes. A stage writes at
     * most once per 30 seconds unless its reason changed, and the in-process copy is always
     * current. The get, loop and loopstart stages write every time: their timing is what a reader of
     * the trail needs. The read-modify-write runs under the file lock. Never call it before a request has authenticated.
     */
    function wpc_v2_pull_notes_file()
    {
        $dir = wpc_v2_journal_root(true);
        return $dir !== '' ? $dir . '/.pull_notes' : '';
    }

    function wpc_v2_pull_notes_read()
    {
        $f = wpc_v2_pull_notes_file();
        if ($f === '' || !@is_file($f)) {
            return [];
        }
        $s = json_decode((string) @file_get_contents($f), true);
        return is_array($s) ? $s : [];
    }

    function wpc_v2_pull_state_note($stage, array $fields = [])
    {
        $stage = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $stage));
        if ($stage === '') {
            return false;
        }
        $row = ['t' => time()];
        foreach ($fields as $k => $v) {
            $k = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $k));
            if ($k === '' || $k === 't') {
                continue;
            }
            if (is_bool($v)) {
                $row[$k] = $v ? 1 : 0;
            } elseif (is_int($v) || is_float($v)) {
                $row[$k] = $v;
            } elseif (is_string($v)) {
                $row[$k] = substr($v, 0, 80);
            }
        }
        if (!isset($row['reason'])) {
            $row['reason'] = '';
        }
        if (!isset($GLOBALS['wpc_v2_pull_state_mem']) || !is_array($GLOBALS['wpc_v2_pull_state_mem'])) {
            $GLOBALS['wpc_v2_pull_state_mem'] = [];
        }
        $GLOBALS['wpc_v2_pull_state_mem'][$stage] = $row;
        $f = wpc_v2_pull_notes_file();
        if ($f === '') {
            return false;
        }
        $always = in_array($stage, ['get', 'getstart', 'loop', 'loopstart', 'loopback'], true);
        $res    = wpc_fs_update($f, function ($cur) use ($stage, $row, $always) {
            $all = json_decode((string) $cur, true);
            if (!is_array($all)) {
                $all = [];
            }
            $prev    = isset($all[$stage]['reason']) ? (string) $all[$stage]['reason'] : null;
            $changed = ($prev === null || $prev !== (string) $row['reason']);
            $allowed = $always ? true : wpc_v2_telemetry_throttle('pn_' . $stage, 30);
            if (!$changed && !$allowed) {
                return [null, false];
            }
            $all[$stage] = $row;
            return [json_encode($all), true];
        });
        return !empty($res[0]) && $res[1] === true;
    }

    /**
     * The trail as last written, newest in-process notes laid over the file: {stage: {t, reason, ...}}.
     */
    function wpc_v2_pull_state()
    {
        $all = wpc_v2_pull_notes_read();
        if (!empty($GLOBALS['wpc_v2_pull_state_mem']) && is_array($GLOBALS['wpc_v2_pull_state_mem'])) {
            foreach ($GLOBALS['wpc_v2_pull_state_mem'] as $stage => $row) {
                $all[$stage] = $row;
            }
        }
        return $all;
    }

    /**
     * The two facts a wake answer carries: how the last drain loop ended ({t, reason}) and the last
     * finished manifest GET ({t, code} or {t, err}, plus ms and err_class when the note has them, started_t of the latest start
     * and inflight 1 while that start is newer than the finished one); null for one that has not happened yet.
     */
    function wpc_v2_pull_state_last()
    {
        $ps   = wpc_v2_pull_state();
        $exit = null;
        $get  = null;
        if (isset($ps['loop']) && is_array($ps['loop'])) {
            $exit = ['t' => (int) $ps['loop']['t'], 'reason' => (string) $ps['loop']['reason']];
        }
        if (isset($ps['get']) && is_array($ps['get'])) {
            $get = ['t' => (int) $ps['get']['t']];
            if (isset($ps['get']['code'])) {
                $get['code'] = (int) $ps['get']['code'];
            } else {
                $get['err'] = (string) (isset($ps['get']['err']) ? $ps['get']['err'] : $ps['get']['reason']);
            }
            if (isset($ps['get']['ms'])) {
                $get['ms'] = (int) $ps['get']['ms'];
            }
            if (isset($ps['get']['err_class'])) {
                $get['err_class'] = (string) $ps['get']['err_class'];
            }
        }
        if (isset($ps['getstart']) && is_array($ps['getstart'])) {
            $started_t = (int) $ps['getstart']['t'];
            if ($get === null) {
                $get = ['t' => 0];
            }
            $get['started_t'] = $started_t;
            if ($started_t > $get['t']) {
                $get['inflight'] = 1;
            }
        }
        return ['last_exit' => $exit, 'last_get' => $get];
    }

    /**
     * The stages plus what is true right now: lock ages, cool-off, breaker, restore, heartbeat age,
     * pressure. Read-time only; nothing here writes, and the run flag is read, not judged.
     */
    function wpc_v2_pull_state_report()
    {
        $now  = time();
        $lock = (int) get_transient('wpc_v2_drain_running');
        $cool = (int) get_transient('wpc_v2_pull_cooloff');
        $wrk  = (int) get_transient('wpc_v2_drain_worker_started');
        $hb   = (int) get_transient('wpc_bulk_heartbeat');
        $bp   = get_option('wps_ic_bulk_process');
        $out  = wpc_v2_pull_state();
        $out['now'] = [
            'lock_age_s'        => $lock > 0 ? max(0, $now - $lock) : 0,
            'redrain_pending'   => get_transient('wpc_v2_redrain_pending') ? 1 : 0,
            'cooloff_age_s'     => $cool > 0 ? max(0, $now - $cool) : 0,
            'backoff_until'     => (int) wpc_v2_pull_backoff_until(),
            'worker_age_s'      => $wrk > 0 ? max(0, $now - $wrk) : 0,
            'restore_active'    => function_exists('wpc_v2_active_restore_count') ? (int) wpc_v2_active_restore_count() : 0,
            'heartbeat_age_s'   => $hb > 0 ? max(0, $now - $hb) : -1,
            'bulk_status'       => is_array($bp) && isset($bp['status']) ? (string) $bp['status'] : '',
            'pressure'          => function_exists('wpc_under_pressure') && wpc_under_pressure() ? 1 : 0,
            'stop_signal'       => get_transient('wpc_bulk_stop_signal') ? 1 : 0,
        ];
        return $out;
    }
}

if (!function_exists('wpc_v2_telemetry_throttle')) {


    function wpc_v2_telemetry_throttle($key, $min_s = 15) {
        static $mem = [];
        $now = time();
        if (isset($mem[$key]) && ($now - $mem[$key]) < $min_s) { return false; }
        $dir = wpc_v2_journal_root(true);
        if ($dir === '') { $mem[$key] = $now; return true; }
        $f = $dir . '/.tt_' . preg_replace('/[^a-z0-9_]/', '', (string) $key);
        if (@is_file($f) && ($now - (int) @filemtime($f)) < $min_s) { $mem[$key] = $now; return false; }
        @touch($f);
        $mem[$key] = $now;
        return true;
    }
}

if (!function_exists('wpc_v2_ingest_diag_on')) {


    function wpc_v2_ingest_diag_on() {
        return apply_filters('wpc_v2_ingest_diag', get_option('wpc_v2_ingest_diag') === '1');
    }
}

if (!function_exists('wpc_v2_pull_failcount')) {


    function wpc_v2_pull_failcount_file() {
        $dir = wpc_v2_journal_root(true);
        return $dir !== '' ? $dir . '/.pull_failcounts' : '';
    }
    /** Entries the count file holds before it drops any: one full walk. */
    function wpc_v2_pull_failcount_bound() {
        return wpc_v2_pull_walk_pages() * wpc_v2_pull_walk_limit();
    }
    /** Maximum age in seconds of buffered failure-count operations between calls. */
    function wpc_v2_pull_failcount_flush_after() {
        return max(0, (float) apply_filters('wpc_v2_pull_failcount_flush_after', 3));
    }
    /** The count file as it is now, read under a shared lock; [] when it is missing or unreadable. */
    function wpc_v2_pull_failcount_read($f) {
        if (!@is_file($f)) { return []; }
        $fh = @fopen($f, 'rb');
        if (!$fh) { return []; }
        @flock($fh, LOCK_SH);
        $raw = (string) @stream_get_contents($fh);
        @flock($fh, LOCK_UN);
        @fclose($fh);
        $m = json_decode($raw, true);
        return is_array($m) ? $m : [];
    }
    /** Records a failure or clears a successful entry and flushes aged operations. */
    function wpc_v2_pull_failcount($entry_key, $delta) {
        static $shutdown_registered = false;
        if ((string) $entry_key === '') { return 0; }
        if (!isset($GLOBALS['wpc_v2_pull_failcount_buf'])) {
            $f = wpc_v2_pull_failcount_file();
            if ($f === '') { return 0; }
            $GLOBALS['wpc_v2_pull_failcount_buf'] = ['file' => $f, 'base' => wpc_v2_pull_failcount_read($f), 'ops' => [], 'since' => null];
        }
        if (!$shutdown_registered) {
            register_shutdown_function('wpc_v2_pull_failcount_flush');
            $shutdown_registered = true;
        }
        $b =& $GLOBALS['wpc_v2_pull_failcount_buf'];
        $k = substr(hash('sha256', (string) $entry_key), 0, 16);
        $op = isset($b['ops'][$k]) ? $b['ops'][$k] : ['clear' => false, 'add' => 0, 'ts' => 0];
        $held = !$op['clear'] && isset($b['base'][$k]) && is_array($b['base'][$k]);
        $base = $held ? (int) $b['base'][$k][0] : 0;
        if ((int) $delta === 0) {
            if ($held || $op['add'] !== 0) { $b['ops'][$k] = ['clear' => true, 'add' => 0, 'ts' => 0]; }
            $count = 0;
        } else {
            $op['add'] += (int) $delta;
            $op['ts'] = time();
            $b['ops'][$k] = $op;
            $count = $base + $op['add'];
        }
        if (!empty($b['ops'])) {
            $now = microtime(true);
            if ($b['since'] === null) { $b['since'] = $now; }
            if ($now - $b['since'] >= wpc_v2_pull_failcount_flush_after()) { wpc_v2_pull_failcount_flush(); }
        }
        return $count;
    }
    /** Writes this tick's failures and clears into the count file under one exclusive lock, onto the file's current content; entries this tick touched are kept, the rest go oldest last failure first once the file passes its bound. */
    function wpc_v2_pull_failcount_flush() {
        if (!isset($GLOBALS['wpc_v2_pull_failcount_buf'])) { return false; }
        $b = $GLOBALS['wpc_v2_pull_failcount_buf'];
        unset($GLOBALS['wpc_v2_pull_failcount_buf']);
        if (empty($b['ops'])) { return false; }
        $bound = wpc_v2_pull_failcount_bound();
        $blocked = false;
        $res = wpc_fs_update($b['file'], function ($cur) use ($b, $bound) {
            $m = json_decode((string) $cur, true);
            if (!is_array($m)) { $m = []; }
            $changed = false;
            foreach ($b['ops'] as $k => $op) {
                if ($op['clear'] && isset($m[$k])) { unset($m[$k]); $changed = true; }
                if ($op['add'] !== 0) {
                    $c = (isset($m[$k]) && is_array($m[$k])) ? (int) $m[$k][0] : 0;
                    $m[$k] = [$c + $op['add'], $op['ts']];
                    $changed = true;
                }
            }
            if (!$changed) { return null; }
            if (count($m) > $bound) {
                $old = [];
                foreach ($m as $k => $e) {
                    if (!isset($b['ops'][$k])) { $old[$k] = [(int) (isset($e[1]) ? $e[1] : 0), (int) (isset($e[0]) ? $e[0] : 0)]; }
                }
                uasort($old, function ($x, $y) { return $x[0] !== $y[0] ? $x[0] <=> $y[0] : $x[1] <=> $y[1]; });
                foreach (array_slice(array_keys($old), 0, count($m) - $bound) as $k) { unset($m[$k]); }
            }
            return json_encode($m);
        }, false, $blocked, true);
        return !empty($res[0]);
    }
}

if (!function_exists('wpc_v2_pull_loop_end')) {
    /**
     * How a drain loop ends: the loopback request exits. The wake's inline fallback sets
     * $GLOBALS['wpc_pull_loop_inline'] and gets control back, so the shutdown callbacks queued
     * behind it (the policy pull a wake owes) still run.
     */
    function wpc_v2_pull_loop_end($message = '')
    {
        if (!empty($GLOBALS['wpc_pull_loop_inline'])) {
            return;
        }
        exit($message);
    }
}

if (!function_exists('wpc_v2_pull_drain_loop_handler')) {
    function wpc_v2_pull_drain_loop_handler()
    {
        $handler_t0 = microtime(true);
        // HMAC auth — matches journal drain pattern.
        $apikey = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        $ts     = isset($_POST['t']) ? (int) $_POST['t'] : 0;
        $sig    = isset($_POST['sig']) ? (string) $_POST['sig'] : '';
        if ($apikey === '' || $ts <= 0 || $sig === '' || abs(time() - $ts) > 60) {
            http_response_code(401);
            exit('auth');
        }
        $expected = hash_hmac('sha256', 'wpc_v2_pull_drain.' . $ts, $apikey);
        if (!hash_equals($expected, $sig)) {
            http_response_code(401);
            exit('sig');
        }
        if (function_exists('wpc_cmd_census')) { wpc_cmd_census(wpc_cmd_door(), 'self-hmac'); }


        $wpc_loop_src = (isset($_POST['src']) && in_array((string) $_POST['src'], ['fire', 'inline'], true)) ? (string) $_POST['src'] : 'ext';
        if ($wpc_loop_src === 'fire') {
            wpc_v2_pull_loopback_arrived();
        }

        if (wpc_v2_pull_backoff_until() > time()) {
            error_log('[WPC PullDrain] breaker backoff active — idle exit');
            wpc_v2_pull_state_note('loop', ['reason' => 'backoff', 'src' => $wpc_loop_src, 'polls' => 0, 'queued' => 0, 'wall_ms' => (int) round((microtime(true) - $handler_t0) * 1000), 'until' => (int) wpc_v2_pull_backoff_until()]);
            return wpc_v2_pull_loop_end('backoff');
        }


        wpc_v2_pull_state_note('loopstart', [
            'reason' => 'started',
            'src'    => $wpc_loop_src,
            'ua'     => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 40) : '',
        ]);

        // Close client connection immediately — work runs in background.
        if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) {
            http_response_code(200);
            echo 'queued';
            wpc_finish_request();
        }
        // For non-FPM hosts, ignore_user_abort lets us continue past client close.
        @ignore_user_abort(true);
        @set_time_limit(60);


        set_transient('wpc_v2_drain_worker_started', time(), 90);


        wp_cache_delete('wpc_v2_drain_alive_until_ms', 'options');
        $arm_now_ms = (int) (microtime(true) * 1000);
        if ((int) get_option('wpc_v2_drain_alive_until_ms', 0) < $arm_now_ms + 5000) {
            update_option('wpc_v2_drain_alive_until_ms', $arm_now_ms + 45000, false);
        }


        $wake_items_raw = isset($_POST['items']) ? wp_unslash((string) $_POST['items']) : '';
        // Guard the raw length before decoding + clamp the count (mirror the
        // send-side cap) so a bloated sender can't force an unbounded decode.
        $wake_decoded   = ($wake_items_raw !== '' && strlen($wake_items_raw) <= 65536) ? json_decode($wake_items_raw, true) : null;
        $wake_expect    = is_array($wake_decoded) ? min(count($wake_decoded), 50) : 0;


        $wake_ingested  = 0;

        $started        = microtime(true);
        $polls          = 0;
        $total_queued   = 0;


        $iter_budget_s  = (!empty($GLOBALS['wpc_pull_loop_inline']) && !empty($GLOBALS['wpc_pull_loop_budget_s'])) ? min(25.0, (float) $GLOBALS['wpc_pull_loop_budget_s']) : 25.0;
        $tick_reason    = '';
        $failed_ticks   = 0;
        $loop_exit      = function ($reason, array $extra = []) use (&$polls, &$total_queued, &$tick_reason, $handler_t0) {
            wpc_v2_pull_state_note('loop', array_merge([
                'reason'  => $reason,
                'polls'   => $polls,
                'queued'  => $total_queued,
                'wall_ms' => (int) round((microtime(true) - $handler_t0) * 1000),
                'tick'    => $tick_reason,
            ], $extra));
        };

        while ((microtime(true) - $started) < $iter_budget_s) {
            $now_ms = (int) (microtime(true) * 1000);


            wp_cache_delete('wpc_v2_drain_alive_until_ms', 'options');
            $deadline_ms = (int) get_option('wpc_v2_drain_alive_until_ms', 0);
            if ($deadline_ms > 0 && $now_ms >= $deadline_ms) {
                // Deadline reached — exit clean, no self-chain.
                error_log(sprintf(
                    '[WPC PullDrain] deadline_reached iter=%d queued_total=%d wall_ms=%d',
                    $polls, $total_queued, (int) round((microtime(true) - $started) * 1000)
                ));
                delete_transient('wpc_v2_drain_running');
                $loop_exit('deadline_reached');
                return wpc_v2_pull_loop_end();
            }

            $polls++;

            // Honor bulk STOP (hard) — stand down and clear the deadline so
            // nothing re-fires.
            if (get_transient('wpc_bulk_stop_signal')) {
                error_log('[WPC PullDrain] stop_signal — standing down (bulk stopped)');
                delete_option('wpc_v2_drain_alive_until_ms');
                delete_transient('wpc_v2_drain_running');
                $loop_exit('stop_signal');
                return wpc_v2_pull_loop_end();
            }

            $restoring = wpc_v2_active_restore_count();
            // Yield FPM workers to an active restore (soft): a throttle cap

            // Defer the drain entirely while a restore runs, but BUMP the deadline
            // +60s so the pipeline resumes once restore clears (the next tick re-fires).
            if ($restoring > 0) {
                update_option('wpc_v2_drain_alive_until_ms', (int) (microtime(true) * 1000) + 60000, false);
                error_log(sprintf('[WPC PullDrain] yield_to_restore restoring=%d queued_total=%d — defer (deadline bumped)', $restoring, $total_queued));
                delete_transient('wpc_v2_drain_running');
                $loop_exit('yield_to_restore', ['restoring' => (int) $restoring]);
                return wpc_v2_pull_loop_end();
            }
            // v7.21.363 — the box belongs to the visitor too. .360 sheds the kick lane
            // under pressure; this lane was never gated and held a worker 26-29s with
            // 20-34 outbound calls while load1 sat at 30 (rosariospadaro, bulk media run).
            // Yield exactly the way a restore does — bump the deadline so the bulk run
            // RESUMES when the box cools. Deferred, never dropped. Checked every
            // iteration, so a drain that starts cool and heats up still lets go.
            if (apply_filters('wpc_drain_pressure_gate', true)
                && function_exists('wpc_under_pressure') && wpc_under_pressure()) {
                update_option('wpc_v2_drain_alive_until_ms', (int) (microtime(true) * 1000) + 60000, false);
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('drain-pressure-yield', '', '', ['iter' => $polls, 'queued' => $total_queued]);
                }
                error_log(sprintf('[WPC PullDrain] yield_to_pressure iter=%d queued_total=%d — defer (deadline bumped)', $polls, $total_queued));
                delete_transient('wpc_v2_drain_running');
                $loop_exit('yield_to_pressure');
                return wpc_v2_pull_loop_end();
            }
            $wait_ms   = 3000;

            $tick = wpc_v2_pull_manifest_tick(100, $wait_ms);


            $tick_reason = isset($tick['reason']) ? (string) $tick['reason'] : '';
            if ($tick_reason === 'rate_limited') {
                $retry_after = isset($tick['retry_after']) ? (int) $tick['retry_after'] : 60;
                error_log(sprintf(
                    '[WPC PullDrain] rate_limited_exit iter=%d queued_total=%d retry_after=%ds',
                    $polls, $total_queued, $retry_after
                ));


                set_transient('wpc_v2_pull_cooloff', time(), max(10, $retry_after));
                delete_transient('wpc_v2_drain_running');
                $loop_exit('rate_limited', ['retry_after' => $retry_after]);
                return wpc_v2_pull_loop_end();
            }
            if (!empty($tick['ok'])) {
                $failed_ticks = 0;
            } elseif ($tick_reason !== 'restore_active_yield') {
                $failed_ticks++;
                if ($failed_ticks >= 3) {
                    error_log(sprintf(
                        '[WPC PullDrain] fetch_failed_exit iter=%d fails=%d last=%s queued_total=%d',
                        $polls, $failed_ticks, $tick_reason, $total_queued
                    ));
                    delete_transient('wpc_v2_drain_running');
                    wpc_v2_pull_note_progress((int) ($total_queued + $wake_ingested), true);
                    $loop_exit('fetch_failed', ['fails' => $failed_ticks, 'last' => $tick_reason]);
                    return wpc_v2_pull_loop_end();
                }
            }
            $queued_this = isset($tick['queued']) ? (int) $tick['queued'] : 0;
            $total_queued += $queued_this;


            $wake_ingested += isset($tick['lazycdn_ingested']) ? (int) $tick['lazycdn_ingested'] : 0;

            if ($queued_this > 0) {
                // Variants landed — extend deadline 30s from now.
                $new_deadline = $now_ms + 30000;
                if ($new_deadline > $deadline_ms) {
                    update_option('wpc_v2_drain_alive_until_ms', $new_deadline, false);
                }
                if (function_exists('wpc_v2_journal_drain_run')) {
                    $drain_cap = ($restoring > 0) ? 0.5 : 1.5;
                    wpc_v2_journal_drain_run($drain_cap);
                }
            } else {


                $still_owe_wake_items = ($wake_expect > 0 && $wake_ingested < $wake_expect);


                if ((int) get_transient('wpc_v2_redrain_pending') > 0) {
                    delete_transient('wpc_v2_redrain_pending');
                    error_log('[WPC PullDrain] redrain_pending_continue — wake arrived mid-drain; running another pass');
                    set_transient('wpc_v2_drain_running', time(), 15);
                    continue;
                }
                if (!wpc_v2_pull_drain_needs_continuation() && !$still_owe_wake_items) {
                    error_log(sprintf(
                        '[WPC PullDrain] idle_fast_exit iter=%d queued_total=%d wall_ms=%d — freeing worker (no pending work)',
                        $polls, $total_queued, (int) round((microtime(true) - $started) * 1000)
                    ));


                    delete_option('wpc_v2_drain_alive_until_ms');
                    delete_transient('wpc_v2_drain_running');
                    $loop_exit('idle_exit');
                    return wpc_v2_pull_loop_end();
                }
            }

            // Refresh running marker each iteration (15s TTL).
            set_transient('wpc_v2_drain_running', time(), 15);
        }


        if ($wake_expect > 0 && $wake_ingested < $wake_expect) {
            error_log(sprintf('[WPC PullDrain] wake_items_incomplete expect=%d ingested=%d', $wake_expect, $wake_ingested));
        }
        $has_work = ($total_queued > 0) || wpc_v2_pull_drain_needs_continuation()


            || ((int) get_transient('wpc_v2_redrain_pending') > 0);
        error_log(sprintf(
            '[WPC PullDrain] iter_budget_hit iter=%d queued_total=%d wall_ms=%d — %s',
            $polls, $total_queued, (int) round((microtime(true) - $started) * 1000),
            $has_work ? 'self-chain' : 'idle_exit'
        ));
        delete_transient('wpc_v2_drain_running');


        wpc_v2_pull_note_progress((int) ($total_queued + $wake_ingested), (bool) $has_work);
        $chained = $has_work && wpc_v2_pull_backoff_until() <= time() && wpc_v2_pull_loopback() !== 'blocked';
        $loop_exit($has_work ? ($chained ? 'budget_self_chain' : (wpc_v2_pull_loopback() === 'blocked' ? 'budget_loopback_blocked' : 'budget_breaker_held')) : 'budget_idle');
        if ($chained) {
            wpc_v2_pull_drain_fire();
        }
        return wpc_v2_pull_loop_end();
    }
}


if (!function_exists('wpc_v2_active_restore_count')) {
    function wpc_v2_active_restore_count()
    {


        wp_cache_delete('wps_ic_bulk_process', 'options');
        $bp = get_option('wps_ic_bulk_process');
        if (is_array($bp) && isset($bp['status']) && $bp['status'] === 'restoring') {
            return 1;
        }
        return 0;
    }
}


if (!function_exists('wpc_v2_pending_live_count')) {
    /**
     * v7.10.834 — csuithoorn: the drain self-chained every ~5 minutes on queued_total=0 for
     * days, 27% of the site's own traffic. Root cause: the pending checks did a raw LIKE on
     * _transient_wpc_v2_pending_% rows, and EXPIRED transients keep their rows until a keyed
     * fetch garbage-collects them — a graveyard from one failed-connectivity window reads as
     * "work pending" forever. This validates each candidate through get_transient (which GCs
     * the corpse as a side effect), bounded at 8 rows per call.
     */
    function wpc_v2_pending_live_count($cap = 8)
    {
        global $wpdb;
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT %d",
            $wpdb->esc_like('_transient_wpc_v2_pending_') . '%', max(1, (int) $cap)
        ));
        $live = 0;
        foreach ((array) $rows as $row) {
            $key = substr((string) $row, strlen('_transient_'));
            if ($key !== '' && get_transient($key) !== false) {
                $live++;
            }
        }
        return $live;
    }
}

if (!function_exists('wpc_v2_pull_drain_needs_continuation')) {
    function wpc_v2_pull_drain_needs_continuation()
    {
        global $wpdb;
        if (wpc_v2_pending_live_count(8) > 0) {
            return true;
        }
        // ic_compressing meta has no expiry — a crashed bulk leaves it forever. Only trust it
        // while the bulk machinery itself says a run is active; a stale marker alone must not
        // keep the drain alive (same forever-true class as the expired transients).
        wp_cache_delete('wps_ic_bulk_process', 'options');
        $bulk_process = get_option('wps_ic_bulk_process');
        $bulk_active = is_array($bulk_process) && isset($bulk_process['status'])
            && in_array((string) $bulk_process['status'], ['queueing', 'optimizing', 'restoring'], true);
        if (!$bulk_active) {
            return false;
        }
        $active = $wpdb->get_var(
            "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key='ic_compressing' "
            . "AND (meta_value LIKE '%queueing%' OR meta_value LIKE '%optimizing%') LIMIT 1"
        );
        return (bool) $active;
    }
}


if (!function_exists('wpc_v2_pull_drain_pending_anywhere')) {
    function wpc_v2_pull_drain_pending_anywhere()
    {
        return wpc_v2_pending_live_count(8) > 0;
    }
}


if (!function_exists('wpc_v2_pull_kept_original_key')) {
    /** The identity one manifest entry is kept and acked under: its sha256, its image id as the service keys it, its size label and its lower-cased format. */
    function wpc_v2_pull_kept_original_key($entry)
    {
        $entry = is_array($entry) ? $entry : [];
        return (isset($entry['sha256']) ? (string) $entry['sha256'] : '')
            . '|' . (isset($entry['imageID']) ? wpc_v2_service_image_id($entry['imageID']) : 0)
            . '|' . (isset($entry['sizeLabel']) ? (string) $entry['sizeLabel'] : '')
            . '|' . (isset($entry['format']) ? strtolower((string) $entry['format']) : '');
    }
}

if (!function_exists('wpc_v2_pull_kept_original_ack')) {
    /** The fields a manifest ack element adds when this entry was kept as the site's own original: the reason and the levels it was stored with in this request; [] when it was not kept. */
    function wpc_v2_pull_kept_original_ack($entry)
    {
        $key = wpc_v2_pull_kept_original_key($entry);
        if (empty($GLOBALS['wpc_kept_original_by_entry'][$key]['ref'])) {
            return [];
        }
        $levels = $GLOBALS['wpc_kept_original_by_entry'][$key];
        unset($levels['ref']);
        return ['reason' => 'kept_original'] + $levels;
    }
}

if (!function_exists('wpc_v2_pull_manifest_tick')) {
    function wpc_v2_pull_manifest_tick($limit = 100, $wait_ms = 0)
    {
        $GLOBALS['wpc_kept_original_by_entry'] = [];
        if (!wpc_v2_pull_enabled()) {
            wpc_v2_pull_state_note('tick', ['reason' => 'flag_off']);
            return ['ok' => false, 'reason' => 'flag_off'];
        }

        // Honor bulk STOP (hard): don't fetch/queue/drain after Stop.
        if (get_transient('wpc_bulk_stop_signal')) {
            wpc_v2_pull_state_note('tick', ['reason' => 'bulk_stopped']);
            return ['ok' => false, 'reason' => 'bulk_stopped'];
        }
        // Yield to an active restore (soft): skip the FPM-heavy fetch+
        // drain while a restore runs, but keep the deadline alive so the pipeline

        if (wpc_v2_active_restore_count() > 0) {
            update_option('wpc_v2_drain_alive_until_ms', (int) (microtime(true) * 1000) + 60000, false);
            wpc_v2_pull_state_note('tick', ['reason' => 'restore_active_yield']);
            return ['ok' => false, 'reason' => 'restore_active_yield'];
        }

        $started = microtime(true);
        $since   = wpc_v2_pull_get_cursor();

        $fetch = wpc_v2_pull_manifest_fetch($since, $limit, $wait_ms);


        $t_fetch_ms = (int) round((microtime(true) - $started) * 1000);
        if (empty($fetch['ok'])) {
            // Forward retry_after so the drain loop can set
            // its cool-off lock with the right TTL.
            $ret = [
                'ok'      => false,
                'reason'  => isset($fetch['error']) ? $fetch['error'] : 'fetch_failed',
                'wall_ms' => (int) round((microtime(true) - $started) * 1000),
            ];
            if (isset($fetch['retry_after'])) {
                $ret['retry_after'] = (int) $fetch['retry_after'];
            }
            wpc_v2_pull_state_note('tick', ['reason' => (string) $ret['reason'], 'wall_ms' => (int) $ret['wall_ms'], 'fetch_ms' => $t_fetch_ms]);
            return $ret;
        }

        $variants = $fetch['variants'];
        if (empty($variants)) {

            // Prevents re-asking the same range every tick when nothing is new.
            if (!empty($fetch['cursor_high_water_ms'])) {
                wpc_v2_pull_set_cursor((int) $fetch['cursor_high_water_ms']);
            }
            $empty_wall_ms = (int) round((microtime(true) - $started) * 1000);
            wpc_v2_pull_state_note('tick', ['reason' => 'empty', 'wall_ms' => $empty_wall_ms, 'fetch_ms' => $t_fetch_ms]);
            return [
                'ok'      => true,
                'queued'  => 0,
                'pages'   => (int) $fetch['pages_fetched'],
                'wall_ms' => $empty_wall_ms,
            ];
        }

        $t_q0  = microtime(true);
        $queue = wpc_v2_pull_manifest_queue_for_drain($variants);
        $t_queue_ms = (int) round((microtime(true) - $t_q0) * 1000);


        if (!empty($fetch['cursor_high_water_ms'])) {
            $cursor_to  = (int) $fetch['cursor_high_water_ms'];
            $min_failed = (int) ($queue['min_failed_completed_ms'] ?? 0);
            if ($min_failed > 0 && ($min_failed - 1) < $cursor_to) {
                $cursor_to = $min_failed - 1;
            }
            wpc_v2_pull_set_cursor($cursor_to);
        }

        // Ack every variant we attempted (queued OR dedup-skipped).


        $lazycdn_ack_set = [];
        if (isset($queue['lazycdn_acked_keys']) && is_array($queue['lazycdn_acked_keys'])) {
            foreach ($queue['lazycdn_acked_keys'] as $s) {
                $lazycdn_ack_set[(string) $s] = true;
            }
        }
        // Journal-write-failure exclude set. Entries that failed


        $journal_failed_set = [];
        if (isset($queue['journal_failed_keys']) && is_array($queue['journal_failed_keys'])) {
            foreach ($queue['journal_failed_keys'] as $s) {
                $journal_failed_set[(string) $s] = true;
            }
        }
        $refused_set = [];
        if (function_exists('wpc_v2_ack_landed_only') && wpc_v2_ack_landed_only() && isset($queue['refused_keys']) && is_array($queue['refused_keys'])) {
            foreach ($queue['refused_keys'] as $s) {
                $refused_set[(string) $s] = true;
            }
        }
        $acks = [];
        foreach ($variants as $v) {
            if (!is_array($v) || empty($v['sha256'])) continue;
            $sha = (string) $v['sha256'];
            $ack_key = wpc_v2_pull_kept_original_key($v);
            if (isset($refused_set[$ack_key])) continue;
            // Check three shapes (see queue_for_drain comment for details).
            $is_lazycdn_entry = (isset($v['source']) && $v['source'] === 'lazycdn')
                             || (isset($v['tags']['source']) && $v['tags']['source'] === 'lazycdn')
                             || (isset($v['imageID']) && is_string($v['imageID']) && strpos($v['imageID'], 'lazycdn') === 0);
            if ($is_lazycdn_entry) {
                // Only ack if ingest succeeded
                if (!isset($lazycdn_ack_set[$ack_key])) continue;


                $acks[] = [
                    'imageID'   => isset($v['imageID']) ? wpc_v2_service_image_id($v['imageID']) : 0,
                    'sizeLabel' => isset($v['sizeLabel']) ? (string) $v['sizeLabel'] : '',
                    'format'    => isset($v['format'])    ? (string) $v['format']    : '',
                    'sha256'    => $sha,
                ] + wpc_v2_pull_kept_original_ack($v);
                continue;
            }
            // Standard (non-lazy_cdn) ack path
            if (empty($v['imageID'])) continue;

            // 8d manifest TTL gives plenty of retry window.
            if (isset($journal_failed_set[$ack_key])) continue;
            $acks[] = [
                'imageID'   => wpc_v2_service_image_id($v['imageID']),
                'sizeLabel' => isset($v['sizeLabel']) ? (string) $v['sizeLabel'] : '',
                'format'    => isset($v['format'])    ? (string) $v['format']    : '',
                'sha256'    => $sha,
            ] + wpc_v2_pull_kept_original_ack($v);
        }
        $failed_entries = isset($queue['failed_entries197']) && is_array($queue['failed_entries197'])
            ? $queue['failed_entries197'] : [];
        $rejected_all = (count($variants) > 0
            && (int) $queue['skipped_invalid'] === count($variants)
            && (int) $queue['queued'] === 0
            && (int) ($queue['lazycdn_ingested'] ?? 0) === 0);
        if ($rejected_all && count($failed_entries) < 50) {
            $failed_entries[] = ['imageID' => '', 'sizeLabel' => '', 'format' => '', 'reason' => 'all_variants_rejected_cursor_advanced'];
        }
        $ack_receipt = [
            'seen'     => count($variants),
            'ingested' => (int) $queue['queued'] + (int) ($queue['lazycdn_ingested'] ?? 0),
            'failed'   => $failed_entries,
        ];
        $t_a0 = microtime(true);
        if ((!empty($acks) || !empty($failed_entries)) && function_exists('wpc_v2_pull_manifest_ack')) {
            wpc_v2_pull_manifest_ack($acks, $ack_receipt);
        }
        $t_ack_ms = (int) round((microtime(true) - $t_a0) * 1000);

        // Kick the drain. Fast loopback so this AJAX returns immediately.
        if ($queue['queued'] > 0 && function_exists('wpc_v2_journal_fire_loopback_fast')) {
            wpc_v2_journal_fire_loopback_fast();
        }


        $lazycdn_ingested = (int) ($queue['lazycdn_ingested'] ?? 0);
        $lazycdn_failed   = (int) ($queue['lazycdn_failed']   ?? 0);

        error_log(sprintf(
            '[WPC PullManifest] tick since=%d high=%d pages=%d variants=%d queued=%d skip_dedup=%d skip_invalid=%d lazycdn_ingested=%d lazycdn_failed=%d images=%d wall_ms=%d fetch_ms=%d queue_ms=%d ack_ms=%d',
            $since,
            (int) $fetch['cursor_high_water_ms'],
            (int) $fetch['pages_fetched'],
            count($variants),
            (int) $queue['queued'],
            (int) $queue['skipped_dedup'],
            (int) $queue['skipped_invalid'],
            $lazycdn_ingested,
            $lazycdn_failed,
            count($queue['imageIDs']),
            (int) round((microtime(true) - $started) * 1000),
            $t_fetch_ms,
            $t_queue_ms,
            $t_ack_ms
        ));


        $total_variants = count($variants);
        if ($total_variants > 0
            && (int) $queue['skipped_invalid'] === $total_variants
            && (int) $queue['queued'] === 0
            && $lazycdn_ingested === 0) {
            error_log(sprintf(
                '[WPC PullManifest] WARNING all_variants_rejected since=%d high=%d variants=%d — cursor advanced past entries that 100%% failed validation; orch 7d TTL backstops re-delivery but this is the silent-skip case',
                $since,
                (int) $fetch['cursor_high_water_ms'],
                $total_variants
            ));
        }

        return [
            'ok'              => true,
            'queued'          => (int) $queue['queued'],
            'skipped_dedup'   => (int) $queue['skipped_dedup'],
            'skipped_invalid' => (int) $queue['skipped_invalid'],
            'lazycdn_ingested' => $lazycdn_ingested,
            'lazycdn_failed'   => $lazycdn_failed,
            'imageIDs'        => $queue['imageIDs'],
            'pages'           => (int) $fetch['pages_fetched'],
            'cursor'          => (int) $fetch['cursor_high_water_ms'],
            'wall_ms'         => (int) round((microtime(true) - $started) * 1000),
        ];
    }
}


if (!function_exists('wpc_v2_status_watch_add')) {
    /**
     * Put an image on the status watch: the service still owes it the variants its Phase A
     * answer left pending. The watch is [imageID => time added]; only the status poll reads it
     * and removes entries from it.
     */
    function wpc_v2_status_watch_add($imageID)
    {
        $imageID = (int) $imageID;
        if ($imageID <= 0) return;
        $watch = get_option('wpc_v2_status_watch', []);
        if (!is_array($watch)) $watch = [];
        $watch[$imageID] = time();
        // Bounded: a site whose cron stopped must not grow the row without end. The oldest go
        // first; their pending state has expired with the service's job state by then.
        if (count($watch) > 500) {
            asort($watch);
            $watch = array_slice($watch, -500, null, true);
        }
        update_option('wpc_v2_status_watch', $watch, false);
    }
}

if (!function_exists('wpc_v2_status_poll')) {
    /**
     * The cron's first step: ask the service for the state of every watched image whose Phase B
     * is still pending after a minute, and land what it answers delivered.
     *
     * Rule: a variant the service marks delivered is landed from the file its delivery wrote,
     * through the variant-set owner, with the receipt image-recovered {id, via:status}. Observed
     * failure: the callback answered 2xx (bytes on disk, journaled) and the worker died before
     * the merge, so the image showed "Optimizing" until its pending state expired while the
     * service had finished. A delivered variant whose bytes are not on this site is left to the
     * manifest pull, the one fetch path. A variant the service failed for good leaves the pending
     * list; an expired job (410) clears the pending state.
     *
     * @return array{polled:int, recovered:int}
     */
    function wpc_v2_status_poll()
    {
        $out = ['polled' => 0, 'recovered' => 0];
        $watch = get_option('wpc_v2_status_watch', []);
        if (!is_array($watch) || empty($watch)) return $out;
        $now = time();
        $cap = (int) apply_filters('wpc_v2_status_poll_max', 20);
        $client = null;
        foreach ($watch as $imageID => $since) {
            $imageID = (int) $imageID;
            $pending = get_transient('wpc_v2_pending_' . $imageID);
            if (!is_array($pending) || empty($pending['pending'])) {
                // The callbacks landed everything, or the pending state expired: nothing is owed.
                unset($watch[$imageID]);
                continue;
            }
            if ($now - (int) $since < 60) continue;
            $jobId = isset($pending['jobId']) ? (string) $pending['jobId'] : '';
            if ($jobId === '') {
                // The service answers 400 without a jobId: there is nothing to ask.
                unset($watch[$imageID]);
                continue;
            }
            if ($out['polled'] >= $cap) break;
            if ($client === null) {
                $apikey = function_exists('wpc_v2_get_apikey') ? (string) wpc_v2_get_apikey() : '';
                $orch = function_exists('wpc_v2_orchestrator_url') ? (string) wpc_v2_orchestrator_url() : '';
                if ($apikey === '' || $orch === '' || !class_exists('WPS_LocalV2')) {
                    wpc_cache_first_log('image-status-poll-skipped', '', '', ['reason' => $apikey === '' ? 'no-apikey' : 'no-client']);
                    break;
                }
                $client = new WPS_LocalV2($apikey, $orch);
            }
            $out['polled']++;
            $st = $client->get_status($imageID, $jobId);
            if (empty($st['ok'])) {
                if (($st['error'] ?? '') === 'gc_expired') {
                    delete_transient('wpc_v2_pending_' . $imageID);
                    unset($watch[$imageID]);
                }
                // 403 apikey_mismatch: the job was sent under another key and this key will never
                // read it; asking every tick until the pending state expires only fills the log.
                // The callbacks and the manifest still land whatever the service delivers.
                if (($st['error'] ?? '') === 'apikey_mismatch') {
                    unset($watch[$imageID]);
                }
                wpc_cache_first_log('image-status-poll-failed', '', '', ['id' => $imageID, 'error' => (string) ($st['error'] ?? ''), 'http' => (int) ($st['http_code'] ?? 0)]);
                continue;
            }
            $out['recovered'] += wpc_v2_status_land($imageID, (array) $st['parsed']);
            $left = get_transient('wpc_v2_pending_' . $imageID);
            if (!is_array($left) || empty($left['pending'])) {
                unset($watch[$imageID]);
            }
        }
        update_option('wpc_v2_status_watch', $watch, false);
        return $out;
    }
}

if (!function_exists('wpc_v2_status_land')) {
    /** Lands one status answer (see wpc_v2_status_poll); answers how many variants it recorded. */
    function wpc_v2_status_land($imageID, array $answer)
    {
        $imageID = (int) $imageID;
        $parent = get_attached_file($imageID);
        if (!$parent || !class_exists('wps_ic_image_variants')) return 0;
        $set = wps_ic_image_variants::get($imageID);
        $up = wp_get_upload_dir();
        $basedir = rtrim((string) ($up['basedir'] ?? ''), '/\\');
        $baseurl = rtrim((string) ($up['baseurl'] ?? ''), '/');
        $entries = [];
        $settled = [];
        // Rule: an answer this function cannot read says so. Observed: an unreadable shape landed
        // nothing, logged nothing, and the image was polled again every tick until the job
        // expired (review 2026-09-26, finding 7).
        // The contract (OPTIMIZE_V2_CONTRACT.md, status poll) names the file of every delivered
        // entry; the deployed service (v3.24.141, read 2026-09-27) answers `filename: null` for a
        // variant it delivered inline or by mirror. This site does not guess the name: such an
        // entry is reported here, and the gap is the service's to close (ticket 12006,
        // finde-online.de: every entry of 10 images skipped as `answer-shape`).
        $unreadable = 0;
        if (!isset($answer['delivered']) || !is_array($answer['delivered'])) {
            $unreadable = 1;
        }
        foreach ((array) ($answer['delivered'] ?? []) as $v) {
            if (!is_array($v)) {
                $unreadable++;
                continue;
            }
            $size = (string) ($v['sizeLabel'] ?? '');
            $format = strtolower((string) ($v['format'] ?? ''));
            $file = basename((string) ($v['filename'] ?? ''));
            // Rule: a delivered entry the service settled without bytes (`status: no_improvement`,
            // `bumped: source_already_optimal`, its size floor) is recorded as no improvement and
            // leaves the pending list. Observed: its `filename` names a file the service never
            // sent, so the entry was looked for on disk, never found, and the image stayed
            // "Optimizing" and was polled every tick until its pending state expired
            // (orchestrator v3.24.143 (I), lib/statusAnswer.js bucketVariants).
            if ($size !== '' && $format !== '' && (($v['status'] ?? '') === 'no_improvement' || ($v['bumped'] ?? '') === 'source_already_optimal')) {
                if (empty($set[wpc_v2_variant_key($size, $format)]['size'])) {
                    wpc_v2_record_no_improvement($imageID, $size, $format, (string) ($v['bumped'] ?? 'source_already_optimal'), []);
                }
                $settled[] = [$size, $format];
                continue;
            }
            // Delivered through the pull manifest (`via: pull_manifest`): the manifest drain
            // fetches and lands it; an entry that does not name its file is not unreadable.
            if ($size !== '' && $format !== '' && $file === '' && ($v['via'] ?? '') === 'pull_manifest') {
                continue;
            }
            if ($size === '' || $format === '' || $file === '') {
                $unreadable++;
                continue;
            }
            $key = wpc_v2_variant_key($size, $format);
            if (!empty($set[$key]['size'])) {
                // A callback landed it; only its pending entry was left behind.
                $settled[] = [$size, $format];
                continue;
            }
            $path = dirname($parent) . '/' . $file;
            if (!wpc_v2_is_dest_ext_allowed($path) || !is_file($path) || (int) filesize($path) <= 0) continue;
            // A jpeg/png variant replaces the WordPress file of that name: the file on disk cannot
            // tell a landed variant from the original, so it is left to the manifest pull.
            if (function_exists('wpc_v2_variant_disk_rival') && wpc_v2_variant_disk_rival($path) === $path) continue;
            $raw = (string) file_get_contents($path);
            if (!wpc_v2_inbound_image_ok($raw, $format, $imageID, 'status')) continue;
            // Through the one writer, so a variant no smaller than the WordPress file of that size
            // is settled as no improvement (variant-larger-refused) instead of recorded.
            $stored = wpc_v2_store_bytes($raw, $path, ['variant' => ['id' => $imageID, 'size' => $size, 'fmt' => $format, 'src' => 'status', 'job' => (string) ($answer['jobId'] ?? '')]]);
            if (empty($stored['ok'])) continue;
            $entry = [
                'size'          => strlen($raw),
                'url'           => $baseurl . '/' . ltrim(str_replace($basedir, '', $path), '/\\'),
                'local'         => true,
                'skipped'       => false,
                'phase_b_v2'    => true,
                'recovered_via' => 'status',
            ];
            if (isset($v['kb'])) $entry['kb_reported'] = (float) $v['kb'];
            if (isset($v['butter'])) $entry['butter'] = (float) $v['butter'];
            $entries[$key] = $entry;
            $settled[] = [$size, $format];
        }
        foreach ((array) ($answer['failed'] ?? []) as $v) {
            if (is_array($v) && empty($v['willRetry']) && !empty($v['sizeLabel'])) {
                $settled[] = [(string) $v['sizeLabel'], strtolower((string) ($v['format'] ?? ''))];
            }
        }
        if ($unreadable > 0) {
            wpc_cache_first_log('image-recover-skipped', '', '', ['id' => $imageID, 'reason' => 'answer-shape', 'keys' => implode(',', array_slice(array_map('strval', array_keys($answer)), 0, 12)), 'n' => $unreadable]);
        }
        if (!empty($entries)) {
            wps_ic_image_variants::record($imageID, $entries, 'status');
            wpc_cache_first_log('image-recovered', '', '', ['id' => $imageID, 'via' => 'status', 'n' => count($entries)]);
        }
        foreach ($settled as $k) {
            wpc_v2_remove_pending($imageID, $k[0], $k[1]);
        }
        return count($entries);
    }
}


if (!function_exists('wpc_v2_pull_loopback')) {
    /**
     * Whether the site's own loopback delivers the drain: 'blocked' after two dispatched fires that never
     * reached the handler, 'ok' once one did, 'unknown' before either.
     */
    function wpc_v2_pull_loopback()
    {
        $st = wpc_v2_pull_state();
        $r  = isset($st['loopback']['reason']) ? (string) $st['loopback']['reason'] : '';
        return $r === 'blocked' ? 'blocked' : ($r === 'ok' ? 'ok' : 'unknown');
    }
}

if (!function_exists('wpc_v2_pull_loopback_arrived')) {
    /** A fire reached the handler: the loopback works, so any block or miss count is cleared. */
    function wpc_v2_pull_loopback_arrived()
    {
        $st = wpc_v2_pull_state();
        if (isset($st['loopback']['reason']) && (string) $st['loopback']['reason'] === 'ok') {
            return;
        }
        wpc_v2_pull_state_note('loopback', ['reason' => 'ok', 'misses' => 0, 'miss_t' => 0]);
    }
}

if (!function_exists('wpc_v2_pull_loopback_assess')) {
    /**
     * Counts the last dispatched fire as a miss when no handler start followed it; the second miss in a
     * row records the loopback as blocked (since = when), a handler start after the fire clears it.
     */
    function wpc_v2_pull_loopback_assess()
    {
        $st = wpc_v2_pull_state();
        if (empty($st['fire']['dispatched']) || empty($st['fire']['t'])) {
            return;
        }
        $ft = (int) $st['fire']['t'];
        if (time() - $ft < 20) {
            return;
        }
        $arrival = max(
            (isset($st['loopstart']['src']) && (string) $st['loopstart']['src'] === 'fire' && isset($st['loopstart']['t'])) ? (int) $st['loopstart']['t'] : 0,
            (isset($st['loop']['src']) && (string) $st['loop']['src'] === 'fire' && isset($st['loop']['t'])) ? (int) $st['loop']['t'] : 0
        );
        if ($arrival >= $ft) {
            wpc_v2_pull_loopback_arrived();
            return;
        }
        $lb = isset($st['loopback']) && is_array($st['loopback']) ? $st['loopback'] : [];
        if (isset($lb['miss_t']) && (int) $lb['miss_t'] === $ft) {
            return;
        }
        $misses  = (isset($lb['misses']) ? (int) $lb['misses'] : 0) + 1;
        $blocked = $misses >= 2;
        $since   = ($blocked && isset($lb['reason']) && (string) $lb['reason'] === 'blocked' && !empty($lb['since'])) ? (int) $lb['since'] : time();
        wpc_v2_pull_state_note('loopback', ['reason' => $blocked ? 'blocked' : 'miss', 'misses' => $misses, 'miss_t' => $ft, 'since' => $blocked ? $since : 0]);
    }
}

if (!function_exists('wpc_v2_pull_drain_inline')) {
    /**
     * One drain pass in this process, no socket: the drain loop body behind the drain lock, capped at
     * $budget_s seconds of loop. False when the pull is off, cooling off, or another drain holds the lock.
     */
    function wpc_v2_pull_drain_inline($src = 'cron', $budget_s = 12.0, $wake_items = [])
    {
        if (!function_exists('wpc_v2_pull_drain_loop_handler') || !wpc_v2_pull_enabled()) {
            return false;
        }
        if ((int) get_transient('wpc_v2_pull_cooloff') > 0) {
            wpc_v2_pull_state_note('inline', ['reason' => 'cooloff_active', 'src' => (string) $src]);
            return false;
        }
        if ((int) get_transient('wpc_v2_drain_running') > 0) {
            wpc_v2_pull_state_note('inline', ['reason' => 'lock_held', 'src' => (string) $src]);
            return false;
        }
        $apikey = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        if ($apikey === '') {
            return false;
        }
        set_transient('wpc_v2_drain_running', time(), 15);
        @ignore_user_abort(true);
        @set_time_limit(40);
        $was_post = $_POST;
        $_POST    = ['t' => (string) time(), 'src' => 'inline'];
        $_POST['sig'] = hash_hmac('sha256', 'wpc_v2_pull_drain.' . $_POST['t'], $apikey);
        if (!empty($wake_items)) {
            $_POST['items'] = wp_json_encode(array_slice(array_values($wake_items), 0, 50));
        }
        $GLOBALS['wpc_pull_loop_inline']   = true;
        $GLOBALS['wpc_pull_loop_budget_s'] = (float) $budget_s;
        wpc_v2_pull_state_note('inline', ['reason' => 'ran', 'src' => (string) $src]);
        try {
            wpc_v2_pull_drain_loop_handler();
        } finally {
            unset($GLOBALS['wpc_pull_loop_inline'], $GLOBALS['wpc_pull_loop_budget_s']);
            $_POST = $was_post;
            delete_transient('wpc_v2_drain_running');
        }
        return true;
    }
}

if (!function_exists('wpc_v2_pull_assist')) {
    /**
     * When the cron has not ticked for 15 minutes (or the loopback is blocked) and images are pending, a
     * report request or an admin heartbeat runs one inline drain pass after its response is released: at
     * most one per 60 s for the site, and only on a host that can release the response.
     */
    function wpc_v2_pull_assist($via)
    {
        $held = (int) get_option('wpc_v2_pull_assist_claim', 0);
        if (!function_exists('wpc_v2_pull_enabled') || !wpc_v2_pull_enabled() || ($held > 0 && time() - $held < 60)) {
            return false;
        }
        if (!apply_filters('wpc_szt_can_detach79', function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) {
            return false;
        }
        $st   = wpc_v2_pull_state();
        $tick = isset($st['cron']['t']) ? (int) $st['cron']['t'] : 0;
        if (wpc_v2_pull_loopback() !== 'blocked' && $tick > 0 && time() - $tick <= 15 * MINUTE_IN_SECONDS) {
            return false;
        }
        if (!wpc_v2_pull_drain_pending_anywhere()) {
            return false;
        }
        if (!function_exists('wpc_policy_claim') || !wpc_policy_claim('wpc_v2_pull_assist_claim', time(), 60)) {
            return false;
        }
        register_shutdown_function('wpc_v2_pull_assist_run', (string) $via);
        return true;
    }
}

if (!function_exists('wpc_v2_pull_assist_run')) {
    /** The shutdown half of the assist: releases the response, then drains once; nothing runs on a host that cannot release it. */
    function wpc_v2_pull_assist_run($via)
    {
        if (!function_exists('wpc_finish_request') || !wpc_finish_request()) {
            return;
        }
        wpc_v2_pull_state_note('assist', ['reason' => 'ran', 'via' => (string) $via]);
        wpc_v2_pull_drain_inline('assist', 12.0);
    }
}

if (function_exists('add_filter')) {
    add_filter('heartbeat_received', function ($response) {
        if (function_exists('current_user_can') && current_user_can('manage_options')) {
            wpc_v2_pull_assist('heartbeat');
        }
        return $response;
    }, 10, 1);
}

if (!function_exists('wpc_v2_pull_cron_run')) {
    /**
     * The 5-minute cron, the one scheduled drain: the status poll first, then the manifest
     * drain. The wake route is the service's push into the same drain; no visitor request
     * runs either.
     */
    function wpc_v2_pull_cron_run()
    {
        if (!function_exists('wpc_v2_pull_enabled')) {
            // Under DOING_CRON the v2 stack isn't bootstrapped — self-load it.
            if (defined('WPS_IC_DIR') && @is_file(WPS_IC_DIR . 'addons/v2/v2-bootstrap.php')) {
                include_once WPS_IC_DIR . 'addons/v2/v2-bootstrap.php';
            }
        }
        $wake_items = get_option('wpc_wake_pending_items', null);
        // Keep the service's declared limits cached (24 h; one GET a day, or every tick while the
        // probe fails): the dispatch's inline cap and the inbound body cap read that cache and
        // nothing else refreshes it.
        if (function_exists('wpc_probe_orchestrator_capabilities')) {
            wpc_probe_orchestrator_capabilities();
        }
        wpc_v2_status_poll();
        if (function_exists('wpc_v2_landed_flush')) {
            wpc_v2_landed_flush();
        }
        if (class_exists('wps_ic_ajax') && method_exists('wps_ic_ajax', 'wpc_bulk_restore_reap')) {
            wps_ic_ajax::wpc_bulk_restore_reap();
        }
        if (function_exists('wpc_bulk_process_active')) {
            wpc_bulk_process_active();
        }
        if (function_exists('wpc_dispatch_after_response_cron')) {
            wpc_dispatch_after_response_cron();
        }
        if (is_array($wake_items) && function_exists('wpc_v2_wake_prepare')) {
            wpc_v2_wake_prepare();
        }
        if (!function_exists('wpc_v2_pull_enabled') || !wpc_v2_pull_enabled()) {
            if (function_exists('wpc_v2_pull_state_note')) {
                wpc_v2_pull_state_note('cron', ['reason' => 'pull_disabled']);
            }
            if (is_array($wake_items)) {
                if (function_exists('wpc_v2_wake_failed')) {
                    wpc_v2_wake_failed('pull-disabled');
                }
                if (function_exists('wpc_v2_wake_note')) {
                    wpc_v2_wake_note('ok', ['dispatched' => false, 'reason' => 'pull_disabled', 'items' => count($wake_items)]);
                }
            }
            return;
        }
        if (function_exists('wpc_v2_pull_drain_fire')) {
            wpc_v2_pull_loopback_assess();
            if (wpc_v2_pull_loopback() === 'blocked') {
                $st_lb = wpc_v2_pull_state();
                if (time() - (isset($st_lb['loopback']['t']) ? (int) $st_lb['loopback']['t'] : 0) < HOUR_IN_SECONDS) {
                    wpc_v2_pull_state_note('cron', ['reason' => 'inline']);
                    $ran = wpc_v2_pull_drain_inline('cron', 12.0, is_array($wake_items) ? $wake_items : []);
                    if (is_array($wake_items) && function_exists('wpc_v2_wake_note')) {
                        wpc_v2_wake_note('ok', ['dispatched' => $ran, 'reason' => $ran ? 'inline' : 'no_inline', 'items' => count($wake_items)]);
                    }
                    return;
                }
            }
            wpc_v2_pull_state_note('cron', ['reason' => 'fired']);
            $start_t = microtime(true);
            $fired = wpc_v2_pull_drain_fire(is_array($wake_items) ? $wake_items : []);
            if (is_array($wake_items)) {
                $fire_reason = $fired ? 'dispatched' : 'no_fire';
                $wake_ps = wpc_v2_pull_state();
                if (isset($wake_ps['fire']['reason']) && (int) $wake_ps['fire']['t'] >= (int) $start_t) {
                    $fire_reason = (string) $wake_ps['fire']['reason'];
                }
                if (!$fired) {
                    wpc_v2_pull_drain_inline('cron', 12.0, $wake_items);
                }
                if (function_exists('wpc_v2_wake_note')) {
                    wpc_v2_wake_note('ok', ['dispatched' => $fired, 'reason' => $fire_reason, 'items' => count($wake_items)]);
                }
            }
        }
    }
}
add_action('wpc_v2_pull_cron', 'wpc_v2_pull_cron_run');
add_filter('cron_schedules', function ($schedules) {
    if (!isset($schedules['wpc_v2_5min'])) {
        $schedules['wpc_v2_5min'] = ['interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'Every 5 minutes (WPC v2)'];
    }
    return $schedules;
});
if (!function_exists('wpc_v2_pull_cron_ensure')) {
    /** Schedules the 5-minute wpc_v2_pull_cron event when none is queued (spread over the 5 minutes by the site's address). */
    function wpc_v2_pull_cron_ensure()
    {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_event') || wp_next_scheduled('wpc_v2_pull_cron')) {
            return;
        }
        $wpc_cron_jit = 0;
        if (function_exists('site_url')) {
            $wpc_cron_jit = (int) (hexdec(substr(md5((string) site_url()), 0, 6)) % 300);
        }
        wp_schedule_event(time() + 60 + $wpc_cron_jit, 'wpc_v2_5min', 'wpc_v2_pull_cron');
    }
}
if (!function_exists('wpc_v2_pull_cron_sync')) {
    /** Keeps the carrier scheduled for image pull, status watch, pending landed receipts, or DAR. */
    function wpc_v2_pull_cron_sync()
    {
        if (function_exists('wpc_dispatch_after_response_queue_removal')) {
            wpc_dispatch_after_response_queue_removal();
        }
        $wpc_status_watch = get_option('wpc_v2_status_watch', []);
        if ((!function_exists('wpc_v2_pull_enabled') || !wpc_v2_pull_enabled()) && empty($wpc_status_watch)
            && !(function_exists('wpc_v2_landed_pending') && wpc_v2_landed_pending())
            && !(function_exists('wpc_dispatch_after_response_on') && wpc_dispatch_after_response_on())) {
            if (function_exists('wp_next_scheduled') && wp_next_scheduled('wpc_v2_pull_cron')) {
                wp_clear_scheduled_hook('wpc_v2_pull_cron');
            }
            return;
        }
        wpc_v2_pull_cron_ensure();
    }
}
add_action('init', 'wpc_v2_pull_cron_sync', 20);

<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: api/v2/bg_swap.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */



define('WPC_V2_DIRECT_ENTRY', true);
require __DIR__ . '/_shared.php';
if (is_file(__DIR__ . '/../../addons/cache/wpc-trace.php')) {
    require_once __DIR__ . '/../../addons/cache/wpc-trace.php';
}
if (!function_exists('wpc_trace_log')) {
    function wpc_trace_log($line)
    {
    }
}

$entry_t  = microtime(true);
$body_raw = wpc_v2_direct_body(wpc_v2_inbound_max_bytes());
if (!is_string($body_raw) || $body_raw === '') {
    wpc_v2_direct_respond(400, ['error' => 'empty_body']);
}

$sig_header = isset($_SERVER['HTTP_X_WPC_SIG']) ? (string) $_SERVER['HTTP_X_WPC_SIG'] : '';

$hmac = wpc_v2_inbound_verify('direct_bg_swap', $sig_header, $body_raw, ['scope' => 'write', 'auth_status' => 401]);
if (!$hmac['ok']) {
    wpc_v2_direct_respond($hmac['status'], ['error' => $hmac['status'] === 401 ? 'auth' : $hmac['reason'], 'reason' => $hmac['detail']]);
}

$body = json_decode($body_raw, true);
if (!is_array($body)) {
    wpc_v2_direct_respond(400, ['error' => 'invalid_json']);
}

$imageID    = isset($body['imageID']) ? (int) $body['imageID'] : 0;
$size_label = isset($body['sizeLabel']) ? preg_replace('/[^a-z0-9_\-]/i', '', (string) $body['sizeLabel']) : '';
$format     = isset($body['format']) ? strtolower(preg_replace('/[^a-z]/i', '', (string) $body['format'])) : '';


$filename   = '';
if (isset($body['filename']) && (string) $body['filename'] !== '') {
    $filename = wpc_v2_direct_safe_filename((string) $body['filename']);
    if ($filename === '') {
        wpc_v2_direct_respond(400, ['error' => 'unsafe_filename']);
    }
}
$b64        = isset($body['bytesB64']) ? (string) $body['bytesB64'] : '';
$fetch_url  = isset($body['fetchUrl']) ? (string) $body['fetchUrl'] : '';
$jobId      = isset($body['jobId']) ? (string) $body['jobId'] : '';

if ($imageID <= 0) wpc_v2_direct_respond(410, ['error' => 'unknown_image', 'imageID' => $imageID]);
if ($size_label === '' || $format === '') wpc_v2_direct_respond(400, ['error' => 'missing_fields']);
if (!in_array($format, ['jpeg', 'jpg', 'webp', 'avif'], true)) wpc_v2_direct_respond(400, ['error' => 'invalid_format']);
if ($format === 'jpg') $format = 'jpeg';

if (wpc_v2_direct_callbacks_blocked($imageID)) {
    wpc_v2_direct_respond(410, ['error' => 'image_restored', 'imageID' => $imageID]);
}

if ($jobId !== '') {
    $pending = function_exists('get_transient') ? get_transient('wpc_v2_pending_' . $imageID) : null;
    if (is_array($pending) && !empty($pending['jobId']) && (string) $pending['jobId'] !== $jobId) {
        wpc_v2_direct_respond(410, ['error' => 'stale_job']);
    }
}

wpc_v2_direct_require_journal_room($imageID, $jobId);


if (!empty($body['noImprovement']) || (isset($body['bumped']) && (string) $body['bumped'] === 'source_already_optimal')) {
    $reason = !empty($body['noImprovement'])
        ? (isset($body['reason']) ? (string) $body['reason'] : 'no_improvement')
        : 'source_already_optimal';
    $journal_entries = [[
        'type'       => 'no_improvement',
        'sizeLabel'  => $size_label,
        'format'     => $format,
        'reason'     => $reason,
        'identity_mismatch_reason' => (string) ($body['identity_mismatch_reason'] ?? ''),
        'baselineKb' => isset($body['baselineKb']) ? (float) $body['baselineKb'] : 0.0,
    ] + wpc_v2_variant_claim_wire($body)];
    $journal_file = wpc_v2_journal_write($imageID, $jobId, [
        'flush_reason' => 'single',
        'received_ms'  => (int) round($entry_t * 1000),
        'entries'      => $journal_entries,
    ]);
    if ($journal_file === false) {
        wpc_v2_direct_respond(503, ['error' => 'journal_unavailable', 'retry_via' => 'rest']);
    }
    wpc_trace_log(sprintf(
        '[wpc_v2_bg_swap_single_timing] direct_entry=yes imageID=%d job=%s size=%s fmt=%s kind=%s total_handler_ms=%.1f',
        $imageID, substr($jobId, 0, 8), $size_label, $format, $reason,
        (microtime(true) - $entry_t) * 1000
    ));
    register_shutdown_function('wpc_v2_journal_fire_loopback');
    wpc_v2_direct_respond(200, ['ok' => true, 'kind' => $reason, 'direct_entry' => true]);
}



if ($filename === '') {
    $filename = wpc_v2_direct_derive_filename($imageID, $size_label, $format);
    if ($filename === '') {
        wpc_v2_direct_respond(400, ['error' => 'filename_derive_failed']);
    }
}


$raw = null;
if ($b64 !== '') {
    $raw = base64_decode($b64, true);
    if ($raw === false) wpc_v2_direct_respond(400, ['error' => 'invalid_base64']);
} elseif ($fetch_url !== '') {


    $raw = wpc_v2_pull_read_url($fetch_url);
    if ($raw === false || $raw === '') wpc_v2_direct_respond(502, ['error' => 'fetch_url_failed']);
} else {
    wpc_v2_direct_respond(400, ['error' => 'missing_bytes_or_fetchUrl']);
}

if (!wpc_v2_inbound_image_ok($raw, $format, $imageID, 'direct_bg_swap')) {
    wpc_v2_direct_respond(422, ['error' => 'invalid_image_bytes']);
}

if (!wpc_v2_journal_ensure_dir()) {
    wpc_v2_direct_respond(503, ['error' => 'journal_unavailable', 'retry_via' => 'rest']);
}


$persist = wpc_v2_direct_persist_bytes($imageID, $filename, $raw, $size_label, $format, 'direct_bg_swap', wpc_v2_variant_claim($body), $jobId);
if (($persist['refused'] ?? '') !== '') {
    
    $journal_file = wpc_v2_journal_write($imageID, $jobId, [
        'flush_reason' => 'single',
        'received_ms'  => (int) round($entry_t * 1000),
        'entries'      => [['type' => 'no_improvement', 'sizeLabel' => $size_label, 'format' => $format, 'reason' => (string) $persist['refused'], 'identity_mismatch_reason' => (string) ($persist['identity_mismatch_reason'] ?? ''), 'baselineKb' => 0.0] + wpc_v2_variant_claim_wire($body)],
    ]);
    if ($journal_file === false) {
        wpc_v2_direct_respond(503, ['error' => 'journal_unavailable', 'retry_via' => 'rest']);
    }
    register_shutdown_function('wpc_v2_journal_fire_loopback');
    wpc_v2_direct_respond(200, ['ok' => true, 'kind' => 'no_improvement', 'reason' => (string) $persist['refused'], 'direct_entry' => true]);
}
if (!$persist['ok']) {
    wpc_v2_direct_respond(500, ['error' => $persist['error']]);
}

$journal_entries = [[
    'type'         => !empty($persist['idempotent']) ? 'idempotent_noop' : 'persisted',
    'sizeLabel'    => $size_label,
    'format'       => $format,
    'bytes_path'   => $persist['path'],
    'bytes_size'   => $persist['bytes_size'],
    'originalSize' => isset($body['originalSize']) ? (int) $body['originalSize'] : 0,
    'kb'           => isset($body['kb']) ? (float) $body['kb'] : 0.0,
    'butter'       => isset($body['butter']) ? (float) $body['butter'] : 0.0,
    'q'            => isset($body['q']) ? (int) $body['q'] : 0,
    'bumped'       => isset($body['bumped']) ? (string) $body['bumped'] : '',
    'ms'           => isset($body['ms']) ? (int) $body['ms'] : 0,
] + wpc_v2_variant_claim_wire($body)];
$journal_file = wpc_v2_journal_write($imageID, $jobId, [
    'flush_reason' => 'single',
    'received_ms'  => (int) round($entry_t * 1000),
    'entries'      => $journal_entries,
]);
if ($journal_file === false) {
    wpc_v2_direct_respond(503, ['error' => 'journal_unavailable', 'retry_via' => 'rest']);
}

wpc_trace_log(sprintf(
    '[wpc_v2_bg_swap_single_timing] direct_entry=yes imageID=%d job=%s size=%s fmt=%s bytes=%d kind=%s total_handler_ms=%.1f',
    $imageID, substr($jobId, 0, 8), $size_label, $format, $persist['bytes_size'],
    !empty($persist['idempotent']) ? 'idempotent_noop' : 'persisted',
    (microtime(true) - $entry_t) * 1000
));


$threshold = defined('WPC_V2_JOURNAL_DRAIN_THRESHOLD') ? (int) WPC_V2_JOURNAL_DRAIN_THRESHOLD : 5;
if (wpc_v2_journal_count() >= $threshold) {
    register_shutdown_function('wpc_v2_journal_fire_loopback');
}

wpc_v2_direct_respond(200, [
    'ok'           => true,
    'direct_entry' => true,
    'kind'         => !empty($persist['idempotent']) ? 'idempotent_noop' : 'persisted',
    'bytes'        => $persist['bytes_size'],
]);

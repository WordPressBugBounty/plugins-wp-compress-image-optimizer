<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: api/v2/_shared.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
if (is_file(__DIR__ . '/../../addons/cache/wpc-shim.php')) {
    include __DIR__ . '/../../addons/cache/wpc-shim.php';
}
include_once __DIR__ . '/../../addons/cache/wpc-fs.php';
if (!defined('WPC_V2_DIRECT_ENTRY')) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo '{"error":"forbidden"}';
    exit;
}

if (!defined('WPC_V2_SKIP_METHOD_GUARD') || !WPC_V2_SKIP_METHOD_GUARD) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        header('Content-Type: application/json');
        echo '{"error":"method_not_allowed"}';
        exit;
    }
    if (empty($_SERVER['HTTP_X_WPC_SIG'])) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo '{"error":"auth","reason":"missing_sig"}';
        exit;
    }
}

if (!defined('SHORTINIT')) {
    define('SHORTINIT', true);
}

$wpc_v2_wp_load = realpath(dirname(__DIR__, 5) . '/wp-load.php');
if (!$wpc_v2_wp_load || !is_file($wpc_v2_wp_load)) {

    http_response_code(500);
    header('Content-Type: application/json');
    echo '{"error":"wp_load_not_found"}';
    error_log('[wpc_v2_direct_entry] FATAL wp-load.php not found from ' . __DIR__);
    exit;
}
require_once $wpc_v2_wp_load;

if (!defined('WP_CONTENT_URL') && function_exists('get_option')) {
    define('WP_CONTENT_URL', get_option('siteurl') . '/wp-content');
}

$wpc_v2_door_files = [];
foreach (['addons/v2/v2-cmd-census.php' => false, 'addons/v2/v2-inbound.php' => true, 'addons/v2/v2-service.php' => false,
    'addons/v2/v2-store.php' => true, 'addons/v2/v2-sized-spool.php' => false] as $wpc_v2_door_file => $wpc_v2_door_required) {
    if ($wpc_v2_door_required || (@is_file(__DIR__ . '/../../' . $wpc_v2_door_file) && @is_readable(__DIR__ . '/../../' . $wpc_v2_door_file))) {
        $wpc_v2_door_files[] = $wpc_v2_door_file;
    }
}
if (!wpc_v2_direct_load($wpc_v2_door_files)) {
    wpc_v2_direct_respond(503, ['error' => 'plugin_files_incomplete', 'retry_after' => 30]);
}
unset($wpc_v2_door_files, $wpc_v2_door_file, $wpc_v2_door_required);

function wpc_v2_direct_load(array $files) {
    $root = dirname(__DIR__, 2);
    if (!function_exists('wpc_plugin_boot_load') && is_readable($root . '/wp-compress-boot.php')) {
        try {
            include_once $root . '/wp-compress-boot.php';
        } catch (\Throwable $e) {
        }
    }
    try {
        if (function_exists('wpc_plugin_boot_load')) {
            return wpc_plugin_boot_load($files);
        }
        foreach ($files as $file) {
            if (!is_readable($root . '/' . $file)) {
                return false;
            }
            include_once $root . '/' . $file;
        }
        return true;
    } catch (\Throwable $e) {
        return false;
    }
}

function wpc_v2_read_apikey() {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    global $wpdb;

    $row = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
            'wps_ic'
        )
    );
    if ($row) {
        $opts = maybe_unserialize($row);
        if (is_array($opts) && !empty($opts['api_key'])) {
            $cached = (string) $opts['api_key'];
            return $cached;
        }
    }
    $cached = '';
    return '';
}

function wpc_v2_direct_safe_filename($filename) {
    $filename = basename((string) $filename);
    return wpc_v2_journal_filename_unsafe($filename) ? '' : $filename;
}

function wpc_v2_direct_respond($status, array $payload) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload);

    if (function_exists('wpc_finish_request')) { wpc_finish_request(); } elseif (function_exists('fastcgi_finish_request')) { @fastcgi_finish_request(); }
    exit;
}

function wpc_v2_journal_dir() {
    return function_exists('wpc_v2_journal_queue_dir') ? wpc_v2_journal_queue_dir(false) : '';
}

function wpc_v2_journal_ensure_dir() {
    $dir = function_exists('wpc_v2_journal_queue_dir') ? wpc_v2_journal_queue_dir(true) : '';
    return $dir !== '' && is_writable($dir) && is_writable(dirname($dir));
}

function wpc_v2_direct_require_journal_room($imageID, $jobId) {
    if (!function_exists('wpc_v2_journal_has_room') || wpc_v2_journal_has_room()) {
        return;
    }
    error_log(sprintf('[wpc_v2_direct journal_full] imageID=%d job=%s cap=%d', (int) $imageID, (string) $jobId !== '' ? substr((string) $jobId, 0, 8) : '-', wpc_v2_journal_max_files()));
    wpc_v2_direct_respond(503, ['error' => 'journal_full', 'retry_after' => 30]);
}

function wpc_v2_journal_write($imageID, $jobId, array $entries) {
    if (!wpc_v2_journal_ensure_dir()) return false;
    $dir = wpc_v2_journal_dir();
    if ($dir === '') return false;
    $imageID_i = (int) $imageID;
    $jobId_s   = preg_replace('/[^a-zA-Z0-9_\-]/', '', substr((string) $jobId, 0, 16));
    if ($jobId_s === '') $jobId_s = 'nojob';
    $ms = (int) round(microtime(true) * 1000);

    $rand = function_exists('random_int') ? random_int(1000, 9999) : mt_rand(1000, 9999);
    $name = $imageID_i . '-' . $jobId_s . '-' . $ms . '-' . $rand . '.jsonl';
    $final = $dir . '/' . $name;
    $tmp   = $final . '.' . wpc_tmp_token() . '.tmp';

    $payload = [
        'v'           => 1,
        'imageID'     => $imageID_i,
        'jobId'       => (string) $jobId,
        'received_ms' => $ms,
        'entries'     => isset($entries['entries']) && is_array($entries['entries']) ? $entries : array_values($entries),
    ];
    $line = wp_json_encode($payload);
    if ($line === false) return false;

    if (wpc_fs_put($tmp, $line, LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $final)) {
        @unlink($tmp);
        return false;
    }
    return $final;
}

function wpc_v2_journal_count() {
    return function_exists('wpc_v2_journal_count_files') ? wpc_v2_journal_count_files(PHP_INT_MAX) : 0;
}

function wpc_v2_journal_fire_loopback() {
    if (function_exists('wpc_upgrade_in_progress') && wpc_upgrade_in_progress()) { return; }
    if (!function_exists('wpc_v2_journal_fire_due') || !wpc_v2_journal_fire_due()) return;
    $apikey = wpc_v2_read_apikey();
    if ($apikey === '') return;
    $ts = time();
    $sig = hash_hmac('sha256', 'wpc_v2_drain.' . $ts, $apikey);
    $url = function_exists('admin_url')
        ? admin_url('admin-ajax.php?action=wpc_v2_journal_drain')
        : rtrim((string) get_option('siteurl'), '/') . '/wp-admin/admin-ajax.php?action=wpc_v2_journal_drain';

    if (function_exists('wp_remote_post')) {
        wp_remote_post($url, [
            'timeout'   => 0.01,
            'blocking'  => false,
            'sslverify' => false,
            'body'      => ['t' => $ts, 'sig' => $sig],
        ]);
        return;
    }

    if (function_exists('curl_init') && function_exists('curl_setopt_array') && function_exists('curl_exec')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query(['t' => $ts, 'sig' => $sig]),
            CURLOPT_TIMEOUT_MS     => 100,
            CURLOPT_CONNECTTIMEOUT_MS => 100,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        @curl_exec($ch);
        if (function_exists('curl_close')) {
            @curl_close($ch);
        }
    }
}

function wpc_v2_direct_callbacks_blocked($imageID) {

    if (function_exists('get_transient')) {
        if (get_transient('wpc_v2_callbacks_blocked_' . (int) $imageID) !== false) {
            return true;
        }
    } else {
        global $wpdb;
        $val = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
            '_transient_wpc_v2_callbacks_blocked_' . (int) $imageID
        ));
        if ($val !== null) {
            return true;
        }
    }
    return wpc_v2_landing_refused((int) $imageID);
}

function wpc_v2_direct_persist_bytes($imageID, $filename, $raw, $size_label = '', $format = '', $src = 'direct_entry', $claim = [], $job = '') {
    if (!function_exists('get_attached_file')) {

        require_once ABSPATH . WPINC . '/post.php';
    }
    $abs_parent = get_attached_file((int) $imageID);
    if (!$abs_parent) {
        return ['ok' => false, 'error' => 'parent_file_missing', 'path' => null, 'bytes_size' => 0, 'idempotent' => false];
    }
    $dest_dir = dirname($abs_parent);
    $dest     = $dest_dir . '/' . $filename;

    if (file_exists($dest) && filesize($dest) === strlen($raw) && hash_file('sha256', $dest) === hash('sha256', $raw)) {
        if (function_exists('wpc_v2_landed_receipt')) {
            wpc_v2_landed_receipt((int) $imageID, (string) $size_label, (string) $format, $dest, (string) $src, (string) $job);
        }
        return ['ok' => true, 'idempotent' => true, 'path' => $dest, 'bytes_size' => strlen($raw), 'error' => null];
    }

    $put = wpc_v2_store_bytes($raw, $dest, ['variant' => ['id' => (int) $imageID, 'size' => (string) $size_label, 'fmt' => (string) $format, 'src' => (string) $src, 'job' => (string) $job, 'claim' => is_array($claim) ? $claim : []]]);
    if (!empty($put['settled'])) {
        return ['ok' => false, 'refused' => (string) $put['error'], 'identity_mismatch_reason' => (string) ($put['identity_mismatch_reason'] ?? ''), 'error' => (string) $put['error'], 'path' => null, 'bytes_size' => 0, 'idempotent' => false];
    }
    if (empty($put['ok'])) {
        return ['ok' => false, 'error' => (string) $put['error'], 'path' => null, 'bytes_size' => 0, 'idempotent' => false];
    }
    return ['ok' => true, 'idempotent' => false, 'path' => $dest, 'bytes_size' => strlen($raw), 'error' => null];
}

function wpc_v2_direct_derive_filename($imageID, $size_label, $format) {
    return wpc_v2_variant_filename($imageID, $size_label, $format);
}

function wpc_v2_direct_body($cap) {
    $cap = (int) $cap;
    $declared = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
    if ($declared > $cap) {
        wpc_v2_direct_respond(413, ['error' => 'too-large', 'max_bytes' => $cap]);
    }
    $body = file_get_contents('php://input', false, null, 0, $cap + 1);
    if (!is_string($body)) {
        return '';
    }
    if (strlen($body) > $cap) {
        wpc_v2_direct_respond(413, ['error' => 'too-large', 'max_bytes' => $cap]);
    }
    return $body;
}

<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-journal.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (is_file(__DIR__ . '/../cache/wpc-shim.php')) {
    include __DIR__ . '/../cache/wpc-shim.php';
}


if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('wpc_v2_rest_journal_enabled')) {


function wpc_v2_rest_journal_enabled() {
    $enabled = ((int) get_option('wpc_v2_rest_journal_enabled', 0) === 1);
    return (bool) apply_filters('wpc_v2_rest_journal_enabled', $enabled);
}


if (!is_file(__DIR__ . '/v2-service.php')) {
    if (function_exists('wpc_plugin_dependency_load')) {
        wpc_plugin_dependency_load('addons/v2/v2-service.php', 'callable', 'wpc_v2_orchestrator_url');
    }
    return;
}
require_once __DIR__ . '/v2-service.php';

function wpc_v2_journal_dir() {
    if (!function_exists('wpc_v2_journal_queue_dir')) {
        return '';
    }
    $dir = wpc_v2_journal_queue_dir(true);
    return $dir !== '' && is_writable($dir) && is_writable(dirname($dir)) ? $dir : '';
}


function wpc_v2_journal_write_batch($imageID, $jobId, array $entries, $flush_reason = '') {
    if (empty($entries)) {
        return true;
    }
    $dir = wpc_v2_journal_dir();
    if ($dir === '') {
        


        error_log(sprintf(
            '[WPC JournalWrite] FAIL reason=no_journal_dir imageID=%d entries=%d',
            (int) $imageID, count($entries)
        ));
        return false;
    }

    if (function_exists('wpc_v2_journal_has_room') && !wpc_v2_journal_has_room()) {
        error_log(sprintf('[WPC JournalWrite] FAIL reason=journal_full imageID=%d entries=%d cap=%d', (int) $imageID, count($entries), wpc_v2_journal_max_files()));
        return false;
    }

    $payload = [
        'imageID' => (int) $imageID,
        'jobId'   => (string) $jobId,
        'entries' => [
            'flush_reason' => (string) $flush_reason,
            'received_ms'  => (int) round(microtime(true) * 1000),
            'entries'      => array_values($entries),
        ],
    ];
    $body = wp_json_encode($payload);
    if ($body === false) {
        error_log(sprintf(
            '[WPC JournalWrite] FAIL reason=json_encode_failed imageID=%d entries=%d',
            (int) $imageID, count($entries)
        ));
        return false;
    }

    $ms   = (int) round(microtime(true) * 1000);
    $rand = wp_generate_password(6, false, false);
    $path = $dir . '/' . $ms . '-' . (int) $imageID . '-' . $rand . '.jsonl';
    $tmp  = $path . '.tmp';

    if (wpc_fs_put($tmp, $body, LOCK_EX) === false) {
        $err = error_get_last();
        error_log(sprintf(
            '[WPC JournalWrite] FAIL reason=tmp_write_failed imageID=%d entries=%d bytes=%d dest_tail=%s msg=%s',
            (int) $imageID, count($entries), strlen($body), substr($tmp, -60), ($err['message'] ?? '-')
        ));
        return false;
    }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $path)) {
        $err = error_get_last();
        error_log(sprintf(
            '[WPC JournalWrite] FAIL reason=rename_failed imageID=%d entries=%d dest_tail=%s msg=%s',
            (int) $imageID, count($entries), substr($path, -60), ($err['message'] ?? '-')
        ));
        @unlink($tmp);
        return false;
    }
    return true;
}


function wpc_v2_journal_has_image($imageID) {
    $imageID = (int) $imageID;
    if ($imageID <= 0) return false;
    $dir = function_exists('wpc_v2_journal_queue_dir') ? wpc_v2_journal_queue_dir(false) : '';
    if ($dir === '') return false;
    $g = wpc_glob($dir . '/*-' . $imageID . '-*.jsonl');
    return is_array($g) && !empty($g);
}






function wpc_v2_journal_image_files($imageID) {
    $imageID = (int) $imageID;
    if ($imageID <= 0) return [];
    $dir = function_exists('wpc_v2_journal_queue_dir') ? wpc_v2_journal_queue_dir(false) : '';
    if ($dir === '') return [];
    $files = array_merge(
        (array) wpc_glob($dir . '/*-' . $imageID . '-*.jsonl'),
        (array) wpc_glob($dir . '/' . $imageID . '-*.jsonl')
    );
    return array_values(array_unique(array_filter($files, 'is_string')));
}







function wpc_v2_journal_drop_image($imageID) {
    $n = 0;
    foreach (wpc_v2_journal_image_files($imageID) as $f) {
        if (@unlink($f)) $n++;
    }
    return $n;
}


function wpc_v2_journal_fire_loopback_fast() {
    if (function_exists('wpc_upgrade_in_progress') && wpc_upgrade_in_progress()) { return false; }
    if (!function_exists('wpc_v2_journal_fire_due') || !wpc_v2_journal_fire_due()) {
        return false;
    }
    $now_ms = (int) (microtime(true) * 1000);

    
    $apikey = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
    if ($apikey === '') {
        return false;
    }

    $ts  = time();
    $sig = hash_hmac('sha256', 'wpc_v2_drain.' . $ts, $apikey);

    $url   = admin_url('admin-ajax.php');
    $parts = wp_parse_url($url);
    if (empty($parts['host'])) {
        return false;
    }
    $is_https = (!empty($parts['scheme']) && $parts['scheme'] === 'https');
    $port     = !empty($parts['port']) ? (int) $parts['port'] : ($is_https ? 443 : 80);
    $host     = (string) $parts['host'];
    $path     = (!empty($parts['path']) ? $parts['path'] : '/') . '?action=wpc_v2_journal_drain';

    $body = http_build_query(['t' => $ts, 'sig' => $sig]);
    $req  = "POST {$path} HTTP/1.1\r\n"
          . "Host: {$host}\r\n"
          . "Content-Type: application/x-www-form-urlencoded\r\n"
          . "Content-Length: " . strlen($body) . "\r\n"
          . "Connection: close\r\n"
          . "User-Agent: WPCV2Journal/1.0\r\n"
          . "\r\n"
          . $body;


    $errno  = 0;
    $errstr = '';
    $fp     = false;
    if (class_exists('wps_ic_ajax') && method_exists('wps_ic_ajax', 'wpc_loopback_open_socket')) {
        $fp = wps_ic_ajax::wpc_loopback_open_socket($host, $port, $is_https, 0.2);
    } else {
        $jf_ctx = $is_https ? stream_context_create(['ssl' => ['peer_name' => $host, 'SNI_enabled' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]]) : null;
        foreach (['127.0.0.1', 'localhost', $host] as $jf_chost) {
            $jf_remote = ($is_https ? 'tls://' : 'tcp://') . $jf_chost . ':' . $port;
            $jf_sock   = $jf_ctx
                ? @stream_socket_client($jf_remote, $errno, $errstr, 0.2, STREAM_CLIENT_CONNECT, $jf_ctx)
                : @stream_socket_client($jf_remote, $errno, $errstr, 0.2);
            if ($jf_sock) { $fp = $jf_sock; break; }
        }
    }
    if (!$fp) {
        
        set_transient('wpc_v2_journal_pending_fire', $now_ms, 60);
        return false;
    }
    @stream_set_timeout($fp, 0, 100000);
    @fwrite($fp, $req);
    @fclose($fp);
    return true;
}

}

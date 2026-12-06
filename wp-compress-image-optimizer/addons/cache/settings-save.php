<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cache/settings-save.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

include __DIR__ . '/wpc-shim.php';


const WPC_SETTINGS_SAVE_JOB_ATTEMPTS = 12;
const WPC_SETTINGS_SAVE_WARM_JOBS = ['modern-prewarm', 'homepage-warm'];
const WPC_CRIT_MODE_COOLDOWN = 60;

function wpc_settings_save_request()
{
    if (!empty($GLOBALS['wpc_settings_save_running'])) {
        return false;
    }
    if (function_exists('wp_doing_ajax') && wp_doing_ajax()
        && in_array($_REQUEST['action'] ?? '', ['wps_ic_save_mode', 'wps_ic_ajax_v2_checkbox_batch', 'wps_ic_purge_after_save'], true)) {
        return true;
    }
    $relay = $_POST['comms_action'] ?? $_GET['comms_action'] ?? '';
    $relay = function_exists('wpc_comms_action_named') ? wpc_comms_action_named($relay) : $relay;
    return in_array($relay, ['saveSettings', 'save_mode', 'purgeAfterSave'], true)
        && ((function_exists('wpc_comms_ajax_authed') && wpc_comms_ajax_authed() === $relay)
            || (function_exists('wpc_front_key') && wpc_site_key_matches(wpc_front_key())));
}

function wpc_settings_save_warm_context()
{
    return (defined('DOING_CRON') && DOING_CRON) || (defined('WP_CLI') && WP_CLI) || !empty($GLOBALS['wpc_signed_wake_request']);
}

function wpc_settings_save_active()
{
    return !empty($GLOBALS['wpc_settings_save_active']);
}

function wpc_settings_save_directory()
{
    return WP_CONTENT_DIR . '/cache/.wpc-settings-save';
}

function wpc_settings_save_lock($name, $mode, &$unavailable = false)
{
    $unavailable = false;
    $dir = wpc_settings_save_directory();
    $lock = (is_dir($dir) || @mkdir($dir, 0755, true) || is_dir($dir)) ? @fopen($dir . '/' . $name . '.lock', 'c+b') : false;
    $blocked = 0;
    if ($lock && @flock($lock, $mode, $blocked)) {
        return $lock;
    }
    if ($lock) {
        fclose($lock);
        if ($blocked) {
            return false;
        }
    }
    $unavailable = true;
    return fopen('php://memory', 'r+b');
}

function wpc_settings_save_owed_edit($option, callable $edit)
{
    $lock = false;
    for ($try = 0; $try < 15 && !$lock; $try++) {
        $lock = wpc_settings_save_lock('owed-' . $option, LOCK_EX | LOCK_NB);
        if (!$lock) {
            usleep(20000);
        }
    }
    try {
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete($option, 'options');
            wp_cache_delete('notoptions', 'options');
        }
        $before = (array) get_option($option, []);
        $after = $edit($before);
        if (is_array($after) && $after !== $before) {
            update_option($option, $after, false);
        }
        return $after;
    } finally {
        if ($lock) {
            fclose($lock);
        }
    }
}

function wpc_page_copy_started_at()
{
    static $started;
    return (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? ($started ?? ($started = microtime(true))));
}

function wpc_page_copy_guard($started = null)
{
    $guard = wpc_settings_save_lock('pages', LOCK_SH | LOCK_NB);
    if (!$guard || !empty($GLOBALS['wpc_crit_mode_store_refused']) || wpc_crit_mode_pending()
        || (float) stream_get_contents($guard) >= ($started ?? wpc_page_copy_started_at())) {
        return false;
    }
    return $guard;
}

function wpc_crit_mode_mark_pending()
{
    if (wpc_crit_mode_pending()) {
        return true;
    }
    $dir = wpc_settings_save_directory();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return false;
    }
    $marker = @fopen(wpc_crit_mode_pending_file(), 'xb');
    if (!$marker) {
        return wpc_crit_mode_pending();
    }
    fclose($marker);
    return true;
}

function wpc_crit_mode_claim($mode)
{
    global $wpdb;
    $name = 'wpc_crit_mode_claim';
    if (function_exists('wp_cache_delete')) {
        wp_cache_delete($name, 'options');
        wp_cache_delete('notoptions', 'options');
    }
    $claim = ['mode' => $mode, 'at' => time(), 'id' => uniqid('', true)];
    $held = get_option($name);
    if ($held && (int) ($held['at'] ?? 0) > $claim['at'] - WPC_CRIT_MODE_COOLDOWN) {
        return false;
    }
    if (!isset($wpdb->options)) {
        if ($held) {
            delete_option($name);
        }
        return add_option($name, $claim, '', false) ? $claim : false;
    }
    $value = serialize($claim);
    $query = $held === false
        ? $wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $value)
        : $wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = %s", $value, $name, is_array($held) ? serialize($held) : (string) $held);
    return (int) $wpdb->query($query) === 1 ? $claim : false;
}

function wpc_crit_mode_release(array $claim)
{
    global $wpdb;
    $name = 'wpc_crit_mode_claim';
    if (isset($wpdb->options)) {
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND BINARY option_value = %s", $name, serialize($claim)));
    } elseif (get_option($name) === $claim) {
        delete_option($name);
    }
}

function wpc_crit_mode_finish($mode)
{
    if (get_option('wpc_crit_mode_stored') !== $mode && !update_option('wpc_crit_mode_stored', $mode, false)) {
        return false;
    }
    if (wpc_crit_mode_pending() && !@unlink(wpc_crit_mode_pending_file()) && wpc_crit_mode_pending()) {
        return false;
    }
    delete_option('wpc_crit_mode_failures');
    return true;
}

function wpc_crit_mode_record_failure($mode)
{
    $option = 'wpc_crit_mode_failures';
    $previous = get_option($option, []);
    $same = ($previous['mode'] ?? '') === $mode;
    if ($same && time() < (int) ($previous['at'] ?? 0) + WPC_CRIT_MODE_COOLDOWN) {
        return (int) ($previous['count'] ?? 0);
    }
    $count = $same ? (int) ($previous['count'] ?? 0) + 1 : 1;
    update_option($option, ['mode' => $mode, 'count' => min(3, $count), 'at' => time()], false);
    return $count;
}

function wpc_crit_mode_sync($combined)
{
    $mode = $combined ? 'combined' : 'split';
    $option = 'wpc_crit_mode_stored';
    if (get_option($option) === $mode && !wpc_crit_mode_pending()) {
        return true;
    }

    $guard = wpc_settings_save_lock('pages', LOCK_EX | LOCK_NB, $unavailable);
    if (!$guard) {
        wpc_crit_mode_mark_pending();
        return false;
    }
    $claimed = false;
    try {
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete($option, 'options');
            wp_cache_delete('wpc_crit_mode_retired_at', 'options');
            wp_cache_delete('wpc_crit_mode_failures', 'options');
            wp_cache_delete('notoptions', 'options');
        }
        if (get_option($option) === $mode && !wpc_crit_mode_pending()) {
            return true;
        }
        $step = '';
        $attempts = 0;
        if (!wpc_crit_mode_mark_pending() && !$unavailable) {
            $step = 'marker';
            $attempts = wpc_crit_mode_record_failure($mode);
            if ($attempts < 3) {
                return false;
            }
        }
        if (time() < (int) get_option('wpc_crit_mode_retired_at') + WPC_CRIT_MODE_COOLDOWN) {
            return false;
        }
        $claimed = wpc_crit_mode_claim($mode);
        if (!$claimed) {
            return false;
        }
        $cutoff = $unavailable || wpc_settings_save_pages_cutoff($guard);
        $retired = wpc_cache_retire_entries(WPS_IC_CACHE, wpc_cache_root_keep(), true);
        $preload_retired = wpc_cache_retire_entries(WP_CONTENT_DIR . '/cache/wp-preload', [], true, true);
        wpc_saved_pages_retire('crit-mode');
        if ((!$cutoff || !$retired || !$preload_retired) && $step === '') {
            $step = 'retire';
            $attempts = wpc_crit_mode_record_failure($mode);
            if ($attempts < 3) {
                return false;
            }
        }
        update_option('wpc_crit_mode_retired_at', time(), false);
        $jobs = [];
        if (class_exists('wps_ic_cache_integrations')
            && wps_ic_cache_integrations::varnishInFront(apply_filters('wps_ic_varnish_ips', [])) !== '') {
            $jobs['varnish'] = [0, true];
        }
        if (wpc_settings_save_foreign_cache() || wpc_foreign_device_blind_cache()) {
            $jobs['foreign-purge'] = [false, 'purge-all', true, false];
        }
        $cf = (array) get_option(WPS_IC_CF);
        if (!empty($cf['token']) && !empty($cf['zone'])) {
            $jobs['edge-html'] = [false];
        }
        $queued = true;
        foreach ($jobs as $job => $args) {
            if (wpc_settings_save_queue($job, $args, false, true)) {
                continue;
            }
            $deferred = wpc_settings_save_cron_handoff($job, $args, false);
            wpc_cache_first_log('crit-mode-deferred', $job, '', ['ok' => $deferred ? 1 : 0]);
            $queued = $queued && $deferred;
        }
        if ($step === '') {
            if ($queued && wpc_crit_mode_finish($mode)) {
                return true;
            }
            $step = $queued ? 'finish' : 'queue';
            $attempts = wpc_crit_mode_record_failure($mode);
        }
        if ($attempts < 3 || !wpc_crit_mode_finish($mode)) {
            return false;
        }
        wpc_belt_receipt('crit-mode-exhausted', ['mode' => $mode, 'attempts' => $attempts, 'step' => $step,
            'cutoff' => $cutoff ? 1 : 0, 'retired' => $retired ? 1 : 0, 'preload' => $preload_retired ? 1 : 0, 'queued' => $queued ? 1 : 0], false, '');
        return true;
    } finally {
        if ($claimed) {
            wpc_crit_mode_release($claimed);
        }
        fclose($guard);
    }
}

function wpc_crit_mode_schedule($source = '', $pending = true)
{
    if ($pending) {
        wpc_crit_mode_mark_pending();
    }
    $args = $source === '' ? [] : [$source];
    if (!wp_next_scheduled('wpc_critmode_purge', $args)) {
        wp_schedule_single_event(max(time() + 8, (int) get_option('wpc_crit_mode_retired_at') + WPC_CRIT_MODE_COOLDOWN), 'wpc_critmode_purge', $args);
    }
}

function wpc_crit_mode_option_changed($source = '')
{
    if (wpc_settings_save_active()) {
        return;
    }
    if (!class_exists('wps_rewriteLogic') && defined('WPS_IC_DIR') && is_readable(WPS_IC_DIR . 'addons/cdn/rewriteLogic.php')) {
        include_once WPS_IC_DIR . 'addons/cdn/rewriteLogic.php';
    }
    $changed = false;
    if (class_exists('wps_rewriteLogic')) {
        $combined = wps_rewriteLogic::wpc_combined_crit_on((array) get_option(WPS_IC_SETTINGS));
        $changed = get_option('wpc_crit_mode_stored') !== ($combined ? 'combined' : 'split');
    }
    if ($changed || $source !== '') {
        wpc_crit_mode_schedule($source, $changed);
    }
}

function wpc_crit_mode_cron($source = '')
{
    if (!class_exists('wps_rewriteLogic')) {
        return;
    }
    $combined = wps_rewriteLogic::wpc_combined_crit_on((array) get_option(WPS_IC_SETTINGS));
    if ($source === 'minimal-mobile-css' && !wpc_crit_mode_pending()
        && get_option('wpc_crit_mode_stored') === ($combined ? 'combined' : 'split')) {
        wpc_r2_purge_html_layers();
    } elseif (!wpc_crit_mode_sync($combined)) {
        wpc_crit_mode_schedule($source, false);
    }
}

function wpc_crit_mode_observe()
{
    if (wpc_crit_mode_sync(wps_rewriteLogic::wpc_combined_crit_on())) {
        return true;
    }
    wpc_crit_mode_schedule('', false);
    return false;
}

function wpc_page_copy_no_store()
{
    if (!headers_sent()) {
        wpc_send_header('Cache-Control: private, no-store, max-age=0');
        wpc_send_header('X-LiteSpeed-Cache-Control: no-cache');
        wpc_send_header('X-WPC-CC: no-store-save-generation');
    }
    do_action('litespeed_control_set_nocache', 'wpc: settings changed during render');
}

function wpc_settings_save_pages_acquire(&$unavailable, $wait)
{
    $deadline = microtime(true) + $wait;
    do {
        $guard = wpc_settings_save_lock('pages', LOCK_EX | LOCK_NB, $unavailable);
        if ($guard) {
            break;
        }
        usleep(50000);
    } while (microtime(true) < $deadline);
    return $guard;
}

function wpc_settings_save_begin()
{
    $guard = wpc_settings_save_pages_acquire($unavailable, 2);
    if (!$guard) {
        return false;
    }
    if ($unavailable) {
        fclose($guard);
        if (empty($GLOBALS['wpc_settings_save_unfenced'])) {
            $GLOBALS['wpc_settings_save_unfenced'] = true;
            wpc_cache_first_log('settings-save-unfenced', '', '', []);
        }
        return true;
    }
    $GLOBALS['wpc_settings_save_guard'] = $guard;
    $GLOBALS['wpc_settings_save_active'] = true;
    $GLOBALS['wpc_settings_save_queued'] = [];
    register_shutdown_function('wpc_settings_save_end');
    wpc_settings_save_rearm(true);
    return true;
}

function wpc_settings_save_pages_cutoff($guard)
{
    $cutoff = sprintf('%.6F', microtime(true));
    return rewind($guard) && fwrite($guard, $cutoff) === strlen($cutoff) && fflush($guard);
}

function wpc_settings_save_end()
{
    $guard = $GLOBALS['wpc_settings_save_guard'] ?? false;
    if ($guard) {
        if (!wpc_settings_save_pages_cutoff($guard)) {
            $GLOBALS['wpc_settings_save_failed'] = true;
        }
        fclose($guard);
    }
    unset($GLOBALS['wpc_settings_save_guard'], $GLOBALS['wpc_settings_save_active'], $GLOBALS['wpc_settings_save_queued']);
    return empty($GLOBALS['wpc_settings_save_failed']);
}

function wpc_settings_save_purge_failed($source)
{
    $GLOBALS['wpc_settings_save_failed'] = true;
    if (empty($GLOBALS['wpc_settings_save_recovering'])) {
        wpc_settings_save_queue('local-purge', [$source]);
    }
}

function wpc_settings_save_queue($job, array $args = [], $allow_fallback = true, $supersede = false)
{
    $file = wpc_settings_save_job_path($job, $args);
    $lock = wpc_settings_save_lock('queue', LOCK_EX, $unfenced);
    if ($unfenced) {
        fclose($lock);
        return $allow_fallback && wpc_settings_save_run_unfenced($job, $args);
    }
    $entry = null;
    if ($lock) {
        $entry = wpc_settings_save_job_read($file);
        if (!$entry || $supersede || (wpc_settings_save_active() && empty($GLOBALS['wpc_settings_save_queued'][$file]))) {
            $entry = ['job' => $job, 'args' => $args, 'attempt' => 0, 'failures' => 0, 'at' => time(), 'receipt' => uniqid('', true)];
            if (!wpc_settings_save_job_write($file, $entry)) {
                $entry = null;
            } else {
                $GLOBALS['wpc_settings_save_queued'][$file] = true;
            }
        }
        fclose($lock);
    }
    $ok = $entry && wpc_settings_save_arm($entry);
    if (!$ok) {
        $GLOBALS['wpc_settings_save_failed'] = true;
    }
    if ($entry) {
        wpc_settings_save_register_dispatch();
    } elseif ($allow_fallback && empty($GLOBALS['wpc_settings_save_restoring_intent'])) {
        $owed_key = basename($file);
        wpc_settings_save_owed_edit('wpc_settings_save_unqueued', function ($owed) use ($owed_key, $job, $args) {
            $owed[$owed_key] = [$job, $args, time()];
            return $owed;
        });
    }
    wpc_cache_first_log('settings-save-queued', $job, '', ['ok' => $ok ? 1 : 0]);
    return (bool) $ok;
}

function wpc_settings_save_run_unfenced($job, array $args)
{
    if ($job === 'local-purge' && wpc_settings_save_active()) {
        return false;
    }
    if ($job === 'modern-prewarm' && wpc_settings_save_request()) {
        $sent = wpc_settings_save_prewarm_dispatch();
        if (!$sent) {
            $GLOBALS['wpc_settings_save_failed'] = true;
        }
        wpc_cache_first_log('settings-save-job', $job, '', ['attempt' => 1, 'ok' => $sent ? 1 : 0, 'retry_at' => 0, 'unfenced' => 1]);
        return $sent;
    }
    if (in_array($job, WPC_SETTINGS_SAVE_WARM_JOBS, true) && !wpc_settings_save_warm_context()) {
        $handed = wpc_settings_save_cron_handoff($job, $args);
        wpc_cache_first_log('settings-save-job', $job, '', ['attempt' => 1, 'ok' => 0, 'retry_at' => 0, 'unfenced' => 1, 'handoff' => $handed ? 1 : 0]);
        return $handed;
    }
    $outer = [];
    foreach (['wpc_settings_save_guard', 'wpc_settings_save_active', 'wpc_settings_save_queued', 'wpc_settings_save_running'] as $name) {
        if (array_key_exists($name, $GLOBALS)) {
            $outer[$name] = $GLOBALS[$name];
        }
    }
    unset($GLOBALS['wpc_settings_save_active']);
    $GLOBALS['wpc_settings_save_running'] = true;
    $GLOBALS['wpc_settings_save_inline_job'] = true;
    $result = false;
    try {
        $result = wpc_settings_save_run_job($job, $args);
    } catch (\Throwable $e) {
        wpc_cache_first_log('settings-save-job-exception', $job, '', ['type' => get_class($e)]);
    } finally {
        unset($GLOBALS['wpc_settings_save_guard'], $GLOBALS['wpc_settings_save_active'], $GLOBALS['wpc_settings_save_queued'], $GLOBALS['wpc_settings_save_running'], $GLOBALS['wpc_settings_save_inline_job']);
        foreach ($outer as $name => $value) {
            $GLOBALS[$name] = $value;
        }
    }
    $ok = (bool) $result;
    $warm = in_array($job, WPC_SETTINGS_SAVE_WARM_JOBS, true);
    if ($warm) {
        $key = basename(wpc_settings_save_job_path($job, $args));
        $owed = (array) get_option('wpc_settings_save_unqueued', []);
        $owing = !empty($GLOBALS['wpc_settings_save_restoring_intent']) || isset($owed[$key]);
    }
    if ($warm && ($result === null || (!$ok && $owing))) {
        $since = $owing ? (int) ($owed[$key][2] ?? 0) : 0;
        $since = ($since > HOUR_IN_SECONDS && $since <= time()) ? $since : time();
        $drop = time() - $since >= HOUR_IN_SECONDS;
        wpc_settings_save_owed_edit('wpc_settings_save_unqueued', function ($owed) use ($key, $job, $args, $since, $drop) {
            if ($drop) {
                unset($owed[$key]);
            } else {
                $owed[$key] = [$job, $args, $since];
            }
            return $owed;
        });
        if ($drop) {
            wpc_settings_save_drop_notice($job);
            wpc_cache_first_log('settings-save-job-dropped', $job, '', ['attempt' => 1, 'failures' => 0, 'owed_since' => $since, 'unfenced' => 1]);
        }
        wpc_cache_first_log('settings-save-job', $job, '', ['attempt' => 1, 'ok' => 0, 'retry_at' => 0, 'unfenced' => 1, 'deferred' => 1]);
        return false;
    }
    if ($warm && $ok) {
        wpc_settings_save_owed_settle($job, $args);
    }
    $done = $ok || $job === 'host-verify';
    if (!$done) {
        $GLOBALS['wpc_settings_save_failed'] = true;
    }
    wpc_cache_first_log('settings-save-job', $job, '', ['attempt' => 1, 'ok' => $ok ? 1 : 0, 'retry_at' => 0, 'unfenced' => 1]);
    return $done;
}

function wpc_settings_save_prewarm_dispatch()
{
    $settings = get_option(WPS_IC_SETTINGS);
    if (empty($settings['modern_image_delivery']) || $settings['modern_image_delivery'] != '1') {
        return true;
    }
    if (function_exists('wpc_loopback_token_mint') && class_exists('wps_ic_ajax') && method_exists('wps_ic_ajax', 'wpc_loopback_open_socket')
        && method_exists('wps_ic_ajax', 'wpc_loopback_read_answer') && method_exists('wps_ic_ajax', 'wpc_loopback_answer_queued')
        && !(function_exists('wpc_site_has_basic_auth') && wpc_site_has_basic_auth())) {
        $parts = wp_parse_url(admin_url('admin-ajax.php'));
        if (!empty($parts['host'])) {
            $https = ($parts['scheme'] ?? '') === 'https';
            $port = (int) ($parts['port'] ?? ($https ? 443 : 80));
            $path = (!empty($parts['path']) ? $parts['path'] : '/') . '?action=wpc_modern_delivery_prewarm&t=' . rawurlencode(wpc_loopback_token_mint('prewarm'));
            $request = "POST {$path} HTTP/1.1\r\nHost: {$parts['host']}\r\nContent-Length: 0\r\nConnection: close\r\nUser-Agent: WPCPrewarm/1.0\r\n\r\n";
            $socket = wps_ic_ajax::wpc_loopback_open_socket($parts['host'], $port, $https, 0.2);
            if ($socket) {
                stream_set_timeout($socket, 0, 100000);
                $sent = @fwrite($socket, $request) === strlen($request);
                $answer = $sent ? wps_ic_ajax::wpc_loopback_read_answer($socket, (float) apply_filters('wpc_loopback_confirm_timeout', 0.35, 'wpc_modern_delivery_prewarm', 0)) : '';
                fclose($socket);
                if (wps_ic_ajax::wpc_loopback_answer_queued($answer)) {
                    return true;
                }
            }
        }
    }
    return wpc_settings_save_cron_handoff('modern-prewarm', []);
}

function wpc_settings_save_cron_handoff($job, array $args, $track_owed = true)
{
    $event = [$job, $args, 0, ''];
    $handed = wp_next_scheduled('wpc_settings_save_job', $event)
        || wp_schedule_single_event(time(), 'wpc_settings_save_job', $event) === true;
    if ($handed && $track_owed) {
        $key = basename(wpc_settings_save_job_path($job, $args));
        wpc_settings_save_owed_edit('wpc_settings_save_unqueued', function ($owed) use ($key, $job, $args) {
            if (!isset($owed[$key])) {
                $owed[$key] = [$job, $args, time()];
            }
            return $owed;
        });
        $GLOBALS['wpc_settings_save_handed'][$key] = true;
    }
    return $handed;
}

function wpc_settings_save_owed_settle($job, array $args)
{
    $key = basename(wpc_settings_save_job_path($job, $args));
    wpc_settings_save_owed_edit('wpc_settings_save_unqueued', function ($owed) use ($key) {
        unset($owed[$key]);
        return $owed;
    });
}

function wpc_settings_save_job_path($job, array $args)
{
    $site = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 1;
    return wpc_settings_save_directory() . '/' . $site . '-' . ($job === '' ? '*' : md5(serialize([$job, $args]))) . '.php';
}

function wpc_settings_save_job_read($file)
{
    $entry = json_decode(substr((string) @file_get_contents($file), strlen("<?php exit; ?>\n")), true);
    return is_array($entry) && isset($entry['job'], $entry['args'], $entry['attempt'], $entry['at'], $entry['receipt']) ? $entry : null;
}

function wpc_settings_save_job_write($file, array $entry)
{
    $json = json_encode($entry, JSON_INVALID_UTF8_SUBSTITUTE);
    $tmp = $json !== false ? @wpc_host_call('tempnam', dirname($file), 'save-') : false;
    if (!$tmp) {
        return false;
    }
    $ok = wpc_fs_put($tmp, "<?php exit; ?>\n" . $json) !== false && @rename($tmp, $file);
    if (!$ok) {
        @unlink($tmp);
    }
    return $ok;
}

function wpc_settings_save_jobs()
{
    $jobs = [];
    foreach ((array) wpc_glob(wpc_settings_save_job_path('', []), GLOB_NOSORT) as $file) {
        $entry = wpc_settings_save_job_read($file);
        if ($entry) {
            $jobs[] = $entry;
        }
    }
    usort($jobs, function ($a, $b) {
        return $a['at'] <=> $b['at'];
    });
    return $jobs;
}

function wpc_settings_save_event_args(array $entry)
{
    return [$entry['job'], $entry['args'], $entry['attempt'], $entry['receipt']];
}

function wpc_settings_save_arm(array $entry)
{
    $event = wpc_settings_save_event_args($entry);
    return wp_next_scheduled('wpc_settings_save_job', $event)
        || wp_schedule_single_event(max(time(), $entry['at']), 'wpc_settings_save_job', $event) === true;
}

function wpc_settings_save_rearm($report_failure = false)
{
    $owed = (array) get_option('wpc_settings_save_unqueued', []);
    if ($owed) {
        $restored = [];
        $GLOBALS['wpc_settings_save_restoring_intent'] = true;
        unset($GLOBALS['wpc_settings_save_handed']);
        try {
            foreach ($owed as $key => $event) {
                if (wpc_settings_save_queue($event[0], $event[1]) && empty($GLOBALS['wpc_settings_save_handed'][$key])) {
                    $restored[$key] = true;
                }
            }
        } finally {
            unset($GLOBALS['wpc_settings_save_restoring_intent'], $GLOBALS['wpc_settings_save_handed']);
        }
        wpc_settings_save_owed_edit('wpc_settings_save_unqueued', function ($current) use ($restored) {
            return array_diff_key($current, $restored);
        });
    }
    $jobs = wpc_settings_save_jobs();
    foreach ($jobs as $entry) {
        if (!wpc_settings_save_arm($entry) && $report_failure) {
            $GLOBALS['wpc_settings_save_failed'] = true;
        }
    }
    if ($jobs) {
        wpc_settings_save_register_dispatch();
    }
}

function wpc_settings_save_job($job, array $args, $attempt, $receipt = '')
{
    $file = wpc_settings_save_job_path($job, $args);
    $entry = wpc_settings_save_job_read($file);
    if (!$entry && $receipt === '') {
        if (function_exists('wpc_cron_lane_load_core')) {
            wpc_cron_lane_load_core();
        }
        wpc_settings_save_queue($job, $args);
        $entry = wpc_settings_save_job_read($file);
    }
    if (!$entry || ($receipt !== '' && ($entry['receipt'] !== $receipt || $entry['attempt'] > $attempt))) {
        return false;
    }
    $event = wpc_settings_save_event_args($entry);
    $next = $entry;
    $next['attempt']++;
    $next['failures'] = (int) ($entry['failures'] ?? 0);
    $next['at'] = time() + min(900, 5 * (1 << min(8, $entry['attempt'])));
    $lock = 'settings-save-' . $job;
    $ok = false;
    $counted = false;
    $authFinal = false;
    $previous_failure = $GLOBALS['wpc_settings_save_failed'] ?? null;
    unset($GLOBALS['wpc_settings_save_failed'], $GLOBALS['wpc_settings_save_auth_refused']);
    $running = wpc_worker_lock($lock, 0);
    if ($running) {
        $current = wpc_settings_save_job_read($file);
        if ($current !== $entry) {
            wpc_worker_unlock($lock);
            if ($previous_failure !== null) {
                $GLOBALS['wpc_settings_save_failed'] = $previous_failure;
            }
            return false;
        }
        $save_guard = wpc_settings_save_lock('pages', LOCK_SH | LOCK_NB);
        if ($save_guard) {
            fclose($save_guard);
            if ($job === 'cf-rules') {
                $next['at'] = time() + HOUR_IN_SECONDS + 30;
            }
        }
        wpc_settings_save_arm($next);
        try {
            if (function_exists('wpc_cron_lane_load_core')) {
                wpc_cron_lane_load_core();
            }
            $GLOBALS['wpc_settings_save_running'] = true;
            $result = $save_guard !== false && (!in_array($job, WPC_SETTINGS_SAVE_WARM_JOBS, true) || wpc_settings_save_warm_context())
                ? wpc_settings_save_run_job($job, $args) : null;
            $ok = (bool) $result && empty($GLOBALS['wpc_settings_save_failed']);
            $counted = $result !== null && !$ok;
            $authFinal = $counted && !empty($GLOBALS['wpc_settings_save_auth_refused'])
                && in_array($job, ['edge-urls', 'edge-html', 'edge-full'], true)
                && !(function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_edge_auth_final'));
        } catch (\Throwable $e) {
            $counted = true;
            wpc_cache_first_log('settings-save-job-exception', $job, '', ['type' => get_class($e)]);
        } finally {
            unset($GLOBALS['wpc_settings_save_running']);
        }
    }
    unset($GLOBALS['wpc_settings_save_auth_refused']);
    if ($previous_failure === null) {
        unset($GLOBALS['wpc_settings_save_failed']);
    } else {
        $GLOBALS['wpc_settings_save_failed'] = $previous_failure;
    }
    $cancel = [$event];
    $dropped = false;
    $queue = wpc_settings_save_lock('queue', LOCK_EX);
    if ($queue) {
        $current = wpc_settings_save_job_read($file);
        if ($ok && $current && $current['receipt'] === $entry['receipt']) {
            $ok = @unlink($file);
            if ($ok) {
                $cancel[] = wpc_settings_save_event_args($current);
            }
        } elseif (!$ok && $current === $entry) {
            $next['failures'] += $counted ? 1 : 0;
            if ($counted && ($authFinal || $next['failures'] >= WPC_SETTINGS_SAVE_JOB_ATTEMPTS) && @unlink($file)) {
                $dropped = true;
                wpc_settings_save_drop_notice($job);
                $cancel[] = wpc_settings_save_event_args($next);
            } else {
                wpc_settings_save_job_write($file, $next);
            }
        }
        fclose($queue);
    } else {
        $ok = false;
    }
    if ($running) {
        wpc_worker_unlock($lock);
    }
    if (($ok || $dropped) && in_array($job, WPC_SETTINGS_SAVE_WARM_JOBS, true)) {
        wpc_settings_save_owed_settle($job, $args);
    }
    if ($ok) {
        $cancel[] = wpc_settings_save_event_args($next);
    }
    foreach ($cancel as $event) {
        $scheduled = wp_next_scheduled('wpc_settings_save_job', $event);
        if ($scheduled) {
            wp_unschedule_event($scheduled, 'wpc_settings_save_job', $event);
        }
    }
    if (!$ok && ($current = wpc_settings_save_job_read($file))) {
        wpc_settings_save_arm($current);
        wpc_settings_save_register_dispatch();
    }
    wpc_cache_first_log('settings-save-job', $job, '', [
        'attempt' => $next['attempt'], 'ok' => $ok ? 1 : 0,
        'retry_at' => $ok || $dropped ? 0 : $next['at'],
    ]);
    if ($dropped) {
        wpc_cache_first_log('settings-save-job-dropped', $job, '', ['attempt' => $next['attempt'], 'failures' => $next['failures']] + ($authFinal ? ['reason' => 'auth'] : []));
    }
    return $ok;
}

function wpc_settings_save_register_dispatch()
{
    static $registered = false;
    if (!$registered && PHP_SAPI !== 'cli'
        && (wpc_settings_save_request() || wpc_settings_save_active() || (defined('DOING_CRON') && DOING_CRON))) {
        $registered = true;
        register_shutdown_function('wpc_settings_save_dispatch');
    }
}

function wpc_settings_save_dispatch()
{
    static $ran = false;
    if ($ran || !wpc_settings_save_jobs()) {
        return;
    }
    $ran = true;
    if (!empty($GLOBALS['wpc_response_released']) || wpc_finish_request()) {
        wpc_settings_save_drain(true);
    } elseif (!wpc_settings_save_loopback()) {
        wpc_cache_first_log('settings-save-dispatch-unavailable', '', '', []);
    }
}

function wpc_settings_save_loopback()
{
    if (!class_exists('wps_ic_ajax') || !function_exists('wp_salt') || !function_exists('admin_url')) {
        return false;
    }
    $parts = wp_parse_url(admin_url('admin-ajax.php'));
    if (empty($parts['host']) || empty($parts['path'])) {
        return false;
    }
    $host = $parts['host'];
    $https = ($parts['scheme'] ?? '') === 'https';
    $port = (int) ($parts['port'] ?? ($https ? 443 : 80));
    $ts = time();
    $blog = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 0;
    $nonce = wpc_settings_save_loopback_nonce();
    $payload = ['action' => 'wpc_settings_save_drain', 'at' => $ts, 'blog' => $blog, 'nonce' => $nonce,
        'sig' => wpc_settings_save_loopback_sig($blog, $nonce, $ts)];
    $socket = wps_ic_ajax::wpc_loopback_open_socket($host, $port, $https, 0.2);
    if ($socket) {
        $body = http_build_query($payload);
        $request = "POST {$parts['path']} HTTP/1.1\r\nHost: {$host}\r\nConnection: close\r\n"
            . "Content-Type: application/x-www-form-urlencoded\r\nContent-Length: " . strlen($body) . "\r\n\r\n" . $body;
        stream_set_timeout($socket, 0, 100000);
        $sent = @fwrite($socket, $request) === strlen($request);
        $answer = $sent ? wps_ic_ajax::wpc_loopback_read_answer($socket, 0.35) : '';
        fclose($socket);
        if (wps_ic_ajax::wpc_loopback_answer_queued($answer)) {
            return true;
        }
    }
    $result = wp_remote_post(admin_url('admin-ajax.php'), [
        'timeout' => 1, 'redirection' => 0, 'body' => $payload,
    ]);
    return wpc_settings_save_http_ok($result) && trim(wp_remote_retrieve_body($result)) === 'queued';
}

function wpc_settings_save_loopback_nonce()
{
    try {
        return bin2hex(random_bytes(8));
    } catch (\Throwable $e) {
        return substr(hash('sha256', uniqid((string) mt_rand(), true) . microtime(true) . wpc_host_call('getmypid')), 0, 16);
    }
}

function wpc_settings_save_loopback_sig($blog, $nonce, $ts)
{
    return hash_hmac('sha256', 'settings-save:' . (int) $blog . ':' . $nonce . ':' . (int) $ts, wp_salt('auth'));
}

function wpc_settings_save_loopback_claim($blog, $nonce)
{
    $dir = wpc_settings_save_directory();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return null;
    }
    $file = $dir . '/loopback-' . substr(hash('sha256', (int) $blog . ':' . $nonce), 0, 32) . '.claim';
    $handle = @fopen($file, 'xb');
    if (!$handle) {
        return is_file($file) ? false : null;
    }
    fclose($handle);
    foreach ((array) wpc_glob($dir . '/loopback-*.claim', GLOB_NOSORT) as $old) {
        if ((int) @filemtime($old) < time() - 300) {
            @unlink($old);
        }
    }
    return true;
}

function wpc_settings_save_loopback_handler()
{
    $ts = (int) ($_POST['at'] ?? 0);
    $sig = $_POST['sig'] ?? null;
    $nonce = $_POST['nonce'] ?? null;
    $blog = $_POST['blog'] ?? null;
    $here = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 0;
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || abs(time() - $ts) > 60 || !is_string($sig)
        || !is_string($nonce) || !preg_match('/^[a-f0-9]{16,64}$/', $nonce) || !is_scalar($blog) || (string) $blog !== (string) $here
        || !hash_equals(wpc_settings_save_loopback_sig($here, $nonce, $ts), $sig)) {
        wp_send_json_error(null, 403);
    }
    $claim = wpc_settings_save_loopback_claim($here, $nonce);
    wpc_host_call('ignore_user_abort', true);
    $seen = $claim === false;
    if ($claim === true) {
        $GLOBALS['wpc_signed_wake_request'] = true;
    }
    status_header(202);
    if (!headers_sent()) {
        header('Content-Type: text/plain; charset=UTF-8');
        header('Content-Length: 6');
    }
    echo 'queued';
    if (!wpc_finish_request()) {
        wpc_close_output_buffers(true);
        flush();
    }
    if (!$seen) {
        wpc_settings_save_drain(true);
    }
    exit;
}

function wpc_settings_save_drain($continue = false)
{
    $lock = wpc_settings_save_lock('drain', LOCK_EX | LOCK_NB);
    if (!$lock) {
        return;
    }
    wpc_host_call('ignore_user_abort', true);
    $deadline = microtime(true) + 20;
    try {
        do {
            $jobs = wpc_settings_save_jobs();
            if (!$jobs) {
                return;
            }
            foreach ($jobs as $entry) {
                if ($entry['at'] > time() || microtime(true) >= $deadline) {
                    break;
                }
                wpc_settings_save_job(...wpc_settings_save_event_args($entry));
            }
            if (!$continue || microtime(true) >= $deadline) {
                break;
            }
            $next = wpc_settings_save_jobs();
            if (!$next) {
                return;
            }
            if ($next[0]['at'] >= $deadline) {
                break;
            }
            if ($next[0]['at'] > time()) {
                sleep(min(5, $next[0]['at'] - time()));
            }
        } while (microtime(true) < $deadline);
    } finally {
        fclose($lock);
    }
    $left = $continue ? wpc_settings_save_jobs() : [];
    if (!$left) {
        return;
    }
    if ($left[0]['at'] > time() + 20) {
        foreach ($left as $entry) {
            wpc_settings_save_arm($entry);
        }
        return;
    }
    if (!wpc_settings_save_loopback()) {
        wpc_settings_save_rearm();
        wpc_cache_first_log('settings-save-dispatch-unavailable', '', '', []);
    }
}

function wpc_settings_save_recover()
{
    if (!wpc_settings_save_jobs() && !get_option('wpc_settings_save_unqueued')) {
        return;
    }
    if (defined('DOING_CRON') && DOING_CRON) {
        wpc_settings_save_drain();
    }
    if (PHP_SAPI !== 'cli' && function_exists('current_user_can') && current_user_can('manage_wpc_settings')) {
        wpc_settings_save_rearm();
        register_shutdown_function('wpc_settings_save_dispatch');
    }
}

function wpc_settings_save_drop_notice($job)
{
    if (in_array($job, WPC_SETTINGS_SAVE_WARM_JOBS, true)) {
        return;
    }
    wpc_settings_save_owed_edit('wpc_settings_save_dropped', function ($dropped) use ($job) {
        return array_values(array_unique(array_merge($dropped, [$job])));
    });
}

function wpc_settings_save_owes_invalidation()
{
    foreach ((array) get_option('wpc_settings_save_unqueued', []) as $event) {
        if (!in_array($event[0] ?? '', WPC_SETTINGS_SAVE_WARM_JOBS, true)) {
            return true;
        }
    }
    return false;
}

function wpc_settings_save_pending_invalidation($gating = false)
{
    return wpc_settings_save_owes_invalidation() || wpc_settings_save_jobs_include(['local-purge', 'foreign-purge',
        'integration-purge', 'fleet-purge', 'host-purge', 'host-verify',
        'varnish', 'breeze', 'edge-urls', 'edge-html', 'edge-full', 'cf-rules', 'settings-effects'], $gating);
}

function wpc_settings_save_dropped_notice()
{
    $names = [];
    wpc_settings_save_owed_edit('wpc_settings_save_dropped', function ($dropped) use (&$names) {
        $names = array_values(array_filter(array_map('strval', $dropped)));
        if ($names && !delete_option('wpc_settings_save_dropped')) {
            $names = [];
        }
        return null;
    });
    if (!$names) {
        return null;
    }
    return ['dropped' => true, 'message' => 'Part of the last cache update did not complete. Save again or purge the cache to apply it.'];
}

function wpc_settings_save_reply(array $data = [])
{
    if (!empty($GLOBALS['wpc_settings_save_failed'])) {
        
        
        
        
        wp_send_json_error(isset($data['saved']) ? ['saved' => $data['saved'], 'purge' => 'incomplete'] : null);
    }
    $dropped = wpc_settings_save_dropped_notice();
    if ($dropped) {
        
        wp_send_json_error($dropped + (isset($data['saved']) ? ['saved' => $data['saved']] : []));
    }
    $guard = wpc_settings_save_lock('pages', LOCK_SH | LOCK_NB);
    $pending = !$guard || wpc_settings_save_pending_invalidation();
    if ($guard) {
        fclose($guard);
    }
    if ($pending) {
        wp_send_json_error(['pending' => true], 202);
    }
    wp_send_json_success($data);
}

function wpc_settings_save_operation_ok($result)
{
    return $result !== false && !is_wp_error($result)
        && !(is_array($result) && array_key_exists('success', $result) && !$result['success']);
}

function wpc_settings_save_http_ok($result)
{
    $code = is_wp_error($result) ? 0 : (int) wp_remote_retrieve_response_code($result);
    return $code >= 200 && $code < 300;
}

function wpc_settings_save_relay_reply($result, array $data = [])
{
    if (is_string($result)) {
        $result = json_decode($result, true);
    }
    if (is_object($result) && !is_wp_error($result)) {
        $result = (array) $result;
    }
    if (is_array($result) && isset($result['response'], $result['body']) && wpc_settings_save_http_ok($result)) {
        $result = json_decode($result['body'], true);
    }
    if (is_array($result) && !empty(((array) ($result['data'] ?? []))['pending'])) {
        wp_send_json_error(['pending' => true], 202);
    }
    $dropped = wpc_settings_save_dropped_notice();
    if (!$dropped && ($result === true || (is_array($result) && ($result['success'] ?? false) === true))) {
        wp_send_json_success($data);
    }
    wp_send_json_error($dropped);
}

function wpc_settings_save_cf_changes($changes)
{
    $cf = get_option(WPS_IC_CF);
    if (!is_array($cf) || !$cf || !is_array($changes)) {
        return false;
    }
    $next = $cf;
    $next['settings'] = $cf['settings'] ?? ['assets' => '1', 'edge-cache' => 'all', 'cdn' => '1'];
    foreach (array_intersect_key($changes, array_flip(['cdn', 'assets', 'edge-cache'])) as $key => $value) {
        if (!is_scalar($value)) {
            continue;
        }
        $next['settings'][$key] = $key === 'edge-cache'
            ? wps_ic_cf_rules::edge_mode_saved((string) $value, $next['settings'][$key] ?? 'home')
            : ((string) $value === '1' ? '1' : '0');
    }
    if ($next === $cf) {
        return false;
    }
    wpc_save_cf_changed(true);
    if (!update_option(WPS_IC_CF, $next)) {
        $GLOBALS['wpc_settings_save_failed'] = true;
        return false;
    }
    return true;
}

function wpc_settings_save_cf_invalidate()
{
    wpc_delivery_config_version_flip(true);
    wpc_settings_save_queue('cf-rules');
    wpc_settings_save_queue('edge-full');
}

function wpc_settings_save_jobs_include(array $kinds, $gating = false)
{
    foreach (wpc_settings_save_jobs() as $entry) {
        if ($gating && $entry['job'] === 'cf-rules' && (int) ($entry['failures'] ?? 0) > 0) {
            continue;
        }
        if (in_array($entry['job'], $kinds, true)) {
            return true;
        }
    }
    return false;
}

function wpc_settings_save_foreign_cache()
{
    $integrations = get_option('wps_ic_integrations', []);
    foreach (($integrations['admin_hooks'] ?? []) as $hooks) {
        if (isset($hooks['wps_ic_purge_all_cache'])) {
            return true;
        }
    }
    return function_exists('has_action') && has_action('wps_ic_purge_all_cache');
}

function wpc_settings_save_remote_cache()
{
    $cf = get_option(WPS_IC_CF);
    return (!empty($cf['zone']) && !empty($cf['token'])) || class_exists('WpeCommon')
        || defined('LSCWP_V') || defined('WPHB_VERSION') || defined('BREEZE_VERSION')
        || function_exists('rocket_clean_domain') || wpc_settings_save_foreign_cache()
        || (function_exists('wpc_host_cache_detected') && wpc_host_cache_detected())
        || apply_filters('wpc_host_cache_generic_purge', false, home_url('/'))
        || (class_exists('wps_ic_cache_integrations')
            && wps_ic_cache_integrations::varnishInFront((array) apply_filters('wps_ic_varnish_ips', [])) !== '');
}

function wpc_settings_save_keep_bundles()
{
    if (get_option('wpc_settings_save_bundle_hold')) {
        return true;
    }
    if (wpc_settings_save_remote_cache()) {
        if (wpc_settings_save_active()) {
            update_option('wpc_settings_save_bundle_hold', 1, false);
        }
        return true;
    }
    return false;
}

function wpc_settings_save_changed_keys(array $before, array $after)
{
    $keys = [];
    foreach ($after as $name => $value) {
        if (($before[$name] ?? null) === $value) {
            continue;
        }
        if (is_array($value)) {
            foreach ($value as $part => $setting) {
                if (($before[$name][$part] ?? null) !== $setting) {
                    $keys[] = $name . ',' . $part;
                }
            }
        } else {
            $keys[] = $name;
        }
    }
    return $keys;
}

function wpc_settings_save_effects(array $before, array $keys, $preset = false, $cf_changed = false)
{
    $after = (array) get_option(WPS_IC_SETTINGS);
    $keys = array_values(array_unique(array_merge($keys, wpc_settings_save_changed_keys($before, $after))));
    if (($after['replace-fonts'] ?? '') === 'local'
        && (!get_option(WPS_IC_FONTS_MAP) || get_option('wpc_font_localization_pending'))) {
        if (!get_option('wpc_font_localization_pending')) {
            update_option('wpc_font_localization_pending', wp_generate_password(20, false, false), false);
        }
        wpc_set_state_notice('font_localization', 'info', __('Localizing fonts', WPS_IC_TEXTDOMAIN));
        wpc_settings_save_queue('fonts');
    }
    if ($cf_changed) {
        wpc_settings_save_cf_invalidate();
    }
    if (($before['live-cdn'] ?? '') !== ($after['live-cdn'] ?? '')) {
        if (class_exists('wps_ic_ajax')) {
            wps_ic_ajax::wpc_fleet_frontend_purge('settings save');
        }
    }
    if (empty($before['modern_image_delivery']) && !empty($after['modern_image_delivery'])
        && !(function_exists('wpc_site_has_basic_auth') && wpc_site_has_basic_auth())) {
        wpc_settings_save_queue('modern-prewarm');
    }
    if (class_exists('WPC_Delivery_Resolver') && array_intersect($keys, [
        'live-cdn', 'wpc_nextgen', 'wpc_delivery_override', 'serve,jpg', 'serve,png', 'serve,gif', 'serve,svg', 'css', 'js', 'fonts',
    ])) {
        WPC_Delivery_Resolver::queue_settings_verify();
    }
    if ($before !== $after || $cf_changed || $preset) {
        $keep = wpc_save_is_crit_enable_only();
        if (!$keep && class_exists('wps_ic_cache_integrations')) {
            $retired = wps_ic_cache_integrations::purgeAll(false, true, false, true, true) !== false;
            if (!$retired) {
                $GLOBALS['wpc_settings_save_failed'] = true;
            }
            $preload_retired = wpc_cache_retire_entries(WP_CONTENT_DIR . '/cache/wp-preload', [], false, true);
            if (!$preload_retired) {
                wpc_settings_save_purge_failed('html');
            }
            delete_transient('wps_ic_css_cache');
            delete_option('wps_ic_modified_css_cache');
            delete_option('wps_ic_css_combined_cache');
            wps_ic_cache_integrations::purgeCombinedFiles();
            if (defined('BREEZE_VERSION') || class_exists('Breeze_PurgeCache')) {
                wpc_settings_save_queue('breeze');
            }
            $cf = get_option(WPS_IC_CF);
            if (!$cf_changed && !empty($cf['zone']) && !empty($cf['token'])) {
                if (apply_filters('wpc_cf_purge_html_full', false)) {
                    wpc_settings_save_queue('edge-full');
                } else {
                    wpc_settings_save_queue('edge-html', [false]);
                }
            }
            if ($retired && $preload_retired && class_exists('wps_rewriteLogic')) {
                $mode = wps_rewriteLogic::wpc_combined_crit_on($after) ? 'combined' : 'split';
                wpc_crit_mode_finish($mode);
            }
        }
        if (wpc_settings_save_queue('settings-effects', [$keys, get_option('wpc_crit_enable_save')])) {
            update_option('wpc_settings_save_effects_sig', wpc_delivery_config_signature(), false);
        }
    }
}

function wpc_settings_save_run_job($job, array $args)
{
    switch ($job) {
        case 'foreign-purge':
            if (class_exists('wps_ic_integrations') && !did_action('wps_ic_purge_all_cache')
                && function_exists('wpc_cron_lane_load_core')) {
                (new wps_ic_integrations())->add_admin_hooks();
            }
            $GLOBALS['wpc_settings_save_foreign_purge'] = true;
            $GLOBALS['wpc_settings_save_keep_dependencies'] = (bool) ($args[3] ?? false);
            try {
                if (!apply_filters('wpc_foreign_purge_enabled', true, $args[1])) {
                    return true;
                }
                return wpc_purge_foreign_caches($args[0], $args[1], true);
            } finally {
                unset($GLOBALS['wpc_settings_save_foreign_purge'], $GLOBALS['wpc_settings_save_keep_dependencies']);
            }
        case 'integration-purge':
            return wps_ic_cache_integrations::finishPurge(...array_merge($args, [true]));
        case 'integration-checks':
            return (new wps_ic_integrations())->init(true);
        case 'static-serve-retry':
            return wpc_static_serve_ols_retry(true);
        case 'cname-reverify':
            return function_exists('wpc_v2_admin_cname_reverify') ? wpc_v2_admin_cname_reverify(true) : true;
        case 'host-purge':
            $result = wpc_host_cache_purge_url($args[0], $args[1], $args[2], array_merge($args[3], ['settings-save' => true]));
            if (isset($result['throttled']) || in_array('error', $result, true)) {
                return false;
            }
            return !empty($args[3]['verified-retry']) || !array_diff($result, ['owned', 'no-url-api', 'root-refused'])
                || wpc_settings_save_queue('host-verify', [$args[0], time()]);
        case 'host-verify':
            if (wpc_settings_save_inner_purges_pending() || wpc_settings_save_jobs_include(['edge-urls', 'edge-html', 'edge-full'])) {
                return null;
            }
            if (wpc_host_cache_save_verified($args[0], $args[1])) {
                return true;
            }
            wpc_settings_save_queue('host-purge', [$args[0], 'dcv-flip', null, ['verified-retry' => true]]);
            $cf = get_option(WPS_IC_CF);
            if (!empty($cf['zone']) && !empty($cf['token'])) {
                wpc_settings_save_queue('edge-html', [false]);
            }
            return false;
        case 'varnish':
            return wps_ic_cache_integrations::purgeVarnish($args[0], $args[1], $args[2] ?? '', true);
        case 'fleet-purge':
            if (!wps_ic_ajax::wpc_fleet_purge_layers($args[0], true, true)) {
                return false;
            }
            if ($args[1]) {
                return true;
            }
            return apply_filters('wpc_cf_purge_html_full', false)
                ? wpc_settings_save_queue('edge-full')
                : wpc_settings_save_queue('edge-html', [false]);
        case 'edge-urls':
            if (wpc_settings_save_edge_waits()) {
                return null;
            }
            $result = wps_ic_cache::purgeEdgeHtmlUrls($args[0], true, true);
            return $result !== null && $result !== false;
        case 'edge-html':
            if (wpc_settings_save_edge_waits()) {
                return null;
            }
            $result = wps_ic_cache::cfPurgeAllHtml(true, $args[0]);
            return $result !== null && $result !== false;
        case 'edge-full':
            if (wpc_settings_save_edge_waits()) {
                return null;
            }
            $cf = get_option(WPS_IC_CF);
            if (empty($cf['zone']) || empty($cf['token'])) {
                return true;
            }
            $result = (new WPC_CloudflareAPI($cf['token']))->purgeSiteHosts($cf['zone']);
            return $result === null || (!is_wp_error($result) && !empty($result['success']));
        case 'cf-rules':
            return wpc_cf_rules_converge_event('settings-save');
        case 'breeze':
            if (defined('BREEZE_VERSION') && !wps_ic_ajax::purgeBreeze()) {
                return false;
            }
            do_action('breeze_clear_all_cache');
            return true;
        case 'cdn-purge':
            $account = get_option(WPS_IC_OPTIONS);
            if (empty($account['api_key'])) {
                return true;
            }
            (new wps_ic_cache())->purgeCDN(false);
            return true;
        case 'fonts':
            return wpc_settings_localize_fonts();
        case 'config-sync':
            if (!get_option('wpc_v2_settings_sync_pending') && !get_option('wpc_v2_config_sync_pending')
                && !get_option('wpc_v2_force_provision')) {
                return true;
            }
            wpc_v2_run_deferred_config_sync();
            return !get_option('wpc_v2_settings_sync_pending') && !get_option('wpc_v2_config_sync_pending');
        case 'delivery-verify':
            return WPC_Delivery_Resolver::cron_verify();
        case 'homepage-warm':
            if (!wpc_warm_url_queue_enabled()) {
                return true;
            }
            if (wpc_settings_save_pending_invalidation(true)) {
                return null;
            }
            return wpc_warm_url_fire(home_url('/'), null, true) === true;
        case 'modern-prewarm':
            $settings = get_option(WPS_IC_SETTINGS);
            if (empty($settings['modern_image_delivery']) || $settings['modern_image_delivery'] != '1') {
                return true;
            }
            if (wpc_under_pressure()) {
                return null;
            }
            if (!wpc_prewarm_claim()) {
                return null;
            }
            try {
                return wpc_modern_delivery_prewarm(true) !== false;
            } finally {
                wpc_prewarm_release();
            }
        case 'preset-activation':
            return (new wps_ic_preload_warmup())->optimizeSingle('home', true, false, false);
        case 'used-template-markers':
            return wps_cacheHtml::removeUsedTemplateMarkers();
        case 'settings-ledger':
            $file = wpc_settings_ledger_file();
            return $file !== '' && wpc_fs_put($file, $args[0], FILE_APPEND | LOCK_EX) !== false;
        case 'stale-walk':
            return !empty(wps_cacheHtml::wpc_stale_walk_cache_tree($args[0])['done']);
        case 'settings-effects':
            $keys = $args[0];
            if (wpc_crit_invalidate_on_settings_save($keys, true) === false) {
                return false;
            }
            if (in_array('font-display', $keys, true)) {
                if (!class_exists('wps_ic_fonts', false)) {
                    include_once WPS_IC_DIR . 'addons/fonts/fonts.class.php';
                }
                if ((new wps_ic_fonts())->rebakeFontDisplay(true) === false) {
                    return false;
                }
            }
            if (empty($args[1]) && wpc_settings_save_remote_cache()) {
                if (function_exists('rocket_clean_domain') && !wpc_settings_save_operation_ok(rocket_clean_domain())) {
                    return false;
                }
                if (defined('LSCWP_V')) {
                    do_action('litespeed_purge_all');
                }
                if (defined('WPHB_VERSION')) {
                    do_action('wphb_clear_page_cache');
                }
            }
            if (get_option('wpc_crit_enable_save') === ($args[1] ?? null)) {
                delete_option('wpc_crit_enable_save');
            }
            return true;
        case 'modern-reset':
            global $wpdb;
            $options = $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_wpc_failed_%' OR option_name LIKE '_transient_timeout_wpc_failed_%'");
            $meta = $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_wpc_optimize_attempts'");
            return $options !== false && $meta !== false;
        case 'tombstones':
            return wpc_cache_drain_tombstones();
        case 'combined-gc':
            if (!wpc_settings_save_keep_bundles()) {
                wps_ic_cache_integrations::removeFilesOlderThan(WPS_IC_COMBINE, 48 * HOUR_IN_SECONDS);
            }
            return true;
        case 'local-purge':
            if (!wpc_settings_save_begin()) {
                return null;
            }
            $GLOBALS['wpc_settings_save_recovering'] = true;
            try {
                if ($args[0] === 'integration') {
                    $ok = wps_ic_cache_integrations::purgeAll(false, true, false, true, true, false, 'render-flip') !== false;
                } else {
                    $ok = (new wps_cacheHtml())->removeCacheFiles('all', 'hard') !== false;
                }
            } finally {
                $finished = wpc_settings_save_end();
                unset($GLOBALS['wpc_settings_save_recovering']);
            }
            return $ok && $finished;
    }
    return false;
}

function wpc_settings_save_inner_purges_pending()
{
    return wpc_settings_save_jobs_include(['local-purge', 'foreign-purge', 'integration-purge', 'fleet-purge',
        'host-purge', 'varnish', 'breeze', 'cf-rules', 'settings-effects'], true);
}

function wpc_settings_save_edge_waits()
{
    return empty($GLOBALS['wpc_settings_save_inline_job']) && wpc_settings_save_inner_purges_pending();
}

function wpc_settings_save_legacy_reply(array $keys = [])
{
    $guard = wpc_settings_save_lock('pages', LOCK_SH | LOCK_NB);
    if ($guard) {
        if ($keys && get_option('wpc_settings_save_effects_sig') !== wpc_delivery_config_signature()) {
            if (wpc_settings_save_queue('settings-effects', [$keys, get_option('wpc_crit_enable_save')])) {
                update_option('wpc_settings_save_effects_sig', wpc_delivery_config_signature(), false);
                delete_option('wpc_crit_enable_save');
            }
        } elseif (!wpc_settings_save_pending_invalidation()) {
            delete_option('wpc_crit_enable_save');
        }
        fclose($guard);
    }
    wpc_settings_save_rearm(true);
    wpc_settings_save_reply();
}

function wpc_settings_localize_fonts()
{
    $settings = get_option(WPS_IC_SETTINGS);
    $pending = get_option('wpc_font_localization_pending');
    if (($settings['replace-fonts'] ?? '') === 'local' && $pending) {
        if (!class_exists('wps_ic_fonts', false)) {
            include_once WPS_IC_DIR . 'addons/fonts/fonts.class.php';
        }
        $result = (new wps_ic_fonts())->scanAndLocalize(home_url(), false, true);
        if ($result['failed'] !== '') {
            return false;
        }
        wp_cache_delete('wpc_font_localization_pending', 'options');
        if (get_option('wpc_font_localization_pending') !== $pending) {
            return true;
        }
        wpc_clear_state_notice('font_localization');
        delete_option('wpc_font_localization_pending');
        wps_ic_cache::removeHtmlCacheFiles('all', '', '', 'soft');
    }
    return true;
}

function wpc_cache_schedule_tombstones($delay = 30)
{
    if (wpc_settings_save_active()) {
        $queued = wpc_settings_save_queue('tombstones');
        if ($queued || wpc_settings_save_job_read(wpc_settings_save_job_path('tombstones', []))) {
            if (!wp_next_scheduled('wpc_cache_drain_tombstones')) {
                wp_schedule_single_event(time() + $delay, 'wpc_cache_drain_tombstones');
            }
            return true;
        }
    }
    return wp_next_scheduled('wpc_cache_drain_tombstones')
        || wp_schedule_single_event(time() + $delay, 'wpc_cache_drain_tombstones') === true;
}

function wpc_cache_retire_entries($root, array $keep = [], $include_hidden = false, $remove_root = false)
{
    $root = rtrim($root, '/');
    if (!is_dir($root)) {
        return true;
    }
    if ($remove_root && !wpc_fs_is_plugin_root($root) && (is_link($root) || wpc_fs_leaves_root($root))) {
        return true;
    }
    if (!wpc_cache_schedule_tombstones()) {
        return false;
    }
    $parent = $remove_root && !is_link($root) ? dirname($root) : $root;
    $sealed = $parent . '/.purging-wpc-' . substr(md5(uniqid('', true)), 0, 16);
    $open = $sealed . '.open';
    $payload = $open . '/entries';
    if (!@mkdir($payload, 0700, true)) {
        return false;
    }
    update_option('wpc_tombstones_due', 1, true);
    wpc_fs_put($open . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");

    $hidden = $remove_root && $parent !== $root && function_exists('glob') ? @glob($root . '/.?*', GLOB_NOSORT) : false;
    if (is_array($hidden) && array_diff($hidden, [$root . '/..']) === [] && @rename($root, $payload . '/' . basename($root))) {
        $ok = true;
    } else {
        $entries = @scandir($root, SCANDIR_SORT_NONE);
        $ok = $entries !== false;
        $stuck = [];
        foreach ((array) $entries as $entry) {
            if ($entry === '.' || $entry === '..' || (!$include_hidden && $entry[0] === '.')
                || strpos($entry, '.purging-') === 0 || in_array($entry, $keep, true)) {
                continue;
            }
            $source = $root . '/' . $entry;
            if (!@rename($source, $payload . '/' . $entry)) {
                clearstatcache(true, $source);
                if (is_dir($source)) {
                    wpc_fs_remove_tree($source, true);
                } else {
                    @unlink($source);
                }
                clearstatcache(true, $source);
                if (file_exists($source) || is_link($source)) {
                    $ok = false;
                    $stuck[] = $entry;
                }
            }
        }
        if ($entries === false || $stuck !== []) {
            wpc_cache_first_log('purge-retire-stuck', '', '', [
                'root' => defined('WP_CONTENT_DIR') ? str_replace(rtrim(WP_CONTENT_DIR, '/') . '/', '', $root) : $root,
                'step' => $entries === false ? 'scandir' : 'rename',
                'entries' => array_slice($stuck, 0, 5),
                'n' => count($stuck),
            ]);
        }
        if ($remove_root && $parent !== $root) {
            @rmdir($root);
        }
    }
    @rename($open, $sealed);
    $scheduled = wpc_cache_schedule_tombstones();
    if (!wpc_settings_save_active() && (function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) {
        static $registered = false;
        if (!$registered) {
            $registered = true;
            register_shutdown_function('wpc_cache_drain_tombstones_after_response');
        }
    } elseif (!wpc_settings_save_active() && (!is_admin() || wp_doing_ajax())) {
        register_shutdown_function('wpc_cache_drain_tombstones');
    }
    return $ok && $scheduled;
}

function wpc_cache_drain_tombstones_after_response()
{
    if (!empty($GLOBALS['wpc_response_released']) || wpc_finish_request()) {
        wpc_host_call('ignore_user_abort', true);
        wpc_cache_drain_tombstones();
    }
}

function wpc_cache_tombstone_discovery_prune($current)
{
    global $wpdb;
    if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'query') || !isset($wpdb->options)) {
        return;
    }
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name <> %s", $wpdb->esc_like('wpc_tombstone_discovery_') . '%', $current));
    if (function_exists('wp_cache_delete')) {
        wp_cache_delete('alloptions', 'options');
    }
}

function wpc_cache_tombstone_tick_register()
{
    if (!apply_filters('wpc_tombstone_tick', defined('WPC_TOMBSTONE_TICK') ? WPC_TOMBSTONE_TICK : true)) {
        return;
    }
    if (add_option('wpc_tombstone_discovery_' . WPC_PLUGIN_VERSION, 1, '', true)) {
        wpc_cache_tombstone_discovery_prune('wpc_tombstone_discovery_' . WPC_PLUGIN_VERSION);
        if (wpc_cache_tombstone_paths()) {
            update_option('wpc_tombstones_due', 1, true);
        } else {
            add_option('wpc_tombstones_due', 0, '', true);
        }
    }
    if (get_option('wpc_tombstones_due')) {
        add_action('shutdown', 'wpc_cache_tombstone_tick_shutdown', PHP_INT_MAX);
    }
}

function wpc_cache_tombstone_tick_shutdown()
{
    register_shutdown_function('wpc_cache_tombstone_tick');
}

function wpc_cache_tombstone_tick()
{
    if (!apply_filters('wpc_tombstone_tick', defined('WPC_TOMBSTONE_TICK') ? WPC_TOMBSTONE_TICK : true)
        || !empty($GLOBALS['wpc_settings_save_running']) || wpc_settings_save_active()
        || (function_exists('wpc_under_pressure') && wpc_under_pressure())) {
        return;
    }
    if (empty($GLOBALS['wpc_response_released'])) {
        if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)
            || (defined('DOING_CRON') && DOING_CRON) || (defined('WP_CLI') && WP_CLI)
            || !wpc_finish_request(true)) {
            return;
        }
    }
    wpc_host_call('ignore_user_abort', true);
    wpc_cache_drain_tombstones(true);
}

function wpc_cache_drain_tombstones($tick = false)
{
    $lock = wpc_settings_save_lock('tombstones', LOCK_EX | LOCK_NB, $unavailable);
    if (!$lock || ($unavailable && $tick)) {
        if ($lock) {
            fclose($lock);
        }
        return false;
    }
    try {
        if ($tick && time() - (int) get_option('wpc_tombstone_last_pass', 0) < 60) {
            return false;
        }
        update_option('wpc_tombstone_last_pass', time(), false);
        update_option('wpc_tombstones_due', 1, true);
        $complete = false;
        try {
            $complete = wpc_cache_drain_tombstones_claimed();
            if ($complete) {
                update_option('wpc_tombstones_due', 0, true);
                $complete = false;
                $complete = !wpc_cache_tombstone_paths();
            }
            return $complete;
        } finally {
            if (!$complete) {
                update_option('wpc_tombstones_due', 1, true);
            }
        }
    } finally {
        fclose($lock);
    }
}

function wpc_cache_tombstone_paths()
{
    $preload = WP_CONTENT_DIR . '/cache/wp-preload';
    $roots = [
        rtrim(WPS_IC_CACHE, '/') . '/.purging-*',
        rtrim(WPS_IC_CRITICAL, '/') . '/.purging-wpc-*',
        dirname($preload) . '/.purging-wpc-*',
        $preload . '/.purging-wpc-*',
    ];
    $paths = [];
    foreach ($roots as $pattern) {
        foreach ((array) wpc_glob($pattern, GLOB_NOSORT) as $path) {
            if (is_dir($path) || is_link($path)) {
                $paths[] = $path;
            }
        }
    }
    return $paths;
}

function wpc_cache_drain_tombstones_claimed()
{
    $paths = wpc_cache_tombstone_paths();
    if (!$paths) {
        return true;
    }
    if (empty($GLOBALS['wpc_settings_save_running'])) {
        wpc_cache_schedule_tombstones(120);
    }
    $drained = 0;
    $GLOBALS['wpc_tombstone_drain_deadline'] = microtime(true) + 10;
    try {
        foreach ($paths as $path) {
            if (microtime(true) > $GLOBALS['wpc_tombstone_drain_deadline']) {
                break;
            }
            if (substr($path, -5) === '.open' && time() - (int) @filemtime($path) < 300) {
                continue;
            }
            if (wpc_fs_remove_tree($path, true, true)) {
                $drained++;
            }
        }
    } finally {
        unset($GLOBALS['wpc_tombstone_drain_deadline']);
    }
    wpc_cache_first_log('purge-tombstone-drained', '', '', ['n' => $drained, 'pending' => count($paths) - $drained]);
    return $drained === count($paths);
}

if (function_exists('add_action')) {
    add_action('init', 'wpc_cache_tombstone_tick_register');
    add_action('wpc_settings_save_job', 'wpc_settings_save_job', 10, 4);
    add_action('wpc_cache_drain_tombstones', 'wpc_cache_drain_tombstones');
    add_action('admin_init', 'wpc_settings_save_recover', 90);
    add_action('wp_ajax_wpc_settings_save_drain', 'wpc_settings_save_loopback_handler');
    add_action('wp_ajax_nopriv_wpc_settings_save_drain', 'wpc_settings_save_loopback_handler');
}

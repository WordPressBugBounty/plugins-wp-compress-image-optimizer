<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cache/wpc-fs.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
if (is_file(__DIR__ . '/wpc-shim.php')) {
    include __DIR__ . '/wpc-shim.php';
}
if (is_file(__DIR__ . '/wpc-tls.php')) {
    include_once __DIR__ . '/wpc-tls.php';
}

if (!function_exists('wpc_crit_mode_pending')) {
    function wpc_crit_mode_pending_file()
    {
        return WP_CONTENT_DIR . '/cache/.wpc-settings-save/crit-mode.pending';
    }

    function wpc_crit_mode_pending()
    {
        $file = wpc_crit_mode_pending_file();
        clearstatcache(true, $file);
        return is_file($file);
    }
}

if (!function_exists('wpc_upgrade_in_progress')) {
    function wpc_upgrade_in_progress()
    {
        if (defined('ABSPATH')) {
            $maintenance = rtrim(ABSPATH, '/\\') . '/.maintenance';
            clearstatcache(true, $maintenance);
            if (is_file($maintenance)) {
                $body = (string) @file_get_contents($maintenance);
                $stamp = preg_match('/\$upgrading\s*=\s*([0-9]+)/', $body, $stamp) ? (int) $stamp[1] : (int) @filemtime($maintenance);
                if (time() - $stamp < 600) {
                    return true;
                }
            }
        }
        if (function_exists('get_site_transient') && get_site_transient('wpc_upgrade_in_progress')) {
            return true;
        }
        if (function_exists('get_option')) {
            foreach (['core_updater.lock' => 900, 'auto_updater.lock' => 3600] as $key => $ttl) {
                $lock = (int) get_option($key, 0);
                if ($lock > 0 && time() - $lock < $ttl) {
                    return true;
                }
            }
        }
        return false;
    }

    function wpc_self_loopback_blocked($url)
    {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
        if ($host === '') { return false; }
        $hosts = ['localhost', '127.0.0.1', '[::1]'];
        foreach (['home_url', 'site_url', 'admin_url'] as $resolver) {
            if (function_exists($resolver)) {
                $hosts[] = strtolower((string) parse_url($resolver('/'), PHP_URL_HOST));
            }
        }
        foreach (['WP_HOME', 'WP_SITEURL'] as $constant) {
            if (defined($constant)) {
                $hosts[] = strtolower((string) parse_url(constant($constant), PHP_URL_HOST));
            }
        }
        if (!empty($_SERVER['HTTP_HOST'])) {
            $hosts[] = strtolower((string) parse_url('http://' . $_SERVER['HTTP_HOST'], PHP_URL_HOST));
        }
        return in_array($host, $hosts, true) && wpc_upgrade_in_progress();
    }

    function wpc_upgrade_http_guard($pre, $args, $url)
    {
        if (!wpc_self_loopback_blocked($url)) { return $pre; }
        $own = rtrim(str_replace('\\', '/', dirname(__DIR__, 2)), '/') . '/';
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $function = $frame['function'] ?? '';
            $entry = in_array($function, ['wp_remote_get', 'wp_remote_post', 'wp_remote_head', 'wp_remote_request', 'wp_safe_remote_get', 'wp_safe_remote_post', 'wp_safe_remote_head', 'wp_safe_remote_request', 'download_url'], true)
                || (($frame['class'] ?? '') === 'WP_Http' && in_array($function, ['request', 'get', 'post', 'head'], true));
            $file = str_replace('\\', '/', $frame['file'] ?? '');
            if ($entry && strpos($file, $own) === 0 && strpos($file, $own . 'tests/') !== 0) {
                return new WP_Error('wpc_upgrade_in_progress', 'Upgrade in progress');
            }
        }
        return $pre;
    }

    function wpc_upgrade_begin($response, $extra = [])
    {
        if (!(function_exists('is_wp_error') && is_wp_error($response))) {
            set_site_transient('wpc_upgrade_in_progress', time(), 600);
        }
        return $response;
    }

    function wpc_upgrade_complete($upgrader = null, $extra = [])
    {
        delete_site_transient('wpc_upgrade_in_progress');
    }
}

if (!function_exists('wpc_request_page_key')) {

    function wpc_request_page_key($value)
    {
        if (!is_string($value) || strpos($value, '\\') !== false) {
            return '';
        }
        $key = wp_unslash($value);
        return preg_match('/\A[A-Za-z0-9_%~-]{1,255}\z/', $key) === 1 ? $key : '';
    }
}

if (!function_exists('wpc_fs_put')) {

    function wpc_fs_put($path, $data, $flags = 0)
    {
        $path = (string) $path;
        if ($path === '') {
            return false;
        }
        $append = (bool) ((int) $flags & FILE_APPEND);
        $lock   = (bool) ((int) $flags & LOCK_EX);
        $mode   = $append ? 'ab' : ($lock ? 'cb' : 'wb');
        $fh = @fopen($path, $mode);
        if (!$fh) {
            return false;
        }
        if ($lock && !@flock($fh, LOCK_EX | ((int) $flags & LOCK_NB))) {
            @fclose($fh);
            return false;
        }
        if ($lock && !$append) {
            if (!@ftruncate($fh, 0)) {
                @flock($fh, LOCK_UN);
                @fclose($fh);
                return false;
            }
            @rewind($fh);
        }
        if (is_resource($data)) {
            $done = @stream_copy_to_stream($data, $fh);
            $len  = $done;
        } else {
            $data = is_array($data) ? implode('', $data) : (string) $data;
            $len  = strlen($data);
            $done = 0;
            while ($done < $len) {
                $n = @fwrite($fh, substr($data, $done));
                if ($n === false || $n === 0) {
                    break;
                }
                $done += $n;
            }
        }
        if ($lock) {
            @flock($fh, LOCK_UN);
        }
        @fclose($fh);
        return ($done !== false && $done === $len) ? $done : false;
    }
}

if (!function_exists('wpc_fs_file_nonempty')) {

    function wpc_fs_file_nonempty($path)
    {
        clearstatcache(true, $path);
        return @is_file($path) && (int) @filesize($path) > 0;
    }
}

if (!function_exists('wpc_fs_update')) {

    function wpc_fs_update($path, $cb, $nonblock = false, &$wouldBlock = null, $lockFallback = false)
    {
        $wouldBlock = false;
        $path = (string) $path;
        if ($path === '' || !is_callable($cb)) {
            return [false, null];
        }
        $fh = @fopen($path, 'c+b');
        if (!$fh) {
            return [false, null];
        }
        if (!@flock($fh, $nonblock ? (LOCK_EX | LOCK_NB) : LOCK_EX, $blocked)) {
            $wouldBlock = !empty($blocked);
            @fclose($fh);
            if (!$wouldBlock && $lockFallback) {
                $out = $cb((string) @file_get_contents($path));
                $new = is_array($out) ? (isset($out[0]) ? $out[0] : null) : $out;
                $res = is_array($out) && array_key_exists(1, $out) ? $out[1] : null;
                return [$new === null || wpc_fs_put($path, (string) $new) !== false, $res];
            }
            return [false, null];
        }
        $cur = (string) @stream_get_contents($fh);
        $out = $cb($cur);
        $new = is_array($out) ? (isset($out[0]) ? $out[0] : null) : $out;
        $res = is_array($out) && array_key_exists(1, $out) ? $out[1] : null;
        $ok  = true;
        if ($new !== null) {
            $new = (string) $new;
            if (!@ftruncate($fh, 0) || !@rewind($fh)) {
                $ok = false;
            } else {
                $len = strlen($new);
                $done = 0;
                while ($done < $len) {
                    $n = @fwrite($fh, substr($new, $done));
                    if ($n === false || $n === 0) {
                        break;
                    }
                    $done += $n;
                }
                $ok = ($done === $len);
            }
        }
        @flock($fh, LOCK_UN);
        @fclose($fh);
        return [$ok, $res];
    }
}

if (!function_exists('wpc_fs_remove_link')) {

    function wpc_fs_remove_link($path)
    {
        return @unlink($path) || @rmdir($path);
    }
}

if (!function_exists('wpc_fs_plugin_roots')) {

    function wpc_fs_plugin_roots()
    {
        $roots = [defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/cache/wp-preload' : ''];
        foreach (['WPS_IC_CACHE', 'WPS_IC_CRITICAL', 'WPS_IC_COMBINE', 'WPS_IC_FONTS_DIR'] as $constant) {
            $roots[] = defined($constant) ? (string) constant($constant) : '';
        }
        $out = [];
        foreach ($roots as $root) {
            if ($root !== '') {
                $out[] = rtrim($root, '/');
            }
        }
        return $out;
    }
}

if (!function_exists('wpc_fs_is_plugin_root')) {

    function wpc_fs_is_plugin_root($dir)
    {
        return in_array(rtrim((string) $dir, '/'), wpc_fs_plugin_roots(), true);
    }
}

if (!function_exists('wpc_fs_leaves_root')) {

    function wpc_fs_leaves_root($dir)
    {
        $dir = rtrim(str_replace('\\', '/', (string) $dir), '/');
        $under = '';
        foreach (wpc_fs_plugin_roots() as $root) {
            $root = str_replace('\\', '/', $root);
            if (strpos($dir, $root . '/') === 0 && strlen($root) > strlen($under)) {
                $under = $root;
            }
        }
        if ($under === '') {
            return false;
        }
        $real = @realpath($dir);
        $realRoot = @realpath($under);
        if ($real === false || $realRoot === false) {
            return false;
        }
        return strpos(str_replace('\\', '/', $real) . '/', rtrim(str_replace('\\', '/', $realRoot), '/') . '/') !== 0;
    }
}

if (!function_exists('wpc_fs_link_below')) {

    function wpc_fs_link_below($root, $path)
    {
        $root = rtrim((string) $root, '/');
        $path = rtrim((string) $path, '/');
        if ($root === '' || strpos($path, $root . '/') !== 0) {
            return false;
        }
        $walk = $root;
        foreach (explode('/', substr($path, strlen($root) + 1)) as $part) {
            if ($part === '') {
                continue;
            }
            $walk .= '/' . $part;
            if (@is_link($walk)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('wpc_fs_remove_tree')) {

    function wpc_fs_remove_tree($dir, $nested = false, $tombstone = false)
    {
        static $refusal_logged = false;
        $dir = rtrim((string) $dir, '/');
        if ($dir === '') {
            return false;
        }
        if (@is_link($dir) && ($nested || !wpc_fs_is_plugin_root($dir))) {
            if ($nested) {
                return wpc_fs_remove_link($dir);
            }
            if (!$refusal_logged && function_exists('wpc_cache_first_log')) {
                $refusal_logged = true;
                wpc_cache_first_log('purge-link-refused', '', $dir, []);
            }
            return false;
        }
        if (!$nested && wpc_fs_leaves_root($dir)) {
            if (!$refusal_logged && function_exists('wpc_cache_first_log')) {
                $refusal_logged = true;
                wpc_cache_first_log('purge-link-refused', '', $dir, []);
            }
            return false;
        }
        $keep = (!$nested && defined('WPS_IC_CACHE') && $dir === rtrim((string) WPS_IC_CACHE, '/') && function_exists('wpc_flag_entries')) ? wpc_flag_entries() : [];
        foreach ((array) @scandir($dir) as $name) {
            $name = (string) $name;
            if ($name === '' || $name === '.' || $name === '..' || (!$tombstone && strpos($name, '.purging-') === 0)
                || (!$nested && $name[0] === '.') || in_array($name, $keep, true)) {
                continue;
            }
            if (!empty($GLOBALS['wpc_tombstone_drain_deadline']) && microtime(true) > $GLOBALS['wpc_tombstone_drain_deadline']) {
                return false;
            }
            $path = $dir . '/' . $name;
            is_dir($path) ? wpc_fs_remove_tree($path, true, $tombstone) : @unlink($path);
        }
        return @is_dir($dir) ? @rmdir($dir) : true;
    }
}

if (!function_exists('wpc_state_dir')) {

    function wpc_state_dir()
    {
        return defined('WP_CONTENT_DIR') ? rtrim((string) WP_CONTENT_DIR, '/') . '/cache/wpc-state' : '';
    }
}

if (!function_exists('wpc_belt_rx_dir')) {

    function wpc_belt_rx_dir()
    {
        $state = wpc_state_dir();
        return $state === '' ? '' : $state . '/belt-rx';
    }
}

if (!function_exists('wpc_state_sweep')) {

    function wpc_state_sweep($resume = true)
    {
        $removed = 0;
        try {
            $dir = wpc_belt_rx_dir();
            if ($dir === '' || !@is_dir($dir) || @is_link($dir)) {
                return 0;
            }
            $expiredBefore = time() - 86400;
            $deadline = microtime(true) + max(0.0, (float) (function_exists('apply_filters') ? apply_filters('wpc_state_sweep_secs', 3) : 3));
            $seen = 0;
            $partial = 0;
            foreach ((array) @scandir($dir) as $name) {
                $name = (string) $name;
                if ($name === '' || $name[0] === '.' || strpos($name, 'save-refused-') === 0) {
                    continue;
                }
                if ($seen > 0 && microtime(true) >= $deadline) {
                    $partial = 1;
                    break;
                }
                $seen++;
                $path = $dir . '/' . $name;
                if (@is_link($path) || !@is_file($path) || (int) @filemtime($path) >= $expiredBefore) {
                    continue;
                }
                if (@unlink($path)) {
                    $removed++;
                }
            }
            if ($partial && $resume && function_exists('wp_schedule_single_event')) {
                wp_schedule_single_event(time() + 60, 'wpc_state_sweep_hook');
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('state-swept', '', '', ['n' => $removed, 'seen' => $seen, 'partial' => $partial]);
            }
        } catch (\Throwable $e) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('state-sweep-failed', '', '', ['n' => $removed, 'err' => substr($e->getMessage(), 0, 120)]);
            }
        }
        return $removed;
    }
}

if (!function_exists('wpc_belt_rx_admit')) {

    function wpc_belt_rx_admit(array $events, $key, $uri = '')
    {
        $events = array_values(array_unique(array_map('strval', $events)));
        $dir = wpc_belt_rx_dir();
        if ($dir === '') {
            return ['admit' => $events, 'sampled' => false, 'kept' => false];
        }
        if ($events === []) {
            return ['admit' => [], 'sampled' => true];
        }
        $page = (string) $key !== '' ? (string) $key : (string) strtok((string) $uri, '?');
        $file = $dir . '/' . md5($page);
        $lastWritten = [];
        foreach (explode("\n", (string) @file_get_contents($file)) as $line) {
            $parts = explode(' ', trim($line));
            if (count($parts) === 2 && $parts[0] !== '' && ctype_digit($parts[1])) {
                $lastWritten[$parts[0]] = (int) $parts[1];
            }
        }
        $now = time();
        $admit = [];
        $kept = true;
        foreach ($events as $event) {
            if (isset($lastWritten[$event]) && ($now - $lastWritten[$event]) < 3600) {
                continue;
            }
            $lastWritten[$event] = $now;
            $admit[] = $event;
        }
        if ($admit !== []) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $body = '';
            foreach ($lastWritten as $event => $at) {
                $body .= $event . ' ' . $at . "\n";
            }
            $kept = wpc_fs_put($file, $body, LOCK_EX) !== false;
        }
        return ['admit' => $admit, 'sampled' => true, 'kept' => $kept];
    }
}

if (!defined('WPC_COPY_FAMILY_LOCALONLY')) {
    define('WPC_COPY_FAMILY_LOCALONLY', 'localonly_');
}
if (!defined('WPC_SHED_COPY_TTL')) {
    define('WPC_SHED_COPY_TTL', 120);
}

if (!defined('WPC_CC_NO_STORE')) {
    define('WPC_CC_NO_STORE', 'no-store, max-age=0');
}
if (!defined('WPC_CC_LOCAL_ONLY')) {
    define('WPC_CC_LOCAL_ONLY', 'private, max-age=0, must-revalidate');
}

if (!function_exists('wpc_image_source_exts')) {

    function wpc_image_source_exts()
    {
        return ['png', 'PNG', 'jpg', 'JPG', 'jpeg', 'JPEG', 'gif', 'GIF'];
    }
}

if (!function_exists('wpc_outranking_upload_names')) {

    function wpc_outranking_upload_names($dir, $rel)
    {
        $rel = str_replace('\\', '/', (string) $rel);
        $prefix = strpos($rel, '/') !== false ? substr($rel, 0, strrpos($rel, '/') + 1) : '';
        $own = strtolower((string) pathinfo($rel, PATHINFO_EXTENSION));
        $stem = preg_replace('/-scaled$/', '', (string) pathinfo($rel, PATHINFO_FILENAME));
        $names = [];
        foreach (wpc_image_source_exts() as $spelling) {
            if (strtolower($spelling) === $own) {
                break;
            }
            if (@is_file($dir . '/' . $stem . '.' . $spelling) || @is_file($dir . '/' . $stem . '-scaled.' . $spelling)) {
                $names[] = $prefix . $stem . '.' . $spelling;
                $names[] = $prefix . $stem . '-scaled.' . $spelling;
            }
        }
        return $names;
    }
}

if (!function_exists('wpc_consent_tokens')) {

    function wpc_consent_tokens($lower = false)
    {
        $tokens = [
            'gdpr-cookie-consent', 'cookie-law-info', 'cookieyes', 'complianz', 'cmplz',
            'cookie-notice', 'cookie-consent', 'moove_gdpr', 'osano', 'termly', 'iubenda',
            'wpl_cookie_consent', 'wpl_viewed_cookie', 'CookieConsent', 'cookiebot',
            'tarteaucitron', 'onetrust', 'quantcast', 'usercentrics', 'consently',
            'didomi', 'trustarc', 'truste.com', 'sourcepoint', 'axeptio', 'klaro', 'securiti.ai',
            'real-cookie-banner', 'devowl', 'realCookieBanner',
            'surecookie', 'ccm19', 'consentmanager.net', 'cookiefirst', 'cookiehub', 'cookie-script.com', 'cookieinformation',
        ];

        return $lower ? array_map('strtolower', $tokens) : $tokens;
    }
}

if (!function_exists('wpc_consent_family_tokens')) {

    function wpc_consent_family_tokens()
    {
        return array_values(array_unique(array_merge(wpc_consent_tokens(), ['cky-consent', 'cky-style', 'borlabs', 'moove-gdpr'])));
    }
}

if (!function_exists('wpc_consent_root_tokens')) {
    function wpc_consent_root_tokens($includeDotted = false)
    {
        $family = wpc_consent_family_tokens();
        if (function_exists('apply_filters')) {
            $family = (array) apply_filters('wpc_consent_tokens', $family);
        }
        $tokens = array_merge($family, ['cookieadmin', 'cn-notice', 'gdpr-cookie']);
        if (function_exists('apply_filters')) {
            $tokens = (array) apply_filters('wpc_consent_root_tokens', $tokens);
        }
        $kept = [];
        foreach ($tokens as $t) {
            if (is_string($t) && preg_match($includeDotted ? '/^[a-z0-9_.-]+$/iD' : '/^[a-z0-9_-]+$/iD', $t)) {
                $kept[] = strtolower($t);
            }
        }
        return array_values(array_unique($kept));
    }
}

if (!function_exists('wpc_srcset_parse')) {

    function wpc_srcset_parse($srcset)
    {
        $parsed = [];
        if (!preg_match_all('/([^\s,](?:\S*[^\s,])?)(?:,+(?=\s|$)|\s+([^,]*))?/', (string) $srcset, $found, PREG_SET_ORDER)) {
            return $parsed;
        }
        foreach ($found as $one) {
            $parsed[] = [$one[1], isset($one[2]) ? trim($one[2]) : '', trim(rtrim(trim($one[0]), ','))];
        }
        return $parsed;
    }
}

if (!function_exists('wpc_srcset_entries')) {

    function wpc_srcset_entries($srcset)
    {
        return array_map(function ($row) { return $row[2]; }, wpc_srcset_parse($srcset));
    }
}

if (!function_exists('wpc_srcset_urls')) {

    function wpc_srcset_urls($srcset)
    {
        return array_map(function ($row) { return $row[0]; }, wpc_srcset_parse($srcset));
    }
}

if (!function_exists('wpc_data_url_legacy')) {
    function wpc_data_url_legacy()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_data_url_match') === 1;
    }
}

if (!function_exists('wpc_data_url_skip')) {
    function wpc_data_url_skip($legacy = '(?!data:)')
    {
        return wpc_data_url_legacy() ? $legacy : '(?!\\s*+["\']?+\\s*+data:)';
    }
}

if (!function_exists('wpc_css_has_data_url')) {

    function wpc_css_has_data_url($css)
    {
        $css = (string) $css;
        if (wpc_data_url_legacy()) {
            return stripos($css, 'url(data:') !== false || stripos($css, "url('data:") !== false || stripos($css, 'url("data:') !== false;
        }
        return preg_match('/url\(\s*+["\']?+\s*+data:/i', $css) === 1;
    }
}

if (!function_exists('wpc_srcset_map')) {

    function wpc_srcset_map($srcset, $each)
    {
        $parts = [];
        foreach (wpc_srcset_parse($srcset) as $row) {
            $address = $each($row[0], $row[1]);
            $parts[] = (is_string($address) && stripos($address, 'data:') !== 0 ? preg_replace('/^(?:%20)+/i', '', $address) : $address) . ($row[1] !== '' ? ' ' . $row[1] : '');
        }
        return implode(', ', $parts);
    }
}

if (!function_exists('wpc_srcset_candidates')) {

    function wpc_srcset_candidates($srcset)
    {
        $candidates = [];
        foreach (wpc_srcset_parse($srcset) as $row) {
            if (stripos($row[0], 'data:') === 0 || strpos($row[0], '/') === false) {
                continue;
            }
            $desc = preg_split('/\s+/', $row[1]);
            $candidates[] = [$row[0], strtolower((string) $desc[0])];
        }
        return $candidates;
    }
}

if (!function_exists('wpc_send_header')) {

    function wpc_send_header($line, $replace = true)
    {
        header((string) $line, (bool) $replace);
    }
}

if (!function_exists('wpc_remove_header')) {
    function wpc_remove_header($name)
    {
        if (function_exists('header_remove')) {
            header_remove((string) $name);
        }
    }
}

if (!function_exists('wpc_header_remains')) {
    function wpc_header_remains($name)
    {
        foreach (wpc_header_lines() as $line) {
            $parts = explode(':', (string) $line, 2);
            if (count($parts) === 2 && strcasecmp(trim($parts[0]), (string) $name) === 0) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('wpc_miss_reason_on')) {
    function wpc_miss_reason_on()
    {
        return !(defined('WPC_MISS_REASON_HEADER') && !WPC_MISS_REASON_HEADER);
    }

    function wpc_miss_note($class)
    {
        if (!isset($GLOBALS['wpc_miss_reason'])) {
            $GLOBALS['wpc_miss_reason'] = (string) preg_replace('/[^a-z0-9-]/', '', strtolower((string) $class));
        }
        return true;
    }

    function wpc_miss_send($class = '')
    {
        if (!empty($GLOBALS['wpc_miss_sent'])) {
            return;
        }
        $reason = isset($GLOBALS['wpc_miss_reason']) ? (string) $GLOBALS['wpc_miss_reason']
            : (string) preg_replace('/[^a-z0-9-]/', '', strtolower((string) $class));
        if ($reason === '') {
            return;
        }
        wpc_cache_reason_set($reason);
        if (headers_sent() || !wpc_miss_reason_on()) {
            if ($reason !== 'cold' && function_exists('wpc_store_refusal_journal')) {
                wpc_store_refusal_journal($reason);
            }
            return;
        }
        $GLOBALS['wpc_miss_sent'] = true;
        wpc_send_header('Server-Timing: wpc-miss;desc=' . $reason, false);
    }
}

if (!function_exists('wpc_header_lines')) {
    function wpc_header_lines()
    {
        return function_exists('headers_list') ? (array) headers_list() : [];
    }
}

if (!class_exists('wpc_cache_verdict')) {
    final class wpc_cache_verdict
    {
        const HEADER = 'X-WPC-Cache';
        const HIT = 'hit';
        const MISS = 'miss';
        const HIT_STORED = 'stored';
        const HIT_TRACE = 'trace';
        const HIT_LOCAL_ONLY = 'local-only';
        const HIT_STALE_REWARM = 'stale-rewarm';
        const HIT_STALE_CAP = 'stale-cap';
        const HIT_STALE_PRESSURE = 'stale-pressure';
        const HIT_STALE_WAIT = 'stale-wait';
        const HIT_MIRROR = 'mirror';
        const MISS_COLD = 'cold';
        const MISS_BYPASS = 'bypass';
        const MISS_NO_STORE = 'no-store';
        const MISS_VARIANCE = 'variance';
        const MISS_REFUSED = 'refused';
        const MISS_OFF = 'off';
        const MISS_FAULT = 'fault';
        const MISS_SERVE_FAULT = 'serve-fault';
        const MISS_UNKNOWN = 'unknown';
        const HIT_RANK = [self::HIT_STORED => 0, self::HIT_TRACE => 1, self::HIT_LOCAL_ONLY => 1,
            self::HIT_STALE_REWARM => 2, self::HIT_STALE_CAP => 2, self::HIT_STALE_PRESSURE => 2, self::HIT_STALE_WAIT => 2];
        const REASONS = [
            'cold' => self::MISS_COLD,
            'serve-fault' => self::MISS_SERVE_FAULT,
            'query' => self::MISS_BYPASS,
            'cookie' => self::MISS_BYPASS,
            'excluded' => self::MISS_BYPASS,
            'nostore-empty-buffer' => self::MISS_REFUSED,
            'nostore-body-floor' => self::MISS_REFUSED,
            'nostore-thin-buffer' => self::MISS_REFUSED,
            'nostore-cdn-suppressed' => self::MISS_REFUSED,
            'nostore-rewrite-shed' => self::MISS_REFUSED,
            'nostore-jq-verdict-withheld' => self::MISS_REFUSED,
            'nostore-status' => self::MISS_REFUSED,
            'nostore-html-tail' => self::MISS_REFUSED,
            'nostore-error-page' => self::MISS_REFUSED,
            'nostore-asset-missing' => self::MISS_REFUSED,
            'nostore-shrink' => self::MISS_REFUSED,
            'nostore-crit-on-disk-not-rendered' => self::MISS_REFUSED,
            'nostore-lcp-bg-preload-missing' => self::MISS_REFUSED,
            'nostore-lcp-bg-hero-stale' => self::MISS_REFUSED,
            'nostore-crit-missing-parked-sheets' => self::MISS_REFUSED,
            'nostore-collecting' => self::MISS_REFUSED,
            'nostore-404' => self::MISS_REFUSED,
            'nostore-save-generation' => self::MISS_REFUSED,
            'nostore-page-cache-blocked' => self::MISS_REFUSED,
            'nostore-foreign-host' => self::MISS_REFUSED,
            'nostore-admission-arm' => self::MISS_REFUSED,
            'nostore-admission-crit' => self::MISS_REFUSED,
            'nostore-admission-hero' => self::MISS_REFUSED,
            'nostore-shed-safe-selfcheck' => self::MISS_REFUSED,
            'nostore-shed-safe-manual' => self::MISS_REFUSED,
            'nostore-shed-breaker' => self::MISS_REFUSED,
            'nostore-shed-pressure' => self::MISS_REFUSED,
            'nostore-shed-lowvalue' => self::MISS_REFUSED,
            'nostore-shed-budget' => self::MISS_REFUSED,
            'nostore-shed-nondoc' => self::MISS_REFUSED,
            'nostore-shed-unknown' => self::MISS_REFUSED,
            'nostore-combine-param' => self::MISS_BYPASS,
            'nostore-disable-param' => self::MISS_BYPASS,
            'nostore-cache-exclude' => self::MISS_BYPASS,
            'nostore-plugin-exclude' => self::MISS_BYPASS,
            'nostore-method' => self::MISS_BYPASS,
            'nostore-logged-in' => self::MISS_BYPASS,
            'nostore-logged-in-unkeyed' => self::MISS_BYPASS,
            'nostore-login-cookie-unverified' => self::MISS_BYPASS,
            'nostore-excluded-cookie' => self::MISS_BYPASS,
            'nostore-mandatory-cookie' => self::MISS_BYPASS,
            'nostore-disable-cache' => self::MISS_BYPASS,
            'nostore-combine' => self::MISS_BYPASS,
            'nostore-lever-test' => self::MISS_BYPASS,
            'nostore-unguarded-admin' => self::MISS_BYPASS,
            'nostore-unguarded-plugin-exclude' => self::MISS_BYPASS,
            'nostore-unguarded-logged-in' => self::MISS_BYPASS,
            'nostore-unguarded-method' => self::MISS_BYPASS,
            'nostore-unguarded-ajax' => self::MISS_BYPASS,
            'nostore-unguarded-rest' => self::MISS_BYPASS,
            'nostore-unguarded-filter' => self::MISS_BYPASS,
            'nostore-unguarded-personal-cookie-64' => self::MISS_BYPASS,
            'nostore-skip-disable-param' => self::MISS_BYPASS,
            'nostore-skip-plugin-excluded' => self::MISS_BYPASS,
            'nostore-skip-editor' => self::MISS_BYPASS,
            'nostore-skip-hidden-login' => self::MISS_BYPASS,
            'nostore-skip-wpuf' => self::MISS_BYPASS,
            'nostore-skip-cornerstone' => self::MISS_BYPASS,
            'nostore-skip-sitemap' => self::MISS_BYPASS,
            'nostore-skip-givewp' => self::MISS_BYPASS,
            'nostore-skip-calendar' => self::MISS_BYPASS,
            'nostore-cohort-trial' => self::MISS_BYPASS,
            'nostore-donotcachepage' => self::MISS_NO_STORE,
            'nostore-server-control' => self::MISS_NO_STORE,
            'nostore-update-window' => self::MISS_NO_STORE,
            'nostore-variant-value' => self::MISS_VARIANCE,
            'nostore-variant-cap' => self::MISS_VARIANCE,
            'nostore-device-mix' => self::MISS_VARIANCE,
            'nostore-disabled' => self::MISS_OFF,
            'nostore-cache-off' => self::MISS_OFF,
            'nostore-unguarded-cache-off' => self::MISS_OFF,
            'nostore-exception' => self::MISS_FAULT,
            'nostore-no-verdict' => self::MISS_FAULT,
            'nostore-nokey' => self::MISS_FAULT,
            'nostore-userfolder' => self::MISS_FAULT,
            'nostore-no-cache-object' => self::MISS_FAULT,
            'nostore-mkdir-failed' => self::MISS_FAULT,
            'nostore-no-gzip' => self::MISS_FAULT,
            'nostore-no-url-key' => self::MISS_FAULT,
            'nostore-write-failed' => self::MISS_FAULT,
            'nostore-unguarded-never-ran' => self::MISS_FAULT,
            'nostore-unguarded-headers-sent' => self::MISS_FAULT,
            'nostore-other' => self::MISS_UNKNOWN,
        ];
    }
}

if (!function_exists('wpc_cache_reason_set')) {
    function wpc_cache_reasons()
    {
        return array_merge([wpc_cache_verdict::HIT], array_keys(wpc_cache_verdict::REASONS));
    }

    function wpc_cache_verdict_value($reason, $as = '')
    {
        $reason = (string) $reason;
        if ($reason === wpc_cache_verdict::HIT) {
            $ranks = wpc_cache_verdict::HIT_RANK;
            return wpc_cache_verdict::HIT . ';r=' . (array_key_exists((string) $as, $ranks) ? (string) $as : wpc_cache_verdict::HIT_STORED);
        }
        $classes = wpc_cache_verdict::REASONS;
        $class = array_key_exists($reason, $classes) ? $classes[$reason] : wpc_cache_verdict::MISS_UNKNOWN;
        $gate = strpos($reason, 'nostore-') === 0 ? substr($reason, 8) : $reason;
        return wpc_cache_verdict::MISS . ';r=' . $class . ($gate !== '' && $gate !== $class ? ';g=' . $gate : '');
    }

    function wpc_cache_verdict_send($reason, $as = '')
    {
        $ranks = wpc_cache_verdict::HIT_RANK;
        $as = $reason === wpc_cache_verdict::HIT && array_key_exists((string) $as, $ranks) ? (string) $as : wpc_cache_verdict::HIT_STORED;
        $GLOBALS['wpc_cache_hit_as'] = $as;
        wpc_send_header(wpc_cache_verdict::HEADER . ': ' . wpc_cache_verdict_value($reason, $as), true);
    }

    function wpc_cache_reason_name($reason)
    {
        $reason = (string) preg_replace('/[^a-z0-9-]/', '', strtolower((string) $reason));
        if (strpos($reason, 'nostore-unguarded-headers-sent') === 0) {
            $reason = 'nostore-unguarded-headers-sent';
        }
        return in_array($reason, wpc_cache_reasons(), true) ? $reason : 'nostore-other';
    }

    function wpc_cache_reason_applies($warm = false)
    {
        try {
            if (isset($_SERVER['REQUEST_METHOD']) && !in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
                return false;
            }
            if (!$warm && function_exists('wpc_warm_request') && wpc_warm_request()) {
                return false;
            }
            if ((function_exists('is_admin') && is_admin()) || (function_exists('wp_doing_ajax') && wp_doing_ajax()) || wpc_request_is_rest()) {
                return false;
            }
            if (isset($GLOBALS['wp_query'])) {
                foreach (['is_feed', 'is_robots', 'is_embed', 'is_trackback', 'is_favicon'] as $tag) {
                    if (function_exists($tag) && $tag()) {
                        return false;
                    }
                }
                if (function_exists('get_query_var') && (string) get_query_var('sitemap') !== '') {
                    return false;
                }
            }
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    function wpc_cache_reason_set($reason, $as = '')
    {
        try {
            $reason = wpc_cache_reason_name($reason);
            if (headers_sent() || ($reason !== 'hit' && $reason !== 'serve-fault' && !wpc_cache_reason_applies())) {
                return false;
            }
            $sent = isset($GLOBALS['wpc_cache_reason']) ? (string) $GLOBALS['wpc_cache_reason'] : '';
            if ($sent === $reason) {
                $ranks = wpc_cache_verdict::HIT_RANK;
                $was = isset($GLOBALS['wpc_cache_hit_as']) ? (string) $GLOBALS['wpc_cache_hit_as'] : wpc_cache_verdict::HIT_STORED;
                if ($reason === 'hit' && array_key_exists((string) $as, $ranks) && (!array_key_exists($was, $ranks) || $ranks[$as] > $ranks[$was])) {
                    wpc_cache_verdict_send($reason, $as);
                }
                return true;
            }
            if ($sent === '') {
                wpc_send_header('Server-Timing: wpc-cache;desc=' . $reason, false);
                $GLOBALS['wpc_cache_reason'] = $reason;
                wpc_cache_verdict_send($reason, $as);
                return true;
            }
            if ($reason !== 'hit' && $reason !== 'serve-fault' && $sent !== 'cold' && $sent !== 'nostore-other') {
                return true;
            }
            $lines = wpc_header_lines();
            if ($lines === []) {
                return false;
            }
            $kept = [];
            $owned = false;
            foreach ($lines as $line) {
                $parts = explode(':', (string) $line, 2);
                if (count($parts) === 2 && strcasecmp(trim($parts[0]), 'Server-Timing') === 0) {
                    if (stripos(ltrim($parts[1]), 'wpc-cache') !== 0) {
                        $kept[] = trim($parts[1]);
                    } else {
                        $owned = true;
                    }
                }
            }
            if ($owned) {
                wpc_remove_header('Server-Timing');
                if (wpc_header_remains('Server-Timing')) {
                    return false;
                }
                foreach ($kept as $value) {
                    wpc_send_header('Server-Timing: ' . $value, false);
                }
            }
            wpc_send_header('Server-Timing: wpc-cache;desc=' . $reason, false);
            $GLOBALS['wpc_cache_reason'] = $reason;
            wpc_cache_verdict_send($reason, $as);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    function wpc_cache_reason_ensure($body = null)
    {
        try {
            if (!empty($GLOBALS['wpc_cache_reason']) || headers_sent()) {
                return;
            }
            if (is_string($body) && !preg_match('/<\s*(?:!doctype|html)\b/i', substr($body, 0, 4096))) {
                return;
            }
            foreach (wpc_header_lines() as $line) {
                $parts = explode(':', (string) $line, 2);
                if (count($parts) === 2 && strcasecmp(trim($parts[0]), 'Content-Type') === 0 && stripos($parts[1], 'html') === false) {
                    return;
                }
            }
            wpc_cache_reason_set('nostore-other');
        } catch (\Throwable $e) {
        }
    }
}

if (!function_exists('wpc_request_is_rest')) {

    function wpc_request_is_rest()
    {
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return true;
        }
        if (!empty($_GET['rest_route'])) {
            return true;
        }
        $path = isset($_SERVER['REQUEST_URI']) ? (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH) : '';
        $prefix = function_exists('rest_get_url_prefix') ? (string) rest_get_url_prefix() : 'wp-json';
        $at = strpos($path, '/' . $prefix);
        return $at !== false && (strlen($path) === $at + strlen($prefix) + 1 || $path[$at + strlen($prefix) + 1] === '/');
    }
}

if (!function_exists('wpc_store_refusal_on')) {

    function wpc_store_refusal_on()
    {
        try {
            if (isset($_SERVER['REQUEST_METHOD']) && !in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
                return false;
            }
            if (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_store_refusal_receipts') === 1) {
                return false;
            }
            if (function_exists('apply_filters') && apply_filters('wpc_store_refusal_receipts', true) === false) {
                return false;
            }
            if (function_exists('wpc_warm_request') && wpc_warm_request()) {
                return false;
            }
            if ((function_exists('is_admin') && is_admin()) || (function_exists('wp_doing_ajax') && wp_doing_ajax())
                || wpc_request_is_rest()) {
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('wpc_store_refusal_page_request')) {

    function wpc_store_refusal_page_request()
    {
        try {
            if (!isset($GLOBALS['wp_query'])) {
                return true;
            }
            foreach (['is_feed', 'is_robots', 'is_embed', 'is_trackback', 'is_favicon', 'is_404'] as $tag) {
                if (function_exists($tag) && $tag()) {
                    return false;
                }
            }
            return !(function_exists('get_query_var') && (string) get_query_var('sitemap') !== '');
        } catch (\Throwable $e) {
            return true;
        }
    }
}

if (!function_exists('wpc_store_refusal_journal')) {

    function wpc_store_refusal_journal($reason, $detail = '')
    {
        try {
            $reason = (string) preg_replace('/[^a-z0-9-]/', '', strtolower((string) $reason));
            if ($reason === '' || !wpc_store_refusal_on() || !empty($GLOBALS['wpc_store_refusal_journaled']) || !wpc_store_refusal_page_request()) {
                return false;
            }
            $gate = wpc_belt_rx_admit(['store-refusal'], 'refusal-' . $reason, '');
            if (!in_array('store-refusal', $gate['admit'], true)) {
                return false;
            }
            if (empty($gate['kept'])) {
                $heldKey = 'wpc_sr_' . $reason;
                if (!function_exists('get_transient') || !function_exists('set_transient') || get_transient($heldKey)) {
                    return false;
                }
                set_transient($heldKey, 1, 3600);
                $gate['sampled'] = 0;
            }
            $GLOBALS['wpc_store_refusal_journaled'] = true;
            $fields = ['reason' => $reason];
            $detail = (string) $detail;
            if ($detail !== '') {
                $fields['detail'] = $detail;
            }
            if (!empty($gate['sampled'])) {
                $fields['sampled'] = 1;
            }
            wpc_cache_first_log('store-refusal', function_exists('wpc_crit_push_url_key') ? (string) wpc_crit_push_url_key() : '', isset($_SERVER['REQUEST_URI']) ? substr((string) $_SERVER['REQUEST_URI'], 0, 200) : '', $fields);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('wpc_store_refusal_name')) {

    function wpc_store_refusal_name($reason, $detail = '')
    {
        try {
            $reason = (string) preg_replace('/[^a-z0-9-]/', '', strtolower((string) $reason));
            if ($reason !== '' && function_exists('wpc_cache_reason_set')) {
                wpc_cache_reason_set($reason);
            }
            if ($reason === '' || !wpc_store_refusal_on()) {
                return false;
            }
            $detail = substr((string) preg_replace('/[^a-z0-9._~-]/', '', str_replace('/', '~', strtolower((string) $detail))), 0, 40);
            if (empty($GLOBALS['wpc_miss_sent']) && !headers_sent() && wpc_miss_reason_on()) {
                wpc_miss_note($reason);
                wpc_miss_send();
            }
            if (!empty($GLOBALS['wpc_miss_sent'])) {
                $noted = isset($GLOBALS['wpc_miss_reason']) ? (string) $GLOBALS['wpc_miss_reason'] : '';
                $late = $noted === 'cold' && $noted !== $reason;
                if ($late && !empty($GLOBALS['wpc_miss_late_sent'])) {
                    return true;
                }
                if ($late && !headers_sent() && wpc_miss_reason_on()) {
                    $GLOBALS['wpc_miss_late_sent'] = true;
                    wpc_send_header('Server-Timing: wpc-miss;desc=' . $reason, false);
                    $noted = $reason;
                }
                if ($noted === $reason) {
                    if ($detail !== '' && wpc_debug_detail_request() && empty($GLOBALS['wpc_miss_detail_sent']) && !headers_sent()) {
                        $GLOBALS['wpc_miss_detail_sent'] = true;
                        wpc_send_header('Server-Timing: wpc-detail;desc=' . $detail, false);
                    }
                    return true;
                }
                if ($noted !== 'cold') {
                    return true;
                }
            }
            return wpc_store_refusal_journal($reason, $detail);
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('wpc_localonly_copies_enabled')) {

    function wpc_localonly_copies_enabled()
    {
        return !defined('WPC_LOCALONLY_COPIES') || (bool) WPC_LOCALONLY_COPIES;
    }
}

if (!function_exists('wpc_stale_serve_plan')) {
    function wpc_stale_serve_plan($dir, $prefix = '')
    {
        try {
            $dir = rtrim((string) $dir, '/') . '/';
            $GLOBALS['wpc_shed_seen'] = '';
            if (!@is_file($dir . $prefix . 'index.html') && !@is_file($dir . $prefix . 'index.html_gzip')) {
                $shed_mark = substr($prefix, -strlen(WPC_COPY_FAMILY_LOCALONLY)) === WPC_COPY_FAMILY_LOCALONLY
                    ? (int) @filemtime($dir . $prefix . 'stale.shed') : 0;
                if ($shed_mark > 0) {
                    $GLOBALS['wpc_shed_seen'] = $dir . $prefix;
                    if ((time() - $shed_mark) > WPC_SHED_COPY_TTL || !wpc_stale_assets_ok($dir, $prefix)) {
                        wpc_shed_copy_unlink($dir, $prefix, $shed_mark);
                        return 'miss';
                    }
                    return @is_file($dir . $prefix . 'stale.html_gzip') ? 'stale' : 'miss';
                }
                $stale_mtime = 0;
                foreach (['stale.html_gzip', 'stale.html'] as $stale_file) {
                    $stale_file_mtime = (int) @filemtime($dir . $prefix . $stale_file);
                    if ($stale_file_mtime > $stale_mtime) {
                        $stale_mtime = $stale_file_mtime;
                    }
                }
                if ($stale_mtime > 0) {
                    $stale_max_age = defined('WPC_STALE_SERVE_MAX') ? (int) WPC_STALE_SERVE_MAX : 86400;
                    if ($stale_max_age > 0 && (time() - $stale_mtime) > $stale_max_age) {
                        return 'miss';
                    }
                    $stale_rewarm_file = $dir . $prefix . 'wpc-rewarm43.txt';
                    $stale_rewarm_count = (@is_file($stale_rewarm_file) && (int) @filemtime($stale_rewarm_file) >= $stale_mtime) ? (int) @file_get_contents($stale_rewarm_file) : 0;
                    if ($stale_rewarm_count >= 4) {
                        return 'miss';
                    }
                    return wpc_stale_assets_ok($dir, $prefix) ? 'stale' : 'miss';
                }
            }
            if (!defined('WPS_IC_CACHE')) {
                return 'fresh';
            }
            $stale_marker_file = rtrim(WPS_IC_CACHE, '/') . '/wpc-stale43.txt';
            if (!@is_file($stale_marker_file)) {
                return 'fresh';
            }
            $stale_epoch = (int) @file_get_contents($stale_marker_file);
            if ($stale_epoch <= 0) {
                return 'fresh';
            }
            $dir = rtrim((string) $dir, '/') . '/';
            $index_mtime = 0;
            foreach (['index.html_gzip', 'index.html'] as $index_file) {
                $index_file_mtime = (int) @filemtime($dir . $prefix . $index_file);
                if ($index_file_mtime > $index_mtime) {
                    $index_mtime = $index_file_mtime;
                }
            }
            if ($index_mtime === 0 || $index_mtime >= $stale_epoch) {
                return 'fresh';
            }
            $marked_max_age = defined('WPC_STALE_SERVE_MAX') ? (int) WPC_STALE_SERVE_MAX : 86400;
            if ($marked_max_age > 0 && (time() - $stale_epoch) > $marked_max_age) {
                return 'miss';
            }
            $rewarm_file = $dir . $prefix . 'wpc-rewarm43.txt';
            $rewarm_count = (@is_file($rewarm_file) && (int) @filemtime($rewarm_file) >= $stale_epoch) ? (int) @file_get_contents($rewarm_file) : 0;
            if ($rewarm_count >= 4) {
                return 'miss';
            }
            return wpc_stale_assets_ok($dir, $prefix) ? 'stale' : 'miss';
        } catch (\Throwable $e) {
            return 'fresh';
        }
    }

    function wpc_stale_assets_ok($dir, $prefix = '')
    {
        if (!wpc_forced_dncp_copy_ok(rtrim((string) $dir, '/') . '/' . $prefix . 'stale.html_gzip')) {
            return false;
        }
        if (!function_exists('wpc_cache_p1_flag') || !wpc_cache_p1_flag()) {
            return true;
        }
        $missing = wpc_copy_assets_missing($dir, $prefix);
        if ($missing !== [] && function_exists('wpc_fs_log')) {
            wpc_fs_log('stale-assets-missing', basename(rtrim((string) $dir, '/')), ['variant' => (string) $prefix, 'missing' => $missing]);
        }
        return $missing === [];
    }

    function wpc_stale_unlink_copies($dir, $prefix = '')
    {
        $dir = rtrim((string) $dir, '/') . '/';
        if (defined('WPS_IC_CACHE') && function_exists('wpc_fs_link_below') && wpc_fs_link_below(WPS_IC_CACHE, $dir)) {
            return;
        }
        wpc_copy_unlink_all($dir, $prefix);
    }
}
if (!function_exists('wpc_copy_family')) {

    function wpc_copy_family(array $verdict)
    {
        return (!empty($verdict['local']) && empty($verdict['edge'])) ? WPC_COPY_FAMILY_LOCALONLY : '';
    }

    function wpc_copy_names($dir, $device, $family)
    {
        $base = rtrim((string) $dir, '/') . '/' . (string) $device . (string) $family;
        return [
            'html'       => $base . 'index.html',
            'gzip'       => $base . 'index.html_gzip',
            'br'         => $base . 'index.html_br',
            'brtail'     => $base . 'index.html_brtail',
            'md5'        => $base . 'index.html_md5',
            'stale_html' => $base . 'stale.html',
            'stale_gzip' => $base . 'stale.html_gzip',
            'stale_br'   => $base . 'stale.html_br',
            'shed'       => $base . 'stale.shed',
            'rendered'   => $base . 'stale-rendered.txt',
            'rewarm'     => $base . 'wpc-rewarm43.txt',
            'reason'     => $base . 'reason.txt',
            'cohort'     => $base . 'cohort.txt',
            'links'      => $base . 'links.txt',
            'head'       => $base . 'head.json',
            'plan'       => $base . 'plan.txt',
        ];
    }

    function wpc_copy_unlink_all($dir, $prefix = '')
    {
        foreach (wpc_copy_names($dir, (string) $prefix, '') as $path) {
            @unlink($path);
        }
    }

    function wpc_copy_prepare_forced($dir, $device, $family, $reason)
    {
        if ($reason !== 'forced-dncp') {
            return true;
        }
        $names = wpc_copy_names($dir, $device, $family);
        if (@file_get_contents($names['reason'], false, null, 0, 64) === $reason
            || (wpc_fs_put($names['reason'], $reason) === strlen($reason)
                && @file_get_contents($names['reason'], false, null, 0, 64) === $reason)) {
            return true;
        }
        wpc_copy_unlink_all($dir, (string) $device . (string) $family);
        return false;
    }

    function wpc_copy_settle($dir, $device, $family, $reason = '', $cohort = '', $linkHeader = false, $plan = '')
    {
        $names = wpc_copy_names($dir, $device, $family);
        if ($reason === 'forced-dncp') {
            if (@file_get_contents($names['reason'], false, null, 0, 64) !== $reason) {
                wpc_copy_unlink_all($dir, (string) $device . (string) $family);
                return false;
            }
        } elseif ((string) $family !== '' && preg_match('/^[a-z0-9-]{1,40}$/', (string) $reason)) {
            wpc_fs_put($names['reason'], (string) $reason);
        } else {
            @unlink($names['reason']);
        }
        if ((string) $family === '' && preg_match('/^(?:[0-9a-f]{12}(?: pv=[1-9][0-9]{0,18})?|pv=[1-9][0-9]{0,18})$/D', (string) $cohort)) {
            wpc_fs_put($names['cohort'], (string) $cohort . ($linkHeader === true ? '+lh' : ''));
        } else {
            @unlink($names['cohort']);
        }
        if (wpc_plan_line_clean($plan) !== '') {
            wpc_fs_put($names['plan'], wpc_plan_line_clean($plan));
            if ((string) $family === '' && strpos((string) $device, 'mobile') === 0 && function_exists('wpc_plan_served')) {
                wpc_plan_served($dir, wpc_plan_line_clean($plan));
            }
        } else {
            @unlink($names['plan']);
        }
        foreach (['rewarm', 'rendered', 'shed', 'stale_br', 'stale_gzip', 'stale_html'] as $copyKey) {
            @unlink($names[$copyKey]);
        }
        foreach (wpc_copy_names($dir, $device, (string) $family === '' ? WPC_COPY_FAMILY_LOCALONLY : '') as $other) {
            @unlink($other);
        }
    }

    function wpc_shed_copy_unlink($dir, $prefix, $mark)
    {
        $names = wpc_copy_names($dir, $prefix, '');
        clearstatcache(true, $names['shed']);
        if ((int) @filemtime($names['shed']) !== $mark
            || (defined('WPS_IC_CACHE') && wpc_fs_link_below(WPS_IC_CACHE, $dir))) {
            return;
        }
        foreach (['stale_gzip', 'stale_html', 'stale_br'] as $role) {
            if (!@unlink($names[$role]) && (@is_file($names[$role]) || @is_link($names[$role]))) {
                return;
            }
        }
        clearstatcache(true, $names['shed']);
        if ((int) @filemtime($names['shed']) !== $mark) {
            return;
        }
        if (!@is_file($names['gzip']) && !@is_file($names['html'])) {
            @unlink($names['links']);
            @unlink($names['reason']);
        }
        @unlink($names['shed']);
    }

    function wpc_shed_copy_store($dir, $device, $html)
    {
        $dir = rtrim((string) $dir, '/') . '/';
        $device = (string) $device;
        if (!is_string($html) || strlen($html) < 1024 || stripos($html, '</html>') === false) {
            return false;
        }
        $names = wpc_copy_names($dir, $device, WPC_COPY_FAMILY_LOCALONLY);
        $public = wpc_copy_names($dir, $device, '');
        $mark = (int) @filemtime($names['shed']);
        if ($mark > 0 && (time() - $mark) > WPC_SHED_COPY_TTL) {
            wpc_shed_copy_unlink($dir, $device . WPC_COPY_FAMILY_LOCALONLY, $mark);
        }
        foreach ([$public, $names] as $set) {
            foreach (['html', 'gzip', 'br', 'stale_html', 'stale_gzip', 'stale_br'] as $key) {
                if (@is_file($set[$key])) {
                    return false;
                }
            }
        }
        $html = function_exists('wpc_copy_mark') ? wpc_copy_mark($html) : $html;
        $until = wpc_copy_preload_until($html);
        if ($until !== 0) {
            return false;
        }
        if (!is_dir($dir) && !@mkdir(rtrim($dir, '/'), 0777, true) && !is_dir($dir)) {
            return false;
        }
        $tmp = $names['stale_gzip'] . '.tmp.' . wpc_host_call('getmypid') . '.' . substr(md5(uniqid('', true)), 0, 8);
        $bytes = wpc_gzip_copy_bytes($tmp, $html, $until);
        if (!is_string($bytes) || $until !== 0 || wpc_fs_put($tmp, $bytes) !== strlen($bytes) || wpc_fs_put($names['shed'], (string) time()) === false) {
            @unlink($tmp);
            @unlink($names['shed']);
            return false;
        }
        if (!@rename($tmp, $names['stale_gzip'])) {
            @unlink($tmp);
            @unlink($names['shed']);
            return false;
        }
        wpc_fs_put($names['reason'], 'shed');
        wpc_copy_links_record($names['links'], $html);
        foreach (['html', 'gzip'] as $key) {
            if (@is_file($public[$key]) || @is_file($names[$key])) {
                wpc_copy_unlink_all($dir, $device . WPC_COPY_FAMILY_LOCALONLY);
                return false;
            }
        }
        return true;
    }

    function wpc_copy_device_prefix($device)
    {
        if ($device === 'mobile') {
            return 'mobile_';
        }
        return $device === 'desktop' ? '' : null;
    }

    function wpc_copy_links_read($file)
    {
        $raw = @file_get_contents((string) $file, false, null, 0, 262144);
        $end = is_string($raw) ? strrpos($raw, "\n") : false;
        if ($end === false) {
            return null;
        }
        $record = ['complete' => false, 'tokens' => []];
        foreach (explode("\n", substr($raw, 0, $end)) as $line) {
            $line = trim($line);
            if ($line === 'v:2') {
                $record['complete'] = true;
            } elseif ($line !== '') {
                $record['tokens'][] = $line;
            }
        }
        return $record;
    }

    function wpc_cache_p1_flag()
    {
        if (function_exists('wpc_policy_preview') && wpc_policy_preview() !== null) {
            return wpc_policy_cohort('cache_p1') === 1;
        }
        return defined('WPS_IC_CACHE') && wpc_flag_fresh(rtrim(WPS_IC_CACHE, '/') . '/wpc-cache-p1.txt');
    }

    function wpc_flag_bound()
    {
        return 3 * 86400;
    }

    function wpc_flag_fresh($file)
    {
        $written = @filemtime($file);
        return $written !== false && @is_file($file) && (time() - (int) $written) <= wpc_flag_bound();
    }

    function wpc_flag_intersection_files()
    {
        return ['wpc-off-warm-sig.txt', 'wpc-plan-obey.txt', 'wpc-plan-obey-mobile.txt'];
    }

    function wpc_flag_unmarked_off_files()
    {
        return ['wpc-plan-obey.txt', 'wpc-plan-obey-mobile.txt'];
    }

    function wpc_flag_sync($file, $on)
    {
        if (function_exists('wpc_policy_preview') && wpc_policy_preview() !== null) {
            return true;
        }
        if (!defined('WPS_IC_CACHE') || !@is_dir(rtrim(WPS_IC_CACHE, '/'))) {
            return false;
        }
        $now = time();
        $net = rtrim(WPS_IC_CACHE, '/') . '/' . $file;
        $dir = rtrim(WPS_IC_CACHE, '/') . '/wpc-flags/' . $file;
        $mine = $dir . '/' . (function_exists('get_current_blog_id') ? max(1, (int) get_current_blog_id()) : 1);
        $intersection = in_array($file, wpc_flag_intersection_files(), true);
        $state = $on ? '1' : '0';
        if ($on || ($intersection && (@is_dir($dir) || !in_array($file, wpc_flag_unmarked_off_files(), true)))) {
            $written = @filemtime($mine);
            if ($written === false || ($now - (int) $written) > 3600 || ($intersection && (string) @file_get_contents($mine) !== $state)) {
                @mkdir($dir, 0777, true);
                if (wpc_fs_put($mine, $state) === false) {
                    return false;
                }
            }
        } elseif (@is_file($mine)) {
            @unlink($mine);
        }
        $multisite = function_exists('is_multisite') && is_multisite();
        $fresh = 0;
        $ones = 0;
        $zeros = 0;
        foreach (@is_dir($dir) ? (array) @scandir($dir) : [] as $marker) {
            if (!ctype_digit((string) $marker)) {
                continue;
            }
            $path = $dir . '/' . $marker;
            if (($now - (int) @filemtime($path)) > wpc_flag_bound() || ($multisite && function_exists('get_site') && get_site((int) $marker) === null)) {
                @unlink($path);
                continue;
            }
            $fresh++;
            if ($intersection && (string) @file_get_contents($path) === '0') {
                $zeros++;
            } else {
                $ones++;
            }
        }
        $present = $ones > 0;
        if ($intersection) {
            $active = $multisite && function_exists('get_sites') ? (int) get_sites(['count' => true, 'archived' => 0, 'spam' => 0, 'deleted' => 0]) : 0;
            $present = $present && $zeros === 0 && $fresh >= $active;
        }
        if ($present) {
            $written = @filemtime($net);
            return ($written !== false && ($now - (int) $written) <= 3600 && @is_file($net)) || wpc_fs_put($net, (string) $now) !== false;
        }
        return !@is_file($net) || @unlink($net);
    }

    function wpc_flag_entries()
    {
        $entries = ['wpc-flags', 'wpc-plan-obey.txt', 'wpc-plan-obey-mobile.txt', 'wpc-cache-p1.txt', 'wpc-views-on-cache-hit.txt', 'wpc-cflog.php.dated-publication.stamp', 'wpc-doc-tail.txt', 'wpc-doc-tail-levers.txt', 'wpc-pull-poll.txt', 'wpc-constrained-host.txt'];
        foreach (wpc_off_flag_names() as $name) {
            $entries[] = 'wpc-' . str_replace('_', '-', $name) . '.txt';
        }
        return $entries;
    }

    function wpc_cache_root_keep()
    {
        return array_merge(['css', 'js', 'wpc-cflog.php', 'belt-rx'], wpc_flag_entries());
    }

    function wpc_cache_p1_sync($on)
    {
        return wpc_flag_sync('wpc-cache-p1.txt', $on);
    }

    function wpc_cache_p1_on()
    {
        $on = function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('cache_p1') === 1;
        wpc_cache_p1_sync($on);
        return $on;
    }

    function wpc_views_on_cache_hit_flag()
    {
        if (defined('WPC_VIEWS_ON_CACHE_HIT_KILL') && WPC_VIEWS_ON_CACHE_HIT_KILL) {
            return false;
        }
        if (function_exists('wpc_policy_preview') && wpc_policy_preview() !== null) {
            return wpc_policy_cohort('views_on_cache_hit') === 1;
        }
        return defined('WPS_IC_CACHE') && wpc_flag_fresh(rtrim(WPS_IC_CACHE, '/') . '/wpc-views-on-cache-hit.txt');
    }

    function wpc_views_on_cache_hit_sync($on)
    {
        return wpc_flag_sync('wpc-views-on-cache-hit.txt', $on);
    }

    function wpc_views_on_cache_hit_on()
    {
        $cohort = function_exists('wpc_policy_cohort') ? (int) wpc_policy_cohort('views_on_cache_hit') === 1
            : (function_exists('wpc_policy_cohort_stored') && wpc_policy_cohort_stored('views_on_cache_hit'));
        $on = $cohort
            && !(defined('WPC_VIEWS_ON_CACHE_HIT_KILL') && WPC_VIEWS_ON_CACHE_HIT_KILL)
            && (!function_exists('apply_filters') || apply_filters('wpc_views_on_cache_hit', true) !== false);
        wpc_views_on_cache_hit_sync($on);
        return $on;
    }

    function wpc_doc_tail_flag()
    {
        if (function_exists('wpc_policy_preview') && wpc_policy_preview() !== null) {
            return wpc_doc_tail_on();
        }
        return defined('WPS_IC_CACHE') && wpc_flag_fresh(rtrim(WPS_IC_CACHE, '/') . '/wpc-doc-tail.txt');
    }

    function wpc_doc_tail_sync($on)
    {
        return wpc_flag_sync('wpc-doc-tail.txt', $on);
    }

    function wpc_doc_tail_levers_file()
    {
        return defined('WPS_IC_CACHE') ? rtrim(WPS_IC_CACHE, '/') . '/wpc-doc-tail-levers.txt' : '';
    }

    function wpc_doc_tail_levers_sync(array $specs)
    {
        if (function_exists('wpc_policy_preview') && wpc_policy_preview() !== null) {
            return true;
        }
        $file = wpc_doc_tail_levers_file();
        if ($file === '' || !@is_dir(rtrim(WPS_IC_CACHE, '/'))) {
            return false;
        }
        if ($specs === []) {
            return !@is_file($file) || @unlink($file);
        }
        $body = (string) json_encode($specs);
        $written = @filemtime($file);
        if ($written !== false && (time() - (int) $written) <= 3600 && (string) @file_get_contents($file) === $body) {
            return true;
        }
        return wpc_fs_put($file, $body) !== false;
    }

    function wpc_doc_tail_lever_file_value($name)
    {
        $file = wpc_doc_tail_levers_file();
        if ($file === '' || !wpc_flag_fresh($file)) {
            return null;
        }
        $all = json_decode((string) @file_get_contents($file), true);
        $spec = is_array($all) && isset($all[$name]) && is_array($all[$name]) ? $all[$name] : null;
        if ($spec === null) {
            return null;
        }
        if (!empty($spec['s']) && is_array($spec['s'])) {
            $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
            $path = rawurldecode((string) strtok($uri, '?'));
            $home = isset($spec['h']) && is_string($spec['h']) ? $spec['h'] : '';
            if ($home !== '' && ($path === $home || strpos($path, $home . '/') === 0)) {
                $path = substr($path, strlen($home));
            }
            if (!in_array('/' . ltrim(rtrim($path, '/'), '/'), $spec['s'], true)) {
                return isset($spec['b']) ? $spec['b'] : null;
            }
        }
        $mobile = !empty($_GET['simulate_mobile']) || (isset($_SERVER['HTTP_USER_AGENT']) && wpc_ua_mobile_match((string) $_SERVER['HTTP_USER_AGENT']));
        $key = $mobile ? 'm' : 'd';
        return isset($spec[$key]) ? $spec[$key] : null;
    }

    function wpc_doc_tail_off_reason()
    {
        if (defined('WPC_DOC_TAIL_KILL') && WPC_DOC_TAIL_KILL) {
            return 'kill';
        }
        $killed = wpc_off_flag('off_doc_tail');
        if (!function_exists('wpc_policy_cohort')) {
            if ($killed) {
                return 'kill';
            }
            if (!wpc_doc_tail_flag()) {
                return 'lever-off';
            }
            $value = wpc_doc_tail_lever_file_value('doc_tail');
            return $value === null || (int) $value === 1 ? '' : 'lever-off';
        }
        $cohort = (int) wpc_policy_cohort('lever_doc_tail') === 1;
        $value = function_exists('wpc_lever') ? wpc_lever('doc_tail') : ($cohort ? 1 : null);
        $on = $value !== null && !(function_exists('wpc_lever_value_off') && wpc_lever_value_off($value));
        $site = $cohort;
        if (!$site && function_exists('wpc_doc_tail_lever_specs')) {
            $specs = wpc_doc_tail_lever_specs(wpc_policy_get('wpc_levers', null), 0);
            $site = isset($specs['doc_tail']) && ($specs['doc_tail']['m'] || $specs['doc_tail']['d']);
        }
        wpc_doc_tail_sync($site && !$killed);
        return $killed ? 'kill' : ($on ? '' : 'lever-off');
    }

    function wpc_doc_tail_on()
    {
        return wpc_doc_tail_off_reason() === '';
    }

    function wpc_doc_tail_ttfb_ms()
    {
        if (defined('WPC_DOC_TAIL_TTFB_MS')) {
            return max(0, (int) WPC_DOC_TAIL_TTFB_MS);
        }
        $ms = function_exists('wpc_policy_cohort') && function_exists('wpc_lever_num') ? (int) wpc_lever_num('doc_tail_ttfb_ms', 0, 0, 5000)
            : (int) wpc_doc_tail_lever_file_value('doc_tail_ttfb_ms');
        return $ms > 0 ? $ms : 300;
    }

    function wpc_hit_view_file($urlKey)
    {
        $urlKey = ltrim((string) $urlKey, '/');
        if ($urlKey === '' || $urlKey !== basename($urlKey) || $urlKey === '.' || $urlKey === '..') {
            return '';
        }
        $root = defined('WPS_IC_CRITICAL') ? WPS_IC_CRITICAL : (defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/cache/critical/' : '');
        return $root === '' ? '' : rtrim($root, '/') . '/.kicklocks/v_' . md5($urlKey) . '.txt';
    }

    function wpc_hit_view_count($urlKey, $record = false)
    {
        $file = wpc_hit_view_file($urlKey);
        if ($file === '') {
            return 0;
        }
        $now = time();
        clearstatcache(true, $file);
        $size = (int) @filesize($file);
        if ($size >= 4) {
            $first = @file_get_contents($file, false, null, 0, 4);
            $opened = is_string($first) && strlen($first) === 4 ? (int) current(unpack('N', $first)) : 0;
            if ($opened <= 0 || ($now - $opened) > 86400) {
                @unlink($file);
                $size = 0;
            }
        }
        if ($record && $size < 32) {
            $dir = dirname($file);
            if (!@is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            if (@file_put_contents($file, pack('N', $now), FILE_APPEND | LOCK_EX) !== false) {
                $size += 4;
            }
        }
        return (int) ($size / 4);
    }

    function wpc_copy_tokens_missing(array $tokens)
    {
        $missing = [];
        if (!defined('WPS_IC_CACHE') || !defined('WP_CONTENT_DIR')) {
            return $missing;
        }
        foreach ($tokens as $token) {
            if (strncmp($token, 'w:', 2) === 0 && $token !== 'w:*') {
                $file = rtrim(WPS_IC_CACHE, '/') . '/' . substr($token, 2);
            } elseif (strncmp($token, 'k:', 2) === 0) {
                $file = rtrim(WP_CONTENT_DIR, '/') . '/cache/' . substr($token, 2);
            } else {
                continue;
            }
            if (strpos($file, '..') === false && !@is_file($file)) {
                $missing[] = $token;
                if (count($missing) >= 3) {
                    break;
                }
            }
        }
        return $missing;
    }

    function wpc_copy_assets_missing($dir, $prefix = '')
    {
        $record = wpc_copy_links_read(rtrim((string) $dir, '/') . '/' . (string) $prefix . 'links.txt');
        return $record === null ? [] : wpc_copy_tokens_missing($record['tokens']);
    }

    function wpc_forced_dncp_copy_ok($path)
    {
        return wpc_copy_reason_label($path) !== 'forced-dncp'
            || (function_exists('wpc_force_dncp_allowed') && wpc_force_dncp_allowed());
    }

    function wpc_forced_dncp_purge()
    {
        $removed = 0;
        try {
            if (defined('WPS_IC_CACHE') && is_dir(WPS_IC_CACHE)) {
                $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(WPS_IC_CACHE, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
                foreach ($walk as $file) {
                    try {
                        if (!$file->isFile() || $file->isLink() || !preg_match('/^(.*)reason\.txt$/', $file->getFilename(), $match)
                            || trim((string) @file_get_contents($file->getPathname(), false, null, 0, 64)) !== 'forced-dncp') { continue; }
                        wpc_copy_unlink_all($file->getPath(), $match[1]);
                        $removed++;
                    } catch (\Throwable $e) {
                        continue;
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        if (function_exists('wpc_cache_first_log')) { wpc_cache_first_log('forced-dncp-purge', '', '', ['copies' => $removed]); }
        return $removed;
    }

    function wpc_copy_reason_label($copy_path)
    {
        $reason_path = preg_replace('/(?:index|stale)\.html(?:_gzip|_br)?$/', 'reason.txt', (string) $copy_path);
        if ($reason_path !== null && $reason_path !== (string) $copy_path && @is_file($reason_path)) {
            $reason = trim((string) @file_get_contents($reason_path, false, null, 0, 64));
            if (preg_match('/^[a-z0-9-]{1,40}$/', $reason)) {
                return $reason;
            }
        }
        return 'critless';
    }

    function wpc_cohort_stamp_now($omitCohort = '')
    {
        if (!function_exists('wpc_policy_render_signature')) {
            return '';
        }
        $stamp = substr(strtolower((string) wpc_policy_render_signature($omitCohort)), 0, 12);
        return preg_match('/^[0-9a-f]{12}$/', $stamp) === 1 ? $stamp : '';
    }

    function wpc_copy_policy_version()
    {
        return $GLOBALS['wpc_copy_inputs']['pv'] ?? (function_exists('wpc_policy_version') ? wpc_policy_version() : 0);
    }

    function wpc_cohort_stamp_with_version($stamp, $version)
    {
        return is_int($version) && $version > 0 ? ltrim($stamp . ' pv=' . $version) : $stamp;
    }

    function wpc_cohort_timing_send($stamp)
    {
        if ($stamp !== '') {
            $desc = strpos($stamp, 'pv=') === false ? $stamp : '"' . $stamp . '"';
            wpc_send_header('Server-Timing: wpc-coh;desc=' . $desc, false);
        }
    }

    function wpc_copy_cohort_stamp($copy_path)
    {
        $record = wpc_copy_cohort_record($copy_path);
        return $record['stamp'];
    }

    function wpc_plan_line_clean($line)
    {
        $line = trim((string) $line);
        return preg_match('/^st=[a-z_]{1,16}; gen=[0-9A-Za-z-]{0,64}; pv=[0-9]{1,10}; kr=[0-9]{1,10}; rt=[0-9]{10,14}$/D', $line) === 1 ? $line : '';
    }

    function wpc_plan_line_sent()
    {
        foreach (wpc_header_lines() as $line) {
            $parts = explode(':', (string) $line, 2);
            if (count($parts) === 2 && strcasecmp(trim($parts[0]), 'X-WPC-Plan') === 0) {
                return wpc_plan_line_clean($parts[1]);
            }
        }
        return '';
    }

    function wpc_plan_header_applies($body = null)
    {
        if (!wpc_cache_reason_applies(true)) {
            return false;
        }
        if (is_string($body) && !preg_match('/<\s*(?:!doctype|html)\b/i', substr($body, 0, 4096))) {
            return false;
        }
        foreach (wpc_header_lines() as $line) {
            $parts = explode(':', (string) $line, 2);
            if (count($parts) === 2 && strcasecmp(trim($parts[0]), 'Content-Type') === 0 && stripos($parts[1], 'html') === false) {
                return false;
            }
        }
        return true;
    }

    function wpc_plan_view_rt($state, $storedRt)
    {
        return (int) $storedRt;
    }

    function wpc_plan_obey_flag($device = null)
    {
        if (function_exists('wpc_policy_preview') && wpc_policy_preview() !== null) {
            $inputs = null;
            return wpc_policy_cohort('plan_obey', $inputs, $device) === 1;
        }
        if ($device === null) {
            $mobile = function_exists('wpc_ua_is_mobile') ? wpc_ua_is_mobile()
                : (!empty($_GET['simulate_mobile']) || (isset($_SERVER['HTTP_USER_AGENT']) && wpc_ua_mobile_match((string) $_SERVER['HTTP_USER_AGENT'])));
            $device = $mobile ? 'mobile' : 'desktop';
        }
        return defined('WPS_IC_CACHE') && wpc_flag_fresh(rtrim(WPS_IC_CACHE, '/') . '/' . ($device === 'mobile' ? 'wpc-plan-obey-mobile.txt' : 'wpc-plan-obey.txt'));
    }

    function wpc_plan_obey_sync($on)
    {
        $ok = true;
        foreach (['desktop' => 'wpc-plan-obey.txt', 'mobile' => 'wpc-plan-obey-mobile.txt'] as $device => $file) {
            $this_on = $on && class_exists('wps_ic_atf_observation') && wps_ic_atf_observation::planOn($device);
            $ok = wpc_flag_sync($file, $this_on) && $ok;
        }
        return $ok;
    }

    function wpc_copy_plan_line($copy_path)
    {
        if (!wpc_plan_obey_flag()) {
            return '';
        }
        $path = preg_replace('/(?:index|stale)\.html(?:_gzip|_br)?$/', 'plan.txt', (string) $copy_path);
        $line = '';
        if ($path !== null && $path !== (string) $copy_path && @is_file($path)) {
            $line = wpc_plan_line_clean((string) @file_get_contents($path, false, null, 0, 160));
        }
        if ($line === '') {
            $built = @filemtime((string) $copy_path);
            return $built === false ? '' : 'st=absent; gen=; pv=0; kr=0; rt=' . ((int) $built * 1000);
        }
        if (preg_match('/^(st=[a-z_]+; gen=[0-9A-Za-z-]*; pv=[0-9]+; kr=[0-9]+; rt=)([0-9]+)$/D', $line, $m) === 1) {
            preg_match('/^st=([a-z_]+);/', $line, $st);
            return $m[1] . wpc_plan_view_rt($st[1], $m[2]);
        }
        return $line;
    }

    function wpc_plan_header_send_copy($copy_path)
    {
        $line = wpc_copy_plan_line($copy_path);
        if ($line !== '' && !headers_sent()) {
            wpc_send_header('X-WPC-Plan: ' . $line);
        }
    }

    function wpc_copy_cohort_record($copy_path)
    {
        $record = ['stamp' => '', 'lh' => false];
        $stamp_path = preg_replace('/(?:index|stale)\.html(?:_gzip|_br)?$/', 'cohort.txt', (string) $copy_path);
        if ($stamp_path !== null && $stamp_path !== (string) $copy_path && @is_file($stamp_path)) {
            $raw = trim((string) @file_get_contents($stamp_path, false, null, 0, 64));
            if (preg_match('/^([0-9a-f]{12}(?: pv=[1-9][0-9]{0,18})?|pv=[1-9][0-9]{0,18})(\+lh)?(?:\+lp[0-9]{1,10})?$/D', $raw, $m) === 1) {
                $record['stamp'] = $m[1];
                $record['lh'] = ($m[2] ?? '') === '+lh';
            }
        }
        return $record;
    }

    function wpc_copy_link_header_stored($html)
    {
        return is_string($html) && strpos($html, 'data-wpc-lh') !== false
            && class_exists('wps_rewriteLogic') && wps_rewriteLogic::wpc_lcp_link_header_on();
    }

    function wpc_dated_preload_links_pattern()
    {
        return '~<!--.*?(?:-->|$)(*SKIP)(*F)|<(script|style|noscript|template|textarea|title)\b[^>]*>.*?(?:</\1\s*>|$)(*SKIP)(*F)'
            . '|\n?<link\b((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)\s*+>~is';
    }

    function wpc_dated_preload_date($attributes)
    {
        if (!preg_match('~(?:"[^"]*"|\'[^\']*\')(*SKIP)(*F)|\sdata-wpc-measured-until(?=[\s=/]|$)(?:\s*=\s*(["\'])([1-9][0-9]{9})\1(?=[\s/]|$))?~i', $attributes, $found)) {
            return null;
        }
        return isset($found[2]) ? (int) $found[2] : -1;
    }

    function wpc_copy_preload_until($html)
    {
        if (!is_string($html) || stripos($html, 'data-wpc-measured-until') === false) {
            return 0;
        }
        if (preg_match_all(wpc_dated_preload_links_pattern(), $html, $tags) === false) {
            return -1;
        }
        $until = 0;
        foreach ($tags[2] as $attributes) {
            $date = wpc_dated_preload_date($attributes);
            if ($date !== null) {
                $until = $until === 0 ? $date : min($until, $date);
            }
        }
        return $until;
    }

    function wpc_park_undated_preload($tag)
    {
        $payload = base64_encode($tag);
        $stamp = substr(hash_hmac('sha256', $payload, wp_salt()), 0, 24);
        return '<!--wpc-undated-preload:' . $stamp . ':' . $payload . '-->';
    }

    function wpc_copy_without_dated_preload($html)
    {
        $html = preg_replace_callback(wpc_dated_preload_links_pattern(), static function ($tag) {
            return wpc_dated_preload_date($tag[2]) === null ? $tag[0] : '';
        }, $html);
        if ($html === null || strpos($html, '<!--wpc-undated-preload:') === false || !function_exists('wp_salt')) {
            return $html;
        }
        $salt = wp_salt();
        $pattern = '~<(script|style|textarea|title)\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>.*?(?:</\1\s*>|$)(*SKIP)(*F)'
            . '|<!--wpc-undated-preload:([a-f0-9]{24}):([A-Za-z0-9+/=]+)-->|<!--.*?(?:-->|$)(*SKIP)(*F)'
            . '|<[a-z][a-z0-9:_-]*(?=[\s/>])(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>(*SKIP)(*F)~is';
        return preg_replace_callback($pattern, static function ($match) use ($salt) {
            $stamp = substr(hash_hmac('sha256', $match[3], $salt), 0, 24);
            return hash_equals($stamp, $match[2]) ? (string) base64_decode($match[3], true) : $match[0];
        }, $html);
    }

    function wpc_preload_admission($html, $undatedOnly = false)
    {
        $until = wpc_copy_preload_until($html);
        return $until === 0 || (!$undatedOnly && $until > time()) ? $until : null;
    }

    function wpc_note_dated_publication_unavailable()
    {
        $journal = wpc_cflog_path();
        if ($journal === '' || !function_exists('wpc_cache_first_log')) {
            return;
        }
        $day = intdiv(time(), 86400);
        [$ok, $claimed] = wpc_fs_update($journal . '.dated-publication.stamp', static function ($last) use ($day) {
            return (int) $last >= $day ? [null, false] : [(string) $day, true];
        }, true);
        if ($ok && $claimed) {
            wpc_cache_first_log('dated-publication-unavailable');
        }
    }

    function wpc_cache_file_is_dated($mode)
    {
        return ($mode & 0111) === 0100;
    }

    function wpc_mark_dated_cache_file($temp)
    {
        $mode = @fileperms($temp);
        if ($mode === false || !function_exists('chmod') || !@chmod($temp, ($mode & 0666) | 0100)) {
            return false;
        }
        clearstatcache(true, $temp);
        if (wpc_cache_file_is_dated((int) @fileperms($temp))) {
            return true;
        }
        @chmod($temp, $mode & 0666);
        return false;
    }

    function wpc_gzip_copy_bytes($temp, &$html, &$until, $policyVersion = null)
    {
        if ($until !== 0) {
            $fresh = $until > time();
            if (!$fresh || !wpc_mark_dated_cache_file($temp)) {
                if ($fresh) {
                    wpc_note_dated_publication_unavailable();
                }
                $undated = wpc_copy_without_dated_preload($html);
                if ($undated === null) {
                    return false;
                }
                $html = function_exists('wpc_copy_mark') ? wpc_copy_mark($undated, true, $policyVersion) : $undated;
                $until = 0;
            }
        }
        $bytes = gzencode($html, 8);
        if ($bytes === false || $until === 0) {
            return $bytes;
        }
        $bytes[3] = "\x10";
        return substr($bytes, 0, 10) . 'wpc-until=' . $until . "\0" . substr($bytes, 10);
    }

    function wpc_open_cache_copy($path)
    {
        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            return null;
        }
        $stat = @fstat($stream);
        if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || $stat['size'] <= 0) {
            fclose($stream);
            return null;
        }
        return ['path' => $path, 'stream' => $stream, 'mtime' => $stat['mtime'], 'size' => $stat['size'], 'mode' => $stat['mode']];
    }

    function wpc_cache_copy_html(array $copy, $requireGzip = false)
    {
        $bytes = @stream_get_contents($copy['stream']);
        fseek($copy['stream'], $copy['offset']);
        if (!is_string($bytes) || strlen($bytes) !== $copy['size'] - $copy['offset']) {
            return false;
        }
        if ($requireGzip || ($copy['type'] === 'gzip' && substr($bytes, 0, 3) === "\x1f\x8b\x08")) {
            return function_exists('gzdecode') ? @gzdecode($bytes) : false;
        }
        return $bytes;
    }

    function wpc_stream_copy_is_gzip($stream)
    {
        $magic = @fread($stream, 3);
        rewind($stream);
        return $magic === "\x1f\x8b\x08";
    }

    function wpc_admit_page_file($path, $type)
    {
        $copy = wpc_open_cache_copy($path);
        if ($copy === null) {
            return null;
        }
        $copy += ['type' => $type, 'until' => 0, 'offset' => 0];
        if (!wpc_cache_file_is_dated($copy['mode'])) {
            return $copy;
        }
        $bufferSize = stream_set_chunk_size($copy['stream'], 31);
        $head = @fread($copy['stream'], 31);
        stream_set_chunk_size($copy['stream'], $bufferSize);
        if (!is_string($head) || $head === '') {
            return null;
        }
        if ($type === 'gzip' && substr($head, 0, 4) === "\x1f\x8b\x08\x10") {
            if (preg_match('/^wpc-until=([1-9][0-9]{9})\x00$/D', substr($head, 10), $match) !== 1) {
                return null;
            }
            $copy['until'] = (int) $match[1];
        } elseif ($type === 'html' && strpos($head, '<!--wpc-until:') === 0) {
            if (preg_match('/^<!--wpc-until:([1-9][0-9]{9})-->/', $head, $match) !== 1) {
                return null;
            }
            $copy['until'] = (int) $match[1];
            $copy['offset'] = strlen($match[0]);
        } else {
            return null;
        }
        if ($copy['until'] <= time() || fseek($copy['stream'], $copy['offset']) !== 0) {
            return null;
        }
        $html = wpc_cache_copy_html($copy, $type === 'gzip');
        if (wpc_copy_preload_until($html) !== $copy['until'] || $copy['until'] <= time()) {
            return null;
        }
        $copy['html'] = $html;
        return $copy;
    }

    function wpc_admit_cached_page($dir, $prefix, $family, $stale, $trace = false, $brotli = false)
    {
        $prefix .= $family;
        if (!wpc_forced_dncp_copy_ok(rtrim($dir, '/') . '/' . $prefix . 'index.html_gzip')) { return null; }
        $base = rtrim($dir, '/') . '/' . $prefix . 'index.html';
        if (!$trace && $stale && !@is_file($base) && !@is_file($base . '_gzip')) {
            $base = rtrim($dir, '/') . '/' . $prefix . 'stale.html';
        }
        foreach ($trace ? ['html', 'gzip'] : ['gzip', 'html'] as $type) {
            $path = $type === 'gzip' ? $base . '_gzip' : $base;
            $minSize = $trace ? ($type === 'gzip' ? 200 : 1024) : 1;
            if ($type === 'gzip' && !function_exists('readgzfile')) {
                continue;
            }
            $stat = @stat($path);
            if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || $stat['size'] < $minSize) {
                continue;
            }
            $context = ['stale' => $stale, 'prefix' => $prefix, 'family' => $family, 'shed' => $stale && $base !== rtrim($dir, '/') . '/' . $prefix . 'index.html' && ($GLOBALS['wpc_shed_seen'] ?? '') === rtrim($dir, '/') . '/' . $prefix];
            $brPath = $base . '_br';
            $brotliRecord = null;
            if ($brotli && !wpc_cache_file_is_dated($stat['mode'])
                && @is_file($brPath) && (int) @filesize($brPath) > 512) {
                $brotliRecord = wpc_copy_cohort_record($path);
                if (!$brotliRecord['lh']) {
                    $br = wpc_open_cache_copy($brPath);
                    if ($br !== null && $br['size'] > 512) {
                        return $br + ['type' => 'br', 'until' => 0, 'cohort' => $brotliRecord] + $context;
                    }
                }
            }
            $copy = wpc_admit_page_file($path, $type);
            if ($copy === null || $copy['size'] < $minSize) {
                return null;
            }
            if ($copy['until'] === 0 && !empty($brotliRecord['lh'])) {
                $br = wpc_open_cache_copy($brPath);
                if ($br !== null && $br['size'] > 512) {
                    $copy = $br + ['type' => 'br', 'until' => 0, 'cohort' => $brotliRecord, 'link_copy' => $copy];
                }
            }
            return $copy + $context;
        }
        return null;
    }

    function wpc_cache_control_override($name, $tags = false)
    {
        $name = strtolower($name);
        if ($name === 'surrogate-control' || $name === 'x-accel-expires' || substr($name, -14) === '-cache-control') {
            return true;
        }
        return $tags && in_array($name, ['cache-tag', 'cache-tags', 'surrogate-key', 'x-litespeed-tag', 'xkey', 'x-cache-tags', 'pragma', 'age', 'edge-control', 'digest', 'content-digest', 'repr-digest', 'content-md5', 'content-range'], true);
    }

    function wpc_drop_cache_control_overrides($tags = false)
    {
        if (headers_sent() || !function_exists('header_remove')) {
            return;
        }
        foreach (wpc_header_lines() as $line) {
            $name = trim(explode(':', (string) $line, 2)[0]);
            if (wpc_cache_control_override($name, $tags)) {
                header_remove($name);
            }
        }
    }

    function wpc_send_dated_no_store()
    {
        wpc_drop_cache_control_overrides();
        wpc_remove_header('Expires');
        wpc_send_header('Cache-Control: no-store, max-age=0');
        wpc_send_header('X-LiteSpeed-Cache-Control: no-cache');
    }

    function wpc_send_dated_freshness($deadline, $now, $ages, $litespeed = null)
    {
        if ($deadline <= $now) {
            wpc_send_dated_no_store();
            return;
        }
        $remaining = max(0, (int) floor($deadline - $now));
        if ($ages !== null) {
            [$browserAge, $edgeAge] = $ages;
            $browserAge = min($browserAge, $remaining);
            $cc = 'public, max-age=' . $browserAge . ($edgeAge > 0 ? ', s-maxage=' . min($edgeAge, $remaining) : '') . ', must-revalidate';
            wpc_send_header('Cache-Control: ' . $cc);
            wpc_send_header('Expires: ' . gmdate('D, d M Y H:i:s', (int) $now + $browserAge) . ' GMT');
        }
        if ($ages === null || $remaining === 0) {
            $litespeed = 'no-cache';
        } elseif ($litespeed === null) {
            $litespeed = 'public,max-age=' . $remaining;
        } elseif (stripos($litespeed, 'no-cache') === false) {
            $litespeed = preg_replace_callback('/\bmax-age\s*=\s*([0-9]+)/i', static function ($match) use ($remaining) {
                return 'max-age=' . min((int) $match[1], $remaining);
            }, $litespeed, -1, $count);
            if (!$count) {
                $litespeed = 'no-cache';
            }
        }
        wpc_send_header('X-LiteSpeed-Cache-Control: ' . $litespeed);
    }

    function wpc_limit_litespeed_dated_response($deadline, $ages, $noStore = false)
    {
        if (!defined('LSCWP_V') || !function_exists('add_filter')) {
            return;
        }
        add_filter('litespeed_buffer_after', static function ($html) use ($deadline, $ages, $noStore) {
            if (headers_sent() || !empty($GLOBALS['wpc_serve_faulted'])) {
                return $html;
            }
            $litespeed = null;
            foreach (wpc_header_lines() as $line) {
                if (stripos((string) $line, 'X-LiteSpeed-Cache-Control:') === 0) {
                    $litespeed = trim(substr($line, strlen('X-LiteSpeed-Cache-Control:')));
                }
            }
            wpc_drop_cache_control_overrides();
            if ($noStore) {
                wpc_remove_header('Expires');
                wpc_send_header('Cache-Control: no-store, max-age=0');
            }
            wpc_send_dated_freshness($deadline, microtime(true), $ages, $litespeed);
            return $html;
        }, PHP_INT_MAX);
    }

    function wpc_finish_dated_render($html, $ages = null, $private = false)
    {
        $deadline = wpc_copy_preload_until($html);
        if ($deadline === 0) {
            return $html;
        }
        if ((function_exists('wpc_policy_preview') && wpc_policy_preview() !== null) || !empty($GLOBALS['wpc_trial_render_private'])) {
            return $deadline > microtime(true) ? $html : (wpc_copy_without_dated_preload($html) ?? $html);
        }
        if (!headers_sent()) {
            wpc_dated_litespeed_control($deadline, $ages);
        }
        $now = microtime(true);
        if (!headers_sent()) {
            wpc_drop_cache_control_overrides();
            wpc_remove_header('Expires');
            $noStore = $ages === null && !$private;
            if ($noStore) {
                wpc_send_header('Cache-Control: no-store, max-age=0');
            }
            if ($deadline > $now && $ages !== null && wpc_copy_link_header_stored($html)) {
                wpc_link_headers_send($html);
            }
            wpc_send_dated_freshness($deadline, $now, $ages);
            wpc_limit_litespeed_dated_response($deadline, $ages, $noStore);
        }
        return $deadline > $now ? $html : (wpc_copy_without_dated_preload($html) ?? $html);
    }

    function wpc_dated_litespeed_control($deadline, $ages, $applyNow = true)
    {
        if (!defined('LSCWP_V') || !function_exists('do_action')) {
            return null;
        }
        $apply = static function ($now) use ($deadline, $ages) {
            $ttl = $ages !== null ? (int) floor($deadline - $now) : 0;
            if ($ttl > 0) {
                do_action('litespeed_control_set_ttl', $ttl);
            } else {
                do_action('litespeed_control_set_nocache', 'wpc: dated preload');
            }
        };
        if ($applyNow) {
            $apply(microtime(true));
        }
        if (!function_exists('add_action')) {
            return null;
        }
        $finish = static function () use ($deadline, $ages, $apply) {
            $now = microtime(true);
            $apply($now);
            if (!headers_sent() && empty($GLOBALS['wpc_serve_faulted'])) {
                wpc_send_dated_freshness($deadline, $now, $ages);
            }
        };
        add_action('litespeed_control_finalize', $finish, PHP_INT_MAX, 0);
        return $finish;
    }

    function wpc_send_stream($stream)
    {
        if (function_exists('fpassthru')) {
            $GLOBALS['wpc_serve_began'] = true;
            return fpassthru($stream);
        }
        $sent = 0;
        while (!feof($stream)) {
            $chunk = fread($stream, 65536);
            if (!is_string($chunk) || $chunk === '') {
                break;
            }
            echo $chunk;
            $GLOBALS['wpc_serve_began'] = true;
            $sent += strlen($chunk);
        }
        return $sent;
    }

    function wpc_serve_fault_strip()
    {
        if (!function_exists('header_remove')) {
            return;
        }
        $timing = [];
        if (function_exists('headers_list')) {
            foreach ((array) headers_list() as $line) {
                $parts = explode(':', (string) $line, 2);
                if (count($parts) === 2 && strcasecmp(trim($parts[0]), 'Server-Timing') === 0 && stripos($parts[1], 'wpc-') === false) {
                    $timing[] = trim($parts[1]);
                }
            }
        }
        foreach (['Server-Timing', 'X-Cache-By', 'Content-Encoding', 'Content-Length', 'ETag', 'Cache-Control', 'Expires', 'Last-Modified', 'X-WPC-CC', 'X-WPC-Cache',
                  'X-WPC-Doc-Tail', 'X-Accel-Buffering'] as $name) {
            wpc_remove_header($name);
        }
        wpc_drop_cache_control_overrides(true);
        unset($GLOBALS['wpc_cache_reason'], $GLOBALS['wpc_cache_hit_as']);
        foreach ($timing as $value) {
            wpc_send_header('Server-Timing: ' . $value, false);
        }
    }

    function wpc_serve_fault_bytes(array $copy)
    {
        if (isset($copy['html']) && is_string($copy['html']) && $copy['html'] !== '') {
            return $copy['html'];
        }
        $path = (string) ($copy['path'] ?? '');
        if (($copy['type'] ?? '') === 'br') {
            $base = substr($path, 0, -3);
            $path = @is_file($base . '_gzip') ? $base . '_gzip' : $base;
        }
        if ($path === '' || !@is_file($path) || !@is_readable($path)) {
            return null;
        }
        $bytes = @file_get_contents($path);
        if (!is_string($bytes) || $bytes === '') {
            return null;
        }
        if (substr($bytes, 0, 3) === "\x1f\x8b\x08") {
            $bytes = function_exists('gzdecode') ? @gzdecode($bytes) : false;
        } elseif (strpos($bytes, '<!--wpc-until:') === 0) {
            $bytes = (string) preg_replace('/^<!--wpc-until:[0-9]{10}-->/', '', $bytes);
        }
        return is_string($bytes) && $bytes !== '' ? $bytes : null;
    }

    function wpc_serve_fault_legacy_door($wordpress = false)
    {
        if ($wordpress || defined('WPC_DROPIN_DOOR_RETURNS')) {
            return false;
        }
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 6) as $frame) {
            if (($frame['function'] ?? '') !== 'getCache' || empty($frame['file']) || empty($frame['line'])) {
                continue;
            }
            $lines = @file((string) $frame['file']);
            if (!is_array($lines)) {
                return false;
            }
            $tail = implode('', array_slice($lines, (int) $frame['line'] - 1, 3));
            return preg_match('/getCache\s*\([^;]*\)\s*;\s*(?:die|exit)\b/i', $tail) === 1;
        }
        return false;
    }

    function wpc_serve_fault_note($error, $sent = false)
    {
        try {
            if (!function_exists('wpc_cache_first_log') || !empty($GLOBALS['wpc_serve_fault_logged'])) {
                return;
            }
            $GLOBALS['wpc_serve_fault_logged'] = true;
            $class = get_class($error);
            $message = substr((string) $error->getMessage(), 0, 120);
            $at = basename((string) $error->getFile()) . ':' . (int) $error->getLine();
            $gate = wpc_belt_rx_admit(['serve-fault-' . substr(md5($class . '|' . $at . '|' . $message), 0, 12)], 'serve-fault');
            if (empty($gate['admit'])) {
                return;
            }
            wpc_cache_first_log('serve-fault', '', isset($_SERVER['REQUEST_URI']) ? substr((string) $_SERVER['REQUEST_URI'], 0, 200) : '', [
                'class' => $class,
                'message' => $message,
                'at' => $at,
                'sent' => $sent ? 1 : 0,
            ]);
        } catch (\Throwable $ignored) {
        }
    }

    function wpc_serve_fault($copy, $error, $wordpress = false)
    {
        $began = !empty($GLOBALS['wpc_serve_began']) || headers_sent();
        wpc_serve_fault_note($error, $began);
        if ($began) {
            exit;
        }
        $GLOBALS['wpc_serve_faulted'] = true;
        try {
            if (defined('LSCWP_V') && function_exists('do_action')) {
                do_action('litespeed_control_set_nocache', 'wpc: serve fault');
            }
            $bytes = wpc_serve_fault_bytes(is_array($copy) ? $copy : []);
            wpc_serve_fault_strip();
            wpc_cache_reason_set('serve-fault');
            if ($bytes !== null) {
                wpc_send_header('Cache-Control: private, no-store, max-age=0');
                wpc_send_header('X-LiteSpeed-Cache-Control: no-cache');
                wpc_send_header('Content-Type: text/html; charset=UTF-8');
                $GLOBALS['wpc_serve_began'] = true;
                echo $bytes;
                exit;
            }
            wpc_remove_header('X-WPC-Plan');
            if (wpc_serve_fault_legacy_door($wordpress)) {
                wpc_send_header('Cache-Control: no-store, max-age=0');
                wpc_send_header('Retry-After: 1');
                if (function_exists('http_response_code')) {
                    http_response_code(503);
                }
                exit;
            }
        } catch (\Throwable $ignored) {
        }
    }

    function wpc_serve_cache_copy(array $copy, $prepare, $wordpress = false)
    {
        if (!wpc_forced_dncp_copy_ok($copy['path'])) {
            if (isset($copy['stream']) && is_resource($copy['stream'])) { fclose($copy['stream']); }
            return false;
        }
        unset($GLOBALS['wpc_serve_began']);
        try {
            wpc_serve_cache_copy_run($copy, $prepare, $wordpress);
        } catch (\Throwable $error) {
            wpc_serve_fault($copy, $error, $wordpress);
        }
    }

    function wpc_serve_cache_copy_run(array $copy, $prepare, $wordpress = false)
    {
        $ages = $prepare();
        $deadline = $copy['until'];
        if ($deadline !== 0 && !headers_sent()) {
            $now = microtime(true);
            if ($ages !== null && $deadline > $now) {
                wpc_link_headers_send_copy($copy['path'], $copy['html']);
            }
            if ($copy['stale']) {
                wpc_send_header('Cache-Control: ' . ($ages === null ? 'private, ' : '') . 'no-cache, max-age=0, must-revalidate');
                wpc_send_header('Expires: ' . gmdate('D, d M Y H:i:s', (int) $now - 60) . ' GMT');
                $ages = null;
            }
            if ($wordpress) {
                wpc_dated_litespeed_control($deadline, $ages);
                wpc_limit_litespeed_dated_response($deadline, $ages);
            }
            wpc_send_dated_freshness($deadline, microtime(true), $ages);
        }
        if (wpc_doc_tail_serve($copy)) {
            exit;
        }
        $stream = $copy['stream'];
        if ($copy['type'] === 'br') {
            wpc_send_header('Content-Encoding: br');
        } elseif ($copy['type'] === 'gzip') {
            if (($deadline === 0 || !array_diff(function_exists('ob_list_handlers') ? ob_list_handlers() : [], ['default output handler']))
                && wpc_send_gzip_copy($stream)) {
                exit;
            }
            if (isset($copy['html'])) {
                $GLOBALS['wpc_serve_began'] = true;
                echo $copy['html'];
                exit;
            }
            if (wpc_stream_copy_is_gzip($stream)) {
                if (!function_exists('stream_filter_append')) {
                    $html = wpc_cache_copy_html($copy, true);
                    if (is_string($html)) {
                        $GLOBALS['wpc_serve_began'] = true;
                        echo $html;
                        exit;
                    }
                } else {
                    stream_filter_append($stream, 'zlib.inflate', STREAM_FILTER_READ, ['window' => 31]);
                }
            }
        }
        wpc_send_stream($stream);
        exit;
    }

    function wpc_copy_family_on_disk($dir, $device, $includeShed = true)
    {
        $names = wpc_copy_names($dir, $device, WPC_COPY_FAMILY_LOCALONLY);
        foreach (['stale_gzip', 'stale_html', 'gzip', 'html'] as $name) {
            if (@is_file($names[$name]) && (int) @filesize($names[$name]) > 0
                && ($includeShed || strpos($name, 'stale_') !== 0 || !@is_file($names['shed']))) {
                return WPC_COPY_FAMILY_LOCALONLY;
            }
        }
        return '';
    }

    function wpc_current_gzip_copy($path, $readBody = false)
    {
        clearstatcache(true, $path);
        $stat = @stat($path);
        if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || $stat['size'] <= 0) {
            return null;
        }
        if (!$readBody && !wpc_cache_file_is_dated($stat['mode'])) {
            return ['path' => $path, 'mtime' => $stat['mtime'], 'size' => $stat['size'], 'until' => 0];
        }
        $copy = wpc_admit_page_file($path, 'gzip');
        if ($copy === null) {
            return null;
        }
        $result = ['path' => $path, 'mtime' => $copy['mtime'], 'size' => $copy['size'], 'until' => $copy['until']];
        if ($readBody) {
            $html = $copy['html'] ?? wpc_cache_copy_html($copy, true);
            if (!is_string($html)) {
                return null;
            }
            $result['html'] = $html;
        }
        return $result;
    }

    function wpc_copy_present_gzip($dir, $device = '', &$name = null, &$mtime = null)
    {
        $names = wpc_copy_names($dir, $device, wpc_copy_family_on_disk($dir, $device));
        $name = basename($names['gzip']);
        $copy = wpc_current_gzip_copy($names['gzip']);
        $mtime = $copy['mtime'] ?? null;
        return $copy['path'] ?? '';
    }

    function wpc_copy_read_gzip($dir, $device = '', $family = null)
    {
        $names = wpc_copy_names($dir, $device, $family ?? wpc_copy_family_on_disk($dir, $device));
        $copy = wpc_current_gzip_copy($names['gzip'], true);
        return $copy['html'] ?? '';
    }
}

if (!function_exists('wpc_served_head')) {

    function wpc_served_head($urlKey, $device)
    {
        try {
            $urlKey = ltrim((string) $urlKey, '/');
            if ($urlKey === '' || strpos($urlKey, '..') !== false || !defined('WPS_IC_CACHE')
                || ($device !== 'mobile' && $device !== 'desktop')) {
                return null;
            }
            $dir = rtrim(WPS_IC_CACHE, '/') . '/' . $urlKey . '/';
            $prefix = $device === 'mobile' ? 'mobile_' : '';
            $names = wpc_copy_names($dir, $prefix, wpc_copy_family_on_disk($dir, $prefix));
            $copy = null;
            foreach (['gzip', 'stale_gzip'] as $role) {
                clearstatcache(true, $names[$role]);
                if (@is_file($names[$role]) && (int) @filesize($names[$role]) > 0) {
                    $copy = wpc_current_gzip_copy($names[$role]);
                    break;
                }
            }
            if ($copy === null) {
                return null;
            }
            $record = json_decode((string) @file_get_contents($names['head'], false, null, 0, 4096), true);
            if (!is_array($record) || ($record['device'] ?? '') !== $device
                || (int) ($record['stored_at'] ?? 0) !== $copy['mtime']) {
                return null;
            }
            $head = [];
            foreach (['raw_b', 'gz6_b', 'crit_b', 'crit_gz6_b', 'wpc_b', 'wpc_gz6_b', 'other_b', 'other_gz6_b'] as $field) {
                if (!isset($record[$field]) || !is_int($record[$field]) || $record[$field] < 0) {
                    return null;
                }
                $head[$field] = $record[$field];
            }
            $head['device'] = $device;
            $head['stored_at'] = (int) $record['stored_at'];
            return $head;
        } catch (\Throwable $e) {
            return null;
        }
    }

    function wpc_served_head_for_dispatch($urlKey)
    {
        $head = wpc_served_head($urlKey, 'mobile');
        return $head !== null ? $head : wpc_served_head($urlKey, 'desktop');
    }
}

if (!function_exists('wpc_link_header_lines')) {

    function wpc_link_header_scan_bytes()
    {
        return 32768;
    }

    function wpc_link_header_serve_on()
    {
        if (defined('WPC_LCP_LINK_HEADER_OFF') && WPC_LCP_LINK_HEADER_OFF) {
            return false;
        }
        if ((function_exists('is_user_logged_in') && is_user_logged_in()) || (function_exists('is_admin') && is_admin())) {
            return false;
        }
        return !function_exists('apply_filters') || (bool) apply_filters('wpc_lcp_link_header', true);
    }

    function wpc_link_header_attr($tag, $name)
    {
        if (!preg_match('/\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', (string) $tag, $m)) {
            return null;
        }
        $raw = (isset($m[2]) && $m[2] !== '') ? $m[2] : $m[1];
        return html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    function wpc_link_header_url($value)
    {
        if (!is_string($value) || preg_match('#^https?://[\x21\x23-\x2b\x2d-\x3a\x3d\x3f-\x5b\x5d-\x7e]+$#i', $value) !== 1) {
            return false;
        }
        $host = parse_url($value, PHP_URL_HOST);
        return is_string($host) && preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', $host) === 1;
    }

    function wpc_link_header_text($value)
    {
        return is_string($value) && preg_match('/^[\x20\x21\x23-\x5b\x5d-\x7e]+$/', $value) === 1;
    }

    function wpc_link_header_lines($html)
    {
        $lines = [];
        if (!is_string($html) || strpos($html, 'data-wpc-lh') === false) {
            return $lines;
        }
        $head = substr($html, 0, wpc_link_header_scan_bytes());
        $end = stripos($head, '</head');
        if ($end !== false) {
            $head = substr($head, 0, $end);
        }
        $head = preg_replace('#<!--.*?(?:-->|$)|<(script|style|noscript|template)\b[^>]*>.*?(?:</\1\s*>|$)#is', '', $head);
        if (!is_string($head) || !preg_match_all('/<link\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', $head, $tags)) {
            return $lines;
        }
        $restricted = preg_match('/<head\b[^>]*\sdata-wpc-preload-lcp-only="1"/i', $head) === 1;
        $preconnects = [];
        $fontOrigins = [];
        $zoneFallback = '';
        $explicitPreconnect = $restricted;
        $preload = '';
        $imageSeen = false;
        foreach ($tags[0] as $tag) {
            $mark = wpc_link_header_attr($tag, 'data-wpc-lh');
            if ($mark === 'zone-preconnect' || $mark === 'font-preconnect' || $mark === 'font-origin-preconnect') {
                $explicitPreconnect = true;
                $href = trim((string) wpc_link_header_attr($tag, 'href'));
                if (strpos($href, '//') === 0) $href = 'https:' . $href;
                if (strcasecmp(trim((string) wpc_link_header_attr($tag, 'rel')), 'preconnect') === 0 && wpc_link_header_url($href) && !isset($preconnects[$mark])) {
                    $parts = parse_url($href);
                    $origin = ($mark === 'zone-preconnect' ? 'https' : strtolower($parts['scheme'])) . '://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
                    $line = 'Link: <' . $origin . '>; rel=preconnect';
                    $mode = preg_match('/\scrossorigin(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?(?=[\s\/>])/i', $tag, $cors)
                        ? '; crossorigin' . (strcasecmp(trim(($cors[1] ?? '') . ($cors[2] ?? '') . rtrim($cors[3] ?? '', '/')), 'use-credentials') === 0 ? '=use-credentials' : '') : '';
                    if ($mark === 'font-origin-preconnect') {
                        if ($mode === '; crossorigin') {
                            $fontOrigins[$origin] = $line . $mode;
                        }
                    } else {
                        $preconnects[$mark] = $line . $mode;
                    }
                }
                continue;
            }
            if ($imageSeen || ($mark !== '1' && $mark !== 'zone')) {
                continue;
            }
            if ($restricted && wpc_link_header_attr($tag, 'data-wpc-lcp-only') !== '1') {
                continue;
            }
            $rel = wpc_link_header_attr($tag, 'rel');
            $as = wpc_link_header_attr($tag, 'as');
            if ($rel === null || $as === null || strcasecmp(trim($rel), 'preload') !== 0 || strcasecmp(trim($as), 'image') !== 0) {
                continue;
            }
            if (wpc_preload_admission($tag) === null) {
                continue;
            }
            $href = trim((string) wpc_link_header_attr($tag, 'href'));
            $srcset = trim((string) wpc_link_header_attr($tag, 'imagesrcset'));
            if ($href === '' && $srcset !== '') {
                $href = (string) (wpc_srcset_urls($srcset)[0] ?? '');
            }
            if (!wpc_link_header_url($href)) {
                continue;
            }
            $imageSeen = true;
            $line = '<' . $href . '>; rel=preload; as=image';
            $priority = strtolower(trim((string) wpc_link_header_attr($tag, 'fetchpriority')));
            if ($priority === 'high' || $priority === 'low') {
                $line .= '; fetchpriority=' . $priority;
            }
            $ok = true;
            foreach (['imagesrcset', 'imagesizes', 'media', 'type'] as $param) {
                $value = wpc_link_header_attr($tag, $param);
                if ($value === null || trim($value) === '') {
                    continue;
                }
                if (!wpc_link_header_text(trim($value))) {
                    $ok = false;
                    break;
                }
                $line .= '; ' . $param . '="' . trim($value) . '"';
            }
            $anonymous = false;
            if (preg_match('/\scrossorigin(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?(?=[\s\/>])/i', $tag, $corsMode)) {
                $anonymous = strcasecmp(trim(($corsMode[1] ?? '') . ($corsMode[2] ?? '') . rtrim($corsMode[3] ?? '', '/')), 'use-credentials') !== 0;
                $line .= $anonymous ? '; crossorigin' : '; crossorigin="use-credentials"';
            }
            if ($ok && strlen($line) <= 2048) {
                $preload = 'Link: ' . $line;
            }
            if ($mark === 'zone' && !$anonymous && !isset($preconnects['zone-preconnect']) && wpc_link_header_attr($tag, 'data-wpc-pc-off') !== '1') {
                $parts = parse_url($href);
                $zoneFallback = strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
            }
        }
        if (!$explicitPreconnect && $preload !== '') {
            $lines[] = $preload;
        }
        if ($zoneFallback !== '' && !isset($preconnects['zone-preconnect'])) {
            $preconnects['zone-preconnect'] = 'Link: <' . $zoneFallback . '>; rel=preconnect';
        }
        if (isset($preconnects['zone-preconnect'])) {
            $lines[] = $preconnects['zone-preconnect'];
        }
        foreach ($fontOrigins as $line) {
            if (!in_array($line, $lines, true)) $lines[] = $line;
        }
        if (isset($preconnects['font-preconnect']) && (isset($preconnects['zone-preconnect']) || $fontOrigins !== [])
            && !in_array($preconnects['font-preconnect'], $lines, true)) {
            $lines[] = $preconnects['font-preconnect'];
        }
        if ($explicitPreconnect && $preload !== '') {
            $lines[] = $preload;
        }
        return $lines;
    }

    function wpc_link_header_scan_copy($copy_path, array $copy = [])
    {
        $copy = $copy['link_copy'] ?? $copy;
        if (isset($copy['stream'])) {
            if ($copy['type'] === 'br') {
                return '';
            }
            $stream = $copy['stream'];
            $filter = $copy['type'] === 'gzip' && wpc_stream_copy_is_gzip($stream)
                ? (function_exists('stream_filter_append') ? @stream_filter_append($stream, 'zlib.inflate', STREAM_FILTER_READ, ['window' => 31]) : false) : null;
            if ($filter === false) {
                return '';
            }
            $bytes = @fread($stream, wpc_link_header_scan_bytes());
            if ($filter !== null && function_exists('stream_filter_remove')) {
                @stream_filter_remove($filter);
            }
            fseek($stream, $copy['offset']);
            return is_string($bytes) ? $bytes : '';
        }
        $path = (string) $copy_path;
        if (substr($path, -3) === '_br') {
            $base = substr($path, 0, -3);
            $path = @is_file($base . '_gzip') ? $base . '_gzip' : $base;
        }
        if (!@is_readable($path)) {
            return '';
        }
        if (substr($path, -5) === '_gzip') {
            if (!function_exists('gzopen')) {
                return '';
            }
            $gz = @gzopen($path, 'rb');
            if (!$gz) {
                return '';
            }
            $bytes = @gzread($gz, wpc_link_header_scan_bytes());
            @gzclose($gz);
            return is_string($bytes) ? $bytes : '';
        }
        $bytes = @file_get_contents($path, false, null, 0, wpc_link_header_scan_bytes());
        return is_string($bytes) ? $bytes : '';
    }

    function wpc_link_headers_send($html)
    {
        try {
            if (headers_sent() || !wpc_link_header_serve_on()) {
                return 0;
            }
            $lines = wpc_link_header_lines($html);
            foreach ($lines as $line) {
                wpc_send_header($line, false);
                $GLOBALS['wpc_link_header_sent'][] = substr($line, 6);
            }
            return count($lines);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    function wpc_link_headers_send_copy($copy_path, $html = null, array $copy = [])
    {
        if (headers_sent() || !wpc_link_header_serve_on() || !($copy['cohort'] ?? wpc_copy_cohort_record($copy_path))['lh']) {
            return 0;
        }
        return wpc_link_headers_send($html ?? wpc_link_header_scan_copy($copy_path, $copy));
    }
}

if (!function_exists('wpc_ua_mobile_patterns')) {

    function wpc_ua_mobile_patterns()
    {
        return [
            'contains' => 'ipad|tablet|windows phone|mobile',
            'tokens'   => '2.0\ MMP|240x320|400X240|mobile|AvantGo|BlackBerry|Blazer|Cellphone|Danger|DoCoMo|Elaine/3.0|EudoraWeb|Googlebot-Mobile|hiptop|IEMobile|KYOCERA/WX310K|LG/U990|MIDP-2.|MMEF20|MOT-V|NetFront|Newt|Nintendo\ Wii|Nitro|Nokia|Opera\ Mini|Palm|PlayStation\ Portable|portalmmm|Proxinet|ProxiNet|SHARP-TQ-GX10|SHG-i900|Small|SonyEricsson|Symbian\ OS|SymbianOS|TS21i-10|UP.Browser|UP.Link|webOS|Windows\ CE|WinWAP|YahooSeeker/M1A1-R2D2|iPhone|iPod|Android|BlackBerry9530|LG-TU915\ Obigo|LGE\ VX|webOS|Nokia5800',
            'prefix'   => 'w3c\ |w3c-|acs-|alav|alca|amoi|audi|avan|benq|bird|blac|blaz|brew|cell|cldc|cmd-|dang|doco|eric|hipt|htc_|inno|ipaq|ipod|jigs|kddi|keji|leno|lg-c|lg-d|lg-g|lge-|lg/u|maui|maxo|midp|mits|mmef|mobi|mot-|moto|mwbp|nec-|newt|noki|palm|pana|pant|phil|play|port|prox|qwap|sage|sams|sany|sch-|sec-|send|seri|sgh-|shar|sie-|siem|smal|smar|sony|sph-|symb|t-mo|teli|tim-|tosh|tsm-|upg1|upsi|vk-v|voda|wap-|wapa|wapi|wapp|wapr|webc|winw|winw|xda\ |xda-',
        ];
    }

    function wpc_ua_mobile_match($agent)
    {
        $agent = strtolower((string) $agent);
        if ($agent === '') {
            return false;
        }
        $patterns = wpc_ua_mobile_patterns();
        return preg_match('#' . $patterns['contains'] . '|' . $patterns['tokens'] . '#i', $agent) === 1
            || preg_match('#^(?:' . $patterns['prefix'] . ')#i', $agent) === 1;
    }
}

if (!function_exists('wpc_cflog_path')) {

    if (!defined('WPC_CFLOG_HEADER')) {
        define('WPC_CFLOG_HEADER', "<?php exit; __halt_compiler();\n");
    }

    function wpc_cflog_path()
    {
        return defined('WPS_IC_CACHE') ? rtrim(WPS_IC_CACHE, '/') . '/wpc-cflog.php' : '';
    }

    function wpc_cflog_mask($value)
    {
        if (is_array($value)) {
            foreach ($value as $name => $item) {
                if (is_string($name) && is_string($item) && preg_match('/^(?:url|uri|request_uri|ref|referr?er)$/i', $name)) {
                    $item = (string) preg_replace('/[?#].*$/s', '', $item);
                }
                $value[$name] = is_string($name) && preg_match('/^(?:api_?key|ip|server_addr|remote_addr)$/i', $name)
                    && is_scalar($item) && (string) $item !== '' ? '[masked]' : wpc_cflog_mask($item);
            }
            return $value;
        }
        if (!is_string($value) || $value === '') {
            return $value;
        }
        $value = (string) preg_replace('/(api_?key(?:=|%3D|["\']?\s*[:=]\s*["\']?))[^&"\'\s,;}]+/i', '$1[masked]', $value);
        return (string) preg_replace_callback('/(?<![\d.]|[A-Za-z]\/)(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})(?![\d.])/', function ($octets) {
            return (int) $octets[1] === 127 || max((int) $octets[1], (int) $octets[2], (int) $octets[3], (int) $octets[4]) > 255
                ? $octets[0] : '[ip]';
        }, $value);
    }

    function wpc_cflog_append(array $entry, $nonblocking = false)
    {
        try {
            $file = wpc_cflog_path();
            $line = $file !== '' ? json_encode(wpc_cflog_mask($entry), JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR) : false;
            if (!is_string($line)) {
                return false;
            }
            if (!@is_dir(dirname($file))) {
                @mkdir(dirname($file), 0777, true);
            }
            $handle = @fopen($file, 'c+b');
            if (!$handle) {
                return false;
            }
            $lock = LOCK_EX | (($nonblocking || !empty($GLOBALS['wpc_settings_save_active'])) ? LOCK_NB : 0);
            if (!@flock($handle, $lock)) {
                @fclose($handle);
                return false;
            }
            $stat = @fstat($handle);
            $size = is_array($stat) ? (int) $stat['size'] : 0;
            $head = $size > 0 ? (string) @fread($handle, strlen(WPC_CFLOG_HEADER)) : '';
            if ($head !== WPC_CFLOG_HEADER || $size > 4194304) {
                $kept = '';
                if ($head === WPC_CFLOG_HEADER) {
                    @fseek($handle, $size - 1048576);
                    $tail = (string) @stream_get_contents($handle);
                    $newline = strpos($tail, "\n");
                    $kept = $newline === false ? '' : substr($tail, $newline + 1);
                }
                @ftruncate($handle, 0);
                @rewind($handle);
                @fwrite($handle, WPC_CFLOG_HEADER . $kept);
                wpc_cflog_retire_public_file();
            }
            @fseek($handle, 0, SEEK_END);
            $written = @fwrite($handle, $line . "\n");
            @fflush($handle);
            @flock($handle, LOCK_UN);
            @fclose($handle);
            return $written === strlen($line) + 1;
        } catch (\Throwable $e) {
            return false;
        }
    }

    function wpc_cflog_tail($bytes = 65536)
    {
        $file = wpc_cflog_path();
        $size = $file !== '' ? (int) @filesize($file) : 0;
        if ($size <= strlen(WPC_CFLOG_HEADER)) {
            return '';
        }
        $from = max(strlen(WPC_CFLOG_HEADER), $size - max(1, (int) $bytes));
        $tail = (string) @file_get_contents($file, false, null, $from);
        if ($from > strlen(WPC_CFLOG_HEADER)) {
            $newline = strpos($tail, "\n");
            $tail = $newline === false ? '' : substr($tail, $newline + 1);
        }
        return $tail;
    }

    function wpc_cflog_entries($bytes = 65536)
    {
        $entries = [];
        foreach (explode("\n", wpc_cflog_tail($bytes)) as $line) {
            $entry = $line !== '' ? json_decode($line, true) : null;
            if (is_array($entry)) {
                $entries[] = $entry;
            }
        }
        return $entries;
    }

    function wpc_cflog_lines($lines = 500, $since = 0)
    {
        $lines = max(1, min(20000, (int) $lines));
        $since = max(0, (int) $since);
        $kept = [];
        foreach (explode("\n", wpc_cflog_tail(4194304 + 65536)) as $line) {
            if ($line === '') {
                continue;
            }
            if ($since > 0) {
                $entry = json_decode($line, true);
                if (!is_array($entry) || (int) ($entry['t'] ?? 0) < $since) {
                    continue;
                }
            }
            $kept[] = $line;
        }
        return array_slice($kept, -$lines);
    }

    function wpc_cflog_retire_public_file()
    {
        if (defined('WPS_IC_CACHE') && @is_file(rtrim(WPS_IC_CACHE, '/') . '/wpc-cflog.jsonl')) {
            @unlink(rtrim(WPS_IC_CACHE, '/') . '/wpc-cflog.jsonl');
        }
    }
}

if (!function_exists('wpc_cache_first_log')) {
    function wpc_cache_first_log($event, $key = '', $url = '', $layers = [])
    {

        $GLOBALS['wpc_last_cache_log_event'] = [(string) $event, microtime(true)];
        try {

            if (function_exists('apply_filters') && !apply_filters('wpc_cflog_verbose', true)
                && preg_match('/^(warm-rx|warm-wrote|warm-fired|warm-coalesced|warm-cron|kick-rx|second-wave)$/', (string) $event)) {
                return false;
            }

            $entry = ['t' => time(), 'event' => (string) $event, 'key' => (string) $key, 'url' => (string) $url, 'layers' => $layers];
            $nonblocking = function_exists('wpc_dispatch_after_response_on') && wpc_dispatch_after_response_on()
                && ($event === 'page-saved' || $event === 'render-net-undrained' || !wpc_dispatch_after_response_background());
            $written = wpc_cflog_append($entry, $nonblocking);
            $persisted = (bool) $written;
            if (!$nonblocking && !$written && ($persisted = (bool) wpc_cflog_append($entry)) === false && function_exists('get_option')) {
                static $optionFallbackWrites = 0;
                if ($optionFallbackWrites < 3) {
                    $optionFallbackWrites++;
                    $log = get_option('wpc_cache_first_log', []);
                    if (!is_array($log)) {
                        $log = [];
                    }
                    $log[] = function_exists('wpc_cflog_mask') ? wpc_cflog_mask($entry) : $entry;
                    $persisted = (bool) update_option('wpc_cache_first_log', array_slice($log, -40), false);
                }
            }

            if ($event === 'land-saved' && isset($GLOBALS['wpc_pointer_sweep_lands'])) {
                return $persisted;
            }

            if (function_exists('wpc_auto_chain_maybe')
                && preg_match('/^(land-saved|fonts-landed|kick-rx|warm-rx)$/', (string) $event)) {
                wpc_auto_chain_maybe((string) $event);
            }

            if (function_exists('wpc_cohort_beacon_on') && wpc_cohort_beacon_on()) {
                if ($event === 'land-saved') {
                    wpc_cohort_beacon('crit_landed', ['key' => (string) $key]);
                } elseif ($event === 'fonts-landed') {
                    wpc_cohort_beacon('fonts_landed');
                } elseif ($event === 'warm-wrote' && defined('WPS_IC_CACHE') && defined('WPS_IC_CRITICAL')) {
                    $wpc_bl = rtrim(WPS_IC_CACHE, '/') . '/.beacon_armed';
                    if (!@file_exists($wpc_bl) && (string) $key !== '') {
                        $wpc_bc = WPS_IC_CRITICAL . $key . '/critical_desktop.css';
                        if (@is_readable($wpc_bc) && @filesize($wpc_bc) > 5) {
                            @touch($wpc_bl);
                            wpc_cohort_beacon('armed', ['key' => (string) $key]);
                        }
                    }
                }
            }

            if (function_exists('wpc_land_report') && ($event === 'land-finalize' || $event === 'land-saved')) {
                wpc_land_report((string) $key);
            }
            return $persisted;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('wpc_fs_log')) {

    function wpc_fs_log($event, $key, array $layers)
    {
        wpc_cache_first_log((string) $event, (string) $key, '', $layers);
    }
}

if (!function_exists('wpc_belt_receipt')) {

    function wpc_belt_receipt($event, array $fields = [], $sampled = false, $key = null)
    {
        try {
            $event = (string) $event;
            if (isset($GLOBALS['wpc_belt_receipts_written'][$event])) {
                return false;
            }
            $GLOBALS['wpc_belt_receipts_written'][$event] = 1;
            $siteWide = ($key === '');
            if ($key === null) {
                $key = function_exists('wpc_crit_push_url_key') ? (string) wpc_crit_push_url_key() : '';
            }
            $key = (string) $key;
            if ($sampled) {
                $gate = wpc_belt_rx_admit([$event], $key, $siteWide ? '' : (isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : ''));
                if (!in_array($event, $gate['admit'], true)) {
                    return false;
                }
                if (!empty($gate['sampled'])) {
                    $fields['sampled'] = 1;
                }
            }
            $url = isset($_SERVER['REQUEST_URI']) ? substr((string) $_SERVER['REQUEST_URI'], 0, 200) : '';
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log($event, $key, $url, $fields);
            } else {
                wpc_cflog_append(['t' => time(), 'event' => $event, 'key' => $key, 'url' => $url, 'layers' => $fields]);
            }
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('wpc_close_output_buffers')) {

    function wpc_close_output_buffers($flush = true, $floor = 0)
    {
        $floor = max(0, (int) $floor);
        while (($level = ob_get_level()) > $floor) {
            $closed = $flush ? @ob_end_flush() : @ob_end_clean();
            if (!$closed || ob_get_level() >= $level) {
                static $stopLogged = false;
                if (!$stopLogged && function_exists('wpc_cache_first_log')) {
                    $stopLogged = true;
                    $handlers = (array) ob_list_handlers();
                    wpc_cache_first_log('ob-close-stopped', '', '', [
                        'level' => ob_get_level(),
                        'floor' => $floor,
                        'handler' => (string) end($handlers),
                    ]);
                }
                return false;
            }
        }
        return true;
    }
}

if (!function_exists('wpc_loopback_send')) {

    function wpc_loopback_request_is_get()
    {
        return !isset($_SERVER['REQUEST_METHOD']) || strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'GET';
    }

    function wpc_loopback_nonget_receipt($what, $urlKey)
    {
        static $written = [];
        if (isset($written[$what])) {
            return;
        }
        $written[$what] = 1;
        $method = isset($_SERVER['REQUEST_METHOD']) ? substr(strtoupper((string) $_SERVER['REQUEST_METHOD']), 0, 16) : '';
        wpc_fs_log('nonget-refused', (string) $urlKey, ['what' => (string) $what, 'method' => $method]);
    }

    function wpc_loopback_request_is_https()
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    }

    function wpc_loopback_url_origin($url)
    {
        $parts = parse_url((string) $url);
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }
        return (isset($parts['scheme']) && strtolower($parts['scheme']) === 'https' ? 'https://' : 'http://')
            . $parts['host'] . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
    }

    function wpc_loopback_install_path_from_disk()
    {
        $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? @realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
        $wordpressRoot = defined('ABSPATH') ? @realpath(ABSPATH) : false;
        $base = '/';
        if ($documentRoot && $wordpressRoot) {
            $documentRoot = rtrim(str_replace('\\', '/', $documentRoot), '/');
            $wordpressRoot = rtrim(str_replace('\\', '/', $wordpressRoot), '/');
            if (strpos($wordpressRoot . '/', $documentRoot . '/') === 0) {
                $inside = trim(substr($wordpressRoot, strlen($documentRoot)), '/');
                $base = $inside === '' ? '/' : '/' . $inside . '/';
            }
        }
        return $base;
    }

    function wpc_loopback_install_url($relative)
    {
        $relative = ltrim((string) $relative, '/');
        $baked = defined('WPC_CACHE_HOST_CONFIG') ? WPC_CACHE_HOST_CONFIG : [];
        if (function_exists('site_url')) {
            $install = site_url('/');
        } elseif (!function_exists('wpc_cache_host_origin') || ($origin = wpc_cache_host_origin($_SERVER['HTTP_HOST'] ?? '', $baked)) === '') {
            return '';
        } elseif (!empty($baked['multisite'])) {
            $install = $origin . wpc_loopback_install_path_from_disk();
        } else {
            $install = $baked['install'] ?? '';
        }
        return wpc_loopback_url_origin($install) === '' ? '' : rtrim($install, '/') . '/' . $relative;
    }

    function wpc_loopback_page_url()
    {
        $origin = function_exists('wpc_cache_host_origin') ? wpc_cache_host_origin($_SERVER['HTTP_HOST'] ?? '') : '';
        $path = (string) (parse_url(isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH) ?: '/');
        return $origin === '' ? '' : $origin . $path;
    }

    function wpc_loopback_target($url)
    {
        $parts = parse_url((string) $url);
        if (!is_array($parts) || empty($parts['host'])) {
            return [];
        }
        $host = $parts['host'] . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        $path = (isset($parts['path']) && $parts['path'] !== '' ? $parts['path'] : '/')
            . (isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '');
        if (preg_match('/[^A-Za-z0-9.\-:\[\]]/', $host) || preg_match('/[\s"\'\x00-\x1f]/', $path)) {
            return [];
        }
        return ['https' => isset($parts['scheme']) && strtolower($parts['scheme']) === 'https', 'host' => $host, 'path' => $path];
    }

    function wpc_loopback_request(array $target, array $headers)
    {
        $request = 'GET ' . $target['path'] . " HTTP/1.1\r\nHost: " . $target['host'] . "\r\n";
        foreach ($headers as $name => $value) {
            $request .= $name . ': ' . preg_replace('/[\r\n]+/', ' ', (string) $value) . "\r\n";
        }
        return $request . "Connection: close\r\n\r\n";
    }

    if (!function_exists('wpc_loopback_open')) {
        function wpc_loopback_open($remote, &$errorNumber, &$errorText, $timeout, $context)
        {
            if (!function_exists('stream_socket_client')) {
                return false;
            }
            return @stream_socket_client($remote, $errorNumber, $errorText, $timeout, STREAM_CLIENT_CONNECT, $context);
        }
    }

    function wpc_loopback_unchunk($raw)
    {
        $body = '';
        $at = 0;
        $length = strlen($raw);
        while ($at < $length) {
            $lineEnd = strpos($raw, "\r\n", $at);
            if ($lineEnd === false) {
                break;
            }
            $size = hexdec(trim((string) strtok(substr($raw, $at, $lineEnd - $at), ';')));
            if ($size === 0) {
                return ['body' => $body, 'done' => true];
            }
            $body .= substr($raw, $lineEnd + 2, $size);
            $at = $lineEnd + 2 + $size + 2;
        }
        return ['body' => $body, 'done' => false];
    }

    function wpc_loopback_send(array $target, array $headers, $read = 0, $release = true, $confirm = false, $publicOnly = false)
    {
        if (wpc_upgrade_in_progress()) {
            return ['rung' => '', 'fin' => 0, 'status' => '', 'tries' => 'upgrade']
                + ($read > 0 ? ['code' => 0, 'head' => '', 'body' => '', 'complete' => 0] : []);
        }
        $read = max(0, (int) $read);
        $released = false;
        if ($release && function_exists('wpc_finish_request')) {
            $released = (bool) wpc_finish_request();
        } elseif ($release && function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
            $released = true;
        } elseif ($release) {
            wpc_close_output_buffers(true);
            @flush();
            if (function_exists('litespeed_finish_request')) {
                @litespeed_finish_request();
                $released = true;
            }
        }
        $request = wpc_loopback_request($target, $headers);
        $https = !empty($target['https']);
        $hostName = (string) preg_replace('/:\d+$/', '', (string) $target['host']);
        $port = $https ? 443 : 80;
        if (preg_match('/:(\d+)$/', (string) $target['host'], $portMatch)) {
            $port = (int) $portMatch[1];
        }
        $context = $https ? stream_context_create(['ssl' => [
            'peer_name' => $hostName, 'SNI_enabled' => true,
            'verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true,
        ]]) : stream_context_create();
        $publicRequest = $request;
        $publicContext = $context;
        if ($https && function_exists('wpc_own_edge_request_args')) {
            $own = wpc_own_edge_request_args('https://' . $target['host'] . $target['path'], ['headers' => $headers]);
            if (isset($own['headers']['x-origin-auth'])) {
                $publicRequest = wpc_loopback_request($target, $own['headers']);
                $publicContext = stream_context_create(['ssl' => ['peer_name' => $hostName, 'SNI_enabled' => true, 'verify_peer' => true, 'verify_peer_name' => true]]);
            }
        }
        $tries = [];
        $answer = ['code' => 0, 'head' => '', 'body' => '', 'complete' => 0];
        foreach (($publicOnly ? [$hostName] : ['127.0.0.1', 'localhost', $hostName]) as $rung) {
            $errorNumber = 0;
            $errorText = '';
            $isPublic = $rung === $hostName;
            $socket = wpc_loopback_open(($https ? 'tls://' : 'tcp://') . $rung . ':' . $port, $errorNumber, $errorText, ($released || $read || $confirm) ? 1.0 : 0.3, $isPublic ? $publicContext : $context);
            if (!$socket) {
                $tries[] = $rung . '(' . (int) $errorNumber . ')';
                continue;
            }
            @stream_set_timeout($socket, 0, 200000);
            @fwrite($socket, $isPublic ? $publicRequest : $request);
            $status = '';
            if ($read > 0) {
                $answer = ['code' => 0, 'head' => '', 'body' => '', 'complete' => 0];
                $raw = '';
                $eof = false;
                $deadline = microtime(true) + 20;
                @stream_set_timeout($socket, 5, 0);
                while (strlen($raw) < $read && microtime(true) < $deadline) {
                    $piece = @fread($socket, 65536);
                    if ($piece === false || $piece === '') {
                        $eof = @feof($socket);
                        break;
                    }
                    $raw .= $piece;
                }
                $split = strpos($raw, "\r\n\r\n");
                if ($split !== false) {
                    $answer['head'] = substr($raw, 0, $split);
                    $answer['body'] = substr($raw, $split + 4);
                    $status = (string) strtok($answer['head'], "\r\n");
                    $closed = $eof && strlen($raw) < $read;
                    if (preg_match('/^Transfer-Encoding:[^\r\n]*chunked/im', $answer['head'])) {
                        $chunks = wpc_loopback_unchunk($answer['body']);
                        $answer['body'] = $chunks['body'];
                        $closed = $closed && $chunks['done'];
                    } elseif (preg_match('/^Content-Length:\s*(\d+)/im', $answer['head'], $lengthMatch)) {
                        $closed = $closed && strlen($answer['body']) >= (int) $lengthMatch[1];
                    }
                    $answer['complete'] = $closed ? 1 : 0;
                }
            } elseif ($released || $confirm) {
                @stream_set_timeout($socket, 3, 0);
                $status = trim((string) @fgets($socket));
            }
            @fclose($socket);
            $code = preg_match('#^HTTP/\S+\s+(\d{3})#', $status, $codeMatch) ? (int) $codeMatch[1] : 0;
            $answer['code'] = $code;
            if ($rung !== $hostName && ($code === 0 ? ($read > 0 || $confirm)
                    : ($code < 200 || $code >= 300))) {
                $tries[] = $rung . '(' . ($code === 0 ? 'nohttp' : 'http' . $code) . ')';
                continue;
            }
            return ['rung' => $rung, 'fin' => $released ? 1 : 0, 'status' => substr($status, 0, 40), 'tries' => implode(',', $tries)] + ($read > 0 ? $answer : []);
        }
        return ['rung' => '', 'fin' => $released ? 1 : 0, 'status' => '', 'tries' => implode(',', $tries)] + ($read > 0 ? ['code' => 0, 'head' => '', 'body' => '', 'complete' => 0] : []);
    }
}

if (!function_exists('wpc_own_edge_request_args')) {

    function wpc_own_edge_request_args($url, array $args = [])
    {
        if (!function_exists('get_option') || !function_exists('home_url')) {
            return $args;
        }
        $token = trim((string) get_option('wpc_cf_bypass_tok2114', ''));
        if ($token === '' || preg_match('/[^\x21-\x7e]/', $token)) {
            return $args;
        }
        $parts = parse_url((string) $url);
        $home = parse_url((string) home_url('/'));
        if (!is_array($parts) || !is_array($home) || empty($parts['host']) || empty($home['host'])) {
            return $args;
        }
        if (!isset($parts['scheme']) || strtolower($parts['scheme']) !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return $args;
        }
        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return $args;
        }
        $bare = function ($host) {
            $host = strtolower((string) $host);
            return strpos($host, 'www.') === 0 ? substr($host, 4) : $host;
        };
        if ($bare($parts['host']) !== $bare($home['host'])) {
            return $args;
        }
        $headers = [];
        foreach (isset($args['headers']) && is_array($args['headers']) ? $args['headers'] : [] as $name => $value) {
            if (strtolower((string) $name) !== 'x-origin-auth') {
                $headers[$name] = $value;
            }
        }
        $headers['x-origin-auth'] = $token;
        $args['headers'] = $headers;
        $args['sslverify'] = true;
        $args['redirection'] = 0;
        return $args;
    }
}

if (!function_exists('wpc_response_is_challenge')) {

    function wpc_response_is_challenge($response)
    {
        if (!is_array($response) || !isset($response['response']['code'])) {
            return false;
        }
        $headers = isset($response['headers']) ? $response['headers'] : [];
        if ((is_array($headers) || $headers instanceof ArrayAccess) && isset($headers['cf-mitigated']) && (string) $headers['cf-mitigated'] !== '') {
            return true;
        }
        $code = (int) $response['response']['code'];
        if ($code >= 200 && $code < 300) {
            return false;
        }
        $body = isset($response['body']) ? (string) $response['body'] : '';
        foreach (['Just a moment', 'cf-chl', 'Attention Required', 'Checking your browser'] as $marker) {
            if (stripos($body, $marker) !== false) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('wpc_own_html_get')) {

    function wpc_own_html_get($url, array $args = [])
    {
        $edgeArgs = wpc_own_edge_request_args($url, $args);
        $target = function_exists('wpc_loopback_target') && function_exists('wpc_loopback_send') ? wpc_loopback_target($url) : [];
        if ($target) {
            $headers = [];
            foreach (isset($args['headers']) && is_array($args['headers']) ? $args['headers'] : [] as $name => $value) {
                $headers[$name] = $value;
            }
            if (isset($args['user-agent']) && (string) $args['user-agent'] !== '') {
                $headers['User-Agent'] = (string) $args['user-agent'];
            }
            $names = array_change_key_case($headers, CASE_LOWER);
            if (!isset($names['accept-encoding'])) {
                $headers['Accept-Encoding'] = 'identity';
            }
            $sent = wpc_loopback_send($target, $headers, 4194304, false);
            $code = isset($sent['code']) ? (int) $sent['code'] : 0;
            if ($code >= 200 && ($code < 300 || $code >= 400)) {
                $answerHeaders = [];
                foreach (preg_split('/\r\n/', (string) $sent['head']) as $line) {
                    $at = strpos($line, ':');
                    if ($at > 0) {
                        $name = strtolower(trim(substr($line, 0, $at)));
                        $value = trim(substr($line, $at + 1));
                        $answerHeaders[$name] = isset($answerHeaders[$name]) ? $answerHeaders[$name] . ', ' . $value : $value;
                    }
                }
                $body = (string) $sent['body'];
                if (isset($answerHeaders['content-encoding']) && stripos($answerHeaders['content-encoding'], 'gzip') !== false && function_exists('gzdecode')) {
                    $plain = @gzdecode($body);
                    $body = is_string($plain) ? $plain : $body;
                }
                $direct = ['headers' => $answerHeaders, 'body' => $body, 'response' => ['code' => $code, 'message' => ''], 'cookies' => [], 'filename' => null, 'http_response' => null, 'wpc_direct' => 1];
                if (!isset($edgeArgs['headers']['x-origin-auth']) || !wpc_response_is_challenge($direct)) {
                    return $direct;
                }
            }
        }
        return wp_remote_get($url, $edgeArgs);
    }
}

if (!function_exists('wpc_warm_request')) {

    function wpc_warm_secret()
    {
        static $secret = null;
        if ($secret !== null) {
            return $secret;
        }
        $parts = '';
        foreach (['AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $constant) {
            if (defined($constant)) {
                $parts .= (string) constant($constant);
            }
        }
        $secret = hash('sha256', 'wpc-warm|' . $parts);
        return $secret;
    }

    function wpc_warm_host($host)
    {
        $host = (string) preg_replace('/:\d+$/', '', (string) $host);
        $host = function_exists('mb_strtolower') ? mb_strtolower($host, 'UTF-8') : strtolower($host);
        if ($host === '' || preg_match('/^[\x00-\x7F]*$/', $host) === 1) {
            return $host;
        }
        if (function_exists('idn_to_ascii')) {
            $ascii = defined('INTL_IDNA_VARIANT_UTS46') ? @idn_to_ascii($host, defined('IDNA_NONTRANSITIONAL_TO_ASCII') ? IDNA_NONTRANSITIONAL_TO_ASCII : 0, INTL_IDNA_VARIANT_UTS46) : @idn_to_ascii($host);
            if (is_string($ascii) && $ascii !== '') {
                return strtolower($ascii);
            }
        }
        foreach (['WpOrg\\Requests\\IdnaEncoder', 'Requests_IDNAEncoder'] as $class) {
            if (class_exists($class) && method_exists($class, 'encode')) {
                try {
                    return strtolower((string) $class::encode($host));
                } catch (\Throwable $e) {
                }
            }
        }
        return $host;
    }

    function wpc_warm_mac($host, $path, $time, $kind = 'warm')
    {
        $host = wpc_warm_host($host);
        $path = (string) explode('?', (string) $path, 2)[0];
        $path = (string) preg_replace_callback('/%([0-9a-fA-F]{2})/', function ($found) {
            $character = chr(hexdec($found[1]));
            return preg_match('/^[A-Za-z0-9._~-]$/', $character) === 1 ? $character : '%' . strtoupper($found[1]);
        }, $path);
        $path = (string) preg_replace_callback('/[\x80-\xFF]/', function ($found) {
            return '%' . strtoupper(bin2hex($found[0]));
        }, $path);
        return substr(hash_hmac('sha256', ($kind === 'diag' ? 'diag' : 'warm') . '|' . $host . '|' . $path . '|' . (int) $time, wpc_warm_secret()), 0, 20);
    }

    function wpc_warm_header_for($url, $kind = 'warm')
    {
        $parts = parse_url((string) $url);
        $time = time();
        return $time . '.' . wpc_warm_mac(isset($parts['host']) ? (string) $parts['host'] : '', isset($parts['path']) && $parts['path'] !== '' ? (string) $parts['path'] : '/', $time, $kind);
    }

    function wpc_warm_header_for_target(array $target)
    {
        return wpc_warm_header_for((!empty($target['https']) ? 'https' : 'http') . '://' . (string) ($target['host'] ?? '') . (string) ($target['path'] ?? '/'));
    }

    function wpc_warm_unsigned_note($kind, $why)
    {
        try {
            if (!function_exists('wpc_belt_rx_admit') || !function_exists('wpc_cache_first_log') || isset($GLOBALS['wpc_belt_receipts_written']['warm-unsigned'])) {
                return;
            }
            $GLOBALS['wpc_belt_receipts_written']['warm-unsigned'] = 1;
            $gate = wpc_belt_rx_admit(['warm-unsigned'], '', '');
            if (!in_array('warm-unsigned', $gate['admit'], true)) {
                return;
            }
            $host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
            $path = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
            wpc_cache_first_log('warm-unsigned', '', '', [
                'kind' => $kind === 'diag' ? 'diag' : 'warm', 'why' => (string) $why,
                'host_len' => strlen($host), 'path_len' => strlen($path),
                'absolute' => preg_match('#^[a-z][a-z0-9+.-]*://#i', $path) === 1 ? 1 : 0,
                'percent' => strpos($path, '%') !== false ? 1 : 0,
            ]);
        } catch (\Throwable $e) {
        }
    }

    function wpc_warm_request($kind = 'warm')
    {
        $name = $kind === 'diag' ? 'HTTP_X_WPC_DIAG' : 'HTTP_X_WPC_CACHE_WARM';
        $value = isset($_SERVER[$name]) ? (string) $_SERVER[$name] : '';
        if ($value === '') {
            return false;
        }
        $why = 'format';
        if (preg_match('/^(\d{9,11})\.([a-f0-9]{20})$/', $value, $found) === 1) {
            $why = 'window';
            if (abs(time() - (int) $found[1]) <= 1800) {
                $host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
                $path = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
                if (hash_equals(wpc_warm_mac($host, $path, (int) $found[1], $kind), $found[2])) {
                    return true;
                }
                $why = 'hash';
            }
        }
        if (wpc_off_flag('off_warm_sig')) {
            return !empty($_SERVER[$name]);
        }
        wpc_warm_unsigned_note($kind, $why);
        return false;
    }
}

if (!function_exists('wpc_debug_detail_request')) {

    function wpc_debug_detail_request()
    {
        return !empty($_SERVER['HTTP_X_WPC_DEBUG']) && function_exists('wpc_warm_request') && wpc_warm_request('diag');
    }
}

if (!function_exists('wpc_ua_is_robot')) {

    function wpc_ua_is_robot($ua = null)
    {
        $ua = $ua === null ? (isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '') : (string) $ua;
        return $ua === '' || preg_match('/bot|crawl|spider|slurp|facebookexternalhit|headless|curl\/|python-|wget|go-http|java\/|httpclient|libwww|semrush|ahrefs|mj12|bingpreview|wp-compress/i', $ua) === 1;
    }
}
if (!function_exists('wpc_request_is_human')) {

    function wpc_request_is_human()
    {
        if (wpc_warm_request()
            || (function_exists('wp_doing_cron') && wp_doing_cron())
            || (defined('WP_CLI') && WP_CLI)) {
            return false;
        }
        if (wpc_ua_is_robot()) {
            return false;
        }
        return !(empty($_COOKIE) && empty($_SERVER['HTTP_ACCEPT_LANGUAGE']));
    }
}

if (!function_exists('wpc_address_identity')) {

    function wpc_address_identity($address)
    {
        $address = trim((string) $address);
        if ($address === '') {
            return '';
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $address) !== 1) {
            $address = 'http://' . ltrim($address, '/');
        }
        $parts = parse_url($address);
        $host = strtolower((string) ($parts['host'] ?? ''));
        return (strpos($host, 'www.') === 0 ? substr($host, 4) : $host) . '/' . trim((string) ($parts['path'] ?? ''), '/');
    }

    function wpc_page_address_differs($dir, $url)
    {
        $dir = rtrim((string) $dir, '/');
        if ($dir === '') {
            return false;
        }
        $files = [$dir . '/url.txt'];
        if (defined('WPS_IC_CRITICAL')) {
            $files[] = rtrim(WPS_IC_CRITICAL, '/') . '/' . basename($dir) . '/url.txt';
        }
        foreach ($files as $file) {
            if (@is_readable($file)) {
                $stored = wpc_address_identity((string) @file_get_contents($file));
                if ($stored !== '') {
                    return $stored !== wpc_address_identity($url);
                }
            }
        }
        return false;
    }
}

if (!function_exists('wpc_crit_canonical_key')) {

    function wpc_crit_canonical_key($url)
    {
        if (!is_string($url) || preg_match('//u', $url) !== 1) {
            return null;
        }
        $space = '[\x{9}-\x{D}\x{20}\x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]';
        $u = preg_replace('/^' . $space . '+|' . $space . '+$/u', '', $url);
        if (!is_string($u) || $u === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $u) !== 1) {
            $u = 'https://' . preg_replace('#^(?://|:\/\/)#', '', $u);
        }
        $u = preg_replace('#^http://#i', 'https://', $u);
        $u = str_replace(array("\t", "\n", "\r"), '', trim($u, "\x00..\x20"));
        $rest = ltrim((string) preg_replace('#^https?:#i', '', $u), "/\\");
        $authorityEnd = strcspn($rest, "/\\?#");
        $authority = (string) substr($rest, 0, $authorityEnd);
        $tail = (string) substr($rest, $authorityEnd);
        $at = strrpos($authority, '@');
        $hostPort = $at === false ? $authority : (string) substr($authority, $at + 1);
        if ($hostPort === '' || $hostPort[0] === '[') {
            return null;
        }
        $colon = strpos($hostPort, ':');
        $host = $colon === false ? $hostPort : (string) substr($hostPort, 0, $colon);
        $port = $colon === false ? '' : (string) substr($hostPort, $colon + 1);
        if ($port !== '' && (!ctype_digit($port) || strlen(ltrim($port, '0')) > 5 || (int) $port > 65535)) {
            return null;
        }
        $host = rawurldecode($host);
        if ($host === '' || preg_match('//u', $host) !== 1 || preg_match('/[\x00-\x20#\/:<>?@\[\\\\\]^|%\x7f]/', $host) === 1) {
            return null;
        }
        if (preg_match('/[^\x00-\x7f]/', $host) === 1) {
            if (!function_exists('idn_to_ascii')) {
                return null;
            }
            $ascii = idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
            if (!is_string($ascii) || $ascii === '') {
                return null;
            }
            $host = $ascii;
        }
        $host = strtolower($host);
        $parts = explode('.', $host);
        $last = (string) end($parts);
        if ($last === '' && count($parts) > 1) {
            $last = (string) $parts[count($parts) - 2];
        }
        if ($last !== '' && (ctype_digit($last) || preg_match('/^0x[0-9a-f]*$/D', $last) === 1)) {
            if (count($parts) > 1 && end($parts) === '') {
                array_pop($parts);
            }
            if (count($parts) > 4) {
                return null;
            }
            $numbers = array();
            foreach ($parts as $part) {
                if ($part === '') {
                    return null;
                }
                if (preg_match('/^0x([0-9a-f]*)$/D', $part, $hex) === 1) {
                    $number = $hex[1] === '' ? 0 : hexdec($hex[1]);
                } elseif (strlen($part) > 1 && $part[0] === '0') {
                    if (preg_match('/^[0-7]+$/D', $part) !== 1) {
                        return null;
                    }
                    $number = octdec($part);
                } elseif (ctype_digit($part)) {
                    $number = (float) $part;
                } else {
                    return null;
                }
                $numbers[] = $number;
            }
            $final = array_pop($numbers);
            foreach ($numbers as $number) {
                if ($number > 255) {
                    return null;
                }
            }
            if ($final >= pow(256, 5 - count($parts))) {
                return null;
            }
            $address = (float) $final;
            foreach ($numbers as $position => $number) {
                $address += $number * pow(256, 3 - $position);
            }
            $host = (int) ($address / 16777216) % 256 . '.' . (int) ($address / 65536) % 256 . '.' . (int) ($address / 256) % 256 . '.' . (int) $address % 256;
        }
        if (strpos($host, 'www.') === 0) {
            $host = (string) substr($host, 4);
        }
        if ($host === '' || strpos($host, '.') === false || preg_match('/^[a-z0-9.-]+$/D', $host) !== 1) {
            return null;
        }

        $fragmentAt = strpos($tail, '#');
        if ($fragmentAt !== false) {
            $tail = (string) substr($tail, 0, $fragmentAt);
        }
        $queryAt = strpos($tail, '?');
        $query = $queryAt === false ? '' : (string) substr($tail, $queryAt + 1);
        $path = str_replace('\\', '/', $queryAt === false ? $tail : (string) substr($tail, 0, $queryAt));
        $path = (string) preg_replace_callback('/[\x00-\x20"<>^`{}\x7f-\xff]/', function ($m) {
            return '%' . strtoupper(bin2hex($m[0]));
        }, $path);
        $segments = array();
        $pieces = $path === '' ? array() : explode('/', (string) substr($path, 1));
        foreach ($pieces as $at => $piece) {
            $dots = strtolower($piece);
            $isLast = $at === count($pieces) - 1;
            if ($dots === '..' || $dots === '.%2e' || $dots === '%2e.' || $dots === '%2e%2e') {
                array_pop($segments);
                if ($isLast) {
                    $segments[] = '';
                }
            } elseif ($dots === '.' || $dots === '%2e') {
                if ($isLast) {
                    $segments[] = '';
                }
            } else {
                $segments[] = $piece;
            }
        }
        $path = '/' . implode('/', $segments);
        if (strlen($path) > 1 && substr($path, -1) === '/') {
            $path = (string) substr($path, 0, -1);
        }

        $service = array(
            'criticalcombine' => 1, 'disablewpc' => 1, 'forcecritical' => 1, 'testcompliant' => 1,
            'wpcprobe' => 1, 'nocache' => 1, 'disable_cache' => 1, 'ab' => 1,
            'source' => 1, 'sync' => 1, 'force' => 1, 'version' => 1, 'tpl_key' => 1, 'post_modified' => 1,
            'adaptive_q' => 1, 'verify' => 1, 'target_butter' => 1, 'crit' => 1, 'uv' => 1, 'icv' => 1,
        );
        $decode = function ($raw) {
            $text = urldecode($raw);
            if (preg_match('//u', $text) !== 1) {
                if (!function_exists('mb_substitute_character') || !function_exists('mb_convert_encoding')) {
                    return null;
                }
                $was = mb_substitute_character();
                mb_substitute_character(0xFFFD);
                $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
                mb_substitute_character($was);
            }
            return $text;
        };
        $kept = array();
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            $equals = strpos($pair, '=');
            $name = $decode($equals === false ? $pair : (string) substr($pair, 0, $equals));
            $value = $decode($equals === false ? '' : (string) substr($pair, $equals + 1));
            if ($name === null || $value === null) {
                return null;
            }
            $lower = function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
            if (isset($service[$lower]) || strncmp($lower, 'wpc', 3) === 0) {
                continue;
            }
            $kept[] = array($name, $value);
        }
        $order = function ($text) {
            return (string) preg_replace('/[\xF0-\xF4][\x80-\xBF]{3}/', "\xED" . '$0', $text);
        };
        usort($kept, function ($a, $b) use ($order) {
            $byName = strcmp($order($a[0]), $order($b[0]));
            return $byName !== 0 ? $byName : strcmp($order($a[1]), $order($b[1]));
        });
        $pairs = array();
        foreach ($kept as $entry) {
            $pairs[] = $entry[0] . '=' . $entry[1];
        }
        return $host . $path . ($pairs ? '?' . implode('&', $pairs) : '');
    }
}

if (!function_exists('wpc_crit_key_binds')) {

    function wpc_crit_key_binds($signedKey, array $pageAddresses, $pageKey)
    {
        $signedKey = (string) $signedKey;
        $signedCanon = wpc_crit_canonical_key($signedKey);
        if ($signedCanon !== null) {
            foreach ($pageAddresses as $address) {
                if (wpc_crit_canonical_key((string) $address) === $signedCanon) {
                    return true;
                }
            }
        }
        $pageKey = ltrim((string) $pageKey, '/');
        if ($pageKey === '' || !class_exists('wps_ic_url_key')) {
            return false;
        }
        return ltrim((string) (new wps_ic_url_key())->setup((string) strtok($signedKey, '?')), '/') === $pageKey;
    }
}

if (!function_exists('wpc_cache_phase_on')) {

    function wpc_cache_phase_on($phase)
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('cache_' . (string) $phase) === 1;
    }
}

if (!function_exists('wpc_identity_file')) {

    function wpc_identity_file($dir, $identity = '')
    {
        return rtrim((string) $dir, '/') . '/wpc-id' . ((string) $identity === '' ? '' : '-' . $identity);
    }

    function wpc_identity_on()
    {
        return !function_exists('wpc_off_flag') || !wpc_off_flag('off_cache_identity');
    }

    function wpc_identity_foreign($dir, $identity = null)
    {
        if ($identity === null) {
            $identity = class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'pageIdentity') ? wps_ic_url_key::pageIdentity() : '';
        }
        if ((string) $identity === '' || is_file(wpc_identity_file($dir, $identity))) {
            return false;
        }
        return is_file(wpc_identity_file($dir)) && wpc_identity_on();
    }

    function wpc_identity_copy_files($dir)
    {
        $files = [];
        foreach ((array) @scandir(rtrim((string) $dir, '/')) as $name) {
            if (preg_match('/^(?:[a-z0-9-]+_)*(?:index\.html(?:_gzip|_br|_brtail|_md5)?|stale\.(?:html(?:_gzip|_br)?|shed)|stale-rendered\.txt|wpc-rewarm43\.txt|links\.txt|head\.json|cohort\.txt|reason\.txt)$/', (string) $name) === 1) {
                $files[] = rtrim((string) $dir, '/') . '/' . $name;
            }
        }
        return $files;
    }

    function wpc_identity_markers($dir)
    {
        $markers = [];
        foreach ((array) @scandir(rtrim((string) $dir, '/')) as $name) {
            if (preg_match('/^wpc-id-([0-9a-f]{32})$/', (string) $name, $found) === 1) {
                $markers[rtrim((string) $dir, '/') . '/' . $name] = $found[1];
            }
        }
        return $markers;
    }

    function wpc_identity_rewrite($file, $text)
    {
        $handle = @fopen($file, 'r+b');
        if ($handle) {
            @ftruncate($handle, 0);
            @fwrite($handle, (string) $text);
            @fclose($handle);
        }
    }

    function wpc_identity_clean_address($address)
    {
        return (string) wps_ic_url_key::sanitizeSameHostUrl(trim((string) $address));
    }

    function wpc_identity_claim($dir, $identity, $address = '')
    {
        if (!wpc_identity_on()) {
            foreach (wpc_identity_markers($dir) as $file => $hex) {
                if ((int) @filesize($file) > 0) {
                    wpc_fs_put($file, '');
                }
            }
            return;
        }
        if ((string) $identity === '') {
            return;
        }
        $address = wpc_identity_clean_address($address);
        $own = wpc_identity_file($dir, $identity);
        if (is_file($own)) {
            if ($address !== '' && (string) @file_get_contents($own) !== $address) {
                wpc_identity_rewrite($own, $address);
            }
            return;
        }
        $others = array_keys(wpc_identity_markers($dir));
        $owned = $others !== [] || is_file(wpc_identity_file($dir));
        wpc_fs_put(wpc_identity_file($dir), '');
        if ($owned) {
            foreach ($others as $file) {
                @unlink($file);
            }
            foreach (wpc_identity_copy_files($dir) as $file) {
                @unlink($file);
            }
        }
        wpc_fs_put($own, $address);
    }

    function wpc_identity_address($key)
    {
        $key = ltrim((string) $key, '/');
        if (!wpc_identity_on()) {
            return '';
        }
        $markers = wpc_identity_markers(rtrim(WPS_IC_CACHE, '/') . '/' . $key);
        if (count($markers) !== 1 || (int) @filesize(key($markers)) > 2048) {
            return '';
        }
        $address = trim((string) @file_get_contents(key($markers)));
        if ($address === '' || wpc_identity_clean_address($address) !== $address || ltrim((string) (new wps_ic_url_key())->keyFor($address), '/') !== $key
            || wps_ic_url_key::pageIdentity($address, []) !== current($markers)) {
            return '';
        }
        return $address;
    }
}

if (!function_exists('wpc_off_flag')) {

    function wpc_off_flag_names()
    {
        return ['off_wire_gzip', 'off_gone_drop', 'off_warm_sig', 'off_doc_tail', 'off_loopback_honest', 'off_cache_identity'];
    }

    function wpc_off_flag_file($name)
    {
        $root = defined('WPS_IC_CACHE') ? WPS_IC_CACHE : (defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/cache/wp-cio/' : '');
        return $root === '' ? '' : rtrim($root, '/') . '/wpc-' . str_replace('_', '-', (string) $name) . '.txt';
    }

    function wpc_off_flag_sync($name, $on)
    {
        return wpc_flag_sync('wpc-' . str_replace('_', '-', (string) $name) . '.txt', $on);
    }

    function wpc_off_flag($name)
    {
        if (function_exists('wpc_policy_cohort')) {
            $on = (int) wpc_policy_cohort((string) $name) === 1;
            wpc_off_flag_sync($name, $on);
            return $on;
        }
        $file = wpc_off_flag_file($name);
        return $file !== '' && wpc_flag_fresh($file);
    }
}

if (!function_exists('wpc_purge_scope_old')) {

    function wpc_purge_scope_old()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_scope_narrow') === 1;
    }

    function wpc_purge_scope_all($scope)
    {
        return wpc_purge_scope_old() ? $scope == 'all' : $scope === 'all';
    }
}

if (!function_exists('wpc_wire_gzip_ok')) {

    function wpc_wire_gzip_ok()
    {
        if (defined('WPC_WIRE_GZIP') && !WPC_WIRE_GZIP) {
            return false;
        }
        if (wpc_off_flag('off_wire_gzip')) {
            return false;
        }
        $accept = strtolower((string) (isset($_SERVER['HTTP_ACCEPT_ENCODING']) ? $_SERVER['HTTP_ACCEPT_ENCODING'] : ''));
        $accepted = false;
        foreach (explode(',', $accept) as $coding) {
            $parts = explode(';', $coding);
            $name = trim($parts[0]);
            if ($name !== 'gzip' && $name !== 'x-gzip') {
                continue;
            }
            $quality = 1.0;
            foreach (array_slice($parts, 1) as $parameter) {
                if (preg_match('/^\s*q\s*=\s*([0-9.]+)\s*$/', $parameter, $found)) {
                    $quality = (float) $found[1];
                }
            }
            $accepted = $quality > 0;
        }
        if (!$accepted || isset($_SERVER['HTTP_CF_RAY']) || headers_sent()) {
            return false;
        }
        if (!function_exists('ini_get') || !function_exists('ob_list_handlers')) {
            return false;
        }
        $zlib = strtolower(trim((string) ini_get('zlib.output_compression')));
        if ($zlib !== '' && $zlib !== '0' && $zlib !== 'off') {
            return false;
        }
        foreach ((array) ob_list_handlers() as $handler) {
            if ($handler === 'ob_gzhandler' || $handler === 'zlib output compression') {
                return false;
            }
        }
        return true;
    }

    function wpc_send_gzip_copy($stream)
    {
        if (!wpc_wire_gzip_ok()) {
            return false;
        }
        $lowest = null;
        foreach (array_values((array) ob_list_handlers()) as $level => $handler) {
            if ($handler !== 'default output handler') {
                $lowest = $level;
                break;
            }
        }
        if ($lowest !== null && !wpc_close_output_buffers(false, $lowest)) {
            return false;
        }
        wpc_send_header('Content-Encoding: gzip');
        wpc_send_stream($stream);
        return true;
    }
}

if (!function_exists('wpc_doc_tail_serve')) {

    function wpc_doc_tail_ms()
    {
        return defined('WPC_DOC_TAIL_MS') ? max(0, (int) WPC_DOC_TAIL_MS) : 500;
    }

    function wpc_doc_tail_cap()
    {
        return defined('WPC_DOC_TAIL_CAP') ? max(0, (int) WPC_DOC_TAIL_CAP) : 8;
    }

    function wpc_doc_tail_acquire()
    {
        if (!defined('WPS_IC_CACHE')) {
            return '';
        }
        $dir = rtrim(WPS_IC_CACHE, '/') . '/wpc-flags/doc-tail-hold';
        $cap = wpc_doc_tail_cap();
        if ($cap < 1 || (!@is_dir($dir) && !@mkdir($dir, 0777, true) && !@is_dir($dir))) {
            return '';
        }
        for ($slot = 0; $slot < $cap; $slot++) {
            $file = $dir . '/' . $slot;
            $handle = @fopen($file, 'x');
            if ($handle === false) {
                clearstatcache(true, $file);
                $made = @filemtime($file);
                if ($made !== false && (time() - (int) $made) > 3) {
                    @unlink($file);
                    $handle = @fopen($file, 'x');
                }
            }
            if ($handle !== false) {
                fclose($handle);
                return $file;
            }
        }
        return '';
    }

    function wpc_doc_tail_split($html)
    {
        if (!is_string($html) || stripos(substr($html, 0, 2048), '<html') === false) {
            return null;
        }
        $end = substr($html, -2048);
        $at = strripos($end, '</body>');
        if ($at === false || !preg_match('~^</body>\s*</html>\s*$~i', substr($end, $at))) {
            return null;
        }
        $cut = strlen($html) - (strlen($end) - $at);
        return $cut > 0 ? [substr($html, 0, $cut), substr($html, $cut)] : null;
    }

    function wpc_br_tail_path($brPath)
    {
        return (string) $brPath . 'tail';
    }

    function wpc_br_incremental_ok()
    {
        return function_exists('brotli_compress_init') && function_exists('brotli_compress_add')
            && (defined('BROTLI_FLUSH') || defined('BROTLI_OPERATION_FLUSH')) && (defined('BROTLI_FINISH') || defined('BROTLI_OPERATION_FINISH'));
    }

    function wpc_br_compress_split($html, $quality = 11)
    {
        if (!wpc_br_incremental_ok() || !wpc_doc_tail_on()) {
            return null;
        }
        $split = wpc_doc_tail_split($html);
        if ($split === null) {
            return null;
        }
        $flush = defined('BROTLI_FLUSH') ? BROTLI_FLUSH : BROTLI_OPERATION_FLUSH;
        $finish = defined('BROTLI_FINISH') ? BROTLI_FINISH : BROTLI_OPERATION_FINISH;
        $context = @brotli_compress_init((int) $quality);
        if ($context === false) {
            return null;
        }
        $head = @brotli_compress_add($context, $split[0], $flush);
        $tail = @brotli_compress_add($context, $split[1], $finish);
        if (!is_string($head) || !is_string($tail) || $head === '' || $tail === '' || strlen($tail) > 4096) {
            return null;
        }
        return [$head . $tail, $tail];
    }

    function wpc_doc_tail_br_parts(array $copy, &$reason)
    {
        $tail = @file_get_contents(wpc_br_tail_path($copy['path']), false, null, 0, 4097);
        $size = (int) ($copy['size'] ?? 0);
        $stream = $copy['stream'] ?? null;
        if (is_string($tail) && $tail !== '' && strlen($tail) <= 4096 && strlen($tail) < $size && is_resource($stream)) {
            $cut = $size - strlen($tail);
            $head = stream_get_contents($stream, $cut, 0);
            $end = stream_get_contents($stream, strlen($tail), $cut);
            if (is_string($head) && strlen($head) === $cut && $end === $tail) {
                $parts = [$head, $tail];
            }
        }
        if (is_resource($stream)) {
            @fseek($stream, (int) ($copy['offset'] ?? 0));
        }
        if (isset($parts)) {
            return $parts;
        }
        $reason = wpc_br_incremental_ok() ? 'encoding-br-legacy' : 'encoding-br-noincr';
        return null;
    }

    function wpc_doc_tail_plan(array $copy, &$reason = '')
    {
        if (headers_sent()) {
            $reason = 'headers-sent';
            return null;
        }
        $reason = wpc_doc_tail_off_reason();
        if ($reason !== '') {
            return null;
        }
        if (!function_exists('flush') || !function_exists('usleep') || !function_exists('connection_aborted')) {
            $reason = 'functions';
            return null;
        }
        if ((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET') !== 'GET') {
            $reason = 'method';
        } elseif (($copy['until'] ?? 1) !== 0) {
            $reason = 'dated';
        } elseif (!empty($copy['stale'])) {
            $reason = 'stale';
        } elseif ((string) ($copy['family'] ?? '') !== '') {
            $reason = 'family';
        } elseif (empty($copy['public'])) {
            $reason = 'not-public';
        }
        $brotli = ($copy['type'] ?? '') === 'br';
        $parts = null;
        if ($reason === '' && $brotli) {
            $parts = wpc_doc_tail_br_parts($copy, $reason);
        }
        if ($reason !== '') {
            return null;
        }
        $zlib = function_exists('ini_get') ? strtolower(trim((string) ini_get('zlib.output_compression'))) : 'on';
        if ($zlib !== '' && $zlib !== '0' && $zlib !== 'off') {
            $reason = 'encoding';
            return null;
        }
        foreach ((array) ob_get_status(true) as $level) {
            if ((isset($level['name']) ? $level['name'] : '') !== 'default output handler' || !empty($level['buffer_used'])) {
                $reason = 'buffered';
                return null;
            }
        }
        $wire = !$brotli && ($copy['type'] ?? '') === 'gzip' && wpc_wire_gzip_ok();
        if ($wire && !function_exists('deflate_init')) {
            $reason = 'encoding';
            return null;
        }
        $begun = isset($_SERVER['REQUEST_TIME_FLOAT']) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime(true);
        if (wpc_stale_rewarm_pressure()) {
            $reason = 'pressure';
            return null;
        }
        if (function_exists('wpc_is_constrained_host') ? wpc_is_constrained_host()
            : wpc_fs_constrained_host()) {
            $reason = 'constrained';
            return null;
        }
        if ($brotli) {
            $split = $parts;
        } else {
            $html = isset($copy['html']) ? $copy['html'] : wpc_cache_copy_html($copy);
            $split = wpc_doc_tail_split($html);
        }
        if ($split === null) {
            $reason = 'not-full-document';
            return null;
        }
        if ($wire) {
            $context = deflate_init(ZLIB_ENCODING_GZIP);
            $split = [deflate_add($context, $split[0], ZLIB_SYNC_FLUSH), deflate_add($context, $split[1], ZLIB_FINISH)];
        }
        $spent = (microtime(true) - $begun) * 1000;
        if ($spent >= wpc_doc_tail_ttfb_ms()) {
            $reason = 'slow-first-byte ' . (int) round($spent);
            return null;
        }
        if ($spent >= wpc_doc_tail_ms()) {
            $reason = 'slow-generation';
            return null;
        }
        if (($slot = wpc_doc_tail_acquire()) === '') {
            $reason = 'cap';
            return null;
        }
        return [$split[0], $split[1], $brotli ? 'br' : ($wire ? 'gzip' : ''), $slot];
    }

    function wpc_doc_tail_serve(array $copy)
    {
        $plan = wpc_doc_tail_plan($copy, $reason);
        if ($plan === null) {
            if (!headers_sent() && $reason !== 'lever-off' && $reason !== 'kill') {
                wpc_send_header('X-WPC-Doc-Tail: skipped; ' . $reason);
            }
            return false;
        }
        try {
            wpc_close_output_buffers(false);
            wpc_send_header('X-WPC-Doc-Tail: applied');
            wpc_send_header('X-Accel-Buffering: no');
            if ($plan[2] !== '') {
                wpc_send_header('Content-Encoding: ' . $plan[2]);
            }
            $first = microtime(true);
            $GLOBALS['wpc_serve_began'] = true;
            echo $plan[0];
            flush();
            $left = $first + wpc_doc_tail_ms() / 1000 - microtime(true);
            if ($left > 0 && !connection_aborted()) {
                usleep((int) ceil($left * 1000000));
            }
            echo $plan[1];
        } finally {
            @unlink($plan[3]);
        }
        return true;
    }
}

if (!function_exists('wpc_serve_stale_copy')) {
    function wpc_stale_serve_log($dir, $prefix, $key, $reason, $unsent = false)
    {
        if ($dir === '' || $key === '') {
            return;
        }
        $base = rtrim($dir, '/') . '/' . $prefix;
        $file = $base . 'wpc-stale-log-' . ($unsent ? 'unsent' : $reason) . '.txt';
        $episode = 0;
        foreach (['stale.html', 'stale.html_gzip', 'stale.html_br'] as $copy) {
            $episode = max($episode, (int) @filemtime($base . $copy));
        }
        $episode = (string) $episode;
        if ((string) @file_get_contents($file) === $episode) {
            return;
        }
        [$ok, $claimed] = wpc_fs_update($file, function ($previous) use ($episode) {
            return (string) $previous === $episode ? [null, false] : [$episode, true];
        }, true);
        if ($ok && $claimed) {
            wpc_fs_log('stale-serve-' . $reason, $key, $unsent ? ['variant' => $prefix, 'unsent' => 1] : ['variant' => $prefix]);
        }
    }

    function wpc_serve_stale_copy($dir, $prefix = '', $private = false, $key = '')
    {
        $path = rtrim((string) $dir, '/') . '/' . $prefix . 'stale.html_gzip';
        if (!wpc_forced_dncp_copy_ok($path)) { return false; }
        $private = $private || wpc_copy_reason_label($path) === 'forced-dncp';
        try {
            if (!wpc_loopback_request_is_get()) {
                wpc_loopback_nonget_receipt('rewarm', '');
                return false;
            }
            if (function_exists('wpc_lever_test_active') && wpc_lever_test_active()) {
                return false;
            }
            $shed = ($GLOBALS['wpc_shed_seen'] ?? '') === rtrim((string) $dir, '/') . '/' . $prefix;
            wpc_send_header('Cache-Control: ' . ($private || $shed ? 'private, ' : '') . 'no-cache, max-age=0, must-revalidate');
            wpc_send_header('Expires: ' . gmdate('D, d M Y H:i:s', time() - 60) . ' GMT');
            if ($shed) {
                return false;
            }
            $dir = rtrim((string) $dir, '/') . '/';
            $reason = 'wait';
            $unsent = false;
            $target = [];
            if (wpc_stale_rewarm_due($dir, $prefix, $reason)) {
                $target = wpc_loopback_target(wpc_loopback_page_url());
                $counted = !wpc_rewarm_single_flight();
                if ($target === []) {
                    $unsent = true;
                    $reason = 'wait';
                } elseif (wpc_stale_rewarm_pressure(false)) {
                    $reason = 'pressure';
                } elseif ($counted && !wpc_stale_rewarm_claim($dir, $prefix)) {
                    $reason = wpc_stale_rewarm_due($dir, $prefix, $reason) ? 'wait' : $reason;
                } elseif (!$counted && defined('WPS_IC_CACHE')
                    && (int) @file_get_contents(rtrim(WPS_IC_CACHE, '/') . '/wpc-stale-rewarm.claim') > time()) {
                    $reason = 'wait';
                } else {
                    $userAgent = substr((string) preg_replace('/[\r\n]+/', ' ', isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : 'Mozilla/5.0'), 0, 300);
                    $accept = substr((string) preg_replace('/[\r\n]+/', ' ', isset($_SERVER['HTTP_ACCEPT']) ? (string) $_SERVER['HTTP_ACCEPT'] : 'text/html'), 0, 200);
                    register_shutdown_function('wpc_fire_stale_rewarm', $target, $userAgent, $accept, $dir, (string) $prefix, $counted, (string) $key);
                    wpc_cache_reason_set('hit', 'stale-rewarm');
                    return true;
                }
            }
            wpc_cache_reason_set('hit', 'stale-' . $reason);
            wpc_stale_serve_log($dir, $prefix, $key, $reason, $unsent);
            return false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    function wpc_fire_stale_rewarm(array $target, $userAgent, $accept, $dir = '', $prefix = '', $counted = false, $key = '')
    {
        try {
            $token = '';
            try {
                if (!$counted && wpc_stale_rewarm_pressure()) {
                    wpc_stale_serve_log($dir, $prefix, $key, 'pressure');
                    return false;
                }
                if (!$counted && wpc_rewarm_single_flight() && defined('WPS_IC_CACHE')) {
                    $token = bin2hex(random_bytes(16));
                    $claim = wpc_fs_update(rtrim(WPS_IC_CACHE, '/') . '/wpc-stale-rewarm.claim', function ($current) use ($token) {
                        $now = time();
                        return (int) $current > $now ? [null, false] : [($now + 60) . ' ' . $token, true];
                    }, true, $wouldBlock, true);
                    if (!$claim[0] || $claim[1] !== true) {
                        wpc_stale_serve_log($dir, $prefix, $key, 'wait');
                        return false;
                    }
                }
            } catch (\Throwable $e) {
                return false;
            }
            if ($dir !== '' && !$counted) {
                if (!wpc_stale_rewarm_claim($dir, $prefix)) {
                    if ($token !== '') { wpc_stale_rewarm_release($token); }
                    wpc_stale_rewarm_due($dir, $prefix, $reason);
                    wpc_stale_serve_log($dir, $prefix, $key, $reason === 'cap' ? 'cap' : 'wait');
                    return false;
                }
            }
            if ($key !== '') {
                wpc_fs_log('stale-serve-rewarm', $key, ['variant' => $prefix]);
            }
            $warm = wpc_warm_header_for_target($target);
            $headers = ['User-Agent' => $userAgent, 'Accept' => $accept, 'X-WPC-Cache-Warm' => $warm];
            if ($token !== '') {
                $headers['X-WPC-Stale-Rewarm'] = $token . '.' . wpc_stale_rewarm_mac($token, $warm);
            }
            $sent = wpc_loopback_send($target, $headers);
            if ($sent['rung'] === '' && $token !== '') { wpc_stale_rewarm_release($token); }
            wpc_fs_log('stale-fire', substr((string) $target['path'], 0, 120), $sent + ['variant' => $prefix, 'page' => $key]);
            if ($dir !== '' && $sent['rung'] === '' && !wpc_off_flag('off_loopback_honest') && wpc_stale_rewarm_exhaust($dir, (string) $prefix)) {
                wpc_fs_log('stale-unsent', substr((string) $target['path'], 0, 120), ['tries' => (string) $sent['tries'], 'dropped' => 1]);
            }
            if ($dir !== '' && $sent['rung'] !== '' && preg_match('#^HTTP/\S+\s+(404|410)\b#', (string) $sent['status'], $gone) === 1 && function_exists('wpc_stale_unlink_copies') && !wpc_off_flag('off_gone_drop')) {
                if (wpc_page_address_differs($dir, (!empty($target['https']) ? 'https' : 'http') . '://' . (string) $target['host'] . (string) $target['path'])) {
                    wpc_fs_log('stale-alias-kept', substr((string) $target['path'], 0, 120), ['status' => (int) $gone[1]]);
                } else {
                    wpc_stale_unlink_copies($dir, (string) $prefix);
                    wpc_fs_log('stale-dropped', substr((string) $target['path'], 0, 120), ['status' => (int) $gone[1]]);
                }
            }
            return $sent['rung'] !== '';
        } catch (\Throwable $e) {
        }
        return false;
    }
}

if (!function_exists('wpc_newest_post_file')) {
    function wpc_newest_post_file()
    {
        return defined('WPS_IC_CACHE') ? dirname(rtrim((string) WPS_IC_CACHE, '/')) . '/wpc-newest-post.txt' : '';
    }

    function wpc_newest_post_home_key()
    {
        if (!class_exists('wps_ic_url_key') || !function_exists('home_url')) {
            return '';
        }
        $key = new wps_ic_url_key();
        return (string) $key->keyFor(home_url('/'));
    }

    function wpc_stale_skip_newer_post_on()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('stale_skip_newer_post') === 1
            && apply_filters('wpc_stale_skip_newer_post', true) !== false;
    }

    function wpc_newest_post_write($homeKey, $time)
    {
        $file = wpc_newest_post_file();
        if ($file === '' || $homeKey === '' || !@is_dir(dirname($file))) {
            return false;
        }
        $done = wpc_fs_update($file, function ($current) use ($homeKey, $time) {
            $lines = [];
            foreach (explode("\n", (string) $current) as $line) {
                $part = explode("\t", $line);
                if (count($part) === 2 && $part[0] !== $homeKey) {
                    $lines[] = $line;
                }
            }
            if ($time > 0) {
                $lines[] = $homeKey . "\t" . (int) $time;
            }
            return [$lines === [] ? '' : implode("\n", $lines) . "\n", true];
        }, false, $wouldBlock, true);
        return $done[0];
    }

    function wpc_newest_post_note($time = 0)
    {
        if (!wpc_stale_skip_newer_post_on()) {
            return false;
        }
        return wpc_newest_post_write(wpc_newest_post_home_key(), (int) $time > 0 ? (int) $time : time());
    }

    function wpc_newest_post_sync($on)
    {
        if ($on) {
            return true;
        }
        $file = wpc_newest_post_file();
        if ($file === '' || !@is_file($file)) {
            return true;
        }
        $done = wpc_newest_post_write(wpc_newest_post_home_key(), 0);
        if ($done && (string) @file_get_contents($file) === '') {
            @unlink($file);
        }
        return $done;
    }

    function wpc_stale_skip_newer_post($dir, $prefix, $urlKey)
    {
        try {
            $file = wpc_newest_post_file();
            if ($file === '' || (string) $urlKey === '' || !@is_file($file)) {
                return false;
            }
            if (function_exists('wpc_policy_cohort') && !wpc_stale_skip_newer_post_on()) {
                return false;
            }
            $newest = 0;
            foreach (explode("\n", (string) @file_get_contents($file)) as $line) {
                $part = explode("\t", $line);
                if (count($part) === 2 && $part[0] === (string) $urlKey) {
                    $newest = (int) $part[1];
                    break;
                }
            }
            if ($newest <= 0) {
                return false;
            }
            $dir = rtrim((string) $dir, '/') . '/';
            $written = 0;
            $rendered = (int) @file_get_contents($dir . $prefix . 'stale-rendered.txt');
            foreach (['stale.html_br', 'stale.html_gzip', 'stale.html', 'index.html_gzip', 'index.html'] as $copy) {
                $mtime = (int) @filemtime($dir . $prefix . $copy);
                $written = max($written, ($rendered > 0 && $mtime > 0 && strpos($copy, 'stale') === 0) ? min($mtime, $rendered) : $mtime);
            }
            return $written > 0 && $written < $newest;
        } catch (\Throwable $e) {
            return false;
        }
    }

    function wpc_last_rewarm()
    {
        try {
            $fire = null;
            $entries = wpc_cflog_entries(1048576);
            foreach ($entries as $entry) {
                if (($entry['event'] ?? '') === 'stale-fire') {
                    $fire = $entry;
                }
            }
            if ($fire === null) {
                return null;
            }
            $at = (int) ($fire['t'] ?? 0);
            $layers = is_array($fire['layers'] ?? null) ? $fire['layers'] : [];
            $serves = 0;
            foreach ($entries as $entry) {
                if (($entry['event'] ?? '') === 'stale-serve-rewarm' && (int) ($entry['t'] ?? 0) >= $at) {
                    $serves++;
                }
            }
            return ['at' => $at, 'result' => ((string) ($layers['rung'] ?? '') === '' ? 'unsent' : (string) ($layers['status'] ?? '')), 'serves_since' => $serves];
        } catch (\Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('wpc_hit_kick_reason')) {

    function wpc_hit_kick($urlKey)
    {
        try {
            $urlKey = (string) $urlKey;

            if (!wpc_loopback_request_is_get()) {
                if (wpc_hit_kick_reason($urlKey) !== '') {
                    wpc_loopback_nonget_receipt('hit-kick', $urlKey);
                }
                return;
            }
            if (function_exists('wpc_lever_test_active') && wpc_lever_test_active()) {
                return;
            }
            $inWordPress = function_exists('wpc_repull_kick_now');
            if (!$inWordPress && wpc_views_on_cache_hit_flag() && wpc_request_is_human()) {
                wpc_hit_view_count($urlKey, true);
            }
            $reason = wpc_hit_kick_reason($urlKey);
            if ($reason === '') {
                return;
            }
            if (!wpc_hit_kick_claim($urlKey, $reason, $inWordPress ? 'reader' : 'dropin', $ticket)) {
                return;
            }
            if ($inWordPress) {
                wpc_repull_kick_now($urlKey, false, $reason === 'pointer' ? 'pointer' : 'hit');
            } else {
                wpc_hit_kick_after_response($urlKey, $reason === 'pointer' ? 'pointer' : 'hit', $ticket);
            }
        } catch (\Throwable $e) {
        }
    }

    function wpc_serve_hit_kick($urlKey, array $copy)
    {
        if (empty($copy['shed'])) {
            wpc_hit_kick($urlKey);
        }
    }

    function wpc_hit_kick_crit_dir($urlKey)
    {
        $urlKey = (string) $urlKey;
        if ($urlKey === '' || $urlKey !== basename($urlKey) || $urlKey === '.' || $urlKey === '..') {
            return '';
        }
        $root = defined('WPS_IC_CRITICAL') ? WPS_IC_CRITICAL : (defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/cache/critical/' : '');
        return $root === '' ? '' : rtrim($root, '/') . '/' . $urlKey . '/';
    }

    function wpc_hit_kick_reason($urlKey)
    {
        $critDir = wpc_hit_kick_crit_dir($urlKey);
        if ($critDir === '') {
            return '';
        }
        if (@is_file($critDir . 'stale.txt')) {
            return 'stale';
        }
        if (@is_file($critDir . 'land_uuid.txt')) {
            if (wpc_pointer_fast_window_open($critDir)) {
                return wpc_pointer_fast_due($critDir) ? 'pointer' : '';
            }
            $age = time() - (int) @filemtime($critDir . 'pointer_checked.txt');
            return $age >= 3600 || ($age >= 60 && $age >= wpc_pointer_period_s()) ? 'pointer' : '';
        }
        return @filesize($critDir . 'critical_desktop.css') <= 5 && wpc_views_on_cache_hit_flag() && wpc_hit_view_count($urlKey) >= 2 ? 'views' : '';
    }

    function wpc_pointer_fast_window_open($critDir)
    {
        $dispatch = (int) @file_get_contents($critDir . 'dispatch_ts.txt');
        $age = time() - $dispatch;
        $window = function_exists('apply_filters') ? (int) apply_filters('wpc_pointer_fast_window_s', 600) : 600;
        if ($dispatch <= 0 || $age < 0 || $age >= $window) {
            return false;
        }
        $land = (int) @file_get_contents($critDir . 'land_ts.txt') ?: (int) @filemtime($critDir . 'land_uuid.txt');
        return $land > 0 && $land < $dispatch;
    }

    function wpc_pointer_fast_due($critDir)
    {
        $stamp = $critDir . 'pointer_fast.txt';
        clearstatcache(true, $stamp);
        return time() - (int) @filemtime($stamp) >= 60;
    }

    function wpc_hit_kick_lockfile($urlKey, $critDir)
    {
        return dirname(rtrim($critDir, '/')) . '/.kicklocks/h_' . md5((string) $urlKey) . '.lock';
    }

    function wpc_hit_kick_lock_expire($urlKey, $critDir, $at, $minAge = 0)
    {
        $lock = wpc_hit_kick_lockfile($urlKey, $critDir);
        clearstatcache(true, $lock);
        $mtime = (int) @filemtime($lock);
        if ($mtime <= 0 || time() - $mtime < $minAge) {
            return;
        }
        $period = wpc_pointer_period_s();
        $expire = (int) $at - ($period < 3600 ? max(120, $period) : 120);
        if ($mtime > $expire) {
            @touch($lock, $expire);
            clearstatcache(true, $lock);
        }
    }

    function wpc_pointer_pull_poll_s()
    {
        if (function_exists('wpc_policy_pull_poll_s')) {
            return wpc_policy_pull_poll_s();
        }
        if (!defined('WPC_POLICY_OPTION') || !function_exists('get_option') || !apply_filters('wpc_pull_poll', true)) {
            return 0;
        }
        $policy = get_option(WPC_POLICY_OPTION, []);
        $s = is_array($policy) ? ($policy['pull_poll_s'] ?? null) : null;
        return is_numeric($s) && (int) $s > 0 ? min(3600, max(60, (int) $s)) : 0;
    }

    function wpc_pointer_period_s()
    {
        if (function_exists('wpc_policy_pull_poll_s') || (defined('WPC_POLICY_OPTION') && function_exists('get_option'))) {
            return wpc_pointer_pull_poll_s() ?: 3600;
        }
        if (!defined('WPS_IC_CACHE')) {
            return 3600;
        }
        $file = rtrim(WPS_IC_CACHE, '/') . '/wpc-pull-poll.txt';
        if (!wpc_flag_fresh($file)) {
            return 3600;
        }
        $s = (int) @file_get_contents($file);
        return $s >= 60 && $s <= 3600 ? $s : 3600;
    }

    function wpc_pull_poll_sync($s)
    {
        if (function_exists('wpc_policy_preview') && wpc_policy_preview() !== null) {
            return true;
        }
        if (!defined('WPS_IC_CACHE') || !@is_dir(rtrim(WPS_IC_CACHE, '/')) || (function_exists('is_multisite') && is_multisite())) {
            return false;
        }
        $file = rtrim(WPS_IC_CACHE, '/') . '/wpc-pull-poll.txt';
        $s = (int) $s;
        if ($s < 60) {
            return @is_file($file) ? @unlink($file) : true;
        }
        $written = @filemtime($file);
        if ($written !== false && (time() - (int) $written) <= 3600 && (string) @file_get_contents($file) === (string) $s) {
            return true;
        }
        return wpc_fs_put($file, (string) $s) !== false;
    }

    function wpc_hit_kick_claim($urlKey, $reason, $via, &$ticket = '')
    {
        $ticket = '';
        $critDir = wpc_hit_kick_crit_dir($urlKey);
        if ($critDir === '') {
            return false;
        }
        $lock = wpc_hit_kick_lockfile($urlKey, $critDir);
        $lockDir = dirname($lock);
        $hold = 120;
        $fast = false;
        if ($reason === 'pointer') {
            $fast = wpc_pointer_fast_window_open($critDir);
            $period = $fast ? 0 : wpc_pointer_period_s();
            $hold = $period === 0 ? 60 : ($period < 3600 ? max(120, $period) : 120);
        }
        $exists = @is_file($lock);
        if ($exists && (time() - (int) @filemtime($lock)) < $hold) {
            return false;
        }
        if ($via === 'dropin' && $reason === 'pointer') {
            $ticket = wpc_pointer_hit_claim($lock, $exists, $hold, $fast);
            if ($ticket === '') {
                return false;
            }
        } else {
            if (!is_dir($lockDir)) {
                @mkdir($lockDir, 0777, true);
            }
            if (!@touch($lock)) {
                return false;
            }
        }
        wpc_fs_log('hit-kick', $urlKey, ['why' => (string) $reason, 'via' => (string) $via]);
        return true;
    }

    function wpc_hit_kick_after_response($urlKey, $source = 'hit', $ticket = '')
    {
        $target = wpc_loopback_target(wpc_loopback_install_url('wp-admin/admin-ajax.php')
            . '?action=wpc_repull_kick&k=' . rawurlencode((string) $urlKey) . '&src=' . ($source === 'pointer' ? 'pointer' : 'hit'));
        if ($target === []) {
            return;
        }
        register_shutdown_function('wpc_hit_kick_send', $target, (string) $urlKey, $source, $ticket);
    }

    function wpc_pointer_hit_ticket_valid($urlKey, $critDir, $ticket)
    {
        if ($critDir === '' || !is_string($ticket) || preg_match('/^[a-f0-9]{32}$/D', $ticket) !== 1) {
            return false;
        }
        $record = (string) @file_get_contents(wpc_hit_kick_lockfile($urlKey, $critDir), false, null, 0, 96);
        $parts = explode('.', $record, 2);
        $age = time() - (int) $parts[0];
        return isset($parts[1]) && $age >= 0 && $age < 60 && hash_equals($parts[1], hash('sha256', $ticket));
    }

    function wpc_hit_kick_send(array $target, $urlKey, $source = 'hit', $ticket = '')
    {
        try {
            $headers = ['User-Agent' => 'WPCompress-HitKick', 'X-WPC-Cache-Warm' => wpc_warm_header_for_target($target)];
            if ($source === 'pointer') {
                if ($ticket === '') {
                    return;
                }
                $headers['X-WPC-Pointer-Kick'] = $ticket;
            }
            $sent = wpc_loopback_send($target, $headers);
            if ($sent['rung'] === '') {
                wpc_fs_log('hit-kick-unsent', $urlKey, $sent);
            }
        } catch (\Throwable $e) {
        }
    }
}

if (!function_exists('wpc_fs_constrained_host')) {
    function wpc_fs_constrained_host()
    {
        static $constrained = null;
        if ($constrained === null) {
            $constrained = @file_exists('/etc/cloudlinux-release') || @file_exists('/proc/lve/list') || @is_dir('/usr/local/cpanel');
        }
        return $constrained;
    }
}

if (!function_exists('wpc_constrained_host_flag')) {
    function wpc_constrained_host_flag($constrained = null)
    {
        if (!defined('WPS_IC_CACHE')) {
            return $constrained ?? wpc_fs_constrained_host();
        }
        $file = rtrim(WPS_IC_CACHE, '/') . '/wpc-constrained-host.txt';
        clearstatcache(true, $file);
        $fresh = wpc_flag_fresh($file);
        if ($constrained === null) {
            $stored = $fresh ? @file_get_contents($file, false, null, 0, 2) : false;
            return ($stored === '0' || $stored === '1') ? $stored === '1' : wpc_fs_constrained_host();
        }
        $value = $constrained ? '1' : '0';
        if (@file_get_contents($file, false, null, 0, 2) !== $value) {
            wpc_fs_put($file, $value);
        } elseif (!$fresh || time() - (int) @filemtime($file) > 86400) {
            @touch($file);
        }
        return $constrained;
    }
}

if (!function_exists('wpc_fs_admit_window')) {
    function wpc_fs_admit_window($stored)
    {
        $state = json_decode((string) $stored, true);
        $now = time();
        $times = (is_array($state) && isset($state['t']) && is_array($state['t'])) ? $state['t'] : [];
        $window = [];
        foreach ($times as $at) {
            $at = (int) $at;
            if ($now - $at < 60) {
                $window[] = $at;
            }
        }
        return $window;
    }

    function wpc_kick_admit_counter_take($file, $ceiling, &$unavailable = null)
    {
        list($written, $admitted) = wpc_fs_update($file, function ($current) use ($ceiling) {
            $times = wpc_fs_admit_window($current);
            if (count($times) >= $ceiling) {
                return [null, false];
            }
            $times[] = time();
            return [json_encode(['t' => $times]), true];
        }, true);
        $unavailable = !$written;
        return $written && $admitted === true;
    }

    function wpc_pointer_admit_ceiling($constrained)
    {
        $limit = defined('WPC_KICK_ADMIT_POINTER_PER_MINUTE') ? max(0, (int) WPC_KICK_ADMIT_POINTER_PER_MINUTE) : 6;
        return $constrained ? min(3, $limit) : $limit;
    }

    function wpc_pointer_admit_counter_path($lockDir)
    {
        return rtrim($lockDir, '/') . '/admit_pointer' . wpc_pointer_admit_site_suffix();
    }

    function wpc_pointer_admit_site_suffix()
    {
        if (!defined('SUBDOMAIN_INSTALL') || !SUBDOMAIN_INSTALL || !function_exists('wpc_cache_host_origin')) {
            return '';
        }
        $origin = wpc_cache_host_origin($_SERVER['HTTP_HOST'] ?? '', defined('WPC_CACHE_HOST_CONFIG') ? WPC_CACHE_HOST_CONFIG : null);
        $host = wpc_warm_host(parse_url($origin, PHP_URL_HOST));
        return $host === '' ? '' : '_' . md5(preg_replace('/^www\./', '', $host));
    }

    function wpc_pointer_hit_capped($why)
    {
        if (!defined('WPS_IC_CACHE')) {
            return;
        }
        $dir = rtrim(WPS_IC_CACHE, '/') . '/wpc-flags';
        $sample = $dir . '/hit-kick-capped' . wpc_pointer_admit_site_suffix();
        clearstatcache(true, $sample);
        if (time() - (int) @filemtime($sample) < 60) {
            return;
        }
        if (!@is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        list($written, $log) = wpc_fs_update($sample, function ($current) {
            return time() - (int) $current >= 60 ? [(string) time(), true] : [null, false];
        }, true);
        if ($written && $log) {
            wpc_fs_log('hit-kick-capped', '', ['why' => $why, 'via' => 'dropin']);
        }
    }

    function wpc_pointer_hit_claim($lock, $exists, $hold, $fast)
    {
        $constrained = wpc_constrained_host_flag();
        $ceiling = wpc_pointer_admit_ceiling($constrained);
        if ($ceiling === 0 || (defined('WPC_KICK_ADMIT_UNSIGNED_PER_MINUTE') && (int) WPC_KICK_ADMIT_UNSIGNED_PER_MINUTE <= 0)) {
            return '';
        }
        $dir = dirname($lock);
        $counter = wpc_pointer_admit_counter_path($dir);
        if ($fast && count(wpc_fs_admit_window(@file_get_contents($counter))) >= $ceiling) {
            $counter .= '_fast';
            $ceiling = $constrained ? 1 : 2;
        }
        if (count(wpc_fs_admit_window(@file_get_contents($counter))) >= $ceiling) {
            wpc_pointer_hit_capped('pointer');
            return '';
        }
        if (!@is_dir($dir) && !@mkdir($dir, 0777, true) && !@is_dir($dir)) {
            wpc_pointer_hit_capped('counter-unavailable');
            return '';
        }
        $page = @fopen($lock, $exists ? 'r+b' : 'x+b');
        if (!$page) {
            return '';
        }
        $stamped = false;
        $owned = false;
        $temp = '';
        try {
            if (!@flock($page, LOCK_EX | LOCK_NB)) {
                return '';
            }
            clearstatcache(true, $lock);
            $held = @fstat($page);
            $current = @stat($lock);
            if (!$held || !$current || $held['ino'] !== $current['ino'] || $held['dev'] !== $current['dev']
                || ($exists && time() - $held['mtime'] < $hold)) {
                return '';
            }
            $owned = true;
            $ticket = bin2hex(random_bytes(16));
            $hash = hash('sha256', $ticket);
            $temp = $lock . '.tmp.' . $hash;
            if (wpc_fs_put($temp, time() . '.' . $hash) === false) {
                return '';
            }
            if (!wpc_kick_admit_counter_take($counter, $ceiling, $unavailable)) {
                wpc_pointer_hit_capped($unavailable ? 'counter-unavailable' : 'pointer');
                return '';
            }
            $stamped = @rename($temp, $lock);
            return $stamped ? $ticket : '';
        } finally {
            if (!$stamped) {
                if ($temp !== '') {
                    @unlink($temp);
                }
                if (!$exists && $owned) {
                    @unlink($lock);
                }
            }
            @fclose($page);
        }
    }
}

if (!function_exists('wpc_wp_config_path')) {

    function wpc_wp_config_path()
    {
        if (!defined('ABSPATH')) {
            return '';
        }
        $inWordPressRoot = ABSPATH . 'wp-config.php';
        if (@file_exists($inWordPressRoot)) {
            return $inWordPressRoot;
        }
        $parentDirectory = dirname(ABSPATH);
        if (@file_exists($parentDirectory . '/wp-config.php') && !@file_exists($parentDirectory . '/wp-settings.php')) {
            return $parentDirectory . '/wp-config.php';
        }
        return '';
    }
}

if (!function_exists('wpc_request_body_head')) {

    function wpc_request_body_head($max)
    {
        return (string) @file_get_contents('php://input', false, null, 0, max(0, (int) $max));
    }
}

if (!function_exists('wpc_cpu_sysfs_readable_path')) {
    function wpc_cpu_sysfs_readable_path($path)
    {
        if (defined('WPC_CPU_SYSFS_ROOT')) {
            $path = rtrim((string) WPC_CPU_SYSFS_ROOT, '/') . $path;
        }
        set_error_handler(function () {
            return true;
        });
        try {
            $readable = is_readable($path);
        } finally {
            restore_error_handler();
        }
        return $readable ? $path : '';
    }
}

if (!function_exists('wpc_cpu_sysfs_read')) {
    function wpc_cpu_sysfs_read($path)
    {
        $path = wpc_cpu_sysfs_readable_path($path);
        return $path === '' ? '' : trim((string) @file_get_contents($path));
    }
}

if (!function_exists('wpc_cgroup_cores')) {
    function wpc_cgroup_cores()
    {
        $v2 = wpc_cpu_sysfs_read('/sys/fs/cgroup/cpu.max');
        if (preg_match('/^(max|[1-9]\d*)\s+([1-9]\d*)$/', $v2, $match)) {
            return $match[1] === 'max' ? 0 : (int) $match[1] / (int) $match[2];
        }
        $quota = wpc_cpu_sysfs_read('/sys/fs/cgroup/cpu/cpu.cfs_quota_us');
        if (!ctype_digit($quota) || (int) $quota === 0) {
            return 0;
        }
        $period = wpc_cpu_sysfs_read('/sys/fs/cgroup/cpu/cpu.cfs_period_us');
        return ctype_digit($period) && (int) $period > 0 ? (int) $quota / (int) $period : 0;
    }
}

if (!function_exists('wpc_stale_rewarm_release')) {
    function wpc_stale_rewarm_mac($token, $warm)
    {
        return substr(hash_hmac('sha256', 'stale-rewarm|' . $token . '|' . $warm, wpc_warm_secret()), 0, 20);
    }

    function wpc_stale_rewarm_release($token)
    {
        if (!defined('WPS_IC_CACHE') || !is_string($token) || $token === '') { return false; }
        $result = wpc_fs_update(rtrim(WPS_IC_CACHE, '/') . '/wpc-stale-rewarm.claim', function ($current) use ($token) {
            $parts = explode(' ', trim($current), 2);
            return isset($parts[1]) && hash_equals($parts[1], $token) ? ['', true] : [null, false];
        }, true, $wouldBlock, true);
        return $result[0] && $result[1] === true;
    }

    function wpc_stale_rewarm_receiver()
    {
        $header = $_SERVER['HTTP_X_WPC_STALE_REWARM'] ?? '';
        $warm = $_SERVER['HTTP_X_WPC_CACHE_WARM'] ?? '';
        if (is_string($header) && preg_match('/^([a-f0-9]{32})\.([a-f0-9]{20})$/', $header, $parts) === 1
            && wpc_warm_request() && hash_equals(wpc_stale_rewarm_mac($parts[1], $warm), $parts[2])) {
            $token = $parts[1];
            register_shutdown_function(function () use ($token) {
                register_shutdown_function('wpc_stale_rewarm_release', $token);
            });
        }
    }
}

if (!function_exists('wpc_cpu_capacity')) {
    function wpc_cpu_capacity()
    {
        static $capacity = null;
        if ($capacity === null) {
            $visible = 0;
            $online = wpc_cpu_sysfs_read('/sys/devices/sys' . 'tem/cpu/online');
            foreach ($online === '' ? [] : explode(',', $online) as $range) {
                if (preg_match('/^(\d+)(?:-(\d+))?$/', trim($range), $m)) {
                    $visible += isset($m[2]) ? max(0, (int) $m[2] - (int) $m[1]) + 1 : 1;
                }
            }
            $quota = wpc_cgroup_cores();
            $capacity = [
                'visible' => $visible > 0 ? $visible : 2,
                'effective' => $visible > 0 ? ($quota > 0 ? min($visible, $quota) : $visible) : ($quota > 0 ? $quota : 2),
                'known' => $visible > 0,
                'quota' => $quota > 0 ? (float) $quota : null,
            ];
        }
        return $capacity;
    }
}

if (!function_exists('wpc_box_cores')) {
    function wpc_box_cores()
    {
        return wpc_cpu_capacity()['effective'];
    }
}

if (!function_exists('wpc_load_average')) {
    function wpc_load_average()
    {
        return function_exists('sys_getloadavg') ? @sys_getloadavg() : false;
    }
}

if (!function_exists('wpc_cpu_throttle_ratio')) {
    function wpc_cpu_throttle_identity()
    {
        static $identity = false;
        if ($identity !== false) {
            return $identity;
        }
        $identity = null;
        $path = wpc_cpu_sysfs_readable_path('/sys/fs/cgroup/cpu.stat');
        if ($path === '') {
            $path = wpc_cpu_sysfs_readable_path('/sys/fs/cgroup/cpu/cpu.stat');
        }
        $hostname = function_exists('gethostname') ? (string) @gethostname() : '';
        if ($path !== '' && $hostname !== '') {
            $parts = ['path' => $path, 'hostname' => $hostname, 'boot_id' => wpc_cpu_sysfs_read('/proc/sys/kernel/random/boot_id')];
            $identity = ['parts' => $parts, 'transient' => 'wpc_cpu_ts_' . substr(hash('sha256', serialize($parts)), 0, 32)];
        }
        return $identity;
    }

    function wpc_cpu_throttle_sample_lane()
    {
        return (function_exists('wp_doing_cron') && wp_doing_cron()) || !empty($GLOBALS['wpc_response_released']);
    }

    function wpc_cpu_throttle_ratio(): ?float
    {
        static $sampled = false;
        static $ratio = null;
        if ($sampled || !function_exists('get_transient') || !function_exists('set_transient')) {
            return $ratio;
        }
        $identity = wpc_cpu_throttle_identity();
        if ($identity === null) {
            return null;
        }
        if (!wpc_cpu_throttle_sample_lane()) {
            $stored = get_transient($identity['transient']);
            $lastRatio = is_array($stored) ? ($stored['ratio'] ?? null) : null;
            return is_array($stored) && ($stored['identity'] ?? null) === $identity['parts'] && is_int($stored['at'] ?? null)
                && time() - $stored['at'] >= 0 && time() - $stored['at'] <= 300
                && is_numeric($lastRatio) && $lastRatio >= 0 && $lastRatio <= 1 ? (float) $lastRatio : null;
        }
        $sampled = true;
        $stat = (string) @file_get_contents($identity['parts']['path'], false, null, 0, 4096);
        if (!preg_match('/^nr_periods\h+(\d+)$/m', $stat, $periods)
            || !preg_match('/^nr_throttled\h+(\d+)$/m', $stat, $throttled)) {
            return null;
        }
        $sample = [
            'identity' => $identity['parts'],
            'at' => time(),
            'periods' => (int) $periods[1],
            'throttled' => (int) $throttled[1],
        ];
        $previous = get_transient($identity['transient']);
        $lastRatio = is_array($previous) ? ($previous['ratio'] ?? null) : null;
        if (is_array($previous) && ($previous['identity'] ?? null) === $identity['parts'] && is_int($previous['at'] ?? null)
            && is_int($previous['periods'] ?? null) && $previous['periods'] >= 0
            && is_int($previous['throttled'] ?? null) && $previous['throttled'] >= 0
            && ($lastRatio === null || (is_numeric($lastRatio) && $lastRatio >= 0 && $lastRatio <= 1))) {
            $age = $sample['at'] - $previous['at'];
            $periodDelta = $sample['periods'] - $previous['periods'];
            $throttledDelta = $sample['throttled'] - $previous['throttled'];
            if ($age >= 0 && $age < 10) {
                $ratio = $lastRatio === null || $periodDelta < 0 || $throttledDelta < 0 ? null : (float) $lastRatio;
                return $ratio;
            }
            if ($age >= 10 && $age <= 300 && $periodDelta > 0 && $throttledDelta >= 0 && $throttledDelta <= $periodDelta) {
                $ratio = (float) ($throttledDelta / $periodDelta);
            }
        }
        $sample['ratio'] = $ratio;
        set_transient($identity['transient'], $sample, 600);
        return $ratio;
    }
}

if (!function_exists('wpc_cpu_throttle_hot')) {
    function wpc_cpu_throttle_hot(?float $ratio): bool
    {
        return $ratio !== null && $ratio >= (function_exists('apply_filters') ? (float) apply_filters('wpc_pressure_throttle_ratio', 0.5) : 0.5);
    }
}

if (!function_exists('wpc_stale_rewarm_pressure')) {
    function wpc_stale_rewarm_pressure($receipt = true)
    {
        if (function_exists('wpc_under_pressure')) { return wpc_under_pressure($receipt); }
        $capacity = wpc_cpu_capacity();
        $load = wpc_load_average();
        return wpc_cpu_throttle_hot(wpc_cpu_throttle_ratio())
            || ($capacity['known'] && is_array($load) && isset($load[0]) && (float) $load[0] > $capacity['visible'] * 1.5);
    }
}

if (!function_exists('wpc_rewarm_single_flight')) {
    function wpc_rewarm_single_flight()
    {
        return (function_exists('wpc_is_constrained_host') ? wpc_is_constrained_host()
            : wpc_fs_constrained_host())
            || wpc_box_cores() <= 2;
    }
}

if (!function_exists('wpc_stale_rewarm_claim')) {
    function wpc_stale_rewarm_next($dir, $prefix, $counter, $current, &$reason = null)
    {
        clearstatcache();
        $since = defined('WPS_IC_CACHE') ? (int) @file_get_contents(rtrim(WPS_IC_CACHE, '/') . '/wpc-stale43.txt') : 0;
        foreach (['stale.html_gzip', 'stale.html'] as $copy) {
            $since = max($since, (int) @filemtime($dir . $prefix . $copy));
        }
        $maxAge = defined('WPC_STALE_SERVE_MAX') ? (int) WPC_STALE_SERVE_MAX : 86400;
        $mtime = (int) @filemtime($counter);
        $live = $current !== '' && $mtime >= $since;
        $reason = ($maxAge > 0 && $since > 0 && time() - $since > $maxAge) || ($live && (int) $current >= 4)
            ? 'cap' : ($live && time() - $mtime < 120 ? 'wait' : '');
        if ($reason !== '') {
            return null;
        }
        return ($live ? (int) $current : 0) + 1;
    }

    function wpc_stale_rewarm_due($dir, $prefix = '', &$reason = null)
    {
        $dir = rtrim((string) $dir, '/') . '/';
        $counter = $dir . $prefix . 'wpc-rewarm43.txt';
        $current = @is_file($counter) ? (string) @file_get_contents($counter) : '';
        return wpc_stale_rewarm_next($dir, $prefix, $counter, $current, $reason) !== null;
    }

    function wpc_stale_rewarm_exhaust($dir, $prefix = '')
    {
        $dir = rtrim((string) $dir, '/') . '/';
        $claim = wpc_fs_update($dir . $prefix . 'wpc-rewarm43.txt', function ($current) {
            return ['4', true];
        }, true, $wouldBlock, true);
        return $claim[0] && $claim[1] === true;
    }

    function wpc_stale_rewarm_claim($dir, $prefix = '')
    {
        $dir = rtrim((string) $dir, '/') . '/';
        $counter = $dir . $prefix . 'wpc-rewarm43.txt';
        $claim = wpc_fs_update($counter, function ($current) use ($dir, $prefix, $counter) {
            $next = wpc_stale_rewarm_next($dir, $prefix, $counter, $current);
            return $next === null ? [null, false] : [(string) $next, true];
        }, true, $wouldBlock, true);
        return $claim[0] && $claim[1] === true;
    }
}

if (!function_exists('wpc_cron_heartbeat_claim')) {
    function wpc_cron_heartbeat_claim($stamp)
    {
        if (wpc_upgrade_in_progress()) { return false; }
        $lock = null;
        try {
            $lock = @fopen($stamp . '.lock', 'c');
            if ($lock && !@flock($lock, LOCK_EX | LOCK_NB)) { return false; }
            clearstatcache(true, $stamp);
            if (@file_exists($stamp) && time() - (int) @filemtime($stamp) <= 60) { return false; }
            @touch($stamp);
            return true;
        } catch (\Throwable $e) {
            if (!@file_exists($stamp) || time() - (int) @filemtime($stamp) > 60) {
                @touch($stamp);
                return true;
            }
            return false;
        } finally {
            if (is_resource($lock)) { @fclose($lock); }
        }
    }
}

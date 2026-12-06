<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-service.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('wpc_v2_orchestrator_url')) {
    function wpc_v2_orchestrator_url()
    {

        if (defined('WPC_V2_ORCHESTRATOR_URL') && WPC_V2_ORCHESTRATOR_URL !== '') {
            return rtrim((string) WPC_V2_ORCHESTRATOR_URL, '/');
        }

        
        $override = function_exists('apply_filters') ? apply_filters('wpc_v2_orchestrator_url', '') : '';
        if ($override !== '') return rtrim((string) $override, '/');


        $valid_hosts = ['local-mc.zapwp.net'];
        if (function_exists('apply_filters')) {
            $valid_hosts = apply_filters('wpc_v2_orchestrator_valid_hosts', $valid_hosts);
        }
        $geo = function_exists('get_option') ? get_option('wps_ic_geo_locate_v2') : false;
        if (is_array($geo) && !empty($geo['server'])) {
            $server = trim((string) $geo['server'], '/');
            
            $host_only = preg_replace('#^https?://#i', '', $server);
            if (in_array($host_only, $valid_hosts, true)) {
                if (preg_match('#^https?://#i', $server)) return $server;
                return 'https://' . $server;
            }


        }


        return 'https://local-mc.zapwp.net';
    }
}

if (!function_exists('wpc_v2_service_sign')) {
    











    function wpc_v2_service_sign($apikey, $message, $ts = null)
    {
        $ts = (string) ($ts === null ? time() : (int) $ts);
        return [
            'X-WPC-Sig'       => hash_hmac('sha256', $ts . '.' . (string) $message, (string) $apikey),
            'X-WPC-Timestamp' => $ts,
        ];
    }
}

if (!function_exists('wpc_v2_service_image_id')) {
    




    function wpc_v2_service_image_id($id)
    {
        if (is_int($id)) {
            return $id;
        }
        if (is_numeric($id)) {
            return (int) $id;
        }
        return is_scalar($id) ? (string) $id : '';
    }
}

if (!function_exists('wpc_v2_failed_receipt_row')) {
    function wpc_v2_failed_receipt_row($imageID, $sizeLabel, $format, $reason, $sha256 = '', array $more = [])
    {
        $row = [
            'imageID'   => ($imageID === null || $imageID === '') ? '' : wpc_v2_service_image_id($imageID),
            'sizeLabel' => is_scalar($sizeLabel) ? (string) $sizeLabel : '',
            'format'    => is_scalar($format) ? (string) $format : '',
            'reason'    => is_scalar($reason) ? (string) $reason : '',
        ];
        $sha256 = is_scalar($sha256) ? (string) $sha256 : '';
        if (preg_match('/^[0-9a-fA-F]{64}$/', $sha256) === 1) {
            $row['sha256'] = $sha256;
        }
        return $row + $more;
    }
}

if (!function_exists('wpc_v2_journal_guard')) {
    



    function wpc_v2_journal_guard($dir)
    {
        $dir = rtrim((string) $dir, '/\\');
        if ($dir === '' || !is_dir($dir)) {
            return;
        }
        $put = function ($path, $body) {
            if (function_exists('wpc_fs_put')) {
                wpc_fs_put($path, $body);
            } else {
                @file_put_contents($path, $body);
            }
        };
        if (!is_file($dir . '/.htaccess')) {
            $put($dir . '/.htaccess', "Order Deny,Allow\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n");
        }
        if (!is_file($dir . '/index.html')) {
            $put($dir . '/index.html', '');
        }
    }
}

if (!function_exists('wpc_v2_journal_mkdir')) {
    




    function wpc_v2_journal_mkdir($dir)
    {
        if (function_exists('wp_mkdir_p') && wp_mkdir_p($dir)) {
            return true;
        }
        return is_dir($dir) || @mkdir($dir, 0755, true);
    }
}

if (!function_exists('wpc_v2_journal_fire_due')) {
    




    function wpc_v2_journal_fire_due()
    {
        $throttle_ms = defined('WPC_V2_JOURNAL_FIRE_THROTTLE_MS')
            ? max(50, (int) WPC_V2_JOURNAL_FIRE_THROTTLE_MS)
            : 250;
        $now_ms       = (int) (microtime(true) * 1000);
        $last_fire_ms = (int) get_option('wpc_v2_journal_fire_last_ms', 0);

        $since_ms     = $now_ms - $last_fire_ms;

        if (abs($since_ms) < $throttle_ms) {
            set_transient('wpc_v2_journal_pending_fire', $now_ms, 60);
            return false;
        }
        update_option('wpc_v2_journal_fire_last_ms', $now_ms, false);
        return true;
    }
}

if (!function_exists('wpc_v2_journal_max_files')) {
    function wpc_v2_journal_max_files()
    {
        $max = defined('WPC_V2_JOURNAL_MAX_FILES') ? (int) WPC_V2_JOURNAL_MAX_FILES : 5000;
        return max(100, (int) apply_filters('wpc_v2_journal_max_files', $max));
    }
}

if (!function_exists('wpc_v2_journal_count_files')) {
    function wpc_v2_journal_count_files($limit = 1000)
    {
        $dir = wpc_v2_journal_queue_dir(false);
        if ($dir === '') {
            return 0;
        }
        $n = 0;
        $dh = @opendir($dir);
        if (!$dh) {
            return 0;
        }
        while (($f = readdir($dh)) !== false) {
            if (substr($f, -6) === '.jsonl') {
                $n++;
            }
            if ($n > $limit) {
                break;
            }
        }
        closedir($dh);
        return $n;
    }
}

if (!function_exists('wpc_v2_journal_queue_dir')) {
    function wpc_v2_journal_queue_scan($root, $prefix)
    {
        $handle = @opendir($root);
        if (!$handle) {
            return false;
        }
        $dirs = [];
        $legacy = [];
        try {
            while (($name = readdir($handle)) !== false) {
                $path = $root . '/' . $name;
                if (is_link($path)) {
                    continue;
                }
                if (strpos($name, $prefix) === 0 && preg_match('/\A[0-9a-f]{32}\z/', substr($name, strlen($prefix)))) {
                    if (is_dir($path)) {
                        $dirs[] = $path;
                    }
                } elseif (substr($name, -6) === '.jsonl' && is_file($path)) {
                    $legacy[] = $path;
                }
            }
        } finally {
            closedir($handle);
        }
        sort($dirs, SORT_STRING);
        $dir = $dirs === [] ? '' : array_shift($dirs);
        return [$dir, $dirs, $legacy];
    }

    function wpc_v2_journal_queue_files($dir)
    {
        $files = [];
        $handle = @opendir($dir);
        if (!$handle) {
            return $files;
        }
        while (($name = readdir($handle)) !== false) {
            $path = $dir . '/' . $name;
            if (substr($name, -6) === '.jsonl' && !is_link($path) && is_file($path)) {
                $files[] = $path;
            }
        }
        closedir($handle);
        return $files;
    }

    function wpc_v2_journal_queue_move($file, $dir)
    {
        $name = basename($file);
        $target = $dir . '/' . $name;
        if (file_exists($target) || is_link($target)) {
            if (is_file($target) && !is_link($target) && @file_get_contents($target) === @file_get_contents($file)) {
                return @unlink($file);
            }
            $target = $dir . '/' . substr($name, 0, -6) . '-m' . bin2hex(random_bytes(4)) . '.jsonl';
        }
        if (!@rename($file, $target)) {
            error_log('[WPC Journal] FAIL reason=queue_move file=' . $name);
            return false;
        }
        @chmod($target, 0600);
        return true;
    }

    function wpc_v2_journal_queue_dir($create = true)
    {
        $root = wpc_v2_journal_root($create);
        if ($root === '') {
            return '';
        }
        $site = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 1;
        $prefix = 'queue-' . $site . '-';
        $state = wpc_v2_journal_queue_scan($root, $prefix);
        if ($state === false) {
            return '';
        }
        [$dir, $extra, $legacy] = $state;
        if ($legacy === [] && $extra === [] && ($dir !== '' || !$create)) {
            if ($create && $dir !== '') {
                wpc_v2_journal_guard($dir);
            }
            return $dir;
        }

        $lock = $root . '/.queue.lock';
        $handle = is_link($lock) || is_dir($lock) ? false : @fopen($lock, 'c');
        if (!$handle) {
            return $dir;
        }
        try {
            if (!@flock($handle, LOCK_EX)) {
                return $dir;
            }
            $state = wpc_v2_journal_queue_scan($root, $prefix);
            if ($state === false) {
                return $dir;
            }
            [$dir, $extra, $legacy] = $state;
            if ($dir === '') {
                if (!$create && $legacy === []) {
                    return '';
                }
                $dir = $root . '/' . $prefix . bin2hex(random_bytes(16));
                if (!@mkdir($dir, 0700)) {
                    return '';
                }
            }
            wpc_v2_journal_guard($dir);
            foreach ($extra as $other) {
                $legacy = array_merge($legacy, wpc_v2_journal_queue_files($other));
            }
            foreach ($legacy as $file) {
                wpc_v2_journal_queue_move($file, $dir);
            }
            foreach ($extra as $other) {
                $left = array_diff((array) @scandir($other), ['.', '..', '.htaccess', 'index.html']);
                if ($left === []) {
                    @unlink($other . '/.htaccess');
                    @unlink($other . '/index.html');
                    @rmdir($other);
                }
            }
            return $dir;
        } catch (\Throwable $e) {
            return is_dir($dir) ? $dir : '';
        } finally {
            fclose($handle);
        }
    }
}

if (!function_exists('wpc_v2_journal_has_room')) {
    function wpc_v2_journal_has_room()
    {
        $cap = wpc_v2_journal_max_files();
        return wpc_v2_journal_count_files($cap) < $cap;
    }
}

if (!function_exists('wpc_v2_journal_root')) {
    





    function wpc_v2_journal_root($create = true)
    {
        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        $base = isset($up['basedir']) ? rtrim((string) $up['basedir'], '/\\') : '';
        if ($base === '') {
            return '';
        }
        $dir = $base . '/wpci-journal';
        if (!is_dir($dir)) {
            if (!$create || (!wpc_v2_journal_mkdir($dir) && !is_dir($dir))) {
                return '';
            }
        }
        if ($create) {
            wpc_v2_journal_guard($dir);
        }
        return $dir;
    }
}


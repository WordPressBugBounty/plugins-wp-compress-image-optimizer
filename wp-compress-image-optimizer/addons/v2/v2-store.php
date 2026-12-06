<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-store.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


































if (!defined('ABSPATH')) {
    exit;
}

include_once __DIR__ . '/../cache/wpc-fs.php';

if (@is_file(__DIR__ . '/v2-variant-identity.php') && @is_readable(__DIR__ . '/v2-variant-identity.php')) {
    require_once __DIR__ . '/v2-variant-identity.php';
}
if (@is_file(__DIR__ . '/v2-landed.php') && @is_readable(__DIR__ . '/v2-landed.php')) {
    require_once __DIR__ . '/v2-landed.php';
}

if (!function_exists('wpc_v2_landing_refused')) {

    
    function wpc_v2_landing_meta($id, $key)
    {
        $id = (int) $id;
        if (function_exists('get_post_meta')) {
            if (function_exists('wp_cache_delete')) {
                wp_cache_delete($id, 'post_meta');
            }
            return get_post_meta($id, (string) $key, true);
        }
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_var') || !method_exists($wpdb, 'prepare')) {
            return '';
        }
        $value = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
            $id,
            (string) $key
        ));
        return $value === null ? '' : (string) $value;
    }

    
    function wpc_v2_restore_cooloff()
    {
        return 300;
    }

    
    function wpc_v2_restore_reoptimizes()
    {
        if (defined('WPC_SD_RESTORE_REOPTIMIZE_OFF') && WPC_SD_RESTORE_REOPTIMIZE_OFF) {
            return false;
        }
        return function_exists('apply_filters') ? (bool) apply_filters('wpc_sd_restore_reoptimize', true) : true;
    }

    
    function wpc_v2_restore_sd_on()
    {
        if (function_exists('wpc_get_optimization_mode')) {
            return wpc_get_optimization_mode() === 'lazy_cdn';
        }
        $settings = function_exists('get_option') ? get_option(defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings', []) : [];
        $mode = is_array($settings) && isset($settings['wpc_optimization_mode']) ? (string) $settings['wpc_optimization_mode'] : '';
        return $mode === 'lazy_cdn' || $mode === 'lazy_full' || $mode === 'lazy_smart';
    }

    
    function wpc_v2_restore_stamp($id)
    {
        $id = (int) $id;
        if ($id <= 0) {
            return;
        }
        $at = time();
        update_post_meta($id, 'wpc_restored_at', $at);
        wpc_v2_restore_release_note($id, $at);
    }

    
    function wpc_v2_restore_release_max()
    {
        return 50;
    }

    
    function wpc_v2_restore_release_note($id, $at)
    {
        $id = (int) $id;
        if ($id <= 0 || !function_exists('get_option') || !function_exists('update_option') || !function_exists('wp_schedule_single_event')) {
            return;
        }
        $due = (int) $at + wpc_v2_restore_cooloff() + 30;
        $pending = get_option('wpc_sd_restore_release_pending', []);
        $pending = is_array($pending) ? $pending : [];
        $ids = isset($pending['ids']) && is_array($pending['ids']) ? $pending['ids'] : [];
        $n = (int) ($pending['n'] ?? 0);
        if (!isset($ids[$id])) {
            $n++;
            if (count($ids) <= wpc_v2_restore_release_max()) {
                $ids[$id] = (int) $at;
            }
        }
        $due = max($due, (int) ($pending['due'] ?? 0));
        update_option('wpc_sd_restore_release_pending', ['n' => $n, 'due' => $due, 'ids' => $ids], false);
        $next = function_exists('wp_next_scheduled') ? wp_next_scheduled('wpc_sd_restore_release') : false;
        if ($next !== false && (int) $next >= $due) {
            return;
        }
        if ($next !== false && function_exists('wp_unschedule_event')) {
            wp_unschedule_event((int) $next, 'wpc_sd_restore_release');
        }
        wp_schedule_single_event($due, 'wpc_sd_restore_release');
    }

    
    function wpc_v2_restore_release_page($post_id)
    {
        $post_id = (int) $post_id;
        $url = function_exists('get_permalink') ? get_permalink($post_id) : '';
        if (is_string($url) && $url !== '' && class_exists('wps_ic_url_key') && class_exists('wps_ic_cache_integrations') && method_exists('wps_ic_cache_integrations', 'purgeUrlHtml')) {
            $key = (string) (new wps_ic_url_key())->setup($url);
            if ($key !== '') {
                wps_ic_cache_integrations::purgeUrlHtml($key, $url, ['context' => 'sd-restore-release', 'soft' => true]);
                return true;
            }
        }
        return function_exists('wpc_v2_purge_page_within_budget') ? wpc_v2_purge_page_within_budget($post_id, null) === 'purged' : false;
    }

    
    function wpc_v2_restore_release_run()
    {
        $pending = get_option('wpc_sd_restore_release_pending', []);
        if (!is_array($pending) || empty($pending['n'])) {
            delete_option('wpc_sd_restore_release_pending');
            return 'none';
        }
        $due = (int) ($pending['due'] ?? 0);
        if (time() < $due) {
            if (function_exists('wp_next_scheduled') && wp_next_scheduled('wpc_sd_restore_release') === false) {
                wp_schedule_single_event($due, 'wpc_sd_restore_release');
            }
            return 'early';
        }
        delete_option('wpc_sd_restore_release_pending');
        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook('wpc_sd_restore_release');
        }
        if (!wpc_v2_restore_sd_on() || !wpc_v2_restore_reoptimizes()) {
            return 'off';
        }
        $max = wpc_v2_restore_release_max();
        $posts = [];
        if ((int) $pending['n'] <= $max && function_exists('wpc_v2_discover_referencing_posts')) {
            foreach ((array) ($pending['ids'] ?? []) as $id => $at) {
                if ((string) wpc_v2_landing_meta((int) $id, 'ic_status') !== 'restored') {
                    continue;
                }
                foreach ((array) wpc_v2_discover_referencing_posts((int) $id) as $post_id) {
                    $posts[(int) $post_id] = true;
                }
            }
        }
        if ((int) $pending['n'] > $max || count($posts) > $max) {
            if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
                wps_ic_cache::removeHtmlCacheFiles('all', '', '', 'soft');
            }
            if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'cfPurgeAllHtml')) {
                wps_ic_cache::cfPurgeAllHtml();
            }
            return 'site';
        }
        foreach (array_keys($posts) as $post_id) {
            wpc_v2_restore_release_page($post_id);
        }
        return 'pages';
    }

    
    function wpc_v2_restore_held($id)
    {
        $id = (int) $id;
        if ($id <= 0 || (string) wpc_v2_landing_meta($id, 'ic_status') !== 'restored') {
            return false;
        }
        if (!wpc_v2_restore_sd_on() || !wpc_v2_restore_reoptimizes()) {
            return true;
        }
        $at = (int) wpc_v2_landing_meta($id, 'wpc_restored_at');
        return $at > 0 && (time() - $at) < wpc_v2_restore_cooloff();
    }

    
    function wpc_v2_landing_refused($id)
    {
        $id = (int) $id;
        if ($id <= 0) {
            return false;
        }
        if (function_exists('get_transient') && get_transient('wpc_restoring_' . $id)) {
            return true;
        }
        if ((string) wpc_v2_landing_meta($id, 'ic_status') !== 'restored') {
            return false;
        }
        $intent = (int) wpc_v2_landing_meta($id, 'wpc_reopt_intent');
        $stamp = (int) wpc_v2_landing_meta($id, 'wpc_restored_at');
        if (!($intent > 0 && (time() - $intent) <= 86400 && ($stamp <= 0 || $intent >= $stamp))) {
            return true;
        }
        if ($stamp > 0 && function_exists('get_transient')) {
            $pending = get_transient('wpc_v2_pending_' . $id);
            if (is_array($pending) && (int) ($pending['recorded_at'] ?? 0) > 0 && (int) $pending['recorded_at'] < $stamp) {
                return true;
            }
        }
        return false;
    }

    
    function wpc_v2_landing_refused_receipt($id, $src)
    {
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('image-landing-refused', (string) (int) $id, '', ['id' => (int) $id, 'src' => (string) $src, 'why' => 'restored']);
        }
    }
}
if (function_exists('add_action')) {
    add_action('wpc_sd_restore_release', 'wpc_v2_restore_release_run');
}

if (!function_exists('wpc_v2_store_bytes')) {

    


    function wpc_v2_store_default_exts()
    {
        return ['jpg', 'jpeg', 'webp', 'avif', 'png', 'gif'];
    }

    





    function wpc_v2_variant_claim($from)
    {
        return function_exists('wpc_v2_variant_claim_parse') ? wpc_v2_variant_claim_parse($from) : [];
    }

    



    function wpc_v2_variant_claim_wire($from)
    {
        return function_exists('wpc_v2_variant_claim_wire_fields') ? wpc_v2_variant_claim_wire_fields($from) : [];
    }

    














    function wpc_v2_store_bytes($bytes, $dest, $opts = [])
    {
        if (!is_string($bytes) || $bytes === '') {
            return ['ok' => false, 'error' => 'empty_bytes', 'msg' => ''];
        }
        $dest = (string) $dest;
        if ($dest === '' || strpos($dest, "\0") !== false) {
            return ['ok' => false, 'error' => 'bad_dest', 'msg' => ''];
        }

        if (isset($opts['variant']) && is_array($opts['variant']) && !empty($opts['variant']['id'])
            && wpc_v2_landing_refused((int) $opts['variant']['id'])) {
            wpc_v2_landing_refused_receipt((int) $opts['variant']['id'], (string) ($opts['variant']['src'] ?? ''));
            return ['ok' => false, 'error' => 'image_restored', 'msg' => ''];
        }

        
        
        $exts = isset($opts['exts']) && is_array($opts['exts']) ? $opts['exts'] : wpc_v2_store_default_exts();
        $ext  = strtolower((string) pathinfo($dest, PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, $exts, true)) {
            return ['ok' => false, 'error' => 'bad_extension', 'msg' => $ext];
        }

        
        
        
        $root = isset($opts['root']) ? (string) $opts['root'] : '';
        if ($root === '' && function_exists('wp_get_upload_dir')) {
            $ud = wp_get_upload_dir();
            $root = isset($ud['basedir']) ? (string) $ud['basedir'] : '';
        }
        $root_real = $root !== '' ? @realpath($root) : false;
        $dir_real  = @realpath(dirname($dest));
        if ($root_real === false || $dir_real === false) {
            return ['ok' => false, 'error' => 'unresolvable_path', 'msg' => ''];
        }
        $root_real = rtrim($root_real, '/\\') . DIRECTORY_SEPARATOR;
        $dir_cmp   = rtrim($dir_real, '/\\') . DIRECTORY_SEPARATOR;
        if (strpos($dir_cmp, $root_real) !== 0) {
            return ['ok' => false, 'error' => 'outside_root', 'msg' => ''];
        }

        if (isset($opts['variant']) && is_array($opts['variant']) && function_exists('wpc_v2_variant_identity_grid_complete')) {
            wpc_v2_variant_identity_grid_complete((int) ($opts['variant']['id'] ?? 0), (array) ($opts['variant']['claim'] ?? []));
        }

        if (isset($opts['variant']) && is_array($opts['variant']) && wpc_v2_twin_collides($dest, (int) ($opts['variant']['id'] ?? 0))) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('variant-twin-refused', '', '', ['id' => (int) ($opts['variant']['id'] ?? 0), 'vs' => basename($dest)]);
            }
            $settled = wpc_v2_variant_settle($opts['variant'], 'twin_collides');
            return [
                'ok'             => false,
                'error'          => 'twin_collides',
                'msg'            => basename($dest),
                'bytes'          => strlen($bytes),
                'settled'        => true,
                'recorded'       => $settled['recorded'],
                'drain_complete' => $settled['drain_complete'],
            ];
        }

        
        
        if (isset($opts['variant']) && is_array($opts['variant'])) {
            $refused = wpc_v2_variant_larger_than_disk($bytes, $dest, $opts['variant']);
            if ($refused !== null) {
                return $refused;
            }
        }

        $refused = wpc_v2_variant_identity_refusal($bytes, $dest, $ext, isset($opts['variant']) && is_array($opts['variant']) ? $opts['variant'] : []);
        if ($refused !== null) {
            return $refused;
        }

        if (isset($opts['variant']) && is_array($opts['variant'])) {
            $refused = wpc_v2_master_refusal($bytes, $dest, $opts['variant']);
            if ($refused !== null) {
                return $refused;
            }
        }

        
        $tmp = $dest . '.wpc_v2_tmp_' . (function_exists('wp_generate_password')
            ? wp_generate_password(8, false)
            : substr(md5(uniqid('', true)), 0, 8));

        $landed = isset($opts['variant']) && is_array($opts['variant']) && function_exists('wpc_v2_landed_from_store');
        if (wpc_fs_put($tmp, $bytes) === false) {
            $e = error_get_last();
            @unlink($tmp);
            if ($landed) {
                wpc_v2_landed_from_store($opts['variant'], $dest, 'write_failed');
            }
            return ['ok' => false, 'error' => 'write_failed', 'msg' => isset($e['message']) ? (string) $e['message'] : ''];
        }
        if (!@rename($tmp, $dest)) {
            $e = error_get_last();
            @unlink($tmp);
            if ($landed) {
                wpc_v2_landed_from_store($opts['variant'], $dest, 'rename_failed');
            }
            return ['ok' => false, 'error' => 'rename_failed', 'msg' => isset($e['message']) ? (string) $e['message'] : ''];
        }

        $mode = isset($opts['chmod']) ? (int) $opts['chmod'] : 0644;
        @chmod($dest, $mode);

        if (isset($opts['variant']) && is_array($opts['variant']) && class_exists('wps_ic_image_variants')) {
            $variant = $opts['variant'];
            $size = (string) ($variant['size'] ?? '');
            $format = strtolower((string) ($variant['fmt'] ?? ''));
            $key = in_array($format, ['jpeg', 'jpg'], true) ? $size : $size . '-' . $format;
            wps_ic_image_variants::clear_identity_mismatches((int) ($variant['id'] ?? 0), [
                $key => ['path' => $dest, 'claim' => (array) ($variant['claim'] ?? [])],
            ]);
        }

        if ($landed) {
            wpc_v2_landed_from_store($opts['variant'], $dest);
        }

        return ['ok' => true, 'error' => '', 'msg' => '', 'bytes' => strlen($bytes)];
    }

    






    function wpc_v2_uploads_relative($path)
    {
        $path = (string) $path;
        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        $base = isset($up['basedir']) ? (string) $up['basedir'] : '';
        if ($path === '' || $base === '') {
            return '';
        }
        $paths = [$path];
        $real = @realpath($path);
        if ($real === false) {
            $dir = @realpath(dirname($path));
            $real = $dir === false ? false : $dir . '/' . basename($path);
        }
        if ($real !== false) {
            $paths[] = $real;
        }
        $bases = [$base];
        $real_base = @realpath($base);
        if ($real_base !== false) {
            $bases[] = $real_base;
        }
        foreach ($paths as $candidate) {
            $candidate = str_replace('\\', '/', $candidate);
            foreach ($bases as $root) {
                $root = rtrim(str_replace('\\', '/', $root), '/') . '/';
                if (strpos($candidate, $root) === 0 && strlen($candidate) > strlen($root)) {
                    return substr($candidate, strlen($root));
                }
            }
        }
        return '';
    }

    
















    function wpc_v2_source_beside($path)
    {
        $path = (string) $path;
        $ext = (string) pathinfo($path, PATHINFO_EXTENSION);
        $stem = $ext === '' ? $path : substr($path, 0, -strlen($ext) - 1);
        if ($stem === '') {
            return '';
        }
        foreach (wpc_image_source_exts() as $source_ext) {
            if (@is_file($stem . '.' . $source_ext)) {
                return $stem . '.' . $source_ext;
            }
        }
        return '';
    }

    







    function wpc_v2_twin_collides($dest, $id)
    {
        global $wpdb;
        $id = (int) $id;
        $ext = strtolower((string) pathinfo($dest, PATHINFO_EXTENSION));
        $nextgen = in_array($ext, ['webp', 'avif'], true);
        $present = @is_file($dest);
        if ($id <= 0 || (!$present && !$nextgen)) {
            return false;
        }
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_var')) {
            return false;
        }
        $rel = str_replace('\\', '/', (string) $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_wp_attached_file' LIMIT 1", $id)));
        $upload_ext = strtolower((string) pathinfo($rel, PATHINFO_EXTENSION));
        if ($rel === '' || str_replace('jpeg', 'jpg', $ext) === str_replace('jpeg', 'jpg', $upload_ext)) {
            return false;
        }
        $prefix = strpos($rel, '/') !== false ? substr($rel, 0, strrpos($rel, '/') + 1) : '';
        $stem = preg_replace('/-scaled$/', '', (string) pathinfo($rel, PATHINFO_FILENAME));
        $rels = $present ? [$prefix . basename($dest), $prefix . $stem . '.' . $ext, $prefix . $stem . '-scaled.' . $ext] : [];
        if ($nextgen) {
            $rels = array_merge($rels, wpc_outranking_upload_names(dirname((string) $dest), $rel));
        }
        if (empty($rels)) {
            return false;
        }
        $marks = implode(',', array_fill(0, count($rels), '%s'));
        $hit = $wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND post_id <> %d AND meta_value IN ({$marks}) LIMIT 1", $id, ...$rels));
        return !empty($hit);
    }

    






    function wpc_v2_variant_disk_rival($dest)
    {
        $ext = strtolower((string) pathinfo($dest, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png'], true) && @is_file($dest)) {
            return $dest;
        }
        return wpc_v2_source_beside($dest);
    }

    














    function wpc_v2_variant_larger_than_disk($bytes, $dest, array $variant)
    {
        $rival = wpc_v2_variant_disk_rival($dest);
        if ($rival === '') {
            return null;
        }
        clearstatcache(true, $rival);
        $disk = (int) @filesize($rival);
        $new = strlen((string) $bytes);
        if ($disk <= 0 || $new < $disk) {
            return null;
        }
        $settled = wpc_v2_variant_settle($variant, 'larger_than_disk');
        $id = (int) ($variant['id'] ?? 0);
        $size = (string) ($variant['size'] ?? '');
        $fmt = strtolower((string) ($variant['fmt'] ?? ''));
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('variant-larger-refused', '', '', [
                'id'         => $id,
                'size'       => $size,
                'fmt'        => $fmt,
                'new_bytes'  => $new,
                'disk_bytes' => $disk,
                'savings'    => (int) round((1 - ($new / $disk)) * 100),
                'vs'         => basename($rival),
                'src'        => (string) ($variant['src'] ?? ''),
            ]);
        }
        return [
            'ok'             => false,
            'error'          => 'larger_than_disk',
            'msg'            => $new . '>=' . $disk,
            'bytes'          => $new,
            'disk_bytes'     => $disk,
            'settled'        => true,
            'recorded'       => $settled['recorded'],
            'drain_complete' => $settled['drain_complete'],
        ];
    }

    





    function wpc_v2_variant_settle(array $variant, $reason, $identity_reason = '')
    {
        $id = (int) ($variant['id'] ?? 0);
        $size = (string) ($variant['size'] ?? '');
        $fmt = strtolower((string) ($variant['fmt'] ?? ''));
        $recorded = false;
        if ($id > 0 && $size !== '' && $fmt !== '' && function_exists('wpc_v2_record_no_improvement')) {
            wpc_v2_record_no_improvement($id, $size, $fmt, (string) $reason, ['identity_mismatch_reason' => (string) $identity_reason]);
            $recorded = true;
        }
        $drain_complete = ($recorded && function_exists('wpc_v2_remove_pending')) ? (bool) wpc_v2_remove_pending($id, $size, $fmt) : false;
        return ['recorded' => $recorded, 'drain_complete' => $drain_complete];
    }

    function wpc_v2_master_refusal($bytes, $dest, array $variant)
    {
        $id = (int) ($variant['id'] ?? 0);
        if ($id <= 0 || !apply_filters('wpc_v2_master_guard', !(defined('WPC_V2_MASTER_GUARD_OFF') && WPC_V2_MASTER_GUARD_OFF))) {
            return null;
        }
        if (!wpc_v2_is_master_path($id, $dest) || wpc_v2_master_rewrite_inplace()) {
            return null;
        }
        $settled = wpc_v2_variant_settle($variant, 'master_protected');
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('variant-master-refused', '', '', [
                'id'   => $id,
                'size' => (string) ($variant['size'] ?? ''),
                'fmt'  => strtolower((string) ($variant['fmt'] ?? '')),
                'vs'   => basename((string) $dest),
                'src'  => (string) ($variant['src'] ?? ''),
            ]);
        }
        return [
            'ok'             => false,
            'error'          => 'master_protected',
            'msg'            => basename((string) $dest),
            'bytes'          => strlen((string) $bytes),
            'settled'        => true,
            'recorded'       => $settled['recorded'],
            'drain_complete' => $settled['drain_complete'],
        ];
    }

    function wpc_v2_master_rewrite_inplace()
    {
        if (function_exists('wpc_should_rewrite_jpeg_inplace')) {
            return (bool) wpc_should_rewrite_jpeg_inplace();
        }
        $mode = function_exists('wpc_get_optimization_mode') ? (string) wpc_get_optimization_mode() : '';
        if ($mode === '') {
            $settings = defined('WPS_IC_SETTINGS') ? get_option(WPS_IC_SETTINGS, []) : [];
            $mode = is_array($settings) && !empty($settings['wpc_optimization_mode']) ? (string) $settings['wpc_optimization_mode'] : (string) get_option('wpc_optimization_mode', 'legacy');
            if (strpos($mode, 'lazy_') === 0) {
                $mode = 'lazy_cdn';
            }
        }
        return (bool) apply_filters('wpc_rewrites_jpeg_inplace', $mode !== 'lazy_cdn');
    }

    function wpc_v2_master_paths($id)
    {
        $id = (int) $id;
        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        $base = !empty($up['basedir']) ? rtrim((string) $up['basedir'], '/') : '';
        $attached = '';
        try {
            $attached = function_exists('get_attached_file') ? (string) get_attached_file($id) : '';
        } catch (\Throwable $e) {
            $attached = '';
        }
        if ($attached === '') {
            $rel = (string) wpc_v2_landing_meta($id, '_wp_attached_file');
            $attached = ($rel !== '' && $base !== '') ? $base . '/' . $rel : '';
        }
        $original = '';
        try {
            $original = function_exists('wp_get_original_image_path') ? (string) wp_get_original_image_path($id) : '';
        } catch (\Throwable $e) {
            $original = '';
        }
        if ($original === '' && $attached !== '') {
            $meta = wpc_v2_landing_meta($id, '_wp_attachment_metadata');
            $meta = is_string($meta) ? @unserialize($meta, ['allowed_classes' => false]) : $meta;
            if (is_array($meta) && !empty($meta['original_image'])) {
                $original = dirname($attached) . '/' . basename((string) $meta['original_image']);
            }
        }
        return array_values(array_filter([$attached, $original], 'strlen'));
    }

    function wpc_v2_is_master_path($id, $dest)
    {
        $dir = @realpath(dirname((string) $dest));
        if ($dir === false) {
            return false;
        }
        $dest_real = $dir . '/' . basename((string) $dest);
        foreach (wpc_v2_master_paths($id) as $master) {
            $mdir = @realpath(dirname($master));
            if ($mdir !== false && $mdir . '/' . basename($master) === $dest_real) {
                return true;
            }
        }
        return false;
    }

    








    function wpc_v2_variant_identity_refusal($bytes, $dest, $ext, array $variant)
    {
        if (!function_exists('wpc_v2_variant_identity') || !in_array($ext, wpc_v2_variant_identity_exts(), true)) {
            return null;
        }
        if (@is_file($dest) && (int) @filesize($dest) === strlen((string) $bytes) && @hash_file('sha256', $dest) === hash('sha256', (string) $bytes)) {
            return null;
        }
        $claim = isset($variant['claim']) && is_array($variant['claim']) ? $variant['claim'] : [];
        $identity = wpc_v2_variant_identity((string) $bytes, $dest, $claim);
        if ($identity['verdict'] !== 'mismatch') {
            return null;
        }
        wpc_v2_variant_identity_refuse($identity, $dest, (string) ($variant['src'] ?? 'store'), [
            'id'   => (int) ($variant['id'] ?? 0),
            'size' => (string) ($variant['size'] ?? ''),
            'fmt'  => (string) ($variant['fmt'] ?? ''),
        ]);
        $settled = wpc_v2_variant_settle($variant, 'identity_mismatch', (string) ($identity['reason'] ?? ''));
        return [
            'ok'             => false,
            'error'          => 'identity_mismatch',
            'identity_mismatch_reason' => (string) ($identity['reason'] ?? ''),
            'msg'            => (string) ($identity['reason'] ?? '') . ':' . (string) ($identity['distance'] ?? ''),
            'bytes'          => strlen((string) $bytes),
            'settled'        => true,
            'recorded'       => $settled['recorded'],
            'drain_complete' => $settled['drain_complete'],
        ];
    }

}

if (!function_exists('wpc_v2_variant_filename')) {
    function wpc_v2_variant_filename($imageID, $size_label, $format)
    {
        $imageID = (int) $imageID;
        $label   = (string) $size_label;
        $ext     = strtolower((string) $format);
        $ext     = $ext === 'jpeg' ? 'jpg' : $ext;
        if ($imageID <= 0 || $ext === '') {
            return '';
        }
        if ((!function_exists('get_attached_file') || !function_exists('wp_get_attachment_metadata')) && defined('ABSPATH') && defined('WPINC')) {
            require_once ABSPATH . WPINC . '/post.php';
        }
        if (!function_exists('get_attached_file')) {
            return '';
        }
        $attached = get_attached_file($imageID);
        if (!is_string($attached) || $attached === '') {
            return '';
        }
        $fit = function ($name) {
            return strlen($name) > 255 ? '' : $name;
        };
        $swap = function ($file) use ($ext, $fit) {
            $base = basename((string) $file);
            $dot  = strrpos($base, '.');
            return ($dot === false || $dot === 0) ? '' : $fit(substr($base, 0, $dot) . '.' . $ext);
        };
        if ($label === 'scaled' || $label === '') {
            return $swap($attached);
        }
        $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($imageID) : [];
        $original = $attached;
        if (is_array($meta) && !empty($meta['original_image'])) {
            $original = dirname($attached) . '/' . basename((string) $meta['original_image']);
        }
        if ($label === 'original') {
            return $swap($original);
        }
        if (is_array($meta) && !empty($meta['sizes'][$label]['file'])) {
            $sub = basename((string) $meta['sizes'][$label]['file']);
            $dot = strrpos($sub, '.');
            return $fit($dot === false ? $sub . '.' . $ext : substr($sub, 0, $dot) . '.' . $ext);
        }
        if (preg_match('/^[1-9]\d{0,4}x[1-9]\d{0,4}$/', $label) === 1) {
            $name = basename($attached);
            $dot  = strrpos($name, '.');
            $stem = preg_replace('/-scaled$/', '', $dot === false ? $name : substr($name, 0, $dot));
            return $stem === '' ? '' : $fit($stem . '-' . $label . '.' . $ext);
        }
        return '';
    }
}

if (!function_exists('wpc_v2_journal_filename_unsafe')) {
    function wpc_v2_journal_filename_unsafe($filename)
    {
        $filename = (string) $filename;
        $segs     = explode('.', strtolower($filename));
        $last     = end($segs);
        $danger   = ['php','php3','php4','php5','php6','php7','php8','phps','pht','phtml','phar','shtml','xhtml','html','htm','svg','svgz','js','mjs','jsp','asp','aspx','cgi','pl','py','sh','exe','dll','htaccess','ini','sql','phpt'];
        if ($filename === '' || $filename[0] === '.' || strpos($filename, "\0") !== false
            || count($segs) < 2
            || !in_array($last, ['jpg','jpeg','png','gif','webp','avif'], true)) {
            return true;
        }
        foreach (array_slice($segs, 0, -1) as $seg) {
            if (in_array($seg, $danger, true)) {
                return true;
            }
        }
        return false;
    }
}

<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/image_variants.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


if (is_file(__DIR__ . '/../addons/cache/wpc-shim.php')) {
    include __DIR__ . '/../addons/cache/wpc-shim.php';
}





















































class wps_ic_image_variants
{
    const SAVINGS_KEYS = ['ic_savings', 'ic_savings_format', 'ic_savings_bytes', 'ic_savings_baseline'];

    
    public static function get($id)
    {
        $id = (int) $id;
        wp_cache_delete($id, 'post_meta');
        $set = get_post_meta($id, 'ic_local_variants', true);
        return is_array($set) ? $set : [];
    }

    







    public static function width($id, $label, $file)
    {
        $file = basename((string) $file);
        $id = (int) $id;
        $meta = $id > 0 && function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($id) : [];
        $meta = is_array($meta) ? $meta : [];
        $meta_w = !empty($meta['width']) ? (int) $meta['width'] : 0;
        $base = strtolower((string) preg_replace('/-(avif|webp|jpe?g|png)$/i', '', (string) $label));
        $stem = (string) preg_replace('/\.[^.]+$/', '', $file);

        $is_original = $base === 'original'
            || (!empty($meta['original_image']) && $stem !== '' && $stem === (string) preg_replace('/\.[^.]+$/', '', basename((string) $meta['original_image'])));
        if ($is_original) {
            $path = function_exists('wp_get_original_image_path') ? (string) wp_get_original_image_path($id) : '';
            $size = $path !== '' && @is_file($path) ? @getimagesize($path) : false;
            if (is_array($size) && !empty($size[0]) && !empty($size[1])) {
                $w = (int) $size[0];
                $h = (int) $size[1];
            } elseif (empty($meta['original_image'])) {
                $w = $meta_w;
                $h = !empty($meta['height']) ? (int) $meta['height'] : $meta_w;
            } else {
                return 0;
            }
            if ($w <= 0 || $h <= 0) {
                return 0;
            }
            $options = get_option(defined('WPS_IC_OPTIONS') ? WPS_IC_OPTIONS : 'wps_ic');
            $max = is_array($options) && !empty($options['maxWidth']) ? (int) $options['maxWidth'] : 2560;
            if ($max < 1) {
                $max = 2560;
            }
            if ($w > $max || $h > $max) {
                $w = (int) round($w * min($max / $w, $max / $h));
            }
            return $w;
        }
        if (preg_match('/-(\d+)x\d+\.\w+$/', $file, $dims)) {
            return (int) $dims[1];
        }
        if ($base === 'scaled' || preg_match('/-scaled\.\w+$/', $file)) {
            return $meta_w > 0 ? $meta_w : 2560;
        }
        if ($base === 'unscaled') {
            return $meta_w > 0 ? $meta_w : 4000;
        }
        return 0;
    }

    
    public static function local_path($entry, $uploads = null)
    {
        $uploads = is_array($uploads) ? $uploads : wp_get_upload_dir();
        $prefix = rtrim(rawurldecode((string) parse_url((string) $uploads['baseurl'], PHP_URL_PATH)), '/') . '/';
        $path = is_array($entry) ? rawurldecode((string) parse_url((string) ($entry['url'] ?? ''), PHP_URL_PATH)) : '';
        if (strpos($path, $prefix) !== 0 || strpos($path, "\0") !== false || wpc_path_has_dot_segment($path)) {
            return '';
        }
        return rtrim((string) $uploads['basedir'], '/') . '/' . substr($path, strlen($prefix));
    }

    








    public static function record($id, array $entries, $src, array $opts = [])
    {
        $id = (int) $id;
        if ($id <= 0 || (empty($entries) && ($opts['grid_complete'] ?? null) !== 336)) {
            return self::get($id);
        }
        if (self::landing_refused($id)) {
            self::landing_refused_receipt($id, $src);
            return self::get($id);
        }
        $lock = 'wpc_bg_meta_' . $id;
        $locked = function_exists('wpc_worker_lock') ? wpc_worker_lock($lock) : false;
        try {
            $set = self::get($id);
            self::clear_identity_mismatch_entries($entries, (array) ($opts['identity_writes'] ?? []));
            $first = !empty($opts['first']);
            $landed = [];
            foreach ($entries as $key => $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                if (!empty($entry['size']) && empty($entry['skipped']) && (int) ($set[$key]['size'] ?? 0) !== (int) $entry['size']) {
                    $landed[$key] = $entry;
                }
                if ($first) {
                    if (!empty($set[$key]['bg_upgraded'])) {
                        continue;
                    }
                    if (($set[$key]['no_improvement_reason'] ?? '') === 'identity_mismatch' && empty($entry['bg_no_improvement'])) {
                        foreach (['bg_no_improvement', 'no_improvement_reason', 'identity_mismatch_reason'] as $field) {
                            if (isset($set[$key][$field])) { $entry[$field] = $set[$key][$field]; }
                        }
                    }
                    $set[$key] = $entry;
                } else {
                    $set[$key] = array_merge(isset($set[$key]) && is_array($set[$key]) ? $set[$key] : [], $entry);
                }
            }
            if (($opts['grid_complete'] ?? null) === 336) {
                self::reopen_identity_mismatch_entries($set, (array) ($opts['identity_refusals'] ?? []));
            }
            self::clear_identity_mismatch_entries($set, (array) ($opts['identity_writes'] ?? []));
            $uploads = wp_get_upload_dir();
            $localPath = static function ($entry) use ($uploads) {
                return self::local_path($entry, $uploads);
            };
            $written = [];
            foreach ($entries as $entry) {
                $path = $localPath($entry);
                if ($path !== '' && !array_key_exists($path, $written)) {
                    clearstatcache(true, $path);
                    $written[$path] = @is_file($path) ? (string) @hash_file('sha256', $path) : '';
                }
            }
            foreach ($set as &$entry) {
                $path = $localPath($entry);
                if (!array_key_exists($path, $written)) { continue; }
                unset($entry['bytes_sha256']);
                if ($written[$path] !== '') { $entry['bytes_sha256'] = $written[$path]; }
            }
            unset($entry);
            update_post_meta($id, 'ic_local_variants', $set);
            self::write_savings($id, $set);
        } finally {
            if ($locked) {
                wpc_worker_unlock($lock);
            }
        }
        if ($landed && function_exists('wpc_sd_feed_note')) {
            wpc_sd_feed_note($id, $landed);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('image-variants-recorded', (string) $id, '', ['id' => $id, 'src' => (string) $src, 'n' => count($entries), 'lock' => $locked ? 1 : 0]);
        }
        self::promote($id, $entries, $src, $opts);
        if (class_exists('wps_ic_hero_land')) { wps_ic_hero_land::delivered($id); }
        return $set;
    }

    
    private static function promote($id, array $entries, $src, array $opts)
    {
        if (!empty($opts['any_variant'])) {
            $lands_any = false;
            foreach ($entries as $entry) {
                if (is_array($entry) && array_key_exists('size', $entry)) {
                    $lands_any = true;
                    break;
                }
            }
            if ($lands_any && get_post_meta($id, 'ic_status', true) !== 'compressed') {
                $compressing = get_post_meta($id, 'ic_compressing', true);
                $compressing_status = (is_array($compressing) && !empty($compressing['status'])) ? (string) $compressing['status'] : '';
                if ($compressing_status !== 'optimizing' && $compressing_status !== 'queueing') {
                    self::mark_compressed($id, $src);
                }
            }
        }
        $lands_parent = false;
        foreach ($entries as $key => $entry) {
            
            if (is_array($entry) && !empty($entry['size'])
                && (!empty($opts['first']) || preg_match('/^(scaled|original|unscaled)(-[a-z0-9]+)?$/', (string) $key))) {
                $lands_parent = true;
                break;
            }
        }
        
        if ($lands_parent && (!empty($opts['first']) || get_post_meta($id, 'ic_status', true) !== 'compressed')) {
            self::mark_compressed($id, $src);
        }
    }

    
    public static function landing_refused($id)
    {
        if (!function_exists('wpc_v2_landing_refused') && is_file(dirname(__DIR__) . '/addons/v2/v2-store.php')) {
            require_once dirname(__DIR__) . '/addons/v2/v2-store.php';
        }
        return function_exists('wpc_v2_landing_refused') && wpc_v2_landing_refused((int) $id);
    }

    
    public static function restore_held($id)
    {
        if (!function_exists('wpc_v2_restore_held') && is_file(dirname(__DIR__) . '/addons/v2/v2-store.php')) {
            require_once dirname(__DIR__) . '/addons/v2/v2-store.php';
        }
        return function_exists('wpc_v2_restore_held') && wpc_v2_restore_held((int) $id);
    }

    
    public static function stamp_restore($id)
    {
        if (!function_exists('wpc_v2_restore_stamp') && is_file(dirname(__DIR__) . '/addons/v2/v2-store.php')) {
            require_once dirname(__DIR__) . '/addons/v2/v2-store.php';
        }
        if (function_exists('wpc_v2_restore_stamp')) {
            wpc_v2_restore_stamp((int) $id);
        }
        delete_transient('wpc_forget_done14_' . (int) $id);
    }

    
    public static function twin_files($id)
    {
        return self::twins_on_disk($id, true, true);
    }

    private static function twins_on_disk($id, $ask_uploads, $with_jpeg)
    {
        $id = (int) $id;
        $attached = $id > 0 ? get_attached_file($id) : '';
        if (!is_string($attached) || $attached === '') {
            return [];
        }
        $dir = dirname($attached);
        $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($id) : [];
        $original = function_exists('wp_get_original_image_path') && is_string($meta['original_image'] ?? '')
            ? wp_get_original_image_path($id) : '';
        $own = [basename($attached) => true];
        $exact = [(string) pathinfo($attached, PATHINFO_FILENAME) => true];
        $bases = [preg_replace('/-scaled$/', '', (string) pathinfo($attached, PATHINFO_FILENAME)) => true];
        if (is_string($original) && $original !== '') {
            $own[basename($original)] = true;
            $exact[(string) pathinfo($original, PATHINFO_FILENAME)] = true;
            $bases[preg_replace('/-scaled$/', '', (string) pathinfo($original, PATHINFO_FILENAME))] = true;
        }
        $listed = [];
        if (is_array($meta)) {
            foreach (is_array($meta['sizes'] ?? null) ? $meta['sizes'] : [] as $size) {
                $listed[] = is_array($size) ? ($size['file'] ?? '') : '';
            }
            $listed[] = $meta['original_image'] ?? '';
        }
        $backups = get_post_meta($id, '_wp_attachment_backup_sizes', true);
        foreach (is_array($backups) ? $backups : [] as $size) {
            $listed[] = is_array($size) ? ($size['file'] ?? '') : '';
        }
        foreach ($listed as $file) {
            if (is_string($file) && $file !== '') {
                $own[basename($file)] = true;
                $exact[(string) pathinfo($file, PATHINFO_FILENAME)] = true;
            }
        }
        $mime = (string) get_post_mime_type($id);
        $exts = [];
        foreach (['avif', 'webp'] as $ext) {
            if ($mime !== 'image/' . $ext) {
                $exts[] = $ext;
            }
        }
        if ($with_jpeg && $mime !== 'image/jpeg') {
            $exts[] = 'jpg';
        }
        $alt = implode('|', array_map(function ($base) {
            return preg_quote((string) $base, '/');
        }, array_keys($bases)));
        $found = [];
        foreach ($exts as $ext) {
            foreach (array_keys($exact) as $stem) {
                if (is_file($dir . '/' . $stem . '.' . $ext)) {
                    $found[$dir . '/' . $stem . '.' . $ext] = true;
                }
            }
            foreach (array_keys($bases) as $base) {
                $pattern = preg_replace('/([*?\[\]{}\\\\])/', '[$1]', $dir . '/' . $base) . '*.' . $ext;
                foreach ((array) wpc_glob($pattern, GLOB_NOESCAPE) as $file) {
                    if (preg_match('/^(?:' . $alt . ')(?:-scaled)?(?:-\d+x\d+|-\d+w)?\.' . $ext . '$/i', basename((string) $file))) {
                        $found[(string) $file] = true;
                    }
                }
            }
        }
        if ($with_jpeg && $mime !== 'image/jpeg' && !empty($found)) {
            $recorded = [];
            foreach (self::get($id) as $entry) {
                $url = is_array($entry) && !empty($entry['url']) ? basename((string) preg_replace('/\?.*$/', '', (string) $entry['url'])) : '';
                if ($url !== '') {
                    $recorded[strtolower($url)] = true;
                }
            }
            foreach (array_keys($found) as $file) {
                if (strtolower((string) pathinfo($file, PATHINFO_EXTENSION)) === 'jpg' && !isset($recorded[strtolower(basename((string) $file))])) {
                    unset($found[$file]);
                }
            }
        }
        $candidates = [];
        $formats = [];
        foreach (array_keys($found) as $file) {
            $name = (string) pathinfo($file, PATHINFO_FILENAME);
            $formats[strtolower((string) pathinfo($file, PATHINFO_EXTENSION))] = true;
            if (!isset($own[basename($file)]) && !isset($exact[$name])) {
                $candidates[$name] = true;
            }
        }
        if ($ask_uploads && !empty($found) && self::rival_source_held($id)) {
            return [];
        }
        $held = self::held_by_others($id, array_keys($candidates));
        $uploaded = $ask_uploads ? self::formats_held_by_others($id, array_keys($exact + $bases), array_keys($formats)) : [];
        $twins = [];
        foreach (array_keys($found) as $file) {
            if (!isset($own[basename($file)]) && !isset($held[(string) pathinfo($file, PATHINFO_FILENAME)]) && !isset($uploaded[strtolower((string) pathinfo($file, PATHINFO_EXTENSION))])) {
                $twins[] = $file;
            }
        }
        sort($twins);
        return $twins;
    }

    
    public static function held_by_others($id, array $names)
    {
        global $wpdb;
        $held = [];
        if (empty($names) || !isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_var')) {
            return $held;
        }
        $prefix = self::upload_prefix($id);
        if ($prefix === null) {
            return $held;
        }
        $asked = 0;
        foreach ($names as $name) {
            if (++$asked > 40) {
                $held[(string) $name] = true;
                continue;
            }
            $rels = [];
            foreach (['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'] as $ext) {
                $rels[] = $prefix . $name . '.' . $ext;
                $rels[] = $prefix . $name . '-scaled.' . $ext;
            }
            $marks = implode(',', array_fill(0, count($rels), '%s'));
            $hit = $wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN ($marks) AND post_id <> %d LIMIT 1", ...array_merge($rels, [(int) $id])));
            if (!empty($hit)) {
                $held[(string) $name] = true;
            }
        }
        return $held;
    }

    
    public static function held_upload($path)
    {
        return !function_exists('wpc_v2_variant_identity_sweep_referenced') || wpc_v2_variant_identity_sweep_referenced($path);
    }

    
    private static function upload_prefix($id)
    {
        $rel = (string) get_post_meta((int) $id, '_wp_attached_file', true);
        if ($rel === '') {
            $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
            $base = !empty($up['basedir']) ? rtrim(str_replace('\\', '/', (string) $up['basedir']), '/') . '/' : '';
            $attached = str_replace('\\', '/', (string) get_attached_file((int) $id));
            $rel = $base !== '' && strpos($attached, $base) === 0 ? substr($attached, strlen($base)) : '';
        }
        if ($rel === '') {
            return null;
        }
        return strpos($rel, '/') !== false ? substr($rel, 0, strrpos($rel, '/') + 1) : '';
    }

    
    public static function formats_held_by_others($id, array $stems, array $exts)
    {
        global $wpdb;
        $held = [];
        $prefix = !empty($stems) && !empty($exts) && isset($wpdb) && is_object($wpdb) && method_exists($wpdb, 'get_var') ? self::upload_prefix($id) : null;
        if ($prefix === null) {
            return $held;
        }
        foreach ($exts as $ext) {
            $rels = [];
            foreach ($stems as $stem) {
                $rels[] = $prefix . $stem . '.' . $ext;
                $rels[] = $prefix . $stem . '-scaled.' . $ext;
            }
            $marks = implode(',', array_fill(0, count($rels), '%s'));
            $hit = $wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN ($marks) AND post_id <> %d LIMIT 1", ...array_merge($rels, [(int) $id])));
            if (!empty($hit)) {
                $held[(string) $ext] = true;
            }
        }
        return $held;
    }

    
    public static function rival_source_held($id)
    {
        global $wpdb;
        $id = (int) $id;
        $attached = $id > 0 ? (string) get_attached_file($id) : '';
        $prefix = $attached === '' ? null : self::upload_prefix($id);
        if ($prefix === null || !function_exists('wpc_outranking_upload_names') || !isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_var')) {
            return false;
        }
        $rels = wpc_outranking_upload_names(dirname($attached), $prefix . basename($attached));
        if (empty($rels)) {
            return false;
        }
        $marks = implode(',', array_fill(0, count($rels), '%s'));
        $hit = $wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN ($marks) AND post_id <> %d LIMIT 1", ...array_merge($rels, [$id])));
        return !empty($hit);
    }

    
    public static function landed_stems($id)
    {
        $id = (int) $id;
        $attached = $id > 0 ? (string) get_attached_file($id) : '';
        if ($attached === '') {
            return [];
        }
        $primary = preg_replace('/-scaled$/', '', (string) pathinfo($attached, PATHINFO_FILENAME));
        $bases = [$primary => true];
        $original = function_exists('wp_get_original_image_path') ? (string) wp_get_original_image_path($id) : '';
        if ($original !== '') {
            $bases[preg_replace('/-scaled$/', '', (string) pathinfo($original, PATHINFO_FILENAME))] = true;
        }
        $names = [];
        foreach (self::get($id) as $key => $entry) {
            if (preg_match('/^(\d+)(?:x(\d+)|w)(?:-[a-z0-9]+)?$/i', (string) $key, $m)) {
                $names[$primary . '-' . $m[1] . (isset($m[2]) && $m[2] !== '' ? 'x' . $m[2] : 'w')] = true;
            }
            $url = is_array($entry) && !empty($entry['url']) ? basename((string) preg_replace('/\?.*$/', '', (string) $entry['url'])) : '';
            if ($url !== '') {
                $names[(string) preg_replace('/\.[^.]+$/', '', $url)] = true;
            }
        }
        $asked = get_post_meta($id, 'wpc_ideal_widths', true);
        $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($id) : [];
        foreach (is_array($asked) && function_exists('wpc_v2_adaptive_variant_suffix') ? $asked : [] as $width) {
            $suffix = wpc_v2_adaptive_variant_suffix((int) $width, $meta);
            if ($suffix !== '') {
                $names[$primary . $suffix] = true;
            }
        }
        $twin_names = [];
        foreach (self::twin_files($id) as $file) {
            $twin_names[(string) pathinfo($file, PATHINFO_FILENAME)] = true;
        }
        $alt = implode('|', array_map(function ($base) {
            return preg_quote((string) $base, '/');
        }, array_keys($bases)));
        $shaped = [];
        foreach (array_keys($names) as $name) {
            if (preg_match('/^(?:' . $alt . ')(?:-scaled)?(?:-\d+x\d+|-\d+w)?$/i', (string) $name)) {
                $shaped[] = (string) $name;
            }
        }
        $held = self::held_by_others($id, array_values(array_filter($shaped, function ($name) use ($primary, $twin_names) {
            return $name !== $primary && !isset($twin_names[$name]);
        })));
        $out = array_keys($twin_names);
        foreach ($shaped as $name) {
            if (!isset($held[$name])) {
                $out[] = $name;
            }
        }
        $out = array_values(array_unique($out));
        sort($out);
        return $out;
    }

    
    public static function delete_twins($id, $reason = '')
    {
        $removed = 0;
        if ($reason !== '' && function_exists('wpc_v2_forget_variants_queue')) {
            wpc_v2_forget_variants_queue((int) $id, (string) $reason);
        }
        foreach (self::twin_files($id) as $file) {
            $bytes = (int) @filesize($file);
            if (@unlink($file)) {
                $removed++;
                if (function_exists('wpc_add_twin_bytes')) {
                    wpc_add_twin_bytes(-$bytes);
                }
            }
        }
        return $removed;
    }

    
    public static function oversized_twins($id)
    {
        $id = (int) $id;
        $attached = $id > 0 ? (string) get_attached_file($id) : '';
        $twins = $attached === '' ? [] : self::twins_on_disk($id, false, false);
        if (empty($twins) || !function_exists('wp_get_upload_dir') || !function_exists('wpc_v2_variant_identity_sweep_referenced')) {
            return [];
        }
        $up = wp_get_upload_dir();
        $base = !empty($up['basedir']) ? rtrim(str_replace('\\', '/', (string) $up['basedir']), '/') . '/' : '';
        if ($base === '') {
            return [];
        }
        $names = [$attached];
        $original = function_exists('wp_get_original_image_path') ? (string) wp_get_original_image_path($id) : '';
        if ($original !== '') {
            $names[] = $original;
        }
        $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($id) : [];
        foreach (is_array($meta) && is_array($meta['sizes'] ?? null) ? $meta['sizes'] : [] as $size) {
            $names[] = is_array($size) && !empty($size['file']) ? (string) $size['file'] : '';
        }
        $exts = [];
        foreach ($names as $name) {
            $ext = strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION));
            if ($ext !== '') {
                $exts[$ext] = true;
            }
        }
        $dir = dirname($attached);
        $over = [];
        foreach ($twins as $twin) {
            if (strpos(str_replace('\\', '/', $twin), $base) !== 0) {
                continue;
            }
            $stem = $dir . '/' . pathinfo($twin, PATHINFO_FILENAME);
            $twin_ext = strtolower((string) pathinfo($twin, PATHINFO_EXTENSION));
            $twin_bytes = (int) @filesize($twin);
            foreach (array_keys($exts) as $ext) {
                $source = $stem . '.' . $ext;
                if ($ext === $twin_ext || !is_file($source)) {
                    continue;
                }
                $source_bytes = (int) @filesize($source);
                if ($source_bytes > 0 && $twin_bytes >= $source_bytes && !wpc_v2_variant_identity_sweep_referenced($twin)) {
                    $over[$twin] = ['source' => $source, 'twin' => $twin_bytes, 'source_bytes' => $source_bytes];
                }
                break;
            }
        }
        return !empty($over) && self::rival_source_held($id) ? [] : $over;
    }

    
    public static function drop_oversized($id, $src)
    {
        $id = (int) $id;
        $out = ['paths' => [], 'bytes' => 0, 'keys' => 0];
        $names = [];
        foreach (self::oversized_twins($id) as $file => $row) {
            if (@unlink($file)) {
                $out['paths'][] = $file;
                $out['bytes'] += (int) $row['twin'];
                $names[basename($file)] = true;
                if (function_exists('wpc_add_twin_bytes')) {
                    wpc_add_twin_bytes(-(int) $row['twin']);
                }
            }
        }
        if (empty($names)) {
            return $out;
        }
        $keys = [];
        foreach (self::get($id) as $key => $entry) {
            $url = is_array($entry) && !empty($entry['url']) ? basename((string) preg_replace('/\?.*$/', '', (string) $entry['url'])) : '';
            if ($url !== '' && isset($names[$url])) {
                $keys[] = $key;
            }
        }
        $out['keys'] = self::forget($id, $keys, $src);
        return $out;
    }

    
    public static function landing_refused_receipt($id, $src)
    {
        if (function_exists('wpc_v2_landing_refused_receipt')) {
            wpc_v2_landing_refused_receipt($id, $src);
        }
    }

    
    public static function mark_compressed($id, $src, $settle_compressing = true)
    {
        $id = (int) $id;
        if (self::landing_refused($id)) {
            self::landing_refused_receipt($id, $src);
            return;
        }
        update_post_meta($id, 'ic_status', 'compressed');
        $compressing = get_post_meta($id, 'ic_compressing', true);
        $compressing_status = (is_array($compressing) && !empty($compressing['status'])) ? (string) $compressing['status'] : '';
        if ($settle_compressing && $compressing_status !== 'optimizing' && $compressing_status !== 'queueing' && $compressing_status !== 'compressed') {
            $settled = is_array($compressing) ? $compressing : [];
            $settled['status'] = 'compressed';
            update_post_meta($id, 'ic_compressing', $settled);
        }
        delete_post_meta($id, 'wpc_reopt_intent');
        
        
        if (function_exists('wpc_invalidate_local_cache')) {
            wpc_invalidate_local_cache();
        }
    }

    




    public static function note_provisional_savings($id, $format, $orig, $opt)
    {
        $id = (int) $id;
        $orig = (int) $orig;
        $opt = (int) $opt;
        if ($id <= 0 || $orig <= 0 || $opt <= 0 || $opt >= $orig) {
            return;
        }
        $pct = round((1 - $opt / $orig) * 100, 1);
        if ($pct <= (float) get_post_meta($id, 'ic_savings', true)) {
            return;
        }
        update_post_meta($id, 'ic_savings', $pct);
        update_post_meta($id, 'ic_savings_format', (string) $format);
        update_post_meta($id, 'ic_savings_bytes', $orig - $opt);
        update_post_meta($id, 'ic_savings_baseline', $orig);
    }

    




    public static function clear($id, $reason)
    {
        $id = (int) $id;
        $journal_dropped = function_exists('wpc_v2_journal_drop_image') ? (int) wpc_v2_journal_drop_image($id) : 0;
        $lock = 'wpc_bg_meta_' . $id;
        $locked = function_exists('wpc_worker_lock') ? wpc_worker_lock($lock) : false;
        try {
            delete_post_meta($id, 'ic_local_variants');
            foreach (self::SAVINGS_KEYS as $key) {
                delete_post_meta($id, $key);
            }
        } finally {
            if ($locked) {
                wpc_worker_unlock($lock);
            }
        }
        return $journal_dropped;
    }

    
    public static function clear_identity_mismatches($id, array $writes = [])
    {
        $id = (int) $id;
        if ($id <= 0 || !function_exists('get_post_meta') || !function_exists('update_post_meta') || self::landing_refused($id)) {
            return 0;
        }
        $lock = 'wpc_bg_meta_' . $id;
        $locked = function_exists('wpc_worker_lock') ? wpc_worker_lock($lock) : false;
        $cleared = 0;
        try {
            $set = self::get($id);
            $cleared = $writes ? self::clear_identity_mismatch_entries($set, $writes) : self::reopen_identity_mismatch_entries($set);
            if ($cleared > 0) {
                update_post_meta($id, 'ic_local_variants', $set);
            }
        } finally {
            if ($locked) {
                wpc_worker_unlock($lock);
            }
        }
        return $cleared;
    }

    private static function reopen_identity_mismatch_entries(array &$set, array $preserve = [])
    {
        $cleared = 0;
        if (!function_exists('wpc_v2_variant_identity_can_verify')) {
            return $cleared;
        }
        foreach ($set as $key => &$entry) {
            if (in_array($key, $preserve, true) || !is_array($entry) || ($entry['no_improvement_reason'] ?? '') !== 'identity_mismatch' || ($entry['identity_mismatch_reason'] ?? '') !== '') {
                continue;
            }
            $format = preg_match('/-(avif|webp|png|gif|jpe?g)$/', (string) $key, $m) ? $m[1] : 'jpeg';
            if (!in_array($format, ['avif', 'webp'], true) || wpc_v2_variant_identity_can_verify($format)) {
                continue;
            }
            unset($entry['bg_no_improvement'], $entry['no_improvement_reason'], $entry['identity_mismatch_reason']);
            $cleared++;
        }
        unset($entry);
        return $cleared;
    }

    private static function clear_identity_mismatch_entries(array &$set, array $writes = [])
    {
        $cleared = 0;
        if (!function_exists('wpc_v2_variant_identity')) {
            return $cleared;
        }
        foreach ($writes as $key => $write) {
            if (!is_array($write) || ($set[$key]['no_improvement_reason'] ?? '') !== 'identity_mismatch') {
                continue;
            }
            $path = (string) ($write['path'] ?? '');
            $bytes = $path !== '' && @is_file($path) ? @file_get_contents($path) : false;
            if (!is_string($bytes)) {
                continue;
            }
            $identity = wpc_v2_variant_identity($bytes, $path, (array) ($write['claim'] ?? []));
            if (($identity['verdict'] ?? '') !== 'match') {
                continue;
            }
            unset($set[$key]['bg_no_improvement'], $set[$key]['no_improvement_reason'], $set[$key]['identity_mismatch_reason']);
            $cleared++;
        }
        return $cleared;
    }

    





    public static function forget($id, array $keys, $src)
    {
        $id = (int) $id;
        if ($id <= 0 || empty($keys)) {
            return 0;
        }
        $lock = 'wpc_bg_meta_' . $id;
        $locked = function_exists('wpc_worker_lock') ? wpc_worker_lock($lock) : false;
        $gone = 0;
        try {
            $set = self::get($id);
            foreach ($keys as $key) {
                if (isset($set[$key])) {
                    unset($set[$key]);
                    $gone++;
                }
            }
            if ($gone > 0) {
                foreach (self::SAVINGS_KEYS as $savings_key) {
                    delete_post_meta($id, $savings_key);
                }
                if (empty($set)) {
                    delete_post_meta($id, 'ic_local_variants');
                } else {
                    update_post_meta($id, 'ic_local_variants', $set);
                    self::write_savings($id, $set);
                }
            }
        } finally {
            if ($locked) {
                wpc_worker_unlock($lock);
            }
        }
        if ($gone > 0 && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('image-variants-forgotten', (string) $id, '', ['id' => $id, 'src' => (string) $src, 'n' => $gone]);
        }
        return $gone;
    }

    private static function write_savings($id, array $set)
    {
        if (!function_exists('wpc_compute_best_savings')) {
            return;
        }
        $best = wpc_compute_best_savings($set, $id);
        if (empty($best['orig']) || empty($best['pct'])) {
            return;
        }
        update_post_meta($id, 'ic_savings', round((float) $best['pct'], 1));
        update_post_meta($id, 'ic_savings_format', (string) $best['format']);
        update_post_meta($id, 'ic_savings_bytes', (int) $best['orig'] - (int) $best['opt']);
        update_post_meta($id, 'ic_savings_baseline', (int) $best['orig']);
    }
}

<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/image_library.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */





























class wps_ic_image_library
{
    
    const MISSING_SINCE = 'wpc_source_missing_since';

    
    const DELETED_LOG = 'wpc_file_deleted_log';

    
    public static function population()
    {
        return self::scan()['population'];
    }

    
    public static function unviewed_ids()
    {
        $population = self::population();
        if (!$population) {
            return [];
        }
        global $wpdb;
        $restored = array_map('intval', (array) $wpdb->get_col("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'ic_status' AND meta_value = 'restored'"));
        return array_values(array_diff($population, $restored));
    }

    
    public static function counts()
    {
        $scan = self::scan();
        return ['population' => count($scan['population']), 'compressed' => $scan['compressed'], 'missing' => $scan['missing']];
    }

    









    public static function progress()
    {
        $ledger = get_option('wpc_bulk_run_ledger');
        if (!is_array($ledger) || empty($ledger['run_id'])) {
            return null;
        }
        $out = ['queued' => 0, 'inflight' => 0, 'verified' => 0, 'parked' => 0, 'skipped' => 0];
        $verified_ids = [];
        $dispatched = 0;
        $deduplicated = 0;
        $refused = [];
        $awaiting = 0;
        foreach ((array) ($ledger['images'] ?? []) as $id => $row) {
            $st = is_array($row) && isset($row['st']) ? (string) $row['st'] : '';
            if (isset($out[$st])) {
                $out[$st]++;
            }
            if ($st === 'verified') {
                $verified_ids[] = (int) $id;
            }
            if ($st === 'verified' || !empty($row['sent'])) {
                $dispatched++;
                if (!empty($row['dedup'])) {
                    $deduplicated++;
                } elseif ($st !== 'verified') {
                    $awaiting++;
                }
            } elseif (($st === 'skipped' || $st === 'parked') && isset($row['why']) && $row['why'] !== '') {
                $refused[(string) $row['why']] = ($refused[(string) $row['why']] ?? 0) + 1;
            }
        }
        $out['total'] = $out['queued'] + $out['inflight'] + $out['verified'] + $out['parked'] + $out['skipped'];
        $out['finished'] = $out['verified'] + $out['parked'] + $out['skipped'];
        $out['verified_ids'] = $verified_ids;
        $out['dispatched'] = $dispatched;
        $out['landed'] = $out['verified'];
        $out['refused'] = $refused;
        $out['deduplicated'] = $deduplicated;
        $out['awaiting'] = $awaiting;
        $out['running'] = (bool) get_option('wps_ic_bulk_process');
        $out['ended'] = !$out['running'] && $dispatched + array_sum($refused) === $out['total'];
        $out['run_id'] = (string) $ledger['run_id'];
        $out['started'] = (int) ($ledger['started'] ?? 0);
        $out['at'] = time();
        return $out;
    }

    










    public static function completion()
    {
        $run = self::progress();
        if ($run === null) {
            return null;
        }
        $variants = 0;
        foreach ($run['verified_ids'] as $id) {
            foreach (wps_ic_image_variants::get($id) as $entry) {
                if (is_array($entry) && !empty($entry['size'])) {
                    $variants++;
                }
            }
        }
        return [
            'sent'         => $run['dispatched'],
            'landed'       => $run['landed'],
            'deduplicated' => $run['deduplicated'],
            'refused'      => $run['refused'],
            'awaiting'     => $run['awaiting'],
            'variants'     => $variants,
        ];
    }

    











    public static function source_state($id, $attached_file = null)
    {
        $id = (int) $id;
        if ($attached_file === null && ($id <= 0 || get_post_type($id) !== 'attachment')) {
            return 'not-attachment';
        }
        $paths = [];
        if ($attached_file !== null) {
            $file = (string) $attached_file;
            if ($file !== '' && !preg_match('#^(/|[A-Za-z]:[\\\\/])#', $file)) {
                $up = wp_upload_dir();
                $file = rtrim((string) ($up['basedir'] ?? ''), '/\\') . '/' . $file;
            }
            $paths[] = $file;
        } else {
            $paths[] = (string) get_attached_file($id);
        }
        foreach ($paths as $path) {
            if ($path !== '' && @is_file($path)) {
                return 'present';
            }
        }
        $original = function_exists('wp_get_original_image_path') ? (string) wp_get_original_image_path($id) : '';
        return ($original !== '' && @is_file($original)) ? 'present' : 'missing';
    }

    
    private static function scan()
    {
        global $wpdb;
        $mimes = function_exists('wpc_optimizable_mimes') ? (array) wpc_optimizable_mimes() : ['image/jpeg', 'image/png', 'image/gif'];
        $rows = $wpdb->get_results("
            SELECT p.ID AS id, p.post_mime_type AS mime, f.meta_value AS file,
                EXISTS (SELECT 1 FROM {$wpdb->postmeta} ex WHERE ex.post_id = p.ID AND ex.meta_key = 'wps_ic_exclude_live') AS excluded,
                EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID
                        AND (m.meta_key = 'ic_stats' OR (m.meta_key = 'ic_status' AND m.meta_value = 'compressed'))) AS marked,
                EXISTS (SELECT 1 FROM {$wpdb->postmeta} v WHERE v.post_id = p.ID AND v.meta_key = 'ic_local_variants') AS has_set
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} f ON f.post_id = p.ID AND f.meta_key = '_wp_attached_file'
            WHERE p.post_type = 'attachment' AND p.post_status <> 'trash' AND p.post_mime_type LIKE 'image/%'
            ORDER BY p.ID DESC
        ", ARRAY_A);

        $by_file = [];
        $compressed = 0;
        foreach ((array) $rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0 || !in_array((string) ($row['mime'] ?? ''), $mimes, true) || !empty($row['excluded'])) {
                continue;
            }
            $done = !empty($row['marked']) || (!empty($row['has_set']) && self::has_landed_variant($id));
            if ($done) {
                $compressed++;
            }
            $file = (string) ($row['file'] ?? '');
            $group = $file !== '' ? $file : '#' . $id;
            if (!isset($by_file[$group])) {
                $by_file[$group] = ['id' => $id, 'done' => $done, 'file' => $file];
            } else {
                $by_file[$group]['id'] = min($by_file[$group]['id'], $id);
                $by_file[$group]['done'] = $by_file[$group]['done'] || $done;
            }
        }
        $stamped = [];
        foreach ((array) $wpdb->get_results("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '" . self::MISSING_SINCE . "'", ARRAY_A) as $row) {
            $stamped[(int) ($row['post_id'] ?? 0)] = true;
        }
        $population = [];
        $missing_ids = [];
        foreach ($by_file as $g) {
            if ($g['done']) {
                continue;
            }
            $state = self::source_state($g['id'], $g['file']);
            self::seen_source($g['id'], $state, isset($stamped[$g['id']]));
            if ($state === 'missing') {
                $missing_ids[] = $g['id'];
            } else {
                $population[] = $g['id'];
            }
        }
        rsort($population);
        rsort($missing_ids);
        return ['population' => $population, 'compressed' => $compressed, 'missing' => count($missing_ids), 'missing_ids' => $missing_ids];
    }

    
    public static function missing_ids()
    {
        return self::scan()['missing_ids'];
    }

    






    public static function seen_source($id, $state, $stamped = null)
    {
        $id = (int) $id;
        if ($id <= 0 || ($state !== 'missing' && $state !== 'present')) {
            return;
        }
        $has = $stamped !== null ? (bool) $stamped : ((int) get_post_meta($id, self::MISSING_SINCE, true) > 0);
        if ($state === 'missing' && !$has) {
            update_post_meta($id, self::MISSING_SINCE, time());
        } elseif ($state === 'present' && $has) {
            delete_post_meta($id, self::MISSING_SINCE);
        }
    }

    







    public static function file_deleted($id, $file, $op)
    {
        $id = (int) $id;
        if ($id <= 0) {
            return;
        }
        $up = wp_upload_dir();
        $base = rtrim(str_replace('\\', '/', (string) ($up['basedir'] ?? '')), '/') . '/';
        $rel = str_replace('\\', '/', (string) $file);
        if ($base !== '/' && strpos($rel, $base) === 0) {
            $rel = substr($rel, strlen($base));
        }
        $log = get_post_meta($id, self::DELETED_LOG, true);
        $log = is_array($log) ? $log : [];
        $log[] = ['ts' => time(), 'file' => $rel, 'op' => (string) $op];
        update_post_meta($id, self::DELETED_LOG, array_slice($log, -20));
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('image-file-deleted', (string) $id, '', ['id' => $id, 'file' => $rel, 'op' => (string) $op]);
        }
    }

    private static function has_landed_variant($id)
    {
        foreach (wps_ic_image_variants::get($id) as $entry) {
            if (is_array($entry) && !empty($entry['size'])) {
                return true;
            }
        }
        return false;
    }
}

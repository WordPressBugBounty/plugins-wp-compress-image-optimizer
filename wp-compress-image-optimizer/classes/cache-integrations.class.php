<?php
//This file has to be self-contained, include everything used
include_once __DIR__ . '/../traits/url_key.php';
include_once __DIR__ . '/../defines.php';
if (is_file(__DIR__ . '/../addons/cache/wpc-shim.php')) {
    include_once __DIR__ . '/../addons/cache/wpc-shim.php';
}

class wps_ic_cache_integrations
{
    // Tracks what has been purged in the current request to avoid duplicate purges.
    private static $purged = ['all' => false, 'keys' => []];
    private static $variantIndex = null;

    public function __construct()
    {
    }


    public function purge_id($post_id, $critical = true)
    {
        $url = get_permalink($post_id);
        if (!$url) {
            return false;
        }

        $url_key_class = new wps_ic_url_key();
        $url_key = $url_key_class->setup($url);

        if ($critical) {
            self::invalidateCritical($url_key, 'integration-purge-post', 'wipe');
        }

        self::purgeAll($url_key, true);

        return true;
    }


    public function purge_url($url, $critical = true)
    {
        $url_key_class = new wps_ic_url_key();
        $url_key = $url_key_class->setup($url);

        if ($critical) {
            self::invalidateCritical($url_key, 'integration-purge-url', 'wipe');
        }

        self::purgeAll($url_key, true);

        return true;
    }


    public function purge_site($critical = true)
    {
        if (self::$purged['all']) {
            return true;
        }

        if ($critical) {
            self::invalidateCritical('all', 'integration-purge-site', 'wipe');
        }

        self::purgeAll(false, true);

        return true;
    }

    /**
     * Crit invalidation for the callers in this class and the ones that hold only an instance of
     * it. The rule and the modes are wpc_crit_invalidate()'s; this only resolves it when warm.php
     * is not loaded, in which case there is no crit pipeline to invalidate.
     */
    public static function invalidateCritical($scope, $reason, $mode)
    {
        if (!function_exists('wpc_crit_invalidate')) {
            return 0;
        }
        return wpc_crit_invalidate($scope, $reason, $mode);
    }

    public static function purgePreloads()
    {
        delete_option('wps_ic_preloadsMobile');
        delete_option('wps_ic_preloads');
    }

    public function remove_key($path = 'remove_key')
    {
        if (function_exists('wpc_record_key_removal')) {
            wpc_record_key_removal($path);
        }
        $options = get_option(WPS_IC_OPTIONS);

        delete_transient('wpc_test_running');
        delete_transient('wpc_initial_test');
        delete_option('wpsShowAdvanced');

        $options['api_key'] = '';
        $options['response_key'] = '';
        $options['orp'] = '';
        $options['regExUrl'] = '';
        $options['regexpDirectories'] = '';

        update_option(WPS_IC_OPTIONS, $options);


        // The next connect provisions this key's zone, whatever the database held.
        wpc_v2_identity_clear();

        self::purgeCombinedFiles(false);
        self::purgeAll(false, true);
        return true;
    }

    public static function purgeCombinedFiles($url_key = false)
    {
        try {
            if (function_exists('wpc_save_is_crit_enable_only') && wpc_save_is_crit_enable_only()) { return true; }
        } catch (\Throwable $e) {
        }
        if ($url_key === '') {
            return;
        }
        $cache_dir = WPS_IC_COMBINE;

        if (wpc_settings_save_active()) {
            if (!wpc_settings_save_keep_bundles()) {
                if (function_exists('wpc_cache_p1_on') && wpc_cache_p1_on()) {
                    update_option('wpc_combine_stale_epoch', time(), false);
                    wpc_settings_save_queue('combined-gc');
                } elseif (!wpc_cache_retire_entries($cache_dir . ($url_key ?: ''), [], true, true)) {
                    wpc_settings_save_purge_failed('integration');
                    return false;
                }
            }
        } elseif (!$url_key) {
            if (function_exists('wpc_cache_p1_on') && wpc_cache_p1_on()) {
                if (!wpc_settings_save_keep_bundles()) {
                    self::removeFilesOlderThan($cache_dir, 48 * HOUR_IN_SECONDS);
                }
                update_option('wpc_combine_stale_epoch', time(), false);
            } elseif (!wpc_settings_save_keep_bundles()) {
                self::removeDirectory($cache_dir);
            }
            // The parked-CSS bundles under critical/combined/ are not deleted here: every
            // site-wide caller sits beside a purge that may be serve-stale, and a stale copy
            // links them. wpc_delete_combined_bundles() owns that delete (defines.php).
        } elseif (!wpc_settings_save_keep_bundles()) {
            self::removeDirectory($cache_dir . $url_key);
        }

        $oldOptions = $options = get_option(WPS_IC_OPTIONS);

        if (class_exists('wps_ic_asset_version')) { wps_ic_asset_version::reset(); }

        if (!class_exists('wps_ic_log') && defined('WPS_IC_DIR')) {
            @include_once WPS_IC_DIR . 'classes/log.class.php';
        }
        // Logging must never fatal a purge (customer receipt: deactivate-path E_ERROR).
        if (class_exists('wps_ic_log')) {
            $log = new wps_ic_log();
            $log->logCachePurging($oldOptions, $options, 'purgeCombinedFiles');
        }

        update_option(WPS_IC_OPTIONS, $options);
        return true;
    }

    public static function removeDirectory($path)
    {
        wpc_fs_remove_tree($path);
    }

    public static function runLegacyDatedCopyMigration()
    {
        $root = rtrim(WPS_IC_CACHE, '/');
        if (get_option('wpc_dated_copy_files')) {
            return;
        }
        if (!@is_dir($root) && !@file_exists($root)) {
            update_option('wpc_dated_copy_files', 1, false);
            return;
        }
        $state = $root . '/wpc-flags/legacy-dated-copies';
        if (!@is_dir(dirname($state))) {
            @mkdir(dirname($state), 0777, true);
        }
        $claim = @fopen($state . '.lock', 'c');
        if ($claim === false) {
            return;
        }
        if (!@flock($claim, LOCK_EX | LOCK_NB)) {
            fclose($claim);
            return;
        }
        try {
            $saved = json_decode((string) @file_get_contents($state), true);
            if (($saved['done'] ?? false) || get_option('wpc_dated_copy_files')) {
                update_option('wpc_dated_copy_files', 1, false);
                return;
            }
            if (!wp_next_scheduled('wpc_purge_legacy_dated_copies')) {
                wp_schedule_single_event(time() + 60, 'wpc_purge_legacy_dated_copies');
            }
            $cursor = is_array($saved['cursor'] ?? null) ? $saved['cursor'] : [];
            $done = self::purgeLegacyDatedCopies($cursor);
            $next = $state . '.next';
            if (wpc_fs_put($next, json_encode(['cursor' => $cursor, 'done' => $done])) !== false && @rename($next, $state) && $done) {
                update_option('wpc_dated_copy_files', 1, false);
                wp_clear_scheduled_hook('wpc_purge_legacy_dated_copies');
            }
        } finally {
            fclose($claim);
        }
    }

    public static function purgeLegacyDatedCopies(array &$cursor = [])
    {
        $root = rtrim(WPS_IC_CACHE, '/');
        if (!@is_dir($root)) {
            return !@file_exists($root);
        }
        $deadline = microtime(true) + 0.2;
        $remaining = 1000;
        if ($cursor === []) {
            $cursor[] = ['', 0, '', false];
        }
        $dirs = [];
        while ($cursor !== [] && $remaining > 0 && microtime(true) < $deadline) {
            $level = count($cursor) - 1;
            [$relative, $offset, $anchor, $retire] = $cursor[$level];
            $dir = $relative === '' ? $root : $root . '/' . $relative;
            try {
                if (!isset($dirs[$level])) {
                    if ($relative !== '' && wpc_fs_link_below($root, $dir)) {
                        array_pop($cursor);
                        continue;
                    }
                    $dirs[$level] = new DirectoryIterator($dir);
                    if ($offset > 0) {
                        try {
                            $dirs[$level]->seek($offset - 1);
                        } catch (\OutOfBoundsException $e) {
                        }
                        if ($dirs[$level]->valid() && $dirs[$level]->getFilename() === $anchor) {
                            $dirs[$level]->next();
                        } else {
                            $dirs[$level]->rewind();
                            $cursor[$level][1] = 0;
                            $cursor[$level][2] = '';
                        }
                    }
                }
            } catch (\UnexpectedValueException $e) {
                if (@file_exists($dir)) {
                    return false;
                }
                array_pop($cursor);
                continue;
            }

            $entries = $dirs[$level];
            if (!$entries->valid()) {
                unset($dirs[$level]);
                if ($retire && !@rmdir($dir) && @is_dir($dir)) {
                    $cursor[$level] = [$relative, 0, '', true];
                    return false;
                }
                array_pop($cursor);
                if ($level > 0) {
                    if (!$retire) {
                        ++$cursor[$level - 1][1];
                        $cursor[$level - 1][2] = basename($relative);
                    }
                    if (isset($dirs[$level - 1])) {
                        $dirs[$level - 1]->next();
                    }
                }
                continue;
            }
            --$remaining;
            $name = $entries->getFilename();
            $path = $entries->getPathname();
            $keep = true;
            if (!$entries->isDot() && ($level > 0 || !in_array($name, ['css', 'js', 'wpc-flags'], true))) {
                $slot = preg_match('/^wpc-preload-[a-f0-9]{24}-[01]$/D', $name) === 1;
                $copy = preg_match('/^(?:[a-z0-9_-]+_)?(?:index|stale)\.html(?:_gzip)?(?:\.tmp\.[0-9]+\.[a-f0-9]{8}\.link)?$/D', $name) === 1;
                $stat = @lstat($path);
                $type = $stat === false ? 0 : $stat['mode'] & 0170000;
                if ($type === 0040000) {
                    $cursor[] = [($relative === '' ? '' : $relative . '/') . $name, 0, '', $retire || $slot];
                    continue;
                }
                $keep = $type !== 0;
                if ($keep && ($retire || ($type === 0120000 && ($slot || $copy)))) {
                    $removed = $type === 0120000 ? wpc_fs_remove_link($path) : @unlink($path);
                    if (!$removed && @lstat($path) !== false) {
                        return false;
                    }
                    $keep = false;
                }
            }
            if ($keep) {
                ++$cursor[$level][1];
                $cursor[$level][2] = $name;
            }
            $entries->next();
        }
        return $cursor === [];
    }

    /**
     * Removes the files under $path that were last written more than $seconds ago, and the folders
     * that are left empty; newer files stay. A link is not followed. Bounded: 5 s and 20000 entries
     * a call, the rest waits for the next one. Answers how many files it removed.
     */
    public static function removeFilesOlderThan($path, $seconds)
    {
        $path = rtrim((string) $path, '/');
        if ($path === '' || !@is_dir($path) || @is_link($path)) {
            return 0;
        }
        $limit = time() - max(0, (int) $seconds);
        $deadline = microtime(true) + 5.0;
        $seen = 0;
        $removed = 0;
        $walk = function ($dir) use (&$walk, $limit, $deadline, &$seen, &$removed) {
            foreach ((array) @scandir($dir) as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                if (++$seen > 20000 || microtime(true) > $deadline) {
                    return;
                }
                $item = $dir . '/' . $name;
                if (@is_link($item)) {
                    continue;
                }
                if (@is_dir($item)) {
                    $walk($item);
                    @rmdir($item);
                } elseif ((int) @filemtime($item) < $limit && @unlink($item)) {
                    $removed++;
                }
            }
        };
        $walk($path);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('combine-aged-removed', '', '', ['removed' => $removed, 'hours' => (int) ($seconds / 3600)]);
        }
        return $removed;
    }


    public static function removeDirectoryExcept($path, $except = [])
    {
        $path = rtrim($path, '/');
        $except = array_map('strval', (array) $except);
        $files = wpc_glob($path . '/*');
        if (!empty($files)) {
            foreach ($files as $file) {
                if (in_array(basename($file), $except, true)) {
                    continue;
                }
                is_dir($file) ? wpc_fs_remove_tree($file, true) : @unlink($file);
            }
        }
    }

    public static function purgeAll($url_key = false, $varnish = false, $critSave = false, $purgeJS = true, $forcePurge = false, $preserve_assets = false, $purge_mode = null)
    {
        if ($url_key === '') {
            return;
        }
        // Deduplicate: skip if this url_key (or full site) was already purged in this request
        if ($url_key === false) {
            if (self::$purged['all'] && $purge_mode !== 'render-flip') {
                return;
            }
        } else {
            if ($purge_mode !== 'render-flip' && (self::$purged['all'] || isset(self::$purged['keys'][$url_key]))) {
                return;
            }
        }

        if (!$forcePurge && !$critSave) {
            $settings = get_option(WPS_IC_SETTINGS);
            if (empty($settings['cache']['advanced']) ||
                $settings['cache']['advanced'] == '0' ||
                empty($settings['cache']['purge-hooks']) ||
                $settings['cache']['purge-hooks'] == '0' ||
                (!empty($settings['developer_mode']) && $settings['developer_mode'] == '1')) {

                return;
            }
        }

        if ($url_key === false) {
            self::$purged['all'] = true;
        } else {
            self::$purged['keys'][$url_key] = true;
        }

        // Allow integrations to modify parameters
        $url_key = apply_filters('wps_ic_purge_all_url_key', $url_key, $critSave); //If set to false purge all cache
        $varnish = apply_filters('wps_ic_purge_all_varnish', $varnish, $url_key); //Allow enabling/disabling varnish purge
        $purgeJS = apply_filters('wps_ic_purge_all_purge_js', $purgeJS);

        // Change CSS Hash
        $oldOptions = $options = get_option(WPS_IC_OPTIONS);

        if (class_exists('wps_ic_asset_version')) { wps_ic_asset_version::reset(); }

        if (!class_exists('wps_ic_log') && defined('WPS_IC_DIR')) {
            @include_once WPS_IC_DIR . 'classes/log.class.php';
        }
        if (class_exists('wps_ic_log')) {
            $log = new wps_ic_log();
            $log->logCachePurging($oldOptions, $options, 'purgeAll');
        }

        update_option(WPS_IC_OPTIONS, $options);

        // Purge internal cache files (preserve content-addressed optimized CSS/JS on plugin update)
        if (self::purgeCacheFiles($url_key, $preserve_assets, $purge_mode) === false) {
            if ($url_key === false) {
                self::$purged['all'] = false;
            } else {
                unset(self::$purged['keys'][$url_key]);
            }
            return false;
        }

        // Action hook for all integrations to clear their cache
        wpc_purge_foreign_caches($url_key, 'integrations');

        if (wpc_settings_save_active()) {
            return wpc_settings_save_queue('integration-purge', [$url_key, $varnish, $critSave, $purgeJS]);
        }
        self::finishPurge($url_key, $varnish, $critSave, $purgeJS);
    }

    public static function finishPurge($url_key, $varnish, $critSave, $purgeJS, $confirmed = false)
    {
        // v7.22.16 — WP ENGINE IS A CACHE LAYER TOO. sproduce.com: plugin updated to 7.22.14,
        // origin rendering crit + measured lane, yet PSI (and every visitor) got the 7.21.28
        // copy for a day — WPE's page cache (x-cacheable: YES:86400) and the edge in front of
        // it never heard our update/land/purge-all. The settings-save path already flushes
        // WpeCommon; purgeAll never did. Site-wide: varnish + memcached (+cdn) flush, throttled
        // 60s so a purge storm cannot hammer the platform API. Per-URL: WPE's own post purge
        // when the key resolves to a post (WPE purges on post save itself, so a miss is safe).
        $ok = self::wpc_purge_wp_engine($url_key, $confirmed);

        if ($varnish) {
            $ok = self::purgeVarnish(0, ($url_key === false), '', $confirmed) && $ok;
        }

        // Final action hook after all purges
        if ($ok || !$confirmed) {
            do_action('wps_ic_purge_all_complete', $url_key, $varnish, $critSave, $purgeJS);
        }
        return $ok;
    }

    public static function wpc_purge_wp_engine($url_key = false, $confirmed = false)
    {
        try {
            if (!class_exists('WpeCommon') || !apply_filters('wpc_purge_wpe', true)) {
                return true;
            }
            if ($url_key === false) {
                if (!$confirmed && function_exists('get_transient') && get_transient('wpc_wpe_flush116')) {
                    return true;
                }
                $ok = true;
                foreach (['purge_memcached', 'purge_varnish_cache', 'clear_cdn_cache'] as $method) {
                    if (method_exists('WpeCommon', $method)) {
                        $result = WpeCommon::$method();
                        $ok = wpc_settings_save_operation_ok($result) && $ok;
                    }
                }
                if ($ok && function_exists('set_transient')) { set_transient('wpc_wpe_flush116', 1, 60); }
                if ($ok && function_exists('wpc_cache_first_log')) { wpc_cache_first_log('wpe-purge', 'all', '', []); }
                return $ok;
            }
            $pid = 0;
            if (class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'getUrlFromKey') && function_exists('url_to_postid')) {
                $u = (string) wps_ic_url_key::getUrlFromKey((string) $url_key);
                if ($u !== '') { $pid = (int) url_to_postid($u); }
                if ($pid === 0 && function_exists('home_url') && function_exists('get_option')
                    && rtrim($u, '/') === rtrim((string) home_url('/'), '/')) {
                    $pid = (int) get_option('page_on_front');
                }
            }
            if ($pid > 0 && method_exists('WpeCommon', 'purge_varnish_cache')) {
                if (!wpc_settings_save_operation_ok(WpeCommon::purge_varnish_cache($pid))) {
                    return false;
                }
                if (function_exists('wpc_cache_first_log')) { wpc_cache_first_log('wpe-purge', (string) $url_key, '', ['pid' => $pid]); }
            }
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Deletes crit files; it is not an invalidation. A removal goes through wpc_crit_invalidate()
     * in 'wipe' mode, which raises the removal epoch before it calls this.
     */
    public static function purgeCriticalFiles($url_key = false)
    {
        if ($url_key === '') {
            return false;
        }

        if (function_exists('wpc_cache_first_log')) {
            $wpc_tw_via = [];
            foreach (array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 9), 1, 7) as $wpc_tw_f) {
                $wpc_tw_via[] = (isset($wpc_tw_f['class']) ? $wpc_tw_f['class'] . '::' : '') . ($wpc_tw_f['function'] ?? '?');
            }
            wpc_cache_first_log('crit-wipe', $url_key ? (string) $url_key : 'all', '', [
                'hook' => function_exists('current_action') ? (string) current_action() : '',
                'via'  => implode('<', $wpc_tw_via),
            ]);
        }
        $cache_dir = WPS_IC_CRITICAL;

        if (!$url_key) {
            self::wipeCriticalPreservingStores($cache_dir);


            if (function_exists('wpc_land_cooldown_clear')) { wpc_land_cooldown_clear('all'); }
        } else {
            self::removeFiles($cache_dir . $url_key);
            if (function_exists('wpc_land_cooldown_clear')) { wpc_land_cooldown_clear((string) $url_key); }
        }


        try {
            if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')) {
                $repull_key = $url_key ? (string) $url_key : '';
                if ($repull_key === '' && class_exists('wps_ic_url_key') && function_exists('home_url')) {
                    $repull_key = ltrim((string) (new wps_ic_url_key())->setup(home_url('/')), '/');
                }
                if ($repull_key !== '' && !wp_next_scheduled('wpc_lcp_repull', [$repull_key, 1])) {
                    wpc_pl_sched(time() + 60, 'wpc_lcp_repull', [$repull_key, 1]);
                }
            }
        } catch (\Throwable $e) {
        }
        return true;
    }


    public static function wipeCriticalPreservingStores($dir)
    {
        $dir  = rtrim((string) $dir, '/');
        // combined/ holds the parked-CSS bundles the stored page copies link. A crit wipe runs
        // beside a purge that may keep those copies to serve stale (the nuclear Purge Critical,
        // removeCriticalFiles('all') on a menu or theme save), so it is not the call that may
        // delete them; wpc_delete_combined_bundles() is (defines.php).
        $keep = (array) apply_filters('wpc_crit_wipe_preserve', ['used-css', 'inv2', '.kicklocks', 'sidecar', 'combined']);
        if (empty($keep)) {
            self::removeDirectory($dir);
            return;
        }
        $items = @scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $it) {
            if ($it === '.' || $it === '..' || in_array($it, $keep, true)) {
                continue;
            }
            $p = $dir . '/' . $it;
            if (@is_link($p) && is_dir($p)) {
                continue;
            }
            if (is_dir($p)) {
                // Page dirs are emptied via the keep-list, NOT deleted: tpl.txt/url.txt are
                // PAGE IDENTITY, and the purge-all wholesale delete was the true tpl_key
                // regression (post-purge redispatch read an empty tpl → dispatched keyless →
                // service echoed None → used-css store never marked done → refetch churn).
                self::removeFiles($p);
                foreach ((array) @glob($p . '/*', GLOB_ONLYDIR) as $wpc_s1) {
                    if (@is_link($wpc_s1)) {
                        continue;
                    }
                    self::removeFiles($wpc_s1);
                    foreach ((array) @glob($wpc_s1 . '/*', GLOB_ONLYDIR) as $wpc_s2) {
                        self::removeFiles($wpc_s2);
                    }
                }
            } else {
                @unlink($p);
            }
        }
    }

    /**
     * Deletes the files directly in $path except the page's identity files; directories, and
     * what is under them, stay. A symbolic link in $path is removed itself (a link to a
     * directory stays, like a directory); $path itself a link is left alone and nothing is
     * deleted through it.
     */
    public static function removeFiles($path)
    {
        $keep = (array) apply_filters('wpc_crit_purge_preserve', ['tpl.txt', 'url.txt', 'used_tpl.txt', 'page.html_gzip', 'page_mobile.html_gzip', 'page_dropped.txt', 'page_mobile_dropped.txt',
            'page.html_gzip.css_lanes.json', 'page_mobile.html_gzip.css_lanes.json', 'page.html_gzip.lock', 'page_mobile.html_gzip.lock']);
        $path = rtrim($path, '/');
        if (@is_link($path)) {
            return;
        }
        $files = wpc_glob($path . '/*');
        if (!empty($files)) {
            foreach ($files as $file) {
                if (!is_file($file) || in_array(basename($file), $keep, true)) {
                    continue;
                }
                // The park record keeps the page's removal epoch through every wipe.
                if (basename($file) === 'gen_fails.json' && function_exists('wpc_crit_park_reset')) {
                    wpc_crit_park_reset($path);
                    continue;
                }
                unlink($file);
            }
        }
    }

    // TODO: Maybe it will cause errors with non SSL sites?

    public static function purgeBreeze()
    {
        do_action('breeze_clear_all_cache');

        if (defined('BREEZE_VERSION')) {
            wpc_fs_remove_tree(breeze_get_cache_base_path(is_network_admin(), true), true);

            if (function_exists('wp_cache_flush')) {
                if (function_exists('wpc_object_cache_flush')) { wpc_object_cache_flush('breeze'); } else { @wp_cache_flush(); }
            }
        }
    }

    public static function purgeCacheFiles($url_key = false, $preserve_assets = false, $purge_mode = null)
    {
        if ($url_key === '') {
            return false;
        }
        $cache_dir = WPS_IC_CACHE;

        if (!$url_key) {
            $is_soft = function_exists('wpc_purge_is_soft') && wpc_purge_is_soft($purge_mode);
            // Ask the coalescer before logging, so a purge folded into another one's window is
            // receipted once, as purge-local-all-coalesced, not also as a hard purge-local-all.
            if (!$is_soft && $purge_mode !== 'render-flip' && function_exists('wpc_purge_all_should_coalesce') && wpc_purge_all_should_coalesce()) {
                return true;
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('purge-local-all', '', '', [
                    'src' => (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'wpc_purge_src')) ? 'purgeCacheFiles<' . wps_ic_cache::wpc_purge_src() : 'purgeCacheFiles',
                    'mode' => $is_soft ? 'stale' : 'hard',
                ]);
            }
            if ($is_soft) {
                wpc_mark_site_stale();
                if (class_exists('wps_cacheHtml') && method_exists('wps_cacheHtml', 'wpc_stale_walk_after_response')) {
                    wps_cacheHtml::wpc_stale_walk_after_response();
                }
                return true;
            }
            $keep = array_merge(['css', 'js', 'wpc-cflog.php'], wpc_flag_entries());
            if (wpc_settings_save_active()) {
                if (!wpc_cache_retire_entries($cache_dir, $keep)) {
                    wpc_settings_save_purge_failed('integration');
                    return false;
                }
            } else {
                self::removeDirectoryExcept($cache_dir, $keep);
            }
            if (function_exists('wpc_stale_hard_purge_done')) {
                return wpc_stale_hard_purge_done() !== false;
            }
        } else {
            $mirror_url = '';
            if (class_exists('wps_ic_url_key') && class_exists('wps_cacheHtml') && method_exists('wps_cacheHtml', 'removeStaticMirror')) {
                $mirror_url = wps_ic_url_key::sanitizeSameHostUrl((string) wps_ic_url_key::getUrlFromKey((string) $url_key));
            }
            self::removeFiles($cache_dir . $url_key);
            self::purgeVariantFolders($url_key);
            if ($mirror_url !== '') {
                wps_cacheHtml::removeStaticMirror($mirror_url);
            }
        }

        return true;
    }

    /**
     * The page's logged-in variants (<32 hex>/<key>, <32 hex>/<key><separator>...) and cookie
     * variants (<key><separator>...); the separator is in no page key, so a sibling page is never
     * matched. One walk of the cache root and of each signed-in folder keeps the names that hold
     * the separator and the list of signed-in folders, for a second after the walk ends plus the
     * time the walk took, five seconds at most (variantIndexForget() drops it); <32 hex>/<key> is
     * asked of the disk per call, so what is kept does not grow with the pages each visitor has.
     */
    public static function variantFolders($url_key)
    {
        $url_key = (string) $url_key;
        if ($url_key === '' || $url_key === '.' || $url_key === '..' || strpos($url_key, '/') !== false || strpos($url_key, "\0") !== false) {
            return [];
        }
        $cache_dir = WPS_IC_CACHE;
        $index = self::variantIndex($cache_dir);
        $variant_dirs = [];
        foreach ((isset($index['root'][$url_key]) ? $index['root'][$url_key] : []) as $name) {
            $variant_dirs[] = $cache_dir . $name;
        }
        foreach ($index['users'] as $user_folder) {
            if (@is_dir($cache_dir . $user_folder . '/' . $url_key)) {
                $variant_dirs[] = $cache_dir . $user_folder . '/' . $url_key;
            }
        }
        foreach ((isset($index['nested'][$url_key]) ? $index['nested'][$url_key] : []) as $name) {
            $variant_dirs[] = $cache_dir . $name;
        }
        return array_values(array_filter($variant_dirs, function ($variant_dir) use ($cache_dir) {
            return @is_dir($variant_dir) && !wpc_fs_link_below($cache_dir, $variant_dir);
        }));
    }

    /**
     * Drops the kept listing of the cache root and the signed-in folders (variantFolders()).
     */
    public static function variantIndexForget()
    {
        self::$variantIndex = null;
    }

    private static function variantIndex($cache_dir)
    {
        $now = microtime(true);
        if (self::$variantIndex !== null && self::$variantIndex['dir'] === $cache_dir && $now >= self::$variantIndex['at'] && $now - self::$variantIndex['at'] < self::$variantIndex['life']) {
            return self::$variantIndex;
        }
        $separator = wps_ic_url_key::variantSeparator();
        $root = [];
        $users = [];
        $nested = [];
        foreach (self::variantNames($cache_dir) as $name) {
            $at = strpos($name, $separator);
            if ($at !== false && $at > 0) {
                $root[substr($name, 0, $at)][] = $name;
            } elseif (strlen($name) === 32 && preg_match('/^[a-f0-9]{32}$/', $name) === 1 && @is_dir($cache_dir . $name) && !@is_link($cache_dir . $name)) {
                $users[] = $name;
            }
        }
        foreach ($users as $user_folder) {
            foreach (self::variantNames($cache_dir . $user_folder, $separator) as $name) {
                $at = strpos($name, $separator);
                if ($at > 0) {
                    $nested[substr($name, 0, $at)][] = $user_folder . '/' . $name;
                }
            }
        }
        $done = microtime(true);
        self::$variantIndex = ['dir' => $cache_dir, 'at' => $done, 'life' => min(5.0, 1.0 + max(0.0, $done - $now)), 'root' => $root, 'users' => $users, 'nested' => $nested];
        return self::$variantIndex;
    }

    private static function variantNames($dir, $holding = '')
    {
        $names = [];
        $handle = @opendir($dir);
        if (!$handle) {
            return $names;
        }
        while (($name = readdir($handle)) !== false) {
            $name = (string) $name;
            if ($name === '' || $name[0] === '.' || ($holding !== '' && strpos($name, $holding) === false)) {
                continue;
            }
            $names[] = $name;
        }
        closedir($handle);
        return $names;
    }

    public static function purgeVariantFolders($url_key)
    {
        foreach (self::variantFolders($url_key) as $variant_dir) {
            self::removeFiles($variant_dir);
        }
    }

    public static function staleMarkVariantFolders($url_key)
    {
        $marked = 0;
        if (!class_exists('wps_cacheHtml') || !method_exists('wps_cacheHtml', 'wpc_stale_mark_page_dir')) {
            return $marked;
        }
        foreach (self::variantFolders($url_key) as $variant_dir) {
            $marked += wps_cacheHtml::wpc_stale_mark_page_dir($variant_dir);
        }
        return $marked;
    }

    public static function wpc_purgeCF($return = false)
    {
        return false; // dead lane — never wired (audit-confirmed); heavy body skipped

        $cfSettings = get_option(WPS_IC_CF);

        if (!empty($cfSettings)) {
            $zone = $cfSettings['zone'];
            $cfapi = new WPC_CloudflareAPI($cfSettings['token']);
            if ($cfapi) {
                $cfapi->purgeCache($zone);
                sleep(3);
            }
        }

        if ($return) {
            return true;
        }

        wp_send_json_success();
    }

    public static function purgeVarnish($post_id = 0, $full_site = false, $url = '', $confirmed = false)
    {
        global $wpdb, $current_blog;


        if (!empty($url) && is_string($url)) {
            $parseUrl = parse_url($url);
        } elseif ($post_id != 0) {
            $parseUrl = parse_url(get_permalink($post_id));
        } else {
            $parseUrl = parse_url(site_url());
        }

        if (empty($parseUrl['path'])) {
            $parseUrl['path'] = '/';
        }

        if (empty($parseUrl['host'])) {
            return false;
        }

        $x_purge_method = 'default';
        $regex = '';


        if ($full_site) {
            $x_purge_method = 'regex';
            $regex = '.*';
        }


        // Filter the HTTP protocol (scheme) for Varnish purge
        $scheme = apply_filters('wps_ic_varnish_purge_scheme', isset($parseUrl['scheme']) ? $parseUrl['scheme'] : 'http');

        //Filter the Varnish purge method
        $x_purge_method = apply_filters('wps_ic_varnish_purge_method', $x_purge_method);

        //Filter the regex pattern for Varnish purge
        $regex = apply_filters('wps_ic_varnish_purge_regex', $regex);

        //Filter the headers to send with the Varnish purge request
        $headers = apply_filters(
            'wps_ic_varnish_purge_headers',
            [
                'host'           => apply_filters('wps_ic_varnish_purge_request_host', $parseUrl['host']),
                'X-Purge-Method' => $x_purge_method
            ]
        );
        //Filter the arguments passed to the Varnish purge request
        $args = apply_filters(
            'wps_ic_varnish_purge_request_args',
            [
                'method'      => 'PURGE',
                'blocking'    => false,
                'redirection' => 0,
                'headers'     => $headers,
            ]
        );
        if ($confirmed) {
            $args['blocking'] = true;
            $args['timeout'] = $args['timeout'] ?? 5;
        }


        $varnish_ips = apply_filters('wps_ic_varnish_ips', []);

        // If no IPs specified, use empty string to use the host
        if (empty($varnish_ips)) {
            $varnish_ips = [''];
        } elseif (is_string($varnish_ips)) {
            $varnish_ips = (array) $varnish_ips;
        }


        // Rule: a PURGE goes out only when a Varnish is known to be in front of this site; see
        // varnishInFront(). Observed failure (staging, 2026-09-27): with no Varnish in front, every
        // purge sent `PURGE /.*` to the site's host and to 127.0.0.1, both reached the plugin's own
        // advanced-cache drop-in, which answered each with a stored copy and wrote
        // `nonget-refused {what: hit-kick|rewarm, method: PURGE}`, 9 times in 4 minutes.
        $varnishReason = self::varnishInFront($varnish_ips);
        if ($varnishReason === '') {
            if (function_exists('wpc_belt_receipt')) {
                wpc_belt_receipt('varnish-purge-skipped', ['why' => 'no-varnish', 'full' => $full_site ? 1 : 0], true, '');
            }
            return $confirmed;
        }

        // Loopback fallback, but never blindly. Three receipted problems with appending a bare
        // 127.0.0.1 (busy: `worst: https://127.0.0.1/.* 5002ms`, 9 calls / 9520ms in one request):
        //  1. the check was an EXACT match, so a host integration that already declares
        //     127.0.0.1:8080 (Cloudways) did not match and a SECOND, wrong entry was added;
        //  2. $args carries no 'timeout', so WP's 5s default applies — and 'blocking' => false
        //     does not help because cURL still blocks through connect. TLS to loopback :443 with
        //     no listener therefore costs the full 5s, on every purge;
        //  3. the failure was never remembered, so each purge paid it again.
        $wpc_lb_has = false;
        foreach ($varnish_ips as $wpc_lb_ip) {
            if (is_string($wpc_lb_ip) && strpos($wpc_lb_ip, '127.0.0.1') !== false) {
                $wpc_lb_has = true;
                break;
            }
        }
        $wpc_lb_dead = function_exists('get_transient') ? (bool) get_transient('wpc_varnish_lb_dead') : false;
        $optional_loopback = !$wpc_lb_has && !$wpc_lb_dead && apply_filters('wpc_varnish_loopback_fallback', true);
        if ($optional_loopback) {
            $varnish_ips[] = '127.0.0.1';
        }

        // Send purge request to each Varnish IP
        $ok = true;
        foreach ($varnish_ips as $ip) {
            $host = !empty($ip) ? $ip : $parseUrl['host'];
            $purge_url_main = $scheme . '://' . $host . $parseUrl['path'];

            /**
             * Filter the final purge URL
             * @param string $purge_url_full Full URL with regex pattern
             * @param string $purge_url_main Main purge URL without additions
             * @param string $regex          Regex string
             */
            $purge_url = apply_filters(
                'wps_ic_varnish_purge_url',
                $purge_url_main . $regex,
                $purge_url_main,
                $regex
            );

            $ipArgs = $args;
            $wpc_is_lb = (is_string($ip) && strpos($ip, '127.0.0.1') !== false);
            if ($wpc_is_lb) {
                // TLS to the loopback IP can never match the site cert — the Host header (set
                // above) is what routes it inside nginx/Varnish.
                $ipArgs['sslverify'] = false;
                // A Varnish on localhost answers in single-digit ms. Anything slower means nothing
                // is listening, so cap the wait instead of inheriting WP's 5s default.
                $ipArgs['timeout'] = max(1, (int) apply_filters('wpc_varnish_loopback_timeout', 2));
            }

            try {
                $wpc_lb_t0 = microtime(true);
                $wpc_pr = wp_remote_request($purge_url, $ipArgs);
                if ($confirmed && !($optional_loopback && $ip === '127.0.0.1') && !wpc_settings_save_http_ok($wpc_pr)) {
                    $ok = false;
                }
                // Remember a dead loopback so the next purge does not pay for it again. Only the
                // auto-appended bare IP is ever written off — a user-configured host stays.
                if ($wpc_is_lb && $ip === '127.0.0.1' && function_exists('set_transient')
                    && (is_wp_error($wpc_pr) || (microtime(true) - $wpc_lb_t0) > 1.5)) {
                    set_transient('wpc_varnish_lb_dead', 1,
                        (int) apply_filters('wpc_varnish_lb_dead_ttl', 1800));
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('varnish-loopback-dead', '', '', [
                            'ms'  => (int) round((microtime(true) - $wpc_lb_t0) * 1000),
                            'ttl' => (int) apply_filters('wpc_varnish_lb_dead_ttl', 1800),
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                if ($confirmed && !($optional_loopback && $ip === '127.0.0.1')) {
                    $ok = false;
                }
            }
        }

        return $ok;
    }


    /**
     * Why this site is known to have a Varnish in front of it, or '' when it is not known:
     * 'configured' when a host integration or the site's own code named the Varnish addresses
     * (the wps_ic_varnish_ips filter: Cloudways when its Varnish is on, DreamPress, Flywheel,
     * o2switch, WP Serveur), 'seen' when a request through a Varnish reached this site in the last
     * 30 days (observeVarnishFront(): Varnish adds X-Varnish, and usually Via, to every request it
     * passes to the origin). The filter wpc_varnish_in_front answers for a site neither covers.
     */
    public static function varnishInFront($varnishIps)
    {
        $reason = '';
        foreach ((array) $varnishIps as $varnishIp) {
            if (is_string($varnishIp) && trim($varnishIp) !== '') {
                $reason = 'configured';
                break;
            }
        }
        if ($reason === '') {
            $seenAt = function_exists('get_option') ? (int) get_option('wpc_varnish_seen', 0) : 0;
            if ($seenAt > 0 && time() - $seenAt < 30 * DAY_IN_SECONDS) {
                $reason = 'seen';
            }
        }
        return function_exists('apply_filters') ? (string) apply_filters('wpc_varnish_in_front', $reason) : $reason;
    }

    /**
     * Records that a request reached this site through a Varnish (the X-Varnish request header, or
     * a Via header naming varnish). Written at most once a day, so the verdict costs one option
     * read per request and no write while it is current.
     */
    public static function observeVarnishFront()
    {
        $via = isset($_SERVER['HTTP_VIA']) ? strtolower((string) $_SERVER['HTTP_VIA']) : '';
        if (empty($_SERVER['HTTP_X_VARNISH']) && strpos($via, 'varnish') === false) {
            return;
        }
        if (time() - (int) get_option('wpc_varnish_seen', 0) < DAY_IN_SECONDS) {
            return;
        }
        update_option('wpc_varnish_seen', time(), false);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('varnish-seen', '', '', ['via' => substr($via, 0, 60), 'xv' => empty($_SERVER['HTTP_X_VARNISH']) ? 0 : 1]);
        }
    }

    private static $purgedUrls = [];


    /** Whether the service turned the retire of a page's own copies when it becomes excluded off for this site (policy.off_exclude_retires_copy). The one reader. */
    public static function excludeRetireOff()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_exclude_retires_copy') === 1;
    }

    /** Whether the post is live: a draft, pending or private post owns no static-mirror folder. */
    public static function postIsPublished($post_id)
    {
        if ($post_id === 'home') {
            return true;
        }
        $post = function_exists('get_post') ? get_post($post_id) : null;
        return is_object($post) && isset($post->post_status) && $post->post_status === 'publish';
    }

    /** The page that has just become excluded loses its own copies in every local layer and its edge copy is queued; no other page is touched. $visitor: a render's own request, which removes only this plugin's copies and queues the edge purge, runs no other plugin's purge, and, with no $url, no static-mirror folder (the key is a query page's own). An unpublished page, or an address with a query, owns no mirror folder: only its store copies under its own key go. */
    public static function retireExcludedPage($url_key, $url = '', $context = 'excluded-page', $visitor = false, $published = true)
    {
        if (self::excludeRetireOff() || !is_string($url_key) || $url_key === '') {
            return false;
        }
        if (($visitor && $url === '') || !$published || strpos((string) $url, '?') !== false) {
            self::removeFiles(WPS_IC_CACHE . $url_key);
            self::purgeVariantFolders($url_key);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log($context, $url_key, '', ['local' => true]);
            }
            return true;
        }
        $opts = ['context' => $context, 'warm' => false, 'force' => true];
        if ($visitor) {
            $opts['varnish'] = false;
            $opts['edge_only'] = true;
        }
        self::purgeUrlHtml($url_key, $url, $opts);
        return true;
    }

    /** Keeps the list of page keys whose own Advanced Cache setting is off (wpc-excluded-page-keys), which the serve reads without WordPress's rewrite rules; rebuilt when the set of pages changes. */
    public static function syncExcludedPageKeys()
    {
        if (self::excludeRetireOff() || !class_exists('wps_ic_url_key') || !function_exists('get_option') || !function_exists('get_permalink')) {
            return false;
        }
        $excludes = get_option('wpc-excludes');
        $ids = [];
        foreach ((is_array($excludes) && isset($excludes['page_excludes']) && is_array($excludes['page_excludes']) ? $excludes['page_excludes'] : []) as $pageId => $page) {
            if (is_array($page) && isset($page['advanced_cache']) && (string) $page['advanced_cache'] === '0') {
                $ids[] = (string) $pageId;
            }
        }
        sort($ids);
        $sig = md5(implode(',', $ids));
        $stored = get_option('wpc-excluded-page-keys');
        if (is_array($stored) && isset($stored['sig']) && $stored['sig'] === $sig) {
            return false;
        }
        $keys = [];
        $keyMaker = new wps_ic_url_key();
        foreach ($ids as $pageId) {
            $permalink = $pageId === 'home' ? home_url('/') : (string) get_permalink((int) $pageId);
            if ($permalink !== '') {
                $keys[] = $keyMaker->keyFor($permalink);
            }
        }
        update_option('wpc-excluded-page-keys', ['sig' => $sig, 'keys' => array_values(array_unique($keys))], true);
        return true;
    }

    public static function purgeUrlHtml($url_key, $url = '', $opts = [])
    {
        $opts   = array_merge(['context' => '', 'warm' => true, 'varnish' => true], is_array($opts) ? $opts : []);
        $layers = [];
        if (empty($url_key) || !is_string($url_key)) {
            return $layers;
        }
        if (empty($opts['force']) && isset(self::$purgedUrls[$url_key])) {
            return self::$purgedUrls[$url_key];
        }

        // Resolve + validate the URL. sanitizeSameHostUrl is the security boundary: everything
        // below feeds wp_remote requests / CDN purge APIs, so only same-host URLs ever pass.
        $clean = '';
        if (class_exists('wps_ic_url_key')) {
            if (!empty($url) && method_exists('wps_ic_url_key', 'sanitizeSameHostUrl')) {
                $clean = wps_ic_url_key::sanitizeSameHostUrl($url);
            }
            if ($clean === '' && method_exists('wps_ic_url_key', 'getUrlFromKey')) {
                $raw = wps_ic_url_key::getUrlFromKey($url_key);
                if (!empty($raw) && method_exists('wps_ic_url_key', 'sanitizeSameHostUrl')) {
                    $clean = wps_ic_url_key::sanitizeSameHostUrl($raw);
                }
            }
            if ($clean !== '' && method_exists('wps_ic_url_key', 'persistKeyUrl')) {
                wps_ic_url_key::persistKeyUrl($url_key, $clean);
            }
        }


        $rebuildable = !empty($opts['warm']) && $clean !== ''
            && function_exists('wpc_warm_url_queue')
            && function_exists('wpc_cache_first_enabled') && wpc_cache_first_enabled();
        $swap = $rebuildable && function_exists('wpc_cache_phase_on') && wpc_cache_phase_on('p2')
            && function_exists('wpc_p2_landing_context') && wpc_p2_landing_context($opts['context'])
            && function_exists('wpc_p2_hold') && wpc_p2_hold($url_key, $clean, $opts['context']);
        $rebuild = $rebuildable && ($swap || apply_filters('wpc_build_before_purge', false));

        // 1. Local hashed page cache. Rebuild mode: leave in place — the warm overwrite replaces it.
        if ($rebuild) {
            $layers['local'] = 'rebuild';
            self::purgeVariantFolders($url_key);
        } elseif (!empty($opts['soft']) && $clean !== '' && function_exists('wpc_purge_is_soft') && wpc_purge_is_soft('soft')
            && class_exists('wps_cacheHtml') && method_exists('wps_cacheHtml', 'wpc_stale_mark_page_dir')) {
            wps_cacheHtml::wpc_stale_mark_page_dir(WPS_IC_CACHE . $url_key);
            self::staleMarkVariantFolders($url_key);
            $layers['local'] = 'stale';
        } else {
            $layers['local'] = (bool) self::purgeCacheFiles($url_key);
        }

        if ($clean === '') {
            // Map miss (older install, hand-cleared crit dir): local-only and STOP. Never full-purge.
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('url-map-miss', $url_key, '', ['context' => $opts['context']]);
            }
            self::$purgedUrls[$url_key] = $layers;
            return $layers;
        }

        // 2. Static URI-mirror (zero-PHP serve tree — a DIFFERENT tree than the hashed slug dir;
        //    purgeCacheFiles can't reach it). Self-gates on the Advanced Cache toggle.
        try {
            if ($rebuild) {
                $layers['mirror'] = 'rebuild';
            } elseif (class_exists('wps_cacheHtml') && method_exists('wps_cacheHtml', 'removeStaticMirror')) {
                wps_cacheHtml::removeStaticMirror($clean);
                $layers['mirror'] = true;
            }
        } catch (\Throwable $e) {
            $layers['mirror'] = false;
        }

        if ($swap) {
            $layers['external'] = 'pending';
        } else {
            $layers = array_merge($layers, self::purgeExternalLayers($clean, $url_key, $opts));
        }

        // 8. Re-warm so the next visitor HITs an optimized page instead of paying the render.
        if (!empty($opts['warm']) && function_exists('wpc_warm_url_queue')) {
            wpc_warm_url_queue($clean, $opts['context']);
        }


        if ($rebuild && function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')) {


            $wpc_sw_delay = self::landSecondWaveDelay($url_key);
            $wpc_sw_set = true;
            if (!wp_next_scheduled('wpc_land_second_wave', [$clean])) {
                if (function_exists('wpc_pl_sched')) {
                    $wpc_sw_set = (bool) wpc_pl_sched(time() + $wpc_sw_delay, 'wpc_land_second_wave', [$clean]);
                } else {
                    $wpc_sw_set = wp_schedule_single_event(time() + $wpc_sw_delay, 'wpc_land_second_wave', [$clean]);
                    $wpc_sw_set = $wpc_sw_set !== false && !(function_exists('is_wp_error') && is_wp_error($wpc_sw_set));
                }
            }
            if ($swap && !$wpc_sw_set) {
                @unlink(wpc_p2_marker_file($url_key));
                $layers['local'] = (bool) self::purgeCacheFiles($url_key);
                try {
                    if (class_exists('wps_cacheHtml') && method_exists('wps_cacheHtml', 'removeStaticMirror')) {
                        wps_cacheHtml::removeStaticMirror($clean);
                        $layers['mirror'] = true;
                    }
                } catch (\Throwable $e) {
                    $layers['mirror'] = false;
                }
                unset($layers['external']);
                $layers = array_merge($layers, self::purgeExternalLayers($clean, $url_key, $opts));
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('p2-unclosable', (string) $url_key, $clean, ['ctx' => (string) $opts['context']]);
                }
            }
        }

        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log($opts['context'] !== '' ? $opts['context'] : 'purge-url', $url_key, $clean, $layers);
        }
        self::$purgedUrls[$url_key] = $layers;
        return $layers;
    }

    /** Seconds after a rebuild-mode landing purge before the second wave looks at the copy (also how long a swap may stay open). */
    public static function landSecondWaveDelay($url_key)
    {
        if (function_exists('get_transient') && get_transient('wpc_land_ready_' . md5((string) $url_key)) === 'crit_only') {
            return 240;
        }
        return 75;
    }

    /**
     * The layers in front of the local copy: Varnish, Cloudflare HTML, the third-party page
     * caches, the full-only ones, and the extension hook. purgeUrlHtml runs them at once; a
     * landing under policy cache_p2 runs them when the new copy has been stored
     * (wpc_p2_external), so none of them can fetch the old page from this origin and keep it.
     */
    public static function purgeExternalLayers($clean, $url_key, array $opts)
    {
        $layers = [];

        // 3. Varnish by URL — non-blocking PURGE; a 4xx/405 on non-Varnish hosts is harmless.
        if (!empty($opts['varnish'])) {
            try {
                $layers['varnish'] = (bool) self::purgeVarnish(0, false, $clean);
            } catch (\Throwable $e) {
                $layers['varnish'] = false;
            }
        }

        // 4. Cloudflare HTML-only, scoped (≤30 files/call; no-op when CF isn't connected; never
        //    purge_everything). Both slash forms — CF purge-by-URL is exact-match.


        try {
            if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'purgeEdgeHtmlUrls')) {
                $forms   = [$clean];
                $forms[] = (substr($clean, -1) === '/') ? rtrim($clean, '/') : $clean . '/';
                $bypass = strpos((string) ($opts['context'] ?? ''), 'crit') === 0
                    && (!function_exists('wpc_policy_cohort') || (int) wpc_policy_cohort('off_cf_purge_claim') !== 1);
                wps_ic_cache::purgeEdgeHtmlUrls(array_filter($forms), !empty($opts['inline']), $bypass);
                $layers['cf'] = !empty($opts['inline']) ? 'sent' : 'queued';
            }
        } catch (\Throwable $e) {
            $layers['cf'] = false;
        }
        if (!empty($opts['edge_only'])) {
            return $layers;
        }

        // 5. Third-party page caches that support per-URL purging (full-only ones are coalesced below).
        $third_party_layers = self::purgeThirdPartyUrl($clean);
        $layers = array_merge($layers, $third_party_layers);

        // 6. Full-only local page caches (no per-URL API): bounded coalesced full purge —
        //    skipping any cache the per-page adapters above already handled (hit-rate law).
        $layers['fullonly'] = self::maybeFullPurgeFullOnlyLayers(array_keys(array_filter($third_party_layers)), isset($opts['context']) ? (string) $opts['context'] : '');

        // 7. Extensibility — deliberately NOT the legacy wps_ic_purge_all_cache hook (its listeners

        do_action('wps_ic_purge_url_html', $clean, $url_key, isset($opts['context']) ? $opts['context'] : '');

        return $layers;
    }

    /**
     * Per-URL purges for third-party page caches that expose one. Every call is existence-guarded
     * and Throwable-wrapped: co-installed plugins change APIs, and a purge helper must never fatal.
     */
    private static function purgeThirdPartyUrl($url)
    {
        $out = [];
        try { // WP Rocket
            if (function_exists('rocket_clean_files')) {
                rocket_clean_files($url);
                $out['rocket'] = true;
            }
        } catch (\Throwable $e) {
            $out['rocket'] = false;
        }
        try { // W3 Total Cache
            if (function_exists('w3tc_flush_url')) {
                w3tc_flush_url($url);
                $out['w3tc'] = true;
            }
        } catch (\Throwable $e) {
            $out['w3tc'] = false;
        }
        try { // WP Super Cache
            if (function_exists('wpsc_delete_url_cache')) {
                wpsc_delete_url_cache($url);
                $out['wpsc'] = true;
            }
        } catch (\Throwable $e) {
            $out['wpsc'] = false;
        }
        try { // LiteSpeed Cache plugin (official per-URL API)
            if (defined('LSCWP_V') || class_exists('\LiteSpeed\Purge')) {
                function_exists('wpc_litespeed_purge_url') ? wpc_litespeed_purge_url($url) : do_action('litespeed_purge_url', $url);
                $out['litespeed'] = true;
            } elseif (!headers_sent() && !empty($_SERVER['SERVER_SOFTWARE'])
                && stripos($_SERVER['SERVER_SOFTWARE'], 'litespeed') !== false) {
                // LiteSpeed SERVER cache without the plugin: the documented response-header directive.
                $path = (string) parse_url($url, PHP_URL_PATH);
                if ($path !== '') {
                    header('X-LiteSpeed-Purge: ' . $path, false);
                    $out['litespeed'] = true;
                }
            }
            // BOTH mechanisms are response-header transports — useless from background lanes
            // (detached land callbacks, cron, collectors), where the clean URL then serves a
            // stale LS HIT that never runs PHP (hawkeye receipt 2026-07-20). The purge-ping is
            // the no-cron primary: one non-blocking cache-miss loopback whose OWN response
            // carries the purge directive for the clean path.
            if (function_exists('wpc_ls_purge_ping')) {
                $out['ls_ping'] = (bool) wpc_ls_purge_ping($url);
            }
        } catch (\Throwable $e) {
            $out['litespeed'] = false;
        }
        try { // WP Cloudflare Super Page Cache (swcfpc) — its listener takes an array of URLs
            if (has_action('swcfpc_purge_cache')) {
                do_action('swcfpc_purge_cache', [$url]);
                $out['swcfpc'] = true;
            }
        } catch (\Throwable $e) {
            $out['swcfpc'] = false;
        }
        try { // Kinsta edge — per-URL when available (same pattern as criticalCss-v2 initCritical)
            if (isset($GLOBALS['kinsta_cache']) && !empty($GLOBALS['kinsta_cache']->kinsta_cache_purge)
                && method_exists($GLOBALS['kinsta_cache']->kinsta_cache_purge, 'purge_url')) {
                $GLOBALS['kinsta_cache']->kinsta_cache_purge->purge_url($url);
                $out['kinsta'] = true;
            }
        } catch (\Throwable $e) {
            $out['kinsta'] = false;
        }

        // Per-PAGE adapters for caches previously stuck in the full-only pool (hit-rate law:
        // a land costs ONE page's cache, never the site's). Every call existence-guarded —
        // a wrong/renamed API is a silent no-op and the plugin stays in the full-only pool.
        $post_id = 0;
        // The url→post_id resolve is a DB query — only pay it when one of the five
        // per-page-adapter caches is actually installed (most of the fleet has none).
        $has_page_adapters = defined('WPHB_VERSION') || function_exists('wpfc_clear_post_cache_by_id')
            || is_callable(['comet_cache', 'clearPost'])
            || is_callable(['Swift_Performance_Cache', 'clear_post_cache'])
            || is_callable(['Swift_Performance_Cache', 'clear_permalink_cache']);
        try {
            if ($has_page_adapters && function_exists('url_to_postid')) {
                $post_id = (int) url_to_postid($url);
            }
            if ($has_page_adapters && $post_id === 0 && function_exists('home_url')
                && untrailingslashit((string) parse_url($url, PHP_URL_PATH)) === untrailingslashit((string) parse_url(home_url('/'), PHP_URL_PATH))) {
                $post_id = (int) get_option('page_on_front');
            }
        } catch (\Throwable $e) {
        }
        if ($post_id > 0) {
            try { // Hummingbird — the same action WITH a post id is per-page
                if (defined('WPHB_VERSION')) {
                    do_action('wphb_clear_page_cache', $post_id);
                    $out['wphb_page'] = true;
                }
            } catch (\Throwable $e) {
            }
            try { // WP Fastest Cache
                if (function_exists('wpfc_clear_post_cache_by_id')) {
                    wpfc_clear_post_cache_by_id($post_id);
                    $out['wpfc_page'] = true;
                }
            } catch (\Throwable $e) {
            }
            try { // Comet Cache
                if (is_callable(['comet_cache', 'clearPost'])) {
                    call_user_func(['comet_cache', 'clearPost'], $post_id);
                    $out['comet_page'] = true;
                }
            } catch (\Throwable $e) {
            }
            try { // Swift Performance (name varied across versions — try both, guarded)
                if (is_callable(['Swift_Performance_Cache', 'clear_post_cache'])) {
                    call_user_func(['Swift_Performance_Cache', 'clear_post_cache'], $post_id);
                    $out['swift_page'] = true;
                } elseif (is_callable(['Swift_Performance_Cache', 'clear_permalink_cache'])) {
                    call_user_func(['Swift_Performance_Cache', 'clear_permalink_cache'], $post_id);
                    $out['swift_page'] = true;
                }
            } catch (\Throwable $e) {
            }
        }
        try { // WP-Optimize — per-URL API when present
            if (is_callable(['WPO_Page_Cache', 'delete_cache_by_url'])) {
                call_user_func(['WPO_Page_Cache', 'delete_cache_by_url'], $url);
                $out['wpo_page'] = true;
            }
        } catch (\Throwable $e) {
        }
        return $out;
    }

    /**
     * The active integrations whose purge_cache(false) empties a whole page cache and which have no
     * per-URL purge in purgeThirdPartyUrl, by short key => class. SiteGround and Pantheon are left
     * out while the host_cache_purge lane is on and detects them.
     */
    private static function activeFullOnlyIntegrations()
    {
        $classes = [
            'nginx'      => 'wps_ic_nginx_helper',
            'zen'        => 'wps_ic_zen_cache',
            'spinupwp'   => 'wps_ic_spinupwp',
            'pagely'     => 'wps_ic_pagely',
            'pressidium' => 'wps_ic_pressidium',
            'savvii'     => 'wps_ic_savvii',
            'siteground' => 'wps_ic_siteground',
            'pantheon'   => 'wps_ic_pantheon',
        ];
        $active = [];
        if (!class_exists('wps_ic_integrations', false)) {
            if (((defined('DOING_CRON') && DOING_CRON) || (defined('WP_CLI') && WP_CLI)) && function_exists('wpc_cron_lane_load_core')) {
                wpc_cron_lane_load_core();
            }
            if (!class_exists('wps_ic_integrations')) {
                return $active;
            }
        }
        $lane_on = function_exists('wpc_host_cache_purge_on') && function_exists('wpc_host_cache_adapters') && wpc_host_cache_purge_on();
        $lane_adapters = $lane_on ? wpc_host_cache_adapters() : [];
        foreach ($classes as $key => $class) {
            try {
                if (isset($lane_adapters[$key]) && call_user_func($lane_adapters[$key]['detect'])) {
                    continue;
                }
                if (!class_exists($class)) {
                    continue;
                }
                $probe = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
                if ($probe->is_active()) {
                    $active[$key] = $class;
                }
            } catch (\Throwable $e) {
            }
        }
        return $active;
    }

    /**
     * Page caches with NO per-URL API (they'd otherwise pin the stale crit-less HTML for their full
     * TTL): a coalesced full purge, at most once per window (default 10 min) — bounded blast instead
     * of today's full purge on EVERY crit-land. Calls mirror the in-repo integrations/*.php exactly.
     * Opt out: add_filter('wpc_purge_fullonly_on_crit', '__return_false').
     */
    private static function maybeFullPurgeFullOnlyLayers($handled = [], $context = '')
    {
        if (!apply_filters('wpc_purge_fullonly_on_crit', true)) {
            return 'off';
        }
        $handled = is_array($handled) ? $handled : [];
        // A cache whose per-page adapter just ran is NOT full-only for this land.
        $need = [
            'breeze'  => (class_exists('Breeze_PurgeCache') || defined('BREEZE_VERSION')),
            'wphb'    => defined('WPHB_VERSION') && !in_array('wphb_page', $handled, true),
            'wpfc'    => function_exists('wpfc_clear_all_cache') && !in_array('wpfc_page', $handled, true),
            'cachify' => function_exists('cachify_flush_cache'),
            'comet'   => is_callable(['comet_cache', 'clear']) && !in_array('comet_page', $handled, true),
            'swift'   => is_callable(['Swift_Performance_Cache', 'clear_all_cache']) && !in_array('swift_page', $handled, true),
            'wpo'     => class_exists('WP_Optimize') && !in_array('wpo_page', $handled, true),
        ];
        $integrations = self::activeFullOnlyIntegrations();
        foreach ($integrations as $key => $class) {
            $need[$key] = true;
        }
        $need = array_filter($need);
        if (empty($need)) {
            return 'scoped'; // everything present was handled per-page — zero full purges
        }
        $lock = stripos((string) $context, 'crit') === 0 ? 'wpc_fullonly_purge_lock_crit' : 'wpc_fullonly_purge_lock';
        if (get_transient($lock)) {
            return 'coalesced';
        }
        set_transient($lock, 1, max(60, (int) apply_filters('wpc_fullonly_purge_window', 600)));
        try {
            if (!empty($need['breeze'])) {
                do_action('breeze_clear_all_cache');
                if (class_exists('Breeze_PurgeCache') && is_callable(['Breeze_PurgeCache', 'breeze_cache_flush'])) {
                    call_user_func(['Breeze_PurgeCache', 'breeze_cache_flush']);
                }
            }
            if (!empty($need['wphb'])) {
                do_action('wphb_clear_page_cache');
            }
            if (!empty($need['wpfc'])) {
                wpfc_clear_all_cache();
            }
            if (!empty($need['cachify'])) {
                cachify_flush_cache();
            }
            if (!empty($need['comet'])) {
                call_user_func(['comet_cache', 'clear']);
            }
            if (!empty($need['swift'])) {
                call_user_func(['Swift_Performance_Cache', 'clear_all_cache']);
            }
            if (!empty($need['wpo'])) {
                WP_Optimize()->get_page_cache()->purge();
            }
            foreach ($integrations as $key => $class) {
                try {
                    $integration = new $class();
                    $integration->purge_cache(false);
                } catch (\Throwable $e) {
                    unset($need[$key]);
                }
            }
        } catch (\Throwable $e) {
            return 'error';
        }
        return 'purged:' . implode(',', array_keys($need));
    }

}

if (function_exists('add_action')) {
    add_action('init', ['wps_ic_cache_integrations', 'observeVarnishFront'], 1);
}

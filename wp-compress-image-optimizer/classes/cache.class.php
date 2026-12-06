<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/cache.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

include __DIR__ . '/../addons/cache/wpc-shim.php';







class wps_ic_cache
{

    public static $cache_option = 'wps_ic_modified_css_cache';
    public static $cache;
    public static $options;
    public static $purge_rules;
    public static $Requests;


    public function __construct()
    {
        self::$Requests = new wps_ic_requests();
    }


    public static function init()
    {
        self::$cache = get_option(self::$cache_option);
        self::$options = get_option(WPS_IC_OPTIONS);

        if (!empty($_GET['wpc_action'])) {
            if (function_exists('wp_salt')) {
                self::purge_actions();
            } else {
                add_action('plugins_loaded', [self::class, 'purge_actions'], 0);
            }
        }
    }


    


    public function purgeObjectCache() {
        
        if (function_exists('wpc_opcache_refresh')) {
            wpc_opcache_refresh('purge-object');
        }

        
        if (function_exists('apcu_clear_cache')) {
            @apcu_clear_cache();
        }

        
        if (function_exists('wp_cache_flush')) {
            if (function_exists('wpc_object_cache_flush')) { wpc_object_cache_flush('purge-object'); } else { @wp_cache_flush(); }
        }

        
        if (function_exists('delete_expired_transients')) {
            @delete_expired_transients();
        }
    }


    public static function purge_actions()
    {
        if (!empty($_GET['wpc_action']) && empty($_GET['apikey']) && wpc_front_key() === '') {
            wp_send_json_error();
        }

        if (!empty($_GET['wpc_action'])) {
            if (!wpc_front_key_matches(wpc_front_key())) {
                wp_send_json_error('Bad API Key');
            }

            if ($_GET['wpc_action'] == 'purge_other_cache') {
                $oldOptions = $options = get_option(WPS_IC_OPTIONS);

                $options['lazy_hash'] = substr(md5(microtime(true) . 'lz'), 0, 10);
                if (class_exists('wps_ic_asset_version')) { wps_ic_asset_version::reset(); }

                if (!class_exists('wps_ic_log')) {
                    include_once WPS_IC_DIR . 'classes/log.class.php';
                }

                if (class_exists('wps_ic_log')) {
                    $log = new wps_ic_log();
                    $log->logCachePurging($oldOptions, $options, 'purge_actions');
                }

                update_option(WPS_IC_OPTIONS, $options);

                self::purgeOtherCache();
            }
        }
    }

    public static function purgeOtherCache($json = true)
    {

        
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }

        
        if (defined('LSCWP_V')) {
            do_action('litespeed_purge_all');
        }

        
        if (defined('WPHB_VERSION')) {
            do_action('wphb_clear_page_cache');
        }

        
        self::purgeBreeze();

        
        self::purgeSuperCache();
        self::purgeFastestCache();
        self::purge_cache_files();

        if ($json) {
            wp_send_json_success('Purged Other Cache');
        }
    }

    public static function purgeBreeze()
    {
        if (defined('BREEZE_VERSION')) {
            wpc_fs_remove_tree(breeze_get_cache_base_path(is_network_admin(), true), true);

            if (function_exists('wp_cache_flush')) {
                if (function_exists('wpc_object_cache_flush')) { wpc_object_cache_flush('breeze'); } else { @wp_cache_flush(); }
            }
        }
    }

    public static function purgeSuperCache()
    {
        if (defined('WPCACHEHOME')) {
            global $file_prefix;
            wp_cache_clean_cache($file_prefix, !empty($params['all']));
        }
    }

    public static function purgeFastestCache()
    {
        if (defined('WPFC_WP_CONTENT_BASENAME')) {
            global $file_prefix;
            wp_cache_clean_cache($file_prefix, !empty($params['all']));
        }
    }

    



    public static function purge_cache_files()
    {
        $cache_dir = WPS_IC_CACHE;
        $existed = @is_dir($cache_dir);

        self::removeDirectory($cache_dir);
        if ($existed && function_exists('wpc_saved_pages_retire')) {
            wpc_saved_pages_retire('css-rebuilt');
        }

        return true;
    }

    public static function removeDirectory($path)
    {
        wpc_fs_remove_tree($path);
    }

    
    public static function purgeHooksArmed()
    {
        $options = get_option(WPS_IC_SETTINGS);
        if (empty($options['cache']['advanced']) || $options['cache']['advanced'] != '1') {
            return false;
        }
        if (empty($options['cache']['purge-hooks']) || $options['cache']['purge-hooks'] != '1') {
            return false;
        }
        $rules = get_option('wps_ic_purge_rules');
        return !empty($rules) && !empty($rules['hooks']);
    }

    public static function purgeHooks()
    {
        self::$options = get_option(WPS_IC_SETTINGS);

        if (!empty(self::$options['cache']['advanced']) && self::$options['cache']['advanced'] == '1') {

            self::$purge_rules = get_option('wps_ic_purge_rules');

            if (!empty(self::$options['cache']['purge-hooks']) && self::$options['cache']['purge-hooks'] == '1') {

                if (!empty(self::$purge_rules) && !empty(self::$purge_rules['hooks'])) {

                    
                    $full_param_hooks = ['switch_theme',
                        'wp_update_nav_menu',
                        'update_option_theme_mods_' . get_option('stylesheet'),
                        'et_core_static_resources_removed',
                        ''];
                    $builder_file_clears = function_exists('wpc_builder_file_clear_hooks') ? wpc_builder_file_clear_hooks() : [];
                    foreach (self::$purge_rules['hooks'] as $hook) {
                        if (isset($builder_file_clears[$hook])) {
                            
                            
                            
                            
                            continue;
                        }
                        if ($hook === 'et_core_static_resources_removed') {
                            
                            
                            
                            
                            
                            add_action($hook, ['wps_ic_cache', 'wpc_purge_et_static_throttled'], 10, 0);
                        } elseif (in_array($hook, $full_param_hooks)) {
                            self::purgeHook($hook, 1, 1, 1, 1);
                        } else {
                            
                            self::purgeHook($hook);
                        }
                    }

                    
                    add_action('save_post', ['wps_ic_cache', 'wpc_defer_save_purge'], 10, 1);
                    add_action('save_post', ['wps_ic_cache', 'resetHashes'], 10, 1);
                    add_action('customize_save_after', ['wps_ic_cache', 'wpc_purge_all_on_template_change'], 10, 0);
                    add_action('wpc_tpl_purge_all312_ev', ['wps_ic_cache', 'wpc_purge_all_on_template_change_event'], 10, 0);

                    if (!empty(self::$purge_rules['post-publish'])) {
                        if (!empty(self::$purge_rules['post-publish']['all-pages']) || !empty(self::$purge_rules['post-publish']['home-page']) || !empty(self::$purge_rules['post-publish']['recent-posts-widget']) || !empty(self::$purge_rules['post-publish']['archive-pages'])) {
                            add_action('transition_post_status', ['wps_ic_cache', 'purge_cache_on_post_changes'], 10, 3);
                        }
                    }

                }
            }
        }


        add_action('publish_post', ['wps_ic_cache', 'purgeCachePerPage'], 10, 1);
        add_action('wp_trash_post', ['wps_ic_cache', 'purgeCachePerPage'], 10, 1);
        add_action('delete_post', ['wps_ic_cache', 'purgeCachePerPage'], 10, 1);

        add_action('pre_post_update', ['wps_ic_cache', 'noteBeforeUpdate'], 10, 1);
        add_action('post_updated', ['wps_ic_cache', 'purgeIfUnpublished'], 10, 3);
        add_action('transition_post_status', ['wps_ic_cache', 'purgeIfUnpublishedByTransition'], 10, 3);
        add_action('before_delete_post', ['wps_ic_cache', 'purgeBeforeDelete'], 10, 2);

        add_action('comment_post', ['wps_ic_cache', 'purgeOnCommentPost'], 10, 2);
        add_action('edit_comment', ['wps_ic_cache', 'purgeOnCommentAction'], 10, 1);
        add_action('transition_comment_status', ['wps_ic_cache', 'purgeOnCommentStatusChange'], 10, 3);
        add_action('deleted_comment', ['wps_ic_cache', 'purgeOnCommentAction'], 10, 1);
        add_action('trashed_comment', ['wps_ic_cache', 'purgeOnCommentAction'], 10, 1);
        add_action('untrashed_comment', ['wps_ic_cache', 'purgeOnCommentAction'], 10, 1);
        add_action('spammed_comment', ['wps_ic_cache', 'purgeOnCommentAction'], 10, 1);
        add_action('unspammed_comment', ['wps_ic_cache', 'purgeOnCommentAction'], 10, 1);
    }

    public static function wpc_purge_et_static_throttled()
    {
        if (apply_filters('wpc_et_purge_throttle', true) && get_transient('wpc_et_purge_throttle78')) {
            if (function_exists('wpc_cache_first_log') && !get_transient('wpc_et_purge_thr_log78')) {
                set_transient('wpc_et_purge_thr_log78', 1, 3600);
                wpc_cache_first_log('et-purge-throttled', '', '', ['win' => 3600]);
            }
            return;
        }
        set_transient('wpc_et_purge_throttle78', 1, 3600);
        self::resetHashes();
        self::removeHtmlCacheFiles();
        self::removeCombinedFiles();
        
        
        
        
        self::invalidateCriticalOnSave('all', 'divi-static-removed');
    }

    





    public static function invalidateCriticalOnHook($hook)
    {
        if (!function_exists('wpc_crit_invalidate')) {
            return;
        }
        $hook = (string) $hook;
        if ($hook === 'switch_theme') {
            wpc_crit_invalidate('all', 'switch_theme', 'wipe');
            return;
        }
        $reasons = ['wp_update_nav_menu' => 'nav-menu', 'fl_builder_cache_cleared' => 'beaver-cache-cleared'];
        $reason = isset($reasons[$hook]) ? $reasons[$hook]
            : (strpos($hook, 'update_option_theme_mods_') === 0 ? 'theme-mods' : 'hook:' . $hook);
        wpc_crit_invalidate('all', $reason, 'stale');
    }

    public static function purgeHook($hook, $cache = 1, $combined = 0, $critical = 0, $hash = 0)
    {

        if ($hash) {
            add_action($hook, ['wps_ic_cache', 'resetHashes'], 10, 0);
        }

        if ($cache) {
            add_action($hook, ['wps_ic_cache', 'removeHtmlCacheFiles'], 10, 0);
        }

        if ($combined) {
            add_action($hook, ['wps_ic_cache', 'removeCombinedFiles'], 10, 0);
        }

        if ($critical) {
            add_action($hook, function () use ($hook) {
                wps_ic_cache::invalidateCriticalOnHook($hook);
            }, 10, 0);
        }
    }

    



    public static function postIsPublic($post)
    {
        if (!is_object($post) || empty($post->ID) || (string) $post->post_status !== 'publish' || (string) $post->post_password !== '') {
            return false;
        }
        return !function_exists('is_post_type_viewable') || is_post_type_viewable($post->post_type);
    }

    







    public static function postPublicUrls($post, $asIfPublic = false)
    {
        if (!is_object($post) || empty($post->ID)) {
            return [];
        }
        $row = $post;
        if ($asIfPublic) {
            $row = clone $post;
            $row->post_status = 'publish';
            $row->post_password = '';
            if (substr((string) $row->post_name, -9) === '__trashed') {
                $desired = function_exists('get_post_meta') ? (string) get_post_meta((int) $post->ID, '_wp_desired_post_name', true) : '';
                $row->post_name = $desired !== '' ? $desired : substr((string) $row->post_name, 0, -9);
            }
        }
        $permalink = get_permalink($row);
        $urls = [];
        if (is_string($permalink) && $permalink !== '' && strpos($permalink, '?p=') === false && strpos($permalink, '&p=') === false) {
            $urls[] = $permalink;
            $pages = substr_count((string) $post->post_content, '<!--nextpage-->') + 1;
            for ($page = 2; $page <= min($pages, 50); $page++) {
                $urls[] = trailingslashit($permalink) . $page . '/';
            }
            $urls[] = trailingslashit($permalink) . 'amp/';
            if (function_exists('apply_filters')) {
                $languages = apply_filters('wpml_active_languages', null, 'skip_missing=0');
                foreach (is_array($languages) ? array_keys($languages) : [] as $code) {
                    $inLanguage = apply_filters('wpml_permalink', $permalink, (string) $code);
                    if (is_string($inLanguage) && $inLanguage !== '') {
                        $urls[] = $inLanguage;
                    }
                }
            }
        }
        if ((string) $post->post_type === 'page' && (int) get_option('page_on_front') === (int) $post->ID) {
            $urls[] = home_url('/');
        }
        $urls = function_exists('apply_filters') ? apply_filters('wpc_post_public_urls', $urls, $post) : $urls;
        return array_values(array_unique(array_filter(array_map('strval', (array) $urls))));
    }

    private static $publicBeforeUpdate = [];

    
    public static function takedownOff()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_post_takedown') === 1;
    }

    private static $descendantsBeforeUpdate = [];

    




    private static function descendantUrls($post)
    {
        $found = ['urls' => [], 'over' => false];
        if (!is_object($post) || empty($post->ID) || !function_exists('is_post_type_hierarchical') || !is_post_type_hierarchical((string) $post->post_type) || !function_exists('get_posts')) {
            return $found;
        }
        $cap = max(1, (int) apply_filters('wpc_foreign_purge_per_request_cap', 20));
        $queue = [(int) $post->ID];
        $seen = [(int) $post->ID => true];
        while ($queue) {
            $ids = get_posts(['post_parent' => array_shift($queue), 'post_type' => (string) $post->post_type, 'post_status' => 'publish', 'numberposts' => $cap + 1,
                'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true]);
            foreach ((array) $ids as $id) {
                $id = (int) $id;
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                if (count($found['urls']) >= $cap) {
                    $found['over'] = true;
                    return $found;
                }
                $child = get_post($id);
                $found['urls'][$id] = self::postIsPublic($child) ? self::postPublicUrls($child) : [];
                $queue[] = $id;
            }
        }
        return $found;
    }

    
    private static function purgeDescendantsPastCap($postId)
    {
        $purge = function () {
            return self::removeHtmlCacheFiles('all', '', '', 'hard');
        };
        function_exists('wpc_purge_first_party') ? wpc_purge_first_party($purge) : $purge();
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('post-unpublished-descendants-site', '', '', ['post' => (int) $postId]);
        }
    }

    
    public static function noteBeforeUpdate($postId)
    {
        if (self::takedownOff()) {
            return;
        }
        $post = get_post((int) $postId);
        if (self::postIsPublic($post)) {
            self::$publicBeforeUpdate[(int) $post->ID] = self::postPublicUrls($post);
            self::$descendantsBeforeUpdate[(int) $post->ID] = self::descendantUrls($post);
        }
    }

    
    public static function purgeIfUnpublished($postId, $after, $before)
    {
        $postId = (int) $postId;
        if (!isset(self::$publicBeforeUpdate[$postId])) {
            return;
        }
        $urls = self::$publicBeforeUpdate[$postId];
        $kids = self::$descendantsBeforeUpdate[$postId] ?? ['urls' => [], 'over' => false];
        unset(self::$publicBeforeUpdate[$postId], self::$descendantsBeforeUpdate[$postId]);
        $kidsGone = [];
        foreach ($kids['urls'] as $childId => $was) {
            $child = get_post((int) $childId);
            $kidsGone = array_merge($kidsGone, array_diff($was, self::postIsPublic($child) ? self::postPublicUrls($child) : []));
        }
        if (!self::postIsPublic($after)) {
            self::purgeUnpublished(array_merge($urls, $kidsGone), 'unpublished', $postId);
        } elseif ($urls !== self::postPublicUrls($after)) {
            self::purgeUnpublished(array_merge(array_diff($urls, self::postPublicUrls($after)), $kidsGone), 'moved', $postId);
        } else {
            return;
        }
        if ($kids['over'] && $kidsGone) {
            self::purgeDescendantsPastCap($postId);
        }
    }

    
    public static function purgeIfUnpublishedByTransition($newStatus, $oldStatus, $post)
    {
        if (self::takedownOff() || $oldStatus !== 'publish' || $newStatus === 'publish' || !is_object($post) || empty($post->ID)) {
            return;
        }
        if (isset(self::$publicBeforeUpdate[(int) $post->ID])) {
            return;
        }
        $was = clone $post;
        $was->post_status = 'publish';
        if (self::postIsPublic($was)) {
            self::purgeUnpublished(self::postPublicUrls($post, true), 'unpublished', (int) $post->ID);
        }
    }

    
    public static function purgeBeforeDelete($postId, $post = null)
    {
        if (self::takedownOff()) {
            return;
        }
        $post = is_object($post) ? $post : get_post((int) $postId);
        if (self::postIsPublic($post)) {
            $kids = self::descendantUrls($post);
            self::purgeUnpublished(array_merge(self::postPublicUrls($post), ...array_values($kids['urls'])), 'deleted', (int) $post->ID);
            if ($kids['over']) {
                self::purgeDescendantsPastCap((int) $post->ID);
            }
        }
    }

    








    public static function purgeUnpublished(array $urls, $why, $postId = 0)
    {
        if (!class_exists('wps_ic_cache_integrations') || !class_exists('wps_ic_url_key')) {
            return [];
        }
        $purge = function () use ($urls) {
            $purged = [];
            foreach (array_values(array_unique($urls)) as $url) {
                $clean = wps_ic_url_key::sanitizeSameHostUrl((string) $url);
                if ($clean === '') {
                    continue;
                }
                $key = (new wps_ic_url_key())->setup($clean);
                if ($key === '' || isset($purged[$key])) {
                    continue;
                }
                $purged[$key] = wps_ic_cache_integrations::purgeUrlHtml($key, $clean, ['context' => 'post-unpublished-url', 'warm' => false, 'force' => true]);
                if (class_exists('wps_cacheHtml') && method_exists('wps_cacheHtml', 'removeStaticMirrorSubtree')) {
                    wps_cacheHtml::removeStaticMirrorSubtree($clean);
                }
                if (defined('WP_CONTENT_DIR')) {
                    wps_cacheHtml::removeDirectory(WP_CONTENT_DIR . '/cache/wp-preload/' . $key);
                }
            }
            return $purged;
        };
        $purged = function_exists('wpc_purge_first_party') ? wpc_purge_first_party($purge) : $purge();
        if ($purged !== [] && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('post-unpublished', '', '', ['post' => (int) $postId, 'why' => (string) $why, 'urls' => count($purged), 'keys' => array_slice(array_keys($purged), 0, 12)]);
        }
        return $purged;
    }

    public static function purgeCachePerPage()
    {
        
        $wpc_excludes = get_option('wpc-excludes', []);

        
        if (!isset($wpc_excludes['per_page_settings']) || empty($wpc_excludes['per_page_settings'])) {
            return;
        }

        
        foreach ($wpc_excludes['per_page_settings'] as $page_id => $settings) {
            
            if (isset($settings['purge_on_new_post']) && $settings['purge_on_new_post'] !== 'false') {
                self::removeHtmlCacheFiles($page_id);
            }
        }
    }

    
    public static function wpc_purge_src()
    {
        $src = '';
        try {
            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10) as $f) {
                $fl = isset($f['file']) ? basename((string) $f['file']) : '';
                if ($fl === 'cache.class.php' || $fl === '') {
                    continue;
                }
                $src = (isset($f['class']) ? $f['class'] . '::' : '') . ($f['function'] ?? '') . '@' . $fl;
                break;
            }
            if (function_exists('current_action') && current_action()) {
                $src .= '|hook:' . current_action();
            }
        } catch (\Throwable $e) {
        }
        return $src;
    }

    





    private static function foreignPurgeSlot($post_id)
    {
        $now = time();
        if (!isset($GLOBALS['wpc_foreign_purge_pages']) || !is_array($GLOBALS['wpc_foreign_purge_pages'])
            || !isset($GLOBALS['wpc_foreign_purge_pages']['t']) || $now - $GLOBALS['wpc_foreign_purge_pages']['t'] > 60) {
            $GLOBALS['wpc_foreign_purge_pages'] = ['t' => $now, 'url' => 0, 'site' => false, 'seen' => []];
        }
        $state = &$GLOBALS['wpc_foreign_purge_pages'];
        if (isset($state['seen'][$post_id])) {
            return $state['seen'][$post_id] === 'url' ? 'url' : 'none';
        }
        $cap = max(0, (int) apply_filters('wpc_foreign_purge_per_request_cap', 20));
        if ($state['url'] < $cap) {
            $state['url']++;
            $state['seen'][$post_id] = 'url';
            return 'url';
        }
        $state['seen'][$post_id] = 'none';
        if (!$state['site']) {
            $state['site'] = true;
            return 'site';
        }
        return 'none';
    }

    



    private static function foreignPurgeSiteScheduled()
    {
        if (function_exists('did_action') && did_action('shutdown')) {
            self::foreignPurgeSite();
            return;
        }
        add_action('shutdown', ['wps_ic_cache', 'foreignPurgeSite'], PHP_INT_MAX - 1);
    }

    



    public static function foreignPurgeSite()
    {
        $cache_integrations = new wps_ic_cache_integrations();
        $cache_integrations->purgeVarnish(0, true);
        wpc_purge_foreign_caches(false, 'post-purge-cap', true);
    }

    









    public static function removeHtmlCacheFiles($post_id = 'all', $post = '', $update = '', $purge_mode = null, $layers = true)
    {
        if (!function_exists('wpc_purge_scope_old') || !wpc_purge_scope_old()) {
            if (is_string($post_id) && ctype_digit($post_id) && (int) $post_id > 0) {
                $post_id = (int) $post_id;
            }
            if ($post_id === 0) {
                $post_id = 'all';
            }
        }
        if (!is_int($post_id) && $post_id !== 'all' && $post_id !== 'home') {
            $post_id = 'all';
        }

        $softPurge = function_exists('wpc_purge_is_soft') && wpc_purge_is_soft($purge_mode);
        
        
        
        
        
        if (self::is_cache_cleared(!$softPurge)) {

            return;
        }

        
        
        
        if ($post_id === 'all' && !$softPurge
            && function_exists('wpc_purge_all_should_coalesce') && wpc_purge_all_should_coalesce()) {
            self::mark_cache_cleared('stale');
            return;
        }
        if ($post_id === 'all' && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('purge-local-all', '', '', [
                'src' => self::wpc_purge_src(),
                'uri' => isset($_SERVER['REQUEST_URI']) ? substr((string) $_SERVER['REQUEST_URI'], 0, 60) : '',
                'mode' => $softPurge ? 'stale' : 'hard',
            ]);
        }

        $cacheHtml = new wps_cacheHtml();
        if ($cacheHtml->removeCacheFiles($post_id, $purge_mode) === false) {
            return false;
        }

        if ($layers) {
            $cache_integrations = new wps_ic_cache_integrations();

            $page_slot = is_int($post_id) ? self::foreignPurgeSlot($post_id) : '';

            if (wpc_settings_save_active() && $page_slot === '') {
                wpc_settings_save_queue('varnish', [0, $post_id !== 'home']);
            } elseif ($page_slot === 'url') {
                $cache_integrations->purgeVarnish($post_id);
            } elseif ($page_slot === '') {
                if ($post_id === 'home') {
                    $cache_integrations->purgeVarnish(0);
                } else {
                    $cache_integrations->purgeVarnish(0, true);            
                }
            }

            static $integrations_fired = false;
            if ($page_slot === 'url') {
                wpc_purge_foreign_caches(get_permalink($post_id), 'post-purge');
            } elseif ($page_slot === 'site') {
                self::foreignPurgeSiteScheduled();
            } elseif ($page_slot === '' && !$integrations_fired) {
                $integrations_fired = true;
                wpc_purge_foreign_caches(false, 'purge-all');
            }
        }


        if ($post_id === 'all') {
            self::mark_cache_cleared($softPurge ? 'stale' : 'hard');
        }


        
        
        if ($post_id === 'all' || $post_id === 'home' || $post_id === 0
            || (is_int($post_id) && $post_id > 0 && $post_id === (int) get_option('page_on_front'))) {
            self::maybeWarmHomepageAfterPurge();
        }
    }


    public static function maybeWarmHomepageAfterPurge()
    {
        static $registered = false;
        if ($registered) {
            return;
        }
        
        if (wpc_warm_request()) {
            return;
        }
        if (defined('WPC_WARM_HOMEPAGE_DISABLE') && WPC_WARM_HOMEPAGE_DISABLE) {
            return;
        }
        if (!apply_filters('wpc_warm_homepage_on_purge', (bool) get_option('wpc_warm_homepage_on_purge', true))) {
            return;
        }
        
        if (!class_exists('wps_cacheHtml')) {
            return;
        }
        $ch = new wps_cacheHtml();
        if (method_exists($ch, 'cacheEnabled') && !$ch->cacheEnabled()) {
            return;
        }
        
        if (function_exists('wpc_site_has_basic_auth') && wpc_site_has_basic_auth()) {
            return;
        }
        
        
        
        if (wpc_warm_request()) {
            return;
        }
        
        
        
        
        $cache_control = strtolower((string) ($_SERVER['HTTP_CACHE_CONTROL'] ?? ''));
        if ($cache_control !== '' && strpos($cache_control, 'no-store') !== false) {
            return;
        }
        if (wpc_settings_save_active()) {
            $registered = (bool) wpc_settings_save_queue('homepage-warm');
            return;
        }
        
        $debounce = (int) apply_filters('wpc_warm_homepage_debounce_seconds', 30);
        if ($debounce < 1) {
            $debounce = 1;
        }
        
        
        
        if (function_exists('wpc_worker_lock') && !wpc_worker_lock('warm_home_gate')) {
            return;
        }
        if (get_transient('wpc_warm_homepage_lock')) {
            if (function_exists('wpc_worker_unlock')) { wpc_worker_unlock('warm_home_gate'); }
            return;
        }
        set_transient('wpc_warm_homepage_lock', 1, $debounce);
        if (function_exists('wpc_worker_unlock')) {
            wpc_worker_unlock('warm_home_gate');
        }

        $registered = true;
        register_shutdown_function(['wps_ic_cache', 'fireHomepageWarm']);
    }


    public static function fireHomepageWarm()
    {
        try {
            if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) {
                wpc_finish_request();
            }


            $jitter_ms = (int) apply_filters('wpc_warm_homepage_jitter_ms', 2000);
            if ($jitter_ms > 0) {
                @usleep(mt_rand(0, $jitter_ms) * 1000);
            }
            $parts = wp_parse_url(home_url('/'));
            if (empty($parts['host'])) {
                return;
            }
            $https = (!empty($parts['scheme']) && $parts['scheme'] === 'https');
            $port  = !empty($parts['port']) ? (int) $parts['port'] : ($https ? 443 : 80);
            $host  = (string) $parts['host'];
            $path  = !empty($parts['path']) ? $parts['path'] : '/';
            if (!class_exists('wps_ic_ajax') || !method_exists('wps_ic_ajax', 'wpc_loopback_open_socket')) {
                return;
            }
            
            
            $req = "GET {$path} HTTP/1.1\r\n"
                 . "Host: {$host}\r\n"
                 . "User-Agent: Mozilla/5.0 (X11; Linux x86_64; rv:120.0) Gecko/20100101 Firefox/120.0\r\n"
                 . "Accept: text/html\r\n"
                 . "X-WPC-Cache-Warm: " . wpc_warm_header_for(($https ? 'https' : 'http') . '://' . $host . $path) . "\r\n"
                 . "Connection: close\r\n\r\n";
            $fp = wps_ic_ajax::wpc_loopback_open_socket($host, $port, $https, 0.2);
            if ($fp) {
                @stream_set_timeout($fp, 0, 100000);
                @fwrite($fp, $req);
                @fclose($fp);
            }
        } catch (\Throwable $e) {
            
        }
    }

    



    private static function is_cache_cleared($hard = false)
    {
        global $wps_ic_cache_cleared;
        if (empty($wps_ic_cache_cleared)) {
            return false;
        }
        return !$hard || $wps_ic_cache_cleared === 'hard';
    }

    private static function is_cf_cache_cleared()
    {
        global $wps_ic_cf_cache_cleared;
        return !empty($wps_ic_cf_cache_cleared);
    }

    public static function wpc_purgeCF($return = false)
    {
        return false; 
    }

    public static function purgeCache()
    {

        self::$options = get_option(WPS_IC_OPTIONS);
        set_transient('wps_ic_purging_cdn', 'true', 10);

        $call = self::$Requests->GET(WPS_IC_KEYSURL, ['action' => 'cdn_purge', 'apikey' => self::$options['api_key'], 'callback' => site_url(), 'hash' => md5(microtime())]);

        
        $cache_dir = WPS_IC_CACHE;
        if (file_exists($cache_dir)) {
            self::removeDirectory($cache_dir);
        }
    }

    private static function mark_cf_cache_cleared()
    {
        global $wps_ic_cf_cache_cleared;
        $wps_ic_cf_cache_cleared = true;
    }

    
    private static function mark_cache_cleared($mode = 'stale')
    {
        global $wps_ic_cache_cleared;
        if ($wps_ic_cache_cleared !== 'hard') {
            $wps_ic_cache_cleared = $mode === 'hard' ? 'hard' : 'stale';
        }
    }

    public static function purgeAllCache()
    {
        if (class_exists('wps_ic_asset_version')) { wps_ic_asset_version::reset(); }
        $cacheHtml = new wps_cacheHtml();
        $cacheHtml->removeCacheFiles('all');
    }

    public static function purgeElementorCache($document)
    {


        $post_id = 0;
        if (is_object($document) && method_exists($document, 'get_post')) {
            $p = $document->get_post();
            if (is_object($p) && !empty($p->ID)) {
                $post_id = (int) $p->ID;
            }
        }

        $cacheHtml = new wps_cacheHtml();


        if ($post_id !== 0 && function_exists('get_post_type') && get_post_type($post_id) === 'elementor_library') {
            if (function_exists('apply_filters') && !apply_filters('wpc_save_purge_defer', true)) {
                $cacheHtml->removeCacheFiles('all');
                self::invalidateCriticalOnSave('all', 'template-save');
                self::purgeEdgeAfterSave([], true);
                return;
            }
            self::wpc_queue_save_purge(0);
            return;
        }


        if ($post_id === 0) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('elementor-save-noid', '', '', []);
            }
            return;
        }

        
        self::wpc_defer_save_purge($post_id);
    }


    public static function purgeEdgeHtmlUrls($urls, $inline = false, $bypassCoalesce = false, $context = '')
    {
        if (wpc_settings_save_active() || !empty($GLOBALS['wpc_settings_save_foreign_purge'])) {
            return wpc_settings_save_queue('edge-urls', [(array) $urls, $bypassCoalesce]);
        }
        $confirmed_run = !empty($GLOBALS['wpc_settings_save_running']);
        if (empty($urls) || !is_array($urls)) {
            return $confirmed_run ? true : null;
        }
        if (function_exists('wpc_purge_request_allowed') && !wpc_purge_request_allowed('edge-html')) {
            if (function_exists('wpc_log_purge_gate')) { wpc_log_purge_gate('edge-html'); }
            return $confirmed_run ? false : null;
        }
        $urls = array_values(array_unique(array_filter(array_map('strval', $urls))));
        $urls = apply_filters('wpc_cf_html_purge_urls', $urls);
        if (empty($urls)) {
            return $confirmed_run ? true : null;
        }


        static $wpc_cf_queued = [];
        $verified_purge = $confirmed_run || ($inline && $context === 'crit-plan-signal');
        $urls = $verified_purge ? array_values($urls) : array_values(array_diff($urls, $wpc_cf_queued));
        if (empty($urls)) {
            return true;
        }
        foreach ($urls as $wpc_qu) {
            $wpc_cf_queued[] = $wpc_qu;
        }

        
        
        
        
        
        
        $coalesce_window = (function_exists('wpc_purge_is_first_party') && wpc_purge_is_first_party())
            ? 0 : (int) apply_filters('wpc_cf_purge_coalesce_s', 60);
        if (!$bypassCoalesce && $coalesce_window > 0 && function_exists('get_transient')) {
            $kept_urls = [];
            $dropped_urls = [];
            foreach ($urls as $candidate_url) {
                if (get_transient('wpc_cfp_' . md5((string) $candidate_url))) {
                    $dropped_urls[] = $candidate_url;
                    continue;
                }
                $kept_urls[] = $candidate_url;
            }
            if ($dropped_urls !== []) {
                self::cfPurgePendingAdd($dropped_urls, 0, $coalesce_window + 5, true);
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('cf-purge-coalesced', '', '', ['dropped' => count($dropped_urls), 'win' => $coalesce_window]);
                }
            }
            if (empty($kept_urls)) {
                return true;
            }
            $urls = $kept_urls;
        }

        $cf = get_option(WPS_IC_CF);
        if (empty($cf['token']) || empty($cf['zone'])) {
            return $confirmed_run ? true : null;
        }

        $claimed = [];
        $held = [];
        $owed_before = $urls;
        if (!$bypassCoalesce && $coalesce_window > 0 && self::cfPurgeKept('off_cf_purge_claim')) {
            $claim = self::cfPurgeClaim($urls);
            $claimed = $claim['claimed'];
            $owed_before = $claim['owed'];
            $folded = array_values(array_diff($urls, $claimed));
            if ($folded !== []) {
                self::cfPurgePendingAdd($folded, 0, $coalesce_window + 5);
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('cf-purge-coalesced', '', '', ['dropped' => count($folded), 'win' => $coalesce_window, 'inflight' => 1]);
                }
            }
            if (empty($claimed)) {
                return true;
            }
            $urls = $claimed;
        } elseif (self::cfPurgeKept('off_cf_purge_claim')) {
            $held = self::cfPurgeHold($urls);
        }

        $send = function () use ($cf, $urls) {
            try {
                if (!class_exists('WPC_CloudflareAPI')) {
                    @(include_once WPS_IC_DIR . 'addons/cf-sdk/cf-sdk.php');
                }
                if (!class_exists('WPC_CloudflareAPI')) {
                    return;
                }
                $sdk = new WPC_CloudflareAPI($cf['token']);
                $ok  = true;


                $tag_reset = self::cfTagResetOnce($sdk, $cf['zone']);
                $cache_tags = [];
                $prefixes = [];
                $root_hosts = [];
                foreach ($urls as $purge_url) {
                    if (function_exists('wpc_cf_url_tag')) {
                        $cache_tags[wpc_cf_url_tag($purge_url)] = 1;
                    }
                    $url_parts = parse_url((string) $purge_url);
                    $host = strtolower((string) (isset($url_parts['host']) ? $url_parts['host'] : ''));
                    $path = trim((string) (isset($url_parts['path']) ? $url_parts['path'] : ''), '/');
                    if ($host !== '' && $path !== '') {
                        $alt_host = (strpos($host, 'www.') === 0) ? substr($host, 4) : ('www.' . $host);
                        $prefixes[$host . '/' . $path]  = 1;
                        $prefixes[$alt_host . '/' . $path] = 1;
                    } elseif ($host !== '') {
                        $root_hosts[$host] = 1;
                    }
                }
                
                
                
                
                
                
                {
                    foreach (array_chunk(array_keys($cache_tags), 100) as $chunk) {
                        $res = $sdk->purgeByTags($cf['zone'], $chunk);
                        $hit = !is_wp_error($res) && !empty($res['success']);
                        
                        
                        if (!$hit && !(is_wp_error($res) && $res->get_error_code() === 'cloudflare_rate_limited')) {
                            $res = $sdk->purgeByTags($cf['zone'], $chunk);
                            $hit = !is_wp_error($res) && !empty($res['success']);
                        }
                        if (!$hit) {
                            $ok  = false;
                            $err = is_wp_error($res) ? $res->get_error_message()
                                : (is_array($res) && !empty($res['errors'][0]['message']) ? $res['errors'][0]['message'] : 'unknown');
                            $plog   = get_option('wpc_purge_debug_log', []);
                            $plog[] = date('Y-m-d H:i:s') . ' | CF tag-purge FAIL (' . count($chunk) . ' tags): ' . substr((string) $err, 0, 120);
                            update_option('wpc_purge_debug_log', array_slice($plog, -20), false);
                        }
                    }

                    foreach (array_chunk(array_keys($prefixes), 30) as $chunk) { 
                        $res = $sdk->purgeByPrefixes($cf['zone'], $chunk);
                        if (is_wp_error($res) || empty($res['success'])) {
                            $ok = false;
                            $prefix_error = is_wp_error($res) ? $res->get_error_message()
                                : (is_array($res) && !empty($res['errors'][0]['message']) ? $res['errors'][0]['message'] : 'unknown');
                            $plog   = get_option('wpc_purge_debug_log', []);
                            $plog[] = date('Y-m-d H:i:s') . ' | CF prefix-belt skip: ' . substr((string) $prefix_error, 0, 100);
                            update_option('wpc_purge_debug_log', array_slice($plog, -20), false);
                            break;
                        }
                    }


                    
                    
                    
                    
                    
                    
                    
                    
                    
                    
                    
                    
                    
                    
                    
                    
                    
                    
                    
                    $escalate = (!$ok || $tag_reset !== '' || self::cfUntaggedServesPossible());
                    if (!$escalate && function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('cf-roothost-skipped', '', '', ['n' => count($root_hosts)]);
                    }
                    if (!empty($root_hosts) && $escalate
                        && apply_filters('wpc_cf_roothost_escalate', true)
                        && self::cfUntaggedServesPossible()
                        && method_exists($sdk, 'purgeByHosts') && !get_transient('wpc_cf_roothost_lock')) {
                        set_transient('wpc_cf_roothost_lock', 1, 10 * MINUTE_IN_SECONDS);
                        $host_set = [];
                        foreach (array_keys($root_hosts) as $root_host) {
                            $host_set[$root_host] = 1;
                            $host_set[(strpos($root_host, 'www.') === 0) ? substr($root_host, 4) : ('www.' . $root_host)] = 1;
                        }
                        $hostRes = $sdk->purgeByHosts($cf['zone'], array_keys($host_set));
                        if (is_wp_error($hostRes) || empty($hostRes['success'])) {
                            $ok = false;
                        }
                    }
                }
                if ($tag_reset !== '') {
                    $plog   = get_option('wpc_purge_debug_log', []);
                    $plog[] = date('Y-m-d H:i:s') . ' | CF tag-transition ' . $tag_reset;
                    update_option('wpc_purge_debug_log', array_slice($plog, -20), false);
                }
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('cf-purge', '', (string) $urls[0], ['n' => count($urls), 'ok' => $ok ? 1 : 0]);
                }
                return $ok;
            } catch (\Throwable $e) {
                
                return false;
            }
        };

        $settle = function () use ($send, $urls, $coalesce_window, $claimed, $owed_before, $held) {
            $sent = $send();
            self::cfPurgeSettle($urls, $sent, $coalesce_window, $claimed, $owed_before, $held);
            return $sent;
        };

        if ($inline) {
            return $settle();
        }
        register_shutdown_function(function () use ($settle) {
            if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) {
                wpc_finish_request();
            }
            $settle();
        });
    }

    const CF_PURGE_PENDING = 'wpc_cf_purge_pending';
    const CF_PURGE_PENDING_EVENT = 'wpc_cf_purge_pending';
    const CF_PURGE_PENDING_TRIES = 3;
    const CF_PURGE_PENDING_CAP = 200;
    const CF_PURGE_INFLIGHT = 'wpc_cf_purge_inflight';
    const CF_PURGE_GAVE_UP = 'wpc_cf_purge_gave_up';
    const CF_PURGE_GAVE_UP_CAP = 50;
    const CF_PURGE_LOCK = 'cf_purge_state';
    const CF_PURGE_CLAIM_TTL = 120;
    const CF_PURGE_NOTICE = 'cf_purge_gave_up';

    private static function cfPurgeKept($cohort)
    {
        return !function_exists('wpc_policy_cohort') || (int) wpc_policy_cohort((string) $cohort) !== 1;
    }

    private static function cfPurgeLocked(callable $work)
    {
        $locked = self::cfPurgeKept('off_cf_owed_lock') && function_exists('wpc_worker_lock') && function_exists('wpc_worker_unlock')
            && wpc_worker_lock(self::CF_PURGE_LOCK, 200);
        if ($locked) { self::cfPurgeFresh(); }
        try {
            return $work();
        } finally {
            if ($locked) { wpc_worker_unlock(self::CF_PURGE_LOCK); }
        }
    }

    private static function cfPurgeFresh()
    {
        if (!function_exists('wp_cache_delete')) { return; }
        $names = [self::CF_PURGE_PENDING, self::CF_PURGE_INFLIGHT];
        foreach ($names as $name) { wp_cache_delete($name, 'options'); }
        if (!function_exists('wp_cache_get') || !function_exists('wp_cache_set')) { return; }
        $missing = wp_cache_get('notoptions', 'options');
        if (!is_array($missing)) { return; }
        $held = false;
        foreach ($names as $name) {
            if (isset($missing[$name])) { unset($missing[$name]); $held = true; }
        }
        if ($held) { wp_cache_set('notoptions', $missing, 'options'); }
    }

    private static function cfPurgeOwed()
    {
        $pending = get_option(self::CF_PURGE_PENDING, []);
        return is_array($pending) ? $pending : [];
    }

    private static function cfPurgeOwedFold(array $pending, array $tries)
    {
        foreach ($tries as $url => $count) {
            $url = (string) $url;
            if ($url === '') { continue; }
            $pending[$url] = max((int) $count, (int) ($pending[$url] ?? 0));
        }
        if (count($pending) > self::CF_PURGE_PENDING_CAP) {
            $pending = array_slice($pending, -self::CF_PURGE_PENDING_CAP, null, true);
        }
        return $pending;
    }

    private static function cfPurgeSchedule($delay)
    {
        if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_single_event') && !wp_next_scheduled(self::CF_PURGE_PENDING_EVENT)) {
            wp_schedule_single_event(time() + max(5, (int) $delay), self::CF_PURGE_PENDING_EVENT);
        }
    }

    private static function cfPurgeClaim(array $urls)
    {
        $claimed = [];
        $owed = [];
        self::cfPurgeLocked(function () use ($urls, &$claimed, &$owed) {
            $map = self::cfPurgeInflightLive();
            $now = time();
            $marked = false;
            foreach ($urls as $url) {
                $key = md5((string) $url);
                if (isset($map[$key])) {
                    $map['d' . $key] = $now;
                    $marked = true;
                    continue;
                }
                $map[$key] = $now;
                $claimed[] = $url;
            }
            if ($claimed !== [] || $marked) {
                update_option(self::CF_PURGE_INFLIGHT, $map, false);
            }
            if ($claimed !== []) {
                $pending = self::cfPurgeOwed();
                foreach ($claimed as $url) {
                    if (isset($pending[(string) $url])) { $owed[] = $url; }
                }
            }
        });
        return ['claimed' => $claimed, 'owed' => $owed];
    }

    private static function cfPurgeInflightLive()
    {
        $map = get_option(self::CF_PURGE_INFLIGHT, []);
        $map = is_array($map) ? $map : [];
        $now = time();
        foreach ($map as $key => $at) {
            if ((int) $at < $now - self::CF_PURGE_CLAIM_TTL) { unset($map[$key]); }
        }
        return $map;
    }

    private static function cfPurgeHolders(array $map)
    {
        $holders = [];
        foreach ($map as $key => $at) {
            $key = (string) $key;
            if (strlen($key) === 32) { $holders[$key] = true; }
            elseif (strlen($key) > 33 && $key[0] === 'b' && $key[33] === '-') { $holders[substr($key, 1, 32)] = true; }
        }
        return $holders;
    }

    private static function cfPurgeHold(array $urls)
    {
        $held = [];
        $token = substr(md5(uniqid('', true)), 0, 8);
        self::cfPurgeLocked(function () use ($urls, $token, &$held) {
            $map = self::cfPurgeInflightLive();
            $now = time();
            foreach ($urls as $url) {
                $key = 'b' . md5((string) $url) . '-' . $token;
                $map[$key] = $now;
                $held[] = $key;
            }
            if ($held !== []) { update_option(self::CF_PURGE_INFLIGHT, $map, false); }
        });
        return $held;
    }

    private static function cfPurgeMarkHeld(array $urls)
    {
        $map = self::cfPurgeInflightLive();
        $holders = self::cfPurgeHolders($map);
        $now = time();
        $marked = false;
        foreach ($urls as $url) {
            $key = md5((string) $url);
            if (isset($holders[$key])) { $map['d' . $key] = $now; $marked = true; }
        }
        if ($marked) { update_option(self::CF_PURGE_INFLIGHT, $map, false); }
    }

    private static function cfPurgeUnclaim(array $urls, array $held = [])
    {
        $map = get_option(self::CF_PURGE_INFLIGHT, []);
        if (!is_array($map)) { return; }
        $changed = false;
        $keys = [];
        foreach ($urls as $url) {
            $key = md5((string) $url);
            $keys[$key] = true;
            if (isset($map[$key])) { unset($map[$key]); $changed = true; }
        }
        foreach ($held as $heldKey) {
            $keys[substr((string) $heldKey, 1, 32)] = true;
            if (isset($map[$heldKey])) { unset($map[$heldKey]); $changed = true; }
        }
        $holders = self::cfPurgeHolders($map);
        foreach (array_keys($keys) as $key) {
            if (!isset($holders[$key]) && isset($map['d' . $key])) { unset($map['d' . $key]); $changed = true; }
        }
        if (!$changed) { return; }
        if ($map === []) { delete_option(self::CF_PURGE_INFLIGHT); } else { update_option(self::CF_PURGE_INFLIGHT, $map, false); }
    }

    private static function cfPurgePendingAdd(array $urls, $tries, $delay, $mark = false)
    {
        $add = [];
        foreach ($urls as $url) { $add[(string) $url] = (int) $tries; }
        self::cfPurgeLocked(function () use ($add, $mark) {
            if ($mark && self::cfPurgeKept('off_cf_purge_claim')) { self::cfPurgeMarkHeld(array_keys($add)); }
            update_option(self::CF_PURGE_PENDING, self::cfPurgeOwedFold(self::cfPurgeOwed(), $add), false);
        });
        self::cfPurgeSchedule($delay);
    }

    private static function cfPurgeSettle(array $urls, $sent, $window, array $claimed = [], $owedBefore = null, array $held = [])
    {
        $owedBefore = is_array($owedBefore) ? $owedBefore : $urls;
        $dropped = 0;
        $retry = false;
        self::cfPurgeLocked(function () use ($urls, $sent, $claimed, $held, $owedBefore, &$dropped, &$retry) {
            $pending = self::cfPurgeOwed();
            $changed = false;
            if ($sent === true) {
                $newer = get_option(self::CF_PURGE_INFLIGHT, []);
                $newer = is_array($newer) ? $newer : [];
                foreach ($owedBefore as $url) {
                    if (isset($newer['d' . md5((string) $url)])) { continue; }
                    if (isset($pending[(string) $url])) { unset($pending[(string) $url]); $changed = true; }
                }
            } elseif ($sent === false) {
                $again = [];
                foreach ($urls as $url) {
                    $tries = (int) ($pending[(string) $url] ?? 0) + 1;
                    if ($tries < self::CF_PURGE_PENDING_TRIES) {
                        $again[(string) $url] = $tries;
                    } else {
                        $dropped++;
                        unset($pending[(string) $url]);
                        $changed = true;
                    }
                }
                if ($again !== []) {
                    $pending = self::cfPurgeOwedFold($pending, $again);
                    $changed = true;
                    $retry = true;
                }
            }
            if ($changed) { update_option(self::CF_PURGE_PENDING, $pending, false); }
            if ($claimed !== [] || $held !== []) { self::cfPurgeUnclaim($claimed, $held); }
        });
        if ($sent === true) {
            foreach ($urls as $url) {
                if ($window > 0) { set_transient('wpc_cfp_' . md5((string) $url), 1, $window); }
            }
            self::cfPurgeGaveUpClear($urls);
            return;
        }
        if ($sent !== false) {
            return;
        }
        if ($dropped > 0) {
            if (function_exists('wpc_cache_first_log')) { wpc_cache_first_log('cf-purge-gave-up', '', '', ['n' => $dropped]); }
            self::cfPurgeGaveUpRaise($urls, $dropped);
        }
        if ($retry) {
            self::cfPurgeSchedule(120);
        }
    }

    private static function cfPurgeGaveUpRaise(array $urls, $count)
    {
        if (!self::cfPurgeKept('off_cf_owed_lock') || !function_exists('wpc_set_state_notice')) {
            return;
        }
        $held = get_option(self::CF_PURGE_GAVE_UP, []);
        $keys = (is_array($held) && isset($held['keys']) && is_array($held['keys'])) ? $held['keys'] : [];
        foreach ($urls as $url) { $keys[md5((string) $url)] = 1; }
        $keys = array_slice($keys, -self::CF_PURGE_GAVE_UP_CAP, null, true);
        update_option(self::CF_PURGE_GAVE_UP, ['at' => time(), 'n' => (int) $count, 'keys' => $keys], true);
        wpc_set_state_notice(self::CF_PURGE_NOTICE, 'warning', __('Some pages could not be cleared from the Cloudflare cache after three attempts, so visitors may still see an older copy of them. Use Purge Cache, or save the page again, to clear them.', 'wp-compress-image-optimizer'), '', '', '');
    }

    private static function cfPurgeGaveUpClear($urls)
    {
        $held = get_option(self::CF_PURGE_GAVE_UP, false);
        if (!is_array($held)) {
            return;
        }
        $keys = (is_array($urls) && isset($held['keys']) && is_array($held['keys'])) ? $held['keys'] : [];
        if (is_array($urls)) {
            foreach ($urls as $url) { unset($keys[md5((string) $url)]); }
        }
        if ($keys !== []) {
            update_option(self::CF_PURGE_GAVE_UP, ['at' => (int) ($held['at'] ?? 0), 'n' => (int) ($held['n'] ?? 0), 'keys' => $keys], true);
            return;
        }
        delete_option(self::CF_PURGE_GAVE_UP);
        if (function_exists('wpc_clear_state_notice')) { wpc_clear_state_notice(self::CF_PURGE_NOTICE); }
    }

    public static function cfPurgeForget()
    {
        self::cfPurgeLocked(function () {
            delete_option(self::CF_PURGE_PENDING);
            delete_option(self::CF_PURGE_INFLIGHT);
        });
        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook(self::CF_PURGE_PENDING_EVENT);
        }
        self::cfPurgeGaveUpClear(null);
    }

    
    public static function cfPurgePendingRun()
    {
        $cf = get_option(WPS_IC_CF);
        $urls = [];
        $busy = false;
        $stop = false;
        $gone = false;
        self::cfPurgeLocked(function () use ($cf, &$urls, &$busy, &$stop, &$gone) {
            $pending = self::cfPurgeOwed();
            if ($pending === []) { $stop = true; return; }
            if (!is_array($cf) || empty($cf['token']) || empty($cf['zone'])) {
                delete_option(self::CF_PURGE_PENDING);
                $stop = true;
                $gone = true;
                return;
            }
            if (self::cfPurgeKept('off_cf_owed_lock')) {
                $map = get_option(self::CF_PURGE_INFLIGHT, []);
                $map = is_array($map) ? $map : [];
                if (isset($map['run']) && (int) $map['run'] >= time() - self::CF_PURGE_CLAIM_TTL) { $busy = true; return; }
                $map['run'] = time();
                update_option(self::CF_PURGE_INFLIGHT, $map, false);
            }
            $urls = array_keys($pending);
        });
        if ($gone) {
            self::cfPurgeForget();
        }
        if ($stop) {
            return null;
        }
        if ($busy) {
            self::cfPurgeSchedule(60);
            return null;
        }
        $sent = self::purgeEdgeHtmlUrls($urls, true, true);
        if (self::cfPurgeKept('off_cf_owed_lock')) {
            self::cfPurgeLocked(function () {
                $map = get_option(self::CF_PURGE_INFLIGHT, []);
                if (is_array($map) && isset($map['run'])) {
                    unset($map['run']);
                    if ($map === []) { delete_option(self::CF_PURGE_INFLIGHT); } else { update_option(self::CF_PURGE_INFLIGHT, $map, false); }
                }
            });
        }
        return $sent;
    }


    public static function cfTagResetOnce($sdk, $zone)
    {
        if (get_option('wpc_cf_tagpurge_reset') === 'v1' || get_transient('wpc_cf_tagreset_backoff')) {
            return '';
        }
        
        
        $wpc_trf = (int) get_option('wpc_cf_tagreset_fail_at');
        if ($wpc_trf && (time() - $wpc_trf) < DAY_IN_SECONDS) {
            return '';
        }
        $h = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
        if ($h === '' || !method_exists($sdk, 'purgeByHosts')) {
            return '';
        }
        
        
        
        
        
        
        
        $image_host = strtolower(trim((string) get_option('ic_custom_cname')));
        if ($image_host === '') {
            $image_host = strtolower(trim((string) get_option('ic_cdn_zone_name')));
        }
        $images_off_host = ($image_host !== '' && strpos($image_host, $h) === false);
        if (!$images_off_host && !apply_filters('wpc_cf_host_purge_when_images_local', false)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('cf-host-purge-skipped', '', '', ['why' => 'images-on-page-host', 'host' => $h]);
            }
            return 'host-reset-skipped';
        }
        if (get_transient('wpc_cf_hostpurge_rl523')) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('cf-host-purge-ratelimited', '', '', ['host' => $h]);
            }
            return 'host-reset-ratelimited';
        }
        set_transient('wpc_cf_hostpurge_rl523', 1, (int) apply_filters('wpc_cf_host_purge_min_interval', HOUR_IN_SECONDS));
        $alt = (strpos($h, 'www.') === 0) ? substr($h, 4) : ('www.' . $h);
        $res = $sdk->purgeByHosts($zone, [$h, $alt]);
        if (!is_wp_error($res) && !empty($res['success'])) {
            update_option('wpc_cf_tagpurge_reset', 'v1', false);
            delete_option('wpc_cf_tagreset_fail_at');
            return 'host-reset';
        }
        update_option('wpc_cf_tagreset_fail_at', time(), false);
        set_transient('wpc_cf_tagreset_backoff', 1, HOUR_IN_SECONDS);
        return 'host-reset-fail';
    }


    public static function cfUntaggedServesPossible()
    {
        

        
        $risk = defined('WP_ROCKET_VERSION') || defined('W3TC') || defined('WPCACHEHOME')
            || defined('WPFC_MAIN_PATH') || defined('BREEZE_VERSION') || defined('CE_VERSION')
            
            
            || defined('WPHB_VERSION');
        return (bool) apply_filters('wpc_cf_untagged_serves_possible', $risk);
    }


    public static function cfPurgeAllHtml($inline = false, $forceHosts = false)
    {
        $confirmed_run = !empty($GLOBALS['wpc_settings_save_running']);
        if (function_exists('wpc_purge_request_allowed') && !wpc_purge_request_allowed('all-html')) {
            if (function_exists('wpc_log_purge_gate')) { wpc_log_purge_gate('all-html'); }
            return $confirmed_run ? false : null;
        }
        $cf = get_option(WPS_IC_CF);
        if (empty($cf['token']) || empty($cf['zone'])) {
            return $confirmed_run ? true : null;
        }
        if (wpc_settings_save_active() || !empty($GLOBALS['wpc_settings_save_foreign_purge'])) {
            return wpc_settings_save_queue('edge-html', [$forceHosts]);
        }
        
        


        static $purgeState = ''; 
        
        
        
        
        static $stickyForceHosts = false;
        if ($forceHosts) { $stickyForceHosts = true; }
        $verified_purge = !empty($GLOBALS['wpc_settings_save_running']);
        if (!$verified_purge && $inline && $purgeState === 'sent') {
            return 'deduped';
        }
        if (!$inline && $purgeState !== '') {
            return true;
        }
        $purgeSource = self::wpc_purge_src();
        $requestUri = isset($_SERVER['REQUEST_URI']) ? substr((string) $_SERVER['REQUEST_URI'], 0, 60) : '';
        $send = function () use ($cf, &$stickyForceHosts, $purgeSource, $requestUri) {
            try {
                if (!class_exists('WPC_CloudflareAPI')) {
                    @(include_once WPS_IC_DIR . 'addons/cf-sdk/cf-sdk.php');
                }
                if (!class_exists('WPC_CloudflareAPI')) {
                    return false;
                }
                $sdk   = new WPC_CloudflareAPI($cf['token']);
                $reset = self::cfTagResetOnce($sdk, $cf['zone']);
                $res   = method_exists($sdk, 'purgeByTags') ? $sdk->purgeByTags($cf['zone'], ['wpc-html']) : null;
                $ok    = !is_wp_error($res) && !empty($res['success']);
                
                if (!$ok && $res !== null && !(is_wp_error($res) && $res->get_error_code() === 'cloudflare_rate_limited')) {
                    $res = $sdk->purgeByTags($cf['zone'], ['wpc-html']);
                    $ok  = !is_wp_error($res) && !empty($res['success']);
                }
                $method  = 'tag';
                $wpc_h   = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
                $wpc_alt = (strpos($wpc_h, 'www.') === 0) ? substr($wpc_h, 4) : ('www.' . $wpc_h);
                if (!$ok && method_exists($sdk, 'purgeByHosts')) {
                    $r2  = $sdk->purgeByHosts($cf['zone'], [$wpc_h, $wpc_alt]);
                    $ok  = !is_wp_error($r2) && !empty($r2['success']);
                    $method = 'hosts-fallback';
                } elseif ($ok && ($stickyForceHosts || self::cfUntaggedServesPossible()) && method_exists($sdk, 'purgeByHosts')) {


                    $r3 = $sdk->purgeByHosts($cf['zone'], [$wpc_h, $wpc_alt]);
                    if (!is_wp_error($r3) && !empty($r3['success'])) {
                        $method .= '+hosts';
                    } else {
                        $method .= '+hosts-FAIL';
                        $ok = false;
                    }
                }
                $backstop = '';
                if (function_exists('wpc_cache_phase_on') && wpc_cache_phase_on('p4') && method_exists($sdk, 'purgeFilesAsync')) {
                    $homeUrl = (string) home_url('/');
                    $homeResult = $sdk->purgeFilesAsync($cf['zone'], array_values(array_unique([$homeUrl, rtrim($homeUrl, '/')])));
                    $backstop = (!is_wp_error($homeResult) && !empty($homeResult['success'])) ? 'ok' : 'fail';
                    $describe = function ($result) {
                        return is_wp_error($result) ? $result->get_error_message()
                            : (is_array($result) && !empty($result['errors'][0]['message']) ? $result['errors'][0]['message'] : (is_array($result) && !empty($result['success']) ? 'success' : 'unknown'));
                    };
                    $plog   = get_option('wpc_purge_debug_log', []);
                    $plog[] = date('Y-m-d H:i:s') . ' | CF html tag-purge ' . ($ok ? 'ok' : 'FAIL') . ' (' . $method . ': ' . substr((string) $describe($res), 0, 80) . ') | home backstop ' . strtoupper($backstop) . ' (' . substr((string) $describe($homeResult), 0, 80) . ')';
                    update_option('wpc_purge_debug_log', array_slice((array) $plog, -20), false);
                }
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('cf-purge-allhtml', '', '', ['ok' => $ok ? 1 : 0, 'method' => $method, 'reset' => $reset, 'src' => $purgeSource, 'uri' => $requestUri, 'backstop' => $backstop]);
                }
                
                
                if ($ok) {
                    self::cfPurgeGaveUpClear(null);
                    $crown = get_option('wpc_cf_purge_verified');
                    if (!is_array($crown) || !isset($crown['method']) || ($crown['via'] ?? '') === 'purge') {
                        update_option('wpc_cf_purge_verified', ['t' => time(), 'm' => $method, 'method' => $method, 'via' => 'purge'], false);
                    }
                }
                return $ok ? ($method . ($reset !== '' ? '+' . $reset : '')) : false;
            } catch (\Throwable $e) {
                return false;
            }
        };
        if ($inline) {
            $purgeState = 'sent';
            return $send();
        }
        $purgeState = 'deferred';
        $wpc_state_ref = &$purgeState;
        register_shutdown_function(function () use ($send, &$wpc_state_ref) {
            if ($wpc_state_ref === 'sent') {
                return;
            }
            $wpc_state_ref = 'sent';
            if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) {
                wpc_finish_request();
            }
            $send();
        });
        return true;
    }


    public static function wpcHtmlUrlList($cap = 0)
    {
        $cap  = $cap > 0 ? (int) $cap : (int) apply_filters('wpc_cf_html_purge_max', 300);
        $urls = [];
        $home = rtrim((string) home_url('/'), '/');
        if ($home !== '') {
            $urls[$home . '/'] = 1;
            $urls[$home]       = 1;
        }
        $trees = [];
        if (defined('WPS_IC_CACHE'))    { $trees[] = rtrim(WPS_IC_CACHE, '/') . '/'; }
        if (defined('WPS_IC_CRITICAL')) { $trees[] = rtrim(WPS_IC_CRITICAL, '/') . '/'; }
        $canSanitize = class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'sanitizeSameHostUrl');
        $dropped = 0;
        foreach ($trees as $tree) {
            foreach ((array) @glob($tree . '*/url.txt') as $f) {
                if (count($urls) >= $cap) { $dropped++; continue; }
                $raw = trim((string) @file_get_contents($f));
                if ($raw === '') { continue; }
                $clean = $canSanitize ? (string) wps_ic_url_key::sanitizeSameHostUrl($raw) : '';
                if ($clean !== '') {
                    $urls[$clean] = 1;
                }
            }
        }
        if ($dropped > 0 && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('cf-scope-capped', '', '', ['kept' => count($urls), 'dropped' => $dropped]);
        }
        return array_keys($urls);
    }

    public static function purgeCDNUpdate($pluginOrUpgrader = null, $hookExtra = null)
    {
        if (self::wpc_defer_hash_bump_during_maintenance()) {
            return;
        }

        if (function_exists('wpc_update_window_open') && get_option('wpc_core_version') !== false) {
            $type = $hookExtra['type'] ?? '';
            $action = $hookExtra['action'] ?? '';
            $reopen = ($type === 'core' && $action === 'update')
                || ($type === 'theme' && in_array($action, ['update', 'install'], true));
            $plugins = is_string($pluginOrUpgrader) ? [$pluginOrUpgrader] : [];
            if ($type === 'plugin' && in_array($action, ['update', 'install'], true)) {
                $plugins = $hookExtra['plugins'] ?? [$hookExtra['plugin'] ?? ''];
                if ($action === 'install' && is_object($pluginOrUpgrader) && is_callable([$pluginOrUpgrader, 'plugin_info'])) {
                    $plugins = array_merge((array) $plugins, [$pluginOrUpgrader->plugin_info()]);
                }
            }
            if (is_array($plugins) && $plugins && defined('WPC_CC_PLUGIN_FILE') && function_exists('plugin_basename')) {
                $ours = plugin_basename(WPC_CC_PLUGIN_FILE);
                foreach ($plugins as $plugin) {
                    if (is_string($plugin) && $plugin !== '' && $plugin !== $ours) {
                        $reopen = true;
                        break;
                    }
                }
            }
            wpc_update_window_open($reopen);
        }

        
        if (class_exists('wps_ic_users')) {
            new wps_ic_users();
        }
        $cacheLogic = new wps_ic_cache();
        $cache = new wps_ic_cache_integrations();

        $oldOptions= $options = get_option(WPS_IC_OPTIONS);
        if (!is_array($options)) $oldOptions = $options = [];

        $cacheLogic->purgeObjectCache();


        
        
        
        if (function_exists('wp_next_scheduled') && !wp_next_scheduled('wpc_v2_postupdate_purge')) {
            wp_schedule_single_event(time() + 5, 'wpc_v2_postupdate_purge');
        }
        if (function_exists('spawn_cron')) {
            wpc_spawn_cron();
        }
        
        if (function_exists('wpc_v2_postupdate_purge_shutdown')) {
            add_action('shutdown', 'wpc_v2_postupdate_purge_shutdown', PHP_INT_MAX);
        }


        $options['lazy_hash'] = substr(md5(microtime(true) . 'lz'), 0, 10);
        if (class_exists('wps_ic_asset_version')) { wps_ic_asset_version::reset(); }

        if (!class_exists('wps_ic_log')) {
            include_once WPS_IC_DIR . 'classes/log.class.php';
        }

        if (class_exists('wps_ic_log')) {
            $log = new wps_ic_log();
            $log->logCachePurging($oldOptions, $options, 'purgeCdnUpdate');
        }

        $options['updated_hash'] = time();
        update_option(WPS_IC_OPTIONS, $options);

        delete_transient('wps_ic_css_cache');
        delete_option('wps_ic_modified_css_cache');
        delete_option('wps_ic_css_combined_cache');


        
        

        
        
        if (defined('LSCWP_V')) {
            do_action('litespeed_purge_all');
        }
        if (defined('WPHB_VERSION')) {
            do_action('wphb_clear_page_cache');
        }

        delete_transient('wps_ic_purging_cdn');
    }

    
    
    
    
    
    
    
    public static function wpc_defer_hash_bump_during_maintenance()
    {
        if (!@file_exists(ABSPATH . '.maintenance')
            || (function_exists('apply_filters') && !apply_filters('wpc_hash_maintenance_guard', true))) {
            delete_option('wpc_hash_maint_tries922');
            return false;
        }
        $tries = (int) get_option('wpc_hash_maint_tries922', 0);
        if ($tries >= 5) {
            delete_option('wpc_hash_maint_tries922');
            return false;
        }
        update_option('wpc_hash_maint_tries922', $tries + 1, false);
        if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
            && !wp_next_scheduled('wpc_update_hash_retry922')) {
            wp_schedule_single_event(time() + 180, 'wpc_update_hash_retry922');
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('hash-bump-deferred-maintenance', '', '', ['try' => $tries + 1]);
        }
        return true;
    }

    public static function updateCSSHash($post_id = 0)
    {
        if (self::wpc_defer_hash_bump_during_maintenance()) {
            return;
        }
        
        if (!is_int($post_id) && !is_string($post_id)) {
            $post_id = 0;
        }

        if (!function_exists('get_option')) {
            require_once ABSPATH . 'wp-admin/includes/option.php';
        }

        if (class_exists('wps_ic_asset_version')) { wps_ic_asset_version::reset(); }

        if (is_multisite()) {
            $current_blog_id = get_current_blog_id();
            switch_to_blog($current_blog_id);
            $oldOptions = $options = get_option(WPS_IC_OPTIONS);



            if (!class_exists('wps_ic_log')) {
                include_once WPS_IC_DIR . 'classes/log.class.php';
            }

            if (class_exists('wps_ic_log')) {
                $log = new wps_ic_log();
                $log->logCachePurging($oldOptions, $options, 'updateCSSHash-MU');
            }

            update_option(WPS_IC_OPTIONS, $options);
        } else {
            
            $cacheLogic = new wps_ic_cache();
            $cacheLogic::removeHtmlCacheFiles($post_id); 

            $oldOptions = $options = get_option(WPS_IC_OPTIONS);


            if (!class_exists('wps_ic_log')) {
                include_once WPS_IC_DIR . 'classes/log.class.php';
            }

            if (class_exists('wps_ic_log')) {
                $log = new wps_ic_log();
                $log->logCachePurging($oldOptions, $options, 'updateCSSHash');
            }

            update_option(WPS_IC_OPTIONS, $options);
        }
    }


    





    public static function deleteFolder($folderPath)
    {
        $folderPath = rtrim((string) $folderPath, '/\\');
        if (@is_link($folderPath) && !wpc_fs_is_plugin_root($folderPath)) {
            wpc_fs_remove_link($folderPath);
            return true;
        }
        if (is_dir($folderPath)) {
            $contents = scandir($folderPath);
            foreach ($contents as $item) {
                if ($item != "." && $item != "..") {
                    $itemPath = $folderPath . DIRECTORY_SEPARATOR . $item;
                    if (is_dir($itemPath)) {
                        self::deleteFolder($itemPath);
                    } else {
                        unlink($itemPath);
                    }
                }
            }

            
            if (is_dir($folderPath)) {
                @rmdir($folderPath);
            }

        }

        return true;
    }


    

    public static function purge_cache_on_post_changes($new_status, $old_status, $post)
    {
        
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (wp_is_post_revision($post->ID)) {
            return;
        }
        if (empty(self::$purge_rules)) {
            self::$purge_rules = get_option('wps_ic_purge_rules');
        }

        if ($new_status == 'publish' || ($old_status == 'publish' && $new_status != 'publish')) {
            if ($new_status == 'publish' && $old_status !== 'publish' && function_exists('wpc_newest_post_note') && self::postIsPublic($post)) {
                wpc_newest_post_note();
            }
            
            if (!empty(self::$purge_rules['post-publish']['all-pages']) && self::$purge_rules['post-publish']['all-pages'] == '1') {
                self::removeHtmlCacheFiles('all');
            } 
            else {
                
                if (!empty(self::$purge_rules['post-publish']['home-page']) && self::$purge_rules['post-publish']['home-page'] == '1') {
                    self::removeHtmlCacheFiles('home');
                }

                
                $cacheHtml = new wps_cacheHtml();

                $listingStale = function_exists('wpc_listing_stale_on') && wpc_listing_stale_on() && function_exists('wpc_purge_is_soft') && wpc_purge_is_soft() && self::postIsPublic($post);
                $listingMarked = ['archive' => 0, 'recent' => 0];

                if (!empty(self::$purge_rules['post-publish']['archive-pages']) && self::$purge_rules['post-publish']['archive-pages'] == '1') {
                    if (!empty(self::$purge_rules['type-lists']['archive-pages'])) {
                        self::$purge_rules['type-lists']['archive-pages'] = self::purgeListingList($cacheHtml, self::$purge_rules['type-lists']['archive-pages'], $listingStale, $listingMarked['archive']);
                    }
                }

                
                if (!empty(self::$purge_rules['post-publish']['recent-posts-widget']) && self::$purge_rules['post-publish']['recent-posts-widget'] == '1') {
                    if (!empty(self::$purge_rules['type-lists']['recent-posts-widget'])) {
                        self::$purge_rules['type-lists']['recent-posts-widget'] = self::purgeListingList($cacheHtml, self::$purge_rules['type-lists']['recent-posts-widget'], $listingStale, $listingMarked['recent']);
                    }
                }
                if ($listingStale && array_sum($listingMarked) > 0 && function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('purge-soft-listing', '', '', ['n' => array_sum($listingMarked), 'list' => implode(',', array_keys(array_filter($listingMarked))), 'archive' => $listingMarked['archive'], 'recent' => $listingMarked['recent']]);
                }
                update_option('wps_ic_purge_rules', self::$purge_rules, false);
            }
        }

    }

    
    private static function purgeListingList($cacheHtml, $urlKeys, $stale, &$marked)
    {
        $kept = [];
        foreach ((array) $urlKeys as $urlKey) {
            $holds = false;
            $marked += self::purgeListingKey($cacheHtml, $urlKey, $stale, $holds);
            if ($stale && $holds && is_string($urlKey) && $urlKey !== '' && !in_array($urlKey, $kept, true)) {
                $kept[] = $urlKey;
            }
        }
        return $kept;
    }

    
    private static function purgeListingKey($cacheHtml, $urlKey, $stale, &$holds)
    {
        $holds = false;
        if (!$stale || !is_string($urlKey) || $urlKey === '') {
            $cacheHtml->removeCacheFilesByKey($urlKey);
            return 0;
        }
        $marked = wps_cacheHtml::wpc_stale_mark_page($urlKey);
        $holds = !empty($marked['holds']);
        return ($marked['renamed'] + $marked['variants']) > 0 ? 1 : 0;
    }

    public function cronPurgeAll()
    {
        self::resetHashes();
        self::removeHtmlCacheFiles();
        self::removeCombinedFiles();
        
    }

    public static function resetHashes()
    {
        if (!function_exists('get_option')) {
            require_once ABSPATH . 'wp-admin/includes/option.php';
        }

        if (class_exists('wps_ic_asset_version')) { wps_ic_asset_version::reset(); }

        if (is_multisite()) {
            $current_blog_id = get_current_blog_id();
            switch_to_blog($current_blog_id);
            $oldOptions = $options = get_option(WPS_IC_OPTIONS);

            if (!class_exists('wps_ic_log')) {
                include_once WPS_IC_DIR . 'classes/log.class.php';
            }

            if (class_exists('wps_ic_log')) {
                $log = new wps_ic_log();
                $log->logCachePurging($oldOptions, $options, 'resetHashes');
            }

            update_option(WPS_IC_OPTIONS, $options);
            restore_current_blog();
        } else {
            $oldOptions = $options = get_option(WPS_IC_OPTIONS);

            if (!class_exists('wps_ic_log')) {
                include_once WPS_IC_DIR . 'classes/log.class.php';
            }

            if (class_exists('wps_ic_log')) {
                $log = new wps_ic_log();
                $log->logCachePurging($oldOptions, $options, 'resetHashes');
            }

            update_option(WPS_IC_OPTIONS, $options);
        }
    }

    

    public static function removeCombinedFiles($post_id = 'all', $post = '', $update = '')
    {
        if (!is_int($post_id) && $post_id !== 'all') {
            $post_id = 'all';
        }
        $cacheHtml = new wps_cacheHtml();
        $cacheHtml->removeCombinedFiles($post_id);
    }

    

    public static function removeCriticalFiles($post_id = 'all', $post = '', $update = '')
    {
        if (!is_int($post_id) && $post_id !== 'all') {
            $post_id = 'all';
        }
        $cacheHtml = new wps_cacheHtml();
        $cacheHtml->removeCriticalFiles($post_id);
    }

    
    
    
    
    
    
    
    public static function wpc_defer_save_purge($post_id)
    {
        if (!is_numeric($post_id)) {
            return;
        }
        $post_id = (int) $post_id;
        if ($post_id <= 0) {
            return;
        }
        if (function_exists('wp_is_post_revision') && wp_is_post_revision($post_id)) {
            return;
        }
        $post_type = function_exists('get_post_type') ? (string) get_post_type($post_id) : '';
        if ($post_type !== '' && in_array($post_type, self::wpc_template_post_types(), true)) {
            self::wpc_purge_all_on_template_change();
            return;
        }
        if (function_exists('apply_filters') && !apply_filters('wpc_save_purge_defer', true)) {
            self::removeHtmlCacheFiles($post_id);
            self::invalidateCriticalOnSave((string) get_permalink($post_id), 'post-save');
            $permalink = get_permalink($post_id);
            self::queueRepushOnPublish($post_id, (string) $permalink);
            if (!empty($permalink)) {
                self::purgeEdgeAfterSave([$permalink], false);
            }
            return;
        }
        self::wpc_queue_save_purge($post_id);
    }

    
    
    
    
    
    
    
    public static function wpc_preserve_measured_artifacts_on_save($on)
    {
        static $preserve_filter = null;
        if (!function_exists('add_filter') || !function_exists('apply_filters')
            || !apply_filters('wpc_save_preserve_measured', true)) {
            return;
        }
        if ($preserve_filter === null) {
            $preserve_filter = function ($keep) {
                $keep   = (array) $keep;
                $keep[] = 'delay.json';
                $keep[] = 'lcp.json';
                
                
                
                
                $keep[] = 'font-subsets.css';
                $keep[] = 'font-below-fold.json';
                $keep[] = 'icon-subsets.css';
                $keep[] = 'fonts_url.txt';
                $keep[] = 'loader-timing.json';
                return array_values(array_unique($keep));
            };
        }
        if ($on) {
            add_filter('wpc_crit_purge_preserve', $preserve_filter);
        } else {
            remove_filter('wpc_crit_purge_preserve', $preserve_filter);
        }
    }

    public static function wpc_template_post_types()
    {
        $t = ['et_template', 'et_theme_builder', 'et_header_layout', 'et_body_layout', 'et_footer_layout',
              'elementor_library', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_block'];
        return (array) (function_exists('apply_filters') ? apply_filters('wpc_template_post_types312', $t) : $t);
    }

    public static function wpc_purge_all_on_template_change()
    {
        if (function_exists('get_transient') && get_transient('wpc_tpl_purge_damp312')) {
            if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_single_event')
                && !wp_next_scheduled('wpc_tpl_purge_all312_ev')) {
                wp_schedule_single_event(time() + 90, 'wpc_tpl_purge_all312_ev');
            }
            return;
        }
        if (function_exists('set_transient')) {
            set_transient('wpc_tpl_purge_damp312', 1, 60);
        }
        if (function_exists('wpc_ucss_invalidate')) {
            wpc_ucss_invalidate();
        }
        self::wpc_queue_save_purge(0);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('template-save-purge-all', '', '', []);
        }
    }

    public static function wpc_purge_all_on_template_change_event()
    {
        if (function_exists('wpc_ucss_invalidate')) {
            wpc_ucss_invalidate();
        }
        self::removeHtmlCacheFiles('all');
        self::invalidateCriticalOnSave('all', 'template-save');
        self::purgeEdgeAfterSave([], true);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('template-save-purge-all-trailing', '', '', []);
        }
    }

    







    private static function purgeEdgeAfterSave(array $urls, $template_saved)
    {
        $purge = function () use ($urls, $template_saved) {
            if ($template_saved) {
                return self::cfPurgeAllHtml();
            }
            $urls = array_values(array_unique(array_filter(array_map('strval', $urls))));
            return $urls === [] ? null : self::purgeEdgeHtmlUrls($urls);
        };
        return function_exists('wpc_purge_first_party') ? wpc_purge_first_party($purge) : $purge();
    }

    public static function wpc_queue_save_purge($post_id)
    {
        if (!isset($GLOBALS['wpc_save_purge_post_ids'])) {
            $GLOBALS['wpc_save_purge_post_ids'] = [];
            if (function_exists('add_action')) {
                add_action('shutdown', ['wps_ic_cache', 'wpc_run_queued_save_purges'], PHP_INT_MAX - 2);
            }
        }
        $GLOBALS['wpc_save_purge_post_ids'][(int) $post_id] = 1;
    }

    
    
    
    
    
    private static function invalidateCriticalOnSave($url_or_all, $reason)
    {
        if (!function_exists('wpc_crit_invalidate')) {
            return;
        }
        $scope = 'all';
        if ($url_or_all !== '' && $url_or_all !== 'all') {
            if (!class_exists('wps_ic_url_key')) {
                return;
            }
            $scope = ltrim((string) (new wps_ic_url_key())->setup($url_or_all), '/');
            if ($scope === '') {
                return;
            }
        }
        wpc_crit_invalidate($scope, $reason, 'stale');
    }

    
    private static function queueRepushOnPublish($post_id, $permalink)
    {
        $post_id = (int) $post_id;
        if ($post_id <= 0 || $permalink === '' || !function_exists('wpc_gen_repush_defer') || !class_exists('wps_ic_url_key')
            || (defined('WP_IMPORTING') && WP_IMPORTING)
            || !function_exists('get_post_status') || get_post_status($post_id) !== 'publish'
            || (function_exists('apply_filters') && !apply_filters('wpc_crit_repush_on_publish', true, $post_id))
            || !wpc_gen_repush_on()
            || (class_exists('wps_ic_plan') && !wps_ic_plan::allows('crit'))) {
            return false;
        }
        $type = function_exists('get_post_type') ? (string) get_post_type($post_id) : '';
        if ($type === '' || (function_exists('is_post_type_viewable') && !is_post_type_viewable($type))) {
            return false;
        }
        $clean = wps_ic_url_key::sanitizeSameHostUrl($permalink);
        $urlKey = $clean === '' ? '' : ltrim((string) (new wps_ic_url_key())->setup($clean), '/');
        if ($urlKey === '' || (function_exists('wpc_crit_generation_off') && wpc_crit_generation_off($urlKey, $clean))
            || !wps_ic_url_key::persistKeyUrl($urlKey, $clean)) {
            return false;
        }
        $at = time() + 150;
        $held = function_exists('wpc_gen_service_hold_until') ? (int) wpc_gen_service_hold_until($urlKey, true) : 0;
        if ($held >= $at && $held < PHP_INT_MAX) {
            $at = $held + 1;
        }
        if (function_exists('wpc_warm_url_queue')) {
            wpc_warm_url_queue($clean, 'publish', time() + 15);
        }
        return wpc_gen_repush_defer($urlKey, $at, 'publish', 'r') > 0;
    }

    public static function wpc_run_queued_save_purges()
    {
        $post_ids = array_keys((array) ($GLOBALS['wpc_save_purge_post_ids'] ?? []));
        if (empty($post_ids)) {
            return;
        }
        $GLOBALS['wpc_save_purge_post_ids'] = [];
        if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) {
            wpc_finish_request();
        }
        if (function_exists('ignore_user_abort')) {
            @wpc_host_call('ignore_user_abort', true);
        }
        if (function_exists('set_time_limit')) {
            @wpc_host_call('set_time_limit', 60);
        }
        $purged_urls = [];
        $template_saved = false;
        $repushed = 0;
        foreach ($post_ids as $post_id) {
            if ($post_id === 0) {
                self::removeHtmlCacheFiles('all');
                self::invalidateCriticalOnSave('all', 'template-save');
                $template_saved = true;
                continue;
            }
            self::removeHtmlCacheFiles($post_id);
            $permalink = get_permalink($post_id);
            self::invalidateCriticalOnSave((string) $permalink, 'post-save');
            if ($repushed < 10 && self::queueRepushOnPublish($post_id, (string) $permalink)) {
                $repushed++;
            }
            if (!empty($permalink)) {
                $purged_urls[] = $permalink;
            }
        }
        self::purgeEdgeAfterSave($purged_urls, $template_saved);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('save-purge-deferred', '', '', ['n' => count($post_ids)]);
        }
    }

    

    public function purgeCDN($purgeJS = true)
    {
        $oldOptions = $options = get_option(WPS_IC_OPTIONS);

        if (empty($options['api_key'])) {
            wp_send_json_error('API Key empty!');
        }

        if (class_exists('wps_ic_asset_version')) { wps_ic_asset_version::reset(); }

        if (!class_exists('wps_ic_log')) {
            include_once WPS_IC_DIR . 'classes/log.class.php';
        }

        if (class_exists('wps_ic_log')) {
            $log = new wps_ic_log();
            $log->logCachePurging($oldOptions, $options, 'purgeCDN');
        }

        $options['updated_hash'] = time();
        update_option(WPS_IC_OPTIONS, $options);

        delete_transient('wps_ic_css_cache');
        delete_option('wps_ic_modified_css_cache');
        delete_option('wps_ic_css_combined_cache');

        set_transient('wps_ic_purging_cdn', 'true', 30);

        $call = self::$Requests->GET(WPS_IC_KEYSURL, ['action' => 'cdn_purge', 'apikey' => $options['api_key']], ['timeout' => 10]);

        
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }

        
        if (defined('LSCWP_V')) {
            do_action('litespeed_purge_all');
        }

        
        if (defined('WPHB_VERSION')) {
            do_action('wphb_clear_page_cache');
        }

        delete_transient('wps_ic_purging_cdn');
    }

    

    public function is_page_cached($pageID)
    {
        if (isset(self::$cache[$pageID]) && !empty(self::$cache[$pageID])) {
            return true;
        } else {
            return false;
        }
    }

    public function is_post_cached($postID)
    {
        if (isset(self::$cache[$postID]) && !empty(self::$cache[$postID])) {
            return true;
        } else {
            return false;
        }
    }

    public function get_cache($ID)
    {
        if (isset(self::$cache[$ID]) && !empty(self::$cache[$ID])) {
            return self::$cache[$ID];
        } else {
            return [];
        }
    }

    


    public static function purgeOnCommentPost($comment_id, $approved)
    {
      if ($approved === 1 || $approved === 'approve') {
        $comment = get_comment($comment_id);
        if ($comment) {
          self::removeHtmlCacheFiles($comment->comment_post_ID);
        }
      }
    }

    



    public static function purgeOnCommentAction($comment_id)
    {
      $comment = get_comment($comment_id);
      if ($comment && $comment->comment_approved == '1') {
        self::removeHtmlCacheFiles($comment->comment_post_ID);
      }
    }

    


    public static function purgeOnCommentStatusChange($new_status, $old_status, $comment)
    {
      if ($new_status !== $old_status) {
        if ($new_status === 'approved' || $old_status === 'approved') {
          self::removeHtmlCacheFiles($comment->comment_post_ID);
        }
      }
    }

}

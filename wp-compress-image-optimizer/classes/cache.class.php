<?php


/**
 * Class - Cache
 * Handles CSS Caching
 */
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
            self::purge_actions();
        }
    }


    /**
     * Purge OPCache and other caches
     */
    public function purgeObjectCache() {
        // (1) PHP OPcache reset — invalidates all cached scripts for this PHP-FPM pool
        if (function_exists('wpc_opcache_refresh')) {
            wpc_opcache_refresh('purge-object');
        }

        // (2) APCu (if used)
        if (function_exists('apcu_clear_cache')) {
            @apcu_clear_cache();
        }

        // (3) WordPress object cache (e.g., Redis or Memcached)
        if (function_exists('wp_cache_flush')) {
            if (function_exists('wpc_object_cache_flush')) { wpc_object_cache_flush('purge-object'); } else { @wp_cache_flush(); }
        }

        // (4) Transients
        if (function_exists('delete_expired_transients')) {
            @delete_expired_transients();
        }
    }


    public static function purge_actions()
    {
        if (!empty($_GET['wpc_action']) && empty($_GET['apikey'])) {
            wp_send_json_error();
        }

        if (!empty($_GET['wpc_action'])) {
            if (!wpc_site_key_matches(wpc_get_string('apikey'))) {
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

        // Rocket - Clear cache
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }

        // Lite Speed
        if (defined('LSCWP_V')) {
            do_action('litespeed_purge_all');
        }

        // HummingBird
        if (defined('WPHB_VERSION')) {
            do_action('wphb_clear_page_cache');
        }

        // Breeze
        self::purgeBreeze();

        // Others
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

    /**
     * Remove the generated store (WPS_IC_CACHE: the processed sheets and scripts, the page copies).
     * The saved pages link sheets from it, so they are retired with it (wpc_saved_pages_retire).
     */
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

    /** True when the settings arm the purge hooks: advanced cache and purge-hooks on, with at least one hook chosen. */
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

                    // List of hooks to also clear crit, combine, new cdn hashes
                    $full_param_hooks = ['switch_theme',
                        'wp_update_nav_menu',
                        'update_option_theme_mods_' . get_option('stylesheet'),
                        'et_core_static_resources_removed',
                        ''];
                    $builder_file_clears = function_exists('wpc_builder_file_clear_hooks') ? wpc_builder_file_clear_hooks() : [];
                    foreach (self::$purge_rules['hooks'] as $hook) {
                        if (isset($builder_file_clears[$hook])) {
                            // Owned by the function the table names (warm.php), which purges hard:
                            // the builder has just deleted the files every cached page links, and
                            // a soft purge would keep serving copies that link them (toulouse
                            // .catholique.fr, 2026-10-01: 114 bb-plugin/cache 404s in a day).
                            continue;
                        }
                        if ($hook === 'et_core_static_resources_removed') {
                            // v7.21.78 — Divi 5 fires this during ORDINARY requests
                            // (LoopHooks::_invalidate_cache, page_resource_auto_clear), not
                            // just builder saves: the full purge on every fire kept falknerei
                            // perpetually cold (crit dir stripped to pointers, 1144 purge
                            // tombstones in one drain). Throttled: one full purge per hour.
                            add_action($hook, ['wps_ic_cache', 'wpc_purge_et_static_throttled'], 10, 0);
                        } elseif (in_array($hook, $full_param_hooks)) {
                            self::purgeHook($hook, 1, 1, 1, 1);
                        } else {
                            // For other hooks only clear cache
                            self::purgeHook($hook);
                        }
                    }

                    //Post publish hooks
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
        // A timer or a foreign plugin clearing its own statics must not strip this site's
        // critical CSS: deleting it leaves every URL rendering unoptimized AND uncacheable
        // until regeneration, which is the state PageSpeed scored at 62 on a site that
        // measures FCP 716ms / LCP 1496ms / CLS 0 with the crit intact.
        self::invalidateCriticalOnSave('all', 'divi-static-removed');
    }

    /**
     * The crit invalidation a default purge hook makes. A theme switch is a wipe: the old crit
     * belongs to the old theme, and the wipe raises the site's removal epoch so the service
     * cannot hand it back. Every other hook can only have changed part of the CSS surface, so
     * it marks the crit stale: the old one keeps serving until the new one lands.
     */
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

    /**
     * Whether a post is one every visitor is served: published, with no password, of a type that has
     * a public page. A post that stops being so is taken out of every layer by purgeUnpublished().
     */
    public static function postIsPublic($post)
    {
        if (!is_object($post) || empty($post->ID) || (string) $post->post_status !== 'publish' || (string) $post->post_password !== '') {
            return false;
        }
        return !function_exists('is_post_type_viewable') || is_post_type_viewable($post->post_type);
    }

    /**
     * The addresses that serve a public post's own content: its pretty permalink (for a page or post
     * that was never public, or is not any more, the address it would have: WordPress answers
     * ?p=<id> for a draft and appends __trashed to a trashed one's name, neither of which was ever
     * cached), the home page when it is the static front page, the pages of a paginated post, its
     * AMP page, and the same address in every language WPML serves it in. Site code adds to the list
     * with the filter wpc_post_public_urls.
     */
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

    /** Whether the service turned the takedown of a post that stops being public off for this site (policy.off_post_takedown). The one reader. */
    public static function takedownOff()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_post_takedown') === 1;
    }

    private static $descendantsBeforeUpdate = [];

    /**
     * The public descendants of a hierarchical post and the addresses each is served at (id => addresses): their copies live
     * under the parent's address, so a parent that is renamed, moved, trashed or deleted takes them with it. At most the
     * foreign-purge cap of them are listed (wpc_foreign_purge_per_request_cap, 20); 'over' says there were more.
     */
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

    /** The descendants past the cap: one hard site-scope purge stands for them (their addresses are not listed). */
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

    /** Before WordPress writes an update: what the post is served as now, which no later hook can rebuild. */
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

    /** After the write: a post that was public and is not, or is at another address, is taken out at the address it was served at. */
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

    /** A status change nothing noted before (a plugin writing the row itself): the address it would have been served at. */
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

    /** A published post deleted outright. */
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

    /**
     * The one owner of "this post's content stopped being public": every address it was served at
     * leaves every layer that can serve it, hard, now, for one post only (the home page, archives and
     * recent-posts lists keep the rules they have). Per address: the page store's folder with the
     * cookie and signed-in variants and the stale copies, the pre-load warm-up's copies, the static
     * mirror, Varnish, Cloudflare by URL and the third-party page caches that purge by URL
     * (wps_ic_cache_integrations::purgeUrlHtml). The removal is our event, so it runs first-party
     * (wpc_purge_first_party): the request gate and the coalescing window do not apply.
     */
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
        // Get the excludes option
        $wpc_excludes = get_option('wpc-excludes', []);

        // Check if per_page_settings exists
        if (!isset($wpc_excludes['per_page_settings']) || empty($wpc_excludes['per_page_settings'])) {
            return;
        }

        // Loop through each page settings
        foreach ($wpc_excludes['per_page_settings'] as $page_id => $settings) {
            // Check if purge_on_new_post is enabled
            if (isset($settings['purge_on_new_post']) && $settings['purge_on_new_post'] !== 'false') {
                self::removeHtmlCacheFiles($page_id);
            }
        }
    }

    // Journal forensics: name the code path + hook behind a purge (only runs on purge events)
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

    /**
     * Which purge a post reaches in the layers in front of its copy within a 60 s window that
     * opens at the first counted post: 'url' for the first wpc_foreign_purge_per_request_cap (20)
     * distinct posts, 'site' for the first post past the cap (one site-scope purge stands for
     * every page after it), 'none' for each later one. A post seen again keeps the answer it got.
     */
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

    /**
     * Sends the one site-scope purge that stands for the posts past the per-window cap: now when
     * shutdown has already fired, otherwise at shutdown.
     */
    private static function foreignPurgeSiteScheduled()
    {
        if (function_exists('did_action') && did_action('shutdown')) {
            self::foreignPurgeSite();
            return;
        }
        add_action('shutdown', ['wps_ic_cache', 'foreignPurgeSite'], PHP_INT_MAX - 1);
    }

    /**
     * The site-scope purge of the layers in front of the page copies, sent for the posts past
     * the per-window cap.
     */
    public static function foreignPurgeSite()
    {
        $cache_integrations = new wps_ic_cache_integrations();
        $cache_integrations->purgeVarnish(0, true);
        wpc_purge_foreign_caches(false, 'post-purge-cap', true);
    }

    /**
     * Removes the plugin's stored page copies and, unless $layers is false, purges the layers in
     * front of them: Varnish, and for one post that page's own layers through the foreign-purge
     * gateway (per URL); only 'all' and 'home' reach the caches that listen on wps_ic_purge_all_cache.
     * $layers false leaves every one of those alone. A soft purge stale-marks the copies; a purge
     * is hard (copies removed) until a hard purge has recorded the running version
     * (wpc_stale43_ver), so right after an update it is hard whatever the caller asked.
     * The scope is one post (a positive id, an int or the digits of one), 'home' (the home page
     * alone) or 'all'. 0 names no post and is 'all', like anything else.
     */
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
        // One purge per request, by mode: a soft purge earlier in the request does not stand in
        // for a hard one. Observed failure (rig, 2026-10-01): Beaver Builder's Clear Cache fired
        // a soft listener first (the integration hook list stored by an older version), the
        // request was marked cleared, and the hard owner at shutdown returned here with every
        // copy still on disk while its receipt said `sitechange-purge {mode:hard}`.
        if (self::is_cache_cleared(!$softPurge)) {

            return;
        }

        // Ask the coalescer before logging: a hard purge that lands inside another one's window is
        // only a stale mark, and receipts it as purge-local-all-coalesced. Logging purge-local-all
        // {mode:hard} first made every coalesced purge read as a second hard purge in the journal.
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
                    $cache_integrations->purgeVarnish(0, true);            // 'all' → full-site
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


        // HIT instead of the full cold render. Non-blocking, debounced, jittered, fail-safe (see method).
        // Scope: whole-cache / home / front-page purges only — a single non-front post purge doesn't warm.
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
        // Loop-guard: a warm render must never schedule another warm.
        if (wpc_warm_request()) {
            return;
        }
        if (defined('WPC_WARM_HOMEPAGE_DISABLE') && WPC_WARM_HOMEPAGE_DISABLE) {
            return;
        }
        if (!apply_filters('wpc_warm_homepage_on_purge', (bool) get_option('wpc_warm_homepage_on_purge', true))) {
            return;
        }
        // Only meaningful when WPC HTML caching is actually ON (else the warm render won't be cached).
        if (!class_exists('wps_cacheHtml')) {
            return;
        }
        $ch = new wps_cacheHtml();
        if (method_exists($ch, 'cacheEnabled') && !$ch->cacheEnabled()) {
            return;
        }
        // The loopback can't land on a Basic-Auth site; the cron/visitor backstop still warms it.
        if (function_exists('wpc_site_has_basic_auth') && wpc_site_has_basic_auth()) {
            return;
        }
        // v7.10.521 — PARITY, same gap .520 closed in wpc_warm_url_fire(): this schedules a
        // LOOPBACK render, so a warm request reaching it can fan out another warm. queue()
        // has always refused; fire() didn't until .520; this never did.
        if (wpc_warm_request()) {
            return;
        }
        // A request that cannot be cached must not trigger a warm: nothing is stored, so the
        // warm would re-fire on every such request. Only a request `no-store` is refused a copy
        // by the store verdict (wpc_store_verdict); a hard refresh's `no-cache` is stored like
        // any visit (dbmwebdesign.de, 2026-09-28).
        $cache_control = strtolower((string) ($_SERVER['HTTP_CACHE_CONTROL'] ?? ''));
        if ($cache_control !== '' && strpos($cache_control, 'no-store') !== false) {
            return;
        }
        if (wpc_settings_save_active()) {
            $registered = (bool) wpc_settings_save_queue('homepage-warm');
            return;
        }
        // Debounce: coalesce a purge burst into one warm per window.
        $debounce = (int) apply_filters('wpc_warm_homepage_debounce_seconds', 30);
        if ($debounce < 1) {
            $debounce = 1;
        }
        // The old comment here claimed "Set BEFORE registering (race-safe)". It was NOT:
        // get_transient()-then-set_transient() is a read-then-write race, and concurrent
        // requests all pass it. GET_LOCK(name,0) is atomic, so exactly one caller wins.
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
            // Browser-like UA (no bot token) so the request caches exactly like a visitor; the
            // X-WPC-Cache-Warm header is what identifies it (loop-guard + disconnect-survival).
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
            // Fail-safe: warming is best-effort. A failure just leaves the page to warm on first visit.
        }
    }

    /**
     * Whether a site-wide purge already ran in this request. $hard asks whether a HARD one did:
     * a request marked by a soft purge still owes a hard one (see removeHtmlCacheFiles).
     */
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
        return false; // dead lane — never wired (audit-confirmed); heavy body skipped


        $cfSettings = get_option(WPS_IC_CF);

        if (!empty($cfSettings)) {
            $zone = $cfSettings['zone'];
            $cfapi = new WPC_CloudflareAPI($cfSettings['token']);
            if ($cfapi) {
                $cfapi->purgeCache($zone);
                sleep(6);
            }
        }

        if ($return) {
            return true;
        } else {
            wp_send_json_success();
        }
    }

    public static function purgeCache()
    {

        self::$options = get_option(WPS_IC_OPTIONS);
        set_transient('wps_ic_purging_cdn', 'true', 10);

        $call = self::$Requests->GET(WPS_IC_KEYSURL, ['action' => 'cdn_purge', 'apikey' => self::$options['api_key'], 'callback' => site_url(), 'hash' => md5(microtime())]);

        // Purge Cached Files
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

    /** 'hard' or 'stale'; a hard mark is never downgraded by a later soft purge. */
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

        // Normal page/post: scope to THIS page — its HTML cache AND its critical CSS.
        self::wpc_defer_save_purge($post_id);
    }


    public static function purgeEdgeHtmlUrls($urls, $inline = false, $bypassCoalesce = false)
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
        $verified_purge = !empty($GLOBALS['wpc_settings_save_running']);
        $urls = $verified_purge ? array_values($urls) : array_values(array_diff($urls, $wpc_cf_queued));
        if (empty($urls)) {
            return true;
        }
        foreach ($urls as $wpc_qu) {
            $wpc_cf_queued[] = $wpc_qu;
        }

        // v7.10.604 — CROSS-REQUEST COALESCE. The static above only dedupes within one request,
        // but ~19 artifact types plus N image variants land for a URL at different times and each
        // landing purges: measured on wpcompress.com, 48.8% of same-URL purges arrive within 10
        // SECONDS of the previous one and 54.8% within 60s (median gap 14s). The second purge
        // inside that window evicts nothing the first did not.
        // A first-party purge (wpc_purge_first_party, defines.php) is never coalesced.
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
                    @include_once WPS_IC_DIR . 'addons/cf-sdk/cf-sdk.php';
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
                // v7.10.670 — ALWAYS the device-clearing path. The old empty($wpc_tags105) branch
                // fell back to purgeFilesAsync (exact-URL files API) — a NO-OP on
                // cache_by_device_type variants AND blind to the tagless static mirror — and it fired
                // whenever wpc_cf_url_tag() (warm.php) was not loaded, so purge safety was
                // load-order-dependent. tag + prefix below both evict device variants + the mirror on
                // every CF plan, and each self-guards on an empty set, so run them unconditionally.
                {
                    foreach (array_chunk(array_keys($cache_tags), 100) as $chunk) {
                        $res = $sdk->purgeByTags($cf['zone'], $chunk);
                        $hit = !is_wp_error($res) && !empty($res['success']);
                        // v7.10.665 — one retry for a TRANSIENT failure, but NEVER on a 429: an
                        // immediate re-fire against a rate-limited bucket only deepens the breach.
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

                    foreach (array_chunk(array_keys($prefixes), 30) as $chunk) { // v7.10.667 CF prefix cap = 30/request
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


                    // v7.10.604 — A HOMEPAGE PURGE MUST NOT WIPE THE ZONE. The homepage has no
                    // path, so it cannot be expressed as a prefix and fell through to
                    // purgeByHosts — purging BOTH hostnames entirely to invalidate one page.
                    // The homepage is also our most-purged URL, so with the 10-minute lock this
                    // was up to 6 whole-site edge wipes an hour: 438 cf-purge in 66.7h on
                    // wpcompress.com, and an edge that can never accumulate hits (HIT 0.104s vs
                    // MISS 1.024s). The tag purge above is already EXACT for that URL.
                    // Escalate on OUTCOME, not on capability: only when the exact purge failed,
                    // or during the untagged-serve transition where old untagged copies really
                    // can still be at the edge.
                    // v7.21.124 — "outcome" must mean COULD AN UNTAGGED COPY REMAIN, not "did
                    // the API say ok": an untagged mirror fill makes the tag purge succeed while
                    // evicting nothing (beucomply: crit landed, tag purge ok, PSI's colo kept a
                    // pre-crit static-serve fill for its full s-maxage=86400 — doctor receipt:
                    // verdict EVICTED + untagged_serve_risk true). Pathed URLs are covered by
                    // the prefix belt regardless of tags; the homepage cannot be expressed as a
                    // prefix, so on untagged-risk sites it must escalate even when the tag API
                    // succeeded. Fire-time still requires a path-less URL in the set, the
                    // untagged-risk check, and the 10-minute root-host lock.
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
                // Edge purge is best-effort; a CF/SDK hiccup must never break the caller.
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

    /** The trailing purge: everything owed goes out in one call, past the coalesce window, counted as an attempt when it fails. */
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
        // Durable fail-state: non-Enterprise zones fail purgeByHosts forever, so the success
        // latch never sets — without this, every purge event re-pays a failing CF call
        $wpc_trf = (int) get_option('wpc_cf_tagreset_fail_at');
        if ($wpc_trf && (time() - $wpc_trf) < DAY_IN_SECONDS) {
            return '';
        }
        $h = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
        if ($h === '' || !method_exists($sdk, 'purgeByHosts')) {
            return '';
        }
        // v7.10.523 — SCOPE THE HOST FALLBACK. CF's purgeByHosts has no content-type filter,
        // so on a site whose images are served from the PAGE host this evicts every image too.
        // The CDN team's read: that is not merely wasted bandwidth — each image drops to cold
        // and re-runs the full relay + encode path, i.e. a self-inflicted origin spike at
        // exactly the moment the site is being purged. A host-wide purge is the single most
        // expensive operation in the system, so it only runs when images demonstrably live
        // somewhere else, and never more than once an hour.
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
        // Breeze + Cache Enabler serve via their own drop-ins with their own headers (no

        // Doctor EVICTED while the button left an untagged homepage fill standing).
        $risk = defined('WP_ROCKET_VERSION') || defined('W3TC') || defined('WPCACHEHOME')
            || defined('WPFC_MAIN_PATH') || defined('BREEZE_VERSION') || defined('CE_VERSION')
            // Hummingbird page cache serves from its own drop-in with its own headers and was
            // missing here, so a CF tag-purge silently missed those copies on every WPHB site.
            || defined('WPHB_VERSION');
        if (!$risk) {
            $settings = get_option(WPS_IC_SETTINGS);
            // Manual static-serve OR the TTFB auto-arm (v7.10.357): both serve zero-PHP
            // mirror HTML that carries no Cache-Tag header, so a CF tag-purge misses those
            // copies — the broad host-purge fallback must fire, or stale HTML pins at edge.
            $risk = (is_array($settings) && !empty($settings['static-serve']) && (string) $settings['static-serve'] === '1')
                || get_option('wpc_ttfb_ss_auto') === '1';
        }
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
        // PER-REQUEST DEDUPE — a Purge-HTML press reaches here twice (purgeAll's integration
        // fan-out + the handler's direct leg): one wpc-html tag purge covers both. The inline


        static $purgeState = ''; // '' | 'deferred' | 'sent'
        // forceHosts is STICKY across same-request calls (captured by-ref into the deferred
        // $send): a later forceHosts=true (e.g. static-serve teardown) must upgrade an
        // already-registered purge whose first call had forceHosts=false — else the +hosts
        // widening the teardown needs is lost to the per-request dedupe. (v7.10.357)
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
                    @include_once WPS_IC_DIR . 'addons/cf-sdk/cf-sdk.php';
                }
                if (!class_exists('WPC_CloudflareAPI')) {
                    return false;
                }
                $sdk   = new WPC_CloudflareAPI($cf['token']);
                $reset = self::cfTagResetOnce($sdk, $cf['zone']);
                $res   = method_exists($sdk, 'purgeByTags') ? $sdk->purgeByTags($cf['zone'], ['wpc-html']) : null;
                $ok    = !is_wp_error($res) && !empty($res['success']);
                // v7.10.665 — retry a transient failure once, but not a 429 (would deepen the breach).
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
                // A successful edge purge IS the crown proof: long edge TTL is safe exactly
                // because purge-on-land works — stamp the verification from the live receipt.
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

    public static function purgeCDNUpdate()
    {
        if (self::wpc_defer_hash_bump_during_maintenance()) {
            return;
        }

        if (function_exists('wpc_update_window_open')) {
            wpc_update_window_open();
        }

        // Add User Capabilities
        $users = new wps_ic_users();
        $cacheLogic = new wps_ic_cache();
        $cache = new wps_ic_cache_integrations();

        $oldOptions= $options = get_option(WPS_IC_OPTIONS);
        if (!is_array($options)) $oldOptions = $options = [];

        $cacheLogic->purgeObjectCache();


        // Full purge runs OFF this request via the deferred event; scheduling it HERE covers
        // background auto-updates (the admin_init one-shot never fires for those) and the
        // update-window gate, which dead-arms an inline purgeAll. spawn closes cron lag.
        if (function_exists('wp_next_scheduled') && !wp_next_scheduled('wpc_v2_postupdate_purge')) {
            wp_schedule_single_event(time() + 5, 'wpc_v2_postupdate_purge');
        }
        if (function_exists('spawn_cron')) {
            wpc_spawn_cron();
        }
        // No cron reliance on the upgrader path either — detach-and-purge at shutdown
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


        // (dead update-window-gated rocket_clean_domain removed — Rocket purge now rides
        // the deferred wpc_v2_postupdate_purge event scheduled above)

        // Cheap server-flag purges fire on EVERY update path — the update-window gate
        // had orphaned these entirely
        if (defined('LSCWP_V')) {
            do_action('litespeed_purge_all');
        }
        if (defined('WPHB_VERSION')) {
            do_action('wphb_clear_page_cache');
        }

        delete_transient('wps_ic_purging_cdn');
    }

    // v7.10.922 — MAINTENANCE-WINDOW HASH GUARD (ridgeway.church, Bricks + custom CDN domain).
    // upgrader_post_install fires while WP's .maintenance file is ACTIVE. Bumping css_hash
    // then changes every ?icv= asset URL, and the CDN zone mints the new keys by pulling
    // origin — which is serving the maintenance page. The zone caches that response under
    // the .css key with max-age=1y immutable: broken CSS pinned until the NEXT hash bump
    // (why the Advanced Cache toggle "fixed" it and cache purges never did). Never bump the
    // hash during maintenance — defer, re-check, bump when origin is healthy.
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
        // TODO: Sometimes $post_id is ObjectClass, does this fix it? (occurs on plugin manual zip update)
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
            // Reset Cache
            $cacheLogic = new wps_ic_cache();
            $cacheLogic::removeHtmlCacheFiles($post_id); // Purge & Preload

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


    /**
     * Deletes a folder and everything in it, dot entries and .purging-* tombstones included. A
     * symbolic link inside it is removed itself and never followed; the folder itself a link is
     * followed when it is one of the plugin's own root directories (wpc_fs_is_plugin_root: the
     * host put it there), otherwise only the link is removed.
     */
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

            // Delete the empty folder
            if (is_dir($folderPath)) {
                @rmdir($folderPath);
            }

        }

        return true;
    }


    // Store cached file

    public static function purge_cache_on_post_changes($new_status, $old_status, $post)
    {
        // Skip conditions - no purging needed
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
            // If configured to clear all pages
            if (!empty(self::$purge_rules['post-publish']['all-pages']) && self::$purge_rules['post-publish']['all-pages'] == '1') {
                self::removeHtmlCacheFiles('all');
            } // Otherwise, selectively clear based on settings
            else {
                // Clear home page if enabled
                if (!empty(self::$purge_rules['post-publish']['home-page']) && self::$purge_rules['post-publish']['home-page'] == '1') {
                    self::removeHtmlCacheFiles('home');
                }

                // Clear archive pages if enabled
                $cacheHtml = new wps_cacheHtml();

                $listingStale = function_exists('wpc_listing_stale_on') && wpc_listing_stale_on() && function_exists('wpc_purge_is_soft') && wpc_purge_is_soft() && self::postIsPublic($post);
                $listingMarked = ['archive' => 0, 'recent' => 0];

                if (!empty(self::$purge_rules['post-publish']['archive-pages']) && self::$purge_rules['post-publish']['archive-pages'] == '1') {
                    if (!empty(self::$purge_rules['type-lists']['archive-pages'])) {
                        self::$purge_rules['type-lists']['archive-pages'] = self::purgeListingList($cacheHtml, self::$purge_rules['type-lists']['archive-pages'], $listingStale, $listingMarked['archive']);
                    }
                }

                // Clear archive pages if enabled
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

    /** Purges every key of one listing list and answers the keys that stay listed: with the switch on, those still holding a stored copy (now stale) once; with it off, none. */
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

    /** A listing page's stored copy goes stale when the site's listing_stale switch is on and the page has a name, else it is deleted; 1 when a stored copy was marked stale. */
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
        // A timer changes no CSS, so it leaves the critical CSS alone.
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

    // Check if cache was cleared already

    public static function removeCombinedFiles($post_id = 'all', $post = '', $update = '')
    {
        if (!is_int($post_id) && $post_id !== 'all') {
            $post_id = 'all';
        }
        $cacheHtml = new wps_cacheHtml();
        $cacheHtml->removeCombinedFiles($post_id);
    }

    // Mark cache as cleared for this request

    public static function removeCriticalFiles($post_id = 'all', $post = '', $update = '')
    {
        if (!is_int($post_id) && $post_id !== 'all') {
            $post_id = 'all';
        }
        $cacheHtml = new wps_cacheHtml();
        $cacheHtml->removeCriticalFiles($post_id);
    }

    // v7.10.920 — SAVE-PATH PURGE DEFERRAL (Elementor 5-9s publishes, double-click Publish).
    // save_post fired two synchronous wipes and elementor/document/after_save a third plus a
    // BLOCKING edge-purge HTTP call, all inside the save request: the customer's telemetry
    // showed admin work done at 588ms and 4.7s more before the response. All save-path purge
    // work now queues per-request (three hooks on one save dedupe to ONE wipe set) and runs
    // at shutdown AFTER fastcgi_finish_request releases the response. Revisions never queue
    // (save_post fires for them; wiping on a revision was pure waste).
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

    // v7.21.56 — a content save is not a measurement change: the save-path crit purge kept
    // deleting the page's measured artifacts (delay.json/lcp.json), so every render until the
    // next gen ran the UNMEASURED delay lane — on Bricks sites that lane delayed the theme's
    // own image-lazy swapper and every data-src image sat on its SVG placeholder for the whole
    // window (ridgeway receipt). Serve-stale doctrine: keep the measured pair through the save
    // purge; warm.php's derived-supersede lane (v7.10.369) replaces them the moment a fresh
    // gen lands, so staleness is bounded by the regen it was already waiting on.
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
                // v7.21.100 — the font subsets are measured artifacts too: a save purge that
                // deletes font-subsets.css/icon-subsets.css re-opens the face race (fallback
                // faces until the next gen lands) exactly like the delay pair re-opened the
                // unmeasured lane. Same serve-stale doctrine, same supersede-on-land bound.
                $keep[] = 'font-subsets.css';
                $keep[] = 'font-below-fold.json';
                $keep[] = 'icon-subsets.css';
                $keep[] = 'fonts_url.txt';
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

    /**
     * The edge half of a content save, the one place a save reaches Cloudflare. A save is our
     * event whatever request carries it, so it runs first-party (wpc_purge_first_party): the
     * request gate refused Elementor's `elementor_ajax` and Quick Edit's `inline-save`, and the
     * edge kept the old page for a day (ticket 12341). A template (header, footer, any Elementor
     * library item) is on every page, so its save purges all edge HTML; it used to purge the
     * homepage alone and every interior page kept the old header at the edge.
     */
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

    // Saves mark crit stale, they never delete it (rosariospadaro PSI 62: every content save
    // deleted the page's critical CSS, so until a fresh crit landed the URL rendered fully
    // unoptimized and uncacheable, which is exactly the state PageSpeed measured: CLS 0.300
    // from a hero pseudo-element settling late, LCP render delay 1,250ms. With crit present the
    // same page measures CLS 0). The old copy serves until the regeneration lands over it.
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

    /** A saved public page: one warm of the page 15 s on and one crit re-push through its repush record 150 s on, reason publish; true when queued. Kill: filter wpc_crit_repush_on_publish. */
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
            @ignore_user_abort(true);
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(60);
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

    // Check if cf cache was cleared already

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

        // Clear cache.
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }

        // Lite Speed
        if (defined('LSCWP_V')) {
            do_action('litespeed_purge_all');
        }

        // HummingBird
        if (defined('WPHB_VERSION')) {
            do_action('wphb_clear_page_cache');
        }

        delete_transient('wps_ic_purging_cdn');
    }

    // Mark cf cache as cleared for this request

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

    /**
     * Purge cache when comment is posted (only if approved)
     */
    public static function purgeOnCommentPost($comment_id, $approved)
    {
      if ($approved === 1 || $approved === 'approve') {
        $comment = get_comment($comment_id);
        if ($comment) {
          self::removeHtmlCacheFiles($comment->comment_post_ID);
        }
      }
    }

    /**
     * Purge cache for any comment action (edit, delete, trash, spam, etc.)
     * Only purges if comment is/was approved
     */
    public static function purgeOnCommentAction($comment_id)
    {
      $comment = get_comment($comment_id);
      if ($comment && $comment->comment_approved == '1') {
        self::removeHtmlCacheFiles($comment->comment_post_ID);
      }
    }

    /**
     * Purge cache when comment status changes
     */
    public static function purgeOnCommentStatusChange($new_status, $old_status, $comment)
    {
      if ($new_status !== $old_status) {
        if ($new_status === 'approved' || $old_status === 'approved') {
          self::removeHtmlCacheFiles($comment->comment_post_ID);
        }
      }
    }

}

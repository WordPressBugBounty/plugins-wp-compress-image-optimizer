<?php

require_once __DIR__ . '/../addons/cache/wpc-fs.php';

class wps_ic_preload_warmup
{


    public static $standaloneWarmup;
    public static $apiUrl;
    public static $warmupVersion;
    public $logFilePath;
    public $logFile;
	public static $criticalCss;

    public function __construct()
    {
        self::$warmupVersion = 'v4/';
        $this->getApiUrl();
        $this->logFilePath = WPS_IC_LOG . 'warmup-log.txt';
        // Lazy-open: this class constructs on every request — opening (and creating) the
        // log file per request was wasted I/O and blocked plugin folder replacement
        $this->logFile = null;
        $this->get_filesystem();
    }


    public function getApiUrl()
    {

        $location = get_option('wps_ic_geo_locate_v2');
        if (empty($location)) {
            $location = $this->geoLocate();
        }

        if (is_object($location)) {
            $location = (array)$location;
        }


        if (isset($location) && !empty($location)) {
            if (is_array($location) && !empty($location['server'])) {
                if (empty($location['continent'])) {
                    self::$apiUrl = 'https://germany.zapwp.net/warmup/';
                } elseif ($location['continent'] == 'CUSTOM') {
                    self::$apiUrl = 'https://' . $location['custom_server'] . '.zapwp.net/warmup/';
                } elseif ($location['continent'] == 'AS' || $location['continent'] == 'IN') {
                    self::$apiUrl = 'https://singapore.zapwp.net/warmup/';
                } elseif ($location['continent'] == 'EU') {
                    self::$apiUrl = 'https://germany.zapwp.net/warmup/';
                } elseif ($location['continent'] == 'OC') {
                    self::$apiUrl = 'https://sydney.zapwp.net/warmup/';
                } elseif ($location['continent'] == 'US' || $location['continent'] == 'NA' || $location['continent'] == 'SA') {
                    self::$apiUrl = 'https://nyc.zapwp.net/warmup/';
                } else {
                    self::$apiUrl = 'https://germany.zapwp.net/warmup/';
                }
            } else {
                self::$apiUrl = 'https://' . $location->server . '/warmup/';
            }
        } else {
            self::$apiUrl = 'https://germany.zapwp.net/warmup/';
        }

        self::$standaloneWarmup = str_replace('warmup', 'standalone_warmup', self::$apiUrl);
        self::$apiUrl .= self::$warmupVersion;

    }


    public function geoLocate()
    {
        if (empty(get_option(WPS_IC_OPTIONS)['api_key'])) {
            return ['country' => 'EU', 'server' => 'frankfurt.zapwp.net'];
        }
        $force_location = get_option('wpc-ic-force-location');
        if (!empty($force_location)) {
            return $force_location;
        }

        $timeout = 30;
        try {
            if (!is_admin() && !(defined('DOING_CRON') && DOING_CRON) && !wp_doing_ajax()) {
                return ['country' => 'EU', 'server' => 'frankfurt.zapwp.net'];
            }
            $timeout = 5;
        } catch (\Throwable $e) {
        }

        $call = wp_remote_get('https://cdn.zapwp.net/?action=geo_locate&domain=' . urlencode(site_url()), ['timeout' => $timeout, 'sslverify' => false, 'user-agent' => WPS_IC_API_USERAGENT]);
        if (wp_remote_retrieve_response_code($call) == 200) {
            $body = wp_remote_retrieve_body($call);
            $body = json_decode($body);

            if ($body->success) {
                update_option('wps_ic_geo_locate_v2', $body->data);

                return $body->data;
            } else {
                update_option('wps_ic_geo_locate_v2', ['country' => 'EU', 'server' => 'frankfurt.zapwp.net']);

                return ['country' => 'EU', 'server' => 'frankfurt.zapwp.net'];
            }
        } else {
            update_option('wps_ic_geo_locate_v2', ['country' => 'EU', 'server' => 'frankfurt.zapwp.net']);

            return ['country' => 'EU', 'server' => 'frankfurt.zapwp.net'];
        }
    }

    public function get_filesystem()
    {
        require_once(ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php');
        require_once(ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php');
        global $wpc_filesystem;

        if (!defined('FS_CHMOD_DIR')) {
            define('FS_CHMOD_DIR', (fileperms(ABSPATH) & 0777 | 0755));
        }

        if (!defined('FS_CHMOD_FILE')) {
            define('FS_CHMOD_FILE', (fileperms(ABSPATH . 'index.php') & 0777 | 0644));
        }

        if (!isset($wpc_filesystem) || !is_object($wpc_filesystem)) {
            $wpc_filesystem = new WP_Filesystem_Direct('');
        }
    }

    public static function isFeatureEnabled($featureName)
    {
        // v7.10.505 — delegate to the single durable reader.
        if (function_exists('wpc_caps_enabled')) {
            return wpc_caps_enabled($featureName);
        }
        $feature = get_transient($featureName . 'Enabled');
        return !(!$feature || $feature == '0');
    }

    public function preloadPage($url)
    {
        $call = wp_remote_post(self::$apiUrl, ['method' => 'POST', 'sslverify' => wpc_service_sslverify(self::$apiUrl), 'user-agent' => WPS_IC_API_USERAGENT, 'body' => ['action' => 'preloadPage', 'apikey' => get_option(WPS_IC_OPTIONS)['api_key'], 'single_url' => $url], 'timeout' => 10]);
    }

    // Filter function to modify search to only search post titles

    public function getPagesForFiltering($post_type, $post_status, $page_number, $offset, $search = '')
    {
        $pages = $this->getPages($post_type, 1, 0, -1, $search);
        $wpc_excludes = get_option('wpc-excludes');
        $url_key_class = new wps_ic_url_key();
        $settings = get_option(WPS_IC_SETTINGS);
        $total_count = 0;
        $filtered_pages = [];
        $start_index = ($page_number - 1) * 10;
        $end_index = $start_index + 10;
	    $criticalCss = new wps_criticalCss();


        $local = get_option('wpc-connectivity-status');

        foreach ($pages as $key => $page) {
            $url = $page['link'];
            $urlKey = $url_key_class->setup($url);
            $cachePath = WPS_IC_CACHE . $urlKey . '/';
            $critPath = WPS_IC_CRITICAL . $urlKey . '/critical_desktop.css';
            $page_excludes = isset($wpc_excludes['page_excludes'][$page['id']]) ? $wpc_excludes['page_excludes'][$page['id']] : [];
            $cacheActive = (!empty($settings['cache']['advanced']) && $settings['cache']['advanced'] == '1' && !isset($page_excludes['advanced_cache'])) || (isset($page_excludes['advanced_cache']) && $page_excludes['advanced_cache'] == '1');

            $hasErrorCode = false;
            if (!empty($page['errors'])) {
                foreach ($page['errors'] as $errorCode) {
                    if (is_numeric($errorCode) && (int)$errorCode >= 300 && (int)$errorCode <= 600) {
                        $hasErrorCode = true;
                        break;
                    }
                }
            }

            $cacheGenerated = '0';
            $critGenerated = '1';
            if ($cacheActive) {
                if (function_exists('gzencode')) {
                    if ((int) @filesize(wpc_copy_present_gzip($cachePath)) > 0) {
                        $cacheGenerated = '1';
                    }
                } else {
                    if (file_exists($cachePath . 'index.html') && filesize($cachePath . 'index.html') > 0) {
                        $cacheGenerated = '1';
                    }
                }
            }

            $doNotCache = false;
            if (!empty($page['errors']['notice'])) {
                $doNotCache = in_array('DONOTCACHEPAGE', $page['errors']['notice']);
            }


            if (!empty($local) && $local == 'failed' && ($cacheGenerated == '1' || $doNotCache)) {
                $preloaded = '1';
            } else {
                $preloaded = '1';


                if (function_exists('wpc_crit_generation_off') && wpc_crit_generation_off($urlKey, $url)) {
                    // Critical CSS is off for this page
                } else {
                    if (!file_exists($critPath)) {
                        $critGenerated = '0';
                        //$preloaded = '0';
                    }
                }

                if (($cacheGenerated == '0' && !$doNotCache) && $cacheActive) {
                    $preloaded = '0';
                }
            }

            $page['preloaded'] = $preloaded;
            $page['critGenerated'] = $critGenerated;
            $page['cacheGenerated'] = $cacheGenerated;
	        $page['critGenerating'] = $criticalCss->criticalRunning($page['id']) ? '1' : '0';

            $optimized = $preloaded === '1';
            $skipped = isset($hasErrorCode) && $hasErrorCode;

            $current_status = $skipped ? 'skipped' : ($optimized ? 'optimized' : 'unoptimized');

            if (in_array($current_status, $post_status)) {
                $total_count++;

                if ($total_count > $start_index && $total_count <= $end_index) {
                    $filtered_pages[] = $page;
                }
            }
        }

        // Return the total count and the filtered subset of pages
        $return = ['total' => $total_count, 'pages' => $filtered_pages];

        return $return;
    }

    public function getPages($post_type, $page, $offset, $limit, $search = '')
    {
        $available_pages = [];
        $exclude_id = [];

        $post_info = get_transient('wpc-post-info');
        if (!is_array($post_info)) $post_info = [];
        $warmup_errors = get_option('wpc-warmup-errors');

        if ($post_type == 'any' || empty($post_type)) {
            $post_type = array_keys(get_post_types(['public' => true]));
            $post_type = array_diff($post_type, ['attachment']);
        } elseif (is_array($post_type)) {
            // v7.10.594 — attachments are low-value on every other path (.530 keeps them out of
            // crit generation, wpc_url_is_low_value keeps them out of dispatch), so an explicit
            // post-type list must not be the one route that still warms them. Arrays only: a
            // scalar $post_type is passed through untouched so callers keep their type.
            $post_type = array_diff($post_type, ['attachment']);
        }


        if (!empty($homePage)) {
            if ($page == 1 && (in_array('page', $post_type)) && (empty($search) || stripos('Home Page', $search) !== false)) {
                if (!isset($post_info[$homePage])) {
                    $post_info[$homePage] = $this->fetchPostInfo($homePage, ' (Home Page)');
                    $post_info[$homePage]['home'] = true;
                }

                if (!empty($search)) {
                    if (stripos($post_info[$homePage]['title'], $search) !== false) {
                        $available_pages[] = $post_info[$homePage];
                    }
                } else {
                    $available_pages[] = $post_info[$homePage];
                }
            }
            $exclude_id[] = $homePage;
        } elseif ($page == 1 && (in_array('page', $post_type)) && (empty($search) || stripos('Home Page', $search) !== false)) {
            $available_pages[] = ['title' => 'Home Page', 'type' => '', 'id' => 'home', 'link' => home_url(), 'home' => true];
            $id = url_to_postid(home_url());
            if ($id > 0) {
                $exclude_id[] = $id;
            }
        }

        if (!empty($postsPage)) {
            if ($page == 1 && (in_array('page', $post_type)) && (empty($search) || stripos('Blog', $search) !== false)) {
                if (!isset($post_info[$postsPage])) {
                    $post_info[$postsPage] = $this->fetchPostInfo($postsPage, ' (Blog)');
                }
                if (!empty($search)) {
                    if (stripos($post_info[$postsPage]['title'], $search) !== false) {
                        $available_pages[] = $post_info[$postsPage];
                    }
                } else {
                    $available_pages[] = $post_info[$postsPage];
                }
            }
            $exclude_id[] = $postsPage;
        }


        $args = ['post_type' => $post_type, 'posts_per_page' => $limit, 'paged' => $page, 'offset' => $offset, 'orderby' => 'ID', 'order' => 'DESC', 'post_status' => 'publish', 'post__not_in' => $exclude_id, 'fields' => 'ids'];

        if (!empty($search)) {
            $args = array_merge($args, ['s' => $search]);


            add_filter('posts_search', [$this, 'search_filter_by_title_only'], 10, 2);
        }


        $query = new WP_Query($args);

        // Remove the filter after the query has executed to prevent affecting other queries
        if (!empty($search)) {
            remove_filter('posts_search', [$this, 'search_filter_by_title_only'], 10);
        }

        $post_ids = $query->posts;

        $post_counter = 0;
        $update_transient = false;
        foreach ($post_ids as $post_id) {
            if (!isset($post_info[$post_id])) {
                $post_info[$post_id] = $this->fetchPostInfo($post_id);
                $update_transient = true;
            }

            $available_pages[] = $post_info[$post_id];

            // Add errors to the current page, if any
            if (isset($warmup_errors[$post_id])) {
                $available_pages[count($available_pages) - 1]['errors'] = $warmup_errors[$post_id];
            }

            $post_counter++;

            // Update the transient every 2000 posts in case the process dies
            if ($post_counter >= 2000 && $update_transient) {
                set_transient('wpc-post-info', $post_info, 3600);
                $post_counter = 0; // Reset counter
            }
        }

        if ($update_transient) {
            set_transient('wpc-post-info', $post_info, 3600);
        }

        return $available_pages;
    }

    private function fetchPostInfo($post_id, $suffix = '')
    {
        return ['title' => get_the_title($post_id) . $suffix, 'type' => get_post_type($post_id), 'id' => $post_id, 'link' => get_permalink($post_id)];
    }

    public function search_filter_by_title_only($search, $wp_query)
    {
        global $wpdb;
        if (!empty($search) && !empty($wp_query->query_vars['search_terms'])) {
            $q = $wp_query->query_vars;
            $n = !empty($q['exact']) ? '' : '%';
            $search = [];
            $searchand = '';

            foreach ((array)$q['search_terms'] as $term) {
                $term = esc_sql($wpdb->esc_like($term));
                // Search title, slug (URL), and post name for smarter URL/page matching
                $search[] = "{$searchand}($wpdb->posts.post_title LIKE '{$n}{$term}{$n}' OR $wpdb->posts.post_name LIKE '{$n}{$term}{$n}')";
                $searchand = ' AND ';
            }
            if (!is_array($q['search_terms']) || count($q['search_terms']) > 1) {
                $search = ' AND (' . implode('', $search) . ')';
            } else {
                $search = ' AND ' . $search[0];
            }
        }
        return $search;
    }

    public function getOptimizationsStatus($post_type = ['page', 'post'], $page = 1, $offset = 0, $limit = 10, $search = '', $id = 'false')
    {
	    $criticalCss = new wps_criticalCss();
        $runningOther = '0';

        if ($id != 'false') {

            $pages[] = $this->fetchPostInfo($id);

        } else {
            $pages = $this->getPages($post_type, $page, $offset, $limit, $search);
        }
        $url_key_class = new wps_ic_url_key();
        $wpc_excludes = get_option('wpc-excludes', []);
        $settings = get_option(WPS_IC_SETTINGS);


        $local = get_option('wpc-connectivity-status');


        foreach ($pages as &$page) {
            if ($page['id'] == 'home') {
                $url = home_url();
            } else {
                $url = get_permalink($page['id']);
            }
            $urlKey = $url_key_class->setup($url);
            $cachePath = WPS_IC_CACHE . $urlKey . '/';
            $critPath = WPS_IC_CRITICAL . $urlKey . '/critical_desktop.css';
            $page_excludes = isset($wpc_excludes['page_excludes'][$page['id']]) ? $wpc_excludes['page_excludes'][$page['id']] : [];
            $cacheActive = (!empty($settings['cache']['advanced']) && $settings['cache']['advanced'] == '1' && !isset($page_excludes['advanced_cache'])) || (isset($page_excludes['advanced_cache']) && $page_excludes['advanced_cache'] == '1');

            $cacheGenerated = '0';
            $critGenerated = '1';
            if ($cacheActive) {
                if (function_exists('gzencode')) {
                    if ((int) @filesize(wpc_copy_present_gzip($cachePath)) > 0) {
                        $cacheGenerated = '1';
                    }
                } else {
                    if (file_exists($cachePath . 'index.html') && filesize($cachePath . 'index.html') > 0) {
                        $cacheGenerated = '1';
                    }
                }
            }

            $doNotCache = false;
            if (!empty($page['errors']['notice'])) {
                $doNotCache = in_array('DONOTCACHEPAGE', $page['errors']['notice']);
            }


            if (!empty($local) && $local == 'failed' && ($cacheGenerated == '1' || $doNotCache)) {
                $preloaded = '1';
            } else {
                $preloaded = '1';


                if (function_exists('wpc_crit_generation_off') && wpc_crit_generation_off($urlKey, $url)) {
                    // Critical CSS is off for this page
                } else {
                    if (!file_exists($critPath)) {
                        $critGenerated = '0';
                        //$preloaded = '0';
                    }
                }

                if (($cacheGenerated == '0' && !$doNotCache) && $cacheActive) {
                    $preloaded = '0';
                }
            }

            $exclude_array = $page_excludes;

            $tests = get_option(WPS_IC_TESTS);

            if (!empty($tests[$urlKey])) {
                $test = $tests[$urlKey];
            } else {
                $test = 'false';
            }

            $running = '0';
            $runningBulk_t = get_transient('wpc-page-optimizations-status');
            if (empty($runningBulk_t)) {
                $runningOther = '0';
            } else if ($runningBulk_t['id'] == $page['id']) {
                $running = '1';
            } else {
                $runningOther = '1';
            }

            global $wpdb;
            $transient_prefix = 'wpc_test_';
            $sql = $wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like('_transient_' . $transient_prefix) . '%');
            $transient_keys = $wpdb->get_col($sql);
            foreach ($transient_keys as $transient_key) {
                $key = str_replace('_transient_', '', $transient_key);
                $value = get_transient($key);
            }


            if (!empty($transient_keys)) {
                if ($key === 'wpc_test_' . $page['id']) {
                    $running = '1';
                } else {
                    $runningOther = '1';
                }
            }

	        $critGenerating = $criticalCss->criticalRunning($page['id']) ? '1' : '0';


            $page = array_merge($page, ['cacheGenerated' => $cacheGenerated, 'critGenerated' => $critGenerated, 'critGenerating' => $critGenerating, 'preloaded' => $preloaded, 'test' => $test, 'running' => $running, 'runningOther' => $runningOther,], $exclude_array);
        }

        return $pages;
    }

    public function getPagesJSON()
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Cache-Control: post-check=0, pre-check=0', false);
        header('Pragma: no-cache');
        header('Content-Type: application/json');

        if (!empty(wpc_get_string('apikey'))) {
            $apikey = sanitize_text_field(wpc_get_string('apikey'));
        } else {
            echo json_encode('no-apikey');
            die();
        }

        if (wpc_site_key_matches($apikey)) {

            $pages = $this->getPagesToOptimize();

            if (empty($pages)) {
                echo json_encode('no-pages');
                die();
            }

            // Every uncached page, so a service that warms from this list can finish. None is
            // advertised as needing critical CSS: a page's crit comes from its own render's kick,
            // under the service's hold, never from a list a remote service works through.
            $page_links = [];
            foreach ($pages['pages'] as $page) {
                $page_links[$page['id']] = ['url' => $page['link'], 'critical' => 'false', 'test' => 'false'];

                if (!empty($page['home'])) {
                    $page_links[$page['id']]['home'] = 'true';
                }
            }

            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('legacy-pages-json', '', '', ['n' => count($page_links)]);
            }
            echo json_encode(['pages' => $page_links]);
            die();
        }

        echo json_encode('no-apikey');
    }

    public function getPagesToOptimize()
    {
        $optimize = get_option('wpc-warmup-selector');
        if ($optimize === false) {
            $optimize = ['page', 'post'];
            update_option('wpc-warmup-selector', $optimize);
        } elseif ($optimize === 'do-not-optimize') {
            return [];
        }

        $pages = $this->getPages($optimize, 1, 0, -1);
        $wpc_excludes = get_option('wpc-excludes');
        $url_key_class = new wps_ic_url_key();
        $settings = get_option(WPS_IC_SETTINGS);


        $local = get_option('wpc-connectivity-status');

        $return = [];
        $return['total'] = count($pages);
        foreach ($pages as $key => $page) {
            $url = $page['link'];
            $urlKey = $url_key_class->setup($url);
            $cachePath = WPS_IC_CACHE . $urlKey . '/';
            $critPath = WPS_IC_CRITICAL . $urlKey . '/critical_desktop.css';
            $page_excludes = isset($wpc_excludes['page_excludes'][$page['id']]) ? $wpc_excludes['page_excludes'][$page['id']] : [];
            $cacheActive = (!empty($settings['cache']['advanced']) && $settings['cache']['advanced'] == '1' && !isset($page_excludes['advanced_cache'])) || (isset($page_excludes['advanced_cache']) && $page_excludes['advanced_cache'] == '1');

            if (!empty($page['errors'])) {
              $hasErrorCode = false;
              foreach ($page['errors'] as $errorType => $errorCode) {
                if (is_numeric($errorCode) && (int)$errorCode >= 300 && (int)$errorCode <= 600) {
                  $hasErrorCode = true;
                  break;
                } else if ($errorType == 'notice' && is_array($errorCode)) {
                  if (in_array('skip', $errorCode)) {  // Changed 'skipped' to 'skip'
                    $hasErrorCode = true;
                    break;
                  }
                }
              }

              if ($hasErrorCode) {
                $return['total'] = $return['total'] - 1;
                unset($pages[$key]);
                continue;
              }
            }

            $cacheGenerated = '0';
            $critGenerated = '1';
            if ($cacheActive) {
                if (function_exists('gzencode')) {
                    if ((int) @filesize(wpc_copy_present_gzip($cachePath)) > 0) {
                        $cacheGenerated = '1';
                    }
                } else {
                    if (file_exists($cachePath . 'index.html') && filesize($cachePath . 'index.html') > 0) {
                        $cacheGenerated = '1';
                    }
                }
            }

            $doNotCache = false;
            if (!empty($page['errors']['notice'])) {
                $doNotCache = in_array('DONOTCACHEPAGE', $page['errors']['notice']);
            }


            if (!empty($local) && $local == 'failed' && ($cacheGenerated == '1' || $doNotCache)) {
                $preloaded = '1';
            } else {
                $preloaded = '1';


                $criticalActive = !(function_exists('wpc_crit_generation_off') && wpc_crit_generation_off($urlKey, $url));

                if ($criticalActive && !file_exists($critPath)) {
                    $critGenerated = '0';
                    //$preloaded     = '0';
                }


                if (($cacheGenerated == '0' && !$doNotCache) && $cacheActive) {
                    $preloaded = '0';
                }
            }


            $pages[$key]['critGenerated'] = $critGenerated;

            if (!empty($page['home'])) {
                $pages[$key]['home'] = true;
            }


            if ($preloaded == '1') {
                unset($pages[$key]);
            }
        }

        $return['unoptimized'] = count($pages);
        $return['pages'] = $pages;


        return $return;
    }

    public function downloadDesktopCrit()
    {

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Cache-Control: post-check=0, pre-check=0', false);
        header('Pragma: no-cache');
        header('Content-Type: application/json');

        if (!empty(wpc_get_string('apikey'))) {
            $apikey = sanitize_text_field(wpc_get_string('apikey'));
        } else {
            echo json_encode('no-apikey');
            die();
        }

        if (!empty(wpc_get_string('id'))) {
            $id = sanitize_text_field(wpc_get_string('id'));
        } else {
            echo json_encode('no-id');
            die();
        }

        if (!empty(wpc_get_string('desktopCritUrl'))) {
            $desktopCritUrl = esc_url(wpc_get_string('desktopCritUrl'));
        } else {
            echo json_encode('no-url');
            die();
        }

        if (wpc_site_key_matches($apikey)) {

            if ($id == 'home') {
                $url = home_url();
            } else {
                $url = get_permalink($id);
            }

            $criticalCSS = new wps_criticalCss($url);
            if (method_exists($criticalCSS, 'saveCriticalWarmup')) { $criticalCSS->saveCriticalWarmup($id, $url, $desktopCritUrl, 'desktop'); }

            echo json_encode(['done']);
            die();
        } else {
            echo json_encode('wrong-apikey');
        }

    }

    public function downloadMobileCrit()
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Cache-Control: post-check=0, pre-check=0', false);
        header('Pragma: no-cache');
        header('Content-Type: application/json');

        if (!empty(wpc_get_string('apikey'))) {
            $apikey = sanitize_text_field(wpc_get_string('apikey'));
        } else {
            echo json_encode('no-apikey');
            die();
        }

        if (!empty(wpc_get_string('id'))) {
            $id = sanitize_text_field(wpc_get_string('id'));
        } else {
            echo json_encode('no-id');
            die();
        }

        if (!empty(wpc_get_string('mobileCritUrl'))) {
            $desktopCritUrl = esc_url(wpc_get_string('mobileCritUrl'));
        } else {
            echo json_encode('no-url');
            die();
        }

        if (wpc_site_key_matches($apikey)) {

            if ($id == 'home') {
                $url = home_url();
            } else {
                $url = get_permalink($id);
            }

            $criticalCSS = new wps_criticalCss($url);
            if (method_exists($criticalCSS, 'saveCriticalWarmup')) { $criticalCSS->saveCriticalWarmup($id, $url, $desktopCritUrl, 'mobile'); }

            echo json_encode(['done']);
            die();
        } else {
            echo json_encode('wrong-apikey');
        }

    }

    public function updateStatus()
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Cache-Control: post-check=0, pre-check=0', false);
        header('Pragma: no-cache');
        header('Content-Type: application/json');

        if (!empty(wpc_get_string('apikey'))) {
            $apikey = sanitize_text_field(wpc_get_string('apikey'));
        } else {
            echo json_encode('no-apikey');
            die();
        }

        if (!empty(wpc_get_string('id'))) {
            $id = sanitize_text_field(wpc_get_string('id'));
        } else {
            echo json_encode('no-id');
            die();
        }


        if (wpc_site_key_matches($apikey)) {

            $oldPageStatus = null;
            $localCacheResponse = null;

            //Check for cache or crit errors/blocking
            $oldStatus = get_transient('wpc-page-optimizations-status');

            if (!empty($oldStatus['id'])) {
                $oldPageStatus = $this->isOptimized($oldStatus['id'], true);
                if ($oldPageStatus['preloaded'] == '0' && empty($oldPageStatus['error_code'])) {
                    if ($oldPageStatus['cacheGenerated'] == 0) {

                        $localCacheResponse = $this->cacheLocally($oldStatus['id']);
                    }
                    if ($oldPageStatus['critGenerated'] == 0) {
                        //What to do with crit?
                    }
                }
            }


            set_transient('wpc-page-optimizations-status', ['id' => $id, 'status' => 'warmup'], 60 * 5);


            //Initialize the return
            $status = $this->isOptimized($id, true);
            $status = array_merge($status, ['oldPageIsOptimized' => $oldPageStatus, 'oldStatus' => $oldStatus, 'cacheLocal' => $localCacheResponse]);
            echo json_encode($status);
            die();
        } else {
            echo json_encode('wrong-apikey');
        }
    }

    public function isOptimized($id, $fullStatus = false)
    {
        $url_key_class = new wps_ic_url_key();
        $wpc_excludes = get_option('wpc-excludes', []);
        $settings = get_option(WPS_IC_SETTINGS);
        $errors = get_option('wpc-warmup-errors', []);


        $local = get_option('wpc-connectivity-status');


        if ($id == 'home') {
            $url = home_url();
        } else {
            $url = get_permalink($id);
        }
        $urlKey = $url_key_class->setup($url);
        $cachePath = WPS_IC_CACHE . $urlKey . '/';
        $critPath = WPS_IC_CRITICAL . $urlKey . '/critical_desktop.css';
        $page_excludes = isset($wpc_excludes['page_excludes'][$id]) ? $wpc_excludes['page_excludes'][$id] : [];
        $cacheActive = (!empty($settings['cache']['advanced']) && $settings['cache']['advanced'] == '1' && !isset($page_excludes['advanced_cache'])) || (isset($page_excludes['advanced_cache']) && $page_excludes['advanced_cache'] == '1');

        $cacheGenerated = '1';
        $critGenerated = '1';
        if ($cacheActive) {
            if (function_exists('gzencode')) {
                if (!((int) @filesize(wpc_copy_present_gzip($cachePath)) > 0)) {
                    $cacheGenerated = '0';
                }
            } else {
                if (!(file_exists($cachePath . 'index.html') && filesize($cachePath . 'index.html') > 0)) {
                    $cacheGenerated = '0';
                }
            }
        }


        $doNotCache = false;
        if (!empty($page['errors']['notice'])) {
            $doNotCache = in_array('DONOTCACHEPAGE', $page['errors']['notice']);
        }

        $hasErrorCode = '0';
        if (!empty($page['errors'])) {
            foreach ($page['errors'] as $errorCode) {
                if (is_numeric($errorCode) && (int)$errorCode >= 300 && (int)$errorCode <= 600) {
                    $hasErrorCode = '1';
                }
            }
        }


        if (!empty($local) && $local == 'failed' && ($cacheGenerated == '1' || $doNotCache || !$cacheActive)) {
            $preloaded = '1';
        } else {
            $preloaded = '1';


            if (function_exists('wpc_crit_generation_off') && wpc_crit_generation_off($urlKey, $url)) {
                // Critical CSS is off for this page
            } else {
                if (!file_exists($critPath)) {
                    $critGenerated = '0';
                    $preloaded = '0';
                }
            }

            if (($cacheGenerated == '0' && !$doNotCache) && $cacheActive) {
                $preloaded = '0';
            }

        }

        if (($cacheGenerated == '0' && !$doNotCache) && $cacheActive) {
            $preloaded = '0';
        }

        if ($fullStatus) {
            return ['critGenerated' => $critGenerated, 'preloaded' => $preloaded, 'error_code' => $hasErrorCode, 'cacheGenerated' => $cacheGenerated, 'doNotCache' => $doNotCache];
        }

        return $preloaded;
    }

    public function cacheLocally($id)
    {
        if ((string) $id === 'home') {
            $url = home_url();
        } else {
            $url = get_permalink($id);
        }

        // Rule: no request leaves without a URL; an id with no permalink is refused here. Observed
        // failure (rig upg and staging, 2026-09-27): every plugin update called
        // wps_ic_cache::preloadPage(0) from updateCSSHash and purgeCDNUpdate (both calls and the
        // method are gone); under PHP 8, 0 == 'home' is false, so get_permalink(0) answered false
        // and wp_remote_get(false) went out. Query Monitor's HTTP
        // collector then threw a TypeError on parse_url(false) at shutdown, which ended the
        // shutdown hook before the update's hard HTML purge (priority 96) ran.
        if (!is_string($url) || $url === '') {
            if (function_exists('wpc_belt_receipt')) {
                wpc_belt_receipt('preload-refused', ['why' => 'no-url', 'id' => substr(is_scalar($id) ? (string) $id : gettype($id), 0, 40)], false, '');
            }
            return 'no-url';
        }

        $args = [
            'redirection' => 0,
        ];
        $started = microtime(true);
        if (wpc_settings_save_pending_invalidation()) {
            return 'save-pending';
        }
        $get = wp_remote_get($url, $args);

        if (is_wp_error($get)) {
            return $get->get_error_message();
        } else {
            if (wp_remote_retrieve_response_code($get) == 200) {
                $body = wp_remote_retrieve_body($get);

                if (!empty($body) && strlen($body) > 100) {
                    $url_key_class = new wps_ic_url_key();
                    $urlKey = $url_key_class->setup($url);
                    if (self::responseIsPublicCopy($get)) {
                        $this->saveCacheLocal($urlKey, $body, $url, self::responseCohortStamp($get), $started);
                    }
                }
            } else if (wp_remote_retrieve_response_code($get) >= 300 && wp_remote_retrieve_response_code($get) < 400) {
                if (substr($url, -1) == '/') {

                    $url = rtrim($url, '/');
                } else {

                    $url .= '/';
                }


                $get = wp_remote_get($url, $args);
                if (is_wp_error($get)) {
                    return $get->get_error_message();
                } else {
                    if (wp_remote_retrieve_response_code($get) == 200) {
                        $body = wp_remote_retrieve_body($get);

                        if (!empty($body) && strlen($body) > 100) {
                            $url_key_class = new wps_ic_url_key();
                            $urlKey = $url_key_class->setup($url);
                            if (self::responseIsPublicCopy($get)) {
                                $this->saveCacheLocal($urlKey, $body, $url, self::responseCohortStamp($get), $started);
                            }
                        }
                    } else {
                        $this->addError($id, wp_remote_retrieve_response_code($get), 'skip');
                        return wp_remote_retrieve_response_code($get);
                    }
                }
            }
        }
        return 'did local cache';
    }

    public function saveCacheLocal($urlKey, $body, $url = null, $cohort = '', $started = null)
    {
        if (function_exists('wpc_page_cache_blocked') && wpc_page_cache_blocked()) {
            return 'blocked';
        }
        if ((string) $urlKey === '') {
            return 'refused';
        }
        $publish = wpc_page_copy_guard($started);
        if (!$publish || wpc_settings_save_pending_invalidation()) {
            return 'save-pending';
        }
        if (!file_exists(WPS_IC_CACHE)) {
            mkdir(rtrim(WPS_IC_CACHE, '/'));
        }

        $cachePath = WPS_IC_CACHE . $urlKey . '/';

        $excludes = get_option('wpc-excludes');
        if (!empty($excludes) && !empty($excludes['cache']) && class_exists('wps_ic_url_key')) {
            if (wps_ic_url_key::requestCacheExcludedBy($excludes['cache'], $url) !== false) {
                return 'excluded';
            }
        }

        if (!file_exists($cachePath)) {
            mkdir(rtrim($cachePath, '/'), 0777, true);
        }


        if (function_exists('gzencode')) {
            $this->saveGzCacheLocal($cachePath, $body, $cohort, $started, class_exists('wps_ic_url_key') && (string) $url !== '' ? wps_ic_url_key::pageIdentity((string) $url, []) : '');
        }

        return 'saved';

    }

    public function addError($id, $error, $type = 'notice')
    {
        $option_key = 'wpc-warmup-errors';
        $new_value = $error;

        $current_errors = get_option($option_key, []);

        if ($type == 'skip') {
            $current_errors[$id][$type] = $error;
        } else {
            if (isset($current_errors[$id][$type])) {
                if (!in_array($new_value, $current_errors[$id][$type])) {
                    $current_errors[$id][$type][] = $new_value;
                }
            } else {
                $current_errors[$id][$type] = [];
                $current_errors[$id][$type][] = $new_value;
            }
        }

        update_option($option_key, $current_errors);
    }

    /**
     * Whether a fetched page may be written as a public copy. The render that answered already
     * took the store verdict and wrote its own copy when one was allowed; a private or no-store
     * answer means it is a local-only copy or none at all, and a public-named file of that body
     * would hand it to the edge.
     */
    private static function responseIsPublicCopy($response)
    {
        $cacheControl = strtolower((string) wp_remote_retrieve_header($response, 'cache-control'));
        return strpos($cacheControl, 'private') === false && strpos($cacheControl, 'no-store') === false;
    }

    private static function responseCohortStamp($response)
    {
        $timing = wp_remote_retrieve_header($response, 'server-timing');
        $timing = is_array($timing) ? implode(',', $timing) : (string) $timing;
        return preg_match('/(?:^|,)\s*wpc-coh;desc="?([0-9a-f]{12})"?\s*(?:,|$)/', $timing, $m) ? $m[1] : '';
    }

    private static function markWarmCopy($body, $final)
    {
        $stored = is_file($final) && function_exists('gzdecode') ? @gzdecode((string) @file_get_contents($final)) : false;
        $pattern = '/<!-- wpc-copy built=[0-9a-f]{12} cfg=([0-9a-f]{12}|unknown) sw=([a-z0-9_,]*) lqip=((?:served|none:[a-z0-9-]{1,40}))(?: jq=((?:deferred|foreign|none:[a-z0-9-]{1,40})))? -->/';
        $strip = '/<!-- wpc-copy [^>]*-->/';
        if (!is_string($stored) || !preg_match($pattern, $stored, $kept) || preg_replace($strip, '', $stored) !== preg_replace($strip, '', $body)) {
            return wpc_copy_mark($body);
        }
        $before = [array_key_exists('wpc_copy_inputs', $GLOBALS), isset($GLOBALS['wpc_copy_inputs']) ? $GLOBALS['wpc_copy_inputs'] : null, array_key_exists('wpc_copy_lqip', $GLOBALS), isset($GLOBALS['wpc_copy_lqip']) ? $GLOBALS['wpc_copy_lqip'] : null, array_key_exists('wpc_copy_jq', $GLOBALS), isset($GLOBALS['wpc_copy_jq']) ? $GLOBALS['wpc_copy_jq'] : null];
        $GLOBALS['wpc_copy_inputs'] = ['cfg' => $kept[1], 'sw' => $kept[2]];
        $GLOBALS['wpc_copy_lqip'] = $kept[3];
        if (isset($kept[4]) && $kept[4] !== '') { $GLOBALS['wpc_copy_jq'] = $kept[4]; }
        $marked = wpc_copy_mark($body);
        if ($before[0]) { $GLOBALS['wpc_copy_inputs'] = $before[1]; } else { unset($GLOBALS['wpc_copy_inputs']); }
        if ($before[2]) { $GLOBALS['wpc_copy_lqip'] = $before[3]; } else { unset($GLOBALS['wpc_copy_lqip']); }
        if ($before[4]) { $GLOBALS['wpc_copy_jq'] = $before[5]; } else { unset($GLOBALS['wpc_copy_jq']); }
        return $marked;
    }

    public function saveGzCacheLocal($cachePath, $body, $cohort = '', $started = null, $identity = '')
    {
        if (function_exists('wpc_page_cache_blocked') && wpc_page_cache_blocked()) {
            return;
        }
        $publish = wpc_page_copy_guard($started);
        if (!$publish || wpc_settings_save_pending_invalidation()) {
            return;
        }
        if (function_exists('wpc_p2_marker_file') && function_exists('wpc_p2_settle')) {
            $holdKey = basename(rtrim((string) $cachePath, '/'));
            if (is_file(wpc_p2_marker_file($holdKey)) && wpc_p2_settle($holdKey, false, false) === 'pending') {
                return;
            }
        }

        if (function_exists('wpc_identity_claim')) {
            wpc_identity_claim($cachePath, $identity);
        }
        $final = $cachePath . 'index.html' . '_gzip';
        if (function_exists('wpc_copy_mark')) {
            $body = self::markWarmCopy($body, $final);
        }
        $names = function_exists('wpc_copy_names') ? wpc_copy_names($cachePath, '', '') : null;
        if ($names !== null && @is_file($names['br'])) {
            @unlink($names['br']);
            @unlink($names['br'] . 'tail');
        }
        $tmp   = $final . '.tmp.' . getmypid() . '.' . substr(md5(uniqid('', true)), 0, 8);
        $fp = @fopen($tmp, 'w+');
        if ($fp === false) {
            return;
        }
        $preloadUntil = wpc_copy_preload_until($body);
        $wasDated = $preloadUntil !== 0;
        $bytes = wpc_gzip_copy_bytes($tmp, $body, $preloadUntil);
        $complete = is_string($bytes) && fwrite($fp, $bytes) === strlen($bytes);
        if (!fclose($fp) || !$complete || !@rename($tmp, $final)) {
            @unlink($tmp);
        } else {
            if ($names !== null && function_exists('wpc_fs_put')) {
                wpc_fs_put($names['md5'], md5($body));
            }
            if (function_exists('wpc_copy_links_record')) {
                wpc_copy_links_record($cachePath . 'links.txt', $body);
            }
            if (function_exists('wpc_served_head_record') && $names !== null) {
                wpc_served_head_record($names['head'], $body, '', $final);
            }
            if (function_exists('wpc_copy_settle')) {
                if ($wasDated && $preloadUntil === 0 && $cohort !== '' && $cohort === wpc_cohort_stamp_now()) {
                    $cohort = wpc_cohort_stamp_now('preload_measured_only');
                }
                wpc_copy_settle($cachePath, '', '', '', (string) $cohort, wpc_copy_link_header_stored($body));
            }
        }
    }

    public function stopOptimizations()
    {

      delete_transient('wpc-page-optimizations-status');
      if (function_exists('wpc_warm_run_stop')) {
          wpc_warm_run_stop();
      }
      wp_send_json_success();


    }

    public function deliverError()
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Cache-Control: post-check=0, pre-check=0', false);
        header('Pragma: no-cache');
        header('Content-Type: application/json');

        if (!empty(wpc_get_string('apikey'))) {
            $apikey = sanitize_text_field(wpc_get_string('apikey'));
        } else {
            echo json_encode('no-apikey');
            die();
        }

        if (!empty(wpc_get_string('id'))) {
            $id = sanitize_text_field(wpc_get_string('id'));
        } else {
            echo json_encode('no-id');
            die();
        }

        if (!empty(wpc_get_string('errorCode'))) {
            $errorCode = sanitize_text_field(wpc_get_string('errorCode'));
        } else {
            echo json_encode('no-error');
            die();
        }


        if (wpc_site_key_matches($apikey)) {

            $this->addError($id, $errorCode, 'skip');

            echo json_encode(['done']);
            die();
        } else {
            echo json_encode('wrong-apikey');
        }
    }


    public function optimizeSingle($id, $test = true, $dash = false, $reply = true)
    {

        if ($id == 'home') {
            $url = home_url();
            $is_home = 'true';
        } else {
            $url = get_permalink($id);

            $normalized_url = preg_replace('#^https?://(www\.)?#', '', rtrim($url, '/'));
            $normalized_home_url = preg_replace('#^https?://(www\.)?#', '', rtrim(home_url(), '/'));

            if ($normalized_url == $normalized_home_url) {
                $is_home = 'true';
            } else {
                $is_home = 'false';
            }
        }

        $page_links[$id] = ['url' => $url, 'test' => $test, 'home' => $is_home, 'dash' => $dash];

        $action = 'createQueue';
        if ($id == 'home') {
            $action = 'createQueue';
        }

        $warmup = new wps_ic_preload_warmup();
        if ($dash) {
            $warmup->writeLog('Starting warmup.');
            $call = wp_remote_post(self::$standaloneWarmup, ['method' => 'POST', 'sslverify' => wpc_service_sslverify(self::$standaloneWarmup), 'user-agent' => WPS_IC_API_USERAGENT, 'body' => ['action' => $action, 'url' => $url, 'apikey' => get_option(WPS_IC_OPTIONS)['api_key'], 'id' => $id, 'critical' => 'true', 'test' => 'true'], 'timeout' => 120]);
        } else {

            $errors = get_option('wpc-warmup-errors', []);


            if (isset($errors[$id])) {
                unset($errors[$id]);
                update_option('wpc-warmup-errors', $errors);
            }
            $call = wp_remote_post(self::$apiUrl, ['method' => 'POST', 'sslverify' => wpc_service_sslverify(self::$apiUrl), 'user-agent' => WPS_IC_API_USERAGENT, 'body' => ['action' => $action, 'pages' => json_encode($page_links), 'apikey' => get_option(WPS_IC_OPTIONS)['api_key']], 'timeout' => 30]);

        }

        if (is_wp_error($call)) {
            $warmup->writeLog('Got ' . $call->get_error_message());
            if (!$reply) {
                return false;
            }
            wp_send_json_error($call->get_error_message());
        }

        $transient = false;
        if (wp_remote_retrieve_response_code($call) == 200) {
            $response_body = wp_remote_retrieve_body($call);
            $warmup->writeLog('Got ' . $response_body);
            $response_body = json_decode($response_body, true);
            if (($response_body['success'] ?? false) == 'true') {
                $transient = set_transient('wpc-page-optimizations-status', ['id' => $id, 'status' => 'warmup'], 60 * 5);


                set_transient('wpc_test_' . $id, 'started', 60);
                set_transient('wpc_initial_test', 'running', 5 * 60);
                //

            } else {

            }

            if ($dash && !empty($response_body['testID'])) {
                $warmupLog = get_option(WPC_WARMUP_LOG_SETTING, []);
                $warmupLog[$response_body['testID']] = ['started' => date('Y-m-d H:i:s')];
                update_option(WPC_WARMUP_LOG_SETTING, $warmupLog);
            }
        } else {
            $warmup->writeLog('Got ' . wp_remote_retrieve_response_code($call) . ': ' . wp_remote_retrieve_body($call));
            if (!$reply) {
                return false;
            }
            wp_send_json_error(print_r($call, true));
        }

        if (!$reply) {
            return (bool) $transient;
        }
        wp_send_json_success($transient);
    }

    public function writeLog($message)
    {
        if (!$this->logFile) {
            $this->logFile = @fopen($this->logFilePath, 'a');
        }
        if ($this->logFile) {
            fwrite($this->logFile, "[" . date('d.m.Y H:i:s') . "] " . $message . "\r\n");
        }
    }

    public function resetTest($id, $retest = false, $return = true)
    {
        $call = wp_remote_post(self::$apiUrl, ['timeout' => 5, 'blocking' => true, 'body' => ['id' => 'home', 'url' => home_url(), 'apikey' => get_option(WPS_IC_OPTIONS)['api_key'], 'action' => 'resetTest'], 'sslverify' => wpc_service_sslverify(self::$apiUrl), 'user-agent' => WPS_IC_API_USERAGENT]);
    }

    public function doTestRemote($id, $retest = false, $return = true)
    {
        if ($id == 'home') {
            $url = home_url();
        } else {
            $url = get_permalink($id);
        }

        $url_key_class = new wps_ic_url_key();
        $urlKey = $url_key_class->setup($url);
        $urlKey = sanitize_title($urlKey);

        set_transient('wpc_test_' . $id, 'started', 60);
        set_transient('wpc_initial_test', 'running', 5 * 60);

        $results = get_option(WPS_IC_TESTS, []);
        if ($retest === false) {
            if (!empty($results[$urlKey])) {
                wp_send_json_success($results[$urlKey]);
            }
        }

        $call = wp_remote_post(self::$apiUrl, ['timeout' => 5, 'blocking' => true, 'body' => ['id' => $id, 'url' => $url, 'apikey' => get_option(WPS_IC_OPTIONS)['api_key'], 'action' => 'doTestRemote'], 'sslverify' => wpc_service_sslverify(self::$apiUrl), 'user-agent' => WPS_IC_API_USERAGENT]);

        wp_send_json_success('waiting');
    }

    public function doTest($id, $retest = false, $return = true)
    {
        if ($id == 'home') {
            $url = home_url();
        } else {
            $url = get_permalink($id);
        }

        $url_key_class = new wps_ic_url_key();
        $urlKey = $url_key_class->setup($url);

        set_transient('wpc_test_' . $id, 'started', 60);

        $results = get_option(WPS_IC_TESTS, []);
        if ($retest === false) {
            if (!empty($results[$urlKey])) {
                wp_send_json_success($results[$urlKey]);
            }
        } else {
            $results[$urlKey] = [];
            update_option(WPS_IC_TESTS, $results);
        }

        $call = wp_remote_post(self::$apiUrl, ['timeout' => (int) apply_filters('wpc_dotest_timeout', 20), 'blocking' => true, 'body' => ['id' => $id, 'url' => $url, 'apikey' => get_option(WPS_IC_OPTIONS)['api_key'], 'action' => 'doTest'], 'sslverify' => wpc_service_sslverify(self::$apiUrl), 'user-agent' => WPS_IC_API_USERAGENT]);

        delete_transient('wpc_test_' . $id);

        if (wp_remote_retrieve_response_code($call) == 200) {
            $body = wp_remote_retrieve_body($call);
            $decodedBody = json_decode($body, true);

            if (!empty($decodedBody['success']) && $decodedBody['success'] == 'true') {
                // Update the option with new results
                $results = get_option(WPS_IC_TESTS, []);
                $results[$urlKey] = $decodedBody['data'];
                update_option(WPS_IC_TESTS, $results);
                if ($return) {
                    wp_send_json_success($decodedBody['data']);
                } else {
                    return $urlKey;
                }
            }
        }

        if ($return) {
            if (is_wp_error($call)) {
                $call = $call->get_error_messages();
            }
            wp_send_json_error([self::$apiUrl, ['id' => $id, 'url' => $url, 'action' => 'doTest']], print_r($call, true));
        }

        return false;
    }

    public function doTestLCP($id, $retest = false)
    {
        if ($id == 'home' || empty($id)) {
            $url = home_url();
        } else {
            $url = get_permalink($id);
        }
        $url_key_class = new wps_ic_url_key();
        $urlKey = $url_key_class->setup($url);

        set_transient('wpc_test_' . $id, 'started', 60);

        $results = get_option(WPS_IC_TESTS, []);
        if ($retest === false) {
            if (!empty($results[$urlKey])) {
                wp_send_json_success($results[$urlKey]);
            }
        } else {
            $results[$urlKey] = [];
            update_option(WPS_IC_TESTS, $results);
        }

        $call = wp_remote_post(self::$apiUrl, ['timeout' => (int) apply_filters('wpc_dotestlcp_timeout', 20), 'blocking' => true, 'body' => ['id' => $id, 'url' => $url, 'apikey' => get_option(WPS_IC_OPTIONS)['api_key'], 'action' => 'doTestLCP'], 'sslverify' => wpc_service_sslverify(self::$apiUrl), 'user-agent' => WPS_IC_API_USERAGENT]);

        delete_transient('wpc_test_' . $id);
        if (wp_remote_retrieve_response_code($call) == 200) {
            $body = wp_remote_retrieve_body($call);
            $decodedBody = json_decode($body, true);
            if (!empty($decodedBody['success']) && $decodedBody['success'] == 'true') {
                // Update the option with new results
                $results = get_option(WPS_IC_TESTS, []);
                $results[$urlKey] = $decodedBody['data'];

                if (!empty($results[$urlKey]['preloads'])) {
                    $cache = new wps_ic_cache_integrations();
                    $cache::purgeAll($urlKey);

                    // Process desktop preloads
                    $preloads = get_option('wps_ic_preloads', []);
                    unset($preloads['lcp']);

                    $desktopPreload = stripslashes($results[$urlKey]['preloads']['desktop']);

                    #$preloads = array_map('stripslashes', $preloads);
                    #if (!in_array($desktopPreload, $preloads)) {
                    if (!empty($desktopPreload) && $desktopPreload !== 'none') {
                        $preloads['lcp'] = $desktopPreload;
                    }
                    #}

                    #$preloadsArray = array_map('trim', $preloads);
                    // Apply trim using a foreach loop to avoid losing the 'lcp' key
                    foreach ($preloads as $key => $value) {
                        if (empty($value)) unset($preloads[$key]);
                        $preloads[$key] = trim($value); // Trimming values while keeping associative keys
                    }
                    update_option('wps_ic_preloads', $preloads);

                    // Process mobile preloads
                    $preloadsMobile = get_option('wps_ic_preloadsMobile', []);
                    unset($preloadsMobile['lcp']);

                    $mobilePreload = stripslashes($results[$urlKey]['preloads']['mobile']);

                    $preloadsMobile = array_map('stripslashes', $preloadsMobile);
                    #if (!in_array($mobilePreload, $preloadsMobile)) {
                    if (!empty($mobilePreload) && $mobilePreload !== 'none') {
                        $preloadsMobile['lcp'] = $mobilePreload;
                    }
                    #}

                    #$preloadsArray = array_map('trim', $preloadsMobile);
                    // Apply trim using a foreach loop to avoid losing the 'lcp' key
                    foreach ($preloadsMobile as $key => $value) {
                        if (empty($value)) unset($preloadsMobile[$key]);
                        $preloadsMobile[$key] = trim($value); // Trimming values while keeping associative keys
                    }
                    update_option('wps_ic_preloadsMobile', $preloadsMobile);

                }

                update_option(WPS_IC_TESTS, $results);
                if (function_exists('wpc_warm_url_queue')) {
                    wpc_warm_url_queue($url, 'lcp-test');
                }

                wpc_diag_sleep(10, 'dotestlcp');

                $status = get_transient('wpc-page-optimizations-status');
                if ($status !== false && $status['id'] !== $id) {

                } else {
                    delete_transient('wpc-page-optimizations-status');
                }

                wp_send_json_success($decodedBody['data']);
            }
        }

        wp_send_json_error([self::$apiUrl, ['id' => $id, 'url' => $url, 'action' => 'doTestLCP']], $call);
    }

    public function get_optimization_status()
    {
        $run = function_exists('wpc_warm_run_status') ? wpc_warm_run_status() : ['live' => false];
        if (!empty($run['live'])) {
            // The id moves with every page cached, which is what makes the settings page redraw
            // its table while the run progresses.
            return [
                'id'        => 'warm-run-' . $run['done'],
                'status'    => 'warmup',
                'mode'      => 'local',
                'run'       => $run,
                'pageTitle' => '',
                'runText'   => sprintf('Caching %d of %d pages… (≈ 4 per minute; continues in the background)',
                    min($run['total'], $run['done'] + 1), $run['total']),
            ];
        }
        $status = get_transient('wpc-page-optimizations-status');
        return $status;
        $connectivity = get_transient('wpc-connectivity-status');
        if ($status !== false) {
            $status['pageTitle'] = ($status['id'] === 'home') ? 'Home Page' : get_the_title($status['id']);
            if (!empty($connectivity) && $connectivity == 'failed') {
                $status['mode'] = 'local';
            }
        }
        return $status;

    }

    /** True when the site holds an api key, the condition that attaches the cron preload. */
    public static function cronPreloadArmed()
    {
        $options = get_option(WPS_IC_OPTIONS);
        return is_array($options) && !empty($options['api_key']);
    }

    public function setupCronPreload()
    {
        if (self::cronPreloadArmed()) {
            add_action('init', [$this, 'scheduleCronWarmup']);
            add_action('runCronPreload', [$this, 'startOptimizationsCron']);
        }
    }

    public function scheduleCronWarmup()
    {
        $timestamp = wp_next_scheduled('runCronPreload');
        if ($timestamp) {
        } else {
            wp_schedule_event(time(), 'twicedaily', 'runCronPreload');
        }

    }

    public function startOptimizationsCron()
    {
        // The AJAX-endpoint body below dies before returning, which terminated the whole cron
        // pass here. The cron lane does its own bounded work instead: one non-blocking
        // front-page GET keeps the page cache warm twice daily. It is a warm render, so it asks
        // for no crit itself (P-W5); the homepage's crit is asked for explicitly when missing.
        if (!apply_filters('wpc_cron_preload_warm', true)) {
            return;
        }
        if (function_exists('home_url') && function_exists('wpc_loopback_target') && function_exists('wpc_loopback_send')) {
            $wpc_warm_target = wpc_loopback_target(home_url('/'));
            if ($wpc_warm_target) {
                wpc_loopback_send($wpc_warm_target, ['User-Agent' => 'WordPress/' . get_bloginfo('version') . '; ' . home_url('/'), 'X-WPC-Cache-Warm' => wpc_warm_header_for(home_url('/')), 'Accept' => 'text/html'], 0, false, true);
            }
        }
        if (function_exists('wpc_warm_home_dispatch_queue')) {
            wpc_warm_home_dispatch_queue('cron-preload');
        }
    }

    /**
     * Start Optimization: warm every uncached page through the warm queue, paced by it and
     * continued in the background until the last one is cached (wpc_warm_run_start). A click
     * while a run is live reports that run and starts nothing.
     */
    public function startOptimizations()
    {
        $pages = $this->getPagesToOptimize();
        $links = [];
        foreach ((array) ($pages['pages'] ?? []) as $page) {
            if (!empty($page['link'])) {
                $links[] = (string) $page['link'];
            }
        }
        $run = function_exists('wpc_warm_run_start') ? wpc_warm_run_start('start-optimization', $links) : ['started' => false];
        wp_send_json_success($run);
    }

    public function getWarmupLog()
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Cache-Control: post-check=0, pre-check=0', false);
        header('Pragma: no-cache');

        if (!empty(wpc_get_string('apikey'))) {
            $apikey = sanitize_text_field(wpc_get_string('apikey'));
        } else {
            echo json_encode('no-apikey');
            die();
        }


        if (wpc_site_key_matches($apikey)) {
            if (file_exists($this->logFilePath)) {
                $logContents = file_get_contents($this->logFilePath);
                echo $logContents;
            } else {
                echo json_encode('Log file does not exist');
            }
            die();
        }

        echo json_encode('wrong-apikey');
        die();
    }

    public function isWarmupFailing()
    {
        //Check for 2 consecutiove fails older than 5 minutes with no successful tests done after
        $warmupFailing = false;
        $warmupLog = get_option(WPC_WARMUP_LOG_SETTING, []);
        $fiveMinutesAgo = date('Y-m-d H:i:s', strtotime('-5 minutes'));

        if (!empty($_GET['test_warmup_fail'])) {
            return true;
        }

        $keys = array_keys($warmupLog);
        $count = count($keys);

        for ($i = 0; $i < $count - 1; $i++) {
            $currentKey = $keys[$i];
            $nextKey = $keys[$i + 1];

            $current = $warmupLog[$currentKey];
            $next = $warmupLog[$nextKey];


            if (isset($current['started'], $next['started']) &&
                !isset($current['ended']) && !isset($next['ended']) &&
                $current['started'] < $fiveMinutesAgo &&
                $next['started'] < $fiveMinutesAgo) {

                $hasSuccessAfter = false;
                for ($j = $i + 2; $j < count($warmupLog); $j++) {
                    if (isset($warmupLog[$j]['ended'])) {
                        $hasSuccessAfter = true;
                        break;
                    }
                }

                if (!$hasSuccessAfter) {
                    $warmupFailing = true;
                    break;
                }
            }
        }


        return $warmupFailing;
    }

}

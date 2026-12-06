<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: wp-compress-core.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (is_file(__DIR__ . '/addons/cache/wpc-shim.php')) {
    include __DIR__ . '/addons/cache/wpc-shim.php';
}
if (!function_exists('wpc_plugin_dependencies_ready') || !wpc_plugin_dependencies_ready(__DIR__)) {
    if (empty($GLOBALS['wpc_plugin_dependency_failure']) && function_exists('wpc_plugin_tree_stand_down')) {
        $GLOBALS['wpc_plugin_dependency_failure'] = 'addons/cache/wpc-shim.php';
        wpc_plugin_tree_stand_down(['addons/cache/wpc-shim.php']);
    }
    return;
}
if (!trait_exists('wps_ic_agency_trait', false)
    && !wpc_plugin_dependency_load('traits/agency.php', 'trait', 'wps_ic_agency_trait')) {
    return;
}
global $ic_running;
global $wps_ic_cdn_instance;


if (!defined('WPC_ERROR_CAPTURE_DISABLED')) {
    set_error_handler(function ($errno, $errstr, $errfile, $errline) {
        try {
            
            
            
            
            
            if (!(error_reporting() & $errno)) {
                return false;
            }
            
            if (strpos($errfile, 'wp-compress') === false) {
                return false;
            }
            $types = [E_WARNING => 'WARNING', E_NOTICE => 'NOTICE', E_DEPRECATED => 'DEPRECATED'];
            if (!isset($types[$errno])) {
                return false;
            }

            if (function_exists('wpc_error_debug_capture')) {
                wpc_error_debug_capture($types[$errno], $errfile, $errline, $errstr);
            }
        } catch (\Throwable $e) {
            
        }
        return false; 
    }, E_WARNING | E_NOTICE | E_DEPRECATED);
}


if (!function_exists('wpc_url_matches_pattern')) {
    function wpc_url_matches_pattern($url, $pattern) {
        if (!class_exists('wps_ic_url_key') && defined('WPS_IC_DIR') && is_readable(WPS_IC_DIR . 'traits/url_key.php')) {
            include_once WPS_IC_DIR . 'traits/url_key.php';
        }
        return class_exists('wps_ic_url_key') && wps_ic_url_key::excludeMatch($pattern, $url, wps_ic_url_key::homePath());
    }
}

if (!function_exists('wpc_url_is_excluded')) {
    function wpc_url_is_excluded($currentUrl, $patterns) {
        if (empty($patterns) || !is_array($patterns)) return false;
        foreach ($patterns as $pattern) {
            if (wpc_url_matches_pattern($currentUrl, $pattern)) {
                return $pattern;
            }
        }
        return false;
    }
}

if (!function_exists('wpc_request_carries_site_key')) {
    




    function wpc_request_carries_site_key() {
        $candidates = [];
        foreach ([['apikey' => $_SERVER['HTTP_X_WPC_KEY'] ?? null], $_POST, $_GET] as $source) {
            if (isset($source['apikey']) && is_string($source['apikey']) && $source['apikey'] !== '') {
                $candidates[] = $source['apikey'];
            }
        }
        if (!$candidates || !function_exists('get_option') || !defined('WPS_IC_OPTIONS')) {
            return false;
        }
        $options = get_option(WPS_IC_OPTIONS);
        $siteKey = (is_array($options) && isset($options['api_key']) && (is_string($options['api_key']) || is_int($options['api_key']) || is_float($options['api_key']))) ? (string) $options['api_key'] : '';
        if ($siteKey === '') {
            return false;
        }
        foreach ($candidates as $candidate) {
            if (hash_equals($siteKey, $candidate)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('wpc_request_excluded_from_plugin')) {
    function wpc_request_excluded_from_plugin() {
        static $memo = [];
        if ((function_exists('is_admin') && is_admin())
            || (function_exists('wp_doing_ajax') && wp_doing_ajax())
            || (defined('DOING_CRON') && DOING_CRON)
            || (defined('WP_CLI') && WP_CLI)
            || (defined('REST_REQUEST') && REST_REQUEST)
            || isset($_GET['rest_route'])) {
            return false;
        }
        $opt = function_exists('get_option') ? get_option('wpc-url-excludes') : [];
        $patterns = (is_array($opt) && !empty($opt['exclude-url-from-all']) && is_array($opt['exclude-url-from-all'])) ? $opt['exclude-url-from-all'] : [];
        if (!$patterns) {
            return false;
        }
        if (wpc_request_carries_site_key()) {
            return false;
        }
        if (!class_exists('wps_ic_url_key') && defined('WPS_IC_DIR') && is_readable(WPS_IC_DIR . 'traits/url_key.php')) {
            include_once WPS_IC_DIR . 'traits/url_key.php';
        }
        if (!class_exists('wps_ic_url_key')) {
            return false;
        }
        $hostPath = wps_ic_url_key::requestHostPath();
        $path = (string) substr($hostPath, strcspn($hostPath, '/'));
        if (preg_match('#^/(?:wp-admin|wp-includes|wp-content|wp-json)(?:/|$)|^/(?:wp-login|xmlrpc|wp-cron|wp-signup|wp-activate)\.php#i', $path)) {
            return false;
        }
        $key = $hostPath . "\n" . implode("\n", array_map('strval', array_filter($patterns, 'is_scalar')));
        if (!array_key_exists($key, $memo)) {
            $memo[$key] = wps_ic_url_key::excludedBy($patterns, $hostPath);
        }
        return $memo[$key];
    }
}

if (!function_exists('wpc_exclude_previous_reading')) {
    





    function wpc_exclude_previous_reading($entry, $host, $path, $query, $cacheList) {
        $entry = (string) $entry;
        $trimmed = trim($entry);
        $url = $host . $path;
        if ($trimmed !== '' && $trimmed[0] !== '#') {
            $core = ltrim($trimmed, '/');
            if (strpos($core, '*') !== false || strpos($core, '?') !== false) {
                $regex = str_replace(['\\*\\*', '\\*', '\\?'], ['.*', '[^/]*', '.'], preg_quote($core, '#'));
                if (@preg_match('#' . $regex . '#i', $url) === 1) {
                    return true;
                }
            } elseif ($core === '' ? PHP_VERSION_ID >= 80000 : stripos($url, $core) !== false) {
                return true;
            }
        }
        if (!$cacheList) {
            return false;
        }
        $uri = $path . ($query !== '' ? '?' . $query : '');
        if ($entry !== '' && $entry !== '0' && ($trimmed === '' ? PHP_VERSION_ID >= 80000 : strpos($uri, $trimmed) !== false)) {
            return true;
        }
        return $entry === rtrim($host . $uri, '/');
    }
}

if (!function_exists('wpc_exclude_probe_requests')) {
    






    function wpc_exclude_probe_requests($entry, $host, $homePath, $cacheList) {
        $text = trim((string) $entry);
        $rest = (string) preg_replace('#^(?:[a-z][a-z0-9+.-]*:)?//[^/]*#i', '', $text);
        $named = $rest;
        if ($rest === $text) {
            $lead = (string) substr($text, 0, strcspn($text, '/'));
            if (strpos($lead, '.') !== false) {
                $rest = (string) substr($text, strlen($lead));
            }
        }
        $probes = [[$homePath, ''], ['/', ''], [$homePath . 'about-us/', '']];
        $queries = [];
        $targets = [];
        foreach ([(string) preg_split('/[?#]/', $rest, 2)[0], $rest, (string) preg_split('/[?#]/', $named, 2)[0], $named] as $candidate) {
            $targets[trim(str_replace(['**', '*', '?'], ['a/b', 'a', 'a'], $candidate), '/')] = true;
            $targets[trim(str_replace(['**', '*', '?'], '', $candidate), '/')] = true;
        }
        foreach (array_keys($targets) as $target) {
            $target = trim((string) $target, '/');
            if ($target === '') {
                continue;
            }
            $decoded = rawurldecode($target);
            $encoded = (string) preg_replace_callback('/[^A-Za-z0-9\-._~!$&\'()*+,;=:@\/%]/', function ($char) { return sprintf('%%%02X', ord($char[0])); }, $decoded);
            $under = $homePath . $target . '/';
            $paths = [$under, rtrim($under, '/'), $under . 'child/x/', '/' . $target . '/'];
            foreach (['work', 'my-', 'x/', 'x/y/'] as $before) {
                $paths[] = $homePath . $before . $target . '/';
            }
            $paths[] = $homePath . $encoded . '/';
            foreach ($paths as $path) {
                $probes[] = [$path, ''];
            }
            for ($i = 0; $i < strlen($host); $i++) {
                $suffix = substr($host, $i) . '/';
                if (stripos($target . '/', $suffix) === 0) {
                    $probes[] = ['/' . substr($target . '/', strlen($suffix)), ''];
                }
            }
            if ($cacheList) {
                $queries[] = ltrim($target, '?');
            }
        }
        if ($cacheList) {
            $queries[] = ltrim((string) strstr($text, '?'), '?');
            $queries[] = ltrim($text, '?/');
            foreach (array_unique(array_filter($queries, 'strlen')) as $query) {
                $query = strpos($query, '=') === false ? $query . '=1' : $query;
                foreach ([$homePath, $homePath . 'about-us/', '/'] as $path) {
                    $probes[] = [$path, $query];
                    $probes[] = [$path, 'x=1&' . $query];
                }
            }
        }
        return array_values(array_filter($probes, function ($probe) { return strpos($probe[0] . $probe[1], '#') === false; }));
    }
}

if (!function_exists('wpc_exclude_entries_changed')) {
    






    function wpc_exclude_entries_changed($patterns, $cacheList = false) {
        if (!is_array($patterns) || !function_exists('home_url')) {
            return [];
        }
        if (!class_exists('wps_ic_url_key') && defined('WPS_IC_DIR') && is_readable(WPS_IC_DIR . 'traits/url_key.php')) {
            include_once WPS_IC_DIR . 'traits/url_key.php';
        }
        if (!class_exists('wps_ic_url_key')) {
            return [];
        }
        $host = (string) parse_url((string) home_url('/'), PHP_URL_HOST);
        $homePath = wps_ic_url_key::homePath();
        $hosts = [$host, strpos($host, 'www.') === 0 ? substr($host, 4) : 'www.' . $host];
        $changed = [];
        foreach ($patterns as $pattern) {
            if (!is_scalar($pattern) || $host === '') {
                continue;
            }
            $raw = (string) $pattern;
            $entry = trim($raw);
            $why = ['all' => false, 'new' => false, 'old' => false];
            $differs = false;
            foreach ($hosts as $requestHost) {
                foreach (wpc_exclude_probe_requests($raw, $requestHost, $homePath, $cacheList) as $probe) {
                    $before = wpc_exclude_previous_reading($raw, $requestHost, $probe[0], $probe[1], $cacheList);
                    $now = $cacheList
                        ? wps_ic_url_key::cacheExcludeMatch($raw, $requestHost . $probe[0], $probe[1], $homePath)
                        : wps_ic_url_key::excludeMatch($raw, $requestHost . $probe[0], $homePath);
                    if ($before === $now) {
                        continue;
                    }
                    $differs = true;
                    $why[$before ? 'old' : 'new'] = true;
                    if ($before && $probe[0] === $homePath . 'about-us/' && $probe[1] === '') {
                        $why['all'] = true;
                    }
                }
            }
            if ($differs) {
                $changed[$entry === '' ? '(blank line)' : $entry] = $why;
            }
        }
        return $changed;
    }
}

if (!function_exists('wpc_exclude_lists')) {
    
    function wpc_exclude_lists() {
        $urlOpt = get_option('wpc-url-excludes');
        $cacheOpt = get_option('wpc-excludes');
        return [
            'plugin' => (is_array($urlOpt) && isset($urlOpt['exclude-url-from-all']) && is_array($urlOpt['exclude-url-from-all'])) ? $urlOpt['exclude-url-from-all'] : [],
            'cache' => (is_array($cacheOpt) && isset($cacheOpt['cache']) && is_array($cacheOpt['cache'])) ? $cacheOpt['cache'] : [],
        ];
    }
}

if (!function_exists('wpc_exclude_baseline_record')) {
    





    function wpc_exclude_baseline_record($firstInstall) {
        if (!function_exists('get_option') || get_option('wpc_exclude_baseline', false) !== false) {
            return false;
        }
        $baseline = ['plugin' => [], 'cache' => []];
        if (!$firstInstall) {
            foreach (wpc_exclude_lists() as $list => $entries) {
                $baseline[$list] = array_values(array_map('strval', array_filter($entries, 'is_scalar')));
            }
        }
        update_option('wpc_exclude_baseline', $baseline, false);
        return true;
    }
}

if (!function_exists('wpc_exclude_meaning_notice_sync')) {
    







    function wpc_exclude_meaning_notice_sync() {
        if (!function_exists('wpc_set_state_notice') || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
            return;
        }
        $baseline = get_option('wpc_exclude_baseline', false);
        if (!is_array($baseline)) {
            return;
        }
        $lists = wpc_exclude_lists();
        $inputs = md5(serialize([$lists, $baseline, function_exists('home_url') ? (string) home_url('/') : '', defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '']));
        if (get_option('wpc_exclude_meaning_inputs', '') === $inputs) {
            return;
        }
        $held = function ($list) use ($lists, $baseline) {
            $before = isset($baseline[$list]) ? (array) $baseline[$list] : [];
            return array_values(array_filter($lists[$list], function ($entry) use ($before) { return is_scalar($entry) && in_array((string) $entry, $before, true); }));
        };
        $found = [
            'plugin' => wpc_exclude_entries_changed($held('plugin'), false),
            'cache' => wpc_exclude_entries_changed($held('cache'), true),
        ];
        $names = ['plugin' => __('Exclude from Plugin', 'wp-compress-image-optimizer'), 'cache' => __('Cache Exclusions', 'wp-compress-image-optimizer')];
        $quote = function ($entries) {
            $shown = array_slice(array_keys($entries), 0, 6);
            return implode(', ', array_map(function ($entry) { return '"' . $entry . '"'; }, $shown))
                . (count($entries) > 6 ? sprintf(__(' and %d more', 'wp-compress-image-optimizer'), count($entries) - 6) : '');
        };
        $sentences = [];
        foreach ($found as $list => $entries) {
            if (!$entries) {
                continue;
            }
            $every = array_filter($entries, function ($why) { return !empty($why['all']); });
            $more = array_filter($entries, function ($why) { return empty($why['all']) && !empty($why['new']) && empty($why['old']); });
            $other = array_diff_key($entries, $every, $more);
            if ($every) {
                $sentences[] = sprintf(__('%1$s: %2$s matched every page and no longer do.', 'wp-compress-image-optimizer'), $names[$list], $quote($every));
            }
            if ($more) {
                $sentences[] = sprintf(__('%1$s: %2$s now match pages they did not match before (a full address, a host name in front of the path, or www the other way).', 'wp-compress-image-optimizer'), $names[$list], $quote($more));
            }
            if ($other) {
                $sentences[] = sprintf(__('%1$s: %2$s match differently (a path now matches from the start of a path segment, so /shop no longer matches /workshop/; a word or wildcard no longer reads the host name; the cache list matches a query again).', 'wp-compress-image-optimizer'), $names[$list], $quote($other));
            }
        }
        $keep = '';
        if ($sentences) {
            $keep = 'exclude_meaning_' . substr(md5(serialize([array_keys($found['plugin']), array_keys($found['cache'])])), 0, 10);
            wpc_set_state_notice($keep, 'warning',
                __('Since 7.25.09 some exclusions match differently.', 'wp-compress-image-optimizer') . ' ' . implode(' ', $sentences) . ' ' . __('To exclude every page, enter /** instead.', 'wp-compress-image-optimizer'),
                function_exists('wpc_settings_page_url') ? wpc_settings_page_url() : '', __('Review exclusions', 'wp-compress-image-optimizer'), 'manage_options');
        }
        foreach (array_keys(function_exists('wpc_state_notices_list') ? wpc_state_notices_list() : []) as $id) {
            if ($id !== $keep && (strpos((string) $id, 'exclude_meaning_') === 0 || $id === 'exclude_home_only')) {
                wpc_clear_state_notice((string) $id);
            }
        }
        update_option('wpc_exclude_meaning_inputs', $inputs);
    }
}

if (!function_exists('wpc_exclusion_broad_bases')) {
    
    function wpc_exclusion_broad_bases() {
        $bases = [];
        if (!function_exists('get_post_types') || !function_exists('get_taxonomies')) {
            return $bases;
        }
        foreach ([get_post_types(['public' => true], 'objects'), get_taxonomies(['public' => true], 'objects')] as $objects) {
            foreach ((array) $objects as $object) {
                $rewrite = is_object($object) && isset($object->rewrite) ? $object->rewrite : false;
                $slug = is_array($rewrite) && isset($rewrite['slug']) ? trim((string) $rewrite['slug'], '/') : '';
                if ($slug !== '' && strpos($slug, '%') === false) {
                    $bases[$slug] = true;
                }
            }
        }
        return array_keys($bases);
    }
}

if (!function_exists('wpc_exclusion_broad_found')) {
    
    function wpc_exclusion_broad_found($entries, $bases) {
        $found = [];
        if (!function_exists('home_url') || !class_exists('wps_ic_url_key')) {
            return $found;
        }
        $host = (string) parse_url((string) home_url('/'), PHP_URL_HOST);
        $homePath = wps_ic_url_key::homePath();
        foreach ((array) $entries as $raw) {
            if (!is_scalar($raw)) {
                continue;
            }
            $entry = trim((string) $raw);
            if ($entry === '' || strpbrk($entry, '/*?') !== false || $host === '') {
                continue;
            }
            foreach ($bases as $slug) {
                if (wps_ic_url_key::cacheExcludeMatch($entry, $host . $homePath . $slug . '/', '', $homePath)) {
                    $found[$entry][] = $slug;
                }
            }
        }
        return $found;
    }
}

if (!function_exists('wpc_exclusion_broad_hooks')) {
    
    function wpc_exclusion_broad_hooks() {
        $onSave = function () { wpc_exclusion_broad_sync(true); };
        add_action('update_option_wpc-excludes', $onSave);
        add_action('add_option_wpc-excludes', $onSave);
        add_action('deleted_option', function ($option) {
            if ($option === 'wpc-excludes') {
                wpc_exclusion_broad_sync(true);
            }
        });
    }
}

if (!function_exists('wpc_exclusion_broad_sync')) {
    






    function wpc_exclusion_broad_sync($fromSave = false) {
        if (!function_exists('wpc_set_state_notice') || !function_exists('get_option')
            || (!$fromSave && function_exists('wp_doing_ajax') && wp_doing_ajax())
            || !did_action('init') || doing_action('init')) {
            return;
        }
        $killed = (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_exclusion_broad_notice') === 1)
            || apply_filters('wpc_exclusion_broad_notice', true) === false;
        $lists = wpc_exclude_lists();
        $bases = $killed ? [] : wpc_exclusion_broad_bases();
        $inputs = md5(serialize([$lists['cache'], defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '', $killed, $bases,
            function_exists('home_url') ? strtolower((string) parse_url((string) home_url('/'), PHP_URL_HOST)) : '',
            class_exists('wps_ic_url_key') ? wps_ic_url_key::homePath() : '/']));
        if (get_option('wpc_exclusion_broad_inputs', '') === $inputs) {
            return;
        }
        $found = $killed ? [] : wpc_exclusion_broad_found($lists['cache'], $bases);
        $keep = '';
        if ($found) {
            $listing = function ($slugs, $cap) {
                $shown = array_map(function ($slug) { return '/' . $slug . '/'; }, array_slice($slugs, 0, $cap));
                $extra = count($slugs) - count($shown);
                $last = array_pop($shown);
                return ($shown ? implode(', ', $shown) . ' ' . __('and', 'wp-compress-image-optimizer') . ' ' : '') . $last
                    . ($extra > 0 ? sprintf(__(' and %d more', 'wp-compress-image-optimizer'), $extra) : '');
            };
            $sentences = [];
            foreach (array_slice($found, 0, 5, true) as $entry => $slugs) {
                $sentences[] = sprintf(
                    __('Cache exclusion “%1$s” also skips every page under %2$s. Entries match anywhere in the address; enter /%1$s/ to skip only that path.', 'wp-compress-image-optimizer'),
                    $entry, $listing($slugs, 5));
            }
            if (count($found) > 5) {
                $sentences[] = sprintf(__('%d more cache exclusions do the same.', 'wp-compress-image-optimizer'), count($found) - 5);
            }
            $keep = 'exclusion_broad_' . substr(md5(serialize($found)), 0, 10);
            wpc_set_state_notice($keep, 'warning', implode(' ', $sentences),
                function_exists('wpc_settings_page_url') ? wpc_settings_page_url() : '', __('Review exclusions', 'wp-compress-image-optimizer'), 'manage_options');
        }
        foreach (array_keys(function_exists('wpc_state_notices_list') ? wpc_state_notices_list() : []) as $id) {
            if ($id !== $keep && strpos((string) $id, 'exclusion_broad_') === 0) {
                wpc_clear_state_notice((string) $id);
            }
        }
        update_option('wpc_exclusion_broad_inputs', $inputs, true);
    }
}

if (!function_exists('wpc_callback_file')) {
    function wpc_callback_file($fn) {
        try {
            if ($fn instanceof \Closure) {
                $r = new \ReflectionFunction($fn);
            } elseif (is_string($fn)) {
                if (strpos($fn, '::') !== false) {
                    $r = new \ReflectionMethod($fn);
                } elseif (function_exists($fn)) {
                    $r = new \ReflectionFunction($fn);
                } else {
                    return '';
                }
            } elseif (is_array($fn) && count($fn) === 2 && isset($fn[0], $fn[1]) && is_string($fn[1]) && (is_object($fn[0]) || is_string($fn[0]))) {
                $r = new \ReflectionMethod($fn[0], $fn[1]);
            } elseif (is_object($fn) && method_exists($fn, '__invoke')) {
                $r = new \ReflectionMethod($fn, '__invoke');
            } else {
                return '';
            }
            $file = $r->getFileName();
            return is_string($file) ? str_replace('\\', '/', $file) : '';
        } catch (\Throwable $e) {
            return '';
        }
    }
}

if (!function_exists('wpc_excluded_url_output_hooks')) {
    function wpc_excluded_url_output_hooks() {
        return [
            'template_redirect', 'template_include', 'do_redirect_guess_404_permalink', 'do_faviconico',
            'wp_head', 'wp_body_open', 'wp_footer', 'wp_enqueue_scripts', 'wp_print_scripts', 'wp_print_styles',
            'wp_print_footer_scripts', 'wp_default_scripts', 'wp_default_styles', 'script_loader_tag', 'style_loader_tag',
            'script_loader_src', 'style_loader_src', 'script_module_loader_src', 'wp_script_attributes',
            'wp_inline_script_attributes', 'wp_resource_hints', 'wp_preload_resources', 'wp_speculation_rules_configuration',
            'emoji_svg_url', 'the_content', 'the_excerpt', 'widget_text', 'widget_block_content', 'render_block',
            'post_thumbnail_html', 'get_avatar', 'wp_get_attachment_url', 'wp_get_attachment_image_src',
            'wp_get_attachment_image_attributes', 'wp_get_attachment_image', 'image_downsize', 'wp_calculate_image_srcset',
            'wp_calculate_image_sizes', 'wp_content_img_tag', 'wp_img_tag_add_loading_attr', 'wp_lazy_loading_enabled',
            'embed_oembed_html', 'embed_oembed_discover', 'oembed_dataparse', 'body_class',
            'woocommerce_available_variation', 'woocommerce_single_product_image_thumbnail_html',
        ];
    }
}

if (!function_exists('wpc_excluded_url_unhook')) {
    function wpc_excluded_url_unhook() {
        if (wpc_request_excluded_from_plugin() === false || !defined('WPS_IC_DIR')) {
            return 0;
        }
        global $wp_filter;
        if (!is_array($wp_filter) || !function_exists('remove_filter')) {
            return 0;
        }
        $roots = array_unique(array_filter([
            str_replace('\\', '/', WPS_IC_DIR),
            str_replace('\\', '/', (string) realpath(WPS_IC_DIR)) . '/',
        ], function ($r) { return strlen($r) > 1; }));
        $outputHooks = wpc_excluded_url_output_hooks();
        $removed = 0;
        foreach ($wp_filter as $hook => $wpHook) {
            if ((!in_array($hook, $outputHooks, true) && strpos((string) $hook, 'elementor/frontend/') !== 0)
                || !is_object($wpHook) || !isset($wpHook->callbacks) || !is_array($wpHook->callbacks)) {
                continue;
            }
            foreach ($wpHook->callbacks as $priority => $callbacks) {
                foreach ((array) $callbacks as $callback) {
                    if (!isset($callback['function'])) {
                        continue;
                    }
                    $file = wpc_callback_file($callback['function']);
                    if ($file === '') {
                        continue;
                    }
                    foreach ($roots as $root) {
                        if (strpos($file, $root) === 0) {
                            remove_filter($hook, $callback['function'], $priority);
                            $removed++;
                            break;
                        }
                    }
                }
            }
        }
        return $removed;
    }
}
if (function_exists('add_action')) {
    add_action('template_redirect', 'wpc_excluded_url_unhook', PHP_INT_MIN);
}







if (!function_exists('wpc_diagnostic_log')) {
    function wpc_diagnostic_log($tag, $detail = '') {
        try {
            static $seen = [];
            static $tagCounts = [];
            static $buf = [];
            static $hooked = false;

            if (!function_exists('wpc_diag_window_open') || !wpc_diag_window_open()) return;

            
            $tagCounts[$tag] = ($tagCounts[$tag] ?? 0) + 1;
            if ($tagCounts[$tag] > 5) return;

            
            $key = $tag . '|' . $detail;
            if (isset($seen[$key])) return;
            $seen[$key] = true;

            
            if (count($seen) > 100) return;

            $buf[] = date('Y-m-d H:i:s') . ' | ' . $tag . ' | ' . $detail;

            if (!$hooked && function_exists('register_shutdown_function')) {
                $hooked = true;
                register_shutdown_function(function () use (&$buf) {
                    try {
                        if (empty($buf) || !function_exists('get_option')) return;
                        if (function_exists('is_admin') && !is_admin()
                            && function_exists('get_transient') && get_transient('wpc_diag_flush_lock')) {
                            return;
                        }
                        if (function_exists('set_transient')) set_transient('wpc_diag_flush_lock', 1, 60);
                        $log = get_option('wpc_diagnostic_log', []);
                        if (!is_array($log)) $log = [];
                        foreach ($buf as $line) { $log[] = $line; }
                        update_option('wpc_diagnostic_log', array_slice($log, -100), false);
                    } catch (\Throwable $e) {
                    }
                });
            }
        } catch (\Throwable $e) {
            
        }
    }
}










if (!defined('WPC_DIAG_WINDOW_SECONDS')) {
    define('WPC_DIAG_WINDOW_SECONDS', 7 * 86400);
}
if (!function_exists('wpc_diag_window_arm')) {
    function wpc_diag_window_arm($user_id)
    {
        $until = time() + WPC_DIAG_WINDOW_SECONDS;
        update_option('wpc_diag_until', $until, true);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('diag-armed', '', '', ['until' => $until, 'by_user' => (int) $user_id]);
        }
        return $until;
    }
}
if (!function_exists('wpc_diag_window_disarm')) {
    
    function wpc_diag_window_disarm($reason)
    {
        $was = (int) get_option('wpc_diag_until', 0);
        if ($was <= 0) {
            return false;
        }
        delete_option('wpc_diag_until');
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('diag-disarmed', '', '', ['reason' => (string) $reason, 'was_until' => $was]);
        }
        return true;
    }
}
if (!function_exists('wpc_diag_window_request')) {
    




    function wpc_diag_window_request(array $post)
    {
        if (!function_exists('current_user_can') || !current_user_can('manage_options')
            || empty($post['_wpnonce']) || !wp_verify_nonce((string) $post['_wpnonce'], 'wpc_diag_window')) {
            return 'refused';
        }
        if (isset($post['window']) && $post['window'] === 'on') {
            wpc_diag_window_arm(function_exists('get_current_user_id') ? get_current_user_id() : 0);
            return 'armed';
        }
        wpc_diag_window_disarm('debug-tool');
        return 'disarmed';
    }
}
if (function_exists('add_action')) {
    add_action('admin_post_wpc_diag_window', function () {
        if (wpc_diag_window_request($_POST) === 'refused') {
            wp_die(esc_html__('You do not have permission to perform this action.', 'wp-compress-image-optimizer'), 403);
        }
        wp_safe_redirect(wp_get_referer() ?: wpc_settings_page_url());
        exit;
    });
}

include_once __DIR__ . '/debug.php';
if (!wpc_plugin_dependency_load('classes/branding.php', 'callable', 'wpc_get_plugin_name')) {
    return;
}
include_once __DIR__ . '/defines.php';
include_once __DIR__ . '/addons/cache/wpc-fs.php';
if (!wpc_plugin_dependency_load('addons/cache/wpc-tls.php', 'callable', 'wpc_tls_request')) {
    return;
}

if (!function_exists('wpc_service_sslverify')) {
    function wpc_service_sslverify($url = '')
    {
        return (bool) apply_filters('wpc_service_sslverify', true, (string) $url);
    }
}

if (!function_exists('wpc_report_effect_held')) {
    function wpc_report_effect_held($kind, $key = '')
    {
        return true;
    }
}
if (!function_exists('wpc_report_effect_hold')) {
    function wpc_report_effect_hold($kind, $key = '')
    {
        return false;
    }
}
if (!function_exists('wpc_report_effect_release')) {
    function wpc_report_effect_release($kind, $key = '')
    {
        return false;
    }
}
if (!function_exists('wpc_delay_manifest_off_clear')) {
    function wpc_delay_manifest_off_clear()
    {
        return false;
    }
}
if (!function_exists('wpc_report_effects_release_kind')) {
    function wpc_report_effects_release_kind($kind)
    {
        return false;
    }
}

if (!function_exists('wpc_crit_meta_write')) {
    
    
    function wpc_crit_meta_write($path, $value)
    {
        try {
            return wpc_fs_put($path, (string) $value) !== false;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

include_once WPS_IC_DIR . 'addons/cdn/cdn-rewrite.php';
include_once WPS_IC_DIR . 'classes/speculation_rules.class.php';
include_once WPS_IC_DIR . 'addons/cdn/modern-delivery.php';
include_once WPS_IC_DIR . 'addons/cdn/delivery-resolver.php';
include_once WPS_IC_DIR . 'addons/cdn/corp-guard.php';
include_once WPS_IC_DIR . 'addons/cdn/fast404-guard.php';
include_once WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php';
include_once WPS_IC_DIR . 'addons/legacy/compress.php';
include_once WPS_IC_DIR . 'addons/cf-sdk/cf-sdk.php';


include_once WPS_IC_DIR . 'addons/v2/v2-bootstrap.php';


include_once WPS_IC_DIR . 'addons/v2/v2-natural-url-buffer.php';





function wpc_get_local_optimized_ids() {
    static $cache = null;
    if ($cache !== null) return $cache;

    $cache = get_transient('wpc_local_optimized_ids');
    if ($cache !== false) return $cache;

    global $wpdb;
    $ids = $wpdb->get_col(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'ic_status' AND meta_value = 'compressed'"
    );
    $cache = array_flip($ids);
    set_transient('wpc_local_optimized_ids', $cache, 300);
    return $cache;
}






function wpc_url_to_attachment_id($url, $lookup = true) {
    static $id_cache = [];

    
    $clean_url = strtok($url, '?#');

    
    $base_url = preg_replace('/-\d+x\d+(?=\.\w{3,4}$)/', '', $clean_url);

    if (isset($id_cache[$base_url])) return $id_cache[$base_url];

    $id = (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_att_id'))
        ? wps_rewriteLogic::wpc_att_id($base_url, $lookup)
        : ($lookup ? attachment_url_to_postid($base_url) : null);
    if ($id === null) return null;
    $id_cache[$base_url] = (int) $id ?: false;
    return $id_cache[$base_url];
}

if (!defined('WPC_PICTURE_URL_LOOKUPS')) { define('WPC_PICTURE_URL_LOOKUPS', 12); }
if (!defined('WPC_PICTURE_ASK_CAP')) { define('WPC_PICTURE_ASK_CAP', 24); }

function wpc_picture_img_src($img_tag) {
    foreach (['data-src', 'data-lazy-src', 'src'] as $attr) {
        if (preg_match('/\s' . $attr . '=(["\'])(.*?)\1/is', $img_tag, $m) && trim($m[2]) !== '' && stripos(trim($m[2]), 'data:') !== 0) {
            return $m[2];
        }
    }
    return '';
}

function &wpc_picture_state($reset = false) {
    static $state = ['lookups' => 0, 'attempts' => 0, 'done' => []];
    if ($reset) {
        $state = ['lookups' => 0, 'attempts' => 0, 'done' => []];
    }
    return $state;
}

function wpc_picture_attachment_by_url($src, $upload_baseurl) {
    $st = &wpc_picture_state();
    $url = html_entity_decode(trim((string) $src), ENT_QUOTES);
    if (preg_match('~/u:(https?://[^?#\s]+)~', $url, $wrapped)) {
        $url = $wrapped[1];
    }
    $url = preg_replace('/[?#].*$/', '', $url);
    $path = (string) parse_url($url, PHP_URL_PATH);
    $base = rtrim((string) parse_url((string) $upload_baseurl, PHP_URL_PATH), '/');
    if ($path === '' || $base === '' || strpos($path, $base . '/') !== 0 || !preg_match('/\.(jpe?g|png)$/i', $path)) return 0;
    $host = (string) parse_url($url, PHP_URL_HOST);
    $own = (string) parse_url((string) $upload_baseurl, PHP_URL_HOST);
    if ($host !== '' && $own !== '' && strcasecmp($host, $own) !== 0) return 0;
    foreach ([$url, preg_replace('/(?:-\d+x\d+)?(\.\w+)$/', '-scaled$1', $url)] as $try) {
        $id = wpc_url_to_attachment_id($try, false);
        if ($id === null) {
            if ($st['lookups'] >= WPC_PICTURE_URL_LOOKUPS) continue;
            $st['lookups']++;
            $id = wpc_url_to_attachment_id($try);
        }
        if ($id) return (int) $id;
    }
    return 0;
}

function wpc_picture_avif_on_disk($url, $upload_baseurl, $upload_basedir) {
    $clean = preg_replace('/[?#].*$/', '', html_entity_decode(trim((string) $url), ENT_QUOTES));
    $base = rtrim((string) parse_url((string) $upload_baseurl, PHP_URL_PATH), '/');
    $path = (string) parse_url($clean, PHP_URL_PATH);
    if ($base === '' || $upload_basedir === '' || strpos($path, $base . '/') !== 0) return (string) $url;
    $decodedRel = rawurldecode(substr($path, strlen($base)));
    if (strpos($decodedRel, "\0") !== false || wpc_path_has_dot_segment($decodedRel)) return '';
    if (!wpc_nextgen_variant_exists(rtrim($upload_basedir, '/') . $decodedRel, 'avif')) return '';
    return preg_replace('/\.(jpe?g|png|webp)$/i', '.avif', $clean);
}

function wpc_avif_missing_rung_widths($srcset, $upload_baseurl, $upload_basedir) {
    $widths = [];
    foreach (wpc_srcset_parse((string) $srcset) as $row) {
        $w = wpc_avif_rung_width($row[1], $row[0]);
        if ($w > 0 && wpc_picture_avif_on_disk($row[0], $upload_baseurl, $upload_basedir) === '') $widths[$w] = $w;
    }
    return array_values($widths);
}

function wpc_picture_ask_avif($attachment_id, $img_tag, $src, $srcset = null) {
    $st = &wpc_picture_state();
    $attachment_id = (int) $attachment_id;
    if ($attachment_id <= 0 || isset($st['done'][$attachment_id]) || $st['attempts'] >= WPC_PICTURE_ASK_CAP) return false;
    $st['done'][$attachment_id] = true;
    if (!function_exists('wpc_v2_sized_trigger_queue') || !function_exists('wpc_get_theme_content_width') || !class_exists('wps_ic_plan')
        || wps_ic_plan::is_lite() || !wps_ic_plan::allows('images') || !function_exists('wpc_sized_trigger_spool_room')) return false;
    if (!class_exists('wps_ic_image_optimize') || wps_ic_image_optimize::refusal($attachment_id, 'sized-trigger') !== null) return false;
    $cap = (int) wpc_get_theme_content_width();
    if ($cap <= 0 || wpc_sized_trigger_spool_room() <= 0) return false;
    if (class_exists('wps_ic_image_sizing') && $src !== '' && wps_ic_image_sizing::hardCropSrc($src, wp_get_attachment_metadata($attachment_id))) return false;
    if (class_exists('wps_ic_image_sizing') && class_exists('wps_rewriteLogic') && $src !== ''
        && wps_ic_image_sizing::srcsetOffersCrop($src, wps_ic_image_sizing::tagSrcsets($img_tag),
            wps_ic_image_sizing::pixelValue(wps_rewriteLogic::ownAttribute($img_tag, 'width')),
            wps_ic_image_sizing::pixelValue(wps_rewriteLogic::ownAttribute($img_tag, 'height')))) return false;
    $existing = [];
    $variants = get_post_meta($attachment_id, 'ic_local_variants', true);
    foreach (is_array($variants) ? $variants : [] as $label => $data) {
        $w = empty($data['url']) ? 0 : (int) wps_ic_image_variants::width($attachment_id, $label, basename($data['url']));
        if ($w > 0) $existing[] = $w;
    }
    $sizes = preg_match('/sizes="([^"]*)"/i', $img_tag, $sm) ? $sm[1] : '';
    $targets = function_exists('wpc_v2_ideal_targets_from_sizes')
        ? wpc_v2_ideal_targets_from_sizes($sizes, $cap)
        : array_unique([(int) round(206 * 1.75), 412, (int) round(206 * 3), $cap, (int) round($cap * 1.75), $cap * 2]);
    $unarmed = function_exists('wpc_sized_report_page_ok') && function_exists('wpc_delay_report_page_path')
        && !wpc_sized_report_page_ok(wpc_delay_report_page_path(200));
    $asked = false;
    $up = wp_get_upload_dir();
    $missing = wpc_avif_switch('off_avif_disk_only')
        ? wpc_avif_missing_rung_widths($srcset !== null ? $srcset : (preg_match('/\s(?:data-)?srcset="([^"]*)"/i', $img_tag, $ssm) ? $ssm[1] : ''), (string) ($up['baseurl'] ?? ''), (string) ($up['basedir'] ?? ''))
        : [];
    foreach ($missing as $t) {
        if ($st['attempts'] >= WPC_PICTURE_ASK_CAP) break;
        $st['attempts']++;
        $asked = wpc_v2_sized_trigger_queue($attachment_id, $t, $t, $unarmed, '', true) || $asked;
        $existing[] = $t;
    }
    foreach ($targets as $t) {
        if ($t < 200 || $st['attempts'] >= WPC_PICTURE_ASK_CAP) continue;
        foreach ($existing as $e) {
            if ($e >= $t && ($e - $t) / $t < 0.08) continue 2;
        }
        $st['attempts']++;
        $asked = wpc_v2_sized_trigger_queue($attachment_id, $t, $t, $unarmed, '', true) || $asked;
        $existing[] = $t;
    }
    return $asked;
}





function wpc_invalidate_local_cache() {
    delete_transient('wpc_local_optimized_ids');
}


function wpc_bulk_heartbeat_touch() {
    
    
    set_transient('wpc_bulk_heartbeat', time(), 300);
}












function wpc_bulk_stop_for_smart_delivery($stop = true) {
    $bp = get_option('wps_ic_bulk_process');
    if (!is_array($bp) || ($bp['status'] ?? '') !== 'compressing'
        || !function_exists('wpc_bulk_compress_error') || wpc_bulk_compress_error() === ''
        || !class_exists('wps_ic_ajax')) {
        return false;
    }
    if (!$stop) {
        return true;
    }
    $previousAbort = wpc_host_call('ignore_user_abort', true);
    try {
        wps_ic_ajax::wpc_bulk_stop(false);
    } finally {
        wpc_host_call('ignore_user_abort', (bool) $previousAbort);
    }
    return true;
}

function wpc_bulk_process_active() {
    $bp = get_option('wps_ic_bulk_process');
    if (empty($bp)) {
        return false;
    }
    if (wpc_bulk_stop_for_smart_delivery(wpc_sd_trusted_context())) {
        return false;
    }
    if (get_transient('wpc_bulk_heartbeat')) {
        return $bp;
    }
    if (is_array($bp) && ($bp['driver'] ?? '') === 'v2' && ($bp['status'] ?? '') === 'compressing'
        && class_exists('wps_ic_ajax') && wps_ic_ajax::wpc_bulk_has_work()) {
        wps_ic_ajax::wpc_bulk_drain_stalled('no-heartbeat');
        wps_ic_ajax::wpc_bulk_v2_fire_loopback();
        return $bp;
    }
    
    delete_option('wps_ic_bulk_process');
    delete_transient('wps_ic_bulk_running');
    return false;
}

function wpc_wl_file_headers($read = true) {
    static $headers = null;
    if ($headers !== null || !$read || !defined('WP_PLUGIN_DIR') || !class_exists('wps_ic') || empty(wps_ic::$slug)) {
        return $headers;
    }

    $headers = [];
    $wl_file = WP_PLUGIN_DIR . '/' . wps_ic::$slug . '/whitelabel.php';
    if (file_exists($wl_file)) {
        if (!function_exists('get_plugin_data')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $wl_data = get_plugin_data($wl_file, false, false);
        $headers = ['AuthorURI' => $wl_data['AuthorURI'] ?? ''];
    }
    return $headers;
}




function wpc_get_whitelabel_url($fallback = 'https://www.wpcompress.com/') {
    static $cached = null;
    if ($cached !== null) return $cached !== '' ? $cached : $fallback;

    $headers = wpc_wl_file_headers();
    if (!empty($headers['AuthorURI'])) {
        $cached = $headers['AuthorURI'];
        return $cached;
    }

    global $whtlbl;
    if (isset($whtlbl) && property_exists($whtlbl, 'author_url') && !empty($whtlbl->author_url)) {
        $cached = $whtlbl->author_url;
        return $cached;
    }

    $cached = '';
    return $fallback;
}

if (!function_exists('wpc_upgrade_url')) {
    function wpc_upgrade_go_on()
    {
        if (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_upgrade_go_links') === 1) {
            return false;
        }
        return apply_filters('wpc_upgrade_go_links', true) !== false;
    }

    function wpc_upgrade_go_url($spot)
    {
        if (!wpc_upgrade_go_on()) {
            return '';
        }
        $spot = (string) $spot;
        $slugs = ['media_library' => 'upgrade-media-library', 'settings' => 'upgrade-settings', 'stats_bar' => 'upgrade-stats-bar', 'stats_box' => 'upgrade-stats-box',
            'pageview_stats' => 'upgrade-pageview-stats', 'footer' => 'upgrade-footer', 'lite_settings' => 'upgrade-lite-settings',
            'connect:api' => 'register-connect-api', 'connect:lite' => 'register-connect-lite', 'connect:locked' => 'register-connect-locked', 'connect:upgrade' => 'register-connect-upgrade'];
        if (isset($slugs[$spot])) {
            return 'https://wpcompress.com/go/' . $slugs[$spot] . '/';
        }
        if (strpos($spot, 'locked_tile:') === 0) {
            $option = (string) preg_replace('/[^a-z0-9_.\-]/', '', substr($spot, strlen('locked_tile:')));
            return 'https://wpcompress.com/go/upgrade-locked-tile/' . ($option === '' ? '' : '?utm_content=' . rawurlencode('locked_tile.' . $option));
        }
        return '';
    }

    






    function wpc_upgrade_url($url, $spot)
    {
        $url = (string) $url;
        $spot = preg_replace('/[^a-z0-9_:.\-]/', '', strtolower((string) $spot));
        if ($url === '' || $spot === '' || class_exists('whtlbl_whitelabel_plugin') || !apply_filters('wpc_upgrade_link_tags', true)) {
            return $url;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || !preg_match('/(^|\.)wpcompress\.com$/i', $host)) {
            return $url;
        }
        $fragment = '';
        $hash = strpos($url, '#');
        if ($hash !== false) {
            $fragment = substr($url, $hash);
            $url = substr($url, 0, $hash);
        }
        $mark = strpos($url, '?');
        if ($mark !== false && preg_match('/(^|&)utm_source(=|&|$)/i', substr($url, $mark + 1))) {
            return $url . $fragment;
        }
        $go = wpc_upgrade_go_url($spot);
        if ($go !== '') {
            return $go;
        }
        $version = defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : (class_exists('wps_ic') && !empty(wps_ic::$version) ? (string) wps_ic::$version : 'unknown');
        $tags = 'utm_source=plugin&utm_medium=plugin&utm_campaign=' . rawurlencode($version) . '&utm_content=' . rawurlencode($spot);
        if ($mark === false) {
            $joiner = '?';
        } else {
            $last = substr($url, -1);
            $joiner = ($last === '?' || $last === '&') ? '' : '&';
        }
        return $url . $joiner . $tags . $fragment;
    }
}







function wpc_wl_mirror_sync() {
    if (!empty(wps_ic::$slug) && ($_GET['page'] ?? null) === wps_ic::$slug && !wp_doing_ajax()
        && !(defined('WPS_IC_AGENCY') && WPS_IC_AGENCY) && current_user_can('manage_options') && !wpc_wl_runtime_brand()
        && function_exists('wpc_review_ask_cached_win') && wpc_review_ask_cached_win(wp_load_alloptions()) !== null) {
        wpc_wl_file_headers();
    }
    if (!class_exists('whtlbl_whitelabel_plugin') || !defined('WHITE_LABEL_DIR')) {
        return;
    }
    $ver = defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '0';
    if (get_option('wpc_wl_mirror_ver') === $ver) {
        return;
    }
    $mirror = rtrim((string) WHITE_LABEL_DIR, '/') . '/files/';
    if (!@is_dir($mirror)) {
        update_option('wpc_wl_mirror_ver', $ver);
        return;
    }
    
    $sourceByName = [];
    
    
    
    
    foreach (['assets/v4/js/', 'assets/v4/css/', 'assets/js/admin/', 'assets/js/dist/', 'assets/css/', 'assets/js/'] as $assetDir) {
        foreach (['*.js', '*.css'] as $pattern) {
            foreach ((array) @glob(WPS_IC_DIR . $assetDir . $pattern) as $pluginFile) {
                $basename = basename((string) $pluginFile);
                if ($basename !== '' && !isset($sourceByName[$basename])) {
                    $sourceByName[$basename] = $pluginFile;
                }
            }
        }
    }
    $copied = 0;
    foreach (['*.js', '*.css'] as $pattern) {
        foreach ((array) @glob($mirror . $pattern) as $mirrorFile) {
            $basename = basename((string) $mirrorFile);
            if (!isset($sourceByName[$basename])) {
                continue;
            }
            $sourceFile = $sourceByName[$basename];
            if (@filesize($sourceFile) === @filesize($mirrorFile) && (int) @filemtime($mirrorFile) >= (int) @filemtime($sourceFile)) {
                continue;
            }
            if (@copy($sourceFile, $mirrorFile)) {
                $copied++;
            }
        }
    }
    update_option('wpc_wl_mirror_ver', $ver);
    if ($copied && function_exists('wpc_cache_first_log')) {
        wpc_cache_first_log('wl-mirror-refresh', '', '', ['n' => $copied, 'ver' => $ver]);
    }
}
add_action('admin_init', 'wpc_wl_mirror_sync');


function wpc_sync_variant_fallback_rewrite() {
    $ver = defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '0';
    try {
        if (!class_exists('wps_ic_htaccess')) {
            @(include_once WPS_IC_DIR . 'classes/htaccess.class.php');
        }
        if (class_exists('wps_ic_htaccess')) {
            $ver .= wps_ic_htaccess::hostScopeOn() ? ':' . md5(wps_ic_htaccess::hostAlternation()) : ':unscoped';
        }
    } catch (\Throwable $e) {
    }
    $stored = get_option('wpc_mvf_ver');
    $retry = $ver . ':retry' . (int) floor(time() / HOUR_IN_SECONDS);
    if ($stored === $ver || $stored === $retry) {
        return;
    }
    $done = false;
    try {
        if (class_exists('wps_ic_htaccess') && method_exists('wps_ic_htaccess', 'applyMissingVariantFallback')) {
            $htaccess = new wps_ic_htaccess();
            $installed = $htaccess->applyMissingVariantFallback();
            $done = $installed || !$htaccess->isApache();
            if (function_exists('wpc_belt_receipt')) {
                wpc_belt_receipt('variant-fallback-sync', ['ok' => $installed ? 1 : 0, 'ver' => (string) $ver], false, '');
            }
        } else {
            $done = true;
        }
    } catch (\Throwable $e) {
    }
    update_option('wpc_mvf_ver', $done ? $ver : $retry);
}
add_action('admin_init', 'wpc_sync_variant_fallback_rewrite');







function wpc_seed_viewport_lazy_mode() {
    if (get_option('wpc_vl_seed267')) {
        return;
    }
    update_option('wpc_vl_seed267', 1, false);
    try {
        $s = get_option(WPS_IC_SETTINGS);
        if (is_array($s) && !empty($s['nativeLazy']) && $s['nativeLazy'] == '1'
            && (empty($s['lazy']) || $s['lazy'] != '1')
            && apply_filters('wpc_viewport_lazy_default', true)) {
            $s['lazy'] = '1';
            update_option(WPS_IC_SETTINGS, $s);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('viewport-lazy-seeded', '', '', []);
            }
        }
    } catch (\Throwable $e) {
    }
}
add_action('admin_init', 'wpc_seed_viewport_lazy_mode');

function wpc_settings_submenu_name() {
    global $submenu;
    if (isset($submenu['options-general.php']) && class_exists('wps_ic')) {
        foreach ($submenu['options-general.php'] as $item) {
            if (isset($item[2]) && $item[2] === wps_ic::$slug) {
                return wp_strip_all_tags($item[0]);
            }
        }
    }
    return null;
}

if (!function_exists('wpc_whitelabel_menu_slug')) {
    function wpc_whitelabel_menu_slug() {
        static $slug = '';
        if ($slug !== '' || !class_exists('whtlbl_whitelabel_plugin')) {
            return $slug;
        }
        try {
            $defaults = (new ReflectionClass('whtlbl_whitelabel_plugin'))->getDefaultProperties();
            if (!empty($defaults['whitelabel_slug']) && is_string($defaults['whitelabel_slug']) && preg_match('/^[A-Za-z0-9_-]{1,100}$/', $defaults['whitelabel_slug'])) {
                $slug = $defaults['whitelabel_slug'];
            }
        } catch (Throwable $e) {
        }
        return $slug;
    }
}
if (!function_exists('wpc_brand_is_stock')) {
    function wpc_brand_is_stock($read_file = false) {
        if (wpc_wl_runtime_brand()) {
            return false;
        }
        $stock_slug = (class_exists('wps_ic') && !empty(wps_ic::$slug)) ? wps_ic::$slug : 'wpcompress';
        if (isset($_GET['page']) && $_GET['page'] !== $stock_slug) {
            return false;
        }
        $stock_name = __('WP Compress', 'wp-compress-image-optimizer');
        $submenu_name = wpc_settings_submenu_name();
        if (($submenu_name !== null && $submenu_name !== $stock_name) || wpc_wl_file_headers($read_file) !== [] || get_option('hide_wpcompress_plugin')) {
            return false;
        }
        $menu_name = get_option('wpc_wl_menu_name');
        return !is_string($menu_name) || $menu_name === '' || $menu_name === $stock_name || $menu_name === wpc_wl_neutral_name();
    }
}
if (!function_exists('wpc_settings_page_target')) {
    function wpc_settings_page_target() {
        $wpc_slug = (class_exists('wps_ic') && !empty(wps_ic::$slug)) ? wps_ic::$slug : 'wpcompress';
        $wpc_base = 'options-general.php';
        $wpc_cap  = 'manage_wpc_settings';
        global $menu, $submenu;
        $wpc_hit = false;
        $wpc_wl = wpc_whitelabel_menu_slug();
        if ($wpc_wl !== '') {
            $wpc_in_sub = false;
            foreach ((isset($submenu['options-general.php']) && is_array($submenu['options-general.php'])) ? $submenu['options-general.php'] : [] as $wpc_it) {
                if (isset($wpc_it[2]) && $wpc_it[2] === $wpc_wl) {
                    $wpc_in_sub = true;
                    break;
                }
            }
            $wpc_in_top = false;
            foreach ((!empty($menu) && is_array($menu)) ? $menu : [] as $wpc_it) {
                if (isset($wpc_it[2]) && $wpc_it[2] === $wpc_wl) {
                    $wpc_in_top = true;
                    break;
                }
            }
            $wpc_menus_built = !empty($submenu['options-general.php']) || !empty($menu);
            if ($wpc_in_sub || $wpc_in_top || !$wpc_menus_built) {
                return ['slug' => $wpc_wl, 'base' => (!$wpc_in_sub && $wpc_in_top) ? 'admin.php' : 'options-general.php'];
            }
        }
        if (!empty($submenu['options-general.php']) && is_array($submenu['options-general.php'])) {
            foreach ($submenu['options-general.php'] as $wpc_it) {
                if (isset($wpc_it[1], $wpc_it[2]) && $wpc_it[1] === $wpc_cap && strpos((string) $wpc_it[2], '-mu') === false) {
                    $wpc_slug = $wpc_it[2]; $wpc_base = 'options-general.php'; $wpc_hit = true; break;
                }
            }
        }
        if (!$wpc_hit && !empty($menu) && is_array($menu)) {
            foreach ($menu as $wpc_it) {
                if (isset($wpc_it[1], $wpc_it[2]) && $wpc_it[1] === $wpc_cap && strpos((string) $wpc_it[2], '-mu') === false) {
                    $wpc_slug = $wpc_it[2]; $wpc_base = 'admin.php'; $wpc_hit = true; break;
                }
            }
        }
        return ['slug' => (string) $wpc_slug, 'base' => $wpc_base];
    }
}
if (!function_exists('wpc_settings_page_url')) {
    function wpc_settings_page_url($wpc_extra = '') {
        $wpc_target = wpc_settings_page_target();
        return admin_url($wpc_target['base'] . '?page=' . $wpc_target['slug'] . $wpc_extra);
    }
}

if (!function_exists('wpc_url_changed_notice_text')) {
    function wpc_url_changed_notice_text() {
        $wpc_flag = get_option('wps_ic_url_changed');
        $wpc_name = wpc_get_plugin_name();
        $wpc_local = (is_array($wpc_flag) && !empty($wpc_flag['local'])) ? (string) $wpc_flag['local'] : '';
        $wpc_registered = (is_array($wpc_flag) && !empty($wpc_flag['registered'])) ? (string) $wpc_flag['registered'] : '';
        if ($wpc_local !== '' && $wpc_registered !== '') {
            
            return sprintf(__('Your site address changed. %1$s disconnected this site because its address, %2$s, differs from the registered address, %3$s. Reconnect to resume optimization.', 'wp-compress-image-optimizer'), $wpc_name, $wpc_local, $wpc_registered);
        }
        if ($wpc_local !== '') {
            
            return sprintf(__('Your site address changed. %1$s disconnected this site because its address, %2$s, differs from the registered address. Reconnect to resume optimization.', 'wp-compress-image-optimizer'), $wpc_name, $wpc_local);
        }
        
        return sprintf(__('Your site address changed. %s disconnected this site because its address differs from the registered address. Reconnect to resume optimization.', 'wp-compress-image-optimizer'), $wpc_name);
    }
}

function wpc_url_changed_state_notice()
{
    $options = get_option(WPS_IC_OPTIONS);
    if (is_array($options) && !empty($options['api_key']) && get_option('wps_ic_url_changed')) {
        delete_option('wps_ic_url_changed');
    }
    if (!function_exists('wpc_set_state_notice')) {
        return;
    }
    if (wpc_site_address_change() === null) {
        wpc_clear_state_notice('url_changed');
        return;
    }
    wpc_set_state_notice('url_changed', 'error', wpc_url_changed_notice_text(), wpc_settings_page_url(), __('Reconnect', 'wp-compress-image-optimizer'));
}


function wpc_v2_rewrite_img_to_natural_urls($img_tag, $cdn_zone, $upload_basedir, $upload_baseurl, $site_url) {
    if (empty($cdn_zone) || empty($img_tag)) return $img_tag;
    if (strpos($img_tag, $cdn_zone) === false) return $img_tag;

    
    $attrs = [
        ['name' => 'src',         'is_srcset' => false],
        ['name' => 'srcset',      'is_srcset' => true],
        ['name' => 'data-src',    'is_srcset' => false],
        ['name' => 'data-srcset', 'is_srcset' => true],
    ];

    foreach ($attrs as $a) {
        $name = $a['name'];
        
        if (!preg_match('/\b' . preg_quote($name, '/') . '\s*=\s*"([^"]*)"/i', $img_tag, $m)) continue;
        $original_value = $m[1];
        if ($original_value === '') continue;

        $new_value = $a['is_srcset']
            ? wpc_v2_rewrite_srcset_value($original_value, $cdn_zone, $upload_basedir, $upload_baseurl, $site_url)
            : wpc_v2_rewrite_single_url_to_natural($original_value, $cdn_zone, $upload_basedir, $upload_baseurl, $site_url);

        if ($new_value !== $original_value) {
            
            $img_tag = preg_replace(
                '/(\b' . preg_quote($name, '/') . '\s*=\s*")' . preg_quote($original_value, '/') . '(")/i',
                '$1' . str_replace(['\\', '$'], ['\\\\', '\\$'], $new_value) . '$2',
                $img_tag,
                1
            );
        }
    }

    return $img_tag;
}

function wpc_v2_rewrite_srcset_value($srcset, $cdn_zone, $upload_basedir, $upload_baseurl, $site_url) {
    if (empty($srcset)) return $srcset;
    return wpc_srcset_map($srcset, function ($url) use ($cdn_zone, $upload_basedir, $upload_baseurl, $site_url) {
        return wpc_v2_rewrite_single_url_to_natural($url, $cdn_zone, $upload_basedir, $upload_baseurl, $site_url);
    });
}

function wpc_v2_rewrite_single_url_to_natural($url, $cdn_zone, $upload_basedir, $upload_baseurl, $site_url) {
    if (empty($url) || empty($cdn_zone)) return $url;

    
    if (strpos($url, $cdn_zone) === false) return $url;


    if (!preg_match('#/(?:u:|m:0/a:)(https?://[^\s]+)$#', $url, $m)) return $url;

    $origin_url = $m[1];
    $origin_clean = preg_replace('/\?.*$/', '', $origin_url);
    $query = '';
    if (strpos($origin_url, '?') !== false) {
        $query = substr($origin_url, strpos($origin_url, '?'));
    }

    
    
    $disk = null;
    if ($upload_baseurl && strpos($origin_clean, $upload_baseurl) === 0) {
        $relative = substr($origin_clean, strlen($upload_baseurl));
        $disk = rtrim($upload_basedir, '/\\') . '/' . ltrim($relative, '/');
    } elseif ($site_url && strpos($origin_clean, $site_url) === 0) {
        $relative = substr($origin_clean, strlen(rtrim($site_url, '/')));
        $disk = rtrim(ABSPATH, '/\\') . '/' . ltrim($relative, '/');
    }

    if ($disk === null || !@file_exists($disk)) {
        
        return $url;
    }

    
    $path_after_site = str_replace($site_url, '', $origin_clean);
    return 'https://' . $cdn_zone . $path_after_site . $query;
}


if (!function_exists('wpc_picture_should_inject_lazy')) {

function wpc_picture_should_inject_lazy($img_tag, $settings)
{


    if (isset($settings['nativeLazy']) && (string) $settings['nativeLazy'] !== '1') {
        return (bool) apply_filters('wpc_picture_inject_lazy', false, $img_tag, $settings);
    }
    
    if (preg_match('/\sloading\s*=\s*["\'][^"\']*["\']/i', $img_tag)) {
        return (bool) apply_filters('wpc_picture_inject_lazy', false, $img_tag, $settings);
    }


    $is_eager_lcp = wpc_picture_is_eager_lcp_marker($img_tag);
    return (bool) apply_filters('wpc_picture_inject_lazy', !$is_eager_lcp, $img_tag, $settings);
}
}

if (!function_exists('wpc_picture_is_eager_lcp_marker')) {

function wpc_picture_is_eager_lcp_marker($img_tag)
{
    
    if (preg_match('/\sloading\s*=\s*["\']lazy["\']/i', $img_tag)) return false;

    
    if (preg_match('/fetchpriority\s*=\s*["\']high["\']/i', $img_tag)) return true;

    
    if (!preg_match('/\swidth\s*=\s*["\'](\d+)["\']/i', $img_tag, $wm)) return false;
    if ((int) $wm[1] < 1200) return false;
    if (!preg_match('/\ssizes\s*=\s*["\']([^"\']*)["\']/i', $img_tag, $sm)) return false;
    return (stripos($sm[1], '100vw') !== false);
}
}

if (!function_exists('wpc_picture_compute_lcp_sizes')) {

if (!function_exists('wpc_get_theme_content_width')) {

function wpc_theme_layout_px($value, array $vars = [], $depth = 0)
{
    $value = trim((string) $value);
    if ($value === '' || $depth > 4) {
        return 0;
    }
    if (preg_match('/^var\(\s*(--[A-Za-z0-9_-]+)\s*(?:,\s*(.+?))?\s*\)$/s', $value, $var)) {
        if (isset($vars[$var[1]])) {
            $px = wpc_theme_layout_px($vars[$var[1]], $vars, $depth + 1);
            if ($px > 0) {
                return $px;
            }
        }
        return isset($var[2]) ? wpc_theme_layout_px($var[2], $vars, $depth + 1) : 0;
    }
    if (preg_match('/^(\d+(?:\.\d+)?|\.\d+)(?:px)?$/i', $value, $num)) {
        return (int) round((float) $num[1]);
    }
    return 0;
}

function wpc_get_theme_content_width()
{
    static $cache = [];
    $blog_key = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 0;
    if (isset($cache[$blog_key])) {
        $layout_px = $cache[$blog_key];
    } else {
        $layout_px = 0;
        if (function_exists('wp_get_global_settings')) {
            $layout = wp_get_global_settings(['layout']);
            $vars = null;
            foreach (['wideSize', 'contentSize'] as $layout_key) {
                if (empty($layout[$layout_key])) {
                    continue;
                }
                $raw = (string) $layout[$layout_key];
                if ($vars === null && stripos($raw, 'var(') !== false) {
                    $vars = [];
                    if (function_exists('wp_get_global_stylesheet')) {
                        $sheet = (string) wp_get_global_stylesheet(['variables']);
                        if (preg_match_all('/(--[A-Za-z0-9_-]+)\s*:\s*([^;}]+)/', $sheet, $decls, PREG_SET_ORDER)) {
                            foreach ($decls as $decl) {
                                $vars[$decl[1]] = trim($decl[2]);
                            }
                        }
                    }
                }
                $px = wpc_theme_layout_px($raw, (array) $vars);
                if ($px >= 320 && $px <= 2000) { $layout_px = $px; break; }
            }
        }
        if ($layout_px > 0 || !function_exists('did_action') || did_action('after_setup_theme')) {
            $cache[$blog_key] = $layout_px;
        }
    }
    $w = $layout_px;
    if ($w === 0 && !empty($GLOBALS['content_width']) && (int) $GLOBALS['content_width'] >= 320) {
        $w = (int) $GLOBALS['content_width'];
    }
    return (int) apply_filters('wpc_lcp_content_width', $w);
}
}







function wpc_picture_compute_lcp_sizes($img_tag)
{
    if (!wpc_picture_is_eager_lcp_marker($img_tag) || !class_exists('wps_ic_atf_observation')) {
        return '';
    }
    $pageSizes = preg_match('/\ssizes\s*=\s*["\']([^"\']*)["\']/i', $img_tag, $sm) ? trim($sm[1]) : '';
    $widthAttr = preg_match('/\swidth\s*=\s*["\'](\d+)["\']/i', $img_tag, $wm) ? $wm[1] : '';
    $srcset = preg_match('/\ssrcset\s*=\s*["\']([^"\']*)["\']/i', $img_tag, $ssm) ? $ssm[1] : '';
    if ($pageSizes !== '') {
        $replaced = wps_ic_atf_observation::replace_retired_capped_ladder($pageSizes, $widthAttr, $srcset);
        return $replaced !== $pageSizes ? $replaced : '';
    }
    return wps_ic_atf_observation::fallback_sizes($widthAttr, $srcset);
}
}

if (!function_exists('wpc_picture_apply_sizes_to_img')) {





function wpc_picture_apply_sizes_to_img($img_tag, $sizes_value)
{
    if (preg_match('/\ssizes\s*=\s*["\'][^"\']*["\']/i', $img_tag)) {
        return preg_replace(
            '/\ssizes\s*=\s*["\'][^"\']*["\']/i',
            ' sizes="' . $sizes_value . '"',
            $img_tag, 1
        );
    }
    return preg_replace('/<img\b/i', '<img sizes="' . $sizes_value . '"', $img_tag, 1);
}
}





function wpc_inject_picture_tags($content) {
    if (is_admin() || empty($content)) return $content;


    if (function_exists('is_feed') && is_feed()) return $content;
    if (function_exists('is_amp_endpoint') && is_amp_endpoint()) return $content;
    if (function_exists('amp_is_request') && amp_is_request()) return $content;
    if (defined('REST_REQUEST') && REST_REQUEST) {
        $wpc_route = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        if (strpos($wpc_route, '/wp/v2/block-renderer/') === false) return $content;
    }


    if (class_exists('WPC_Negotiated_Delivery') && WPC_Negotiated_Delivery::is_active()) {
        return $content;
    }

    
    $settings = get_option(WPS_IC_SETTINGS);
    if (empty($settings['picture_webp']) || $settings['picture_webp'] != '1') {
        if (($wpc_img_n = substr_count($content, '<img')) > 0) wpc_picture_why('picture-off', $wpc_img_n);
        return $content;
    }


    $wpc_avif_ok = !class_exists('WPC_Delivery_Resolver')
                   || WPC_Delivery_Resolver::effective_ceiling($settings) === 'avif';


    $wpc_webp_ok = !class_exists('WPC_Delivery_Resolver')
                   || WPC_Delivery_Resolver::effective_ceiling($settings) !== 'off';


    if (function_exists('wpc_cdn_drives_images')
        ? wpc_cdn_drives_images()
        : (!empty($settings['live-cdn']) && (string) $settings['live-cdn'] === '1'
            && (!class_exists('WPC_Negotiated_Delivery') || WPC_Negotiated_Delivery::cdn_images_enabled($settings)))) {
        return $content;
    }

    
    if (strpos($content, 'wpc-picture') !== false) return $content;

    $wpc_ask_first = $wpc_avif_ok && wpc_avif_switch('off_avif_ask_first');
    $wpc_url_match = wpc_avif_switch('off_avif_url_match');
    $optimized = wpc_get_local_optimized_ids();
    if (empty($optimized) && !($wpc_ask_first && stripos($content, '<img') !== false)) return $content;

    
    
    $picture_placeholders = [];
    $wpc_picture_original = $content;
    $slider_images = [];
    $content = wps_ic_lazy_verdict::parkSliderImages($content, $slider_images);
    $content = preg_replace_callback('/<picture\b[^>]*>.*?<\/picture>/is', function ($m) use (&$picture_placeholders) {
        $key = '<!--WPC_PICTURE_' . count($picture_placeholders) . '-->';
        $picture_placeholders[$key] = $m[0];
        return $key;
    }, $content);
    if (!is_string($content)) {
        return $wpc_picture_original;
    }

    
    $upload_dir_for_rewrite = wp_get_upload_dir();
    $upload_basedir_for_rewrite = isset($upload_dir_for_rewrite['basedir']) ? $upload_dir_for_rewrite['basedir'] : '';
    $upload_baseurl_for_rewrite = isset($upload_dir_for_rewrite['baseurl']) ? $upload_dir_for_rewrite['baseurl'] : '';
    $site_url_for_rewrite = site_url();
    $cdn_zone = '';

    
    $wpc_picture_tag_pattern = class_exists('wps_rewriteLogic')
        ? '/' . wps_rewriteLogic::IMG_TAG . '/i'
        : '/<img\b[^>]*class="[^"]*wp-image-(\d+)[^"]*"[^>]*>/i';
    wps_ic_picture_wrap::scanContent($content);
    $wpc_picture_content = preg_replace_callback(
        $wpc_picture_tag_pattern,
        function ($matches) use ($optimized, $cdn_zone, $upload_basedir_for_rewrite, $upload_baseurl_for_rewrite, $site_url_for_rewrite, $settings, $wpc_avif_ok, $wpc_webp_ok, $wpc_ask_first, $wpc_url_match) {
            $img_tag = $matches[0];
            $attachment_id = isset($matches[1]) ? (int) $matches[1]
                : (preg_match('/^.*wp-image-(\d+)/s', (string) (wps_rewriteLogic::tagAttribute($img_tag, 'class')['raw'] ?? ''), $wpc_image_class) ? (int) $wpc_image_class[1] : 0);

            $pa_src = wpc_picture_img_src($img_tag);
            $pa_by_url = false;
            if ($attachment_id <= 0 && $wpc_url_match) {
                $attachment_id = wpc_picture_attachment_by_url($pa_src, $upload_baseurl_for_rewrite);
                $pa_by_url = $attachment_id > 0;
            }
            if ($attachment_id <= 0) {
                wpc_picture_why('no-attachment');
                return $img_tag;
            }
            $pa_optimized = isset($optimized[$attachment_id]);
            if (!$pa_optimized && !$wpc_ask_first) {
                wpc_picture_why('not-optimized');
                return $img_tag;
            }

            if (class_exists('wps_rewriteLogic') && wps_rewriteLogic::wpc_picture_skip_img($img_tag)) {
                wpc_picture_why('skip-img');
                return $img_tag;
            }

            if (wps_ic_picture_wrap::blocks($img_tag)) {
                wpc_picture_why('css-parent');
                return $img_tag;
            }

            
            if (preg_match('/\.(svg|gif|ico)[\s"\'?]/i', $img_tag)) {
                wpc_picture_why('svg-gif-ico');
                return $img_tag;
            }

            if (function_exists('wpc_image_attachment_for')) {
                $pa_url = html_entity_decode(trim($pa_src), ENT_QUOTES);
                if (preg_match('~/u:(https?://[^?#\s]+)~', $pa_url, $pa_wrapped)) {
                    $pa_url = $pa_wrapped[1];
                }
                $pa_path = (string) parse_url(preg_replace('/[?#].*$/', '', $pa_url), PHP_URL_PATH);
                $pa_base = rtrim((string) parse_url((string) $upload_baseurl_for_rewrite, PHP_URL_PATH), '/');
                if (!$pa_by_url && $pa_path !== '' && $pa_base !== '' && strpos($pa_path, $pa_base . '/') === 0
                    && wpc_image_attachment_for($pa_src, 'wp-image-' . $attachment_id) !== $attachment_id) {
                    wpc_picture_why('no-attachment');
                    return $img_tag;
                }
            }

            if ($wpc_ask_first) {
                wpc_picture_ask_avif($attachment_id, $img_tag, !empty($pa_url) ? $pa_url : $pa_src);
            }
            if (!$pa_optimized) {
                wpc_picture_why('not-optimized');
                return $img_tag;
            }


            if ($cdn_zone) {
                $img_tag = wpc_v2_rewrite_img_to_natural_urls(
                    $img_tag,
                    $cdn_zone,
                    $upload_basedir_for_rewrite,
                    $upload_baseurl_for_rewrite,
                    $site_url_for_rewrite
                );
            }

            $variants = get_post_meta($attachment_id, 'ic_local_variants', true);
            if (empty($variants) || !is_array($variants)) {
                wpc_picture_why('no-variants');
                return $img_tag;
            }

            if (!empty($pa_url) && class_exists('wps_ic_image_sizing') && wps_ic_image_sizing::hardCropSrc($pa_url, wp_get_attachment_metadata($attachment_id))) {
                wpc_picture_why('hard-crop');
                return $img_tag;
            }

            if (!empty($pa_url) && class_exists('wps_ic_image_sizing') && class_exists('wps_rewriteLogic')
                && wps_ic_image_sizing::srcsetOffersCrop($pa_url, wps_ic_image_sizing::tagSrcsets($img_tag),
                    wps_ic_image_sizing::pixelValue(wps_rewriteLogic::ownAttribute($img_tag, 'width')),
                    wps_ic_image_sizing::pixelValue(wps_rewriteLogic::ownAttribute($img_tag, 'height')))) {
                wpc_picture_why('crop-offered');
                return $img_tag;
            }

            
            $srcsetAttr = (strpos($img_tag, 'data-srcset=') !== false) ? 'data-srcset' : 'srcset';

            
            $webp_srcset = [];
            $avif_srcset = [];

            
            $upload_dir = wp_get_upload_dir();
            $attached_file = get_post_meta($attachment_id, '_wp_attached_file', true);
            $upload_subdir = $attached_file ? dirname($attached_file) : '';
            $upload_basedir = isset($upload_dir['basedir']) ? $upload_dir['basedir'] : '';

            $pa_meta_flat = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($attachment_id) : false;
            $pa_flat_w = (function_exists('wpc_rung_flat_graphic') && is_array($pa_meta_flat) && !empty($pa_meta_flat['file']) && !empty($pa_meta_flat['width'])
                && wpc_rung_flat_graphic($pa_meta_flat['file'], $pa_meta_flat['width'])) ? (int) $pa_meta_flat['width'] : 0;

            foreach ($variants as $label => $data) {
                if (empty($data['url'])) continue;

                $filename = basename($data['url']);
                $width = wps_ic_image_variants::width($attachment_id, $label, $filename);
                if ($width <= 0) continue;
                if ($pa_flat_w > 0 && $width < $pa_flat_w) continue;
                if (class_exists('wps_ic_image_sizing') && wps_ic_image_sizing::hardCropSrc($filename, $pa_meta_flat)) continue;


                $disk_path = $upload_basedir . '/' . $upload_subdir . '/' . $filename;
                if (!@file_exists($disk_path)) {
                    continue;
                }

                
                


                if (!defined('WPC_SKIP_PICTURE_VARIANT_VALIDATION') || !WPC_SKIP_PICTURE_VARIANT_VALIDATION) {
                    
                    if (preg_match('/-(\d+)x(\d+)\.\w+$/', $filename, $dm)
                        && ((int) $dm[1] <= 2 || (int) $dm[2] <= 2)) {
                        continue;
                    }
                    
                    $vdims = @getimagesize($disk_path);
                    if (is_array($vdims) && !empty($vdims[0]) && !empty($vdims[1])) {
                        $real_w = (int) $vdims[0];
                        $real_h = (int) $vdims[1];
                        if ($real_w <= 2 || $real_h <= 2) {
                            continue;
                        }


                        if ($width > 0 && abs($real_w - $width) > max(8, (int) ($width * 0.10))) {
                            continue;
                        }
                    }
                }

                
                $local_url = $upload_dir['baseurl'] . '/' . $upload_subdir . '/' . $filename;

                
                if ($cdn_zone) {
                    $local_url = 'https://' . $cdn_zone . str_replace(site_url(), '', $local_url);
                }
                $entry = esc_url($local_url) . ' ' . $width . 'w';

                $is_original_label = strpos((string) $label, 'original') === 0;
                if (strpos($label, '-avif') !== false) {
                    if (!$is_original_label || !isset($avif_srcset[$width])) {
                        $avif_srcset[$width] = $entry;
                    }
                } elseif (strpos($label, '-webp') !== false) {
                    if (!$is_original_label || !isset($webp_srcset[$width])) {
                        $webp_srcset[$width] = $entry;
                    }
                }
            }


            if (wpc_avif_ask_class_listed($img_tag) && !$wpc_ask_first) {
                wpc_picture_why('class-list');
            }
            if (!$wpc_ask_first
                && function_exists('wpc_v2_sized_trigger_queue')
                && function_exists('wpc_get_theme_content_width')
                && !wpc_avif_ask_class_listed($img_tag)) {
                $pa_cap = (int) wpc_get_theme_content_width();
                if ($pa_cap > 0) {
                    $pa_existing = array_keys($webp_srcset + $avif_srcset);
                    
                    
                    $pa_sizes  = preg_match('/sizes="([^"]*)"/i', $img_tag, $pa_sm) ? $pa_sm[1] : '';
                    $pa_targets = function_exists('wpc_v2_ideal_targets_from_sizes')
                        ? wpc_v2_ideal_targets_from_sizes($pa_sizes, $pa_cap)
                        : array_unique([(int) round(206 * 1.75), 412, (int) round(206 * 3), $pa_cap, (int) round($pa_cap * 1.75), $pa_cap * 2]);
                    foreach ($pa_targets as $pa_t) {
                        if ($pa_t < 200) continue;


                        $pa_near = false;
                        foreach ($pa_existing as $pa_e) {
                            if ($pa_e >= $pa_t && ($pa_e - $pa_t) / $pa_t < 0.08) { $pa_near = true; break; }
                        }
                        if (!$pa_near) {
                            wpc_v2_sized_trigger_queue($attachment_id, $pa_t, $pa_t);
                            $pa_existing[] = $pa_t;
                        }
                    }
                }
            }


            $lazy_enabled_for_optimistic = function_exists('wpc_v2_get_lazy_enabled')
                                            && wpc_v2_get_lazy_enabled();


            $cdn_live_for_optimistic = !empty($settings['live-cdn']) && (string) $settings['live-cdn'] === '1';
            if ($lazy_enabled_for_optimistic && $cdn_live_for_optimistic && $cdn_zone) {
                $meta_for_lazy = wp_get_attachment_metadata($attachment_id);
                if (is_array($meta_for_lazy) && !empty($meta_for_lazy['sizes'])) {
                    
                    foreach ($meta_for_lazy['sizes'] as $size_name => $size_data) {
                        if (empty($size_data['file']) || empty($size_data['width'])) continue;
                        $w = (int) $size_data['width'];
                        if ($w <= 0) continue;

                        
                        
                        $needs_webp = !isset($webp_srcset[$w]);
                        $needs_avif = !isset($avif_srcset[$w]);
                        if (!$needs_webp && !$needs_avif) continue;

                        $base_filename = (string) $size_data['file'];
                        $base_no_ext   = preg_replace('/\.[^.]+$/', '', $base_filename);
                        if ($base_no_ext === '' || $base_no_ext === null) continue;

                        
                        $jpg_origin_url = $upload_dir['baseurl'] . '/' . $upload_subdir . '/' . $base_filename;

                        
                        $webp_disk = $upload_basedir . '/' . $upload_subdir . '/' . $base_no_ext . '.webp';
                        $avif_disk = $upload_basedir . '/' . $upload_subdir . '/' . $base_no_ext . '.avif';

                        if ($needs_webp) {
                            if (file_exists($webp_disk)) {
                                
                                $webp_url = 'https://' . $cdn_zone . str_replace(site_url(), '', $upload_dir['baseurl']) . '/' . $upload_subdir . '/' . $base_no_ext . '.webp';
                            } else {
                                
                                $webp_url = 'https://' . $cdn_zone . '/q:i/r:0/wp:1/w:' . $w . '/u:' . $jpg_origin_url;
                            }
                            $webp_srcset[$w] = esc_url($webp_url) . ' ' . $w . 'w';
                        }
                        if ($needs_avif) {
                            if (file_exists($avif_disk)) {
                                
                                $avif_url = 'https://' . $cdn_zone . str_replace(site_url(), '', $upload_dir['baseurl']) . '/' . $upload_subdir . '/' . $base_no_ext . '.avif';
                            } else {
                                
                                
                                $avif_url = 'https://' . $cdn_zone . '/q:i/r:0/wp:2/w:' . $w . '/u:' . $jpg_origin_url;
                            }
                            $avif_srcset[$w] = esc_url($avif_url) . ' ' . $w . 'w';
                        }
                    }
                    
                    if (!empty($meta_for_lazy['file']) && !empty($meta_for_lazy['width'])) {
                        $w = (int) $meta_for_lazy['width'];
                        if ($w > 0 && (!isset($avif_srcset[$w]) || !isset($webp_srcset[$w]))) {
                            $parent_file = basename((string) $meta_for_lazy['file']);
                            $parent_no_ext = preg_replace('/\.[^.]+$/', '', $parent_file);
                            if ($parent_no_ext !== '' && $parent_no_ext !== null) {
                                $jpg_full_url = $upload_dir['baseurl'] . '/' . $upload_subdir . '/' . $parent_file;
                                $webp_full_disk = $upload_basedir . '/' . $upload_subdir . '/' . $parent_no_ext . '.webp';
                                $avif_full_disk = $upload_basedir . '/' . $upload_subdir . '/' . $parent_no_ext . '.avif';

                                if (!isset($webp_srcset[$w])) {
                                    if (file_exists($webp_full_disk)) {
                                        $webp_full = 'https://' . $cdn_zone . str_replace(site_url(), '', $upload_dir['baseurl']) . '/' . $upload_subdir . '/' . $parent_no_ext . '.webp';
                                    } else {
                                        $webp_full = 'https://' . $cdn_zone . '/q:i/r:0/wp:1/w:' . $w . '/u:' . $jpg_full_url;
                                    }
                                    $webp_srcset[$w] = esc_url($webp_full) . ' ' . $w . 'w';
                                }
                                if (!isset($avif_srcset[$w])) {
                                    if (file_exists($avif_full_disk)) {
                                        $avif_full = 'https://' . $cdn_zone . str_replace(site_url(), '', $upload_dir['baseurl']) . '/' . $upload_subdir . '/' . $parent_no_ext . '.avif';
                                    } else {
                                        $avif_full = 'https://' . $cdn_zone . '/q:i/r:0/wp:2/w:' . $w . '/u:' . $jpg_full_url;
                                    }
                                    $avif_srcset[$w] = esc_url($avif_full) . ' ' . $w . 'w';
                                }
                            }
                        }
                    }
                }
            }

            if (!empty($avif_srcset) && !$cdn_zone && function_exists('wpc_origin_avif_mime_ok') && !wpc_origin_avif_mime_ok()) {
                $avif_srcset = [];
            }
            if (empty($webp_srcset) && empty($avif_srcset)) {
                wpc_picture_why($wpc_avif_ok || $wpc_webp_ok ? 'no-source' : 'ceiling-off');
                return $img_tag;
            }

            if (function_exists('wpc_encode_on_view_on') && wpc_encode_on_view_on()
                && preg_match('/\s' . preg_quote($srcsetAttr, '/') . '="([^"]*)"/i', $img_tag, $wpc_ladder_attr)) {
                foreach (wpc_srcset_parse($wpc_ladder_attr[1]) as $wpc_ladder_rung) {
                    if (!preg_match('/^(\d+)w$/', $wpc_ladder_rung[1], $wpc_ladder_width)) {
                        continue;
                    }
                    $wpc_ladder_w = (int) $wpc_ladder_width[1];
                    if ($wpc_ladder_w <= 0) {
                        continue;
                    }
                    if (!empty($webp_srcset) && !isset($webp_srcset[$wpc_ladder_w])) {
                        $webp_srcset[$wpc_ladder_w] = esc_url($wpc_ladder_rung[0]) . ' ' . $wpc_ladder_w . 'w';
                    }
                    if (!empty($avif_srcset) && !isset($avif_srcset[$wpc_ladder_w])) {
                        $wpc_ladder_avif = $wpc_ladder_rung[0];
                        if (wpc_avif_switch('off_avif_disk_only')) {
                            $wpc_ladder_avif = wpc_picture_avif_on_disk($wpc_ladder_rung[0], $upload_baseurl_for_rewrite, $upload_basedir_for_rewrite);
                        }
                        if ($wpc_ladder_avif !== '') {
                            $avif_srcset[$wpc_ladder_w] = esc_url($wpc_ladder_avif) . ' ' . $wpc_ladder_w . 'w';
                        }
                    }
                }
            }

            if (!empty($avif_srcset) && preg_match('/\s' . preg_quote($srcsetAttr, '/') . '="([^"]*)"/i', $img_tag, $wpc_cover_attr)) {
                $wpc_cover_need = [];
                foreach (wpc_srcset_parse($wpc_cover_attr[1]) as $wpc_cover_rung) {
                    $wpc_cover_need[] = wpc_avif_rung_width($wpc_cover_rung[1], $wpc_cover_rung[0]);
                }
                if (wpc_avif_ladder_gaps(array_filter($wpc_cover_need), array_keys($avif_srcset))) {
                    $avif_srcset = [];
                }
            }

            $lazy_enabled_for_uni_ladder = function_exists('wpc_v2_get_lazy_enabled')
                                            && wpc_v2_get_lazy_enabled();
            if ($lazy_enabled_for_uni_ladder && $cdn_zone && is_array($meta_for_lazy)) {
                $maxW_uni = !empty($settings['maxWidth']) ? (int) $settings['maxWidth'] : 2560;
                if ($maxW_uni < 100) $maxW_uni = 2560;
                $effective_max_uni = $maxW_uni;
                if (!empty($meta_for_lazy['width']) && !empty($meta_for_lazy['height'])) {
                    $sw_uni = (int) $meta_for_lazy['width'];
                    $sh_uni = (int) $meta_for_lazy['height'];
                    if ($sh_uni > $sw_uni && $sh_uni > 0) {
                        $effective_max_uni = (int) floor($maxW_uni * ($sw_uni / $sh_uni));
                    }
                }
                
                $ladder_uni = [400, 480, 640, 720, 800, 960, 1100, 1200, 1280, 1366, 1440, 1600, 1800, 2048, 2560];
                foreach (array_merge(array_keys($webp_srcset), array_keys($avif_srcset)) as $existing_w) {
                    $ladder_uni[] = (int) $existing_w * 2;
                }
                
                
                $ladder_uni = array_values(array_unique(array_map(function ($w) use ($effective_max_uni) {
                    return min($w, $effective_max_uni);
                }, $ladder_uni)));
                sort($ladder_uni);

                
                $orig_u_url_uni = '';
                if (function_exists('wp_get_original_image_url') && function_exists('wp_get_original_image_path')) {
                    $orig_url_try = wp_get_original_image_url($attachment_id);
                    $orig_path_try = wp_get_original_image_path($attachment_id);
                    if ($orig_url_try && $orig_path_try && @file_exists($orig_path_try)) {
                        $orig_u_url_uni = $orig_url_try;
                    }
                }
                $u_base_uni = $orig_u_url_uni !== ''
                    ? $orig_u_url_uni
                    : ($upload_dir['baseurl'] . '/' . $upload_subdir . '/' . basename((string) $meta_for_lazy['file']));
                $base_no_ext_uni = preg_replace('/\.(jpe?g|png|webp)$/i', '', $u_base_uni);

                foreach ($ladder_uni as $w_uni) {
                    if ($w_uni <= 0) continue;
                    
                    if (isset($webp_srcset[$w_uni]) && isset($avif_srcset[$w_uni])) continue;

                    
                    if (!isset($avif_srcset[$w_uni])) {
                        $natural_avif = $base_no_ext_uni . '-' . $w_uni . 'w.avif';
                        $natural_avif_disk = str_replace(trailingslashit($upload_dir['baseurl']), trailingslashit($upload_basedir) . '', $natural_avif);
                        if (@file_exists($natural_avif_disk)) {
                            $avif_url = 'https://' . $cdn_zone . str_replace(site_url(), '', $natural_avif);
                        } else {
                            $u_via_cdn = preg_replace('#^https?://[^/]+#', 'https://' . $cdn_zone, $u_base_uni);
                            $avif_url = 'https://' . $cdn_zone . '/q:i/r:0/wp:2/w:' . $w_uni . '/u:' . $u_via_cdn;
                        }
                        $avif_srcset[$w_uni] = esc_url($avif_url) . ' ' . $w_uni . 'w';
                    }
                    
                    if (!isset($webp_srcset[$w_uni])) {
                        $natural_webp = $base_no_ext_uni . '-' . $w_uni . 'w.webp';
                        $natural_webp_disk = str_replace(trailingslashit($upload_dir['baseurl']), trailingslashit($upload_basedir) . '', $natural_webp);
                        if (@file_exists($natural_webp_disk)) {
                            $webp_url = 'https://' . $cdn_zone . str_replace(site_url(), '', $natural_webp);
                        } else {
                            $u_via_cdn = preg_replace('#^https?://[^/]+#', 'https://' . $cdn_zone, $u_base_uni);
                            $webp_url = 'https://' . $cdn_zone . '/q:i/r:0/wp:1/w:' . $w_uni . '/u:' . $u_via_cdn;
                        }
                        $webp_srcset[$w_uni] = esc_url($webp_url) . ' ' . $w_uni . 'w';
                    }
                }
            }

            
            
            
            
            
            
            $pictureTagBefore = $img_tag;
            $img_tag = wps_ic_lazy_verdict::applyPreBufferLoading($img_tag,
                preg_match('/\ssrc\s*=\s*["\']([^"\']+)/i', $img_tag, $pictureSrcMatch) ? $pictureSrcMatch[1] : '',
                wpc_picture_should_inject_lazy($img_tag, $settings));
            if ($img_tag !== $pictureTagBefore && stripos($img_tag, 'loading="lazy"') !== false && function_exists('wpc_diagnostic_log')) {
                wpc_diagnostic_log('PICTURE_LAZY',
                    'injected loading=lazy on non-LCP IMG id=' . $attachment_id);
            }
            $smart_lcp_sizes = wpc_picture_compute_lcp_sizes($img_tag);
            if ($smart_lcp_sizes !== '') {
                $img_tag = wpc_picture_apply_sizes_to_img($img_tag, $smart_lcp_sizes);
                if (function_exists('wpc_diagnostic_log')) {
                    wpc_diagnostic_log('PICTURE_LCP_SIZES',
                        'override id=' . $attachment_id . ' sizes="' . $smart_lcp_sizes . '"');
                }
            }

            
            $sizes = '100vw';
            if (preg_match('/sizes="([^"]*)"/', $img_tag, $sz)) {
                $sizes = $sz[1];
            }


            $img_is_lazy_for_auto = (stripos($img_tag, 'loading="lazy"') !== false);
            if ($img_is_lazy_for_auto && stripos($sizes, 'auto') === false) {
                $sizes = 'auto, ' . $sizes;
            }


            $wpc_cap_limit = 0;
            $is_mobile_for_cap = function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile();
            $is_adaptive_for_cap = !empty($settings['generate_adaptive'])
                && (string) $settings['generate_adaptive'] === '1';
            if ($is_mobile_for_cap && $is_adaptive_for_cap) {
                $mob_cap_stored = (int) get_option('wpc-min-mobile-width', 0);
                $mob_cap_final = (int) apply_filters('wpc_mobile_srcset_cap',
                    $mob_cap_stored > 0 ? $mob_cap_stored : 400,
                    isset($img_tag) ? (string) $img_tag : '');
                if ($mob_cap_final > 0 && ($mob_cap_stored > 0 || $mob_cap_final !== 400)) {
                    $wpc_cap_limit = $mob_cap_final;
                    $avif_srcset = array_filter($avif_srcset, function ($_, $w) use ($mob_cap_final) {
                        return (int) $w <= $mob_cap_final;
                    }, ARRAY_FILTER_USE_BOTH);
                    $webp_srcset = array_filter($webp_srcset, function ($_, $w) use ($mob_cap_final) {
                        return (int) $w <= $mob_cap_final;
                    }, ARRAY_FILTER_USE_BOTH);
                }
            }

            if ((!empty($avif_srcset) || !empty($webp_srcset)) && preg_match('/\s' . preg_quote($srcsetAttr, '/') . '="([^"]*)"/i', $img_tag, $wpc_final_attr)) {
                $wpc_final_need = [];
                foreach (wpc_srcset_parse($wpc_final_attr[1]) as $wpc_final_rung) {
                    $wpc_final_w = wpc_ladder_rung_width($wpc_final_rung[1], $wpc_final_rung[0]);
                    if ($wpc_final_w > 0 && ($wpc_cap_limit <= 0 || $wpc_final_w <= $wpc_cap_limit)) {
                        $wpc_final_need[] = $wpc_final_w;
                    }
                }
                if (wpc_avif_switch('off_webp_ladder_cover') && wpc_ladder_gaps($wpc_final_need, array_keys($avif_srcset), 'off_avif_disk_only')) {
                    $avif_srcset = [];
                }
                if (wpc_ladder_gaps($wpc_final_need, array_keys($webp_srcset), 'off_webp_ladder_cover')) {
                    $webp_srcset = [];
                }
            }

            $sources = '';
            if ($wpc_avif_ok && !empty($avif_srcset)) {
                ksort($avif_srcset);
                $sources .= '<source type="image/avif" ' . $srcsetAttr . '="' . implode(', ', $avif_srcset) . '" sizes="' . esc_attr($sizes) . '">';
            }
            if ($wpc_webp_ok && !empty($webp_srcset)) {
                ksort($webp_srcset);
                $sources .= '<source type="image/webp" ' . $srcsetAttr . '="' . implode(', ', $webp_srcset) . '" sizes="' . esc_attr($sizes) . '">';
            }

            
            
            if ($sources === '') {
                wpc_picture_why($wpc_avif_ok || $wpc_webp_ok ? 'no-source' : 'ceiling-off');
                return $img_tag;
            }
            return '<picture class="wpc-picture">' . $sources . $img_tag . '</picture>';
        },
        $content
    );
    wps_ic_picture_wrap::release();
    if (is_string($wpc_picture_content)) {
        $content = $wpc_picture_content;
    }

    
    if (!empty($picture_placeholders)) {
        $content = str_replace(array_keys($picture_placeholders), array_values($picture_placeholders), $content);
    }

    return $slider_images === [] ? $content : strtr($content, $slider_images);
}
add_filter('the_content', 'wpc_inject_picture_tags', 999);


function wpc_picture_tag_css() {
    $settings = get_option(WPS_IC_SETTINGS);
    if (empty($settings['picture_webp']) || $settings['picture_webp'] != '1') return;


    
    
    
    
    
    
    echo '<style>.wpc-picture:not([data-wpc-mir]){display:contents;}</style>' . "\n";
}
add_action('wp_head', 'wpc_picture_tag_css', 1);


function wpc_no_404_guess_for_upload_images($do_guess)
{
    $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    if ($uri !== '' && preg_match('#/wp-content/uploads/[^?]+\.(avif|webp|jpe?g|png|gif|svg|ico)(\?|$)#i', $uri)) {
        return false;
    }
    return $do_guess;
}
add_filter('do_redirect_guess_404_permalink', 'wpc_no_404_guess_for_upload_images');


function wpc_hard_404_for_upload_images()
{
    if (!function_exists('is_404') || !is_404()) {
        return;
    }


    $uri  = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    $path = $uri !== '' ? (string) parse_url($uri, PHP_URL_PATH) : '';
    if ($path === '' || !preg_match('#\.(avif|webp|jpe?g|png|gif|svg|ico|bmp|tiff?)$#i', $path)) {
        return;
    }
    status_header(404);
    nocache_headers();
    header('Content-Type: text/plain; charset=utf-8');
    header('X-WPC-Fast-404: tr');
    echo 'Not Found';
    exit;
}
add_action('template_redirect', 'wpc_hard_404_for_upload_images', 1);


function wpc_early_404_for_missing_upload_images()
{
    $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    if ($uri === '' || !preg_match('#^/wp-content/uploads/([^?\#]+\.(?:avif|webp|jpe?g|png|gif|svg|ico))(?:[?\#]|$)#i', $uri, $m)) {
        return;
    }
    $rel = rawurldecode($m[1]);
    if (strpos($rel, "\0") !== false || wpc_path_has_dot_segment($rel)) {
        return;
    }
    
    
    
    if (preg_match('/-\d+x\d+\.(?:avif|webp|jpe?g|png)$/i', $rel)
        && !(defined('WPC_RUNG_INTERCEPT_OFF') && WPC_RUNG_INTERCEPT_OFF)) {
        return;
    }
    $file = (defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : ABSPATH . 'wp-content') . '/uploads/' . $rel;
    if (@file_exists($file)) {
        return;
    }
    status_header(404);
    nocache_headers();
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not Found';
    exit;
}

function wpc_fonts_url_repair_init()
{
    $state = get_option('wpc_fonts_url_repair');
    if ($state === 'done' || (is_array($state) && !empty($state['wait']) && time() < (int) $state['wait'])) {
        return;
    }
    wps_ic_fonts::repairStoredUrls();
}

add_action('init', 'wpc_early_404_for_missing_upload_images', 0);
add_action('init', 'wpc_fonts_url_repair_init', 99);
add_action('wpc_upgrade_remote_lane', ['wps_ic', 'wpc_upgrade_remote_lane']);
add_action('admin_init', ['wps_ic_plan', 'admin_requests'], 5);
add_action('admin_init', ['wps_ic_plan', 'poll_if_due'], 6);


spl_autoload_register(function ($class_name) {
    if (strpos($class_name, 'wps_ic_') !== false) {
        $class_nameBase = str_replace('wps_ic_', '', $class_name);
        $class_name = $class_nameBase . '.class.php';
        $class_name_underscore = str_replace('_', '-', $class_name);
        if (file_exists(WPS_IC_DIR . 'classes/' . $class_name)) {
            include_once __DIR__ . '/classes/' . $class_name;
        } elseif (file_exists(WPS_IC_DIR . 'classes/' . $class_name_underscore)) {
            include_once __DIR__ . '/classes/' . $class_name_underscore;
        } elseif (file_exists(WPS_IC_DIR . 'addons/' . $class_nameBase . '/' . $class_name)) {
            include_once __DIR__ . '/addons/' . $class_nameBase . '/' . $class_name;
        }
    }
});

if (!function_exists('wpc_caps_store')) {
    










    function wpc_caps_store($caps, $unrestricted = false)
    {
        $rec = [
            'v'   => 1,
            't'   => time(),
            'un'  => $unrestricted ? 1 : 0,
            'caps' => [],
        ];
        foreach ((array) $caps as $k => $v) {
            $rec['caps'][(string) $k] = ((string) $v === '0') ? '0' : '1';
        }
        update_option('wpc_caps', $rec, false);
        
        foreach ($rec['caps'] as $k => $v) {
            set_transient($k . 'Enabled', $v, 5 * 60);
        }
        return $rec;
    }
}

if (!function_exists('wpc_caps_enabled')) {
    







    function wpc_caps_enabled($featureName)
    {
        if (defined('WPS_IC_AGENCY') && WPS_IC_AGENCY) {
            return true;
        }
        $name = (string) $featureName;

        
        $t = get_transient($name . 'Enabled');
        if ($t !== false && $t !== null) {
            return !((string) $t === '0');
        }

        $rec = get_option('wpc_caps');
        if (!is_array($rec) || empty($rec['t'])) {
            return false; 
        }
        if (isset($rec['caps'][$name])) {
            return ((string) $rec['caps'][$name] !== '0');
        }
        
        return !empty($rec['un']) || empty($rec['caps']);
    }
}

if (!function_exists('wpc_spawn_cron')) {
    












    function wpc_spawn_cron($ctx = '')
    {
        if (wpc_settings_save_active() || wpc_settings_save_request()) {
            return false;
        }
        if (!function_exists('spawn_cron') || !apply_filters('wpc_spawn_cron_on', true)) {
            return false;
        }
        if (defined('DOING_CRON') && DOING_CRON) {
            return false; 
        }
        $min  = (int) apply_filters('wpc_spawn_cron_min_interval', 60);
        $last = (int) get_option('wpc_cron_spawn_at', 0);
        $now  = time();
        if ($min > 0 && ($now - $last) < $min) {
            return false;
        }
        $claimed = null;
        try {
            if (add_option('wpc_cron_spawn_at', $now, '', false)) {
                $claimed = true;
            } else {
                global $wpdb;
                if (is_object($wpdb) && method_exists($wpdb, 'query')) {
                    $changed = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $now, 'wpc_cron_spawn_at', (string) $last));
                    if ($changed !== false) {
                        $claimed = $changed === 1;
                        if ($claimed && function_exists('wp_cache_delete')) {
                            wp_cache_delete('wpc_cron_spawn_at', 'options');
                            wp_cache_delete('alloptions', 'options');
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        if ($claimed === false) { return false; }
        if ($claimed === null) { update_option('wpc_cron_spawn_at', $now, false); }
        spawn_cron();
        return true;
    }
}

class wps_ic
{
    use wps_ic_agency_trait;

    public static $slug;
    public static $version;

    public static $api_key;
    public static $response_key;

    public static $settings;
    public static $zone_name;
    public static $quality;
    public static $options;
    public static $js_debug;
    public static $debug;
    public static $local;
    public static $media_lib_ajax;
    private static $accountStatus;
    public $integrations;
    public $upgrader;
    public $cache;
    public $cacheLogic;
    public $remote_restore;
    public $comms;
    public $notices;
    public $enqueues;
    public $templates;
    public $menu;
    public $ajax;
    public $media_library;
    public $compress;
    public $controller;
    public $log;
    public $bulk;
    public $queue;
    public $stats;
    public $cdn;
    public $mu;
    public $mainwp;
    public $offloading;
    public static $accStatusChecked;
    
    public static $siteAddressCheck = null;
    
    private static $siteAddressConfirmed = null;
    protected $excludes_class;

    


    public function __construct()
    {
        global $wps_ic;
        self::debug_log('Constructor');

        
        self::$slug = 'wpcompress';
        self::$version = '7.31.22';

        $development = get_option('wps_ic_development');
        if (!empty($development) && $development == 'true') {
            
            
            
            $wpc_dev_seen = (int) get_option('wpc_dev_flag_seen');
            if (!$wpc_dev_seen) {
                $wpc_dev_seen = time();
                update_option('wpc_dev_flag_seen', $wpc_dev_seen, false);
            }
            if (time() - $wpc_dev_seen > 86400) {
                delete_option('wps_ic_development');
                delete_option('wpc_dev_flag_seen');
            } else {
                self::$version = (string) (600 * (int) floor(time() / 600));
            }
        }

        $wps_ic = $this;
        self::$accStatusChecked = false;


        
        load_plugin_textdomain('wp-compress-image-optimizer', false, dirname(plugin_basename(WPC_CC_PLUGIN_FILE)) . '/langs');

        if ((!empty($_GET['wpc_visitor_mode']) && sanitize_text_field($_GET['wpc_visitor_mode']))) {
            
            new wps_ic_visitor_mode();
        }


        if (!empty($_GET['preload_mode'])) {
            die('Preloaded');
        }

        $isPostConnectivityTest = isset($_POST['action']) && sanitize_text_field($_POST['action']) === 'connectivityTest';
        $isGetConnectivityTest = isset($_GET['action']) && sanitize_text_field($_GET['action']) === 'connectivityTest';

        $isHeaderConnectivityTest = false;
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            $isHeaderConnectivityTest = isset($headers['Action']) && $headers['Action'] === 'connectivityTest';
        }

        if ($isPostConnectivityTest || $isGetConnectivityTest || $isHeaderConnectivityTest) {
            wpc_close_output_buffers(false);
            ob_start();
            echo json_encode(['message' => 'Connectivity Test passed.']);
            die();
        }


        if (!class_exists('wps_ic_cache')) {
            include_once WPS_IC_DIR . 'classes/cache.class.php';
        }

        $cache = new wps_ic_cache();
        $cache->purgeHooks();

        if (!class_exists('wps_ic_integrations')) {
            $this->integrations = null;
            return;
        }
        $this->integrations = new wps_ic_integrations();


        if (!defined('WPC_IS_LIGHT_AJAX') || !WPC_IS_LIGHT_AJAX) {
            $this->integrations->add_admin_hooks();
            $this->integrations->apply_admin_filters();
        }

        if (class_exists('WpeCommon')) {
            add_action('wpe_cache_flush', function() {
                $log = get_option('wpc_purge_debug_log', []);
                $log[] = date('Y-m-d H:i:s') . ' | WPE "Clear all caches" fired (wpe_cache_flush)';
                update_option('wpc_purge_debug_log', array_slice($log, -20), false);
            });
        }

        
        
        if (!defined('WPC_IS_LIGHT_AJAX') || !WPC_IS_LIGHT_AJAX) {
            $preload = new wps_ic_preload_warmup();
            $preload->setupCronPreload();
        }

        
        $cfCname = get_option(WPS_IC_CF_CNAME);
        $cf = get_option(WPS_IC_CF);
        if (!empty($cf) && !empty($cf['custom_cname']) && $cfCname === false) {
            wpc_cf_cname_persist($cf['custom_cname'], 'legacy-migration');
        }


        
        
    }


    public static function debug_log($message)
    {
        if (get_option('ic_debug') == 'log') {
            $log_file = WPS_IC_LOG . 'debug-log-' . date('d-m-Y') . '.txt';
            $time = current_time('mysql');

            if (!file_exists($log_file)) {
                fopen($log_file, 'a');
            }

            $log = file_get_contents($log_file);
            $log .= '[' . $time . '] - ' . $message . "\r\n";
            wpc_fs_put($log_file, $log);
        }
    }

    public static function generate_critical_cron()
    {
        $criticalCSS = new wps_criticalCss();
        if (method_exists($criticalCSS, 'generate_critical_cron')) { $criticalCSS->generate_critical_cron(); }
    }

    



    public static function checkPluginVersion()
    {


        if (wpc_warm_request()) {
            return;
        }


        
        
        if (!preg_match('/^\d+\.\d+/', (string) self::$version)) {
            return;
        }
        if (is_admin()) {
            if (class_exists('wps_ic_cache_integrations')) {
                wps_ic_cache_integrations::runLegacyDatedCopyMigration();
            }
            $installed_version = get_option('wpc_core_version');
            if ($installed_version !== false) {
                if (get_option('wpc_fresh_sd_pending', '') !== '' && function_exists('wpc_apply_fresh_install_smart_delivery')) {
                    wpc_apply_fresh_install_smart_delivery();
                }
                wpc_upgrade_smart_delivery_mode();
            }

            if (!is_string($installed_version) || !preg_match('/^\d+(\.\d+)+$/', $installed_version)) {
                if (function_exists('wpc_cache_first_log') && !empty($installed_version)) {
                    wpc_cache_first_log('upgrade-version-garbage', '', '', ['v' => substr((string) $installed_version, 0, 24)]);
                }
                $installed_version = '0';
            }

            
            
            
            
            $releaseVersion = defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : self::$version;
            if (version_compare($installed_version, $releaseVersion, '<') || wpc_admin_flag('simulateVersionChange')) {
                if (is_callable(['wps_ic_htaccess', 'removeLegacyConfigBackups'])) {
                    wps_ic_htaccess::removeLegacyConfigBackups();
                }

                
                
                if (get_transient('wpc_upgrade_lock')) {
                    return;
                }
                set_transient('wpc_upgrade_lock', 1, 300);

                
                
                
                if (function_exists('wpc_diag_window_disarm')) {
                    wpc_diag_window_disarm('upgrade');
                }


                
                
                
                
                
                $firstInstall = (get_option('wpc_core_version') === false);
                if (!$firstInstall && function_exists('wpc_plan_update_drift')) {
                    wpc_plan_update_drift();
                }
                if (class_exists('wps_cacheHtml')) {
                    wps_cacheHtml::retireExcludedAfterResponse();
                }
                if (function_exists('wpc_exclude_baseline_record')) {
                    wpc_exclude_baseline_record($firstInstall);
                }
                if (function_exists('wpc_update_window_open') && !$firstInstall) {
                    wpc_update_window_open();
                } elseif ($firstInstall && function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('update-window-skipped-first-install', '', '', ['v' => $releaseVersion]);
                }
                if ($firstInstall && get_option('wpc_fresh_sd24', '') === '') {
                    add_option('wpc_fresh_sd_pending', time(), '', 'no');
                }
                if ($firstInstall && function_exists('wpc_apply_fresh_install_smart_delivery')) {
                    wpc_apply_fresh_install_smart_delivery();
                }
                if (function_exists('wpc_arm_selfcheck_request')) {
                    wpc_arm_selfcheck_request();
                }
                self::wpc_cf_rules_schedule_if_needed();
                if (function_exists('wpc_fonts_htaccess_ensure_all')) {
                    wpc_fonts_htaccess_ensure_all();
                }


                $wpc_up_tries = (int) get_option("wpc_upgrade_attempts_" . md5($releaseVersion), 0);
                if ($wpc_up_tries >= 3) {
                    update_option("wpc_core_version", $releaseVersion, false);
                    delete_option("wpc_upgrade_attempts_" . md5($releaseVersion));
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('upgrade-degraded', '', '', ['tries' => $wpc_up_tries]);
                    }
                    return;
                }
                update_option("wpc_upgrade_attempts_" . md5($releaseVersion), $wpc_up_tries + 1, false);


                $wpc_upgrade_done = false;
                if (function_exists('register_shutdown_function')) {
                    register_shutdown_function(function () use (&$wpc_upgrade_done) {
                        if ($wpc_upgrade_done) {
                            return;
                        }
                        $wpc_le = function_exists('error_get_last') ? error_get_last() : null;
                        if (is_array($wpc_le) && isset($wpc_le['type'])
                            && in_array($wpc_le['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
                            error_log('[WPC Upgrade] HARD-FATAL during upgrade pass — wpc_core_version left UNBUMPED, next admin load will retry: '
                                . $wpc_le['message'] . ' @ ' . $wpc_le['file'] . ':' . $wpc_le['line']);
                        }
                    });
                }

                try {

                
                
                
                
                
                
                set_transient('wpc_crit_stale_' . md5('upgrade'), time(), 6 * HOUR_IN_SECONDS);

                
                
                
                if (function_exists('wpc_doctrine_reconcile')) {
                    wpc_doctrine_reconcile(false);
                }

                if (function_exists('wpc_wire_sig_files_sweep')) {
                    wpc_wire_sig_files_sweep();
                }

                
                $cacheObject = new wps_ic_cache();
                $cacheObject->purgeObjectCache();

                
                
                
                
                
                
                
                if (function_exists('wpc_v2_asset_mime_probe_run')) {
                    try {
                        delete_transient('wpc_v2_cf_asset_mime_retry');
                        delete_transient('wpc_v2_asset_probe_inflight');
                        wpc_v2_asset_mime_probe_run();
                    } catch (\Throwable $e) {
                    }
                }


                
                
                
                
                
                
                
                
                
                
                
                if (function_exists('wpc_v2_variant_identity_sweep_rearm')) {
                    wpc_v2_variant_identity_sweep_rearm();
                }

                foreach (['wpc_download_variants', 'wpc_retry_compress', 'wpc_v2_shutdown_drain_tick', 'wpc_credits_check_hook'] as $deleted_cron_hook) {
                    if (function_exists('wp_unschedule_hook')) {
                        wp_unschedule_hook($deleted_cron_hook);
                    } elseif (function_exists('wp_clear_scheduled_hook')) {
                        wp_clear_scheduled_hook($deleted_cron_hook);
                    }
                }

                if (function_exists('update_option'))    update_option('wpc_v2_force_provision', 1, false);
                if (function_exists('delete_option'))    delete_option('wpc_v2_selfheal_attempts');
                if (function_exists('delete_transient')) delete_transient('wpc_v2_selfheal_backoff');
                if (function_exists('wpc_v2_provision_ensure_bg')) {
                    wpc_v2_provision_ensure_bg('upgrade');
                }


                if (function_exists('wpc_page_cache_blocked_retire')) {
                    wpc_page_cache_blocked_retire();
                }

                $wpc_cache_settings = function_exists('get_option') ? get_option(WPS_IC_SETTINGS) : [];
                if (!empty($wpc_cache_settings['cache']['advanced']) && $wpc_cache_settings['cache']['advanced'] == '1') {
                    if (!class_exists('wps_ic_htaccess')) {
                        @(include_once WPS_IC_DIR . 'classes/htaccess.class.php');
                    }
                    if (class_exists('wps_ic_htaccess')) {
                        $htaccess = new wps_ic_htaccess();
                        $htaccess->setWPCache(true);
                        $htaccess->setAdvancedCache();
                    }
                }


                update_option('wpc_v2_force_provision', 1, false);
                
                if (function_exists('wpc_belt_receipt')) {
                    wpc_belt_receipt('provision-armed', ['why' => 'upgrade'], false, '');
                }
                if (function_exists('wpc_v2_schedule_config_sync')) {
                    wpc_v2_schedule_config_sync();
                } elseif (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                    && !wp_next_scheduled('wpc_v2_deferred_config_sync')) {
                    wp_schedule_single_event(time(), 'wpc_v2_deferred_config_sync');
                }

                


                $migrateSettings = get_option(WPS_IC_SETTINGS);
                $migrateDirty = false;
                if (is_array($migrateSettings)
                    && !empty($migrateSettings['generate_webp']) && $migrateSettings['generate_webp'] == '1' && !isset($migrateSettings['picture_webp'])) {
                    $migrateSettings['picture_webp'] = '1';
                    $migrateDirty = true;
                }


                if (is_array($migrateSettings) && function_exists('wpc_upgrade_nextgen_settings')) {
                    $migrateNextgen = wpc_upgrade_nextgen_settings($migrateSettings);
                    if ($migrateNextgen !== $migrateSettings) {
                        $migrateSettings = $migrateNextgen;
                        $migrateDirty = true;
                    }
                }

                
                
                
                if (is_array($migrateSettings) && array_key_exists('fixture-export', $migrateSettings)) {
                    unset($migrateSettings['fixture-export']);
                    $migrateDirty = true;
                }
                delete_option('wpc_fixture_export_armed_at');
                delete_option('wpc_fixture_export_last');
                delete_option('wpc_v2_landed_receipts');

                if ($migrateDirty) {
                    update_option(WPS_IC_SETTINGS, $migrateSettings);
                }

                
                
                $pluginOptions = get_option(WPS_IC_OPTIONS);
                if (is_array($pluginOptions) && !empty($pluginOptions['api_key'])
                    && function_exists('wpc_apply_link_preset')
                    && apply_filters('wpc_upgrade_apply_preset', true)) {
                    wpc_apply_link_preset('upgrade');
                }


                
                update_option('wpc_upgrade_prev_version', (string) $installed_version, false);
                if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')) {
                    if (!wp_next_scheduled('wpc_upgrade_remote_lane')) {
                        wp_schedule_single_event(time(), 'wpc_upgrade_remote_lane');
                    }
                    if (function_exists('spawn_cron')) {
                        wpc_spawn_cron();
                    }
                } else {
                    self::wpc_upgrade_remote_lane();
                }


                try {
                    $staticServeSettings = function_exists('get_option') ? get_option(WPS_IC_SETTINGS) : [];
                    if (!class_exists('wps_ic_htaccess')) {
                        @(include_once WPS_IC_DIR . 'classes/htaccess.class.php');
                    }
                    if (class_exists('wps_ic_htaccess')) {
                        if (is_array($staticServeSettings) && !empty($staticServeSettings['static-serve']) && $staticServeSettings['static-serve'] == '1') {
                            (new wps_ic_htaccess())->applyStaticServe();
                        } else {
                            (new wps_ic_htaccess())->refreshStaticServeBlock();
                        }
                    }
                } catch (\Throwable $e) {
                }


                update_option("wpc_core_version", $releaseVersion, false);
                delete_option("wpc_upgrade_attempts_" . md5($releaseVersion));


                
                $wpc_upgrade_done = true;

                } catch (\Throwable $wpc_upgrade_err) {


                    error_log('[WPC Upgrade] CAUGHT upgrade-pass error — wpc_core_version left UNBUMPED, next admin load will retry: '
                        . $wpc_upgrade_err->getMessage() . ' @ ' . $wpc_upgrade_err->getFile() . ':' . $wpc_upgrade_err->getLine());
                }
            }

            
            if (empty(get_option('wpc_cf_bypass_v7'))) {
                if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')) {
                    if (!wp_next_scheduled('wpc_upgrade_remote_lane')) {
                        wp_schedule_single_event(time(), 'wpc_upgrade_remote_lane');
                    }
                } else {
                    self::wpc_upgrade_remote_lane();
                }
            }


            if (get_option('wpc_avif_natural_default_v70') !== '1') {
                $avifNatSettings = get_option(WPS_IC_SETTINGS);
                if (is_array($avifNatSettings)) {
                    $avifNatSettings['avif-natural-source'] = '1';
                    update_option(WPS_IC_SETTINGS, $avifNatSettings);
                }
                update_option('wpc_avif_natural_default_v70', '1');
            }
        }
    }

    






    public static function wpc_cf_rules_schedule_if_needed()
    {
        try {
            $cf = get_option(WPS_IC_CF);
            if (!is_array($cf) || empty($cf['token']) || empty($cf['zone'])) { return; }
            if (!class_exists('wps_ic_cf_rules')) { return; }
            if (function_exists('wpc_cf_audit_schedule')) { wpc_cf_audit_schedule(); }
            $stamp = get_option('wpc_cf_devkey_verified', []);
            if (($stamp['zone'] ?? '') === $cf['zone'] && !wps_ic_cf_rules::needs_converge($cf['zone'])) { return; }
            if (!function_exists('wp_schedule_single_event') || !function_exists('wp_next_scheduled')) { return; }
            if (wp_next_scheduled('wpc_cf_rules_converge')) { return; }
            wp_schedule_single_event(time(), 'wpc_cf_rules_converge');
            if (function_exists('wpc_spawn_cron')) { wpc_spawn_cron('cf-rules-converge'); }
        } catch (\Throwable $e) {
            
        }
    }

    




    public static function wpc_upgrade_remote_lane()
    {
        
        
        
        
        try {
            if (function_exists('wpc_v2_asset_mime_probe_run')
                && (string) get_option('wpc_v2_cf_asset_mime_ok', '') !== '1') {
                $settings = get_option(WPS_IC_SETTINGS);
                if (is_array($settings) && !empty($settings['live-cdn']) && (string) $settings['live-cdn'] === '1'
                    && !(function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed())
                    && wpc_v2_asset_mime_probe_run()
                    && class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
                    wps_ic_cache::removeHtmlCacheFiles('all');
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('natural-converged', '', '', ['src' => 'upgrade']);
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        try {
            $cfReassert = get_option(WPS_IC_CF);
            if (!empty($cfReassert['token']) && !empty($cfReassert['zone'])) {
                if (!class_exists('WPC_CloudflareAPI')) {
                    function_exists('wpc_plugin_dependency_load') && wpc_plugin_dependency_load('addons/cf-sdk/cf-sdk.php', 'class', 'WPC_CloudflareAPI');
                }
                if (class_exists('WPC_CloudflareAPI')) {
                    $cfReassertSdk = new WPC_CloudflareAPI($cfReassert['token']);
                    
                    $cfSettings = isset($cfReassert['settings']) && is_array($cfReassert['settings']) ? $cfReassert['settings'] : [];
                    if (method_exists($cfReassertSdk, 'configureCF')) {
                        $cfReassertSdk->configureCF(
                            isset($cfSettings['edge-cache']) ? (string) $cfSettings['edge-cache'] : 'home',
                            !empty($cfSettings['assets']) && (string) $cfSettings['assets'] === '1'
                        );
                    }
                    $previousVersion = (string) get_option('wpc_upgrade_prev_version', '');
                    if ($previousVersion !== '' && version_compare($previousVersion, apply_filters('wpc_edge_reset_below', '7.10.210'), '<')
                        && method_exists($cfReassertSdk, 'purgeSiteHosts')) {
                        $cfReassertSdk->purgeSiteHosts($cfReassert['zone'], true);
                        if (function_exists('wpc_auto_journal')) {
                            wpc_auto_journal('edge-reset-on-upgrade', ['from' => substr($previousVersion, 0, 16)]);
                        }
                    }
                    
                    
                    
                    
                    
                    
                    
                    
                    if (empty(get_option('wpc_cf_bypass_v7'))) {
                        $cfReassertSdk->addCdnBypassRule($cfReassert['zone']);
                        $cfReassertSdk->whitelistIPs($cfReassert['zone']);
                        
                        update_option('wpc_cf_bypass_v7', '1');
                    }
                    if (method_exists($cfReassertSdk, 'retireRendererAllowRule')) {
                        try { $cfReassertSdk->retireRendererAllowRule($cfReassert['zone']); } catch (\Throwable $e) {}
                    }
                }
            } elseif (empty(get_option('wpc_cf_bypass_v7'))) {
                update_option('wpc_cf_bypass_v7', '1');
            }
        } catch (\Throwable $e) {
            error_log('[WPC Upgrade] remote lane CF step failed: ' . $e->getMessage());
        }
        
        
        
        
        
        
        $resynced = function_exists('wpc_policy_cohort') && wpc_policy_cohort('plan_update_drift') === 1
            && is_array(get_option('wpc_plan_update_state', null));
        try {
            
            
            
            
            
            
            $resyncSettings = get_option(WPS_IC_SETTINGS);
            $resyncVersion = defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : 'x';
            if (!$resynced && is_array($resyncSettings) && (function_exists('wpc_crit_setting_on') ? wpc_crit_setting_on($resyncSettings) : (!empty($resyncSettings['critical']['css']) && (string) $resyncSettings['critical']['css'] === '1'))
                && apply_filters('wpc_upgrade_resync', true)
                && (string) get_option('wpc_upgrade_resync_v', '') !== $resyncVersion) {
                update_option('wpc_upgrade_resync_v', $resyncVersion, false);
                if (function_exists('wpc_crit_purge_redispatch')) {
                    wpc_crit_purge_redispatch(true);
                }
                if (function_exists('wpc_pl_sched') && class_exists('wps_ic_url_key') && function_exists('home_url')) {
                    $homeKey = ltrim((string) (new wps_ic_url_key())->setup(home_url('/')), '/');
                    if ($homeKey !== '') {
                        foreach ([150, 330] as $waveDelay) {
                            wpc_pl_sched(time() + $waveDelay, 'wpc_crit_resync_wave', [$homeKey, (int) $waveDelay]);
                        }
                    }
                }
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('upgrade-resync', '', '', ['v' => $resyncVersion]);
                }
                $resynced = true;
            }
        } catch (\Throwable $e) {
        }
        try {
            if (function_exists('wpc_warm_home_dispatch_queue')
                && (!$resynced || (function_exists('wpc_warm_home_push_on') && wpc_warm_home_push_on()))) {
                wpc_warm_home_dispatch_queue('upgrade', $resynced ? 100 : 0);
            }
        } catch (\Throwable $e) {
        }
        
        
        error_log(sprintf('[WPC Upgrade] remote lane done [t=%dms peak=%.0fM]',
            (int) round((microtime(true) - (isset($_SERVER['REQUEST_TIME_FLOAT']) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime(true))) * 1000),
            memory_get_peak_usage(true) / 1048576));
    }

    public static function deleteTests()
    {
        
        delete_transient('wpc_test_running');
        delete_transient('wpc_initial_test');
        delete_option(WPC_WARMUP_LOG_SETTING);
        delete_option('wps_ic_gen_hp_url');
    }


    public static function get_wp_filesize($imageID)
    {
        $filepath = get_attached_file($imageID);
        $filesize = filesize($filepath);
        $filesize = wps_ic_format_bytes($filesize, null, null, false);

        return $filesize;
    }

    public static function getAccountQuota($data, $quotaType)
    {
        $proSite = get_option('wps_ic_prosite');
        $options = get_option(WPS_IC_OPTIONS);

        if (empty($data) || empty($options['response_key'])) {
            return ['local' => 0, 'live' => 0, 'liveQuota' => 0, 'localQuota' => 0, 'liveShared' => 0, 'localShared' => 0];
        }

        $liveShared = 0;
        $localShared = 0;

        if (!empty($data->account->liveShared)) {
            $liveShared = $data->account->liveShared;
        }

        if (!empty($data->account->localShared)) {
            $localShared = $data->account->localShared;
        }

        $liveQuota = 0;

        if ($data->account->quotaType == 'requests' || $data->account->quotaType == 'requests-combined') {
            
            $liveCredits = $data->account->leftover . ' Requests Left';

            if (empty($data->liveCredits)) {
                $data->liveCredits = (object)['formatted' => '', 'value' => 0];
            }

            if (!empty($data->liveCredits->value)) {
                $liveQuota = $data->liveCredits->value;
            }

            if (!empty($proSite) && $proSite) {
                $localCredits = 'Unlimited';
                $localQuota = 'Unlimited';
            } else {
                $localCredits = $data->liveCredits->formatted . ' Images Left';
                $localQuota = $data->liveCredits->value;
            }
        } else {
            
            $liveCredits = $data->account->leftover . ' Left';

            if (!empty($data->liveCredits->value)) {
                $liveQuota = $data->liveCredits->value;
            }

            if (!empty($proSite) && $proSite) {
                $localCredits = 'Unlimited';
                $localQuota = 'Unlimited';
            } else {
                
                
                $localCredits = 0;
                $localQuota = 0;
            }
        }

        if (empty($proSite)) {
            if ($localShared) {
                $localCredits = 'Shared Credits';
                $localCredits = 'Shared';
            }

            if ($liveShared) {
                $liveShared = 'Shared Credits';
                $liveCredits = 'Shared';
            }
        } else {
            $localCredits = 'Unlimited &infin;';
            $localCredits = 'Unlimited &infin;';
            $liveShared = 'Unlimited &infin;';
            $liveCredits = 'Unlimited &infin;';
        }

        return ['local' => $localCredits, 'live' => $liveCredits, 'liveQuota' => $liveQuota, 'localQuota' => $localQuota, 'liveShared' => $liveShared, 'localShared' => $localShared];
    }


    public static function getAccountStatusMemory($force = false)
    {
        if (!empty($_GET['refresh']) || $force) {
            delete_transient('wps_ic_account_status');
        }

        $transient_data = get_transient('wps_ic_account_status');

        if (!$transient_data || empty($transient_data)) {
            self::debug_log('Not In Memory');
            self::$accountStatus = self::check_account_status();

            return self::$accountStatus;
        } else {
            self::debug_log('In Memory');
            self::debug_log(print_r($transient_data, true));

            return $transient_data;
        }
    }

    





    public static function site_address_matches($registered, $local)
    {
        $normalise = function ($address) {
            $address = trim((string) $address);
            if ($address === '') {
                return '';
            }
            $address = preg_replace('#^(?:[a-z][a-z0-9+.\-]*:)?//#i', '', $address);
            $parts = parse_url('http://' . $address);
            if (!is_array($parts) || empty($parts['host'])) {
                return '';
            }
            $host = strtolower($parts['host']) . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
            return $host . rtrim(isset($parts['path']) ? (string) $parts['path'] : '', '/');
        };
        $registered = $normalise($registered);
        return $registered !== '' && $registered === $normalise($local);
    }

    





    public static function site_address_matches_install($registered)
    {
        $own = [];
        if (function_exists('get_option')) {
            $own[] = get_option('siteurl');
        }
        if (function_exists('site_url')) {
            $own[] = site_url();
        }
        foreach ($own as $address) {
            if (is_string($address) && trim($address) !== '' && self::site_address_matches($registered, trim($address))) {
                return true;
            }
        }
        foreach (self::declared_language_domains($own[0] ?? '') as $domain) {
            if (self::site_address_matches($registered, $domain)) {
                return true;
            }
        }
        $aliases = function_exists('apply_filters') ? apply_filters('wpc_site_address_aliases', [], (string) $registered) : [];
        if (is_array($aliases)) {
            foreach ($aliases as $alias) {
                if (is_string($alias) && trim($alias) !== '' && self::site_address_matches($registered, trim($alias))) {
                    return true;
                }
            }
        }
        return false;
    }

    




    private static function declared_language_domains($stored)
    {
        if (!is_string($stored) || trim($stored) === '' || !function_exists('get_option')) {
            return [];
        }
        $pll = get_option('polylang');
        if (!is_array($pll) || (int) ($pll['force_lang'] ?? 0) !== 3 || !isset($pll['domains']) || !is_array($pll['domains'])) {
            return [];
        }
        $domains = [];
        foreach ($pll['domains'] as $domain) {
            if (is_string($domain) && trim($domain) !== '') {
                $domains[] = trim($domain);
            }
        }
        foreach ($domains as $domain) {
            if (self::site_address_matches($domain, trim($stored))) {
                return $domains;
            }
        }
        return [];
    }

    





    public static function site_address_confirmed($sender = '')
    {
        if (self::$siteAddressConfirmed !== null) {
            return self::$siteAddressConfirmed;
        }
        self::$siteAddressCheck = null;
        $cached = $sender === 'config-sync-self-poll' ? get_option('wps_ic_credits_call') : null;
        $checked_at = (int) get_option('wpc_credits_read_at', 0);
        if (is_object($cached) && !empty($cached->site_url) && $checked_at > 0 && time() - $checked_at < 3600) {
            $registered = trim((string) $cached->site_url);
            self::$siteAddressCheck = ['registered' => $registered, 'local' => trim(site_url()),
                'matches' => self::site_address_matches_install($registered)];
        } else {
            self::check_account_status(true);
        }
        $check = self::$siteAddressCheck;
        if (is_array($check) && !empty($check['matches'])) {
            return self::$siteAddressConfirmed = true;
        }
        $why = !is_array($check) ? 'address-unverified' : ($check['registered'] === '' ? 'address-unregistered' : 'url-changed');
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('config-sync-refused', '', '', [
                'why'        => $why,
                'registered' => is_array($check) ? (string) $check['registered'] : '',
                'local'      => function_exists('site_url') ? (string) site_url() : '',
                'sender'     => (string) $sender,
            ]);
        }
        return self::$siteAddressConfirmed = false;
    }

    




    public static function disconnect_for_site_address_change($registered, $local)
    {
        $registered = (string) $registered;
        $local      = (string) $local;

        $logs = get_option('wps_ic_url_changed_log', []);
        if (!is_array($logs)) {
            $logs = [];
        }
        if (count($logs) > 20) {
            $logs = array_slice($logs, -20);
        }
        $logs[] = [
            'ts'          => current_time('mysql'),
            'site_url'    => $local,
            'api_url'     => $registered,
            'request_uri' => isset($_SERVER['REQUEST_URI']) ? wpc_request_path($_SERVER['REQUEST_URI']) : '',
            'host'        => isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '',
        ];
        update_option('wps_ic_url_changed_log', $logs, false);
        if (function_exists('wpc_record_key_removal')) {
            wpc_record_key_removal('url-changed', ['site_url' => $local, 'api_url' => $registered]);
        }

        $options = get_option(WPS_IC_OPTIONS);
        if (!is_array($options)) {
            $options = [];
        }
        $options['api_key'] = '';
        $options['response_key'] = '';
        $options['orp'] = '';
        $options['regExUrl'] = '';
        $options['regexpDirectories'] = '';
        update_option(WPS_IC_OPTIONS, $options);
        foreach ([defined('WPS_IC_OPTIONS_V2') ? WPS_IC_OPTIONS_V2 : 'wps_ic_options', defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings'] as $key_opt) {
            $held = get_option($key_opt);
            if (is_array($held) && !empty($held['api_key'])) {
                $held['api_key'] = '';
                update_option($key_opt, $held);
            }
        }
        delete_transient('wps_ic_account_status');

        
        if (function_exists('wpc_v2_identity_clear')) {
            wpc_v2_identity_clear();
        }
        update_option('wps_ic_url_changed', ['registered' => $registered, 'local' => $local, 'ts' => time()]);
        self::$siteAddressConfirmed = false;

        $page_request = is_admin() && !(function_exists('wp_doing_ajax') && wp_doing_ajax())
            && !(function_exists('wp_doing_cron') && wp_doing_cron())
            && !(defined('WP_CLI') && WP_CLI) && !(defined('REST_REQUEST') && REST_REQUEST);
        if ($page_request && !isset($_GET['_wpc_refreshed'])) {
            $url = add_query_arg('_wpc_refreshed', '1', wp_get_referer() ?: admin_url());
            wp_safe_redirect($url);
            exit;
        }
    }

    public static function check_account_status($ignore_transient = false)
    {
        
        self::debug_log('Check Account Status');

        if (!empty($_GET['refresh']) || $ignore_transient) {
            delete_transient('wps_ic_account_status');
        }

        $transient_data = get_transient('wps_ic_account_status');
        if (!empty($transient_data) && $transient_data !== 'no-site-found' && self::$accStatusChecked) {
            self::debug_log('Check Account Status - In Transient');

            return $transient_data;
        }

        
        if (!empty($transient_data) && $transient_data !== 'no-site-found' && !$ignore_transient && empty($_GET['refresh'])) {
            $credits_checked_at = (int) get_option('wpc_credits_checked_at');
            if (time() - $credits_checked_at < 60) {
                self::$accStatusChecked = true;

                return $transient_data;
            }
        }

        
        
        
        
        
        if (!empty($transient_data) && $transient_data !== 'no-site-found'
            && !$ignore_transient && empty($_GET['refresh'])
            && !(defined('DOING_CRON') && DOING_CRON)
            && apply_filters('wpc_account_status_async', true)) {
            if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                && !wp_next_scheduled('wpc_account_status_refresh')) {
                wp_schedule_single_event(time() + 2, 'wpc_account_status_refresh');
                wpc_spawn_cron();
            }
            self::$accStatusChecked = true;
            return $transient_data;
        }

        self::debug_log('Check Account Status - Call API');

        $options = get_option(WPS_IC_OPTIONS);
        $settings = get_option(WPS_IC_SETTINGS);

        


        if (!$options || empty($options['api_key'])) {
            $data = [];
            $data['account']['allow_local'] = false;
            $data['account']['allow_live'] = false;
            $data['account']['allow_cname'] = false;
            $data['account']['type'] = 'shared';
            $data['account']['projected_flag'] = 1;

            $data['account'] = (object)$data['account'];

            $data['bytes']['leftover'] = '0';
            $data['bytes']['cdn_bandwidth'] = '0';
            $data['bytes']['cdn_requests'] = '0';
            $data['bytes']['bandwidth_savings'] = '0';
            $data['bytes']['bandwidth_savings_bytes'] = '0';
            $data['bytes']['original_bandwidth'] = '0';
            $data['bytes']['projected'] = '0';
            
            $data['bytes']['local_requests'] = '0';
            $data['bytes']['local_savings'] = '0';
            $data['bytes']['local_original'] = '0';
            $data['bytes']['local_optimized'] = '0';

            $data['bytes'] = (object)$data['bytes'];

            $data['formatted']['leftover'] = '0 MB';
            $data['formatted']['cdn_bandwidth'] = '0 MB';
            $data['formatted']['cdn_requests'] = '0';
            $data['formatted']['bandwidth_savings'] = '0 MB';
            $data['formatted']['bandwidth_savings_bytes'] = '0 MB';
            $data['formatted']['package_without_extra'] = '0';
            $data['formatted']['original_bandwidth'] = '0 MB';
            $data['formatted']['projected'] = '0 MB';

            
            $data['formatted']['local_requests'] = '0';
            $data['formatted']['local_savings'] = '0 MB';
            $data['formatted']['local_original'] = '0 MB';
            $data['formatted']['local_optimized'] = '0 MB';

            $data['formatted'] = (object)$data['formatted'];

            $data = (object)$data;

            $body = ['success' => true, 'data' => $data];
            $body = (object)$body;

            return $data;
        }

        
        $saved_credits_call = get_option('wps_ic_credits_call');

        
        $api_timeout = !empty($saved_credits_call) ? 2 : 5;

        
        update_option('wpc_credits_checked_at', time(), false);

        
        $url = 'https://apiv3.wpcompress.com/api/site/credits';
        $call = wpc_tls_request('wp_remote_get', $url, ['timeout' => $api_timeout, 'sslverify' => wpc_service_sslverify($url), 'user-agent' => WPS_IC_API_USERAGENT, 'headers' => ['apikey' => $options['api_key'], 'plugin-version' => self::$version]]);

        if (wp_remote_retrieve_response_code($call) == 200) {

            $json = $body = wp_remote_retrieve_body($call);

            $body = json_decode($body);

            
            if (!empty($body) && $body !== 'no-site-found') {
                update_option('wps_ic_credits_call', $body);
            }

            set_transient('wps_ic_account_status_call', $body, WPS_IC_ACCOUNT_STATUS_MEMORY);

            if (!empty($body) && $body !== 'no-site-found') {
                
                $body = self::createObjectFromJson($json);

                
                
                
                $site_url = trim(site_url());
                $api_url  = trim(($body->site->site_url ?? ''));
                self::$siteAddressCheck = ['registered' => $api_url, 'local' => $site_url,
                    'matches' => ($api_url !== '' && self::site_address_matches_install($api_url))];
                if ($api_url !== '') {
                    update_option('wpc_credits_read_at', time(), false);
                }

                if (!empty($site_url) && !empty($api_url) && !self::$siteAddressCheck['matches']) {
                    self::disconnect_for_site_address_change($api_url, $site_url);
                    return false;
                }


                $allow_local = $body->account->allowLocal;
                $allow_live = $body->account->allowLive;
                $quota_type = $body->account->quotaType;
                $proSite = $body->account->proSite;

                if ($quota_type == 'pageviews') {
                    $package_caps = isset($body->packageConfiguration) ? (array) $body->packageConfiguration : [];

                    $data = [];
                    $data['account']['quotaType'] = 'pageviews';

                    $data['account'] = (object)$data['account'];

                    $data['bytes']['bandwidth_savings'] = $body->bytes->bandwidth_savings;
                    $data['formatted']['bandwidth_savings'] = $body->formatted->bandwidth_savings;
                    
                    $data['bytes']['original_bandwidth'] = $body->bytes->original_bandwidth;
                    $data['formatted']['original_bandwidth'] = $body->formatted->original_bandwidth;

                    $data['bytes']['pageviews'] = $body->pageviews;
                    $data['bytes']['usedPageviews'] = $body->usedPageviews;
                    $data['bytes']['monthly']['requests'] = $body->monthly->requests;
                    $data['bytes']['monthly']['bytes'] = $body->monthly->bytes;
                    $data['bytes']['leftover'] = $data['bytes']['pageviews'] - $data['bytes']['usedPageviews'];

                    $data['bytes'] = (object)$data['bytes'];


                    $data['formatted']['pageviews'] = $body->pageviews;
                    $data['formatted']['usedPageviews'] = $body->usedPageviews;
                    $data['formatted']['monthly']['requests'] = $body->monthly->formatted->requests;
                    $data['formatted']['monthly']['bytes'] = $body->monthly->formatted->bytes;
                    $data['formatted']['leftover'] = $data['formatted']['pageviews'] - $data['formatted']['usedPageviews'];

                    $data['formatted'] = (object)$data['formatted'];
                    $data = (object)$data;

                    $body = ['success' => true, 'data' => $data];
                    $body = (object)$body;

                    
                    set_transient('wps_ic_account_status', $body->data, WPS_IC_ACCOUNT_STATUS_MEMORY);
                    self::$accStatusChecked = true;
                    
                    
                    
                    
                    
                    if (function_exists('wpc_caps_store')) {
                        if (empty($package_caps)) {
                            wpc_caps_store([], true);
                        } else {
                            wpc_caps_store($package_caps, false);
                        }
                    }
                    return $body->data;
                }
                else {

                    
                    if (!empty($proSite) && $proSite == '1') {
                        update_option('wps_ic_prosite', true);
                    } else {
                        update_option('wps_ic_prosite', false);
                    }

                    
                    set_transient('wps_ic_account_status', $body, WPS_IC_ACCOUNT_STATUS_MEMORY);
                    self::$accStatusChecked = true;

                    
                    
                    
                    
                    
                    
                    
                    
                    wpc_account_flags_sync(json_decode($json), 'account-status');
                }

                
                if (empty($body->packageConfiguration)) {
                    
                    
                    if (function_exists('wpc_caps_store')) { wpc_caps_store([], true); }
                }
                else {
                    
                    $packageConfig = (array)$body->packageConfiguration;
                    
                    
                    if (function_exists('wpc_caps_store')) { wpc_caps_store($packageConfig, false); }
                    if (!empty($packageConfig)) {
                        foreach ($packageConfig as $key => $value) {
                            set_transient($key . 'Enabled', $value, 5 * 60); 

                            if ($value == '0') {
                                switch ($key) {
                                    case 'cdn':
                                        $settings['live-cdn'] = 0;
                                        $settings['serve'] = ['jpg' => 0, 'png' => 0, 'gif' => 0, 'svg' => 0, 'css' => 0, 'js' => 0, 'fonts' => 0];
                                        $settings['css'] = 0;
                                        $settings['js'] = 0;
                                        $settings['fonts'] = 0;
                                        break;
                                    case 'adaptive':
                                        $settings['generate_adaptive'] = 0;
                                        $settings['generate_webp'] = 0;
                                        $settings['retina'] = 0;
                                        $settings['background-sizing'] = 0;
                                        break;
                                    case 'lazy':
                                        $settings['lazy'] = 0;
                                        $settings['nativeLazy'] = 0;
                                        $settings['lazySkipCount'] = 4;
                                        break;
                                    case 'local':
                                        $settings['local'] = ['media-library' => 0];
                                        $settings['on-upload'] = 0;
                                        break;
                                    case 'caching':
                                        $settings['cache'] = ['advanced' => 0, 'mobile' => 0, 'minify' => 0];
                                        break;
                                    case 'css':
                                        $settings['critical']['css'] = 0;
                                        break;
                                    case 'js':
                                        $settings['inline-js'] = 0;
                                        break;
                                    case 'delay-js':
                                        $settings['delay-js'] = 0;
                                        break;

                                }
                            }
                        }
                    }
                }

                return $body;
            } else {
                
                
                
                
                if (!empty($saved_credits_call)) {
                    set_transient('wps_ic_account_status_call', $saved_credits_call, WPS_IC_ACCOUNT_STATUS_MEMORY);
                    return $saved_credits_call;
                }
                return false;
            }
        } else if (wp_remote_retrieve_response_code($call) == 401) {
            
            
            
            
            if (!empty($saved_credits_call)) {
                return $saved_credits_call;
            }
            return false;
        } else {
            
            if (!empty($saved_credits_call)) {
                self::debug_log('Check Account Status - Using Saved Results');

                $body = $saved_credits_call;
                $json = json_encode($body);

                set_transient('wps_ic_account_status_call', $body, WPS_IC_ACCOUNT_STATUS_MEMORY);

                if (!empty($body) && $body !== 'no-site-found') {
                    
                    $body = self::createObjectFromJson($json);
                    $allow_local = $body->account->allowLocal;
                    $allow_live = $body->account->allowLive;
                    $quota_type = $body->account->quotaType;
                    $proSite = $body->account->proSite;

                    if ($quota_type == 'pageviews') {

                        $data = [];
                        $data['account']['quotaType'] = 'pageviews';

                        $data['account'] = (object)$data['account'];

                        $data['bytes']['bandwidth_savings'] = $body->bytes->bandwidth_savings;
                        $data['formatted']['bandwidth_savings'] = $body->formatted->bandwidth_savings;
                        
                        $data['bytes']['original_bandwidth'] = $body->bytes->original_bandwidth;
                        $data['formatted']['original_bandwidth'] = $body->formatted->original_bandwidth;

                        $data['bytes']['pageviews'] = $body->pageviews;
                        $data['bytes']['usedPageviews'] = $body->usedPageviews;
                        $data['bytes']['monthly']['requests'] = $body->monthly->requests;
                        $data['bytes']['monthly']['bytes'] = $body->monthly->bytes;
                        $data['bytes']['leftover'] = $data['bytes']['pageviews'] - $data['bytes']['usedPageviews'];

                        $data['bytes'] = (object)$data['bytes'];


                        $data['formatted']['pageviews'] = $body->pageviews;
                        $data['formatted']['usedPageviews'] = $body->usedPageviews;
                        $data['formatted']['monthly']['requests'] = $body->monthly->formatted->requests;
                        $data['formatted']['monthly']['bytes'] = $body->monthly->formatted->bytes;
                        $data['formatted']['leftover'] = $data['formatted']['pageviews'] - $data['formatted']['usedPageviews'];

                        $data['formatted'] = (object)$data['formatted'];
                        $data = (object)$data;

                        $body = ['success' => true, 'data' => $data];
                        $body = (object)$body;

                        
                        set_transient('wps_ic_account_status', $body->data, WPS_IC_ACCOUNT_STATUS_MEMORY);
                        self::$accStatusChecked = true;

                        return $body->data;
                    } else {

                        
                        if (!empty($proSite) && $proSite == '1') {
                            update_option('wps_ic_prosite', true);
                        } else {
                            update_option('wps_ic_prosite', false);
                        }

                        
                        set_transient('wps_ic_account_status', $body, WPS_IC_ACCOUNT_STATUS_MEMORY);
                        self::$accStatusChecked = true;

                        wpc_account_flags_sync(json_decode($json), 'account-status', 'replay');
                    }
                    
                    if (empty($body->packageConfiguration)) {
                        
                        if (function_exists('wpc_caps_store')) { wpc_caps_store([], true); }
                    } else {
                        
                        $packageConfig = (array)$body->packageConfiguration;
                        if (function_exists('wpc_caps_store')) { wpc_caps_store($packageConfig, false); }
                        if (!empty($packageConfig)) {
                            foreach ($packageConfig as $key => $value) {
                                set_transient($key . 'Enabled', $value, 5 * 60); 

                                if ($value == '0') {
                                    switch ($key) {
                                        case 'cdn':
                                            $settings['live-cdn'] = 0;
                                            $settings['serve'] = ['jpg' => 0, 'png' => 0, 'gif' => 0, 'svg' => 0, 'css' => 0, 'js' => 0, 'fonts' => 0];
                                            $settings['css'] = 0;
                                            $settings['js'] = 0;
                                            $settings['fonts'] = 0;
                                            break;
                                        case 'adaptive':
                                            $settings['generate_adaptive'] = 0;
                                            $settings['generate_webp'] = 0;
                                            $settings['retina'] = 0;
                                            $settings['background-sizing'] = 0;
                                            break;
                                        case 'lazy':
                                            $settings['lazy'] = 0;
                                            $settings['nativeLazy'] = 0;
                                            $settings['lazySkipCount'] = 4;
                                            break;
                                        case 'local':
                                            $settings['local'] = ['media-library' => 0];
                                            $settings['on-upload'] = 0;
                                            break;
                                        case 'caching':
                                            $settings['cache'] = ['advanced' => 0, 'mobile' => 0, 'minify' => 0];
                                            break;
                                        case 'css':
                                            $settings['critical']['css'] = 0;
                                            break;
                                        case 'js':
                                            $settings['inline-js'] = 0;
                                            break;
                                        case 'delay-js':
                                            $settings['delay-js'] = 0;
                                            break;

                                    }
                                }
                            }
                        }
                    }

                    return $body;
                }
            }

            
            $data = [];
            $data['account']['allow_local'] = false;
            $data['account']['allow_live'] = false;
            $data['account']['allow_cname'] = false;
            $data['account']['type'] = 'shared';
            $data['account']['projected_flag'] = 1;

            $data['account'] = (object)$data['account'];

            $data['bytes']['leftover'] = '0';
            $data['bytes']['cdn_bandwidth'] = '0';
            $data['bytes']['cdn_requests'] = '0';
            $data['bytes']['bandwidth_savings'] = '0';
            $data['bytes']['bandwidth_savings_bytes'] = '0';
            $data['bytes']['original_bandwidth'] = '0';
            $data['bytes']['projected'] = '0';

            
            $data['bytes']['local_requests'] = '0';
            $data['bytes']['local_savings'] = '0';
            $data['bytes']['local_original'] = '0';
            $data['bytes']['local_optimized'] = '0';

            $data['bytes'] = (object)$data['bytes'];

            $data['formatted']['leftover'] = '0';
            $data['formatted']['cdn_bandwidth'] = '0';
            $data['formatted']['cdn_requests'] = '0';
            $data['formatted']['bandwidth_savings'] = '0';
            $data['formatted']['bandwidth_savings_bytes'] = '0';
            $data['formatted']['package_without_extra'] = '0';
            $data['formatted']['original_bandwidth'] = '0';
            $data['formatted']['projected'] = '0';

            
            $data['formatted']['local_requests'] = '0';
            $data['formatted']['local_savings'] = '0 MB';
            $data['formatted']['local_original'] = '0 MB';
            $data['formatted']['local_optimized'] = '0 MB';

            $data['formatted'] = (object)$data['formatted'];
            $data = (object)$data;

            $body = ['success' => true, 'data' => $data];
            $body = (object)$body;

            
            set_transient('wps_ic_account_status', $body->data, WPS_IC_ACCOUNT_STATUS_MEMORY);
            self::$accStatusChecked = true;

            update_option('wps_ic_allow_local', false);

            return $body->data;
        }
    }

    public static function createObjectFromJson($json)
    {
        $data = json_decode($json);

        
        $object = new stdClass();

        
        $object->site = new stdClass();
        $object->site->site_url = $data->site_url;

        
        $object->account = new stdClass();
        $object->account->status = "active";
        $object->account->quotaType = $data->quotaType ?? 'bandwidth';
        $object->account->proSite = $data->proSite;
        $object->account->allowLocal = $data->local_enabled;
        $object->account->allowLive = $data->cdn_enabled;
        $object->account->liveShared = $data->live_shared;
        $object->account->quota = $data->credits;
        $object->account->leftover = $data->display->leftover;
        $object->account->displayQuota = $data->display->credits;
        $object->account->suspended = $data->suspended;
        

        
        $object->bytes = new stdClass();
        $object->bytes->cdn_requests = $data->requests;
        $object->bytes->cdn_bandwidth = $data->bytes;
        
        $object->bytes->bandwidth_savings_bytes = $data->savedBytes;
        $object->bytes->bandwidth_savings = $data->savings * 100;
        $object->bytes->original_bandwidth = $data->originalBytes;

        
        $object->formatted = new stdClass();
        $object->formatted->cdn_requests = (string)$data->requests;
        $object->formatted->cdn_bandwidth = $data->display->bytes;
        $object->formatted->bandwidth_savings_bytes = $data->display->savedBytes;
        $object->formatted->bandwidth_savings = $data->savings * 100;
        $object->formatted->original_bandwidth = $data->display->originalBytes;

        
        $object->monthly = new stdClass();
        $object->monthly->requests = $data->requests;
        $object->monthly->bytes = $data->bytes;
        $object->monthly->formatted = new stdClass();
        $object->monthly->formatted->requests = $data->requests;
        $object->monthly->formatted->bytes = $data->display->bytes;

        
        $object->packageConfiguration = new stdClass();
        foreach ($data->configuration as $key => $value) {
            $object->packageConfiguration->$key = $value;
        }

        return $object;
    }

    


    



    public static function getActiveFeatures() {
        $settings = function_exists('wpc_levered_settings') ? wpc_levered_settings(get_option(WPS_IC_SETTINGS)) : get_option(WPS_IC_SETTINGS);
        $options  = get_option(WPS_IC_OPTIONS);
        $cf       = get_option(WPS_IC_CF);

        return [
            'critical_css'    => !empty($settings['critical']) && !empty($settings['critical']['css']),
            'delay_js'        => !empty($settings['delay-js-v2']) || !empty($settings['delay-js']),
            'cdn'             => !empty($settings['live-cdn']) || !empty($settings['cdn']),
            'lazy_load'       => !empty($settings['lazy']),
            'native_lazy'     => !empty($settings['nativeLazy']),
            'webp'            => !empty($settings['generate_webp']) || !empty($settings['picture_webp']),
            'avif'            => !empty($settings['picture_avif']),
            'minify_js'       => !empty($settings['js_minify']),
            'combine_js'      => !empty($settings['js_combine']),
            'defer_js'        => !empty($settings['js_defer']),
            'cloudflare'      => !empty($cf['zone']),
            'cache'           => !empty($settings['cache']) && !empty($settings['cache']['advanced']),
            'local_compress'  => !empty($settings['local']) && !empty($settings['local']['media-library']),
            'plugin_version'  => self::$version,
        ];
    }

    public static function activation()
    {

        $wpc_act_keys = get_option(WPS_IC_OPTIONS);
        if (is_array($wpc_act_keys) && !empty($wpc_act_keys['api_key']) && function_exists('wpc_warm_home_dispatch_queue')
            && function_exists('wpc_warm_home_push_on') && wpc_warm_home_push_on()) {
            wpc_warm_home_dispatch_queue('activation', 60);
        }


        if (get_option('wpc_install_fresh') === false) {
            $wpc_af_settings = get_option(WPS_IC_SETTINGS);
            $wpc_af_fresh = get_option('wpc_settings_initialized') !== '1'
                && (!is_array($wpc_af_settings) || count($wpc_af_settings) <= 3)
                && get_option('wpc_link_preset_applied') === false;
            update_option('wpc_install_fresh', $wpc_af_fresh ? '1' : '0', false);
        }

        
        delete_option('wpc_loopback_status');


        if (function_exists('delete_transient')) {
            delete_transient('wpc_font_rescan_lock');
            delete_option('wpc_font_rescan_fails');
        }
        $fontSettings = get_option(WPS_IC_SETTINGS);
        if (is_array($fontSettings) && (isset($fontSettings['replace-fonts']) ? $fontSettings['replace-fonts'] : '') === 'local'
            && function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
            && !wp_next_scheduled('wpc_font_rescan')) {
            wp_schedule_single_event(time() + 30, 'wpc_font_rescan');
        }

        
        
        if (class_exists('WPC_Modern_Delivery') && method_exists('WPC_Modern_Delivery', 'maybe_create_emissions_table')) {
            WPC_Modern_Delivery::maybe_create_emissions_table();
        }


        update_option('wpc_v2_force_provision', 1, false);
        
        if (function_exists('wpc_belt_receipt')) {
            wpc_belt_receipt('provision-armed', ['why' => 'activation'], false, '');
        }
        if (function_exists('wpc_v2_schedule_config_sync')) {
            wpc_v2_schedule_config_sync();
        } elseif (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
            && !wp_next_scheduled('wpc_v2_deferred_config_sync')) {
            wp_schedule_single_event(time(), 'wpc_v2_deferred_config_sync');
        }

        
        $cache = new wps_ic_cache();
        $cache->purgeObjectCache();

        
        if (class_exists('wps_ic_users')) {
            new wps_ic_users();
        }

        if (!class_exists('wps_ic_htaccess')) {
            include_once WPS_IC_DIR . 'classes/htaccess.class.php';
        }

        
        $htaccess = new wps_ic_htaccess();

        
        $config = new wps_ic_config();
        $config->generateCacheConfig();


        $wpc_cache_settings = get_option(WPS_IC_SETTINGS);
        if (!empty($wpc_cache_settings['cache']['advanced']) && $wpc_cache_settings['cache']['advanced'] == '1') {
            $htaccess->setWPCache(true);
            $htaccess->setAdvancedCache();
        }

        
        $wpc_excludes = get_option('wpc-inline');
        $wpc_excludes['inline_js'] = explode(',', "jquery.min,adaptive,jquery-migrate,wp-includes");
        update_option('wpc-inline', $wpc_excludes);

        
        delete_option('wps_ic_gen_hp_url');
        update_option('wpsShowAdvanced', 'true');

        
        $cache = new wps_ic_cache_integrations();
        $cache::purgeAll();

        if (is_multisite()) {
            
        } else {
            $options = get_option(WPS_IC_OPTIONS);

            if (!$options || empty($options['api_key'])) {
                return;
            } else {

                self::check_account_status(true);

                
                $options = new wps_ic_options();
                $settings = get_option(WPS_IC_SETTINGS);


                $wpc_settings_init = get_option('wpc_settings_initialized') === '1';
                if (!$wpc_settings_init) {
                    if (!$settings || count($settings) <= 3) {
                        $options->set_defaults();
                    }
                    update_option('wpc_settings_initialized', '1', false);
                }

                $purge_rules = get_option('wps_ic_purge_rules');

                if ($purge_rules === false) {
                    $purge_rules = $options->get_preset('purge_rules');
                    update_option('wps_ic_purge_rules', $purge_rules, false);
                }

                $cache_cookies = get_option('wps_ic_cache_cookies');

                if ($cache_cookies === false) {
                    $cache_cookies = $options->get_preset('cache_cookies');
                    update_option('wps_ic_cache_cookies', $cache_cookies);
                }

                if (!file_exists(WPS_IC_DIR . 'cache')) {
                    
                    mkdir(WPS_IC_DIR . 'cache', 0755);
                } else {
                    
                    if (!is_writable(WPS_IC_DIR . 'cache')) {
                        chmod(WPS_IC_DIR . 'cache', 0755);
                    }
                }
            }
        }
    }

    



    public static function deactivateBlogLocal()
    {
        $timestamp = wp_next_scheduled('runCronPreload');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'runCronPreload');
        }

        delete_transient('wps_ic_live_stats');
        delete_transient('wps_ic_local_stats');

        delete_option('wps_ic_gen_hp_url');
        delete_option(WPS_IC_GUI);
        delete_option('wps_log_critCombine');

        $settings = get_option(WPS_IC_MU_SETTINGS);
        $settings['hide_compress'] = 0;
        update_option(WPS_IC_MU_SETTINGS, $settings);

        $options = get_option(WPS_IC_OPTIONS);
        $options['regExUrl'] = '';
        $options['regexpDirectories'] = '';
        update_option(WPS_IC_OPTIONS, $options);
    }

    public static function deactivation($plugin, $network_deactivating = false)
    {
        if (is_bool($plugin)) {
            wpc_clear_recurring_hooks($plugin, true);
            return;
        }
        if ($plugin === 'wp-compress-image-optimizer/wp-compress.php') {
            if (!class_exists('wps_ic_htaccess')) {
                include_once WPS_IC_DIR . 'classes/htaccess.class.php';
            }

            
            $htaccess = new wps_ic_htaccess();
            $htaccess->removeHtaccessRules();
            
            
            
            $htaccess->removeStaticServe();
            $htaccess->removeRewriteBlocks();

            
            
            

            
            $htaccess->setWPCache(false);
            $htaccess->removeAdvancedCache();


            static $wpc_deact_cf_purged = false;
            if (!$wpc_deact_cf_purged && !empty(get_option(WPS_IC_OPTIONS)['api_key']) && !empty(get_option(WPS_IC_CF))) {
                $wpc_deact_cf_purged = true;
                if (!class_exists('WPC_CloudflareAPI') && defined('WPS_IC_DIR') && file_exists(WPS_IC_DIR . 'addons/cf-sdk/cf-sdk.php')) {
                    @(include_once WPS_IC_DIR . 'addons/cf-sdk/cf-sdk.php');
                }
                $wpc_cf = get_option(WPS_IC_CF);
                if (class_exists('WPC_CloudflareAPI') && !empty($wpc_cf['token']) && !empty($wpc_cf['zone'])) {
                    try {
                        $wpc_cfapi = new WPC_CloudflareAPI($wpc_cf['token']);
                        $wpc_cfapi->purgeSiteHosts($wpc_cf['zone'], true);
                    } catch (\Throwable $e) {
                        
                    }
                }
            }

            
            $cacheLogic = new wps_ic_cache();
            if (file_exists(WPS_IC_CACHE)) {
                $cacheLogic::deleteFolder(WPS_IC_CACHE);
            }


            if (file_exists(WPS_IC_COMBINE)) {
                $cacheLogic::deleteFolder(WPS_IC_COMBINE);
            }
            
            
            
            
            
            
            try {
                if (method_exists('wps_ic_cache', 'purgeOtherCache')) {
                    wps_ic_cache::purgeOtherCache(false);
                }
            } catch (\Throwable $e) {
            }

            
            $options = get_option(WPS_IC_OPTIONS);
            $site = site_url();
            $apikey = isset($options['api_key']) ? $options['api_key'] : '';

            self::deactivateBlogLocal();

            
            $uri = WPS_IC_KEYSURL . '?action=disconnect&apikey=' . $apikey . '&site=' . urlencode($site);

            
            $caller = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 0;
            wpc_clear_recurring_hooks($network_deactivating, true, function () use ($caller) {
                if ((int) get_current_blog_id() !== $caller) {
                    wps_ic::deactivateBlogLocal();
                }
            });
            if (!empty($apikey)) {
                $get = wpc_tls_request('wp_remote_get', $uri, ['timeout' => 5, 'sslverify' => wpc_service_sslverify(WPS_IC_KEYSURL), 'user-agent' => WPS_IC_API_USERAGENT]);
            }
        }
    }

    public static function checkQuotaStatus()
    {
        if (get_transient('wps_icQuotaStatus')) {
            return;
        }
        
        if (time() - (int) get_option('wpc_quota_checked_at') < 300) {
            return;
        }
        $settings = get_option(WPS_IC_OPTIONS);
        if (empty($settings['api_key'])) {
            return;
        }
        update_option('wpc_quota_checked_at', time(), false);
        
        
        
        if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
            && !wp_next_scheduled('wpc_quota_status_refresh')
            && apply_filters('wpc_quota_status_async', true)) {
            wp_schedule_single_event(time() + 2, 'wpc_quota_status_refresh');
            if (function_exists('spawn_cron')) {
                wpc_spawn_cron();
            }
        }
    }

    public static function checkQuotaStatusRefresh()
    {
        $settings = get_option(WPS_IC_OPTIONS);
        if (empty($settings['api_key'])) {
            return;
        }
        $verify = (bool) wpc_service_sslverify(WPS_IC_KEYSURL);
        $call = wpc_tls_request('wp_remote_get', WPS_IC_KEYSURL . '?action=get_account_status_v6&apikey=' . $settings['api_key'] . '&range=month&hash=' . md5(mt_rand(999, 9999)), ['timeout' => 10, 'sslverify' => $verify, 'user-agent' => WPS_IC_API_USERAGENT]);
        if (wp_remote_retrieve_response_code($call) == 200) {
            set_transient('wps_icQuotaStatus', 'true', 60 * 30);
            if (class_exists('wps_ic_plan')) {
                wps_ic_plan::note_status(json_decode(wp_remote_retrieve_body($call), true), $verify);
            }
        }
    }

    



    public static function deactivate_script()
    {
        wp_enqueue_style('wp-pointer');
        wp_enqueue_script('wp-pointer');
        wp_enqueue_script('utils');
        $nonceVar = wp_create_nonce('wps_ic_nonce_action');
        ?>
        <script type="text/javascript">
            function deactivateButton() {
                var row = jQuery('tr:has(span.wps-ic-reconnect)');  // Targets rows containing the 'wps-ic-reconnect' span
                var span_deactivate = jQuery('span.deactivate', row);
                var link = jQuery('a', span_deactivate);
                var pointer = '';

                // Get the original deactivate URL
                var deactivateHref = jQuery(link).attr('href');

                var url = new URL(deactivateHref, window.location.origin);
                url.searchParams.set("action", "deactivate_and_disconnect");
                // Remove protocol + domain
                var updatedDeactivateHref = (url.pathname + url.search).replace(/^\//, "");

                jQuery(link).on('click', function (e) {
                    e.preventDefault();
                    jQuery('.wp-pointer').hide();

                    pointer = jQuery(this).pointer({
                        content: '<h3>Are you sure you want to deactivate?</h3>' +
                            '<div class="wpc-boxed-outter">' +
                            '<p>Deactivating may cause the following:</p>' +
                            '<ul style="padding:0px 15px;margin:0px 10px;' +
                            'list-style:disc;">'
                            + '<li>Significantly higher bounce rates</li>'
                            + '<li>Slow loading images for incoming visitors</li>'
                            + '<li>Our team crying that you’ve left... <?php echo '<img src="' . WPS_IC_URI . '/assets/crying.png" style="width:19px;" />';?></li>'
                            + '</ul>'
                            + '<div class="wpc-boxed">If you have any questions or issues, please contact us. We\'ll be happy to make sure everything is running fast and smooth for you!</div>'
                            + '</div>'
                            + '<div class="wpc-boxed-footer">'
                            + '<a id="wps-ic-leave-active" class="button ' + 'button-primary" href="#">Keep Active</a>'
                            + '<div class="tooltip-container">'
                            + '<a id="everything" class="button ' + 'button-secondary" ' + 'href="' + jQuery(link).attr('href') + '">Temporarily Deactivate</a>'
                            + '<span class="tooltip-text">This will turn off the plugin. Your settings are kept for when you reactivate.</span>'
                            + '</div>'
                            + '<div class="tooltip-container align-right">'
                            + '<a id="wps-ic-delete" class="" ' + 'href="' + updatedDeactivateHref + '">Disconnect & Deactivate</a>'
                            + '<span class="tooltip-text">This will turn off the plugin and disconnect this site from the optimization service.</span>'
                            + '</div>'
                            + '</div>',
                        position: {
                            my: 'left top',
                            at: 'left top',
                            offset: '0 0',
                        },
                        close: function () {
                            //
                        }
                    }).pointer('open');

                    var $p = jQuery(pointer).pointer('widget');
                    $p.addClass('wps-ic-pointer');

                    $p[0].style.setProperty('display', 'block', 'important');
                    $p[0].style.setProperty('visibility', 'visible', 'important');
                    $p[0].style.setProperty('opacity', '1', 'important');
                    $p[0].style.setProperty('z-index', '999999', 'important');


                    // Apply width after opening
                    jQuery('.wp-pointer').css({
                        width: '540px',
                        maxWidth: 'calc(100vw - 40px)'
                    });

                    jQuery('.wp-pointer').addClass('wpc-custom-pointer');

                    jQuery('#wps-ic-leave-active', '.wp-pointer-content').on('click', function (e) {
                        e.preventDefault();
                        jQuery(pointer).pointer('close');
                        return false;
                    });

                    jQuery('#wps-ic-leave-active', '.wp-pointer-content').on('click', function (e) {
                        e.preventDefault();
                        jQuery(pointer).pointer('close');
                        return false;
                    });

                    jQuery('.wp-pointer-buttons').hide();

                    return false;
                });
            }

            function reconnectButton() {
                var row = jQuery('tr:has(span.wps-ic-reconnect)');  // Targets rows containing the 'wps-ic-reconnect' span
                var span_reconnect = jQuery('span.wps-ic-reconnect', row);
                var link = jQuery('a', span_reconnect);
                var pointer = '';

                jQuery(link).on('click', function (e) {
                    e.preventDefault();
                    jQuery('.wp-pointer').hide();

                    pointer = jQuery(this).pointer({
                        content: '<h3>Are You Sure...</h3>' +
                            '<div class="wpc-boxed-outter">' +
                            '<p>If you continue, you will need your API Key in order to Reconnect the plugin.</p>' +
                            '<p class="wps-ic-helpdesk-link">If you have any questions or issues, please visit our <a href="https://help.wpcompress.com/en-us/" target="_blank">helpdesk</a>.</p>' +
                            '</div>' +
                            '<div class="wpc-boxed-footer">' +
                            '<a id="wps-ic-leave-active" class="button button-primary" href="#">Leave Connected</a>' +
                            '<a id="wps-ic-reconnect-confirm" class="button button-secondary wps-ic-reconnect-confirm" href="' + jQuery(link).attr('href') + '">Reconnect Anyway</a>' +
                            '</div>',
                        position: {
                            my: 'left top',
                            at: 'left top',
                            offset: '0 0'
                        },
                        close: function () {
                            //
                        }
                    }).pointer('open');

                    var $p = jQuery(pointer).pointer('widget');
                    $p.addClass('wps-ic-pointer');

                    $p[0].style.setProperty('display', 'block', 'important');
                    $p[0].style.setProperty('visibility', 'visible', 'important');
                    $p[0].style.setProperty('opacity', '1', 'important');
                    $p[0].style.setProperty('z-index', '999999', 'important');

                    // Apply width + custom styling after opening (match deactivate pointer)
                    jQuery('.wp-pointer').css({
                        width: '440px',
                        maxWidth: '440px'
                    });
                    jQuery('.wp-pointer').addClass('wpc-custom-pointer');

                    jQuery('#wps-ic-reconnect-confirm', '.wp-pointer-content').on('click', function (e) {
                        e.preventDefault();
                        jQuery.post(ajaxurl, {action: 'wps_ic_remove_key', wps_ic_nonce: '<?php echo $nonceVar; ?>'}, function (response) {
                            if (response.success) {
                                window.location.reload();
                            }
                        });
                        return false;
                    });

                    jQuery('#wps-ic-leave-active', '.wp-pointer-content').on('click', function (e) {
                        e.preventDefault();
                        jQuery(pointer).pointer('close');
                        return false;
                    });

                    jQuery('.wp-pointer-buttons').hide();

                    return false;
                });
            }

            jQuery(document).ready(function ($) {
                deactivateButton();
                reconnectButton();
            });
        </script><?php
    }

    public function offloaderHooks()
    {
        $offloader = new wps_ic_offloading();
    }

    


    public function init()
    {
        if (function_exists('wpc_raise_memory_limit') && function_exists('wp_doing_cron')
            && wp_doing_cron() && empty($_GET['runPurge'])) {
            wpc_raise_memory_limit('1024M');
        }

        add_action('admin_init', 'wpc_url_changed_state_notice', 30);
        if (class_exists('wps_ic_users')) {
            add_action('admin_init', ['wps_ic_users', 'syncDroppedGrantsNotice'], 30);
        }
        add_action('admin_init', 'wpc_exclude_meaning_notice_sync', 30);
        add_action('admin_init', 'wpc_exclusion_broad_sync', 30);
        add_action('admin_init', 'wpc_embed_facade_notice_sync', 30);

        
        $this->fetchCritical();
        $this->fetchPageSpeed();

        


        if (wpc_admin_flag('show_optimizer')) {
            if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && wpc_admin_nonce_ok($_POST)) {
                $settings = get_option(WPS_IC_SETTINGS);
                $settings['hide_compress'] = '0';
                update_option(WPS_IC_SETTINGS, $settings);
            } elseif (is_admin()) {
                add_action('all_admin_notices', static function () {
                    echo '<div class="notice"><form method="post">';
                    wp_nonce_field('wps_ic_nonce_action', 'wps_ic_nonce');
                    submit_button(__('Show WP Compress', WPS_IC_TEXTDOMAIN));
                    echo '</form></div>';
                });
            }
        }

        if (!empty($_GET['getPagesJSON'])) {
            $preload = new wps_ic_preload_warmup(false);
            $preload->getPagesJSON();
            die();
        }

        if (!empty($_GET['updateStatus'])) {
            $preload = new wps_ic_preload_warmup(false);
            $preload->updateStatus();
            die();
        }


        if (!empty($_GET['deliverError'])) {
            $preload = new wps_ic_preload_warmup(false);
            $preload->deliverError();
            die();
        }

        if (!empty($_GET['desktopCritUrl'])) {
            $preload = new wps_ic_preload_warmup(false);
            $preload->downloadDesktopCrit();
            die();
        }

        if (!empty($_GET['mobileCritUrl'])) {
            $preload = new wps_ic_preload_warmup(false);
            $preload->downloadMobileCrit();
            die();
        }

        if (!empty($_GET['getWarmupLog'])) {
            $preload = new wps_ic_preload_warmup(false);
            $preload->getWarmupLog();
            die();
        }

        if (!empty($_GET['override_version'])) {
            self::$version = mt_rand(100, 999);
        }

        if (is_admin() || !empty($_GET['_locale'])) {

            self::$local = new wps_local_compress();
            wps_local_compress::register_hooks();
        }

        
        $this::$js_debug = get_option('wps_ic_js_debug');
        $this::$settings = get_option(WPS_IC_SETTINGS);
        $this::$options = get_option(WPS_IC_OPTIONS);

        
        if (class_exists('wps_ic_users')) {
            new wps_ic_users();
        }

        if (empty($this::$settings)) {
            $this::$settings = [];
        }


        if (empty($this::$options)) {
            $this::$options = [];
        }


        

        if (!empty($_GET['ignore_ic'])) {
            return;
        }


        $requestKey = sanitize_text_field(wpc_front_key());

        if (!empty($_GET['wpc_optimization_done']) && wpc_front_key_matches($requestKey)) {

            delete_transient('wpc-page-optimizations-status');
            die('Ended');
        }

        if (!empty($_GET['wpc_start_test']) && wpc_front_key_matches($requestKey)) {
            $id = sanitize_text_field(wpc_get_string('id'));
            if (get_transient('wpc-page-optimizations-status') !== false) {
                set_transient('wpc-page-optimizations-status', ['id' => $id, 'status' => 'test'], 60 * 2);
            }
            $warmup = new wps_ic_preload_warmup();
            $warmup->doTest($id, true);
            die('Test done?');
        }

        if (!empty($_GET['fetchTest']) && is_string($_GET['fetchTest']) && preg_match('/^[A-Za-z0-9_-]{1,64}\z/', $_GET['fetchTest']) === 1
            && wpc_front_key_matches($requestKey)) {
            $warmup = new wps_ic_preload_warmup();
            $testUrl = $warmup::$apiUrl . 'tests/' . $_GET['fetchTest'];
            $download = wpc_tls_request('wp_remote_get', $testUrl, ['timeout' => 10, 'user-agent' => WPS_IC_API_USERAGENT]);

            if (!is_wp_error($download)) {
                $body = wp_remote_retrieve_body($download);
                $body = json_decode($body, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $tests = get_option(WPS_IC_TESTS);
                    $tests['home'] = $body;

                    delete_transient('wpc_initial_test');

                    update_option(WPS_IC_TESTS, $tests);
                    update_option(WPS_IC_LITE_GPS, ['result' => $body, 'failed' => false, 'lastRun' => time()]);


                    if (!empty($body['insights'])
                        && (int) ($body['insights']['schema_version'] ?? 0) === 1
                        && empty($body['insights']['error'])) {
                        update_option('wpc_psi_insights', [
                            'data'           => $body['insights'],
                            'schema_version' => 1,
                            'lastRun'        => time(),
                        ], false);
                    }

                    if (!empty($body['testID'])) {
                        $warmupLog = get_option(WPC_WARMUP_LOG_SETTING, []);
                        $warmupLog[$body['testID']] = ['ended' => date('Y-m-d H:i:s')];
                        update_option(WPC_WARMUP_LOG_SETTING, $warmupLog);
                    }
                    wp_send_json_success($tests);
                } else {
                    wp_send_json_error('json-error');
                }
            }
            wp_send_json_error('download-error');
        }


        if (wpc_admin_flag('show_wpcompress_plugin')) {
            delete_option('hide_wpcompress_plugin');
            delete_option('pause_wpcompress_plugin');
        }


        
        
        
        
        
        if (get_option('hide_wpcompress_plugin')
            && !class_exists('whtlbl_whitelabel_plugin') && !defined('WHITE_LABEL_DIR')) {
            
            
            
            
            
            
            $whitelabelWrappers = defined('WP_PLUGIN_DIR') && function_exists('glob') ? glob(WP_PLUGIN_DIR . '/*/whitelabel.php') : false;
            if (is_array($whitelabelWrappers) && count($whitelabelWrappers) === 0) {
                delete_option('hide_wpcompress_plugin');
                delete_option('pause_wpcompress_plugin');
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('wl-hide-orphan-healed', '', '', []);
                }
            }
        }

        if (get_option('hide_wpcompress_plugin')) {
            function whitelabel_hide_specific_plugin($plugins)
            {
                
                if (isset($plugins['wp-compress-image-optimizer/wp-compress.php'])) {
                    
                    unset($plugins['wp-compress-image-optimizer/wp-compress.php']);
                }

                return $plugins;
            }

            add_filter('all_plugins', 'whitelabel_hide_specific_plugin');
        }


        if (self::dontRunif()) {
            return;
        }

        if ((!empty($_GET['wps_ic_action']) || !empty($_GET['run_restore']) || !empty($_GET['run_compress'])) && (!empty($_GET['apikey']) || wpc_front_key() !== '')) {
            if (!wpc_front_key_matches(wpc_front_key(), true)) {
                die('Hack' . 'ing?');
            }
        }

        $this::$settings = $this->fillMissingSettings($this::$settings);


        if (empty($this::$settings['live-cdn']) || $this::$settings['live-cdn'] != '1') {
            $cfSettings = get_option(WPS_IC_CF);
            if (!empty($cfSettings['settings']['cdn']) && $cfSettings['settings']['cdn'] == '1') {
                $this::$settings['live-cdn'] = '1';
            } else {
                $cdnOn = WPC_Negotiated_Delivery::serve_lane_on($this::$settings);
                if (!$cdnOn && !empty($this::$settings['css']) && $this::$settings['css'] == '1') $cdnOn = true;
                if (!$cdnOn && !empty($this::$settings['js']) && $this::$settings['js'] == '1') $cdnOn = true;
                if (!$cdnOn && !empty($this::$settings['fonts']) && $this::$settings['fonts'] == '1') $cdnOn = true;
                if ($cdnOn) $this::$settings['live-cdn'] = '1';
            }
        }

        


        if (empty($this::$settings['cname']) || !$this::$settings['cname']) {
            $this::$zone_name = get_option('ic_cdn_zone_name');
        } else {
            $custom_cname = get_option('ic_custom_cname');
            $this::$zone_name = $custom_cname;
        }

        


        if (empty($this::$settings['optimization']) || $this::$settings['optimization'] == '' || $this::$settings['optimization'] == '0') {
            $this::$quality = 'intelligent';
        } else {
            $this::$quality = $this::$settings['optimization'];
        }

        if (empty($this::$options['css_hash'])) {
            $this::$options['css_hash'] = 5021;
        }

        if (!empty($_GET['random_css_hash'])) {
            define('WPS_IC_HASH', substr(md5(microtime(true)), 0, 6));
        } elseif (!defined('WPS_IC_HASH')) {
            define('WPS_IC_HASH', $this::$options['css_hash']);
        }

        if (empty($this::$options['js_hash'])) {
            $this::$options['js_hash'] = 5021;
        }

        if (!empty($_GET['random_js_hash'])) {
            define('WPS_IC_JS_HASH', substr(md5(microtime(true)), 0, 6));
        } elseif (!defined('WPS_IC_JS_HASH')) {
            define('WPS_IC_JS_HASH', $this::$options['js_hash']);
        }

        
        if (empty($this::$options['api_key'])) {
            self::$api_key = '';
        } else {
            self::$api_key = $this::$options['api_key'];
        }

        
        $this->isAgencyPortal();

        if (empty($this::$options['response_key'])) {
            self::$response_key = '';
        } else {
            self::$response_key = $this::$options['response_key'];
        }

        
        $this->upgrader = new wps_ic_upgrader();
        $this->mainwp = new wps_ic_mainwp();

        if ($this->isAgencyPortal()) {

            
            $this->enqueues = new wps_ic_enqueues();
            $this->ajax = new wps_ic_ajax();

            
            $modes = new wps_ic_modes();
            add_action('wp_footer', [$modes, 'showPopup']);

        } else {

            if (is_admin()) {
                $this->inAdmin();
            } elseif (wpc_request_excluded_from_plugin() === false) {
                
                $bgLazy = new wps_ic_bgLazy();
                $this->inFrontEnd();
            }

        }

        if (defined('WPS_IC_AGENCY') && WPS_IC_AGENCY) {
            return;
        }

        
        $wps_ic = $this;
        do_action('wps_ic_init');
    }


    public function inAgency() {
        $this->enqueues = new wps_ic_enqueues();
    }


    const CRIT_CALLBACK_BODY_MAX = 1310720;

    public function fetchCritical()
    {
        if (!empty($_GET['criticalDone'])) {
            $jobStatus = [];


            $wpc_cb_raw = (string) @file_get_contents('php://input', false, null, 0, self::CRIT_CALLBACK_BODY_MAX + 1);
            if (strlen($wpc_cb_raw) > self::CRIT_CALLBACK_BODY_MAX) {
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('crit-callback-body-over', '', '', ['cap' => self::CRIT_CALLBACK_BODY_MAX, 'len' => isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : null]);
                }
                wp_send_json_error('body-too-large', 413);
            }
            $wpc_cb_body = json_decode($wpc_cb_raw, true);
            unset($wpc_cb_raw);
            if (!is_array($wpc_cb_body)) { $wpc_cb_body = []; }
            foreach (['event', 'manifest_url', 'gen_id', 'url_key', 'ts', 'sig'] as $wpc_bk) {
                if (isset($wpc_cb_body[$wpc_bk]) && !is_scalar($wpc_cb_body[$wpc_bk])) {
                    unset($wpc_cb_body[$wpc_bk]);
                }
            }
            
            
            
            foreach (['uuid', 'apikey', 'pageUrl', 'lcp_url', 'delay_url', 'used_css_url', 'tpl_key', 'ready', 'epoch', 'fonts', 'wire_url', 'wire_rev', 'corpus_id'] as $wpc_ck) {
                if (isset($_GET[$wpc_ck]) && !is_string($_GET[$wpc_ck])) {
                    unset($_GET[$wpc_ck]);
                }
            }
            foreach (['uuid', 'pageUrl', 'lcp_url', 'delay_url', 'used_css_url', 'tpl_key', 'ready', 'epoch', 'corpus_id'] as $wpc_ck) {
                if ((!isset($_GET[$wpc_ck]) || $_GET[$wpc_ck] === '') && isset($wpc_cb_body[$wpc_ck])
                    && is_scalar($wpc_cb_body[$wpc_ck]) && $wpc_cb_body[$wpc_ck] !== '') {
                    $_GET[$wpc_ck] = (string) $wpc_cb_body[$wpc_ck];
                }
            }

            $apikey = sanitize_text_field(wpc_front_key('apikey', $wpc_cb_body));

            
            
            
            
            if ((string) ($wpc_cb_body['event'] ?? '') === 'generation_complete'
                && !empty($wpc_cb_body['manifest_url']) && !empty($wpc_cb_body['gen_id'])
                && apply_filters('wpc_manifest_webhook', true)) {
                $wpc_manifest_options = get_option(WPS_IC_OPTIONS);
                $wpc_manifest_api_key = is_array($wpc_manifest_options) && !empty($wpc_manifest_options['api_key']) ? (string) $wpc_manifest_options['api_key'] : '';
                
                
                $wpc_manifest_sig = (string) ($_SERVER['HTTP_X_WPC_SIG'] ?? ($wpc_cb_body['sig'] ?? ''));
                $wpc_manifest_expected_sig = $wpc_manifest_api_key === '' ? '' : hash_hmac('sha256',
                    (string) $wpc_cb_body['gen_id'] . '|' . (string) ($wpc_cb_body['url_key'] ?? '') . '|' . (string) ($wpc_cb_body['ts'] ?? ''),
                    $wpc_manifest_api_key);
                $wpc_manifest_signed = $wpc_manifest_expected_sig !== '' && $wpc_manifest_sig !== '' && hash_equals($wpc_manifest_expected_sig, $wpc_manifest_sig);
                $wpc_manifest_authorized = $wpc_manifest_signed
                    || ($wpc_manifest_api_key !== '' && wpc_front_key_matches($apikey));
                if ($wpc_manifest_signed) {
                    if (function_exists('wpc_cmd_census')) {
                        wpc_cmd_census('get:criticalDone', 'key-hmac');
                    }
                    $wpc_manifest_ts = (string) ($wpc_cb_body['ts'] ?? '');
                    $wpc_manifest_ts_s = ctype_digit($wpc_manifest_ts) ? (float) $wpc_manifest_ts : 0;
                    if ($wpc_manifest_ts_s > 20000000000) {
                        $wpc_manifest_ts_s = $wpc_manifest_ts_s / 1000;
                    }
                    if (($wpc_manifest_ts_s <= 0 || abs(time() - $wpc_manifest_ts_s) > 600) && function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('crit-manifest-ts-stale', (string) ($wpc_cb_body['url_key'] ?? ''), '', ['ts' => substr($wpc_manifest_ts, 0, 16), 'age' => $wpc_manifest_ts_s > 0 ? (int) (time() - $wpc_manifest_ts_s) : null]);
                    }
                }
                if (!$wpc_manifest_authorized) {
                    
                    
                    
                    wp_send_json_error('sig-failure', wpc_comms_client_banned(wpc_comms_client()) ? 429 : 403);
                }
                wpc_raise_memory_limit('1024M');
                $wpc_manifest_sent_key = (string) ($wpc_cb_body['url_key'] ?? '');
                if ($wpc_manifest_sent_key !== '') {
                    $wpc_manifest_key_canon = wpc_crit_canonical_key($wpc_manifest_sent_key);
                    $wpc_manifest_home_canon = wpc_crit_canonical_key(home_url('/'));
                    if ($wpc_manifest_key_canon === null || $wpc_manifest_home_canon === null
                        || explode('/', $wpc_manifest_key_canon, 2)[0] !== explode('/', $wpc_manifest_home_canon, 2)[0]) {
                        $wpc_manifest_enforced = function_exists('wpc_policy_cohort') && wpc_policy_cohort('sig_enforce') === 1 && wpc_policy_cohort('off_sig_403') !== 1;
                        if (function_exists('wpc_cache_first_log')) {
                            wpc_cache_first_log('callback-key-mismatch', '', '', ['signed_key' => (string) $wpc_manifest_key_canon, 'page_key' => (string) $wpc_manifest_home_canon, 'via' => 'generation_complete', 'enforced' => (int) $wpc_manifest_enforced]);
                        }
                        if ($wpc_manifest_enforced) {
                            wp_send_json_error('key-mismatch', 403);
                        }
                    }
                }
                @wpc_host_call('ignore_user_abort', true);
                if (function_exists('set_time_limit')) { @wpc_host_call('set_time_limit', 180); }
                if (!headers_sent()) { http_response_code(200); }
                if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) { wpc_finish_request(); }
                if (!class_exists('wps_ic_url_key')) {
                    include_once WPS_IC_DIR . 'traits/url_key.php';
                }
                
                
                $wpc_manifest_page_url = (string) strtok((string) ($wpc_cb_body['url_key'] ?? ''), '?');
                if ($wpc_manifest_page_url === '' && !empty($_SERVER['HTTP_HOST'])) {
                    $wpc_manifest_page_url = (string) $_SERVER['HTTP_HOST'] . (string) strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?');
                }
                $wpc_manifest_url_key = (new wps_ic_url_key())->setup($wpc_manifest_page_url);
                $wpc_manifest_result = 0;
                $GLOBALS['wpc_manifest_fail_why'] = '';
                if (!empty($wpc_manifest_url_key) && function_exists('wpc_manifest_consume')) {
                    $wpc_manifest_result = (int) wpc_manifest_consume((string) $wpc_manifest_url_key, (string) $wpc_cb_body['manifest_url'], (string) $wpc_cb_body['gen_id'], $wpc_manifest_page_url, $wpc_cb_body['epoch'] ?? null);
                    if ($wpc_manifest_result === 1 && !empty($wpc_cb_body['url_key']) && is_string($wpc_cb_body['url_key']) && function_exists('wpc_land_url_key_note')) {
                        wpc_land_url_key_note((string) $wpc_manifest_url_key, $wpc_cb_body['url_key'], (string) $wpc_cb_body['gen_id']);
                    }
                }
                if (!empty($wpc_manifest_url_key) && function_exists('wpc_crit_leg_on_announce')) {
                    wpc_crit_leg_on_announce((string) $wpc_manifest_url_key, 'manifest', $wpc_manifest_result === 1, (string) $GLOBALS['wpc_manifest_fail_why']);
                }
                wp_send_json_success(['manifest' => $wpc_manifest_result]);
            }

            $uuid = sanitize_text_field($_GET['uuid'] ?? '');

            if (!empty($uuid) && $apikey !== '') {
                $callbackSigRefusals = !(function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_sig_403') === 1);
                $dbApiKey = wpc_site_key_stored();

                
                
                
                
                
                
                
                
                
                
                
                $callbackSigHeader = $_SERVER['HTTP_X_WPC_SIG'] ?? '';
                $callbackSig = is_scalar($callbackSigHeader) ? strtolower((string) $callbackSigHeader) : '';
                $callbackSigSent = $callbackSig !== '' || !is_scalar($callbackSigHeader);
                $callbackTs = $_SERVER['HTTP_X_WPC_TS'] ?? '';
                $callbackTs = is_scalar($callbackTs) ? (string) $callbackTs : '';
                $callbackSigned = false;
                $callbackSignedKey = '';
                $callbackSigTried = [];
                $callbackSigWhy = 'shape';
                if ((string) $dbApiKey !== '' && preg_match('/^[a-f0-9]{64}$/', $callbackSig) && ctype_digit($callbackTs)) {
                    $callbackWhen = (float) $callbackTs;
                    if ($callbackWhen > 20000000000) { $callbackWhen = $callbackWhen / 1000; }
                    $callbackSigWhy = abs(time() - $callbackWhen) <= 600 ? 'hmac' : 'stale';
                    if ($callbackSigWhy === 'hmac') {
                        $callbackQueryKey = isset($_GET['url_key']) && is_string($_GET['url_key']) ? (string) (function_exists('wp_unslash') ? wp_unslash($_GET['url_key']) : $_GET['url_key']) : '';
                        $callbackBodyKey = (string) ($wpc_cb_body['url_key'] ?? '');
                        $callbackVariants = [];
                        if ($callbackBodyKey !== '') { $callbackVariants['body'] = $callbackBodyKey; }
                        if ($callbackQueryKey !== '' && $callbackQueryKey !== $callbackBodyKey) { $callbackVariants['query'] = $callbackQueryKey; }
                        $callbackVariants['empty'] = '';
                        foreach ($callbackVariants as $callbackVariantName => $callbackVariantKey) {
                            $callbackSigTried[] = $callbackVariantName;
                            if (hash_equals(hash_hmac('sha256', $uuid . '|' . $callbackVariantKey . '|' . $callbackTs, (string) $dbApiKey), $callbackSig)) {
                                $callbackSigned = true;
                                $callbackSignedKey = $callbackVariantKey;
                                break;
                            }
                        }
                    }
                }

                if (!($callbackSigned ? wpc_site_key_matches($apikey) : wpc_front_key_matches($apikey))) {
                    $status = wpc_comms_client_banned(wpc_comms_client()) ? 429 : ($callbackSigRefusals ? 403 : null);
                    wp_send_json_error('uuid-apikey-failure', $status);
                }

                if ($dbApiKey !== '') {
                    $callbackSigMismatch = $callbackSigSent && !$callbackSigned;
                    if ($callbackSigMismatch) {
                        $callbackSigEnforced = $callbackSigRefusals && function_exists('wpc_policy_cohort') && wpc_policy_cohort('sig_enforce') === 1;
                        if (function_exists('wpc_callback_sig_mismatch_note')) { wpc_callback_sig_mismatch_note($uuid, $callbackSigTried, $callbackSigWhy, $callbackSigEnforced); }
                        if ($callbackSigEnforced) {
                            wp_send_json_error('sig-failure', 403);
                        }
                    }
                    if (!$callbackSigned) {
                        $callbackUnsignedRefused = $callbackSigRefusals && $wpc_cb_body !== [] && function_exists('wpc_policy_cohort') && wpc_policy_cohort('land_sig_required') === 1;
                        if (function_exists('wpc_cache_first_log') && ($callbackUnsignedRefused || !$callbackSigMismatch)) {
                            wpc_cache_first_log($callbackUnsignedRefused ? 'callback-unsigned-refused' : 'callback-unsigned', '', '',
                                ['have_sig' => (int) $callbackSigSent, 'uuid' => substr($uuid, 0, 8), 'inline' => (!empty($wpc_cb_body['delay_inline']) || !empty($wpc_cb_body['lcp_inline'])) ? 1 : 0]);
                        }
                        if ($callbackUnsignedRefused) {
                            wp_send_json_error('sig-required', 403);
                        }
                    }

                    wpc_raise_memory_limit('1024M');

                    
                    
                    @wpc_host_call('ignore_user_abort', true);
                    if (function_exists('set_time_limit')) { @wpc_host_call('set_time_limit', 180); }
                    if (!headers_sent()) { http_response_code(200); }
                    if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) { wpc_finish_request(); }
                    $GLOBALS['wpc_land_callback_running'] = true;

                    if (!empty($_GET['debug']) && function_exists('current_user_can') && current_user_can('manage_options')) {
                        ini_set('display_errors', 1);
                        error_reporting(E_ALL);
                    }

                    if (!class_exists('wps_ic_url_key')) {
                        include_once WPS_IC_DIR . 'traits/url_key.php';
                    }

                    $urlKey = new wps_ic_url_key();
                    $pageUrl = sanitize_url(urldecode($_GET['pageUrl'] ?? ''));
                    
                    
                    
                    
                    
                    if ($pageUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
                        $pageUrl = (string) $_SERVER['HTTP_HOST'] . (string) strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?');
                    }
                    $urlKey = $urlKey->setup((string) strtok($pageUrl, '?'));

                    if (function_exists('wpc_crit_purge_stale_home') && wpc_crit_purge_stale_home((string) $urlKey)) {
                        unset($GLOBALS['wpc_land_callback_running']);
                        $wpc_held_ack = ['stored' => false, 'purged' => false, 'cache' => 'unchanged'];
                        if (function_exists('wpc_land_report')) {
                            wpc_land_report((string) $urlKey, ['ack' => $wpc_held_ack, 'ready' => !empty($_GET['ready']) ? sanitize_text_field(urldecode($_GET['ready'])) : '',
                                'uuid' => (string) $uuid, 'url_key' => '', 'page_url' => (string) $pageUrl]);
                        }
                        wp_send_json_success($wpc_held_ack + ['jobs' => [['critical-css' => 'purge-stale-kept', 'purged' => 0]]]);
                    }

                    
                    
                    
                    
                    
                    
                    
                    
                    
                    
                    
                    
                    
                    $callbackSignedPageKey = $callbackSigned
                        ? ltrim((string) (new wps_ic_url_key())->setup((string) strtok($callbackSignedKey, '?')), '/')
                        : '';
                    $callbackPageAddresses = [defined('WPS_IC_CRITICAL') ? trim((string) @file_get_contents(rtrim(WPS_IC_CRITICAL, '/') . '/' . ltrim((string) $urlKey, '/') . '/url.txt')) : '',
                              isset($_GET['pageUrl']) && is_string($_GET['pageUrl']) ? (function_exists('wp_unslash') ? wp_unslash($_GET['pageUrl']) : $_GET['pageUrl']) : '',
                              $pageUrl];
                    $callbackBoundToPage = $callbackSigned && wpc_crit_key_binds($callbackSignedKey, $callbackPageAddresses, (string) $urlKey);
                    if ($callbackSigned && !$callbackBoundToPage && function_exists('wpc_cache_first_log')) {
                        $callbackPageCanons = [];
                        foreach ($callbackPageAddresses as $callbackPageAddress) {
                            $callbackPageCanon = wpc_crit_canonical_key((string) $callbackPageAddress);
                            if ($callbackPageCanon !== null) { $callbackPageCanons[$callbackPageCanon] = true; }
                        }
                        wpc_cache_first_log('callback-key-mismatch', (string) $urlKey, '',
                            ['signed_key' => $callbackSignedPageKey, 'page_key' => ltrim((string) $urlKey, '/'), 'signed_canon' => (string) wpc_crit_canonical_key($callbackSignedKey), 'page_canon' => implode('|', array_map('strval', array_keys($callbackPageCanons)))]);
                    }
                    if (defined('WPS_IC_CRITICAL') && function_exists('wpc_crit_meta_write')) {
                        $wpc_cbdir = rtrim(WPS_IC_CRITICAL, '/') . '/' . ltrim((string) $urlKey, '/') . '/';
                        if (!is_dir($wpc_cbdir) && function_exists('wp_mkdir_p')) { @wp_mkdir_p($wpc_cbdir); }
                        if (!apply_filters('wpc_callback_require_sig', true) || $callbackBoundToPage) {
                            if (!empty($wpc_cb_body['delay_inline']) && !empty($wpc_cb_body['delay']) && is_array($wpc_cb_body['delay'])
                                && function_exists('wpc_delay_inline_fresher') && wpc_delay_inline_fresher($wpc_cbdir . 'delay.json', $wpc_cb_body['delay'])
                                && class_exists('wps_ic_js_delay_v3') && wps_ic_js_delay_v3::wpc_delay_measured_shape($wpc_cb_body['delay'])
                                && apply_filters('wpc_delay_inline_consume', true)) {
                                $wpc_delay_inline_json = wp_json_encode($wpc_cb_body['delay']);
                                if (is_string($wpc_delay_inline_json) && $wpc_delay_inline_json !== '' && strlen($wpc_delay_inline_json) <= 524288) {
                                    wpc_crit_meta_write($wpc_cbdir . 'delay.json', $wpc_delay_inline_json);
                                    wpc_delay_manifest_off_clear();
                                    delete_option('wpc_delay_v3_promoted');
                                    if (function_exists('wpc_delay_aggr_rearm')) { wpc_delay_aggr_rearm(); }
                                    if (function_exists('wpc_cache_first_log')) { wpc_cache_first_log('delay-inline-landed', (string) $urlKey, '', ['via' => 'criticalDone', 'bytes' => strlen($wpc_delay_inline_json)]); }
                                }
                            }
                            $wpc_callback_lcp = (isset($wpc_cb_body['lcp_json']) && is_array($wpc_cb_body['lcp_json'])) ? $wpc_cb_body['lcp_json']
                                : ((isset($wpc_cb_body['lcp']) && is_array($wpc_cb_body['lcp'])) ? $wpc_cb_body['lcp'] : null);
                            if (!empty($wpc_cb_body['lcp_inline']) && is_array($wpc_callback_lcp)
                                && (isset($wpc_callback_lcp['lcp_element']) || isset($wpc_callback_lcp['hints']))
                                && apply_filters('wpc_lcp_inline_consume', true)) {
                                $wpc_lcp_inline_json = wp_json_encode($wpc_callback_lcp);
                                if (is_string($wpc_lcp_inline_json) && $wpc_lcp_inline_json !== '' && strlen($wpc_lcp_inline_json) <= 524288) {
                                    $wpc_previous_lcp_auth = function_exists('wpc_lcp_first_auth')
                                        ? wpc_lcp_first_auth(json_decode((string) @file_get_contents($wpc_cbdir . 'lcp.json'), true)) : null;
                                    if (function_exists('wpc_write_lcp_preserving_facts')) {
                                        wpc_write_lcp_preserving_facts($wpc_cbdir, $wpc_lcp_inline_json, class_exists('wps_ic_atf_observation') && wps_ic_atf_observation::heroFold());
                                    } else {
                                        wpc_crit_meta_write($wpc_cbdir . 'lcp.json', $wpc_lcp_inline_json);
                                    }
                                    @unlink($wpc_cbdir . 'lcp_none.txt');
                                    
                                    if ($wpc_previous_lcp_auth !== false && function_exists('wpc_lcp_first_auth') && wpc_lcp_first_auth($wpc_callback_lcp) === false
                                        && function_exists('wpc_lcp_edge_flip_purge')) {
                                        wpc_lcp_edge_flip_purge((string) strtok((string) $pageUrl, '?'));
                                    }
                                    if (class_exists('wps_ic_cache_integrations') && method_exists('wps_ic_cache_integrations', 'purgeUrlHtml')) {
                                        function_exists('wpc_land_purge_coalesced') ? wpc_land_purge_coalesced((string) $urlKey, '', 'lcp-inline-criticalDone') : wps_ic_cache_integrations::purgeUrlHtml((string) $urlKey, '', ['context' => 'lcp-inline-criticalDone']);
                                    }
                                    if (function_exists('wpc_cache_first_log')) { wpc_cache_first_log('lcp-inline-landed', (string) $urlKey, '', ['via' => 'criticalDone', 'bytes' => strlen($wpc_lcp_inline_json)]); }
                                }
                            }
                        }
                    }

                    
                    $uuidPart = substr($uuid, 0, 4);

                    
                    $mobileCriticalCSS = function_exists('wpc_crit_artifact_href') ? wpc_crit_artifact_href($uuid, '-mobile.css') : 'https://critical-css-mc.b-cdn.net/' . $uuidPart . '/' . $uuid . '-mobile.css';

                    
                    $desktopCriticalCSS = function_exists('wpc_crit_artifact_href') ? wpc_crit_artifact_href($uuid, '-desktop.css') : 'https://critical-css-mc.b-cdn.net/' . $uuidPart . '/' . $uuid . '-desktop.css';

                    if (!class_exists('wps_criticalCss')) {
                        include_once WPS_IC_DIR . 'addons/criticalCss/criticalCss-v2.php';
                    }

                    $criticalCSS = new wps_criticalCss();

                    
                    

                    $wpc_cb_lcp_url = !empty($_GET['lcp_url']) ? sanitize_url(urldecode($_GET['lcp_url'])) : '';

                    $wpc_cb_delay_url = !empty($_GET['delay_url']) ? sanitize_url(urldecode($_GET['delay_url'])) : '';


                    $wpc_cb_used_css = !empty($_GET['used_css_url']) ? sanitize_url(urldecode($_GET['used_css_url'])) : '';
                    
                    if (function_exists('wpc_used_css_echo_note')) {
                        wpc_used_css_echo_note('legacy-get', $_GET);
                    }
                    $wpc_cb_tpl_key  = !empty($_GET['tpl_key']) ? sanitize_text_field(urldecode($_GET['tpl_key'])) : '';
                    $wpc_cb_corpus_id = !empty($_GET['corpus_id']) ? sanitize_text_field(urldecode($_GET['corpus_id'])) : '';


                    $wpc_cb_sheet_tpl = $wpc_cb_tpl_key;
                    if (function_exists('wpc_used_css_observation_on') && wpc_used_css_observation_on()
                        && isset($wpc_cb_body['obs_tpl_key']) && $wpc_cb_body['obs_tpl_key'] !== '') {
                        $wpc_cb_sheet_tpl = !empty($wpc_cb_body['obs_tpl_key']) && is_string($wpc_cb_body['obs_tpl_key'])
                            && wpc_used_css_key_valid(trim($wpc_cb_body['obs_tpl_key'])) ? trim($wpc_cb_body['obs_tpl_key']) : '';
                    }
                    if ($wpc_cb_sheet_tpl !== '' && function_exists('wpc_used_css_store_sheets')) {


                        if (!empty($wpc_cb_body['used_css_sheets']) && is_array($wpc_cb_body['used_css_sheets'])) {
                            wpc_used_css_store_sheets($wpc_cb_sheet_tpl, $wpc_cb_body['used_css_sheets']);
                        }
                    }


                    try {

                        $wpc_callback_fonts = (!empty($wpc_cb_body['fonts']) && is_array($wpc_cb_body['fonts']))
                            ? $wpc_cb_body['fonts']
                            : ((!empty($_GET['fonts']) && is_array(json_decode(urldecode((string) $_GET['fonts']), true))) ? json_decode(urldecode((string) $_GET['fonts']), true) : []);
                        if (!empty($wpc_callback_fonts) && defined('WPS_IC_FONTS_DIR')
                            && apply_filters('wpc_fonts_artifact_consume', true)) {
                            if (!is_dir(WPS_IC_FONTS_DIR)) {
                                @wp_mkdir_p(WPS_IC_FONTS_DIR);
                            }
                            $wpc_f_n = 0;
                            $wpc_font_metrics = [];
                            foreach ($wpc_callback_fonts as $wpc_fe) {
                                if ($wpc_f_n >= 6 || !is_array($wpc_fe) || empty($wpc_fe['url'])) {
                                    continue;
                                }
                                $wpc_fu = (string) $wpc_fe['url'];
                                $wpc_fh = (string) parse_url($wpc_fu, PHP_URL_HOST);
                                $wpc_fb = basename((string) parse_url($wpc_fu, PHP_URL_PATH));
                                if (!(function_exists('wpc_crit_artifact_host_ok') ? wpc_crit_artifact_host_ok($wpc_fh) : stripos($wpc_fh, 'critical-css-mc.b-cdn.net') !== false)
                                    || !preg_match('/^[A-Za-z0-9._-]+\.woff2$/', $wpc_fb)) {
                                    continue;
                                }
                                $wpc_dst = rtrim(WPS_IC_FONTS_DIR, '/') . '/' . $wpc_fb;
                                if (!file_exists($wpc_dst) || (int) @filesize($wpc_dst) !== (int) ($wpc_fe['bytes'] ?? -1)) {
                                    $wpc_fr = wp_remote_get($wpc_fu, ['timeout' => 8]);
                                    $wpc_fbody = (!is_wp_error($wpc_fr) && wp_remote_retrieve_response_code($wpc_fr) === 200)
                                        ? wp_remote_retrieve_body($wpc_fr) : '';
                                    if ($wpc_fbody !== '' && strlen($wpc_fbody) <= 65536 && strncmp($wpc_fbody, 'wOF2', 4) === 0) {
                                        $wpc_ftmp = $wpc_dst . '.tmp.' . wpc_tmp_token();
                                        if (wpc_crit_meta_write($wpc_ftmp, $wpc_fbody) !== false) {
                                            @rename($wpc_ftmp, $wpc_dst);
                                            $wpc_f_n++;
                                        }
                                    }
                                } else {
                                    $wpc_f_n++;
                                }
                                if (!empty($wpc_fe['fallback']) && is_array($wpc_fe['fallback']) && !empty($wpc_fe['family'])) {
                                    $wpc_font_metrics[(string) $wpc_fe['family']] = $wpc_fe['fallback'];
                                }
                            }
                            if (!empty($wpc_font_metrics) && defined('WPS_IC_CRITICAL') && !empty($urlKey)) {
                                $wpc_md = rtrim(WPS_IC_CRITICAL, '/') . '/' . $urlKey . '/';
                                if (!is_dir($wpc_md)) {
                                    @wp_mkdir_p($wpc_md);
                                }
                                wpc_crit_meta_write($wpc_md . 'font-metrics.json', wp_json_encode($wpc_font_metrics));
                            }
                            if ($wpc_f_n > 0 && function_exists('wpc_cache_first_log')) {
                                wpc_cache_first_log('fonts-landed', $urlKey, '', ['n' => $wpc_f_n, 'metrics' => count($wpc_font_metrics)]);
                            }
                            if (defined('WPS_IC_CRITICAL') && !empty($urlKey) && function_exists('wpc_font_below_fold_write')) {
                                $wpc_below_dir = rtrim(WPS_IC_CRITICAL, '/') . '/' . ltrim((string) $urlKey, '/') . '/';
                                if (!is_dir($wpc_below_dir) && function_exists('wp_mkdir_p')) { @wp_mkdir_p($wpc_below_dir); }
                                wpc_font_below_fold_write($wpc_callback_fonts, $wpc_below_dir);
                            }


                            if (apply_filters('wpc_atf_subset_inline', true) && defined('WPS_IC_CRITICAL') && !empty($urlKey)) {
                                $wpc_sub_css = '';
                                $wpc_sub_n   = 0;


                                
                                $wpc_all_v2  = true;
                                foreach ($wpc_callback_fonts as $wpc_sfe) {
                                    $wpc_e_v2 = is_array($wpc_sfe) && (int) ($wpc_sfe['subset_v'] ?? 1) >= 2;
                                    $wpc_subset_cap = $wpc_e_v2 ? 6 : 2;
                                    if ($wpc_sub_n >= $wpc_subset_cap || !is_array($wpc_sfe) || empty($wpc_sfe['url']) || empty($wpc_sfe['family'])) {
                                        continue;
                                    }
                                    if ((int) ($wpc_sfe['bytes'] ?? 999999) > 12288) {
                                        continue;
                                    }
                                    $wpc_sfb = basename((string) parse_url((string) $wpc_sfe['url'], PHP_URL_PATH));
                                    $wpc_sfp = rtrim(WPS_IC_FONTS_DIR, '/') . '/' . $wpc_sfb;
                                    if (!preg_match('/^[A-Za-z0-9._-]+\.woff2$/', $wpc_sfb) || !@is_readable($wpc_sfp)) {
                                        continue;
                                    }
                                    $wpc_sfw = @file_get_contents($wpc_sfp);
                                    if ($wpc_sfw === false || $wpc_sfw === '' || strncmp($wpc_sfw, 'wOF2', 4) !== 0) {
                                        continue;
                                    }
                                    $wpc_sfam = str_replace(["'", "\\", "\r", "\n", '<', '>'], '', (string) $wpc_sfe['family']);

                                    
                                    
                                    $wpc_swt = trim(preg_replace('/[^0-9 ]/', '', (string) ($wpc_sfe['weight'] ?? '400')));
                                    if (!($wpc_e_v2 && !empty($wpc_sfe['variable']) && preg_match('/^\d{2,4} \d{2,4}$/', $wpc_swt))) {
                                        $wpc_swt = strtok($wpc_swt, ' ');
                                    }
                                    $wpc_sst  = (strtolower((string) ($wpc_sfe['style'] ?? 'normal')) === 'italic') ? 'italic' : 'normal';
                                    $wpc_sur  = preg_replace('/[^0-9A-Fa-fUu+,\- ]/', '', (string) ($wpc_sfe['unicode_range'] ?? ''));
                                    
                                    
                                    
                                    
                                    $wpc_srr  = preg_replace('/[^0-9A-Fa-fUu+,\- ]/', '', (string) ($wpc_sfe['remote_range'] ?? ''));
                                    if ($wpc_sfam === '' || $wpc_swt === '') {
                                        continue;
                                    }
                                    if (!isset($wpc_rr_map)) { $wpc_rr_map = []; }
                                    
                                    
                                    
                                    if (!isset($wpc_rr_diag)) { $wpc_rr_diag = []; }
                                    $wpc_rr_diag[] = strtolower($wpc_sfam) . '|' . $wpc_swt . '|' . $wpc_sst
                                        . ' keys=' . implode(',', array_keys($wpc_sfe))
                                        . ' ur=' . ($wpc_sur !== '' ? $wpc_sur : '(none)')
                                        . ' rr=' . ($wpc_srr !== '' ? $wpc_srr : '(NONE)');
                                    if ($wpc_srr !== '' && $wpc_sur !== '') {
                                        $autoRangeKey = function_exists('wpc_font_remote_range_auto_key') ? wpc_font_remote_range_auto_key($wpc_sfe) : '';
                                        $wpc_rr_map[$autoRangeKey !== '' ? $autoRangeKey : strtolower($wpc_sfam) . '|' . $wpc_swt . '|' . $wpc_sst] = $wpc_srr;
                                    }


                                    if (!$wpc_e_v2) { $wpc_all_v2 = false; }
                                    $wpc_sub_css .= "@font-face{font-family:'" . $wpc_sfam . "';font-weight:" . $wpc_swt
                                        . ';font-style:' . $wpc_sst . ';src:url(data:font/woff2;base64,' . base64_encode($wpc_sfw)
                                        . ") format('woff2');" . ($wpc_sur !== '' ? 'unicode-range:' . $wpc_sur . ';' : '')
                                        . 'font-display:block}';
                                    $wpc_sub_n++;
                                }
                                $wpc_sub_path = rtrim(WPS_IC_CRITICAL, '/') . '/' . $urlKey . '/font-subsets.css';
                                if ($wpc_sub_css !== '' && $wpc_all_v2 && $wpc_sub_n > 0) {
                                    $wpc_sub_css = '/*wpc-subsets-v2*/' . $wpc_sub_css;
                                }
                                if ($wpc_sub_css !== '') {
                                    if (!is_dir(dirname($wpc_sub_path))) { @wp_mkdir_p(dirname($wpc_sub_path)); }
                                    wpc_crit_meta_write($wpc_sub_path, $wpc_sub_css);
                                    if (function_exists('wpc_cache_first_log')) {
                                        wpc_cache_first_log('font-subset-built', $urlKey, '', ['n' => $wpc_sub_n, 'bytes' => strlen($wpc_sub_css)]);
                                    }
                                } elseif (@is_readable($wpc_sub_path)) {
                                    @unlink($wpc_sub_path);
                                }
                                
                                
                                
                                if (!empty($wpc_rr_diag)) {
                                    update_option('wpc_fonts_consume_diag', ['t' => time(), 'src' => 'core-callback', 'rows' => array_slice($wpc_rr_diag, 0, 8)], false);
                                }
                                if (!empty($wpc_rr_map) && $wpc_sub_css !== '') {
                                    if (get_option('wpc_font_remote_ranges') !== $wpc_rr_map) {
                                        update_option('wpc_font_remote_ranges', $wpc_rr_map, false);
                                        if (function_exists('wpc_cache_first_log')) { wpc_cache_first_log('font-remote-ranges', (string) $urlKey, '', ['n' => count($wpc_rr_map), 'src' => 'core']); }
                                    }
                                }
                            }
                        }
                    } catch (\Throwable $e) {
                    }
                    $wpc_cb_ready = !empty($_GET['ready']) ? sanitize_text_field(urldecode($_GET['ready'])) : '';
                    if ($wpc_cb_ready !== '' && function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('land-bundle-' . $wpc_cb_ready, $urlKey, (string) $pageUrl, []);
                    }


                    if ($wpc_cb_ready !== '' && function_exists('set_transient')) {
                        set_transient('wpc_land_ready_' . md5((string) $urlKey), $wpc_cb_ready, 600);
                    }
                    $wpc_cb_css = ['url' => ['desktop' => $desktopCriticalCSS, 'mobile' => $mobileCriticalCSS], 'lcp_url' => $wpc_cb_lcp_url, 'lcp_src' => 'callback', 'epoch' => (isset($_GET['epoch']) && is_numeric($_GET['epoch'])) ? (int) $_GET['epoch'] : null, 'delay_url' => $wpc_cb_delay_url, 'used_css_url' => $wpc_cb_used_css, 'tpl_key' => $wpc_cb_tpl_key, 'ready' => $wpc_cb_ready, 'corpus_id' => $wpc_cb_corpus_id];
                    if (function_exists('wpc_used_css_observation_on') && wpc_used_css_observation_on()) {
                        $wpc_cb_css = wpc_used_css_observation_opts($wpc_cb_css, $wpc_cb_body);
                        foreach (['used_css_mobile_url', 'used_css_desktop_url'] as $wpc_cb_lane) {
                            if (!empty($wpc_cb_body[$wpc_cb_lane]) && is_string($wpc_cb_body[$wpc_cb_lane])) { $wpc_cb_css[$wpc_cb_lane] = $wpc_cb_body[$wpc_cb_lane]; }
                        }
                    }
                    $jobStatus[] = $callbackLandResult = $criticalCSS->saveCriticalCss($urlKey, $wpc_cb_css, 'meta', $pageUrl);
                    $wpc_cb_url_key = (isset($wpc_cb_body['url_key']) && is_string($wpc_cb_body['url_key'])) ? $wpc_cb_body['url_key'] : '';
                    if ($wpc_cb_url_key !== '' && function_exists('wpc_land_url_key_note')) {
                        wpc_land_url_key_note((string) $urlKey, $wpc_cb_url_key, (string) $uuid);
                    }

                    
                    
                    
                    
                    
                    try {
                        $wpc_wire_url = !empty($wpc_cb_body['wire_url']) ? sanitize_url((string) $wpc_cb_body['wire_url'])
                            : (!empty($_GET['wire_url']) ? sanitize_url(urldecode((string) $_GET['wire_url'])) : '');
                        $wpc_wire_rev = isset($wpc_cb_body['wire_rev']) ? (int) $wpc_cb_body['wire_rev']
                            : (isset($_GET['wire_rev']) ? (int) $_GET['wire_rev'] : 0);
                        if (($wpc_wire_url !== '' || $wpc_wire_rev > 0) && function_exists('wpc_consume_wire_artifact')) {
                            wpc_consume_wire_artifact($urlKey, $wpc_wire_url, $wpc_wire_rev);
                        }
                    } catch (\Throwable $e) {
                    }

                    if (apply_filters('wpc_lcp_async', true) && defined('WPS_IC_CRITICAL')
                        && !@is_readable(rtrim(WPS_IC_CRITICAL, '/') . '/' . $urlKey . '/lcp.json')
                        && @is_readable(rtrim(WPS_IC_CRITICAL, '/') . '/' . $urlKey . '/lcp_url.txt')
                        && function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                        && !wp_next_scheduled('wpc_lcp_repull', [$urlKey, 1])) {
                        if (function_exists('wpc_pl_sched')) {
                            wpc_pl_sched(time() + 45, 'wpc_lcp_repull', [$urlKey, 1]);
                        } else {
                            wp_schedule_single_event(time() + 45, 'wpc_lcp_repull', [$urlKey, 1]);
                        }
                    }

                    
                    
                    
                    
                    
                    $wpc_land_ack = ['stored' => false, 'purged' => false, 'cache' => ''];
                    try {
                        $wpc_announced_uuid = preg_replace('/[^A-Za-z0-9-]/', '', (string) $uuid);
                        $wpc_landed_uuid = defined('WPS_IC_CRITICAL')
                            ? preg_replace('/[^A-Za-z0-9-]/', '', (string) @file_get_contents(rtrim(WPS_IC_CRITICAL, '/') . '/' . $urlKey . '/land_uuid.txt')) : '';
                        
                        
                        if ($wpc_announced_uuid !== '' && function_exists('set_transient')
                            && !(function_exists('wpc_gen_dispatched_before') && wpc_gen_dispatched_before((string) $urlKey, $wpc_announced_uuid, $wpc_landed_uuid))) {
                            set_transient('wpc_land_announced55_' . md5((string) $urlKey), $wpc_announced_uuid, 900);
                        }
                        $wpc_land_ack['stored'] = ($wpc_announced_uuid !== '' && $wpc_landed_uuid === $wpc_announced_uuid);
                        
                        
                        
                        
                        $callbackLandLeftServedAlone = isset($callbackLandResult) && is_array($callbackLandResult)
                            && isset($callbackLandResult['purged']) && !$callbackLandResult['purged'];
                        if ($callbackLandLeftServedAlone && $wpc_cb_ready !== 'reannounce') {
                            $wpc_land_ack['cache'] = 'unchanged';
                        } elseif (class_exists('wps_ic_cache_integrations') && method_exists('wps_ic_cache_integrations', 'purgeUrlHtml')) {
                            $wpc_purge_layers = wps_ic_cache_integrations::purgeUrlHtml($urlKey, (string) $pageUrl, ['context' => $wpc_cb_ready === 'reannounce' ? 'crit-reannounce55' : 'crit-ack55', 'warm' => true, 'force' => true]);
                            $wpc_purged_layers = [];
                            foreach ((array) $wpc_purge_layers as $wpc_layer_name => $wpc_layer_state) {
                                if ($wpc_layer_state === true || $wpc_layer_state === 'rebuild' || $wpc_layer_state === 'queued') { $wpc_purged_layers[] = (string) $wpc_layer_name; }
                            }
                            $wpc_land_held = is_array($wpc_purge_layers) && isset($wpc_purge_layers['external']) && $wpc_purge_layers['external'] === 'pending';
                            $wpc_land_ack['purged'] = in_array('local', $wpc_purged_layers, true) && !$wpc_land_held;
                            $wpc_land_ack['cache']  = $wpc_land_held ? 'held' : implode(',', $wpc_purged_layers);
                            $wpc_land_front = function_exists('wpc_front_cache_ack') ? wpc_front_cache_ack((array) $wpc_purge_layers, $wpc_land_held) : null;
                            if ($wpc_land_front !== null) {
                                $wpc_land_ack['front'] = $wpc_land_front;
                            }
                        }
                        if (function_exists('wpc_cache_first_log')) {
                            wpc_cache_first_log('land-ack55', (string) $urlKey, (string) $pageUrl, $wpc_land_ack + ['ready' => (string) $wpc_cb_ready]);
                        }
                    } catch (\Throwable $e) {
                    }
                    unset($GLOBALS['wpc_land_callback_running']);
                    if (function_exists('wpc_crit_leg_on_announce')) {
                        $wpc_leg_superseded = isset($wpc_announced_uuid, $wpc_landed_uuid) && function_exists('wpc_gen_dispatched_before')
                            && wpc_gen_dispatched_before((string) $urlKey, (string) $wpc_announced_uuid, (string) $wpc_landed_uuid);
                        wpc_crit_leg_on_announce((string) $urlKey, 'callback', !empty($wpc_land_ack['stored']),
                            !empty($wpc_land_ack['stored']) ? '' : ($wpc_leg_superseded ? 'superseded' : 'not-stored'));
                    }
                    if (function_exists('wpc_land_report')) {
                        wpc_land_report((string) $urlKey, ['ack' => $wpc_land_ack, 'ready' => (string) $wpc_cb_ready,
                            'uuid' => (string) $uuid, 'url_key' => $wpc_cb_url_key, 'page_url' => (string) $pageUrl]);
                    }
                    wp_send_json_success($wpc_land_ack + ['jobs' => $jobStatus]);
                }

                wp_send_json_error('uuid-apikey-failure', $callbackSigRefusals ? 403 : null);
            }

            wp_send_json_error('failed');
        }
    }

    public function fetchPageSpeed()
    {
        if (!empty($_GET['pagespeedDone'])) {

            $jobStatus = [];
            $uuid = sanitize_text_field(wpc_get_string('uuid'));
            $apikey = sanitize_text_field(wpc_front_key());

            if (!empty($uuid) && $apikey !== '') {
                if (wpc_front_key_matches($apikey)) {
                    $this->debugPageSpeed('PageSpeed Started');
                    wpc_raise_memory_limit('1024M');

                    
                    
                    @wpc_host_call('ignore_user_abort', true);
                    if (function_exists('set_time_limit')) { @wpc_host_call('set_time_limit', 180); }
                    if (!headers_sent()) { http_response_code(200); }
                    if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) { wpc_finish_request(); }

                    if (!empty($_GET['debug']) && function_exists('current_user_can') && current_user_can('manage_options')) {
                        ini_set('display_errors', 1);
                        error_reporting(E_ALL);
                    }

                    if (!class_exists('wps_ic_url_key')) {
                        include_once WPS_IC_DIR . 'traits/url_key.php';
                    }

                    $urlKey = new wps_ic_url_key();
                    $pageUrl = sanitize_url(urldecode(wpc_get_string('pageUrl')));
                    $urlKey = $urlKey->setup($pageUrl);

                    
                    $uuidPart = substr($uuid, 0, 4);

                    
                    $mobileCriticalCSS = 'https://critical-css.b-cdn.net/' . $uuidPart . '/' . $uuid . '-mobile.css';

                    
                    $desktopCriticalCSS = 'https://critical-css.b-cdn.net/' . $uuidPart . '/' . $uuid . '-desktop.css';

                    if (!class_exists('wps_criticalCss')) {
                        include_once WPS_IC_DIR . 'addons/criticalCss/criticalCss-v2.php';
                    }

                    $criticalCSS = new wps_criticalCss();

                    $jobStatus[] = $criticalCSS->saveBenchmark($urlKey, $uuid);

                    $this->debugPageSpeed('Pagespeed Done with uuid ' . $uuid . '!');
                    wp_send_json_success($jobStatus);
                }

                wp_send_json_error('uuid-apikey-failure');
            }

            wp_send_json_error('failed');
        }
    }

    public function debugPageSpeed($message)
    {
        if (get_option('wps_ps_debug') == 'true') {
            $log_file = WPS_IC_LOG . 'pagespeed-log-' . date('d-m-Y') . '.txt';
            $time = current_time('mysql');

            if (!touch($log_file)) {
                error_log("Failed to create log file: $log_file");
            }

            $log = file_get_contents($log_file);
            $log .= '[' . $time . '] - ' . $message . "\r\n";
            wpc_fs_put($log_file, $log);
        }
    }


    



    public static function dontRunif()
    {

        if (self::hiddenAdminArea()) {
            return true;
        }

        if (get_option('pause_wpcompress_plugin')) {
            return true;
        }

        if (self::isPageBuilder()) {
            return true;
        }

        if (self::isPageBuilderFE()) {
            return true;
        }

        
        if (!empty($_POST['action']) && ($_POST['action'] == 'feedzy' || $_POST['action'] == 'action' || $_POST['action'] == 'elementor')) {
            return true;
        }

        if (!empty($_GET['wps_ic_action'])) {
            return true;
        }

        if (strpos($_SERVER['REQUEST_URI'], 'xmlrpc') !== false || strpos($_SERVER['REQUEST_URI'], 'wp-json') !== false) {
            return true;
        }

        if (!empty($_SERVER['SCRIPT_URL']) && $_SERVER['SCRIPT_URL'] == "/wp-admin/customize.php") {
            return true;
        }

        if (!empty($_GET['tatsu']) || !empty($_GET['tatsu-header']) || !empty($_GET['tatsu-footer'])) {
            return true;
        }

        if ((!empty($_GET['page']) && sanitize_text_field($_GET['page']) == 'livecomposer_editor')) {
            return true;
        }

        if (!empty($_GET['PageSpeed'])) {
            return true;
        }

        if (!empty($_GET['pagelayer-live'])) {
            return true;
        }

        
        if (isset($_GET['givewp-route'])) {
            return true;
        }

        return false;
    }

    public static function hiddenAdminArea()
    {

        
        if (class_exists('AIO_WP_Security')) {
            
            $configs = get_option('aio_wp_security_configs');
            if (!empty($configs['aiowps_login_page_slug'])) {
                if (strpos($_SERVER['REQUEST_URI'], $configs['aiowps_login_page_slug']) !== false) {
                    return true;
                }
            }
        }

        
        if (class_exists('WPS\WPS_Hide_Login\Plugin')) {
            
            $loginPage = get_option('whl_page');
            if (!empty($loginPage)) {
                if (strpos($_SERVER['REQUEST_URI'], '/' . $loginPage) !== false) {
                    return true;
                }
            }
        }

        
        if (class_exists('HMWP_Classes_ObjController')) {
            $option = get_option('hmwp_options');

            if (!empty($option)) {
                $option = json_decode($option, true);
                $loginPage = $option['hmwp_login_url'];
                if (!empty($loginPage)) {
                    if (strpos($_SERVER['REQUEST_URI'], $loginPage) !== false) {
                        return true;
                    }
                }
            }
        }

    }


    



    public static function isPageBuilder()
    {
        $page_builders = ['run_compress',
                'run_restore',
                'bwc',
                'elementor-preview',
                'fl_builder',
                'et_fb',
                'preview', 
                'builder',
                'brizy',
                'fb-edit',
                'bricks',
                'ct_template',
                'ct_builder',
                'cs-render',
                'tatsu',
                'trp-edit-translation',
                'brizy-edit-iframe',
                'ct_builder',
                'livecomposer_editor',
                'tatsu',
                'tatsu-header',
                'tatsu-footer',
                'tve',
                'is-editor-iframe',
                'pagelayer-live'];

        if (isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], 'cornerstone') !== false) {
            return true;
        }

        if (!empty($_POST['_cs_nonce'])) {
            return false;
        }

        if (!empty($_GET['page']) && sanitize_text_field($_GET['page']) == 'bwc') {
            return false;
        }

        if ((!empty($_GET['action']) && $_GET['action'] == 'in-front-editor')) {

            return true;
        }

        if ((!empty($_GET['action']) && sanitize_text_field($_GET['action']) == 'edit#op-builder') || !empty($_GET['op3editor'])) {

            return true;
        }

        if (!empty($_SERVER['REQUEST_URI'])) {
            if (strpos($_SERVER['REQUEST_URI'], 'wp-json') || strpos($_SERVER['REQUEST_URI'], 'rest_route')) {
                return false;
            }
        }

        if (!empty($page_builders)) {
            foreach ($page_builders as $page_builder) {
                if (isset($_GET[$page_builder])) {
                    return true;
                }
            }
        }

        return false;
    }


    



    public static function isPageBuilderFE()
    {
        if (class_exists('BT_BB_Root')) {
            if (is_user_logged_in() && !is_admin()) {
                return true;
            }
        }

        return false;
    }


    public function fillMissingSettings($settings)
    {
        if (!class_exists('wps_ic_options', false) && !wpc_plugin_dependency_load('classes/options.class.php', 'class', 'wps_ic_options')) {
            return $settings;
        }

        $foundMissing = false;
        $options = new wps_ic_options();
        $defaultSettings = $options->getDefault();

        $resetAll = false;
        if (empty($settings) || count($settings) <= 3) {
            $resetAll = !empty($settings);
            $settings = [];
        }
        $filledKeys = [];

        foreach ($defaultSettings as $option_key => $option_value) {
            if (is_array($option_value)) {
                foreach ($option_value as $option_value_k => $option_value_v) {
                    if (!isset($settings[$option_key][$option_value_k])) {
                        if (!isset($settings[$option_key])) {
                            $settings[$option_key] = [];
                        }
                        $settings[$option_key][$option_value_k] = $option_value_v;
                        $foundMissing = true;
                        $filledKeys[] = $option_key . '.' . $option_value_k;
                    }
                }
            } else {
                if (!isset($settings[$option_key])) {
                    $settings[$option_key] = $option_value;
                    $foundMissing = true;
                    $filledKeys[] = (string) $option_key;
                }
            }
        }

        if ($foundMissing) {
            update_option(WPS_IC_SETTINGS, $settings);
            
            
            
            if (function_exists('wpc_belt_receipt')) {
                wpc_belt_receipt('settings-filled', ['n' => count($filledKeys), 'reset' => $resetAll ? 1 : 0,
                    'keys' => substr(implode(',', $filledKeys), 0, 240)], false, '');
            }
        }

        return $settings;
    }


    public function inAdmin()
    {
        add_action('current_screen', function () {
            if ( wp_doing_ajax() || ( defined('WP_CLI') && WP_CLI ) ) {
                return;
            }
            self::check_account_status();
        });

        if (wpc_admin_flag('resetHistory')) {
            delete_option(WPS_IC_LITE_GPS_HISTORY);
        }

        if (wpc_admin_flag('testHistory')) {
            $history = get_option(WPS_IC_LITE_GPS_HISTORY);
            var_dump($history);
        }

        $this->enqueues = new wps_ic_enqueues();
        $this->runInitialTest();

        
        
        
        
        
        $elementCache = get_option('elementor_element_cache_ttl');
        if ($elementCache !== false && !get_option('wpc_elementor_ec_set')) {
            if ((string) $elementCache !== 'disable') {
                update_option('elementor_element_cache_ttl', 'disable');
            }
            update_option('wpc_elementor_ec_set', 1, false);
        }


        if (current_user_can('manage_wpc_settings') && !empty($this::$options['api_key'])) {
            if (!class_exists('wps_ic_htaccess')) {
                include_once WPS_IC_DIR . 'classes/htaccess.class.php';
            }

            
            $htaccess = new wps_ic_htaccess();
            
            if ($this->integrations) {
                $this->integrations->init();
            }
        }


        if (!empty($this::$options['api_key']) && empty($this::$zone_name) && get_option('wps_ic_allow_live') !== false
            && !(function_exists('wp_doing_ajax') && wp_doing_ajax())
            && (time() - (int) get_option('wpc_zone_backfill_at')) > HOUR_IN_SECONDS) {
            
            update_option('wpc_zone_backfill_at', time(), false);
            $url = 'https://apiv3.wpcompress.com/api/site/credits';
            $call = wpc_tls_request('wp_remote_get', $url, ['timeout' => 5, 'sslverify' => wpc_service_sslverify($url), 'user-agent' => WPS_IC_API_USERAGENT, 'headers' => ['apikey' => $this::$options['api_key'], 'plugin-version' => self::$version]]);

            if (wp_remote_retrieve_response_code($call) == 200) {
                $body = wp_remote_retrieve_body($call);
                $body = json_decode($body, true);

                if (!empty($body['zone_name'])) {
                    self::$zone_name = $body['zone_name'];
                    update_option('ic_cdn_zone_name', $body['zone_name']);
                }
            }
        }

        
        if (is_multisite()) {
            $this->mu = new wps_ic_mu();
        }

        
        if (!$this::$settings) {
            $options = new wps_ic_options();
            $options->set_recommended_options();
        }

        
        $settings = get_option(WPS_IC_SETTINGS);
        if (empty($this::$settings['preload-scripts'])) {
            $settings['preload-scripts'] = '1';
            update_option(WPS_IC_SETTINGS, $settings);
        }

        if (function_exists('wpc_origin_avif_mime_heal')) {
            wpc_origin_avif_mime_heal();
        }

        
        if (!empty(self::$settings['cache']['advanced']) && self::$settings['cache']['advanced'] == '1') {
            if (!class_exists('wps_ic_htaccess')) {
                include_once WPS_IC_DIR . 'classes/htaccess.class.php';
            }

            
            $htacces = new wps_ic_htaccess();

            $htacces->syncWebpReplace(self::$settings);

            
            $htacces->setWPCache(true);
            $htacces->setAdvancedCache();

            
            if ($htacces->isApache()) {
                $htacces->addGzip();
            }
        }


        
        add_action('admin_footer', ['wps_ic', 'deactivate_script']);
        add_action('admin_footer', ['wps_ic', 'checkQuotaStatus']);
        add_action('wpc_quota_status_refresh', ['wps_ic', 'checkQuotaStatusRefresh']);

        $this->cache = new wps_ic_cache_integrations();
        $this->cacheLogic = new wps_ic_cache();
        $this->ajax = new wps_ic_ajax();
        $this->menu = new wps_ic_menu();

        if (!class_exists('wps_ic_log')) {
            include_once WPS_IC_DIR . 'classes/log.class.php';
        }

        if (class_exists('wps_ic_log')) {
            $this->log = new wps_ic_log();
        }

        $this->templates = new wps_ic_templates();
        $this->notices = new wps_ic_notices();

        
        add_action('elementor/document/after_save', [$this->cacheLogic, 'purgeElementorCache'], 10, 2);

        
        $modes = new wps_ic_modes();
        add_action('admin_footer', [$modes, 'showPopup']);

        
        $this->cacheLogic->purgeHooks();

        add_filter('big_image_size_threshold', [$this, 'maxImageWidth'], 999, 1);

        
        if (empty(self::$settings['css']) && empty(self::$settings['js']) && !WPC_Negotiated_Delivery::image_lane_on(self::$settings)) {
            $this->localMode();
        } else {
            if (!empty(self::$api_key)) {
                $this->media_library = new wps_ic_media_library_live();
                if (class_exists('wps_ic_stats')) {
                    $this->stats = new wps_ic_stats();
                }
                $this->comms = new wps_ic_comms();
            }
        }

        if (wpc_admin_flag('reset_compress')) {
            $this->reset_local_compress();
            die('Reset Done');
        }

        if (wpc_admin_flag('ic_stats')) {
            if (isset($this->stats)) {
                $this->stats->fetch_live_stats();
            }
            die();
        }

        $this::$settings = $this->fillMissingSettings($this::$settings);

        if (empty($this::$settings['live-cdn']) || $this::$settings['live-cdn'] == '0') {
            
            if (!empty($_GET['apikey'])) {
                if (!wpc_front_key_matches(wpc_front_key(), true)) {
                    die('Bad Call');
                }
            }

            if (is_admin()) {
                if (!empty($_GET['deauth'])) {
                    $this->ajax->wps_ic_deauthorize_api();
                    wp_safe_redirect(wpc_settings_page_url());
                    die();
                }
            }
        }
    }

    public function runInitialTest()
    {

        if (wpc_admin_flag('forceInitial')) {
            
            set_transient('wpc_run_initial_test', 'true', 5 * 60);
        }

        if (wpc_admin_flag('resetTest')) {
            delete_transient('wpc_initial_test');
        }

        
        $initial = get_transient('wpc_run_initial_test');

        
        $initialTestRunning = get_transient('wpc_initial_test');

        
        $initialPageSpeedScore = get_option(WPS_IC_LITE_GPS);

        
        $options = get_option(WPS_IC_OPTIONS);

        
        if (empty($options['api_key'])) {
            return false;
        }

        if ((!empty($initial) && $initial === 'true') || (empty($initialPageSpeedScore) && empty($initialTestRunning))) {

            
            set_transient('wpc_initial_test', 'true', 24 * 60 * 60);

            
            delete_transient('wpc_run_initial_test');

            
            $history = get_option(WPS_IC_LITE_GPS_HISTORY);
            if (empty($history)) {
                $history = [];
            }
            $history[time()] = get_option(WPS_IC_LITE_GPS);
            update_option(WPS_IC_LITE_GPS_HISTORY, $history);

            
            delete_option(WPS_IC_TESTS);
            delete_option(WPS_IC_LITE_GPS);
            delete_option(WPC_WARMUP_LOG_SETTING);
            delete_option('wpc_psi_insights');

            
            wpc_psi_dispatch(false, 'automatic');
        }
    }

    public function localMode()
    {
        $this->queue = new wps_ic_queue();
        $this->compress = new wps_ic_compress();
        $this->controller = new wps_ic_controller();
        $this->remote_restore = new wps_ic_remote_restore();
        $this->comms = new wps_ic_comms();
        $this::$media_lib_ajax = $this->media_library = new wps_ic_media_library_live();
        $this->mu = new wps_ic_mu();
    }

    


    public function reset_local_compress()
    {
        $queue = $this->media_library->find_compressed_images();

        $compressed_images_queue = get_transient('wps_ic_restore_queue');

        if ($compressed_images_queue['queue']) {
            foreach ($compressed_images_queue['queue'] as $i => $image) {
                $attID = $image;
                delete_post_meta($attID, 'ic_status');
                delete_post_meta($attID, 'ic_stats');
                delete_post_meta($attID, 'ic_compressed_images');
            }
        }
    }

    


    public function inFrontEnd()
    {
        add_action('wp', [$this, 'do_enqueues']);

        wps_local_compress::register_hooks();

        


        if ($this->integrations) {
            $this->integrations->apply_frontend_filters();
        }

        


        if (!empty($this::$settings['disable-oembeds']) && $this::$settings['disable-oembeds'] == '1') {
            $oEmbed = new wps_ic_oEmbed();
            $oEmbed->run();
        }

        


        if (!empty($this::$settings['disable-dashicons']) && $this::$settings['disable-dashicons'] == '1') {
            add_action('wp_enqueue_scripts', [$this, 'disableDashicons'], 999);
        }

        


        if (!empty($this::$settings['disable-gutenberg']) && $this::$settings['disable-gutenberg'] == '1') {
            add_action('wp_enqueue_scripts', [$this, 'disableGutenberg'], 1);
        }


        



        if (!empty($_GET['apiGenerateCritical'])) {
            if (!wpc_front_key_matches(wpc_front_key())
                || ((time() - (int) get_option('wpc_apigen_at')) < 60 && !update_option('wpc_apigen_at', time(), false))) {
                wp_send_json_error('unauthorized');
            }
            update_option('wpc_apigen_at', time(), false);
            
            
            $GLOBALS['wpc_critical_generate_forced'] = 1;
            $criticalCSS = new wps_criticalCss();
            $criticalCSS->sendCriticalUrl('', 0);
            wp_send_json_success();
        }

        



        if (!empty($_GET['apiPreload'])) {
            if (!wpc_front_key_matches(wpc_front_key())) {
                wp_send_json_error('unauthorized');
            }
            $criticalCSS = new wps_criticalCss();
            $criticalCSS->sendCriticalUrl('', 0);
            wp_send_json_success();
        }

        
        
        

        



        if (!in_array($_SERVER['PHP_SELF'], ['/wp-login.php', '/wp-register.php'])) {
            $this->menu = new wps_ic_menu();

            


            if (self::$settings['css'] == 0 && self::$settings['js'] == 0 && !WPC_Negotiated_Delivery::image_lane_on(self::$settings)) {
                
                $this->comms = new wps_ic_comms();
            } else {
                if (!empty(self::$api_key)) {
                    $this->comms = new wps_ic_comms();
                }
            }
        }
    }


    public function do_enqueues()
    {
        global $post;
        $wpc_excludes = get_option('wpc-excludes', []);
        if ($this->is_home_url()) {
            $page_excludes = isset($wpc_excludes['page_excludes']['home']) ? $wpc_excludes['page_excludes']['home'] : [];
        } else if (!empty(get_queried_object_id())) {
            $page_excludes = isset($wpc_excludes['page_excludes'][get_queried_object_id()]) ? $wpc_excludes['page_excludes'][get_queried_object_id()] : [];
        } elseif (!empty($post->ID)) {
            $page_excludes = isset($wpc_excludes['page_excludes'][$post->ID]) ? $wpc_excludes['page_excludes'][$post->ID] : [];
        } else {
            $page_excludes = [];
        }

        if (!empty($page_excludes)) {
            if (isset($page_excludes['cdn'])) {
                self::$settings['css'] = $page_excludes['cdn'];
                self::$settings['js'] = $page_excludes['cdn'];
                self::$settings['fonts'] = $page_excludes['cdn'];
                self::$settings['serve']['jpg'] = $page_excludes['cdn'];
                self::$settings['serve']['png'] = $page_excludes['cdn'];
                self::$settings['serve']['gif'] = $page_excludes['cdn'];
                self::$settings['serve']['svg'] = $page_excludes['cdn'];
            }


            
            if (isset($page_excludes['delay_js'])) {
                self::$settings['delay-js-v2'] = $page_excludes['delay_js'];
            } elseif (isset($page_excludes['delay_js_v2'])) {
                self::$settings['delay-js-v2'] = $page_excludes['delay_js_v2'];
            }

            if (isset($page_excludes['adaptive'])) {
                self::$settings['generate_adaptive'] = $page_excludes['adaptive'];
            }
        }


        $this->enqueues = new wps_ic_enqueues();
    }

    public function is_home_url()
    {
        $home_url = rtrim(home_url(), '/');
        $current_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
        $current_url = rtrim($current_url, '/');

        return $home_url === $current_url;
    }

    



    public function disableDashicons()
    {
        if (!is_admin_bar_showing() && !is_customize_preview()) {
            if (!apply_filters('wpc_dequeue_graph_safe', true)) {
                wp_dequeue_style('dashicons');
                wp_deregister_style('dashicons');
                return;
            }
            wp_dequeue_style('dashicons');
            add_action('wp_footer', [$this, 'wpc_dequeue_dashicons'], 1);
        }
    }

    public function wpc_dequeue_dashicons()
    {
        wp_dequeue_style('dashicons');
    }

    



    public function disableGutenberg()
    {
        if (!apply_filters('wpc_dequeue_graph_safe', true)) {
            wp_deregister_style('wp-block-library');
            wp_dequeue_style('wp-block-library');
            wp_deregister_style('wp-block-library-theme');
            wp_dequeue_style('wp-block-library-theme');
            wp_deregister_style('global-styles');
            wp_dequeue_style('global-styles');
            remove_action('wp_enqueue_scripts', 'wp_enqueue_global_styles');
            remove_action('wp_body_open', 'wp_global_styles_render_svg_filters');
            return;
        }

        remove_action('wp_enqueue_scripts', 'wp_enqueue_global_styles');
        remove_action('wp_body_open', 'wp_global_styles_render_svg_filters');

        add_action('wp_enqueue_scripts', [$this, 'wpc_dequeue_gutenberg_block_styles'], 999);
        add_action('wp_footer', [$this, 'wpc_dequeue_gutenberg_block_styles'], 1);
    }

    public function wpc_dequeue_gutenberg_block_styles()
    {
        wp_dequeue_style('wp-block-library');
        wp_dequeue_style('wp-block-library-theme');
        wp_dequeue_style('global-styles');
    }

    public function maxImageWidth()
    {
        if (empty(self::$settings['max-original-width'])) {
            return 2560;
        }

        return self::$settings['max-original-width'];
    }


    public function geoLocateAjax()
    {
        if (empty(get_option(WPS_IC_OPTIONS)['api_key'])) {
            return false;
        }
        if (!is_multisite()) {
            $siteurl = site_url();
        } else {
            $siteurl = network_site_url();
        }

        $call = wpc_tls_request('wp_remote_get', 'https://cdn.zapwp.net/?action=geo_locate&domain=' . urlencode($siteurl), ['timeout' => 30, 'user-agent' => WPS_IC_API_USERAGENT]);

        if (wp_remote_retrieve_response_code($call) == 200) {
            $body = wp_remote_retrieve_body($call);
            $body = json_decode($body);

            if ($body->success) {
                update_option('wps_ic_geo_locate_v2', $body->data);
            } else {
                update_option('wps_ic_geo_locate_v2', ['country' => 'EU', 'server' => 'frankfurt.zapwp.net']);
            }

            wp_send_json_success($body->data);
        } elseif (!(function_exists('wpc_net_breaker_refused') && wpc_net_breaker_refused($call))) {
            update_option('wps_ic_geo_locate_v2', ['country' => 'EU', 'server' => 'frankfurt.zapwp.net']);
        }

        return false;
    }


    



    public function geoLocate()
    {
        if (empty(get_option(WPS_IC_OPTIONS)['api_key'])) {
            return false;
        }
        $call = wpc_tls_request('wp_remote_get', 'https://cdn.zapwp.net/?action=geo_locate&domain=' . urlencode(site_url()), ['timeout' => 30, 'user-agent' => WPS_IC_API_USERAGENT]);

        if (wp_remote_retrieve_response_code($call) == 200) {
            $body = wp_remote_retrieve_body($call);
            $body = json_decode($body);

            if ($body->success) {
                update_option('wps_ic_geo_locate_v2', $body->data);
            } else {
                update_option('wps_ic_geo_locate_v2', ['country' => 'EU', 'server' => 'frankfurt.zapwp.net']);
            }
        } elseif (!(function_exists('wpc_net_breaker_refused') && wpc_net_breaker_refused($call))) {
            update_option('wps_ic_geo_locate_v2', ['country' => 'EU', 'server' => 'frankfurt.zapwp.net']);
        }
    }

}

include WPS_IC_DIR . 'traits/excludes.php';





if (!function_exists('wpc_convert_to_bytes')) {
function wpc_convert_to_bytes($value) {
    $value = trim($value);
    $last = strtolower($value[strlen($value) - 1]);
    $num = (int)$value;

    switch ($last) {
        case 'g': $num *= 1024;
        case 'm': $num *= 1024;
        case 'k': $num *= 1024;
    }

    return $num;
}
}


function wps_ic_format_bytes($bytes, $force_unit = null, $format = null, $si = false)
{
    
    $format = ($format === null) ? '%01.2f %s' : (string)$format;

    
    if (!$si or strpos($force_unit, 'i') !== false) {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $mod = 1000;
    } 
    else {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $mod = 1000;
    }
    
    if (($power = array_search((string)$force_unit, $units)) === false) {
        $power = ($bytes > 0) ? floor(log($bytes, $mod)) : 0;
    }

    return sprintf($format, $bytes / pow($mod, $power), $units[$power]);
}


function wps_ic_size_format($bytes, $decimals)
{
    $quant = ['TB' => 1000 * 1000 * 1000 * 1000, 'GB' => 1000 * 1000 * 1000, 'MB' => 1000 * 1000, 'KB' => 1000, 'B' => 1,];

    if ($bytes == 0) {
        return '0 MB';
    }

    if ($bytes === 0) {
        return number_format_i18n(0, $decimals) . ' B';
    }

    foreach ($quant as $unit => $mag) {
        if ((float)$bytes >= $mag) {
            return number_format_i18n($bytes / $mag, $decimals) . ' ' . $unit;
        }
    }

    return false;
}


if (defined('WPC_IS_BG_SWAP') && WPC_IS_BG_SWAP) {
    return;
}













if (defined('WPC_DECLARATIONS_ONLY') && WPC_DECLARATIONS_ONLY) {
    return;
}



$wpsIc = new wps_ic();
add_action('init', [$wpsIc, 'init'], 100);
add_action('init', function () {
    if (class_exists('wps_ic_cache_integrations')) {
        wps_ic_cache_integrations::syncExcludedPageKeys();
    }
}, 99);


if (!$wpsIc->isAgencyPortal() && class_exists('wps_cdn_rewrite', false)) {
    $cdn = new wps_cdn_rewrite();
    $wps_ic_cdn_instance = $cdn;
} else {
    
    $wps_ic_cdn_instance = null;
}


if (isset($cdn) && $cdn->isActive()) {
    add_action('plugins_loaded', [$cdn, 'checkCache_plugins_loaded'], 1);
    add_action('wp_loaded', [$cdn, 'checkCache'], 1);
    add_action('wp', [$cdn, 'buffer_callback_v3'], 1);

    $elementor = new wps_ic_elementor();
    add_action('template_redirect', [$elementor, 'intercept_css_404'], 1);
}








add_filter('upgrader_post_install', function ($response) {
    wps_ic_cache::updateCSSHash();
    return $response;
}, 1);
add_filter('upgrader_post_install', function ($response) use ($wpsIc) {
    $wpsIc->deleteTests();
    return $response;
}, 1);


add_action('upgrader_process_complete', ['wps_ic_cache', 'updateCSSHash'], 1);
add_action('upgrader_process_complete', ['wps_ic_cache', 'purgeCDNUpdate'], 1, 2);
add_action('wpc_update_hash_retry922', ['wps_ic_cache', 'updateCSSHash'], 1);
add_action('wpc_update_hash_retry922', ['wps_ic_cache', 'purgeCDNUpdate'], 2);


add_action('wpc_migrate_cf_bypass', function() {
    $cf = get_option(WPS_IC_CF);
    if (!empty($cf['token']) && !empty($cf['zone'])) {
        $cfsdk = new WPC_CloudflareAPI($cf['token']);
        $cfsdk->addCdnBypassRule($cf['zone']);
    }
});


add_action('activate_plugin', ['wps_ic_cache', 'updateCSSHash'], 1);
add_action('activate_plugin', [$wpsIc, 'deleteTests'], 1);
add_action('activated_plugin', ['wps_ic_cache', 'purgeCDNUpdate'], 1);


add_action('deactivate_plugin', [$wpsIc, 'deactivation'], 1, 2);




add_action('admin_init', [$wpsIc, 'checkPluginVersion'], 1);
add_action('wpc_purge_legacy_dated_copies', ['wps_ic_cache_integrations', 'runLegacyDatedCopyMigration']);


register_activation_hook(WPC_CC_PLUGIN_FILE, [$wpsIc, 'activation']);
register_deactivation_hook(WPC_CC_PLUGIN_FILE, [$wpsIc, 'deactivation']);
register_uninstall_hook(WPC_CC_PLUGIN_FILE, 'wpcUninstall');


add_action('rest_api_init', function () {
    
    wps_local_compress::register_hooks();
    $local = new wps_local_compress();
    $local->registerEndpoints();
});


add_action('update_option_' . WPS_IC_SETTINGS, function () {
    delete_option('wpc_loopback_status');


    delete_transient('wpc_loopback_test_at');
});


add_action('admin_init', function () {


    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) return;
    if (get_option('wpc_loopback_status', '') !== '') return;
    
    
    add_action('shutdown', function () {
        
        
        if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) { wpc_finish_request(); }
        if (function_exists('ignore_user_abort')) { wpc_host_call('ignore_user_abort', true); }
        $local = new wps_local_compress();
        $local->testLoopback();
    }, PHP_INT_MAX);
}, 99);


add_action('admin_init', function () {
    if (get_option('wpc_serve_keys_reconciled_v70121')) return;
    $s = get_option(WPS_IC_SETTINGS);
    if (is_array($s) && !empty($s['serve']) && is_array($s['serve'])) {
        $any = false;
        foreach (['jpg', 'png', 'gif', 'svg'] as $k) {
            if (!empty($s['serve'][$k]) && (string) $s['serve'][$k] === '1') { $any = true; break; }
        }
        $v = $any ? '1' : '0';
        if ((string) ($s['serve']['jpg'] ?? '') !== $v || (string) ($s['serve']['png'] ?? '') !== $v
            || (string) ($s['serve']['gif'] ?? '') !== $v || (string) ($s['serve']['svg'] ?? '') !== $v) {
            $s['serve']['jpg'] = $s['serve']['png'] = $s['serve']['gif'] = $s['serve']['svg'] = $v;
            update_option(WPS_IC_SETTINGS, $s);
        }
    }
    update_option('wpc_serve_keys_reconciled_v70121', 1);
}, 98);






add_filter('wpc_src_hint_enabled', function ($on) {
    $s = (function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? get_option(WPS_IC_SETTINGS) : null;
    if (is_array($s) && isset($s['emit-src-hints'])) {
        $v = (string) $s['emit-src-hints'];
        if ($v === '1') return true;
        if ($v === '0') return false;
    }
    return $on;
}, 20);






function wpc_do_cleanup_backups() {
    $backupDir = WP_CONTENT_DIR . '/wpc-backups/';
    if (!is_dir($backupDir)) return;

    $maxAge = 30 * DAY_IN_SECONDS;
    $now = time();
    $deleted = 0;

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($backupDir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $file) {
        if ($file->isFile() && ($now - $file->getMTime()) > $maxAge) {
            @unlink($file->getPathname());
            $deleted++;
        }
    }

    
    $dirs = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($backupDir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($dirs as $dir) {
        if ($dir->isDir()) {
            @rmdir($dir->getPathname()); 
        }
    }

    if ($deleted > 0) {
        error_log('[WPC Cleanup] Deleted ' . $deleted . ' backup files older than 30 days');
    }
}



add_action('admin_action_deactivate_and_disconnect', 'wpc_deactivate_delete_date');

add_action( 'init', 'wps_ic_load_textdomain' );

function wps_ic_load_textdomain() {
    load_plugin_textdomain(
            WPS_IC_TEXTDOMAIN,
            false,
            dirname( plugin_basename( __FILE__ ) ) . '/languages'
    );
}


add_action('update_option_wf301_redirect_rules', 'wpc_purge_redirect_cache', 10, 2);
add_action('update_option_301_redirects', 'wpc_purge_redirect_cache', 10, 2);
add_action('update_option_ts_301_redirection', 'wpc_purge_redirect_cache', 10, 2);
add_action('redirection_redirect_updated', 'wpc_purge_all_html_cache');
add_action('srm_redirect_saved', 'wpc_purge_all_html_cache');

function wpc_purge_redirect_cache($old_value, $new_value) {
    if (!is_array($new_value)) return;
    $url_key_class = new wps_ic_url_key();
    foreach ($new_value as $rule) {
        $source = isset($rule['url']) ? $rule['url'] : (isset($rule['request']) ? $rule['request'] : '');
        if (empty($source)) continue;
        $url_key = $url_key_class->setup(site_url($source));
        if (is_dir(WPS_IC_CACHE . $url_key)) {
            wps_ic_cache_integrations::purgeCacheFiles($url_key);
        }
    }
}

function wpc_purge_all_html_cache($purge_mode = null) {
    if ($purge_mode !== 'hard') {
        wps_ic_cache_integrations::purgeCacheFiles();
        return;
    }
    $noCoalesce = function () { return 0; };
    add_filter('wpc_purge_all_coalesce_window', $noCoalesce, 999);
    try {
        wps_ic_cache_integrations::purgeCacheFiles(false, false, 'hard');
    } finally {
        remove_filter('wpc_purge_all_coalesce_window', $noCoalesce, 999);
    }
}

function wpc_clear_recurring_hooks($all_sites = false, $recurring_only = false, $each_blog = null)
{
    static $done = [];
    $blog = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 0;
    $once = ($all_sites ? 'all' : $blog) . ':' . ($recurring_only ? 'r' : 'a');
    if ($recurring_only && isset($done[$once])) {
        return true;
    }
    if ($all_sites && is_multisite()) {
        $cleared = true;
        $offset = 0;
        do {
            $ids = get_sites(['fields' => 'ids', 'number' => 500, 'offset' => $offset]);
            foreach ($ids as $blog_id) {
                if (switch_to_blog((int) $blog_id) === false) {
                    $cleared = false;
                    continue;
                }
                try {
                    if (!wpc_clear_recurring_hooks(false, $recurring_only)) {
                        $cleared = false;
                    }
                    if ($each_blog !== null) {
                        $each_blog();
                    }
                } finally {
                    restore_current_blog();
                }
            }
            $offset += 500;
        } while (count($ids) === 500);
        if ($cleared) {
            $done[$once] = true;
        }
        return $cleared;
    }
    if (!$recurring_only && function_exists('wpc_dispatch_after_response_remove')) {
        wpc_dispatch_after_response_remove(true, null, true);
        wpc_dispatch_after_response_forget();
    }
    if (isset($done[$once])) {
        return true;
    }
    $done[$once] = true;
    if (!$recurring_only && function_exists('delete_option')) {
        foreach (['wpc_landing_check', 'wpc_excluded_retire_at', 'wpc_dv_result', 'wpc_dv_run_at', 'wpc_dv_pending', WPC_FORGET_SPOOL_OPTION, WPC_FORGET_HOLD_OPTION, WPC_FORGET_SPOOL_LOCK_OPTION, 'wpc_landed_purge_spool88', 'wpc_landed_purge_backoff', WPC_LANDED_PURGE_LOCK_OPTION, 'wpc_landing_check_rearm', 'wpc_avif_mime_heal_at', 'wpc_origin_avif_mime', 'wpc_saved_page_refusal', 'wpc_gen_stale_causes', 'wpc_zone_ready', 'wpc_zone_ready_claim', 'wpc_zone_ready_served', 'wpc_home_first', 'wpc_vitals_push_seen', 'wpc_front_door', 'wpc_wake_refused', 'wpc_zoneify_walk'] as $dvOption) {
            delete_option($dvOption);
        }
        foreach (['wpc_hero_land_wake_last', 'wpc_tombstones_due', 'wpc_tombstone_last_pass', 'wpc_v2_updclaim_prev', 'wpc_wake_self_attempt', 'wpc_wake_key_attempt', 'wpc_wake_key_owed', 'wpc_wake_pending_items', 'wpc_credits_read_at', 'wpc_v2_updated_via', 'wpc_v2_updated_seen_ver', 'wpc_dropin_bake', 'wpc_host_cache_due', 'wpc_host_cache_budget', 'wpc_warm_run', 'wpc_warm_run_live', 'wpc_v2_config_sync_pending', 'wpc_mvf_ver', 'wpc_error_debug_log', 'wpc_v2_drain_alive_until_ms', 'wpc-excluded-page-keys', 'wpc_hero_land_warm_unsent', 'wpc_rootvar_miss74', 'wpc_net_breaker'] as $releaseOption) {
            delete_option($releaseOption);
        }
        foreach (['wpc_crit_wipe_remote_at', 'wpc_front_door_token', 'wpc_front_door_lock', 'wpc_wake_poll_etag'] as $releaseTransient) {
            delete_transient($releaseTransient);
        }
        global $wpdb;
        if (is_object($wpdb) && isset($wpdb->options) && method_exists($wpdb, 'esc_like') && method_exists($wpdb, 'prepare') && method_exists($wpdb, 'query')) {
            foreach (['wpc_tombstone_discovery_', 'wpc_v2_updclaim_', 'wpc_hsl_cleanup_', 'wpc_zone_ready_front_', 'wpc_dropin_hostcfg_'] as $releasePrefix) {
                $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like($releasePrefix) . '%'));
            }
            if (function_exists('wp_cache_delete')) {
                wp_cache_delete('alloptions', 'options');
            }
        }
        if (class_exists('wps_ic_hero_land')) {
            wps_ic_hero_land::foreignForget();
        } else {
            delete_option('wpc_hero_foreign');
            delete_option('wpc_hero_foreign_sweep');
        }
        if (function_exists('wpc_newest_post_sync')) {
            wpc_newest_post_sync(false);
        }
        foreach (['wpc_states81' => 'delivery_verify', 'wpc_admin_tick69' => 'wpc_state81_delivery_verify'] as $dvStore => $dvKey) {
            $dvRows = get_option($dvStore);
            if (is_array($dvRows) && array_key_exists($dvKey, $dvRows)) {
                unset($dvRows[$dvKey]);
                if ($dvRows) {
                    update_option($dvStore, $dvRows, $dvStore === 'wpc_admin_tick69');
                } else {
                    delete_option($dvStore);
                }
            }
        }
    }
    if (!function_exists('wp_unschedule_event') || !function_exists('_get_cron_array')) {
        return true;
    }
    $clearWhenSingle = ['wpc_delivery_verify_run' => true, 'wpc_excluded_retire_continue' => true, 'wpc_settings_save_job' => true, 'wpc_zone_ready_probe' => true, 'wpc_used_css_zoneify_resume' => true, 'wpc_v2_pull_cron' => true];
    $hooks = [
        'runCronPreload',
        'run_precache_cron_job',
        'wpc_account_status_refresh',
        'wpc_apiv3_reconnect',
        'wpc_async_verify353',
        'wpc_auto_mode_poll',
        'wpc_auto_mode_tick',
        'wpc_autopurge_check',
        'wpc_autopurge_sweep',
        'wpc_bulk_drain_cron',
        'wpc_cache_drain_tombstones',
        'wpc_cf_audit',
        'wpc_cf_bypass_tighten',
        'wpc_cf_devkey_edge',
        'wpc_cf_purge_pending',
        'wpc_cf_rules_converge',
        'wpc_cf_selftest',
        'wpc_cf_setup_retry',
        'wpc_cname_probe_due',
        'wpc_combine_fonts_fetch',
        'wpc_compress_queue_cron',
        'wpc_crit_collect',
        'wpc_crit_pull_refused_send',
        'wpc_crit_redispatch',
        'wpc_crit_removal_retry',
        'wpc_crit_resync_wave',
        'wpc_crit_snapshot_send',
        'wpc_crit_wipe_remote_run',
        'wpc_critmode_purge',
        'wpc_delay_sidecar_trim_hook',
        'wpc_delivery_verify',
        'wpc_delivery_verify_run',
        'wpc_dress_verify',
        'wpc_excluded_retire_continue',
        'wpc_font_inline_localize_cron',
        'wpc_font_rescan',
        'wpc_fontdisplay_rebake_event',
        'wpc_hero_land_arm_walk',
        'wpc_hero_land_scan',
        'wpc_hero_land_tick',
        'wpc_host_cache_due',
        'wpc_host_cache_verify',
        'wpc_kicklocks_sweep_hook',
        'wpc_ladder_gen_cron',
        'wpc_land_finalize',
        'wpc_land_repoll55',
        'wpc_land_second_wave',
        'wpc_landed_pages_drain26',
        'wpc_landed_purge_drain88',
        'wpc_landing_selfcheck',
        'wpc_lcp_repull',
        'wpc_legacy_upgrade_lane',
        'wpc_missing_asset_audit',
        'wpc_natural_converge_hook',
        'wpc_origin_reach_act',
        'wpc_origin_reach_verify',
        'wpc_plan_purge_drain',
        'wpc_plan_signal_pull',
        'wpc_plan_store_run',
        'wpc_pointer_tick_run',
        'wpc_policy23_materialize',
        'wpc_policy23_poll',
        'wpc_policy23_resync',
        'wpc_premint_upload_run',
        'wpc_presc_poll',
        'wpc_presc_seen_consume',
        'wpc_processed_copy_gc',
        'wpc_psi_dispatch_due',
        'wpc_psi_poll',
        'wpc_purge_legacy_dated_copies',
        'wpc_quota_status_refresh',
        'wpc_r2_probation_kick',
        'wpc_r2_probation_tick',
        'wpc_rail_tick',
        'wpc_regen_sweep12',
        'wpc_regen_thumbs',
        'wpc_reoptimize_edited_image_event',
        'wpc_report_effects_sweep_hook',
        'wpc_sd_restore_release',
        'wpc_settings_save_job',
        'wpc_si_reserve_drain',
        'wpc_sitechange_trailing',
        'wpc_state_sweep_hook',
        'wpc_static_serve_reprobe',
        'wpc_sweep_stale_backfill_locks',
        'wpc_szt_drain79',
        'wpc_tpl_purge_all312_ev',
        'wpc_twin_floor_run',
        'wpc_update_hash_retry922',
        'wpc_update_window_end',
        'wpc_upgrade_remote_lane',
        'wpc_url_warm',
        'wpc_user_folder_sweep_hook',
        'wpc_v2_cdn_liveness_cron',
        'wpc_v2_clock_check',
        'wpc_v2_deferred_config_sync',
        'wpc_v2_journal_drain_cron',
        'wpc_v2_master_protected_release',
        'wpc_v2_postupdate_purge',
        'wpc_v2_provheal_cron',
        'wpc_v2_pull_cron',
        'wpc_v2_signed_header_refresh',
        'wpc_v2_variant_forget23',
        'wpc_variant_identity_purge',
        'wpc_variant_identity_quarantine',
        'wpc_variant_identity_sweep',
        'wpc_used_css_zoneify_resume',
        'wpc_vitals_rollup',
        'wpc_warm_cover_tick',
        'wpc_warm_home_dispatch',
        'wpc_warm_run_tick',
        'wpc_zone_ready_probe',
        'wps_ic_check_key_hook',
        'wps_ic_scheduled_purge_hook',
    ];
    $hooks = array_flip($hooks);
    foreach ((array) _get_cron_array() as $timestamp => $events) {
        foreach ((array) $events as $hook => $instances) {
            if (!isset($hooks[$hook])) {
                continue;
            }
            foreach ((array) $instances as $event) {
                if ($recurring_only && empty($event['schedule']) && !isset($clearWhenSingle[$hook])) {
                    continue;
                }
                wp_unschedule_event($timestamp, $hook, isset($event['args']) ? $event['args'] : []);
            }
        }
    }
    return true;
}

function wpcUninstall()
{
    wpc_clear_recurring_hooks(is_multisite());
    
    
    
    
    if (function_exists('wpc_state_dir') && function_exists('wpc_fs_remove_tree') && wpc_state_dir() !== '') {
        wpc_fs_remove_tree(wpc_state_dir());
    }
    if (defined('WPS_IC_CACHE') && function_exists('wpc_glob')) {
        foreach ((array) wpc_glob(rtrim((string) WPS_IC_CACHE, '/') . '/belt-rx/save-refused-*') as $refusalFile) {
            @unlink($refusalFile);
        }
    }
    try {
        $options = get_option(WPS_IC_OPTIONS);
        if (empty($options['api_key'])) {
            return;
        }
        $settings = get_option(WPS_IC_SETTINGS);
        $connectivity = get_option('wpc-connectivity-status');
        $url = get_home_url();

        $data = ['settings' => $settings, 'options' => $options, 'connectivity' => $connectivity, 'url' => $url];

        $json_data = json_encode($data);

        $url = 'https://frankfurt.zapwp.net/uninstall/uninstall.php'; 

        $args = ['body' => $json_data, 'timeout' => '5', 'redirection' => '5', 'httpversion' => '1.0', 'blocking' => true, 'headers' => ['Content-Type' => 'application/json',],];

        $response = wp_remote_post($url, $args);
    } catch (Exception $e) {
        error_log($e->getMessage());
    }
}




if (!function_exists('wpcGetHeader')) {
function wpcGetHeader($headerName)
{
    $headerKey = 'HTTP_' . str_replace('-', '_', strtoupper($headerName));
    return $_SERVER[$headerKey] ?? null;
}
}

function wpc_account_suspended($data)
{
    if (!is_object($data)) {
        return null;
    }
    $acct = (isset($data->account) && is_object($data->account)) ? $data->account : $data;
    if (!isset($acct->suspended)) {
        return null;
    }
    return !empty($acct->suspended) && (int) $acct->suspended === 1;
}

function wpc_account_answer_usable($data)
{
    return is_object($data)
        && (wpc_account_suspended($data) !== null || isset($data->cdn_enabled) || isset($data->local_enabled));
}

function wpc_allow_flags_from_api($data)
{
    $allow_local = true;
    $allow_live = true;
    if (!is_object($data)) {
        return [$allow_local, $allow_live];
    }
    if (wpc_account_suspended($data) === true) {
        $allow_local = false;
        $allow_live = false;
    }
    if (isset($data->cdn_enabled) && !$data->cdn_enabled) {
        $allow_live = false;
    }
    if (isset($data->local_enabled) && !$data->local_enabled) {
        $allow_local = false;
    }
    return [$allow_local, $allow_live];
}






function wpc_allow_flags_apply($allow_local, $allow_live, $source = '', $purge = true)
{
    $was_local = (bool) get_option('wps_ic_allow_local');
    $was_live = (bool) get_option('wps_ic_allow_live');
    $updated_local = ((bool) $allow_local !== $was_local) ? update_option('wps_ic_allow_local', (bool) $allow_local) : false;
    $updated_live = ((bool) $allow_live !== $was_live) ? update_option('wps_ic_allow_live', (bool) $allow_live) : false;
    
    
    
    
    
    
    
    $purged = false;
    if ($purge && $updated_live && class_exists('wps_ic_cache_integrations')) {
        wps_ic_cache_integrations::purgeAll(false, true, false, true, true);
        $purged = true;
    }
    if (function_exists('wpc_cache_first_log')) {
        wpc_cache_first_log('allow-flags', (string) $source, '', ['local' => (int) (bool) $allow_local, 'live' => (int) (bool) $allow_live, 'changed' => (int) ($updated_local || $updated_live), 'purged' => (int) $purged]);
    }
    return [(bool) $updated_local, (bool) $updated_live];
}

function wpc_account_suspension_held($suspended, $source, $how)
{
    if ($suspended === null || !function_exists('get_option')) {
        return false;
    }
    $first = (int) get_option('wpc_account_suspended_first', 0);
    if ($suspended === false) {
        if ($how !== 'replay' && $first > 0 && delete_option('wpc_account_suspended_first') && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('account-suspension-reset', (string) $source, '', ['first_at' => $first]);
        }
        return false;
    }
    if ($how === 'push') {
        if ($first > 0) {
            delete_option('wpc_account_suspended_first');
        }
        return false;
    }
    if ((int) get_option('wpc_account_suspended_at', 0) > 0) {
        return false;
    }
    if ($how === 'replay') {
        return true;
    }
    if ($first <= 0) {
        update_option('wpc_account_suspended_first', time(), false);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('account-suspension-first', (string) $source, '', ['wait' => 600]);
        }
        return true;
    }
    if (time() - $first < 600) {
        return true;
    }
    delete_option('wpc_account_suspended_first');
    return false;
}

function wpc_account_flags_sync($data, $source = '', $how = '')
{
    
    
    
    
    
    if (!wpc_account_answer_usable($data)) {
        return ['allow_local' => (bool) get_option('wps_ic_allow_local'), 'allow_live' => (bool) get_option('wps_ic_allow_live'), 'updated_local' => false, 'updated_live' => false, 'held' => false];
    }
    $suspended = wpc_account_suspended($data);
    if (wpc_account_suspension_held($suspended, $source, $how)) {
        return ['allow_local' => (bool) get_option('wps_ic_allow_local'), 'allow_live' => (bool) get_option('wps_ic_allow_live'), 'updated_local' => false, 'updated_live' => false, 'held' => true];
    }
    if ($how === 'replay') {
        if ((int) get_option('wpc_account_suspended_at', 0) > 0) {
            wpc_allow_flags_apply(false, false, $source, false);
        }
        return ['allow_local' => (bool) get_option('wps_ic_allow_local'), 'allow_live' => (bool) get_option('wps_ic_allow_live'), 'updated_local' => false, 'updated_live' => false, 'held' => false];
    }
    $owned = $suspended !== null && function_exists('wpc_v2_auto_disable_purge');
    $recorded = $owned && (int) get_option('wpc_account_suspended_at', 0) > 0;
    list($allow_local, $allow_live) = wpc_allow_flags_from_api($data);
    list($updated_local, $updated_live) = wpc_allow_flags_apply($allow_local, $allow_live, $source, !$owned || $suspended === $recorded);
    $purge = '';
    if ($owned) {
        if ($suspended && !$recorded && add_option('wpc_account_suspended_at', time(), '', false)) {
            wpc_v2_auto_disable_purge('hard');
            $purge = 'hard';
        } elseif (!$suspended && $recorded && delete_option('wpc_account_suspended_at')) {
            wpc_v2_auto_disable_purge('hard');
            $purge = 'hard';
        }
        if ($purge !== '' && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('account-suspension', (string) $source, '', ['suspended' => $suspended ? 1 : 0, 'purge' => $purge]);
        }
    }
    return ['allow_local' => $allow_local, 'allow_live' => $allow_live, 'updated_local' => $updated_local, 'updated_live' => $updated_live, 'held' => false];
}

function wpc_smart_delivery_default_enabled($settings, $fresh = false)
{
    if (!class_exists('WPC_Negotiated_Delivery') && !(function_exists('wpc_plugin_dependency_load') && wpc_plugin_dependency_load('addons/cdn/negotiated-delivery.php', 'class', 'WPC_Negotiated_Delivery'))) {
        return false;
    }
    if ($fresh && !array_key_exists('serve', $settings)) {
        $settings += (new wps_ic_options())->get_preset('recommended');
    }
    return WPC_Negotiated_Delivery::cdn_images_enabled($settings);
}

function wpc_upgrade_smart_delivery_mode()
{
    if (get_option('wpc_smart_delivery_default_applied', '') !== '' || get_option('wpc_fresh_sd_pending', '') !== '') {
        return false;
    }
    $settings = get_option(WPS_IC_SETTINGS, []);
    $settings = is_array($settings) ? $settings : [];
    if (!array_key_exists('serve', $settings)) {
        return false;
    }
    if (!wpc_sd_writer_allowed() || !wpc_sd_claim('upgrade')) {
        return false;
    }
    $mode = isset($settings['wpc_optimization_mode']) ? (string) $settings['wpc_optimization_mode'] : '';
    $chosen = get_option('wpc_settings_chosen', []);
    $known_default = is_array($chosen) && array_key_exists('wpc_optimization_mode', $chosen)
        && in_array($chosen['wpc_optimization_mode'], [0, '0'], true);
    $person = is_array($chosen) && !empty($chosen['wpc_optimization_mode']);
    $switch = !$person && (string) get_option('wpc_optimization_mode', '') === ''
        && ($mode === '' || ($mode === 'legacy' && $known_default))
        && wpc_smart_delivery_default_enabled($settings);
    if ($switch) {
        $settings['wpc_optimization_mode'] = 'lazy_cdn';
        wpc_settings_written_as('mode-default', function () use ($settings) {
            update_option(WPS_IC_SETTINGS, $settings);
        });
        wpc_bulk_stop_for_smart_delivery();
    }
    update_option('wpc_smart_delivery_default_applied', $switch ? 'set' : 'kept', false);
    return $switch;
}

function wpc_apply_fresh_install_smart_delivery()
{
    if (!defined('WPS_IC_SETTINGS')) {
        return false;
    }
    $pending = get_option('wpc_fresh_sd_pending', '') !== '';
    if (!apply_filters('wpc_fresh_install_smart_delivery', true)) {
        delete_option('wpc_fresh_sd_pending');
        return false;
    }
    if ((get_option('wpc_core_version') !== false && !$pending) || get_option('wpc_fresh_sd24', '') !== '') {
        delete_option('wpc_fresh_sd_pending');
        return false;
    }
    $s = get_option(WPS_IC_SETTINGS, []);
    $s = is_array($s) ? $s : [];
    if (!wpc_sd_writer_allowed(true) || !wpc_sd_claim('fresh')) {
        return false;
    }
    if (!empty($s['wpc_optimization_mode']) || (string) get_option('wpc_optimization_mode', '') !== ''
        || !wpc_smart_delivery_default_enabled($s, true)) {
        update_option('wpc_fresh_sd24', 'kept', false);
        delete_option('wpc_fresh_sd_pending');
        return false;
    }
    $s['wpc_optimization_mode'] = 'lazy_cdn';
    wpc_settings_written_as('mode-default', function () use ($s) {
        update_option(WPS_IC_SETTINGS, $s);
    });
    wpc_bulk_stop_for_smart_delivery();
    update_option('wpc_fresh_sd24', 'set', false);
    delete_option('wpc_fresh_sd_pending');
    if (function_exists('wpc_cache_first_log')) {
        wpc_cache_first_log('fresh-install-smart-delivery', '', '', ['v' => defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '']);
    }
    return true;
}


add_action('admin_init', function () {
    if (!apply_filters('wpc_autoload_debloat', true)) {
        return;
    }
    $ver = defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '0';
    if (get_option('wpc_autoload_debloat_v') === $ver) {
        return;
    }
    global $wpdb;
    $names = ['wps_ic_purge_rules', 'wps_ic_parsed_images', 'wps_ic_excluded_list', 'wps-ic-background-compress-queue', 'wps_ic_mu_site_list', 'wpc_loading_fill_override_wp'];
    $in = implode(',', array_map(function ($n) { return "'" . esc_sql($n) . "'"; }, $names));
    $wpdb->query("UPDATE {$wpdb->options} SET autoload = 'no' WHERE option_name IN ($in) AND autoload IN ('yes','on','auto','auto-on','auto-yes')");
    if (function_exists('wp_cache_delete')) {
        wp_cache_delete('alloptions', 'options');
    }
    update_option('wpc_autoload_debloat_v', $ver, false);
}, 1);
add_action('admin_init', function () {
    if (!apply_filters('wpc_autoload_seed69', true)) {
        return;
    }
    $ver = defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '0';
    if (get_option('wpc_autoload_seed69_v') === $ver) {
        return;
    }
    global $wpdb;
    $names = ['wpc_core_version', 'wpc_loopback_status', 'wpc_apiv3_reconnect_done', 'wpc_ss_retry921', 'wpc_vl_seed267', 'wpc_autoload_debloat_v', 'wpc_credits_checked_at', 'wpc_elementor_ec_set', 'wpc_zone_backfill_at', 'wpc_v2_postupdate_sync_ver', 'wpc_admin_drain_idle_at', 'wpc_ladder_gen_queue_has_items', 'wpc_fbstitch_v', 'wpc_ucss_resan394', 'wpc_fd_rebake_v', 'wpc_fd_auto_migr', 'wpc_artifact_refresh_v', 'wpc_used_css_flip644', 'wpc_font_metrics_present', 'wpc_auto_bootstrapped', 'wpc_lane_notice', 'wpc_lane_recover_notice', 'wpc_admin_tick69'];
    $in = implode(',', array_map(function ($n) { return "'" . esc_sql($n) . "'"; }, $names));
    $wpdb->query("UPDATE {$wpdb->options} SET autoload = 'yes' WHERE option_name IN ($in) AND autoload IN ('no','off','auto-off','auto-no')");
    if (function_exists('wp_cache_delete')) {
        wp_cache_delete('alloptions', 'options');
    }
    update_option('wpc_autoload_seed69_v', $ver, true);
}, 2);


function wpc_deactivate_delete_date()
{
    $plugin = isset($_GET['plugin']) ? sanitize_text_field(wp_unslash($_GET['plugin'])) : '';
    $c = check_admin_referer('deactivate-plugin_' . $plugin);

    if ($plugin === 'wp-compress-image-optimizer/wp-compress.php') {
        wpc_delete_and_remove_data();
    }
}

function wpc_delete_and_remove_data()
{
    if (function_exists('wpc_dispatch_after_response_remove')) {
        if (!wpc_dispatch_after_response_remove(true, 'wpc_disconnect_and_deactivate', true)) {
            wpc_disconnect_and_deactivate();
        }
    } else {
        wpc_disconnect_and_deactivate();
    }

    if (get_option('pause_wpcompress_plugin_full_delete')){

        delete_option('pause_wpcompress_plugin_full_delete');
        delete_plugins(['wp-compress-image-optimizer/wp-compress.php']);

        $active_plugins = get_option('active_plugins');
        $plugin_slug = 'wp-compress-image-optimizer/wp-compress.php';
        $key = array_search($plugin_slug, $active_plugins);
        if ($key !== false) {
            unset($active_plugins[$key]);
            update_option('active_plugins', $active_plugins);
        }
    }
    wp_safe_redirect(admin_url('plugins.php?deactivate=true'));
}

function wpc_disconnect_and_deactivate()
{
    
    $timestamp = wp_next_scheduled('runCronPreload');
    if ($timestamp) {
        wp_unschedule_event($timestamp, 'runCronPreload');
    }

    if (!class_exists('wps_ic_htaccess')) {
        include_once WPS_IC_DIR . 'classes/htaccess.class.php';
    }

    
    $htaccess = new wps_ic_htaccess();
    $htaccess->removeHtaccessRules();
    $htaccess->removeRewriteBlocks();

    
    $htaccess->setWPCache(false);
    $htaccess->removeAdvancedCache();

    
    $cacheLogic = new wps_ic_cache();
    if (file_exists(WPS_IC_CACHE)) {
        $cacheLogic::deleteFolder(WPS_IC_CACHE);
    }

    if (file_exists(WPS_IC_CRITICAL)) {
        $cacheLogic::deleteFolder(WPS_IC_CRITICAL);
    }

    if (file_exists(WPS_IC_COMBINE)) {
        $cacheLogic::deleteFolder(WPS_IC_COMBINE);
    }
    try {
        if (method_exists('wps_ic_cache', 'purgeOtherCache')) {
            wps_ic_cache::purgeOtherCache(false);
        }
    } catch (\Throwable $e) {
    }

    
    delete_transient('wps_ic_live_stats');
    delete_transient('wps_ic_local_stats');

    
    delete_option('wps_ic_gen_hp_url');
    delete_option(WPS_IC_GUI);
    delete_option('wps_log_critCombine');

    
    delete_option(WPS_IC_TESTS);
    delete_transient('wpc_test_running');
    delete_transient('wpc_initial_test');
    delete_option(WPS_IC_LITE_GPS);
    delete_option(WPC_WARMUP_LOG_SETTING);
    delete_option('wpc_psi_insights');

    
    $settings = get_option(WPS_IC_MU_SETTINGS);
    $settings['hide_compress'] = 0;
    update_option(WPS_IC_MU_SETTINGS, $settings);

    
    $options = get_option(WPS_IC_OPTIONS);
    $site = site_url();
    $apikey = isset($options['api_key']) ? $options['api_key'] : '';

    unset($options['api_key']);
    $newOptions = $options;
    $newOptions['regExUrl'] = '';
    $newOptions['regexpDirectories'] = '';
    try {
        $cfSettings = get_option(WPS_IC_CF);

        if (!empty($apikey) && !empty($cfSettings)) {
            $zone = $cfSettings['zone'];
            $cfapi = new WPC_CloudflareAPI($cfSettings['token']);
            $cfapi->removeCacheRules($zone);
        }

    
        $uri = WPS_IC_KEYSURL . '?action=disconnect&apikey=' . $apikey . '&site=' . urlencode($site);

    
        if (!empty($apikey)) {
            $get = wpc_tls_request('wp_remote_get', $uri, ['timeout' => 5, 'sslverify' => wpc_service_sslverify(WPS_IC_KEYSURL), 'user-agent' => WPS_IC_API_USERAGENT]);
        }

        deactivate_plugins('wp-compress-image-optimizer/wp-compress.php');
    } finally {
        update_option(WPS_IC_OPTIONS, $newOptions);
    }
}

add_action('do_faviconico', function () {
    if (!apply_filters('wpc_favicon_optimize', true) || headers_sent()) {
        return;
    }
    $icon = function_exists('get_site_icon_url') ? (string) get_site_icon_url(32) : '';
    if ($icon !== '') {
        header('Cache-Control: public, max-age=86400');
        wp_redirect($icon, 301);
        exit;
    }
    $f = ABSPATH . 'wp-includes/images/w-logo-blue-white-bg.png';
    if (@is_file($f)) {
        status_header(200);
        header('Content-Type: image/png');
        header('Content-Length: ' . (string) filesize($f));
        header('Cache-Control: public, max-age=31536000, immutable');
        wpc_send_file($f);
        exit;
    }
    status_header(204);
    header('Cache-Control: public, max-age=86400');
    exit;
}, 1);








add_action('update_option_' . WPS_IC_SETTINGS, function ($old, $new) {
    if (!is_array($old)) $old = [];
    if (!is_array($new)) $new = [];
    foreach (['generate_webp', 'picture_avif', 'wpc_nextgen'] as $k) {
        if ((string) ($old[$k] ?? '') !== (string) ($new[$k] ?? '')) {
            if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                && !wp_next_scheduled('wpc_sitechange_trailing')) {
                wp_schedule_single_event(time() + 8, 'wpc_sitechange_trailing');
            }
            if (wpc_settings_save_active()) {
                wpc_settings_save_queue('breeze');
            } else {
                do_action('breeze_clear_all_cache');
            }
            if (function_exists('error_log')) {
                error_log('[WPC FormatToggle] ' . $k . ' changed — page cache purged (format-fill can scan fresh renders)');
            }
            break;
        }
    }
}, 10, 2);


$wpc_rebake_dropin_excludes = function () {
    $s = function_exists('get_option') ? get_option(WPS_IC_SETTINGS) : [];
    if (empty($s['cache']['advanced']) || $s['cache']['advanced'] != '1') {
        return;
    }


    $wpc_dropin = ABSPATH . 'wp-content/advanced-cache.php';
    if (!file_exists($wpc_dropin)) {
        return;
    }
    $wpc_dropin_head = @file_get_contents($wpc_dropin, false, null, 0, 256);
    if ($wpc_dropin_head === false || strpos($wpc_dropin_head, 'WP_COMPRESS_ADVANCED_CACHE') === false) {
        return;
    }
    if (!class_exists('wps_ic_htaccess')) {
        @(include_once WPS_IC_DIR . 'classes/htaccess.class.php');
    }
    if (class_exists('wps_ic_htaccess')) {
        try {
            $htaccess = new wps_ic_htaccess();
            $htaccess->setAdvancedCache();
        } catch (\Throwable $e) {}
    }
};
add_action('update_option_wpc-excludes', $wpc_rebake_dropin_excludes);
add_action('add_option_wpc-excludes', $wpc_rebake_dropin_excludes);
add_action('update_option_wpc-url-excludes', $wpc_rebake_dropin_excludes);
add_action('add_option_wpc-url-excludes', $wpc_rebake_dropin_excludes);
wpc_exclusion_broad_hooks();


add_filter('wpc_static_serve', function ($v) {
    if ($v) {
        return $v; 
    }
    $s = function_exists('get_option') ? get_option(WPS_IC_SETTINGS) : [];
    return is_array($s) && !empty($s['static-serve']) && $s['static-serve'] == '1';
});
add_action('update_option_' . WPS_IC_SETTINGS, function ($old, $new) {
    if (function_exists('wpc_static_serve_settings_changed')) {
        wpc_static_serve_settings_changed($old, $new);
    }
}, 10, 2);
add_filter('pre_update_option_' . WPS_IC_SETTINGS, function ($new, $old) {
    return function_exists('wpc_static_serve_form_settings') ? wpc_static_serve_form_settings($new, $old) : $new;
}, 10, 2);







function wpc_static_serve_ols_retry($confirmed = false)
{
    if (!(int) get_option('wpc_ss_retry921')) {
        return true;
    }
    if (get_option('wpc_ttfb_ss_optout') || get_option('wpc_static_serve_active') == 1) {
        delete_option('wpc_ss_retry921');
        return true;
    }
    if (!apply_filters('wpc_ss_ols_retry', true)) {
        return true;
    }
    if (!$confirmed && get_transient('wpc_ss_retry_t921')) {
        return true;
    }
    if (wpc_settings_save_request()) {
        wpc_settings_save_queue('static-serve-retry');
        return;
    }
    set_transient('wpc_ss_retry_t921', 1, DAY_IN_SECONDS);
    if (!class_exists('wps_ic_htaccess')) {
        @(include_once WPS_IC_DIR . 'classes/htaccess.class.php');
    }
    if (!class_exists('wps_ic_htaccess')) {
        return false;
    }
    try {
        $htaccess = new wps_ic_htaccess();
        if (method_exists($htaccess, 'isApache')) {
            $htaccess->isApache();
        }
        $result = $htaccess->applyStaticServe();
        if (!empty($result['ok'])) {
            delete_option('wpc_ss_retry921');
            delete_option('wpc_static_serve_failed');
            $settings = get_option(WPS_IC_SETTINGS);
            if (is_array($settings)) {
                $settings['static-serve'] = '1';
                update_option(WPS_IC_SETTINGS, $settings);
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('ss-ols-selfheal-armed', '', '', []);
            }
            return true;
        }
    } catch (\Throwable $e) {}
    return false;
}
add_action('admin_init', 'wpc_static_serve_ols_retry', 35);


add_action('update_option_' . WPS_IC_SETTINGS, function ($old, $new) {
    static $bcReentry = false;
    if ($bcReentry) {
        return;
    }
    $wasOn = is_array($old) && !empty($old['browser-cache-headers']) && $old['browser-cache-headers'] == '1';
    $isOn  = is_array($new) && !empty($new['browser-cache-headers']) && $new['browser-cache-headers'] == '1';
    if ($wasOn === $isOn) {
        return;
    }
    if (!class_exists('wps_ic_htaccess')) {
        @(include_once WPS_IC_DIR . 'classes/htaccess.class.php');
    }
    if (!class_exists('wps_ic_htaccess')) {
        return;
    }
    try {
        $h = new wps_ic_htaccess();
        if ($isOn) {
            $bcReentry = true;
            $h->wpcApplyBrowserCache();
            $bcReentry = false;
        } else {
            $h->wpcRemoveBrowserCache();
        }
    } catch (\Throwable $e) {
        $bcReentry = false;
    }
}, 10, 2);








function wpc_delay_v3_errors_live($log)
{
    $live = [];
    if (!is_array($log)) {
        return $live;
    }
    $oldest = time() - (int) apply_filters('wpc_delay_v3_error_ttl', 14 * DAY_IN_SECONDS);
    $current = defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '';
    foreach ($log as $key => $row) {
        if (!is_array($row) || (int) ($row['t'] ?? 0) < $oldest) {
            continue;
        }
        $built_by = isset($row['v']) ? (string) $row['v'] : '';
        if ($built_by === '' || ($current !== '' && version_compare($built_by, $current, '<'))) {
            continue;
        }
        $live[$key] = $row;
    }
    return $live;
}





function wpc_delay_v3_promoted_names()
{
    if (get_option('wpc_delay_v3_manifest_off')) {
        return [];
    }
    $names = get_option('wpc_delay_v3_promoted', []);
    return is_array($names) ? array_values($names) : [];
}


















function wpc_report_effect_ttl()
{
    return (int) apply_filters('wpc_report_effect_ttl', 7 * DAY_IN_SECONDS);
}

function wpc_report_effects_raw()
{
    $effects = get_option('wpc_report_effects', []);
    return is_array($effects) ? $effects : [];
}

function wpc_report_exclude_target($target)
{
    $target = (string) $target;
    $url = parse_url($target);
    $content_url = function_exists('content_url') ? parse_url(content_url()) : [];
    $content = rtrim((string) ($content_url['path'] ?? ''), '/');
    $path = (string) ($url['path'] ?? '');
    if ($content === '' || strpos($path, $content . '/cache/') !== 0
        || (isset($url['host']) && (strcasecmp($url['host'], $content_url['host'] ?? '') !== 0
            || ($url['port'] ?? null) !== ($content_url['port'] ?? null)))) {
        return $target;
    }
    $includes = function_exists('includes_url') ? rtrim((string) parse_url(includes_url(), PHP_URL_PATH), '/') : '/wp-includes';
    $roots = preg_quote($content, '~') . ($includes !== '' ? '|' . preg_quote($includes, '~') : '');
    $prefix = preg_quote($content, '~') . '/cache/(?:min|minify|combine)';
    if (preg_match('~\A' . $prefix . '(?:/[a-zA-Z0-9_-]+)?((?:' . $roots . ')/(?!cache/)(?:[^/]+/)*[^/]+\.js)\z~', $path, $found)) {
        $original = rawurldecode($found[1]);
        if (strpos($original, '\\') === false && !preg_match('~(?:^|/)\.\.?(?:/|$)~', $original) && stripos($found[1], '%2f') === false) {
            return $found[1];
        }
    }
    return $target;
}

function wpc_report_exclude_values(array $row, $field)
{
    return (array) ($row[$field . 's'] ?? (empty($row[$field]) ? [] : [$row[$field]]));
}

function wpc_report_exclude_count(array $row)
{
    if (isset($row['reports'])) {
        return max(0, (int) $row['reports']);
    }
    return preg_match('/^(\d+) reports? of an error from /', (string) ($row['why'] ?? ''), $match) ? (int) $match[1] : 0;
}

function wpc_report_exclude_merge(array $first, array $second)
{
    $first_at = (int) ($first['at'] ?? 0);
    $second_at = (int) ($second['at'] ?? 0);
    $row = $second_at <= 0 || ($first_at > 0 && $first_at <= $second_at) ? $first : $second;
    $row['seen'] = max((int) ($first['seen'] ?? 0), (int) ($second['seen'] ?? 0));
    $row['reports'] = wpc_report_exclude_count($first) + wpc_report_exclude_count($second);
    foreach (['target', 'path', 'log_key'] as $field) {
        $row[$field . 's'] = array_values(array_unique(array_merge(wpc_report_exclude_values($first, $field), wpc_report_exclude_values($second, $field))));
    }
    return $row;
}

function wpc_report_exclude_held(array $row)
{
    foreach (wpc_report_exclude_values($row, 'target') as $target) {
        if (wpc_report_effect_held('exclude', $target)) {
            return true;
        }
    }
    return false;
}


function wpc_delay_exclude_sig($excludes)
{
    $list = (is_array($excludes) && isset($excludes['delay_js_v3']) && is_array($excludes['delay_js_v3'])) ? array_values($excludes['delay_js_v3']) : [];
    return md5(json_encode($list));
}


function wpc_delay_report_page_key($path)
{
    $path = (string) $path;
    if ($path === '' || strpos($path, '/') !== 0 || !class_exists('wps_ic_url_key')) {
        return '';
    }
    $home = parse_url(home_url());
    if (empty($home['host'])) {
        return '';
    }
    $url = (isset($home['scheme']) ? $home['scheme'] : 'https') . '://' . $home['host']
        . (isset($home['port']) ? ':' . (int) $home['port'] : '') . $path;
    return (string) (new wps_ic_url_key())->setup($url);
}


function wpc_delay_report_purge_page($path, $context)
{
    try {
        if (class_exists('wps_ic_cache_integrations') && method_exists('wps_ic_cache_integrations', 'purgeUrlHtml')) {
            $key = wpc_delay_report_page_key($path);
            if ($key !== '') {
                wps_ic_cache_integrations::purgeUrlHtml($key, '', ['context' => $context]);
            }
        }
    } catch (\Throwable $e) {
    }
}










function wpc_delay_report_row_keep(array $entry)
{
    $file = (string) ($entry['f'] ?? '');
    if (!class_exists('wps_ic_js_delay_v3')) {
        return ['targets' => [basename((string) parse_url($file, PHP_URL_PATH))], 'as' => '', 'missing' => null];
    }
    $targets = [wps_ic_js_delay_v3::wpc_script_exclude_pattern_for_url($file)];
    $as = '';
    $missing = wps_ic_js_delay_v3::wpc_missing_symbol((string) ($entry['m'] ?? ''));
    if ($missing !== null) {
        $keep = wps_ic_js_delay_v3::wpc_missing_symbol_keep($missing, $file);
        $targets = $keep['patterns'];
        $as = $keep['as'];
    }
    if (!empty($entry['gone']) && is_array($entry['gone'])) {
        $targets = array_values(array_diff($targets, array_map('strval', $entry['gone'])));
    }
    return ['targets' => $targets, 'as' => $as, 'missing' => $missing];
}








function wpc_delay_report_rows_forget(array $targets, array $errorKeys = [])
{
    $errors = get_option('wpc_delay_v3_errors', []);
    if (!is_array($errors) || ($targets === [] && $errorKeys === [])) {
        return;
    }
    $set = array_fill_keys(array_map('wpc_report_exclude_target', $targets), true);
    $changed = false;
    foreach ($errors as $rowKey => $errorRow) {
        $named = $errorKeys !== [] && in_array((string) $rowKey, $errorKeys, true);
        $rowTargets = (is_array($errorRow) && !empty($errorRow['f'])) ? wpc_delay_report_row_keep($errorRow)['targets'] : [];
        $hit = array_values(array_filter($rowTargets, function ($target) use ($set) {
            return isset($set[wpc_report_exclude_target($target)]) || isset($set[basename((string) $target)]);
        }));
        if ($hit === [] && !$named) {
            continue;
        }
        $rest = array_values(array_diff($rowTargets, $hit));
        if ($hit === [] || $rest === []) {
            unset($errors[$rowKey]);
        } else {
            $errors[$rowKey]['gone'] = array_slice(array_values(array_unique(array_merge(array_map('strval', (array) ($errorRow['gone'] ?? [])), $hit))), 0, 8);
        }
        $changed = true;
    }
    if ($changed) {
        update_option('wpc_delay_v3_errors', $errors, false);
    }
}








function wpc_delay_autotune_slots_release()
{
    $tuned = get_option('wpc_delay_v3_autotuned', []);
    if (!is_array($tuned) || $tuned === []) {
        return 0;
    }
    $ex = wpc_delay_excludes_fold(get_option('wpc-excludes', []));
    $listed = (is_array($ex) && isset($ex['delay_js_v3']) && is_array($ex['delay_js_v3'])) ? array_map('strval', $ex['delay_js_v3']) : [];
    $freed = [];
    foreach ($tuned as $target => $at) {
        if (!in_array((string) $target, $listed, true)) {
            $freed[] = (string) $target;
        }
    }
    if ($freed === []) {
        return 0;
    }
    $named = [];
    foreach (wpc_report_effects_raw() as $row) {
        if (is_array($row) && ($row['kind'] ?? '') === 'exclude' && array_intersect(wpc_report_exclude_values($row, 'target'), $freed)) {
            $named = array_merge($named, wpc_report_exclude_values($row, 'log_key'));
        }
    }
    wpc_delay_report_rows_forget($freed, $named);
    foreach ($freed as $target) {
        unset($tuned[$target]);
    }
    update_option('wpc_delay_v3_autotuned', $tuned, false);
    return count($freed);
}







function wpc_report_effect_superseded(array $row)
{
    if (($row['kind'] ?? '') !== 'manifest' || !class_exists('wps_ic_js_delay_v3') || wpc_report_effect_held('manifest')) {
        return false;
    }
    try {
        $key = wpc_delay_report_page_key($row['path'] ?? '');
        return $key !== '' && wps_ic_js_delay_v3::wpc_measured_delay_newer_than((int) ($row['at'] ?? 0), $key);
    } catch (\Throwable $e) {
        return false;
    }
}


function wpc_report_effect_note($key, array $effect)
{
    $key = (string) $key;
    $why = (string) ($effect['why'] ?? '');
    $effects = wpc_report_effects_raw();
    $effect['kind'] = (string) strtok($key, ':');
    $effect['at'] = time();
    $effect['seen'] = time();
    if ($effect['kind'] === 'exclude') {
        $before = isset($effect['sig_before']) ? (string) $effect['sig_before'] : '';
        unset($effect['sig_before']);
        $key = 'exclude:' . wpc_report_exclude_target($effect['target']);
        foreach ($effects as $other => $row) {
            if (!is_array($row) || ($row['kind'] ?? '') !== 'exclude' || ($row['sig'] ?? '') !== $before) {
                continue;
            }
            $row['sig'] = $effect['sig'];
            if ('exclude:' . wpc_report_exclude_target($row['target'] ?? '') === $key) {
                $effect = wpc_report_exclude_merge($row, $effect);
                unset($effects[$other]);
            } else {
                $effects[$other] = $row;
            }
        }
    }
    $effects[$key] = $effect;
    update_option('wpc_report_effects', $effects, false);
    if (function_exists('wpc_cache_first_log')) {
        wpc_cache_first_log('report-effect-written', '', '', ['kind' => $effect['kind'], 'why' => substr($why, 0, 120)]);
    }
}


function wpc_report_effect_renew($key)
{
    $key = (string) $key;
    $effects = wpc_report_effects_raw();
    if (!isset($effects[$key]) || !is_array($effects[$key]) || time() - (int) ($effects[$key]['seen'] ?? 0) < HOUR_IN_SECONDS) {
        return;
    }
    $effects[$key]['seen'] = time();
    update_option('wpc_report_effects', $effects, false);
}








function wpc_report_effects_live()
{
    $effects = wpc_report_effects_raw();
    $live = [];
    $excludes = null;
    $signature = '';
    foreach ($effects as $key => $row) {
        if (!is_array($row)) {
            continue;
        }
        $kind = (string) ($row['kind'] ?? '');
        if ($kind === 'aggr') {
            $on = (int) get_option('wpc_delay_aggr_off', 0) > 0;
        } elseif ($kind === 'manifest') {
            $on = (int) get_option('wpc_delay_v3_manifest_off', 0) > 0 && !wpc_report_effect_superseded($row);
        } elseif ($kind === 'exclude') {
            if ($excludes === null) {
                $ex = wpc_delay_excludes_fold(get_option('wpc-excludes', []));
                $excludes = is_array($ex) && is_array($ex['delay_js_v3'] ?? null) ? $ex['delay_js_v3'] : [];
                $signature = wpc_delay_exclude_sig($ex);
            }
            $targets = wpc_report_exclude_values($row, 'target');
            $on = $targets !== [] && $signature === ($row['sig'] ?? '') && !array_diff($targets, $excludes);
            if ($on) {
                $groups = [];
                foreach ($targets as $target) {
                    $groups['exclude:' . wpc_report_exclude_target($target)][] = $target;
                }
                foreach ($groups as $key => $aliases) {
                    $effect = $row;
                    if (count($groups) > 1) {
                        $effect['target'] = $aliases[0];
                        $effect['targets'] = $aliases;
                        $effect['log_keys'] = [];
                        $effect['reports'] = 0;
                    }
                    $live[$key] = isset($live[$key]) ? wpc_report_exclude_merge($live[$key], $effect) : $effect;
                }
                continue;
            }
            foreach ($targets as $target) {
                wpc_report_effect_release('exclude', $target);
            }
        } elseif ($kind === 'devmix') {
            $on = function_exists('wpc_device_mix_held') && wpc_device_mix_held();
        } else {
            $on = false;
        }
        if ($on) {
            $live[$key] = $row;
        } else {
            wpc_report_effect_release($kind, (string) substr((string) $key, strlen($kind) + 1));
        }
    }
    wpc_delay_autotune_slots_release();
    if ($live !== $effects) {
        update_option('wpc_report_effects', $live, false);
    }
    return $live;
}










function wpc_report_effect_revert($key, $reason)
{
    $key = (string) $key;
    if (strpos($key, 'exclude:') === 0) {
        $key = 'exclude:' . wpc_report_exclude_target(substr($key, 8));
    }
    $release = function () use ($key, $reason) {
        if ($reason === 'undone') {
            $kindOfKey = (string) strtok($key, ':');
            wpc_report_effect_release($kindOfKey, (string) substr($key, strlen($kindOfKey) + 1));
        }
    };
    if (strpos($key, 'presc:') === 0) {
        $id = substr($key, 6);
        $rows = function_exists('wpc_presc_notuniq_rows') ? wpc_presc_notuniq_rows() : [];
        if (!isset($rows[$id])) {
            return false;
        }
        wpc_presc_notuniq_clear([$id]);
        $release();
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('report-effect-reverted', '', '', ['kind' => 'presc', 'reason' => $reason, 'n' => 1]);
        }
        return true;
    }
    $effects = wpc_report_effects_raw();
    if (!isset($effects[$key]) || !is_array($effects[$key])) {
        $release();
        return false;
    }
    $row = $effects[$key];
    $kind = (string) ($row['kind'] ?? '');
    if ($kind === 'aggr') {
        if ($reason === 'expired') {
            if (!function_exists('wpc_delay_aggr_rearm')) {
                return false;
            }
            wpc_delay_aggr_rearm();
            if ((int) get_option('wpc_delay_aggr_off', 0) > 0) {
                return false;
            }
        } else {
            delete_option('wpc_delay_aggr_off');
            delete_option('wpc_delay_v3_bootfails');
            update_option('wpc_delay_aggr_fails', (int) ($row['fails_before'] ?? 0), false);
        }
        foreach ((array) ($row['paths'] ?? []) as $path) {
            wpc_delay_report_purge_page($path, 'aggr-' . $reason);
        }
    } elseif ($kind === 'manifest') {
        if (!wpc_report_effect_superseded($row)) {
            delete_option('wpc_delay_v3_manifest_off');
            if (!get_option('wpc_delay_v3_promoted') && !empty($row['promoted'])) {
                update_option('wpc_delay_v3_promoted', $row['promoted'], false);
            }
            wpc_delay_report_purge_page($row['path'] ?? '', 'manifest-' . $reason);
        }
    } elseif ($kind === 'exclude') {
        if ($reason === 'expired' && wpc_report_exclude_held($row)) {
            return false;
        }
        $ex = wpc_delay_excludes_fold(get_option('wpc-excludes', []));
        $targets = wpc_report_exclude_values($row, 'target');
        $old = wpc_delay_exclude_sig($ex);
        if (is_array($ex) && isset($ex['delay_js_v3']) && is_array($ex['delay_js_v3']) && $old === ($row['sig'] ?? '')) {
            foreach ($targets as $target) {
                $at = array_search($target, $ex['delay_js_v3'], true);
                if ($at !== false) {
                    array_splice($ex['delay_js_v3'], $at, 1);
                }
            }
            update_option('wpc-excludes', $ex);
            $new = wpc_delay_exclude_sig($ex);
            foreach ($effects as $other => $otherRow) {
                if ($other !== $key && is_array($otherRow) && ($otherRow['kind'] ?? '') === 'exclude' && ($otherRow['sig'] ?? '') === $old) {
                    $effects[$other]['sig'] = $new;
                }
            }
            wpc_delay_report_rows_forget($targets, wpc_report_exclude_values($row, 'log_key'));
            $tuned = get_option('wpc_delay_v3_autotuned', []);
            if (is_array($tuned) && ($remaining = array_diff_key($tuned, array_fill_keys($targets, true))) !== $tuned) {
                update_option('wpc_delay_v3_autotuned', $remaining, false);
            }
            foreach (wpc_report_exclude_values($row, 'path') as $path) {
                wpc_delay_report_purge_page($path, 'autotune-' . $reason);
            }
        }
        if ($reason === 'undone') {
            foreach ($targets as $target) {
                wpc_report_effect_release('exclude', $target);
            }
        }
    } elseif ($kind === 'devmix') {
        delete_option('wpc_device_mix');
        if (class_exists('wps_ic_cache')) {
            wps_ic_cache::removeHtmlCacheFiles('all', '', '', 'soft');
        }
    } else {
        return false;
    }
    unset($effects[$key]);
    update_option('wpc_report_effects', $effects, false);
    $release();
    if (function_exists('wpc_cache_first_log')) {
        wpc_cache_first_log('report-effect-reverted', '', '', ['kind' => $kind, 'reason' => $reason]);
    }
    return true;
}


function wpc_report_effect_lapse_kinds()
{
    return array_values(array_filter((array) apply_filters('wpc_report_effect_lapse_kinds', ['aggr']), 'is_string'));
}





function wpc_report_effect_renew_for_error($log_key, $file)
{
    $script = basename((string) parse_url((string) $file, PHP_URL_PATH));
    foreach (wpc_report_effects_raw() as $key => $row) {
        if (!is_array($row)) {
            continue;
        }
        $kind = (string) ($row['kind'] ?? '');
        if (($kind === 'exclude' && in_array((string) $log_key, wpc_report_exclude_values($row, 'log_key'), true))
            || ($kind === 'manifest' && $script !== '' && (string) ($row['script'] ?? '') === $script)) {
            wpc_report_effect_renew($key);
        }
    }
}


function wpc_report_effects_sweep()
{
    $reverted = 0;
    $oldest = time() - wpc_report_effect_ttl();
    $lapse = wpc_report_effect_lapse_kinds();
    foreach (wpc_report_effects_live() as $key => $row) {
        if (in_array((string) ($row['kind'] ?? ''), $lapse, true) && (int) ($row['seen'] ?? 0) < $oldest && wpc_report_effect_revert($key, 'expired')) {
            $reverted++;
        }
    }
    if (function_exists('wpc_presc_notuniq_sweep')) {
        $reverted += wpc_presc_notuniq_sweep();
    }
    return $reverted;
}


function wpc_report_effect_undo_request(array $request)
{
    $effect = (isset($request['effect']) && is_string($request['effect'])) ? $request['effect'] : '';
    if ($effect === '' || !function_exists('current_user_can') || !current_user_can('manage_options')
        || (defined('WPS_IC_AGENCY') && WPS_IC_AGENCY)
        || empty($request['_wpnonce']) || !is_string($request['_wpnonce'])
        || !wp_verify_nonce($request['_wpnonce'], 'wpc_report_effect_undo_' . md5($effect))) {
        return 'refused';
    }
    wpc_report_effects_live();
    $undone = function_exists('wpc_purge_as_human_save')
        ? wpc_purge_as_human_save('effect-undo', function () use ($effect) { return wpc_report_effect_revert($effect, 'undone'); })
        : wpc_report_effect_revert($effect, 'undone');
    return $undone ? 'undone' : 'gone';
}








function wpc_delay_report_unweighted(array $data)
{
    if (function_exists('wpc_ua_is_robot') && wpc_ua_is_robot()) {
        return 'robot';
    }
    if (function_exists('wpc_policy_cohort') && wpc_policy_cohort('delay_trusted')) {
        if ((int) ($data['h'] ?? 0) !== 1 || !isset($data['r']) || !is_string($data['r']) || !preg_match('/^[a-f0-9]{12}$/', $data['r'])) {
            return 'no-input';
        }
        if (function_exists('wpc_delay_render_id_valid') && !wpc_delay_render_id_valid($data['r'], isset($data['u']) && is_string($data['u']) ? $data['u'] : '')) {
            return 'bad-render';
        }
        if (!empty($data['wd'])) {
            return 'webdriver';
        }
    }
    return '';
}


function wpc_delay_report_unweighted_note($why, $path)
{
    $key = 'wpc_delay_unw_' . preg_replace('/[^a-z-]/', '', (string) $why);
    if (get_transient($key)) {
        return;
    }
    set_transient($key, 1, HOUR_IN_SECONDS);
    if (function_exists('wpc_cache_first_log')) {
        wpc_cache_first_log('delay-report-unweighted', '', (string) $path, ['why' => (string) $why]);
    }
}

function wpc_delay_report_capable()
{
    return function_exists('is_user_logged_in') && is_user_logged_in()
        && function_exists('current_user_can') && current_user_can('manage_wpc_settings');
}

function wpc_delay_report_trusted(array $data)
{
    if (!wpc_delay_report_capable() || !function_exists('wp_verify_nonce')) {
        return false;
    }
    $nonce = isset($data['rn']) && is_string($data['rn']) ? $data['rn'] : '';
    return $nonce !== '' && (bool) wp_verify_nonce($nonce, 'wpc_delay_report');
}

function wpc_delay_report_nonce()
{
    if (!wpc_delay_report_capable() || !function_exists('wp_create_nonce')) {
        return '';
    }
    $settings = defined('WPS_IC_SETTINGS') && function_exists('get_option') ? get_option(WPS_IC_SETTINGS) : [];
    if (is_array($settings) && isset($settings['cache']['cache-logged-in']) && (string) $settings['cache']['cache-logged-in'] === '1') {
        return '';
    }
    return (string) wp_create_nonce('wpc_delay_report');
}

function wpc_report_proposal_rows(&$aliases = null)
{
    $stored = get_option('wpc_report_proposals', []);
    $aliases = [];
    $rows = [];
    foreach (is_array($stored) ? $stored : [] as $key => $row) {
        if (is_array($row) && ($row['kind'] ?? '') === 'exclude' && is_string($row['effect']['target'] ?? null)) {
            $row['effect']['target'] = wpc_report_exclude_target($row['effect']['target']);
            $canonical = wpc_report_proposal_key('exclude', $row['effect']);
            if ($key !== $canonical) {
                $aliases[$key] = $canonical;
            }
            $key = $canonical;
            if (isset($rows[$key])) {
                $prior = $rows[$key];
                $owner = !empty($row['o']);
                $prior_owner = !empty($prior['o']);
                if (($prior_owner && !$owner) || ($prior_owner === $owner && (int) ($prior['t'] ?? 0) > (int) ($row['t'] ?? 0))) {
                    continue;
                }
            }
        }
        $rows[$key] = $row;
    }
    return $rows;
}

function wpc_report_proposal_key($kind, array $effect)
{
    if ($kind === 'presc') {
        return 'presc:' . substr((string) ($effect['id'] ?? ''), 0, 40);
    }
    return $kind === 'exclude' ? 'exclude:' . (string) ($effect['target'] ?? '') : (string) $kind;
}

function wpc_report_proposal_record($kind, array $effect, $trusted = false)
{
    if (!in_array($kind, ['aggr', 'manifest', 'exclude', 'presc'], true)) {
        return;
    }
    if ($kind === 'exclude') {
        $effect['target'] = wpc_report_exclude_target($effect['target'] ?? '');
    }
    $trusted = (bool) $trusted;
    $key = wpc_report_proposal_key($kind, $effect);
    $rows = wpc_report_proposal_rows();
    if (isset($rows[$key]) && is_array($rows[$key])) {
        $heldByTrusted = !empty($rows[$key]['o']);
        if ($heldByTrusted && !$trusted) {
            return;
        }
        if ($heldByTrusted === $trusted && time() - (int) ($rows[$key]['t'] ?? 0) < HOUR_IN_SECONDS) {
            return;
        }
    }
    $clean = [];
    foreach ($effect as $field => $value) {
        if (is_array($value)) {
            $clean[$field] = array_slice(array_map(function ($item) { return substr((string) $item, 0, 120); }, array_values(array_filter($value, 'is_scalar'))), 0, 3);
        } elseif ($kind === 'exclude' && $field === 'target') {
            $clean[$field] = $value;
        } elseif (is_scalar($value)) {
            $clean[$field] = substr((string) $value, 0, 200);
        }
    }
    unset($rows[$key]);
    $rows[$key] = ['kind' => $kind, 'why' => substr((string) ($effect['why'] ?? ''), 0, 200), 't' => time(), 'o' => $trusted ? 1 : 0, 'effect' => $clean];
    $order = array_flip(array_keys($rows));
    uksort($rows, function ($a, $b) use ($rows, $order) {
        return ((int) ($rows[$a]['t'] ?? 0) <=> (int) ($rows[$b]['t'] ?? 0)) ?: ($order[$a] <=> $order[$b]);
    });
    $evict = function (array $rows, $onlyKind) use ($key, $trusted) {
        $oldestUntrusted = null;
        $oldestOther = null;
        foreach ($rows as $rowKey => $row) {
            if (!is_array($row) || ($onlyKind !== null && ($row['kind'] ?? '') !== $onlyKind)) {
                continue;
            }
            if (empty($row['o']) && $oldestUntrusted === null) {
                $oldestUntrusted = $rowKey;
            }
            if ($rowKey !== $key && $oldestOther === null) {
                $oldestOther = $rowKey;
            }
        }
        return $oldestUntrusted !== null ? $oldestUntrusted : ($trusted ? $oldestOther : $key);
    };
    $kindRows = function (array $rows) use ($kind) {
        return count(array_filter($rows, function ($row) use ($kind) { return is_array($row) && ($row['kind'] ?? '') === $kind; }));
    };
    while ($kindRows($rows) > 8) {
        $victim = $evict($rows, $kind);
        if ($victim === null) {
            break;
        }
        unset($rows[$victim]);
    }
    while (count($rows) > 20) {
        $victim = $evict($rows, null);
        if ($victim === null) {
            break;
        }
        unset($rows[$victim]);
    }
    update_option('wpc_report_proposals', $rows, false);
    if (isset($rows[$key]) && function_exists('wpc_cache_first_log')) {
        wpc_cache_first_log('report-effect-proposed', '', '', ['kind' => $kind, 'why' => substr((string) ($effect['why'] ?? ''), 0, 120)]);
    }
}

function wpc_report_proposal_remove($key)
{
    $key = (string) $key;
    $rows = wpc_report_proposal_rows();
    if (!isset($rows[$key])) {
        return false;
    }
    unset($rows[$key]);
    update_option('wpc_report_proposals', $rows, false);
    return true;
}

function wpc_report_effect_apply($kind, array $effect)
{
    if ($kind === 'aggr') {
        if (get_option('wpc_delay_aggr_off')) {
            return false;
        }
        $paths = array_values(array_filter((array) ($effect['paths'] ?? []), 'is_string'));
        $demotions = (int) get_option('wpc_delay_aggr_fails', 0);
        update_option('wpc_delay_aggr_off', time(), false);
        update_option('wpc_delay_aggr_fails', $demotions + 1, false);
        wpc_report_effect_note('aggr', [
            'why' => 'boot-failure reports from three pages within 24 hours: delayed scripts did not finish booting',
            'paths' => $paths, 'fails_before' => $demotions,
        ]);
        foreach ($paths as $path) {
            wpc_delay_report_purge_page($path, 'aggr-demote');
        }
        delete_option('wpc_delay_v3_bootfails');
        wpc_report_proposal_remove('aggr');
        return true;
    }
    if ($kind === 'manifest') {
        $script = (string) ($effect['script'] ?? '');
        if ($script === '' || !in_array($script, wpc_delay_v3_promoted_names(), true)) {
            return false;
        }
        $path = (string) ($effect['path'] ?? '');
        $prior = get_option('wpc_delay_v3_promoted', false);
        update_option('wpc_delay_v3_manifest_off', time(), false);
        if (class_exists('wps_ic_js_delay_v3')) {
            wps_ic_js_delay_v3::wpc_promotion_clear();
        } else {
            delete_option('wpc_delay_v3_promoted');
        }
        $log = wpc_delay_v3_errors_live(get_option('wpc_delay_v3_errors', []));
        foreach ($log as $rowKey => $row) {
            if (basename((string) parse_url((string) ($row['f'] ?? ''), PHP_URL_PATH)) === $script) {
                unset($log[$rowKey]);
            }
        }
        update_option('wpc_delay_v3_errors', array_slice($log, -30, null, true), false);
        set_transient('wpc_delay_v3_manifest_notice', $script, WEEK_IN_SECONDS);
        wpc_delay_report_purge_page($path, 'delay-manifest-off');
        wpc_report_effect_note('manifest', [
            'why' => (string) ($effect['why'] ?? ''),
            'script' => $script, 'promoted' => $prior, 'path' => $path,
        ]);
        wpc_report_proposal_remove('manifest');
        return true;
    }
    if ($kind === 'exclude') {
        $target = wpc_report_exclude_target($effect['target'] ?? '');
        $tuned = get_option('wpc_delay_v3_autotuned', []);
        if (!is_array($tuned)) {
            $tuned = [];
        }
        if ($target === '' || count($tuned) >= 5) {
            return false;
        }
        $ex = get_option('wpc-excludes', []);
        if (!is_array($ex)) {
            $ex = [];
        }
        $ex = wpc_delay_excludes_fold($ex);
        if (empty($ex['delay_js_v3']) || !is_array($ex['delay_js_v3'])) {
            $ex['delay_js_v3'] = [];
        }
        if (in_array($target, $ex['delay_js_v3'], true)) {
            return false;
        }
        $path = (string) ($effect['path'] ?? '');
        $sig_before = wpc_delay_exclude_sig($ex);
        $ex['delay_js_v3'][] = $target;
        update_option('wpc-excludes', $ex);
        set_transient('wpc_delay_v3_autotune_notice', $target, WEEK_IN_SECONDS);
        wpc_delay_report_purge_page($path, 'delay-autotune');
        wpc_report_effect_note('exclude:' . $target, [
            'why' => (string) ($effect['why'] ?? ''),
            'target' => $target, 'path' => $path, 'sig_before' => $sig_before, 'sig' => wpc_delay_exclude_sig($ex),
            'log_key' => (string) ($effect['log_key'] ?? ''), 'reports' => wpc_report_exclude_count($effect),
        ]);
        $tuned[$target] = time();
        update_option('wpc_delay_v3_autotuned', $tuned, false);
        wpc_report_proposal_remove(wpc_report_proposal_key('exclude', ['target' => $target]));
        return true;
    }
    if ($kind === 'presc') {
        $id = strtolower((string) ($effect['id'] ?? ''));
        $av = strtolower((string) ($effect['av'] ?? ''));
        $key = (string) ($effect['k'] ?? '');
        if (!function_exists('wpc_presc_seen_valid') || !function_exists('wpc_presc_seen_apply') || !preg_match('/^[a-f0-9]{6,40}$/', $id)
            || !preg_match('/^[a-f0-9]{6,32}$/', $av) || !wpc_presc_seen_valid($key, $av, [$id])) {
            return false;
        }
        wpc_presc_seen_apply([$id => $av]);
        wpc_report_proposal_remove('presc:' . substr($id, 0, 40));
        return true;
    }
    return false;
}

function wpc_report_proposal_request(array $request, $verb)
{
    $key = (isset($request['proposal']) && is_string($request['proposal'])) ? $request['proposal'] : '';
    if ($key === '' || !in_array($verb, ['apply', 'dismiss'], true) || !function_exists('current_user_can') || !current_user_can('manage_options')
        || (defined('WPS_IC_AGENCY') && WPS_IC_AGENCY)
        || empty($request['_wpnonce']) || !is_string($request['_wpnonce'])
        || !wp_verify_nonce($request['_wpnonce'], 'wpc_report_effect_' . $verb . '_' . md5($key))) {
        return 'refused';
    }
    $rows = wpc_report_proposal_rows($aliases);
    $key = $aliases[$key] ?? $key;
    if (!isset($rows[$key]) || !is_array($rows[$key])) {
        return 'gone';
    }
    if ($verb === 'dismiss') {
        wpc_report_proposal_remove($key);
        return 'dismissed';
    }
    $kind = (string) ($rows[$key]['kind'] ?? '');
    $effect = (array) ($rows[$key]['effect'] ?? []);
    $applied = wpc_report_effect_apply($kind, $effect);
    wpc_report_proposal_remove($key);
    if ($applied) {
        $target = $kind === 'exclude' ? (string) ($effect['target'] ?? '') : (string) substr($key, strlen($kind) + 1);
        wpc_report_effect_hold($kind, $target);
    }
    return $applied ? 'applied' : 'gone';
}


function wpc_delay_v3_report_handler()
{
    
    
    
    $refuse = function ($why, $path = '', $status = null) {
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('delay-report-refused', '', (string) $path, ['why' => $why]);
        }
        wp_send_json_error($why, $status);
    };

    
    
    $wpc_src = !empty($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : (!empty($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '');
    $wpc_sh  = strtolower((string) parse_url(home_url(), PHP_URL_HOST));
    $wpc_oh  = strtolower((string) parse_url($wpc_src, PHP_URL_HOST));
    $wpc_strip = function ($h) { return strpos($h, 'www.') === 0 ? substr($h, 4) : $h; };
    if ($wpc_oh === '' || $wpc_strip($wpc_oh) !== $wpc_strip($wpc_sh)) {
        $refuse('bad-origin');
    }
    
    
    
    $raw = wp_unslash(wpc_post_string('payload') !== '' ? wpc_post_string('payload') : wpc_get_string('payload'));
    if ($raw === '' || strlen($raw) > 2048) {
        $refuse('bad-payload');
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        $refuse('bad-payload');
    }

    
    
    
    
    
    
    
    
    
    $wpc_report_path = isset($data['u']) && is_string($data['u']) ? $data['u'] : '';
    $wpc_report_path_logged = sanitize_text_field(substr($wpc_report_path, 0, 120));
    if (!(defined('WPC_DELAY_REPORT_STAMP_OFF') && WPC_DELAY_REPORT_STAMP_OFF)) {
        $wpc_stamp = isset($data['s']) && is_string($data['s']) ? $data['s'] : '';
        if ($wpc_report_path === '' || $wpc_stamp === '' || !function_exists('wpc_delay_report_stamp_ok')
            || !wpc_delay_report_stamp_ok($wpc_report_path, $wpc_stamp)) {
            $refuse('bad-stamp', $wpc_report_path_logged, 403);
        }
    }

    $wpc_trusted = wpc_delay_report_trusted($data);

    $wpc_text = function ($value, $limit) {
        return is_string($value) ? sanitize_text_field(substr($value, 0, $limit)) : '';
    };
    $wpc_int = function ($value) {
        return (is_int($value) || (is_string($value) && is_numeric($value))) ? (int) $value : null;
    };
    $wpc_flag = $wpc_int($data['b'] ?? null);
    $boot_failed = $wpc_flag === 0;
    $boot_retracted = $wpc_flag === 1;
    $lcp_mismatch = !empty($data['lcpmx']);
    $lcp_confirmed = !empty($data['lcpok']);
    $lcp_trace = !empty($data['lcptrace']);
    
    
    
    
    $wpc_duration = $wpc_int($data['d'] ?? null);
    $has_duration = $wpc_duration !== null && $wpc_duration > 0 && $wpc_duration < 60000;
    $wpc_has_errors = !empty($data['e']) && is_array($data['e']);
    $wpc_task = $wpc_int($data['tk'] ?? null);
    $has_task = $wpc_task !== null && $wpc_task >= 1 && $wpc_task <= 10000;
    if (!$wpc_has_errors && !$boot_failed && !$boot_retracted && !$lcp_mismatch && !$lcp_confirmed && !$lcp_trace && !$has_duration && !$has_task) {
        $refuse('bad-payload', $wpc_report_path_logged);
    }
    $wpc_clean = !$wpc_has_errors && !$boot_failed && !$boot_retracted && !$lcp_mismatch && !$lcp_confirmed && !$lcp_trace;
    $wpc_tk_only = $has_task && !$has_duration && $wpc_clean;
    $wpc_completion = $has_duration && $wpc_clean;
    $wpc_tk_mobile = function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile();
    $wpc_tk_on = $has_task && class_exists('wps_ic_plan_envelope') && wps_ic_plan_envelope::loaderTimingOnFor($wpc_report_path, $wpc_tk_mobile);
    if ($wpc_tk_only && !$wpc_tk_on) {
        if (!get_transient('wpc_delay_report_tk_refused_logged')) {
            set_transient('wpc_delay_report_tk_refused_logged', 1, HOUR_IN_SECONDS);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('delay-report-tk-refused', '', $wpc_report_path_logged, ['why' => 'tk-off']);
            }
        }
        wp_send_json_error('tk-off');
    }
    $wpc_budget = $wpc_tk_only ? 'wpc_delay_v3_report_rate_tk' : ($wpc_completion ? 'wpc_delay_v3_report_rate_done' : 'wpc_delay_v3_report_rate');
    $rate = (int) get_transient($wpc_budget);
    if ($rate > ($wpc_tk_only ? 60 : 200)) {
        if ($wpc_tk_only) {
            wp_send_json_error('rate', 429);
        }
        $refuse('rate', $wpc_report_path_logged, 429);
    }
    set_transient($wpc_budget, $rate + 1, HOUR_IN_SECONDS);
    if ($wpc_tk_on && empty($data['wd']) && function_exists('wpc_delay_report_page_key')) {
        wps_ic_plan_envelope::recordLoaderTask(wpc_delay_report_page_key($wpc_report_path), $wpc_task, $wpc_tk_mobile, $wpc_report_path);
    }
    if (!$wpc_completion && !$wpc_tk_only && $wpc_trusted) {
        wpc_report_effects_sweep();
    }
    
    
    
    if (!$wpc_tk_only && $rate % 20 === 0 && function_exists('wpc_cache_first_log')) {
        $wpc_branch = $boot_failed ? 'bootfail' : ($boot_retracted ? 'bootretr'
            : (($lcp_trace || $lcp_confirmed || $lcp_mismatch) ? 'lcp' : ($wpc_has_errors ? 'errors' : 'stats')));
        wpc_cache_first_log('delay-report-rx', '', $wpc_report_path_logged, ['why' => $wpc_branch]);
    }
    if (!isset($data['e']) || !is_array($data['e'])) {
        $data['e'] = [];
    }
    $wpc_unweighted = ($wpc_has_errors || $boot_failed || $boot_retracted) ? wpc_delay_report_unweighted($data) : '';
    if ($wpc_unweighted !== '') {
        wpc_delay_report_unweighted_note($wpc_unweighted, $wpc_report_path_logged);
    }
    
    
    
    
    
    
    
    
    if (($boot_failed || $boot_retracted) && $wpc_unweighted === '') {
        $boot_fails = get_option('wpc_delay_v3_bootfails', []);
        if (!is_array($boot_fails) || (isset($boot_fails['t']) && time() - (int) $boot_fails['t'] > DAY_IN_SECONDS)) {
            $boot_fails = [];
        }
        if (empty($boot_fails)) {
            $boot_fails = ['t' => time(), 'u' => [], 'p' => []];
        }
        foreach (['p', 'k', 'pk'] as $wpc_tally_field) {
            if (!isset($boot_fails[$wpc_tally_field]) || !is_array($boot_fails[$wpc_tally_field])) {
                $boot_fails[$wpc_tally_field] = [];
            }
        }
        $boot_path = $wpc_text($data['u'] ?? '', 120);
        $boot_path_hash = substr(md5($boot_path), 0, 8);
        if ($boot_retracted) {
            $strike_index = array_search($boot_path_hash, (array) $boot_fails['u'], true);
            $strike_voided = false;
            if ($strike_index !== false) {
                array_splice($boot_fails['u'], (int) $strike_index, 1);
                unset($boot_fails['p'][$boot_path_hash]);
                $strike_voided = true;
            }
            $trusted_index = $wpc_trusted ? array_search($boot_path_hash, $boot_fails['k'], true) : false;
            if ($trusted_index !== false) {
                array_splice($boot_fails['k'], (int) $trusted_index, 1);
                unset($boot_fails['pk'][$boot_path_hash]);
                $strike_voided = true;
            }
            if ($strike_voided) {
                update_option('wpc_delay_v3_bootfails', $boot_fails, false);
                
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('delay-bootfail-retracted', '', $wpc_report_path_logged, ['strikes' => count((array) $boot_fails['u'])]);
                }
            }
        } else {
            $strike_added = false;
            if (count((array) $boot_fails['u']) < 10 && !in_array($boot_path_hash, (array) $boot_fails['u'], true)) {
                $boot_fails['u'][] = $boot_path_hash;
                if (count($boot_fails['p']) < 3 && $boot_path !== '' && strpos($boot_path, '/') === 0) {
                    $boot_fails['p'][$boot_path_hash] = $boot_path;
                }
                $strike_added = true;
            }
            if ($wpc_trusted && count($boot_fails['k']) < 10 && !in_array($boot_path_hash, $boot_fails['k'], true)) {
                $boot_fails['k'][] = $boot_path_hash;
                if (count($boot_fails['pk']) < 3 && $boot_path !== '' && strpos($boot_path, '/') === 0) {
                    $boot_fails['pk'][$boot_path_hash] = $boot_path;
                }
                $strike_added = true;
            }
            if ($strike_added) {
                update_option('wpc_delay_v3_bootfails', $boot_fails, false);
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('delay-bootfail-strike', '', $wpc_report_path_logged, ['strikes' => count((array) $boot_fails['u'])]);
                }
            }
        }
        $boot_struck = count(array_unique(array_merge((array) $boot_fails['u'], $boot_fails['k'])));
        $boot_struck_trusted = count($boot_fails['k']);
        if ($boot_failed && !get_option('wpc_delay_aggr_off') && ($boot_struck_trusted >= 3 || $boot_struck >= 3)) {
            if ($wpc_trusted && $boot_struck_trusted >= 3) {
                $wpc_aggr_effect = ['paths' => array_values($boot_fails['pk']), 'why' => 'boot-failure reports from three pages within 24 hours: delayed scripts did not finish booting'];
                if (wpc_report_effect_apply('aggr', $wpc_aggr_effect)) {
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('delay-aggr-demoted', '', $wpc_report_path_logged, [
                            'strikes' => $boot_struck_trusted,
                            'purged' => count($boot_fails['pk']),
                            'demotions' => (int) get_option('wpc_delay_aggr_fails', 0),
                        ]);
                    }
                    if (function_exists('wpc_diagnostic_log')) {
                        wpc_diagnostic_log('DELAY_AGGR_DEMOTED', 'boot watchdog: 3 distinct aggr paths failed to boot — demoted to timer (targeted purge)');
                    }
                }
            } else {
                wpc_report_proposal_record('aggr', [
                    'paths' => array_slice(array_values(array_unique(array_merge(array_values((array) $boot_fails['p']), array_values($boot_fails['pk'])))), 0, 3),
                    'why' => 'boot-failure reports from three pages within 24 hours: delayed scripts did not finish booting',
                ], $wpc_trusted);
            }
        } elseif ($boot_failed && $wpc_trusted) {
            wpc_report_effect_renew('aggr');
        }
    }
    if ($boot_retracted && empty($data['e'])) {
        wp_send_json_success('retracted');
    }
    
    
    
    
    
    
    
    
    
    
    
    
    if ($lcp_trace) {
        $trace_reports = get_option('wpc_lcp_trace_reports', []);
        if (!is_array($trace_reports)) { $trace_reports = []; }
        $to_int = function ($v) { return is_numeric($v) ? (int) $v : 0; };
        $to_int_or = function ($v) { return is_numeric($v) ? (int) $v : -1; };
        $trace_reports[] = [
            't'   => time(),
            'u'   => $wpc_text($data['u'] ?? '', 60),
            'fcp' => $to_int($data['fcp'] ?? 0),
            'lcp' => $to_int($data['lcp'] ?? 0),
            'gap' => $to_int($data['gap'] ?? 0),
            'own' => $to_int($data['own'] ?? 0),
            'pct' => $to_int($data['pct'] ?? 0),
            'v'   => $wpc_text($data['v'] ?? '', 20),
            'ch'  => in_array(($data['ch'] ?? ''), ['b', 'i'], true) ? $data['ch'] : '?',
            'hum' => $to_int_or($data['hum'] ?? null),
            'ltn' => $to_int($data['ltn'] ?? 0),
            'ltms'=> $to_int($data['ltms'] ?? 0),
            'top' => $to_int_or($data['top'] ?? null),
            'vh'  => $to_int_or($data['vh'] ?? null),
            'inv' => $to_int_or($data['inv'] ?? null),
            'el'  => $wpc_text($data['el'] ?? '', 32),
            'url' => $wpc_text($data['url'] ?? '', 48),
            'r'   => is_array($data['r'] ?? null) ? array_map($to_int, array_slice($data['r'], 0, 8)) : [],
            'net' => is_array($data['net'] ?? null) ? array_slice($data['net'], 0, 6) : [],
            'lt'  => is_array($data['lt'] ?? null) ? array_slice($data['lt'], 0, 5) : [],
        ];
        
        
        
        
        update_option('wpc_lcp_trace_reports',
            array_slice($trace_reports, -(int) apply_filters('wpc_lcp_trace_keep', 8)), false);
        if (empty($data['e'])) {
            wp_send_json_success('lcptrace');
        }
    }
    if ($lcp_confirmed) {
        $preload_ok = get_option('wpc_lcp_preload_ok', []);
        if (!is_array($preload_ok)) { $preload_ok = []; }
        $preload_ok = [
            't' => time(),
            'n' => isset($preload_ok['n']) ? min((int) $preload_ok['n'] + 1, 1000000) : 1,
        ];
        update_option('wpc_lcp_preload_ok', $preload_ok, false);
        if (empty($data['e'])) {
            wp_send_json_success('lcpok');
        }
    }
    if ($lcp_mismatch) {
        $mismatches = get_option('wpc_lcp_preload_mismatch', []);
        if (!is_array($mismatches)) { $mismatches = []; }
        $mismatch_url = $wpc_text($data['u'] ?? '', 120);
        $mismatch_got = $wpc_text($data['got'] ?? '', 80);
        $mismatch_want = $wpc_text($data['want'] ?? '', 80);
        if ($mismatch_want !== '') {
            $mismatch_key = substr(md5($mismatch_url . '|' . $mismatch_got . '|' . $mismatch_want), 0, 10);
            $mismatches[$mismatch_key] = [
                't'    => time(),
                'u'    => $mismatch_url,
                'got'  => $mismatch_got,
                'want' => $mismatch_want,
                'n'    => isset($mismatches[$mismatch_key]['n']) ? (int) $mismatches[$mismatch_key]['n'] + 1 : 1,
            ];
            update_option('wpc_lcp_preload_mismatch', array_slice($mismatches, -20, null, true), false);
        }
        if (empty($data['e'])) {
            wp_send_json_success('lcpmx');
        }
    }
    $log = wpc_delay_v3_errors_live(get_option('wpc_delay_v3_errors', []));
    $url = $wpc_text($data['u'] ?? '', 120);
    $seen = [];
    $wpc_render_tag = (function_exists('wpc_policy_cohort') && wpc_policy_cohort('delay_trusted') && isset($data['r']) && is_string($data['r']))
        ? substr($data['r'], 0, 12) . '|' . gmdate('Y-m-d') : '';
    $wpc_rows = $wpc_unweighted === '' ? array_slice($data['e'], 0, 10) : [];
    foreach ($wpc_rows as $e) {
        if (!is_array($e)) {
            continue;
        }
        $msg  = $wpc_text($e['m'] ?? '', 180);
        $file = $wpc_text($e['f'] ?? '', 160);
        if ($msg === '') {
            continue;
        }
        $key = md5($msg . '|' . $file);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $previous_why = isset($log[$key]['why']) ? $log[$key]['why'] : '';
        $previous_gone = (isset($log[$key]['gone']) && is_array($log[$key]['gone'])) ? $log[$key]['gone'] : [];
        $previous_renders = (isset($log[$key]['rd']) && is_array($log[$key]['rd'])) ? $log[$key]['rd'] : [];
        $previous_trusted = isset($log[$key]['nt']) ? (int) $log[$key]['nt'] : 0;
        $counted = true;
        if ($wpc_render_tag !== '') {
            if (in_array($wpc_render_tag, $previous_renders, true)) {
                $counted = false;
                wpc_delay_report_unweighted_note('same-render', $wpc_report_path_logged);
            } else {
                $previous_renders = array_slice(array_merge($previous_renders, [$wpc_render_tag]), -6);
            }
        }
        $log[$key] = ['t' => time(), 'm' => $msg, 'f' => $file, 'u' => $url, 'n' => isset($log[$key]['n']) ? (int) $log[$key]['n'] + ($counted ? 1 : 0) : 1,
            'nt' => $previous_trusted + (($counted && $wpc_trusted) ? 1 : 0),
            'v' => defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : ''];
        if ($counted && $wpc_trusted) {
            wpc_report_effect_renew_for_error($key, $file);
        }
        if ($previous_why !== '') {
            $log[$key]['why'] = $previous_why;
        }
        if ($previous_gone !== []) {
            $log[$key]['gone'] = $previous_gone;
        }
        if ($previous_renders !== []) {
            $log[$key]['rd'] = $previous_renders;
        }
    }
    update_option('wpc_delay_v3_errors', array_slice($log, -30, null, true), false);


    if ($has_duration) {
        $stats = get_option('wpc_delay_v3_stats', []);
        if (!is_array($stats)) {
            $stats = [];
        }
        $stats[] = $wpc_duration;
        update_option('wpc_delay_v3_stats', array_slice($stats, -50), false);
    }


    $wpc_promoted = wpc_delay_v3_promoted_names();
    if (!empty($wpc_promoted) && apply_filters('wpc_delay_v3_autotune', true) && $wpc_unweighted === '') {
        foreach ($log as $entry) {
            if (empty($entry['f']) || (int) $entry['n'] < 2) {
                continue;
            }
            $wpc_m = (string) $entry['m'];
            if (stripos($wpc_m, 'is not defined') === false
                && stripos($wpc_m, "can't find variable") === false) {
                continue; 
            }
            $wpc_fh = strtolower((string) parse_url((string) $entry['f'], PHP_URL_HOST));
            if ($wpc_fh !== '' && $wpc_strip($wpc_fh) !== $wpc_strip($wpc_sh)
                && strpos($wpc_fh, 'zapwp') === false && strpos($wpc_fh, 'b-cdn') === false) {
                continue;
            }
            $wpc_pb = basename((string) parse_url((string) $entry['f'], PHP_URL_PATH));
            if ($wpc_pb === '' || !in_array($wpc_pb, $wpc_promoted, true)) {
                continue;
            }
            $wpc_manifest_effect = [
                'why' => 'two reports of "' . substr($wpc_m, 0, 80) . '" from ' . substr($wpc_pb, 0, 80) . ', a script the measured manifest ran at load',
                'script' => $wpc_pb, 'path' => $wpc_report_path,
            ];
            if (!$wpc_trusted || (int) ($entry['nt'] ?? 0) < 2) {
                wpc_report_proposal_record('manifest', $wpc_manifest_effect, $wpc_trusted);
                continue;
            }
            if (!wpc_report_effect_apply('manifest', $wpc_manifest_effect)) {
                continue;
            }
            $wpc_promoted = [];
            $log = wpc_delay_v3_errors_live(get_option('wpc_delay_v3_errors', []));
            
            
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('delay-manifest-off', '', $wpc_report_path_logged, ['script' => substr($wpc_pb, 0, 80), 'errors' => (int) $entry['n']]);
            }
            break;
        }
    }


    if (apply_filters('wpc_delay_v3_autotune', true) && $wpc_unweighted === '') {
        $tuned = get_option('wpc_delay_v3_autotuned', []);
        if (!is_array($tuned)) {
            $tuned = [];
        }
        if (count($tuned) < 5) {
            foreach ($log as $log_key => $entry) {
                if ((int) $entry['n'] < 3 || empty($entry['f'])) {
                    continue;
                }
                
                
                
                
                
                
                if (preg_match('/\.\s*(?:on|each|extend|hasclass|ready|ajax|fn)\b[^a-z]{0,4}is not a function|pseudos|jquery is not|\$ is not/i', (string) $entry['m'])
                    && !apply_filters('wpc_autotune_jqenv_ok', false, (string) $entry['f'])) {
                    continue;
                }


                $wpc_fh = strtolower((string) parse_url((string) $entry['f'], PHP_URL_HOST));
                if ($wpc_fh !== '' && $wpc_strip($wpc_fh) !== $wpc_strip($wpc_sh)
                    && strpos($wpc_fh, 'zapwp') === false && strpos($wpc_fh, 'b-cdn') === false) {
                    continue;
                }
                $base = basename((string) parse_url($entry['f'], PHP_URL_PATH));

                if ($base === '' || strlen($base) < 6 || strpos($base, 'delay-v3-loader') !== false || strpos($base, 'optimize') === 0) {
                    continue;
                }


                if ((strpos($base, 'jquery') !== false || preg_match('/-js-(after|before)$/', $base))
                    && !apply_filters('wpc_autotune_jquery_ok', false, $base)) {
                    continue;
                }

                $rowKeep = wpc_delay_report_row_keep($entry);
                $targets = $rowKeep['targets'];
                $keptAs = $rowKeep['as'];
                $missing = $rowKeep['missing'];
                if ($missing !== null) {
                    if (empty($targets)) {
                        if (($entry['why'] ?? '') !== 'provider-not-found') {
                            $log[$log_key]['why'] = 'provider-not-found';
                            update_option('wpc_delay_v3_errors', array_slice($log, -30, null, true), false);
                            if (function_exists('wpc_cache_first_log')) {
                                wpc_cache_first_log('delay-autotune-skipped', '', $wpc_report_path_logged, [
                                    'why' => 'provider-not-found',
                                    'symbol' => substr($missing['name'], 0, 60),
                                    'errors' => (int) $entry['n'],
                                ]);
                            }
                        }
                        continue;
                    }
                } elseif (class_exists('wps_ic_js_delay_v3') && wps_ic_js_delay_v3::wpc_delay_exclude_matches((string) $entry['f'])) {
                    continue;
                }

                if ($keptAs !== 'provider'
                    && (!class_exists('wps_ic_js_delay_v3') || wps_ic_js_delay_v3::wpc_local_script_file((string) $entry['f']) === '')) {
                    continue;
                }

                $tuned_now = false;
                foreach ($targets as $target) {
                    $target = wpc_report_exclude_target($target);
                    
                    if (count($tuned) >= 5 || in_array(basename($target), $wpc_promoted, true) || isset($tuned[$target]) || isset($tuned[basename($target)])) {
                        continue;
                    }
                    if ($keptAs === 'provider' && class_exists('wps_ic_js_delay_v3') && wps_ic_js_delay_v3::wpc_delay_exclude_matches($target)) {
                        continue;
                    }
                    $ex = get_option('wpc-excludes', []);
                    if (!is_array($ex)) {
                        $ex = [];
                    }
                    $ex = wpc_delay_excludes_fold($ex);
                    if (empty($ex['delay_js_v3']) || !is_array($ex['delay_js_v3'])) {
                        $ex['delay_js_v3'] = [];
                    }
                    $autotuneAdded = !in_array($target, $ex['delay_js_v3'], true);
                    $wpc_exclude_effect = [
                        'why' => $entry['n'] . ' reports of an error from ' . substr(basename((string) parse_url((string) $entry['f'], PHP_URL_PATH)), 0, 80) . ' while it was delayed',
                        'target' => $target, 'path' => $wpc_report_path, 'log_key' => (string) $log_key, 'reports' => (int) $entry['n'],
                    ];
                    $wpc_exclude_trusted = $wpc_trusted && (int) ($entry['nt'] ?? 0) >= 3;
                    if ($autotuneAdded && !$wpc_exclude_trusted) {
                        wpc_report_proposal_record('exclude', $wpc_exclude_effect, $wpc_trusted);
                        continue;
                    }
                    if ($autotuneAdded) {
                        wpc_report_effect_apply('exclude', $wpc_exclude_effect);
                    } elseif ($wpc_exclude_trusted) {
                        $tuned[$target] = time();
                        update_option('wpc_delay_v3_autotuned', $tuned, false);
                    } else {
                        continue;
                    }
                    
                    
                    
                    
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('delay-autotune-excluded', '', $wpc_report_path_logged, [
                            'script' => substr($target, 0, 80),
                            'errors' => (int) $entry['n'],
                            'added' => $autotuneAdded ? 1 : 0,
                            'for' => $missing !== null ? substr($missing['name'], 0, 60) : '',
                            'as' => $keptAs,
                        ]);
                    }
                    $tuned[$target] = time();
                    $tuned_now = true;
                }
                if ($tuned_now) {
                    break;
                }
            }
        }
    }
    wp_send_json_success();
}
add_action('wp_ajax_wpc_delay_v3_report', 'wpc_delay_v3_report_handler');
add_action('wp_ajax_nopriv_wpc_delay_v3_report', 'wpc_delay_v3_report_handler');
function wpc_report_effect_done_texts()
{
    return [
        'undone' => __('Change undone.', 'wp-compress-image-optimizer'),
        'applied' => __('Change applied.', 'wp-compress-image-optimizer'),
        'dismissed' => __('Suggestion dismissed.', 'wp-compress-image-optimizer'),
        'gone' => __('That item was already gone.', 'wp-compress-image-optimizer'),
    ];
}
function wpc_report_effect_done_set($result)
{
    if (is_string($result) && isset(wpc_report_effect_done_texts()[$result]) && function_exists('get_current_user_id')) {
        set_transient('wpc_effect_done_' . (int) get_current_user_id(), $result, 120);
    }
}
function wpc_report_effect_done_take()
{
    $key = 'wpc_effect_done_' . (function_exists('get_current_user_id') ? (int) get_current_user_id() : 0);
    $result = get_transient($key);
    if ($result === false) {
        return '';
    }
    delete_transient($key);
    return is_string($result) && isset(wpc_report_effect_done_texts()[$result]) ? wpc_report_effect_done_texts()[$result] : '';
}
function wpc_report_effect_undo_handler()
{
    $result = wpc_report_effect_undo_request($_GET);
    if ($result === 'refused') {
        wp_die(esc_html__('You do not have permission to perform this action.', 'wp-compress-image-optimizer'), 403);
    }
    wpc_report_effect_done_set($result);
    wp_safe_redirect(wp_get_referer() ?: wpc_settings_page_url());
    exit;
}
add_action('admin_post_wpc_report_effect_undo', 'wpc_report_effect_undo_handler');
function wpc_report_effect_apply_handler()
{
    $result = wpc_report_proposal_request($_GET, 'apply');
    if ($result === 'refused') {
        wp_die(esc_html__('You do not have permission to perform this action.', 'wp-compress-image-optimizer'), 403);
    }
    wpc_report_effect_done_set($result);
    wp_safe_redirect(wp_get_referer() ?: wpc_settings_page_url());
    exit;
}
add_action('admin_post_wpc_report_effect_apply', 'wpc_report_effect_apply_handler');
function wpc_report_effect_dismiss_handler()
{
    $result = wpc_report_proposal_request($_GET, 'dismiss');
    if ($result === 'refused') {
        wp_die(esc_html__('You do not have permission to perform this action.', 'wp-compress-image-optimizer'), 403);
    }
    wpc_report_effect_done_set($result);
    wp_safe_redirect(wp_get_referer() ?: wpc_settings_page_url());
    exit;
}
add_action('admin_post_wpc_report_effect_dismiss', 'wpc_report_effect_dismiss_handler');
function wpc_report_review_panel(array $rows, $proposed)
{
    $date = static function ($at) {
        return '<time datetime="' . esc_attr(gmdate('c', $at)) . '"><bdi dir="ltr">' . esc_html(gmdate('Y-m-d H:i', $at) . ' UTC') . '</bdi></time>';
    };
    $actions = $proposed
        ? ['apply' => __('Apply', 'wp-compress-image-optimizer'), 'dismiss' => __('Dismiss', 'wp-compress-image-optimizer')]
        : ['undo' => __('Undo', 'wp-compress-image-optimizer')];
    $arg = $proposed ? 'proposal' : 'effect';
    $out = '<ul class="wpc-report-rows">';
    foreach ($rows as $key => $row) {
        $kind = $row['kind'];
        $effect = $proposed ? (array) ($row['effect'] ?? []) : $row;
        if ($kind === 'exclude') {
            $file = basename((string) parse_url(wpc_report_exclude_target($effect['target'] ?? ''), PHP_URL_PATH));
            $label = $file !== ''
                ? sprintf(esc_html__('Run %s without delay', 'wp-compress-image-optimizer'), '<bdi>' . esc_html($file) . '</bdi>')
                : esc_html__('Run a script without delay', 'wp-compress-image-optimizer');
            $reports = wpc_report_exclude_count($effect);
            $reason = $reports > 0
                ? sprintf(_n('Based on %d visitor report of a script error.', 'Based on %d visitor reports of script errors.', $reports, 'wp-compress-image-optimizer'), $reports)
                : __('Visitors reported errors when scripts loaded.', 'wp-compress-image-optimizer');
        } elseif ($kind === 'aggr') {
            $label = esc_html__('Use standard script timing', 'wp-compress-image-optimizer');
            $reason = __('Visitors reported that scripts did not start.', 'wp-compress-image-optimizer');
        } elseif ($kind === 'manifest') {
            $label = esc_html__('Use standard script order', 'wp-compress-image-optimizer');
            $file = basename((string) parse_url((string) ($effect['script'] ?? ''), PHP_URL_PATH));
            $reason = $file !== ''
                ? sprintf(__('Visitors reported errors when %s ran early.', 'wp-compress-image-optimizer'), $file)
                : __('Visitors reported errors when scripts ran early.', 'wp-compress-image-optimizer');
        } elseif ($kind === 'presc') {
            $label = esc_html__('Skip a layout adjustment', 'wp-compress-image-optimizer');
            $reason = __('The adjustment matched more than one part of the page.', 'wp-compress-image-optimizer');
        } else {
            $label = esc_html__('Keep cached pages on this server', 'wp-compress-image-optimizer');
            $reason = __('Some visitors received a page meant for a different device.', 'wp-compress-image-optimizer');
        }
        $since = (int) ($proposed ? ($row['t'] ?? 0) : ($row['at'] ?? 0));
        $end = (int) ($row['ends'] ?? 0);
        $out .= '<li><p><strong>' . $label . '</strong><br>' . esc_html($reason) . '<br>';
        if ($since > 0) {
            $out .= sprintf($proposed ? esc_html__('Reported %s', 'wp-compress-image-optimizer') : esc_html__('Since %s', 'wp-compress-image-optimizer'), $date($since));
        }
        if (!$proposed) {
            $out .= ($since > 0 ? ' · ' : '') . ($end > 0 ? sprintf(esc_html__('Ends %s', 'wp-compress-image-optimizer'), $date($end)) : esc_html__('Until undone', 'wp-compress-image-optimizer'));
        }
        $out .= '</p><p>';
        foreach ($actions as $verb => $action) {
            $url = wp_nonce_url(admin_url('admin-post.php?action=wpc_report_effect_' . $verb . '&' . $arg . '=' . rawurlencode((string) $key)), 'wpc_report_effect_' . $verb . '_' . md5((string) $key));
            $out .= ' <a class="button button-small" href="' . esc_url($url) . '">' . esc_html($action) . '</a>';
        }
        $out .= '</p></li>';
    }
    return $out . '</ul>';
}

function wpc_report_effects_list()
{
    if (!function_exists('current_user_can') || !current_user_can('manage_options') || (defined('WPS_IC_AGENCY') && WPS_IC_AGENCY)
        || !isset($_GET['page']) || !is_string($_GET['page']) || $_GET['page'] !== wpc_settings_page_target()['slug']) {
        return '';
    }
    wpc_report_effects_sweep();
    $effects = wpc_report_effects_live();
    $lapse_kinds = wpc_report_effect_lapse_kinds();
    foreach ($effects as $key => $row) {
        $kind = $row['kind'];
        $ends = 0;
        if ($kind === 'devmix' && function_exists('wpc_device_mix_state')) {
            $ends = (int) (wpc_device_mix_state()['last'] ?? 0) + (int) apply_filters('wpc_device_mix_hold_s', 30 * DAY_IN_SECONDS);
        } elseif (!($kind === 'exclude' ? wpc_report_exclude_held($row) : wpc_report_effect_held($kind))) {
            if (in_array($kind, $lapse_kinds, true)) {
                $ends = (int) ($row['seen'] ?? 0) + wpc_report_effect_ttl();
            }
            if ($kind === 'aggr' && function_exists('wpc_delay_aggr_cooldown_end')) {
                $ends = max($ends, wpc_delay_aggr_cooldown_end());
            }
        }
        $effects[$key]['ends'] = $ends;
    }
    if (function_exists('wpc_presc_notuniq_rows')) {
        foreach (wpc_presc_notuniq_rows() as $id => $row) {
            $effects['presc:' . $id] = ['kind' => 'presc', 'at' => $row['at'],
                'ends' => wpc_report_effect_held('presc', (string) $id) ? 0 : $row['t'] + wpc_presc_notuniq_ttl()];
        }
    }

    $proposals = array_filter(wpc_report_proposal_rows(), static function ($row) {
        return is_array($row) && in_array($row['kind'] ?? '', ['aggr', 'manifest', 'exclude', 'presc'], true);
    });
    if ($effects === [] && $proposals === []) {
        return '';
    }
    $out = '<div class="wpc-report-effects"><h4>' . esc_html__('Changes made after visitor reports', 'wp-compress-image-optimizer') . '</h4>';
    if ($effects !== []) {
        $out .= wpc_report_review_panel($effects, false);
    }
    if ($proposals !== []) {
        $out .= wpc_report_review_panel($proposals, true);
    }
    return $out . '</div>';
}
function wpc_sync_settings_state_notices()
{
    if (!is_admin() || ($_GET['page'] ?? null) !== wpc_settings_page_target()['slug']) {
        return;
    }
    wpc_delay_state_notices();
    wps_ic_notices::connect_api_notice();
}

function wpc_delay_state_notices()
{
    foreach (['autotune', 'manifest'] as $kind) {
        $transient = 'wpc_delay_v3_' . $kind . '_notice';
        $target = get_transient($transient);
        if (empty($target)) {
            continue;
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('delay-notice-muted', '', '', ['kind' => $kind, 'base' => substr((string) $target, 0, 80)]);
        }
        delete_transient($transient);
    }
}






function wpc_home_artifact_present($file)
{
    $key = defined('WPS_IC_CRITICAL') ? wpc_home_page_key() : '';
    if ($key === '') {
        return true;
    }
    $f = rtrim(WPS_IC_CRITICAL, '/') . '/' . $key . '/' . $file;
    return @file_exists($f) && @filesize($f) > 0;
}

function wpc_first_run_home_crit_exists()
{
    return wpc_home_artifact_present('critical_desktop.css');
}

function wpc_psi_home_ready()
{
    return wpc_home_artifact_present('critical_desktop.css') && wpc_home_artifact_present('lcp.json');
}
if (!function_exists('wpc_first_run_dispatch_now')) {
    function wpc_first_run_dispatch_now()
    {
        if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) {
            wpc_finish_request();
        }
        if (!class_exists('wps_criticalCss')) {
            @(include_once WPS_IC_DIR . 'addons/criticalCss/criticalCss-v2.php');
        }
        if (class_exists('wps_criticalCss')) {
            try {
                $c = new wps_criticalCss();
                $c->generateCriticalCSS('home');
            } catch (\Throwable $e) {}
        }
    }
}



function wpc_account_status_refresh_run()
{
    if (class_exists('wps_ic') && method_exists('wps_ic', 'check_account_status')) {
        wps_ic::check_account_status(true);
    }
}
add_action('wpc_account_status_refresh', 'wpc_account_status_refresh_run');





function wpc_apiv3_recover_surviving_key() {
    $key = '';
    foreach (['wps_ic_options', 'wps_ic_settings'] as $src) {
        $o = get_option($src);
        if (is_array($o) && !empty($o['api_key'])) { $key = (string) $o['api_key']; break; }
    }
    return $key;
}
function wpc_apiv3_recover_needed() {
    $canon = get_option('wps_ic');
    return !(is_array($canon) && !empty($canon['api_key']) && !empty($canon['response_key']));
}
add_action('admin_init', function () {
    if (get_option('wpc_apiv3_reconnect_done')) { return; }
    if (!wpc_apiv3_recover_needed()) { update_option('wpc_apiv3_reconnect_done', 1, false); return; }
    if (wpc_apiv3_recover_surviving_key() === '') { return; }   
    if (get_transient('wpc_apiv3_reconnect_backoff')) { return; }
    if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
        && !wp_next_scheduled('wpc_apiv3_reconnect')) {
        set_transient('wpc_apiv3_reconnect_backoff', 1, 15 * MINUTE_IN_SECONDS);
        wp_schedule_single_event(time() + 5, 'wpc_apiv3_reconnect');
        wpc_spawn_cron();
    }
}, 5);
function wpc_apiv3_reconnect_run()
{
    if (get_option('wpc_apiv3_reconnect_done')) { return; }
    if (!wpc_apiv3_recover_needed()) { update_option('wpc_apiv3_reconnect_done', 1, false); return; }
    $key = wpc_apiv3_recover_surviving_key();
    if ($key === '') { update_option('wpc_apiv3_reconnect_done', 1, false); return; }
    if (class_exists('wps_ic_connect')) {
        $res = (new wps_ic_connect())->connectWithKey($key);
        if (is_array($res) && !empty($res['success'])) {
            update_option('wpc_apiv3_reconnect_done', 1, false);   
        } elseif (is_array($res) && isset($res['code']) && $res['code'] === 'site-address-refused') {
            set_transient('wpc_apiv3_reconnect_backoff', 1, DAY_IN_SECONDS);
        }
        
    }
}
add_action('wpc_apiv3_reconnect', 'wpc_apiv3_reconnect_run');
add_action('admin_init', function () {
    $opts = function_exists('get_option') ? get_option(WPS_IC_OPTIONS) : [];
    if (empty($opts['api_key'])) {
        return;
    }
    if (wpc_first_run_home_crit_exists()) {
        if (get_option('wpc_first_run_attempts') !== false) {
            delete_option('wpc_first_run_dispatched_at');
            delete_option('wpc_first_run_attempts');
            delete_option('wpc_first_run_failed');
        }
        return;
    }
    $dispatchedAt = (int) get_option('wpc_first_run_dispatched_at');
    $attempts     = (int) get_option('wpc_first_run_attempts');
    $timeout      = (int) apply_filters('wpc_first_run_timeout_seconds', 180);
    $maxAttempts  = (int) apply_filters('wpc_first_run_max_attempts', 5);
    
    $interval = ($attempts < $maxAttempts) ? $timeout : 3600;
    if ($dispatchedAt > 0 && (time() - $dispatchedAt) < $interval) {
        return;
    }
    if ($attempts >= $maxAttempts && !get_option('wpc_first_run_failed')) {
        update_option('wpc_first_run_failed', 1, false); 
    }
    update_option('wpc_first_run_dispatched_at', time(), false);
    update_option('wpc_first_run_attempts', $attempts + 1, false);
    register_shutdown_function('wpc_first_run_dispatch_now');
}, 20);










function wpc_psi_dispatch($blocking = false, $class = 'human')
{
    $opts = get_option(WPS_IC_OPTIONS);
    if (empty($opts['api_key'])) {
        return '';
    }
    $gate = wpc_psi_dispatch_gate($class);
    if ($gate['until'] > 0) {
        delete_transient('wpc_psi_uuid');
        return '';
    }
    wpc_psi_wait_clear();
    if (function_exists('wpc_cache_first_log')) {
        wpc_cache_first_log('psi-dispatch', wpc_home_page_key(), '', ['class' => $class === 'human' ? 'human' : 'automatic', 'why' => $gate['why'], 'waited_s' => $gate['waited_s']]);
    }
    $uuid = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : bin2hex(random_bytes(8));
    set_transient('wpc_psi_uuid', $uuid, 30 * 60);
    wpc_psi_run_stamp($uuid);
    
    
    set_transient('wpc_psi_dispatched_at', time(), 30 * 60);
    $args = [
        'url'            => home_url(),
        'uuid'           => $uuid,
        'hash'           => $uuid,
        'apikey'         => $opts['api_key'],
        'version'        => defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '',
        'plugin_version' => defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '',
    ];
    if (class_exists('wps_ic') && method_exists('wps_ic', 'getActiveFeatures')) {
        $args['features'] = wps_ic::getActiveFeatures();
    }
    if (apply_filters('wpc_psi_clean_after', true)) {
        $args['clean_after'] = 1;
    }
    try {
        $requests = new wps_ic_requests();
        $response = $requests->POST(WPS_IC_PAGESPEED_API_URL_HOME, $args, ['timeout' => $blocking ? 5 : 2, 'blocking' => (bool) $blocking, 'headers' => ['Content-Type' => 'application/json']]);
    } catch (\Throwable $e) {
        $response = null;
    }
    
    
    if (function_exists('wp_schedule_single_event') && wpc_home_page_key() !== '') {
        wp_schedule_single_event(time() + 60, 'wpc_psi_poll', [wpc_home_page_key(), $uuid]);
    }
    if (!$blocking) {
        return $uuid;
    }
    $data = is_array($response) ? json_decode(wp_remote_retrieve_body($response), true) : null;
    if (is_array($data) && ($data['uuid'] ?? '') === $uuid) {
        return $uuid;
    }
    delete_transient('wpc_psi_uuid');
    delete_transient('wpc_psi_dispatched_at');
    return '';
}

function wpc_psi_wait_seconds()
{
    $seconds = (int) apply_filters('wpc_first_run_timeout_seconds', 180);
    return $seconds > 0 ? $seconds : 180;
}

function wpc_psi_wait_clear()
{
    delete_option('wpc_psi_due_at');
    if (function_exists('wp_clear_scheduled_hook')) {
        wp_clear_scheduled_hook('wpc_psi_dispatch_due');
    }
}

function wpc_psi_dispatch_gate($class)
{
    $due = (int) get_option('wpc_psi_due_at');
    if ($due > 0 && (time() - $due) > 3600) {
        wpc_psi_wait_clear();
        $due = 0;
    }
    $waited = $due > 0 ? max(0, time() - ($due - wpc_psi_wait_seconds())) : 0;
    $go = function ($why) use ($waited) {
        return ['why' => $why, 'until' => 0, 'waited_s' => $waited];
    };
    if ($class === 'human') {
        return $go('human');
    }
    if ($class === 'backstop') {
        return $go('cap');
    }
    if (class_exists('wps_ic_plan') && !wps_ic_plan::allows('crit')) {
        return $go('plan');
    }
    if (!function_exists('wpc_crit_generation_off') || wpc_crit_generation_off(wpc_home_page_key())) {
        return $go('crit-off');
    }
    if (wpc_psi_home_ready()) {
        return $go('crit-landed');
    }
    if ($due <= 0) {
        $since = (int) get_option('wpc_first_run_dispatched_at');
        $due = ($since > 0 ? $since : time()) + wpc_psi_wait_seconds();
        if (time() < $due) {
            update_option('wpc_psi_due_at', $due, false);
            if (function_exists('wp_schedule_single_event') && !wp_next_scheduled('wpc_psi_dispatch_due')) {
                wp_schedule_single_event($due, 'wpc_psi_dispatch_due');
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('psi-dispatch-deferred', wpc_home_page_key(), '', ['until' => $due]);
            }
        }
    }
    if (time() >= $due) {
        return $go('cap');
    }
    return ['why' => 'wait', 'until' => $due, 'waited_s' => $waited];
}

function wpc_psi_dispatch_due()
{
    if ((int) get_option('wpc_psi_due_at') > 0) {
        wpc_psi_dispatch(false, 'backstop');
    }
}

function wpc_psi_run_stamp($uuid, $at = 0)
{
    update_option('wpc_psi_run', ['uuid' => (string) $uuid, 'at' => $at > 0 ? (int) $at : time()], false);
}

function wpc_psi_poll_window()
{
    return 600;
}

function wpc_psi_poll_open($uuid)
{
    $run = get_option('wpc_psi_run');
    if (!is_array($run) || !isset($run['uuid'], $run['at'])) {
        wpc_psi_run_stamp($uuid);
        return true;
    }
    return (string) $run['uuid'] === (string) $uuid && (time() - (int) $run['at']) <= wpc_psi_poll_window();
}

function wpc_psi_poll_run($urlKey, $uuid)
{
    if (!class_exists('wps_criticalCss') && defined('WPS_IC_DIR') && is_file(WPS_IC_DIR . 'addons/criticalCss/criticalCss-v2.php')) {
        include_once WPS_IC_DIR . 'addons/criticalCss/criticalCss-v2.php';
    }
    if (!class_exists('wps_criticalCss') || !wpc_psi_poll_open($uuid)) {
        return;
    }
    try {
        (new wps_criticalCss())->saveBenchmark((string) $urlKey, (string) $uuid);
    } catch (\Throwable $e) {
    }
}

function wpc_psi_progress_number($value, $min, $max = null)
{
    if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < $min || ($max !== null && (float) $value > $max)) {
        return null;
    }
    return $value + 0;
}

function wpc_psi_progress_view()
{
    $uuid = (string) get_transient('wpc_psi_uuid');
    if (!preg_match('/^[A-Za-z0-9-]{8,64}$/', $uuid)) {
        return ['state' => 'unavailable'];
    }
    $response = wp_remote_get(WPS_IC_PAGESPEED_PROGRESS_HOME . $uuid, ['timeout' => 5, 'headers' => ['user-agent' => WPS_IC_API_USERAGENT]]);
    $data = is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200
        ? null : json_decode((string) wp_remote_retrieve_body($response), true);
    $status = is_array($data) && isset($data['status']) ? (string) $data['status'] : '';
    if (!in_array($status, ['running', 'complete', 'failed'], true)) {
        return ['state' => 'unavailable'];
    }
    $scores = function ($block) {
        $out = [];
        foreach (['mobile', 'desktop'] as $device) {
            $score = is_array($block) && isset($block[$device]) ? wpc_psi_progress_number($block[$device], 1, 100) : null;
            if ($score !== null) {
                $out[$device] = (int) round($score);
            }
        }
        return $out;
    };
    $ids = ['before_test', 'crit_generate', 'hero_detect', 'images_sized', 'page_ready', 'after_test'];
    $stages = [];
    foreach (isset($data['stages']) && is_array($data['stages']) ? $data['stages'] : [] as $stage) {
        if (!is_array($stage) || !isset($stage['id'], $stage['state']) || !in_array($stage['id'], $ids, true)
            || !in_array($stage['state'], ['running', 'done', 'skipped', 'failed'], true)) {
            continue;
        }
        $row = ['id' => $stage['id'], 'state' => $stage['state']];
        $detail = isset($stage['detail']) && is_array($stage['detail']) ? $stage['detail'] : [];
        if (isset($detail['metric']) && is_string($detail['metric']) && preg_match('/^[a-z0-9_]{1,24}$/', $detail['metric'])) {
            $metric = ['id' => $detail['metric']];
            foreach (['before', 'after'] as $side) {
                $number = isset($detail[$side]) ? wpc_psi_progress_number($detail[$side], 0) : null;
                if ($number !== null) {
                    $metric[$side] = $number;
                }
            }
            if (isset($detail['unit']) && is_string($detail['unit']) && preg_match('/^[A-Za-z%]{1,8}$/', $detail['unit'])) {
                $metric['unit'] = $detail['unit'];
            }
            if (isset($metric['before']) || isset($metric['after'])) {
                $row['metric'] = $metric;
            }
        }
        $stages[] = $row;
    }
    $before = $scores(isset($data['before']) ? $data['before'] : null);
    $out = ['state' => $status, 'stages' => $stages];
    if ($before) {
        $out['before'] = $before;
    }
    if ($status === 'running') {
        $eta = isset($data['eta_s']) ? wpc_psi_progress_number($data['eta_s'], 1) : null;
        if ($eta !== null) {
            $out['eta_s'] = (int) $eta;
        }
    }
    if ($status === 'failed') {
        $out['why'] = 'failed';
    }
    if ($status === 'complete') {
        $after = $scores(isset($data['after']) ? $data['after'] : null);
        if (count($before) === 2 && count($after) === 2) {
            $out['after'] = $after;
        } else {
            $out['state'] = 'failed';
            $out['why'] = 'no-final-score';
        }
    }
    return $out;
}


function wpc_first_run_psi_now()
{
    if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) {
        wpc_finish_request();
    }
    $opts = get_option(WPS_IC_OPTIONS);
    if (empty($opts['api_key'])) {
        return;
    }
    $uuid = function_exists('get_transient') ? get_transient('wpc_psi_uuid') : '';
    if (!empty($uuid)) {
        
        if (!class_exists('wps_criticalCss')) {
            @(include_once WPS_IC_DIR . 'addons/criticalCss/criticalCss-v2.php');
        }
        if (class_exists('wps_criticalCss') && wpc_home_page_key() !== '') {
            try {
                (new wps_criticalCss())->saveBenchmark(wpc_home_page_key(), $uuid);
            } catch (\Throwable $e) {}
        }
        return;
    }
    
    wpc_psi_dispatch(false, 'automatic');
}
add_action('admin_init', function () {
    $opts = function_exists('get_option') ? get_option(WPS_IC_OPTIONS) : [];
    if (empty($opts['api_key'])) {
        return;
    }
    $gps = get_option(WPS_IC_LITE_GPS);
    if (!empty($gps['result'])) {
        if (get_option('wpc_first_run_psi_attempts') !== false) {
            delete_option('wpc_first_run_psi_at');
            delete_option('wpc_first_run_psi_attempts');
        }
        return; 
    }
    $at          = (int) get_option('wpc_first_run_psi_at');
    $attempts    = (int) get_option('wpc_first_run_psi_attempts');
    $timeout     = (int) apply_filters('wpc_first_run_timeout_seconds', 180);
    $maxAttempts = (int) apply_filters('wpc_first_run_max_attempts', 5);
    $interval    = ($attempts < $maxAttempts) ? $timeout : 3600;
    if ($at > 0 && (time() - $at) < $interval) {
        return;
    }
    if ($attempts >= $maxAttempts && !get_option('wpc_first_run_failed')) {
        update_option('wpc_first_run_failed', 1, false);
    }
    update_option('wpc_first_run_psi_at', time(), false);
    update_option('wpc_first_run_psi_attempts', $attempts + 1, false);
    register_shutdown_function('wpc_first_run_psi_now');
}, 21);


include_once WPS_IC_DIR . 'addons/cache/warm.php';
if (function_exists('wpc_warm_receive_shed') && wpc_warm_receive_shed()) {
    @header('Retry-After: 30');
    if (function_exists('http_response_code')) { http_response_code(503); }
    exit;
}
include_once WPS_IC_DIR . 'addons/rail/rail.php';
include_once WPS_IC_DIR . 'addons/vitals/vitals.php';


include_once WPS_IC_DIR . 'addons/cache/beacon.php';
include_once WPS_IC_DIR . 'addons/cache/host-cache-purge.php';
include_once WPS_IC_DIR . 'addons/cache/crit-leg-reopen.php';


include_once WPS_IC_DIR . 'addons/cache/link-preset.php';

include_once WPS_IC_DIR . 'addons/debug/db-health.php';



if ((function_exists('is_admin') && is_admin()) || isset($_GET['comms_action']) || isset($_POST['comms_action'])) {
    include_once WPS_IC_DIR . 'addons/doctor/doctor.php';
}

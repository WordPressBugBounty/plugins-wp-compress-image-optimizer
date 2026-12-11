<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cdn/rewriteLogic.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
if (is_file(__DIR__ . '/../cache/wpc-shim.php')) {
    include __DIR__ . '/../cache/wpc-shim.php';
}

include_once WPS_IC_DIR . 'addons/v2/v2-level.php';

class wps_rewriteLogic
{
    private static $zoneHostPins = [];

    public static function harvestFontFaces($markup, $origin, wps_ic_font_face_set $set, $eager = true)
    {
        $markup = (string) $markup;
        if ($markup === '' || stripos($markup, '@font-face') === false) {
            return $markup;
        }
        $out = preg_replace_callback('/(<style\b[^>]*>)(.*?)(<\/style>)/is', function ($m) use ($set, $origin, $eager) {
            if (stripos($m[2], '@font-face') === false) {
                return $m[0];
            }
            $faces = [];
            $rest = preg_replace_callback('/@font-face\s*\{[^{}]*\}/is', function ($f) use (&$faces) {
                $faces[] = $f[0];
                return '';
            }, $m[2]);
            if (!is_string($rest) || empty($faces)) {
                return $m[0];
            }
            $set->add(implode('', $faces), $origin, $eager);

            return trim($rest) === '' ? '' : $m[1] . $rest . $m[3];
        }, $markup);

        return is_string($out) ? $out : $markup;
    }

    public static function wpc_att_map_file()
    {
        if (!function_exists('wp_get_upload_dir')) {
            return '';
        }
        $up = wp_get_upload_dir();
        if (empty($up['basedir'])) {
            return '';
        }
        return rtrim((string) $up['basedir'], '/') . '/wpc-att-map.json';
    }

    public static function wpc_att_map_save($ours)
    {
        $file = self::wpc_att_map_file();
        $ttl  = (int) apply_filters('wpc_att_map_ttl', 7 * 86400);
        $cap  = (int) apply_filters('wpc_att_map_cap', 4000);
        if ($file !== '') {
            $fp = @fopen($file, 'c+');
            if ($fp && @flock($fp, LOCK_EX)) {
                $raw = stream_get_contents($fp);
                $cur = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
                $now = time();
                $stored = [];
                $ages = [];
                if (is_array($cur) && isset($cur['m'], $cur['t']) && is_array($cur['m'])) {
                    $curAges = isset($cur['a']) && is_array($cur['a']) ? $cur['a'] : [];
                    foreach ($cur['m'] as $url => $id) {
                        $age = isset($curAges[$url]) ? (int) $curAges[$url] : (int) $cur['t'];
                        if ($age > $now - $ttl) {
                            $stored[$url] = $id;
                            $ages[$url] = $age;
                        }
                    }
                }
                $merged = array_merge($stored, $ours);
                foreach ($ours as $url => $id) {
                    $ages[$url] = $now;
                }
                if (count($merged) > $cap) {
                    $merged = array_slice($merged, -$cap, null, true);
                }
                $ages = array_intersect_key($ages, $merged);
                $enc = json_encode(['t' => $now, 'm' => $merged, 'a' => $ages]);
                if (is_string($enc)) {
                    ftruncate($fp, 0);
                    rewind($fp);
                    fwrite($fp, $enc);
                }
                flock($fp, LOCK_UN);
                fclose($fp);
                return true;
            }
            if ($fp) {
                fclose($fp);
            }
        }
        if (function_exists('set_transient') && function_exists('get_transient')) {
            $stored = get_transient('wpc_att_url_map');
            $merged = is_array($stored) ? array_merge($stored, $ours) : $ours;
            if (count($merged) > $cap) {
                $merged = array_slice($merged, -$cap, null, true);
            }
            set_transient('wpc_att_url_map', $merged, $ttl);
            return true;
        }
        return false;
    }

    public static function wpc_att_map_forget()
    {
        $file = self::wpc_att_map_file();
        if ($file !== '' && @is_file($file)) {
            $fp = @fopen($file, 'c+');
            if ($fp && @flock($fp, LOCK_EX)) {
                $raw = stream_get_contents($fp);
                if (is_string($raw) && preg_match('/":0[,}]/', $raw)) {
                    $cur = json_decode($raw, true);
                    if (is_array($cur) && isset($cur['m']) && is_array($cur['m'])) {
                        $cur['m'] = array_filter($cur['m'], function ($id) { return (int) $id !== 0; });
                        if (isset($cur['a']) && is_array($cur['a'])) {
                            $cur['a'] = array_intersect_key($cur['a'], $cur['m']);
                        }
                        $enc = json_encode($cur);
                        if (is_string($enc)) {
                            ftruncate($fp, 0);
                            rewind($fp);
                            fwrite($fp, $enc);
                        }
                    }
                }
                flock($fp, LOCK_UN);
            }
            if ($fp) {
                fclose($fp);
            }
        }
        if (function_exists('get_transient') && function_exists('set_transient')) {
            $stored = get_transient('wpc_att_url_map');
            if (is_array($stored) && in_array(0, array_map('intval', $stored), true)) {
                $ttl = (int) apply_filters('wpc_att_map_ttl', 7 * 86400);
                set_transient('wpc_att_url_map', array_filter($stored, function ($id) { return (int) $id !== 0; }), $ttl);
            }
        }
    }

    public static function wpc_att_map_load()
    {
        $ttl  = (int) apply_filters('wpc_att_map_ttl', 7 * 86400);
        $file = self::wpc_att_map_file();
        if ($file !== '' && @is_readable($file)) {
            $cur = json_decode((string) @file_get_contents($file), true);
            if (is_array($cur) && isset($cur['m'], $cur['t']) && is_array($cur['m'])
                && (int) $cur['t'] > time() - $ttl) {
                $ages = isset($cur['a']) && is_array($cur['a']) ? $cur['a'] : [];
                $floor = time() - $ttl;
                $live = [];
                foreach ($cur['m'] as $url => $id) {
                    if ((isset($ages[$url]) ? (int) $ages[$url] : (int) $cur['t']) > $floor) {
                        $live[$url] = $id;
                    }
                }
                return $live;
            }
        }
        $legacy = function_exists('get_transient') ? get_transient('wpc_att_url_map') : false;
        return is_array($legacy) ? $legacy : [];
    }

    public static function wpc_att_id($url, $lookup = true)
    {
        static $map = null, $ours = [], $hooked = false;
        $url = preg_replace('/\?.*$/', '', (string) $url);
        if ($url === '' || !function_exists('attachment_url_to_postid')) {
            return 0;
        }
        if ($map === null) {
            $map = self::wpc_att_map_load();
        }
        if (array_key_exists($url, $map)) {
            return (int) $map[$url];
        }
        if (!$lookup) {
            return null;
        }
        $id = (int) attachment_url_to_postid($url);
        $map[$url] = $id;
        $ours[$url] = $id;
        if (!$hooked && function_exists('register_shutdown_function')) {
            $hooked = true;
            register_shutdown_function(function () use (&$ours) {
                if (!$ours) {
                    return;
                }
                self::wpc_att_map_save($ours);
            });
        }
        return $id;
    }

    private static $parkAllowed = false;

    private static $keptFamilies = [];
    public static $imageCounter;
    public static $settings;
    public static $options;
    public static $siteUrl;
    public static $homeUrl;
    public static $zoneName;
    public static $randomHash;
    public static $siteUrlScheme;
    public static $excludedList;
    public static $defaultExcludedList;
    public static $externalUrlEnabled;
    public static $externalUrlExcluded;
    public static $emojiRemove;
    public static $preloaderAPI;
    public static $replaceAllLinks;

    public static $pictureWebpEnabled = false;

    public static $pictureAvifEnabled = false;

    public static $fonts;
    public static $css;
    public static $cssMinify;
    public static $cssImgUrl;
    public static $js;
    public static $jsMinify;

    public static $perfMattersActive;
    public static $brizyActive;
    public static $brizyCache;
    public static $revSlider;

    public static $lazyLoadedImages;
    public static $lazyLoadedImagesLimit;

    public static $firstNHighGiven = false;
    public static $lazyLoadSkipFirstImages;
    public static $loadedImagesSt;
    public static $loadedImagesStLimit;
    public static $lazyOverride;
    public static $delayJsOverride;
    public static $deferJsOverride;
    public static $nativeLazyEnabled;

    public static $apiUrl;
    public static $exif;
    public static $webp;
    public static $isRetina;
    public static $retinaEnabled;
    public static $adaptiveEnabled;
    public static $webpEnabled;
    public static $lazyEnabled;
    public static $removeSrcset;
    public static $isMobile;

    public static $removedCSS;
    public static $excludes;
    public static $excludes_class;
    public static $isAjax;

    public static $page_excludes;
    public static $post_id;
    public static $page_excludes_files;

    public function __construct()
    {
        self::$imageCounter = 0;
        self::$settings = function_exists('wpc_levered_settings') ? wpc_levered_settings(get_option(WPS_IC_SETTINGS)) : get_option(WPS_IC_SETTINGS);
        self::$options = get_option(WPS_IC_OPTIONS);
        self::$randomHash = 0;
        self::$preloaderAPI = 0;
        self::$isMobile = false;

        self::$settings = $this->runMissingSettings(self::$settings);
        if (function_exists('wpc_fonts_origin_settings')) {
            self::$settings = wpc_fonts_origin_settings(self::$settings);
        }

        self::$isAjax = (function_exists("wp_doing_ajax") && wp_doing_ajax()) || (defined('DOING_AJAX') && DOING_AJAX);

        if (!self::$isAjax && !empty($_POST)) {
            foreach ($_POST as $key => $value) {
                if (strpos($key, 'ajax') !== false) {
                    self::$isAjax = true;
                    break;
                }
            }
        }

        self::$excludes_class = new wps_ic_excludes();
        self::$excludes = get_option('wpc-excludes');
        global $post;

        if ($this->is_home_url()) {
            self::$post_id = 'home';
            self::$page_excludes = isset(self::$excludes['page_excludes']['home']) ? self::$excludes['page_excludes']['home'] : [];
            self::$page_excludes_files = isset(self::$excludes['page_excludes_files']['home']) ? self::$excludes['page_excludes_files']['home'] : [];
        } elseif (!empty(get_queried_object_id())) {
            self::$post_id = get_queried_object_id();
            self::$page_excludes = isset(self::$excludes['page_excludes'][self::$post_id]) ? self::$excludes['page_excludes'][self::$post_id] : [];
            self::$page_excludes_files = isset(self::$excludes['page_excludes_files'][self::$post_id]) ? self::$excludes['page_excludes_files'][self::$post_id] : [];
        } else if (!empty($post->ID)) {
            self::$post_id = $post->ID;
            self::$page_excludes = isset(self::$excludes['page_excludes'][self::$post_id]) ? self::$excludes['page_excludes'][self::$post_id] : [];
            self::$page_excludes_files = isset(self::$excludes['page_excludes_files'][self::$post_id]) ? self::$excludes['page_excludes_files'][self::$post_id] : [];
        } else {
            self::$post_id = false;
            self::$page_excludes = [];
            self::$page_excludes_files = [];
        }

        self::$lazyLoadedImages = 0;
        self::$firstNHighGiven = false;
        self::$lazyLoadedImagesLimit = 1;

        if (empty(self::$settings['lazySkipCount'])) {
            self::$lazyLoadSkipFirstImages = 4;
        } else {
            self::$lazyLoadSkipFirstImages = self::$settings['lazySkipCount'];
        }

        if ((!empty($_SERVER['HTTP_USER_AGENT']) && strpos($_SERVER['HTTP_USER_AGENT'], 'PreloaderAPI') !== false) || !empty($_GET['dbg_preload'])) {
            self::$lazyLoadedImagesLimit = 9999;
            self::$preloaderAPI = 1;
            self::$lazyEnabled = 0;
            self::$nativeLazyEnabled = 0;
            self::$adaptiveEnabled = 0;
        }

        self::$loadedImagesSt = 0;
        self::$loadedImagesStLimit = 6;

        self::$nativeLazyEnabled = self::$settings['nativeLazy'];

        $this->setupSiteUrl();

        $this->setupExcludes();
        $this->setupApiParams();

        if ($this->isMobile()) {
            $this->setMobile();
        }

        $this->removeEmoji();
        $this->revSliderActive();
        $this->perfMatters();
        $this->Brizy();

        self::$externalUrlEnabled = 'false';

        if (!empty(self::$settings['external-url'])) {
            self::$externalUrlEnabled = self::$settings['external-url'];
        }
    }

    public function runMissingSettings($settings)
    {
        $required = ['css', 'css_image_urls', 'js', 'js_minify', 'emoji-remove', 'preserve_exit', 'fonts'];
        foreach ($required as $key => $value) {
            if (empty($settings[$key]) || !isset($settings[$key])) {
                $settings[$key] = '';
            }
        }

        return $settings;
    }

    public function is_home_url()
    {
        $home_url = rtrim(home_url(), '/');
        $current_url = wpc_request_scheme() . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
        $current_url = rtrim($current_url, '/');
        return $home_url === $current_url;
    }

    public function setupSiteUrl()
    {
        if (!is_multisite()) {
            self::$siteUrl = site_url();
            self::$homeUrl = home_url();
        } else {
            $current_blog_id = get_current_blog_id();
            switch_to_blog($current_blog_id);

            self::$siteUrl = network_site_url();
            self::$homeUrl = home_url();
        }

        self::$siteUrl = preg_replace('#^https?://#', '', self::$siteUrl);
        self::$homeUrl = preg_replace('#^https?://#', '', self::$homeUrl);

        self::$siteUrl = trim(self::$siteUrl, '/');
        self::$homeUrl = trim(self::$homeUrl, '/');

        self::$zoneName = wpc_cdn_host();

        if (function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed()) {
            self::$zoneName = '';
        }

        if (!empty(self::$zoneName) && function_exists('home_url')) {
            $wpc_oh = (string) wp_parse_url(home_url(), PHP_URL_HOST);
            if ($wpc_oh !== '' && strcasecmp((string) self::$zoneName, $wpc_oh) === 0) {
                self::$zoneName = '';
            }
        }

        self::$siteUrlScheme = parse_url(self::$siteUrl, PHP_URL_SCHEME);
    }

    public function setupExcludes()
    {

        self::$defaultExcludedList = wpc_default_cdn_excludes();

        self::$excludedList = get_option('wpc-ic-external-url-exclude');

        if (!is_array(self::$excludedList)) {
            self::$externalUrlExcluded = explode("\n", self::$excludedList);
        } else {
            self::$externalUrlExcluded = self::$excludedList;
        }
    }

    public function setupApiParams()
    {
        $conditions = ['css_image_urls', 'js_minify', 'preserve_exif', 'emoji-remove', 'css', 'js'];
        foreach ($conditions as $key => $condition) {
            if (is_array($condition)) {
                if (!isset(self::$settings[$condition[0]][$condition[1]])) {
                    self::$settings[$condition[0]][$condition[1]] = '0';
                }
            } else {
                if (!isset(self::$settings[$condition])) {
                    self::$settings[$condition] = '0';
                }
            }
        }

        self::$css = self::$settings['css'];
        self::$cssImgUrl = self::$settings['css_image_urls'];

        self::$cssMinify = '0';
        self::$js = self::$settings['js'];
        self::$jsMinify = (self::$settings['js_minify'] ?? '') == '1' ? '1' : '0';
        self::$emojiRemove = self::$settings['emoji-remove'];
        self::$exif = self::$settings['preserve_exif'];

        if (isset(self::$settings['fonts']) && !empty(self::$settings['fonts'])) {
            self::$fonts = self::$settings['fonts'];
        } else {
            self::$fonts = '0';
        }

        self::$isRetina = '0';
        self::$webp = '0';
        self::$externalUrlEnabled = 'false';

        if (empty(self::$settings['remove-srcset'])) {
            self::$settings['remove-srcset'] = '0';
        }

        self::$removeSrcset = self::$settings['remove-srcset'];
        self::$lazyEnabled = self::$settings['lazy'];
        self::$adaptiveEnabled = self::$settings['generate_adaptive'];

        if (isset(self::$page_excludes['adaptive'])) {
            self::$adaptiveEnabled = self::$page_excludes['adaptive'];
        }

        self::$webpEnabled = self::$settings['generate_webp'];
        self::$retinaEnabled = wpc_retina_on(self::$settings);

        if (!empty(self::$settings['replace-all-link'])) {
            self::$replaceAllLinks = self::$settings['replace-all-link'];
        } else {
            self::$replaceAllLinks = '0';
        }

        if ((!empty($_SERVER['HTTP_USER_AGENT']) && strpos($_SERVER['HTTP_USER_AGENT'], 'PreloaderAPI') !== false) || !empty($_GET['dbg_preload'])) {
            self::$lazyLoadedImagesLimit = 9999;
            self::$preloaderAPI = 1;
            self::$lazyEnabled = 0;
            self::$adaptiveEnabled = 0;
        }

        if (!empty($_GET['disableLazy'])) {
            self::$lazyEnabled = '0';
        }

        $swapLanesSuperseded = (class_exists('WPC_Negotiated_Delivery')
            && method_exists('WPC_Negotiated_Delivery', 'is_active')
            && (WPC_Negotiated_Delivery::is_active()
                || (method_exists('WPC_Negotiated_Delivery', 'is_active_jpeg') && WPC_Negotiated_Delivery::is_active_jpeg())))
            || (function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed());
        if ($swapLanesSuperseded && apply_filters('wpc_nd_stands_down_swap_lanes', true)) {
            self::$lazyEnabled = '0';
            self::$adaptiveEnabled = '0';
        }

        if (!empty(self::$webpEnabled) && self::$webpEnabled == '1'
            && !(class_exists('WPC_Delivery_Resolver') && WPC_Delivery_Resolver::format_barred('webp', self::$settings))) {
            self::$webp = '1';
        } else {
            self::$webp = '0';
        }

        if (self::$retinaEnabled) {
            if (isset($_COOKIE["ic_pixel_ratio"])) {
                if ($_COOKIE["ic_pixel_ratio"] >= 2) {
                    self::$isRetina = '1';
                }
            }
        }

        self::$settings['optimization'] = wpc_cdn_quality_letter(isset(self::$settings['optimization']) ? self::$settings['optimization'] : '');

        if (!empty($_GET['dbg']) && $_GET['dbg'] == 'direct') {
            if (!empty($_GET['custom_server'])
                && function_exists('wpc_cdn_debug_is_allowed') && wpc_cdn_debug_is_allowed()) {
                $custom_server = sanitize_text_field($_GET['custom_server']);
                if (preg_match('/^[a-z0-9\-]+\.zapwp\.net$/i', $custom_server)) {
                    self::$zoneName = $custom_server . '/key:' . self::$options['api_key'];
                }
            }
        }

        if (!empty(self::$exif) && self::$exif == '1') {
            self::$apiUrl = 'https://' . self::$zoneName . '/q:' . self::$settings['optimization'] . '/e:1';
        } else {
            self::$apiUrl = 'https://' . self::$zoneName . '/q:' . self::$settings['optimization'];
        }
    }

    public function isMobile()
    {

        if (function_exists('wpc_ua_is_mobile')) {
            return wpc_ua_is_mobile();
        }

        if (!empty($_GET['simulate_mobile'])) {
            return true;
        }

        if (isset($_SERVER['HTTP_USER_AGENT'])) {
            $userAgent = strtolower($_SERVER['HTTP_USER_AGENT']);

            $mobileKeywords = ['android', 'iphone', 'ipad', 'windows phone', 'blackberry', 'tablet', 'mobile'];

            foreach ($mobileKeywords as $keyword) {
                if (strpos($userAgent, $keyword) !== false) {
                    return true;
                }
            }
        }

        return false;
    }

    public function setMobile()
    {
        self::$isMobile = true;
        self::$retinaEnabled = false;
        self::$isRetina = '0';
    }

    public static function wpc_deploy_combined($settings_override = null)
    {
        return wpc_cf_deploy_combined($settings_override);
    }

    public static $concealGuardNeedsRelease = false;

    public static function wpc_note_conceal_guard($css)
    {
        $css = (string) $css;
        if (strpos($css, 'conceal-guard') !== false && strpos($css, 'wpc-css-live') !== false) {
            self::$concealGuardNeedsRelease = true;
        }

        return $css;
    }

    public static function set_park_allowed($allowed)
    {
        $was = self::$parkAllowed;
        self::$parkAllowed = (bool) $allowed;

        return $was;
    }

    private static $lscwpKeepInlineArmed = false;

    public static function wpc_lscwp_keep_inline_on()
    {
        $on = function_exists('wpc_policy_cohort') && wpc_policy_cohort('lscwp_keep_inline') === 1;

        return (bool) apply_filters('wpc_lscwp_keep_inline', $on);
    }

    public static function wpc_lscwp_keep_inline_arm($parkAllowed)
    {
        try {
            if (self::$lscwpKeepInlineArmed) {
                return true;
            }
            if (!$parkAllowed || !defined('LSCWP_V') || !function_exists('add_filter') || !self::wpc_lscwp_keep_inline_on()) {
                return false;
            }
            add_filter('litespeed_optm_css_comb_ext_inl', [__CLASS__, 'wpc_lscwp_comb_ext_inl_off'], 99);
            self::$lscwpKeepInlineArmed = true;

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function wpc_lscwp_comb_ext_inl_off($combine)
    {
        return false;
    }

    public static function wpc_lscwp_own_styles_arm()
    {
        try {
            if (!defined('LSCWP_V') || !function_exists('add_filter') || !apply_filters('wpc_lscwp_own_styles_exclude', true)) {
                return false;
            }
            add_filter('litespeed_optimize_css_excludes', [__CLASS__, 'wpc_lscwp_own_styles_excluded'], 99);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function wpc_lscwp_own_styles_excluded($excludes)
    {
        if (!is_array($excludes)) {
            $excludes = is_string($excludes) && trim($excludes) !== '' ? preg_split('/\R/', $excludes) : [];
        }
        $excludes[] = 'id="wpc-';
        if (function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('lscwp-css-exclude', ['n' => count($excludes)], true);
        }

        return $excludes;
    }

    public static function set_kept_families(array $families)
    {
        $was = self::$keptFamilies;
        self::$keptFamilies = $families;
        self::$keptFamilyInlineBytes = 0;
        self::$etcacheInlineBytes = 0;

        return $was;
    }

    public static function wpc_kept_family_sheet($fullTag)
    {
        if (self::$keptFamilies === [] || !class_exists('wps_ic_js_delay_v3')
            || !preg_match('/\bhref\s*=\s*(["\'])(.*?)\1/is', (string) $fullTag, $href)) {
            return false;
        }
        return wps_ic_js_delay_v3::wpc_safe_delay_owns_sheet(self::$keptFamilies, $href[2]) !== '';
    }

    private static $keptFamilyInlineBytes = 0;

    private static function wpc_link_attrs($tag)
    {
        $tag = (string) $tag;
        if (!preg_match('/^<link\b/i', $tag)) {
            return null;
        }
        $attrs = [];
        $at = 5;
        while (preg_match('/\G[\s\/]*([^\s"\'>\/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/', $tag, $m, 0, $at)) {
            $name = strtolower($m[1]);
            if (!isset($attrs[$name])) {
                $value = isset($m[4]) && $m[4] !== '' ? $m[4] : (isset($m[3]) && $m[3] !== '' ? $m[3] : (isset($m[2]) ? $m[2] : ''));
                $attrs[$name] = html_entity_decode($value, ENT_QUOTES);
            }
            $at += strlen($m[0]);
        }
        return $attrs;
    }

    public static function wpc_family_sheet_rebase($css, $href)
    {
        $css = (string) $css;
        if (!preg_match('/url\(|@import|image-set\(|src\(|image\(|expression\(/i', $css)) {
            return $css;
        }
        if (!class_exists('wps_cdn_rewrite') || !method_exists('wps_cdn_rewrite', 'wpc_rebase_css_refs')) {
            return null;
        }
        $u = parse_url(trim((string) $href));
        if (!is_array($u) || !isset($u['path']) || $u['path'] === '' || $u['path'][0] !== '/' || isset($u['user']) || isset($u['pass'])) {
            return null;
        }
        $scheme = isset($u['scheme']) ? strtolower($u['scheme']) : '';
        if ($scheme !== '' && $scheme !== 'http' && $scheme !== 'https') {
            return null;
        }
        if (!isset($u['host']) || $u['host'] === '') {
            if ($scheme !== '' || !function_exists('home_url')) {
                return null;
            }
            $home = parse_url((string) home_url('/'));
            if (!is_array($home) || empty($home['host'])) {
                return null;
            }
            $u['host'] = $home['host'];
            $u['port'] = isset($home['port']) ? $home['port'] : null;
        }
        $origin = ($scheme !== '' ? $scheme . ':' : '') . '//' . strtolower($u['host']) . (!empty($u['port']) ? ':' . (int) $u['port'] : '');
        $based = wps_cdn_rewrite::wpc_rebase_css_refs($css, $u['path'], $origin, true);
        return is_string($based) ? $based : null;
    }

    public static function wpc_kept_family_sheet_inline($fullTag)
    {
        return self::wpc_local_sheet_inline($fullTag, 'wpc_kept_family_sheet_inline', false);
    }

    public static function wpc_consent_sheet_inline($fullTag)
    {
        return self::wpc_local_sheet_inline($fullTag, 'wpc_consent_css_inline', true);
    }

    private static function wpc_sheet_inline_refusal($fullTag, $attrs)
    {
        if (function_exists('wpc_css_opt_out') && wpc_css_opt_out($fullTag)) {
            return 'excluded';
        }
        return isset($attrs['onload']) || isset($attrs['disabled']) || isset($attrs['integrity']) ? 'unsupported' : '';
    }

    private static function wpc_local_sheet_inline($fullTag, $filter, $keepId)
    {
        try {
            $fullTag = (string) $fullTag;
            if (!function_exists('apply_filters') || !apply_filters($filter, true)
                || !class_exists('wps_ic_asset_version')) {
                return '';
            }
            $a = self::wpc_link_attrs($fullTag);
            if (!is_array($a) || !isset($a['rel'], $a['href']) || strtolower(trim($a['rel'])) !== 'stylesheet'
                || trim($a['href']) === '' || self::wpc_sheet_inline_refusal($fullTag, $a) !== '') {
                return '';
            }
            $href = trim($a['href']);
            $file = wps_ic_asset_version::local_path($href);
            if ($file === '' || strtolower(substr($file, -4)) !== '.css') {
                return '';
            }
            $size = (int) @filesize($file);
            if ($size <= 0 || $size > 65536 || self::$keptFamilyInlineBytes + $size > 98304) {
                return '';
            }
            $css = @file_get_contents($file);
            if (!is_string($css) || trim($css) === '' || stripos($css, '</style') !== false || stripos($css, '@import') !== false) {
                return '';
            }
            $css = (string) preg_replace('/^\xEF\xBB\xBF/', '', $css);
            $css = (string) preg_replace('/^\s*@charset\s+[^;]+;/i', '', $css);
            $css = self::wpc_family_sheet_rebase($css, $href);
            if (!is_string($css) || trim($css) === '' || stripos($css, '</style') !== false) {
                return '';
            }
            $attrs = ' data-wpc-family-inline="' . htmlspecialchars(basename((string) parse_url($href, PHP_URL_PATH)), ENT_QUOTES) . '"';
            if ($keepId && isset($a['id']) && trim($a['id']) !== '') {
                $attrs .= ' id="' . htmlspecialchars(trim($a['id']), ENT_QUOTES) . '"';
            }
            $media = isset($a['media']) ? trim($a['media']) : '';
            if ($media !== '' && strtolower($media) !== 'all') {
                $attrs .= ' media="' . htmlspecialchars($media, ENT_QUOTES) . '"';
            }
            self::$keptFamilyInlineBytes += $size;
            return '<style' . $attrs . '>' . $css . '</style>';
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function crit_payload_present($css)
    {
        if (!is_string($css) || trim($css) === '') {
            return false;
        }
        if (stripos($css, '@font-face') !== false && apply_filters('wpc_crit_faces_split', true)) {
            $rest = preg_replace('#@font-face\s*\{[^{}]*\}#i', '', $css);
            if (is_string($rest)) {
                $css = $rest;
            }
        }

        return trim((string) preg_replace('#/\*.*?\*/#s', '', $css)) !== '';
    }

    public static function wpc_build_crit_style_tag($attrs, $payload)
    {
        $payload = (string) $payload;

        if (method_exists(get_called_class(), 'wpc_css_requote_urls')) {
            $payload = self::wpc_css_requote_urls($payload);
        }

        $carrier = '';
        if (stripos($payload, '@font-face') !== false && apply_filters('wpc_crit_faces_split', true)) {
            $faces = [];
            $rest = preg_replace_callback('#@font-face\s*\{[^{}]*\}#i', function ($m) use (&$faces) {
                $faces[] = $m[0];
                return '';
            }, $payload);
            if (is_string($rest) && !empty($faces)) {
                $carrier = '<style type="text/css" id="wpc-crit-faces">' . implode('', $faces) . '</style>';
                $payload = $rest;
            }
        }

        if (!self::crit_payload_present($payload)) {
            if (function_exists('wpc_cache_first_log') && function_exists('get_transient') && !get_transient('wpc_crit_empty22')) {
                set_transient('wpc_crit_empty22', 1, 600);
                wpc_cache_first_log('crit-tag-empty', '', '', ['attrs' => substr((string) $attrs, 0, 80)]);
            }
            return $carrier;
        }
        $gen = '';
        if (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_rum_server_stamps')) {
            $stamps = wps_cdn_rewrite::wpc_rum_server_stamps();
            if (is_array($stamps) && isset($stamps['gen_uuid']) && is_string($stamps['gen_uuid']) && preg_match('/^[a-f0-9-]{8,64}$/i', $stamps['gen_uuid'])) {
                $gen = ' data-wpc-gen="' . $stamps['gen_uuid'] . '"';
            }
        }
        return $carrier . '<style type="text/css" ' . $attrs . $gen . '>' . $payload . '</style>';
    }

    public static function wpc_unbacked_font_families($html, $output = '', $extra = [])
    {
        try {
            if (!apply_filters('wpc_unbacked_family_gate', true)) {
                return [];
            }
            $hay = (string) $html . (string) $output;

            $cands = isset($GLOBALS['wpc_dropped_third_party_font_families']) && is_array($GLOBALS['wpc_dropped_third_party_font_families']) ? $GLOBALS['wpc_dropped_third_party_font_families'] : [];
            foreach ((array) $extra as $e) {
                $e = strtolower(trim((string) $e, " \t\"'"));
                if ($e !== '') {
                    $cands[$e] = 1;
                }
            }
            if (preg_match_all('/@font-face\s*\{[^{}]*font-family\s*:\s*["\']?([^"\';}]+?)\s+Fallback["\']?\s*;/i', $hay, $fbm)) {
                foreach ($fbm[1] as $f) {
                    $cands[strtolower(trim($f))] = 1;
                }
            }
            if (preg_match_all('/<style\b[^>]*\bid=(["\'])wpc-font-subsets\1[^>]*>(.*?)<\/style>/is', $hay, $sbm)) {
                foreach ($sbm[2] as $sb) {
                    if (preg_match_all('/@font-face\s*\{[^{}]*font-family\s*:\s*["\']?([^"\';}]+)/i', $sb, $sf)) {
                        foreach ($sf[1] as $f) {
                            $cands[strtolower(trim($f, " \t\"'"))] = 1;
                        }
                    }
                }
            }
            if (!$cands) {
                return [];
            }
            $links = '';
            $svc = false;
            if (preg_match_all('/<link\b[^>]*href=["\']([^"\']+)["\'][^>]*>/i', $hay, $lm)) {
                foreach ($lm[1] as $u) {
                    $u = html_entity_decode($u);
                    $h = strtolower((string) parse_url($u, PHP_URL_HOST));
                    if ($h === 'fonts.googleapis.com' || $h === 'fonts.bunny.net') {
                        $links .= ' ' . strtolower($u);
                    } elseif ($h !== '' && preg_match('/(^|\.)(typekit\.net|typekit\.com|fonts\.net|typography\.com|cdnfonts\.com|fontawesome\.com|fonts\.adobe\.com)$/', $h)) {
                        $svc = true;
                    }
                }
            }
            if ($svc) {
                return [];
            }
            $decl = preg_replace('/<style\b[^>]*\bid=(["\'])(?:wpc-font-subsets|wpc-font-fallbacks)\1[^>]*>.*?<\/style>/is', '', $hay);
            if (!is_string($decl)) {
                $decl = $hay;
            }
            $linked = self::wpc_linked_face_families($html);
            $out = [];
            foreach (array_keys($cands) as $fam) {
                $fam = strtolower(trim((string) $fam));
                if ($fam === '' || isset($linked[$fam])) {
                    continue;
                }
                $plus = str_replace(' ', '+', $fam);
                if ($links !== '' && (strpos($links, 'family=' . $plus) !== false || strpos($links, '|' . $plus) !== false
                    || strpos($links, 'family=' . rawurlencode($fam)) !== false || strpos($links, 'family=' . $fam) !== false
                    || strpos($links, '%7c' . $plus) !== false)) {
                    continue;
                }
                $q = preg_quote($fam, '/');
                if (preg_match_all('/@font-face\s*\{[^{}]*font-family\s*:\s*["\']?' . $q . '["\']?\s*;[^{}]*src\s*:[^{}]*url\(\s*["\']?([^"\')\s]+)/i', $decl, $dm)) {
                    $ok = false;
                    foreach ($dm[1] as $u) {
                        if (stripos($u, 'data:') === 0 || !function_exists('wpc_font_carrier_host_allowed') || wpc_font_carrier_host_allowed($u)) {
                            $ok = true;
                            break;
                        }
                    }
                    if ($ok) {
                        continue;
                    }
                }
                $out[$fam] = 1;
            }
            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    private static $linkedFaceFamiliesCache = null;
    public static function wpc_linked_face_families($html)
    {
        if (self::$linkedFaceFamiliesCache !== null) {
            return self::$linkedFaceFamiliesCache;
        }
        $fams = [];
        try {
            if (!defined('ABSPATH') || !is_string($html)
                || !preg_match_all('/<link\b[^>]*href=(["\'])([^"\']+\.css(?:\?[^"\']*)?)\1[^>]*>/i', $html, $lm)) {
                return self::$linkedFaceFamiliesCache = $fams;
            }
            $n = 0;
            foreach ($lm[2] as $href) {
                if ($n++ >= 64) {
                    break;
                }
                $pu = parse_url(html_entity_decode($href));
                $h = isset($pu['host']) ? strtolower((string) $pu['host']) : '';
                if ($h !== '' && function_exists('wpc_font_carrier_host_allowed') && !wpc_font_carrier_host_allowed('https://' . $h . '/x.css')) {
                    continue;
                }
                $path = isset($pu['path']) ? (string) $pu['path'] : '';
                if (!preg_match('#^/(?:wp-content|wp-includes)/#', $path) || strpos($path, '..') !== false) {
                    continue;
                }
                $fp = rtrim(ABSPATH, '/') . $path;
                if (wpc_install_file_real($fp) === '') {
                    continue;
                }
                $sz = @is_readable($fp) ? (int) @filesize($fp) : 0;
                if ($sz <= 0 || $sz > 1048576) {
                    continue;
                }
                $key = 'wpc_lff25_' . md5($fp . '|' . $sz . '|' . (int) @filemtime($fp));
                $c = function_exists('get_transient') ? get_transient($key) : false;
                if (!is_array($c)) {
                    $c = [];
                    $css = (string) @file_get_contents($fp);
                    if (stripos($css, '@font-face') !== false && preg_match_all('/@font-face\s*\{[^{}]*\}/is', $css, $fb)) {
                        foreach ($fb[0] as $blk) {
                            if (preg_match('/font-family\s*:\s*["\']?([^"\';}]+)/i', $blk, $f) && preg_match('/src\s*:[^{}]*url\(/i', $blk)) {
                                $c[strtolower(trim($f[1]))] = 1;
                            }
                        }
                    }
                    if (function_exists('set_transient')) {
                        set_transient($key, $c, 86400);
                    }
                }
                foreach ($c as $k => $v) {
                    $fams[$k] = 1;
                }
            }
        } catch (\Throwable $e) {
        }
        return self::$linkedFaceFamiliesCache = $fams;
    }

    public static function wpc_early_gesture_arm_tag($queue = false, $plan = false)
    {
        $trusted = function_exists('wpc_policy_cohort') && wpc_policy_cohort('delay_trusted');
        $own = function_exists('wpc_policy_cohort') && wpc_policy_cohort('own_scripts_after_load') === 1;
        $fact = !$own && function_exists('wpc_policy_cohort') && wpc_policy_cohort('release_needs_gesture') === 1 ? 'window.wpcGestureSeen=1;' : '';
        $wake = $own ? 'if(!e||!e.__wpcOwn){window.wpcGestureSeen=1;window.wpcOwnScriptsStart&&window.wpcOwnScriptsStart(1)}' : '';
        $noGesture = $queue ? 'if(!e||e.__wpcOwn){window.wpcReleaseScriptQueue&&window.wpcReleaseScriptQueue();return;}' : '';
        $live = function_exists('wpc_menu_toggle_live_on') && wpc_menu_toggle_live_on();
        $click = 'window.addEventListener("click",function(e){try{if(window.wpcHamburgerState)return;var t=e.target&&e.target.closest?e.target.closest(".elementor-menu-toggle"):null;if(!t)return;if(d.hasAttribute("data-wpc-early-tap")){d.removeAttribute("data-wpc-early-tap");return}var i=Array.prototype.indexOf.call(document.querySelectorAll(".elementor-menu-toggle"),t);d.setAttribute("data-wpc-early-tap",Math.round(performance.now())+":"+(i<0?0:i))}catch(x){}},{capture:!0,passive:!0});';
        $defer = $live ? 'if(!r&&e&&window.wpcTapDefer&&window.wpcTapDefer(e,"h",function(){a(e,1)}))return;' : '';
        $later = self::wpc_press_after_js() . 'c=function(){try{d.classList.add("wpc-bgl255")}catch(x){}},p=function(e,r){if(r){c();return}pP(e,c)},';
        $planNote = $plan ? 'if(e&&e.isTrusted===!0&&/^(?:pointerdown|keydown|touchstart|wheel|click)$/.test(e.type)){window.wpcPlanGesture=1;window.wpcReleasePlanInteraction&&window.wpcReleasePlanInteraction();}' : '';
        if ($trusted) {
            return '<script id="wpc-bgl255-arm" data-nodefer="1">(function(){var d=document.documentElement,f=0,H=["scroll","mousemove"],K=["pointerdown","keydown","touchstart","wheel","click"],L=H.concat(K),' . $later
                . 'u=function(l){l.forEach(function(e){try{window.removeEventListener(e,a,!0)}catch(x){}})},'
                . 'a=function(e,r){' . $planNote . $noGesture . 'if(e&&e.isTrusted===!1)return;var h=!e||H.indexOf(e.type)>-1;if(!h)window.wpcHardSeen=1;' . $wake . $defer . 'if(!h)u(K);if(f)return;f=1;' . $fact
                    . 'p(e,r);u(H)};'
                . $click
                . 'if(' . ($queue ? 'false&&' : '') . '(window.pageYOffset||d.scrollTop||0)>0){a();K.forEach(function(e){window.addEventListener(e,a,{passive:!0,capture:!0})});return}L.forEach(function(e){window.addEventListener(e,a,{passive:!0,capture:!0})});window.addEventListener("pageshow",function(e){e&&e.persisted&&a()},{once:!0})})();</script>';
        }
        if ($plan) {
            return '<script id="wpc-bgl255-arm" data-nodefer="1">(function(){var d=document.documentElement,f=0,K=["pointerdown","keydown","touchstart","wheel","click"],H=["scroll","mousemove"],L=K.concat(H),' . $later
                . 'u=function(l){l.forEach(function(e){try{window.removeEventListener(e,a,!0)}catch(x){}})},'
                . 'a=function(e,r){' . $planNote . 'if(window.wpcPlanGesture)u(K);' . $noGesture . $wake . $defer . 'if(f)return;f=1;' . $fact
                    . 'p(e,r);u(H)};'
                . $click
                . 'if(' . ($queue ? 'false&&' : '') . '(window.pageYOffset||d.scrollTop||0)>0){a();L=K}L.forEach(function(e){window.addEventListener(e,a,{passive:!0,capture:!0})});window.addEventListener("pageshow",function(e){e&&e.persisted&&a()},{once:!0})})();</script>';
        }
        return '<script id="wpc-bgl255-arm" data-nodefer="1">(function(){var d=document.documentElement,f=0,L=["pointerdown","keydown","touchstart","wheel","scroll","mousemove"],' . $later . 'a=function(e,r){' . $noGesture . $wake . $defer . 'if(f)return;f=1;' . $fact
            . 'p(e,r);L.forEach(function(e){try{window.removeEventListener(e,a,!0)}catch(x){}})};'
            . $click
            . 'if(' . ($queue ? 'false&&' : '') . '(window.pageYOffset||d.scrollTop||0)>0){a();return}L.forEach(function(e){window.addEventListener(e,a,{passive:!0,capture:!0})});window.addEventListener("pageshow",function(e){e&&e.persisted&&a()},{once:!0})})();</script>';
    }

    public static function wpc_early_gesture_arm_queue($html)
    {
        if (strpos((string) $html, 'wpc-bgl255-arm') === false) {
            return $html;
        }
        if (!preg_match('#^<script[^>]*>(.*)</script>$#s', self::wpc_early_gesture_arm_tag(), $from)
            || !preg_match('#^<script[^>]*>(.*)</script>$#s', self::wpc_early_gesture_arm_tag(true), $to)) {
            return $html;
        }
        $queued = preg_replace_callback('#(<script\b(?=[^>]*\bid=["\']wpc-bgl255-arm["\'])[^>]*>)(.*?)</script>#is', function ($m) use ($from, $to) {
            return $m[2] === $from[1] ? $m[1] . $to[1] . '</script>' : $m[0];
        }, $html);
        return is_string($queued) ? $queued : $html;
    }

    public static function wpc_early_gesture_arm_plan($html, $queue, $nonce = '')
    {
        $plan = self::wpc_early_gesture_arm_tag($queue, true);
        $stamp = function ($tag) use ($nonce) {
            return $nonce !== '' && class_exists('wps_ic_js_delay_v3') ? wps_ic_js_delay_v3::wpc_nonce_stamp($tag, $nonce) : $tag;
        };
        if (stripos($html, 'wpc-bgl255-arm') !== false) {
            $normal = [
                self::wpc_early_gesture_arm_tag(false),
                self::wpc_early_gesture_arm_tag(true),
            ];
            return preg_replace_callback('#<script\b(?=[^>]*\bid=["\']wpc-bgl255-arm["\'])[^>]*>.*?</script>#is', function ($tag) use ($normal, $plan, $stamp) {
                foreach ($normal as $arm) {
                    if (substr($tag[0], strpos($tag[0], '>')) === substr($arm, strpos($arm, '>'))) {
                        return $stamp(substr($tag[0], 0, strpos($tag[0], '>')) . substr($plan, strpos($plan, '>')));
                    }
                }
                return $tag[0];
            }, $html, 1) ?? $html;
        }
        $plan = $stamp($plan);
        return preg_replace_callback('/<head\b' . self::TAG_TAIL . '/i', function ($head) use ($plan) {
            return $head[0] . $plan;
        }, $html, 1) ?? $html;
    }

    public static function wpc_press_after_js($mark = true)
    {
        return 'pT=window.setTimeout,pQ=window.requestAnimationFrame,'
            . 'pP=function(e,c,L){if(!e||e.isTrusted!==!0||!/^(?:pointerdown|touchstart)$/.test(e.type)){c();return}' . ($mark ? 'window.wpcGestureSeen=1;' : '') . 'if(typeof window.wpcAfterInput==="function"){window.wpcAfterInput(c,e,L);return}'
            . 'var o=0,q=0,n=["pointercancel","touchcancel","dragstart","scroll","wheel","keydown","contextmenu"],'
            . 'z=function(r){if(o)return;o=1;try{window.removeEventListener("click",F,!1);window.removeEventListener("click",k,!0);window.removeEventListener("pointerup",w,!0);n.forEach(function(t){window.removeEventListener(t,h,!0)})}catch(x){}'
            . 'try{if(window.wpcMenuLiveIq&&typeof window.wpcMenuLiveChk==="function")window.wpcMenuLiveChk()}catch(x){}'
            . 'if(!L){c();return}var g=0,j=function(){if(!g){g=1;c()}};if(r===1||!pQ){pT.call(window,j,0)}else{pQ.call(window,function(){pT.call(window,j,0)});pT.call(window,j,250)}},'
            . 'F=function(){if(q||o)return;q=1;if(pQ){pQ.call(window,function(){z(1)})}else{pT.call(window,z,0)}},'
            . 'h=function(){z()},'
            . 'k=function(){try{window.removeEventListener("click",k,!0)}catch(x){}F()},'
            . 'w=function(){try{window.removeEventListener("pointerup",w,!0)}catch(x){}F();pT.call(window,z,120)};'
            . 'window.addEventListener("click",F,{passive:!0});window.addEventListener("click",k,{passive:!0,capture:!0});window.addEventListener("pointerup",w,{passive:!0,capture:!0});n.forEach(function(t){window.addEventListener(t,h,{passive:!0,capture:!0})});pT.call(window,z,1500)},';
    }

    public static function wpc_extract_device_mode_css($css)
    {
        $out = '';
        $css = (string) $css;
        if ($css === '' || (stripos($css, 'device-mode') === false && stripos($css, ':after') === false && stripos($css, '::after') === false)) {
            return '';
        }
        $sel = '(?:#elementor-device-mode|body)\s*::?after\s*\{[^{}]*\bcontent\s*:\s*["\'][a-z_]+["\'][^{}]*\}';
        $rest = preg_replace_callback('/@media[^{}]*\{\s*' . $sel . '\s*\}/i', function ($m) use (&$out) {
            $out .= $m[0];
            return '';
        }, $css);
        if (!is_string($rest)) {
            $rest = $css;
        }
        if (preg_match_all('/' . $sel . '/i', $rest, $bm)) {
            $out = implode('', $bm[0]) . $out;
        }
        return strlen($out) > 4096 ? '' : $out;
    }

    public static function wpc_device_mode_css_from_sheet($href)
    {
        try {
            if (!defined('ABSPATH')) {
                return '';
            }
            $pu = parse_url(html_entity_decode((string) $href));
            $h = isset($pu['host']) ? strtolower((string) $pu['host']) : '';
            if ($h !== '' && function_exists('wpc_font_carrier_host_allowed') && !wpc_font_carrier_host_allowed('https://' . $h . '/x.css')) {
                return '';
            }
            $path = isset($pu['path']) ? (string) $pu['path'] : '';
            if (!preg_match('#^/(?:wp-content|wp-includes)/#', $path) || strpos($path, '..') !== false) {
                return '';
            }
            $fp = rtrim(ABSPATH, '/') . $path;
            if (wpc_install_file_real($fp) === '') {
                return '';
            }
            $sz = @is_readable($fp) ? (int) @filesize($fp) : 0;
            if ($sz <= 0 || $sz > 2097152) {
                return '';
            }
            $key = 'wpc_dm33_' . md5($fp . '|' . $sz . '|' . (int) @filemtime($fp));
            $c = function_exists('get_transient') ? get_transient($key) : false;
            if (!is_string($c)) {
                $c = self::wpc_extract_device_mode_css((string) @file_get_contents($fp));
                if (function_exists('set_transient')) {
                    set_transient($key, $c, 86400);
                }
            }
            return $c;
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function wpc_sheet_root_vars($css)
    {
        $out = [];
        $css = (string) $css;
        if ($css === '' || strpos($css, '--') === false) {
            return $out;
        }

        $media = [];
        $len = strlen($css);
        if (preg_match_all('/@media\s*([^{]+)\{/i', $css, $mm, PREG_OFFSET_CAPTURE)) {
            foreach ($mm[0] as $k => $hit) {
                $start = $hit[1] + strlen($hit[0]);
                $depth = 1;
                $pos = $start;
                while ($pos < $len && $depth > 0) {
                    $c = $css[$pos];
                    if ($c === '{') { $depth++; } elseif ($c === '}') { $depth--; }
                    $pos++;
                }
                $media[] = [$start, $pos, trim($mm[1][$k][0])];
            }
        }
        if (!preg_match_all('/(?:(?<=[{};])|^)\s*((?::root|html|body)(?:\s*,\s*(?::root|html|body))*)\s*\{([^{}]*)\}/i', $css, $rm, PREG_OFFSET_CAPTURE)) {
            return $out;
        }
        foreach ($rm[2] as $k => $body) {
            if (strpos($body[0], '--') === false) {
                continue;
            }
            $at = $body[1];
            $q = '';
            $span = PHP_INT_MAX;
            foreach ($media as $m) {
                if ($at > $m[0] && $at < $m[1] && ($m[1] - $m[0]) < $span) { $span = $m[1] - $m[0]; $q = $m[2]; }
            }
            $sel = preg_replace('/\s+/', '', $rm[1][$k][0]);
            if (preg_match_all('/(--[A-Za-z0-9_-]+)\s*:\s*([^;{}]+)/', $body[0], $dm)) {
                foreach ($dm[1] as $i => $name) {
                    if (count($out) >= 600) { break 2; }
                    $val = trim($dm[2][$i]);
                    if ($val === '' || stripos($val, 'url(') !== false || strlen($val) > 400) {
                        continue;
                    }
                    $out[$name][] = [$q, $sel, $val];
                }
            }
        }
        return $out;
    }

    public static function wpc_sheet_root_vars_cached($href)
    {
        try {
            if (!defined('ABSPATH')) {
                return [];
            }
            $pu = parse_url(html_entity_decode((string) $href));
            $h = isset($pu['host']) ? strtolower((string) $pu['host']) : '';
            if ($h !== '' && function_exists('wpc_font_carrier_host_allowed') && !wpc_font_carrier_host_allowed('https://' . $h . '/x.css')) {
                return [];
            }
            $path = isset($pu['path']) ? (string) $pu['path'] : '';
            if (!preg_match('#^/(?:wp-content|wp-includes)/#', $path) || strpos($path, '..') !== false) {
                return [];
            }
            $fp = rtrim(ABSPATH, '/') . $path;
            if (wpc_install_file_real($fp) === '') {
                return [];
            }
            $sz = @is_readable($fp) ? (int) @filesize($fp) : 0;
            if ($sz <= 0 || $sz > 2097152) {
                return [];
            }
            $key = 'wpc_cv35_' . md5($fp . '|' . $sz . '|' . (int) @filemtime($fp));
            $c = function_exists('get_transient') ? get_transient($key) : false;
            if (!is_array($c)) {
                $c = self::wpc_sheet_root_vars((string) @file_get_contents($fp));
                if (function_exists('set_transient')) {
                    set_transient($key, $c, 86400);
                }
            }
            return $c;
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function wpc_strip_family_faces($css, $fams, $where = 'faces')
    {
        if (!is_string($css) || $css === '' || !is_array($fams) || !$fams || stripos($css, '@font-face') === false) {
            return $css;
        }
        $n = 0;
        $out = preg_replace_callback('/@font-face\s*\{[^{}]*\}/is', function ($m) use ($fams, &$n) {
            if (!preg_match('/font-family\s*:\s*["\']?([^"\';}]+)/i', $m[0], $f)) {
                return $m[0];
            }
            $fam = strtolower(trim($f[1]));
            if (substr($fam, -9) === ' fallback') {
                $fam = substr($fam, 0, -9);
            }
            if (isset($fams[$fam])) {
                $n++;
                return '';
            }
            return $m[0];
        }, $css);
        if (!is_string($out)) {
            return $css;
        }

        if ($n > 0 && function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('font-family-unbacked', [(string) $where => $n, 'fams' => substr(implode(',', array_keys($fams)), 0, 120)], true);
        }
        return $out;
    }

    public static function wpc_combined_crit_selectors($css)
    {
        $out = [];
        if (!is_string($css) || $css === '') {
            return $out;
        }
        $css = preg_replace('#/\*.*?\*/#s', '', $css);
        $css = preg_replace('/@font-face\s*\{[^{}]*\}/is', '', $css);
        if (!is_string($css)) {
            return $out;
        }
        if (preg_match_all('/(?:^|[{}])\s*([^{}@;]{2,300}?)\s*\{/s', $css, $m)) {
            foreach ($m[1] as $s) {
                $s = strtolower(preg_replace('/\s+/', ' ', trim($s)));
                if ($s !== '' && $s[0] !== '@') {
                    $out[$s] = 1;
                }
            }
        }
        return $out;
    }

    public static function wpc_combined_crit_coverage($cmb, $cmbFile, $exists)
    {
        try {
            if (!apply_filters('wpc_cmb_coverage_gate', true) || !is_array($exists)
                || empty($exists['desktop']) || empty($exists['mobile'])) {
                return '';
            }
            $d = (string) $exists['desktop'];
            $mo = (string) $exists['mobile'];
            $key = 'wpc_cmbcov26_' . md5($cmbFile . '|' . (int) @filesize($cmbFile) . '|' . (int) @filemtime($cmbFile)
                . '|' . (int) @filesize($d) . '|' . (int) @filemtime($d) . '|' . (int) @filesize($mo) . '|' . (int) @filemtime($mo));
            $cached = function_exists('get_transient') ? get_transient($key) : false;
            if (is_string($cached)) {
                return $cached === 'ok' ? '' : $cached;
            }
            $sc = self::wpc_combined_crit_selectors($cmb);
            $sd = self::wpc_combined_crit_selectors((string) @file_get_contents($d));
            $sm = self::wpc_combined_crit_selectors((string) @file_get_contents($mo));
            $why = '';
            if ($sc && $sd) {
                $missD = array_diff_key($sd, $sc);
                $missM = $sm ? array_diff_key($sm, $sc) : [];
                $shared = array_intersect_key($missD, $sm);
                if (count($shared) > 0) {
                    $why = 'shared' . count($shared);
                } elseif (count($missD) > 0.1 * count($sd) || ($sm && count($missM) > 0.1 * count($sm))) {
                    $why = 'd' . count($missD) . 'm' . count($missM);
                }
            }
            if (function_exists('set_transient')) {
                set_transient($key, $why === '' ? 'ok' : $why, 6 * 3600);
            }
            return $why;
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function wpc_ucss_conceal_ms()
    {
        if (apply_filters('wpc_conceal_guard', true) === false) {
            return 0;
        }

        if (function_exists('get_transient') && get_transient('wpc_ucss_failing')) {
            return 0;
        }
        $ms = (int) apply_filters('wpc_conceal_release_ms', 2500);
        if ($ms < 0) {
            $ms = 0;
        }
        return $ms > 10000 ? 10000 : $ms;
    }

    public static function wpc_ucss_boot_fallback_ms()
    {
        if (apply_filters('wpc_ucss_boot_fallback', true) === false) {
            return 0;
        }
        $settle = self::wpc_ucss_conceal_ms();
        if ($settle <= 0) {
            $settle = 2000;
        }
        $ms = (int) apply_filters('wpc_ucss_boot_fallback_ms', $settle);
        if ($ms < 0) {
            $ms = 0;
        }
        return $ms > 10000 ? 10000 : $ms;
    }

    public static function wpc_ucss_boot_js($unparkParked = true)
    {
        $ms = self::wpc_ucss_conceal_ms();
        $fallbackMs = $unparkParked ? self::wpc_ucss_boot_fallback_ms() : 0;

        $nt = function_exists('wpc_policy_cohort') && wpc_policy_cohort('swap_no_transition') === 1;
        $pace = $nt && function_exists('wpc_lever_num') ? (int) wpc_lever_num('loader_pace_ms', 0, 0, 4000) : 0;
        $ntLink = $nt ? 'nl(e);' : '';
        $ntStyle = $nt ? 'no();' : '';
        $ntEnd = $nt ? 'ne()' : '';
        $ntJs = $nt
            ? 'var N=window.wpcNt=window.wpcNt||{g:0,h:0},R=window.requestAnimationFrame;'
            . 'function no(){N.g++;if(N.s)return;try{var s=document.createElement("style");s.id="wpc-swap-no-transition";s.textContent="html.wpc-nt *,html.wpc-nt *::before,html.wpc-nt *::after{transition:none!important}";(document.head||d).appendChild(s);N.s=s;N.t=setTimeout(nf,4e3);d.classList.add("wpc-nt")}catch(x){}}'
            . 'function nf(){var s=N.s;if(!s)return;N.s=null;N.h=0;clearTimeout(N.t);try{s.parentNode&&s.parentNode.removeChild(s)}catch(x){}try{d.classList.remove("wpc-nt")}catch(x){}}'
            . ($pace > 0
                ? 'function ne(){if(!N.s)return;var k=++N.g,z=function(){k===N.g&&!N.h&&nf()};clearTimeout(N.w);N.w=setTimeout(function(){N.w=0;if(k!==N.g)return;if(R){R(function(){R(z)})}else{z()}},' . $pace . ')}'
                : 'function ne(){if(!N.s)return;var k=++N.g,z=function(){k===N.g&&!N.h&&nf()};if(R){R(function(){R(z)})}else{setTimeout(z,100)}}')
            . 'function nl(e){N.h++;no();var l=function(){N.h>0&&N.h--;ne()};e.addEventListener("load",l,{once:!0});e.addEventListener("error",l,{once:!0})}'
            . 'document.addEventListener("load",function(e){var t=e&&e.target;if(t&&t.tagName==="LINK"&&(t.hasAttribute("data-wpc-rest")||t.hasAttribute("data-wpc-ucss")||t.hasAttribute("onload")&&(/^stylesheet$/i.test(t.getAttribute("rel")||"")||/^preload$/i.test(t.getAttribute("rel")||"")&&/^style$/i.test(t.getAttribute("as")||""))))no(),ne()},!0);'
            : '';
        $unpark = $fallbackMs > 0
            ? 'function u(){var p=document.querySelectorAll(\'link[rel="wpc-stylesheet"],style[type="wpc-stylesheet"]\');for(var i=0;i<p.length;i++){var e=p[i];if(e.id&&e.id.indexOf("wpc-")===0){continue}try{if(e.tagName.toLowerCase()==="link"){' . $ntLink . 'e.setAttribute("rel","stylesheet")}else{' . $ntStyle . 'e.setAttribute("type","text/css")}}catch(x){}}try{d.classList.add("wpc-bgl255")}catch(x){}' . $ntEnd . '}'
            : 'function u(){}';
        if ($fallbackMs > 0 && function_exists('wpc_policy_cohort') && wpc_policy_cohort('css_order')) {
            $unpark = 'function u(){var p=document.querySelectorAll(\'link[rel="wpc-stylesheet"],style[type="wpc-stylesheet"]\'),h=document.querySelectorAll(\'link[rel="wpc-mobile-stylesheet"],link[rel="wpc-late-stylesheet"],style[type="wpc-mobile-stylesheet"],style[type="wpc-late-stylesheet"]\');'
                . 'for(var i=0;i<p.length;i++){var e=p[i];if(e.id&&e.id.indexOf("wpc-")===0){continue}if(e.hasAttribute("data-wpc-hold")){continue}'
                . 'if(e.tagName.toLowerCase()==="style"||e.hasAttribute("data-wpc-sc")){var w=0;for(var j=0;j<h.length;j++){if(e.compareDocumentPosition(h[j])&4){w=1;break}}if(w){continue}}'
                . 'try{if(e.tagName.toLowerCase()==="link"){' . $ntLink . 'e.setAttribute("rel","stylesheet")}else{' . $ntStyle . 'e.setAttribute("type","text/css")}}catch(x){}}try{d.classList.add("wpc-bgl255")}catch(x){}' . $ntEnd . '}';
        }

        $fact = function_exists('wpc_policy_cohort') && wpc_policy_cohort('release_needs_gesture') === 1 ? 'window.wpcGestureSeen=1;' : '';
        $gesture = $fallbackMs > 0
            ? 'var G=["pointerdown","keydown","touchstart","wheel","scroll","mousemove"],' . self::wpc_press_after_js() . 'h=function(e){' . $fact . 'for(var k=0;k<G.length;k++){try{window.removeEventListener(G[k],h,!0)}catch(x){}}pP(e,b)};for(var k0=0;k0<G.length;k0++){window.addEventListener(G[k0],h,{passive:!0,capture:!0})}setTimeout(b,' . $fallbackMs . ');'
            : '';
        return '<script id="wpc-ucss-boot">/*wpc-arm-sentinel*/' . '(function(){var d=document.documentElement,f=0,g=function(){try{d.classList.add("wpc-css-live")}catch(x){}},g2=function(){try{if(document.querySelector(\'link[rel^="wpc-"]\'))return;g()}catch(x){g()}};' . $ntJs . 'function a(){var r=document.querySelectorAll(\'link[data-wpc-rest]:not([href])\'),armed=0;for(var j=0;j<r.length;j++){(function(e){var ru=e.getAttribute("data-wpc-rest"),rm=e.getAttribute("data-wpc-ucss-rest")||"all",rg=true;try{rg=!window.matchMedia||window.matchMedia(rm).matches}catch(x){rg=true}if(!rg||!ru)return;armed++;e.media="print";e.onload=function(){this.onload=null;this.media=rm;g2()};e.addEventListener("error",g);e.setAttribute("href",ru)})(r[j])}if(!armed){g2()}}'
            . $unpark
            . 'function b(){if(f)return;f=1;a();u()}'
            . $gesture
            . 'function q(){(window.requestIdleCallback||function(z){setTimeout(z,1200)})(b,{timeout:2500})}setTimeout(g,' . (int) $ms . ');if(document.readyState==="complete"){q()}else{window.addEventListener("load",q)}})();</script>';
    }

    public static function wpc_combined_crit_on($settings_override = null, &$floorWhy = null)
    {
        $s = is_array($settings_override) ? $settings_override
            : (is_array(self::$settings) ? self::$settings : (function_exists('get_option') ? get_option(defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings') : []));
        $v = (is_array($s) && isset($s['combined-crit'])) ? (string) $s['combined-crit'] : '';
        if ($v === '1') {
            $on = true;
        } elseif ($v === '0') {
            $on = false;
        } else {

            if (apply_filters('wpc_split_default_on', true)) {
                $on = false;
            } else {
                $cf = function_exists('get_option') ? get_option(defined('WPS_IC_CF') ? WPS_IC_CF : 'wps-ic-cf') : [];
                $on = is_array($cf) && !empty($cf['token']) && !empty($cf['zone'])
                    && !(is_array($s) && !empty($s['minimal-mobile-css']) && $s['minimal-mobile-css'] == '1');
            }
        }
        $floorWhy = '';
        if (!$on && function_exists('wpc_cf_devkey_proof')) {
            $proof = wpc_cf_devkey_proof();
            if (!$proof['ok'] && apply_filters('wpc_combined_crit_cf_fronted_floor', true)
                && wpc_cf_fronted_html()) {
                $floorWhy = 'cf-fronted:' . $proof['why'];
            } elseif (!$proof['ok'] && $proof['why'] !== 'no-integration'
                && apply_filters('wpc_combined_crit_devkey_floor', true)) {
                $floorWhy = $proof['why'];
            }
            $on = $floorWhy !== '';
        }

        if (!$on && apply_filters('wpc_combined_crit_devblind_floor', true)) {
            $cf_option = function_exists('get_option') ? get_option(defined('WPS_IC_CF') ? WPS_IC_CF : 'wps-ic-cf') : [];
            if (!(is_array($cf_option) && !empty($cf_option['token']) && !empty($cf_option['zone']))
                && function_exists('wpc_foreign_device_blind_cache') && wpc_foreign_device_blind_cache()) {
                $on = true;
                $floorWhy = 'foreign-blind';
            }
        }

        if ($floorWhy !== '' && function_exists('wpc_belt_receipt')) {
            wpc_belt_receipt('combined-crit-floor', ['why' => $floorWhy], true, '');
        }
        return apply_filters('wpc_combined_crit', $on);
    }

    public static function wpc_combined_both_blobs_required()
    {
        if (function_exists('apply_filters') && !apply_filters('wpc_combined_split_serve', true)) {
            return true;
        }

        if (function_exists('wpc_devblind_edge') && wpc_devblind_edge()) {
            return true;
        }
        $cf = function_exists('get_option') ? get_option(defined('WPS_IC_CF') ? WPS_IC_CF : 'wps-ic-cf') : [];
        return is_array($cf) && !empty($cf['token']) && !empty($cf['zone'])
            && !empty($cf['settings']['edge-cache']) && (string) $cf['settings']['edge-cache'] !== '0';
    }

    public function removeEmoji()
    {
        if (!empty(self::$emojiRemove) && self::$emojiRemove == '1') {
            remove_action('wp_head', 'print_emoji_detection_script', 7);
            remove_action('admin_print_scripts', 'print_emoji_detection_script');

            remove_filter('the_content_feed', 'wp_staticize_emoji');
            remove_filter('comment_text_rss', 'wp_staticize_emoji');
            remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
            add_filter('emoji_svg_url', '__return_false');
            add_filter('tiny_mce_plugins', [$this, 'disable_emojicons_tinymce']);
        }
    }

    public function revSliderActive()
    {
        if (class_exists('RevSliderFront')) {
            self::$revSlider = true;
        }

        self::$revSlider = false;
    }

    public function perfMatters()
    {
        self::$perfMattersActive = false;

        if (function_exists('perfmatters_version_check')) {
            self::$perfMattersActive = self::isPerfMattersLazyActive();

            $perfmatters_options = get_option('perfmatters_options');

            if (!empty($perfmatters_options['assets']['delay_js']) && $perfmatters_options['assets']['delay_js']) {
                self::$delayJsOverride = 1;
            }

            if (!empty($perfmatters_options['assets']['defer_js']) && $perfmatters_options['assets']['defer_js']) {
                self::$deferJsOverride = 1;
            }

            if (!empty($perfmatters_options['lazyload']['lazy_loading']) && $perfmatters_options['lazyload']['lazy_loading']) {
                self::$lazyOverride = 1;
            }
        }
    }

    public static function isPerfMattersLazyActive()
    {
        if (defined('PERFMATTERS_ITEM_NAME')) {
            $options = get_option('perfmatters_options');
            if (!empty($options['lazyload']['lazy_loading'])) {
                return true;
            }
        }

        return false;
    }

    public function Brizy()
    {
        if (defined('BRIZY_VERSION')) {
            self::$brizyCache = get_option('wps_ic_brizy_cache');
            self::$brizyActive = true;
        } else {
            self::$brizyActive = false;
        }
    }

    public function disable_emojicons_tinymce($plugins)
    {
        if (is_array($plugins)) {
            return array_diff($plugins, ['wpemoji']);
        } else {
            return [];
        }
    }

    public function revSliderReplace($html)
    {
        $html = preg_replace_callback('/data-thumb=[\'|"](.*?)[\'|"]/i', [__CLASS__, 'revSlider_Replace_DataThumb'], $html);

        return $html;
    }

    public function revSlider_Replace_DataThumb($image)
    {
        $image_url = $image[1];

        $supported_formats = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp'];
        $extension = strtolower(pathinfo(parse_url($image_url, PHP_URL_PATH), PATHINFO_EXTENSION));

        if (!in_array($extension, $supported_formats)) {
            return $image[0];
        }

        $webp = '/wp:' . self::$webp;
        if (self::isExcludedFrom('webp', $image_url)) {
            $webp = '';
        }

        if (self::isExcludedLink($image_url) || $this->defaultExcluded($image_url) || empty($image_url)) {
            return $image[0];
        } else {
            $NewSrc = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $this->getCurrentMaxWidth(1, false) . '/u:' . self::uForCdn($image_url);

            return 'data-thumb="' . $NewSrc . '"';
        }

        return $image[0];
    }

    public static function isExcludedFrom($setting, $link)
    {

        if (isset(self::$excludes[$setting])) {
            $excludeList = self::$excludes[$setting];
            if (!empty($excludeList)) {
                foreach ($excludeList as $key => $value) {
                    if (strpos($link, $value) !== false && $value != '') {
                        return true;
                    }
                }
            }
        }

        if ($setting == 'cdn') {

            if (strpos($link, '.wp.com') !== false && preg_match('/\bi[0-9a-zA-Z]{1,3}\.wp\.com\b/', $link)) {
                return true;
            }
        }

        return false;
    }

    public static function isExcludedFromAny($setting, array $links)
    {
        foreach ($links as $link) {
            if ((string) $link !== '' && self::isExcludedFrom($setting, (string) $link)) {
                return true;
            }
        }
        return false;
    }

    public static function isExcludedLink($link)
    {

        if (empty($link)) {
            return false;
        }

        if (strpos($link, '.css') !== false || strpos($link, '.js') !== false) {
            foreach (self::$defaultExcludedList as $i => $excluded_string) {
                if (strpos($link, $excluded_string) !== false) {
                    return true;
                }
            }
        }

        if (!empty(self::$excludedList)) {
            foreach (self::$excludedList as $i => $value) {
                if (strpos($link, $value) !== false) {

                    return true;
                }
            }
        }

        if (self::isExcludedFrom('cdn', $link)) {
            return true;
        }

        return false;
    }

    public function defaultExcluded($string)
    {
        foreach (self::$defaultExcludedList as $i => $excluded_string) {
            if (strpos($string, $excluded_string) !== false) {
                return true;
            }
        }

        return false;
    }

    public function specialChars($url)
    {
        if (!self::$brizyActive) {
            $url = htmlspecialchars($url);
        }

        return $url;
    }

    public static function fonts($html)
    {
        $delivery = null;
        $pattern = '~(?<![\w:/?&=.-])(?:https?:)?//[^\s"\'()<>?#]+?\.(?:woff2?|ttf|otf|eot)(?![\w%/.-])(?:[?#][^\s"\'()<>]*)?~i';
        return preg_replace_callback($pattern, static function ($match) use (&$delivery, $html) {
            if ($delivery === null) {
                $delivery = wps_cdn_rewrite::font_delivery_policy();
                if ($delivery['zone'] !== '' && $delivery['subsetting'] && !$delivery['natural']) {
                    $delivery['iconFontPaths'] = wps_cdn_rewrite::font_delivery_icon_paths($html);
                }
            }
            return wps_cdn_rewrite::font_delivery_url($match[0], '', $delivery);
        }, $html) ?? $html;
    }

    public function replaceFonts($url)
    {
        return wps_cdn_rewrite::font_delivery_url($url[0]);
    }

    public static function cio_fonts_pass($html)
    {
        if (!is_string($html) || $html === '' || stripos($html, '/cache/wp-cio-fonts/') === false
            || !class_exists('wps_ic_fonts') || !wps_ic_fonts::sameOriginOn() || wps_ic_fonts::cachePath() === '') {
            return $html;
        }
        $delivery = wps_cdn_rewrite::font_delivery_policy();
        $pattern = '~' . wps_ic_fonts::OWN_PATH_LEAD . preg_quote(wps_ic_fonts::cachePath(), '~') . '[^"\'\)\s>]+~i';
        return preg_replace_callback($pattern, static function ($match) use ($delivery) {
            return wps_cdn_rewrite::font_delivery_url($match[0], '', $delivery);
        }, $html) ?? $html;
    }

    public static function uForCdn($url, $remove_site_url = false)
    {
        $formatted = self::reformatUrl($url, $remove_site_url);
        if (empty(self::$zoneName)) return $formatted;
        $u_host = wp_parse_url($formatted, PHP_URL_HOST);
        if (!$u_host) return $formatted;
        if (strcasecmp((string) $u_host, (string) self::$zoneName) === 0) return $formatted;
        $site_host = wp_parse_url(self::$siteUrl, PHP_URL_HOST);
        if (!$site_host || strcasecmp((string) $u_host, (string) $site_host) !== 0) return $formatted;
        return preg_replace('#^https?://[^/]+#', 'https://' . self::$zoneName, $formatted);
    }

    private static $variantGlobCache = [];

    public static function picture_source_sizes($sourceSizes, $srcset, $src, $classAttr = '', $pageSrcset = '')
    {
        if ($sourceSizes !== '' || (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_source_px_sizes') === 1)
            || !preg_match('/\\s\\d+w(?=\\s*(?:,|"|$))/', (string) $srcset)) {
            return $sourceSizes;
        }
        if (!preg_match('/\bwp-image-\d+\b/', (string) $classAttr)) {
            $attachmentId = self::wpc_att_id($src);
            if ($attachmentId > 0) {
                $classAttr = 'wp-image-' . $attachmentId;
            }
        }
        $width = class_exists('wps_ic_image_sizing') ? wps_ic_image_sizing::sourcePixelWidth($src, $classAttr) : 0;
        if ($width > 0 && preg_match_all('/\s(\d+)w(?=\s*(?:,|$))/', (string) $pageSrcset, $pageWidths)
            && max(array_map('intval', $pageWidths[1])) > $width) {
            return $sourceSizes;
        }
        if ($width > 0) {
            return ' sizes="(max-width: ' . $width . 'px) 100vw, ' . $width . 'px"';
        }
        if (function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('source-px-sizes-unknown', ['sources' => 1]);
        }
        return $sourceSizes;
    }

    public static function wpc_true_image_dimensions($url)
    {
        if (!is_string($url) || $url === '' || !class_exists('wps_ic_image_sizing')) {
            return null;
        }
        return wps_ic_image_sizing::measuredRaster($url);
    }

    private static function natural_ladder_url($base_no_ext, $width, $aspect_meta, $ext)
    {
        if (function_exists('wpc_v2_sizing_rung_widths')
            && !wpc_v2_sizing_rung_widths([$width], (int) ($aspect_meta['width'] ?? 0))) {
            return $base_no_ext . '.' . $ext;
        }
        if (preg_match('/-\d{1,5}x\d{1,5}$/', (string) $base_no_ext)) {
            return $base_no_ext . '.' . $ext;
        }
        $base_no_ext = preg_replace('/-scaled$/', '', (string) $base_no_ext);
        $suffix = function_exists('wpc_v2_adaptive_variant_suffix')
            ? wpc_v2_adaptive_variant_suffix($width, $aspect_meta)
            : '-' . (int) $width . 'w';
        return $base_no_ext . $suffix . '.' . $ext;
    }

    public static function src_hint_enabled(&$inputs = null)
    {

        return self::src_hint_mode($inputs) !== 'off';
    }

    public static function src_hint_mode(&$inputs = null)
    {
        $set  = (function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? wpc_delivery_read_option($inputs, WPS_IC_SETTINGS) : array();
        $raw  = (is_array($set) && isset($set['emit-src-hints'])) ? (string) $set['emit-src-hints'] : '1';
        $on   = ($raw !== '0' && $raw !== '' && strtolower($raw) !== 'off');

        $mode = !$on ? 'off' : ((is_array($set) && !empty($set['emit-src-hints-until'])) ? 'until' : 'always');
        $modes = ['off', 'until', 'always'];
        if (function_exists('apply_filters')) {
            $baseline = $mode;
            $mode = (string) apply_filters('wpc_src_hint_mode', $mode);
            $mode = in_array($mode, $modes, true) ? $mode : 'until';
            if ($inputs !== null) wpc_delivery_record_decision($inputs, 'wpc_src_hint_mode', $baseline, $mode);
            $enabled = apply_filters('wpc_src_hint_enabled', true) !== false;
            if ($inputs !== null) wpc_delivery_record_decision($inputs, 'wpc_src_hint_enabled', true, $enabled);
            if (!$enabled) return 'off';
        }
        return $mode;
    }

    public static function wpc_css_requote_urls($css)
    {
        try {
            if (!is_string($css) || $css === '' || stripos($css, 'url(') === false) {
                return $css;
            }
            $out = '';
            $pos = 0;
            $len = strlen($css);
            $fixed = 0;
            while (($i = stripos($css, 'url(', $pos)) !== false) {
                $b = $i + 4;
                while ($b < $len && ($css[$b] === ' ' || $css[$b] === "\t")) {
                    $b++;
                }
                if ($b >= $len || $css[$b] === '"' || $css[$b] === "'"
                    || strtolower(substr($css, $b, 5)) !== 'data:') {
                    $out .= substr($css, $pos, $b - $pos);
                    $pos = $b;
                    continue;
                }
                $d = 1;
                $j = $b;
                while ($j < $len && $d > 0) {
                    if ($css[$j] === '(') {
                        $d++;
                    } elseif ($css[$j] === ')') {
                        $d--;
                        if ($d === 0) {
                            break;
                        }
                    }
                    $j++;
                }
                if ($d !== 0) {
                    $out .= substr($css, $pos, $b - $pos);
                    $pos = $b;
                    continue;
                }
                $body = substr($css, $b, $j - $b);
                if (strpos($body, "'") === false && strpos($body, '"') === false
                    && !preg_match('/\s/', $body) && strpos($body, '(') === false) {
                    $out .= substr($css, $pos, $j + 1 - $pos);
                    $pos = $j + 1;
                    continue;
                }
                $out .= substr($css, $pos, $b - $pos) . '"' . str_replace('"', '%22', $body) . '")';
                $pos = $j + 1;
                $fixed++;
            }
            $out .= substr($css, $pos);
            if ($fixed > 0 && function_exists('wpc_cache_first_log') && function_exists('get_transient')
                && !get_transient('wpc_requote194_logged')) {
                set_transient('wpc_requote194_logged', 1, 3600);
                wpc_cache_first_log('css-url-requoted', '', '', ['n' => $fixed]);
            }
            return $out;
        } catch (\Throwable $e) {
            return $css;
        }
    }

    public static function wpc_prune_duplicate_css_rules($css)
    {
        try {
            if (!is_string($css) || $css === '' || strpos($css, '{') === false
                || !apply_filters('wpc_crit_dupe_prune', true)) {
                return $css;
            }
            $len = strlen($css); $out = ''; $seen = []; $ctx = []; $i = 0; $dropped = 0;
            while ($i < $len) {
                $ob = strpos($css, '{', $i);
                $cb = strpos($css, '}', $i);
                if ($cb !== false && ($ob === false || $cb < $ob)) {
                    $out .= substr($css, $i, $cb - $i + 1);
                    array_pop($ctx);
                    $i = $cb + 1;
                    continue;
                }
                if ($ob === false) { $out .= substr($css, $i); break; }
                $head = substr($css, $i, $ob - $i);
                if (ltrim($head) !== '' && substr(ltrim($head), 0, 1) === '@') {
                    $atRule = strtolower((string) preg_replace('/\s+/', '', $head));

                    $out .= substr($css, $i, $ob - $i + 1);
                    $ctx[] = $atRule;
                    $i = $ob + 1;
                    continue;
                }
                $end = strpos($css, '}', $ob);
                if ($end === false) { $out .= substr($css, $i); break; }
                $rule = substr($css, $i, $end - $i + 1);
                $uncond = true;
                foreach ($ctx as $c) {
                    if ($c !== '@mediaall' && $c !== '@media' ) { $uncond = false; break; }
                }
                if ($uncond && strpos($rule, '"') === false && strpos($rule, "'") === false) {
                    $selN  = trim((string) preg_replace('/\s+/', ' ', substr($rule, 0, $ob - $i)));
                    $declN = (string) preg_replace('/\s+/', '', substr($rule, $ob - $i));
                    $key   = $selN . '|' . $declN;
                    if (isset($seen[$key])) { $dropped++; $i = $end + 1; continue; }
                    $seen[$key] = 1;
                }
                $out .= $rule;
                $i = $end + 1;
            }
            if ($dropped > 0 && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('crit-dupe-pruned', '', '', ['n' => $dropped]);
            }
            return $out;
        } catch (\Throwable $e) {
            return $css;
        }
    }

    public static function src_hint_qs($src_ext, $on_disk = false)
    {
        if ($src_ext === '') return '';
        $mode = self::src_hint_mode();
        if ($mode === 'off') return '';
        if ($mode === 'until' && $on_disk) return '';
        return '?src=' . $src_ext;                     
    }

    public static function wpc_is_attachment_recorded($url)
    {

        static $recordedCache = [];
        if (apply_filters('wpc_twin_record_gate', true) === false) {
            return true;
        }
        $u = preg_replace('/[?#].*$/', '', (string) $url);
        $u = preg_replace('/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $u);
        $u = preg_replace('/-\d+w(\.[a-z0-9]+)$/i', '$1', $u);
        if ($u === '' || $u === null) {
            return false;
        }
        if (array_key_exists($u, $recordedCache)) {
            return $recordedCache[$u];
        }
        $ok = false;
        $id = (int) self::wpc_att_id($u);
        if ($id > 0 && function_exists('get_post_meta')
            && get_post_meta($id, 'ic_status', true) === 'compressed') {
            $ok = true;
        }
        if (!$ok) {
            $site = function_exists('site_url') ? untrailingslashit(site_url()) : '';
            if ($site !== '' && strpos($u, $site . '/') === 0) {
                $rel = substr($u, strlen($site) + 1);
                if (strpos($rel, '..') === false) {
                    $twin = self::swap_ext_to(ABSPATH . $rel, 'webp');
                    $ok = ($twin !== ABSPATH . $rel) && wpc_nextgen_variant_exists(ABSPATH . $rel, 'webp');
                }
            }
        }
        $recordedCache[$u] = $ok;
        return $ok;
    }

    private static function twin_rival_owned($natural_path, $source_url, $ext)
    {
        $natural_path = preg_replace('/[?#].*$/', '', (string) $natural_path);
        $source_path = wpc_nextgen_url_to_path($source_url);
        $source_ext = strtolower((string) pathinfo($source_path, PATHINFO_EXTENSION));
        if (!in_array($source_ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) || $source_ext === strtolower((string) $ext)) {
            return false;
        }
        if (!preg_match('/-\d+w\.' . preg_quote($ext, '/') . '$/i', (string) $natural_path)) {
            $source_path = preg_replace('/\.' . preg_quote($ext, '/') . '$/i', '.' . $source_ext, wpc_nextgen_url_to_path($natural_path));
        }
        return wpc_nextgen_rival_source($source_path) !== '';
    }

    private static function recoverAdaptiveVariant($natural_url, $base_no_ext, $width, $ext)
    {
        $site = trailingslashit(site_url());
        $path = str_replace($site, trailingslashit(ABSPATH), $natural_url);
        if (@is_file($path)) {
            return [$natural_url, $path];
        }
        $width = (int) $width;
        if ($width <= 0 || $base_no_ext === '' || $base_no_ext === null) {
            return [$natural_url, $path];
        }
        $base_path = str_replace($site, trailingslashit(ABSPATH), $base_no_ext);
        $base_name = basename($base_path);
        $key = $base_path . '|' . $ext;
        if (!isset(self::$variantGlobCache[$key])) {

            $pattern = preg_replace('/([*?\[\]{}])/', '[$1]', $base_path) . '-*.' . $ext;
            $g = @glob($pattern);
            self::$variantGlobCache[$key] = is_array($g) ? $g : [];
        }

        $stem   = preg_quote($base_name, '/');
        $eq     = preg_quote($ext, '/');
        $re_xh  = '/^' . $stem . '-' . $width . 'x\d+\.' . $eq . '$/';
        $re_w   = '/^' . $stem . '-' . $width . 'w\.' . $eq . '$/';
        $legacy = null;
        foreach (self::$variantGlobCache[$key] as $f) {
            $bn = basename((string) $f);
            if (preg_match($re_xh, $bn)) {
                return [trailingslashit(dirname($natural_url)) . $bn, $f];
            }
            if ($legacy === null && preg_match($re_w, $bn)) {
                $legacy = [trailingslashit(dirname($natural_url)) . $bn, $f];
            }
        }
        if ($legacy !== null) {
            return $legacy;
        }
        return [$natural_url, $path];
    }

    public static function reformatUrl($url, $remove_site_url = false)
    {
        $url = trim($url);

        $site = rtrim((string) self::$siteUrl, '/');
        if (strpos($url, '/') === 0 && strpos($url, '//') !== 0
            && preg_match('~^((?:https?://)?[^/]+)/[^/].*$~i', $site, $subdirectory)) {
            $authority = $subdirectory[1];
            if (strpos($authority, '://') === false && !$remove_site_url) {
                $authority = wpc_request_scheme() . '://' . $authority;
            }
            $url = $authority . $url;
        } elseif (strpos($url, 'http') === false) {
            if (strpos($url, '//') === 0) {
                $url = 'https:' . $url;
            } else {
                $url = $site . '/' . str_replace('/wp-content', 'wp-content', str_replace('../wp-content', 'wp-content', $url));
            }
        }

        $formatted_url = $url;
        $sprite_fragment = wpc_asset_sprite_fragment($formatted_url);
        if ($sprite_fragment !== '') {
            $formatted_url = substr($formatted_url, 0, -strlen($sprite_fragment));
        }

        if (strpos($formatted_url, '?brizy_media') === false && strpos($formatted_url, '?resize') === false) {

            $used_css_version = '';
            if (strpos($formatted_url, '/used-css/') !== false && preg_match('/[?&](uv=\d+)/', $formatted_url, $uv_match)) {
                $used_css_version = $uv_match[1];
            }
            $formatted_url = explode('?', $formatted_url);
            $formatted_url = $formatted_url[0];
            if ($used_css_version !== '') {
                $formatted_url .= '?' . $used_css_version;
            }
        }

        if ($remove_site_url) {
            $formatted_url = str_replace(self::$siteUrl, '', $formatted_url);
            $formatted_url = str_replace(str_replace(['https://', 'http://'], '', self::$siteUrl), '', $formatted_url);
            $formatted_url = str_replace(addcslashes(self::$siteUrl, '/'), '', $formatted_url);
            $formatted_url = ltrim($formatted_url, '\/');
            $formatted_url = ltrim($formatted_url, '/');
        }

        if (self::cdn_on() && function_exists('wpc_policy_cohort') && wpc_policy_cohort('asset_icv')) {
            if (self::$randomHash == 0 && preg_match('/\.css(?:\?|$)/i', $formatted_url)) {
                $formatted_url .= (strpos($formatted_url, '?') === false ? '?' : '&') . 'icv=' . wps_cdn_rewrite::asset_version($url);
            }

            if (self::$randomHash == 0 && preg_match('/\.js(?:\?|$)/i', $formatted_url)) {
                $formatted_url .= (strpos($formatted_url, '?') === false ? '?' : '&') . 'js_icv=' . wps_cdn_rewrite::asset_version($url);
            }
        }

        return $formatted_url . $sprite_fragment;
    }

    public static function zone_is_cf()
    {
        if (!empty($_SERVER['HTTP_CF_RAY']) || !empty($_SERVER['HTTP_CF_VISITOR'])) return true;
        if (function_exists('get_option') && get_option('wpc_v2_cf_assets_seen', 0)) return true;
        if (function_exists('get_option')) {
            $cf = defined('WPS_IC_CF') ? get_option(WPS_IC_CF) : false;
            $cfCname = defined('WPS_IC_CF_CNAME') ? trim((string) get_option(WPS_IC_CF_CNAME, '')) : '';
            if (is_array($cf) && !empty($cf['settings']['cdn']) && $cfCname !== '') return true;
        }
        return false;
    }

    public static function cf_is_delivery()
    {
        if (!function_exists('get_option')) return false;
        $cf = defined('WPS_IC_CF') ? get_option(WPS_IC_CF) : false;
        if (!is_array($cf) || empty($cf['settings']['cdn'])) return false;
        $cfCname = defined('WPS_IC_CF_CNAME') ? trim((string) get_option(WPS_IC_CF_CNAME, '')) : '';
        if ($cfCname === '') return false;
        return !function_exists('wpc_cf_cname_verified_ok') || wpc_cf_cname_verified_ok();
    }

    private static function asset_mime_proven()
    {
        if ((bool) apply_filters('wpc_natural_assets_on_cf', false)) return true;
        if ((string) get_option('wpc_natural_force', '') === '1') return true;
        if ((string) get_option('wpc_v2_cf_asset_mime_ok', '') !== '1') return false;

        $proofTimestamp  = (int) get_option('wpc_v2_cf_asset_mime_ts', 0);
        $proofTtl = (int) apply_filters('wpc_natural_proof_ttl', 12 * HOUR_IN_SECONDS);
        if ($proofTtl > 0 && (time() - $proofTimestamp) > $proofTtl) {
            self::maybe_reprove_asset_mime();
        }
        return true;
    }

    private static function maybe_reprove_asset_mime()
    {
        if (function_exists('get_transient') && get_transient('wpc_v2_cf_asset_reprobe') !== false) return;
        if (function_exists('set_transient')) {
            set_transient('wpc_v2_cf_asset_reprobe', 1, (int) apply_filters('wpc_natural_reprobe_throttle', 1800));
        }
        if ((is_admin() || (defined('DOING_CRON') && DOING_CRON)) && function_exists('wpc_v2_asset_mime_probe_run')) {
            wpc_v2_asset_mime_probe_run();
            return;
        }
        self::fire_asset_mime_probe_loopback();
    }

    public static function invalidate_asset_mime_proof()
    {
        if (function_exists('delete_option'))    delete_option('wpc_v2_cf_asset_mime_ok');
        if (function_exists('delete_transient')) {
            delete_transient('wpc_v2_cf_asset_mime_retry');
            delete_transient('wpc_v2_asset_probe_inflight');
        }
    }

    private static function maybe_probe_asset_mime()
    {

        $verdict = get_option('wpc_v2_cf_asset_mime_ok', false);
        if ($verdict === '1') return true;
        if (get_transient('wpc_v2_cf_asset_mime_retry') !== false) return false;

        $is_admin_cron  = is_admin() || (defined('DOING_CRON') && DOING_CRON);
        $na_s           = (function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? get_option(WPS_IC_SETTINGS) : null;
        $cdn_live       = is_array($na_s) && !empty($na_s['live-cdn']) && (string) $na_s['live-cdn'] === '1';
        $zone_set       = is_string(self::$zoneName) && trim(self::$zoneName) !== '';
        $not_suppressed = !(function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed());
        $cold_frontend  = $cdn_live && $zone_set && $not_suppressed
            && !(defined('WPC_IS_BG_SWAP') && WPC_IS_BG_SWAP)
            && !(defined('DOING_AJAX') && DOING_AJAX)
            && !(defined('REST_REQUEST') && REST_REQUEST)
            && !(defined('WP_CLI') && WP_CLI)
            && !is_feed();
        if (!$is_admin_cron && !$cold_frontend) return false;

        if (get_transient('wpc_v2_asset_probe_inflight')) return false;
        set_transient('wpc_v2_asset_probe_inflight', 1, 15);

        $probe_zone = (is_string(self::$zoneName) && trim(self::$zoneName) !== '')
            ? preg_replace('#/.*$#', '', trim((string) self::$zoneName))
            : '';
        if ($probe_zone === '') {
            $probe_zone = wpc_cdn_host();
        }
        if ($probe_zone === '') { delete_transient('wpc_v2_asset_probe_inflight'); return false; }

        if ($is_admin_cron) {
            if (function_exists('wpc_v2_asset_mime_probe_run')) {
                return wpc_v2_asset_mime_probe_run($probe_zone);
            }
            delete_transient('wpc_v2_asset_probe_inflight');
            return false;
        }

        self::fire_asset_mime_probe_loopback();
        return false;
    }

    private static function fire_asset_mime_probe_loopback()
    {
        if (function_exists('wpc_render_guard_active') && wpc_render_guard_active() && function_exists('wpc_net_defer')) {
            wpc_net_defer('mimeprobe', function () { self::fire_asset_mime_probe_loopback(); });
            return;
        }
        if (!function_exists('admin_url') || !function_exists('wp_create_nonce') || !class_exists('wps_ic_ajax')
            || !method_exists('wps_ic_ajax', 'wpc_loopback_open_socket')) return;
        $lvp = function_exists('wp_parse_url') ? wp_parse_url(admin_url('admin-ajax.php')) : null;
        if (empty($lvp['host'])) return;
        $lv_https = (!empty($lvp['scheme']) && $lvp['scheme'] === 'https');
        $lv_port  = !empty($lvp['port']) ? (int) $lvp['port'] : ($lv_https ? 443 : 80);
        $lv_host  = (string) $lvp['host'];
        $lv_path  = (!empty($lvp['path']) ? $lvp['path'] : '/') . '?action=wpc_asset_mime_probe';
        $lv_body  = http_build_query(['nonce' => wp_create_nonce('wpc_asset_mime')]);
        $lv_req   = "POST {$lv_path} HTTP/1.1\r\nHost: {$lv_host}\r\nContent-Type: application/x-www-form-urlencoded\r\n"
                  . "Content-Length: " . strlen($lv_body) . "\r\nConnection: close\r\nUser-Agent: WPCAssetMime/1.0\r\n\r\n" . $lv_body;
        $lv_fp = wps_ic_ajax::wpc_loopback_open_socket($lv_host, $lv_port, $lv_https, 0.2);
        if ($lv_fp) { @stream_set_timeout($lv_fp, 0, 100000); @fwrite($lv_fp, $lv_req); @fclose($lv_fp); }
    }

    public static function natural_assets_on()
    {

        static $na_cache = null;
        if ($na_cache !== null) return $na_cache;
        if (!class_exists('WPC_Negotiated_Delivery') || !method_exists('WPC_Negotiated_Delivery', 'emission_ready')) {
            return false;
        }
        $na_cache = (bool) self::natural_assets_on_uncached();
        return $na_cache;
    }

    public static $naturalAssetsRefusalReason = '';

    public static function wpc_natural_assets_reason()
    {
        $naturalOn = self::natural_assets_on();
        if ($naturalOn) {
            return 'natural';
        }
        return self::$naturalAssetsRefusalReason !== '' ? self::$naturalAssetsRefusalReason : 'off';
    }

    private static function natural_assets_on_uncached()
    {

        if (!class_exists('WPC_Negotiated_Delivery') || !method_exists('WPC_Negotiated_Delivery', 'emission_ready')) {
            self::$naturalAssetsRefusalReason = 'no-negotiated-class';
            return false;
        }

        if (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL) {
            self::$naturalAssetsRefusalReason = 'kill-switch';
            return false;
        }

        $off_reason = '';
        if (function_exists('get_option') && defined('WPS_IC_SETTINGS')) {
            $na_bunny_s    = get_option(WPS_IC_SETTINGS);
            $na_bunny_zone = is_string(self::$zoneName) ? trim(self::$zoneName) : '';
            $na_bunny_live = is_array($na_bunny_s) && !empty($na_bunny_s['live-cdn']) && (string) $na_bunny_s['live-cdn'] === '1';
            if (!$na_bunny_live) {
                $off_reason = 'live-cdn-off';
            } elseif ($na_bunny_zone === '') {
                $off_reason = 'no-zone';
            } elseif (function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed()) {
                $off_reason = 'zone-suppressed';
            } elseif (self::zone_is_cf()) {
                $off_reason = 'zone-is-cf';
            } else {
                $na_bunny_origin = function_exists('home_url') ? wp_parse_url(home_url(), PHP_URL_HOST) : '';
                $na_bunny_zh     = preg_replace('#/.*$#', '', $na_bunny_zone);
                if ($na_bunny_origin && strcasecmp($na_bunny_zh, (string) $na_bunny_origin) !== 0) {
                    if (apply_filters('wpc_natural_assets_enabled', true)) {
                        return true; 
                    }
                    self::$naturalAssetsRefusalReason = 'filter-off';
                    return false;
                }
                $off_reason = 'zone-equals-origin';
            }
        }

        $cf_now_na = !empty($_SERVER['HTTP_CF_RAY']) || !empty($_SERVER['HTTP_CF_VISITOR']);
        if ($cf_now_na && !get_option('wpc_v2_cf_assets_seen', 0)) {
            update_option('wpc_v2_cf_assets_seen', time(), true);
        }
        if (($cf_now_na || get_option('wpc_v2_cf_assets_seen', 0))
            && !apply_filters('wpc_natural_assets_on_cf', false)) {

            if (self::asset_mime_proven()) {

            } else {

                if (self::maybe_probe_asset_mime()) {
                    return self::natural_assets_on();
                }
                self::$naturalAssetsRefusalReason = 'cf-mime-unproven';
                return false;
            }
        }

        $zone_ok = false;
        if (WPC_Negotiated_Delivery::emission_ready()) {
            $zone_ok = true;
        } elseif (class_exists('WPC_Delivery_Resolver') && method_exists('WPC_Delivery_Resolver', 'resolve_verbose')) {
            $rv_na = WPC_Delivery_Resolver::resolve_verbose();
            $zone_ok = !empty($rv_na['verify']['cdn']['ok']);
        }

        if ($zone_ok && self::zone_is_cf()) {
            $na_css_proven = self::asset_mime_proven();
            if (!$na_css_proven) {
                $zone_ok = false;
            }
        }

        if (!$zone_ok) {

            if (!self::asset_mime_proven() && self::maybe_probe_asset_mime()) {
                return self::natural_assets_on();
            }
            $na_mime_proven = self::asset_mime_proven();
            if ($na_mime_proven) {
                $na_s    = (function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? get_option(WPS_IC_SETTINGS) : null;
                $na_zone = is_string(self::$zoneName) ? trim(self::$zoneName) : '';
                if ($na_zone !== ''
                    && is_array($na_s) && !empty($na_s['live-cdn']) && (string) $na_s['live-cdn'] === '1' 
                    && !(function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed())) {
                    $na_origin = function_exists('home_url') ? wp_parse_url(home_url(), PHP_URL_HOST) : '';
                    if ($na_origin && strcasecmp($na_zone, (string) $na_origin) !== 0) {
                        $zone_ok = true;
                    }
                }
            }
        }
        if (!$zone_ok) {
            self::$naturalAssetsRefusalReason = $off_reason !== '' ? $off_reason : 'zone-unverified';
            return false;
        }
        if (!apply_filters('wpc_natural_assets_enabled', true)) {
            self::$naturalAssetsRefusalReason = 'filter-off';
            return false;
        }
        return true;
    }

    public static function avif_natural_source_ok()
    {
        if (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL) return false;

        if (function_exists('wpc_force_natural') && wpc_force_natural()) {
            return (bool) apply_filters('wpc_avif_natural_source_ok', true);
        }

        if (!self::natural_assets_on()) {
            return false;
        }
        $s = self::$settings;
        if (!is_array($s) || empty($s['avif-natural-source']) || (string) $s['avif-natural-source'] !== '1') {
            return false;
        }

        $nav = class_exists('WPC_Delivery_Resolver') ? WPC_Delivery_Resolver::orch_nav_signal() : null;
        if ($nav === true) {

            $cf = !empty($_SERVER['HTTP_CF_RAY']) || !empty($_SERVER['HTTP_CF_VISITOR']) || get_option('wpc_v2_cf_assets_seen', 0);
            $ok = $cf ? (bool) get_option('wpc_v2_cf_avif_live', 1) : true;
        } elseif ($nav === false) {
            $ok = false;
        } else {

            $cf = !empty($_SERVER['HTTP_CF_RAY']) || !empty($_SERVER['HTTP_CF_VISITOR']) || get_option('wpc_v2_cf_assets_seen', 0);
            $ok = $cf ? (bool) get_option('wpc_v2_cf_avif_live', 1) : true; 
        }
        return (bool) apply_filters('wpc_avif_natural_source_ok', $ok);
    }

    public static function natural_lane_takes_source($origin_ext)
    {
        $origin_ext = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $origin_ext));
        if ($origin_ext !== 'avif') return true;
        return function_exists('apply_filters') && (bool) apply_filters('wpc_natural_lane_takes_avif_source', false);
    }

    public static function picture_natural_fleet_enabled()
    {
        $opt = function_exists('get_option') ? get_option('wpc_picture_natural_fleet', 1) : 1;

        $naturalWitnessed = (function_exists('wpc_force_natural') && wpc_force_natural())
            || self::natural_assets_on();
        return (bool) apply_filters('wpc_picture_natural_fleet', !empty($opt) && $naturalWitnessed);
    }

    public static function picture_avif_natural_ok()
    {
        if (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL) return false;

        $ok = self::picture_natural_fleet_enabled() ? true : self::avif_natural_source_ok();
        return (bool) apply_filters('wpc_picture_avif_natural_ok', $ok);
    }

    public static function picture_source_srcset_attr($build_image_tag)
    {

        $img_is_lazy = is_string($build_image_tag)
            && (strpos($build_image_tag, 'data-src=') !== false || strpos($build_image_tag, 'data-srcset=') !== false);
        if (!$img_is_lazy) return 'srcset';
        $on = (bool) apply_filters('wpc_picture_avif_lazy_source',
            (bool) (function_exists('get_option') ? get_option('wpc_picture_avif_lazy_source', 1) : 1));
        return $on ? 'data-srcset' : 'srcset';
    }

    public static function picture_avif_emit_natural()
    {

        if (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL) return false;

        if (self::picture_natural_fleet_enabled()) {
            return (self::$pictureAvifEnabled === true) && (self::$zoneName !== '');
        }

        $all_zones = (bool) apply_filters('wpc_picture_avif_all_zones',
            (bool) (function_exists('get_option') ? get_option('wpc_picture_avif_all_zones', 1) : 1));
        if ($all_zones) {

            if (class_exists('WPC_Delivery_Resolver')
                && WPC_Delivery_Resolver::orch_nav_signal() === false) {
                return false;
            }

            return (self::$pictureAvifEnabled === true) && (self::$zoneName !== '');
        }

        return self::picture_avif_natural_ok();
    }

    public static function avif_single_pathpart($avifUrl, $avifZoneBase, $avifSiteHost)
    {
        $avifUrl = (string) $avifUrl;

        if ($avifZoneBase !== '' && strpos($avifUrl, $avifZoneBase) === 0) {
            return substr($avifUrl, strlen($avifZoneBase));
        }

        if ($avifSiteHost !== '' && strpos($avifUrl, $avifSiteHost) === 0) {
            return substr($avifUrl, strlen($avifSiteHost));
        }

        return preg_replace('#^https?://[^/]+#', '', $avifUrl);
    }

    public static function picture_avif_natural_full_ok()
    {
        if (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL) return false;
        return (bool) apply_filters('wpc_picture_avif_natural_full_ok', self::avif_natural_source_ok());
    }

    public static function picture_webp_natural_ok()
    {
        if (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL) return false;

        $ok = self::picture_natural_fleet_enabled() ? true : (class_exists('wps_cdn_rewrite') && wps_cdn_rewrite::wpc_webp_immediate_ok());
        return (bool) apply_filters('wpc_picture_webp_natural_ok', $ok);
    }

    public static function wpc_webp_otf_ready()
    {
        $opt = function_exists('get_option') ? get_option('wpc_webp_otf_ready', 0) : 0;
        return (bool) apply_filters('wpc_webp_otf_ready', !empty($opt));
    }

    public static function wpc_natural_nw()
    {

        $opt = function_exists('get_option') ? get_option('wpc_natural_nw', 1) : 1;
        return (bool) apply_filters('wpc_natural_nw', !empty($opt));
    }

    private static function wpc_nw_crop_guard_on()
    {
        if (defined('WPC_NW_CROP_GUARD_OFF') && WPC_NW_CROP_GUARD_OFF) { return false; }
        return !function_exists('apply_filters') || apply_filters('wpc_nw_crop_guard', true) !== false;
    }

    public static function wpc_nw_crop_kept($src_url, $aspect_meta = null)
    {
        static $memo = [];
        if (!self::wpc_nw_crop_guard_on() || !function_exists('wpc_v2_same_aspect')) { return false; }
        $clean = (string) preg_replace('/[?#].*$/', '', html_entity_decode((string) $src_url, ENT_QUOTES));
        if (stripos($clean, '/u:') !== false && preg_match('~/u:(https?://.+)$~i', $clean, $wpc_u_origin)) {
            $clean = $wpc_u_origin[1];
        }
        if (!preg_match('/-(\d+)x(\d+)(\.[a-z0-9]+)$/i', $clean, $sfx) || (int) $sfx[1] <= 0 || (int) $sfx[2] <= 0) { return false; }
        $ow = 0; $oh = 0; $probe_spent = false;
        $meta_wh = is_array($aspect_meta) && !empty($aspect_meta['width']) && !empty($aspect_meta['height']);
        $meta_att = $meta_wh && (!empty($aspect_meta['file']) || !empty($aspect_meta['sizes']));
        $key = $clean . '|' . ($meta_wh ? (int) $aspect_meta['width'] . 'x' . (int) $aspect_meta['height'] . ($meta_att ? 'a' : '') : '');
        if (isset($memo[$key])) { return $memo[$key] === 1; }
        if (count($memo) >= 512) { $memo = []; }
        $memo[$key] = 0;
        if ($meta_att) {
            $ow = (int) $aspect_meta['width']; $oh = (int) $aspect_meta['height'];
        }
        if (($ow <= 0 || $oh <= 0) && class_exists('wps_ic_image_sizing')) {
            $host = strtolower((string) parse_url($clean, PHP_URL_HOST));
            $site = function_exists('site_url') ? strtolower((string) parse_url((string) site_url(), PHP_URL_HOST)) : '';
            $own = $host === ''
                || ($site !== '' && preg_replace('/^www\./', '', $host) === preg_replace('/^www\./', '', $site))
                || ((string) self::$zoneName !== '' && $host === strtolower((string) self::$zoneName));
            $path = (string) parse_url($clean, PHP_URL_PATH);
            if ($own && $path !== '') {
                $orig_stem = (string) preg_replace('/-\d+x\d+(\.[a-z0-9]+)$/i', '', $path);
                $orig_exts = preg_match('/\.(?:webp|avif)$/i', $sfx[3]) ? ['.jpg', '.jpeg', '.png', $sfx[3]] : [$sfx[3]];
                foreach ($orig_exts as $orig_ext) {
                    foreach ([$orig_stem . $orig_ext, $orig_stem . '-scaled' . $orig_ext] as $cand) {
                        $dims = wps_ic_image_sizing::cropProbe($cand);
                        if ($dims === false) {
                            $probe_spent = true;
                            break 2;
                        }
                        if (is_array($dims) && !empty($dims['width']) && !empty($dims['height'])) {
                            $ow = (int) $dims['width']; $oh = (int) $dims['height'];
                            break 2;
                        }
                    }
                }
            }
        }
        if (($ow <= 0 || $oh <= 0) && $meta_wh) {
            $ow = (int) $aspect_meta['width']; $oh = (int) $aspect_meta['height'];
        }
        if ($ow <= 0 || $oh <= 0) {
            $memo[$key] = $probe_spent ? 1 : 0;
            return $probe_spent;
        }
        $memo[$key] = wpc_v2_same_aspect((int) $sfx[1], (int) $sfx[2], $ow, $oh) ? 0 : 1;
        return $memo[$key] === 1;
    }

    private static function picture_source_facts($image_source, array $original_img_tag)
    {
        $cleanSource = preg_replace('/[?#].*$/', '', (string) $image_source);
        $avif_attachment_id = 0;
        if ($cleanSource !== '' && !empty($original_img_tag['original_tags']['class']) && function_exists('wpc_image_attachment_for')) {
            $avif_attachment_id = wpc_image_attachment_for($cleanSource, $original_img_tag['original_tags']['class']);
        }
        $avif_meta_nw  = ($avif_attachment_id > 0 && function_exists('wp_get_attachment_metadata'))
            ? wp_get_attachment_metadata($avif_attachment_id)
            : false;
        $avif_native_w = (is_array($avif_meta_nw) && !empty($avif_meta_nw['width']))
            ? (int) $avif_meta_nw['width']
            : 0;
        $avif_native_h = (is_array($avif_meta_nw) && !empty($avif_meta_nw['height']))
            ? (int) $avif_meta_nw['height']
            : 0;

        $avif_aspect_meta = (is_array($avif_meta_nw) && !empty($avif_meta_nw['width']) && !empty($avif_meta_nw['height']))
            ? $avif_meta_nw : false;
        if (!is_array($avif_aspect_meta)) {
            $asp_w = $avif_native_w; $asp_h = $avif_native_h;

            if ($asp_w <= 0 || $asp_h <= 0) {
                foreach (array('original_tags', 'additional_tags') as $asp_bag) {
                    if (!empty($original_img_tag[$asp_bag]['width']) && !empty($original_img_tag[$asp_bag]['height'])) {
                        $asp_w = (int) $original_img_tag[$asp_bag]['width'];
                        $asp_h = (int) $original_img_tag[$asp_bag]['height'];
                        break;
                    }
                }
            }

            if ($asp_w <= 0 || $asp_h <= 0) {
                foreach (wpc_srcset_urls((string) $original_img_tag['original_srcset']) as $asp_sp) {
                    if (preg_match('#-(\d+)x(\d+)\.(?:jpe?g|png|webp|avif)#i', $asp_sp, $asp_m)) {
                        $asp_w = (int) $asp_m[1]; $asp_h = (int) $asp_m[2]; break;
                    }
                }
            }
            if ($asp_w > 0 && $asp_h > 0) $avif_aspect_meta = ['width' => $asp_w, 'height' => $asp_h];

            if (is_array($avif_aspect_meta)) {
                $measured_file_dims = self::wpc_true_image_dimensions($image_source);
                if (is_array($measured_file_dims)
                    && (int) $measured_file_dims['width'] * (int) $avif_aspect_meta['height']
                       !== (int) $measured_file_dims['height'] * (int) $avif_aspect_meta['width']) {
                    $avif_aspect_meta = $measured_file_dims;
                }
            }
        }

        $avif_src_w_cap = ($avif_native_w > 0) ? $avif_native_w
            : ((is_array($avif_aspect_meta) && !empty($avif_aspect_meta['width'])) ? (int) $avif_aspect_meta['width'] : 0);
        $avif_nw_cap = $avif_src_w_cap;
        $avif_nw_aspect = $avif_aspect_meta;
        $nw_full_src = $cleanSource;
        if ($avif_native_w <= 0 && self::wpc_natural_nw()) {
            $avif_nw_wide = self::widest_srcset_candidate_of_file(isset($original_img_tag['original_srcset']) ? (string) $original_img_tag['original_srcset'] : '', $cleanSource);
            if (is_array($avif_nw_wide) && $avif_nw_wide['width'] > $avif_src_w_cap) {
                $avif_nw_dims = class_exists('wps_ic_image_sizing') ? wps_ic_image_sizing::cropProbe($avif_nw_wide['url']) : null;
                if (is_array($avif_nw_dims) && (int) $avif_nw_dims['width'] > $avif_src_w_cap && (int) $avif_nw_dims['height'] > 0) {
                    $avif_nw_cap = min((int) $avif_nw_wide['width'], (int) $avif_nw_dims['width']);
                    $avif_nw_aspect = ['width' => (int) $avif_nw_dims['width'], 'height' => (int) $avif_nw_dims['height']];
                    $nw_full_src = $avif_nw_wide['url'];
                    $avif_nw_orig_url = preg_replace('/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', preg_replace('/[?#].*$/', '', (string) $avif_nw_wide['url']));
                    if (is_string($avif_nw_orig_url) && $avif_nw_orig_url !== preg_replace('/[?#].*$/', '', (string) $avif_nw_wide['url'])) {
                        $avif_nw_orig = wps_ic_image_sizing::cropProbe($avif_nw_orig_url);
                        if (is_array($avif_nw_orig) && (int) $avif_nw_orig['width'] > (int) $avif_nw_dims['width'] && (int) $avif_nw_orig['height'] > 0) {
                            $avif_nw_aspect = ['width' => (int) $avif_nw_orig['width'], 'height' => (int) $avif_nw_orig['height']];
                        }
                    }
                }
            }
        }

        $src_hint_ext = '';
        if (self::src_hint_enabled()) {

            $sh_src = !empty($image_source) ? (string) $image_source
                : (!empty($original_img_tag['src']) ? (string) $original_img_tag['src'] : '');
            if ($sh_src !== '') {
                $sh_ux = strtolower((string) pathinfo((string) parse_url($sh_src, PHP_URL_PATH), PATHINFO_EXTENSION));
                if (in_array($sh_ux, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) $src_hint_ext = $sh_ux;
            }

            if ($src_hint_ext === '') {
                $sh_mime = ($avif_attachment_id > 0 && function_exists('get_post_mime_type')) ? (string) get_post_mime_type($avif_attachment_id) : '';
                if ($sh_mime === 'image/png') $src_hint_ext = 'png';
                elseif ($sh_mime === 'image/jpeg' || $sh_mime === 'image/jpg') $src_hint_ext = 'jpg';
            }
        }

        return [
            'clean' => $cleanSource,
            'hint' => $src_hint_ext,
            'attachment_id' => (int) $avif_attachment_id,
            'meta' => $avif_meta_nw,
            'native_w' => $avif_native_w,
            'native_h' => $avif_native_h,
            'aspect' => $avif_aspect_meta,
            'src_cap' => $avif_src_w_cap,
            'nw_cap' => $avif_nw_cap,
            'nw_aspect' => $avif_nw_aspect,
            'nw_full_src' => $nw_full_src,
        ];
    }

    public static function wpc_nw_url($src_url, $width, $fmt, $aspect_meta = null)
    {
        if (self::wpc_nw_crop_kept($src_url, $aspect_meta)) {
            return null;
        }
        if (function_exists('wpc_v2_sizing_rungs_on') && wpc_v2_sizing_rungs_on()) {
            $cap = (int) ($aspect_meta['width'] ?? 0);
            $plain = preg_replace('/[?#].*$/', '', (string) $src_url);
            if ($cap > 0 && (int) $width >= $cap && !preg_match('/-(?:\d+x\d+|\d+w)\.[a-z0-9]+$/i', $plain)
                && !wpc_v2_sizing_rung_widths([$width], $cap)) {
                return self::wpc_nw_full_url($plain, $fmt, $aspect_meta);
            }
        }

        $base = preg_replace('/[?#].*$/', '', (string) $src_url);
        $base = preg_replace('/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $base);
        $base = preg_replace('/-\d+w(\.[a-z0-9]+)$/i', '$1', $base);
        $base = preg_replace('/\.[a-z0-9]+$/i', '', $base);
        $base = preg_replace('/-scaled$/', '', $base);
        $base = preg_replace('#^https?://[^/]+#', 'https://' . self::$zoneName, $base);
        if (function_exists('wpc_v2_adaptive_variant_suffix') && is_array($aspect_meta)
            && !empty($aspect_meta['width']) && !empty($aspect_meta['height'])) {
            $suffix = wpc_v2_adaptive_variant_suffix((int) $width, $aspect_meta);   
        } else {
            $suffix = '-' . (int) $width . 'w';
        }
        return $base . $suffix . '.' . $fmt;
    }

    private static function wpc_nw_full_url($src, $fmt, $meta)
    {
        $url = preg_replace('/[?#].*$/', '', (string) $src);
        $file = basename((string) ($meta['file'] ?? ''));
        if ($file !== '' && $file !== rawurldecode(basename($url))) {
            $url = substr($url, 0, strrpos($url, '/') + 1) . rawurlencode($file);
        }
        $url = preg_replace('/\.[a-z0-9]+$/i', '.' . $fmt, $url);
        return preg_replace('#^https?://[^/]+#', 'https://' . self::$zoneName, $url);
    }

    public static function wpc_natural_full_url($src_url, $fmt)
    {
        $base = preg_replace('/[?#].*$/', '', (string) $src_url);
        $base = preg_replace('/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $base);
        $base = preg_replace('/-\d+w(\.[a-z0-9]+)$/i', '$1', $base);
        $base = preg_replace('/\.[a-z0-9]+$/i', '', $base);
        $base = preg_replace('#^https?://[^/]+#', 'https://' . self::$zoneName, $base);
        return $base . '.' . $fmt;
    }

    public static function swap_ext_to($url, $fmt)
    {
        return preg_replace('/\.(jpe?g|png)(?=[?#]|$)/i', '.' . $fmt, (string) $url);
    }

    public static function swap_ext_in_tag($tag, $fmt)
    {
        return preg_replace('/\.(jpe?g|png)(?=["\'\s?#)>])/i', '.' . $fmt, (string) $tag);
    }

    public static function legacy_upload_host($html, $zone, $site, $home = '')
    {
        $zone = strtolower(trim((string) $zone));
        $host = strtolower((string) wp_parse_url((string) $site, PHP_URL_HOST));
        if ($zone === '' || $host === '' || !is_string($html) || strpos($html, '/u:') === false) {
            return $html;
        }
        $bare = preg_replace('/^www\./', '', $host);
        $hbare = preg_replace('/^www\./', '', strtolower((string) wp_parse_url((string) $home, PHP_URL_HOST)));
        $rehosted = 0;
        $out = preg_replace_callback(
            '#(https?://' . preg_quote($zone, '#') . '/[^\s"\'<>]*?/u:)https?://([^/\s"\'<>]+)(/wp-content/[^\s"\'<>]*)#i',
            function ($m) use ($zone, $host, $bare, $hbare, &$rehosted) {
                $h = strtolower(preg_replace('/:\d+$/', '', $m[2]));
                $hb = preg_replace('/^www\./', '', $h);
                if ($h === $host || $h === $zone || $hb === $bare || ($hbare !== '' && $hb === $hbare)) {
                    return $m[0];
                }
                $rehosted++;
                return $m[1] . 'https://' . $host . $m[3];
            },
            $html
        );

        if ($rehosted > 0 && is_string($out) && $out !== '' && function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('legacy-upload-host', ['n' => $rehosted], true);
        }
        return (is_string($out) && $out !== '') ? $out : $html;
    }

    public static function wpc_nw_default_rungs()
    {
        return (array) apply_filters('wpc_nw_default_rungs', [360, 480, 640, 750, 828, 1080]);
    }

    public static function wpc_nw_note_printed($att_id, array $widths)
    {
        $att_id = (int) $att_id;
        if ($att_id <= 0 || empty($widths) || !function_exists('get_post_meta') || !function_exists('update_post_meta')) { return; }
        $held = get_post_meta($att_id, 'wpc_printed_rungs', true);
        $held = is_array($held) ? array_map('intval', $held) : [];
        $merged = array_slice(array_values(array_unique(array_merge($held, array_map('intval', $widths)))), 0, 32);
        if ($merged !== $held) { update_post_meta($att_id, 'wpc_printed_rungs', $merged); }
    }

    public static function wpc_nw_ladder_widths($meta, $source_url = '')
    {
        $cap = (is_array($meta) && !empty($meta['width'])) ? (int) $meta['width'] : 0;
        $registered = [];
        if (is_array($meta) && !empty($meta['sizes']) && is_array($meta['sizes'])) {
            foreach ($meta['sizes'] as $size) {
                if (!empty($size['width'])) { $registered[(int) $size['width']] = true; }
            }
        }
        if ($cap > 0) { $registered[$cap] = true; }
        $srcset = [];
        foreach (array_keys($registered) as $rw) { $srcset[] = 'x ' . $rw . 'w'; }
        $lists = [
            self::wpc_nw_widths(['original_srcset' => implode(', ', $srcset)], $cap),
            self::wpc_nw_widths([], $cap),
            self::wpc_nw_default_rungs(),
            $source_url !== '' ? self::wpc_census_rung_targets($source_url) : [],
        ];
        foreach (array_keys($registered) as $rw) {
            $lists[] = [$rw, $rw * 2];
            if (function_exists('wpc_v2_ideal_targets_from_sizes')) {
                $lists[] = wpc_v2_ideal_targets_from_sizes('(max-width: ' . $rw . 'px) 100vw, ' . $rw . 'px', $cap);
            }
        }
        $out = [];
        foreach ($lists as $list) {
            foreach ((array) $list as $w) {
                $w = (int) $w;
                if ($w >= 16 && ($cap <= 0 || $w <= $cap)) { $out[$w] = true; }
            }
        }
        $widths = array_keys($out);
        return function_exists('wpc_v2_sizing_rung_widths') ? wpc_v2_sizing_rung_widths($widths, $cap, true) : $widths;
    }

    public static function wpc_nw_flat_width($src)
    {
        $url = (string) preg_replace('/[?#].*$/', '', (string) $src);
        if ($url === '' || !function_exists('wpc_rung_flat_graphic') || !preg_match('/\.(?:png|gif)$/i', $url)) {
            return 0;
        }
        $original = (string) preg_replace('/-\d+x\d+(\.[a-z]+)$/i', '$1', $url);
        $id = (int) self::wpc_att_id($original);
        $meta = ($id > 0 && function_exists('wp_get_attachment_metadata')) ? wp_get_attachment_metadata($id) : false;
        if (is_array($meta) && !empty($meta['file']) && !empty($meta['width']) && wpc_rung_flat_graphic($meta['file'], $meta['width'])) {
            return (int) $meta['width'];
        }
        return 0;
    }

    public static function wpc_nw_widths($img_tag, $src_w_cap = 0)
    {
        $flatWidth = !empty($img_tag['original_src']) ? self::wpc_nw_flat_width($img_tag['original_src']) : 0;
        if ($flatWidth > 0) {
            $flatWidth = ((int) $src_w_cap > 0 && $flatWidth > (int) $src_w_cap) ? (int) $src_w_cap : $flatWidth;
            return $flatWidth >= 16 ? [$flatWidth] : [];
        }
        $widths = [];
        if (!empty($img_tag['original_srcset'])) {
            foreach (wpc_srcset_parse((string) $img_tag['original_srcset']) as $row) {
                if (preg_match('/(?:^|\s)(\d+)w$/', $row[1], $m)) {
                    $widths[] = (int) $m[1];
                }
            }
        }
        if (empty($widths)) {

            foreach (['original_tags', 'additional_tags'] as $bag) {
                if (!empty($img_tag[$bag]['width']) && (int) $img_tag[$bag]['width'] > 0) {
                    $iw = (int) $img_tag[$bag]['width'];
                    $widths = [$iw, $iw * 2];
                    break;
                }
            }
            if (empty($widths)) {

                if ((int) $src_w_cap <= 0) {
                    return [];
                }
                $widths = [320, 480, 640, 768, 1024, 1366, 1600, 1920, 2560];
            }
        }
        if ((int) $src_w_cap > 0) {
            $cap = (int) $src_w_cap;
            $widths = array_filter($widths, function ($w) use ($cap) { return (int) $w <= $cap; });
            $widths[] = $cap;
        }
        $widths = array_values(array_unique(array_filter(array_map('intval', $widths), function ($w) {
            return $w >= 16;
        })));
        sort($widths);
        return function_exists('wpc_v2_sizing_rung_widths') ? wpc_v2_sizing_rung_widths($widths, $src_w_cap, true) : $widths;
    }

    public static function picture_webp_natural_full_ok()
    {
        if (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL) return false;
        $witness = class_exists('wps_cdn_rewrite') && wps_cdn_rewrite::wpc_webp_immediate_ok();
        return (bool) apply_filters('wpc_picture_webp_natural_full_ok', $witness);
    }

    public static function wpc_single_url_format($origin_ext, $zone_is_cf = null, $witness_ok = null, &$inputs = null)
    {
        if (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL) return false;
        $origin_ext = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $origin_ext));
        if ($origin_ext === '')    return false;
        if ($origin_ext === 'gif') return 'gif';

        if (function_exists('wpc_image_plain_edge_on') && wpc_image_plain_edge_on()) return $origin_ext;

        if ($zone_is_cf === null) $zone_is_cf = self::zone_is_cf();
        if ($witness_ok === null) {
            $witness_ok = (function_exists('wpc_force_natural') && wpc_force_natural())
                || self::avif_natural_source_ok()
                || (class_exists('wps_cdn_rewrite') && wps_cdn_rewrite::wpc_webp_immediate_ok());
        }

        $jpeg_ceiling = class_exists('WPC_Negotiated_Delivery')
            && WPC_Negotiated_Delivery::is_active_jpeg()
            && !WPC_Negotiated_Delivery::is_active();

        $mode = WPC_Delivery_Resolver::single_url_format_mode(self::$settings, $inputs);
        $webp_barred = WPC_Delivery_Resolver::format_barred('webp', self::$settings, $inputs);
        $avif_barred = WPC_Delivery_Resolver::format_barred('avif', self::$settings, $inputs);

        if ($mode === 'same-ext') return $origin_ext;
        if ($jpeg_ceiling)        return $origin_ext;
        if ($mode === 'webp')     return $webp_barred ? $origin_ext : 'webp';
        if ($mode === 'avif')     return $avif_barred ? ($webp_barred ? $origin_ext : 'webp') : 'avif';

        if ($witness_ok) {
            if (!$zone_is_cf) return $webp_barred ? $origin_ext : 'webp';        
            $force = function_exists('wpc_force_natural') && wpc_force_natural($inputs);
            $nav   = class_exists('WPC_Delivery_Resolver') ? WPC_Delivery_Resolver::orch_nav_signal($inputs) : null;
            $closed = class_exists('WPC_Delivery_Resolver') && method_exists('WPC_Delivery_Resolver', 'cf_edge_closed')
                && WPC_Delivery_Resolver::cf_edge_closed($inputs);
            if ($force || ($nav === true && !$closed)) return $webp_barred ? $origin_ext : 'webp';
            return $origin_ext;
        }

        return $origin_ext;
    }

    public static function single_url_natural_prefer()
    {
        if (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL) return false;

        $opt = function_exists('get_option') ? get_option('wpc_single_url_natural_prefer', 1) : 1;
        return (bool) apply_filters('wpc_single_url_natural_prefer', !empty($opt));
    }

    public static function lazy_auto_aspect_safe($dw, $dh, $rw, $rh)
    {
        $dw = (int) $dw; $dh = (int) $dh; $rw = (int) $rw; $rh = (int) $rh;
        if ($dw <= 0 || $dh <= 0) return true;
        if ($rw <= 0 || $rh <= 0) return false;
        $declared = $dw / $dh;
        $real     = $rw / $rh;
        if ($real <= 0.0) return false;
        return (abs($declared - $real) / $real) <= 0.05;
    }

    public static function srcset_real_dims($tag)
    {
        $best = 0; $rw = 0; $rh = 0;
        if (preg_match('/\ssrcset\s*=\s*(["\'])(.*?)\1/is', (string) $tag, $ss)
            && preg_match_all('/(\d+)x(\d+)\.[a-z0-9]+\s+(\d+)w/i', $ss[2], $mm, PREG_SET_ORDER)) {
            foreach ($mm as $cand) {
                $cw = (int) $cand[3];
                if ($cw > $best) { $best = $cw; $rw = (int) $cand[1]; $rh = (int) $cand[2]; }
            }
        }
        return [$rw, $rh];
    }

    public static function auto_sizes_for_lazy_img($build_image_tag)
    {
        if (!is_string($build_image_tag) || $build_image_tag === '') return $build_image_tag;

        if (stripos($build_image_tag, 'data-wpc-nd') !== false || stripos($build_image_tag, 'data-wpc-md') !== false) return $build_image_tag;

        $la_set = (is_array(self::$settings) && isset(self::$settings['lazy-auto-sizes']))
            ? self::$settings
            : ((function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? get_option(WPS_IC_SETTINGS) : array());
        $la_on = (is_array($la_set) && !empty($la_set['lazy-auto-sizes']));
        if (!apply_filters('wpc_auto_sizes_lazy', $la_on, $build_image_tag)) return $build_image_tag;
        if (!preg_match('/\sloading\s*=\s*(["\'])lazy\1/i', $build_image_tag)) return $build_image_tag;
        if (!preg_match('/\ssrcset\s*=\s*["\'][^"\']*?\d+w(?=[\s,"\'])/i', $build_image_tag)) return $build_image_tag;
        if (!preg_match('/\ssizes\s*=\s*(["\'])(.*?)\1/i', $build_image_tag, $m)) return $build_image_tag;
        if (stripos($m[2], 'auto') !== false) return $build_image_tag;

        $aw = preg_match('/\swidth\s*=\s*["\']?(\d+)/i', $build_image_tag, $mw) ? (int) $mw[1] : 0;
        $ah = preg_match('/\sheight\s*=\s*["\']?(\d+)/i', $build_image_tag, $mh) ? (int) $mh[1] : 0;
        list($rw, $rh) = self::srcset_real_dims($build_image_tag);
        if (!self::lazy_auto_aspect_safe($aw, $ah, $rw, $rh)) return $build_image_tag;

        if ($aw <= 0 || $ah <= 0) {
            if ($rw > 0 && $rh > 0) {
                $build_image_tag = preg_replace('/<img\b/i', '<img width="' . $rw . '" height="' . $rh . '"', $build_image_tag, 1);
            } else {
                return $build_image_tag;
            }
        }
        return str_replace($m[0], ' sizes=' . $m[1] . 'auto, ' . $m[2] . $m[1], $build_image_tag);
    }

    public static function activate_lazy_srcset_auto($build_image_tag)
    {
        if (!is_string($build_image_tag) || $build_image_tag === '') return $build_image_tag;

        $la_set = (is_array(self::$settings) && isset(self::$settings['lazy-auto-sizes']))
            ? self::$settings
            : ((function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? get_option(WPS_IC_SETTINGS) : array());
        $la_on = (is_array($la_set) && !empty($la_set['lazy-auto-sizes']));
        if (!apply_filters('wpc_auto_sizes_lazy', $la_on, $build_image_tag)) return $build_image_tag;
        if (!preg_match('/\sloading\s*=\s*(["\'])lazy\1/i', $build_image_tag)) return $build_image_tag;

        if (!preg_match('/\sdata-srcset\s*=\s*(["\'])(.*?)\1/is', $build_image_tag, $ds)) return $build_image_tag;
        if (!preg_match('/\d+w(?=[\s,"\'])/', $ds[2])) return $build_image_tag;
        if (preg_match('/(?<![-\w])srcset\s*=/i', $build_image_tag)) return $build_image_tag;
        if (preg_match('/\sdata-src\s*=/i', $build_image_tag)) return $build_image_tag;         
        if (preg_match('/\sclass\s*=\s*["\'][^"\']*(swiper|slick|owl|carousel|flickity|splide|attachment-slider|size-slider)/i', $build_image_tag)) return $build_image_tag;

        $aw = preg_match('/\swidth\s*=\s*["\']?(\d+)/i', $build_image_tag, $mw) ? (int) $mw[1] : 0;
        $ah = preg_match('/\sheight\s*=\s*["\']?(\d+)/i', $build_image_tag, $mh) ? (int) $mh[1] : 0;
        list($rw, $rh) = self::srcset_real_dims(' srcset="' . $ds[2] . '"');
        if (!self::lazy_auto_aspect_safe($aw, $ah, $rw, $rh)) return $build_image_tag;

        $build_image_tag = preg_replace('/\sdata-srcset(\s*=)/i', ' srcset$1', $build_image_tag, 1);
        $build_image_tag = preg_replace('/\sdata-wpc-loaded\s*=\s*(["\'])true\1/i', '', $build_image_tag);
        return $build_image_tag;
    }

    public static function naturalize_svg_src($build_image_tag)
    {
        if (!is_string($build_image_tag) || $build_image_tag === '' || self::$zoneName === '') {
            return $build_image_tag;
        }
        if (stripos($build_image_tag, '.svg') === false || strpos($build_image_tag, '/u:') === false) {
            return $build_image_tag;
        }
        $zone_host = (string) self::$zoneName;
        $site_host = function_exists('site_url') ? (string) wp_parse_url(site_url(), PHP_URL_HOST) : '';
        $zone      = preg_quote(self::$zoneName, '#');
        return preg_replace_callback(
            '#((?:src|data-src)=")https://' . $zone . '(?:/q:[a-z0-9]+)?(?:/e:\d+)?/r:\d+/wp:\d+/w:\d+/u:(https?://[^"?]+?\.svg(?![\w-])(?:\?[^"]*|\#[^"]+)?)(")#i',
            function ($m) use ($zone_host, $site_host) {
                $origin = $m[2];
                $ohost  = (string) wp_parse_url($origin, PHP_URL_HOST);

                if ($ohost === ''
                    || (strcasecmp($ohost, $zone_host) !== 0 && ($site_host === '' || strcasecmp($ohost, $site_host) !== 0))) {
                    return $m[0];
                }

                $nat = preg_replace('#^https?://[^/]+#', 'https://' . $zone_host, $origin);
                return $m[1] . $nat . $m[3];
            },
            $build_image_tag
        );
    }

    public static function wpc_census_belowfold_map()
    {
        static $topByStem = null;
        if ($topByStem !== null) { return $topByStem; }
        $topByStem = [];
        try {
            if (!apply_filters('wpc_census_belowfold_veto', true)) {
                return $topByStem;
            }

            $isMobile = function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile();
            foreach (wps_ic_atf_observation::topsByStem($isMobile ? 'mobile' : 'desktop') as $stem => $top) {
                if (preg_match('/^[a-z0-9._@-]{3,}$/', (string) $stem)) {
                    $topByStem[$stem] = $top;
                }
            }
        } catch (\Throwable $e) {
            $topByStem = [];
        }
        return $topByStem;
    }

    public static function wpc_is_census_below_fold($tag)
    {

        try {
            if (!is_string($tag) || $tag === '') { return false; }
            $topByStem = self::wpc_census_belowfold_map();
            if (empty($topByStem)) { return false; }
            if (!preg_match('/\b(?:src|data-src|data-cp-src)\s*=\s*["\']([^"\']+)/i', $tag, $srcMatch)) {
                return false;
            }
            $fileName = strtolower((string) basename((string) parse_url($srcMatch[1], PHP_URL_PATH)));
            if ($fileName === '') { return false; }
            $foldPx = (int) apply_filters('wpc_lcp_census_fold', 1200);
            $joinedKey = wps_ic_atf_observation::joinKey($fileName, '', true);
            if ($joinedKey !== '') {
                return isset($topByStem[$joinedKey]) && $topByStem[$joinedKey] > $foldPx;
            }
            foreach ($topByStem as $stem => $top) {
                if ($top <= $foldPx) { continue; }
                if (preg_match('/^' . preg_quote($stem, '/') . '(?:-scaled)?(?:-\d+x\d+)?\.[a-z0-9]+$/i', $fileName)) {
                    return true;
                }
            }
            return false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static $naturalRungProofCache = [];

    public static function wpc_natural_rung_on_disk($base, $w, $h, $ext)
    {
        $w = (int) $w;
        $h = (int) $h;
        $base = (string) $base;
        if ($w <= 0 || $h <= 0 || $base === '' || !function_exists('wp_upload_dir')) {
            return false;
        }
        $key = $base . '-' . $w . 'x' . $h . '|' . strtolower((string) $ext);
        if (isset(self::$naturalRungProofCache[$key])) {
            return self::$naturalRungProofCache[$key];
        }
        $proven = false;
        $uploads = wp_upload_dir();
        $uploadsUrlPath = rtrim((string) wp_parse_url(isset($uploads['baseurl']) ? (string) $uploads['baseurl'] : '', PHP_URL_PATH), '/');
        $uploadsDir = rtrim(isset($uploads['basedir']) ? (string) $uploads['basedir'] : '', '/\\');
        if ($uploadsUrlPath !== '' && $uploadsDir !== '' && strpos($base, $uploadsUrlPath . '/') === 0
            && strpos($base, '..') === false) {
            $fileBase = $uploadsDir . rawurldecode(substr($base, strlen($uploadsUrlPath))) . '-' . $w . 'x' . $h . '.';
            foreach (array_unique([strtolower((string) $ext), 'jpg', 'jpeg', 'png', 'webp']) as $candidateExt) {
                if (@is_file($fileBase . $candidateExt)) {
                    $proven = true;
                    break;
                }
            }
        }
        self::$naturalRungProofCache[$key] = $proven;
        if (!$proven && function_exists('wpc_render_belt_note')) {
            static $notedStems = [];
            $stem = basename($base);
            if (!isset($notedStems[$stem])) {
                $notedStems[$stem] = 1;

                wpc_render_belt_note('natural-rung-kept-transform', count($notedStems) === 1
                    ? ['n' => 1, 'w' => $w, 'stem' => substr($stem, 0, 80)] : ['n' => 1], true);
            }
        }
        return $proven;
    }

    public static function naturalize_srcset_widths($build_image_tag)
    {
        if (!is_string($build_image_tag) || $build_image_tag === '' || self::$zoneName === '') return $build_image_tag;
        if (stripos($build_image_tag, 'srcset=') === false) return $build_image_tag;
        $zone = (string) self::$zoneName;
        return preg_replace_callback('/((?:data-)?srcset=")([^"]+)(")/i', function ($mm) use ($zone) {
            $raw = wpc_srcset_entries($mm[2]);
            if (count($raw) < 2) return $mm[0];

            $aspect = 0.0; $maxW = 0; $aspectW = 0;
            foreach ($raw as $e) {
                $p = preg_split('/\s+/', $e);
                if (count($p) < 2 || !preg_match('/^(\d+)w$/', $p[1], $dm)) continue;
                $maxW = max($maxW, (int) $dm[1]);

                if (preg_match('#-(\d+)x(\d+)\.[a-z0-9]+#i', $p[0], $a) && (int) $a[1] > $aspectW) {
                    $aspectW = (int) $a[1]; $aspect = (int) $a[2] / (int) $a[1];
                }
            }
            if ($aspect <= 0 || $maxW <= 0) return $mm[0];

            $naturalRungCount = 0;
            foreach ($raw as $candidate) {
                $candidateParts = preg_split('/\s+/', $candidate);
                if (count($candidateParts) >= 2 && strpos($candidateParts[0], '/u:') === false) { $naturalRungCount++; }
            }
            $dropPlainTransforms = ($naturalRungCount >= 2) && apply_filters('wpc_drop_plain_transform_rungs', true);
            $out = []; $seen = [];
            foreach ($raw as $e) {
                $p = preg_split('/\s+/', $e);
                if (count($p) < 2 || !preg_match('/^(\d+)w$/', $p[1], $dm) || strpos($p[0], '//' . $zone . '/') === false) {
                    $out[] = $e; continue;
                }
                $D = (int) $dm[1];
                if (isset($seen[$D])) continue;
                $seen[$D] = true;
                $url = $p[0];
                $isTransform = (strpos($url, '/u:') !== false);

                $probe = ($isTransform && preg_match('#/u:(https?://\S+)$#i', $url, $um)) ? $um[1] : $url;
                $ppath = (string) wp_parse_url(preg_replace('/\?.*$/', '', $probe), PHP_URL_PATH);
                if ($ppath === '') { $out[] = $e; continue; }
                $noext = preg_replace('/\.[a-z0-9]+$/i', '', $ppath);
                $ext   = strtolower((string) pathinfo($ppath, PATHINFO_EXTENSION)); if ($ext === '') $ext = 'webp';
                $fw    = preg_match('#-(\d+)x(\d+)$#', $noext, $wx) ? (int) $wx[1] : 0;

                if (($fw === $D) || ($fw === 0 && $D >= $maxW)) {
                    $out[] = 'https://' . $zone . $ppath . ' ' . $D . 'w';
                    continue;
                }
                if ($D > $maxW) { $out[] = $e; continue; }
                if ($fw > 0 && self::wpc_nw_crop_kept($ppath)) { $out[] = $e; continue; }

                $wpc_plainT = !$isTransform || strpos($url, '/wp:0/') !== false || strpos($url, '/wp:') === false;
                if (!in_array($ext, ['webp', 'avif'], true)
                    && (!$wpc_plainT || $D < 100 || apply_filters('wpc_naturalize_nextgen_only', false, $ppath))) {
                    if ($dropPlainTransforms && $isTransform && $wpc_plainT) { continue; }
                    $out[] = $e; continue;
                }
                $base = preg_replace('#-\d+x\d+$#', '', $noext);
                $h = (int) round($D * $aspect);
                if ($h <= 0) { $out[] = $e; continue; }
                $sizedSuffix = (function_exists('wpc_image_names_nw') && wpc_image_names_nw() && function_exists('wpc_v2_adaptive_variant_suffix')
                    && (in_array($ext, ['webp', 'avif'], true) || (function_exists('wpc_image_plain_on') && wpc_image_plain_on())))
                    ? wpc_v2_adaptive_variant_suffix($D, null) : '-' . $D . 'x' . $h;
                if (function_exists('wpc_v2_sizing_rungs_on') && wpc_v2_sizing_rungs_on() && preg_match('/-\d+w$/D', $sizedSuffix)
                    && !wpc_v2_sizing_rung_widths([$D], self::sourcePixelWidth($probe, $fw))) {
                    $out[] = $e;
                    continue;
                }

                if ($sizedSuffix === '-' . $D . 'x' . $h && !self::wpc_natural_rung_on_disk($base, $D, $h, $ext)) { $out[] = $e; continue; }
                $out[] = 'https://' . $zone . $base . $sizedSuffix . '.' . $ext
                    . ' ' . $D . 'w';
            }
            return $mm[1] . implode(', ', $out) . $mm[3];
        }, $build_image_tag);
    }

    public static function maybe_naturalize_single_src($build_image_tag)
    {
        if (!is_string($build_image_tag) || $build_image_tag === '') return $build_image_tag;

        static $ctx = null;
        if ($ctx === null) {
            $ok = false; $base_paths = [];
            if (self::$zoneName !== '' && self::single_url_natural_prefer()) {
                $witness = (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_webp_immediate_ok') && wps_cdn_rewrite::wpc_webp_immediate_ok())
                    || self::natural_assets_on()
                    || (function_exists('wpc_force_natural') && wpc_force_natural());
                if ($witness) {

                    $bp = function_exists('wpc_v2_upload_base_paths') ? wpc_v2_upload_base_paths() : ['/wp-content/uploads'];

                    $bp[] = '/storage';
                    $bp = array_values(array_unique(array_filter(array_map(function ($x) { return '/' . trim((string) $x, '/'); }, (array) $bp))));
                    $bp = (array) apply_filters('wpc_single_url_natural_bases', $bp);
                    if (!empty($bp)) { $ok = true; $base_paths = $bp; }
                }
            }
            $ctx = ['ok' => $ok, 'base_paths' => $base_paths];
        }
        if (empty($ctx['ok'])) return $build_image_tag;

        $base_paths = $ctx['base_paths'];
        $zone_host  = self::$zoneName;
        $site_host  = function_exists('site_url') ? (string) wp_parse_url(site_url(), PHP_URL_HOST) : '';
        $zone       = preg_quote(self::$zoneName, '#');

        return preg_replace_callback(
            '#(?<![-\w])(src="|data-src=")(https://' . $zone . '(?:/q:[a-z0-9]+)?(?:/e:\d+)?/r:\d+/wp:(\d+)/w:\d+/u:(https?://[^"]+?))(")#i',
            function ($m) use ($base_paths, $zone_host, $site_host) {
                if ((int) $m[3] === 0) return $m[0];
                $origin = $m[4];

                $ohost = (string) wp_parse_url($origin, PHP_URL_HOST);
                if ($ohost === ''
                    || (strcasecmp($ohost, (string) $zone_host) !== 0 && ($site_host === '' || strcasecmp($ohost, $site_host) !== 0))) {
                    return $m[0];
                }
                $clean = preg_replace('/\?.*$/', '', $origin);

                if (!preg_match('#-\d+x\d+\.(webp|avif)$#i', $clean)) return $m[0];
                $p = (string) wp_parse_url($clean, PHP_URL_PATH);

                $in_base = false;
                foreach ($base_paths as $bp) {
                    if ($p === $bp || strpos($p, $bp . '/') === 0) { $in_base = true; break; }
                }
                if (!$in_base) return $m[0];

                $nat_url = preg_replace('#^https?://[^/]+#', 'https://' . $zone_host, $origin);
                return $m[1] . $nat_url . $m[5];
            },
            $build_image_tag
        );
    }

    public static function picture_variant_dims_ok($disk_path, $native_w, $native_h)
    {
        if (defined('WPC_SKIP_PICTURE_VARIANT_VALIDATION') && WPC_SKIP_PICTURE_VARIANT_VALIDATION) return true;
        if (!is_string($disk_path) || $disk_path === '' || !@file_exists($disk_path)) return true;
        $native_w = (int) $native_w;
        $native_h = (int) $native_h;

        static $gis_memo = [];
        if (array_key_exists($disk_path, $gis_memo)) {
            $vd = $gis_memo[$disk_path];
        } else {
            $vd = @getimagesize($disk_path);
            $gis_memo[$disk_path] = $vd;
        }
        if (!is_array($vd) || empty($vd[0]) || empty($vd[1])) return true;
        $rw = (int) $vd[0];
        $rh = (int) $vd[1];
        if ($rw <= 2 || $rh <= 2) return false;

        $maxDim = (int) apply_filters('big_image_size_threshold', 2560);
        if ($maxDim > 0 && $native_w <= 0 && $native_h <= 0) {
            $ar = ($rw > 0 && $rh > 0) ? max($rw / $rh, $rh / $rw) : 99;

            if ($rw >= $maxDim && $rh >= $maxDim) return false;

            if ($ar >= 5.0 && max($rw, $rh) >= $maxDim) return false;
        }

        if ($native_w > 0 && $rw > $native_w + max(8, (int) ($native_w * 0.10))) return false;
        if ($native_h > 0 && $rh > $native_h + max(8, (int) ($native_h * 0.10))) return false;
        return true;
    }

    const VARIANT_NONE     = 0;
    const VARIANT_WITNESS  = 1;
    const VARIANT_RECORDED = 2;
    const VARIANT_ON_DISK  = 3;

    public static function wpc_variant_servable($attachment_id, $url, $fmt, $size_label = '', $disk_path = '', $width = 0)
    {
        static $c = [];
        $fmt = strtolower((string) $fmt);
        $attachment_id = (int) $attachment_id;
        $k = $attachment_id . '|' . $url . '|' . $fmt . '|' . $size_label . '|' . (int) $width;
        if (isset($c[$k])) return $c[$k];

        if ($disk_path === '' && $url !== '' && function_exists('site_url')) {
            $disk_path = str_replace(trailingslashit(site_url()), trailingslashit(ABSPATH), preg_replace('/\?.*$/', '', (string) $url));
        }
        if ($disk_path !== '' && @is_file($disk_path)) {
            $nw = 0; $nh = 0;
            if ($attachment_id > 0 && function_exists('wp_get_attachment_metadata')) {
                $m = wp_get_attachment_metadata($attachment_id);
                if (is_array($m)) { $nw = (int) ($m['width'] ?? 0); $nh = (int) ($m['height'] ?? 0); }
            }
            if (self::picture_variant_dims_ok($disk_path, $nw, $nh)) return $c[$k] = self::VARIANT_ON_DISK;

        }

        if ($attachment_id > 0 && function_exists('get_post_meta')) {
            static $lvc = [];
            if (!array_key_exists($attachment_id, $lvc)) {
                $lvc[$attachment_id] = get_post_meta($attachment_id, 'ic_local_variants', true);
            }
            $lv = $lvc[$attachment_id];
            if (is_array($lv)) {
                $sfx  = in_array($fmt, ['jpg', 'jpeg'], true) ? '' : '-' . $fmt;
                $keys = [];
                if ($size_label !== '') $keys[] = $size_label . $sfx;
                if ((int) $width > 0)   { $keys[] = 'wpc_' . (int) $width . $sfx; $keys[] = (int) $width . 'w' . $sfx; }
                foreach ($keys as $kk) {
                    if (isset($lv[$kk]) && is_array($lv[$kk])) {
                        $e = $lv[$kk];
                        $skipped = !empty($e['skipped'])
                            || (!empty($e['skipped_formats']) && is_array($e['skipped_formats']) && in_array($fmt, $e['skipped_formats'], true));
                        if ($skipped) return $c[$k] = self::VARIANT_NONE;
                        return $c[$k] = self::VARIANT_RECORDED;
                    }
                }
            }
        }

        $clean  = (string) preg_replace('/\?.*$/', '', (string) $url);
        $is_wxh = (bool) preg_match('/-\d+x\d+\.[a-z0-9]+$/i', $clean);
        if ($is_wxh) {
            if ($fmt === 'avif') {
                $w = self::picture_avif_emit_natural();
            } elseif ($fmt === 'webp') {
                $w = self::picture_webp_natural_ok();
            } else {
                $w = ($fmt === 'jpg' || $fmt === 'jpeg' || $fmt === 'png');
            }
            if ($w) return $c[$k] = self::VARIANT_WITNESS;
        }
        return $c[$k] = self::VARIANT_NONE;
    }

    public static function wpc_best_servable_format($attachment_id, $base_natural_url, $origin_ext, $size_label, $regime, $width = 0)
    {
        $origin_ext = strtolower((string) $origin_ext);
        $chain = ($regime === 'picture') ? ['avif', 'webp', $origin_ext] : ['webp', $origin_ext];
        if (in_array('avif', $chain, true) && !preg_match('/^(jpe?g|png)$/i', $origin_ext)) {
            $chain = array_values(array_diff($chain, ['avif']));
        }
        foreach ($chain as $f) {
            $u = preg_replace('/\.[a-z0-9]+$/i', '.' . $f, $base_natural_url);
            if (self::wpc_variant_servable($attachment_id, $u, $f, $size_label, '', $width) !== self::VARIANT_NONE) {
                return [$f, $u];
            }
        }
        return [$origin_ext, preg_replace('/\.[a-z0-9]+$/i', '.' . $origin_ext, $base_natural_url)];
    }

    public static function variant_oracle_enabled()
    {
        if (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL) return false;
        $opt = function_exists('get_option') ? get_option('wpc_variant_oracle_enabled', 0) : 0;
        return (bool) apply_filters('wpc_variant_oracle_enabled', !empty($opt));
    }

    public static function naturalize_asset_urls($html)
    {
        $cname = self::$zoneName;
        if (empty($cname) || !is_string($html) || $html === '' || strpos($html, '/a:') === false) {
            return $html;
        }
        $zq = preg_quote((string) $cname, '#');

        $s = '\\\\?/';
        $re = '#https:' . $s . $s . $zq . $s
            . '(?:m:[01]|font:true)' . $s . 'a:((?:https?:)?(?:' . $s . $s . ')?[^"\'\s)>]+)#i';
        $collapsed = 0;
        $fontDelivery = null;
        $out = preg_replace_callback(
            $re,
            function ($m) use ($cname, &$collapsed, &$fontDelivery) {
                $raw = $m[1];
                $escaped = (strpos($raw, '\\/') !== false);
                $unesc = $escaped ? str_replace('\\/', '/', $raw) : $raw;
                if (class_exists('wps_cdn_rewrite') && wps_cdn_rewrite::is_font_file_url($unesc)) {
                    $fontDelivery = $fontDelivery ?? wps_cdn_rewrite::font_delivery_policy();
                    $url = wps_cdn_rewrite::font_delivery_url($escaped ? str_replace('\\/', '/', $m[0]) : $m[0], '', $fontDelivery);
                    $url = $escaped ? str_replace('/', '\\/', $url) : $url;
                    $collapsed += (int) ($url !== $m[0]);
                    return $url;
                }
                if (!self::imageUrlMatchingSiteUrl($unesc)) {
                    return $m[0];
                }
                $p = @parse_url($unesc);
                if (empty($p['path'])) return $m[0];

                $collapsed++;
                if (substr(strtolower($p['path']), -3) === '.js' && apply_filters('wpc_scripts_same_origin', true)) {
                    return $escaped ? str_replace('/', '\\/', $unesc) : $unesc;
                }
                $natural = 'https://' . $cname . wpc_asset_native_tail($p);
                if ($escaped) $natural = str_replace('/', '\\/', $natural);
                return $natural;
            },
            $html
        );

        if ($collapsed > 0 && $out !== null && function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('transform-urls-naturalized', ['assets' => $collapsed], true);
        }
        return ($out === null) ? $html : $out;
    }

    public static function plain_image_cdn_on($settings = null)
    {
        if (!function_exists('get_option') || !defined('WPS_IC_SETTINGS')) {
            return false;
        }
        if (!is_array($settings)) {
            $settings = get_option(WPS_IC_SETTINGS);
        }
        if (!is_array($settings) || empty($settings['live-cdn']) || (string) $settings['live-cdn'] !== '1') {
            return false;
        }
        if (!class_exists('WPC_Negotiated_Delivery') && defined('WPS_IC_DIR') && @file_exists(WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php')) {
            require_once WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php';
        }
        if (!class_exists('WPC_Negotiated_Delivery') || !WPC_Negotiated_Delivery::cdn_images_enabled($settings)) {
            return false;
        }
        return !(function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed());
    }

    public static function plain_image_hosts($settings = null)
    {
        if (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL) {
            return [];
        }
        if (!function_exists('wpc_cdn_host') || !function_exists('apply_filters') || !apply_filters('wpc_plain_image_urls', true)) {
            return [];
        }
        if (!self::plain_image_cdn_on($settings)) {
            return [];
        }
        $home = function_exists('home_url') ? strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST)) : '';
        $out = [];
        foreach ([(string) wpc_cdn_host(), (string) get_option('ic_cdn_zone_name')] as $raw) {
            $host = strtolower(preg_replace('#/.*$#', '', trim($raw)));
            if ($host === '' || ($home !== '' && $host === $home) || in_array($host, $out, true)) {
                continue;
            }
            $out[] = $host;
        }
        return $out;
    }

    public static function plain_image_host($settings = null)
    {
        $hosts = self::plain_image_hosts($settings);
        return $hosts === [] ? '' : $hosts[0];
    }

    public static function plain_image_pattern(array $zones)
    {
        $sl = '\\\\?/';
        $ent = '(?:quot|apos|#0?3[49]|#x2[27])';
        $unit = [
            '\\\\(?=/)',
            '&(?>(?:amp;)?)(?!' . $ent . ';)',
            '\\([^()"\'\\s<>\\\\;|]*\\)',
            ',(?![\\s"\'<>)]|$)',
        ];
        $nest = '(?!\\\\?/q:[a-z0-9]+\\\\?/)';
        $pathUnit = '(?:' . $nest . '(?:' . implode('|', $unit) . '|[^"\'\\s<>\\\\?#|;&),]))';
        $queryUnit = '(?:' . implode('|', $unit) . '|[^"\'\\s<>\\\\#|;&),])';
        $after = '(?![\\w%\\~+@/-]|\\.\\w|\\\\(?=/)|,(?![\\s"\'<>)]|$))';
        $hostAlt = implode('|', array_map(function ($z) { return preg_quote($z, '~'); }, $zones));
        return '~((?:https?:)?' . $sl . $sl . '(?:' . $hostAlt . '))' . $sl . 'q:[a-z0-9]+((?:' . $sl
            . '[a-z]{1,3}:[^/"\'\\s,)<>\\\\]*)*?)' . $sl
            . 'u:(https?:' . $sl . $sl . $pathUnit . '+?\\.(jpe?g|png|gif|webp|avif|svg|ico|bmp))' . $after
            . '(\\?' . $queryUnit . '*)?(#[^"\'\\s<>\\\\|;&),]*)?~i';
    }

    public static function plain_image_urls($html, $settings = null, $scriptsOnly = false)
    {
        if (!is_string($html) || $html === '') {
            return $html;
        }
        $zones = self::plain_image_hosts($settings);
        if ($zones === []) {
            return $html;
        }
        $origins = [];
        foreach (['site_url', 'home_url'] as $urlFunc) {
            if (function_exists($urlFunc)) {
                $h = strtolower((string) wp_parse_url((string) $urlFunc(), PHP_URL_HOST));
                if ($h !== '') {
                    $origins[] = preg_replace('/^www\./', '', $h);
                }
            }
        }
        $count = 0;
        $re = self::plain_image_pattern($zones);
        $known = array_merge($origins, $zones);
        if ($scriptsOnly) {
            $out = preg_replace_callback('#(<script\b[^>]*>)(.*?)(</script>)#is', function ($m) use ($re, $known, $zones, &$count) {
                return $m[1] . self::plain_image_run($m[2], $re, $known, $zones, $count, 3) . $m[3];
            }, $html);
            if (!is_string($out)) {
                $out = $html;
            }
        } else {
            $ndTransforms = [];
            $html = WPC_Negotiated_Delivery::mask_metaless_urls($html, $ndTransforms);
            $out = self::unmaskValues(self::plain_image_run($html, $re, $known, $zones, $count, 0), $ndTransforms);
        }
        if ($count > 0 && function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('transform-urls-plain', ['images' => $count], true);
        }
        return $out;
    }

    private static function plain_image_run($html, $re, array $origins, array $zones, &$count, $depth)
    {
        if ($depth < 3 && strpos($html, 'data-code="') !== false) {
            $coded = preg_replace_callback('/data-code="([^"]+)"/', function ($m) use ($re, $origins, $zones, &$count, $depth) {
                $decoded = base64_decode($m[1], true);
                if ($decoded === false) {
                    return $m[0];
                }
                $next = self::plain_image_run($decoded, $re, $origins, $zones, $count, $depth + 1);
                return $next === $decoded ? $m[0] : 'data-code="' . base64_encode($next) . '"';
            }, $html);
            if (is_string($coded)) {
                $html = $coded;
            }
        }
        if (strpos($html, '/q:') === false) {
            return self::plain_mint_form($html, $zones);
        }
        $convert = function ($m, $type) use ($origins, &$count) {
            $escaped = strpos($m[0], '\\/') !== false;
            $origin = $escaped ? str_replace('\\/', '/', $m[3]) : $m[3];
            $plain = self::plain_image_path($origin, str_replace('\\/', '/', $m[2]), $type, $origins, isset($m[5]) ? $m[5] : '');
            if ($plain === null) {
                return $m[0];
            }
            $query = isset($m[5]) ? $m[5] : '';
            $fragment = (isset($m[6]) && $m[6] !== '#') ? $m[6] : '';
            $hint = $plain['src'] !== '' ? self::src_hint_qs($plain['src']) : '';
            if ($hint !== '' && !preg_match('/[?&]src=/', $query)) {
                $query = ($query === '') ? $hint : $query . (strpos($query, '&amp;') !== false ? '&amp;' : '&') . substr($hint, 1);
            }
            $count++;
            return $m[1] . ($escaped ? str_replace('/', '\\/', $plain['path']) : $plain['path']) . $query . $fragment;
        };
        $apply = function ($text, $type) use ($re, $convert) {
            for ($round = 0; $round < 3 && strpos($text, '/q:') !== false; $round++) {
                $next = preg_replace_callback($re, function ($m) use ($convert, $type) {
                    return $convert($m, $type);
                }, $text);
                if (!is_string($next) || $next === $text) {
                    break;
                }
                $text = $next;
            }
            return $text;
        };
        $typed = preg_replace_callback(
            '#' . self::openTag('source|link') . '#i',
            function ($tag) use ($apply) {
                if (strpos($tag[0], '/u:') === false) {
                    return $tag[0];
                }
                $type = (preg_match('/\stype\s*=\s*["\']image\/(webp|avif)["\']/i', $tag[0], $tm)) ? strtolower($tm[1]) : '';
                return $apply($tag[0], $type);
            },
            $html
        );
        if (!is_string($typed)) {
            $typed = $html;
        }
        return self::plain_mint_form($apply($typed, ''), $zones);
    }

    public static function plain_mint_form($html, array $zones)
    {
        if (!is_string($html) || $html === '' || $zones === [] || !preg_match('/-\d+(?:x\d+|w)\.(?:jpe?g|png)/i', $html)) {
            return $html;
        }
        if (class_exists('WPC_Delivery_Resolver') && WPC_Delivery_Resolver::format_barred('webp', self::$settings)) {
            return $html;
        }
        $hostAlt = implode('|', array_map(function ($z) { return preg_quote($z, '~'); }, $zones));
        $sl = '\\\\?/';
        $ent = '(?:quot|apos|#0?3[49]|#x2[27])';
        $queryUnit = '(?:\\\\(?=/)|&(?>(?:amp;)?)(?!' . $ent . ';)|\\([^()"\'\\s<>\\\\;|]*\\)|,(?![\\s"\'<>)]|$)|[^"\'\\s<>\\\\#|;&),])';
        $re = '~((?:https?:)?' . $sl . $sl . '(?:' . $hostAlt . '))((?:' . $sl
            . '[^/"\'\\s<>\\\\?#|;&),:]+)+?)-(\\d+(?:x\\d+|w))\\.(jpe?g|png)'
            . '(?![\\w%\\~+@/.-]|\\\\(?=/))(\\?' . $queryUnit . '*)?~i';
        $out = preg_replace_callback($re, function ($m) {
            $escaped = strpos($m[2], '\\/') !== false;
            $path = $escaped ? str_replace('\\/', '/', $m[2]) : $m[2];
            if (self::plain_path_on_disk($path . '-' . $m[3] . '.' . $m[4]) !== false) {
                return $m[0];
            }
            $query = isset($m[5]) ? $m[5] : '';
            if (!preg_match('/[?&;]src=/i', $query)) {
                $hint = self::src_hint_qs(strtolower($m[4]));
                if ($hint === '') {
                    return $m[0];
                }
                $query = ($query === '' || $query === '?') ? $hint : $query . (strpos($query, '&amp;') !== false ? '&amp;' : '&') . substr($hint, 1);
            }
            return $m[1] . $m[2] . '-' . $m[3] . '.webp' . $query;
        }, $html);
        return is_string($out) ? $out : $html;
    }

    public static function plain_fallback_path($path)
    {
        $path = (string) $path;
        $clean = (string) preg_replace('/\?.*$/', '', $path);
        if (preg_match('/^([^?#]*)\.(?:webp|avif)\?(?:[^#]*?&(?:amp;)?)?src=(jpe?g|png|gif|webp)(?=[&#]|$)/i', $path, $m)) {
            $clean = $m[1] . '.' . $m[2];
        }

        if (preg_match('/^(.*)-\d+(?:x\d+|w)\.(jpe?g|png|gif|webp)$/i', $clean, $r) && self::plain_path_on_disk($clean) === false && self::plain_path_on_disk($r[1] . '.' . $r[2]) === true) {
            return $r[1] . '.' . $r[2];
        }
        return $clean;
    }

    public static function plain_path_on_disk($path)
    {
        static $memo = [];
        $roots = self::plain_disk_roots();
        $path = (string) $path;
        if (array_key_exists($path, $memo)) {
            return $memo[$path];
        }
        $found = null;
        if (strpos($path, '..') === false) {
            foreach ($roots as $urlPath => $dir) {
                if (strpos($path, $urlPath) === 0) {
                    $found = @is_file($dir . rawurldecode(substr($path, strlen($urlPath))));
                    if ($found) {
                        break;
                    }
                }
            }
        }
        if (count($memo) < 4096) {
            $memo[$path] = $found;
        }
        return $found;
    }

    private static function plain_disk_roots()
    {
        static $roots = null;
        if ($roots === null) {
            $roots = [];
            if (function_exists('wp_upload_dir')) {
                $uploads = wp_upload_dir();
                $urlPath = rtrim((string) wp_parse_url(isset($uploads['baseurl']) ? (string) $uploads['baseurl'] : '', PHP_URL_PATH), '/');
                $dir = rtrim(isset($uploads['basedir']) ? (string) $uploads['basedir'] : '', '/\\');
                if ($urlPath !== '' && $dir !== '') {
                    $roots[$urlPath . '/'] = $dir . '/';
                }
            }
            if (defined('WP_CONTENT_DIR') && function_exists('content_url')) {
                $urlPath = rtrim((string) wp_parse_url((string) content_url(), PHP_URL_PATH), '/');
                if ($urlPath !== '' && !isset($roots[$urlPath . '/'])) {
                    $roots[$urlPath . '/'] = rtrim((string) WP_CONTENT_DIR, '/\\') . '/';
                }
            }
        }
        return $roots;
    }

    public static function wpc_image_preload_missing($url, $device = 'both', $baseUrl = '')
    {
        static $uploads = null;
        static $memo = [];
        if ((function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_preload_file_check') === 1)
            || !apply_filters('wpc_lcp_preload_exists_gate', true)) {
            return false;
        }
        $url = html_entity_decode((string) $url, ENT_QUOTES);
        $parts = parse_url($url);
        $home = parse_url((string) home_url());
        $lcpOnly = function_exists('wpc_policy_cohort') && (wpc_policy_cohort('preload_lcp_only') === 1
            || (class_exists('wps_ic_atf_observation') && wps_ic_atf_observation::planOn()));
        if ($lcpOnly && is_array($parts) && !empty($parts['host'])) {
            $zoneHosts = array_merge(self::plain_image_hosts(), [strtolower((string) self::$zoneName), strtolower((string) get_option('ic_cdn_zone_name'))]);
            if (in_array(strtolower($parts['host']), $zoneHosts, true) && !isset($parts['user']) && !isset($parts['pass'])) {
                $inner = strrpos($url, '/u:http');
                if ($inner !== false) {
                    $url = substr($url, $inner + 3);
                } elseif (preg_match('#^https?://[^/]+/m:0/a:(https?://.+)$#i', $url, $wrapped)) {
                    $url = $wrapped[1];
                } else {
                    $path = (string) ($parts['path'] ?? '');
                    if (!empty($parts['query']) && preg_match('/(?:^|&)src=(jpe?g|png|webp)(?:&|$)/i', $parts['query'], $source)) {
                        $path = preg_replace('/\.(?:webp|avif)$/i', '.' . strtolower($source[1]), $path);
                    }
                    if (preg_match('/-\d+(?:w|x\d+)\.(?:jpe?g|png|webp|avif)$/i', $path)) {
                        $fallback = self::plain_fallback_path($path);
                        if ($fallback !== $path) { $path = $fallback; }
                        elseif (self::plain_path_on_disk($path) !== true) {
                            return $baseUrl !== '' && $baseUrl !== $url && self::wpc_image_preload_missing($baseUrl, $device);
                        }
                    }
                    $url = ($home['scheme'] ?? 'https') . '://' . ($home['host'] ?? '')
                        . (isset($home['port']) ? ':' . $home['port'] : '') . '/' . ltrim($path, '/');
                }
                $parts = parse_url($url);
            }
        }
        if (!is_array($parts) || empty($parts['path']) || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), ['http', 'https'], true))
            || (!empty($parts['host']) && (strcasecmp($parts['host'], $home['host'] ?? '') !== 0
                || ($parts['port'] ?? null) !== ($home['port'] ?? null)))
            || (empty($parts['host']) && substr($url, 0, 1) !== '/')) {
            return false;
        }
        $path = rawurldecode($parts['path']);
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if (strpos($path, '..') !== false || strpos($path, "\0") !== false || strpos($path, '\\') !== false
            || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif', 'svg', 'svgz', 'ico', 'bmp', 'tif', 'tiff', 'heic', 'heif', 'jxl', 'apng'], true)) {
            return false;
        }
        if ($uploads === null) {
            $uploads = function_exists('wp_upload_dir') ? (array) wp_upload_dir() : [];
        }
        $dir = rtrim((string) ($uploads['basedir'] ?? ''), '/\\');
        $base = parse_url((string) ($uploads['baseurl'] ?? ''));
        $prefix = rtrim(rawurldecode((string) ($base['path'] ?? '')), '/') . '/';
        $file = '';
        if (empty($uploads['error']) && $dir !== '' && preg_match('~^(?:/|[a-z]:[\\\\/])~i', $dir)
            && strpos($dir, '://') === false && $prefix !== '/' && strpos($path, $prefix) === 0
            && !empty($base['host']) && strcasecmp($base['host'], $home['host'] ?? '') === 0
            && ($base['port'] ?? null) === ($home['port'] ?? null)) {
            $file = $dir . '/' . substr($path, strlen($prefix));
        }
        if ($file === '' && function_exists('wpc_policy_cohort') && wpc_policy_cohort('preload_origin_files') === 1
            && defined('WP_CONTENT_DIR') && function_exists('content_url')) {
            $content = parse_url((string) content_url());
            $prefix = rtrim(rawurldecode((string) ($content['path'] ?? '')), '/') . '/cache/';
            $dir = rtrim(WP_CONTENT_DIR, '/\\') . '/cache';
            if (!empty($content['host']) && strcasecmp($content['host'], $home['host'] ?? '') === 0
                && ($content['port'] ?? null) === ($home['port'] ?? null) && strpos($path, $prefix) === 0
                && preg_match('~^(?:/|[a-z]:[\\\\/])~i', $dir) && strpos($dir, '://') === false
                && strpos($dir, '..') === false) {
                $file = $dir . '/' . substr($path, strlen($prefix));
            }
        }
        if ($file === '') {
            return false;
        }
        $memoKey = $lcpOnly ? $file . '|lcp' : $file;
        if (array_key_exists($memoKey, $memo)) {
            return $memo[$memoKey];
        }
        if (@is_file($file) || (!$lcpOnly && self::wpc_preload_redirectable($url))) {
            return $memo[$memoKey] = false;
        }
        $memo[$memoKey] = true;
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('lcp-preload-skip-missing-file', '', '', ['dev' => (string) $device, 'ext' => $ext]);
        }
        if (function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('lcp-preload-skip-missing-file', ['files' => 1, 'srcset_dropped' => 0, 'dev' => (string) $device, 'ext' => $ext]);
        }
        return $memo[$memoKey];
    }

    private static function wpc_preload_redirectable($url)
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (preg_match('~^/.*/wp-content/uploads/.+\.(?:avif|webp)$|^/wp-content/uploads/.+\.(?:avif|webp)$~', $path)) {
            return true;
        }
        if (strpos($path, '/uploads/') === false
            || !preg_match('#^(.*/)([^/]+)-(\d{2,4})(?:x\d{2,4}|w)\.(avif|webp|jpe?g|png)$#i', $path, $m)) {
            return false;
        }
        if (!preg_match('/^(?:avif|webp)$/i', $m[4])) {
            $door = function_exists('wpc_v2_fast404_enabled') && wpc_v2_fast404_enabled() && function_exists('wpc_v2_fast404_file')
                && wpc_v2_fast404_file() !== '' && @is_file(wpc_v2_fast404_file());
            if (apply_filters('wpc_preload_early_404_door', $door) || (defined('WPC_RUNG_INTERCEPT_OFF') && WPC_RUNG_INTERCEPT_OFF)
                || !apply_filters('wpc_rung_intercept_enabled', true)) {
                return false;
            }
        }
        foreach (['.jpg', '.jpeg', '.png', '-scaled.jpg', '-scaled.jpeg', '-scaled.png'] as $extension) {
            $id = self::wpc_att_id(rtrim((string) site_url(), '/') . $m[1] . $m[2] . $extension);
            if ($id > 0) {
                $meta = wp_get_attachment_metadata($id);
                return is_array($meta) && !empty($meta['file']);
            }
        }
        return false;
    }

    public static function plain_disk_width($path)
    {
        $path = (string) $path;
        if (strpos($path, '..') !== false) {
            return 0;
        }
        foreach (self::plain_disk_roots() as $urlPath => $dir) {
            if (strpos($path, $urlPath) === 0) {
                $file = $dir . rawurldecode(substr($path, strlen($urlPath)));
                if (!@is_file($file)) {
                    continue;
                }
                if (function_exists('wpc_image_file_dims')) {
                    $dims = wpc_image_file_dims($file);
                } else {
                    $size = function_exists('getimagesize') ? @getimagesize($file) : false;
                    $dims = (is_array($size) && !empty($size[0])) ? [(int) $size[0]] : null;
                }
                return (is_array($dims) && !empty($dims[0])) ? (int) $dims[0] : 0;
            }
        }
        return 0;
    }

    public static function plain_image_path($origin, $segs, $type, array $hosts, $query = '')
    {
        $parts = wp_parse_url($origin);
        $host = isset($parts['host']) ? preg_replace('/^www\./', '', strtolower((string) $parts['host'])) : '';
        $path = isset($parts['path']) ? (string) $parts['path'] : '';
        if ($host === '' || !in_array($host, $hosts, true) || $path === ''
            || strpos($path, '/q:') !== false || strpos($path, '/u:') !== false
            || !preg_match('/^(.*)\.(jpe?g|png|gif|webp|avif|svg|ico|bmp)$/i', $path, $pm)) {
            return null;
        }
        $stem = $pm[1];
        $ext = strtolower($pm[2]);
        $source = (preg_match('/[?&;]src=([a-z0-9]+)/i', (string) $query, $sm)) ? strtolower($sm[1]) : $ext;
        if (!self::natural_lane_takes_source($source)) {
            return null;
        }
        $wp = preg_match('#/wp:(\d)(?=/|$)#', $segs, $x) ? (int) $x[1] : 0;
        $w = preg_match('#/w:(\d+)(?=/|$)#', $segs, $x) ? (int) $x[1] : 0;
        $retina = $w > 5 && preg_match('#/r:1(?=/|$)#', $segs);
        $raster = in_array($ext, ['jpg', 'jpeg', 'png'], true);
        $fmt = $ext;
        if ($raster && ($wp === 2 || ($wp === 1 && $type === 'webp'))) {
            $fmt = ($wp === 2) ? 'avif' : 'webp';
            if (class_exists('WPC_Delivery_Resolver') && WPC_Delivery_Resolver::format_barred($fmt, self::$settings)) {
                $fmt = ($fmt === 'avif' && !WPC_Delivery_Resolver::format_barred('webp', self::$settings)) ? 'webp' : $ext;
            }
        }
        $name = $stem;
        if ($w > 5 && in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'avif'], true)) {
            $suffix = function ($width, $meta) {
                if (function_exists('wpc_v2_adaptive_variant_suffix')) {
                    return wpc_v2_adaptive_variant_suffix($width, $meta);
                }
                return '-' . (int) $width . 'x' . (int) round($width * $meta['height'] / $meta['width']);
            };
            $proven = function ($base, $rung) use ($ext, $raster) {
                if ($raster || !preg_match('/^-(\d+)x(\d+)$/', $rung, $box)) {
                    return $rung !== '';
                }
                return self::wpc_natural_rung_on_disk($base, (int) $box[1], (int) $box[2], $ext);
            };
            if (preg_match('#^(.*)-(\d+)x(\d+)$#', $stem, $d) && (int) $d[2] > 0 && (int) $d[3] > 0 && (!$raster || self::plain_path_on_disk($d[1] . '.' . $pm[2]) === true)) {
                if ($retina) {
                    $w = min($w * 2, (int) $d[2]);
                }
                $h = (int) round($w * (int) $d[3] / (int) $d[2]);
                if ($w < (int) $d[2] && $h > 0) {
                    $rung = $suffix($w, ['width' => (int) $d[2], 'height' => (int) $d[3]]);
                    if (preg_match('/^-\d+w$/', $rung) && self::wpc_nw_crop_kept($origin)) {
                        $rung = '-' . $w . 'x' . $h;
                    }
                    if ($proven($d[1], $rung)) {
                        $name = $d[1] . $rung;
                    }
                }
            } elseif (function_exists('wp_get_attachment_metadata')) {
                $id = self::wpc_att_id($origin);
                $meta = $id > 0 ? wp_get_attachment_metadata($id) : null;
                if ($retina && is_array($meta) && !empty($meta['width'])) {
                    $w = min($w * 2, (int) $meta['width']);
                }
                if (is_array($meta) && !empty($meta['width']) && !empty($meta['height'])) {
                    $base = preg_replace('/-scaled$/', '', $stem);
                    $ownFile = !empty($meta['file']) ? preg_replace('/-scaled$/', '', pathinfo((string) $meta['file'], PATHINFO_FILENAME)) : '';
                    $isOriginal = ($ownFile !== '') ? (basename($base) === $ownFile) : !preg_match('/-(?:\d+x\d+|\d+w)$/', $stem);
                    if ($w < (int) $meta['width'] && $isOriginal) {
                        $rung = $suffix($w, $meta);
                        if ($proven($base, $rung)) {
                            $name = $base . $rung;
                        }
                    }
                } elseif ($raster && self::plain_path_on_disk($path) === true) {
                    $nw = $retina ? $w * 2 : $w;
                    $fileWidth = self::plain_disk_width($path);
                    if ($fileWidth > 0 && $nw < $fileWidth) {
                        $name = $stem . '-' . $nw . 'w';
                    }
                }
            }
        }
        return ['path' => $name . '.' . (($fmt === $ext) ? $pm[2] : $fmt), 'src' => ($fmt === $ext) ? '' : $ext];
    }

    public function allLinks($html)
    {
        $html = preg_replace_callback('/https?:(\/\/[^"\']*\.(?:svg|css|js|ico|icon))/i', [__CLASS__, 'cdnAllLinks'], $html);

        return $html;
    }

    public function cdnAllLinks($image)
    {
        $src_url = $image[0];
        if (wps_cdn_rewrite::is_font_file_url($src_url)) {
            return wps_cdn_rewrite::font_delivery_url($src_url);
        }

        if (strpos($src_url, '.js') !== false && apply_filters('wpc_scripts_same_origin', true)) {
            return $src_url;
        }

        if ($this->defaultExcluded($src_url)) {
            return $src_url;
        }

        if (self::isExcludedFrom('cdn', $src_url)) {
            return $src_url;
        }

        if (strpos($src_url, self::$zoneName) !== false) {
            return $src_url;
        }

        if (!self::isExcludedLink($src_url)) {

            if (self::$externalUrlEnabled == '0' || empty(self::$externalUrlEnabled)) {
                if (!self::imageUrlMatchingSiteUrl($src_url)) {
                    return $src_url;
                }
            }

            if (strpos($src_url, self::$zoneName) === false) {

                if ((strpos($src_url, '.css') !== false || strpos($src_url, '.js') !== false) && !self::natural_assets_on()) {
                    return $src_url;
                }

                if (stripos($src_url, '/cache/wp-cio-fonts/') !== false) {
                    return $src_url;
                }
                if (strpos($src_url, '.css') !== false) {
                    if (self::$css == "1") {
                        $fileMinify = self::$cssMinify;

                        if (!empty(self::$settings['font-subsetting']) && self::$settings['font-subsetting'] == '1') {
                            $fileMinify = '1';
                        }

                        $newSrc = wpc_asset_zone_url(self::$zoneName, 'm:' . $fileMinify, self::reformatUrl($src_url), $src_url);
                    }
                } elseif (strpos($src_url, '.js') !== false) {
                    if (self::$js == "1") {

                        if (apply_filters('wpc_scripts_same_origin', true)) {
                            return $src_url;
                        }
                        $fileMinify = self::$jsMinify;
                        if (self::isExcluded('js_minify', $src_url)) {
                            $fileMinify = '0';
                        }

                        $newSrc = wpc_asset_zone_url(self::$zoneName, 'm:' . $fileMinify, self::reformatUrl($src_url), $src_url);
                    }
                } else {
                    $newSrc = wpc_asset_zone_url(self::$zoneName, 'm:0', self::reformatUrl($src_url), $src_url);
                }

                return $newSrc;
            }
        }

        return $image[0];
    }

    public static function zone_crit_urls_off()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_zone_crit_urls') === 1;
    }

    public static function bg_preload_scan_off()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_bg_preload_scan') === 1;
    }

    public static function bg_hero_match_on()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('bg_hero_match') === 1;
    }

    public static function cdn_on()
    {
        $live = null;
        if (class_exists('wps_cdn_rewrite') && isset(wps_cdn_rewrite::$cdnEnabled)) {
            $live = wps_cdn_rewrite::$cdnEnabled;
        }
        if ($live === null) {
            $settings = (function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? get_option(WPS_IC_SETTINGS) : null;
            $live = is_array($settings) && isset($settings['live-cdn']) ? $settings['live-cdn'] : null;
        }
        return (string) $live === '1';
    }

    public static function wpc_zone_delayed_js_url($url)
    {
        if (!is_string($url) || $url === '' || strpos($url, 'data:') === 0) {
            return $url;
        }
        if (!apply_filters('wpc_delayed_js_on_cdn', true)) {
            return $url;
        }
        if (!self::cdn_on()) {
            return $url;
        }
        $jsCdnSetting = null;
        if (class_exists('wps_cdn_rewrite') && isset(wps_cdn_rewrite::$js)) {
            $jsCdnSetting = wps_cdn_rewrite::$js;
        }
        if ($jsCdnSetting === null) {
            $settings = (function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? get_option(WPS_IC_SETTINGS) : null;
            if (!is_array($settings)) {
                return $url;
            }
            $jsCdnSetting = isset($settings['js']) ? $settings['js'] : null;
        }
        if ((string) $jsCdnSetting !== '1') {
            return $url;
        }
        if (empty(self::$zoneName) || !is_string(self::$zoneName) || strpos(self::$zoneName, '/') !== false) {
            return $url;
        }
        if (!self::natural_assets_on()) {
            return $url;
        }
        if (strpos($url, self::$zoneName) !== false) {
            return $url;
        }
        $absoluteUrl = self::reformatUrl($url);
        if (!is_string($absoluteUrl) || strpos($absoluteUrl, 'http') !== 0) {
            return $url;
        }
        if (!self::imageUrlMatchingSiteUrl($absoluteUrl)) {
            return $url;
        }
        if (self::isExcludedLink($absoluteUrl) || self::isExcludedFrom('cdn', $absoluteUrl)) {
            return $url;
        }

        if (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'isExcludedFrom')
            && wps_cdn_rewrite::isExcludedFrom('cdn', $absoluteUrl)) {
            return $url;
        }
        $urlParts = @parse_url($absoluteUrl);
        if (empty($urlParts['path']) || !preg_match('/\.m?js$/i', $urlParts['path'])) {
            return $url;
        }
        if (stripos($urlParts['path'], '/wp-admin/') !== false) {
            return $url;
        }

        $query = (string) @parse_url($url, PHP_URL_QUERY);

        $assetVersion = (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'reformat_url'))
            ? (string) @parse_url((string) wps_cdn_rewrite::reformat_url($absoluteUrl), PHP_URL_QUERY) : '';
        if ($assetVersion !== '' && !preg_match('/(?:^|&)(?:js_icv|icv_random)=/', $query)) {
            $query = ($query !== '') ? $query . '&' . $assetVersion : $assetVersion;
        }
        return 'https://' . self::$zoneName . $urlParts['path'] . ($query !== '' ? '?' . $query : '');
    }

    public static function imageUrlMatchingSiteUrl($image)
    {
        $site_url = self::$siteUrl;
        $stripped = str_replace(['https://', 'http://'], '', $image);
        $site_url = str_replace(['https://', 'http://'], '', $site_url);

        if (strpos($stripped, '.css') !== false || strpos($stripped, '.js') !== false) {
            foreach (self::$defaultExcludedList as $i => $excluded_string) {
                if (strpos($stripped, $excluded_string) !== false) {
                    return false;
                }
            }
        }

        $site_host = preg_replace('/^www\./i', '', (string) strtok($site_url, '/'));
        if ($site_host !== '' && preg_match_all('#https?://([^/"\'\s>)]+)#i', $image, $host_matches) && !empty($host_matches[1])) {
            foreach ($host_matches[1] as $h) {
                $h = preg_replace('/^www\./i', '', (string) strtok($h, ':'));
                if (strcasecmp($h, $site_host) === 0) {
                    return true;
                }
            }
            return false;
        }

        if (strpos($stripped, $site_url) === false) {

            return false;
        } else {

            return true;
        }
    }

    public static function imageExclusionsOn()
    {
        return !(defined('WPC_SLIDER_DUMMY_SKIP_OFF') && WPC_SLIDER_DUMMY_SKIP_OFF)
            && function_exists('wpc_policy_cohort') && wpc_policy_cohort('slider_dummy_skip') === 1
            && (!function_exists('apply_filters') || apply_filters('wpc_slider_dummy_skip', true) !== false);
    }

    public static function isExcludedImageTag($tag, $readOnly = false)
    {
        return stripos($tag, 'data-lazyload') !== false && self::imageExclusionsOn()
            && (!$readOnly || !wps_ic_lazy_verdict::sliderImgVerbatimOn()) && self::isSliderDummyImageTag($tag);
    }

    public static function isSliderDummyImageTag($tag)
    {
        if (stripos($tag, 'data-lazyload') === false || !preg_match('~^<img(?=[\x20\t\r\n\f/>])~i', $tag)) {
            return false;
        }
        $lazy = self::tagAttribute($tag, 'data-lazyload');
        if (trim(self::attributeText($lazy['raw'] ?? '', ENT_QUOTES | ENT_HTML5)) === '') {
            return false;
        }
        $src = self::tagAttribute($tag, 'src');
        if (!empty($src['raw']) && self::isExcluded($tag, $src['raw'])) {
            return true;
        }
        $class = self::tagAttribute($tag, 'class');
        return (bool) preg_match('/(?:^|[\x20\t\r\n\f])(?:rs-lazyload|tp-rs-img)(?=[\x20\t\r\n\f]|$)/i',
            self::attributeText($class['raw'] ?? '', ENT_QUOTES | ENT_HTML5));
    }

    const EXCLUDED_IMAGE_TOKEN = '<wpc-excluded-img-';

    public static function maskExcludedImageTags($html, &$excluded)
    {
        $excluded = [];
        if (!self::imageExclusionsOn() || !is_string($html) || stripos($html, 'data-lazyload') === false) {
            return $html;
        }
        $prefix = self::EXCLUDED_IMAGE_TOKEN;
        while (stripos($html, $prefix) !== false) { $prefix .= '-'; }
        $pattern = '~<!--.*?(?:-->|$)|<(?<raw>script|style|textarea|title|xmp|iframe|noembed|noframes)(?=[\x20\t\r\n\f/>])'
            . self::TAG_TAIL . '.*?(?:</\k<raw>\s*>|$)|(?<image><img(?=[\x20\t\r\n\f/>])'
            . self::TAG_TAIL . ')|' . self::openTag('[a-z][a-z0-9:_-]*') . '~is';
        $masked = preg_replace_callback($pattern, static function ($match) use (&$excluded, $prefix) {
            if (empty($match['image']) || !self::isSliderDummyImageTag($match['image'])) {
                return $match[0];
            }
            $token = $prefix . count($excluded) . '>';
            $excluded[$token] = $match[0];
            return $token;
        }, $html);
        if (!is_string($masked)) {
            $excluded = [];
            return $html;
        }
        return $masked;
    }

    public static function isExcluded($image_element, $image_link = '')
    {
        $image_path = '';

        if (empty($image_link)) {
            preg_match('@src="([^"]+)"@', $image_element, $match_url);
            if (!empty($match_url)) {
                $image_path = $match_url[1];
                $basename_original = basename($match_url[1]);
            } else {
                $basename_original = basename($image_element);
            }
        } else {
            $image_path = $image_link;
            $basename_original = basename($image_link);
        }

        preg_match("/([0-9]+)x([0-9]+)\.[a-zA-Z0-9]+/", $basename_original, $matches);
        if (empty($matches)) {

            $basename = $basename_original;
        } else {

            $basename = str_replace('-' . $matches[1] . 'x' . $matches[2], '', $basename_original);
        }

        if (!empty(self::$excludedList)) {
            foreach (self::$excludedList as $i => $excluded) {
                if (strpos($basename, $excluded) !== false) {
                    return true;
                }
            }
        }

        if (!empty(self::$excludedList) && in_array($basename, self::$excludedList)) {
            return true;
        }

        return false;
    }

    public function externalUrls($html, $isAmp)
    {
        $html = preg_replace_callback('/https?:[^)\s"\'<>]+\.(jpg|jpeg|png|gif|svg|css|js|ico|icon)(?![^.\w]*\.[^.\w]*)/i', function ($image) use ($isAmp) {
            return $this->cdnExternalUrls($image, $isAmp);
        }, $html);

        return $html;
    }

    public function cdnExternalUrls($image, $isAmp)
    {
        $src_url = $image[0];
        $width = 1;

        if ($isAmp) {
            $width = 600;
        }

        if (strpos($src_url, 'optimize.js') !== false) {
            return $src_url;
        }

        if (self::isExcludedFrom('cdn', $src_url) || $src_url == 'https://www.ico') {
            return $src_url;
        }

        if (strpos($src_url, self::$zoneName) !== false) {
            return $src_url;
        }

        $wpc_z  = (string) self::$zoneName;
        $wpc_oh = function_exists('home_url') ? (string) wp_parse_url(home_url(), PHP_URL_HOST) : '';
        if ($wpc_z === '' || ($wpc_oh !== '' && strcasecmp($wpc_z, $wpc_oh) === 0)) {
            return $src_url;
        }

        $wpc_ah = (string) wp_parse_url($src_url, PHP_URL_HOST);
        if ($wpc_ah !== '' && $wpc_oh !== '' && strcasecmp($wpc_ah, $wpc_oh) !== 0) {
            return $src_url;
        }

        $webp = '/wp:' . self::$webp;
        if (self::isExcludedFrom('webp', $src_url)) {
            $webp = '';
        }

        if (self::isExcludedFrom('cdn', $src_url)) {
            return $src_url;
        }

        if (!self::isExcludedLink($src_url)) {
            if (strpos($src_url, self::$zoneName) === false) {

                foreach (self::$defaultExcludedList as $i => $excluded_string) {
                    if (strpos($src_url, $excluded_string) !== false) {
                        return $src_url;
                    }
                }

                $newSrc = $src_url;

                if (stripos($src_url, '/cache/wp-cio-fonts/') !== false) {
                    return $src_url;
                }
                if (strpos($src_url, '.css') !== false) {
                    if (self::$css == "1") {

                        if (!empty(self::$settings['font-subsetting']) && self::$settings['font-subsetting'] == '1') {
                            self::$cssMinify = '1';
                        }

                        $newSrc = wpc_asset_zone_url(self::$zoneName, 'm:' . self::$cssMinify, self::reformatUrl($src_url), $src_url);
                    }
                } elseif (strpos($src_url, '.js') !== false) {

                    if (self::$js == "1" && !apply_filters('wpc_scripts_same_origin', true)) {
                        $newSrc = wpc_asset_zone_url(self::$zoneName, 'm:' . self::$jsMinify, self::reformatUrl($src_url), $src_url);
                    }
                } else {
                    if (strpos($src_url, '.svg') !== false) {
                        $newSrc = wpc_asset_zone_url(self::$zoneName, 'm:0', self::reformatUrl($src_url), $src_url);
                    } elseif (preg_match('/\.gif(\?|#|$)/i', $src_url) && !self::cf_is_delivery()) {

                        $newSrc = $src_url;
                    } else {
                        $newSrc = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $this::getCurrentMaxWidth($width, self::isExcludedFrom('adaptive', $src_url)) . '/u:' . self::uForCdn($src_url);
                    }
                }
                return $newSrc;
            }
        }

        return $image[0];
    }

    public static function getCurrentMaxWidth($Width, $skipped = false)
    {
        if ($skipped) {
            return '1';
        }

        if (self::$isMobile && self::$adaptiveEnabled) {
            $mobile_width = (int) get_option('wpc-min-mobile-width');
            return $mobile_width > 0 ? $mobile_width : 400;
        }

        if ($Width == 'logo') {
            return '1';
        }

        return $Width;
    }

    public static $wpc_census_dbg = [];

    public static function wpc_census_slot($stem)
    {
        $widthsByStem = wps_ic_atf_observation::widths(wps_ic_atf_observation::SCOPE_ALL);
        if ($stem === '' || !isset($widthsByStem[$stem])) { return ['m' => 0, 'd' => 0]; }
        $slot = $widthsByStem[$stem];
        return [
            'm' => self::wpc_census_width_usable($slot['m'], $stem) ? (int) $slot['m'] : 0,
            'd' => self::wpc_census_width_usable($slot['d'], $stem) ? (int) $slot['d'] : 0,
        ];
    }

    public static function wpc_census_stem_usable($entry)
    {
        return self::wpc_census_width_usable((int) $entry['css_w'], (string) $entry['stem']);
    }

    private static function wpc_census_width_usable($width, $stem)
    {
        return $width >= 24 && $width <= 2000 && strlen($stem) >= 3
            && preg_match('/^[A-Za-z0-9._@-]+$/', $stem);
    }

    private static function apply_lcp_fallback_sizes(array &$original_img_tag, $pageSrcset, $image_source)
    {
        $widthAttr = isset($original_img_tag['original_tags']['width']) ? $original_img_tag['original_tags']['width'] : '';
        $pageSizes = wps_ic_atf_observation::replace_retired_capped_ladder(
            isset($original_img_tag['original_tags']['sizes']) ? $original_img_tag['original_tags']['sizes'] : '',
            $widthAttr,
            $pageSrcset
        );
        if ($pageSizes === '') {
            $pageSizes = wps_ic_atf_observation::fallback_sizes($widthAttr, $pageSrcset);
        } else {

            $pageSizes = (string) preg_replace('/^auto\s*,\s*/i', '', $pageSizes);
        }
        if ($pageSizes === '') {
            unset($original_img_tag['original_tags']['sizes']);
        } else {
            $original_img_tag['original_tags']['sizes'] = $pageSizes;
        }
    }

    public static function wpc_census_slot_sizes($imageUrl, $imgTag = '')
    {
        try {
            if (!apply_filters('wpc_nd_measured_sizes', true) || !class_exists('wps_ic_image_sizing')) { return ''; }
            $tagWidth = preg_match('/\swidth\s*=\s*["\']?(\d+)/', (string) $imgTag, $wm) ? (int) $wm[1] : 0;
            if (wps_ic_image_sizing::noShrink()) {
                $tagWidth = wps_ic_image_sizing::tagPixels($imgTag, 'width');
            }
            $tagHeight = wps_ic_image_sizing::tagPixels($imgTag, 'height');
            $owner = new wps_ic_image_sizing();
            $answer = $owner->sizesFor((string) $imageUrl, $tagWidth, $tagHeight, null, wps_ic_image_sizing::tagSrcsets($imgTag));
            return (string) $answer['sizes'];
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function wpc_lcp_json_file()
    {
        return self::wpc_resolve_lcp_json_file(true);
    }

    public static function wpc_page_lcp_json_file()
    {
        return self::wpc_resolve_lcp_json_file(false);
    }

    private static function wpc_resolve_lcp_json_file($allowHomeFallback)
    {
        static $resolvedFiles = [];
        $memoKey = $allowHomeFallback ? 'page-or-home' : 'page-own';
        if (isset($resolvedFiles[$memoKey])) {
            return $resolvedFiles[$memoKey];
        }
        $lcpJsonFile = '';
        try {
            if (defined('WPS_IC_CRITICAL') && class_exists('wps_ic_url_key') && function_exists('home_url')) {
                $candidateKeys = [];
                try {
                    $requestUrl = isset($_SERVER['REQUEST_URI'])
                        ? home_url(strtok((string) $_SERVER['REQUEST_URI'], '?')) : '';
                    if ($requestUrl !== '') { $candidateKeys[] = (new wps_ic_url_key())->setup($requestUrl); }
                } catch (\Throwable $e) {
                }
                if ($allowHomeFallback) {
                    try {
                        $candidateKeys[] = (new wps_ic_url_key())->setup(home_url('/'));
                    } catch (\Throwable $e) {
                    }
                }
                foreach (array_unique(array_filter($candidateKeys)) as $candidateKey) {
                    if (@is_readable(WPS_IC_CRITICAL . $candidateKey . '/lcp.json')) {
                        $lcpJsonFile = WPS_IC_CRITICAL . $candidateKey . '/lcp.json';
                        break;
                    }
                }
            }

            if ($lcpJsonFile === '' && class_exists('wps_criticalCss')) {
                $criticalFiles = (new wps_criticalCss())->criticalExists(true);
                if (!empty($criticalFiles['desktop']) && @is_readable(dirname($criticalFiles['desktop']) . '/lcp.json')) {
                    $lcpJsonFile = dirname($criticalFiles['desktop']) . '/lcp.json';
                }
            }
        } catch (\Throwable $e) {
            $lcpJsonFile = '';
        }
        $resolvedFiles[$memoKey] = $lcpJsonFile;
        return $lcpJsonFile;
    }

    public static function wpc_lcp_has_hero_preload()
    {
        return !empty(wps_ic_atf_observation::lcpPreloadHints());
    }

    public static function wpc_census_rung_targets($imageUrl)
    {
        static $rungWidthsByStem = null;
        if ($rungWidthsByStem === null) {
            $rungWidthsByStem = [];
            try {

                foreach (['mobile', 'desktop'] as $device) {
                    foreach (wps_ic_atf_observation::rows(wps_ic_atf_observation::SCOPE_ALL, $device) as $observation) {
                        if (empty($observation['css_w']) || !self::wpc_census_stem_usable($observation)) { continue; }
                        $cssWidth = (int) $observation['css_w'];
                        $observedStem = wps_ic_atf_observation::rowKey($observation['stem'], false, $observation);
                        if (!isset($rungWidthsByStem[$observedStem])) { $rungWidthsByStem[$observedStem] = []; }

                        $dprs = apply_filters('wpc_census_rung_dprs', [1.0, 1.75, 2.0]);
                        foreach ((array) $dprs as $dpr) {
                            $dpr = (float) $dpr;
                            if ($dpr < 1 || $dpr > 4) { continue; }
                            $rungWidthsByStem[$observedStem][(int) ceil($cssWidth * $dpr)] = true;
                        }
                    }
                }
            } catch (\Throwable $e) {
                $rungWidthsByStem = [];
            }
        }
        $imageStem = wps_ic_atf_observation::joinKey((string) $imageUrl, self::imageStem($imageUrl));
        $targets = (!empty($rungWidthsByStem) && $imageStem !== '' && isset($rungWidthsByStem[$imageStem])) ? array_keys($rungWidthsByStem[$imageStem]) : [];
        if ($targets !== [] && function_exists('wpc_rung_flat_graphic_url') && wpc_rung_flat_graphic_url($imageUrl)) {
            $targets = [];
        }
        if (isset($_GET['wpc_census_dbg']) && count(self::$wpc_census_dbg) < 60) {
            self::$wpc_census_dbg[] = ['stem' => $imageStem, 'map' => array_keys((array) $rungWidthsByStem), 'targets' => $targets];
        }
        return $targets;
    }

    public static function imageStem($imageUrl)
    {
        $imageStem = strtolower(basename((string) preg_replace('/[?#].*$/', '', (string) $imageUrl)));
        $imageStem = (string) preg_replace('/\.(?:jpe?g|png|webp|avif|gif)$/i', '', $imageStem);
        return (string) preg_replace('/(?:-\d+x\d+)?$/', '', (string) preg_replace('/-scaled$/', '', $imageStem), 1);
    }

    public static function sourcePixelWidth($imageUrl, $widthHint = 0)
    {
        if (function_exists('wpc_policy_cohort') && wpc_policy_cohort('sizing_v1') === 1
            && !empty(self::$zoneName)
            && strcasecmp((string) wp_parse_url($imageUrl, PHP_URL_HOST), self::$zoneName) === 0
            && preg_match('~^https?://[^/]+/[^?#]*?/u:(https?://.+)$~iD', $imageUrl, $origin)) {
            $imageUrl = $origin[1];
        }
        $width = (int) $widthHint;
        $attachmentId = (int) self::wpc_att_id($imageUrl);
        if ($attachmentId > 0 && function_exists('wp_get_attachment_metadata')) {
            $meta = wp_get_attachment_metadata($attachmentId);
            if (is_array($meta) && !empty($meta['width']) && !empty($meta['height']) && (int) $meta['width'] > 0) {
                $width = ($width > 0) ? min($width, (int) $meta['width']) : (int) $meta['width'];
            }
        }

        if (preg_match('#-(\d{2,5})x(\d{2,5})(?:-scaled)?\.(?:jpe?g|png|gif|webp|avif)(?:[?\#]|$)#i', (string) $imageUrl, $suffixMatch)) {
            $suffixWidth = (int) $suffixMatch[1];
            if ($suffixWidth >= 100) {
                $width = ($width > 0) ? min($width, $suffixWidth) : $suffixWidth;
            }
        }

        if ($width === 0) {
            $trueDims = self::wpc_true_image_dimensions($imageUrl);
            if (is_array($trueDims)) {
                $trueWidth = (int) ($trueDims['width'] ?? $trueDims[0] ?? 0);
                if ($trueWidth > 0) { $width = $trueWidth; }
            }
        }
        return $width;
    }

    public static function cappedRungTargets($imageUrl)
    {
        $targets = self::wpc_census_rung_targets($imageUrl);
        if (empty($targets)) {
            return $targets;
        }
        $ceiling = self::sourcePixelWidth($imageUrl);
        if ($ceiling <= 0) {
            return $targets;
        }
        $kept = [];
        $dropped = false;
        foreach ($targets as $width) {
            if ((int) $width > $ceiling) {
                $dropped = true;
                continue;
            }
            $kept[] = (int) $width;
        }
        if ($dropped && !in_array($ceiling, $kept, true)) {
            $kept[] = $ceiling;
        }
        return $kept;
    }

    public static function wpc_census_format_rungs($imageUrl, $format)
    {
        try {
            if (empty(self::$apiUrl)) { return []; }
            $targets = self::cappedRungTargets($imageUrl);
            if (empty($targets)) { return []; }
            $flag = ($format === 'avif') ? '2' : '0';
            $out = [];
            foreach ($targets as $w) {
                $w = (int) $w;
                if ($w >= 100) {
                    $out[] = self::$apiUrl . '/r:' . self::$isRetina . '/wp:' . $flag . '/w:' . $w
                        . '/u:' . self::uForCdn($imageUrl) . ' ' . $w . 'w';
                }
            }
            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function buildLcpSrcset($imageUrl, $srcWidthHint = 0)
    {
        $candidates = [];
        foreach (self::lcpSrcsetUrls($imageUrl, $srcWidthHint) as $w => $url) {
            $candidates[] = $url . ' ' . $w . 'w';
        }
        return implode(', ', $candidates);
    }

    public static function lcpSrcsetUrls($imageUrl, $srcWidthHint = 0, $requireSourceWidth = false, $webp = null, $webpExcluded = false, $measured = false)
    {
        $widths = [];
        if ($measured && apply_filters('wpc_lcp_measured_width', true)) {
            $widths = array_filter(self::cappedRungTargets($imageUrl), static function ($width) { return $width >= 100; });
            sort($widths);
        }
        if ($widths === []) {
            $widths = self::lcpSrcsetWidths($imageUrl, $srcWidthHint, $requireSourceWidth);
        }
        if ($widths === []) return [];
        $webpSegment = '/wp:' . ($webp ?? self::$webp);
        if (self::isExcludedFrom('webp', $imageUrl)) {
            $webpSegment = '';
        } elseif ($webpExcluded) {
            $webpSegment = '/wp:0';
        }
        $source = self::uForCdn($imageUrl);
        $candidates = [];
        foreach ($widths as $w) {
            $candidates[$w] = self::$apiUrl . '/r:' . self::$isRetina . $webpSegment . '/w:' . $w . '/u:' . $source;
        }
        return $candidates;
    }

    public static function lcpSrcsetWidths($imageUrl, $srcWidthHint = 0, $requireSourceWidth = false)
    {
        $maxW = !empty(self::$settings['maxWidth']) ? (int) self::$settings['maxWidth'] : 2560;
        if ($maxW < 100) $maxW = 2560;

        $widths = [400, 480, 640, 720, 800, 960, 1100, 1200, 1280, 1366, 1440, 1600, 1800, 2048, 2560];

        if (self::$isMobile && self::$adaptiveEnabled) {
            $mobile_cap_raw = (int) get_option('wpc-min-mobile-width', 400);
            $mobile_cap = (int) apply_filters('wpc_mobile_srcset_cap', $mobile_cap_raw, $imageUrl);
            if ($mobile_cap > 0) {
                $widths_capped = array_values(array_filter($widths, function ($w) use ($mobile_cap) {
                    return $w <= $mobile_cap;
                }));
                if (!empty($widths_capped)) $widths = $widths_capped;
            }
        }

        $effective_max = $maxW;

        $attachment_id = (int) self::wpc_att_id($imageUrl);
        if ($attachment_id > 0 && function_exists('wp_get_attachment_metadata')) {
            $am = wp_get_attachment_metadata($attachment_id);
            if (is_array($am) && !empty($am['width']) && !empty($am['height'])) {
                $sw = (int) $am['width'];
                $sh = (int) $am['height'];
                if ($sh > $sw && $sh > 0) {

                    $effective_max = (int) floor($maxW * ($sw / $sh));
                }
            }
        }
        $src_w_for_cap = self::sourcePixelWidth($imageUrl, $srcWidthHint);
        if ($requireSourceWidth && $src_w_for_cap <= 0) return [];
        if ($src_w_for_cap > 0) $effective_max = min($effective_max, $src_w_for_cap);

        $widths = array_unique(array_map(function ($w) use ($effective_max) {
            return min($w, $effective_max);
        }, $widths));

        foreach (self::wpc_census_rung_targets($imageUrl) as $census_width) {
            $census_width = (int) $census_width;
            if ($census_width >= 100) {
                $widths[] = min($census_width, $effective_max);
            }
        }
        $widths = array_unique($widths);
        sort($widths);
        return $widths;
    }

    public function favIcon($html)
    {
        $html = preg_replace_callback('/<link\s+([^>]+[\s\'"])?rel\s*=\s*[\'"]icon[\'"]/is', [__CLASS__, 'checkFavIcon'], $html);

        return $html;
    }

    public function checkFavIcon($html)
    {
        if (empty($html)) {
            return 'no favicon';
        } else {
            return print_r([$html], true);
        }
    }

    public function runCriticalAjax($html)
    {

        if (str_contains($html, 'wpcRunningCritical')) {
            return $html;
        } else {
            $html = preg_replace_callback('/<\/body>/si', [__CLASS__, 'addCriticalAjax'], $html, 1);
        }

        return $html;
    }

    public function addCriticalAjax($args)
    {
        global $post;

        if (!empty($_GET['test_adding_critical_ajax']) && function_exists('current_user_can') && current_user_can('manage_options')) {
            $script  = esc_html(print_r($post, true));
            $script .= esc_html((string) ($_SERVER['HTTP_HOST'] ?? '') . (string) ($_SERVER['REQUEST_URI'] ?? ''));
            return $script;
        }

        if ($this->isWooCartOrCheckout()) {
            return '</body>';
        }

        $wpc_crit_post_id = (isset($post) && !empty($post->ID)) ? $post->ID : '';
        if ($wpc_crit_post_id === '' && function_exists('is_front_page') && (is_front_page() || is_home())) {
            $wpc_crit_post_id = 'home';
        }

        $script = '';
        if (!empty($wpc_crit_post_id)) {

            $realUrl = rawurlencode((string) ($_SERVER['HTTP_HOST'] ?? '') . (string) ($_SERVER['REQUEST_URI'] ?? ''));

            $script = str_replace(['__WPC_CRIT_POST_ID__', '__WPC_CRIT_REAL_URL__'], [(string) $wpc_crit_post_id, $realUrl], self::wpc_crit_kick_script());

        }
        return $script . '</body>';
    }

    public static function wpc_nav_hover_hold_off()
    {
        return (defined('WPC_NAV_HOVER_HOLD_OFF') && WPC_NAV_HOVER_HOLD_OFF)
            || (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_nav_hover_hold') === 1)
            || apply_filters('wpc_nav_hover_hold', true) === false;
    }

    public static function wpc_json_object_after($html, $key)
    {
        if (!preg_match('/"' . preg_quote($key, '/') . '"\s*:\s*\{/', (string) $html, $m, PREG_OFFSET_CAPTURE)) {
            return '';
        }
        $start = $m[0][1] + strlen($m[0][0]) - 1;
        $len = strlen($html);
        $depth = 0;
        $inStr = false;
        for ($i = $start; $i < $len; $i++) {
            $c = $html[$i];
            if ($inStr) {
                if ($c === '\\') {
                    $i++;
                } elseif ($c === '"') {
                    $inStr = false;
                }
            } elseif ($c === '"') {
                $inStr = true;
            } elseif ($c === '{') {
                $depth++;
            } elseif ($c === '}' && --$depth === 0) {
                return substr($html, $start, $i - $start + 1);
            }
        }
        return '';
    }

    public static function wpc_nav_hover_guard_tag($html)
    {
        $html = (string) $html;
        if (self::wpc_nav_hover_hold_off()) {
            return stripos($html, 'elementor-nav-menu') === false ? '' : '<style id="wpc-nav-hover-guard">'
                . 'html:not(.wpc-js-live) .elementor-nav-menu li.menu-item-has-children:hover>ul.sub-menu{display:block;position:absolute;top:100%;left:0;z-index:99999;width:max-content;min-width:100%;max-width:90vw}'
                . 'html:not(.wpc-js-live) .elementor-nav-menu li.menu-item-has-children:hover>ul.sub-menu>li>a{white-space:nowrap}'
                . 'html:not(.wpc-js-live) .elementor-nav-menu li li.menu-item-has-children:hover>ul.sub-menu{top:0;left:100%}'
                . '</style>';
        }
        $css = '';
        $fine = '';
        $hold = [];
        $owned = [];
        if (stripos($html, 'elementor-nav-menu') !== false) {
            $g = 'html:not(.wpc-js-live) .elementor-nav-menu li.menu-item-has-children:hover>ul.sub-menu';
            $n = 'html:not(.wpc-js-live) .elementor-nav-menu li li.menu-item-has-children:hover>ul.sub-menu';
            $r = 'html[dir=rtl]:not(.wpc-js-live) .elementor-nav-menu li.menu-item-has-children:hover>ul.sub-menu';
            $rn = 'html[dir=rtl]:not(.wpc-js-live) .elementor-nav-menu li li.menu-item-has-children:hover>ul.sub-menu';
            $css .= $g . '{display:block;position:absolute;top:100%;inset-inline-start:0;z-index:99999;width:max-content;min-width:100%;max-width:90vw}'
                . $g . '>li>a{white-space:nowrap}'
                . $n . '{top:0;inset-inline-start:100%}'
                . '@supports not (inset-inline-start:0){' . $g . '{left:0}' . $n . '{left:100%}' . $r . '{left:auto;right:0}' . $rn . '{left:auto;right:100%}}';
            $hold[] = '.elementor-nav-menu li.menu-item-has-children';
        }
        if (stripos($html, 'jet-menu-item-has-children') !== false
            && ($msJson = self::wpc_json_object_after($html, 'menuSettings')) !== '') {
            $set = json_decode($msJson, true);
            $set = is_array($set) ? $set : [];
            $open = isset($set['jetMenuMegaOpenSubType']) && is_string($set['jetMenuMegaOpenSubType']) && $set['jetMenuMegaOpenSubType'] !== '' ? $set['jetMenuMegaOpenSubType'] : 'hover';
            $width = isset($set['jetMenuMegaWidthType']) && is_string($set['jetMenuMegaWidthType']) && $set['jetMenuMegaWidthType'] !== '' ? $set['jetMenuMegaWidthType'] : 'container';
            $ajax = isset($set['jetMenuMegaAjax']) && in_array($set['jetMenuMegaAjax'], [true, 1, 'true', '1'], true);
            if ($open === 'hover') {
                $show = '{opacity:1;visibility:visible;pointer-events:auto;top:100%}';
                $fine .= 'html:not(.wpc-js-live) .jet-menu .jet-simple-menu-item:hover>.jet-sub-menu' . $show
                    . 'html:not(.wpc-js-live) .jet-menu .jet-simple-menu-item li:hover>.jet-sub-menu{opacity:1;visibility:visible;pointer-events:auto;top:0}';
                $hold[] = '.jet-menu .jet-simple-menu-item.jet-menu-item-has-children';
                if ($width === 'container' && !$ajax) {
                    $fine .= 'html:not(.wpc-js-live) .jet-menu .jet-mega-menu-item:hover>.jet-sub-mega-menu' . $show;
                    $hold[] = '.jet-menu .jet-mega-menu-item.jet-menu-item-has-children';
                    if (preg_match('/\bvar\s+CxCollectedCSS\s*=\s*(\{.*?\})\s*;\s*(?:\n|<\/script>|\/\/)/s', $html, $cx)) {
                        $data = json_decode($cx[1], true);
                        $rules = is_array($data) && isset($data['css']) && is_string($data['css']) ? $data['css'] : '';
                        if ($rules !== '' && preg_match_all('/\.jet-menu-item-(\d+)\s*>\s*\.jet-sub-mega-menu\s*\{\s*width\s*:\s*([0-9.]+(?:px|%|vw|em|rem))\s*(?:!\s*important)?/i', $rules, $w, PREG_SET_ORDER)) {
                            $seen = [];
                            foreach ($w as $m) {
                                if (isset($seen[$m[1]]) || count($seen) >= 50) {
                                    continue;
                                }
                                $seen[$m[1]] = 1;
                                $fine .= 'html:not(.wpc-js-live) .jet-menu .jet-menu-item-' . $m[1] . ':hover>.jet-sub-mega-menu{width:' . $m[2] . '}';
                            }
                        }
                    }
                }
                $owned[] = '.jet-menu-hover';
            }
        }
        if ($css === '' && $fine === '') {
            return '';
        }
        return '<style id="wpc-nav-hover-guard" data-wpc-hold="' . htmlspecialchars(implode(',', $hold), ENT_QUOTES) . '" data-wpc-owned="' . htmlspecialchars(implode(',', $owned), ENT_QUOTES) . '">'
            . $css . ($fine === '' ? '' : '@media (hover:hover) and (pointer:fine){' . $fine . '}') . '</style>';
    }

    public static function wpc_crit_kick_script()
    {
        return <<<'SCRIPT'
<script type="text/javascript">
    let wpcRunningCritical = false;

    function handleUserInteraction() {
        if (typeof ngf298gh738qwbdh0s87v_vars === 'undefined') {
            return;
        }

        if (wpcRunningCritical) {
            return;
        }

        wpcRunningCritical = true;

        var xhr = new XMLHttpRequest();
        xhr.open("POST", ngf298gh738qwbdh0s87v_vars.ajaxurl, true);
        xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
        xhr.onreadystatechange = function() {
            if (xhr.readyState == 4 && xhr.status == 200) {
                var response = JSON.parse(xhr.responseText);
                if (response.success) {
                    console.log("Started Critical Call");
                }
            }
        };

        xhr.send("action=wpc_send_critical_remote&postID=__WPC_CRIT_POST_ID__&realUrl=__WPC_CRIT_REAL_URL__");

        removeEventListeners();
    }

    function removeEventListeners() {
        document.removeEventListener("keydown", handleUserInteraction);
        document.removeEventListener("mousedown", handleUserInteraction);
        document.removeEventListener("mousemove", handleUserInteraction);
        document.removeEventListener("touchmove", handleUserInteraction);
        document.removeEventListener("touchstart", handleUserInteraction);
        document.removeEventListener("touchend", handleUserInteraction);
        document.removeEventListener("wheel", handleUserInteraction);
        document.removeEventListener("visibilitychange", handleUserInteraction);
        document.removeEventListener("load", handleUserInteraction);
    }

    document.addEventListener("keydown", handleUserInteraction);
    document.addEventListener("mousedown", handleUserInteraction);
    document.addEventListener("mousemove", handleUserInteraction);
    document.addEventListener("touchmove", handleUserInteraction);
    document.addEventListener("touchstart", handleUserInteraction);
    document.addEventListener("touchend", handleUserInteraction);
    document.addEventListener("wheel", handleUserInteraction);
    document.addEventListener("visibilitychange", handleUserInteraction);
    document.addEventListener("load", handleUserInteraction);
</script>
SCRIPT;
    }

    public function isWooCartOrCheckout()
    {

        if (class_exists('WooCommerce')) {

            if (is_cart() || is_checkout()) {
                return true;
            }
        }
        return false;
    }

    public static function wpc_mask_inert($html)
    {
        $html = (string) $html;
        $length = strlen($html);
        $out = $html;
        $at = 0;
        while (preg_match('~<!--|<(script|style|textarea|title|xmp|iframe|noembed|noframes|noscript|plaintext|template)(?=[\s/>])~i', $html, $open, PREG_OFFSET_CAPTURE, $at)) {
            $start = $open[0][1];
            if ($open[0][0] === '<!--') {
                $close = strpos($html, '-->', $start + 4);
                $stop = $close === false ? $length : $close + 3;
                $from = $start;
            } else {
                $name = strtolower($open[1][0]);
                if (!preg_match('~\G<' . $name . self::TAG_TAIL . '~is', $html, $tag, 0, $start)) {
                    break;
                }
                $from = $start + strlen($tag[0]);
                $stop = $length;
                if ($name === 'template') {
                    $depth = 1;
                    $scan = $from;
                    while (preg_match('~<template(?=[\s/>])|</template(?=[\s/>])~i', $html, $hit, PREG_OFFSET_CAPTURE, $scan)) {
                        $depth += $hit[0][0][1] === '/' ? -1 : 1;
                        if ($depth === 0) {
                            $stop = $hit[0][1];
                            break;
                        }
                        $scan = $hit[0][1] + 1;
                    }
                } elseif ($name !== 'plaintext') {
                    $close = stripos($html, '</' . $name, $from);
                    $stop = $close === false ? $length : $close;
                }
            }
            if ($stop > $from) {
                $out = substr_replace($out, str_repeat(' ', $stop - $from), $from, $stop - $from);
            }
            $at = max($stop, $start + 1);
        }
        return $out;
    }

    const HEADER_LOGO_TOKEN = '/(?<![a-z0-9])(?:elementor-widget-theme-site-logo|navbar-brand|logo_container|custom-logo|site-logo|logo|brand)(?![a-z0-9])/i';

    const HEADER_LOGO_NAME = '/(?<![a-z])(?:elementor-widget-theme-site-logo|navbar-brand|logo_container|custom-logo|site-logo|logo|brand)(?![a-z])/i';

    const HEADER_LOGO_FILE = '/(?<![a-z])(?:custom-logo|site-logo|logo|brand)(?![a-z])/i';

    private static function wpc_header_logo_file($name)
    {
        return (bool) preg_match(self::HEADER_LOGO_FILE, preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', (string) $name));
    }

    private static function wpc_header_logo_named(array $attrs)
    {
        return (bool) preg_match(self::HEADER_LOGO_NAME, preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', ($attrs['id'] ?? '') . ' ' . ($attrs['class'] ?? '')));
    }

    private static function wpc_header_logo_home(array $attrs)
    {
        if (in_array('home', preg_split('/\s+/', strtolower(trim($attrs['rel'] ?? ''))), true)) {
            return true;
        }
        $href = trim(html_entity_decode((string) ($attrs['href'] ?? ''), ENT_QUOTES));
        $link = $href === '' ? false : parse_url($href);
        if ($link === false || !function_exists('home_url')) {
            return false;
        }
        $home = parse_url(home_url('/'));
        if (isset($link['host'])) {
            $strip = '/^www\./i';
            if (strcasecmp(preg_replace($strip, '', $link['host']), preg_replace($strip, '', (string) ($home['host'] ?? ''))) !== 0) {
                return false;
            }
            $path = $link['path'] ?? '/';
        } elseif (isset($link['scheme']) || !isset($link['path']) || $link['path'][0] !== '/') {
            return false;
        } else {
            $path = $link['path'];
        }
        return rtrim($path, '/') === rtrim((string) ($home['path'] ?? '/'), '/');
    }

    private static function wpc_header_logo_regions($masked)
    {
        $regions = [];
        if (preg_match_all('~' . self::openTag('header') . '|</?(?:article|main)(?=[\s/>])~i', $masked, $tags, PREG_OFFSET_CAPTURE)) {
            $depth = 0;
            foreach ($tags[0] as list($tag, $offset)) {
                if ($tag[1] === '/') {
                    $depth = max(0, $depth - 1);
                } elseif (stripos($tag, '<header') !== 0) {
                    $depth++;
                } elseif ($depth === 0) {
                    $regions[$offset] = [$tag, 'header'];
                }
            }
        }
        if (preg_match_all('~<([a-z][a-z0-9]*+)(?=[^>]*(?:banner|masthead|site-header|elementor-location-header))' . self::TAG_TAIL . '~i', $masked, $marked, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            foreach ($marked as $match) {
                if (in_array(strtolower($match[1][0]), ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'], true)) {
                    continue;
                }
                $attrs = self::wpc_tag_attribute_map($match[0][0]);
                $classes = preg_split('/\s+/', strtolower(trim($attrs['class'] ?? '')));
                if (in_array('banner', preg_split('/\s+/', strtolower(trim($attrs['role'] ?? ''))), true)
                    || in_array(strtolower(trim($attrs['id'] ?? '')), ['masthead', 'site-header'], true)
                    || array_intersect(['masthead', 'site-header', 'elementor-location-header'], $classes) !== []) {
                    $regions[$match[0][1]] = [$match[0][0], strtolower($match[1][0])];
                }
            }
        }
        ksort($regions, SORT_NUMERIC);
        return $regions;
    }

    public static function wpc_header_logo_image($html, $device, $criticalCss)
    {
        $html = (string) $html;
        $masked = self::wpc_mask_inert($html);
        $regions = self::wpc_header_logo_regions($masked);
        if ($regions === []) {
            return [];
        }

        $measured = wps_ic_atf_observation::lcpElement($device, true);
        if (wps_ic_atf_observation::elementNotImage($measured) || ($measured['lcp_confidence'] ?? '') === 'derived'
            || wps_ic_atf_observation::lcpHeld($device, true)) {
            $measured = [];
        }
        $selector = trim((string) ($measured['sel'] ?? ''));
        $keys = [];
        foreach (['url', 'net_url', 'src'] as $field) {
            $url = $measured[$field] ?? '';
            if (is_string($url) && stripos($url, 'data:') !== 0 && ($key = wps_ic_image_preload_set::imageKey($url, true)) !== '') {
                $keys[$key] = true;
            }
        }
        $stem = isset($measured['stem']) && is_string($measured['stem']) ? self::wpc_image_stem($measured['stem']) : '';

        $best = [];
        $bestRank = 5;
        $eligible = [];
        foreach ($regions as $start => list($startTag, $container)) {
            $regionStart = $start + strlen($startTag);
            $region = substr($masked, $regionStart, 3000);
            $names = $container . '|picture|img|a|div|span|figure|h[1-6]|li|p|ul|ol|nav';
            preg_match_all('~' . self::openTag($names) . '|</(?:' . $names . '|body)\s*>~is', $region, $tags, PREG_OFFSET_CAPTURE);
            $depth = 1;
            $picture = null;
            $anchor = false;
            $home = false;
            $open = [];
            foreach ($tags[0] as list($tag, $offset)) {
                preg_match('~^<(/?)([a-z][a-z0-9]*)~i', $tag, $parts);
                $name = strtolower($parts[2]);
                if ($parts[1] === '/') {
                    if ($name === 'body' || ($name === $container && --$depth === 0)) {
                        break;
                    }
                    if ($name === 'picture') {
                        $picture = null;
                    }
                    for ($level = count($open) - 1; $level >= 0 && $open[$level][0] !== $name; $level--) {
                    }
                    if ($level >= 0) {
                        array_splice($open, $level);
                    }
                    if ($name === 'a') {
                        $anchor = $home = false;
                    }
                    continue;
                }
                if ($name === $container) {
                    $depth++;
                }
                if ($name === 'picture') {
                    $picture = $offset + strlen($tag);
                    continue;
                }
                if ($name !== 'img') {
                    if ($open !== [] && end($open)[0] === 'p' && $name !== 'a' && $name !== 'span') {
                        array_pop($open);
                    }
                    if ($name === 'li') {
                        for ($level = count($open) - 1; $level >= 0 && !in_array($open[$level][0], ['li', 'ul', 'ol'], true); $level--) {
                        }
                        if ($level >= 0 && $open[$level][0] === 'li') {
                            array_splice($open, $level);
                        }
                    }
                    $holder = self::wpc_tag_attribute_map($tag);
                    $open[] = [$name, self::wpc_header_logo_named($holder)];
                    if ($name === 'a') {
                        $anchor = in_array('custom-logo-link', preg_split('/\s+/', $holder['class'] ?? ''), true);
                        $home = self::wpc_header_logo_home($holder);
                    }
                    continue;
                }
                $attrs = self::wpc_tag_attribute_map($tag);
                $src = trim($attrs['src'] ?? '');
                $path = (string) parse_url($src, PHP_URL_PATH);
                $scheme = strtolower((string) parse_url($src, PHP_URL_SCHEME));
                if (!in_array($scheme, ['', 'http', 'https'], true) || !preg_match('/\.(?:svg|png|webp|avif|jpe?g)$/iD', $path)
                    || strcasecmp(trim($attrs['loading'] ?? ''), 'lazy') === 0 || !empty($attrs['data-wpc-qw-src'])
                    || wps_ic_lazy_verdict::isPlaceholderTag($tag)
                    || !self::wpc_lcp_bg_url_allowed($src) || stripos($criticalCss, esc_url(strtok($src, '?'))) !== false
                    || (function_exists('wpc_svg_inline_data') && wpc_svg_inline_data($src) !== '')) {
                    continue;
                }

                $classes = preg_split('/\s+/', $attrs['class'] ?? '');
                $image = ['src' => $src, 'srcset' => trim($attrs['srcset'] ?? ''), 'sizes' => trim($attrs['sizes'] ?? ''),
                    'crossorigin' => preg_match('/\scrossorigin(?=[\s=\/>])/i', $tag) ? (strtolower(trim($attrs['crossorigin'] ?? '')) === 'use-credentials' ? 'use-credentials' : 'anonymous') : '',
                    'picture' => $picture === null ? '' : substr($region, $picture, $offset - $picture)];
                $rank = 5;
                if ($keys !== [] || $stem !== '') {
                    $addresses = array_merge([$src], wpc_srcset_urls($image['srcset']));
                    if ($image['picture'] !== '' && preg_match_all('~' . self::openTag('source') . '~i', $image['picture'], $sources)) {
                        foreach ($sources[0] as $source) {
                            $addresses = array_merge($addresses, wpc_srcset_urls(self::wpc_tag_attribute_map($source)['srcset'] ?? ''));
                        }
                    }
                    foreach ($addresses as $address) {
                        if (isset($keys[wps_ic_image_preload_set::imageKey($address, true)])
                            || ($keys === [] && self::wpc_image_stem($address) === $stem)) {
                            $rank = 1;
                            break;
                        }
                    }
                }
                if ($rank > 1 && (in_array('custom-logo', $classes, true) || $anchor)) {
                    $rank = 2;
                } elseif ($rank > 1 && (self::wpc_header_logo_named($attrs) || $home
                    || self::wpc_header_logo_file(pathinfo(rawurldecode($path), PATHINFO_FILENAME)) || self::wpc_header_logo_wrapped($open))) {
                    $rank = 3;
                } elseif ($rank > 1 && preg_match(self::HEADER_LOGO_TOKEN, (string) ($attrs['alt'] ?? ''))) {
                    $rank = 4;
                }
                if ($selector !== '') {
                    $eligible[$regionStart + $offset] = $image + ['measured' => $rank === 1];
                }
                if ($rank < $bestRank) {
                    $best = $image + ['measured' => $rank === 1];
                    $bestRank = $rank;
                }
            }
        }
        if ($eligible === []) {
            return $best;
        }
        $picked = self::wpc_header_logo_measured($masked, $selector, $eligible);
        return $picked === null || !$picked['measured'] ? $best : $picked;
    }

    private static function wpc_header_logo_wrapped(array $open)
    {
        $slots = 0;
        foreach (array_reverse($open) as $holder) {
            if ($holder[1]) {
                return true;
            }
            if (in_array($holder[0], ['a', 'div', 'span', 'figure'], true) && ++$slots === 3) {
                break;
            }
        }
        return false;
    }

    private static function wpc_header_logo_measured($html, $selector, array $eligible)
    {
        $path = self::wpc_header_logo_xpath($selector);
        if ($path === '' || !class_exists('DOMDocument')) {
            return null;
        }
        $attribute = 'data-wpc-logo-index';
        while (stripos($html, $attribute) !== false) {
            $attribute .= '-x';
        }
        krsort($eligible, SORT_NUMERIC);
        foreach (array_keys($eligible) as $offset) {
            $html = substr_replace($html, ' ' . $attribute . '="' . $offset . '"', $offset + 4, 0);
        }
        $doc = new DOMDocument();
        if (!$doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return null;
        }
        $matches = (new DOMXPath($doc))->query($path . '[not(ancestor::template or ancestor::noscript)]');
        if (!$matches || $matches->length !== 1) {
            return null;
        }
        $match = $matches->item(0);
        return $match->hasAttribute($attribute) ? ($eligible[$match->getAttribute($attribute)] ?? null) : null;
    }

    private static function wpc_header_logo_xpath($selector)
    {
        if (strlen($selector) > 512) {
            return '';
        }
        $steps = preg_split('/(\s*>\s*|\s+)/', $selector, -1, PREG_SPLIT_DELIM_CAPTURE);
        $path = '';
        $axis = '//';
        foreach ($steps as $i => $step) {
            if ($i % 2 !== 0) {
                $axis = trim($step) === '>' ? '/' : '//';
                continue;
            }
            $qualifier = '[.#][\w-]+|:nth-(?:child|of-type)\([1-9]\d{0,5}\)';
            if ($step === '' || !preg_match('/^(\*|[a-z][\w-]*)?((?:' . $qualifier . ')*)$/iD', $step, $compound)) {
                return '';
            }
            $tag = ($compound[1] ?? '') !== '' ? strtolower($compound[1]) : '*';
            $path .= $axis . $tag;
            preg_match_all('/' . $qualifier . '/i', $compound[2], $tests);
            foreach ($tests[0] as $test) {
                $value = substr($test, 1);
                if ($test[0] === '#') {
                    $path .= "[@id='" . $value . "']";
                } elseif ($test[0] === '.') {
                    $path .= "[contains(concat(' ', normalize-space(@class), ' '), ' " . $value . " ')]";
                } else {
                    preg_match('/^:nth-(child|of-type)\((\d+)\)$/i', $test, $ordinal);
                    $child = strcasecmp($ordinal[1], 'child') === 0;
                    if (!$child && $tag === '*') {
                        return '';
                    }
                    $path .= '[count(preceding-sibling::' . ($child ? '*' : $tag) . ')=' . ((int) $ordinal[2] - 1) . ']';
                }
            }
        }
        return $path;
    }

    public function addCritical($html, wps_ic_font_face_set $fontFaces, wps_ic_image_preload_set $imagePreloads, $planRules = null)
    {
        $document = $imagePreloads->imageReadDocument($html, false);
        $criticalCss = $this->addCriticalCSS($html, $fontFaces, $imagePreloads, $planRules);
        $criticalCss = $this->filterCriticalFontFaces($criticalCss);

        $gfFaces = $this->maybeInlineGoogleFontFaces($document, $criticalCss);
        if ($gfFaces !== ''
            && self::wpc_fonts_lane_should_yield([(function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile()) ? 'mobile' : 'desktop'])) {
            $gfFaces = '';
        }
        if ($gfFaces !== '') {
            $gfFaces = $this->filterCriticalFontFaces($gfFaces);
        }
        if ($gfFaces !== '' && apply_filters('wpc_gfaces_latin_only', self::wpc_gfaces_latin_default())) {
            $gfFaces = self::wpc_gfaces_prune_ranges($gfFaces);
        }
        if ($gfFaces !== '') {
            $criticalCss = $gfFaces . $criticalCss;

            if (stripos($criticalCss, 'fonts.gstatic.com') !== false) {

                $replacedFaceKeys = [];
                if (preg_match_all('/@font-face\s*\{[^}]*\}/is', $gfFaces, $gfFaceMatches)) {
                    foreach ($gfFaceMatches[0] as $gfFace) {
                        $k = self::wpc_face_key($gfFace);
                        if ($k !== '') {
                            $replacedFaceKeys[$k] = 1;
                        }
                    }
                }
                if ($replacedFaceKeys) {
                    $criticalCss = preg_replace_callback('/@font-face\s*\{[^}]*\}/is', function ($m) use ($replacedFaceKeys) {
                        if (stripos($m[0], 'fonts.gstatic.com') === false) {
                            return $m[0];
                        }
                        if (!self::wpc_face_range_latin($m[0])) {
                            return $m[0];
                        }
                        $k = self::wpc_face_key($m[0]);
                        return ($k !== '' && isset($replacedFaceKeys[$k])) ? '' : $m[0];
                    }, $criticalCss);
                }
            }
        }

        if (apply_filters('wpc_crit_font_localize', true)
            && stripos($criticalCss, 'fonts.gstatic.com') !== false
            && function_exists('wp_get_upload_dir')) {
            try {
                static $wpc_lf_map = null;
                if ($wpc_lf_map === null) {
                    $wpc_lf_map = [];
                    $wpc_up = wp_get_upload_dir();
                    $wpc_dirs = [rtrim((string) $wpc_up['basedir'], '/') . '/elementor/google-fonts'];
                    if (defined('WPS_IC_FONTS_DIR')) {
                        $wpc_dirs[] = rtrim(WPS_IC_FONTS_DIR, '/');
                    }
                    foreach ($wpc_dirs as $wpc_fd) {
                        if (!is_dir($wpc_fd)) {
                            continue;
                        }
                        $wpc_it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($wpc_fd, FilesystemIterator::SKIP_DOTS));
                        $wpc_n  = 0;
                        foreach ($wpc_it as $wpc_f) {
                            if (strtolower($wpc_f->getExtension()) !== 'woff2' || $wpc_n >= 200) {
                                continue;
                            }
                            $wpc_rel = str_replace(rtrim((string) $wpc_up['basedir'], '/'), rtrim((string) $wpc_up['baseurl'], '/'), $wpc_f->getPathname());
                            if (strpos($wpc_rel, 'http') === 0 && !isset($wpc_lf_map[$wpc_f->getBasename()])) {
                                $wpc_lf_map[$wpc_f->getBasename()] = ['u' => $wpc_rel, 'p' => $wpc_f->getPathname(), 's' => (int) $wpc_f->getSize()];
                                $wpc_n++;
                            }
                        }
                    }
                }
                if (!empty($wpc_lf_map)) {
                    $wpc_done_lf = 0;
                    $criticalCss = preg_replace_callback('#https://fonts\.gstatic\.com/[^\s"\')]+/([^/\s"\')]+\.woff2)#i',
                        function ($m) use ($wpc_lf_map, &$wpc_done_lf) {
                            if ($wpc_done_lf < 30 && isset($wpc_lf_map[$m[1]])) {
                                $wpc_done_lf++;
                                return $wpc_lf_map[$m[1]]['u'];
                            }
                            return $m[0];
                        }, $criticalCss);

                    if ($wpc_done_lf > 0 && apply_filters('wpc_atf_face_preload', true)) {
                        $wpc_pl_out = '';
                        $wpc_pl_family = [];
                        $wpc_pl_n   = 0;
                        $wpc_in_n   = 0;
                        $wpc_in_b   = 0;
                        $wpc_trim_inline = function_exists('wpc_policy_cohort') && wpc_policy_cohort('faces_base64_trim') === 1;
                        if (preg_match_all('#@font-face\s*\{[^}]*\}#is', $criticalCss, $wpc_faces)) {
                            foreach ($wpc_faces[0] as $wpc_face) {
                                if (($wpc_pl_n + $wpc_in_n) >= 3 || stripos($wpc_face, 'gstatic') !== false) {
                                    continue;
                                }
                                if (preg_match('/unicode-range\s*:/i', $wpc_face)
                                    && !preg_match('/U\+0000/i', $wpc_face)) {
                                    continue;
                                }
                                if (!preg_match('/font-weight\s*:\s*(400|500|600|700)\b/i', $wpc_face)
                                    || preg_match('/font-style\s*:\s*italic/i', $wpc_face)) {
                                    continue;
                                }
                                if (!preg_match('#url\((["\']?)(https?://[^"\')]+/([^/"\')]+\.woff2))\1\)#i', $wpc_face, $wpc_pu)) {
                                    continue;
                                }
                                $wpc_bn = $wpc_pu[3];
                                if ($wpc_in_n < 2 && (!$wpc_trim_inline || self::wpc_face_first_screen_listed($wpc_face)) && isset($wpc_lf_map[$wpc_bn]['p'])
                                    && $wpc_lf_map[$wpc_bn]['s'] > 0 && $wpc_lf_map[$wpc_bn]['s'] <= 20480
                                    && ($wpc_in_b + $wpc_lf_map[$wpc_bn]['s']) <= 49152
                                    && apply_filters('wpc_atf_face_inline', true)) {
                                    $wpc_bytes = @file_get_contents($wpc_lf_map[$wpc_bn]['p']);
                                    if ($wpc_bytes !== false && $wpc_bytes !== '') {
                                        $wpc_new_face = str_replace($wpc_pu[2], 'data:font/woff2;base64,' . base64_encode($wpc_bytes), $wpc_face);
                                        $criticalCss  = str_replace($wpc_face, $wpc_new_face, $criticalCss);
                                        $wpc_in_n++;
                                        $wpc_in_b += $wpc_lf_map[$wpc_bn]['s'];
                                        continue;
                                    }
                                }
                                $wpc_pl_out .= esc_url($wpc_pu[2]) . "\n";
                                $wpc_pl_family[esc_url($wpc_pu[2])] = preg_match('/font-family\s*:\s*["\']?([^;"\'}]+)/i', $wpc_face, $wpc_pl_named) ? trim($wpc_pl_named[1]) : '';
                                $wpc_pl_n++;
                            }
                        }
                        if ($wpc_pl_out !== '' && function_exists('wpc_font_preload_postpaint_tag')) {

                            $wpc_pl_entries = [];
                            foreach (array_filter(explode("\n", $wpc_pl_out)) as $wpc_pl_url) {
                                $wpc_pl_entries[] = !empty($wpc_pl_family[$wpc_pl_url]) ? [$wpc_pl_url, 'font/woff2', $wpc_pl_family[$wpc_pl_url]] : $wpc_pl_url;
                            }
                            $criticalCss = wpc_font_preload_postpaint_tag($wpc_pl_entries) . $criticalCss;
                        }
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        $subsetsSeenAt = (int) get_option('wpc_subsets_seen', 0);
        if (!empty(self::$settings['preload-crit-fonts']) && self::$settings['preload-crit-fonts'] == '1'
            && (stripos($criticalCss, 'data:font/woff2;base64') === false
                || !apply_filters('wpc_subset_covers_preloads', true))
            && !($subsetsSeenAt && (time() - $subsetsSeenAt) < 7 * DAY_IN_SECONDS && apply_filters('wpc_subset_covers_preloads', true))) {
            $preloadLinks = $this->extractCriticalFontPreloads($criticalCss);
            $criticalCss = $preloadLinks . $criticalCss;

            if (function_exists('wpc_perf_debug_is_allowed') && wpc_perf_debug_is_allowed()
                && !empty(self::$wpc_font_preloads_emitted)) {
                $emittedPreloads  = (array) self::$wpc_font_preloads_emitted;
                $haystack = $document . $criticalCss;
                $foundCount  = 0; $missingPreloads = [];
                foreach ($emittedPreloads as $preloadUrl) {
                    if (strpos($haystack, (string) $preloadUrl) !== false) { $foundCount++; }
                    else { $missingPreloads[] = basename((string) $preloadUrl); }
                }
                $criticalCss .= "\r\n<!-- WPC-FONT-PRELOAD-PARITY " . $foundCount . '/' . count($emittedPreloads)
                    . ($missingPreloads ? ' MISS:' . implode(',', array_slice($missingPreloads, 0, 4)) : ' OK') . " -->";
            }
        }

        if (!empty($_GET['extractCrit'])) {
            return print_r([$criticalCss], true);
        }

        $firstFrameGuards = [];
        if (apply_filters('wpc_sr_guard', true)
            && (stripos($document, 'skip-link') !== false || stripos($document, 'screen-reader-text') !== false)) {
            $firstFrameGuards['sr'] = 1;
            $criticalCss .= "\r\n" . '<style id="wpc-sr-guard">.screen-reader-text,.skip-link{border:0;clip:rect(1px,1px,1px,1px);clip-path:inset(50%);height:1px;margin:-1px;overflow:hidden;padding:0;position:absolute;width:1px;word-wrap:normal}.screen-reader-text:focus,.skip-link:focus{clip:auto;clip-path:none;height:auto;width:auto;overflow:visible;position:absolute;left:6px;top:6px;z-index:100000;padding:8px 16px;background:#fff}</style>';
        }

        if (apply_filters('wpc_emoji_guard', true)
            && (strpos($document, 'class="emoji"') !== false || strpos($document, "class='emoji'") !== false || strpos($document, 'wp-smiley') !== false)) {
            $firstFrameGuards['emoji'] = 1;
            $criticalCss .= "\r\n" . '<style id="wpc-emoji-guard">img.wp-smiley,img.emoji{display:inline!important;border:none!important;box-shadow:none!important;height:1em!important;width:1em!important;margin:0 .07em!important;vertical-align:-0.1em!important;background:none!important;padding:0!important}</style>';
        }

        if (apply_filters('wpc_header_img_guard', true)
            && preg_match('/<(?:header\b|div[^>]*elementor-location-header)[^>]*>.{0,3000}?<img/is', $document)) {

            $firstFrameGuards['header_clamp'] = 1;
            $criticalCss .= "\r\n" . '<style id="wpc-header-img-guard">:where(header) img,:where(.elementor-location-header) img{max-width:100%;height:auto}</style>';
        }
        if (!(function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_header_logo_preload') === 1)
            && apply_filters('wpc_header_logo_preload', true)) {
            if (!(function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_header_logo_pick') === 1)) {
                $imagePreloads->setHeaderLogoCriticalCss($criticalCss);
            } elseif (!self::wpc_lcp_has_hero_preload()
                && preg_match('/<(?:header\b|div[^>]*elementor-location-header)[^>]*>.{0,3000}?<img[^>]*src="([^"]+\.(?:svg|png|webp|avif|jpe?g))(?:\?[^"]*)?"/is', $document, $headerLogoMatch)
                && stripos($criticalCss, esc_url($headerLogoMatch[1])) === false
                && self::wpc_lcp_bg_url_allowed($headerLogoMatch[1])
                && !(function_exists('wpc_svg_inline_data') && wpc_svg_inline_data($headerLogoMatch[1]) !== '')) {
                $imagePreloads->add('wpc-header-logo-preload', esc_url($headerLogoMatch[1]), 'both', 'header-logo',
                    wps_ic_image_preload_set::RANK_HEADER_LOGO);
            }
        }

        if (apply_filters('wpc_icon_box_guard', true)
            && preg_match('/<(?:i|span)\s[^>]*class="(?:[^"]*\s)?fa[srlb]?[\s-]/', $document)) {
            $fontAwesomePresent = (stripos($document, 'fontawesome') !== false
                || stripos($document, 'font-awesome') !== false
                || preg_match('/<link[^>]+href="[^"]*\/fa-[^"]*\.css[^"]*"/i', $document)
                || preg_match('/font-family\s*:\s*["\']?\s*font.?awesome/i', $document . $criticalCss));
            if (apply_filters('wpc_icon_guard_witness', $fontAwesomePresent, $document)) {
                $firstFrameGuards['icon_box'] = 1;
                $criticalCss .= "\r\n" . '<style id="wpc-icon-guard">:where(i[class^="fa-"],i[class*=" fa-"],span[class^="fa-"],span[class*=" fa-"]){display:inline-block;min-width:1em;height:1em;line-height:1}</style>';
                $criticalCss .= "\r\n" . self::wpc_icon_belt_tag();
            }
        }

        $savedSettings = get_option(defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings');
        $speculationRulesOn = is_array($savedSettings) && !empty($savedSettings['speculation-rules']) && $savedSettings['speculation-rules'] == '1';
        if (!$speculationRulesOn && apply_filters('wpc_speculation_rules', true) && stripos($document, 'speculationrules') === false) {
            $criticalCss .= "\r\n" . '<script type="speculationrules" id="wpc-speculation">'
                . '{"prefetch":[{"source":"document","eagerness":"conservative","where":{"and":['
                . '{"href_matches":"/*","relative_to":"document"},'
                . '{"not":{"href_matches":["/wp-admin/*","/wp-login.php*","/cart/*","/checkout/*","/my-account/*","/feed/*"]}},'
                . '{"not":{"href_matches":"*add-to-cart=*"}},'
                . '{"not":{"href_matches":"*logout*"}},'
                . '{"not":{"selector_matches":"a[rel~=nofollow]"}}'
                . ']}}]}</script>';
        }

        if (apply_filters('wpc_shape_fill_guard', true) && stripos($document, 'elementor-shape') !== false) {

            $firstFrameGuards['shape_fill'] = 1;
            $criticalCss .= "\r\n" . '<style id="wpc-shape-fill-guard">.elementor-shape-fill{fill:transparent}</style>';
        }

        if (apply_filters('wpc_ux_shape_divider_guard', true) && stripos($document, 'ux-shape-divider') !== false) {
            $firstFrameGuards['ux_divider'] = 1;
            $criticalCss .= "\r\n" . '<style id="wpc-ux-divider-guard">.ux-shape-divider{--divider-top-width:100%;--divider-width:100%;left:0;line-height:0;overflow:hidden;position:absolute;width:100%}.ux-shape-divider svg{display:block;height:150px;left:50%;position:relative;transform:translateX(-50%)}.ux-shape-divider--top{top:-1px;transform:rotate(180deg)}.ux-shape-divider--top svg{width:calc(var(--divider-top-width) + 2px)}.ux-shape-divider--bottom{bottom:-1px}.ux-shape-divider--bottom svg{width:calc(var(--divider-width) + 2px)}.ux-shape-divider--flip svg{transform:translateX(-50%) rotateY(180deg)}.ux-shape-divider--to-front{z-index:2}.ux-shape-divider .ux-shape-fill{fill:#fff}</style>';
        }

        if (apply_filters('wpc_flatsome_grid_guard', true) && stripos($document, 'themes/flatsome') !== false) {
            $twelveColumnWidths = ['8.3333333333%', '16.6666666667%', '25%', '33.3333333333%', '41.6666666667%', '50%',
                '58.3333333333%', '66.6666666667%', '75%', '83.3333333333%', '91.6666666667%', '100%'];
            $rowColumnWidths = ['100%', '50%', '33.3333333333%', '25%', '20%', '16.6666666667%', '14.2857142857%', '12.5%'];
            $flatsomeGridCss = '.row{display:flex;flex-flow:row wrap;width:100%}';
            foreach (['small' => '', 'medium' => '@media screen and (min-width:550px){', 'large' => '@media screen and (min-width:850px){'] as $breakpoint => $mediaOpen) {
                $flatsomeGridCss .= $mediaOpen;
                foreach ($twelveColumnWidths as $columnIndex => $columnWidth) {
                    $flatsomeGridCss .= '.' . $breakpoint . '-' . ($columnIndex + 1) . '{flex-basis:' . $columnWidth . ';max-width:' . $columnWidth . '}';
                }
                foreach ($rowColumnWidths as $columnCountIndex => $perColumnWidth) {
                    $flatsomeGridCss .= '.' . $breakpoint . '-columns-' . ($columnCountIndex + 1) . ' .flickity-slider>.col,.'
                        . $breakpoint . '-columns-' . ($columnCountIndex + 1) . '>.col{flex-basis:' . $perColumnWidth . ';max-width:' . $perColumnWidth . '}';
                }
                $flatsomeGridCss .= $mediaOpen !== '' ? '}' : '';
            }

            $flatsomeGridCss .= '.row-slider,.slider{position:relative;scrollbar-width:none}'
                . '.row.row-slider:not(.flickity-enabled){display:block}'
                . '.slider:not(.flickity-enabled){-ms-overflow-style:-ms-autohiding-scrollbar;overflow-x:scroll;overflow-y:hidden;white-space:nowrap;width:auto}'
                . '.slider:not(.flickity-enabled)>*{display:inline-block!important;vertical-align:top;white-space:normal!important}'
                . '.slider:not(.flickity-enabled)>*{position:relative!important}'
                . '.slider-load-first:not(.flickity-enabled){max-height:500px}'
                . '.slider-load-first:not(.flickity-enabled)>div{opacity:0}';
            $criticalCss .= "\r\n" . '<style id="wpc-flatsome-grid-guard">' . $flatsomeGridCss . '</style>';
        }
        if (apply_filters('wpc_bg_video_guard', true) && stripos($document, 'elementor-background-video') !== false) {
            $firstFrameGuards['bg_video'] = 1;
            $criticalCss .= "\r\n" . '<style id="wpc-bg-video-guard">.elementor-background-video-container{position:absolute;top:0;left:0;width:100%;height:100%;overflow:hidden;pointer-events:none}.elementor-background-video-hosted,.elementor-background-video-embed{position:absolute;max-width:none}</style>';
        }

        if (apply_filters('wpc_elementor_anim_start_state', true) && stripos($document, 'elementor-invisible') !== false) {
            $firstFrameGuards['anim_start'] = 1;
            $criticalCss .= "\r\n" . '<style id="wpc-elementor-anim-start">.elementor-invisible{visibility:hidden}</style>';
        }

        if (apply_filters('wpc_nav_hover_guard', true)) {
            $wpcNavHoverTag = self::wpc_nav_hover_guard_tag($document);
            if ($wpcNavHoverTag !== '') {
                $firstFrameGuards['nav_hover'] = 1;
                $criticalCss .= "\r\n" . $wpcNavHoverTag;
            }
        }

        if (apply_filters('wpc_swiper_preinit_guard', true)
            && (stripos($document, 'elementor-image-carousel-wrapper') !== false
                || stripos($document, 'elementor-widget-n-carousel') !== false)) {
            $carouselTags = [0 => []];
            $carouselSlideSelectors = [];
            if (preg_match_all('~<div[^>]+data-widget_type="image-carousel\.default"[^>]*>~i', $document, $imageCarouselMatches) > 0) {
                foreach ($imageCarouselMatches[0] as $wpc_t) {
                    $carouselTags[0][] = $wpc_t;
                    $carouselSlideSelectors[] = '.elementor-image-carousel-wrapper:not(.swiper-initialized) .swiper-slide';
                }
            }
            if (preg_match_all('~<div[^>]+class="[^"]*elementor-widget-n-carousel[^"]*"[^>]*>~i', $document, $nestedCarouselMatches) > 0) {
                foreach ($nestedCarouselMatches[0] as $wpc_t) {
                    $carouselTags[0][] = $wpc_t;
                    $carouselSlideSelectors[] = ' .e-n-carousel:not(.swiper-initialized) .swiper-slide';
                }
            }
            $preinitCss = '';
            $nestedCarouselUsed = false;
            foreach (array_slice($carouselTags[0], 0, 12) as $carouselIndex => $carouselTag) {
                if (!preg_match('~data-id="([a-f0-9]{4,10})"~i', $carouselTag, $idMatch)) { continue; }
                $elementId = $idMatch[1];
                if (!preg_match('~data-settings="([^"]*)"~i', $carouselTag, $settingsMatch)) { continue; }
                $carouselSettings = json_decode(html_entity_decode($settingsMatch[1], ENT_QUOTES), true);
                if (!is_array($carouselSettings)) { continue; }
                $desktopSlides = max(1, (int) (isset($carouselSettings['slides_to_show']) ? $carouselSettings['slides_to_show'] : 3));
                $tabletSlides = max(1, (int) (isset($carouselSettings['slides_to_show_tablet']) ? $carouselSettings['slides_to_show_tablet'] : $desktopSlides));
                $mobileSlides = max(1, (int) (isset($carouselSettings['slides_to_show_mobile']) ? $carouselSettings['slides_to_show_mobile'] : $tabletSlides));
                $slideSpacing = 0;
                if (isset($carouselSettings['image_spacing_custom']['size']) && is_numeric($carouselSettings['image_spacing_custom']['size'])) {
                    $slideSpacing = (int) $carouselSettings['image_spacing_custom']['size'];
                }

                $laptopSlides = isset($carouselSettings['slides_to_show_laptop']) && (int) $carouselSettings['slides_to_show_laptop'] > 0
                    ? (int) $carouselSettings['slides_to_show_laptop'] : 0;
                $widescreenSpacing = -1;
                if (isset($carouselSettings['image_spacing_custom_widescreen']['size'])
                    && is_numeric($carouselSettings['image_spacing_custom_widescreen']['size'])) {
                    $widescreenSpacing = (int) $carouselSettings['image_spacing_custom_widescreen']['size'];
                }
                $slideSelector = isset($carouselSlideSelectors[$carouselIndex]) ? $carouselSlideSelectors[$carouselIndex]
                    : '.elementor-image-carousel-wrapper:not(.swiper-initialized) .swiper-slide';
                if (strpos($slideSelector, '.e-n-carousel') !== false) { $nestedCarouselUsed = true; }
                $elementSlideSelector = '.elementor-element-' . $elementId . ' ' . ltrim($slideSelector);

                $wrapperHasGap = strpos($slideSelector, '.e-n-carousel') !== false;
                $slideWidthCss = function ($n, $sp = null) use ($slideSpacing, $wrapperHasGap) {
                    $sp = $sp === null ? $slideSpacing : (int) $sp;
                    if ($sp > 0 && $wrapperHasGap) {
                        return 'width:calc((100% - ' . (($n - 1) * $sp) . 'px)/' . $n . ')';
                    }
                    return $sp > 0
                        ? 'width:calc((100% - ' . (($n - 1) * $sp) . 'px)/' . $n . ');margin-right:' . $sp . 'px'
                        : 'width:calc(100%/' . $n . ')';
                };
                $preinitCss .= $elementSlideSelector . '{' . $slideWidthCss($mobileSlides) . '}'
                    . '@media(min-width:768px){' . $elementSlideSelector . '{' . $slideWidthCss($tabletSlides) . '}}'
                    . '@media(min-width:1025px){' . $elementSlideSelector . '{' . $slideWidthCss($laptopSlides > 0 ? $laptopSlides : $desktopSlides) . '}}'
                    . ($laptopSlides > 0 ? '@media(min-width:1367px){' . $elementSlideSelector . '{' . $slideWidthCss($desktopSlides) . '}}' : '')
                    . ($widescreenSpacing >= 0 && $widescreenSpacing !== $slideSpacing ? '@media(min-width:2400px){' . $elementSlideSelector . '{' . $slideWidthCss($desktopSlides, $widescreenSpacing) . '}}' : '');

                if (!$wrapperHasGap && ($slideSpacing > 0 || $widescreenSpacing > 0)) {
                    $preinitCss .= $elementSlideSelector . ':last-child{margin-right:0}';
                }
            }
            if ($preinitCss !== '') {
                $preinitCss = '.elementor-image-carousel-wrapper:not(.swiper-initialized){overflow:hidden}'
                    . '.elementor-image-carousel-wrapper:not(.swiper-initialized) .swiper-wrapper{display:flex;flex-wrap:nowrap;align-items:center}'
                    . ($nestedCarouselUsed

                        ? '.e-n-carousel:not(.swiper-initialized){overflow:hidden}'
                          . '.e-n-carousel:not(.swiper-initialized) .swiper-wrapper{display:flex;flex-wrap:nowrap;align-items:stretch}'
                          . '.e-n-carousel:not(.swiper-initialized) .swiper-slide{height:auto}'
                        : '') . $preinitCss;
                $firstFrameGuards['swiper'] = count(array_slice($carouselTags[0], 0, 12));
                $criticalCss .= "\r\n" . '<style id="wpc-swiper-preinit-guard">' . $preinitCss . '</style>';
            }
        }

        if (apply_filters('wpc_cky_reveal_neutralize', true) && (stripos($document, 'cky-') !== false || stripos($document, 'cookieyes') !== false)) {

            $criticalCss .= "\r\n" . '<style id="wpc-cky-reveal">.cky-consent-container,.cky-consent-bar{animation:none!important;transform:none!important;transition:opacity .18s ease!important;}</style>';
        }

        $wpc_fa_s = get_option(defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings');
        $wpc_fa_on = is_array($wpc_fa_s) && !empty($wpc_fa_s['fontawesome-optimize']) && $wpc_fa_s['fontawesome-optimize'] == '1';
        if (apply_filters('wpc_fa_optimize', $wpc_fa_on) && (stripos($document, 'font-awesome') !== false || stripos($document, 'fontawesome') !== false)) {
            $firstFrameGuards['fa_reserve'] = 1;
            $criticalCss .= "\r\n" . '<style id="wpc-fa-reserve">:where(.fa,.fas,.far,.fab,.fal,.fad,.fak,.fass,.fasr,i[class^="fa-"],i[class*=" fa-"]){display:inline-block;min-width:1em;font-style:normal}</style>';
        }

        if (apply_filters('wpc_lazy_thumb_blackflash_guard', true)
            && preg_match('/\.post-thumbnail\s+a\s*\{[^}]*background[^;}]*(?:#0{3,6}\b|\bblack\b)/i', $criticalCss)) {
            $firstFrameGuards['thumb_bgfix'] = 1;
            $criticalCss .= "\r\n" . '<style type="text/css" id="wpc-lazy-thumb-bgfix">.post-thumbnail a[href]{background:transparent}</style>';
        }

        if ($firstFrameGuards !== [] && function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('first-frame-guards', $firstFrameGuards, true);
        }

        $criticalCss = self::harvestFontFaces($criticalCss, 'crit', $fontFaces);
        $html = self::wpc_place_critical($html, $criticalCss);

        self::demoteWireFontFamilies($fontFaces);

        $html = self::wpc_inline_wire_lcp($html, $imagePreloads);
        return $html;
    }

    public static function wpc_atf_faces_cut($css, $device, $handover = null)
    {
        $none = function ($why) use ($css) {
            return ['css' => $css, 'claim' => null, 'why' => $why];
        };
        $open = '/*wpc-atf-faces:v1*/';
        $close = '/*wpc-atf-faces:end*/';
        if (!is_string($css) || ($start = strpos($css, $open)) === false) {
            return $none('');
        }
        $stop = strpos($css, $close, $start + strlen($open));
        if ($stop === false || strpos($css, $open, $start + 1) !== false || strpos($css, $close, $stop + 1) !== false) {
            return $none('markers');
        }
        if ($handover === null && class_exists('wps_ic_atf_observation')) {
            $handover = wps_ic_atf_observation::atfHandover();
        }
        if (!is_array($handover) || !isset($handover['state']) || $handover['state'] !== 'valid') {
            return $none('handover-' . (is_array($handover) && isset($handover['state']) ? (string) $handover['state'] : 'absent'));
        }
        $rest = substr($css, 0, $start) . substr($css, $stop + strlen($close));
        if (!preg_match('/\/\*wpc-fonts067:v1 (.*?)\*\//s', $rest, $stamp)
            || !preg_match('/\bdev=(mobile|desktop)\b/', $stamp[1], $dev)
            || !preg_match('/\binline=(\[.*?\])\s+not_inlined=/s', $stamp[1], $inlineJson)) {
            return $none('stamp');
        }
        $stamped = json_decode($inlineJson[1], true);
        if ($dev[1] !== ($device === 'mobile' ? 'mobile' : 'desktop')) {
            return $none('device');
        }
        if (!is_array($stamped) || $stamped === [] || $stamped !== array_values($stamped) || count($stamped) > 16) {
            return $none('stamp');
        }
        $text = trim(substr($css, $start + strlen($open), $stop - $start - strlen($open)));
        if ($text === '' || strlen($text) > 524288 || strpos($text, '<') !== false) {
            return $none('shape');
        }
        $bare = preg_replace('/@font-face\s*\{[^{}]*\}/is', '', $text, -1, $count);
        if (!is_string($bare) || trim($bare) !== '' || $count < 1 || $count > 16
            || !preg_match_all('/@font-face\s*\{[^{}]*\}/is', $text, $rules)) {
            return $none('shape');
        }
        $faces = [];
        $tuples = [];
        foreach ($rules[0] as $rule) {
            $key = wps_ic_font_face_set::keyOf($rule);
            if ($key === null || !preg_match('/font-display\s*:\s*block\s*[;}]/i', $rule)
                || !preg_match('/src\s*:\s*url\(\s*["\']?data:font\/woff2;base64,[A-Za-z0-9+\/=]+["\']?\s*\)/i', $rule)
                || preg_match_all('/url\(/i', $rule) !== 1) {
                return $none('face');
            }
            $range = preg_match('/unicode-range\s*:\s*([^;}]+)/i', $rule, $rangeMatch) ? trim((string) preg_replace('/\s+/', ' ', $rangeMatch[1])) : '';
            if (wps_ic_font_face_set::rangeSpans($range) === null) {
                return $none('face');
            }
            $key['range'] = $range;
            $faces[] = $key;
            $tuples[$key['family'] . '|' . $key['low'] . '|' . $key['high'] . '|' . $key['style']] = [$key['family'], $key['low'], $key['high'], $key['style']];
        }
        $declared = [];
        foreach ($stamped as $entry) {
            $key = is_string($entry) ? wps_ic_font_face_set::keyFromString($entry) : null;
            if ($key === null) {
                return $none('stamp');
            }
            $declared[$key['family'] . '|' . $key['low'] . '|' . $key['high'] . '|' . $key['style']] = 1;
        }
        if (array_diff_key($declared, $tuples) !== [] || array_diff_key($tuples, $declared) !== []) {
            return $none('keys');
        }
        $cut = preg_replace('/\n{3,}/', "\n\n", $rest);

        return ['css' => is_string($cut) ? $cut : $rest, 'why' => '', 'claim' => [
            'css' => $text, 'faces' => $faces, 'tuples' => array_values($tuples),
            'js' => (string) $handover['js'], 'v' => (int) $handover['v'], 'device' => $device === 'mobile' ? 'mobile' : 'desktop',
        ]];
    }

    public static function wpc_place_critical($html, $criticalCss)
    {
        $marker = '<!--WPC_INSERT_CRITICAL-->';
        if (function_exists('wpc_policy_cohort') && wpc_policy_cohort('crit_after_global') === 1) {
            $at = strpos($html, $marker);
            if ($at !== false && preg_match('/<style\b[^>]*\bid=(["\'])global-styles-inline-css\1[^>]*>.*?<\/style>/is', $html, $global, PREG_OFFSET_CAPTURE, $at)) {
                $end = $global[0][1] + strlen($global[0][0]);
                $headEnd = stripos($html, '</head>', $at);
                if ($headEnd === false || $end <= $headEnd) {
                    $afterMarker = $at + strlen($marker);
                    return substr($html, 0, $at) . substr($html, $afterMarker, $end - $afterMarker) . $criticalCss . substr($html, $end);
                }
            }
        }
        return str_replace($marker, $criticalCss, $html);
    }

    public function wpc_arm_sentinel_tag($html)
    {
        static $skipLogged = false;
        $wpc_sk = '';
        $skip = function ($why) use (&$skipLogged, &$wpc_sk, $html) {
            if (!$skipLogged && $why !== '404' && $why !== 'present' && $why !== 'lever-test' && $why !== 'query'
                && !(function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_sentinel_get') === 1)
                && !(function_exists('wpc_lever_test_active') && wpc_lever_test_active())) {
                $skipLogged = true;
                if (function_exists('wpc_render_kick_skipped_note')) {
                    wpc_render_kick_skipped_note($wpc_sk, $why);
                } elseif (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('render-kick-skipped', $wpc_sk, '', ['why' => $why]);
                }
            }
            return $html;
        };
        try {

            if (function_exists('is_404') && is_404()) {
                return $skip('404');
            }
            if (!($enabled = apply_filters('wpc_arm_sentinel', true))
                || !class_exists('wps_ic_url_key') || !function_exists('admin_url')
                || strpos($html, 'wpc-arm-sentinel') !== false) {
                return $skip(!$enabled ? 'disabled'
                    : (!class_exists('wps_ic_url_key') ? 'url-key-unavailable'
                        : (!function_exists('admin_url') ? 'admin-url-unavailable' : 'present')));
            }
            $wpc_sk = wps_ic_url_key::critRequestKey();
            if (empty($wpc_sk)) {
                return $skip('empty-key');
            }
            if (function_exists('wpc_pipeline_admission_ok') && !wpc_pipeline_admission_ok()) {
                return $skip('query');
            }
            if (function_exists('wpc_lever_test_active') && wpc_lever_test_active()) {
                return $skip('lever-test');
            }

            if (function_exists('wpc_kick_once_per_request')
                && !(function_exists('wpc_is_low_value_page') && wpc_is_low_value_page())
                && apply_filters('wpc_render_kick', true)) {
                wpc_kick_once_per_request($wpc_sk, 'render');
            }
            $wpc_su  = admin_url('admin-ajax.php') . '?action=wpc_repull_kick&k=' . rawurlencode($wpc_sk);
            $wpc_tag = '<script id="wpc-arm-sentinel">(function(){var u=' . json_encode($wpc_su) . ',d=0,'
                . 'go=function(){if(d)return;d=1;try{if(!(navigator.sendBeacon&&navigator.sendBeacon(u)))'
                . 'fetch(u,{mode:"no-cors",keepalive:true})}catch(e){try{(new Image).src=u}catch(z){}}};'
                . '["pointerdown","keydown","touchstart","scroll","mousemove"].forEach(function(e){'
                . 'addEventListener(e,go,{once:true,passive:true,capture:true})});'
                . 'setTimeout(go,3000);setTimeout(function(){d=0;go()},95000);})();</script>';
            if (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('off_sentinel_get') !== 1) {
                $wpc_tag = '<script id="wpc-arm-sentinel">(function(){var u=' . json_encode($wpc_su) . ',d=0,'
                    . 'go=function(){if(d)return;d=1;var img=function(){try{(new Image).src=u}catch(z){}};'
                    . 'try{fetch(u,{mode:"no-cors",keepalive:true}).catch(img)}catch(e){img()}};'
                    . '["pointerdown","keydown","touchstart","scroll","mousemove"].forEach(function(e){'
                    . 'addEventListener(e,go,{once:true,passive:true,capture:true})});'
                    . 'setTimeout(go,3000);setTimeout(function(){d=0;go()},95000);})();</script>';
            }
            if (strpos($html, '</head>') !== false) {
                return preg_replace('/<\/head>/i', $wpc_tag . '</head>', $html, 1);
            }
            return wpc_inject_before_body_close($html, $wpc_tag);
        } catch (\Throwable $e) {
            return $skip('error');
        }
    }

    public function crit_coverage_receipt($html, $criticalCSSExists)
    {
        if (empty($criticalCSSExists['desktop_path']) || !function_exists('wpc_atf_section_ids')
            || !function_exists('wpc_artifact_covers_atf') || !function_exists('wpc_belt_receipt')) {
            return;
        }
        $sectionIds = wpc_atf_section_ids($html);
        if (count($sectionIds) < 2) {
            return;
        }
        $critCss = (string) @file_get_contents((string) $criticalCSSExists['desktop_path']);
        if ($critCss === '' || wpc_artifact_covers_atf($critCss, $sectionIds)) {
            return;
        }
        wpc_belt_receipt('crit-misses-page-sections', [
            'ids' => implode(',', array_slice($sectionIds, 0, 4)),
            'n'   => count($sectionIds),
            'dev' => (function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile()) ? 'mobile' : 'desktop',
        ]);
    }

    public static function wpc_used_css_names_page($bundlePath, $document, $templateKey, $pageKey)
    {
        static $bundleClasses = [];
        if (!apply_filters('wpc_used_css_class_guard', true)) {
            return true;
        }
        $bundlePath = (string) $bundlePath;
        if ($bundlePath === '' || !@is_readable($bundlePath)) {
            return true;
        }
        $stamp = $bundlePath . '|' . (int) @filemtime($bundlePath) . '|' . (int) @filesize($bundlePath);
        if (!isset($bundleClasses[$stamp])) {
            $css = (string) @file_get_contents($bundlePath, false, null, 0, 4194304);
            $names = [];
            if ($css !== '' && preg_match_all('/\.((?:\\\\.|[\w-])+)/', $css, $found)) {
                foreach ($found[1] as $name) {
                    $names[stripslashes($name)] = 1;
                }
            }
            $bundleClasses = [$stamp => $names];
        }
        $names = $bundleClasses[$stamp];
        if (empty($names)) {
            return true;
        }
        $pageClasses = [];
        if (preg_match_all('/\sclass\s*=\s*(["\'])(.*?)\1/is', (string) $document, $attrs)) {
            foreach ($attrs[2] as $attr) {
                foreach (preg_split('/\s+/', trim($attr)) as $token) {
                    if ($token !== '' && strpos($token, 'wpc-') !== 0 && preg_match('/^[A-Za-z_-][\w:\/.%-]*$/', $token)) {
                        $pageClasses[$token] = 1;
                    }
                }
            }
        }
        $total = count($pageClasses);
        if ($total < (int) apply_filters('wpc_used_css_class_guard_min', 20)) {
            return true;
        }
        $shared = count(array_intersect_key($pageClasses, $names));
        $share = $shared / $total;
        if ($share >= (float) apply_filters('wpc_used_css_class_guard_floor', 0.05)) {
            return true;
        }
        if (function_exists('wpc_belt_receipt')) {
            wpc_belt_receipt('used-css-mismatch', ['key' => (string) $templateKey, 'share' => round($share, 3), 'n' => $total], false, (string) $pageKey);
        }
        return false;
    }

    public function addCriticalCSS($html, wps_ic_font_face_set $fontFaces, wps_ic_image_preload_set $imagePreloads, $planRules = null)
    {
        $html = $imagePreloads->imageReadDocument($html, false);
        $output = '';

        $criticalCSS = new wps_criticalCss();
        $criticalCSSExists = $criticalCSS->criticalExists(true);

        if (!empty($criticalCSSExists) && empty($_GET['removeCritical'])) {
            $document = $html;

            if (!empty($criticalCSSExists['desktop']) && function_exists('wpc_kick_once_per_request')) {
                $staleCritDir = dirname($criticalCSSExists['desktop']);
                if (@is_file($staleCritDir . '/stale.txt')) {
                    $staleUrlKey = basename($staleCritDir);
                    if ($staleUrlKey !== '' && !get_transient('wpc_kick_fire_' . md5($staleUrlKey))) {

                        wpc_kick_once_per_request($staleUrlKey, 'stale');
                    }
                }
            }

            if (!empty($criticalCSSExists['desktop'])) {
                $wpc_lcp_file = dirname($criticalCSSExists['desktop']) . '/lcp.json';

                if (!is_readable($wpc_lcp_file)) {
                    $wpc_heal_dir  = dirname($criticalCSSExists['desktop']) . '/';
                    $wpc_heal_uf   = $wpc_heal_dir . 'lcp_url.txt';
                    $wpc_heal_lock = 'wpc_lcp_heal_' . md5($wpc_heal_dir);
                    $wpc_crit_mt   = (int) @filemtime($criticalCSSExists['desktop']);
                    $wpc_crit_age  = $wpc_crit_mt ? (time() - $wpc_crit_mt) : 0;
                    if (is_readable($wpc_heal_uf)
                        && apply_filters('wpc_lcp_hint_healer', true)
                        && $wpc_crit_age >= 30                       
                        && !(function_exists('wpc_lever_test_active') && wpc_lever_test_active())
                        && !get_transient($wpc_heal_lock)
                        && !(function_exists('wpc_crit_purge_stale_home') && wpc_crit_purge_stale_home(basename(rtrim($wpc_heal_dir, '/'))))) {
                        $wpc_heal_url  = trim((string) file_get_contents($wpc_heal_uf));
                        $wpc_heal_nkey = ($wpc_heal_url !== '') ? 'wpc_lcp_healn_' . md5($wpc_heal_url) : '';
                        if ($wpc_heal_nkey !== '' && (int) get_transient($wpc_heal_nkey) >= 15) {
                            @unlink($wpc_heal_uf);
                        } elseif ($wpc_heal_url !== '' && filter_var($wpc_heal_url, FILTER_VALIDATE_URL)
                                  && self::wpc_lcp_heal_budget_ok()) {
                            $healFetchArgs = [$wpc_heal_url, $wpc_lcp_file, $wpc_heal_dir, $wpc_heal_nkey, $wpc_heal_lock];
                            if (function_exists('wpc_render_guard_active') && wpc_render_guard_active() && function_exists('wpc_net_defer')) {
                                wpc_net_defer('lcpheal:' . md5($wpc_heal_url), function () use ($healFetchArgs) { wps_rewriteLogic::wpc_lcp_heal_fetch($healFetchArgs, 'deferred'); });
                            } else {
                                self::wpc_lcp_heal_fetch($healFetchArgs, 'inline');
                            }
                        }
                    }
                }
                $measuredLcpByDevice = null;

                if (is_readable($wpc_lcp_file)) {

                    $lcpHintByDevice = [];
                    foreach (['mobile', 'desktop'] as $lcpDevice) {
                        $lcpElement = wps_ic_atf_observation::lcpElement($lcpDevice);
                        if (!empty($lcpElement['stem']) && is_string($lcpElement['stem'])) {
                            $lcpHintByDevice[$lcpDevice] = [
                                'stem'  => wps_ic_atf_observation::stemJoinOn() ? wps_ic_atf_observation::joinStem($lcpElement['stem']) : (string) $lcpElement['stem'],
                                'width' => (int) ($lcpElement['css_w'] ?? 0),
                                'not_img' => wps_ic_atf_observation::elementNotImage($lcpElement),
                            ];
                        }
                    }
                    $measuredLcpByDevice = empty($lcpHintByDevice) ? null : $lcpHintByDevice;

                    add_filter('wpc_lcp_hint', function () use ($lcpHintByDevice) { return $lcpHintByDevice; }, 5);

                    if (apply_filters('wpc_lcp_resource_hints', true)) {
                        $preconnectLinks = '';
                        if (!class_exists('wps_ic_js_delay_v3') || !wps_ic_js_delay_v3::wpc_own_assets_after_hero()) {
                            foreach (wps_ic_atf_observation::preconnectOrigins() as $preconnectOrigin) {
                                $preconnectLinks .= '<link rel="preconnect" href="' . esc_url($preconnectOrigin) . '">';
                            }
                        }
                        if ($preconnectLinks !== '') {
                            $output .= "\r\n" . $preconnectLinks;
                        }

                        $heroHints = wps_ic_atf_observation::lcpPreloadHints();
                        if (!empty($heroHints)) {
                            $heroPreloadUrlsSeen = [];
                            foreach ($heroHints as $heroHint) {
                                if (count($heroPreloadUrlsSeen) >= 2) { break; }
                                if (!is_array($heroHint) || empty($heroHint['url']) || !is_string($heroHint['url'])) { continue; }
                                $heroUrl = trim($heroHint['url']);
                                if (!preg_match('#^https?://#i', $heroUrl) || !self::wpc_lcp_bg_url_allowed($heroUrl)) { continue; }
                                $heroUrlKey = strtolower($heroUrl);
                                if (isset($heroPreloadUrlsSeen[$heroUrlKey])) { continue; }
                                $hintDevice = in_array((string) ($heroHint['device'] ?? 'both'), ['mobile', 'desktop', 'both'], true)
                                    ? (string) ($heroHint['device'] ?? 'both') : 'both';
                                if (wps_ic_atf_observation::heroFold()) {
                                    $hintServes = $hintDevice !== 'both' ? [$hintDevice]
                                        : (self::wpc_combined_crit_on() ? ['mobile', 'desktop'] : [$this->isMobile() ? 'mobile' : 'desktop']);
                                    foreach ($hintServes as $hintServedDevice) {
                                        if (wps_ic_atf_observation::lcpHeld($hintServedDevice)) {
                                            continue 2;
                                        }
                                    }
                                }

                                $heroUrlIsAuthoritative = array_key_exists('url_is_authoritative', $heroHint)
                                    ? (bool) $heroHint['url_is_authoritative'] : true;

                                $heroCssWidth = (isset($heroHint['css_w']) && is_numeric($heroHint['css_w']) && (int) $heroHint['css_w'] > 0)
                                    ? (int) $heroHint['css_w'] : 0;
                                $heroDevice = ($heroCssWidth > 0 && $hintDevice === 'both') ? 'mobile' : $hintDevice;

                                $heroLadderSrcset = '';
                                if (!empty($heroHint['rungs_complete'])
                                    && !empty($heroHint['rungs']) && is_array($heroHint['rungs'])) {
                                    $ladderCandidates = [];
                                    $ladderDescriptorKind  = null;
                                    foreach ($heroHint['rungs'] as $ladderRung) {
                                        if (!is_array($ladderRung) || empty($ladderRung['url']) || !is_string($ladderRung['url'])
                                            || !preg_match('#^https?://#i', trim($ladderRung['url']))) {
                                            $ladderCandidates = []; break;
                                        }
                                        $rungUrl = trim($ladderRung['url']);
                                        if (isset($ladderRung['w']) && (int) $ladderRung['w'] > 0) {
                                            $rungDescriptorKind = 'w';
                                            $rungDescriptor = ' ' . (int) $ladderRung['w'] . 'w';
                                        } elseif (isset($ladderRung['x']) && (float) $ladderRung['x'] > 0) {
                                            $rungDescriptorKind = 'x';
                                            $rungDescriptor = ' ' . rtrim(rtrim(sprintf('%.3F', (float) $ladderRung['x']), '0'), '.') . 'x';
                                        } else {
                                            $rungDescriptorKind = 'bare';
                                            $rungDescriptor = '';
                                        }
                                        if ($ladderDescriptorKind !== null && $ladderDescriptorKind !== $rungDescriptorKind) {
                                            $ladderCandidates = []; break;
                                        }
                                        $ladderDescriptorKind    = $rungDescriptorKind;
                                        $ladderCandidates[] = $rungUrl . $rungDescriptor;
                                        if (count($ladderCandidates) >= 16) { break; }
                                    }

                                    if (!empty($ladderCandidates) && $ladderDescriptorKind !== 'bare') {
                                        $heroLadderSrcset = implode(', ', $ladderCandidates);
                                    }
                                }
                                $heroSrcset  = apply_filters('wpc_lcp_preload_imagesrcset',
                                    ($heroLadderSrcset !== '' ? $heroLadderSrcset : self::wpc_lcp_img_responsive($document, $heroUrl, 'srcset')),
                                    $heroUrl, $hintDevice);

                                $srcsetMaxLength = (int) apply_filters('wpc_lcp_preload_imagesrcset_max', 8192);
                                $heroSrcsetUsable = is_string($heroSrcset) && $heroSrcset !== ''
                                    && strlen($heroSrcset) <= max(2000, $srcsetMaxLength);
                                if (is_string($heroSrcset) && strlen($heroSrcset) > max(2000, $srcsetMaxLength)
                                    && function_exists('wpc_cache_first_log')) {
                                    wpc_cache_first_log('lcp-preload-srcset-oversize', '', '', [
                                        'dev' => $hintDevice, 'len' => strlen($heroSrcset), 'cap' => max(2000, $srcsetMaxLength),
                                    ]);
                                }
                                if ($heroLadderSrcset !== '' && function_exists('wpc_cache_first_log')) {
                                    wpc_cache_first_log('lcp-preload-ladder', '', '', ['dev' => $hintDevice, 'n' => count(explode(',', $heroLadderSrcset)), 'len' => strlen($heroLadderSrcset)]);
                                }

                                $heroSizesFromService = (!empty($heroHint['sizes_attr']) && is_string($heroHint['sizes_attr'])
                                                && strlen($heroHint['sizes_attr']) <= 400)
                                    ? trim($heroHint['sizes_attr']) : '';
                                if (!$heroUrlIsAuthoritative && !$heroSrcsetUsable) {
                                    if (function_exists('wpc_cache_first_log')) {
                                        wpc_cache_first_log('lcp-preload-skip-responsive', '', '', ['dev' => $hintDevice]);
                                    }
                                    continue; 
                                }
                                $heroPreloadUrlsSeen[$heroUrlKey] = 1;
                                $heroSrcsetAttr = '';
                                $heroSizesAttr = '';
                                if ($heroSrcsetUsable) {
                                    $heroSrcsetAttr = esc_attr($heroSrcset);
                                    $heroMeasuredSizes = $heroSizesFromService !== '' ? $heroSizesFromService : ($heroCssWidth > 0 ? $heroCssWidth . 'px' : '');
                                    $heroMeasuredSizes = $heroDevice === 'mobile' ? wps_ic_image_sizing::measuredSizes($heroUrl, $heroMeasuredSizes, $heroDevice, 0, 0, $heroSrcset) : '';
                                    $heroSizes = apply_filters('wpc_lcp_preload_imagesizes',
                                        ($heroMeasuredSizes !== '' ? $heroMeasuredSizes : self::wpc_lcp_img_responsive($document, $heroUrl, 'sizes')),
                                        $heroUrl, $hintDevice);
                                    if (is_string($heroSizes) && $heroSizes !== '' && strlen($heroSizes) <= 400) {
                                        $heroSizesAttr = esc_attr($heroSizes);
                                    }
                                }

                                $heroUrlPath = (string) parse_url((string) $heroUrl, PHP_URL_PATH);
                                $heroAvifMissing = false;
                                if (preg_match('/\.avif$/i', $heroUrlPath)
                                    && ($uploadsPathOffset = strpos($heroUrlPath, '/wp-content/uploads/')) !== false
                                    && defined('ABSPATH')
                                    && apply_filters('wpc_lcp_preload_exists_gate', true)) {
                                    $heroAvifMissing = !@file_exists(rtrim(ABSPATH, '/') . rawurldecode(substr($heroUrlPath, $uploadsPathOffset)));
                                }
                                $heroStemUrl = '';
                                if ($heroAvifMissing) {
                                    if (function_exists('wpc_cache_first_log')) {
                                        wpc_cache_first_log('lcp-preload-skip-missing-avif', '', '', ['dev' => $hintDevice]);
                                    }
                                } elseif (!self::wpc_is_lcp_preload_in_doc($document, (string) $heroUrl)
                                    && ($heroStemUrl = self::wpc_lcp_hint_stem_url($document, (string) $heroUrl, $hintDevice, $criticalCSSExists)) === '') {

                                    $imagePreloads->declined('not-in-doc');
                                    if (function_exists('wpc_cache_first_log')) {
                                        wpc_cache_first_log('lcp-preload-skip-stale-hero', '', '', ['dev' => $hintDevice,
                                            'observed' => substr(wps_ic_atf_observation::observedPageKey(), 0, 120)]);
                                    }
                                } else {

                                    $imagePreloads->add('wpc-lcp-hero-preload', esc_url($heroStemUrl !== '' ? $heroStemUrl : $heroUrl), $heroDevice, 'hero-hint',
                                        wps_ic_image_preload_set::RANK_HERO_HINT, [
                                            'imagesrcset' => $heroStemUrl !== '' ? '' : $heroSrcsetAttr,
                                            'imagesizes'  => $heroStemUrl !== '' ? '' : $heroSizesAttr,
                                            'type' => function_exists('wpc_policy_cohort') && wpc_policy_cohort('lcp_hint_painted_first') === 1
                                                && preg_match('/\.avif$/i', (string) parse_url($heroStemUrl !== '' ? $heroStemUrl : $heroUrl, PHP_URL_PATH)) ? 'image/avif' : '',
                                        ]);
                                }
                            }
                        }
                    }

                }

                if (self::wpc_combined_crit_on()) {
                    $output .= self::wpc_cls_reserve_style(dirname($criticalCSSExists['desktop']), true);
                    $output .= str_replace('id="wpc-cls-reserve"', 'id="wpc-cls-reserve-d"',
                        self::wpc_cls_reserve_style(dirname($criticalCSSExists['desktop']), false));
                } else {
                    $output .= self::wpc_cls_reserve_style(dirname($criticalCSSExists['desktop']), $this->isMobile());
                }
            }
            if (file_exists($criticalCSSExists['desktop']) && file_exists($criticalCSSExists['mobile'])) {
                $criticalCSSContent_Desktop = file_get_contents($criticalCSSExists['desktop']);
                $criticalCSSContent_Mobile = file_get_contents($criticalCSSExists['mobile']);
                $lcpBgInlinedBlob = [
                    'mobile' => self::wpc_lcp_bg_inline_marked((string) $criticalCSSContent_Mobile, 'm'),
                    'desktop' => self::wpc_lcp_bg_inline_marked((string) $criticalCSSContent_Desktop, 'd'),
                ];
                $lcpBgInlinedCombined = ['mobile' => false, 'desktop' => false];

                if (function_exists('wpc_atf_faces_contract_holds') && wpc_atf_faces_contract_holds()) {
                    $wpc_atf_device = $this->isMobile() ? 'mobile' : 'desktop';
                    $wpc_atf_cut = self::wpc_atf_faces_cut($wpc_atf_device === 'mobile' ? $criticalCSSContent_Mobile : $criticalCSSContent_Desktop, $wpc_atf_device);
                    if ($wpc_atf_cut['claim'] !== null) {
                        if ($wpc_atf_device === 'mobile') {
                            $criticalCSSContent_Mobile = $wpc_atf_cut['css'];
                        } else {
                            $criticalCSSContent_Desktop = $wpc_atf_cut['css'];
                        }
                        $fontFaces->claimAtf($wpc_atf_cut['claim']);
                    } elseif ($wpc_atf_cut['why'] !== '' && function_exists('wpc_belt_receipt')) {
                        wpc_belt_receipt('atf-faces-refused', ['why' => $wpc_atf_cut['why']], true);
                    }
                }

                static $atfSubsetsRegistered = false;
                if (!$atfSubsetsRegistered
                    && apply_filters('wpc_atf_subset_inline', true) && is_string($criticalCSSContent_Desktop)) {
                    $wpc_sub_f = dirname($criticalCSSExists['desktop']) . '/font-subsets.css';
                    $wpc_sub_c = @is_readable($wpc_sub_f) ? (string) @file_get_contents($wpc_sub_f) : '';

                    $wpc_plan_owns_icons = $planRules instanceof wps_ic_plan_rules && $planRules->ownsVerb('icon_subset');
                    if (!$wpc_plan_owns_icons && apply_filters('wpc_atf_icon_subset_inline', true)) {
                        $wpc_isub_f = self::wpc_icon_subset_file(dirname($criticalCSSExists['desktop']), false);
                        if ($wpc_isub_f !== '') {
                            $wpc_sub_c .= self::wpc_icon_subset_read($wpc_isub_f);
                        }
                    }
                    if ($wpc_sub_c !== '') {

                        if (!self::wpc_fonts_lane_should_yield(['mobile', 'desktop'])) {

                            $wpc_sub_c = (string) self::wpc_strip_family_faces($wpc_sub_c, self::wpc_unbacked_font_families($html, $output), 'atf_subsets');
                            if (stripos($wpc_sub_c, '@font-face') !== false) {
                                $fontFaces->add($wpc_sub_c, 'crit');
                            }
                            $atfSubsetsRegistered = true;
                        }
                    }
                }

                if ($criticalCSSExists['desktop']) {
                    $wpc_trim_dir = dirname($criticalCSSExists['desktop']) . '/';
                    $criticalCSSContent_Desktop = self::wpc_trim_crit_fontface($criticalCSSContent_Desktop, $wpc_trim_dir);
                    $criticalCSSContent_Mobile  = self::wpc_trim_crit_fontface($criticalCSSContent_Mobile, $wpc_trim_dir);
                }

                if (is_string($criticalCSSContent_Desktop) || is_string($criticalCSSContent_Mobile)) {
                    $presetVarHaystack = $document . ' ' . (string) $criticalCSSContent_Desktop . ' ' . (string) $criticalCSSContent_Mobile;
                    $criticalCSSContent_Desktop = self::wpc_trim_preset_vars($criticalCSSContent_Desktop, $presetVarHaystack);
                    $criticalCSSContent_Mobile  = self::wpc_trim_preset_vars($criticalCSSContent_Mobile, $presetVarHaystack);
                    unset($presetVarHaystack);
                }

                if (str_contains($criticalCSSContent_Desktop, '<body>') || str_contains($criticalCSSContent_Mobile, '<body>')) {

                } else {

                    $getCSSContent = function ($cssContent) {
                        $commentPos = strpos($cssContent, '/* Preload Fonts */');
                        return $commentPos !== false ? substr($cssContent, $commentPos + strlen('/* Preload Fonts */')) : $cssContent;
                    };

                    $criticalCSSContent_Desktop = self::wpc_prune_duplicate_css_rules(self::wpc_css_requote_urls($getCSSContent($criticalCSSContent_Desktop)));
                    $criticalCSSContent_Mobile = self::wpc_prune_duplicate_css_rules(self::wpc_css_requote_urls($getCSSContent($criticalCSSContent_Mobile)));
                    if (stripos((string) $criticalCSSContent_Desktop, '</style') !== false) {
                        $criticalCSSContent_Desktop = '';
                    }
                    if (stripos((string) $criticalCSSContent_Mobile, '</style') !== false) {
                        $criticalCSSContent_Mobile = '';
                    }

                    if ((!self::cdn_on() || self::zone_crit_urls_off()) && function_exists('wpc_unzone_css')) {
                        $criticalCSSContent_Desktop = wpc_unzone_css($criticalCSSContent_Desktop);
                        $criticalCSSContent_Mobile  = wpc_unzone_css($criticalCSSContent_Mobile);
                    }

                    $combinedCrit = '';
                    if (self::wpc_combined_crit_on() && apply_filters('wpc_crit_combined_artifact', true)
                        && !empty($criticalCSSExists['desktop'])) {
                        $combinedCritDir = dirname($criticalCSSExists['desktop']);
                        $combinedCritFile = $combinedCritDir . '/critical_combined.css';

                        $combinedCritStale = @is_file($combinedCritFile)
                            && (int) @filemtime($combinedCritFile) < (int) @filemtime($criticalCSSExists['desktop']);
                        if ($combinedCritStale && function_exists('wpc_cache_first_log') && !get_transient('wpc_cmb_rej_log')) {
                            set_transient('wpc_cmb_rej_log', 1, 3600);
                            wpc_cache_first_log('cmb-rejected', basename($combinedCritDir), '', ['why' => 'stale-mtime']);
                        }
                        if (!$combinedCritStale && @is_readable($combinedCritFile) && @filesize($combinedCritFile) > 1024) {
                            $combinedCrit = (string) @file_get_contents($combinedCritFile);
                            $lcpBgInlinedCombined = [
                                'mobile' => self::wpc_lcp_bg_inline_marked(self::wpc_crit_css_for_device($combinedCrit, 'mobile'), 'm'),
                                'desktop' => self::wpc_lcp_bg_inline_marked(self::wpc_crit_css_for_device($combinedCrit, 'desktop'), 'd'),
                            ];
                            $combinedRejectReason = '';

                            if ($combinedCrit !== '' && stripos($combinedCrit, 'fonts.gstatic.com') !== false
                                && defined('WPS_IC_FONTS_URL') && function_exists('get_option')) {
                                $googleFontsInlineMap = get_option('wps_ic_fonts_inline_map');
                                if (is_array($googleFontsInlineMap) && $googleFontsInlineMap) {

                                    $combinedCritAsDelivered = $combinedCrit;
                                    $mappedFilesMissing = 0;
                                    $fontsSameOrigin = class_exists('wps_ic_fonts') && wps_ic_fonts::sameOriginOn();
                                    foreach ($googleFontsInlineMap as $gstaticUrl => $localFontFile) {
                                        if (!is_string($gstaticUrl) || !is_string($localFontFile) || $localFontFile === '') {
                                            continue;
                                        }
                                        if (defined('WPS_IC_FONTS_DIR') && !file_exists(WPS_IC_FONTS_DIR . 'inline/' . $localFontFile)) {
                                            $mappedFilesMissing++;
                                            if ($fontsSameOrigin) {
                                                continue;
                                            }
                                        }
                                        $combinedCrit = str_replace($gstaticUrl, WPS_IC_FONTS_URL . 'inline/' . $localFontFile, $combinedCrit);
                                    }
                                    if ($mappedFilesMissing > 0 && class_exists('wps_ic_fonts')) {
                                        if (function_exists('wpc_cache_first_log') && !get_transient('wpc_inline_font_missing_log')) {
                                            set_transient('wpc_inline_font_missing_log', 1, 3600);
                                            wpc_cache_first_log('font-inline-files-missing', basename($combinedCritDir), '', ['n' => $mappedFilesMissing, 'lane' => 'combined-crit']);
                                        }
                                        (new wps_ic_fonts())->maybeScheduleInlineLocalize($combinedCritAsDelivered);
                                    }
                                }
                            }
                            if ($combinedCrit === '' || stripos($combinedCrit, '@media') === false) {
                                $combinedRejectReason = 'shape';
                            } elseif (stripos($combinedCrit, 'fonts.gstatic.com') !== false) {
                                $combinedRejectReason = 'gstatic';
                            } elseif (stripos($combinedCrit, '</style') !== false) {
                                $combinedRejectReason = 'breakout';
                            } elseif (($combinedCoverageGap = self::wpc_combined_crit_coverage($combinedCrit, $combinedCritFile, $criticalCSSExists)) !== '') {
                                $combinedRejectReason = 'coverage-' . $combinedCoverageGap;
                            }
                            if ($combinedRejectReason !== '') {
                                $combinedCrit = '';
                                if (function_exists('wpc_cache_first_log') && !get_transient('wpc_cmb_rej_log')) {
                                    set_transient('wpc_cmb_rej_log', 1, 3600);
                                    wpc_cache_first_log('cmb-rejected', basename($combinedCritDir), '', ['why' => $combinedRejectReason]);
                                }
                            }
                        }
                    }

                    if (class_exists('WPC_Delivery_Resolver')) {
                        $criticalCSSContent_Desktop = WPC_Delivery_Resolver::css_without_barred($criticalCSSContent_Desktop, self::$settings);
                        $criticalCSSContent_Mobile = WPC_Delivery_Resolver::css_without_barred($criticalCSSContent_Mobile, self::$settings);
                        $combinedCrit = WPC_Delivery_Resolver::css_without_barred($combinedCrit, self::$settings);
                    }

                    $critDevices = self::wpc_combined_crit_on()
                        ? ['mobile', 'desktop']
                        : [$this->isMobile() ? 'mobile' : 'desktop'];

                    if (self::cdn_on() && !self::zone_crit_urls_off()
                        && class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_theme_bg_zoneify')
                        && wps_cdn_rewrite::wpc_theme_bg_cdn_on()) {
                        $criticalCSSContent_Desktop = wps_cdn_rewrite::wpc_theme_bg_zoneify($criticalCSSContent_Desktop, '');
                        $criticalCSSContent_Mobile = wps_cdn_rewrite::wpc_theme_bg_zoneify($criticalCSSContent_Mobile, '');
                        if ($combinedCrit !== '') {
                            $combinedCrit = wps_cdn_rewrite::wpc_theme_bg_zoneify($combinedCrit, '');
                        }
                    }
                    $combinedCritServed = ($combinedCrit !== '');
                    $lcpBackgroundPlans = [];
                    foreach ($critDevices as $wpc_dev_key) {
                        $wpc_plan_crit = $combinedCritServed
                            ? $combinedCrit
                            : ($wpc_dev_key === 'mobile' ? $criticalCSSContent_Mobile : $criticalCSSContent_Desktop);
                        $lcpBackgroundPlans[$wpc_dev_key] = self::wpc_lcp_bg_plan($wpc_dev_key, $wpc_plan_crit, $combinedCritServed);
                    }

                    $lcpBackgroundRuleRewritten = [];
                    self::$zoneHostPins = [];
                    if ($combinedCritServed) {

                        $mobileEdits = isset($lcpBackgroundPlans['mobile']) ? $lcpBackgroundPlans['mobile']['edits'] : [];
                        $desktopEdits = isset($lcpBackgroundPlans['desktop']) ? $lcpBackgroundPlans['desktop']['edits'] : [];
                        if ($mobileEdits === $desktopEdits) {
                            $combinedCritEdited = self::wpc_lcp_bg_apply_edits($combinedCrit, $mobileEdits);
                            if ($combinedCritEdited !== $combinedCrit) {
                                $combinedCrit = $combinedCritEdited;
                                $lcpBackgroundRuleRewritten = ['mobile' => true, 'desktop' => true];
                                if (function_exists('wpc_cache_first_log')) {
                                    wpc_cache_first_log('lcp-bg-served-rewrite', 'both', substr((string) $lcpBackgroundPlans['mobile']['pre_url'], -120), ['served' => 'combined']);
                                }
                            }
                            unset($combinedCritEdited);
                        } elseif (function_exists('wpc_cache_first_log')) {
                            $keptCssUrl = isset($lcpBackgroundPlans['mobile']) && $lcpBackgroundPlans['mobile']['css_url'] !== ''
                                ? $lcpBackgroundPlans['mobile']['css_url']
                                : (isset($lcpBackgroundPlans['desktop']) ? $lcpBackgroundPlans['desktop']['css_url'] : '');
                            wpc_cache_first_log('lcp-bg-served-kept', 'both', substr((string) $keptCssUrl, -120), ['served' => 'combined', 'why' => 'devices-differ',
                                'mobile'  => isset($lcpBackgroundPlans['mobile']) ? substr((string) $lcpBackgroundPlans['mobile']['pre_url'], -80) : '',
                                'desktop' => isset($lcpBackgroundPlans['desktop']) ? substr((string) $lcpBackgroundPlans['desktop']['pre_url'], -80) : '']);
                        }
                    } else {
                        foreach ($critDevices as $wpc_dev_key) {
                            if ($lcpBackgroundPlans[$wpc_dev_key]['edits'] === []) {
                                continue;
                            }
                            if ($wpc_dev_key === 'mobile') {
                                $wpc_blob =& $criticalCSSContent_Mobile;
                            } else {
                                $wpc_blob =& $criticalCSSContent_Desktop;
                            }
                            $deviceCritEdited = self::wpc_lcp_bg_apply_edits($wpc_blob, $lcpBackgroundPlans[$wpc_dev_key]['edits']);
                            if ($deviceCritEdited !== $wpc_blob) {
                                $wpc_blob = $deviceCritEdited;
                                $lcpBackgroundRuleRewritten[$wpc_dev_key] = true;
                                if (function_exists('wpc_cache_first_log')) {
                                    wpc_cache_first_log('lcp-bg-served-rewrite', $wpc_dev_key, substr((string) $lcpBackgroundPlans[$wpc_dev_key]['pre_url'], -120), ['served' => 'device']);
                                }
                            }
                            unset($wpc_blob, $deviceCritEdited);
                        }
                    }

                    $phoneRungPinStyle = '';
                    foreach ($critDevices as $wpc_dev_key) {

                    $bgPreloadDevice = self::wpc_combined_crit_on() ? $wpc_dev_key : 'both';
                    $bgPreloadIdSuffix = (self::wpc_combined_crit_on() && $wpc_dev_key === 'desktop') ? '-d' : '';
                    $wpc_el = $lcpBackgroundPlans[$wpc_dev_key]['element'];
                    $wpc_pre_url = $lcpBackgroundPlans[$wpc_dev_key]['pre_url'];
                    $wpc_auth_sel = $lcpBackgroundPlans[$wpc_dev_key]['auth_sel'];
                    $wpc_auth_ok = $lcpBackgroundPlans[$wpc_dev_key]['auth_ok'];
                    $wpc_phone = $lcpBackgroundPlans[$wpc_dev_key]['phone'];
                    $wpc_phone_used = $lcpBackgroundPlans[$wpc_dev_key]['phone_used'];
                    $wpc_guess_standdown = $lcpBackgroundPlans[$wpc_dev_key]['standdown'];
                    if ($wpc_pre_url !== '') {

                        $bgPreloadHref = $wpc_pre_url;
                        $bgPreloadExtras = ['kind' => wps_ic_image_preload_set::KIND_BACKGROUND, 'paints' => ['wpc-lcp-bg-authority' . $bgPreloadIdSuffix]];
                        $bgPreloadNamed = (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_cf_bg_named_preload'))
                            ? wps_cdn_rewrite::wpc_cf_bg_named_preload($wpc_pre_url) : [];
                        if (!empty($bgPreloadNamed['href'])) {
                            $bgPreloadHref = $bgPreloadNamed['href'];
                            $bgPreloadExtras['type'] = $bgPreloadNamed['type'];
                        }
                        $imagePreloads->add('wpc-lcp-bg-preload' . $bgPreloadIdSuffix, esc_url($bgPreloadHref), $bgPreloadDevice,
                            'lcp-bg', wps_ic_image_preload_set::RANK_LCP_BACKGROUND, $bgPreloadExtras);
                        if ($wpc_phone_used && function_exists('wpc_cache_first_log')) {
                            wpc_cache_first_log('phone-hero', $wpc_dev_key, substr((string) $wpc_pre_url, 0, 180), ['w' => (int) $wpc_phone['w'], 'kind' => 'bg']);
                        }

                        $authorityPinWidthOk = true;
                        if ($wpc_dev_key !== 'mobile'
                            && preg_match('/-(\d+)x\d+\.(?:webp|avif|jpe?g|png)(?:[?#]|$)/i', (string) $wpc_pre_url, $preloadRungMatch)
                            && (int) $preloadRungMatch[1] < 1000
                            && !apply_filters('wpc_lcp_bg_small_desktop_pin', false)) {
                            $authorityPinWidthOk = false;
                            if (function_exists('wpc_cache_first_log')) {
                                wpc_cache_first_log('lcp-pin-undersized-skip', '', '', ['w' => (int) $preloadRungMatch[1], 'url' => substr((string) $wpc_pre_url, -80)]);
                            }
                        }
                        if ($wpc_auth_ok && $authorityPinWidthOk && (empty($lcpBackgroundRuleRewritten[$wpc_dev_key]) || $lcpBackgroundPlans[$wpc_dev_key]['host_rule']
                            || ($wpc_pre_url !== $lcpBackgroundPlans[$wpc_dev_key]['css_url'] && $lcpBackgroundPlans[$wpc_dev_key]['layer_rule']))) {
                            $authorityPinSelector = $wpc_auth_sel;
                            $wpc_auth_media = ($wpc_dev_key === 'mobile') ? '(max-width: 767.98px)' : '(min-width: 768px)';
                            $authorityPinDeclaration = $authorityPinSelector !== ''
                                ? self::wpc_bg_pin_declaration($authorityPinSelector, $wpc_pre_url,
                                    $output . $html . (wps_ic_atf_observation::heroFold() || $wpc_phone_used ? "\n" . ($wpc_dev_key === 'mobile' ? $criticalCSSContent_Mobile : $criticalCSSContent_Desktop) : '')) : '';
                            if ($authorityPinDeclaration !== '') {
                                $output .= '<style id="wpc-lcp-bg-authority' . $bgPreloadIdSuffix . '">@media ' . $wpc_auth_media . '{' . $authorityPinSelector . '{' . $authorityPinDeclaration
                                    . '}}</style>';
                                if (!empty($lcpBackgroundRuleRewritten[$wpc_dev_key]) && class_exists('wps_cdn_rewrite') && wps_cdn_rewrite::wpc_svg_zoneify_active()) {
                                    self::$zoneHostPins['wpc-lcp-bg-authority' . $bgPreloadIdSuffix] = true;
                                }
                            }
                        }
                    }

                    $wpc_census_nonbg = (is_array($wpc_el) && isset($wpc_el['type'])
                        && in_array($wpc_el['type'], ['img'], true));
                    if ($wpc_guess_standdown !== '' && function_exists('wpc_render_belt_note')) {
                        wpc_render_belt_note('lcp-guess-standdown', [$wpc_dev_key => $wpc_guess_standdown], true);
                    }
                    if ($wpc_pre_url === '' && !$wpc_census_nonbg && $wpc_guess_standdown === ''
                        && apply_filters('wpc_lcp_bg_responder', true)) {
                        $wpc_ad_scope = $combinedCritServed
                            ? ['all' => $combinedCrit, $wpc_dev_key => self::wpc_crit_css_for_device($combinedCrit, $wpc_dev_key)] : [];
                        $wpc_ad_blob = $wpc_ad_scope[$wpc_dev_key]
                            ?? ($wpc_dev_key === 'mobile' ? $criticalCSSContent_Mobile : $criticalCSSContent_Desktop);
                        $wpc_ad = self::wpc_lcp_autoderive_bg($html, (string) $wpc_ad_blob);
                        if (is_array($wpc_ad) && !empty($wpc_ad['url']) && is_string($wpc_ad['url'])
                            && self::wpc_lcp_bg_derived_ref_ok($wpc_ad['url'])
                            && wps_ic_image_preload_set::combinedBackgroundAllows($wpc_ad_scope, $wpc_ad['url'], $wpc_dev_key)) {
                            $derivedMobileRungUrl = ($wpc_dev_key === 'mobile') ? self::wpc_lcp_bg_rung_url($wpc_ad['url']) : '';
                            if ($derivedMobileRungUrl !== '' && wps_ic_atf_observation::heroOneUrlOn() && wps_ic_atf_observation::heroCostsMore($derivedMobileRungUrl, $wpc_ad['url'])) {
                                $derivedMobileRungUrl = '';
                            }
                            $wpc_ad_sel = isset($wpc_ad['sel']) ? trim((string) $wpc_ad['sel']) : '';
                            $rungPinDeclaration = '';
                            if ($derivedMobileRungUrl !== '' && $wpc_ad_sel !== '' && strlen($wpc_ad_sel) <= 240
                                && preg_match('/^[A-Za-z0-9 _\-#.\[\]="\':,>+~()]+$/', $wpc_ad_sel)
                                && preg_match('/[#][A-Za-z_][\w-]*|\.elementor-element-[0-9a-f]{6,8}(?![\w-])|\[data-id=/i', $wpc_ad_sel)) {

                                $rungPinDeclaration = self::wpc_bg_pin_declaration($wpc_ad_sel, $derivedMobileRungUrl,
                                    $output . $html . "\n" . (string) $wpc_ad_blob);
                            }
                            if ($derivedMobileRungUrl !== '' && $rungPinDeclaration === '' && wps_ic_atf_observation::bgRungPairOn()) {
                                $derivedMobileRungUrl = '';
                            }
                            $derivedBackgroundHref = ($derivedMobileRungUrl !== '') ? $derivedMobileRungUrl : $wpc_ad['url'];
                            $derivedPreloadNamed = (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_cf_bg_named_preload'))
                                ? wps_cdn_rewrite::wpc_cf_bg_named_preload($derivedBackgroundHref) : [];
                            $imagePreloads->add('wpc-lcp-bg-preload' . $bgPreloadIdSuffix, esc_url(!empty($derivedPreloadNamed['href']) ? $derivedPreloadNamed['href'] : $derivedBackgroundHref), $bgPreloadDevice,
                                'lcp-bg-derived', wps_ic_image_preload_set::RANK_LCP_BACKGROUND,
                                ['kind' => wps_ic_image_preload_set::KIND_BACKGROUND]
                                + ['paints' => array_merge($derivedMobileRungUrl !== '' && $rungPinDeclaration !== '' ? ['wpc-lcp-bg-rung'] : [], ['wpc-lcp-bg-authority' . $bgPreloadIdSuffix])]
                                + (!empty($derivedPreloadNamed['href']) ? ['type' => $derivedPreloadNamed['type']] : []));
                            if ($derivedMobileRungUrl !== '' && $rungPinDeclaration !== '') {
                                $phoneRungPinStyle = '<style id="wpc-lcp-bg-rung">@media (max-width: 767.98px){' . $wpc_ad_sel . '{' . $rungPinDeclaration . '}}</style>';
                                if (function_exists('wpc_cache_first_log')) {
                                    wpc_cache_first_log('lcp-bg-rung', 'mobile', substr($derivedMobileRungUrl, 0, 180), ['sel' => substr($wpc_ad_sel, 0, 120)]);
                                }
                            }
                            if ($wpc_ad_sel !== '' && strlen($wpc_ad_sel) <= 240
                                && preg_match('/^[A-Za-z0-9 _\-#.\[\]="\':,>+~()]+$/', $wpc_ad_sel)

                                && preg_match('/#[A-Za-z_][\w-]*|\.elementor-element-[0-9a-f]{6,8}(?![\w-])|\[data-id=/i', $wpc_ad_sel)
                                && apply_filters('wpc_lcp_autoderive_authority', false)) {
                                $wpc_ad_media = ($wpc_dev_key === 'mobile') ? '(max-width: 767.98px)' : '(min-width: 768px)';
                                $derivedAuthorityPinDeclaration = self::wpc_bg_pin_declaration($wpc_ad_sel, $wpc_ad['url'],
                                    $output . $html . (wps_ic_atf_observation::heroFold() ? "\n" . (string) $wpc_ad_blob : ''));
                                if ($derivedAuthorityPinDeclaration !== '') {
                                    $output .= '<style id="wpc-lcp-bg-authority' . $bgPreloadIdSuffix . '">@media ' . $wpc_ad_media . '{' . $wpc_ad_sel . '{' . $derivedAuthorityPinDeclaration
                                        . '}}</style>';
                                }
                            }
                            if (function_exists('wpc_cache_first_log')) {
                                wpc_cache_first_log('lcp-autoderive', $wpc_dev_key, substr((string) $wpc_ad['url'], 0, 180), []);
                            }
                        }
                    }
                    }
                    $output .= $phoneRungPinStyle;

                    if (apply_filters('wpc_bgvideo_contain', false)
                        && strpos($html, 'elementor-background-video') !== false) {
                        $output .= "\r\n" . '<style id="wpc-bgvideo-contain">'
                            . '.elementor-section:has(>.elementor-background-video-container),'
                            . '.elementor-top-section:has(>.elementor-background-video-container),'
                            . '.e-con:has(>.elementor-background-video-container){position:relative}'
                            . '.elementor-background-video-container{position:absolute!important;inset:0;width:100%;height:100%;overflow:hidden;z-index:0;pointer-events:none;contain:strict}'
                            . '.elementor-background-video-container video{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%)}</style>';
                    }

                    if (!empty(self::$settings['used-css']) && self::$settings['used-css'] == '1'
                        && self::$parkAllowed
                        && function_exists('wpc_used_css_path') && defined('WPS_IC_CRITICAL_URL')) {
                        $critDir = dirname($criticalCSSExists['desktop']) . '/';

                        $templateKey = @is_file($critDir . 'tpl.txt')
                            ? trim((string) @file_get_contents($critDir . 'tpl.txt')) : '';

                        if ($templateKey === '' && function_exists('wpc_compute_tpl_key')) {
                            $computedTemplateKey = (string) wpc_compute_tpl_key();
                            if ($computedTemplateKey !== '') {
                                wpc_fs_put($critDir . 'tpl.txt', $computedTemplateKey);
                                $templateKey = $computedTemplateKey;
                            }
                        }

                        unset($GLOBALS['wpc_ucss_twin_tpl'][$critDir]);
                        if ($templateKey !== '' && function_exists('wpc_used_css_provenance_ok')
                            && !wpc_used_css_provenance_ok($critDir, $templateKey)) {
                            $templateKey = function_exists('wpc_used_css_provenance_twin') ? wpc_used_css_provenance_twin($critDir, $templateKey) : '';
                            if ($templateKey !== '') {
                                $GLOBALS['wpc_ucss_twin_tpl'][$critDir] = $templateKey;
                            }
                        }

                        $renderDevice = $this->isMobile() ? 'mobile' : 'desktop';

                        $usedCssMobilePath = '';
                        $usedCssDesktopPath = '';
                        if (self::wpc_combined_crit_on() && $templateKey !== '') {
                            $usedCssMobilePath = wpc_used_css_path($templateKey, 'mobile');
                            if ($usedCssMobilePath === '' || !(@filesize($usedCssMobilePath) > 64)) { $usedCssMobilePath = wpc_used_css_path($templateKey); }
                            $usedCssDesktopPath = wpc_used_css_path($templateKey, 'desktop');
                            if ($usedCssDesktopPath === '' || !(@filesize($usedCssDesktopPath) > 64)) { $usedCssDesktopPath = wpc_used_css_path($templateKey); }
                        }
                        $usedCssPath  = $templateKey !== '' ? wpc_used_css_path($templateKey, $renderDevice) : '';
                        if ($usedCssPath === '' || !(@filesize($usedCssPath) > 64)) {
                            $usedCssPath = $templateKey !== '' ? wpc_used_css_path($templateKey) : '';
                        }
                        $guardPaths = [$usedCssPath];
                        $unionUsedCssPath = $templateKey !== '' ? wpc_used_css_path($templateKey) : '';
                        if (self::wpc_combined_crit_on() && $unionUsedCssPath !== '' && @filesize($unionUsedCssPath) > 64
                            && apply_filters('wpc_combined_union_usedcss', true)) {
                            $guardPaths = [$unionUsedCssPath];
                        } elseif (self::wpc_combined_crit_on() && $usedCssMobilePath !== '' && $usedCssDesktopPath !== ''
                            && @filesize($usedCssMobilePath) > 64 && @filesize($usedCssDesktopPath) > 64
                            && basename($usedCssMobilePath) !== basename($usedCssDesktopPath)) {
                            $guardPaths = [$usedCssMobilePath, $usedCssDesktopPath];
                        }
                        foreach ($guardPaths as $guardPath) {
                            $guardRestPath = (string) preg_replace('/\.css$/', '.rest.css', $guardPath);
                            if (apply_filters('wpc_used_css_split', true) && @filesize($guardRestPath) > 32) {
                                $guardPath = $guardRestPath;
                            }
                            if (!self::wpc_used_css_names_page($guardPath, $document, $templateKey, basename(rtrim($critDir, '/')))) {
                                $usedCssPath = '';
                                break;
                            }
                        }
                        if ($usedCssPath !== '' && @filesize($usedCssPath) > 64) {

                            if (!empty(self::$settings['preload-crit-fonts']) && self::$settings['preload-crit-fonts'] == '1'
                                && apply_filters('wpc_ucss_font_preload', true)
                                && strpos($output, 'data-wpc-ucss-font-preload') === false) {
                                $usedCssBytes = (string) @file_get_contents($usedCssPath, false, null, 0, 131072);
                                if ($usedCssBytes !== '' && stripos($usedCssBytes, '@font-face') !== false) {
                                    $critFamilies = [];
                                    $bothDevicesCrit = (string) (isset($criticalCSSContent_Desktop) ? $criticalCSSContent_Desktop : '')
                                        . (string) (isset($criticalCSSContent_Mobile) ? $criticalCSSContent_Mobile : '');
                                    if ($bothDevicesCrit !== '' && preg_match_all('/font-family\s*:\s*["\']?([^;,"\'}<]+)/i', $bothDevicesCrit, $critFamilyMatches)) {
                                        foreach ($critFamilyMatches[1] as $critFamily) {
                                            $critFamily = strtolower(trim($critFamily));
                                            if ($critFamily !== '' && strlen($critFamily) <= 40 && stripos($critFamily, 'fallback') === false
                                                && strpos($critFamily, 'var(') === false && strpos($critFamily, '--') === false) {
                                                $critFamilies[$critFamily] = 1;
                                            }
                                        }
                                    }
                                    $usedCssCritFaces = '';
                                    if (!empty($critFamilies) && preg_match_all('/@font-face\s*\{[^{}]*\}/is', $usedCssBytes, $usedCssFaceMatches)) {
                                        foreach ($usedCssFaceMatches[0] as $usedCssFaceBlock) {
                                            if (preg_match('/font-family\s*:\s*["\']?([^;"\'}]+)/i', $usedCssFaceBlock, $faceFamilyMatch)
                                                && !empty($critFamilies[strtolower(trim($faceFamilyMatch[1]))])) {
                                                $usedCssCritFaces .= $usedCssFaceBlock;
                                            }
                                        }
                                    }
                                    if ($usedCssCritFaces !== '' && stripos($usedCssCritFaces, 'data:font') === false) {
                                        $usedCssFontPreloads = $this->extractCriticalFontPreloads($usedCssCritFaces);
                                        if ($usedCssFontPreloads !== '') {
                                            $output .= "\r\n" . '<span data-wpc-ucss-font-preload="1" hidden></span>' . $usedCssFontPreloads;
                                        }
                                    }
                                }
                            }

                            $usedCssRel = 'wpc-stylesheet';

                            $delayV3On = is_array(self::$settings)
                                && !empty(self::$settings['delay-js-v2']) && self::$settings['delay-js-v2'] == '1'
                                && (!isset(self::$settings['delay-js-v3']) || self::$settings['delay-js-v3'] != '0');
                            if ($delayV3On && apply_filters('wpc_used_css_late', true)) {
                                $usedCssRel = 'wpc-late-stylesheet';
                            } elseif ($this->isMobile()
                                && !empty(self::$settings['minimal-mobile-css']) && self::$settings['minimal-mobile-css'] == '1'
                                && apply_filters('wpc_minimal_mobile_css', true)) {
                                $usedCssRel = 'wpc-late-stylesheet';
                            }

                            $hasBuilderConcealMarkers = (strpos((string) $html, 'et-waypoint') !== false
                                    || strpos((string) $html, 'et_animated') !== false
                                    || strpos((string) $html, 'elementor-invisible') !== false)
                                && apply_filters('wpc_used_safelist_gate', true);
                            $emitUsedCssLink = function ($path, $mediaTgt, $idSfx) use (&$output, $hasBuilderConcealMarkers) {
                                $usedCssBaseUrl = rtrim(WPS_IC_CRITICAL_URL, '/') . '/used-css/';
                                $restSheetPath = (string) preg_replace('/\.css$/', '.rest.css', $path);
                                if ($hasBuilderConcealMarkers && function_exists('wpc_used_css_has_safelist_stamp')) {
                                    $stampCheckedSheet = (apply_filters('wpc_used_css_split', true) && @filesize($restSheetPath) > 32)
                                        ? $restSheetPath : $path;
                                    if (!wpc_used_css_has_safelist_stamp($stampCheckedSheet)) {
                                        if (function_exists('wpc_cache_first_log')) {
                                            wpc_cache_first_log('used-unsafelisted-skip', '', '', ['f' => basename($stampCheckedSheet)]);
                                        }
                                        return;
                                    }
                                }
                                if (function_exists('wpc_store_touch_if_stale')) {
                                    $livePath = (apply_filters('wpc_used_css_split', true) && @filesize($restSheetPath) > 32)
                                        ? $restSheetPath : $path;
                                    $livenessSidecar = $livePath . '.live';
                                    if (!@is_file($livenessSidecar)) {
                                        wpc_fs_put($livenessSidecar, '1');
                                    } else {
                                        wpc_store_touch_if_stale($livenessSidecar);
                                    }
                                }

                                if (apply_filters('wpc_used_css_split', true) && @filesize($restSheetPath) > 32) {
                                    $restSheetUrl = self::wpc_used_css_sheet_url($restSheetPath, $usedCssBaseUrl);

                                    $output .= "\r\n" . '<link rel="stylesheet" id="wpc-used-css-rest' . $idSfx . '" data-wpc-rest="' . esc_url($restSheetUrl) . '" data-wpc-ucss-rest="' . $mediaTgt . '" media="print">';
                                    if (strpos($output, 'wpc-bgl255-arm') === false) {
                                        $output .= self::wpc_early_gesture_arm_tag();
                                    }
                                    return;
                                }
                                $usedCssSheetUrl = self::wpc_used_css_sheet_url($path, $usedCssBaseUrl);

                                $output .= "\r\n" . '<link rel="stylesheet" id="wpc-used-css' . $idSfx . '" data-wpc-ucss="' . $mediaTgt . '" data-wpc-endbody="1" media="' . $mediaTgt . '" onload="this.onload=null;try{document.documentElement.classList.add(\'wpc-css-live\')}catch(x){}" onerror="try{document.documentElement.classList.add(\'wpc-css-live\')}catch(x){}" href="' . esc_url($usedCssSheetUrl) . '">';

                                if (strpos($output, 'wpc-bgl255-arm') === false) {
                                    $output .= self::wpc_early_gesture_arm_tag();
                                }
                            };
                            $unionUsedCssPath = $templateKey !== '' ? wpc_used_css_path($templateKey) : '';
                            if (self::wpc_combined_crit_on() && $unionUsedCssPath !== '' && @filesize($unionUsedCssPath) > 64
                                && apply_filters('wpc_combined_union_usedcss', true)) {

                                $emitUsedCssLink($unionUsedCssPath, 'all', '');
                            } elseif (self::wpc_combined_crit_on() && $usedCssMobilePath !== '' && $usedCssDesktopPath !== ''
                                && @filesize($usedCssMobilePath) > 64 && @filesize($usedCssDesktopPath) > 64
                                && basename($usedCssMobilePath) !== basename($usedCssDesktopPath)) {

                                $emitUsedCssLink($usedCssMobilePath, '(max-width: 767.98px)', '');
                                $emitUsedCssLink($usedCssDesktopPath, '(min-width: 768px)', '-d');
                                if (strpos($output, 'data-wpc-rest') !== false) {

                                    $output .= "\r\n" . self::wpc_ucss_boot_js();
                                }

                                if (apply_filters('wpc_header_css_slice', true) && function_exists('wpc_header_css_slice')
                                    && strpos($output, 'wpc-header-css-slice') === false) {
                                    $headerTokens = self::wpc_header_markup_tokens($document);
                                    $headerSliceMobile = (string) wpc_header_css_slice($usedCssMobilePath, $headerTokens);
                                    $headerSliceDesktop = (string) wpc_header_css_slice($usedCssDesktopPath, $headerTokens);
                                    $headerSliceCss  = ($headerSliceMobile !== '' ? wpc_css_wrap($headerSliceMobile, '(max-width: 767.98px)') : '')
                                        . ($headerSliceDesktop !== '' ? wpc_css_wrap($headerSliceDesktop, '(min-width: 768px)') : '');
                                    if ($headerSliceCss !== '') {
                                        $output .= "\r\n" . '<style id="wpc-header-css-slice">' . $headerSliceCss . '</style>';
                                    }
                                }
                            } else {
                                $emitUsedCssLink($usedCssPath, 'all', '');
                                if (apply_filters('wpc_header_css_slice', true) && function_exists('wpc_header_css_slice')
                                    && strpos($output, 'wpc-header-css-slice') === false && !empty($usedCssPath)) {
                                    $headerSliceCss = wpc_header_css_slice($usedCssPath, self::wpc_header_markup_tokens($document));
                                    if ($headerSliceCss !== '') {
                                        $output .= "\r\n" . '<style id="wpc-header-css-slice">' . $headerSliceCss . '</style>';
                                    }
                                }
                            }

                            if (strpos($output, 'data-wpc-rest') !== false && strpos($output, 'wpc-ucss-boot') === false) {
                                $output .= "\r\n" . self::wpc_ucss_boot_js();
                            }

                        }
                    }

                    $minimalMobileCss = $this->isMobile()
                        && !empty(self::$settings['minimal-mobile-css']) && self::$settings['minimal-mobile-css'] == '1'
                        && apply_filters('wpc_minimal_mobile_css', true);

                    $fontPreloadFileText = trim((string) @file_get_contents(dirname($criticalCSSExists['desktop']) . '/font-preload.txt'));
                    $fontPreloadFamilies = [];
                    if ($fontPreloadFileText !== '') {
                        $fontPreloadStored = [];
                        foreach (preg_split('/\r?\n/', $fontPreloadFileText) as $fontPreloadLine) {
                            $fontPreloadParts = explode("\t", (string) $fontPreloadLine, 2);
                            $fontPreloadStoredUrl = trim($fontPreloadParts[0]);
                            if ((!self::cdn_on() || self::zone_crit_urls_off()) && function_exists('wpc_unzone_url')) {
                                $fontPreloadStoredUrl = (string) wpc_unzone_url($fontPreloadStoredUrl);
                            }
                            $fontPreloadStored[] = $fontPreloadStoredUrl;
                            if (isset($fontPreloadParts[1]) && trim($fontPreloadParts[1]) !== '') {
                                $fontPreloadFamilies[$fontPreloadStoredUrl] = trim($fontPreloadParts[1]);
                            }
                        }
                        $fontPreloadFileText = implode("\n", $fontPreloadStored);
                    }

                    $coveringSubsets = '';
                    if (apply_filters('wpc_subset_covers_preloads', true)) {
                        $coveringSubsets = (string) @file_get_contents(dirname($criticalCSSExists['desktop']) . '/font-subsets.css');
                        if (strlen($coveringSubsets) < 1024 || stripos($coveringSubsets, 'data:font') === false) {
                            $coveringSubsets = '';
                        }

                        if ($coveringSubsets === '') {
                            $subsetsSeenAt = (int) get_option('wpc_subsets_seen', 0);
                            if ($subsetsSeenAt && (time() - $subsetsSeenAt) < 7 * DAY_IN_SECONDS) {
                                $coveringSubsets = 'sticky';
                            }
                        }
                    }
                    if (!$minimalMobileCss
                        && $coveringSubsets === ''
                        && $fontPreloadFileText !== ''
                        && strpos($output, 'wpc-dominant-font-preload') === false) {
                        $fontPreloadCount = 0;
                        $fontPreloadMax = max(0, (int) apply_filters('wpc_font_preload_max', function_exists('wpc_lever_num') ? wpc_lever_num('font_preload_max', 3, 1, 12) : 3));
                        $fontPreloadUrls = [];
                        $fontPreloadCritCss = (string) $criticalCSSContent_Mobile . (string) $criticalCSSContent_Desktop;
                        foreach (array_slice(preg_split('/\r?\n/', $fontPreloadFileText), 0, $fontPreloadMax) as $fontPreloadUrl) {
                            $fontPreloadUrl = trim((string) $fontPreloadUrl);
                            if ($fontPreloadUrl === ''
                                || substr((string) parse_url($fontPreloadUrl, PHP_URL_PATH), -6) !== '.woff2'

                                || preg_match('/icon|awesome|fa[- 0-9]|material|dashicon|glyphicon|icomoon|ionicon|fontello|themify|elegant|feather/i', $fontPreloadUrl)
                                || !self::wpc_lcp_bg_url_allowed($fontPreloadUrl)) {
                                continue;
                            }

                            $fontPreloadStoredFamily = isset($fontPreloadFamilies[$fontPreloadUrl]) ? $fontPreloadFamilies[$fontPreloadUrl] : '';
                            $fontPreloadBasename = strtolower((string) basename((string) parse_url($fontPreloadUrl, PHP_URL_PATH)));
                            if ($fontPreloadBasename !== ''
                                && preg_match('#url\(\s*(["\']?)(https?://[^"\')]*?/' . preg_quote($fontPreloadBasename, '#') . ')\1?\s*\)#i', $fontPreloadCritCss, $critFontUrlMatch)) {
                                $fontPreloadUrl = $critFontUrlMatch[2];
                            }
                            $fontPreloadCount++;
                            $fontPreloadUrls[] = esc_url($fontPreloadUrl);
                            if ($fontPreloadStoredFamily !== '') {
                                $fontPreloadFamilies[esc_url($fontPreloadUrl)] = $fontPreloadStoredFamily;
                            }
                        }

                        if ($fontPreloadCount < $fontPreloadMax && apply_filters('wpc_crit_face_preload', true)
                            && preg_match_all('/@font-face\s*\{[^}]*\}/is', $fontPreloadCritCss, $critFaceMatches)) {
                            $critFaceUrlsSeen = [];

                            $atfFontFamilies = [];
                            if (!empty($criticalCSSExists['desktop'])) {
                                $delayManifest = json_decode((string) @file_get_contents(dirname($criticalCSSExists['desktop']) . '/delay.json'), true);
                                $atfGlyphs = (is_array($delayManifest) && isset($delayManifest['atf_glyphs']) && is_array($delayManifest['atf_glyphs'])) ? $delayManifest['atf_glyphs'] : [];
                                if (!$atfGlyphs && is_array($delayManifest)) {
                                    foreach ($delayManifest as $delayManifestEntry) {
                                        if (is_array($delayManifestEntry) && isset($delayManifestEntry['atf_glyphs']) && is_array($delayManifestEntry['atf_glyphs']) && $delayManifestEntry['atf_glyphs']) {
                                            $atfGlyphs = $delayManifestEntry['atf_glyphs'];
                                            break;
                                        }
                                    }
                                }
                                foreach (array_keys((array) $atfGlyphs) as $atfGlyphKey) {
                                    $atfFontFamilies[strtolower(trim((string) strtok((string) $atfGlyphKey, '|')))] = 1;
                                }
                            }
                            foreach ($critFaceMatches[0] as $critFaceBlock) {
                                if ($fontPreloadCount >= $fontPreloadMax) {
                                    break;
                                }
                                if (preg_match('/font-style\s*:\s*(italic|oblique)/i', $critFaceBlock)
                                    || !preg_match('/font-weight\s*:\s*(400|700|normal|bold)\b/i', $critFaceBlock)
                                    || !self::wpc_face_range_latin($critFaceBlock)
                                    || !preg_match('#url\(\s*(["\']?)(https?://[^"\')]+\.woff2)\1?\s*\)#i', $critFaceBlock, $critFaceUrlMatch)) {
                                    continue;
                                }
                                if ($atfFontFamilies
                                    && preg_match('/font-family\s*:\s*["\']?([^;"\'}]+)/i', $critFaceBlock, $critFaceFamilyMatch)
                                    && !isset($atfFontFamilies[strtolower(trim((string) $critFaceFamilyMatch[1]))])) {
                                    continue;
                                }
                                $critFaceUrl = $critFaceUrlMatch[2];
                                if (isset($critFaceUrlsSeen[$critFaceUrl]) || stripos($critFaceUrl, 'fonts.gstatic') !== false
                                    || preg_match('/icon|awesome|fa[- 0-9]|material|dashicon|glyphicon|icomoon|themify|elegant|feather/i', $critFaceUrl)
                                    || !self::wpc_lcp_bg_url_allowed($critFaceUrl)
                                    || stripos($output, esc_url($critFaceUrl)) !== false) {
                                    continue;
                                }
                                $critFaceUrlsSeen[$critFaceUrl] = 1;
                                $fontPreloadCount++;
                                $fontPreloadUrls[] = esc_url($critFaceUrl);
                                if (preg_match('/font-family\s*:\s*["\']?([^;"\'}]+)/i', $critFaceBlock, $critFaceNamed) && trim($critFaceNamed[1]) !== '') {
                                    $fontPreloadFamilies[esc_url($critFaceUrl)] = trim($critFaceNamed[1]);
                                }
                            }
                        }

                        $fontPreloadEntries = [];
                        foreach ($fontPreloadUrls as $fontPreloadOne) {
                            $fontPreloadEntries[] = [$fontPreloadOne, 'font/woff2', $fontPreloadFamilies[$fontPreloadOne] ?? ''];
                        }
                        $fontPreloadUrls = array_values($fontPreloadEntries);

                        if (!empty($fontPreloadUrls) && function_exists('wpc_font_preload_postpaint_tag')) {
                            $fontPreloadTag = wpc_font_preload_postpaint_tag($fontPreloadUrls, 'wpc-dominant-font-preload');
                            if ($fontPreloadTag !== '') {
                                $output .= "\r\n" . $fontPreloadTag;
                            }
                        }
                    }

                    $atfBackgroundCritCss = $this->isMobile() ? (string) $criticalCSSContent_Mobile : (string) $criticalCSSContent_Desktop;
                    if ($atfBackgroundCritCss === '' || self::wpc_combined_crit_on()) {
                        $atfBackgroundCritCss .= (string) $criticalCSSContent_Mobile . (string) $criticalCSSContent_Desktop;
                    }
                    $atfBackgroundStandDown = false;
                    if (wps_ic_atf_observation::heroFold()) {
                        foreach (self::wpc_combined_crit_on() ? ['mobile', 'desktop'] : [$this->isMobile() ? 'mobile' : 'desktop'] as $atfBackgroundDevice) {
                            if (wps_ic_atf_observation::lcpHeld($atfBackgroundDevice) || wps_ic_atf_observation::lcpUnknown($atfBackgroundDevice)) {
                                $atfBackgroundStandDown = true;
                            }
                        }
                    }
                    if (apply_filters('wpc_atf_bg_preload', true)
                        && !$atfBackgroundStandDown
                        && !$imagePreloads->hasOrigin(['atf-bg'])
                        && $atfBackgroundCritCss !== ''
                        && preg_match('/(?:elementor-element-|brxe-|et_pb_|fusion-|#)[A-Za-z0-9_-]{4,}[^{}]{0,200}\{[^{}]*?background-image\s*:\s*url\(\s*["\']?([^"\')]+\.(?:avif|webp|jpe?g|png|svg))(?:\?[^"\')]*)?["\']?\s*\)[^{}]*\}/i', $atfBackgroundCritCss, $atfBackgroundRuleMatch)) {
                        $atfBackgroundUrl = html_entity_decode((string) $atfBackgroundRuleMatch[1], ENT_QUOTES);
                        $atfBackgroundAvif = '';
                        if (preg_match('/image-set\(\s*url\(\s*["\']?([^"\')]+\.avif)(?:\?[^"\')]*)?["\']?\s*\)/i', (string) $atfBackgroundRuleMatch[0], $atfBackgroundAvifMatch)) {
                            $atfBackgroundAvif = html_entity_decode((string) $atfBackgroundAvifMatch[1], ENT_QUOTES);
                        }
                        if (self::wpc_lcp_bg_url_allowed($atfBackgroundUrl)
                            && stripos($output, esc_url($atfBackgroundUrl)) === false) {
                            $imagePreloads->add('wpc-atf-bg-preload', esc_url($atfBackgroundUrl), 'both', 'atf-bg', 0, [
                                'slot'        => wps_ic_image_preload_set::SLOT_ATF_BG,
                                'kind'        => wps_ic_image_preload_set::KIND_BACKGROUND,
                                'imagesrcset' => ($atfBackgroundAvif !== '' && self::wpc_lcp_bg_url_allowed($atfBackgroundAvif)) ? esc_url($atfBackgroundAvif) : '',
                            ]);
                        }
                    }

                    if (self::wpc_combined_crit_on()) {
                        $output .= self::wpc_font_metric_overrides($criticalCSSContent_Mobile, $html);
                        $output .= self::wpc_font_metric_overrides($criticalCSSContent_Desktop, $html);
                    } elseif ($this->isMobile()) {
                        $output .= self::wpc_font_metric_overrides($criticalCSSContent_Mobile, $html);
                    } else {
                        $output .= self::wpc_font_metric_overrides($criticalCSSContent_Desktop, $html);
                    }

                    if (function_exists('wpc_perf_debug_is_allowed') && wpc_perf_debug_is_allowed()) {
                        $wpc_dbg_blob = ($wpc_dev_key === 'mobile') ? $criticalCSSContent_Mobile : $criticalCSSContent_Desktop;
                        $wpc_dbg_ad   = self::wpc_lcp_autoderive_bg($html, (string) $wpc_dbg_blob);
                        $wpc_dbg_sf   = dirname($criticalCSSExists['desktop']) . '/font-subsets.css';
                        $output .= "\r\n<!-- WPC-PERF-DEBUG dev=" . $wpc_dev_key
                            . " | census_lcp_json=" . (is_array($measuredLcpByDevice) ? 'present' : 'absent')
                            . " | census_dev_el=" . (is_array($wpc_el) ? (($wpc_el['type'] ?? '?') . ':' . substr((string) ($wpc_el['url'] ?? ''), -46)) : 'null')
                            . " | pin_pre_url=" . (($wpc_pre_url ?? '') !== '' ? 'EMITTED:' . substr((string) $wpc_pre_url, -46) : 'EMPTY(no pin)')
                            . " | autoderive=" . (is_array($wpc_dbg_ad) ? 'HERO:' . substr((string) $wpc_dbg_ad['url'], -46) : 'NULL(no hero found)')
                            . " | font_subsets_file=" . (@is_readable($wpc_dbg_sf) ? filesize($wpc_dbg_sf) . 'B' : 'ABSENT')
                            . " | crit_has_subset_base64=" . (strpos((string) $criticalCSSContent_Desktop, 'data:font/woff2;base64') !== false ? 'YES' : 'NO')
                            . " | a3_metric_override=" . (strpos((string) $criticalCSSContent_Desktop, 'size-adjust') !== false || strpos((string) $output, 'size-adjust') !== false ? 'present' : 'absent')
                            . " | used_css_setting=" . ((!empty(self::$settings['used-css']) && self::$settings['used-css'] == '1') ? 'ON' : 'off')
                            . " | tpl_key=" . substr(trim((string) @file_get_contents(dirname($criticalCSSExists['desktop']) . '/tpl.txt')), 0, 24)
                            . " | used_css_artifact=" . ((function_exists('wpc_used_css_path') && ($wpc_dbg_tk = trim((string) @file_get_contents(dirname($criticalCSSExists['desktop']) . '/tpl.txt'))) !== '' && ($wpc_dbg_up = wpc_used_css_path($wpc_dbg_tk)) !== '' && @is_readable($wpc_dbg_up)) ? filesize($wpc_dbg_up) . 'B' : 'ABSENT')
                            . " | crit_mtime_age=" . (($wpc_dbg_mt = (int) @filemtime($criticalCSSExists['desktop'])) ? (time() - $wpc_dbg_mt) . 's' : '?')
                            . " -->";
                    }

                    if (($this->isMobile() || self::wpc_combined_crit_on()) && !empty($criticalCSSContent_Mobile) && $minimalMobileCss) {
                        $criticalCSSContent_Mobile = self::wpc_strip_covered_fullface($criticalCSSContent_Mobile);
                    }

                    if (!empty($criticalCSSContent_Mobile)) {
                        $criticalCSSContent_Mobile = self::wpc_align_crit_urls_to_zone($criticalCSSContent_Mobile);
                    }
                    if (!empty($criticalCSSContent_Desktop)) {
                        $criticalCSSContent_Desktop = self::wpc_align_crit_urls_to_zone($criticalCSSContent_Desktop);
                    }

                    $lateFaces = '';
                    $facesCovered = self::wpc_faces_covered(
                        $output,
                        $html,
                        (string) $criticalCSSContent_Desktop . (string) $criticalCSSContent_Mobile,
                        $fontFaces
                    );
                    if (!$facesCovered && function_exists('wpc_cache_first_log')
                        && !get_transient('wpc_lf_nocov_log')) {
                        set_transient('wpc_lf_nocov_log', 1, 3600);
                        wpc_cache_first_log('late-faces-no-coverage', '', '', ['sub186' => $coveringSubsets]);
                    }
                    if ($facesCovered && apply_filters('wpc_late_faces', true)) {
                        if (!empty($criticalCSSContent_Mobile)) {
                            $criticalCSSContent_Mobile = self::wpc_demote_url_faces($criticalCSSContent_Mobile, $lateFaces, $output);
                        }
                        if (!empty($criticalCSSContent_Desktop)) {
                            $criticalCSSContent_Desktop = self::wpc_demote_url_faces($criticalCSSContent_Desktop, $lateFaces, $output);
                        }

                        if ($lateFaces !== '' && class_exists('wps_cdn_rewrite')
                            && method_exists('wps_cdn_rewrite', 'wpc_font_remote_ranges')) {
                            $remoteFontRanges = wps_cdn_rewrite::wpc_font_remote_ranges();

                            $subsetFontFamilies = (class_exists('wps_cdn_rewrite')
                                && method_exists('wps_cdn_rewrite', 'wpc_font_subset_families'))
                                ? wps_cdn_rewrite::wpc_font_subset_families() : [];
                            if (!empty($remoteFontRanges)) {
                                $lateFaces = (string) preg_replace_callback('/@font-face\s*\{[^}]*\}/is', function ($fm) use ($subsetFontFamilies) {
                                    $blk = $fm[0];
                                    if (stripos($blk, 'data:') !== false) { return $blk; }
                                    if (!preg_match('/font-family\s*:\s*["\']?([^"\';}]+)/i', $blk, $fa)) { return $blk; }
                                    $familyName = strtolower(trim($fa[1], " \t\"'"));
                                    $rangeGate = wps_cdn_rewrite::font_face_range_gate($familyName, $blk);
                                    if ($rangeGate === null) { return $blk; }

                                    if (function_exists('wpc_css_is_icon_font') && wpc_css_is_icon_font($familyName)) {
                                        if (function_exists('wpc_cache_first_log')) {
                                            wpc_cache_first_log('font-gate-iconfont', '', '', [
                                                'family' => substr($familyName, 0, 28), 'src' => 'crit-artifact',
                                            ]);
                                        }
                                        $blk = (string) preg_replace('/\s*;?\s*unicode-range\s*:\s*[^;}]+;?/i', '', $blk);
                                        return (string) preg_replace('/;\s*\}/', '}', $blk);
                                    }

                                    if (empty($subsetFontFamilies[$familyName])) {
                                        if (function_exists('wpc_cache_first_log')) {
                                            wpc_cache_first_log('font-gate-unpaired', '', '', [
                                                'family'   => substr($familyName, 0, 28), 'src' => 'crit-artifact',
                                                'stripped' => preg_match('/unicode-range\s*:/i', $blk) ? 1 : 0,
                                            ]);
                                        }

                                        $blk = (string) preg_replace('/\s*;?\s*unicode-range\s*:\s*[^;}]+;?/i', '', $blk);
                                        return (string) preg_replace('/;\s*\}/', '}', $blk);
                                    }

                                    if ($rangeGate['weight'] !== null) {
                                        $blk = (string) preg_replace('/\}\s*$/', ';font-weight:' . $rangeGate['weight'] . '}', $blk, 1);
                                    }
                                    $want = 'unicode-range:' . $rangeGate['range'];
                                    if (preg_match('/unicode-range\s*:\s*[^;}]+/i', $blk)) {
                                        return (string) preg_replace('/unicode-range\s*:\s*[^;}]+/i', $want, $blk, 1);
                                    }
                                    return (string) preg_replace('/\}\s*$/', ';' . $want . '}', $blk, 1);
                                }, $lateFaces);
                            }
                        }
                    }

                    if ($combinedCrit !== '') {
                        $combinedCrit = self::wpc_prune_duplicate_css_rules($combinedCrit);
                        $combinedCrit = self::wpc_align_crit_urls_to_zone($combinedCrit);
                        if (self::wpc_faces_covered($output, $html, $combinedCrit, $fontFaces)
                            && apply_filters('wpc_late_faces', true)) {
                            $combinedCrit = self::wpc_demote_url_faces($combinedCrit, $lateFaces, $output);
                        }
                        $googleFontFaces = '';
                        if (!self::wpc_fonts_lane_should_yield(['mobile', 'desktop'])) {
                            $googleFontFaces = $this->maybeInlineGoogleFontFaces($html, $combinedCrit);

                            if ($googleFontFaces !== '') {
                                $googleFontFaces = preg_replace('#</?style[^>]*>#i', '', $googleFontFaces);
                            }
                            if ($googleFontFaces !== '') {
                                $googleFontFaces = $this->filterCriticalFontFaces($googleFontFaces);
                            }
                            if ($googleFontFaces !== '' && apply_filters('wpc_gfaces_latin_only', self::wpc_gfaces_latin_default())) {
                                $googleFontFaces = self::wpc_gfaces_prune_ranges($googleFontFaces);
                            }
                            if ($googleFontFaces !== ''
                                && self::wpc_faces_covered($output, $html, $combinedCrit, $fontFaces)
                                && apply_filters('wpc_late_faces', true)) {
                                $googleFontFaces = self::wpc_demote_url_faces($googleFontFaces, $lateFaces, $output . $combinedCrit);
                            }
                        }
                        $combinedCritPayload = self::wpc_note_conceal_guard($googleFontFaces . $combinedCrit);
                        if (stripos($combinedCritPayload, '</style') !== false) {
                            $combinedCritPayload = preg_replace('#</?style[^>]*>#i', '', $combinedCritPayload);
                            if (function_exists('wpc_cache_first_log') && !get_transient('wpc_cmb_nest_log')) {
                                set_transient('wpc_cmb_nest_log', 1, 3600);
                                wpc_cache_first_log('cmb-nested-style-stripped', '', '', []);
                            }
                        }
                        $imagePreloads->inlinedBackground(array_keys(array_filter($lcpBgInlinedCombined)));
                        $output .= "\r\n" . self::wpc_build_crit_style_tag('id="wpc-critical-css" class="wpc-critical-css-combined" data-wpc-cmb="1"' . self::wpc_lcp_bg_inline_attr($lcpBgInlinedCombined), $combinedCritPayload);
                    } elseif (self::wpc_combined_crit_on()
                        && !empty($criticalCSSContent_Mobile) && !empty($criticalCSSContent_Desktop)
                        && self::wpc_combined_both_blobs_required()) {

                        $wpc_mb = self::wpc_note_conceal_guard($criticalCSSContent_Mobile);
                        $wpc_db = self::wpc_note_conceal_guard($criticalCSSContent_Desktop);
                        $imagePreloads->inlinedBackground(array_keys(array_filter($lcpBgInlinedBlob)));
                        $output .= "\r\n" . self::wpc_build_crit_style_tag('id="wpc-critical-css" class="wpc-critical-css-combined"' . self::wpc_lcp_bg_inline_attr($lcpBgInlinedBlob),
                            wpc_css_wrap($wpc_mb, '(max-width: 767.98px)') . wpc_css_wrap($wpc_db, '(min-width: 768px)'));
                    } elseif ($this->isMobile() && !empty($criticalCSSContent_Mobile)) {
                        $imagePreloads->inlinedBackground(array_keys(array_filter(['mobile' => $lcpBgInlinedBlob['mobile']])));
                        $output .= "\r\n" . self::wpc_build_crit_style_tag('id="wpc-critical-css" class="wpc-critical-css-mobile"' . self::wpc_lcp_bg_inline_attr(['mobile' => $lcpBgInlinedBlob['mobile']]), self::wpc_note_conceal_guard($criticalCSSContent_Mobile));
                    } elseif (!$this->isMobile() && !empty($criticalCSSContent_Desktop)) {
                        $imagePreloads->inlinedBackground(array_keys(array_filter(['desktop' => $lcpBgInlinedBlob['desktop']])));
                        $output .= "\r\n" . self::wpc_build_crit_style_tag('id="wpc-critical-css" class="wpc-critical-css-desktop"' . self::wpc_lcp_bg_inline_attr(['desktop' => $lcpBgInlinedBlob['desktop']]), self::wpc_note_conceal_guard($criticalCSSContent_Desktop));
                    }

                    $critGuards = [];
                    if (self::$concealGuardNeedsRelease && strpos($output, 'wpc-ucss-boot') === false) {

                        $usedCssOnPage = strpos($output, 'data-wpc-rest') !== false || strpos($output, 'data-wpc-ucss=') !== false;
                        $output .= "\r\n" . self::wpc_ucss_boot_js($usedCssOnPage);
                        $critGuards['releaser'] = 1;
                    }
                    $critFile = !empty($criticalCSSExists['desktop']) ? $criticalCSSExists['desktop']
                        : (!empty($criticalCSSExists['mobile']) ? $criticalCSSExists['mobile'] : '');
                    if ($critFile !== '') {
                        $atfRevealCss = self::wpc_atf_reveal_css(dirname($critFile));
                        if ($atfRevealCss !== '') {
                            $output .= "\r\n" . '<style type="text/css" id="wpc-atf-reveal">' . $atfRevealCss . '</style>';
                        }
                    }

                    if (apply_filters('wpc_anim_reveal_belt', true)) {
                        $output .= "\r\n" . '<style id="wpc-anim-reveal">.et-waypoint.et-animated{opacity:1!important}</style>';

                        if (strpos((string) $html, 'et-waypoint') !== false) {
                            $critGuards['anim_reveal'] = 1;
                        }
                    }

                    if (function_exists('wpc_body_scope_guard_css')) {
                        $bodyScopeGuard = wpc_body_scope_guard_css(
                            (string) $criticalCSSContent_Desktop . (string) $criticalCSSContent_Mobile,
                            (strpos($output, 'wpc-used-css') !== false || strpos((string) $html, 'wpc-used-css') !== false),
                            (string) $html
                        );
                        $output .= $bodyScopeGuard;
                        if ($bodyScopeGuard !== '') {
                            $critGuards['body_scope'] = 1;
                        }
                    }

                    if ($critGuards !== [] && function_exists('wpc_render_belt_note')) {
                        wpc_render_belt_note('crit-tail-guards', $critGuards, true);
                    }

                    if (!empty($lateFaces)) {
                        $fontFaces->add($lateFaces, 'crit-demoted', false);
                    }

                }
            }
        }

        if (function_exists('wpc_font_carrier_record')
            && !(function_exists('is_user_logged_in') && is_user_logged_in())
            && stripos((string) $output, '@font-face') !== false) {
            wpc_font_carrier_record((string) $output);
        }

        return $output;
    }

    function filterCriticalFontFaces(string $critical): string
    {
        $blockedFonts = get_option('wps_ic_remove_fonts');
        if (empty($blockedFonts)) {
            return $critical;
        }

        $pattern = '/@font-face\s*\{.*?\}/is';

        $filteredCritical = preg_replace_callback($pattern, function ($match) use ($blockedFonts) {
            $fontFaceBlock = $match[0];

            if (!preg_match('/font-family\s*:\s*["\']?([^;"\'}]+)/i', $fontFaceBlock, $familyMatch)) {
                return $fontFaceBlock;
            }
            $familyName = strtolower(trim($familyMatch[1]));
            foreach ($blockedFonts as $blocked) {
                if ($familyName === strtolower(trim((string) $blocked))) {
                    return '';
                }
            }

            return $fontFaceBlock;
        }, $critical);
        return is_string($filteredCritical) ? $filteredCritical : $critical;
    }

    private function extractCriticalFontPreloads(string $criticalCss): string
    {
        if (empty($criticalCss)) return '';

        if (!preg_match_all('/@font-face\s*\{[^}]+\}/is', $criticalCss, $fontFaceBlocks)) {
            return '';
        }
        $fontFaceCss = implode(' ', $fontFaceBlocks[0]);

        $fontPattern = '/url\((\'|")?([^\'")\s]+\.(woff2|woff|ttf|otf|eot))\1?\)/i';
        if (!preg_match_all($fontPattern, $fontFaceCss, $matches, PREG_SET_ORDER)) {
            return '';
        }

        $familyByUrl = [];
        foreach ($fontFaceBlocks[0] as $faceBlock) {
            if (!preg_match('/font-family\s*:\s*["\']?([^"\';}]+)/i', $faceBlock, $familyMatch)) { continue; }
            if (preg_match_all($fontPattern, $faceBlock, $faceUrlMatches, PREG_SET_ORDER)) {
                foreach ($faceUrlMatches as $faceUrlMatch) { $familyByUrl[$faceUrlMatch[2]] = trim($familyMatch[1]); }
            }
        }

        foreach ($matches as $matchIndex => $matchRow) { $matches[$matchIndex][4] = $matchIndex; }
        usort($matches, function ($a, $b) {
            $order = ['woff2' => 0, 'woff' => 1, 'ttf' => 2, 'otf' => 3, 'eot' => 4];
            $rank = ($order[strtolower($a[3])] ?? 5) - ($order[strtolower($b[3])] ?? 5);
            return $rank !== 0 ? $rank : $a[4] - $b[4];
        });

        $maxPreloads = 4;
        $loadedFonts = [];
        $preloadLinks = '';

        foreach ($matches as $match) {
            if (count($loadedFonts) >= $maxPreloads) break;

            $fontUrl = $match[2];

            if (preg_match('/icon|awesome|fa[- 0-9]|material|dashicon|glyphicon|icomoon|ionicon|line.?awesome|themify|elegant|feather|simple.?line/i', $fontUrl)) {
                continue;
            }

            if (strpos($fontUrl, 'data:') === 0) continue;

            $baseUrl = strtok($fontUrl, '?');
            if (in_array($baseUrl, $loadedFonts)) continue;

            $ext = strtolower($match[3]);
            $typeMap = [
                'woff2' => 'font/woff2',
                'woff'  => 'font/woff',
                'ttf'   => 'font/ttf',
                'otf'   => 'font/otf',
                'eot'   => 'application/vnd.ms-fontobject',
            ];
            $type = $typeMap[$ext] ?? 'font/woff2';

            $preloadEntries[] = isset($familyByUrl[$fontUrl]) ? [$fontUrl, $type, $familyByUrl[$fontUrl]] : [$fontUrl, $type];
            $loadedFonts[] = $baseUrl;
        }
        self::$wpc_font_preloads_emitted = $loadedFonts;

        return (!empty($preloadEntries) && function_exists('wpc_font_preload_postpaint_tag'))
            ? wpc_font_preload_postpaint_tag($preloadEntries) . "\n"
            : '';
    }

    public static $wpc_font_preloads_emitted = [];

    public function optimizeGoogleFonts($html)
    {
        $pattern = '/<link\s+[^>]*href=["\']([^"\']*fonts\.googleapis\.com\/css[^"\']*)["\'][^>]*>/i';
        $html = preg_replace_callback($pattern, [__CLASS__, 'optimizeGoogleFontsRewrite'], $html);
        return $html;
    }

    public function optimizeGoogleFontsRewrite($html)
    {
        $html = '';
        return $html;
    }

    private static function atfFontsFromCss($criticalCss, $html = '')
    {
        $cc  = (string) $criticalCss;
        $src = $cc . (is_string($html) ? $html : '');

        $famVar = $wVar = $styleVar = [];
        if ($src !== '' && preg_match_all('/(--[\w-]+?-font-(?:family|weight|style))\s*:\s*([^;}{]+)/i', $src, $vm, PREG_SET_ORDER)) {
            foreach ($vm as $v) {
                $name = strtolower(trim($v[1]));
                $val  = trim($v[2]);
                if (substr($name, -12) === '-font-family') {
                    $fam = strtolower(trim(trim(explode(',', $val)[0]), " \t\"'"));
                    if ($fam !== '' && strpos($fam, 'var(') === false) $famVar[$name] = $fam;
                } elseif (substr($name, -12) === '-font-weight') {
                    if (preg_match('/\b(\d{3})\b/', $val, $mw)) $wVar[$name] = $mw[1];
                    elseif (stripos($val, 'normal') !== false) $wVar[$name] = '400';
                    elseif (stripos($val, 'bold') !== false) $wVar[$name] = '700';
                } else { 
                    $styleVar[$name] = (stripos($val, 'italic') !== false || stripos($val, 'oblique') !== false) ? 'italic' : 'normal';
                }
            }
        }

        $families = []; $pairs = [];
        if (preg_match_all('/\{([^{}]*)\}/s', $cc, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (!preg_match('/(?<![\w-])font-family\s*:\s*([^;]+)/i', $block, $fm)) continue;
                $ftok = strtolower(trim(trim(explode(',', $fm[1])[0]), " \t\"'"));
                if ($ftok === '') continue;
                $fam = null; $idWeightVar = null;
                if (strpos($ftok, 'var(') !== false) {
                    if (preg_match('/var\(\s*(--[\w-]+)/i', $ftok, $mv)) {
                        $vn = strtolower($mv[1]);
                        if (isset($famVar[$vn])) {
                            $fam = $famVar[$vn]; $idWeightVar = preg_replace('/-font-family$/', '-font-weight', $vn);
                        } else {

                            if (preg_match('/' . preg_quote($vn, '/') . '\s*:\s*([^;}{]+)/i', $src, $gv)) {
                                $gfam = strtolower(trim(trim(explode(',', trim($gv[1]))[0]), " \t\"'"));
                                if ($gfam !== '' && strpos($gfam, 'var(') === false
                                    && preg_match('/^[a-z][a-z0-9 _-]{1,48}$/', $gfam)) {
                                    $fam = $gfam;
                                }
                            }
                        }
                    }
                } else {
                    $fam = $ftok;
                }
                if ($fam === null) continue;
                $families[$fam] = true;
                $w = null;
                if (preg_match('/(?<![\w-])font-weight\s*:\s*([^;]+)/i', $block, $wm)) {
                    $wv = trim($wm[1]);
                    if (stripos($wv, 'var(') !== false) {
                        if (preg_match('/var\(\s*(--[\w-]+)/i', $wv, $mv2) && isset($wVar[strtolower($mv2[1])])) $w = $wVar[strtolower($mv2[1])];
                    } elseif (preg_match('/\b(\d{3})\b/', $wv, $mw3)) { $w = $mw3[1]; }
                    elseif (stripos($wv, 'bold') !== false) { $w = '700'; }
                    elseif (stripos($wv, 'normal') !== false) { $w = '400'; }
                }
                if ($w === null && $idWeightVar !== null && isset($wVar[$idWeightVar])) $w = $wVar[$idWeightVar];
                if ($w === null) $w = '400';

                $style = null;
                if (preg_match('/(?<![\w-])font-style\s*:\s*([^;]+)/i', $block, $sm)) {
                    $sv = trim($sm[1]);
                    if (stripos($sv, 'var(') !== false) {
                        if (preg_match('/var\(\s*(--[\w-]+)/i', $sv, $mv4) && isset($styleVar[strtolower($mv4[1])])) $style = $styleVar[strtolower($mv4[1])];
                    } elseif (stripos($sv, 'italic') !== false || stripos($sv, 'oblique') !== false) { $style = 'italic'; }
                    elseif (stripos($sv, 'normal') !== false) { $style = 'normal'; }
                }
                if ($style === null && $idWeightVar !== null) {
                    $idStyleVar = preg_replace('/-font-weight$/', '-font-style', $idWeightVar);
                    if (isset($styleVar[$idStyleVar])) $style = $styleVar[$idStyleVar];
                }
                if ($style === null) $style = 'normal';
                $pairs[$fam . '|' . $w . '|' . $style] = true;
            }
        }
        return [$families, $pairs];
    }

    private static function pickAtfFaces($faces, $atfFamilies, $atfPairs, $cap = 4)
    {
        $byFam = [];
        $oneFace = class_exists('wps_ic_fonts') && !wps_ic_fonts::beaconSeenRequired();
        $taken = [];
        foreach ($faces as $f) {
            if (empty($f['family']) || !isset($atfFamilies[$f['family']]) || empty($f['latin'])) continue;
            $key = $f['family'] . '|' . $f['weight'] . '|' . (isset($f['style']) ? $f['style'] : 'normal');
            if ($oneFace) {
                if (isset($taken[$key])) continue;
                $taken[$key] = true;
            }
            $bucket = isset($atfPairs[$key]) ? 'exact' : 'other';
            $byFam[$f['family']][$bucket][] = $f['raw'];
        }
        if (empty($byFam)) return [];
        $keep = [];

        foreach ($byFam as $g) {
            if (empty($g['exact'])) continue;
            foreach ($g['exact'] as $raw) { if (count($keep) >= $cap) return $keep; $keep[] = $raw; }
        }

        foreach ($byFam as $g) {
            if (count($keep) >= $cap) break;
            if (empty($g['exact']) && !empty($g['other'])) $keep[] = $g['other'][0];
        }
        return $keep;
    }

    public static function wpc_gfaces_latin_default()
    {
        $l = strtolower((string) (function_exists('get_locale') ? get_locale() : ''));
        foreach (['ru', 'uk', 'bg', 'sr', 'be', 'mk', 'kk', 'ky', 'mn', 'tg', 'el', 'vi', 'he', 'ar', 'fa', 'ur', 'ckb', 'azb', 'th', 'ka', 'hy', 'zh', 'ja', 'ko', 'hi', 'mr', 'ne', 'bn', 'ta', 'te', 'ml', 'kn', 'gu', 'pa', 'si', 'my', 'km', 'lo', 'am'] as $p) {
            if (strpos($l, $p) === 0) {
                return false;
            }
        }
        return true;
    }

    public static function wpc_face_weight_span($block)
    {
        if (!preg_match('/font-weight\s*:\s*([^;}]+)/i', $block, $m)) {
            return [400, 400];
        }
        $w = strtolower(trim($m[1]));
        $w = str_replace(['normal', 'bold'], ['400', '700'], $w);
        if (preg_match('/^(\d{1,4})\s+(\d{1,4})$/', $w, $r)) {
            return [(int) $r[1], (int) $r[2]];
        }
        return preg_match('/^(\d{1,4})$/', $w, $r) ? [(int) $r[1], (int) $r[1]] : [400, 400];
    }

    public static function wpc_face_range_latin($block)
    {
        if (!preg_match('/unicode-range\s*:\s*([^;}]+)/i', $block, $ur)) {
            return true;
        }
        $r = strtoupper($ur[1]);
        return strpos($r, 'U+0000') !== false || strpos($r, 'U+00-') !== false || strpos($r, 'U+0-') !== false;
    }

    public static function wpc_gfaces_prune_ranges($faces)
    {
        $out = preg_replace_callback('/@font-face\s*\{[^}]*\}/is', function ($m) {
            if (!preg_match('/unicode-range\s*:\s*([^;}]+)/i', $m[0], $ur)) {
                return $m[0];
            }
            $r = strtoupper($ur[1]);
            $keep = strpos($r, 'U+0000') !== false || strpos($r, 'U+00-') !== false
                || strpos($r, 'U+0-') !== false || strpos($r, 'U+0100') !== false
                || self::wpc_face_range_private_use($r);

            return $keep ? $m[0] : '';
        }, $faces);
        if (!is_string($out) || stripos($out, '@font-face') === false) {
            return $faces;
        }

        return trim($out);
    }

    private static function wpc_face_range_private_use($range)
    {
        $segments = 0;
        foreach (explode(',', $range) as $segment) {
            if (!preg_match('/U\+([0-9A-F?]+)/', trim($segment), $m)) {
                return false;
            }
            if (hexdec(str_replace('?', '0', $m[1])) < 0xE000) {
                return false;
            }
            $segments++;
        }

        return $segments > 0;
    }

    public static function wpc_face_range_set($block)
    {
        if (!preg_match('/unicode-range\s*:\s*([^;}]+)/i', (string) $block, $m)) {
            return null;
        }
        $out = [];
        foreach (explode(',', strtoupper($m[1])) as $tok) {
            $tok = trim($tok);
            if ($tok === '') {
                continue;
            }
            if (strpos($tok, 'U+') !== 0) {
                return null;
            }
            $tok = substr($tok, 2);
            if (strpos($tok, '-') !== false) {
                $p = explode('-', $tok, 2);
                if (!preg_match('/^[0-9A-F]{1,6}$/', $p[0]) || !preg_match('/^[0-9A-F]{1,6}$/', $p[1])) {
                    return null;
                }
                $lo = hexdec($p[0]);
                $hi = hexdec($p[1]);
            } elseif (strpos($tok, '?') !== false) {
                if (!preg_match('/^[0-9A-F]*\?+$/', $tok)) {
                    return null;
                }
                $lo = hexdec(str_replace('?', '0', $tok));
                $hi = hexdec(str_replace('?', 'F', $tok));
            } else {
                if (!preg_match('/^[0-9A-F]{1,6}$/', $tok)) {
                    return null;
                }
                $lo = $hi = hexdec($tok);
            }
            if ($hi < $lo) {
                return null;
            }
            $out[] = [$lo, $hi];
        }
        if (!$out) {
            return null;
        }
        sort($out);
        $merged = [array_shift($out)];
        foreach ($out as $iv) {
            $last = count($merged) - 1;
            if ($iv[0] <= $merged[$last][1] + 1) {
                if ($iv[1] > $merged[$last][1]) {
                    $merged[$last][1] = $iv[1];
                }
            } else {
                $merged[] = $iv;
            }
        }
        return $merged;
    }

    public static function wpc_range_covers($cover, $cand)
    {
        if (!is_array($cover) || !is_array($cand) || !$cover || !$cand) {
            return false;
        }
        foreach ($cand as $c) {
            $in = false;
            foreach ($cover as $v) {
                if ($v[0] <= $c[0] && $v[1] >= $c[1]) {
                    $in = true;
                    break;
                }
            }
            if (!$in) {
                return false;
            }
        }
        return true;
    }

    public static function wpc_face_first_screen_wanted($block, array $rows)
    {
        $block = (string) $block;
        if (preg_match('/unicode-range\s*:/i', $block)) {
            $set = self::wpc_face_range_set($block);
            $chars = '';
            foreach ($rows as $row) {
                $chars .= isset($row['chars']) ? (string) $row['chars'] : '';
            }
            if ($set === null || $chars === '') {
                if (!self::wpc_face_range_latin($block)) {
                    return false;
                }
            } elseif (!self::wpc_range_has_glyph($set, $chars)) {
                return false;
            }
        }
        if ($rows) {
            $span = self::wpc_face_weight_span($block);
            $italic = preg_match('/font-style\s*:\s*(?:italic|oblique)/i', $block) === 1;
            foreach ($rows as $row) {
                if ($row['weight'] >= $span[0] && $row['weight'] <= $span[1] && ($row['style'] === 'italic') === $italic) {
                    return true;
                }
            }
            return false;
        }
        return true;
    }

    public static function wpc_face_first_screen_listed($block)
    {
        if (!class_exists('wps_cdn_rewrite') || !preg_match('/font-family\s*:\s*["\']?([^;"\'}]+)/i', (string) $block, $named)) {
            return false;
        }
        $family = strtolower(trim($named[1]));
        $rows = [];
        foreach (wps_cdn_rewrite::wpc_first_screen_census() as $row) {
            if ($row['family'] === $family) {
                $rows[] = $row;
            }
        }

        return $rows !== [] && self::wpc_face_first_screen_wanted($block, $rows);
    }

    public static function wpc_range_has_glyph($set, $text)
    {
        if (!is_array($set) || !preg_match_all('/./us', (string) $text, $m)) {
            return false;
        }
        foreach (array_unique($m[0]) as $ch) {
            $o = ord($ch[0]);
            $n = strlen($ch);
            if ($n === 1) {
                $cp = $o;
            } elseif ($n === 2) {
                $cp = (($o & 0x1F) << 6) | (ord($ch[1]) & 0x3F);
            } elseif ($n === 3) {
                $cp = (($o & 0x0F) << 12) | ((ord($ch[1]) & 0x3F) << 6) | (ord($ch[2]) & 0x3F);
            } else {
                $cp = (($o & 0x07) << 18) | ((ord($ch[1]) & 0x3F) << 12) | ((ord($ch[2]) & 0x3F) << 6) | (ord($ch[3]) & 0x3F);
            }
            foreach ($set as $interval) {
                if ($cp >= $interval[0] && $cp <= $interval[1]) {
                    return true;
                }
            }
        }
        return false;
    }

    public static function wpc_face_key($block)
    {
        if (!preg_match('/font-family\s*:\s*["\']?([^;"\'}]+)/i', $block, $ff)) {
            return '';
        }
        $sp = self::wpc_face_weight_span($block);
        $s = preg_match('/font-style\s*:\s*(italic|oblique)/i', $block) ? 'i' : 'n';
        return strtolower(trim($ff[1])) . '|' . $sp[0] . '-' . $sp[1] . '|' . $s;
    }

    public static function wpc_inline_wire_lcp($html, $imagePreloads = null)
    {
        if (!is_string($html) || $html === '' || !apply_filters('wpc_wire_lcp_inline', true)
            || !defined('WPS_IC_CRITICAL') || !class_exists('wps_ic_url_key')) {
            return $html;
        }
        try {
            $urlKey = wps_ic_url_key::critRequestKey();
            if ($urlKey === '') { return $html; }
            $wf = rtrim(WPS_IC_CRITICAL, '/') . '/' . ltrim($urlKey, '/') . '/wire.json';
            if (!@is_readable($wf)) { return $html; }
            $wire = json_decode((string) @file_get_contents($wf), true);
            if (!is_array($wire) || empty($wire['wire'])) { return $html; }
            $dev = (function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile()) ? 'mobile' : 'desktop';
            $lcp = (isset($wire['wire'][$dev]['lcp']) && is_array($wire['wire'][$dev]['lcp'])) ? $wire['wire'][$dev]['lcp'] : null;
            if (!$lcp || ($lcp['verdict'] ?? '') !== 'inline-data-uri') { return $html; }  

            $url = (string) ($lcp['url'] ?? '');
            $coverWithFallback = function ($h, $why) use ($url, $dev, $urlKey, $lcp, $imagePreloads) {
                if (wps_ic_atf_observation::heroFold() && wps_ic_atf_observation::lcpHeld($dev)) {
                    $GLOBALS['wpc_lcp_hero_cover_state'] = 'held';
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('wire-lcp-cover-held', $urlKey, '', ['dev' => $dev, 'why' => $why]);
                    }
                    return $h;
                }
                if (!wps_ic_image_preload_set::combinedBackgroundAllows(wps_ic_image_preload_set::combinedBackgroundCss($h, true), $url, $dev)) {
                    $GLOBALS['wpc_lcp_hero_cover_state'] = 'none';
                    return $h;
                }
                $GLOBALS['wpc_lcp_hero_cover_state'] = 'fallback';
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('wire-lcp-cover-fallback', $urlKey, '', ['dev' => $dev, 'why' => $why]);
                }
                if ($url === '' || !preg_match('#^https?://#i', $url)) {
                    $GLOBALS['wpc_lcp_hero_cover_state'] = 'none'; 
                    return $h;
                }
                if (($imagePreloads instanceof wps_ic_image_preload_set && $imagePreloads->hasOrigin(['lcp-bg', 'lcp-bg-derived']))
                    || strpos($h, 'wpc-lcp-bg-authority') !== false) {
                    return $h; 
                }
                $coverMedia = ($dev === 'mobile') ? '(max-width: 767.98px)' : '(min-width: 768px)';
                if ($imagePreloads instanceof wps_ic_image_preload_set) {
                    $wirePreloadNamed = (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_cf_bg_named_preload'))
                        ? wps_cdn_rewrite::wpc_cf_bg_named_preload($url) : [];
                    $imagePreloads->add('wpc-lcp-bg-preload-wire', esc_url(!empty($wirePreloadNamed['href']) ? $wirePreloadNamed['href'] : $url), $dev, 'wire-fallback',
                        wps_ic_image_preload_set::RANK_WIRE_FALLBACK, ['kind' => wps_ic_image_preload_set::KIND_BACKGROUND, 'paints' => ['wpc-lcp-bg-authority-wire']]
                        + (!empty($wirePreloadNamed['href']) ? ['type' => $wirePreloadNamed['type']] : []));
                }
                $authorityStyle = '';

                $lcpSelector = wps_ic_atf_observation::paintSelector($dev);
                if ($lcpSelector !== '' && (strlen($lcpSelector) > 240
                    || !preg_match('/^[A-Za-z0-9 _\-#.\[\]="\':,>+~()]+$/', $lcpSelector))) {
                    $lcpSelector = '';
                }
                if ($lcpSelector !== '' && apply_filters('wpc_lcp_bg_authority', true)) {
                    $pinDeclaration = self::wpc_bg_pin_declaration($lcpSelector, $url, $h);
                    if ($pinDeclaration !== '') {
                        $authorityStyle = '<style id="wpc-lcp-bg-authority-wire">@media ' . $coverMedia . '{' . $lcpSelector
                            . '{' . $pinDeclaration . '}}</style>';
                    }
                }
                if ($authorityStyle === '') {
                    return $h;
                }
                $headClose = strripos($h, '</head>');
                return ($headClose !== false)
                    ? substr($h, 0, $headClose) . $authorityStyle . substr($h, $headClose)
                    : $h . $authorityStyle;
            };
            if (strtolower((string) ($lcp['asset_type'] ?? '')) !== 'svg') { return $coverWithFallback($html, 'not-svg'); }  
            if ($url === '' || !preg_match('#(/wp-content/uploads/[^"\'()\s<>?]+\.svg)#i', $url, $mm)) { return $coverWithFallback($html, 'no-uploads-url'); }
            $uploadsPath = $mm[1];
            $local = (defined('WP_CONTENT_DIR') ? rtrim(WP_CONTENT_DIR, '/') : '') . substr($uploadsPath, strlen('/wp-content'));
            if (!@is_readable($local)) { return $coverWithFallback($html, 'local-unreadable'); }
            $bytes = (int) @filesize($local);
            if ($bytes <= 0 || $bytes > (int) apply_filters('wpc_wire_lcp_max_bytes', 12288)) { return $coverWithFallback($html, 'size'); }  
            $svg = (string) @file_get_contents($local);
            if ($svg === '' || stripos($svg, '<svg') === false || stripos($svg, '</script') !== false) { return $coverWithFallback($html, 'svg-invalid'); }
            $dataUri = 'data:image/svg+xml;base64,' . base64_encode($svg);  
            $count = 0;

            $html = preg_replace('#url\(\s*([\'"]?)[^"\'()\s]*' . preg_quote($uploadsPath, '#') . '(?:\?[^"\'()\s]*)?\1\s*\)#i',
                'url(' . $dataUri . ')', $html, -1, $c1); $count += (int) $c1;
            if (strtolower((string) ($lcp['vehicle'] ?? '')) === 'img') {
                $html = preg_replace('#(\bsrc=)([\'"])[^"\']*' . preg_quote($uploadsPath, '#') . '(?:\?[^"\']*)?\2#i',
                    '$1$2' . $dataUri . '$2', $html, -1, $c2); $count += (int) $c2;
            }
            if ($count === 0) { return $coverWithFallback($html, 'not-on-page'); }  
            $GLOBALS['wpc_lcp_hero_cover_state'] = 'inline';
            if (($lcp['preload_action'] ?? '') === 'remove') {

                if ($imagePreloads instanceof wps_ic_image_preload_set) {
                    $imagePreloads->dropKey(wps_ic_image_preload_set::imageKey($uploadsPath), 'inlined-svg');
                }
                $html = preg_replace('#<link\b(?=[^>]*\brel=(["\'])preload\1)[^>]*' . preg_quote($uploadsPath, '#') . '[^>]*>#i', '', $html);
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('wire-lcp-inlined', $urlKey, '', ['dev' => $dev, 'bytes' => $bytes, 'n' => $count]);
            }
            return $html;
        } catch (\Throwable $e) {
            return $html;
        }
    }

    public static function wpc_icon_belt_tag()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('icon_guard_release') === 1
            ? '<script id="wpc-icon-belt">(function(){var g=null,r=0,t=0,w=0,n=0;function fa(){var ok=false;try{document.fonts.forEach(function(f){if(f.status===\'loaded\'&&/font.?awesome|fa-(?:brands|solid|regular|light|duotone|sharp)/i.test(f.family)){ok=true}})}catch(e){ok=true}return ok}function set(off){g=g||document.getElementById(\'wpc-icon-guard\');if(g){g.media=off?\'not all\':\'all\'}}function parked(){try{return!!document.querySelector(\'link[rel^="wpc-"],style[type$="stylesheet"]\')}catch(e){return false}}function pending(){try{var l=document.querySelectorAll(\'link[rel="stylesheet"][href]\'),i;for(i=0;i<l.length;i++){if(l[i].media!==\'not all\'&&l[i].media!==\'print\'&&!l[i].sheet){return true}}}catch(e){}return false}function settle(){if(r||!fa()||parked()){return}if(pending()&&t++<8){return}r=1;clearInterval(w);set(true)}function arm(){if(!w&&!r){w=setInterval(function(){if(++n>1200){clearInterval(w)}else{settle()}},500)}}function check(){if(r){return}set(!fa());if(fa()){settle();arm()}}if(document.fonts&&document.fonts.ready&&document.fonts.forEach){document.fonts.ready.then(function(){setTimeout(check,3500)});if(document.fonts.addEventListener){document.fonts.addEventListener(\'loadingdone\',function(){if(r){return}if(fa()){set(false);settle();arm()}})}}})();</script>'
            : '<script id="wpc-icon-belt">(function(){var g=null;function fa(){var ok=false;try{document.fonts.forEach(function(f){if(f.status===\'loaded\'&&/font.?awesome|fa-(?:brands|solid|regular|light|duotone|sharp)/i.test(f.family)){ok=true}})}catch(e){ok=true}return ok}function set(off){g=g||document.getElementById(\'wpc-icon-guard\');if(g){g.media=off?\'not all\':\'all\'}}function check(){set(!fa())}if(document.fonts&&document.fonts.ready&&document.fonts.forEach){document.fonts.ready.then(function(){setTimeout(check,3500)});if(document.fonts.addEventListener){document.fonts.addEventListener(\'loadingdone\',function(){if(fa()){set(false)}})}}})();</script>';
    }

    public static function wpc_header_markup_tokens($html)
    {
        try {
            if (!is_string($html)
                || !preg_match('/<(?:header\b|div[^>]*elementor-location-header)[^>]*>.{0,20000}?(?:<\/header>|<main\b|<div[^>]*data-elementor-type="wp-page")/is', $html, $headerMatch)) {
                return [];
            }
            $region = $headerMatch[0];
            $tokens = [];
            if (preg_match_all('/elementor-element-([a-f0-9]{6,8})/i', $region, $elementorIdMatches)) {
                foreach (array_unique($elementorIdMatches[1]) as $t) {
                    $tokens[] = 'elementor-element-' . $t;
                }
            }
            $idStart = function_exists('wpc_css_slice_page_sheets_on') && wpc_css_slice_page_sheets_on() ? 'A-Za-z_' : 'A-Za-z';
            if (preg_match_all('/\bid="([' . $idStart . '][\w-]{3,40})"/', $region, $idMatches)) {
                foreach (array_unique($idMatches[1]) as $t) {
                    $tokens[] = '#' . $t;
                }
            }

            if (preg_match_all('/\b(wp-block-[a-z][a-z0-9-]{2,40}|is-layout-[a-z-]{2,24}|items-justified-[a-z]{2,12}|has-global-padding|wp-container-[\w-]{2,40}|is-responsive)\b/', $region, $blockClassMatches)) {
                foreach (array_unique($blockClassMatches[1]) as $t) {
                    $tokens[] = $t;
                }
            }
            return array_slice(array_values(array_unique($tokens)), 0, 40);
        } catch (\Throwable $e) {
            return [];
        }
    }

    private static function wpc_tag_attribute_map($tag)
    {
        $map = [];
        if (preg_match_all('/\s([^\s"\'<>\/=]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/', (string) $tag, $found, PREG_SET_ORDER)) {
            foreach ($found as $attribute) {
                $name = strtolower($attribute[1]);
                if (!isset($map[$name])) {
                    $value = '';
                    foreach ([2, 3, 4] as $group) {
                        if (isset($attribute[$group]) && $attribute[$group] !== '') {
                            $value = $attribute[$group];
                            break;
                        }
                    }
                    $map[$name] = html_entity_decode($value, ENT_QUOTES);
                }
            }
        }
        return $map;
    }

    public static function wpc_page_sheets_header_slice($html)
    {
        $css = '';
        foreach (self::wpc_page_sheets_header_slices($html) as $group) {
            $css .= $group['css'];
        }
        return $css;
    }

    private static function wpc_page_sheet_kind($isLink, array $attributes)
    {
        $parkedAs = $isLink ? (isset($attributes['rel']) ? $attributes['rel'] : '') : (isset($attributes['type']) ? $attributes['type'] : '');
        if (preg_match('/^wpc-(?:mobile-|late-)?stylesheet$/i', trim($parkedAs))) {
            return 'parked';
        }
        if (preg_match('/^(?:print|not all)$/i', trim(isset($attributes['media']) ? $attributes['media'] : '')) || stripos(trim(isset($attributes['id']) ? $attributes['id'] : ''), 'wpc-') === 0) {
            return '';
        }
        foreach (array_keys($attributes) as $name) {
            if (strncmp($name, 'data-wpc', 8) === 0) {
                return '';
            }
        }
        if ($isLink) {
            $rel = preg_split('/\s+/', strtolower(trim(isset($attributes['rel']) ? $attributes['rel'] : '')));
            return in_array('stylesheet', $rel, true) && !in_array('alternate', $rel, true) && trim(isset($attributes['href']) ? $attributes['href'] : '') !== '' ? 'live' : '';
        }
        $type = strtolower(trim(isset($attributes['type']) ? $attributes['type'] : ''));
        return ($type === '' || $type === 'text/css') ? 'live' : '';
    }

    public static function wpc_page_sheets_header_slices($html, $document = null)
    {
        try {
            if (!is_string($html) || !function_exists('wpc_css_slice_page_sheets_on') || !wpc_css_slice_page_sheets_on()
                || !function_exists('wpc_header_css_slice_groups') || !class_exists('wps_ic_js_delay_v3')
                || !apply_filters('wpc_header_css_slice', true)
                || preg_match('/<link\b[^>]*\sdata-wpc-ucss(?:-rest)?\s*=/i', $html)
                || preg_match('/<style\b[^>]*\bid\s*=\s*(["\'])wpc-header-css-slice\1/i', $html)) {
                return [];
            }
            $inert = preg_replace_callback('/<!--.*?-->|<script\b[^>]*>.*?<\/script>|<noscript\b[^>]*>.*?<\/noscript>|<template\b[^>]*>.*?<\/template>/is', function ($found) {
                return str_repeat(' ', strlen($found[0]));
            }, $html);
            $inert = is_string($inert) ? $inert : $html;
            if (!preg_match_all('~<link\b' . WPC_CSS_TAG_ATTRIBUTES . '>|<style\b' . WPC_CSS_TAG_ATTRIBUTES . '>.*?</style>~is', $inert, $tags, PREG_OFFSET_CAPTURE)) {
                return [];
            }
            $optOutParents = wpc_css_opt_out_parents($inert);
            $sheets = [];
            $live = [];
            $why = '';
            $bytes = 0;
            foreach ($tags[0] as $found) {
                $offset = $found[1];
                $tag = substr($html, $offset, strlen($found[0]));
                $isLink = strncasecmp($tag, '<link', 5) === 0;
                $attributes = wpc_css_tag_attributes($tag);
                $kind = self::wpc_page_sheet_kind($isLink, $attributes);
                if ($kind === 'parked' && wpc_css_opt_out($tag, $optOutParents)) {
                    $kind = 'live';
                }
                if ($kind === 'live') {
                    $live[] = $offset;
                }
                if ($kind !== 'parked') {
                    continue;
                }
                $media = trim(isset($attributes['media']) ? $attributes['media'] : '');
                if (strcasecmp($media, 'all') === 0) {
                    $media = '';
                }
                if (preg_match('/^(?:print|not all)$/i', $media)) {
                    continue;
                }
                if ($media !== '' && !preg_match('/^[\w\s(),:.\/<>=%-]+$/', $media)) {
                    $why = 'media';
                    break;
                }
                if ($isLink) {
                    $href = isset($attributes['href']) ? $attributes['href'] : '';
                    if ($href === '') {
                        continue;
                    }
                    $file = wps_ic_js_delay_v3::wpc_local_sheet_file($href);
                    if ($file === null) {
                        continue;
                    }
                    $size = $file === '' ? -1 : (int) @filesize($file);
                    if ($size < 0) {
                        $why = 'sheet-missing';
                        break;
                    }
                    $bytes += $size;
                    if ($size > 2097152 || $bytes > 4194304) {
                        $why = 'sheet-large';
                        break;
                    }
                    $css = @file_get_contents($file);
                    if (!is_string($css)) {
                        $why = 'sheet-unreadable';
                        break;
                    }
                } else {
                    $css = (string) preg_replace('/^<style\b[^>]*>|<\/style>$/i', '', $tag);
                }
                if (trim($css) === '') {
                    continue;
                }
                $sheets[] = ['css' => $css, 'media' => $media, 'at' => $offset];
                if (count($sheets) > 60) {
                    $why = 'sheets-many';
                    break;
                }
            }
            if ($why !== '') {
                if (function_exists('wpc_render_belt_note')) {
                    wpc_render_belt_note('slice-page-sheets-withheld', ['why' => $why]);
                }
                return [];
            }
            if (!$sheets) {
                return [];
            }
            $critAt = preg_match('/<style\b[^>]*\bid\s*=\s*(["\'])wpc-critical-css\1[^>]*>/i', $html, $critTag, PREG_OFFSET_CAPTURE) ? $critTag[0][1] : null;
            $headEnd = stripos($inert, '</head>');
            $headEnd = $headEnd === false ? strlen($html) : $headEnd;
            $reach = $critAt === null ? PHP_INT_MAX : $critAt;
            $placed = [];
            $anchors = [];
            $left = 0;
            foreach ($sheets as $sheet) {
                $before = -1;
                $after = null;
                foreach ($live as $liveAt) {
                    if ($liveAt < $sheet['at']) {
                        $before = $liveAt;
                    } else {
                        $after = $liveAt;
                        break;
                    }
                }
                if ($before < $reach) {
                    $anchor = ($after !== null && $after < $reach) ? $after : ($critAt === null ? PHP_INT_MAX : $critAt);
                } elseif ($before < $headEnd) {
                    $anchor = ($after !== null && $after < $headEnd) ? $after : $headEnd;
                } else {
                    $left++;
                    continue;
                }
                $placed[] = $sheet;
                $anchors[] = $anchor;
            }
            if (!$placed) {
                if (function_exists('wpc_render_belt_note')) {
                    wpc_render_belt_note('slice-page-sheets-withheld', ['why' => 'after-live']);
                }
                return [];
            }
            $order = array_values(array_unique($anchors));
            sort($order);
            $groupOf = [];
            foreach ($anchors as $anchor) {
                $groupOf[] = (int) array_search($anchor, $order, true);
            }
            $slices = (array) wpc_header_css_slice_groups($placed, self::wpc_header_markup_tokens($document ?? $html), $groupOf);
            $groups = [];
            $bytes = 0;
            foreach ($order as $number => $anchor) {
                $css = isset($slices[$number]) ? (string) $slices[$number] : '';
                if (strpos($css, '</') !== false) {
                    return [];
                }
                if ($css !== '') {
                    $groups[] = ['at' => ($critAt === null || $anchor === PHP_INT_MAX) ? null : $anchor, 'css' => $css];
                    $bytes += strlen($css);
                }
            }
            if (!$groups) {
                return [];
            }
            if (function_exists('wpc_render_belt_note')) {
                wpc_render_belt_note('slice-page-sheets', ['sheets' => count($placed), 'bytes' => $bytes, 'groups' => count($groups), 'left' => $left], true);
            }
            return $groups;
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function demoteWireFontFamilies(wps_ic_font_face_set $set)
    {
        try {
            if (!apply_filters('wpc_wire_font_defer', true)
                || !defined('WPS_IC_CRITICAL') || !class_exists('wps_ic_url_key')) {
                return;
            }
            $urlKey = wps_ic_url_key::critRequestKey();
            if ($urlKey === '') {
                return;
            }
            $file = rtrim(WPS_IC_CRITICAL, '/') . '/' . ltrim($urlKey, '/') . '/wire.json';
            if (!@is_readable($file)) {
                return;
            }
            $wire = json_decode((string) @file_get_contents($file), true);
            if (!is_array($wire) || empty($wire['wire']) || !is_array($wire['wire'])) {
                return;
            }
            $device = (function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile()) ? 'mobile' : 'desktop';
            $node = (isset($wire['wire'][$device]) && is_array($wire['wire'][$device])) ? $wire['wire'][$device] : [];
            $drops = (isset($node['drop']) && is_array($node['drop'])) ? $node['drop'] : [];
            foreach ($drops as $drop) {
                if (!is_array($drop) || ($drop['class'] ?? '') !== 'font-family'
                    || ($drop['action'] ?? '') !== 'defer-to-post-load') {
                    continue;
                }
                $family = strtolower(trim((string) ($drop['family'] ?? '')));
                if ($family === '' || !$set->has($family)) {
                    continue;
                }
                $set->demote($family, 'wire');
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('wire-font-deferred', $urlKey, '', ['fam' => $family, 'dev' => $device]);
                }
            }
        } catch (\Throwable $e) {
        }
    }

    public static function wpc_demote_url_faces($css, &$bag, $ctx = '')
    {
        try {
            if (!is_string($css) || $css === '' || stripos($css, '@font-face') === false) {
                return $css;
            }
            if (!preg_match_all('/@font-face\s*\{[^{}]*\}/is', $css, $fm)) {
                return $css;
            }
            $live = [];
            $cand = [];
            $ranged = [];

            $cvr = [];
            $recordRangedCover = function ($blk, &$sink) {
                if (!preg_match('/font-family\s*:\s*["\']?([^"\';}]+)/i', $blk, $f)) {
                    return '';
                }
                $fam = strtolower(trim($f[1], " \t\"'"));
                if ($fam === '') {
                    return '';
                }
                $rs = self::wpc_face_range_set($blk);
                if (is_array($rs)) {
                    $st = preg_match('/font-style\s*:\s*(italic|oblique)/i', $blk) ? 'i' : 'n';
                    $sink[$fam . '|' . $st][] = ['sp' => self::wpc_face_weight_span($blk), 'r' => $rs];
                }
                return $fam;
            };

            if (is_string($ctx) && $ctx !== '' && stripos($ctx, 'data:font') !== false
                && preg_match_all('/@font-face\s*\{[^{}]*\}/is', $ctx, $cm)) {
                foreach ($cm[0] as $cblk) {
                    if (stripos($cblk, 'data:') === false) {
                        continue;
                    }
                    $cfam = $recordRangedCover($cblk, $cvr);

                    if ($cfam !== '' && self::wpc_face_range_set($cblk) === null) {
                        $live[$cfam] = 1;
                    }
                }
            }
            foreach ($fm[0] as $blk) {
                if (!preg_match('/font-family\s*:\s*["\']?([^"\';}]+)/i', $blk, $ff)) {
                    continue;
                }
                $fam = strtolower(trim($ff[1], " \t\"'"));
                if ($fam === '') {
                    continue;
                }
                if (stripos($blk, 'url(') === false || stripos($blk, 'data:') !== false) {

                    if (stripos($blk, 'data:') !== false) {
                        $recordRangedCover($blk, $cvr);
                        if (self::wpc_face_range_set($blk) === null) {
                            $live[$fam] = 1;
                        }
                    } else {
                        $live[$fam] = 1;
                    }
                    continue;
                }

                if (preg_match('/unicode-range\s*:/i', $blk)) {
                    $ranged[$fam] = 1;
                }
                $sc = (preg_match('/font-style\s*:\s*(italic|oblique)/i', $blk) ? 0 : 2)
                    + (preg_match('/font-weight\s*:\s*(?:400|normal)\b/i', $blk) ? 1 : 0);
                if (!isset($cand[$fam]) || $sc > $cand[$fam]['s']) {
                    $cand[$fam] = ['s' => $sc, 'k' => md5($blk)];
                }
            }
            $keep = [];
            foreach ($cand as $fam => $c) {
                if (empty($live[$fam])) {
                    $keep[$c['k']] = 1;
                }
            }
            $out = preg_replace_callback('/@font-face\s*\{[^{}]*\}/is', function ($m) use (&$bag, $keep, $live, $ranged, $cvr) {
                if (stripos($m[0], 'url(') === false || stripos($m[0], 'data:') !== false) {
                    return $m[0];
                }
                $fam = preg_match('/font-family\s*:\s*["\']?([^"\';}]+)/i', $m[0], $ff)
                    ? trim($ff[1], " \t\"'")
                    : '';
                $flc = strtolower($fam);

                if ($fam === ''
                    || (function_exists('wpc_css_is_icon_font')
                        && wpc_css_is_icon_font($fam)
                        && apply_filters('wpc_icon_faces_live', true))) {
                    return $m[0];
                }

                $familyStyleKey = $flc . '|' . (preg_match('/font-style\s*:\s*(italic|oblique)/i', $m[0]) ? 'i' : 'n');
                if ($flc !== '' && !empty($cvr[$familyStyleKey]) && apply_filters('wpc_drop_covered_faces', true)) {
                    $faceRangeSet = self::wpc_face_range_set($m[0]);
                    $faceWeightSpan = self::wpc_face_weight_span($m[0]);
                    foreach ($cvr[$familyStyleKey] as $inlineCover) {
                        if ($inlineCover['sp'][0] <= $faceWeightSpan[0] && $inlineCover['sp'][1] >= $faceWeightSpan[1]
                            && self::wpc_range_covers($inlineCover['r'], $faceRangeSet)) {
                            return '';
                        }
                    }
                }
                if (isset($keep[md5($m[0])])) {
                    return $m[0];
                }

                if ($flc !== '' && !empty($ranged[$flc]) && empty($live[$flc])) {
                    return $m[0];
                }
                $bag .= $m[0];
                return '';
            }, $css);
            return is_string($out) ? $out : $css;
        } catch (\Throwable $e) {
            return $css;
        }
    }

    public static function wpc_fonts_owner($device = '')
    {
        static $declaredOwners = null;
        if ($declaredOwners === null) {
            $declaredOwners = [];
            try {
                if (defined('WPS_IC_CRITICAL') && class_exists('wps_ic_url_key')) {
                    $urlKey = ltrim(wps_ic_url_key::critRequestKey(), '/');
                    $wireFile = $urlKey !== '' ? rtrim(WPS_IC_CRITICAL, '/') . '/' . $urlKey . '/wire.json' : '';
                    if ($wireFile !== '' && @is_readable($wireFile)) {
                        $wire = json_decode((string) @file_get_contents($wireFile), true);
                        if (is_array($wire) && !empty($wire['fonts_owner']) && is_array($wire['fonts_owner'])) {
                            $declaredOwners = $wire['fonts_owner'];
                        }
                    }
                }
            } catch (\Throwable $e) {
                $declaredOwners = [];
            }
        }
        if ($device !== 'mobile' && $device !== 'desktop') {
            $device = (function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile()) ? 'mobile' : 'desktop';
        }
        $row = (isset($declaredOwners[$device]) && is_array($declaredOwners[$device])) ? $declaredOwners[$device]
            : (isset($declaredOwners['owner']) ? $declaredOwners : []);
        $own = (isset($row['owner']) && is_string($row['owner'])) ? $row['owner'] : '';
        if (!in_array($own, ['crit-inline', 'plugin-subsets', 'site'], true)) {
            $own = '';
        }
        return [
            'owner'    => $own,
            'complete' => !empty($row['complete']),
            'reason'   => isset($row['reason']) ? (string) $row['reason'] : '',
        ];
    }

    public static function wpc_fonts_lane_should_yield($devices)
    {
        try {
            $asked = 0;
            foreach ((array) $devices as $d) {
                $o = self::wpc_fonts_owner((string) $d);
                if ($o['owner'] === '' || $o['owner'] === 'plugin-subsets'
                    || ($o['owner'] === 'crit-inline' && empty($o['complete']))) {
                    return false;
                }
                $asked++;
            }

            return $asked > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function wpc_crit_embedded_face_count($crit)
    {
        if (!is_string($crit) || $crit === '' || stripos($crit, 'data:font') === false) {
            return 0;
        }
        $n = preg_match_all('/@font-face\s*\{[^}]*?src\s*:[^}]*?data:font[^}]*\}/is', $crit, $m);
        return is_int($n) ? $n : 0;
    }

    public static function wpc_subsets_carry_faces($doc)
    {
        if (!is_string($doc) || $doc === '' || strpos($doc, 'id="wpc-font-subsets"') === false) {
            return false;
        }
        if (!preg_match('/<style\b[^>]*\bid="wpc-font-subsets"[^>]*>(.*?)<\/style>/is', $doc, $m)) {
            return false;
        }
        return stripos($m[1], 'data:font') !== false && stripos($m[1], '@font-face') !== false;
    }

    public static function wpc_icon_subset_file($critDir = '', $preferPlan = true)
    {
        $dirs = [];
        $planDir = $preferPlan && class_exists('wps_ic_atf_observation') && method_exists('wps_ic_atf_observation', 'planDir')
            ? wps_ic_atf_observation::planDir() : '';
        if ($planDir !== '') { $dirs[] = rtrim($planDir, '/'); }
        if (is_string($critDir) && $critDir !== '') { $dirs[] = rtrim($critDir, '/'); }
        foreach (array_unique($dirs) as $dir) {
            $path = $dir . '/icon-subsets.css';
            if (@is_readable($path)) { return $path; }
        }
        return '';
    }

    public static function wpc_icon_subset_read($file)
    {
        return is_string($file) && $file !== '' && @is_readable($file) ? (string) @file_get_contents($file) : '';
    }

    public static function wpc_icon_subset_faces($css)
    {
        $out = [];
        if (!is_string($css) || $css === '' || stripos($css, '@font-face') === false) { return $out; }
        if (preg_match_all('/@font-face\s*\{[^{}]*\}/is', $css, $blocks) === false || empty($blocks[0])) { return $out; }
        foreach ($blocks[0] as $block) {
            if (preg_match('/src\s*:[^;}]*url\(\s*["\']?data:/i', $block) !== 1) { continue; }
            $key = wps_ic_font_face_set::keyOf($block);
            if ($key === null) { continue; }
            $out[] = ['css' => $block, 'family' => $key['family'], 'low' => $key['low'], 'high' => $key['high'], 'style' => $key['style']];
        }
        return $out;
    }

    public static function wpc_plan_icon_subset($html, wps_ic_font_face_set $fontFaces, wps_ic_plan_rules $planRules, $isAmp = false, $critDir = '', $critOn = false)
    {
        if ($planRules->reached('icon_subset') || !$planRules->active(['icon_subset'])) { return; }
        $refuseWhy = '';
        if ($isAmp) { $refuseWhy = 'unsupported'; }
        elseif (!$critOn) { $refuseWhy = 'setting_off'; }
        elseif (!apply_filters('wpc_atf_subset_inline', true) || !apply_filters('wpc_atf_icon_subset_inline', true)) { $refuseWhy = 'excluded'; }
        elseif (self::wpc_fonts_lane_should_yield(['mobile', 'desktop'])) { $refuseWhy = 'owner_off'; }
        $refuseAll = $refuseWhy === '' ? null : function () use ($refuseWhy) { return $refuseWhy; };
        $pageFamilies = [];
        $pageUrls = [];
        $pageTuples = [];
        $scanCss = $fontFaces->css();
        if (is_string($html) && stripos($html, '@font-face') !== false && preg_match_all('/<style\b[^>]*>(.*?)<\/style\s*>/is', $html, $styles) !== false) {
            foreach ($styles[1] as $styleCss) { $scanCss .= $styleCss; }
        }
        if ($scanCss !== '' && preg_match_all('/@font-face\s*\{[^{}]*\}/is', $scanCss, $rules) !== false) {
            foreach ($rules[0] as $rule) {
                $key = wps_ic_font_face_set::keyOf($rule);
                if ($key === null) { continue; }
                $pageTuples[wps_ic_font_face_set::tupleOf($rule)] = true;
                if (preg_match('/src\s*:[^;}]*url\(\s*["\']?data:/i', $rule) === 1) { continue; }
                $pageFamilies[$key['family']] = true;
                if (preg_match_all('/url\(\s*["\']?([^"\')\s]+)/i', $rule, $urls) !== false) {
                    foreach ($urls[1] as $u) {
                        if (stripos($u, 'data:') === 0) { continue; }
                        $uk = class_exists('wps_cdn_rewrite') ? wps_cdn_rewrite::font_preload_key($u) : '';
                        if ($uk !== '') { $pageUrls[$uk][] = $key; }
                    }
                }
            }
        }
        $file = $refuseWhy === '' ? self::wpc_icon_subset_file($critDir, true) : '';
        $subsets = $file === '' ? [] : self::wpc_icon_subset_faces(self::wpc_icon_subset_read($file));
        $resolve = function (array $entry) use ($html, $fontFaces, $pageFamilies, $pageUrls, $pageTuples, $file, $subsets) {
            $targets = [];
            if (isset($entry['url'])) {
                $uk = class_exists('wps_cdn_rewrite') ? wps_cdn_rewrite::font_preload_key($entry['url']) : '';
                $found = $uk !== '' && isset($pageUrls[$uk]) ? $pageUrls[$uk] : [];
                if ($found === []) { return [[], 'not_in_page']; }
                foreach ($found as $face) {
                    if (isset($entry['family']) && $face['family'] !== strtolower($entry['family'])) { continue; }
                    if (isset($entry['style']) && $face['style'] !== $entry['style']) { continue; }
                    if (isset($entry['weight']) && ($entry['weight'] < $face['low'] || $entry['weight'] > $face['high'])) { continue; }
                    $targets[] = $face;
                }
                if ($targets === []) { return [[], 'not_in_page']; }
            } else {
                $fam = strtolower($entry['family']);
                if (!isset($pageFamilies[$fam])) {
                    $unbacked = self::wpc_unbacked_font_families($html, $fontFaces->css(), [$fam]);
                    if (isset($unbacked[$fam])) { return [[], 'not_in_page']; }
                }
                $targets[] = [
                    'family' => $fam,
                    'low'    => isset($entry['weight']) ? $entry['weight'] : null,
                    'high'   => isset($entry['weight']) ? $entry['weight'] : null,
                    'style'  => isset($entry['style']) ? $entry['style'] : null,
                ];
            }
            if ($file === '') { return [[], 'missing_file']; }
            $hits = [];
            $conflict = false;
            foreach ($targets as $target) {
                foreach ($subsets as $at => $sub) {
                    if ($sub['family'] !== $target['family']) { continue; }
                    if ($target['style'] !== null && $sub['style'] !== $target['style']) { continue; }
                    if ($target['low'] !== null && ($sub['low'] > $target['high'] || $sub['high'] < $target['low'])) { continue; }
                    if (isset($pageTuples[wps_ic_font_face_set::tupleOf($sub['css'])])) { $conflict = true; continue; }
                    $hits[$at] = $at;
                }
            }
            if ($hits === []) { return [[], $conflict ? 'conflict' : 'no_copy']; }
            return [array_values($hits), ''];
        };
        foreach ($planRules->iconSubsetTargets($resolve, $refuseAll) as $at => $legs) {
            $css = $subsets[$at]['css'];
            $added = $fontFaces->add($css, 'crit', true, true);
            $why = $added > 0 ? '' : 'unsupported';
            $planRules->record('icon_subset', $legs, $why, $at);
            if ($why === '') { $planRules->iconSubsetBytes($at, strlen($css)); }
        }
    }

    public static function wpc_faces_covered($output, $html, $crit, wps_ic_font_face_set $fontFaces)
    {

        if (self::wpc_subsets_carry_faces((string) $output) || self::wpc_subsets_carry_faces((string) $html)) {
            return true;
        }

        if (self::wpc_crit_embedded_face_count($fontFaces->css()) > 0) {
            return true;
        }

        return self::wpc_crit_embedded_face_count((string) $crit) > 0;
    }

    public static function wpc_reveal_consent_token($selector)
    {
        $tokens = wpc_consent_root_tokens();
        $compounds = preg_split('/(\((?:[^()]++|(?1))*\))(*SKIP)(*F)|\s*[,>+~]\s*|\s+/', trim((string) $selector));
        $kept = [];
        foreach ((array) $compounds as $compound) {
            if (!preg_match('/^(?:html|body|:root)(?![A-Za-z0-9_-])/i', $compound)) {
                $kept[] = $compound;
            }
        }
        if (!preg_match_all('/[#.]([A-Za-z0-9_-]+)/', implode(' ', $kept), $found)) {
            return '';
        }
        foreach ($found[1] as $ident) {
            $ident = strtolower($ident);
            foreach ($tokens as $token) {
                if (strpos($ident, $token) !== false) {
                    return $token;
                }
            }
        }
        return '';
    }

    public static function wpc_reveal_css_has_consent_rule($css)
    {
        if (!preg_match_all('/(?:^|[{}])\s*([^{}@]+)\{/', (string) $css, $selectors)) {
            return false;
        }
        foreach ($selectors[1] as $selector) {
            if (self::wpc_reveal_consent_token($selector) !== '') {
                return true;
            }
        }
        return false;
    }

    public static function wpc_atf_reveal_css($dir)
    {
        $jf = rtrim((string) $dir, '/') . '/lcp.json';
        if (!@is_readable($jf)) {
            return '';
        }
        $textShow = wps_ic_atf_observation::textShowOn();
        $marker = wps_ic_atf_observation::foreignPageRows() ? '/*wpc-ar713f*/' : '/*wpc-ar713*/';
        $cf = rtrim((string) $dir, '/') . ($textShow ? '/atf_reveal_tl.css' : '/atf_reveal.css');
        $cachedRevealCss = @is_readable($cf) ? (string) @file_get_contents($cf) : '';
        if ($cachedRevealCss !== '' && (int) @filemtime($cf) >= (int) @filemtime($jf)
            && strpos($cachedRevealCss, $marker) !== false && !self::wpc_reveal_css_has_consent_rule($cachedRevealCss)) {
            if ($textShow && strpos($cachedRevealCss, ':not(#wpc-tl)') !== false && function_exists('wpc_armed_note')) {
                wpc_armed_note('text_lcp_show');
            }
            return $cachedRevealCss === $marker ? '' : $cachedRevealCss;
        }
        $css = $marker;
        foreach (['mobile' => '@media (max-width: 767.98px){', 'desktop' => '@media (min-width: 768px){'] as $wpc_dev => $wpc_wrap) {

            $rules = '';
            foreach (wps_ic_atf_observation::revealRules($wpc_dev) as $revealRule) {
                $body = '';
                foreach ($revealRule['props'] as $property => $value) {
                    $body .= $property . ':' . $value . ' !important;';
                }
                $consentToken = self::wpc_reveal_consent_token($revealRule['sel']);
                if ($consentToken !== '') {
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('atf-reveal-consent-skip', '', '', ['sel' => substr((string) $revealRule['sel'], 0, 80), 'token' => $consentToken]);
                    }
                    continue;
                }
                $rules .= $revealRule['sel'] . '{' . $body . '}';
            }
            if ($rules !== '') {
                $css .= $wpc_wrap . $rules . '}';
            }
        }
        if (strlen($css) > 8192) {
            $css = $marker;
        }
        wpc_fs_put($cf, $css);
        if ($textShow && strpos($css, ':not(#wpc-tl)') !== false && function_exists('wpc_armed_note')) {
            wpc_armed_note('text_lcp_show');
        }
        return $css === $marker ? '' : $css;
    }

    public static function wpc_strip_covered_fullface($crit)
    {
        try {
            if (!is_string($crit) || strpos($crit, '@font-face') === false || strpos($crit, 'base64') === false) {
                return $crit;
            }

            $faceKeyOf = function ($bl) {

                $w = '400';
                if (preg_match('/font-weight\s*:\s*([^;}]+)/i', $bl, $wm)) {
                    $w = strtolower(trim($wm[1]));
                }
                $w = str_replace(['normal', 'bold'], ['400', '700'], $w);
                $parts = preg_split('/\s+/', trim($w));
                $lo = isset($parts[0]) ? (int) $parts[0] : 400;
                $hi = isset($parts[1]) ? (int) $parts[1] : $lo;
                if ($lo < 1 || $lo > 1000) { $lo = 400; }
                if ($hi < $lo || $hi > 1000) { $hi = $lo; }
                $st = 'normal';
                if (preg_match('/font-style\s*:\s*([a-z]+)/i', $bl, $sm)) {
                    $st = strtolower(trim($sm[1]));
                }
                $fam = '';
                if (preg_match('/font-family\s*:\s*["\']?([^"\';}]+)/i', $bl, $fm)) {
                    $fam = strtolower(trim($fm[1]));
                }
                return [$fam, $lo, $hi, $st];
            };

            $covered = [];
            if (preg_match_all('/@font-face\s*\{[^}]*\}/is', $crit, $blocks)) {
                foreach ($blocks[0] as $bl) {
                    if (stripos($bl, 'base64') === false) { continue; }

                    if (preg_match('/unicode-range\s*:/i', $bl)) { continue; }
                    list($fam, $lo, $hi, $st) = $faceKeyOf($bl);
                    if ($fam === '') { continue; }

                    for ($w = $lo; $w <= $hi; $w += 100) {
                        $covered[$fam . '|' . $w . '|' . $st] = 1;
                    }
                }
            }
            if (empty($covered)) { return $crit; }

            $coveredStripped = 0;
            $dataSkip = '/src\s*:\s*[^;}]*url\(' . wpc_data_url_skip('\s*["\']?(?!data:)') . '/i';
            $stripped = preg_replace_callback('/@font-face\s*\{[^}]*\}/is', function ($m) use ($covered, $faceKeyOf, &$coveredStripped, $dataSkip) {
                if (stripos($m[0], 'base64') !== false) { return $m[0]; }
                if (!preg_match($dataSkip, $m[0])) { return $m[0]; }
                list($fam, $lo, $hi, $st) = $faceKeyOf($m[0]);
                if ($fam === '') { return $m[0]; }

                for ($w = $lo; $w <= $hi; $w += 100) {
                    if (empty($covered[$fam . '|' . $w . '|' . $st])) {
                        return $m[0];
                    }
                }
                $coveredStripped++;
                return '';
            }, $crit);

            if ($coveredStripped > 0 && is_string($stripped) && function_exists('wpc_render_belt_note')) {
                wpc_render_belt_note('crit-fullface-covered', ['dropped' => $coveredStripped], true);
            }
            return $stripped;
        } catch (\Throwable $e) {
            return $crit;
        }
    }

    public static function wpc_lcp_heal_fetch($d, $mode = 'inline')
    {
        try {
            list($wpc_heal_url, $wpc_lcp_file, $wpc_heal_dir, $wpc_heal_nkey, $wpc_heal_lock) = $d;
            if (function_exists('wpc_crit_purge_stale_home') && wpc_crit_purge_stale_home(basename(rtrim($wpc_heal_dir, '/')))) {
                return false;
            }
            if ($mode !== 'inline' && get_transient($wpc_heal_lock)) {
                return false;
            }
            $wpc_heal_n_before = (int) get_transient($wpc_heal_nkey);
            $wpc_heal_lock_before = get_transient($wpc_heal_lock);
            set_transient($wpc_heal_nkey, $wpc_heal_n_before + 1, HOUR_IN_SECONDS);
            set_transient($wpc_heal_lock, 1, MINUTE_IN_SECONDS);
            $wpc_heal_ua = defined('WPS_IC_API_USERAGENT') ? WPS_IC_API_USERAGENT : 'WPCompress';
            $wpc_hr = wp_remote_get($wpc_heal_url, ['timeout' => 3, 'headers' => ['user-agent' => $wpc_heal_ua]]);
            if (is_wp_error($wpc_hr) && $wpc_hr->get_error_code() === 'wpc_net_breaker') {
                if ($wpc_heal_n_before > 0) {
                    set_transient($wpc_heal_nkey, $wpc_heal_n_before, HOUR_IN_SECONDS);
                } else {
                    delete_transient($wpc_heal_nkey);
                }
                if (!$wpc_heal_lock_before) {
                    delete_transient($wpc_heal_lock);
                }
                return false;
            }
            $wpc_h_status = is_wp_error($wpc_hr) ? 0 : (int) wp_remote_retrieve_response_code($wpc_hr);
            $wpc_h_wrote  = false;
            if ($wpc_h_status === 200) {
                $wpc_hb = wp_remote_retrieve_body($wpc_hr);
                if (is_string($wpc_hb) && $wpc_hb !== '' && json_decode($wpc_hb) !== null) {
                    $wpc_h_o = null;
                    wpc_write_lcp_preserving_facts($wpc_heal_dir, $wpc_hb, false, $wpc_h_o, 150, true);
                    $wpc_h_wrote = $wpc_h_o['state'] === 'written';
                    if (!empty($wpc_h_o['planPurged'])) {
                        wpc_land_plan_covered(basename(rtrim($wpc_heal_dir, '/')), 'take');
                    } elseif (($wpc_h_wrote || $wpc_h_o['state'] === 'present') && class_exists('wps_ic_cache_integrations')) {
                        $wpc_heal_pageurl = (is_ssl() ? 'https://' : 'http://')
                            . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '')
                            . strtok((string) (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/'), '?');
                        $wpc_heal_key = class_exists('wps_ic_url_key')
                            ? (new wps_ic_url_key())->setup($wpc_heal_pageurl)
                            : basename(rtrim($wpc_heal_dir, '/'));
                        if ($wpc_heal_key !== '') {
                            $wpc_heal_p2 = function_exists('wpc_p2_land_page') ? wpc_p2_land_page($wpc_heal_key, $wpc_heal_pageurl, 'lcp-heal') : '';
                            if ($wpc_heal_p2 === '') {
                                wps_ic_cache_integrations::purgeCacheFiles($wpc_heal_key);
                                wpc_purge_foreign_caches($wpc_heal_key, 'self-heal');
                            }
                        }
                    }
                }
            }
            wpc_fs_put($wpc_heal_dir . 'lcp_heal.json', wp_json_encode([
                'at' => gmdate('c'), 'http_status' => $wpc_h_status, 'wrote' => $wpc_h_wrote, 'mode' => $mode,
            ]));
            return $wpc_h_wrote;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function wpc_fallback_local_src($row, $lf)
    {
        $stack = [];
        if (is_array($row) && !empty($row['fallback_stack']) && is_array($row['fallback_stack'])) {
            foreach ($row['fallback_stack'] as $n) {
                if (is_string($n) && preg_match('/^[A-Za-z0-9 -]{2,32}$/', trim($n))) {
                    $stack[] = trim($n);
                }
                if (count($stack) >= 5) {
                    break;
                }
            }
        }
        if (empty($stack)) {
            $stack = [(string) $lf];
        }
        $src = [];
        foreach ($stack as $n) {
            $src[] = 'local("' . $n . '")';
        }
        return implode(',', $src);
    }

    public static function wpc_font_metric_overrides(&$critBlob, $pageHtml = '')
    {
        if (!is_string($critBlob) || $critBlob === '' || stripos($critBlob, 'font-family') === false) {
            return '';
        }
        $table = apply_filters('wpc_font_fallback_metrics', []);
        if (!is_array($table)) {
            $table = [];
        }

        $genericFamilies = ['sans-serif' => 1, 'serif' => 1, 'monospace' => 1, 'cursive' => 1, 'fantasy' => 1,
            'sys' . 'tem-ui' => 1, '-apple-sys' . 'tem' => 1, 'blinkmacsystemfont' => 1, 'inherit' => 1, 'initial' => 1,
            'unset' => 1, 'arial' => 1, 'helvetica' => 1, 'helvetica neue' => 1, 'georgia' => 1, 'times' => 1,
            'times new roman' => 1, 'courier' => 1, 'courier new' => 1, 'verdana' => 1, 'tahoma' => 1, 'segoe ui' => 1];
        $cands = [];
        if (preg_match_all('/font-family\s*:\s*([^;}{]+)/i', $critBlob, $familyMatches)) {
            foreach ($familyMatches[1] as $familyValue) {
                $tok = trim(trim(explode(',', trim($familyValue))[0]), " \t\"'");
                if ($tok === '' || stripos($tok, 'var(') !== false) { continue; }
                $lc = strtolower($tok);
                if (isset($genericFamilies[$lc]) || substr($lc, -9) === ' fallback') { continue; }
                if (!isset($cands[$lc])) { $cands[$lc] = $tok; }
            }
        }
        if (empty($cands)) {
            return '';
        }
        $tlc = [];
        foreach ($table as $tk => $tv) {
            if (is_string($tk) && $tk !== '' && is_array($tv)) { $tlc[strtolower($tk)] = $tv; }
        }

        static $emittedFaces = [];
        $faces = '';

        $faceEvidence = $critBlob . (string) $pageHtml;
        foreach ($cands as $lc => $fam) {
            if (apply_filters('wpc_fallback_requires_face', true)) {
                $quotedFamily = preg_quote($fam, '/');
                $familySlug = preg_quote(str_replace(' ', '-', strtolower($fam)), '/');
                $familyPlus = preg_quote(str_replace(' ', '+', $fam), '/');
                if (!preg_match('/@font-face\s*\{[^}]*font-family\s*:\s*["\']?\s*' . $quotedFamily . '\b/is', $faceEvidence)
                    && !preg_match('/href=["\'][^"\']*family=[^"\']*(?:' . $familyPlus . '|' . str_replace(' ', '%20', $quotedFamily) . ')/i', $faceEvidence)
                    && !preg_match('/[\/-]' . $familySlug . '[^"\'()\s]*\.(?:woff2?|ttf|otf)/i', $faceEvidence)) {
                    continue;
                }
            }
            $m = isset($tlc[$lc]) ? $tlc[$lc]
                : (function_exists('wpc_font_catalog_metrics') ? wpc_font_catalog_metrics($lc) : null);
            $fb = $fam . ' Fallback';
            $decl = '';
            if (is_array($m)) {
                foreach (['size-adjust', 'ascent-override', 'descent-override', 'line-gap-override'] as $k) {
                    if (!empty($m[$k]) && preg_match('/^[0-9.]+%$/', (string) $m[$k])) { $decl .= $k . ':' . $m[$k] . ';'; }
                }
            }

            $weightFaces = '';
            foreach ($tlc as $weightKey => $weightMetrics) {
                if (count($emittedFaces) >= 24) { break; }
                if (!is_array($weightMetrics) || strpos((string) $weightKey, $lc . '|') !== 0) { continue; }
                if (isset($emittedFaces[$weightKey])) { continue; }
                $weightKeyParts = explode('|', (string) $weightKey);
                $faceWeight = isset($weightKeyParts[1]) ? trim((string) $weightKeyParts[1]) : '';
                $faceStyle = (isset($weightKeyParts[2]) && strtolower((string) $weightKeyParts[2]) === 'italic') ? 'italic' : 'normal';
                if ($faceWeight === '' || !preg_match('/^\d{1,4}( \d{1,4})?$/', $faceWeight)) { continue; }
                $weightDecl = '';
                foreach (['size-adjust', 'ascent-override', 'descent-override', 'line-gap-override'] as $k2) {
                    if (!empty($weightMetrics[$k2]) && preg_match('/^[0-9.]+%$/', (string) $weightMetrics[$k2])) { $weightDecl .= $k2 . ':' . $weightMetrics[$k2] . ';'; }
                }
                if ($weightDecl === '') { continue; }

                $weightLocalFont = (isset($weightMetrics['local']) && is_string($weightMetrics['local']) && preg_match('/^[A-Za-z ]{3,32}$/', $weightMetrics['local']))
                    ? $weightMetrics['local']
                    : ((is_array($m) && isset($m['local']) && is_string($m['local']) && preg_match('/^[A-Za-z ]{3,32}$/', $m['local']))
                        ? $m['local'] : 'Arial');
                $emittedFaces[$weightKey] = 1;
                $weightLocalSrc = self::wpc_fallback_local_src(is_array($weightMetrics) && !empty($weightMetrics['fallback_stack']) ? $weightMetrics : $m, $weightLocalFont);
                $weightFaces .= '@font-face{font-family:"' . $fb . '";src:' . $weightLocalSrc . ';font-weight:' . $faceWeight . ';font-style:' . $faceStyle
                    . ';' . $weightDecl . '}';
            }

            if ($decl === '' && $weightFaces === '') { continue; }

            if ($decl !== '') {
                $wpc_lf = (isset($m['local']) && is_string($m['local']) && preg_match('/^[A-Za-z ]{3,32}$/', $m['local']))
                    ? $m['local'] : 'Arial';
                if (!isset($emittedFaces[$lc])) {
                    $emittedFaces[$lc] = 1;
                    $faces .= '@font-face{font-family:"' . $fb . '";src:' . self::wpc_fallback_local_src($m, $wpc_lf) . ';' . $decl . '}';
                }
            }
            $faces .= $weightFaces;

            $chainedBlob = preg_replace(
                '/font-family\s*:\s*([\'"]?)' . preg_quote($fam, '/') . '\1\s*,/i',
                'font-family:$1' . $fam . '$1,"' . $fb . '",',
                $critBlob
            );
            if (is_string($chainedBlob)) {
                $critBlob = $chainedBlob;
            }

            $maskedFaces = [];
            $singleFamilyBlob = preg_replace_callback('/@font-face\s*\{[^}]*\}/is', function ($mm) use (&$maskedFaces) {
                $maskedFaces[] = $mm[0];
                return "\x02WPCFF" . (count($maskedFaces) - 1) . "\x02";
            }, $critBlob);
            if (is_string($singleFamilyBlob)) {
                $singleFamilyBlob = preg_replace(
                    '/font-family\s*:\s*([\'"]?)' . preg_quote($fam, '/') . '\1\s*([;}!])/i',
                    'font-family:$1' . $fam . '$1,"' . $fb . '"$2',
                    $singleFamilyBlob
                );
                if (is_string($singleFamilyBlob)) {
                    $singleFamilyBlob = preg_replace_callback('/\x02WPCFF(\d+)\x02/', function ($mm) use ($maskedFaces) {
                        return $maskedFaces[(int) $mm[1]];
                    }, $singleFamilyBlob);
                }
                if (is_string($singleFamilyBlob) && strpos($singleFamilyBlob, "\x02WPCFF") === false) {
                    $critBlob = $singleFamilyBlob;
                }
            }
        }
        if ($faces !== '' && function_exists('wpc_unify_fallback_face_locals')) {
            $faces = wpc_unify_fallback_face_locals($faces);
        }
        try {
            $weightGaps = self::wpc_font_weight_gaps($faceEvidence, $tlc);
            if (!empty($weightGaps) && function_exists('wpc_cache_first_log') && function_exists('get_transient')) {
                $weightGapLogKey = 'wpc_fmwg146_' . substr(md5(implode(';', $weightGaps)), 0, 12);
                if (!get_transient($weightGapLogKey)) {
                    set_transient($weightGapLogKey, 1, 86400);
                    wpc_cache_first_log('font-metrics-weight-gap', implode(';', $weightGaps), '', []);
                }
            }
        } catch (\Throwable $e) {
        }
        if ($faces !== '') {
            $faces = (string) self::wpc_strip_family_faces($faces, self::wpc_unbacked_font_families($pageHtml, ''), 'metric_fallbacks');
        }
        return $faces !== '' ? '<style id="wpc-font-fallbacks">' . $faces . '</style>' : '';
    }

    public static function wpc_font_weight_gaps($evidence, $tableLc)
    {
        $out = [];
        try {
            if (!is_string($evidence) || $evidence === '' || !is_array($tableLc) || empty($tableLc)) {
                return $out;
            }
            $rows = [];
            foreach ($tableLc as $tk => $tv) {
                if (!is_string($tk) || strpos($tk, '|') === false || !is_array($tv)) {
                    continue;
                }
                $tp  = explode('|', strtolower($tk));
                $tf  = trim((string) $tp[0]);
                $tw  = trim((string) (isset($tp[1]) ? $tp[1] : ''));
                if ($tf === '' || !preg_match('/^\d{1,4}( \d{1,4})?$/', $tw)) {
                    continue;
                }
                $twp = explode(' ', $tw);
                $lo  = (int) $twp[0];
                $hi  = isset($twp[1]) ? (int) $twp[1] : $lo;
                for ($w = $lo; $w <= $hi; $w += 100) {
                    $rows[$tf][$w] = 1;
                }
            }
            if (empty($rows)) {
                return $out;
            }
            $decl = [];
            if (preg_match_all('/@font-face\s*\{[^}]*\}/is', $evidence, $bm)) {
                foreach ($bm[0] as $blk) {
                    if (!preg_match('/font-family\s*:\s*["\']?([^"\';}]+)/i', $blk, $bf)) {
                        continue;
                    }
                    $bfam = strtolower(trim($bf[1]));
                    if ($bfam === '' || substr($bfam, -9) === ' fallback' || !isset($rows[$bfam])) {
                        continue;
                    }
                    $bw = '400';
                    if (preg_match('/font-weight\s*:\s*(normal|bold|\d{1,4}(?:\s+\d{1,4})?)/i', $blk, $bwm)) {
                        $bw = strtolower(trim($bwm[1]));
                        $bw = ($bw === 'normal') ? '400' : (($bw === 'bold') ? '700' : preg_replace('/\s+/', ' ', $bw));
                    }
                    $bwp = explode(' ', $bw);
                    $blo = (int) $bwp[0];
                    $bhi = isset($bwp[1]) ? (int) $bwp[1] : $blo;
                    for ($w = $blo; $w <= $bhi; $w += 100) {
                        $decl[$bfam][$w] = 1;
                    }
                }
            }
            foreach ($decl as $bfam => $ws) {
                $miss = array_keys(array_diff_key($ws, $rows[$bfam]));
                if (!empty($miss)) {
                    sort($miss);
                    $out[] = $bfam . ':' . implode(',', $miss);
                }
            }
            sort($out);
        } catch (\Throwable $e) {
            return [];
        }
        return $out;
    }

    public static function wpc_used_css_source_basename($tag, $href)
    {
        $handle = '';
        if (is_string($tag) && preg_match('/\bid=(["\'])([^"\']+?)-css\1/i', $tag, $m)) {
            $handle = $m[2];
        }
        if ($handle === '') {
            $bn = (string) strtok(basename((string) parse_url((string) $href, PHP_URL_PATH)), '?');
            if (preg_match('/^(.+)-[a-f0-9]{10}\.css$/i', $bn, $m2)) { $handle = $m2[1]; }
        }
        if ($handle === '' || !function_exists('wp_styles')) { return ''; }
        $st = wp_styles();
        if (!is_object($st) || empty($st->registered[$handle]) || empty($st->registered[$handle]->src)) { return ''; }
        $src = (string) $st->registered[$handle]->src;
        if ($src === '') { return ''; }
        return strtolower((string) strtok(basename((string) parse_url($src, PHP_URL_PATH)), '?'));
    }

    public static function wpc_lcp_img_responsive($html, $url, $want = 'srcset')
    {
        if (!is_string($html) || $html === '' || !is_string($url) || $url === '') { return ''; }
        $file = basename((string) preg_replace('/\?.*$/', '', $url));
        if ($file === '') { return ''; }

        $stem = (string) preg_replace('/\.[a-z0-9]+$/i', '', $file);
        $stem = (string) preg_replace('/-\d+x\d+$/', '', $stem);
        if (strlen($stem) < 3) { return ''; }

        $wpc_re = '#/' . preg_quote($stem, '#') . '(?:-\d+x\d+)?\.[a-z0-9]+#i';
        if (!preg_match_all('#' . self::IMG_TAG . '#i', $html, $wpc_m)) { return ''; }
        foreach ($wpc_m[0] as $tag) {
            if (!preg_match($wpc_re, $tag)) { continue; }
            if (!preg_match('#\bsrcset=(["\'])(.*?)\1#is', $tag, $ss)) { continue; }
            $srcset = trim((string) $ss[2]);
            if ($srcset === '' || strpos($srcset, 'w') === false) { continue; }
            if ($want === 'sizes') {
                return preg_match('#\bsizes=(["\'])(.*?)\1#is', $tag, $sz) ? trim((string) $sz[2]) : '';
            }
            return $srcset;
        }
        return '';
    }

    private static function wpc_bg_selector_token($selector)
    {
        if (preg_match('/#([A-Za-z_][\w-]*)/', (string) $selector, $idMatch)) {
            return '#' . $idMatch[1];
        }
        if (preg_match_all('/\.([A-Za-z_][\w-]*)/', (string) $selector, $classMatches) && !empty($classMatches[1])) {
            return '.' . end($classMatches[1]);
        }
        return '';
    }

    public static function wpc_lcp_bg_pin_settle($html)
    {
        $ids = self::$zoneHostPins;
        self::$zoneHostPins = [];
        if (!is_string($html) || $ids === [] || stripos($html, 'wpc-lcp-bg-authority') === false) {
            return $html;
        }
        $critUrls = [];
        if (preg_match_all('#<style\b[^>]*\bid="wpc-critical-css[^"]*"[^>]*>(.*?)</style>#is', $html, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (preg_match_all('#url\(\s*([\'"]?)([^\'")\s]+)\1\s*\)#i', $block, $found)) {
                    foreach ($found[2] as $address) {
                        $critUrls[html_entity_decode($address, ENT_QUOTES)] = true;
                    }
                }
            }
        }
        foreach (array_keys($ids) as $id) {
            $out = preg_replace_callback('#<style id="' . preg_quote($id, '#') . '">(.*?)</style>#s', function ($pin) use ($critUrls, $id) {
                $first = [];
                if (preg_match('#url\(\s*([\'"]?)([^\'")\s]+)\1\s*\)#i', $pin[1], $first) && isset($critUrls[html_entity_decode($first[2], ENT_QUOTES)])) {
                    return $pin[0];
                }
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('lcp-pin-respelled-apart', $id, substr(isset($first[2]) ? (string) $first[2] : '', -120), []);
                }
                return '';
            }, $html);
            if (is_string($out)) {
                $html = $out;
            }
        }
        return $html;
    }

    private static function wpc_lcp_bg_rules_paint_host($critText, array $edits, $authoritySelector, $layer = false)
    {
        $critText = (string) $critText;
        $authorityLast = self::wpc_lcp_bg_last_compounds((string) $authoritySelector);
        if ($authorityLast === null || count($authorityLast) !== 1) {
            return false;
        }
        $authorityTokens = self::wpc_lcp_bg_compound_tokens($authorityLast[0]);
        if ($authorityTokens === null || $authorityTokens === [] || (!$layer && count(array_filter($authorityTokens, function ($token) { return $token[0] === ':'; })) > 0)) {
            return false;
        }
        $authorityPseudo = array_values(array_filter($authorityTokens, function ($token) { return $token[0] === ':'; }));
        sort($authorityPseudo);
        $found = false;
        foreach ($edits as $edit) {
            $url = isset($edit[0]) ? (string) $edit[0] : '';
            $offset = 0;
            while ($url !== '' && ($at = strpos($critText, $url, $offset)) !== false) {
                $offset = $at + strlen($url);
                $open = strrpos(substr($critText, 0, $at), '{');
                if ($open === false || strpos(substr($critText, $open, $at - $open), '}') !== false) {
                    return false;
                }
                $head = (string) substr($critText, max(0, $open - 1500), min(1500, $open));
                if ($open > 1500 && strcspn(strrev($head), '{};') === strlen($head)) {
                    return false;
                }
                $cut = -1;
                foreach (['{', '}', ';'] as $boundary) {
                    $boundaryAt = strrpos($head, $boundary);
                    if ($boundaryAt !== false && $boundaryAt > $cut) {
                        $cut = $boundaryAt;
                    }
                }
                $lasts = self::wpc_lcp_bg_last_compounds((string) substr($head, $cut + 1));
                if ($lasts === null) {
                    return false;
                }
                $paintsHost = false;
                foreach ($lasts as $last) {
                    $ruleTokens = self::wpc_lcp_bg_compound_tokens($last);
                    if ($ruleTokens === null) {
                        return false;
                    }
                    $plain = array_values(array_filter($ruleTokens, function ($token) { return $token[0] !== ':'; }));
                    if ($plain !== [] && !array_diff($plain, $authorityTokens)) {
                        if ($layer) {
                            $rulePseudo = array_values(array_diff($ruleTokens, $plain));
                            sort($rulePseudo);
                            if ($rulePseudo !== $authorityPseudo) {
                                return false;
                            }
                        } elseif (count($plain) !== count($ruleTokens)) {
                            return false;
                        }
                        $paintsHost = true;
                    }
                }
                if (!$paintsHost) {
                    return false;
                }
                $found = true;
            }
        }
        return $found;
    }

    private static function wpc_lcp_bg_compound_tokens($compound)
    {
        $compound = (string) $compound;
        if (!preg_match_all('/^[A-Za-z*][\w-]*|[.#][\w-]+|\[[^\]\s]*\]|::?[\w-]+/', $compound, $matches) || implode('', $matches[0]) !== $compound) {
            return null;
        }
        return $matches[0];
    }

    private static function wpc_lcp_bg_last_compounds($selectorList)
    {
        $selectorList = trim((string) $selectorList);
        if ($selectorList === '' || preg_match('/:[a-z-]+\(|\\\\|[\'"]|\[[^\]]*\s|\/\*|@/i', $selectorList)) {
            return null;
        }
        $lasts = [];
        foreach (explode(',', $selectorList) as $part) {
            $compounds = preg_split('/\s*[>+~]\s*|\s+/', trim($part), -1, PREG_SPLIT_NO_EMPTY);
            if (!$compounds) {
                return null;
            }
            $lasts[] = (string) end($compounds);
        }
        return $lasts;
    }

    private const BG_IMPORTANT_SUFFIX = '/(?:\s*!\s*important)++\s*\z/i';

    protected static function wpc_bg_pin_declaration($selector, $imageUrl, $cssHaystack, &$evidence = null)
    {
        try {
            if (self::wpc_lcp_bg_path_exact_on() && !self::wpc_lcp_bg_ref_rooted($imageUrl)) {
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('lcp-bg-pin-relative', '', substr((string) $imageUrl, -120), ['sel' => substr((string) $selector, 0, 80)]);
                }
                return '';
            }
            $defaultDeclaration = 'background-image:url("' . esc_url($imageUrl) . '") !important';
            if (!is_string($selector) || !is_string($cssHaystack) || $cssHaystack === '') {
                return $defaultDeclaration;
            }
            $heroFold = class_exists('wps_ic_atf_observation') && wps_ic_atf_observation::heroFold();
            $boxPseudo = '';
            $boxSelector = $selector;
            if ($heroFold && preg_match('/^(.+?)::?(before|after)$/i', trim($selector), $pseudoSplit)) {
                $boxSelector = trim($pseudoSplit[1]);
                $boxPseudo = '::' . strtolower($pseudoSplit[2]);
            }
            $boxSawUrl = false;
            $boxSawUrlless = false;
            $selectorToken = self::wpc_bg_selector_token($boxSelector);
            if ($selectorToken === '') {
                return $defaultDeclaration;
            }
            $sawBackgroundImage = false;
            $gradientLayer = '';
            $gradientShorthand = false;
            $scanOffset = 0;

            $haystackLength = strlen($cssHaystack);
            $tokenLength = strlen($selectorToken);
            while (($tokenPos = strpos($cssHaystack, $selectorToken, $scanOffset)) !== false) {
                $tokenEnd = $tokenPos + $tokenLength;
                if ($tokenEnd < $haystackLength && preg_match('/[\w-]/', $cssHaystack[$tokenEnd])) {
                    $scanOffset = $tokenPos + 1;
                    continue;
                }
                $openBrace = $tokenEnd + strcspn($cssHaystack, '{}', $tokenEnd);
                if ($openBrace >= $haystackLength) {
                    break;
                }
                if ($cssHaystack[$openBrace] !== '{') {
                    $scanOffset = $openBrace + 1;
                    continue;
                }
                $closeBrace = $openBrace + 1 + strcspn($cssHaystack, '{}', $openBrace + 1);
                if ($closeBrace >= $haystackLength) {
                    break;
                }
                if ($cssHaystack[$closeBrace] !== '}') {
                    $scanOffset = $openBrace + 1;
                    continue;
                }
                $scanOffset = $closeBrace + 1;
                if ($heroFold && !in_array($boxPseudo, self::wpc_bg_rule_boxes($cssHaystack, $tokenPos, $openBrace, $selectorToken), true)) {
                    continue;
                }
                $ruleBody = (string) substr($cssHaystack, $openBrace + 1, $closeBrace - $openBrace - 1);
                if ($heroFold) {
                    $boxValues = [];
                    if (preg_match_all('/background-image\s*:\s*([^;}]*)/i', $ruleBody, $boxImageMatches)) {
                        $boxValues = $boxImageMatches[1];
                    }
                    if (preg_match_all('/(?<![\w-])background\s*:\s*([^;}]*)/i', $ruleBody, $boxShorthandMatches)) {
                        $boxValues = array_merge($boxValues, $boxShorthandMatches[1]);
                    }
                    foreach ($boxValues as $boxValue) {
                        if (preg_match('/url\(|var\(|image-set\(|\bsrc\(|\belement\(|\battr\(|\benv\(/i', $boxValue)) {
                            $boxSawUrl = true;
                        } else {
                            $boxSawUrlless = true;
                        }
                    }
                }
                if (preg_match_all('/background-image\s*:\s*([^;}]*)/i', $ruleBody, $backgroundImageMatches)) {
                    foreach ($backgroundImageMatches[1] as $backgroundImageValue) {
                        $sawBackgroundImage = true;
                        if (stripos($backgroundImageValue, 'gradient(') !== false && stripos($backgroundImageValue, 'url(') !== false) {
                            $gradientLayer = trim($backgroundImageValue);
                        }
                    }
                } elseif (preg_match('/background\s*:\s*[^;}]*gradient\([^;}]*/i', $ruleBody)) {
                    $sawBackgroundImage = true;
                    $gradientShorthand = true;
                }
            }
            if (is_array($evidence) || $evidence === null) {
                $evidence = ['url' => $boxSawUrl, 'urlless' => $boxSawUrlless];
            }
            if ($gradientLayer !== '') {
                if (substr_count(strtolower($gradientLayer), 'url(') !== 1) {
                    return '';
                }
                $pinnedLayer = preg_replace('/url\(\s*["\']?[^"\')]*["\']?\s*\)/i', 'url("' . esc_url($imageUrl) . '")', $gradientLayer, 1);
                if (!is_string($pinnedLayer) || $pinnedLayer === '' || strpos($pinnedLayer, '}') !== false || strpos($pinnedLayer, '<') !== false) {
                    return '';
                }
                return 'background-image:' . preg_replace(self::BG_IMPORTANT_SUFFIX, '', rtrim($pinnedLayer, '; ')) . ' !important';
            }
            if ($gradientShorthand) {
                return '';
            }

            if (!$sawBackgroundImage && function_exists('get_transient')) {
                $sheetPinCacheKey = 'wpc_bgpin104_' . md5($selector . '|' . $imageUrl);
                $cachedPin = get_transient($sheetPinCacheKey);
                if ($cachedPin === '!' && $heroFold) {
                    return '';
                }
                if (is_string($cachedPin) && $cachedPin !== '-' && $cachedPin !== '!') {
                    if (preg_match(self::BG_IMPORTANT_SUFFIX, $cachedPin, $priority) && substr_count($priority[0], '!') > 1) {
                        return substr($cachedPin, 0, -strlen($priority[0])) . ' !important';
                    }
                    return $cachedPin;
                }
                if (!is_string($cachedPin)) {
                    $sheetSawUrl = false;
                    $sheetSawUrlless = false;
                    $sheetFiles = [];
                    if (defined('WP_CONTENT_DIR')
                        && preg_match_all('/<link\b[^>]*href=["\']([^"\']+\.css[^"\']*)["\']/i', $cssHaystack, $linkMatches)) {
                        foreach (array_unique($linkMatches[1]) as $linkHref) {
                            if (count($sheetFiles) >= 4) { break; }
                            $linkPath = (string) parse_url(html_entity_decode($linkHref), PHP_URL_PATH);
                            if (($wpContentPos = strpos($linkPath, '/wp-content/')) === false) { continue; }
                            $localSheetFile = rtrim(WP_CONTENT_DIR, '/') . rawurldecode(substr($linkPath, $wpContentPos + 11));
                            $localSheetFile = wpc_install_file_real($localSheetFile);
                            if ($localSheetFile !== '' && @is_readable($localSheetFile)
                                && (int) @filesize($localSheetFile) <= 524288) {
                                $sheetFiles[] = $localSheetFile;
                            }
                        }
                    }
                    foreach ($sheetFiles as $sheetPath) {
                        $sheetCss = (string) @file_get_contents($sheetPath);
                        if ($sheetCss === '' || strpos($sheetCss, substr($selectorToken, 1)) === false) { continue; }
                        $sheetEvidence = null;
                        $sheetPin = self::wpc_bg_pin_declaration($selector, $imageUrl, '{}' . $sheetCss, $sheetEvidence);
                        if ($sheetPin !== '' && stripos($sheetPin, 'gradient(') !== false) {
                            set_transient($sheetPinCacheKey, $sheetPin, 21600);
                            return $sheetPin;
                        }
                        if (is_array($sheetEvidence)) {
                            $sheetSawUrl = $sheetSawUrl || !empty($sheetEvidence['url']);
                            $sheetSawUrlless = $sheetSawUrlless || !empty($sheetEvidence['urlless']);
                        }
                    }
                    if ($sheetSawUrlless && !$sheetSawUrl) {
                        set_transient($sheetPinCacheKey, '!', 21600);
                        if ($heroFold) {
                            self::wpc_bg_pin_standdown_note($selector);
                            return '';
                        }
                    } else {
                        set_transient($sheetPinCacheKey, '-', 21600);
                    }
                }
            }
            if (!$sawBackgroundImage
                && preg_match('/(?:^|[\s.])(?:et_pb_section|et_pb_row|et_pb_column|elementor-section|elementor-element|wp-block-cover|fl-row|brxe-)/', $selector)) {
                if (function_exists('wpc_cache_first_log') && function_exists('get_transient') && !get_transient('wpc_bgpin101_log')) {
                    set_transient('wpc_bgpin101_log', 1, 3600);
                    wpc_cache_first_log('lcp-bg-pin-standdown', '', '', ['sel' => substr($selector, 0, 80)]);
                }
                return '';
            }
            if ($heroFold && $boxSawUrlless && !$boxSawUrl) {
                self::wpc_bg_pin_standdown_note($selector);
                return '';
            }
            return $defaultDeclaration;
        } catch (\Throwable $tokenEnd) {
            return '';
        }
    }

    private static function wpc_bg_rule_boxes($css, $tokenPos, $openBrace, $token)
    {
        $windowStart = max(0, $tokenPos - 1500);
        $before = (string) substr($css, $windowStart, $tokenPos - $windowStart);
        $cut = -1;
        foreach (['{', '}', ';'] as $boundary) {
            $at = strrpos($before, $boundary);
            if ($at !== false && $at > $cut) {
                $cut = $at;
            }
        }
        $selectorStart = $windowStart + $cut + 1;
        $text = (string) substr($css, $selectorStart, $openBrace - $selectorStart);
        $parts = [];
        $depth = 0;
        $current = '';
        for ($i = 0, $length = strlen($text); $i < $length; $i++) {
            $char = $text[$i];
            if ($char === '(') { $depth++; }
            if ($char === ')' && $depth > 0) { $depth--; }
            if ($char === ',' && $depth === 0) {
                $parts[] = $current;
                $current = '';
                continue;
            }
            $current .= $char;
        }
        $parts[] = $current;
        $boxes = [];
        foreach ($parts as $part) {
            if (!preg_match_all('/' . preg_quote($token, '/') . '(?![\w-])/', $part, $found, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($found[0] as $occurrence) {
                $tail = rtrim((string) substr($part, $occurrence[1] + strlen($token)));
                if ($tail !== '' && strpos(" \t\r\n>+~", $tail[0]) !== false) {
                    continue;
                }
                $compound = (string) preg_split('/[\s>+~]/', $tail, 2)[0];
                if (preg_match('/::?(before|after)(?![\w-])/i', $compound, $pseudoMatch)) {
                    $boxes['::' . strtolower($pseudoMatch[1])] = true;
                } elseif (!preg_match('/::[a-z-]+/i', $compound)) {
                    $boxes[''] = true;
                }
            }
        }
        return array_map('strval', array_keys($boxes));
    }

    private static function wpc_bg_pin_standdown_note($selector)
    {
        if (function_exists('wpc_cache_first_log') && function_exists('get_transient') && !get_transient('wpc_bgpin059_log')) {
            set_transient('wpc_bgpin059_log', 1, 3600);
            wpc_cache_first_log('lcp-bg-pin-standdown', '', '', ['sel' => substr((string) $selector, 0, 80), 'why' => 'no-own-layer']);
        }
    }

    public static function wpc_lcp_density_cap()
    {
        $lever = function_exists('wpc_lever') ? wpc_lever('lcp_density_cap') : null;
        if (!(is_int($lever) || is_float($lever) || (is_string($lever) && is_numeric($lever)))) {
            return 0.0;
        }
        $cap = (float) $lever;
        return ($cap >= 1.0 && $cap <= 4.0) ? $cap : 0.0;
    }

    public static function wpc_is_lcp_preload_in_doc($html, $url, $strict = false)
    {
        if (!apply_filters('wpc_lcp_preload_doc_gate', true) || !is_string($html) || $html === '') {
            return true; 
        }
        if ($strict && class_exists('wps_ic_image_preload_set')) {
            return wps_ic_image_preload_set::documentNames($html, (string) $url);
        }
        $u = (string) $url;

        $p = strrpos($u, '/u:http');
        if ($p !== false) {
            $u = substr($u, $p + 3);
        }
        $path = (string) parse_url($u, PHP_URL_PATH);
        $base = rawurldecode(basename($path));

        $stem = preg_replace('/\.[a-z0-9]{2,5}$/i', '', $base);
        $stem = preg_replace('/-\d{2,4}x\d{2,4}$/', '', (string) $stem);
        if (!is_string($stem) || strlen($stem) < 8) {
            return true; 
        }
        return strpos($html, $stem) !== false || strpos($html, rawurlencode($stem)) !== false;
    }

    public static function wpc_lcp_bg_path_exact_on()
    {
        if (defined('WPC_LCP_BG_PATH_EXACT_OFF') && WPC_LCP_BG_PATH_EXACT_OFF) {
            return false;
        }
        $on = function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('lcp_bg_path_exact') === 1;
        return (bool) apply_filters('wpc_lcp_bg_path_exact', $on);
    }

    public static function wpc_lcp_link_header_on()
    {
        if (defined('WPC_LCP_LINK_HEADER_OFF') && WPC_LCP_LINK_HEADER_OFF) {
            return false;
        }
        $on = function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('lcp_link_header') === 1;
        return (bool) apply_filters('wpc_lcp_link_header', $on);
    }

    public static function wpc_slider_lcp_on()
    {
        if (defined('WPC_SLIDER_LCP_OFF') && WPC_SLIDER_LCP_OFF) {
            return false;
        }
        $on = function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('slider_lcp') === 1;
        return (bool) apply_filters('wpc_slider_lcp', $on);
    }

    public static function wpc_lcp_paint_exact_on()
    {
        if (defined('WPC_LCP_PAINT_EXACT_OFF') && WPC_LCP_PAINT_EXACT_OFF) {
            return false;
        }
        $on = function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('lcp_paint_exact') === 1;
        return (bool) apply_filters('wpc_lcp_paint_exact', $on);
    }

    public static function slider_config_kind($body)
    {
        $body = (string) $body;
        if (strpos($body, 'SR7.JSON') !== false) {
            return 'sr7';
        }
        return preg_match('/fl-slideshow|bb-slideshow|bbslideshow|flbuilderslideshow/i', $body) ? 'bb' : '';
    }

    public static function slider_config_urls($js, $zone, array $siteHosts, array $zoneHosts, &$first, &$moved = 0)
    {
        $js = (string) $js;
        $first = '';
        $moved = 0;
        $hosts = [];
        foreach (array_merge($siteHosts, $zoneHosts) as $host) {
            $host = strtolower(preg_replace('/^www\./', '', trim((string) $host)));
            if ($host !== '') {
                $hosts[$host] = preg_quote($host, '~');
            }
        }
        if ($hosts === [] || strpos($js, '//') === false && strpos($js, '\\/\\/') === false) {
            return $js;
        }
        $bases = ['/wp-content/uploads'];
        if (function_exists('wpc_v2_upload_base_paths')) {
            foreach ((array) wpc_v2_upload_base_paths() as $base) {
                $base = '/' . trim((string) $base, '/');
                if ($base !== '/') {
                    $bases[] = $base;
                }
            }
        }
        $siteSet = array_map('strtolower', array_map(function ($h) { return preg_replace('/^www\./', '', trim((string) $h)); }, $siteHosts));
        $re = '~(?<![\w.:/-])((?:https?:)?)(\\\\?/\\\\?/)((?:www\.)?(?:' . implode('|', $hosts) . '))((?:/|\\\\/)(?:[^"\'\s<>\\\\?#]|\\\\(?=/))*?\.(?:jpe?g|png|gif|webp|avif|svg|ico|bmp))(?![\w%\~+@/-]|\.\w|\\\\/)~i';
        $out = preg_replace_callback($re, function ($m) use ($zone, $siteSet, $bases, &$first, &$moved) {
            $path = str_replace('\\/', '/', $m[4]);
            if (strpos($path, '/q:') !== false || strpos($path, '/u:') !== false) {
                return $m[0];
            }
            $host = strtolower(preg_replace('/^www\./', '', $m[3]));
            $own = in_array($host, $siteSet, true);
            if ($own) {
                $uploads = false;
                foreach ($bases as $base) {
                    if (stripos($path, $base . '/') === 0) {
                        $uploads = true;
                        break;
                    }
                }
                if (!$uploads) {
                    return $m[0];
                }
            }
            if ($own && $zone !== '') {
                $moved++;
                if ($first === '') {
                    $first = 'https://' . $zone . $path;
                }
                return ($m[1] === '' ? '' : 'https:') . $m[2] . $zone . $m[4];
            }
            if ($first === '') {
                $first = 'https://' . $m[3] . $path;
            }
            return $m[0];
        }, $js);
        return is_string($out) ? $out : $js;
    }

    private static function slider_json_object($js, $start)
    {
        $depth = 0;
        $inString = false;
        $length = strlen($js);
        for ($i = $start; $i < $length; $i++) {
            $char = $js[$i];
            if ($inString) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === '"') {
                    $inString = false;
                }
                continue;
            }
            if ($char === '"') {
                $inString = true;
            } elseif ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;
                if ($depth === 0) {
                    return substr($js, $start, $i - $start + 1);
                }
            }
        }

        return '';
    }

    private static function slider_sr7_first_slide_span($json, array $slides, $base)
    {
        $from = 0;
        while (preg_match('/"slides"\s*:\s*(?=\{)/', $json, $key, PREG_OFFSET_CAPTURE, $from)) {
            $at = $key[0][1] + strlen($key[0][0]);
            $from = $key[0][1] + 1;
            $object = self::slider_json_object($json, $at);
            if ($object === '' || json_decode($object, true) !== $slides) {
                continue;
            }
            if (!preg_match('/\G\{\s*"(?:[^"\\\\]|\\\\.)*"\s*:\s*(?=\{)/', $object, $first)) {
                return null;
            }
            $open = strlen($first[0]);
            $slide = self::slider_json_object($object, $open);
            return $slide === '' ? null : [$base + $at + $open, strlen($slide)];
        }
        return null;
    }

    public static function slider_sr7_first_slide($js, &$span = null)
    {
        $js = (string) $js;
        $span = null;
        if (!preg_match_all('/SR7\.JSON\s*\[[^\]]*\]\s*=\s*(?=\{)/', $js, $found, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        foreach ($found[0] as $hit) {
            $json = self::slider_json_object($js, $hit[1] + strlen($hit[0]));
            $data = $json === '' ? null : json_decode($json, true);
            if (!is_array($data) || empty($data['slides']) || !is_array($data['slides'])) {
                continue;
            }
            $slides = $data['slides'];
            $slide = reset($slides);
            if (!is_array($slide)) {
                return '';
            }
            $span = self::slider_sr7_first_slide_span($json, $slides, $hit[1] + strlen($hit[0]));
            $srcOf = function ($node) {
                return (is_array($node) && isset($node['bg']['image']['src']) && is_string($node['bg']['image']['src'])) ? trim($node['bg']['image']['src']) : '';
            };
            $layers = (isset($slide['layers']) && is_array($slide['layers'])) ? $slide['layers'] : [];
            foreach (['image', 'slidebg'] as $subtype) {
                foreach ($layers as $layer) {
                    if (is_array($layer) && isset($layer['subtype']) && $layer['subtype'] === $subtype && $srcOf($layer) !== '') {
                        return $srcOf($layer);
                    }
                }
            }

            return $srcOf($slide);
        }

        return null;
    }

    public static function slider_bb_layout_first_url($js)
    {
        if (!preg_match('/\burls["\']?\s*:\s*\[\s*\{(.*?)\}/s', (string) $js, $slide)
            || !preg_match('/(?<![\w$])(["\']?)largeURL\1\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/', $slide[1], $large)) {
            return '';
        }
        $url = json_decode('"' . $large[2] . '"');

        return is_string($url) ? trim($url) : '';
    }

    public static function slider_bb_layout_text($html, array $siteHosts)
    {
        if (!preg_match('#<script\b[^>]*\bsrc\s*=\s*(["\'])([^"\']*/bb-plugin/cache/[\w.-]+-layout\.js)(?:\?[^"\']*)?\1#i', (string) $html, $script)) {
            return '';
        }
        $src = html_entity_decode($script[2]);
        $host = strtolower(preg_replace('/^www\./', '', (string) wp_parse_url($src, PHP_URL_HOST)));
        $siteSet = array_map(function ($site) { return strtolower(preg_replace('/^www\./', '', trim((string) $site))); }, $siteHosts);
        $path = (string) wp_parse_url($src, PHP_URL_PATH);
        if (($host !== '' && !in_array($host, $siteSet, true)) || $path === '' || $path[0] !== '/' || strtolower(substr($path, -3)) !== '.js' || strpos($path, "\0") !== false) {
            return '';
        }
        $uploads = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : (function_exists('wp_upload_dir') ? wp_upload_dir() : []);
        $baseDir = (is_array($uploads) && !empty($uploads['basedir'])) ? rtrim((string) $uploads['basedir'], '/') : '';
        $basePath = (is_array($uploads) && !empty($uploads['baseurl'])) ? rtrim((string) wp_parse_url((string) $uploads['baseurl'], PHP_URL_PATH), '/') : '';
        if ($baseDir === '' || $basePath === '' || strpos($path, $basePath . '/') !== 0) {
            return '';
        }
        $root = realpath($baseDir);
        $file = realpath($baseDir . substr($path, strlen($basePath)));
        if (!is_string($root) || !is_string($file) || strpos($file, rtrim($root, '/\\') . DIRECTORY_SEPARATOR) !== 0 || !is_file($file) || !is_readable($file)) {
            return '';
        }
        $size = filesize($file);
        if ($size === false || $size > 2097152) {
            return '';
        }
        $text = file_get_contents($file);

        return is_string($text) ? $text : '';
    }

    public static function slider_first_url_form($url, $zone, array $siteHosts, array $zoneHosts)
    {
        $url = trim((string) $url);
        if ($url === '' || preg_match('/[\s"\'<>\\\\]/', $url)) {
            return '';
        }
        $host = strtolower(preg_replace('/^www\./', '', (string) wp_parse_url($url, PHP_URL_HOST)));
        $zoneSet = array_map(function ($zoneHost) { return strtolower(preg_replace('/^www\./', '', trim((string) $zoneHost))); }, $zoneHosts);
        if ($host !== '' && in_array($host, $zoneSet, true)) {
            return preg_match('/\.(?:jpe?g|png|gif|webp|avif|svg|ico|bmp)$/i', (string) wp_parse_url($url, PHP_URL_PATH)) ? 'https://' . substr($url, strpos($url, '//') + 2) : '';
        }
        $out = '';
        $count = 0;
        self::slider_config_urls($url, $zone, $siteHosts, $zoneHosts, $out, $count);

        return $out;
    }

    public static function slider_page_first_slide($html, $zone, array $siteHosts, array $zoneHosts)
    {
        $html = (string) $html;
        if (stripos($html, 'bb-plugin/cache/') !== false
            && wps_ic_js_delay_v3::wpc_first_screen_markup_has($html, '/(?<![\w-])fl-(?:row-)?bg-slideshow(?![\w-])/')) {
            $text = self::slider_bb_layout_text($html, $siteHosts);
            if ($text !== '') {
                return ['kind' => 'bbfile', 'url' => self::slider_first_url_form(self::slider_bb_layout_first_url($text), '', $siteHosts, $zoneHosts), 'docs' => $text];
            }
        }
        $gallery = '/\bdata-settings\s*=\s*"[^"]*background_slideshow_gallery/i';
        if (stripos($html, 'background_slideshow_gallery') !== false && wps_ic_js_delay_v3::wpc_first_screen_markup_has($html, $gallery)
            && preg_match('/\bdata-settings\s*=\s*"([^"]*background_slideshow_gallery[^"]*)"/i', $html, $settings)) {
            $data = json_decode(html_entity_decode($settings[1], ENT_QUOTES), true);
            $slides = (is_array($data) && isset($data['background_slideshow_gallery']) && is_array($data['background_slideshow_gallery'])) ? $data['background_slideshow_gallery'] : [];
            $slide = reset($slides);
            $url = (is_array($slide) && isset($slide['url']) && is_string($slide['url'])) ? $slide['url'] : '';

            return ['kind' => 'elementor', 'url' => self::slider_first_url_form($url, $zone, $siteHosts, $zoneHosts), 'docs' => ''];
        }

        return null;
    }

    public static function wpc_lcp_bg_derived_ref_ok($url)
    {
        return is_string($url) && $url !== ''
            && self::wpc_lcp_bg_url_allowed($url)
            && (!self::wpc_lcp_bg_path_exact_on() || self::wpc_lcp_bg_ref_rooted($url));
    }

    public static function wpc_lcp_bg_ref_rooted($url)
    {
        $u = trim(html_entity_decode((string) $url, ENT_QUOTES), " \t\n\r\f\"'");
        return (bool) preg_match('#^(?:https?:)?//[^/\s?\#\\\\]+(?:[/?\#]|$)#i', $u) || (bool) preg_match('#^/(?![/\\\\])#', $u);
    }

    public static function wpc_lcp_bg_file_id($url, $matchStem = false)
    {
        $u = trim(html_entity_decode((string) $url, ENT_QUOTES), " \t\n\r\f\"'");
        if ($u === '' || stripos($u, 'data:') === 0 || !self::wpc_lcp_bg_ref_rooted($u)) {
            return '';
        }
        $inner = strrpos($u, '/u:http');
        if ($inner !== false) {
            $u = substr($u, $inner + 3);
        }
        if (preg_match('#^https?://[^/]+/m:0/a:(https?://.+)$#i', $u, $wrapped)) {
            $u = $wrapped[1];
        }
        if (strpos($u, '//') === 0) {
            $u = 'https:' . $u;
        }
        $path = (string) parse_url($u, PHP_URL_PATH);
        if ($path === '' || $path[0] !== '/') {
            return '';
        }
        if (stripos($path, '/wp-content/') === false && function_exists('wpc_v2_upload_base_paths')) {
            foreach ((array) wpc_v2_upload_base_paths() as $base) {
                $base = '/' . trim((string) $base, '/');
                if ($base !== '/' && stripos($base . '/', '/wp-content/') === false && ($at = stripos($path, $base . '/')) !== false) {
                    $path = '/wp-content/uploads/' . substr($path, $at + strlen($base) + 1);
                    break;
                }
            }
        }
        $at = strrpos($path, '/wp-content/');
        $id = rawurldecode($at !== false ? substr($path, $at) : $path);
        $id = (string) preg_replace('/\.(avif|webp)$/i', '', $id);
        $id = (string) preg_replace('/\.[a-z0-9]{2,5}$/i', '', $id);
        if ($matchStem) {
            $id = (string) preg_replace('/(?:-\d+x\d+|-\d+w|-scaled|-rotated)+$/i', '', $id);
        }
        return (strlen($id) > 1 && substr($id, -1) !== '/') ? strtolower($id) : '';
    }

    public static function wpc_lcp_bg_dir_id($url)
    {
        $id = self::wpc_lcp_bg_file_id($url);
        $slash = strrpos($id, '/');
        return ($id === '' || $slash === false) ? '' : substr($id, 0, $slash);
    }

    public static function wpc_lcp_bg_crit_url($text, $heroUrl, $matchStem = false)
    {
        $want = self::wpc_lcp_bg_file_id($heroUrl, $matchStem);
        $wantName = $matchStem ? '' : self::wpc_lcp_bg_file_name($heroUrl);
        if ($want === '' || (!$matchStem && $wantName === '') || !preg_match_all('#url\(\s*["\']?([^"\')\s]+)["\']?\s*\)#i', (string) $text, $found, PREG_SET_ORDER)) {
            return [];
        }
        foreach ($found as $candidate) {
            if (self::wpc_lcp_bg_file_id($candidate[1], $matchStem) === $want
                && ($matchStem || self::wpc_lcp_bg_file_name($candidate[1]) === $wantName)) {
                return $candidate;
            }
        }
        return [];
    }

    public static function wpc_lcp_bg_file_name($url)
    {
        $u = trim(html_entity_decode((string) $url, ENT_QUOTES), " \t\n\r\f\"'");
        $inner = strrpos($u, '/u:http');
        if ($inner !== false) {
            $u = substr($u, $inner + 3);
        }
        if (preg_match('#^https?://[^/]+/m:0/a:(https?://.+)$#i', $u, $wrapped)) {
            $u = $wrapped[1];
        }
        if (strpos($u, '//') === 0) {
            $u = 'https:' . $u;
        }
        return strtolower(rawurldecode(basename((string) parse_url($u, PHP_URL_PATH))));
    }

    public static function wpc_lcp_rung_synth_path_ok($url)
    {
        if (!self::wpc_lcp_bg_path_exact_on()) {
            return true;
        }
        $u = html_entity_decode((string) $url, ENT_QUOTES);
        $inner = strrpos($u, '/u:http');
        if ($inner !== false) {
            $u = substr($u, $inner + 3);
        }
        $path = (string) parse_url($u, PHP_URL_PATH);
        $bases = function_exists('wpc_v2_upload_base_paths') ? (array) wpc_v2_upload_base_paths() : [];
        $bases[] = '/wp-content/uploads';
        foreach ($bases as $base) {
            $base = '/' . trim((string) $base, '/') . '/';
            if ($base !== '//' && $path !== '' && stripos($path, $base) !== false) {
                return true;
            }
        }
        return (bool) apply_filters('wpc_lcp_rung_synth_outside_uploads', false, (string) $url);
    }

    public static function wpc_lcp_bg_url_allowed($url)
    {
        $h = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
        if ($h === '') {
            return true;
        }
        if (strpos($h, 'zapwp') !== false || strpos($h, 'b-cdn') !== false) {
            return true;
        }
        $home  = strtolower((string) parse_url(home_url(), PHP_URL_HOST));
        $strip = function ($x) { return strpos($x, 'www.') === 0 ? substr($x, 4) : $x; };

        $ok = false;
        if ($home !== '') {
            $hs = $strip($h);
            $ds = $strip($home);
            $ok = ($hs === $ds) || (substr($hs, -strlen('.' . $ds)) === '.' . $ds);
        }
        if (!$ok && function_exists('wpc_cdn_custom_host')) {
            $zoneHost = strtolower((string) preg_replace('#[/:].*$#', '', (string) preg_replace('#^(?:https?:)?//#i', '', trim((string) wpc_cdn_custom_host()))));
            $ok = ($zoneHost !== '' && $h === $zoneHost);
        }
        return (bool) apply_filters('wpc_lcp_bg_url_allowed', $ok, (string) $url, $h);
    }

    public static function wpc_lcp_stem_match_on()
    {
        return (bool) apply_filters('wpc_lcp_bg_stem_match', true);
    }

    public static function wpc_lcp_stem_standdown($device)
    {
        if (!class_exists('wps_ic_atf_observation')) {
            return '';
        }
        if (wps_ic_atf_observation::lcpKind($device) === 'none') {
            return 'borrowed';
        }
        $record = wps_ic_atf_observation::bgMobileSource($device);
        if (wps_ic_atf_observation::bgMobileSourceNamed($device) || (isset($record['state']) && $record['state'] === 'ok')) {
            return 'bg-record';
        }
        return '';
    }

    public static function wpc_lcp_image_parts($url)
    {
        $u = html_entity_decode(trim((string) $url), ENT_QUOTES);
        if ($u === '' || stripos($u, 'data:') === 0) {
            return ['', '', ''];
        }
        $inner = strrpos($u, '/u:http');
        if ($inner !== false) {
            $u = substr($u, $inner + 3);
        }
        $path = (string) parse_url($u, PHP_URL_PATH);
        $slash = strrpos($path, '/');
        $file = ($slash === false) ? $path : substr($path, $slash + 1);
        $name = (string) preg_replace('/(?:\.(?:jpe?g|png|webp|avif|gif))+$/i', '', $file);
        if ($name === '' || $name === $file) {
            return ['', '', ''];
        }
        $name = strtolower($name);
        $at = stripos($path, '/wp-content/');
        $dir = ($at !== false && $slash !== false && $slash > $at) ? strtolower(substr($path, $at, $slash - $at)) : '';
        if (wps_ic_atf_observation::stemJoinOn()) {
            return [wps_ic_atf_observation::joinStem($name), $name, $dir];
        }
        return [(string) preg_replace('/-\d+x\d+$/', '', $name), $name, $dir];
    }

    public static function wpc_lcp_hero_stem($element, array $urls = [])
    {
        $element = is_array($element) ? $element : [];
        $stems = [];
        if (isset($element['stem']) && is_string($element['stem']) && trim($element['stem']) !== '') {
            $stems[wps_ic_atf_observation::stemJoinOn() ? wps_ic_atf_observation::joinStem(trim($element['stem'])) : strtolower(trim($element['stem']))] = true;
        }
        foreach (['url', 'net_url', 'src'] as $field) {
            if (isset($element[$field]) && is_string($element[$field])) {
                $urls[] = $element[$field];
            }
        }
        foreach ($urls as $url) {
            $parts = self::wpc_lcp_image_parts($url);
            if ($parts[0] !== '') {
                $stems[$parts[0]] = true;
            }
        }
        if (count($stems) !== 1) {
            return ['stem' => '', 'why' => ($stems === []) ? 'no-stem' : 'stems-differ', 'n' => count($stems)];
        }
        $stem = (string) key($stems);
        return (strlen($stem) < 3) ? ['stem' => '', 'why' => 'short', 'n' => 1] : ['stem' => $stem, 'why' => '', 'n' => 1];
    }

    public static function wpc_lcp_stem_url($text, $stem, $dir = '', $strictDir = null)
    {
        $text = (string) $text;
        $stem = strtolower((string) $stem);
        if ($stem === '' || $text === '' || stripos($text, $stem) === false) {
            return ['url' => '', 'why' => 'not-found', 'n' => 0];
        }
        if (strpos($text, '<') !== false) {
            foreach (['#<!--.*?-->#s', '#<script\b[^>]*>.*?</script>#is', '#<noscript\b[^>]*>.*?</noscript>#is', '#<template\b[^>]*>.*?</template>#is'] as $strip) {
                $stripped = preg_replace($strip, '', $text);
                if (is_string($stripped)) {
                    $text = $stripped;
                }
            }
        }
        $found = preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', $text, $cssUrls) ? $cssUrls[2] : [];
        if (preg_match_all('/' . self::openTag('img|source') . '/i', $text, $tags)) {
            foreach ($tags[0] as $tag) {
                if (!preg_match_all('/(?<![-\w])(src|srcset)\s*=\s*(["\'])(.*?)\2/is', $tag, $attributes, PREG_SET_ORDER)) {
                    continue;
                }
                foreach ($attributes as $attribute) {
                    $values = (strtolower($attribute[1]) === 'srcset') ? wpc_srcset_urls($attribute[3]) : [$attribute[3]];
                    foreach ((array) $values as $value) {
                        $value = trim((string) preg_replace('/\s+\d+(?:\.\d+)?[wx]$/', '', trim((string) $value)));
                        if ($value !== '') {
                            $found[] = $value;
                        }
                    }
                }
            }
        }
        $dir = strtolower((string) $dir);
        $files = [];
        foreach ($found as $url) {
            $parts = self::wpc_lcp_image_parts($url);
            if ($parts[0] !== $stem || ($dir !== '' && $parts[2] !== '' && $parts[2] !== $dir)) {
                continue;
            }
            if (is_string($strictDir) && ($strictDir === '' || self::wpc_lcp_bg_dir_id($url) !== $strictDir)) {
                continue;
            }
            $files[$parts[2] . '/' . $parts[1]][] = (string) $url;
        }
        if ($files === []) {
            return ['url' => '', 'why' => 'not-found', 'n' => 0];
        }
        if (count($files) > 1) {
            return ['url' => '', 'why' => 'renditions', 'n' => count($files)];
        }
        $urls = reset($files);
        return ['url' => (string) $urls[0], 'why' => '', 'n' => 1];
    }

    public static function wpc_lcp_hint_stem_url($html, $heroUrl, $hintDevice, $critFiles)
    {
        if (!self::wpc_lcp_stem_match_on()) {
            return '';
        }
        $devices = in_array($hintDevice, ['mobile', 'desktop'], true) ? [$hintDevice] : ['mobile', 'desktop'];
        $refused = function ($why, $n) use ($hintDevice) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('lcp-preload-stem-refused', '', '', ['dev' => $hintDevice, 'why' => $why, 'n' => (int) $n]);
            }
            return '';
        };
        $stem = '';
        $text = (string) $html;
        foreach ($devices as $device) {
            $hero = self::wpc_lcp_hero_stem(wps_ic_atf_observation::lcpElement($device), [(string) $heroUrl]);
            if ($hero['stem'] === '' || ($stem !== '' && $hero['stem'] !== $stem)) {
                return $refused($hero['stem'] === '' ? $hero['why'] : 'stems-differ', $hero['stem'] === '' ? $hero['n'] : 2);
            }
            $stem = $hero['stem'];
            if (is_array($critFiles) && !empty($critFiles[$device]) && is_string($critFiles[$device])) {
                $text .= "\n<style>" . (string) @file_get_contents($critFiles[$device]) . '</style>';
            }
        }
        $painted = self::wpc_lcp_stem_url($text, $stem, self::wpc_lcp_image_parts((string) $heroUrl)[2]);
        if ($painted['url'] === '') {
            return ($painted['why'] === 'not-found') ? '' : $refused($painted['why'], $painted['n']);
        }
        $pageUrl = html_entity_decode($painted['url'], ENT_QUOTES);
        if (!preg_match('#^https?://#i', $pageUrl) || !self::wpc_lcp_bg_url_allowed($pageUrl)) {
            return $refused('url', 1);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('lcp-preload-stem-match', '', '', ['dev' => $hintDevice, 'url' => substr($pageUrl, -120)]);
        }
        return $pageUrl;
    }

    public static function wpc_read_atf_glyphs($critDir)
    {

        if (function_exists('wpc_atf_glyphs_read')) {
            return wpc_atf_glyphs_read($critDir);
        }
        $dir = rtrim((string) $critDir, '/') . '/';
        foreach (['delay.json', 'lcp.json'] as $wpc_fn) {
            if (!@is_readable($dir . $wpc_fn)) { continue; }
            $j = json_decode((string) @file_get_contents($dir . $wpc_fn), true);
            if (!is_array($j)) { continue; }
            if (isset($j['atf_glyphs']) && is_array($j['atf_glyphs']) && !empty($j['atf_glyphs'])) {
                return $j['atf_glyphs'];
            }
            foreach ($j as $wpc_v) {
                if (is_array($wpc_v) && isset($wpc_v['atf_glyphs']) && is_array($wpc_v['atf_glyphs']) && !empty($wpc_v['atf_glyphs'])) {
                    return $wpc_v['atf_glyphs'];
                }
            }
        }
        return [];
    }

    private static function wpc_consent_policy($html, $variable)
    {
        $pattern = '~^\s*var\s+' . preg_quote($variable, '~') . '\s*=\s*\{~';
        $policies = [];
        $sources = [];
        $rules = new wps_ic_plan_rules([]);
        $rules->setDocumentBase($html);
        foreach (wps_ic_plan_rules::tags($html, 'script') as $at => $script) {
            if (!in_array(strtolower((string) ($script['attrs']['type'] ?? '')), ['', 'text/javascript', 'application/javascript'], true)) { continue; }
            if (isset($script['attrs']['src'])) {
                $sources[] = $rules->elementSource($script, $at, 'src');
                continue;
            }
            $js = substr($script['tag'], strlen($script['open']));
            if (preg_match($pattern, $js, $found) === 1) {
                $policies[] = self::wpc_consent_json($js, strlen($found[0]) - 1);
            }
        }
        if ($policies === []) {
            $budget = 1048576;
            foreach ($sources as $source) {
                $js = self::wpc_consent_local_script($source, $budget);
                if (preg_match($pattern, $js, $found) === 1) {
                    $policies[] = self::wpc_consent_json($js, strlen($found[0]) - 1);
                }
                if ($budget <= 0) { break; }
            }
        }
        return count($policies) === 1 ? $policies[0] : null;
    }

    private static function wpc_consent_local_script($url, &$budget)
    {
        if (!class_exists('wps_ic_asset_version') || !function_exists('wpc_loopback_url_origin')) { return ''; }
        if ($url === '' || wpc_loopback_url_origin($url) !== wpc_loopback_url_origin(home_url())) { return ''; }
        $parts = parse_url($url);
        if (isset($parts['user']) || isset($parts['pass']) || !preg_match('~\.js$~iD', $parts['path'] ?? '')) { return ''; }
        $file = wps_ic_asset_version::local_path($url);
        $size = $file === '' ? false : @filesize($file);
        if ($size === false || $size <= 0 || $size > min($budget, 262144)) { return ''; }
        $budget -= $size;
        return (string) @file_get_contents($file, false, null, 0, $size);
    }

    private static function wpc_consent_json($html, $start)
    {
        $depth = 0;
        $inString = false;
        for ($i = $start, $n = strlen($html); $i < $n; $i++) {
            $c = $html[$i];
            if ($inString) {
                if ($c === '\\') {
                    $i++;
                } elseif ($c === '"') {
                    $inString = false;
                }
            } elseif ($c === '"') {
                $inString = true;
            } elseif ($c === '{') {
                $depth++;
            } elseif ($c === '}' && --$depth === 0) {
                $policy = json_decode(substr($html, $start, $i - $start + 1), true);
                return is_array($policy) ? $policy : null;
            }
        }
        return null;
    }

    public static function wpc_consent_prefill($html)
    {
        if (!function_exists('wpc_policy_cohort') || (wpc_policy_cohort('banner_text_prefill') !== 1 && wpc_policy_cohort('consent_prefill') !== 1)
            || !class_exists('wps_ic_plan_rules') || !function_exists('json_decode')) {
            return $html;
        }
        if (stripos($html, 'cookieadmin_law_container') !== false) { $html = self::wpc_cookieadmin_prefill($html); }
        if (stripos($html, 'cmplz-cookiebanner-') !== false) { $html = self::wpc_complianz_prefill($html); }
        return $html;
    }

    private static function wpc_cookieadmin_prefill($html)
    {
        $policy = self::wpc_consent_policy($html, 'cookieadmin_policy');
        if ($policy === null || !empty($policy['hide_banner']) || !isset($policy['cookieadmin_layout']) || $policy['cookieadmin_layout'] === 'popup'
            || !is_string($policy['cookieadmin_layout']) || !preg_match('/^[A-Za-z0-9-]+$/', $policy['cookieadmin_layout'])) {
            return $html;
        }
        $classes = [];
        if (!empty($policy['cookieadmin_position'])) {
            if (!is_string($policy['cookieadmin_position'])) {
                return $html;
            }
            foreach (explode('_', $policy['cookieadmin_position']) as $part) {
                if (!preg_match('/^[A-Za-z0-9-]+$/', $part)) {
                    return $html;
                }
                $classes[] = 'cookieadmin_' . $part;
            }
        }
        $classes[] = 'cookieadmin_' . $policy['cookieadmin_layout'];
        $edits = [];
        foreach (['cookieadmin_notice_title', 'cookieadmin_notice'] as $key) {
            if (!isset($policy[$key]) || !is_string($policy[$key]) || preg_match('/<!--|<\/?(?:p|div|script|style|template|noscript|textarea|iframe|table|ul|ol|li|h[1-6]|form|section|article|header|footer|nav|main|aside|pre|button|plaintext|xmp|listing|noembed|noframes|title|math|svg)\b/i', $policy[$key])
                || preg_match_all('/\bid\s*=\s*["\']' . $key . '["\']/i', $html) !== 1 || preg_match_all('/\bclass\s*=\s*["\'][^"\']*(?<![\w-])' . $key . '(?![\w-])/i', $html) !== 0
                || !preg_match('/(<([a-z][a-z0-9]*)\b[^>]*\bid\s*=\s*["\']' . $key . '["\'][^>]*>)\s*<\/\2\s*>/i', $html, $el, PREG_OFFSET_CAPTURE)) {
                return $html;
            }
            $edits[$el[0][1]] = [strlen($el[0][0]), $el[1][0] . $policy[$key] . '</' . $el[2][0] . '>'];
        }
        if (preg_match_all('/<[a-z][a-z0-9]*\b[^>]*\bclass\s*=\s*(["\'])[^"\']*(?<![\w-])cookieadmin_law_container(?![\w-])[^"\']*\1[^>]*>/i', $html, $box, PREG_OFFSET_CAPTURE) !== 1
            || !preg_match('/\bclass\s*=\s*(["\'])([^"\']*)\1/i', $box[0][0][0], $cls, PREG_OFFSET_CAPTURE)) {
            return $html;
        }
        $tokens = preg_split('/\s+/', trim($cls[2][0]), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($classes as $class) {
            if (!in_array($class, $tokens, true)) {
                $tokens[] = $class;
            }
        }
        $edits[$box[0][0][1] + $cls[2][1]] = [strlen($cls[2][0]), implode(' ', $tokens)];
        krsort($edits);
        foreach ($edits as $at => $edit) {
            $html = substr($html, 0, $at) . $edit[1] . substr($html, $at + $edit[0]);
        }
        return $html;
    }

    private static function wpc_complianz_prefill($html)
    {
        $policy = self::wpc_consent_policy($html, 'complianz');
        $type = $policy['consenttype'] ?? null;
        $id = $policy['user_banner_id'] ?? null;
        if (!in_array($type, ['optin', 'optout'], true) || (!is_int($id) && !is_string($id)) || !preg_match('/^[1-9][0-9]*$/D', (string) $id)
            || !empty($policy['geoip']) || !empty($policy['a_b_testing']) || !empty($policy['disable_cookiebanner']) || !empty($policy['preview'])) {
            return $html;
        }
        $variant = $id . '-' . $type;
        $slots = ['cmplz-header-' . $variant => 'header', 'cmplz-message-' . $variant => 'message_' . $type];
        $tags = [];
        foreach (wps_ic_plan_rules::tags($html, 'div') as $at => $div) {
            $key = $div['attrs']['id'] ?? '';
            if ($key === 'cmplz-cookiebanner-' . $variant || isset($slots[$key])) { $tags[$key][$at] = $div; }
        }
        $box = $tags['cmplz-cookiebanner-' . $variant] ?? [];
        if (count($box) !== 1 || !preg_match('/(?:^|\s)cmplz-cookiebanner(?:\s|$)/', (string) (reset($box)['attrs']['class'] ?? ''))) { return $html; }
        $edits = [];
        foreach ($slots as $key => $field) {
            $value = $policy[$field] ?? null;
            if (is_array($value)) { $value = $value['text'] ?? null; }
            if (!is_string($value) || $value === '' || count($tags[$key] ?? []) !== 1
                || preg_match('~<!--|</?(?:div|script|style|template|noscript|textarea|iframe|object|embed|base|meta|plaintext|xmp|listing|noembed|noframes|title|math|svg)\b~i', $value)
                || (strpos($value, '<') !== false && (!function_exists('wp_kses_post') || wp_kses_post($value) !== $value))) { return $html; }
            $at = key($tags[$key]);
            if ($at <= key($box)) { return $html; }
            $start = $at + strlen(reset($tags[$key])['open']);
            if (preg_match('~\G(?:\s*|\{' . $field . '\})</div\s*>~i', $html, $match, 0, $start) !== 1) { return $html; }
            $end = strripos($match[0], '</div');
            $edits[$start] = [$end, nl2br($value)];
        }
        krsort($edits);
        foreach ($edits as $at => $edit) { $html = substr_replace($html, $edit[1], $at, $edit[0]); }
        return $html;
    }

    public static function wpc_consent_sheet_tokens()
    {
        return array_values(array_diff(wpc_consent_root_tokens(), array_map('strtolower', wpc_consent_family_tokens())));
    }

    public static function wpc_consent_sheet($s)
    {
        if (self::wpc_consent_family($s)) {
            return true;
        }
        foreach (self::wpc_consent_sheet_tokens() as $t) {
            if (stripos((string) $s, $t) !== false) {
                return true;
            }
        }
        return false;
    }

    public static function wpc_consent_family($s)
    {
        if (!class_exists('wps_ic_js_delay_v3', false) && defined('WPS_IC_DIR')) {
            foreach (['js_delay_v2', 'js_delay_v3'] as $wpcEngineFile) {
                if (is_readable(WPS_IC_DIR . 'classes/' . $wpcEngineFile . '.class.php')) {
                    include_once WPS_IC_DIR . 'classes/' . $wpcEngineFile . '.class.php';
                }
            }
        }
        foreach (wpc_consent_root_tokens(true) as $t) {
            if (stripos((string) $s, $t) !== false) {
                return true;
            }
        }
        return false;
    }

    public static function wpc_sel_addresses_one($sel, $meta = null, $leg = '', $verdicts = null)
    {
        if (is_array($meta) && array_key_exists('sel_unique', $meta)) {
            $serviceVerdict = (bool) $meta['sel_unique'];
            if (!$serviceVerdict && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('reserve-sel-refused', $leg, '', ['why' => 'service:false', 'sel' => substr((string) $sel, 0, 80)]);
            }
            return $serviceVerdict;
        }

        if (is_array($verdicts) && isset($verdicts[(string) $sel])) {
            $artifactVerdict = (bool) $verdicts[(string) $sel];
            if (!$artifactVerdict && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('reserve-sel-refused', $leg, '', ['why' => 'artifact:false', 'sel' => substr((string) $sel, 0, 80)]);
            }
            return $artifactVerdict;
        }
        if (strpos((string) $sel, '#') !== false) {
            return true;
        }

        if (preg_match('/(?:(?<![\w-])elementor-element-[a-f0-9]{6,8}(?![\w-])|(?<![\w-])et_pb_[a-z]+_\d+(?![\w-]))/i', (string) $sel)) {
            return true;
        }

        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('reserve-sel-refused', $leg, '', ['why' => 'unproven', 'sel' => substr((string) $sel, 0, 80)]);
        }
        return false;
    }

    public static function wpc_cls_reserve_style($critDir, $isMobile)
    {
        if (!apply_filters('wpc_cls_reserve', true)) {
            return '';
        }
        $dir = rtrim((string) $critDir, '/') . '/';

        $j = @is_readable($dir . 'delay.json') ? json_decode((string) @file_get_contents($dir . 'delay.json'), true) : [];
        if (!is_array($j)) {
            $j = [];
        }
        $device = $isMobile ? 'mobile' : 'desktop';
        $media  = $isMobile ? '(max-width: 767.98px)' : '(min-width: 768px)';

        $shifts = [];
        if (isset($j['cls'][$device]['shifts']) && is_array($j['cls'][$device]['shifts'])) {
            $shifts = $j['cls'][$device]['shifts'];
        } elseif (isset($j[$device]['cls_sources']) && is_array($j[$device]['cls_sources'])) {
            $shifts = $j[$device]['cls_sources'];
        }
        if (wps_ic_atf_observation::census_fallback($j)) {
            $shifts = [];
        }

        $selectorVerdicts = [];
        $harvestVerdicts = function ($node) use (&$harvestVerdicts, &$selectorVerdicts) {
            if (is_array($node)) {
                if (isset($node['sel']) && is_string($node['sel']) && $node['sel'] !== ''
                    && array_key_exists('sel_unique', $node)) {
                    $nodeSelector = $node['sel'];

                    if (!isset($selectorVerdicts[$nodeSelector]) || $selectorVerdicts[$nodeSelector]) {
                        $selectorVerdicts[$nodeSelector] = (bool) $node['sel_unique'];
                    }
                }
                foreach ($node as $childNode) {
                    if (is_array($childNode)) { $harvestVerdicts($childNode); }
                }
            }
        };
        $harvestVerdicts($j);

        $pageHasObservation = @is_readable($dir . 'lcp.json');
        if ($pageHasObservation) {
            foreach (wps_ic_atf_observation::selectorVerdicts() as $observedSelector => $observedVerdict) {
                if (!isset($selectorVerdicts[$observedSelector]) || $selectorVerdicts[$observedSelector]) {
                    $selectorVerdicts[$observedSelector] = $observedVerdict;
                }
            }
        }

        $selRx = '/^[A-Za-z0-9 _\-#.:\[\]=>+~()]+$/';
        $rules = [];
        foreach ($shifts as $s) {
            if (!is_array($s) || empty($s['reserve']) || !is_array($s['reserve'])) {
                continue;
            }
            $sel  = isset($s['sel']) ? trim((string) $s['sel']) : '';
            $type = isset($s['reserve']['type']) ? (string) $s['reserve']['type'] : '';
            $px   = isset($s['reserve']['px']) ? $s['reserve']['px'] : null;
            if ($sel === '' || strlen($sel) > 200 || !preg_match($selRx, $sel)) {
                continue;
            }

            if (array_key_exists('sel_unique', $s) && !$s['sel_unique']) {
                continue;
            }

            if (!self::wpc_sel_addresses_one($sel, $s, 'shifts', $selectorVerdicts)) {
                continue;
            }
            if ($type !== 'min-height') {
                continue;
            }
            if (!is_numeric($px)) {
                continue;
            }
            $px = (int) round((float) $px);
            if ($px < 24 || $px > 2000) {
                continue;
            }
            $rules[] = $sel . '{min-height:' . $px . 'px}';
            if (count($rules) >= 12) {
                break;
            }
        }

        $concealMax = function_exists('wpc_lever_num') ? wpc_lever_num('atf_conceal_max', 12, 12, 48, $device) : 12;
        $concealHeightMax = function_exists('wpc_lever_num') ? wpc_lever_num('atf_conceal_h_max', 600, 600, 1600, $device) : 600;
        if (count($rules) < $concealMax && $pageHasObservation) {
            foreach (wps_ic_atf_observation::concealedBoxes($device) as $concealedBox) {
                $csel = $concealedBox['sel'];
                $ch   = $concealedBox['height'];
                if (strlen($csel) > 200 || !preg_match($selRx, $csel)) {
                    continue;
                }

                $ch = (int) round($ch);
                if ($ch < 10 || $ch > $concealHeightMax) {
                    continue;
                }

                $fixedChromeType = '';
                if (preg_match('/(?:\.uicore-header-wrapper|#wrapper-navbar)(?![\w-])/', $csel)) {
                    $fixedChromeType = 'uicore-header';
                } elseif (preg_match('/\belementor-(\d{2,10})\b/', $csel, $templateIdMatch) && function_exists('get_post_meta')) {
                    $templateType = (string) get_post_meta((int) $templateIdMatch[1], '_elementor_template_type', true);
                    if ($templateType === 'header' || $templateType === 'popup') {
                        $fixedChromeType = $templateType;
                    }
                }
                if ($fixedChromeType !== '') {
                    if (function_exists('wpc_cache_first_log') && function_exists('get_transient') && !get_transient('wpc_clsrh281')) {
                        set_transient('wpc_clsrh281', 1, 3600);
                        wpc_cache_first_log('cls-reserve-header-skip', '', '', ['sel' => $csel, 'type' => $fixedChromeType]);
                    }
                    continue;
                }
                $rules[] = $csel . '{min-height:' . $ch . 'px}';
                if (count($rules) >= $concealMax) {
                    break;
                }
            }
        }

        $prescriptionRules = [];
        $prescriptionsRaw = @is_readable($dir . 'prescriptions.json') ? (string) @file_get_contents($dir . 'prescriptions.json') : '';

        $artifactVersionTag = $prescriptionsRaw !== '' ? substr(md5($prescriptionsRaw), 0, 12) : '';
        if ($prescriptionsRaw !== '' && apply_filters('wpc_prescriptions_reserve', true)) {
            $prescriptionsJson = json_decode($prescriptionsRaw, true);
            if (is_array($prescriptionsJson) && isset($prescriptionsJson['prescriptions']) && is_array($prescriptionsJson['prescriptions'])) {
                $seenSelectors = [];
                foreach ($rules as $existingRule) {
                    $seenSelectors[strtolower((string) substr($existingRule, 0, (int) strpos($existingRule, '{')))] = 1;
                }
                $knownClasses = function_exists('wpc_presc_known_classes') ? wpc_presc_known_classes() : [];

                static $notUniqueIds = null;
                if ($notUniqueIds === null) {
                    $notUniqueIds = (function_exists('wpc_presc_notuniq_get')) ? wpc_presc_notuniq_get()
                        : (function ($j) {
                            $o = [];
                            if (is_array($j)) {
                                foreach ($j as $k => $v) {
                                    if (is_array($v) && (string) ($v['skipped'] ?? '') === 'not-unique') { $o[strtolower((string) $k)] = 1; }
                                }
                            }
                            return $o;
                        })(function_exists('get_option') ? get_option('wpc_presc_journal') : null);
                }
                foreach ($prescriptionsJson['prescriptions'] as $prescription) {
                    if (count($prescriptionRules) >= 8) {
                        break;
                    }
                    if (!is_array($prescription) || !empty($prescription['applied_by_service'])) {
                        continue;
                    }
                    if (!isset($prescription['fix']['type']) || strtolower((string) $prescription['fix']['type']) !== 'reserve-rect') {
                        continue;
                    }
                    if (!isset($prescription['verified_unique']) || $prescription['verified_unique'] !== true) {
                        continue;
                    }
                    $prescriptionId = isset($prescription['id']) ? strtolower((string) $prescription['id']) : '';
                    $prescriptionClass = isset($prescription['class']) ? strtolower((string) $prescription['class']) : '';
                    if (!preg_match('/^[a-f0-9]{6,40}$/', $prescriptionId)
                        || (!empty($knownClasses) && !in_array($prescriptionClass, $knownClasses, true))) {
                        continue;
                    }
                    if (isset($notUniqueIds[$prescriptionId])
                        && ($notUniqueIds[$prescriptionId] === 1 || (string) $notUniqueIds[$prescriptionId] === $artifactVersionTag)) {
                        continue; 

                    }
                    $reserveSelector = isset($prescription['fix']['payload']['sel']) ? trim((string) $prescription['fix']['payload']['sel']) : '';
                    $reserveHeightPx  = isset($prescription['fix']['payload']['min_height_px']) ? $prescription['fix']['payload']['min_height_px'] : null;
                    if ($reserveSelector === '' || strlen($reserveSelector) > 400 || !preg_match($selRx, $reserveSelector) || !is_numeric($reserveHeightPx)) {
                        continue;
                    }
                    $reserveHeightPx = (int) round((float) $reserveHeightPx);
                    if ($reserveHeightPx < 24 || $reserveHeightPx > 2000) {
                        continue;
                    }

                    if (isset($prescription['width']) && is_numeric($prescription['width'])
                        && ($isMobile ? (int) $prescription['width'] >= 768 : (int) $prescription['width'] < 768)) {
                        continue;
                    }
                    if (isset($seenSelectors[strtolower($reserveSelector)])) {
                        continue; 
                    }
                    $seenSelectors[strtolower($reserveSelector)] = 1;
                    $prescriptionRules[] = ['i' => $prescriptionId, 's' => $reserveSelector, 'r' => $reserveSelector . '{min-height:' . $reserveHeightPx . 'px}'];
                }
            }
        }

        if (empty($rules) && empty($prescriptionRules)) {
            return '';
        }
        $reserveMarkup = '';
        if (!empty($rules)) {
            $reserveMarkup .= "\r\n" . '<style id="wpc-cls-reserve">@media ' . $media . '{' . implode('', $rules) . '}</style>';
        }
        if (!empty($prescriptionRules)) {
            $prescriptionStyleId = 'wpc-presc-reserve-' . ($isMobile ? 'm' : 'd');
            $prescriptionCss = '';
            foreach ($prescriptionRules as $prescriptionEntry) {
                $prescriptionCss .= $prescriptionEntry['r'];
            }
            $ajaxUrl = function_exists('admin_url') ? admin_url('admin-ajax.php') : '/wp-admin/admin-ajax.php';
            $critRoot = defined('WPS_IC_CRITICAL') ? rtrim((string) WPS_IC_CRITICAL, '/') . '/' : '';
            $pageKey  = ($critRoot !== '' && strpos($dir, $critRoot) === 0) ? trim(substr($dir, strlen($critRoot)), '/') : '';
            $prescReportNonce = function_exists('wpc_delay_report_nonce') ? wpc_delay_report_nonce() : '';
            $prescBeacon = (function_exists('wpc_lever_test_active') && wpc_lever_test_active()) ? '' :
                'if(bad.length){var bi=[],k;for(k=0;k<bad.length&&k<4;k++)bi.push(bad[k].i);'
                . 'try{navigator.sendBeacon&&navigator.sendBeacon(' . wp_json_encode($ajaxUrl) . ',new URLSearchParams({action:"wpc_presc_seen",id:bi.jo' . 'in(","),skipped:"not-unique",av:' . wp_json_encode($artifactVersionTag) . ',k:' . wp_json_encode($pageKey)
                . ($prescReportNonce !== '' ? ',rn:' . wp_json_encode($prescReportNonce) : '') . '}))}catch(e){}}';
            $reserveMarkup .= "\r\n" . '<style id="' . $prescriptionStyleId . '">@media ' . $media . '{' . $prescriptionCss . '}</style>'

                . '<script id="wpc-presc-guard-' . ($isMobile ? 'm' : 'd') . '">(function(){var T=Date.now(),L=T,O=null;'
                . 'try{O=new MutationObserver(function(){L=Date.now()});O.observe(document.documentElement,{childList:!0,subtree:!0})}catch(e){}'
                . 'var F=function(){try{'
                . 'if(Date.now()-T>12e3){O&&O.disconnect();return}'
                . 'if(!document.body||Date.now()-L<600){setTimeout(F,700);return}'
                . 'O&&O.disconnect();'
                . 'var s=document.getElementById(' . wp_json_encode($prescriptionStyleId) . ');if(!s)return;'
                . 'if(window.matchMedia&&!window.matchMedia(' . wp_json_encode($media) . ').matches)return;'
                . 'var m=' . wp_json_encode(array_values($prescriptionRules)) . ',keep=[],bad=[],i,c;'
                . 'for(i=0;i<m.length;i++){try{c=document.querySelectorAll(m[i].s).length}catch(e){c=1}'
                . 'if(c>1)bad.push(m[i]);else if(c!==0)keep.push(m[i])}'
                . 'if(keep.length===m.length)return;'
                . 'var css="",j;for(j=0;j<keep.length;j++)css+=keep[j].r;'
                . 's.textContent=css?"@media "+' . wp_json_encode($media) . '+"{"+css+"}":"";'
                . $prescBeacon
                . '}catch(e){}};'
                . 'setTimeout(F,2500)})();</script>';
        }
        return $reserveMarkup;
    }

    public static function wpc_trim_preset_vars($crit, $usageHaystack)
    {
        if (!is_string($crit) || $crit === '' || strpos($crit, '--wp--preset--') === false) {
            return $crit;
        }
        if (function_exists('apply_filters') && !apply_filters('wpc_trim_preset_vars', true)) {
            return $crit;
        }
        try {
            $used = [];
            if (preg_match_all('/var\(\s*(--wp--preset--[a-z0-9_-]+)/i', (string) $usageHaystack, $um)) {
                foreach ($um[1] as $u) {
                    $used[strtolower($u)] = 1;
                }
            }
            $out = preg_replace_callback('/(--wp--preset--[a-z0-9_-]+)\s*:\s*[^;{}]*;?/i', function ($m) use ($used) {
                return isset($used[strtolower($m[1])]) ? $m[0] : '';
            }, $crit);
            return (is_string($out) && $out !== '') ? $out : $crit;
        } catch (\Throwable $e) {
            return $crit;
        }
    }

    public static function wpc_trim_crit_fontface($crit, $critDir)
    {
        if (!is_string($crit) || $crit === '' || stripos($crit, '@font-face') === false
            || !apply_filters('wpc_crit_fontface_trim', true)) {
            return $crit;
        }
        $ag = self::wpc_read_atf_glyphs($critDir);
        if (empty($ag)) {
            return $crit;
        }
        $keys = array_keys($ag);
        if (empty($keys) || !is_string($keys[0])) { $keys = array_values($ag); }
        $usedFam = []; $usedWt = [];
        foreach ($keys as $k) {
            if (!is_string($k) || strpos($k, '|') === false) { continue; }
            $p   = explode('|', strtolower($k));
            $fam = trim($p[0]);
            $wt  = isset($p[1]) ? preg_replace('/[^0-9]/', '', $p[1]) : '';
            if ($fam === '') { continue; }
            $usedFam[$fam] = 1;
            if ($wt !== '') { $usedWt[$fam][$wt] = 1; }
        }
        if (empty($usedFam)) {
            return $crit;
        }

        $keptFam = [];
        if (preg_match_all('/@font-face\s*\{[^}]*\}/is', $crit, $wpc_all)) {
            foreach ($wpc_all[0] as $wpc_f) {
                if (strpos($wpc_f, 'data:font/woff2;base64') !== false) { continue; }
                if (!preg_match('/font-family\s*:\s*[\'"]?([^;\'"}]+)/i', $wpc_f, $wpc_fm)) { continue; }
                $wpc_fam = strtolower(trim($wpc_fm[1]));
                if (!isset($usedFam[$wpc_fam]) || empty($usedWt[$wpc_fam])) { continue; }
                if (preg_match('/font-weight\s*:\s*\d+\s+\d+/i', $wpc_f)) { $keptFam[$wpc_fam] = 1; continue; }
                $wpc_w = preg_match('/font-weight\s*:\s*(\d+)/i', $wpc_f, $wpc_wm) ? $wpc_wm[1] : '400';
                if (isset($usedWt[$wpc_fam][$wpc_w])) { $keptFam[$wpc_fam] = 1; }
            }
        }
        $trimmed = 0;
        $out = preg_replace_callback('/@font-face\s*\{[^}]*\}/is', function ($m) use ($usedFam, $usedWt, $keptFam, &$trimmed) {
            $f = $m[0];
            if (strpos($f, 'data:font/woff2;base64') !== false) { return $m[0]; } 
            if (!preg_match('/font-family\s*:\s*[\'"]?([^;\'"}]+)/i', $f, $fm)) { return $m[0]; }
            $fam = strtolower(trim($fm[1]));
            if ($fam === '' || !isset($usedFam[$fam])) { return $m[0]; }
            if (empty($usedWt[$fam]) || empty($keptFam[$fam])) { return $m[0]; }
            if (preg_match('/font-weight\s*:\s*\d+\s+\d+/i', $f)) { return $m[0]; }
            $wt = preg_match('/font-weight\s*:\s*(\d+)/i', $f, $wm) ? $wm[1] : '400';
            if (isset($usedWt[$fam][$wt])) {
                return $m[0];
            }
            $trimmed++;
            return '';
        }, $crit);

        if ($trimmed > 0 && is_string($out) && function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('crit-fontface-trimmed', ['dropped' => $trimmed], true);
        }
        return is_string($out) ? $out : $crit;
    }

    public static function wpc_phone_hero_blob_url($blob, array $phone)
    {
        $key = wps_ic_image_preload_set::imageKey(isset($phone['src']) ? $phone['src'] : '');
        if ($key === '' || !preg_match_all('#url\(\s*["\']?([^"\')\s]+)["\']?\s*\)#i', (string) $blob, $found, PREG_SET_ORDER)) {
            return [];
        }
        foreach ($found as $candidate) {
            if (stripos($candidate[1], 'data:') !== 0 && wps_ic_image_preload_set::imageKey($candidate[1]) === $key) {
                return $candidate;
            }
        }
        return [];
    }

    public static function wpc_lcp_rung_synth_on()
    {
        return self::cdn_on() && (!function_exists('wpc_cdn_drives_images') || wpc_cdn_drives_images())
            && class_exists('wps_ic_atf_observation') && wps_ic_atf_observation::heroFold()
            && apply_filters('wpc_lcp_rung_synth', true);
    }

    public static function wpc_rung_zone_lane($url)
    {
        $url = (string) $url;
        return self::wpc_lcp_rung_synth_on()
            && (!self::wpc_lcp_bg_path_exact_on() || self::wpc_lcp_rung_synth_path_ok($url))
            && self::isImage($url) && !self::isExcluded($url) && !self::isExcludedFrom('cdn', $url);
    }

    public static function wpc_phone_hero_rung($cssUrl, array $phone)
    {
        $width = isset($phone['w']) ? (int) $phone['w'] : 0;
        if ($width < 64 || !self::wpc_rung_zone_lane($cssUrl)
            || !preg_match('#^(https?://[^\s"\')]+)\.(webp|avif|jpe?g|png)$#i', (string) $cssUrl, $parts)) {
            return '';
        }
        $meta = null;
        if (isset($phone['src']) && function_exists('attachment_url_to_postid') && function_exists('wp_get_attachment_metadata')) {
            $attachment = (int) attachment_url_to_postid((string) $phone['src']);
            $meta = $attachment > 0 ? wp_get_attachment_metadata($attachment) : null;
        }
        $base = $parts[1];
        $name = basename($base);
        if (preg_match('#-\d+x\d+$#', $name)) {
            $stem = (is_array($meta) && !empty($meta['file'])) ? (string) preg_replace('#\.[^./]+$#', '', basename((string) $meta['file'])) : '';
            if ($stem === '' || !preg_match('#^' . preg_quote($stem, '#') . '-\d+x\d+$#', $name)) {
                return '';
            }
            $base = substr($base, 0, -strlen($name)) . $stem;
        }
        $naturalW = (is_array($meta) && !empty($meta['width'])) ? (int) $meta['width'] : 0;
        $naturalH = (is_array($meta) && !empty($meta['height'])) ? (int) $meta['height'] : 0;
        if ($naturalW > 0 && $naturalW <= $width) {
            return '';
        }
        if (function_exists('wpc_image_names_nw') && wpc_image_names_nw() && function_exists('wpc_v2_adaptive_variant_suffix')
            && (in_array(strtolower($parts[2]), ['webp', 'avif'], true) || (function_exists('wpc_image_plain_on') && wpc_image_plain_on()))) {
            $suffix = wpc_v2_adaptive_variant_suffix($width, $meta);
        } elseif ($naturalW > 0 && $naturalH > 0) {
            $suffix = '-' . $width . 'x' . (int) round($width * $naturalH / $naturalW);
        } else {
            return '';
        }
        return $base . $suffix . '.' . $parts[2];
    }

    public static function wpc_lcp_bg_rung_url($url, $target = 0, &$originOut = null)
    {
        static $memo = [];
        $originOut = [];
        $url = (string) $url;
        if ($url === '' || !apply_filters('wpc_lcp_bg_rung', true)) {
            return '';
        }
        $fitWidth = 0;
        if (!($target > 0)) {
            $legacyTarget = (int) apply_filters('wpc_lcp_bg_mobile_rung', 828);
            if ($legacyTarget === 828 && class_exists('wps_ic_atf_observation') && wps_ic_atf_observation::bgRungFitOn()) {
                $fitWidth = wps_ic_atf_observation::lcpBoxWidth('mobile', $url);
            }
            $target = $legacyTarget;
        }
        $target = (int) $target;
        $key = $url . '|' . $target . '|' . $fitWidth;
        if (isset($memo[$key])) {
            $originOut = $memo[$key][1];
            return $memo[$key][0];
        }
        $memo[$key] = ['', []];
        if ($target <= 0 || !function_exists('attachment_url_to_postid') || !function_exists('wp_get_attachment_metadata')) {
            return '';
        }
        $q = (string) parse_url($url, PHP_URL_QUERY);
        $path = (string) parse_url($url, PHP_URL_PATH);
        $up = strpos($path, '/wp-content/uploads/');
        if ($up === false || !preg_match('#^(.*/)([^/]+)\.(avif|webp|jpe?g|png)$#i', $path, $pm)) {
            return '';
        }
        if (preg_match('/-\d{2,4}x\d{2,4}$/', $pm[2])) {
            return '';
        }
        $src_ext = '';
        if ($q !== '' && preg_match('/(?:^|&)src=(jpe?g|png)(?:&|$)/i', $q, $qm)) {
            $src_ext = strtolower($qm[1]);
        }
        $orig_ext = $src_ext !== '' ? $src_ext : strtolower($pm[3]);
        if (!in_array($orig_ext, ['jpg', 'jpeg', 'png'], true)) {
            return '';
        }
        $home = function_exists('home_url') ? rtrim((string) home_url(), '/') : '';
        if ($home === '') {
            return '';
        }
        $origin = $home . substr($path, $up);
        $origin = (string) preg_replace('/\.(avif|webp|jpe?g|png)$/i', '.' . $orig_ext, $origin);
        $att = (int) attachment_url_to_postid($origin);
        if ($att <= 0) {
            return '';
        }
        $meta = wp_get_attachment_metadata($att);
        if (!is_array($meta) || empty($meta['width']) || (int) $meta['width'] <= $target || empty($meta['sizes']) || !is_array($meta['sizes'])) {
            return '';
        }
        $registered = [];

        $originBase = (string) preg_replace('/\.[^.\/]+$/', '', (string) parse_url($origin, PHP_URL_PATH));
        foreach ($meta['sizes'] as $sz) {
            if (!is_array($sz) || empty($sz['width']) || empty($sz['height'])) {
                continue;
            }
            if (!self::wpc_natural_rung_on_disk($originBase, (int) $sz['width'], (int) $sz['height'], $orig_ext)) {
                continue;
            }
            if (!isset($registered[(int) $sz['width']])) {
                $registered[(int) $sz['width']] = (int) $sz['height'];
            }
        }
        $smallestFrom = static function ($floor) use ($registered) {
            $found = 0;
            foreach ($registered as $w => $h) {
                if ($w >= $floor && ($found === 0 || $w < $found)) {
                    $found = $w;
                }
            }
            return $found;
        };
        $best = 0;
        if ($fitWidth > 0) {
            $best = $smallestFrom($fitWidth * 2);
            if ($best > 0) {
                $under = 0;
                foreach ($registered as $w => $h) {
                    if ($w < $best && $w >= (int) ceil($fitWidth * 1.75) && $w > $under) {
                        $under = $w;
                    }
                }
                $best = $under > 0 ? $under : $best;
            }
        }
        if ($best === 0) {
            $best = $smallestFrom($target);
        }
        $best_h = $best > 0 ? $registered[$best] : 0;
        if ($best <= 0 || $best >= (int) $meta['width']) {
            return '';
        }
        $out = substr($url, 0, strpos($url, $path)) . $pm[1] . $pm[2] . '-' . $best . 'x' . $best_h
            . '.' . $pm[3] . ($q !== '' ? '?' . $q : '');
        $memo[$key] = [$out, ['was' => $origin, 'to' => (string) preg_replace('/\.[^.\/]+$/', '', $origin) . '-' . $best . 'x' . $best_h . '.' . $orig_ext]];
        $originOut = $memo[$key][1];
        return $out;
    }

    public static function wpc_lcp_autoderive_bg($html, $critBlob)
    {
        if (!is_string($html) || $html === '' || !apply_filters('wpc_lcp_autoderive', true)) {
            return null;
        }

        $off = PREG_OFFSET_CAPTURE | PREG_SET_ORDER;
        if (!preg_match_all('/class="[^"]*elementor-element-([0-9a-f]{4,})[^"]*"[^>]*data-element_type="container"[^>]*data-settings="([^"]*background_background[^"]*classic[^"]*)"/i', $html, $mm, $off)
            && !preg_match_all('/class="[^"]*elementor-element-([0-9a-f]{4,})[^"]*"[^>]*data-settings="([^"]*background_background[^"]*classic[^"]*)"/i', $html, $mm, $off)) {
            return null;
        }

        $bodyPos   = class_exists('wps_ic_js_delay_v3') ? wps_ic_js_delay_v3::wpc_real_body_offset($html) : stripos($html, '<body');
        $bodyStart = ($bodyPos !== false) ? $bodyPos : 0;
        $bodyLen   = strlen($html) - $bodyStart;
        $id = '';
        foreach ($mm as $m) {

            if (preg_match('/menu|navbar|nav-|site-header|elementor-location-header|sticky-header/i', $m[0][0])) {
                continue;
            }

            $before   = substr($html, 0, $m[0][1]);
            $navOpen  = max((int) strripos($before, '<header'), (int) strripos($before, '<nav'));
            $navClose = max((int) strripos($before, '</header'), (int) strripos($before, '</nav'));
            if ($navOpen > 0 && $navOpen > $navClose) {
                continue;
            }

            if ($bodyLen > 0 && ($m[0][1] - $bodyStart) > (int) ($bodyLen * 0.55)) {
                continue;
            }
            $id = $m[1][0];
            break;
        }
        if ($id === '') {
            return null;
        }
        $sel = '.elementor-element-' . $id;

        $rx  = '/\.elementor-element-' . preg_quote($id, '/') . '(?![0-9a-fx])[^{]*\{[^}]*background-image\s*:\s*url\(\s*["\']?([^"\')\s]+\.(?:jpe?g|png|webp|avif|svg)(?:[?#][^"\')\s]*)?)["\']?\s*\)/i';
        $url = '';
        if (is_string($critBlob) && $critBlob !== '' && preg_match($rx, $critBlob, $cm)) {
            $url = $cm[1];
        } elseif (preg_match($rx, $html, $hm)) {
            $url = $hm[1];
        }
        if ($url === '') {
            return null;
        }
        return ['type' => 'bg', 'url' => $url, 'sel' => $sel, 'css_w' => 0, 'css_h' => 0];
    }

    public static function logo_rightsize($html, $ctx = null)
    {
        if (!is_string($html) || $html === '' || stripos($html, 'logo') === false
            || !apply_filters('wpc_logo_rightsize', true)) {
            return $html;
        }

        $logoDims = function ($tag) use ($ctx) {
            $src = preg_match('/\ssrc="([^"]*)"/i', $tag, $sm) ? $sm[1] : '';
            $class = preg_match('/\sclass="([^"]*)"/i', $tag, $cm) ? $cm[1] : '';
            $style = preg_match('/\sstyle="([^"]*)"/i', $tag, $stm) ? $stm[1] : '';
            $dims = ($ctx !== null && isset($ctx->imageSizing))
                ? $ctx->imageSizing->dimsFor($src, $class, true, $style)
                : (class_exists('wps_ic_image_sizing') ? wps_ic_image_sizing::fileDims($src, $class, true, $style) : null);
            return $dims === null ? [0, 0] : [(int) round($dims['w']), (int) round($dims['h'])];
        };
        $loadingFlipped = 0;
        $out = preg_replace_callback('/' . self::IMG_TAG . '/i', function ($m) use ($logoDims, &$loadingFlipped) {
            $tag = $m[0];

            if (stripos($tag, 'data-wpc-nd') !== false || stripos($tag, 'data-wpc-md') !== false) {
                return $tag;
            }

            if (!preg_match('/\s(?:src|srcset)="[^"]*logo[^"]*"/i', $tag)) {
                return $tag;
            }
            if (stripos($tag, 'srcset=') === false) {
                return $tag;
            }
            $over = (stripos($tag, 'loading="eager"') !== false)
                || (stripos($tag, 'fetchpriority="high"') !== false)
                || preg_match('/sizes="[^"]*100vw[^"]*"/i', $tag);
            if (!$over) {

                if (!preg_match('/\bwidth\s*=\s*["\']?\d+/i', $tag) || !preg_match('/\bheight\s*=\s*["\']?\d+/i', $tag)) {
                    list($logoWidth, $logoHeight) = $logoDims($tag);
                    if ($logoWidth > 0 && $logoHeight > 0) {
                        $sizedTag = preg_replace('/<img\b/i', '<img width="' . $logoWidth . '" height="' . $logoHeight . '"', $tag, 1);
                        if (is_string($sizedTag)) { return $sizedTag; }
                    }
                }
                return $tag;
            }
            if (stripos($tag, 'id="wpc-lcp') !== false) {
                return $tag;
            }

            if (class_exists('wps_ic_lazy_verdict') && wps_ic_lazy_verdict::listMatches($tag,
                    preg_match('/\ssrc="([^"]*)"/i', $tag, $listSrcMatch) ? $listSrcMatch[1] : '')) {
                return $tag;
            }

            $wpc_lw = preg_match('/\bwidth\s*=\s*["\']?(\d+)/i', $tag, $widthMatch) ? (int) $widthMatch[1] : 0;
            $wpc_lh = preg_match('/\bheight\s*=\s*["\']?(\d+)/i', $tag, $heightMatch) ? (int) $heightMatch[1] : 0;
            $wpc_inject_dims = '';
            if ($wpc_lw <= 0 || $wpc_lh <= 0) {
                list($logoWidth, $logoHeight) = $logoDims($tag);
                if ($logoWidth > 0 && $logoHeight > 0) {
                    $wpc_inject_dims = ' width="' . $logoWidth . '" height="' . $logoHeight . '"';
                } else {
                    return $tag;
                }
            }
            $held = [];
            $o = self::maskValues($tag, $held);
            if (!preg_match('/\bloading="lazy"/i', $o)) {
                $loadingFlipped++;
            }
            $o = preg_replace('/\bloading="[^"]*"/i', 'loading="lazy"', $o, 1, $lc);
            if ($lc === 0) {
                $o = preg_replace('/<img\b/i', '<img loading="lazy"', $o, 1);
            }
            $o = preg_replace('/\s*fetchpriority="[^"]*"/i', '', $o);
            if (preg_match('/\bsizes="([^"]*)"/i', $o, $sizesMatch)) {

                $lazySizes = (stripos($sizesMatch[1], 'auto') === false && trim($sizesMatch[1]) !== '')
                    ? 'auto, ' . $sizesMatch[1] : 'auto';
                $o = preg_replace('/\bsizes="[^"]*"/i', 'sizes="' . str_replace('$', '\\$', $lazySizes) . '"', $o, 1);
            } else {
                $o = preg_replace('/\bsrcset=/i', 'sizes="auto" srcset=', $o, 1);
            }
            if ($wpc_inject_dims !== '') {
                $o = preg_replace('/<img\b/i', '<img' . $wpc_inject_dims, $o, 1);
            }
            return is_string($o) ? self::unmaskValues($o, $held) : $tag;
        }, $html);

        if ($loadingFlipped > 0 && function_exists('wpc_belt_receipt')) {
            wpc_belt_receipt('logo-rightsize-loading', ['n' => $loadingFlipped]);
        }
        return is_string($out) ? $out : $html;
    }

    public static function wpc_lcp_repair_cio_transform($basename)
    {
        if (!defined('WPS_IC_CSS') || $basename === '' || !is_dir(WPS_IC_CSS)
            || !apply_filters('wpc_lcp_repair_cio', true)) {
            return 0;
        }
        $files = (array) wpc_glob(rtrim(WPS_IC_CSS, '/') . '/*.css');
        if (count($files) > 200) {
            usort($files, function ($a, $b) { return @filemtime($b) <=> @filemtime($a); });
            $files = array_slice($files, 0, 200);
        }
        $rx = '#https?://[a-z0-9.-]+/(?:q:[a-z0-9]+/)?r:\d+/wp:\d+/w:1/u:(https?://[^"\'()\s]*' . preg_quote($basename, '#') . ')#i';
        $n  = 0;
        foreach ($files as $f) {
            $c = @file_get_contents($f);
            if (!is_string($c) || stripos($c, $basename) === false || stripos($c, '/w:1/u:') === false) {
                continue;
            }
            $r = preg_replace($rx, '$1', $c);
            if (is_string($r) && $r !== $c) {
                $tmp = $f . '.tmp-' . wpc_tmp_token();
                if (wpc_fs_put($tmp, $r) !== false && @rename($tmp, $f)) {
                    $n++;
                } else {
                    @unlink($tmp);
                }
            }
        }
        return $n;
    }

    public static function wpc_lcp_heal_budget_ok()
    {
        $b = get_option('wpc_lcp_heal_budget');
        $h = (int) floor(time() / 3600);
        if (!is_array($b) || (int) ($b['h'] ?? 0) !== $h) {
            $b = ['h' => $h, 'n' => 0];
        }
        if ((int) $b['n'] >= 30) {
            return false;
        }
        $b['n'] = (int) $b['n'] + 1;
        update_option('wpc_lcp_heal_budget', $b, false);
        return true;
    }

    public static function wpc_lcp_painted_form($basename, $cleanUrl)
    {
        if (!defined('WPS_IC_CSS') || $basename === '' || !is_dir(WPS_IC_CSS)) {
            return '';
        }
        $wantId = self::wpc_lcp_bg_path_exact_on() ? self::wpc_lcp_bg_file_id($cleanUrl) : '';
        if (self::wpc_lcp_bg_path_exact_on() && $wantId === '') {
            return '';
        }
        $tkey = 'wpc_painted_' . substr(md5(($wantId !== '' ? 'pe1|' . $wantId : $basename) . '|' . (string) get_option('css_hash')), 0, 24);
        $hit  = get_transient($tkey);
        if (is_string($hit)) {
            return $hit === (string) $cleanUrl ? '' : $hit;
        }

        $wpc_psw = (int) get_option('wpc_painted_sweep_at');
        if (time() - $wpc_psw < 60) {
            return '';
        }
        update_option('wpc_painted_sweep_at', time(), false);
        $found = '';
        $n     = 0;
        foreach ((array) wpc_glob(rtrim(WPS_IC_CSS, '/') . '/*.css') as $f) {
            if ($n++ > 120) {
                break;
            }
            $c = @file_get_contents($f);
            if (!is_string($c) || stripos($c, $basename) === false) {
                continue;
            }
            if ($wantId !== '') {
                if (preg_match_all('#url\(\s*["\']?([^"\')\s]*' . preg_quote($basename, '#') . '(?:\?[^"\')\s]*)?)["\']?\s*\)#i', $c, $all)) {
                    foreach ($all[1] as $raw) {
                        $u = html_entity_decode($raw);
                        if (self::wpc_lcp_bg_file_id($u) !== $wantId) {
                            continue;
                        }
                        if (strpos($u, '/w:1/u:') !== false || strpos($u, '/u:http') !== false) {
                            $found = $u;
                            break 2;
                        }
                        if ($found === '') {
                            $found = $u;
                        }
                    }
                }
                continue;
            }
            if (preg_match('#url\(\s*["\']?([^"\')\s]*' . preg_quote($basename, '#') . '(?:\?[^"\')\s]*)?)["\']?\s*\)#i', $c, $m)) {
                $u = html_entity_decode($m[1]);
                if (strpos($u, '/w:1/u:') !== false || strpos($u, '/u:http') !== false) {
                    $found = $u;
                    break;
                }
                if ($found === '') {
                    $found = $u;
                }
            }
        }
        set_transient($tkey, $found, 6 * HOUR_IN_SECONDS);
        return ($found === (string) $cleanUrl) ? '' : $found;
    }

    public static function wpc_lcp_sized_sibling($cssUrl, $needW, $needH)
    {
        $needW = (int) $needW;
        $needH = (int) $needH;
        if ($needW < 1 || !is_string($cssUrl) || $cssUrl === '') {
            return '';
        }
        $path = (string) parse_url($cssUrl, PHP_URL_PATH);
        $upos = stripos($path, '/wp-content/uploads/');
        if ($upos === false) {
            return '';
        }
        $file = basename($path);
        if (!preg_match('/^(.+)\.(webp|avif|png|jpe?g)$/i', $file, $fm)) {
            return '';
        }
        if (preg_match('/-\d+x\d+$/', $fm[1])) {
            return '';
        }
        if (!function_exists('wp_get_upload_dir')) {
            return '';
        }
        $up  = wp_get_upload_dir();
        $rel = substr($path, $upos + strlen('/wp-content/uploads/'));
        $dir = rtrim((string) $up['basedir'], '/') . '/' . ltrim(dirname($rel), '/');
        if (!is_dir($dir)) {
            return '';
        }
        $glob = wpc_glob($dir . '/' . $fm[1] . '-*x*.' . $fm[2]);
        if (empty($glob)) {
            return '';
        }

        $maxUp = (float) apply_filters('wpc_lcp_bg_max_upscale', 2.0);
        $bestSuff  = '';
        $bestSuffW = PHP_INT_MAX;
        $bestTol   = '';
        $bestTolW  = 0;
        foreach ($glob as $cand) {
            $cf = basename($cand);
            if (!preg_match('/^' . preg_quote($fm[1], '/') . '-(\d+)x(\d+)\.' . preg_quote($fm[2], '/') . '$/i', $cf, $cm)) {
                continue;
            }
            $sw = (int) $cm[1];
            $sh = (int) $cm[2];
            if ($sw < 1 || $sh < 1 || @filesize($cand) < 1) {
                continue;
            }

            $up_w  = $needW / $sw;
            $up_h  = $needH > 0 ? ($needH / $sh) : 0;
            $scale = max($up_w, $up_h);
            if ($scale <= 1 && $sw < $bestSuffW) {
                $bestSuffW = $sw;
                $bestSuff  = $cf;
            } elseif ($scale > 1 && $scale <= $maxUp && $sw > $bestTolW) {
                $bestTolW = $sw;
                $bestTol  = $cf;
            }
        }
        $best = $bestSuff !== '' ? $bestSuff : $bestTol;
        if ($best === '') {
            return '';
        }
        return str_replace('/' . $file, '/' . $best, $cssUrl);
    }

    public static function wpc_lcp_size_floor_on()
    {
        return !((defined('WPC_LCP_SIZE_FLOOR_OFF') && WPC_LCP_SIZE_FLOOR_OFF)
            || (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_lcp_size_floor') === 1)
            || apply_filters('wpc_lcp_size_floor', true) === false);
    }

    public static function wpc_lcp_measured_vw($deviceKey)
    {
        static $metaByFile = [];
        $file = (string) self::wpc_lcp_json_file();
        if ($file === '') {
            return 0;
        }
        if (!isset($metaByFile[$file])) {
            $doc = @is_readable($file) ? json_decode((string) @file_get_contents($file), true) : null;
            $metaByFile[$file] = (is_array($doc) && isset($doc['meta']) && is_array($doc['meta'])) ? $doc['meta'] : [];
        }
        $key = $deviceKey . '_vw';
        $vw = isset($metaByFile[$file][$key]) && is_numeric($metaByFile[$file][$key]) ? (int) $metaByFile[$file][$key] : 0;
        return ($vw >= 320 && $vw <= 7680) ? $vw : 0;
    }

    public static function wpc_lcp_size_floor($deviceKey, $element, $neededWidth)
    {
        if ($deviceKey === 'mobile' || !is_array($element) || !self::wpc_lcp_size_floor_on()) {
            return 0;
        }
        $fit = (isset($element['fit']) && is_string($element['fit'])) ? strtolower(trim($element['fit'])) : '';
        $boxWidth = (isset($element['css_w']) && is_numeric($element['css_w'])) ? (float) $element['css_w'] : 0.0;
        if (!in_array($fit, ['cover', 'contain'], true) || $boxWidth <= 0) {
            return 0;
        }
        $viewportWidth = self::wpc_lcp_measured_vw($deviceKey);
        if ($viewportWidth < 768 || $boxWidth < 0.95 * $viewportWidth) {
            return 0;
        }
        $floor = (int) apply_filters('wpc_lcp_size_floor_px', 1920, $deviceKey, $element);
        if ($floor < 768) {
            return 0;
        }
        return max((int) $neededWidth, min($floor, 7680));
    }

    public static function wpc_lcp_original_dims($cssUrl, $element)
    {
        $path = (string) parse_url((string) $cssUrl, PHP_URL_PATH);
        $file = basename($path);
        $upos = stripos($path, '/wp-content/uploads/');
        if ($file !== '' && $upos !== false && function_exists('wp_get_upload_dir')) {
            $up = wp_get_upload_dir();
            $local = rtrim((string) $up['basedir'], '/') . '/' . ltrim(substr($path, $upos + strlen('/wp-content/uploads/')), '/');
            $size = @is_file($local) ? @getimagesize($local) : false;
            if (is_array($size) && (int) $size[0] > 0 && (int) $size[1] > 0) {
                return [(int) $size[0], (int) $size[1]];
            }
        }
        if ($file !== '' && is_array($element) && isset($element['nat_w'], $element['nat_h'])
            && is_numeric($element['nat_w']) && is_numeric($element['nat_h']) && $element['nat_w'] > 0 && $element['nat_h'] > 0) {
            foreach (['src', 'fetched_url', 'url', 'net_url'] as $field) {
                if (!empty($element[$field]) && is_string($element[$field])
                    && basename((string) parse_url($element[$field], PHP_URL_PATH)) === $file) {
                    return [(int) round((float) $element['nat_w']), (int) round((float) $element['nat_h'])];
                }
            }
        }
        return [0, 0];
    }

    public static function wpc_lcp_size_floor_pick($deviceKey, $element, $cssUrl, $picked, $neededWidth, $neededHeight)
    {
        $picked = (string) $picked;
        $cssUrl = (string) $cssUrl;
        if ($picked === '' || $picked === $cssUrl) {
            return $picked;
        }
        $floor = self::wpc_lcp_size_floor($deviceKey, $element, $neededWidth);
        if ($floor <= 0) {
            return $picked;
        }
        $dimsOf = function ($url) {
            return preg_match('/-(\d+)x(\d+)\.(?:webp|avif|png|jpe?g)$/i', (string) parse_url($url, PHP_URL_PATH), $m)
                ? [(int) $m[1], (int) $m[2]] : [0, 0];
        };
        $needH = max(0, (int) $neededHeight);
        $covers = function ($w, $h) use ($floor, $needH) {
            return $w >= $floor && ($needH < 1 || $h >= $needH);
        };
        list($pickedW, $pickedH) = $dimsOf($picked);
        if ($pickedW < 1 || $covers($pickedW, $pickedH)) {
            return $picked;
        }
        $why = 'size';
        $pick = self::wpc_lcp_sized_sibling($cssUrl, $floor, $needH);
        list($pickW, $pickH) = $dimsOf($pick);
        if ($pick === '' || !$covers($pickW, $pickH)) {
            list($origW, $origH) = self::wpc_lcp_original_dims($cssUrl, $element);
            if (!($origW >= $pickedW && $origH >= $pickedH && ($origW > $pickedW || $origH > $pickedH))) {
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('lcp-size-floor-kept', $deviceKey, substr($picked, -120),
                        ['floor' => $floor, 'why' => $origW > 0 ? 'original-not-bigger' : 'original-unknown']);
                }
                return $picked;
            }
            $pick = $cssUrl;
            $why = 'original';
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('lcp-size-floor', $deviceKey, substr($pick, -120),
                ['from' => substr($picked, -80), 'floor' => $floor, 'why' => $why]);
        }
        return $pick;
    }

    public static function wpc_used_css_sheet_url($sheetPath, $baseUrl)
    {
        $copy = (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_used_css_bg_copy_url'))
            ? (string) wps_cdn_rewrite::wpc_used_css_bg_copy_url($sheetPath, $baseUrl . rawurlencode(basename($sheetPath))) : '';
        return $copy !== '' ? $copy : $baseUrl . rawurlencode(basename($sheetPath)) . '?uv=' . (int) @filemtime($sheetPath);
    }

    public static function wpc_lcp_bg_inline_marked($css, $leg)
    {
        $open = '/*wpc-lcp-bg:' . $leg . '*/';
        $at = strpos($css, $open);
        return $at !== false && strpos($css, '/*/wpc-lcp-bg*/', $at + strlen($open)) !== false;
    }

    public static function wpc_lcp_bg_inline_attr(array $legs)
    {
        $value = (!empty($legs['mobile']) ? 'm' : '') . (!empty($legs['desktop']) ? 'd' : '');
        return $value === '' ? '' : ' data-wpc-bgin="' . $value . '"';
    }

    public static function wpc_crit_css_for_device($css, $device)
    {
        if (stripos($css, '@media') === false) {
            return $css;
        }
        $tokens = <<<'REGEX'
~\/\*.*?\*\/|"(?:\\.|[^"\\]++)*+"|'(?:\\.|[^'\\]++)*+'|\\.|[{};\[\]()]~s
REGEX;
        $visible = '';
        $visibleFrom = $preludeStart = $offset = $depth = $groupDepth = 0;
        $excludedDepth = null;
        while (preg_match($tokens, $css, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            list($token, $at) = $match[0];
            $offset = $at + strlen($token);
            if ($token === '(' || $token === '[') {
                $groupDepth++;
            } elseif ($token === ')' || $token === ']') {
                $groupDepth = max(0, $groupDepth - 1);
            } elseif ($groupDepth === 0 && $token === '{') {
                $depth++;
                if ($excludedDepth === null) {
                    $prelude = substr($css, $preludeStart, $at - $preludeStart);
                    if (stripos($prelude, '@media') !== false
                        && preg_match('/^\s*@media(?=\s|\()(.*)$/isD', preg_replace('~/\*.*?\*/~s', ' ', $prelude), $query)
                        && !wps_ic_image_preload_set::mediaAllowsDevice($query[1], $device)) {
                        $visible .= substr($css, $visibleFrom, $preludeStart - $visibleFrom) . ' ';
                        $excludedDepth = $depth;
                    }
                }
                $preludeStart = $offset;
            } elseif ($groupDepth === 0 && $token === '}') {
                if ($depth === $excludedDepth) {
                    $visibleFrom = $offset;
                    $excludedDepth = null;
                }
                $depth = max(0, $depth - 1);
                $preludeStart = $offset;
            } elseif ($groupDepth === 0 && $token === ';') {
                $preludeStart = $offset;
            }
        }
        return $excludedDepth === null ? $visible . substr($css, $visibleFrom) : $visible;
    }

    private static function wpc_lcp_bg_plan($deviceKey, $servedCrit, $combinedCritServed)
    {
        $plan = ['element' => null, 'css_url' => '', 'edits' => [], 'pre_url' => '', 'auth_sel' => '', 'auth_ok' => false,
            'phone' => [], 'phone_used' => false, 'standdown' => '', 'host_rule' => false, 'layer_rule' => false];
        $element = wps_ic_atf_observation::lcpElement($deviceKey);
        if (wps_ic_atf_observation::heroFold()) {
            if (wps_ic_atf_observation::lcpHeld($deviceKey)) {
                $plan['standdown'] = 'hold';
            } elseif (wps_ic_atf_observation::lcpUnknown($deviceKey)) {
                $plan['standdown'] = 'unknown';
            }
        }
        if (empty($element)) {
            return $plan;
        }
        $plan['element'] = $element;

        if (!empty($element['net_url']) && !empty($element['url'])
            && $element['net_url'] !== $element['url'] && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('lcp-net-divergence', $deviceKey, substr((string) $element['url'], 0, 200),
                ['net' => substr((string) $element['net_url'], 0, 200)]);
        }

        $lcpUrl = (is_array($element) && !empty($element['net_url']) && is_string($element['net_url']))
            ? $element['net_url']
            : ((is_array($element) && !empty($element['url']) && is_string($element['url'])) ? $element['url'] : '');
        if (!(isset($element['type']) && $element['type'] === 'bg'
            && $lcpUrl !== ''
            && self::wpc_lcp_bg_url_allowed($lcpUrl)
            && apply_filters('wpc_lcp_bg_responder', true))) {
            return $plan;
        }
        if ($combinedCritServed) {
            $servedCrit = self::wpc_crit_css_for_device($servedCrit, $deviceKey);
        }
        $measuredDpr = wps_ic_atf_observation::measuredDpr($deviceKey);
        if ($measuredDpr <= 0) { $measuredDpr = ($deviceKey === 'mobile') ? 2 : 1; }
        $neededWidth = (int) ceil((float) (isset($element['css_w']) ? $element['css_w'] : 0) * $measuredDpr);
        $neededHeight = (int) ceil((float) (isset($element['css_h']) ? $element['css_h'] : 0) * $measuredDpr);
        $cssBoxWidth = (float) (isset($element['css_w']) ? $element['css_w'] : 0);
        $cssBoxHeight = (float) (isset($element['css_h']) ? $element['css_h'] : 0);
        $servicePx = wps_ic_atf_observation::heroFold() ? wps_ic_atf_observation::needPx($deviceKey) : 0;
        $exactNeedPx = wps_ic_atf_observation::heroNeedPx($deviceKey);
        if ($exactNeedPx > 0) {
            $servicePx = $exactNeedPx;
        }
        if ($servicePx > 0) {
            $neededWidth = $servicePx;
            $neededHeight = ($cssBoxWidth > 0 && $cssBoxHeight > 0) ? (int) ceil($servicePx * $cssBoxHeight / $cssBoxWidth) : 0;
        }
        $phone = ($deviceKey === 'mobile') ? wps_ic_atf_observation::phoneHero('mobile') : [];
        if ($phone !== []) {
            $phoneKey = wps_ic_image_preload_set::imageKey($phone['src']);
            if ($phoneKey === '' || $phoneKey !== wps_ic_image_preload_set::imageKey($lcpUrl)) {
                $phone = [];
            }
        }
        if ($phone !== [] && $exactNeedPx === 0) {
            $neededWidth = $phone['w'];
            $neededHeight = ($cssBoxWidth > 0 && $cssBoxHeight > 0) ? (int) ceil($phone['w'] * $cssBoxHeight / $cssBoxWidth) : 0;
        }
        $densityCap = ($phone !== [] || $exactNeedPx > 0) ? 0 : self::wpc_lcp_density_cap();
        if ($densityCap > 0 && $cssBoxWidth > 0 && $neededWidth > (int) ceil($cssBoxWidth * $densityCap)) {
            $neededWidth = (int) ceil($cssBoxWidth * $densityCap);
            $neededHeight = $cssBoxHeight > 0 ? (int) ceil($cssBoxHeight * $densityCap) : 0;
        }
        $plan['phone'] = $phone;

        $originalFile = basename((string) parse_url($lcpUrl, PHP_URL_PATH));
        $pathExact = self::wpc_lcp_bg_path_exact_on();
        if ($pathExact) {
            $cssUrlMatch = self::wpc_lcp_bg_crit_url((string) $servedCrit, $lcpUrl);
            $namedInCrit = $cssUrlMatch !== [];
        } else {
            $namedInCrit = $originalFile !== ''
                && preg_match('#url\(\s*["\']?([^"\')\s]*/' . preg_quote($originalFile, '#') . ')["\']?\s*\)#i', (string) $servedCrit, $cssUrlMatch);
        }
        if (!$namedInCrit && $phone !== []) {
            $cssUrlMatch = self::wpc_phone_hero_blob_url((string) $servedCrit, $phone);
            $namedInCrit = $cssUrlMatch !== [];
        }
        if (!$namedInCrit && self::wpc_lcp_stem_match_on()) {
            $stemStanddown = self::wpc_lcp_stem_standdown($deviceKey);
            $heroStem = ($stemStanddown !== '') ? ['stem' => '', 'why' => $stemStanddown, 'n' => 1] : self::wpc_lcp_hero_stem($element, [$lcpUrl]);
            $stemPainted = ($heroStem['stem'] === '') ? ['url' => '', 'why' => $heroStem['why'], 'n' => $heroStem['n']]
                : self::wpc_lcp_stem_url((string) $servedCrit, $heroStem['stem'], self::wpc_lcp_image_parts($lcpUrl)[2],
                    $pathExact ? self::wpc_lcp_bg_dir_id($lcpUrl) : null);
            if ($stemPainted['url'] !== '' && self::wpc_lcp_bg_url_allowed($stemPainted['url'])) {
                $cssUrlMatch = [$stemPainted['url'], $stemPainted['url']];
                $namedInCrit = true;
                $originalFile = basename((string) parse_url(html_entity_decode($stemPainted['url'], ENT_QUOTES), PHP_URL_PATH));
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('lcp-bg-stem-match', $deviceKey, substr($stemPainted['url'], -120), ['lcp' => substr((string) $lcpUrl, -120)]);
                }
            } elseif (($stemPainted['url'] !== '' || in_array($stemPainted['why'], ['stems-differ', 'renditions', 'borrowed', 'bg-record'], true))
                && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('lcp-bg-stem-refused', $deviceKey, substr((string) $lcpUrl, -120),
                    ['why' => $stemPainted['url'] !== '' ? 'host' : $stemPainted['why'], 'n' => (int) $stemPainted['n']]);
            }
        }
        if (!$namedInCrit) {

            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('lcp-bg-not-in-crit', $deviceKey, substr((string) $lcpUrl, -120), []);
            }
            return $plan;
        }
        $cssUrl = $cssUrlMatch[1];
        if ($pathExact && !self::wpc_lcp_bg_ref_rooted($cssUrl)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('lcp-bg-ref-relative', $deviceKey, substr((string) $cssUrl, -120), ['lcp' => substr((string) $lcpUrl, -120)]);
            }
            return $plan;
        }
        $plan['css_url'] = $cssUrl;

        if (self::wpc_lcp_repair_cio_transform($originalFile) > 0
            && apply_filters('wpc_lcp_repair_bump', false)) {
            try {
                $pluginOptions = get_option(WPS_IC_OPTIONS);
                if (is_array($pluginOptions)) {
                    $repairHash = substr(md5(microtime(true)), 0, 6);
                    $pluginOptions['css_hash'] = $repairHash;
                    $pluginOptions['js_hash']  = strrev($repairHash);
                    update_option(WPS_IC_OPTIONS, $pluginOptions);
                }
                if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
                    wps_ic_cache::removeHtmlCacheFiles('all');
                }
            } catch (\Throwable $e) {
            }
        }

        $authoritySelector = wps_ic_atf_observation::paintSelector($deviceKey);

        $authorityOk = ($authoritySelector !== '' && strlen($authoritySelector) <= 240
            && preg_match('/^[A-Za-z0-9 _\-#.\[\]="\':,>+~()]+$/', $authoritySelector)
            && apply_filters('wpc_lcp_bg_authority', true));
        $plan['auth_sel'] = $authoritySelector;
        $plan['auth_ok'] = (bool) $authorityOk;
        $paintedForm = self::wpc_lcp_painted_form($originalFile, $cssUrl);
        $sizedSibling = $exactNeedPx > 0 && class_exists('wps_ic_hero_land')
            ? wps_ic_hero_land::needRungUrl($cssUrl, $deviceKey) : self::wpc_lcp_sized_sibling($cssUrl, $neededWidth, $neededHeight);
        if ($exactNeedPx === 0) {
            $sizedSibling = self::wpc_lcp_size_floor_pick($deviceKey, $element, $cssUrl, $sizedSibling, $neededWidth, $neededHeight);
        }
        if ($phone !== [] && $authorityOk && $exactNeedPx === 0) {
            $phoneRung = self::wpc_phone_hero_rung($cssUrl, $phone);
            if ($phoneRung !== '') {
                $sizedSibling = $phoneRung;
                $plan['phone_used'] = true;
            }
        }
        if ($phone !== [] && !$plan['phone_used'] && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('phone-hero-held', $deviceKey, substr((string) $cssUrl, 0, 180), ['why' => $authorityOk ? 'no-rendition' : 'no-pin', 'w' => (int) $phone['w']]);
        }

        if ($exactNeedPx === 0 && $authorityOk && $sizedSibling === '' && $neededWidth >= 64 && $neededHeight >= 64
            && $neededWidth <= 2560 && $neededHeight <= 2560
            && (!function_exists('wpc_v2_sizing_rungs_on') || !wpc_v2_sizing_rungs_on()
                || wpc_v2_sizing_rung_widths([$neededWidth], self::sourcePixelWidth($cssUrl)))
            && self::wpc_lcp_rung_synth_on()
            && (!$pathExact || self::wpc_lcp_rung_synth_path_ok($cssUrl))
            && preg_match('#^(https?://[^\s"\')]+)\.(webp|avif|jpe?g|png)$#i', $cssUrl, $synthMatch)
            && !preg_match('#-\d+x\d+$#', $synthMatch[1])) {
            $sizedSibling = $synthMatch[1] . ((function_exists('wpc_image_names_nw') && wpc_image_names_nw() && function_exists('wpc_v2_adaptive_variant_suffix')
                && (in_array(strtolower($synthMatch[2]), ['webp', 'avif'], true) || (function_exists('wpc_image_plain_on') && wpc_image_plain_on())))
                ? wpc_v2_adaptive_variant_suffix((int) $neededWidth, null)
                : '-' . (int) $neededWidth . 'x' . (int) $neededHeight) . '.' . $synthMatch[2];
        }

        if ($exactNeedPx === 0 && $deviceKey !== 'mobile'
            && !apply_filters('wpc_lcp_bg_small_desktop_pin', false)) {

            $rungWidthOf = function ($u) {
                if (preg_match('/-(\d+)x\d+\.(?:webp|avif|jpe?g|png)(?:[?#]|$)/i', (string) $u, $m)) { return (int) $m[1]; }
                if (preg_match('/\/w:(\d+)\//i', (string) $u, $m)) { return (int) $m[1]; }
                return 0;
            };
            $siblingRungWidth = $rungWidthOf($sizedSibling);
            if ($sizedSibling !== '' && $siblingRungWidth > 1 && $siblingRungWidth < 1000) {
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('lcp-candidate-undersized-drop', $deviceKey, substr((string) $sizedSibling, -80), ['w' => $siblingRungWidth, 'form' => 'sibling']);
                }
                $sizedSibling = '';
            }
            $paintedRungWidth = $rungWidthOf($paintedForm);
            if ($paintedForm !== '' && $paintedRungWidth > 1 && $paintedRungWidth < 1000) {

                $plan['edits'][] = [$paintedForm, $cssUrl];
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('lcp-candidate-undersized-drop', $deviceKey, substr((string) $paintedForm, -80), ['w' => $paintedRungWidth, 'form' => 'painted-unrung']);
                }
                $paintedForm = '';
            }
        }
        if ($authorityOk && $sizedSibling !== '' && $sizedSibling !== $cssUrl) {
            $plan['edits'][] = [$cssUrl, $sizedSibling];
            $plan['pre_url'] = $sizedSibling;
        } elseif ($paintedForm !== '' && $paintedForm !== $cssUrl) {
            $plan['edits'][] = [$cssUrl, $paintedForm];
            $plan['pre_url'] = $paintedForm;
        } elseif ($sizedSibling !== '' && $sizedSibling !== $cssUrl) {
            $plan['edits'][] = [$cssUrl, $sizedSibling];
            $plan['pre_url'] = $sizedSibling;
        } else {
            $plan['pre_url'] = $cssUrl;
        }
        if ($deviceKey === 'mobile' && wps_ic_atf_observation::heroOneUrlOn()) {
            $oneUrl = wps_ic_atf_observation::heroOwnForm($plan['pre_url'], 'crit');
            if ($oneUrl !== '') {
                $plan['edits'][] = [$plan['pre_url'], $oneUrl];
                $plan['pre_url'] = $oneUrl;
            }
        }
        $plan['host_rule'] = $authorityOk && $plan['edits'] !== []
            && (!(class_exists('wps_cdn_rewrite') && wps_cdn_rewrite::wpc_svg_zoneify_active()) || wps_ic_atf_observation::heroFold())
            && self::wpc_lcp_bg_rules_paint_host($servedCrit, $plan['edits'], $authoritySelector);
        $plan['layer_rule'] = $authorityOk && $plan['edits'] !== [] && self::wpc_lcp_paint_exact_on()
            && self::wpc_lcp_bg_rules_paint_host($servedCrit, $plan['edits'], $authoritySelector, true);
        return $plan;
    }

    private static function wpc_lcp_bg_apply_edits($critText, array $edits)
    {
        foreach ($edits as $edit) {
            $critText = str_replace($edit[0], $edit[1], (string) $critText);
        }
        return $critText;
    }

    public function maybeInlineGoogleFontFaces($html, $criticalCss)
    {

        $preloadCritFonts = isset(self::$settings['preload-crit-fonts']) ? (string) self::$settings['preload-crit-fonts'] : '';
        if ($preloadCritFonts === '' && isset(self::$settings['replace-fonts']) && self::$settings['replace-fonts'] === 'local'
            && apply_filters('wpc_atf_faces_auto', true)) {
            $preloadCritFonts = '1';
        }
        if ($preloadCritFonts !== '1') return '';

        $rf = isset(self::$settings['replace-fonts']) ? (string) self::$settings['replace-fonts'] : '';
        if ($rf === 'local') return $this->inlineLocalAtfFaces($criticalCss, $html);
        if ($rf !== '') return '';
        if (!is_string($html) || stripos($html, 'fonts.googleapis.com/css') === false) return '';
        if (!preg_match_all('/<link\b[^>]*href=["\']([^"\']*fonts\.googleapis\.com\/css[^"\']*)["\']/i', $html, $lm)) return '';
        $urls = array_filter(array_unique($lm[1]), static function ($url) {
            return wpc_asset_fetch_url(html_entity_decode($url, ENT_QUOTES), ['fonts.googleapis.com']) !== '';
        });

        list($atfFamilies, $atfPairs) = self::atfFontsFromCss($criticalCss, $html);
        if (empty($atfFamilies)) return '';

        $faces = [];
        $cold = [];
        foreach ($urls as $u) {
            $cached = get_transient('wpc_gff_' . md5($u) . self::gfontKeptSuffix());
            if ($cached === false) { $cold[] = $u; continue; }
            if (is_array($cached)) $faces = array_merge($faces, $cached);
        }
        if (!empty($cold) && get_transient('wpc_gff_warming') === false && function_exists('register_shutdown_function')) {
            set_transient('wpc_gff_warming', 1, 90);
            register_shutdown_function(['wps_rewriteLogic', 'gfontWarm'], $cold);
        }
        if (empty($faces)) return '';

        $atf_inline_cap = (int) apply_filters('wpc_atf_inline_faces_cap', function_exists('wpc_lever_num') ? wpc_lever_num('atf_inline_faces_cap', 24, 6, 96) : 24);
        $keep = self::pickAtfFaces($faces, $atfFamilies, $atfPairs, $atf_inline_cap);
        if (empty($keep)) return '';

        $faceDisplay = self::gfontKeptSuffix() !== '' ? '' : (string) apply_filters('wpc_atf_face_display', 'swap');
        if ($faceDisplay !== '' && preg_match('/^[a-z-]+$/', $faceDisplay)) {
            foreach ($keep as $wpc_ki => $wpc_kf) {

                $wpc_kf = preg_replace('/font-display\s*:\s*[^;}]+;?/i', '', $wpc_kf);
                $keep[$wpc_ki] = preg_replace('/@font-face\s*\{/i', '@font-face{font-display:' . $faceDisplay . ';', $wpc_kf, 1);
            }
        }

        return '<style id="wpc-gfont-atf">' . implode('', $keep) . '</style>';
    }

    public static function gfontWarm($urls)
    {
        if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) { wpc_finish_request(); }
        if (function_exists('wpc_bg_slot_take') && !wpc_bg_slot_take('gfont-warm')) {
            if (function_exists('delete_transient')) { delete_transient('wpc_gff_warming'); }
            return;
        }
        foreach ((array) $urls as $u) {
            $key = 'wpc_gff_' . md5($u) . self::gfontKeptSuffix();
            if (get_transient($key) !== false) continue;
            $css = '';

            $fetchUrl = html_entity_decode((string) $u, ENT_QUOTES);
            if (strpos($fetchUrl, 'wght@') !== false) {
                $fetchUrl = preg_replace('#(fonts\.googleapis\.com)/css\?#i', '$1/css2?', $fetchUrl, 1);
            }
            if (function_exists('wp_remote_get')) {
                $resp = wpc_asset_fetch_get($fetchUrl, ['timeout' => 8, 'headers' => [
                    'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                    'Accept'     => 'text/css,*/*;q=0.1',
                ]], ['fonts.googleapis.com']);
                if (!is_wp_error($resp)) {
                    $code = (int) wp_remote_retrieve_response_code($resp);
                    if ($code >= 200 && $code < 300) $css = (string) wp_remote_retrieve_body($resp);
                }
            }
            $faces = self::gfontParseFaces($css, self::gfontKeptSuffix() !== '' ? '' : 'swap');

            set_transient($key, $faces, !empty($faces) ? WEEK_IN_SECONDS : HOUR_IN_SECONDS);
        }
        delete_transient('wpc_gff_warming');
    }

    private static function gfontKeptSuffix()
    {
        return (function_exists('wpc_font_display_site_kept') && wpc_font_display_site_kept()) ? '_declared' : '';
    }

    private static function gfontParseFaces($css, $display = 'swap')
    {
        $out = [];
        if (!is_string($css) || $css === '') return $out;
        if (!preg_match_all('/@font-face\s*\{[^}]*\}/is', $css, $blocks)) return $out;
        foreach ($blocks[0] as $raw) {
            if (stripos($raw, '.woff2') === false) continue;
            if (!preg_match('/font-family\s*:\s*([\'"]?)([^;\'"]+)\1/i', $raw, $fm)) continue;
            $family = strtolower(trim($fm[2]));
            $weight = '400';
            if (preg_match('/font-weight\s*:\s*([^;]+)/i', $raw, $wm)) {
                $w = strtolower(trim($wm[1]));
                if ($w === 'normal') $weight = '400';
                elseif ($w === 'bold') $weight = '700';
                else { $d = preg_replace('/\D/', '', $w); $weight = ($d !== '') ? $d : '400'; }
            }
            $style = (preg_match('/font-style\s*:\s*(italic|oblique)/i', $raw)) ? 'italic' : 'normal';
            $latin = true;
            if (preg_match('/unicode-range\s*:\s*([^;}]+)/i', $raw, $um)) {
                $latin = (stripos($um[1], 'U+0000') !== false || stripos($um[1], 'U+00-') !== false || stripos($um[1], 'U+0-') !== false);
            }

            $clean = trim($raw);
            if ($display !== '') {
                $clean = preg_replace('/font-display\s*:\s*[^;]+;?/i', '', $clean);
                $clean = preg_replace('/@font-face\s*\{/i', '@font-face{font-display:' . $display . ';', $clean, 1);
            }
            $out[] = ['family' => $family, 'weight' => $weight, 'style' => $style, 'latin' => $latin, 'raw' => $clean];
        }
        return $out;
    }

    public function inlineLocalAtfFaces($criticalCss, $html = '')
    {
        if (!defined('WPS_IC_FONTS_MAP') || !defined('WPS_IC_FONTS_DIR') || !defined('WPS_IC_FONTS_URL')) return '';
        if (!function_exists('get_option')) return '';

        list($atfFamilies, $atfPairs) = self::atfFontsFromCss($criticalCss, $html);
        if (empty($atfFamilies)) return '';

        $map = get_option(WPS_IC_FONTS_MAP);
        if (!is_array($map) || empty($map)) return '';

        $faces = [];
        foreach ($map as $rd) {
            if (empty($rd['dir']) || empty($rd['filename'])) continue;
            $cssFile = WPS_IC_FONTS_DIR . $rd['dir'] . '/' . $rd['filename'];
            if (!is_readable($cssFile)) continue;
            $css = @file_get_contents($cssFile);
            if (!is_string($css) || $css === '') continue;

            foreach (self::gfontParseFaces($css, self::gfontKeptSuffix() !== '' ? '' : (string) apply_filters('wpc_atf_face_display', 'swap')) as $f) {
                if (!self::localFaceWoff2Exists($f['raw'])) continue;
                $faces[] = $f;
            }
        }
        if (empty($faces)) return '';

        $atf_inline_cap = (int) apply_filters('wpc_atf_inline_faces_cap', function_exists('wpc_lever_num') ? wpc_lever_num('atf_inline_faces_cap', 24, 6, 96) : 24);
        $keep = self::pickAtfFaces($faces, $atfFamilies, $atfPairs, $atf_inline_cap);
        if (empty($keep)) return '';

        $style = '<style id="wpc-gfont-atf-local">' . implode('', $keep) . '</style>';
        if (class_exists('wps_ic_fonts') && wps_ic_fonts::baseOriginDiffers($html)) {
            $style = wps_ic_fonts::renderCss($style);
        }
        return $style;
    }

    private static function localFaceWoff2Exists($rawFace)
    {
        if (!preg_match('/url\(\s*[\'"]?([^)\'"]+?\.woff2)/i', $rawFace, $m)) return false;
        $url = $m[1];
        $own = class_exists('wps_ic_fonts');
        if ($own ? !wps_ic_fonts::mentions($url) : strpos($url, WPS_IC_FONTS_URL) === false) return false;
        $path = strtok($own ? wps_ic_fonts::fileOf($url) : str_replace(WPS_IC_FONTS_URL, WPS_IC_FONTS_DIR, $url), '?');
        $exists = is_string($path) && $path !== '' && file_exists($path);

        if (!$exists && function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('atf-local-face-missing', ['n' => 1, 'file' => substr(basename((string) $path), 0, 80)]);
        }
        return $exists;
    }

    public static function wpc_align_crit_urls_to_zone($css)
    {
        try {
            if (!is_string($css) || $css === '' || empty(self::$zoneName)
                || !apply_filters('wpc_crit_url_align', true) || stripos($css, 'url(') === false) {
                return $css;
            }
            $aligned = 0;
            $out = preg_replace_callback('/url\(\s*([\'"]?)(https?:\/\/[^\'")\s]+\.(?:png|jpe?g|gif|webp|avif|svg))(\1)\s*\)/i', function ($m) use (&$aligned) {
                $u = self::uForCdn($m[2]);
                if (is_string($u) && $u !== '' && $u !== $m[2]) {
                    $aligned++;
                }
                return is_string($u) && $u !== '' ? 'url(' . $m[1] . $u . $m[3] . ')' : $m[0];
            }, $css);

            if ($aligned > 0 && is_string($out) && function_exists('wpc_render_belt_note')) {
                wpc_render_belt_note('crit-urls-aligned', ['n' => $aligned], true);
            }
            return is_string($out) ? $out : $css;
        } catch (\Throwable $e) {
            return $css;
        }
    }

    public function wpc_combine_parked_css($html)
    {
        try {
            if (!apply_filters('wpc_parked_css_combine', true)
                || !defined('WPS_IC_CRITICAL') || !defined('WPS_IC_CRITICAL_URL')
                || !function_exists('home_url') || !defined('ABSPATH')) {
                return $html;
            }
            if (!preg_match_all('~<link\b(?=[^>]*(?:rel|type)=["\']wpc-(mobile|late)-stylesheet["\'])' . WPC_CSS_TAG_ATTRIBUTES . '>~i', $html, $parkedLinkMatches)) {
                $parkedLinkMatches = [[], []];
            }
            $minSheets = (int) apply_filters('wpc_parked_css_combine_min', 4);
            $homeHost = strtolower((string) parse_url(home_url('/'), PHP_URL_HOST));

            $zoneHosts = [];
            if (!empty(self::$zoneName)) { $zoneHosts[strtolower((string) self::$zoneName)] = 1; }
            foreach (['ic_custom_cname', 'ic_cdn_zone_name'] as $zoneOption) {
                $zoneHost = function_exists('get_option') ? strtolower(trim((string) get_option($zoneOption))) : '';
                if ($zoneHost !== '') { $zoneHosts[$zoneHost] = 1; }
            }

            $candidateTags = [];
            foreach ($parkedLinkMatches[0] as $matchIndex => $linkTag) {
                $candidateTags[] = [$linkTag, strtolower((string) $parkedLinkMatches[1][$matchIndex])];
            }
            if (preg_match_all('~<link\b(?=[^>]*rel=["\'](?:preload|prefetch)["\'])' . WPC_CSS_TAG_ATTRIBUTES . '>~i', $html, $preloadMatches)) {
                foreach ($preloadMatches[0] as $preloadTag) {
                    if (preg_match('/as=["\']style["\']/i', $preloadTag)
                        && (preg_match('/fetchpriority=["\']low["\']/i', $preloadTag) || preg_match('/rel=["\']prefetch["\']/i', $preloadTag))
                        && stripos($preloadTag, 'onload=') === false) {
                        $candidateTags[] = [$preloadTag, 'late'];
                    }
                }
            }
            $partsByLane = [];
            foreach ($candidateTags as $tagEntry) {
                $linkTag = $tagEntry[0];
                $lane = $tagEntry[1];
                if (wpc_css_opt_out($linkTag) || self::wpc_plan_forced_mark($linkTag)) {
                    continue;
                }
                if (stripos($linkTag, 'fonts.googleapis') !== false || stripos($linkTag, 'fonts.bunny') !== false) {
                    continue;
                }
                if (preg_match('/media=["\'](?!all["\'])/i', $linkTag)) {
                    continue;
                }
                if (!preg_match('/href=["\']([^"\']+)["\']/i', $linkTag, $hrefMatch)) {
                    continue;
                }
                $hrefParts = parse_url((string) $hrefMatch[1]);
                $hrefHost = isset($hrefParts['host']) ? strtolower((string) $hrefParts['host']) : '';
                if ($hrefHost !== '' && $hrefHost !== $homeHost
                    && !isset($zoneHosts[$hrefHost]) && substr($hrefHost, -10) !== '.zapwp.com') {
                    continue;
                }
                $hrefPath = isset($hrefParts['path']) ? (string) $hrefParts['path'] : '';
                if (!preg_match('#^/(?:wp-content|wp-includes)/#', $hrefPath)
                    || strpos($hrefPath, '..') !== false || substr($hrefPath, -4) !== '.css') {
                    continue;
                }
                $sheetFile = rtrim(ABSPATH, '/') . $hrefPath;
                if (wpc_install_file_real($sheetFile) === '') {
                    continue;
                }
                $sheetSize = @is_readable($sheetFile) ? (int) @filesize($sheetFile) : 0;
                if ($sheetSize <= 0 || $sheetSize > 524288) {
                    continue;
                }
                $partsByLane[$lane][] = ['tag' => $linkTag, 'fp' => $sheetFile, 'web' => $hrefPath,
                    'mt' => (int) @filemtime($sheetFile), 'u' => (string) $hrefMatch[1]];
            }
            foreach ($partsByLane as $lane => $laneParts) {
                foreach (self::wpc_split_combine_runs($html, $laneParts) as $combineRun) {
                    $html = self::wpc_combine_css_lane($html, $lane, $combineRun, $minSheets);
                }
            }
            return $html;
        } catch (\Throwable $e) {
            return $html;
        }
    }

    private static function wpc_split_combine_runs($html, $parts)
    {
        $pos = [];
        foreach ($parts as $i => $p) {
            $o = strpos($html, $p['tag']);
            if ($o !== false) {
                $pos[$i] = $o;
            }
        }
        if (count($pos) < 2) {
            return [$parts];
        }
        asort($pos);
        $own = [];
        foreach ($parts as $p) {
            $own[$p['tag']] = 1;
        }
        $cuts = [];
        $optOutParents = wpc_css_opt_out_parents($html);
        if (preg_match_all('~<(?:link|style)\b' . WPC_CSS_TAG_ATTRIBUTES . '>~i', $html, $im, PREG_OFFSET_CAPTURE)) {
            foreach ($im[0] as $m) {
                if (isset($own[$m[0]])) {
                    continue;
                }
                if (stripos($m[0], '<link') === 0 && !wpc_css_link_is_stylesheet(wpc_css_tag_attributes($m[0]))) {
                    continue;
                }
                if (stripos($m[0], '<style') === 0 && preg_match('/\bid=["\']wpc-/i', $m[0])
                    && !wpc_css_opt_out($m[0], $optOutParents)) {
                    continue;
                }
                $cuts[] = (int) $m[1];
            }
        }
        sort($cuts);
        $runs = [];
        $cur  = [];
        $prev = -1;
        foreach ($pos as $i => $o) {
            if ($prev >= 0) {
                foreach ($cuts as $c) {
                    if ($c > $prev && $c < $o) {
                        $runs[] = $cur;
                        $cur = [];
                        break;
                    }
                }
            }
            $cur[] = $parts[$i];
            $prev  = $o;
        }
        if ($cur) {
            $runs[] = $cur;
        }
        return $runs;
    }

    private static function wpc_cmb_fallback_hrefs($parts, $keptParts)
    {
        $hrefs = [];
        foreach ($parts as $partIndex => $part) {
            if (isset($keptParts[$partIndex])) {
                continue;
            }
            $query = (string) parse_url(html_entity_decode((string) $part['u'], ENT_QUOTES), PHP_URL_QUERY);
            $hrefs[] = (string) $part['web'] . ($query !== '' ? '?' . $query : '');
        }
        if (count($hrefs) > 64 || strlen(self::wpc_cmb_fallback_json($hrefs)) > 12000) {
            return null;
        }
        return $hrefs;
    }

    private static function wpc_cmb_fallback_json($hrefs)
    {
        return (string) wp_json_encode(array_values($hrefs), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    private static function wpc_combine_css_lane($html, $lane, $parts, $minSheets)
    {
        try {
            if (count($parts) < $minSheets) {
                return $html;
            }
            $partSignatures = [];
            foreach ($parts as $part) {

                $partSignatures[] = $part['web'] . ':' . $part['mt'] . ':' . strtok((string) $part['u'], '?');
            }

            $fontDelivery = wps_cdn_rewrite::font_delivery_policy();
            $fontKey = wps_cdn_rewrite::font_delivery_cache_key($fontDelivery);
            $bundleKey = md5($lane . '|bgp261|iso|' . implode('|', $partSignatures) . $fontKey);
            $bundleFallbackOn = !function_exists('wpc_cmb_kill_on') || !wpc_cmb_kill_on();
            $bundleDir = rtrim(WPS_IC_CRITICAL, '/') . '/combined/';
            $bundleFile = $bundleDir . 'cmb-' . $bundleKey . '.css';
            $keptParts = [];
            if (!@is_readable($bundleFile)) {
                $bundleCss = '';
                $totalBytes = 0;
                foreach ($parts as $partIndex => $part) {
                    $partCss = (string) @file_get_contents($part['fp']);
                    if ($partCss === '' || stripos($partCss, '@import') !== false) {
                        $keptParts[$partIndex] = 1;
                        continue;
                    }
                    $totalBytes += strlen($partCss);
                    if ($totalBytes > 2097152) {
                        return $html;
                    }
                    $partCss = preg_replace('/@charset[^;]*;/i', '', $partCss);
                    $fontSheet = wps_cdn_rewrite::font_source_sheet(html_entity_decode($part['u'], ENT_QUOTES), $part['fp']);
                    $partCss = wps_cdn_rewrite::rewrite_fontface_css($partCss, $fontSheet, $fontDelivery);
                    $sheetDir = dirname($part['web']);
                    $partCss = preg_replace_callback('/url\(\s*([\'"]?)([^\'")]+)\1\s*\)/i', function ($mm) use ($sheetDir) {
                        $v = trim($mm[2]);
                        if ($v === '' || $v[0] === '/' || $v[0] === '#' || preg_match('#^(?:data:|https?:|//)#i', $v)) {
                            return $mm[0];
                        }
                        $full = $sheetDir . '/' . $v;
                        $g = 0;
                        while (strpos($full, '/../') !== false && $g++ < 12) {
                            $full = preg_replace('#/[^/]+/\.\./#', '/', $full, 1);
                        }
                        return 'url("' . $full . '")';
                    }, $partCss);
                    if (!is_string($partCss)) {
                        return $html;
                    }
                    $bundleCss .= wpc_css_wrap($partCss) . "\n";
                }
                if (count($parts) - count($keptParts) < $minSheets) {
                    return $html;
                }
                if (!is_dir($bundleDir) && function_exists('wp_mkdir_p')) {
                    @wp_mkdir_p($bundleDir);
                }

                if (function_exists('wpc_fast404_bundle_rules_write')) {
                    wpc_fast404_bundle_rules_write();
                }

                if (function_exists('wpc_park_used_css_backgrounds')) {
                    $bundleCss = (string) wpc_park_used_css_backgrounds($bundleCss);
                }
                $bundleTmp = $bundleFile . '.tmp.' . wpc_tmp_token();
                if (wpc_fs_put($bundleTmp, $bundleCss, LOCK_EX) === false) {
                    @unlink($bundleTmp);
                    return $html;
                }
                @rename($bundleTmp, $bundleFile);
                if ((!function_exists('wpc_policy_cohort') || wpc_policy_cohort('off_write_proof') !== 1)
                    && !wpc_fs_file_nonempty($bundleFile)) {
                    @unlink($bundleTmp);
                    if (function_exists('wpc_render_belt_note')) {
                        wpc_render_belt_note('write-unproven', ['lane' => 'cmb', 'n' => 1]);
                    }
                    return $html;
                }
                if (!empty($keptParts)) {
                    wpc_fs_put($bundleFile . '.keep', wp_json_encode(array_keys($keptParts)), LOCK_EX);
                }
            } else {
                $keptPartsJson = json_decode((string) @file_get_contents($bundleFile . '.keep'), true);
                if (is_array($keptPartsJson)) {
                    $keptParts = array_fill_keys(array_map('intval', $keptPartsJson), 1);
                }
                if ($bundleFallbackOn && time() - (int) @filemtime($bundleFile) > 86400) {
                    @touch($bundleFile);
                }
            }
            $bundleFallback = '';
            if ($bundleFallbackOn) {
                $fallbackHrefs = self::wpc_cmb_fallback_hrefs($parts, $keptParts);
                if ($fallbackHrefs === null) {
                    return $html;
                }
                $bundleFallback = ' data-wpc-fb="' . esc_attr(self::wpc_cmb_fallback_json($fallbackHrefs)) . '"';
                $bundleMarker = $bundleFile . '.fb';
                if (!is_file($bundleMarker)) {
                    wpc_fs_put($bundleMarker, '1', LOCK_EX);
                } elseif (time() - (int) @filemtime($bundleMarker) > 86400) {
                    @touch($bundleMarker);
                }
            }
            $bundleUrl = rtrim(WPS_IC_CRITICAL_URL, '/') . '/combined/cmb-' . $bundleKey . '.css';
            $localBundleUrl = wps_cdn_rewrite::local_bg_sheet_copy_url($bundleFile, $bundleUrl);
            if ($localBundleUrl !== '') { $bundleUrl = $localBundleUrl; }
            $absorbedCount = count($parts) - count($keptParts);
            $bundleLink = '<link rel="wpc-' . $lane . '-stylesheet" id="wpc-cmb225-' . $lane . '" href="' . esc_url($bundleUrl) . '" media="all" data-wpc-n="' . (int) $absorbedCount . '"' . $bundleFallback . ' />';

            $lastAbsorbedIndex = -1;
            foreach ($parts as $partIndex => $part) {
                if (!isset($keptParts[$partIndex])) {
                    $lastAbsorbedIndex = $partIndex;
                }
            }
            foreach ($parts as $partIndex => $part) {
                if (isset($keptParts[$partIndex])) {
                    continue;
                }
                $html = str_replace($part['tag'], $partIndex === $lastAbsorbedIndex ? $bundleLink : '', $html);
            }
            if (function_exists('wpc_cache_first_log') && !get_transient('wpc_cmb225log')) {
                set_transient('wpc_cmb225log', 1, 600);
                wpc_cache_first_log('parked-css-combined', '', '', ['n' => $absorbedCount, 'key' => substr($bundleKey, 0, 12)]);
            }
            return $html;
        } catch (\Throwable $e) {
            return $html;
        }
    }

    public static function wpc_ucss_heal_on()
    {
        if (defined('WPC_UCSS_HEAL')) {
            return (bool) WPC_UCSS_HEAL;
        }
        $on = function_exists('wpc_policy_cohort') && wpc_policy_cohort('ucss_heal') === 1;
        return function_exists('apply_filters') ? apply_filters('wpc_ucss_heal', $on) === true : $on;
    }

    public static function wpc_ucss_heal_attr($tag, $name)
    {
        if (!preg_match('/(?<![\w.$-])' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $am)) {
            return null;
        }
        return isset($am[2]) && $am[2] !== '' ? $am[2] : $am[1];
    }

    public static function wpc_ucss_heal_esc($value)
    {
        return htmlspecialchars(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
    }

    public static function wpc_ucss_heal_link_placeholder($tag)
    {
        $href = self::wpc_ucss_heal_attr($tag, 'href');
        if ($href === null || trim($href) === '') {
            return '';
        }
        $media = self::wpc_ucss_heal_attr($tag, 'media');
        $onload = (string) self::wpc_ucss_heal_attr($tag, 'onload');
        if ($media !== null && strtolower(trim($media)) === 'print'
            && preg_match('/this\.media\s*=\s*(?:"|\'|&quot;|&#0?39;)([\w\s(),:.\-]+)/i', $onload, $om)) {
            $media = $om[1];
        }
        $out = '<link data-wpc-orig-href="' . self::wpc_ucss_heal_esc($href) . '"';
        if ($media !== null && trim($media) !== '') {
            $out .= ' media="' . self::wpc_ucss_heal_esc($media) . '"';
        }
        foreach (['id' => 'data-wpc-orig-id', 'crossorigin' => 'crossorigin'] as $from => $to) {
            $value = self::wpc_ucss_heal_attr($tag, $from);
            if ($value !== null) {
                $out .= ' ' . $to . '="' . self::wpc_ucss_heal_esc($value) . '"';
            }
        }
        return $out . '>';
    }

    public static function wpc_ucss_heal_style_placeholder($tag)
    {
        if (!preg_match('/^(<style\b[^>]*>)(.*)<\/style>$/is', $tag, $sm)) {
            return '';
        }
        $out = '<style type="text/plain" data-wpc-orig-style="1"';
        foreach (['media' => 'media', 'id' => 'data-wpc-orig-id'] as $from => $to) {
            $value = self::wpc_ucss_heal_attr($sm[1], $from);
            if ($value !== null && trim($value) !== '') {
                $out .= ' ' . $to . '="' . self::wpc_ucss_heal_esc($value) . '"';
            }
        }
        return $out . '>' . $sm[2] . '</style>';
    }

    public static function wpc_ucss_heal_snippet()
    {
        $js = <<<'WPCJS'
(function(){var w=window,d=document,h=d.documentElement;if(w.wpcUcssHeal)return;var S=w.wpcUcssHeal={v:1,phase:"armed",mode:"",why:"",n:0,ok:0,err:0,faces:0,facesBlocked:0,retired:0,t0:0,t1:0};
var A=function(t,e,f,o){(w.wpcNativeAddEventListener||t.addEventListener).call(t,e,f,o)},Q=function(s){return[].slice.call(d.querySelectorAll(s))},T=function(){try{return Math.round(performance.now())}catch(x){return 0}};
var abort=function(why,made){S.phase="aborted";S.why=why;S.t1=T();made.forEach(function(m){try{m[0].parentNode&&m[0].parentNode.removeChild(m[0])}catch(x){}});try{h.classList.add("wpc-ucss-heal-abort")}catch(x){}};
var carrier=function(id,copy){var c=d.getElementById(id);if(!c){c=d.createElement("style");c.id=id;(copy.parentNode||d.head).insertBefore(c,copy)}return c};
var keepFaces=function(copy){try{var f=String(copy.textContent||"").match(/@font-face\s*\{[^}]*\}/gi);if(!f||!f.length)return;var c=carrier("wpc-crit-faces",copy),held=String(c.textContent||""),miss=f.filter(function(x){return held.indexOf(x)===-1});if(miss.length){c.textContent=held+miss.jo
in("");S.faces+=miss.length}}catch(e){}};
var keepSlider=function(copy){try{var re=/:not\(\.n2-ss-loaded\)|ss3-force-full-width/,col=function(r,dp){var o=[];for(var i=0;i<r.length;i++){var x=r[i];if(x.selectorText){if(re.test(x.selectorText))o.push(x.cssText)}else if(x.cssRules&&dp<3){var inn=col(x.cssRules,dp+1),t=String(x.cssText||""),a=t.indexOf("{");if(inn.length&&a>0)o.push(t.substring(0,a).replace(/\s+$/,"")+"{"+inn.jo
in("")+"}")}}return o},k=col((copy.sheet&&copy.sheet.cssRules)||[],0);if(!k.length)return;var c=carrier("wpc-crit-keep",copy),held=String(c.textContent||""),miss=k.filter(function(t){return held.indexOf(t)===-1});if(miss.length)c.textContent=held+miss.jo
in("")}catch(e){}};
var linkFaces=function(l,out){try{var r=l.sheet&&l.sheet.cssRules;if(!r)return;for(var i=0;i<r.length;i++)if(r[i].type===5)out.push(String(r[i].cssText).replace(/url\(\s*(['"]?)([^'")]+)\1\s*\)/g,function(m,q,u){try{return'url("'+new URL(u,l.href).href+'")'}catch(x){return m}}))}catch(e){S.facesBlocked++}};
var swap=function(ph,made){S.phase="swapping";(w.requestAnimationFrame||function(f){setTimeout(f,16)})(function(){try{
for(var i=0;i<made.length;i++)if(made[i][0].tagName==="LINK"&&!made[i][0].sheet){abort("nosheet",made);return}
var st=Q("link[data-wpc-ucss],link[data-wpc-ucss-rest],style#wpc-header-css-slice,style#wpc-critical-css"),lf=[];
st.forEach(function(s){if(s.tagName==="STYLE"){keepFaces(s);keepSlider(s)}else linkFaces(s,lf)});
if(lf.length){var c=d.createElement("style");c.id="wpc-ucss-heal-faces";c.textContent=lf.jo
in("");(d.head||h).appendChild(c);S.faces+=lf.length}
made.forEach(function(m){var el=m[0];if(el.tagName==="LINK"){el.sheet.media.mediaText=m[2];el.setAttribute("data-wpc-heal-media",m[2]||"all")}else if(m[2])el.setAttribute("media",m[2]);else el.removeAttribute("media");if(m[3])el.id=m[3]});
st.forEach(function(s){s.setAttribute("media","not all");s.setAttribute("data-wpc-retired","1");if(s.hasAttribute("data-wpc-ucss-rest"))s.setAttribute("data-wpc-rest-retired","1");s.removeAttribute("data-wpc-rest");S.retired++});
ph.forEach(function(p){try{p.parentNode&&p.parentNode.removeChild(p)}catch(x){}});
h.classList.add("wpc-ucss-healed");S.phase="healed";S.t1=T();try{w.dispatchEvent(new CustomEvent("wpc-ucss-healed",{detail:{n:S.n}}))}catch(x){}
setTimeout(function(){try{(w.wpcResizeWithMenusIsolated||function(f){f()})(function(){w.dispatchEvent(new Event("resize"))});S.resized=1}catch(x){}},50);
}catch(e){if(S.retired)S.phase="error";else abort("exception",made);S.why=String(e&&e.message||e)}})};
var heal=function(why){if(S.phase!=="armed")return;var ph=Q("link[data-wpc-orig-href],style[data-wpc-orig-style]");S.why=why;S.n=ph.length;if(!ph.length||h.classList.contains("wpc-ucss-healed")){S.phase="none";return}
S.phase="loading";S.t0=T();var made=[],pend=0,done=0,tm=0,settle=function(el,ok){if(el.__wpcHealSeen)return;el.__wpcHealSeen=1;ok?S.ok++:S.err++;if(++done>=pend&&S.phase==="loading"){clearTimeout(tm);S.err?abort("error",made):swap(ph,made)}};
ph.forEach(function(p){var el,id=p.getAttribute("data-wpc-orig-id")||"";if(p.tagName==="LINK"){el=d.createElement("link");el.rel="stylesheet";el.media="print";var co=p.getAttribute("crossorigin");if(co!==null)el.setAttribute("crossorigin",co);pend++;el.onload=function(){settle(el,1)};el.onerror=function(){settle(el,0)};el.href=p.getAttribute("data-wpc-orig-href")}else{el=d.createElement("style");el.media="not all";el.textContent=p.textContent}el.setAttribute("data-wpc-healed","1");p.parentNode.insertBefore(el,p);made.push([el,p,p.getAttribute("media")||"",id])});
if(!pend){swap(ph,made);return}tm=setTimeout(function(){if(S.phase==="loading")abort("timeout",made)},8e3)};
var late=function(why){if(w.wpcLateCssDone||!w.wpcDelayV3Cfg){heal(why);return}var f=function(){heal(why)};A(w,"wpc-latecss-applied",f,{once:!0});setTimeout(f,3e3)};
var start=function(){var C=w.wpcDelayV3Cfg,delayed=!!C&&+C.cssOnly!==1||!!d.querySelector('script[type="text/placeholder"],script[type^="wpc-delay"]:not([type="wpc-delay-placeholder"])');S.mode=delayed?"delay":"plain";
if(delayed){if(w.wpcScriptsLoadedAt)late("scripts");else A(w,"wpc-scripts-loaded",function(){late("scripts")},{once:!0})}else if(d.readyState==="complete")heal("load");else A(w,"load",function(){heal("load")},{once:!0})};
if(d.readyState==="loading")A(d,"DOMContentLoaded",start,{once:!0});else start()})();
WPCJS;
        return '<script id="wpc-ucss-heal" data-nodefer="1">' . str_replace("\n", '', $js) . '</script>';
    }

    public function wpc_used_css_droplist_pass($html)
    {

        $startedAt = microtime(true);
        $GLOBALS['wpc_droplist_budget_deadline'] = $startedAt
            + ((float) apply_filters('wpc_used_css_droplist_budget_ms', 400) / 1000);
        try {
            if (empty(self::$settings['used-css']) || self::$settings['used-css'] != '1'
                || !function_exists('wpc_used_css_path') || !defined('WPS_IC_CRITICAL_URL')) {
                return $html;
            }

            $critFiles = (new wps_criticalCss())->criticalExists(true);
            if (empty($critFiles['desktop'])) {
                return $html;
            }
            $critDir = dirname($critFiles['desktop']) . '/';

            if (stripos($critDir, 'http:') === 0 || stripos($critDir, 'https:') === 0
                || strpos($critDir, '://') !== false) {
                return $html;
            }

            $templateKey = @is_file($critDir . 'tpl.txt')
                ? trim((string) @file_get_contents($critDir . 'tpl.txt')) : '';
            if (!empty($GLOBALS['wpc_ucss_twin_tpl'][$critDir]) && is_string($GLOBALS['wpc_ucss_twin_tpl'][$critDir])) {
                $templateKey = $GLOBALS['wpc_ucss_twin_tpl'][$critDir];
            }
            unset($GLOBALS['wpc_ucss_twin_tpl'][$critDir]);
            if (microtime(true) > $GLOBALS['wpc_droplist_budget_deadline']) {
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('droplist-budget-spent', '', '', ['at' => 'tplRead']);
                }
                return $html;
            }

            $usedCssFile = $templateKey !== '' ? wpc_used_css_path($templateKey, $this->isMobile() ? 'mobile' : 'desktop') : '';
            if ($usedCssFile === '' || !(@filesize($usedCssFile) > 64)) {
                $usedCssFile = $templateKey !== '' ? wpc_used_css_path($templateKey) : '';
            }
            if ($usedCssFile === '' || !(@filesize($usedCssFile) > 64)) {
                return $html;
            }
            if (stripos($html, 'id="wpc-used-css"') === false && stripos($html, "id='wpc-used-css'") === false) {
                return $html;
            }
            if (microtime(true) > $GLOBALS['wpc_droplist_budget_deadline']) { return $html; }
            $usedCssSheets = function_exists('wpc_used_css_load_sheets') ? wpc_used_css_load_sheets($templateKey) : [];
            $absorbedSheets = [];
            foreach ($usedCssSheets as $sheet) {

                $disposition = isset($sheet['disposition']) ? strtolower(trim((string) $sheet['disposition'])) : '';
                if ($disposition === 'keep' || ($disposition === '' && !empty($sheet['skip']))) {
                    continue;
                }
                if (!empty($sheet['url'])) {
                    $sheetBasename = strtok(basename((string) parse_url((string) $sheet['url'], PHP_URL_PATH)), '?');
                    if ($sheetBasename !== '' && $sheetBasename !== false) {

                        $absorbedSheets[strtolower($sheetBasename)] = 0;
                    }
                }
            }

            if (empty($absorbedSheets) && function_exists('wpc_used_css_sheets_path')
                && ((function_exists('wp_doing_ajax') && wp_doing_ajax())
                    || (defined('DOING_CRON') && DOING_CRON)
                    || wpc_warm_request())) {
                $sheetsManifestUrl = trim((string) @file_get_contents($critDir . 'used_css_sheets_url.txt'));
                if ($sheetsManifestUrl === '' || strpos($sheetsManifestUrl, 'http') !== 0) {

                    foreach (['used_css_desktop_url.txt', 'used_css_mobile_url.txt'] as $usedCssUrlFile) {
                        $usedCssUrl = trim((string) @file_get_contents($critDir . $usedCssUrlFile));
                        if ($usedCssUrl !== '' && strpos($usedCssUrl, 'http') === 0
                            && preg_match('/^(.*tpl-[a-f0-9]{8,24})\.(?:desktop|mobile)\.css/i', $usedCssUrl, $usedCssUrlMatch)) {
                            $sheetsManifestUrl = $usedCssUrlMatch[1] . '.sheets.json';
                            break;
                        }
                    }
                }
                if ($sheetsManifestUrl !== '' && strpos($sheetsManifestUrl, 'http') === 0
                    && !get_transient('wpc_sheets_heal_' . md5($templateKey))) {
                    set_transient('wpc_sheets_heal_' . md5($templateKey), 1, 600);
                    $manifestResponse = wp_remote_get($sheetsManifestUrl, ['timeout' => 6]);
                    if (function_exists('wpc_net_breaker_refused') && wpc_net_breaker_refused($manifestResponse)) {
                        delete_transient('wpc_sheets_heal_' . md5($templateKey));
                    }
                    $manifestBody = !is_wp_error($manifestResponse) && (int) wp_remote_retrieve_response_code($manifestResponse) === 200
                        ? (string) wp_remote_retrieve_body($manifestResponse) : '';
                    $manifestSheets = json_decode($manifestBody, true);
                    if (is_array($manifestSheets) && isset($manifestSheets[0]['url'])) {
                        wpc_fs_put(wpc_used_css_sheets_path($templateKey), $manifestBody, LOCK_EX);
                        if (function_exists('wpc_cache_first_log')) {
                            wpc_cache_first_log('sheets-manifest-healed', (string) $this->urlKey, '', ['n' => count($manifestSheets)]);
                        }
                        foreach ($manifestSheets as $manifestSheet) {
                            if (!is_array($manifestSheet) || !empty($manifestSheet['skip'])) {
                                continue;
                            }
                            $manifestDisposition = isset($manifestSheet['disposition']) ? strtolower(trim((string) $manifestSheet['disposition'])) : '';
                            if ($manifestDisposition === 'keep') {
                                continue;
                            }
                            if (!empty($manifestSheet['url'])) {
                                $manifestBasename = strtok(basename((string) parse_url((string) $manifestSheet['url'], PHP_URL_PATH)), '?');
                                if ($manifestBasename !== '' && $manifestBasename !== false) {
                                    $absorbedSheets[strtolower($manifestBasename)] = 0;
                                }
                            }
                        }
                    }
                }
            }
            $haveSheetList = !empty($absorbedSheets) && apply_filters('wpc_used_css_droplist', true);
            $ucssHeal = $haveSheetList && self::wpc_ucss_heal_on();
            $ucssHealCount = 0;
            $ucssHealInline = 0;
            $optOutParents = wpc_css_opt_out_parents($html);

            $latestStaleMark = 0;
            foreach (['upgrade', 'all'] as $staleScope) {
                $staleMark = (int) get_transient('wpc_crit_stale_' . md5($staleScope));
                if ($staleMark > $latestStaleMark) {
                    $latestStaleMark = $staleMark;
                }
            }
            $critFresh = !$latestStaleMark || ((int) @filemtime($critFiles['desktop']) > $latestStaleMark);

            if ($haveSheetList) {

                if (microtime(true) > $GLOBALS['wpc_droplist_budget_deadline']) { return $html; }
                $rewritten = preg_replace_callback('~<link\b(?=[^>]*rel=["\']preload["\'])' . WPC_CSS_TAG_ATTRIBUTES . '>~i', function ($m) use ($absorbedSheets, $critFresh) {
                    if (wpc_css_opt_out($m[0]) || !preg_match('/as=["\']style["\']/i', $m[0])) {
                        return $m[0];
                    }
                    if (stripos($m[0], 'fonts.googleapis') !== false || stripos($m[0], 'fonts.bunny') !== false) {
                        return $m[0];
                    }
                    if (self::wpc_consent_sheet($m[0])) {
                        return $m[0];
                    }
                    if (!preg_match('/href=["\']([^"\']+)["\']/i', $m[0], $hm)) {
                        return $m[0];
                    }
                    if (self::wpc_kept_family_sheet($m[0])) {
                        return $m[0];
                    }
                    $wpc_pbn = strtolower((string) strtok(basename((string) parse_url($hm[1], PHP_URL_PATH)), '?'));
                    if ($wpc_pbn !== '' && !isset($absorbedSheets[$wpc_pbn])) {
                        $wpc_psrc = self::wpc_used_css_source_basename($m[0], $hm[1]);
                        if ($wpc_psrc !== '' && isset($absorbedSheets[$wpc_psrc])) { $wpc_pbn = $wpc_psrc; }
                    }
                    if ($wpc_pbn === '' || !isset($absorbedSheets[$wpc_pbn])) {

                        if ($critFresh && !empty($absorbedSheets) && strpos($hm[1], 'wp-content/') !== false && apply_filters('wpc_unlisted_css_late', true)) {
                            $wpc_pt = preg_replace('/(rel)=(["\'])preload\2/i', '$1=$2wpc-late-stylesheet$2', $m[0]);
                            $wpc_pt = preg_replace('/\s+onload=("[^"]*"|\'[^\']*\')/i', '', $wpc_pt);
                            return preg_replace('/\s+as=(["\'])style\1/i', '', $wpc_pt);
                        }
                        return $m[0];
                    }
                    if ($absorbedSheets[$wpc_pbn] === 0) {
                        return ''; 
                    }

                    $wpc_pt = preg_replace('/(rel)=(["\'])preload\2/i', '$1=$2wpc-late-stylesheet$2', $m[0]);
                    $wpc_pt = preg_replace('/\s+onload=("[^"]*"|\'[^\']*\')/i', '', $wpc_pt);
                    $wpc_pt = preg_replace('/\s+as=(["\'])style\1/i', '', $wpc_pt);
                    return $wpc_pt;
                }, $html);
                $html = is_string($rewritten) ? $rewritten : $html;
            }

            $rewritten = preg_replace_callback('~<link\b(?=[^>]*(?:rel|type)=["\']wpc-(?:mobile-|late-)?stylesheet["\'])' . WPC_CSS_TAG_ATTRIBUTES . '>~i', function ($m) use ($absorbedSheets, $haveSheetList, $critFresh, $ucssHeal, &$ucssHealCount) {
                if (wpc_css_opt_out($m[0]) || self::wpc_plan_forced_mark($m[0]) || stripos($m[0], 'fonts.googleapis') !== false || stripos($m[0], 'fonts.bunny') !== false) {
                    return $m[0];
                }
                if (stripos($m[0], 'wpc-used-css') !== false || self::wpc_kept_family_sheet($m[0])) {
                    return $m[0];
                }
                if ($haveSheetList) {
                    if (preg_match('/href=["\']([^"\']+)["\']/i', $m[0], $hm)) {
                        $linkBasename = strtolower((string) strtok(basename((string) parse_url($hm[1], PHP_URL_PATH)), '?'));
                        if (!isset($absorbedSheets[$linkBasename])) {
                            $sourceBasename = self::wpc_used_css_source_basename($m[0], $hm[1]);
                            if ($sourceBasename !== '' && isset($absorbedSheets[$sourceBasename])) { $linkBasename = $sourceBasename; }
                        }
                        if (!isset($absorbedSheets[$linkBasename])) {

                            if ($critFresh && !empty($absorbedSheets) && strpos($hm[1], 'wp-content/') !== false && apply_filters('wpc_unlisted_css_late', true)) {
                                return preg_replace('/(rel|type)=(["\'])wpc-(?:mobile-)?stylesheet\2/i', '$1=$2wpc-late-stylesheet$2', $m[0]);
                            }
                            return $m[0];
                        }
                        if ($absorbedSheets[$linkBasename] === 0) {
                            $healPlaceholder = $ucssHeal ? self::wpc_ucss_heal_link_placeholder($m[0]) : '';
                            $ucssHealCount += $healPlaceholder !== '' ? 1 : 0;
                            return $healPlaceholder;
                        }
                    } else {
                        return $m[0];
                    }
                }

                if (!$haveSheetList) {
                    return $m[0];
                }

                return preg_replace('/(rel|type)=(["\'])wpc-(?:mobile-)?stylesheet\2/i', '$1=$2wpc-late-stylesheet$2', $m[0]);
            }, $html);
            $html = is_string($rewritten) ? $rewritten : $html;

            if ($haveSheetList) {
                $rewritten = preg_replace_callback('~<style\b(?=[^>]*\btype=["\']wpc-(?:mobile-)?stylesheet["\'])' . WPC_CSS_TAG_ATTRIBUTES . '>.*?</style>~is', function ($m) use ($absorbedSheets, $ucssHeal, &$ucssHealCount, &$ucssHealInline, $optOutParents) {
                    if (wpc_css_opt_out($m[0], $optOutParents) || !preg_match('/\bid=["\']([^"\']+)["\']/i', $m[0], $im)) {
                        return $m[0];
                    }
                    $styleId = strtolower(trim((string) $im[1]));

                    if (strpos($styleId, 'wp-emoji') !== false || strpos($styleId, 'global-styles') !== false || self::wpc_consent_sheet($styleId)) {
                        return $m[0];
                    }
                    if ($styleId === '' || !isset($absorbedSheets[$styleId])) {
                        return $m[0]; 
                    }
                    if ($absorbedSheets[$styleId] === 0) {
                        $healPlaceholder = $ucssHeal ? self::wpc_ucss_heal_style_placeholder($m[0]) : '';
                        $ucssHealInline += strlen($healPlaceholder);
                        $ucssHealCount += $healPlaceholder !== '' ? 1 : 0;
                        return $healPlaceholder;
                    }
                    return preg_replace('/(type)=(["\'])wpc-(?:mobile-)?stylesheet\2/i', '$1=$2wpc-late-stylesheet$2', $m[0], 1);
                }, $html);
                $html = is_string($rewritten) ? $rewritten : $html;
            }
            if ($ucssHeal && $ucssHealCount > 0) {
                if ($ucssHealInline > (int) apply_filters('wpc_ucss_heal_inline_cap', 32768)) {
                    $stripped = preg_replace_callback('/<link data-wpc-orig-href="[^"]*"[^>]*>|<style type="text\/plain" data-wpc-orig-style="1"[^>]*>.*?<\/style>/is',
                        function ($m) use ($optOutParents) { return wpc_css_opt_out($m[0], $optOutParents) ? $m[0] : ''; }, $html);
                    $html = is_string($stripped) ? $stripped : $html;
                } else {
                    $bodyClose = strripos($html, '</body>');
                    $html = $bodyClose === false ? $html . self::wpc_ucss_heal_snippet()
                        : substr_replace($html, self::wpc_ucss_heal_snippet(), $bodyClose, 0);
                }
            }
            return $html;
        } catch (\Throwable $e) {
            return $html;
        }
    }

    public function lazyCSS($html, $parkAllowed, wps_ic_font_face_set $fontFaces, $imageReader = null, $planRules = null)
    {
        wpc_css_lanes_inputs($html);

        if (!preg_match('/id=(["\'])wpc-critical-css\1/si', $html)) {
            return $html;
        }

        $witness = $imageReader === null ? $html : $imageReader->imageReadDocument($html, false);
        if (apply_filters('wpc_icon_content_audit', true)) {
            static $iconAuditDone = false;
            if (!$iconAuditDone && function_exists('wpc_cache_first_log')) {
                $iconAuditDone = true;
                $iconContentRules = (int) preg_match_all('/content\s*:\s*(["\'])\\\\[ef][0-9a-f]{3}\1/i', $witness);
                if ($iconContentRules > 0
                    && preg_match('/<link\b[^>]*(?:fontawesome|font-awesome|eicons|dashicons)[^>]*>/i', $witness, $iconLinkMatch)
                    && preg_match('/(?:rel|type)\s*=\s*["\']wpc-(?:late-|mobile-)?stylesheet["\']/i', $iconLinkMatch[0])) {
                    wpc_cache_first_log('crit-icon-content-deferred-face', '', '', [
                        'icon_content_rules' => $iconContentRules,
                        'deferred_sheet' => substr(preg_replace('/\s+/', ' ', $iconLinkMatch[0]), 0, 120),
                    ]);
                }
            }
        }

        $previousParkAllowed = self::set_park_allowed($parkAllowed);
        self::wpc_lscwp_keep_inline_arm($parkAllowed);
        $previousKeptFamilies = self::set_kept_families($parkAllowed && class_exists('wps_ic_js_delay_v3') ? wps_ic_js_delay_v3::wpc_kept_families($witness) : []);
        self::$linkInertRanges = self::wpc_link_inert_ranges($html);
        self::$consentInlineOk = self::wpc_consent_css_inline_ok($witness);
        $optOutParents = wpc_css_opt_out_parents($html);
        self::$planMarked = [];
        if ($planRules !== null && class_exists('wps_ic_atf_observation') && wps_ic_atf_observation::planV2()) {
            self::$planCss = $this->wpc_plan_v2_bind($html, $witness);
        } else {
            self::$planCss = $planRules === null ? [] : self::wpc_plan_css_bind($planRules, $html, $witness);
        }
        $planStyleDrop = isset(self::$planCss['style_drop']) ? self::$planCss['style_drop'] : [];
        $rewrittenHtml = preg_replace_callback('~<link\b(' . WPC_CSS_TAG_ATTRIBUTES . ')>~i', [__CLASS__, 'cssLinkLazyAt'], $html, -1, $linkCount, PREG_OFFSET_CAPTURE);
        self::$planCss = [];
        self::$linkInertRanges = [];
        self::$consentInlineOk = false;
        $html = is_string($rewrittenHtml) ? $rewrittenHtml : $html;
        $html = self::wpc_consent_prefill($html);
        $textRanges = null;
        if ($parkAllowed && stripos($html, '@font-face') !== false && function_exists('wpc_face_block_live_on') && wpc_face_block_live_on()) {
            $textRanges = self::wpc_inert_text_ranges($html);
        }
        $rewrittenHtml = preg_replace_callback('/(?<!<defs>)<style\b(.*?)<\/style\s*>/si', function ($m) use ($optOutParents, $fontFaces, $textRanges, $planStyleDrop) {
            $at = $m[0][1];
            if (isset($planStyleDrop[$m[0][0]])) {
                wpc_css_lanes_replaced($m[0][0], '');
                return '';
            }
            $m = [$m[0][0], $m[1][0]];
            $out = $this->cssStyleLazy($m, $optOutParents, self::wpc_face_owner_at($fontFaces, $textRanges, $at));
            wpc_css_lanes_replaced($m[0], $out);
            return $out;
        }, $html, -1, $styleCount, PREG_OFFSET_CAPTURE);
        $html = is_string($rewrittenHtml) ? $rewrittenHtml : $html;
        self::set_park_allowed($previousParkAllowed);

        if ($parkAllowed) {
            $html = $this->wpc_used_css_droplist_pass($html);
        }
        wpc_css_lanes_decided($html, $parkAllowed);
        self::set_kept_families($previousKeptFamilies);
        $html = $this->wpc_combine_parked_css($html);
        try {
            $relocatedCritFaces = [];
            $alignedHtml = preg_replace_callback('/(<style\b[^>]*id="wpc-critical-css"[^>]*>)(.*?)(<\/style>)/is', function ($m) use (&$relocatedCritFaces) {
                if (wpc_css_opt_out($m[0])) {
                    return $m[0];
                }
                $critCss = self::wpc_align_crit_urls_to_zone($m[2]);

                if (apply_filters('wpc_crit_faces_relocate', true) && stripos($critCss, '@font-face') !== false) {
                    $critCss = (string) preg_replace_callback('/@font-face\s*\{[^}]*\}/is', function ($f) use (&$relocatedCritFaces) {
                        if (stripos($f[0], 'url(') === false || wpc_css_has_data_url($f[0])) {
                            return $f[0];
                        }
                        $relocatedCritFaces[] = $f[0];
                        return '';
                    }, $critCss);
                }
                return $m[1] . $critCss . $m[3];
            }, $html);
            $html = is_string($alignedHtml) ? $alignedHtml : $html;

            if (stripos($html, 'data-wpc-endbody="1"') !== false && function_exists('wpc_inject_before_body_close')) {
                $endBodyTags = [];
                $htmlWithoutEndBodyTags = preg_replace_callback('~<(?:link|style)\b(?=[^>]*data-wpc-endbody="1")' . WPC_CSS_TAG_ATTRIBUTES . '>(?:</style>)?~i', function ($m) use (&$endBodyTags, $optOutParents) {
                    if (wpc_css_opt_out($m[0], $optOutParents)) {
                        return $m[0];
                    }
                    $endBodyTags[] = $m[0];
                    return '';
                }, $html);
                if (is_string($htmlWithoutEndBodyTags) && !empty($endBodyTags)) {
                    $html = wpc_inject_before_body_close($htmlWithoutEndBodyTags, implode('', $endBodyTags));
                }
            }
            if (!empty($relocatedCritFaces)) {

                $fontFaces->add(implode('', $relocatedCritFaces), 'crit-tag-relocation', false);
            }
        } catch (\Throwable $e) {
        }

        try {
            $deferredHrefs = [];
            $planDeferredHrefs = [];
            $preloadDocument = null;
            if (preg_match_all('/<link\b[^>]*(?:rel|type)=["\']wpc-(?:mobile-|late-)?stylesheet["\'][^>]*>/i', $html, $deferredLinkMatches)) {
                foreach ($deferredLinkMatches[0] as $deferredLinkTag) {
                    if (!wpc_css_opt_out($deferredLinkTag) && preg_match('/\bhref\s*=\s*["\']([^"\']+)["\']/i', $deferredLinkTag, $hrefMatch)) {
                        if (preg_match('/\sdata-wpc-p\s*=/i', $deferredLinkTag)) {
                            if ($preloadDocument === null) {
                                $verbFile = WPS_IC_DIR . 'classes/plan/verb_u7.php';
                                if (!is_file($verbFile) || !is_readable($verbFile) || (include_once $verbFile) === false) {
                                    return $html;
                                }
                                $preloadDocument = new wps_ic_plan_rules([]);
                                $preloadDocument->setDocumentBase($html);
                            }
                            foreach (wps_ic_plan_verb_u7::assetKeys($hrefMatch[1], $preloadDocument) as $key) {
                                $planDeferredHrefs[$key] = 1;
                            }
                        } else {
                            $deferredHrefs[strtolower((string) preg_replace('/[?#].*$/', '', $hrefMatch[1]))] = 1;
                        }
                    }
                }
            }
            if (!empty($deferredHrefs) || !empty($planDeferredHrefs)) {
                $rewrittenHtml = preg_replace_callback('/<link\b[^>]*\brel=["\']preload["\'][^>]*>/i', function ($m) use ($deferredHrefs, $planDeferredHrefs, $preloadDocument) {
                    if (wpc_css_opt_out($m[0])) { return $m[0]; }
                    if (stripos($m[0], 'as="style"') === false && stripos($m[0], "as='style'") === false) { return $m[0]; }
                    if (stripos($m[0], 'onload') !== false) { return $m[0]; }
                    if (!preg_match('/\bhref\s*=\s*["\']([^"\']+)["\']/i', $m[0], $pm)) { return $m[0]; }
                    $preloadHref = strtolower((string) preg_replace('/[?#].*$/', '', $pm[1]));
                    if (isset($deferredHrefs[$preloadHref])) { return ''; }
                    if (!empty($planDeferredHrefs)) {
                        foreach (wps_ic_plan_verb_u7::assetKeys($pm[1], $preloadDocument) as $key) {
                            if (isset($planDeferredHrefs[$key])) {
                                return '';
                            }
                        }
                    }
                    return $m[0];
                }, $html);
                $html = is_string($rewrittenHtml) ? $rewrittenHtml : $html;
            }
        } catch (\Throwable $e) {

        }

        $document = $imageReader === null ? $html : $imageReader->imageReadDocument($html, false);
        $pageSheetsSlices = self::wpc_page_sheets_header_slices($html, $document);
        for ($group = count($pageSheetsSlices) - 1; $group >= 0; $group--) {
            if ($pageSheetsSlices[$group]['at'] !== null) {
                $html = substr_replace($html, '<style id="wpc-header-css-slice">' . $pageSheetsSlices[$group]['css'] . "</style>\r\n", $pageSheetsSlices[$group]['at'], 0);
            }
        }

        return $html;
    }

    public static function wpc_own_style_tag_id($fullTag)
    {
        if (!is_string($fullTag) || $fullTag === '') {
            return '';
        }
        if (!preg_match('/<style\b[^>]*?\sid\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $fullTag, $m)) {
            return '';
        }
        $ownStyleId = '';
        for ($i = 1; $i <= 3; $i++) {
            if (isset($m[$i]) && $m[$i] !== '') {
                $ownStyleId = trim($m[$i]);
                break;
            }
        }
        return preg_match('/^wpc-[A-Za-z0-9_-]+$/i', $ownStyleId) === 1 ? $ownStyleId : '';
    }

    public static function wpc_is_own_style_live($fullTag)
    {
        $ownStyleId = self::wpc_own_style_tag_id($fullTag);
        if ($ownStyleId === '') {
            return false;
        }
        return (bool) apply_filters('wpc_own_guard_style_live', true, $ownStyleId);
    }

    public static function wpc_etcache_sheet($fullTag)
    {
        if (stripos($fullTag, '/et-cache/') !== false) {
            return true;
        }
        if (stripos($fullTag, '/cache/wpc-hostfix/') === false
            || !preg_match('/(?:^|\s)href\s*=\s*(["\'])([^"\']+)\1/i', $fullTag, $m)) {
            return false;
        }
        $path = (string) parse_url($m[2], PHP_URL_PATH);
        if (stripos($path, '/cache/wpc-hostfix/') === false) {
            return false;
        }
        return preg_match('/^et-(?:core-unified|divi-dynamic|divi-customizer)-/i', basename($path)) === 1;
    }

    public static function wpc_divi_live_css_off()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('divi_live_css_off') === 1;
    }

    public static function wpc_etcache_kept_live($fullTag)
    {
        return apply_filters('wpc_etcache_live', true) && !self::wpc_divi_live_css_off() && self::wpc_etcache_sheet($fullTag);
    }

    private static $etcacheInlineBytes = 0;

    private static function wpc_etcache_inline_host_ok($href)
    {
        $href = trim((string) $href);
        $host = strtolower((string) parse_url($href, PHP_URL_HOST));
        if ($host === '') {
            return strpos($href, '//') !== 0 && preg_match('#^[a-z][a-z0-9+.\-]*:#i', $href) !== 1;
        }
        $own = [];
        foreach ([self::$siteUrl, self::$homeUrl, function_exists('home_url') ? home_url('/') : ''] as $url) {
            $ownHost = strtolower((string) parse_url('//' . preg_replace('#^[a-z][a-z0-9+.\-]*://#i', '', trim((string) $url)), PHP_URL_HOST));
            if ($ownHost !== '') {
                $own[] = $ownHost;
            }
        }
        $zoneHost = strtolower((string) strtok((string) self::$zoneName, '/'));
        if ($zoneHost !== '') {
            $own[] = $zoneHost;
        }

        return in_array($host, $own, true);
    }

    private static function wpc_etcache_copy_source_url($href, $path)
    {
        if (stripos($path, '/cache/wpc-hostfix/') === false
            || !preg_match('/^et-(?:core-unified|divi-dynamic)-/i', basename($path))
            || !class_exists('wps_cdn_rewrite') || !method_exists('wps_cdn_rewrite', 'wpc_sheet_copy_source')) {
            return '';
        }
        $src = (string) wps_cdn_rewrite::wpc_sheet_copy_source(basename($path));
        if ($src === '' || $src[0] !== '/' || stripos($src, '/et-cache/') === false || strpos($src, '..') !== false) {
            return '';
        }
        $origin = preg_match('#^((?:https?:)?//[^/?\#]+)#i', trim((string) $href), $om) ? $om[1] : '';

        return $origin . $src;
    }

    public static function wpc_etcache_live_inline_on()
    {
        $on = function_exists('wpc_policy_cohort') && wpc_policy_cohort('etcache_live_inline') === 1;

        return (bool) apply_filters('wpc_etcache_live_inline', $on);
    }

    public static function wpc_etcache_live_sheet_inline($fullTag)
    {
        try {
            $fullTag = (string) $fullTag;
            if (!self::wpc_etcache_live_inline_on() || !class_exists('wps_ic_asset_version') || !self::wpc_etcache_kept_live($fullTag)) {
                return '';
            }
            $a = self::wpc_link_attrs($fullTag);
            if (!is_array($a) || !isset($a['rel'], $a['href']) || strtolower(trim($a['rel'])) !== 'stylesheet'
                || trim($a['href']) === '' || isset($a['onload']) || isset($a['disabled']) || isset($a['integrity'])) {
                return '';
            }
            $media = isset($a['media']) ? strtolower(trim($a['media'])) : '';
            if ($media !== '' && $media !== 'all') {
                return '';
            }
            $href = trim($a['href']);
            $path = (string) parse_url($href, PHP_URL_PATH);
            $rebaseUrl = $href;
            if (stripos($path, '/et-cache/') === false) {
                $rebaseUrl = self::wpc_etcache_copy_source_url($href, $path);
                if ($rebaseUrl === '') {
                    return '';
                }
            }
            if (!self::wpc_etcache_inline_host_ok($href)) {
                return '';
            }
            $file = wps_ic_asset_version::local_path($href);
            if ($file === '' || strtolower(substr($file, -4)) !== '.css') {
                return '';
            }
            $size = (int) @filesize($file);
            if ($size <= 0 || $size > 16384 || self::$etcacheInlineBytes + $size > 32768) {
                return '';
            }
            $css = @file_get_contents($file);
            if (!is_string($css) || trim($css) === '' || stripos($css, '</style') !== false || stripos($css, '@import') !== false
                || stripos($css, '@font-face') !== false) {
                return '';
            }
            $css = (string) preg_replace('/^\xEF\xBB\xBF/', '', $css);
            $css = (string) preg_replace('/^\s*@charset\s+[^;]+;/i', '', $css);
            $css = self::wpc_family_sheet_rebase($css, $rebaseUrl);
            if (!is_string($css) || trim($css) === '' || stripos($css, '</style') !== false) {
                return '';
            }
            $attrs = '';
            if (isset($a['id']) && trim($a['id']) !== '') {
                $attrs .= ' id="' . htmlspecialchars(trim($a['id']), ENT_QUOTES) . '"';
            }
            $attrs .= ' data-etcache-inline="' . htmlspecialchars($path, ENT_QUOTES) . '"';
            self::$etcacheInlineBytes += $size;

            return '<style' . $attrs . '>' . $css . '</style>';
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function wpc_theme_critical_kept_live($fullTag)
    {
        if (!apply_filters('wpc_theme_critical_live', true)) {
            return false;
        }
        $declares = '/\b(?:id|class)=["\'][^"\']*(?:critical|et-divi-userfonts|divi-style-parent-inline|off-canvas-hide-on-load|et-vb-global-data)[^"\']*["\']/i';
        if (!preg_match($declares, $fullTag)) {
            return false;
        }
        if (!self::wpc_divi_live_css_off()) {
            return true;
        }
        $withoutDesign = preg_replace('/\bid=(["\'])(?:divi-dynamic-critical-inline-css|et-critical-inline-css|divi-style-parent-inline(?:-inline)?(?:-css)?)\1/i', '', (string) $fullTag);
        return is_string($withoutDesign) && preg_match($declares, $withoutDesign) === 1;
    }

    public static function wpc_css_hides_until_js($css)
    {
        $css = (string) preg_replace('~<style\b[^>]*>|</style>~i', '', substr((string) $css, 0, 262144));
        if ($css === '' || !preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER)) {
            return false;
        }
        $parts = self::wpc_hide_reader_parts();
        $classes = 'slick-initialized|swiper-initialized|swiper-container-initialized|owl-loaded|is-initialized|flickity-enabled|splide--initialized|tns-slider|glide--slider' . implode('', array_map(function ($class) {
            return '|' . preg_quote($class, '/');
        }, $parts['init']));
        $negated = '/:not\(\s*\.(?:' . $classes . ')\s*\)/i';
        $named = '/\.(?:' . $classes . ')\b/i';
        $plain = function ($selector) use ($negated, $named) {
            return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace($named, '', (string) preg_replace($negated, '', $selector))));
        };
        $hidden = [];
        $shown = [];
        foreach ($rules as $rule) {
            foreach (explode(',', $rule[1]) as $selector) {
                $selector = trim($selector);
                $key = $plain($selector);
                if ($key === '') {
                    continue;
                }
                $namesClass = preg_match($named, (string) preg_replace($negated, '', $selector)) === 1;
                if ($namesClass) {
                    if (preg_match('/visibility\s*:\s*visible|opacity\s*:\s*1(?:\.0*)?\s*(?:[;!]|$)|display\s*:\s*(?:block|flex|grid|inline-block|inline-flex)/i', $rule[2])) {
                        $shown[$key] = true;
                    }
                } elseif (preg_match('/visibility\s*:\s*hidden|opacity\s*:\s*' . $parts['opacity'] . '|display\s*:\s*none/i', $rule[2])) {
                    $hidden[$key] = true;
                }
            }
            if (array_intersect_key($hidden, $shown) !== []) {
                return true;
            }
        }

        return false;
    }

    public static function wpc_hide_reader_parts()
    {
        $on = function_exists('wpc_safe_delay_on') && wpc_safe_delay_on('families');
        return ['init' => $on ? ['n2-ss-loaded'] : [], 'opacity' => $on ? '(?:0(?![.\d])|0?\.0{2,}\d*)' : '0(?![.\d])'];
    }

    public static function wpc_script_init_classes()
    {
        return array_values(array_filter((array) apply_filters('wpc_script_init_classes', array_merge(['slick-initialized', 'swiper-initialized', 'swiper-container-initialized',
            'owl-loaded', 'flickity-enabled', 'splide--initialized', 'tns-slider', 'glide--slider'], self::wpc_hide_reader_parts()['init'])), 'is_string'));
    }

    public static function wpc_css_hide_until_js_pairs($css)
    {
        $classes = implode('|', array_map(function ($class) {
            return preg_quote($class, '/');
        }, self::wpc_script_init_classes()));
        $css = substr((string) $css, 0, 2097152);
        if ($classes === '' || !preg_match('/\.(?:' . $classes . ')(?![\w-])/i', $css)) {
            return [];
        }
        $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
        if ($css === '' || !preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER)) {
            return [];
        }
        $negated = '/:not\(\s*\.(' . $classes . ')\s*\)/i';
        $named = '/\.(' . $classes . ')(?![\w-])/i';
        $hideProps = ['visibility' => '/visibility\s*:\s*hidden/i', 'opacity' => '/opacity\s*:\s*' . self::wpc_hide_reader_parts()['opacity'] . '/i', 'display' => '/display\s*:\s*none/i'];
        $showProps = ['visibility' => '/visibility\s*:\s*visible/i', 'opacity' => '/opacity\s*:\s*1(?:\.0*)?\s*(?:[;!]|$)/i',
            'display' => '/display\s*:\s*(?:block|flex|grid|inline-block|inline-flex)/i'];
        $hidden = [];
        $shown = [];
        $pairs = [];
        foreach ($rules as $rule) {
            $hides = [];
            $shows = [];
            foreach ($hideProps as $prop => $pattern) {
                if (preg_match($pattern, $rule[2])) {
                    $hides[] = $prop;
                }
            }
            foreach ($showProps as $prop => $pattern) {
                if (preg_match($pattern, $rule[2])) {
                    $shows[] = $prop;
                }
            }
            if ($hides === [] && $shows === []) {
                continue;
            }
            foreach (explode(',', $rule[1]) as $selector) {
                $selector = trim($selector);
                $withoutNot = (string) preg_replace($negated, '', $selector);
                $key = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace($named, '', $withoutNot)));
                if ($key === '' || $key[0] === '@') {
                    continue;
                }
                if (preg_match($named, $withoutNot, $own)) {
                    foreach ($shows as $prop) {
                        $shown[$key][$prop][strtolower($own[1])] = true;
                    }
                    continue;
                }
                foreach ($hides as $prop) {
                    $hidden[$key][$prop] = true;
                    if (preg_match_all($negated, $selector, $until)) {
                        foreach ($until[1] as $class) {
                            $pairs[$key . '|' . $prop . '|' . strtolower($class)] = ['key' => $key, 'prop' => $prop, 'shown' => strtolower($class)];
                        }
                    }
                }
            }
        }
        foreach ($hidden as $key => $props) {
            foreach (array_keys($props) as $prop) {
                foreach (array_keys(isset($shown[$key][$prop]) ? $shown[$key][$prop] : []) as $class) {
                    $pairs[$key . '|' . $prop . '|' . $class] = ['key' => $key, 'prop' => $prop, 'shown' => $class];
                }
            }
        }
        return array_values($pairs);
    }

    public static function wpc_inert_text_ranges($html)
    {
        $html = (string) $html;
        $ranges = [];
        $offset = 0;
        $length = strlen($html);
        while ($offset < $length) {
            $found = preg_match('~<!--|<(script|noscript|template|textarea)\b~i', $html, $open, PREG_OFFSET_CAPTURE, $offset);
            if ($found === false) {
                return null;
            }
            if ($found === 0) {
                break;
            }
            $start = $open[0][1];
            if ($open[0][0] === '<!--') {
                $close = strpos($html, '-->', $start + 4);
                $end = $close === false ? $length : $close + 3;
            } else {
                $close = stripos($html, '</' . $open[1][0], $start + 1);
                $end = $close === false ? $length : $close + 2 + strlen($open[1][0]);
            }
            $ranges[] = [$start, $end];
            $offset = max($end, $start + 1);
        }

        return $ranges;
    }

    public static function wpc_face_owner_at($fontFaces, $textRanges, $at)
    {
        if (!is_array($textRanges)) {
            return null;
        }
        foreach ($textRanges as $range) {
            if ($at >= $range[0] && $at < $range[1]) {
                return null;
            }
        }

        return $fontFaces;
    }

    public static function wpc_split_top_level_faces($css)
    {
        $css = (string) $css;
        $length = strlen($css);
        $faces = [];
        $rest = '';
        $depth = 0;
        $quote = '';
        $i = 0;
        while ($i < $length) {
            $char = $css[$i];
            if ($quote !== '') {
                $rest .= $char;
                if ($char === '\\' && $i + 1 < $length) {
                    $rest .= $css[++$i];
                } elseif ($char === $quote) {
                    $quote = '';
                }
                $i++;
                continue;
            }
            if ($char === '/' && $i + 1 < $length && $css[$i + 1] === '*') {
                $close = strpos($css, '*/', $i + 2);
                $stop = $close === false ? $length : $close + 2;
                $rest .= substr($css, $i, $stop - $i);
                $i = $stop;
                continue;
            }
            if ($char === '"' || $char === "'") {
                $quote = $char;
                $rest .= $char;
                $i++;
                continue;
            }
            if ($depth === 0 && $char === '@' && strncasecmp(substr($css, $i, 10), '@font-face', 10) === 0
                && preg_match('/\G\s*\{/A', $css, $brace, 0, $i + 10)) {
                $j = $i + 10 + strlen($brace[0]);
                $innerQuote = '';
                while ($j < $length) {
                    $c = $css[$j];
                    if ($innerQuote !== '') {
                        if ($c === '\\' && $j + 1 < $length) {
                            $j += 2;
                            continue;
                        }
                        if ($c === $innerQuote) {
                            $innerQuote = '';
                        }
                    } elseif ($c === '"' || $c === "'") {
                        $innerQuote = $c;
                    } elseif ($c === '{' || $c === '}') {
                        break;
                    }
                    $j++;
                }
                if ($j < $length && $css[$j] === '}') {
                    $faces[] = substr($css, $i, $j + 1 - $i);
                    $i = $j + 1;
                    continue;
                }
            }
            if ($char === '{') {
                $depth++;
            } elseif ($char === '}' && $depth > 0) {
                $depth--;
            }
            $rest .= $char;
            $i++;
        }

        return [$faces, $rest];
    }

    public static function wpc_lift_inline_faces($fullTag, wps_ic_font_face_set $fontFaces)
    {
        if (!function_exists('wpc_face_block_live_on') || !wpc_face_block_live_on()
            || !preg_match('/^(<style\b([^>]*)>)(.*?)(<\/style\s*>)$/is', (string) $fullTag, $parts)
            || stripos($parts[3], '@font-face') === false
            || preg_match('/\bid\s*=\s*["\']?wpc-/i', $parts[2])
            || (preg_match('/\btype\s*=\s*["\']?([^"\'\s>]+)/i', $parts[2], $typeMatch) && stripos($typeMatch[1], 'css') === false)) {
            return $fullTag;
        }
        if (preg_match('/(?<![\w-])media\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $parts[2], $mediaMatch)) {
            $media = strtolower(trim(isset($mediaMatch[3]) ? $mediaMatch[3] : (isset($mediaMatch[2]) && $mediaMatch[2] !== '' ? $mediaMatch[2] : $mediaMatch[1])));
            if (!in_array($media, ['', 'all', 'screen'], true)) {
                return $fullTag;
            }
        }
        list($faces, $rest) = self::wpc_split_top_level_faces($parts[3]);
        if (!$faces) {
            return $fullTag;
        }
        $fontFaces->add(implode('', $faces), wps_ic_font_face_set::ORIGIN_LIVE_CARRIER, true);
        $selectors = trim((string) preg_replace('~/\*.*?\*/~s', '', $rest));

        return $selectors === '' ? '' : $parts[1] . $rest . $parts[4];
    }

    public function cssStyleLazy($html, array $optOutParents = [], $fontFaces = null)
    {
        $fullTag = $html[0];

        if (wpc_css_opt_out($fullTag, $optOutParents)) {
            wpc_css_lanes_excluded($fullTag);
            return $fullTag;
        }

        if (!self::$parkAllowed) {
            return $fullTag;
        }

        if (self::wpc_etcache_kept_live($fullTag)) {
            return $fullTag;
        }

        $lazyCss = 'wpc-stylesheet';

        if (strpos($fullTag, 'wpc-critical-css') !== false
            || strpos($fullTag, 'data-wpc-family-inline=') !== false
            || strpos($fullTag, 'wpc-gfont-atf') !== false
            || strpos($fullTag, 'wpc-elementor-anim-start') !== false
            || strpos($fullTag, 'wpc-atf-reveal') !== false
            || strpos($fullTag, 'wpc-font-fallbacks') !== false

            || strpos($fullTag, 'wpc-font-carrier') !== false

            || strpos($fullTag, 'wpc-body-guard') !== false
            || strpos($fullTag, 'wpc-lazy-thumb-bgfix') !== false

            || strpos($fullTag, 'wpc-lcp-bg-authority') !== false
            || strpos($fullTag, 'wpc-bgvideo-contain') !== false

            || strpos($fullTag, 'wpc-cls-reserve') !== false
            || strpos($fullTag, 'wpc-presc-reserve') !== false

            || strpos($fullTag, 'wpc-cv-guard') !== false

            || strpos($fullTag, 'wpc-icon-guard') !== false

            || strpos($fullTag, 'wpc-late-faces') !== false

            || strpos($fullTag, 'wpc-fonts-css') !== false

            || strpos($fullTag, 'wpc-icon-faces') !== false

            || strpos($fullTag, 'wpc-anim-reveal') !== false
            || strpos($fullTag, 'wpc-emoji-guard') !== false
            || strpos($fullTag, 'wp-emoji') !== false
            || strpos($fullTag, 'global-styles') !== false

            || self::wpc_is_own_style_live($fullTag)

            || self::wpc_consent_sheet($fullTag)
            || strpos($fullTag, 'wpc-font-subsets') !== false

            || strpos($fullTag, 'wpc-used-css') !== false
            || strpos($fullTag, 'data-wpc-ucss') !== false
            || (function_exists('wpc_font_localizer_sheet') && wpc_font_localizer_sheet($fullTag))) {
            return $fullTag;
        }

        if (strpos($fullTag, 'rs6') !== false) {

        }

        if (self::wpc_theme_critical_kept_live($fullTag)) {
            return $fullTag;
        }

        if (stripos($fullTag, '<link') !== false
            && self::wpc_etcache_kept_live($fullTag)) {
            return $fullTag;
        }

        if (apply_filters('wpc_inline_geometry_live', true)
            && strlen($fullTag) <= 3072
            && preg_match('/<style\b[^>]*>(.*?)<\/style>/is', $fullTag, $geometryStyleMatch)
            && preg_match('/(?:^|[,{}\s])#(?:section|row|col|text|image|banner|gap|btn|video|title|divider)[_-]\d/i', (string) $geometryStyleMatch[1])
            && preg_match('/\b(?:padding|margin|min-height|height|width|top|bottom|left|right|flex-basis|line-height|font-size)(?:-[a-z]+)?\s*:/i', (string) $geometryStyleMatch[1])) {
            return $fullTag;
        }

        if ((stripos($fullTag, 'sb-youtube') !== false || stripos($fullTag, 'sby_styles') !== false
                || stripos($fullTag, 'sby-styles') !== false)
            && apply_filters('wpc_keep_sby_family', true)) {
            return $fullTag;
        }

        if (strpos($fullTag, '--gb-carousel-') !== false) {
            return $fullTag;
        }

        if (strpos($fullTag, 'elementor-post') !== false || strpos($fullTag, '/elementor/') !== false || strpos($fullTag, 'admin-bar') !== false) {
            $lazyCss = 'wpc-mobile-stylesheet';
        } elseif (strpos($fullTag, 'preload') !== false) {
            $lazyCss = 'wpc-mobile-stylesheet';
        }

        if (stripos($fullTag, 'fontawesome') !== false || stripos($fullTag, 'font-awesome') !== false) {
            $wpc_fao = get_option(defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings');
            if (apply_filters('wpc_fa_optimize', is_array($wpc_fao) && !empty($wpc_fao['fontawesome-optimize']) && $wpc_fao['fontawesome-optimize'] == '1')) {
                $lazyCss = 'wpc-late-stylesheet';
            }
        }

        if (function_exists('wpc_icon_kit_after_hero_on') && wpc_icon_kit_after_hero_on() && class_exists('wps_ic_js_delay_v3') && wps_ic_js_delay_v3::wpc_icon_kit_imports($fullTag)) {
            $lazyCss = 'wpc-late-stylesheet';
        }

        if (self::$excludes_class->strInArray($fullTag, self::$excludes_class->criticalCSSExcludes())) {
            wpc_css_lanes_excluded($fullTag);
            return $fullTag;
        }

        if ($lazyCss !== 'wpc-late-stylesheet' && $fontFaces instanceof wps_ic_font_face_set) {
            $fullTag = self::wpc_lift_inline_faces($fullTag, $fontFaces);
            if ($fullTag === '') {
                return '';
            }
        }

        if (preg_match('/<style\b[^>]*\btype\s*=/i', $fullTag)) {

            $pattern = '/<style(\s*[^>]*)\s+type=("|\')text\/css("|\')([^>]*)>/i';

            $fullTag = preg_replace($pattern, '<style$1 type=\'' . $lazyCss . '\'$4>', $fullTag);
        } else {
            $fullTag = preg_replace('/<style\b/i', '<style type="' . $lazyCss . '"', $fullTag, 1);
        }

        if ($lazyCss === 'wpc-stylesheet' && function_exists('wpc_policy_cohort') && wpc_policy_cohort('css_order') && self::wpc_css_hides_until_js($fullTag)) {
            $fullTag = preg_replace('/<style\b([^>]*)>/i', '<style$1 data-wpc-hold="js">', $fullTag, 1);
        }

        if (strpos($fullTag, $lazyCss) !== false
            && apply_filters('wpc_theme_state_eager', true)
            && preg_match('/\[data-(?:[a-z]+-)?theme[=\]]|\[data-dark|\.dark-mode/i', $fullTag)
            && preg_match('/<style\b[^>]*>(.*?)<\/style>/is', $fullTag, $themeStyleMatch)) {
            $themeStateRules = '';

            $topLevelCss = preg_replace('/@[^{}]*\{[^{}]*(?:\{[^{}]*\}[^{}]*)*\}/s', '', (string) $themeStyleMatch[1]);
            if (preg_match_all('/([^{}@]+)(\{[^{}]*\})/s', (string) $topLevelCss, $ruleMatches, PREG_SET_ORDER)) {
                foreach ($ruleMatches as $rule) {
                    if (preg_match('/\[data-(?:[a-z]+-)?theme[=\]]|\[data-dark|\.dark-mode/i', $rule[1])
                        && strlen($themeStateRules) + strlen($rule[1]) + strlen($rule[2]) <= 32768) {
                        $themeStateRules .= trim($rule[1]) . $rule[2];
                    }
                }
            }
            if ($themeStateRules !== '' && function_exists('wpc_css_slice_keyframes')) {
                $themeStateRules = wpc_css_slice_keyframes($themeStateRules, (string) $themeStyleMatch[1]);
            }
            if ($themeStateRules !== '' && strpos($themeStateRules, '</') === false) {
                $fullTag .= '<style data-wpc-tsv="1">' . $themeStateRules . '</style>';
            }
        }

        return $fullTag;
    }

    public static function wpc_maximum_mobile_on()
    {
        $s = function_exists('get_option') ? get_option(defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings') : [];
        return is_array($s) && !empty($s['maximum-mobile']) && $s['maximum-mobile'] == '1';
    }

    public static function printThenAllAsPlainSheet($fullTag)
    {

        $onloadAttribute = '/\s*(?<![\w.$-])onload\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>][^\s>]*))/i';
        if (!preg_match('/(?<![\w.$-])rel\s*=\s*(["\'])stylesheet\1/i', $fullTag)
            || !preg_match('/(?<![\w.$-])media\s*=\s*(["\'])\s*print\s*\1/i', $fullTag)
            || !preg_match($onloadAttribute, $fullTag, $onloadMatch)) {
            return $fullTag;
        }
        $raw = isset($onloadMatch[3]) && $onloadMatch[3] !== '' ? $onloadMatch[3] : (isset($onloadMatch[2]) && $onloadMatch[2] !== '' ? $onloadMatch[2] : $onloadMatch[1]);
        $handler = trim(html_entity_decode($raw, ENT_QUOTES));
        if (!preg_match('/(?<![\w$.])(?:this\s*\.\s*)?media\s*=(?!=)/i', $handler)) {
            return $fullTag;
        }

        $literal = '(["\'])([\w\s(),:.\-]+)';
        $flip = '/^(?:this\s*\.\s*)?media\s*=\s*' . $literal . '\1$/i';
        $loadCss = '/^if\s*\(\s*(?:this\s*\.\s*)?media\s*!==?\s*' . $literal . '\1\s*\)\s*\{?\s*(?:this\s*\.\s*)?media\s*=\s*(["\'])\2\3\s*;?\s*\}?$/i';
        $clear = '/^(?:this\s*\.\s*)?onload\s*=\s*null$/i';
        $media = '';
        $kept = [];
        foreach (self::wpc_onload_statements($handler) as $statement) {
            if (preg_match($clear, $statement)) {
                continue;
            }
            if ($media === '' && (preg_match($flip, $statement, $assigned) || preg_match($loadCss, $statement, $assigned))) {
                $media = trim($assigned[2]);
                continue;
            }
            $kept[] = $statement;
        }
        if ($media === '') {

            $media = preg_match('/(?<![\w$.])(?:this\s*\.\s*)?media\s*=\s*' . $literal . '\1/i', $handler, $assigned) ? trim($assigned[2]) : 'all';
        }
        if (strtolower($media) === 'print') {
            return $fullTag;
        }
        $onloadReplacement = $kept === [] ? '' : ' onload="' . str_replace(['&', '"'], ['&amp;', '&quot;'], implode(';', $kept)) . '"';
        $fullTag = (string) preg_replace_callback($onloadAttribute, function () use ($onloadReplacement) { return $onloadReplacement; }, $fullTag, 1);
        return (string) preg_replace('/(?<![\w.$-])media\s*=\s*(["\'])\s*print\s*\1/i', 'media=${1}' . addcslashes($media, '\\$') . '${1}', $fullTag, 1);
    }

    private static function wpc_onload_statements($handler)
    {
        $statements = [];
        $current = '';
        $depth = 0;
        $quote = '';
        $length = strlen($handler);
        for ($i = 0; $i < $length; $i++) {
            $c = $handler[$i];
            if ($quote !== '') {
                $current .= $c;
                if ($c === '\\' && $i + 1 < $length) {
                    $current .= $handler[++$i];
                } elseif ($c === $quote) {
                    $quote = '';
                }
                continue;
            }
            if ($c === '"' || $c === "'" || $c === '`') {
                $quote = $c;
            } elseif ($c === '(' || $c === '[' || $c === '{') {
                $depth++;
            } elseif (($c === ')' || $c === ']' || $c === '}') && $depth > 0) {
                $depth--;
            } elseif ($c === ';' && $depth === 0) {
                $statements[] = trim($current);
                $current = '';
                continue;
            }
            $current .= $c;
        }
        $statements[] = trim($current);
        return array_values(array_filter($statements, 'strlen'));
    }

    private static $linkInertRanges = [];

    private static $linkInert = false;

    private static $consentInlineOk = false;

    private static function wpc_consent_css_inline_ok($html)
    {
        if (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('consent_css_inline') !== 1) {
            return false;
        }
        return !(class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_csp_blocks_inline_styles') && wps_cdn_rewrite::wpc_csp_blocks_inline_styles((string) $html));
    }

    private static function wpc_link_inert_ranges($html)
    {
        $ranges = [];
        if (preg_match_all('/<!--.*?-->|<(script|template|noscript|textarea)\b.*?<\/\1\s*>/is', (string) $html, $found, PREG_OFFSET_CAPTURE)) {
            foreach ($found[0] as $match) {
                $ranges[] = [$match[1], $match[1] + strlen($match[0])];
            }
        }
        return $ranges;
    }

    private static $planCss = [];
    private static $planForced = false;
    private static $planBypassed = false;
    private static $planMarked = [];

    private static function wpc_plan_forced_mark($tag)
    {
        if (self::$planMarked === [] || !preg_match('/\sdata-wpc-p=["\']([^"\']*)["\']/i', (string) $tag, $m)) {
            return false;
        }
        foreach (preg_split('/\s+/', $m[1], -1, PREG_SPLIT_NO_EMPTY) as $id) {
            if (isset(self::$planMarked[$id])) { return true; }
        }
        return false;
    }

    private static function wpc_plan_css_bind($rules, $html, $witness)
    {
        if (!$rules->active(['css_defer', 'css_inline'])) {
            return [];
        }
        $rules->setDocumentBase($html);
        $links = wps_ic_plan_rules::tags($html, 'link');
        $inline = $rules->targets('css_inline', $links, 'href');
        return [
            'rules' => $rules,
            'csp' => class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_csp_blocks_inline_styles') && wps_cdn_rewrite::wpc_csp_blocks_inline_styles((string) $witness),
            'css_defer' => $rules->targets('css_defer', $links, 'href'),
            'css_inline' => $inline,
            'links' => array_intersect_key($links, $inline),
        ];
    }

    private function wpc_plan_v2_bind($html, $witness)
    {
        if (!class_exists('wps_ic_plan_dispatch') || !class_exists('wps_ic_plan_verb_u7')) {
            return [];
        }
        $csp = class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_csp_blocks_inline_styles') && wps_cdn_rewrite::wpc_csp_blocks_inline_styles((string) $witness);
        $edits = wps_ic_plan_verb_u7::lazy($html, !empty(self::$isMobile) ? 'mobile' : 'desktop', $csp, self::$parkAllowed, function ($at, $tag, $mode, array $ids) {
            return $this->wpc_plan_v2_link($tag, $mode, $ids);
        });
        return $edits === [] ? [] : ['out' => $edits['out'], 'style_drop' => $edits['style_drop']];
    }

    private function wpc_plan_v2_link($tag, $mode, array $ids)
    {
        self::$linkInert = false;
        if (self::wpc_plan_stylesheet_href($tag) === '') {
            return ['', 'not_stylesheet', ''];
        }
        if (wpc_css_opt_out($tag) || self::$excludes_class->strInArray($tag, self::$excludes_class->criticalCSSExcludes()) || self::wpc_structural_sheet($tag)) {
            return ['', 'excluded', ''];
        }
        if ($mode === 'drop') {
            return ['', '', ''];
        }
        if ($mode === 'inline') {
            [$style, $why] = self::wpc_plan_inline($tag, false, null, true, $ids);
            if ($why === '') {
                return [$style, '', ''];
            }
            $parts = explode(':', $why, 2);
            return ['', $parts[0], isset($parts[1]) ? $parts[1] : ''];
        }
        $why = self::wpc_plan_defer_why($tag);
        if ($why !== '') {
            return ['', $why, ''];
        }
        self::$planBypassed = false;
        self::$planForced = true;
        $out = $this->cssLinkLazy([$tag]);
        self::$planForced = false;
        $bypassed = self::$planBypassed;
        self::$planBypassed = false;
        if (!preg_match('/\brel\s*=\s*["\']?wpc-(?:mobile-|late-)?stylesheet\b/i', $out)) {
            return ['', 'kept', ''];
        }
        if (!$bypassed) {
            return ['', 'page_owns', 'parked'];
        }
        foreach ($ids as $id) { self::$planMarked[(string) $id] = true; }
        $marked = preg_replace_callback('~' . self::openTag('link') . '~i', function ($m) use ($ids) {
            return wps_ic_plan_rules::markTag($m[0], $ids);
        }, $out, 1);
        if (!is_string($marked) || $marked === '') {
            foreach ($ids as $id) { unset(self::$planMarked[(string) $id]); }
            return ['', 'kept', 'regex'];
        }
        return [$marked, '', ''];
    }

    private static function wpc_plan_stylesheet_href($fullTag)
    {
        $a = self::wpc_link_attrs($fullTag);
        return is_array($a) && isset($a['rel'], $a['href']) && strtolower(trim($a['rel'])) === 'stylesheet' ? trim($a['href']) : '';
    }

    private static function wpc_plan_inline($fullTag, $cspBlocks, $copy = null, $strict = false, array $ids = [])
    {
        $href = self::wpc_plan_stylesheet_href($fullTag);
        if ($href === '') {
            return ['', 'not_stylesheet'];
        }
        $refusal = self::wpc_sheet_inline_refusal($fullTag, self::wpc_link_attrs($fullTag));
        if ($refusal !== '') {
            return ['', $refusal];
        }
        if (is_array($copy) && $copy['file'] !== '') {
            $file = $copy['file'];
            $href = $copy['url'];
        } else {
            $file = self::wpc_etcache_inline_host_ok($href) && class_exists('wps_ic_asset_version') ? wps_ic_asset_version::local_path($href) : '';
        }
        if ($file === '' && is_array($copy)) {
            return ['', 'not_landed'];
        }
        if ($file === '' || strtolower(substr($file, -4)) !== '.css') {
            return ['', 'not_local'];
        }
        if ((int) @filesize($file) > self::PLAN_INLINE_BYTES) {
            return ['', 'size'];
        }
        $css = $cspBlocks ? false : @file_get_contents($file);
        if (!is_string($css) || trim($css) === '') {
            return ['', 'unsupported'];
        }
        if ($strict && stripos($css, '</style') !== false) {
            return ['', 'css_unsafe:style_end'];
        }
        if ($strict && stripos($css, '@import') !== false) {
            return ['', 'css_unsafe:import'];
        }
        if (stripos($css, '</style') !== false || stripos($css, '@import') !== false) {
            return ['', 'unsupported'];
        }
        $css = (string) preg_replace('/^\xEF\xBB\xBF/', '', $css);
        $css = (string) preg_replace('/^\s*@charset\s+[^;]+;/i', '', $css);
        $css = self::wpc_family_sheet_rebase($css, $href);
        if (!is_string($css) || stripos($css, '</style') !== false) {
            return ['', 'unsupported'];
        }
        if ($strict) {
            $token = wps_ic_plan_verb_u7::unsafe($css);
            if ($token !== '') {
                return ['', 'css_unsafe:' . $token];
            }
            if (strlen($css) > self::PLAN_INLINE_BYTES) {
                return ['', 'size'];
            }
        }
        $a = self::wpc_link_attrs($fullTag);
        $attrs = ' data-wpc-family-inline="' . htmlspecialchars(basename((string) parse_url($href, PHP_URL_PATH)), ENT_QUOTES) . '"';
        if (isset($a['id']) && trim($a['id']) !== '') {
            $attrs .= ' id="' . htmlspecialchars(trim($a['id']), ENT_QUOTES) . '"';
        }
        if (isset($a['media']) && trim($a['media']) !== '') {
            $attrs .= ' media="' . htmlspecialchars(trim($a['media']), ENT_QUOTES) . '"';
        }
        $opening = '<style' . $attrs . '>';
        return [($ids === [] ? $opening : wps_ic_plan_rules::markTag($opening, $ids)) . $css . '</style>', ''];
    }

    private static function wpc_plan_defer_why($fullTag)
    {
        if (self::wpc_plan_stylesheet_href($fullTag) === '') {
            return 'not_stylesheet';
        }
        if (wpc_css_opt_out($fullTag) || self::$excludes_class->strInArray($fullTag, self::$excludes_class->criticalCSSExcludes())) {
            return 'excluded';
        }
        if (!self::$parkAllowed) {
            return 'no_loader';
        }
        return self::wpc_structural_sheet($fullTag) ? 'kept' : '';
    }

    private function wpc_plan_css_link($tag, $at)
    {
        $rules = self::$planCss['rules'];
        $inline = isset(self::$planCss['css_inline'][$at]) ? self::$planCss['css_inline'][$at] : null;
        $defer = isset(self::$planCss['css_defer'][$at]) ? self::$planCss['css_defer'][$at] : null;
        if ($inline !== null) {
            $copy = $rules->ownCopy(self::$planCss['links'][$at], $at);
            [$style, $why] = self::wpc_plan_inline($tag, self::$planCss['csp'], $copy);
            $rules->record('css_inline', $inline, $why, $at);
            if ($style !== '') {
                if (is_array($copy) && $copy['file'] !== '') {
                    $rules->ownInlined(self::$planCss['links'][$at], $at);
                }
                if ($defer !== null) {
                    $rules->record('css_defer', $defer, 'conflict', $at);
                }
                return $style;
            }
        }
        if ($defer === null) {
            return $this->cssLinkLazy([$tag]);
        }
        $why = self::wpc_plan_defer_why($tag);
        if ($why === '') {
            self::$planForced = true;
            $out = $this->cssLinkLazy([$tag]);
            self::$planForced = false;
            if (preg_match('/\brel\s*=\s*["\']?wpc-(?:mobile-|late-)?stylesheet\b/i', $out)) {
                $rules->record('css_defer', $defer, '', $at);
                return $out;
            }
            $why = 'kept';
        }
        $rules->record('css_defer', $defer, $why, $at);
        return $this->cssLinkLazy([$tag]);
    }

    private static function wpc_structural_sheet($fullTag)
    {
        return strpos($fullTag, 'wpc-critical-css') !== false || strpos($fullTag, 'wpc-atf-reveal') !== false
            || strpos($fullTag, 'wpc-font-fallbacks') !== false
            || strpos($fullTag, 'wpc-used-css') !== false
            || strpos($fullTag, 'data-wpc-ucss') !== false
            || (function_exists('wpc_font_localizer_sheet') && wpc_font_localizer_sheet($fullTag));
    }

    public function cssLinkLazyAt($m)
    {
        self::$linkInert = false;
        foreach (self::$linkInertRanges as $range) {
            if ($m[0][1] >= $range[0] && $m[0][1] < $range[1]) {
                self::$linkInert = true;
                break;
            }
        }
        $at = $m[0][1];
        if (isset(self::$planCss['out'][$at])) {
            $out = self::$planCss['out'][$at];
        } else {
            $out = isset(self::$planCss['css_inline'][$at]) || isset(self::$planCss['css_defer'][$at])
                ? $this->wpc_plan_css_link($m[0][0], $at)
                : $this->cssLinkLazy([$m[0][0], isset($m[1][0]) ? $m[1][0] : '']);
        }
        wpc_css_lanes_replaced($m[0][0], $out);
        self::$linkInert = false;
        return $out;
    }

    public function cssLinkLazy($html)
    {

        $fullTag = $html[0];

        if (wpc_css_opt_out($fullTag)) {
            wpc_css_lanes_excluded($fullTag);
            return $fullTag;
        }

        if (preg_match('/\bas\s*=\s*["\']style["\']/i', $fullTag) && preg_match('/\brel\s*=\s*(["\'])preload\1/i', $fullTag)
            && preg_match('/\bonload\s*=\s*(?:"[^"]*this\.rel\s*=\s*\'stylesheet\'[^"]*"|\'[^\']*this\.rel\s*=\s*"stylesheet"[^\']*\')/i', $fullTag)) {
            $fullTag = (string) preg_replace('/\s*\bonload\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', '', $fullTag);
            $fullTag = (string) preg_replace('/\brel\s*=\s*(["\'])preload\1/i', 'rel=$1stylesheet$1', $fullTag);
            $fullTag = (string) preg_replace('/\s*\bas\s*=\s*(["\'])style\1/i', '', $fullTag);
        }

        if (function_exists('wpc_policy_cohort') && wpc_policy_cohort('css_preload_name_park') === 1) {
            if (preg_match('/\brel\s*=\s*(["\']?)[^"\'>]*\b(?:preload|prefetch|modulepreload)\b/i', $fullTag)) {
                return $fullTag;
            }
        } elseif (strpos($fullTag, 'preload') !== false || strpos($fullTag, 'prefetch') !== false) {
            return $fullTag;
        }

        if (!self::$parkAllowed) {
            return $fullTag;
        }

        $keptLive = self::wpc_etcache_kept_live($fullTag) || self::wpc_kept_family_sheet($fullTag);
        if (self::$planForced && $keptLive) {
            self::$planBypassed = true;
        }
        if (!self::$planForced && $keptLive) {
            $wpcFamilyInline = !self::$linkInert && self::wpc_kept_family_sheet($fullTag) ? self::wpc_kept_family_sheet_inline($fullTag) : '';
            if ($wpcFamilyInline === '' && !self::$linkInert) {
                $wpcFamilyInline = self::wpc_etcache_live_sheet_inline($fullTag);
            }
            return $wpcFamilyInline !== '' ? $wpcFamilyInline : $fullTag;
        }

        if (!self::$planForced && self::$consentInlineOk && !self::$linkInert && strpos($fullTag, 'wpc-') === false && self::wpc_consent_sheet($fullTag)) {
            $consentInline = self::wpc_consent_sheet_inline($fullTag);
            if ($consentInline !== '') {
                return $consentInline;
            }
        }

        $lazyCss = 'wpc-stylesheet';

        if (self::$planForced && self::wpc_consent_sheet($fullTag)) {
            self::$planBypassed = true;
        }
        if (self::wpc_structural_sheet($fullTag) || (!self::$planForced && self::wpc_consent_sheet($fullTag))) {
            return $fullTag;
        }

        if (strpos($fullTag, 'rs6') !== false) {

        }

        if (strpos($fullTag, 'elementor-post') !== false || strpos($fullTag, '/elementor/') !== false || strpos($fullTag, 'admin-bar') !== false) {
            $lazyCss = 'wpc-mobile-stylesheet';
        } elseif (strpos($fullTag, 'preload') !== false) {
            $lazyCss = 'wpc-mobile-stylesheet';
        }

        if (self::$excludes_class->strInArray($fullTag, self::$excludes_class->criticalCSSExcludes())) {
            wpc_css_lanes_excluded($fullTag);

            try {
                if (function_exists('wpc_auto_journal')
                    && preg_match('/\bhref\s*=\s*["\']([^"\']+)["\']/i', $fullTag, $excludedHrefMatch)) {
                    $excludeJournalKey = 'wpc_exj_' . md5($excludedHrefMatch[1]);
                    if (!get_transient($excludeJournalKey)) {
                        set_transient($excludeJournalKey, 1, DAY_IN_SECONDS);
                        wpc_auto_journal('css-exclude-suppressed', ['href' => substr((string) preg_replace('/\?.*$/', '', $excludedHrefMatch[1]), -120)]);
                    }
                }
            } catch (\Throwable $e) {
            }
            return $fullTag;
        }

        $fullTag = self::printThenAllAsPlainSheet($fullTag);

        preg_match('/(href)\s*\=["\']?((?:.(?!["\']?\s+(?:\S+)=|\s*\/?[>"\']))+.)["\']?/is', $fullTag, $href);

        if (!empty($href[2])) {

            if (strpos($href[2], 'fonts.googleapis.com/css') !== false) {

                if (preg_match('/([?&](?:amp;)?)display=[a-z]+/i', $href[2])) {
                    $newHref = preg_replace('/([?&](?:amp;)?)display=[a-z]+/i', '$1display=swap', $href[2]);
                } elseif (strpos($href[2], '?') !== false) {
                    $newHref = $href[2] . '&display=swap';
                } else {
                    $newHref = $href[2] . '?display=swap';
                }
                $fontsIdAttr = preg_match('/\bid=(["\'])([^"\']+)\1/i', $fullTag, $idMatch) ? ' id="' . esc_attr($idMatch[2]) . '"' : '';
                $fontsMediaAttr = preg_match('/\bmedia=(["\'])([^"\']+)\1/i', $fullTag, $fontsMediaMatch) ? ' media="' . esc_attr($fontsMediaMatch[2]) . '"' : '';
                $gfonts = '<link rel="wpc-mobile-stylesheet"' . $fontsIdAttr . $fontsMediaAttr . ' href="' . esc_url($newHref) . '" as="style" onload="this.onload=null;this.rel=\'stylesheet\'"/>';
                return $gfonts;
            } elseif (strpos($href[2], self::$siteUrl) === false) {

                $lazyCss = 'wpc-mobile-stylesheet';
            } else {
                $lazyCss = 'wpc-mobile-stylesheet';
            }
        }

        if (preg_match('/font-?awesome|elementor-icons-fa-|\/fa-(?:solid|regular|brands)[^\/]*\.css/i', $fullTag)) {
            $fa_settings = get_option(defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings');
            if (apply_filters('wpc_fa_optimize', is_array($fa_settings) && !empty($fa_settings['fontawesome-optimize']) && $fa_settings['fontawesome-optimize'] == '1')) {
                $lazyCss = 'wpc-late-stylesheet';
            }
        }

        if (function_exists('wpc_icon_kit_after_hero_on') && wpc_icon_kit_after_hero_on() && class_exists('wps_ic_js_delay_v3')
            && preg_match('/\bhref\s*=\s*(["\'])(.*?)\1/is', $fullTag, $wpcKitHref) && wps_ic_js_delay_v3::wpc_icon_kit_host($wpcKitHref[2])) {
            $lazyCss = 'wpc-late-stylesheet';
        }

        if (in_array($lazyCss, ['wpc-stylesheet', 'wpc-mobile-stylesheet'], true)
            && apply_filters('wpc_maximum_mobile', self::wpc_maximum_mobile_on())) {
            $lazyCss = 'wpc-late-stylesheet';
        }

        preg_match('/(rel)\s*\=["\']?((?:.(?!["\']?\s+(?:\S+)=|\s*\/?[>"\']))+.)["\']?/is', $fullTag, $linkRel);

        if (!empty($linkRel)) {
            if (!empty($linkRel[2])) {
                $relTag = $linkRel[0];
                $relKey = $linkRel[1];
                $relValue = $linkRel[2];

                if ($relValue == 'stylesheet') {
                    $newTag = str_replace($relValue, $lazyCss, $relTag);

                    $fullTag = preg_replace('/(?<![\w.$])' . preg_quote($relTag, '/') . '/', addcslashes($newTag, '\\$'), $fullTag, 1);
                    static $prefetchedHrefs = [];
                    if (!empty($href[2]) && count($prefetchedHrefs) < 20 && !isset($prefetchedHrefs[$href[2]])
                        && (!class_exists('wps_ic_js_delay_v3') || !wps_ic_js_delay_v3::wpc_own_assets_after_hero())
                        && apply_filters('wpc_defer_css_preload', false)) {
                        $prefetchedHrefs[$href[2]] = 1;
                        $crossoriginAttr = preg_match('/\bcrossorigin(?:\s*=\s*(["\'])[^"\']*\1)?/i', $fullTag, $crossoriginMatch) ? ' ' . $crossoriginMatch[0] : '';
                        $mediaAttr = preg_match('/\bmedia\s*=\s*(["\'])([^"\']+)\1/i', $fullTag, $mediaMatch) ? ' media="' . esc_attr($mediaMatch[2]) . '"' : '';
                        $fullTag .= '<link rel="prefetch" as="style" href="' . esc_attr($href[2]) . '"' . $crossoriginAttr . $mediaAttr . '>';
                    }
                }
            }
        }

        preg_match('/(type)\s*\=["\']?((?:.(?!["\']?\s+(?:\S+)=|\s*\/?[>"\']))+.)["\']?/is', $fullTag, $linkType);

        if (!empty($linkType)) {
            if (!empty($linkType[2])) {
                $relTag = $linkType[0];
                $relKey = $linkType[1];
                $relValue = $linkType[2];

                if ($relValue == 'text/css') {
                    $newTag = str_replace($relValue, 'wpc-text/css', $relTag);
                    $fullTag = preg_replace('/(?<![\w.$])' . preg_quote($relTag, '/') . '/', addcslashes($newTag, '\\$'), $fullTag, 1);
                }
            }
        }

        return $fullTag;
    }

    public function cssToFooter($html)
    {
        $html = preg_replace_callback('/<\/body>/si', [__CLASS__, 'cssToFooterRender'], $html);

        return $html;
    }

    public function cssToFooterRender($html)
    {
        return self::$removedCSS . '</body>';
    }

    public function encodeIframe($html)
    {
        $html = preg_replace_callback('/<iframe.*?\/iframe>/i', [__CLASS__, 'iframeEncode'], $html);

        return $html;
    }

    public function decodeIframe($html)
    {
        $html = preg_replace_callback('/\[iframe\-wpc\](.*?)\[\/iframe\-wpc\]/i', [__CLASS__, 'iframeDecode'], $html);

        return $html;
    }

    public function iframeEncode($html)
    {
        $html = base64_encode($html[0]);

        return '[iframe-wpc]' . $html . '[/iframe-wpc]';
    }

    public function iframeDecode($html)
    {
        $html = base64_decode($html[1]);

        return $html;
    }

    public function scriptContent($html)
    {
        $html = preg_replace_callback('/<script\s[^>]*(?<=type=\"text\/template\")*>.*?<\/script>/is', [__CLASS__, 'scriptContentTag'], $html);

        return $html;
    }

    public function scriptContentTag($html)
    {
        if (strpos($html[0], 'text/template') !== false || strpos($html[0], 'text/x-template') !== false) {
            return $html[0];
        }

        $html = preg_replace_callback('/' . self::IMG_TAG . '/si', [__CLASS__, 'imageTagAsset'], $html[0]);

        return $html;
    }

    public function imageTagAsset($image)
    {
        if (self::isExcludedImageTag($image[0])) {
            return $image[0];
        }
        $extraImage = self::extra_image_tag($image[0], $hasExtra);
        if ($hasExtra) {
            return $extraImage;
        }

        $image[0] = trim($image[0]);
        $addslashes = false;

        if (strpos($image[0], '$') !== false) {
            return $image[0];
        }

        if (strpos($image[0], '=\"') !== false || strpos($image[0], "=\'") !== false) {
            $addslashes = true;
            $image[0] = stripslashes($image[0]);
        }

        if (strpos($image[0], '//') !== false) {

            $image[0] = preg_replace('/(["\']|\s|=)\/\/([a-zA-Z0-9.-]+\.[a-zA-Z]{2,}\/[^"\'\s>]*)/', '$1https://$2', $image[0]);
        }

        if (strpos($_SERVER['REQUEST_URI'], 'embed') !== false) {
            $image[0] = $this->maybe_addslashes($image[0], $addslashes);

            return $image[0];
        }

        if ($this->defaultExcluded($image[0])) {
            $image[0] = $this->maybe_addslashes($image[0], $addslashes);

            return $image[0];
        }

        if (!self::isImage($image[0])) {
            $image[0] = $this->maybe_addslashes($image[0], $addslashes);

            return $image[0];
        }

        if ((self::$externalUrlEnabled == 'false' || self::$externalUrlEnabled == '0') && !self::imageUrlMatchingSiteUrl($image[0])) {
            $image[0] = $this->maybe_addslashes($image[0], $addslashes);

            return $image[0];
        }

        if (self::isExcluded($image[0])) {
            $image[0] = $this->maybe_addslashes($image[0], $addslashes);

            return $image[0];
        }

        if (wps_ic_lazy_verdict::namesNoImage($image[0])) {
            return $this->maybe_addslashes($image[0], $addslashes);
        }

        $img_tag = $image[0];
        $original_img_tag['original_tags'] = $this->getAllTags($image[0], []);
        $original_img_tag['original_tags'] = self::wpc_backfill_img_dimensions($original_img_tag['original_tags']);

        if (!preg_match('/(?<![\w:-])src=["|\']([^"]+)["|\']/', $img_tag, $image_src)) {
            return $this->maybe_addslashes($img_tag, $addslashes);
        }

        if (strpos($image_src[1], '$') !== false) {
            $image[0] = $this->maybe_addslashes($image[0], $addslashes);

            return $image[0];
        }

        if (isset($image_src[1]) && wps_ic_lazy_verdict::isImageAddress($image_src[1])) {
            $NewSrc = 'https://' . self::$zoneName . '/m:0/a:' . $this->specialChars(self::reformatUrl($image_src[1]));
            $img_tag = str_replace($image_src[1], $NewSrc, $img_tag);
        }

        return $this->maybe_addslashes($img_tag, $addslashes);
    }

    public function maybe_addslashes($image, $addslashes = false)
    {
        if ($addslashes) {
            $image = addslashes($image);
        }

        return $image;
    }

    public static function format_delivered($ext)
    {
        return class_exists('WPC_Negotiated_Delivery') && WPC_Negotiated_Delivery::cdn_format_enabled($ext, self::$settings);
    }

    public static function isImage($image)
    {
        if (function_exists('wpc_image_extra_source') && wpc_image_extra_source($image)) {
            return class_exists('WPC_Negotiated_Delivery') && WPC_Negotiated_Delivery::cdn_images_enabled(self::$settings);
        }
        if (strpos($image, '.webp') === false && strpos($image, '.jpg') === false && strpos($image, '.jpeg') === false && strpos($image, '.png') === false && strpos($image, '.ico') === false && strpos($image, '.svg') === false && strpos($image, '.gif') === false) {
            return false;
        } else {
            if (strpos($image, '.jpg') !== false || strpos($image, '.jpeg') !== false) {
                if (!self::format_delivered('jpg')) {
                    return false;
                }
            }

            if (strpos($image, '.gif') !== false) {
                if (!self::format_delivered('gif') || !self::cf_is_delivery()) {
                    return false;
                }
            }

            if (strpos($image, '.png') !== false) {
                if (!self::format_delivered('png')) {
                    return false;
                }
            }

            if (strpos($image, '.svg') !== false) {
                if (!self::format_delivered('svg')) {
                    return false;
                }
            }

            if ((strpos($image, '.webp') !== false || strpos($image, '.ico') !== false)
                && (!class_exists('WPC_Negotiated_Delivery') || !WPC_Negotiated_Delivery::cdn_images_enabled(self::$settings))) {
                return false;
            }

            return true;
        }
    }

    public static function extra_image_url($url)
    {
        if (!function_exists('wpc_image_extra_source') || !wpc_image_extra_source($url)
            || self::$zoneName === '' || !self::cdn_on()
            || (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL)
            || strpos((string) ($_SERVER['REQUEST_URI'] ?? ''), 'embed') !== false
            || (function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed())
            || !class_exists('WPC_Negotiated_Delivery') || !WPC_Negotiated_Delivery::cdn_images_enabled(self::$settings)
            || self::isExcluded($url) || self::isExcludedFrom('cdn', $url)) {
            return $url;
        }
        foreach (self::$defaultExcludedList as $excluded) {
            if ($excluded !== '' && strpos($url, $excluded) !== false) {
                return $url;
            }
        }
        $absolute = strpos($url, '//') === 0 ? 'https:' . $url : $url;
        if (strpos($absolute, '/') === 0) {
            $absolute = preg_replace('#^(https?://[^/]+).*$#', '$1', (string) home_url()) . $absolute;
        }
        $host = (string) wp_parse_url($absolute, PHP_URL_HOST);
        if ($host === '' || !self::imageUrlMatchingSiteUrl($absolute)) {
            return $url;
        }
        return preg_replace('#^https?://[^/]+#i', 'https://' . self::$zoneName, $absolute);
    }

    private static function extra_image_other_source($url)
    {
        $scheme = strtolower((string) wp_parse_url($url, PHP_URL_SCHEME));
        $ext = strtolower((string) pathinfo((string) wp_parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        return in_array($scheme, ['', 'http', 'https'], true)
            && in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'ico'], true);
    }

    public static function extra_image_tag($tag, &$hasExtra = null)
    {
        $hasExtra = false;
        if (!function_exists('wpc_image_extra_extensions') || wpc_image_extra_extensions() === []) {
            return $tag;
        }
        $escaped = strpos($tag, '\\"') !== false || strpos($tag, "\\'") !== false;
        $plain = $escaped ? stripslashes($tag) : $tag;
        if (strpos($plain, '$') !== false || self::isExcluded($plain)) {
            return $tag;
        }
        $hasOther = false;
        $out = preg_replace_callback('/(\s(?:src|srcset|data-[\w-]+)\s*=\s*)(?:(["\'])(.*?)\2|([^\s>]+))/is', function ($m) use (&$hasExtra, &$hasOther) {
            $changed = false;
            $raw = !empty($m[2]) ? $m[3] : ($m[4] ?? '');
            $value = wpc_srcset_map($raw, function ($url) use (&$changed, &$hasExtra, &$hasOther) {
                $extra = wpc_image_extra_source($url);
                $hasExtra = $hasExtra || $extra;
                if (!$extra && self::extra_image_other_source($url)) {
                    $hasOther = true;
                }
                $next = self::extra_image_url($url);
                $changed = $changed || $next !== $url;
                return $next;
            });
            if (!$changed) {
                return $m[0];
            }
            return $m[1] . $m[2] . $value . $m[2];
        }, $plain);
        $hasExtra = $hasExtra && !$hasOther;
        return !$hasExtra || $out === $plain ? $tag : ($escaped ? addslashes($out) : $out);
    }

    public static function extra_image_srcset($srcset, &$hasExtra = null)
    {
        $hasExtra = false;
        if (!function_exists('wpc_image_extra_extensions') || wpc_image_extra_extensions() === []) {
            return $srcset;
        }
        $changed = false;
        $hasOther = false;
        $out = wpc_srcset_map($srcset, function ($url) use (&$hasExtra, &$changed, &$hasOther) {
            $extra = wpc_image_extra_source($url);
            $hasExtra = $hasExtra || $extra;
            $hasOther = $hasOther || (!$extra && self::extra_image_other_source($url));
            $next = self::extra_image_url($url);
            $changed = $changed || $next !== $url;
            return $next;
        });
        $hasExtra = $hasExtra && !$hasOther;
        return $hasExtra && $changed ? $out : $srcset;
    }

    public static function wpc_picture_skip_img($tag, $readOnly = false)
    {
        $tag = (string) $tag;
        if (!$readOnly && self::isExcludedImageTag($tag)) {
            return true;
        }
        $skip = false;
        $classValue = null;
        if (preg_match_all('/\s([^\s"\'=\/>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+?)(?=\/?>|\s|$)))?/', $tag, $attrMatches, PREG_SET_ORDER)) {
            foreach ($attrMatches as $attrMatch) {
                if (strtolower($attrMatch[1]) === 'class') {
                    $classValue = (isset($attrMatch[2]) ? $attrMatch[2] : '') . (isset($attrMatch[3]) ? $attrMatch[3] : '') . (isset($attrMatch[4]) ? $attrMatch[4] : '');
                    break;
                }
            }
        }
        if ($classValue !== null) {
            foreach (preg_split('/\s+/', strtolower($classValue), -1, PREG_SPLIT_NO_EMPTY) as $classWord) {
                if (in_array($classWord, ['wpc-no-picture', 'ls-bg', 'ls-l', 'ls-layer', 'ls-tn', 'ls-thumbnail', 'ls-preload', 'ls-nav-thumb'], true)) {
                    $skip = true;
                    break;
                }
            }
        }
        if (!$skip) {
            $bare = (string) preg_replace('/=\s*(?:"[^"]*"|\'[^\']*\')/', '=', $tag);
            $skip = (bool) preg_match('/\sdata-(?:ls|wpc-no-picture)(?=[\s=\/>])/i', $bare);
        }

        return (bool) apply_filters('wpc_picture_skip_img', $skip, $tag);
    }

    public static function pageDataSrcAttribute($tag)
    {
        $tag = (string) $tag;
        if (!preg_match('/\sdata-src\s*=\s*(["\'])(.*?)\1/is', $tag, $dataSrcMatch)
            || wps_ic_lazy_verdict::dataSrcIsLazySlot($tag)) {
            return '';
        }
        return ' data-src=' . $dataSrcMatch[1] . $dataSrcMatch[2] . $dataSrcMatch[1];
    }

    public static function resizeSourceFor($src, $pageDataSrcUrl)
    {
        $src = (string) $src;
        $pageDataSrcUrl = (string) $pageDataSrcUrl;
        if ($src === '' || $pageDataSrcUrl === '') {
            return $src;
        }
        $stem = self::imageStem($src);
        if ($stem === '' || self::imageStem($pageDataSrcUrl) !== $stem) {
            return $src;
        }
        $srcHost = (string) parse_url(preg_match('#^//#', $src) ? 'https:' . $src : $src, PHP_URL_HOST);
        $dataSrcHost = (string) parse_url(preg_match('#^//#', $pageDataSrcUrl) ? 'https:' . $pageDataSrcUrl : $pageDataSrcUrl, PHP_URL_HOST);
        if (strcasecmp($srcHost, $dataSrcHost) !== 0) {
            return $src;
        }
        $srcWidth = self::sourcePixelWidth($src);
        $dataSrcWidth = self::sourcePixelWidth($pageDataSrcUrl);
        return ($srcWidth > 0 && $dataSrcWidth > $srcWidth) ? $pageDataSrcUrl : $src;
    }

    public static function rightSizeImage($tag, &$need = 0)
    {
        $need = 0;
        if (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('sizing_v1') !== 1
            || !class_exists('wps_ic_atf_observation') || !class_exists('wps_ic_image_sizing')) {
            return $tag;
        }
        $attrs = [];
        foreach (self::tagAttributes($tag) as $attribute) {
            $attrs[strtolower($attribute['name'])] = self::attributeText($attribute['raw'], ENT_QUOTES);
        }
        $src = $attrs['src'] ?? '';
        $sizes = trim($attrs['sizes'] ?? '');
        $srcset = trim($attrs['srcset'] ?? '');
        if (!preg_match('~\.(?:jpe?g|png|webp|avif)(?:[?#]|$)~i', $src) || !wps_ic_lazy_verdict::isImageAddress($src)
            || !self::imageUrlMatchingSiteUrl($src) || self::isExcludedFrom('cdn', $src)
            || self::isExcludedFrom('adaptive', $src) || self::isExcludedImageTag($tag)
            || strtolower($attrs['loading'] ?? '') === 'eager' || strtolower($attrs['fetchpriority'] ?? '') === 'high'
            || array_intersect_key($attrs, array_flip(['data-srcset', 'data-lazy-srcset', 'data-sizes', 'data-interchange']))) {
            return $tag;
        }
        if (($sizes !== '' && !preg_match('/^(?:auto\s*,\s*)?(?:\(max-width:\s*(\d+)px\)\s*100vw\s*,\s*\1px|100vw)$/iD', $sizes))
            || ($srcset !== '' && !preg_match('/\s\d+w\s*$/D', $srcset))) {
            return $tag;
        }

        $device = self::$isMobile ? 'mobile' : 'desktop';
        $combined = self::wpc_combined_crit_on();
        $devices = $combined ? ['mobile', 'desktop'] : [$device];
        $measured = [];
        foreach ($devices as $leg) {
            $hero = wps_ic_atf_observation::lcpElement($leg, true);
            $heroImage = $hero['url'] ?? $hero['stem'] ?? '';
            if ($heroImage !== '' && wps_ic_atf_observation::joinStem($heroImage) === wps_ic_atf_observation::joinStem($src)
                && (empty($hero['sel']) || wps_ic_lazy_verdict::planSelectorMatches($tag, $hero['sel']))) {
                return $tag;
            }
            $measured[$leg] = wps_ic_atf_observation::sizingFor($leg, 'img', $src, function ($selector) use ($tag) {
                return wps_ic_lazy_verdict::planSelectorMatches($tag, $selector);
            });
        }
        $attrWidth = wps_ic_image_sizing::pixelValue($attrs['width'] ?? '');
        $fallback = $srcset === '' && ($attrWidth > 0 || self::cappedRungTargets($src)) ? self::resolvedSlotWidth($attrWidth, $src) : 0;
        $slot = [];
        foreach ($measured as $leg => $width) {
            $slot[$leg] = $width['css'] ?: $fallback;
        }
        if (min($slot) <= 0 || !empty(self::$settings['remove-srcset'])) {
            return $tag;
        }
        if ($srcset === '') {
            $srcset = self::fullImageSrcset($src, $attrs['class'] ?? '', min(array_column($measured, 'need')));
            if ($srcset === '') {
                return $tag;
            }
            $tag = self::writeSizingAttribute($tag, 'srcset', $srcset);
        }
        $sizes = $combined && $slot['mobile'] !== $slot['desktop']
            ? '(max-width: 767.98px) ' . $slot['mobile'] . 'px, ' . $slot['desktop'] . 'px'
            : $slot[$device] . 'px';
        $need = min(array_column($measured, 'need'));
        return self::writeSizingAttribute(self::writeSizingAttribute($tag, 'sizes', $sizes), 'data-wpc-sized', '1');
    }

    private static function fullImageSrcset($src, $class, $need)
    {
        if (!function_exists('wp_get_attachment_metadata') || !function_exists('wpc_v2_same_aspect')) {
            return '';
        }
        $id = wpc_image_attachment_for($src, $class) ?: self::wpc_att_id($src);
        if (!$id && !preg_match('/-(?:scaled|\d+x\d+)\.[^.?#]+(?:[?#]|$)/i', $src)) {
            $scaled = preg_replace('/(\.(?:jpe?g|png|webp|avif))(?:[?#].*)?$/i', '-scaled$1', $src);
            if ($scaled !== $src) {
                $id = self::wpc_att_id($scaled);
            }
        }
        $meta = $id > 0 ? wp_get_attachment_metadata($id) : false;
        $file = $meta['file'] ?? '';
        $width = (int) ($meta['width'] ?? 0);
        $height = (int) ($meta['height'] ?? 0);
        $path = (string) wp_parse_url($src, PHP_URL_PATH);
        if ($file === '' || $width <= 0 || $height <= 0) {
            return '';
        }
        $isOriginal = basename($path) === (string) ($meta['original_image'] ?? '');
        if ((basename($path) !== basename($file) && !$isOriginal) || !wpc_image_src_is_attachment_file($src, $id, $meta)) {
            return '';
        }
        $dir = substr($src, 0, strrpos(strtok($src, '?#'), '/') + 1);
        $fullWidth = $width;
        if ($isOriginal) {
            $dims = wps_ic_image_sizing::cropProbe($src);
            if (empty($dims['width'])) {
                return '';
            }
            $fullWidth = (int) $dims['width'];
        }
        $entries = [$fullWidth => $src . ' ' . $fullWidth . 'w'];
        $hasRungs = false;
        foreach ((array) ($meta['sizes'] ?? []) as $size) {
            $w = (int) ($size['width'] ?? 0);
            $h = (int) ($size['height'] ?? 0);
            if ($w <= 0 || $w >= $fullWidth || $h <= 0 || empty($size['file'])
                || !wpc_v2_same_aspect($w, $h, $width, $height)) {
                continue;
            }
            $hasRungs = true;
            if ($w >= $need) {
                $entries[$w] = $dir . rawurlencode(basename($size['file'])) . ' ' . $w . 'w';
            }
        }
        if (!$hasRungs) {
            return '';
        }
        ksort($entries, SORT_NUMERIC);
        return implode(', ', $entries);
    }

    private static function writeSizingAttribute($tag, $name, $value)
    {
        $attribute = self::tagAttribute($tag, $name);
        $text = $name . '="' . esc_attr($value) . '"';
        if ($attribute !== null) {
            return substr_replace($tag, $text, $attribute['start'], $attribute['end'] - $attribute['start']);
        }
        return substr_replace($tag, ' ' . $text, 4, 0);
    }

    public static function resolvedSlotWidth($widthAttribute, $imageSource)
    {
        $width = !empty(self::$settings['maxWidth']) ? (int) self::$settings['maxWidth'] : 2560;
        if ($width < 400) $width = 400;
        $widthAttribute = (int) $widthAttribute;
        if ($widthAttribute > 0 && $widthAttribute < $width) $width = $widthAttribute;
        $measuredRungWidths = self::cappedRungTargets($imageSource);
        if (!empty($measuredRungWidths) && apply_filters('wpc_lcp_measured_width', true)) {
            $measuredRungCap = (int) max($measuredRungWidths);
            if ($measuredRungCap >= 100 && $measuredRungCap < $width) {
                $width = $measuredRungCap;
            }
        }
        return $width;
    }

    public static function withPageDataSrc($builtTag, $pageDataSrc)
    {
        if ($pageDataSrc === '') {
            return $builtTag;
        }
        $written = preg_replace('/<img\b/i', '<img' . $pageDataSrc, (string) $builtTag, 1);
        return is_string($written) ? $written : $builtTag;
    }

    const ATTR_UNIT = '(?:[^>=]|=\s*+(?>"[^"]*+"|\'[^\']*+\'|[^\s>]*+))';

    public static function tagPattern($pattern)
    {
        return str_replace(array('[^>]*?', '[^>]*'), array(self::ATTR_UNIT . '*?', self::ATTR_UNIT . '*'), $pattern);
    }

    const PLAN_INLINE_BYTES = 51200;

    const TAG_TAIL = '(?:[^>=]++|=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s>]*+))*+>';

    const IMG_TAG = '<img\b' . self::TAG_TAIL;

    public static function openTag($names)
    {
        return '<(?:' . $names . ')\b' . self::TAG_TAIL;
    }

    const CLEAN_VALUES = '/\A<?+(?:[^=<>"\']++|=\s*+(?:"(?:[^"\'<>\s]++|\s++(?![^\s=\/>"\']++\s*+=))*+"|\'(?:[^"\'<>\s]++|\s++(?![^\s=\/>"\']++\s*+=))*+\'|[^\s>"\']*+))*+>?+\z/';

    const URL_ATTRIBUTES = ['src', 'srcset', 'data-src', 'data-srcset', 'data-cp-src', 'data-oi', 'data-interchange', 'data-mk-image-src-set'];

    const READ_ATTRIBUTES = ['src', 'srcset', 'data-src', 'data-srcset', 'sizes', 'data-sizes', 'class', 'style', 'width', 'height', 'loading', 'fetchpriority', 'decoding'];

    public static function tagAttributes($tag)
    {
        $found = [];
        if (!preg_match_all('/([a-zA-Z_:][a-zA-Z0-9_:.-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^>\s]+)))?/', (string) $tag, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return $found;
        }
        if (ltrim((string) $tag)[0] === '<') {
            array_shift($matches);
        }
        foreach ($matches as $match) {
            $attribute = ['name' => $match[1][0], 'raw' => null, 'quote' => '', 'start' => $match[0][1], 'end' => $match[0][1] + strlen($match[0][0]), 'value_at' => -1];
            foreach ([2 => '"', 3 => "'", 4 => ''] as $group => $quote) {
                if (isset($match[$group]) && $match[$group][1] >= 0) {
                    $attribute['raw'] = $match[$group][0];
                    $attribute['quote'] = $quote;
                    $attribute['value_at'] = $match[$group][1];
                    break;
                }
            }
            $found[] = $attribute;
        }
        return $found;
    }

    public static function tagAttribute($tag, $name)
    {
        foreach (self::tagAttributes($tag) as $attribute) {
            if (strcasecmp($attribute['name'], $name) === 0) {
                return $attribute;
            }
        }
        return null;
    }

    public static function ownAttribute($tag, $name, $prefixed = false)
    {
        if (strpos((string) $tag, $name) === false) {
            return null;
        }
        $tail = '-' . $name;
        foreach (self::tagAttributes($tag) as $attribute) {
            if ($attribute['name'] === $name || ($prefixed && substr($attribute['name'], -strlen($tail)) === $tail)) {
                return (string) $attribute['raw'] === '' ? null : $attribute['raw'];
            }
        }
        return null;
    }

    public static function attributeText($raw, $flags = null)
    {
        return $flags === null ? html_entity_decode((string) $raw) : html_entity_decode((string) $raw, $flags);
    }

    public static function stableAttributeText($raw)
    {
        if (!is_string($raw) || preg_match('/&(?:#(?:x[0-9a-f]*(?![0-9a-f;])|[0-9]*(?![0-9;x]))|[a-z][a-z0-9]*(?![a-z0-9;=]))/i', $raw)) {
            return null;
        }
        if (preg_match_all('/&#(x[0-9a-f]+|[0-9]+);/i', $raw, $refs)) {
            foreach ($refs[1] as $ref) {
                $code = ($ref[0] === 'x' || $ref[0] === 'X') ? hexdec(substr($ref, 1)) : (int) $ref;
                if (($code < 0x20 && !in_array($code, [9, 10, 13], true)) || ($code >= 0x7f && $code <= 0x9f)
                    || ($code >= 0xd800 && $code <= 0xdfff) || $code > 0x10ffff) {
                    return null;
                }
            }
        }
        return preg_replace_callback('/&(?:#[0-9]+|#x[0-9a-f]+|[a-z][a-z0-9]+);/i', function ($entity) {
            return html_entity_decode($entity[0], ENT_QUOTES | ($entity[0][1] === '#' ? ENT_HTML401 : ENT_HTML5));
        }, str_replace(["\r\n", "\r"], "\n", $raw));
    }

    public static function attributeToken($name, $raw)
    {
        if ($raw === null) {
            return $name;
        }
        $raw = (string) $raw;
        if (strpos($raw, '"') === false) {
            return $name . '="' . $raw . '"';
        }
        if (strpos($raw, "'") === false) {
            return $name . "='" . $raw . "'";
        }
        return $name . '="' . str_replace('"', '&quot;', $raw) . '"';
    }

    public static function copiedAttribute($name, $value, array $pageTags, $escapeAll = false)
    {
        if (!$escapeAll && is_string($value) && isset($pageTags[$name]) && $pageTags[$name] === $value && !in_array($name, self::URL_ATTRIBUTES, true)) {
            return self::attributeToken($name, $value) . ' ';
        }
        return $name . '="' . esc_attr($value) . '" ';
    }

    public static function maskValues($tag, &$held)
    {
        $held = [];
        $tag = (string) $tag;
        if (preg_match(self::CLEAN_VALUES, $tag)) {
            return $tag;
        }
        if (!preg_match('/=\s*+(?:"[^"]*+[\'<>]|\'[^\']*+["<>]|"[^"]*?\s[^\s="\'<>]++\s*+=|\'[^\']*?\s[^\s="\'<>]++\s*+=)/', $tag)) {
            return $tag;
        }
        $out = '';
        $at = 0;
        foreach (self::tagAttributes($tag) as $attribute) {
            if ($attribute['quote'] === '' || $attribute['raw'] === null || $attribute['raw'] === ''
                || in_array(strtolower($attribute['name']), self::READ_ATTRIBUTES, true)) {
                continue;
            }
            $other = $attribute['quote'] === '"' ? "'" : '"';
            if (strpos($attribute['raw'], $other) === false && strpos($attribute['raw'], '>') === false && strpos($attribute['raw'], '<') === false
                && !preg_match('/\s[^\s=\/>]++\s*+=/', $attribute['raw'])) {
                continue;
            }
            $key = "\x1F" . count($held) . "\x1F";
            $held[$key] = $attribute['raw'];
            $out .= substr($tag, $at, $attribute['value_at'] - $at) . $key;
            $at = $attribute['value_at'] + strlen($attribute['raw']);
        }
        return $out . substr($tag, $at);
    }

    public static function unmaskValues($tag, array $held)
    {
        return $held ? strtr((string) $tag, $held) : $tag;
    }

    public static function editMasked($tag, $edit)
    {
        $held = [];
        $masked = self::maskValues($tag, $held);
        if (!$held) {
            return $edit($tag);
        }
        $edited = $edit($masked);
        return is_string($edited) ? self::unmaskValues($edited, $held) : $tag;
    }

    public static function attributeMap($tag, array $ignoreTags = [], $decodeFlags = null)
    {
        $found = [];
        foreach (self::tagAttributes($tag) as $attribute) {
            $name = $attribute['name'];
            if (!empty($ignoreTags) && in_array($name, $ignoreTags)) {
                continue;
            }
            $value = $attribute['raw'];
            if ($value === '' || $value === '0') {
                $value = null;
            }
            if ($value !== null && $name === 'data-mk-image-src-set') {
                $set = json_decode(htmlspecialchars_decode($value), true);
                $value = (is_array($set) && isset($set['default'])) ? $set['default'] : self::attributeText($value, $decodeFlags);
            } elseif ($value !== null && in_array($name, self::URL_ATTRIBUTES, true)) {
                $value = self::attributeText($value, $decodeFlags);
            }
            $found[$name] = $value;
        }
        return $found;
    }

    public function getAllTags($image, $ignore_tags = ['src', 'srcset', 'data-src', 'data-srcset'])
    {
        $found_tags = [];

        if (strpos($image, 'trp-gettext') === false) {
            return self::attributeMap($image, $ignore_tags, ENT_NOQUOTES);
        }

        preg_match_all('/\s*([a-zA-Z-:]+)\s*=\s*("|\')(.*?)\2/is', $image, $image_tags);

        if (!empty($image_tags[1])) {
            $image_tags[2] = $image_tags[3];
        }

        if (!empty($image_tags[1])) {
            $tag_value = $image_tags[2];
            foreach ($image_tags[1] as $i => $tag) {
                if (!empty($ignore_tags) && in_array($tag, $ignore_tags)) {
                    continue;
                }

                if ($tag == 'data-mk-image-src-set') {
                    $value = htmlspecialchars_decode($tag_value[$i]);
                    $value = json_decode($value, true);
                    $value = $value['default'];
                    $tag_value[$i] = $value;
                } else {
                    if (strpos($tag_value[$i], '=') === false) {
                        $tag_value[$i] = str_replace(['"', '\''], '', $tag_value[$i]);
                    }
                }

                $found_tags[$tag] = $tag_value[$i];
            }
        }

        return $found_tags;
    }

    public function getPictureTags($image, $ignore_tags)
    {
        $extractedTags = [];
        $found_tags = [];
        $image = html_entity_decode($image);

        preg_match_all('/<source[^>]*srcset="([^"]+)"/is', $image, $image_tags);

        if (!empty($image_tags)) {
            $attributes = $image_tags[1];
            $values = $image_tags[3];

            if (!empty($attributes)) {
                foreach ($attributes as $index => $name) {
                    $value = $values[$index];
                    $extractedTags[$name] = $value;
                }
            }

            return $extractedTags;
        }

        return false;
    }

    public function defferFontAwesome($html)
    {

        if (preg_match("/<script\b[^>]*\bsrc=['\"]([^'\"]*kit\.fontawesome[^'\"]*)['\"][^>]*>.*?<\/script>/si", $html, $matches)) {
            $scriptTag = $matches[0];

            if (!empty($_GET['stop_before']) && $_GET['stop_before'] == 'defferFontAwesome') {
                return print_r([$matches], true);
            }

            if (strpos($scriptTag, 'defer') !== false) {
                return $html;
            }
            preg_match_all('~' . preg_quote($scriptTag, '~') . '~', $html, $copies, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            $moves = [];
            $edits = [];
            $replacement = str_replace('<script', '<script defer', $scriptTag);
            foreach ($copies as $copy) {
                $offset = $copy[0][1];
                $moves[$offset] = [wps_ic_script_graph::DEFER];
                $edits[$offset] = $replacement;
            }
            $protected = wps_ic_script_graph::for_request()->protected_tags($html, $moves);
            return wps_ic_script_graph::replace_tags($html, $copies, array_diff_key($edits, $protected));
        }

        return $html;
    }

    public function lazyWpFonts($html)
    {
        $pattern = '/<style[^>]*\s*id=[\'"]wp-fonts-local[\'"][^>]*>.*?<\/style>/is';
        $html = preg_replace($pattern, '', $html);
        return $html;
    }

    public function defferAssets($html)
    {

        return $html;
    }

    public function backgroundSizing($html)
    {
        $html = preg_replace_callback('/<style\b[^>]*>(.*?)<\/style>?/is', [__CLASS__, 'replaceBackgroundImagesInCSS'], $html);
        $html = preg_replace_callback('/data-settings=(["\'])(.*?)\1/i', [__CLASS__, 'replaceBackgroundDataSetting'], $html);
        return $html;
    }

    public function backgroundSlideshowOnly($html)
    {
        return preg_replace_callback('/data-settings=(["\'])(.*?)\1/i', [__CLASS__, 'replaceBackgroundDataSetting'], $html);
    }

    public function replaceBackgroundImagesInCSS($image)
    {
        $pattern = '~\bbackground(-image)?\s*:(.*?)\(\s*(\'|")?(?<image>.*?)\3?\s*\)~i';
        if (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('sizing_v1') !== 1) {
            if (!empty($image[0])) {
                $html = preg_replace_callback($pattern, [__CLASS__, 'replaceBackgroundImageStyles'], $image[0]);
            }
            return $html;
        }
        $html = $image[0];
        if (isset($image[1])) {
            $css = preg_replace_callback('~([^{}]+)(\{)([^{}]*)(\})~s', function ($rule) use ($pattern) {
                $selector = trim($rule[1]);
                $declarations = preg_replace_callback($pattern, function ($match) use ($selector) {
                    return $this->replaceBackgroundImageStyles($match, $selector);
                }, $rule[3]);
                return $rule[1] . $rule[2] . $declarations . $rule[4];
            }, $image[1]);
            if (is_string($css)) {
                $start = strripos($html, '</style') - strlen($image[1]);
                $html = substr_replace($html, $css, $start, strlen($image[1]));
            }
        }
        return preg_replace_callback($pattern, [$this, 'replaceBackgroundImageStyles'], $html) ?? $html;
    }

    public static function rightSizeBackgroundUrl($url, $rewritten, $selector = '', $tag = '')
    {
        if (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('sizing_v1') !== 1
            || $url === $rewritten || !class_exists('wps_ic_atf_observation') || self::isExcludedFrom('adaptive', $url)
            || !preg_match('~^https?://[^/]+/[^?#]*/w:[^/]+/u:~i', $rewritten)) {
            return $rewritten;
        }
        $devices = self::wpc_combined_crit_on() ? ['mobile', 'desktop'] : [self::$isMobile ? 'mobile' : 'desktop'];
        $need = 0;
        foreach ($devices as $device) {
            $width = wps_ic_atf_observation::sizingFor($device, 'bg', $url, function ($sel) use ($selector, $tag) {
                return $sel === $selector || ($tag !== '' && wps_ic_lazy_verdict::planSelectorMatches($tag, $sel));
            });
            $need = max($need, $width['need']);
        }
        if ($need === 0) {
            $attrWidth = (int) self::ownAttribute($tag, 'width');
            if ($attrWidth <= 0 && !self::cappedRungTargets($url)) {
                return $rewritten;
            }
            foreach ($devices as $device) {
                $dpr = wps_ic_atf_observation::measuredDpr($device, true) ?: 1;
                $need = max($need, (int) ceil(self::resolvedSlotWidth($attrWidth, $url) * $dpr));
            }
        }
        if ($need <= 5) {
            return $rewritten;
        }
        $sourceWidth = self::sourcePixelWidth($url);
        if ($sourceWidth > 0 && $need >= $sourceWidth) {
            $need = 1;
        }
        $tokens = explode('/u:', $rewritten, 2);
        $prefix = preg_replace(['~/r:[^/]+~', '~/w:[^/]+~'], ['/r:0', '/w:' . $need], $tokens[0]);
        return $prefix . '/u:' . $tokens[1];
    }

    public function rewriteLocalBackgroundDeclarations($css, $sheet_url = '', $encoded = false, $park = false)
    {
        if (!wps_cdn_rewrite::local_bg_carriers_active() || !is_string($css) || stripos($css, 'background') === false) {
            return $park ? null : $css;
        }
        $raw = $css;
        $offsets = [];
        if ($encoded) {
            $delta = 0;
            if (preg_match_all('/&(?:#[0-9]+|#x[0-9a-f]+|[a-z][a-z0-9]+);/i', $raw, $entities, PREG_OFFSET_CAPTURE)) {
                foreach ($entities[0] as $entity) {
                    $end = $entity[1] + strlen($entity[0]);
                    $delta += strlen($entity[0]) - strlen(html_entity_decode($entity[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $offsets[] = [$end - $delta, $delta];
                }
            }
            $css = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $edits = [];
        $parked = [];
        $shorthand = false;
        $rawOffset = static function ($pos) use ($offsets) {
            $out = $pos;
            foreach ($offsets as $offset) { if ($offset[0] <= $pos) { $out = $pos + $offset[1]; } }
            return $out;
        };
        $start = 0;
        $depth = 0;
        $quote = '';
        for ($i = 0, $n = strlen($css); $i <= $n; $i++) {
            $c = $i < $n ? $css[$i] : ';';
            if ($quote !== '') {
                if ($c === '\\') { $i++; } elseif ($c === $quote) { $quote = ''; }
                continue;
            }
            if ($c === '/' && $i + 1 < $n && $css[$i + 1] === '*') {
                $end = strpos($css, '*/', $i + 2);
                if ($end === false) { return $park ? null : $raw; }
                $i = $end + 1;
                continue;
            }
            if ($c === '"' || $c === "'") { $quote = $c; continue; }
            if ($c === '\\') { return $park ? null : $raw; }
            if ($c === '(') { $depth++; continue; }
            if ($c === ')') { if (--$depth < 0) { return $park ? null : $raw; } continue; }
            if ($depth > 0 || strpos(';{}', $c) === false) { continue; }
            if ($c !== '{') {
                $decl = substr($css, $start, $i - $start);
                if ($park && preg_match('~^\s*(background(?:-image)?)\s*:\s*(.*?)\s*$~is', $decl, $pm)) {
                    if (strtolower($pm[1]) === 'background') { $shorthand = true; }
                    $parked[] = [$rawOffset($start), $rawOffset($i < $n && $c === ';' ? $i + 1 : $i), $decl, $pm[2]];
                }
                if (preg_match('~^(?:\s|/\*.*?\*/)*(background(?:-image)?)\s*:\s*(.*?)\s*$~is', $decl, $m)
                    && stripos($m[2], 'image-set(') === false && strpos($m[2], '/*') === false) {
                    $value = $m[2];
                    $important = '';
                    if (preg_match('/\s*!\s*important\s*$/i', $value, $im)) {
                        $important = ' !important';
                        $value = substr($value, 0, -strlen($im[0]));
                    }
                    $layers = $this->localBackgroundSplit($value, ',');
                    $sets = [[], []];
                    $changed = false;
                    if ($layers !== null) {
                        foreach ($layers as $layerIndex => $layer) {
                            $image = $this->localBackgroundLayer($layer, strtolower($m[1]) === 'background', $layerIndex === count($layers) - 1);
                            if ($image === null) { $changed = false; break; }
                            $arms = $image;
                            if (preg_match('~^url\(\s*(?:(["\'])((?:\\\\.|(?!\1).)*)\1|([^\s"\'()]*))\s*\)$~is', $image, $um)) {
                                $url = isset($um[3]) && $um[3] !== '' ? $um[3] : $um[2];
                                $arms = $this->replaceBackgroundImageStylesLocal([0 => $image, 1 => '-image', 2 => 'url', 3 => $um[1], 'image' => $url], $sheet_url, true);
                            }
                            if (is_array($arms)) {
                                $changed = true;
                                $sets[0][] = $arms[0];
                                $sets[1][] = $arms[1];
                            } else {
                                $sets[0][] = $image;
                                $sets[1][] = $image;
                            }
                        }
                    }
                    if ($changed) {
                        $extra = ';background-image:' . implode(',', $sets[0]) . $important
                            . ';background-image:' . implode(',', $sets[1]) . $important;
                        $pos = $rawOffset($i);
                        $edits[] = [$pos, $encoded ? htmlspecialchars($extra, ENT_QUOTES, 'UTF-8') : $extra];
                    }
                }
            }
            $start = $i + 1;
        }
        if ($quote !== '' || $depth !== 0) { return $park ? null : $raw; }
        if ($park) {
            if ($shorthand || !$parked) { return null; }
            $urls = [];
            $declarations = [];
            foreach ($parked as $part) {
                $value = preg_replace('/\s*!\s*important\s*$/i', '', $part[3]);
                if (preg_match('~^url\(\s*(?:(["\'])((?:\\\\.|(?!\1).)*)\1|([^\s"\'()]*))\s*\)$~is', $value, $u)) {
                    $urls[] = isset($u[3]) && $u[3] !== '' ? $u[3] : $u[2];
                } elseif (!preg_match('/^(?:-webkit-)?image-set\(/i', $value)) {
                    return null;
                }
                $declarations[] = trim($part[2]);
            }
            if (count($urls) !== 1) { return null; }
            $value = preg_replace('/^background-image\s*:\s*/i', 'background-image:', implode(';', $declarations));
            if (stripos($value, 'image-set(') === false) { $value = $this->rewriteLocalBackgroundDeclarations($value, $sheet_url); }
            foreach (array_reverse($parked) as $part) { $raw = substr_replace($raw, '', $part[0], $part[1] - $part[0]); }
            return ['style' => trim($raw, "; \t"), 'value' => $value, 'url' => $urls[0]];
        }
        foreach (array_reverse($edits) as $edit) { $raw = substr_replace($raw, $edit[1], $edit[0], 0); }
        return $raw;
    }

    public function ruleBackgroundValue($property, $value)
    {
        if (!is_string($value) || strlen($value) > 8192 || preg_match('/[<>{}\x00]/', $value) || strpos($value, '/*') !== false) { return ''; }
        $important = '';
        if (preg_match('/\s*!\s*important\s*$/i', $value, $match)) {
            $important = ' !important';
            $value = substr($value, 0, -strlen($match[0]));
        }
        $layers = $this->localBackgroundSplit(trim($value), ',');
        if (!$layers) { return ''; }
        if (strtolower($property) === 'background-image') { return 'background-image:' . trim($value) . $important; }
        $images = [];
        foreach ($layers as $index => $layer) {
            $image = $this->localBackgroundLayer($layer, true, $index === count($layers) - 1);
            if ($image === null) { return ''; }
            $images[] = $image;
        }
        return 'background-image:' . implode(',', $images) . $important;
    }

    public function rewriteLocalBackgroundAttributes($html)
    {
        $out = preg_replace_callback('~<!--.*?-->|<(?:script|style|textarea)\b[^>]*>.*?</(?:script|style|textarea)\s*>|<[a-z][a-z0-9:-]*(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~is', function ($tag) {
            if (preg_match('~^<(?:script|style|textarea)\b|^<!--~i', $tag[0])) { return $tag[0]; }
            return preg_replace_callback('~\s+([^\s=/>]+)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~s', function ($attr) {
                if (!preg_match('~^(\s+[^\s=/>]+\s*=\s*)(["\'])(.*)\2$~s', $attr[0], $value)) { return $attr[0]; }
                if (strcasecmp($attr[1], 'style') === 0) {
                    $rewritten = $this->rewriteLocalBackgroundDeclarations($value[3], '', true);
                } elseif (strcasecmp($attr[1], 'data-wpc-bg') === 0) {
                    $url = html_entity_decode($value[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if (stripos($url, 'background-image:') === 0 || strpbrk($url, '"\\') !== false) { return $attr[0]; }
                    $decl = 'background-image:url("' . $url . '")';
                    $rewritten = $this->rewriteLocalBackgroundDeclarations($decl);
                    if ($rewritten === $decl) { return $attr[0]; }
                    $rewritten = htmlspecialchars($rewritten, ENT_QUOTES, 'UTF-8');
                } else {
                    return $attr[0];
                }
                return $value[1] . $value[2] . $rewritten . $value[2];
            }, $tag[0]);
        }, $html);
        return is_string($out) ? $out : $html;
    }

    private function localBackgroundSplit($value, $separator)
    {
        $out = [];
        $start = 0;
        $depth = 0;
        $quote = '';
        for ($i = 0, $n = strlen($value); $i <= $n; $i++) {
            $c = $i < $n ? $value[$i] : $separator;
            if ($quote !== '') {
                if ($c === '\\') { $i++; } elseif ($c === $quote) { $quote = ''; }
                continue;
            }
            if ($c === '"' || $c === "'") { $quote = $c; continue; }
            if ($c === '\\' || $c === '{' || $c === '}' || $c === ';') { return null; }
            if ($c === '(') { $depth++; continue; }
            if ($c === ')') { if (--$depth < 0) { return null; } continue; }
            $split = $separator === ',' ? $c === ',' : (ctype_space($c) || $c === '/');
            if ($depth > 0 || !$split) { continue; }
            $token = trim(substr($value, $start, $i - $start));
            if ($token !== '') { $out[] = $token; } elseif ($separator === ',') { return null; }
            if ($separator === ' ' && $c === '/') { $out[] = '/'; }
            $start = $i + 1;
        }
        return $quote === '' && $depth === 0 ? $out : null;
    }

    private function localBackgroundLayer($layer, $shorthand, $last)
    {
        $tokens = $this->localBackgroundSplit(trim($layer), ' ');
        if (!$tokens) { return null; }
        $image = '';
        $fields = [];
        $slash = false;
        $sizing = false;
        $length = '(?:0|(?:\d*\.)?\d+(?:%|px|em|rem|ex|ch|vw|vh|vmin|vmax|svh|lvh|dvh|pt|pc|in|cm|mm))';
        foreach ($tokens as $index => $token) {
            if (preg_match('~^(?:url|(?:repeating-)?(?:linear|radial|conic)-gradient)\(.*\)$~is', $token) || strtolower($token) === 'none') {
                if ($image !== '') { return null; }
                if (stripos($token, 'url(') === 0 && !preg_match('~^url\(\s*(?:(["\'])((?:\\\\.|(?!\1).)*)\1|([^\s"\'()]*))\s*\)$~is', $token)) { return null; }
                $image = $token;
                $sizing = false;
                continue;
            }
            if (!$shorthand) { return null; }
            if ($token === '/') {
                if ($slash || empty($fields['position']) || !isset($fields['position'][$index - 1])) { return null; }
                $slash = true;
                $sizing = true;
                continue;
            }
            if ($sizing && preg_match('~^(?:auto|cover|contain|' . $length . ')$~i', $token)) { $field = 'size'; }
            elseif (preg_match('~^(?:left|right|top|bottom|center|-?' . $length . ')$~i', $token)) { $field = 'position'; }
            elseif (preg_match('/^(?:repeat|repeat-x|repeat-y|no-repeat|space|round)$/i', $token)) { $field = 'repeat'; }
            elseif (preg_match('/^(?:border-box|padding-box|content-box)$/i', $token)) { $field = 'box'; }
            elseif (preg_match('/^(?:scroll|fixed|local)$/i', $token)) { $field = 'attachment'; }
            elseif ($last && preg_match('~^(?:#(?:[0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})|transparent|currentcolor|black|white|red|green|blue|yellow|gray|grey|silver|maroon|purple|fuchsia|lime|olive|navy|teal|aqua|orange|(?:rgb|rgba|hsl|hsla|hwb|lab|lch|oklab|oklch)\([^()]+\))$~i', $token)) { $field = 'color'; }
            else { return null; }
            $fields[$field][$index] = strtolower($token);
            if ($field !== 'size') { $sizing = false; }
        }
        foreach ($fields as $field => $values) {
            $indices = array_keys($values);
            if (end($indices) - $indices[0] + 1 !== count($indices)) { return null; }
            $text = implode(' ', $values);
            if (($field === 'attachment' || $field === 'color') && count($values) !== 1) { return null; }
            if ($field === 'box' && count($values) > 2) { return null; }
            if ($field === 'repeat' && (count($values) > 2 || (count($values) === 2 && preg_match('/repeat-[xy]/', $text)))) { return null; }
            if ($field === 'size' && (count($values) > 2 || (count($values) === 2 && preg_match('/cover|contain/', $text)))) { return null; }
            if ($field === 'position') {
                $horizontal = '(?:left|right)';
                $vertical = '(?:top|bottom)';
                $offset = '-?' . $length;
                $position = '(?:left|right|top|bottom|center|' . $offset . '|(?:left|right|center|' . $offset . ') (?:top|bottom|center|' . $offset . ')|'
                    . $vertical . ' (?:left|right|center)|' . $horizontal . '(?: ' . $offset . ')? ' . $vertical . '(?: ' . $offset
                        . ')?|'
                    . $vertical . '(?: ' . $offset . ')? ' . $horizontal . '(?: ' . $offset . ')?)';
                if (!preg_match('~^' . $position . '$~i', $text)) { return null; }
            }
        }
        if ($slash && empty($fields['size'])) { return null; }
        return $image !== '' ? $image : ($shorthand ? 'none' : null);
    }

    private function localBackgroundResolvedUrl($url, $sheet_url)
    {
        if ($url === '' || strpos($url, '\\') !== false || preg_match('/[\x00-\x20]/', $url) || $url[0] === '#') { return ''; }
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)) { return preg_match('~^https?://~i', $url) ? $url : ''; }
        $base = $sheet_url !== '' ? $sheet_url : (string) home_url('/');
        $parts = wp_parse_url($base);
        if (!is_array($parts) || empty($parts['host'])) { return ''; }
        if ($sheet_url === '' && isset($_SERVER['REQUEST_URI'])) { $parts['path'] = (string) wp_parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH); }
        if (strpos($url, '//') === 0) { return (isset($parts['scheme']) ? $parts['scheme'] : 'https') . ':' . $url; }
        $path = $url[0] === '/' ? $url : dirname(isset($parts['path']) ? $parts['path'] : '/') . '/' . $url;
        $suffix = '';
        if (preg_match('/[?#].*$/s', $path, $tail)) { $suffix = $tail[0]; $path = substr($path, 0, -strlen($suffix)); }
        return (isset($parts['scheme']) ? $parts['scheme'] : 'https') . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '') . wps_cdn_rewrite::wpc_collapse_css_path($path) . $suffix;
    }

    public function replaceBackgroundImagesInCSSLocal($image)
    {
        if (wps_cdn_rewrite::local_bg_carriers_active()) {
            return $image[1] . $this->rewriteLocalBackgroundDeclarations($image[2]) . $image[3];
        }
        $style_content = $image[0];

        if (function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_local_bg_rules') === 1) {
            return preg_replace_callback('~\bbackground(-image)?\s*:(.*?)\(\s*(\'|")?(?<image>.*?)\3?\s*\)(?=(?<rest>[^;}]*))~i', [__CLASS__, 'replaceBackgroundImageStylesLocal'], $style_content);
        }
        $pattern = <<<'CSS'
~(?:^|(?<=[;{}]))(?:\s|/\*.*?\*/)*\Kbackground(-image)\s*:\s*(url)\(\s*('|")?(?<image>(?(3)(?:\\.|(?!\3)[^\\])*|[^"'();{}\s]*))(?(3)\3)\s*\)(?=(?<rest>(?:[^;{}"']|"[^"]*"|'[^']*')*))~is
CSS;
        $html = preg_replace_callback($pattern, [__CLASS__, 'replaceBackgroundImageStylesLocal'], $style_content);

        return is_string($html) ? $html : $style_content;
    }

    public function replaceBackgroundImage($image)
    {
        if (function_exists('wpc_image_extra_source') && wpc_image_extra_source($image['image'])) {
            return str_replace($image['image'], self::extra_image_url($image['image']), $image[0]);
        }

        $tag = $image[0];
        $url = $image['image'];
        $original_url = $url;

        if (!strpos($url, self::$zoneName)) {

            if ($this->defaultExcluded($url)) {
                return $tag;
            }

            if (!self::isImage($url)) {
                return $tag;
            }
        }

        if (self::isExcluded($url)) {
            return $tag;
        }

        if (self::isExcludedFrom('cdn', $url)) {
            return $tag;
        }

        if ((empty(self::$externalUrlEnabled) || self::$externalUrlEnabled == 'false' || self::$externalUrlEnabled == '0')
            && wp_parse_url($url, PHP_URL_HOST) && !self::imageUrlMatchingSiteUrl($url)) {
            return $tag;
        }

        $webp = '/wp:' . self::$webp;
        if (self::isExcludedFrom('webp', $url)) {
            $webp = '';
        }

        $newUrl = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $this::getCurrentMaxWidth(1, self::isExcludedFrom('adaptive', $url)) . '/u:' . self::uForCdn($url);
        $return_tag = str_replace($original_url, $newUrl, $tag);

        if (self::$lazy_enabled) {
            $return_tag .= 'display:none;';
        }

        return $return_tag;
    }

    public function replaceBackgroundDataSetting($image)
    {
        if (!empty($image[2])) {
            $data = html_entity_decode($image[2]);

            if (!empty($data)) {
                $dataJson = json_decode($data);

                if (!empty($dataJson) && !empty($dataJson->background_slideshow_gallery)) {
                    $slides = $dataJson->background_slideshow_gallery;

                    if (!empty($slides)) {

                        $cf_zone = self::zone_is_cf();
                        foreach ($slides as $i => $slide) {
                            $origin = isset($slide->url) ? (string) $slide->url : '';

                            $newSlideUrl = 'https://' . self::$zoneName . '/m:0/a:' . self::reformatUrl($origin);

                            if ($origin !== '' && self::imageUrlMatchingSiteUrl($origin) && self::$zoneName !== ''
                                && !(defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL)) {
                                $slideSiteHost = rtrim(trailingslashit(site_url()), '/');
                                $cleanOrigin   = preg_replace('/\?.*$/', '', $origin);
                                $natural = (strpos($cleanOrigin, $slideSiteHost) === 0)
                                    ? 'https://' . self::$zoneName . substr($cleanOrigin, strlen($slideSiteHost))
                                    : '';

                                $slideOriginExt = strtolower((string) pathinfo($cleanOrigin, PATHINFO_EXTENSION));
                                if (is_string($natural) && $natural !== '' && strpos($natural, '/m:') === false
                                    && self::natural_lane_takes_source($slideOriginExt)) {

                                    $newSlideUrl = $natural;
                                    $cur_ext = strtolower(pathinfo(preg_replace('/\?.*$/', '', $natural), PATHINFO_EXTENSION));
                                    $fmt = self::wpc_single_url_format($cur_ext, $cf_zone, null);
                                    if (is_string($fmt) && $fmt !== '' && $fmt !== $cur_ext) {
                                        $neg = preg_replace('/\.(jpe?g|png|gif|webp|avif)(\?.*)?$/i', '.' . $fmt . '$2', $natural);
                                        if (is_string($neg) && $neg !== '') $newSlideUrl = $neg;
                                    }
                                }
                            }
                            $dataJson->background_slideshow_gallery[$i]->url = $newSlideUrl;
                        }

                        $dataJsonNew = json_encode($dataJson);
                        $dataJsonHTML = htmlentities($dataJsonNew, ENT_QUOTES);

                        return ' data-settings="' . $dataJsonHTML . '" ';
                    }
                }
            }
        }

        return $image[0];
    }

    public function replaceBackgroundImageStylesLocal($image, $sheet_url = '', $values_only = false)
    {
        $tag = $image[0];
        $url = $image['image'];
        $rest = isset($image['rest']) ? (string) $image['rest'] : '';

        if ((string) self::$zoneName !== '' && strpos($url, (string) self::$zoneName) !== false) {
            return $tag;
        }
        if (empty($image[1]) || strtolower(trim((string) $image[2])) !== 'url') {
            return $tag;
        }
        $depth = 0;
        for ($i = 0, $n = strlen($rest); $i < $n; $i++) {
            if ($rest[$i] === '(') {
                $depth++;
            } elseif ($rest[$i] === ')') {
                $depth--;
            } elseif ($rest[$i] === ',' && $depth === 0) {
                return $tag;
            }
        }
        if ($this->defaultExcluded($url)) {
            return $tag;
        }
        if (self::isExcludedFrom('webp', $url)) {
            return $tag;
        }
        if (!defined('WP_CONTENT_DIR')) {
            return $tag;
        }
        $resolved = $url;
        if ($values_only) {
            $resolved = $this->localBackgroundResolvedUrl($url, $sheet_url);
            if ($resolved === '') {
                return $tag;
            }
        }
        $parts = wp_parse_url($resolved);
        $path = is_array($parts) && isset($parts['path']) ? rawurldecode((string) $parts['path']) : '';
        if ($values_only) {
            if ($this->defaultExcluded($resolved) || self::isExcludedFrom('webp', $resolved)) { return $tag; }
            $path = wps_cdn_rewrite::wpc_collapse_css_path($path);
        }
        $at = strpos($path, '/wp-content/');
        if ($path === '' || $at === false || !preg_match('/\.(jpe?g|png)$/i', $path)) {
            return $tag;
        }
        if (!empty($parts['host']) && strcasecmp((string) $parts['host'], (string) preg_replace('#[/:].*$#', '', (string) preg_replace('#^https?://#', '', (string) self::$siteUrl))) !== 0) {
            return $tag;
        }
        $file = rtrim(WP_CONTENT_DIR, '/') . '/' . substr($path, $at + strlen('/wp-content/'));
        if (!file_exists($file)) {
            return $tag;
        }
        $formats = class_exists('wps_cdn_rewrite') ? wps_cdn_rewrite::local_picture_formats() : ['webp' => true, 'avif' => false];
        $webpOn = (self::$webp == 'true' || self::$webp == '1') && !empty($formats['webp']);
        $avifOn = !empty($formats['avif']);
        $twins = [];
        foreach (['avif', 'webp'] as $ext) {
            if (($ext === 'webp' && !$webpOn) || ($ext === 'avif' && !$avifOn)) {
                $twins[$ext] = false;
                continue;
            }
            $twin = self::swap_ext_to($file, $ext);
            $twins[$ext] = $twin !== $file && wpc_nextgen_variant_exists($file, $ext) && self::picture_variant_dims_ok($twin, 0, 0);
        }
        if (!$twins['avif'] && !$twins['webp']) {
            return $tag;
        }
        $set = wps_cdn_rewrite::wpc_css_bg_imageset_build($url, $url, isset($image[3]) ? (string) $image[3] : '', $twins, $values_only);
        if ($values_only) {
            return $set;
        }
        if ($set !== '' && preg_match('/!\s*important\s*$/i', $rest)) {
            $set = str_replace(');background-image:', ') !important;background-image:', $set);
        }
        return $set === '' ? $tag : $set;
    }

    public function replaceBackgroundImageStyles($image, $selector = '')
    {
        if (function_exists('wpc_image_extra_source') && wpc_image_extra_source($image['image'])) {
            return str_replace($image['image'], self::extra_image_url($image['image']), $image[0]);
        }

        if (!empty($image[0])) {
            $tag = $image[0];
            $url = $image['image'];
            $original_url = $url;

            if (!empty($url)) {
                if (!strpos($url, self::$zoneName)) {

                    if ($this->defaultExcluded($url)) {
                        return $tag;
                    }

                    if (!self::isImage($url)) {
                        return $tag;
                    }

                    if (self::isExcluded($url)) {
                        return $tag;
                    }

                    if (self::isExcludedFrom('cdn', $url)) {
                        return $tag;
                    }

                    if ((empty(self::$externalUrlEnabled) || self::$externalUrlEnabled == 'false' || self::$externalUrlEnabled == '0')
                        && wp_parse_url($url, PHP_URL_HOST) && !self::imageUrlMatchingSiteUrl($url)) {
                        return $tag;
                    }

                    $webp = '/wp:' . self::$webp;
                    if (self::isExcludedFrom('webp', $url)) {
                        $webp = '';
                    }

                    $newUrl = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $this::getCurrentMaxWidth(1, self::isExcludedFrom('adaptive', $url)) . '/u:' . self::uForCdn($url);
                    $newUrl = self::rightSizeBackgroundUrl($url, $newUrl, $selector);
                    $return_tag = str_replace($original_url, $newUrl, $tag);

                    if (!empty($return_tag)) {
                        return $return_tag;
                    } else {
                        return $tag;
                    }
                } else {
                    return $tag;
                }
            }
        }

        return $tag;
    }

    public function replacePictureTags($html)
    {
        $html = preg_replace_callback('/<picture\b[^>]*>(.*?)<\/picture>/is', [__CLASS__, 'replaceSourceTags'], $html);
        return $html;
    }

    public static function maskMediaScripts($html, &$mask)
    {
        static $gen = 0;
        $gen++;
        $pfx  = '<!--WPC_SCRMASK_' . $gen . '_';   
        $mask = [];
        $out = preg_replace_callback('#<script\b[^>]*>.*?</script>#is', function ($m) use (&$mask, $pfx) {
            if (stripos($m[0], '<img') === false && stripos($m[0], '<picture') === false
                && stripos($m[0], '<iframe') === false && stripos($m[0], '<video') === false
                && stripos($m[0], '<source') === false) {
                return $m[0];
            }
            $k = $pfx . count($mask) . '-->';
            $mask[$k] = $m[0];
            return $k;
        }, $html);
        if (!is_string($out)) {
            $mask = [];
            return $html;
        }
        return $out;
    }

    public static function unmaskMediaScripts($html, $mask)
    {
        return (is_array($mask) && $mask) ? strtr($html, $mask) : $html;
    }

    public function replaceImageTags($html, $isAmp = null, $pictureWebpEnabled = null, $lazyVerdict = null)
    {
        if ($isAmp === null) {
            $isAmp = wps_ic_amp::$isAmp;
        }
        if ($pictureWebpEnabled === null) {
            $pictureWebpEnabled = self::$pictureWebpEnabled;
        }
        if (!($lazyVerdict instanceof wps_ic_lazy_verdict)) {
            $lazyVerdict = wps_ic_lazy_verdict::forRequest();
        }

        $deviceHiddenImages = function_exists('wpc_device_hidden_image_set')
            ? wpc_device_hidden_image_set($lazyVerdict->imageReadDocument($html), (bool) $this->isMobile()) : [];
        wps_ic_picture_wrap::scan($html);
        $html = preg_replace_callback('~' . $lazyVerdict->imageScanPattern('(?<![\"|\'])' . self::IMG_TAG) . '~i', function ($image) use ($isAmp, $pictureWebpEnabled, $deviceHiddenImages, $lazyVerdict) {
            $tag = $lazyVerdict->imageTag($image[0]);
            if ($tag !== $image[0]) {
                if ($lazyVerdict->sliderWasNegotiated($image[0])) { return $image[0]; }
                if ($lazyVerdict->hasExcludedImages()) { $tag = $lazyVerdict->imageReaderTag($image[0]); }
                $facts = $this->replaceImageTagsDo([$tag], $isAmp, $pictureWebpEnabled, $deviceHiddenImages, $lazyVerdict, true);
                $lazyVerdict->noteImageRead($image[0], $facts);
                return $image[0];
            }
            return $this->replaceImageTagsDo($image, $isAmp, $pictureWebpEnabled, $deviceHiddenImages, $lazyVerdict);
        }, $html);
        wps_ic_picture_wrap::release();
        return $html;
    }

    public function replaceImageTagsDoSlash($image, $lazyVerdict = null)
    {
        if (self::isExcludedImageTag($image[0])) {
            return $image[0];
        }
        $extraImage = self::extra_image_tag($image[0], $hasExtra);
        if ($hasExtra) {
            return $extraImage;
        }

        if (isset($image[0]) && strpos($image[0], 'data-wpc-nd') !== false) {
            return $image[0];
        }

        if (strpos($_SERVER['REQUEST_URI'], 'embed') !== false) {
            return $image[0];
        }

        if (!empty($_GET['dbgAjax']) && function_exists('current_user_can') && current_user_can('manage_options')) {

            return print_r([$_SERVER, wp_doing_ajax(), self::$isAjax, $image[0]], true);
        }

        if ($this->checkIsSlashed($image[0])) {
            $imageElement = stripslashes($image[0]);
        } else {
            $imageElement = $image[0];
        }

        if (wps_ic_lazy_verdict::namesNoImage($imageElement)) {
            return $image[0];
        }

        $newImageElement = '';
        $original_img_tag = [];
        $original_img_tag['original_tags'] = $this->getAllTags($imageElement, []);
        $original_img_tag['original_tags'] = self::wpc_backfill_img_dimensions($original_img_tag['original_tags']);

        if (!empty($_GET['ajaxImage'])) {
            return print_r([$original_img_tag, $imageElement], true);
        }

        if (strpos($original_img_tag['original_tags']['src'], 'data:image') !== false || strpos($original_img_tag['original_tags']['src'], 'blank') !== false) {
            $newImageElement = $imageElement;
        } else {
            $newImageElement = '<img data-image-el-count="' . self::$imageCounter . '"';

            $preferredSrc = '';
            $dataSrcIsSlot = false;
            if (isset($original_img_tag['original_tags']['src']) && isset($original_img_tag['original_tags']['data-src'])) {
                $dataSrcIsSlot = wps_ic_lazy_verdict::dataSrcIsLazySlot($imageElement);
                $preferredSrc = $dataSrcIsSlot
                    ? $original_img_tag['original_tags']['data-src']
                    : self::resizeSourceFor($original_img_tag['original_tags']['src'], $original_img_tag['original_tags']['data-src']);
            }

            foreach ($original_img_tag['original_tags'] as $tag => $value) {
                if ($tag == 'src') {
                    $src = ($preferredSrc) ? $preferredSrc : $value;

                    if (!self::isImage($src)) {
                        $newImageElement .= 'src="' . $src . '" ';
                        continue;
                    }

                    $exclusionLinks = [$value, $src];
                    if (!$dataSrcIsSlot && isset($original_img_tag['original_tags']['data-src'])) {
                        $exclusionLinks[] = $original_img_tag['original_tags']['data-src'];
                    }
                    $webp = '/wp:' . self::$webp;
                    if (self::isExcludedFromAny('webp', $exclusionLinks)) {
                        $webp = '/wp:0';
                    }

                    $slashAdaptiveExcluded = self::isExcludedFromAny('adaptive', $exclusionLinks);
                    $slashWidth = ($preferredSrc !== '' && !$dataSrcIsSlot && !$slashAdaptiveExcluded)
                        ? self::resolvedSlotWidth(isset($original_img_tag['original_tags']['width']) ? (int) $original_img_tag['original_tags']['width'] : 0, $src)
                        : $this::getCurrentMaxWidth(1, $slashAdaptiveExcluded);
                    $src = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $slashWidth . '/u:' . self::uForCdn($src);
                    $newImageElement .= 'src="' . $src . '" ';
                } else if ($tag == 'data-src' && $dataSrcIsSlot && $preferredSrc) {

                    continue;
                } else if (!is_null($value) && in_array($tag, self::URL_ATTRIBUTES, true)) {
                    $newImageElement .= $tag . '="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '" ';
                } else {
                    $newImageElement .= self::attributeToken($tag, $value) . ' ';
                }
            }
            $newImageElement .= '/>';
            if (!($lazyVerdict instanceof wps_ic_lazy_verdict)) {
                $lazyVerdict = wps_ic_lazy_verdict::forRequest();
            }
            $slashSource = $preferredSrc !== '' ? $preferredSrc : (isset($original_img_tag['original_tags']['src']) ? (string) $original_img_tag['original_tags']['src'] : '');
            $newImageElement = $lazyVerdict->applyLoading($newImageElement, $lazyVerdict->forTag($imageElement, $slashSource, false));
        }

        $slashHeld = [];
        $newImageElement = self::maskValues($newImageElement, $slashHeld);
        $newImageElement = self::maybe_naturalize_single_src($newImageElement);
        $newImageElement = self::naturalize_svg_src($newImageElement);
        $newImageElement = self::activate_lazy_srcset_auto($newImageElement);
        $newImageElement = self::naturalize_srcset_widths($newImageElement);

        $newImageElement = self::auto_sizes_for_lazy_img($newImageElement);
        $newImageElement = self::unmaskValues($newImageElement, $slashHeld);

        if ($this->checkIsSlashed($image[0])) {
            $newImageElement = addslashes($newImageElement);
        }

        return $newImageElement;
    }

    public function checkIsSlashed($string)
    {
        $pattern = "/\\\\[\"'\\\\]/";
        return preg_match($pattern, $string) > 0;
    }

    private static function stripOwnSrcset($markup, $keepLcp)
    {
        $out = preg_replace_callback('/' . self::openTag('source|img') . '/i', function ($m) use ($keepLcp) {
            return self::editMasked($m[0], function ($tag) use ($keepLcp) {
                if (!preg_match('/\ssrc=/i', $tag) || ($keepLcp && strpos($tag, 'wpc-lcp-optimized') !== false)) {
                    return $tag;
                }
                $stripped = preg_replace('/\s+srcset="[^"]*"/i', '', $tag, 1);
                return is_string($stripped) ? $stripped : $tag;
            });
        }, $markup);
        return is_string($out) ? $out : $markup;
    }

    public function replaceSourceTags($html)
    {

        if (self::$isMobile) {

            $html[0] = self::stripOwnSrcset($html[0], !empty(self::$settings['optimize-lcp']));
        }

        $html = preg_replace_callback('/(?:https?:\/\/|\/)[^\s]+\.(' . (function_exists('wpc_image_extension_pattern') ? wpc_image_extension_pattern('jpg|jpeg|png|gif|svg|webp') : 'jpg|jpeg|png|gif|svg|webp') . ')/i', [__CLASS__, 'replaceSourceSrcset'], $html);
        return $html[0];
    }

    public function replaceSourceSrcset($html)
    {
        if (function_exists('wpc_image_extra_source') && wpc_image_extra_source($html[0])) {
            return str_replace($html[0], self::extra_image_url($html[0]), $html[0]);
        }

        $url = $html[0];

        if (empty($url)) return $html[0];

        if (strpos($url, 'data:image') !== false || strpos($url, 'blank') !== false || strpos($url, 'gform_ajax_spinner') !== false || strpos($url, 'spinner.svg') !== false) {
            return $html[0];
        }

        if (strpos($url, self::$zoneName) !== false) {

            return $url;
        }

        if ($this->defaultExcluded($url)) {
            return $url;
        }

        if (!self::isImage($url)) {
            return $url;
        }

        if (self::isExcluded($url)) {
            return $url;
        }

        if (self::isExcludedFrom('cdn', $url)) {
            return $url;
        }

        $webp = '/wp:' . self::$webp;
        if (self::isExcludedFrom('webp', $url)) {
            $webp = '';
        }

        $newUrl = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $this::getCurrentMaxWidth(1, self::isExcludedFrom('adaptive', $url)) . '/u:' . self::uForCdn($url);
        return $newUrl;
    }

    public static function widest_srcset_candidate_of_file($srcset, $src)
    {
        $parts = function ($url) {
            $path = (string) preg_replace('/[?#].*$/', '', html_entity_decode((string) $url, ENT_QUOTES));
            $host = preg_match('#^(?:https?:)?//([^/]+)#i', $path, $hm) ? (string) preg_replace('/^www\./', '', strtolower($hm[1])) : '';
            $path = (string) preg_replace('#^(?:https?:)?//[^/]+#i', '', $path);
            $ext = preg_match('/\.([a-z0-9]+)$/i', $path, $em) ? strtolower($em[1]) : '';
            return [$host, $ext, strtolower((string) preg_replace('/(?:-\d+x\d+|-\d+w|-scaled)?\.[a-z0-9]+$/i', '', $path))];
        };
        list($wantHost, $wantExt, $want) = $parts($src);
        if ($want === '' || (string) $srcset === '') {
            return null;
        }
        $widest = null;
        foreach (wpc_srcset_candidates((string) $srcset) as $cand) {
            if (!preg_match('/^(\d+)w$/', (string) $cand[1], $dm)) {
                continue;
            }
            list($host, $ext, $stem) = $parts($cand[0]);
            if ($stem !== $want || $ext !== $wantExt || ($host !== '' && $wantHost !== '' && $host !== $wantHost)) {
                continue;
            }
            if ($widest === null || (int) $dm[1] > $widest['width']) {
                $widest = ['url' => (string) $cand[0], 'width' => (int) $dm[1]];
            }
        }
        return $widest;
    }

    public static function wpc_srcset_smallest_url($srcset)
    {
        $best = '';
        $bestScore = PHP_INT_MAX;
        foreach (wpc_srcset_candidates($srcset) as $cand) {
            $url = $cand[0];
            $desc = $cand[1] !== '' ? $cand[1] : '1x';
            $score = 1000000;
            if (preg_match('/^([0-9.]+)x$/', $desc, $dm)) {
                $score = (int) round((float) $dm[1] * 1000);
            } elseif (preg_match('/^(\d+)w$/', $desc, $dm)) {
                $score = (int) $dm[1];
            }
            if ($score < $bestScore) {
                $bestScore = $score;
                $best = $url;
            }
        }
        return $best;
    }

    public static function wpc_srcset_fit_url($srcset, $width)
    {
        $fit = '';
        $fitW = PHP_INT_MAX;
        $largest = '';
        $largestW = 0;
        foreach (wpc_srcset_candidates($srcset) as $cand) {
            if (!preg_match('/^(\d+)w$/', $cand[1], $dm)) {
                continue;
            }
            $url = $cand[0];
            $candW = (int) $dm[1];
            if ($candW > $largestW) {
                $largestW = $candW;
                $largest = $url;
            }
            if ($width > 0 && $candW >= $width && $candW < $fitW) {
                $fitW = $candW;
                $fit = $url;
            }
        }
        if ($fit !== '') {
            return $fit;
        }
        return $largest !== '' ? $largest : self::wpc_srcset_smallest_url($srcset);
    }

    public static function wpc_repoint_img_to_local_host($tag)
    {
        try {
            if (!is_string($tag) || $tag === '' || !defined('ABSPATH') || !defined('WP_CONTENT_DIR')
                || !apply_filters('wpc_img_host_twin', true)) {
                return $tag;
            }
            $siteHost = strtolower((string) parse_url((string) self::$siteUrl, PHP_URL_HOST));
            if ($siteHost === '') {
                return $tag;
            }
            $zone = strtolower((string) self::$zoneName);
            static $seen = [];
            static $n = 0;
            $out = preg_replace_callback('#(?:https?:)?//([a-z0-9.\-]+)(?::\d+)?(/wp-(?:content|includes)/[^\s"\'<>,)]+)#i', function ($m) use ($siteHost, $zone, &$seen, &$n) {
                $host = strtolower($m[1]);
                if ($host === $siteHost || ($zone !== '' && $host === $zone) || strpos($host, 'zapwp') !== false || strpos($host, 'b-cdn.net') !== false) {
                    return $m[0];
                }
                $path = (string) strtok($m[2], '?#');
                if ($path === '' || strpos($path, '..') !== false || !preg_match('/\.(?:png|jpe?g|gif|webp|avif|svg)$/i', $path)) {
                    return $m[0];
                }
                $k = $host . $path;
                if (!array_key_exists($k, $seen)) {
                    if ($n >= 64) {
                        return $m[0];
                    }
                    $n++;
                    $disk = (strpos($path, '/wp-content/') === 0)
                        ? rtrim(WP_CONTENT_DIR, '/') . substr($path, 11)
                        : rtrim(ABSPATH, '/') . $path;
                    $seen[$k] = @is_file($disk);
                }
                if (empty($seen[$k])) {
                    return $m[0];
                }
                return 'https://' . $siteHost . $m[2];
            }, $tag);
            return is_string($out) ? $out : $tag;
        } catch (\Throwable $e) {
            return $tag;
        }
    }

    public static function wpc_image_stem($s)
    {
        $s = strtolower((string) $s);
        if (strpos($s, '/') !== false || strpos($s, '.') !== false) {
            $s = (string) basename((string) strtok($s, '?#'));
            $s = (string) preg_replace('/\.[a-z0-9]{2,5}$/', '', $s);
        }
        if (wps_ic_atf_observation::stemJoinOn()) {
            return wps_ic_atf_observation::joinStem($s);
        }
        return (string) preg_replace('/(-\d+x\d+|-\d{2,5}w|-scaled|@\dx)+$/', '', $s);
    }

    public static function wpc_measured_image_data()
    {
        static $m = null;
        if ($m !== null) {
            return $m;
        }
        $m = ['lcp' => []];
        try {
            if (!apply_filters('wpc_measured_dims', true)) {
                return $m;
            }

            foreach (['mobile', 'desktop'] as $dev) {
                $lcpElement = wps_ic_atf_observation::lcpElement($dev, true);
                if (isset($lcpElement['type']) && $lcpElement['type'] === 'img' && !empty($lcpElement['stem'])) {
                    $st = self::wpc_image_stem((string) $lcpElement['stem']);
                    if ($st !== '' && strlen($st) <= 120) {
                        $m['lcp'][$st] = 1;
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        return $m;
    }

    public static function wpc_is_measured_lcp_match($src)
    {
        $m = self::wpc_measured_image_data();
        if (empty($m['lcp']) || !is_string($src) || $src === '' || stripos($src, 'data:') === 0) {
            return false;
        }
        return isset($m['lcp'][self::wpc_image_stem($src)]);
    }

    public static function wpc_backfill_img_dimensions($tags)
    {
        try {
            if (!is_array($tags) || !apply_filters('wpc_backfill_img_dimensions', true) || !class_exists('wps_ic_image_sizing')) {
                return $tags;
            }
            if (!empty($tags['width']) || !empty($tags['height']) || empty($tags['src'])) {
                return $tags;
            }
            $dims = wps_ic_image_sizing::fileDims((string) $tags['src'], isset($tags['class']) ? (string) $tags['class'] : '',
                !empty($tags['srcset']) || !empty($tags['data-srcset']), isset($tags['style']) ? (string) $tags['style'] : '');
            if ($dims === null || $dims['w'] < 6 || $dims['h'] < 6) {
                return $tags;
            }
            $tags['width'] = (string) (int) round($dims['w']);
            $tags['height'] = (string) (int) round($dims['h']);
            $tags[$dims['source'] === 'observed' ? 'data-wpc-md' : 'data-wpc-bf'] = '1';
            return $tags;
        } catch (\Throwable $e) {
            return $tags;
        }
    }
    public function replaceImageTagsDo($image, $isAmp, $pictureWebpEnabled, $deviceHiddenImages, $lazyVerdict = null, $readOnly = false)
    {
        $excluded = self::isExcludedImageTag($image[0], $readOnly);
        if ($excluded && !$readOnly) {
            return $image[0];
        }
        $extraImage = self::extra_image_tag($image[0], $hasExtra);
        if ($hasExtra) {
            return $extraImage;
        }

        if (!($lazyVerdict instanceof wps_ic_lazy_verdict)) {
            $lazyVerdict = wps_ic_lazy_verdict::forRequest();
        }
        if ($lazyVerdict->planKeepsLoading($image[0])) { return $image[0]; }

        if (isset($image[0]) && strpos($image[0], 'data-wpc-nd') !== false) {
            return $image[0];
        }

        if (isset($image[0]) && wps_ic_lazy_verdict::alreadyBuilt($image[0])) {
            return $image[0];
        }

        $lazyEnabled = self::$lazyEnabled;
        $adaptiveEnabled = self::$adaptiveEnabled;
        $bufferTag = $image[0];

        $image[0] = self::editMasked($image[0], function ($maskedTag) {
            if (preg_match('/<img[^>]+src="([^"]+)"[^>]*>/i', $maskedTag, $matches)) {
                $url = $matches[1];

                if (strpos($url, '/') === 0) {
                    $absolute_url = site_url($url);

                    $image_path = ABSPATH . $url;

                    if (file_exists($image_path)) {
                        $maskedTag = preg_replace('/src="' . preg_quote($url, '/') . '"/', 'src="' . $absolute_url . '"', $maskedTag);

                        if (preg_match('/srcset="[^"]*?' . preg_quote($url, '/') . '/', $maskedTag) && !preg_match('/srcset="[^"]*?https?:\/\/[^"]*?' . preg_quote($url, '/') . '/', $maskedTag)) {
                            $maskedTag = preg_replace('/srcset="([^"]*?)' . preg_quote($url, '/') . '/', 'srcset="$1' . $absolute_url, $maskedTag);
                        }

                    }
                }
            }
            return $maskedTag;
        });

        if (strpos($_SERVER['REQUEST_URI'], 'embed') !== false) {
            return $image[0];
        }

        if (!empty($_GET['dbgAjax']) && function_exists('current_user_can') && current_user_can('manage_options')) {

            return print_r([$_SERVER, wp_doing_ajax(), self::$isAjax, $image[0]], true);
        }

        if (strpos($image[0], 'attachment-woocommerce') !== false) {

        }

        if (self::$isAjax) {
            $AjaxImage = $this->ajaxImage($image[0]);
            return $AjaxImage;
        }

        if (strpos($_SERVER['REQUEST_URI'], 'pjax=') !== false) {
            $adaptiveEnabled = '0';
        }

        $pageTag = $image[0];

        if (wps_ic_lazy_verdict::isPlaceholderTag($image[0]) || wps_ic_lazy_verdict::namesNoImage($image[0])) {
            return $image[0];
        }

        $hiddenReason = $lazyVerdict->hiddenReason($image[0], $deviceHiddenImages);
        $isHiddenOrBelowFold = $hiddenReason !== '';

        if (!$isHiddenOrBelowFold) {
            self::$lazyLoadedImages++;
        }

        $leadingCount = $lazyVerdict->leadingCountAfterNegotiated(self::$lazyLoadSkipFirstImages);

        $skipLazy = false;
        $isLogo = false;
        $isSlider = false;

        if (!strpos($image[0], self::$zoneName)) {

            if ($this->defaultExcluded($image[0])) {
                return $image[0];
            }

            if (!self::isImage($image[0])) {
                return $image[0];
            }

            $image[0] = self::editMasked($image[0], [__CLASS__, 'wpc_repoint_img_to_local_host']);
            if ((self::$externalUrlEnabled == 'false' || self::$externalUrlEnabled == '0') && !self::imageUrlMatchingSiteUrl($image[0])) {
                return $image[0];
            }

        } else {

            if (strpos($image[0], 'm:') !== false) {
                return $image[0];
            }
        }

        if (strpos($image[0], 'cookie') !== false) {
            $image[0] = stripslashes($image[0]);
            return $image[0];
        }

        $removedSrcsetValue = '';
        $removeSrcsetOn = !empty(self::$settings['remove-srcset']) && self::$settings['remove-srcset'] == '1';
        $sizingOn = !$readOnly && !$isAmp && !$removeSrcsetOn
            && function_exists('wpc_policy_cohort') && wpc_policy_cohort('sizing_v1') === 1
            && strtolower(self::attributeText(self::tagAttribute($pageTag, 'fetchpriority')['raw'] ?? '', ENT_QUOTES)) !== 'high';
        $image[0] = self::editMasked($image[0], function ($maskedTag) use ($removeSrcsetOn, &$removedSrcsetValue) {
            $maskedTag = preg_replace('/\bfetchpriority=(?:"[^"]*"|\'[^\']*\')\s*/si', '', $maskedTag);

            $maskedTag = preg_replace('/\bdecoding="[^"]*"\s*/si', '', $maskedTag);

            if ($removeSrcsetOn) {
                if (preg_match('/(?<![\w-])srcset="([^"]*)"/i', $maskedTag, $removedSrcset)) {
                    $removedSrcsetValue = $removedSrcset[1];
                }
                $maskedTag = preg_replace('/(?<![\w-])srcset="[^"]*"\s*/si', '', $maskedTag);
                $maskedTag = preg_replace('/(?<![\w-])sizes="[^"]*"\s*/si', '', $maskedTag);
            }
            return $maskedTag;
        });

        $original_img_tag = [];
        $sizedTag = $sizingOn ? self::rightSizeImage($image[0]) : $image[0];
        $original_img_tag['right_sized'] = $sizedTag !== $image[0];
        if ($original_img_tag['right_sized']) {
            $adaptiveEnabled = '0';
        }
        $original_img_tag['original_tags'] = $this->getAllTags($sizedTag, []);
        $pageAttributes = $original_img_tag['original_tags'];
        $pageHasTranslation = strpos($image[0], 'trp-gettext') !== false;

        $pageDataSrc = self::pageDataSrcAttribute($image[0]);
        $pageDataSrcUrl = '';
        if ($pageDataSrc !== '') {
            $pageDataSrcUrl = (string) $original_img_tag['original_tags']['data-src'];
            unset($original_img_tag['original_tags']['data-src']);
        }
        if (!wps_ic_lazy_verdict::isImageAddress($original_img_tag['original_tags']['src'] ?? '')) {
            $imgWidth = (string) ($original_img_tag['original_tags']['width'] ?? '');
            $srcsetSrc = !empty($original_img_tag['original_tags']['srcset'])
                ? self::wpc_srcset_smallest_url((string) $original_img_tag['original_tags']['srcset'])
                : self::wpc_srcset_fit_url($removedSrcsetValue, ctype_digit($imgWidth) ? (int) $imgWidth : 0);
            if ($srcsetSrc !== '') {
                $original_img_tag['original_tags']['src'] = $srcsetSrc;
            }
        }

        if (!empty($original_img_tag['original_tags']['src'])) {

            if (strpos($original_img_tag['original_tags']['src'], ' ') !== false || strpos($original_img_tag['original_tags']['src'], '%20') !== false) {
                return $image[0];
            }
        }

        $image_source = '';
        if (wps_ic_lazy_verdict::isImageAddress($original_img_tag['original_tags']['src'] ?? '')) {
            $image_source = $original_img_tag['original_tags']['src'];
        } else {
            if (!empty($original_img_tag['original_tags']['data-src'])) {
                $image_source = $original_img_tag['original_tags']['data-src'];
            } elseif (!empty($original_img_tag['original_tags']['data-cp-src'])) {
                $image_source = $original_img_tag['original_tags']['data-cp-src'];
            } elseif (!empty($original_img_tag['original_tags']['data-oi'])) {

                $image_source = $original_img_tag['original_tags']['data-oi'];
            }
        }

        if (wps_ic_lazy_verdict::isImageAddress($original_img_tag['original_tags']['data-src'] ?? '')) {
            $image_source = $original_img_tag['original_tags']['data-src'];
        }

        if (!empty($original_img_tag['original_tags']['data-mk-image-src-set'])) {
            $jsonString = htmlspecialchars_decode($original_img_tag['original_tags']['data-mk-image-src-set']);
            $decodedArray = json_decode($jsonString, true);
            if (!empty($decodedArray['default'])) {
                $image_source = $decodedArray['default'];
            }
        }

        if (!wps_ic_lazy_verdict::isImageAddress($image_source)) {
            return $pageTag;
        }

        $exclusionLinks = [$image_source, $pageDataSrcUrl];
        if (self::isExcludedFromAny('cdn', $exclusionLinks)) {
            return $image[0];
        }

        if (!empty($original_img_tag['original_tags']['data-interchange'])) {

            return $image[0];
        }

        $original_img_tag['original_src'] = $image_source;
        $original_img_tag['original_srcset'] = !empty($original_img_tag['original_tags']['srcset'])
            ? $original_img_tag['original_tags']['srcset'] : '';

        if ($pageDataSrc !== '') {
            $image_source = self::resizeSourceFor($image_source, $pageDataSrcUrl);
        }

        $originalSizeTags = false;
        if (!empty($original_img_tag['original_tags']['width'])) {
            $size = [];
            $size[0] = $original_img_tag['original_tags']['width'];
            $size[1] = $original_img_tag['original_tags']['height'];
            $originalSizeTags = true;
        } else {
            $size = self::get_image_size($image_source);
        }

        $source_svg = 'data:image/svg+xml;base64,' . base64_encode(((int) $size[0] > 0 && (int) $size[1] > 0)
            ? '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size[0] . '" height="' . $size[1] . '"><path d="M2 2h' . $size[0] . 'v' . $size[1] . 'H2z" fill="#fff" opacity="0"/></svg>'
            : '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $image_source = $this->specialChars($image_source);
        $adaptiveExcluded = self::isExcludedFromAny('adaptive', [$original_img_tag['original_src'], $pageDataSrcUrl, $image_source]);

        if ($isAmp) {
            $source_svg = $image_source;
            $lazyEnabled = '0';
            $adaptiveEnabled = '0';
        }

        if (isset($_GET['preload']) && !empty($_GET['preload'])) {
            $source_svg = $image_source;
            $lazyEnabled = '0';
            $adaptiveEnabled = '0';
        }

        if (!empty($_GET['rl_gallery_no'])) {

            $source_svg = $image_source;
            $lazyEnabled = '0';
            $adaptiveEnabled = '0';
        }

        if (empty($original_img_tag['original_tags']['class']) || !isset($original_img_tag['original_tags']['class'])) {
            $original_img_tag['original_tags']['class'] = '';
        }

        if (empty($original_img_tag['class']) || !isset($original_img_tag['class'])) {
            $original_img_tag['class'] = '';
        }

        if (!empty($original_img_tag['class']) && strpos($original_img_tag['class'], 'kb-img') !== false) {
            $original_img_tag['class'] = '';
        }

        $lowerClass = strtolower($original_img_tag['original_tags']['class']);

        $isFragileSliderClass = (bool) preg_match('/(?:^|[^a-z0-9])rs[-_]|revslider|rev_slider|lgx_app|dynamic-image|breakdance/', $lowerClass);
        $isSlideClass = strpos($lowerClass, 'slide') !== false || strpos($lowerClass, 'swiper') !== false;
        if ($isFragileSliderClass || ($isSlideClass && !apply_filters('wpc_park_slider_imgs', true))) {
            $source_svg = $image_source;
            $isSlider = true;
        }

        $lowerImageUrl = $imageUrl = strtolower($image_source);

        if (strpos($lowerImageUrl, 'logo') !== false || (!empty($original_img_tag['class']) && strpos($lowerClass, 'logo')) !== false) {
            if (strpos($lowerImageUrl, 'wordpress') === false) {
                $isLogo = true;
            }
        }

        if (!empty($original_img_tag['sizes'])) {
            $original_img_tag['additional_tags']['sizes'] = $original_img_tag['sizes'];
        }

        $webp = '/wp:' . self::$webp;
        $webpExcluded = self::$excludes_class->isWebpExcluded($image_source, $original_img_tag['original_tags']['class']);
        foreach ([$original_img_tag['original_src'], $pageDataSrcUrl] as $webpExclusionLink) {
            if (!$webpExcluded && (string) $webpExclusionLink !== '') {
                $webpExcluded = self::$excludes_class->isWebpExcluded($webpExclusionLink, $original_img_tag['original_tags']['class']);
            }
        }
        if ($webpExcluded) {
            $webp = '/wp:0';
            $original_img_tag['original_tags']['class'] .= ' wpc-excluded-webp';
            $original_img_tag['additional_tags']['wpc-data'] = 'excluded-webp ';
        }

        $leadingSlot = !$isHiddenOrBelowFold && self::$lazyLoadedImages <= $leadingCount;
        $lazyVerdictForTag = $lazyVerdict->forTag($pageTag, $image_source, $leadingSlot, $hiddenReason);
        $slotTrimmed = $leadingSlot && $lazyVerdictForTag['why'] === 'fold-below';
        if ($slotTrimmed) {
            $leadingSlot = false;
        }

        $pastLeadingCount = self::$lazyLoadedImages > $leadingCount || $slotTrimmed;
        if ($lazyVerdictForTag['why'] === 'override') {
            $lazyEnabled = '0';
        } elseif (($lazyVerdictForTag['why'] === 'lib-owned' && $lazyVerdictForTag['owner'] === 'library')
            || $lazyVerdictForTag['why'] === 'marker'
            || ($pastLeadingCount && ($lazyVerdictForTag['why'] === 'theme-eager'
                || $lazyVerdictForTag['why'] === 'list'))) {
            $lazyEnabled = '0';
            $adaptiveEnabled = '0';
        }

        $pageDataSrcWidth = 0;
        if ($pageDataSrc !== '') {
            $lazyEnabled = '0';
            $adaptiveEnabled = '0';
            $lazyVerdict->notePageDataSrcKept();

            $pageDataSrcWidth = self::resolvedSlotWidth(
                !empty($original_img_tag['original_tags']['width']) ? (int) $original_img_tag['original_tags']['width'] : 0, $image_source);
        }

        if ($pageDataSrc === '') {
            $original_img_tag['additional_tags']['data-wpc-loaded'] = 'true';
        }

        if (!$isSlider && !empty($lazyEnabled) && $lazyEnabled == '1' && !self::$lazyOverride) {

            if ($isLogo) {

                $logoWidth = $this::getCurrentMaxWidth('logo');

                $original_img_tag['src'] = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $logoWidth . '/u:' . self::uForCdn($image_source);
                $original_img_tag['original_tags']['src'] = $original_img_tag['src'];
                $original_img_tag['additional_tags']['class'] = 'wps-ic-live-cdn wps-ic-logo wpc-excluded-adaptive';
                $original_img_tag['additional_tags']['wpc-data'] = 'excluded-adaptive';
                unset($original_img_tag['additional_tags']['data-wpc-loaded']);
            } else if ($leadingSlot) {

                $original_img_tag['src'] = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $this::getCurrentMaxWidth('logo') . '/u:' . self::uForCdn($image_source);
                $original_img_tag['original_tags']['src'] = $original_img_tag['src'];
                $original_img_tag['additional_tags']['class'] = 'wps-ic-live-cdn wpc-excluded-adaptive wpc-lazy-skipped1';
                $original_img_tag['additional_tags']['wpc-data'] = 'excluded-adaptive';
                unset($original_img_tag['additional_tags']['data-wpc-loaded']);
            } else {
                if ($isHiddenOrBelowFold || self::$lazyLoadedImages > self::$lazyLoadedImagesLimit) {

                    $maxWidth = $this::getCurrentMaxWidth(1, $adaptiveExcluded);
                    $original_img_tag['src'] = $source_svg;
                    $original_img_tag['data-src'] = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $maxWidth . '/u:' . self::uForCdn($image_source);
                    $original_img_tag['additional_tags']['class'] = 'wps-ic-live-cdn wps-ic-lazy-image';
                } else {

                    $original_img_tag['src'] = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $this::getCurrentMaxWidth(1, true) . '/u:' . self::uForCdn($image_source);
                    $original_img_tag['data-src'] = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $this::getCurrentMaxWidth(1, true) . '/u:' . self::uForCdn($image_source);
                    $original_img_tag['additional_tags']['class'] = 'wps-ic-live-cdn wpc-excluded-adaptive wpc-lazy-skipped2';
                    $original_img_tag['additional_tags']['wpc-data'] = 'excluded-adaptive';
                    unset($original_img_tag['additional_tags']['data-wpc-loaded']);
                }

                if (!empty($original_img_tag['original_tags']['data-cp-src'])) {
                    $original_img_tag['original_tags']['data-cp-src'] = $original_img_tag['data-src'];
                }
            }
        } else {

            if (!$isSlider && !empty($adaptiveEnabled) && $adaptiveEnabled == '1') {
                $original_img_tag['src'] = $source_svg;
                $original_img_tag['additional_tags']['class'] = 'wps-ic-cdn';

                if ($isLogo || strpos($lowerImageUrl, 'logo') !== false) {

                    $maxWidth = $this::getCurrentMaxWidth(1, $adaptiveExcluded);
                    $original_img_tag['src'] = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $maxWidth . '/u:' . self::uForCdn($image_source);
                    $original_img_tag['original_tags']['src'] = $original_img_tag['src'];
                } else {
                    $maxWidth = $this::getCurrentMaxWidth(1, $adaptiveExcluded);
                    $original_img_tag['src'] = $source_svg;
                    $original_img_tag['data-src'] = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $maxWidth . '/u:' . self::uForCdn($image_source);

                    if (!empty($original_img_tag['original_tags']['data-cp-src'])) {
                        $original_img_tag['original_tags']['data-cp-src'] = $original_img_tag['data-src'];
                    }
                }
            } else {

                $original_img_tag['additional_tags']['class'] = 'wps-ic-cdn';

                if (strpos($lowerClass, 'lazy') !== false) {
                    if (!empty($original_img_tag['original_tags']['data-src'])) {
                        $maxWidth = $this::getCurrentMaxWidth(1, self::isExcludedFrom('adaptive', $original_img_tag['original_tags']['data-src']));
                        $original_img_tag['data-src'] = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $maxWidth . '/u:' . self::uForCdn($original_img_tag['original_tags']['data-src']);
                    } else {
                        $maxWidth = ($pageDataSrc !== '' && !$adaptiveExcluded) ? $pageDataSrcWidth : $this::getCurrentMaxWidth(1, $adaptiveExcluded);
                        $original_img_tag['data-src'] = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $maxWidth . '/u:' . self::uForCdn($image_source);
                    }

                    $original_img_tag['original_tags']['src'] = $original_img_tag['data-src'];
                    $original_img_tag['original_tags']['data-src'] = $original_img_tag['data-src'];
                    $original_img_tag['src'] = $original_img_tag['data-src'];

                    if (!empty($original_img_tag['original_tags']['data-cp-src'])) {
                        $original_img_tag['original_tags']['data-cp-src'] = $original_img_tag['data-src'];
                    }
                } else {
                    $maxWidth = ($pageDataSrc !== '' && !$adaptiveExcluded) ? $pageDataSrcWidth : $this::getCurrentMaxWidth(1, $adaptiveExcluded);
                    $original_img_tag['src'] = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $maxWidth . '/u:' . self::uForCdn($image_source);

                    if (!empty($original_img_tag['original_tags']['data-cp-src'])) {
                        $original_img_tag['original_tags']['data-cp-src'] = $original_img_tag['src'];
                    }
                }
            }
        }

        $forceEagerLcp = !$isHiddenOrBelowFold && ($lazyVerdictForTag['priority'] !== '' || in_array($lazyVerdictForTag['why'], ['measured-above', 'measured-first-screen'], true));
        $prioritySettingOn = !empty(self::$settings['fetchpriority-high']) && self::$settings['fetchpriority-high'] == '1';
        $heroPriority = $lazyVerdict->heroPriorityOn()
            ? $lazyVerdict->priorityFor($pageTag, $image_source, !$isHiddenOrBelowFold && $lazyVerdict->firstImageOpen(self::$lazyLoadedImages), $lazyVerdictForTag) : null;
        if (!$isHiddenOrBelowFold && ($leadingSlot || $forceEagerLcp)) {
            $skipLazy = true;
            if ($lazyVerdictForTag['why'] === 'measured-first-screen' && isset($original_img_tag['additional_tags']['class'])) {
                $original_img_tag['additional_tags']['class'] = trim(preg_replace('/(?:^|\s)wps-ic-lazy-image(?=\s|$)/', ' ', (string) $original_img_tag['additional_tags']['class']));
            }
            $firstNHigh = $lazyVerdict->highAllowed($pageTag, $image_source, self::$firstNHighGiven);
            $maxWidth = ($pageDataSrc !== '' && !$adaptiveExcluded) ? $pageDataSrcWidth : $this::getCurrentMaxWidth(1, $adaptiveExcluded);
            $original_img_tag['src'] = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $maxWidth . '/u:' . self::uForCdn($image_source);
            $original_img_tag['data-count'] = self::$lazyLoadedImages;

            if (!empty(self::$settings['fetchpriority-high']) && self::$settings['fetchpriority-high'] == '1'
                && ($heroPriority === null || $heroPriority === 'high') && $firstNHigh) {
                $original_img_tag['additional_tags']['fetchpriority'] = 'high';
            }

            if (!empty(self::$settings['optimize-lcp'])) {
                $mode = !empty(self::$zoneName) ? 'cdn' : 'local';
                if ($mode === 'cdn') {

                    $fallbackWidth = self::resolvedSlotWidth(
                        !empty($original_img_tag['original_tags']['width']) ? (int) $original_img_tag['original_tags']['width'] : 0, $image_source);

                    $measuredRungWidths = self::cappedRungTargets($image_source);
                    $original_img_tag['src'] = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $fallbackWidth . '/u:' . self::uForCdn($image_source);
                    $measuredRungSrcset = '';
                    if (!empty($measuredRungWidths) && apply_filters('wpc_lcp_measured_width', true)) {
                        $measuredRungCandidates = [];
                        foreach ($measuredRungWidths as $rungWidth) {
                            $rungWidth = (int) $rungWidth;
                            if ($rungWidth >= 100) {
                                $measuredRungCandidates[$rungWidth] = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $rungWidth
                                    . '/u:' . self::uForCdn($image_source) . ' ' . $rungWidth . 'w';
                            }
                        }
                        ksort($measuredRungCandidates);
                        $measuredRungSrcset = implode(', ', $measuredRungCandidates);
                    }

                    $lcpSourceIsVector = (bool) preg_match('/\.svgz?(?:[?#&]|$)/i', (string) preg_replace('#^.*/(?:u|a):#i', '', (string) $image_source));
                    $pageSrcset = isset($original_img_tag['original_tags']['srcset']) ? (string) $original_img_tag['original_tags']['srcset'] : '';
                    $measuredSlotSizesApplied = false;
                    if (!$lcpSourceIsVector) {
                        $original_img_tag['original_tags']['srcset'] = $measuredRungSrcset !== ''
                            ? $measuredRungSrcset
                            : self::buildLcpSrcset($image_source, !empty($original_img_tag['original_tags']['width']) ? (int) $original_img_tag['original_tags']['width'] : 0);

                        if ($measuredRungSrcset !== '') {
                            $measuredSlotSizes = self::wpc_census_slot_sizes($image_source, '');
                            if (is_string($measuredSlotSizes) && $measuredSlotSizes !== '') {
                                $original_img_tag['original_tags']['sizes'] = $measuredSlotSizes;
                                $measuredSlotSizesApplied = true;
                            }
                        }
                        if (!$measuredSlotSizesApplied) {
                            self::apply_lcp_fallback_sizes($original_img_tag, $pageSrcset, $image_source);
                        }
                    }
                    if (function_exists('wpc_diagnostic_log')) {
                        wpc_diagnostic_log('LCP_BETA', 'cdn-mode img#' . self::$lazyLoadedImages . ' src=' . basename(parse_url($image_source, PHP_URL_PATH) ?: $image_source) . ' fallback-w=' . $fallbackWidth);
                    }
                } else {

                    self::apply_lcp_fallback_sizes($original_img_tag, isset($original_img_tag['original_tags']['srcset']) ? (string) $original_img_tag['original_tags']['srcset'] : '', $image_source);
                    if (function_exists('wpc_diagnostic_log')) {
                        wpc_diagnostic_log('LCP_BETA', 'local-mode img#' . self::$lazyLoadedImages . ' src=' . basename(parse_url($image_source, PHP_URL_PATH) ?: $image_source));
                    }
                }
                $original_img_tag['original_tags']['class'] .= ' wpc-lcp-optimized wpc-lazy-skipped3';

                if (!empty($original_img_tag['original_tags']['loading'])) {
                    $original_img_tag['original_tags']['loading'] = 'eager';
                } else {
                    $original_img_tag['additional_tags']['loading'] = 'eager';
                }

                if (apply_filters('wpc_lcp_fetchpriority', true) && ($heroPriority === null || $heroPriority === 'high') && $firstNHigh) {
                    $original_img_tag['additional_tags']['fetchpriority'] = 'high';
                }
            } else {

                $original_img_tag['original_tags']['class'] .= ' wpc-excluded-adaptive wpc-lazy-skipped3';
                $original_img_tag['additional_tags']['wpc-data'] = 'excluded-adaptive';
            }
            if ($prioritySettingOn && empty($original_img_tag['additional_tags']['fetchpriority'])
                && empty($original_img_tag['original_tags']['fetchpriority']) && $lazyVerdict->lcpCopyLow($pageTag, $image_source)) {
                $original_img_tag['additional_tags']['fetchpriority'] = 'low';
            }
            unset($original_img_tag['additional_tags']['data-wpc-loaded'], $original_img_tag['original_tags']['data-src'], $original_img_tag['data-src']);
            if (isset($original_img_tag['additional_tags']['fetchpriority']) && $original_img_tag['additional_tags']['fetchpriority'] === 'high') {
                self::$firstNHighGiven = true;
            }
        }
        if ($readOnly && !$excluded) {
            $loading = $lazyVerdictForTag['loading'] === 'keep'
                ? ($original_img_tag['original_tags']['loading'] ?? $original_img_tag['additional_tags']['loading'] ?? null) : $lazyVerdictForTag['loading'];
            $priority = $original_img_tag['additional_tags']['fetchpriority'] ?? $original_img_tag['original_tags']['fetchpriority'] ?? null;
            return ['loading' => $loading, 'fetchpriority' => $isHiddenOrBelowFold ? ($heroPriority === 'low' && $prioritySettingOn ? 'low' : null) : $priority];
        }

        if ($isHiddenOrBelowFold) {
            if (!empty($original_img_tag['original_tags']['fetchpriority'])) {
                $original_img_tag['original_tags']['fetchpriority'] = 'low';
            }
            unset($original_img_tag['additional_tags']['fetchpriority']);
            if ($heroPriority === 'low' && $prioritySettingOn) {
                $original_img_tag['additional_tags']['fetchpriority'] = 'low';
            }
            if ($hiddenReason === 'device-hidden') {
                $original_img_tag['additional_tags']['class'] = trim((isset($original_img_tag['additional_tags']['class']) ? $original_img_tag['additional_tags']['class'] : '') . ' wpc-device-hidden');
            }
        }

        if (!$isHiddenOrBelowFold && function_exists('wpc_svg_inline_data') && empty($original_img_tag['data-src']) && $pageDataSrc === '') {
            $loadingAttr = $lazyVerdictForTag['loading'] !== 'keep' ? $lazyVerdictForTag['loading']
                : (!empty($original_img_tag['additional_tags']['loading'])
                    ? $original_img_tag['additional_tags']['loading']
                    : (!empty($original_img_tag['original_tags']['loading']) ? $original_img_tag['original_tags']['loading'] : ''));
            $inlineCandidateSrc = !empty($original_img_tag['original_tags']['src'])
                ? (string) $original_img_tag['original_tags']['src']
                : (!empty($original_img_tag['src']) ? (string) $original_img_tag['src'] : '');
            if ($loadingAttr !== 'lazy' && $inlineCandidateSrc !== '' && strpos($inlineCandidateSrc, 'data:') !== 0) {
                $svgDataUri = wpc_svg_inline_data($inlineCandidateSrc);
                if ($svgDataUri !== '') {
                    $original_img_tag['src'] = $svgDataUri;
                    $original_img_tag['original_tags']['src'] = $svgDataUri;
                    $original_img_tag['original_tags']['srcset'] = '';
                }
            }
        }

        if (empty($originalSizeTags)) {
            if (isset($maxWidth) && $maxWidth > 1 && !empty($original_img_tag['original_tags']['width']) && !empty($original_img_tag['original_tags']['height'])) {
                $originalWidth = $original_img_tag['original_tags']['width'];
                $originalHeight = $original_img_tag['original_tags']['height'];
                $original_img_tag['original_tags']['width'] = $maxWidth;
                $original_img_tag['original_tags']['height'] = round(($originalHeight / $originalWidth) * $maxWidth);
            }
        }

        if (empty($originalSizeTags)) {
            if (empty(self::$settings['add-image-sizes']) || self::$settings['add-image-sizes'] == '0') {
                unset($original_img_tag['original_tags']['width'], $original_img_tag['original_tags']['height']);
            }
        } else {

            $original_img_tag['original_tags']['wpc-size'] = 'preserve';
        }

        if ($adaptiveEnabled == '0') {
            $original_img_tag['original_tags']['class'] .= ' wpc-excluded-adaptive';
            $original_img_tag['additional_tags']['wpc-data'] = 'excluded-adaptive';
        }

        if (self::$perfMattersActive) {
            if (!empty($original_img_tag['data-src'])) {
                $original_img_tag['original_tags']['src'] = $original_img_tag['data-src'];
                $original_img_tag['src'] = $original_img_tag['data-src'];
                unset($original_img_tag['data-src']);
            }
        }

        if (empty($original_img_tag['original_tags']['srcset']) || !isset($original_img_tag['original_tags']['srcset'])) {
            $original_img_tag['original_tags']['srcset'] = '';
        }

	    if (!isset($original_img_tag['original_tags']['data-srcset'])) {
		    $original_img_tag['original_tags']['data-srcset'] = '';
	    }

        $isLcpOptimized = !empty(self::$settings['optimize-lcp'])
            && strpos($original_img_tag['original_tags']['class'], 'wpc-lcp-optimized') !== false;

        if (!$isLcpOptimized && !$adaptiveExcluded && !self::$excludes_class->isAdaptiveExcluded($image_source, $original_img_tag['original_tags']['class'])) {

            $original_img_tag['original_tags']['srcset'] = ($pageDataSrc !== '' && !preg_match('/\.svgz?(?:[?#&]|$)/i', (string) $image_source))
                ? self::buildLcpSrcset($image_source, !empty($original_img_tag['original_tags']['width']) ? (int) $original_img_tag['original_tags']['width'] : 0)
                : $this->rewriteSrcset($original_img_tag, $original_img_tag['original_tags']['srcset']);

            $original_img_tag['original_tags']['data-srcset'] = $this->cdnSrcsetOnly($original_img_tag['original_tags']['data-srcset']);
        } elseif ($isLcpOptimized) {

            $original_img_tag['original_tags']['data-srcset'] = $this->cdnSrcsetOnly($original_img_tag['original_tags']['data-srcset']);
            if (function_exists('wpc_diagnostic_log')) {
                wpc_diagnostic_log('LCP_SRCSET_PRESERVED', 'bypassed rewriteSrcset mobile-bail for ' . basename(parse_url($image_source, PHP_URL_PATH) ?: $image_source));
            }
        } else {

            $original_img_tag['original_tags']['class'] .= ' wpc-excluded-adaptive';
            $original_img_tag['additional_tags']['wpc-data'] = 'excluded-adaptive';
            $original_img_tag['additional_tags']['data-excluded-adaptive'] = 'true';

            $unresizedSource = ($pageDataSrc !== '') ? $this->specialChars($original_img_tag['original_src']) : $image_source;
            $original_img_tag['src'] = $unresizedSource;

            if (($pictureWebpEnabled || self::$pictureAvifEnabled)
                && self::$zoneName !== ''
                && (bool) apply_filters('wpc_excluded_adaptive_nextgen',
                        (bool) (function_exists('get_option') ? get_option('wpc_excluded_adaptive_nextgen', 1) : 1))) {
                $ea_clean = preg_replace('/\?.*$/', '', (string) $unresizedSource);
                $ea_path  = (string) wp_parse_url($ea_clean, PHP_URL_PATH);
                $ea_ohost = (string) wp_parse_url($ea_clean, PHP_URL_HOST);

                $ea_bases = function_exists('wpc_v2_upload_base_paths') ? (array) wpc_v2_upload_base_paths() : ['/wp-content/uploads'];
                $ea_in_base = false;
                foreach ($ea_bases as $ea_bp) {
                    $ea_bp = '/' . trim((string) $ea_bp, '/');
                    if ($ea_path === $ea_bp || strpos($ea_path, $ea_bp . '/') === 0) { $ea_in_base = true; break; }
                }
                $ea_siteHost = (string) wp_parse_url(site_url(), PHP_URL_HOST);
                $ea_host_ok  = ($ea_ohost !== '')
                    && (strcasecmp($ea_ohost, (string) self::$zoneName) === 0
                        || ($ea_siteHost !== '' && strcasecmp($ea_ohost, $ea_siteHost) === 0));
                if ($ea_in_base && $ea_host_ok) {

                    $original_img_tag['src'] = preg_replace('#^https?://[^/]+#', 'https://' . self::$zoneName, $ea_clean);
                }
            }
        }

        $build_image_tag = '<img ';

        unset($original_img_tag['original_tags']['fetchpriority'], $original_img_tag['original_tags']['decoding']);

        unset($original_img_tag['original_tags']['data-bricks-logo']);

        if ((self::$lazyLoadedImages > $leadingCount || $slotTrimmed)
            && !empty(self::$nativeLazyEnabled) && self::$nativeLazyEnabled == '1'
            && $lazyVerdictForTag['loading'] === 'lazy') {
            $build_image_tag .= 'data-count="' . self::$lazyLoadedImages . '" ';
        }

        if (!empty($original_img_tag['original_src'])) {
            $original_img_tag['original_src'] = $this->specialChars($original_img_tag['original_src']);
        }

        if (!empty($original_img_tag['src'])) {
            $original_img_tag['src'] = $this->specialChars($original_img_tag['src']);
        }

        if (!empty($original_img_tag['original_tags']['data-src'])) {
            $original_img_tag['original_tags']['data-src'] = $this->specialChars($original_img_tag['original_tags']['data-src']);
        }

        if (!empty($original_img_tag['data-src'])) {
            $original_img_tag['data-src'] = $this->specialChars($original_img_tag['data-src']);
        }

        if (self::isExcluded($original_img_tag['original_src'], $original_img_tag['original_src'])) {

            if (!empty($original_img_tag['original_src'])) {
                $original_img_tag['src'] = $original_img_tag['original_src'];
            } elseif (!empty($original_img_tag['data-src'])) {
                $original_img_tag['src'] = $original_img_tag['data-src'];
            }
        }

        if ($isLogo || !empty(self::$removeSrcset) && self::$removeSrcset == '1') {

            unset($original_img_tag['original_tags']['srcset'], $original_img_tag['original_tags']['data-srcset'],
                $original_img_tag['original_tags']['sizes'], $original_img_tag['original_tags']['data-sizes']);
        } elseif (!empty($lazyEnabled) && $lazyEnabled == '1' && !$skipLazy) {
            if (!empty($original_img_tag['original_tags']['srcset']) && strpos($original_img_tag['original_tags']['srcset'], 'lazy') === false && strpos($original_img_tag['original_tags']['srcset'], 'placeholder') === false) {
                $build_image_tag .= 'data-srcset="' . $original_img_tag['original_tags']['srcset'] . '" ';
            } else if (!empty($original_img_tag['original_tags']['data-srcset'])) {
                $build_image_tag .= 'data-srcset="' . $original_img_tag['original_tags']['data-srcset'] . '" ';
            }
            unset($original_img_tag['original_tags']['srcset'], $original_img_tag['original_tags']['data-srcset']);
        }

        if (!empty($_GET['remove_srcset'])) {
            unset($original_img_tag['original_tags']['srcset'], $original_img_tag['original_tags']['data-srcset']);
        }

        if (!empty($_GET['test_adaptive'])) {
            if (!empty($adaptiveEnabled) && $adaptiveEnabled == '1') {
                $build_image_tag .= 'data-src="' . $original_img_tag['data-src'] . '" ';
                $original_img_tag['original_tags']['data-src'] = $source_svg;
            }
        }

        if (empty(self::$removeSrcset)) {
            $srcSetTag = 'srcset';

            if ((!empty($adaptiveEnabled) && $adaptiveEnabled == '1') || (!empty($lazyEnabled) && $lazyEnabled == '1')) {
                if (!$skipLazy) {
                    $srcSetTag = 'data-srcset';
                }
            }

            if (!empty($original_img_tag['original_tags']['srcset']) && strpos($original_img_tag['original_tags']['srcset'], 'lazy') === false && strpos($original_img_tag['original_tags']['srcset'], 'placeholder') === false) {
                $build_image_tag .= $srcSetTag . '="' . $original_img_tag['original_tags']['srcset'] . '" ';
            } else if (!empty($original_img_tag['original_tags']['data-srcset'])) {
                $build_image_tag .= $srcSetTag . '="' . $original_img_tag['original_tags']['data-srcset'] . '" ';
            }
        }

        if (empty($original_img_tag['data-src'])) {
            $original_img_tag['data-src'] = '';
        }

        if (strpos(strtolower($original_img_tag['original_tags']['class']), 'rs-lazyload') !== false || strpos(strtolower($original_img_tag['original_tags']['class']), 'rs') !== false || strpos(strtolower($image_source), 'logo') !== false || strpos(strtolower($original_img_tag['class']), 'logo') !== false) {
            $logoSrc = $original_img_tag['original_tags']['src'];

            if (strpos($logoSrc, '//') === 0 && strpos($logoSrc, 'https://') !== 0 && strpos($logoSrc, 'http://') !== 0) {
                $logoSrc = 'https:' . $logoSrc;
            }

            $build_image_tag .= 'src="' . $logoSrc . '" ';
        } else {

            if (!empty($lazyEnabled) && $lazyEnabled == '1') {

                $parkUntilViewport = (!$skipLazy && !$isLogo
                    && (self::$lazyLoadedImages > $leadingCount || $slotTrimmed)
                    && $lazyVerdictForTag['loading'] === 'lazy' && $lazyVerdictForTag['why'] !== 'slide-below' 
                    && strpos((string) $original_img_tag['original_tags']['class'], 'wpc-lcp-optimized') === false
                    && !empty($source_svg) && strpos((string) $source_svg, 'data:image/svg+xml') === 0
                    && empty($original_img_tag['data-src'])
                    && apply_filters('wpc_viewport_true_park', true, $image_source));
                if ($parkUntilViewport) {
                    $build_image_tag .= 'src="' . $source_svg . '" data-src="' . $original_img_tag['src'] . '" ';
                } else {
                    $build_image_tag .= 'src="' . $original_img_tag['src'] . '" ';

                    if (!empty($original_img_tag['data-src'])) {
                        $build_image_tag .= 'data-src="' . $original_img_tag['data-src'] . '" ';
                    }
                }

            } elseif (!empty($adaptiveEnabled) && $adaptiveEnabled == '1') {
                $build_image_tag .= 'src="' . $original_img_tag['src'] . '" ';

                if (!empty($original_img_tag['data-src'])) {
                    $build_image_tag .= 'data-src="' . $original_img_tag['data-src'] . '" ';
                }

            } else {
                if (!empty($original_img_tag['original_tags']['data-src'])) {
                    $build_image_tag .= 'src="' . $original_img_tag['original_tags']['data-src'] . '" ';
                } else {
                    if (!empty($original_img_tag['data-src'])) {
                        $build_image_tag .= 'src="' . $original_img_tag['data-src'] . '" ';
                    } else {
                        $build_image_tag .= 'src="' . $original_img_tag['src'] . '" ';
                    }
                }
            }
        }

        if (!empty($original_img_tag['original_tags'])) {
            foreach ($original_img_tag['original_tags'] as $tag => $value) {
                if (!empty($value)) {
                    if ($tag == 'class' || $tag == 'src' || $tag == 'srcset' || $tag == 'data-src' || $tag == 'data-mk-image-src-set' || $tag == 'data-prehidden' || $tag == 'alt') {

                        continue;
                    } elseif (!empty($value)) {
                        $build_image_tag .= self::copiedAttribute($tag, $value, $pageAttributes, $pageHasTranslation);
                    } else {
                        $build_image_tag .= $tag . ' ';
                    }
                }
            }
        }

        if (strpos($lowerClass, 'slide') !== false || strpos($lowerClass, 'lgx_app') !== false || strpos($lowerClass, 'dynamic-image') !== false || strpos($lowerClass, 'rs') !== false) {
            unset($original_img_tag['additional_tags']['data-wpc-loaded']);
        }

        foreach ($original_img_tag['additional_tags'] as $tag => $value) {
            if ($tag == 'class') {
                $tag = 'class';

                if (strpos($lowerClass, 'rs-lazyload') !== false || strpos($lowerClass, 'rs') !== false || (strpos($lowerClass, 'lazy') !== false && strpos($lowerClass, 'skip-lazy') === false)) {

                    $value = $original_img_tag['original_tags']['class'];
                } else {
                    $value .= ' ' . $original_img_tag['original_tags']['class'];
                }
            }

            if ($tag == 'src' || $tag == 'data-src' || $tag == 'data-mk-image-src-set' || empty($value) || $tag == 'data-prehidden') {
                continue;
            }

            $value = trim($value);
            if (!empty($value)) {
                $build_image_tag .= $tag . '="' . esc_attr($value) . '" ';
            }
        }

        if (empty($original_img_tag['original_tags']['alt'])) {
            $original_img_tag['original_tags']['alt'] = '';
        }

        $build_image_tag .= (!empty($pageAttributes['alt']) && !$pageHasTranslation && $pageAttributes['alt'] === $original_img_tag['original_tags']['alt'])
            ? self::attributeToken('alt', $pageAttributes['alt']) . ' '
            : 'alt="' . esc_attr($original_img_tag['original_tags']['alt']) . '" ';

        if ((strpos($build_image_tag, ' src=') === false || strpos($build_image_tag, 'src=""') !== false)
            && preg_match('/\bwidth="(\d+)"/', $build_image_tag, $widthAttrMatch)
            && preg_match('/\bheight="(\d+)"/', $build_image_tag, $heightAttrMatch)
            && apply_filters('wpc_img_placeholder_reserve', true)) {
            $placeholderSvgUri = 'data:image/svg+xml,%3Csvg%20xmlns=%27http://www.w3.org/2000/svg%27%20width=%27'
                . (int) $widthAttrMatch[1] . '%27%20height=%27' . (int) $heightAttrMatch[1] . '%27/%3E';
            if (strpos($build_image_tag, 'src=""') !== false) {
                $build_image_tag = str_replace('src=""', 'src="' . $placeholderSvgUri . '"', $build_image_tag);
            } else {
                $build_image_tag .= 'src="' . $placeholderSvgUri . '" ';
            }
        }

        $build_image_tag .= '/>';
        $heldValues = [];
        $build_image_tag = self::maskValues($build_image_tag, $heldValues);

        $loadingWriter = $readOnly ? clone $lazyVerdict : $lazyVerdict;
        $build_image_tag = $loadingWriter->applyLoading($build_image_tag, $lazyVerdictForTag);

        $build_image_tag = self::maybe_naturalize_single_src($build_image_tag);
        $build_image_tag = self::naturalize_svg_src($build_image_tag);
        $build_image_tag = self::activate_lazy_srcset_auto($build_image_tag);
        $build_image_tag = self::naturalize_srcset_widths($build_image_tag);

        $build_image_tag = self::auto_sizes_for_lazy_img($build_image_tag);

        static $wpc_nat_upbases = null;
        if ($wpc_nat_upbases === null) {
            $wpc_nat_upbases = function_exists('wpc_v2_upload_base_paths')
                ? array_map(function ($p) { return '/' . trim((string) $p, '/'); }, (array) wpc_v2_upload_base_paths())
                : ['/wp-content/uploads'];
        }
        $wpc_nat_in_base = false;
        foreach ($wpc_nat_upbases as $wpc_nb) {
            if (strpos($build_image_tag, $wpc_nb . '/') !== false) { $wpc_nat_in_base = true; break; }
        }

        $wpc_img_is_lazy = (strpos($build_image_tag, 'data-src=') !== false)
            || (strpos($build_image_tag, 'data-wpc-loaded="true"') !== false)
            || (strpos($build_image_tag, "data-wpc-loaded='true'") !== false);

        $wpc_img_otf_source = ((bool) preg_match('/\.(jpe?g|png)(\?|#|$)/i', (string) $image_source)
                || ((self::wpc_webp_otf_ready() || self::wpc_natural_nw()) && (bool) preg_match('/\.webp(\?|#|$)/i', (string) $image_source)))
            && (bool) apply_filters('wpc_lazy_raster_picture', true);
        $wpc_lazy_blocks_wrap = $wpc_img_is_lazy && !$wpc_img_otf_source;
        $wpc_natural_img_src = (strpos($build_image_tag, '/wp:') === false)
            && (self::$zoneName !== '' && strpos($build_image_tag, 'https://' . self::$zoneName . '/') !== false)
            && $wpc_nat_in_base
            && !$wpc_lazy_blocks_wrap;
        if ($pictureWebpEnabled && !$wpc_lazy_blocks_wrap && !self::wpc_picture_skip_img($pageTag, $readOnly) && !wps_ic_picture_wrap::blocks($bufferTag) && (strpos($build_image_tag, '/wp:1/') !== false || $wpc_natural_img_src)) {
            $lowerSrc = strtolower($image_source);
            $skipFormats = (strpos($lowerSrc, '.svg') !== false
                         || strpos($lowerSrc, '.gif') !== false
                         || strpos($lowerSrc, '.ico') !== false);

            if (!$skipFormats && preg_match('/\.avif(?:[?#&]|$)/i', (string) preg_replace('#^.*/(?:u|a):#', '', $lowerSrc))
                && !self::natural_lane_takes_source('avif')) {
                $skipFormats = true;
            }

            if (!$skipFormats && !empty($original_img_tag['original_tags']['class'])
                && self::wpc_hard_crop_img($image_source, (string) $original_img_tag['original_tags']['class'])) {
                $skipFormats = true;
            }

            $wpc_nw_crop_kept = false;
            if (!$skipFormats && self::wpc_natural_nw() && self::wpc_nw_crop_kept($image_source)) {
                $skipFormats = true;
            }

            $wpc_src_for_host = (string) $image_source;
            if (stripos($wpc_src_for_host, '/u:') !== false
                && preg_match('~/u:(https?://[^"\'\s)]+)~i', $wpc_src_for_host, $wpc_um)) {
                $wpc_src_for_host = $wpc_um[1];
            }
            $wpc_src_host = (string) wp_parse_url(preg_replace('/[?#].*$/', '', $wpc_src_for_host), PHP_URL_HOST);
            $wpc_own_host = (string) wp_parse_url(site_url(), PHP_URL_HOST);
            $wpc_src_is_own = ($wpc_src_host === '')
                || (self::$zoneName !== '' && strcasecmp($wpc_src_host, (string) self::$zoneName) === 0)
                || ($wpc_own_host !== '' && strcasecmp(preg_replace('/^www\./i', '', $wpc_src_host), preg_replace('/^www\./i', '', $wpc_own_host)) === 0);

            if (!$skipFormats) {

                $fallbackTag = preg_replace('#(://[^"\'>\s]*/wp):1/#', '$1:0/', $build_image_tag);

                $sourceSrcset = '';
                if (preg_match('/(data-)?srcset="([^"]*)"/', $build_image_tag, $srcsetMatch)) {
                    $srcsetAttr = $srcsetMatch[1] ? 'data-srcset' : 'srcset';
                    $sourceSrcset = ' ' . $srcsetAttr . '="' . $srcsetMatch[2] . '"';
                }

                if (empty($sourceSrcset)) {
                    $srcAttrName = (strpos($build_image_tag, 'data-src="') !== false) ? 'data-srcset' : 'srcset';
                    if (preg_match('/(data-)?src="([^"]*)"/', $build_image_tag, $srcMatch)) {

                        $singleWebpSrc = $srcMatch[2];
                        if (self::picture_webp_natural_full_ok()
                            && !empty($image_source)
                            && strpos($singleWebpSrc, '/wp:') !== false) {
                            $cleanWebpSingle = preg_replace('/[?#].*$/', '', $image_source);
                            $natWebpSingle   = preg_replace('/\.(jpe?g|png|avif)$/i', '.webp', $cleanWebpSingle);
                            $webpSiteHostS   = rtrim(trailingslashit(site_url()), '/');
                            if (strpos($natWebpSingle, $webpSiteHostS) === 0
                                && !self::twin_rival_owned(str_replace(trailingslashit(site_url()), trailingslashit(ABSPATH), $natWebpSingle), $cleanWebpSingle, 'webp')) {

                                $singleSourceExt = strtolower((string) pathinfo($cleanWebpSingle, PATHINFO_EXTENSION));
                                $singleWebpSrc = 'https://' . self::$zoneName . str_replace($webpSiteHostS, '', $natWebpSingle)
                                    . ($singleSourceExt !== '' && $singleSourceExt !== 'webp' ? self::src_hint_qs($singleSourceExt) : '');
                            }
                        }
                        $sourceSrcset = ' ' . $srcAttrName . '="' . $singleWebpSrc . '"';
                    }
                }

                $sizesFromCensus = false;
                if (!empty($image_source)) {
                    $censusSlotSizes = self::wpc_census_slot_sizes($image_source, $build_image_tag);
                    if ($censusSlotSizes !== '') {
                        $sizesFromCensus = true; 
                        $censusSizesAttr = 'sizes="' . $censusSlotSizes . '"';
                        $sizedTags = ['build_image_tag' => $build_image_tag, 'fallbackTag' => $fallbackTag];
                        foreach ($sizedTags as $tagName => $tagHtml) {
                            $resizedTag = preg_match('/\bsizes\s*=\s*"[^"]*"/i', $tagHtml)
                                ? preg_replace('/\bsizes\s*=\s*"[^"]*"/i', $censusSizesAttr, $tagHtml, 1)
                                : preg_replace('/<img\b/i', '<img ' . $censusSizesAttr . ' ', $tagHtml, 1);
                            if (is_string($resizedTag)) { $sizedTags[$tagName] = $resizedTag; }
                        }
                        $build_image_tag = $sizedTags['build_image_tag'];
                        $fallbackTag     = $sizedTags['fallbackTag'];
                    }
                }

                $sourceSizes = '';
                if (preg_match('/sizes="([^"]*)"/', $build_image_tag, $sizesMatch)) {
                    $sizes_value = $sizesMatch[1];

                    $is_eager_lcp = (stripos($build_image_tag, 'wpc-lcp-optimized') !== false)
                        && (stripos($build_image_tag, 'loading="lazy"') === false);
                    $auto_enabled = (bool) apply_filters('wpc_v2_sizes_auto_prefix', true);
                    if ($auto_enabled && !$is_eager_lcp && !$sizesFromCensus && stripos($sizes_value, 'auto') === false) {
                        $sizes_value = 'auto, ' . $sizes_value;
                    }
                    $sourceSizes = ' sizes="' . $sizes_value . '"';
                }

                $pictureFacts = self::picture_source_facts($image_source, $original_img_tag);
                $avif_attachment_id = $pictureFacts['attachment_id'];
                $avif_meta_nw = $pictureFacts['meta'];
                $avif_native_w = $pictureFacts['native_w'];
                $avif_native_h = $pictureFacts['native_h'];
                $avif_aspect_meta = $pictureFacts['aspect'];
                $avif_src_w_cap = $pictureFacts['src_cap'];
                $avif_nw_cap = $pictureFacts['nw_cap'];
                $avif_nw_aspect = $pictureFacts['nw_aspect'];
                $src_hint_ext = $pictureFacts['hint'];
                $pictureRungs = function ($widths) use ($avif_nw_cap) {
                    return function_exists('wpc_v2_sizing_rung_widths')
                        ? wpc_v2_sizing_rung_widths($widths, $avif_nw_cap) : $widths;
                };
                $pictureFullOn = $avif_nw_cap >= 16 && function_exists('wpc_v2_sizing_rungs_on') && wpc_v2_sizing_rungs_on();
                $pictureFullEntry = function ($format) use ($pictureFacts, $src_hint_ext) {
                    return self::wpc_nw_full_url($pictureFacts['nw_full_src'], $format, $pictureFacts['nw_aspect'])
                        . self::src_hint_qs($src_hint_ext) . ' ' . $pictureFacts['nw_cap'] . 'w';
                };

                $avifSource = '';
                if (self::$pictureAvifEnabled && !empty($image_source)) {
                    $cleanSource = preg_replace('/[?#].*$/', '', $image_source);
                    $avifUrl = preg_replace('/\.(jpe?g|png|webp)$/i', '.avif', $cleanSource);
                    $avifSiteUrl = trailingslashit(site_url());
                    $avifPath = str_replace($avifSiteUrl, trailingslashit(ABSPATH), $avifUrl);
                    $avifTwinOnDisk = wpc_nextgen_variant_exists(str_replace($avifSiteUrl, trailingslashit(ABSPATH), $cleanSource), 'avif');
                    $avif_src_rival = self::twin_rival_owned($avifPath, $cleanSource, 'avif');

                    $avif_src_transcodable = true;
                    if ((bool) apply_filters('wpc_avif_webp_native_floor', true)) {
                        $avif_tc_att = 0;
                        if (!empty($original_img_tag['original_tags']['class'])) {
                            $avif_tc_att = wpc_image_attachment_for($cleanSource, $original_img_tag['original_tags']['class']);
                        }
                        $avif_tc_mime = ($avif_tc_att > 0 && function_exists('get_post_mime_type'))
                            ? (string) get_post_mime_type($avif_tc_att)
                            : '';

                        $avif_from_webp_ok = self::wpc_webp_otf_ready() || self::wpc_natural_nw()
                            || apply_filters('wpc_avif_from_webp', get_option('wpc_avif_from_webp') === '1');
                        if ($avif_tc_mime !== '') {

                            $avif_src_transcodable = in_array($avif_tc_mime, ['image/jpeg', 'image/jpg', 'image/png'], true)
                                || ($avif_from_webp_ok && $avif_tc_mime === 'image/webp');
                        } else {

                            $avif_src_transcodable = (bool) preg_match('/\.(jpe?g|png)$/i', $cleanSource)
                                || ($avif_from_webp_ok && (bool) preg_match('/\.webp$/i', $cleanSource));
                        }
                    }

                    $optimistic_avif = $wpc_src_is_own
                                       && function_exists('wpc_v2_get_lazy_enabled')
                                       && wpc_v2_get_lazy_enabled();

                    $avif_otf_live = $wpc_src_is_own && self::picture_avif_natural_ok();

                    if (!$avif_src_transcodable) {
                        $optimistic_avif = false;
                        $avif_otf_live   = false;
                    }
                    $avif_emit_natural = $wpc_src_is_own && self::picture_avif_emit_natural() && $avif_src_transcodable;

                    $avif_ceiling_on = (self::$pictureAvifEnabled === true) && (self::$zoneName !== '')
                        && !(defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL);

                    if ($avifTwinOnDisk || (($optimistic_avif || $avif_otf_live || $avif_ceiling_on) && $avif_src_transcodable)) {

                        $avifZoneBase = 'https://' . self::$zoneName;
                        $avifSiteHost = rtrim($avifSiteUrl, '/');

                        $avif_original_u_url = '';
                        if ($avif_attachment_id > 0
                            && function_exists('wpc_v2_lazy_cdn_use_original')
                            && wpc_v2_lazy_cdn_use_original($avif_attachment_id)
                            && function_exists('wp_get_original_image_url')
                            && function_exists('wp_get_original_image_path')) {
                            $orig_u = wp_get_original_image_url($avif_attachment_id);
                            $orig_p = wp_get_original_image_path($avif_attachment_id);
                            if ($orig_u && $orig_p && @file_exists($orig_p)) {
                                $avif_original_u_url = $orig_u;
                            }
                        }

                        $avif_land_class = (string) (isset($original_img_tag['original_tags']['class'])
                            ? $original_img_tag['original_tags']['class'] : '');
                        $avif_can_queue = !$readOnly && ($avif_attachment_id > 0)
                            && function_exists('wpc_v2_sized_trigger_queue')
                            && !wpc_avif_ask_class_listed($avif_land_class)
                            && function_exists('wpc_get_theme_content_width') && (int) wpc_get_theme_content_width() > 0
                            && apply_filters('wpc_picture_land_widths', true);
                        $avif_queue_w = function ($w) use ($avif_attachment_id, $avif_can_queue, $avif_native_w) {
                            $w = (int) $w;
                            if (!$avif_can_queue || $w < 200) return;
                            if ($avif_native_w > 0 && $w >= $avif_native_w) return;
                            wpc_v2_sized_trigger_queue($avif_attachment_id, $w, $w);
                        };

                        if (self::wpc_natural_nw() && !$avif_src_rival) {

                            $avif_nw_entries = [];
                            $avif_nw_emitted_widths = [];
                            foreach ($pictureRungs(self::wpc_nw_widths($original_img_tag, $avif_nw_cap)) as $nw_w) {
                                $nw_u = self::wpc_nw_url($cleanSource, $nw_w, 'avif', $avif_nw_aspect);
                                if ($nw_u === null) { $wpc_nw_crop_kept = true; break; }
                                $avif_nw_entries[] = $nw_u . self::src_hint_qs($src_hint_ext) . ' ' . $nw_w . 'w';
                                $avif_queue_w($nw_w);
                                $avif_nw_emitted_widths[(int) $nw_w] = 1;
                            }

                            foreach ($pictureRungs(self::wpc_census_rung_targets($cleanSource)) as $avif_census_w) {
                                $avif_census_w = (int) $avif_census_w;
                                if ($avif_census_w < 48 || isset($avif_nw_emitted_widths[$avif_census_w])) { continue; }
                                if ($avif_nw_cap > 0 && $avif_census_w > $avif_nw_cap) { continue; }
                                $nw_u = self::wpc_nw_url($cleanSource, $avif_census_w, 'avif', $avif_nw_aspect);
                                if ($nw_u === null) { $wpc_nw_crop_kept = true; break; }
                                $avif_nw_entries[] = $nw_u . self::src_hint_qs($src_hint_ext) . ' ' . $avif_census_w . 'w';
                                $avif_queue_w($avif_census_w);
                                $avif_nw_emitted_widths[$avif_census_w] = 1;
                            }

                            if ($avif_nw_cap > 0 && !self::wpc_census_rung_targets($cleanSource)) {
                                foreach ($pictureRungs(self::wpc_nw_default_rungs()) as $avif_default_rung_w) {
                                    $avif_default_rung_w = (int) $avif_default_rung_w;
                                    if ($avif_default_rung_w < 48 || isset($avif_nw_emitted_widths[$avif_default_rung_w])) { continue; }
                                    if ($avif_nw_cap > 0 && $avif_default_rung_w > $avif_nw_cap) { continue; }
                                    $nw_u = self::wpc_nw_url($cleanSource, $avif_default_rung_w, 'avif', $avif_nw_aspect);
                                    if ($nw_u === null) { $wpc_nw_crop_kept = true; break; }
                                    $avif_nw_entries[] = $nw_u . self::src_hint_qs($src_hint_ext) . ' ' . $avif_default_rung_w . 'w';
                                    $avif_queue_w($avif_default_rung_w);
                                    $avif_nw_emitted_widths[$avif_default_rung_w] = 1;
                                }
                            }
                            if (!$readOnly) {
                                self::wpc_nw_note_printed(isset($avif_attachment_id) ? (int) $avif_attachment_id : 0, array_keys($avif_nw_emitted_widths));
                            }
                            if (empty($avif_nw_entries) && self::wpc_nw_crop_kept($cleanSource, $avif_nw_aspect)) { $wpc_nw_crop_kept = true; }
                            if ($pictureFullOn && !$wpc_nw_crop_kept) {
                                $avif_nw_entries[] = $pictureFullEntry('avif');
                            }
                            if (empty($avif_nw_entries) && !$wpc_nw_crop_kept && self::wpc_is_attachment_recorded($cleanSource)) {

                                $avif_full_nw = self::wpc_natural_full_url($cleanSource, 'avif');
                                if ($avif_full_nw !== '') $avif_nw_entries[] = $avif_full_nw . self::src_hint_qs($src_hint_ext);
                            }
                            if (!empty($avif_nw_entries)) {
                                $avifSource = '<source ' . self::picture_source_srcset_attr($build_image_tag) . '="' . implode(', ', $avif_nw_entries) . '"' . self::picture_source_sizes($sourceSizes, implode(', ', $avif_nw_entries), $image_source, $original_img_tag['original_tags']['class'] ?? '', $original_img_tag['original_srcset'] ?? ($original_img_tag['original_tags']['srcset'] ?? '')) . ' type="image/avif">';
                            }
                        } elseif (!empty($original_img_tag['original_srcset'])) {
                            $avifEntries = [];
                            $srcsetParts = wpc_srcset_entries($original_img_tag['original_srcset']);

                            foreach ($srcsetParts as $part) {
                                if (preg_match('/^(\S+)\s+(.+)$/', $part, $m)) {
                                    $srcUrl = preg_replace('/[?#].*$/', '', $m[1]);
                                    $descriptor = $m[2];
                                    $avifSrcUrl = preg_replace('/\.(jpe?g|png|webp)$/i', '.avif', $srcUrl);
                                    $avifSizePath = str_replace($avifSiteUrl, trailingslashit(ABSPATH), $avifSrcUrl);
                                    $avifSizeOnDisk = wpc_nextgen_variant_exists(str_replace($avifSiteUrl, trailingslashit(ABSPATH), $srcUrl), 'avif');

                                    if ($avifSizeOnDisk
                                        && !self::picture_variant_dims_ok($avifSizePath, $avif_native_w, $avif_native_h)) {
                                        continue;
                                    }

                                    if ($avifSizeOnDisk) {

                                        $is_width_desc = (bool) preg_match('/^(\d+)w$/', trim((string) $descriptor), $avif_dm);
                                        $desc_w_of     = $is_width_desc ? (int) $avif_dm[1] : 0;

                                        $avif_entry_basename   = basename($srcUrl);
                                        $is_registered_subsize = false;
                                        if (is_array($avif_meta_nw) && !empty($avif_meta_nw['sizes'])) {
                                            foreach ($avif_meta_nw['sizes'] as $avif_sz) {
                                                if (!empty($avif_sz['file']) && basename((string) $avif_sz['file']) === $avif_entry_basename) {
                                                    $is_registered_subsize = true;
                                                    break;
                                                }
                                            }
                                        }
                                        if ($avif_native_w > 0 && $is_width_desc && !$is_registered_subsize
                                            && $desc_w_of > 0 && $desc_w_of < $avif_native_w) {
                                            $avif_sized_suffix = function_exists('wpc_v2_adaptive_variant_suffix')
                                                ? wpc_v2_adaptive_variant_suffix($desc_w_of, $avif_aspect_meta)
                                                : '';

                                            $avif_sized_wxh = (bool) preg_match('/-(?:\d+x\d+|\d+w)$/', $avif_sized_suffix);
                                            if (($avif_emit_natural || $avif_otf_live) && $avif_sized_wxh) {

                                                $avif_base_no_ext = preg_replace('/-scaled$/', '', preg_replace('/\.avif$/i', '', $avifSrcUrl));
                                                $avif_sized_url   = $avif_base_no_ext . $avif_sized_suffix . '.avif';

                                                list($avif_sized_url, ) = self::recoverAdaptiveVariant($avif_sized_url, $avif_base_no_ext, $desc_w_of, 'avif');
                                                if (self::twin_rival_owned(str_replace($avifSiteUrl, trailingslashit(ABSPATH), $avif_sized_url), $srcUrl, 'avif')) {
                                                    continue;
                                                }
                                                $avifEntries[]    = $avifZoneBase . str_replace($avifSiteHost, '', $avif_sized_url) . ' ' . $descriptor;
                                                $avif_queue_w($desc_w_of);
                                            } else {

                                                continue;
                                            }
                                        } else {

                                            if ($avifSizeOnDisk
                                                && !self::picture_variant_dims_ok($avifSizePath, $avif_native_w, $avif_native_h)) {
                                                continue;
                                            }
                                            $pathPart = str_replace($avifSiteHost, '', $avifSrcUrl);
                                            $avifEntries[] = $avifZoneBase . $pathPart . ' ' . $descriptor;
                                        }
                                    } elseif ($optimistic_avif || $avif_otf_live || $avif_emit_natural) {

                                        $width = (int) preg_replace('/[^\d]/', '', (string) $descriptor);
                                        if ($width <= 0) $width = 1;
                                        $u_src = $avif_original_u_url !== '' ? $avif_original_u_url : $srcUrl;
                                        $u_src_via_cdn = preg_replace('#^https?://[^/]+#', 'https://' . self::$zoneName, $u_src);

                                        $main_is_wxh       = (bool) preg_match('/-\d+x\d+\.avif$/i', $avifSrcUrl);
                                        $main_is_nw        = (bool) preg_match('/-\d+w\.avif$/i', $avifSrcUrl);
                                        $main_is_bare_full = !$main_is_wxh && !$main_is_nw;
                                        $main_emit_natural = !self::twin_rival_owned($avifSizePath, $srcUrl, 'avif')
                                            && (($main_is_wxh && $avif_emit_natural)
                                                || ($main_is_bare_full && self::picture_avif_natural_full_ok()));
                                        if ($main_emit_natural) {

                                            $avifEntries[] = $avifZoneBase . str_replace($avifSiteHost, '', $avifSrcUrl) . self::src_hint_qs($src_hint_ext) . ' ' . $descriptor;
                                        } else {

                                            $avifEntries[] = $avifZoneBase . '/q:i/r:0/wp:2/w:' . $width . '/u:' . self::uForCdn($u_src_via_cdn) . ' ' . $descriptor;
                                        }
                                    }
                                }
                            }

                            $final_srcset_avif = isset($original_img_tag['original_tags']['srcset'])
                                ? (string) $original_img_tag['original_tags']['srcset']
                                : '';

                            $avif_has_census_rungs = !empty(self::wpc_census_rung_targets($cleanSource));
                            if ($final_srcset_avif !== '' || $avif_has_census_rungs) {
                                $existing_widths_in_avif = [];
                                foreach ($avifEntries as $existing_entry) {
                                    if (preg_match('/\s(\d+)w$/', $existing_entry, $wm_ex)) {
                                        $existing_widths_in_avif[(int) $wm_ex[1]] = true;
                                    }
                                }
                                $meta_for_extra_avif = (isset($avif_attachment_id) && $avif_attachment_id > 0
                                                        && function_exists('wp_get_attachment_metadata'))
                                    ? wp_get_attachment_metadata($avif_attachment_id)
                                    : false;
                                $upload_dir_for_extra_avif = wp_get_upload_dir();
                                $upload_baseurl_for_extra_avif = isset($upload_dir_for_extra_avif['baseurl']) ? $upload_dir_for_extra_avif['baseurl'] : '';
                                $main_dir_for_extra_avif = (is_array($meta_for_extra_avif) && !empty($meta_for_extra_avif['file']))
                                    ? dirname((string) $meta_for_extra_avif['file'])
                                    : '';

                                $base_url_for_avif_natural = $avif_original_u_url !== '' ? $avif_original_u_url : $cleanSource;
                                $base_no_ext_for_avif = preg_replace('/\.(jpe?g|png|webp)$/i', '', $base_url_for_avif_natural);

                                $avif_census_synth_entries = '';
                                foreach (self::wpc_census_rung_targets($cleanSource) as $avif_census_target_w) {
                                    if ($avif_census_target_w < 48) { continue; }
                                    if ($avif_src_w_cap > 0 && $avif_census_target_w > $avif_src_w_cap) { continue; }
                                    $avif_rung_is_close = false;
                                    foreach ($existing_widths_in_avif as $avif_existing_w => $avif_existing_flag) {
                                        if ($avif_existing_w >= $avif_census_target_w && $avif_existing_w <= (int) ($avif_census_target_w * 1.1)) { $avif_rung_is_close = true; break; }
                                    }
                                    if (!$avif_rung_is_close && preg_match_all('/\s(\d+)w\s*(?:,|$)/', ' ' . $final_srcset_avif, $avif_srcset_width_matches)) {
                                        foreach ($avif_srcset_width_matches[1] as $avif_srcset_w) {
                                            $avif_srcset_w = (int) $avif_srcset_w;
                                            if ($avif_srcset_w >= $avif_census_target_w && $avif_srcset_w <= (int) ($avif_census_target_w * 1.1)) { $avif_rung_is_close = true; break; }
                                        }
                                    }
                                    if ($avif_rung_is_close) { continue; }
                                    $avif_census_synth_entries .= ($avif_census_synth_entries === '' ? '' : ',') . 'wpc-census ' . $avif_census_target_w . 'w';
                                }
                                $extra_seen_avif = [];
                                foreach (wpc_srcset_entries(($avif_census_synth_entries !== '' ? $avif_census_synth_entries . ',' : '') . $final_srcset_avif) as $entry) {
                                    if (!preg_match('/^(\S+)\s+(\d+)w$/', $entry, $em)) continue;
                                    $extra_width = (int) $em[2];
                                    if ($extra_width <= 0) continue;
                                    if ($avif_src_w_cap > 0 && $extra_width > $avif_src_w_cap) continue;
                                    if (function_exists('wpc_v2_sizing_rung_widths') && !wpc_v2_sizing_rung_widths([$extra_width], $avif_src_w_cap)) continue;
                                    if (isset($existing_widths_in_avif[$extra_width])) continue;
                                    if (isset($extra_seen_avif[$extra_width])) continue;
                                    $extra_seen_avif[$extra_width] = true;

                                    $natural_url_avif = '';
                                    if (is_array($meta_for_extra_avif) && !empty($meta_for_extra_avif['sizes']) && $upload_baseurl_for_extra_avif !== '') {
                                        foreach ($meta_for_extra_avif['sizes'] as $sz_extra) {
                                            if (empty($sz_extra['file']) || empty($sz_extra['width'])) continue;
                                            if ((int) $sz_extra['width'] === $extra_width) {
                                                $sub_no_ext_extra = preg_replace('/\.[^.]+$/', '', basename((string) $sz_extra['file']));
                                                if ($sub_no_ext_extra !== '' && $sub_no_ext_extra !== null) {
                                                    $sub_dir_part = ($main_dir_for_extra_avif !== '' && $main_dir_for_extra_avif !== '.')
                                                        ? trim($main_dir_for_extra_avif, '/') . '/'
                                                        : '';
                                                    $natural_url_avif = trailingslashit($upload_baseurl_for_extra_avif) . $sub_dir_part . $sub_no_ext_extra . '.avif';
                                                    break;
                                                }
                                            }
                                        }
                                    }

                                    if ($natural_url_avif === '') {
                                        $natural_url_avif = self::natural_ladder_url($base_no_ext_for_avif, $extra_width, $avif_aspect_meta, 'avif');
                                    }
                                    list($natural_url_avif, $natural_path_avif) = self::recoverAdaptiveVariant($natural_url_avif, $base_no_ext_for_avif, $extra_width, 'avif');

                                    $extra_is_wxh = (bool) preg_match('/-\d+x\d+\.avif$/i', $natural_url_avif);
                                    $extra_rival = self::twin_rival_owned($natural_path_avif, $base_url_for_avif_natural, 'avif');
                                    if (!$extra_rival && @file_exists($natural_path_avif)) {
                                        $pathPart_extra = str_replace($avifSiteHost, '', $natural_url_avif);
                                        $avifEntries[] = $avifZoneBase . $pathPart_extra . self::src_hint_qs($src_hint_ext, true) . ' ' . $extra_width . 'w';
                                    } elseif ($optimistic_avif || $avif_otf_live || $avif_emit_natural) {
                                        $u_src_extra = $avif_original_u_url !== '' ? $avif_original_u_url : $cleanSource;
                                        $u_src_extra_via_cdn = preg_replace('#^https?://[^/]+#', 'https://' . self::$zoneName, $u_src_extra);
                                        if ($avif_emit_natural && $extra_is_wxh && !$extra_rival) {

                                            $avifEntries[] = $avifZoneBase . str_replace($avifSiteHost, '', $natural_url_avif) . self::src_hint_qs($src_hint_ext) . ' ' . $extra_width . 'w';
                                        } else {

                                            $avifEntries[] = $avifZoneBase . '/q:i/r:0/wp:2/w:' . $extra_width . '/u:' . self::uForCdn($u_src_extra_via_cdn) . ' ' . $extra_width . 'w';
                                        }
                                    } elseif ($em[1] === 'wpc-census') {

                                        $u_src_census = $avif_original_u_url !== '' ? $avif_original_u_url : $cleanSource;
                                        $u_src_census_via_cdn = preg_replace('#^https?://[^/]+#', 'https://' . self::$zoneName, $u_src_census);
                                        $avifEntries[] = $avifZoneBase . '/q:i/r:0/wp:2/w:' . $extra_width . '/u:' . self::uForCdn($u_src_census_via_cdn) . ' ' . $extra_width . 'w';
                                    }
                                    $avif_queue_w($extra_width);
                                }
                            }

                            if (($optimistic_avif || $avif_otf_live || $avif_emit_natural) && !empty($avifEntries)) {
                                $maxW_uni = !empty(self::$settings['maxWidth']) ? (int) self::$settings['maxWidth'] : 2560;
                                if ($maxW_uni < 100) $maxW_uni = 2560;
                                $effective_max_uni = $maxW_uni;
                                if (is_array($meta_for_extra_avif)
                                    && !empty($meta_for_extra_avif['width'])
                                    && !empty($meta_for_extra_avif['height'])) {
                                    $sw_uni = (int) $meta_for_extra_avif['width'];
                                    $sh_uni = (int) $meta_for_extra_avif['height'];
                                    if ($sh_uni > $sw_uni && $sh_uni > 0) {
                                        $effective_max_uni = (int) floor($maxW_uni * ($sw_uni / $sh_uni));
                                    }
                                }

                                if ($avif_src_w_cap > 0) $effective_max_uni = min($effective_max_uni, $avif_src_w_cap);

                                $ladder_uni = [400, 480, 640, 720, 800, 960, 1100, 1200, 1280, 1366, 1440, 1600, 1800, 2048, 2560];

                                foreach ($existing_widths_in_avif as $ww => $_) {
                                    $ladder_uni[] = (int) $ww * 2;
                                }

                                foreach (self::wpc_census_rung_targets($cleanSource) as $avif_ladder_census_w) {
                                    if ((int) $avif_ladder_census_w >= 48) { $ladder_uni[] = (int) $avif_ladder_census_w; }
                                }

                                if (self::$isMobile && self::$adaptiveEnabled) {
                                    $mob_cap = (int) apply_filters('wpc_mobile_srcset_cap',
                                        (int) get_option('wpc-min-mobile-width', 400),
                                        $cleanSource);
                                    if ($mob_cap > 0) {
                                        $ladder_uni = array_values(array_filter($ladder_uni, function ($w) use ($mob_cap) {
                                            return $w <= $mob_cap;
                                        }));
                                        if (empty($ladder_uni)) $ladder_uni = [$mob_cap];
                                    }
                                }

                                $ladder_uni = array_values(array_unique(array_map(function ($w) use ($effective_max_uni) {
                                    return min($w, $effective_max_uni);
                                }, $ladder_uni)));
                                if (function_exists('wpc_v2_sizing_rung_widths')) {
                                    $ladder_uni = wpc_v2_sizing_rung_widths($ladder_uni, $avif_src_w_cap);
                                }
                                sort($ladder_uni);

                                foreach ($ladder_uni as $w_uni) {
                                    if ($w_uni <= 0) continue;
                                    if (isset($existing_widths_in_avif[$w_uni])) continue;
                                    $existing_widths_in_avif[$w_uni] = true;

                                    $base_url_uni = $avif_original_u_url !== '' ? $avif_original_u_url : $cleanSource;
                                    $base_no_ext_uni = preg_replace('/\.(jpe?g|png|webp)$/i', '', $base_url_uni);
                                    $natural_url_uni = self::natural_ladder_url($base_no_ext_uni, $w_uni, $avif_aspect_meta, 'avif');
                                    list($natural_url_uni, $natural_path_uni) = self::recoverAdaptiveVariant($natural_url_uni, $base_no_ext_uni, $w_uni, 'avif');

                                    $uni_is_wxh = (bool) preg_match('/-\d+x\d+\.avif$/i', $natural_url_uni);
                                    $uni_rival = self::twin_rival_owned($natural_path_uni, $base_url_uni, 'avif');
                                    if (!$uni_rival && @file_exists($natural_path_uni)) {
                                        $pathPart_uni = str_replace($avifSiteHost, '', $natural_url_uni);
                                        $avifEntries[] = $avifZoneBase . $pathPart_uni . self::src_hint_qs($src_hint_ext, true) . ' ' . $w_uni . 'w';
                                    } else {
                                        $u_src_uni = $avif_original_u_url !== '' ? $avif_original_u_url : $cleanSource;
                                        $u_src_uni_via_cdn = preg_replace('#^https?://[^/]+#', 'https://' . self::$zoneName, $u_src_uni);
                                        if ($avif_emit_natural && $uni_is_wxh && !$uni_rival) {

                                            $avifEntries[] = $avifZoneBase . str_replace($avifSiteHost, '', $natural_url_uni) . self::src_hint_qs($src_hint_ext) . ' ' . $w_uni . 'w';
                                        } else {

                                            $avifEntries[] = $avifZoneBase . '/q:i/r:0/wp:2/w:' . $w_uni . '/u:' . self::uForCdn($u_src_uni_via_cdn) . ' ' . $w_uni . 'w';
                                        }
                                    }
                                    $avif_queue_w($w_uni);
                                }
                            }

                            if (!empty($avifEntries) && $avif_attachment_id > 0
                                && function_exists('wp_get_attachment_metadata')
                                && function_exists('wp_get_attachment_image_url')) {
                                $avif_native_w  = 0;
                                $avif_full_nat  = '';
                                $avif_meta_ceil = wp_get_attachment_metadata($avif_attachment_id);
                                if (is_array($avif_meta_ceil) && !empty($avif_meta_ceil['width'])) {
                                    $avif_native_w = (int) $avif_meta_ceil['width'];
                                    $avif_full_src = wp_get_attachment_image_url($avif_attachment_id, 'full');

                                    if ($avif_full_src && strpos((string) $avif_full_src, $avifSiteHost) === 0) {
                                        $avif_full_url  = preg_replace('/\.(jpe?g|png|webp)$/i', '.avif', preg_replace('/[?#].*$/', '', $avif_full_src));
                                        $avif_full_disk = str_replace($avifSiteUrl, trailingslashit(ABSPATH), $avif_full_url);

                                        $avif_full_reach = (wpc_nextgen_variant_exists(str_replace($avifSiteUrl, trailingslashit(ABSPATH), preg_replace('/[?#].*$/', '', (string) $avif_full_src)), 'avif')
                                                && self::picture_variant_dims_ok($avif_full_disk, $avif_native_w, $avif_native_h))
                                            || (self::picture_avif_natural_full_ok() && $avif_src_transcodable
                                                && !self::twin_rival_owned($avif_full_disk, preg_replace('/[?#].*$/', '', (string) $avif_full_src), 'avif')); 
                                        if ($avif_full_reach) {
                                            $avif_full_nat = $avifZoneBase . str_replace($avifSiteHost, '', $avif_full_url);
                                        }
                                    }
                                }
                                if ($avif_native_w > 0 && $avif_full_nat !== '') {

                                    $avif_kept_ceil = [];
                                    $avif_collapsed = false;
                                    foreach ($avifEntries as $avif_e_ceil) {
                                        if (preg_match('/\s(\d+)w$/', $avif_e_ceil, $avif_w_ceil) && (int) $avif_w_ceil[1] >= $avif_native_w) {
                                            $avif_collapsed = true;
                                            continue;
                                        }
                                        $avif_kept_ceil[] = $avif_e_ceil;
                                    }
                                    if ($avif_collapsed) {
                                        $avif_kept_ceil[] = $avif_full_nat . ' ' . $avif_native_w . 'w';
                                        $avifEntries = $avif_kept_ceil;
                                    }
                                }
                            }

                            $avif_deep_enough = $optimistic_avif || $avif_otf_live || $avif_emit_natural || count($avifEntries) >= 2;
                            if (!empty($avifEntries) && $avif_deep_enough) {
                                $avifSource = '<source ' . self::picture_source_srcset_attr($build_image_tag) . '="' . implode(', ', $avifEntries) . '"' . self::picture_source_sizes($sourceSizes, implode(', ', $avifEntries), $image_source, $original_img_tag['original_tags']['class'] ?? '', $original_img_tag['original_srcset'] ?? ($original_img_tag['original_tags']['srcset'] ?? '')) . ' type="image/avif">';
                            }
                        } else {

                            $avifCdnUrl = '';

                            $avif_single_ok = $avifTwinOnDisk
                                && self::picture_variant_dims_ok($avifPath, $avif_native_w, $avif_native_h);
                            if ($avif_single_ok) {
                                $pathPart   = self::avif_single_pathpart($avifUrl, $avifZoneBase, $avifSiteHost);
                                $avifCdnUrl = $avifZoneBase . $pathPart;
                            } elseif (self::picture_avif_natural_full_ok() && $avif_src_transcodable && !$avif_src_rival) {

                                $pathPart   = self::avif_single_pathpart($avifUrl, $avifZoneBase, $avifSiteHost);
                                $avifCdnUrl = $avifZoneBase . $pathPart;
                            } elseif ($optimistic_avif) {

                                $single_is_wxh = (bool) preg_match('/-\d+x\d+\.avif$/i', $avifUrl);
                                if ($single_is_wxh && self::picture_natural_fleet_enabled() && $avif_src_transcodable && !$avif_src_rival) {
                                    $pathPart   = self::avif_single_pathpart($avifUrl, $avifZoneBase, $avifSiteHost);
                                    $avifCdnUrl = $avifZoneBase . $pathPart;
                                } else {
                                    $u_single = $avif_original_u_url !== '' ? $avif_original_u_url : $cleanSource;
                                    $u_single_via_cdn = preg_replace('#^https?://[^/]+#', 'https://' . self::$zoneName, $u_single);
                                    $avifCdnUrl = $avifZoneBase . '/q:i/r:0/wp:2/w:1/u:' . self::uForCdn($u_single_via_cdn);
                                }
                            }
                            if ($avifCdnUrl !== '') {
                                $avifSource = '<source ' . self::picture_source_srcset_attr($build_image_tag) . '="' . $avifCdnUrl . '"' . self::picture_source_sizes($sourceSizes, $avifCdnUrl, $image_source, $original_img_tag['original_tags']['class'] ?? '', $original_img_tag['original_srcset'] ?? ($original_img_tag['original_tags']['srcset'] ?? '')) . ' type="image/avif">';
                            }
                        }
                    }
                }

                $webp_src_clean = preg_replace('/[?#].*$/', '', (string) $image_source);
                $webp_src_rival = $webp_src_clean !== ''
                    && self::twin_rival_owned(str_replace(trailingslashit(site_url()), trailingslashit(ABSPATH), preg_replace('/\.(jpe?g|png|avif)$/i', '.webp', $webp_src_clean)), $webp_src_clean, 'webp');
                if (self::wpc_natural_nw() && !$webp_src_rival) {

                    $cleanSource = $pictureFacts['clean'];
                    $webp_nw_cap  = (int) $pictureFacts['nw_cap'];
                    $webp_nw_hint = $src_hint_ext;
                    $webp_aspect  = $pictureFacts['nw_aspect'];
                    $webp_nw_entries = [];
                    $webp_nw_emitted_widths = [];
                    foreach ($pictureRungs(self::wpc_nw_widths($original_img_tag, $webp_nw_cap)) as $nw_w) {
                        $nw_u = self::wpc_nw_url($cleanSource, $nw_w, 'webp', $webp_aspect);
                        if ($nw_u === null) { $wpc_nw_crop_kept = true; break; }
                        $webp_nw_entries[] = $nw_u . self::src_hint_qs($webp_nw_hint) . ' ' . $nw_w . 'w';
                        $webp_nw_emitted_widths[(int) $nw_w] = 1;
                    }

                    foreach ($pictureRungs(self::wpc_census_rung_targets($cleanSource)) as $webp_census_w) {
                        $webp_census_w = (int) $webp_census_w;
                        if ($webp_census_w < 48 || isset($webp_nw_emitted_widths[$webp_census_w])) { continue; }
                        if ($webp_nw_cap > 0 && $webp_census_w > $webp_nw_cap) { continue; }
                        $nw_u = self::wpc_nw_url($cleanSource, $webp_census_w, 'webp', $webp_aspect);
                        if ($nw_u === null) { $wpc_nw_crop_kept = true; break; }
                        $webp_nw_entries[] = $nw_u . self::src_hint_qs($webp_nw_hint) . ' ' . $webp_census_w . 'w';
                        $webp_nw_emitted_widths[$webp_census_w] = 1;
                    }

                    if ($webp_nw_cap > 0 && !self::wpc_census_rung_targets($cleanSource)) {
                        foreach ($pictureRungs(self::wpc_nw_default_rungs()) as $webp_default_rung_w) {
                            $webp_default_rung_w = (int) $webp_default_rung_w;
                            if ($webp_default_rung_w < 48 || isset($webp_nw_emitted_widths[$webp_default_rung_w])) { continue; }
                            if ($webp_nw_cap > 0 && $webp_default_rung_w > $webp_nw_cap) { continue; }
                            $nw_u = self::wpc_nw_url($cleanSource, $webp_default_rung_w, 'webp', $webp_aspect);
                            if ($nw_u === null) { $wpc_nw_crop_kept = true; break; }
                            $webp_nw_entries[] = $nw_u . self::src_hint_qs($webp_nw_hint) . ' ' . $webp_default_rung_w . 'w';
                            $webp_nw_emitted_widths[$webp_default_rung_w] = 1;
                        }
                    }
                    $webp_note_id = (int) $pictureFacts['attachment_id'];
                    if ($webp_note_id <= 0 && function_exists('wpc_image_attachment_for') && !empty($original_img_tag['original_tags']['class'])) {
                        $webp_note_id = (int) wpc_image_attachment_for(preg_replace('/[?#].*$/', '', (string) $image_source), $original_img_tag['original_tags']['class']);
                    }
                    if (!$readOnly) {
                        self::wpc_nw_note_printed($webp_note_id, array_keys($webp_nw_emitted_widths));
                    }
                    if (empty($webp_nw_entries) && self::wpc_nw_crop_kept($cleanSource, $webp_aspect)) { $wpc_nw_crop_kept = true; }
                    if ($pictureFullOn && !$wpc_nw_crop_kept) {
                        $webp_nw_entries[] = $pictureFullEntry('webp');
                    }
                    if (empty($webp_nw_entries) && !$wpc_nw_crop_kept && self::wpc_is_attachment_recorded($cleanSource)) {

                        $webp_full_nw = self::wpc_natural_full_url($cleanSource, 'webp');
                        if ($webp_full_nw !== '') $webp_nw_entries[] = $webp_full_nw . self::src_hint_qs($webp_nw_hint);
                    }
                    if (!empty($webp_nw_entries)) {
                        $sourceSrcset = ' ' . self::picture_source_srcset_attr($build_image_tag) . '="' . implode(', ', $webp_nw_entries) . '"';
                    }
                } elseif (!empty($original_img_tag['original_srcset'])) {
                    $webpSiteUrl = trailingslashit(site_url());
                    $webpSiteHost = rtrim($webpSiteUrl, '/');
                    $webpZoneBase = 'https://' . self::$zoneName;

                    $webpSrcsetAttr = self::picture_source_srcset_attr($build_image_tag);

                    $webp_attachment_id = 0;
                    if (!empty($original_img_tag['original_tags']['class'])) {
                        $webp_attachment_id = wpc_image_attachment_for(preg_replace('/[?#].*$/', '', (string) $image_source), $original_img_tag['original_tags']['class']);
                    }
                    $webp_original_u_url = '';
                    if ($webp_attachment_id > 0
                        && function_exists('wpc_v2_lazy_cdn_use_original')
                        && wpc_v2_lazy_cdn_use_original($webp_attachment_id)
                        && function_exists('wp_get_original_image_url')
                        && function_exists('wp_get_original_image_path')) {
                        $orig_u = wp_get_original_image_url($webp_attachment_id);
                        $orig_p = wp_get_original_image_path($webp_attachment_id);
                        if ($orig_u && $orig_p && @file_exists($orig_p)) {
                            $webp_original_u_url = $orig_u;
                        }
                    }

                    $webpEntries = [];
                    foreach (wpc_srcset_entries($original_img_tag['original_srcset']) as $part) {
                        if (!preg_match('/^(\S+)\s+(.+)$/', $part, $wm)) continue;
                        $jpgUrl = preg_replace('/[?#].*$/', '', $wm[1]);
                        $descriptor = $wm[2];
                        $webpUrl = preg_replace('/\.(jpe?g|png|avif)$/i', '.webp', $jpgUrl);
                        $webpDisk = str_replace($webpSiteUrl, trailingslashit(ABSPATH), $webpUrl);
                        $webpOnDisk = wpc_nextgen_variant_exists(str_replace($webpSiteUrl, trailingslashit(ABSPATH), $jpgUrl), 'webp');

                        if ($webpOnDisk) {
                            $wnw_meta = ($webp_attachment_id > 0 && function_exists('wp_get_attachment_metadata'))
                                ? wp_get_attachment_metadata($webp_attachment_id) : false;
                            $wnw = (is_array($wnw_meta) && !empty($wnw_meta['width'])) ? (int) $wnw_meta['width'] : 0;
                            $wnh = (is_array($wnw_meta) && !empty($wnw_meta['height'])) ? (int) $wnw_meta['height'] : 0;
                            if (!self::picture_variant_dims_ok($webpDisk, $wnw, $wnh)) {
                                continue;
                            }
                        }

                        if ($webpOnDisk) {
                            $pathPart = str_replace($webpSiteHost, '', $webpUrl);
                            $webpEntries[] = $webpZoneBase . $pathPart . ' ' . $descriptor;
                        } else {

                            $main_wp_is_wxh       = (bool) preg_match('/-\d+x\d+\.webp$/i', $webpUrl);
                            $main_wp_is_nw        = (bool) preg_match('/-\d+w\.webp$/i', $webpUrl);
                            $main_wp_is_bare_full = !$main_wp_is_wxh && !$main_wp_is_nw;
                            $main_wp_emit_natural = !self::twin_rival_owned($webpDisk, $jpgUrl, 'webp')
                                && (($main_wp_is_wxh && self::picture_webp_natural_ok())
                                    || ($main_wp_is_bare_full && self::picture_webp_natural_full_ok()));
                            if ($main_wp_emit_natural) {
                                $pathPart = str_replace($webpSiteHost, '', $webpUrl);
                                $webpEntries[] = $webpZoneBase . $pathPart . self::src_hint_qs($src_hint_ext) . ' ' . $descriptor;
                            } else {

                                $width = (int) preg_replace('/[^\d]/', '', (string) $descriptor);
                                if ($width <= 0) $width = 1;
                                $u_src = $webp_original_u_url !== '' ? $webp_original_u_url : $jpgUrl;
                                $u_src_via_cdn = preg_replace('#^https?://[^/]+#', 'https://' . self::$zoneName, $u_src);
                                $webpEntries[] = $webpZoneBase . '/q:i/r:0/wp:1/w:' . $width . '/u:' . self::uForCdn($u_src_via_cdn) . ' ' . $descriptor;
                            }
                        }
                    }

                    $final_srcset_webp = isset($original_img_tag['original_tags']['srcset'])
                        ? (string) $original_img_tag['original_tags']['srcset']
                        : '';

                    $webp_has_census_rungs = !empty(self::wpc_census_rung_targets($image_source));
                    if ($final_srcset_webp !== '' || $webp_has_census_rungs) {
                        $existing_widths_in_webp = [];
                        foreach ($webpEntries as $existing_entry) {
                            if (preg_match('/\s(\d+)w$/', $existing_entry, $wm_ex_wp)) {
                                $existing_widths_in_webp[(int) $wm_ex_wp[1]] = true;
                            }
                        }
                        $meta_for_extra_webp = ($webp_attachment_id > 0 && function_exists('wp_get_attachment_metadata'))
                            ? wp_get_attachment_metadata($webp_attachment_id)
                            : false;
                        $upload_dir_for_extra_webp = wp_get_upload_dir();
                        $upload_baseurl_for_extra_webp = isset($upload_dir_for_extra_webp['baseurl']) ? $upload_dir_for_extra_webp['baseurl'] : '';
                        $main_dir_for_extra_webp = (is_array($meta_for_extra_webp) && !empty($meta_for_extra_webp['file']))
                            ? dirname((string) $meta_for_extra_webp['file'])
                            : '';

                        $base_url_for_webp_natural = $webp_original_u_url !== '' ? $webp_original_u_url : preg_replace('/\?.*$/', '', $image_source);
                        $base_no_ext_for_webp = preg_replace('/\.(jpe?g|png|avif)$/i', '', $base_url_for_webp_natural);

                        $webp_census_synth_entries = '';
                        foreach (self::wpc_census_rung_targets($image_source) as $webp_census_target_w) {
                            if ($webp_census_target_w < 48) { continue; }
                            if ($avif_src_w_cap > 0 && $webp_census_target_w > $avif_src_w_cap) { continue; }
                            $webp_rung_is_close = false;
                            foreach ($existing_widths_in_webp as $webp_existing_w => $webp_existing_flag) {
                                if ($webp_existing_w >= $webp_census_target_w && $webp_existing_w <= (int) ($webp_census_target_w * 1.1)) { $webp_rung_is_close = true; break; }
                            }
                            if (!$webp_rung_is_close && preg_match_all('/\s(\d+)w\s*(?:,|$)/', ' ' . $final_srcset_webp, $webp_srcset_width_matches)) {
                                foreach ($webp_srcset_width_matches[1] as $webp_srcset_w) {
                                    $webp_srcset_w = (int) $webp_srcset_w;
                                    if ($webp_srcset_w >= $webp_census_target_w && $webp_srcset_w <= (int) ($webp_census_target_w * 1.1)) { $webp_rung_is_close = true; break; }
                                }
                            }
                            if ($webp_rung_is_close) { continue; }
                            $webp_census_synth_entries .= ($webp_census_synth_entries === '' ? '' : ',') . 'wpc-census ' . $webp_census_target_w . 'w';
                        }
                        $extra_seen_webp = [];
                        foreach (wpc_srcset_entries(($webp_census_synth_entries !== '' ? $webp_census_synth_entries . ',' : '') . $final_srcset_webp) as $entry) {
                            if (!preg_match('/^(\S+)\s+(\d+)w$/', $entry, $em_wp)) continue;
                            $extra_width_wp = (int) $em_wp[2];
                            if ($extra_width_wp <= 0) continue;
                            if ($avif_src_w_cap > 0 && $extra_width_wp > $avif_src_w_cap) continue;
                            if (function_exists('wpc_v2_sizing_rung_widths') && !wpc_v2_sizing_rung_widths([$extra_width_wp], $avif_src_w_cap)) continue;
                            if (isset($existing_widths_in_webp[$extra_width_wp])) continue;
                            if (isset($extra_seen_webp[$extra_width_wp])) continue;
                            $extra_seen_webp[$extra_width_wp] = true;

                            $natural_url_webp = '';
                            if (is_array($meta_for_extra_webp) && !empty($meta_for_extra_webp['sizes']) && $upload_baseurl_for_extra_webp !== '') {
                                foreach ($meta_for_extra_webp['sizes'] as $sz_extra_wp) {
                                    if (empty($sz_extra_wp['file']) || empty($sz_extra_wp['width'])) continue;
                                    if ((int) $sz_extra_wp['width'] === $extra_width_wp) {
                                        $sub_no_ext_extra_wp = preg_replace('/\.[^.]+$/', '', basename((string) $sz_extra_wp['file']));
                                        if ($sub_no_ext_extra_wp !== '' && $sub_no_ext_extra_wp !== null) {
                                            $sub_dir_part_wp = ($main_dir_for_extra_webp !== '' && $main_dir_for_extra_webp !== '.')
                                                ? trim($main_dir_for_extra_webp, '/') . '/'
                                                : '';
                                            $natural_url_webp = trailingslashit($upload_baseurl_for_extra_webp) . $sub_dir_part_wp . $sub_no_ext_extra_wp . '.webp';
                                            break;
                                        }
                                    }
                                }
                            }
                            if ($natural_url_webp === '') {
                                $natural_url_webp = self::natural_ladder_url($base_no_ext_for_webp, $extra_width_wp, $avif_aspect_meta, 'webp');
                            }
                            list($natural_url_webp, $natural_path_webp) = self::recoverAdaptiveVariant($natural_url_webp, $base_no_ext_for_webp, $extra_width_wp, 'webp');

                            $extra_wp_is_wxh = (bool) preg_match('/-\d+x\d+\.webp$/i', $natural_url_webp);

                            $extra_wp_rival = self::twin_rival_owned($natural_path_webp, $base_url_for_webp_natural, 'webp');
                            if (!$extra_wp_rival && @file_exists($natural_path_webp)) {
                                $pathPart_extra_wp = str_replace($webpSiteHost, '', $natural_url_webp);
                                $webpEntries[] = $webpZoneBase . $pathPart_extra_wp . self::src_hint_qs($src_hint_ext, true) . ' ' . $extra_width_wp . 'w';
                            } else {

                                if (self::picture_webp_natural_ok() && $extra_wp_is_wxh && !$extra_wp_rival) {
                                    $pathPart_extra_wp = str_replace($webpSiteHost, '', $natural_url_webp);
                                    $webpEntries[] = $webpZoneBase . $pathPart_extra_wp . self::src_hint_qs($src_hint_ext) . ' ' . $extra_width_wp . 'w';
                                } else {

                                    $u_src_extra_wp = $webp_original_u_url !== '' ? $webp_original_u_url : preg_replace('/\?.*$/', '', $image_source);
                                    $u_src_extra_wp_via_cdn = preg_replace('#^https?://[^/]+#', 'https://' . self::$zoneName, $u_src_extra_wp);
                                    $webpEntries[] = $webpZoneBase . '/q:i/r:0/wp:1/w:' . $extra_width_wp . '/u:' . self::uForCdn($u_src_extra_wp_via_cdn) . ' ' . $extra_width_wp . 'w';
                                }
                            }
                        }
                    }

                    if (!empty($webpEntries)) {
                        $maxW_uni_wp = !empty(self::$settings['maxWidth']) ? (int) self::$settings['maxWidth'] : 2560;
                        if ($maxW_uni_wp < 100) $maxW_uni_wp = 2560;
                        $effective_max_uni_wp = $maxW_uni_wp;
                        if (is_array($meta_for_extra_webp)
                            && !empty($meta_for_extra_webp['width'])
                            && !empty($meta_for_extra_webp['height'])) {
                            $sw_uni_wp = (int) $meta_for_extra_webp['width'];
                            $sh_uni_wp = (int) $meta_for_extra_webp['height'];
                            if ($sh_uni_wp > $sw_uni_wp && $sh_uni_wp > 0) {
                                $effective_max_uni_wp = (int) floor($maxW_uni_wp * ($sw_uni_wp / $sh_uni_wp));
                            }
                        }

                        if ($avif_src_w_cap > 0) $effective_max_uni_wp = min($effective_max_uni_wp, $avif_src_w_cap);
                        $ladder_uni_wp = [400, 480, 640, 720, 800, 960, 1100, 1200, 1280, 1366, 1440, 1600, 1800, 2048, 2560];
                        foreach ($existing_widths_in_webp as $ww_wp => $_) {
                            $ladder_uni_wp[] = (int) $ww_wp * 2;
                        }

                        if (self::$isMobile && self::$adaptiveEnabled) {
                            $mob_cap_wp = (int) apply_filters('wpc_mobile_srcset_cap',
                                (int) get_option('wpc-min-mobile-width', 400),
                                $image_source);
                            if ($mob_cap_wp > 0) {
                                $ladder_uni_wp = array_values(array_filter($ladder_uni_wp, function ($w) use ($mob_cap_wp) {
                                    return $w <= $mob_cap_wp;
                                }));
                                if (empty($ladder_uni_wp)) $ladder_uni_wp = [$mob_cap_wp];
                            }
                        }
                        $ladder_uni_wp = array_values(array_unique(array_map(function ($w) use ($effective_max_uni_wp) {
                            return min($w, $effective_max_uni_wp);
                        }, $ladder_uni_wp)));
                        if (function_exists('wpc_v2_sizing_rung_widths')) {
                            $ladder_uni_wp = wpc_v2_sizing_rung_widths($ladder_uni_wp, $avif_src_w_cap);
                        }
                        sort($ladder_uni_wp);
                        foreach ($ladder_uni_wp as $w_uni_wp) {
                            if ($w_uni_wp <= 0) continue;
                            if (isset($existing_widths_in_webp[$w_uni_wp])) continue;
                            $existing_widths_in_webp[$w_uni_wp] = true;
                            $base_url_uni_wp = $webp_original_u_url !== '' ? $webp_original_u_url : preg_replace('/\?.*$/', '', $image_source);
                            $base_no_ext_uni_wp = preg_replace('/\.(jpe?g|png|avif)$/i', '', $base_url_uni_wp);
                            $natural_url_uni_wp = self::natural_ladder_url($base_no_ext_uni_wp, $w_uni_wp, $avif_aspect_meta, 'webp');
                            list($natural_url_uni_wp, $natural_path_uni_wp) = self::recoverAdaptiveVariant($natural_url_uni_wp, $base_no_ext_uni_wp, $w_uni_wp, 'webp');

                            $uni_wp_is_wxh = (bool) preg_match('/-\d+x\d+\.webp$/i', $natural_url_uni_wp);
                            $uni_wp_rival = self::twin_rival_owned($natural_path_uni_wp, $base_url_uni_wp, 'webp');
                            if (!$uni_wp_rival && @file_exists($natural_path_uni_wp)) {
                                $pathPart_uni_wp = str_replace($webpSiteHost, '', $natural_url_uni_wp);
                                $webpEntries[] = $webpZoneBase . $pathPart_uni_wp . self::src_hint_qs($src_hint_ext, true) . ' ' . $w_uni_wp . 'w';
                            } else {

                                if (self::picture_webp_natural_ok() && $uni_wp_is_wxh && !$uni_wp_rival) {
                                    $pathPart_uni_wp = str_replace($webpSiteHost, '', $natural_url_uni_wp);
                                    $webpEntries[] = $webpZoneBase . $pathPart_uni_wp . self::src_hint_qs($src_hint_ext) . ' ' . $w_uni_wp . 'w';
                                } else {

                                    $u_src_uni_wp = $webp_original_u_url !== '' ? $webp_original_u_url : preg_replace('/\?.*$/', '', $image_source);
                                    $u_src_uni_wp_via_cdn = preg_replace('#^https?://[^/]+#', 'https://' . self::$zoneName, $u_src_uni_wp);
                                    $webpEntries[] = $webpZoneBase . '/q:i/r:0/wp:1/w:' . $w_uni_wp . '/u:' . self::uForCdn($u_src_uni_wp_via_cdn) . ' ' . $w_uni_wp . 'w';
                                }
                            }
                        }
                    }

                    if (!empty($webpEntries) && $webp_attachment_id > 0
                        && function_exists('wp_get_attachment_metadata')
                        && function_exists('wp_get_attachment_image_url')) {
                        $webp_native_w  = 0;
                        $webp_full_nat  = '';
                        $webp_meta_ceil = wp_get_attachment_metadata($webp_attachment_id);
                        if (is_array($webp_meta_ceil) && !empty($webp_meta_ceil['width'])) {
                            $webp_native_w = (int) $webp_meta_ceil['width'];
                            $webp_full_src = wp_get_attachment_image_url($webp_attachment_id, 'full');

                            if ($webp_full_src && strpos((string) $webp_full_src, $webpSiteHost) === 0) {
                                $webp_full_url  = preg_replace('/\.(jpe?g|png|avif)$/i', '.webp', preg_replace('/\?.*$/', '', $webp_full_src));
                                $webp_full_disk = str_replace($webpSiteUrl, trailingslashit(ABSPATH), $webp_full_url);

                                $webp_native_h_ceil = (is_array($webp_meta_ceil) && !empty($webp_meta_ceil['height'])) ? (int) $webp_meta_ceil['height'] : 0;
                                $webp_full_reach = (wpc_nextgen_variant_exists(str_replace($webpSiteUrl, trailingslashit(ABSPATH), preg_replace('/\?.*$/', '', (string) $webp_full_src)), 'webp')
                                        && self::picture_variant_dims_ok($webp_full_disk, $webp_native_w, $webp_native_h_ceil))
                                    || (self::picture_webp_natural_full_ok()
                                        && !self::twin_rival_owned($webp_full_disk, preg_replace('/\?.*$/', '', (string) $webp_full_src), 'webp')); 
                                if ($webp_full_reach) {
                                    $webp_full_nat = $webpZoneBase . str_replace($webpSiteHost, '', $webp_full_url);
                                }
                            }
                        }
                        if ($webp_native_w > 0 && $webp_full_nat !== '') {
                            $webp_kept_ceil = [];
                            $webp_collapsed = false;
                            foreach ($webpEntries as $webp_e_ceil) {
                                if (preg_match('/\s(\d+)w$/', $webp_e_ceil, $webp_w_ceil) && (int) $webp_w_ceil[1] >= $webp_native_w) {
                                    $webp_collapsed = true;
                                    continue;
                                }
                                $webp_kept_ceil[] = $webp_e_ceil;
                            }
                            if ($webp_collapsed) {
                                $webp_kept_ceil[] = $webp_full_nat . ' ' . $webp_native_w . 'w';
                                $webpEntries = $webp_kept_ceil;
                            }
                        }
                    }

                    if (!empty($webpEntries)) {
                        $sourceSrcset = ' ' . $webpSrcsetAttr . '="' . implode(', ', $webpEntries) . '"';
                    }
                }

                if (!(class_exists('WPC_Negotiated_Delivery') && WPC_Negotiated_Delivery::is_active())) {

                    if (!empty($image_source) && strpos($fallbackTag, 'data-wpc-fb=') === false && stripos($fallbackTag, '<img') !== false) {
                        $wpc_fb_origin  = esc_attr(preg_replace('/\?.*$/', '', (string) $image_source));
                        $wpc_fb_handler = "this.onerror=null;var p=this.parentNode;if(p&&p.tagName==='PICTURE'){var s;while(s=p.getElementsByTagName('source')[0])s.parentNode.removeChild(s);}this.removeAttribute('srcset');this.src=this.getAttribute('data-wpc-fb');";
                        $fallbackTag = preg_replace('/<img\b/i', '<img data-wpc-fb="' . $wpc_fb_origin . '" onerror="' . $wpc_fb_handler . '"', $fallbackTag, 1);
                    }

                    if ((self::picture_natural_fleet_enabled() || self::wpc_natural_nw()) && self::$zoneName !== '') {

                        $fallbackTag = preg_replace_callback(
                            '#https?://' . preg_quote(self::$zoneName, '#') . '/[^"\x27\s,>]*?(?:/w:(\d+))?/u:(https?://[^"\x27\s,>]+?\.(?:webp|avif|jpe?g|png|gif)(?![\w-]))(?:\?[^"\x27\s,>]*)?#i',
                            function ($m) {
                                $w    = (isset($m[1]) && $m[1] !== '') ? (int) $m[1] : 0;
                                $path = (string) wp_parse_url($m[2], PHP_URL_PATH);
                                if ($path === '') return $m[0];
                                $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
                                if ($ext === '') $ext = 'webp';
                                $noext = preg_replace('/\.[a-z0-9]+$/i', '', $path);

                                if ($w > 5 && preg_match('#^(.*)-(\d+)x(\d+)$#', $noext, $d) && (int) $d[2] > 0) {
                                    $sw = (int) $d[2]; $sh = (int) $d[3];
                                    if (function_exists('wpc_v2_sizing_rung_widths') && !wpc_v2_sizing_rung_widths([$w], $sw)) {
                                        return $w === $sw ? 'https://' . self::$zoneName . $path : $m[0];
                                    }
                                    $h  = (int) round($w * $sh / $sw);
                                    if ($h > 0) {
                                        $collapsedSuffix = function_exists('wpc_v2_adaptive_variant_suffix')
                                            ? wpc_v2_adaptive_variant_suffix($w, ['width' => $sw, 'height' => $sh]) : '-' . $w . 'x' . $h;
                                        if ($collapsedSuffix !== '-' . $w . 'x' . $h || $w === $sw || self::wpc_natural_rung_on_disk($d[1], $w, $h, $ext)) {
                                            return 'https://' . self::$zoneName . $d[1] . $collapsedSuffix . '.' . $ext;
                                        }
                                    }
                                    if ($h > 0) {
                                        return $m[0];
                                    }
                                }

                                if ($w > 0) {
                                    return $m[0];
                                }
                                return 'https://' . self::$zoneName . $noext . '.' . $ext;
                            },
                            $fallbackTag
                        );
                    }

                    $fallback_src = (string) $image_source;
                    if ($fallback_src !== '' && stripos($fallback_src, '/u:') !== false
                        && preg_match('#/u:(https?://[^"\'\s]+)$#i', $fallback_src, $u_origin_match)) {
                        $u_origin_host = strtolower((string) parse_url($u_origin_match[1], PHP_URL_HOST));
                        $site_host = strtolower((string) parse_url(site_url(), PHP_URL_HOST));
                        if ($u_origin_host !== '' && ($u_origin_host === $site_host
                            || $u_origin_host === 'www.' . $site_host || 'www.' . $u_origin_host === $site_host)) {
                            $fallback_src = $u_origin_match[1];
                        }
                    }
                    if ($fallback_src !== '' && stripos($fallback_src, '/u:') === false) {
                        $wpc_fb_clean = preg_replace('/\?.*$/', '', $fallback_src);
                        $fallbackTag  = preg_replace_callback(
                            '/\s(src|data-src)="([^"]*)"/i',
                            function ($m) use ($wpc_fb_clean) {
                                if (stripos($m[2], '/u:') !== false) {
                                    return ' ' . $m[1] . '="' . esc_url($wpc_fb_clean) . '"';
                                }
                                return $m[0];
                            },
                            $fallbackTag
                        );
                    }

                    if (!empty($image_source)
                        && preg_match('/\.webp$/i', (string) preg_replace('/[?#].*$/', '', (string) $image_source))
                        && $sourceSrcset !== ''
                        && stripos($sourceSrcset, '/u:') === false
                        && preg_match('/="([^"]+)"\s*$/', $sourceSrcset, $natural_srcset_match)
                        && strpos($natural_srcset_match[1], ',') !== false) {
                        $fallbackTag = (string) preg_replace_callback(
                            '/\s(?:data-)?srcset\s*=\s*"[^"]*"/i',
                            function ($mm) use ($natural_srcset_match) {
                                return (stripos($mm[0], 'data-') === 1)
                                    ? ' data-srcset="' . $natural_srcset_match[1] . '"'
                                    : ' srcset="' . $natural_srcset_match[1] . '"';
                            },
                            $fallbackTag, 1);
                    }

                    $mobile_slot_sources = '';
                    try {
                        if (apply_filters('wpc_precise_slot_arm', true) && !empty($image_source)) {
                            $slot_stem = strtolower(basename((string) preg_replace('/[?#].*$/', '', (string) $image_source)));
                            $slot_stem = (string) preg_replace('/\.(?:jpe?g|png|webp|avif|gif)$/i', '', $slot_stem);
                            $slot_stem = (string) preg_replace('/(?:-\d+x\d+)?$/', '', (string) preg_replace('/-scaled$/', '', $slot_stem), 1);
                            $mobile_slot_w = (int) self::wpc_census_slot(wps_ic_atf_observation::joinKey((string) $image_source, $slot_stem))['m'];
                            if ($mobile_slot_w >= 24) {

                                $mobile_slot_w2x = $mobile_slot_w * 2;
                                foreach ([['tag' => $avifSource, 'type' => 'avif'], ['tag' => '<source' . $sourceSrcset . $sourceSizes . '>', 'type' => 'webp']] as $source_lane) {
                                    if ($source_lane['tag'] === '' || strpos($source_lane['tag'], (string) $mobile_slot_w . 'w') === false) { continue; }
                                    if (preg_match('#(?:srcset|data-srcset)="(?:[^"]*?,\s*)?([^"\s,]+)\s+' . $mobile_slot_w . 'w#', $source_lane['tag'], $slot_url_match)
                                        && stripos($slot_url_match[1], '/u:') === false) {
                                        if (wps_ic_image_sizing::measuredWidth($image_source, $mobile_slot_w, 'mobile', wps_ic_image_sizing::tagPixels($pageTag, 'width'), wps_ic_image_sizing::tagPixels($pageTag, 'height'), wps_ic_image_sizing::tagSrcsets($pageTag)) !== $mobile_slot_w) {
                                            continue;
                                        }
                                        $mobile_slot_sources .= '<source media="(max-width: 767.98px) and (max-resolution: 1.9dppx)" srcset="' . $slot_url_match[1] . ' ' . $mobile_slot_w . 'w"'
                                            . ' sizes="' . $mobile_slot_w . 'px" type="image/' . $source_lane['type'] . '">';

                                        if (preg_match('#(?:srcset|data-srcset)="(?:[^"]*?,\s*)?([^"\s,]+)\s+' . $mobile_slot_w2x . 'w#', $source_lane['tag'], $slot_url_2x_match)
                                            && stripos($slot_url_2x_match[1], '/u:') === false) {
                                            $mobile_slot_sources .= '<source media="(max-width: 767.98px) and (min-resolution: 1.91dppx)" srcset="' . $slot_url_2x_match[1] . ' ' . $mobile_slot_w2x . 'w"'
                                                . ' sizes="' . $mobile_slot_w . 'px" type="image/' . $source_lane['type'] . '">';
                                        }
                                    }
                                }
                            }
                        }
                    } catch (\Throwable $e) {
                        $mobile_slot_sources = '';
                    }

                    $single_rung_dpr_guard = function ($tag) {
                        if (!is_string($tag) || $tag === '' || stripos($tag, ' media=') !== false
                            || !preg_match('/srcset="([^"]*)"/i', $tag, $g1m)
                            || strpos($g1m[1], ',') !== false
                            || !preg_match('/-\d+x\d+\.|\/w:\d+\//i', $g1m[1])
                            || !apply_filters('wpc_single_rung_dpr_guard', true)) {
                            return $tag;
                        }
                        return (string) preg_replace('/<source\b/i', '<source media="(max-resolution: 1.9dppx)"', $tag, 1);
                    };
                    if (!$wpc_nw_crop_kept) {
                        $build_image_tag = '<picture class="wpc-picture">'
                            . $mobile_slot_sources
                            . $single_rung_dpr_guard($avifSource)
                            . $single_rung_dpr_guard('<source' . $sourceSrcset . self::picture_source_sizes($sourceSizes, $sourceSrcset, $image_source, $original_img_tag['original_tags']['class'] ?? '', $original_img_tag['original_srcset'] ?? ($original_img_tag['original_tags']['srcset'] ?? '')) . ' type="image/webp">')
                            . $fallbackTag
                            . '</picture>';
                    }
                }
            }
        }

        if (!empty($_GET['dbgAjaxEnd']) && function_exists('current_user_can') && current_user_can('manage_options')) {
            return esc_html(print_r([$_POST, $_GET, wp_doing_ajax(), self::$isAjax, $image[0]], true));
        }

        if (!empty($_GET['dbg_buildimg']) && function_exists('current_user_can') && current_user_can('manage_options')) {
            return esc_html(print_r([$original_img_tag['original_tags'], $original_img_tag['additional_tags'], str_replace('<img', 'mgi', $build_image_tag)], true));
        }

        $build_image_tag = self::unmaskValues($build_image_tag, $heldValues);
        $build_image_tag = self::withPageDataSrc($build_image_tag, $pageDataSrc);

        if (self::$isAjax) {
            $build_image_tag = addslashes($build_image_tag);
        }

        return $build_image_tag;
    }

    public function ajaxImage($imageElement)
    {
        $extraImage = self::extra_image_tag($imageElement, $hasExtra);
        if ($hasExtra) {
            return $extraImage;
        }

        if ($this->checkIsSlashed($imageElement)) {
            $imageElement = stripslashes($imageElement);
        }

        $newImageElement = '';
        $original_img_tag = [];
        $original_img_tag['original_tags'] = $this->getAllTags($imageElement, []);
        $original_img_tag['original_tags'] = self::wpc_backfill_img_dimensions($original_img_tag['original_tags']);

        if (!empty($_GET['ajaxImage'])) {
            return print_r([$original_img_tag, $imageElement], true);
        }

        if ((strpos($original_img_tag['original_tags']['src'], 'data:image') !== false || strpos($original_img_tag['original_tags']['src'], 'blank') !== false)
            && wps_ic_lazy_verdict::isImageAddress($original_img_tag['original_tags']['data-src'] ?? '')) {

            $newImageElement = '<img ';

            foreach ($original_img_tag['original_tags'] as $tag => $value) {
                if ($tag == 'src') {

                } elseif ($tag == 'data-src') {
                    $src = $value;

                    $webp = '/wp:' . self::$webp;
                    if (self::isExcludedFrom('webp', $src)) {
                        $webp = '/wp:0';
                    }

                    if (!(preg_match('/\.gif(\?|#|$)/i', $src) && !self::cf_is_delivery())) {
                        $src = self::$apiUrl . '/r:' . self::$isRetina . $webp . '/w:' . $this::getCurrentMaxWidth(1, self::isExcludedFrom('adaptive', $src)) . '/u:' . self::uForCdn($src);
                    }
                    $newImageElement .= 'src="' . $src . '" ';
                } else {
                    $newImageElement .= self::attributeToken($tag, $value) . ' ';
                }
            }
            $newImageElement .= '/>';
        } else {
            $newImageElement = $imageElement;
        }

        if ($this->checkIsSlashed($imageElement)) {
            $newImageElement = stripslashes($newImageElement);
        }

        return $newImageElement;
    }

    public static function get_image_size($url)
    {
        preg_match("/([0-9]+)x([0-9]+)\.[a-zA-Z0-9]+/", $url, $matches);
        if (isset($matches[1]) && isset($matches[2])) {
            return [$matches[1], $matches[2]];
        }

        if (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_true_image_dimensions')) {
            $trueDimensions = wps_rewriteLogic::wpc_true_image_dimensions($url);
            if (is_array($trueDimensions) && !empty($trueDimensions['width']) && !empty($trueDimensions['height'])) {
                return [(int) $trueDimensions['width'], (int) $trueDimensions['height']];
            }
        }
        return [0, 0];
    }

    private static function wpc_hard_crop_img($src, $class)
    {
        if (!class_exists('wps_ic_image_sizing') || !function_exists('wp_get_attachment_metadata')
            || !preg_match('/-\d{1,5}x\d{1,5}\.[a-z0-9]{3,4}(?:[?#&]|$)/i', (string) $src)) {
            return false;
        }
        $att = wpc_image_attachment_for($src, (string) $class);
        return $att > 0 && wps_ic_image_sizing::hardCropSrc($src, wp_get_attachment_metadata($att));
    }

    public function rewriteSrcset($original_img_tag, $srcset)
    {
        $extraSet = self::extra_image_srcset($srcset, $hasExtra);
        if ($hasExtra) {
            return $extraSet;
        }
        if (empty($srcset)) {
            return $srcset;
        }

        $rightSized = !empty($original_img_tag['right_sized']);
        if (self::$isMobile && !$rightSized) {

            return '';
        }

        $newSrcSet = '';

        if ($rightSized) {
            $srcset_links = [wpc_srcset_entries($srcset)];
        } else {
            preg_match_all('/((https?\:\/\/|\/\/)[^\s]+\S+\.(' . (function_exists('wpc_image_extension_pattern') ? wpc_image_extension_pattern('jpg|jpeg|png|gif|svg|webp') : 'jpg|jpeg|png|gif|svg|webp') . '))\s(\d{1,5}+[wx])/si', $srcset, $srcset_links);
        }

        $maxWidthMatches = [];
        if (!empty($original_img_tag['original_tags']['sizes'])) {
            preg_match('/max-width:\s*(\d+)px/si', $original_img_tag['original_tags']['sizes'], $maxWidthMatches);
        }

        $largestWidth = 0;
        $largestSrc = '';

        if (!empty($srcset_links[0])) {
            foreach ($srcset_links[0] as $srcsetItem) {
                $parts = preg_split('/\s+/', trim($srcsetItem));
                if (count($parts) < 2) continue;

                $url = trim($parts[0]);
                $w = trim($parts[1]);

                if (strpos($w, 'w') !== false) {
                    $wi = (int)str_replace('w', '', $w);
                    if ($wi > $largestWidth) {
                        $largestWidth = $wi;
                        $largestSrc = $url;
                    }
                }
            }
        }

        $originalSrc = $original_img_tag['original_src'] ?? '';

        $originalLooksResized = false;
        $originalWidthFromName = 0;

        if (!empty($originalSrc)) {
            if (preg_match('/-(\d{1,5})x(\d{1,5})\.(jpg|jpeg|png|gif|webp)$/i', $originalSrc, $m)) {
                $originalLooksResized = true;
                $originalWidthFromName = (int)$m[1];
            }
        }

        $fullSrc = $originalSrc;

        if (!empty($largestSrc)) {
            if (empty($fullSrc)) {
                $fullSrc = $largestSrc;
            } elseif ($originalLooksResized) {
                $fullSrc = $largestSrc;
            } elseif ($originalWidthFromName > 0 && $largestWidth > $originalWidthFromName) {
                $fullSrc = $largestSrc;
            }
        }

        if ($fullSrc !== '' && $largestSrc !== ''
            && ((!empty($original_img_tag['original_tags']['class'])
                && self::wpc_hard_crop_img($originalSrc, (string) $original_img_tag['original_tags']['class']))
                || self::wpc_nw_crop_kept($originalSrc))) {
            $fullSrc = '';
        }

        $retina_native_w = (int) $largestWidth;

        if (!apply_filters('wpc_retina_clamp_enabled', true)) {
            $retina_native_w = 0;
        }

        if (!empty($srcset_links[0])) {
            $hasXDescriptor = false;

            foreach ($srcset_links[0] as $i => $srcsetItem) {

                $parts = preg_split('/\s+/', trim($srcsetItem));
                if (count($parts) < 2) continue;

                $srcset_url = trim($parts[0]);
                $srcset_width = trim($parts[1]);
                if (function_exists('wpc_image_extra_source') && wpc_image_extra_source($srcset_url)) {
                    $newSrcSet .= self::extra_image_url($srcset_url) . ' ' . $srcset_width . ', ';
                    continue;
                }

                $webp = '/wp:' . self::$webp;
                if (self::isExcludedFrom('webp', $srcset_url)) {
                    $webp = '';
                }

                if (self::isExcludedLink($srcset_url)) {
                    $newSrcSet .= $srcset_url . ' ' . $srcset_width . ', ';
                    continue;
                }

                $isXDescriptor = (strpos($srcset_width, 'x') !== false);

                if ($isXDescriptor) {
                    $hasXDescriptor = true;
                    $width_val = (int)str_replace('x', '', $srcset_width);
                    $extension = 'x';
                } else {
                    $width_val = (int)str_replace('w', '', $srcset_width);
                    $extension = 'w';
                }

                if (strpos($srcset_url, self::$zoneName) !== false) {
                    $newSrcSet .= $srcset_url . ' ' . $width_val . $extension . ', ';
                    continue;
                }

                if (strpos($srcset_url, '.svg') !== false) {
                    $newSrcSet .= wpc_asset_zone_url(self::$zoneName, 'm:0', self::reformatUrl($srcset_url), $srcset_url) . ' ' . $width_val . $extension . ', ';
                    continue;
                }

                if ($isXDescriptor) {
                    $isRetina = ($width_val >= 2) ? '1' : '0';

                    $webpFull = '/wp:' . self::$webp;
                    if (!empty($fullSrc) && self::isExcludedFrom('webp', $fullSrc)) {
                        $webpFull = '';
                    }

                    $rewriteUrl = !empty($fullSrc) ? $fullSrc : $srcset_url;

                    $newSrcSet .= self::$apiUrl . '/r:' . $isRetina . $webpFull . '/w:1/u:' . self::uForCdn($rewriteUrl) . ' ' . $width_val . 'x, ';
                    continue;
                }

                $width_url = $width_val;
                $srcsetWidthExtension = $width_val . 'w';

                $requestWidth = $rightSized && !self::isExcludedFrom('adaptive', $srcset_url)
                    ? $width_url : self::getCurrentMaxWidth($width_url, self::isExcludedFrom('adaptive', $srcset_url));
                $newSrcSet .= self::$apiUrl . '/r:0' . $webp . '/w:' . $requestWidth . '/u:' . self::uForCdn($srcset_url) . ' ' . $srcsetWidthExtension . ', ';

                if (!$rightSized && wpc_retina_on(self::$settings, 'retina-in-srcset') && !empty($fullSrc)) {
                    $retinaWidth = (int)$width_url * 2;

                    if ($retina_native_w <= 0 || $retinaWidth <= $retina_native_w) {
                        $newSrcSet .= self::$apiUrl . '/r:1' . $webp . '/w:' . self::getCurrentMaxWidth($retinaWidth, self::isExcludedFrom('adaptive', $fullSrc)) . '/u:' . self::uForCdn($fullSrc) . ' ' . ($retinaWidth . 'w') . ', ';
                    }
                }
            }

            if (!$hasXDescriptor && !empty($maxWidthMatches[1]) && (int)$maxWidthMatches[1] >= 480 && !empty($fullSrc)) {

                $webp = '/wp:' . self::$webp;
                if (self::isExcludedFrom('webp', $fullSrc)) {
                    $webp = '';
                }

                if (($retina_native_w <= 0 || 480 <= $retina_native_w)
                    && apply_filters('wpc_inject_480', true, $fullSrc)) {
                    $newSrcSet .= self::$apiUrl . '/r:0' . $webp . '/w:480/u:' . self::uForCdn($fullSrc) . ' 480w, ';
                }

                if (wpc_retina_on(self::$settings, 'retina-in-srcset') && ($retina_native_w <= 0 || 960 <= $retina_native_w)
                    && apply_filters('wpc_inject_960', true, $fullSrc)) {
                    $newSrcSet .= self::$apiUrl . '/r:1' . $webp . '/w:960/u:' . self::uForCdn($fullSrc) . ' 960w, ';
                }
            }

            $newSrcSet = rtrim($newSrcSet);
            $newSrcSet = rtrim($newSrcSet, ',');

            return $newSrcSet;
        }

        return $srcset;
    }

    public function replace_with_480w($srcset)
    {

        if (!apply_filters('wpc_inject_480', true, $srcset)) {
            return $srcset;
        }

        if (preg_match('/\s480w/', $srcset)) {
            return $srcset;
        }

        preg_match_all('/w:(\d+)/si', $srcset, $w_matches); 
        preg_match_all('/(\S+)\s(\d+)w/si', $srcset, $srcset_matches); 

        $w_widths = array_map('intval', $w_matches[1]); 
        $srcset_widths = array_map('intval', $srcset_matches[2]);

        $nearest = null;
        foreach ($srcset_widths as $width) {
            if ($width > 480 && ($nearest === null || $width < $nearest)) {
                $nearest = $width;
            }
        }

        $nearest_w = null;
        foreach ($w_widths as $w_width) {
            if ($w_width > 480 && ($nearest_w === null || $w_width < $nearest_w)) {
                $nearest_w = $w_width;
            }
        }

        if ($nearest !== null) {
            preg_match('/(.*\s)' . $nearest . 'w/', $srcset, $matches);
            if (!empty($matches)) {
                $url_pattern = $matches[1];

                $new_480w_entry = $url_pattern . '480w';

                $srcset = str_replace($url_pattern . $nearest . 'w', $new_480w_entry . ', ' . $url_pattern . $nearest . 'w', $srcset);
            }
        }

        if ($nearest_w !== null) {

            preg_match('/(.*w:)' . $nearest_w . '(.*)/', $srcset, $url_matches);
            if (!empty($url_matches)) {
                $before_w = $url_matches[1];
                $after_w = $url_matches[2];

                $new_url = str_replace('w:' . $nearest_w, 'w:480', $url_matches[0]);

                $parts = explode($url_matches[0], $srcset, 2);
                $srcset = $parts[0] . $new_url . ', ' . $url_matches[0] . (isset($parts[1]) ? $parts[1] : '');
            }
        }

        return $srcset;
    }

    public function cdnSrcsetOnly($srcset)
    {
        if (empty($srcset)) {
            return $srcset;
        }

        $parts = wpc_srcset_entries($srcset);
        $rebuilt = [];

        foreach ($parts as $candidate) {
            if (empty($candidate)) {
                continue;
            }

            if (!preg_match('/^\s*(\S+)(?:\s+(.+))?\s*$/', $candidate, $m)) {
                $rebuilt[] = $candidate;
                continue;
            }

            $url = trim($m[1]);
            $descriptor = !empty($m[2]) ? trim($m[2]) : '';
            if (function_exists('wpc_image_extra_source') && wpc_image_extra_source($url)) {
                $rebuilt[] = trim(self::extra_image_url($url) . ' ' . $descriptor);
                continue;
            }

            if (strpos($url, self::$zoneName) !== false) {
                $rebuilt[] = trim($url . ' ' . $descriptor);
                continue;
            }

            if ($this->defaultExcluded($url) || self::isExcluded($url) || self::isExcludedFrom('cdn', $url)) {
                $rebuilt[] = trim($url . ' ' . $descriptor);
                continue;
            }

            if (!self::isImage($url)) {
                $rebuilt[] = trim($url . ' ' . $descriptor);
                continue;
            }

            if ((self::$externalUrlEnabled == 'false' || self::$externalUrlEnabled == '0') && !self::imageUrlMatchingSiteUrl($url)) {
                $rebuilt[] = trim($url . ' ' . $descriptor);
                continue;
            }

            if (stripos($url, '.svg') !== false) {
                $cdnUrl = wpc_asset_zone_url(self::$zoneName, 'm:0', self::reformatUrl($url), $url);
            } else {
                $webp = '/wp:' . self::$webp;
                if (self::isExcludedFrom('webp', $url)) {
                    $webp = '';
                }

                $cdnUrl = self::$apiUrl
                    . '/r:' . self::$isRetina
                    . $webp
                    . '/w:' . self::getCurrentMaxWidth(1, self::isExcludedFrom('adaptive', $url))
                    . '/u:' . self::uForCdn($url);
            }

            $rebuilt[] = trim($cdnUrl . ' ' . $descriptor);
        }

        return implode(', ', $rebuilt);
    }

}

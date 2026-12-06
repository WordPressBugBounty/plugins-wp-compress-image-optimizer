<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cdn/negotiated-delivery.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


if (!defined('ABSPATH')) exit;

class WPC_Negotiated_Delivery
{

    const EMISSION_READY = true;

    
    const MARK = 'data-wpc-nd';

    



    private static $img_index = 0;


    private static $jpeg_mode = false;

    private static $plain = null;

    private static $authorCropSets = [];

    

    private static $imageSizing = null;

    

    private static $lazyVerdict = null;

    
    private static $walkDeviceHidden = [];
    
    private static $walkPosition = 0;
    
    private static $walkHiddenReason = '';

    





    private static $modeb_test = false;


    public static function emission_ready()
    {

        if (defined('WPC_NEGOTIATED_GA')) return (bool) WPC_NEGOTIATED_GA;
        if (function_exists('get_option')) {

            $o = get_option('wpc_negotiated_ga', null);
            if ($o !== null && $o !== false && $o !== '') {
                return ($o === '1' || $o === 1 || $o === true);
            }


            if (defined('WPS_IC_SETTINGS')) {
                $s = get_option(WPS_IC_SETTINGS);
                if (is_array($s) && isset($s['wpc_nextgen']) && $s['wpc_nextgen'] !== '') {
                    $ng = strtolower((string) $s['wpc_nextgen']);
                    if (class_exists('WPC_Delivery_Resolver') && method_exists('WPC_Delivery_Resolver', 'cohort_mode')) {
                        $cohort_ng = WPC_Delivery_Resolver::cohort_mode($s);
                        if ($cohort_ng !== '') $ng = $cohort_ng;
                    }
                    if ($ng === 'off') return false;
                    if ($ng === 'webp' || $ng === 'avif' || $ng === 'auto') return true;
                }
            }
        }
        
        return self::EMISSION_READY;
    }


    public static function test_force_mode()
    {
        static $resolved = false, $mode = null;
        if ($resolved) return $mode;
        $resolved = true;
        if (!function_exists('get_option') || empty($_GET['wpc_delivery'])) return $mode;
        $enabled = (defined('WPC_DELIVERY_TEST_MODE') && WPC_DELIVERY_TEST_MODE);
        if (!$enabled) {
            $o = get_option('wpc_delivery_test_mode', '');
            $enabled = ($o === '1' || $o === 1 || $o === true);
        }
        if (!$enabled) return $mode;
        $m = strtolower(preg_replace('/[^a-z]/', '', (string) $_GET['wpc_delivery']));
        if (in_array($m, ['edge', 'legacy', 'natural', 'modeb'], true)) $mode = $m;
        return $mode;
    }

    






    public static function cdn_images_enabled($s = null)
    {
        if ($s === null) {
            if (!function_exists('get_option') || !defined('WPS_IC_SETTINGS')) return false;
            $s = get_option(WPS_IC_SETTINGS);
        }
        if (!is_array($s) || empty($s['serve']) || !is_array($s['serve'])) return false;
        if (!self::serve_formats_split($s) && array_key_exists('jpg', $s['serve'])) {
            return (string) $s['serve']['jpg'] === '1';
        }
        foreach (['jpg', 'png', 'gif', 'svg'] as $k) {
            if (isset($s['serve'][$k]) && (string) $s['serve'][$k] === '1') return true;
        }
        return false;
    }

    
    public static function cdn_format_enabled($ext, $s = null)
    {
        if ($s === null) {
            if (!function_exists('get_option') || !defined('WPS_IC_SETTINGS')) return false;
            $s = get_option(WPS_IC_SETTINGS);
        }
        $ext = strtolower((string) $ext);
        if ($ext === 'jpeg') $ext = 'jpg';
        if (!in_array($ext, ['jpg', 'png', 'gif', 'svg'], true)) return false;
        if (!self::cdn_images_enabled($s)) return false;
        if (!self::serve_formats_split($s)) return true;
        return isset($s['serve'][$ext]) && (string) $s['serve'][$ext] === '1';
    }

    public static function images_master_readers_on()
    {
        if (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('images_master_readers') !== 1) return false;
        return !function_exists('apply_filters') || apply_filters('wpc_images_master_readers', true) !== false;
    }

    public static function image_lane_on($s = null)
    {
        if ($s === null) {
            if (!function_exists('get_option') || !defined('WPS_IC_SETTINGS')) return false;
            $s = get_option(WPS_IC_SETTINGS);
        }
        if (self::images_master_readers_on()) return self::cdn_images_enabled($s);
        if (!is_array($s) || empty($s['serve']) || !is_array($s['serve'])) return false;
        foreach (['jpg', 'png', 'gif', 'svg'] as $k) {
            if (!empty($s['serve'][$k])) return true;
        }
        return false;
    }

    public static function serve_lane_on($s)
    {
        if (!is_array($s) || empty($s['serve']) || !is_array($s['serve'])) return false;
        if (!self::images_master_readers_on()) {
            foreach ($s['serve'] as $v) {
                if ($v == '1') return true;
            }
            return false;
        }
        if (self::cdn_images_enabled($s)) return true;
        foreach ($s['serve'] as $k => $v) {
            if (in_array($k, ['jpg', 'png', 'gif', 'svg'], true)) continue;
            if ($v == '1') return true;
        }
        return false;
    }

    public static function mirror_images_master($options)
    {
        if (!is_array($options)) return $options;
        $v = (isset($options['serve']['jpg']) && (string) $options['serve']['jpg'] === '1') ? '1' : '0';
        foreach (['png', 'gif', 'svg'] as $k) {
            $options['serve'][$k] = $v;
        }
        unset($options['serve_formats_split']);
        return $options;
    }

    public static function stamp_formats_split($options)
    {
        if (!is_array($options)) return $options;
        if (self::serve_formats_differ($options)) {
            $options['serve_formats_split'] = '1';
        } else {
            unset($options['serve_formats_split']);
        }
        return $options;
    }

    public static function serve_formats_differ($s)
    {
        $values = [];
        foreach (['jpg', 'png', 'gif', 'svg'] as $k) {
            $values[] = (is_array($s) && isset($s['serve'][$k]) && (string) $s['serve'][$k] === '1') ? '1' : '0';
        }
        return count(array_unique($values)) > 1;
    }

    public static function serve_formats_split($s)
    {
        if (!is_array($s)) return false;
        if (isset($s['serve_formats_split']) && (string) $s['serve_formats_split'] === '1') return true;
        return function_exists('is_multisite') && is_multisite() && self::serve_formats_differ($s);
    }

    public static function is_active()
    {
        if (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL) return false;

        
        if (is_admin()) return false;
        if (defined('DOING_AJAX') && DOING_AJAX) return false;
        if (defined('DOING_CRON') && DOING_CRON) return false;
        if (function_exists('is_feed') && is_feed()) return false;
        if (function_exists('amp_is_request') && amp_is_request()) return false;
        if (function_exists('is_amp_endpoint') && is_amp_endpoint()) return false;
        if (defined('REST_REQUEST') && REST_REQUEST) return false;

        
        
        $forced = self::test_force_mode();
        if ($forced === 'edge' || $forced === 'modeb') return self::cdn_host() !== '';
        if ($forced !== null)   return false;

        
        if (!self::cdn_images_enabled()) return false;

        if (!self::emission_ready()) return false;

        
        if (!apply_filters('wpc_negotiated_delivery_enabled', true)) return false;


        if (function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed()) return false;

        
        if (!class_exists('WPC_Delivery_Resolver')) return false;
        return WPC_Delivery_Resolver::resolve() === WPC_Delivery_Resolver::TIER_CDN_EDGE;
    }


    public static function is_active_jpeg()
    {
        if (defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL) return false;

        
        if (is_admin()) return false;
        if (defined('DOING_AJAX') && DOING_AJAX) return false;
        if (defined('DOING_CRON') && DOING_CRON) return false;
        if (function_exists('is_feed') && is_feed()) return false;
        if (function_exists('amp_is_request') && amp_is_request()) return false;
        if (function_exists('is_amp_endpoint') && is_amp_endpoint()) return false;
        if (defined('REST_REQUEST') && REST_REQUEST) return false;

        
        $forced = self::test_force_mode();
        if ($forced === 'natural') return self::cdn_host() !== '';
        if ($forced !== null)      return false;

        
        if (!apply_filters('wpc_negotiated_delivery_enabled', true)) return false;
        if (!apply_filters('wpc_jpeg_natural_enabled', true)) return false;

        if (!class_exists('WPC_Delivery_Resolver')) return false;
        if (!function_exists('get_option') || !defined('WPS_IC_SETTINGS')) return false;
        $s = get_option(WPS_IC_SETTINGS);
        if (!is_array($s)) return false;

        
        if (!self::cdn_images_enabled($s)) return false;

        
        if (WPC_Delivery_Resolver::effective_ceiling($s) !== 'off') return false;

        
        if (empty($s['live-cdn']) || (string) $s['live-cdn'] !== '1') return false;

        
        if (function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed()) return false;

        
        
        $v = WPC_Delivery_Resolver::resolve_verbose();
        return is_array($v) && isset($v['verify']['cdn']['ok']) && $v['verify']['cdn']['ok'] === true;
    }


    public static function cdn_host(&$inputs = null)
    {
        return function_exists('wpc_cdn_host') ? (string) wpc_cdn_host($inputs) : '';
    }

    




    public static function edge_origin_active()
    {
        if (!class_exists('WPC_Delivery_Resolver')) return false;
        $rv = WPC_Delivery_Resolver::resolve_verbose();
        return is_array($rv) && isset($rv['tier'], $rv['redirect_target'])
            && (int) $rv['tier'] === WPC_Delivery_Resolver::TIER_CDN_EDGE
            && $rv['redirect_target'] === 'origin';
    }

    




    public static function rewrite_buffer($html, $imageSizing = null, $lazyVerdict = null)
    {
        self::$authorCropSets = [];
        self::$imageSizing = ($imageSizing instanceof wps_ic_image_sizing) ? $imageSizing : null;
        self::$lazyVerdict = ($lazyVerdict instanceof wps_ic_lazy_verdict) ? $lazyVerdict : null;
        try {
            
            if (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'dontRunif')
                && !wps_cdn_rewrite::dontRunif()) {
                return $html;
            }


            if (!empty($_POST['action'])) {
                return $html;
            }

            
            self::$img_index = 0;


            self::$jpeg_mode = (!self::is_active() && self::is_active_jpeg());


            self::$modeb_test = (self::test_force_mode() === 'modeb') || self::edge_origin_active();

            self::$plain = null;
            self::$plain = self::plain_now();

            
            
            self::$walkDeviceHidden = function_exists('wpc_device_hidden_image_set')
                ? wpc_device_hidden_image_set(self::$lazyVerdict === null ? $html : self::$lazyVerdict->imageReadDocument($html), function_exists('wpc_ua_is_mobile') ? (bool) wpc_ua_is_mobile() : false) : [];

            
            $picture_stash = [];
            $original = $html;
            $html = preg_replace_callback('/<noscript\b[^>]*>.*?<\/noscript>/is', function ($m) use (&$picture_stash) {
                $i = '___WPCND_NOSCRIPT_' . count($picture_stash) . '___';
                $picture_stash[$i] = $m[0];
                return $i;
            }, $html);
            $html = is_string($html) ? preg_replace_callback('/<picture\b[^>]*>.*?<\/picture>/is', function ($m) use (&$picture_stash) {
                $i = '___WPCND_PICTURE_' . count($picture_stash) . '___';
                $picture_stash[$i] = $m[0];
                return $i;
            }, $html) : null;
            if (!is_string($html)) {
                return $original;
            }

            
            
            
            
            $lazyVerdict = self::lazyVerdictOwner();
            if ($lazyVerdict !== null) {
                $lazyVerdict->startDocumentWalk();
            }

            
            $pattern = '___WPCND_(?:NOSCRIPT|PICTURE)_\d+___|(?<![\\"\'])' . wps_rewriteLogic::IMG_TAG;
            if ($lazyVerdict !== null) { $pattern = $lazyVerdict->imageScanPattern($pattern); }
            $walked = preg_replace_callback('~' . $pattern . '~i', function ($m) use ($lazyVerdict, $picture_stash) {
                $tag = $lazyVerdict !== null ? $lazyVerdict->imageTag($m[0]) : $m[0];
                if ($tag !== $m[0]) {
                    self::$walkHiddenReason = $lazyVerdict->hiddenReason($tag, self::$walkDeviceHidden);
                    self::$walkPosition = $lazyVerdict->takeDocumentPosition($tag, self::$walkHiddenReason);
                    $facts = self::rewrite_one_img($tag, true);
                    if (is_array($facts)) {
                        $lazyVerdict->noteImageRead($m[0], $facts);
                        $lazyVerdict->noteSliderNegotiated($m[0], self::$walkPosition);
                    }
                    return $m[0];
                }
                if ($m[0][0] === '_') {
                    if ($lazyVerdict !== null && isset($picture_stash[$m[0]])) {
                        $block = strtr($picture_stash[$m[0]], $picture_stash);
                        $block = $lazyVerdict->imageReadDocument($block);
                        if (preg_match_all('/(?<![\\"\'])' . wps_rewriteLogic::IMG_TAG . '/i', $block, $stashedImages)) {
                            foreach ($stashedImages[0] as $stashedImage) {
                                $lazyVerdict->takeDocumentPosition($stashedImage, $lazyVerdict->hiddenReason($stashedImage, self::$walkDeviceHidden));
                            }
                        }
                    }
                    return $m[0];
                }
                self::$walkHiddenReason = $lazyVerdict !== null ? $lazyVerdict->hiddenReason($m[0], self::$walkDeviceHidden) : '';
                self::$walkPosition = $lazyVerdict !== null ? $lazyVerdict->takeDocumentPosition($m[0], self::$walkHiddenReason) : 0;
                try {
                    $rewritten = self::rewrite_one_img($m[0]);
                } catch (\Throwable $e) {
                    $rewritten = $m[0];
                }
                if ($lazyVerdict !== null && $rewritten !== $m[0] && strpos($rewritten, self::MARK) !== false) {
                    $lazyVerdict->noteNegotiatedImage(self::$walkPosition);
                }
                return $rewritten;
            }, $html);
            if (!is_string($walked)) {
                if ($lazyVerdict !== null) {
                    $lazyVerdict->abandonDocumentWalk();
                }
                return $original;
            }
            $html = $walked;

            if (!empty($picture_stash)) {
                $html = strtr($html, $picture_stash);
            }


            return $html;
        } catch (\Throwable $e) {
            error_log('[WPC NegotiatedDelivery] rewrite_buffer error — passthrough: ' . $e->getMessage());
            if (isset($lazyVerdict) && $lazyVerdict !== null) {
                $lazyVerdict->abandonDocumentWalk();
            }
            return isset($original) ? $original : $html;
        } finally {
            self::$plain = null;
        }
    }

    
    private static function lazyVerdictOwner()
    {
        if (self::$lazyVerdict !== null) {
            return self::$lazyVerdict;
        }
        return class_exists('wps_ic_lazy_verdict') ? wps_ic_lazy_verdict::forRequest() : null;
    }

    
    private static function highWithinCap($lazyVerdict, $tag, $imageUrl)
    {
        return !class_exists('wps_cdn_rewrite') || wps_cdn_rewrite::first_n_high_allowed($lazyVerdict, $tag, $imageUrl);
    }

    



    private static function rewrite_one_img($tag, $readOnly = false)
    {
        $excluded = class_exists('wps_rewriteLogic') && wps_rewriteLogic::isExcludedImageTag($tag, $readOnly);
        if ($excluded && !$readOnly) {
            return $tag;
        }
        $attrs = self::parse_attrs($tag);
        $src = trim($attrs['src'] ?? '');
        $metaless_on = !self::$jpeg_mode && self::metaless_enabled();
        $native_source = false;
        $host = $metaless_on && $src !== '' && strpos($tag, self::MARK) === false ? self::cdn_host() : null;
        $source = $host !== null ? self::metaless_upload_source($src, $host, $native_source) : '';

        if (!$native_source && class_exists('wps_rewriteLogic')) {
            $extraImage = wps_rewriteLogic::extra_image_tag($tag, $hasExtra);
            if ($hasExtra) {
                return $extraImage;
            }
        }
        if (strpos($tag, self::MARK) !== false) return $tag;
        if ($src === '' || (class_exists('wps_ic_lazy_verdict') && !wps_ic_lazy_verdict::isImageAddress($src))) return $tag;

        
        if (stripos($src, 'data:') === 0) return $tag;
        if (preg_match('/\.(svg|svgz|gif|ico)(\?|$)/i', $src)) return $tag;
        $host = $host ?? self::cdn_host();
        $local = !($host !== '' && strpos($src, $host) !== false) && (!preg_match('#//#', $src) || self::is_local($src));
        if (!$local && !$metaless_on) return $tag;
        if (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'isExcluded')
            && wps_cdn_rewrite::isExcluded('cdn', $src)) return $tag;

        foreach (['data-src', 'data-srcset', 'data-cp-src', 'data-oi', 'data-interchange', 'data-mk-image-src-set'] as $k) {
            if (isset($attrs[$k])) return $tag;
        }
        $cls = isset($attrs['class']) ? $attrs['class'] : '';
        
        
        
        if (class_exists('wps_ic_lazy_verdict') && wps_ic_lazy_verdict::classOptsOutOfNegotiation($cls)) return $tag;

        if (!$local && $source === '') return $tag;
        $lookup = $local ? $src : $source;
        $att = self::attachment_id($lookup, $cls);
        $legacy_attachment = $local && $att > 0;
        if ($att <= 0 && $source !== '' && $source !== $lookup) {
            $att = self::attachment_id($source, $cls);
        }
        if ($att > 0 && class_exists('WPC_Modern_Delivery') && method_exists('WPC_Modern_Delivery', 'is_processable')
            && !WPC_Modern_Delivery::is_processable($att)) return $tag;

        $meta = $att > 0 && function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($att) : false;
        if (!is_array($meta) || empty($meta['file'])) {
            return $source === '' ? $tag : self::build_negotiated_img($tag, $attrs, 0, [], $readOnly, $source, $excluded);
        }
        if (!$legacy_attachment) return $tag;

        return self::build_negotiated_img($tag, $attrs, $att, $meta, $readOnly, '', $excluded);
    }

    private static function attachment_id($src, $class)
    {
        if (class_exists('WPC_Modern_Delivery') && method_exists('WPC_Modern_Delivery', 'resolve_attachment_id')) {
            return (int) WPC_Modern_Delivery::resolve_attachment_id($src, $class);
        }
        return (int) wps_rewriteLogic::wpc_att_id($src);
    }

    private static function metaless_enabled()
    {
        return !(defined('WPC_NEGOTIATED_KILL') && WPC_NEGOTIATED_KILL)
            && function_exists('wpc_policy_cohort') && wpc_policy_cohort('nd_metaless_ladder') === 1;
    }

    private static function metaless_upload_source($src, $host, &$native_source = null)
    {
        $zones = [strtolower($host), strtolower((string) get_option('ic_cdn_zone_name', ''))];
        $parts = parse_url($src);
        if (!is_array($parts) || empty($parts['path'])) return '';
        $zoned = !empty($parts['host']) && in_array(strtolower($parts['host']), $zones, true);
        if ($zoned && preg_match('~^(?:https?:)?//[^/]+/(?:[a-z]{1,3}:[^/?#]+/)*(?:u|a):(.+)$~i', $src, $wrapped)) {
            $src = $wrapped[1];
            $parts = parse_url($src);
            if (!is_array($parts) || empty($parts['path'])) return '';
            $zoned = !empty($parts['host']) && in_array(strtolower($parts['host']), $zones, true);
        }
        if ((!$zoned && !self::is_local($src))
            || (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), ['http', 'https'], true))
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) return '';

        $hint = [];
        if (isset($parts['query']) && (!$zoned || !preg_match('/^(?:_wpc_m=r&_redirect_target=origin(?:&src=(jpe?g|png|webp))?|src=(jpe?g|png|webp))$/D',
            $parts['query'], $hint))) return '';
        if (!isset($parts['host']) && strpos($parts['path'], '/') !== 0) {
            $src = rtrim(site_url(), '/') . '/' . $src;
        }
        $file = self::uploads_relative($src);
        if ($file === '' || strpbrk(rawurldecode($file), "\\\0") !== false || wpc_path_has_dot_segment(rawurldecode($file))) return '';
        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : wp_upload_dir();
        $source = rtrim($up['baseurl'], '/') . '/' . $file;
        $format = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
        if ($zoned && in_array($format, ['webp', 'avif'], true)) {
            $source = self::native_upload_source($source, $format, $hint[2] ?? $hint[1] ?? '');
            $native_source = $source !== '';
        }
        return $source;
    }

    private static function native_upload_source($source, $format, $hint)
    {
        $stem = substr($source, 0, -(strlen($format) + 1));
        $full = preg_replace('/-\d+w$/i', '', $stem);
        $stems = $full === $stem ? [$stem] : [$stem, $full, $full . '-scaled'];
        foreach ($stems as $candidate) {
            $path = rawurldecode(wpc_nextgen_url_to_path($candidate . '.' . $format));
            if ($path === '') continue;
            if ($hint !== '') {
                $source_path = substr($path, 0, -(strlen($format) + 1)) . '.' . $hint;
                if (@is_file($source_path)) return $candidate . '.' . $hint;
                continue;
            }
            $owner = wpc_nextgen_rival_source($path);
            if ($owner !== '') {
                $ext = pathinfo($owner, PATHINFO_EXTENSION);
                return preg_match('/^(?:jpe?g|png)$/i', $ext) ? $candidate . '.' . $ext : '';
            }
            $webp = substr($path, 0, -(strlen($format) + 1)) . '.webp';
            if (@is_file($webp)) return $candidate . '.webp';
        }
        return $hint !== '' && $full === $stem ? $stem . '.' . $hint : '';
    }

    public static function metaless_source($tag)
    {
        if (strpos($tag, self::MARK . '=') === false || !self::metaless_enabled()) {
            return null;
        }
        return wps_rewriteLogic::ownAttribute($tag, self::MARK);
    }

    private static function authorCropSetKey($value)
    {
        $value = preg_replace('/\s+/', ' ', trim($value));
        return preg_replace('/\s*,\s*/', ',', $value);
    }

    public static function mask_metaless_urls($html, array &$held)
    {
        $maskCropSets = self::$authorCropSets !== [] && strpos($html, self::MARK) !== false;
        $maskMetaless = strpos($html, self::MARK . '=') !== false && self::metaless_enabled();
        if (!$maskCropSets && !$maskMetaless) {
            return $html;
        }
        $hold = static function ($value) use (&$held) {
            $key = "\x1Fnd" . count($held) . "\x1F";
            $held[$key] = $value;
            return $key;
        };
        if ($maskCropSets) {
            $imageCropSets = [];
            $html = preg_replace_callback('~' . wps_rewriteLogic::openTag('img') . '~i', static function ($match) use ($hold, &$imageCropSets) {
                $tag = $match[0];
                if (strpos($tag, self::MARK) === false || wps_rewriteLogic::tagAttribute($tag, self::MARK) === null) {
                    return $tag;
                }
                $attribute = wps_rewriteLogic::tagAttribute($tag, 'srcset');
                $key = self::authorCropSetKey($attribute['raw'] ?? '');
                if (!isset(self::$authorCropSets[$key])) {
                    return $tag;
                }
                $imageCropSets[$key] = true;
                return substr_replace($tag, $hold($attribute['raw']), $attribute['value_at'], strlen($attribute['raw']));
            }, $html) ?? $html;
            if ($imageCropSets !== [] && strpos($html, 'wpc-lcp-img-preload') !== false) {
                $html = preg_replace_callback('~' . wps_rewriteLogic::openTag('link') . '~i', static function ($match) use ($hold, $imageCropSets) {
                    $tag = $match[0];
                    if (!preg_match('/^wpc-lcp-img-preload(?:-\d+)?$/D', (string) wps_rewriteLogic::ownAttribute($tag, 'id'))) {
                        return $tag;
                    }
                    $attribute = wps_rewriteLogic::tagAttribute($tag, 'imagesrcset');
                    if (!isset($imageCropSets[self::authorCropSetKey($attribute['raw'] ?? '')])) {
                        return $tag;
                    }
                    return substr_replace($tag, $hold($attribute['raw']), $attribute['value_at'], strlen($attribute['raw']));
                }, $html) ?? $html;
            }
        }
        if (!$maskMetaless) {
            return $html;
        }
        if (!preg_match_all('~' . wps_rewriteLogic::openTag('img') . '~i', $html, $images)) return $html;
        $transform = '~https?://[^\s"\'<>]+/u:[^\s"\'<>]+~i';
        $preloads = [];
        $masked_images = [];
        $owned = ['src' => true, 'srcset' => true, 'data-wpc-fb' => true, self::MARK => true,
            'data-wpc-qw-src' => true, 'data-wpc-qw-srcset' => true];
        foreach ($images[0] as $tag) {
            if (self::metaless_source($tag) === null) continue;
            if (isset($masked_images[$tag])) continue;
            $masked = '';
            $offset = 0;
            foreach (wps_rewriteLogic::tagAttributes($tag) as $attr) {
                if (!isset($owned[strtolower($attr['name'])]) || $attr['raw'] === null || $attr['raw'] === '') continue;
                if (in_array(strtolower($attr['name']), ['src', 'srcset', 'data-wpc-qw-src', 'data-wpc-qw-srcset'], true)
                    && preg_match_all($transform, $attr['raw'], $urls)) {
                    foreach ($urls[0] as $url) {
                        if (!isset($preloads[$url])) $preloads[$url] = $hold($url);
                    }
                }
                $masked .= substr($tag, $offset, $attr['value_at'] - $offset) . $hold($attr['raw']);
                $offset = $attr['value_at'] + strlen($attr['raw']);
            }
            $masked_images[$tag] = $masked . substr($tag, $offset);
        }
        if ($masked_images === []) return $html;
        return preg_replace_callback('~' . wps_rewriteLogic::openTag('img|link') . '~i', static function ($m) use ($transform, $preloads, $masked_images) {
            if (stripos($m[0], '<img') === 0) return $masked_images[$m[0]] ?? $m[0];
            if ($preloads === []) return $m[0];
            return preg_replace_callback($transform, static function ($url) use ($preloads) {
                return $preloads[$url[0]] ?? $url[0];
            }, $m[0]) ?? $m[0];
        }, $html) ?? $html;
    }

    
    private static function ownerDims($src, $class, $offersOtherRungs, $style = '')
    {
        if (self::$imageSizing !== null) {
            return self::$imageSizing->dimsFor($src, $class, $offersOtherRungs, $style);
        }
        return class_exists('wps_ic_image_sizing') ? wps_ic_image_sizing::fileDims($src, $class, $offersOtherRungs, $style) : null;
    }

    

    private static function ownerSizes($src, $tagWidth, $tagHeight, $pageSizes, $srcset = null)
    {
        $owner = (self::$imageSizing !== null) ? self::$imageSizing
            : (class_exists('wps_ic_image_sizing') ? new wps_ic_image_sizing() : null);
        if ($owner === null) {
            return '';
        }
        $answer = $owner->sizesFor($src, $tagWidth, $tagHeight, $pageSizes, wps_ic_image_sizing::noShrink() ? $srcset : null);
        return (string) $answer['sizes'];
    }

    private static function metaless_rung_urls($tag, $attrs, $src)
    {
        $file = self::uploads_relative($src);
        $ext = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
        if (!wps_rewriteLogic::$zoneName || !wps_rewriteLogic::$apiUrl
            || $file === '' || !preg_match('/^(?:jpe?g|png|webp)$/', $ext)
            || ($ext === 'webp' ? !self::cdn_images_enabled(wps_rewriteLogic::$settings) : !wps_rewriteLogic::format_delivered($ext))) return [];

        $authored = trim($attrs['src']);
        $class = $attrs['class'] ?? '';
        $excludes = wps_rewriteLogic::$excludes_class ?? new wps_ic_excludes();
        if ($excludes->isAdaptiveExcluded($src, $class) || $excludes->isAdaptiveExcluded($authored, $class)
            || wps_rewriteLogic::isExcludedFromAny('adaptive', [$src, $authored])
            || wps_cdn_rewrite::isExcluded('cdn', $src) || wps_rewriteLogic::isExcludedFrom('cdn', $src)) return [];

        $webp_excluded = $excludes->isWebpExcluded($src, $class) || $excludes->isWebpExcluded($authored, $class)
            || wps_rewriteLogic::isExcludedFromAny('webp', [$src, $authored]);
        $width_hint = wps_ic_image_sizing::pixelValue($attrs['width'] ?? '');
        $picture_fallback = wps_rewriteLogic::$pictureWebpEnabled && !wps_rewriteLogic::wpc_picture_skip_img($tag)
            && (!wps_rewriteLogic::wpc_natural_nw() || !wps_rewriteLogic::wpc_nw_crop_kept($src));
        $urls = wps_rewriteLogic::lcpSrcsetUrls($src, $width_hint, true, $picture_fallback ? '0' : null, $webp_excluded, true);
        if ($webp_excluded) return $urls;
        foreach (array_keys($urls) as $width) {
            $named = wps_rewriteLogic::wpc_nw_url($src, $width, $ext);
            if ($named === null) continue;
            $url = self::build_natural_url(self::uploads_relative($named), ['file' => $file]);
            $path = (string) parse_url($url, PHP_URL_PATH);
            if ($path !== '' && wps_rewriteLogic::plain_path_on_disk($path) === true) $urls[$width] = $url;
        }
        return $urls;
    }

    



    private static function build_negotiated_img($tag, $attrs, $att, $meta, $readOnly = false, $metalessSource = '', $excluded = false)
    {
        $metaless = $metalessSource !== '';
        $owner = self::lazyVerdictOwner();
        if ($owner !== null && $owner->planKeepsLoading($tag)) { return $readOnly ? null : $tag; }
        $hardCrop = isset($attrs['src']) && class_exists('wps_ic_image_sizing') && wps_ic_image_sizing::hardCropSrc($attrs['src'], $meta);
        
        $entries = [];   
        $by_width = $metaless ? self::metaless_rung_urls($tag, $attrs, $metalessSource) : [];
        if (!empty($meta['sizes']) && is_array($meta['sizes'])) {
            foreach ($meta['sizes'] as $sz) {
                if (empty($sz['file']) || empty($sz['width'])) continue;


                if (!empty($sz['height']) && !empty($meta['width']) && !empty($meta['height'])
                    && function_exists('wp_image_matches_ratio')
                    && !wp_image_matches_ratio((int) $sz['width'], (int) $sz['height'], (int) $meta['width'], (int) $meta['height'])) {
                    continue;
                }
                $w = (int) $sz['width'];
                $url = self::build_natural_url((string) $sz['file'], $meta);
                if ($url === '') continue;
                $by_width[$w] = $url;
            }
        }
        
        if (!empty($meta['width']) && !empty($meta['file'])) {
            $full = self::build_natural_url(basename((string) $meta['file']), $meta);
            if ($full !== '') $by_width[(int) $meta['width']] = $full;
        }


        $ndFlatGraphic = function_exists('wpc_rung_flat_graphic') && !empty($meta['file']) && !empty($meta['width'])
            && wpc_rung_flat_graphic($meta['file'], $meta['width']);
        if (!empty($att) && !empty($meta['file']) && !$ndFlatGraphic) {
            $lv = get_post_meta((int) $att, 'ic_local_variants', true);
            if (is_array($lv) && !empty($lv)) {
                $up_pr   = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
                $base_pr = !empty($up_pr['basedir']) ? rtrim($up_pr['basedir'], '/') : '';
                $dir_pr  = (strpos($meta['file'], '/') !== false) ? substr($meta['file'], 0, strrpos($meta['file'], '/') + 1) : '';
                $stem_pr = preg_replace('/(-scaled)?\.[^.]+$/', '', basename((string) $meta['file']));
                $oext_pr = strtolower((string) pathinfo((string) $meta['file'], PATHINFO_EXTENSION));
                $seen_wh = [];
                foreach ($lv as $lk => $le) {
                    if (self::plain_now() && preg_match('/^(\d+)w(?:-[a-z0-9]+)?$/', (string) $lk, $nwm)) {
                        $nw = (int) $nwm[1];
                        if ($nw <= 0 || isset($by_width[$nw]) || $base_pr === '') continue;
                        $nw_close = false;
                        foreach (array_keys($by_width) as $ew) {
                            if ($ew > 0 && abs($ew - $nw) / $ew < 0.08) { $nw_close = true; break; }
                        }
                        if ($nw_close) continue;
                        $nw_base = $stem_pr . '-' . $nw . 'w';
                        foreach (['webp', 'avif'] as $nw_ext) {
                            if (@file_exists($base_pr . '/' . $dir_pr . $nw_base . '.' . $nw_ext)) {
                                $nw_url = self::build_natural_url($nw_base . '.' . $oext_pr, $meta);
                                if ($nw_url !== '') $by_width[$nw] = $nw_url;
                                break;
                            }
                        }
                        continue;
                    }
                    if (!preg_match('/^(\d+)x(\d+)(?:-[a-z0-9]+)?$/', (string) $lk, $am)) continue;
                    $aw = (int) $am[1];
                    $wh = $am[1] . 'x' . $am[2];
                    if ($aw <= 0 || isset($by_width[$aw]) || isset($seen_wh[$wh]) || $base_pr === '') continue;
                    
                    
                    if (!empty($meta['width']) && !empty($meta['height'])
                        && function_exists('wp_image_matches_ratio')
                        && !wp_image_matches_ratio($aw, (int) $am[2], (int) $meta['width'], (int) $meta['height'])) {
                        continue;
                    }
                    $seen_wh[$wh] = true;
                    $close_pr = false;
                    foreach (array_keys($by_width) as $ew) {
                        if ($ew > 0 && abs($ew - $aw) / $ew < 0.08) { $close_pr = true; break; }
                    }
                    if ($close_pr) continue;
                    $fbase_pr = $stem_pr . '-' . $wh;
                    $exts_pr  = self::$jpeg_mode ? [$oext_pr] : ['webp', 'avif'];
                    foreach ($exts_pr as $xt) {
                        if ($xt !== '' && @file_exists($base_pr . '/' . $dir_pr . $fbase_pr . '.' . $xt)) {
                            $u_pr = self::build_natural_url($fbase_pr . '.' . $xt, $meta);
                            if ($u_pr !== '') $by_width[$aw] = $u_pr;
                            break;
                        }
                    }
                }
            }
        }
        if (empty($by_width)) return $tag;

        


        $loading = isset($attrs['loading']) ? $attrs['loading'] : '';


        
        
        
        $retiredLadderReplaced = false;
        if (!$metaless && isset($attrs['sizes']) && $attrs['sizes'] !== '') {
            $ownWidthOrPageSizes = wps_ic_atf_observation::replace_retired_capped_ladder(
                $attrs['sizes'],
                isset($attrs['width']) ? $attrs['width'] : '',
                isset($attrs['srcset']) ? $attrs['srcset'] : ''
            );
            $retiredLadderReplaced = ($ownWidthOrPageSizes !== trim((string) $attrs['sizes']));
            if ($ownWidthOrPageSizes === '') {
                unset($attrs['sizes']);
            } else {
                $attrs['sizes'] = $ownWidthOrPageSizes;
            }
        }
        $wpc_lcp_sizes = '';
        $wpc_crit_sized = false;


        
        
        
        
        if (!$metaless && !empty($attrs['src'])) {
            $measured = self::ownerSizes((string) $attrs['src'],
                wps_ic_image_sizing::noShrink() ? wps_ic_image_sizing::pixelValue($attrs['width'] ?? '') : (isset($attrs['width']) ? (int) preg_replace('/\D/', '', (string) $attrs['width']) : 0),
                isset($attrs['height']) && class_exists('wps_ic_image_sizing') ? wps_ic_image_sizing::pixelValue($attrs['height']) : 0,
                isset($attrs['sizes']) ? (string) $attrs['sizes'] : '',
                isset($attrs['srcset']) ? (string) $attrs['srcset'] : '');
            if ($measured !== '') {
                $wpc_lcp_sizes = $measured;
                $wpc_crit_sized = true;
            }
        }        $ng_cls   = isset($attrs['class']) ? (string) $attrs['class'] : '';


        
        $ng_has_auto = isset($attrs['sizes']) && stripos((string) $attrs['sizes'], 'auto') !== false;
        $ng_confident = !preg_match('/\b(alignfull|alignwide|wp-block-cover|elementor|brz-|brxe-|et_pb)\b/i', $ng_cls)
            && (
                (function_exists('wpc_get_theme_content_width') && (int) wpc_get_theme_content_width() > 0)
                || $ng_has_auto
                || $wpc_crit_sized
            )
            && !$hardCrop
            && apply_filters('wpc_ideal_width_generator', true);
        if (!$readOnly && $ng_confident && !$ndFlatGraphic && !empty($meta['width']) && function_exists('wpc_v2_sized_trigger_queue')) {
            $ng_natural = (int) $meta['width'];
            $ng_cap     = (int) wpc_get_theme_content_width();


            $ng_sizes_eff = ($wpc_lcp_sizes !== '') ? $wpc_lcp_sizes
                : (isset($attrs['sizes']) ? (string) $attrs['sizes'] : '');
            $ng_targets = function_exists('wpc_v2_ideal_targets_from_sizes')
                ? wpc_v2_ideal_targets_from_sizes($ng_sizes_eff, $ng_cap)
                : [];
            $ng_targets = array_unique(array_map('intval', apply_filters('wpc_ideal_width_targets', $ng_targets, $attrs, $meta)));
            sort($ng_targets);
            $ng_boot = (string) get_option('wpc_nd_bootstrap_rungs', '1') === '1';
            $ng_zone = self::cdn_host();
            $ng_seen = [];
            foreach ($ng_targets as $tw) {
                if ($tw < 200 || $tw >= $ng_natural) continue;


                $ng_skip = false;
                foreach (array_merge(array_keys($by_width), $ng_seen) as $ew) {
                    if ($ew >= $tw && ($ew - $tw) / $tw < 0.08) { $ng_skip = true; break; }
                }
                if ($ng_skip) continue;
                $ng_seen[] = $tw;
                wpc_v2_sized_trigger_queue($att, $tw, $tw);


                if ($ng_boot && $ng_zone !== '' && !self::$jpeg_mode
                    && function_exists('wpc_v2_adaptive_variant_suffix')) {
                    $sfx_b = wpc_v2_adaptive_variant_suffix($tw, $meta);
                    if ($sfx_b !== '') {
                        $stem_b = preg_replace('/(-scaled)?\.[^.]+$/', '', basename((string) $meta['file']));
                        $u_b = self::build_natural_url($stem_b . $sfx_b . '.webp', $meta);
                        if ($u_b !== '') $by_width[$tw] = $u_b;
                    }
                }
            }
            ksort($by_width);
        }

        foreach ($by_width as $w => $url) $entries[] = $url . ' ' . $w . 'w';


        $max_w = max(array_keys($by_width));
        $orig_src = isset($attrs['src']) ? trim($attrs['src']) : '';
        $src_rel = self::uploads_relative($orig_src);
        $src_url = (!$metaless && $src_rel !== '') ? self::build_natural_url($src_rel, $meta) : '';
        if ($src_url === '') $src_url = $by_width[$max_w];


        $fb_url = '';
        $upl     = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : array();
        $basedir = !empty($upl['basedir']) ? rtrim($upl['basedir'], '/') : '';
        $baseurl = !empty($upl['baseurl']) ? rtrim($upl['baseurl'], '/') : '';
        if ($metaless || ($src_rel !== '' && $basedir !== '' && @file_exists($basedir . '/' . ltrim($src_rel, '/')))) {
            $fb_url = $metaless ? $metalessSource : $orig_src;
        } elseif ($baseurl !== '' && !empty($meta['file'])) {


            $dir   = (strpos($meta['file'], '/') !== false) ? substr($meta['file'], 0, strrpos($meta['file'], '/') + 1) : '';
            $best_w = 0; $best_file = '';
            if ($basedir !== '' && !empty($meta['sizes']) && is_array($meta['sizes'])) {
                foreach ($meta['sizes'] as $sz) {
                    if (empty($sz['file']) || empty($sz['width']) || (int) $sz['width'] <= $best_w) continue;
                    if (@file_exists($basedir . '/' . $dir . $sz['file'])) {
                        $best_w = (int) $sz['width'];
                        $best_file = (string) $sz['file'];
                    }
                }
            }
            $fb_url = ($best_file !== '')
                ? $baseurl . '/' . $dir . $best_file
                : $baseurl . '/' . ltrim((string) $meta['file'], '/');
        }


        $skip = ['src' => 1, 'srcset' => 1, 'sizes' => 1, 'class' => 1, 'alt' => 1,
                 'data-src' => 1, 'data-srcset' => 1, 'data-mk-image-src-set' => 1, 'data-prehidden' => 1,
                 'onerror' => 1, 'data-wpc-fb' => 1];


        $nd_w_attr    = isset($attrs['width']) ? (int) preg_replace('/\D/', '', (string) $attrs['width']) : 0;
        
        
        
        $pageSrc = $metaless ? $metalessSource : (string) ($attrs['src'] ?? '');
        $ownerDims = (empty($attrs['width']) && empty($attrs['height']) && $pageSrc !== '')
            ? self::ownerDims($pageSrc, isset($attrs['class']) ? (string) $attrs['class'] : '', !empty($attrs['srcset']) || !empty($attrs['data-srcset']),
                isset($attrs['style']) ? (string) $attrs['style'] : '')
            : null;
        $nd_has_basis = ($wpc_lcp_sizes !== '' || (isset($attrs['sizes']) && $attrs['sizes'] !== '') || $nd_w_attr > 0);


        $nd_set_rs     = (function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? get_option(WPS_IC_SETTINGS) : array();
        $nd_nobasis_rs = (!$metaless && !$nd_has_basis
            && self::$img_index >= 1
            
            && $ownerDims !== null
            && is_array($entries) && count($entries) > 1
            && is_array($nd_set_rs) && !empty($nd_set_rs['lazy-auto-sizes'])
            && !preg_match('/\b(rs|slide|lgx_app|dynamic-image|breakdance)\b/i', (isset($attrs['class']) ? (string) $attrs['class'] : ''))
            && apply_filters('wpc_nd_auto_sizes', true, $attrs));
        
        
        
        
        reset($by_width);
        $nd_single_rung = (count($by_width) === 1)
            && ($metaless || (int) key($by_width) === $nd_w_attr || (int) key($by_width) === (int) (isset($meta['width']) ? $meta['width'] : 0));
        if (!$metaless && !$nd_single_rung && $orig_src !== ''
            && function_exists('wpc_image_src_is_attachment_file')
            && !(function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_attach_match') === 1)
            && apply_filters('wpc_nd_require_owned_src', true, $attrs, $meta)
            && !wpc_image_src_is_attachment_file($orig_src, $att, $meta)) {
            $nd_single_rung = true;
        }
        if ($hardCrop && !$metaless) {
            $nd_single_rung = true;
        }
        if (!$metaless) self::$img_index++;
        
        
        
        
        
        
        
        
        $lazyVerdict = self::lazyVerdictOwner();
        if ($lazyVerdict !== null) {
            $lazyVerdictForTag = $lazyVerdict->forTag($tag, $pageSrc,
                self::$walkPosition > 0 && self::$walkPosition <= $lazyVerdict->leadingCount(), self::$walkHiddenReason, $ownerDims !== null);
            if (!$excluded) {
                $lazyVerdict->record($lazyVerdictForTag);
            }
            if ($lazyVerdictForTag['loading'] !== 'keep') {
                $attrs['loading'] = $lazyVerdictForTag['loading'];
            }
            if ($lazyVerdictForTag['why'] === 'slide-below' && $lazyVerdictForTag['loading'] === 'lazy') {
                $attrs[wps_ic_lazy_verdict::SLIDE_LAZY_MARK] = '1';
            }
        }
        if ($nd_nobasis_rs) {
            $attrs['loading'] = 'lazy';
        }
        
        
        
        
        
        $ndPriority = null;
        $ndOffer = $lazyVerdict !== null && isset($lazyVerdictForTag) && class_exists('wps_ic_lazy_verdict') && wps_ic_lazy_verdict::firstNTrimOn();
        if (!$metaless && $lazyVerdict !== null && isset($lazyVerdictForTag) && $lazyVerdict->heroPriorityOn()) {
            $ndSettings = (function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? get_option(WPS_IC_SETTINGS) : array();
            $ndFirst = $ndOffer ? $lazyVerdict->firstImageOpen(self::$walkPosition) : self::$walkPosition === 1;
            $ndPriority = (is_array($ndSettings) && !empty($ndSettings['fetchpriority-high']) && $ndSettings['fetchpriority-high'] == '1')
                ? $lazyVerdict->priorityFor($tag, $pageSrc, $ndFirst, $lazyVerdictForTag) : '';
        }
        $ndEagerNow = !isset($attrs['loading']) || strtolower((string) $attrs['loading']) !== 'lazy';
        if ($ndPriority === null) {
            if (!$metaless && (self::$img_index === 1 || $ndOffer) && !isset($attrs['fetchpriority']) && $ndEagerNow && self::highWithinCap($lazyVerdict, $tag, $pageSrc)) {
                $attrs['fetchpriority'] = 'high';
            }
        } elseif (!isset($attrs['fetchpriority'])) {
            if ($ndPriority === 'low') {
                $attrs['fetchpriority'] = 'low';
            } elseif ($ndPriority === 'high' && $ndEagerNow && self::highWithinCap($lazyVerdict, $tag, $pageSrc)) {
                $attrs['fetchpriority'] = 'high';
            }
        }
        if (!isset($attrs['fetchpriority']) && $ndEagerNow && $lazyVerdict !== null && method_exists($lazyVerdict, 'lcpCopyLow')) {
            $ndCopySettings = isset($ndSettings) ? $ndSettings
                : ((function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? get_option(WPS_IC_SETTINGS) : array());
            if (is_array($ndCopySettings) && !empty($ndCopySettings['fetchpriority-high']) && $ndCopySettings['fetchpriority-high'] == '1'
                && $lazyVerdict->lcpCopyLow($tag, $pageSrc)) {
                $attrs['fetchpriority'] = 'low';
            }
        }


        if ($readOnly && !$excluded) { return ['loading' => $attrs['loading'] ?? null, 'fetchpriority' => $attrs['fetchpriority'] ?? null]; }
        $nd_sizes = '';
        
        
        
        $ndSizesFromPageAttr = false;
        if ($wpc_lcp_sizes !== '') {
            $nd_sizes = (string) $wpc_lcp_sizes;
        } elseif (isset($attrs['sizes']) && $attrs['sizes'] !== '') {
            $nd_sizes = (string) $attrs['sizes'];
            $ndSizesFromPageAttr = !$retiredLadderReplaced;
        } elseif ($nd_w_attr > 0) {
            
            
            $nd_sizes = wps_ic_atf_observation::fallback_sizes($nd_w_attr);
        } elseif ($nd_nobasis_rs && isset($max_w) && (int) $max_w > 0) {


            $nd_sizes = (int) $max_w . 'px';
        }
        $out = '<img ' . self::MARK . ($metaless ? '="' . esc_attr($metalessSource) . '"' : '') . ' src="' . esc_attr($src_url) . '"';
        $authorCropSet = !$metaless && $nd_sizes !== '' && class_exists('wps_ic_image_sizing')
            ? wps_ic_image_sizing::authorCropSrcset($tag, $attrs, $meta) : '';
        if ($authorCropSet !== '') {
            if (class_exists('wps_cdn_rewrite') && wps_cdn_rewrite::gate_minify_html(null) === true) {
                $authorCropSet = preg_replace('/\s+/', ' ', trim($authorCropSet));
            }
            $srcset = htmlspecialchars($authorCropSet, ENT_QUOTES, 'UTF-8');
            if (!$readOnly && !$excluded) {
                self::$authorCropSets[self::authorCropSetKey($srcset)] = true;
            }
            $out .= ' srcset="' . $srcset . '"';
        } elseif (!$nd_single_rung && ($metaless || $nd_has_basis || $nd_nobasis_rs)) {
            $out .= ' srcset="' . esc_attr(implode(', ', $entries)) . '"';
        }

        
        
        $nd_loading = isset($attrs['loading']) ? (string) $attrs['loading'] : '';
        $nd_dw = isset($attrs['width'])  ? (int) preg_replace('/\D/', '', (string) $attrs['width'])  : 0;
        $nd_dh = isset($attrs['height']) ? (int) preg_replace('/\D/', '', (string) $attrs['height']) : 0;
        $nd_rw = (is_array($meta) && !empty($meta['width']))  ? (int) $meta['width']  : 0;
        $nd_rh = (is_array($meta) && !empty($meta['height'])) ? (int) $meta['height'] : 0;
        if ($metaless && isset($attrs['sizes'])) {
            $out .= ' sizes="' . esc_attr($attrs['sizes']) . '"';
        } elseif (!$metaless && $nd_sizes !== '' && ($authorCropSet !== '' || !$nd_single_rung)) {


            $nd_set = (function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? get_option(WPS_IC_SETTINGS) : array();
            $nd_auto_on = is_array($nd_set) && !empty($nd_set['lazy-auto-sizes']);
            if ($nd_loading === 'lazy'
                
                
                && ($ndSizesFromPageAttr || $nd_nobasis_rs)
                && apply_filters('wpc_nd_auto_sizes', $nd_auto_on, $attrs)


                
                && ($nd_nobasis_rs
                    || (wps_rewriteLogic::lazy_auto_aspect_safe($nd_dw, $nd_dh, $nd_rw, $nd_rh) && $nd_dw > 0 && $nd_dh > 0))
                && stripos($nd_sizes, 'auto') === false) {
                $nd_sizes = 'auto, ' . $nd_sizes;
            }
            $out .= ' sizes="' . esc_attr($nd_sizes) . '"';
        }


        $class = trim((isset($attrs['class']) ? $attrs['class'] : '') . ' wpc-nd');
        $out .= ' class="' . esc_attr($class) . '"';

        
        
        
        
        
        if ($ownerDims !== null) {
            $out .= ' width="' . (int) round($ownerDims['w']) . '" height="' . (int) round($ownerDims['h']) . '"';
        }


        foreach ($attrs as $k => $v) {
            if (isset($skip[$k]) || $k === 'class') continue;
            $out .= ' ' . $k . '="' . esc_attr($v) . '"';
        }


        $alt = isset($attrs['alt']) ? $attrs['alt'] : '';
        $out .= ' alt="' . esc_attr($alt) . '"';


        if ($fb_url !== '') {
            $out .= ' data-wpc-fb="' . esc_attr($fb_url) . '"';
            $out .= ' onerror="this.onerror=null;this.removeAttribute(\'srcset\');this.src=this.getAttribute(\'data-wpc-fb\');"';
        }

        $out .= '>';
        return $readOnly ? ['markup' => $out] : $out;
    }


    private static function plain_now()
    {
        if (self::$plain !== null) {
            return self::$plain;
        }
        return !self::$jpeg_mode && !self::$modeb_test && function_exists('wpc_image_plain_on') && wpc_image_plain_on();
    }

    public static function build_probe_url($sub_file, $meta, &$inputs = null)
    {
        return (string) self::build_natural_url($sub_file, $meta, $inputs);
    }

    public static function build_natural_url($sub_file, $meta, &$inputs = null)
    {
        $host = self::cdn_host($inputs);
        if ($host === '' || $sub_file === '') return '';

        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : (function_exists('wp_upload_dir') ? wp_upload_dir() : []);
        if (empty($up['baseurl'])) return '';

        
        $subdir = '';
        if (!empty($meta['file'])) {
            $d = dirname((string) $meta['file']);
            if ($d !== '' && $d !== '.') $subdir = trim($d, '/') . '/';
        }
        $rel = (strpos($sub_file, '/') !== false) ? ltrim($sub_file, '/') : ($subdir . basename($sub_file));

        $plain = self::plain_now();
        if (self::$jpeg_mode || $plain) {


            $orig_ext = ($meta && !empty($meta['file'])) ? strtolower((string) pathinfo((string) $meta['file'], PATHINFO_EXTENSION)) : '';
            if ($orig_ext !== '') {
                $rel = preg_replace('/\.(jpe?g|png|gif|webp|avif)$/i', '.' . $orig_ext, $rel);
            }

        } else {


            $orig_ext = ($meta && !empty($meta['file'])) ? strtolower((string) pathinfo((string) $meta['file'], PATHINFO_EXTENSION)) : '';
            $cur_ext  = strtolower((string) pathinfo($rel, PATHINFO_EXTENSION));
            $pick_ext = ($orig_ext !== '') ? $orig_ext : ($cur_ext !== '' ? $cur_ext : 'jpg');


            $cf_cname_nd = defined('WPS_IC_CF_CNAME') && function_exists('get_option')
                ? trim((string) wpc_delivery_read_option($inputs, WPS_IC_CF_CNAME, '')) : '';
            $zone_is_cf_direct = ($cf_cname_nd !== '' && stripos((string) $host, $cf_cname_nd) !== false);
            $fmt = class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_single_url_format')
                ? wps_rewriteLogic::wpc_single_url_format($pick_ext, $zone_is_cf_direct, true, $inputs)
                : 'webp';
            
            
            $swap_ext = (is_string($fmt) && $fmt !== '') ? $fmt : 'webp';
            if (in_array($cur_ext, ['jpg', 'jpeg', 'png'], true) && function_exists('wpc_nextgen_rival_source') && function_exists('wpc_nextgen_url_to_path')
                && wpc_nextgen_rival_source(wpc_nextgen_url_to_path(trailingslashit((string) $up['baseurl']) . $rel)) !== '') {
                $swap_ext = $cur_ext;
            }
            $rel = preg_replace('/\.(jpe?g|png|gif|webp|avif)$/i', '.' . $swap_ext, $rel);
        }

        
        $path = parse_url($up['baseurl'], PHP_URL_PATH); 
        $path = $path ? rtrim($path, '/') : '/wp-content/uploads';

        $url = 'https://' . $host . $path . '/' . $rel;
        if (self::$modeb_test) {


            $url .= (strpos($url, '?') === false ? '?' : '&') . '_wpc_m=r&_redirect_target=origin';
        }


        if (!self::$jpeg_mode && !$plain
            && class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'src_hint_enabled')
            && wps_rewriteLogic::src_hint_enabled($inputs)) {
            $sh_oe  = isset($orig_ext) ? strtolower((string) $orig_ext) : '';
            $sh_src = in_array($sh_oe, ['png', 'gif', 'webp', 'jpg', 'jpeg', 'avif'], true) ? $sh_oe : ''; 
            if ($sh_src !== '' && stripos($url, 'src=') === false) {
                $url .= (strpos($url, '?') === false ? '?' : '&') . 'src=' . $sh_src;
            }
        }
        return $url;
    }

    




    private static function parse_attrs($tag)
    {
        $attrs = [];


        if (!preg_match_all('/([a-zA-Z0-9_:-]+(?:--[a-zA-Z0-9_:-]+)*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^>\s]+)))?/', $tag, $m, PREG_SET_ORDER)) {
            return $attrs;
        }
        $first = true;
        foreach ($m as $p) {
            if ($first) { $first = false; continue; }
            $name = strtolower($p[1]);
            if ($name === '') continue;
            $val = '';
            foreach ([2, 3, 4] as $g) {
                if (isset($p[$g]) && $p[$g] !== '') { $val = $p[$g]; break; }
            }
            $attrs[$name] = function_exists('html_entity_decode') ? html_entity_decode($val, ENT_QUOTES) : $val;
        }
        return $attrs;
    }

    



    private static function uploads_relative($url)
    {
        if ($url === '') return '';
        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : (function_exists('wp_upload_dir') ? wp_upload_dir() : []);
        if (empty($up['baseurl'])) return '';
        $base_path = parse_url($up['baseurl'], PHP_URL_PATH);
        $url_path  = parse_url(preg_replace('/\?.*$/', '', $url), PHP_URL_PATH);
        if (!$base_path || !$url_path) return '';
        $base_path = rtrim($base_path, '/');
        if (strpos($url_path, $base_path . '/') !== 0) return '';
        return ltrim(substr($url_path, strlen($base_path)), '/');
    }

    
    private static function is_local($url)
    {
        $site = function_exists('site_url') ? site_url() : '';
        if ($site === '') return true;
        $sh = parse_url($site, PHP_URL_HOST);
        $uh = parse_url($url, PHP_URL_HOST);
        return ($uh === null || $uh === '' || $uh === $sh);
    }
}

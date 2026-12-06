<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cdn/img-lqip.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */
















































if (!defined('ABSPATH')) { exit; }

final class wps_ic_img_lqip
{
    
    
    const STYLE_ID = 'wpc-hero-lqip-img';
    const SCRIPT_ID = 'wpc-img-lqip';
    
    const MARK = 'data-wpclqip';
    const PRELOAD_ID = 'wpc-img-lqip-wide';

    







    public static function gate($ctx, $headers = null)
    {
        if (!class_exists('wps_ic_atf_observation') || !wps_ic_atf_observation::imgLqipOn()) {
            return 'off';
        }
        if (!empty($ctx->isAmp)) {
            self::record($ctx, 'amp');
            return 'amp';
        }
        if (!class_exists('wps_rewriteLogic') || (empty(wps_rewriteLogic::$isMobile) && !wps_ic_atf_observation::imgLqipCombinedLane())) {
            self::record($ctx, 'desktop');
            return 'desktop';
        }
        $csp = self::cspRefusal('', $headers);
        if ($csp !== '') {
            self::record($ctx, $csp);
        }

        return $csp === '' ? true : $csp;
    }

    
    private static function record($ctx, $reason)
    {
        if (is_object($ctx) && method_exists($ctx, 'lqipNote')) {
            $ctx->lqipNote('img', $reason);
        }
    }

    




    private static function cspRefusal($html, $headers = null)
    {
        if (class_exists('wps_cdn_rewrite')
            && (wps_cdn_rewrite::wpc_csp_blocks_inline_scripts($html, $headers) || wps_cdn_rewrite::wpc_csp_blocks_inline_styles($html, $headers))) {
            return 'csp';
        }

        return self::cspBlocksDataImages($html, $headers) ? 'csp-img' : '';
    }

    







    public static function cspBlocksDataImages($html, $headers = null)
    {
        return wps_cdn_rewrite::wpc_csp_refuses_data_images($html, $headers);
    }

    
    public static function decls($uri, $size, $position)
    {
        return 'background-image:url(' . $uri . ')!important;background-size:' . $size . '!important;background-position:' . $position . '!important;'
            . 'background-repeat:no-repeat!important;background-origin:content-box!important;background-clip:content-box!important';
    }

    
    public static function rule($sig, $uri, $size, $position)
    {
        return 'img[' . self::MARK . '="' . $sig . '"]{' . self::decls($uri, $size, $position) . '}';
    }

    







    public static function css($sig, $uri, $size, $position)
    {
        return '@media (max-width:' . wps_ic_atf_observation::IMG_LQIP_PHONE_MAX . 'px){' . self::rule($sig, $uri, $size, $position) . '}';
    }

    





    public static function swapTag($sig)
    {
        return '<script id="' . self::SCRIPT_ID . '" data-nodefer="1">(function(){var d=document,w=window,i=d.querySelector(\'img[' . self::MARK . '="' . $sig . '"]\'),n=0,'
            . 'rm=function(v){if(n)return;n=1;var s=d.getElementById("' . self::STYLE_ID . '");if(s&&s.parentNode)s.parentNode.removeChild(s);w.wpcImgLqip=v},'
            . 'pt=function(){var f=w.requestAnimationFrame;if(typeof f!=="function"){rm("swapped");return}f(function(){f(function(){rm("swapped")})})},'
            . 'ok=function(){if(i.decode){i.decode().then(pt,pt)}else{pt()}};'
            . 'if(!i){rm("none");return}'
            . 'if(i.complete){if(i.naturalWidth){ok()}else{rm("dropped")}return}'
            . 'i.addEventListener("load",ok);i.addEventListener("error",function(){rm("dropped")})})();</script>';
    }

    

















    public static function preloadTag($tag, $source = null)
    {
        $attr = static function ($from, $name) {
            $held = [];
            $from = wps_rewriteLogic::maskValues($from, $held);
            if (!preg_match('/\s' . $name . '(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?(?=[\s\/>])/i', $from, $m)) {
                return null;
            }
            return count($m) > 1 ? html_entity_decode($m[count($m) - 1], ENT_QUOTES) : '';
        };
        $q = static function ($value) {
            return '"' . htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
        };
        $out = '<link rel="preload" as="image" id="' . self::PRELOAD_ID . '" fetchpriority="high" media="(min-width:' . (wps_ic_atf_observation::IMG_LQIP_PHONE_MAX + 1) . 'px)"';
        $from = $source === null ? $tag : $source;
        if ($source === null) {
            $out .= ' href=' . $q($attr($tag, 'src'));
        } else {
            $out .= ' type=' . $q(strtolower(trim((string) $attr($source, 'type'))));
        }
        $srcset = $attr($from, 'srcset');
        if ($srcset !== null && trim($srcset) !== '') {
            $out .= ' imagesrcset=' . $q($srcset);
            $sizes = $attr($from, 'sizes');
            if ($sizes !== null && trim($sizes) !== '') {
                $out .= ' imagesizes=' . $q($sizes);
            }
        }
        foreach (['crossorigin', 'referrerpolicy'] as $name) {
            $value = $attr($tag, $name);
            if ($value !== null) {
                $out .= ' ' . $name . '=' . $q($value);
            }
        }

        return $out . '>';
    }

    





    private static function preloadAt($html, $headAt, $before)
    {
        $end = stripos($html, '</head>');
        $end = $end === false ? $before : min($end, $before);
        $masked = self::masked($html);
        if (preg_match_all('/<meta\b[^>]*\bname\s*=\s*["\']?viewport["\']?[^>]*>/i', substr($html, 0, $end), $metas, PREG_OFFSET_CAPTURE)) {
            foreach ($metas[0] as $meta) {
                if (self::inside($meta[1], $masked) === null) {
                    return $meta[1] + strlen($meta[0]);
                }
            }
        }
        return $headAt;
    }

    
    public static function masked($html)
    {
        $masked = [];
        if (preg_match_all('#<noscript\b[^>]*>.*?</noscript>|<script\b[^>]*>.*?</script>|<template\b[^>]*>.*?</template>|<style\b[^>]*>.*?</style>|<textarea\b[^>]*>.*?</textarea>|<!--.*?-->#is', $html, $regions, PREG_OFFSET_CAPTURE)) {
            foreach ($regions[0] as $region) {
                $masked[] = [$region[1], $region[1] + strlen($region[0])];
            }
        }
        return $masked;
    }

    
    public static function inside($at, array $ranges)
    {
        foreach ($ranges as $range) {
            if ($at >= $range[0] && $at < $range[1]) {
                return $range;
            }
        }
        return null;
    }

    
    public static function stage($html, $ctx)
    {
        if (!is_string($html) || $html === '' || !class_exists('wps_ic_atf_observation')) {
            self::record($ctx, 'input');
            return $html;
        }
        $note = static function (array $fields) use ($ctx) {
            self::record($ctx, $fields['state'] === 'applied' ? '' : (string) ($fields['why'] ?? 'unknown'));
            if (function_exists('wpc_render_belt_note')) {
                wpc_render_belt_note('img-lqip', $fields, $fields['state'] === 'skipped');
            }
        };
        
        if (strpos($html, 'id="' . self::STYLE_ID . '"') !== false || strpos($html, self::MARK . '=') !== false) {
            $note(['state' => 'skipped', 'why' => 'present']);
            return $html;
        }
        $record = wps_ic_atf_observation::imgLqip('mobile');
        
        if ($record === []) {
            self::record($ctx, 'no-answer');
            return $html;
        }
        if ($record['state'] !== 'ok') {
            $note(['state' => $record['state'] === 'skipped' ? 'skipped' : 'refused', 'why' => $record['why']]);
            return $html;
        }
        
        
        if ((isset($ctx->heroLqip) && $ctx->heroLqip !== null) || strpos($html, 'id="wpc-hero-lqip"') !== false) {
            $note(['state' => 'unapplied', 'why' => 'hero-lqip']);
            return $html;
        }
        
        $csp = self::cspRefusal($html);
        if ($csp !== '') {
            $note(['state' => 'unapplied', 'why' => $csp]);
            return $html;
        }
        
        if (preg_match('#<style\b[^>]*\bid=["\']wpc-critical-css["\'][^>]*>.*?</style>#is', $html, $crit, PREG_OFFSET_CAPTURE)) {
            $headAt = $crit[0][1] + strlen($crit[0][0]);
        } else {
            $headAt = stripos($html, '</head>');
            if ($headAt === false) {
                $note(['state' => 'unapplied', 'why' => 'no-head']);
                return $html;
            }
        }
        $document = $ctx->imageReadDocument($html);
        $found = self::find($document, $record);
        if ($found['why'] === '' && $document !== $html) { $found = self::find($html, $record); }
        if ($found['why'] !== '') {
            $note(['state' => 'unapplied', 'why' => $found['why']]);
            return $html;
        }
        
        if ($found['at'] < $headAt) {
            $note(['state' => 'unapplied', 'why' => 'in-head']);
            return $html;
        }
        $tag = self::edit($found['tag'], $record['sig']);
        $style = '<style id="' . self::STYLE_ID . '">' . self::css($record['sig'], $record['uri'], $record['size'], $record['position']) . '</style>';
        $preload = self::preloadTag($found['tag'], $found['source']);
        $preloadAt = self::preloadAt($html, $headAt, $found['at']);
        $end = $found['at'] + strlen($found['tag']);
        $html = substr($html, 0, $headAt) . ($preloadAt === $headAt ? $preload : '') . $style . substr($html, $headAt, $found['at'] - $headAt) . $tag . self::swapTag($record['sig']) . substr($html, $end);
        if ($preloadAt !== $headAt) {
            $preloadAt += $preloadAt > $headAt ? strlen($style) : 0;
            $html = substr($html, 0, $preloadAt) . $preload . substr($html, $preloadAt);
        }

        
        
        
        
        $keys = [];
        foreach (array_merge([$record['url']], $found['names']) as $address) {
            $key = class_exists('wps_ic_image_preload_set') ? wps_ic_image_preload_set::imageKey($address) : '';
            if ($key !== '') {
                $keys[$key] = true;
            }
        }
        if (isset($ctx->imagePreloads) && is_object($ctx->imagePreloads)) {
            foreach (array_keys($keys) as $key) {
                if (wps_ic_atf_observation::imgLqipCombinedLane()) {
                    $ctx->imagePreloads->vetoOn($key, 'img-lqip', 'mobile');
                } else {
                    $ctx->imagePreloads->veto($key, 'img-lqip');
                }
            }
        }
        $note(['state' => 'applied', 'bytes' => (int) $record['bytes'], 'lazy' => (int) (bool) preg_match('/\sloading\s*=\s*(["\']?)lazy\1(?=[\s\/>])/i', $found['tag']), 'vetoed' => count($keys)]);

        return $html;
    }

    





    public static function find($html, array $record)
    {
        $key = (string) $record['key'];
        $masked = self::masked($html);
        $inside = static function ($at, array $ranges) {
            return self::inside($at, $ranges);
        };
        $pictures = [];
        if (preg_match_all('#<picture\b[^>]*>.*?</picture>#is', $html, $blocks, PREG_OFFSET_CAPTURE)) {
            foreach ($blocks[0] as $block) {
                if ($inside($block[1], $masked) === null) {
                    $pictures[] = [$block[1], $block[1] + strlen($block[0]), $block[0]];
                }
            }
        }
        if (!preg_match_all('/' . wps_rewriteLogic::IMG_TAG . '/i', $html, $tags, PREG_OFFSET_CAPTURE)) {
            return ['why' => 'not-found'];
        }
        $hits = [];
        foreach ($tags[0] as $one) {
            if ($inside($one[1], $masked) !== null) {
                continue;
            }
            $picture = $inside($one[1], $pictures);
            $sources = $picture === null ? [] : self::sources($picture[2]);
            $names = self::names($one[0]);
            foreach ($sources as $source) {
                $names = array_merge($names, $source['names']);
            }
            foreach ($names as $address) {
                if (wps_ic_atf_observation::heroLqipFile($address, true) === $key) {
                    $hits[] = ['at' => $one[1], 'tag' => $one[0], 'picture' => $picture !== null, 'sources' => $sources, 'names' => $names];
                    break;
                }
            }
        }
        
        if (count($hits) !== 1) {
            return ['why' => $hits === [] ? 'not-found' : 'multi-use'];
        }
        $hit = $hits[0];
        $tag = $hit['tag'];
        $held = [];
        $maskedTag = wps_rewriteLogic::maskValues($tag, $held);
        $attr = static function ($name) use ($maskedTag) {
            return preg_match('/\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $maskedTag, $m) ? html_entity_decode($m[count($m) - 1], ENT_QUOTES) : null;
        };
        $src = $attr('src');
        
        if ($src === null || stripos(ltrim($src), 'data:') === 0 || wps_ic_atf_observation::heroLqipFile($src, true) !== $key) {
            return ['why' => 'src'];
        }
        
        if ($attr('data-src') !== null || $attr('data-lazy-src') !== null || $attr('data-srcset') !== null || $attr('data-lazy-srcset') !== null) {
            return ['why' => 'lazy-src'];
        }
        $srcset = $attr('srcset');
        
        
        if ($srcset !== null) {
            foreach (self::candidates($srcset) as $candidate) {
                if (wps_ic_atf_observation::heroLqipFile($candidate, true) !== $key) {
                    return ['why' => 'mixed-srcset'];
                }
            }
        }
        $style = $attr('style');
        
        if ($style !== null && stripos($style, 'background') !== false) {
            return ['why' => 'own-background'];
        }
        
        
        
        $class = strtolower((string) $attr('class'));
        $words = array_filter((array) preg_split('/\s+/', trim($class)), 'strlen');
        if (stripos($tag, 'data-wpc-slide-lazy') !== false || wps_rewriteLogic::isExcludedImageTag($tag)
            || (class_exists('wps_ic_lazy_verdict') && (array_intersect($words, wps_ic_lazy_verdict::LIBRARY_CLASS_WORDS) || preg_match(wps_ic_lazy_verdict::SLIDER_ENGINE_PATTERN, $class)))) {
            return ['why' => 'lib-owned'];
        }
        $sizes = $attr('sizes');
        
        
        if ($sizes !== null && stripos(ltrim($sizes), 'auto') === 0) {
            return ['why' => 'sizes-auto'];
        }
        
        if ($hit['picture'] !== (bool) $record['picture']) {
            return ['why' => 'picture'];
        }
        
        foreach ($hit['sources'] as $source) {
            if ($source['media']) {
                return ['why' => 'art-direction'];
            }
            foreach ($source['names'] as $address) {
                if (wps_ic_atf_observation::heroLqipFile($address, true) !== $key) {
                    return ['why' => 'mixed-sources'];
                }
            }
        }
        
        
        
        $first = $hit['picture'] && $hit['sources'] !== [] ? $hit['sources'][0] : null;
        if ($first !== null && $first['type'] !== 'image/avif') {
            return ['why' => 'picture-type'];
        }

        return ['at' => $hit['at'], 'tag' => $tag, 'source' => $first === null ? null : $first['tag'], 'names' => array_values(array_unique($hit['names'])), 'why' => ''];
    }

    






    public static function edit($tag, $sig)
    {
        return wps_rewriteLogic::editMasked($tag, static function ($tag) use ($sig) {
            $bare = preg_replace('/\sfetchpriority\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $tag);
            $bare = is_string($bare) ? $bare : $tag;
            $eager = preg_replace('/\sloading\s*=\s*(["\']?)lazy\1(?=[\s\/>])/i', ' loading="eager"', $bare);
            $eager = is_string($eager) ? $eager : $bare;
            $out = preg_replace('/^<img\b/i', '<img ' . self::MARK . '="' . $sig . '" fetchpriority="low"', $eager, 1);

            return is_string($out) ? $out : $tag;
        });
    }

    
    private static function names($tag)
    {
        $names = [];
        $held = [];
        $tag = wps_rewriteLogic::maskValues($tag, $held);
        if (preg_match_all('/\s(src|data-src|data-lazy-src|srcset|data-srcset|data-lazy-srcset)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $tag, $found, PREG_SET_ORDER)) {
            foreach ($found as $m) {
                $value = html_entity_decode($m[count($m) - 1], ENT_QUOTES);
                if (stripos($m[1], 'srcset') !== false) {
                    $names = array_merge($names, self::candidates($value));
                } elseif ($value !== '') {
                    $names[] = $value;
                }
            }
        }
        return $names;
    }

    
    private static function sources($block)
    {
        $out = [];
        if (preg_match_all('/' . wps_rewriteLogic::openTag('source') . '/i', $block, $found)) {
            foreach ($found[0] as $source) {
                $held = [];
                $read = wps_rewriteLogic::maskValues($source, $held);
                $media = preg_match('/\smedia\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $read, $m) ? strtolower(trim(html_entity_decode($m[count($m) - 1], ENT_QUOTES))) : '';
                $type = preg_match('/\stype\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $read, $t) ? strtolower(trim(html_entity_decode($t[count($t) - 1], ENT_QUOTES))) : '';
                $out[] = ['tag' => $source, 'media' => $media !== '' && $media !== 'all', 'type' => $type, 'names' => self::names(' ' . substr($read, 7))];
            }
        }
        return $out;
    }

    
    private static function candidates($srcset)
    {
        return wpc_srcset_urls((string) $srcset);
    }
}

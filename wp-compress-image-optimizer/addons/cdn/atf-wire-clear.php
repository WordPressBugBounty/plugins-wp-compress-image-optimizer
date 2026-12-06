<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cdn/atf-wire-clear.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */





















































if (!defined('ABSPATH')) { exit; }

final class wps_ic_atf_wire_clear
{
    const COHORT = 'atf_wire_clear';
    const NOTE = 'atf-wire-clear';
    

    const ICON_MAX_PX = 64;

    
    public static function on()
    {
        $on = function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort(self::COHORT) === 1;
        return function_exists('apply_filters') ? (bool) apply_filters('wpc_atf_wire_clear', $on) : $on;
    }

    
    public static function gate($ctx)
    {
        if (!self::on()) {
            return 'cohort-off';
        }
        if (!empty($ctx->isAmp)) {
            return 'amp';
        }
        return class_exists('wps_ic_lazy_verdict') ? true : 'no-verdict';
    }

    




    public static function stage($html, $ctx)
    {
        if (!is_string($html) || $html === '' || !self::on() || !class_exists('wps_ic_lazy_verdict')) {
            return $html;
        }
        $owner = (isset($ctx->lazyVerdict) && $ctx->lazyVerdict instanceof wps_ic_lazy_verdict) ? $ctx->lazyVerdict : wps_ic_lazy_verdict::forRequest();
        $identity = $owner->lcpIdentity(isset($ctx->pristine) ? $ctx->pristine : null);
        
        
        if (empty($identity['known'])) {
            self::note(['state' => 'skipped', 'why' => 'lcp-' . (string) $identity['type']]);
            return $html;
        }
        $counts = [];
        
        
        $out = self::pass($html, function ($tag) use ($owner) {
            return $owner->keepsHigh($tag);
        }, function ($tag) use ($owner) {
            
            if (!$owner->lazyLoadingOn()) {
                return false;
            }
            
            
            $verdict = $owner->forTag($tag, '', true);
            return $verdict['loading'] === 'lazy'
                && ($verdict['why'] === 'fold-below' || ($verdict['why'] === 'below-fold' && $owner->foldVerdict($tag) === 'below'));
        }, $counts, [self::class, 'excluded']);
        $changed = $counts['low'] + $counts['lazy'];
        self::note(['state' => $changed > 0 ? 'applied' : 'none', 'type' => (string) $identity['type']] + $counts);
        return $out;
    }

    





    public static function excluded($tag)
    {
        if (class_exists('wps_ic_lazy_verdict') && (wps_ic_lazy_verdict::listMatches($tag, '') || wps_ic_lazy_verdict::carriesMarker($tag))) {
            return true;
        }
        $src = trim((string) self::attr($tag, 'src'));
        if ($src === '' || stripos($src, 'data:') === 0 || !class_exists('wps_cdn_rewrite') || !is_callable(['wps_cdn_rewrite', 'isExcludedFrom'])) {
            return false;
        }
        return wps_cdn_rewrite::isExcludedFrom('lazy', $src) || wps_cdn_rewrite::isExcludedFrom('cdn', $src);
    }

    





    public static function pass($html, $isHero, $belowFold, &$counts = null, $excluded = null)
    {
        $counts = ['low' => 0, 'lazy' => 0, 'high' => 0, 'hero' => 0, 'preloaded' => 0, 'icon' => 0, 'excluded' => 0];
        if (!is_string($html) || $html === '' || !is_callable($isHero) || !is_callable($belowFold) || stripos($html, '<img') === false) {
            return $html;
        }
        $masked = self::masked($html);
        $preloaded = self::preloadedKeys($html, $masked);
        
        
        $pictures = [];
        if (preg_match_all('#<picture\b[^>]*>.*?</picture\s*>#is', $html, $blocks, PREG_OFFSET_CAPTURE)) {
            foreach ($blocks[0] as $block) {
                if (self::inside($block[1], $masked) === null) {
                    $pictures[] = [$block[1], $block[1] + strlen($block[0]), $block[0]];
                }
            }
        }
        $edits = [];
        if (preg_match_all('/<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', $html, $tags, PREG_OFFSET_CAPTURE)) {
            foreach ($tags[0] as $one) {
                if (self::inside($one[1], $masked) !== null) {
                    continue;
                }
                $picture = self::inside($one[1], $pictures);
                $sources = [];
                if ($picture !== null && preg_match_all('/<source\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', $picture[2], $found)) {
                    $sources = $found[0];
                }
                $new = self::image($one[0], $sources, $isHero, $belowFold, $preloaded, $counts, $excluded);
                if ($new !== $one[0]) {
                    $edits[] = [$one[1], strlen($one[0]), $new];
                }
            }
        }
        if ($edits === []) {
            return $html;
        }
        usort($edits, function ($a, $b) {
            return $a[0] - $b[0];
        });
        $out = '';
        $pos = 0;
        foreach ($edits as $edit) {
            $out .= substr($html, $pos, $edit[0] - $pos) . $edit[2];
            $pos = $edit[0] + $edit[1];
        }
        return $out . substr($html, $pos);
    }

    
    private static function image($tag, array $sources, $isHero, $belowFold, array $preloaded, array &$counts, $excluded = null)
    {
        
        if (!self::wellFormed($tag)) {
            return $tag;
        }
        $src = self::attr($tag, 'src');
        $srcset = self::attr($tag, 'srcset');
        $fetches = ($src !== null && trim($src) !== '' && stripos(ltrim($src), 'data:') !== 0) || ($srcset !== null && trim($srcset) !== '');
        
        
        if (!$fetches || wps_ic_lazy_verdict::dataSrcIsLazySlot($tag)) {
            return $tag;
        }
        
        if (is_callable($excluded) && call_user_func($excluded, $tag)) {
            $counts['excluded']++;
            return $tag;
        }
        $loading = strtolower(trim((string) self::attr($tag, 'loading')));
        
        if ($loading === 'lazy') {
            return $tag;
        }
        
        if (call_user_func($isHero, $tag)) {
            $counts['hero']++;
            return $tag;
        }
        foreach ($sources as $source) {
            if (call_user_func($isHero, $source)) {
                $counts['hero']++;
                return $tag;
            }
        }
        
        
        if ($preloaded !== []) {
            $names = self::candidates((string) $src, (string) $srcset);
            foreach ($sources as $source) {
                $names = array_merge($names, self::candidates('', (string) self::attr($source, 'srcset')));
            }
            foreach ($names as $name) {
                if (isset($preloaded[self::key($name)])) {
                    $counts['preloaded']++;
                    return $tag;
                }
            }
        }
        
        if (self::iconSized($tag, (string) $src)) {
            $counts['icon']++;
            return $tag;
        }
        $out = $tag;
        
        
        
        $priority = strtolower(trim((string) self::attr($tag, 'fetchpriority')));
        if ($priority !== 'low') {
            $out = self::withAttr($out, 'fetchpriority', 'low');
            $counts['low']++;
            if ($priority === 'high') {
                $counts['high']++;
            }
        }
        
        
        if ($loading === '' && self::attr($tag, 'loading') === null && call_user_func($belowFold, $tag)) {
            $out = self::withAttr($out, 'loading', 'lazy');
            $counts['lazy']++;
        }
        return $out;
    }

    
    private static function preloadedKeys($html, array $masked)
    {
        $keys = [];
        if (stripos($html, '<link') === false || !preg_match_all('/<link\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', $html, $links, PREG_OFFSET_CAPTURE)) {
            return $keys;
        }
        foreach ($links[0] as $one) {
            $tag = $one[0];
            if (self::inside($one[1], $masked) !== null
                || !in_array('preload', preg_split('/\s+/', strtolower(trim((string) self::attr($tag, 'rel')))), true)
                || strtolower(trim((string) self::attr($tag, 'as'))) !== 'image') {
                continue;
            }
            foreach (self::candidates((string) self::attr($tag, 'href'), (string) self::attr($tag, 'imagesrcset')) as $name) {
                $key = self::key($name);
                if ($key !== '') {
                    $keys[$key] = true;
                }
            }
        }
        return $keys;
    }

    
    private static function candidates($src, $srcset)
    {
        $out = [];
        if (trim($src) !== '' && stripos(ltrim($src), 'data:') !== 0) {
            $out[] = trim($src);
        }
        foreach (wpc_srcset_urls($srcset) as $address) {
            if (stripos($address, 'data:') !== 0) {
                $out[] = $address;
            }
        }
        return $out;
    }

    




    private static function key($url)
    {
        if (class_exists('wps_ic_image_preload_set')) {
            return wps_ic_image_preload_set::imageKey($url, true);
        }
        $path = (string) parse_url(html_entity_decode((string) $url, ENT_QUOTES), PHP_URL_PATH);
        return strtolower((string) preg_replace('/(?:-\d+x\d+|-\d+w|-scaled|-rotated)$/i', '', (string) preg_replace('/(?:\.[a-z0-9]{2,5})+$/i', '', basename($path))));
    }

    
    private static function iconSized($tag, $src)
    {
        if (preg_match('/\.svg(?:[?#]|$)/i', trim($src))) {
            return true;
        }
        foreach (['width', 'height'] as $side) {
            $value = self::attr($tag, $side);
            if ($value === null || !preg_match('/^\s*(\d{1,5})(?:px)?\s*$/i', $value, $m) || (int) $m[1] < 1 || (int) $m[1] > self::ICON_MAX_PX) {
                return false;
            }
        }
        return true;
    }

    
    private static function attrs($tag)
    {
        $found = [];
        if (!preg_match('/^<[A-Za-z][A-Za-z0-9-]*/', $tag, $head)) {
            return $found;
        }
        $at = strlen($head[0]);
        $end = strlen($tag);
        while ($at < $end && preg_match('/\G[\s\/]*([^\s"\'>\/=]+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/', $tag, $m, 0, $at)) {
            $value = null;
            if (isset($m[2]) && $m[2] !== '') {
                $raw = $m[2];
                $value = ($raw[0] === '"' || $raw[0] === "'") ? substr($raw, 1, -1) : $raw;
            }
            $found[] = [strtolower($m[1]), $at, strlen($m[0]), $value];
            $at += strlen($m[0]);
        }
        return $found;
    }

    
    private static function wellFormed($tag)
    {
        $attrs = self::attrs($tag);
        if (!preg_match('/^<[A-Za-z][A-Za-z0-9-]*/', $tag, $head)) {
            return false;
        }
        $at = $attrs === [] ? strlen($head[0]) : $attrs[count($attrs) - 1][1] + $attrs[count($attrs) - 1][2];
        return (bool) preg_match('/^[\s\/]*>$/', substr($tag, $at));
    }

    
    private static function attr($tag, $name)
    {
        foreach (self::attrs($tag) as $attr) {
            if ($attr[0] === $name) {
                return $attr[3] === null ? '' : html_entity_decode($attr[3], ENT_QUOTES);
            }
        }
        return null;
    }

    
    private static function withAttr($tag, $name, $value)
    {
        $out = $tag;
        foreach (array_reverse(self::attrs($tag)) as $attr) {
            if ($attr[0] === $name) {
                $out = substr($out, 0, $attr[1]) . substr($out, $attr[1] + $attr[2]);
            }
        }
        $written = preg_replace('/^<([A-Za-z][A-Za-z0-9-]*)/', '<$1 ' . $name . '="' . $value . '"', $out, 1);
        return is_string($written) ? $written : $tag;
    }

    
    private static function masked($html)
    {
        $masked = [];
        if (preg_match_all('#<noscript\b[^>]*>.*?</noscript\s*>|<script\b[^>]*>.*?</script\s*>|<template\b[^>]*>.*?</template\s*>|<style\b[^>]*>.*?</style\s*>|<textarea\b[^>]*>.*?</textarea\s*>|<!--.*?-->#is', $html, $regions, PREG_OFFSET_CAPTURE)) {
            foreach ($regions[0] as $region) {
                $masked[] = [$region[1], $region[1] + strlen($region[0])];
            }
        }
        return $masked;
    }

    
    private static function inside($at, array $ranges)
    {
        foreach ($ranges as $range) {
            if ($at >= $range[0] && $at < $range[1]) {
                return $range;
            }
        }
        return null;
    }

    
    private static function note(array $fields)
    {
        if (function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note(self::NOTE, $fields, isset($fields['state']) && $fields['state'] !== 'applied');
        }
    }
}

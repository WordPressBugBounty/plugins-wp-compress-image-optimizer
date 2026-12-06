<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/image_sizing.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */













































final class wps_ic_image_sizing
{
    
    const BREAKPOINT = '(max-width: 767.98px)';

    
    const DESKTOP_BREAKPOINT = '(min-width: 768px)';

    
    const MEASURE_LIMIT = 40;

    const SVG_PLACEHOLDER = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxMDAwIiBoZWlnaHQ9IjEwMCI+PHBhdGggZD0iTTIgMmgxMDAwdjEwMEgyeiIgZmlsbD0iI2ZmZiIgb3BhY2l0eT0iMCIvPjwvc3ZnPg==';

    
    const CROP_PROBE_LIMIT = 400;

    const SIZES_MEMORY_OPTION = 'wpc_measured_sizes';
    const SIZES_MEMORY_PAGES = 64;
    const SIZES_MEMORY_IMAGES = 128;

    
    private static $measuredDocument = [];
    
    private static $measuredPending = [];

    
    const WITHHELD_REASONS = ['multi-use', 'no-observation', 'one-leg', 'aspect', 'crop-candidate', 'tiny-measurement'];

    
    const CROP_TOLERANCE_PERCENT = 2;

    
    private $device;
    
    private $combined;

    
    private $sizesAnswers = [];
    
    private $sizesCounted = [];
    
    private $dimsAnswers = [];

    
    private $sizesCounts = ['written' => 0, 'withheld' => ['multi-use' => 0, 'no-observation' => 0, 'one-leg' => 0, 'aspect' => 0, 'crop-candidate' => 0, 'tiny-measurement' => 0]];
    private $dimsCounts = ['suffix' => 0, 'meta' => 0, 'observed' => 0, 'measured' => 0, 'withheld' => 0];
    private $pinCount = 0;
    private $pinKinds = ['svg' => 0, 'svg-qw' => 0, 'lazy' => 0, 'hold' => 0];
    private $aspectOverrides = 0;
    private $sameUrlLadders = 0;
    private $receiptWritten = false;

    

    private static $fileFacts = [];
    
    private static $filesMeasured = 0;

    
    private static $cropProbes = 0;

    private static $cropFacts = [];

    




    public function __construct($device = null, $combined = null)
    {
        $this->device = ($device === 'mobile' || $device === 'desktop') ? $device : null;
        $this->combined = ($combined === null) ? null : (bool) $combined;
    }

    public static function off()
    {
        return defined('WPC_IMAGE_SIZING_OFF') && WPC_IMAGE_SIZING_OFF;
    }

    public function device()
    {
        if ($this->device === null) {
            $this->device = (class_exists('wps_rewriteLogic') && !empty(wps_rewriteLogic::$isMobile)) ? 'mobile' : 'desktop';
        }
        return $this->device;
    }

    public function combined()
    {
        if ($this->combined === null) {
            $this->combined = class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_combined_crit_on')
                && wps_rewriteLogic::wpc_combined_crit_on();
        }
        return $this->combined;
    }

    




    public static function fileStem($url)
    {
        $base = basename((string) preg_replace('/[?#].*$/', '', html_entity_decode((string) $url, ENT_QUOTES)));
        $base = (string) preg_replace('/(\.(?:jpe?g|png|gif|webp|avif|svg|bmp|tiff?))+$/i', '', $base);
        $base = (string) preg_replace('/-\d+x\d+$/', '', $base);
        $base = (string) preg_replace('/-scaled$/i', '', $base);
        return strtolower($base);
    }

    

    









    public function sizesFor($src, $tagWidth = 0, $tagHeight = 0, $pageSizes = null, $srcset = null)
    {
        if (self::off()) {
            return ['sizes' => '', 'why' => 'off'];
        }
        $stem = wps_ic_atf_observation::joinKey(html_entity_decode((string) $src, ENT_QUOTES), self::fileStem($src));
        $key = $stem . '|' . (int) $tagWidth . '|' . (int) $tagHeight;
        if (!isset($this->sizesAnswers[$key])) {
            $this->sizesAnswers[$key] = self::observedSizes($stem, (int) $tagWidth, (int) $tagHeight, $this->device(), $this->combined());
        }
        $answer = self::withPageLeg($this->sizesAnswers[$key], $pageSizes, (int) $tagWidth);
        $countKey = $key;
        if ($answer['sizes'] !== '' && $srcset !== null && self::srcsetOffersCrop($src, $srcset, (int) $tagWidth, (int) $tagHeight)) {
            $answer = ['sizes' => '', 'why' => 'crop-candidate'];
            $countKey .= '|' . md5((string) $srcset);
        }
        if ($answer['sizes'] !== '' && self::noShrink()) {
            $raw = $this->sizesAnswers[$key];
            $legs = [];
            if ($raw['why'] === 'one-leg' && isset($raw['leg'])) {
                $legs[$raw['leg'][0]] = (int) $raw['leg'][1];
            } elseif ($this->combined() && preg_match('/\) (\d+)px, (\d+)px$/', $raw['sizes'], $pair)) {
                $legs = ['mobile' => (int) $pair[1], 'desktop' => (int) $pair[2]];
            } elseif (preg_match('/^(\d+)px$/', $raw['sizes'], $single)) {
                $legs = $this->combined() ? ['mobile' => (int) $single[1], 'desktop' => (int) $single[1]] : [$this->device() => (int) $single[1]];
            }
            foreach ($legs as $legDevice => $width) {
                $guarded = self::measuredWidth($src, $width, $legDevice, $tagWidth, $tagHeight, $srcset, false);
                if ($guarded === 0) {
                    $answer = ['sizes' => '', 'why' => 'tiny-measurement'];
                    break;
                }
                $legs[$legDevice] = $guarded;
            }
            if ($answer['sizes'] !== '' && $legs) {
                foreach ($legs as $legDevice => $width) {
                    $legs[$legDevice] = self::measuredWidth($src, $width, $legDevice, $tagWidth, $tagHeight, $srcset);
                }
                if ($raw['why'] === 'one-leg') {
                    $answer['sizes'] = self::mergeOneLeg(key($legs), reset($legs), $pageSizes, $tagWidth);
                } elseif (isset($legs['mobile'], $legs['desktop']) && $legs['mobile'] !== $legs['desktop']) {
                    $answer['sizes'] = self::BREAKPOINT . ' ' . $legs['mobile'] . 'px, ' . $legs['desktop'] . 'px';
                } else {
                    $answer['sizes'] = reset($legs) . 'px';
                }
            }
            $countKey .= '|' . md5((string) $srcset);
        }
        if (!isset($this->sizesCounted[$countKey])) {
            $this->sizesCounted[$countKey] = true;
            if ($answer['sizes'] !== '') {
                $this->sizesCounts['written']++;
            } elseif (isset($this->sizesCounts['withheld'][$answer['why']])) {
                $this->sizesCounts['withheld'][$answer['why']]++;
            }
        }
        return $answer;
    }

    public static function measuredOff()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_measured_sizes') === 1;
    }

    public static function noShrink()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('sizes_no_shrink') === 1;
    }

    
    private static function measuredPage()
    {
        return function_exists('wpc_crit_push_url_key') ? (string) wpc_crit_push_url_key() : '';
    }

    
    public static function noteRenderDocument($html)
    {
        if (!self::noShrink() || self::measuredOff()) {
            return;
        }
        self::$measuredDocument = ['page' => self::measuredPage(), 'images' => []];
        $html = (string) preg_replace('#<(script|style|template|noscript)\b[^>]*>.*?</\1>#is', '', (string) $html);
        preg_match_all('#<picture\b[^>]*>.*?</picture>|' . wps_rewriteLogic::IMG_TAG . '#is', $html, $matches);
        foreach ($matches[0] as $block) {
            if (!preg_match('/' . wps_rewriteLogic::IMG_TAG . '/i', $block, $image)) {
                continue;
            }
            $attrs = [];
            foreach (wps_rewriteLogic::tagAttributes($image[0]) as $attr) {
                $attrs[strtolower($attr['name'])] = wps_rewriteLogic::attributeText($attr['raw']);
            }
            $src = $attrs['src'] ?? '';
            if ($src === '' || stripos($src, 'data:') === 0) {
                $src = $attrs['data-src'] ?? $attrs['data-lazy-src'] ?? $src;
            }
            $stem = wps_ic_atf_observation::joinKey($src, self::fileStem($src));
            if ($stem === '') {
                continue;
            }
            $sets = self::tagSrcsets($image[0]);
            if (preg_match_all('/' . wps_rewriteLogic::openTag('source') . '/i', $block, $sources)) {
                foreach ($sources[0] as $source) {
                    $sets = trim($sets . ', ' . self::tagSrcsets($source), ', ');
                }
            }
            self::$measuredDocument['images'][$stem] = [
                'sig' => md5(serialize([$attrs['width'] ?? null, $attrs['height'] ?? null, $sets])),
                'width' => self::pixelValue($attrs['width'] ?? ''), 'srcset' => $sets,
            ];
        }
    }

    
    public static function measuredWidth($image, $width, $device, $tagWidth = 0, $tagHeight = 0, $srcset = null, $remember = true)
    {
        if (self::measuredOff()) {
            return 0;
        }
        $width = (int) $width;
        $measured = $width;
        if (!self::noShrink() || $width <= 0) {
            return $width;
        }
        if ($device === 'both') {
            $mobile = self::measuredWidth($image, $width, 'mobile', $tagWidth, $tagHeight, $srcset, false);
            $desktop = self::measuredWidth($image, $width, 'desktop', $tagWidth, $tagHeight, $srcset, false);
            if ($mobile === 0 || $desktop === 0) {
                return 0;
            }
            $width = max($mobile, $desktop);
            if ($remember) {
                self::measuredWidth($image, $width, 'mobile', $tagWidth, $tagHeight, $srcset);
                self::measuredWidth($image, $width, 'desktop', $tagWidth, $tagHeight, $srcset);
            }
            return $width;
        }
        $stem = wps_ic_atf_observation::joinKey((string) $image, self::fileStem($image));
        $page = self::measuredPage();
        $fact = self::$measuredDocument['page'] ?? '';
        $fact = $fact === $page ? (self::$measuredDocument['images'][$stem] ?? null) : null;
        if ($fact === null) {
            $fact = ['sig' => md5(serialize([(int) $tagWidth, (int) $tagHeight, (string) $srcset])), 'width' => (int) $tagWidth, 'srcset' => (string) $srcset];
        }
        $entry = $device . '|' . $stem;
        $store = get_option(self::SIZES_MEMORY_OPTION, []);
        $old = self::$measuredPending[$page]['images'][$entry] ?? (is_array($store) ? ($store[$page]['images'][$entry] ?? []) : []);
        if (($old['sig'] ?? '') === $fact['sig']) {
            $width = max($width, (int) ($old['width'] ?? 0));
        }
        $smallest = 0;
        foreach (wpc_srcset_parse($fact['srcset']) as $candidate) {
            if (preg_match('/^(\d+)w$/', (string) ($candidate[1] ?? ''), $m) && (int) $m[1] > 0) {
                $smallest = $smallest > 0 ? min($smallest, (int) $m[1]) : (int) $m[1];
            }
        }
        if ($smallest > 0 && $width * 3 < $smallest && !($fact['width'] > 0 && $fact['width'] <= $width)) {
            if (function_exists('wpc_belt_receipt')) {
                wpc_belt_receipt('sizes-no-shrink', ['why' => 'tiny-measurement', 'in' => $measured, 'min' => $smallest, 'dev' => $device], false, $page);
            }
            return 0;
        }
        if ($width > $measured && function_exists('wpc_belt_receipt')) {
            wpc_belt_receipt('sizes-no-shrink', ['why' => 'retained', 'in' => $measured, 'out' => $width, 'dev' => $device], false, $page);
        }
        if ($remember && $page !== '' && $stem !== '' && (($old['sig'] ?? '') !== $fact['sig'] || $width > (int) ($old['width'] ?? 0))) {
            $time = microtime(true);
            self::$measuredPending[$page]['t'] = $time;
            self::$measuredPending[$page]['images'][$entry] = ['sig' => $fact['sig'], 'width' => $width, 't' => $time];
            add_action('shutdown', [__CLASS__, 'flushMeasuredSizes'], PHP_INT_MAX);
        }
        return $width;
    }

    
    public static function measuredSizes($image, $value, $device, $tagWidth = 0, $tagHeight = 0, $srcset = null)
    {
        if (self::measuredOff()) {
            return '';
        }
        if (!self::noShrink()) {
            return (string) $value;
        }
        $parts = explode(',', (string) $value);
        $widths = [];
        foreach ($parts as &$part) {
            if (preg_match('/(?:^|\s)(\d+)px\s*$/', $part, $match, PREG_OFFSET_CAPTURE)) {
                $width = self::measuredWidth($image, (int) $match[1][0], $device, $tagWidth, $tagHeight, $srcset, false);
                if ($width <= 0) {
                    return '';
                }
                $widths[] = $width;
                $part = substr_replace($part, (string) $width, $match[1][1], strlen($match[1][0]));
            }
        }
        unset($part);
        foreach ($widths as $width) {
            self::measuredWidth($image, $width, $device, $tagWidth, $tagHeight, $srcset);
        }
        return implode(',', $parts);
    }

    
    public static function flushMeasuredSizes()
    {
        $pending = self::$measuredPending;
        self::$measuredPending = [];
        if (!$pending) {
            return;
        }
        $store = get_option(self::SIZES_MEMORY_OPTION, []);
        $store = is_array($store) ? $store : [];
        foreach ($pending as $page => $changes) {
            foreach ($changes['images'] as $key => $value) {
                $old = $store[$page]['images'][$key] ?? [];
                if (($old['sig'] ?? '') === $value['sig']) {
                    $value['width'] = max($value['width'], (int) ($old['width'] ?? 0));
                } elseif (($old['t'] ?? 0) > $value['t']) {
                    continue;
                }
                $store[$page]['images'][$key] = $value;
            }
            $store[$page]['t'] = max($store[$page]['t'] ?? 0, $changes['t']);
            uasort($store[$page]['images'], static function ($a, $b) { return $a['t'] <=> $b['t']; });
            $store[$page]['images'] = array_slice($store[$page]['images'], -self::SIZES_MEMORY_IMAGES, null, true);
        }
        uasort($store, static function ($a, $b) { return $a['t'] <=> $b['t']; });
        $store = array_slice($store, -self::SIZES_MEMORY_PAGES, null, true);
        update_option(self::SIZES_MEMORY_OPTION, $store, false);
    }

    
    public static function tagSrcsets($tag)
    {
        $tag = (string) $tag;
        if (stripos($tag, 'srcset') === false || !class_exists('wps_rewriteLogic') || !method_exists('wps_rewriteLogic', 'tagAttributes')) {
            return '';
        }
        $values = [];
        foreach (wps_rewriteLogic::tagAttributes($tag) as $attribute) {
            $name = strtolower($attribute['name']);
            if (($name === 'srcset' || $name === 'data-srcset') && $attribute['raw'] !== null && trim($attribute['raw']) !== '') {
                $values[] = wps_rewriteLogic::attributeText($attribute['raw']);
            }
        }
        return implode(', ', $values);
    }

    








    public static function srcsetOffersCrop($src, $srcset, $tagWidth = 0, $tagHeight = 0)
    {
        if (!function_exists('wpc_srcset_parse') || trim((string) $srcset) === '') {
            return false;
        }
        $srcId = self::candidateId($src);
        $files = [];
        $ratios = [];
        foreach (wpc_srcset_parse((string) $srcset) as $row) {
            $id = self::candidateId($row[0]);
            $files[$id] = true;
            if ($id !== $srcId && preg_match('/-(\d{1,5})x(\d{1,5})$/', self::candidateName($row[0]), $suffix)
                && (int) $suffix[1] > 0 && (int) $suffix[2] > 0) {
                $ratios[] = [(int) $suffix[1], (int) $suffix[2]];
            }
        }
        if (count($files) < 2 || empty($ratios)) {
            return false;
        }
        $image = null;
        if ((int) $tagWidth > 0 && (int) $tagHeight > 0) {
            $image = [(int) $tagWidth, (int) $tagHeight];
        } else {
            $dims = self::fileDims($src, '', true);
            if (is_array($dims) && $dims['w'] > 0 && $dims['h'] > 0) {
                $image = [(int) round($dims['w']), (int) round($dims['h'])];
            }
        }
        if ($image === null) {
            $image = array_shift($ratios);
        }
        foreach ($ratios as $ratio) {
            if (100 * abs($ratio[0] * $image[1] - $image[0] * $ratio[1]) > self::CROP_TOLERANCE_PERCENT * $image[0] * $ratio[1]) {
                return true;
            }
        }
        return false;
    }

    
    private static function candidateName($url)
    {
        $path = (string) preg_replace('/[?#].*$/', '', html_entity_decode((string) $url, ENT_QUOTES));
        return (string) preg_replace('/(\.(?:jpe?g|png|gif|webp|avif|svg|bmp|tiff?))+$/i', '', basename($path));
    }

    
    private static function candidateId($url)
    {
        $path = (string) preg_replace('/[?#].*$/', '', html_entity_decode((string) $url, ENT_QUOTES));
        $folder = basename(dirname($path));
        return strtolower($folder . '/' . self::candidateName($path));
    }

    
    private static function withPageLeg($answer, $pageSizes, $tagWidth)
    {
        if ($pageSizes === null || $answer['why'] !== 'one-leg' || !isset($answer['leg'])) {
            return $answer;
        }
        return ['sizes' => self::mergeOneLeg($answer['leg'][0], $answer['leg'][1], $pageSizes, $tagWidth), 'why' => 'one-leg-merged'];
    }

    
    public static function observedSizes($stem, $tagWidth, $tagHeight, $device, $combined, $pageSizes = null)
    {
        $withheld = function ($why) { return ['sizes' => '', 'why' => $why]; };
        if (self::measuredOff()) {
            return $withheld('measured-off');
        }
        if ($stem === '' || strlen($stem) < 3 || !preg_match('/^[a-z0-9._@-]+$/', $stem)) {
            return $withheld('no-observation');
        }
        if (isset(wps_ic_atf_observation::multiUseStems(wps_ic_atf_observation::SCOPE_ALL)[$stem])) {
            return $withheld('multi-use');
        }
        $slots = wps_ic_atf_observation::widths(wps_ic_atf_observation::SCOPE_ALL);
        if (!isset($slots[$stem])) {
            return $withheld('no-observation');
        }
        $slot = $slots[$stem];
        $legs = [];
        $aspectDropped = false;
        foreach (['m' => 'mobile', 'd' => 'desktop'] as $leg => $legDevice) {
            $width = (int) $slot[$leg];
            if ($width < 24 || $width > 2000) {
                continue;
            }
            
            
            
            
            
            
            $height = isset($slot[$leg . 'h']) ? (int) $slot[$leg . 'h'] : 0;
            if ($tagWidth > 0 && $tagHeight > 0 && $height > 0
                && abs(($width / $height) / ($tagWidth / $tagHeight) - 1) > 0.34) {
                $aspectDropped = true;
                continue;
            }
            $legs[$legDevice] = $width;
        }
        if ($combined) {
            if (isset($legs['mobile'], $legs['desktop'])) {
                $value = ($legs['mobile'] === $legs['desktop'])
                    ? $legs['desktop'] . 'px'
                    : self::BREAKPOINT . ' ' . $legs['mobile'] . 'px, ' . $legs['desktop'] . 'px';
                return ['sizes' => $value, 'why' => 'observed'];
            }
            if (!$aspectDropped && count($legs) === 1) {
                return self::withPageLeg(['sizes' => '', 'why' => 'one-leg', 'leg' => [key($legs), reset($legs)]], $pageSizes, $tagWidth);
            }
            return $withheld($aspectDropped ? 'aspect' : (empty($legs) ? 'no-observation' : 'one-leg'));
        }
        if (isset($legs[$device])) {
            return ['sizes' => $legs[$device] . 'px', 'why' => 'observed'];
        }
        return $withheld($aspectDropped ? 'aspect' : 'no-observation');
    }

    












    public static function mergeOneLeg($legDevice, $width, $pageSizes, $tagWidth = 0)
    {
        $other = trim((string) $pageSizes);
        $auto = false;
        if (preg_match('/^auto\s*(?:,\s*|$)/i', $other, $autoPrefix)) {
            $auto = true;
            $other = trim(substr($other, strlen($autoPrefix[0])));
        }
        $other = trim((string) preg_replace('/^(?:\(max-width:\s*767\.98px\)|\(min-width:\s*768px\))\s+\d+px\s*,\s*/i', '', $other));
        if ($other === '') {
            $other = ((int) $tagWidth > 0) ? (int) $tagWidth . 'px' : '100vw';
        }
        $breakpoint = ($legDevice === 'mobile') ? self::BREAKPOINT : self::DESKTOP_BREAKPOINT;
        return ($auto ? 'auto, ' : '') . $breakpoint . ' ' . (int) $width . 'px, ' . $other;
    }

    

    






    public function dimsFor($src, $classAttr = '', $offersOtherRungs = false, $styleAttr = '')
    {
        if (self::off()) {
            return null;
        }
        $key = self::fileKey($src) . '|' . ($offersOtherRungs ? 1 : 0) . '|' . (preg_match('/\bwp-image-(\d+)\b/', (string) $classAttr, $m) ? $m[1] : '')
            . (self::styleSetsSize($styleAttr) ? '|styled' : '');
        if (!array_key_exists($key, $this->dimsAnswers)) {
            $answer = self::fileDims($src, $classAttr, $offersOtherRungs, $styleAttr);
            $this->dimsAnswers[$key] = $answer;
            $this->dimsCounts[$answer === null ? 'withheld' : $answer['source']]++;
        }
        return $this->dimsAnswers[$key];
    }

    
    public static function fileDims($src, $classAttr = '', $offersOtherRungs = false, $styleAttr = '')
    {
        if (self::off() || self::styleSetsSize($styleAttr)) {
            return null;
        }
        $src = html_entity_decode((string) $src, ENT_QUOTES);
        if ($src === '' || stripos($src, 'data:') === 0) {
            return null;
        }
        $path = (string) parse_url(preg_replace('/[?#].*$/', '', $src), PHP_URL_PATH);
        $file = basename($path);
        $name = (string) preg_replace('/(\.(?:jpe?g|png|gif|webp|avif|svg|bmp|tiff?))+$/i', '', $file);

        
        if (preg_match('/-(\d{1,5})x(\d{1,5})$/', $name, $suffix) && (int) $suffix[1] > 0 && (int) $suffix[2] > 0) {
            return ['w' => (int) $suffix[1], 'h' => (int) $suffix[2], 'source' => 'suffix'];
        }

        
        $metadata = self::metadataDims($file, $classAttr);
        if ($metadata !== null) {
            return $metadata;
        }

        
        
        
        
        
        
        if (!$offersOtherRungs && class_exists('wps_ic_atf_observation')) {
            $naturalByStem = wps_ic_atf_observation::naturalSizes();
            $natural = isset($naturalByStem[self::fileStem($src)]) ? $naturalByStem[self::fileStem($src)] : [];
            if (count($natural) === 1) {
                $only = reset($natural);
                if ($only[0] >= 8 && $only[1] >= 8) {
                    return ['w' => $only[0], 'h' => $only[1], 'source' => 'observed'];
                }
            }
        }

        
        return self::measure($src);
    }

    
    private static function metadataDims($file, $classAttr)
    {
        if (preg_match('/\bwp-image-(\d+)\b/', (string) $classAttr, $id) && function_exists('wp_get_attachment_metadata')) {
            $meta = wp_get_attachment_metadata((int) $id[1]);
            if (is_array($meta)) {
                $candidates = [];
                if (!empty($meta['file'])) {
                    $candidates[] = [basename((string) $meta['file']), isset($meta['width']) ? $meta['width'] : 0, isset($meta['height']) ? $meta['height'] : 0];
                }
                foreach ((isset($meta['sizes']) && is_array($meta['sizes'])) ? $meta['sizes'] : [] as $size) {
                    if (is_array($size) && !empty($size['file'])) {
                        $candidates[] = [basename((string) $size['file']), isset($size['width']) ? $size['width'] : 0, isset($size['height']) ? $size['height'] : 0];
                    }
                }
                foreach ($candidates as $candidate) {
                    if ($candidate[0] === $file && (int) $candidate[1] > 0 && (int) $candidate[2] > 0) {
                        return ['w' => (int) $candidate[1], 'h' => (int) $candidate[2], 'source' => 'meta'];
                    }
                }
            }
        }
        return null;
    }

    
    public static function sourcePixelWidth($src, $classAttr = '')
    {
        $file = basename((string) parse_url(self::fileKey($src), PHP_URL_PATH));
        $dims = self::metadataDims($file, $classAttr);
        if ($dims === null) {
            $dims = self::measure($src);
        }
        return is_array($dims) ? (int) $dims['w'] : 0;
    }

    public static function isPlaceholderSize($width, $height)
    {
        static $sizes = null;
        if ($sizes === null) {
            $sizes = ['300x150' => true];
            $svg = base64_decode(substr(self::SVG_PLACEHOLDER, strpos(self::SVG_PLACEHOLDER, ',') + 1), true);
            if (preg_match('/\bwidth="(\d+)"/', (string) $svg, $w) && preg_match('/\bheight="(\d+)"/', (string) $svg, $h)) {
                $sizes[(int) $w[1] . 'x' . (int) $h[1]] = true;
            }
        }
        return isset($sizes[(int) $width . 'x' . (int) $height]);
    }

    




    public static function hardCropSrc($src, $meta)
    {
        if (!is_array($meta) || empty($meta['width']) || empty($meta['height']) || (int) $meta['width'] <= 0 || (int) $meta['height'] <= 0) {
            return false;
        }
        $path = (string) parse_url(preg_replace('/[?#].*$/', '', html_entity_decode((string) $src, ENT_QUOTES)), PHP_URL_PATH);
        $name = (string) preg_replace('/(\.(?:jpe?g|png|gif|webp|avif))+$/i', '', basename($path));
        if (!preg_match('/-(\d{1,5})x(\d{1,5})$/', $name, $suffix) || (int) $suffix[1] <= 0 || (int) $suffix[2] <= 0) {
            return false;
        }
        $full = (int) $meta['width'] / (int) $meta['height'];
        $crop = (int) $suffix[1] / (int) $suffix[2];
        return abs($crop - $full) / $full > 0.01;
    }

    public static function authorCropSrcset($tag, array $attributes, array $meta)
    {
        $srcset = $attributes['srcset'] ?? '';
        $metaWidth = (int) ($meta['width'] ?? 0);
        $metaHeight = (int) ($meta['height'] ?? 0);
        if (strpos($srcset, ',') === false || $metaWidth <= 0 || $metaHeight <= 0) {
            return '';
        }

        $seenSrcset = false;
        foreach (wps_rewriteLogic::tagAttributes($tag) as $attribute) {
            $name = strtolower($attribute['name']);
            if ($name === 'data-interchange' || (preg_match('/src[-_]?set/i', $name) && ($name !== 'srcset' || $seenSrcset))) {
                return '';
            }
            $seenSrcset = $seenSrcset || $name === 'srcset';
        }

        $hasFull = false;
        $ratios = [];
        foreach (wpc_srcset_parse($srcset) as [$url, $descriptor]) {
            $file = basename(rawurldecode((string) parse_url($url, PHP_URL_PATH)));
            if (!preg_match('/-([0-9]+)x([0-9]+)$/D', self::candidateName($file), $suffix)) {
                if ($hasFull || $url !== ($attributes['src'] ?? '')) {
                    return '';
                }
                $hasFull = true;
                continue;
            }

            $width = (int) $suffix[1];
            $height = (int) $suffix[2];
            if ($width <= 0 || $height <= 0 || !preg_match('/^([0-9]+)w$/D', $descriptor, $match) || (int) $match[1] !== $width) {
                return '';
            }
            foreach ((array) ($meta['sizes'] ?? []) as $size) {
                if (($size['file'] ?? '') === $file
                    && ((int) ($size['width'] ?? 0) !== $width || (int) ($size['height'] ?? 0) !== $height)) {
                    return '';
                }
            }
            $ratios[] = $width / $height;
        }

        if (count($ratios) < 2) {
            return '';
        }
        $min = min($ratios);
        $max = max($ratios);
        $metaRatio = $metaWidth / $metaHeight;
        if ($max > $min * 1.02 || ($min <= $metaRatio * 1.02 && $max >= $metaRatio * 0.98)) {
            return '';
        }

        $tagWidth = self::pixelValue($attributes['width'] ?? '');
        $tagHeight = self::pixelValue($attributes['height'] ?? '');
        if ($tagWidth > 0 && $tagHeight > 0) {
            $tagRatio = $tagWidth / $tagHeight;
            if ($min <= $tagRatio * 1.02 && $max >= $tagRatio * 0.98) {
                return '';
            }
        }
        return $srcset;
    }

    





    public static function pixelValue($attributeValue)
    {
        return preg_match('/^\s*(\d{1,5})(?:px)?\s*$/i', (string) $attributeValue, $m) ? (int) $m[1] : 0;
    }

    
    public static function tagPixels($tag, $attribute)
    {
        $pattern = '/\s' . preg_quote((string) $attribute, '/') . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i';
        if (!preg_match($pattern, (string) $tag, $m)) {
            return 0;
        }
        foreach ([1, 2, 3] as $group) {
            if (isset($m[$group]) && $m[$group] !== '') {
                return self::pixelValue($m[$group]);
            }
        }
        return 0;
    }

    








    public static function styleSetsSize($styleAttr)
    {
        $styleAttr = html_entity_decode((string) $styleAttr, ENT_QUOTES);
        if ($styleAttr === '' || (stripos($styleAttr, 'width') === false && stripos($styleAttr, 'height') === false)) {
            return false;
        }
        foreach (explode(';', $styleAttr) as $declaration) {
            $colon = strpos($declaration, ':');
            if ($colon === false) {
                continue;
            }
            $property = strtolower(trim(substr($declaration, 0, $colon)));
            if (($property === 'width' || $property === 'height') && trim(substr($declaration, $colon + 1)) !== '') {
                return true;
            }
        }
        return false;
    }

    




    public static function measuredRaster($url)
    {
        if (preg_match('/\.svg$/i', self::fileKey($url))) {
            return null;
        }
        $dims = self::measure($url);
        return $dims === null ? null : ['width' => (int) $dims['w'], 'height' => (int) $dims['h']];
    }

    
    private static function fileKey($src)
    {
        return (string) preg_replace('/[?#].*$/', '', html_entity_decode((string) $src, ENT_QUOTES));
    }

    
    private static function diskPath($key)
    {
        if (!defined('ABSPATH') || !function_exists('site_url')) {
            return '';
        }
        $site = parse_url((string) site_url());
        $url = parse_url(preg_match('#^//#', $key) ? 'https:' . $key : $key);
        if (!is_array($url) || !is_array($site) || empty($url['path'])) {
            return '';
        }
        if (!empty($url['host']) && (empty($site['host']) || strcasecmp($url['host'], $site['host']) !== 0)) {
            return '';
        }
        $relative = (string) $url['path'];
        $sitePath = isset($site['path']) ? trim((string) $site['path'], '/') : '';
        if ($sitePath !== '' && strpos(ltrim($relative, '/'), $sitePath . '/') === 0) {
            $relative = substr(ltrim($relative, '/'), strlen($sitePath));
        }
        $relative = rawurldecode($relative);
        if (strpos($relative, "\0") !== false || wpc_path_has_dot_segment($relative)) {
            return '';
        }
        return rtrim((string) ABSPATH, '/') . '/' . ltrim($relative, '/');
    }

    
    private static function measure($src)
    {
        $key = self::fileKey($src);
        if (array_key_exists($key, self::$fileFacts)) {
            return self::$fileFacts[$key];
        }
        self::$fileFacts[$key] = null;
        if (!function_exists('wpc_image_file_dims')) {
            return null;
        }
        $path = self::diskPath($key);
        if ($path === '' || self::$filesMeasured >= self::MEASURE_LIMIT) {
            return null;
        }
        self::$filesMeasured++;
        $dims = wpc_image_file_dims($path);
        if (is_array($dims) && isset($dims[0], $dims[1]) && $dims[0] > 0 && $dims[1] > 0) {
            self::$fileFacts[$key] = ['w' => $dims[0], 'h' => $dims[1], 'source' => 'measured'];
        }
        return self::$fileFacts[$key];
    }

    




    public static function cropProbe($url)
    {
        $key = self::fileKey($url);
        if (preg_match('/\.svg$/i', $key)) {
            return null;
        }
        $known = isset(self::$fileFacts[$key]) ? self::$fileFacts[$key] : null;
        if (is_array($known)) {
            return ['width' => (int) $known['w'], 'height' => (int) $known['h']];
        }
        $path = function_exists('wpc_image_file_dims') ? self::diskPath($key) : '';
        if ($path === '') {
            return null;
        }
        if (array_key_exists($path, self::$cropFacts)) {
            return self::$cropFacts[$path];
        }
        if (self::$cropProbes >= self::CROP_PROBE_LIMIT) {
            return false;
        }
        self::$cropProbes++;
        $dims = wpc_image_file_dims($path);
        self::$cropFacts[$path] = (is_array($dims) && isset($dims[0], $dims[1]) && $dims[0] > 0 && $dims[1] > 0)
            ? ['width' => (int) $dims[0], 'height' => (int) $dims[1]] : null;
        return self::$cropFacts[$path];
    }

    

    


    public function pinned($kind = '')
    {
        $this->pinCount++;
        if (isset($this->pinKinds[$kind])) {
            $this->pinKinds[$kind]++;
        }
    }

    
    public function holdBox(array $addresses, array $devices)
    {
        if (self::off() || !class_exists('wps_ic_atf_observation')) {
            return null;
        }
        foreach ($addresses as $address) {
            $stem = wps_rewriteLogic::wpc_image_stem($address);
            $box = $stem === '' ? null : wps_ic_atf_observation::cssBox($stem, $devices, $address);
            if ($box !== null && $box[0] <= 5000 && $box[1] <= 5000) {
                return $box;
            }
        }

        return null;
    }

    

    public function aspectOverridden()
    {
        $this->aspectOverrides++;
    }

    public function sameUrlLadderDropped()
    {
        $this->sameUrlLadders++;
    }

    
    public function receipt($uri = '')
    {
        if ($this->receiptWritten || !function_exists('wpc_cache_first_log')) {
            return;
        }
        $this->receiptWritten = true;
        $uri = (string) $uri;
        
        
        
        
        wpc_cache_first_log('img-sizing', '', $uri, [
            'dev'   => $this->combined() ? 'combined' : $this->device(),
            'sizes' => $this->sizesCounts,
            'dims'  => $this->dimsCounts,
            'pins'  => $this->pinCount,
            'pins_svg' => $this->pinKinds['svg'],
            'pins_svg_qw' => $this->pinKinds['svg-qw'],
            'pins_lazy' => $this->pinKinds['lazy'],
            'pins_hold' => $this->pinKinds['hold'],
            'aspect_override' => $this->aspectOverrides,
            'retired_ladder' => class_exists('wps_ic_atf_observation', false) ? (int) wps_ic_atf_observation::$retiredLaddersReplaced : 0,
        ]);
        if (self::$filesMeasured > 0) {
            wpc_cache_first_log('img-dims-measured', '', $uri, ['n' => self::$filesMeasured]);
        }
        if ($this->sameUrlLadders > 0) {
            wpc_cache_first_log('srcset-same-url-dropped', '', $uri, ['n' => $this->sameUrlLadders]);
        }
    }

    
    public function counts()
    {
        return ['sizes' => $this->sizesCounts, 'dims' => $this->dimsCounts, 'pins' => $this->pinCount,
                'measured' => self::$filesMeasured, 'same_url_ladders' => $this->sameUrlLadders];
    }
}

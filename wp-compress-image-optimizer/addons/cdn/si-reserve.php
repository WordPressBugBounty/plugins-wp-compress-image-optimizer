<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cdn/si-reserve.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */
























if (!defined('ABSPATH')) { exit; }

final class wps_ic_si_reserve
{
    const STORE = 'wpc_si_reserve';
    const SPOOL = 'wpc_si_reserve_spool';
    const HOOK = 'wpc_si_reserve_drain';
    const COLS = 5;
    const ROWS = 8;
    const MAX_IMAGES = 4;
    const MAX_BYTES = 400;
    const STORE_CAP = 200;
    const SPOOL_CAP = 40;
    const DRAIN_BATCH = 8;
    const DRAIN_DELAY = 20;
    const MAX_PIXELS = 36000000;

    
    public static function on()
    {
        return function_exists('wpc_policy_cohort')
            && (int) wpc_policy_cohort('si_reserve') === 1
            && (int) wpc_policy_cohort('off_si_reserve') !== 1;
    }

    
    public static function gate($ctx, $headers = null)
    {
        if (!self::on()) {
            return 'off';
        }
        if (!empty($ctx->isAmp)) {
            return 'amp';
        }
        if (class_exists('wps_cdn_rewrite') && wps_cdn_rewrite::wpc_csp_blocks_inline_styles('', $headers)) {
            return 'csp';
        }
        return true;
    }

    
    public static function key($file)
    {
        clearstatcache(true, $file);
        $size = @filesize($file);
        $time = @filemtime($file);
        if ($size === false || $time === false) {
            return '';
        }
        $root = rtrim((string) ABSPATH, '/') . '/';
        $rel = strpos($file, $root) === 0 ? substr($file, strlen($root)) : $file;
        return md5($rel . '|' . (int) $size . '|' . (int) $time);
    }

    
    public static function get($key)
    {
        $store = get_option(self::STORE, []);
        if (!is_array($store) || !isset($store[$key]) || !is_string($store[$key])) {
            return null;
        }
        $cells = $store[$key];
        return $cells === '' || preg_match('/^[0-9a-f]{' . (self::COLS * self::ROWS * 3) . '}$/', $cells) ? $cells : null;
    }

    
    public static function put($key, $cells)
    {
        $store = get_option(self::STORE, []);
        $store = is_array($store) ? $store : [];
        unset($store[$key]);
        $store[$key] = (string) $cells;
        while (count($store) > self::STORE_CAP) {
            reset($store);
            unset($store[key($store)]);
        }
        update_option(self::STORE, $store, false);
    }

    
    public static function declarations($cells)
    {
        $layers = [];
        $positions = [];
        for ($col = 0; $col < self::COLS; $col++) {
            $stops = [];
            for ($row = 0; $row < self::ROWS; $row++) {
                $stops[] = '#' . substr($cells, ($row * self::COLS + $col) * 3, 3);
            }
            $layers[] = 'linear-gradient(' . implode(',', $stops) . ')';
            $positions[] = (int) round($col * 100 / (self::COLS - 1)) . '%';
        }
        $text = 'background-image:' . implode(',', $layers) . ';background-size:' . round(100 / self::COLS, 2) . '% 100%'
            . ';background-position-x:' . implode(',', $positions) . ';background-repeat:repeat-y';
        return strlen($text) <= self::MAX_BYTES ? $text : '';
    }

    
    private static function attr($tag, $name)
    {
        return preg_match('/\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $m) ? html_entity_decode($m[1] !== '' ? $m[1] : (isset($m[2]) ? $m[2] : ''), ENT_QUOTES) : '';
    }

    
    private static function address($tag)
    {
        foreach (['src', 'data-wpc-qw-src', 'data-src', 'data-wpc-src'] as $name) {
            $value = self::attr($tag, $name);
            if ($value !== '' && stripos($value, 'data:') !== 0) {
                return $value;
            }
        }
        return '';
    }

    
    private static function reserved($tag)
    {
        return (preg_match('/\swidth\s*=\s*["\']?\d/i', $tag) && preg_match('/\sheight\s*=\s*["\']?\d/i', $tag))
            || stripos(self::attr($tag, 'style'), 'aspect-ratio') !== false;
    }

    
    private static function withStyle($tag, $declarations)
    {
        if (preg_match('/\sstyle\s*=\s*(["\'])(.*?)\1/is', $tag, $m, PREG_OFFSET_CAPTURE)) {
            $value = rtrim($m[2][0], "; \t\r\n");
            $joined = ($value === '' ? '' : $value . ';') . $declarations;
            return substr($tag, 0, $m[2][1]) . $joined . substr($tag, $m[2][1] + strlen($m[2][0]));
        }
        return (string) preg_replace('/(\s*\/?>)$/', ' style="' . $declarations . '"$1', $tag, 1);
    }

    
    public static function stage($html, $ctx)
    {
        if (!is_string($html) || $html === '' || stripos($html, '<img') === false || !class_exists('wps_ic_atf_observation')) {
            return $html;
        }
        if ((isset($ctx->heroLqip) && $ctx->heroLqip !== null) || strpos($html, 'id="wpc-hero-lqip"') !== false) {
            return $html;
        }
        $device = (class_exists('wps_rewriteLogic') && !empty(wps_rewriteLogic::$isMobile)) ? 'mobile' : 'desktop';
        $rows = [];
        $multi = wps_ic_atf_observation::multiUseStems(wps_ic_atf_observation::SCOPE_ATF);
        foreach (wps_ic_atf_observation::rows(wps_ic_atf_observation::SCOPE_ATF, $device) as $entry) {
            $key = wps_ic_atf_observation::rowKey((string) $entry['stem'], false, $entry);
            if ($key !== '' && !isset($multi[$key]) && !isset($rows[$key])) {
                $rows[$key] = $entry;
            }
        }
        if ($rows === []) {
            return $html;
        }
        $masked = wps_ic_img_lqip::masked($html);
        if (!preg_match_all('~' . wps_rewriteLogic::IMG_TAG . '~i', $html, $found, PREG_OFFSET_CAPTURE)) {
            return $html;
        }
        $tags = [];
        $uses = [];
        foreach ($found[0] as $hit) {
            if (wps_ic_img_lqip::inside($hit[1], $masked) !== null) {
                continue;
            }
            $address = self::address($hit[0]);
            $key = $address === '' ? '' : wps_ic_atf_observation::joinKey($address, wps_ic_image_sizing::fileStem($address));
            if ($key !== '') {
                $uses[$key] = isset($uses[$key]) ? $uses[$key] + 1 : 1;
            }
            $tags[] = [$hit[1], $hit[0], $key];
        }
        $edits = [];
        $queue = [];
        foreach ($tags as $tag) {
            if (count($edits) >= self::MAX_IMAGES) {
                break;
            }
            list($at, $text, $key) = $tag;
            if ($key === '' || !isset($rows[$key]) || $uses[$key] !== 1
                || strpos($text, wps_ic_img_lqip::MARK . '=') !== false || stripos(self::attr($text, 'style'), 'background') !== false || !self::reserved($text)) {
                continue;
            }
            $file = '';
            foreach ([isset($rows[$key]['url']) ? $rows[$key]['url'] : '', isset($rows[$key]['entry_url']) ? $rows[$key]['entry_url'] : '', self::address($text)] as $url) {
                $file = wps_ic_atf_observation::uploadFilePath($url);
                if ($file !== '') {
                    break;
                }
            }
            $store = $file === '' ? '' : self::key($file);
            if ($store === '') {
                continue;
            }
            $cells = self::get($store);
            if ($cells === null) {
                $queue[$store] = $file;
                continue;
            }
            $declarations = $cells === '' ? '' : self::declarations($cells);
            if ($declarations !== '') {
                $edits[] = [$at, $text, self::withStyle($text, $declarations)];
            }
        }
        if ($queue !== []) {
            self::enqueue($queue);
        }
        foreach (array_reverse($edits) as $edit) {
            $html = substr($html, 0, $edit[0]) . $edit[2] . substr($html, $edit[0] + strlen($edit[1]));
        }
        return $html;
    }

    
    public static function enqueue(array $files)
    {
        $spool = get_option(self::SPOOL, []);
        $spool = is_array($spool) ? $spool : [];
        $root = rtrim((string) ABSPATH, '/') . '/';
        $added = false;
        foreach ($files as $key => $file) {
            if (isset($spool[$key]) || count($spool) >= self::SPOOL_CAP) {
                continue;
            }
            $spool[$key] = strpos($file, $root) === 0 ? substr($file, strlen($root)) : $file;
            $added = true;
        }
        if ($added) {
            update_option(self::SPOOL, $spool, false);
        }
        if ($spool !== [] && wp_next_scheduled(self::HOOK) === false) {
            wp_schedule_single_event(time() + self::DRAIN_DELAY, self::HOOK);
        }
    }

    
    public static function drain()
    {
        if (!self::on()) {
            return;
        }
        $spool = get_option(self::SPOOL, []);
        $spool = is_array($spool) ? $spool : [];
        $done = 0;
        foreach ($spool as $key => $rel) {
            if ($done >= self::DRAIN_BATCH) {
                break;
            }
            $done++;
            unset($spool[$key]);
            $file = rtrim((string) ABSPATH, '/') . '/' . ltrim((string) $rel, '/');
            $now = is_file($file) ? self::key($file) : '';
            if ($now !== '' && self::get($now) === null) {
                $cells = self::colors($file);
                self::put($now, $cells === null ? '' : $cells);
            }
        }
        update_option(self::SPOOL, $spool, false);
        if ($spool !== [] && wp_next_scheduled(self::HOOK) === false) {
            wp_schedule_single_event(time() + self::DRAIN_DELAY, self::HOOK);
        }
    }

    
    public static function colors($file)
    {
        $size = @getimagesize($file);
        if (!is_array($size) || (int) $size[0] < 1 || (int) $size[1] < 1 || (int) $size[0] * (int) $size[1] > self::MAX_PIXELS) {
            return null;
        }
        $w = self::COLS * 8;
        $h = self::ROWS * 8;
        $pixels = self::sampleGd($file, $w, $h);
        if ($pixels === null) {
            $pixels = self::sampleImagick($file, $w, $h);
        }
        if ($pixels === null) {
            return null;
        }
        $cells = '';
        for ($row = 0; $row < self::ROWS; $row++) {
            for ($col = 0; $col < self::COLS; $col++) {
                $sum = [0, 0, 0];
                for ($y = 0; $y < 8; $y++) {
                    for ($x = 0; $x < 8; $x++) {
                        $p = $pixels[($row * 8 + $y) * $w + $col * 8 + $x];
                        if ($p[3] > 0) {
                            return '';
                        }
                        $sum[0] += $p[0];
                        $sum[1] += $p[1];
                        $sum[2] += $p[2];
                    }
                }
                foreach ($sum as $total) {
                    $cells .= dechex((int) round($total / 64 / 17));
                }
            }
        }
        return $cells;
    }

    
    private static function sampleGd($file, $w, $h)
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagecreatetruecolor')) {
            return null;
        }
        $blob = @file_get_contents($file);
        if (is_string($blob) && function_exists('wpc_v2_variant_identity_gd_may_decode') && !wpc_v2_variant_identity_gd_may_decode($blob)) {
            return null;
        }
        $source = is_string($blob) ? @imagecreatefromstring($blob) : false;
        if (!$source) {
            return null;
        }
        $canvas = @imagecreatetruecolor($w, $h);
        if (!$canvas) {
            imagedestroy($source);
            return null;
        }
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $w, $h, imagesx($source), imagesy($source));
        $pixels = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($canvas, $x, $y);
                $pixels[] = [($c >> 16) & 255, ($c >> 8) & 255, $c & 255, ($c >> 24) & 127];
            }
        }
        imagedestroy($source);
        imagedestroy($canvas);
        return $pixels;
    }

    
    private static function sampleImagick($file, $w, $h)
    {
        if (!class_exists('Imagick')) {
            return null;
        }
        try {
            $image = new Imagick($file . '[0]');
            $image->setImageBackgroundColor('black');
            $image->resizeImage($w, $h, Imagick::FILTER_TRIANGLE, 1);
            $raw = $image->exportImagePixels(0, 0, $w, $h, 'RGBA', Imagick::PIXEL_CHAR);
            $image->clear();
        } catch (\Throwable $e) {
            return null;
        }
        $pixels = [];
        for ($i = 0; $i + 3 < count($raw); $i += 4) {
            $pixels[] = [$raw[$i], $raw[$i + 1], $raw[$i + 2], $raw[$i + 3] < 255 ? 127 : 0];
        }
        return count($pixels) === $w * $h ? $pixels : null;
    }
}

if (function_exists('add_action') && !function_exists('wpc_cron_lane_load_core') && !(defined('DOING_CRON') && DOING_CRON) && !(defined('WP_CLI') && WP_CLI)) {
    add_action(wps_ic_si_reserve::HOOK, [wps_ic_si_reserve::class, 'drain']);
}

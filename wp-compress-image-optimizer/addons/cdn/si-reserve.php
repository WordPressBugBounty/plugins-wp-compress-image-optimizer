<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cdn/si-reserve.php
 *
 * Stage si_reserve: a CSS gradient of the image's own colours as the background of each first-screen
 * <img> (cohort si_reserve; cohort off_si_reserve is the kill: render, queue and drain are then the
 * bytes and behaviour of a build without this file).
 *
 * Tag: an <img> whose file has a row in the page's own lcp.json (wps_ic_atf_observation::rows), that
 * the page uses once, whose box is reserved by width and height or an aspect-ratio, with no
 * background in its style and no img_lqip marker. Written: the declarations added to its style
 * attribute (5 columns x 8 rows of 3-digit hex, one vertical gradient per column, 400 bytes at most). src, srcset, loading, width and
 * height are not touched. Nothing is written on a page that carries the background hero placeholder.
 *
 * Colours: wps_ic_si_reserve::colors (GD, else Imagick; 40 x 64 downscale, 8 x 8 block means), kept in
 * the option wpc_si_reserve under md5(upload-relative path | size | mtime), at most STORE_CAP keys;
 * '' marks a file that gets no reserve (transparency, unreadable). A render with no kept colours
 * writes nothing for that tag and spools its file (option wpc_si_reserve_spool) with one scheduled
 * wpc_si_reserve_drain, which computes DRAIN_BATCH files per run. The render opens no image.
 *
 * @package wp-compress-image-optimizer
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

    /** True when the lever is on and its kill is not: the one reader of both cohorts. */
    public static function on()
    {
        return function_exists('wpc_policy_cohort')
            && (int) wpc_policy_cohort('si_reserve') === 1
            && (int) wpc_policy_cohort('off_si_reserve') !== 1;
    }

    /** The stage table's gate: true, or why the stage does not run ('off' first, so a default render does no other work). */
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

    /** The store key of a file: upload-relative path, size and mtime; '' when the file cannot be read. */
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

    /** The cells kept for a key ('rgbrgb…', COLS * ROWS * 3 hex digits), '' for a file that gets no reserve, null when nothing is kept. */
    public static function get($key)
    {
        $store = get_option(self::STORE, []);
        if (!is_array($store) || !isset($store[$key]) || !is_string($store[$key])) {
            return null;
        }
        $cells = $store[$key];
        return $cells === '' || preg_match('/^[0-9a-f]{' . (self::COLS * self::ROWS * 3) . '}$/', $cells) ? $cells : null;
    }

    /** Keeps the cells (or '' for no reserve) of a key; the oldest write leaves first past STORE_CAP. */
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

    /** The style declarations that paint the cells: one vertical gradient per column, each laid across its own column of the box. */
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

    /** The first attribute value of a tag by name, or ''. */
    private static function attr($tag, $name)
    {
        return preg_match('/\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $m) ? html_entity_decode($m[1] !== '' ? $m[1] : (isset($m[2]) ? $m[2] : ''), ENT_QUOTES) : '';
    }

    /** The address a tag loads: src, else the carriers the lazy lanes move it to; a data: address is no address. */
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

    /** Whether the tag's box is reserved before the file lands: width and height attributes, or an aspect-ratio in its style. */
    private static function reserved($tag)
    {
        return (preg_match('/\swidth\s*=\s*["\']?\d/i', $tag) && preg_match('/\sheight\s*=\s*["\']?\d/i', $tag))
            || stripos(self::attr($tag, 'style'), 'aspect-ratio') !== false;
    }

    /** The tag with the declarations added to its style attribute (made if it has none). */
    private static function withStyle($tag, $declarations)
    {
        if (preg_match('/\sstyle\s*=\s*(["\'])(.*?)\1/is', $tag, $m, PREG_OFFSET_CAPTURE)) {
            $value = rtrim($m[2][0], "; \t\r\n");
            $joined = ($value === '' ? '' : $value . ';') . $declarations;
            return substr($tag, 0, $m[2][1]) . $joined . substr($tag, $m[2][1] + strlen($m[2][0]));
        }
        return (string) preg_replace('/(\s*\/?>)$/', ' style="' . $declarations . '"$1', $tag, 1);
    }

    /** The stage: the reserve on each first-screen <img> that has stored colours, a queued computation for each that has none. */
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

    /** Spools the files (key => upload-relative path) and schedules the one drain. */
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

    /** The drain: computes and keeps the colours of up to DRAIN_BATCH spooled files, then schedules itself again while any remain. */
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

    /** The cells of a file ('' for a file with transparency, null when it cannot be read): a 40 x 64 downscale averaged over 8 x 8 blocks, each channel to one hex digit. */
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

    /** The w x h samples [r, g, b, alpha 0-127] of a file through GD, or null. */
    private static function sampleGd($file, $w, $h)
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagecreatetruecolor')) {
            return null;
        }
        $blob = @file_get_contents($file);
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

    /** The same samples through Imagick, or null. */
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

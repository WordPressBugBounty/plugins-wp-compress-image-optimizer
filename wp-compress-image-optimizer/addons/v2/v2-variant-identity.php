<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-variant-identity.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */





































































if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('wpc_v2_variant_identity')) {

    





    function wpc_v2_variant_identity_threshold()
    {
        $t = 15.0;
        return function_exists('apply_filters') ? (float) apply_filters('wpc_variant_identity_threshold', $t) : $t;
    }

    






    function wpc_v2_variant_identity_size_threshold()
    {
        $t = 6.0;
        return function_exists('apply_filters') ? (float) apply_filters('wpc_variant_identity_size_threshold', $t) : $t;
    }

    
    function wpc_v2_variant_identity_size_slack()
    {
        return 1;
    }

    
    function wpc_v2_variant_identity_max_pixels()
    {
        return 25000000;
    }

    
    function wpc_v2_variant_identity_exts()
    {
        return ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];
    }

    
    function wpc_v2_variant_identity_on()
    {
        if (defined('WPC_VARIANT_IDENTITY_OFF') && WPC_VARIANT_IDENTITY_OFF) {
            return false;
        }
        return function_exists('apply_filters') ? (bool) apply_filters('wpc_variant_identity_on', true) : true;
    }

    







    function wpc_v2_variant_identity_sweep_mode($deep = true)
    {
        if (!wpc_v2_variant_identity_on()) {
            return 'off';
        }
        $mode = function_exists('apply_filters') ? apply_filters('wpc_variant_identity_sweep_mode', null) : null;
        if ($mode === null && function_exists('wp_load_alloptions')) {
            $all = wp_load_alloptions();
            $mode = is_array($all) && isset($all['wpc_variant_identity_sweep_mode']) ? $all['wpc_variant_identity_sweep_mode'] : null;
        }
        if ($deep && $mode === null && function_exists('get_option')) {
            $mode = get_option('wpc_variant_identity_sweep_mode', null);
        }
        if ($mode === null || $mode === '' || $mode === true) {
            return 'run';
        }
        if ($mode === false) {
            return 'off';
        }
        $mode = is_string($mode) ? strtolower(trim($mode)) : '';
        if ($mode === 'run' || $mode === 'off') {
            return $mode;
        }
        return 'dry';
    }

    
    function wpc_v2_variant_identity_sweep_dry($set = null)
    {
        static $dry = false;
        if ($set !== null) {
            $dry = (bool) $set;
        }
        return $dry;
    }

    
    function wpc_v2_variant_identity_sweep_state_key()
    {
        return wpc_v2_variant_identity_sweep_dry() ? 'wpc_variant_identity_sweep_dry' : 'wpc_variant_identity_sweep';
    }

    
    function wpc_v2_variant_identity_sweep_part_key()
    {
        return wpc_v2_variant_identity_sweep_dry() ? 'wpc_variant_identity_sweep_dry_part' : 'wpc_variant_identity_sweep_part';
    }

    





    function wpc_v2_variant_identity_decoders()
    {
        static $caps = null;
        if ($caps !== null) {
            return $caps;
        }
        $caps = ['gd' => false, 'avif' => false, 'webp' => false, 'imagick' => false];
        try {
            if (function_exists('imagecreatefromstring') && function_exists('imagecreatetruecolor')) {
                $caps['gd'] = true;
                foreach (['webp' => 'imagewebp', 'avif' => 'imageavif'] as $format => $encoder) {
                    if (!function_exists($encoder)) {
                        continue;
                    }
                    $probe = @imagecreatetruecolor(2, 2);
                    if (!$probe) {
                        continue;
                    }
                    ob_start();
                    $wrote = @$encoder($probe, null, 60);
                    $blob = (string) ob_get_clean();
                    wpc_v2_variant_identity_free($probe);
                    if ($wrote && $blob !== '') {
                        $back = @imagecreatefromstring($blob);
                        if ($back) {
                            $caps[$format] = true;
                            wpc_v2_variant_identity_free($back);
                        }
                    }
                }
            }
            if (class_exists('Imagick')) {
                $caps['imagick'] = true;
                $formats = (array) @Imagick::queryFormats('*');
                if (in_array('AVIF', $formats, true)) {
                    $caps['avif'] = true;
                }
                if (in_array('WEBP', $formats, true)) {
                    $caps['webp'] = true;
                }
            }
        } catch (\Throwable $e) {
            return $caps;
        }
        return $caps;
    }

    
    function wpc_v2_variant_identity_decoders_seen()
    {
        $caps = wpc_v2_variant_identity_decoders();
        return function_exists('apply_filters') ? (array) apply_filters('wpc_variant_identity_decoders', $caps) + $caps : $caps;
    }

    
    function wpc_v2_variant_identity_free(&$image)
    {
        if (PHP_VERSION_ID < 80000 && is_resource($image) && function_exists('imagedestroy')) {
            @imagedestroy($image);
        }
        $image = null;
    }

    
    function wpc_v2_variant_identity_format($bytes)
    {
        $head = substr((string) $bytes, 0, 16);
        if (strncmp($head, "\xFF\xD8\xFF", 3) === 0) {
            return 'jpeg';
        }
        if (strncmp($head, "\x89PNG", 4) === 0) {
            return 'png';
        }
        if (strncmp($head, 'GIF8', 4) === 0) {
            return 'gif';
        }
        if (strncmp($head, 'RIFF', 4) === 0 && substr($head, 8, 4) === 'WEBP') {
            return 'webp';
        }
        if (substr($head, 4, 4) === 'ftyp' && in_array(substr($head, 8, 4), ['avif', 'avis'], true)) {
            return 'avif';
        }
        return '';
    }

    
    function wpc_v2_variant_identity_gd_fatal()
    {
        $fatal = defined('GD_BUNDLED') && GD_BUNDLED && PHP_VERSION_ID < 80100;
        return function_exists('apply_filters') ? (bool) apply_filters('wpc_variant_identity_gd_fatal', $fatal) : $fatal;
    }

    
    function wpc_v2_variant_identity_can_verify($format)
    {
        $caps = wpc_v2_variant_identity_decoders_seen();
        $format = strtolower((string) $format);
        if ($format === 'avif' || $format === 'webp') {
            return !empty($caps[$format]) && !wpc_v2_variant_identity_gd_fatal();
        }
        return in_array($format, ['jpeg', 'jpg', 'png', 'gif', 'jpeg_png'], true) && (!empty($caps['gd']) || !empty($caps['imagick']));
    }

    
    function wpc_v2_variant_identity_grid_complete($id, array $claim)
    {
        if (($claim['grid_complete'] ?? null) !== 336 || (int) $id <= 0 || !class_exists('wps_ic_image_variants')) {
            return 0;
        }
        return wps_ic_image_variants::clear_identity_mismatches((int) $id);
    }

    
    function wpc_v2_variant_identity_gd_may_decode($bytes, $format = null)
    {
        $format = $format === null ? wpc_v2_variant_identity_format($bytes) : $format;
        return !(($format === 'webp' || $format === 'avif') && wpc_v2_variant_identity_gd_fatal());
    }

    
    function wpc_v2_variant_identity_memory_limit()
    {
        $raw = trim((string) @ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') {
            return 0;
        }
        $n = (float) $raw;
        $unit = strtolower(substr($raw, -1));
        if ($unit === 'g') {
            $n *= 1073741824;
        } elseif ($unit === 'm') {
            $n *= 1048576;
        } elseif ($unit === 'k') {
            $n *= 1024;
        }
        return (int) $n;
    }

    
    function wpc_v2_variant_identity_fits($w, $h)
    {
        $limit = wpc_v2_variant_identity_memory_limit();
        if ($limit <= 0) {
            return true;
        }
        $need = ((int) $w * (int) $h * 6) + 4194304;
        return $need <= ($limit - (int) memory_get_usage());
    }

    
    function wpc_v2_variant_identity_gd_grid($image, $background)
    {
        $cell = @imagecreatetruecolor(16, 16);
        if (!$cell) {
            return null;
        }
        imagealphablending($cell, true);
        imagefill($cell, 0, 0, imagecolorallocate($cell, $background, $background, $background));
        imagecopyresampled($cell, $image, 0, 0, 0, 0, 16, 16, imagesx($image), imagesy($image));
        $grid = [];
        for ($y = 0; $y < 16; $y++) {
            for ($x = 0; $x < 16; $x++) {
                $c = imagecolorat($cell, $x, $y);
                $grid[] = 0.299 * (($c >> 16) & 255) + 0.587 * (($c >> 8) & 255) + 0.114 * ($c & 255);
            }
        }
        wpc_v2_variant_identity_free($cell);
        return $grid;
    }

    
    function wpc_v2_variant_identity_gd_print($image)
    {
        if (!imageistruecolor($image) && function_exists('imagepalettetotruecolor')) {
            imagepalettetotruecolor($image);
        }
        $w = imagesx($image);
        $h = imagesy($image);
        $grids = [];
        foreach ([255, 0, 128] as $bg) {
            $g = wpc_v2_variant_identity_gd_grid($image, $bg);
            if ($g === null) {
                return null;
            }
            $grids[$bg] = $g;
        }
        return ['w' => $w, 'h' => $h, 'g' => $grids];
    }

    
    function wpc_v2_variant_identity_imagick_print($bytes)
    {
        $im = new Imagick();
        try {
            $im->pingImageBlob($bytes);
            $w = (int) $im->getImageWidth();
            $h = (int) $im->getImageHeight();
            $im->clear();
            if ($w <= 0 || $h <= 0) {
                return ['ok' => false, 'reason' => 'undecodable'];
            }
            if ($w * $h > wpc_v2_variant_identity_max_pixels()) {
                return ['ok' => false, 'reason' => 'large'];
            }
            if (!wpc_v2_variant_identity_fits($w, $h)) {
                return ['ok' => false, 'reason' => 'memory'];
            }
            $im->readImageBlob($bytes);
            $im->setFirstIterator();
            if ((int) $im->getNumberImages() > 1) {
                $frame = $im->getImage();
                $im->clear();
                $im = $frame;
            }
            $grids = [];
            foreach ([255, 0, 128] as $bg) {
                $im->setImageBackgroundColor(new ImagickPixel('rgb(' . $bg . ',' . $bg . ',' . $bg . ')'));
                $flat = $im->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
                $flat->resizeImage(16, 16, Imagick::FILTER_BOX, 1);
                $px = $flat->exportImagePixels(0, 0, 16, 16, 'RGB', Imagick::PIXEL_CHAR);
                $flat->clear();
                $grid = [];
                for ($i = 0; $i + 2 < count($px); $i += 3) {
                    $grid[] = 0.299 * $px[$i] + 0.587 * $px[$i + 1] + 0.114 * $px[$i + 2];
                }
                if (count($grid) !== 256) {
                    return ['ok' => false, 'reason' => 'undecodable'];
                }
                $grids[$bg] = $grid;
            }
            return ['ok' => true, 'w' => $w, 'h' => $h, 'g' => $grids];
        } catch (\Throwable $e) {
            return ['ok' => false, 'reason' => 'undecodable'];
        } finally {
            $im->clear();
        }
    }

    



    function wpc_v2_variant_identity_print($bytes)
    {
        $bytes = (string) $bytes;
        $format = wpc_v2_variant_identity_format($bytes);
        if ($format === '') {
            return ['ok' => false, 'reason' => 'undecodable'];
        }
        $caps = wpc_v2_variant_identity_decoders_seen();
        $info = @getimagesizefromstring($bytes);
        $w = is_array($info) ? (int) $info[0] : 0;
        $h = is_array($info) ? (int) $info[1] : 0;
        if ($w > 0 && $h > 0) {
            if ($w * $h > wpc_v2_variant_identity_max_pixels()) {
                return ['ok' => false, 'reason' => 'large'];
            }
            if ($format === 'jpeg' && isset($info['channels']) && (int) $info['channels'] === 4) {
                return ['ok' => false, 'reason' => 'cmyk'];
            }
            if (!wpc_v2_variant_identity_fits($w, $h)) {
                return ['ok' => false, 'reason' => 'memory'];
            }
            $gd_decodes = $caps['gd'] && ($format === 'avif' ? $caps['avif'] : ($format === 'webp' ? $caps['webp'] : true)) && wpc_v2_variant_identity_gd_may_decode($bytes, $format);
            if ($gd_decodes) {
                $image = @imagecreatefromstring($bytes);
                if ($image) {
                    $print = wpc_v2_variant_identity_gd_print($image);
                    wpc_v2_variant_identity_free($image);
                    if ($print !== null) {
                        return ['ok' => true] + $print;
                    }
                }
            }
        }
        if ($caps['imagick'] && class_exists('Imagick')) {
            return wpc_v2_variant_identity_imagick_print($bytes);
        }
        return ['ok' => false, 'reason' => ($format === 'avif' || $format === 'webp') && !$caps[$format] ? 'no-decoder' : 'undecodable'];
    }

    
    function wpc_v2_variant_identity_orient(array $grid, $k)
    {
        $rows = [];
        for ($y = 0; $y < 16; $y++) {
            $rows[$y] = array_slice($grid, $y * 16, 16);
            if ($k >> 2) {
                $rows[$y] = array_reverse($rows[$y]);
            }
        }
        for ($turn = 0; $turn < ($k & 3); $turn++) {
            $next = [];
            for ($y = 0; $y < 16; $y++) {
                for ($x = 0; $x < 16; $x++) {
                    $next[$y][$x] = $rows[15 - $x][$y];
                }
            }
            $rows = $next;
        }
        $out = [];
        for ($y = 0; $y < 16; $y++) {
            for ($x = 0; $x < 16; $x++) {
                $out[] = $rows[$y][$x];
            }
        }
        return $out;
    }

    function wpc_v2_variant_identity_mad(array $a, array $b)
    {
        $sum = 0.0;
        foreach ($a as $i => $v) {
            $sum += abs($v - $b[$i]);
        }
        return $sum / count($a);
    }

    
    function wpc_v2_variant_identity_has_alpha(array $print)
    {
        return wpc_v2_variant_identity_mad($print['g'][255], $print['g'][0]) > 1.5;
    }

    







    function wpc_v2_variant_identity_compare(array $source, array $variant, $strict, $size = false)
    {
        $threshold = $size ? wpc_v2_variant_identity_size_threshold() : wpc_v2_variant_identity_threshold();
        $source_ar = $source['w'] / max(1, $source['h']);
        $variant_ar = $variant['w'] / max(1, $variant['h']);
        $src_alpha = wpc_v2_variant_identity_has_alpha($source);
        $var_alpha = wpc_v2_variant_identity_has_alpha($variant);
        $best = null;
        for ($k = 0; $k < 8; $k++) {
            if ($size && $k !== 0) {
                continue;
            }
            $ar = ($k & 1) ? 1 / $source_ar : $source_ar;
            if (abs($variant_ar / $ar - 1) > 0.03) {
                continue;
            }
            $oriented = [];
            foreach ([255, 0, 128] as $bg) {
                $oriented[$bg] = wpc_v2_variant_identity_orient($source['g'][$bg], $k);
            }
            foreach ([255, 0] as $bg) {
                $d = wpc_v2_variant_identity_mad($oriented[$bg], $variant['g'][$bg]);
                $best = $best === null ? $d : min($best, $d);
            }
            if ($src_alpha && !$var_alpha) {
                $d = wpc_v2_variant_identity_mad($oriented[128], $variant['g'][255]);
                $best = min($best, $d);
            }
        }
        if ($best === null) {
            return $strict
                ? ['verdict' => 'mismatch', 'reason' => 'aspect', 'distance' => null]
                : ['verdict' => 'unverified', 'reason' => 'aspect-differs', 'distance' => null];
        }
        $best = round($best, 2);
        if ($best <= $threshold) {
            return ['verdict' => 'match', 'reason' => 'picture', 'distance' => $best];
        }
        if ($src_alpha && !$var_alpha) {
            return ['verdict' => 'unverified', 'reason' => 'alpha-flattened', 'distance' => $best];
        }
        return ['verdict' => 'mismatch', 'reason' => $size ? 'size-crop' : 'picture', 'distance' => $best];
    }

    







    function wpc_v2_variant_identity_wp_size($dest)
    {
        $dest = (string) $dest;
        $ext = strtolower((string) pathinfo($dest, PATHINFO_EXTENSION));
        if ($ext === '') {
            return null;
        }
        $stem = substr($dest, 0, -(strlen($ext) + 1));
        if (!preg_match('/-(\d+)x(\d+)$/', $stem, $name)) {
            return null;
        }
        $bases = [substr($stem, 0, -strlen($name[0]))];
        $bases[] = $bases[0] . '-scaled';
        $raster = ['jpg', 'jpeg', 'png', 'gif', 'JPG', 'JPEG', 'PNG', 'GIF'];
        $parents = [];
        foreach (array_merge($raster, ['webp', 'avif']) as $e) {
            foreach ($bases as $base) {
                if (!isset($parents[$e]) && @is_file($base . '.' . $e) && $base . '.' . $e !== $dest) {
                    $parents[$e] = $base . '.' . $e;
                }
            }
        }
        if (empty($parents)) {
            return null;
        }
        $slack = wpc_v2_variant_identity_size_slack();
        $candidates = array_intersect($raster, array_keys($parents)) ? $raster : array_keys($parents);
        foreach ($candidates as $e) {
            $path = $stem . '.' . $e;
            $info = @is_file($path) ? @getimagesize($path) : false;
            if (is_array($info) && abs((int) $info[0] - (int) $name[1]) <= $slack && abs((int) $info[1] - (int) $name[2]) <= $slack) {
                $parent = reset($parents);
                foreach ($raster as $pe) {
                    if (@is_file($bases[1] . '.' . $pe)) {
                        $parent = $bases[1] . '.' . $pe;
                        break;
                    }
                }
                return ['path' => $path, 'w' => (int) $info[0], 'h' => (int) $info[1], 'crop' => wpc_v2_variant_identity_is_crop((int) $info[0], (int) $info[1], $parent)];
            }
        }
        return null;
    }

    
    function wpc_v2_aspect_is_crop($w, $h, $image_w, $image_h)
    {
        $w = (int) $w; $h = (int) $h; $image_w = (int) $image_w; $image_h = (int) $image_h;
        if ($w <= 0 || $h <= 0 || $image_w <= 0 || $image_h <= 0) {
            return false;
        }
        $slack = wpc_v2_variant_identity_size_slack();
        return abs($h - (int) round($w * $image_h / $image_w)) > $slack && abs($w - (int) round($h * $image_w / $image_h)) > $slack;
    }

    
    function wpc_v2_variant_identity_jpeg_orientation($path)
    {
        $fh = @fopen((string) $path, 'rb');
        if (!$fh) {
            return 1;
        }
        $head = (string) fread($fh, 65536);
        fclose($fh);
        if (substr($head, 0, 2) !== "\xFF\xD8") {
            return 1;
        }
        $at = 2;
        $len = strlen($head);
        while ($at + 4 <= $len && $head[$at] === "\xFF") {
            $marker = ord($head[$at + 1]);
            $size = unpack('n', substr($head, $at + 2, 2));
            $size = (int) $size[1];
            if ($marker === 0xE1 && substr($head, $at + 4, 6) === "Exif\0\0") {
                $tiff = (string) substr($head, $at + 10, max(0, $size - 8));
                $le = substr($tiff, 0, 2) === 'II';
                $u16 = function ($o) use ($tiff, $le) { $b = (string) substr($tiff, $o, 2); if (strlen($b) !== 2) { return 0; } $v = unpack($le ? 'v' : 'n', $b); return (int) $v[1]; };
                $u32 = function ($o) use ($tiff, $le) { $b = (string) substr($tiff, $o, 4); if (strlen($b) !== 4) { return 0; } $v = unpack($le ? 'V' : 'N', $b); return (int) $v[1]; };
                $ifd = $u32(4);
                $n = $u16($ifd);
                for ($i = 0; $i < $n && $i < 64; $i++) {
                    if ($u16($ifd + 2 + $i * 12) === 0x0112) {
                        $o = $u16($ifd + 2 + $i * 12 + 8);
                        return ($o >= 1 && $o <= 8) ? $o : 1;
                    }
                }
                return 1;
            }
            if ($marker === 0xDA || $size < 2) {
                break;
            }
            $at += 2 + $size;
        }
        return 1;
    }

    
    function wpc_v2_variant_identity_is_crop($w, $h, $parent)
    {
        $info = @getimagesize((string) $parent);
        if (!is_array($info) || empty($info[0]) || empty($info[1])) {
            return null;
        }
        $pw = (int) $info[0];
        $ph = (int) $info[1];
        if (isset($info[2]) && (int) $info[2] === IMAGETYPE_JPEG && wpc_v2_variant_identity_jpeg_orientation($parent) >= 5) {
            list($pw, $ph) = [$ph, $pw];
        }
        return wpc_v2_aspect_is_crop($w, $h, $pw, $ph);
    }

    
    function wpc_v2_variant_identity_avif_dims($bytes)
    {
        $head = substr((string) $bytes, 0, 65536);
        if (substr($head, 4, 4) !== 'ftyp' || strpos($head, 'irot') !== false) {
            return [];
        }
        $dims = [];
        $at = 0;
        while (count($dims) < 16 && ($at = strpos($head, 'ispe', $at)) !== false) {
            if ($at + 16 <= strlen($head)) {
                $wh = unpack('Nw/Nh', substr($head, $at + 8, 8));
                if (!empty($wh['w']) && !empty($wh['h'])) {
                    $dims[] = [(int) $wh['w'], (int) $wh['h']];
                }
            }
            $at += 4;
        }
        return $dims;
    }

    





    function wpc_v2_variant_identity_shape($bytes, array $size)
    {
        $info = @getimagesizefromstring((string) $bytes);
        $dims = (is_array($info) && !empty($info[0]) && !empty($info[1])) ? [[(int) $info[0], (int) $info[1]]] : wpc_v2_variant_identity_avif_dims($bytes);
        if (empty($dims)) {
            return null;
        }
        $slack = wpc_v2_variant_identity_size_slack();
        foreach ($dims as $d) {
            if (abs($d[0] - (int) $size['w']) <= $slack && abs($d[1] - (int) $size['h']) <= $slack) {
                return null;
            }
        }
        return ['verdict' => 'mismatch', 'reason' => 'size-shape', 'distance' => null];
    }

    






    function wpc_v2_subsize_crop($label, array $info, $meta)
    {
        $registered = function_exists('wp_get_registered_image_subsizes') ? (array) wp_get_registered_image_subsizes() : [];
        if (isset($registered[(string) $label]) && !empty($registered[(string) $label]['crop'])) {
            return true;
        }
        $w = isset($info['width']) ? (int) $info['width'] : 0;
        $h = isset($info['height']) ? (int) $info['height'] : 0;
        $image_w = is_array($meta) && isset($meta['width']) ? (int) $meta['width'] : 0;
        $image_h = is_array($meta) && isset($meta['height']) ? (int) $meta['height'] : 0;
        if ($w <= 0 || $h <= 0 || $image_w <= 0 || $image_h <= 0) {
            return false;
        }
        return wpc_v2_aspect_is_crop($w, $h, $image_w, $image_h);
    }

    






    function wpc_v2_variant_identity_source($dest)
    {
        $dest = (string) $dest;
        $ext = strtolower((string) pathinfo($dest, PATHINFO_EXTENSION));
        if ($ext === '') {
            return null;
        }
        $wp = wpc_v2_variant_identity_wp_size($dest);
        if ($wp !== null) {
            return ['path' => $wp['path'], 'strict' => true, 'size' => ['w' => $wp['w'], 'h' => $wp['h']], 'crop' => !empty($wp['crop'])];
        }
        $rival = function_exists('wpc_v2_variant_disk_rival') ? wpc_v2_variant_disk_rival($dest) : '';
        if ($rival !== '') {
            return ['path' => $rival, 'strict' => true];
        }
        $stem = substr($dest, 0, -(strlen($ext) + 1));
        foreach (['JPG', 'JPEG', 'PNG', 'gif', 'GIF'] as $other) {
            if (strcasecmp($other, $ext) !== 0 && @is_file($stem . '.' . $other)) {
                return ['path' => $stem . '.' . $other, 'strict' => true];
            }
        }
        $parents = wpc_v2_variant_identity_parents($dest);
        return empty($parents) ? null : ['path' => $parents[0], 'strict' => false];
    }

    
    function wpc_v2_variant_identity_parents($dest)
    {
        $dest = (string) $dest;
        $ext = strtolower((string) pathinfo($dest, PATHINFO_EXTENSION));
        $stem = substr($dest, 0, -(strlen($ext) + 1));
        if (!preg_match('/^(.*)-\d+x\d+$/', $stem, $m)) {
            return [];
        }
        $found = [];
        foreach ([$m[1], $m[1] . '-scaled'] as $parent) {
            foreach (['jpg', 'jpeg', 'png', 'JPG', 'JPEG', 'PNG', 'gif', 'GIF'] as $e) {
                if (@is_file($parent . '.' . $e) && $parent . '.' . $e !== $dest) {
                    $found[] = $parent . '.' . $e;
                }
            }
        }
        return $found;
    }

    
    function wpc_v2_variant_identity_claim_hit(array $claim, $dest, $source)
    {
        static $hashes = [];
        if (empty($claim['sha256'])) {
            return '';
        }
        $candidates = [];
        if (is_array($source)) {
            $candidates[] = $source['path'];
        }
        foreach (wpc_v2_variant_identity_parents($dest) as $parent) {
            $candidates[] = $parent;
        }
        foreach (array_unique($candidates) as $path) {
            clearstatcache(true, $path);
            $size = (int) @filesize($path);
            if ($size <= 0 || (!empty($claim['size']) && $size !== (int) $claim['size'])) {
                continue;
            }
            $key = $path . '|' . $size . '|' . (int) @filemtime($path);
            if (!isset($hashes[$key])) {
                if (count($hashes) >= 12) {
                    $hashes = [];
                }
                $hashes[$key] = (string) @hash_file('sha256', $path);
            }
            if ($hashes[$key] === $claim['sha256']) {
                return $path;
            }
        }
        return '';
    }

    
    function wpc_v2_variant_claim_field($from, array $names)
    {
        foreach ([$from, isset($from['tags']) && is_array($from['tags']) ? $from['tags'] : []] as $where) {
            foreach ($names as $name) {
                if (isset($where[$name]) && (is_string($where[$name]) || is_int($where[$name]))) {
                    return $where[$name];
                }
            }
        }
        return null;
    }

    
    function wpc_v2_variant_grid_bytes($encoded)
    {
        if (!is_string($encoded) || $encoded === '' || strlen($encoded) > 400) {
            return null;
        }
        $raw = base64_decode($encoded, true);
        if (!is_string($raw) || strlen($raw) !== 256) {
            return null;
        }
        return array_values(unpack('C*', $raw));
    }

    
    function wpc_v2_variant_claim_parse($from)
    {
        if (!is_array($from)) {
            return [];
        }
        $claim = [];
        $sha = wpc_v2_variant_claim_field($from, ['sourceSha256', 'source_sha256']);
        if (is_string($sha) && preg_match('/^[a-f0-9]{64}$/', strtolower(trim($sha)))) {
            $claim['sha256'] = strtolower(trim($sha));
            $size = wpc_v2_variant_claim_field($from, ['sourceSize', 'source_bytes']);
            $claim['size'] = is_numeric($size) ? (int) $size : 0;
        }
        $complete = wpc_v2_variant_claim_field($from, ['gridComplete']);
        if ($complete === 336 || $complete === '336') {
            $claim['grid_complete'] = 336;
        }
        $grid = wpc_v2_variant_grid_bytes(wpc_v2_variant_claim_field($from, ['variantGrid', 'variant_grid']));
        if ($grid !== null) {
            $claim['grid'] = $grid;
        }
        return $claim;
    }

    
    function wpc_v2_variant_claim_wire_fields($from)
    {
        $claim = wpc_v2_variant_claim_parse($from);
        $wire = [];
        if (isset($claim['grid_complete'])) {
            $wire['gridComplete'] = 336;
        }
        if (!empty($claim['sha256'])) {
            $wire['sourceSha256'] = $claim['sha256'];
            $wire['sourceSize'] = (int) $claim['size'];
        }
        if (!empty($claim['grid'])) {
            $wire['variantGrid'] = base64_encode(pack('C*', ...$claim['grid']));
        }
        return $wire;
    }

    








    function wpc_v2_variant_identity_grid_verdict(array $source, array $grid, $strict, $dest, $size = false)
    {
        if (!$strict) {
            $stem = substr((string) $dest, 0, -(strlen((string) pathinfo((string) $dest, PATHINFO_EXTENSION)) + 1));
            if (!preg_match('/-(\d+)x(\d+)$/', $stem, $dims) || (int) $dims[2] <= 0) {
                return ['verdict' => 'unverified', 'reason' => 'aspect-differs', 'distance' => null];
            }
            $name_ar = (int) $dims[1] / (int) $dims[2];
            $source_ar = $source['w'] / max(1, $source['h']);
            if (abs($name_ar / $source_ar - 1) > 0.03 && abs($name_ar * $source_ar - 1) > 0.03) {
                return ['verdict' => 'unverified', 'reason' => 'aspect-differs', 'distance' => null];
            }
        }
        $best = null;
        for ($k = 0; $k < ($size ? 1 : 8); $k++) {
            $d = wpc_v2_variant_identity_mad(wpc_v2_variant_identity_orient($source['g'][255], $k), $grid);
            $best = $best === null ? $d : min($best, $d);
        }
        $best = round($best, 2);
        if ($best <= ($size ? wpc_v2_variant_identity_size_threshold() : wpc_v2_variant_identity_threshold())) {
            return ['verdict' => 'match', 'reason' => 'grid', 'distance' => $best];
        }
        if (wpc_v2_variant_identity_has_alpha($source)) {
            return ['verdict' => 'unverified', 'reason' => 'alpha-flattened', 'distance' => $best];
        }
        return ['verdict' => 'mismatch', 'reason' => $size ? 'size-crop' : 'grid', 'distance' => $best];
    }

    
    function wpc_v2_variant_identity_persist_pixels()
    {
        $n = 2000000;
        return function_exists('apply_filters') ? (int) apply_filters('wpc_variant_identity_persist_pixels', $n) : $n;
    }

    
    function wpc_v2_variant_identity_fp_key($path)
    {
        clearstatcache(true, $path);
        return 'wpc_vi_fp_' . md5($path . '|' . (int) @filesize($path) . '|' . (int) @filemtime($path));
    }

    
    function wpc_v2_variant_identity_fp_pack(array $print)
    {
        $bytes = [];
        foreach ([255, 0, 128] as $bg) {
            foreach ($print['g'][$bg] as $v) {
                $bytes[] = max(0, min(255, (int) round($v)));
            }
        }
        return ['w' => (int) $print['w'], 'h' => (int) $print['h'], 'g' => base64_encode(pack('C*', ...$bytes))];
    }

    
    function wpc_v2_variant_identity_fp_unpack($stored)
    {
        if (!is_array($stored) || empty($stored['w']) || empty($stored['h']) || !isset($stored['g']) || !is_string($stored['g'])) {
            return null;
        }
        $raw = base64_decode($stored['g'], true);
        if (!is_string($raw) || strlen($raw) !== 768) {
            return null;
        }
        $all = array_values(unpack('C*', $raw));
        return ['ok' => true, 'w' => (int) $stored['w'], 'h' => (int) $stored['h'],
            'g' => [255 => array_slice($all, 0, 256), 0 => array_slice($all, 256, 256), 128 => array_slice($all, 512, 256)]];
    }

    
    function wpc_v2_variant_identity_fp_cap()
    {
        return 24;
    }

    
    function wpc_v2_variant_identity_fp_get($path)
    {
        if (!function_exists('get_option')) {
            return null;
        }
        $store = get_option('wpc_variant_identity_fp', []);
        $key = wpc_v2_variant_identity_fp_key($path);
        if (!is_array($store) || !isset($store[$key]) || !is_array($store[$key]) || (int) ($store[$key]['t'] ?? 0) < time() - 7 * 86400) {
            return null;
        }
        return wpc_v2_variant_identity_fp_unpack($store[$key]);
    }

    
    function wpc_v2_variant_identity_fp_put($path, array $print)
    {
        if (!function_exists('get_option') || !function_exists('update_option')) {
            return;
        }
        $store = get_option('wpc_variant_identity_fp', []);
        $store = is_array($store) ? $store : [];
        $now = time();
        foreach ($store as $k => $row) {
            if (!is_array($row) || (int) ($row['t'] ?? 0) < $now - 7 * 86400) {
                unset($store[$k]);
            }
        }
        $key = wpc_v2_variant_identity_fp_key($path);
        unset($store[$key]);
        $store[$key] = wpc_v2_variant_identity_fp_pack($print) + ['t' => $now];
        while (count($store) > wpc_v2_variant_identity_fp_cap()) {
            reset($store);
            unset($store[key($store)]);
        }
        update_option('wpc_variant_identity_fp', $store, false);
    }

    






    function wpc_v2_variant_identity_file_print($path, $persist = true)
    {
        static $memo = [];
        clearstatcache(true, $path);
        $size = (int) @filesize($path);
        $key = $path . '|' . $size . '|' . (int) @filemtime($path);
        if (isset($memo[$key])) {
            return $memo[$key];
        }
        if ($size <= 0 || $size > 40 * 1048576) {
            return ['ok' => false, 'reason' => 'source-large'];
        }
        $print = wpc_v2_variant_identity_fp_get($path);
        if ($print === null) {
            $bytes = @file_get_contents($path);
            $print = ($bytes === false || $bytes === '') ? ['ok' => false, 'reason' => 'undecodable'] : wpc_v2_variant_identity_print($bytes);
            unset($bytes);
            if ($persist && !empty($print['ok']) && $print['w'] * $print['h'] >= wpc_v2_variant_identity_persist_pixels()) {
                wpc_v2_variant_identity_fp_put($path, $print);
            }
        }
        if (count($memo) >= 6) {
            $memo = [];
        }
        $memo[$key] = $print;
        return $print;
    }

    










    function wpc_v2_variant_identity($bytes, $dest, array $claim = [], $persist_source = true, $size_rule = true)
    {
        static $memo = [];
        $out = ['verdict' => 'unverified', 'reason' => '', 'distance' => null, 'source' => '', 'claim' => empty($claim['sha256']) ? 'none' : 'miss', 'grid' => empty($claim['grid']) ? 'none' : 'ignored'];
        try {
            $dest = (string) $dest;
            $ext = strtolower((string) pathinfo($dest, PATHINFO_EXTENSION));
            if (!wpc_v2_variant_identity_on()) {
                $out['reason'] = 'off';
                return $out;
            }
            if (!in_array($ext, wpc_v2_variant_identity_exts(), true) || !is_string($bytes) || $bytes === '') {
                $out['reason'] = 'not-image';
                return $out;
            }
            $source = wpc_v2_variant_identity_source($dest);
            $wp_size = ($size_rule && $source !== null && !empty($source['size'])) ? $source['size'] : null;
            $hit = wpc_v2_variant_identity_claim_hit($claim, $dest, $source);
            $out['claim'] = empty($claim['sha256']) ? 'none' : ($hit !== '' ? 'hit' : 'miss');
            if ($source === null && $hit === '') {
                $out['reason'] = 'no-source';
                return $out;
            }
            $out['source'] = basename($source !== null ? $source['path'] : $hit);

            $memo_key = md5($bytes) . '|' . $dest . '|' . ($source !== null ? $source['path'] . '|' . (int) @filemtime($source['path']) . '|' . (int) @filesize($source['path']) : '') . '|' . $out['claim'] . '|' . (empty($claim['grid']) ? '' : md5(implode(',', $claim['grid']))) . '|' . implode(',', array_map('intval', wpc_v2_variant_identity_decoders_seen())) . '|' . (int) wpc_v2_variant_identity_gd_fatal() . '|' . ($wp_size !== null ? 'size' : '');
            if (isset($memo[$memo_key])) {
                return $memo[$memo_key];
            }

            $verdict = ['verdict' => 'unverified', 'reason' => 'no-source', 'distance' => null];
            $grid_state = empty($claim['grid']) ? 'none' : 'ignored';
            $shape = $wp_size !== null ? wpc_v2_variant_identity_shape($bytes, $wp_size) : null;
            if ($shape !== null) {
                $verdict = $shape;
            } elseif ($source !== null) {
                $source_print = wpc_v2_variant_identity_file_print($source['path'], $persist_source);
                if (empty($source_print['ok'])) {
                    $verdict['reason'] = 'source-' . $source_print['reason'];
                } elseif ($source_print['w'] < 8 || $source_print['h'] < 8) {
                    $verdict['reason'] = 'source-tiny';
                } else {
                    $variant_print = wpc_v2_variant_identity_print($bytes);
                    if (empty($variant_print['ok'])) {
                        $verdict['reason'] = 'variant-' . $variant_print['reason'];
                        if (!empty($claim['grid'])) {
                            $verdict = wpc_v2_variant_identity_grid_verdict($source_print, $claim['grid'], !empty($source['strict']), $dest, $wp_size !== null);
                            $grid_state = 'used';
                        } elseif ($wp_size !== null && !empty($source['crop'])) {
                            $verdict = ['verdict' => 'mismatch', 'reason' => 'size-unverified', 'distance' => null];
                        }
                    } else {
                        $verdict = wpc_v2_variant_identity_compare($source_print, $variant_print, !empty($source['strict']), $wp_size !== null);
                        if (!empty($claim['grid'])) {
                            $disagrees = wpc_v2_variant_identity_mad($variant_print['g'][255], $claim['grid']);
                            $grid_state = $disagrees > wpc_v2_variant_identity_threshold() ? 'disagrees' : 'agrees';
                            if ($grid_state === 'disagrees') {
                                wpc_v2_variant_identity_count('grid_disagrees');
                                if (function_exists('wpc_cache_first_log')) {
                                    wpc_cache_first_log('variant-grid-disagrees', basename($dest), '', ['distance' => round($disagrees, 2), 'ext' => $ext, 'verdict' => (string) $verdict['verdict']]);
                                }
                            }
                        }
                    }
                }
            }
            if ($verdict['verdict'] === 'unverified' && $hit !== '') {
                $verdict = ['verdict' => 'match', 'reason' => 'source-hash', 'distance' => null];
            }
            $out = $verdict + $out;
            $out['claim'] = empty($claim['sha256']) ? 'none' : ($hit !== '' ? 'hit' : 'miss');
            $out['grid'] = $grid_state;
            if (count($memo) >= 24) {
                $memo = [];
            }
            $memo[$memo_key] = $out;
            return $out;
        } catch (\Throwable $e) {
            $out['verdict'] = 'unverified';
            $out['reason'] = 'error';
            return $out;
        }
    }

    



    function wpc_v2_variant_identity_refused(array $identity, $foreign_host = '')
    {
        if (($identity['verdict'] ?? '') === 'mismatch') {
            return true;
        }
        return $foreign_host !== '' && ($identity['verdict'] ?? '') !== 'match';
    }

    





    function wpc_v2_variant_identity_belt($event, array $fields, $key)
    {
        if (function_exists('wpc_belt_receipt')) {
            return wpc_belt_receipt($event, $fields, false, $key);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log($event, (string) $key, '', $fields);
        }
        return true;
    }

    



    function wpc_v2_variant_identity_refuse(array $identity, $dest, $via, array $extra = [])
    {
        $ext = strtolower((string) pathinfo((string) $dest, PATHINFO_EXTENSION));
        $fields = [
            'verdict'  => (string) ($identity['verdict'] ?? ''),
            'distance' => $identity['distance'] ?? null,
            'ext'      => $ext,
            'reason'   => (string) ($identity['reason'] ?? ''),
            'src'      => (string) $via,
            'claim'    => (string) ($identity['claim'] ?? 'none'),
            'grid'     => (string) ($identity['grid'] ?? 'none'),
        ] + $extra;
        wpc_v2_variant_identity_belt('variant-identity', $fields, basename((string) $dest));
        wpc_v2_variant_identity_count('refused', $via, [
            't' => time(), 'src' => (string) $via, 'ext' => $ext,
            'verdict' => (string) ($identity['verdict'] ?? ''), 'distance' => $identity['distance'] ?? null,
            'reason' => ($identity['reason'] ?? '') === 'size-unverified' ? 'no_grid'
                : (($identity['grid'] ?? '') === 'used' && isset($identity['distance']) ? 'grid_distance' : 'other'),
        ]);
    }

    



    function wpc_v2_variant_identity_sweep_save(array $state, $dry = null)
    {
        update_option($dry === null ? wpc_v2_variant_identity_sweep_state_key() : ($dry ? 'wpc_variant_identity_sweep_dry' : 'wpc_variant_identity_sweep'), $state, true);
    }

    




    function wpc_v2_variant_identity_sweep_part_save($part)
    {
        if ($part === null) {
            delete_option(wpc_v2_variant_identity_sweep_part_key());
            return;
        }
        update_option(wpc_v2_variant_identity_sweep_part_key(), $part, false);
    }

    



    function wpc_v2_variant_identity_purge_save(array $state)
    {
        update_option('wpc_variant_identity_purge', $state, false);
    }

    
    function wpc_v2_variant_identity_window(array $stats, $now)
    {
        $window = [];
        $first = intdiv((int) $now, 3600) * 3600 - 167 * 3600;
        foreach ((array) ($stats['_window'] ?? []) as $t => $counts) {
            if ((int) $t < $first || (int) $t > $now || !is_array($counts)) {
                continue;
            }
            $hour = intdiv((int) $t, 3600) * 3600;
            foreach ($counts as $key => $count) {
                if (is_array($count)) {
                    foreach ($count as $name => $n) {
                        $window[$hour][$key][$name] = (int) ($window[$hour][$key][$name] ?? 0) + (int) $n;
                    }
                } else {
                    $window[$hour][$key] = (int) ($window[$hour][$key] ?? 0) + (int) $count;
                }
            }
        }
        ksort($window, SORT_NUMERIC);
        return $window;
    }

    
    function wpc_v2_variant_identity_stats()
    {
        global $wpdb;
        if (isset($wpdb) && isset($wpdb->options) && is_callable([$wpdb, 'get_var'])) {
            $raw = $wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name = 'wpc_variant_identity' LIMIT 1");
            if (is_string($raw) && strlen($raw) > 262144) {
                $stats = ['reset_reason' => 'oversized_legacy', 'reset_at' => time()];
                delete_option('wpc_variant_identity');
                update_option('wpc_variant_identity', $stats, false);
                return $stats;
            }
        }
        $stats = function_exists('get_option') ? get_option('wpc_variant_identity', []) : [];
        return is_array($stats) ? $stats : [];
    }

    
    function wpc_v2_variant_identity_count($counter, $via = '', array $last = [], $by = 1)
    {
        if (!function_exists('get_option') || !function_exists('update_option')) {
            return;
        }
        $stats = wpc_v2_variant_identity_stats();
        $now = time();
        $window = wpc_v2_variant_identity_window($stats, $now);
        $hour = intdiv($now, 3600) * 3600;
        $bucket = isset($window[$hour]) ? $window[$hour] : [];
        $stats[$counter] = (int) ($stats[$counter] ?? 0) + (int) $by;
        $bucket[$counter] = (int) ($bucket[$counter] ?? 0) + (int) $by;
        foreach (['by_src' => $via, 'by_reason' => (string) ($last['reason'] ?? 'other')] as $key => $value) {
            if ($counter !== 'refused' || $value === '') {
                continue;
            }
            $stats[$key] = isset($stats[$key]) && is_array($stats[$key]) ? $stats[$key] : [];
            $bucket[$key] = isset($bucket[$key]) && is_array($bucket[$key]) ? $bucket[$key] : [];
            $stats[$key][$value] = (int) ($stats[$key][$value] ?? 0) + (int) $by;
            $bucket[$key][$value] = (int) ($bucket[$key][$value] ?? 0) + (int) $by;
        }
        if (!empty($last)) {
            $stats['last'] = $last;
        }
        if (isset($stats['last']) && is_array($stats['last'])) {
            $stats['last'] = array_intersect_key($stats['last'], array_flip(['t', 'src', 'ext', 'verdict', 'distance', 'reason']));
        }
        $window[$hour] = $bucket;
        $stats['_window'] = $window;
        update_option('wpc_variant_identity', $stats, false);
    }

    



    function wpc_v2_variant_identity_report()
    {
        $caps = wpc_v2_variant_identity_decoders_seen();
        $stats = wpc_v2_variant_identity_stats();
        $recent = ['refused' => 0, 'swept' => 0, 'grid_disagrees' => 0, 'by_src' => [], 'by_reason' => []];
        foreach (wpc_v2_variant_identity_window($stats, time()) as $bucket) {
            foreach (['refused', 'swept', 'grid_disagrees'] as $key) {
                $recent[$key] += (int) ($bucket[$key] ?? 0);
            }
            foreach (['by_src', 'by_reason'] as $key) {
                foreach ((array) ($bucket[$key] ?? []) as $name => $count) {
                    $recent[$key][$name] = (int) ($recent[$key][$name] ?? 0) + (int) $count;
                }
            }
        }
        unset($stats['_window']);
        if (isset($stats['last']) && is_array($stats['last'])) {
            $stats['last'] = array_intersect_key($stats['last'], array_flip(['t', 'src', 'ext', 'verdict', 'distance', 'reason']));
        }
        $sweep = function_exists('get_option') ? get_option('wpc_variant_identity_sweep', []) : [];
        $sweep_dry = function_exists('get_option') ? get_option('wpc_variant_identity_sweep_dry', []) : [];
        if (is_array($sweep)) { unset($sweep['walk']); }
        if (is_array($sweep_dry)) { unset($sweep_dry['walk']); }
        return [
            'on'        => wpc_v2_variant_identity_on(),
            'mode'      => wpc_v2_variant_identity_sweep_mode(),
            'threshold' => wpc_v2_variant_identity_threshold(),
            'can_verify' => ['avif' => wpc_v2_variant_identity_can_verify('avif'), 'webp' => wpc_v2_variant_identity_can_verify('webp'), 'jpeg_png' => wpc_v2_variant_identity_can_verify('jpeg_png')],
            'gd_bundled' => defined('GD_BUNDLED') && (bool) GD_BUNDLED,
            'gd_fatal'  => wpc_v2_variant_identity_gd_fatal(),
            'decoders'  => ['gd' => (bool) $caps['gd'], 'imagick' => (bool) $caps['imagick']],
            'php'       => PHP_VERSION,
            'stats'     => $stats,
            'stats_7d'  => $recent,
            'sweep'     => is_array($sweep) ? $sweep : [],
            'sweep_dry' => is_array($sweep_dry) ? $sweep_dry : [],
        ];
    }
}

if (!function_exists('wpc_v2_variant_identity_sweep_run')) {

    
    function wpc_v2_variant_identity_sweep_hook()
    {
        return 'wpc_variant_identity_sweep';
    }

    
    function wpc_v2_variant_identity_purge_hook()
    {
        return 'wpc_variant_identity_purge';
    }

    






    function wpc_v2_variant_identity_sweep_threshold()
    {
        $t = 20.0;
        return function_exists('apply_filters') ? (float) apply_filters('wpc_variant_identity_sweep_threshold', $t) : $t;
    }

    
    function wpc_v2_variant_identity_sweep_mimes()
    {
        return ['image/jpeg', 'image/png', 'image/gif'];
    }

    
    function wpc_v2_variant_identity_hist_bucket($distance)
    {
        foreach ([1 => '<1', 5 => '1-5', 10 => '5-10', 15 => '10-15', 20 => '15-20', 30 => '20-30', 45 => '30-45'] as $edge => $name) {
            if ($distance < $edge) {
                return $name;
            }
        }
        return '45+';
    }

    





    function wpc_v2_variant_identity_sweep_candidates($attachment_id)
    {
        $file = function_exists('get_attached_file') ? (string) get_attached_file($attachment_id) : '';
        if ($file === '') {
            return [];
        }
        $dir = dirname($file);
        $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($attachment_id) : [];
        $meta = is_array($meta) ? $meta : [];
        $names = [basename($file)];
        $owned = [$file => true];
        $original = function_exists('wp_get_original_image_path') ? (string) wp_get_original_image_path($attachment_id) : '';
        if ($original !== '') {
            $names[] = basename($original);
            $owned[$original] = true;
        }
        if (!empty($meta['original_image'])) {
            $owned[$dir . '/' . basename((string) $meta['original_image'])] = true;
        }
        if (!empty($meta['sizes']) && is_array($meta['sizes'])) {
            foreach ($meta['sizes'] as $size) {
                if (is_array($size) && !empty($size['file'])) {
                    $names[] = basename((string) $size['file']);
                    $owned[$dir . '/' . basename((string) $size['file'])] = true;
                }
            }
        }
        $stems = [];
        foreach ($names as $name) {
            $dot = strrpos($name, '.');
            $stem = $dot === false ? $name : substr($name, 0, $dot);
            $stems[$stem] = true;
            if (!empty($meta['width']) && !empty($meta['height'])) {
                $base = preg_replace('/-scaled$/', '', $stem);
                if (!preg_match('/-\d+x\d+$/', $base)) {
                    $stems[$base . '-' . (int) $meta['width'] . 'x' . (int) $meta['height']] = true;
                }
            }
        }
        $found = [];
        foreach (array_keys($stems) as $stem) {
            foreach (['avif', 'webp'] as $ext) {
                $path = $dir . '/' . $stem . '.' . $ext;
                if (@is_file($path) && !isset($owned[$path])) {
                    $found[$path] = true;
                }
            }
        }
        return array_keys($found);
    }

    




    function wpc_v2_variant_identity_double_ext_owner($path)
    {
        $path = (string) $path;
        if (!preg_match('/^(.+\.(?:jpe?g|png|gif))\.(?:webp|avif)$/i', $path, $m)) {
            return '';
        }
        return @is_file($m[1]) ? $m[1] : '';
    }

    




    function wpc_v2_variant_identity_sweep_referenced($path)
    {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_var') || !function_exists('wp_get_upload_dir')) {
            return true;
        }
        $up = wp_get_upload_dir();
        $base = !empty($up['basedir']) ? rtrim(str_replace('\\', '/', (string) $up['basedir']), '/') . '/' : '';
        $norm = str_replace('\\', '/', (string) $path);
        if ($base === '' || strpos($norm, $base) !== 0) {
            return true;
        }
        if (wpc_v2_variant_identity_double_ext_owner($norm) !== '') {
            return true;
        }
        $rel = substr($norm, strlen($base));
        $ext = strtolower((string) pathinfo($rel, PATHINFO_EXTENSION));
        $stem = substr($rel, 0, -(strlen($ext) + 1));
        $rels = [$rel];
        $bare = preg_replace('/(-\d+x\d+)?(-scaled)?$/', '', $stem);
        if ($bare !== $stem && $bare !== '') {
            $rels[] = $bare . '.' . $ext;
            $rels[] = $bare . '-scaled.' . $ext;
        }
        $rels = array_values(array_unique($rels));
        $marks = implode(',', array_fill(0, count($rels), '%s'));
        $hit = $wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN ($marks) LIMIT 1", ...$rels));
        return !empty($hit);
    }

    












    function wpc_v2_variant_identity_sweep_attachment($attachment_id, &$decoded, $spent = null, array $resume = [])
    {
        if (function_exists('get_post_mime_type') && !in_array((string) get_post_mime_type($attachment_id), wpc_v2_variant_identity_sweep_mimes(), true)) {
            return ['checked' => 0, 'deleted' => [], 'files' => [], 'reported' => 0, 'unverified' => 0, 'protected' => 0, 'hist' => []];
        }
        return wpc_v2_variant_identity_sweep_files((int) $attachment_id, wpc_v2_variant_identity_sweep_candidates($attachment_id), $decoded, $spent, $resume);
    }

    






    function wpc_v2_variant_identity_sweep_files($owner_id, array $candidates, &$decoded, $spent = null, array $resume = [])
    {
        $attachment_id = (int) $owner_id;
        $result = ['checked' => 0, 'deleted' => [], 'files' => [], 'reported' => 0, 'unverified' => 0, 'protected' => 0, 'hist' => []];
        $threshold = wpc_v2_variant_identity_sweep_threshold();
        $removed_hashes = isset($resume['removed']) && is_array($resume['removed']) ? array_fill_keys(array_map('strval', $resume['removed']), true) : [];
        $rest = isset($resume['rest']) && is_array($resume['rest']) ? array_values($resume['rest']) : [];
        $after = isset($resume['after']) ? (string) $resume['after'] : '';
        $last = $after;
        sort($candidates, SORT_STRING);
        foreach ($candidates as $path) {
            if ($after !== '' && strcmp($path, $after) <= 0) {
                continue;
            }
            if (is_callable($spent) && $decoded > 0 && $spent()) {
                if (!empty($result['deleted']) && $attachment_id > 0) {
                    wpc_v2_variant_identity_sweep_forget($attachment_id, $result['deleted']);
                }
                $result['resume'] = ['after' => $last, 'removed' => array_keys($removed_hashes), 'rest' => $rest];
                return $result;
            }
            $last = $path;
            $size = (int) @filesize($path);
            if ($size <= 0 || $size > 40 * 1048576) {
                continue;
            }
            $bytes = @file_get_contents($path);
            if ($bytes === false || $bytes === '') {
                continue;
            }
            $decoded++;
            $result['checked']++;
            $identity = wpc_v2_variant_identity($bytes, $path, [], false, false);
            if ($identity['distance'] !== null) {
                $bucket = wpc_v2_variant_identity_hist_bucket((float) $identity['distance']);
                $result['hist'][$bucket] = (isset($result['hist'][$bucket]) ? $result['hist'][$bucket] : 0) + 1;
            }
            if ($identity['verdict'] === 'mismatch') {
                if ($identity['distance'] !== null && $identity['distance'] >= $threshold) {
                    $removed_hashes[md5($bytes)] = true;
                    $gone = wpc_v2_variant_identity_sweep_remove($attachment_id, $path, $identity, $size);
                    if ($gone === true) {
                        $result['deleted'][] = $path;
                        $result['files'][] = basename($path) . ':' . $identity['distance'];
                    } else {
                        $result['protected']++;
                    }
                } else {
                    $result['reported']++;
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('variant-identity-reported', basename($path), '', [
                            'id' => (int) $attachment_id, 'distance' => $identity['distance'], 'reason' => (string) $identity['reason'],
                            'ext' => strtolower((string) pathinfo($path, PATHINFO_EXTENSION)),
                        ]);
                    }
                }
                continue;
            }
            if ($identity['verdict'] === 'unverified') {
                $result['unverified']++;
            }
            if ($identity['verdict'] !== 'match') {
                $rest[] = [$path, md5($bytes), $size, ['verdict' => (string) $identity['verdict'], 'distance' => $identity['distance'], 'reason' => (string) $identity['reason']]];
            }
        }
        foreach ($rest as $row) {
            if (isset($removed_hashes[$row[1]]) && @is_file($row[0])) {
                if (wpc_v2_variant_identity_sweep_remove($attachment_id, $row[0], $row[3], $row[2]) === true) {
                    $result['deleted'][] = $row[0];
                    $result['files'][] = basename($row[0]) . ':alias';
                } else {
                    $result['protected']++;
                }
            }
        }
        if (!empty($result['deleted']) && $attachment_id > 0) {
            wpc_v2_variant_identity_sweep_forget($attachment_id, $result['deleted']);
        }
        return $result;
    }

    






    function wpc_v2_variant_identity_quarantine_dir()
    {
        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        return !empty($up['basedir']) ? rtrim(str_replace('\\', '/', (string) $up['basedir']), '/') . '/wpc-variant-quarantine' : '';
    }

    
    function wpc_v2_variant_identity_quarantine_guard_names()
    {
        return ['.htaccess', 'index.html'];
    }

    



    function wpc_v2_variant_identity_quarantine_guard($root)
    {
        $root = rtrim((string) $root, '/\\');
        if ($root === '' || !@is_dir($root)) {
            return;
        }
        $put = function ($path, $body) {
            if (function_exists('wpc_fs_put')) {
                wpc_fs_put($path, $body);
            } else {
                @file_put_contents($path, $body);
            }
        };
        if (!@is_file($root . '/.htaccess')) {
            $put($root . '/.htaccess', "Order Deny,Allow\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n");
        }
        if (!@is_file($root . '/index.html')) {
            $put($root . '/index.html', '');
        }
    }

    
    function wpc_v2_variant_identity_quarantine_days()
    {
        return 30;
    }

    









    function wpc_v2_variant_identity_quarantine_move($path)
    {
        if (!function_exists('wp_get_upload_dir') || wpc_v2_variant_identity_quarantine_dir() === '') {
            return false;
        }
        $up = wp_get_upload_dir();
        $base = !empty($up['basedir']) ? rtrim(str_replace('\\', '/', (string) $up['basedir']), '/') . '/' : '';
        $norm = str_replace('\\', '/', (string) $path);
        if ($base === '' || strpos($norm, $base) !== 0) {
            return false;
        }
        $target = wpc_v2_variant_identity_quarantine_dir() . '/' . substr($norm, strlen($base));
        if (!@is_dir(dirname($target)) && !@mkdir(dirname($target), 0755, true) && !@is_dir(dirname($target))) {
            return false;
        }
        wpc_v2_variant_identity_quarantine_guard(wpc_v2_variant_identity_quarantine_dir());
        if (@file_exists($target)) {
            $target .= '.' . time();
        }
        $moved = @rename($path, $target);
        if (!$moved && @copy($path, $target)) {
            $moved = @unlink($path);
            if (!$moved) {
                @unlink($target);
            }
        }
        if (!$moved) {
            return false;
        }
        @touch($target);
        return true;
    }

    





    function wpc_v2_variant_identity_quarantine_prune($cap = 200)
    {
        $root = wpc_v2_variant_identity_quarantine_dir();
        if ($root === '' || !@is_dir($root) || !class_exists('RecursiveDirectoryIterator')) {
            return 0;
        }
        wpc_v2_variant_identity_quarantine_guard($root);
        $before = time() - wpc_v2_variant_identity_quarantine_days() * 86400;
        $pruned = 0;
        try {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($pruned >= (int) $cap) {
                    break;
                }
                if (wpc_v2_variant_identity_quarantine_is_guard($root, $file->getPathname())) {
                    continue;
                }
                if ($file->isFile() && !$file->isLink() && (int) $file->getMTime() < $before && @unlink($file->getPathname())) {
                    $pruned++;
                }
            }
        } catch (\Throwable $e) {
        }
        if ($pruned > 0 && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('variant-identity-quarantine-pruned', '', '', ['pruned' => $pruned]);
        }
        return $pruned;
    }

    
    function wpc_v2_variant_identity_quarantine_is_guard($root, $path)
    {
        $root = rtrim(str_replace('\\', '/', (string) $root), '/');
        $path = str_replace('\\', '/', (string) $path);
        foreach (wpc_v2_variant_identity_quarantine_guard_names() as $name) {
            if ($path === $root . '/' . $name) {
                return true;
            }
        }
        return false;
    }

    
    function wpc_v2_variant_identity_quarantine_has_files()
    {
        $root = wpc_v2_variant_identity_quarantine_dir();
        if ($root === '' || !@is_dir($root) || !class_exists('RecursiveDirectoryIterator')) {
            return false;
        }
        try {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->isFile() && !wpc_v2_variant_identity_quarantine_is_guard($root, $file->getPathname())) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
        }
        return false;
    }

    
    function wpc_v2_variant_identity_quarantine_hook()
    {
        return 'wpc_variant_identity_quarantine';
    }

    







    function wpc_v2_variant_identity_quarantine_tick()
    {
        if (wpc_v2_variant_identity_sweep_mode() !== 'run' || !function_exists('get_option')) {
            return;
        }
        $state = get_option('wpc_variant_identity_sweep', []);
        if (!is_array($state) || empty($state['done']) || (int) ($state['qdue'] ?? 0) > time()) {
            return;
        }
        $pruned = wpc_v2_variant_identity_quarantine_prune();
        $state = get_option('wpc_variant_identity_sweep', []);
        if (!is_array($state) || empty($state['done'])) {
            return;
        }
        if (wpc_v2_variant_identity_quarantine_has_files()) {
            $state['qdue'] = time() + ($pruned >= 200 ? 300 : 86400);
            unset($state['qclear']);
            if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled') && !wp_next_scheduled(wpc_v2_variant_identity_quarantine_hook())) {
                wp_schedule_single_event((int) $state['qdue'], wpc_v2_variant_identity_quarantine_hook());
            }
        } else {
            unset($state['qdue']);
            $state['qclear'] = 1;
        }
        wpc_v2_variant_identity_sweep_save($state);
    }

    




    function wpc_v2_variant_identity_sweep_remove($attachment_id, $path, array $identity, $size)
    {
        if (wpc_v2_variant_identity_sweep_referenced($path)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('variant-identity-kept', basename($path), '', ['id' => (int) $attachment_id, 'why' => 'attachment-file']);
            }
            return false;
        }
        if (wpc_v2_variant_identity_sweep_dry()) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('variant-identity-would-sweep', basename($path), '', [
                    'id'       => (int) $attachment_id,
                    'verdict'  => (string) $identity['verdict'],
                    'distance' => $identity['distance'],
                    'ext'      => strtolower((string) pathinfo($path, PATHINFO_EXTENSION)),
                    'reason'   => (string) $identity['reason'],
                    'dry'      => 1,
                ]);
            }
            return true;
        }
        if (!wpc_v2_variant_identity_quarantine_move($path)) {
            return false;
        }
        if (function_exists('wpc_add_twin_bytes')) {
            wpc_add_twin_bytes(-(int) $size);
        }
        if (function_exists('wpc_v2_enqueue_landed_purge') && function_exists('wpc_v2_get_apikey') && (string) wpc_v2_get_apikey() !== '') {
            wpc_v2_enqueue_landed_purge($path);
        }
        wpc_v2_variant_identity_belt('variant-identity-swept', [
            'id'       => (int) $attachment_id,
            'verdict'  => (string) $identity['verdict'],
            'distance' => $identity['distance'],
            'ext'      => strtolower((string) pathinfo($path, PATHINFO_EXTENSION)),
            'reason'   => (string) $identity['reason'],
            'quarantined' => 1,
        ], basename($path));
        return true;
    }

    
    function wpc_v2_variant_identity_sweep_forget($attachment_id, array $paths)
    {
        if (wpc_v2_variant_identity_sweep_dry()) {
            return;
        }
        $names = [];
        foreach ($paths as $path) {
            $names[basename($path)] = true;
        }
        if (class_exists('wps_ic_image_variants') && method_exists('wps_ic_image_variants', 'forget')) {
            $keys = [];
            foreach (wps_ic_image_variants::get($attachment_id) as $key => $entry) {
                $url = is_array($entry) && !empty($entry['url']) ? basename((string) preg_replace('/\?.*$/', '', (string) $entry['url'])) : '';
                if ($url !== '' && isset($names[$url])) {
                    $keys[] = $key;
                }
            }
            if (!empty($keys)) {
                wps_ic_image_variants::forget($attachment_id, $keys, 'variant-identity');
            }
        }
        if (function_exists('wpc_v2_forget_variants_queue')) {
            wpc_v2_forget_variants_queue((int) $attachment_id, 'variant-identity');
        }
    }

    






    function wpc_v2_variant_identity_purge_note($deleted)
    {
        if ((int) $deleted <= 0) {
            return;
        }
        $st = get_option('wpc_variant_identity_purge', []);
        $st = is_array($st) ? $st : [];
        $st['pending'] = (int) ($st['pending'] ?? 0) + (int) $deleted;
        wpc_v2_variant_identity_purge_save($st);
    }

    function wpc_v2_variant_identity_purge_flush()
    {
        $st = get_option('wpc_variant_identity_purge', []);
        if (!is_array($st) || (int) ($st['pending'] ?? 0) <= 0) {
            return;
        }
        $now = time();
        $last = (int) ($st['last'] ?? 0);
        if ($now - $last >= 3600) {
            if (function_exists('wpc_hard_html_purge_after_response')) {
                wpc_hard_html_purge_after_response('variant-identity', false);
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('variant-identity-purge', '', '', ['deleted' => (int) $st['pending']]);
            }
            wpc_v2_variant_identity_purge_save(['last' => $now, 'pending' => 0]);
            return;
        }
        if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled') && !wp_next_scheduled(wpc_v2_variant_identity_purge_hook())) {
            wp_schedule_single_event($last + 3600 + 1, wpc_v2_variant_identity_purge_hook());
        }
    }

    
    function wpc_v2_variant_identity_sweep_tally(array &$state, array $one)
    {
        foreach (['checked', 'reported', 'unverified', 'protected'] as $key) {
            $state[$key] = (int) ($state[$key] ?? 0) + $one[$key];
        }
        $state['deleted'] = (int) ($state['deleted'] ?? 0) + count($one['deleted']);
        $hist = isset($state['hist']) && is_array($state['hist']) ? $state['hist'] : [];
        foreach ($one['hist'] as $bucket => $n) {
            $hist[$bucket] = (isset($hist[$bucket]) ? (int) $hist[$bucket] : 0) + $n;
        }
        $state['hist'] = $hist;
        if (!empty($one['deleted']) && !wpc_v2_variant_identity_sweep_dry()) {
            wpc_v2_variant_identity_purge_note(count($one['deleted']));
        }
    }

    
    function wpc_v2_variant_identity_sweep_walk_depth()
    {
        return 4;
    }

    



    function wpc_v2_variant_identity_sweep_subdirs($base, $rel)
    {
        if ($rel !== '' && substr_count($rel, '/') + 1 >= wpc_v2_variant_identity_sweep_walk_depth()) {
            return [];
        }
        $out = [];
        foreach ((array) @scandir($base . $rel) as $name) {
            $name = (string) $name;
            if ($name === '' || $name[0] === '.' || strpos($name, 'wpc-') === 0 || in_array($name, ['cache', 'rig-zips'], true)) {
                continue;
            }
            $path = $base . ($rel === '' ? '' : $rel . '/') . $name;
            if (@is_dir($path) && !@is_link($path)) {
                $out[] = $name;
            }
        }
        sort($out, SORT_STRING);
        return $out;
    }

    
    function wpc_v2_variant_identity_sweep_next_dir($base, $rel)
    {
        $children = wpc_v2_variant_identity_sweep_subdirs($base, $rel);
        if (!empty($children)) {
            return ($rel === '' ? '' : $rel . '/') . $children[0];
        }
        while ($rel !== '') {
            $slash = strrpos($rel, '/');
            $parent = $slash === false ? '' : substr($rel, 0, $slash);
            $name = $slash === false ? $rel : substr($rel, $slash + 1);
            foreach (wpc_v2_variant_identity_sweep_subdirs($base, $parent) as $sibling) {
                if (strcmp($sibling, $name) > 0) {
                    return ($parent === '' ? '' : $parent . '/') . $sibling;
                }
            }
            $rel = $parent;
        }
        return null;
    }

    
    function wpc_v2_variant_identity_bare_stem($name)
    {
        $name = (string) $name;
        $dot = strrpos($name, '.');
        $stem = $dot === false ? $name : substr($name, 0, $dot);
        return (string) preg_replace('/(-\d+x\d+)?(-scaled)?$/', '', $stem);
    }

    






    function wpc_v2_variant_identity_sweep_owned_stems($rel)
    {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_col') || !method_exists($wpdb, 'prepare') || !method_exists($wpdb, 'esc_like')) {
            return null;
        }
        $rel = trim(str_replace('\\', '/', (string) $rel), '/');
        if ($rel === '') {
            $query = $wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value NOT LIKE %s", '%/%');
        } else {
            $query = $wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s AND meta_value NOT LIKE %s", $wpdb->esc_like($rel . '/') . '%', $wpdb->esc_like($rel . '/') . '%/%');
        }
        $rows = (array) $wpdb->get_col($query);
        if (empty($rows) && !empty($wpdb->last_error)) {
            return null;
        }
        $stems = [];
        foreach ($rows as $row) {
            $row = str_replace('\\', '/', (string) $row);
            $dir = strrpos($row, '/') === false ? '' : substr($row, 0, strrpos($row, '/'));
            if ($dir === $rel) {
                $stems[wpc_v2_variant_identity_bare_stem(basename($row))] = true;
            }
        }
        return $stems;
    }

    












    function wpc_v2_variant_identity_sweep_walk(array &$state, &$decoded, $spent, $time_spent)
    {
        $summary = ['walked' => 0, 'deleted' => 0, 'files' => [], 'stopped_in' => '', 'done' => 0];
        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        $base = !empty($up['basedir']) ? rtrim(str_replace('\\', '/', (string) $up['basedir']), '/') . '/' : '';
        if ($base === '' || !@is_dir($base)) {
            $state['done'] = 1;
            $summary['done'] = 1;
            return $summary;
        }
        $walk = isset($state['walk']) && is_array($state['walk']) ? $state['walk'] : ['dir' => '', 'file' => ''];
        $dir = (string) ($walk['dir'] ?? '');
        $after_name = (string) ($walk['file'] ?? '');
        $part = get_option(wpc_v2_variant_identity_sweep_part_key(), []);
        $part = (is_array($part) && isset($part['walk']) && (string) $part['walk'] === $dir) ? $part : [];
        while ($dir !== null) {
            if ($time_spent()) {
                $summary['stopped_in'] = $dir;
                break;
            }
            $names = [];
            foreach ((array) @scandir($base . $dir) as $name) {
                $name = (string) $name;
                $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
                if (($ext === 'avif' || $ext === 'webp') && ($after_name === '' || strcmp($name, $after_name) > 0)) {
                    $path = $base . ($dir === '' ? '' : $dir . '/') . $name;
                    if (@is_file($path) && !@is_link($path)) {
                        $names[] = $name;
                    }
                }
            }
            sort($names, SORT_STRING);
            $candidates = [];
            $owned = empty($names) ? [] : wpc_v2_variant_identity_sweep_owned_stems($dir);
            if (is_array($owned)) {
                foreach ($names as $name) {
                    $path = $base . ($dir === '' ? '' : $dir . '/') . $name;
                    if (!isset($owned[wpc_v2_variant_identity_bare_stem($name)]) && wpc_v2_variant_identity_double_ext_owner($path) === '' && wpc_v2_variant_identity_source($path) !== null) {
                        $candidates[] = $path;
                    }
                }
            }
            $one = wpc_v2_variant_identity_sweep_files(0, $candidates, $decoded, $spent, $part);
            wpc_v2_variant_identity_sweep_tally($state, $one);
            $summary['deleted'] += count($one['deleted']);
            $summary['files'] = array_merge($summary['files'], $one['files']);
            $state['files_deleted'] = (int) ($state['files_deleted'] ?? 0) + count($one['deleted']);
            if (isset($one['resume'])) {
                $stop_name = $one['resume']['after'] === '' ? $after_name : basename((string) $one['resume']['after']);
                $passed = 0;
                foreach ($names as $name) {
                    $passed += ($stop_name !== '' && strcmp($name, $stop_name) <= 0) ? 1 : 0;
                }
                $summary['walked'] += $passed;
                $state['files_walked'] = (int) ($state['files_walked'] ?? 0) + $passed;
                $state['walk'] = ['dir' => $dir, 'file' => $stop_name];
                wpc_v2_variant_identity_sweep_part_save(['walk' => $dir] + $one['resume']);
                $summary['stopped_in'] = $dir;
                return $summary;
            }
            if (!empty($part)) {
                wpc_v2_variant_identity_sweep_part_save(null);
                $part = [];
            }
            $summary['walked'] += count($names);
            $state['files_walked'] = (int) ($state['files_walked'] ?? 0) + count($names);
            $dir = wpc_v2_variant_identity_sweep_next_dir($base, $dir);
            $after_name = '';
            $state['walk'] = ['dir' => (string) $dir, 'file' => ''];
            if ($one['checked'] > 0) {
                wpc_v2_variant_identity_sweep_save($state);
            }
        }
        if ($dir === null) {
            $state['done'] = 1;
            $summary['done'] = 1;
        }
        return $summary;
    }

    














    function wpc_v2_variant_identity_sweep_run()
    {
        $mode = wpc_v2_variant_identity_sweep_mode();
        if ($mode === 'off') {
            return;
        }
        wpc_v2_variant_identity_sweep_dry($mode === 'dry');
        try {
            wpc_v2_variant_identity_sweep_pass();
        } finally {
            wpc_v2_variant_identity_sweep_dry(false);
        }
    }

    
    function wpc_v2_variant_identity_sweep_pass()
    {
        global $wpdb;
        $dry = wpc_v2_variant_identity_sweep_dry();
        $state = get_option(wpc_v2_variant_identity_sweep_state_key(), []);
        if (!is_array($state) || !empty($state['done'])) {
            if (function_exists('wp_clear_scheduled_hook')) {
                wp_clear_scheduled_hook(wpc_v2_variant_identity_sweep_hook());
            }
            wpc_v2_variant_identity_quarantine_tick();
            return;
        }
        if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled') && !wp_next_scheduled(wpc_v2_variant_identity_sweep_hook())) {
            wp_schedule_single_event(time() + 60, wpc_v2_variant_identity_sweep_hook());
        }
        if (function_exists('wpc_under_pressure') && wpc_under_pressure()) {
            if (function_exists('wpc_cache_first_log') && !get_transient('wpc_variant_identity_sweep_shed')) {
                set_transient('wpc_variant_identity_sweep_shed', 1, 3600);
                wpc_cache_first_log('variant-identity-sweep-deferred', '', '', ['why' => 'pressure', 'cursor' => (int) ($state['cursor'] ?? 0)]);
            }
            return;
        }
        if (!$dry) {
            wpc_v2_variant_identity_quarantine_prune();
            wpc_v2_variant_identity_purge_flush();
        }
        $budget = (float) (function_exists('apply_filters') ? apply_filters('wpc_variant_identity_sweep_seconds', 5.0) : 5.0);
        $decode_cap = (int) (function_exists('apply_filters') ? apply_filters('wpc_variant_identity_sweep_files', 60) : 60);
        $started = microtime(true);
        $decoded = 0;
        $spent = function () use (&$decoded, $started, $budget, $decode_cap) {
            return (microtime(true) - $started) >= $budget || $decoded >= $decode_cap;
        };
        $time_spent = function () use ($started, $budget) {
            return (microtime(true) - $started) >= $budget;
        };
        $state['runs'] = (int) ($state['runs'] ?? 0) + 1;
        $state['t'] = time();
        if ($dry) {
            $state['dry'] = 1;
        }
        $deleted_this_run = 0;
        $cursor = (int) ($state['cursor'] ?? 0);
        if (empty($state['attachments_done'])) {
            $part = get_option(wpc_v2_variant_identity_sweep_part_key(), []);
            $part = is_array($part) ? $part : [];
            $ids = [];
            if (isset($wpdb) && is_object($wpdb) && method_exists($wpdb, 'get_col')) {
                $mimes = wpc_v2_variant_identity_sweep_mimes();
                $ids = (array) $wpdb->get_col($wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN (" . implode(',', array_fill(0, count($mimes), '%s')) . ") AND ID > %d ORDER BY ID ASC LIMIT %d",
                    ...array_merge($mimes, [$cursor, 300])
                ));
            }
            if (empty($ids) && isset($wpdb) && is_object($wpdb) && !empty($wpdb->last_error)) {
                return;
            }
            if (!empty($part) && (empty($ids) || (int) ($part['id'] ?? 0) !== (int) $ids[0])) {
                wpc_v2_variant_identity_sweep_part_save(null);
                $part = [];
            }
            $run = ['attachments' => 0, 'deleted' => 0, 'files' => [], 'stopped_in' => 0];
            $processed_all = true;
            $since_stored = 0;
            foreach ($ids as $id) {
                $id = (int) $id;
                if ($run['attachments'] > 0 && $spent()) {
                    $processed_all = false;
                    break;
                }
                $one = wpc_v2_variant_identity_sweep_attachment($id, $decoded, $spent, (int) ($part['id'] ?? 0) === $id ? $part : []);
                $run['deleted'] += count($one['deleted']);
                $run['files'] = array_merge($run['files'], $one['files']);
                wpc_v2_variant_identity_sweep_tally($state, $one);
                if (isset($one['resume'])) {
                    wpc_v2_variant_identity_sweep_part_save(['id' => $id] + $one['resume']);
                    $run['stopped_in'] = $id;
                    $processed_all = false;
                    break;
                }
                if (!empty($part)) {
                    wpc_v2_variant_identity_sweep_part_save(null);
                    $part = [];
                }
                $run['attachments']++;
                $state['attachments'] = (int) ($state['attachments'] ?? 0) + 1;
                $state['cursor'] = $id;
                $cursor = $id;
                $since_stored++;
                if ($one['checked'] > 0 || $since_stored >= 25) {
                    wpc_v2_variant_identity_sweep_save($state);
                    $since_stored = 0;
                }
            }
            $reached_end = $processed_all && count($ids) < 300;
            if ($reached_end) {
                $state['attachments_done'] = 1;
            }
            wpc_v2_variant_identity_sweep_save($state);
            $deleted_this_run += $run['deleted'];
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('variant-identity-sweep', '', '', [
                    'pass' => 'attachments', 'cursor' => $cursor, 'attachments' => $run['attachments'], 'deleted' => $run['deleted'], 'done' => $reached_end ? 1 : 0,
                    'files' => implode(',', array_slice($run['files'], 0, 10)), 'more' => max(0, count($run['files']) - 10),
                    'read' => $decoded, 'stopped_in' => $run['stopped_in'],
                ] + ($dry ? ['dry' => 1] : []));
            }
        }
        if (!empty($state['attachments_done'])) {
            $read_before = $decoded;
            $walk = wpc_v2_variant_identity_sweep_walk($state, $decoded, $spent, $time_spent);
            if (!empty($state['done']) && function_exists('wp_clear_scheduled_hook')) {
                wp_clear_scheduled_hook(wpc_v2_variant_identity_sweep_hook());
            }
            wpc_v2_variant_identity_sweep_save($state);
            $deleted_this_run += $walk['deleted'];
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('variant-identity-sweep', '', '', [
                    'pass' => 'files', 'dir' => (string) ($state['walk']['dir'] ?? ''), 'walked' => $walk['walked'], 'deleted' => $walk['deleted'], 'done' => $walk['done'],
                    'files' => implode(',', array_slice($walk['files'], 0, 10)), 'more' => max(0, count($walk['files']) - 10),
                    'read' => $decoded - $read_before, 'stopped_in' => $walk['stopped_in'],
                ] + ($dry ? ['dry' => 1] : []));
            }
        }
        if ($deleted_this_run > 0 && !$dry) {
            wpc_v2_variant_identity_count('swept', '', [], $deleted_this_run);
            wpc_v2_variant_identity_purge_flush();
        }
    }

    




    if (!defined('WPC_V2_VARIANT_IDENTITY_SWEEP_VERSION')) {
        define('WPC_V2_VARIANT_IDENTITY_SWEEP_VERSION', 1);
    }

    








    function wpc_v2_variant_identity_sweep_arm()
    {
        if (!function_exists('get_option') || !function_exists('wp_schedule_single_event') || !function_exists('wp_next_scheduled')) {
            return;
        }
        $mode = wpc_v2_variant_identity_sweep_mode(false);
        if ($mode === 'off') {
            return;
        }
        $act = wpc_v2_variant_identity_sweep_arm_action($mode);
        if ($act === '') {
            return;
        }
        $deep = wpc_v2_variant_identity_sweep_mode();
        if ($deep !== $mode) {
            $mode = $deep;
            if ($mode === 'off') {
                return;
            }
            $act = wpc_v2_variant_identity_sweep_arm_action($mode);
            if ($act === '') {
                return;
            }
        }
        if ($act === 'init') {
            if ($mode === 'dry') {
                wpc_v2_variant_identity_sweep_save(['cursor' => 0, 'armed' => time(), 'done' => 0, 'dry' => 1, 'v' => WPC_V2_VARIANT_IDENTITY_SWEEP_VERSION], true);
            } else {
                wpc_v2_variant_identity_sweep_save(['cursor' => 0, 'armed' => time(), 'done' => 0, 'v' => WPC_V2_VARIANT_IDENTITY_SWEEP_VERSION]);
                wpc_v2_variant_identity_purge_save(['last' => 0, 'pending' => 0]);
            }
            if (!wp_next_scheduled(wpc_v2_variant_identity_sweep_hook())) {
                wp_schedule_single_event(time() + 120, wpc_v2_variant_identity_sweep_hook());
            }
            return;
        }
        if ($act === 'requeue') {
            wp_schedule_single_event(time() + 60, wpc_v2_variant_identity_sweep_hook());
            return;
        }
        $state = get_option('wpc_variant_identity_sweep', null);
        wp_schedule_single_event(max(time() + 60, (int) (is_array($state) ? ($state['qdue'] ?? 0) : 0)), wpc_v2_variant_identity_quarantine_hook());
    }

    



    function wpc_v2_variant_identity_sweep_arm_action($mode)
    {
        $state = get_option($mode === 'dry' ? 'wpc_variant_identity_sweep_dry' : 'wpc_variant_identity_sweep', null);
        if (!is_array($state)) {
            return 'init';
        }
        if (empty($state['done'])) {
            return !wp_next_scheduled(wpc_v2_variant_identity_sweep_hook())
                && time() - (int) (isset($state['t']) ? $state['t'] : (isset($state['armed']) ? $state['armed'] : 0)) > 3600 ? 'requeue' : '';
        }
        if ($mode !== 'dry' && empty($state['qclear']) && !wp_next_scheduled(wpc_v2_variant_identity_quarantine_hook())) {
            return 'quarantine';
        }
        return '';
    }

    








    function wpc_v2_variant_identity_sweep_rearm()
    {
        if (!function_exists('get_option') || !function_exists('wp_schedule_single_event') || !function_exists('wp_next_scheduled')) {
            return;
        }
        $state = get_option('wpc_variant_identity_sweep', null);
        if (!is_array($state) || (int) (isset($state['v']) ? $state['v'] : 1) >= WPC_V2_VARIANT_IDENTITY_SWEEP_VERSION) {
            return;
        }
        $purge = get_option('wpc_variant_identity_purge', []);
        wpc_v2_variant_identity_sweep_save(['cursor' => 0, 'armed' => time(), 'done' => 0, 'v' => WPC_V2_VARIANT_IDENTITY_SWEEP_VERSION]);
        wpc_v2_variant_identity_sweep_part_save(null);
        wpc_v2_variant_identity_purge_save(['last' => 0, 'pending' => is_array($purge) ? (int) ($purge['pending'] ?? 0) : 0]);
        if (!wp_next_scheduled(wpc_v2_variant_identity_sweep_hook())) {
            wp_schedule_single_event(time() + 120, wpc_v2_variant_identity_sweep_hook());
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('variant-identity-sweep-armed', '', '', ['why' => 'plugin-update']);
        }
    }

    
    
    
    
    
    if (function_exists('add_action') && !(defined('SHORTINIT') && SHORTINIT)) {
        add_action(wpc_v2_variant_identity_sweep_hook(), 'wpc_v2_variant_identity_sweep_run');
        add_action(wpc_v2_variant_identity_purge_hook(), 'wpc_v2_variant_identity_purge_flush');
        add_action(wpc_v2_variant_identity_quarantine_hook(), 'wpc_v2_variant_identity_quarantine_tick');
        add_action('init', 'wpc_v2_variant_identity_sweep_arm', 20);
    }
}

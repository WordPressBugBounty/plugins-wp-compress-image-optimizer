<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-fast-404.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('wpc_rung_name_pattern')) {

    function wpc_rung_name_pattern()
    {
        return '-(\d+)(?:x\d+|w)\.(avif|webp|jpe?g|png)$';
    }
}

if (!function_exists('wpc_v2_fast404_upload_prefixes')) {
    function wpc_v2_fast404_upload_prefixes()
    {
        $network = function_exists('is_multisite') && is_multisite();
        if ($network) {
            $paths = get_site_option('wpc_fast404_upload_prefixes');
            if (!is_array($paths) || !$paths) {
                return null;
            }
        } elseif (function_exists('wpc_uploads_public_paths')) {
            $paths = array_map(static function ($public) {
                return preg_replace('~/wpc$~', '/', $public);
            }, wpc_uploads_public_paths('wpc'));
        } else {
            return null;
        }

        $prefixes = [];
        foreach ($paths as $path) {
            if (!is_string($path) || $path === '' || $path[0] !== '/') {
                return $network ? null : [];
            }
            $prefixes[] = rtrim((string) preg_replace('~/+~', '/', rawurldecode($path)), '/') . '/';
        }
        return array_values(array_unique($prefixes));
    }
}

if (!function_exists('wpc_v2_fast404_enabled')) {
    function wpc_v2_fast404_enabled()
    {
        if (defined('WPC_FAST404_OFF') && WPC_FAST404_OFF) {
            return false;
        }
        return (bool) apply_filters('wpc_fast404_enabled', true);
    }
}

if (!function_exists('wpc_v2_fast404_file')) {
    function wpc_v2_fast404_file()
    {
        return defined('WPMU_PLUGIN_DIR') ? rtrim(WPMU_PLUGIN_DIR, '/\\') . '/wpc-fast-404.php' : '';
    }
}

if (!function_exists('wpc_v2_fast404_body')) {

    function wpc_v2_fast404_body($ver)
    {
        $v   = preg_replace('/[^0-9A-Za-z.\-]/', '', (string) $ver);
        $tpl = <<<'PHP'
<?php
/**
 * Plugin Name: WP Compress - Fast 404 (auto-managed, do not edit)
 * Description: Instant 404 for missing image files (any docroot path: uploads, /storage, etc.) before
 *   the theme/query/template boot, so a CDN cold-probe storm cannot saturate PHP-FPM. Auto-written +
 *   removed by WP Compress. Kill: define('WPC_FAST404_OFF', true) / filter wpc_fast404_enabled.
 * Version: __VER__
 */
if (!defined('ABSPATH')) { return; }
if (defined('WPC_FAST404_OFF') && WPC_FAST404_OFF) { return; }
(static function () {
    if (PHP_SAPI === 'cli') { return; }
    $req = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    if ($req === '') { return; }
    $path = parse_url($req, PHP_URL_PATH);
    if (!is_string($path) || $path === '' || $path[0] !== '/') { return; }
    if (!preg_match('~\.(avif|webp|jpe?g|png|gif|svg|ico|bmp|tiff?)$~i', $path)) { return; }
    $rel = rawurldecode($path);
    if (strpos($rel, "\0") !== false || array_intersect(['..', '.'], preg_split('~[/\\\\]+~', $rel)) !== []) { return; }
    $abs = rtrim(ABSPATH, '/\\') . '/' . ltrim($rel, '/');
    $dir = dirname($abs);
    if ($dir === '' || !is_dir($dir)) { return; }   // parent must be a real dir -> never false-404 (virtual/dynamic endpoints, foreign/relocated paths fall through to WP)
    if (@is_file($abs)) { return; }                  // exists -> let the normal path serve it
    if (!function_exists('wpc_plugin_boot_ready')) {
        $boot = (defined('WP_PLUGIN_DIR') ? rtrim(WP_PLUGIN_DIR, '/\\') . '/' . __PLUGIN_DIR__ : __PLUGIN_ROOT__) . '/wp-compress-boot.php';
        if (!is_readable($boot)) { return; }
        try { include_once $boot; } catch (\Throwable $e) { return; }
    }
    if (!function_exists('wpc_plugin_boot_ready') || !wpc_plugin_boot_ready()) { return; }
    // v7.21.273 -- a missing NEXT-GEN VARIANT with an on-disk source is a redirect, not a 404:
    // css/crit mint bare .avif urls while disk holds sized rungs or only the source (columbus
    // Section-6-bg.avif?src=png -> our own fast-404 answered while Section-6-bg.png sat beside
    // it). src= names the source; unhinted falls down png/jpg/jpeg. Bounded: two stat calls max
    // per ext, only for avif/webp, only when the parent dir is real.
    if (preg_match('~\.(avif|webp)$~i', $rel, $variantExtMatch)) {
        $rungStem = preg_replace('~\.(avif|webp)$~i', '', $abs);
        // Nearest-rung first: disk holds sized {base}-WxH twins (AVIF naming law), never the
        // bare full -- serve the largest same-format rung (19KB avif beats a 455KB png source).
        $bestRung = ''; $bestRungWidth = 0;
        $query = isset($_SERVER['QUERY_STRING']) ? (string) $_SERVER['QUERY_STRING'] : '';
        $sourceExts = array();
        if (preg_match('~(?:^|&)src=(jpe?g|png|gif|webp)(?:&|$)~i', $query, $srcMatch)) { $sourceExts[] = strtolower($srcMatch[1]); }
        foreach (array('png', 'PNG', 'jpg', 'JPG', 'jpeg', 'JPEG', 'gif', 'GIF') as $ext) { if (!in_array($ext, $sourceExts, true)) { $sourceExts[] = $ext; } }
        $aspectGuard = !(defined('WPC_FAST404_ASPECT_OFF') && WPC_FAST404_ASPECT_OFF) && (!function_exists('apply_filters') || apply_filters('wpc_fast404_aspect_guard', true));
        $sourceAspect = 0.0;
        if ($aspectGuard) {
            foreach ($sourceExts as $ext) {
                if (@is_file($rungStem . '.' . $ext)) {
                    $sourceDims = @getimagesize($rungStem . '.' . $ext);
                    if (is_array($sourceDims) && (int) $sourceDims[0] > 0 && (int) $sourceDims[1] > 0) { $sourceAspect = (float) $sourceDims[0] / (float) $sourceDims[1]; }
                    break;
                }
            }
        }
        foreach (function_exists('glob') ? (array) @glob($rungStem . '-*.' . strtolower($variantExtMatch[1])) : array() as $candidate) {
            if (preg_match('~/' . preg_quote(basename($rungStem), '~') . '-(\d+)(x\d+|w)\.' . strtolower($variantExtMatch[1]) . '$~i', (string) $candidate, $widthMatch) && (int) $widthMatch[1] > $bestRungWidth) {
                if ($sourceAspect > 0 && $widthMatch[2] !== 'w' && (int) substr($widthMatch[2], 1) > 0) {
                    $rungAspect = (float) $widthMatch[1] / (float) substr($widthMatch[2], 1);
                    if (abs($rungAspect / $sourceAspect - 1) > 0.03 && abs($rungAspect * $sourceAspect - 1) > 0.03) { continue; }
                }
                $bestRungWidth = (int) $widthMatch[1]; $bestRung = (string) $candidate;
            }
        }
        if ($bestRung !== '') {
            // v7.21.274 -- serve the rung's bytes DIRECTLY (200): no redirect hop, and the
            // response is cacheable under the requested URL, so edges/browsers absorb the
            // cost. Never materialized to disk: a bare copy would be an orphan the optimizer
            // does not manage (stale after re-optimization). ETag from mtime-size so a
            // regenerated rung revalidates.
            $rungSize = (int) @filesize($bestRung);
            $rungHandle = $rungSize > 0 && function_exists('fopen') && function_exists('fread') && function_exists('feof') ? @fopen($bestRung, 'rb') : false;
            if ($rungHandle) {
                if (!headers_sent()) {
                    $rungProto = (isset($_SERVER['SERVER_PROTOCOL']) && strpos((string) $_SERVER['SERVER_PROTOCOL'], 'HTTP/') === 0) ? (string) $_SERVER['SERVER_PROTOCOL'] : 'HTTP/1.1';
                    $etag = '"' . dechex((int) @filemtime($bestRung)) . '-' . dechex($rungSize) . '"';
                    if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string) $_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
                        header($rungProto . ' 304 Not Modified', true, 304);
                        header('ETag: ' . $etag);
                        exit;
                    }
                    header($rungProto . ' 200 OK', true, 200);
                    header('Content-Type: image/' . strtolower($variantExtMatch[1]));
                    header('Content-Length: ' . $rungSize);
                    header('ETag: ' . $etag);
                    header('Cache-Control: public, max-age=' . ($aspectGuard ? 600 : 86400));
                    header('X-WPC-Fast-404: rung');
                }
                while (!feof($rungHandle)) {
                    $rungChunk = fread($rungHandle, 65536);
                    if ($rungChunk === false || $rungChunk === '') { break; }
                    echo $rungChunk;
                }
                fclose($rungHandle);
                exit;
            }
        }
        $sourceStem = preg_replace('~\.(avif|webp)$~i', '', $abs);
        $relSourceStem = preg_replace('~\.(avif|webp)$~i', '', $path);
        foreach ($sourceExts as $ext) {
            if (@is_file($sourceStem . '.' . $ext)) {
                if (!headers_sent()) {
                    $redirectProto = (isset($_SERVER['SERVER_PROTOCOL']) && strpos((string) $_SERVER['SERVER_PROTOCOL'], 'HTTP/') === 0) ? (string) $_SERVER['SERVER_PROTOCOL'] : 'HTTP/1.1';
                    header($redirectProto . ' 302 Found', true, 302);
                    header('Location: ' . $relSourceStem . '.' . $ext);
                    header('X-WPC-Fast-404: 302');
                    header('Cache-Control: no-store, max-age=0');
                }
                exit;
            }
        }
    }
    // A missing rung name (-WxH or -Nw) is the rung intercept's to answer (302 to the nearest rung
    // on disk). Observed: this file answered 404 to every rung name under a real directory, so
    // the intercept behind it was never reached.
    if (!(defined('WPC_RUNG_INTERCEPT_OFF') && WPC_RUNG_INTERCEPT_OFF) && preg_match('~^(.*)__RUNG__~i', $abs, $rungName)) {
        $rungPrefixes = __UPLOADS__;
        $rungInUploads = !is_array($rungPrefixes);
        $rungRel = (string) preg_replace('~/+~', '/', $rel);
        foreach ((array) $rungPrefixes as $rungPrefix) {
            if (strncmp($rungRel, (string) $rungPrefix, strlen((string) $rungPrefix)) === 0) { $rungInUploads = true; break; }
        }
        if ($rungInUploads) {
            if (!function_exists('wpc_rung_originals_on_disk')) { return; }
            foreach (wpc_rung_originals_on_disk($rungName[1]) as $rungOriginal) { return; }
        }
    }
    if (!headers_sent()) {
        $proto = (isset($_SERVER['SERVER_PROTOCOL']) && strpos((string) $_SERVER['SERVER_PROTOCOL'], 'HTTP/') === 0) ? (string) $_SERVER['SERVER_PROTOCOL'] : 'HTTP/1.1';
        header($proto . ' 404 Not Found', true, 404);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-WPC-Fast-404: 1');
        header('Cache-Control: no-store, max-age=0');
    }
    echo 'Not Found';
    exit;
})();
PHP;
        $prefixes = func_num_args() > 1 ? func_get_arg(1) : wpc_v2_fast404_upload_prefixes();
        $prefixes = is_array($prefixes) ? array_values(array_filter(array_map('strval', $prefixes), function ($p) { return $p !== '' && $p[0] === '/'; })) : null;
        $pluginRoot = dirname(__DIR__, 2);
        return strtr($tpl, [
            '__VER__' => $v,
            '__RUNG__' => wpc_rung_name_pattern(),
            '__UPLOADS__' => var_export($prefixes, true),
            '__PLUGIN_DIR__' => var_export(basename($pluginRoot), true),
            '__PLUGIN_ROOT__' => var_export($pluginRoot, true),
        ]);
    }
}

if (!function_exists('wpc_v2_fast404_remove')) {
    function wpc_v2_fast404_remove()
    {
        $file = wpc_v2_fast404_file();
        if ($file !== '' && @is_file($file)) {
            @unlink($file);
        }
    }
}

if (!function_exists('wpc_v2_fast404_sync')) {

    function wpc_v2_fast404_sync()
    {
        $file = wpc_v2_fast404_file();
        if ($file === '') {
            return;
        }
        if (!wpc_v2_fast404_enabled()) {
            wpc_v2_fast404_remove();
            return;
        }
        $ver  = defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '1';
        $body = wpc_v2_fast404_body($ver);

        $existing = @is_file($file) ? (string) @file_get_contents($file) : '';
        if ($existing === $body) {

            if (function_exists('opcache_invalidate')) { @opcache_invalidate($file, true); }
            return;
        }
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            wpc_fs_put($file, $body, LOCK_EX);
            if (function_exists('opcache_invalidate')) { @opcache_invalidate($file, true); }
        }
    }
}

add_action('admin_init', static function () {
    if (current_user_can('manage_options')) {
        wpc_v2_fast404_sync();
    }
});

$wpc_fast404_sync_upload_dir = static function () {
    if (!is_multisite()) {
        wp_upload_dir(null, false, true);
        wpc_v2_fast404_sync();
    }
};
$wpc_fast404_sync_hmwp = static function () {
    if (is_multisite()) {
        return;
    }
    if (!is_callable(['HMWP_Classes_Tools', 'getOptions']) || !isset(HMWP_Classes_Tools::$options)) {
        wpc_v2_fast404_sync();
        return;
    }
    $cached = HMWP_Classes_Tools::$options;
    try {
        $fresh = HMWP_Classes_Tools::getOptions();
    } catch (\Throwable $e) {
        $fresh = $cached;
    }
    try {
        HMWP_Classes_Tools::$options = $fresh;
        wpc_v2_fast404_sync();
    } finally {
        HMWP_Classes_Tools::$options = $cached;
    }
};
foreach (['add', 'update', 'delete'] as $wpc_fast404_option_event) {
    add_action($wpc_fast404_option_event . '_option_upload_path', $wpc_fast404_sync_upload_dir, 20, 0);
    add_action($wpc_fast404_option_event . '_option_upload_url_path', $wpc_fast404_sync_upload_dir, 20, 0);
    add_action($wpc_fast404_option_event . '_option_hmwp_options', $wpc_fast404_sync_hmwp, 20, 0);
    add_action($wpc_fast404_option_event . '_site_option_wpc_fast404_upload_prefixes', 'wpc_v2_fast404_sync', 20, 0);
}
unset($wpc_fast404_sync_upload_dir, $wpc_fast404_sync_hmwp, $wpc_fast404_option_event);

if (defined('WPC_CC_PLUGIN_FILE')) {
    register_activation_hook(WPC_CC_PLUGIN_FILE, 'wpc_v2_fast404_sync');
    register_deactivation_hook(WPC_CC_PLUGIN_FILE, 'wpc_v2_fast404_remove');
}

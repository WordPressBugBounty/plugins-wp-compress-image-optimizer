<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/legacy/restore-plan.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

include __DIR__ . '/../cache/wpc-shim.php';

function wpc_restore_attached_path($imageID)
{
    $stored = get_post_meta($imageID, '_wp_attached_file', true);
    if ($stored && !is_string($stored)) {
        return '';
    }
    $file = get_attached_file($imageID);
    return is_string($file) ? $file : '';
}

function wpc_restore_original_path($imageID, $attached, $meta)
{
    if ($attached === '' || !function_exists('wp_get_original_image_path')
        || ($meta && !is_array($meta)) || !is_string($meta['original_image'] ?? '')) {
        return $attached;
    }
    $original = wp_get_original_image_path($imageID);
    return is_string($original) && $original !== '' ? $original : $attached;
}

function wpc_attachment_restore_plan($imageID, $lockHeld = false)
{
    $imageID = (int) $imageID;
    $storedMode = get_post_meta($imageID, 'wpc_backup_mode', true);
    $storedMode = is_scalar($storedMode) ? (string) $storedMode : '';
    $mode = $storedMode !== '' ? $storedMode : 'unknown';
    $plan = ['mode' => $mode, 'reason' => null];

    if (!$lockHeld && get_transient('wpc_restoring_' . $imageID)) {
        $plan['reason'] = 'in-flight';
    } elseif ($mode === 'off') {
        $plan['reason'] = 'backup-off';
    } elseif (get_post_meta($imageID, 'ic_skipped', true) == 'true') {
        $plan['skipped'] = true;
    } else {
        $scaled = wpc_restore_attached_path($imageID);
        $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($imageID) : [];
        $unscaled = wpc_restore_original_path($imageID, $scaled, $meta);
        $meta = is_array($meta) ? $meta : [];

        $sizes = [];
        $dir = dirname($scaled);
        foreach (is_array($meta['sizes'] ?? null) ? $meta['sizes'] : [] as $label => $entry) {
            $file = is_array($entry) ? ($entry['file'] ?? null) : null;
            if ($scaled !== '' && is_string($file) && $file !== '' && basename($file) === $file) {
                $sizes[$label] = $dir . '/' . $file;
            }
        }

        $plan['scaled'] = $scaled;
        $plan['unscaled'] = $unscaled;
        $plan['sizes'] = $sizes;
        $plan['backup_base'] = WP_CONTENT_DIR . '/wpc-backups/';
        $plan['upload_dir'] = (function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : wp_upload_dir())['basedir'];
        $plan['rewritten'] = wpc_restore_originals_rewritten($imageID, $plan, $storedMode);
        $plan['sources'] = wpc_attachment_restore_sources($imageID, $plan);
        $hasUnscaled = $unscaled !== $scaled && wpc_restore_readable_file($unscaled);
        if ($plan['rewritten'] && !$hasUnscaled && !$plan['sources']->valid()) {
            $plan['reason'] = 'no-backup';
        }
    }
    return $plan;
}

function wpc_attachment_restore_sources($imageID, array $plan)
{
    $scaled = $plan['scaled'];
    $unscaled = $plan['unscaled'];
    $backupBase = $plan['backup_base'];
    $uploadDir = $plan['upload_dir'];
    $relative = function ($path) use ($uploadDir) {
        return str_replace($uploadDir . '/', '', $path);
    };

    $backupRel = get_post_meta($imageID, 'wpc_backup_path', true);
    if (is_string($backupRel) && $backupRel !== '') {
        $master = $unscaled;
        if ($master === $scaled && preg_match('/-scaled\.([^.]+)$/i', $scaled)) {
            $derived = preg_replace('/-scaled\.([^.]+)$/i', '.$1', $scaled);
            if (is_file($derived) || is_file($backupBase . $relative($derived))) {
                $master = $derived;
            }
        }
        $destinations = [['original', $master], ['scaled', $scaled !== $master ? $scaled : '']];
        foreach ($plan['sizes'] as $label => $dest) {
            $destinations[] = [$label, $dest];
        }
        $files = [];
        foreach ($destinations as $index => [$label, $dest]) {
            $src = $backupBase . $relative($dest);
            if (($index < 2 || $files) && wpc_restore_copy_is_available($src, $dest)) {
                $files[] = [$src, $dest, $label];
            }
        }
        if ($files) {
            yield 'modern' => ['files' => $files, 'unscaled' => $master];
        }
    }

    $legacy = get_post_meta($imageID, 'ic_backup_images', true);
    foreach (['original', 'full'] as $key) {
        $legacyPath = is_array($legacy) ? ($legacy[$key] ?? '') : '';
        if (wpc_restore_copy_is_available($legacyPath, $unscaled)) {
            yield 'legacy' => ['files' => [[$legacyPath, $unscaled, 'original']]];
            break;
        }
    }

    $inline = [];
    foreach (array_unique(array_filter(array_merge([$unscaled, $scaled], $plan['sizes']))) as $dest) {
        $src = preg_replace('/\.([^.\/]+)$/', '_bkp.$1', $dest);
        if ($src !== $dest && wpc_restore_copy_is_available($src, $dest)) {
            $inline[$src] = true;
            yield 'inline' => ['files' => [[$src, $dest, basename($dest)]]];
        }
    }

    $master = $unscaled ?: $scaled;
    if ($master !== '') {
        $bases = array_unique(array_filter(array_map(function ($file) {
            return pathinfo($file, PATHINFO_FILENAME);
        }, [$unscaled, $scaled]), 'strlen'));
        foreach ($bases as $stem) {
            $prefix = dirname($master) . '/' . $stem;
            $pattern = preg_replace('/([*?\[\]{}])/', '[$1]', $prefix) . '-[0-9]*x[0-9]*_bkp.*';
            $sizePattern = '/^' . preg_quote($stem, '/') . '-\d+x\d+_bkp\.[^.]+$/D';
            foreach (wpc_glob($pattern, GLOB_NOESCAPE) as $src) {
                if (isset($inline[$src]) || !preg_match($sizePattern, basename($src))) {
                    continue;
                }
                $dest = preg_replace('/_bkp\.([^.]+)$/', '.$1', $src);
                if (wpc_restore_copy_is_available($src, $dest)) {
                    $inline[$src] = true;
                    yield 'inline' => ['files' => [[$src, $dest, basename($dest)]]];
                }
            }
        }
    }

    if ($unscaled !== $scaled && wpc_restore_readable_file($unscaled)) {
        yield 'unscaled' => [];
    } elseif (!$plan['rewritten'] && !$inline) {
        yield 'variants-only' => [];
    }
}

function wpc_restore_readable_file($path)
{
    return is_string($path) && $path !== '' && is_file($path) && is_readable($path) && @filesize($path) > 0;
}

function wpc_restore_copy_is_available($src, $dest)
{
    return $dest !== '' && $src !== $dest && wpc_restore_readable_file($src)
        && !is_dir($dest) && is_writable(dirname($dest));
}

function wpc_restore_originals_rewritten($imageID, array $plan, $storedMode)
{
    if ($storedMode !== '' || !empty(get_post_meta($imageID, 'ic_compressed_images', true))) {
        return true;
    }
    $variants = get_post_meta($imageID, 'ic_local_variants', true);
    $format = strtolower(pathinfo($plan['scaled'] ?: $plan['unscaled'], PATHINFO_EXTENSION));
    $files = ['original' => $plan['unscaled'], 'scaled' => $plan['scaled']] + $plan['sizes'];
    foreach (is_array($variants) ? $variants : [] as $key => $entry) {
        if (!is_array($entry)) {
            continue;
        }
        if (!preg_match('/^(.*)-(webp|avif)$/', (string) $key, $matches) || $matches[2] === $format) {
            return true;
        }
        $originalSize = (int) ($entry['originalSize'] ?? 0);
        $file = $files[$matches[1]] ?? '';
        if ($originalSize > 0 && $file !== '' && is_file($file) && (int) @filesize($file) !== $originalSize) {
            return true;
        }
    }
    return false;
}

function wpc_log_restore_refusal($imageID, array $plan)
{
    if ($plan['reason'] === 'no-backup' && function_exists('wpc_cache_first_log')) {
        wpc_cache_first_log('image-restore-refused', 'site', '', ['id' => (int) $imageID, 'reason' => $plan['reason'], 'mode' => $plan['mode']]);
    }
}

<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * v7.20.18 — uploads fast-404. A request for a missing image under uploads costs a full WP
 * boot before the PHP-level 404 guards answer it; on Apache/LiteSpeed a marker-fenced rule in
 * uploads/.htaccess answers at the server instead. The -WxH rung shape is carved out so those
 * requests still reach WP for wpc_v2_rung_intercept (nearest-rung serve + regen queue). The
 * write is verified by probing a known-missing URL: a 404 WITHOUT the X-WPC-Fast-404 header
 * proves the server answered before PHP; the header present means the rule is ineffective
 * (nginx and friends) — journaled, never retried hot.
 */

if (!function_exists('wpc_fast404_guard_active')) {
    function wpc_fast404_guard_active()
    {
        $on = get_option('wpc_fast404_on', 1);
        if (!apply_filters('wpc_uploads_fast404', !empty($on))) { return false; }
        $srv = isset($_SERVER['SERVER_SOFTWARE']) ? strtolower((string) $_SERVER['SERVER_SOFTWARE']) : '';
        if ($srv !== '' && strpos($srv, 'apache') === false && strpos($srv, 'litespeed') === false) { return false; }
        return true;
    }
}

if (!function_exists('wpc_fast404_guard_rules')) {
    function wpc_fast404_guard_rules()
    {
        return [
            '<IfModule mod_rewrite.c>',
            'RewriteEngine On',
            '# wpc-mvf-302u (.273): a missing next-gen variant with an on-disk source is a redirect, not a 404',
            '# target is the request URL-path (.307): a relative target here gets the uploads folder\'s filesystem path',
            'RewriteCond %{REQUEST_FILENAME} !-f',
            'RewriteCond %{REQUEST_URI}::%{QUERY_STRING} ^(/.+)\.(?:avif|webp)::(?:.*&)?src=(jpe?g|png|gif)(?:&|$)',
            'RewriteRule \.(?:avif|webp)$ %1.%2? [R=302,L]',
            'RewriteCond %{REQUEST_FILENAME} !-f',
            'RewriteCond %{REQUEST_URI} !-\d+x\d+\.(?:avif|webp|jpe?g|png)$ [NC]',
            'RewriteRule \.(?:avif|webp|jpe?g|png|gif|bmp|ico)$ - [R=404,L]',
            '</IfModule>',
        ];
    }
}

if (!function_exists('wpc_fast404_bundle_rules')) {
    /**
     * The combined parked-CSS bundles (critical/combined/cmb-<md5>.css) are written only by a page
     * render, never on request, so a request for a name that is not on disk is a stale link and
     * can be answered by the server. Observed failure (ticket 12239, lifetimeglassmirror.com,
     * 2026-10-12 12:10 UTC): LiteSpeed kept serving pages that linked bundles our hard purge had
     * deleted, and every one of those links booted WordPress for 4-5 s (slow-render receipts) and
     * was logged by Hide My WP as a probe. RewriteEngine On in this directory means the root
     * rules of WordPress do not reach it: a name on disk is served as a file, a missing one is a
     * server 404. Apache and LiteSpeed only (OpenLiteSpeed reads .htaccess at restart).
     */
    function wpc_fast404_bundle_rules()
    {
        return [
            '<IfModule mod_rewrite.c>',
            'RewriteEngine On',
            'RewriteCond %{REQUEST_FILENAME} !-f',
            'RewriteRule \.css$ - [R=404,L]',
            '</IfModule>',
        ];
    }
}

if (!function_exists('wpc_fast404_bundle_rules_write')) {
    /**
     * Writes the block into critical/combined/.htaccess under the fast-404 marker. Returns true
     * when written, false when the directory is missing or not writable, null when there is
     * nothing to do (guard off, another server class, or the block is already there).
     */
    function wpc_fast404_bundle_rules_write()
    {
        if (!function_exists('wpc_fast404_guard_active') || !wpc_fast404_guard_active()) { return null; }
        if (function_exists('wpc_fast404_scoped') && wpc_fast404_scoped()) {
            $st = get_option('wpc_fast404_state', []);
            if (!is_array($st) || !isset($st['at']) || !is_array($st['at']) || ($st['at']['bundle'] ?? '') !== 'folder') { return null; }
            $parts = wpc_fast404_parts();
            return wpc_fast404_folder_write($parts['bundle']['dir'], wpc_fast404_folder_rules('bundle', [$parts['uploads']['url'], $parts['bundle']['url']]));
        }
        if (!defined('WPS_IC_CRITICAL')) { return null; }
        $dir = rtrim(WPS_IC_CRITICAL, '/\\') . '/combined';
        if (!@is_dir($dir)) { return false; }
        $file = $dir . '/.htaccess';
        $content = @is_file($file) ? @file_get_contents($file) : '';
        if (!is_string($content)) { return false; }
        if (class_exists('wps_ic_htaccess') ? wps_ic_htaccess::markerBlockLines($content, 'WPC Fast 404') === wps_ic_htaccess::ruleLines(implode("\n", wpc_fast404_bundle_rules())) : strpos($content, '# BEGIN WPC Fast 404') !== false) { return null; }
        if (@file_exists($file) ? !@is_writable($file) : !@is_writable($dir)) { return false; }
        if (!function_exists('insert_with_markers')) {
            $misc_file = ABSPATH . 'wp-admin/includes/misc.php';
            if (@is_readable($misc_file)) { require_once $misc_file; }
        }
        if (!function_exists('insert_with_markers')) { return false; }
        $written = (bool) insert_with_markers($file, 'WPC Fast 404', wpc_fast404_bundle_rules());
        if ($written && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('fast404-bundle-rule', '', '', []);
        }
        return $written;
    }
}

if (!function_exists('wpc_fast404_guard_write_block')) {
    function wpc_fast404_guard_write_block($remove = false)
    {
        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : null;
        $dir = (is_array($up) && !empty($up['basedir'])) ? (string) $up['basedir'] : '';
        if ($dir === '' || !@is_dir($dir)) { return false; }
        $file = rtrim($dir, '/\\') . '/.htaccess';
        if (@file_exists($file) ? !@is_writable($file) : !@is_writable($dir)) { return false; }
        if (!function_exists('insert_with_markers')) {
            $misc_file = ABSPATH . 'wp-admin/includes/misc.php';
            if (@is_readable($misc_file)) { require_once $misc_file; }
        }
        if (!function_exists('insert_with_markers')) { return false; }
        return (bool) insert_with_markers($file, 'WPC Fast 404', $remove ? [] : wpc_fast404_guard_rules());
    }
}

if (!function_exists('wpc_fast404_scoped')) {
    function wpc_fast404_scoped()
    {
        if (!class_exists('wps_ic_htaccess') && defined('WPS_IC_DIR') && is_readable(WPS_IC_DIR . 'classes/htaccess.class.php')) {
            include_once WPS_IC_DIR . 'classes/htaccess.class.php';
        }
        return class_exists('wps_ic_htaccess') && wps_ic_htaccess::hostScopeOn();
    }
}

if (!function_exists('wpc_fast404_url_path')) {
    function wpc_fast404_url_path($url)
    {
        $url = (string) $url;
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        if (preg_match('#^(?:[A-Za-z][A-Za-z0-9+.-]*:)?(?://[^/?\#]*)?([^?\#]*)#', $url, $raw) !== 1 || $raw[1] !== $path) { return ''; }
        $path = rtrim($path, '/');
        return preg_match('#^(?:/(?!\.\.?(?:/|\z))[A-Za-z0-9._~-]+)+\z#', $path) === 1 ? $path : '';
    }
}

if (!function_exists('wpc_fast404_root_marker')) {
    function wpc_fast404_root_marker()
    {
        return 'WPC Host Fast 404';
    }
}

if (!function_exists('wpc_fast404_parts')) {
    function wpc_fast404_parts()
    {
        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : null;
        $base = (is_array($up) && !empty($up['baseurl'])) ? (string) $up['baseurl'] : '';
        $bundleUrl = defined('WPS_IC_CRITICAL_URL') ? rtrim((string) WPS_IC_CRITICAL_URL, '/') . '/combined' : '';
        return [
            'uploads' => [
                'url' => $base,
                'dir' => (is_array($up) && !empty($up['basedir'])) ? rtrim((string) $up['basedir'], '/\\') : '',
                'path' => $base !== '' ? wpc_fast404_url_path($base) : '',
            ],
            'bundle' => [
                'url' => $bundleUrl,
                'dir' => defined('WPS_IC_CRITICAL') ? rtrim(WPS_IC_CRITICAL, '/\\') . '/combined' : '',
                'path' => $bundleUrl !== '' ? wpc_fast404_url_path($bundleUrl) : '',
            ],
        ];
    }
}

if (!function_exists('wpc_fast404_root_rules')) {
    function wpc_fast404_root_rules($only = null)
    {
        $parts = wpc_fast404_parts();
        $want = function ($name) use ($parts, $only) {
            return $parts[$name]['path'] !== '' && ($only === null || in_array($name, (array) $only, true));
        };
        $lines = [];
        if ($want('uploads')) {
            $under = 'RewriteCond %{REQUEST_URI} ^' . preg_quote($parts['uploads']['path']) . '/';
            $lines[] = $under;
            $lines[] = 'RewriteCond %{REQUEST_FILENAME} !-f';
            $lines[] = 'RewriteCond %{REQUEST_URI}::%{QUERY_STRING} ^(/.+)\.(?:avif|webp)::(?:.*&)?src=(jpe?g|png|gif)(?:&|$)';
            $lines[] = 'RewriteRule \.(?:avif|webp)$ %1.%2? [R=302,L]';
            $lines[] = $under;
            $lines[] = 'RewriteCond %{REQUEST_FILENAME} !-f';
            $lines[] = 'RewriteCond %{REQUEST_URI} !-\d+x\d+\.(?:avif|webp|jpe?g|png)$ [NC]';
            $lines[] = 'RewriteRule \.(?:avif|webp|jpe?g|png|gif|bmp|ico)$ - [R=404,L]';
        }
        if ($want('bundle')) {
            $lines[] = 'RewriteCond %{REQUEST_URI} ^' . preg_quote($parts['bundle']['path']) . '/';
            $lines[] = 'RewriteCond %{REQUEST_FILENAME} !-f';
            $lines[] = 'RewriteRule \.css$ - [R=404,L]';
        }
        if (!$lines || !wpc_fast404_scoped()) {
            return [];
        }
        return wps_ic_htaccess::scopeRules(array_merge(['<IfModule mod_rewrite.c>', 'RewriteEngine On'], $lines, ['</IfModule>']), [$parts['uploads']['url'], $parts['bundle']['url']]);
    }
}

if (!function_exists('wpc_fast404_root_file')) {
    function wpc_fast404_root_file()
    {
        if (!class_exists('wps_ic_htaccess')) { wpc_fast404_scoped(); }
        if (!class_exists('wps_ic_htaccess')) { return ''; }
        $path = (new wps_ic_htaccess())->getHtaccessPath();
        return is_string($path) ? $path : '';
    }
}

if (!function_exists('wpc_fast404_strip_block')) {
    function wpc_fast404_strip_block($content, $marker)
    {
        $q = preg_quote((string) $marker, '/');
        $out = preg_replace('/^# BEGIN ' . $q . '[ \t]*\R.*?^# END ' . $q . '[ \t]*(?:\R\R?|\z)/ms', '', (string) $content);
        return is_string($out) ? $out : (string) $content;
    }
}

if (!function_exists('wpc_fast404_reaches')) {
    function wpc_fast404_reaches($dir)
    {
        $rootFile = wpc_fast404_root_file();
        if ($rootFile === '') { return true; }
        $top = rtrim(str_replace('\\', '/', (string) @realpath(dirname($rootFile))), '/');
        $d = rtrim(str_replace('\\', '/', (string) $dir), '/');
        while ($d !== '' && !@is_dir($d)) { $d = dirname($d) === $d ? '' : dirname($d); }
        $d = $d === '' ? '' : rtrim(str_replace('\\', '/', (string) @realpath($d)), '/');
        if ($top === '' || $d === '' || ($d !== $top && strpos($d . '/', $top . '/') !== 0)) { return false; }
        for (; strlen($d) > strlen($top); $d = dirname($d)) {
            $c = @is_file($d . '/.htaccess') ? @file_get_contents($d . '/.htaccess') : '';
            if (is_string($c) && preg_match('/^[ \t]*Rewrite[A-Za-z]+[ \t]/mi', wpc_fast404_strip_block($c, 'WPC Fast 404'))) { return false; }
        }
        return true;
    }
}

if (!function_exists('wpc_fast404_root_block_write')) {
    function wpc_fast404_root_block_write($remove = false, $only = null)
    {
        $file = wpc_fast404_root_file();
        if ($file === '') { return $remove ? true : false; }
        $content = @file_get_contents($file);
        if (!is_string($content)) { return false; }
        $marker = wpc_fast404_root_marker();
        $stripped = wpc_fast404_strip_block($content, $marker);
        $rules = $remove ? [] : wpc_fast404_root_rules($only);
        if (!$rules) {
            $new = $stripped;
        } else {
            $block = '# BEGIN ' . $marker . "\n" . implode("\n", $rules) . "\n# END " . $marker . "\n\n";
            $at = preg_match('/^# BEGIN WordPress[ \t]*\R/m', $stripped, $m, PREG_OFFSET_CAPTURE) ? (int) $m[0][1] : 0;
            $new = substr($stripped, 0, $at) . $block . substr($stripped, $at);
        }
        if ($new === $content) { return true; }
        if (!@is_writable($file) || @file_put_contents($file, $new, LOCK_EX) === false) { return false; }
        return @file_get_contents($file) === $new;
    }
}

if (!function_exists('wpc_fast404_folder_strip')) {
    function wpc_fast404_folder_strip($file)
    {
        if (!@is_file($file)) { return true; }
        $content = @file_get_contents($file);
        if (!is_string($content)) { return false; }
        $stripped = wpc_fast404_strip_block($content, 'WPC Fast 404');
        if ($stripped === $content) { return true; }
        return @is_writable($file) && @file_put_contents($file, $stripped, LOCK_EX) !== false;
    }
}

if (!function_exists('wpc_fast404_folder_write')) {
    function wpc_fast404_folder_write($dir, array $rules)
    {
        if ($dir === '' || !@is_dir($dir)) { return null; }
        $file = $dir . '/.htaccess';
        $content = @file_exists($file) ? @file_get_contents($file) : '';
        if (!is_string($content)) { return false; }
        if (wps_ic_htaccess::markerBlockLines($content, 'WPC Fast 404') === wps_ic_htaccess::ruleLines(implode("\n", $rules))) { return true; }
        if (@file_exists($file) ? !@is_writable($file) : !@is_writable($dir)) { return false; }
        if (!function_exists('insert_with_markers')) {
            $misc_file = ABSPATH . 'wp-admin/includes/misc.php';
            if (@is_readable($misc_file)) { require_once $misc_file; }
        }
        return function_exists('insert_with_markers') && (bool) insert_with_markers($file, 'WPC Fast 404', $rules);
    }
}

if (!function_exists('wpc_fast404_folder_rules')) {
    function wpc_fast404_folder_rules($name, array $urls)
    {
        return wps_ic_htaccess::scopeRules($name === 'uploads' ? wpc_fast404_guard_rules() : wpc_fast404_bundle_rules(), $urls);
    }
}

if (!function_exists('wpc_fast404_place')) {
    function wpc_fast404_place(array $hold = [])
    {
        $parts = wpc_fast404_parts();
        $urls = [$parts['uploads']['url'], $parts['bundle']['url']];
        $at = [];
        $toRoot = [];
        $sig = [];
        $ok = true;
        foreach ($parts as $name => $p) {
            if ($p['url'] === '' || $p['dir'] === '') { continue; }
            if ($p['path'] !== '' && !in_array($name, $hold, true) && wpc_fast404_reaches($p['dir'])) {
                $at[$name] = 'root';
                $toRoot[] = $name;
                continue;
            }
            $at[$name] = 'folder';
            $rules = wpc_fast404_folder_rules($name, $urls);
            $sig[] = $rules;
            $ok = wpc_fast404_folder_write($p['dir'], $rules) !== false && $ok;
        }
        $rootSig = wpc_fast404_root_rules($toRoot);
        if (wpc_fast404_root_block_write(!$toRoot, $toRoot)) {
            $sig[] = $rootSig;
            foreach ($toRoot as $name) { $ok = wpc_fast404_folder_strip($parts[$name]['dir'] . '/.htaccess') && $ok; }
        } elseif ($toRoot) {
            foreach ($toRoot as $name) {
                $at[$name] = 'folder';
                $rules = wpc_fast404_folder_rules($name, $urls);
                $sig[] = $rules;
                $ok = wpc_fast404_folder_write($parts[$name]['dir'], $rules) !== false && $ok;
            }
        } else {
            $ok = false;
        }
        return ['ok' => $ok, 'at' => $at, 'v' => md5((string) json_encode([$at, $sig]))];
    }
}

if (!function_exists('wpc_fast404_return_to_folders')) {
    function wpc_fast404_return_to_folders(array $at)
    {
        $parts = wpc_fast404_parts();
        $urls = [$parts['uploads']['url'], $parts['bundle']['url']];
        $held = [];
        $left = [];
        foreach ($at as $name => $where) {
            if ($where !== 'root') { continue; }
            if (wpc_fast404_folder_write($parts[$name]['dir'], wpc_fast404_folder_rules($name, $urls)) === true) {
                $at[$name] = 'folder';
                $held[] = $name;
            } else {
                $left[] = $name;
            }
        }
        wpc_fast404_root_block_write(!$left, $left);
        return ['at' => $at, 'held' => $held];
    }
}

if (!function_exists('wpc_fast404_uploads_folder_restore')) {
    function wpc_fast404_uploads_folder_restore()
    {
        if (!class_exists('wps_ic_htaccess') || !wpc_fast404_guard_active()) { return null; }
        $parts = wpc_fast404_parts();
        return wpc_fast404_folder_write($parts['uploads']['dir'], wpc_fast404_guard_rules());
    }
}

if (!function_exists('wpc_fast404_legacy_remove')) {
    function wpc_fast404_legacy_remove()
    {
        $ok = true;
        foreach (wpc_fast404_parts() as $p) {
            if ($p['dir'] !== '') { $ok = wpc_fast404_folder_strip($p['dir'] . '/.htaccess') && $ok; }
        }
        return $ok;
    }
}

if (!function_exists('wpc_fast404_remove_all')) {
    function wpc_fast404_remove_all()
    {
        $done = wpc_fast404_root_block_write(true);
        $done = wpc_fast404_legacy_remove() && $done;
        if (get_option('wpc_fast404_state', null) !== null) { delete_option('wpc_fast404_state'); }
        if (get_transient('wpc_fast404_tick')) { delete_transient('wpc_fast404_tick'); }
        return $done;
    }
}

if (!function_exists('wpc_fast404_guard_probe')) {
    /** 404 without our PHP header = the server answered pre-WP. Returns 'static'|'php'|'other'. */
    function wpc_fast404_guard_probe()
    {
        if (!function_exists('wp_remote_get')) { return 'other'; }
        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : null;
        $base = (is_array($up) && !empty($up['baseurl'])) ? (string) $up['baseurl'] : '';
        if ($base === '') { return 'other'; }
        $probe = rtrim($base, '/') . '/wpc-f404-' . substr(md5((string) microtime(true)), 0, 10) . '.png';
        $resp = wp_remote_get($probe, ['timeout' => 5, 'redirection' => 0, 'sslverify' => false, 'limit_response_size' => 2048]);
        if (function_exists('is_wp_error') && is_wp_error($resp)) { return 'other'; }
        if ((int) wp_remote_retrieve_response_code($resp) !== 404) { return 'other'; }
        $hdr = (string) wp_remote_retrieve_header($resp, 'x-wpc-fast-404');
        return $hdr === '' ? 'static' : 'php';
    }
}

if (!function_exists('wpc_fast404_guard_tick')) {
    function wpc_fast404_guard_tick($force = false)
    {
        try {
            $scoped = wpc_fast404_scoped();
            if (!$scoped) {
                $was = get_option('wpc_fast404_state', []);
                wpc_fast404_root_block_write(true);
                if (is_array($was) && isset($was['at'])) { wpc_fast404_uploads_folder_restore(); }
                // The bundle directory's own rule, independent of the uploads block below: it is
                // written once and survives until a hard purge removes the directory, after which
                // the render that recreates the directory writes it again.
                if (function_exists('wpc_fast404_bundle_rules_write')) { wpc_fast404_bundle_rules_write(); }
            }
            if (!wpc_fast404_guard_active()) {
                wpc_fast404_remove_all();
                return null;
            }
            $st = get_option('wpc_fast404_state', []);
            $hold = [];
            if ($scoped && !$force && is_array($st) && isset($st['state'], $st['held']) && $st['state'] === 'ineffective' && is_array($st['held'])) {
                $hold = array_values(array_filter($st['held'], 'is_string'));
            }
            $place = $scoped ? wpc_fast404_place($hold) : null;
            if (!$force && get_transient('wpc_fast404_tick')) { return null; }
            set_transient('wpc_fast404_tick', 1, 6 * HOUR_IN_SECONDS);

            $prev = (is_array($st) && isset($st['state'])) ? (string) $st['state'] : '';
            // .273 — rules are versioned: an armed block from an older ruleset re-writes once.
            $rules_version = $scoped ? $place['v'] : md5(implode("\n", wpc_fast404_guard_rules()));
            $note = $scoped ? ['at' => $place['at']] : ['unscoped' => (class_exists('wps_ic_htaccess') ? wps_ic_htaccess::hostScopeBlocked() : '') ?: 'kill'];
            $same_rules = (is_array($st) && isset($st['rules_v']) && $st['rules_v'] === $rules_version);
            if ($prev === 'ineffective' && !$force) { return null; }
            if ($prev === 'armed' && $same_rules && !$force && (!$scoped || $place['ok'])) { return null; }

            if (!($scoped ? $place['ok'] : wpc_fast404_guard_write_block())) {
                update_option('wpc_fast404_state', ['state' => 'unwritable', 'ts' => time()] + $note, false);
                return false;
            }
            $verdict = wpc_fast404_guard_probe();
            if ($verdict === 'static') {
                update_option('wpc_fast404_state', ['state' => 'armed', 'rules_v' => $rules_version, 'ts' => time()] + $note, false);
                if (function_exists('wpc_cache_first_log')) { wpc_cache_first_log('fast404-armed', '', '', []); }
                return true;
            }
            if ($verdict === 'php') {
                if ($scoped && ($place['at']['uploads'] ?? '') === 'root') {
                    $back = wpc_fast404_return_to_folders($place['at']);
                    $note = ['at' => $back['at'], 'held' => $back['held'], 'reason' => 'root_unanswered'];
                }
                update_option('wpc_fast404_state', ['state' => 'ineffective', 'ts' => time()] + $note, false);
                set_transient('wpc_fast404_tick', 1, 7 * DAY_IN_SECONDS);
                return false;
            }
            update_option('wpc_fast404_state', ['state' => 'unverified', 'ts' => time()] + $note, false);
            return false;
        } catch (\Throwable $e) {
            return null;
        }
    }
    add_action('wpc_natural_converge_hook', 'wpc_fast404_guard_tick');
}

<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan_store.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


if (!defined('ABSPATH')) {
    exit;
}
if (!defined('WPC_PLAN_STORE_DIR') && is_file(__DIR__ . '/../addons/cache/wpc-keep.php')) {
    include_once __DIR__ . '/../addons/cache/wpc-keep.php';
}

class wps_ic_plan_store
{
    const HOOK = 'wpc_plan_store_run';
    const LOCK = 'plan_store_run';
    const STATE_FILE = '.htplan-state.php';
    const STATE_GUARD = "<?php exit; ?>\n";
    const LOCK_FILE = '.htplan-lock';
    const UNGUARD_FILE = '.htplan-noguard';
    const UNGUARD_TTL = 21600;
    const PROBE_FILE = '.htplan-probe';
    const PROBE_TTL = 600;
    const TMP_PREFIX = '.htplan-tmp-';
    const TMP_AGE = 3600;
    const PURGE_RETRY = 300;
    const PURGE_RETRY_MAX = 3600;
    const DELETE_GAP = 3600;
    const COPY_CAP = 20;
    const DEPS_MAX = 16;
    const PAGES_MAX = 64;
    const COPY_BYTES = 2097152;
    const ASSET_BYTES = 524288;
    const RECHECK = 86400;
    const RETAIN = 604800;
    const SEEN_GAP = 3600;
    const RUN_FETCHES = 6;
    const RUN_SECONDS = 40;
    const COPY_TYPES = ['css', 'font', 'script', 'image'];
    const ASSET_TYPES = ['css', 'font', 'image'];
    const DEP_TYPES = ['font', 'image'];
    const REASONS = ['pending', 'dns', 'private_ip', 'redirect', 'http_4xx', 'http_5xx', 'timeout', 'too_big', 'type_mismatch', 'sha_mismatch',
        'upstream_changed', 'dep', 'store_failed', 'store_blocked', 'unknown_asset', 'unproven'];

    private static $view = null;
    private static $used = [];
    private static $proof = 0;

    public static function reset()
    {
        self::$view = null;
        self::$used = [];
    }

    public static function dir()
    {
        return defined('WPS_IC_CRITICAL') ? rtrim((string) WPS_IC_CRITICAL, '/') . '/' . WPC_PLAN_STORE_DIR . '/' : '';
    }

    public static function prefix()
    {
        $path = defined('WPS_IC_CRITICAL_URL') ? (string) parse_url((string) WPS_IC_CRITICAL_URL, PHP_URL_PATH) : '';
        return $path === '' ? '' : rtrim($path, '/') . '/' . WPC_PLAN_STORE_DIR;
    }

    public static function baseUrl()
    {
        return defined('WPS_IC_CRITICAL_URL') ? rtrim((string) WPS_IC_CRITICAL_URL, '/') . '/' . WPC_PLAN_STORE_DIR : '';
    }

    public static function name($sha, $ext)
    {
        return preg_match('/^[a-f0-9]{64}$/D', (string) $sha) === 1 && in_array($ext, self::exts(), true) ? $sha . '.' . $ext : '';
    }

    public static function exts()
    {
        return ['css', 'js', 'woff2', 'woff', 'ttf', 'otf', 'png', 'jpg', 'gif', 'webp', 'avif'];
    }

    public static function rules()
    {
        $exts = implode('|', self::exts());
        return "<IfModule mod_headers.c>\n"
            . '<FilesMatch "\\.(?:' . $exts . ')$">' . "\n"
            . "Header set Cache-Control \"public, max-age=31536000, immutable\"\n"
            . "Header set X-Content-Type-Options \"nosniff\"\n"
            . "</FilesMatch>\n</IfModule>\n"
            . "<IfModule mod_mime.c>\n"
            . "AddType text/css .css\nAddType text/javascript .js\nAddType font/woff2 .woff2\nAddType font/woff .woff\n"
            . "AddType font/ttf .ttf\nAddType font/otf .otf\nAddType image/png .png\nAddType image/jpeg .jpg\n"
            . "AddType image/gif .gif\nAddType image/webp .webp\nAddType image/avif .avif\n"
            . "</IfModule>\n";
    }

    private static function guard($dir)
    {
        $want = self::rules();
        $file = $dir . '.htaccess';
        $mark = $dir . self::UNGUARD_FILE;
        if (@file_exists($mark)) {
            if (time() - (int) @file_get_contents($mark) < self::UNGUARD_TTL) { return null; }
            @unlink($mark);
        }
        $present = @is_file($file);
        $prev = $present ? @file_get_contents($file) : null;
        if ($present && $prev === false) { return null; }
        if ($prev === $want) { return ['prev' => null, 'wrote' => false]; }
        $tmp = $dir . self::TMP_PREFIX . bin2hex(random_bytes(8));
        if (@file_put_contents($tmp, $want) === strlen($want) && @rename($tmp, $file)) { @chmod($file, 0644); return ['prev' => is_string($prev) ? $prev : null, 'wrote' => true]; }
        @unlink($tmp);
        return null;
    }

    private static function unwrite($dir, array $wrote)
    {
        $file = $dir . '.htaccess';
        if (@file_get_contents($file) !== self::rules()) { return false; }
        if ($wrote['prev'] === null || !$wrote['wrote']) { return @unlink($file); }
        return @file_put_contents($file, $wrote['prev']) === strlen($wrote['prev']);
    }

    public static function path($sha, $ext = '')
    {
        $dir = self::dir();
        if ($dir === '') { return null; }
        if ($ext === '') {
            $rec = self::load()['items'][$sha] ?? null;
            $ext = is_array($rec) ? (string) ($rec['ext'] ?? '') : '';
        }
        $name = self::name($sha, $ext);
        if ($name === '' || !@is_file($dir . $name)) { return null; }
        $rec = self::load()['items'][$sha] ?? null;
        return is_array($rec) && ($rec['r'] ?? 'pending') === '' && (int) ($rec['tl'] ?? 0) > 0 ? $dir . $name : null;
    }

    public static function url($sha, $ext = '')
    {
        if (in_array($sha, self::killed(), true)) { return null; }
        $path = self::path($sha, $ext);
        if ($path === null) { return null; }
        return self::prefix() . '/' . basename($path);
    }

    public static function consume($url)
    {
        $pattern = '~^' . preg_quote(self::prefix(), '~') . '/([a-f0-9]{64})\.([a-z0-9]+)$~D';
        if (is_string($url) && preg_match($pattern, $url, $match) === 1 && self::url($match[1], $match[2]) === $url) {
            self::$used[$match[1]] = (self::$used[$match[1]] ?? 0) + 1;
        }
    }

    public static function unconsume($url)
    {
        $pattern = '~^' . preg_quote(self::prefix(), '~') . '/([a-f0-9]{64})\.([a-z0-9]+)$~D';
        if (is_string($url) && preg_match($pattern, $url, $match) === 1 && isset(self::$used[$match[1]])) {
            if (self::$used[$match[1]] > 1) { self::$used[$match[1]]--; }
            else { unset(self::$used[$match[1]]); }
        }
    }

    public static function inlineScript($body, $urlKey)
    {
        if (strlen($body) > self::ASSET_BYTES) { return [null, ['over_cap', 'size']]; }
        $sha = hash('sha256', $body);
        if (in_array($sha, self::killed(), true)) { return [null, ['killed', '']]; }
        $rec = self::load()['items'][$sha] ?? null;
        $path = self::path($sha, 'js');
        if ($path !== null && hash_equals($sha, (string) @hash_file('sha256', $path))) {
            self::admit(['kind' => $rec['kind'], 'sha' => $sha, 'type' => $rec['type'], 'url' => $rec['url'], 'deps' => $rec['deps']], $urlKey);
            return [self::url($sha, 'js'), null];
        }
        if (is_array($rec) && $rec['kind'] !== 'inline') { return [null, ['not_landed', 'sha_mismatch']]; }
        $now = time();
        if (!is_array($rec) || $path !== null) {
            $saved = self::update(function (array &$s) use ($sha, $body, $now) {
                $r = $s['items'][$sha] ?? self::blank('inline', 'script', $now);
                if ($r['kind'] !== 'inline') { return; }
                $r['body'] = base64_encode($body);
                $r['r'] = 'pending';
                $r['tl'] = 0;
                $r['next'] = 0;
                $s['items'][$sha] = $r;
            });
            if (!$saved) { return [null, ['not_landed', 'store_failed']]; }
        }
        $why = self::admit(['kind' => 'inline', 'sha' => $sha, 'type' => 'script', 'url' => '', 'deps' => []], $urlKey);
        self::schedule($now + 5, $now);
        return [null, $why === null ? ['not_landed', 'pending'] : $why];
    }

    public static function own($url, $type, $page = '')
    {
        if (!self::validUrl($url) || $type !== 'script') { return null; }
        $sha = hash('sha256', 'own_host:' . $url);
        $bad = self::admit(['kind' => 'own', 'sha' => $sha, 'type' => $type, 'url' => $url, 'deps' => []], $page);
        $rec = self::load()['items'][$sha] ?? null;
        if ($bad !== null || !is_array($rec) || time() - (int) $rec['checked'] >= self::RECHECK) {
            self::schedule(time() + 5);
            return null;
        }
        $file = self::path($sha);
        if ($file === null || empty($rec['hashes']['sha256']) || !hash_equals($rec['hashes']['sha256'], base64_encode(hash_file('sha256', $file, true)))) {
            self::update(function (&$s) use ($sha) {
                if (!isset($s['items'][$sha])) { return; }
                $s['items'][$sha]['r'] = 'pending'; $s['items'][$sha]['tl'] = 0; $s['items'][$sha]['next'] = 0;
            });
            self::schedule(time() + 5);
            return null;
        }
        return ['url' => self::baseUrl() . '/' . basename($file) . '?v=' . rawurlencode($rec['hashes']['sha256']), 'file' => $file, 'hashes' => $rec['hashes']];
    }

    private static function landOwn($sha, array $rec)
    {
        if ($rec['type'] !== 'script') { return ['r' => 'type_mismatch', 'ext' => '', 'retry' => 0]; }
        $local = '';
        if (class_exists('wps_ic_atf_observation') && wps_ic_atf_observation::ownHost((string) parse_url($rec['url'], PHP_URL_HOST))) {
            wps_ic_atf_observation::planFileExists($rec['url'], $local);
        }
        $got = $local !== '' ? ['status' => 200, 'body' => (string) @file_get_contents($local, false, null, 0, self::COPY_BYTES + 1), 'err' => ''] : self::fetchRemote($rec['url'], self::COPY_BYTES);
        $why = self::failure($got);
        $bytes = (string) $got['body'];
        $ext = $why === '' && strlen($bytes) <= self::COPY_BYTES ? self::sniff($bytes, $rec['type']) : '';
        if ($ext === '') { return ['r' => $why !== '' ? $why : 'type_mismatch', 'ext' => '', 'retry' => 0]; }
        $hashes = [];
        foreach (['sha256', 'sha384', 'sha512'] as $algo) { $hashes[$algo] = base64_encode(hash($algo, $bytes, true)); }
        $put = self::store($sha, $ext, $bytes);
        return ['r' => $put, 'ext' => $put === '' ? $ext : '', 'retry' => 0, 'hashes' => $hashes];
    }

    public static function checkpoint()
    {
        return self::$used;
    }

    public static function restore(array $used)
    {
        self::$used = $used;
    }

    public static function begin()
    {
        self::$used = [];
    }

    public static function used($sha)
    {
        return isset(self::$used[$sha]);
    }

    public static function times($sha)
    {
        $rec = self::load()['items'][$sha] ?? null;
        return is_array($rec) ? ['t0' => (int) $rec['t0'], 'tl' => (int) $rec['tl']] : null;
    }

    public static function killed()
    {
        $list = apply_filters('wpc_plan_store_killed', []);
        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    public static function validUrl($url)
    {
        if (!is_string($url) || $url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f#\\\\]/', $url)) { return false; }
        $p = parse_url($url);
        return is_array($p) && ($p['scheme'] ?? '') === 'https' && !empty($p['host']) && !isset($p['user']) && !isset($p['pass'])
            && (!isset($p['port']) || (int) $p['port'] === 443) && !isset($p['fragment']);
    }

    
    public static function spec($verb, $item)
    {
        if (!is_object($item)) { return [null, ['invalid', '']]; }
        $sha = isset($item->sha256) && is_string($item->sha256) ? $item->sha256 : '';
        $type = isset($item->type) && is_string($item->type) ? $item->type : null;
        if (preg_match('/^[a-f0-9]{64}$/D', $sha) !== 1 || $type === null) { return [null, ['invalid', 'sha']]; }
        $allowed = $verb === 'copy' ? self::COPY_TYPES : self::ASSET_TYPES;
        if (!in_array($type, $allowed, true)) { return [null, ['bad_type', '']]; }
        $spec = ['kind' => $verb, 'sha' => $sha, 'type' => $type, 'url' => '', 'deps' => []];
        if ($verb === 'copy') {
            if (!self::validUrl($item->url ?? null)) { return [null, ['invalid', 'url']]; }
            $spec['url'] = $item->url;
            if (property_exists($item, 'deps')) {
                if (!is_array($item->deps) || $type !== 'css') { return [null, ['invalid', 'deps']]; }
                if (count($item->deps) > self::DEPS_MAX) { return [null, ['over_cap', 'deps']]; }
                foreach ($item->deps as $dep) {
                    $dsha = is_object($dep) && isset($dep->sha256) && is_string($dep->sha256) ? $dep->sha256 : '';
                    $dtype = is_object($dep) && isset($dep->type) && is_string($dep->type) ? $dep->type : '';
                    if ($dsha === '' || preg_match('/^[a-f0-9]{64}$/D', $dsha) !== 1 || !self::validUrl($dep->url ?? null)) { return [null, ['invalid', 'deps']]; }
                    if (!in_array($dtype, self::DEP_TYPES, true)) { return [null, ['bad_type', '']]; }
                    $spec['deps'][] = ['url' => $dep->url, 'sha' => $dsha, 'type' => $dtype];
                }
            }
        }
        return [$spec, null];
    }

    public static function bindItems($verb, $html, $device, array $items, callable $refuse)
    {
        $matches = [];
        if ($verb === 'copy') {
            foreach (wps_ic_plan_envelope::forRender($device) as $entry) {
                $item = $entry['item'];
                if ($entry['verb'] === 'swap' && is_object($item) && isset($item->match) && is_object($item->match) && isset($item->match->v) && is_string($item->match->v)) {
                    $matches[] = $item->match->v;
                }
            }
        }
        $key = function_exists('wpc_crit_push_url_key') ? (string) wpc_crit_push_url_key() : '';
        foreach ($items as $entry) {
            list($spec, $bad) = self::spec($verb, $entry['item']);
            if ($bad === null && $verb === 'copy' && (!in_array($spec['url'], $matches, true) || !self::onPage($html, $spec['url']))) { $bad = ['bad_to', '']; }
            if ($bad === null) { $bad = self::admit($spec, $key); }
            if ($bad !== null) { $refuse($entry, $bad[0], $bad[1]); }
        }
    }

    public static function applyItems($verb, array $items, callable $refuse, callable $write)
    {
        foreach ($items as $entry) {
            list($spec, $bad) = self::spec($verb, $entry['item']);
            if ($bad !== null || self::path($spec['sha']) === null) { $refuse($entry, 'not_landed', 'store_failed'); continue; }
            if (self::used($spec['sha'])) { $write($entry['id']); }
        }
    }

    private static function onPage($html, $url)
    {
        foreach ([$url, str_replace('&', '&amp;', $url), str_replace('/', '\\/', $url)] as $form) {
            if (strpos($html, $form) !== false) { return true; }
        }
        return false;
    }

    
    public static function admit(array $spec, $urlKey, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        if (in_array($spec['sha'], self::killed(), true)) { return ['killed', '']; }
        $state = self::load();
        $rec = $state['items'][$spec['sha']] ?? null;
        if (!is_array($rec)) {
            $slots = 0;
            foreach ($state['items'] as $other) {
                if (in_array($other['kind'], ['copy', 'dep'], true) || ($other['kind'] === 'own' && $other['type'] === 'script')) { $slots++; }
            }
            $need = 0;
            if (in_array($spec['kind'], ['copy', 'own'], true)) {
                $need = 1;
                foreach ($spec['deps'] as $dep) {
                    if (!isset($state['items'][$dep['sha']])) { $need++; }
                }
            }
            if ($slots + $need > self::COPY_CAP) { return ['over_cap', 'copies']; }
        }
        $stale = !is_array($rec) || $now - (int) $rec['seen'] >= self::SEEN_GAP || (int) $rec['pm'] > 0
            || ($urlKey !== '' && !in_array($urlKey, $rec['pages'], true) && (count($rec['pages']) < self::PAGES_MAX || empty($rec['pw'])))
            || ($urlKey === '' && empty($rec['pw']));
        if ($stale) {
            self::update(function (array &$s) use ($spec, $urlKey, $now) {
                $rec = $s['items'][$spec['sha']] ?? null;
                if (!is_array($rec)) {
                    $rec = self::blank($spec['kind'], $spec['type'], $now);
                }
                if ($rec['kind'] === 'dep') { $rec['kind'] = $spec['kind']; }
                $rec['type'] = $spec['type'];
                $rec['url'] = $spec['url'];
                $rec['deps'] = $spec['deps'];
                $rec['seen'] = $now;
                $rec['pm'] = 0;
                if ($urlKey === '') { $rec['pw'] = 1; }
                elseif (!in_array($urlKey, $rec['pages'], true)) {
                    if (count($rec['pages']) < self::PAGES_MAX) { $rec['pages'][] = $urlKey; }
                    else { $rec['pw'] = 1; }
                }
                $s['items'][$spec['sha']] = $rec;
                foreach ($spec['deps'] as $dep) {
                    $d = $s['items'][$dep['sha']] ?? self::blank('dep', $dep['type'], $now);
                    $d['url'] = $dep['url'];
                    $d['seen'] = $now;
                    if (!in_array($spec['sha'], $d['parents'], true)) { $d['parents'][] = $spec['sha']; }
                    $s['items'][$dep['sha']] = $d;
                }
            });
            $state = self::load();
            $rec = $state['items'][$spec['sha']];
            self::schedule($now + 5, $now);
        }
        if ($rec['r'] === '' && (int) $rec['tl'] > 0 && self::path($spec['sha'], (string) $rec['ext']) !== null) { return null; }
        return ['not_landed', in_array($rec['r'], self::REASONS, true) ? $rec['r'] : 'pending'];
    }

    private static function blank($kind, $type, $now)
    {
        return ['kind' => $kind, 'type' => $type, 'url' => '', 'deps' => [], 'parents' => [], 'ext' => '', 'r' => 'pending', 't0' => $now, 'tl' => 0,
            'seen' => $now, 'checked' => 0, 'next' => 0, 'tries' => 0, 'pages' => [], 'kp' => 0, 'pm' => 0, 'pp' => 0, 'pw' => 0];
    }

    public static function load()
    {
        if (self::$view !== null) { return self::$view; }
        $out = ['items' => [], 'sched' => 0, 'pf' => 0, 'pn' => 0];
        $dir = self::dir();
        $raw = $dir === '' ? false : @file_get_contents($dir . self::STATE_FILE);
        $json = is_string($raw) ? json_decode(self::unguard($raw), true) : null;
        if (is_array($json) && isset($json['items']) && is_array($json['items'])) {
            $out['sched'] = (int) ($json['sched'] ?? 0);
            $out['pf'] = (int) ($json['pf'] ?? 0);
            $out['pn'] = (int) ($json['pn'] ?? 0);
            foreach ($json['items'] as $sha => $rec) {
                if (is_array($rec) && is_string($sha) && preg_match('/^[a-f0-9]{64}$/D', $sha) === 1) {
                    $out['items'][$sha] = $rec + self::blank('copy', '', 0);
                }
            }
        }
        return self::$view = $out;
    }

    private static function unguard($raw)
    {
        return strncmp($raw, self::STATE_GUARD, strlen(self::STATE_GUARD)) === 0 ? substr($raw, strlen(self::STATE_GUARD)) : $raw;
    }

    public static function update(callable $mutate)
    {
        $dir = self::dir();
        if ($dir === '' || (!@is_dir($dir) && !@mkdir($dir, 0755, true) && !@is_dir($dir))) { return false; }
        $lock = @fopen($dir . self::LOCK_FILE, 'c');
        if (!$lock) { return false; }
        if (!flock($lock, LOCK_EX)) { fclose($lock); return false; }
        $raw = @file_get_contents($dir . self::STATE_FILE);
        $json = is_string($raw) && $raw !== '' ? json_decode(self::unguard($raw), true) : null;
        $s = ['items' => [], 'sched' => 0, 'pf' => 0, 'pn' => 0];
        if (is_array($json) && isset($json['items']) && is_array($json['items'])) {
            $s['items'] = $json['items'];
            $s['sched'] = (int) ($json['sched'] ?? 0);
            $s['pf'] = (int) ($json['pf'] ?? 0);
            $s['pn'] = (int) ($json['pn'] ?? 0);
        }
        foreach ($s['items'] as $sha => $rec) { $s['items'][$sha] = $rec + self::blank('copy', '', 0); }
        $mutate($s);
        $body = self::STATE_GUARD . json_encode($s);
        $tmp = $dir . self::TMP_PREFIX . bin2hex(random_bytes(8)) . '.php';
        $ok = @file_put_contents($tmp, $body) === strlen($body);
        if ($ok) { @chmod($tmp, 0644); }
        $ok = $ok && @rename($tmp, $dir . self::STATE_FILE);
        if (!$ok) { @unlink($tmp); }
        flock($lock, LOCK_UN);
        fclose($lock);
        self::$view = null;
        return $ok;
    }

    public static function schedule($at, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $sched = (int) self::load()['sched'];
        if ($sched > $now - 300 && $sched <= $at) { return false; }
        if (!function_exists('wpc_pl_sched') || !wpc_pl_sched($at, self::HOOK, [])) { return false; }
        self::update(function (array &$s) use ($at) { $s['sched'] = $at; });
        return true;
    }

    public static function sniff($bytes, $type)
    {
        $bytes = (string) $bytes;
        if ($bytes === '') { return ''; }
        $head4 = substr($bytes, 0, 4);
        if ($type === 'css' || $type === 'script') {
            $text = ltrim(preg_replace('/^\xEF\xBB\xBF/', '', $bytes));
            if ($text === '' || $text[0] === '<' || strpos($bytes, "\0") !== false) { return ''; }
            return $type === 'css' ? 'css' : 'js';
        }
        if ($type === 'font') {
            if ($head4 === 'wOF2') { return 'woff2'; }
            if ($head4 === 'wOFF') { return 'woff'; }
            if ($head4 === "\0\1\0\0" || $head4 === 'true') { return 'ttf'; }
            return $head4 === 'OTTO' ? 'otf' : '';
        }
        if ($type === 'image') {
            if (strncmp($bytes, "\x89PNG\r\n\x1a\n", 8) === 0) { return 'png'; }
            if (strncmp($bytes, "\xFF\xD8\xFF", 3) === 0) { return 'jpg'; }
            if (strncmp($bytes, 'GIF87a', 6) === 0 || strncmp($bytes, 'GIF89a', 6) === 0) { return 'gif'; }
            if (strncmp($bytes, 'RIFF', 4) === 0 && substr($bytes, 8, 4) === 'WEBP') { return 'webp'; }
            if (substr($bytes, 4, 4) === 'ftyp' && in_array(substr($bytes, 8, 4), ['avif', 'avis'], true)) { return 'avif'; }
        }
        return '';
    }

    public static function resolve($host)
    {
        $got = apply_filters('wpc_plan_store_transport', null, 'resolve', ['host' => $host]);
        if (is_array($got)) { return $got; }
        $ips = [];
        $records = function_exists('dns_get_record') ? @dns_get_record($host, DNS_A + DNS_AAAA) : false;
        foreach (is_array($records) ? $records : [] as $record) {
            if (!empty($record['ip'])) { $ips[] = $record['ip']; }
            elseif (!empty($record['ipv6'])) { $ips[] = $record['ipv6']; }
        }
        return $ips;
    }

    
    public static function curlOptions($url, $host, $ip, $cap, $timeout = 20)
    {
        $timeout = max(1, min(20, (int) $timeout));
        $pin = strpos($ip, ':') !== false ? '[' . $ip . ']' : $ip;
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_RESOLVE => [$host . ':443:' . $pin],
            CURLOPT_PORT => 443,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept-Encoding: identity', 'Accept: */*'],
            CURLOPT_ENCODING => 'identity',
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_LOW_SPEED_LIMIT => 1024,
            CURLOPT_LOW_SPEED_TIME => 8,
            CURLOPT_USERAGENT => defined('WPS_IC_API_USERAGENT') ? WPS_IC_API_USERAGENT : 'WPCompress',
            CURLOPT_HEADER => false,
        ];
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) { $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS; }
        if (defined('CURLOPT_REDIR_PROTOCOLS') && defined('CURLPROTO_HTTPS')) { $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS; }
        return $options;
    }

    
    public static function fetchRemote($url, $cap, $head = false, $timeout = null)
    {
        if (!self::validUrl($url)) { return ['status' => 0, 'body' => '', 'err' => 'net']; }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $literal = trim($host, '[]');
        $ips = filter_var($literal, FILTER_VALIDATE_IP) ? [$literal] : self::resolve($host);
        if ($ips === []) { return ['status' => 0, 'body' => '', 'err' => 'dns']; }
        foreach ($ips as $ip) {
            if (!class_exists('wps_ic_hero_land') || !wps_ic_hero_land::foreignPublicIp($ip)) { return ['status' => 0, 'body' => '', 'err' => 'private_ip']; }
        }
        usort($ips, function ($a, $b) { return (strpos($a, ':') === false ? 0 : 1) - (strpos($b, ':') === false ? 0 : 1); });
        $ip = $ips[0];
        $got = apply_filters('wpc_plan_store_transport', null, 'u2', ['url' => $url, 'host' => $host, 'ip' => $ip, 'cap' => $cap] + ($head ? ['head' => true] : []) + ($timeout !== null ? ['timeout' => (int) $timeout] : []));
        if (is_array($got)) { return $got + ['status' => 0, 'body' => '', 'err' => '']; }
        return self::runCurl(self::curlOptions($url, $host, $ip, $cap, $timeout === null ? 20 : $timeout), $cap, $head);
    }

    
    public static function runCurl(array $options, $cap, $head = false)
    {
        if (!function_exists('curl_init')) { return ['status' => 0, 'body' => '', 'err' => 'net']; }
        if (wpc_self_loopback_blocked($options[CURLOPT_URL] ?? '')) { return ['status' => 0, 'body' => '', 'err' => 'net']; }
        $body = '';
        $over = false;
        $ch = curl_init();
        $options[CURLOPT_WRITEFUNCTION] = function ($ch, $chunk) use (&$body, &$over, $cap) {
            if (strlen($body) + strlen($chunk) > $cap) { $over = true; return -1; }
            $body .= $chunk;
            return strlen($chunk);
        };
        $headers = [];
        if ($head) {
            $options[CURLOPT_HEADERFUNCTION] = function ($ch, $line) use (&$headers) {
                if (strncasecmp($line, 'HTTP/', 5) === 0) {
                    $headers = [];
                    return strlen($line);
                }
                $pair = explode(':', $line, 2);
                if (count($pair) === 2) {
                    $name = strtolower(trim($pair[0]));
                    $value = trim($pair[1]);
                    $headers[$name] = isset($headers[$name]) ? $headers[$name] . ', ' . $value : $value;
                }
                return strlen($line);
            };
        }
        curl_setopt_array($ch, $options);
        curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $err = $over ? 'too_big' : ($errno === 0 ? '' : ($errno === 28 ? 'timeout' : 'net'));
        $out = ['status' => $status, 'body' => $over ? '' : $body, 'err' => $err];
        if ($head) { $out['head'] = $headers; }
        return $out;
    }

    public static function assetBase()
    {
        $api = defined('WPS_IC_CRITICAL_API_URL') ? (string) WPS_IC_CRITICAL_API_URL : '';
        $base = rtrim((string) preg_replace('~/generate$~', '', $api), '/');
        return strpos($base, 'https://') === 0 ? $base : '';
    }

    public static function assetHeaders($sha, $pageUrl, $ts, $apikey)
    {
        $secret = class_exists('wps_ic_crit_snapshot') ? wps_ic_crit_snapshot::secret($apikey) : (string) $apikey;
        return [
            'x-wpc-url' => $pageUrl,
            'x-wpc-ts' => (string) $ts,
            'x-wpc-tok' => hash('sha256', $secret . ':' . $sha . ':' . $pageUrl . ':' . $ts),
        ];
    }

    public static function fetchAsset($sha, $pageUrl)
    {
        $base = self::assetBase();
        $options = (array) get_option(defined('WPS_IC_OPTIONS') ? WPS_IC_OPTIONS : 'wps_ic');
        $apikey = isset($options['api_key']) ? trim((string) $options['api_key']) : '';
        if ($base === '' || $apikey === '') { return ['status' => 0, 'body' => '', 'err' => 'net', 'retry' => 0]; }
        $url = $base . '/v1/asset/' . $sha;
        $headers = self::assetHeaders($sha, $pageUrl, time(), $apikey);
        $got = apply_filters('wpc_plan_store_transport', null, 'u3', ['url' => $url, 'headers' => $headers, 'cap' => self::ASSET_BYTES]);
        if (is_array($got)) { return $got + ['status' => 0, 'body' => '', 'err' => '', 'retry' => 0]; }
        $reply = wpc_tls_request('wp_remote_get', $url, [
            'timeout' => 15, 'redirection' => 0, 'sslverify' => true, 'headers' => $headers, 'limit_response_size' => self::ASSET_BYTES + 1,
            'user-agent' => defined('WPS_IC_API_USERAGENT') ? WPS_IC_API_USERAGENT : 'WPCompress',
        ]);
        if (is_wp_error($reply)) { return ['status' => 0, 'body' => '', 'err' => 'timeout', 'retry' => 0]; }
        $retry = wp_remote_retrieve_header($reply, 'retry-after');
        return ['status' => (int) wp_remote_retrieve_response_code($reply), 'body' => (string) wp_remote_retrieve_body($reply), 'err' => '', 'retry' => is_array($retry) ? 0 : (int) $retry];
    }

    public static function fetchSelf($url, $cap, &$type = null, $timeout = null, &$cacheControl = null)
    {
        $type = '';
        $cacheControl = '';
        $got = apply_filters('wpc_plan_store_transport', null, 'self', ['url' => $url, 'cap' => $cap] + ($timeout !== null ? ['timeout' => (int) $timeout] : []));
        if (is_array($got)) {
            $type = is_string($got['type'] ?? null) ? $got['type'] : '';
            $cacheControl = is_string($got['cc'] ?? null) ? $got['cc'] : '';
            return $got + ['status' => 0, 'body' => ''];
        }
        $reply = wpc_tls_request('wp_remote_get', $url, ['timeout' => $timeout === null ? 8 : max(1, min(8, (int) $timeout)), 'redirection' => 0, 'sslverify' => apply_filters('https_local_ssl_verify', false), 'limit_response_size' => $cap + 1]);
        if (is_wp_error($reply)) { return ['status' => 0, 'body' => '']; }
        $got = wp_remote_retrieve_header($reply, 'content-type');
        $type = is_string($got) ? $got : '';
        $got = wp_remote_retrieve_header($reply, 'cache-control');
        $cacheControl = is_string($got) ? $got : '';
        return ['status' => (int) wp_remote_retrieve_response_code($reply), 'body' => (string) wp_remote_retrieve_body($reply)];
    }

    public static function store($sha, $ext, $bytes)
    {
        $dir = self::dir();
        $name = self::name($sha, $ext);
        if ($dir === '' || $name === '' || (!@is_dir($dir) && !@mkdir($dir, 0755, true) && !@is_dir($dir))) { return 'store_failed'; }
        $tmp = $dir . self::TMP_PREFIX . bin2hex(random_bytes(8));
        if (@file_put_contents($tmp, $bytes) !== strlen($bytes)) { @unlink($tmp); return 'store_failed'; }
        @chmod($tmp, 0644);
        if (!@rename($tmp, $dir . $name)) { @unlink($tmp); return 'store_failed'; }
        $wrote = self::guard($dir);
        $cap = strlen($bytes);
        $cc = '';
        $served = self::fetchSelf(self::baseUrl() . '/' . $name, $cap, $type, null, $cc);
        if ($wrote !== null && $served['status'] !== 200) {
            $probe = $dir . self::PROBE_FILE;
            $held = !$wrote['wrote'] && @is_file($probe) && time() - (int) @file_get_contents($probe) < self::PROBE_TTL;
            if (!$held && self::unwrite($dir, $wrote)) {
                $served = self::fetchSelf(self::baseUrl() . '/' . $name, $cap, $type, null, $cc);
                if ($served['status'] === 200) { @file_put_contents($dir . self::UNGUARD_FILE, (string) time()); @unlink($probe); }
                else {
                    self::guard($dir);
                    if (!$wrote['wrote']) { @file_put_contents($probe, (string) time()); }
                }
            }
        }
        self::$proof = preg_match('/(?:^|,)\s*immutable\s*(?:,|$)/i', $cc) === 1 ? 1 : 0;
        if ($served['status'] !== 200 || !hash_equals(hash('sha256', $bytes), hash('sha256', (string) $served['body']))) {
            if (!self::landed($sha)) { @unlink($dir . $name); }
            return 'store_blocked';
        }
        return '';
    }

    private static function landed($sha)
    {
        self::$view = null;
        $rec = self::load()['items'][$sha] ?? null;
        return is_array($rec) && $rec['r'] === '' && (int) $rec['tl'] > 0;
    }

    private static function failure(array $got)
    {
        if ($got['err'] !== '') { return in_array($got['err'], ['dns', 'private_ip', 'too_big', 'timeout'], true) ? $got['err'] : 'timeout'; }
        if ($got['status'] >= 300 && $got['status'] < 400) { return 'redirect'; }
        if ($got['status'] >= 500) { return 'http_5xx'; }
        if ($got['status'] !== 200) { return 'http_4xx'; }
        return '';
    }

    
    private static function land($sha, array $rec, $recheck)
    {
        if ($rec['kind'] === 'own') { return self::landOwn($sha, $rec); }
        $cap = in_array($rec['kind'], ['asset', 'inline'], true) ? self::ASSET_BYTES : self::COPY_BYTES;
        if ($rec['kind'] === 'inline') {
            $bytes = base64_decode((string) ($rec['body'] ?? ''), true);
            $got = ['status' => 200, 'body' => $bytes === false ? '' : $bytes, 'err' => ''];
        } elseif ($rec['kind'] === 'asset') {
            $page = '';
            foreach ($rec['pages'] as $key) {
                $page = function_exists('wpc_land_page_url') ? (string) wpc_land_page_url($key) : '';
                if ($page !== '') { break; }
            }
            $got = self::fetchAsset($sha, $page !== '' ? $page : (function_exists('home_url') ? home_url('/') : ''));
            if ($got['status'] === 403) { return ['r' => 'unproven', 'ext' => '', 'retry' => 0]; }
            if ($got['status'] === 404) { return ['r' => 'unknown_asset', 'ext' => '', 'retry' => 0]; }
            if ($got['status'] === 429) { return ['r' => 'http_4xx', 'ext' => '', 'retry' => max(60, min(3600, (int) $got['retry']))]; }
        } else {
            $got = self::fetchRemote($rec['url'], $cap);
        }
        $why = self::failure($got);
        if ($why !== '') { return ['r' => $why, 'ext' => '', 'retry' => 0]; }
        $bytes = (string) $got['body'];
        if (strlen($bytes) > $cap) { return ['r' => 'too_big', 'ext' => '', 'retry' => 0]; }
        if (!hash_equals($sha, hash('sha256', $bytes))) { return ['r' => $recheck ? 'upstream_changed' : 'sha_mismatch', 'ext' => '', 'retry' => 0]; }
        $ext = $rec['kind'] === 'inline' ? 'js' : self::sniff($bytes, $rec['type']);
        if ($ext === '') { return ['r' => 'type_mismatch', 'ext' => '', 'retry' => 0]; }
        if ($recheck) { return ['r' => '', 'ext' => $ext, 'retry' => 0]; }
        if ($rec['kind'] === 'copy' && $rec['deps'] !== []) {
            $bytes = self::landDeps($rec, $bytes, $why);
            if ($why !== '') { return ['r' => $why, 'ext' => '', 'retry' => 0]; }
        }
        self::$proof = 0;
        $put = self::store($sha, $ext, $bytes);
        return ['r' => $put, 'ext' => $put === '' ? $ext : '', 'retry' => 0, 'imm' => self::$proof];
    }

    private static function landDeps(array $rec, $css, &$why)
    {
        $why = '';
        $locals = [];
        foreach ($rec['deps'] as $dep) {
            $got = self::fetchRemote($dep['url'], self::COPY_BYTES);
            $bytes = (string) $got['body'];
            $ext = self::failure($got) === '' ? self::sniff($bytes, $dep['type']) : '';
            if ($ext === '' || !hash_equals($dep['sha'], hash('sha256', $bytes)) || self::store($dep['sha'], $ext, $bytes) !== '') { $why = 'dep'; return $css; }
            self::update(function (array &$s) use ($dep, $ext) {
                if (isset($s['items'][$dep['sha']])) {
                    $s['items'][$dep['sha']]['ext'] = $ext;
                    $s['items'][$dep['sha']]['r'] = '';
                    $s['items'][$dep['sha']]['tl'] = time();
                }
            });
            $locals[$dep['url']] = self::prefix() . '/' . $dep['sha'] . '.' . $ext;
        }
        return self::swapRefs((string) $css, $locals);
    }

    private const CSS_SPACE = " \t\n\r\f";
    private const CSS_NEWLINE = "\n\r\f";
    private const CSS_DIGITS = '0123456789';
    private const CSS_HEX = '0123456789abcdefABCDEF';
    private const CSS_BAD_URL = ")\"'(\\ \t\n\r\f\x01\x02\x03\x04\x05\x06\x07\x08\x0b\x0e\x0f\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1a\x1b\x1c\x1d\x1e\x1f\x7f";
    private const CSS_IMAGE_SET_FUNCTIONS = [
        'url' => true, 'image-set' => true, '-webkit-image-set' => true, 'type' => true,
        'image' => true, 'element' => true, '-moz-element' => true, 'paint' => true,
        'cross-fade' => true, '-webkit-cross-fade' => true, '-webkit-gradient' => true,
        'linear-gradient' => true, 'radial-gradient' => true, 'conic-gradient' => true,
        'repeating-linear-gradient' => true, 'repeating-radial-gradient' => true, 'repeating-conic-gradient' => true,
        '-webkit-linear-gradient' => true, '-webkit-radial-gradient' => true,
        '-webkit-repeating-linear-gradient' => true, '-webkit-repeating-radial-gradient' => true,
        'var' => true, 'env' => true, 'attr' => true, 'calc' => true, 'min' => true, 'max' => true, 'clamp' => true,
        'round' => true, 'mod' => true, 'rem' => true, 'sin' => true, 'cos' => true, 'tan' => true,
        'asin' => true, 'acos' => true, 'atan' => true, 'atan2' => true, 'pow' => true, 'sqrt' => true,
        'hypot' => true, 'log' => true, 'exp' => true, 'abs' => true, 'sign' => true,
    ];

    public static function fontRefs($css)
    {
        $prefix = self::prefix();
        if ($prefix === '') { return []; }
        $pattern = '~^' . preg_quote($prefix, '~') . '/([a-f0-9]{64})\.(woff2?|ttf|otf)$~D';
        $refs = [];
        $closedSets = self::scanCssRefs($css, static function ($from, $to, $set = 0) use ($css, $pattern, &$refs) {
            $value = self::cssDecode(substr($css, $from, $to - $from));
            $url = substr($value, 0, strcspn($value, '?#'));
            if (preg_match($pattern, $url, $match) === 1 && self::url($match[1], $match[2]) === $url) { $refs[$url][$set] = true; }
        });
        if ($closedSets === null) { return []; }
        $closedSets[0] = true;
        return array_keys(array_filter($refs, static function ($sets) use ($closedSets) {
            return array_intersect_key($sets, $closedSets) !== [];
        }));
    }

    private static function swapRefs($css, array $locals)
    {
        $edits = [];
        $closedSets = self::scanCssRefs($css, static function ($from, $to, $set = 0) use ($css, $locals, &$edits) {
            self::cssRefEdit($css, $from, $to, $locals, $edits, $set);
        });
        if ($closedSets === null) { return $css; }
        $parts = [];
        $p = 0;
        foreach ($edits as list($from, $to, $local, $set)) {
            if ($set !== 0 && !isset($closedSets[$set])) { continue; }
            $parts[] = substr($css, $p, $from - $p);
            $parts[] = $local;
            $p = $to;
        }
        $parts[] = substr($css, $p);
        return implode('', $parts);
    }

    private static function scanCssRefs($css, callable $read)
    {
        static $name = null, $start = [];
        if ($name === null) {
            $letters = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ_\0";
            for ($byte = 0x80; $byte <= 0xff; $byte++) { $letters .= chr($byte); }
            $name = $letters . self::CSS_DIGITS . '-';
            $start = array_fill_keys(str_split($letters), true);
        }
        $len = strlen($css);
        $closers = str_repeat("\0", $len);
        $depth = 0;
        $imageSets = [];
        $closedSets = [];
        $i = strncmp($css, "\xef\xbb\xbf", 3) === 0 ? 3 : 0;
        while ($i < $len) {
            $c = $css[$i];
            $imageSet = isset($imageSets[$depth]);
            $quiet = $imageSet ? self::CSS_SPACE : self::CSS_SPACE . ':;!>~*=|$^%&?,';
            $skip = strspn($css, $quiet, $i);
            if ($skip !== 0) { $i += $skip; continue; }
            if ($c === '/' && $i + 1 < $len && $css[$i + 1] === '*') {
                $end = strpos($css, '*/', $i + 2);
                if ($end === false) { return null; }
                $i = $end + 2;
                continue;
            }
            if ($depth !== 0 && $closers[$depth - 1] === $c) {
                if ($imageSet) {
                    if ($imageSets[$depth]['valid']) { $closedSets[$imageSets[$depth]['id']] = true; }
                    unset($imageSets[$depth]);
                }
                $depth--;
                $i++;
                continue;
            }
            if ($imageSet && $c === ',') {
                $imageSets[$depth]['first'] = true;
                $i++;
                continue;
            }
            if ($c === '"' || $c === "'") {
                $from = $i + 1;
                $end = self::cssStringEnd($css, $from, $len, $c);
                if ($end === $len) { return null; }
                $closed = $css[$end] === $c;
                if ($imageSet) {
                    $frame = $imageSets[$depth];
                    if ($closed && $frame['first'] && $frame['valid']) {
                        $read($from, $end, $frame['id']);
                    }
                    if (!$closed) { $imageSets[$depth]['valid'] = false; }
                    $imageSets[$depth]['first'] = false;
                }
                $i = $closed ? $end + 1 : $end;
                continue;
            }

            $next = $i + 1;
            $fn = '';
            $opener = '';
            $number = false;
            if (isset($start[$c]) || (($c === '-' || $c === '\\') && self::cssIdentStarts($css, $i, $len, $start))) {
                if ($c === '-' && substr_compare($css, '-->', $i, 3) === 0) {
                    $next = $i + 3;
                } else {
                    $next = self::cssNameEnd($css, $i, $len, $name);
                    if ($next < $len && $css[$next] === '(') {
                        $raw = substr($css, $i, $next - $i);
                        $fn = strtr(self::cssDecode($raw), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
                        $opener = ')';
                        $next++;
                    }
                }
            } elseif (self::cssDigit($c) || (($c === '+' || $c === '-' || $c === '.') && self::cssNumberStarts($css, $i, $len))) {
                $number = true;
                $next = self::cssNumberEnd($css, $i, $len, $name, $start);
            } elseif ($c === '#' && $next < $len && (strpos($name, $css[$next]) !== false || self::cssEscapes($css, $next, $len))) {
                $next = self::cssNameEnd($css, $next, $len, $name);
            } elseif ($c === '@' && $next < $len && self::cssIdentStarts($css, $next, $len, $start)) {
                $next = self::cssNameEnd($css, $next, $len, $name);
            } elseif ($c === '<' && substr_compare($css, '<!--', $i, 4) === 0) {
                $next = $i + 4;
            } elseif ($c === '(' || $c === '[' || $c === '{') {
                $opener = $c === '(' ? ')' : ($c === '[' ? ']' : '}');
            }
            if ($imageSet) {
                if (!$number && !isset(self::CSS_IMAGE_SET_FUNCTIONS[$fn])) { $imageSets[$depth]['valid'] = false; }
                $imageSets[$depth]['first'] = false;
            }
            if ($fn === 'url') {
                $from = $next + strspn($css, self::CSS_SPACE, $next);
                if ($from < $len && ($css[$from] === '"' || $css[$from] === "'")) {
                    $end = self::cssStringEnd($css, $from + 1, $len, $css[$from]);
                    if ($end === $len) { return null; }
                    if ($css[$end] === $css[$from]) {
                        $next = self::cssTriviaEnd($css, $end + 1, $len);
                        if ($next === $len) { return null; }
                        if ($css[$next] === ')') {
                            $read($from + 1, $end);
                            $i = $next + 1;
                            continue;
                        }
                    } else {
                        $next = $end;
                    }
                } else {
                    list($next, $end) = self::cssUrlEnd($css, $from, $len);
                    if ($next === null) { return null; }
                    if ($end !== null) { $read($from, $end); }
                    $i = $next;
                    continue;
                }
            }
            if ($opener !== '') {
                $closers[$depth] = $opener;
                $depth++;
                if ($fn === 'image-set' || $fn === '-webkit-image-set') {
                    $imageSets[$depth] = ['id' => $i + 1, 'first' => true, 'valid' => true];
                }
            }
            $i = $next;
        }
        return $closedSets;
    }

    private static function cssTriviaEnd($css, $p, $len)
    {
        while ($p < $len) {
            $p += strspn($css, self::CSS_SPACE, $p);
            if ($p + 1 >= $len || $css[$p] !== '/' || $css[$p + 1] !== '*') { break; }
            $end = strpos($css, '*/', $p + 2);
            if ($end === false) { return $len; }
            $p = $end + 2;
        }
        return $p;
    }

    private static function cssStringEnd($css, $p, $len, $quote)
    {
        $stops = $quote . '\\' . self::CSS_NEWLINE;
        while ($p < $len) {
            $p += strcspn($css, $stops, $p);
            if ($p === $len || $css[$p] !== '\\') { break; }
            $p = self::cssEscapeEnd($css, $p, $len);
        }
        return $p;
    }

    private static function cssUrlEnd($css, $p, $len)
    {
        while ($p < $len) {
            $p += strcspn($css, self::CSS_BAD_URL, $p);
            if ($p === $len) { break; }
            $c = $css[$p];
            if ($c === ')') { return [$p + 1, $p]; }
            if (self::cssEscapes($css, $p, $len)) {
                $p = self::cssEscapeEnd($css, $p, $len);
                continue;
            }
            if (strpos(self::CSS_SPACE, $c) !== false) {
                $end = $p;
                $p += strspn($css, self::CSS_SPACE, $p);
                if ($p < $len && $css[$p] === ')') { return [$p + 1, $end]; }
            }
            while ($p < $len) {
                $p += strcspn($css, ")\\", $p);
                if ($p === $len) { break; }
                if ($css[$p] === ')') { return [$p + 1, null]; }
                $p = self::cssEscapes($css, $p, $len) ? self::cssEscapeEnd($css, $p, $len) : $p + 1;
            }
            break;
        }
        return [null, null];
    }

    private static function cssRefEdit($css, $from, $to, array $locals, array &$edits, $set = 0)
    {
        $raw = substr($css, $from, $to - $from);
        $value = self::cssDecode($raw);
        $length = strcspn($value, '#');
        $url = substr($value, 0, $length);
        if (!isset($locals[$url]) && strpos($url, '?') === $length - 1) {
            $length--;
            $url = substr($url, 0, $length);
        }
        if (isset($locals[$url])) {
            $cut = $raw === $value ? $length : self::cssDecode($raw, $length);
            $edits[] = [$from, $from + $cut, $locals[$url], $set];
        }
    }

    private static function cssDecode($raw, $limit = null)
    {
        if (strcspn($raw, "\\\0") === strlen($raw)) { return $limit ?? $raw; }
        $out = '';
        $len = strlen($raw);
        $p = 0;
        while ($p < $len && ($limit === null || strlen($out) < $limit)) {
            $run = strcspn($raw, "\\\0", $p);
            if ($run !== 0) {
                $run = $limit === null ? $run : min($run, $limit - strlen($out));
                $out .= substr($raw, $p, $run);
                $p += $run;
            } elseif ($raw[$p] === "\0") {
                $out .= "\xEF\xBF\xBD";
                $p++;
            } else {
                $end = self::cssEscapeEnd($raw, $p, $len);
                $p++;
                if ($p < $len && strpos(self::CSS_NEWLINE, $raw[$p]) === false) {
                    $hex = strspn($raw, self::CSS_HEX, $p, 6);
                    $out .= $hex !== 0 ? self::cssCodePoint(hexdec(substr($raw, $p, $hex))) : ($raw[$p] === "\0" ? "\xEF\xBF\xBD" : $raw[$p]);
                } elseif ($p === $len) {
                    $out .= "\xEF\xBF\xBD";
                }
                $p = $end;
            }
        }
        return $limit === null ? $out : $p;
    }

    private static function cssCodePoint($cp)
    {
        if ($cp === 0 || ($cp >= 0xd800 && $cp <= 0xdfff) || $cp > 0x10ffff) { return "\xEF\xBF\xBD"; }
        if ($cp < 0x80) { return chr($cp); }
        if ($cp < 0x800) { return chr(0xc0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3f)); }
        if ($cp < 0x10000) { return chr(0xe0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3f)) . chr(0x80 | ($cp & 0x3f)); }
        return chr(0xf0 | ($cp >> 18)) . chr(0x80 | (($cp >> 12) & 0x3f)) . chr(0x80 | (($cp >> 6) & 0x3f)) . chr(0x80 | ($cp & 0x3f));
    }

    private static function cssEscapes($css, $p, $len)
    {
        return $css[$p] === '\\' && ($p + 1 >= $len || strpos(self::CSS_NEWLINE, $css[$p + 1]) === false);
    }

    private static function cssEscapeEnd($css, $p, $len)
    {
        $p++;
        if ($p === $len) { return $p; }
        $hex = strspn($css, self::CSS_HEX, $p, 6);
        if ($hex === 0 && $css[$p] !== "\r") { return $p + 1; }
        $p += $hex;
        if ($p + 1 < $len && $css[$p] === "\r" && $css[$p + 1] === "\n") { return $p + 2; }
        return $p < $len && strpos(self::CSS_SPACE, $css[$p]) !== false ? $p + 1 : $p;
    }

    private static function cssIdentStarts($css, $p, $len, array $start)
    {
        if ($css[$p] === '-') {
            $p++;
            if ($p === $len) { return false; }
            if ($css[$p] === '-') { return true; }
        }
        return isset($start[$css[$p]]) || self::cssEscapes($css, $p, $len);
    }

    private static function cssNameEnd($css, $p, $len, $name)
    {
        $p += strspn($css, $name, $p);
        while ($p < $len && self::cssEscapes($css, $p, $len)) {
            $p = self::cssEscapeEnd($css, $p, $len);
            $p += strspn($css, $name, $p);
        }
        return $p;
    }

    private static function cssDigit($c)
    {
        return strpos(self::CSS_DIGITS, $c) !== false;
    }

    private static function cssNumberStarts($css, $p, $len)
    {
        if ($css[$p] === '+' || $css[$p] === '-') {
            $p++;
            if ($p === $len) { return false; }
            if (self::cssDigit($css[$p])) { return true; }
        }
        return $css[$p] === '.' && $p + 1 < $len && self::cssDigit($css[$p + 1]);
    }

    private static function cssNumberEnd($css, $p, $len, $name, array $start)
    {
        if ($css[$p] === '+' || $css[$p] === '-') { $p++; }
        $p += strspn($css, self::CSS_DIGITS, $p);
        if ($p + 1 < $len && $css[$p] === '.' && self::cssDigit($css[$p + 1])) { $p += 1 + strspn($css, self::CSS_DIGITS, $p + 1); }
        if ($p + 1 < $len && ($css[$p] === 'e' || $css[$p] === 'E')) {
            $q = $p + 1;
            if ($css[$q] === '+' || $css[$q] === '-') { $q++; }
            if ($q < $len && self::cssDigit($css[$q])) { $p = $q + strspn($css, self::CSS_DIGITS, $q); }
        }
        if ($p < $len && self::cssIdentStarts($css, $p, $len, $start)) { return self::cssNameEnd($css, $p, $len, $name); }
        return $p < $len && $css[$p] === '%' ? $p + 1 : $p;
    }

    private static function purgeSite()
    {
        if (!class_exists('wps_ic_cache_integrations')) { return false; }
        try {
            return wps_ic_cache_integrations::purgeAll(false, true, false, false, true, false, 'render-flip') !== false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function purgeKey($key)
    {
        if (!class_exists('wps_ic_cache_integrations')) { return false; }
        try {
            wps_ic_cache_integrations::purgeUrlHtml((string) $key, function_exists('wpc_plan_page_address') ? (string) wpc_plan_page_address($key) : '', ['force' => true]);
        } catch (\Throwable $e) {
            return false;
        }
        return true;
    }

    private static function purgeKeys(array $entries, &$bad)
    {
        $done = [];
        foreach ($entries as $entry) {
            foreach ($entry[2] as $key) {
                if (!isset($done[$key])) { $done[$key] = self::purgeKey($key); $bad = $bad || !$done[$key]; }
            }
        }
        $kp = [];
        $pp = [];
        $free = [];
        foreach ($entries as $entry) {
            foreach ($entry[2] as $key) {
                if (!$done[$key]) { continue 2; }
            }
            if ($entry[0] === 'kp') { $kp[] = $entry[1]; }
            elseif ($entry[0] === 'pp') { $pp[] = $entry[1]; }
            else { $free[] = $entry[1]; }
        }
        if ($kp !== [] || $pp !== []) {
            self::update(function (array &$s) use ($kp, $pp) {
                foreach ($kp as $sha) { if (isset($s['items'][$sha])) { $s['items'][$sha]['kp'] = 1; } }
                foreach ($pp as $sha) {
                    if (!isset($s['items'][$sha])) { continue; }
                    $s['items'][$sha]['pp'] = 0;
                    if ((int) $s['items'][$sha]['pm'] > 0) { $s['items'][$sha]['pm'] = time(); }
                }
            });
        }
        return array_values(array_unique($free));
    }

    private static function purgeWide(array $wide)
    {
        $pp = array_values(array_unique($wide['pp']));
        $kp = array_values(array_unique($wide['kp']));
        if ($pp === [] && $kp === [] && $wide['free'] === []) { return null; }
        $ran = self::purgeSite();
        self::update(function (array &$s) use ($ran, $pp, $kp) {
            if (!$ran) { return; }
            foreach ($kp as $sha) { if (isset($s['items'][$sha])) { $s['items'][$sha]['kp'] = 1; } }
            foreach ($pp as $sha) {
                if (!isset($s['items'][$sha])) { continue; }
                $s['items'][$sha]['pp'] = 0;
                if ((int) $s['items'][$sha]['pm'] > 0) { $s['items'][$sha]['pm'] = time(); }
            }
        });
        return $ran;
    }

    private static function purgeRun(array $wide)
    {
        $queued = $wide['pg'] !== [] || $wide['pp'] !== [] || $wide['kp'] !== [] || $wide['free'] !== [];
        if (!$queued || (int) self::load()['pn'] > time()) { return []; }
        $bad = false;
        $freed = self::purgeKeys($wide['pg'], $bad);
        $ran = self::purgeWide($wide);
        if ($ran === true) { $freed = array_merge($freed, $wide['free']); }
        elseif ($ran === false) { $bad = true; }
        self::update(function (array &$s) use ($bad) {
            if ($bad) {
                $s['pf'] = (int) $s['pf'] + 1;
                $s['pn'] = time() + min(self::PURGE_RETRY_MAX, self::PURGE_RETRY * (1 << min(4, (int) $s['pf'] - 1)));
                return;
            }
            $s['pf'] = 0;
            $s['pn'] = 0;
        });
        return $freed;
    }

    public static function enabled()
    {
        return (class_exists('wps_ic_atf_observation') && wps_ic_atf_observation::planOn() && function_exists('wpc_plan_killed') && !wpc_plan_killed('own_host') && array_filter(self::load()['items'], function ($rec) { return $rec['kind'] === 'own' && $rec['type'] === 'script'; }) !== [])
            || class_exists('wps_ic_plan_envelope') && array_intersect(['copy', 'asset', 'when'], wps_ic_plan_envelope::verbs()) !== [];
    }

    public static function backoff($tries, $retry, $permanent)
    {
        if ($retry > 0) { return $retry; }
        $base = $permanent ? 21600 : min(3600, 60 * (1 << min(6, max(0, $tries))));
        return (int) round($base * (0.8 + mt_rand(0, 40) / 100));
    }

    public static function run($inCron = false, $kitStage = '')
    {
        if (self::dir() === '') { return 'no_store'; }
        $on = self::enabled();
        $kits = self::kitWaiting();
        if (!$on && !$kits) { return 'off'; }
        $locked = function_exists('wpc_worker_lock');
        if ($locked && !wpc_worker_lock(self::LOCK, 0)) { return 'busy'; }
        try {
            if ($kitStage !== '' && (!$kits || !in_array($kitStage, array_column(self::kitLoad()['kits'], 'st'), true))) { return 'off'; }
            if ($on) {
                $out = self::drain();
            } else {
                $out = 'off';
                self::sweepTmp(time());
                if ((int) self::load()['sched'] !== 0) { self::update(function (array &$s) { $s['sched'] = 0; }); }
            }
            if ($kits) {
                self::kitRun();
                self::kitSweep();
            }
            return $out;
        } finally {
            if ($locked) { wpc_worker_unlock(self::LOCK); }
        }
    }

    private static function drain()
    {
        $now = time();
        $deadline = microtime(true) + self::RUN_SECONDS;
        $fetches = 0;
        $killed = self::killed();
        self::sweepTmp($now);
        $wide = ['pp' => [], 'kp' => [], 'free' => [], 'pg' => []];
        $state = self::load();
        foreach ($state['items'] as $sha => $rec) {
            $kill = in_array($sha, $killed, true) && (int) $rec['kp'] === 0;
            $pend = (int) $rec['pp'] === 1;
            if (!$kill && !$pend) { continue; }
            if (!empty($rec['pw'])) {
                if ($kill) { $wide['kp'][] = $sha; }
                if ($pend) { $wide['pp'][] = $sha; }
                continue;
            }
            if ($kill) { $wide['pg'][] = ['kp', $sha, $rec['pages']]; }
            if ($pend) { $wide['pg'][] = ['pp', $sha, $rec['pages']]; }
        }
        self::sweep($now, $wide);
        $state = self::load();
        $due = [];
        foreach ($state['items'] as $sha => $rec) {
            if ($rec['kind'] === 'dep' || ($rec['kind'] === 'own' && ($rec['type'] !== 'script' || wpc_plan_killed('own_host'))) || (int) $rec['pm'] > 0 || in_array($sha, $killed, true)) { continue; }
            $landed = self::path($sha, (string) $rec['ext']) !== null;
            if (!$landed && (int) $rec['next'] <= $now) { $due[$sha] = (int) $rec['t0']; }
            elseif ($landed && in_array($rec['kind'], ['copy', 'own'], true) && $now - (int) $rec['checked'] >= self::RECHECK && (int) $rec['next'] <= $now) { $due[$sha] = (int) $rec['checked']; }
        }
        asort($due);
        foreach (array_keys($due) as $sha) {
            if ($fetches >= self::RUN_FETCHES || microtime(true) > $deadline) { break; }
            $rec = self::load()['items'][$sha] ?? null;
            if (!is_array($rec)) { continue; }
            $recheck = self::path($sha, (string) $rec['ext']) !== null;
            $fetches += 1 + ($recheck ? 0 : count($rec['deps']));
            $res = self::land($sha, $rec, $recheck);
            $at = time();
            $purge = false;
            self::update(function (array &$s) use ($sha, $res, $recheck, $at, &$purge) {
                if (!isset($s['items'][$sha])) { return; }
                $r = &$s['items'][$sha];
                if ($res['r'] === '') {
                    $purge = !$recheck || ($r['kind'] === 'own' && ($r['hashes'] ?? []) !== ($res['hashes'] ?? []));
                    if (isset($res['hashes'])) { $r['hashes'] = $res['hashes']; }
                    $r['r'] = '';
                    $r['ext'] = $res['ext'];
                    if (isset($res['imm'])) { $r['imm'] = (int) $res['imm']; }
                    $r['tl'] = $recheck ? $r['tl'] : $at;
                    $r['checked'] = $at;
                    $r['tries'] = 0;
                    $r['next'] = 0;
                    if ($purge) { $r['pp'] = 1; }
                    return;
                }
                $r['tries'] = (int) $r['tries'] + 1;
                $permanent = !in_array($res['r'], ['timeout', 'http_5xx', 'dns', 'store_failed'], true);
                $r['next'] = $at + self::backoff((int) $r['tries'], (int) $res['retry'], $permanent);
                if ($recheck && $r['kind'] !== 'own' && $res['r'] !== 'upstream_changed') { return; }
                if ($recheck) {
                    $r['tl'] = 0;
                    $r['checked'] = $at;
                    $r['pm'] = $r['kind'] === 'own' ? 0 : $at;
                    $r['pp'] = 1;
                    $purge = true;
                }
                $r['r'] = $res['r'];
            });
            if (!$purge) { continue; }
            $now_rec = self::load()['items'][$sha] ?? $rec;
            if (!empty($now_rec['pw'])) { $wide['pp'][] = $sha; }
            else { $wide['pg'][] = ['pp', $sha, $now_rec['pages']]; }
        }
        $freed = self::purgeRun($wide);
        self::release(array_values(array_unique($freed)), time());
        $next = 0;
        $pn = (int) self::load()['pn'];
        foreach (self::load()['items'] as $sha => $rec) {
            if ($rec['kind'] === 'dep' || ($rec['kind'] === 'own' && $rec['type'] !== 'script')) { continue; }
            if ((int) $rec['pp'] === 1 || (in_array($sha, $killed, true) && (int) $rec['kp'] === 0)) { $at = $pn > time() ? $pn : time() + self::PURGE_RETRY; }
            elseif ((int) $rec['pm'] > 0) { $at = (int) $rec['pm'] + self::DELETE_GAP; if ($at <= time() && $pn > time()) { $at = $pn; } }
            else {
                $landed = self::path($sha, (string) $rec['ext']) !== null;
                $at = $landed ? (in_array($rec['kind'], ['copy', 'own'], true) ? max((int) $rec['checked'] + self::RECHECK, (int) $rec['next']) : (int) $rec['seen'] + self::RETAIN) : max((int) $rec['next'], time() + 5);
            }
            $next = $next === 0 ? $at : min($next, $at);
        }
        self::update(function (array &$s) { $s['sched'] = 0; });
        if ($next > 0) { self::schedule(max($next, time() + 5)); }
        return 'ok';
    }

    private static function sweepTmp($now)
    {
        $dir = self::dir();
        foreach ((array) @scandir($dir) as $entry) {
            if (strncmp((string) $entry, self::TMP_PREFIX, strlen(self::TMP_PREFIX)) === 0 && $now - (int) @filemtime($dir . $entry) >= self::TMP_AGE) { @unlink($dir . $entry); }
        }
    }

    private static function sweep($now, array &$wide)
    {
        $state = self::load();
        $mark = [];
        $free = [];
        foreach ($state['items'] as $sha => $rec) {
            if ($rec['kind'] === 'dep') { continue; }
            $expired = $now - (int) $rec['seen'] >= self::RETAIN;
            if ((int) $rec['pm'] > 0) {
                if ((int) $rec['pp'] === 0 && $now - (int) $rec['pm'] >= self::DELETE_GAP) { $free[] = $sha; }
            } elseif ($expired) {
                $name = self::name($sha, (string) $rec['ext']);
                if ($name === '' || !@is_file(self::dir() . $name)) { $free[] = $sha; } else { $mark[$sha] = $rec; }
            }
        }
        foreach ($mark as $sha => $rec) {
            $done = false;
            self::update(function (array &$s) use ($sha, $now, &$done) {
                $r = $s['items'][$sha] ?? null;
                if (!is_array($r) || (int) $r['pm'] > 0 || $now - (int) $r['seen'] < self::RETAIN) { return; }
                $s['items'][$sha]['pm'] = $now;
                $s['items'][$sha]['pp'] = 1;
                $s['items'][$sha]['tl'] = 0;
                $done = true;
            });
            if (!$done) { continue; }
            $marked = self::load()['items'][$sha] ?? $rec;
            if (!empty($marked['pw'])) { $wide['pp'][] = $sha; }
            else { $wide['pg'][] = ['pp', $sha, $marked['pages']]; }
        }
        $ready = [];
        foreach ($free as $sha) {
            $rec = self::load()['items'][$sha] ?? null;
            if (!is_array($rec)) { continue; }
            $name = self::name($sha, (string) $rec['ext']);
            if ($name === '' || !@is_file(self::dir() . $name)) { $ready[] = $sha; }
            elseif (!empty($rec['pw'])) { $wide['free'][] = $sha; }
            else { $wide['pg'][] = ['free', $sha, $rec['pages']]; }
        }
        self::release($ready, $now);
    }

    private static function release(array $free, $now)
    {
        if ($free === []) { return; }
        self::update(function (array &$s) use ($free, $now) {
            foreach ($free as $sha) {
                $rec = $s['items'][$sha] ?? null;
                if (!is_array($rec) || $rec['kind'] === 'dep') { continue; }
                $expired = $now - (int) $rec['seen'] >= self::RETAIN;
                if ((int) $rec['pm'] > 0 && ((int) $rec['pp'] !== 0 || $now - (int) $rec['pm'] < self::DELETE_GAP)) { continue; }
                if ((int) $rec['pm'] === 0 && !$expired) { continue; }
                $name = self::name($sha, (string) $rec['ext']);
                if ($name !== '') { @unlink(self::dir() . $name); }
                if (!$expired) {
                    $s['items'][$sha]['pm'] = 0;
                    $s['items'][$sha]['ext'] = '';
                    continue;
                }
                unset($s['items'][$sha]);
                foreach ($rec['deps'] as $dep) {
                    if (!isset($s['items'][$dep['sha']])) { continue; }
                    $s['items'][$dep['sha']]['parents'] = array_values(array_diff($s['items'][$dep['sha']]['parents'], [$sha]));
                    if ($s['items'][$dep['sha']]['kind'] === 'dep' && $s['items'][$dep['sha']]['parents'] === []) {
                        $dname = self::name($dep['sha'], (string) $s['items'][$dep['sha']]['ext']);
                        if ($dname !== '') { @unlink(self::dir() . $dname); }
                        unset($s['items'][$dep['sha']]);
                    }
                }
            }
        });
    }

    const KIT_STATE_FILE = '.htplan-kit-state.php';
    const KIT_LOCK_FILE = '.htplan-kit-lock';
    const KIT_DIR = 'k';
    const KIT_CAP = 8;
    const KIT_FETCHES = 17;
    const KIT_SECONDS = 20;
    const KIT_STAGE = 'tmp-';
    const KIT_RETRY = ['timeout', 'http_5xx', 'dns', 'store_failed', 'deadline', 'unauthorized'];
    const KIT_STYLE_RETRIES = 3;
    const KIT_WAKE = 60;
    const KIT_QUERIES = 4;

    public static function kitAuthorized($url, array $pages, $via = null)
    {
        return self::kitAuth($url, $pages, $via) === true;
    }

    private static function kitAuth($url, array $pages, $via = null)
    {
        if (!self::validUrl($url) || $pages === [] || !defined('WPC_POLICY_OPTION')
            || !function_exists('wpc_policy_opt_fresh') || !function_exists('wpc_policy')
            || !function_exists('wpc_policy_cohort') || !function_exists('wpc_plan_killed')
            || !class_exists('wps_ic_atf_observation') || !method_exists('wps_ic_atf_observation', 'ownHostPlanAt')
            || !class_exists('wps_ic_plan_rules') || !method_exists('wps_ic_plan_rules', 'allowsKitSheet')) {
            return false;
        }
        $options = [WPC_POLICY_OPTION, 'wpc_plan_kill_signal'];
        $stored = function_exists('wpc_delivery_stored_options') ? wpc_delivery_stored_options($options) : null;
        foreach ($options as $name) {
            $fresh = wpc_policy_opt_fresh($name, null);
            if ($stored !== null && $fresh !== ($stored[$name] ?? null)) { return null; }
        }
        wpc_policy(true);
        if (wpc_policy_cohort('plan_kit_store') !== 1 || wpc_plan_killed('own_host')
            || in_array(hash('sha256', 'kit:' . $url), self::killed(), true)
            || (!wps_ic_atf_observation::planOn('mobile') && !wps_ic_atf_observation::planOn('desktop'))) {
            return false;
        }
        return self::kitLanePages($url, $pages, $via)->valid();
    }

    private static function kitLanePages($url, array $pages, $via)
    {
        foreach ($pages as $page) {
            foreach (wps_ic_atf_observation::ownHostPlanAt($page) as $rule) {
                if (wps_ic_plan_rules::allowsKitSheet($rule, $url, $via)) { yield $page; break; }
            }
        }
    }

    private static function kitPathSegments($sheetPath)
    {
        if (!is_string($sheetPath) || strlen($sheetPath) > 1024 || strpos($sheetPath, '//') !== false
            || preg_match('#^/[A-Za-z0-9._~/-]+\.css$#iD', $sheetPath) !== 1) {
            return null;
        }
        $segs = explode('/', substr($sheetPath, 1));
        foreach ($segs as $seg) {
            if ($seg === '' || $seg[0] === '.' || strlen($seg) > 100) { return null; }
        }
        return $segs;
    }

    public static function kitRefs($css, $sheetPath, &$literals = null)
    {
        if (!is_string($css) || $css === '' || strpos($css, "\0") !== false) { return [null, 'invalid', []]; }
        $sheetSegs = self::kitPathSegments($sheetPath);
        if ($sheetSegs === null) { return [null, 'sheet_path', []]; }
        $hasBom = strncmp($css, "\xEF\xBB\xBF", 3) === 0;
        $hasCharset = !$hasBom && preg_match('/\A@charset "[uU][tT][fF]-8";/', $css) === 1;
        if (preg_match('/[\x80-\xFF]/', $css) === 1 && ((!$hasBom && !$hasCharset) || preg_match('//u', $css) !== 1)) {
            return [null, 'encoding', []];
        }
        $body = $hasBom ? substr($css, 3) : $css;
        if (stripos($body, '@import') !== false) { return [null, 'import', []]; }
        if (preg_match('/(?<![A-Za-z0-9_])(?:image-set|image|src)\(/i', $body) === 1) { return [null, 'url_func', []]; }
        $rawUrls = preg_match_all('/url\(/i', $body);
        $seenCase = [];
        $prefix = '';
        foreach ($sheetSegs as $seg) {
            $prefix .= '/' . $seg;
            $seenCase[strtolower($prefix)] = $prefix;
        }
        $sheetDir = array_slice($sheetSegs, 0, -1);
        $token = <<<'CSS'
~\G(?:
    (?<comment>/\*.*?(?:\*/|\z))
  | (?<url>(?<![A-Za-z0-9_-])url\([\t\n\f\r ]*(?:"(?<ud>[^"\\\r\n\f]*+)"|'(?<us>[^'\\\r\n\f]*+)'|(?<ub>[^"'()\\\s]++))[\t\n\f\r ]*\))
  | (?<string>"(?:[^"\\\r\n\f]++|\\[^\r\n\f])*+"|'(?:[^'\\\r\n\f]++|\\[^\r\n\f])*+')
  | (?<bad>["'\\])
  | (?<plain>(?:[^"'\\\/u]++|\/(?!\*)|u(?!rl\())++)
)~isx
CSS;
        $at = 0;
        $len = strlen($body);
        $extracted = 0;
        $byPath = [];
        $refs = [];
        $external = [];
        while ($at < $len) {
            if (preg_match($token, $body, $m, PREG_UNMATCHED_AS_NULL, $at) !== 1) { return [null, 'url_syntax', []]; }
            $at += strlen($m[0]);
            if ($m['plain'] !== null || $m['string'] !== null) { continue; }
            if ($m['comment'] !== null) {
                if (strlen($m['comment']) < 4 || substr($m['comment'], -2) !== '*/') { return [null, 'comment', []]; }
                if (strpos($m['comment'], '\\') !== false) { return [null, 'backslash', []]; }
                continue;
            }
            if ($m['bad'] !== null) { return [null, $m['bad'] === '\\' ? 'backslash' : 'string', []]; }
            $extracted++;
            $raw = $m['ud'] !== null ? $m['ud'] : ($m['us'] !== null ? $m['us'] : $m['ub']);
            if (preg_match('/^data:/i', $raw) === 1) { continue; }
            if ($raw === '' || preg_match('/[\x00-\x20\x7f]/', $raw) === 1) { return [null, 'ref_syntax', []]; }
            if (preg_match('~^(?:https?:)?//[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?)*(?::[0-9]{1,5})?(?:/|\?|#|$)~i', $raw) === 1) {
                $external[] = $raw;
                continue;
            }
            if ($raw[0] === '/') { return [null, 'root_relative', []]; }
            $parts = explode('?', explode('#', $raw, 2)[0], 2);
            $refPath = $parts[0];
            $query = $parts[1] ?? '';
            while (strncmp($refPath, './', 2) === 0) { $refPath = substr($refPath, 2); }
            if ($refPath === '') { return [null, 'ref_syntax', []]; }
            if ($query !== '' && preg_match('/[^\x21-\x7e]/', $query) === 1) { return [null, 'ref_chars', []]; }
            if (strpos($refPath, '%') !== false) { return [null, 'percent', []]; }
            if (strpos($refPath, '//') !== false) { return [null, 'double_slash', []]; }
            if (preg_match('#^[A-Za-z0-9._~/-]+$#D', $refPath) !== 1) { return [null, 'ref_chars', []]; }
            $stack = $sheetDir;
            foreach (explode('/', $refPath) as $seg) {
                if ($seg === '..') {
                    if ($stack === []) { return [null, 'escape_root', []]; }
                    array_pop($stack);
                    continue;
                }
                if ($seg === '' || $seg[0] === '.' || strlen($seg) > 100) { return [null, 'segment', []]; }
                $stack[] = $seg;
            }
            if ($stack === [] || preg_match('~\.(?:woff2|woff|ttf|otf|eot|svg|png|jpe?g|gif|webp|avif)$~iD', $stack[count($stack) - 1]) !== 1) {
                return [null, 'ext', []];
            }
            $resolved = '';
            foreach ($stack as $seg) {
                $resolved .= '/' . $seg;
                $lower = strtolower($resolved);
                if (isset($seenCase[$lower]) && $seenCase[$lower] !== $resolved) { return [null, 'case_conflict', []]; }
                $seenCase[$lower] = $resolved;
            }
            if (strpos($resolved, '..') !== false || strpos($query, '..') !== false) { return [null, 'dotdot', []]; }
            $byPath[$resolved][$query] = true;
            if (count($byPath) > self::DEPS_MAX || count($byPath[$resolved]) > self::KIT_QUERIES) { return [null, 'too_many', []]; }
            $refs[$resolved . '?' . $query] = $query === '' ? $resolved : $resolved . '?' . $query;
            if ($literals !== null) { $literals[$raw] = $resolved; }
        }
        if ($extracted !== $rawUrls) { return [null, 'url_count', []]; }
        return [array_values($refs), null, array_values(array_unique($external))];
    }

    private static function kitStyleRefs($css, $sheetPath, $origin, &$miss = 0)
    {
        $quoted = <<<'CSS'
/\*.*?\*/|"(?:[^"\\]++|\\.)*+"|'(?:[^'\\]++|\\.)*+'
CSS;
        $space = '(?:[\t\n\f\r ]++|/\*.*?\*/)*+';
        $face = "~(?:$quoted)(*SKIP)(*F)|(?<![\w-])@font-face{$space}\{((?:$quoted|[^{}\"'/]++|/(?!\*))*+)\}~is";
        $parens = "\((?:$quoted|[^()\"'/]++|/(?!\*))*+\)";
        $src = "~(?:$quoted)(*SKIP)(*F)|(?:^|;){$space}src{$space}:{$space}((?:$quoted|$parens|[^();\"'/]++|/(?!\*))*+)(?=;|$)~is";
        if (!preg_match_all($face, $css, $faces)) { return []; }
        $urls = [];
        foreach ($faces[1] as $body) {
            if (!preg_match_all($src, $body, $found)) { continue; }
            $literals = [];
            [$refs, , $external] = self::kitRefs(end($found[1]), $sheetPath, $literals);
            if ($refs === null) { $miss++; continue; }
            foreach ($literals as $raw => $path) { $urls[] = $origin . $path . (strpbrk($raw, '?#') ?: ''); }
            foreach ($external as $url) { $urls[] = $url; }
        }
        $out = [];
        foreach ($urls as $url) {
            $ref = explode('#', substr($url, strlen($origin)), 2)[0];
            $path = explode('?', $ref, 2)[0];
            if (strpos($url, $origin . '/') !== 0 || !self::validUrl($origin . $ref) || strpbrk($url, "<>\"'") !== false || strpos($ref, '..') !== false
                || !preg_match('#^/(?:[A-Za-z0-9_~-][A-Za-z0-9._~-]{0,99}/)*[A-Za-z0-9_~-][A-Za-z0-9._~-]*\.(?:woff2?|ttf|otf|eot)$#iD', $path)) { continue; }
            $out[$url] = $ref === $path . '?' ? $path : $ref;
        }
        return $out;
    }

    public static function kitWorkerRefs($css, $url, array $pages, $includeStyle = true)
    {
        $path = self::kitSheetPath($url);
        $link = self::kitLanePages($url, $pages, '')->valid();
        [$refs, $why] = $link ? self::kitRefs($css, $path) : [[], null];
        $style = $includeStyle && self::kitLanePages($url, $pages, 'style')->valid();
        return [$refs, $why, $style ? self::kitStyleRefs($css, $path, 'https://' . parse_url($url, PHP_URL_HOST)) : [], $link];
    }

    public static function kitDir()
    {
        $dir = self::dir();
        return $dir === '' ? '' : $dir . self::KIT_DIR . '/';
    }

    public static function kitKey($url)
    {
        return substr(hash('sha256', (string) $url), 0, 16);
    }

    private static function kitSheetPath($url)
    {
        if (!self::validUrl($url)) { return null; }
        $p = parse_url($url);
        $host = (string) ($p['host'] ?? '');
        if ($host === '' || $host !== strtolower($host) || isset($p['port'])) { return null; }
        $path = (string) ($p['path'] ?? '');
        return self::kitPathSegments($path) !== null ? $path : null;
    }

    private static function kitHashes($bytes)
    {
        $hashes = [];
        foreach (['sha256', 'sha384', 'sha512'] as $algo) { $hashes[$algo] = base64_encode(hash($algo, $bytes, true)); }
        return $hashes;
    }

    private static function kitBlank($url, $now)
    {
        return [
            'url' => $url, 'path' => (string) parse_url($url, PHP_URL_PATH),
            'ask' => [], 'aw' => 0, 'emit' => [], 'ew' => 0,
            'ver' => '', 'refs' => [], 'hashes' => [],
            'link' => null, 'link_ver' => '', 'style' => [], 'style_r' => 'style_none', 'style_miss' => 0,
            'want' => 0, 'lane_next' => 0, 'style_tries' => 0, 'style_fp' => 0,
            'r' => 'pending', 'tl' => 0, 'seen' => $now, 'checked' => 0, 'next' => 0, 'tries' => 0,
            'old' => [], 'pq' => [], 'pw' => 0,
        ];
    }

    private static function kitRead($file)
    {
        $out = ['kits' => [], 'pf' => 0, 'pn' => 0];
        clearstatcache(true, $file);
        if (!@file_exists($file) && !@is_link($file)) { return [$out, true]; }
        $raw = @file_get_contents($file);
        $json = is_string($raw) && $raw !== '' ? json_decode(self::unguard($raw), true) : null;
        if (!is_array($json) || !isset($json['kits']) || !is_array($json['kits'])) { return [$out, false]; }
        $out['pf'] = (int) ($json['pf'] ?? 0);
        $out['pn'] = (int) ($json['pn'] ?? 0);
        foreach ($json['kits'] as $key => $rec) {
            $key = (string) $key;
            if (preg_match('/^[a-f0-9]{16}$/D', $key) !== 1) { continue; }
            if (!is_array($rec)) { return [['kits' => [], 'pf' => 0, 'pn' => 0], false]; }
            $out['kits'][$key] = $rec + self::kitBlank('', 0);
        }
        return [$out, true];
    }

    public static function kitLoad()
    {
        $dir = self::dir();
        return $dir === '' ? ['kits' => [], 'pf' => 0, 'pn' => 0] : self::kitRead($dir . self::KIT_STATE_FILE)[0];
    }

    public static function kitUpdate(callable $mutate)
    {
        $dir = self::dir();
        if ($dir === '' || (!@is_dir($dir) && !@mkdir($dir, 0755, true) && !@is_dir($dir))) { return false; }
        $lock = @fopen($dir . self::KIT_LOCK_FILE, 'c');
        if (!$lock) { return false; }
        if (!flock($lock, LOCK_EX)) { fclose($lock); return false; }
        $file = $dir . self::KIT_STATE_FILE;
        list($s, $readable) = self::kitRead($file);
        $ok = false;
        if ($readable) {
            $before = $s;
            $mutate($s);
            $ok = true;
            if ($s !== $before) {
                $body = self::STATE_GUARD . json_encode($s);
                $tmp = $dir . self::TMP_PREFIX . bin2hex(random_bytes(8)) . '.php';
                $ok = @file_put_contents($tmp, $body) === strlen($body);
                if ($ok) { @chmod($tmp, 0644); }
                $ok = $ok && @rename($tmp, $file);
                if (!$ok) { @unlink($tmp); }
            }
        }
        flock($lock, LOCK_UN);
        fclose($lock);
        return $ok;
    }

    public static function kitAsk($url, $page, $now = null, $via = '')
    {
        if (!is_string($page) || $page === '') { return false; }
        $sheetPath = self::kitSheetPath($url);
        if ($sheetPath === null || !self::kitAuthorized($url, [$page])) { return false; }
        $now = $now === null ? time() : (int) $now;
        $key = self::kitKey($url);
        $state = self::kitLoad();
        $rec = $state['kits'][$key] ?? null;
        if (!is_array($rec) && count($state['kits']) >= self::KIT_CAP) { return false; }
        if (is_array($rec) && $rec['url'] !== $url) { return false; }
        $lane = $via === 'style' ? 2 : 1;
        $stale = !is_array($rec) || !((int) $rec['want'] & $lane)
            || (isset($rec['ask'][$page]) && $now - (int) $rec['ask'][$page] >= self::SEEN_GAP)
            || (!isset($rec['ask'][$page]) && (count($rec['ask']) < self::PAGES_MAX || empty($rec['aw']) || $now - (int) $rec['seen'] >= self::SEEN_GAP));
        if (!$stale) { return true; }
        $admitted = false;
        $wake = false;
        $saved = self::kitUpdate(function (array &$s) use ($key, $url, $sheetPath, $page, $now, $lane, &$admitted, &$wake) {
            $rec = $s['kits'][$key] ?? null;
            if (!is_array($rec)) {
                if (count($s['kits']) >= self::KIT_CAP) { return; }
                $rec = self::kitBlank($url, $now);
                $rec['path'] = $sheetPath;
            } elseif ($rec['url'] !== $url) {
                return;
            }
            if (isset($rec['ask'][$page])) {
                if ($now - (int) $rec['ask'][$page] >= self::SEEN_GAP) {
                    $rec['ask'][$page] = $now;
                    $rec['seen'] = $now;
                }
            } elseif (count($rec['ask']) < self::PAGES_MAX) {
                $rec['ask'][$page] = $now;
                $rec['seen'] = $now;
            } elseif (!($rec['want'] & $lane)) {
                $rec['ask'][$page] = $now;
                $rec['aw'] = 1;
                $rec['seen'] = $now;
            } elseif (empty($rec['aw']) || $now - (int) $rec['seen'] >= self::SEEN_GAP) {
                $rec['aw'] = 1;
                $rec['seen'] = $now;
            }
            if (!($rec['want'] & $lane) && (int) $rec['checked'] > 0 && ($lane === 2 || $rec['link'] === 0)) {
                $rec['lane_next'] = $now;
                $wake = true;
            }
            $rec['want'] |= $lane;
            $s['kits'][$key] = $rec;
            $admitted = true;
        });
        if ($saved && $wake) { self::schedule($now + self::KIT_WAKE, $now); }
        return $saved && $admitted;
    }

    private static function kitPublished($key, $url, $sheetPath, array $rec, $type = 'css')
    {
        $ver = (string) ($rec['ver'] ?? '');
        if (preg_match('/^[a-f0-9]{16}$/D', $ver) !== 1 || ($rec['r'] ?? 'pending') !== ''
            || ($type === 'css' && ($rec['link'] ?? 1) !== 1)
            || (int) ($rec['tl'] ?? 0) <= 0 || time() - (int) ($rec['checked'] ?? 0) >= self::RECHECK) {
            return null;
        }
        $kitDir = self::kitDir();
        $prefix = self::prefix();
        if ($kitDir === '' || $prefix === '' || $prefix[0] !== '/' || substr($prefix, 0, 2) === '//' || strpos($prefix, '\\') !== false) { return null; }
        $baseDir = $kitDir . $key . '/' . $ver;
        $file = $baseDir . $sheetPath;
        $bytes = @file_get_contents($file, false, null, 0, self::COPY_BYTES + 1);
        if (!is_string($bytes) || strlen($bytes) > self::COPY_BYTES) { return null; }
        $hashes = self::kitHashes($bytes);
        if ($hashes !== ($rec['hashes'] ?? [])) { return null; }
        $basePrefix = $prefix . '/' . self::KIT_DIR . '/' . $key . '/' . $ver;
        $origin = 'https://' . parse_url($url, PHP_URL_HOST);
        $maps = [];
        $refs = is_array($rec['refs'] ?? null) ? $rec['refs'] : [];
        if ($type === 'style') {
            $refs = array_merge($refs, (array) ($rec['style'] ?? []));
            foreach (self::kitStyleRefs($bytes, $sheetPath, $origin) as $font => $ref) {
                $diskRel = explode('?', $ref, 2)[0];
                $fontFile = $baseDir . $diskRel;
                clearstatcache(true, $fontFile);
                if (!in_array($ref, $refs, true) || !@is_file($fontFile)) { continue; }
                $maps[$font] = ['via' => 'style', 'path' => $basePrefix . $diskRel];
            }
            if ($maps === []) { return null; }
            return ['maps' => $maps];
        }
        foreach ($refs as $ref) {
            if (!is_string($ref) || $ref === '' || $ref[0] !== '/' || strpos($ref, '..') !== false || strpos($ref, "\0") !== false) {
                return null;
            }
            $diskRel = explode('?', $ref, 2)[0];
            if (!@is_file($baseDir . $diskRel)) { return null; }
            $maps[$origin . $ref] = $basePrefix . $ref;
        }
        return ['url' => $basePrefix . $sheetPath, 'file' => $file, 'hashes' => $hashes, 'maps' => $maps];
    }

    public static function kit($url, $type, $page = '')
    {
        if (!in_array($type, ['css', 'style'], true) || !is_string($page)) { return null; }
        $sheetPath = self::kitSheetPath($url);
        if ($sheetPath === null) { return null; }
        $key = self::kitKey($url);
        $rec = self::kitLoad()['kits'][$key] ?? null;
        if (!is_array($rec) || $rec['url'] !== $url) { return null; }
        $pages = $page !== '' ? [$page] : array_keys(is_array($rec['ask']) ? $rec['ask'] : []);
        if (!self::kitAuthorized($url, $pages)) { return null; }
        $out = self::kitPublished($key, $url, $sheetPath, $rec, $type);
        if ($out === null || $page === '') { return $out; }
        $emit = is_array($rec['emit']) ? $rec['emit'] : [];
        $now = time();
        $needEmit = !isset($emit[$page]) && (count($emit) < self::PAGES_MAX || empty($rec['ew']));
        if (!$needEmit) { return $out; }
        $lockedOut = null;
        $saved = self::kitUpdate(function (array &$s) use ($key, $url, $sheetPath, $type, $page, $now, &$lockedOut) {
            $cur = $s['kits'][$key] ?? null;
            if (!is_array($cur) || $cur['url'] !== $url) { return; }
            $checked = self::kitPublished($key, $url, $sheetPath, $cur, $type);
            if ($checked === null) { return; }
            if (!isset($cur['emit'][$page])) {
                if (count($cur['emit']) < self::PAGES_MAX) { $cur['emit'][$page] = $now; }
                else { $cur['ew'] = 1; }
            }
            $s['kits'][$key] = $cur;
            $lockedOut = $checked;
        });
        return $saved ? $lockedOut : null;
    }

    private static function kitWaiting()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('plan_kit_store') === 1
            && self::kitDir() !== '' && (@file_exists(self::dir() . self::KIT_STATE_FILE) || @is_dir(self::kitDir()));
    }

    private static function kitStage($name)
    {
        return is_string($name) && preg_match('/^' . self::KIT_STAGE . '[a-f0-9]{16}$/D', $name) === 1;
    }

    private static function kitDue(array $rec)
    {
        $due = $rec['ver'] !== '' && !in_array($rec['r'], self::KIT_RETRY, true) ? (int) $rec['checked'] + self::RECHECK : 0;
        if ($rec['lane_next'] > 0) { $due = min($due, (int) $rec['lane_next']); }
        return max($due, (int) $rec['next']);
    }

    private static function kitRun()
    {
        if (!function_exists('wpc_pl_sched')) { return; }
        $state = self::kitLoad();
        if ($state['kits'] === []) { return; }
        $now = time();
        $deadline = microtime(true) + self::KIT_SECONDS;
        $order = [];
        foreach ($state['kits'] as $key => $rec) {
            $key = (string) $key;
            if (self::kitKey($rec['url']) !== $key || self::kitDue($rec) > $now || self::kitStage($rec['st'] ?? '')) { continue; }
            if ($rec['ver'] !== '' || (array) $rec['ask'] !== []) { $order[$key] = (int) ($rec['next'] ?: $rec['lane_next']); }
        }
        uksort($order, function ($a, $b) use ($order) { return [$order[$a], (string) $a] <=> [$order[$b], (string) $b]; });
        foreach (array_keys($order) as $key) {
            $key = (string) $key;
            $rec = $state['kits'][$key];
            $pages = self::kitPages($rec);
            if (!self::kitAuthorized($rec['url'], $pages)) { continue; }
            $stageName = self::KIT_STAGE . bin2hex(random_bytes(8));
            $marked = false;
            $saved = self::kitUpdate(function (array &$s) use ($key, $rec, $stageName, $now, &$marked) {
                $cur = $s['kits'][$key] ?? null;
                if (!is_array($cur) || $cur['url'] !== $rec['url']) { return; }
                $cur['tries'] = (int) $cur['tries'] + 1;
                $cur['next'] = $now + self::backoff((int) $cur['tries'], 0, false);
                $cur['st'] = $stageName;
                $s['kits'][$key] = $cur;
                $marked = true;
            });
            if (!$saved || !$marked) { return; }
            $res = wpc_pl_sched(time() + self::KIT_WAKE, self::HOOK, [$stageName])
                ? self::kitLand($key, $rec, $stageName, $deadline) : ['r' => 'store_failed'];
            $at = time();
            $stage = self::kitDir() . $key . '/' . $stageName;
            $cleared = false;
            $saved = self::kitUpdate(function (array &$s) use ($key, $rec, $res, $at, $stage, $stageName, &$cleared) {
                $cur = $s['kits'][$key] ?? null;
                if (!is_array($cur) || $cur['url'] !== $rec['url'] || ($cur['st'] ?? '') !== $stageName) { return; }
                if ($res['r'] === '') { $res['r'] = self::kitPromote($stage, $key, $res); }
                $cleared = self::kitRemove($stage);
                if ($cleared) { unset($cur['st']); }
                $early = $rec['lane_next'] > 0 && $rec['checked'] + self::RECHECK > $at;
                if ($cur['lane_next'] === $rec['lane_next']) { $cur['lane_next'] = 0; }
                $newWants = $cur['want'] & ~$rec['want'];
                if ($newWants) { $cur['lane_next'] = $at; }
                if (!$early) { $cur['style_tries'] = 0; }
                if (isset($res['style_miss'])) {
                    $cur['style_miss'] = $res['style_miss'];
                    $cur['style_r'] = $res['style'] === [] ? 'style_none' : '';
                    if ($res['retry'] && $cur['style_tries'] < self::KIT_STYLE_RETRIES && !$cur['lane_next']) {
                        $cur['lane_next'] = $at + self::backoff((int) $cur['style_tries']++, 0, false);
                    }
                }
                if ($res['r'] !== '') {
                    if ($early && $rec['r'] === '') {
                        $cur['next'] = 0;
                        if (in_array($res['r'], self::KIT_RETRY, true) && (int) $cur['tries'] <= self::KIT_STYLE_RETRIES && !$cur['lane_next']) {
                            $cur['lane_next'] = $at + self::backoff((int) $cur['tries'], 0, false);
                        } else {
                            $cur['tries'] = $rec['tries'];
                        }
                        $s['kits'][$key] = $cur;
                        return;
                    }
                    $cur['r'] = $res['r'];
                    $cur['next'] = $at + self::backoff((int) $cur['tries'], 0, !in_array($res['r'], self::KIT_RETRY, true));
                    $s['kits'][$key] = $cur;
                    return;
                }
                $was = (string) $cur['ver'];
                $old = [];
                $back = [];
                foreach ((array) $cur['old'] as $o) {
                    $v = (string) ($o['v'] ?? '');
                    if ($v === $res['ver']) {
                        $back[] = $o;
                    } elseif ($v === $was) {
                        self::kitMergeEmit($cur, $o, $at);
                    } else {
                        $old[] = $o;
                    }
                }
                if ($was !== '' && $was !== $res['ver']) {
                    $old[] = ['v' => $was, 'emit' => array_map('strval', array_keys((array) $cur['emit'])), 'ew' => empty($cur['ew']) ? 0 : 1, 'pm' => 0];
                    $cur['emit'] = [];
                    $cur['ew'] = 0;
                }
                foreach ($back as $o) {
                    self::kitMergeEmit($cur, $o, $at);
                }
                $cur['old'] = $old;
                $cur['tl'] = $was === $res['ver'] && (int) $cur['tl'] > 0 ? (int) $cur['tl'] : $at;
                $cur['ver'] = $res['ver'];
                $cur['refs'] = $res['refs'];
                $cur['link'] = $res['link'];
                $cur['link_ver'] = $res['link_ver'];
                $cur['want'] = $res['want'] | $newWants;
                $cur['style'] = $res['style'];
                $cur['hashes'] = $res['hashes'];
                $cur['r'] = $res['link'] || $res['style'] !== [] ? '' : 'style_none';
                $cur['checked'] = $early ? $rec['checked'] : $at;
                $cur['tries'] = 0;
                $cur['next'] = 0;
                $s['kits'][$key] = $cur;
            });
            self::kitRemove($stage);
            if ($saved && $cleared) { wpc_pl_cancel_recent(self::HOOK, [$stageName]); }
            return;
        }
    }

    private static function kitLand($key, array $rec, $stageName, $deadline)
    {
        $url = (string) $rec['url'];
        $sheetPath = self::kitSheetPath($url);
        $pages = self::kitPages($rec);
        $kitDir = self::kitDir();
        $base = self::baseUrl();
        if ($sheetPath === null || $kitDir === '' || $base === '' || !self::kitStage($stageName)) { return ['r' => 'store_failed']; }
        $origin = 'https://' . parse_url($url, PHP_URL_HOST);
        $fetches = 0;
        $why = self::kitGet($url, $url, $pages, $deadline, $fetches, $sheetPath, $sheet);
        if ($why !== '') { return ['r' => $why]; }
        $miss = 0;
        [$refs, $bad, , $link] = self::kitWorkerRefs($sheet, $url, $pages, false);
        if ($refs === null) { return ['r' => 'refs_' . $bad]; }
        foreach ($refs as $ref) {
            if (strpos($ref, '..') !== false) { return ['r' => 'refs_dots']; }
        }
        $stage = $kitDir . $key . '/' . $stageName;
        if (!self::kitSafePath($stage)) { return ['r' => 'store_failed']; }
        $sums = [];
        $sizes = [];
        $why = self::kitWrite($stage, $sheetPath, $sheet, $sums, $sizes);
        $hashes = self::kitHashes($sheet);
        foreach ($why === '' ? $refs : [] as $ref) {
            $disk = explode('?', $ref, 2)[0];
            $why = self::kitGet($origin . $ref, $url, $pages, $deadline, $fetches, $disk, $bytes, '');
            if ($why === '' && isset($sums[$disk])) {
                $why = hash_equals($sums[$disk], hash('sha256', (string) $bytes)) ? '' : 'refs_query_conflict';
            } elseif ($why === '') {
                $why = self::kitWrite($stage, $disk, $bytes, $sums, $sizes);
            }
            $bytes = null;
            if ($why !== '') { break; }
        }
        foreach ($why === '' ? $sums : [] as $path => $sum) {
            $left = $deadline - microtime(true);
            if ($left <= 0) { $why = 'deadline'; break; }
            $type = '';
            $served = self::fetchSelf($base . '/' . self::KIT_DIR . '/' . $key . '/' . $stageName . $path, $sizes[$path], $type, min(8, (int) ceil($left)));
            $ok = (int) $served['status'] === 200 && hash_equals($sum, hash('sha256', (string) $served['body']));
            $served = null;
            if (!$ok || ($path === $sheetPath && preg_match('~^text/css[\t ]*(?:;|$)~i', $type) !== 1)) {
                $why = 'store_blocked';
                break;
            }
        }
        if ($why === '' && microtime(true) >= $deadline) { $why = 'deadline'; }
        if ($why === '' && !self::kitAuthorized($url, $pages, $link ? '' : 'style')) { $why = 'unauthorized'; }
        if ($why !== '') {
            self::kitRemove($stage);
            return ['r' => $why];
        }
        $linkVer = substr(hash('sha256', json_encode([$refs, $sums])), 0, 16);
        if ($rec['lane_next'] && $rec['checked'] + self::RECHECK > time() && $rec['link'] === 1 && $rec['link_ver'] !== $linkVer) {
            return ['r' => 'link_changed'];
        }
        $styleAsked = self::kitLanePages($url, $pages, 'style')->valid();
        $fonts = $styleAsked ? self::kitStyleRefs($sheet, $sheetPath, $origin, $miss) : [];
        $sheet = null;
        $style = [];
        $failures = [];
        foreach (array_unique($fonts) as $ref) {
            $disk = explode('?', $ref, 2)[0];
            if (isset($sums[$disk])) {
                if (in_array($ref, $refs, true)) { $style[] = $ref; }
                else { $failures[$ref] = 'query_conflict'; }
                continue;
            }
            if ($fetches >= self::KIT_FETCHES) { $failures[$ref] = 'budget'; continue; }
            $why = self::kitGet($origin . $ref, $url, $pages, $deadline, $fetches, $disk, $bytes, 'style');
            if ($why === '') {
                $why = self::kitWrite($stage, $disk, $bytes, $sums, $sizes);
                $bytes = null;
                $left = $deadline - microtime(true);
                if ($why === '' && $left > 0) {
                    $type = '';
                    $served = self::fetchSelf($base . '/' . self::KIT_DIR . '/' . $key . '/' . $stageName . $disk, $sizes[$disk], $type, min(8, (int) ceil($left)));
                    if ((int) $served['status'] !== 200 || !hash_equals($sums[$disk], hash('sha256', (string) $served['body']))) { $why = 'store_blocked'; }
                    $served = null;
                }
                if ($why === '' && microtime(true) >= $deadline) { $why = 'deadline'; }
                if ($why === '' && !self::kitAuthorized($url, $pages, 'style')) { $why = 'unauthorized'; }
                if ($why !== '') {
                    @unlink($stage . $disk);
                    unset($sums[$disk], $sizes[$disk]);
                }
            }
            if ($why === '') { $style[] = $ref; }
            else { $failures[$ref] = $why; }
        }
        if ($link && $styleAsked && !self::kitAuthorized($url, $pages, '')) { return ['r' => 'unauthorized']; }
        $ver = $style === [] ? $linkVer : substr(hash('sha256', json_encode([$refs, $sums, $style])), 0, 16);
        return ['r' => '', 'ver' => $ver, 'refs' => $refs, 'hashes' => $hashes, 'sums' => $sums, 'link' => (int) $link, 'link_ver' => $linkVer,
            'want' => (int) $link | ($styleAsked ? 2 : 0), 'style' => $style, 'style_miss' => $miss + count($failures),
            'retry' => (bool) array_intersect($failures, self::KIT_RETRY)];
    }

    private static function kitPromote($stage, $key, array $res)
    {
        $target = self::kitDir() . $key . '/' . $res['ver'];
        if (!self::kitSafePath($target) || @is_link($target)) { return 'store_failed'; }
        if (!@is_dir($target)) { return @rename($stage, $target) ? '' : 'store_failed'; }
        foreach ($res['sums'] as $path => $sum) {
            if (!hash_equals($sum, (string) @hash_file('sha256', $target . $path))) { return 'store_failed'; }
        }
        return '';
    }

    private static function kitWrite($stage, $path, $bytes, array &$sums, array &$sizes)
    {
        $file = $stage . $path;
        if ((!@is_dir(dirname($file)) && !@mkdir(dirname($file), 0755, true)) || @file_put_contents($file, $bytes) !== strlen($bytes)) { return 'store_failed'; }
        @chmod($file, 0644);
        $sums[$path] = hash('sha256', $bytes);
        $sizes[$path] = strlen($bytes);
        return '';
    }

    private static function kitGet($fetchUrl, $url, array $pages, $deadline, &$fetches, $path, &$bytes, $via = null)
    {
        $bytes = '';
        $left = $deadline - microtime(true);
        if ($fetches >= self::KIT_FETCHES || $left <= 0) { return 'deadline'; }
        if (!self::kitAuthorized($url, $pages, $via)) { return 'unauthorized'; }
        $fetches++;
        $got = self::fetchRemote($fetchUrl, self::COPY_BYTES, true, (int) ceil($left));
        $why = self::failure($got);
        if ($why !== '') { return $why; }
        $vary = isset($got['head']['vary']) && is_string($got['head']['vary']) ? $got['head']['vary'] : '';
        foreach (explode(',', $vary) as $token) {
            if (!in_array(strtolower(trim($token)), ['', 'accept-encoding', 'origin'], true)) { return 'vary'; }
        }
        if (strlen((string) $got['body']) > self::COPY_BYTES) { return 'too_big'; }
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        $type = isset($got['head']['content-type']) && is_string($got['head']['content-type']) ? $got['head']['content-type'] : '';
        if ($ext === 'css') { $ok = preg_match('~^text/css[\t ]*(?:;|$)~i', $type) === 1 && self::sniff((string) $got['body'], 'css') === 'css'; }
        elseif ($ext === 'eot') { $ok = strlen((string) $got['body']) > 36 && substr((string) $got['body'], 34, 2) === 'LP'; }
        elseif (in_array($ext, ['woff2', 'woff', 'ttf', 'otf'], true)) { $ok = self::sniff((string) $got['body'], 'font') !== ''; }
        else { $ok = self::sniff((string) $got['body'], 'image') !== ''; }
        if (!$ok) { return 'type_mismatch'; }
        $bytes = (string) $got['body'];
        return '';
    }

    private static function kitPages(array $rec)
    {
        $pages = [];
        foreach (['ask', 'emit'] as $field) {
            foreach (array_keys((array) $rec[$field]) as $page) { $pages[(string) $page] = true; }
        }
        return array_map('strval', array_keys($pages));
    }

    private static function kitMergeEmit(array &$rec, array $old, $now)
    {
        $rec['emit'] = (array) $rec['emit'];
        if (!empty($old['ew'])) { $rec['ew'] = 1; }
        foreach ((array) ($old['emit'] ?? []) as $page) {
            $page = (string) $page;
            if ($page === '' || isset($rec['emit'][$page])) { continue; }
            if (count($rec['emit']) < self::PAGES_MAX) { $rec['emit'][$page] = $now; } else { $rec['ew'] = 1; }
        }
    }

    private static function kitSafePath($path)
    {
        $kitDir = self::kitDir();
        $relative = substr($path, strlen($kitDir));
        if ($kitDir === '' || strncmp($path, $kitDir, strlen($kitDir)) !== 0 || strpos($path, "\0") !== false
            || preg_match('~^[a-f0-9]{16}(?:/(?!\.\.?(?:/|$))[^/]+)*$~D', $relative) !== 1) {
            return false;
        }
        $parent = dirname($path);
        while (strlen($parent) >= strlen($kitDir) - 1) {
            if (@is_link($parent)) { return false; }
            $parent = dirname($parent);
        }
        return true;
    }

    private static function kitRemove($path)
    {
        if (!self::kitSafePath($path)) { return false; }
        if (@is_link($path) || @is_file($path)) { return @unlink($path); }
        if (!@is_dir($path)) { return true; }
        $names = @scandir($path);
        foreach (is_array($names) ? $names : [] as $name) {
            if ($name !== '.' && $name !== '..') { self::kitRemove($path . '/' . $name); }
        }
        return @rmdir($path);
    }

    private static function kitAged($path, $now, array &$wake)
    {
        $at = (int) @filemtime($path) + self::TMP_AGE;
        if ($at <= $now) { self::kitRemove($path); } else { $wake[] = $at; }
    }

    private static function kitSweep()
    {
        if (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('plan_kit_store') !== 1) { return; }
        $kitDir = self::kitDir();
        if ($kitDir === '') { return; }
        list($state, $readable) = self::kitRead(self::dir() . self::KIT_STATE_FILE);
        if (!$readable) {
            self::schedule(time() + self::KIT_WAKE);
            return;
        }
        $now = time();
        $wake = [];
        $plan = [];
        $mismatch = [];
        $stages = [];
        foreach ($state['kits'] as $key => $rec) {
            $pages = self::kitPages($rec);
            $auth = self::kitAuth((string) $rec['url'], $pages);
            if ($auth === null) {
                $wake[] = $now;
                $mismatch[$key] = true;
            }
            $plan[(string) $key] = ['pages' => $pages, 'retire' => $auth === false, 'dirs' => []];
        }
        foreach ((array) @scandir($kitDir) as $name) {
            $name = (string) $name;
            if (!isset($plan[$name])) {
                if (preg_match('/^[a-f0-9]{16}$/D', $name) === 1) { self::kitAged($kitDir . $name, $now, $wake); }
                continue;
            }
            if (@is_link($kitDir . $name)) { continue; }
            $rec = $state['kits'][$name];
            $known = array_merge([(string) $rec['ver']], array_column((array) $rec['old'], 'v'));
            foreach ((array) @scandir($kitDir . $name) as $sub) {
                $sub = (string) $sub;
                if (preg_match('/^[a-f0-9]{16}$/D', $sub) === 1 && !in_array($sub, $known, true)) {
                    $at = (int) @filemtime($kitDir . $name . '/' . $sub) + self::TMP_AGE;
                    if ($at <= $now) { $plan[$name]['dirs'][] = $sub; } else { $wake[] = $at; }
                } elseif (strncmp($sub, self::KIT_STAGE, strlen(self::KIT_STAGE)) === 0) {
                    $stages[] = $kitDir . $name . '/' . $sub;
                }
            }
        }
        if ($plan !== []) {
            self::kitUpdate(function (array &$s) use ($plan, $kitDir, $now, &$wake) {
                foreach ($s['kits'] as $key => $r) {
                    $key = (string) $key;
                    if (!isset($plan[$key])) { continue; }
                    $p = $plan[$key];
                    if (isset($r['st'])) {
                        if (!self::kitStage($r['st']) || self::kitRemove($kitDir . $key . '/' . $r['st'])) { unset($r['st']); }
                        else { $wake[] = $now; }
                    }
                    $ver = (string) $r['ver'];
                    $retire = $p['retire'] && self::kitPages($r) === $p['pages'];
                    $old = [];
                    foreach ((array) $r['old'] as $o) {
                        $v = is_array($o) ? (string) ($o['v'] ?? '') : '';
                        if (preg_match('/^[a-f0-9]{16}$/D', $v) !== 1) { continue; }
                        if ($v === $ver) {
                            self::kitMergeEmit($r, $o, $now);
                            continue;
                        }
                        $old[] = $o;
                    }
                    $have = array_map('strval', array_column($old, 'v'));
                    foreach ($retire && preg_match('/^[a-f0-9]{16}$/D', $ver) === 1 ? array_merge($p['dirs'], [$ver]) : $p['dirs'] as $v) {
                        if (($v === $ver && !$retire) || in_array($v, $have, true)) { continue; }
                        $old[] = ['v' => $v, 'emit' => array_map('strval', array_keys((array) $r['emit'])), 'ew' => empty($r['ew']) ? 0 : 1, 'pm' => 0];
                        $have[] = $v;
                    }
                    $r['old'] = $old;
                    if ($retire) {
                        $r['ver'] = '';
                        $r['ask'] = [];
                        $r['aw'] = 0;
                        $r['emit'] = [];
                        $r['ew'] = 0;
                        $r['fp'] = 0;
                        $r['r'] = 'pending';
                        $r['next'] = 0;
                        $r['tries'] = 0;
                        $r['tl'] = 0;
                        $r['checked'] = 0;
                        $r['refs'] = [];
                        $r['hashes'] = [];
                        $r['link'] = $r['want'] = $r['lane_next'] = $r['style_tries'] = $r['style_fp'] = $r['style_miss'] = 0;
                        $r['style'] = [];
                        $r['link_ver'] = '';
                        $r['style_r'] = 'style_none';
                    }
                    $s['kits'][$key] = $r;
                }
            });
        }
        foreach ($stages as $stage) { self::kitAged($stage, $now, $wake); }
        $state = self::kitLoad();
        $jobs = [];
        foreach ($state['kits'] as $key => $r) {
            $ver = (string) $r['ver'];
            foreach ((array) $r['old'] as $o) {
                $pm = (int) $o['pm'];
                if ((string) $o['v'] !== $ver && ($pm === 0 || $now - $pm >= self::DELETE_GAP)) {
                    $jobs[] = [(string) $key, (string) $o['v'], (array) $o['emit'], !empty($o['ew'])];
                }
            }
            foreach (['' => 'fp', 'style' => 'style_fp'] as $via => $flag) {
                if (!empty($r[$flag]) || isset($mismatch[$key])) { continue; }
                $pages = iterator_to_array(self::kitLanePages($r['url'], array_keys((array) $r['ask']), $via), false);
                if ($pages !== [] && self::kitPublished((string) $key, $r['url'], $r['path'], $r, $via === '' ? 'css' : $via) !== null) {
                    $jobs[] = [(string) $key, $via, $pages, !empty($r['aw'])];
                }
            }
        }
        $wantSite = false;
        $keyOk = [];
        foreach ($jobs as $j) {
            $wantSite = $wantSite || $j[3];
            if (!$j[3]) { foreach ($j[2] as $page) { $keyOk[(string) $page] = false; } }
        }
        $live = (int) $state['pn'] <= $now;
        $siteOk = $live && $wantSite && self::purgeSite();
        if ($live && !$siteOk) {
            foreach (array_keys($keyOk) as $page) { $keyOk[$page] = self::purgeKey((string) $page); }
        }
        $tried = $live && ($wantSite || $keyOk !== []);
        $bad = !$siteOk && ($wantSite || in_array(false, $keyOk, true));
        $marks = [];
        $undone = false;
        foreach ($jobs as $j) {
            $ok = $siteOk || !$j[3];
            foreach ($j[2] as $page) { $ok = $ok && ($siteOk || $keyOk[(string) $page]); }
            if ($ok) { $marks[$j[0]][] = $j[1]; } else { $undone = true; }
        }
        if ($state['kits'] !== []) {
            self::kitUpdate(function (array &$s) use ($marks, $tried, $bad, $now, $kitDir) {
                if ($tried) {
                    $s['pf'] = $bad ? (int) $s['pf'] + 1 : 0;
                    $s['pn'] = $bad ? $now + min(self::PURGE_RETRY_MAX, self::PURGE_RETRY * (1 << min(4, (int) $s['pf'] - 1))) : 0;
                }
                foreach ($s['kits'] as $key => $r) {
                    $key = (string) $key;
                    $ver = (string) $r['ver'];
                    $mine = $marks[$key] ?? [];
                    if (in_array('', $mine, true)) { $r['fp'] = 1; }
                    if (in_array('style', $mine, true)) { $r['style_fp'] = 1; }
                    $kept = [];
                    foreach ((array) $r['old'] as $o) {
                        $v = (string) $o['v'];
                        if ($v === $ver) { continue; }
                        if (in_array($v, $mine, true)) {
                            if ((int) $o['pm'] === 0) { $o['pm'] = $now; }
                            elseif (self::kitRemove($kitDir . $key . '/' . $v)) { continue; }
                            else { $o['pm'] = $now; }
                        }
                        $kept[] = $o;
                    }
                    $r['old'] = $kept;
                    if ($kept === [] && $ver === '' && (array) $r['ask'] === []) {
                        unset($s['kits'][$key]);
                        @rmdir($kitDir . $key);
                    } else {
                        $s['kits'][$key] = $r;
                    }
                }
            });
        }
        $after = self::kitLoad();
        $pn = (int) $after['pn'];
        foreach ($after['kits'] as $key => $r) {
            $ver = (string) $r['ver'];
            $mine = self::kitKey((string) $r['url']) === (string) $key;
            if ($mine && ($ver !== '' || (array) $r['ask'] !== [])) { $wake[] = max(self::kitDue($r), $now); }
            foreach ((array) $r['old'] as $o) {
                if ((int) $o['pm'] <= 0) { continue; }
                $at = (int) $o['pm'] + self::DELETE_GAP;
                $wake[] = $at <= $now && $pn > $now ? $pn : $at;
            }
        }
        if ($undone) { $wake[] = $pn; }
        if ($wake !== []) { self::schedule(max(min($wake), $now + self::KIT_WAKE)); }
    }
}

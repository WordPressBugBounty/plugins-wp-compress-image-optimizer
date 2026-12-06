<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/crit_snapshot.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (is_file(__DIR__ . '/../addons/cache/wpc-shim.php')) {
    include __DIR__ . '/../addons/cache/wpc-shim.php';
}

if (!defined('ABSPATH')) {
    exit;
}

class wps_ic_crit_snapshot
{
    const OPTION = 'wpc_crit_snapshot';
    const HOOK = 'wpc_crit_snapshot_send';
    const DRAIN_LOCK = 'wpc_crit_snapshot_drain';
    const STATE_LOCK = 'wpc_crit_snapshot_state';
    const PAGE_GAP = 21600;
    const CARRY_TTL = 86400;
    const TEMP_TTL = 3600;
    const CLAIM_TTL = 900;
    const MAX_PAGES = 64;
    const PACKED_CAP = 8388608;

    private static $refBad = 0;
    const UNPACKED_CAP = 50331648;
    const MAX_ENTRIES = 1500;
    const CHECK_BUDGET = 8;
    const CHECK_TIMEOUT = 3;
    const CHECK_DEAD = 3;
    const PARTIAL_GAP = 3600;
    const REASONS = ['http_403', 'challenge', 'cf_1005', 'net'];
    const DEVICES = ['mobile', 'desktop'];
    const SITE_STOPS = ['rate_limited', 'snapshot_off', 'net', 'no_key', 'no_gzip', 'no_uploads', 'no_temp'];
    const PRIVATE_DIRS = ['wpci-journal', 'wpc-variant-quarantine', 'wpc-vitals', 'wpc-snapshot-*'];
    const DENIED_DIRS = ['woocommerce_uploads', 'wc-logs', 'edd', 'private', 'backup*', '*-backup*', 'ai1wm-backups', 'updraft', 'wpcf7_uploads', 'gravity_forms'];


    public static function route()
    {
        return str_replace('/generate', '/v1/snapshot', defined('WPS_IC_CRITICAL_API_URL') ? WPS_IC_CRITICAL_API_URL : '');
    }

    public static function key($urlKey)
    {
        $urlKey = trim((string) $urlKey, '/');
        return ($urlKey === '' || strpos($urlKey, '..') !== false) ? '' : $urlKey;
    }

    private static function raw()
    {
        if (!function_exists('get_option')) {
            return null;
        }
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete(self::OPTION, 'options');
        }
        return get_option(self::OPTION, null);
    }

    public static function load()
    {
        $s = self::raw();
        if (!is_array($s)) {
            $s = [];
        }
        $s += ['pages' => [], 'retry_at' => 0, 'skips' => []];
        if (!is_array($s['pages'])) {
            $s['pages'] = [];
        }
        if (!is_array($s['skips'])) {
            $s['skips'] = [];
        }
        foreach ($s['pages'] as $key => $page) {
            if (!is_array($page)) {
                unset($s['pages'][$key]);
                continue;
            }
            $devices = isset($page['devices']) && is_array($page['devices']) ? $page['devices'] : [];
            foreach (self::DEVICES as $device) {
                $devices[$device] = isset($devices[$device]) && is_array($devices[$device]) ? $devices[$device] : [];
            }
            $s['pages'][$key]['devices'] = $devices;
        }
        return $s;
    }

    private static function update($mutate)
    {
        if (!function_exists('wpc_worker_lock') || !wpc_worker_lock(self::STATE_LOCK)) {
            return null;
        }
        try {
            $s = self::load();
            $changed = (bool) $mutate($s);
            if ($changed) {
                self::save($s);
            }
            return $changed;
        } finally {
            wpc_worker_unlock(self::STATE_LOCK);
        }
    }

    private static function save(array $s)
    {
        if (count($s['pages']) > self::MAX_PAGES) {
            $now = time();
            $held = 0;
            foreach ($s['pages'] as $page) {
                $held += self::held($page, $now) ? 1 : 0;
            }
            uasort($s['pages'], function ($a, $b) use ($now) {
                return [self::held($b, $now), self::last_touch($b)] <=> [self::held($a, $now), self::last_touch($a)];
            });
            $s['pages'] = array_slice($s['pages'], 0, max(self::MAX_PAGES, $held), true);
        }
        update_option(self::OPTION, $s, false);
    }

    private static function held(array $page, $now)
    {
        return self::sent_within($page, $now) || (!empty($page['claim_at']) && (int) $page['claim_at'] + self::CLAIM_TTL > $now);
    }

    private static function sent_within(array $page, $now)
    {
        foreach ((array) ($page['devices'] ?? []) as $d) {
            if (is_array($d) && !empty($d['sent_at']) && (int) $d['sent_at'] + self::PAGE_GAP > $now) {
                return true;
            }
        }
        return false;
    }

    private static function last_touch(array $page)
    {
        $at = max((int) ($page['want_at'] ?? 0), (int) ($page['claim_at'] ?? 0));
        foreach ((array) ($page['devices'] ?? []) as $d) {
            $at = max($at, is_array($d) ? (int) ($d['sent_at'] ?? 0) : 0);
        }
        return $at;
    }

    private static function log($step, $key, $url, array $fields = [])
    {
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('crit-snapshot', (string) $key, (string) $url, ['step' => (string) $step] + $fields);
        }
    }

    public static function note_latest($urlKey, $pageUrl, $answer)
    {
        $key = self::key($urlKey);
        if ($key === '' || !is_array($answer) || !is_string($pageUrl) || $pageUrl === '') {
            return false;
        }
        $want = array_key_exists('snapshot_want', $answer) && $answer['snapshot_want'] === 1;
        $held = self::raw();
        if (!$want) {
            if (is_array($held) && !empty($held['pages'][$key]['want_at'])) {
                self::update(function (array &$s) use ($key) {
                    if (empty($s['pages'][$key]['want_at'])) {
                        return false;
                    }
                    $s['pages'][$key]['want_at'] = 0;
                    return true;
                });
                self::log('want-cleared', $key, $pageUrl);
            }
            return false;
        }
        $reason = isset($answer['snapshot_reason']) && is_string($answer['snapshot_reason']) && in_array($answer['snapshot_reason'], self::REASONS, true)
            ? $answer['snapshot_reason'] : 'other';
        $at = isset($answer['snapshot_at']) && is_numeric($answer['snapshot_at']) ? (int) $answer['snapshot_at'] : 0;
        $isNew = false;
        $due = 0;
        $done = self::update(function (array &$s) use ($key, $pageUrl, $reason, $at, &$isNew, &$due) {
            $now = time();
            $page = isset($s['pages'][$key]) ? $s['pages'][$key] : ['devices' => ['mobile' => [], 'desktop' => []]];
            $isNew = empty($page['want_at']);
            $page['url'] = $pageUrl;
            $page['want_at'] = $isNew ? $now : (int) $page['want_at'];
            $page['reason'] = $reason;
            $page['at'] = $at;
            $s['pages'][$key] = $page;
            $due = self::due_at($s, $key, $now);
            return true;
        });
        if (!$done) {
            self::log('state-busy', $key, $pageUrl);
            return false;
        }
        if ($isNew) {
            self::log('want', $key, $pageUrl, ['why' => $reason]);
        }
        self::schedule(max(60, $due - time()));
        return true;
    }

    private static function pending(array $page, $device)
    {
        $d = (array) $page['devices'][$device];
        return !empty($page['want_at']) && (empty($d['sent_at']) || (int) $d['sent_at'] < (int) $page['want_at']);
    }

    private static function device_due(array $page, $device, $now)
    {
        $d = (array) $page['devices'][$device];
        $due = $now;
        if (!empty($d['sent_at'])) {
            $due = max($due, (int) $d['sent_at'] + ((int) ($d['partial'] ?? 0) === 1 ? self::PARTIAL_GAP : self::PAGE_GAP));
        }
        return max($due, (int) ($d['retry_at'] ?? 0));
    }

    private static function due_at(array $s, $key, $now)
    {
        $page = $s['pages'][$key];
        $due = 0;
        foreach (self::DEVICES as $device) {
            if (self::pending($page, $device)) {
                $at = self::device_due($page, $device, $now);
                $due = $due === 0 ? $at : min($due, $at);
            }
        }
        if ($due === 0) {
            return 0;
        }
        if (!empty($page['claim_at'])) {
            $due = max($due, (int) $page['claim_at'] + self::CLAIM_TTL);
        }
        return max($due, (int) $s['retry_at']);
    }

    public static function schedule($delay)
    {
        if (!function_exists('wp_schedule_single_event') || !function_exists('wp_next_scheduled')) {
            return false;
        }
        if (function_exists('wpc_bg_lane_allowed') && !wpc_bg_lane_allowed(self::HOOK)) {
            return false;
        }
        if (wp_next_scheduled(self::HOOK)) {
            return true;
        }
        $offset = function_exists('wpc_crit_site_offset') ? (int) wpc_crit_site_offset() : 0;
        return wp_schedule_single_event(time() + max(1, (int) $delay) + $offset, self::HOOK) !== false;
    }

    public static function drain($inCron = false)
    {
        if (!$inCron) {
            self::schedule(60);
            return 'deferred';
        }
        if (function_exists('wpc_bg_lane_allowed') && !wpc_bg_lane_allowed(self::HOOK)) {
            return 'lane_off';
        }
        if (!function_exists('wpc_worker_lock') || !wpc_worker_lock(self::DRAIN_LOCK, 0)) {
            return 'busy';
        }
        try {
            return self::drain_held();
        } finally {
            wpc_worker_unlock(self::DRAIN_LOCK);
        }
    }

    private static function pick(array $s, $now, &$next)
    {
        $pick = '';
        $next = 0;
        foreach ($s['pages'] as $key => $page) {
            $due = self::due_at($s, $key, $now);
            if ($due === 0) {
                continue;
            }
            if ($due <= $now) {
                if ($pick === '' || (int) $page['want_at'] < (int) $s['pages'][$pick]['want_at']) {
                    $pick = (string) $key;
                }
            } elseif ($next === 0 || $due < $next) {
                $next = $due;
            }
        }
        return $pick;
    }

    private static function drain_held()
    {
        self::sweep_temp();
        $now = time();
        $pick = self::pick(self::load(), $now, $next);
        if ($pick === '') {
            if ($next > 0) {
                self::schedule($next - $now);
            }
            return 'idle';
        }
        $page = null;
        $send = [];
        $claimed = self::update(function (array &$s) use ($pick, &$page, &$send) {
            $at = time();
            if (!isset($s['pages'][$pick]) || ($due = self::due_at($s, $pick, $at)) === 0 || $due > $at) {
                return false;
            }
            $page = $s['pages'][$pick];
            foreach (self::DEVICES as $device) {
                if (self::pending($page, $device) && self::device_due($page, $device, $at) <= $at) {
                    $send[] = $device;
                    $fails = (int) ($page['devices'][$device]['fails'] ?? 0);
                    $s['pages'][$pick]['devices'][$device]['fails'] = $fails + 1;
                    $s['pages'][$pick]['devices'][$device]['retry_at'] = $at + min(self::PAGE_GAP, 900 * (1 << min(5, $fails)));
                }
            }
            $s['pages'][$pick]['claim_at'] = $at;
            return true;
        });
        if (!$claimed || !is_array($page)) {
            self::schedule(60);
            return 'busy';
        }
        $results = [];
        $outcome = 'idle';
        $spent = false;
        foreach (self::DEVICES as $device) {
            $spent = $spent || (int) ($page['devices'][$device]['partial'] ?? 0) > 0;
        }
        foreach ($send as $device) {
            $results[$device] = self::send_device($pick, $page, $device, $spent);
            $spent = $spent || (int) ($results[$device]['fields']['partial'] ?? 0) > 0;
            $outcome = $results[$device]['why'];
            if (in_array($outcome, self::SITE_STOPS, true)) {
                break;
            }
        }
        $before = $page;
        $merge = function (array &$s) use ($pick, $results, $send, $before) {
            if (!isset($s['pages'][$pick])) {
                $landed = false;
                foreach ($results as $r) {
                    $landed = $landed || !empty($r['fields']['sent_at']);
                }
                if (!$landed) {
                    return false;
                }
                $s['pages'][$pick] = $before;
            }
            $page = $s['pages'][$pick];
            foreach ($send as $device) {
                if (!isset($results[$device])) {
                    $page['devices'][$device]['fails'] = (int) ($before['devices'][$device]['fails'] ?? 0);
                    $page['devices'][$device]['retry_at'] = (int) ($before['devices'][$device]['retry_at'] ?? 0);
                }
            }
            foreach ($results as $device => $r) {
                $page['devices'][$device] = $r['fields'] + $page['devices'][$device];
                if (!empty($r['skip'])) {
                    $page['devices'][$device]['fails'] = (int) ($before['devices'][$device]['fails'] ?? 0);
                    $s['skips'][$r['why']] = (int) ($s['skips'][$r['why']] ?? 0) + 1;
                }
                if (!empty($r['site_retry'])) {
                    $s['retry_at'] = max((int) $s['retry_at'], (int) $r['site_retry']);
                }
            }
            unset($page['claim_at']);
            if (!empty($page['want_at']) && !self::pending($page, 'mobile') && !self::pending($page, 'desktop')) {
                $page['want_at'] = 0;
            }
            $s['pages'][$pick] = $page;
            return true;
        };
        $written = null;
        for ($try = 0; $try < 3 && $written === null; $try++) {
            $written = self::update($merge);
        }
        if ($written === null) {
            self::log('state-busy', $pick, (string) $page['url'], ['where' => 'merge']);
            self::schedule(self::CLAIM_TTL + 60);
            return $outcome;
        }
        $s = self::load();
        $after = time();
        $soonest = 0;
        foreach ($s['pages'] as $key => $p) {
            $due = self::due_at($s, $key, $after);
            if ($due > 0 && ($soonest === 0 || $due < $soonest)) {
                $soonest = $due;
            }
        }
        if ($soonest > 0) {
            self::schedule(max(300, $soonest - $after));
        }
        return $outcome;
    }

    private static function sweep_temp()
    {
        $base = self::upload_base();
        if ($base === '' || !function_exists('glob')) {
            return 0;
        }
        $removed = 0;
        foreach ((array) @glob($base . '/wpc-snapshot-*', GLOB_ONLYDIR | GLOB_NOSORT) as $dir) {
            $dir = (string) $dir;
            if (!preg_match('/^wpc-snapshot-[0-9a-f]{12}$/', basename($dir)) || @is_link($dir) || dirname($dir) !== $base) {
                continue;
            }
            clearstatcache(true, $dir);
            $mtime = (int) @filemtime($dir);
            if ($mtime <= 0 || time() - $mtime < self::TEMP_TTL) {
                continue;
            }
            self::cleanup($dir, $dir . '/s.tar.gz');
            $removed++;
        }
        if ($removed > 0) {
            self::log('temp-swept', '', '', ['n' => $removed]);
        }
        return $removed;
    }

    private static function upload_base()
    {
        $up = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        $base = is_array($up) && !empty($up['basedir']) ? rtrim((string) $up['basedir'], '/') : '';
        return $base !== '' && @is_dir($base) ? $base : '';
    }

    private static function failed($key, $url, $device, $why, $retryIn, $siteRetry = 0, array $more = [])
    {
        self::log($siteRetry === -1 ? 'skip' : 'refused', $key, $url, ['device' => $device, 'why' => $why] + $more);
        return [
            'why' => $why,
            'skip' => $siteRetry === -1,
            'site_retry' => $siteRetry > 0 ? $siteRetry : 0,
            'fields' => ['last' => $why, 'retry_at' => time() + $retryIn] + (isset($more['fails']) ? ['fails' => (int) $more['fails']] : []),
        ];
    }

    private static function send_device($key, array $page, $device, $spent = false)
    {
        $pageUrl = (string) $page['url'];
        $options = (array) get_option(defined('WPS_IC_OPTIONS') ? WPS_IC_OPTIONS : 'wps_ic');
        $apikey = isset($options['api_key']) ? trim((string) $options['api_key']) : '';
        $route = self::route();
        if ($apikey === '' || $route === '' || strpos($route, 'https://') !== 0) {
            return self::failed($key, $pageUrl, $device, 'no_key', self::PAGE_GAP, -1);
        }
        if (!function_exists('gzopen') || !function_exists('gzwrite') || !function_exists('hash_file')) {
            return self::failed($key, $pageUrl, $device, 'no_gzip', self::PAGE_GAP, -1);
        }
        $pack = self::pack($key, $pageUrl, $device);
        if (is_string($pack)) {
            return self::failed($key, $pageUrl, $device, $pack, self::PAGE_GAP, -1);
        }
        $bodySha = hash_file('sha256', $pack['file']);
        $body = (string) @file_get_contents($pack['file']);
        self::cleanup($pack['dir'], $pack['file']);
        if ($body === '' || $bodySha === false || hash('sha256', $body) !== $bodySha) {
            return self::failed($key, $pageUrl, $device, 'pack_read', self::PAGE_GAP, -1);
        }
        $ts = (string) time();
        $headers = [
            'content-type' => 'application/gzip',
            'x-wpc-url' => $pageUrl,
            'x-wpc-ts' => $ts,
            'x-wpc-tok' => hash('sha256', self::secret($apikey) . ':' . $bodySha . ':' . $pageUrl . ':' . $ts),
        ];
        $args = [
            'timeout' => max(5, (int) apply_filters('wpc_crit_snapshot_timeout', 20)),
            'redirection' => 0,
            'sslverify' => true,
            'headers' => $headers,
            'body' => $body,
        ];
        if (defined('WPS_IC_API_USERAGENT')) {
            $args['user-agent'] = WPS_IC_API_USERAGENT;
        }
        unset($body, $headers);
        $reply = wpc_tls_request('wp_remote_post', $route, $args);
        unset($args);
        return self::answer($key, $pageUrl, $device, (array) $page['devices'][$device], $reply, $pack, $spent);
    }

    private static function answer($key, $pageUrl, $device, array $d, $reply, array $pack, $spent = false)
    {
        $now = time();
        $code = is_wp_error($reply) ? 0 : (int) wp_remote_retrieve_response_code($reply);
        $json = $code === 200 ? json_decode((string) wp_remote_retrieve_body($reply), true) : null;
        if ($code === 200 && is_array($json) && isset($json['sha']) && is_string($json['sha']) && preg_match('/^[A-Za-z0-9_-]{8,128}$/', $json['sha'])) {
            $fields = [
                'sha' => $json['sha'],
                'n' => isset($json['n']) ? max(0, (int) $json['n']) : (int) $pack['n'],
                'dropped' => isset($json['dropped']) ? max(0, (int) $json['dropped']) : 0,
                'omitted' => (int) $pack['omitted'],
                'omit_why' => (array) ($pack['why'] ?? []),
                'partial' => (int) $pack['n'] === 1 && (isset($pack['why']['loopback']) || isset($pack['why']['budget'])) ? ($spent || !empty($d['partial']) ? 2 : 1) : 0,
                'sent_at' => $now,
                'retry_at' => 0,
                'fails' => 0,
                'last' => 'ok',
            ];
            self::log('sent', $key, $pageUrl, ['device' => $device, 'code' => 200, 'n' => $fields['n'], 'omitted' => $fields['omitted'], 'omit_why' => $fields['omit_why'], 'dropped' => $fields['dropped']]);
            return ['why' => 'ok', 'skip' => false, 'site_retry' => 0, 'fields' => $fields];
        }
        $fails = (int) ($d['fails'] ?? 0) + 1;
        $site = 0;
        if ($code === 429) {
            $wait = self::retry_after(wp_remote_retrieve_header($reply, 'retry-after'));
            $site = $now + $wait;
            $why = 'rate_limited';
        } elseif ($code === 503) {
            $wait = 3600;
            $site = $now + $wait;
            $why = 'snapshot_off';
        } elseif ($code === 403 || $code === 413 || $code === 400) {
            $wait = self::PAGE_GAP;
            $why = $code === 403 ? 'unproven' : ($code === 413 ? 'over_cap' : 'refused');
        } else {
            $wait = min(self::PAGE_GAP, 900 * (1 << min(5, $fails - 1)));
            $why = $code === 0 ? 'net' : ($code === 507 ? 'store_failed' : ($code === 200 ? 'bad_answer' : 'http_other'));
            if ($code === 0) {
                $site = $now + $wait;
            }
        }
        return self::failed($key, $pageUrl, $device, $why, $wait, $site, ['code' => $code, 'fails' => $fails, 'retry_in' => $wait]);
    }

    private static function retry_after($value)
    {
        $value = is_array($value) ? (string) reset($value) : trim((string) $value);
        $wait = 60;
        if ($value !== '' && preg_match('/^[0-9]+$/', $value) === 1) {
            $wait = (int) $value;
        } elseif ($value !== '' && ($at = strtotime($value)) !== false) {
            $wait = $at - time();
        }
        return max(60, min(3600, $wait));
    }

    public static function secret($apikey)
    {
        $token = function_exists('get_option') ? trim((string) get_option('wpc_cf_bypass_tok2114', '')) : '';
        $valid = class_exists('WPC_CloudflareAPI') && method_exists('WPC_CloudflareAPI', 'isBypassToken')
            ? WPC_CloudflareAPI::isBypassToken($token)
            : preg_match('/^[A-Za-z0-9_.\-]{8,128}$/', $token) === 1;
        return $valid ? $token : (string) $apikey;
    }

    public static function dispatch_field($urlKey)
    {
        $key = self::key($urlKey);
        $s = $key !== '' && function_exists('get_option') ? get_option(self::OPTION, null) : null;
        if (!is_array($s) || empty($s['pages'][$key]['devices']) || !is_array($s['pages'][$key]['devices'])) {
            return null;
        }
        $out = [];
        foreach (self::DEVICES as $device) {
            $d = isset($s['pages'][$key]['devices'][$device]) && is_array($s['pages'][$key]['devices'][$device]) ? $s['pages'][$key]['devices'][$device] : [];
            if (empty($d['sha']) || empty($d['sent_at']) || time() - (int) $d['sent_at'] >= self::CARRY_TTL) {
                continue;
            }
            $out[$device] = ['sha' => (string) $d['sha'], 'n' => (int) ($d['n'] ?? 0), 'omitted' => (int) ($d['omitted'] ?? 0)];
        }
        return $out === [] ? null : $out;
    }

    public static function cap()
    {
        return max(4096, min(self::PACKED_CAP, (int) apply_filters('wpc_crit_snapshot_cap', self::PACKED_CAP)));
    }

    public static function device_html($key, $device, $pageUrl = '')
    {
        if (!function_exists('wpc_saved_page_read')) {
            return '';
        }
        $anonymous = function_exists('wpc_dispatch_after_response_on') ? (bool) wpc_dispatch_after_response_on() : false;
        $checkStale = function_exists('wpc_saved_page_stale') && function_exists('wpc_saved_page_source_mtime');
        $sourceMtime = $checkStale ? (int) wpc_saved_page_source_mtime((string) $pageUrl) : 0;
        foreach ($device === 'desktop' ? [false, true] : [true, false] as $mobile) {
            $at = 0;
            $lanes = [];
            $html = (string) wpc_saved_page_read($key, $mobile, $at, $lanes, $anonymous);
            if ($html === '') {
                continue;
            }
            if ($checkStale) {
                $stale = wpc_saved_page_stale($key, $mobile, $html, $sourceMtime, $at);
                if (is_array($stale) && (string) ($stale['why'] ?? '') !== '') {
                    self::log('stale-copy', $key, (string) $pageUrl, ['device' => $mobile ? 'mobile' : 'desktop', 'why' => (string) $stale['why']]);
                    continue;
                }
            }
            return $html;
        }
        return '';
    }

    public static function charset()
    {
        $charset = function_exists('get_option') ? trim((string) get_option('blog_charset', 'UTF-8')) : '';
        return preg_match('/^[A-Za-z0-9._:-]{1,40}$/', $charset) === 1 ? $charset : 'UTF-8';
    }

    public static function pack($key, $pageUrl, $device = 'mobile')
    {
        $device = $device === 'desktop' ? 'desktop' : 'mobile';
        $html = self::device_html($key, $device, $pageUrl);
        if ($html === '') {
            return 'no_page';
        }
        $pageHost = self::host($pageUrl);
        if ($pageHost === '') {
            return 'bad_page_url';
        }
        self::$refBad = 0;
        $found = self::page_refs($html, $pageUrl, $pageHost);
        $atf = self::atf_stems($key);
        $lists = ['css' => [], 'font' => [], 'script' => [], 'atf' => [], 'image' => []];
        $seen = [];
        $queue = $found;
        $omitted = 0;
        $why = [];
        $probe = self::probe();
        $guard = 0;
        while ($queue && $guard++ < 6000) {
            $url = array_shift($queue);
            if (isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $kind = self::kind($url);
            $file = $kind !== '' ? self::file_for($url, $pageHost) : '';
            if ($file === '') {
                continue;
            }
            $probe['found']++;
            if (self::access_gated($file, $probe, $url)) {
                $omitted++;
                $why['denied'] = (int) ($why['denied'] ?? 0) + 1;
                continue;
            }
            if ($kind === 'css') {
                $reach = self::reach($url, $probe);
                if ($reach !== 'ok') {
                    $omitted++;
                    $why[$reach] = (int) ($why[$reach] ?? 0) + 1;
                    continue;
                }
                $sheet = (string) @file_get_contents($file, false, null, 0, 4194304);
                foreach (self::css_refs($sheet, $url, $pageHost) as $ref) {
                    if (!isset($seen[$ref])) {
                        $queue[] = $ref;
                    }
                }
            }
            if ($kind === 'image' && $atf && self::is_atf($url, $atf)) {
                $kind = 'atf';
            }
            $lists[$kind][] = ['url' => $url, 'file' => $file];
        }
        if (self::$refBad > 0) {
            $omitted += self::$refBad;
            $why['regex'] = (int) ($why['regex'] ?? 0) + self::$refBad;
        }
        $cap = self::cap();
        $budget = (int) floor($cap * 0.99);
        $htmlSha = hash('sha256', $html);
        $entries = [['url' => $pageUrl, 'sha' => $htmlSha, 'type' => 'text/html; charset=' . self::charset()]];
        $blobs = [$htmlSha => ['data' => $html]];
        $used = 1024 + 1024 + 512 + self::padded(strlen($html)) + strlen((string) json_encode(['v' => 1, 'page' => $pageUrl, 'device' => $device, 'entries' => $entries], JSON_UNESCAPED_SLASHES));
        if ($used > $budget) {
            return 'html_over_cap';
        }
        $full = false;
        foreach (['css', 'font', 'script', 'atf', 'image'] as $kind) {
            foreach ($lists[$kind] as $item) {
                if ($probe['loopback']) {
                    break 2;
                }
                if ($full || count($entries) >= self::MAX_ENTRIES) {
                    $omitted++;
                    $why['cap'] = (int) ($why['cap'] ?? 0) + 1;
                    continue;
                }
                $reach = self::reach($item['url'], $probe);
                if ($reach !== 'ok') {
                    $omitted++;
                    $why[$reach] = (int) ($why[$reach] ?? 0) + 1;
                    continue;
                }
                $size = (int) @filesize($item['file']);
                $sha = hash_file('sha256', $item['file']);
                if ($size <= 0 || !is_string($sha)) {
                    continue;
                }
                $entry = ['url' => $item['url'], 'sha' => $sha, 'type' => self::mime($item['url'])];
                $cost = strlen((string) json_encode($entry, JSON_UNESCAPED_SLASHES)) + 1 + (isset($blobs[$sha]) ? 0 : 512 + self::padded($size));
                if ($used + $cost > $budget || $used + $cost > self::UNPACKED_CAP) {
                    $full = true;
                    $omitted++;
                    $why['cap'] = (int) ($why['cap'] ?? 0) + 1;
                    continue;
                }
                $used += $cost;
                $entries[] = $entry;
                if (!isset($blobs[$sha])) {
                    $blobs[$sha] = ['file' => $item['file'], 'size' => $size];
                }
            }
        }
        if ($probe['loopback']) {
            $entries = [$entries[0]];
            $blobs = [$htmlSha => $blobs[$htmlSha]];
            $omitted = $probe['found'];
            $why = $omitted > 0 ? ['loopback' => $omitted] : [];
        }
        $written = self::write_tar($pageUrl, $device, $entries, $blobs);
        if (is_string($written)) {
            return $written;
        }
        if ((int) @filesize($written['file']) > $cap) {
            self::cleanup($written['dir'], $written['file']);
            return 'over_cap';
        }
        return ['file' => $written['file'], 'dir' => $written['dir'], 'n' => count($entries), 'omitted' => $omitted, 'why' => $why];
    }

    private static function probe()
    {
        $budget = (float) apply_filters('wpc_crit_snapshot_check_budget', self::CHECK_BUDGET);
        $dead = function_exists('get_option') && get_option('wpc_loopback_status', '') === 'fail';
        return [
            'until' => microtime(true) + max(0.0, min(30.0, $budget)),
            'n' => 0,
            'unreachable' => 0,
            'found' => 0,
            'seen' => [],
            'ht' => [],
            'loopback' => $dead,
        ];
    }

    private static function access_gated($real, array &$probe, $url = '')
    {
        $real = (string) $real;
        if (!isset($probe['maps'])) {
            self::access_maps($probe);
        }
        $paths = [];
        $own = $url !== '' ? (string) parse_url((string) $url, PHP_URL_PATH) : '';
        if ($own !== '') {
            $paths[] = rawurldecode($own);
        }
        foreach ($probe['maps'] as $map) {
            if (strpos($real, $map[2] . '/') === 0) {
                $paths[] = $map[0] . substr($real, strlen($map[2]));
            }
        }
        $chains = [];
        foreach (array_unique($paths) as $path) {
            if ($path === '' || $path[0] !== '/' || strpos($path, '..') !== false) {
                continue;
            }
            foreach ($probe['docs'] as $doc) {
                if ((string) @realpath($doc . $path) === $real) {
                    $chains[$doc . "\0" . $path] = [$doc, $doc . $path];
                }
            }
        }
        $stop = '';
        foreach ($probe['rdocs'] as $doc) {
            if (strpos($real, $doc . '/') === 0 && ($stop === '' || strlen($doc) < strlen($stop))) {
                $stop = $doc;
            }
        }
        if ($stop === '') {
            foreach ([defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : ''] as $dir) {
                $r = $dir !== '' ? rtrim((string) @realpath($dir), '/') : '';
                if ($r !== '' && strpos($real, $r . '/') === 0) {
                    $stop = $r;
                }
            }
        }
        if ($stop === '') {
            foreach (self::roots() as $root) {
                $root = rtrim($root, '/');
                if (strpos($real, $root . '/') === 0 && strlen($root) > strlen($stop)) {
                    $stop = $root;
                }
            }
        }
        if ($stop === '') {
            return true;
        }
        $chains[$stop . "\0"] = [$stop, $real];
        foreach ($chains as $chain) {
            if (!self::access_open($chain[0], $chain[1], $probe)) {
                return true;
            }
        }
        return false;
    }

    private static function access_maps(array &$probe)
    {
        $up = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        $pairs = [
            [function_exists('site_url') ? (string) site_url('/') : '', defined('ABSPATH') ? (string) ABSPATH : ''],
            [defined('WP_CONTENT_URL') ? (string) WP_CONTENT_URL : '', defined('WP_CONTENT_DIR') ? (string) WP_CONTENT_DIR : ''],
            [is_array($up) && !empty($up['baseurl']) ? (string) $up['baseurl'] : '', is_array($up) && !empty($up['basedir']) ? (string) $up['basedir'] : ''],
        ];
        $maps = [];
        $docs = [];
        foreach ($pairs as $pair) {
            $dir = rtrim($pair[1], '/');
            if ($dir === '' || $pair[0] === '') {
                continue;
            }
            $path = rtrim(rawurldecode((string) parse_url($pair[0], PHP_URL_PATH)), '/');
            $real = rtrim((string) @realpath($dir), '/');
            if ($real !== '') {
                $maps[] = [$path, $dir, $real];
            }
            if ($path === '') {
                $docs[] = $dir;
            } elseif (strlen($dir) > strlen($path) && substr($dir, -strlen($path)) === $path) {
                $docs[] = substr($dir, 0, -strlen($path));
            }
        }
        $root = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/') : '';
        if ($root !== '' && @is_dir($root)) {
            $docs[] = $root;
        }
        $probe['maps'] = $maps;
        $probe['docs'] = [];
        $probe['rdocs'] = [];
        foreach (array_unique($docs) as $doc) {
            $r = rtrim((string) @realpath($doc), '/');
            if ($r !== '') {
                $probe['docs'][] = $doc;
                $probe['rdocs'][] = $r;
            }
        }
        $probe['rdocs'] = array_values(array_unique($probe['rdocs']));
    }

    private static function access_open($top, $file, array &$probe)
    {
        $dir = dirname($file);
        if ($dir !== $top && strpos($dir, $top . '/') !== 0) {
            return false;
        }
        $dirs = [$top];
        $at = $top;
        $rest = trim(substr($dir, strlen($top)), '/');
        foreach ($rest === '' ? [] : explode('/', $rest) as $seg) {
            $at .= '/' . $seg;
            $dirs[] = $at;
        }
        $base = basename($file);
        $order = [];
        $later = [];
        foreach ($dirs as $d) {
            $path = $d . '/.htaccess';
            if (!array_key_exists($path, $probe['ht'])) {
                clearstatcache(true, $path);
                if (!@file_exists($path)) {
                    $probe['ht'][$path] = [];
                } elseif (!@is_file($path) || !@is_readable($path)) {
                    $probe['ht'][$path] = null;
                } else {
                    $probe['ht'][$path] = self::access_parse((string) @file_get_contents($path, false, null, 0, 1048576));
                }
            }
            $secs = $probe['ht'][$path];
            if ($secs === null) {
                return false;
            }
            if ($secs) {
                $order[] = $secs[0];
                foreach (array_slice($secs, 1) as $sec) {
                    $later[] = $sec;
                }
            }
        }
        foreach ($later as $sec) {
            if (empty($sec['off']) && ($sec['bad'] || ($sec['re'] ? preg_match("\x01" . $sec['p'] . "\x01", $base) === 1 : (self::access_is_glob($sec['p']) ? fnmatch($sec['p'], $base) : $sec['p'] === $base)))) {
                $order[] = $sec;
            }
        }
        $authz = 'g';
        $compat = null;
        foreach ($order as $sec) {
            if ($sec['closed']) {
                return false;
            }
            if ($sec['authz'] !== null) {
                if ($sec['merge'] === 'or') {
                    $authz = $authz === 'g' || $sec['authz'] === 'g' ? 'g' : 'd';
                } elseif ($sec['merge'] === 'and') {
                    $authz = $authz === 'g' && $sec['authz'] === 'g' ? 'g' : 'd';
                } else {
                    $authz = $sec['authz'];
                }
            }
            if ($sec['compat'] !== null) {
                $compat = $sec['compat'];
            }
            if ($sec['unpc'] && $compat !== null) {
                $compat['any'] = false;
            }
        }
        $ok = $compat === null || $compat['ok'];
        return $compat !== null && $compat['any'] ? ($ok || $authz === 'g') : ($ok && $authz === 'g');
    }

    private static function access_parse($text)
    {
        $new = function ($p, $re) {
            return ['p' => $p, 're' => $re, 'bad' => false, 'off' => false, 'closed' => false, 'az' => false, 'req' => [], 'merge' => 'off', 'c' => null, 'unpc' => false];
        };
        $secs = [$new(null, false)];
        $cur = 0;
        $frames = [];
        foreach (preg_split('/\r\n|\r|\n/', preg_replace('/\\\\\r?\n/', '', (string) $text)) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $live = true;
            $odd = false;
            $na = false;
            $unp = false;
            foreach ($frames as $f) {
                $live = $live && $f['on'];
                $odd = $odd || $f['odd'];
                $na = $na || $f['na'];
                $unp = $unp || $f['unp'];
            }
            if ($line[0] === '<') {
                if (preg_match('#^</([A-Za-z]+)>$#', $line, $m)) {
                    $f = array_pop($frames);
                    if ($f === null || strcasecmp($f['t'], $m[1]) !== 0) {
                        return null;
                    }
                    if ($f['sec'] !== null) {
                        $cur = $f['sec'];
                    }
                    if ($f['node'] !== null && $live && !$odd) {
                        if ($f['node'] === 'all' && !$f['pos']) {
                            return null;
                        }
                        if (!self::access_put($frames, $secs[$cur], self::access_node($f['node'], $f['kids']), $f['node'] === 'none')) {
                            return null;
                        }
                    }
                    continue;
                }
                if (!preg_match('#^<([A-Za-z]+)(?:\s+(.*?))?\s*>$#', $line, $m)) {
                    return null;
                }
                $name = strtolower($m[1]);
                $arg = isset($m[2]) ? trim($m[2]) : '';
                $f = ['t' => $m[1], 'on' => true, 'odd' => false, 'na' => false, 'unp' => false, 'sec' => null, 'node' => null, 'kids' => [], 'pos' => false];
                if ($name === 'files' || $name === 'filesmatch') {
                    foreach ($frames as $g) {
                        if (in_array(strtolower($g['t']), ['files', 'filesmatch', 'limit', 'limitexcept', 'requireall', 'requireany', 'requirenone'], true)) {
                            return null;
                        }
                    }
                    $words = self::conf_words($arg);
                    $re = $name === 'filesmatch';
                    if (!$re && $words && $words[0] === '~') {
                        $re = true;
                        array_shift($words);
                    }
                    if (!$words) {
                        return null;
                    }
                    $sec = $new($words[0], $re);
                    $sec['off'] = !$live;
                    $sec['bad'] = $re && @preg_match("\x01" . $words[0] . "\x01", '') === false;
                    $sec['closed'] = $sec['bad'];
                    $secs[] = $sec;
                    $f['sec'] = $cur;
                    $cur = count($secs) - 1;
                } elseif ($name === 'ifmodule') {
                    $neg = $arg !== '' && $arg[0] === '!';
                    $mod = trim($neg ? substr($arg, 1) : $arg, " \t\"'");
                    $known = self::access_module_loaded($mod);
                    $f['on'] = !($neg && $known);
                    $f['unp'] = !($known && !$neg);
                } elseif ($name === 'limit' || $name === 'limitexcept') {
                    $methods = preg_split('/\s+/', $arg);
                    if (!self::access_methods_known($methods)) {
                        $f['odd'] = true;
                    }
                    $get = in_array('GET', $methods, true) || in_array('HEAD', $methods, true);
                    $f['na'] = $name === 'limit' ? !$get : $get;
                } elseif ($name === 'requireall' || $name === 'requireany' || $name === 'requirenone') {
                    $f['node'] = substr($name, 7);
                } else {
                    $f['odd'] = true;
                }
                $frames[] = $f;
                continue;
            }
            if (!preg_match('/^(Require|Allow|Deny|Order|Satisfy|AuthMerging)(?:\s+(.*))?$/i', $line, $m) || !$live) {
                continue;
            }
            if ($odd) {
                $secs[$cur]['closed'] = true;
                continue;
            }
            $word = strtolower($m[1]);
            $rawArg = isset($m[2]) ? trim($m[2]) : '';
            $arg = strtolower($rawArg);
            $words = $arg === '' ? [] : preg_split('/\s+/', $arg);
            if ($word === 'require') {
                if (!$words) {
                    return null;
                }
                $given = preg_split('/\s+/', $rawArg);
                $head = $words[0] === 'not' ? 1 : 0;
                if (($given[0] !== $words[0]) || (isset($given[$head]) && $given[$head] !== $words[$head])) {
                    return null;
                }
                $v = $words[0] === 'not' ? 'n' : 'd';
                if ($words[0] === 'all') {
                    $v = ($words[1] ?? '') === 'granted' ? 'g' : (($words[1] ?? '') === 'denied' ? 'd' : '');
                } elseif ($words[0] === 'method' || ($words[0] === 'not' && ($words[1] ?? '') === 'method')) {
                    $methods = array_slice($given, $head + 1);
                    if (!self::access_methods_known($methods)) {
                        return null;
                    }
                    $hit = in_array('GET', $methods, true) || in_array('HEAD', $methods, true);
                    $v = $words[0] === 'method' ? ($hit ? 'g' : 'd') : ($hit ? 'd' : 'n');
                } elseif ($words[0] === 'not' && (($words[1] ?? '') === 'expr' || ($words[1] ?? '') . ' ' . ($words[2] ?? '') === 'all granted')) {
                    $v = 'd';
                }
                if ($v === '') {
                    return null;
                }
                if ($unp && ($v === 'g' || $na)) {
                    continue;
                }
                $secs[$cur]['az'] = true;
                if (!self::access_put($frames, $secs[$cur], $na ? 'n' : $v, $words[0] === 'not')) {
                    return null;
                }
                continue;
            }
            if ($word === 'authmerging') {
                if (!in_array($arg, ['off', 'and', 'or'], true)) {
                    return null;
                }
                if ($unp && $arg !== 'and') {
                    continue;
                }
                $secs[$cur]['merge'] = $arg;
                continue;
            }
            $c = $secs[$cur]['c'] !== null ? $secs[$cur]['c'] : ['order' => 'deny,allow', 'allow' => false, 'deny' => false, 'any' => false];
            if ($unp) {
                $secs[$cur]['unpc'] = true;
            }
            if ($na) {
                if (!$unp) {
                    $secs[$cur]['c'] = $c;
                }
                continue;
            }
            $args = array_map('strtolower', self::conf_words($rawArg));
            if ($word === 'order') {
                if (count($args) !== 1 || !in_array($args[0], ['deny,allow', 'allow,deny', 'mutual-failure'], true)) {
                    return null;
                }
                if ($unp && $args[0] === 'deny,allow') {
                    continue;
                }
                $c['order'] = $args[0];
            } elseif ($word === 'satisfy') {
                if (count($args) !== 1 || ($args[0] !== 'any' && $args[0] !== 'all')) {
                    return null;
                }
                if ($unp) {
                    if ($args[0] === 'all') {
                        $secs[$cur]['closed'] = true;
                    }
                    continue;
                }
                $c['any'] = $args[0] === 'any';
            } else {
                if (count($args) < 2 || $args[0] !== 'from') {
                    return null;
                }
                foreach (array_slice($args, 1) as $w) {
                    if ($word === 'deny' && strpos($w, 'env=!') === 0) {
                        $secs[$cur]['closed'] = true;
                    }
                }
                $all = in_array('all', array_slice($args, 1), true);
                if ($unp && !($all && $word === 'deny')) {
                    continue;
                }
                if ($all) {
                    $c[$word] = true;
                }
            }
            $secs[$cur]['c'] = $c;
        }
        if ($frames) {
            return null;
        }
        foreach ($secs as $i => $sec) {
            $c = $sec['c'];
            $secs[$i]['authz'] = $sec['az'] ? (self::access_node('any', $sec['req']) === 'd' ? 'd' : 'g') : null;
            $secs[$i]['compat'] = $c === null ? null : ['ok' => $c['order'] === 'deny,allow' ? (!$c['deny'] || $c['allow']) : ($c['allow'] && !$c['deny']), 'any' => $c['any']];
        }
        return $secs;
    }

    private static function access_module_loaded($mod)
    {
        $loaded = ['authz_core', 'authz_host', 'setenvif'];
        foreach ($loaded as $name) {
            if ($mod === 'mod_' . $name . '.c' || $mod === $name . '_module') {
                return true;
            }
        }
        return false;
    }

    private static function access_methods_known(array $methods)
    {
        $known = ['GET', 'HEAD', 'PUT', 'POST', 'DELETE', 'CONNECT', 'OPTIONS', 'PATCH', 'PROPFIND', 'PROPPATCH', 'MKCOL', 'COPY', 'MOVE', 'LOCK', 'UNLOCK',
            'VERSION-CONTROL', 'CHECKOUT', 'UNCHECKOUT', 'CHECKIN', 'UPDATE', 'LABEL', 'REPORT', 'MKWORKSPACE', 'MKACTIVITY', 'BASELINE-CONTROL', 'MERGE'];
        foreach ($methods as $mt) {
            if (!in_array($mt, $known, true)) {
                return false;
            }
        }
        return (bool) $methods;
    }

    private static function access_is_glob($p)
    {
        for ($i = 0, $n = strlen($p); $i < $n; $i++) {
            if ($p[$i] === '\\') {
                $i++;
            } elseif ($p[$i] === '*' || $p[$i] === '?' || $p[$i] === '[') {
                return true;
            }
        }
        return false;
    }

    private static function access_put(array &$frames, array &$sec, $v, $neg = false)
    {
        for ($i = count($frames) - 1; $i >= 0; $i--) {
            if ($frames[$i]['node'] !== null) {
                if ($neg && $frames[$i]['node'] !== 'all') {
                    return false;
                }
                $frames[$i]['kids'][] = $v;
                $frames[$i]['pos'] = $frames[$i]['pos'] || !$neg;
                return true;
            }
        }
        if ($neg) {
            return false;
        }
        $sec['req'][] = $v;
        return true;
    }

    private static function access_node($type, array $kids)
    {
        $g = in_array('g', $kids, true);
        $d = in_array('d', $kids, true);
        if ($type === 'none') {
            return $g ? 'd' : 'n';
        }
        if ($type === 'all') {
            return $d ? 'd' : ($g ? 'g' : 'n');
        }
        return $g ? 'g' : ($d ? 'd' : 'n');
    }

    private static function conf_words($arg)
    {
        $words = [];
        $arg = (string) $arg;
        $n = strlen($arg);
        $i = 0;
        while ($i < $n) {
            while ($i < $n && ctype_space($arg[$i])) {
                $i++;
            }
            if ($i >= $n) {
                break;
            }
            $quote = $arg[$i] === '"' || $arg[$i] === "'" ? $arg[$i] : '';
            $start = $quote !== '' ? ++$i : $i;
            while ($i < $n && ($quote !== '' ? $arg[$i] !== $quote : !ctype_space($arg[$i]))) {
                $i += $quote !== '' && $arg[$i] === '\\' && $i + 1 < $n && $arg[$i + 1] === $quote ? 2 : 1;
            }
            $raw = substr($arg, $start, $i - $start);
            if ($quote !== '' && $i < $n) {
                $i++;
            }
            $word = '';
            for ($j = 0, $m = strlen($raw); $j < $m; $j++) {
                if ($raw[$j] === '\\' && $j + 1 < $m && ($raw[$j + 1] === '\\' || ($quote !== '' && $raw[$j + 1] === $quote))) {
                    $j++;
                }
                $word .= $raw[$j];
            }
            $words[] = $word;
        }
        return $words;
    }

    private static function reach($url, array &$probe)
    {
        $url = (string) $url;
        if (isset($probe['seen'][$url])) {
            return $probe['seen'][$url];
        }
        $why = self::ask($url, $probe);
        if ($why !== 'loopback' && $why !== 'budget') {
            $probe['seen'][$url] = $why;
        }
        return $why;
    }

    private static function ask($url, array &$probe)
    {
        if ($probe['loopback']) {
            return 'loopback';
        }
        $left = $probe['until'] - microtime(true);
        if ($left <= 0) {
            return 'budget';
        }
        $args = [
            'timeout' => max(0.5, min((float) self::CHECK_TIMEOUT, $left)),
            'redirection' => 0,
            'sslverify' => wpc_tls_loopback_sslverify($url),
            'headers' => [],
            'cookies' => [],
        ];
        if (defined('WPS_IC_API_USERAGENT')) {
            $args['user-agent'] = WPS_IC_API_USERAGENT;
        }
        $reply = wpc_tls_request('wp_remote_head', $url, $args);
        $code = is_wp_error($reply) ? 0 : (int) wp_remote_retrieve_response_code($reply);
        $probe['n']++;
        if ($code === 200) {
            return 'ok';
        }
        if ($code >= 300 && $code < 400) {
            return 'redirect';
        }
        if ($code === 401 || $code === 403) {
            return 'denied';
        }
        if ($code === 404) {
            return 'missing';
        }
        if ($code <= 0) {
            $probe['unreachable']++;
            if ($probe['n'] === self::CHECK_DEAD && $probe['unreachable'] === self::CHECK_DEAD) {
                $probe['loopback'] = true;
            }
            return 'unreachable';
        }
        return 'status';
    }

    private static function padded($size)
    {
        return (int) (ceil($size / 512) * 512);
    }

    private static function write_tar($pageUrl, $device, array $entries, array $blobs)
    {
        $base = self::upload_base();
        if ($base === '') {
            return 'no_uploads';
        }
        $dir = $base . '/wpc-snapshot-' . bin2hex(random_bytes(6));
        if (!@mkdir($dir, 0700)) {
            return 'no_temp';
        }
        $file = $dir . '/s.tar.gz';
        $gz = @gzopen($file, 'wb6');
        if (!$gz) {
            @rmdir($dir);
            return 'no_gzip';
        }
        $ok = true;
        $manifest = (string) json_encode(['v' => 1, 'page' => $pageUrl, 'device' => $device, 'entries' => $entries], JSON_UNESCAPED_SLASHES);
        $ok = $ok && self::tar_string($gz, 'manifest.json', $manifest);
        foreach ($blobs as $sha => $blob) {
            if (!$ok) {
                break;
            }
            $name = 'blobs/' . $sha;
            $ok = isset($blob['data']) ? self::tar_string($gz, $name, $blob['data']) : self::tar_file($gz, $name, $blob['file'], (int) $blob['size'], $sha);
        }
        $ok = $ok && gzwrite($gz, str_repeat("\0", 1024)) === 1024;
        gzclose($gz);
        if (!$ok) {
            self::cleanup($dir, $file);
            return 'pack_write';
        }
        return ['file' => $file, 'dir' => $dir];
    }

    private static function tar_header($name, $size)
    {
        $h = str_pad($name, 100, "\0")
            . "0000644\0" . "0000000\0" . "0000000\0"
            . sprintf('%011o', $size) . "\0"
            . sprintf('%011o', time()) . "\0"
            . '        ' . '0' . str_repeat("\0", 100)
            . "ustar\0" . '00'
            . str_pad('', 32, "\0") . str_pad('', 32, "\0")
            . "0000000\0" . "0000000\0"
            . str_repeat("\0", 155);
        $h = str_pad($h, 512, "\0");
        $sum = 0;
        for ($i = 0; $i < 512; $i++) {
            $sum += ord($h[$i]);
        }
        return substr_replace($h, sprintf('%06o', $sum) . "\0 ", 148, 8);
    }

    private static function tar_string($gz, $name, $data)
    {
        $len = strlen($data);
        $pad = self::padded($len) - $len;
        return gzwrite($gz, self::tar_header($name, $len)) === 512
            && ($len === 0 || gzwrite($gz, $data) === $len)
            && ($pad === 0 || gzwrite($gz, str_repeat("\0", $pad)) === $pad);
    }

    private static function tar_file($gz, $name, $path, $size, $sha)
    {
        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return false;
        }
        $ctx = hash_init('sha256');
        $done = 0;
        $ok = gzwrite($gz, self::tar_header($name, $size)) === 512;
        while ($ok && $done < $size && !feof($fh)) {
            $chunk = (string) fread($fh, (int) min(65536, $size - $done));
            if ($chunk === '') {
                break;
            }
            hash_update($ctx, $chunk);
            $ok = gzwrite($gz, $chunk) === strlen($chunk);
            $done += strlen($chunk);
        }
        fclose($fh);
        if (!$ok || $done !== $size || hash_final($ctx) !== $sha) {
            return false;
        }
        $pad = self::padded($size) - $size;
        return $pad === 0 || gzwrite($gz, str_repeat("\0", $pad)) === $pad;
    }

    private static function cleanup($dir, $file)
    {
        if (is_string($file) && $file !== '' && @is_file($file)) {
            @unlink($file);
        }
        if (is_string($dir) && $dir !== '' && @is_dir($dir)) {
            @rmdir($dir);
        }
    }

    private static function host($url)
    {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
        return (string) preg_replace('/^www\./', '', $host);
    }

    private static function ext($url)
    {
        $path = (string) parse_url((string) $url, PHP_URL_PATH);
        $base = basename($path);
        if ($base === '' || $base[0] === '.') {
            return '';
        }
        $dot = strrpos($base, '.');
        return $dot === false ? '' : strtolower(substr($base, $dot + 1));
    }

    private static function kind($url)
    {
        $map = [
            'css' => 'css',
            'woff2' => 'font', 'woff' => 'font', 'ttf' => 'font', 'otf' => 'font', 'eot' => 'font',
            'js' => 'script', 'mjs' => 'script',
            'png' => 'image', 'jpg' => 'image', 'jpeg' => 'image', 'gif' => 'image', 'webp' => 'image', 'avif' => 'image', 'svg' => 'image', 'ico' => 'image',
        ];
        $ext = self::ext($url);
        return isset($map[$ext]) ? $map[$ext] : '';
    }

    private static function mime($url)
    {
        $map = [
            'css' => 'text/css', 'js' => 'text/javascript', 'mjs' => 'text/javascript',
            'woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf', 'otf' => 'font/otf', 'eot' => 'application/vnd.ms-fontobject',
            'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
            'avif' => 'image/avif', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon',
        ];
        $ext = self::ext($url);
        if ($ext === 'css') {
            return 'text/css; charset=' . self::charset();
        }
        return isset($map[$ext]) ? $map[$ext] : 'application/octet-stream';
    }

    public static function resolve($ref, $base, $pageHost)
    {
        $ref = trim(html_entity_decode((string) $ref, ENT_QUOTES), " \t\n\r\"'");
        if ($ref === '' || $ref[0] === '#' || preg_match('#^(data|blob|javascript|about|mailto|tel):#i', $ref)) {
            return '';
        }
        $ref = (string) preg_replace('/#.*$/', '', $ref);
        $b = parse_url((string) $base);
        if (!is_array($b) || empty($b['host']) || empty($b['scheme'])) {
            return '';
        }
        if (strpos($ref, '//') === 0) {
            $ref = $b['scheme'] . ':' . $ref;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $ref)) {
            $url = $ref;
            $rawPath = (string) parse_url($url, PHP_URL_PATH);
            if (strpos(rawurldecode($rawPath), '..') !== false) {
                return '';
            }
        } else {
            $origin = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
            $query = '';
            if (($q = strpos($ref, '?')) !== false) {
                $query = substr($ref, $q);
                $ref = substr($ref, 0, $q);
            }
            if ($ref === '') {
                return '';
            }
            $path = $ref[0] === '/' ? $ref : preg_replace('#/[^/]*$#', '/', isset($b['path']) ? $b['path'] : '/') . $ref;
            $out = [];
            foreach (explode('/', $path) as $i => $seg) {
                if ($seg === '..') {
                    if (count($out) <= 1) {
                        return '';
                    }
                    array_pop($out);
                } elseif ($seg !== '.' || $i === 0) {
                    $out[] = $seg;
                }
            }
            $url = $origin . implode('/', $out) . $query;
        }
        $p = parse_url($url);
        if (!is_array($p) || empty($p['host']) || !in_array(strtolower((string) ($p['scheme'] ?? '')), ['http', 'https'], true)) {
            return '';
        }
        if (self::host($url) !== $pageHost || isset($p['user']) || isset($p['pass'])) {
            return '';
        }
        return $url;
    }

    private static function page_refs($html, $pageUrl, $pageHost)
    {
        $out = [];
        $add = function ($ref) use (&$out, $pageUrl, $pageHost) {
            $url = self::resolve($ref, $pageUrl, $pageHost);
            if ($url !== '') {
                $out[] = $url;
            }
        };
        $srcset = function ($value) use ($add) {
            foreach (explode(',', (string) $value) as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $pieces = preg_split('/\s+/', $part);
                    if ($pieces === false) {
                        self::$refBad++;
                        continue;
                    }
                    $add((string) $pieces[0]);
                }
            }
        };
        $tagsFound = preg_match_all('#<(link|script|img|source|style)\b([^>]*)>#i', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        if ($tagsFound === false) {
            self::$refBad++;
        } elseif ($tagsFound > 0) {
            foreach ($tags as $tag) {
                $name = strtolower($tag[1][0]);
                $attrs = self::attrs($tag[2][0]);
                if ($name === 'link') {
                    $rel = strtolower((string) ($attrs['rel'] ?? ''));
                    $relMatch = preg_match('/\b(stylesheet|preload|modulepreload|icon|apple-touch-icon)\b/', $rel);
                    if ($relMatch === false) {
                        self::$refBad++;
                    } elseif ($relMatch === 1 && isset($attrs['href'])) {
                        $add($attrs['href']);
                    }
                    if (isset($attrs['imagesrcset'])) {
                        $srcset($attrs['imagesrcset']);
                    }
                } elseif ($name === 'script') {
                    if (isset($attrs['src'])) {
                        $add($attrs['src']);
                    }
                } elseif ($name === 'style') {
                    $end = stripos($html, '</style>', $tag[0][1]);
                    if ($end !== false) {
                        $body = substr($html, $tag[0][1], $end - $tag[0][1]);
                        foreach (self::css_refs($body, $pageUrl, $pageHost) as $ref) {
                            $out[] = $ref;
                        }
                    }
                } else {
                    foreach (['src', 'data-src'] as $a) {
                        if (isset($attrs[$a])) {
                            $add($attrs[$a]);
                        }
                    }
                    foreach (['srcset', 'data-srcset'] as $a) {
                        if (isset($attrs[$a])) {
                            $srcset($attrs[$a]);
                        }
                    }
                }
            }
        }
        return array_values(array_unique($out));
    }

    private static function attrs($raw)
    {
        $attrs = [];
        $read = preg_match_all('#([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))#', (string) $raw, $m, PREG_SET_ORDER);
        if ($read === false) {
            self::$refBad++;
        } elseif ($read > 0) {
            foreach ($m as $a) {
                $value = isset($a[5]) && $a[5] !== '' ? $a[5] : (isset($a[4]) && $a[4] !== '' ? $a[4] : $a[3]);
                $name = strtolower($a[1]);
                if (!isset($attrs[$name])) {
                    $attrs[$name] = $value;
                }
            }
        }
        return $attrs;
    }

    private static function css_refs($css, $base, $pageHost)
    {
        $out = [];
        $bare = preg_replace('#/\*.*?\*/#s', '', (string) $css);
        if (!is_string($bare)) {
            self::$refBad++;
            return [];
        }
        $css = $bare;
        $imports = preg_match_all('#@import\s+(?:url\(\s*)?["\']?([^"\')\s;]+)#i', $css, $m);
        if ($imports === false) {
            self::$refBad++;
        } elseif ($imports > 0) {
            foreach ($m[1] as $ref) {
                $out[] = $ref;
            }
        }
        $urlRefs = preg_match_all('#url\(\s*(["\']?)([^"\')]+)\1\s*\)#i', $css, $m);
        if ($urlRefs === false) {
            self::$refBad++;
        } elseif ($urlRefs > 0) {
            foreach ($m[2] as $ref) {
                $out[] = $ref;
            }
        }
        $urls = [];
        foreach ($out as $ref) {
            $url = self::resolve($ref, $base, $pageHost);
            if ($url !== '') {
                $urls[] = $url;
            }
        }
        return array_values(array_unique($urls));
    }

    private static function roots()
    {
        $up = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        $raw = [
            defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : '',
            defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : '',
            defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : '',
            function_exists('get_theme_root') ? (string) get_theme_root() : '',
            is_array($up) && !empty($up['basedir']) ? (string) $up['basedir'] : '',
            defined('ABSPATH') && defined('WPINC') ? rtrim(ABSPATH, '/') . '/' . WPINC : '',
        ];
        $roots = [];
        foreach ($raw as $dir) {
            $real = $dir !== '' ? @realpath($dir) : false;
            if (is_string($real) && $real !== '' && dirname($real) !== $real) {
                $roots[] = rtrim($real, '/') . '/';
            }
        }
        return array_values(array_unique($roots));
    }

    public static function file_for($url, $pageHost)
    {
        $p = parse_url((string) $url);
        if (!is_array($p) || empty($p['host']) || self::host($url) !== $pageHost) {
            return '';
        }
        $path = rawurldecode((string) ($p['path'] ?? ''));
        if ($path === '' || $path[0] !== '/' || strpos($path, '..') !== false || strpos($path, "\0") !== false || strpos($path, '\\') !== false) {
            return '';
        }
        $kind = self::kind($url);
        if ($kind === '' || preg_match('#/\.|\.php|wp-config|\.htaccess|\.env|\.log$#i', $path)) {
            return '';
        }
        $plain = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . $path;
        $candidates = [];
        $up = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        if (is_array($up) && !empty($up['basedir']) && !empty($up['baseurl'])) {
            $upPath = rtrim((string) parse_url((string) $up['baseurl'], PHP_URL_PATH), '/');
            if ($upPath !== '' && strpos($path, $upPath . '/') === 0) {
                $candidates[] = rtrim((string) $up['basedir'], '/') . substr($path, strlen($upPath));
            }
        }
        if (defined('WP_CONTENT_URL') && defined('WP_CONTENT_DIR')) {
            $contentPath = rtrim((string) parse_url(WP_CONTENT_URL, PHP_URL_PATH), '/');
            if ($contentPath !== '' && strpos($path, $contentPath . '/') === 0) {
                $candidates[] = rtrim(WP_CONTENT_DIR, '/') . substr($path, strlen($contentPath));
            }
        }
        if (function_exists('wpc_nextgen_url_to_path')) {
            $candidates[] = (string) wpc_nextgen_url_to_path($plain);
        }
        $real = '';
        foreach ($candidates as $file) {
            $real = $file !== '' ? (function_exists('wpc_install_file_real') ? wpc_install_file_real($file) : (string) @realpath($file)) : '';
            if (is_string($real) && $real !== '' && @is_file($real)) {
                break;
            }
            $real = '';
        }
        if (!is_string($real) || $real === '' || !@is_file($real) || !@is_readable($real) || self::kind($real) !== $kind) {
            return '';
        }
        $base = basename($real);
        if ($base === '' || $base[0] === '.' || preg_match('#\.php|wp-config|\.htaccess|\.env|\.log$#i', $base)) {
            return '';
        }
        $inRoot = '';
        foreach (self::roots() as $root) {
            if (strpos($real, $root) === 0 && strlen($root) > strlen($inRoot)) {
                $inRoot = $root;
            }
        }
        if ($inRoot === '' || self::denied($real, $inRoot)) {
            return '';
        }
        return $real;
    }

    public static function denied($real, $root)
    {
        $content = defined('WP_CONTENT_DIR') ? (string) @realpath(WP_CONTENT_DIR) : '';
        $content = $content !== '' ? rtrim($content, '/') . '/' : '';
        $top = $content !== '' && strpos($real, $content) === 0 ? $content : $root;
        $rel = substr(dirname($real), strlen(rtrim($top, '/')));
        foreach (explode('/', trim((string) $rel, '/')) as $seg) {
            if ($seg === '') {
                continue;
            }
            $seg = strtolower($seg);
            if ($seg[0] === '.') {
                return 'dot_dir';
            }
            foreach (array_merge(self::DENIED_DIRS, self::PRIVATE_DIRS) as $pattern) {
                if (fnmatch($pattern, $seg)) {
                    return 'name:' . $pattern;
                }
            }
        }
        if (defined('WPS_IC_LOG') && $content !== '') {
            $logs = $content . 'cache/logs/';
            if (strpos($real, $logs) === 0) {
                return 'private';
            }
        }
        if ($content !== '' && function_exists('is_multisite') && is_multisite()) {
            $base = self::upload_base();
            $current = $base !== '' ? (string) @realpath($base) : '';
            $current = $current !== '' ? rtrim($current, '/') . '/' : '';
            foreach ([$content . 'uploads/', $content . 'blogs.dir/'] as $shared) {
                if (strpos($real, $shared) !== 0) {
                    continue;
                }
                if ($current === '' || strpos($real, $current) !== 0 || ($current === $content . 'uploads/' && strpos($real, $current . 'sites/') === 0)) {
                    return 'other_blog';
                }
            }
        }
        return '';
    }

    private static function atf_stems($key)
    {
        $dir = function_exists('wpc_crit_dir') ? wpc_crit_dir($key) : '';
        if ($dir === '' || !@is_file($dir . 'lcp.json')) {
            return [];
        }
        $j = json_decode((string) @file_get_contents($dir . 'lcp.json'), true);
        if (!is_array($j) || empty($j['atf_images']) || !is_array($j['atf_images'])) {
            return [];
        }
        $rows = [];
        foreach ($j['atf_images'] as $k => $v) {
            if (is_array($v) && isset($v['stem'])) {
                $rows[] = $v;
            } elseif (is_array($v)) {
                foreach ($v as $row) {
                    if (is_array($row)) {
                        $rows[] = $row;
                    }
                }
            }
        }
        $stems = [];
        foreach ($rows as $row) {
            if (isset($row['stem']) && is_string($row['stem']) && $row['stem'] !== '') {
                $stems[strtolower($row['stem'])] = true;
            }
        }
        return array_keys($stems);
    }

    private static function is_atf($url, array $stems)
    {
        $name = strtolower(basename((string) parse_url((string) $url, PHP_URL_PATH)));
        $name = (string) preg_replace('/(?:\.(?:jpe?g|png|webp|avif|gif|svg))+$/i', '', $name);
        $bare = (string) preg_replace('/-\d+x\d+$/', '', $name);
        return in_array($name, $stems, true) || in_array($bare, $stems, true);
    }
}

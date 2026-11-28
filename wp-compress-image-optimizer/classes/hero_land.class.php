<?php

/**
 * Hero-first land: the AVIF twin of a page's hero is dispatched on demand, proven on disk, and named by the page only while the proof holds.
 *
 * Per-site cohorts, each off by default and each read through wpc_policy_cohort():
 *
 *   hero_land_first    when a page's lcp.json lands, every device's hero (lcp_element, and the atf_images rows stamped role hero) is
 *                      resolved to its attachment and rendition; a rendition whose twin is not landed is sent through the one image
 *                      dispatch door (wps_ic_image_optimize::dispatch($id, 'hero')); the manifest is pulled within a minute; the twin
 *                      is proven; a twin that is not proven is sent again on a bounded schedule. Nothing is scheduled, sent or
 *                      written while the cohort is off.
 *   hero_same_origin   rule 8: the hero's <img>, its preload and the CSS that paints it name the site-domain twin while its receipt
 *                      says landed and the file on disk is still the file that was proven (sameOriginPass(), twinFor()).
 *   atf_same_origin    every atf_images row of each device (up to ATF_MAX_ROWS rows) goes through the same land, proof, receipt and naming as
 *                      the hero; needs hero_same_origin; off_atf_same_origin restores the hero-only job set.
 *   hero_typed         typed sources, fallback-safe background declarations and same-origin rendering on both delivery lanes.
 *   hero_sheet_override a foreign stylesheet may be followed by a scoped typed background rule when its selector and cascade can be proven.
 *   hero_slider_lane   a slider's first slide that a hero row names takes the same lane as a plain <img>: the first Slider Revolution 7 slide's
 *                      image in its stashed module config, and the first .swiper-slide's <img> even when its address is in data-src or the
 *                      tag is loading=lazy (sliderOn(); kill filter wpc_hero_slider_lane).
 *
 * THE RECEIPT. Post meta `hero_land` on the attachment, a map twin-file-name => {state, at, sha, size, file}: `size` is the size label
 * of the rendition, `file` the twin's file name, `sha` the sha256 of the file on disk when the state was written. `state` is
 *   landed    all four checks passed
 *   pending   sent, nothing proven yet
 *   missing   no file on disk
 *   fake      a file that is not AVIF (bytes 4..12 are not ftypavif or ftypavis), or the same-origin HEAD did not answer 200 image/avif
 *   mismatch  the file's sha256 is not the sha256 the manifest announced (ic_local_variants[key].bytes_sha256)
 *   larger    the file is bigger than the CDN variant the page serves today (lcp_element fetched_bytes)
 *   unproven  every check that could be made passed, one could not be made (no recorded manifest sha, no HEAD, no served bytes)
 * Only `landed` is ever read as a reason to change a page. The retry book, post meta `hero_land_try`, a map file => {n, last, next,
 * why, gave_up, addr, served, key}, is the land report's list of tries and give-ups.
 *
 * THE IDEAL WIDTH. A hero is drawn at the width the service measured (`need_px`, its own device's, read through
 * wps_ic_atf_observation::needPxOf). When no size on disk has the upload's aspect and is at least that wide, the request also asks for one
 * ideal-width rendition: the need rounded up to 64 px, never past the width of the upload, named by wpc_v2_adaptive_variant_suffix() (the
 * name every read derives), sent as the per-variant entry of the envelope (`extra_variants`, AVIF only). A need that rounds to the upload's
 * own width asks for the upload itself (the scaled or unscaled file). The ideal rendition has its own receipt and its own proof.
 *
 * THE PROOF is the order file on disk, manifest sha, same-origin HEAD, size. The HEAD is a raw loopback to the site's own web server
 * (wps_ic_ajax::wpc_loopback_open_socket) that follows no redirect: a missing .avif that the plugin's fallbacks answer with a 302 to the
 * .jpg is not a landed file (classes/htaccess.class.php Missing Variant Fallback, addons/cdn/fast404-guard.php, addons/v2/v2-fast-404.php,
 * addons/v2/v2-rung-intercept.php), and a sibling rung streamed under the requested name has no file at the path.
 */
final class wps_ic_hero_land
{
    const META = 'hero_land';
    const META_TRY = 'hero_land_try';
    const SCAN_EVENT = 'wpc_hero_land_scan';
    const TICK_EVENT = 'wpc_hero_land_tick';
    const WALK_EVENT = 'wpc_hero_land_arm_walk';
    const WALK_OPTION = 'wpc_hero_land_arm_walk';
    const WALK_SLICE = 20;
    const WALK_EXAMINE = 200;
    const WALK_SPACING = 5;
    const SCAN_DEBOUNCE = 300;
    const SCAN_DELAY = 10;
    const PULL_AFTER = 45;
    const PROVE_AFTER = 100;
    const DOOR_AHEAD = 60;
    const RETRY_DELAYS = [300, 1800, 7200, 43200];
    const RETRY_DAILY = 86400;
    const MAX_TRIES = 10;
    const MAX_DEFERS = 12;
    const GIVE_UP_HOLD = 604800;
    const MAX_ROWS = 4;
    const ATF_MAX_ROWS = 12;
    const ATF_PAGE_CAP = 4;
    const ATF_PAGE_WINDOW = 86400;
    const ATF_HOUR_CAP = 30;
    const ATF_HOUR_WINDOW = 3600;
    const ATF_IMAGE_HOLD = 604800;
    const ATF_LEDGER = 'wpc_atf_land_ledger';
    const ATF_LEDGER_MAX = 2000;
    const LCP_BYTES_MAX = 1048576;
    const SWAP_SRC_OPTION = 'wpc_plan_swap_src';
    const SWAP_SRC_OWED = 'wpc_plan_swap_src_owed';
    const SWAP_SRC_MAX_BYTES = 2097152;
    const SWAP_SRC_TIMEOUT = 5;
    const SWAP_SRC_PER_SCAN = 2;

    private static $shaMemo = [];
    private static $wakeRunning = false;
    private static $wakeWhy = '';
    private static $deliveredIds = [];
    private static $deliveredHooked = false;
    private static $earlyBy = 0;
    private static $ranKeys = [];
    private static $wakeJobs = [];
    private static $wakeSkips = [];

    private static function wakeOwed($ahead = 0, array $delivered = [])
    {
        $owed = [];
        $now = time();
        foreach ((array) _get_cron_array() as $at => $hooks) {
            foreach ([self::WALK_EVENT => 'armWalk', self::SCAN_EVENT => 'scan', self::TICK_EVENT => 'tick'] as $hook => $method) {
                foreach ((array) ($hooks[$hook] ?? []) as $event) {
                    $args = (array) $event['args'];
                    if (isset(self::$ranKeys[$hook . '|' . serialize($args)])) { continue; }
                    if ($hook === self::TICK_EVENT && (int) $at > $now && !self::earlyOk((int) $at - $now, $args, $ahead, $delivered)) { continue; }
                    $owed[] = [(int) $at, $hook, $args, $method];
                }
            }
        }
        return $owed;
    }

    private static function earlyOk($in, array $args, $ahead, array $delivered)
    {
        $id = (int) ($args[0] ?? 0);
        $phase = (string) ($args[2] ?? '');
        if ($id <= 0 || ($phase !== 'prove' && $phase !== 'retry')) { return false; }
        if ($phase === 'retry') {
            return $in <= $ahead && self::backoffRemaining($id) <= 0;
        }
        return ($in <= $ahead || in_array($id, $delivered, true)) && self::proveReady($args);
    }

    private static function proveReady(array $args)
    {
        $id = (int) ($args[0] ?? 0);
        $book = self::book($id, (string) ($args[1] ?? ''));
        if ($book === [] || !self::landOn()) { return false; }
        $job = self::jobOf($book);
        if ($job === [] || $job['targets'] === []) { return false; }
        foreach ($job['targets'] as $target) {
            clearstatcache(true, (string) $target['twin_abs']);
            if (!@is_file((string) $target['twin_abs']) || (int) @filesize((string) $target['twin_abs']) <= 0) { return false; }
        }
        return true;
    }

    public static function delivered($id)
    {
        $id = (int) $id;
        if ($id <= 0 || self::killed('off_hero_land_wake') || !function_exists('wpc_policy_cohort') || (int) wpc_policy_cohort('hero_land_first') !== 1 || !self::landOn()) {
            return false;
        }
        if (self::map($id, self::META_TRY) === []) {
            return false;
        }
        if (!in_array($id, self::$deliveredIds, true)) { self::$deliveredIds[] = $id; }
        if (!self::$deliveredHooked) {
            self::$deliveredHooked = true;
            add_action('shutdown', [self::class, 'deliveredRun'], PHP_INT_MAX);
        }
        return true;
    }

    public static function deliveredRun()
    {
        if (empty($GLOBALS['wpc_response_released']) || self::$deliveredIds === []) { return; }
        $ids = self::$deliveredIds;
        self::$deliveredIds = [];
        self::runDue(['released' => true, 'ahead' => self::DOOR_AHEAD, 'delivered' => $ids]);
    }

    public static function wakeLast()
    {
        if (!function_exists('wpc_policy_cohort') || (int) wpc_policy_cohort('hero_land_first') !== 1 || self::killed('off_hero_land_wake')) {
            return null;
        }
        return get_option('wpc_hero_land_wake_last', ['on' => 1, 'ran' => 0, 'left' => 0, 'at' => 0, 'why' => 'never', 'ts' => 0, 'rows' => []]);
    }

    /** The newest render notes of each page key, per device initial: the twin files the render named, or the reason it named none. */
    private static function renderNamed(array $keys)
    {
        $out = [];
        if ($keys === [] || !function_exists('wpc_cflog_tail')) {
            return $out;
        }
        $want = array_flip($keys);
        foreach (explode("\n", (string) wpc_cflog_tail(1048576)) as $line) {
            if ($line === '' || strpos($line, '"hero-same-origin') === false) {
                continue;
            }
            $entry = json_decode($line, true);
            if (!is_array($entry) || !in_array($entry['event'] ?? '', ['hero-same-origin', 'hero-same-origin-phone'], true)) {
                continue;
            }
            $page = rtrim(ltrim((string) ($entry['key'] ?? ''), '/'), '/');
            $layers = is_array($entry['layers'] ?? null) ? $entry['layers'] : [];
            if (!isset($want[$page]) || empty($layers['dev'])) {
                continue;
            }
            foreach (str_split((string) $layers['dev']) as $device) {
                $out[$page][$device] = ($layers['state'] ?? '') === 'applied'
                    ? ['twins' => array_filter(explode(',', (string) ($layers['twins'] ?? '')), 'strlen'), 'why' => '', 't' => (int) ($entry['t'] ?? 0)]
                    : ['twins' => [], 'why' => (string) ($layers['why'] ?? $layers['state'] ?? ''), 't' => (int) ($entry['t'] ?? 0)];
            }
        }
        return $out;
    }

    /**
     * The wake answer's rows for the pages this run touched: each hero twin's state (none, requested, on-disk, landed, gave-up), why, tries,
     * seconds since its state last changed, and whether the page's last render for that device named it. A page with no hero row answers its scan's skip.
     */
    private static function wakeRows()
    {
        try {
            $now = time();
            $keys = [];
            foreach (array_keys(self::$wakeSkips) as $skipped) {
                if (!array_key_exists($skipped, self::$wakeJobs)) { self::$wakeJobs[$skipped] = []; }
            }
            foreach (self::$wakeJobs as $key => $jobs) {
                $keys[] = (string) $key;
            }
            $named = self::renderNamed($keys);
            $sameOrigin = self::sameOriginOn();
            $cdnOnly = !self::typedOn() && function_exists('wpc_cdn_active') && empty(wpc_cdn_active(null, true)['on']);
            $rows = [];
            foreach (self::$wakeJobs as $key => $jobs) {
                $key = (string) $key;
                if ($jobs === null) {
                    $document = self::document($key);
                    $jobs = $document === null ? [] : self::heroes($document);
                }
                $page = [];
                foreach ($jobs as $job) {
                    $book = self::book($job['res']['id'], $job['res']['file']);
                    $initial = substr((string) $job['device'], 0, 1);
                    $seen = $named[rtrim($key, '/')][$initial] ?? null;
                    foreach ($job['targets'] as $target) {
                        $rec = self::receipt($target['id'], $target['file']);
                        $state = $rec === [] ? '' : $rec['state'];
                        $proved = $state === 'landed' && self::stillLanded($target, $rec);
                        if ($state === 'landed') {
                            $s = 'landed';
                        } elseif (!empty($book['gave_up'])) {
                            $s = 'gave-up';
                        } elseif (in_array($state, ['unproven', 'mismatch', 'fake', 'larger', 'unlanded'], true)) {
                            $s = 'on-disk';
                        } elseif ($state === 'pending') {
                            $s = 'requested';
                        } else {
                            $s = 'none';
                        }
                        $fresh = $seen !== null && $seen['t'] >= (int) ($rec['since'] ?? 0);
                        $used = $sameOrigin && !$cdnOnly && $proved && $fresh && in_array((string) $target['file'], $seen['twins'], true);
                        $why = (string) ($book['why'] ?? '');
                        if ($s === 'landed') {
                            $why = $used ? '' : (!$proved ? 'file-changed' : (!$sameOrigin ? 'cohort-off' : ($cdnOnly ? 'cdn-only' : ((int) $rec['fc'] > 0 && (int) $rec['fc'] >= (int) $rec['since'] ? 'cache-foreign' : (!$fresh ? 'unseen' : ($seen['why'] !== '' ? $seen['why'] : (($rec['pv'] ?? '') === 'disk' && self::shapesNarrow() ? 'disk-no-type' : 'not-named')))))));
                        }
                        $changed = $s === 'gave-up' ? max((int) ($rec['since'] ?? 0), (int) $book['gave_up']) : (int) ($rec['since'] ?? 0);
                        $age = $changed > 0 ? max(0, $now - $changed) : 0;
                        $page[] = [
                            'age'  => $age,
                            'real' => 1,
                            'row'  => [
                                'k'     => substr((string) preg_replace('/[^\x20-\x7e]/', '?', $key), 0, 80),
                                'd'     => $initial,
                                'f'     => substr((string) preg_replace('/[^\x20-\x7e]/', '?', ((string) $target['dir'] !== '' ? trim((string) $target['dir'], '/') . '/' : '') . (string) $target['file']), 0, 120),
                                's'     => $s,
                                'w'     => substr((string) preg_replace('/[^\x20-\x7e]/', '?', $why), 0, 24),
                                'n'     => (int) ($book['n'] ?? 0),
                                'age_s' => $age,
                                'u'     => $used ? 1 : 0,
                            ] + ($s === 'gave-up' ? ['h' => max(0, self::GIVE_UP_HOLD - ($now - (int) $book['gave_up']))] : [])
                              + ($s === 'landed' && !empty($rec['pv']) ? ['pv' => substr((string) $rec['pv'], 0, 10)] : []),
                        ];
                    }
                }
                if ($page === [] && ($skip = (string) (self::$wakeSkips[$key] ?? '')) !== '') {
                    $page[] = ['age' => 0, 'real' => 0, 'row' => ['k' => substr((string) preg_replace('/[^\x20-\x7e]/', '?', $key), 0, 80), 'skip' => substr((string) preg_replace('/[^\x20-\x7e]/', '?', $skip), 0, 24)]];
                }
                $rows = array_merge($rows, $page);
            }
            foreach ($rows as $at => $row) {
                $rows[$at]['at'] = $at;
            }
            usort($rows, static function ($a, $b) { return $b['real'] <=> $a['real'] ?: $a['age'] <=> $b['age'] ?: $a['at'] <=> $b['at']; });
            return array_slice(array_column($rows, 'row'), 0, 6);
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function runDue($ctx)
    {
        global $wpdb;
        $result = ['on' => self::landOn() || self::foreignOn() ? 1 : 0, 'ran' => 0, 'left' => 0, 'at' => time(), 'why' => ''];
        $why = self::killed('off_hero_land_wake') ? 'killed' : (!$result['on'] ? 'off' : '');
        if ($why === '' && defined('DOING_CRON') && DOING_CRON) { $why = 'cron'; }
        if ($why === '' && empty($ctx['released'])) { $why = 'no-release'; }
        if ($why === '' && function_exists('wpc_under_pressure') && wpc_under_pressure()) { $why = 'pressure'; }
        $lock = wpc_lock_name('wpc_hero_land_wake');
        $claimed = false;
        if ($why === '') {
            $claimed = !self::$wakeRunning && (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) === '1';
            if (!$claimed) { $why = 'busy'; }
        }
        try {
            if ($claimed) {
                self::$wakeRunning = true;
                self::$wakeWhy = '';
                self::$ranKeys = [];
                self::$wakeJobs = [];
                self::$wakeSkips = [];
                $deadline = microtime(true) + 2.0;
                if (function_exists('wpc_cron_lane_load_core')) { wpc_cron_lane_load_core(); }
                $ahead = max(0, min(self::DOOR_AHEAD, (int) ($ctx['ahead'] ?? 0)));
                $delivered = array_map('intval', (array) ($ctx['delivered'] ?? []));
                while ($result['ran'] < 8 && microtime(true) < $deadline) {
                    $owed = self::wakeOwed($ahead, $delivered);
                    if (!$owed) { break; }
                    list($at, $hook, $args, $method) = $owed[0];
                    if (wp_unschedule_event($at, $hook, $args) !== true) { $why = 'unschedule'; break; }
                    $result['ran']++;
                    self::$ranKeys[$hook . '|' . serialize($args)] = true;
                    self::$earlyBy = max(0, $at - time());
                    try {
                        call_user_func_array([self::class, $method], $args);
                    } finally {
                        self::$earlyBy = 0;
                    }
                }
                $why = $why !== '' ? $why : self::$wakeWhy;
            }
        } catch (\Throwable $e) {
            $why = 'error';
        } finally {
            self::$ranKeys = [];
            if ($claimed) {
                self::$wakeRunning = false;
                $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            }
        }
        $result['left'] = $result['on'] ? count(self::wakeOwed()) : 0;
        $result['why'] = $why;
        if (empty($ctx['delivered'])) {
            $rows = $claimed ? self::wakeRows() : (!$result['on'] ? [['k' => '*', 'skip' => self::avifBarred() ? 'avif-barred' : 'off']] : []);
            $prior = get_option('wpc_hero_land_wake_last', []);
            $prior = is_array($prior) ? $prior : [];
            $keep = $rows === [] && $result['on'];
            $result['ts'] = !$keep ? $result['at'] : (int) ($prior['ts'] ?? 0);
            $result['rows'] = !$keep ? $rows : (is_array($prior['rows'] ?? null) ? $prior['rows'] : []);
            update_option('wpc_hero_land_wake_last', $result, false);
        }
        return $result;
    }

    public static function landOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('hero_land_first') === 1 && !self::avifBarred();
    }

    public static function sameOriginOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('hero_same_origin') === 1 && !self::avifBarred();
    }

    /** Whether every first-screen image row, not only the hero, goes through the hero machinery. */
    public static function atfOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('atf_same_origin') === 1 && !self::killed('off_atf_same_origin') && self::sameOriginOn();
    }

    /** Whether the hero pass uses typed sources and runs on the local delivery lane. */
    public static function typedOn()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('hero_typed') === 1;
    }

    /** Whether a slider's first slide goes through the hero pass like a plain <img>. */
    public static function sliderOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('hero_slider_lane') === 1 && apply_filters('wpc_hero_slider_lane', true) !== false;
    }

    /** Whether the measured hero's device width determines its requested and named rung. */
    public static function needPxOn()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('hero_need_px') === 1;
    }

    public static function avifBarred()
    {
        return class_exists('WPC_Delivery_Resolver') && defined('WPS_IC_SETTINGS') && WPC_Delivery_Resolver::format_barred('avif');
    }

    /**
     * Called whenever the policies change: a site that has hero_land_first on and has not yet walked its crit folders gets one walk event
     * (armWalk). The walk state is cleared while the cohort is off, so the next arming walks again. off_hero_land_arm_walk leaves all of it alone.
     */
    public static function armWalkSync()
    {
        if (!function_exists('wpc_policy_cohort') || !function_exists('get_option') || self::killed('off_hero_land_arm_walk')) {
            return false;
        }
        $state = get_option(self::WALK_OPTION, null);
        if ((int) wpc_policy_cohort('hero_land_first') !== 1) {
            if ($state !== null && function_exists('delete_option')) {
                delete_option(self::WALK_OPTION);
            }
            return false;
        }
        if (!self::landOn() || (is_array($state) && !empty($state['done'])) || !function_exists('wp_schedule_single_event') || !function_exists('wp_next_scheduled')) {
            return false;
        }
        if (!is_array($state) && function_exists('update_option')) {
            update_option(self::WALK_OPTION, ['done' => 0, 'cursor' => '', 'n' => 0], false);
        }
        if (wp_next_scheduled(self::WALK_EVENT)) {
            return false;
        }
        return (bool) wp_schedule_single_event(time() + self::SCAN_DELAY, self::WALK_EVENT);
    }

    /**
     * A policy turned hero_land_first from not-1 to 1: every book (tries, defers, give-up hold), its page's scan debounce and its attachment's
     * ic_v2_attempts are cleared so the arm starts from nothing, and the walk is armed again. Receipts (what landed) stay.
     * $was and $now are the cohorts before and after the write. off_hero_land_reset leaves all of it alone.
     */
    public static function armReset($was, $now)
    {
        $was = is_array($was) ? $was : [];
        $now = is_array($now) ? $now : [];
        if ((int) ($now['hero_land_first'] ?? 0) !== 1 || (int) ($was['hero_land_first'] ?? 0) === 1 || (int) ($now['off_hero_land_reset'] ?? 0) === 1) {
            return false;
        }
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !function_exists('get_post_meta') || !function_exists('delete_post_meta')) {
            return false;
        }
        $books = 0;
        $attempts = 0;
        foreach (array_unique(array_map('intval', (array) $wpdb->get_col("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = '" . self::META_TRY . "'"))) as $id) {
            if ($id <= 0) {
                continue;
            }
            $held = 0;
            foreach (self::map($id, self::META_TRY) as $book) {
                $books++;
                $held++;
                if (is_array($book) && !empty($book['key']) && function_exists('delete_transient')) {
                    delete_transient('wpc_hero_land_scan_' . md5((string) $book['key']));
                }
            }
            delete_post_meta($id, self::META_TRY);
            if ($held > 0 && get_post_meta($id, 'ic_v2_attempts', true) !== '') {
                $attempts++;
                if (function_exists('wpc_v2_reset_attempts')) {
                    wpc_v2_reset_attempts($id);
                } else {
                    delete_post_meta($id, 'ic_v2_attempts');
                }
            }
        }
        if (function_exists('delete_option')) {
            delete_option(self::WALK_OPTION);
        }
        self::armWalkSync();
        self::log('hero-land-reset', '', ['books' => $books, 'attempts' => $attempts]);
        return true;
    }

    /**
     * One slice of the walk over the crit folders whose lcp.json landed before the cohort was on: up to WALK_SLICE pages are handed to
     * onLcpLanded, spaced WALK_SPACING seconds apart, and the walk event is set again from the saved cursor until the folders are used up.
     */
    public static function armWalk()
    {
        if (!function_exists('get_option') || !function_exists('update_option') || self::killed('off_hero_land_arm_walk') || !self::landOn() || !defined('WPS_IC_CRITICAL')) {
            return 0;
        }
        $state = get_option(self::WALK_OPTION, null);
        if (!is_array($state) || !empty($state['done'])) {
            return 0;
        }
        $cursor = (string) ($state['cursor'] ?? '');
        $names = @scandir(rtrim((string) WPS_IC_CRITICAL, '/'));
        $names = is_array($names) ? $names : [];
        sort($names, SORT_STRING);
        $scheduled = 0;
        $found = 0;
        $examined = 0;
        $finished = true;
        foreach ($names as $name) {
            if ($name === '' || $name[0] === '.' || strcmp($name, $cursor) <= 0) {
                continue;
            }
            if ($found >= self::WALK_SLICE || $examined >= self::WALK_EXAMINE) {
                $finished = false;
                break;
            }
            $examined++;
            $cursor = $name;
            $dir = rtrim((string) WPS_IC_CRITICAL, '/') . '/' . $name;
            if (!@is_dir($dir) || !@is_readable($dir . '/lcp.json')) {
                continue;
            }
            if (self::onLcpLanded($dir, self::SCAN_DELAY + $found * self::WALK_SPACING)) {
                $scheduled++;
            }
            $found++;
        }
        $state = ['done' => $finished ? time() : 0, 'cursor' => $cursor, 'n' => (int) ($state['n'] ?? 0) + $scheduled];
        update_option(self::WALK_OPTION, $state, false);
        if (!$finished && function_exists('wp_schedule_single_event')) {
            wp_schedule_single_event(time() + self::SCAN_DELAY + self::WALK_SLICE * self::WALK_SPACING, self::WALK_EVENT);
        }
        self::log('hero-land-arm-walk', '', ['n' => $scheduled, 'seen' => $examined, 'done' => $finished ? 1 : 0]);
        return $scheduled;
    }

    /**
     * An lcp.json landed in $dir: one scan event, five minutes apart at most per page. Called by the one crit file writer
     * (wpc_crit_meta_write), so every writer of lcp.json lands here; nothing but the cohort read happens when the cohort is off.
     */
    public static function onLcpLanded($dir, $delay = self::SCAN_DELAY)
    {
        if ((!self::landOn() && !self::foreignOn()) || !function_exists('wp_schedule_single_event')) {
            return false;
        }
        $key = basename(rtrim((string) $dir, '/'));
        if ($key === '' || strpos($key, '..') !== false) {
            return false;
        }
        $held = 'wpc_hero_land_scan_' . md5($key);
        if (function_exists('get_transient') && get_transient($held)) {
            return false;
        }
        if (function_exists('set_transient')) {
            set_transient($held, 1, self::SCAN_DEBOUNCE);
        }
        if (function_exists('wp_next_scheduled') && wp_next_scheduled(self::SCAN_EVENT, [$key])) {
            return false;
        }
        return (bool) wp_schedule_single_event(time() + max(self::SCAN_DELAY, (int) $delay), self::SCAN_EVENT, [$key]);
    }

    /** The cron handler of the scan event: every hero of the page's lcp.json, each job taken one step. Answers how many were stepped. */
    public static function scan($key)
    {
        $land = self::landOn();
        $foreignOn = self::foreignOn();
        if ((!$land && !$foreignOn) || !defined('WPS_IC_CRITICAL')) {
            return 0;
        }
        $key = ltrim((string) $key, '/');
        if ($key === '' || strpos($key, '..') !== false) {
            return 0;
        }
        $document = self::document($key);
        $stepped = 0;
        if ($document === null) {
            self::log('hero-land-skip', $key, ['why' => 'no-lcp']);
            return 0;
        }
        $skips = [];
        $foreign = $foreignOn ? [] : null;
        $heroes = self::heroes($document, ['mobile', 'desktop'], $skips, $foreign);
        if (self::$wakeRunning) {
            self::$wakeJobs[$key] = $heroes;
        }
        if ($skips !== []) {
            self::log('hero-land-skip', $key, $skips[0]);
        }
        if (!$land) {
            return is_array($foreign) ? self::foreignScan($key, $foreign, self::foreignLegRead($document)) : 0;
        }
        if (self::sameOriginOn()) {
            try {
                self::swapSrcScan($key, $document);
            } catch (\Throwable $e) {
                self::log('plan-swap-src', $key, ['landed' => 0, 'why' => 'error']);
            }
        }
        $atfPage = self::atfOn();
        foreach ($heroes as $job) {
            if (self::allLanded($job['targets'])) {
                self::surface($key, $job['targets'], (string) $job['device']);
                continue;
            }
            if ($atfPage && self::atfHeld($job, $key)) {
                continue;
            }
            $book = self::book($job['res']['id'], $job['res']['file']);
            if ($book !== []) {
                if (!empty($book['gave_up'])) {
                    if ((time() - (int) $book['gave_up']) < self::GIVE_UP_HOLD) {
                        continue;
                    }
                    self::clearBook($job['res']['id'], $job['res']['file']);
                } elseif ((int) $book['next'] > time()) {
                    continue;
                }
            }
            self::advance($job, $key);
            $stepped++;
        }
        self::log('hero-land-scan', $key, ['n' => $stepped]);
        if ($atfPage) {
            self::atfVolumeNote($key, $document, $heroes);
        }
        if (is_array($foreign)) {
            self::foreignScan($key, $foreign, self::foreignLegRead($document));
        }
        return $stepped;
    }

    /** The cron handler of the tick event: phase 'pull' fires the manifest pull, 'prove' proves, 'retry' proves and sends again. */
    public static function tick($id, $file, $phase)
    {
        if ((int) $id === 0 && strpos((string) $file, 'foreign:') === 0) {
            return self::foreignTick(substr((string) $file, 8));
        }
        if (!self::landOn()) {
            return false;
        }
        $id = (int) $id;
        $file = (string) $file;
        $book = self::book($id, $file);
        if ($id <= 0 || $file === '' || $book === [] || (!empty($book['atf']) && !self::atfOn())) {
            return false;
        }
        $job = self::jobOf($book);
        if ($job === [] || $job['res']['file'] !== $file) {
            return false;
        }
        if (self::$wakeRunning && (string) $book['key'] !== '' && !array_key_exists((string) $book['key'], self::$wakeJobs)) {
            self::$wakeJobs[(string) $book['key']] = null;
        }
        if (self::allLanded($job['targets'])) {
            return true;
        }
        if ($phase === 'pull') {
            if (function_exists('wpc_v2_pull_enabled') && wpc_v2_pull_enabled() && function_exists('wpc_v2_pull_drain_fire')) {
                wpc_v2_pull_drain_fire();
            }
            return true;
        }
        if ($phase === 'prove') {
            $landed = true;
            foreach ($job['targets'] as $target) {
                $verdict = self::prove($target, $job['served']);
                self::record($target, $verdict);
                $landed = $landed && $verdict['state'] === 'landed';
            }
            if ($landed) {
                self::clearBook($id, $file);
                self::surface((string) $book['key'], $job['targets'], (string) $job['device']);
            }
            return true;
        }
        if (!empty($book['gave_up']) || (int) $book['next'] > time() + 5 + self::$earlyBy) {
            return false;
        }
        if (self::atfHeld($job, (string) $book['key'])) {
            return false;
        }
        self::advance($job, (string) $book['key']);
        return true;
    }

    /** The job a retry book describes: the hero's rendition, the ideal rendition it asked for, the rungs that cover each device's need, what the page serves. [] when the address no longer resolves. */
    private static function jobOf(array $book)
    {
        if (wps_ic_atf_observation::heroRecordExactOn()) {
            $recordWhy = wps_ic_atf_observation::heroRecordWhy(self::document((string) $book['key']));
            if ($recordWhy !== '') {
                self::log('hero-land-skip', (string) $book['key'], ['why' => $recordWhy]);
                return [];
            }
        }
        $res = self::resolve((string) $book['addr']);
        if ($res === []) {
            return [];
        }
        $ideal = (int) $book['ideal'] > 0 ? self::idealFor($res, (int) $book['need']) : null;
        $needs = $book['needs'] !== [] ? $book['needs'] : ((int) $book['need'] > 0 ? [(int) $book['need']] : []);
        $served = (int) $book['served'];
        if ($served <= 0 && !self::killed('off_bg_served_bound')) {
            $served = self::servedFromRecord((string) $book['key'], $res);
        }
        return ['res' => $res, 'ideal' => $ideal, 'targets' => self::targetsOf($res, $ideal, $needs), 'served' => $served, 'addr' => (string) $book['addr'], 'need' => (int) $book['need'], 'needs' => $needs, 'device' => (string) ($book['device'] ?? '')] + (!empty($book['atf']) ? ['atf' => true] : []);
    }

    /** The rendition of the smaller WordPress size the document's accepted phone background record names, [] when none is on this install, the record is an edge rung, or off_phone_hero_twin is on. */
    private static function phoneSizeRes(array $document)
    {
        if (self::killed('off_phone_hero_twin') || !class_exists('wps_ic_atf_observation')) {
            return [];
        }
        $record = wps_ic_atf_observation::bgMobileSourceCrit('mobile', $document);
        if (!isset($record['state'], $record['to']) || $record['state'] !== 'ok' || !empty($record['edge']) || !is_string($record['to'])) {
            return [];
        }
        $res = self::resolve($record['to']);
        return $res === [] ? [] : $res + ['addr' => $record['to']];
    }

    /** The renditions the plan's hero_phone entries name as the phone image, resolved on this install; [] under off_phone_hero_twin. */
    private static function planPhoneRes(array $document)
    {
        if (self::killed('off_phone_hero_twin') || !class_exists('wps_ic_atf_observation')) {
            return [];
        }
        $out = [];
        foreach (wps_ic_atf_observation::planHeroPhone($document) as $entry) {
            $res = self::resolve($entry['to']);
            if ($res !== []) {
                $out[] = $res + ['addr' => $entry['to']];
            }
        }
        return $out;
    }

    /** The renditions the plan's img_swap entries of $device name as the copy to serve, resolved on this install. */
    private static function planSwapRes(array $document, $device)
    {
        if (!class_exists('wps_ic_atf_observation')) {
            return [];
        }
        $out = [];
        foreach (wps_ic_atf_observation::planImgSwap($document, $device) as $entry) {
            $res = self::resolve($entry['to']);
            if ($res !== []) {
                $out[] = $res + ['addr' => $entry['to']];
            }
        }
        return $out;
    }

    private static $planPhone = [];
    private static $planSwap = [];

    /** One row per landed plan hero_phone entry of a mobile render, keyed 'plan:<index>'; every entry's outcome is left in $planPhone. */
    private static function planRows(array $devices)
    {
        self::$planPhone = [];
        if ($devices !== ['mobile'] || self::killed('off_phone_hero_twin') || !class_exists('wps_ic_plan_rules')) {
            return [];
        }
        $leg = wps_ic_atf_observation::plan('mobile')['hero_phone'];
        if ($leg['state'] !== 'obj') {
            return [];
        }
        $rows = [];
        foreach (array_values($leg['value']) as $index => $entry) {
            $out = self::planPhoneOutcome($entry);
            if (isset($out['why'])) {
                self::$planPhone[$index] = ['why' => $out['why']];
                if ($out['why'] === 'pending' && function_exists('wpc_crit_push_url_key')) {
                    self::onLcpLanded(wpc_crit_push_url_key());
                }
                continue;
            }
            self::$planPhone[$index] = ['twin' => $out['twin'], 'b' => $out['b']];
            $rows['plan:' . $index] = ['res' => $out['res'], 'twin' => $out['twin'], 'sha' => (string) $out['rec']['sha'], 'scope' => ['selector' => '', 'url' => '', 'why' => 'plan'], 'pv' => (string) $out['rec']['pv'],
                'plan' => self::planFamily($entry['url']) === '' ? [] : [(string) $entry['url'], (string) $entry['to']]];
        }
        return $rows;
    }

    /** What one plan hero_phone entry has on disk: its reason (not_local, landing_failed, pending), or its landed twin with the rendition and receipt. */
    private static function planPhoneOutcome(array $entry)
    {
        $res = self::resolve($entry['to']);
        if ($res === []) {
            return ['why' => 'not_local'];
        }
        $twin = self::twinOfRes($res);
        $rec = self::receipt($res['id'], $res['file']);
        if ($twin === '') {
            $book = self::book($res['id'], $res['file']);
            $failed = !empty($book['gave_up']) || ($rec !== [] && !in_array($rec['state'], ['', 'pending', 'landed'], true));
            return ['why' => $failed ? 'landing_failed' : 'pending'];
        }
        return ['twin' => $twin, 'b' => (int) @filesize((string) $res['twin_abs']), 'res' => $res, 'rec' => $rec];
    }

    /** The upload a plan address names without its size suffix and extension, in the site's own address form; '' when it is not one. */
    private static function planFamily($address)
    {
        $found = wps_ic_plan_rules::address((string) $address, true);
        return is_array($found) ? (string) preg_replace('/(?:-\d+x\d+)?\.[a-z0-9]+$/i', '', $found['path']) : '';
    }

    /** The twin of a plain spelling of the exact renditions a plan row names (its url and its to), else null; every other use of the upload is left to the ordinary rows. */
    private static function planTwin($address, array $rows, $includingTwin)
    {
        foreach ($rows as $row) {
            if (!empty($row['swap']) && self::swapMatches($address, $row, $includingTwin)) {
                return !$includingTwin && trim((string) $address) === (string) $row['twin'] ? '' : (string) $row['twin'];
            }
        }
        $plain = null;
        foreach ($rows as $row) {
            if (empty($row['plan']) || !empty($row['swap'])) {
                continue;
            }
            $plain = $plain === null ? self::plainParts($address) !== null : $plain;
            if (!$plain) {
                return null;
            }
            foreach ($row['plan'] as $named) {
                if (wps_ic_image_preload_set::sameRendition($address, $named)) {
                    return !$includingTwin && trim((string) $address) === (string) $row['twin'] ? '' : (string) $row['twin'];
                }
            }
        }
        return null;
    }

    /** The parsed address when it is a plain image spelling on the site's host or the zone (no /u: wrapper, no transform segment, an image extension); null otherwise. */
    private static function plainParts($address, $vector = false)
    {
        $address = trim((string) $address);
        if ($address === '' || stripos($address, 'data:') === 0 || strpos($address, '/u:http') !== false) {
            return null;
        }
        $parts = function_exists('wp_parse_url') ? wp_parse_url($address) : parse_url($address);
        if (!is_array($parts) || empty($parts['path'])) {
            return null;
        }
        if (self::typedOn()) {
            if ((!empty($parts['host']) && !wps_ic_atf_observation::ownHost($parts['host'])) || (empty($parts['host']) && substr($address, 0, 1) !== '/')) {
                return null;
            }
        } elseif (empty($parts['host']) || !wps_ic_atf_observation::ownHost($parts['host'])) {
            return null;
        }
        if (preg_match('#/(?:q|r|wp|w|h|m|ar):[^/]+/#', (string) $parts['path']) || !preg_match($vector ? '/\.(?:jpe?g|png|webp|avif|svg)$/i' : '/\.(?:jpe?g|png|webp|avif)$/i', (string) $parts['path'])) {
            return null;
        }
        return $parts;
    }

    /** Record what each mobile hero_phone entry did on this render: gates first, then the landing, then whether the page names the landed copy. */
    public static function planPhoneReport($html, wps_ic_plan_rules $rules)
    {
        $devices = $rules->devices();
        if ($devices !== ['mobile']) {
            $rules->unavailable(['hero_phone'], in_array('mobile', $devices, true) ? 'device_scope' : 'not_mobile');
            return;
        }
        $leg = wps_ic_atf_observation::plan('mobile')['hero_phone'];
        $gate = self::killed('off_phone_hero_twin') ? 'killed' : (!self::sameOriginOn() || !self::landOn() ? 'setting_off' : '');
        foreach (array_values((array) $leg['value']) as $index => $entry) {
            $found = $gate !== '' || isset(self::$planPhone[$index]) ? (self::$planPhone[$index] ?? []) : self::planPhoneOutcome($entry);
            $why = $gate !== '' ? $gate : (isset($found['why']) ? $found['why'] : null);
            if ($why === null) {
                $twin = isset($found['twin']) ? basename((string) parse_url($found['twin'], PHP_URL_PATH)) : '';
                $hero = basename((string) parse_url((string) $entry['url'], PHP_URL_PATH));
                $why = $twin !== '' && strpos($html, $twin) !== false ? '' : ($hero !== '' && strpos($html, $hero) !== false ? 'unsupported' : 'not_in_page');
            }
            $rules->record('hero_phone', ['mobile' => 1], $why);
            $rules->item('hero_phone', 'mobile', $index, $why, $why === '' && isset($found['b']) ? ['b' => $found['b']] : []);
        }
        self::$planPhone = [];
    }

    /** One row per landed img_swap entry of a single-device render, keyed 'swap:<index>'; every entry's outcome is left in $planSwap. */
    private static function swapRows(array $devices)
    {
        self::$planSwap = [];
        if (count($devices) !== 1 || !class_exists('wps_ic_plan_rules')) {
            return [];
        }
        $device = (string) reset($devices);
        $leg = wps_ic_atf_observation::plan($device)['img_swap'];
        if ($leg['state'] !== 'obj') {
            return [];
        }
        $rows = [];
        foreach (array_values($leg['value']) as $index => $entry) {
            $out = self::swapOutcome($entry, $device);
            if (isset($out['why'])) {
                self::$planSwap[$index] = ['why' => $out['why']];
                if ($out['why'] === 'not_landed' && function_exists('wpc_crit_push_url_key')) {
                    self::onLcpLanded(wpc_crit_push_url_key());
                }
                continue;
            }
            self::$planSwap[$index] = ['twin' => $out['twin'], 'b' => $out['b']];
            $rows['swap:' . $index] = ['res' => $out['res'], 'twin' => $out['twin'], 'sha' => $out['sha'], 'scope' => ['selector' => '', 'url' => '', 'why' => 'plan'], 'pv' => $out['pv'],
                'plan' => [(string) $entry['url'], (string) $entry['to']], 'swap' => true];
        }
        return $rows;
    }

    /** What one img_swap entry has on disk: its reason (user_exclude, lcp, not_local, landing_failed, not_landed, bad_src, bad_format), or its landed twin with bytes, rendition and receipt. */
    private static function swapOutcome(array $entry, $device)
    {
        $url = (string) $entry['url'];
        $to = (string) $entry['to'];
        if (self::swapExcluded($url, $to)) {
            return ['why' => 'user_exclude'];
        }
        if (self::swapIsLcp($url, $device)) {
            return ['why' => 'lcp'];
        }
        $res = self::resolve($to);
        if ($res !== []) {
            if (function_exists('get_post_meta') && get_post_meta((int) $res['id'], 'wps_ic_data', true) === 'excluded') {
                return ['why' => 'user_exclude'];
            }
            $twin = self::twinOfRes($res);
            $rec = self::receipt($res['id'], $res['file']);
            if ($twin === '') {
                $book = self::book($res['id'], $res['file']);
                $failed = !empty($book['gave_up']) || ($rec !== [] && !in_array($rec['state'], ['', 'pending', 'landed'], true));
                return ['why' => $failed ? 'landing_failed' : 'not_landed'];
            }
            return ['twin' => $twin, 'b' => (int) @filesize((string) $res['twin_abs']), 'res' => $res, 'sha' => (string) $rec['sha'], 'pv' => (string) $rec['pv']];
        }
        $own = self::swapFile($to);
        $kind = self::swapToKind($own);
        if ($kind === '') {
            return ['why' => 'not_local'];
        }
        if ($own['file'] !== '' && (int) @filesize($own['file']) > 0 && self::swapKind((string) @file_get_contents($own['file'], false, null, 0, 32)) === $kind) {
            return ['twin' => $own['url'], 'b' => (int) @filesize($own['file']), 'res' => [], 'sha' => '', 'pv' => ''];
        }
        return ['why' => self::swapSrc($entry, $own, function_exists('wpc_crit_push_url_key') ? (string) wpc_crit_push_url_key() : '', wps_ic_atf_observation::planGen())['why']];
    }

    private static function swapExcluded($url, $to)
    {
        return wps_rewriteLogic::isExcludedFrom('cdn', $url) || wps_rewriteLogic::isExcludedFrom('cdn', $to) || wps_rewriteLogic::isExcluded('', $url);
    }

    /** The format an own copy's name claims: 'avif', 'webp' (not while off_plan_swap_src is on), or '' for any other name. */
    private static function swapToKind(array $own)
    {
        $kind = $own['url'] !== '' && preg_match('/\.(avif|webp)$/i', $own['url'], $ext) ? strtolower($ext[1]) : '';
        return $kind === 'webp' && self::killed('off_plan_swap_src') ? '' : $kind;
    }

    /** The format the first bytes of an image are: 'avif' (ftyp with an avif or avis brand), 'webp' (RIFF....WEBP), or ''. */
    private static function swapKind($head)
    {
        $head = (string) $head;
        if (self::isAvifHead($head)) {
            return 'avif';
        }
        return strlen($head) >= 12 && substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP' ? 'webp' : '';
    }

    /** The hosts of this site's zone, lower case: the zone name and the custom host. */
    private static function zoneHosts()
    {
        $hosts = [];
        foreach (['ic_cdn_zone_name', 'ic_custom_cname'] as $option) {
            $host = function_exists('get_option') ? strtolower(trim(explode('/', (string) get_option($option))[0])) : '';
            if ($host !== '') {
                $hosts[] = $host;
            }
        }
        return $hosts;
    }

    private static function swapSrcHeld()
    {
        $held = function_exists('get_option') ? get_option(self::SWAP_SRC_OPTION, []) : [];
        return is_array($held) ? $held : [];
    }

    /**
     * What an img_swap entry whose own copy is not on disk waits on, for page $key under plan $gen: why (not_landed, bad_src, bad_format),
     * fetch (its src is due a fetch now), id (the name its fetch record is kept under) and tries (the fetches that failed under this plan).
     */
    private static function swapSrc(array $entry, array $own, $key, $gen)
    {
        $state = ['why' => 'not_landed', 'fetch' => false, 'id' => '', 'tries' => 0];
        if (!isset($entry['src']) || $entry['src'] === '' || $own['path'] === '' || @file_exists($own['path']) || self::killed('off_plan_swap_src')) {
            return $state;
        }
        $src = $entry['src'];
        $parts = is_string($src) && !preg_match('/[\x00-\x20\x7f\\\\]/', $src) ? parse_url($src) : false;
        $name = basename($own['path']);
        $stem = is_array($parts) ? (string) preg_replace('/\.[^.]*$/', '', rawurldecode(basename((string) ($parts['path'] ?? '')))) : '';
        $transform = is_array($parts) && preg_match('~(?:^|/)[a-z]{1,3}:~i', rawurldecode((string) ($parts['path'] ?? ''))) === 1;
        if (!is_array($parts) || $transform || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || !in_array(strtolower((string) ($parts['host'] ?? '')), self::zoneHosts(), true) || $stem === '' || $stem !== (string) preg_replace('/\.[^.]*$/', '', $name)) {
            return ['why' => 'bad_src'] + $state;
        }
        if (preg_match('/^\.|\.(?!(?:jpe?g|png|gif|webp|avif)\.)[a-z]{2,6}\d*\./i', $name)) {
            return ['why' => 'bad_format'] + $state;
        }
        $id = md5((string) $key . "\n" . $own['url']);
        $held = self::swapSrcHeld();
        $row = isset($held[$id]) && is_array($held[$id]) && (string) ($held[$id]['g'] ?? '') === (string) $gen ? $held[$id] : [];
        if (($row['w'] ?? '') === 'bad_format') {
            return ['why' => 'bad_format'] + $state;
        }
        $state['id'] = $id;
        $state['tries'] = (int) ($row['n'] ?? 0);
        $state['fetch'] = (string) $gen !== '' && $state['tries'] < count(self::RETRY_DELAYS) && (int) ($row['x'] ?? 0) <= time();
        return $state;
    }

    /**
     * The scan's fetch of the src copies the page's landed plan names for own files that are not on disk: at most SWAP_SRC_PER_SCAN a scan, each to its own path.
     * A copy in another format than its name is refused for this plan; a reply that did not land the copy and any other failure is tried again on RETRY_DELAYS.
     * Landed copies owe the page one purge, paid by the scan that leaves nothing due. Answers how many landed.
     */
    private static function swapSrcScan($key, array $document)
    {
        $plan = $document['plan'] ?? null;
        $gen = is_array($plan) && isset($plan['gen']) && is_string($plan['gen']) ? $plan['gen'] : '';
        $jobs = [];
        if ($gen !== '' && !self::killed('off_plan_swap_src') && class_exists('wps_ic_atf_observation') && function_exists('wp_remote_get') && function_exists('wpc_crit_cur_uuid')
            && $gen === wpc_crit_cur_uuid(rtrim((string) WPS_IC_CRITICAL, '/') . '/' . $key, true)) {
            foreach (['mobile', 'desktop'] as $device) {
                foreach (wps_ic_atf_observation::planImgSwap($document, $device) as $entry) {
                    if (empty($entry['src']) || self::resolve($entry['to']) !== [] || (class_exists('wps_rewriteLogic') && self::swapExcluded((string) $entry['url'], (string) $entry['to']))) {
                        continue;
                    }
                    $own = self::swapFile($entry['to']);
                    $kind = self::swapToKind($own);
                    $state = $kind === '' ? ['fetch' => false] : self::swapSrc($entry, $own, $key, $gen);
                    if ($state['fetch']) {
                        $jobs[$state['id']] = ['src' => (string) $entry['src'], 'path' => $own['path'], 'kind' => $kind, 'tries' => $state['tries']];
                    }
                }
            }
        }
        $left = count($jobs) > self::SWAP_SRC_PER_SCAN;
        $landed = 0;
        $notes = [];
        $again = 0;
        foreach (array_slice($jobs, 0, self::SWAP_SRC_PER_SCAN, true) as $id => $job) {
            $why = self::swapSrcLand($job['src'], $job['path'], $job['kind']);
            if ($why === 'busy') {
                continue;
            }
            $held = self::swapSrcHeld();
            unset($held[$id]);
            if ($why === '') {
                $landed++;
            } elseif ($why === 'present') {
                $notes[] = $why;
            } elseif ($why === 'bad_format') {
                $held[$id] = ['g' => $gen, 'w' => 'bad_format', 'n' => 0, 'x' => 0];
                $notes[] = $why;
            } else {
                $wait = self::RETRY_DELAYS[min($job['tries'], count(self::RETRY_DELAYS) - 1)];
                $held[$id] = ['g' => $gen, 'w' => '', 'n' => $job['tries'] + 1, 'x' => time() + $wait];
                $again = $job['tries'] + 1 < count(self::RETRY_DELAYS) && ($again === 0 || $wait < $again) ? $wait : $again;
                $notes[] = $why;
            }
            update_option(self::SWAP_SRC_OPTION, count($held) > 200 ? array_slice($held, -200, null, true) : $held, false);
        }
        if ($jobs !== []) {
            self::log('plan-swap-src', $key, ['landed' => $landed, 'why' => implode(',', array_unique($notes))]);
        }
        $owed = self::swapSrcOwed();
        if ($landed > 0 && !isset($owed[$key])) {
            $owed[$key] = time();
            update_option(self::SWAP_SRC_OWED, count($owed) > 200 ? array_slice($owed, -200, null, true) : $owed, false);
        }
        if (!$left && isset($owed[$key])) {
            unset($owed[$key]);
            update_option(self::SWAP_SRC_OWED, $owed, false);
            if (function_exists('wpc_land_purge_coalesced')) {
                wpc_land_purge_coalesced($key, function_exists('wpc_land_page_url') ? (string) wpc_land_page_url($key) : '', 'crit-plan');
            }
        }
        if (($left || $again > 0) && function_exists('wp_schedule_single_event') && !(function_exists('wp_next_scheduled') && wp_next_scheduled(self::SCAN_EVENT, [$key]))) {
            wp_schedule_single_event(time() + ($left ? self::SCAN_DELAY : $again), self::SCAN_EVENT, [$key]);
        }
        return $landed;
    }

    /** The pages that have a copy landed from a src and are not purged for it yet, by page key. */
    private static function swapSrcOwed()
    {
        $owed = function_exists('get_option') ? get_option(self::SWAP_SRC_OWED, []) : [];
        return is_array($owed) ? $owed : [];
    }

    /** Whether $body is a whole $kind image by its container: a WebP whose RIFF length is its length, an AVIF that is ftyp then whole boxes to its end. */
    private static function swapWhole($body, $kind)
    {
        $size = strlen($body);
        if ($kind === 'webp') {
            return $size >= 16 && $size - 8 === (int) unpack('V', substr($body, 4, 4))[1];
        }
        $at = 0;
        $boxes = 0;
        while ($at + 8 <= $size) {
            $length = (int) unpack('N', substr($body, $at, 4))[1];
            $head = 8;
            if ($length === 1 && $at + 16 <= $size) {
                $length = (int) unpack('J', substr($body, $at + 8, 8))[1];
                $head = 16;
            } elseif ($length === 0) {
                $length = $size - $at;
            }
            if ($length < $head || $at + $length > $size || ($boxes === 0 && substr($body, 4, 4) !== 'ftyp')) {
                return false;
            }
            $at += $length;
            $boxes++;
        }
        return $at === $size && $boxes >= 2;
    }

    /**
     * One GET of $src into $path: '' when the copy is now on disk, else why not (busy, pressure, no-dir, transport, status-N, not_landed, no-store, oversize, empty, bad_format, write, present).
     * Nothing already at $path is replaced: a file that appears while the fetch runs keeps its bytes and the fetch is dropped as 'present'.
     */
    private static function swapSrcLand($src, $path, $kind)
    {
        if (function_exists('wpc_under_pressure') && wpc_under_pressure()) {
            return 'pressure';
        }
        $lock = 'wpc_plan_swap_src_' . md5((string) $path);
        if (!function_exists('wpc_worker_lock') || !wpc_worker_lock($lock, 0)) {
            return 'busy';
        }
        $part = '';
        try {
            if (@file_exists($path)) {
                return 'busy';
            }
            if (!@is_dir(dirname($path))) {
                return 'no-dir';
            }
            $response = wp_remote_get($src, [
                'timeout'             => self::SWAP_SRC_TIMEOUT,
                'redirection'         => 0,
                'limit_response_size' => self::SWAP_SRC_MAX_BYTES + 1,
                'user-agent'          => 'WPCHeroLand/1.0',
                'headers'             => ['Accept' => 'image/avif,image/webp'],
            ]);
            if (is_wp_error($response)) {
                return 'transport';
            }
            $code = (int) wp_remote_retrieve_response_code($response);
            if ($code !== 200) {
                return 'status-' . $code;
            }
            $header = static function ($name) use ($response) {
                $value = wp_remote_retrieve_header($response, $name);
                return is_array($value) ? implode(',', array_map('strval', $value)) : (string) $value;
            };
            if (trim($header('x-landed')) === '0') {
                return 'not_landed';
            }
            if (stripos($header('cache-control'), 'no-store') !== false) {
                return 'no-store';
            }
            $length = $header('content-length');
            $body = (string) wp_remote_retrieve_body($response);
            if (($length !== '' && (int) $length > self::SWAP_SRC_MAX_BYTES) || strlen($body) > self::SWAP_SRC_MAX_BYTES) {
                return 'oversize';
            }
            if ($body === '') {
                return 'empty';
            }
            if (self::swapKind(substr($body, 0, 32)) !== $kind || !self::swapWhole($body, $kind)) {
                return 'bad_format';
            }
            $part = $path . '.part';
            if (@file_put_contents($part, $body) !== strlen($body)) {
                @unlink($part);
                return 'write';
            }
            if (@file_exists($path)) {
                @unlink($part);
                return 'present';
            }
            $linked = function_exists('link') && @link($part, $path);
            if (!$linked && @file_exists($path)) {
                @unlink($part);
                return 'present';
            }
            if ($linked) {
                @unlink($part);
                return '';
            }
            if (!@rename($part, $path)) {
                @unlink($part);
                return 'write';
            }
            return '';
        } catch (\Throwable $e) {
            if ($part !== '') {
                @unlink($part);
            }
            return 'write';
        } finally {
            wpc_worker_unlock($lock);
        }
    }

    /** The upload file an address of this site names ('file', '' when absent; 'path', where it is or would be) and its address in the site's own form ('url'); all '' when it is not inside the uploads folder. */
    private static function swapFile($address)
    {
        $none = ['file' => '', 'url' => '', 'path' => ''];
        $upload = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        $path = rawurldecode((string) parse_url(html_entity_decode(trim((string) $address), ENT_QUOTES), PHP_URL_PATH));
        if ($path === '' || !is_array($upload) || empty($upload['baseurl']) || empty($upload['basedir']) || !empty($upload['error'])) {
            return $none;
        }
        $basePath = rtrim((string) parse_url((string) $upload['baseurl'], PHP_URL_PATH), '/');
        $rel = '';
        if ($basePath !== '' && strpos($path, $basePath . '/') === 0) {
            $rel = substr($path, strlen($basePath) + 1);
        } elseif (($at = strpos($path, '/wp-content/uploads/')) !== false) {
            $rel = substr($path, $at + strlen('/wp-content/uploads/'));
        }
        if ($rel === '' || strpos($rel, '..') !== false || strpos($rel, "\0") !== false) {
            return $none;
        }
        $file = rtrim((string) $upload['basedir'], '/') . '/' . $rel;
        return ['file' => @is_file($file) ? $file : '', 'url' => rtrim((string) $upload['baseurl'], '/') . '/' . implode('/', array_map('rawurlencode', explode('/', $rel))), 'path' => $file];
    }

    /** True when $url names the image the page's measured LCP paints on $device. */
    private static function swapIsLcp($url, $device)
    {
        foreach (wps_ic_atf_observation::heroAddresses(wps_ic_atf_observation::measuredLcp($device)) as $address) {
            if (wps_ic_image_preload_set::sameRendition($url, $address)) {
                return true;
            }
        }
        return false;
    }

    /** True when $address is exactly the url a swap row names, or with $includingTwin the row's twin. */
    private static function swapMatches($address, array $row, $includingTwin)
    {
        if (self::plainParts($address, true) === null) {
            return false;
        }
        $found = wps_ic_plan_rules::address(trim((string) $address), true);
        if (!is_array($found)) {
            return false;
        }
        $path = rawurldecode((string) $found['path']);
        $named = wps_ic_plan_rules::address((string) $row['plan'][0], true);
        if (is_array($named) && $path === rawurldecode((string) $named['path'])) {
            return true;
        }
        $twin = $includingTwin ? wps_ic_plan_rules::address((string) $row['twin'], true) : null;
        return is_array($twin) && $path === rawurldecode((string) $twin['path']);
    }

    private static function swapOwns($twin, array $rows)
    {
        foreach ($rows as $row) {
            if (!empty($row['swap']) && (string) $row['twin'] === (string) $twin) {
                return true;
            }
        }
        return false;
    }

    /** Where the page spells $url: 'img' (outside any style), 'css' (only in a style block or attribute), or 'none'. */
    private static function swapPlace($html, $url)
    {
        $name = rawurldecode(basename((string) parse_url((string) $url, PHP_URL_PATH)));
        if ($name === '' || (stripos($html, $name) === false && stripos($html, rawurlencode($name)) === false)) {
            return 'none';
        }
        $bare = preg_replace('#<style\b[^>]*>.*?</style\s*>#is', '', $html);
        $bare = is_string($bare) ? preg_replace('/\sstyle\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', '', $bare) : null;
        return is_string($bare) && stripos($bare, $name) === false && stripos($bare, rawurlencode($name)) === false ? 'css' : 'img';
    }

    private static $swapMask = [];
    private static $swapRefused = [];
    private static $swapBroken = false;

    /** Leaves every row of $rows refused as unsupported in $planSwap. */
    private static function swapRefuse(array $rows)
    {
        foreach ($rows as $key => $row) {
            self::$planSwap[(int) substr((string) $key, 5)] = ['why' => 'unsupported'];
        }
    }

    /** A preg_* result handed back as it is; a false or null one marks the image pass broken for every swap row. */
    private static function scanned($result)
    {
        if ($result === false || $result === null) {
            self::$swapBroken = true;
        }
        return $result;
    }

    /** The start tag $text opens with, as a browser tokenizes it: its lower-case name, its attributes (the first occurrence of a name is kept, a valueless one is empty) and the offset of its closing '>'; null when it never closes. */
    private static function startTag($text)
    {
        $text = (string) $text;
        $length = strlen($text);
        $space = " \t\n\r\f";
        if ($length < 2 || $text[0] !== '<') {
            return null;
        }
        $at = 1 + strcspn($text, $space . '/>', 1);
        $tag = ['name' => strtolower(substr($text, 1, $at - 1)), 'attributes' => [], 'end' => -1];
        while ($at < $length) {
            $at += strspn($text, $space . '/', $at);
            if ($at >= $length) {
                break;
            }
            if ($text[$at] === '>') {
                $tag['end'] = $at;
                return $tag;
            }
            $size = 1 + strcspn($text, $space . '/>=', $at + 1);
            $name = strtolower(substr($text, $at, $size));
            $at += $size;
            $at += strspn($text, $space, $at);
            $value = '';
            if ($at < $length && $text[$at] === '=') {
                $at++;
                $at += strspn($text, $space, $at);
                if ($at < $length && ($text[$at] === '"' || $text[$at] === "'")) {
                    $close = strpos($text, $text[$at], $at + 1);
                    if ($close === false) {
                        return null;
                    }
                    $value = substr($text, $at + 1, $close - $at - 1);
                    $at = $close + 1;
                } else {
                    $size = strcspn($text, $space . '>', $at);
                    $value = substr($text, $at, $size);
                    $at += $size;
                }
            }
            if (!array_key_exists($name, $tag['attributes'])) {
                $tag['attributes'][$name] = $value;
            }
        }
        return null;
    }

    /** True when $text is exactly one <img> start tag, holds no other '<', and its width and height are both positive whole numbers. */
    private static function sizedImage($text)
    {
        $text = (string) $text;
        $tag = strlen($text) > 4 && strpos($text, '<', 1) === false ? self::startTag($text) : null;
        if ($tag === null || $tag['name'] !== 'img' || $tag['end'] !== strlen($text) - 1) {
            return false;
        }
        foreach (['width', 'height'] as $name) {
            $value = trim(isset($tag['attributes'][$name]) ? $tag['attributes'][$name] : '', " \t\n\r\f");
            if ($value === '' || strspn($value, '0123456789') !== strlen($value) || ltrim($value, '0') === '') {
                return false;
            }
        }
        return true;
    }

    /** True when $text is exactly one <picture> element made of its open tag, text, <source> tags, at least one <img>, every <img> sized, and its close tag. */
    private static function sizedPicture($text)
    {
        $parts = explode('<', (string) $text);
        $last = count($parts) - 1;
        if ($last < 2 || $parts[0] !== '' || strcasecmp($parts[$last], '/picture>') !== 0) {
            return false;
        }
        $open = self::startTag('<' . $parts[1]);
        if ($open === null || $open['name'] !== 'picture') {
            return false;
        }
        $images = 0;
        for ($at = 2; $at < $last; $at++) {
            $tag = self::startTag('<' . $parts[$at]);
            if ($tag === null || ($tag['name'] !== 'img' && $tag['name'] !== 'source')) {
                return false;
            }
            if ($tag['name'] === 'img') {
                if (!self::sizedImage(substr('<' . $parts[$at], 0, $tag['end'] + 1))) {
                    return false;
                }
                $images++;
            }
        }
        return $images > 0;
    }

    /** Every address the <img> tags (src, srcset, data-src, data-srcset) and <source> tags (srcset) of $text name. */
    private static function swapNamed($text)
    {
        $found = [];
        foreach (['img' => ['src', 'srcset', 'data-src', 'data-srcset'], 'source' => ['srcset']] as $element => $names) {
            if (!self::scanned(preg_match_all('/' . wps_rewriteLogic::openTag($element) . '/i', (string) $text, $tags))) {
                continue;
            }
            foreach ($tags[0] as $tag) {
                foreach (wps_rewriteLogic::tagAttributes($tag) as $attribute) {
                    if ($attribute['raw'] === null || $attribute['raw'] === '' || !in_array(strtolower($attribute['name']), $names, true)) {
                        continue;
                    }
                    foreach (wpc_srcset_parse(html_entity_decode((string) $attribute['raw'], ENT_QUOTES)) as $entry) {
                        $found[] = $entry[0];
                    }
                }
            }
        }
        return $found;
    }

    /** The swap rows whose url no unsized <img> of the page as written names (src, srcset, data-src, data-srcset, or a <source srcset> of its <picture>); a row an unsized img names is refused as unsupported, and every row is when a scan of the page fails. */
    private static function swapSized($html, array $rows)
    {
        if ($rows === []) {
            return $rows;
        }
        $html = (string) $html;
        self::$swapBroken = false;
        $unsized = static function ($tag) {
            foreach (['width', 'height'] as $name) {
                $value = trim((string) self::attribute($tag, $name));
                if ($value === '' || strspn($value, '0123456789') !== strlen($value) || ltrim($value, '0') === '') {
                    return true;
                }
            }
            return !self::sizedImage($tag);
        };
        $addresses = [];
        $collect = static function ($tag, array $names) use (&$addresses) {
            foreach ($names as $name) {
                $value = self::attribute($tag, $name);
                foreach (($value === null || $value === '') ? [] : wpc_srcset_parse($value) as $entry) {
                    $addresses[] = $entry[0];
                }
            }
        };
        if (self::scanned(preg_match_all('/' . wps_rewriteLogic::openTag('picture') . '.*?<\/picture\s*>/is', $html, $pictures))) {
            foreach ($pictures[0] as $picture) {
                $imgs = self::scanned(preg_match_all('/' . wps_rewriteLogic::IMG_TAG . '/i', $picture, $img)) ? array_filter($img[0], $unsized) : [''];
                if ($imgs === []) {
                    continue;
                }
                if (self::scanned(preg_match_all('/' . wps_rewriteLogic::openTag('source') . '/i', $picture, $sources))) {
                    foreach ($sources[0] as $source) {
                        $collect($source, ['srcset']);
                    }
                }
            }
        }
        if (self::scanned(preg_match_all('/' . wps_rewriteLogic::IMG_TAG . '/i', $html, $tags))) {
            foreach ($tags[0] as $tag) {
                if ($unsized($tag)) {
                    $collect($tag, ['src', 'srcset', 'data-src', 'data-srcset']);
                }
            }
        }
        if (self::$swapBroken) {
            self::$swapBroken = false;
            self::swapRefuse($rows);
            return [];
        }
        foreach ($rows as $key => $row) {
            foreach ($addresses as $address) {
                if (self::swapMatches($address, $row, false)) {
                    self::swapRefuse([$key => $row]);
                    unset($rows[$key]);
                    break;
                }
            }
        }
        return $rows;
    }

    /**
     * $edit($rows, $stats) over one <img> tag or one <picture> block, $text being that tag or block as the editor holds it.
     * The swap rows take part only when the tag or block, as it will be written, is sized; otherwise $edit runs without them and every swap row that names an address there, or would have changed the result, is left in $swapRefused.
     */
    private static function guarded($text, $picture, array $rows, array &$stats, $edit)
    {
        $swap = [];
        foreach ($rows as $key => $row) {
            if (!empty($row['swap'])) {
                $swap[$key] = $row;
            }
        }
        if ($swap === []) {
            return $edit($rows, $stats);
        }
        $text = (string) $text;
        foreach (strpos($text, "\x01") === false ? [] : self::$swapMask as $masked) {
            $text = $masked === [] ? $text : strtr($text, $masked);
        }
        if ($picture ? self::sizedPicture($text) : self::sizedImage($text)) {
            return $edit($rows, $stats);
        }
        $plain = array_diff_key($rows, $swap);
        $out = $edit($plain, $stats);
        $named = self::swapNamed($text);
        $probe = $stats;
        $moved = $edit($rows, $probe) !== $out;
        foreach ($swap as $key => $row) {
            $refuse = false;
            foreach ($named as $address) {
                $refuse = $refuse || self::swapMatches($address, $row, false);
            }
            if (!$refuse && $moved) {
                $probe = $stats;
                $refuse = $edit($plain + [$key => $row], $probe) !== $out;
            }
            if ($refuse) {
                self::$swapRefused[$key] = true;
                unset($swap[$key]);
            }
        }
        $probe = $stats;
        if ($moved && $swap !== [] && $edit($plain + $swap, $probe) !== $out) {
            self::$swapRefused += array_fill_keys(array_keys($swap), true);
        }
        return $out;
    }

    /** Record what each img_swap entry of a single-device render did: gates, the entry's own refusals, whether the page names the url, the landing, then whether the page names the landed copy. */
    public static function planSwapReport($html, wps_ic_plan_rules $rules)
    {
        $devices = $rules->devices();
        if (count($devices) !== 1) {
            $rules->unavailable(['img_swap'], 'device_scope');
            self::$planSwap = [];
            return;
        }
        $device = (string) reset($devices);
        $leg = wps_ic_atf_observation::plan($device)['img_swap'];
        $gate = self::killed('off_plan_img_swap') ? 'killed' : (!self::sameOriginOn() || !self::landOn() ? 'setting_off' : '');
        foreach (array_values((array) $leg['value']) as $index => $entry) {
            $found = $gate !== '' ? [] : (self::$planSwap[$index] ?? self::swapOutcome($entry, $device));
            $why = $gate;
            if ($why === '' && isset($found['why']) && in_array($found['why'], ['user_exclude', 'lcp'], true)) {
                $why = $found['why'];
            }
            if ($why === '') {
                $twin = isset($found['twin']) ? basename((string) parse_url($found['twin'], PHP_URL_PATH)) : '';
                $place = self::swapPlace($html, (string) $entry['url']);
                if ($place === 'none') {
                    $why = 'not_on_page';
                } elseif ($place === 'css') {
                    $why = 'css_background';
                } elseif ($twin !== '' && strpos($html, $twin) !== false) {
                    $why = '';
                } else {
                    $why = isset($found['why']) ? $found['why'] : 'unsupported';
                }
            }
            $rules->record('img_swap', [$device => 1], $why);
            $rules->item('img_swap', $device, $index, $why, $why === '' && isset($found['b']) ? ['b' => $found['b']] : []);
        }
        self::$planSwap = [];
    }

    private static function killed($name)
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort((string) $name) === 1;
    }

    /** The bytes a background hero's twin may not exceed when its record names no fetched bytes: the WebP beside the rendition, else the source file. 0 when neither is on disk. */
    private static function diskBound(array $res)
    {
        $folder = dirname((string) $res['twin_abs']) . '/';
        foreach (['webp', (string) $res['ext']] as $extension) {
            $path = $folder . $res['name'] . '.' . $extension;
            if ($extension !== '' && @is_file($path) && (int) @filesize($path) > 0) {
                return (int) @filesize($path);
            }
        }
        return 0;
    }

    /** The served bound the page's current record gives the hero $res, 0 when the record no longer names it. */
    private static function servedFromRecord($key, array $res)
    {
        $document = self::document($key);
        if (!is_array($document)) {
            return 0;
        }
        foreach (self::heroes($document) as $job) {
            if ($job['res']['id'] === $res['id'] && $job['res']['file'] === $res['file'] && $job['served'] > 0) {
                return (int) $job['served'];
            }
        }
        return 0;
    }

    /** The renditions a hero job is about: the hero's own, the ideal-width one when no rung covers the need, and for each device's need the rung that covers it (coveringRung()). */
    private static function targetsOf(array $res, $ideal, array $needs)
    {
        $targets = [$res];
        if ($ideal !== null) {
            $targets[] = $ideal;
        }
        foreach (array_unique(array_map('intval', $needs)) as $need) {
            $rung = self::coveringRung($res, $need);
            if ($rung === null) {
                continue;
            }
            $known = false;
            foreach ($targets as $target) {
                $known = $known || $target['file'] === $rung['file'];
            }
            if (!$known) {
                $targets[] = $rung;
            }
        }
        return $targets;
    }

    private static function allLanded(array $targets)
    {
        foreach ($targets as $target) {
            $rec = self::receipt($target['id'], $target['file']);
            if ($rec === [] || $rec['state'] !== 'landed' || !self::stillLanded($target, $rec)) {
                return false;
            }
        }
        return true;
    }

    /**
     * One step for a job whose twins are not all landed: prove each, and send what is not proven (or wait, or give up).
     * Answers 'landed', 'sent', 'wait' or 'gave_up'. One send carries every rendition of the attachment that needs one.
     */
    private static function advance(array $job, $key)
    {
        $res = $job['res'];
        $id = (int) $res['id'];
        $file = (string) $res['file'];
        $old = self::book($id, $file);
        $n = (int) ($old['n'] ?? 0);
        $open = [];
        $larger = 0;
        $why = '';
        foreach ($job['targets'] as $target) {
            $verdict = self::prove($target, $job['served']);
            self::record($target, $verdict);
            if ($verdict['state'] === 'landed') {
                continue;
            }
            if ($verdict['state'] === 'larger') {
                $larger++;
                continue;
            }
            $open[] = ['res' => $target, 'verdict' => $verdict];
            $why = $why !== '' ? $why : (string) $verdict['why'];
        }
        $book = [
            'n' => $n, 'defers' => (int) ($old['defers'] ?? 0), 'u' => (int) ($old['u'] ?? 0), 'last' => (int) ($old['last'] ?? 0), 'next' => 0, 'why' => $why, 'gave_up' => 0,
            'addr' => substr((string) $job['addr'], 0, 400), 'served' => (int) $job['served'], 'key' => (string) $key, 'device' => (string) ($job['device'] ?? ''),
            'ideal' => $job['ideal'] === null ? 0 : (int) $job['ideal']['width'], 'need' => (int) $job['need'], 'needs' => array_values(array_map('intval', $job['needs'])),
        ] + (!empty($job['atf']) ? ['atf' => 1] : []);
        if ($open === []) {
            if ($larger === 0) {
                self::clearBook($id, $file);
                self::surface($key, $job['targets'], (string) $job['device']);
                return 'landed';
            }
            self::surface($key, $job['targets'], (string) $job['device']);
            return self::giveUp($res, $book, 'larger');
        }
        $blindAll = true;
        foreach ($open as $row) {
            $blindAll = $blindAll && !empty($row['verdict']['blind']);
        }
        if ($blindAll) {
            $book['u']++;
            return self::wait($res, $book, self::delayAfter($book['u']), $why);
        }
        if ($n >= self::MAX_TRIES) {
            return self::giveUp($res, $book, 'tries');
        }
        $send = [];
        foreach ($open as $row) {
            $state = $row['verdict']['state'];
            if ($state !== 'unproven' || $row['verdict']['why'] === 'no-manifest-sha') {
                $send[] = $row['res'];
            }
        }
        if ($send === []) {
            $book['n'] = $n + 1;
            return self::wait($res, $book, self::delayAfter($book['n']), $why);
        }
        $atfLane = self::atfOn();
        if ($atfLane && !empty($job['atf'])) {
            $hold = self::atfAdmit($res, (string) $key);
            if ($hold !== null) {
                self::log('atf-land-hold', (string) $id, ['id' => $id, 'file' => $file, 'why' => $hold['why'], 'wait' => (int) $hold['wait']]);
                return self::wait($res, $book, $hold['wait'], $hold['why']);
            }
        }
        $sent = self::send($id, $send);
        if ($atfLane && $sent['ok']) {
            self::atfNote($res, (string) $key, !empty($job['atf']));
        }
        self::log('hero-land-dispatch', (string) $id, ['id' => $id, 'file' => $file, 'ok' => $sent['ok'] ? 1 : 0, 'why' => (string) $sent['why'], 'n' => $n + 1, 'targets' => count($send)]);
        if (!$sent['ok'] && (int) $sent['defer'] > 0) {
            $book['defers'] = (int) ($old['defers'] ?? 0) + 1;
            if ($book['defers'] > self::MAX_DEFERS) {
                return self::giveUp($res, $book, 'deferred');
            }
            return self::wait($res, $book, (int) $sent['defer'], (string) $sent['why']);
        }
        $book['n'] = $n + 1;
        $book['last'] = time();
        $book['why'] = (string) $sent['why'];
        if (!$sent['ok']) {
            return self::wait($res, $book, self::delayAfter($book['n']), (string) $sent['why']);
        }
        foreach ($send as $target) {
            self::record($target, ['state' => 'pending', 'sha' => self::fileSha((string) $target['twin_abs']), 'why' => '']);
        }
        $book['next'] = time() + self::delayAfter($book['n']);
        self::saveBook($id, $file, $book);
        self::schedule(self::PULL_AFTER, $id, $file, 'pull');
        self::schedule(self::PROVE_AFTER, $id, $file, 'prove');
        self::schedule(self::delayAfter($book['n']), $id, $file, 'retry');
        return 'sent';
    }

    // ─── the first-screen land ceiling (cohort atf_same_origin) ──────────────────────────────

    /**
     * The one ledger of the first-screen land lane (an option, never autoloaded): the image -> the page that sent it, each page's images sent
     * in the last day, the sends of the last hour, and the pages and images the scans saw (the volume receipt). Entries past their window are
     * dropped on every read; each map holds at most ATF_LEDGER_MAX entries, the newest kept.
     */
    private static function atfLedger()
    {
        $now = time();
        $led = function_exists('get_option') ? get_option(self::ATF_LEDGER, []) : [];
        $led = is_array($led) ? $led : [];
        $img = [];
        foreach (isset($led['img']) && is_array($led['img']) ? $led['img'] : [] as $name => $row) {
            if (is_array($row) && isset($row['key'], $row['at']) && ($now - (int) $row['at']) < self::ATF_IMAGE_HOLD) {
                $img[(string) $name] = ['key' => (string) $row['key'], 'at' => (int) $row['at']];
            }
        }
        $page = [];
        foreach (isset($led['page']) && is_array($led['page']) ? $led['page'] : [] as $key => $list) {
            $keep = [];
            foreach (is_array($list) ? $list : [] as $name => $at) {
                if (($now - (int) $at) < self::ATF_PAGE_WINDOW) {
                    $keep[(string) $name] = (int) $at;
                }
            }
            if ($keep !== []) {
                $page[(string) $key] = $keep;
            }
        }
        $hour = [];
        foreach (isset($led['hour']) && is_array($led['hour']) ? $led['hour'] : [] as $at) {
            if (($now - (int) $at) < self::ATF_HOUR_WINDOW) {
                $hour[] = (int) $at;
            }
        }
        sort($hour);
        $seen = [];
        foreach (isset($led['seen']) && is_array($led['seen']) ? $led['seen'] : [] as $key => $row) {
            if (is_array($row) && isset($row['at'], $row['rows']) && ($now - (int) $row['at']) < self::ATF_IMAGE_HOLD) {
                $seen[(string) $key] = ['rows' => (int) $row['rows'], 'at' => (int) $row['at']];
            }
        }
        $images = [];
        foreach (isset($led['images']) && is_array($led['images']) ? $led['images'] : [] as $name => $at) {
            if (($now - (int) $at) < self::ATF_IMAGE_HOLD) {
                $images[(string) $name] = (int) $at;
            }
        }
        $newest = static function (array $map) {
            if (count($map) > self::ATF_LEDGER_MAX) {
                uasort($map, static function ($a, $b) { return (is_array($b) ? $b['at'] : $b) <=> (is_array($a) ? $a['at'] : $a); });
                $map = array_slice($map, 0, self::ATF_LEDGER_MAX, true);
            }
            return $map;
        };
        return ['img' => $newest($img), 'page' => array_slice($page, -self::ATF_LEDGER_MAX, null, true), 'hour' => array_slice($hour, -self::ATF_LEDGER_MAX), 'seen' => $newest($seen), 'images' => $newest($images)];
    }

    private static function atfLedgerSave(array $led)
    {
        if (function_exists('update_option')) {
            update_option(self::ATF_LEDGER, $led, false);
        }
    }

    /** One name per image site-wide: the attachment id, else the source address without query, size suffix or case. */
    private static function atfImageKey(array $res)
    {
        if ((int) $res['id'] > 0) {
            return 'a' . (int) $res['id'];
        }
        $address = strtolower((string) preg_replace('/[?#].*$/', '', (string) ($res['addr'] ?? $res['file'] ?? '')));
        return 'u' . md5((string) preg_replace('/-\d+x\d+(?=\.[a-z0-9]+$)/', '', $address));
    }

    /** True while another page's land of this image is the one on record: this page waits for its receipt instead of sending it again. */
    private static function atfOwnedElsewhere(array $res, $key)
    {
        $led = self::atfLedger();
        $own = $led['img'][self::atfImageKey($res)] ?? null;
        return $own !== null && $own['key'] !== (string) $key;
    }

    /** True for a first-screen job whose image another page's land holds: every path that dispatches asks this before it sends. */
    private static function atfHeld(array $job, $key)
    {
        return !empty($job['atf']) && self::atfOwnedElsewhere($job['res'], $key);
    }

    /**
     * The ceiling on the lands the plugin starts for first-screen images (a hero or LCP land is never asked): at most ATF_PAGE_CAP images per
     * page in a day, at most ATF_HOUR_CAP sends per site in a rolling hour. Answers null (send), or the reason and the seconds the job waits in
     * its own book (no new queue, nothing dropped: the book sends it when the window has room).
     */
    private static function atfAdmit(array $res, $key)
    {
        $now = time();
        $led = self::atfLedger();
        $name = self::atfImageKey($res);
        $mine = $led['page'][(string) $key] ?? [];
        if (!isset($mine[$name]) && count($mine) >= self::ATF_PAGE_CAP) {
            return ['why' => 'atf-page-cap', 'wait' => max(30, min($mine) + self::ATF_PAGE_WINDOW - $now + 1)];
        }
        if (count($led['hour']) >= self::ATF_HOUR_CAP) {
            return ['why' => 'atf-hour-cap', 'wait' => max(30, $led['hour'][count($led['hour']) - self::ATF_HOUR_CAP] + self::ATF_HOUR_WINDOW - $now + 1)];
        }
        return null;
    }

    /** A send the door took: the image's owner page; for a first-screen job also the page's day count and the site's hour count. */
    private static function atfNote(array $res, $key, $atfJob)
    {
        $now = time();
        $led = self::atfLedger();
        $name = self::atfImageKey($res);
        if (!isset($led['img'][$name]) || $led['img'][$name]['key'] === (string) $key) {
            $led['img'][$name] = ['key' => (string) $key, 'at' => $now];
        }
        if ($atfJob) {
            $led['hour'][] = $now;
            $led['page'][(string) $key][$name] = $led['page'][(string) $key][$name] ?? $now;
        }
        self::atfLedgerSave($led);
    }

    /** One scan of a page with the cohort on: the page's first-screen rows and images into the ledger; the volume receipt carries the site's totals. */
    private static function atfVolumeNote($key, array $document, array $jobs)
    {
        $led = self::atfLedger();
        $rows = 0;
        foreach (['mobile', 'desktop'] as $device) {
            $rows += isset($document['atf_images'][$device]) && is_array($document['atf_images'][$device]) ? count($document['atf_images'][$device]) : 0;
        }
        $led['seen'][(string) $key] = ['rows' => $rows, 'at' => time()];
        foreach ($jobs as $job) {
            $led['images'][self::atfImageKey($job['res'])] = time();
        }
        self::atfLedgerSave($led);
        self::log('atfso-volume', $key, self::atfVolume($led));
    }

    /** The cohort's volume on this site: pages scanned, first-screen rows over those pages, distinct images, lands sent in the last hour. */
    public static function atfVolume($led = null)
    {
        $led = $led === null ? self::atfLedger() : $led;
        $rows = 0;
        foreach ($led['seen'] as $row) {
            $rows += (int) $row['rows'];
        }
        return ['pages' => count($led['seen']), 'rows' => $rows, 'images' => count($led['images']), 'sent_hour' => count($led['hour'])];
    }

    private static function wait(array $res, array $book, $seconds, $why)
    {
        $seconds = max(30, (int) $seconds);
        $book['next'] = time() + $seconds;
        $book['why'] = (string) $why;
        self::saveBook($res['id'], $res['file'], $book);
        self::schedule($seconds, $res['id'], $res['file'], 'retry');
        return 'wait';
    }

    private static function giveUp(array $res, array $book, $why)
    {
        $book['gave_up'] = time();
        $book['next'] = 0;
        $book['why'] = (string) $why;
        self::saveBook($res['id'], $res['file'], $book);
        self::log('hero-land-gaveup', (string) $res['id'], ['id' => (int) $res['id'], 'file' => (string) $res['file'], 'n' => (int) $book['n'], 'why' => (string) $why]);
        return 'gave_up';
    }

    /** Seconds from the n-th try to the next: 5 min, 30 min, 2 h, 12 h, then once a day. */
    public static function delayAfter($n)
    {
        $n = max(1, (int) $n);
        return $n <= count(self::RETRY_DELAYS) ? (int) self::RETRY_DELAYS[$n - 1] : self::RETRY_DAILY;
    }

    private static function schedule($seconds, $id, $file, $phase)
    {
        if (!function_exists('wp_schedule_single_event')) {
            return false;
        }
        return (bool) wp_schedule_single_event(time() + max(1, (int) $seconds), self::TICK_EVENT, [(int) $id, (string) $file, (string) $phase]);
    }

    /**
     * Send the renditions to the one dispatch door as one job. The reason is the local `hero`; the request reports trigger `prewarm` (the value
     * the service already takes from the Compress button) and carries `priority: hero`, which is the lane the orchestrator is asked to read.
     * Only AVIF is asked for, and only these sizes (the smart-lazy needed_widths; an ideal-width rendition rides as an extra variant).
     * Answers {ok, why, defer}: `defer` is the seconds a back-off still has to run (the attempt admission), which is a wait and not a try.
     */
    private static function send($id, array $targets)
    {
        $id = (int) $id;
        if (!class_exists('wps_ic_image_optimize')) {
            return ['ok' => false, 'why' => 'no-door', 'defer' => 0];
        }
        if (function_exists('wpc_v2_is_store_broken_active') && wpc_v2_is_store_broken_active()) {
            return ['ok' => false, 'why' => 'store-broken', 'defer' => 0];
        }
        $gate = wps_ic_image_optimize::refusal($id, 'hero');
        if ($gate !== null) {
            return ['ok' => false, 'why' => (string) $gate, 'defer' => $gate === 'backoff_wait' ? self::backoffLeft($id) : 0];
        }
        if (class_exists('wps_local_compress')) {
            try {
                $compress = new wps_local_compress();
                if (method_exists($compress, 'backup_all_sizes')) {
                    $compress->backup_all_sizes($id);
                }
            } catch (\Throwable $e) {
            }
        }
        $options = function_exists('get_option') && defined('WPS_IC_OPTIONS') ? get_option(WPS_IC_OPTIONS) : [];
        $maxWidth = (is_array($options) && !empty($options['maxWidth'])) ? (int) $options['maxWidth'] : 2560;
        $widths = [];
        $extra = [];
        foreach ($targets as $target) {
            $width = !empty($target['parent']) ? $maxWidth : (int) $target['width'];
            if ($width > 0) {
                $widths[] = $width;
            }
            if (!empty($target['variant'])) {
                $extra[] = $target['variant'];
            }
        }
        $overrides = [
            'formats'         => ['avif'],
            'resubmit_reason' => 'missing_variant',
            'priority'        => 'hero',
            'triggerContext'  => 'hero-land',
        ];
        if ($widths !== []) {
            $overrides['needed_widths'] = array_values(array_unique($widths));
        }
        if ($extra !== []) {
            $overrides['extra_variants'] = $extra;
        }
        $result = wps_ic_image_optimize::dispatch($id, 'hero', $overrides);
        if (!empty($result['ok'])) {
            return ['ok' => true, 'why' => (($result['outcome'] ?? '') === 'deduplicated') ? 'deduplicated' : '', 'defer' => 0];
        }
        $why = !empty($result['refused']) ? (string) ($result['reason'] ?? 'refused') : (string) ($result['error'] ?? 'failed');
        return ['ok' => false, 'why' => $why, 'defer' => $why === 'backoff_wait' ? self::backoffLeft($id) : 0];
    }

    private static function backoffLeft($id)
    {
        $a = get_post_meta((int) $id, 'ic_v2_attempts', true);
        $n = (is_array($a) && isset($a['n'])) ? (int) $a['n'] : 0;
        $last = (is_array($a) && isset($a['last'])) ? (int) $a['last'] : 0;
        $spacing = (array) apply_filters('wpc_v2_attempt_spacing', [600, 1800, 7200]);
        $wait = isset($spacing[$n - 1]) ? (int) $spacing[$n - 1] : 7200;
        return max(30, $wait - (time() - $last));
    }

    private static function backoffRemaining($id)
    {
        $a = get_post_meta((int) $id, 'ic_v2_attempts', true);
        $n = (is_array($a) && isset($a['n'])) ? (int) $a['n'] : 0;
        if ($n <= 0) { return 0; }
        $last = (is_array($a) && isset($a['last'])) ? (int) $a['last'] : 0;
        $spacing = (array) apply_filters('wpc_v2_attempt_spacing', [600, 1800, 7200]);
        $wait = isset($spacing[$n - 1]) ? (int) $spacing[$n - 1] : 7200;
        return $wait - (time() - $last);
    }

    // ─── the proof ───────────────────────────────────────────────────────────────────────────

    /**
     * The four checks, in order: the file is on disk and is AVIF; its sha256 is the one the manifest announced; the site's own web
     * server answers a HEAD for its address 200 image/avif without a redirect; it is not larger than the CDN variant the page serves
     * (`$served` bytes, lcp_element fetched_bytes). Answers {state, sha, why}.
     */
    public static function prove(array $res, $served)
    {
        $file = (string) $res['twin_abs'];
        clearstatcache(true, $file);
        $bytes = @is_file($file) ? (int) @filesize($file) : 0;
        if ($bytes <= 0) {
            return ['state' => 'missing', 'sha' => '', 'why' => 'no-file'];
        }
        $head = '';
        $handle = @fopen($file, 'rb');
        if ($handle) {
            $head = (string) fread($handle, 32);
            fclose($handle);
        }
        $sha = (string) @hash_file('sha256', $file);
        if (!self::isAvifHead($head)) {
            return ['state' => 'fake', 'sha' => $sha, 'why' => 'not-avif-bytes'];
        }
        $unproven = '';
        $held = self::receipt((int) $res['id'], (string) $res['file']);
        if ($held !== [] && $held['state'] === 'unlanded' && $held['sha'] !== '' && $sha !== '' && hash_equals($held['sha'], $sha)) {
            return ['state' => 'unproven', 'sha' => $sha, 'why' => 'unlanded', 'blind' => 1];
        }
        $recorded = self::manifestSha((int) $res['id'], $res);
        if ($recorded === '') {
            $unproven = 'no-manifest-sha';
        } elseif ($sha === '' || !hash_equals($recorded, $sha)) {
            return ['state' => 'mismatch', 'sha' => $sha, 'why' => 'sha'];
        }
        $answer = self::head((string) $res['twin_url']);
        $status = (int) $answer['status'];
        $blind = self::blindAnswer($status);
        $blindWhy = '';
        if ($blind) {
            if ($status !== 0 && $status !== 429 && self::siblingAnswers($res)) {
                return ['state' => 'fake', 'sha' => $sha, 'why' => 'head-' . $status . self::rungWhy($answer)];
            }
            $blindWhy = 'head-' . ($status === 0 ? (string) $answer['why'] : $status) . self::rungWhy($answer);
            $unproven = $unproven !== '' ? $unproven : $blindWhy;
        } elseif ($status !== 200) {
            return ['state' => 'fake', 'sha' => $sha, 'why' => 'head-' . $status . self::rungWhy($answer)];
        } elseif ((string) $answer['type'] !== 'image/avif') {
            return ['state' => 'fake', 'sha' => $sha, 'why' => 'head-type'];
        }
        $served = !empty($res['served_bytes']) ? (int) $res['served_bytes'] : (int) $served;
        if ($served > 0 && $bytes > $served) {
            return ['state' => 'larger', 'sha' => $sha, 'why' => 'bytes'];
        }
        if ($blind && $unproven === $blindWhy) {
            $disk = $served > 0 ? self::diskProof($blindWhy) : ['why' => $blindWhy];
            if (isset($disk['pv'])) {
                return ['state' => 'landed', 'sha' => $sha, 'why' => '', 'pv' => $disk['pv']];
            }
            return ['state' => 'unproven', 'sha' => $sha, 'why' => $disk['why'], 'blind' => 1];
        }
        if ($served <= 0 && $unproven === '') {
            $unproven = 'no-served-bytes';
        }
        if ($unproven !== '') {
            return ['state' => 'unproven', 'sha' => $sha, 'why' => $unproven];
        }
        return ['state' => 'landed', 'sha' => $sha, 'why' => ''];
    }

    /** True for a loopback answer that proves nothing about the file: no answer, or a refusal that is the server's own (401, 403, 429, 5xx). */
    private static function blindAnswer($status)
    {
        $status = (int) $status;
        return $status === 0 || $status === 401 || $status === 403 || $status === 429 || $status >= 500;
    }

    /** True when the HEAD of the twin's source sibling answers 200: the server refuses the AVIF path itself. */
    private static function siblingAnswers(array $res)
    {
        $sibling = preg_replace('/\.avif(?=[?#]|$)/i', '.' . (string) $res['ext'], (string) $res['twin_url'], 1);
        return (string) $res['ext'] !== '' && is_string($sibling) && $sibling !== (string) $res['twin_url'] && (int) self::head($sibling)['status'] === 200;
    }

    public static function diskOn()
    {
        return self::landOn() && !self::killed('off_hero_land_disk_prove');
    }

    /** What the plugin already holds about the site's AVIF type: v (the origin MIME verdict), type (a known image/avif answer or our AddType rule), nosniff. */
    private static function siteType()
    {
        $state = function_exists('wpc_origin_avif_mime_state') ? wpc_origin_avif_mime_state() : ['v' => 'unknown', 'nosniff' => ''];
        $text = '';
        $path = defined('ABSPATH') ? ABSPATH . '.htaccess' : '';
        if ($path !== '' && @is_file($path) && (int) @filesize($path) <= 262144) {
            $text = (string) @file_get_contents($path);
        }
        return [
            'v'       => (string) $state['v'],
            'type'    => $state['v'] === 'ok' || ($text !== '' && preg_match('/^\s*AddType\s+image\/avif\s+\.avif\b/mi', $text) === 1),
            'nosniff' => stripos((string) $state['nosniff'], 'nosniff') !== false || ($text !== '' && preg_match('/X-Content-Type-Options\s+"?nosniff/i', $text) === 1),
        ];
    }

    /** The disk proof for a twin whose loopback could not answer: {pv} when it may land, {why} when it may not. */
    private static function diskProof($blindWhy)
    {
        if (!self::diskOn()) {
            return ['why' => (string) $blindWhy];
        }
        $site = self::siteType();
        if ($site['v'] === 'bad') {
            return ['why' => 'mime-bad'];
        }
        if ($site['nosniff'] && !$site['type']) {
            return ['why' => 'disk-nosniff'];
        }
        return ['pv' => $site['type'] ? 'disk+type' : 'disk'];
    }

    /** True while a disk-proven receipt may still be read: the cohort is on, the kill is off, and the origin does not answer AVIF with a wrong type. */
    private static function diskHolds()
    {
        return self::diskOn() && self::siteType()['v'] !== 'bad';
    }

    /** True for the ISO base media header of an AVIF: `ftyp` at byte 4 and the brand avif or avis (major or compatible) in the next 24 bytes. */
    public static function isAvifHead($head)
    {
        $head = (string) $head;
        if (strlen($head) < 12 || substr($head, 4, 4) !== 'ftyp') {
            return false;
        }
        $brands = substr($head, 8, 24);
        return strpos($brands, 'avif') !== false || strpos($brands, 'avis') !== false;
    }

    /**
     * A HEAD to the site's own web server for an address on the site, through the loopback helper (the order of hosts the plugin's
     * other loopbacks use). No redirect is followed. Answers {status, type, why}: status 0 when no answer could be had.
     */
    public static function head($url)
    {
        $parts = function_exists('wp_parse_url') ? wp_parse_url((string) $url) : parse_url((string) $url);
        if (!is_array($parts) || empty($parts['host']) || empty($parts['path'])) {
            return ['status' => 0, 'type' => '', 'why' => 'bad-url'];
        }
        $host = (string) $parts['host'];
        $path = (string) $parts['path'] . ((isset($parts['query']) && $parts['query'] !== '') ? '?' . $parts['query'] : '');
        if (preg_match('/[^A-Za-z0-9.\-\[\]]/', $host) || preg_match('/[\s"\'\x00-\x1f]/', $path)) {
            return ['status' => 0, 'type' => '', 'why' => 'bad-url'];
        }
        if (!class_exists('wps_ic_ajax') || !method_exists('wps_ic_ajax', 'wpc_loopback_open_socket')) {
            return ['status' => 0, 'type' => '', 'why' => 'no-helper'];
        }
        $https = isset($parts['scheme']) && strtolower((string) $parts['scheme']) === 'https';
        $port = !empty($parts['port']) ? (int) $parts['port'] : ($https ? 443 : 80);
        $rungs = [];
        $socket = wps_ic_ajax::wpc_loopback_open_socket($host, $port, $https, 0.5, $rungs);
        $rung = $rungs === [] ? '' : self::rungTag((string) array_slice(array_keys($rungs), -1)[0], $host);
        if (!$socket) {
            return ['status' => 0, 'type' => '', 'why' => 'no-socket', 'rung' => $rung];
        }
        @stream_set_timeout($socket, 3);
        $request = 'HEAD ' . $path . " HTTP/1.1\r\nHost: " . $host . (!empty($parts['port']) ? ':' . (int) $parts['port'] : '')
            . "\r\nAccept: image/avif,image/webp,*/*\r\nUser-Agent: WPCHeroLand/1.0\r\nConnection: close\r\n\r\n";
        @fwrite($socket, $request);
        $raw = '';
        $deadline = microtime(true) + 3.0;
        while (strlen($raw) < 8192 && strpos($raw, "\r\n\r\n") === false && microtime(true) < $deadline && !feof($socket)) {
            $chunk = @fread($socket, 2048);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $raw .= $chunk;
        }
        @fclose($socket);
        $status = preg_match('#^HTTP/\S+\s+(\d{3})#', $raw, $statusMatch) ? (int) $statusMatch[1] : 0;
        $type = preg_match('/^content-type:[ \t]*([^;\r\n]+)/im', $raw, $typeMatch) ? strtolower(trim($typeMatch[1])) : '';
        return ['status' => $status, 'type' => $type, 'why' => $status === 0 ? 'no-answer' : '', 'rung' => $rung];
    }

    /** The loopback rung a HEAD went to, in the few characters a why can spare: 127, lh, host or alt. */
    private static function rungTag($chost, $host)
    {
        return $chost === '127.0.0.1' ? '127' : ($chost === 'localhost' ? 'lh' : ($chost === (string) $host ? 'host' : 'alt'));
    }

    /** "@rung" for the why of a HEAD that failed, '' when the answer names none. */
    private static function rungWhy(array $answer)
    {
        return !empty($answer['rung']) ? '@' . $answer['rung'] : '';
    }

    /** The sha256 the manifest announced for the file: ic_local_variants[key].bytes_sha256 of the entry whose url is the twin's address. '' when none is recorded. */
    private static function manifestSha($id, array $res)
    {
        wp_cache_delete((int) $id, 'post_meta');
        $set = get_post_meta((int) $id, 'ic_local_variants', true);
        if (!is_array($set)) {
            return '';
        }
        $tail = ($res['dir'] !== '' ? '/' . $res['dir'] : '') . '/' . $res['file'];
        foreach ($set as $entry) {
            if (!is_array($entry) || empty($entry['bytes_sha256']) || empty($entry['url'])) {
                continue;
            }
            $path = rawurldecode((string) parse_url((string) $entry['url'], PHP_URL_PATH));
            if ($path !== '' && substr($path, -strlen($tail)) === $tail) {
                return strtolower(trim((string) $entry['bytes_sha256']));
            }
        }
        return '';
    }

    /** True while the receipt's file is on disk and is still the file that was proven. */
    private static function stillLanded(array $res, array $rec)
    {
        $sha = self::fileSha((string) $res['twin_abs']);
        if ($sha === '' || $rec['sha'] === '' || !hash_equals((string) $rec['sha'], $sha)) {
            return false;
        }
        return strpos((string) ($rec['pv'] ?? ''), 'disk') !== 0 || self::diskHolds();
    }

    private static function fileSha($path)
    {
        $path = (string) $path;
        if (!@is_file($path)) {
            return '';
        }
        $memo = $path . '|' . (int) @filemtime($path) . '|' . (int) @filesize($path);
        if (!isset(self::$shaMemo[$memo])) {
            if (count(self::$shaMemo) > 32) {
                self::$shaMemo = [];
            }
            self::$shaMemo[$memo] = (string) @hash_file('sha256', $path);
        }
        return self::$shaMemo[$memo];
    }

    const FOREIGN_OPTION = 'wpc_hero_foreign';
    const FOREIGN_SWEEP_OPTION = 'wpc_hero_foreign_sweep';
    const FOREIGN_WIDTHS = [320, 480, 640, 800, 960, 1080, 1280, 1440, 1640, 1920, 2560, 3200, 4096];
    const FOREIGN_DIR = 'wpc-hero-ext';
    const FOREIGN_MAX_BYTES = 2097152;
    const FOREIGN_TIMEOUT = 8;
    const FOREIGN_MAX_TRIES = 6;
    const FOREIGN_MAX_KEYS = 8;
    const FOREIGN_REVALIDATE = 86400;

    public static function foreignOn()
    {
        return self::sameOriginOn() && function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('hero_foreign_copy') === 1
            && !self::killed('off_hero_foreign_copy') && apply_filters('wpc_hero_foreign_copy', true) !== false;
    }

    private static function foreignUrl($address)
    {
        $address = html_entity_decode(trim((string) $address), ENT_QUOTES);
        if ($address === '' || strlen($address) > 500 || preg_match('/[\s"\'<>\\\\\x00-\x1f]/', $address) || stripos($address, 'https://') !== 0 || strpos($address, '/u:http') !== false) {
            return '';
        }
        $parts = parse_url($address);
        if (!is_array($parts) || empty($parts['host']) || empty($parts['path']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || (isset($parts['port']) && (int) $parts['port'] !== 443)) {
            return '';
        }
        $host = strtolower((string) $parts['host']);
        if (!preg_match('/^(?=.{4,253}$)[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/', $host) || preg_match('/^[0-9.]+$/', $host)) {
            return '';
        }
        if (wps_ic_atf_observation::ownHost($host)) {
            return '';
        }
        $zone = function_exists('wpc_cdn_host') ? strtolower((string) wpc_cdn_host()) : '';
        if ($zone !== '' && $host === $zone) {
            return '';
        }
        if (!preg_match('/\.(?:jpe?g|png|webp)$/i', rawurldecode((string) $parts['path']))) {
            return '';
        }
        return $address;
    }

    private static function foreignWidth($need)
    {
        $need = (int) $need;
        foreach (self::FOREIGN_WIDTHS as $width) {
            if ($width >= $need) {
                return $width;
            }
        }
        return 4096;
    }

    private static function foreignRowNeed(array $row, $device, $scalar)
    {
        $raw = $row['need_px'] ?? null;
        $value = is_array($raw) ? ($raw[$device] ?? null) : ($scalar ? $raw : null);
        return ((is_int($value) || (is_string($value) && ctype_digit($value))) && (int) $value >= 64 && (int) $value <= 4096) ? (int) $value : 0;
    }

    private static function foreignCollect(array &$foreign, array $row, array $addresses, $device, $need)
    {
        $url = '';
        foreach ($addresses as $address) {
            $url = self::foreignUrl($address);
            if ($url !== '') {
                break;
            }
        }
        if ($url === '') {
            return;
        }
        $sha = sha1($url);
        if (!isset($foreign[$sha])) {
            $foreign[$sha] = ['url' => $url, 'host' => strtolower((string) parse_url($url, PHP_URL_HOST)), 'devices' => [], 'served' => 0, 'need' => 0];
        }
        $foreign[$sha]['devices'][$device] = true;
        $fetched = (isset($row['fetched_url']) && is_string($row['fetched_url'])) ? self::foreignUrl($row['fetched_url']) : '';
        if (isset($row['fetched_bytes']) && is_numeric($row['fetched_bytes']) && (int) $row['fetched_bytes'] > 0 && ($fetched === '' || $fetched === $url)) {
            $bytes = (int) $row['fetched_bytes'];
            $foreign[$sha]['served'] = $foreign[$sha]['served'] > 0 ? min($foreign[$sha]['served'], $bytes) : $bytes;
        }
        $px = $device === 'mobile' && $need > 0 ? (int) $need : self::foreignRowNeed($row, 'mobile', $device === 'mobile');
        $foreign[$sha]['need'] = max($foreign[$sha]['need'], $px);
    }

    private static function foreignSupplement(array &$foreign, array $document)
    {
        $rows = isset($document['oversized_images']['mobile']) && is_array($document['oversized_images']['mobile']) ? $document['oversized_images']['mobile'] : [];
        foreach ($rows as $row) {
            if (!is_array($row) || ($row['role'] ?? '') !== 'hero') {
                continue;
            }
            foreach (wps_ic_atf_observation::heroAddresses($row) as $address) {
                $url = self::foreignUrl($address);
                if ($url === '' || !isset($foreign[sha1($url)])) {
                    continue;
                }
                $sha = sha1($url);
                if (isset($row['fetched_bytes']) && is_numeric($row['fetched_bytes']) && (int) $row['fetched_bytes'] > 0) {
                    $bytes = (int) $row['fetched_bytes'];
                    $foreign[$sha]['served'] = $foreign[$sha]['served'] > 0 ? min($foreign[$sha]['served'], $bytes) : $bytes;
                }
                $foreign[$sha]['need'] = max($foreign[$sha]['need'], self::foreignRowNeed($row, 'mobile', true));
                break;
            }
        }
    }

    private static function foreignMap()
    {
        $map = function_exists('get_option') ? get_option(self::FOREIGN_OPTION, []) : [];
        return is_array($map) ? $map : [];
    }

    private static function foreignSave(array $map)
    {
        if (count($map) > 200) {
            $map = array_slice($map, -200, null, true);
        }
        update_option(self::FOREIGN_OPTION, $map, false);
    }

    private static function foreignRec($row)
    {
        $row = is_array($row) ? $row : [];
        return [
            'url'     => isset($row['url']) ? (string) $row['url'] : '',
            'host'    => isset($row['host']) ? (string) $row['host'] : '',
            'w'       => isset($row['w']) ? (int) $row['w'] : 0,
            'file'    => isset($row['file']) ? (string) $row['file'] : '',
            'sha'     => isset($row['sha']) ? (string) $row['sha'] : '',
            'size'    => isset($row['size']) ? (int) $row['size'] : 0,
            'served'  => isset($row['served']) ? (int) $row['served'] : 0,
            'state'   => isset($row['state']) ? (string) $row['state'] : 'pending',
            'why'     => isset($row['why']) ? (string) $row['why'] : '',
            'at'      => isset($row['at']) ? (int) $row['at'] : 0,
            'etag'    => isset($row['etag']) ? (string) $row['etag'] : '',
            'lm'      => isset($row['lm']) ? (string) $row['lm'] : '',
            'keys'    => (isset($row['keys']) && is_array($row['keys'])) ? array_slice(array_values(array_map('strval', $row['keys'])), 0, self::FOREIGN_MAX_KEYS) : [],
            'n'       => isset($row['n']) ? (int) $row['n'] : 0,
            'next'    => isset($row['next']) ? (int) $row['next'] : 0,
            'gave_up' => isset($row['gave_up']) ? (int) $row['gave_up'] : 0,
            'old'     => isset($row['old']) ? (string) $row['old'] : '',
            'osha'    => isset($row['osha']) ? (string) $row['osha'] : '',
            'u'       => isset($row['u']) ? (int) $row['u'] : 0,
            'pv'      => isset($row['pv']) ? (string) $row['pv'] : '',
        ];
    }

    private static function foreignName($sha, $width)
    {
        return (string) $sha . '-' . (int) $width . '.avif';
    }

    private static function foreignDirs()
    {
        $upload = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        if (!is_array($upload) || empty($upload['basedir']) || empty($upload['baseurl']) || !empty($upload['error'])) {
            return [];
        }
        return ['dir' => rtrim((string) $upload['basedir'], '/') . '/' . self::FOREIGN_DIR . '/', 'url' => rtrim((string) $upload['baseurl'], '/') . '/' . self::FOREIGN_DIR . '/'];
    }

    private static function foreignFileOk($file)
    {
        return (bool) preg_match('/^[0-9a-f]{40}-\d{2,4}\.avif$/', (string) $file);
    }

    private static function foreignAbs(array $rec)
    {
        $dirs = self::foreignDirs();
        return ($dirs === [] || !self::foreignFileOk($rec['file'])) ? '' : $dirs['dir'] . $rec['file'];
    }

    private static function foreignCopyUrl(array $rec)
    {
        $dirs = self::foreignDirs();
        return ($dirs === [] || !self::foreignFileOk($rec['file'])) ? '' : $dirs['url'] . $rec['file'];
    }

    private static function foreignPublicIp($ip)
    {
        $ip = (string) $ip;
        if (!filter_var($ip, FILTER_VALIDATE_IP) || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (strpos($ip, ':') === false) {
            $long = ip2long($ip);
            if ($long === false) {
                return false;
            }
            foreach ([['0.0.0.0', 8], ['127.0.0.0', 8], ['100.64.0.0', 10], ['169.254.0.0', 16], ['192.0.0.0', 24], ['192.0.2.0', 24], ['198.18.0.0', 15], ['198.51.100.0', 24], ['203.0.113.0', 24], ['224.0.0.0', 4], ['240.0.0.0', 4]] as $net) {
                $mask = -1 << (32 - $net[1]);
                if (($long & $mask) === (ip2long($net[0]) & $mask)) {
                    return false;
                }
            }
            return true;
        }
        $packed = @inet_pton($ip);
        if (!is_string($packed) || strlen($packed) !== 16) {
            return false;
        }
        $hex = bin2hex($packed);
        if ($packed === str_repeat("\0", 16) || $packed === str_repeat("\0", 15) . "\1" || (ord($packed[0]) & 0xfe) === 0xfc || ord($packed[0]) === 0xff
            || (ord($packed[0]) === 0xfe && (ord($packed[1]) & 0x80) === 0x80) || strpos($hex, '20010db8') === 0 || strpos($hex, '20010000') === 0
            || strpos($hex, '0100000000000000') === 0 || strpos($hex, '0064ff9b0001') === 0 || strpos($hex, '2001001') === 0 || strpos($hex, '2001002') === 0) {
            return false;
        }
        if (strpos($hex, '00000000000000000000ffff') === 0 || strpos($hex, '000000000000000000000000') === 0 || strpos($hex, '0064ff9b0000000000000000') === 0) {
            return self::foreignPublicIp(inet_ntop(substr($packed, 12, 4)));
        }
        if (strpos($hex, '2002') === 0) {
            return self::foreignPublicIp(inet_ntop(substr($packed, 2, 4)));
        }
        return true;
    }

    private static function foreignAdmit($url, $host)
    {
        $url = self::foreignUrl($url);
        if ($url === '') {
            return 'bad-url';
        }
        $host = strtolower((string) $host);
        if ($host === '' || strtolower((string) parse_url($url, PHP_URL_HOST)) !== $host) {
            return 'host-mismatch';
        }
        $ips = apply_filters('wpc_hero_foreign_resolve', null, $host);
        if (!is_array($ips)) {
            $ips = [];
            $records = function_exists('dns_get_record') ? @dns_get_record($host, DNS_A + DNS_AAAA) : false;
            foreach (is_array($records) ? $records : [] as $record) {
                if (!empty($record['ip'])) {
                    $ips[] = $record['ip'];
                } elseif (!empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }
        if ($ips === []) {
            return 'no-dns';
        }
        foreach ($ips as $ip) {
            if (!self::foreignPublicIp($ip)) {
                return 'private-ip';
            }
        }
        return '';
    }

    private static function foreignSource($url, $width, array $known = [])
    {
        $zone = function_exists('wpc_cdn_host') ? trim((string) wpc_cdn_host()) : '';
        if ($zone === '') {
            return ['ok' => false, 'why' => 'no-zone'];
        }
        if (function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed()) {
            return ['ok' => false, 'why' => 'zone-suppressed'];
        }
        $headers = ['Accept' => 'image/avif'];
        if (!empty($known['etag'])) {
            $headers['If-None-Match'] = (string) $known['etag'];
        } elseif (!empty($known['lm'])) {
            $headers['If-Modified-Since'] = (string) $known['lm'];
        }
        $response = wp_remote_get('https://' . $zone . '/q:i/r:0/wp:2/w:' . (int) $width . '/u:' . $url, [
            'timeout'             => self::FOREIGN_TIMEOUT,
            'redirection'         => 0,
            'limit_response_size' => self::FOREIGN_MAX_BYTES + 1,
            'user-agent'          => 'WPCHeroLand/1.0',
            'headers'             => $headers,
        ]);
        if (is_wp_error($response)) {
            return ['ok' => false, 'why' => 'transport'];
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        $header = static function ($name) use ($response) {
            $value = wp_remote_retrieve_header($response, $name);
            return is_array($value) ? implode(',', array_map('strval', $value)) : (string) $value;
        };
        if ($code === 304 && ($known !== [])) {
            return ['ok' => true, 'why' => '', 'unchanged' => true, 'body' => '', 'etag' => (string) ($known['etag'] ?? ''), 'lm' => (string) ($known['lm'] ?? '')];
        }
        if ($code !== 200) {
            return ['ok' => false, 'why' => 'status-' . $code];
        }
        if (stripos($header('cache-control'), 'no-store') !== false) {
            return ['ok' => false, 'why' => 'no-store'];
        }
        $type = strtolower(trim(strtok($header('content-type'), ';')));
        if ($type !== 'image/avif') {
            return ['ok' => false, 'why' => 'type'];
        }
        $length = $header('content-length');
        $body = (string) wp_remote_retrieve_body($response);
        if (($length !== '' && (int) $length > self::FOREIGN_MAX_BYTES) || strlen($body) > self::FOREIGN_MAX_BYTES) {
            return ['ok' => false, 'why' => 'oversize'];
        }
        if ($body === '') {
            return ['ok' => false, 'why' => 'empty'];
        }
        if (!self::isAvifHead(substr($body, 0, 32))) {
            return ['ok' => false, 'why' => 'not-avif-bytes'];
        }
        return ['ok' => true, 'why' => '', 'unchanged' => false, 'body' => $body, 'etag' => $header('etag'), 'lm' => $header('last-modified')];
    }

    private static function foreignProve(array $rec, $sentSha)
    {
        $file = self::foreignAbs($rec);
        clearstatcache(true, $file);
        $bytes = ($file !== '' && @is_file($file)) ? (int) @filesize($file) : 0;
        if ($bytes <= 0) {
            return ['state' => 'missing', 'sha' => '', 'why' => 'no-file'];
        }
        $head = '';
        $handle = @fopen($file, 'rb');
        if ($handle) {
            $head = (string) fread($handle, 32);
            fclose($handle);
        }
        $sha = (string) @hash_file('sha256', $file);
        if (!self::isAvifHead($head)) {
            return ['state' => 'fake', 'sha' => $sha, 'why' => 'not-avif-bytes'];
        }
        if ($sha === '' || !hash_equals((string) $sentSha, $sha)) {
            return ['state' => 'mismatch', 'sha' => $sha, 'why' => 'sha'];
        }
        $answer = self::head(self::foreignCopyUrl($rec));
        if (self::blindAnswer((int) $answer['status'])) {
            $blindWhy = 'head-' . ((int) $answer['status'] === 0 ? (string) $answer['why'] : (int) $answer['status']);
            if ($rec['served'] > 0 && $bytes > $rec['served']) {
                return ['state' => 'larger', 'sha' => $sha, 'why' => 'bytes'];
            }
            $disk = $rec['served'] > 0 ? self::diskProof($blindWhy) : ['why' => $blindWhy];
            return isset($disk['pv']) ? ['state' => 'landed', 'sha' => $sha, 'why' => '', 'pv' => $disk['pv']] : ['state' => 'unproven', 'sha' => $sha, 'why' => $disk['why'], 'blind' => 1];
        }
        if ((int) $answer['status'] !== 200) {
            return ['state' => 'fake', 'sha' => $sha, 'why' => 'head-' . (int) $answer['status']];
        }
        if ((string) $answer['type'] !== 'image/avif') {
            return ['state' => 'fake', 'sha' => $sha, 'why' => 'head-type'];
        }
        if ($rec['served'] <= 0) {
            return ['state' => 'unproven', 'sha' => $sha, 'why' => 'no-served-bytes'];
        }
        if ($bytes > $rec['served']) {
            return ['state' => 'larger', 'sha' => $sha, 'why' => 'bytes'];
        }
        return ['state' => 'landed', 'sha' => $sha, 'why' => ''];
    }

    private static function foreignSchedule($sha, $seconds)
    {
        $args = [0, 'foreign:' . $sha, 'retry'];
        if (!function_exists('wp_schedule_single_event') || (function_exists('wp_next_scheduled') && wp_next_scheduled(self::TICK_EVENT, $args))) {
            return false;
        }
        return (bool) wp_schedule_single_event(time() + max(1, (int) $seconds), self::TICK_EVENT, $args);
    }

    private static function foreignSurface(array $rec)
    {
        if ($rec['state'] !== 'landed' || !function_exists('wpc_land_purge_coalesced') || !function_exists('get_transient')) {
            return 0;
        }
        $purged = 0;
        foreach ($rec['keys'] as $key) {
            $held = 'wpc_hero_foreign_applied_' . md5($key . '|' . $rec['file'] . ':' . $rec['sha']);
            if (get_transient($held)) {
                continue;
            }
            set_transient($held, 1, 7 * DAY_IN_SECONDS);
            self::purgeWarm($key, 'mobile');
            self::log('hero-land-surface', $key, ['n' => 1, 'foreign' => 1]);
            $purged++;
        }
        return $purged;
    }

    private static function foreignLand($sha)
    {
        $map = self::foreignMap();
        if (!isset($map[$sha])) {
            return 'none';
        }
        $rec = self::foreignRec($map[$sha]);
        $now = time();
        $was = $rec;
        $fail = static function ($state, $why, $blind = false) use (&$map, $sha, &$rec, $was, $now) {
            $kept = $was['state'] === 'landed' && $was['sha'] !== '';
            if (!$kept) {
                $rec['state'] = $state;
            }
            $rec['why'] = (string) $why;
            if ($blind) {
                $rec['u'] = $was['u'] + 1;
                $rec['next'] = $now + self::delayAfter($rec['u']);
            } else {
                $rec['n'] = $was['n'] + 1;
                $rec['next'] = $now + self::delayAfter($rec['n']);
                if ($rec['n'] >= self::FOREIGN_MAX_TRIES) {
                    $rec['gave_up'] = $now;
                    $rec['next'] = $now + self::GIVE_UP_HOLD;
                }
            }
            $map[$sha] = $rec;
            self::foreignSave($map);
            self::foreignSchedule($sha, max(1, $rec['next'] - $now));
            self::log('hero-land-foreign', $sha, ['state' => $kept ? 'landed' : $state, 'why' => (string) $why]);
            return $kept ? 'landed' : $state;
        };
        $refusal = self::foreignAdmit($rec['url'], $rec['host']);
        if ($refusal !== '') {
            return $fail('refused', $refusal);
        }
        if (!self::foreignFileOk($rec['file']) || self::foreignDirs() === []) {
            return $fail('refused', 'bad-file');
        }
        $abs = self::foreignAbs($rec);
        $have = $was['state'] === 'landed' && $was['sha'] !== '' && @is_file($abs) && self::fileSha($abs) === $was['sha'];
        $source = self::foreignSource($rec['url'], $rec['w'], $have ? ['etag' => $rec['etag'], 'lm' => $rec['lm']] : []);
        if (empty($source['ok'])) {
            return $fail(in_array($source['why'], ['transport', 'zone-suppressed', 'no-zone'], true) || strpos((string) $source['why'], 'status-5') === 0 ? 'pending' : 'refused', $source['why']);
        }
        if (!empty($source['unchanged']) && $have) {
            $rec['at'] = $now;
            $rec['next'] = $now + self::FOREIGN_REVALIDATE;
            $rec['why'] = '';
            $rec['n'] = 0;
            $rec['gave_up'] = 0;
            $map[$sha] = $rec;
            self::foreignSave($map);
            self::foreignSchedule($sha, self::FOREIGN_REVALIDATE);
            return 'landed';
        }
        $body = (string) $source['body'];
        $sent = hash('sha256', $body);
        $dirs = self::foreignDirs();
        if (!@is_dir($dirs['dir']) && !(function_exists('wp_mkdir_p') ? wp_mkdir_p($dirs['dir']) : @mkdir($dirs['dir'], 0755, true))) {
            return $fail('pending', 'no-dir');
        }
        $part = $abs . '.part';
        $prev = $abs . '.prev';
        $had = @is_file($abs);
        if (@file_put_contents($part, $body) === false || ($had && !@copy($abs, $prev))) {
            @unlink($part);
            @unlink($prev);
            return $fail('pending', 'write');
        }
        if (!@rename($part, $abs)) {
            @unlink($part);
            @unlink($prev);
            return $fail('pending', 'write');
        }
        $verdict = self::foreignProve($rec, $sent);
        if ($verdict['state'] !== 'landed') {
            if ($had) {
                @rename($prev, $abs);
            } else {
                @unlink($abs);
            }
            return $fail($verdict['state'], $verdict['why'], !empty($verdict['blind']));
        }
        @unlink($prev);
        $changed = $was['sha'] !== $verdict['sha'];
        $rec['old'] = '';
        $rec['osha'] = '';
        $rec['state'] = 'landed';
        $rec['pv'] = (string) ($verdict['pv'] ?? '');
        $rec['u'] = 0;
        $rec['sha'] = (string) $verdict['sha'];
        $rec['size'] = strlen($body);
        $rec['why'] = '';
        $rec['at'] = $now;
        $rec['etag'] = (string) $source['etag'];
        $rec['lm'] = (string) $source['lm'];
        $rec['n'] = 0;
        $rec['gave_up'] = 0;
        $rec['next'] = $now + self::FOREIGN_REVALIDATE;
        $map[$sha] = $rec;
        self::foreignSave($map);
        self::foreignSchedule($sha, self::FOREIGN_REVALIDATE);
        self::log('hero-land-foreign', $sha, ['state' => 'landed', 'size' => $rec['size'], 'changed' => $changed ? 1 : 0]);
        self::foreignSurface($rec);
        return 'landed';
    }

    private static function foreignTick($sha)
    {
        $sha = (string) $sha;
        if (!self::foreignOn() || !preg_match('/^[0-9a-f]{40}$/', $sha)) {
            return false;
        }
        $map = self::foreignMap();
        if (!isset($map[$sha])) {
            return false;
        }
        $rec = self::foreignRec($map[$sha]);
        if ($rec['gave_up'] > 0 && (time() - $rec['gave_up']) < self::GIVE_UP_HOLD) {
            return false;
        }
        if ($rec['next'] > time() + 5) {
            return false;
        }
        self::foreignLand($sha);
        self::foreignSweep();
        return true;
    }

    private static function foreignLegRead(array $document)
    {
        if (class_exists('wps_ic_atf_observation') && (wps_ic_atf_observation::heroRecordWhy($document) !== '' || wps_ic_atf_observation::documentHolds($document, 'mobile'))) {
            return false;
        }
        $leg = (isset($document['leg_status']['mobile']) && is_array($document['leg_status']['mobile'])) ? $document['leg_status']['mobile'] : [];
        return !(array_key_exists('measured', $leg) && empty($leg['measured']));
    }

    private static function foreignScan($key, array $foreign, $legRead = true)
    {
        if (!self::foreignOn()) {
            return 0;
        }
        $map = self::foreignMap();
        $queued = 0;
        $dirty = false;
        foreach ($map as $held => $row) {
            $row = self::foreignRec($row);
            if (!$legRead || isset($foreign[$held]) || !in_array((string) $key, $row['keys'], true)) {
                continue;
            }
            $row['keys'] = array_values(array_diff($row['keys'], [(string) $key]));
            $dirty = true;
            if ($row['keys'] === []) {
                unset($map[$held]);
                self::log('hero-land-foreign-drop', $key, ['n' => 1]);
            } else {
                $map[$held] = array_merge((array) $map[$held], ['keys' => $row['keys']]);
            }
        }
        foreach ($foreign as $sha => $cand) {
            if (empty($cand['devices']['mobile']) || (int) $cand['need'] <= 0) {
                continue;
            }
            $width = self::foreignWidth($cand['need']);
            $rec = isset($map[$sha]) ? self::foreignRec($map[$sha]) : self::foreignRec(['url' => $cand['url'], 'host' => $cand['host'], 'w' => $width, 'file' => self::foreignName($sha, $width)]);
            if ($rec['url'] !== $cand['url']) {
                continue;
            }
            if ($rec['w'] < $width && (int) $cand['need'] * 8 > $rec['w'] * 9) {
                if ($rec['state'] === 'landed' && $rec['sha'] !== '') {
                    $rec['old'] = $rec['file'];
                    $rec['osha'] = $rec['sha'];
                }
                $rec['w'] = $width;
                $rec['file'] = self::foreignName($sha, $width);
                $rec['state'] = 'pending';
                $rec['sha'] = '';
                $rec['next'] = 0;
                $rec['n'] = 0;
                $rec['gave_up'] = 0;
            }
            if ($cand['served'] > 0 && ($rec['served'] <= 0 || $cand['served'] < $rec['served'])) {
                $rec['served'] = (int) $cand['served'];
            }
            if (!in_array((string) $key, $rec['keys'], true)) {
                $rec['keys'][] = (string) $key;
                $rec['keys'] = array_slice($rec['keys'], -self::FOREIGN_MAX_KEYS);
            }
            if ($rec['gave_up'] > 0 && (time() - $rec['gave_up']) >= self::GIVE_UP_HOLD) {
                $rec['gave_up'] = 0;
                $rec['n'] = 0;
                $rec['next'] = 0;
            }
            unset($map[$sha]);
            $map[$sha] = $rec;
            $dirty = true;
            if ($rec['state'] === 'landed') {
                self::foreignSurface($rec);
            }
            if ($rec['gave_up'] === 0 && $rec['next'] <= time() + 5 && self::foreignSchedule($sha, self::SCAN_DELAY)) {
                $queued++;
            }
        }
        if ($dirty) {
            self::foreignSave($map);
        }
        self::log('hero-land-foreign-scan', $key, ['n' => $queued]);
        return $queued;
    }

    private static function foreignRows(array $foreign, $document)
    {
        $rows = [];
        if ($foreign === []) {
            return $rows;
        }
        $map = self::foreignMap();
        foreach ($foreign as $sha => $cand) {
            if (empty($cand['devices']['mobile']) || (int) $cand['need'] <= 0 || !isset($map[$sha])) {
                continue;
            }
            $rec = self::foreignRec($map[$sha]);
            if ($rec['url'] !== $cand['url']) {
                continue;
            }
            if ($rec['state'] !== 'landed' || $rec['sha'] === '') {
                $rec['file'] = $rec['old'];
                $rec['sha'] = $rec['osha'];
            } elseif (strpos($rec['pv'], 'disk') === 0 && !self::diskHolds()) {
                continue;
            }
            $abs = self::foreignAbs($rec);
            $sum = $abs === '' ? '' : self::fileSha($abs);
            $copy = self::foreignCopyUrl($rec);
            $name = rawurldecode((string) pathinfo((string) parse_url($rec['url'], PHP_URL_PATH), PATHINFO_FILENAME));
            if ($sum === '' || $rec['sha'] === '' || !hash_equals($rec['sha'], $sum) || $copy === '' || $name === '') {
                continue;
            }
            $have = preg_match('/-(\d{2,4})\.avif$/', $rec['file'], $span) ? (int) $span[1] : 0;
            if ($have <= 0 || (int) $cand['need'] * 8 > $have * 9) {
                continue;
            }
            $rows['foreign:' . $sha] = [
                'res'     => ['id' => 0, 'name' => $name, 'file' => $rec['file'], 'dir' => '', 'twin_url' => $copy, 'foreign' => $rec['url']],
                'twin'    => $copy,
                'sha'     => $rec['sha'],
                'scope'   => is_array($document) ? wps_ic_atf_observation::backgroundScopeOf($document, 'mobile') : ['selector' => '', 'url' => '', 'why' => 'no-document'],
                'foreign' => $rec['url'],
                'pv'      => $rec['state'] === 'landed' && $rec['sha'] !== '' ? $rec['pv'] : '',
            ];
        }
        return $rows;
    }

    private static function foreignKey($address, $query = true)
    {
        $address = trim(str_replace('\\/', '/', html_entity_decode((string) $address, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if (!preg_match('#^(?:https?:)?//([^/?\#\s]+)([^\#\s]*)#i', $address, $parts)) {
            return '';
        }
        $path = $parts[2] === '' ? '/' : $parts[2];
        $path = (string) preg_replace_callback('/%([0-9a-f]{2})/i', static function ($escape) {
            $char = chr((int) hexdec($escape[1]));
            return preg_match('/^[A-Za-z0-9._~-]$/', $char) ? $char : '%' . strtoupper($escape[1]);
        }, $query ? $path : substr($path, 0, strcspn($path, '?')));
        return '//' . preg_replace('/:443$/', '', strtolower($parts[1])) . $path;
    }

    private static function foreignTwin($address, array $rows, $includingTwin)
    {
        $address = trim((string) $address);
        $key = self::foreignKey($address);
        foreach ($rows as $row) {
            if (empty($row['foreign'])) {
                continue;
            }
            if (($key !== '' && $key === self::foreignKey((string) $row['foreign'])) || ($includingTwin && $address === (string) $row['twin'])) {
                return (string) $row['twin'];
            }
        }
        return null;
    }

    private static function foreignLeft($html, array $rows)
    {
        $needles = [];
        $copies = [];
        foreach ($rows as $row) {
            if (!empty($row['foreign'])) {
                $needles[] = strtolower(rawurldecode(self::foreignKey((string) $row['foreign'], false)));
                $copies[] = (string) $row['twin'];
            }
        }
        if ($needles === []) {
            return 0;
        }
        $text = preg_replace('#<!--.*?-->|<(script|template|noscript|textarea)\b[^>]*>.*?</\1\s*>#is', '', (string) $html);
        $text = is_string($text) ? preg_replace_callback('#<picture\b[^>]*>.*?</picture>#is', static function ($block) use ($copies) {
            foreach ($copies as $copy) {
                if (strpos($block[0], $copy) !== false || strpos($block[0], htmlspecialchars($copy, ENT_QUOTES)) !== false) {
                    return '';
                }
            }
            return $block[0];
        }, $text) : '';
        if (!is_string($text)) {
            return count($needles);
        }
        $paints = [];
        preg_match_all('/<(?:img|source|link|video|image|input|object|embed)\b[^>]*>/i', $text, $tags);
        foreach ($tags[0] as $tag) {
            $isLink = stripos($tag, '<link') === 0;
            if (($isLink && !(preg_match('/\brel\s*=\s*(["\']?)preload\1/i', $tag) && preg_match('/\bas\s*=\s*(["\']?)image\1/i', $tag))) || preg_match('/\sloading\s*=\s*(["\']?)lazy\1/i', $tag)) {
                continue;
            }
            $paints[] = (string) preg_replace('/\sdata-wpc-fb\s*=\s*(["\']).*?\1/is', '', $tag);
        }
        preg_match_all('#<style\b[^>]*>.*?</style>#is', $text, $styles);
        preg_match_all('/\sstyle\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', $text, $inline);
        $paints = array_merge($paints, $styles[0], $inline[0]);
        $left = 0;
        foreach ($needles as $needle) {
            foreach ($paints as $paint) {
                $plain = strtolower(rawurldecode(str_replace('\\/', '/', html_entity_decode(html_entity_decode($paint, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
                if ($needle === '' || strpos($plain, $needle) !== false) {
                    $left++;
                    break;
                }
            }
        }
        return $left;
    }

    private static function foreignSweep()
    {
        $dirs = self::foreignDirs();
        $now = time();
        $state = function_exists('get_option') ? get_option(self::FOREIGN_SWEEP_OPTION, []) : [];
        $state = is_array($state) ? $state : [];
        if ($dirs === [] || !@is_dir($dirs['dir']) || (isset($state['next']) && (int) $state['next'] > $now)) {
            return 0;
        }
        $named = [];
        foreach (self::foreignMap() as $row) {
            $rec = self::foreignRec($row);
            $named[$rec['file']] = true;
            $named[$rec['old']] = true;
        }
        $loose = [];
        foreach ((array) @scandir($dirs['dir']) as $name) {
            $name = (string) $name;
            if (preg_match('/^[0-9a-f]{40}-\d{2,4}\.avif\.(?:part|prev)$/', $name)) {
                if ($now - (int) @filemtime($dirs['dir'] . $name) > 3600) {
                    @unlink($dirs['dir'] . $name);
                }
            } elseif (self::foreignFileOk($name) && !isset($named[$name])) {
                $loose[] = $name;
            }
        }
        $survey = ($loose !== [] && function_exists('wpc_stored_copies_survey') && function_exists('wpc_html_copy_life_bound')) ? wpc_stored_copies_survey() : [];
        $blind = empty($survey['complete']) || !empty($survey['any']) || !empty($survey['unrecorded']) || !isset($survey['heroext']) || isset($survey['heroext']['*']);
        $bound = $blind ? 0 : (int) wpc_html_copy_life_bound();
        $marks = isset($state['marks']) && is_array($state['marks']) ? $state['marks'] : [];
        $kept = [];
        $gone = 0;
        foreach ($loose as $name) {
            if ($blind || isset($survey['heroext'][$name]) || count($kept) >= 2000) {
                continue;
            }
            $first = isset($marks[$name]) ? (int) $marks[$name] : 0;
            $first = ($first <= 0 || $first > $now) ? $now : $first;
            if ($now - $first < $bound || $gone >= 200 || !@unlink($dirs['dir'] . $name)) {
                $kept[$name] = $first;
                continue;
            }
            $gone++;
        }
        update_option(self::FOREIGN_SWEEP_OPTION, ['next' => $now + 86400, 'marks' => $kept], false);
        if ($gone > 0) {
            self::log('hero-land-foreign-sweep', '', ['n' => $gone]);
        }
        return $gone;
    }

    public static function foreignForget()
    {
        if (function_exists('delete_option')) {
            delete_option(self::FOREIGN_OPTION);
            delete_option(self::FOREIGN_SWEEP_OPTION);
        }
        $dirs = self::foreignDirs();
        if ($dirs === [] || !@is_dir($dirs['dir'])) {
            return false;
        }
        foreach ((array) @scandir($dirs['dir']) as $name) {
            if ($name !== '.' && $name !== '..' && preg_match('/^[0-9a-f]{40}-\d{2,4}\.avif(?:\.part|\.prev)?$/', (string) $name)) {
                @unlink($dirs['dir'] . $name);
            }
        }
        @rmdir($dirs['dir']);
        return true;
    }

    // ─── what a page's lcp.json names ────────────────────────────────────────────────────────

    private static function document($key)
    {
        return class_exists('wps_ic_atf_observation') ? wps_ic_atf_observation::heroDocument($key) : null;
    }

    /**
     * The heroes of one decoded lcp.json: for each measured device, the LCP element (lcp_element, then lcp) when it is an image or a
     * background, and the atf_images rows stamped role hero. Each is resolved from the address the service's browser fetched (the
     * rendition the page serves today), then src, url, entry_url. Answers one job per rendition: {device, res, ideal, targets, served,
     * addr, need, needs}. `served` is the smallest fetched_bytes of the devices naming it, `need` the largest need_px of their own devices,
     * `needs` each device's own, `ideal` the ideal-width rendition to ask for (idealFor()) or null, `targets` the renditions whose twins the job
     * is about: the hero's own, the ideal one, and for each device's need the on-disk rung that covers it (coveringRung(); the rung the page names
     * when the preload is the cheapest rung at least as wide as the device needs, which need not be the file the service's browser fetched).
     */
    public static function heroes(array $document, array $devices = ['mobile', 'desktop'], &$skips = null, &$foreign = null)
    {
        $out = [];
        $extraJobs = 0;
        $recordWhy = class_exists('wps_ic_atf_observation') ? wps_ic_atf_observation::heroRecordWhy($document) : '';
        if ($recordWhy !== '') {
            if (is_array($skips)) {
                $skips[] = ['why' => $recordWhy];
            }
            return $out;
        }
        // Two passes over the devices. The first is the hero's own, exactly as without the cohort; with the cohort on a second pass over the same
        // devices adds the first-screen rows that are not heroes, after every hero job of every device, so an extra row can never change the
        // device, the job or the verdict of a hero or LCP row.
        $passes = [];
        foreach ($devices as $device) {
            $passes[] = [$device, false];
        }
        if (self::atfOn()) {
            foreach ($devices as $device) {
                $passes[] = [$device, true];
            }
        }
        foreach ($passes as $pass) {
            $device = $pass[0];
            $extraPass = $pass[1];
            if (class_exists('wps_ic_atf_observation') && wps_ic_atf_observation::documentHolds($document, $device)) {
                continue;
            }
            $leg = (isset($document['leg_status'][$device]) && is_array($document['leg_status'][$device])) ? $document['leg_status'][$device] : [];
            if (array_key_exists('measured', $leg) && empty($leg['measured'])) {
                continue;
            }
            $need = class_exists('wps_ic_atf_observation') ? (int) wps_ic_atf_observation::needPxOf($document, $device, true) : 0;
            $rows = [];
            if (!$extraPass) {
                foreach (['lcp_element', 'lcp'] as $field) {
                    if (isset($document[$field][$device]) && is_array($document[$field][$device])) {
                        $rows[] = $document[$field][$device];
                        break;
                    }
                }
            }
            $lcpRows = count($rows);
            if (isset($document['atf_images'][$device]) && is_array($document['atf_images'][$device])) {
                foreach ($document['atf_images'][$device] as $row) {
                    $isHero = is_array($row) && isset($row['role']) && $row['role'] === 'hero';
                    if ($isHero && !$extraPass) {
                        $rows[] = $row;
                    } elseif (!$isHero && $extraPass && is_array($row)) {
                        $rows[] = $row;
                    }
                }
            }
            foreach (array_slice($rows, 0, $extraPass ? self::ATF_MAX_ROWS : self::MAX_ROWS) as $rowAt => $row) {
                if ($extraPass && $extraJobs >= self::ATF_PAGE_CAP) {
                    break;
                }
                $type = isset($row['type']) && is_string($row['type']) ? strtolower($row['type']) : '';
                if ($type === 'video' || $type === 'text' || $type === 'none') {
                    continue;
                }
                $rowExtra = $extraPass;
                $rowNeed = $rowExtra ? 0 : $need;
                $skip = null;
                $resolved = false;
                $addresses = wps_ic_atf_observation::heroAddresses($row);
                if ($device === 'mobile' && !$extraPass && $rowAt < $lcpRows) {
                    $phoneAddress = wps_ic_atf_observation::phoneServedAddress($row);
                    if ($phoneAddress !== '') {
                        $addresses = ['src' => $phoneAddress] + $addresses;
                    }
                }
                foreach ($addresses as $field => $address) {
                    $res = self::resolve($address, $why, $field);
                    if ($res === []) {
                        if ($skip === null) {
                            $skip = ['why' => $why, 'type' => in_array($type, ['bg', 'bg-img', 'background'], true) ? 'background' : 'img',
                                'device' => $device, 'file' => basename((string) parse_url($address, PHP_URL_PATH))];
                        }
                        continue;
                    }
                    $resolved = true;
                    $served = (in_array($field, ['painted_url', 'fetched_url'], true) && isset($row['fetched_bytes']) && is_numeric($row['fetched_bytes'])) ? max(0, (int) $row['fetched_bytes']) : 0;
                    if ($served === 0 && wps_ic_atf_observation::heroRecordExactOn() && isset($row['fetched_url'], $row['fetched_bytes'])
                        && is_string($row['fetched_url']) && strlen($row['fetched_url']) < 300 && is_numeric($row['fetched_bytes'])) {
                        $fetched = self::resolve($row['fetched_url'], $fetchedWhy, 'fetched_url');
                        if ($fetched !== [] && $fetched['id'] === $res['id'] && $fetched['dir'] === $res['dir'] && $fetched['file'] === $res['file']) {
                            $served = max(0, (int) $row['fetched_bytes']);
                        }
                    }
                    if ($served === 0 && in_array($type, ['bg', 'bg-img', 'background'], true) && !self::killed('off_bg_served_bound')) {
                        $served = self::diskBound($res);
                    }
                    $seen = false;
                    foreach ($out as $at => $known) {
                        if ($known['res']['id'] === $res['id'] && $known['res']['file'] === $res['file']) {
                            $seen = true;
                            if ($rowExtra) {
                                // an extra row touches only an extra job of its own device; a hero's job, and any other device's, are left as they are
                                if (!empty($known['atf']) && $known['device'] === $device && $served > 0 && ($known['served'] <= 0 || $served < $known['served'])) {
                                    $out[$at]['served'] = $served;
                                }
                                continue;
                            }
                            if ($served > 0 && ($known['served'] <= 0 || $served < $known['served'])) {
                                $out[$at]['served'] = $served;
                            }
                            $out[$at]['need'] = max($known['need'], $rowNeed);
                            if ($rowNeed > 0 && !in_array($rowNeed, $known['needs'], true)) {
                                $out[$at]['needs'][] = $rowNeed;
                            }
                            if (self::needPxOn() && $rowAt < $lcpRows) {
                                $out[$at]['lcp'] = true;
                            }
                        }
                    }
                    if (!$seen) {
                        $out[] = ['device' => $device, 'res' => $res, 'served' => $served, 'addr' => $address, 'need' => $rowNeed, 'needs' => $rowNeed > 0 ? [$rowNeed] : []] + ($rowExtra ? ['atf' => true] : []);
                        $extraJobs += $rowExtra ? 1 : 0;
                        if (self::needPxOn()) {
                            $out[count($out) - 1]['lcp'] = $rowAt < $lcpRows;
                        }
                    }
                    break;
                }
                if (!$resolved && !$extraPass && is_array($foreign) && !in_array($type, ['bg', 'bg-img', 'background'], true)) {
                    self::foreignCollect($foreign, $row, $addresses, $device, $rowNeed);
                }
                if (!$resolved && $skip !== null && is_array($skips)) {
                    $skips[] = $skip;
                } elseif (!$resolved && $skip === null && is_array($skips) && wps_ic_atf_observation::heroRecordExactOn()
                    && isset($row['fetched_url']) && is_string($row['fetched_url']) && strlen($row['fetched_url']) >= 300) {
                    $skips[] = ['why' => 'truncated-url', 'type' => in_array($type, ['bg', 'bg-img', 'background'], true) ? 'background' : 'img',
                        'device' => $device, 'file' => basename((string) parse_url($row['fetched_url'], PHP_URL_PATH))];
                }
            }
            $size = $device === 'mobile' && !$extraPass ? self::phoneSizeRes($document) : [];
            $sizes = $size === [] ? [] : [$size];
            foreach ($device === 'mobile' && !$extraPass ? self::planPhoneRes($document) : [] as $planned) {
                $sizes[] = $planned;
            }
            foreach ($sizes as $size) {
                $present = false;
                foreach ($out as $known) {
                    $present = $present || ($known['device'] === 'mobile' && $known['res']['id'] === $size['id'] && $known['res']['file'] === $size['file']);
                }
                if (!$present) {
                    $out[] = ['device' => 'mobile', 'res' => $size, 'served' => self::killed('off_bg_served_bound') ? 0 : self::diskBound($size), 'addr' => (string) $size['addr'], 'need' => 0, 'needs' => []];
                }
            }
            foreach (!$extraPass ? self::planSwapRes($document, $device) : [] as $swapped) {
                $present = false;
                foreach ($out as $known) {
                    $present = $present || ($known['device'] === $device && $known['res']['id'] === $swapped['id'] && $known['res']['file'] === $swapped['file']);
                }
                if (!$present) {
                    $out[] = ['device' => $device, 'res' => $swapped, 'served' => self::killed('off_bg_served_bound') ? 0 : self::diskBound($swapped), 'addr' => (string) $swapped['addr'], 'need' => 0, 'needs' => [], 'swap' => true];
                }
            }
        }
        if (is_array($foreign) && $foreign !== []) {
            self::foreignSupplement($foreign, $document);
        }
        foreach ($out as $at => $job) {
            $ideal = $job['need'] > 0 ? self::idealFor($job['res'], $job['need']) : null;
            $out[$at]['ideal'] = $ideal;
            $out[$at]['targets'] = self::targetsOf($job['res'], $ideal, $job['needs']);
        }
        return $out;
    }

    /**
     * The ideal-width rendition a hero of $need device pixels is to be given, or null when none is to be asked for. Null when no width is
     * known, when the upload's dimensions are not, and when some rung on disk (a -WxH file beside the upload, in any format) has the
     * upload's aspect (within 2 percent) and is at least $need wide. Otherwise the width is $need rounded up to the next 64 px, and a width
     * that reaches the upload's own is the upload itself (the scaled or unscaled file): the answer is then that rendition's resolve() row
     * (null when it is the hero's own). Below it the answer is a row for the rendition `<stem><wpc_v2_adaptive_variant_suffix(w)>` with
     * `variant`, the per-variant envelope entry (AVIF only, h on the upload's aspect), and `ideal` true.
     */
    public static function idealFor(array $res, $need)
    {
        $need = (int) $need;
        $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata((int) $res['id']) : [];
        $mw = (is_array($meta) && !empty($meta['width'])) ? (int) $meta['width'] : 0;
        $mh = (is_array($meta) && !empty($meta['height'])) ? (int) $meta['height'] : 0;
        if ($need < 64 || $mw < 1 || $mh < 1 || empty($meta['file']) || !function_exists('wpc_v2_adaptive_variant_suffix')) {
            return null;
        }
        $upload = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        if (!is_array($upload) || empty($upload['baseurl']) || empty($upload['basedir']) || !empty($upload['error'])) {
            return null;
        }
        $file = (string) $meta['file'];
        $dir = (strpos($file, '/') !== false) ? substr($file, 0, (int) strrpos($file, '/')) : '';
        $bare = (string) preg_replace('/\.[^.]+$/', '', basename($file));
        $stem = (string) preg_replace('/-scaled$/', '', $bare);
        $folder = rtrim((string) $upload['basedir'], '/') . '/' . ($dir !== '' ? $dir . '/' : '');
        $width = (int) (ceil($need / 64) * 64);
        if ($width >= $mw) {
            if (self::sizeOnDisk($folder, $stem, $mw, $mh, $need, '')) {
                return null;
            }
            $parent = self::resolve(rtrim((string) $upload['baseurl'], '/') . '/' . $file);
            return ($parent === [] || $parent['file'] === $res['file']) ? null : $parent;
        }
        $suffix = wpc_v2_adaptive_variant_suffix($width, $meta);
        if ($suffix === '') {
            return null;
        }
        $height = (int) round($width * $mh / $mw);
        $label = preg_match('/^-(\d+)w$/', $suffix, $nw) ? $nw[1] . 'w' : ltrim($suffix, '-');
        $name = $stem . $suffix;
        if (self::sizeOnDisk($folder, $stem, $mw, $mh, $need, $name)) {
            return null;
        }
        $segments = [];
        foreach (explode('/', ($dir !== '' ? $dir . '/' : '') . $name . '.avif') as $segment) {
            $segments[] = rawurlencode($segment);
        }
        $variant = [
            'sizeLabel'     => $label,
            'maxWidth'      => $width,
            'maxHeight'     => $height,
            'crop'          => false,
            'filenames'     => ['jpeg' => $name . '.jpg', 'webp' => $name . '.webp', 'avif' => $name . '.avif'],
            'originalBytes' => 0,
        ];
        if (apply_filters('wpc_envelope_per_variant_formats', (string) get_option('wpc_envelope_per_variant_formats', '1') === '1')) {
            $variant['formats'] = ['avif'];
        }
        return [
            'id'       => (int) $res['id'],
            'size'     => $label,
            'name'     => $name,
            'dir'      => $dir,
            'ext'      => $res['ext'],
            'file'     => $name . '.avif',
            'twin_abs' => $folder . $name . '.avif',
            'twin_url' => rtrim((string) $upload['baseurl'], '/') . '/' . implode('/', $segments),
            'width'    => $width,
            'parent'   => false,
            'ideal'    => true,
            'variant'  => $variant,
        ];
    }

    /**
     * The rung a hero of $need device pixels may be served from when it is not the rendition $res names: the smallest -WxH file of the attachment on
     * disk (any format) at least $need wide with the aspect of $res (within 2 percent), as its resolve() row, with `served_bytes` the bytes of the file the
     * CDN would deliver for it (the WebP beside it, else the JPEG) and `covering` true. Null when $res already is the smallest rung that covers the need,
     * when no rung does (idealFor() asks for one then) and when the rung has no file a rendition can be resolved from.
     */
    public static function coveringRung(array $res, $need, $landedOnly = false)
    {
        $need = (int) $need;
        $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata((int) $res['id']) : [];
        $mw = (is_array($meta) && !empty($meta['width'])) ? (int) $meta['width'] : 0;
        $mh = (is_array($meta) && !empty($meta['height'])) ? (int) $meta['height'] : 0;
        if ($need < 64 || $mw < 1 || $mh < 1 || empty($meta['file'])) {
            return null;
        }
        $upload = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        if (!is_array($upload) || empty($upload['baseurl']) || empty($upload['basedir']) || !empty($upload['error'])) {
            return null;
        }
        $file = (string) $meta['file'];
        $dir = (strpos($file, '/') !== false) ? substr($file, 0, (int) strrpos($file, '/')) : '';
        $stem = (string) preg_replace('/-scaled$/', '', (string) preg_replace('/\.[^.]+$/', '', basename($file)));
        $folder = rtrim((string) $upload['basedir'], '/') . '/' . ($dir !== '' ? $dir . '/' : '');
        $aspect = $mw / $mh;
        if (preg_match('/-(\d{2,5})x(\d{2,5})$/', (string) $res['name'], $own) && (int) $own[2] > 0) {
            $aspect = (int) $own[1] / (int) $own[2];
        }
        $best = null;
        $exactNeed = self::needPxOn();
        $paths = (array) @glob($folder . preg_replace('/([\[\]*?\\\\])/', '\\\\$1', $stem) . '-*');
        if ($exactNeed) {
            $paths[] = $folder . basename($file);
        }
        $candidates = [];
        foreach ($paths as $path) {
            $name = (string) preg_replace('/\.[a-z0-9]{2,5}$/i', '', basename($path));
            if ($exactNeed && $name === (string) preg_replace('/\.[^.]+$/', '', basename($file))) {
                $dims = ['', $mw, $mh];
            } elseif ($exactNeed && preg_match('/^' . preg_quote($stem, '/') . '-(\d{2,5})w$/', $name, $widthName)) {
                $dims = ['', (int) $widthName[1], (int) round((int) $widthName[1] * $mh / $mw)];
            } elseif ((!$exactNeed && $name === (string) $res['name']) || !preg_match('/^' . preg_quote($stem, '/') . '-(\d{2,5})x(\d{2,5})$/', $name, $dims)) {
                continue;
            }
            $width = (int) $dims[1];
            $height = (int) $dims[2];
            if ($height < 1 || $width < $need || abs($width / $height - $aspect) > 0.02 * $aspect) {
                continue;
            }
            if ($exactNeed) {
                $candidate = self::resolve(rtrim((string) $upload['baseurl'], '/') . '/' . ($dir !== '' ? $dir . '/' : '') . basename($path));
                if ($candidate === [] || (int) $candidate['id'] !== (int) $res['id'] || !@is_file($path) || (int) @filesize($path) < 1
                    || ($landedOnly && self::twinOfRes($candidate) === '')) {
                    continue;
                }
                $candidates[$name] = $candidate;
            }
            if ($best === null || $width < $best['width'] || ($width === $best['width'] && strcmp($name, $best['name']) < 0)) {
                $best = ['name' => $name, 'width' => $width];
            }
        }
        if ($best === null || (!$exactNeed && (int) $res['width'] >= $need && $best['width'] >= (int) $res['width'])) {
            return null;
        }
        $ext = '';
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $candidate) {
            if (@is_file($folder . $best['name'] . '.' . $candidate)) {
                $ext = $candidate;
                break;
            }
        }
        if ($exactNeed) {
            $row = $candidates[$best['name']];
        } elseif ($ext === '') {
            return null;
        } else {
            $row = self::resolve(rtrim((string) $upload['baseurl'], '/') . '/' . ($dir !== '' ? $dir . '/' : '') . $best['name'] . '.' . $ext);
        }
        if ($row === [] || (!$exactNeed && $row['file'] === $res['file'])) {
            return null;
        }
        $bytes = 0;
        foreach (['webp', 'jpg', 'jpeg', 'png'] as $candidate) {
            if (@is_file($folder . $best['name'] . '.' . $candidate)) {
                $bytes = (int) @filesize($folder . $best['name'] . '.' . $candidate);
                break;
            }
        }
        $row['served_bytes'] = $bytes;
        $row['covering'] = true;
        return $row;
    }

    /** The LCP-only covering rung in the caller's URL form, using the same picker as the dispatch targets. */
    public static function needRungUrl($address, $device)
    {
        if (!self::needPxOn()) {
            return '';
        }
        $document = wps_ic_atf_observation::heroDocument();
        if (!is_array($document) || wps_ic_atf_observation::heroRecordWhy($document) !== '') {
            return '';
        }
        $need = wps_ic_atf_observation::needPxOf($document, $device, true);
        $res = $need > 0 ? self::resolve($address) : [];
        $rung = $res !== [] ? self::coveringRung($res, $need) : null;
        if ($rung === null) {
            return '';
        }
        $ext = strtolower((string) pathinfo((string) parse_url($address, PHP_URL_PATH), PATHINFO_EXTENSION));
        $source = (string) preg_replace('/\.avif$/', '.' . $ext, $rung['twin_abs']);
        if ($ext === 'avif' || !@is_file($source)) {
            return '';
        }
        $path = (string) parse_url($address, PHP_URL_PATH);
        $at = strpos($address, $path);
        $named = substr($path, 0, (int) strrpos($path, '/') + 1) . rawurlencode($rung['name']) . '.' . $ext;
        return substr($address, 0, $at) . $named . substr($address, $at + strlen($path));
    }

    /** True when a -WxH rung of the attachment, in any format, has the upload's aspect (within 2 percent) and is at least $need wide. The upload itself is the ceiling, not a rung, and so is the ideal rendition's own name ($except), which a landed twin of the job must not disqualify. */
    private static function sizeOnDisk($folder, $stem, $mw, $mh, $need, $except)
    {
        $reference = $mw / $mh;
        $names = [];
        foreach ((array) @glob($folder . preg_replace('/([\[\]*?\\\\])/', '\\\\$1', $stem) . '-*') as $path) {
            $names[(string) preg_replace('/\.[a-z0-9]{2,5}$/i', '', basename($path))] = true;
        }
        foreach (array_keys($names) as $name) {
            if (self::needPxOn() && preg_match('/^' . preg_quote($stem, '/') . '-(\d{2,5})w$/', $name, $widthName)) {
                $dims = ['', (int) $widthName[1], (int) round((int) $widthName[1] * $mh / $mw)];
            } elseif (!preg_match('/^' . preg_quote($stem, '/') . '-(\d{2,5})x(\d{2,5})$/', $name, $dims)) {
                continue;
            }
            if ($name === $except) {
                continue;
            }
            $width = (int) $dims[1];
            $height = (int) $dims[2];
            if ($width >= $need && $height > 0 && abs($width / $height - $reference) <= 0.02 * $reference) {
                return true;
            }
        }
        return false;
    }

    /**
     * An image address of this site (the zone's spelling, a transform wrapper, the origin's, a next-gen twin or the upload itself) resolved to
     * the rendition it names: {id, size, name, dir, ext, file, twin_abs, twin_url, width, parent}, or [] for an address that is not an upload of
     * this install with an attachment. `file` is the twin's file name (the rendition's name with .avif), `size` the rendition's size label.
     */
    public static function resolve($address, &$why = null, $field = '')
    {
        $why = 'not-image';
        if ($field === 'fetched_url' && wps_ic_atf_observation::heroRecordExactOn() && strlen((string) $address) >= 300) {
            $why = 'truncated-url';
            return [];
        }
        $address = html_entity_decode(trim((string) $address), ENT_QUOTES);
        if ($address === '' || stripos($address, 'data:') === 0) {
            return [];
        }
        $wrapped = strrpos($address, '/u:http');
        if ($wrapped !== false) {
            $address = substr($address, $wrapped + 3);
        }
        if (preg_match('#^https?://[^/]+/m:0/a:(https?://.+)$#i', $address, $found)) {
            $address = $found[1];
        }
        $parts = function_exists('wp_parse_url') ? wp_parse_url($address) : parse_url($address);
        if (!is_array($parts) || empty($parts['path'])) {
            return [];
        }
        $path = rawurldecode((string) $parts['path']);
        if (!preg_match('/\.(?:jpe?g|png|webp|avif)$/i', $path)) {
            return [];
        }
        $hint = '';
        if (!empty($parts['query']) && preg_match('/(?:^|&)src=(jpe?g|png|webp)(?:&|$)/i', (string) $parts['query'], $hintMatch)) {
            $hint = strtolower($hintMatch[1]);
        }
        $upload = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        $why = 'outside-uploads';
        if (!is_array($upload) || empty($upload['baseurl']) || empty($upload['basedir']) || !empty($upload['error'])) {
            return [];
        }
        $basePath = rtrim((string) parse_url((string) $upload['baseurl'], PHP_URL_PATH), '/');
        $rel = '';
        if ($basePath !== '' && strpos($path, $basePath . '/') === 0) {
            $rel = substr($path, strlen($basePath) + 1);
        } elseif (($at = strpos($path, '/wp-content/uploads/')) !== false) {
            $rel = substr($path, $at + strlen('/wp-content/uploads/'));
        }
        if ($rel === '' || strpos($rel, '..') !== false || strpos($rel, "\0") !== false) {
            return [];
        }
        $dir = (strpos($rel, '/') !== false) ? substr($rel, 0, (int) strrpos($rel, '/')) : '';
        $name = (string) preg_replace('/(?:\.(?:avif|webp|jpe?g|png))+$/i', '', basename($rel));
        if ($name === '') {
            return [];
        }
        $basedir = rtrim((string) $upload['basedir'], '/');
        $folder = $basedir . '/' . ($dir !== '' ? $dir . '/' : '');
        $stem = (string) preg_replace((self::needPxOn() || wps_ic_atf_observation::heroRecordExactOn())
            ? '/-\d{2,5}(?:x\d{2,5}|w)$/' : '/-\d{2,5}x\d{2,5}$/', '', $name);
        $own = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        $exts = array_values(array_unique(array_filter([$hint, in_array($own, ['jpg', 'jpeg', 'png'], true) ? $own : '', 'jpg', 'jpeg', 'png', 'webp'])));
        $ext = '';
        $why = 'no-source-file';
        foreach ($exts as $candidate) {
            $beside = $folder . $name . '.' . $candidate;
            $parent = $folder . $stem . '.' . $candidate;
            if (@is_file($beside) || @is_file($parent) || @is_file($folder . $stem . '-scaled.' . $candidate)) {
                $ext = $candidate;
                break;
            }
        }
        if ($ext === '') {
            return [];
        }
        $prefix = rtrim((string) $upload['baseurl'], '/') . '/' . ($dir !== '' ? $dir . '/' : '');
        $id = 0;
        foreach (array_unique([$stem, $name]) as $candidate) {
            $candidateUrl = $prefix . $candidate . '.' . $ext;
            $candidateRel = ($dir !== '' ? $dir . '/' : '') . $candidate . '.' . $ext;
            $found = function_exists('wpc_v2_lazy_resolve_attachment') ? (int) wpc_v2_lazy_resolve_attachment($candidateUrl, $candidateRel)
                : (function_exists('attachment_url_to_postid') ? (int) attachment_url_to_postid($candidateUrl) : 0);
            if ($found > 0) {
                $id = $found;
                break;
            }
        }
        if ($id <= 0) {
            $why = 'not-attachment';
            return [];
        }
        $why = '';
        $size = self::sizeOf($id, $name);
        $segments = [];
        foreach (explode('/', ($dir !== '' ? $dir . '/' : '') . $name . '.avif') as $segment) {
            $segments[] = rawurlencode($segment);
        }
        return [
            'id'       => $id,
            'size'     => $size['label'],
            'name'     => $name,
            'dir'      => $dir,
            'ext'      => $ext,
            'file'     => $name . '.avif',
            'twin_abs' => $folder . $name . '.avif',
            'twin_url' => rtrim((string) $upload['baseurl'], '/') . '/' . implode('/', $segments),
            'width'    => $size['width'],
            'parent'   => $size['parent'],
        ];
    }

    /** The size label, width and parent flag of the rendition called $name on an attachment (the labels the lazy lane records: scaled, unscaled, original, a WordPress size, WxH). */
    private static function sizeOf($id, $name)
    {
        $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata((int) $id) : [];
        $meta = is_array($meta) ? $meta : [];
        $bare = static function ($file) {
            return (string) preg_replace('/\.[^.]+$/', '', basename((string) $file));
        };
        $width = !empty($meta['width']) ? (int) $meta['width'] : 0;
        if (!empty($meta['file']) && $bare($meta['file']) === $name) {
            return ['label' => stripos($name, '-scaled') !== false ? 'scaled' : 'unscaled', 'width' => $width, 'parent' => true];
        }
        if (!empty($meta['original_image']) && $bare($meta['original_image']) === $name) {
            return ['label' => 'original', 'width' => $width, 'parent' => true];
        }
        if (!empty($meta['sizes']) && is_array($meta['sizes'])) {
            foreach ($meta['sizes'] as $label => $info) {
                if (is_array($info) && !empty($info['file']) && $bare($info['file']) === $name) {
                    return ['label' => (string) $label, 'width' => !empty($info['width']) ? (int) $info['width'] : 0, 'parent' => false];
                }
            }
        }
        if (preg_match('/-(\d{2,5})x(\d{2,5})$/', $name, $dims)) {
            return ['label' => $dims[1] . 'x' . $dims[2], 'width' => (int) $dims[1], 'parent' => false];
        }
        if (preg_match('/-(\d{2,5})w$/', $name, $dims)) {
            return ['label' => $dims[1] . 'w', 'width' => (int) $dims[1], 'parent' => false];
        }
        return ['label' => $name, 'width' => $width, 'parent' => true];
    }

    // ─── the receipt and the retry book ──────────────────────────────────────────────────────

    /** The receipt for one twin file, or [] when none. */
    public static function receipt($id, $file)
    {
        $map = self::map((int) $id, self::META);
        if (!isset($map[$file]) || !is_array($map[$file])) {
            return [];
        }
        $r = $map[$file];
        return [
            'state' => isset($r['state']) ? (string) $r['state'] : '',
            'at'    => isset($r['at']) ? (int) $r['at'] : 0,
            'since' => isset($r['since']) ? (int) $r['since'] : (isset($r['at']) ? (int) $r['at'] : 0),
            'sha'   => isset($r['sha']) ? (string) $r['sha'] : '',
            'size'  => isset($r['size']) ? (string) $r['size'] : '',
            'file'  => (string) $file,
            'fc'    => isset($r['fc']) ? (int) $r['fc'] : 0,
            'pv'    => isset($r['pv']) ? (string) $r['pv'] : '',
        ];
    }

    /**
     * What the warm fetch of a page answered after its hero-land purge: $head is the response's header block, $named the twin files
     * (by name) its body named. A landed twin whose page is answered by a page cache this plugin does not own, with a body that does not
     * name the twin, carries fc (the time) on its receipt; any other answer clears it. The body is scanned as it arrives and never kept.
     */
    public static function foreignCacheNote(array $probe, $head, array $named)
    {
        if (self::killed('off_hero_land_wake') || !function_exists('update_post_meta')) {
            return 0;
        }
        $hit = self::foreignHit((string) $head);
        $marked = 0;
        foreach ((array) ($probe['targets'] ?? []) as $target) {
            $id = (int) ($target['id'] ?? 0);
            $file = (string) ($target['file'] ?? '');
            $map = self::map($id, self::META);
            if ($id <= 0 || !isset($map[$file]) || !is_array($map[$file]) || ($map[$file]['state'] ?? '') !== 'landed') {
                continue;
            }
            $want = $hit && empty($named[basename($file)]);
            if (!$want && empty($map[$file]['fc'])) {
                continue;
            }
            if ($want) {
                $map[$file]['fc'] = time();
                $marked++;
            } else {
                unset($map[$file]['fc']);
            }
            update_post_meta($id, self::META, $map);
            self::log('hero-land-foreign-cache', (string) ($probe['key'] ?? ''), ['id' => $id, 'file' => $file, 'fc' => $want ? 1 : 0]);
        }
        return $marked;
    }

    /** Whether a response's headers say a page cache this plugin does not own answered it: a LiteSpeed, Varnish or host-cache hit, or an Age with none of our own mint. */
    private static function foreignHit($head)
    {
        $h = [];
        foreach (preg_split('/\r?\n/', (string) $head) as $line) {
            $at = strpos($line, ':');
            if ($at > 0) {
                $name = strtolower(trim(substr($line, 0, $at)));
                $h[$name] = (isset($h[$name]) ? $h[$name] . ', ' : '') . trim(substr($line, $at + 1));
            }
        }
        if (preg_match('/^hit/i', (string) ($h['x-litespeed-cache'] ?? ''))) {
            return true;
        }
        if (preg_match('/^\d+\s+\d+$/', (string) ($h['x-varnish'] ?? ''))) {
            return true;
        }
        foreach (['x-cache', 'x-proxy-cache', 'x-sg-cache', 'x-kinsta-cache'] as $name) {
            if (preg_match('/\bhit\b/i', (string) ($h[$name] ?? ''))) {
                return true;
            }
        }
        return (int) ($h['age'] ?? 0) > 0 && stripos((string) ($h['server-timing'] ?? ''), 'wpc-mint') === false;
    }

    private static function record(array $res, array $verdict)
    {
        $map = self::map((int) $res['id'], self::META);
        $was = isset($map[(string) $res['file']]) && is_array($map[(string) $res['file']]) ? $map[(string) $res['file']] : [];
        if (($was['state'] ?? '') === 'unlanded' && ((string) $verdict['why'] === 'unlanded' || (string) $verdict['sha'] === '' || (string) $verdict['sha'] === (string) ($was['sha'] ?? ''))) {
            return;
        }
        $map[(string) $res['file']] = [
            'state' => (string) $verdict['state'],
            'at'    => time(),
            'since' => (($was['state'] ?? '') === (string) $verdict['state'] && !empty($was['since'])) ? (int) $was['since'] : time(),
            'sha'   => (string) $verdict['sha'],
            'size'  => (string) $res['size'],
            'file'  => (string) $res['file'],
        ] + (!empty($verdict['pv']) ? ['pv' => (string) $verdict['pv']] : []);
        update_post_meta((int) $res['id'], self::META, $map);
        self::log('hero-land-proof', (string) $res['id'], ['id' => (int) $res['id'], 'file' => (string) $res['file'], 'state' => (string) $verdict['state'], 'why' => (string) $verdict['why']]);
    }

    public static function book($id, $file)
    {
        $map = self::map((int) $id, self::META_TRY);
        if (!isset($map[$file]) || !is_array($map[$file])) {
            return [];
        }
        $b = $map[$file];
        return [
            'n'       => isset($b['n']) ? (int) $b['n'] : 0,
            'defers'  => isset($b['defers']) ? (int) $b['defers'] : 0,
            'u'       => isset($b['u']) ? (int) $b['u'] : 0,
            'last'    => isset($b['last']) ? (int) $b['last'] : 0,
            'next'    => isset($b['next']) ? (int) $b['next'] : 0,
            'why'     => isset($b['why']) ? (string) $b['why'] : '',
            'gave_up' => isset($b['gave_up']) ? (int) $b['gave_up'] : 0,
            'addr'    => isset($b['addr']) ? (string) $b['addr'] : '',
            'served'  => isset($b['served']) ? (int) $b['served'] : 0,
            'key'     => isset($b['key']) ? (string) $b['key'] : '',
            'device'  => isset($b['device']) ? (string) $b['device'] : '',
            'ideal'   => isset($b['ideal']) ? (int) $b['ideal'] : 0,
            'need'    => isset($b['need']) ? (int) $b['need'] : 0,
            'needs'   => (isset($b['needs']) && is_array($b['needs'])) ? array_slice(array_values(array_filter(array_map('intval', $b['needs']), static function ($n) { return $n > 0; })), 0, 4) : [],
        ] + (!empty($b['atf']) ? ['atf' => 1] : []);
    }

    private static function saveBook($id, $file, array $book)
    {
        $map = self::map((int) $id, self::META_TRY);
        $map[(string) $file] = $book;
        update_post_meta((int) $id, self::META_TRY, $map);
    }

    private static function clearBook($id, $file)
    {
        $map = self::map((int) $id, self::META_TRY);
        if (isset($map[(string) $file])) {
            unset($map[(string) $file]);
            update_post_meta((int) $id, self::META_TRY, $map);
        }
    }

    private static function map($id, $key)
    {
        if ($id <= 0) {
            return [];
        }
        wp_cache_delete($id, 'post_meta');
        $value = get_post_meta($id, $key, true);
        return is_array($value) ? $value : [];
    }

    /** A kept note that only ends an earlier applied one: written once per page, event and device an hour, and marked so the digest keeps reading the newest applied note. */
    public static function keptNote($event, $why, $dev)
    {
        if (!function_exists('wpc_render_belt_note')) {
            return;
        }
        if (function_exists('wpc_belt_rx_admit')) {
            $token = $event . '-' . $dev;
            $gate = wpc_belt_rx_admit([$token], '', isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '');
            if (!in_array($token, $gate['admit'], true)) {
                return;
            }
        }
        wpc_render_belt_note($event, ['state' => 'kept', 'why' => (string) $why, 'dev' => (string) $dev, 'end' => 1]);
    }

    private static function log($event, $key, array $layers)
    {
        if (self::$wakeRunning && $event === 'hero-land-skip') {
            self::$wakeWhy = (string) ($layers['why'] ?? '');
            if (!isset(self::$wakeSkips[(string) $key])) { self::$wakeSkips[(string) $key] = self::$wakeWhy; }
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log($event, (string) $key, '', $layers);
        }
    }

    /**
     * The land report's line for one page: each hero's twin, its state, the tries made and whether it gave up. [] while the cohort is
     * off or the page has no measured hero.
     */
    public static function report($key)
    {
        if (!self::landOn() || !defined('WPS_IC_CRITICAL')) {
            return [];
        }
        $document = self::document(ltrim((string) $key, '/'));
        if ($document === null) {
            return [];
        }
        $rows = [];
        $planReport = class_exists('wps_ic_atf_observation') && wps_ic_atf_observation::planReportsOn();
        foreach (self::heroes($document) as $job) {
            $book = self::book($job['res']['id'], $job['res']['file']);
            foreach ($job['targets'] as $target) {
                $rec = self::receipt($target['id'], $target['file']);
                $pending = $planReport ? get_transient('wpc_v2_pending_' . (int) $target['id']) : false;
                $awaited = is_array($pending) && !empty($pending['async_only'])
                    && isset($pending['pending'][$target['size'] . '-avif'])
                    && ($rec['state'] ?? '') !== 'landed';
                $rows[] = [
                    'd' => substr((string) $job['device'], 0, 1),
                    'f' => substr((string) $target['file'], 0, 60),
                    's' => $rec === [] ? 'none' : $rec['state'],
                    'n' => (int) ($book['n'] ?? 0),
                    'g' => empty($book['gave_up']) ? 0 : 1,
                    'w' => $awaited ? 'pending' : substr((string) ($book['why'] ?? ''), 0, 24),
                ];
            }
        }
        $rows = array_slice($rows, 0, 6);
        return $rows;
    }

    // ─── rule 8 ──────────────────────────────────────────────────────────────────────────────

    /** Counts and resource hosts before the unique measured hero element in served HTML. Unknown markers retain null counts. */
    public static function beforeHero($html, array $document, $device)
    {
        $result = ['scripts' => null, 'images' => null, 'preloads' => null, 'hosts' => [], 'marker' => false];
        $row = $document['lcp_element'][$device] ?? ($document['lcp'][$device] ?? []);
        if (!is_array($row) || !is_string($html) || $html === '') { return $result; }
        $selector = isset($row['sel']) && is_string($row['sel']) ? trim($row['sel']) : '';
        $selector = preg_replace('/::(?:before|after)$/', '', $selector);
        $last = preg_split('/\s*>\s*|\s+/', $selector);
        $compound = $last === false ? '' : (string) end($last);
        $simple = $compound !== '' && preg_match('/^(?:[a-z][\w-]*)?(?:[#.][a-z_][\w-]*)*$/iD', $compound);
        preg_match_all('/<!--.*?-->|<(script|style|noscript|template)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>.*?<\/\1\s*>|<[a-z][\w:-]*\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/is', $html, $tokens, PREG_OFFSET_CAPTURE);
        $matches = [];
        foreach ($tokens[0] as $token) {
            if (!preg_match('/^<([a-z][\w:-]*)\b/i', $token[0], $tag) || in_array(strtolower($tag[1]), ['script', 'style', 'link', 'noscript', 'template', 'head', 'html'], true)) { continue; }
            $hit = false;
            if ($simple) {
                $hit = !preg_match('/^[a-z][\w-]*/i', $compound, $name) || strcasecmp($name[0], $tag[1]) === 0;
                if (preg_match('/#([\w-]+)/', $compound, $id)) { $hit = $hit && self::markerAttribute($token[0], 'id') === $id[1]; }
                if (preg_match_all('/\.([\w-]+)/', $compound, $classes)) {
                    $words = preg_split('/\s+/', self::markerAttribute($token[0], 'class'));
                    foreach ($classes[1] as $class) { $hit = $hit && in_array($class, $words, true); }
                }
            } elseif (class_exists('wps_ic_image_preload_set')) {
                foreach (self::markerAddresses($row) as $address) {
                    foreach (['src', 'data-src', 'data-wpc-fb'] as $attr) {
                        $named = self::markerAttribute($token[0], $attr);
                        if ($named !== '' && wps_ic_image_preload_set::imageKey($named, true) === wps_ic_image_preload_set::imageKey($address, true)) { $hit = true; }
                    }
                }
            }
            if ($hit) { $matches[] = $token[1]; }
        }
        if (count($matches) !== 1) { return $result; }
        $result['scripts'] = $result['images'] = $result['preloads'] = 0;
        $result['marker'] = true;
        $hosts = [];
        foreach ($tokens[0] as $token) {
            if ($token[1] >= $matches[0]) { break; }
            if (!preg_match('/^<([a-z][\w:-]*)\b/i', $token[0], $tag)) { continue; }
            $kind = strtolower($tag[1]);
            if (in_array($kind, ['noscript', 'template'], true)) { continue; }
            if ($kind === 'script') { $result['scripts']++; }
            if ($kind === 'img') { $result['images']++; }
            if ($kind === 'link' && preg_match('/(?:^|\s)preload(?:\s|$)/i', self::markerAttribute($token[0], 'rel'))) { $result['preloads']++; }
            $references = $token[0];
            if (preg_match_all('~(?:https?:)?//[^\s"\'<>)]*~i', str_replace('\/', '/', html_entity_decode($references, ENT_QUOTES)), $urls)) {
                foreach ($urls[0] as $url) {
                    $host = parse_url($url, PHP_URL_HOST);
                    if (is_string($host) && preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/iD', $host)) { $hosts[strtolower($host)] = true; }
                }
            }
            foreach (['src', 'href'] as $attr) {
                $address = self::markerAttribute($references, $attr);
                if ($address !== '' && !preg_match('~^(?:[a-z][a-z0-9+.-]*:|//|#)~i', $address)) {
                    $host = (string) parse_url((string) home_url(), PHP_URL_HOST);
                    if ($host !== '') { $hosts[strtolower($host)] = true; }
                }
            }
        }
        $result['hosts'] = array_slice(array_keys($hosts), 0, 16);
        return $result;
    }

    /** Attribute text for reporting without loading the render pipeline. */
    private static function markerAttribute($tag, $name)
    {
        if (function_exists('wpc_link_header_attr')) { return (string) wpc_link_header_attr($tag, $name); }
        return preg_match('/\s' . preg_quote($name, '/') . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $match)
            ? html_entity_decode((string) (($match[1] ?? '') . ($match[2] ?? '') . ($match[3] ?? '')), ENT_QUOTES) : '';
    }

    /** The addresses identifying a hero marker in a saved document. */
    private static function markerAddresses(array $row)
    {
        return class_exists('wps_ic_atf_observation') ? wps_ic_atf_observation::heroAddresses($row) : [];
    }

    /**
     * A landed twin is on disk for a page: with rule 8 on, the page's stored copy is purged once for this file (this sha), so the next copy names it.
     * The purge is the coalesced soft purge of a land (wpc_land_purge_coalesced); nothing happens while hero_same_origin is off.
     */
    private static function surface($key, array $targets, $device = '')
    {
        $key = (string) $key;
        if ($key === '' || !self::sameOriginOn() || !function_exists('wpc_land_purge_coalesced') || !function_exists('get_transient')) {
            return false;
        }
        $names = [];
        $probed = [];
        foreach ($targets as $target) {
            $rec = self::receipt($target['id'], $target['file']);
            if ($rec !== [] && $rec['state'] === 'landed') {
                $names[] = $target['file'] . ':' . $rec['sha'];
                $probed[] = ['id' => (int) $target['id'], 'file' => (string) $target['file']];
            }
        }
        if ($names === []) {
            return false;
        }
        $held = 'wpc_hero_land_applied_' . md5($key . '|' . implode(',', $names));
        if (get_transient($held)) {
            return false;
        }
        set_transient($held, 1, 7 * DAY_IN_SECONDS);
        $GLOBALS['wpc_hero_land_probe'] = self::killed('off_hero_land_wake') ? null : ['key' => $key, 'device' => (string) $device, 'targets' => $probed];
        self::purgeWarm($key, (string) $device);
        unset($GLOBALS['wpc_hero_land_probe']);
        self::log('hero-land-surface', $key, ['n' => count($names)]);
        return true;
    }

    const WARM_UNSENT = 'wpc_hero_land_warm_unsent';

    /** The hero-land purge of a page; a warm that was neither queued nor left to the land cycle's finalize is remembered as unsent for that page and device. */
    private static function purgeWarm($key, $device)
    {
        $before = (array) ($GLOBALS['wpc_warm_queued'] ?? []);
        wpc_land_purge_coalesced($key, '', 'hero-land');
        $cycle = function_exists('get_option') ? get_option('wpc_landcyc_' . substr(md5((string) $key), 0, 16)) : false;
        if (array_diff_key((array) ($GLOBALS['wpc_warm_queued'] ?? []), $before) !== [] || (is_array($cycle) && !empty($cycle['dirty'])) || !function_exists('update_option')) {
            return;
        }
        $list = get_option(self::WARM_UNSENT, []);
        $list = is_array($list) ? $list : [];
        $initial = substr($device, 0, 1) === 'm' ? 'm' : 'd';
        $list = array_values(array_filter($list, static function ($row) use ($key, $initial) {
            return !is_array($row) || ($row['p'] ?? '') !== (string) $key || ($row['d'] ?? '') !== $initial;
        }));
        array_unshift($list, ['p' => substr((string) $key, 0, 120), 'd' => $initial, 't' => time()]);
        update_option(self::WARM_UNSENT, array_slice($list, 0, 6), false);
    }

    /** The warm fires that could not be sent, newest first, as the wake answer carries them; an entry goes once a render of its page and device is stored after it. */
    public static function warmUnsent()
    {
        $list = function_exists('get_option') ? get_option(self::WARM_UNSENT, []) : [];
        $list = is_array($list) ? array_values(array_filter($list, 'is_array')) : [];
        if ($list === []) {
            return [];
        }
        $named = self::renderNamed(array_values(array_unique(array_map(static function ($row) { return rtrim((string) $row['p'], '/'); }, $list))));
        $kept = [];
        foreach ($list as $row) {
            $seen = $named[rtrim((string) $row['p'], '/')][(string) $row['d']] ?? null;
            if ($seen === null || (int) $seen['t'] < (int) $row['t']) {
                $kept[] = $row;
            }
        }
        if (count($kept) !== count($list)) {
            update_option(self::WARM_UNSENT, $kept, false);
        }
        return array_map(static function ($row) { return ['path' => (string) $row['p'], 'device' => (string) $row['d']]; }, array_slice($kept, 0, 6));
    }

    /**
     * The signed wake door's un-land: each named twin file (its uploads-relative path or its name) loses its receipt, the event is journaled
     * as hero-land-unland, and each page that named it is purged through the hero-land path. Answers the number of receipts dropped.
     */
    public static function unland(array $files)
    {
        $want = [];
        foreach (array_slice($files, 0, 20) as $file) {
            if (is_string($file) && $file !== '' && strpos($file, '..') === false) {
                $want[basename($file)] = true;
            }
        }
        $last = function_exists('get_option') ? get_option('wpc_hero_land_wake_last', []) : [];
        $pages = [];
        foreach ((array) (is_array($last) ? ($last['rows'] ?? []) : []) as $row) {
            if (is_array($row) && isset($row['f'], $row['k']) && isset($want[basename((string) $row['f'])])) {
                $pages[(string) $row['k']] = true;
            }
        }
        $dropped = 0;
        foreach (array_keys($pages) as $key) {
            $document = self::document($key);
            foreach ($document === null ? [] : self::heroes($document) as $job) {
                foreach ($job['targets'] as $target) {
                    $map = self::map((int) $target['id'], self::META);
                    if (isset($want[$target['file']], $map[$target['file']])) {
                        $sha = isset($map[$target['file']]['sha']) ? (string) $map[$target['file']]['sha'] : '';
                        $map[$target['file']] = ['state' => 'unlanded', 'at' => time(), 'since' => time(), 'sha' => $sha, 'size' => (string) ($map[$target['file']]['size'] ?? ''), 'file' => (string) $target['file']];
                        update_post_meta((int) $target['id'], self::META, $map);
                        $dropped++;
                        self::log('hero-land-unland', $key, ['id' => (int) $target['id'], 'file' => (string) $target['file']]);
                    }
                }
            }
        }
        if ($dropped > 0 && function_exists('wpc_land_purge_coalesced')) {
            foreach (array_keys($pages) as $key) {
                self::purgeWarm($key, '');
            }
        }
        return $dropped;
    }

    /**
     * The site-domain twin an address may be renamed to under rule 8, or '' to leave it as it is: the cohort is on, the address names an
     * upload of this install, the attachment's receipt for that rendition says landed, and the file on disk is still the file that was
     * proven (its sha256 is the receipt's). No receipt, a receipt in any other state, a missing file and a changed file are all ''.
     */
    public static function twinFor($address)
    {
        if (!self::sameOriginOn()) {
            return '';
        }
        $res = self::resolve($address);
        return $res === [] ? '' : self::twinOfRes($res);
    }

    /** The twin's address when the rendition's receipt says landed and the file is the one proven, else ''. */
    public static function twinOfRes(array $res)
    {
        if (!self::landOn()) {
            return '';
        }
        $rec = self::receipt($res['id'], $res['file']);
        if ($rec === [] || $rec['state'] !== 'landed' || !self::stillLanded($res, $rec)) {
            return '';
        }
        return (string) $res['twin_url'];
    }

    /**
     * RULE 8 over the finished CDN document, or either lane with hero_typed. Every address of a hero rendition whose twin is landed and proven (twinOfRes) is renamed to
     * the twin on the site's domain, wherever the document paints it, in one pass over the final markup, so the preload and the paint are one URL:
     *   - <link rel=preload as=image>: href and the imagesrcset entries, with type="image/avif" (a browser without AVIF skips the preload);
     *   - <img> outside a <picture>, eager only: src/srcset rename with onerror fallback; hero_typed uses a complete typed source when proven;
     *   - <source type="image/avif"> inside a <picture>: proven srcset entries; non-AVIF arms retain their formats, and an already-swapped <img> regains its source format;
     *     a missing AVIF arm is added with its source's media, sizes and dimensions, or before the fallback <img> for the default branch;
     *   - background declarations of <style> blocks and style attributes: the declaration is kept and followed by the same declaration with the
     *     url() in image-set(url(twin) type("image/avif"), url(old)), so a browser that does not read it keeps the old declaration;
     *   - the preload set's written hero ($set->retargetWritten), which the after-hero starters are built from.
     * Only a plain spelling on the zone or the site's host is renamed (not a /u: or /w:N/ transform: that is another file). A stylesheet the document
     * links that names a rendition would paint the old address over the new, so it is dealt with first (sheetPlan()): one of the plugin's own sheets is
     * copied with the same rename inside the copy and the link is swapped to the copy (the sheet itself is never touched); a sheet that is not ours holds
     * the rendition back unless hero_sheet_override can prove a scoped override. The whole document is left as it was when any use of a renamed rendition cannot be renamed.
     * A phone's accepted background source (bg_mobile_src) is left to that cohort. Answers the document.
     * $document is the page's lcp.json decoded; null reads the page's own file.
     */
    public static function sameOriginPass($html, array $devices, $set = null, $document = null, $phoneStage = false, ?array &$modules = null)
    {
        if (!is_string($html) || $html === '' || !self::sameOriginOn() || !class_exists('wps_ic_image_preload_set') || !class_exists('wps_ic_atf_observation')) {
            return $html;
        }
        $noteEvent = $phoneStage ? 'hero-same-origin-phone' : 'hero-same-origin';
        $dev = implode('', array_map(static function ($device) { return substr((string) $device, 0, 1); }, $devices));
        $note = static function ($state, array $fields = []) use ($noteEvent, $dev) {
            if (function_exists('wpc_render_belt_note')) {
                wpc_render_belt_note($noteEvent, ['state' => $state, 'dev' => $dev] + $fields);
            }
        };
        try {
            if ($phoneStage && self::killed('off_phone_hero_twin')) {
                $note('kept', ['why' => 'off_phone_hero_twin']);
                return $html;
            }
            if (!is_array($document)) {
                $document = wps_ic_atf_observation::heroDocument();
            }
            if (!is_array($document)) {
                return $html;
            }
            $recordWhy = wps_ic_atf_observation::heroRecordWhy($document);
            if ($recordWhy !== '') {
                $note('kept', ['why' => $recordWhy]);
                return $html;
            }
            $rows = [];
            $heldNote = false;
            $foreign = (!$phoneStage && $devices === ['mobile'] && self::foreignOn()) ? [] : null;
            $heroJobs = self::heroes($document, $devices, $skips, $foreign);
            foreach ($heroJobs as $job) {
                if (!empty($job['swap'])) {
                    continue;
                }
                $phone = $job['device'] === 'mobile' ? wps_ic_atf_observation::bgMobileSource('mobile') : [];
                if (self::typedOn() ? (isset($phone['state']) && $phone['state'] === 'ok') : $phone !== []) {
                    $size = $phoneStage ? self::phoneSizeRes($document) : [];
                    if ($size === [] || $job['res']['id'] !== $size['id'] || $job['res']['file'] !== $size['file']) {
                        if (!$phoneStage) {
                            $heldNote = true;
                            $note('kept', ['why' => 'phone-bg-source']);
                        }
                        continue;
                    }
                } elseif ($phoneStage) {
                    continue;
                }
                $selected = null;
                if (self::needPxOn() && !empty($job['lcp']) && $job['need'] > 0) {
                    if (count($devices) > 1 && count($job['needs']) > 1) {
                        $note('kept', ['why' => 'need-device-scope']);
                        return $html;
                    }
                    $selected = self::coveringRung($job['res'], $job['need'], true);
                    if ($selected === null) {
                        $heldNote = true;
                        $note('kept', ['why' => 'need-no-twin']);
                        continue;
                    }
                }
                foreach ($job['targets'] as $target) {
                    $proof = $selected !== null ? $selected : $target;
                    $twin = self::twinOfRes($proof);
                    if ($twin !== '') {
                        $rec = self::receipt($proof['id'], $proof['file']);
                        $scope = count($devices) === 1 ? wps_ic_atf_observation::backgroundScopeOf($document, $job['device']) : ['selector' => '', 'url' => '', 'why' => 'sheet-device-scope'];
                        $rows[self::typedOn() ? $target['dir'] . '/' . $target['file'] : $target['file']] = ['res' => $target, 'twin' => $twin, 'sha' => (string) $rec['sha'], 'scope' => $scope, 'pv' => (string) $rec['pv']];
                        if ($selected !== null) {
                            $rows[self::typedOn() ? $target['dir'] . '/' . $target['file'] : $target['file']]['width'] = (int) $selected['width'];
                        }
                    }
                }
            }
            if (is_array($foreign) && $foreign !== []) {
                $rows += self::foreignRows($foreign, $document);
            }
            $swapRows = [];
            if (!$phoneStage) {
                $rows += self::planRows($devices);
                $swapRows = self::swapSized($html, self::swapRows($devices));
            }
            $noTwin = static function () use ($heldNote, $note, $noteEvent, $dev) {
                if (!$heldNote) {
                    if (self::typedOn()) {
                        $note('kept', ['why' => 'no-twin']);
                    } else {
                        self::keptNote($noteEvent, 'no-twin', $dev);
                    }
                }
            };
            if ($rows === [] && $swapRows === []) {
                $noTwin();
                return $html;
            }
            $payloads = [];
            $attributes = [];
            $work = wps_rewriteLogic::maskExcludedImageTags($html, $excluded);
            if (self::typedOn()) {
                $work = preg_replace_callback('#<!--.*?(?:-->|$)|<(script|template|textarea|noscript|title|iframe|xmp|noembed|noframes)\b[^>]*>.*?</\1\s*>#is', static function ($m) use (&$payloads) {
                    $key = "\x01H" . count($payloads) . "\x02";
                    $payloads[$key] = $m[0];
                    return $key;
                }, $work);
                if (!is_string($work)) {
                    self::swapRefuse($swapRows);
                    return $html;
                }
                $work = preg_replace_callback('/' . wps_rewriteLogic::openTag('[a-z][a-z0-9:-]*') . '/i', static function ($tag) use (&$attributes) {
                    $held = [];
                    $masked = wps_rewriteLogic::maskValues($tag[0], $held);
                    $keys = [];
                    foreach ($held as $key => $value) {
                        $name = "\x01HA" . count($attributes) . "\x02";
                        $attributes[$name] = $value;
                        $keys[$key] = $name;
                    }
                    return strtr($masked, $keys);
                }, $work);
                if (!is_string($work)) {
                    self::swapRefuse($swapRows);
                    return $html;
                }
            }
            $held = [];
            $heldAt = [];
            $plan = ['swaps' => [], 'copies' => 0, 'overrides' => []];
            for ($round = 0; $round < 3 && $rows !== []; $round++) {
                $plan = self::sheetPlan($work, $rows, $set);
                $fresh = array_diff_key($plan['holds'], $held);
                $held += $plan['holds'];
                $heldAt += $plan['sheets'];
                foreach ($plan['holds'] as $name => $why) {
                    unset($rows[$name]);
                }
                if ($fresh === []) {
                    break;
                }
            }
            $heldFields = $held === [] ? [] : ['why' => implode(',', array_unique($held))] + ($heldAt === [] ? [] : ['sheet' => (string) reset($heldAt)]);
            if ($rows === [] && $swapRows === []) {
                $note('kept', $heldFields);
                return $html;
            }
            self::$swapMask = [$attributes, $payloads];
            for ($pass = 0; ; $pass++) {
                self::$swapRefused = [];
                self::$swapBroken = false;
                $stats = ['preloads' => 0, 'imgs' => 0, 'sources' => 0, 'css' => 0, 'attrs' => 0, 'left' => 0, 'sheets' => 0];
                $imageRows = $rows + $swapRows;
                $out = self::typedOn() ? self::renameTypedPictures($work, $imageRows, $stats, $pictures) : self::renamePictures($work, $imageRows, $stats, $pictures);
                $out = self::typedOn() ? self::renameTypedPreloads($out, $rows, $stats) : self::renamePreloads($out, $rows, $stats);
                $slideAt = self::sliderOn() ? self::sliderSlideImage($out) : -1;
                $out = self::typedOn() ? self::renameTypedImages($out, $imageRows, $stats, $slideAt) : self::renameImages($out, $imageRows, $stats, $slideAt);
                $refused = self::$swapBroken || $pass > 1 ? $swapRows : array_intersect_key($swapRows, self::$swapRefused);
                if ($refused === []) {
                    break;
                }
                self::swapRefuse($refused);
                $swapRows = array_diff_key($swapRows, $refused);
            }
            self::$swapMask = [];
            if ($rows === [] && $swapRows === []) {
                if ($held === []) {
                    $noTwin();
                } else {
                    $note('kept', $heldFields);
                }
                return $html;
            }
            $out = self::typedOn() ? self::renameTypedCss($out, $rows, $stats) : self::renameCss($out, $rows, $stats);
            foreach ($pictures as $at => $block) {
                $out = str_replace("\x01P" . $at . "\x02", $block, $out);
            }
            $stats['left'] += self::foreignLeft(strtr(strtr($out, $attributes), $payloads), $rows);
            if ($stats['left'] > 0) {
                $note('kept', ['why' => 'residual', 'left' => $stats['left']]);
                return $html;
            }
            $moduleCount = 0;
            $renamedModules = [];
            if (is_array($modules) && $modules !== [] && self::sliderOn()) {
                $renamedModules = self::renameSliderModules($modules, $rows, $moduleCount);
            }
            $out = self::swapSheets($out, $plan['swaps'], $stats);
            foreach ($plan['overrides'] as $tag => $css) {
                $out = str_replace($tag, $tag . '<style data-wpc-hero-sheet="1">' . $css . '</style>', $out, $n);
                $stats['sheets'] += $n;
            }
            foreach ($payloads as $key => $payload) {
                if (stripos($payload, '<noscript') === 0) {
                    $payloads[$key] = self::swapSheets($payload, $plan['swaps'], $stats);
                }
            }
            if (self::typedOn() && $stats['preloads'] > 0 && $stats['imgs'] + $stats['sources'] + $stats['css'] + $stats['attrs'] + $stats['sheets'] + $moduleCount === 0) {
                $note('kept', ['why' => 'residual', 'left' => 1]);
                return $html;
            }
            $changed = $stats['preloads'] + $stats['imgs'] + $stats['sources'] + $stats['css'] + $stats['attrs'] + $stats['sheets'] + $moduleCount;
            $named = [];
            if ($changed > 0) {
                $written = strtr(strtr($out, $attributes), $payloads) . ($renamedModules !== [] ? (string) json_encode($renamedModules) : '');
                foreach ($rows as $rowFile => $namedRow) {
                    $twinFile = rawurldecode(basename((string) parse_url((string) $namedRow['twin'], PHP_URL_PATH)));
                    if ($twinFile !== '' && (strpos($written, '/' . rawurlencode($twinFile)) !== false || ($stats['sheets'] > 0 && !empty($plan['copied'][$rowFile])))) { $named[$twinFile] = true; }
                }
            }
            $note($changed > 0 ? 'applied' : 'unapplied', $stats + (self::sliderOn() ? ['slides' => $moduleCount] : []) + ['heroes' => count($rows), 'held' => count($held), 'copies' => (int) $plan['copies']]
                + ($heldFields !== [] ? $heldFields : ($changed > 0 ? [] : ['why' => 'nothing-named']))
                + ($changed > 0 ? ['twins' => substr(implode(',', array_keys($named)), 0, 400)] : []));
            if ($changed === 0) {
                return $html;
            }
            if ($set !== null && is_object($set) && method_exists($set, 'retargetWritten')) {
                $set->retargetWritten(static function ($address) use ($rows) {
                    return self::matchTwin(html_entity_decode((string) $address, ENT_QUOTES), $rows);
                }, self::typedOn() ? static function ($list) use ($rows) {
                    $count = 0;
                    return self::provenList($list, $rows) ?: self::renameList($list, $rows, $count);
                } : null);
            }
            $out = self::retargetStarter(strtr(strtr($out, $attributes), $payloads), $rows);
            $out = $excluded === [] ? $out : strtr($out, $excluded);
            if ($moduleCount > 0) {
                $modules = $renamedModules;
            }
            return $out;
        } catch (\Throwable $e) {
            self::$swapMask = [];
            self::swapRefuse(isset($swapRows) ? $swapRows : []);
            return $html;
        }
    }

    private static function retargetStarter($html, array $rows)
    {
        $encode = static function ($value) {
            return json_encode((string) $value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        };
        $out = preg_replace_callback('#(<script id="wpc-after-hero"[^>]*>)(.*?)(</script>)#s', static function ($starter) use ($rows, $encode) {
            $body = preg_replace_callback('/("[us]":)("(?:[^"\\\\]|\\\\.)*")/', static function ($field) use ($rows, $encode) {
                $value = json_decode($field[2]);
                if (!is_string($value) || preg_match('/[\s,]/', $value)) {
                    return $field[0];
                }
                $twin = self::matchTwin(html_entity_decode($value, ENT_QUOTES), $rows);
                return $twin === '' ? $field[0] : $field[1] . $encode($twin);
            }, $starter[2]);
            return $starter[1] . (is_string($body) ? $body : $starter[2]) . $starter[3];
        }, $html);

        return is_string($out) ? $out : $html;
    }

    /**
     * What the linked stylesheets of the document do to the renditions in $rows: {holds: file => why, swaps: original href => the copy's href, copies: how many
     * copies this plan wrote or found}. A sheet that names a rendition is one of three things.
     *   - Ours (a file of the plugin's own cache: the combined and sidecar sheets and the used-css under cache/critical, the processed copies under cache/wp-cio/css, the copies under
     *     cache/wpc-bgset, wpc-hostfix and wpc-fontsheet): a copy of it is written to the content-addressed store under cache/wp-cio/css with the proven renditions renamed inside it (sheetCopy()),
     *     and the link is swapped to the copy. The sheet itself is never touched; the copy's name carries the sha of every receipt it renames, so a receipt that changes names another copy.
     *     A copy is never deleted here: the store's one collector (wpc_processed_copy_gc) removes it when no page copy this server can still serve links it.
     *   - Not ours (the site's own file, another plugin's cache, a host that is not the site's or its zone's): the rendition is held back unless an eager <img> paints it and no CSS in
     *     the document does (the sheet then paints some other element with the same file), or hero_sheet_override proves the observed selector's rule can follow the link.
     *   - A sheet of ours that cannot be copied with certainty (a reference that cannot be rebased, a pinned integrity hash, a use of the file outside a background declaration, a write that
     *     failed): the rendition it names is held back in the same way.
     */
    private static function sheetPlan($html, array $rows, $set = null)
    {
        $plan = ['holds' => [], 'swaps' => [], 'copies' => 0, 'sheets' => [], 'overrides' => [], 'copied' => []];
        $names = [];
        foreach ($rows as $file => $row) {
            $names[$file] = (string) $row['res']['name'];
        }
        $sheets = self::linkedSheets($html);
        if ($sheets === []) {
            return $plan;
        }
        $paints = null;
        foreach ($sheets as $href => $tags) {
            $info = self::sheetInfo($href);
            if ($info === null) {
                continue;
            }
            $named = self::sheetNames($info, $names);
            if ($named === []) {
                continue;
            }
            $why = '';
            $copy = $info['ours'] ? self::sheetCopy($info, $href, $tags[0], array_intersect_key($rows, array_flip($named)), $why) : null;
            if ($copy !== null) {
                $plan['swaps'][$href] = $copy['url'];
                $plan['copies']++;
                foreach ($named as $copiedFile) { $plan['copied'][$copiedFile] = true; }
                continue;
            }
            foreach ($named as $file) {
                if ($paints === null) {
                    $paints = self::documentPaints($set instanceof wps_ic_image_preload_set ? $set->imageReadDocument($html) : $html, $names);
                }
                $row = $paints[$file] ?? ['markup' => false, 'css' => false];
                if ($info['ours'] || !$row['markup'] || $row['css']) {
                    if (!$info['ours'] && function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('hero_sheet_override') === 1) {
                        $override = self::sheetOverride($info, $tags, $rows[$file], $why);
                        if ($override !== '') {
                            $plan['overrides'][$tags[0]] = ($plan['overrides'][$tags[0]] ?? '') . $override;
                            continue;
                        }
                    }
                    $plan['holds'][$file] = $info['ours'] ? ($why !== '' ? 'sheet-' . $why : 'sheet') : ($why !== '' ? $why : (self::typedOn() ? 'foreign-sheet' : 'sheet'));
                    $plan['sheets'][$file] = self::sheetRelative($info);
                }
            }
        }
        return $plan;
    }

    /**
     * A foreign sheet may be followed by the observed hero's own rule only when the selector is proven and the sheet's matching rules
     * have exactly that specificity, no conditional or layered cascade, and one background-image value. The original declaration and
     * its typed twin share the selector and importance. Unknown syntax, another selector, a parked or alternate sheet, and a use outside
     * background-image keep the hold. No stylesheet is fetched or changed.
     */
    private static function sheetOverride(array $info, array $tags, array $row, &$why)
    {
        $scope = $row['scope'] ?? ['selector' => '', 'url' => '', 'why' => 'sheet-selector'];
        $why = $scope['why'];
        if ($scope['selector'] === '' || (isset($row['width']) ? self::matchTwin($scope['url'], [$row], true) === ''
            : !wps_ic_image_preload_set::sameRendition($scope['url'], $row['twin']))) {
            $why = $why !== '' ? $why : 'sheet-selector';
            return '';
        }
        $selector = trim($scope['selector']);
        $ident = '[A-Za-z_][A-Za-z0-9_-]*';
        $compound = '(?:' . $ident . '(?:[.#]' . $ident . ')*|(?:[.#]' . $ident . ')+)';
        if (strlen($selector) > 512 || !preg_match('/^' . $compound . '(?:(?:\s*[>+~]\s*|\s+)' . $compound . ')*(?:::(?:before|after))?$/D', $selector)
            || strpbrk($selector, '#.') === false) {
            $why = 'sheet-selector';
            return '';
        }
        $media = isset($tags[0]) ? self::attribute($tags[0], 'media') : null;
        $type = isset($tags[0]) ? self::attribute($tags[0], 'type') : null;
        if (count($tags) !== 1 || !preg_match('/\srel\s*=\s*(["\'])stylesheet\1/i', $tags[0])
            || preg_match('/\s(?:title|disabled|data-wpc-rest|data-wpc-lf-href)\b/i', $tags[0])
            || ($media !== null && !in_array(strtolower(trim($media)), ['', 'all'], true))
            || ($type !== null && !in_array(strtolower(trim($type)), ['', 'text/css'], true))) {
            $why = 'sheet-parked';
            return '';
        }
        $css = (string) @file_get_contents($info['disk']);
        $rules = wps_ic_image_preload_set::cssRules($css);
        $declaration = '';
        $important = false;
        $winnerWhy = '';
        $selectorKey = static function ($value) {
            return preg_replace('/\s*([>+~])\s*/', '$1', preg_replace('/\s+/', ' ', trim($value)));
        };
        foreach ($rules as $rule) {
            if ($selectorKey($rule['sel']) !== $selectorKey($selector)) {
                if (strpos($rule['body'], $row['res']['name'] . '.') !== false) {
                    $why = preg_match('/!\s*important\b/i', $rule['body']) ? 'sheet-important' : 'sheet-selector';
                    return '';
                }
                continue;
            }
            if (!preg_match('/(?:^|;)\s*(?:-webkit-)?background(?:-image)?\s*:/i', $rule['body'])) {
                continue;
            }
            $candidateImportant = preg_match('/(?:^|;)\s*(?:-webkit-)?background(?:-image)?\s*:[^;]*!\s*important\b/i', $rule['body']) === 1;
            if ($important && !$candidateImportant) {
                continue;
            }
            $important = $candidateImportant;
            $declaration = '';
            $winnerWhy = !$rule['top'] ? 'sheet-cascade' : '';
            if ($winnerWhy !== '') {
                continue;
            }
            $body = wps_cdn_rewrite::wpc_rebase_css_refs($rule['body'], $info['path'], $info['origin']);
            if (!is_string($body) || preg_match('/[@<>{}\\\\]/', $body)
                || preg_match_all('/(?:^|;)\s*(?:-webkit-)?background(?:-image)?\s*:/i', $body) !== 1
                || !preg_match('/(?:^|;)\s*(background-image\s*:\s*url\(\s*(["\']?)([^"\')\s]+)\2\s*\)\s*(?:!\s*important)?)\s*(?:;|$)/i', $body, $value)
                || self::matchTwin(html_entity_decode($value[3], ENT_QUOTES), [$row], true) === '') {
                $winnerWhy = 'sheet-rule';
                continue;
            }
            $declaration = $value[1];
        }
        if ($winnerWhy !== '') {
            $why = $winnerWhy;
            return '';
        }
        if ($declaration === '') {
            $why = 'sheet-rule';
            return '';
        }
        $count = 0;
        $left = 0;
        $renamed = self::renameDeclarations($declaration, [$row], $count, $left);
        if ($count === 0 || $left > 0 || !is_string($renamed) || stripos($renamed, '</style') !== false) {
            $why = 'sheet-rule';
            return '';
        }
        $why = '';
        return $selector . '{' . $renamed . '}';
    }

    /** The sheet's path under wp-content (no host, no query), at most 120 characters: what a receipt names a sheet by. */
    private static function sheetRelative(array $info)
    {
        $path = (string) $info['path'];
        $at = strpos($path, '/wp-content/');
        if ($at !== false) {
            return substr(substr($path, $at + strlen('/wp-content/')), 0, 120);
        }
        $disk = str_replace('\\', '/', (string) $info['disk']);
        $root = defined('WP_CONTENT_DIR') ? rtrim(str_replace('\\', '/', (string) WP_CONTENT_DIR), '/') . '/' : '';
        return substr(($root !== '' && strpos($disk, $root) === 0) ? substr($disk, strlen($root)) : basename($disk), 0, 120);
    }

    /** Per rendition file: whether an eager <img> of the document names it (markup) and whether a <style> block of the document does (css). */
    private static function documentPaints($html, array $names)
    {
        if (!self::typedOn()) {
            $out = [];
            foreach ($names as $file => $name) {
                $out[$file] = ['markup' => false, 'css' => false];
            }
            if (preg_match_all('/' . wps_rewriteLogic::IMG_TAG . '/i', $html, $imgs)) {
                foreach ($imgs[0] as $tag) {
                    if (preg_match('/\sloading\s*=\s*(["\'])lazy\1/i', $tag)) {
                        continue;
                    }
                    foreach ($names as $file => $name) {
                        if (stripos($tag, $name . '.') !== false) {
                            $out[$file]['markup'] = true;
                        }
                    }
                }
            }
            if (preg_match_all('#<style\b[^>]*>(.*?)</style>#is', $html, $styles)) {
                foreach ($styles[1] as $body) {
                    foreach ($names as $file => $name) {
                        if (stripos($body, $name . '.') !== false) {
                            $out[$file]['css'] = true;
                        }
                    }
                }
            }
            return $out;
        }
        $out = [];
        foreach ($names as $file => $name) {
            $out[$file] = ['markup' => false, 'css' => false];
        }
        if (preg_match_all('/' . wps_rewriteLogic::IMG_TAG . '/i', $html, $imgs)) {
            foreach ($imgs[0] as $tag) {
                if (preg_match('/\sloading\s*=\s*(["\'])lazy\1/i', $tag)) {
                    continue;
                }
                foreach ($names as $file => $name) {
                    if (stripos($tag, $name . '.') !== false) {
                        $out[$file]['markup'] = true;
                    }
                }
            }
        }
        if (preg_match_all('#<style\b[^>]*>(.*?)</style>|\sstyle\s*=\s*(?:"([^"]*)"|\'([^\']*)\')#is', $html, $styles, PREG_SET_ORDER)) {
            foreach ($styles as $style) {
                $body = html_entity_decode(($style[1] ?? '') . ($style[2] ?? '') . ($style[3] ?? ''), ENT_QUOTES);
                foreach ($names as $file => $name) {
                    if (stripos($body, $name . '.') !== false) {
                        $out[$file]['css'] = true;
                    }
                }
            }
        }
        return $out;
    }

    /** CSS from at most forty linked plugin-owned copies, within a four-megabyte read budget. */
    public static function ownedSheetBodies($html)
    {
        $bodies = [];
        $bytes = 0;
        foreach (self::linkedSheets($html) as $href => $tags) {
            $info = self::sheetInfo($href);
            if (!$info || !self::ourSheet($info['disk'], true) || $bytes + $info['size'] > 4194304) { continue; }
            $body = @file_get_contents($info['disk']);
            if (is_string($body)) { $bodies[] = $body; $bytes += strlen($body); }
        }
        return $bodies;
    }

    /** The stylesheet addresses the document links, each with the <link> tags that carry it (href, and data-wpc-rest and data-wpc-lf-href of a parked sheet), at most 40. */
    private static function linkedSheets($html)
    {
        $found = [];
        if (!preg_match_all('/<link\b[^>]*>/i', $html, $tags)) {
            return $found;
        }
        foreach ($tags[0] as $tag) {
            $sheet = preg_match('/\brel\s*=\s*["\']?[a-z-]*stylesheet/i', $tag)
                || (preg_match('/\brel\s*=\s*["\']?preload/i', $tag) && preg_match('/\bas\s*=\s*["\']?style/i', $tag))
                || preg_match('/\sdata-wpc-(?:rest|lf-href)\s*=/i', $tag);
            if (!$sheet) {
                continue;
            }
            foreach (['href', 'data-wpc-rest', 'data-wpc-lf-href'] as $attribute) {
                if (preg_match('/(?<![\w:-])' . preg_quote($attribute, '/') . '\s*=\s*(["\'])(.*?)\1/is', $tag, $value)) {
                    $address = html_entity_decode($value[2], ENT_QUOTES);
                    if (preg_match('/\.css(?:[?#]|$)/i', $address) && (isset($found[$address]) || count($found) < 40)) {
                        $found[$address][] = $tag;
                    }
                }
            }
        }
        return $found;
    }

    /**
     * Where a linked stylesheet is on this install: {disk, path, host, port, scheme, origin, onZone, ours, size, mtime, stem}, or null for an address that is not
     * a readable file of this site (another host, a relative address, a file that is not there or is empty or over the cap).
     */
    private static function sheetInfo($href)
    {
        $parts = function_exists('wp_parse_url') ? wp_parse_url($href) : parse_url($href);
        $path = is_array($parts) && isset($parts['path']) ? (string) $parts['path'] : '';
        $host = is_array($parts) && isset($parts['host']) ? strtolower((string) $parts['host']) : '';
        if ($path === '' || $path[0] !== '/' || strpos($path, '..') !== false || strpos($path, '/wp-') === false || ($host !== '' && !wps_ic_atf_observation::ownHost($host))) {
            return null;
        }
        $sitePath = function_exists('site_url') ? rtrim((string) parse_url((string) site_url('/'), PHP_URL_PATH), '/') : '';
        $relative = ($sitePath !== '' && strpos($path, $sitePath . '/') === 0) ? substr($path, strlen($sitePath)) : $path;
        $disk = function_exists('wpc_install_file_real') ? wpc_install_file_real(rtrim((string) ABSPATH, '/') . $relative) : rtrim((string) ABSPATH, '/') . $relative;
        if ($disk === '' || !@is_file($disk)) {
            return null;
        }
        $size = (int) @filesize($disk);
        if ($size < 1 || $size > self::LCP_BYTES_MAX) {
            return null;
        }
        $zones = [];
        foreach (['ic_cdn_zone_name', 'ic_custom_cname'] as $option) {
            $zoneHost = function_exists('get_option') ? strtolower((string) strtok((string) get_option($option), '/')) : '';
            if ($zoneHost !== '') {
                $zones[$zoneHost] = true;
            }
        }
        $stem = (string) preg_replace('/\.css$/i', '', basename($path));
        while (preg_match('/^(.+)-[0-9a-f]{10}$/', $stem, $parent)) {
            $stem = $parent[1];
        }
        $home = (array) parse_url((string) home_url());
        $scheme = isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '';
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        $origin = ($scheme !== '' ? $scheme : ($home['scheme'] ?? 'https')) . '://'
            . ($host !== '' ? $host . $port : ($home['host'] ?? '') . (isset($home['port']) ? ':' . (int) $home['port'] : ''));
        return [
            'disk' => $disk, 'path' => $path, 'host' => $host, 'size' => $size, 'mtime' => (int) @filemtime($disk), 'stem' => $stem,
            'scheme' => $scheme, 'port' => $port, 'origin' => $origin,
            'onZone' => $host !== '' && isset($zones[$host]), 'ours' => self::ourSheet($disk),
        ];
    }

    /** True for a file the plugin writes: its cache folders for combined, sidecar, used-css, processed and bg-source sheets. */
    private static function ourSheet($disk, $includeCombined = false)
    {
        $disk = str_replace('\\', '/', (string) $disk);
        $folders = [];
        foreach ([defined('WPS_IC_CRITICAL') ? WPS_IC_CRITICAL : '', defined('WPS_IC_CSS') ? WPS_IC_CSS : ''] as $folder) {
            if ($folder !== '') {
                $folders[] = rtrim(str_replace('\\', '/', (string) $folder), '/') . '/';
            }
        }
        if ($includeCombined && defined('WPS_IC_COMBINE')) {
            $folders[] = rtrim(str_replace('\\', '/', (string) WPS_IC_COMBINE), '/') . '/';
        }
        if (defined('WP_CONTENT_DIR')) {
            foreach (['wpc-bgset', 'wpc-hostfix', 'wpc-fontsheet'] as $folder) {
                $folders[] = rtrim(str_replace('\\', '/', (string) WP_CONTENT_DIR), '/') . '/cache/' . $folder . '/';
            }
        }
        foreach ($folders as $folder) {
            if (strpos($disk, $folder) === 0) {
                return true;
            }
        }
        return false;
    }

    /** The files (keys of $names) whose rendition name the sheet's bytes carry as `<name>.`; remembered under the sheet's path, size and time. */
    private static function sheetNames(array $info, array $names)
    {
        static $memo = [];
        $key = md5($info['disk'] . '|' . $info['mtime'] . '|' . $info['size'] . '|' . (self::typedOn() ? json_encode($names) : implode(',', $names)));
        if (!isset($memo[$key])) {
            $known = function_exists('get_transient') ? get_transient('wpc_heroset_n_' . $key) : false;
            if (is_array($known)) {
                $memo[$key] = $known;
            } else {
                $css = (string) @file_get_contents($info['disk']);
                $memo[$key] = [];
                foreach ($names as $file => $name) {
                    if (strpos($css, $name . '.') !== false) {
                        $memo[$key][] = $file;
                    }
                }
                if (function_exists('set_transient')) {
                    set_transient('wpc_heroset_n_' . $key, $memo[$key], DAY_IN_SECONDS);
                }
            }
        }
        return $memo[$key];
    }

    /**
     * The copy of one of our sheets with the renditions in $rows renamed inside it: {name, url}, or null with $why. The copy lives in the content-addressed store under cache/wp-cio/css as
     * `<sheet>.hero-<12 hex>.css`; the 12 hex are the hash of the sheet's path, size and time and of the file name and sha256 of every receipt the copy renames, so a sheet
     * that changes or a receipt that comes or goes names another copy, and an existing copy is the proof its build passed. A copy is made only when every use of a renamed
     * rendition in the sheet is a background declaration (renameDeclarations() leaves none behind) and every reference of the sheet can be rebased to where the copy is served.
     */
    private static function sheetCopy(array $info, $href, $tag, array $rows, &$why)
    {
        $why = '';
        if (!class_exists('wps_cdn_rewrite') || !method_exists('wps_cdn_rewrite', 'wpc_rebase_css_refs') || !defined('WPS_IC_CSS') || !function_exists('content_url')) {
            $why = 'writer';
            return null;
        }
        if (preg_match('/^[A-Za-z0-9_.-]+$/', $info['stem']) !== 1) {
            $why = 'name';
            return null;
        }
        $shas = [];
        foreach ($rows as $file => $row) {
            $shas[] = $file . ':' . $row['sha'];
        }
        sort($shas);
        $key = md5(implode('|', self::typedOn()
            ? [$info['disk'], $info['mtime'], $info['size'], $info['origin'], implode(',', $shas), 'typed-background']
            : [$info['disk'], $info['mtime'], $info['size'], implode(',', $shas), 'hero1']));
        $name = $info['stem'] . '.hero-' . substr($key, 0, 12) . '.css';
        $url = self::copyUrl($info, $name, $href);
        if ($url === '') {
            $why = 'url';
            return null;
        }
        $dir = rtrim((string) WPS_IC_CSS, '/');
        $file = $dir . '/' . $name;
        clearstatcache(true, $file);
        if (@is_file($file) && (int) @filesize($file) > 0) {
            if (time() - (int) @filemtime($file) > 86400) {
                @touch($file);
            }
            return ['name' => $name, 'url' => $url];
        }
        if (function_exists('wpc_tag_pins_integrity') && wpc_tag_pins_integrity($tag)) {
            $why = 'integrity';
            return null;
        }
        $css = (string) @file_get_contents($info['disk']);
        if ($css === '') {
            $why = 'read';
            return null;
        }
        $origin = self::typedOn() ? $info['origin'] : ($info['scheme'] !== '' ? $info['scheme'] : 'https') . '://'
            . ($info['host'] !== '' ? $info['host'] : strtolower((string) parse_url((string) home_url(), PHP_URL_HOST)));
        $based = wps_cdn_rewrite::wpc_rebase_css_refs($css, $info['path'], $origin);
        if (!is_string($based)) {
            $why = 'rebase';
            return null;
        }
        $count = 0;
        $left = 0;
        $renamed = self::renameDeclarations($based, $rows, $count, $left);
        if ($count === 0 || $left > 0) {
            $why = $count === 0 ? 'unrenamed' : 'residual';
            return null;
        }
        if (!@is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $tmp = $file . '.tmp.' . getmypid() . '.' . substr(md5(uniqid('', true)), 0, 8);
        if (!function_exists('wpc_fs_put') || wpc_fs_put($tmp, $renamed) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            $why = 'write';
            return null;
        }
        if (function_exists('wpc_processed_copy_gc_schedule')) {
            wpc_processed_copy_gc_schedule(time() + 14 * 86400 + 600);
        }
        return ['name' => $name, 'url' => $url];
    }

    /** The address the copy is linked at, in the form the sheet was linked in: the zone's or the site's host (with the sheet's scheme) or a root-relative path. */
    private static function copyUrl(array $info, $name, $href)
    {
        $copy = (string) content_url('cache/wp-cio/css/' . $name);
        $path = (string) parse_url($copy, PHP_URL_PATH);
        if ($path === '') {
            return '';
        }
        if ($info['host'] === '') {
            return $path;
        }
        return ($info['scheme'] !== '' ? $info['scheme'] . ':' : '') . '//' . $info['host'] . (self::typedOn() ? $info['port'] : '') . $path;
    }

    /** $html with the sheet addresses of $swaps (href, data-wpc-rest, data-wpc-lf-href of a <link>) pointing at their copies. */
    private static function swapSheets($html, array $swaps, array &$stats)
    {
        if ($swaps === []) {
            return $html;
        }
        $out = preg_replace_callback('/<link\b[^>]*>/i', static function ($link) use ($swaps, &$stats) {
            $changed = 0;
            $new = preg_replace_callback('/(?<![\w:-])(href|data-wpc-rest|data-wpc-lf-href)(\s*=\s*)(["\'])(.*?)\3/is', static function ($attr) use ($swaps, &$changed) {
                $value = html_entity_decode($attr[4], ENT_QUOTES);
                if (!isset($swaps[$value])) {
                    return $attr[0];
                }
                $changed++;
                return $attr[1] . $attr[2] . $attr[3] . self::encode($swaps[$value]) . $attr[3];
            }, $link[0]);
            if (!is_string($new) || $changed === 0) {
                return $link[0];
            }
            $stats['sheets'] += $changed;
            return $new;
        }, $html);
        return is_string($out) ? $out : $html;
    }

    /**
     * The twin of $address when it is a plain spelling of one of the renditions in $rows on the zone or the site's host, else ''.
     * A /u: wrapper or a /w:N/ transform is another file; an address that already is the twin is not renamed.
     */
    private static function matchTwin($address, array $rows, $includingTwin = false)
    {
        $foreignTwin = self::foreignTwin($address, $rows, $includingTwin);
        if ($foreignTwin !== null) {
            return $foreignTwin;
        }
        $plannedTwin = self::planTwin($address, $rows, $includingTwin);
        if ($plannedTwin !== null) {
            return $plannedTwin;
        }
        $parts = self::plainParts($address);
        if ($parts === null) {
            return '';
        }
        $address = trim((string) $address);
        if (!self::typedOn()) {
            foreach ($rows as $row) {
                if (!empty($row['foreign']) || !empty($row['swap']) || !wps_ic_image_preload_set::sameRendition($address, $row['twin'])) {
                    continue;
                }
                $twin = wp_parse_url($row['twin']);
                if (strcasecmp((string) $parts['host'], (string) $twin['host']) === 0 && (string) $parts['path'] === (string) $twin['path']) {
                    return '';
                }
                return (string) $row['twin'];
            }
            return '';
        }
        foreach ($rows as $row) {
            if (!empty($row['foreign']) || !empty($row['swap'])) {
                continue;
            }
            if (!wps_ic_image_preload_set::sameRendition($address, $row['twin'])
                && !(isset($row['width'], $row['res']['twin_url']) && wps_ic_image_preload_set::sameRendition($address, $row['res']['twin_url']))) {
                continue;
            }
            if (!$includingTwin && $address === (string) $row['twin']) {
                return '';
            }
            return (string) $row['twin'];
        }
        return '';
    }

    /** Rename proven list members in place, preserving every original candidate and descriptor. */
    private static function renameList($list, array $rows, &$count)
    {
        $responsive = self::typedOn() && self::scanned(preg_match('/\s+\d+(?:\.\d+)?[wx](?:\s*,|\s*$)/', (string) $list));
        return wpc_srcset_map(html_entity_decode((string) $list, ENT_QUOTES), static function ($candidate) use ($rows, &$count, $responsive) {
            $twin = self::matchTwin($candidate, $rows);
            if ($twin === '' || ($responsive && !self::swapOwns($twin, $rows) && !wps_ic_image_preload_set::sameRendition($candidate, $twin))) {
                return $candidate;
            }
            $count++;
            return $twin;
        });
    }

    private static function encode($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    }

    /** An element's own HTML attribute, case-insensitive and entity-decoded, through the shared tag reader. */
    private static function attribute($tag, $name)
    {
        foreach (wps_rewriteLogic::tagAttributes($tag) as $attribute) {
            if (strcasecmp($attribute['name'], $name) === 0 && $attribute['raw'] !== null) {
                return html_entity_decode((string) $attribute['raw'], ENT_QUOTES);
            }
        }
        return null;
    }

    /** A complete typed candidate set whose own AVIF receipts hold, preserving every descriptor; empty when any proof is absent. */
    private static function provenList($list, array $rows)
    {
        $entries = [];
        foreach (wpc_srcset_parse(html_entity_decode((string) $list, ENT_QUOTES)) as $entry) {
            $twin = self::matchTwin($entry[0], $rows, true);
            if ($twin === '' || ($entry[1] !== '' && !self::swapOwns($twin, $rows) && !wps_ic_image_preload_set::sameRendition($entry[0], $twin))) {
                return '';
            }
            $entries[] = $twin . ($entry[1] !== '' ? ' ' . $entry[1] : '');
        }
        return implode(', ', $entries);
    }

    /** A non-AVIF fallback for an already-swapped address: its source sibling, or the attachment source when that rendition exists only as AVIF. */
    private static function fallbackFor($address, array $rows)
    {
        if (!self::scanned(preg_match('/\.avif$/i', (string) parse_url($address, PHP_URL_PATH)))) {
            return $address;
        }
        $twin = self::matchTwin($address, $rows, true);
        foreach ($rows as $row) {
            if ($twin === (string) $row['twin'] && isset($row['res']['ext'])) {
                if (isset($row['res']['twin_abs']) && !@is_file((string) self::scanned(preg_replace('/\.avif$/', '.' . $row['res']['ext'], $row['res']['twin_abs'])))) {
                    $meta = wp_get_attachment_metadata((int) $row['res']['id']);
                    $upload = wp_get_upload_dir();
                    $file = is_array($meta) && isset($meta['file']) ? (string) $meta['file'] : '';
                    if ($file !== '' && strpos($file, '..') === false && self::scanned(preg_match('/\.(?:jpe?g|png|webp)$/i', $file))
                        && !empty($upload['basedir']) && !empty($upload['baseurl']) && @is_file(rtrim($upload['basedir'], '/') . '/' . $file)) {
                        return rtrim($upload['baseurl'], '/') . '/' . implode('/', array_map('rawurlencode', explode('/', $file)));
                    }
                }
                return (string) self::scanned(preg_replace('/\.avif$/', '.' . $row['res']['ext'], isset($row['width'], $row['res']['twin_url']) ? $row['res']['twin_url'] : $twin));
            }
        }
        return $address;
    }

    /** The type of the copies a candidate list names: image/webp when every one is a .webp, image/avif when none is, '' when the list mixes the two. */
    private static function listType($list)
    {
        $webp = 0;
        $entries = wpc_srcset_parse((string) $list);
        foreach ($entries as $entry) {
            $webp += preg_match('/\.webp$/i', (string) parse_url($entry[0], PHP_URL_PATH)) ? 1 : 0;
        }
        return $webp === 0 ? 'image/avif' : ($webp === count($entries) ? 'image/webp' : '');
    }

    /** The typed source of an eager image, using only proven candidates and preserving their descriptors and sizes. */
    private static function imageSource($tag, array $rows)
    {
        if (self::scanned(preg_match('/\sloading\s*=\s*(["\'])lazy\1/i', $tag)) || stripos($tag, 'data-wpc-qw-src') !== false) {
            return '';
        }
        $src = self::attribute($tag, 'src');
        if ($src === null || stripos($src, 'data:') === 0) {
            return '';
        }
        $list = self::attribute($tag, 'srcset');
        $entries = self::provenList($list !== null && $list !== '' ? $list : $src, $rows);
        if ($entries === '') {
            return '';
        }
        $type = self::listType($entries);
        if ($type === '') {
            return '';
        }
        $sizes = self::attribute($tag, 'sizes');
        $sourceSizes = $sizes !== null ? ' sizes="' . self::encode($sizes) . '"' : '';
        return '<source type="' . $type . '" srcset="' . self::encode($entries) . '"'
            . wps_rewriteLogic::picture_source_sizes($sourceSizes, $entries, $src, (string) self::attribute($tag, 'class'), (string) $list) . '>';
    }

    /** Eager fallback attributes retain their original format when an earlier writer already chose AVIF. */
    private static function fallbackImage($tag, array $rows)
    {
        return wps_rewriteLogic::editMasked($tag, static function ($own) use ($rows) {
            $out = self::scanned(preg_replace_callback('/(\s(?:src|srcset)\s*=\s*)(["\'])(.*?)\2/is', static function ($attr) use ($rows) {
                $list = wpc_srcset_map(html_entity_decode($attr[3], ENT_QUOTES), static function ($url) use ($rows) {
                    return self::fallbackFor($url, $rows);
                });
                return $list === html_entity_decode($attr[3], ENT_QUOTES) ? $attr[0] : $attr[1] . $attr[2] . self::encode($list) . $attr[2];
            }, $own));
            return is_string($out) ? $out : $own;
        });
    }

    /** A proven AVIF arm with the media, sizes and dimensions of the picture source it precedes. */
    private static function pictureSource($tag, array $rows, $img)
    {
        $list = self::provenList((string) self::attribute($tag, 'srcset'), $rows);
        $type = $list === '' ? '' : self::listType($list);
        if ($type === '') {
            return '';
        }
        $source = '<source type="' . $type . '" srcset="' . self::encode($list) . '"';
        foreach (['media', 'sizes', 'width', 'height'] as $name) {
            $value = self::attribute($tag, $name);
            if ($value !== null) {
                $source .= ' ' . $name . '="' . self::encode($value) . '"';
            }
        }
        return $source . '>';
    }

    /** <picture> blocks are lifted out of the document (placeholders in $pictures) after their AVIF arms are renamed, so the <img> inside stays the arm-less fallback it is. */
    /** The rows a picture or a background may name: with hero_land_disk_shapes at 0, a twin landed on disk proof alone without a known AVIF type is left to the <img>. */
    private static function shapesNarrow()
    {
        $cohorts = function_exists('wpc_policy_get') ? wpc_policy_get('cohorts', []) : [];
        return is_array($cohorts) && array_key_exists('hero_land_disk_shapes', $cohorts) && (int) $cohorts['hero_land_disk_shapes'] === 0;
    }

    private static function shapeRows(array $rows)
    {
        if (!self::shapesNarrow()) {
            return $rows;
        }
        foreach ($rows as $at => $row) {
            if (($row['pv'] ?? '') === 'disk') {
                unset($rows[$at]);
            }
        }
        return $rows;
    }

    private static function renamePictures($html, array $rows, array &$stats, &$pictures)
    {
        $rows = self::shapeRows($rows);
        $pictures = [];
        $out = self::scanned(preg_replace_callback('#<picture\b[^>]*>.*?</picture\s*>#is', static function ($block) use ($rows, &$stats, &$pictures) {
            $at = count($pictures);
            $pictures[$at] = self::guarded($block[0], true, $rows, $stats, static function (array $rows, array &$stats) use ($block) {
                $text = self::scanned(preg_replace_callback('/' . wps_rewriteLogic::openTag('source') . '/i', static function ($source) use ($rows, &$stats) {
                    return wps_rewriteLogic::editMasked($source[0], static function ($tag) use ($rows, &$stats) {
                        if (!self::scanned(preg_match('/\stype\s*=\s*(["\'])image\/avif\1/i', $tag))) {
                            return $tag;
                        }
                        $new = self::scanned(preg_replace_callback('/(\ssrcset\s*=\s*)(["\'])(.*?)\2/is', static function ($attr) use ($rows, &$stats) {
                            $count = 0;
                            $list = self::renameList($attr[3], $rows, $count);
                            if ($count === 0) {
                                return $attr[0];
                            }
                            $stats['sources'] += $count;
                            return $attr[1] . '"' . self::encode($list) . '"';
                        }, $tag));
                        return is_string($new) ? $new : $tag;
                    });
                }, $block[0]));
                return is_string($text) ? $text : $block[0];
            });
            return "\x01P" . $at . "\x02";
        }, $html));
        return is_string($out) ? $out : $html;
    }

    private static function renameTypedPictures($html, array $rows, array &$stats, &$pictures)
    {
        $rows = self::shapeRows($rows);
        $pictures = [];
        $out = self::scanned(preg_replace_callback('#<picture\b[^>]*>.*?</picture\s*>#is', static function ($block) use ($rows, &$stats, &$pictures) {
            $at = count($pictures);
            $pictures[$at] = self::guarded($block[0], true, $rows, $stats, static function (array $rows, array &$stats) use ($block) {
                $avifMedia = [];
                $imgTag = self::scanned(preg_match('/' . wps_rewriteLogic::IMG_TAG . '/i', $block[0], $fallback)) ? $fallback[0] : '';
                $text = self::scanned(preg_replace_callback('/' . wps_rewriteLogic::openTag('source') . '/i', static function ($source) use ($rows, &$stats, &$avifMedia) {
                    return wps_rewriteLogic::editMasked($source[0], static function ($tag) use ($rows, &$stats, &$avifMedia) {
                        if (strtolower((string) self::attribute($tag, 'type')) !== 'image/avif') {
                            return $tag;
                        }
                        $media = trim((string) self::attribute($tag, 'media'));
                        $avifMedia[strtolower($media) === 'all' ? '' : $media] = true;
                        $new = self::scanned(preg_replace_callback('/(\ssrcset\s*=\s*)(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/is', static function ($attr) use ($rows, &$stats) {
                            $value = isset($attr[4]) ? $attr[4] : (isset($attr[3]) ? $attr[3] : $attr[2]);
                            $count = 0;
                            $list = self::provenList($value, $rows) ?: self::renameList($value, $rows, $count);
                            if ($count === 0 && $list === html_entity_decode($value, ENT_QUOTES)) {
                                return $attr[0];
                            }
                            $stats['sources']++;
                            return $attr[1] . '"' . self::encode($list) . '"';
                        }, $tag));
                        return is_string($new) ? $new : $tag;
                    });
                }, $block[0]));
                if (is_string($text)) {
                    $text = self::scanned(preg_replace_callback('/' . wps_rewriteLogic::openTag('source') . '/i', static function ($source) use ($rows, &$stats, &$avifMedia, $imgTag) {
                        $media = trim((string) self::attribute($source[0], 'media'));
                        $key = strtolower($media) === 'all' ? '' : $media;
                        if (isset($avifMedia[$key]) || strtolower((string) self::attribute($source[0], 'type')) === 'image/avif') {
                            return $source[0];
                        }
                        $arm = self::pictureSource($source[0], $rows, $imgTag);
                        if ($arm === '') {
                            return $source[0];
                        }
                        $avifMedia[$key] = true;
                        $named = static function ($tag) {
                            return array_map(static function ($entry) {
                                return [$entry[0], $entry[1]];
                            }, wpc_srcset_parse((string) self::attribute($tag, 'srcset')));
                        };
                        if (strtolower((string) self::attribute($source[0], 'type')) === 'image/webp' && $named($arm) === $named($source[0])) {
                            return $source[0];
                        }
                        $stats['sources']++;
                        return $arm . $source[0];
                    }, $text));
                    if (is_string($text) && !isset($avifMedia['']) && self::scanned(preg_match('/' . wps_rewriteLogic::IMG_TAG . '/i', $text, $img))) {
                        $arm = self::imageSource($img[0], $rows);
                        if ($arm !== '') {
                            $text = str_replace($img[0], $arm . $img[0], $text);
                            $stats['sources']++;
                        }
                    }
                    $text = is_string($text) ? self::scanned(preg_replace_callback('/' . wps_rewriteLogic::IMG_TAG . '/i', static function ($img) use ($rows, &$stats) {
                        $fallback = self::fallbackImage($img[0], $rows);
                        if ($fallback !== $img[0]) {
                            $stats['imgs']++;
                        }
                        return $fallback;
                    }, $text)) : null;
                }
                return is_string($text) ? $text : $block[0];
            });
            return "\x01P" . $at . "\x02";
        }, $html));
        return is_string($out) ? $out : $html;
    }

    private static function renamePreloads($html, array $rows, array &$stats)
    {
        if (self::shapesNarrow()) {
            foreach ($rows as $at => $row) {
                if (($row['pv'] ?? '') === 'disk') {
                    $probe = ['imgs' => 0];
                    self::renameImages($html, [$at => $row], $probe);
                    if ($probe['imgs'] === 0) {
                        unset($rows[$at]);
                    }
                }
            }
        }
        $out = preg_replace_callback('/<link\b[^>]*>/i', static function ($link) use ($rows, &$stats) {
            $tag = $link[0];
            if (!preg_match('/\brel\s*=\s*(["\']?)preload\1/i', $tag) || !preg_match('/\bas\s*=\s*(["\']?)image\1/i', $tag)) {
                return $tag;
            }
            $count = 0;
            $new = preg_replace_callback('/(?<![\w:.-])(href|imagesrcset)(\s*=\s*)(["\'])(.*?)\3/is', static function ($attr) use ($rows, &$count) {
                $changed = 0;
                $list = self::renameList($attr[4], $rows, $changed);
                if ($changed === 0) {
                    return $attr[0];
                }
                $count += $changed;
                return $attr[1] . $attr[2] . $attr[3] . self::encode($list) . $attr[3];
            }, $tag);
            if (!is_string($new) || $count === 0) {
                return $tag;
            }
            $stats['preloads'] += $count;
            if (!preg_match('/\stype\s*=/i', $new)) {
                $new = preg_replace('/^<link\b/i', '<link type="image/avif"', $new, 1);
            }
            return is_string($new) ? $new : $tag;
        }, $html);
        return is_string($out) ? $out : $html;
    }

    private static function renameTypedPreloads($html, array $rows, array &$stats)
    {
        $out = preg_replace_callback('/<link\b[^>]*>/i', static function ($link) use ($rows, &$stats) {
            $tag = $link[0];
            if (!preg_match('/\brel\s*=\s*(["\']?)preload\1/i', $tag) || !preg_match('/\bas\s*=\s*(["\']?)image\1/i', $tag)) {
                return $tag;
            }
            $count = 0;
            $new = preg_replace_callback('/(?<![\w:.-])(href|imagesrcset)(\s*=\s*)(["\'])(.*?)\3/is', static function ($attr) use ($rows, &$count) {
                if (strtolower($attr[1]) === 'imagesrcset') {
                    $list = self::provenList($attr[4], $rows);
                    if ($list !== '') {
                        $count++;
                        return $attr[1] . $attr[2] . $attr[3] . self::encode($list) . $attr[3];
                    }
                    $changed = 0;
                    $list = self::renameList($attr[4], $rows, $changed);
                    if ($changed > 0) {
                        $count += $changed;
                        return $attr[1] . $attr[2] . $attr[3] . self::encode($list) . $attr[3];
                    }
                    return $attr[0];
                }
                $changed = 0;
                $list = wpc_srcset_map(html_entity_decode($attr[4], ENT_QUOTES), static function ($address) use ($rows, &$changed) {
                    $twin = self::matchTwin($address, $rows, true);
                    if ($twin === '') {
                        return $address;
                    }
                    $changed++;
                    return $twin;
                });
                if ($changed === 0) {
                    return $attr[0];
                }
                $count += $changed;
                return $attr[1] . $attr[2] . $attr[3] . self::encode($list) . $attr[3];
            }, $tag);
            if (!is_string($new) || $count === 0) {
                return $tag;
            }
            $stats['preloads'] += $count;
            if (preg_match('/\stype\s*=/i', $new)) {
                $new = preg_replace('/(\stype\s*=\s*)(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '$1"image/avif"', $new, 1);
            } else {
                $new = preg_replace('/^<link\b/i', '<link type="image/avif"', $new, 1);
            }
            return is_string($new) ? $new : $tag;
        }, $html);
        return is_string($out) ? $out : $html;
    }

    private static function renameImages($html, array $rows, array &$stats, $slideAt = -1)
    {
        $fallback = "this.onerror=null;this.removeAttribute('srcset');this.src=this.getAttribute('data-wpc-fb');";
        $seen = 0;
        $out = self::scanned(preg_replace_callback('/' . wps_rewriteLogic::IMG_TAG . '/i', static function ($img) use ($rows, &$stats, $fallback, $slideAt, &$seen) {
            $slide = $slideAt >= 0 && $seen++ === $slideAt;
            return self::guarded($img[0], false, $rows, $stats, static function (array $rows, array &$stats) use ($img, $fallback, $slide) {
                return wps_rewriteLogic::editMasked($img[0], static function ($tag) use ($rows, &$stats, $fallback, $slide) {
                    if ((!$slide && self::scanned(preg_match('/\sloading\s*=\s*(["\'])lazy\1/i', $tag))) || stripos($tag, 'data-wpc-qw-src') !== false) {
                        return $tag;
                    }
                    $count = 0;
                    $new = self::scanned(preg_replace_callback($slide ? '/(\s(?:data-)?(?:src|srcset)\s*=\s*)(["\'])(.*?)\2/is' : '/(\s(?:src|srcset)\s*=\s*)(["\'])(.*?)\2/is', static function ($attr) use ($rows, &$count) {
                        $changed = 0;
                        $list = self::renameList($attr[3], $rows, $changed);
                        if ($changed === 0) {
                            return $attr[0];
                        }
                        $count += $changed;
                        return $attr[1] . '"' . self::encode($list) . '"';
                    }, $tag));
                    if (!is_string($new) || $count === 0) {
                        return $tag;
                    }
                    $stats['imgs'] += $count;
                    $was = self::scanned(preg_match('/\ssrc\s*=\s*(["\'])(.*?)\1/is', $tag, $src)) ? html_entity_decode($src[2], ENT_QUOTES) : '';
                    if ($slide && ($was === '' || stripos($was, 'data:') === 0) && self::scanned(preg_match('/\sdata-src\s*=\s*(["\'])(.*?)\1/is', $tag, $lazy))) {
                        $was = html_entity_decode($lazy[2], ENT_QUOTES);
                    }
                    if ($was !== '' && stripos($was, 'data:') !== 0 && stripos($new, ' onerror=') === false && stripos($new, ' data-wpc-fb=') === false) {
                        $new = self::scanned(preg_replace('/^<img\b/i', '<img data-wpc-fb="' . self::encode($was) . '" onerror="' . $fallback . '"', $new, 1));
                    }
                    return is_string($new) ? $new : $tag;
                });
            });
        }, $html));
        return is_string($out) ? $out : $html;
    }

    private static function renameTypedImages($html, array $rows, array &$stats, $slideAt = -1)
    {
        wps_ic_picture_wrap::scan($html);
        $seen = 0;
        $out = self::scanned(preg_replace_callback('/' . wps_rewriteLogic::IMG_TAG . '/i', static function ($img) use ($rows, &$stats, $slideAt, &$seen) {
            $wrapBlocked = wps_ic_picture_wrap::blocks($img[0]);
            $slide = $slideAt >= 0 && $seen++ === $slideAt;
            return self::guarded($img[0], false, $rows, $stats, static function (array $rows, array &$stats) use ($img, $wrapBlocked, $slide) {
                return wps_rewriteLogic::editMasked($img[0], static function ($tag) use ($rows, &$stats, $wrapBlocked, $slide) {
                    $source = $wrapBlocked ? '' : self::imageSource($tag, $rows);
                    if ($source === '') {
                        return self::renameImages($tag, $rows, $stats, $slide ? 0 : -1);
                    }
                    $stats['imgs']++;
                    return '<picture class="wpc-picture">' . $source . self::fallbackImage($tag, $rows) . '</picture>';
                });
            });
        }, $html));
        wps_ic_picture_wrap::release();
        return is_string($out) ? $out : $html;
    }

    /** The position, among the document's <img> tags, of the first <img> of the first .swiper-slide that is not a loop clone; -1 when there is none. */
    private static function sliderSlideImage($html)
    {
        $html = (string) $html;
        if (stripos($html, 'swiper-slide') === false) {
            return -1;
        }
        $visible = preg_replace_callback('#<!--.*?(?:-->|$)|<(script|style|template|noscript|textarea)\b[^>]*>.*?</\1\s*>#is', static function ($m) {
            return str_repeat(' ', strlen($m[0]));
        }, $html);
        if (!is_string($visible)) {
            return -1;
        }
        preg_match_all('/' . wps_rewriteLogic::openTag('[a-z][a-z0-9:-]*') . '/i', $visible, $tags, PREG_OFFSET_CAPTURE);
        $start = -1;
        $end = PHP_INT_MAX;
        foreach ($tags[0] as $tag) {
            if (stripos($tag[0], 'swiper-slide') === false) {
                continue;
            }
            $words = preg_split('/\s+/', trim((string) self::attribute($tag[0], 'class')));
            if (!in_array('swiper-slide', $words, true)) {
                continue;
            }
            if ($start >= 0) {
                $end = $tag[1];
                break;
            }
            if (!in_array('swiper-slide-duplicate', $words, true)) {
                $start = $tag[1];
            }
        }
        if ($start < 0) {
            return -1;
        }
        $first = -1;
        preg_match_all('/' . wps_rewriteLogic::IMG_TAG . '/i', $visible, $inside, PREG_OFFSET_CAPTURE);
        foreach ($inside[0] as $img) {
            if ($img[1] > $start && $img[1] < $end) {
                $first = $img[1];
                break;
            }
        }
        if ($first < 0) {
            return -1;
        }
        preg_match_all('/' . wps_rewriteLogic::IMG_TAG . '/i', $html, $all, PREG_OFFSET_CAPTURE);
        foreach ($all[0] as $n => $img) {
            if ($img[1] === $first) {
                return $n;
            }
        }
        return -1;
    }

    /** Stashed Slider Revolution 7 modules whose first slide's image (wps_rewriteLogic::slider_sr7_first_slide) a hero row names, with that slide's reference renamed to the twin; $count counts the references renamed. */
    private static function renameSliderModules(array $modules, array $rows, &$count)
    {
        $count = 0;
        $renamed = [];
        foreach ($modules as $key => $module) {
            $renamed[$key] = $module;
            if (!is_string($module) || stripos($module, 'SR7.JSON') === false) {
                continue;
            }
            $out = preg_replace_callback('#(<script\b(?![^>]*\bsrc\s*=)[^>]*>)(.*?)(</script>)#is', static function ($script) use ($rows, &$count) {
                $span = null;
                $src = wps_rewriteLogic::slider_sr7_first_slide($script[2], $span);
                if (!is_string($src) || $src === '' || !is_array($span)) {
                    return $script[0];
                }
                $twin = self::matchTwin($src, $rows);
                $upload = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
                if ($twin === '' || !is_array($upload) || empty($upload['baseurl']) || empty($upload['basedir']) || !empty($upload['error'])) {
                    return $script[0];
                }
                $prefix = rtrim((string) $upload['baseurl'], '/') . '/';
                $twin = '';
                foreach ($rows as $row) {
                    $ext = strtolower((string) ($row['res']['ext'] ?? ''));
                    $same = in_array($ext, ['jpg', 'jpeg', 'png'], true) ? (string) preg_replace('/\.avif$/i', '.' . $ext, (string) $row['twin']) : '';
                    if ($same !== '' && $same !== (string) $row['twin'] && $same !== $src && self::matchTwin($src, [$row]) === (string) $row['twin'] && strpos($same, $prefix) === 0
                        && @is_file(rtrim((string) $upload['basedir'], '/') . '/' . rawurldecode(substr($same, strlen($prefix))))) {
                        $twin = $same;
                        break;
                    }
                }
                if ($twin === '') {
                    return $script[0];
                }
                $hits = 0;
                $slide = str_replace(['"' . $src . '"', '"' . str_replace('/', '\\/', $src) . '"'], ['"' . $twin . '"', '"' . str_replace('/', '\\/', $twin) . '"'], substr($script[2], $span[0], $span[1]), $hits);
                if ($hits === 0) {
                    return $script[0];
                }
                $count += $hits;
                return $script[1] . substr($script[2], 0, $span[0]) . $slide . substr($script[2], $span[0] + $span[1]) . $script[3];
            }, $module);
            if (is_string($out)) {
                $renamed[$key] = $out;
            }
        }
        return $renamed;
    }

    private static function renameCss($html, array $rows, array &$stats)
    {
        $rows = self::shapeRows($rows);
        $names = [];
        foreach ($rows as $row) {
            $names[] = (string) $row['res']['name'];
        }
        $has = static function ($text) use ($names) {
            foreach ($names as $name) {
                if (stripos((string) $text, $name) !== false) {
                    return true;
                }
            }
            return false;
        };
        $out = preg_replace_callback('#(<style\b[^>]*>)(.*?)(</style>)#is', static function ($block) use ($rows, &$stats, $has) {
            if (!$has($block[2])) {
                return $block[0];
            }
            $count = 0;
            $css = self::renameDeclarations($block[2], $rows, $count, $stats['left']);
            $stats['css'] += $count;
            return $block[1] . $css . $block[3];
        }, $html);
        if (!is_string($out)) {
            return $html;
        }
        $out = preg_replace_callback('/(\sstyle\s*=\s*)(?:"([^"<>]*)"|\'([^\'<>]*)\')/i', static function ($attr) use ($rows, &$stats, $has) {
            $quote = (isset($attr[3]) && $attr[3] !== '') ? "'" : '"';
            $value = html_entity_decode(isset($attr[3]) && $attr[3] !== '' ? $attr[3] : $attr[2], ENT_QUOTES);
            if (!$has($value)) {
                return $attr[0];
            }
            $count = 0;
            $css = self::renameDeclarations($value, $rows, $count, $stats['left']);
            if ($count === 0) {
                return $attr[0];
            }
            $stats['attrs'] += $count;
            return $attr[1] . $quote . self::encode($css) . $quote;
        }, $out);
        return is_string($out) ? $out : $html;
    }

    private static function renameTypedCss($html, array $rows, array &$stats)
    {
        $rows = self::shapeRows($rows);
        $names = [];
        foreach ($rows as $row) {
            $names[] = (string) $row['res']['name'];
        }
        $has = static function ($text) use ($names) {
            foreach ($names as $name) {
                if (stripos((string) $text, $name) !== false) {
                    return true;
                }
            }
            return false;
        };
        $out = preg_replace_callback('#(<style\b[^>]*>)(.*?)(</style>)#is', static function ($block) use ($rows, &$stats, $has) {
            if (!$has($block[2])) {
                return $block[0];
            }
            $count = 0;
            $css = self::renameDeclarations($block[2], $rows, $count, $stats['left']);
            $stats['css'] += $count;
            return $block[1] . $css . $block[3];
        }, $html);
        if (!is_string($out)) {
            return $html;
        }
        $out = preg_replace_callback('/' . wps_rewriteLogic::openTag('[a-z][a-z0-9:-]*') . '/i', static function ($element) use ($rows, &$stats, $has) {
            return wps_rewriteLogic::editMasked($element[0], static function ($tag) use ($rows, &$stats, $has) {
                $out = preg_replace_callback('/(\sstyle\s*=\s*)(?:"([^"<>]*)"|\'([^\'<>]*)\')/i', static function ($attr) use ($rows, &$stats, $has) {
                    $quote = (isset($attr[3]) && $attr[3] !== '') ? "'" : '"';
                    $value = html_entity_decode(isset($attr[3]) && $attr[3] !== '' ? $attr[3] : $attr[2], ENT_QUOTES);
                    if (!$has($value)) {
                        return $attr[0];
                    }
                    $count = 0;
                    $css = self::renameDeclarations($value, $rows, $count, $stats['left']);
                    if ($count === 0) {
                        return $attr[0];
                    }
                    $stats['attrs'] += $count;
                    return $attr[1] . $quote . self::encode($css) . $quote;
                }, $tag);
                return is_string($out) ? $out : $tag;
            });
        }, $out);
        return is_string($out) ? $out : $html;
    }

    /**
     * $css with each background declaration that names a renamed address followed by the same declaration with that url() as
     * image-set(url(twin) type("image/avif"), url(old)); existing sets are retargeted in place and a fallback already swapped to AVIF regains its source format.
     * $count counts the declarations and typed arms confirmed or changed.
     */
    private static function renameDeclarations($css, array $rows, &$count, &$left = 0)
    {
        $rows = self::shapeRows($rows);
        if (self::typedOn()) {
            return self::renameTypedDeclarations($css, $rows, $count, $left);
        }
        $saved = [];
        $protected = preg_replace_callback('/url\(\s*(?:"[^"]*"|\'[^\']*\'|[^)]*)\)|"[^"]*"|\'[^\']*\'/i', static function ($m) use (&$saved) {
            $saved[] = $m[0];
            return "\x01" . (count($saved) - 1) . "\x02";
        }, (string) $css);
        if (!is_string($protected)) {
            return $css;
        }
        $restore = static function ($text) use (&$saved) {
            return preg_replace_callback('/\x01(\d+)\x02/', static function ($m) use (&$saved) {
                return $saved[(int) $m[1]];
            }, $text);
        };
        $tokens = preg_split('/([{};])/', $protected, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = '';
        foreach ($tokens as $token) {
            if ($token === '{' || $token === '}' || $token === ';' || strpos($token, "\x01") === false) {
                $out .= $token;
                continue;
            }
            if (!preg_match('/^\s*(?:-webkit-)?background(?:-image)?\s*:/i', $token)) {
                if (preg_match_all('/\x01(\d+)\x02/', $token, $holders)) {
                    foreach ($holders[1] as $holder) {
                        if (preg_match('/^url\(\s*(["\']?)(.*?)\1\s*\)$/is', $saved[(int) $holder], $url) && self::matchTwin(html_entity_decode($url[2], ENT_QUOTES), $rows) !== '') {
                            $left++;
                        }
                    }
                }
                $out .= $token;
                continue;
            }
            $changed = 0;
            $text = $restore($token);
            if (stripos($text, 'image-set(') !== false) {
                $renamed = preg_replace_callback('/(url\(\s*)(["\']?)([^"\')\s]+)\2(\s*\)\s*type\(\s*["\']image\/avif["\']\s*\))/i', static function ($m) use ($rows, &$changed) {
                    $twin = self::matchTwin(html_entity_decode($m[3], ENT_QUOTES), $rows);
                    if ($twin === '') {
                        return $m[0];
                    }
                    $changed++;
                    return $m[1] . $m[2] . $twin . $m[2] . $m[4];
                }, $text);
                $count += $changed;
                if ($changed === 0 && preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', $text, $arms)) {
                    foreach ($arms[2] as $arm) {
                        if (self::matchTwin(html_entity_decode($arm, ENT_QUOTES), $rows) !== '') {
                            $left++;
                            break;
                        }
                    }
                }
                $out .= ($changed > 0 && is_string($renamed)) ? $renamed : $token;
                continue;
            }
            $dup = preg_replace_callback('/url\(\s*(["\']?)(.*?)\1\s*\)/is', static function ($m) use ($rows, &$changed) {
                $twin = self::matchTwin(html_entity_decode($m[2], ENT_QUOTES), $rows);
                if ($twin === '') {
                    return $m[0];
                }
                $changed++;
                return 'image-set(url(' . $m[1] . $twin . $m[1] . ') type("image/avif"),' . $m[0] . ')';
            }, $text);
            if ($changed === 0 || !is_string($dup)) {
                $out .= $token;
                continue;
            }
            $count += $changed;
            $out .= $token . ';' . $dup;
        }
        return $restore($out);
    }

    private static function renameTypedDeclarations($css, array $rows, &$count, &$left = 0)
    {
        $rows = self::shapeRows($rows);
        $saved = [];
        $protected = preg_replace_callback('/url\(\s*(?:"[^"]*"|\'[^\']*\'|[^)]*)\)|"[^"]*"|\'[^\']*\'/i', static function ($m) use (&$saved) {
            $saved[] = $m[0];
            return "\x01" . (count($saved) - 1) . "\x02";
        }, (string) $css);
        if (!is_string($protected)) {
            return $css;
        }
        $restore = static function ($text) use (&$saved) {
            return preg_replace_callback('/\x01(\d+)\x02/', static function ($m) use (&$saved) {
                return $saved[(int) $m[1]];
            }, $text);
        };
        $tokens = preg_split('/([{};])/', $protected, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = '';
        foreach ($tokens as $at => $token) {
            if ($token === '{' || $token === '}' || $token === ';' || strpos($token, "\x01") === false) {
                $out .= $token;
                continue;
            }
            if (!preg_match('/^\s*((?:-webkit-)?background(?:-image)?)\s*:/i', $token, $property)) {
                if (preg_match_all('/\x01(\d+)\x02/', $token, $holders)) {
                    foreach ($holders[1] as $holder) {
                        if (preg_match('/^url\(\s*(["\']?)(.*?)\1\s*\)$/is', $saved[(int) $holder], $url) && self::matchTwin(html_entity_decode($url[2], ENT_QUOTES), $rows, true) !== '') {
                            $left++;
                        }
                    }
                }
                $out .= $token;
                continue;
            }
            $changed = 0;
            $text = $restore($token);
            if (stripos($text, 'image-set(') !== false) {
                $covered = false;
                $renamed = preg_replace_callback('/(url\(\s*)(["\']?)([^"\')\s]+)\2(\s*\)\s*type\(\s*["\']image\/avif["\']\s*\))/i', static function ($m) use ($rows, &$changed, &$covered) {
                    $twin = self::matchTwin(html_entity_decode($m[3], ENT_QUOTES), $rows, true);
                    if ($twin === '') {
                        return $m[0];
                    }
                    $covered = true;
                    $changed++;
                    return $m[1] . $m[2] . $twin . $m[2] . $m[4];
                }, $text);
                $renamed = preg_replace_callback('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)(\s*type\(\s*["\']([^"\']+)["\']\s*\))?/i', static function ($m) use ($rows, &$changed) {
                    if (isset($m[4]) && strtolower($m[4]) === 'image/avif') {
                        return $m[0];
                    }
                    $url = html_entity_decode($m[2], ENT_QUOTES);
                    $fallback = self::fallbackFor($url, $rows);
                    if ($fallback === $url) {
                        return $m[0];
                    }
                    $changed++;
                    $ext = strtolower((string) pathinfo((string) parse_url($fallback, PHP_URL_PATH), PATHINFO_EXTENSION));
                    $type = isset($m[3]) && $m[3] !== '' ? ' type("' . ($ext === 'jpg' || $ext === 'jpeg' ? 'image/jpeg' : 'image/' . $ext) . '")' : '';
                    return 'url(' . $m[1] . $fallback . $m[1] . ')' . $type;
                }, is_string($renamed) ? $renamed : $text);
                if (!$covered && preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', $text, $arms)) {
                    foreach ($arms[2] as $arm) {
                        $twin = self::matchTwin(html_entity_decode($arm, ENT_QUOTES), $rows, true);
                        if ($twin !== '') {
                            $renamed = preg_replace_callback('/((?:-webkit-)?image-set\()/i', static function ($open) use ($twin) {
                                return $open[0] . 'url("' . $twin . '") type("image/avif"),';
                            }, is_string($renamed) ? $renamed : $text, 1);
                            $changed++;
                            break;
                        }
                    }
                }
                $count += $changed;
                $out .= ($changed > 0 && is_string($renamed)) ? $renamed : $token;
                continue;
            }
            $later = '';
            for ($next = $at + 1; $next < count($tokens) && $tokens[$next] !== '}' && $tokens[$next] !== '{'; $next++) {
                if (preg_match('/^\s*(?:-webkit-)?' . preg_quote($property[1], '/') . '\s*:/i', $tokens[$next])) {
                    $later .= $restore($tokens[$next]);
                }
            }
            $base = preg_replace_callback('/url\(\s*(["\']?)(.*?)\1\s*\)/is', static function ($m) use ($rows) {
                $url = html_entity_decode($m[2], ENT_QUOTES);
                $fallback = self::fallbackFor($url, $rows);
                return $fallback === $url ? $m[0] : 'url(' . $m[1] . $fallback . $m[1] . ')';
            }, $text);
            $dup = preg_replace_callback('/url\(\s*(["\']?)(.*?)\1\s*\)/is', static function ($m) use ($rows, &$changed, $later) {
                $url = html_entity_decode($m[2], ENT_QUOTES);
                $twin = self::matchTwin($url, $rows, true);
                if ($twin === '') {
                    return $m[0];
                }
                if (preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)\s*type\(\s*["\']image\/avif["\']\s*\)/i', $later, $arms)) {
                    foreach ($arms[2] as $arm) {
                        if (self::matchTwin(html_entity_decode($arm, ENT_QUOTES), $rows, true) === $twin) {
                            return $m[0];
                        }
                    }
                }
                $changed++;
                return sprintf('image-set(url(%1$s%2$s%1$s) type("image/avif"),url(%1$s%3$s%1$s))', $m[1], $twin, self::fallbackFor($url, $rows));
            }, $text);
            if ($changed === 0 || !is_string($dup)) {
                if (is_string($base) && $base !== $text) {
                    $count++;
                }
                $out .= is_string($base) ? $base : $token;
                continue;
            }
            $count += $changed;
            $out .= $base . ';' . $dup;
        }
        return $restore($out);
    }
}

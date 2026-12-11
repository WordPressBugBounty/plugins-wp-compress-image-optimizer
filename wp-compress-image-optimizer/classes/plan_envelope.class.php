<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan_envelope.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
class wps_ic_plan_envelope
{
    const CV = 1;
    const MAX_BYTES = 262144;
    const LEG_ITEMS = 200;
    const SKEW = 900;
    const RECEIPT_BYTES = 32768;
    const KIDS = [
        'crit1' => 'nasOJHjz+HiE71LgXfHAI+OKrR+S9cbkpf8IPyH3OuM=',
        'crit2' => 'wP822i/Kw0tlgoLlekhG3dwtSZUXBnh/kBKHLvvv3oA=',
    ];
    const VERBS = ['swap' => 1, 'copy' => 2, 'asset' => 3, 'when' => 4, 'attr' => 5, 'head' => 6, 'css' => 7, 'loader' => 8, 'first_frame' => 9,
        'cv_sections' => 10, 'poster_after_lcp' => 11];
    const DARK_VERBS = ['cv_sections', 'poster_after_lcp'];
    const ROUTED = ['preload', 'priority'];
    const SHARED = ['when', 'attr', 'head', 'loader', 'cv_sections', 'poster_after_lcp'];
    const SAME_VERBS = ['css'];
    const LOADER_STEPS = ['font_scan', 'grid_probe', 'swap_late'];
    const FAMILY_CAPS = ['script' => 96, 'font' => 24, 'media' => 64, 'css' => 32, 'head' => 24, 'copy' => 20, 'asset' => 32];
    const OVERRIDABLE = ['module', 'setting_off', 'ads', 'kept', 'dependency'];
    const CODES = ['not_on_page', 'ambiguous', 'unsupported', 'module', 'not_landed', 'conflict', 'owner_off', 'setting_off', 'page_owns', 'no_measure', 'no_loader',
        'consent', 'ads', 'kept', 'dependency', 'group', 'killed', 'over_cap', 'bad_to', 'bad_type', 'css_unsafe', 'device_scope', 'invalid', 'reserved',
        'version', 'gen_mismatch', 'stale', 'expired', 'too_large', 'unsigned', 'bad_sig'];
    const KEEP_REASONS = ['fontawesome', 'opted_out', 'jquery', 'keep_group', 'already_kept', 'keep_closure', 'atf_mutators', 'exclude', 'consent_kept', 'script_type', 'own_script',
        'jquery_keep', 'widget', 'user_dependency', 'theme_setter', 'tag_loader', 'tag_data_layer', 'tag_bootstrap', 'sync_jquery', 'sr7_runtime', 'slider_runtime', 'slider_config',
        'slider_binder', 'slider_init', 'sby_config', 'promoted', 'own_inline', 'nodefer', 'module_consumer', 'manifest_inline', 'manifest_id', 'layout_writer', 'jquery_stub',
        'jquery_companion', 'global_provider', 'form_family', 'form_dependency', 'fdj_hold', 'divi_dependency', 'data_literal', 'data_inline', 'companion_inline', 'companion', 'priority', 'user_exclude', 'user_inline', 'exclude_inline'];
    const TIMING_FILE = 'loader-timing.json';
    const TIMING_KEEP = 20;
    const TIMING_MAX = 10000;
    const TIMING_STALE = 2592000;
    const TIMING_CLAMP = 2000;
    const TIMING_MIN = 5;
    const TIMING_HOURLY = 4;
    const TIMING_VISITOR_TTL = 86400;
    const TASK_MS_MAX = 50;
    const STATES = ['absent', 'ok', 'invalid', 'version', 'gen_mismatch', 'expired', 'too_large', 'unsigned', 'bad_sig', 'stale'];

    private static $testKids = [];
    private static $verifier = null;
    private static $carrier = null;
    private static $read = null;
    private static $entries = [];
    private static $sharedHero = null;

    public static function carries($typed)
    {
        return is_object($typed) && ((isset($typed->plan_raw) && is_string($typed->plan_raw) && trim($typed->plan_raw) !== '')
            || (property_exists($typed, 'plan') && is_object($typed->plan) && isset($typed->plan->v) && $typed->plan->v === 2));
    }

    public static function capture($typed, $file)
    {
        if (!self::carries($typed)) { return; }
        if (class_exists('wps_ic_plan_mask', false)) { wps_ic_plan_mask::reset(); }
        if (isset($typed->plan_raw) && is_string($typed->plan_raw) && trim($typed->plan_raw) !== '') {
            self::$carrier = ['raw' => $typed->plan_raw, 'sig' => property_exists($typed, 'plan_sig') ? $typed->plan_sig : null, 'file' => (string) $file, 'bare' => false];
        } else {
            self::$carrier = ['raw' => null, 'sig' => null, 'file' => (string) $file, 'bare' => true];
        }
    }

    public static function carried()
    {
        return self::$carrier !== null;
    }

    public static function folder()
    {
        return self::$carrier !== null && self::$carrier['file'] !== '' ? dirname(self::$carrier['file']) : '';
    }

    public static function reset()
    {
        self::$carrier = null;
        self::$read = null;
        self::$entries = [];
        self::$sharedHero = null;
        if (class_exists('wps_ic_plan_mask', false)) { wps_ic_plan_mask::reset(); }
    }

    public static function read()
    {
        if (self::$read !== null) { return self::$read; }
        $out = ['st' => 'absent', 'plan' => null, 'gen' => '', 'pv' => 0, 'rj' => null];
        if (self::$carrier !== null) {
            $out['st'] = self::judge(self::$carrier, $out);
            if ($out['st'] !== 'ok') { $out['plan'] = null; $out['gen'] = ''; }
        }
        return self::$read = $out;
    }

    public static function accepted($dir)
    {
        $plan = self::landedPlan($dir);
        return $plan === null ? null : ['pv' => $plan->pv, 'gen' => $plan->gen];
    }

    public static function landedPlan($dir, $body = null, $firstGen = '')
    {
        $dir = rtrim((string) $dir, '/');
        $key = basename($dir);
        $file = $dir . '/lcp.json';
        if ($body === null && $key !== '' && @is_file($file)) {
            $body = @file_get_contents($file, false, null, 0, self::MAX_BYTES * 2);
        }
        $doc = $key === '' || !is_string($body) ? null : json_decode($body, false, 64);
        if (!is_object($doc) || !property_exists($doc, 'plan_raw')) { return null; }
        $out = ['st' => 'absent', 'plan' => null, 'gen' => '', 'pv' => 0, 'rj' => null];
        $st = self::judge(['raw' => $doc->plan_raw, 'sig' => property_exists($doc, 'plan_sig') ? $doc->plan_sig : null, 'file' => $file, 'bare' => false], $out, $key, $firstGen);
        return $st === 'ok' ? $out['plan'] : null;
    }

    public static function generationMatches($dir, $gen, $firstSignal = false)
    {
        if (!function_exists('wpc_crit_cur_uuid')) { return false; }
        $dir = rtrim($dir, '/') . '/';
        $landed = wpc_crit_cur_uuid($dir, true);
        if ($landed !== '') { return $gen === $landed; }
        if (@is_file($dir . 'land_uuid.txt') || ($firstSignal && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $gen) !== 1)) { return false; }
        if (!$firstSignal && $gen !== (string) @file_get_contents($dir . 'plan_signal_gen.txt')) { return false; }
        $local = wpc_crit_cur_uuid($dir);
        $retired = @file_get_contents($dir . 'plan_retired.txt');
        return ($local === '' || $local === $gen)
            && ($retired === false ? !@is_file($dir . 'plan_retired.txt') : !in_array($gen, preg_split('/\s+/', $retired, -1, PREG_SPLIT_NO_EMPTY), true));
    }

    private static function judge(array $c, array &$out, $key = null, $firstGen = '')
    {
        if ($c['bare']) { return 'unsigned'; }
        $raw = $c['raw'];
        if (!is_string($raw)) { return 'invalid'; }
        if (strlen($raw) > (int) ceil(self::MAX_BYTES / 3) * 4) { return 'too_large'; }
        $bytes = base64_decode($raw, true);
        if ($bytes === false) { return 'invalid'; }
        if (strlen($bytes) > self::MAX_BYTES) { return 'too_large'; }
        $sig = self::parseSig($c['sig']);
        if ($sig === null) { return 'unsigned'; }
        $plan = json_decode($bytes, false, 64);
        if (!is_object($plan) || !isset($plan->key) || !is_string($plan->key)) { return 'invalid'; }
        $kids = self::kids();
        if (!isset($kids[$sig['kid']]) || !self::verify($kids[$sig['kid']], $sig, $plan->key, $bytes)) { return 'bad_sig'; }
        if (!isset($plan->v) || $plan->v !== 2) { return 'version'; }
        if (!isset($plan->cv) || !is_int($plan->cv) || $plan->cv < 1) { return 'invalid'; }
        if ($plan->cv > self::CV) { return 'version'; }
        if (!isset($plan->issued) || !is_int($plan->issued) || $plan->issued < 1) { return 'invalid'; }
        if ($sig['t'] !== $plan->issued) { return 'bad_sig'; }
        if ($plan->issued > time() + self::SKEW) { return 'invalid'; }
        $file = $c['file'];
        $key = $key !== null ? (string) $key : (function_exists('wpc_crit_push_url_key') ? (string) wpc_crit_push_url_key() : '');
        if (!isset($plan->gen) || !is_string($plan->gen) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $plan->gen)
            || $file === '' || $key === '' || $plan->key !== $key || basename(dirname($file)) !== $key
            || !self::generationMatches(dirname($file), $plan->gen, $firstGen === $plan->gen)) { return 'gen_mismatch'; }
        $ttl = 30;
        if (property_exists($plan, 'ttl_days')) {
            if (!is_int($plan->ttl_days) || $plan->ttl_days < 1 || $plan->ttl_days > 30) { return 'invalid'; }
            $ttl = $plan->ttl_days;
        }
        if (time() > $plan->issued + $ttl * 86400) { return 'expired'; }
        if (!isset($plan->pv) || !is_int($plan->pv) || $plan->pv < 1) { return 'invalid'; }
        $inForce = self::inForcePv(dirname($file));
        if ($plan->pv < $inForce) { $out['pv'] = $inForce; $out['rj'] = ['st' => 'stale', 'pv' => $plan->pv]; return 'stale'; }
        if (property_exists($plan, 'mask') && !self::maskOk($plan->mask)) { return 'invalid'; }
        foreach (['m', 'd'] as $short) {
            if (!property_exists($plan, $short)) { continue; }
            if ($plan->$short === []) { $plan->$short = (object) []; }
            if (!is_object($plan->$short)) { return 'invalid'; }
            $ids = [];
            foreach (get_object_vars($plan->$short) as $verb => $value) {
                if (!self::knownVerb($verb)) { continue; }
                foreach ($verb === 'loader' ? [$value] : (is_array($value) ? $value : []) as $item) {
                    if (is_object($item) && isset($item->id) && is_string($item->id) && preg_match('/^[a-z0-9]{10}$/D', $item->id)) {
                        if (isset($ids[$item->id])) { return 'invalid'; }
                        $ids[$item->id] = true;
                    }
                }
            }
        }
        $out['plan'] = $plan;
        $out['gen'] = $plan->gen;
        $out['pv'] = $plan->pv;
        return 'ok';
    }

    private static function parseSig($sig)
    {
        if (!is_string($sig) || $sig === '' || strlen($sig) > 512) { return null; }
        $fields = [];
        foreach (explode(',', $sig) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2 || isset($fields[$pair[0]])) { return null; }
            $fields[$pair[0]] = $pair[1];
        }
        if (count($fields) !== 4 || !isset($fields['v'], $fields['kid'], $fields['t'], $fields['sig']) || $fields['v'] !== '1'
            || !preg_match('/^[A-Za-z0-9_-]{1,32}$/D', $fields['kid']) || !preg_match('/^[0-9]{1,12}$/D', $fields['t'])) { return null; }
        $bin = base64_decode($fields['sig'], true);
        if ($bin === false || strlen($bin) !== 64) { return null; }
        return ['kid' => $fields['kid'], 't' => (int) $fields['t'], 'sig' => $bin];
    }

    private static function verify($public, array $sig, $key, $bytes)
    {
        $pk = base64_decode($public, true);
        if ($pk === false || strlen($pk) !== 32) { return false; }
        $host = function_exists('home_url') ? strtolower((string) parse_url(home_url(), PHP_URL_HOST)) : '';
        if ($host === '') { return false; }
        $message = 'wpc-plan|v1|' . $host . '|' . $sig['t'] . '|' . $key . '|' . hash('sha256', $bytes);
        try {
            return sodium_crypto_sign_verify_detached($sig['sig'], $message, $pk) === true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function verifier()
    {
        if (self::$verifier === null) {
            if (!function_exists('sodium_crypto_sign_verify_detached') && defined('ABSPATH') && defined('WPINC')
                && is_readable(ABSPATH . WPINC . '/sodium_compat/autoload.php')) {
                try { require_once ABSPATH . WPINC . '/sodium_compat/autoload.php'; } catch (\Throwable $e) {}
            }
            self::$verifier = function_exists('sodium_crypto_sign_verify_detached');
        }
        return self::$verifier;
    }

    public static function kids()
    {
        if (!self::verifier()) { return []; }
        $kids = self::KIDS + self::$testKids;
        foreach (self::revoked() as $kid) { unset($kids[$kid]); }
        return $kids;
    }

    public static function kidLive($kid)
    {
        return is_string($kid) && $kid !== '' && array_key_exists($kid, self::KIDS + self::$testKids) && !in_array($kid, self::revoked(), true);
    }

    private static function revoked()
    {
        $stored = function_exists('wpc_policy_stored') ? wpc_policy_stored() : null;
        $list = is_array($stored) && isset($stored['kid_revoked']) ? self::kidList($stored['kid_revoked']) : null;
        return $list === null ? [] : $list;
    }

    public static function kidList($value)
    {
        if (!is_array($value)) { return null; }
        $out = [];
        foreach ($value as $kid) {
            if (is_string($kid) && preg_match('/^[A-Za-z0-9_-]{1,32}$/D', $kid) && !in_array($kid, $out, true)) { $out[] = $kid; }
            if (count($out) >= 8) { break; }
        }
        return $out;
    }

    public static function inForcePv($dir)
    {
        $pv = trim((string) @file_get_contents(rtrim((string) $dir, '/') . '/plan_pv.txt'));
        return preg_match('/^[0-9]{1,9}$/D', $pv) ? (int) $pv : 0;
    }

    private static function maskOk($mask)
    {
        if (!is_array($mask) || count($mask) > 8) { return false; }
        foreach ($mask as $entry) {
            if (!is_object($entry) || !isset($entry->k, $entry->c, $entry->n) || !is_string($entry->k) || !preg_match('/^[\x20-\x7e]{1,32}$/D', $entry->k)
                || !in_array($entry->c, ['hex', 'alnum'], true) || !is_int($entry->n) || $entry->n < 6 || $entry->n > 64) { return false; }
        }
        return true;
    }

    public static function combined()
    {
        return class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_combined_crit_on') && wps_rewriteLogic::wpc_combined_crit_on();
    }

    private static function knownVerb($verb)
    {
        return isset(self::VERBS[$verb]) && (!in_array($verb, self::DARK_VERBS, true)
            || (function_exists('wpc_policy_cohort') && wpc_policy_cohort('plan_' . $verb) === 1));
    }

    public static function verbs($shared = false)
    {
        $out = [];
        if (!function_exists('wpc_policy_cohort')) { return $out; }
        $enabled = function ($name) use ($shared) {
            return (!$shared || !self::scoped($name)) && wpc_policy_cohort($name) === 1;
        };
        foreach (self::ROUTED as $verb) {
            if ($enabled('plan_' . $verb)) { $out[] = $verb; }
        }
        foreach (array_keys(self::VERBS) as $verb) {
            if (!isset(wps_ic_plan_dispatch::REGISTRY[$verb])) { continue; }
            if ($verb === 'swap') {
                foreach (wps_ic_plan_verb_u1::KINDS as $kind) {
                    if ($enabled('plan_swap_' . $kind)) { $out[] = 'swap:' . $kind; }
                }
            } elseif ($enabled('plan_' . $verb)) { $out[] = $verb; }
        }
        return $out;
    }

    private static function scoped($name)
    {
        if (!function_exists('wpc_policy_cohort_device_value') || (int) (wpc_policy_get('cohorts', [])[$name] ?? 0) !== 1) { return false; }
        $inputs = null;
        $stored = wpc_policy_cohort_device_value($name, $inputs, true);
        $current = wpc_policy_cohort_device_value($name);
        return !in_array($stored, [null, 'both'], true) || !in_array($current, [null, 'both'], true);
    }

    public static function planHero($device)
    {
        if (self::combined() && self::carried() && self::read()['st'] === 'ok') {
            self::forRender($device);
            return self::sharedHero();
        }
        return self::heroSelector($device);
    }

    private static function heroSelector($device)
    {
        $hero = class_exists('wps_ic_atf_observation') ? wps_ic_atf_observation::lcpElement($device, true, true, true) : [];
        $sel = $hero['sel'] ?? '';
        return is_string($sel) && $sel !== '' && strpbrk($sel, '<>&') === false ? $sel : '';
    }

    private static function sharedHero()
    {
        if (self::$sharedHero === null) {
            $m = self::heroSelector('mobile');
            $d = self::heroSelector('desktop');
            self::$sharedHero = $m === '' || $d === '' ? '' : ($m === $d ? $m : $m . ', ' . $d);
        }
        return self::$sharedHero;
    }

    private static function sameValue($a, $b)
    {
        if (is_object($a) && is_object($b)) {
            $a = get_object_vars($a);
            $b = get_object_vars($b);
            ksort($a, SORT_STRING);
            ksort($b, SORT_STRING);
        }
        if (is_array($a) && is_array($b)) {
            if (array_keys($a) !== array_keys($b)) { return false; }
            foreach ($a as $key => $value) {
                if (!self::sameValue($value, $b[$key])) { return false; }
            }
            return true;
        }
        return $a === $b;
    }

    public static function forRender($device)
    {
        if (!self::combined()) { return self::entries($device); }
        if (isset(self::$entries['md'])) { return self::$entries['md']; }
        if (self::read()['st'] !== 'ok') { return []; }
        $groups = [];
        $mobile = self::byId(self::legEntries('m', true, true, $groups));
        $desktop = self::byId(self::legEntries('d', true, true, $groups));
        $out = $mobile + $desktop;
        foreach ($out as $id => &$entry) {
            $m = $mobile[$id] ?? null;
            $d = $desktop[$id] ?? null;
            if ($entry['w'] === 'reserved') {
                if ($d === null || $d['w'] === 'reserved') {
                    $entry['w'] = 'device_scope';
                    continue;
                }
                $entry = $d;
            }
            $sameOnly = $m !== null && in_array($m['verb'], self::SAME_VERBS, true);
            if ($m === null || $d === null || $m['verb'] !== $d['verb'] || !self::sameValue($m['item'], $d['item'])
                || in_array($m['w'], ['invalid', 'device_scope'], true) || in_array($d['w'], ['invalid', 'device_scope'], true)
                || ($sameOnly && (isset($m['item']->add) || ($m['item']->same ?? null) !== true || ($d['item']->same ?? null) !== true || $m['w'] === 'unsupported' || $d['w'] === 'unsupported'))
                || self::sharedRefused($entry['verb'], $entry['item'])) {
                foreach ([$m['g'] ?? '', $d['g'] ?? ''] as $g) {
                    if ($g !== '' && !isset($groups[$g])) { $groups[$g] = (string) $id; }
                }
                $entry['w'] = 'device_scope';
                $entry['r'] = '';
            } elseif ($entry['w'] === null && $d['w'] !== null) {
                $entry['w'] = $d['w'];
                $entry['r'] = $d['r'];
            }
        }
        unset($entry);
        foreach ($out as $id => &$entry) {
            $gi = $groups[$entry['g']] ?? $groups[$desktop[$id]['g'] ?? ''] ?? null;
            if ($gi !== null) {
                $entry['w'] = 'group';
                $entry['gi'] = $gi;
                $entry['r'] = 'device_scope';
            }
        }
        unset($entry);
        return self::$entries['md'] = self::closeSets(array_values($out));
    }

    private static function byId(array $entries)
    {
        $out = [];
        foreach ($entries as $entry) {
            if ($entry['w'] !== 'reserved' || !isset($out[$entry['id']])) { $out[$entry['id']] = $entry; }
        }
        return $out;
    }

    public static function routedSame($verb)
    {
        if (!self::combined() || !in_array($verb, self::ROUTED, true) || !function_exists('wpc_policy_cohort')
            || !in_array($verb, self::verbs(true), true)
            || wpc_policy_cohort('off_plan_combined_shared') === 1 || self::scoped('off_plan_combined_shared')
            || self::scoped('plan_obey') || self::scoped('plan_' . $verb) || self::scoped('off_plan_' . $verb)) { return false; }
        $read = self::read();
        if ($read['st'] !== 'ok' || !property_exists($read['plan'], 'm') || !property_exists($read['plan'], 'd')
            || !is_object($read['plan']->m) || !is_object($read['plan']->d)
            || !property_exists($read['plan']->m, $verb) || !property_exists($read['plan']->d, $verb)) { return false; }
        $m = $read['plan']->m->$verb;
        $d = $read['plan']->d->$verb;
        $list = is_array($m) ? $m : [$m];
        if (!is_object($m) && !is_array($m) || $list === [] || !self::sameValue($m, $d)) { return false; }
        foreach ($list as $one) {
            if (!is_object($one) || ($one->same ?? null) !== true) { return false; }
        }
        return true;
    }

    private static function sharedRefused($verb, $item)
    {
        if ((!in_array($verb, self::SHARED, true) && !in_array($verb, self::SAME_VERBS, true)) || !function_exists('wpc_policy_cohort')
            || wpc_policy_cohort('off_plan_combined_shared') === 1 || self::scoped('off_plan_combined_shared')
            || self::scoped('plan_obey') || self::scoped('plan_' . $verb) || self::scoped('off_plan_' . $verb)) { return true; }
        if (in_array($verb, ['attr', 'head'], true) && wpc_policy_cohort('off_plan_' . $verb) === 1) { return true; }
        if ($verb === 'when') {
            $at = is_string($item->at ?? null) ? $item->at : '';
            $image = in_array($item->match->t ?? null, ['img', 'source'], true);
            $kill = wps_ic_plan_verb_when::VERBS[$at] ?? '';
            if (self::scoped('plan_script_veto_overrides') || (!empty(self::read()['plan']->mask) && self::scoped('off_plan_mask'))
                || ($kill !== '' && self::scoped('off_plan_' . $kill))) { return true; }
            if ($at === 'after_lcp' && ($image ? self::scoped('off_plan_img_after_lcp') : self::sharedHero() === '')) { return true; }
        }
        if ($verb === 'css') {
            $mode = $item->mode ?? null;
            if (($mode === 'drop' && self::scoped('plan_css_drop'))
                || (in_array($mode, ['inline', 'defer'], true) && self::scoped('plan_css_swap_compose'))
                || (($item->match->t ?? null) === 'style' && !empty(self::read()['plan']->mask) && self::scoped('off_plan_mask'))) { return true; }
        }
        $class = wps_ic_plan_dispatch::REGISTRY[$verb];
        $shape = $class::shape($item);
        return is_string($shape) || isset($shape['code']) || (is_array($shape) && isset($shape[1]) && $shape[1] !== null);
    }

    public static function nonceLanded()
    {
        return class_exists('wps_ic_js_delay_v3') && wps_ic_js_delay_v3::wpc_nonce_landed();
    }

    public static function consentAllowed()
    {
        return class_exists('wps_ic_js_delay_v3') && wps_ic_js_delay_v3::wpc_consent_delay_effective();
    }

    public static function caps($shared = false)
    {
        $verbs = self::verbs($shared);
        $caps = [
            'consent_delay_allowed' => self::consentAllowed(),
            'plan_override_allowed' => false,
            'device_split'          => !self::combined(),
            'same_items'            => true,
            'csp_nonce'             => self::nonceLanded(),
            'store_prefix'          => self::storePrefix($verbs),
            'loader_steps'          => self::LOADER_STEPS,
            'headers'               => false,
            'per_view_scope'        => $verbs,
            'kids'                  => array_keys(self::kids()),
        ];
        $pullPoll = function_exists('wpc_policy_pull_poll_s') ? wpc_policy_pull_poll_s() : 0;
        if ($pullPoll > 0) {
            $caps['pull_poll'] = $pullPoll;
        }
        if (function_exists('wpc_cf_devkey_proof')) {
            $proof = wpc_cf_devkey_proof();
            if ($proof['why'] !== 'no-integration' || wpc_cf_fronted_html()) {
                $caps['pages_edge_why'] = $proof['why'];
            }
        }
        return $caps;
    }

    private static function storePrefix(array $verbs)
    {
        $on = array_filter($verbs, function ($verb) { return in_array($verb, ['copy', 'asset'], true) || strpos($verb, 'swap:') === 0; });
        return $on !== [] && class_exists('wps_ic_plan_store') ? wps_ic_plan_store::prefix() : '';
    }

    public static function exec($urlKey = '')
    {
        $c = self::combined();
        $caps = self::caps($c);
        $timing = self::loaderTimingOn() ? self::loaderTiming($urlKey) : [];
        if ($timing !== []) {
            $caps['loader_timing'] = $timing;
            $caps['loader_task_ms_max'] = class_exists('wps_ic_plan_verb_loader') ? wps_ic_plan_verb_loader::MAX_MS : self::TASK_MS_MAX;
        }
        return ['ex' => 'wp', 'ev' => defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '', 'cv' => self::verifier() ? self::CV : 0, 'verbs' => self::verbs($c), 'caps' => $caps];
    }

    private static function timingDir($urlKey)
    {
        $key = trim((string) $urlKey, '/');
        if ($key === '' || !defined('WPS_IC_CRITICAL') || strlen($key) > 300 || !preg_match('#^[A-Za-z0-9._%~-]+(?:/[A-Za-z0-9._%~-]+)*$#D', $key)) { return ''; }
        $parts = explode('/', $key);
        foreach ($parts as $part) {
            if ($part === '.' || $part === '..') { return ''; }
        }
        if (function_exists('wpc_crit_keep_stores') && (in_array($key, wpc_crit_keep_stores(), true) || in_array($parts[0], wpc_crit_keep_stores(), true))) { return ''; }
        $dir = rtrim(WPS_IC_CRITICAL, '/') . '/' . $key . '/';
        return @is_dir($dir) && @is_file($dir . 'url.txt') ? $dir : '';
    }

    private static function timingRead($dir)
    {
        $out = ['m' => [], 'd' => []];
        $file = $dir . self::TIMING_FILE;
        if (!@is_file($file) || (int) @filesize($file) > 4096) { return $out; }
        $doc = json_decode((string) @file_get_contents($file), true);
        foreach (['m', 'd'] as $leg) {
            if (!is_array($doc) || !isset($doc[$leg]) || !is_array($doc[$leg])) { continue; }
            foreach (array_slice($doc[$leg], -self::TIMING_KEEP) as $ms) {
                if (is_int($ms) && $ms >= 0 && $ms <= self::TIMING_MAX) { $out[$leg][] = min($ms, self::TIMING_CLAMP); }
            }
        }
        return $out;
    }

    public static function loaderTimingOn()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('plan_loader') === 1;
    }

    public static function loaderTimingOnFor($path, $mobile)
    {
        return function_exists('wpc_policy_cohort_for_page') && wpc_policy_cohort_for_page('plan_loader', $path, $mobile ? 'mobile' : 'desktop');
    }

    private static function timingSource()
    {
        $address = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
        $packed = filter_var($address, FILTER_VALIDATE_IP) ? @inet_pton($address) : false;
        if (!is_string($packed)) { return 'none'; }
        if (strlen($packed) === 16) {
            $packed = substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff" ? substr($packed, 12) : substr($packed, 0, 8);
        }
        $salt = (string) get_option('wpc_vitals_salt');
        if ($salt === '' && function_exists('wp_salt')) { $salt = (string) wp_salt('auth'); }
        return hash_hmac('sha256', $packed, $salt);
    }

    public static function recordLoaderTask($urlKey, $ms, $mobile, $path = null)
    {
        if (!($path === null ? self::loaderTimingOn() : self::loaderTimingOnFor($path, $mobile))) { return false; }
        if (!is_int($ms) || $ms < 1 || $ms > self::TIMING_MAX) { return false; }
        $dir = self::timingDir($urlKey);
        if ($dir === '') { return false; }
        $leg = $mobile ? 'm' : 'd';
        $cap = 'wpc_loader_tk_' . substr(md5(trim((string) $urlKey, '/') . '|' . $leg), 0, 20);
        $seen = 'wpc_loader_tk_v_' . substr(md5(trim((string) $urlKey, '/') . '|' . $leg . '|' . self::timingSource()), 0, 20);
        if (get_transient($seen) !== false) { return false; }
        $used = (int) get_transient($cap);
        if ($used >= self::TIMING_HOURLY) { return false; }
        set_transient($cap, $used + 1, HOUR_IN_SECONDS);
        set_transient($seen, 1, self::TIMING_VISITOR_TTL);
        $rows = self::timingRead($dir);
        $rows[$leg][] = min($ms, self::TIMING_CLAMP);
        $rows[$leg] = array_slice($rows[$leg], -self::TIMING_KEEP);
        $body = json_encode($rows);
        return is_string($body) && @file_put_contents($dir . self::TIMING_FILE, $body, LOCK_EX) === strlen($body);
    }

    public static function loaderTiming($urlKey)
    {
        $dir = self::timingDir($urlKey);
        if ($dir === '') { return []; }
        $file = $dir . self::TIMING_FILE;
        $at = @filemtime($file);
        if ($at === false || time() - $at > self::TIMING_STALE) { return []; }
        $rows = self::timingRead($dir);
        $plan = self::landedPlan($dir);
        $out = [];
        foreach (['m' => 'mobile', 'd' => 'desktop'] as $short => $name) {
            if (count($rows[$short]) < self::TIMING_MIN) { continue; }
            $sorted = $rows[$short];
            sort($sorted);
            $leg = ['task_ms' => $sorted[intdiv(count($sorted) - 1, 2)]];
            $item = is_object($plan) && property_exists($plan, $short) && is_object($plan->$short) && property_exists($plan->$short, 'loader') ? $plan->$short->loader : null;
            if (is_object($item) && property_exists($item, 'off') && is_array($item->off)) {
                $off = array_values(array_unique(array_filter($item->off, function ($step) { return is_string($step) && in_array($step, self::LOADER_STEPS, true); })));
                if ($off !== []) { $leg['off'] = $off; }
            }
            $out[$name] = $leg;
        }
        return $out;
    }

    private static function families($verb, $item)
    {
        $t = isset($item->match) && is_object($item->match) && isset($item->match->t) && is_string($item->match->t) ? $item->match->t : '';
        $kind = isset($item->kind) && is_string($item->kind) ? $item->kind : '';
        switch ($verb) {
            case 'swap':
                return $kind === 'font' ? ['font'] : (in_array($kind, ['img', 'media'], true) ? ['media'] : ($kind === 'css' ? ['css'] : []));
            case 'when':
                return $t === 'script' ? ['script'] : ($t === 'font' ? ['font'] : (in_array($t, ['img', 'source', 'video', 'iframe'], true) ? ['media'] : []));
            case 'attr':
            case 'poster_after_lcp':
                return ['media'];
            case 'head':
                return isset($item->add) && is_object($item->add) && isset($item->add->as) && $item->add->as === 'font' ? ['head', 'font'] : ['head'];
            case 'css':
            case 'cv_sections':
                return ['css'];
            case 'copy':
            case 'asset':
                return [$verb];
        }
        return [];
    }

    private static function swapEnabled($item, array $enabled, array $swaps)
    {
        $kind = is_object($item) && isset($item->kind) && is_string($item->kind) ? $item->kind : '';
        return in_array($kind, wps_ic_plan_verb_u1::KINDS, true) ? isset($enabled['swap:' . $kind]) : $swaps !== [];
    }

    private static function killTokens($verb, $item)
    {
        $sub = '';
        if ($verb === 'swap' && isset($item->kind) && is_string($item->kind)) { $sub = $item->kind; }
        elseif ($verb === 'when' && isset($item->at) && is_string($item->at)) { $sub = $item->at; }
        elseif ($verb === 'head') { $sub = property_exists($item, 'add') ? 'add' : (property_exists($item, 'drop') ? 'drop' : ''); }
        elseif ($verb === 'css') { $sub = isset($item->mode) && is_string($item->mode) ? $item->mode : (property_exists($item, 'sha256') || property_exists($item, 'add') ? 'add' : ''); }
        return array_merge([$verb, 'id:' . $item->id], $sub !== '' ? [$verb . ':' . $sub] : []);
    }

    public static function entries($device)
    {
        $short = $device === 'mobile' ? 'm' : 'd';
        if (isset(self::$entries[$short])) { return self::$entries[$short]; }
        $atomic = function_exists('wpc_policy_cohort') && wpc_policy_cohort('plan_group_atomic') === 1;
        $out = self::legEntries($short, $atomic, false);
        return self::$entries[$short] = $atomic ? self::closeSets($out) : $out;
    }

    private static function groupOf($item)
    {
        return is_object($item) && isset($item->g) && is_string($item->g) && preg_match('/^[a-z0-9]{1,12}$/D', $item->g) ? $item->g : '';
    }

    private static function legEntries($short, $retainGroups, $shared, array &$groups = [])
    {
        $read = self::read();
        $out = [];
        if ($read['st'] !== 'ok') { return $out; }
        $leg = property_exists($read['plan'], $short) && is_object($read['plan']->$short) ? $read['plan']->$short : (object) [];
        $enabled = array_flip(self::verbs($shared));
        $swaps = array_filter(array_keys($enabled), function ($token) { return strpos((string) $token, 'swap:') === 0; });
        $combined = self::combined();
        $count = 0;
        $family = [];
        $reserved = 0;
        foreach (get_object_vars($leg) as $verb => $value) {
            if (in_array($verb, self::ROUTED, true)) { continue; }
            if (!self::knownVerb($verb)) {
                $name = is_string($verb) && preg_match('/^[a-z][a-z0-9_]{0,47}$/D', $verb) ? $verb : 'reserved';
                if ($shared) {
                    foreach (is_array($value) ? $value : [$value] as $item) {
                        $g = self::groupOf($item);
                        if ($g !== '' && !isset($groups[$g])) { $groups[$g] = $name; }
                    }
                }
                if ($reserved++ < 8) {
                    $out[] = ['verb' => $verb, 'id' => $name, 'g' => '', 'ov' => [], 'item' => null, 'index' => -1, 'w' => 'reserved', 'r' => ''];
                }
                continue;
            }
            $list = $verb === 'loader' ? [$value] : $value;
            if (!is_array($list)) {
                $out[] = ['verb' => $verb, 'id' => $verb, 'g' => $shared ? self::groupOf($value) : '', 'ov' => [], 'item' => null, 'index' => -1, 'w' => $combined ? 'device_scope' : 'invalid', 'r' => ''];
                continue;
            }
            foreach (array_values($list) as $index => $item) {
                $entry = ['verb' => $verb, 'id' => $verb . '#' . $index, 'g' => '', 'ov' => [], 'ev' => self::evidenceOf($item), 'item' => $item, 'index' => $index, 'w' => null, 'r' => ''];
                $ok = is_object($item) && isset($item->id) && is_string($item->id) && preg_match('/^[a-z0-9]{10}$/D', $item->id);
                if ($ok) { $entry['id'] = $item->id; }
                if ($retainGroups) { $entry['g'] = self::groupOf($item); }
                if ($ok && property_exists($item, 'g')) {
                    $entry['g'] = self::groupOf($item);
                    $ok = $entry['g'] !== '';
                }
                if ($ok && property_exists($item, 'ov')) {
                    $ok = is_array($item->ov) && count($item->ov) <= count(self::OVERRIDABLE);
                    foreach ($ok ? $item->ov : [] as $code) {
                        if (!is_string($code) || !in_array($code, self::OVERRIDABLE, true)) { $ok = false; break; }
                    }
                    if ($ok) { $entry['ov'] = array_values(array_unique($item->ov)); }
                }
                if ($combined && !$shared) { $entry['w'] = 'device_scope'; }
                elseif (!$ok) { $entry['w'] = 'invalid'; }
                else {
                    $over = ++$count > self::LEG_ITEMS;
                    foreach (self::families($verb, $item) as $name) {
                        $family[$name] = ($family[$name] ?? 0) + 1;
                        if ($family[$name] > self::FAMILY_CAPS[$name]) { $over = true; }
                    }
                    if ($over) { $entry['w'] = 'over_cap'; }
                    elseif (function_exists('wpc_plan_killed') && wpc_plan_killed(self::killTokens($verb, $item))) {
                        $entry['w'] = $shared ? 'device_scope' : 'killed';
                        if (!$shared) { $entry['r'] = wpc_plan_kill_reason(); }
                    }
                    elseif (!isset(wps_ic_plan_dispatch::REGISTRY[$verb]) || !(isset($enabled[$verb]) || ($verb === 'swap' && self::swapEnabled($item, $enabled, $swaps)))) { $entry['w'] = 'unsupported'; $entry['r'] = 'not_enabled'; }
                }
                $out[] = $entry;
            }
        }
        return $out;
    }

    private static function closeSets(array $entries)
    {
        $providers = [];
        foreach ($entries as $at => $entry) {
            $item = $entry['item'];
            if (!is_object($item)) { continue; }
            $key = null;
            if ($entry['verb'] === 'copy' && isset($item->id) && is_string($item->id)) { $key = 'copy:' . $item->id; }
            elseif ($entry['verb'] === 'asset' && isset($item->sha256) && is_string($item->sha256)) { $key = 'asset:' . $item->sha256; }
            if ($key !== null && !isset($providers[$key])) { $providers[$key] = $at; }
        }
        do {
            $changed = false;
            $groups = [];
            foreach ($entries as $entry) {
                if ($entry['g'] !== '' && $entry['w'] !== null && $entry['w'] !== 'group' && !isset($groups[$entry['g']])) {
                    $groups[$entry['g']] = [$entry['id'], $entry['w']];
                }
            }
            foreach ($entries as $at => $entry) {
                if ($entry['w'] !== null) { continue; }
                if ($entry['g'] !== '' && isset($groups[$entry['g']])) {
                    $entries[$at]['w'] = 'group';
                    $entries[$at]['gi'] = $groups[$entry['g']][0];
                    $entries[$at]['r'] = $groups[$entry['g']][1];
                    $changed = true;
                    continue;
                }
                $item = $entry['item'];
                $key = null;
                if ($entry['verb'] === 'swap' && is_object($item) && isset($item->to) && is_object($item->to) && count(get_object_vars($item->to)) === 1) {
                    foreach (['copy', 'asset'] as $kind) {
                        if (isset($item->to->$kind) && is_string($item->to->$kind)) { $key = $kind . ':' . $item->to->$kind; }
                    }
                } elseif ($entry['verb'] === 'css' && is_object($item) && isset($item->add) && is_object($item->add) && isset($item->add->asset) && is_string($item->add->asset)) {
                    $key = 'asset:' . $item->add->asset;
                }
                if ($key === null || !isset($providers[$key])) { continue; }
                $provider = $entries[$providers[$key]];
                if ($provider['w'] === 'over_cap' || ($provider['w'] === 'group' && $provider['r'] === 'over_cap')) {
                    $entries[$at]['w'] = 'over_cap';
                    $entries[$at]['r'] = 'dependency';
                    $changed = true;
                }
            }
        } while ($changed);
        return $entries;
    }

    public static function refuse(array $entry, $code, $r = '', $closed = false)
    {
        if (!in_array($code, self::CODES, true)) { $r = is_string($code) ? $code : ''; $code = 'invalid'; }
        if ($code === 'consent' && self::consentAllowed()) { return null; }
        if (in_array($code, $entry['ov'] ?? [], true)) {
            if ($code === 'setting_off' && self::caps()['plan_override_allowed'] === true) { return null; }
            if (in_array($code, ['module', 'ads'], true)) { return null; }
            if (in_array($code, ['kept', 'dependency'], true)) {
                if (($entry['g'] ?? '') !== '' && $closed) { return null; }
                $code = 'dependency';
                $r = 'open_set';
            }
        }
        $row = ['id' => (string) $entry['id'], 'a' => 0, 'w' => $code];
        if ($code === 'group' && isset($entry['gi']) && is_string($entry['gi'])) { $row['gi'] = $entry['gi']; }
        if (is_string($r) && preg_match('/^[a-z0-9_]{1,24}$/D', $r)) { $row['r'] = $r; }
        return $row;
    }

    public static function codeOf($why)
    {
        $map = ['not_in_page' => 'not_on_page', 'no_element' => 'not_on_page', 'map_failed' => 'not_on_page', 'ambiguous_source' => 'ambiguous',
            'excluded' => 'page_owns', 'user_exclude' => 'page_owns', 'forced_delay' => 'page_owns', 'author_loading' => 'page_owns', 'author_priority' => 'page_owns',
            'user_preload' => 'page_owns', 'js_owned' => 'page_owns', 'pending' => 'not_landed', 'no_copy' => 'not_landed', 'missing_file' => 'not_landed',
            'landing_failed' => 'not_landed', 'stale_30d' => 'not_landed', 'stale_7d_bg' => 'not_landed', 'not_local' => 'bad_to', 'not_owned' => 'bad_to',
            'bad_src' => 'bad_to', 'bad_format' => 'bad_type', 'size' => 'over_cap', 'leading_count' => 'over_cap', 'render_critical' => 'kept',
            'first_screen' => 'kept', 'lcp' => 'kept', 'jquery_order' => 'dependency', 'unreported' => 'no_measure', 'text_lcp' => 'no_measure',
            'not_mobile' => 'device_scope', 'not_stylesheet' => 'unsupported', 'not_font' => 'unsupported', 'head_order' => 'unsupported',
            'css_background' => 'unsupported', 'selector' => 'unsupported'];
        $map += array_fill_keys(self::KEEP_REASONS, 'kept');
        return $map[$why] ?? (in_array($why, self::CODES, true) ? $why : '');
    }

    public static function keepReason($raw)
    {
        $raw = str_replace('-', '_', strtolower((string) $raw));
        $raw = ['type' => 'script_type', 'own' => 'own_script', 'consent' => 'consent_kept'][$raw] ?? $raw;
        return $raw === 'render_critical' || in_array($raw, self::KEEP_REASONS, true) ? $raw : '';
    }

    public static function evidenceOf($item)
    {
        if (!is_object($item) || !property_exists($item, 'ev') || !is_object($item->ev)) { return null; }
        $ev = $item->ev;
        foreach (['kind', 'leg', 'gen', 'h'] as $field) {
            if (!property_exists($ev, $field) || !is_string($ev->$field)) { return null; }
        }
        if (!preg_match('/^[a-z_]{1,24}$/D', $ev->kind) || !preg_match('/^[md]$/D', $ev->leg)
            || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $ev->gen) || !preg_match('/^[a-f0-9]{64}$/D', $ev->h)) { return null; }
        return ['kind' => $ev->kind, 'leg' => $ev->leg, 'gen' => $ev->gen, 'h' => $ev->h];
    }

    private static function routedRow($verb, $row, $combined)
    {
        if ($combined && !self::routedSame($verb)) { return ['id' => $verb, 'a' => 0, 'w' => 'device_scope', 'h' => (object) []]; }
        $why = is_array($row) && isset($row['why']) && is_string($row['why']) ? $row['why'] : '';
        $applied = is_array($row) && !empty($row['applied']);
        $w = $applied && $why === '' ? '' : self::codeOf($why);
        $out = ['id' => $verb, 'a' => $applied ? 1 : 0, 'w' => $w === '' && !$applied ? 'unsupported' : $w];
        if ($why !== '' && $why !== $out['w'] && preg_match('/^[a-z0-9_]{1,24}$/D', $why)) { $out['r'] = $why; }
        elseif ($why === '' && !$applied) { $out['r'] = 'directive'; }
        $out['h'] = (object) [];
        return $out;
    }

    public static function document(array $rows, array $routed, $device)
    {
        $read = self::read();
        $combined = self::combined();
        $items = [];
        if ($read['st'] === 'ok') {
            foreach ($combined ? ['m', 'd'] : [$device === 'mobile' ? 'm' : 'd'] as $short) {
                $leg = property_exists($read['plan'], $short) && is_object($read['plan']->$short) ? $read['plan']->$short : (object) [];
                foreach (self::ROUTED as $verb) {
                    if (property_exists($leg, $verb) && !isset($items[$verb])) {
                        $row = $routed[$short === 'm' ? 'mobile' : 'desktop'][$verb] ?? null;
                        if ($combined && empty($row['applied']) === false) { $row = $routed['desktop'][$verb] ?? $row; }
                        $items[$verb] = self::routedRow($verb, $row, $combined);
                    }
                }
            }
            foreach ($rows as $id => $row) {
                if (isset($items[$id])) { continue; }
                $item = ['id' => (string) $id, 'a' => empty($row['a']) ? 0 : 1, 'w' => isset($row['w']) && in_array($row['w'], self::CODES, true) ? $row['w'] : ''];
                foreach (['r', 'gi'] as $k) {
                    if (isset($row[$k]) && is_string($row[$k]) && $row[$k] !== '') { $item[$k] = $row[$k]; }
                }
                $h = [];
                foreach (isset($row['h']) && is_array($row['h']) ? $row['h'] : [] as $k => $n) {
                    if (in_array($k, ['attr', 'srcset', 'link', 'hdr', 'json', 'css', 'inline'], true) && is_int($n) && $n > 0) { $h[$k] = $n; }
                }
                $item['h'] = (object) $h;
                $items[$id] = $item;
            }
            foreach (self::forRender($device) as $entry) {
                $id = (string) $entry['id'];
                if (isset($items[$id]) && !empty($entry['ev']) && class_exists('wps_ic_plan_evidence')) {
                    $items[$id]['ev_ok'] = wps_ic_plan_evidence::accepts($entry['ev'], $device) ? 1 : 0;
                }
            }
        }
        $exec = self::exec();
        $doc = ['ex' => 'wp', 'ev' => $exec['ev'], 'cv' => $exec['cv'], 'verbs' => $exec['verbs'], 'caps' => $exec['caps'], 'gen' => $read['gen'], 'pv' => $read['pv'], 'kr' => function_exists('wpc_plan_kill_effective') ? wpc_plan_kill_effective()['rev'] : 0,
            'dev' => $combined ? 'md' : ($device === 'mobile' ? 'm' : 'd'), 'rt' => class_exists('wps_ic_atf_observation') && wps_ic_atf_observation::planProof() !== null ? wps_ic_atf_observation::planProof()['rt'] : (int) floor(microtime(true) * 1000), 'st' => $read['st']]
            + ($read['rj'] !== null ? ['rj' => $read['rj']] : []) + ['items' => array_values($items), 'trunc' => 0];
        while (true) {
            $json = function_exists('wp_json_encode') ? wp_json_encode($doc, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) : json_encode($doc, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);
            if (!is_string($json)) { return ''; }
            if (strlen($json) <= self::RECEIPT_BYTES || $doc['items'] === []) { return $json; }
            $drop = max(1, (int) ceil(count($doc['items']) * (1 - self::RECEIPT_BYTES / strlen($json))));
            $doc['items'] = array_slice($doc['items'], 0, max(0, count($doc['items']) - $drop));
            $doc['trunc'] += $drop;
        }
    }

    public static function shapeRum($doc)
    {
        if (!is_array($doc) || ($doc['ex'] ?? null) !== 'wp' || !isset($doc['st']) || !in_array($doc['st'], self::STATES, true)) { return null; }
        $int = function ($v, $max) { return is_int($v) && $v >= 0 ? min($v, $max) : 0; };
        $token = function ($v, $pattern) { return is_string($v) && preg_match($pattern, $v) ? $v : ''; };
        $out = ['ex' => 'wp', 'ev' => $token($doc['ev'] ?? null, '/^[0-9A-Za-z.-]{1,24}$/D'), 'cv' => $int($doc['cv'] ?? null, 99), 'verbs' => [],
            'gen' => $token($doc['gen'] ?? null, '/^[a-f0-9-]{36}$/D'), 'pv' => $int($doc['pv'] ?? null, PHP_INT_MAX), 'kr' => $int($doc['kr'] ?? null, PHP_INT_MAX),
            'dev' => in_array($doc['dev'] ?? null, ['m', 'd', 'md'], true) ? $doc['dev'] : '', 'rt' => $int($doc['rt'] ?? null, PHP_INT_MAX), 'st' => $doc['st']];
        $tokens = function ($list, $pattern) use ($token) {
            $kept = [];
            foreach (array_slice(is_array($list) ? $list : [], 0, 32) as $value) {
                if ($token($value, $pattern) !== '') { $kept[] = $value; }
            }
            return $kept;
        };
        $verbPattern = '/^[a-z_]{1,24}(?::[a-z_]{1,24})?$/D';
        $out['verbs'] = $tokens($doc['verbs'] ?? null, $verbPattern);
        if (isset($doc['caps']) && is_array($doc['caps'])) {
            $caps = $doc['caps'];
            $out['caps'] = [];
            foreach (['consent_delay_allowed', 'plan_override_allowed', 'device_split', 'csp_nonce', 'headers', 'same_items'] as $flag) { $out['caps'][$flag] = ($caps[$flag] ?? null) === true; }
            $out['caps']['store_prefix'] = $token($caps['store_prefix'] ?? null, '#^(?!.*//)(?!.*(?:^|/)\.\.(?:/|$))/[A-Za-z0-9_./-]{1,120}$#D');
            $out['caps']['loader_steps'] = $tokens($caps['loader_steps'] ?? null, '/^[a-z_]{1,24}$/D');
            $out['caps']['per_view_scope'] = $tokens($caps['per_view_scope'] ?? null, $verbPattern);
            $out['caps']['kids'] = $tokens($caps['kids'] ?? null, '/^[A-Za-z0-9_-]{1,32}$/D');
            $why = $caps['pages_edge_why'] ?? '';
            if (in_array($why, ['ok', 'no-integration', 'devkey-unproved', 'readback-stale', 'zone-mismatch',
                'overridden', 'edge-unproven', 'edge-stale', 'kill-switch'], true)) {
                $out['caps']['pages_edge_why'] = $why;
            }
        }
        if (isset($doc['rj']['st'], $doc['rj']['pv']) && in_array($doc['rj']['st'], self::STATES, true)) { $out['rj'] = ['st' => $doc['rj']['st'], 'pv' => $int($doc['rj']['pv'], PHP_INT_MAX)]; }
        $out['items'] = [];
        foreach (array_slice(is_array($doc['items'] ?? null) ? $doc['items'] : [], 0, 400) as $row) {
            if (!is_array($row) || $token($row['id'] ?? null, '/^[a-z0-9_#]{1,48}$/D') === '') { continue; }
            $item = ['id' => $row['id'], 'a' => !empty($row['a']) ? 1 : 0, 'w' => in_array($row['w'] ?? null, self::CODES, true) ? $row['w'] : ''];
            foreach (['r', 'gi'] as $k) {
                if ($token($row[$k] ?? null, '/^[a-z0-9_#]{1,48}$/D') !== '') { $item[$k] = $row[$k]; }
            }
            $h = [];
            foreach (is_array($row['h'] ?? null) ? $row['h'] : [] as $k => $n) {
                if (in_array($k, ['attr', 'srcset', 'link', 'hdr', 'json', 'css', 'inline'], true) && is_int($n) && $n > 0) { $h[$k] = min($n, 4096); }
            }
            if (isset($row['ev_ok']) && ($row['ev_ok'] === 0 || $row['ev_ok'] === 1)) { $item['ev_ok'] = $row['ev_ok']; }
            $item['h'] = (object) $h;
            $out['items'][] = $item;
        }
        $out['trunc'] = $int($doc['trunc'] ?? null, 100000);
        if (isset($doc['rel']) && is_array($doc['rel'])) {
            $rel = [];
            foreach (array_slice($doc['rel'], 0, 64, true) as $id => $ms) {
                if ($token($id, '/^[a-z0-9_#]{1,48}$/D') !== '' && is_int($ms) && $ms >= 0) { $rel[$id] = min($ms, 600000); }
            }
            $out['rel'] = (object) $rel;
        }
        if (isset($doc['ff_to']) && is_array($doc['ff_to'])) { $out['ff_to'] = $tokens($doc['ff_to'], '/^[a-z0-9_#]{1,48}$/D'); }
        return $out;
    }
}

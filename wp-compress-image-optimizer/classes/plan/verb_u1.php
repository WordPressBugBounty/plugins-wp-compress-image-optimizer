<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan/verb_u1.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


class wps_ic_plan_verb_u1
{
    const KINDS = ['img', 'media', 'font', 'css', 'script', 'url'];
    const TARGETS = ['script', 'font', 'img', 'video', 'iframe', 'source', 'link', 'style'];
    const TYPES = ['img' => ['image'], 'media' => ['image'], 'font' => ['font'], 'css' => ['css'], 'script' => ['script'], 'url' => ['css', 'font', 'script', 'image']];
    const EXTS = ['css' => ['css'], 'script' => ['js'], 'font' => ['woff2', 'woff', 'ttf', 'otf'], 'image' => ['png', 'jpg', 'gif', 'webp', 'avif']];
    const REASONS = ['user_exclude' => 'page_owns', 'lcp' => 'kept', 'not_landed' => 'not_landed', 'landing_failed' => 'not_landed', 'not_local' => 'bad_to', 'not_owned' => 'bad_to',
        'bad_src' => 'bad_to', 'bad_format' => 'bad_type', 'killed' => 'killed', 'setting_off' => 'setting_off'];

    private static $bound = [];

    public static function bind($html, $device, array $items, callable $refuse)
    {
        self::$bound = [];
        $deny = function (array $entry, $code, $r = '') use ($refuse) {
            if ($refuse($entry, $code, $r) === false) { $refuse($entry, 'unsupported', 'override'); }
        };
        $valid = [];
        $byValue = [];
        foreach ($items as $entry) {
            $shape = self::shape($entry['item']);
            if (is_string($shape)) { $deny($entry, 'invalid', $shape); continue; }
            $valid[] = [$entry, $shape];
            $byValue[$shape['v']][] = $entry['id'];
        }
        $sizer = wps_ic_plan_dispatch::sizer();
        $scan = wps_ic_plan_rules::swapScan($html);
        $final = null;
        foreach ($valid as $pair) {
            list($entry, $shape) = $pair;
            if ($scan === null) { $deny($entry, 'unsupported', 'regex'); continue; }
            if (count($byValue[$shape['v']]) > 1) { $deny($entry, 'conflict'); continue; }
            $why = self::resolve($entry, $shape, $device, $byValue);
            if (is_array($why)) { $deny($entry, $why[0], $why[1]); continue; }
            $from = $shape['v'];
            $to = $why;
            $counts = wps_ic_plan_rules::swapCounts();
            $skip = self::hintsNamed($shape['kind'], $from, $device) ? ['link'] : [];
            $edits = wps_ic_plan_rules::swapJob($scan, $from, $to, $shape['kind'], [], $sizer, $counts, $skip);
            $hits = wps_ic_plan_rules::swapHits($counts);
            if ($hits + $counts['unsized'] === 0 || ($shape['kind'] === 'script' && $counts['attr'] + $counts['unsized'] === 0)) { $deny($entry, 'not_on_page'); continue; }
            if ($shape['n'] !== null && $shape['n'] !== self::counted($shape, $counts, $hits)) { $deny($entry, 'ambiguous'); continue; }
            if ($counts['unsized'] > 0) { $deny($entry, 'unsupported', 'unsized'); continue; }
            if (!wps_ic_plan_rules::swapVisible($shape['kind'], $counts)) { $deny($entry, 'unsupported', 'emitter'); continue; }
            if ($shape['kind'] === 'script') {
                $verdict = self::probeEdits($scan, $edits);
                if ($verdict !== '' && $refuse($entry, $verdict)) { continue; }
            }
            if ($final === null) {
                $bytes = wps_ic_plan_dispatch::finalBytes($html);
                $final = $bytes === $html ? false : wps_ic_plan_rules::swapScan($bytes);
                if ($final === null) { $deny($entry, 'unsupported', 'regex'); continue; }
            }
            if ($final !== false) {
                $after = wps_ic_plan_rules::swapCounts();
                wps_ic_plan_rules::swapJob($final, $from, $to, $shape['kind'], [], $sizer, $after, $skip);
                if (wps_ic_plan_rules::swapHits($after) !== $hits || $after['unsized'] !== 0) { $deny($entry, 'unsupported', 'final_bytes'); continue; }
            }
            self::$bound[$entry['id']] = ['from' => $from, 'to' => $to, 'kind' => $shape['kind'], 'hits' => $hits, 'skip' => $skip];
        }
    }

    public static function apply($html, $device, array $items, callable $refuse, callable $write)
    {
        $sizer = wps_ic_plan_dispatch::sizer();
        $scan = null;
        foreach ($items as $entry) {
            $bound = self::$bound[$entry['id']] ?? null;
            if ($bound === null) { continue; }
            if ($scan === null) { $scan = wps_ic_plan_rules::swapScan($html); }
            if ($scan === null) { $refuse($entry, 'unsupported', 'regex'); continue; }
            $counts = wps_ic_plan_rules::swapCounts();
            $edits = wps_ic_plan_rules::swapJob($scan, $bound['from'], $bound['to'], $bound['kind'], [(string) $entry['id']], $sizer, $counts, $bound['skip']);
            if ($counts['unsized'] > 0 || wps_ic_plan_rules::swapHits($counts) !== $bound['hits']) { $refuse($entry, 'unsupported', 'apply'); continue; }
            wps_ic_plan_rules::swapCommit($scan, $edits);
            wps_ic_plan_store::consume($bound['to']);
            $h = ['attr' => $counts['attr'], 'srcset' => $counts['srcset'], 'link' => $counts['preload'], 'json' => $counts['json'], 'css' => $counts['style'], 'inline' => $counts['body']];
            $header = wps_ic_plan_rules::swapHeaderHits($bound['from'], $bound['kind']);
            if ($header > 0) {
                $h['hdr'] = $header;
                $from = $bound['from'];
                $to = $bound['to'];
                $kind = $bound['kind'];
                wps_ic_plan_dispatch::defer(function () use ($from, $to, $kind) { wps_ic_plan_rules::swapHeaderEdit($from, $to, $kind); });
            }
            $write($entry['id'], array_filter($h));
        }
        return $scan === null ? $html : wps_ic_plan_rules::swapJoin($scan);
    }

    private static function counted(array $shape, array $counts, $hits)
    {
        if ($shape['kind'] !== 'script') { return $hits; }
        if (($shape['t'] ?? 'script') === 'script') { return $counts['attr']; }
        return $shape['t'] === 'link' ? $counts['preload'] : 0;
    }

    private static function hintsNamed($kind, $from, $device)
    {
        if ($kind !== 'script') { return false; }
        foreach (wps_ic_plan_envelope::forRender($device) as $other) {
            $item = $other['item'];
            if ($other['w'] !== null || !is_object($item)) { continue; }
            if ($other['verb'] === 'head' && property_exists($item, 'drop') && is_object($item->drop) && isset($item->drop->v) && $item->drop->v === $from
                && (!property_exists($item, 'rel') || in_array($item->rel, ['preload', 'modulepreload'], true))) { return true; }
            if ($other['verb'] === 'attr' && property_exists($item, 'match') && is_object($item->match) && isset($item->match->by, $item->match->v, $item->match->t)
                && $item->match->by === 'href' && $item->match->t === 'link' && $item->match->v === $from) { return true; }
        }
        return false;
    }

    private static function probeEdits(array $scan, array $edits)
    {
        foreach ($edits as $at => $edit) {
            $token = $scan['toks'][$scan['idx'][$at]];
            if ($token['kind'] !== 'script') { continue; }
            $verdict = wps_ic_plan_dispatch::probe($token['t'], $edit[1]);
            if ($verdict !== '') { return $verdict; }
        }
        return '';
    }

    
    private static function shape($item)
    {
        if (!is_object($item)) { return 'item'; }
        $match = property_exists($item, 'match') && is_object($item->match) ? $item->match : null;
        if ($match === null || !isset($match->by) || $match->by !== 'url' || !isset($match->v) || !is_string($match->v) || $match->v === '' || strlen($match->v) > 2048) { return 'match'; }
        if (property_exists($match, 't') && (!is_string($match->t) || !in_array($match->t, self::TARGETS, true))) { return 'match'; }
        if (property_exists($match, 'n') && (!is_int($match->n) || $match->n < 1)) { return 'match'; }
        if (!isset($item->kind) || !is_string($item->kind) || !in_array($item->kind, self::KINDS, true)) { return 'kind'; }
        if (!property_exists($item, 'to')) { return 'to'; }
        $to = $item->to;
        if (is_object($to)) {
            $vars = get_object_vars($to);
            $key = key($vars);
            if (count($vars) !== 1 || !in_array($key, ['copy', 'asset'], true) || !is_string($vars[$key]) || $vars[$key] === '') { return 'to'; }
            $to = [$key, $vars[$key]];
        } elseif (!is_string($to) || $to === '') { return 'to'; }
        return ['v' => $match->v, 't' => property_exists($match, 't') ? $match->t : null, 'n' => property_exists($match, 'n') ? $match->n : null, 'kind' => $item->kind, 'to' => $to];
    }

    
    private static function resolve(array $entry, array $shape, $device, array $byValue)
    {
        $kind = $shape['kind'];
        if (self::killed($kind)) { return ['killed', '']; }
        $to = $shape['to'];
        if (is_array($to)) {
            $written = self::stored($to, $kind, $device);
            if (is_array($written)) { return $written; }
        } else {
            if (in_array($kind, ['css', 'script'], true) || !wps_ic_plan_rules::swapTarget($to)) { return ['bad_to', '']; }
            $written = $to;
            if ($kind === 'img') {
                $outcome = wps_ic_hero_land::planServedOutcome('img_swap', ['served' => $shape['v'], 'url' => $shape['v'], 'to' => $to], $device);
                if (isset($outcome['why'])) {
                    $code = self::REASONS[$outcome['why']] ?? wps_ic_plan_envelope::codeOf($outcome['why']);
                    return [$code === '' ? 'unsupported' : $code, $code === $outcome['why'] ? '' : $outcome['why']];
                }
                $written = (string) $outcome['twin'];
            }
        }
        if ($kind !== 'img' && wps_ic_hero_land::planSwapOwned($shape['v'], $written)) { return ['page_owns', '']; }
        if ($written === $shape['v']) { return ['unsupported', 'same']; }
        if (isset($byValue[$written])) { return ['unsupported', 'chain']; }
        return $written;
    }

    
    private static function stored(array $to, $kind, $device)
    {
        $found = null;
        $refused = null;
        foreach (wps_ic_plan_envelope::forRender($device) as $other) {
            $item = $other['item'];
            if ($other['verb'] === $to[0] && is_object($item) && ($to[0] === 'copy' ? (isset($item->id) && $item->id === $to[1]) : (isset($item->sha256) && $item->sha256 === $to[1]))) {
                if ($other['w'] !== null && !($other['w'] === 'unsupported' && $other['r'] === 'not_enabled')) {
                    $refused = $refused ?: [$other['w'], $other['r']];
                    continue;
                }
                $found = $item;
                break;
            }
        }
        if ($found === null && $refused) { return $refused; }
        if ($found === null) { return $to[0] === 'copy' ? ['invalid', 'copy_ref'] : ['not_landed', 'unknown_asset']; }
        $type = isset($found->type) && is_string($found->type) ? $found->type : '';
        $sha = isset($found->sha256) && is_string($found->sha256) ? $found->sha256 : '';
        if (!isset(self::EXTS[$type]) || !in_array($type, self::TYPES[$kind], true)) { return ['bad_type', '']; }
        if (!preg_match('/^[a-f0-9]{64}$/D', $sha)) { return ['invalid', 'sha256']; }
        if (class_exists('wps_ic_plan_store') && method_exists('wps_ic_plan_store', 'url')) {
            foreach (self::EXTS[$type] as $ext) {
                $url = wps_ic_plan_store::url($sha, $ext);
                if (is_string($url) && $url !== '') { return $url; }
            }
        }
        return ['not_landed', 'pending'];
    }

    private static function killed($kind)
    {
        if (!function_exists('wpc_policy_cohort')) { return false; }
        return wpc_policy_cohort('off_plan_swap') === 1 || wpc_policy_cohort('off_plan_swap_' . $kind) === 1;
    }
}

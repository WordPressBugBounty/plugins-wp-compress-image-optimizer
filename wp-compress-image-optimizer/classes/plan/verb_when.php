<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan/verb_when.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
include_once __DIR__ . '/mask.php';

class wps_ic_plan_verb_when
{
    const ATS = ['eager', 'after_lcp', 'on_interaction', 'after_load', 'drop', 'extern'];
    const VERBS = ['eager' => 'keep_early', 'after_lcp' => 'after_lcp', 'on_interaction' => 'on_interaction', 'after_load' => 'after_load', 'drop' => 'drop', 'extern' => 'extern'];
    const TIMED = ['after_lcp', 'on_interaction', 'after_load'];
    const STUB_AT = ['after_lcp', 'on_interaction', 'after_load', 'drop'];
    const OTHER_TARGETS = ['font', 'img', 'video', 'iframe', 'source', 'link', 'style'];

    private static $ran = false;
    private static $sink = [];
    private static $stubs = [];
    private static $trial = null;
    private static $settled = false;
    private static $down = '';
    private static $off = '';
    private static $closedGroups = [];
    private static $images = [];

    public static function begin()
    {
        self::$down = '';
        self::$externs = [];
        self::$ran = false;
        self::$sink = [];
        self::$stubs = [];
        self::$trial = null;
        self::$settled = false;
        self::$closedGroups = [];
        self::$images = [];
    }

    public static function standDown($why)
    {
        self::$down = (string) $why;
    }

    public static function ownerOff($why)
    {
        self::$off = (string) $why;
    }

    public static function offWhy()
    {
        return self::$off !== '' ? self::$off : 'delay_off';
    }

    public static function finish()
    {
        self::$down = '';
        self::$off = '';
        self::$externs = [];
        self::$ran = false;
        self::$sink = [];
        self::$stubs = [];
        self::$trial = null;
        self::$settled = false;
        self::$closedGroups = [];
        self::$images = [];
    }

    public static function imageTargets($device)
    {
        $out = [];
        foreach (wps_ic_plan_dispatch::live('when', $device) as $entry) {
            $shape = self::shape($entry['item']);
            if (isset($shape['image'])) { $out[] = [$entry, $shape]; }
        }
        return $out;
    }

    public static function imageResult($id, $code = '', $reason = '')
    {
        self::$images[$id] = [$code, $reason];
    }

    public static function stubsAt($at)
    {
        return self::$stubs[$at] ?? [];
    }

    public static function ids(array $legs)
    {
        $out = [];
        foreach ($legs as $leg => $count) {
            if (is_string($leg) && strncmp($leg, 'w2:', 3) === 0) { $out[] = substr($leg, 3); }
        }
        return $out;
    }

    public static function entryOf($id)
    {
        return self::$sink[(string) $id]['entry'] ?? null;
    }

    public static function overrides()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('plan_script_veto_overrides') === 1;
    }

    public static function waive($id, $code)
    {
        $row = self::$sink[$id] ?? null;
        return $row !== null && wps_ic_plan_envelope::refuse($row['entry'], $code, '', self::closed($row['g'])) === null;
    }

    private static function closed($g)
    {
        if ($g === '' || (self::overrides() && empty(self::$closedGroups[$g]))) { return false; }
        foreach (self::$sink as $row) {
            if ($row['g'] === $g && ($row['code'] !== '' || $row['skip'])) { return false; }
        }
        return true;
    }

    public static function trial(callable $run, &$shadow = null)
    {
        self::$trial = [];
        $shadow = $run();
        $out = self::$trial;
        self::$trial = null;
        return $out;
    }

    public static function note($id, $verb, $why, $at)
    {
        if (self::$trial !== null) {
            if ($why !== '' && !isset(self::$trial[$id])) { self::$trial[$id] = $why; }
            return;
        }
        if (!isset(self::$sink[$id])) { return; }
        $row = &self::$sink[$id];
        if ($why === '') {
            $row['done'][$at] = true;
        } elseif ($row['code'] === '') {
            list($row['code'], $row['r']) = self::map($why);
        }
        unset($row);
    }

    public static function map($why)
    {
        if ($why === 'invalid') { return ['unsupported', 'manifest']; }
        if ($why === 'unsupported') { return ['unsupported', 'form']; }
        if ($why === 'mask_budget') { return ['over_cap', 'mask_budget']; }
        if ($why === 'no_loader') { return ['no_loader', class_exists('wps_cdn_rewrite') && self::$cspBlocks ? 'csp' : 'emit']; }
        $code = wps_ic_plan_envelope::codeOf($why);
        if ($code === '') { return ['unsupported', preg_match('/^[a-z0-9_]{1,24}$/D', (string) $why) ? (string) $why : '']; }
        return [$code, $code === $why ? '' : (preg_match('/^[a-z0-9_]{1,24}$/D', (string) $why) ? (string) $why : '')];
    }

    private static $cspBlocks = false;

    public static function targets(array $tags, array $ctx)
    {
        self::$ran = true;
        self::$cspBlocks = !empty($ctx['csp']);
        $device = $ctx['device'];
        $mine = wps_ic_plan_dispatch::live('when', $device);
        $groups = self::groups($device);
        $bound = [];
        $first = [];
        $swaps = self::swapUrls($device);
        $copies = null;
        foreach ($mine as $entry) {
            $id = (string) $entry['id'];
            self::$sink[$id] = ['entry' => $entry, 'code' => '', 'r' => '', 'ats' => [], 'done' => [], 'g' => $entry['g'], 'late' => false, 'skip' => false, 'mode' => [], 'h' => []];
            $shape = self::shape($entry['item']);
            if (isset($shape['code'])) { self::deny($id, $shape['code'], $shape['r']); continue; }
            if (isset($shape['image'])) { continue; }
            $g = $entry['g'];
            if ($g !== '' && !empty($groups[$g]['image'])) { self::deny($id, 'unsupported', 'mixed_group'); continue; }
            if ($g !== '' && $groups[$g]['other']) { self::deny($id, 'unsupported', 'mixed_group'); continue; }
            if ($g !== '' && $groups[$g]['refused']) { self::$sink[$id]['skip'] = true; continue; }
            $hits = self::bindTags($shape, $tags, $ctx);
            if (isset($hits['code'])) { self::deny($id, $hits['code'], $hits['r']); continue; }
            $first[$id] = [$entry, $shape, $hits];
        }
        $owner = [];
        foreach ($first as $id => $one) {
            foreach ($one[2] as $at) { $owner[$at][] = $id; }
        }
        foreach ($owner as $at => $who) {
            if (count($who) > 1) {
                foreach ($who as $id) { if (isset($first[$id])) { self::deny($id, 'conflict', ''); unset($first[$id]); } }
            }
        }
        foreach ($first as $id => $one) {
            list($entry, $shape, $hits) = $one;
            $tag0 = $tags[$hits[0]];
            if (in_array($shape['at'], ['drop', 'extern'], true)) {
                if ($copies === null) { $copies = isset($ctx['copies']) ? (array) call_user_func($ctx['copies']) : []; }
                if (self::maskOverCopies($hits, $copies)) {
                    self::deny($id, 'over_cap', 'mask_budget');
                    unset($first[$id]);
                    continue;
                }
                if (!self::sole($hits, $copies)) {
                    self::deny($id, 'ambiguous', '');
                    unset($first[$id]);
                    continue;
                }
                foreach ($hits as $at) {
                    $src = html_entity_decode((string) ($tags[$at]['attrs']['src'] ?? ''), ENT_QUOTES);
                    if ($src !== '' && isset($swaps[$src])) {
                        self::deny($id, 'conflict', '');
                        foreach ($swaps[$src] as $swapId) { wps_ic_plan_dispatch::conflict($swapId); }
                        unset($first[$id]);
                        continue 2;
                    }
                }
            }
            $why = self::admit($id, $entry, $shape, $hits, $tags, $ctx);
            if ($why !== null) { self::deny($id, $why[0], $why[1]); unset($first[$id]); }
        }
        $result = [];
        $rounds = count($first) + 1;
        for ($round = 0; $round < $rounds; $round++) {
            foreach ($first as $id => $one) {
                $g = $one[0]['g'];
                if ($g !== '' && self::groupRefused($g, $first)) { unset($first[$id]); self::$sink[$id]['skip'] = true; }
            }
            if (self::overrides()) {
                self::$closedGroups = [];
                $sets = [];
                foreach ($first as $id => $one) {
                    if ($one[0]['g'] === '') { continue; }
                    foreach ($one[2] as $hit) { $sets[$one[0]['g']][$hit] = $one[1]['at']; }
                }
                foreach ($sets as $g => $members) {
                    self::$closedGroups[$g] = isset($ctx['closed']) && call_user_func($ctx['closed'], $members);
                }
            }
            $result = self::build($first, $tags);
            if (!isset($ctx['trial']) || $result === []) { break; }
            $deep = false;
            foreach ($first as $id => $one) {
                $g = $one[0]['g'];
                if (in_array($one[1]['at'], ['drop', 'extern'], true) || ($g !== '' && $groups[$g]['whens'] > 1)) { $deep = true; }
            }
            self::$stubs = [];
            foreach ($first as $id => $one) {
                foreach ($one[2] as $at) { if (!empty($one[1]['stub'])) { self::$stubs[$at] = $one[1]['stub']; } }
            }
            $shadow = null;
            $verdict = self::trial(function () use ($ctx, $result, $deep) { return call_user_func($ctx['trial'], $result, $deep); }, $shadow);
            if (is_array($shadow) && isset($ctx['copies'])) {
                if ($copies === null) { $copies = (array) call_user_func($ctx['copies']); }
                foreach (self::unproven($first, $shadow, (array) call_user_func($ctx['copies'], $shadow['html']), $copies) as $id => $why) {
                    if (!isset($verdict[$id])) { $verdict[$id] = $why; }
                }
            }
            $changed = false;
            foreach ($verdict as $id => $why) {
                if (isset($first[$id])) {
                    list($code, $r) = self::map($why);
                    self::deny($id, $code, $r);
                    unset($first[$id]);
                    $changed = true;
                }
            }
            if (!$changed) { break; }
        }
        foreach ($first as $id => $one) {
            $g = $one[0]['g'];
            if ($g !== '' && self::groupRefused($g, $first)) { unset($first[$id]); self::$sink[$id]['skip'] = true; }
        }
        $result = self::build($first, $tags);
        foreach ($first as $id => $one) {
            self::$sink[$id]['ats'] = $one[2];
            self::$sink[$id]['mode'] = self::modeOf($one[1], $one[2], $tags);
            $counts = ['inline' => 0, 'attr' => 0];
            foreach ($one[2] as $at) { $counts[array_key_exists('src', $tags[$at]['attrs']) ? 'attr' : 'inline']++; }
            self::$sink[$id]['h'] = array_filter($counts);
            foreach ($one[2] as $at) {
                if (!empty($one[1]['stub'])) { self::$stubs[$at] = $one[1]['stub']; }
            }
        }
        return $result;
    }

    private static $externs = [];

    public static function externUrl($at)
    {
        return self::$externs[$at] ?? '';
    }

    public static function settle()
    {
        if (self::$settled) { return; }
        self::$settled = true;
        $acted = [];
        foreach (self::$sink as $id => $row) {
            if ($row['done'] !== []) { $acted[$row['g']][$id] = true; }
        }
        foreach (self::$sink as $id => &$row) {
            if ($row['code'] === '') {
                if ($row['code'] === '' && !$row['skip'] && $row['ats'] !== [] && count($row['done']) < count($row['ats'])) {
                    $row['code'] = 'unsupported';
                    $row['r'] = 'partial';
                } else { continue; }
            }
            $mates = $row['g'] !== '' ? ($acted[$row['g']] ?? []) : [];
            unset($mates[$id]);
            $row['late'] = $row['done'] !== [] || $mates !== [];
        }
        unset($row);
    }

    public static function bind($html, $device, array $items, callable $refuse)
    {
        self::settle();
        foreach ($items as $entry) {
            $id = (string) $entry['id'];
            $shape = self::shape($entry['item']);
            if (isset($shape['image'])) {
                list($code, $reason) = self::$images[$id] ?? ['no_loader', self::$down !== '' ? self::$down : self::offWhy()];
                if ($code !== '') { self::answer($entry, $refuse, $code, $reason); }
                continue;
            }
            if (!self::$ran && self::$down !== '') { self::answer($entry, $refuse, 'no_loader', self::$down); continue; }
            if (!self::$ran) { self::answer($entry, $refuse, 'owner_off', self::offWhy()); continue; }
            $row = self::$sink[$id] ?? null;
            if ($row === null) { self::answer($entry, $refuse, 'unsupported', 'engine'); continue; }
            if ($row['skip']) { continue; }
            if ($row['code'] !== '' && !$row['late']) { self::answer($entry, $refuse, $row['code'], $row['r']); }
        }
    }

    public static function apply($html, $device, array $items, callable $refuse, callable $write)
    {
        self::settle();
        $marks = null;
        foreach ($items as $entry) {
            $id = (string) $entry['id'];
            if (isset(self::$images[$id]) && self::$images[$id][0] === '') {
                if (preg_match('~\sdata-wpc-qw-when="(?:[^"]* )?' . preg_quote($id, '~') . '(?=[ "])~', $html) === 1) {
                    $write($id, ['attr' => 1]);
                } else { self::answer($entry, $refuse, 'unsupported', 'proof'); }
                continue;
            }
            $row = self::$sink[$id] ?? null;
            if ($row === null || $row['skip']) { continue; }
            if ($row['code'] !== '') {
                if ($entry['g'] === '') {
                    $GLOBALS['wpc_render_unshared'] = $GLOBALS['wpc_render_unshared'] ?? 'plan-refused';
                    if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); }
                }
                self::answer($entry, $refuse, $row['code'], $row['r']);
                continue;
            }
            if ($marks === null) { $marks = self::marks($html); }
            $proven = true;
            foreach ($row['mode'] as $at => $mode) {
                if ($mode === 'mark' && ($marks[$id] ?? 0) < count($row['ats'])) { $proven = false; }
            }
            if (!$proven) { self::answer($entry, $refuse, 'unsupported', 'proof'); continue; }
            foreach ($row['ats'] as $at) {
                if (isset(self::$externs[$at])) { wps_ic_plan_store::consume(self::$externs[$at]); }
            }
            $write($id, $row['h']);
        }
        return $html;
    }

    private static function answer(array $entry, callable $refuse, $code, $r)
    {
        if (self::overrides() && $code !== 'consent') {
            if (in_array($code, ['kept', 'dependency'], true) && in_array($code, $entry['ov'], true) && !self::closed($entry['g'])) {
                $code = 'dependency';
                $r = 'open_set';
            }
            $entry['ov'] = [];
        }
        if ($refuse($entry, $code, $r) === false) { $refuse($entry, 'unsupported', 'override'); }
    }

    private static function deny($id, $code, $r)
    {
        if (isset(self::$sink[$id]) && self::$sink[$id]['code'] === '') {
            self::$sink[$id]['code'] = $code;
            self::$sink[$id]['r'] = (string) $r;
        }
    }

    private static function marks($html)
    {
        $out = [];
        if (preg_match_all('/<script\b[^>]*?\sdata-wpc-p="([^"]*)"/i', $html, $found)) {
            foreach ($found[1] as $value) {
                foreach (preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) as $token) { $out[$token] = ($out[$token] ?? 0) + 1; }
            }
        }
        return $out;
    }

    private static function modeOf(array $shape, array $hits, array $tags)
    {
        $gone = $shape['at'] === 'drop' && empty($shape['stub']);
        $out = [];
        foreach ($hits as $at) { $out[$at] = $gone ? 'gone' : 'mark'; }
        return $out;
    }

    private static function build(array $first, array $tags)
    {
        $out = [];
        foreach ($first as $id => $one) {
            $verb = self::VERBS[$one[1]['at']];
            foreach ($one[2] as $at) { $out[$at][$verb]['w2:' . $id] = 1; }
        }
        ksort($out);
        return $out;
    }

    private static function groupRefused($g, array $live)
    {
        foreach (self::$sink as $id => $row) {
            if ($row['g'] === $g && $row['code'] !== '') { return true; }
        }
        return false;
    }

    private static function sole(array $hits, array $copies)
    {
        $keys = [];
        foreach ($hits as $at) {
            if (!isset($copies[$at])) { return false; }
            foreach (['u', 'i', 'w'] as $axis) {
                if (isset($copies[$at][$axis])) { $keys[$axis . ':' . $copies[$at][$axis]] = true; }
            }
        }
        foreach ($copies as $at => $copy) {
            if (in_array($at, $hits, true)) { continue; }
            foreach (['u', 'i', 'w'] as $axis) {
                if (isset($copy[$axis], $keys[$axis . ':' . $copy[$axis]])) { return false; }
            }
        }
        return true;
    }

    private static function maskOverCopies(array $hits, array $copies)
    {
        $inline = false;
        foreach ($hits as $at) {
            if (!isset($copies[$at])) { continue; }
            if (!empty($copies[$at]['mo'])) { return true; }
            if (!isset($copies[$at]['u'])) { $inline = true; }
        }
        if (!$inline) { return false; }
        foreach ($copies as $copy) {
            if (!empty($copy['mo'])) { return true; }
        }
        return false;
    }

    private static function unproven(array $first, array $shadow, array $after, array $before)
    {
        $marks = self::marks((string) $shadow['html']);
        $out = [];
        foreach ($first as $id => $one) {
            $marked = !($one[1]['at'] === 'drop' && empty($one[1]['stub']));
            if ($marked && ($marks[$id] ?? 0) < count($one[2])) { $out[$id] = 'proof'; continue; }
            if ($one[1]['at'] !== 'drop') { continue; }
            $keys = [];
            $inline = false;
            $maskOver = false;
            foreach ($one[2] as $at) {
                if (!empty($before[$at]['mo'])) { $maskOver = true; }
                if (isset($before[$at]) && !isset($before[$at]['u'])) { $inline = true; }
                foreach (['u', 'i', 'w', 'p'] as $axis) {
                    if (isset($before[$at][$axis])) { $keys[$axis . ':' . $before[$at][$axis]] = true; }
                }
            }
            $live = false;
            foreach ($after as $copy) {
                if ($inline && !empty($copy['mo'])) { $maskOver = true; }
                foreach (['u', 'i', 'w'] as $axis) { if (isset($copy[$axis], $keys[$axis . ':' . $copy[$axis]])) { $live = true; } }
            }
            foreach ((array) ($shadow['registry'] ?? []) as $copy) {
                if ($inline && !empty($copy['mo'])) { $maskOver = true; }
                foreach (['p', 'i', 'w'] as $axis) { if (isset($copy[$axis], $keys[$axis . ':' . $copy[$axis]])) { $live = true; } }
            }
            if ($maskOver) { $out[$id] = 'mask_budget'; }
            elseif ($live || $keys === []) { $out[$id] = 'proof'; }
        }
        return $out;
    }

    private static function swapUrls($device)
    {
        $out = [];
        foreach (wps_ic_plan_dispatch::live('swap', $device) as $entry) {
            $item = $entry['item'];
            if (!is_object($item)) { continue; }
            if (isset($item->match) && is_object($item->match) && isset($item->match->v) && is_string($item->match->v)) { $out[$item->match->v][] = (string) $entry['id']; }
            if (isset($item->to) && is_string($item->to) && $item->to !== '') { $out[$item->to][] = (string) $entry['id']; }
        }
        return $out;
    }

    private static function groups($device)
    {
        $out = [];
        foreach (wps_ic_plan_envelope::forRender($device) as $entry) {
            $g = $entry['g'];
            if ($g === '') { continue; }
            if (!isset($out[$g])) { $out[$g] = ['other' => false, 'refused' => false, 'whens' => 0]; }
            if ($entry['verb'] !== 'when') { $out[$g]['other'] = true; }
            else {
                $out[$g]['whens']++;
                $shape = self::shape($entry['item']);
                if (isset($shape['image'])) { $out[$g]['image'] = true; }
                if ($entry['w'] !== null) { $out[$g]['refused'] = true; }
            }
        }
        return $out;
    }

    public static function shape($item)
    {
        $bad = function ($code, $r) { return ['code' => $code, 'r' => $r]; };
        if (!is_object($item)) { return $bad('invalid', 'item'); }
        $match = property_exists($item, 'match') && is_object($item->match) ? $item->match : null;
        if ($match === null || !isset($match->by) || !is_string($match->by) || !in_array($match->by, ['url', 'id', 'sha1_16'], true)
            || !isset($match->v) || !is_string($match->v) || $match->v === '' || strlen($match->v) > 2048) { return $bad('invalid', 'match'); }
        if ($match->by === 'sha1_16' && !preg_match('/^[0-9a-f]{16}$/D', $match->v)) { return $bad('invalid', 'match'); }
        if (!property_exists($match, 't') || !is_string($match->t)) { return $bad('invalid', 'match'); }
        if (property_exists($match, 'h') && ($match->by !== 'id' || !is_string($match->h) || !preg_match('/^[0-9a-f]{16}$/D', $match->h))) { return $bad('invalid', 'match'); }
        if (property_exists($match, 'n') && (!is_int($match->n) || $match->n < 1)) { return $bad('invalid', 'match'); }
        if (!isset($item->at) || !is_string($item->at) || !in_array($item->at, self::ATS, true)) { return $bad('invalid', 'at'); }
        $stub = [];
        if (property_exists($item, 'stub')) {
            if (!is_array($item->stub) || count($item->stub) > 4 || !in_array($item->at, self::STUB_AT, true)) { return $bad('invalid', 'stub'); }
            foreach ($item->stub as $name) {
                if (!wps_ic_plan_rules::stubName($name, 48)) { return $bad('invalid', 'stub'); }
                $stub[$name] = $name;
            }
        }
        $image = in_array($match->t, ['img', 'source'], true) && $item->at === 'after_lcp';
        if ($image && (!in_array($match->by, ['url', 'id'], true) || $stub !== [] || isset($match->h))) {
            return $bad('unsupported', 'match');
        }
        if ($match->t !== 'script' && !$image) {
            return $bad(in_array($match->t, self::OTHER_TARGETS, true) ? 'unsupported' : 'invalid', in_array($match->t, self::OTHER_TARGETS, true) ? 'target' : 'match');
        }
        return ['by' => $match->by, 'v' => $match->v, 'h' => property_exists($match, 'h') ? $match->h : null, 'n' => property_exists($match, 'n') ? $match->n : null,
            'at' => $item->at, 'stub' => array_values($stub)] + ($image ? ['image' => $match->t] : []);
    }

    private static function bindTags(array $shape, array $tags, array $ctx)
    {
        $hits = [];
        $over = false;
        foreach ($tags as $at => $tag) {
            $attrs = $tag['attrs'];
            $hasSrc = array_key_exists('src', $attrs);
            if ($shape['by'] === 'url') {
                if ($hasSrc && html_entity_decode((string) $attrs['src'], ENT_QUOTES) === $shape['v']) { $hits[] = $at; }
            } elseif ($shape['by'] === 'id') {
                if (array_key_exists('id', $attrs) && (string) $attrs['id'] === $shape['v']) { $hits[] = $at; }
            } elseif (!$hasSrc) {
                if (!empty($tag['mask_over'])) { $over = true; }
                elseif (isset($tag['inline16']) && $tag['inline16'] === $shape['v']) { $hits[] = $at; }
            }
        }
        if ($shape['by'] === 'id' && count($hits) > 1) { return ['code' => 'ambiguous', 'r' => '']; }
        if ($shape['by'] === 'id' && $shape['h'] !== null) {
            if (count($hits) === 1 && !empty($tags[$hits[0]]['mask_over'])) { return ['code' => 'over_cap', 'r' => 'mask_budget']; }
            $hits = array_values(array_filter($hits, function ($at) use ($tags, $shape) { return isset($tags[$at]['inline16']) && $tags[$at]['inline16'] === $shape['h']; }));
        }
        if ($shape['by'] === 'sha1_16' && $over) { return ['code' => 'over_cap', 'r' => 'mask_budget']; }
        if ($hits === []) { return ['code' => 'not_on_page', 'r' => '']; }
        if ($shape['n'] !== null && $shape['n'] !== count($hits)) { return ['code' => 'ambiguous', 'r' => '']; }
        return $hits;
    }

    private static function admit($id, array $entry, array $shape, array $hits, array $tags, array $ctx)
    {
        $at = $shape['at'];
        foreach ($hits as $hit) {
            $tag = $tags[$hit];
            $attrs = $tag['attrs'];
            $inline = !array_key_exists('src', $attrs);
            if (strcasecmp((string) ($attrs['type'] ?? ''), 'module') === 0 || array_key_exists('nomodule', $attrs)) {
                $row = wps_ic_plan_envelope::refuse($entry, 'module');
                if ($row !== null) { return ['module', '']; }
                if (!self::overrides() && ($at !== 'eager' || array_key_exists('nomodule', $attrs))) { return ['unsupported', 'module']; }
            }
            if ($at === 'extern' && !$inline) { return ['invalid', 'at']; }
            if ((in_array($at, self::TIMED, true) || ($at === 'drop' && $shape['stub'] !== []) || $at === 'extern') && empty($ctx['can'])) {
                return ['no_loader', !empty($ctx['csp']) ? 'csp' : 'emit'];
            }
            if ($at === 'extern') {
                foreach (['async', 'defer', 'integrity'] as $name) {
                    if (array_key_exists($name, $attrs)) { return ['unsupported', 'attributes']; }
                }
                $body = call_user_func($ctx['body'], substr($tag['tag'], strlen($tag['open']), -9));
                $mask = wps_ic_plan_mask::fromPlan();
                $masked = $mask === [] ? $body : wps_ic_plan_mask::apply($body, $mask);
                if ($mask !== [] && wps_ic_plan_mask::lastExceeded()) { return ['over_cap', 'mask_budget']; }
                if ($masked !== $body) { return ['unsupported', 'nonce']; }
                list($url, $why) = wps_ic_plan_store::inlineScript($body, function_exists('wpc_crit_push_url_key') ? (string) wpc_crit_push_url_key() : '');
                if ($why !== null) { return $why === ['not_landed', 'pending'] ? ['not_landed', ''] : $why; }
                self::$externs[$hit] = $url;
            }
        }
        return null;
    }
}

class wps_ic_plan_when_rules
{
    private $inner;
    private $dry;

    public function __construct($inner, $dry = false)
    {
        $this->inner = $inner;
        $this->dry = $dry;
    }

    public function dry()
    {
        return new self($this->inner, true);
    }

    public function __call($name, array $args)
    {
        return call_user_func_array([$this->inner, $name], $args);
    }

    public function record($verb, array $legs, $why = '', $at = null, $legacy = null)
    {
        $rest = [];
        foreach ($legs as $leg => $count) {
            if (is_string($leg) && strncmp($leg, 'w2:', 3) === 0) { wps_ic_plan_verb_when::note(substr($leg, 3), $verb, (string) $why, $at); }
            else { $rest[$leg] = $count; }
        }
        if ($rest !== [] && !$this->dry) { $this->inner->record($verb, $rest, $legacy === null ? $why : $legacy, $at); }
    }

    public function waive($code, array $legs)
    {
        $ids = wps_ic_plan_verb_when::ids($legs);
        if ($ids === [] || count($ids) !== count($legs)) { return false; }
        foreach ($ids as $id) {
            if (!wps_ic_plan_verb_when::waive($id, $code)) { return false; }
        }
        return true;
    }

    public function inlineStubs($at)
    {
        return array_values(array_unique(array_merge(call_user_func([$this->inner, 'inlineStubs'], $at), wps_ic_plan_verb_when::stubsAt($at))));
    }
}

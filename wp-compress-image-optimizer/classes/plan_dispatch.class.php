<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan_dispatch.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
include_once __DIR__ . '/plan_store.class.php';
include_once __DIR__ . '/plan/verb_u1.php';
include_once __DIR__ . '/plan/verb_u2.php';
include_once __DIR__ . '/plan/verb_u3.php';
include_once __DIR__ . '/plan/tag.php';
include_once __DIR__ . '/plan/verb_attr.php';
include_once __DIR__ . '/plan/verb_head.php';
include_once __DIR__ . '/plan/verb_loader.php';
include_once __DIR__ . '/plan/evidence.php';
include_once __DIR__ . '/plan/verb_when.php';
include_once __DIR__ . '/plan/verb_u7.php';
include_once __DIR__ . '/plan/verb_u9.php';
include_once __DIR__ . '/plan/verb_cv_sections.php';
include_once __DIR__ . '/plan/verb_poster_after_lcp.php';

class wps_ic_plan_dispatch
{
    const SKIP_FILE = 'plan_skip.json';
    const REGISTRY = ['swap' => 'wps_ic_plan_verb_u1', 'copy' => 'wps_ic_plan_verb_u2', 'asset' => 'wps_ic_plan_verb_u3', 'attr' => 'wps_ic_plan_verb_attr', 'head' => 'wps_ic_plan_verb_head', 'css' => 'wps_ic_plan_verb_u7', 'first_frame' => 'wps_ic_plan_verb_u9', 'loader' => 'wps_ic_plan_verb_loader', 'when' => 'wps_ic_plan_verb_when',
        'cv_sections' => 'wps_ic_plan_verb_cv_sections', 'poster_after_lcp' => 'wps_ic_plan_verb_poster_after_lcp'];

    private static $late = false;
    private static $seam = [];
    private static $final = null;
    private static $deferred = [];
    private static $early = null;
    private static $earlySeq = [];
    private static $conflict = [];
    private static $snap = null;

    public static function late()
    {
        return self::$late;
    }

    public static function sizer()
    {
        return isset(self::$seam['sizer']) && is_callable(self::$seam['sizer']) ? self::$seam['sizer'] : null;
    }

    public static function preloads()
    {
        return isset(self::$seam['preloads']) && is_object(self::$seam['preloads']) ? self::$seam['preloads'] : null;
    }

    public static function fontPreloadUrl($url)
    {
        $faces = self::$seam['fontFaces'] ?? null;
        return $faces === null ? $url : $faces->deliveryUrl($url);
    }

    public static function lazy()
    {
        return isset(self::$seam['lazy']) && is_object(self::$seam['lazy']) ? self::$seam['lazy'] : null;
    }

    public static function finalBytes($html)
    {
        if (self::$final === null) {
            self::$final = isset(self::$seam['final']) && is_callable(self::$seam['final']) ? (string) call_user_func(self::$seam['final'], (string) $html) : (string) $html;
        }
        return self::$final;
    }

    public static function defer(callable $work)
    {
        self::$deferred[] = $work;
    }

    public static function live($verb, $device)
    {
        $out = [];
        if (wps_ic_plan_envelope::read()['st'] !== 'ok') { return $out; }
        $held = self::held($device);
        foreach (wps_ic_plan_envelope::forRender($device) as $entry) {
            if ($entry['w'] === null && !isset($held[self::skipKey($entry)]) && ($verb === null || $entry['verb'] === $verb)) { $out[] = $entry; }
        }
        return $out;
    }

    public static function conflict($id = null)
    {
        if ($id === null) { self::$conflict = []; return false; }
        if (is_string($id) && $id !== '') { self::$conflict[$id] = true; }
        return isset(self::$conflict[$id]);
    }

    private static function reset()
    {
        self::$conflict = [];
        self::$snap = null;
        if (class_exists('wps_ic_plan_mask', false)) { wps_ic_plan_mask::reset(); }
        foreach (self::REGISTRY as $class) {
            if (method_exists($class, 'finish')) { $class::finish(); }
        }
    }

    public static function probe($original, $swapped)
    {
        return isset(self::$seam['probe']) && is_callable(self::$seam['probe']) ? (string) call_user_func(self::$seam['probe'], (string) $original, (string) $swapped) : '';
    }

    private static function scriptSwap(array $entry)
    {
        return $entry['verb'] === 'swap' && is_object($entry['item']) && isset($entry['item']->kind) && $entry['item']->kind === 'script';
    }

    public static function run($html, $device, array $seam = [], $phase = 'late')
    {
        $html = (string) $html;
        $early = $phase === 'early';
        if (!$early) {
            $before = self::$early;
            self::$early = null;
        }
        if ($early || $before === null) { wps_ic_plan_store::begin(); }
        if (wps_ic_plan_envelope::read()['st'] !== 'ok') { if ($early) { self::$early = []; } else { self::reset(); } return [$html, []]; }
        self::$seam = $seam;
        self::$final = null;
        self::$deferred = [];
        $rows = $early || $before === null ? [] : $before;
        $seq = $early || $before === null ? [] : self::$earlySeq;
        $tick = count($seq);
        $held = self::held($device);
        $legs = wps_ic_plan_envelope::forRender($device);
        $mixed = [];
        foreach ($legs as $entry) {
            if ($entry['g'] !== '' && !self::scriptSwap($entry)) { $mixed[$entry['g']] = true; }
        }
        $all = [];
        $pos = [];
        $rank = [];
        foreach ($legs as $at => $entry) {
            $pos[$entry['id']] = $at;
            $rank[$entry['id']] = wps_ic_plan_envelope::VERBS[$entry['verb']] ?? 0;
        }
        $stamp = function ($stage) use (&$rows, &$seq, &$tick, $pos, $rank) {
            foreach ($rows as $id => $row) {
                if (!isset($seq[$id])) { $seq[$id] = [$stage, in_array($stage, [2, 4, 6], true) ? ($rank[$id] ?? 0) : 0, $pos[$id] ?? 0, $tick++]; }
            }
        };
        foreach ($legs as $entry) {
            if (isset($rows[$entry['id']])) { continue; }
            $mine = self::scriptSwap($entry) && ($entry['g'] === '' || !isset($mixed[$entry['g']]));
            if (($early && !$mine) || (!$early && $mine && $before !== null)) { continue; }
            if ($entry['w'] === null && isset(self::$conflict[$entry['id']])) {
                $rows[$entry['id']] = wps_ic_plan_envelope::refuse($entry, 'conflict');
            } elseif ($entry['w'] !== null) {
                $rows[$entry['id']] = wps_ic_plan_envelope::refuse($entry, $entry['w'], $entry['r']);
            } elseif (isset($held[self::skipKey($entry)]) && $held[self::skipKey($entry)]['id'] === $entry['id']) {
                $rows[$entry['id']] = ['id' => $entry['id']] + $held[self::skipKey($entry)];
            }
            $all[] = $entry;
        }
        $stamp(0);
        $refuse = function (array $entry, $code, $r = '', $closed = false) use (&$rows) {
            $row = wps_ic_plan_envelope::refuse($entry, $code, $r, $closed);
            if ($row === null) { return false; }
            if (!isset($rows[$entry['id']])) { $rows[$entry['id']] = $row; }
            return true;
        };
        $live = self::spread($all, $rows);
        $stamp(1);
        foreach (self::byVerb($live) as $verb => $items) {
            $class = self::REGISTRY[$verb];
            $class::bind($html, $device, $items, $refuse);
            $stamp(2);
        }
        $entries = self::spread($all, $rows);
        $stamp(3);
        $skip = [];
        $refused = [];
        $out = $html;
        $used = wps_ic_plan_store::checkpoint();
        for ($round = 0; $round <= count($entries); $round++) {
            wps_ic_plan_store::restore($used);
            $out = $html;
            self::$deferred = [];
            $acted = [];
            $late = [];
            $write = function ($id, array $h = [], $r = '') use (&$acted) {
                $acted[$id] = ['id' => (string) $id, 'a' => 1, 'w' => '', 'h' => $h] + ($r === '' ? [] : ['r' => (string) $r]);
            };
            $lateRefuse = function (array $entry, $code, $r = '', $closed = false) use (&$late) {
                $row = wps_ic_plan_envelope::refuse($entry, $code, $r, $closed);
                if ($row === null) { return false; }
                $late[$entry['id']] = ['entry' => $entry, 'row' => $row];
                return true;
            };
            $live = array_values(array_filter($entries, function ($entry) use ($skip, $refused) { return !isset($refused[$entry['id']]) && ($entry['g'] === '' || !isset($skip[$entry['g']])); }));
            $groups = self::byVerb($live);
            foreach ($groups as $verb => $items) {
                $class = self::REGISTRY[$verb];
                if (!method_exists($class, 'refs')) { continue; }
                foreach ($items as $entry) {
                    foreach ($class::refs($entry) as $url) { wps_ic_plan_store::consume($url); }
                }
            }
            foreach ($groups as $verb => $items) {
                $class = self::REGISTRY[$verb];
                $out = (string) $class::apply($out, $device, $items, $lateRefuse, $write);
            }
            $freed = [];
            do {
                $more = false;
                foreach ($late as $id => $hit) {
                    if (isset($freed[$id])) { continue; }
                    $freed[$id] = true;
                    $class = self::REGISTRY[$hit['entry']['verb']] ?? '';
                    if ($class === '' || !method_exists($class, 'refs')) { continue; }
                    foreach ($class::refs($hit['entry']) as $url) { wps_ic_plan_store::unconsume($url); }
                    if ($hit['entry']['g'] === '') { $refused[$id] = true; }
                    foreach ($live as $entry) {
                        if (!isset($acted[$entry['id']]) || !in_array($entry['verb'], ['copy', 'asset'], true)) { continue; }
                        list($spec) = wps_ic_plan_store::spec($entry['verb'], $entry['item']);
                        if ($spec !== null && !wps_ic_plan_store::used($spec['sha'])) { unset($acted[$entry['id']]); }
                    }
                }
                foreach ($live as $entry) {
                    if ($entry['g'] !== '' && !isset($acted[$entry['id']]) && !isset($late[$entry['id']])) {
                        $lateRefuse($entry, 'unsupported', 'unused');
                        $more = true;
                    }
                }
            } while ($more);
            $again = false;
            foreach ($late as $id => $hit) {
                $rows[$id] = $hit['row'];
                $stamp(4);
                $g = $hit['entry']['g'];
                if ($g !== '' && !isset($skip[$g])) { $skip[$g] = $id; $again = true; }
                elseif ($g === '' && $hit['entry']['verb'] === 'when') { $skip[self::skipKey($hit['entry'])] = $id; }
            }
            if (!$again) {
                foreach ($acted as $id => $row) {
                    if (!isset($rows[$id])) { $rows[$id] = $row; }
                }
                foreach ($live as $entry) {
                    if (in_array($entry['verb'], ['copy', 'asset'], true) && !isset($rows[$entry['id']])) {
                        $rows[$entry['id']] = ['id' => $entry['id'], 'a' => 0, 'w' => 'not_on_page', 'r' => 'unused', 'h' => []];
                    }
                }
                $stamp(6);
                break;
            }
            self::$late = true;
            foreach ($entries as $entry) {
                if ($entry['g'] !== '' && isset($skip[$entry['g']]) && $entry['id'] !== $skip[$entry['g']]) {
                    $rows[$entry['id']] = ['id' => $entry['id'], 'a' => 0, 'w' => 'group', 'gi' => $skip[$entry['g']], 'r' => 'late'];
                }
            }
            $stamp(5);
        }
        if ($skip !== []) { self::hold($device, $skip, $rows); }
        foreach (self::$deferred as $work) {
            call_user_func($work);
        }
        self::$deferred = [];
        self::$seam = [];
        self::$final = null;
        if (self::$late) {
            $GLOBALS['wpc_render_unshared'] = $GLOBALS['wpc_render_unshared'] ?? 'plan-late';
            if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); }
        }
        if (!$early) { self::reset(); }
        uasort($seq, function ($a, $b) {
            for ($i = 0; $i < 4; $i++) {
                if ($a[$i] !== $b[$i]) { return $a[$i] < $b[$i] ? -1 : 1; }
            }
            return 0;
        });
        $ordered = [];
        foreach ($seq as $id => $key) {
            if (isset($rows[$id])) { $ordered[$id] = $rows[$id]; }
        }
        if ($early) { self::$early = $ordered; self::$earlySeq = $seq; }
        return [$out, $ordered];
    }

    public static function held($device)
    {
        $at = self::skipAt();
        if ($at === null) { return []; }
        $key = $at['path'] . '|' . $at['gen'] . '|' . $at['pv'] . '|' . $at['ev'];
        if (self::$snap === null || self::$snap[0] !== $key) { self::$snap = [$key, self::skipRead($at)]; }
        $held = self::$snap[1][$device === 'mobile' ? 'm' : 'd'];
        if ($held === []) { return []; }
        $keys = self::skipKeys($device);
        foreach ($held as $g => $row) {
            if (!isset($keys[$g]) || ($row['k'] ?? '') !== $keys[$g]) { unset($held[$g]); } else { unset($held[$g]['k']); }
        }
        return $held;
    }

    private static function skipRead(array $at)
    {
        if (!@is_file($at['path'])) { return self::skipDoc('', $at); }
        $fh = @fopen($at['path'], 'rb');
        if ($fh === false) { return self::skipDoc('', $at); }
        $raw = @flock($fh, LOCK_SH) ? (string) stream_get_contents($fh) : '';
        @flock($fh, LOCK_UN);
        fclose($fh);
        return self::skipDoc($raw, $at);
    }

    private static function skipKey(array $entry)
    {
        return $entry['g'] !== '' ? $entry['g'] : 'id:' . $entry['id'];
    }

    private static function skipKeys($device)
    {
        $by = [];
        foreach (wps_ic_plan_envelope::forRender($device) as $entry) {
            if ($entry['g'] === '' && $entry['verb'] !== 'when') { continue; }
            $item = $entry['item'];
            if (is_bool($item->same ?? null)) {
                $item = clone $item;
                unset($item->same);
            }
            $by[self::skipKey($entry)][$entry['id']] = [$entry['verb'], $item];
        }
        $out = [];
        foreach ($by as $g => $members) {
            ksort($members);
            $out[$g] = md5((string) json_encode($members));
        }
        return $out;
    }

    private static function hold($device, array $skip, array $rows)
    {
        $at = self::skipAt();
        if ($at === null) { return; }
        $add = [];
        $keys = self::skipKeys($device);
        foreach ($skip as $g => $id) {
            if (!isset($keys[$g])) { continue; }
            $row = $rows[$id] ?? null;
            if (!is_array($row) || !empty($row['a']) || !isset($row['w']) || !in_array($row['w'], wps_ic_plan_envelope::CODES, true) || $row['w'] === 'group') { continue; }
            $add[(string) $g] = ['id' => (string) $id, 'a' => 0, 'w' => $row['w'], 'k' => $keys[$g]] + (isset($row['r']) && is_string($row['r']) ? ['r' => $row['r']] : []);
        }
        if ($add === []) { return; }
        $fh = @fopen($at['path'], 'c+');
        if ($fh === false) { return; }
        if (@flock($fh, LOCK_EX)) {
            $raw = (string) stream_get_contents($fh);
            $doc = self::skipDoc($raw, $at);
            $leg = $device === 'mobile' ? 'm' : 'd';
            $doc[$leg] = array_replace($doc[$leg], $add);
            $json = json_encode(['gen' => $at['gen'], 'pv' => $at['pv'], 'ev' => $at['ev'], 'm' => (object) $doc['m'], 'd' => (object) $doc['d']], JSON_UNESCAPED_SLASHES);
            if (is_string($json) && $json !== $raw) {
                ftruncate($fh, 0);
                rewind($fh);
                fwrite($fh, $json);
                fflush($fh);
            }
            @flock($fh, LOCK_UN);
        }
        fclose($fh);
    }

    private static function skipAt()
    {
        $read = wps_ic_plan_envelope::read();
        $dir = wps_ic_plan_envelope::folder();
        if ($read['st'] !== 'ok' || $dir === '' || !@is_dir($dir)) { return null; }
        return ['path' => rtrim($dir, '/') . '/' . self::SKIP_FILE, 'gen' => (string) $read['gen'], 'pv' => (int) $read['pv'], 'ev' => defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : ''];
    }

    private static function skipDoc($raw, array $at)
    {
        $doc = $raw === '' ? null : json_decode($raw, true);
        $out = ['m' => [], 'd' => []];
        if (!is_array($doc) || ($doc['gen'] ?? null) !== $at['gen'] || ($doc['pv'] ?? null) !== $at['pv'] || ($doc['ev'] ?? null) !== $at['ev']) { return $out; }
        foreach (['m', 'd'] as $leg) {
            foreach (isset($doc[$leg]) && is_array($doc[$leg]) ? $doc[$leg] : [] as $g => $row) {
                $g = (string) $g;
                if (!preg_match('/^(?:[a-z0-9]{1,12}|id:[a-z0-9]{10})$/D', $g) || !is_array($row) || !isset($row['id'], $row['w']) || !is_string($row['id'])
                    || (strncmp($g, 'id:', 3) === 0 && substr($g, 3) !== $row['id'])
                    || !is_string($row['w']) || $row['w'] === 'group' || !in_array($row['w'], wps_ic_plan_envelope::CODES, true)) { continue; }
                $out[$leg][$g] = ['id' => $row['id'], 'a' => 0, 'w' => $row['w'], 'k' => isset($row['k']) && is_string($row['k']) ? $row['k'] : ''] + (isset($row['r']) && is_string($row['r']) && preg_match('/^[a-z0-9_]{1,24}$/D', $row['r']) ? ['r' => $row['r']] : []);
            }
        }
        return $out;
    }

    private static function byVerb(array $entries)
    {
        $out = [];
        foreach ($entries as $entry) {
            if (isset(self::REGISTRY[$entry['verb']])) { $out[$entry['verb']][] = $entry; }
        }
        uksort($out, function ($a, $b) { return wps_ic_plan_envelope::VERBS[$a] - wps_ic_plan_envelope::VERBS[$b]; });
        return $out;
    }

    private static function spread(array $all, array &$rows)
    {
        $first = [];
        foreach ($all as $entry) {
            $row = $rows[$entry['id']] ?? null;
            if ($entry['g'] !== '' && $row !== null && empty($row['a']) && $row['w'] !== 'group' && !isset($first[$entry['g']])) {
                $first[$entry['g']] = [$entry['id'], $row['w']];
            }
        }
        $live = [];
        foreach ($all as $entry) {
            if (isset($rows[$entry['id']])) { continue; }
            if ($entry['g'] !== '' && isset($first[$entry['g']])) {
                $rows[$entry['id']] = ['id' => $entry['id'], 'a' => 0, 'w' => 'group', 'gi' => $first[$entry['g']][0], 'r' => $first[$entry['g']][1]];
                continue;
            }
            $live[] = $entry;
        }
        return $live;
    }
}

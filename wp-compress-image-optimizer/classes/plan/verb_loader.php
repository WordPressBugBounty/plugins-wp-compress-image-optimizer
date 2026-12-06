<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan/verb_loader.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


class wps_ic_plan_verb_loader
{
    const MIN_MS = 8;
    const MAX_MS = 50;

    public static function bind($html, $device, array $items, callable $refuse)
    {
        $configs = self::configs($html);
        foreach ($items as $entry) {
            $item = $entry['item'];
            if (!is_object($item)) { $refuse($entry, 'invalid'); continue; }
            if ($configs === null) { $refuse($entry, 'unsupported', 'regex'); continue; }
            $bad = self::shape($item);
            if ($bad !== null) { $refuse($entry, $bad['code'], $bad['r']); continue; }
            if ($configs === []) { $refuse($entry, 'owner_off', class_exists('wps_ic_plan_verb_when') ? wps_ic_plan_verb_when::offWhy() : 'delay_off'); continue; }
            foreach ($configs as $config) {
                if ($config['json'] === null) { $refuse($entry, 'unsupported', 'cfg'); continue 2; }
            }
        }
    }

    public static function shape($item)
    {
        if (property_exists($item, 'task_ms') && !is_int($item->task_ms)) { return ['code' => 'invalid', 'r' => 'task_ms']; }
        if (!property_exists($item, 'off')) { return null; }
        if (!is_array($item->off) || count($item->off) > 16) { return ['code' => 'invalid', 'r' => 'off']; }
        $bad = null;
        foreach ($item->off as $step) {
            if (!is_string($step)) { return ['code' => 'invalid', 'r' => 'off']; }
            if (!in_array($step, wps_ic_plan_envelope::LOADER_STEPS, true)) { $bad = ['code' => 'unsupported', 'r' => 'step']; }
        }
        return $bad;
    }

    public static function apply($html, $device, array $items, callable $refuse, callable $write)
    {
        $task = null;
        $off = null;
        foreach ($items as $entry) {
            $item = $entry['item'];
            if (property_exists($item, 'task_ms')) {
                $value = max(self::MIN_MS, min(self::MAX_MS, $item->task_ms));
                $task = $task === null ? $value : min($task, $value);
            }
            if (property_exists($item, 'off')) {
                $off = array_values(array_unique(array_merge($off === null ? [] : $off, $item->off)));
            }
        }
        $written = 0;
        $ids = [];
        foreach ($items as $entry) { $ids[] = (string) $entry['id']; }
        $edits = [];
        $broken = false;
        $configs = self::configs($html);
        if ($configs === null) {
            foreach ($items as $entry) { $refuse($entry, 'unsupported', 'regex'); }
            return $html;
        }
        foreach ($configs as $config) {
            $body = $config['body'];
            $json = $config['json'];
            if ($task !== null) {
                $now = isset($json['taskMs']) && is_int($json['taskMs']) ? min($json['taskMs'], $task) : $task;
                $body = self::put($body, 'taskMs', $now, array_key_exists('taskMs', $json));
                if ($body === null) { $broken = true; break; }
            }
            if ($off !== null) {
                $now = isset($json['offSteps']) && is_array($json['offSteps']) ? array_values(array_unique(array_merge($json['offSteps'], $off))) : $off;
                $body = self::put($body, 'offSteps', $now, array_key_exists('offSteps', $json));
                if ($body === null) { $broken = true; break; }
            }
            if ($body === $config['body']) { continue; }
            $edits[$config['at']] = [strlen($config['body']), $body];
            $mark = self::mark($html, $config['at'], $ids);
            if ($mark !== null) { $edits[$mark[0]] = [$mark[1], $mark[2]]; }
            $written++;
        }
        if ($broken) {
            foreach ($items as $entry) { $refuse($entry, 'unsupported', 'regex'); }
            return $html;
        }
        krsort($edits);
        foreach ($edits as $at => $edit) {
            $html = substr($html, 0, $at) . $edit[1] . substr($html, $at + $edit[0]);
        }
        $shared = wps_ic_plan_envelope::combined();
        foreach ($items as $entry) {
            if ($shared && $written === 0) { $refuse($entry, 'page_owns', 'no_change'); continue; }
            $write($entry['id'], $written > 0 ? ['inline' => $written] : []);
        }
        return $html;
    }

    private static function mark($html, $at, array $ids)
    {
        $open = strrpos(substr($html, 0, $at), '<script');
        if ($open === false) { return null; }
        $close = strpos($html, '>', $open);
        if ($close === false || $close > $at || stripos(substr($html, $open, $at - $open), '</script') !== false) { return null; }
        $edit = wps_ic_plan_rules::markEdit(substr($html, $open, $close - $open + 1), $ids);
        return $edit === null ? null : [$open + $edit[0], $edit[1], $edit[2]];
    }

    private static function put($body, $key, $value, $exists)
    {
        $encoded = json_encode($value);
        if ($exists) {
            $pattern = $key === 'taskMs' ? '/"taskMs":-?[0-9.eE+-]+/' : '/"offSteps":\[[^\]]*\]/';
            $next = preg_replace($pattern, '"' . $key . '":' . str_replace(['\\', '$'], ['\\\\', '\\$'], $encoded), $body, 1);
            return is_string($next) ? $next : null;
        }
        return substr($body, 0, -1) . ($body === '{}' ? '' : ',') . '"' . $key . '":' . $encoded . '}';
    }

    
    private static function configs($html)
    {
        $out = [];
        $glue = ';var wpcDelayV3Cfg=';
        $found = preg_match_all('#<script\b[^>]*\sid="wpc-delay-v3-registry"[^>]*>var wpcScriptRegistry=#', $html, $tags, PREG_OFFSET_CAPTURE);
        if ($found === false) { return null; }
        if ($found === 0) { return $out; }
        foreach ($tags[0] as $tag) {
            $from = $tag[1] + strlen($tag[0]);
            $limit = stripos($html, '</script', $from);
            $registryEnd = isset($html[$from]) && $html[$from] === '[' ? self::objectEnd($html, $from) : null;
            if ($limit === false || $registryEnd === null || substr($html, $registryEnd + 1, strlen($glue) + 1) !== $glue . '{') {
                $out[] = ['at' => $from, 'body' => '{', 'json' => null];
                continue;
            }
            $start = $registryEnd + strlen($glue) + 1;
            $end = self::objectEnd($html, $start);
            if ($end === null || $end >= $limit) {
                $out[] = ['at' => $start, 'body' => '{', 'json' => null];
                continue;
            }
            $body = substr($html, $start, $end - $start + 1);
            $json = json_decode($body, true);
            $out[] = ['at' => $start, 'body' => $body, 'json' => is_array($json) ? $json : null];
        }
        return $out;
    }

    private static function objectEnd($s, $start)
    {
        $closer = $s[$start] === '[' ? ']' : '}';
        $depth = 0;
        $quoted = false;
        $length = strlen($s);
        for ($i = $start; $i < $length; $i++) {
            $c = $s[$i];
            if ($quoted) {
                if ($c === '\\') { $i++; }
                elseif ($c === '"') { $quoted = false; }
                continue;
            }
            if ($c === '"') { $quoted = true; }
            elseif ($c === '{' || $c === '[') { $depth++; }
            elseif ($c === '}' || $c === ']') {
                $depth--;
                if ($depth === 0) { return $c === $closer ? $i : null; }
            }
        }
        return null;
    }
}

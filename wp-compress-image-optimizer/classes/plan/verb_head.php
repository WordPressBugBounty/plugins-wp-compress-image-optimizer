<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan/verb_head.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


class wps_ic_plan_verb_head
{
    const RELS = ['preload', 'modulepreload', 'preconnect', 'dns-prefetch'];
    const DROP_RELS = ['preload', 'modulepreload', 'preconnect', 'dns-prefetch', 'prefetch'];
    const AS = ['image', 'font', 'style', 'script', 'fetch'];
    const ADD_KEYS = ['rel', 'href', 'as', 'type', 'media', 'crossorigin', 'fetchpriority', 'imagesrcset', 'imagesizes'];
    const GUARDS = ['user_preload' => 'page_owns', 'lcp' => 'kept'];
    const INERT_RELS = ['alternate', 'canonical', 'preconnect', 'dns-prefetch', 'shortlink', 'pingback', 'author', 'next', 'prev', 'search', 'help', 'license', 'me', 'webmention', 'edituri'];
    const INERT_ATTRS = ['a' => 'href', 'area' => 'href', 'link' => 'href', 'form' => 'action'];
    const ORIGIN_PROBES = 24;
    const PROOF_WINDOW = 65536;

    private static $bound = [];

    public static function bind($html, $device, array $items, callable $refuse)
    {
        self::$bound = [];
        $deny = function (array $entry, $code, $r = '') use ($refuse) {
            if ($refuse($entry, $code, $r) === false) { $refuse($entry, 'unsupported', 'override'); }
        };
        $html = (string) $html;
        $head = null;
        $baseline = null;
        $preloads = wps_ic_plan_dispatch::preloads();
        $userNames = null;
        $lower = null;
        $live = [];
        foreach ($items as $entry) {
            if (self::killed()) { $deny($entry, 'killed'); continue; }
            $shape = self::shape($entry['item']);
            if (is_string($shape)) { $deny($entry, 'invalid', $shape); continue; }
            if ($baseline === null) { $baseline = wps_ic_plan_rules::hintLinks($html, self::DROP_RELS); }
            if ($shape['op'] === 'add') {
                if ($head === null) { $head = [self::position($html)]; }
                if ($head[0] === null) { $deny($entry, 'unsupported', 'head'); continue; }
                if ($shape['rel'] === 'preload' || $shape['rel'] === 'modulepreload') {
                    if (!wps_ic_plan_rules::swapTarget($shape['href'])) { $deny($entry, 'bad_to'); continue; }
                    if (($shape['attrs']['as'] ?? '') === 'font') {
                        $shape['href'] = wps_ic_plan_dispatch::fontPreloadUrl($shape['href']);
                    }
                } else {
                    if ($lower === null) { $lower = strtolower($html); }
                    if (!self::originOnPage($lower, $shape['href'])) { $deny($entry, 'bad_to'); continue; }
                }
                $shape['dup'] = self::duplicate($baseline, $shape);
            } else {
                if ($userNames === null) { $userNames = wps_ic_plan_rules::userPreloadNames(); }
                $found = self::found($html, $baseline, $shape);
                $count = count($found['links']) + $found['fpb'] + $found['hdr'] + ($found['zone'] ? 1 : 0);
                if ($count === 0) { $deny($entry, 'not_on_page'); continue; }
                if ($shape['n'] !== null && $shape['n'] !== count($found['links'])) { $deny($entry, 'ambiguous'); continue; }
                $why = self::guard($found, $shape, $preloads, $userNames);
                if ($why !== '') { $deny($entry, self::GUARDS[$why]); continue; }
                $shape['found'] = $found;
            }
            $live[] = [$entry, $shape];
        }
        $clash = [];
        foreach ($live as $i => $a) {
            foreach ($live as $j => $b) {
                if ($j <= $i || !self::conflicts($a[1], $b[1])) { continue; }
                $clash[$i] = $clash[$j] = true;
            }
        }
        $final = null;
        foreach ($live as $i => $pair) {
            list($entry, $shape) = $pair;
            if (isset($clash[$i])) { $deny($entry, 'conflict'); continue; }
            if ($shape['op'] === 'drop') {
                if ($final === null) {
                    $bytes = wps_ic_plan_dispatch::finalBytes($html);
                    $final = $bytes === $html ? false : wps_ic_plan_rules::hintLinks($bytes, self::DROP_RELS);
                }
                if ($final !== false && count(self::linkHits($final, $shape)) !== count($shape['found']['links'])) { $deny($entry, 'unsupported', 'final_bytes'); continue; }
            }
            self::$bound[$entry['id']] = $shape;
        }
    }

    public static function apply($html, $device, array $items, callable $refuse, callable $write)
    {
        $html = (string) $html;
        $ok = [];
        $links = null;
        foreach ($items as $entry) {
            $shape = self::$bound[$entry['id']] ?? null;
            if ($shape === null) { continue; }
            if ($shape['op'] === 'add') {
                if (!$shape['dup'] && self::position($html) === null) { $refuse($entry, 'unsupported', 'apply'); continue; }
                $ok[] = [$entry, $shape, null];
                continue;
            }
            if ($links === null) { $links = wps_ic_plan_rules::hintLinks($html, self::DROP_RELS); }
            $found = self::found($html, $links, $shape);
            if (count($found['links']) !== count($shape['found']['links']) || $found['fpb'] !== $shape['found']['fpb'] || $found['zone'] !== $shape['found']['zone']) {
                $refuse($entry, 'unsupported', 'apply');
                continue;
            }
            $ok[] = [$entry, $shape, $found];
        }
        foreach ($ok as $row) {
            list($entry, $shape, $found) = $row;
            if ($shape['op'] === 'drop' && $found['fpb'] > 0) { $html = self::dropFonts($html, $shape); }
        }
        $links = null;
        $edits = [];
        $hints = '';
        foreach ($ok as $row) {
            list($entry, $shape, $found) = $row;
            if ($shape['op'] === 'add') {
                if ($shape['dup']) {
                    if (wps_ic_plan_envelope::combined()) { $refuse($entry, 'page_owns', 'dup'); }
                    else { $write($entry['id'], [], 'dup'); }
                    continue;
                }
                $hints .= self::hint($shape, (string) $entry['id']);
                $write($entry['id'], ['link' => 1]);
                continue;
            }
            if ($links === null) { $links = wps_ic_plan_rules::hintLinks($html, self::DROP_RELS); }
            $mine = self::linkHits($links, $shape);
            foreach ($mine as $at => $link) { $edits[$at] = [strlen($link['tag']), '']; }
            $hdr = $found['hdr'];
            if ($found['zone']) {
                $hdr++;
                self::silenceZone($html, $edits, (string) $entry['id'], $shape);
            }
            if ($found['hdr'] > 0) { self::stripHeaders($shape); }
            $h = [];
            if ($mine !== []) { $h['link'] = count($mine); }
            if ($found['fpb'] > 0) { $h['json'] = $found['fpb']; }
            if ($hdr > 0) { $h['hdr'] = $hdr; }
            $write($entry['id'], $h);
        }
        if ($hints !== '') {
            $at = self::position($html);
            $edits[$at] = [$edits[$at][0] ?? 0, $hints . ($edits[$at][1] ?? '')];
        }
        return wps_ic_plan_rules::edit($html, $edits);
    }

    private static function killed()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_plan_head') === 1;
    }

    
    public static function shape($item)
    {
        if (!is_object($item)) { return 'item'; }
        $add = property_exists($item, 'add');
        $drop = property_exists($item, 'drop');
        if ($add === $drop) { return 'op'; }
        if ($drop) { return self::dropShape($item); }
        if (property_exists($item, 'rel') || !is_object($item->add)) { return 'add'; }
        $vars = get_object_vars($item->add);
        foreach ($vars as $key => $value) {
            if (!in_array($key, self::ADD_KEYS, true)) { return 'key'; }
            if (!is_string($value)) { return 'val_' . $key; }
        }
        $rel = $vars['rel'] ?? '';
        if (!in_array($rel, self::RELS, true)) { return 'rel'; }
        $href = $vars['href'] ?? '';
        if ($href === '' || strlen($href) > 2048) { return 'href'; }
        $out = ['op' => 'add', 'rel' => $rel, 'href' => $href, 'attrs' => []];
        if ($rel === 'preconnect' || $rel === 'dns-prefetch') {
            if (array_diff(array_keys($vars), $rel === 'preconnect' ? ['rel', 'href', 'crossorigin'] : ['rel', 'href']) !== []) { return 'key'; }
            if (!preg_match('~^https?://[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?(?::[0-9]{1,5})?$~D', $href)) { return 'origin'; }
        } elseif (!self::addValues($vars, $rel)) { return 'val'; }
        foreach (['as', 'type', 'media', 'crossorigin', 'fetchpriority', 'imagesrcset', 'imagesizes'] as $key) {
            if (isset($vars[$key])) { $out['attrs'][$key] = $vars[$key]; }
        }
        if (isset($vars['crossorigin']) && !in_array($vars['crossorigin'], ['anonymous', 'use-credentials'], true)) { return 'val_crossorigin'; }
        return $out;
    }

    private static function addValues(array $vars, $rel)
    {
        $as = $vars['as'] ?? null;
        if ($as === null ? $rel === 'preload' : !in_array($as, self::AS, true)) { return false; }
        if ($as === 'font' && ($vars['crossorigin'] ?? '') !== 'anonymous') { return false; }
        if (isset($vars['type']) && !preg_match('~^[A-Za-z0-9/+.;= -]{1,64}$~D', $vars['type'])) { return false; }
        if (isset($vars['media']) && !preg_match('/^[A-Za-z0-9 ():,.-]{1,256}$/D', $vars['media'])) { return false; }
        if (isset($vars['fetchpriority']) && !in_array($vars['fetchpriority'], ['high', 'low', 'auto'], true)) { return false; }
        if (isset($vars['imagesrcset']) && ($as !== 'image' || $rel !== 'preload' || !preg_match('/^[^"<>\x00-\x1f]{1,2048}$/D', $vars['imagesrcset']))) { return false; }
        if (isset($vars['imagesizes']) && ($as !== 'image' || $rel !== 'preload' || !preg_match('~^[A-Za-z0-9 ()+*/.,%-]{1,512}$~D', $vars['imagesizes']))) { return false; }
        return true;
    }

    private static function dropShape($item)
    {
        if (!is_object($item->drop)) { return 'drop'; }
        $vars = get_object_vars($item->drop);
        if (array_diff(array_keys($vars), ['by', 'v', 'n']) !== []) { return 'key'; }
        if (($vars['by'] ?? '') !== 'href') { return 'by'; }
        if (!isset($vars['v']) || !is_string($vars['v']) || $vars['v'] === '' || strlen($vars['v']) > 2048) { return 'v'; }
        if (array_key_exists('n', $vars) && (!is_int($vars['n']) || $vars['n'] < 1)) { return 'n'; }
        $rels = self::DROP_RELS;
        if (property_exists($item, 'rel')) {
            if (!is_string($item->rel) || !in_array($item->rel, self::RELS, true)) { return 'rel'; }
            $rels = [$item->rel];
        }
        return ['op' => 'drop', 'href' => $vars['v'], 'rels' => $rels, 'n' => $vars['n'] ?? null];
    }

    
    private static function position($html)
    {
        $heads = wps_ic_plan_rules::tags($html, 'head');
        if ($heads === []) { return null; }
        $at = key($heads);
        $open = $at + strlen($heads[$at]['tag']);
        $first = null;
        foreach (['link', 'script', 'style'] as $name) {
            foreach (wps_ic_plan_rules::tags($html, $name) as $found => $tag) {
                if ($found >= $open && $tag['head']) { $first = $first === null ? $found : min($first, $found); }
                if ($first !== null && $found >= $first) { break; }
            }
        }
        if ($first === null) {
            $close = stripos($html, '</head', $open);
            $first = $close === false ? $open : $close;
        }
        foreach (wps_ic_plan_rules::tags($html, 'meta') as $found => $tag) {
            if ($found >= $open && $tag['head'] && isset($tag['attrs']['charset']) && $found + strlen($tag['tag']) > $first) { $first = $found + strlen($tag['tag']); }
        }
        return $first;
    }

    private static function originOnPage($lower, $origin)
    {
        $parts = parse_url($origin);
        if (!is_array($parts) || empty($parts['host'])) { return false; }
        $needle = '//' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        $probes = 0;
        for ($at = strpos($lower, $needle); $at !== false; $at = strpos($lower, $needle, $at + strlen($needle))) {
            if (!self::originEnds($lower, $at + strlen($needle))) { continue; }
            if (++$probes > self::ORIGIN_PROBES || !self::inertOrigin($lower, $at, strlen($needle))) { return true; }
        }
        return false;
    }

    private static function originEnds($text, $end)
    {
        return !isset($text[$end]) || strpos("/:?#\"'<>)\\ \t\r\n\f\v", $text[$end]) !== false;
    }

    private static function inertOrigin($lower, $at, $size)
    {
        $from = max(0, $at - self::PROOF_WINDOW);
        $before = substr($lower, $from, $at - $from);
        $after = (string) substr($lower, $at + $size, self::PROOF_WINDOW);
        foreach (['script', 'style'] as $code) {
            $open = strrpos($before, '<' . $code);
            $close = strrpos($before, '</' . $code);
            if ($open !== false ? ($close === false || $open > $close) : ($close === false && $from > 0)) { return false; }
        }
        $open = strrpos($before, '<!--');
        $close = strrpos($before, '-->');
        if ($open !== false && ($close === false || $open > $close)) { return strpos($after, '-->') !== false; }
        $open = strrpos($before, '<noscript');
        $close = strrpos($before, '</noscript');
        if ($open !== false && ($close === false || $open > $close)) { return strpos($after, '</noscript') !== false; }
        $lt = strrpos($before, '<');
        $gt = strrpos($before, '>');
        if ($lt !== false && ($gt === false || $lt > $gt)) {
            $end = strpos($after, '>');
            return $end !== false && self::inertTag(substr($before, $lt) . substr($lower, $at, $size) . substr($after, 0, $end + 1), $size, substr($lower, $at, $size));
        }
        $next = strpos($after, '<');
        $stop = strpos($after, '>');
        return ($gt !== false || $from === 0) && $next !== false && ($stop === false || $next < $stop);
    }

    private static function inertTag($tag, $size, $needle)
    {
        if (!preg_match('~^<([a-z][a-z0-9:-]*)~', $tag, $name) || !isset(self::INERT_ATTRS[$name[1]])) { return false; }
        $attr = self::INERT_ATTRS[$name[1]];
        if ($name[1] === 'link') {
            if (!preg_match('~\srel\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]*))~', $tag, $rel)) { return false; }
            $rels = preg_split('/\s+/', trim(html_entity_decode($rel[1] . ($rel[2] ?? '') . ($rel[3] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')), -1, PREG_SPLIT_NO_EMPTY);
            if ($rels === [] || array_diff($rels, self::INERT_RELS) !== []) { return false; }
        }
        $rest = preg_replace('~\s' . $attr . '\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]*)~', '', $tag);
        if (!is_string($rest)) { return false; }
        for ($at = strpos($rest, $needle); $at !== false; $at = strpos($rest, $needle, $at + $size)) {
            if (self::originEnds($rest, $at + $size)) { return false; }
        }
        return true;
    }

    private static function duplicate(array $links, array $shape)
    {
        foreach ($links as $link) {
            $attrs = $link['attrs'];
            if (strtolower(trim((string) ($attrs['rel'] ?? ''))) !== $shape['rel']
                || html_entity_decode((string) ($attrs['href'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8') !== $shape['href']) { continue; }
            if (isset($shape['attrs']['as']) && strtolower(trim((string) ($attrs['as'] ?? ''))) !== $shape['attrs']['as']) { continue; }
            return true;
        }
        return false;
    }

    private static function linkHits(array $links, array $shape)
    {
        $hits = [];
        foreach ($links as $at => $link) {
            if (in_array(strtolower(trim((string) ($link['attrs']['rel'] ?? ''))), $shape['rels'], true)
                && html_entity_decode((string) ($link['attrs']['href'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8') === $shape['href']) { $hits[$at] = $link; }
        }
        return $hits;
    }

    
    private static function found($html, array $links, array $shape)
    {
        $fpb = 0;
        if (in_array('preload', $shape['rels'], true)) {
            wps_ic_plan_rules::mapFontPreloads($html, function ($url) use ($shape, &$fpb) {
                if ($url === $shape['href']) { $fpb++; }
                return null;
            });
        }
        $hdr = 0;
        if (function_exists('wpc_strip_link_headers')) {
            wpc_strip_link_headers(function ($address, array $tokens) use ($shape, &$hdr) {
                if (self::headerMatch($shape, $address, $tokens)) { $hdr++; }
                return false;
            });
        }
        return ['links' => self::linkHits($links, $shape), 'fpb' => $fpb, 'hdr' => $hdr, 'zone' => self::zoneAt($links, $shape) !== null];
    }

    private static function headerMatch(array $shape, $address, array $tokens)
    {
        return $address === $shape['href'] && array_intersect($tokens, $shape['rels']) !== [];
    }

    private static function zoneAt(array $links, array $shape)
    {
        if (!in_array('preconnect', $shape['rels'], true)) { return null; }
        foreach ($links as $at => $link) {
            if (($link['attrs']['data-wpc-lh'] ?? '') !== 'zone' || strtolower(trim((string) ($link['attrs']['rel'] ?? ''))) !== 'preload') { continue; }
            $href = html_entity_decode((string) ($link['attrs']['href'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (strpos($href, '//') === 0) { $href = 'https:' . $href; }
            $parts = parse_url($href);
            if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) { continue; }
            $origin = strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
            if (strtolower(rtrim($shape['href'], '/')) === $origin) { return $at; }
        }
        return null;
    }

    private static function guard(array $found, array $shape, $preloads, array $userNames)
    {
        foreach ($found['links'] as $link) {
            if ($preloads !== null) {
                $why = wps_ic_plan_rules::dropGuard($link['attrs'], $preloads, $userNames);
                if ($why !== '') { return $why; }
            } else {
                foreach ($userNames as $name) {
                    if (strpos($shape['href'], $name) !== false) { return 'user_preload'; }
                }
            }
        }
        foreach ($found['fpb'] > 0 ? $userNames : [] as $name) {
            if (strpos($shape['href'], $name) !== false) { return 'user_preload'; }
        }
        if ($found['hdr'] > 0 && $preloads !== null && $preloads->planProtectsLink(['href' => $shape['href']])) { return 'lcp'; }
        return '';
    }

    private static function conflicts(array $a, array $b)
    {
        if ($a['op'] === 'add' && $b['op'] === 'add') { return $a['rel'] === $b['rel'] && $a['href'] === $b['href']; }
        if ($a['op'] === $b['op']) { return false; }
        $add = $a['op'] === 'add' ? $a : $b;
        $drop = $a['op'] === 'add' ? $b : $a;
        return $add['href'] === $drop['href'] && in_array($add['rel'], $drop['rels'], true);
    }

    private static function hint(array $shape, $id)
    {
        $out = '<link rel="' . $shape['rel'] . '" href="' . htmlspecialchars($shape['href'], ENT_QUOTES) . '"';
        foreach (['as', 'type', 'media', 'crossorigin', 'fetchpriority', 'imagesrcset', 'imagesizes'] as $key) {
            if (isset($shape['attrs'][$key])) { $out .= ' ' . $key . '="' . htmlspecialchars($shape['attrs'][$key], ENT_QUOTES) . '"'; }
        }
        return $out . ' data-wpc-p="' . htmlspecialchars($id, ENT_QUOTES) . '">';
    }

    private static function dropFonts($html, array $shape)
    {
        return wps_ic_plan_rules::mapFontPreloads($html, function ($url) use ($shape) {
            return $url === $shape['href'] ? false : null;
        });
    }

    private static function silenceZone($html, array &$edits, $id, array $shape)
    {
        $links = wps_ic_plan_rules::hintLinks($html, ['preload']);
        $at = self::zoneAt($links, $shape);
        if ($at === null || isset($edits[$at])) { return; }
        $tag = $links[$at]['tag'];
        $end = strrpos($tag, '>');
        $slash = $end > 0 && $tag[$end - 1] === '/';
        $tag = substr($tag, 0, $slash ? $end - 1 : $end) . ' data-wpc-pc-off="1"' . substr($tag, $slash ? $end - 1 : $end);
        $edits[$at] = [strlen($links[$at]['tag']), wps_ic_plan_rules::markTag($tag, [$id])];
    }

    private static function stripHeaders(array $shape)
    {
        wps_ic_plan_dispatch::defer(function () use ($shape) {
            if (function_exists('wpc_strip_link_headers')) {
                wpc_strip_link_headers(function ($address, array $tokens) use ($shape) { return self::headerMatch($shape, $address, $tokens); });
            }
        });
    }
}

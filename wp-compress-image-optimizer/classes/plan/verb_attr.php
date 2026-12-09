<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan/verb_attr.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.27
 */
class wps_ic_plan_verb_attr
{
    const TARGETS = ['img', 'video', 'iframe', 'source', 'link'];
    const ENUMS = ['fetchpriority' => ['high', 'low', 'auto'], 'loading' => ['lazy', 'eager'], 'decoding' => ['async', 'sync', 'auto'],
        'preload' => ['none', 'metadata', 'auto'], 'crossorigin' => ['anonymous', 'use-credentials']];
    const DROPPABLE = ['fetchpriority', 'loading', 'decoding', 'preload', 'media', 'crossorigin', 'sizes'];
    const KEYS = ['fetchpriority', 'loading', 'decoding', 'width', 'height', 'poster', 'preload', 'media', 'crossorigin', 'sizes', 'class'];
    const ON = ['fetchpriority' => ['img', 'link', 'iframe'], 'loading' => ['img', 'iframe'], 'decoding' => ['img'], 'width' => ['img', 'video', 'iframe', 'source'],
        'height' => ['img', 'video', 'iframe', 'source'], 'poster' => ['video'], 'preload' => ['video'], 'media' => ['link', 'source'],
        'crossorigin' => ['img', 'video', 'link'], 'sizes' => ['img', 'source'], 'class' => ['img', 'video', 'iframe', 'source', 'link']];
    const URL_ATTRIBUTES = ['src', 'srcset', 'poster', 'data-src', 'data-srcset', 'data-lazy-src'];
    const TAG_KEYS = ['fetchpriority', 'loading', 'decoding'];

    private static $bound = [];
    private static $pending = [];

    public static function bind($html, $device, array $items, callable $refuse)
    {
        self::$bound = [];
        self::$pending = [];
        $deny = function (array $entry, $code, $r = '') use ($refuse) {
            if ($refuse($entry, $code, $r) === false) { $refuse($entry, 'unsupported', 'override'); }
        };
        $html = (string) $html;
        $found = [];
        $valid = [];
        foreach ($items as $entry) {
            if (self::killed()) { $deny($entry, 'killed'); continue; }
            $shape = self::shape($entry['item']);
            if (is_string($shape)) { $deny($entry, 'invalid', $shape); continue; }
            $valid[] = [$entry, $shape];
        }
        $final = null;
        $targets = [];
        foreach ($valid as $pair) {
            list($entry, $shape) = $pair;
            $why = self::refusal($shape);
            if ($why !== null) { $deny($entry, $why[0], $why[1]); continue; }
            if ($shape['by'] === 'tag') {
                if (($entry['g'] ?? '') !== '') { $deny($entry, 'unsupported', 'tag_group'); continue; }
                self::$bound[$entry['id']] = ['t' => 'img', 'ord' => [], 'total' => 0, 'ops' => $shape['ops'], 'by' => 'tag', 'v' => $shape['v']];
                continue;
            }
            $kind = $shape['t'];
            if (!isset($found[$kind])) { $found[$kind] = wps_ic_plan_rules::tags($html, $kind); }
            $hits = self::hits($html, $found[$kind], $shape);
            if ($hits === []) { $deny($entry, 'not_on_page'); continue; }
            if ($shape['by'] === 'id' && count($hits) > 1) { $deny($entry, 'ambiguous'); continue; }
            if ($shape['n'] !== null && $shape['n'] !== count($hits)) { $deny($entry, 'ambiguous'); continue; }
            $ordinals = [];
            $order = array_keys($found[$kind]);
            foreach ($hits as $at) { $ordinals[] = array_search($at, $order, true); }
            $verdict = self::owned($found[$kind], $hits, $shape);
            if ($verdict !== null) { $deny($entry, $verdict[0], $verdict[1]); continue; }
            $targets[] = [$entry, $shape, $ordinals, count($order)];
        }
        $claims = [];
        foreach ($targets as $at => $target) {
            foreach ($target[2] as $ordinal) {
                foreach (array_keys($target[1]['ops']) as $key) { $claims[$target[1]['t'] . ':' . $ordinal . ':' . $key][$at] = true; }
            }
        }
        $clash = [];
        foreach ($claims as $who) {
            if (count($who) > 1) { foreach ($who as $at => $yes) { $clash[$at] = true; } }
        }
        foreach ($targets as $at => $target) {
            list($entry, $shape, $ordinals, $total) = $target;
            if (isset($clash[$at])) { $deny($entry, 'conflict'); continue; }
            if ($final === null) {
                $bytes = wps_ic_plan_dispatch::finalBytes($html);
                $final = $bytes === $html ? false : $bytes;
            }
            if ($final !== false && !self::survives($final, $found[$shape['t']], $shape, $ordinals)) { $deny($entry, 'unsupported', 'final_bytes'); continue; }
            self::$bound[$entry['id']] = ['t' => $shape['t'], 'ord' => $ordinals, 'total' => $total, 'ops' => $shape['ops'], 'by' => $shape['by'], 'v' => $shape['v']];
        }
    }

    public static function apply($html, $device, array $items, callable $refuse, callable $write)
    {
        $html = (string) $html;
        $found = [];
        $current = [];
        $done = [];
        self::$pending = [];
        $shared = wps_ic_plan_envelope::combined();
        foreach ($items as $entry) {
            $bound = self::$bound[$entry['id']] ?? null;
            if ($bound === null) { continue; }
            if ($bound['by'] === 'tag') {
                self::$pending[$entry['id']] = ['entry' => $entry, 'ops' => $bound['ops'], 'v' => $bound['v']];
                if (!$refuse($entry, 'not_on_page', 'bind_pending')) { $refuse($entry, 'unsupported', 'override'); }
                continue;
            }
            $kind = $bound['t'];
            if (!isset($found[$kind])) { $found[$kind] = wps_ic_plan_rules::tags($html, $kind); }
            $order = array_keys($found[$kind]);
            if (count($order) !== $bound['total']) { $refuse($entry, 'unsupported', 'apply'); continue; }
            $mine = [];
            $ok = true;
            foreach ($bound['ord'] as $ordinal) {
                $at = $order[$ordinal];
                $open = $current[$at] ?? $found[$kind][$at]['open'];
                if ($bound['by'] === 'id' && !self::hasId($open, $bound['v'])) { $ok = false; break; }
                $next = self::operate($open, $bound['ops']);
                if ($next === null) { $ok = false; break; }
                if ($shared && $next === $open) { continue; }
                $mine[$at] = wps_ic_plan_rules::markTag($next, [(string) $entry['id']]);
            }
            if (!$ok) { $refuse($entry, 'unsupported', 'apply'); continue; }
            if ($shared && $mine === []) { $refuse($entry, 'page_owns', 'no_change'); continue; }
            foreach ($mine as $at => $tag) {
                $current[$at] = $tag;
                $done[$at] = strlen($found[$kind][$at]['open']);
            }
            $write($entry['id'], [$kind === 'link' ? 'link' : 'attr' => count($mine)]);
        }
        $edits = [];
        foreach ($done as $at => $length) { $edits[$at] = [$length, $current[$at]]; }
        return wps_ic_plan_rules::edit($html, $edits);
    }

    public static function takeTagBound()
    {
        $out = self::$pending;
        self::$pending = [];
        return $out;
    }

    public static function receiptMiss(array $pending, $scripts)
    {
        if ($pending === [] || !function_exists('wpc_cache_first_log')) { return; }
        $ids = [];
        foreach ($pending as $one) { $ids[] = (string) $one['entry']['id']; }
        wpc_cache_first_log('bind_receipt', function_exists('wpc_crit_push_url_key') ? wpc_crit_push_url_key() : '', '', ['item_ids' => $ids, 'n_scripts' => (int) $scripts]);
    }

    public static function bindCheck($html, array $pending, array $rows, $preloads, $lazy)
    {
        $html = (string) $html;
        $set = function (array $entry, $code, $r) use (&$rows) {
            $row = wps_ic_plan_envelope::refuse($entry, $code, $r);
            $rows[(string) $entry['id']] = $row !== null ? $row : wps_ic_plan_envelope::refuse($entry, 'unsupported', 'override');
        };
        $scan = wps_ic_plan_tag::scan($html);
        $byHash = [];
        $blind = 0;
        foreach ($scan['tags'] as $k => $tag) {
            if ($tag['hash'] === null) { $blind++; } else { $byHash[$tag['hash']][] = $k; }
        }
        $journal = function (array $one, $why) use ($byHash) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('bind_miss', function_exists('wpc_crit_push_url_key') ? wpc_crit_push_url_key() : '', '', ['item_id' => (string) $one['entry']['id'], 'h' => (string) $one['v'], 'n_matches' => count($byHash[$one['v']] ?? []), 'why' => $why]);
            }
        };
        if ($scan['hidden'] !== '') {
            foreach ($pending as $one) {
                $set($one['entry'], 'unsupported', 'hidden_' . $scan['hidden']);
                $journal($one, 'hidden_ctx');
            }
            return [$html, $rows];
        }
        $targets = [];
        $claims = [];
        foreach ($pending as $at => $one) {
            $found = $byHash[$one['v']] ?? [];
            if (count($found) !== 1 || $blind > 0) {
                $none = $found === [] && $blind === 0;
                $set($one['entry'], $none ? 'not_on_page' : 'ambiguous', 'bind_miss');
                $journal($one, $none ? 'none' : 'multi');
                continue;
            }
            $targets[$at] = $found[0];
            foreach (array_keys($one['ops']) as $key) { $claims[$found[0] . ':' . $key][$at] = true; }
        }
        $clash = [];
        foreach ($claims as $who) {
            if (count($who) > 1) { $clash += $who; }
        }
        $highs = $scan['high'];
        $shared = wps_ic_plan_envelope::combined();
        $accepted = [];
        foreach ($targets as $at => $k) {
            $one = $pending[$at];
            $entry = $one['entry'];
            $tag = $scan['tags'][$k];
            if (isset($clash[$at])) { $set($entry, 'conflict', ''); continue; }
            $high = ($one['ops']['fetchpriority'] ?? null) === 'high';
            if ($high && self::otherHigh($highs, $tag)) { $set($entry, 'page_owns', 'bind_miss'); $journal($one, 'fp_other_high'); continue; }
            $first = wps_ic_plan_tag::first($tag['attrs']);
            if (array_key_exists('data-wpc-p', $first)) { $set($entry, 'conflict', ''); continue; }
            $open = substr($html, $tag['at'], $tag['end'] - $tag['at']);
            if (($one['ops']['loading'] ?? null) === 'lazy' && $lazy !== null && method_exists($lazy, 'planLazyHeld') && class_exists('wps_ic_lazy_verdict')
                && $lazy->planLazyHeld($open, (string) ($first['data-src'] ?? $first['src'] ?? '')) === '' && wps_ic_lazy_verdict::planJsOwned($open)) {
                $set($entry, 'page_owns', 'lazy_owned');
                $journal($one, 'lazy_owned');
                continue;
            }
            $why = self::ownedBy([$tag['at'] => ['open' => $open, 'attrs' => $first]], [$tag['at']], ['t' => 'img', 'ops' => $one['ops']], $preloads, $lazy);
            if ($why !== null) { $set($entry, $why[0], $why[1]); continue; }
            if ($shared && self::tagHolds($tag['attrs'], $one['ops'])) { $set($entry, 'page_owns', 'no_change'); continue; }
            $accepted[$k]['ids'][] = (string) $entry['id'];
            $accepted[$k]['ops'] = ($accepted[$k]['ops'] ?? []) + $one['ops'];
            if ($high) { $highs[$tag['at']] = $tag; }
        }
        krsort($accepted);
        foreach ($accepted as $k => $one) {
            $tag = $scan['tags'][$k];
            $html = substr($html, 0, $tag['at']) . wps_ic_plan_tag::rewrite($html, $tag, $one['ops'], $one['ids']) . substr($html, $tag['end']);
            foreach ($one['ids'] as $id) { $rows[$id] = ['id' => $id, 'a' => 1, 'w' => '', 'h' => ['attr' => 1]]; }
        }
        return [$html, $rows];
    }

    private static function otherHigh(array $highs, array $tag)
    {
        unset($highs[$tag['at']]);
        if ($highs === []) { return false; }
        $mine = self::paths(wps_ic_plan_tag::first($tag['attrs']), 'src', 'srcset');
        foreach ($highs as $other) {
            if (!is_array($other) || ($other['name'] ?? '') !== 'link' || $mine === []) { return true; }
            $attrs = wps_ic_plan_tag::first($other['attrs']);
            $rel = preg_split('/[\t\n\f\r ]+/', strtolower(html_entity_decode((string) ($attrs['rel'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')), -1, PREG_SPLIT_NO_EMPTY);
            $as = strtolower(trim(html_entity_decode((string) ($attrs['as'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if (!in_array('preload', $rel, true) || $as !== 'image' || array_intersect_key(self::paths($attrs, 'href', 'imagesrcset'), $mine) === []) { return true; }
        }
        return false;
    }

    private static function paths(array $attrs, $single, $set)
    {
        $urls = [];
        if (isset($attrs[$single])) { $urls[] = html_entity_decode((string) $attrs[$single], ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
        if (isset($attrs[$set]) && function_exists('wpc_srcset_urls')) { $urls = array_merge($urls, wpc_srcset_urls(html_entity_decode((string) $attrs[$set], ENT_QUOTES | ENT_HTML5, 'UTF-8'))); }
        $out = [];
        foreach ($urls as $url) {
            $path = parse_url(trim((string) $url), PHP_URL_PATH);
            if (is_string($path) && $path !== '') { $out[$path] = true; }
        }
        return $out;
    }

    private static function tagHolds(array $attrs, array $ops)
    {
        foreach ($ops as $key => $value) {
            $seen = [];
            foreach ($attrs as $attr) {
                if ($attr[0] === $key) { $seen[] = $attr[1]; }
            }
            if ($value === null ? $seen !== [] : $seen !== [$value]) { return false; }
        }
        return true;
    }

    private static function killed()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_plan_attr') === 1;
    }

    private static function hasId($open, $id)
    {
        $attribute = wps_rewriteLogic::tagAttribute($open, 'id');
        return $attribute !== null && $attribute['raw'] !== null && html_entity_decode($attribute['raw'], ENT_QUOTES | ENT_HTML5, 'UTF-8') === $id;
    }

    public static function shape($item)
    {
        if (!is_object($item)) { return 'item'; }
        $match = property_exists($item, 'match') && is_object($item->match) ? $item->match : null;
        if ($match === null || !isset($match->by) || !is_string($match->by) || !in_array($match->by, ['url', 'href', 'id', 'tag'], true)
            || !isset($match->v) || !is_string($match->v) || $match->v === '' || strlen($match->v) > 2048) { return 'match'; }
        if (!isset($match->t) || !is_string($match->t) || !in_array($match->t, self::TARGETS, true)) { return 'match_t'; }
        if ($match->by === 'tag' && ($match->t !== 'img' || !preg_match('/^[a-f0-9]{16}$/D', $match->v) || property_exists($match, 'n') || property_exists($match, 'h'))) { return 'match_tag'; }
        if (property_exists($match, 'n') && (!is_int($match->n) || $match->n < 1)) { return 'match_n'; }
        if (property_exists($match, 'h') && (!is_string($match->h) || $match->by !== 'id' || !preg_match('/^[a-f0-9]{16}$/D', $match->h))) { return 'match_h'; }
        $set = property_exists($item, 'set');
        $drop = property_exists($item, 'drop');
        if ($set === $drop) { return 'op'; }
        $ops = [];
        if ($set) {
            if (!is_object($item->set)) { return 'set'; }
            $vars = get_object_vars($item->set);
            if ($vars === [] || count($vars) > count(self::KEYS)) { return 'set'; }
            foreach ($vars as $key => $value) {
                if (!in_array($key, self::KEYS, true)) { return 'key'; }
                $clean = self::value($key, $value);
                if ($clean === null) { return 'val_' . $key; }
                $ops[$key] = $clean;
            }
        } else {
            if (!is_array($item->drop) || $item->drop === [] || count($item->drop) > count(self::DROPPABLE)) { return 'drop'; }
            foreach ($item->drop as $key) {
                if (!is_string($key) || !in_array($key, self::DROPPABLE, true)) { return 'key'; }
                $ops[$key] = null;
            }
        }
        return ['by' => $match->by, 'v' => $match->v, 't' => $match->t, 'n' => property_exists($match, 'n') ? $match->n : null,
            'h' => property_exists($match, 'h') ? $match->h : '', 'ops' => $ops];
    }

    private static function value($key, $value)
    {
        if (isset(self::ENUMS[$key])) { return is_string($value) && in_array($value, self::ENUMS[$key], true) ? $value : null; }
        switch ($key) {
            case 'width':
            case 'height':
                $text = is_int($value) ? (string) $value : $value;
                return is_string($text) && preg_match('/^[1-9][0-9]{0,4}$/D', $text) && (int) $text <= 10000 ? $text : null;
            case 'poster':
                return is_string($value) && $value !== '' && strlen($value) <= 2048 ? $value : null;
            case 'media':
                return is_string($value) && preg_match('/^[A-Za-z0-9 ():,.-]{1,256}$/D', $value) ? $value : null;
            case 'sizes':
                return is_string($value) && preg_match('~^[A-Za-z0-9 ()+*/.,%-]{1,512}$~D', $value) ? $value : null;
            case 'class':
                $tokens = is_array($value) ? $value : (is_string($value) ? preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) : []);
                if ($tokens === [] || count($tokens) > 4) { return null; }
                foreach ($tokens as $token) {
                    if (!is_string($token) || !preg_match('/^wpc-[a-z0-9-]{1,40}$/D', $token)) { return null; }
                }
                return implode(' ', array_values(array_unique($tokens)));
        }
        return null;
    }

    private static function refusal(array $shape)
    {
        $t = $shape['t'];
        if (($shape['by'] === 'url' && $t === 'link') || ($shape['by'] === 'href' && $t !== 'link')) { return ['unsupported', 'match_by']; }
        foreach ($shape['ops'] as $key => $value) {
            if (!in_array($t, self::ON[$key], true) || ($shape['by'] === 'tag' && !in_array($key, self::TAG_KEYS, true))) { return ['unsupported', 'key_target']; }
            if ($key === 'poster' && !wps_ic_plan_rules::swapTarget($value)) { return ['bad_to', '']; }
        }
        return null;
    }

    private static function hits($html, array $tags, array $shape)
    {
        $hits = [];
        foreach ($tags as $at => $tag) {
            if (!self::matches($tag, $shape)) { continue; }
            if ($shape['h'] !== '' && substr(sha1(self::body($html, $at, $tag, $shape['t'])), 0, 16) !== $shape['h']) { continue; }
            $hits[] = $at;
        }
        return $hits;
    }

    private static function matches(array $tag, array $shape)
    {
        $attrs = $tag['attrs'];
        $v = $shape['v'];
        if ($shape['by'] === 'id') {
            return isset($attrs['id']) && html_entity_decode((string) $attrs['id'], ENT_QUOTES | ENT_HTML5, 'UTF-8') === $v;
        }
        if ($shape['by'] === 'href') {
            return isset($attrs['href']) && html_entity_decode((string) $attrs['href'], ENT_QUOTES | ENT_HTML5, 'UTF-8') === $v;
        }
        foreach (self::URL_ATTRIBUTES as $name) {
            if (!isset($attrs[$name])) { continue; }
            $text = html_entity_decode((string) $attrs[$name], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (substr($name, -6) === 'srcset') {
                foreach (function_exists('wpc_srcset_urls') ? wpc_srcset_urls($text) : [] as $url) {
                    if ($url === $v) { return true; }
                }
            } elseif ($text === $v) { return true; }
        }
        return false;
    }

    private static function body($html, $at, array $tag, $kind)
    {
        $rest = substr($tag['tag'], strlen($tag['open']));
        if ($kind === 'iframe') { return (string) preg_replace('~</iframe\s*>$~i', '', $rest); }
        if ($kind !== 'video') { return ''; }
        $from = $at + strlen($tag['open']);
        $end = stripos($html, '</video', $from);
        return $end === false ? '' : substr($html, $from, $end - $from);
    }

    private static function owned(array $tags, array $hits, array $shape)
    {
        return self::ownedBy($tags, $hits, $shape, wps_ic_plan_dispatch::preloads(), wps_ic_plan_dispatch::lazy());
    }

    private static function ownedBy(array $tags, array $hits, array $shape, $preloads, $lazy)
    {
        foreach ($hits as $at) {
            $open = $tags[$at]['open'];
            $class = strtolower((string) ($tags[$at]['attrs']['class'] ?? ''));
            foreach ($shape['ops'] as $key => $value) {
                if ($shape['t'] === 'img' || $shape['t'] === 'iframe') {
                    if ($key === 'loading' && (self::classOpts($class) || ($shape['t'] === 'img' && class_exists('wps_ic_lazy_verdict') && wps_ic_lazy_verdict::planJsOwned($open)))) {
                        return ['page_owns', ''];
                    }
                }
                if ($key === 'loading' && $value === 'lazy' && ($shape['t'] === 'img' || $shape['t'] === 'iframe') && $lazy !== null && method_exists($lazy, 'planLazyHeld')) {
                    $held = $lazy->planLazyHeld($open, (string) ($tags[$at]['attrs']['src'] ?? ''));
                    if ($held === 'setting_off') { return ['setting_off', '']; }
                    if ($held !== '') { return ['page_owns', 'excluded']; }
                }
                if ($shape['t'] === 'link' && $preloads !== null && $key === 'fetchpriority' && $value === 'low' && $preloads->planProtectsLink($tags[$at]['attrs'])) {
                    return ['kept', ''];
                }
                if ($shape['t'] === 'img' && $preloads !== null && self::hero($preloads, $tags[$at]['attrs'])
                    && (($key === 'loading' && $value === 'lazy') || ($key === 'fetchpriority' && $value === 'low'))) {
                    return ['kept', ''];
                }
            }
        }
        return null;
    }

    private static function classOpts($class)
    {
        if (!class_exists('wps_ic_lazy_verdict')) { return false; }
        return array_intersect(preg_split('/\s+/', $class, -1, PREG_SPLIT_NO_EMPTY), wps_ic_lazy_verdict::MARKER_CLASS_WORDS) !== [];
    }

    private static function hero($preloads, array $attrs)
    {
        $keys = [];
        foreach ($preloads->writtenLcp(true) as $written) {
            if ($written['key'] !== '') { $keys[$written['key']] = true; }
            foreach (array_merge([$written['href']], function_exists('wpc_srcset_urls') ? wpc_srcset_urls($written['imagesrcset']) : []) as $url) {
                if ($url !== '') { $keys[wps_ic_image_preload_set::imageKey(html_entity_decode($url, ENT_QUOTES))] = true; }
            }
        }
        if ($keys === []) { return false; }
        $urls = [];
        if (isset($attrs['src'])) { $urls[] = (string) $attrs['src']; }
        foreach (['srcset', 'data-src', 'data-srcset'] as $name) {
            if (isset($attrs[$name]) && function_exists('wpc_srcset_urls')) { $urls = array_merge($urls, wpc_srcset_urls((string) $attrs[$name])); }
        }
        foreach ($urls as $url) {
            if ($url !== '' && isset($keys[wps_ic_image_preload_set::imageKey(html_entity_decode($url, ENT_QUOTES))])) { return true; }
        }
        return false;
    }

    private static function survives($final, array $baseline, array $shape, array $ordinals)
    {
        $tags = wps_ic_plan_rules::tags($final, $shape['t']);
        if (count($tags) !== count($baseline)) { return false; }
        $was = array_values($baseline);
        $now = array_values($tags);
        foreach ($ordinals as $ordinal) {
            foreach (array_keys($shape['ops']) as $key) {
                if (($was[$ordinal]['attrs'][$key] ?? null) !== ($now[$ordinal]['attrs'][$key] ?? null)) { return false; }
            }
        }
        return true;
    }

    private static function operate($open, array $ops)
    {
        $before = $open;
        foreach ($ops as $key => $value) {
            $attribute = wps_rewriteLogic::tagAttribute($open, $key);
            if ($value === null) {
                if ($attribute === null) { continue; }
                $from = $attribute['start'];
                while ($from > 0 && ctype_space($open[$from - 1])) { $from--; }
                $open = substr($open, 0, $from) . substr($open, $attribute['end']);
                continue;
            }
            if ($key === 'class') {
                $kept = $attribute !== null && $attribute['raw'] !== null ? html_entity_decode($attribute['raw'], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
                $add = array_values(array_diff(explode(' ', $value), preg_split('/\s+/', trim($kept), -1, PREG_SPLIT_NO_EMPTY)));
                $value = $add === [] ? $kept : ($kept === '' ? '' : $kept . ' ') . implode(' ', $add);
            }
            $text = $key . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
            if ($attribute !== null) {
                $open = substr($open, 0, $attribute['start']) . $text . substr($open, $attribute['end']);
                continue;
            }
            $at = self::appendAt($open);
            if ($at === null) { return null; }
            $open = substr($open, 0, $at) . ' ' . $text . substr($open, $at);
        }
        return isset($ops['width']) || isset($ops['height']) ? self::repin($before, $open) : $open;
    }

    private static function wholeDims($open)
    {
        $dims = [];
        foreach (['width', 'height'] as $name) {
            $attribute = wps_rewriteLogic::tagAttribute($open, $name);
            $dims[$name] = $attribute !== null && $attribute['raw'] !== null && preg_match('/^\s*([1-9][0-9]{0,4})\s*$/D', $attribute['raw'], $number) ? (int) $number[1] : null;
        }
        return $dims;
    }

    private static function repin($before, $open)
    {
        $style = wps_rewriteLogic::tagAttribute($open, 'style');
        if ($style === null || $style['raw'] === null || $style['quote'] === '') { return $open; }
        $text = html_entity_decode($style['raw'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (!preg_match('~(?:^|;)\s*--wpc-ar\s*:\s*(\d+)\s*/\s*(\d+)\s*(?=;|$)~', $text, $pin)) { return $open; }
        $was = self::wholeDims($before);
        if ($was['width'] === null || $was['height'] === null || (int) $pin[1] * $was['height'] !== (int) $pin[2] * $was['width']) { return $open; }
        $now = self::wholeDims($open);
        if ($now['width'] !== null && $now['height'] !== null) {
            $text = preg_replace('~(--wpc-ar\s*:\s*)\d+\s*/\s*\d+~', '${1}' . $now['width'] . '/' . $now['height'], $text, 1);
            return is_string($text) ? self::operate($open, ['style' => $text]) : $open;
        }
        $text = preg_replace('~(?:^|;)\s*--wpc-ar\s*:[^;]*;?~', ';', $text);
        if (!is_string($text)) { return $open; }
        $text = trim($text, "; \t");
        return self::operate(self::operate($open, ['data-wpc-ar' => null]) ?? $open, ['style' => $text === '' ? null : $text]) ?? $open;
    }

    private static function appendAt($open)
    {
        $end = strrpos($open, '>');
        if ($end === false) { return null; }
        $last = null;
        foreach (wps_rewriteLogic::tagAttributes($open) as $attribute) { $last = $attribute; }
        if ($end > 0 && $open[$end - 1] === '/' && !($last !== null && $last['quote'] === '' && $last['raw'] !== null && substr($last['raw'], -1) === '/' && $last['end'] === $end)) { return $end - 1; }
        return $end;
    }
}

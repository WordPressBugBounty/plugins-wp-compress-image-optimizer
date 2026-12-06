<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan/verb_u7.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


require_once __DIR__ . '/mask.php';

class wps_ic_plan_verb_u7
{
    const PAGE_BYTES = 65536;
    const AT = ['head_early', 'after_crit'];
    const MODES = ['inline', 'defer', 'drop'];
    const BY = ['href', 'id', 'sha1_16'];
    const DEFERRED_REL = '/^wpc-(?:mobile-|late-)?stylesheet$/';

    private static $verdict = [];
    private static $conflict = [];
    private static $bound = [];
    private static $reached = false;
    private static $spent = 0;
    private static $seen = null;

    private static $inlineLink = null;

    public static function swapComposeOn()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('plan_css_swap_compose') === 1;
    }

    
    public static function shape($item)
    {
        if (!is_object($item)) { return [null, ['invalid', 'item']]; }
        foreach (array_keys(get_object_vars($item)) as $key) {
            if (!in_array($key, ['id', 'g', 'ov', 'add', 'match', 'mode', 'same'], true)) { return [null, ['invalid', 'key']]; }
        }
        if (property_exists($item, 'same') && !is_bool($item->same)) { return [null, ['invalid', 'key']]; }
        $hasAdd = property_exists($item, 'add');
        $hasMatch = property_exists($item, 'match');
        $hasMode = property_exists($item, 'mode');
        if ($hasAdd && ($hasMatch || $hasMode)) { return [null, ['invalid', 'form']]; }
        if ($hasAdd) {
            $add = $item->add;
            if (!is_object($add)) { return [null, ['invalid', 'add']]; }
            foreach (array_keys(get_object_vars($add)) as $key) {
                if (!in_array($key, ['asset', 'at'], true)) { return [null, ['invalid', 'add']]; }
            }
            if (!isset($add->asset) || !is_string($add->asset) || !preg_match('/^[a-f0-9]{64}$/D', $add->asset)) { return [null, ['invalid', 'asset']]; }
            if (!isset($add->at) || !is_string($add->at) || !in_array($add->at, self::AT, true)) { return [null, ['invalid', 'at']]; }
            return [['form' => 'add', 'asset' => $add->asset, 'at' => $add->at], null];
        }
        if (!$hasMatch || !$hasMode) { return [null, ['invalid', 'form']]; }
        if (!is_string($item->mode) || !in_array($item->mode, self::MODES, true)) { return [null, ['invalid', 'mode']]; }
        $match = $item->match;
        if (!is_object($match)) { return [null, ['invalid', 'match']]; }
        foreach (array_keys(get_object_vars($match)) as $key) {
            if (!in_array($key, ['by', 'v', 't', 'h', 'n'], true)) { return [null, ['invalid', 'match']]; }
        }
        if (!isset($match->by) || !is_string($match->by) || !in_array($match->by, self::BY, true)) { return [null, ['invalid', 'by']]; }
        if (!isset($match->v) || !is_string($match->v) || $match->v === '' || strlen($match->v) > 2048) { return [null, ['invalid', 'v']]; }
        if (!isset($match->t) || !is_string($match->t) || !in_array($match->t, ['link', 'style'], true)) { return [null, ['invalid', 't']]; }
        if ($match->by === 'href' && $match->t !== 'link') { return [null, ['invalid', 't']]; }
        if ($match->by === 'sha1_16' && ($match->t !== 'style' || !preg_match('/^[a-f0-9]{16}$/D', $match->v))) { return [null, ['invalid', 'v']]; }
        $pin = null;
        if (property_exists($match, 'h')) {
            if ($match->by !== 'id' || $match->t !== 'style' || !is_string($match->h) || !preg_match('/^[a-f0-9]{16}$/D', $match->h)) { return [null, ['invalid', 'h']]; }
            $pin = $match->h;
        }
        $count = null;
        if (property_exists($match, 'n')) {
            if (!is_int($match->n) || $match->n < 1) { return [null, ['invalid', 'n']]; }
            $count = $match->n;
        }
        if ($match->t === 'style' && $item->mode !== 'drop') { return [null, ['unsupported', 'style_mode']]; }
        return [['form' => 'mode', 'by' => $match->by, 'v' => $match->v, 't' => $match->t, 'h' => $pin, 'n' => $count, 'mode' => $item->mode], null];
    }

    
    public static function sha1_16($body)
    {
        $body = (string) $body;
        $mask = wps_ic_plan_mask::fromPlan();
        return substr(sha1($mask === [] ? $body : wps_ic_plan_mask::apply($body, $mask, true)), 0, 16);
    }

    
    public static function unsafe($css)
    {
        $css = (string) $css;
        if (stripos($css, '</style') !== false) { return 'style_end'; }
        if (strpos($css, '<!--') !== false) { return 'comment'; }
        if (stripos($css, '<script') !== false) { return 'script'; }
        if (stripos($css, '@import') !== false) { return 'import'; }
        $urls = [];
        $plain = preg_match_all('~url\(\s*(["\']?)(.*?)\1\s*\)~is', $css, $found);
        $sets = preg_match_all('~image-set\(((?:[^()"\']|"[^"]*"|\'[^\']*\')*)\)~i', $css, $imageSets);
        if ($plain === false || $sets === false) { return 'regex'; }
        if ($plain) { $urls = $found[2]; }
        foreach ($imageSets[1] as $body) {
            $strings = [];
            $listed = preg_match_all('~"([^"]*)"|\'([^\']*)\'~', $body, $strings);
            if ($listed === false) { return 'regex'; }
            foreach ($strings[0] as $i => $_) { $urls[] = $strings[1][$i] !== '' ? $strings[1][$i] : $strings[2][$i]; }
        }
        foreach ($urls as $url) {
            $token = self::urlToken(trim($url));
            if ($token !== '') { return $token; }
        }
        return '';
    }

    private static function urlToken($url)
    {
        if ($url === '' || $url[0] === '#') { return ''; }
        $control = preg_match('/[\x00-\x1f\x7f\\\\]/', $url);
        $data = preg_match('~^data:~i', $url);
        $remote = preg_match('~^(?:https?:)?//~i', $url);
        $scheme = preg_match('~^[a-z][a-z0-9+.-]*:~i', $url);
        if ($control === false || $data === false || $remote === false || $scheme === false) { return 'regex'; }
        if ($control) { return 'url'; }
        if ($data) { return 'data_url'; }
        if ($remote) {
            $prefix = class_exists('wps_ic_plan_store') ? wps_ic_plan_store::prefix() : '';
            return wps_ic_plan_rules::swapTarget($url) || ($prefix !== '' && strpos($url, $prefix) === 0) ? '' : 'url';
        }
        return $scheme ? 'url' : '';
    }

    
    public static function headEarly($html)
    {
        $html = (string) $html;
        $first = null;
        foreach (['link', 'script', 'style'] as $name) {
            foreach (wps_ic_plan_rules::tags($html, $name) as $at => $tag) {
                if ($tag['head']) {
                    if ($first === null || $at < $first) { $first = $at; }
                    break;
                }
            }
        }
        if ($first === null) { return null; }
        foreach (wps_ic_plan_rules::tags($html, 'meta') as $at => $tag) {
            if (!$tag['head'] || !array_key_exists('charset', $tag['attrs'])) { continue; }
            $end = $at + strlen($tag['tag']);
            if ($end > $first) { $first = $end; }
        }
        return $first;
    }

    
    public static function afterCrit($html)
    {
        foreach (wps_ic_plan_rules::tags((string) $html, 'style') as $at => $tag) {
            if (self::text($tag['attrs']['id'] ?? null) === 'wpc-critical-css') { return $at + strlen($tag['tag']); }
        }
        return null;
    }

    private static function locate($html, $at)
    {
        return $at === 'head_early' ? self::headEarly($html) : self::afterCrit($html);
    }

    private static function text($raw)
    {
        return is_string($raw) ? wps_rewriteLogic::stableAttributeText($raw) : null;
    }

    private static function code($why, $r = '')
    {
        $code = wps_ic_plan_envelope::codeOf((string) $why);
        $token = preg_match('/^[a-z0-9_]{1,24}$/D', (string) $why) ? (string) $why : '';
        if ($code === '') { return ['unsupported', $r !== '' ? $r : $token]; }
        return [$code, $r !== '' ? $r : ($code !== $why ? $token : '')];
    }

    private static function legEntries($device)
    {
        return wps_ic_plan_envelope::forRender($device);
    }

    private static function body($block, $open)
    {
        $inner = substr($block, strlen($open));
        $end = strripos($inner, '</style');
        if ($end === false) { return $inner; }
        $rest = substr($inner, $end + 7);
        $tail = strlen($rest) > 0 && substr($rest, -1) === "\n" ? substr($rest, 0, -1) : $rest;
        $gap = strlen($tail) - 1;
        if ($gap < 0 || $tail[$gap] !== '>' || trim(substr($tail, 0, $gap), " \t\n\v\f\r") !== '') { return $inner; }
        return substr($inner, 0, $end) . ($tail === $rest ? '' : "\n");
    }

    private static function owned(array $attrs)
    {
        $id = self::text($attrs['id'] ?? null);
        if ($id !== null && strpos($id, 'wpc-') === 0) { return true; }
        foreach (array_keys($attrs) as $name) {
            if (strpos((string) $name, 'data-wpc-') === 0 && $name !== 'data-wpc-plan-node') { return true; }
        }
        return false;
    }

    private static function hits(array $spec, array $links, array $styles, array &$styleHashes = [], &$maskWhy = null)
    {
        $maskWhy = null;
        $out = [];
        if ($spec['t'] === 'link') {
            foreach ($links as $at => $tag) {
                $href = self::text($tag['attrs']['href'] ?? null);
                $rel = self::text($tag['attrs']['rel'] ?? null);
                if ($spec['by'] === 'href') {
                    if ($href === null || !self::sameHref($href, $spec['v']) || $rel === null || strtolower(trim($rel)) !== 'stylesheet') { continue; }
                } elseif (self::text($tag['attrs']['id'] ?? null) !== $spec['v']) { continue; }
                $out[] = ['k' => 'link', 'at' => $at, 'tag' => $tag['tag'], 'href' => (string) $href, 'attrs' => $tag['attrs']];
            }
            return $out;
        }
        $usesMask = $spec['by'] === 'sha1_16' || ($spec['by'] === 'id' && $spec['h'] !== null);
        $over = false;
        foreach ($styles as $at => $tag) {
            if ($spec['by'] === 'id' && self::text($tag['attrs']['id'] ?? null) !== $spec['v']) { continue; }
            if ($usesMask) {
                if (!isset($styleHashes[$at])) {
                    $body = self::body($tag['tag'], $tag['open']);
                    $mask = wps_ic_plan_mask::fromPlan();
                    $masked = $mask === [] ? $body : wps_ic_plan_mask::apply($body, $mask, true);
                    $isOver = $mask !== [] && wps_ic_plan_mask::lastExceeded();
                    $styleHashes[$at] = [$isOver ? null : substr(sha1($masked), 0, 16), $isOver];
                }
                list($hash, $isOver) = $styleHashes[$at];
                if ($isOver) { $over = true; continue; }
                $want = $spec['by'] === 'id' ? $spec['h'] : $spec['v'];
                if ($hash !== $want) { continue; }
            }
            $out[] = ['k' => 'style', 'at' => $at, 'tag' => $tag['tag'], 'attrs' => $tag['attrs']];
        }
        if ($over) { $maskWhy = ['over_cap', 'mask_budget']; return []; }
        return $out;
    }

    private static function clean($url, $entities = true)
    {
        $url = (string) $url;
        if ($entities && strpos($url, '&') !== false) { $url = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
        $url = trim(self::kept(preg_replace('/[\t\r\n]/', '', $url), $url), "\x00..\x20");
        $url = self::kept(preg_replace('/#.*$/s', '', $url), $url);
        $url = self::kept(preg_replace('~^(https://[^/?]*?):443(?=[/?]|$)~i', '$1', $url), $url);
        return self::kept(preg_replace('~^(http://[^/?]*?):80(?=[/?]|$)~i', '$1', $url), $url);
    }

    private static function kept($result, $fallback)
    {
        return is_string($result) ? $result : (string) $fallback;
    }

    private static function dots($path)
    {
        $out = [];
        $segments = explode('/', $path);
        $last = count($segments) - 1;
        foreach ($segments as $i => $segment) {
            if ($segment === '..') {
                if (count($out) > 1) { array_pop($out); }
            } elseif ($segment !== '.') {
                $out[] = $segment;
            }
            if (($segment === '.' || $segment === '..') && $i === $last) { $out[] = ''; }
        }
        return implode('/', $out) ?: '/';
    }

    private static function norm($url)
    {
        $url = self::clean($url);
        $encoded = self::kept(preg_replace_callback('/[\x00-\x20\x7f<>"\'\\\\]/', function ($char) { return sprintf('%%%02X', ord($char[0])); }, $url), $url);
        $address = wps_ic_plan_rules::address($encoded);
        if (!is_array($address) || !preg_match('~^(//[^/]*)(.*)$~s', $address['path'], $m)) { return ['path' => self::kept(preg_replace('/\?.*$/s', '', $url), $url), 'exact' => $url]; }
        $rest = strtr(rawurldecode($m[2]), ['%' => '%25', '?' => '%3F', '#' => '%23']);
        $path = $m[1] . self::dots(self::kept(preg_replace('~/{2,}~', '/', $rest), $rest));
        $tail = (string) substr($address['exact'], strlen($address['path']));
        $query = self::kept(preg_replace('/[?&]icv(?:_random)?=[^&]*$/', '', $tail), $tail);
        return ['path' => $path, 'exact' => $path . $query];
    }

    private static function onZone($url)
    {
        if (!class_exists('wps_cdn_rewrite') || empty(wps_cdn_rewrite::$zone_name)) { return false; }
        $zone = strtolower((string) preg_replace('#/.*$#', '', (string) wps_cdn_rewrite::$zone_name));
        return $zone !== '' && strtolower((string) parse_url(self::clean($url), PHP_URL_HOST)) === $zone;
    }

    private static function servedOf($url)
    {
        $url = self::clean($url);
        return self::norm(self::onZone($url) ? $url : wps_cdn_rewrite::reformat_url($url));
    }

    private static function zoneLane()
    {
        return class_exists('wps_cdn_rewrite') && !empty(wps_cdn_rewrite::$zone_name) && !empty(wps_cdn_rewrite::$css) && (string) wps_cdn_rewrite::$css !== '0';
    }

    private static function laneKey($url)
    {
        $norm = self::norm($url);
        if (self::onZone($url) || (string) wps_cdn_rewrite::$externalUrlEnabled === '1') { return self::servedOf($url)['exact']; }
        $home = parse_url((string) home_url());
        $own = empty($home['host']) ? '' : '//' . preg_replace('/^www\./', '', strtolower($home['host'])) . (isset($home['port']) ? ':' . $home['port'] : '') . '/';
        return $own !== '' && strpos($norm['path'], $own) === 0 ? self::servedOf($url)['exact'] : $norm['exact'];
    }

    private static function sameHref($a, $b)
    {
        if ($a === $b || self::norm($a)['exact'] === self::norm($b)['exact']) { return true; }
        return (self::onZone($a) || self::onZone($b)) && self::servedOf($a)['exact'] === self::servedOf($b)['exact'];
    }

    private static function samePath($a, $b)
    {
        if (self::norm($a)['path'] === self::norm($b)['path']) { return true; }
        return (self::onZone($a) || self::onZone($b)) && self::servedOf($a)['path'] === self::servedOf($b)['path'];
    }

    public static function assetKeys($url, $document = null)
    {
        $url = self::clean($url);
        $shipped = 'href:' . $url;
        $split = strcspn($url, '?#');
        $path = self::kept(preg_replace_callback('/[\x00-\x20"<>`{}^\x7F-\xFF]/', function ($char) {
            return sprintf('%%%02X', ord($char[0]));
        }, str_replace('\\', '/', substr($url, 0, $split))), substr($url, 0, $split));
        $url = $path . self::kept(preg_replace_callback('/[\x00-\x20"<>\x27\x7F-\xFF]/', function ($char) {
            return sprintf('%%%02X', ord($char[0]));
        }, substr($url, $split)), substr($url, $split));
        if ($document !== null) { $url = $document->absoluteElementUrl($url, PHP_INT_MAX); }
        $address = wps_ic_plan_rules::address(self::clean($url, false));
        if (!is_array($address)) {
            $raw = (string) substr($shipped, 5);
            if ($document !== null) { $raw = $document->absoluteElementUrl($raw, PHP_INT_MAX); }
            $address = wps_ic_plan_rules::address(self::clean($raw, false));
        }
        if (!is_array($address)) { return [$shipped]; }
        $key = preg_replace_callback('/%[0-9a-f]{2}/i', function ($escape) {
            $char = chr(hexdec(substr($escape[0], 1)));
            return preg_match('/^[a-z0-9._~-]$/iD', $char) ? $char : $escape[0];
        }, $address['path']);
        return is_string($key) ? [$key . substr($address['exact'], strlen($address['path']))] : [$shipped];
    }

    private static function swapsLive(array $attrs)
    {
        return strtolower(trim((string) self::text($attrs['rel'] ?? null))) === 'preload'
            && preg_match('/\bstylesheet\b/i', (string) self::text($attrs['onload'] ?? null)) === 1;
    }

    private static function twins(array $hits, array $links, $html)
    {
        $at = [];
        foreach ($hits as $hit) { if ($hit['k'] === 'link') { $at[$hit['at']] = true; } }
        $sheets = [];
        foreach ($links as $offset => $tag) {
            $href = self::text($tag['attrs']['href'] ?? null);
            if (!isset($at[$offset]) && $href !== null && strtolower(trim((string) self::text($tag['attrs']['rel'] ?? null))) === 'stylesheet') { $sheets[] = $href; }
        }
        $out = [];
        $unowned = false;
        foreach ($links as $offset => $tag) {
            if (isset($at[$offset])) { continue; }
            $href = self::text($tag['attrs']['href'] ?? null);
            if ($href === null || strtolower(trim((string) self::text($tag['attrs']['rel'] ?? null))) !== 'preload'
                || (strtolower(trim((string) self::text($tag['attrs']['as'] ?? null))) !== 'style' && !self::swapsLive($tag['attrs']))) { continue; }
            foreach ($hits as $hit) {
                if ($hit['k'] !== 'link' || !self::samePath($href, $hit['href'])) { continue; }
                if (self::sameHref($href, $hit['href'])) { $out[$offset] = $tag; continue 2; }
                $owner = false;
                foreach ($sheets as $sheet) { if (self::sameHref($href, $sheet)) { $owner = true; break; } }
                if (!$owner) { $unowned = true; }
            }
        }
        if (!$unowned) {
            $zone = self::zoneLane();
            $keys = [];
            foreach ($hits as $hit) { if ($hit['k'] === 'link' && $zone) { $keys[self::laneKey($hit['href'])] = true; } }
            $others = [];
            foreach ($links as $offset => $tag) { if (!isset($at[$offset]) && !isset($out[$offset])) { $others[] = $tag; } }
            $noscript = self::noscriptLinks($html);
            if ($noscript === null) { $unowned = true; }
            foreach ((array) $noscript as $tag) { $others[] = $tag; }
            foreach ($others as $tag) {
                $href = self::text($tag['attrs']['href'] ?? null);
                $rel = strtolower(trim((string) self::text($tag['attrs']['rel'] ?? null)));
                if ($href === null || ($rel !== 'stylesheet' && ($rel !== 'preload'
                    || (strtolower(trim((string) self::text($tag['attrs']['as'] ?? null))) !== 'style' && !self::swapsLive($tag['attrs']))))) { continue; }
                if ($zone && isset($keys[self::laneKey($href)])) { $unowned = true; break; }
                foreach ($hits as $hit) {
                    if ($hit['k'] === 'link' && self::sameHref($href, $hit['href'])) { $unowned = true; break 2; }
                }
            }
        }
        return [$out, $unowned];
    }

    private static function noscriptLinks($html)
    {
        $out = [];
        if (stripos((string) $html, '<noscript') === false) { return $out; }
        $found = preg_match_all('~<noscript\b[^>]*>(.*?)</noscript\s*>~is', (string) $html, $blocks);
        if ($found === false) { return null; }
        if ($found === 0) { return $out; }
        foreach ($blocks[1] as $inner) {
            foreach (wps_ic_plan_rules::tags($inner, 'link') as $tag) { $out[] = $tag; }
        }
        return $out;
    }

    




    public static function lazy($html, $device, $csp, $parkAllowed, callable $link)
    {
        self::$verdict = [];
        self::$conflict = [];
        self::$reached = true;
        self::$inlineLink = $link;
        $entries = self::legEntries($device);
        $skipped = wps_ic_plan_dispatch::held($device);
        $groups = [];
        $mode = [];
        $swaps = [];
        foreach ($entries as $entry) {
            if ($entry['g'] !== '') { $groups[$entry['g']][] = $entry; }
            if ($entry['w'] !== null || ($entry['g'] !== '' && isset($skipped[$entry['g']]))) { continue; }
            if ($entry['verb'] === 'swap' && is_object($entry['item']) && isset($entry['item']->match) && is_object($entry['item']->match)
                && isset($entry['item']->match->v) && is_string($entry['item']->match->v)) {
                $swaps[] = $entry;
            }
            if ($entry['verb'] !== 'css') { continue; }
            list($spec, $bad) = self::shape($entry['item']);
            if ($bad === null && $spec['form'] === 'mode') { $mode[$entry['id']] = [$entry, $spec]; }
        }
        if ($mode === []) { return []; }
        $links = wps_ic_plan_rules::tags((string) $html, 'link');
        $styles = wps_ic_plan_rules::tags((string) $html, 'style');
        $dropOn = function_exists('wpc_policy_cohort') && wpc_policy_cohort('plan_css_drop') === 1;
        $styleHashes = [];
        $state = [];
        foreach ($mode as $id => $pair) {
            $entry = $pair[0];
            $spec = $pair[1];
            $state[$id] = ['entry' => $entry, 'spec' => $spec, 'hits' => [], 'bytes' => 0];
            if ($entry['g'] !== '') {
                foreach ($groups[$entry['g']] as $mate) {
                    if ($mate['id'] === $id || isset($mode[$mate['id']])) { continue; }
                    if ($mate['w'] === null && ($mate['verb'] !== 'css' || self::shape($mate['item'])[1] === null)) {
                        $state[$id]['refuse'] = ['unsupported', 'group_mix'];
                        break;
                    }
                    $state[$id]['hold'] = true;
                }
            }
            if (isset($state[$id]['refuse'])) { continue; }
            if (isset($state[$id]['hold'])) { continue; }
            if ($spec['mode'] === 'drop' && !$dropOn) { $state[$id]['refuse'] = ['unsupported', 'not_enabled']; continue; }
            if ($spec['mode'] === 'inline' && $csp) { $state[$id]['refuse'] = ['unsupported', 'csp']; continue; }
            if ($spec['mode'] === 'defer' && $csp) { $state[$id]['refuse'] = ['no_loader', 'csp']; continue; }
            if ($spec['mode'] === 'defer' && !$parkAllowed) { $state[$id]['refuse'] = ['unsupported', 'no_park']; continue; }
            if ($spec['mode'] === 'defer' && class_exists('wps_cacheHtml') && wps_cacheHtml::wpc_css_total_live()) { $state[$id]['refuse'] = ['unsupported', 'passthrough']; continue; }
            $maskWhy = null;
            $hits = self::hits($spec, $links, $styles, $styleHashes, $maskWhy);
            if ($maskWhy !== null) { $state[$id]['refuse'] = $maskWhy; continue; }
            if ($hits === []) { $state[$id]['refuse'] = ['not_on_page', '']; continue; }
            foreach ($hits as $hit) {
                if (self::owned($hit['attrs'])) { $state[$id]['refuse'] = ['page_owns', 'excluded']; break; }
            }
            if (isset($state[$id]['refuse'])) { continue; }
            if (($spec['by'] === 'id' && count($hits) > 1) || ($spec['n'] !== null && count($hits) !== $spec['n'])) { $state[$id]['refuse'] = ['ambiguous', '']; continue; }
            list($twins, $unowned) = self::twins($hits, $links, $html);
            foreach ($twins as $twin) {
                if (self::owned($twin['attrs']) || (function_exists('wpc_css_opt_out') && wpc_css_opt_out($twin['tag']))) { $state[$id]['refuse'] = ['page_owns', 'excluded']; break; }
            }
            if (isset($state[$id]['refuse'])) { continue; }
            if ($unowned) { $state[$id]['refuse'] = ['unsupported', 'twin_ambiguous']; continue; }
            $state[$id]['hits'] = $hits;
            $state[$id]['twins'] = $twins;
        }
        $targets = [];
        foreach ($state as $id => $one) {
            if (isset($one['refuse']) || isset($one['hold'])) { continue; }
            foreach ($one['hits'] as $hit) { $targets[$hit['k'] === 'link' ? 'L' . $hit['at'] : 'S' . $hit['at']][$id] = true; }
        }
        foreach ($state as $id => $one) {
            if (isset($one['refuse']) || isset($one['hold'])) { continue; }
            foreach (array_keys($one['twins']) as $at) { $targets['L' . $at][$id] = true; }
        }
        foreach ($targets as $sharers) {
            if (count($sharers) < 2) { continue; }
            foreach (array_keys($sharers) as $id) { $state[$id]['refuse'] = ['conflict', 'mode']; }
        }
        foreach ($state as $id => $one) {
            if (isset($one['refuse']) || isset($one['hold'])) { continue; }
            foreach ($one['hits'] as $hit) {
                $bytes = $hit['k'] === 'link' ? $hit['href'] : $hit['tag'];
                foreach ($swaps as $swap) {
                    $needle = $swap['item']->match->v;
                    if ($hit['k'] === 'link' ? self::sameHref($needle, $bytes) : strpos($bytes, $needle) !== false) {
                        if ($one['spec']['mode'] !== 'drop' && self::swapComposeOn()) {
                            if ($one['spec']['mode'] === 'inline') { $state[$id]['pending'] = true; }
                            continue;
                        }
                        if ($one['spec']['mode'] !== 'drop') { $state[$id]['refuse'] = ['unsupported', 'swap_' . $one['spec']['mode']]; continue; }
                        $state[$id]['refuse'] = ['conflict', 'swap'];
                        self::$conflict[$swap['id']] = $swap;
                    }
                }
            }
        }
        $used = 0;
        foreach ($state as $id => $one) {
            if (isset($one['refuse']) || isset($one['hold'])) { continue; }
            $mode = $one['spec']['mode'];
            foreach ($one['hits'] as $at => $hit) {
                if ($hit['k'] === 'style') { continue; }
                if (!empty($one['pending'])) {
                    list($unused, $why, $r) = $link($hit['at'], $hit['tag'], 'drop', []);
                    if ($why !== '') { $state[$id]['refuse'] = self::code($why, (string) $r); break; }
                    $state[$id]['hits'][$at]['out'] = wps_ic_plan_rules::markTag($hit['tag'], [(string) $id]);
                    continue;
                }
                list($out, $why, $r) = $link($hit['at'], $hit['tag'], $mode, [(string) $id]);
                if ($why !== '') { $state[$id]['refuse'] = self::code($why, (string) $r); break; }
                $state[$id]['hits'][$at]['out'] = $out;
                if ($mode === 'inline') {
                    $css = self::body($out, substr($out, 0, (int) strpos($out, '>') + 1));
                    foreach ($swaps as $swap) {
                        if (strpos($css, $swap['item']->match->v) !== false) {
                            $state[$id]['refuse'] = ['unsupported', 'swap_inline'];
                            break 2;
                        }
                    }
                    $state[$id]['bytes'] += strlen($css);
                }
            }
            if (!isset($state[$id]['refuse']) && $state[$id]['bytes'] > 0) {
                if ($used + $state[$id]['bytes'] > self::PAGE_BYTES) { $state[$id]['refuse'] = ['over_cap', 'bytes']; } else { $used += $state[$id]['bytes']; }
            }
        }
        $held = [];
        foreach ($state as $id => $one) {
            if ((isset($one['refuse']) || isset($one['hold'])) && $one['entry']['g'] !== '') { $held[$one['entry']['g']] = true; }
        }
        $edits = ['out' => [], 'style_drop' => []];
        foreach ($state as $id => $one) {
            if (isset($one['refuse'])) { self::$verdict[$id] = ['refuse' => $one['refuse']]; continue; }
            if (isset($one['hold']) || ($one['entry']['g'] !== '' && isset($held[$one['entry']['g']]))) { self::$verdict[$id] = ['hold' => true]; continue; }
            $mark = [];
            foreach ($one['twins'] as $at => $twin) {
                $edits['out'][$at] = !empty($one['pending']) ? wps_ic_plan_rules::markTag($twin['tag'], [(string) $id]) : '';
            }
            foreach ($one['hits'] as $hit) {
                if ($hit['k'] === 'link') { $edits['out'][$hit['at']] = $hit['out']; } else { $edits['style_drop'][$hit['tag']] = true; }
                $mark[] = ['k' => $hit['k'], 'href' => $hit['href'] ?? '', 'tag' => $hit['tag'], 'out' => $hit['out'] ?? ''];
            }
            self::$verdict[$id] = ['mode' => $one['spec']['mode'], 'hits' => $mark, 'pending' => !empty($one['pending']), 'twins' => count($one['twins'])];
        }
        return $edits['out'] === [] && $edits['style_drop'] === [] ? [] : $edits;
    }

    private static function served($final, array $links, $id, array $verdict)
    {
        $mode = $verdict['mode'];
        $live = '/^(?:stylesheet|' . substr(self::DEFERRED_REL, 2, -2) . ')$/';
        $marked = 0;
        $want = 0;
        foreach ($verdict['hits'] as $hit) {
            if ($hit['k'] === 'style') {
                if (strpos($final, $hit['tag']) !== false) { return false; }
                continue;
            }
            $want++;
            $found = false;
            foreach ($links as $tag) {
                $href = self::text($tag['attrs']['href'] ?? null);
                $rel = strtolower(trim((string) self::text($tag['attrs']['rel'] ?? null)));
                $ids = preg_split('/\s+/', (string) self::text($tag['attrs']['data-wpc-p'] ?? null), -1, PREG_SPLIT_NO_EMPTY);
                $isLive = preg_match($live, $rel);
                if ($ids === false || $isLive === false) { return false; }
                $same = $href !== null && self::sameHref($href, $hit['href']);
                if ($isLive || self::swapsLive($tag['attrs'])) {
                    $members = json_decode((string) self::text($tag['attrs']['data-wpc-fb'] ?? null), true);
                    foreach (is_array($members) ? $members : [] as $member) {
                        if (is_string($member) && self::sameHref($member, $hit['href'])) { return false; }
                    }
                }
                if (in_array($id, $ids, true)) {
                    if ($same && empty($verdict['pending']) && ($mode !== 'defer' || !preg_match(self::DEFERRED_REL, $rel))) { return false; }
                    if ($same) { $found = true; }
                    continue;
                }
                if ($same && ($isLive || self::swapsLive($tag['attrs']))) { return false; }
            }
            if (($mode === 'defer' || !empty($verdict['pending'])) && !$found) { return false; }
        }
        if ($mode !== 'inline' || $want === 0 || !empty($verdict['pending'])) { return true; }
        foreach (wps_ic_plan_rules::tags($final, 'style') as $tag) {
            $marks = preg_split('/\s+/', (string) self::text($tag['attrs']['data-wpc-p'] ?? null), -1, PREG_SPLIT_NO_EMPTY);
            if ($marks === false) { return false; }
            if (in_array($id, $marks, true)) { $marked++; }
        }
        return $marked >= $want;
    }

    private static function pageCss($html)
    {
        return wps_cdn_rewrite::wpc_csp_blocks_inline_styles((string) $html);
    }

    public static function bind($html, $device, array $items, callable $refuse)
    {
        $verdict = self::$verdict;
        $conflict = self::$conflict;
        self::$verdict = [];
        self::$conflict = [];
        self::$bound = [];
        $reached = self::$reached;
        self::$seen = $reached;
        self::$reached = false;
        foreach ($conflict as $entry) { $refuse($entry, 'conflict', 'swap'); }
        $final = null;
        $finalLinks = null;
        $inline = 0;
        foreach ($verdict as $one) {
            if (isset($one['mode']) && $one['mode'] === 'inline') {
                foreach ($one['hits'] as $hit) { $inline += strlen(self::body($hit['out'], substr($hit['out'], 0, (int) strpos($hit['out'], '>') + 1))); }
            }
        }
        $spent = $inline;
        $csp = null;
        $entries = self::legEntries($device);
        foreach ($items as $entry) {
            $id = (string) $entry['id'];
            list($spec, $bad) = self::shape($entry['item']);
            if ($bad !== null) { $refuse($entry, $bad[0], $bad[1]); continue; }
            if ($spec['form'] === 'mode') {
                $one = $verdict[$id] ?? null;
                if ($one === null && in_array($spec['mode'], ['inline', 'defer'], true) && self::pageCss($html) && wps_cdn_rewrite::wpc_csp_engine_stands_down((string) $html)) { $refuse($entry, $spec['mode'] === 'defer' ? 'no_loader' : 'unsupported', 'csp'); continue; }
                if ($one === null) { $refuse($entry, 'unsupported', 'no_crit'); continue; }
                if (isset($one['refuse'])) { $refuse($entry, $one['refuse'][0], $one['refuse'][1]); continue; }
                if (isset($one['hold'])) { continue; }
                if ($final === null) {
                    $final = wps_ic_plan_dispatch::finalBytes($html);
                    $finalLinks = wps_ic_plan_rules::tags($final, 'link');
                }
                if (!self::served($final, $finalLinks, $id, $one)) { $refuse($entry, 'unsupported', 'final_bytes'); continue; }
                $count = count($one['hits']);
                $bytes = 0;
                if ($one['mode'] === 'inline' && empty($one['pending'])) {
                    foreach ($one['hits'] as $hit) { $bytes += strlen(self::body($hit['out'], substr($hit['out'], 0, (int) strpos($hit['out'], '>') + 1))); }
                }
                self::$bound[$id] = ['mode' => $one['mode'], 'pending' => !empty($one['pending']), 'twins' => $one['twins'], 'bytes' => $bytes,
                    'h' => $one['mode'] === 'inline' ? ['css' => $count] : ($one['hits'][0]['k'] === 'style' ? ['inline' => $count] : ['link' => $count])];
                continue;
            }
            $found = null;
            foreach ($entries as $other) {
                if ($other['verb'] === 'asset' && is_object($other['item']) && isset($other['item']->sha256) && $other['item']->sha256 === $spec['asset']) { $found = $other['item']; break; }
            }
            if ($found === null) { $refuse($entry, 'not_landed', 'unknown_asset'); continue; }
            if (!isset($found->type) || $found->type !== 'css') { $refuse($entry, 'bad_type'); continue; }
            if (in_array($spec['asset'], wps_ic_plan_store::killed(), true)) { $refuse($entry, 'killed'); continue; }
            $path = wps_ic_plan_store::path($spec['asset'], 'css');
            if ($path === null) { $refuse($entry, 'not_landed', 'pending'); continue; }
            $css = @file_get_contents($path);
            if (!is_string($css) || wps_ic_plan_store::sniff($css, 'css') !== 'css') { $refuse($entry, 'bad_type'); continue; }
            $token = self::unsafe($css);
            if ($token !== '') { $refuse($entry, 'css_unsafe', $token); continue; }
            if ($spent + strlen($css) > self::PAGE_BYTES) { $refuse($entry, 'over_cap', 'bytes'); continue; }
            if ($csp === null) { $csp = self::pageCss($html); }
            if ($csp) { $refuse($entry, 'unsupported', 'csp'); continue; }
            if ($final === null) {
                $final = wps_ic_plan_dispatch::finalBytes($html);
                $finalLinks = wps_ic_plan_rules::tags($final, 'link');
            }
            if ($spec['at'] === 'after_crit' && !$reached) { $refuse($entry, 'unsupported', 'no_crit'); continue; }
            if (self::locate($html, $spec['at']) === null) { $refuse($entry, 'unsupported', $spec['at'] === 'after_crit' ? 'no_crit' : 'no_head'); continue; }
            if (self::locate($final, $spec['at']) === null) { $refuse($entry, 'unsupported', 'final_bytes'); continue; }
            $url = wps_ic_plan_store::url($spec['asset'], 'css');
            if ($url === null) { $refuse($entry, 'not_landed', 'pending'); continue; }
            $spent += strlen($css);
            self::$bound[$id] = ['at' => $spec['at'], 'css' => $css, 'refs' => array_merge([$url], wps_ic_plan_store::fontRefs($css))];
        }
        self::$spent = $spent;
    }

    public static function apply($html, $device, array $items, callable $refuse, callable $write)
    {
        $edits = [];
        $order = [];
        $spent = 0;
        foreach (self::$bound as $bound) { $spent += strlen($bound['css'] ?? '') + ($bound['bytes'] ?? 0); }
        foreach ($items as $entry) {
            $id = (string) $entry['id'];
            $bound = self::$bound[$id] ?? null;
            if ($bound === null) { continue; }
            if (!empty($bound['pending'])) {
                $putInline = [];
                $inlineCount = 0;
                $twins = 0;
                $bytes = 0;
                $bad = null;
                foreach (wps_ic_plan_rules::tags($html, 'link') as $at => $tag) {
                    $ids = preg_split('/\s+/', (string) self::text($tag['attrs']['data-wpc-p'] ?? null), -1, PREG_SPLIT_NO_EMPTY);
                    if ($ids === false) { $bad = ['unsupported', 'regex']; break; }
                    if (!in_array($id, $ids, true)) { continue; }
                    if (strtolower(trim((string) self::text($tag['attrs']['rel'] ?? null))) === 'preload'
                        && strtolower(trim((string) self::text($tag['attrs']['as'] ?? null))) === 'style') {
                        $putInline[$at] = [strlen($tag['tag']), ''];
                        $twins++;
                        continue;
                    }
                    list($out, $why, $r) = call_user_func(self::$inlineLink, $at, $tag['tag'], 'inline', $ids);
                    if ($why !== '') { $bad = self::code($why, (string) $r); break; }
                    $inlineCount++;
                    $bytes += strlen(self::body($out, substr($out, 0, (int) strpos($out, '>') + 1)));
                    $putInline[$at] = [strlen($tag['tag']), $out];
                }
                if ($bad === null && ($inlineCount !== $bound['h']['css'] || $twins !== $bound['twins'])) { $bad = ['unsupported', 'final_bytes']; }
                if ($bad === null && $spent + $bytes > self::PAGE_BYTES) { $bad = ['over_cap', 'bytes']; }
                if ($bad !== null) { $refuse($entry, $bad[0], $bad[1]); continue; }
                $spent += $bytes;
                krsort($putInline);
                foreach ($putInline as $at => $edit) { $html = substr_replace($html, $edit[1], $at, $edit[0]); }
                $write($id, $bound['h']);
                continue;
            }
            if (!isset($bound['at'])) { $write($id, $bound['h']); continue; }
            $edits[$bound['at']][] = [$id, '<style data-wpc-p="' . $id . '">' . $bound['css'] . '</style>'];
            $order[$id] = $bound['at'];
        }
        $put = [];
        foreach ($edits as $at => $blocks) {
            $offset = self::locate($html, $at);
            if ($offset === null) {
                foreach ($items as $entry) {
                    if (isset($order[$entry['id']]) && $order[$entry['id']] === $at) { $refuse($entry, 'unsupported', $at === 'after_crit' ? 'no_crit' : 'no_head'); }
                }
                continue;
            }
            $put[$offset] = ($put[$offset] ?? '') . implode('', array_map(function ($block) { return $block[1]; }, $blocks));
            foreach ($blocks as $block) { $write($block[0], ['css' => 1]); }
        }
        krsort($put);
        foreach ($put as $offset => $text) {
            $html = substr($html, 0, $offset) . $text . substr($html, $offset);
        }
        return $html;
    }

    public static function refs(array $entry)
    {
        return self::$bound[(string) $entry['id']]['refs'] ?? [];
    }

    public static function finish()
    {
        self::$spent = 0;
        self::$seen = null;
        self::$reached = false;
    }

    
    public static function frame($html, $device, $sha, $id, $at, $capped)
    {
        $found = null;
        foreach (self::legEntries($device) as $other) {
            if ($other['verb'] === 'asset' && is_object($other['item']) && isset($other['item']->sha256) && $other['item']->sha256 === $sha) { $found = $other['item']; break; }
        }
        if ($found === null) { return [null, ['not_landed', 'unknown_asset']]; }
        if (!isset($found->type) || $found->type !== 'css') { return [null, ['bad_type', '']]; }
        if (in_array($sha, wps_ic_plan_store::killed(), true)) { return [null, ['killed', '']]; }
        $path = wps_ic_plan_store::path($sha, 'css');
        if ($path === null) { return [null, ['not_landed', 'pending']]; }
        $css = @file_get_contents($path);
        if (!is_string($css) || wps_ic_plan_store::sniff($css, 'css') !== 'css') { return [null, ['bad_type', '']]; }
        $token = self::unsafe($css);
        if ($token !== '') { return [null, ['css_unsafe', $token]]; }
        if ($capped && self::$spent + strlen($css) > self::PAGE_BYTES) { return [null, ['over_cap', 'bytes']]; }
        if (self::pageCss($html)) { return [null, ['unsupported', 'csp']]; }
        if ($at === 'after_crit' && !(self::$seen === null ? self::$reached : self::$seen)) { return [null, ['unsupported', 'no_crit']]; }
        if (self::locate($html, $at) === null) { return [null, ['unsupported', $at === 'after_crit' ? 'no_crit' : 'no_head']]; }
        if (self::locate(wps_ic_plan_dispatch::finalBytes($html), $at) === null) { return [null, ['unsupported', 'final_bytes']]; }
        $url = wps_ic_plan_store::url($sha, 'css');
        if ($url === null) { return [null, ['not_landed', 'pending']]; }
        if ($capped) { self::$spent += strlen($css); }
        return [['style' => '<style data-wpc-p="' . $id . '">' . $css . '</style>', 'url' => $url], null];
    }
}

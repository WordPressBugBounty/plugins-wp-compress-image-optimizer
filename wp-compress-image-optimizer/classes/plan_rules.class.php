<?php

class wps_ic_plan_rules
{
    private $plans = [];
    private $receipts = [];
    private $items = [];
    private $boundItems = [];
    private $reached = [];
    private $base = '';
    private $baseAt = null;
    private $found = [];
    private $linked = [];

    public function __construct(array $devices)
    {
        foreach ($devices as $device) {
            $this->plans[$device] = wps_ic_atf_observation::plan($device);
            foreach (wps_ic_atf_observation::PLAN_RULES as $verb) {
                $rule = $this->plans[$device][$verb];
                if ($rule['seen']) {
                    $this->receipts[$device][$verb] = wps_ic_atf_observation::planReceipt($rule, 0,
                        $rule['seen'] && !in_array($rule['state'], ['obj', 'null'], true) ? 1 : 0);
                }
                if ($rule['state'] === 'obj' && is_array($rule['value'])) {
                    foreach (array_values($rule['value']) as $entry) {
                        $url = isset($entry['url']) && $entry['url'] !== '' ? $entry['url'] : (isset($entry['family']) ? $entry['family'] : (string) ($entry['order'][0] ?? $entry['sel'] ?? ''));
                        $this->items[$device][$verb][] = ['u' => substr((string) $url, 0, 300), 'a' => 0, 'w' => 'unreported'];
                    }
                }
            }
        }
    }

    public function devices()
    {
        return array_keys($this->plans);
    }

    public function active(array $verbs)
    {
        foreach ($this->plans as $plan) {
            foreach ($verbs as $verb) {
                if ($plan[$verb]['state'] === 'obj' && $plan[$verb]['value'] !== []) { return true; }
            }
        }
        return false;
    }

    public function receipts()
    {
        return $this->receipts;
    }

    public function applied($verb)
    {
        foreach ($this->receipts as $leg) {
            if (!empty($leg[$verb]['applied'])) { return true; }
        }
        return false;
    }

    public function targetAddress($url, $image = false)
    {
        return self::address($url, $image, $this->base);
    }

    public function setDocumentBase($html)
    {
        $this->base = '';
        $this->baseAt = null;
        if (stripos($html, '<base') === false) { return; }
        foreach (self::tags($html, 'base') as $at => $base) {
            if (!array_key_exists('href', $base['attrs'])) { continue; }
            $href = wps_rewriteLogic::stableAttributeText($base['attrs']['href'] ?? '');
            $this->base = $href === '' ? '' : (self::absolute($href) ?: 'invalid');
            $this->baseAt = $at;
            return;
        }
    }

    public function elementSource(array $element, $at, $attribute)
    {
        return $this->absoluteElementUrl(wps_rewriteLogic::stableAttributeText($element['attrs'][$attribute] ?? ''), $at);
    }

    public function absoluteElementUrl($url, $at)
    {
        return self::absolute($url, $this->baseAt !== null && $at > $this->baseAt ? $this->base : '');
    }

    public function record($verb, array $legs, $why = '', $at = null)
    {
        foreach ($legs as $device => $count) {
            $row = &$this->receipts[$device][$verb];
            if ($why === '') { $row['applied'] += $count; }
            else {
                $row['skipped'] += $count;
                if ($row['why'] === '') { $row['why'] = $why; }
            }
            unset($row);
            if ($at !== null && isset($this->boundItems[$verb][$at][$device])) {
                foreach ($this->boundItems[$verb][$at][$device] as $index) { $this->item($verb, $device, $index, $why); }
            }
        }
    }

    /** The outcome of one plan entry, by its position in the device's verb list; '' means it acted. */
    public function item($verb, $device, $index, $why = '', array $extra = [])
    {
        if (!isset($this->items[$device][$verb][$index])) { return; }
        $row = &$this->items[$device][$verb][$index];
        if ($row['a'] === 1 && $why !== '') { unset($row); return; }
        $row['a'] = $why === '' ? 1 : 0;
        $row['w'] = wps_ic_atf_observation::planReceipt([], 0, 0, $why)['why'];
        if (isset($extra['b']) && is_int($extra['b']) && $extra['b'] >= 0) { $row['b'] = $extra['b']; }
        unset($row);
    }

    /** The receipt word crit reads for an internal reason. */
    public static function itemWord($why, $acted)
    {
        if ($acted) { return 'acted'; }
        $words = ['excluded' => 'user_exclude', 'setting_off' => 'user_exclude', 'author_loading' => 'user_exclude', 'author_priority' => 'user_exclude',
            'forced_delay' => 'user_exclude', 'user_preload' => 'user_preload', 'no_copy' => 'no_copy', 'not_local' => 'no_copy', 'missing_file' => 'no_copy',
            'pending' => 'pending', 'not_in_page' => 'not_on_page', 'not_owned' => 'not_on_page', 'ambiguous' => 'not_on_page', 'owner_off' => 'owner_off', 'killed' => 'kill'];
        return $words[$why] ?? 'plan';
    }

    /** Every plan entry with whether this render acted on it: [m|d][verb] => [{u, a, w, r[, b]}]; w is crit's fixed vocabulary, r the plugin's reason. */
    public function items()
    {
        $out = [];
        foreach ($this->items as $device => $verbs) {
            foreach ($verbs as $verb => $rows) {
                foreach ($rows as $row) {
                    $out[$device === 'mobile' ? 'm' : 'd'][$verb][] = ['u' => $row['u'], 'a' => $row['a'], 'w' => self::itemWord($row['w'], $row['a'] === 1), 'r' => $row['a'] === 1 ? '' : $row['w']]
                        + (isset($row['b']) ? ['b' => $row['b']] : []);
                }
            }
        }
        return $out;
    }

    public function pending(array $verbs, $why)
    {
        foreach ($verbs as $verb) {
            foreach ($this->items as $device => $byVerb) {
                foreach ($byVerb[$verb] ?? [] as $index => $row) {
                    if ($row['w'] === 'unreported') {
                        $this->record($verb, [$device => 1], $why);
                        $this->item($verb, $device, $index, $why);
                    }
                }
            }
        }
    }

    public function unavailable(array $verbs, $why)
    {
        foreach ($this->plans as $device => $plan) {
            foreach ($verbs as $verb) {
                if ($plan[$verb]['state'] === 'obj' && $plan[$verb]['value'] !== []) {
                    $this->record($verb, [$device => count($plan[$verb]['value'])], $why);
                    foreach (array_keys($this->items[$device][$verb] ?? []) as $index) {
                        if ($this->items[$device][$verb][$index]['w'] === 'unreported') { $this->item($verb, $device, $index, $why); }
                    }
                }
            }
        }
    }

    private static function absolute($url, $base = '')
    {
        if (!is_string($url) || $url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f<>"\'\\\\#]/', $url)) { return ''; }
        if (preg_match('~^https?://~i', $url)) { return $url; }
        $scheme = function_exists('is_ssl') && is_ssl() ? 'https' : 'http';
        if (strpos($url, '//') === 0) {
            $baseScheme = $base === '' ? '' : (string) parse_url($base, PHP_URL_SCHEME);
            return ($baseScheme ?: $scheme) . ':' . $url;
        }
        if (preg_match('~^[^/?]*:~', $url)) { return ''; }
        if ($base === '') {
            $base = class_exists('wps_ic_url_key') ? wps_ic_url_key::requestUrl() : '';
            if ($base === '' || $base[0] === '/') { $base = home_url($base ?: '/'); }
            elseif (strpos($base, '://') === false) { $base = $scheme . '://' . $base; }
        }
        $parts = parse_url($base);
        if (empty($parts['host']) || empty($parts['scheme']) || isset($parts['user']) || isset($parts['pass'])) { return ''; }
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if ($url[0] === '/') { return $origin . $url; }
        $path = $parts['path'] ?? '/';
        return $origin . ($url[0] === '?' ? $path : substr($path, 0, strrpos($path, '/') + 1) . $url);
    }

    private static function authority(array $parts)
    {
        return preg_replace('/^www\./', '', strtolower($parts['host'])) . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    private static function deliveryHosts($zones)
    {
        if ($zones) {
            $hosts = [get_option('ic_cdn_zone_name', ''), get_option('ic_custom_cname', '')];
            if (class_exists('wps_rewriteLogic')) {
                $hosts = array_merge($hosts, wps_rewriteLogic::plain_image_hosts(), [wps_rewriteLogic::$zoneName]);
            }
            $cf = get_option(defined('WPS_IC_CF') ? WPS_IC_CF : 'wps-ic-cf');
            if (!empty($cf['settings']['cdn']) && function_exists('wpc_cf_cname_verified_ok') && wpc_cf_cname_verified_ok()) {
                $hosts[] = get_option(defined('WPS_IC_CF_CNAME') ? WPS_IC_CF_CNAME : 'wps-ic-cf-cname', '');
            }
        } else {
            $hosts = [home_url(), site_url(), function_exists('wp_upload_dir') ? (wp_upload_dir(null, false)['baseurl'] ?? '') : ''];
        }
        $out = [];
        foreach ($hosts as $host) {
            if (!is_string($host) || $host === '') { continue; }
            $parts = parse_url(strpos($host, '://') === false ? 'https://' . $host : $host);
            if (isset($parts['host'])) { $out[self::authority($parts)] = true; }
        }
        return $out;
    }

    public static function address($url, $image = false, $base = '')
    {
        $url = self::absolute($url, $base);
        $parts = $url === '' ? false : parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || !preg_match('/^(?:[a-z0-9.-]+|\[[0-9a-f:]+\])$/iD', $parts['host'])) { return null; }
        $host = self::authority($parts);
        $zones = self::deliveryHosts(true);
        if (isset($zones[$host]) && preg_match('~^https?://[^/?]+(?:/[^?]*/u:|/u:|/m:0/a:)(https?://.+)$~iD', $url, $wrapped)) {
            if ($image && !wps_ic_atf_observation::planUrl($url, $why, false)) { return null; }
            return self::address($wrapped[1], $image);
        }
        $own = self::deliveryHosts(false);
        if ($image && ((!isset($own[$host]) && !isset($zones[$host])) || !wps_ic_atf_observation::planUrl($url, $why, false))) { return null; }
        if (isset($zones[$host]) && !isset($own[$host])) {
            $origin = parse_url(home_url());
            if (!empty($origin['host'])) { $host = self::authority($origin); }
        }
        $path = $parts['path'] ?? '/';
        if ($image && class_exists('wps_ic_image_preload_set')) { $path = wps_ic_image_preload_set::canonicalUploadsPath($path); }
        $normalized = [];
        $segments = explode('/', $path);
        foreach ($segments as $i => $segment) {
            $dots = str_ireplace('%2e', '.', $segment);
            if ($dots === '..') {
                if (count($normalized) > 1) { array_pop($normalized); }
            } elseif ($dots !== '.') {
                $normalized[] = $segment;
            }
            if (($dots === '.' || $dots === '..') && $i === count($segments) - 1) { $normalized[] = ''; }
        }
        $path = '//' . $host . (implode('/', $normalized) ?: '/');
        $query = strpos($url, '?');
        return ['path' => $path, 'exact' => $path . ($query === false ? '' : substr($url, $query))];
    }

    public static function tags($html, $name)
    {
        $pattern = '~<!--.*?(?:-->|$)|<(script|style|title|textarea|iframe|xmp|noembed|noframes|plaintext)(?=[\s/>])'
            . wps_rewriteLogic::TAG_TAIL . '.*?(?:</\1\s*>|$)|<(/?)([a-z][\w:-]*)(?=[\s/>])' . wps_rewriteLogic::TAG_TAIL . '~is';
        $cursor = 0;
        $head = false;
        $inert = [];
        $tags = [];
        while ($found = preg_match($pattern, $html, $hit, PREG_OFFSET_CAPTURE, $cursor)) {
            [$tag, $at] = $hit[0];
            $cursor = $at + strlen($tag);
            $raw = strtolower($hit[1][0] ?? '');
            $kind = strtolower($hit[3][0] ?? '');
            $close = ($hit[2][0] ?? '') === '/';
            if (in_array($kind, ['template', 'noscript', 'svg', 'math'], true)) {
                if (!$close && (!in_array($kind, ['svg', 'math'], true) || substr($tag, -2) !== '/>')) { $inert[] = $kind; }
                elseif (end($inert) === $kind) { array_pop($inert); }
                continue;
            }
            if ($inert !== []) { continue; }
            if ($kind === 'head') { $head = !$close; }
            if ($kind === 'body') { $head = false; }
            if ($raw === 'plaintext') { break; }
            if ($close || ($raw !== $name && $kind !== $name)) { continue; }
            if ($raw !== '' && !preg_match('~</' . $name . '\s*>$~i', $tag)) { continue; }
            $open = $raw !== '' && preg_match('~^' . wps_rewriteLogic::openTag($name) . '~i', $tag, $m) ? $m[0] : $tag;
            $attrs = [];
            foreach (wps_rewriteLogic::tagAttributes($open) as $attr) {
                $attrName = strtolower($attr['name']);
                if (!array_key_exists($attrName, $attrs)) { $attrs[$attrName] = $attr['raw']; }
            }
            $tags[$at] = ['tag' => $tag, 'open' => $open, 'attrs' => $attrs, 'head' => $head];
        }
        return $found === false ? [] : $tags;
    }

    private function index(array $elements, $attribute, $image)
    {
        $out = ['path' => [], 'exact' => [], 'all' => []];
        foreach ($elements as $at => $element) {
            $out['all'][$at] = $element['tag'];
            $urls = $element['urls'] ?? [$this->elementSource($element, $at, $attribute)];
            foreach ($urls as $url) {
                $address = $this->targetAddress($url, $image);
                if ($address === null) { continue; }
                foreach ($address as $mode => $key) { $out[$mode][$key][$at] = $element['tag']; }
            }
        }
        return $out;
    }

    private function matched(array $entry, array $index, $image = false)
    {
        $mode = $entry['match'] ?? 'exact';
        if (($entry['url'] ?? '') === '') {
            return array_filter($index['all'], function ($tag) use ($entry) {
                return wps_ic_lazy_verdict::planSelectorMatches($tag, $entry['sel']);
            });
        }
        $address = $this->targetAddress($entry['url'], $image);
        if ($mode === 'prefix') {
            $matches = [];
            $stem = rtrim((string) ($address['path'] ?? ''), '/') . '/';
            foreach ($stem === '/' ? [] : $index['path'] as $path => $found) {
                if (strpos($path, $stem) === 0) { $matches += $found; }
            }
            return $matches;
        }
        $matches = $index[$mode][$address[$mode] ?? ''] ?? [];
        if (!empty($entry['sel'])) {
            $matches = array_filter($matches, function ($tag) use ($entry) {
                return wps_ic_lazy_verdict::planSelectorMatches($tag, $entry['sel']);
            });
        }
        return $matches;
    }

    private function locate(array $entry, array $index, $image = false)
    {
        $matches = $this->matched($entry, $index, $image);
        $mode = $entry['match'] ?? 'exact';
        if ($matches === []) { return [$mode === 'prefix' || ($entry['url'] ?? '') === '' ? [] : null, 'not_in_page']; }
        if ($mode === 'prefix') { return [array_keys($matches), '']; }
        if (count($matches) === 1) { return ($entry['url'] ?? '') === '' ? [array_keys($matches), ''] : [key($matches), '']; }
        return [null, 'ambiguous'];
    }

    public function reached($verb)
    {
        return isset($this->reached[$verb]);
    }

    public function targets($verb, array $elements, $attribute, $many = false)
    {
        $this->reached[$verb] = true;
        $image = in_array($verb, ['lazy', 'img_after_lcp'], true);
        $index = $this->index($elements, $attribute, $image);
        $bound = [];
        foreach ($this->plans as $device => $plan) {
            foreach (array_values($plan[$verb]['value'] ?? []) as $entryIndex => $entry) {
                if ($many) {
                    $ats = array_keys($this->matched($entry, $index, $image));
                    $why = $ats === [] ? 'not_in_page' : '';
                } else {
                    [$at, $why] = $this->locate($entry, $index, $image);
                    $ats = is_array($at) ? $at : ($at === null ? [] : [$at]);
                }
                if ($ats === []) {
                    if (!isset($this->found[$verb][$device][$entryIndex])) {
                        $this->record($verb, [$device => 1], $why);
                        $this->item($verb, $device, $entryIndex, $why);
                    }
                    continue;
                }
                $this->linked[$verb][$device][$entryIndex] = true;
                foreach ($ats as $at) {
                    $bound[$at][$device] = ($bound[$at][$device] ?? 0) + 1;
                    $this->boundItems[$verb][$at][$device][] = $entryIndex;
                }
            }
        }
        foreach ($bound as $at => $legs) {
            if (count($legs) !== count($this->plans)) {
                $this->record($verb, $legs, 'device_scope', $at);
                unset($bound[$at]);
            }
        }
        return $bound;
    }

    private function matchEntries($verb, $url)
    {
        $address = $this->targetAddress($url);
        $out = [];
        foreach ($address === null ? [] : $this->plans as $device => $plan) {
            foreach (array_values($plan[$verb]['value'] ?? []) as $index => $entry) {
                $own = $this->targetAddress($entry['url']);
                $mode = $entry['match'] ?? 'exact';
                if ($own !== null && $own[$mode] === $address[$mode]) { $out[$device][] = $index; }
            }
        }
        return $out;
    }

    private function claim($verb, array $matched, $why)
    {
        foreach ($matched as $device => $indexes) {
            foreach ($indexes as $index) {
                $current = $this->found[$verb][$device][$index] ?? null;
                if ($current === null || ($why === '' && $current !== '') || $current === 'not_in_page') { $this->found[$verb][$device][$index] = $why; }
            }
        }
    }

    private function settle($verb)
    {
        foreach ($this->found[$verb] ?? [] as $device => $entries) {
            foreach ($entries as $index => $why) {
                if (empty($this->linked[$verb][$device][$index])) { $this->record($verb, [$device => 1], $why); }
                if ($why === '' || empty($this->linked[$verb][$device][$index])) { $this->item($verb, $device, $index, $why); }
            }
        }
        $this->found[$verb] = [];
    }

    private function mapFontPreloads($html, callable $map)
    {
        if (stripos($html, 'data-wpc-fpb') === false) { return $html; }
        $out = preg_replace_callback('~<script\b[^>]*\bdata-wpc-fpb\b[^>]*>.*?</script\s*>~is', function ($script) use ($map) {
            return wps_cdn_rewrite::font_preload_script_map($script[0], $map);
        }, $html);
        return is_string($out) ? $out : $html;
    }

    private function ownTarget($url, $at)
    {
        $absolute = $this->absoluteElementUrl($url, $at);
        $zones = self::deliveryHosts(true);
        $unwrapped = false;
        for ($hop = 0; $hop < 3 && $absolute !== ''; $hop++) {
            $parts = parse_url($absolute);
            if (!is_array($parts) || empty($parts['host'])) { return ['', 'invalid']; }
            if (!isset($zones[self::authority($parts)]) || !preg_match('~^https?://[^/?]+(?:/[^?]*/u:|/u:|/m:0/a:)(https?://.+)$~iD', $absolute, $wrapped)) { break; }
            $absolute = $wrapped[1];
            $unwrapped = true;
        }
        $parts = $absolute === '' ? false : parse_url($absolute);
        if (!is_array($parts) || empty($parts['host'])) { return ['', 'invalid']; }
        $host = self::authority($parts);
        $own = self::deliveryHosts(false);
        if (!isset($zones[$host]) && !isset($own[$host])) { return ['', 'not_local']; }
        if (!preg_match('~\.(?:css|woff2?|ttf|otf|eot)$~iD', (string) ($parts['path'] ?? ''))) { return ['', 'unsupported']; }
        if (isset($own[$host]) && !$unwrapped) { return ['', '']; }
        $home = parse_url(home_url());
        if (empty($home['host'])) { return ['', 'invalid']; }
        $target = ($home['scheme'] ?? 'https') . '://' . $home['host'] . (isset($home['port']) ? ':' . $home['port'] : '')
            . ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        return wps_ic_atf_observation::planFileExists($target, $file) ? [$target, '', $file] : ['', 'no_copy'];
    }

    private function ownEntries(array $link, $at)
    {
        $index = $this->index([$at => $link], 'href', false);
        $out = [];
        foreach ($this->plans as $device => $plan) {
            foreach (array_values($plan['own_host']['value'] ?? []) as $entryIndex => $entry) {
                if ($this->matched($entry, $index) !== []) { $out[$device][] = $entryIndex; }
            }
        }
        return count($out) === count($this->plans) ? $out : [];
    }

    /** The site-host copy own_host serves in place of this link: null when own_host does not move the link, else ['url' => the copy's address, 'file' => its path on disk], both '' while no copy is on disk. */
    public function ownCopy(array $link, $at)
    {
        if ($this->ownEntries($link, $at) === []) { return null; }
        $found = $this->ownTarget($this->elementSource($link, $at, 'href'), $at);
        if ($found[0] === '') { return $found[1] === 'no_copy' ? ['url' => '', 'file' => ''] : null; }
        return ['url' => $found[0], 'file' => (string) ($found[2] ?? '')];
    }

    /** Settles the own_host entries of a link whose site-host copy was printed inline in its place. */
    public function ownInlined(array $link, $at)
    {
        $this->claim('own_host', $this->ownEntries($link, $at), '');
    }

    public function ownHost($html)
    {
        if (!$this->active(['own_host'])) { return $html; }
        $this->setDocumentBase($html);
        $apply = function ($url, $at) {
            $matched = $this->matchEntries('own_host', $this->absoluteElementUrl($url, $at));
            if ($matched === []) { return null; }
            if (count($matched) !== count($this->plans)) { $this->claim('own_host', $matched, 'device_scope'); return null; }
            [$target, $why] = $this->ownTarget($url, $at);
            $this->claim('own_host', $matched, $why);
            return $target === '' ? null : $target;
        };
        $html = $this->mapFontPreloads($html, function ($url) use ($apply) { return $apply($url, 0); });
        $edits = [];
        if (preg_match_all('~<style\b[^>]*>(.*?)</style\s*>~is', $html, $blocks, PREG_OFFSET_CAPTURE)) {
            foreach ($blocks[1] as [$css, $start]) {
                if (!preg_match_all('~url\(\s*(["\']?)([^"\')\s]+)\1\s*\)~i', $css, $urls, PREG_OFFSET_CAPTURE)) { continue; }
                foreach ($urls[2] as [$url, $offset]) {
                    $target = $apply($url, $start + $offset);
                    if ($target !== null) { $edits[$start + $offset] = [strlen($url), $target]; }
                }
            }
        }
        $links = [];
        foreach (self::tags($html, 'link') as $at => $link) {
            if (array_intersect(preg_split('/\s+/', strtolower(trim((string) ($link['attrs']['rel'] ?? '')))), ['stylesheet', 'preload'])) { $links[$at] = $link; }
        }
        foreach ($this->targets('own_host', $links, 'href', true) as $at => $legs) {
            [$target, $why] = $this->ownTarget($this->elementSource($links[$at], $at, 'href'), $at);
            foreach (wps_rewriteLogic::tagAttributes($links[$at]['open']) as $attribute) {
                if (strtolower($attribute['name']) === 'href' && $why === '' && $target !== '') {
                    $edits[$at] = [strlen($links[$at]['tag']), substr_replace($links[$at]['open'], str_replace('&', '&amp;', $target), $attribute['value_at'], strlen($attribute['raw']))];
                }
                if (strtolower($attribute['name']) === 'href') { break; }
            }
            $this->record('own_host', $legs, $why, $at);
        }
        $this->settle('own_host');
        return self::edit($html, $edits);
    }

    /** Binds each font_after_lcp entry to the candidate faces ([at => ['family' => lowercase, 'keys' => font and sheet paths]]); an entry that binds none gets $missing($entry) as its reason. Returns [at => [device => count]] for the faces every served device names. */
    public function fontTargets(array $faces, callable $missing)
    {
        $bound = [];
        foreach ($this->plans as $device => $plan) {
            foreach (array_values($plan['font_after_lcp']['value'] ?? []) as $entryIndex => $entry) {
                $key = isset($entry['url']) ? wps_cdn_rewrite::font_preload_key($entry['url']) : '';
                $hit = [];
                foreach ($faces as $at => $face) {
                    if (isset($entry['family']) ? $face['family'] === strtolower($entry['family']) : ($key !== '' && in_array($key, $face['keys'], true))) { $hit[] = $at; }
                }
                if ($hit === []) {
                    $why = $missing($entry);
                    $this->record('font_after_lcp', [$device => 1], $why);
                    $this->item('font_after_lcp', $device, $entryIndex, $why);
                }
                foreach ($hit as $at) {
                    $bound[$at][$device] = ($bound[$at][$device] ?? 0) + 1;
                    $this->boundItems['font_after_lcp'][$at][$device][] = $entryIndex;
                }
            }
        }
        foreach ($bound as $at => $legs) {
            if (count($legs) !== count($this->plans)) {
                $this->record('font_after_lcp', $legs, 'device_scope', $at);
                unset($bound[$at]);
            }
        }
        return $bound;
    }

    /** Adds the bytes of a held font file to every entry bound to the face at $at. */
    public function fontBytes($at, $bytes)
    {
        foreach ($this->boundItems['font_after_lcp'][$at] ?? [] as $device => $indexes) {
            foreach ($indexes as $index) {
                if (isset($this->items[$device]['font_after_lcp'][$index]) && $this->items[$device]['font_after_lcp'][$index]['a'] === 1) {
                    $this->items[$device]['font_after_lcp'][$index]['b'] = ($this->items[$device]['font_after_lcp'][$index]['b'] ?? 0) + max(0, (int) $bytes);
                }
            }
        }
    }

    public static function edit($html, array $edits)
    {
        if ($edits === []) { return $html; }
        ksort($edits);
        $out = '';
        $from = 0;
        foreach ($edits as $at => [$length, $replacement]) {
            $out .= substr($html, $from, $at - $from) . $replacement;
            $from = $at + $length;
        }
        return $out . substr($html, $from);
    }

    public function hints($html, wps_ic_image_preload_set $preloads)
    {
        if (!$this->active(['drop_preload', 'reorder'])) { return $html; }
        $this->setDocumentBase($html);
        $userNames = $this->active(['drop_preload']) ? self::userPreloadNames() : [];
        if ($this->active(['drop_preload'])) {
            $html = $this->mapFontPreloads($html, function ($url) use ($userNames) {
                $matched = $this->matchEntries('drop_preload', $url);
                if ($matched === []) { return null; }
                $why = count($matched) !== count($this->plans) ? 'device_scope' : '';
                foreach ($why === '' ? $userNames : [] as $name) {
                    if (strpos($url, $name) !== false) { $why = 'user_preload'; break; }
                }
                $this->claim('drop_preload', $matched, $why);
                return $why === '' ? false : null;
            });
        }
        $links = self::tags($html, 'link');
        $preloadLinks = [];
        foreach ($links as $at => $link) {
            $rel = strtolower(trim((string) ($link['attrs']['rel'] ?? '')));
            if (!in_array($rel, ['preload', 'modulepreload', 'prefetch'], true)) {
                unset($links[$at]);
            } elseif ($link['head'] && $rel !== 'prefetch') {
                $preloadLinks[$at] = $link;
            }
        }
        $edits = [];
        foreach ($this->active(['drop_preload']) ? $this->targets('drop_preload', $links, 'href') : [] as $at => $legs) {
            $href = html_entity_decode((string) ($links[$at]['attrs']['href'] ?? ''), ENT_QUOTES);
            foreach ($userNames as $name) {
                if (strpos($href, $name) !== false) {
                    $this->record('drop_preload', $legs, 'user_preload', $at);
                    continue 2;
                }
            }
            if ($preloads->planProtectsLink($links[$at]['attrs'])) {
                $this->record('drop_preload', $legs, 'lcp', $at);
                continue;
            }
            $edits[$at] = [strlen($links[$at]['tag']), ''];
            unset($preloadLinks[$at]);
            $this->record('drop_preload', $legs, '', $at);
        }
        $this->settle('drop_preload');
        if ($this->active(['reorder'])) { $edits += $this->reorder($preloadLinks); }
        return self::edit($html, $edits);
    }

    private static function userPreloadNames()
    {
        $names = [];
        foreach (['wps_ic_preloads', 'wps_ic_preloadsMobile'] as $option) {
            $lists = function_exists('get_option') ? get_option($option) : [];
            foreach (['lcp', 'custom'] as $list) {
                foreach (is_array($lists) && is_array($lists[$list] ?? null) ? $lists[$list] : [] as $name) {
                    if (is_string($name) && $name !== '') { $names[$name] = true; }
                }
            }
        }
        return array_keys($names);
    }

    private function reorder(array $links)
    {
        $index = $this->index($links, 'href', false);
        $orders = $counts = $placed = [];
        foreach ($this->plans as $device => $plan) {
            $orders[$device] = [];
            $counts[$device] = 0;
            foreach (array_values($plan['reorder']['value'] ?? []) as $entryIndex => $entry) {
                $order = [];
                foreach ($entry['order'] as $url) {
                    [$at, $why] = $this->locate(['url' => $url], $index);
                    if ($why === 'ambiguous') {
                        $this->record('reorder', [$device => 1], $why);
                        $this->item('reorder', $device, $entryIndex, $why);
                        continue 2;
                    }
                    if ($at === null) { $this->record('reorder', [$device => 1], $why); $this->item('reorder', $device, $entryIndex, $why); }
                    else { $order[$at] = true; }
                }
                $orders[$device] += $order;
                if ($order !== []) { $counts[$device]++; $placed[$device][] = $entryIndex; }
            }
        }
        $first = reset($orders);
        foreach ($orders as $order) {
            if (array_keys($order) !== array_keys($first)) {
                $this->record('reorder', array_filter($counts), 'device_scope');
                $this->placedItems($placed, 'device_scope');
                return [];
            }
        }
        $order = array_keys($first + array_fill_keys(array_keys($links), true));
        $edits = [];
        foreach (array_keys($links) as $i => $at) {
            $from = $order[$i];
            if ($at === $from) { continue; }
            if ($this->baseAt !== null && ($at < $this->baseAt) !== ($from < $this->baseAt)
                && $this->elementSource($links[$from], $at, 'href') !== $this->elementSource($links[$from], $from, 'href')) {
                $this->record('reorder', array_filter($counts), 'unsupported');
                $this->placedItems($placed, 'unsupported');
                return [];
            }
            $edits[$at] = [strlen($links[$at]['tag']), $links[$from]['tag']];
        }
        $this->record('reorder', array_filter($counts));
        $this->placedItems($placed, '');
        return $edits;
    }

    private function placedItems(array $placed, $why)
    {
        foreach ($placed as $device => $indexes) {
            foreach ($indexes as $index) { $this->item('reorder', $device, $index, $why); }
        }
    }
}

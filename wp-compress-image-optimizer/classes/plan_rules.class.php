<?php

class wps_ic_plan_rules
{
    private $plans = [];
    private $receipts = [];
    private $base = '';
    private $baseAt = null;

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

    public function record($verb, array $legs, $why = '')
    {
        foreach ($legs as $device => $count) {
            $row = &$this->receipts[$device][$verb];
            if ($why === '') { $row['applied'] += $count; }
            else {
                $row['skipped'] += $count;
                if ($row['why'] === '') { $row['why'] = $why; }
            }
            unset($row);
        }
    }

    public function unavailable(array $verbs, $why)
    {
        foreach ($this->plans as $device => $plan) {
            foreach ($verbs as $verb) {
                if ($plan[$verb]['state'] === 'obj' && $plan[$verb]['value'] !== []) {
                    $this->record($verb, [$device => count($plan[$verb]['value'])], $why);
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
        $out = ['path' => [], 'exact' => []];
        foreach ($elements as $at => $element) {
            $urls = $element['urls'] ?? [$this->elementSource($element, $at, $attribute)];
            foreach ($urls as $url) {
                $address = $this->targetAddress($url, $image);
                if ($address === null) { continue; }
                foreach ($address as $mode => $key) { $out[$mode][$key][$at] = $element['tag']; }
            }
        }
        return $out;
    }

    private function locate(array $entry, array $index, $image = false)
    {
        $address = $this->targetAddress($entry['url'], $image);
        $mode = $entry['match'] ?? 'exact';
        $matches = $index[$mode][$address[$mode] ?? ''] ?? [];
        if (!empty($entry['sel'])) {
            $matches = array_filter($matches, function ($tag) use ($entry) {
                return wps_ic_lazy_verdict::planSelectorMatches($tag, $entry['sel']);
            });
        }
        if (count($matches) === 1) { return [key($matches), '']; }
        return [null, $matches === [] ? 'not_in_page' : 'ambiguous'];
    }

    public function targets($verb, array $elements, $attribute)
    {
        $image = $verb === 'lazy';
        $index = $this->index($elements, $attribute, $image);
        $bound = [];
        foreach ($this->plans as $device => $plan) {
            foreach ($plan[$verb]['value'] ?? [] as $entry) {
                [$at, $why] = $this->locate($entry, $index, $image);
                if ($at === null) { $this->record($verb, [$device => 1], $why); }
                else { $bound[$at][$device] = ($bound[$at][$device] ?? 0) + 1; }
            }
        }
        foreach ($bound as $at => $legs) {
            if (count($legs) !== count($this->plans)) {
                $this->record($verb, $legs, 'device_scope');
                unset($bound[$at]);
            }
        }
        return $bound;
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
        $userNames = $this->active(['drop_preload']) ? self::userPreloadNames() : [];
        foreach ($this->active(['drop_preload']) ? $this->targets('drop_preload', $links, 'href') : [] as $at => $legs) {
            $href = html_entity_decode((string) ($links[$at]['attrs']['href'] ?? ''), ENT_QUOTES);
            foreach ($userNames as $name) {
                if (strpos($href, $name) !== false) {
                    $this->record('drop_preload', $legs, 'user_preload');
                    continue 2;
                }
            }
            if ($preloads->planProtectsLink($links[$at]['attrs'])) {
                $this->record('drop_preload', $legs, 'lcp');
                continue;
            }
            $edits[$at] = [strlen($links[$at]['tag']), ''];
            unset($preloadLinks[$at]);
            $this->record('drop_preload', $legs);
        }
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
        $orders = $counts = [];
        foreach ($this->plans as $device => $plan) {
            $orders[$device] = [];
            $counts[$device] = 0;
            foreach ($plan['reorder']['value'] ?? [] as $entry) {
                $order = [];
                foreach ($entry['order'] as $url) {
                    [$at, $why] = $this->locate(['url' => $url], $index);
                    if ($why === 'ambiguous') {
                        $this->record('reorder', [$device => 1], $why);
                        continue 2;
                    }
                    if ($at === null) { $this->record('reorder', [$device => 1], $why); }
                    else { $order[$at] = true; }
                }
                $orders[$device] += $order;
                if ($order !== []) { $counts[$device]++; }
            }
        }
        $first = reset($orders);
        foreach ($orders as $order) {
            if (array_keys($order) !== array_keys($first)) {
                $this->record('reorder', array_filter($counts), 'device_scope');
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
                return [];
            }
            $edits[$at] = [strlen($links[$at]['tag']), $links[$from]['tag']];
        }
        $this->record('reorder', array_filter($counts));
        return $edits;
    }
}

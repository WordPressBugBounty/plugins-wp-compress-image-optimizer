<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan_rules.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
class wps_ic_plan_rules
{
    const STUB_RESERVED = ['break', 'case', 'catch', 'class', 'const', 'continue', 'debugger', 'default', 'delete', 'do', 'else', 'enum', 'export', 'extends', 'false',
        'finally', 'for', 'function', 'if', 'import', 'in', 'instanceof', 'new', 'null', 'return', 'super', 'switch', 'this', 'throw', 'true', 'try', 'typeof',
        'var', 'void', 'while', 'with', 'yield', 'let', 'static', 'implements', 'interface', 'package', 'private', 'protected', 'public', 'await', 'async', 'of'];
    const STUB_HOST = ['window', 'self', 'top', 'parent', 'frames', 'document', 'location', 'history', 'navigator', 'name', 'status', 'opener', 'closed', 'length', 'screen',
        'performance', 'localStorage', 'sessionStorage', 'indexedDB', 'caches', 'crypto', 'console', 'event', 'origin', 'customElements', 'globalThis', 'undefined', 'NaN', 'Infinity',
        'fetch', 'XMLHttpRequest', 'Promise', 'Object', 'Array', 'Function', 'String', 'Number', 'Boolean', 'Symbol', 'Map', 'Set', 'JSON', 'Math', 'Date', 'RegExp', 'Error',
        'jQuery', 'jquery', 'Zepto', 'wp', 'Backbone', 'elementor', 'elementorFrontend', 'wpcDelayV3Cfg', 'wpcPinVisible'];

    private $plans = [];
    private $receipts = [];
    private $items = [];
    private $boundItems = [];
    private $reached = [];
    private $base = '';
    private $baseAt = null;
    private $found = [];
    private $linked = [];
    private $imageSwaps = [];
    private $ownKilledPlans = [];
    private $ownKilledReceipts = [];

    public function __construct(array $devices)
    {
        foreach ($devices as $device) {
            $this->plans[$device] = wps_ic_atf_observation::plan($device);
            $own = $this->plans[$device]['own_host'];
            if ($own['state'] === 'obj' && $own['why'] === 'killed') {
                $this->ownKilledPlans[$device] = $own;
                $this->plans[$device]['own_host'] = ['state' => 'absent', 'seen' => $own['seen'], 'why' => 'killed', 'value' => null];
            }
            foreach (wps_ic_atf_observation::PLAN_RULES as $verb) {
                $rule = $this->plans[$device][$verb];
                if ($rule['seen']) {
                    $this->receipts[$device][$verb] = wps_ic_atf_observation::planReceipt($rule, 0,
                        $rule['seen'] && !in_array($rule['state'], ['obj', 'null'], true) ? 1 : 0);
                }
                if ($rule['state'] === 'obj' && is_array($rule['value'])) {
                    foreach (array_values($rule['value']) as $entry) {
                        $url = isset($entry['url']) && $entry['url'] !== '' ? $entry['url'] : (isset($entry['family']) ? $entry['family'] : (string) ($entry['order'][0] ?? $entry['sel'] ?? ''));
                        $row = ['u' => substr((string) $url, 0, 300), 'a' => 0, 'w' => 'unreported'];
                        if (isset($entry['id']) && is_string($entry['id']) && $entry['id'] !== '') {
                            $row['id'] = $entry['id'];
                        }
                        $this->items[$device][$verb][] = $row;
                    }
                }
            }
        }
    }

    public function hasServedImages()
    {
        foreach ($this->plans as $plan) {
            foreach (['img_swap', 'hero_phone'] as $verb) {
                foreach ((array) $plan[$verb]['value'] as $entry) {
                    if (isset($entry['served'])) { return true; }
                }
            }
        }
        return false;
    }

    private static function servedSet($value, $from, $to, &$count)
    {
        $edits = [];
        $cursor = 0;
        foreach (wpc_srcset_parse($value) as $candidate) {
            $at = strpos($value, $candidate[0], $cursor);
            if ($at === false) { continue; }
            $cursor = $at + strlen($candidate[0]);
            if ($candidate[0] === $from) { $edits[$at] = [strlen($from), $to]; $count++; }
        }
        return self::edit($value, $edits);
    }

    private static function servedStyle($value, $from, $to, &$count)
    {
        $before = $count;
        $out = preg_replace_callback('~url\(\s*(["\']?)(.*?)\1\s*\)~is', function ($m) use ($from, $to, &$count) {
            if (trim($m[2]) !== $from) { return $m[0]; }
            $count++;
            return str_replace($from, $to, $m[0]);
        }, $value);
        if (!is_string($out)) { $count = $before; return $value; }
        return $out;
    }

    private static function servedHeader($value, $from, $to, &$count, $as = '')
    {
        if ($as !== '') {
            $parts = preg_split('/,(?=\s*<)/', $value);
            foreach ($parts as $i => $part) {
                if (preg_match('/;\s*as\s*=\s*"?' . $as . '"?\s*(?:;|$)/i', $part)) { $parts[$i] = self::servedHeader($part, $from, $to, $count); }
            }
            return implode(',', $parts);
        }
        $value = str_replace('<' . $from . '>', '<' . $to . '>', $value, $hits);
        $count += $hits;
        $before = $count;
        $out = preg_replace_callback('/\bimagesrcset\s*=\s*"([^"]*+)"/i', function ($m) use ($from, $to, &$count) {
            return str_replace($m[1], self::servedSet($m[1], $from, $to, $count), $m[0]);
        }, $value);
        if (!is_string($out)) { $count = $before; return $value; }
        return $out;
    }

    public static $scans = 0;

    private static function servedMarkup($html, $from, $to, array &$counts, $sizer = null, $scope = '', array $ids = [])
    {
        $scan = self::swapScan($html);
        if ($scan === null) {
            $counts['unsized'] = ($counts['unsized'] ?? 0) + 1;
            return $html;
        }
        $edits = self::swapJob($scan, $from, $to, $scope, $ids, $sizer, $counts);
        return self::edit($scan['html'], $edits);
    }

    private static function swapHay($text)
    {
        return strpos($text, '\\u') !== false ? null : str_replace('\\/', '/', $text) . "\0" . str_replace('\\/', '/', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function swapScan($html)
    {
        self::$scans++;
        $html = (string) $html;
        $toks = [];
        $idx = [];
        $pics = [];
        $cursor = 0;
        $picture = null;
        $pattern = '~<!--|<([a-z][\w:-]*)\b' . wps_rewriteLogic::TAG_TAIL . '~is';
        while (true) {
            $found = preg_match($pattern, $html, $hit, PREG_OFFSET_CAPTURE, $cursor);
            if ($found === false) { return null; }
            if ($found === 0) { break; }
            $tag = $hit[0][0];
            $at = $hit[0][1];
            $cursor = $at + strlen($tag);
            if ($tag === '<!--') {
                $end = strpos($html, '-->', $cursor);
                $cursor = $end === false ? strlen($html) : $end + 3;
                continue;
            }
            $kind = strtolower($hit[1][0]);
            if (in_array($kind, ['script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes', 'plaintext'], true)) {
                $closed = 0;
                if ($kind !== 'plaintext') {
                    $closed = preg_match('~</' . $kind . '(?=[\s/>])[^>]*>~i', $html, $close, PREG_OFFSET_CAPTURE, $cursor);
                    if ($closed === false) { return null; }
                }
                $cursor = $closed ? $close[0][1] + strlen($close[0][0]) : strlen($html);
                $tag = substr($html, $at, $cursor - $at);
            }
            if ($kind === 'picture') {
                $picture = null;
                $end = stripos($html, '</picture', $cursor);
                $imgFound = $end === false ? 0 : preg_match('~<img\b' . wps_rewriteLogic::TAG_TAIL . '~is', $html, $img, PREG_OFFSET_CAPTURE, $cursor);
                if ($imgFound === false) { return null; }
                if ($imgFound === 1 && $img[0][1] < $end) {
                    $pics[] = ['end' => $end, 'at' => $img[0][1], 'tag' => $img[0][0]];
                    $picture = count($pics) - 1;
                }
            }
            $idx[$at] = count($toks);
            $toks[] = ['at' => $at, 'len' => strlen($tag), 'kind' => $kind, 't' => $tag, 'hay' => self::swapHay($tag),
                'pic' => $kind === 'source' && $picture !== null && $at < $pics[$picture]['end'] ? $picture : null];
        }
        return ['html' => $html, 'toks' => $toks, 'idx' => $idx, 'pics' => $pics, 'ov' => []];
    }

    public static function swapJob(array $scan, $from, $to, $scope, array $ids, $sizer, array &$counts, array $skip = [])
    {
        $resize = function ($tag, $candidate) use ($sizer) {
            if ($sizer === null) { return $tag; }
            $names = [];
            foreach (wps_rewriteLogic::tagAttributes($tag) as $attr) { $names[strtolower($attr['name'])] = true; }
            $backfilled = isset($names['data-wpc-bf']);
            if ((isset($names['width']) || isset($names['height'])) && !$backfilled) { return $tag; }
            $base = $backfilled ? wps_rewriteLogic::editMasked($tag, static function ($masked) {
                return preg_replace('/\s(?:width|height|data-wpc-bf)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]*)/i', '', $masked);
            }) : $tag;
            if (!is_string($base)) { return null; }
            $sized = $sizer($base, $candidate);
            if ($sized === null) { return $tag; }
            if (!preg_match('/\swidth\s*=\s*["\']?[1-9]/i', $sized) || !preg_match('/\sheight\s*=\s*["\']?[1-9]/i', $sized)) { return null; }
            return $sized;
        };
        $map = function ($m) use ($from, $to, &$counts, $resize, $scope, $ids, $skip) {
            $tag = $m[0];
            if (strpos($tag, '<!--') === 0) { return $tag; }
            if ($skip !== [] && in_array(strtolower($m[1] ?? ''), $skip, true)) { return $tag; }
            if (preg_match('~^<[a-z][\w:-]*\b' . wps_rewriteLogic::TAG_TAIL . '~is', $tag, $open) !== 1) {
                $counts['unsized'] = ($counts['unsized'] ?? 0) + 1;
                return $tag;
            }
            $open = $open[0];
            $attrs = wps_rewriteLogic::tagAttributes($open);
            $tagName = strtolower($m[1] ?? '');
            $isLink = preg_match('/^<link\b/i', $open);
            $preload = $isLink === 1 ? preg_match('/\brel\s*=\s*["\']?preload\b/i', $open) : $isLink;
            if ($preload === false) {
                $counts['unsized'] = ($counts['unsized'] ?? 0) + 1;
                return $tag;
            }
            $preload = $preload === 1;
            $linked = $scope !== '' && $tagName === 'link';
            if ($scope === '' && !self::servedOwns($tagName, $preload, $attrs)) { return $tag; }
            $held = [];
            if ($scope !== '') {
                foreach ($attrs as $attr) { $held[strtolower($attr['name'])] = html_entity_decode((string) $attr['raw'], ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
            }
            $edits = [];
            $imageEdit = false;
            $present = [];
            foreach ($attrs as $attr) {
                if ($attr['raw'] === null) { continue; }
                $name = strtolower($attr['name']);
                $present[$name] = true;
                $value = html_entity_decode($attr['raw'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $next = $value;
                $kind = $preload || $linked ? 'preload' : 'attr';
                $role = $name === 'style' ? 'style' : ($name === 'data-wpc-bg-value' ? 'bgvalue' : ($name === 'data-wpc-bg' && stripos($value, 'url(') !== false ? 'bg'
                    : (preg_match('/(?:^|-)srcset$|^imagesrcset$/', $name) ? 'set' : 'url')));
                if ($scope !== '' && !self::swapAllows($scope, $tagName, $role, $name, $held)) { continue; }
                if ($role === 'style') { $next = self::servedStyle($value, $from, $to, $counts['style']); }
                elseif ($role === 'bgvalue') {
                    if (stripos($value, $from) !== false) { $counts['unsized'] = ($counts['unsized'] ?? 0) + 1; }
                } elseif ($role === 'bg') { $next = self::servedStyle($value, $from, $to, $counts['attr']); }
                elseif ($role === 'set') {
                    $next = self::servedSet($value, $from, $to, $counts[$preload || $linked ? 'preload' : 'srcset']);
                } elseif ($value === $from) {
                    $next = $to;
                    $counts[$kind]++;
                }
                if ($next !== $value) {
                    $imageEdit = $imageEdit || $name !== 'style';
                    $replacement = htmlspecialchars($next, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if ($attr['quote'] === '') { $replacement = '"' . $replacement . '"'; }
                    $edits[$attr['value_at']] = [strlen($attr['raw']), $replacement];
                }
            }
            $body = substr($tag, strlen($open));
            $bodyWas = $body;
            if ($tagName === 'style') {
                if ($scope === '' || self::swapAllows($scope, 'style', 'body', '', $held)) { $body = self::servedStyle($body, $from, $to, $counts[isset($counts['body']) ? 'body' : 'style']); }
            } elseif ($tagName === 'script' && ($scope === '' || self::swapAllows($scope, 'script', 'body', '', $held))) {
                $before = $counts['json'];
                $next = preg_replace_callback('~"(?:[^"\\\\]++|\\\\.)*+"~s', function ($string) use ($from, $to, &$counts) {
                    if (json_decode($string[0], true) !== $from) { return $string[0]; }
                    $counts['json']++;
                    return json_encode($to, strpos($string[0], '\\/') === false ? JSON_UNESCAPED_SLASHES : 0);
                }, $body);
                if (is_string($next)) { $body = $next; } else { $counts['json'] = $before; }
            }
            $edited = self::edit($open, $edits);
            if ($imageEdit && $tagName === 'img') {
                $sized = $resize($edited, $to);
                if ($sized === null) {
                    $counts['unsized'] = ($counts['unsized'] ?? 0) + 1;
                    return $tag;
                }
                $edited = $sized;
            }
            if ($ids !== [] && ($edited !== $open || $body !== $bodyWas)) { $edited = self::markTag($edited, $ids); }
            return $edited . $body;
        };
        $edits = [];
        $done = [];
        $always = $from === '' || preg_match('/[\x00-\x1f"\\\\]/', $from) !== 0;
        foreach ($scan['toks'] as $tok) {
            $at = $tok['at'];
            $held = $scan['ov'][$at] ?? null;
            $hay = $held !== null ? $held[2] : $tok['hay'];
            if (!$always && $hay !== null && stripos($hay, $from) === false) { continue; }
            $tag = $held !== null ? $held[1] : $tok['t'];
            $next = $map([$tag, $tok['kind']]);
            if ($next === $tag) { continue; }
            if ($scope === '') { self::imageSwapWrite($counts['changed'], $tag, $next); }
            $edits[$at] = [$tok['len'], $next];
            $at2 = $tok['pic'];
            if ($tok['kind'] === 'source' && $at2 !== null && !isset($done[$at2]) && ($scope === '' || $scope === 'img' || $scope === 'url')) {
                $done[$at2] = true;
                $pic = $scan['pics'][$at2];
                $imgTag = isset($scan['ov'][$pic['at']]) ? $scan['ov'][$pic['at']][1] : $pic['tag'];
                $sized = $resize($imgTag, $to);
                if ($sized === null) { $counts['unsized'] = ($counts['unsized'] ?? 0) + 1; }
                elseif ($sized !== $imgTag && !isset($edits[$pic['at']])) { $edits[$pic['at']] = [strlen($pic['tag']), $ids === [] ? $sized : self::markTag($sized, $ids)]; }
            }
        }
        return $edits;
    }

    public static function swapCommit(array &$scan, array $edits)
    {
        foreach ($edits as $at => $edit) { $scan['ov'][$at] = [$edit[0], $edit[1], self::swapHay($edit[1])]; }
    }

    public static function swapJoin(array $scan)
    {
        $edits = [];
        foreach ($scan['ov'] as $at => $held) { $edits[$at] = [$held[0], $held[1]]; }
        return self::edit($scan['html'], $edits);
    }

    public static function imageSwapWrite(&$count, $old, $new)
    {
        if ($old !== $new) { $count = (int) $count + 1; }
    }

    public function imageSwapResult($verb, $device, $index, $why, $count, array $extra = [])
    {
        $key = $device . ':' . $verb . ':' . $index;
        if (isset($this->imageSwaps[$key])) { return; }
        $this->imageSwaps[$key] = [$verb, $device, $index, $why, (int) $count, $extra];
    }

    public function finishImageSwaps()
    {
        foreach ($this->imageSwaps as $swap) {
            list($verb, $device, $index, $why, $count, $extra) = $swap;
            $why = $count > 0 ? '' : ($why === '' ? 'unsupported' : $why);
            $this->record($verb, [$device => 1], $why);
            $this->item($verb, $device, $index, $why, $extra);
        }
        $this->imageSwaps = [];
    }

    public function servedImages($html, $sizer = null)
    {
        foreach ($this->plans as $device => $plan) {
            foreach (['img_swap', 'hero_phone'] as $verb) {
                foreach ((array) $plan[$verb]['value'] as $index => $entry) {
                    if (!isset($entry['served'])) { continue; }
                    $counts = array_fill_keys(['attr', 'srcset', 'preload', 'header', 'json', 'style'], 0);
                    $why = count($this->plans) !== 1 ? 'device_scope' : ($verb === 'hero_phone' && $device !== 'mobile' ? 'not_mobile' : '');
                    $outcome = $why === '' ? wps_ic_hero_land::planServedOutcome($verb, $entry, $device) : ['why' => $why];
                    $why = $outcome['why'] ?? '';
                    $from = $entry['served'];
                    $to = $outcome['twin'] ?? '';
                    $swapped = $html;
                    $writes = 0;
                    if ($why === '') {
                        $swapped = self::servedMarkup($html, $from, $to, $counts, $sizer);
                        if (($counts['unsized'] ?? 0) > 0) {
                            $counts = array_fill_keys(['attr', 'srcset', 'preload', 'header', 'json', 'style'], 0) + ['unsized' => $counts['unsized']];
                            $why = 'unsupported';
                        }
                        else {
                            $writes = $counts['changed'] ?? 0;
                            $html = $swapped;
                            $headerEdits = 0;
                            $headers = wpc_edit_link_headers(function ($value) use ($from, $to, &$headerEdits) {
                                return self::servedHeader($value, $from, $to, $headerEdits);
                            });
                            $counts['header'] = $headers > 0 ? $headerEdits : 0;
                            $why = $writes > 0 ? '' : (array_sum($counts) === 0 ? 'not_on_page' : 'unsupported');
                        }
                    }
                    unset($counts['changed']);
                    $this->imageSwapResult($verb, $device, $index, $why, $writes, $counts + (isset($outcome['b']) ? ['b' => $outcome['b']] : []));
                }
            }
        }
        return $html;
    }

    private static function servedOwns($tagName, $preload, array $attrs)
    {
        if (in_array($tagName, ['meta', 'a', 'area'], true) || ($tagName === 'link' && !$preload)) { return false; }
        if ($tagName === 'script') {
            foreach ($attrs as $attr) {
                if (strtolower($attr['name']) === 'type' && $attr['raw'] !== null && stripos($attr['raw'], 'ld+json') !== false) { return false; }
            }
        }
        return true;
    }

    private static function swapAllows($scope, $tag, $role, $name, array $held)
    {
        if ($scope === 'url') { return true; }
        $link = $tag === 'link';
        $as = $link ? strtolower(trim((string) ($held['as'] ?? ''))) : '';
        $rel = $link ? strtolower((string) ($held['rel'] ?? '')) : '';
        $preload = $link && preg_match('/(?:^|\s)preload(?:\s|$)/', $rel) === 1;
        switch ($scope) {
            case 'img':
                if ($role === 'bgvalue') { return true; }
                if ($role === 'set') { return (in_array($tag, ['img', 'source'], true) && $name === 'srcset') || ($preload && $as === 'image' && $name === 'imagesrcset'); }
                return $role === 'url' && (($tag === 'img' && $name === 'src') || ($preload && $as === 'image' && $name === 'href'));
            case 'media':
                return $role === 'url' && ((in_array($tag, ['video', 'audio'], true) && in_array($name, ['src', 'poster'], true)) || ($tag === 'source' && $name === 'src'));
            case 'font':
                return $role === 'body' || ($role === 'url' && $preload && $as === 'font' && $name === 'href');
            case 'css':
                return $role === 'url' && $link && $name === 'href' && (preg_match('/(?:^|\s)stylesheet(?:\s|$)/', $rel) === 1
                    || (class_exists('wps_ic_plan_verb_u7') && wps_ic_plan_verb_u7::swapComposeOn() && preg_match('/(?:^|\s)wpc-(?:mobile-|late-)?stylesheet(?:\s|$)/', $rel) === 1) || ($preload && $as === 'style'));
            case 'script':
                return $role === 'url' && (($tag === 'script' && $name === 'src')
                    || ($link && $name === 'href' && (($preload && $as === 'script')
                        || (preg_match('/(?:^|\s)modulepreload(?:\s|$)/', $rel) === 1 && ($as === '' || $as === 'script')))));
        }
        return false;
    }

    public static function swapCounts()
    {
        return array_fill_keys(['attr', 'srcset', 'preload', 'json', 'style', 'body', 'unsized'], 0);
    }

    public static function swapRun($html, $from, $to, $scope, array $ids, $sizer, &$counts)
    {
        $counts = self::swapCounts();
        return self::servedMarkup((string) $html, $from, $to, $counts, $sizer, $scope, $ids);
    }

    public static function swapHits(array $counts)
    {
        return (int) ($counts['attr'] + $counts['srcset'] + $counts['preload'] + $counts['json'] + $counts['style'] + $counts['body']);
    }

    public static function swapVisible($scope, array $counts)
    {
        switch ($scope) {
            case 'img':
            case 'media':
                return $counts['attr'] + $counts['srcset'] > 0;
            case 'css':
                return $counts['attr'] + $counts['preload'] > 0;
            case 'script':
                return $counts['attr'] > 0;
            case 'font':
                return $counts['body'] + $counts['preload'] > 0;
        }
        return self::swapHits($counts) > 0;
    }

    private static function swapHeaderScope($scope)
    {
        return $scope === 'img' ? 'image' : ($scope === 'font' ? 'font' : '');
    }

    public static function swapHeaderHits($from, $scope)
    {
        $as = self::swapHeaderScope($scope);
        $count = 0;
        if ($as === '' || !function_exists('wpc_response_header_lines')) { return 0; }
        foreach ((array) wpc_response_header_lines() as $line) {
            if (stripos((string) $line, 'link:') === 0) { self::servedHeader(trim(substr((string) $line, 5)), $from, "\0", $count, $as); }
        }
        return $count;
    }

    public static function swapHeaderEdit($from, $to, $scope)
    {
        $as = self::swapHeaderScope($scope);
        if ($as === '' || !function_exists('wpc_edit_link_headers')) { return; }
        wpc_edit_link_headers(function ($value) use ($from, $to, $as) {
            $count = 0;
            return self::servedHeader($value, $from, $to, $count, $as);
        });
    }

    public static function swapTarget($to)
    {
        $absolute = self::absolute($to);
        $parts = $absolute === '' ? false : parse_url($absolute);
        if (!is_array($parts) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) { return false; }
        $authority = self::authority($parts);
        return isset(self::deliveryHosts(false)[$authority]) || isset(self::deliveryHosts(true)[$authority]);
    }

    public static function markEdit($tag, array $ids)
    {
        $end = strrpos((string) $tag, '>');
        if ($end === false) { return null; }
        $last = null;
        foreach (wps_rewriteLogic::tagAttributes($tag) as $attr) {
            if (strcasecmp($attr['name'], 'data-wpc-p') === 0 && $attr['raw'] !== null && $attr['quote'] === '"') {
                $have = preg_split('/\s+/', trim($attr['raw']), -1, PREG_SPLIT_NO_EMPTY);
                return [$attr['value_at'], strlen($attr['raw']), implode(' ', array_values(array_unique(array_merge($have, $ids))))];
            }
            $last = $attr;
        }
        $at = $end;
        if ($end > 0 && $tag[$end - 1] === '/' && !($last !== null && $last['quote'] === '' && $last['raw'] !== null && substr($last['raw'], -1) === '/' && $last['end'] === $end)) { $at = $end - 1; }
        return [$at, 0, ' data-wpc-p="' . htmlspecialchars(implode(' ', $ids), ENT_QUOTES) . '"'];
    }

    public static function stubName($name, $max = 64)
    {
        return is_string($name) && preg_match('/^[A-Za-z_$][A-Za-z0-9_$]{0,' . ((int) $max - 1) . '}$/D', $name) === 1
            && !in_array($name, self::STUB_RESERVED, true) && !in_array($name, self::STUB_HOST, true) && !preg_match('/^on[a-z]+$/D', $name);
    }

    public static function markTag($tag, array $ids)
    {
        $edit = self::markEdit($tag, $ids);
        return $edit === null ? $tag : substr($tag, 0, $edit[0]) . $edit[2] . substr($tag, $edit[0] + $edit[1]);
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

    public function ownsVerb($verb)
    {
        foreach ($this->plans as $plan) {
            $rule = $plan[$verb] ?? null;
            if (!is_array($rule) || empty($rule['seen'])) { continue; }
            if (in_array($rule['state'], ['obj', 'null'], true) || $rule['why'] === 'killed') { return true; }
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

    public function item($verb, $device, $index, $why = '', array $extra = [])
    {
        if (!isset($this->items[$device][$verb][$index])) { return; }
        $row = &$this->items[$device][$verb][$index];
        if ($row['a'] === 1 && $why !== '') { unset($row); return; }
        $row['a'] = $why === '' ? 1 : 0;
        $row['w'] = wps_ic_atf_observation::planReceipt([], 0, 0, $why)['why'];
        if (isset($extra['b']) && is_int($extra['b']) && $extra['b'] >= 0) { $row['b'] = $extra['b']; }
        $row += array_intersect_key($extra, array_flip(['attr', 'srcset', 'preload', 'header', 'json', 'style']));
        unset($row);
    }

    public static function itemWord($why, $acted)
    {
        if ($acted) { return 'acted'; }
        $words = ['excluded' => 'user_exclude', 'setting_off' => 'user_exclude', 'author_loading' => 'user_exclude', 'author_priority' => 'user_exclude',
            'forced_delay' => 'user_exclude', 'user_preload' => 'user_preload', 'no_copy' => 'no_copy', 'not_local' => 'no_copy', 'missing_file' => 'no_copy',
            'pending' => 'pending', 'not_in_page' => 'not_on_page', 'not_owned' => 'not_on_page', 'ambiguous' => 'not_on_page', 'owner_off' => 'owner_off', 'killed' => 'kill'];
        return $words[$why] ?? 'plan';
    }

    public function items()
    {
        $out = [];
        foreach ($this->items as $device => $verbs) {
            foreach ($verbs as $verb => $rows) {
                foreach ($rows as $row) {
                    $out[$device === 'mobile' ? 'm' : 'd'][$verb][] = ['u' => $row['u'], 'a' => $row['a'], 'w' => self::itemWord($row['w'], $row['a'] === 1), 'r' => $row['a'] === 1 ? '' : $row['w']]
                        + (isset($row['id']) ? ['id' => $row['id']] : [])
                        + (isset($row['b']) ? ['b' => $row['b']] : [])
                          + array_intersect_key($row, array_flip(['attr', 'srcset', 'preload', 'header', 'json', 'style']));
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

    public static function tags($html, $name, $withClosing = false)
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
            $want = $name === '*' ? ($raw !== '' ? $raw : $kind) : $name;
            if ($want === '' || ($raw !== $want && $kind !== $want)) { continue; }
            if ($close) {
                if ($withClosing) { $tags[$at] = ['name' => $want, 'close' => true]; }
                continue;
            }
            if ($raw !== '' && !preg_match('~</' . $want . '\s*>$~i', $tag)) { continue; }
            $open = $raw !== '' && preg_match('~^' . wps_rewriteLogic::openTag($want) . '~i', $tag, $m) ? $m[0] : $tag;
            $attrs = [];
            foreach (wps_rewriteLogic::tagAttributes($open) as $attr) {
                $attrName = strtolower($attr['name']);
                if (!array_key_exists($attrName, $attrs)) { $attrs[$attrName] = $attr['raw']; }
            }
            $tags[$at] = ['tag' => $tag, 'open' => $open, 'attrs' => $attrs, 'head' => $head] + ($name === '*' ? ['name' => $want] : []);
        }
        return $found === false ? [] : $tags;
    }

    private function index(array $elements, $attribute, $image)
    {
        $out = ['path' => [], 'exact' => [], 'all' => [], 'inline' => []];
        foreach ($elements as $at => $element) {
            $out['all'][$at] = $element['tag'];
            if (isset($element['inline'])) { $out['inline'][$element['inline']][$at] = $element['tag']; }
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
        if (($entry['via'] ?? '') === 'style') { return []; }
        if (isset($entry['inline'])) { return $index['inline'][$entry['inline']] ?? []; }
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
                if (!empty($entry['invalid'])) {
                    $this->record($verb, [$device => 1], 'invalid');
                    $this->item($verb, $device, $entryIndex, 'invalid');
                    continue;
                }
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

    public function inlineStubs($at)
    {
        $stubs = [];
        foreach ($this->boundItems['after_lcp'][$at] ?? [] as $device => $indices) {
            foreach ($indices as $index) {
                foreach ($this->plans[$device]['after_lcp']['value'][$index]['stub'] ?? [] as $stub) { $stubs[$stub] = true; }
            }
        }
        return array_keys($stubs);
    }

    private function matchEntries($verb, $url, $via = '')
    {
        $address = $this->targetAddress($url);
        $out = [];
        foreach ($address === null ? [] : $this->plans as $device => $plan) {
            foreach (array_values($plan[$verb]['value'] ?? []) as $index => $entry) {
                if (($entry['via'] ?? '') !== $via) { continue; }
                $own = $this->targetAddress($entry['url']);
                $mode = $entry['match'] ?? 'exact';
                if ($via === 'style' ? $entry['url'] === $url : ($own !== null && $own[$mode] === $address[$mode])) { $out[$device][] = $index; }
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

    public static function mapFontPreloads($html, callable $map)
    {
        if (stripos($html, 'data-wpc-fpb') === false) { return $html; }
        $out = preg_replace_callback('~<script\b[^>]*\bdata-wpc-fpb\b[^>]*>.*?</script\s*>~is', function ($script) use ($map) {
            return wps_cdn_rewrite::font_preload_script_map($script[0], $map);
        }, $html);
        return is_string($out) ? $out : $html;
    }

    private function ownScriptScope(callable $apply)
    {
        $plans = $this->plans;
        foreach ($this->ownKilledPlans as $device => $rule) { $this->plans[$device]['own_host'] = $rule; }
        try { return $apply(); }
        finally { $this->plans = $plans; }
    }

    private function ownScriptClaim(array $matched, $why)
    {
        foreach ($matched as $device => $indexes) {
            if (isset($this->ownKilledPlans[$device]) && empty($this->ownKilledReceipts[$device])) {
                $this->receipts[$device]['own_host']['skipped'] = 0;
                $this->ownKilledReceipts[$device] = true;
            }
            foreach ($indexes as $index) {
                if (!isset($this->items[$device]['own_host'][$index])) {
                    $url = $this->plans[$device]['own_host']['value'][$index]['url'];
                    $this->items[$device]['own_host'][$index] = ['u' => substr($url, 0, 300), 'a' => 0, 'w' => 'unreported'];
                }
            }
        }
        $this->claim('own_host', $matched, $why);
    }

    private function ownKilled(array $matched)
    {
        if (!function_exists('wpc_plan_killed')) { return false; }
        if (wpc_plan_killed('own_host')) { return true; }
        foreach ($matched as $device => $indexes) {
            foreach ($indexes as $index) {
                $id = $this->plans[$device]['own_host']['value'][$index]['id'] ?? '';
                if ($id !== '' && wpc_plan_killed('id:' . $id)) { return true; }
            }
        }
        return false;
    }

    private static function ownSri($integrity, array $copy)
    {
        foreach (['sha512', 'sha384', 'sha256'] as $algo) {
            $seen = false;
            $match = false;
            foreach (preg_split('/\s+/', trim($integrity)) as $token) {
                if (strpos($token, $algo . '-') !== 0) { continue; }
                $seen = true;
                $want = substr(explode('?', $token, 2)[0], strlen($algo) + 1);
                $actual = $copy[3][$algo] ?? (!empty($copy[2]) ? base64_encode(hash_file($algo, $copy[2], true)) : '');
                if ($actual !== '' && hash_equals($want, $actual)) { $match = true; }
            }
            if ($seen) { return $match; }
        }
        return false;
    }

    public function ownRegistry(array $registry, $document, $encoded = false)
    {
        return $this->ownScriptScope(function () use ($registry, $document, $encoded) { return $this->ownScriptRegistry($registry, $document, $encoded); });
    }

    private function ownScriptRegistry(array $registry, $document, $encoded)
    {
        if (!$this->active(['own_host'])) { return $registry; }
        $this->setDocumentBase($document);
        $originals = self::tags($document, 'script');
        $inline = '';
        foreach ($originals as $script) { if (empty($script['attrs']['src'])) { $inline .= $script['tag']; } }
        $html = '';
        $positions = [];
        foreach ($registry as $index => $entry) {
            if (empty($entry['src']) || !is_string($entry['src'])) { continue; }
            $src = $encoded || !empty($entry['encoded']) ? base64_decode($entry['src'], true) : $entry['src'];
            if (!is_string($src) || $src === '') { continue; }
            $attrs = $entry['attributes'] ?? [];
            $absolute = $this->absoluteElementUrl($src, PHP_INT_MAX);
            foreach ($originals as $at => $script) {
                if (html_entity_decode((string) ($script['attrs']['src'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8') === $src
                    && (string) ($script['attrs']['id'] ?? '') === (string) ($attrs['id'] ?? '')) { $absolute = $this->elementSource($script, $at, 'src'); break; }
            }
            $html .= '<script src="' . htmlspecialchars($absolute, ENT_QUOTES, 'UTF-8') . '"';
            foreach ($attrs as $name => $value) {
                if (strtolower($name) === 'src' || !preg_match('/^[a-zA-Z_:][a-zA-Z0-9_:.-]*$/D', $name)) { continue; }
                $html .= ' ' . $name . '="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '"';
            }
            $html .= '></script>';
            $positions[] = [$index, $src, $absolute];
        }
        $tags = array_values(self::tags($this->ownScripts($html . $inline), 'script'));
        foreach ($positions as $position => $source) {
            [$index, $src, $absolute] = $source;
            $attrs = $tags[$position]['attrs'] ?? [];
            $target = html_entity_decode((string) ($attrs['src'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($target === '' || $target === $absolute) { continue; }
            $registry[$index]['src'] = $encoded || !empty($registry[$index]['encoded']) ? base64_encode($target) : $target;
            foreach (array_keys($registry[$index]['attributes'] ?? []) as $name) {
                $lower = strtolower($name);
                if ($lower === 'src') { $registry[$index]['attributes'][$name] = $target; }
                elseif (in_array($lower, ['integrity', 'crossorigin'], true) && !array_key_exists($lower, $attrs)) { unset($registry[$index]['attributes'][$name]); }
            }
        }
        return $registry;
    }

    public function ownScripts($html)
    {
        return $this->ownScriptScope(function () use ($html) { return $this->ownScriptTags($html); });
    }

    private function ownScriptTags($html)
    {
        if (!$this->active(['own_host'])) { return $html; }
        $this->setDocumentBase($html);
        $scripts = self::tags($html, 'script');
        $scriptSources = [];
        foreach ($scripts as $at => $script) {
            if (!empty($script['attrs']['src'])) { $scriptSources[$this->elementSource($script, $at, 'src')] = true; }
        }
        $injected = [];
        foreach ($scripts as $script) {
            if (!empty($script['attrs']['src'])) { continue; }
            $body = str_replace('\\/', '/', substr($script['tag'], strlen($script['open'])));
            $literals = [];
            preg_match_all('~(?:https?:)?//[^\s"\'<>\\\\]+~i', $body, $literals);
            foreach ($literals[0] ?? [] as $literal) {
                if (!isset($scriptSources[$literal]) && !preg_match('~\.m?js$~iD', (string) parse_url($literal, PHP_URL_PATH))) { continue; }
                foreach ($this->matchEntries('own_host', $this->absoluteElementUrl($literal, 0)) as $device => $indexes) {
                    foreach ($indexes as $index) {
                        $injected[$device][$index] = true;
                        $this->ownScriptClaim([$device => [$index]], 'unsupported');
                    }
                }
            }
            foreach ($this->plans as $device => $plan) {
                foreach ($plan['own_host']['value'] ?? [] as $index => $entry) {
                    if ((isset($scriptSources[$entry['url']]) || preg_match('~\.m?js$~iD', (string) parse_url($entry['url'], PHP_URL_PATH))) && strpos($body, $entry['url']) !== false) {
                        $injected[$device][$index] = true;
                        $this->ownScriptClaim([$device => [$index]], 'unsupported');
                    }
                }
            }
        }
        $edits = [];
        foreach ($scripts as $at => $script) {
            if (empty($script['attrs']['src'])) { continue; }
            $url = $this->elementSource($script, $at, 'src');
            $matched = $this->matchEntries('own_host', $url);
            foreach ($matched as $device => $indexes) {
                $matched[$device] = array_values(array_filter($indexes, function ($index) use ($device, $script) {
                    $entry = $this->plans[$device]['own_host']['value'][$index];
                    return empty($entry['sel']) || wps_ic_lazy_verdict::planSelectorMatches($script['open'], $entry['sel']);
                }));
                if ($matched[$device] === []) { unset($matched[$device]); }
            }
            if ($matched === []) { continue; }
            $why = count($matched) !== count($this->plans) ? 'device_scope' : '';
            foreach ($matched as $device => $indexes) {
                foreach ($indexes as $index) { if (isset($injected[$device][$index])) { $why = 'unsupported'; } }
            }
            if ($this->ownKilled($matched)) { $why = 'killed'; }
            $found = $why === '' ? $this->ownScriptTarget($url, $at) : ['', $why];
            $why = $found[1];
            $integrity = trim(html_entity_decode((string) ($script['attrs']['integrity'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($why === '' && $found[0] !== '' && $integrity !== '') {
                if (!self::ownSri($integrity, $found)) { $why = 'sri'; }
            }
            if ($why === '' && $found[0] !== '') {
                $attrs = [];
                foreach (wps_rewriteLogic::tagAttributes($script['open']) as $attribute) {
                    $name = strtolower($attribute['name']);
                    if ($name === 'src') { $attrs[$attribute['value_at']] = [strlen($attribute['raw']), htmlspecialchars($found[0], ENT_QUOTES, 'UTF-8')]; }
                    elseif ($integrity !== '' && in_array($name, ['integrity', 'crossorigin'], true)) { $attrs[$attribute['start']] = [$attribute['end'] - $attribute['start'], '']; }
                }
                $open = self::edit($script['open'], $attrs);
                $edits[$at] = [strlen($script['tag']), $open . substr($script['tag'], strlen($script['open']))];
            }
            $this->ownScriptClaim($matched, $why);
        }
        return self::edit($html, $edits);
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

    private function ownScriptTarget($url, $at)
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
        if (!isset($zones[$host]) && !isset($own[$host])) {
            if (!class_exists('wps_ic_plan_store')) { return ['', 'no_copy']; }
            $page = function_exists('wpc_crit_push_url_key') ? (string) wpc_crit_push_url_key() : '';
            $copy = wps_ic_plan_store::own($absolute, 'script', $page);
            return $copy === null ? ['', 'no_copy'] : [$copy['url'], '', $copy['file'], $copy['hashes']];
        }
        if (!preg_match('~\.(?:css|m?js|woff2?|ttf|otf|eot)$~iD', (string) ($parts['path'] ?? ''))) { return ['', 'unsupported']; }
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

    public function ownCopy(array $link, $at)
    {
        if ($this->ownEntries($link, $at) === []) { return null; }
        $found = $this->ownTarget($this->elementSource($link, $at, 'href'), $at);
        if ($found[0] === '') { return $found[1] === 'no_copy' ? ['url' => '', 'file' => ''] : null; }
        return ['url' => $found[0], 'file' => (string) ($found[2] ?? '')];
    }

    public function ownInlined(array $link, $at)
    {
        $this->claim('own_host', $this->ownEntries($link, $at), '');
    }

    public static function allowsKitSheet(array $rule, $url, $via = null)
    {
        if (($rule['state'] ?? '') !== 'obj' || ($rule['why'] ?? '') === 'killed') { return false; }
        $named = false;
        foreach ($rule['value'] ?? [] as $entry) {
            if (($entry['url'] ?? '') !== $url || ($via !== null && ($entry['via'] ?? '') !== $via)) { continue; }
            if (!empty($entry['sel']) || !empty($entry['invalid']) || ($entry['match'] ?? 'exact') !== 'exact'
                || (!empty($entry['id']) && wpc_plan_killed('id:' . $entry['id']))) { return false; }
            $named = true;
        }
        return $named;
    }

    private static function requestAuthority($home)
    {
        if ($home === '' || !function_exists('apply_filters') || apply_filters('wpc_static_serve', defined('WPC_STATIC_SERVE') && WPC_STATIC_SERVE)) { return ''; }
        $lower = static function ($value) { return strtr(trim((string) $value, " \t\n\r\f\v\0"), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'); };
        if (!isset($_SERVER['HTTP_HOST']) || $lower($_SERVER['HTTP_HOST']) !== $home) { return ''; }
        $hosts = [];
        foreach (['HTTP_X_FORWARDED_HOST', 'HTTP_X_ORIGINAL_HOST', 'HTTP_X_FORWARDED_SERVER'] as $header) {
            $hosts = array_merge($hosts, explode(',', (string) ($_SERVER[$header] ?? $home)));
        }
        if (isset($_SERVER['HTTP_FORWARDED'])) {
            $forwarded = (string) $_SERVER['HTTP_FORWARDED'];
            preg_match_all('/(?:^|[;,\s])host\s*=\s*("[^"]*"|[^;,\s]*)/i', $forwarded, $named);
            if (count($named[1]) !== substr_count(strtolower($forwarded), 'host')) { return ''; }
            foreach ($named[1] as $value) { $hosts[] = trim($value, '"'); }
        }
        foreach ($hosts as $value) {
            if ($lower($value) !== $home) { return ''; }
        }
        if (isset($_SERVER['HTTP_X_FORWARDED_PORT'])) {
            $colon = strrpos($home, ':');
            $ports = $colon === false ? ['80', '443'] : [substr($home, $colon + 1)];
            foreach (explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PORT']) as $port) {
                if (!in_array($lower($port), $ports, true)) { return ''; }
            }
        }
        return $home;
    }

    private function ownKitMap($html, array $edits)
    {
        if (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('plan_kit_store') !== 1 || !class_exists('wps_ic_plan_store')) { return $edits; }
        $authored = [];
        foreach (self::tags($html, 'link') as $at => $link) {
            $address = $this->targetAddress($this->elementSource($link, $at, 'href'));
            if ($address !== null) { $authored[$address['exact']] = true; }
        }
        $styles = '';
        foreach (self::tags($html, 'style') as $style) { $styles .= $style['tag']; }
        $loaderAt = null;
        foreach (self::tags($html, 'script') as $at => $script) {
            if (wps_rewriteLogic::stableAttributeText($script['attrs']['id'] ?? '') === 'wpc-delay-v3-loader') { $loaderAt = $at; break; }
        }
        if ($loaderAt !== null && preg_match('/["\']cssOnly["\']\s*:\s*1/', $html)) { $loaderAt = null; }
        $hosts = self::deliveryHosts(true) + self::deliveryHosts(false);
        $urls = [];
        foreach ($this->plans as $plan) {
            foreach ($plan['own_host']['value'] ?? [] as $entry) {
                $url = (string) ($entry['url'] ?? '');
                $via = $entry['via'] ?? '';
                $address = $this->targetAddress($url);
                $parts = $address === null ? [] : (array) parse_url('https:' . $address['path']);
                if (!isset($parts['host']) || ($via === '' && (isset($authored[$address['exact']]) || strpos($styles, $url) !== false))
                    || isset($hosts[self::authority($parts)]) || !preg_match('~\.css$~iD', (string) ($parts['path'] ?? ''))) { continue; }
                $every = !in_array(hash('sha256', 'kit:' . $url), wps_ic_plan_store::killed(), true);
                foreach ($this->plans as $rulePlan) { $every = $every && self::allowsKitSheet($rulePlan['own_host'], $url, $via); }
                if ($every) { $urls[$via . ' ' . $url] = [$url, $via]; }
            }
        }
        if ($urls === []) { return $edits; }
        $home = (array) parse_url(function_exists('home_url') ? (string) home_url() : '');
        $host = strtolower((string) ($home['host'] ?? ''));
        $authority = self::requestAuthority($host . (isset($home['port']) ? ':' . $home['port'] : ''));
        $canReadCsp = $authority !== '' && class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_csp_refuses_self_sheets');
        $served = function_exists('wpc_response_header_lines') ? wpc_response_header_lines() : [];
        $headers = is_array($served) && $served !== [] ? $served : null;
        $page = function_exists('wpc_crit_push_url_key') ? (string) wpc_crit_push_url_key() : '';
        $map = [];
        $refused = [];
        foreach ($urls as [$url, $via]) {
            $matched = $this->matchEntries('own_host', $url, $via);
            if ($loaderAt === null) { $this->claim('own_host', $matched, 'no_loader'); continue; }
            $isStyle = $via === 'style';
            $refused[$via] = $refused[$via] ?? (!$canReadCsp || wps_cdn_rewrite::wpc_csp_refuses_self_sheets($html, $headers, $authority, $isStyle));
            if ($refused[$via]) { $this->claim('own_host', $matched, 'csp'); continue; }
            if (!wps_ic_plan_store::kitAsk($url, $page, null, $via)) { $this->claim('own_host', $matched, 'unsupported'); continue; }
            $kit = wps_ic_plan_store::kit($url, $isStyle ? 'style' : 'css', $page);
            if ($kit === null) { $this->claim('own_host', $matched, 'pending'); continue; }
            $map += $isStyle ? $kit['maps'] : [$url => $kit['url']];
            $this->claim('own_host', $matched, '');
        }
        if ($map !== []) {
            $scheme = strtolower((string) ($home['scheme'] ?? ''));
            $origin = $scheme . '://' . (($home['port'] ?? null) === (['http' => 80, 'https' => 443][$scheme] ?? -1) ? $host : $authority);
            $edits[$loaderAt] = [0, '<script type="application/json" id="wpc-own-map">' . json_encode(['origin' => $origin] + $map) . '</script>'];
        }
        return $edits;
    }

    public function ownHost($html)
    {
        $html = $this->ownScripts($html);
        if (!$this->active(['own_host'])) {
            if ($this->ownKilledPlans !== []) {
                $this->ownScriptScope(function () use ($html) {
                    foreach (self::tags($html, 'link') as $at => $link) {
                        $rel = strtolower((string) ($link['attrs']['rel'] ?? ''));
                        if ($rel !== 'modulepreload' && !($rel === 'preload' && strtolower((string) ($link['attrs']['as'] ?? '')) === 'script')) { continue; }
                        $matched = $this->matchEntries('own_host', $this->elementSource($link, $at, 'href'));
                        $this->ownScriptClaim($matched, 'killed');
                    }
                });
                $this->settle('own_host');
            }
            return $html;
        }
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
            if (array_intersect(preg_split('/\s+/', strtolower(trim((string) ($link['attrs']['rel'] ?? '')))), ['stylesheet', 'preload', 'modulepreload', 'wpc-stylesheet', 'wpc-mobile-stylesheet', 'wpc-late-stylesheet'])) { $links[$at] = $link; }
        }
        $edits = $this->ownKitMap($html, $edits);
        foreach ($this->targets('own_host', $links, 'href', true) as $at => $legs) {
            $rel = preg_split('/\s+/', strtolower(trim((string) ($links[$at]['attrs']['rel'] ?? ''))));
            if (!in_array('stylesheet', $rel, true) && (in_array('modulepreload', $rel, true) || strtolower((string) ($links[$at]['attrs']['as'] ?? '')) === 'script')) {
                $matched = $this->boundItems['own_host'][$at] ?? [];
                $copy = $this->ownKilled($matched) ? ['', 'killed'] : $this->ownScriptTarget($this->elementSource($links[$at], $at, 'href'), $at);
                [$target, $why] = $copy;
                $integrity = trim(html_entity_decode((string) ($links[$at]['attrs']['integrity'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($why === '' && $target !== '' && $integrity !== '' && !self::ownSri($integrity, $copy)) { $why = 'sri'; }
                $tagEdits = [];
                foreach (wps_rewriteLogic::tagAttributes($links[$at]['open']) as $attribute) {
                    if ($why !== '' || $target === '') { break; }
                    $name = strtolower($attribute['name']);
                    if ($name === 'href') { $tagEdits[$attribute['value_at']] = [strlen($attribute['raw']), htmlspecialchars($target, ENT_QUOTES, 'UTF-8')]; }
                    elseif ($integrity !== '' && in_array($name, ['integrity', 'crossorigin'], true)) { $tagEdits[$attribute['start']] = [$attribute['end'] - $attribute['start'], '']; }
                }
                if ($tagEdits !== []) { $edits[$at] = [strlen($links[$at]['tag']), self::edit($links[$at]['open'], $tagEdits)]; }
                $this->record('own_host', $legs, $why, $at);
                continue;
            }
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

    public function iconSubsetTargets(callable $resolve, $refuseAll = null)
    {
        $this->reached['icon_subset'] = true;
        $bound = [];
        foreach ($this->plans as $device => $plan) {
            foreach (array_values($plan['icon_subset']['value'] ?? []) as $entryIndex => $entry) {
                if (isset($entry['id']) && function_exists('wpc_plan_killed') && wpc_plan_killed(['icon_subset', 'id:' . $entry['id']])) {
                    $this->record('icon_subset', [$device => 1], 'killed');
                    $this->item('icon_subset', $device, $entryIndex, 'killed');
                    continue;
                }
                if ($refuseAll !== null) {
                    $why = (string) $refuseAll($entry);
                    if ($why !== '') {
                        $this->record('icon_subset', [$device => 1], $why);
                        $this->item('icon_subset', $device, $entryIndex, $why);
                        continue;
                    }
                }
                list($hits, $why) = $resolve($entry);
                if ($hits === []) {
                    $this->record('icon_subset', [$device => 1], $why);
                    $this->item('icon_subset', $device, $entryIndex, $why);
                    continue;
                }
                foreach ($hits as $at) {
                    $bound[$at][$device] = ($bound[$at][$device] ?? 0) + 1;
                    $this->boundItems['icon_subset'][$at][$device][] = $entryIndex;
                }
            }
        }
        foreach ($bound as $at => $legs) {
            if (count($legs) !== count($this->plans)) {
                $this->record('icon_subset', $legs, 'device_scope', $at);
                unset($bound[$at]);
            }
        }
        return $bound;
    }

    public function iconSubsetBytes($at, $bytes)
    {
        foreach ($this->boundItems['icon_subset'][$at] ?? [] as $device => $indexes) {
            foreach ($indexes as $index) {
                if (isset($this->items[$device]['icon_subset'][$index]) && $this->items[$device]['icon_subset'][$index]['a'] === 1) {
                    $this->items[$device]['icon_subset'][$index]['b'] = ($this->items[$device]['icon_subset'][$index]['b'] ?? 0) + max(0, (int) $bytes);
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
        $links = self::hintLinks($html, ['preload', 'modulepreload', 'prefetch']);
        $preloadLinks = [];
        foreach ($links as $at => $link) {
            if ($link['head'] && strtolower(trim((string) ($link['attrs']['rel'] ?? ''))) !== 'prefetch') {
                $preloadLinks[$at] = $link;
            }
        }
        $edits = [];
        foreach ($this->active(['drop_preload']) ? $this->targets('drop_preload', $links, 'href') : [] as $at => $legs) {
            $why = self::dropGuard($links[$at]['attrs'], $preloads, $userNames);
            if ($why !== '') {
                $this->record('drop_preload', $legs, $why, $at);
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

    public static function hintLinks($html, array $rels)
    {
        $links = self::tags($html, 'link');
        foreach ($links as $at => $link) {
            if (!in_array(strtolower(trim((string) ($link['attrs']['rel'] ?? ''))), $rels, true)) { unset($links[$at]); }
        }
        return $links;
    }

    public static function dropGuard(array $attributes, wps_ic_image_preload_set $preloads, array $userNames)
    {
        $href = html_entity_decode((string) ($attributes['href'] ?? ''), ENT_QUOTES);
        foreach ($userNames as $name) {
            if (strpos($href, $name) !== false) { return 'user_preload'; }
        }
        return $preloads->planProtectsLink($attributes) ? 'lcp' : '';
    }

    private static function userPreloadPath($name, array $hosts)
    {
        if (!preg_match('~^(?:https?:)?//~i', $name)) { return $name; }
        $parts = parse_url(strpos($name, '//') === 0 ? 'https:' . $name : $name);
        if (!is_array($parts) || empty($parts['host']) || !isset($hosts[self::authority($parts)])) { return $name; }
        $path = (string) ($parts['path'] ?? '');
        return $path === '' || $path === '/' ? '' : $path;
    }

    public static function userPreloadNames()
    {
        $names = [];
        $hosts = self::deliveryHosts(false) + self::deliveryHosts(true);
        foreach (['wps_ic_preloads', 'wps_ic_preloadsMobile'] as $option) {
            $lists = function_exists('get_option') ? get_option($option) : [];
            foreach (['lcp', 'custom'] as $list) {
                $entries = is_array($lists) ? ($lists[$list] ?? []) : [];
                foreach (is_string($entries) ? [$entries] : (is_array($entries) ? $entries : []) as $name) {
                    if (is_string($name) && $name !== '') { $names[self::userPreloadPath($name, $hosts)] = true; }
                }
            }
        }
        unset($names['']);
        return array_map('strval', array_keys($names));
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

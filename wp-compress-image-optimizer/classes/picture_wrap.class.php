<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/picture_wrap.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */















class wps_ic_picture_wrap
{
    const KILL = 'off_picwrap_guard';

    const SHEET_CAP = 2097152;

    const SHEET_MAX = 60;

    const TESTS_MAX = 800;

    const STRUCTURAL = ['first-child', 'last-child', 'only-child', 'nth-child', 'nth-last-child', 'first-of-type', 'last-of-type', 'only-of-type', 'nth-of-type', 'nth-last-of-type'];

    const FUNCTIONAL = ['not', 'is', 'where', 'matches', 'any', '-webkit-any'];

    const VOID_TAGS = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'];

    
    private static $blocked = null;

    private static $blockAll = false;

    private static $readFailed = false;

    
    private static $sheetTests = [];

    
    private static $inlineKey = '';

    private static $inlineTests = [];

    
    private static $openTags = [];

    
    public static function on()
    {
        $on = !function_exists('wpc_avif_switch') || wpc_avif_switch(self::KILL);
        return function_exists('apply_filters') ? (bool) apply_filters('wpc_picwrap_guard', $on) : $on;
    }

    
    public static function scan($html)
    {
        self::$blocked = null;
        self::$blockAll = false;
        self::$openTags = [];
        if (!self::on()) {
            return;
        }
        $html = (string) $html;
        if (stripos($html, '<img') === false) {
            return;
        }
        $tests = array_merge(self::pageTests($html, []), self::elementTests());
        if ($tests) {
            self::$blocked = self::blockedTags($html, $tests);
            self::$blockAll = self::$blocked === null;
        }
    }

    
    public static function scanContent($content)
    {
        self::$blocked = null;
        self::$blockAll = false;
        self::$openTags = [];
        if (!self::on()) {
            return;
        }
        $content = (string) $content;
        if (stripos($content, '<img') === false) {
            return;
        }
        $tests = array_merge(self::pageTests($content . self::headMarkup(), self::enqueuedSheets()), self::elementTests());
        if ($tests) {
            self::$blocked = self::blockedTags($content, $tests);
            self::$blockAll = self::$blocked === null;
        }
    }

    public static function release()
    {
        self::$blocked = null;
        self::$blockAll = false;
        self::$openTags = [];
    }

    
    public static function blocks($imgTag)
    {
        return self::$blockAll || (self::$blocked !== null && isset(self::$blocked[(string) $imgTag]));
    }

    
    public static function wrapSafe($imgTag, array $chain, array $tests, $pos = null)
    {
        self::$readFailed = false;
        $img = self::tagAttrs((string) $imgTag);
        $ancestors = [];
        foreach ($chain as $openTag) {
            $ancestors[] = self::openTag((string) $openTag);
        }
        if (self::$readFailed) {
            return false;
        }
        $rooted = $ancestors && $ancestors[0][0] === 'html';
        foreach ($tests as $test) {
            if (!self::compoundMatches($test['i'], 'img', $img)) {
                continue;
            }
            if (!isset($test['h']) && !self::positionMatches($test['i'], $pos)) {
                continue;
            }
            foreach (isset($test['h']) ? $test['h'] : [] as $host) {
                if (!self::compoundMatches($host, 'img', $img)) {
                    continue 2;
                }
            }
            $memo = [];
            if (self::contextMatches($test['x'], 0, count($ancestors) - 1, $ancestors, $rooted, $memo)) {
                return false;
            }
        }
        return true;
    }

    
    private static function elementTests()
    {
        $tests = [];
        foreach (function_exists('wpc_element_list') ? wpc_element_list('no_picture_wrap_sel') : [] as $entry) {
            $compound = self::compound($entry);
            if ($compound === null || !empty($compound['u'])) {
                continue;
            }
            if ($compound['t'] === '' || $compound['t'] === 'img') {
                $tests[] = ['i' => $compound, 'x' => []];
            }
            $tests[] = ['i' => self::compound('img'), 'x' => [[$compound, '>']]];
        }
        return $tests;
    }

    
    public static function testsForCss($css)
    {
        $bare = preg_replace('~/\*.*?\*/~s', '', (string) $css);
        if (!is_string($bare)) {
            return [self::unknownTest('rules')];
        }
        $css = $bare;
        $tests = [];
        $listed = preg_match_all('~(?<![^{};])([^{};]+)\{~', $css, $found);
        if ($listed === false) {
            return [self::unknownTest('rules')];
        }
        if ($listed === 0) {
            return [];
        }
        foreach ($found[1] as $prelude) {
            $prelude = trim($prelude);
            if ($prelude === '' || $prelude[0] === '@') {
                continue;
            }
            $shaped = preg_match('#[>+~]|:(?:first|last|only|nth)-|:has\(#i', $prelude);
            if ($shaped === false) {
                $tests['unknown'] = self::unknownTest('rules');
                break;
            }
            if ($shaped === 0) {
                continue;
            }
            foreach (self::splitTop($prelude, ',') as $selector) {
                foreach (self::selectorTests($selector) as $test) {
                    $tests[md5(json_encode($test))] = $test;
                }
            }
            if (count($tests) >= self::TESTS_MAX) {
                $tests['unknown'] = self::unknownTest('rules');
                break;
            }
        }
        return array_values($tests);
    }

    
    private static function unknownTest($why)
    {
        if (function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('picwrap-unknown', [$why => 1], true);
        }
        return ['i' => ['t' => '', 'i' => '', 'c' => [], 'a' => [], 'u' => 1, 's' => 0], 'x' => []];
    }

    private static function pageTests($html, array $extraSheets)
    {
        $tests = [];
        $styled = preg_match_all('~<style\b[^>]*>(.*?)</style>~is', $html, $styles);
        if ($styled === false) {
            $tests['unknown'] = self::unknownTest('rules');
        } elseif ($styled > 0) {
            $inline = implode("\n", $styles[1]);
            $key = strlen($inline) . ':' . md5($inline);
            if (self::$inlineKey !== $key) {
                self::$inlineTests = self::testsForCss($inline);
                self::$inlineKey = $key;
            }
            foreach (self::$inlineTests as $test) {
                $tests[md5(json_encode($test))] = $test;
            }
        }
        $hrefs = $extraSheets;
        $linked = preg_match_all('~<link\b[^>]*>~i', $html, $links);
        if ($linked === false) {
            $tests['unknown'] = self::unknownTest('sheets');
        } elseif ($linked > 0) {
            self::$readFailed = false;
            foreach ($links[0] as $link) {
                foreach (self::tagAttrs($link) as $value) {
                    $sheet = preg_match('~^[^\s"\'<>]+\.css(?:[?#][^\s"\'<>]*)?$~i', trim($value));
                    if ($sheet === false) {
                        self::$readFailed = true;
                    } elseif ($sheet === 1) {
                        $hrefs[] = trim($value);
                    }
                }
            }
            if (self::$readFailed) {
                $tests['unknown'] = self::unknownTest('sheets');
            }
        }
        $seen = [];
        foreach ($hrefs as $href) {
            $file = self::sheetFile($href);
            if ($file === '' || isset($seen[$file])) {
                continue;
            }
            if (count($seen) >= self::SHEET_MAX) {
                $tests['unknown'] = self::unknownTest('sheets');
                break;
            }
            $seen[$file] = true;
            $found = self::sheetTests($file);
            if ($found === null) {
                $tests['unknown'] = self::unknownTest('sheet_size');
                continue;
            }
            foreach ($found as $test) {
                $tests[md5(json_encode($test))] = $test;
            }
        }
        return array_values($tests);
    }

    
    private static function sheetFile($href)
    {
        $file = method_exists('wps_cdn_rewrite', 'localSheetPath') ? wps_cdn_rewrite::localSheetPath($href) : '';
        if ($file !== '' || !defined('ABSPATH') || !function_exists('wpc_install_file_real') || !function_exists('site_url')) {
            return $file;
        }
        $url = parse_url(html_entity_decode((string) $href));
        $site = parse_url((string) site_url());
        $path = isset($url['path']) ? (string) $url['path'] : '';
        if (!is_array($url) || !is_array($site) || $path === '' || $path[0] !== '/' || (isset($url['host']) && (!isset($site['host']) || strcasecmp($url['host'], $site['host']) !== 0))) {
            return '';
        }
        $base = isset($site['path']) ? rtrim((string) $site['path'], '/') : '';
        if ($base !== '') {
            if (strpos($path, $base . '/') !== 0) {
                return '';
            }
            $path = substr($path, strlen($base));
        }
        $file = wpc_install_file_real(rtrim((string) ABSPATH, '/') . rawurldecode($path));

        return $file !== '' && is_readable($file) && substr(strtolower($file), -4) === '.css' ? $file : '';
    }

    private static function sheetTests($file)
    {
        if ((int) @filesize($file) > self::SHEET_CAP) {
            return null;
        }
        $key = 'ctx6|' . $file . '|' . (int) @filemtime($file);
        if (isset(self::$sheetTests[$key])) {
            return self::$sheetTests[$key];
        }
        $transient = 'wpc_picwrap_' . md5($key);
        $cached = function_exists('get_transient') ? get_transient($transient) : false;
        if (is_string($cached) && is_array($decoded = json_decode($cached, true))) {
            return self::$sheetTests[$key] = $decoded;
        }
        $css = (string) @file_get_contents($file);
        if ($css === '') {
            return [];
        }
        $tests = self::testsForCss($css);
        if (function_exists('set_transient')) {
            set_transient($transient, json_encode($tests), 3600);
        }
        return self::$sheetTests[$key] = $tests;
    }

    
    private static function headMarkup()
    {
        $out = '';
        $styles = isset($GLOBALS['wp_styles']) ? $GLOBALS['wp_styles'] : null;
        if (is_object($styles) && !empty($styles->registered)) {
            foreach (array_merge((array) $styles->done, (array) $styles->queue) as $handle) {
                $extra = isset($styles->registered[$handle]->extra) ? (array) $styles->registered[$handle]->extra : [];
                foreach (['before', 'after'] as $slot) {
                    if (!empty($extra[$slot]) && is_array($extra[$slot])) {
                        $out .= '<style>' . implode("\n", array_filter($extra[$slot], 'is_string')) . '</style>';
                    }
                }
            }
        }
        $sent = ob_get_level() > 0 ? ob_get_contents() : '';

        return $out . (is_string($sent) ? $sent : '');
    }

    private static function enqueuedSheets()
    {
        $hrefs = [];
        $styles = isset($GLOBALS['wp_styles']) ? $GLOBALS['wp_styles'] : null;
        if (!is_object($styles) || empty($styles->registered)) {
            return $hrefs;
        }
        foreach (array_merge((array) $styles->done, (array) $styles->queue) as $handle) {
            if (isset($styles->registered[$handle]->src) && is_string($styles->registered[$handle]->src)) {
                $hrefs[] = $styles->registered[$handle]->src;
            }
        }
        return $hrefs;
    }

    private static function blockedTags($html, array $tests)
    {
        $blocked = [];
        $verdict = [];
        $stack = [];
        $nodes = [];
        $needPos = false;
        foreach ($tests as $test) {
            if (!isset($test['h']) && !empty($test['i']['p'])) {
                $needPos = true;
                break;
            }
        }
        $pattern = '~<!--.*?-->|<(script|style|noscript|template|textarea)\b[^>]*>.*?</\1\s*>|<(/?)([a-zA-Z][a-zA-Z0-9:-]*)((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>~is';
        $read = preg_match_all($pattern, $html, $found, PREG_SET_ORDER);
        if ($read === false) {
            return null;
        }
        if ($read === 0) {
            return $blocked;
        }
        foreach ($found as $token) {
            if (!isset($token[3])) {
                if ($needPos && $stack && isset($token[1]) && $token[1] !== '') {
                    $stack[count($stack) - 1][3]++;
                }
                continue;
            }
            $name = strtolower($token[3]);
            if ($token[2] === '/') {
                for ($at = count($stack) - 1; $at >= 0; $at--) {
                    if ($stack[$at][0] === $name) {
                        for ($k = count($stack) - 1; $needPos && $k >= $at; $k--) {
                            self::settle($stack, $k, true, $tests, $verdict, $blocked);
                        }
                        array_splice($stack, $at);
                        break;
                    }
                }
                continue;
            }
            if ($name === 'img') {
                $tag = $token[0];
                if ($needPos && $stack) {
                    $top = count($stack) - 1;
                    $stack[$top][3]++;
                    $stack[$top][4]++;
                    $stack[$top][5][] = [$tag, $stack[$top][3], $stack[$top][4]];
                    continue;
                }
                $memo = $tag . "\0" . ($stack ? $stack[count($stack) - 1][2] : 0);
                if (!isset($verdict[$memo])) {
                    $verdict[$memo] = !self::wrapSafe($tag, array_column($stack, 1), $tests);
                }
                if ($verdict[$memo]) {
                    $blocked[$tag] = true;
                }
                continue;
            }
            $closed = in_array($name, self::VOID_TAGS, true) || substr(rtrim($token[4]), -1) === '/';
            if (!$closed && in_array($name, ['p', 'li', 'dt', 'dd', 'option'], true) && $stack && $stack[count($stack) - 1][0] === $name) {
                if ($needPos) {
                    self::settle($stack, count($stack) - 1, true, $tests, $verdict, $blocked);
                }
                array_pop($stack);
            }
            if ($needPos && $stack) {
                $stack[count($stack) - 1][3]++;
            }
            if ($closed) {
                continue;
            }
            $node = ($stack ? $stack[count($stack) - 1][2] : 0) . "\0" . $token[0];
            if (!isset($nodes[$node])) {
                $nodes[$node] = count($nodes) + 1;
            }
            $stack[] = [$name, $token[0], $nodes[$node], 0, 0, []];
        }
        for ($k = count($stack) - 1; $needPos && $k >= 0; $k--) {
            self::settle($stack, $k, false, $tests, $verdict, $blocked);
        }
        return $blocked;
    }

    
    private static function settle(array $stack, $at, $complete, array $tests, array &$verdict, array &$blocked)
    {
        $frame = $stack[$at];
        if (!$frame[5]) {
            return;
        }
        $chain = array_column(array_slice($stack, 0, $at + 1), 1);
        foreach ($frame[5] as $one) {
            $pos = ['i' => $one[1], 'n' => $complete ? $frame[3] : null, 'ti' => $one[2], 'tn' => $complete ? $frame[4] : null];
            $memo = $one[0] . "\0" . $frame[2] . "\0" . $pos['i'] . '/' . (string) $pos['n'] . '/' . $pos['ti'] . '/' . (string) $pos['tn'];
            if (!isset($verdict[$memo])) {
                $verdict[$memo] = !self::wrapSafe($one[0], $chain, $tests, $pos);
            }
            if ($verdict[$memo]) {
                $blocked[$one[0]] = true;
            }
        }
    }

    
    private static function positionMatches(array $c, $pos)
    {
        if (empty($c['p']) || !is_array($pos)) {
            return true;
        }
        foreach ($c['p'] as $one) {
            $ofType = substr($one[0], -8) === '-of-type';
            $index = $ofType ? $pos['ti'] : $pos['i'];
            $total = $ofType ? $pos['tn'] : $pos['n'];
            $fromEnd = $total === null ? null : $total - $index + 1;
            switch (preg_replace('~-(?:child|of-type)$~', '', $one[0])) {
                case 'first':
                    $match = $index === 1;
                    break;
                case 'last':
                    $match = $fromEnd === null || $fromEnd === 1;
                    break;
                case 'only':
                    $match = $index === 1 && ($total === null || $total === 1);
                    break;
                case 'nth':
                    $match = self::nthMatches($one[1], $index);
                    break;
                case 'nth-last':
                    $match = $fromEnd === null || self::nthMatches($one[1], $fromEnd);
                    break;
                default:
                    $match = true;
            }
            if (!$match) {
                return false;
            }
        }
        return true;
    }

    
    private static function nthMatches($arg, $k)
    {
        $arg = strtolower(trim((string) $arg));
        if (preg_match('~\bof\b~', $arg)) {
            return true;
        }
        $arg = str_replace([' ', "\t", "\n"], '', $arg);
        $arg = $arg === 'odd' ? '2n+1' : ($arg === 'even' ? '2n' : $arg);
        if (preg_match('~^([+-]?\d*)n([+-]\d+)?$~', $arg, $m)) {
            $a = $m[1] === '' || $m[1] === '+' ? 1 : ($m[1] === '-' ? -1 : (int) $m[1]);
            $b = isset($m[2]) ? (int) $m[2] : 0;
            if ($a === 0) {
                return $k === $b;
            }
            $d = $k - $b;
            return $d % $a === 0 && $d / $a >= 0;
        }
        if (preg_match('~^[+-]?\d+$~', $arg)) {
            return $k === (int) $arg;
        }
        return true;
    }

    
    private static function openTag($tag)
    {
        if (isset(self::$openTags[$tag])) {
            return self::$openTags[$tag];
        }
        $named = preg_match('~^<([a-zA-Z][\w:-]*)~', $tag, $name);
        $open = [$named === 1 ? strtolower($name[1]) : '', self::tagAttrs($tag)];
        if ($named === false) {
            self::$readFailed = true;
        }
        if (!self::$readFailed) {
            self::$openTags[$tag] = $open;
        }
        return $open;
    }

    
    private static function contextMatches(array $ctx, $at, $pos, array $ancestors, $rooted, array &$memo)
    {
        if ($at >= count($ctx)) {
            return true;
        }
        $key = $at . ':' . $pos;
        if (isset($memo[$key])) {
            return $memo[$key];
        }
        $step = $ctx[$at];
        $found = false;
        switch ($step[1]) {
            case '>':
                if ($pos < 0) {
                    $found = !$rooted;
                } else {
                    $found = self::compoundMatches($step[0], $ancestors[$pos][0], $ancestors[$pos][1]) && self::contextMatches($ctx, $at + 1, $pos - 1, $ancestors, $rooted, $memo);
                }
                break;
            case ' ':
                for ($k = $pos; $k >= 0 && !$found; $k--) {
                    $found = self::compoundMatches($step[0], $ancestors[$k][0], $ancestors[$k][1]) && self::contextMatches($ctx, $at + 1, $k - 1, $ancestors, $rooted, $memo);
                }
                $found = $found || !$rooted;
                break;
            case '+':
            case '~':
                $found = self::contextMatches($ctx, $at + 1, $pos, $ancestors, $rooted, $memo);
                break;
            default:
                $found = true;
        }
        return $memo[$key] = $found;
    }

    private static function compoundMatches(array $c, $name, array $attrs)
    {
        if (!empty($c['u'])) {
            return true;
        }
        foreach ($c['n'] as $types) {
            if ($types !== null && !in_array($name, $types, true)) {
                return false;
            }
        }
        foreach (isset($c['l']) ? $c['l'] : [] as $members) {
            if ($members === null) {
                continue;
            }
            $listed = false;
            foreach ($members as $member) {
                if (self::compoundMatches($member, $name, $attrs)) {
                    $listed = true;
                    break;
                }
            }
            if (!$listed) {
                return false;
            }
        }
        if ($c['t'] !== '' && $c['t'] !== '*' && $c['t'] !== $name) {
            return false;
        }
        if ($c['i'] !== '' && (!isset($attrs['id']) || $attrs['id'] !== $c['i'])) {
            return false;
        }
        if ($c['c']) {
            $have = isset($attrs['class']) ? preg_split('/\s+/', $attrs['class'], -1, PREG_SPLIT_NO_EMPTY) : [];
            foreach ($c['c'] as $class) {
                if (!in_array($class, $have, true)) {
                    return false;
                }
            }
        }
        foreach ($c['a'] as $want) {
            if (!isset($attrs[$want[0]])) {
                return false;
            }
            if ($want[1] === '') {
                continue;
            }
            $value = $attrs[$want[0]];
            $needle = $want[2];
            if ($want[3] === 'i') {
                $value = strtolower($value);
                $needle = strtolower($needle);
            }
            if (!self::attrMatches($want[1], $value, $needle)) {
                return false;
            }
        }
        return true;
    }

    private static function attrMatches($op, $value, $needle)
    {
        switch ($op) {
            case '=':
                return $value === $needle;
            case '~=':
                return in_array($needle, preg_split('/\s+/', $value, -1, PREG_SPLIT_NO_EMPTY), true);
            case '^=':
                return $needle !== '' && strncmp($value, $needle, strlen($needle)) === 0;
            case '$=':
                return $needle !== '' && substr($value, -strlen($needle)) === $needle;
            case '*=':
                return $needle !== '' && strpos($value, $needle) !== false;
            case '|=':
                return $value === $needle || strncmp($value, $needle . '-', strlen($needle) + 1) === 0;
        }
        return true;
    }

    private static function tagAttrs($tag)
    {
        $attrs = [];
        $rest = preg_replace('~^<[^\s>/]+~', '', $tag);
        $read = is_string($rest) ? preg_match_all('~\s([^\s"\'=/>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+)))?~', $rest, $found, PREG_SET_ORDER) : false;
        if ($read === false) {
            self::$readFailed = true;
        } elseif ($read > 0) {
            foreach ($found as $one) {
                $value = isset($one[4]) ? $one[4] : (isset($one[3]) && $one[3] !== '' ? $one[3] : (isset($one[2]) ? $one[2] : ''));
                $attrs[strtolower($one[1])] = html_entity_decode($value, ENT_QUOTES);
            }
        }
        return $attrs;
    }

    
    private static function selectorTests($selector, array $prefix = [], $inside = false)
    {
        $parts = self::parts($selector);
        if ($prefix) {
            if ($parts && $parts[0][0] === '') {
                $parts[0][0] = ' ';
            }
            $parts = array_merge($prefix, $parts);
        }
        $first = count($prefix);
        $last = count($parts) - 1;
        $tests = [];
        for ($at = $first; $at <= $last; $at++) {
            $part = $parts[$at];
            $compound = self::compound($part[1]);
            foreach (self::pseudoArguments($part[1], ['has']) as $argument) {
                if ($compound !== null && $compound['t'] === 'img' && preg_match('#^\s*[+~]#', $argument)) {
                    $tests[] = ['i' => $compound, 'x' => self::context($parts, $at)];
                }
                foreach (self::selectorTests($argument, array_slice($parts, 0, $at + 1)) as $test) {
                    $tests[] = $test;
                }
            }
            $next = $at < $last ? $parts[$at + 1][0] : '';
            if ($next === '+' || $next === '~') {
                $sibling = self::compound($parts[$at + 1][1]);
                if ($sibling !== null && in_array($sibling['t'], ['html', 'head', 'body'], true)) {
                    continue;
                }
            }
            $subject = $compound !== null && in_array($compound['t'], ['', '*', 'img'], true);
            if ($compound !== null && in_array($compound['t'], ['', '*', 'img'], true) && ($at === $last || $next === '+' || $next === '~')) {
                foreach (self::pseudoArguments($part[1], self::FUNCTIONAL) as $argument) {
                    foreach (self::selectorTests($argument, [], true) as $test) {
                        $test['x'] = $test['x'] ?: self::context($parts, $at);
                        $test['h'] = isset($test['h']) ? $test['h'] : [];
                        $test['h'][] = $compound;
                        $tests[] = $test;
                    }
                }
            }
            if (!$subject) {
                continue;
            }
            if ($next === '+' || $next === '~' || ($at === $last && ($part[0] === '>' || $part[0] === '+' || $part[0] === '~' || !empty($compound['s'])))) {
                $tests[] = ['i' => $compound, 'x' => self::context($parts, $at)];
            }
        }
        return $tests;
    }

    
    private static function context(array $parts, $at)
    {
        $out = [];
        for ($j = $at - 1; $j >= 0; $j--) {
            $compound = self::compound($parts[$j][1]);
            $out[] = [$compound === null ? ['t' => '', 'i' => '', 'c' => [], 'a' => [], 'u' => 1, 's' => 0] : $compound, $parts[$j + 1][0] === '' ? ' ' : $parts[$j + 1][0]];
        }
        return $out;
    }

    
    private static function parts($selector)
    {
        $out = [];
        $buf = '';
        $next = '';
        $before = '';
        $depth = 0;
        $quote = '';
        $length = strlen($selector);
        for ($i = 0; $i < $length; $i++) {
            $ch = $selector[$i];
            if ($quote !== '') {
                $buf .= $ch;
                if ($ch === $quote) {
                    $quote = '';
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                if ($buf === '') {
                    $before = $next;
                }
                $buf .= $ch;
                continue;
            }
            if ($ch === '(' || $ch === '[') {
                $depth++;
            } elseif ($ch === ')' || $ch === ']') {
                $depth--;
            }
            if ($depth === 0 && ($ch === '>' || $ch === '+' || $ch === '~' || ctype_space($ch))) {
                if ($buf !== '') {
                    $out[] = [$before, $buf];
                    $buf = '';
                    $next = ' ';
                }
                if ($ch !== ' ' && !ctype_space($ch)) {
                    $next = $ch;
                }
                continue;
            }
            if ($buf === '') {
                $before = $next;
            }
            $buf .= $ch;
        }
        if ($buf !== '') {
            $out[] = [$before, $buf];
        }
        return $out;
    }

    private static function splitTop($text, $on)
    {
        $out = [];
        $buf = '';
        $depth = 0;
        $quote = '';
        $length = strlen($text);
        for ($i = 0; $i < $length; $i++) {
            $ch = $text[$i];
            if ($quote !== '') {
                if ($ch === $quote) {
                    $quote = '';
                }
            } elseif ($ch === '"' || $ch === "'") {
                $quote = $ch;
            } elseif ($ch === '(' || $ch === '[') {
                $depth++;
            } elseif ($ch === ')' || $ch === ']') {
                $depth--;
            } elseif ($ch === $on && $depth === 0) {
                $out[] = $buf;
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        $out[] = $buf;
        return array_filter(array_map('trim', $out), 'strlen');
    }

    
    private static function pseudoArguments($compound, array $names)
    {
        $out = [];
        $offset = 0;
        $pattern = '~:(?:' . implode('|', array_map('preg_quote', $names)) . ')\(~i';
        while (preg_match($pattern, $compound, $hit, PREG_OFFSET_CAPTURE, $offset)) {
            $depth = 0;
            $start = $hit[0][1] + strlen($hit[0][0]);
            $end = $start;
            for ($i = $start, $length = strlen($compound); $i < $length; $i++) {
                if ($compound[$i] === '(') {
                    $depth++;
                } elseif ($compound[$i] === ')') {
                    if ($depth === 0) {
                        break;
                    }
                    $depth--;
                }
                $end = $i + 1;
            }
            foreach (self::splitTop(substr($compound, $start, $end - $start), ',') as $argument) {
                $out[] = $argument;
            }
            $offset = $end;
        }
        return $out;
    }

    
    private static function listInfo($list)
    {
        $types = [];
        $members = [];
        foreach (self::splitTop($list, ',') as $member) {
            $parts = self::parts($member);
            if (!$parts) {
                $types = null;
                $members = null;
                continue;
            }
            $last = $parts[count($parts) - 1][1];
            $subject = self::compound($last);
            if (count($parts) !== 1 || strpos($member, '\\') !== false) {
                $members = null;
            }
            if ($subject === null) {
                continue;
            }
            if ($types !== null) {
                if (!empty($subject['u']) || in_array($subject['t'], ['', '*'], true) || strpos($last, '\\') !== false) {
                    $types = null;
                } else {
                    $types[] = $subject['t'];
                }
            }
            if ($members !== null) {
                $members[] = $subject;
            }
        }
        return ['t' => $types, 'm' => $members];
    }

    
    private static function compound($text)
    {
        $c = ['t' => '', 'i' => '', 'c' => [], 'a' => [], 'u' => 0, 's' => 0, 'n' => [], 'l' => [], 'p' => []];
        $text = trim($text);
        if ($text === '' || $text === '&') {
            $c['u'] = 1;
            return $c;
        }
        $ident = '(?:\\\\.|[\w-]|[^\x00-\x7f])+';
        $length = strlen($text);
        $at = 0;
        if (preg_match('~^(\*|' . $ident . ')~', $text, $tag)) {
            $c['t'] = strtolower(stripslashes($tag[1]));
            $at = strlen($tag[1]);
        }
        while ($at < $length) {
            $ch = $text[$at];
            $rest = substr($text, $at + 1);
            if (($ch === '#' || $ch === '.') && preg_match('~^(' . $ident . ')~', $rest, $name)) {
                $value = stripslashes($name[1]);
                if ($ch === '#') {
                    $c['i'] = $value;
                } else {
                    $c['c'][] = $value;
                }
                $at += 1 + strlen($name[1]);
            } elseif ($ch === '[' && preg_match('#^\[\s*(' . $ident . ')\s*(?:([~|^$*]?=)\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s\]]+))\s*([iIsS])?)?\s*\]#', substr($text, $at), $attr)) {
                $value = isset($attr[5]) ? $attr[5] : (isset($attr[4]) && $attr[4] !== '' ? $attr[4] : (isset($attr[3]) ? $attr[3] : ''));
                $c['a'][] = [strtolower($attr[1]), isset($attr[2]) ? $attr[2] : '', $value, isset($attr[6]) ? strtolower($attr[6]) : ''];
                $at += strlen($attr[0]);
            } elseif ($ch === ':' && isset($text[$at + 1]) && $text[$at + 1] === ':') {
                return null;
            } elseif ($ch === ':' && preg_match('~^(' . $ident . ')~', $rest, $name)) {
                $at += 1 + strlen($name[1]);
                if (in_array(strtolower($name[1]), self::STRUCTURAL, true)) {
                    $c['s'] = 1;
                }
                $argument = '';
                if ($at < $length && $text[$at] === '(') {
                    $open = $at;
                    $depth = 0;
                    for (; $at < $length; $at++) {
                        if ($text[$at] === '(') {
                            $depth++;
                        } elseif ($text[$at] === ')' && --$depth === 0) {
                            $at++;
                            break;
                        }
                    }
                    $argument = substr($text, $open + 1, $at - $open - 2);
                    if (preg_match('~:(?:' . implode('|', self::STRUCTURAL) . ')(?![\w-])~i', substr($text, $open, $at - $open))) {
                        $c['s'] = 1;
                    }
                    if (in_array(strtolower($name[1]), ['is', 'where', 'matches', 'any', '-webkit-any'], true)) {
                        $info = self::listInfo(substr($text, $open + 1, $at - $open - 2));
                        $c['n'][] = $info['t'];
                        $c['l'][] = $info['m'];
                    }
                    if (($c['t'] === '' || $c['t'] === '*') && in_array(strtolower($name[1]), ['is', 'where', 'matches', 'any', '-webkit-any'], true) && preg_match('~[(,]\s*img(?![\w-])~i', substr($text, $open, $at - $open))) {
                        $c['t'] = 'img';
                    }
                }
                if (in_array(strtolower($name[1]), self::STRUCTURAL, true)) {
                    $c['p'][] = [strtolower($name[1]), $argument];
                }
            } else {
                $c['u'] = 1;
                break;
            }
        }
        return $c;
    }
}

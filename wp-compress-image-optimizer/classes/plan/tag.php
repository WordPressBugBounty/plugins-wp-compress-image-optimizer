<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan/tag.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.27
 */
class wps_ic_plan_tag
{
    const SPACE = "\t\n\f\r ";
    const RAW = ['style', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript', 'textarea', 'title'];
    const FOREIGN = ['svg', 'math'];
    const STOP = ['frameset', 'plaintext'];
    const DROP = ['nonce', 'data-count-lazy', 'data-wpc-held', 'data-wpc-measured-until', 'data-wpc-gen', 'data-wpc-p', 'fetchpriority', 'loading', 'decoding'];

    public static function scan($html)
    {
        $html = (string) $html;
        $len = strlen($html);
        $tags = [];
        $high = [];
        $hidden = '';
        $template = 0;
        $foreign = 0;
        $pictures = [];
        $i = 0;
        while ($hidden === '' && $i < $len && ($i = strpos($html, '<', $i)) !== false) {
            if ($i + 1 >= $len) { break; }
            $c = $html[$i + 1];
            if (self::alpha($c)) {
                $tag = self::parse($html, $i, $len);
                if ($tag === null) { break; }
                $i = $tag['end'];
                $name = $tag['name'];
                if (self::high($tag['attrs'])) { $high[$tag['at']] = $tag; }
                if ($name === 'img' || $name === 'image') {
                    if ($template > 0) { $hidden = 'template'; break; }
                    $tag['sources'] = $pictures === [] ? [] : $pictures[count($pictures) - 1];
                    $tag['hash'] = self::hash($tag['attrs'], $tag['sources']);
                    $tags[] = $tag;
                } elseif ($name === 'picture') {
                    $pictures[] = [];
                } elseif ($name === 'source') {
                    if ($pictures !== []) { $pictures[count($pictures) - 1][] = $tag['attrs']; }
                } elseif ($name === 'template') {
                    $template++;
                } elseif (in_array($name, self::FOREIGN, true)) {
                    if (!$tag['self']) { $foreign++; }
                } elseif (in_array($name, self::STOP, true)) {
                    $hidden = $name;
                } elseif ($name === 'script' || in_array($name, self::RAW, true)) {
                    if ($foreign > 0 && $tag['self']) { $hidden = 'foreign'; break; }
                    $end = $name === 'script' ? self::scriptEnd($html, $i, $len) : self::rawEnd($html, $i, $len, $name);
                    $text = substr($html, $i, $end - $i);
                    if ($name !== 'noscript' && preg_match('~<(?:img|image)(?:[\t\n\f\r />]|$)~iD', $text)) { $hidden = $name; break; }
                    if ($foreign > 0 && strpos($text, '<') !== false) { $hidden = 'foreign'; break; }
                    $i = $end;
                }
                continue;
            }
            if ($c === '/') {
                if ($i + 2 >= $len) { break; }
                if (self::alpha($html[$i + 2])) {
                    $tag = self::parse($html, $i, $len);
                    if ($tag === null) { break; }
                    $i = $tag['end'];
                    if ($tag['name'] === 'template' && $template > 0) { $template--; }
                    elseif ($tag['name'] === 'picture' && $pictures !== []) { array_pop($pictures); }
                    elseif (in_array($tag['name'], self::FOREIGN, true) && $foreign > 0) { $foreign--; }
                    continue;
                }
                if ($html[$i + 2] === '>') { $i += 3; continue; }
                $i = self::past($html, $i + 2, $len);
                continue;
            }
            if ($c === '!') {
                if (substr($html, $i, 4) === '<!--') { $i = self::commentEnd($html, $i + 4, $len); continue; }
                if (substr($html, $i, 9) === '<![CDATA[') { $hidden = 'cdata'; break; }
                $i = self::past($html, $i + 2, $len);
                continue;
            }
            if ($c === '?') { $i = self::past($html, $i + 1, $len); continue; }
            $i++;
        }
        return ['tags' => $tags, 'high' => $high, 'hidden' => $hidden];
    }

    public static function hashTag($tag, array $sources = [])
    {
        $tag = (string) $tag;
        if (strlen($tag) < 2 || $tag[0] !== '<' || !self::alpha($tag[1])) { return null; }
        $open = self::parse($tag, 0, strlen($tag));
        if ($open === null) { return null; }
        $lists = [];
        foreach ($sources as $source) {
            $source = (string) $source;
            if (strlen($source) < 2 || $source[0] !== '<' || !self::alpha($source[1])) { return null; }
            $read = self::parse($source, 0, strlen($source));
            if ($read === null) { return null; }
            $lists[] = $read['attrs'];
        }
        return self::hash($open['attrs'], $lists);
    }

    public static function hash(array $attrs, array $sources)
    {
        $canonical = self::canonical($attrs, $sources);
        return $canonical === null ? null : substr(hash('sha256', $canonical), 0, 16);
    }

    public static function canonical(array $attrs, array $sources)
    {
        $lists = [];
        foreach ($sources as $source) { $lists[] = self::pairs($source, false); }
        $doc = [self::pairs($attrs, true), $lists];
        foreach ($doc as $part) {
            if ($part === null || in_array(null, $part, true)) { return null; }
        }
        $json = json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS);
        return is_string($json) ? $json : null;
    }

    public static function first(array $attrs)
    {
        $out = [];
        foreach ($attrs as $attr) {
            if (!array_key_exists($attr[0], $out)) { $out[$attr[0]] = $attr[1]; }
        }
        return $out;
    }

    public static function high(array $attrs)
    {
        foreach ($attrs as $attr) {
            if ($attr[0] === 'fetchpriority' && $attr[1] !== null && self::lower(self::decodeNumeric($attr[1])) === 'high') { return true; }
        }
        return false;
    }

    public static function rewrite($html, array $tag, array $ops, array $ids)
    {
        $open = substr($html, $tag['at'], $tag['end'] - $tag['at']);
        $base = $tag['at'];
        $cut = [];
        foreach ($tag['attrs'] as $attr) {
            if (array_key_exists($attr[0], $ops)) { $cut[] = [$attr[2] - $base, $attr[3] - $base]; }
        }
        $nameEnd = $tag['nameEnd'] - $base;
        for ($k = count($cut) - 1; $k >= 0; $k--) {
            list($from, $to) = $cut[$k];
            while ($from > $nameEnd && strpos(self::SPACE, $open[$from - 1]) !== false) { $from--; }
            $open = substr($open, 0, $from) . substr($open, $to);
        }
        $add = '';
        foreach ($ops as $key => $value) {
            if ($value !== null) { $add .= ' ' . $key . '="' . htmlspecialchars((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"'; }
        }
        if ($ids !== []) { $add .= ' data-wpc-p="' . htmlspecialchars(implode(' ', $ids), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"'; }
        return substr($open, 0, $nameEnd) . $add . substr($open, $nameEnd);
    }

    private static function pairs(array $attrs, $keep)
    {
        $rows = [];
        foreach ($attrs as $at => $attr) {
            if (is_string($attr[0]) && in_array(self::lower($attr[0]), self::DROP, true)) { continue; }
            if (!is_string($attr[0]) || ($attr[1] !== null && !is_string($attr[1]))) { return null; }
            if (strpos($attr[0], "\0") !== false || ($attr[1] !== null && strpos($attr[1], "\0") !== false)) { return null; }
            if (preg_match('//u', $attr[0] . (string) $attr[1]) !== 1) { return null; }
            $rows[] = [strtr($attr[0], "\xEE\xEF", "\xF5\xF6"), $at, [$attr[0], $attr[1]]];
        }
        usort($rows, function ($a, $b) {
            $order = strcmp($a[0], $b[0]);
            return $order !== 0 ? $order : $a[1] - $b[1];
        });
        $out = [];
        foreach ($rows as $row) { $out[] = $row[2]; }
        return $out;
    }

    private static function parse($html, $at, $len)
    {
        $i = $at + 1;
        $close = $html[$i] === '/';
        if ($close) { $i++; }
        $n = strcspn($html, self::SPACE . '/>', $i);
        $name = self::lower(substr($html, $i, $n));
        $i += $n;
        $nameEnd = $i;
        $attrs = [];
        while (true) {
            $i += strspn($html, self::SPACE, $i);
            if ($i >= $len) { return null; }
            $c = $html[$i];
            if ($c === '>') { return self::token($name, $close, $at, $nameEnd, $attrs, false, $i + 1); }
            if ($c === '/') {
                if ($i + 1 >= $len) { return null; }
                if ($html[$i + 1] === '>') { return self::token($name, $close, $at, $nameEnd, $attrs, true, $i + 2); }
                $i++;
                continue;
            }
            $start = $i;
            $i++;
            $i += strcspn($html, self::SPACE . '/>=', $i);
            $attrName = self::lower(substr($html, $start, $i - $start));
            $nameStop = $i;
            $i += strspn($html, self::SPACE, $i);
            if ($i >= $len) { return null; }
            if ($html[$i] !== '=') {
                $attrs[] = [$attrName, null, $start, $nameStop];
                continue;
            }
            $i++;
            $i += strspn($html, self::SPACE, $i);
            if ($i >= $len) { return null; }
            $q = $html[$i];
            if ($q === '"' || $q === "'") {
                $e = strpos($html, $q, $i + 1);
                if ($e === false) { return null; }
                $attrs[] = [$attrName, (string) substr($html, $i + 1, $e - $i - 1), $start, $e + 1];
                $i = $e + 1;
                continue;
            }
            if ($q === '>') {
                $attrs[] = [$attrName, '', $start, $i];
                return self::token($name, $close, $at, $nameEnd, $attrs, false, $i + 1);
            }
            $n = strcspn($html, self::SPACE . '>', $i);
            if ($i + $n >= $len) { return null; }
            $attrs[] = [$attrName, substr($html, $i, $n), $start, $i + $n];
            $i += $n;
        }
    }

    private static function token($name, $close, $at, $nameEnd, array $attrs, $self, $end)
    {
        return ['name' => $name, 'close' => $close, 'at' => $at, 'nameEnd' => $nameEnd, 'attrs' => $attrs, 'self' => $self, 'end' => $end];
    }

    private static function rawEnd($html, $from, $len, $name)
    {
        $i = $from;
        while (($i = stripos($html, '</' . $name, $i)) !== false) {
            if (self::closes($html, $i, $len, $name)) { return $i; }
            $i++;
        }
        return $len;
    }

    private static function scriptEnd($html, $from, $len)
    {
        $state = 'data';
        $i = $from;
        while ($i < $len) {
            if ($state === 'data') {
                $i = strpos($html, '<', $i);
                if ($i === false) { return $len; }
                if (self::closes($html, $i, $len, 'script')) { return $i; }
                if (substr($html, $i, 4) === '<!--') { $state = 'escdd'; $i += 4; continue; }
                $i++;
                continue;
            }
            if ($state === 'esc' || $state === 'dbl') {
                $i += strcspn($html, '-<', $i);
                if ($i >= $len) { return $len; }
            }
            $c = $html[$i];
            $escaped = in_array($state, ['esc', 'escd', 'escdd'], true);
            if ($c === '<') {
                if ($escaped) {
                    if (self::closes($html, $i, $len, 'script')) { return $i; }
                    $word = self::word($html, $i + 1, $len);
                    if ($word !== null && $word[0] === 'script') { $state = 'dbl'; $i = $word[1] + 1; continue; }
                    $state = 'esc';
                    $i++;
                    continue;
                }
                if ($i + 1 < $len && $html[$i + 1] === '/') {
                    $word = self::word($html, $i + 2, $len);
                    if ($word !== null && $word[0] === 'script') { $state = 'esc'; $i = $word[1] + 1; continue; }
                    $state = 'dbl';
                    $i += 2;
                    continue;
                }
                $state = 'dbl';
                $i++;
                continue;
            }
            if ($c === '-') {
                $state = in_array($state, ['esc', 'dbl'], true) ? $state . 'd' : ($escaped ? 'escdd' : 'dbldd');
                $i++;
                continue;
            }
            if ($c === '>' && ($state === 'escdd' || $state === 'dbldd')) { $state = 'data'; $i++; continue; }
            $state = $escaped ? 'esc' : 'dbl';
            $i++;
        }
        return $len;
    }

    private static function word($html, $i, $len)
    {
        $n = strspn($html, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', $i);
        if ($n === 0 || $i + $n >= $len || strpos(self::SPACE . '/>', $html[$i + $n]) === false) { return null; }
        return [self::lower(substr($html, $i, $n)), $i + $n];
    }

    private static function closes($html, $i, $len, $name)
    {
        $n = strlen($name) + 2;
        return $i + $n < $len && strcasecmp(substr($html, $i, $n), '</' . $name) === 0 && strpos(self::SPACE . '/>', $html[$i + $n]) !== false;
    }

    private static function commentEnd($html, $from, $len)
    {
        if (substr($html, $from, 1) === '>') { return $from + 1; }
        if (substr($html, $from, 2) === '->') { return $from + 2; }
        $a = strpos($html, '-->', $from);
        $b = strpos($html, '--!>', $from);
        if ($a === false && $b === false) { return $len; }
        if ($b === false || ($a !== false && $a < $b)) { return $a + 3; }
        return $b + 4;
    }

    private static function past($html, $from, $len)
    {
        $e = strpos($html, '>', $from);
        return $e === false ? $len : $e + 1;
    }

    private static function alpha($c)
    {
        return $c !== '' && strpos('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', $c) !== false;
    }

    private static function lower($text)
    {
        return strtr($text, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
    }

    private static function decodeNumeric($raw)
    {
        $out = preg_replace_callback('/&#(?:[xX]([0-9a-fA-F]+)|([0-9]+));?/', function ($m) {
            $digits = $m[1] !== '' ? ltrim($m[1], '0') : ltrim($m[2], '0');
            if (strlen($digits) > 6) { return "\xEF\xBF\xBD"; }
            $point = $m[1] !== '' ? hexdec($m[1]) : (int) $m[2];
            return $point > 0 && $point < 0x80 ? chr($point) : "\xEF\xBF\xBD";
        }, $raw);
        return is_string($out) ? $out : $raw;
    }
}

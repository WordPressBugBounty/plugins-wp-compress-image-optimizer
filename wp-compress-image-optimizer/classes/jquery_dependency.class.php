<?php

class wps_ic_jquery_dependency
{
    const OPTION = 'wpc_async_jqdep106';
    const SWITCH_OPTION = 'wpc_async_jqdep';
    const USES = 1;
    const PLAIN = 0;
    const FAILED = -1;
    const REFUSED = -2;
    const WITHHELD = -3;
    const SETTLED_CAP = 48;
    const TRANSIENT_CAP = 48;
    const SOFT_TTL = 604800;
    const HARD_TTL = 2592000;
    const REFRESH_RETRY = 3600;
    const FAILED_TTL = 3600;
    const REFUSED_TTL = 86400;
    const WITHHOLD_WINDOW = 600;
    const HOLD_LIMIT = 2;
    const FETCH_BUDGET = 2;
    const LOCAL_BUDGET = 16;
    const BODY_CAP = 524288;
    const HELD_REASON = 'jq-verdict-withheld';

    private static $map = null;
    private static $changes = array();
    private static $fetches = 0;
    private static $reads = 0;
    private static $held = '';

    public static function reset()
    {
        self::$map = null;
        self::$changes = array();
        self::$fetches = 0;
        self::$reads = 0;
        self::$held = '';
    }

    public static function enabled()
    {
        $on = true;
        if (function_exists('get_option')) {
            $on = (string) get_option(self::SWITCH_OPTION, 'on') !== '0';
        }
        if (function_exists('apply_filters')) {
            $on = (bool) apply_filters(self::SWITCH_OPTION, $on);
        }
        return $on;
    }

    public static function code_uses_jquery($code)
    {
        return preg_match('/jQuery|\$\s*[.(]/', (string) $code) === 1;
    }

    const PARSE_GUARD = '(?:typeof\s*\(?\s*(?:window\s*\.\s*)?(?:jQuery|\$)(?![\w$.\[(])\s*\)?(?:\s*[!=]==?\s*"[a-z]*")?|(?<![\w$.])(?:window\s*\.\s*)?jQuery(?![\w$]|\s*[.(\[=])|(?<![\w$.])jqueryParams(?:\s*\.\s*length)?)';
    const PARSE_USE = '(?<![\w$.])(?:(?:window|top|self|parent|globalThis)\s*\??\.\s*)?(?:jQuery(?![\w$])|\$\s*[.(])';

    /** False when the code runs no jQuery call at parse; else ['calls' => method names it calls beside jQuery]. Strings, comments, ready callbacks and a guard that wraps the call do not count; a timer, animation-frame or idle callback does (it can fire before a deferred jQuery lands); a DOMContentLoaded, load or pageshow callback counts only with $events (jQuery delayed past DOMContentLoaded). Code that defines jQuery is not a consumer. */
    public static function parse_time_use($code, $events = false)
    {
        $code = (string) $code;
        if (!self::code_uses_jquery($code)) {
            return false;
        }
        $src = self::code_skeleton($code);
        if ($src === null) {
            return array('calls' => array());
        }
        if (preg_match('/(?<![\w$.])(?:window\s*\.\s*)?jQuery\s*=(?!=)/', $src, $defined, PREG_OFFSET_CAPTURE)) {
            $src = substr($src, 0, $defined[0][1]);
        }
        $src = $events ? $src : self::drop_event_callbacks($src);
        $src = self::drop_guarded($src);
        if (!preg_match('/' . self::PARSE_USE . '/', $src)) {
            return false;
        }
        $calls = array();
        foreach (explode(';', self::drop_ready_callbacks($src)) as $statement) {
            if (preg_match('/(?<![\w$.])(?:jQuery|\$)(?![\w$])/', $statement) && preg_match_all('/\.\s*([A-Za-z_$][\w$]{3,})\s*\(/', $statement, $found)) {
                $calls = array_merge($calls, $found[1]);
            }
        }
        return array('calls' => array_values(array_unique($calls)));
    }

    private static function code_skeleton($code)
    {
        $out = '';
        $length = strlen($code);
        $i = 0;
        while ($i < $length) {
            $c = $code[$i];
            $d = $i + 1 < $length ? $code[$i + 1] : '';
            if ($c === '/' && $d === '/') {
                $end = strpos($code, "\n", $i);
                if ($end === false) {
                    break;
                }
                $i = $end;
                continue;
            }
            if ($c === '/' && $d === '*') {
                $end = strpos($code, '*/', $i + 2);
                if ($end === false) {
                    return null;
                }
                $i = $end + 2;
                $out .= ' ';
                continue;
            }
            if ($c === '"' || $c === "'") {
                $j = $i + 1;
                while ($j < $length && $code[$j] !== $c) {
                    if ($code[$j] === "\n") {
                        return null;
                    }
                    $j += $code[$j] === '\\' ? 2 : 1;
                }
                if ($j >= $length) {
                    return null;
                }
                $literal = substr($code, $i + 1, $j - $i - 1);
                $out .= '"' . (preg_match('/^(?:DOMContentLoaded|load|pageshow)$/', $literal) ? $literal : '') . '"';
                $i = $j + 1;
                continue;
            }
            if ($c === '`') {
                $j = $i + 1;
                $inner = '';
                while ($j < $length && $code[$j] !== '`') {
                    if ($code[$j] === '\\') {
                        $j += 2;
                        continue;
                    }
                    if ($code[$j] === '$' && ($code[$j + 1] ?? '') === '{') {
                        $close = self::skip_balanced($code, $j + 1);
                        $inner .= ';' . substr($code, $j + 2, $close - $j - 3);
                        $j = $close;
                        continue;
                    }
                    $j++;
                }
                if ($j >= $length) {
                    return null;
                }
                $nested = $inner === '' ? '' : self::code_skeleton($inner);
                if ($nested === null) {
                    return null;
                }
                $out .= '""' . $nested;
                $i = $j + 1;
                continue;
            }
            if ($c === '/' && preg_match('/(?:^|[(,=:\[!&|?{};+\-*%<>~^]|\b(?:return|typeof|case|in|of|delete|void|throw|new|else|do))\s*$/', substr($out, -12))) {
                $j = $i + 1;
                $class = false;
                while ($j < $length && ($code[$j] !== '/' || $class)) {
                    if ($code[$j] === "\n") {
                        break;
                    }
                    if ($code[$j] === '\\') {
                        $j++;
                    } elseif ($code[$j] === '[') {
                        $class = true;
                    } elseif ($code[$j] === ']') {
                        $class = false;
                    }
                    $j++;
                }
                if ($j < $length && $code[$j] === '/') {
                    $j++;
                    while ($j < $length && ctype_alpha($code[$j])) {
                        $j++;
                    }
                    $out .= '/r/';
                    $i = $j;
                    continue;
                }
            }
            $out .= $c;
            $i++;
        }
        return $out;
    }

    private static function skip_balanced($s, $open)
    {
        $depth = 0;
        $length = strlen($s);
        for ($i = $open; $i < $length; $i++) {
            if ($s[$i] === '(' || $s[$i] === '{' || $s[$i] === '[') {
                $depth++;
            } elseif ($s[$i] === ')' || $s[$i] === '}' || $s[$i] === ']') {
                if (--$depth === 0) {
                    return $i + 1;
                }
            }
        }
        return $length;
    }

    private static function statement_end($s, $from)
    {
        $length = strlen($s);
        $depth = 0;
        for ($i = $from; $i < $length; $i++) {
            if ($s[$i] === '(' || $s[$i] === '{' || $s[$i] === '[') {
                $depth++;
            } elseif ($s[$i] === ')' || $s[$i] === '}' || $s[$i] === ']') {
                if (--$depth < 0) {
                    return $i;
                }
            } elseif ($s[$i] === ';' && $depth === 0) {
                return $i + 1;
            }
        }
        return $length;
    }

    private static function block_end($s, $from)
    {
        $length = strlen($s);
        $depth = 0;
        for ($i = $from; $i < $length; $i++) {
            if ($s[$i] === '(' || $s[$i] === '{' || $s[$i] === '[') {
                $depth++;
            } elseif (($s[$i] === ')' || $s[$i] === '}' || $s[$i] === ']') && --$depth < 0) {
                return $i;
            }
        }
        return $length;
    }

    private static function branch_end($s, $from)
    {
        $from += strspn($s, " \t\r\n", $from);
        return ($s[$from] ?? '') === '{' ? self::skip_balanced($s, $from) : self::statement_end($s, $from);
    }

    private static function drop_event_callbacks($s)
    {
        $head = '/(?:\.\s*addEventListener\s*\(\s*"(?:DOMContentLoaded|load|pageshow)"\s*,|\.\s*onload\s*=(?!=))/';
        $literal = '/^\s*(?:async\s+)?(?:function\b|\([^()]*\)\s*=>|[\w$]+\s*=>)/';
        $from = 0;
        for ($guard = 0; $guard < 200 && preg_match($head, $s, $m, PREG_OFFSET_CAPTURE, $from); $guard++) {
            $start = $m[0][1];
            $after = $start + strlen($m[0][0]);
            if (!preg_match($literal, substr($s, $after, 400))) {
                $from = $after;
                continue;
            }
            $paren = strpos($m[0][0], '(');
            $end = $paren === false ? self::branch_end($s, $after) : self::skip_balanced($s, $start + $paren);
            $s = substr($s, 0, $start) . ' ' . substr($s, $end);
            $from = $start;
        }
        return $s;
    }

    private static function drop_ready_callbacks($s)
    {
        $head = '/(?<![\w$.])(?:jQuery|\$)\s*\(\s*(?=(?:async\s+)?(?:function\b|\([^()]*\)\s*=>|[\w$]+\s*=>))|\.\s*ready\s*\(/';
        $literal = '/^\s*(?:async\s+)?(?:function\b|\([^()]*\)\s*=>|[\w$]+\s*=>)/';
        $from = 0;
        for ($guard = 0; $guard < 200 && preg_match($head, $s, $m, PREG_OFFSET_CAPTURE, $from); $guard++) {
            $start = $m[0][1];
            $after = $start + strlen($m[0][0]);
            if (!preg_match($literal, substr($s, $after, 400))) {
                $from = $after;
                continue;
            }
            $s = substr($s, 0, $start) . ' ' . substr($s, self::skip_balanced($s, strrpos(substr($s, 0, $after), '(')));
            $from = $start;
        }
        return $s;
    }

    private static function drop_guarded($s)
    {
        $guard = '/^[\s(!]*(?:""\s*[!=]==?\s*)?' . self::PARSE_GUARD . '/';
        $from = 0;
        for ($guardCount = 0; $guardCount < 200 && preg_match('/\bif\s*\(/', $s, $m, PREG_OFFSET_CAPTURE, $from); $guardCount++) {
            $start = $m[0][1];
            $open = $start + strlen($m[0][0]) - 1;
            $close = self::skip_balanced($s, $open);
            if (!preg_match($guard, substr($s, $open + 1, $close - $open - 2))) {
                $from = $open + 1;
                continue;
            }
            $end = self::branch_end($s, $close);
            if (preg_match('/\b(?:return|throw)\b/', substr($s, $close, $end - $close))) {
                $end = self::block_end($s, $end);
            }
            $tail = substr($s, $end, 60);
            if (preg_match('/^\s*else\b/', $tail, $else)) {
                $end = self::branch_end($s, $end + strlen($else[0]));
            }
            $s = substr($s, 0, $start) . ' ' . substr($s, $end);
            $from = $start;
        }
        $from = 0;
        for ($guardCount = 0; $guardCount < 200 && preg_match('/(?<![\w$.])!*\s*' . self::PARSE_GUARD . '\s*(?:&&|\|\||\?)/', $s, $m, PREG_OFFSET_CAPTURE, $from); $guardCount++) {
            $start = $m[0][1];
            $end = self::statement_end($s, $start + strlen($m[0][0]));
            $s = substr($s, 0, $start) . ' ' . substr($s, $end);
            $from = $start;
        }
        return $s;
    }

    public static function attributes($attrs)
    {
        $found = array();
        if (preg_match_all('/([^\s"\'=\/>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/', (string) $attrs, $all, PREG_SET_ORDER)) {
            foreach ($all as $one) {
                $name = strtolower($one[1]);
                if (isset($found[$name])) {
                    continue;
                }
                $value = '';
                foreach (array(2, 3, 4) as $slot) {
                    if (isset($one[$slot]) && $one[$slot] !== '') {
                        $value = $one[$slot];
                        break;
                    }
                }
                $found[$name] = $value;
            }
        }
        return $found;
    }

    public static function src($attrs)
    {
        $all = self::attributes($attrs);
        return isset($all['src']) ? $all['src'] : null;
    }

    public static function page_context($html)
    {
        $home = function_exists('home_url') ? parse_url((string) home_url()) : array();
        $origin = (!empty($home['scheme']) ? $home['scheme'] : 'https') . '://' . (isset($home['host']) ? $home['host'] : '')
            . (isset($home['port']) ? ':' . $home['port'] : '');
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $url = $origin . ($path === '' || $path[0] !== '/' ? '/' . $path : $path);
        $base = '';
        $head = (string) $html;
        $headEnd = stripos($head, '</head>');
        if ($headEnd !== false) {
            $head = substr($head, 0, $headEnd);
        }
        if (preg_match('/<base\b([^>]*)>/i', $head, $baseTag)) {
            $all = self::attributes($baseTag[1]);
            if (isset($all['href']) && $all['href'] !== '') {
                $base = self::absolute(html_entity_decode($all['href'], ENT_QUOTES), array('url' => $url, 'base' => ''));
            }
        }
        return array('url' => $url, 'base' => $base);
    }

    public static function classify_src($src, array $page = array())
    {
        $key = '';
        try {
            $raw = html_entity_decode(trim((string) $src), ENT_QUOTES);
            if (preg_match('#^data:#i', $raw)) {
                return self::inline_answer($raw);
            }
            if (preg_match('#^javascript:#i', $raw)) {
                return self::result('plain', '', 'javascript');
            }
            if ($raw === '') {
                return self::result('failed', '', 'empty-src');
            }
            $url = self::absolute($raw, $page);
            if ($url === '') {
                return self::result('refused', '', 'unresolvable');
            }
            $key = md5($url);
            self::load();
            $entry = self::lookup($key);
            if (!self::enabled()) {
                if ($entry !== null && $entry[0] >= 0) {
                    return self::result($entry[0] === self::USES ? 'uses' : 'plain', $key, 'cached');
                }
                return self::result('off', $key, 'off');
            }
            $stale = null;
            $pending = null;
            if ($entry !== null) {
                if ($entry[0] >= 0) {
                    if (!self::soft_expired($entry, time())) {
                        return self::result($entry[0] === self::USES ? 'uses' : 'plain', $key, 'cached');
                    }
                    $stale = $entry;
                } elseif ($entry[0] === self::FAILED) {
                    return self::result('failed', $key, 'cached');
                } elseif ($entry[0] === self::REFUSED) {
                    return self::result('refused', $key, 'cached');
                } else {
                    if ($entry[2] >= self::HOLD_LIMIT || time() - $entry[1] > self::WITHHOLD_WINDOW) {
                        self::record($key, self::FAILED);
                        return self::result('failed', $key, 'exhausted');
                    }
                    $pending = $entry;
                }
            }
            $got = self::obtain($url, $key, true);
            return self::apply($key, $got, $stale, $pending);
        } catch (\Throwable $e) {
            if ($key !== '') {
                self::record($key, self::FAILED);
            }
            return self::result('failed', $key, 'exception');
        }
    }

    public static function settle($url)
    {
        try {
            $url = (string) $url;
            if ($url === '') {
                return;
            }
            $key = md5($url);
            self::load();
            $entry = self::lookup($key);
            $stale = null;
            if ($entry !== null) {
                if ($entry[0] >= 0 && self::soft_expired($entry, time())) {
                    $stale = $entry;
                } elseif ($entry[0] !== self::WITHHELD) {
                    return;
                }
            }
            self::apply($key, self::obtain($url, null, false), $stale, null);
            self::persist();
        } catch (\Throwable $e) {
        }
    }

    public static function hold_store(array $keys)
    {
        if (!$keys || empty($GLOBALS['wpc_render_net_guard'])) {
            return false;
        }
        self::load();
        $now = time();
        foreach ($keys as $key) {
            $entry = self::lookup((string) $key);
            if ($entry === null || $entry[0] !== self::WITHHELD || $entry[2] >= self::HOLD_LIMIT || $now - $entry[1] > self::WITHHOLD_WINDOW) {
                return false;
            }
        }
        foreach ($keys as $key) {
            $entry = self::lookup((string) $key);
            self::put((string) $key, array(self::WITHHELD, $entry[1], $entry[2] + 1));
        }
        self::$held = self::HELD_REASON;
        return true;
    }

    public static function store_held()
    {
        return self::$held;
    }

    public static function persist()
    {
        if (!self::$changes) {
            return;
        }
        $changes = self::$changes;
        self::$changes = array();
        if (!function_exists('update_option') || !function_exists('get_option')) {
            return;
        }
        try {
            $raw = get_option(self::OPTION);
            $raw = is_array($raw) ? $raw : array();
            $merged = self::normalize($raw, time());
            foreach ($changes as $key => $entry) {
                $merged[$key] = $entry;
            }
            $merged = self::evict($merged);
            self::$map = $merged;
            if ($merged !== $raw) {
                update_option(self::OPTION, $merged, false);
            }
        } catch (\Throwable $e) {
        }
    }

    public static function unsafe_host($host)
    {
        $host = rtrim(trim(strtolower(trim((string) $host)), '[]'), '.');
        if ($host === '' || $host === 'localhost' || substr($host, -10) === '.localhost') {
            return true;
        }
        if (strpos($host, ':') !== false) {
            $bin = @inet_pton($host);
            return $bin === false || strlen($bin) !== 16 || self::unsafe_v6($bin);
        }
        $long = self::ipv4_long($host);
        return $long !== null && self::unsafe_v4($long);
    }

    private static function unsafe_url($url)
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme']) || !in_array(strtolower($parts['scheme']), array('http', 'https'), true)) {
            return true;
        }
        $home = function_exists('home_url') ? strtolower((string) parse_url((string) home_url(), PHP_URL_HOST)) : '';
        if ($home !== '' && strtolower($parts['host']) === $home) {
            return false;
        }
        return self::unsafe_host($parts['host']);
    }

    private static function ipv4_long($host)
    {
        if (!preg_match('/^(?:0x[0-9a-f]*|\d+)(?:\.(?:0x[0-9a-f]*|\d+)){0,3}$/i', $host)) {
            return null;
        }
        $numbers = array();
        foreach (explode('.', $host) as $part) {
            if (stripos($part, '0x') === 0) {
                $digits = substr($part, 2);
                if ($digits !== '' && !ctype_xdigit($digits)) {
                    return null;
                }
                $numbers[] = $digits === '' ? 0 : hexdec($digits);
            } elseif (strlen($part) > 1 && $part[0] === '0') {
                if (!preg_match('/^[0-7]+$/', $part)) {
                    return null;
                }
                $numbers[] = octdec($part);
            } else {
                $numbers[] = (int) $part;
            }
        }
        $count = count($numbers);
        $long = 0;
        for ($i = 0; $i < $count - 1; $i++) {
            if ($numbers[$i] > 255) {
                return null;
            }
            $long |= $numbers[$i] << (24 - 8 * $i);
        }
        $last = $numbers[$count - 1];
        if ($last > (1 << (8 * (5 - $count))) - 1) {
            return null;
        }
        return $long | $last;
    }

    private static function unsafe_v4($long)
    {
        return ($long >> 24) === 0
            || ($long >> 24) === 10
            || ($long & 0xFFC00000) === 0x64400000
            || ($long >> 24) === 127
            || ($long >> 16) === 0xA9FE
            || ($long & 0xFFF00000) === 0xAC100000
            || ($long >> 16) === 0xC0A8
            || ($long >> 8) === 0xC00000
            || ($long & 0xFFFE0000) === 0xC6120000
            || $long >= 0xE0000000;
    }

    private static function unsafe_v6($bin)
    {
        $tail = function ($offset) use ($bin) {
            return (ord($bin[$offset]) << 24) | (ord($bin[$offset + 1]) << 16) | (ord($bin[$offset + 2]) << 8) | ord($bin[$offset + 3]);
        };
        $first = ord($bin[0]);
        $second = ord($bin[1]);
        if (substr($bin, 0, 12) === str_repeat("\0", 12)) {
            return true;
        }
        if (substr($bin, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
            return self::unsafe_v4($tail(12));
        }
        if (substr($bin, 0, 12) === "\x00\x64\xff\x9b" . str_repeat("\0", 8)) {
            return self::unsafe_v4($tail(12));
        }
        if ($first === 0x20 && $second === 0x02) {
            return self::unsafe_v4($tail(2));
        }
        return $first === 0xFF
            || ($first & 0xFE) === 0xFC
            || ($first === 0xFE && ($second & 0xC0) >= 0x80);
    }

    private static function absolute($raw, array $page)
    {
        $raw = (string) preg_replace('/#.*$/s', '', trim((string) $raw));
        if ($raw === '') {
            return '';
        }
        $home = function_exists('home_url') ? parse_url((string) home_url()) : array();
        $scheme = !empty($home['scheme']) ? $home['scheme'] : 'https';
        $origin = $scheme . '://' . (isset($home['host']) ? $home['host'] : '') . (isset($home['port']) ? ':' . $home['port'] : '');
        if (strpos($raw, '//') === 0) {
            $url = $scheme . ':' . $raw;
        } elseif (preg_match('#^[a-z][a-z0-9+.-]*:#i', $raw)) {
            $url = preg_match('#^https?://[^/]#i', $raw) ? $raw : '';
        } elseif ($raw[0] === '/') {
            $url = $origin . $raw;
        } else {
            $base = !empty($page['base']) ? (string) $page['base'] : (!empty($page['url']) ? (string) $page['url'] : $origin . '/');
            $url = self::join($base, $raw);
        }
        $parts = $url === '' ? false : parse_url($url);
        return is_array($parts) && !empty($parts['host']) && isset($parts['scheme'])
            && in_array(strtolower($parts['scheme']), array('http', 'https'), true) ? $url : '';
    }

    private static function join($base, $relative)
    {
        $parts = parse_url($base);
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }
        $origin = (isset($parts['scheme']) ? $parts['scheme'] : 'https') . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $path = isset($parts['path']) ? $parts['path'] : '/';
        if ($relative[0] === '?') {
            return $origin . $path . $relative;
        }
        $merged = substr($path, 0, (int) strrpos($path, '/') + 1) . $relative;
        $cut = strcspn($merged, '?');
        $query = substr($merged, $cut);
        $segments = array();
        foreach (explode('/', substr($merged, 0, $cut)) as $segment) {
            if ($segment === '..') {
                if (count($segments) > 1) {
                    array_pop($segments);
                }
            } elseif ($segment !== '.') {
                $segments[] = $segment;
            }
        }
        return $origin . implode('/', $segments) . $query;
    }

    private static function inline_answer($raw)
    {
        $comma = strpos($raw, ',');
        if ($comma === false) {
            return self::result('failed', '', 'data-malformed');
        }
        $payload = substr($raw, $comma + 1);
        $body = stripos(substr($raw, 0, $comma), ';base64') !== false ? base64_decode($payload, true) : rawurldecode($payload);
        if (!is_string($body)) {
            return self::result('failed', '', 'data-malformed');
        }
        return self::result(self::code_uses_jquery($body) ? 'uses' : 'plain', '', 'data');
    }

    private static function local_file($url)
    {
        if (!class_exists('wps_ic_js_delay_v3')) {
            return '';
        }
        return (string) wps_ic_js_delay_v3::wpc_local_script_file($url);
    }

    private static function obtain($url, $queueKey, $budgeted)
    {
        $file = self::local_file($url);
        if ($file !== '') {
            if (self::$reads >= self::LOCAL_BUDGET) {
                return array('v' => null, 'cause' => 'budget', 'withheld' => true, 'queued' => false);
            }
            self::$reads++;
            $body = @file_get_contents($file, false, null, 0, self::BODY_CAP + 1);
            if (!is_string($body)) {
                return array('v' => self::FAILED, 'cause' => 'unreadable', 'withheld' => false);
            }
            return self::from_body(substr($body, 0, self::BODY_CAP), strlen($body) > self::BODY_CAP, 'local');
        }
        if (self::unsafe_url($url) || (function_exists('wp_http_validate_url') && !wp_http_validate_url($url))) {
            return array('v' => self::REFUSED, 'cause' => 'unsafe', 'withheld' => false);
        }
        if (!function_exists('wp_safe_remote_get')) {
            return array('v' => self::FAILED, 'cause' => 'no-http', 'withheld' => false);
        }
        if ($budgeted && self::$fetches >= self::FETCH_BUDGET) {
            return array('v' => null, 'cause' => 'budget', 'withheld' => true, 'queued' => false);
        }
        $response = wp_safe_remote_get($url, array('timeout' => 3, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => self::BODY_CAP));
        if ($queueKey !== null && function_exists('wpc_net_defer_on_render_guard')) {
            $queued = null;
            if (wpc_net_defer_on_render_guard($response, 'jqdep:' . $queueKey, function () use ($url) { wps_ic_jquery_dependency::settle($url); }, $queued)) {
                return array('v' => null, 'cause' => 'guard', 'withheld' => true, 'queued' => (bool) $queued);
            }
        }
        if ($budgeted) {
            self::$fetches++;
        }
        if (is_wp_error($response)) {
            return array('v' => self::FAILED, 'cause' => 'transport', 'withheld' => false);
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return array('v' => self::FAILED, 'cause' => 'status-' . $code, 'withheld' => false);
        }
        $body = (string) wp_remote_retrieve_body($response);
        return self::from_body($body, strlen($body) >= self::BODY_CAP, 'remote');
    }

    private static function from_body($body, $truncated, $via)
    {
        $lead = ltrim($body, "\xEF\xBB\xBF \t\r\n");
        if ($lead === '') {
            return array('v' => self::FAILED, 'cause' => 'empty', 'withheld' => false);
        }
        if ($lead[0] === '<') {
            return array('v' => self::FAILED, 'cause' => 'html', 'withheld' => false);
        }
        if (self::code_uses_jquery($body)) {
            return array('v' => self::USES, 'cause' => $via, 'withheld' => false);
        }
        if ($truncated) {
            return array('v' => self::REFUSED, 'cause' => 'truncated', 'withheld' => false);
        }
        return array('v' => self::PLAIN, 'cause' => $via, 'withheld' => false);
    }

    private static function apply($key, array $got, $stale, $pending)
    {
        $names = array(self::USES => 'uses', self::PLAIN => 'plain', self::FAILED => 'failed', self::REFUSED => 'refused');
        if (!empty($got['withheld'])) {
            if ($stale !== null) {
                return self::result($stale[0] === self::USES ? 'uses' : 'plain', $key, 'refresh-' . $got['cause']);
            }
            if ($pending === null) {
                self::record($key, self::WITHHELD);
            }
            $result = self::result('withheld', $key, $got['cause']);
            $result['queued'] = !empty($got['queued']);
            return $result;
        }
        $v = (int) $got['v'];
        if ($v < 0 && $stale !== null) {
            self::put($key, array($stale[0], $stale[1], time() + self::REFRESH_RETRY));
            return self::result($stale[0] === self::USES ? 'uses' : 'plain', $key, 'refresh-' . $got['cause']);
        }
        self::record($key, $v);
        return self::result($names[$v], $key, $got['cause']);
    }

    private static function result($answer, $key, $cause)
    {
        return array('answer' => $answer, 'key' => $key, 'cause' => $cause, 'queued' => null);
    }

    private static function load()
    {
        if (self::$map !== null) {
            return;
        }
        $raw = function_exists('get_option') ? get_option(self::OPTION) : false;
        self::$map = self::normalize(is_array($raw) ? $raw : array(), time());
    }

    private static function lookup($key)
    {
        return isset(self::$map[$key]) ? self::$map[$key] : null;
    }

    private static function record($key, $v)
    {
        self::put($key, array($v, time(), 0));
    }

    private static function put($key, array $entry)
    {
        self::$map[$key] = $entry;
        self::$changes[$key] = $entry;
    }

    private static function normalize(array $raw, $now)
    {
        $kept = array();
        foreach ($raw as $key => $value) {
            $entry = self::entry($value);
            if ($entry !== null && !self::expired($entry, $now)) {
                $kept[(string) $key] = $entry;
            }
        }
        return $kept;
    }

    private static function entry($value)
    {
        if (is_array($value)) {
            if (!isset($value[0]) || !is_numeric($value[0]) || (int) $value[0] < self::WITHHELD || (int) $value[0] > self::USES) {
                return null;
            }
            return array((int) $value[0], isset($value[1]) ? (int) $value[1] : 0, isset($value[2]) ? (int) $value[2] : 0);
        }
        if (!is_numeric($value)) {
            return null;
        }
        $v = (int) $value;
        return $v >= 0 ? array(min($v, self::USES), 0, 0) : array(self::FAILED, -$v, 0);
    }

    private static function expired(array $entry, $now)
    {
        if ($entry[0] >= 0) {
            return $entry[1] > 0 && $now - $entry[1] > self::HARD_TTL;
        }
        if ($entry[0] === self::REFUSED) {
            return $now - $entry[1] > self::REFUSED_TTL;
        }
        return $now - $entry[1] > self::FAILED_TTL;
    }

    private static function soft_expired(array $entry, $now)
    {
        return $entry[0] >= 0 && ($entry[1] === 0 || $now - $entry[1] > self::SOFT_TTL) && $now >= $entry[2];
    }

    private static function evict(array $map)
    {
        foreach (array(true, false) as $settled) {
            $ranked = array();
            $order = 0;
            foreach ($map as $key => $entry) {
                if (($entry[0] >= 0) === $settled) {
                    $ranked[] = array($key, $entry[1], $order++);
                }
            }
            $cap = $settled ? self::SETTLED_CAP : self::TRANSIENT_CAP;
            if (count($ranked) <= $cap) {
                continue;
            }
            usort($ranked, function ($a, $b) {
                return $a[1] === $b[1] ? $a[2] - $b[2] : ($a[1] < $b[1] ? -1 : 1);
            });
            foreach (array_slice($ranked, 0, count($ranked) - $cap) as $drop) {
                unset($map[$drop[0]]);
            }
        }
        return $map;
    }
}

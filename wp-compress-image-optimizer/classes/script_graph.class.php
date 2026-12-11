<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/script_graph.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
if (!class_exists('wps_ic_script_graph')) {
    class wps_ic_script_graph
    {

        const VERSION = 1;

        public static function arm()
        {
            if (!isset($_GET['wpc_script_graph']) || !is_string($_GET['wpc_script_graph']) || $_GET['wpc_script_graph'] !== '1'
                || empty($_GET['disableWPC']) || !function_exists('add_action')) {
                return false;
            }
            add_action('wp_footer', [__CLASS__, 'print_comment'], PHP_INT_MAX);
            return true;
        }

        public static function print_comment()
        {
            echo self::comment(isset($GLOBALS['wp_scripts']) ? $GLOBALS['wp_scripts'] : null);
        }

        public static function comment($scripts)
        {
            $json = json_encode(['v' => self::VERSION, 'handles' => (object) self::graph($scripts)], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE);
            if (!is_string($json)) {
                return '';
            }
            return '<!-- wpc-script-graph: ' . str_replace('--', '\u002d\u002d', $json) . ' -->';
        }

        public static function graph($scripts)
        {
            $registered = self::registrations($scripts);
            $queue = is_object($scripts) && isset($scripts->done) && is_array($scripts->done) ? array_map('strval', array_values($scripts->done)) : [];
            $graph = [];
            for ($at = 0; $at < count($queue); $at++) {
                $handle = $queue[$at];
                if (isset($graph[$handle])) {
                    continue;
                }
                $deps = [];
                if (isset($registered[$handle]) && is_object($registered[$handle]) && isset($registered[$handle]->deps) && is_array($registered[$handle]->deps)) {
                    foreach ($registered[$handle]->deps as $dep) {
                        $deps[] = (string) $dep;
                    }
                }
                $graph[$handle] = $deps;
                foreach ($deps as $dep) {
                    $queue[] = $dep;
                }
            }
            return $graph;
        }

        const KEEP = 'keep';
        const FREE = 'free';
        const UNKNOWN = 'unknown';
        const PARSE = 0;
        const DEFER = 1;
        const PARK = 2;
        const TAP = 3;
        const SCRIPT_TAG = '<script(?=[\s/>])((?:[^>"\']++|"[^"]*"|\'[^\']*\')*)>(.*?)</script\s*>';

        private $registered;
        private $registrations;
        private $dependencies = [];
        private $dependents = [];
        private $handlesByPath;
        private $legacyHandlesByPath;
        private $baseUrl;
        private $contentUrl;
        private $enqueueQueue;
        private $enqueueKeeps = [];
        private static $priorityDocument;
        private static $lowPriority = [];

        private function __construct(array $registered, $scripts)
        {
            $this->registrations = $registered;
            $this->registered = array_change_key_case($registered, CASE_LOWER);
            $this->baseUrl = (string) ($scripts->base_url ?? '');
            $this->contentUrl = (string) ($scripts->content_url ?? '');
            foreach ($this->registered as $handle => $registration) {
                $this->dependencies[$handle] = array_map('strtolower', (array) ($registration->deps ?? []));
                foreach ($this->dependencies[$handle] as $dependency) {
                    $this->dependents[$dependency][$handle] = true;
                }
            }
        }

        public static function for_request()
        {
            static $owner, $snapshot, $graph;
            $scripts = $GLOBALS['wp_scripts'] ?? null;
            $registered = self::registrations($scripts);
            if ($graph === null || $owner !== $scripts || $snapshot !== $registered) {
                $graph = new self($registered, $scripts);
                $owner = $scripts;
                $snapshot = $registered;
            }
            return $graph;
        }

        private static function registrations($scripts)
        {
            return is_object($scripts) && isset($scripts->registered) && is_array($scripts->registered) ? $scripts->registered : [];
        }

        public static function scripts($html, $includeAfterHeroLoader = false)
        {
            $scan = self::scan($html);
            return $includeAfterHeroLoader && $scan['afterHeroLoader'] !== null
                ? array_merge($scan['scripts'], [$scan['afterHeroLoader']]) : $scan['scripts'];
        }

        public static function paired_scripts($html)
        {
            $scan = self::scan($html);
            return $scan['nativeForeignScripts'] === [] ? $scan['scripts']
                : array_values(array_diff_key($scan['scripts'], $scan['nativeForeignScripts']));
        }

        public static function opening_tags($html)
        {
            $tags = [];
            foreach (self::paired_scripts($html) as $tag) {
                $tags[] = [[substr($tag[0][0], 0, $tag[2][1] - $tag[0][1]), $tag[0][1]], $tag[1]];
            }
            return $tags;
        }

        public static function foreign_offsets($html)
        {
            return self::scan($html)['foreign'];
        }

        public static function body_close_offset($html)
        {
            return self::scan($html)['bodyClose'];
        }

        public static function body_insert_offset($html)
        {
            $scan = self::scan($html);
            return $scan['bodyClose'] !== null ? $scan['bodyClose'] : $scan['eofAt'];
        }

        private static function scan($html)
        {
            static $lastHtml, $last;
            $html = (string) $html;
            if ($lastHtml === $html) {
                return $last;
            }
            $length = strlen($html);
            $blank = " \t\n\r\f";
            $htmlVoid = ['area', 'base', 'br', 'col', 'embed', 'hr', 'image', 'img', 'input', 'keygen', 'link',
                'meta', 'param', 'source', 'track', 'wbr'];
            $scripts = [];
            $afterHeroLoader = $afterHeroScriptAt = null;
            $stack = [];
            $inert = 0;
            $parents = [];
            $parentNames = [];
            $foreignAt = [];
            $nativeForeignScripts = [];
            $bang = null;
            $bodyClose = null;
            $stop = null;
            $at = 0;
            while (($at = strpos($html, '<', $at)) !== false) {
                $namespace = $parents ? end($parents)[1] : '';
                $next = $at + 1 < $length ? $html[$at + 1] : '';
                if ($next === '!' || $next === '?') {
                    if ($namespace !== '' && substr_compare($html, '<![CDATA[', $at, 9) === 0) {
                        $close = strpos($html, ']]>', $at + 9);
                        $at = $close === false ? $length : $close + 3;
                        continue;
                    }
                    if (substr_compare($html, '<!--', $at, 4) === 0) {
                        $from = $at + 4;
                        if (substr_compare($html, '>', $from, 1) === 0) {
                            $at = $from + 1;
                            continue;
                        }
                        if (substr_compare($html, '->', $from, 2) === 0) {
                            $at = $from + 2;
                            continue;
                        }
                        $close = strpos($html, '-->', $from);
                        if ($bang === null || ($bang !== false && $bang < $from)) {
                            $bang = strpos($html, '--!>', $from);
                        }
                        if ($close === false || $bang !== false && $bang < $close) {
                            $close = $bang;
                        }
                        if ($close === false) {
                            $stop = $at;
                            break;
                        }
                        $at = $close + ($close === $bang ? 4 : 3);
                        continue;
                    }
                    $end = strpos($html, '>', $at + 2);
                    $at = $end === false ? $at + 2 : $end + 1;
                    continue;
                }
                $closing = $next === '/';
                $start = $at + ($closing ? 2 : 1);
                $first = $start < $length ? ord($html[$start]) | 32 : 0;
                if ($first < 97 || $first > 122) {
                    $at = $start;
                    continue;
                }
                if (!$parents && strpos($closing ? 'bt' : 'imnpstx', chr($first)) === false) {
                    $end = self::tag_end($html, $start);
                    if ($end === false) {
                        $stop = $at;
                        break;
                    }
                    $at = $end + 1;
                    continue;
                }
                $nameEnd = $start + strcspn($html, $blank . '/>', $start);
                $name = strtolower(substr($html, $start, $nameEnd - $start));
                $selfClosing = !$closing && ($parents || $name === 'svg' || $name === 'math') ? false : null;
                $end = self::tag_end($html, $nameEnd, $selfClosing);
                if ($end === false) {
                    $stop = $at;
                    break;
                }
                if ($closing) {
                    if ($name === 'br' || $name === 'p') {
                        self::leave_foreign($parents, $parentNames);
                    }
                    $closedNamespace = '';
                    if (isset($parentNames[$name])) {
                        $depth = end($parentNames[$name]);
                        $closedNamespace = $parents[$depth][1];
                        if ($closedNamespace === '' || end($parents)[1] !== '') {
                            while (count($parents) > $depth) {
                                self::pop_parent($parents, $parentNames);
                            }
                        }
                    }
                    if ($closedNamespace === '' && $name === 'template' && $stack) {
                        $inert -= array_pop($stack);
                    } elseif ($name === 'body' && $inert === 0 && $namespace === '') {
                        $bodyClose = $at;
                    }
                    $at = $end + 1;
                    continue;
                }
                if ($parents) {
                    [$parent, $namespace, $integration] = end($parents);
                    if ($integration === 'html' || ($integration === 'text' && $name !== 'mglyph' && $name !== 'malignmark')
                        || ($namespace === 'math' && $parent === 'annotation-xml' && $name === 'svg')) {
                        $namespace = '';
                    } elseif ($namespace !== '' && self::foreign_breakout($name, $html, $nameEnd, $end)) {
                        self::leave_foreign($parents, $parentNames);
                        $namespace = '';
                    }
                }
                if ($namespace === '' && ($name === 'svg' || $name === 'math')) {
                    $namespace = $name;
                }
                if ($namespace !== '' && $name !== 'script') {
                    if (!$selfClosing) {
                        $parentNames[$name][] = count($parents);
                        $parents[] = [$name, $namespace, self::foreign_integration($namespace, $name, $html, $nameEnd, $end)];
                    }
                    $at = $end + 1;
                    continue;
                }
                if ($name === 'template') {
                    if ($inert === 0 && substr($html, $at, $end - $at + 1) === '<template data-wpc-after-hero>') {
                        $afterHeroScriptAt = $end + 1;
                    }
                    $mode = strtolower(trim((string) (wps_ic_jquery_dependency::attributes(substr($html, $nameEnd, $end - $nameEnd))['shadowrootmode'] ?? '')));
                    $held = $mode === 'open' || $mode === 'closed' ? 0 : 1;
                    $stack[] = $held;
                    $inert += $held;
                }
                if ($name === 'plaintext') {
                    $stop = $at;
                    break;
                }
                if (in_array($name, ['style', 'textarea', 'noscript', 'title', 'xmp', 'iframe', 'noembed', 'noframes'], true)) {
                    if (self::closer($html, $name, $end + 1, $after) === false) {
                        $stop = $at;
                        break;
                    }
                    $at = $after;
                    continue;
                }
                if ($name !== 'script') {
                    if ($parents && !in_array($name, $htmlVoid, true)) {
                        $parentNames[$name][] = count($parents);
                        $parents[] = [$name, '', ''];
                    }
                    $at = $end + 1;
                    continue;
                }
                $attributes = substr($html, $nameEnd, $end - $nameEnd);
                if ($namespace !== '' && $selfClosing) {
                    $attrs = wps_ic_jquery_dependency::attributes($attributes);
                    if (!isset($attrs['src']) && !isset($attrs['href']) && !isset($attrs['xlink:href'])) {
                        $at = $end + 1;
                        continue;
                    }
                    $bodyEnd = $after = $end + 1;
                } else {
                    $bodyEnd = $namespace !== '' ? self::closer($html, 'script', $end + 1, $after) : self::script_closer($html, $end + 1, $after);
                    if ($bodyEnd === false) {
                        $stop = $at;
                        break;
                    }
                }
                $ownLoader = $at === $afterHeroScriptAt && substr($html, $after, 11) === '</template>'
                    && (wps_ic_jquery_dependency::attributes($attributes)['id'] ?? '') === 'wpc-delay-v3-loader';
                if ($inert === 0 || $ownLoader) {
                    if ($namespace !== '') {
                        $foreignAt[$at] = true;
                        $attrs = wps_ic_jquery_dependency::attributes($attributes);
                        if ($selfClosing || isset($attrs['href']) || isset($attrs['xlink:href'])) {
                            $nativeForeignScripts[count($scripts)] = true;
                        }
                    }
                    $tag = [
                        [substr($html, $at, $after - $at), $at],
                        [$attributes, $nameEnd],
                        [substr($html, $end + 1, $bodyEnd - $end - 1), $end + 1],
                    ];
                    if ($ownLoader) {
                        $afterHeroLoader = $tag;
                    } else {
                        $scripts[] = $tag;
                    }
                }
                $at = $after;
            }
            $lastHtml = $html;
            $last = [
                'scripts' => $scripts,
                'afterHeroLoader' => $afterHeroLoader,
                'nativeForeignScripts' => $nativeForeignScripts,
                'bodyClose' => $bodyClose,
                'foreign' => $foreignAt,
                'eofAt' => $stop !== null && $inert === 0 && $namespace === '' ? $stop : null,
            ];
            return $last;
        }

        private static function foreign_integration($namespace, $name, $html, $from, $end)
        {
            if ($namespace === 'svg') {
                return in_array($name, ['foreignobject', 'desc', 'title'], true) ? 'html' : '';
            }
            if (in_array($name, ['mi', 'mo', 'mn', 'ms', 'mtext'], true)) {
                return 'text';
            }
            if ($name === 'annotation-xml') {
                $attrs = wps_ic_jquery_dependency::attributes(substr($html, $from, $end - $from));
                if (in_array(strtolower(self::decode($attrs['encoding'] ?? '')), ['text/html', 'application/xhtml+xml'], true)) {
                    return 'html';
                }
            }
            return '';
        }

        private static function foreign_breakout($name, $html, $from, $end)
        {
            static $htmlTags = [
                'b' => true, 'big' => true, 'blockquote' => true, 'body' => true, 'br' => true, 'center' => true,
                'code' => true, 'dd' => true, 'div' => true, 'dl' => true, 'dt' => true, 'em' => true, 'embed' => true,
                'h1' => true, 'h2' => true, 'h3' => true, 'h4' => true, 'h5' => true, 'h6' => true, 'head' => true,
                'hr' => true, 'i' => true, 'img' => true, 'li' => true, 'listing' => true, 'menu' => true, 'meta' => true,
                'nobr' => true, 'ol' => true, 'p' => true, 'pre' => true, 'ruby' => true, 's' => true,
                'small' => true, 'span' => true, 'strong' => true, 'strike' => true, 'sub' => true, 'sup' => true,
                'table' => true, 'tt' => true, 'u' => true, 'ul' => true, 'var' => true,
            ];
            if ($name === 'font') {
                $attrs = wps_ic_jquery_dependency::attributes(substr($html, $from, $end - $from));
                return isset($attrs['color']) || isset($attrs['face']) || isset($attrs['size']);
            }
            return isset($htmlTags[$name]);
        }

        private static function leave_foreign(array &$parents, array &$parentNames)
        {
            while ($parents) {
                [, $namespace, $integration] = end($parents);
                if ($namespace === '' || $integration !== '') {
                    break;
                }
                self::pop_parent($parents, $parentNames);
            }
        }

        private static function pop_parent(array &$parents, array &$parentNames)
        {
            [$name] = array_pop($parents);
            array_pop($parentNames[$name]);
            if (!$parentNames[$name]) {
                unset($parentNames[$name]);
            }
        }

        private static function closer($html, $name, $from, &$after)
        {
            $needle = '</' . $name;
            $size = strlen($needle);
            $at = self::delimited($html, $needle, $from);
            return $at === false ? false : self::end_tag($html, $at, $size, $after);
        }

        private static function script_closer($html, $from, &$after, &$commentSearchEnd = null)
        {
            $state = 0;
            $at = $from;
            $close = $dash = $open = -1;
            $commentWindow = null;
            $commentFrom = $from;
            while (true) {
                if ($close !== false && $close < $at) {
                    $close = self::delimited($html, '</script', $at);
                    $commentWindow = null;
                }
                if ($close === false) {
                    return false;
                }
                if ($state === 0) {
                    if ($commentWindow === null) {
                        $commentFrom = $at;
                        $commentWindow = substr($html, $at, $close - $at);
                        $commentSearchEnd = $commentFrom + strlen($commentWindow);
                    }
                    $comment = strpos($commentWindow, '<!--', $at - $commentFrom);
                    if ($comment === false) {
                        return self::end_tag($html, $close, 8, $after);
                    }
                    $state = 1;
                    $at = $commentFrom + $comment + 2;
                    continue;
                }
                if ($dash !== false && $dash < $at) {
                    $dash = strpos($html, '-->', $at);
                }
                if ($state === 1 && $open !== false && $open < $at) {
                    $open = self::delimited($html, '<script', $at);
                }
                $next = $state === 1 ? $open : false;
                if ($dash !== false && $dash < $close && ($next === false || $dash < $next)) {
                    $state = 0;
                    $at = $dash + 3;
                } elseif ($next !== false && $next < $close) {
                    $state = 2;
                    $at = $next + 7;
                } elseif ($state === 1) {
                    return self::end_tag($html, $close, 8, $after);
                } else {
                    $state = 1;
                    $at = $close + 8;
                }
            }
        }

        private static function delimited($html, $needle, $from)
        {
            $size = strlen($needle);
            $length = strlen($html);
            for ($at = $from; ($at = stripos($html, $needle, $at)) !== false; $at += $size) {
                if ($at + $size < $length && strpos(" \t\n\r\f/>", $html[$at + $size]) !== false) {
                    return $at;
                }
            }
            return false;
        }

        private static function end_tag($html, $at, $size, &$after)
        {
            $end = $html[$at + $size] === '>' ? $at + $size : self::tag_end($html, $at + $size);
            if ($end === false) {
                return false;
            }
            $after = $end + 1;
            return $at;
        }

        private static function tag_end($html, $from, &$selfClosing = null)
        {
            $length = strlen($html);
            $gt = strpos($html, '>', $from);
            if ($gt === false) {
                return false;
            }
            if (($selfClosing === null || $html[$gt - 1] !== '/')
                && strcspn($html, "\"'", $from, $gt - $from) === $gt - $from) {
                return $gt;
            }
            $blank = " \t\n\r\f";
            $at = $from;
            while ($at < $length) {
                $at += strspn($html, $blank, $at);
                if ($at >= $length) {
                    return false;
                }
                if ($html[$at] === '/') {
                    $at++;
                    if ($at < $length && $html[$at] === '>') {
                        $selfClosing = true;
                        return $at;
                    }
                    continue;
                }
                if ($html[$at] === '>') {
                    return $at;
                }
                $at += 1 + strcspn($html, $blank . '/=>', $at + 1);
                $at += strspn($html, $blank, $at);
                if ($at < $length && $html[$at] === '=') {
                    $at += 1 + strspn($html, $blank, $at + 1);
                    if ($at >= $length) {
                        return false;
                    }
                    if ($html[$at] === '"' || $html[$at] === "'") {
                        $quote = strpos($html, $html[$at], $at + 1);
                        if ($quote === false) {
                            return false;
                        }
                        $at = $quote + 1;
                    } else {
                        $at += strcspn($html, $blank . '>', $at);
                    }
                }
            }
            return false;
        }

        public static function decode($value)
        {
            return html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        public static function kind($type)
        {
            $type = $type === true ? '' : strtolower(trim(self::decode($type), " \t\n\r\f"));
            if ($type === 'module') {
                return 'module';
            }
            return $type === '' || preg_match('~\A(?:(?:text|application)/(?:x-)?(?:java|ecma)script|text/(?:javascript1\.[0-5]|jscript|livescript))\z~D', $type)
                ? 'classic' : '';
        }

        private static function native_phase(array $attributes, $kind)
        {
            if ($kind === 'classic' && !isset($attributes['src'])) {
                return isset($attributes['nomodule']) ? null : self::PARSE;
            }
            if ($kind === '' || isset($attributes['nomodule']) || isset($attributes['async'])) {
                return null;
            }
            return $kind === 'module' || isset($attributes['defer']) ? self::DEFER : self::PARSE;
        }

        public static function parse_time(array $attributes)
        {
            return self::native_phase($attributes, self::kind($attributes['type'] ?? '')) === self::PARSE;
        }

        public function decisions($html, array $moves, array $asBlocking = [], $moduleOrder = false, array $nonConsumers = [], array $replays = [])
        {
            if ($moves === []) {
                return [];
            }
            $decisions = array_fill_keys(array_keys($moves), self::UNKNOWN);
            $anchors = [];
            $tap = false;
            foreach ($moves as $move) {
                $tap = $tap || ($move[0] ?? null) === self::TAP;
                if (isset($move[1])) {
                    $anchors[$move[1]] = true;
                }
            }
            $anchors = array_keys($anchors);
            sort($anchors, SORT_NUMERIC);
            $position = function ($offset, $destination) use ($anchors) {
                foreach ($anchors as $index => $anchor) {
                    if ($offset < $anchor || $offset === $anchor && $destination) {
                        return $index * 2 + (int) ($offset === $anchor);
                    }
                }
                return count($anchors) * 2;
            };
            $needed = [];
            $before = [];
            $unknown = null;
            $lastModule = null;
            foreach ($replays as [$attrs, $body]) {
                list($handle, $part) = $this->script_handle($attrs);
                $timing = [self::PARSE, 0];
                if ($handle === '' && (isset($attrs['src']) || !self::literal_data($body))) {
                    $unknown = $timing;
                }
                $this->require_handles($this->script_needs($handle, $part, $attrs, $body), $needed, $timing);
            }
            $tags = array_reverse(self::scripts($html));
            if ($tap) {
                $earlier = [];
                $tapped = [];
                foreach ($tags as $tag) {
                    if (($moves[$tag[0][1]][0] ?? null) === self::TAP) {
                        $tapped[] = $tag;
                    } else {
                        $earlier[] = $tag;
                    }
                }
                $tags = array_merge($earlier, $tapped);
            }
            foreach ($tags as $tag) {
                $offset = $tag[0][1];
                $attrs = wps_ic_jquery_dependency::attributes($tag[1][0]);
                $kind = self::kind($attrs['type'] ?? '');
                if (isset($asBlocking[$offset])) {
                    unset($attrs['async'], $attrs['defer']);
                }
                $phase = self::native_phase($attrs, $kind);
                if ($tap && $phase === null && $kind !== '' && (isset($attrs['nomodule']) || isset($attrs['async']))) {
                    $phase = self::PARSE;
                }
                if ($phase === null) {
                    continue;
                }
                list($handle, $part) = $this->script_handle($attrs);
                if ($tap && $handle === '' && $part === '' && (isset($nonConsumers[$offset])
                    || $kind === 'classic' && !isset($attrs['src']) && self::literal_data($tag[2][0]))) {
                    continue;
                }
                $partBefore = $part === 'before' || $part === 'extra' || $part === 'translations';
                $current = [$phase, $position($offset, false)];
                $timing = $current;
                if (isset($moves[$offset])) {
                    $move = $moves[$offset];
                    $timing = [$move[0] ?? $phase, isset($move[1]) ? $position($move[1], true) : $current[1]];
                    $keep = $timing > $current
                        && (isset($needed[$handle]) && $needed[$handle] < $timing
                            || $partBefore && isset($before[$handle]) && $before[$handle] < $timing
                            || $moduleOrder && $kind === 'module' && $lastModule !== null && $lastModule < $timing);
                    if ($keep) {
                        $decisions[$offset] = self::KEEP;
                        $timing = $current;
                    } elseif ($handle !== '' && ($unknown === null || $unknown >= $timing)) {
                        $decisions[$offset] = self::FREE;
                    }
                }
                if ($timing[0] === self::PARK || $timing[0] === self::TAP) {
                    continue;
                }
                if ($moduleOrder && $kind === 'module' && ($lastModule === null || $timing < $lastModule)) {
                    $lastModule = $timing;
                }
                $this->require_handles($this->script_needs($handle, $part, $attrs, $tag[2][0]), $needed, $timing);
                if ($handle === '') {
                    if ($unknown === null || $timing < $unknown) {
                        $unknown = $timing;
                    }
                    continue;
                }
                if ($part === '') {
                    if (!isset($before[$handle]) || $timing < $before[$handle]) {
                        $before[$handle] = $timing;
                    }
                }
            }
            return $decisions;
        }

        public function protected_tags($html, array $moves, array $asBlocking = [], $moduleOrder = false)
        {
            return array_filter($this->decisions($html, $moves, $asBlocking, $moduleOrder), function ($decision) {
                return $decision === self::KEEP;
            });
        }

        public function legacy_split_dependencies(array $blocking)
        {
            $needed = [];
            foreach ($blocking as $handle => $present) {
                $this->require_handles($this->dependencies[$handle] ?? [], $needed, true, false);
            }
            return $needed;
        }

        public function has_registry()
        {
            return $this->registered !== [];
        }

        public function dependent_handles(array $handles)
        {
            $closure = [];
            while ($handles !== []) {
                $handle = array_pop($handles);
                if (isset($closure[$handle])) {
                    continue;
                }
                $closure[$handle] = true;
                foreach ($this->dependents[$handle] ?? [] as $dependent => $present) {
                    $handles[] = $dependent;
                }
            }
            return $closure;
        }

        public function at_enqueue($handle)
        {
            $handle = strtolower($handle);
            $scripts = $GLOBALS['wp_scripts'] ?? null;
            if (!isset($this->registered[$handle]) || !isset($scripts->queue) || !is_array($scripts->queue)) {
                return self::UNKNOWN;
            }
            if ($this->enqueueQueue !== $scripts->queue) {
                $this->enqueueQueue = $scripts->queue;
                $this->plan_enqueue($scripts->queue);
            }
            return isset($this->enqueueKeeps[$handle]) ? self::KEEP : self::FREE;
        }

        private function plan_enqueue(array $queue)
        {
            $printing = [];
            $available = [];
            foreach ($queue as $root) {
                $handle = strtolower(explode('?', (string) $root, 2)[0]);
                if ($this->will_print($handle, $available)) {
                    $this->require_handles([$handle], $printing, true, false);
                }
            }
            $needed = [];
            foreach ($printing as $handle => $present) {
                $registration = $this->registered[$handle];
                $extra = $registration->extra ?? [];
                if (!empty($extra['after'])) {
                    $this->require_handles([$handle], $needed, true);
                }
                $blocking = !empty($registration->src) && !in_array($extra['strategy'] ?? '', ['defer', 'async'], true);
                foreach (array_merge((array) ($extra['before'] ?? []), (array) ($extra['data'] ?? [])) as $body) {
                    $blocking = $blocking || !self::literal_data((string) $body);
                }
                if ($blocking) {
                    $this->require_handles($this->deps($handle), $needed, true);
                }
                if (!empty($registration->textdomain) && isset($printing['wp-i18n'])) {
                    $this->require_handles(['wp-i18n'], $needed, true);
                }
            }
            $this->enqueueKeeps = array_intersect_key($needed, $printing, $this->dependents);
            foreach ($printing as $handle => $present) {
                if (!empty($this->registered[$handle]->extra['after'])) {
                    $this->enqueueKeeps[$handle] = true;
                }
            }
        }

        private function will_print($handle, array &$available)
        {
            if (isset($available[$handle])) {
                return $available[$handle];
            }
            if (!isset($this->registered[$handle])) {
                return $available[$handle] = false;
            }
            $available[$handle] = true;
            foreach ($this->deps($handle) as $dependency) {
                if (!$this->will_print($dependency, $available)) {
                    return $available[$handle] = false;
                }
            }
            return true;
        }

        private static function literal_data($body)
        {
            return trim($body) === '' || strlen($body) <= 200000 && wps_ic_js_delay_v3::wpc_data_inline_strict_safe($body);
        }

        private function deps($handle)
        {
            return $this->dependencies[$handle] ?? ($handle === 'wp-i18n' ? ['wp-hooks'] : []);
        }

        private function script_needs($handle, $part, array $attrs, $body)
        {
            if ($part === 'translations') {
                return ['wp-i18n'];
            }
            if ($handle === '') {
                return [];
            }
            if ($part === 'after') {
                return [$handle];
            }
            return $part === '' || isset($attrs['src']) || !self::literal_data($body) ? $this->deps($handle) : [];
        }

        private function require_handles(array $stack, array &$needed, $timing, $coreFallback = true)
        {
            while ($stack !== []) {
                $handle = array_pop($stack);
                if (isset($needed[$handle]) && $needed[$handle] <= $timing) {
                    continue;
                }
                $needed[$handle] = $timing;
                foreach ($coreFallback ? $this->deps($handle) : ($this->dependencies[$handle] ?? []) as $dependency) {
                    $stack[] = $dependency;
                }
            }
        }

        private function script_handle(array $attributes)
        {
            $id = strtolower(self::decode($attributes['id'] ?? ''));
            if (isset($this->registered[$id])) {
                return [$id, ''];
            }
            if (preg_match('/^(.+?)-js(?:-(before|extra|after|translations|module))?$/D', $id, $match)) {
                $part = $match[2] ?? '';
                if (isset($this->registered[$match[1]]) || in_array($match[1], ['wp-hooks', 'wp-i18n'], true)) {
                    return [$match[1], $part === 'module' ? '' : $part];
                }
                if ($part === 'translations') {
                    return ['', $part];
                }
            }
            return [$this->handle_from_src($attributes['src'] ?? ''), ''];
        }

        public function tag_handle(array $attributes)
        {
            return $this->script_handle($attributes);
        }

        public function handle_from_src($src, $legacy = false)
        {
            if ($src === '') {
                return '';
            }
            if ($this->handlesByPath === null) {
                $this->handlesByPath = [];
                $this->legacyHandlesByPath = [];
                foreach ($this->registered as $handle => $registration) {
                    if (empty($registration->src) || !is_string($registration->src)) {
                        continue;
                    }
                    $srcPath = self::path($registration->src);
                    if (strtolower(substr($srcPath, -3)) === '.js') {
                        $this->legacyHandlesByPath[strtolower($srcPath)] = $handle;
                    }
                    $this->index_path($srcPath, $handle);
                    if ($this->baseUrl !== '' && !preg_match('~^(?:https?:)?//~i', $registration->src)
                        && ($this->contentUrl === '' || strpos($registration->src, $this->contentUrl) !== 0)) {
                        $this->index_path(self::path($this->baseUrl . $registration->src), $handle);
                    }
                }
            }
            $path = self::path($src);
            if ($legacy) {
                return $this->legacyHandlesByPath[strtolower($path)] ?? '';
            }
            if (isset($this->handlesByPath[$path])) {
                return $this->handlesByPath[$path];
            }
            return preg_match('~/wp-includes/js/dist/(hooks|i18n)(?:\.min)?\.js$~iD', $path, $core)
                ? 'wp-' . strtolower($core[1]) : '';
        }

        private function index_path($path, $handle)
        {
            if ($path !== '') {
                $this->handlesByPath[$path] = isset($this->handlesByPath[$path]) && $this->handlesByPath[$path] !== $handle ? '' : $handle;
            }
        }

        private static function path($src)
        {
            $path = (string) parse_url(self::decode($src), PHP_URL_PATH);
            return $path === '' ? '' : '/' . ltrim($path, '/');
        }

        public function registered_dependencies($handle)
        {
            return (array) ($this->registrations[$handle]->deps ?? []);
        }

        public static function note_low_priority($html, array $offsets)
        {
            self::$priorityDocument = $offsets === [] ? null : hash('sha256', $html);
            self::$lowPriority = $offsets;
        }

        public static function low_priority_offsets($html)
        {
            return self::$priorityDocument !== null && hash('sha256', $html) === self::$priorityDocument ? self::$lowPriority : [];
        }

        public static function replace_tags($html, array $tags, array $edits)
        {
            if ($edits === []) {
                return $html;
            }
            $out = '';
            $end = 0;
            foreach ($tags as $tag) {
                list($original, $offset) = $tag[0];
                if (isset($edits[$offset])) {
                    $out .= substr($html, $end, $offset - $end) . $edits[$offset];
                    $end = $offset + strlen($original);
                }
            }
            return $out . substr($html, $end);
        }
    }
}

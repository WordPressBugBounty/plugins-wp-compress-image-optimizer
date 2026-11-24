<?php

/**
 * The script dependency graph of a page, answered to the doctor's assets compartment
 * (addons/doctor/compartments/assets.php).
 *
 * A request that carries both disableWPC=true (the plugin does not load: the page is what
 * WordPress built) and wpc_script_graph=1 gets one HTML comment at the end of the footer:
 *
 *   <!-- wpc-script-graph: {"v":1,"handles":{"jquery":["jquery-core","jquery-migrate"],...}} -->
 *
 * The handles are every script WordPress printed on the page plus every handle they depend on,
 * aliases included, each with the dependencies it registered. Names only: no source, no inline
 * data. Any "--" in the JSON is written as two JSON-escaped hyphens, so the comment cannot close early.
 * wp-compress.php requires this file on a request that names wpc_script_graph and arms it there.
 *
 *   arm()               hook the comment onto the footer when the request asks for it
 *   print_comment()     print the comment
 *   comment($scripts)   the comment for a WP_Scripts instance
 *   graph($scripts)     handle => dependencies
 */
if (!class_exists('wps_ic_script_graph')) {
    class wps_ic_script_graph
    {
        /** The schema of the JSON a reader checks. */
        const VERSION = 1;

        /** Hooks the footer comment when the request carries both parameters; whether it did. */
        public static function arm()
        {
            if (!isset($_GET['wpc_script_graph']) || !is_string($_GET['wpc_script_graph']) || $_GET['wpc_script_graph'] !== '1'
                || empty($_GET['disableWPC']) || !function_exists('add_action')) {
                return false;
            }
            add_action('wp_footer', [__CLASS__, 'print_comment'], PHP_INT_MAX);
            return true;
        }

        /** Prints the comment for this request's scripts. */
        public static function print_comment()
        {
            echo self::comment(isset($GLOBALS['wp_scripts']) ? $GLOBALS['wp_scripts'] : null);
        }

        /** The comment for $scripts; '' when the graph cannot be encoded. */
        public static function comment($scripts)
        {
            $json = json_encode(['v' => self::VERSION, 'handles' => (object) self::graph($scripts)], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE);
            if (!is_string($json)) {
                return '';
            }
            return '<!-- wpc-script-graph: ' . str_replace('--', '\u002d\u002d', $json) . ' -->';
        }

        /**
         * Every handle in $scripts->done, in the order WordPress printed them, then every handle
         * any of them depends on, each as handle => the dependencies it registered. A handle with
         * no registration has none.
         */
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

        public static function scripts($html)
        {
            $pattern = '~<!--.*?(?:-->|$)|<(style|textarea|noscript|title)\b[^>]*>.*?</\1\s*>'
                . '|(</?template\b(?:[^>"\']++|"[^"]*"|\'[^\']*\')*>)|' . self::SCRIPT_TAG . '~is';
            preg_match_all($pattern, $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            $scripts = [];
            $templateDepth = 0;
            foreach ($matches as $match) {
                if (!empty($match[2][0])) {
                    $templateDepth = $match[2][0][1] === '/' ? max(0, $templateDepth - 1) : $templateDepth + 1;
                } elseif ($templateDepth === 0 && isset($match[4])) {
                    $scripts[] = [$match[0], $match[3], $match[4]];
                }
            }
            return $scripts;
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

        public function decisions($html, array $moves, array $asBlocking = [], $moduleOrder = false)
        {
            if ($moves === []) {
                return [];
            }
            $decisions = array_fill_keys(array_keys($moves), self::UNKNOWN);
            $anchors = [];
            foreach ($moves as $move) {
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
            foreach (array_reverse(self::scripts($html)) as $tag) {
                $offset = $tag[0][1];
                $attrs = wps_ic_jquery_dependency::attributes($tag[1][0]);
                $kind = self::kind($attrs['type'] ?? '');
                if (isset($asBlocking[$offset])) {
                    unset($attrs['async'], $attrs['defer']);
                }
                $phase = self::native_phase($attrs, $kind);
                if ($phase === null) {
                    continue;
                }
                list($handle, $part) = $this->script_handle($attrs);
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
                if ($timing[0] === self::PARK) {
                    continue;
                }
                if ($moduleOrder && $kind === 'module' && ($lastModule === null || $timing < $lastModule)) {
                    $lastModule = $timing;
                }
                if ($part === 'translations') {
                    $this->require_handles(['wp-i18n'], $needed, $timing);
                }
                if ($handle === '') {
                    if ($unknown === null || $timing < $unknown) {
                        $unknown = $timing;
                    }
                    continue;
                }
                if ($part === 'after') {
                    $this->require_handles([$handle], $needed, $timing);
                } elseif ($part === '') {
                    if (!isset($before[$handle]) || $timing < $before[$handle]) {
                        $before[$handle] = $timing;
                    }
                    $this->require_handles($this->deps($handle), $needed, $timing);
                } elseif ($partBefore && $part !== 'translations'
                    && (isset($attrs['src']) || !self::literal_data($tag[2][0]))) {
                    $this->require_handles($this->deps($handle), $needed, $timing);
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

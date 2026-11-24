<?php

include_once WPS_IC_DIR . 'traits/url_key.php';

class wps_ic_combine_js
{

    public static $excludes;
    public static $rewrite;
    public $url_key_class;
    public $urlKey;
    public $combined_dir;
    public $combined_url_base;
    public $settings;
    public $filesize_cap;
    public $combine_inline_scripts;
    public $combine_external;
    public $all_excludes;
    public $zone_name;
    public $hmwpReplace;
    public $hmwp_rewrite;
    private $hmwp_prefixes = null;
    public $current_file;
    public $no_content_excludes;
    public $file_count;
    public $current_section;
    private $dependency_files;
    private $write_failed = false;
    private $reuse = null;

    const SCRIPT_PATTERN = '/<script\b[^>]*>(.*?)<\/script>/si';
    const DEPENDENCY_FILE_PREFIX = 'wpc-dependencies-';
    const DEPENDENCY_MANIFEST = 'wpc-dependencies.json';

    /**
     * @var void
     */

    public function __construct()
    {
        $this->url_key_class = new wps_ic_url_key();
        $this->urlKey = $this->url_key_class->setup();
        $this->combined_dir = WPS_IC_COMBINE . $this->urlKey . '/js/';
        $this->combined_url_base = WPS_IC_COMBINE_URL . $this->urlKey . '/js/';

        self::$excludes = new wps_ic_excludes();
        self::$rewrite = new wps_cdn_rewrite();
        $this->settings = function_exists('wpc_levered_settings') ? wpc_levered_settings(get_option(WPS_IC_SETTINGS)) : get_option(WPS_IC_SETTINGS);
        $this->filesize_cap = '500000';
        $this->combine_inline_scripts = true;
        $this->combine_external = false;

        $this->all_excludes = self::$excludes->combineJSExcludes();

        if (!empty($this->settings['delay-js']) && $this->settings['delay-js'] == '1') {
            //If it shouldn't be delayed, it shouldn't be combined
            $this->all_excludes = array_merge($this->all_excludes, self::$excludes->delayJSExcludes());
        }


        $this->zone_name = wpc_cdn_host();

        //Check if Hide my WP is active and get replaces
        $this->hmwpReplace = false;
        if (class_exists('HMWP_Classes_ObjController')) {
            $this->hmwpReplace = true;
            $plugin_path = WP_PLUGIN_DIR . '/hide-my-wp/';
            include_once($plugin_path . 'classes/ObjController.php');
            $hmwp_controller = new HMWP_Classes_ObjController();
            $this->hmwp_rewrite = $hmwp_controller::getClass('HMWP_Models_Rewrite');
        }
    }

    private function hmwp_table()
    {
        $table = (is_object($this->hmwp_rewrite) && isset($this->hmwp_rewrite->_replace)) ? $this->hmwp_rewrite->_replace : null;
        if (!is_array($table) || empty($table['from']) || empty($table['to']) || !is_array($table['from']) || !is_array($table['to'])) {
            return ['from' => [], 'to' => []];
        }
        return ['from' => $table['from'], 'to' => $table['to']];
    }

    public function combine_exists()
    {
        if (is_dir($this->combined_dir)) {
            foreach (new \FilesystemIterator($this->combined_dir) as $file) {
                if (strpos($file->getFilename(), self::DEPENDENCY_FILE_PREFIX) !== 0) {
                    return true;
                }
            }
        }
        return false;
    }

    public function write_file_and_next()
    {
        if ($this->current_file != '' && $this->reuse === null) {
            if ($this->dependency_files === null) {
                $file_name = 'wps_' . $this->current_section . '_' . $this->file_count . '.js';
                wpc_fs_put($this->combined_dir . $file_name, $this->current_file);
                $this->wpc_written_files[] = $file_name;
            } else {
                $file_name = self::DEPENDENCY_FILE_PREFIX . $this->current_section . '_' . $this->file_count . '_' . hash('sha256', $this->current_file) . '.js';
                $path = $this->combined_dir . $file_name;
                if (!is_file($path)) {
                    $temp = @tempnam($this->combined_dir, self::DEPENDENCY_FILE_PREFIX);
                    if ($temp === false || wpc_fs_put($temp, $this->current_file) === false || !@rename($temp, $path)) {
                        if ($temp !== false) {
                            @unlink($temp);
                        }
                        $this->write_failed = true;
                    }
                }
                $this->dependency_files[] = $file_name;
            }
        }
        $this->file_count++;
        $this->current_file = '';
    }

    // v7.10.644 — see combine_css: a rebuild that shrinks must clear its own leftovers.
    public $wpc_written_files = [];
    public function wpc_sweep_unwritten_combined_files()
    {
        try {
            foreach ((array) @glob($this->combined_dir . 'wps_*.js') as $file) {
                if (!in_array(basename($file), $this->wpc_written_files, true)) {
                    @unlink($file);
                }
            }
        } catch (\Throwable $e) {
        }
    }

    // v7.10.644 — the rebuild trigger used to be DELETION of the key dir, which left a
    // 404 window for every cached page referencing the files. Now a stale signal: the
    // 'all' purge stamps wpc_combine_stale_epoch, per-key purges drop a .wpc-stale
    // marker; a stale dir falls through to the rebuild path, which OVERWRITES in place.
    private function wpc_combine_is_stale()
    {
        try {
            $key_dir = rtrim(WPS_IC_COMBINE . $this->urlKey, '/');
            if (@is_file($key_dir . '/.wpc-stale')) {
                return true;
            }
            $stale_epoch = (int) get_option('wpc_combine_stale_epoch', 0);
            if ($stale_epoch > 0) {
                $newest_mtime = 0;
                foreach ((array) @glob($this->combined_dir . '*.js') as $file) {
                    if (strpos(basename($file), self::DEPENDENCY_FILE_PREFIX) === 0) {
                        continue;
                    }
                    $newest_mtime = max($newest_mtime, (int) @filemtime($file));
                }
                return $newest_mtime > 0 && $newest_mtime < $stale_epoch;
            }
        } catch (\Throwable $e) {
        }
        return false;
    }

    private function no_content_excludes_file()
    {
        return rtrim(WPS_IC_COMBINE . $this->urlKey, '/') . '/no-content-excludes.json';
    }

    /** The scripts this page's bundle left out of itself: the list its own build wrote beside it, else the one older builds kept in the site option. */
    private function read_no_content_excludes()
    {
        $stored = json_decode((string) @file_get_contents($this->no_content_excludes_file()), true);
        if (is_array($stored)) {
            return $stored;
        }
        return get_option('wps_no_content_excludes_js');
    }

    private function write_no_content_excludes()
    {
        $json = json_encode(array_values((array) $this->no_content_excludes), JSON_INVALID_UTF8_SUBSTITUTE);
        if (is_string($json)) {
            wpc_fs_put($this->no_content_excludes_file(), $json);
        }
    }

    public function maybe_do_combine($html)
    {
        if ($this->combine_exists() && !$this->wpc_combine_is_stale()) {
            $this->no_content_excludes = $this->read_no_content_excludes();
            return $this->replace($html);
        }
        return $this->build($html);
    }

    private function build($html)
    {
        $this->no_content_excludes = [];
        $this->current_file = '';
        $this->dependency_files = null;
        $this->write_failed = false;
        $this->wpc_written_files = [];
        $this->reuse = null;
        if (!is_dir($this->combined_dir)) {
            $this->setup_dirs();
        }
        $fingerprint = $this->input_fingerprint($html);
        $recorded = $this->read_dependency_manifest();
        if ($recorded !== null && $recorded['fp'] === $fingerprint && $this->dependency_files_exist($recorded['files'])) {
            $this->reuse = $recorded;
        }
        $combined = $this->combine([$html], true);
        if ($this->reuse !== null && $this->dependency_files === null) {
            $this->reuse = null;
            $this->no_content_excludes = [];
            $this->current_file = '';
            $combined = $this->combine([$html], true);
        }
        $reused = $this->reuse !== null;
        if ($reused) {
            $this->dependency_files = $this->reuse['files'];
            $this->no_content_excludes = $this->reuse['excludes'];
            $this->reuse = null;
        }
        if ($this->write_failed || !is_dir($this->combined_dir)) {
            return $html;
        }
        if ($this->dependency_files !== null && !$reused) {
            $this->write_dependency_manifest($fingerprint);
        }
        if ($this->dependency_files === null) {
            @unlink(rtrim(WPS_IC_COMBINE . $this->urlKey, '/') . '/.wpc-stale');
            $this->wpc_sweep_unwritten_combined_files();
            $this->write_no_content_excludes();
        }
        return $this->insert_combined_scripts($combined);
    }

    private function dependency_manifest_file()
    {
        return rtrim(WPS_IC_COMBINE . $this->urlKey, '/') . '/' . self::DEPENDENCY_MANIFEST;
    }

    private function read_dependency_manifest()
    {
        $stored = json_decode((string) @file_get_contents($this->dependency_manifest_file()), true);
        if (!is_array($stored) || !isset($stored['fp'], $stored['files'], $stored['excludes']) || !is_string($stored['fp'])
            || !is_array($stored['files']) || !is_array($stored['excludes'])) {
            return null;
        }
        return $stored;
    }

    private function write_dependency_manifest($fingerprint)
    {
        $json = json_encode(['fp' => $fingerprint, 'files' => array_values((array) $this->dependency_files), 'excludes' => array_values((array) $this->no_content_excludes)], JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($json)) {
            return;
        }
        $file = $this->dependency_manifest_file();
        $temp = $file . '.tmp.' . getmypid() . '.' . substr(md5(uniqid('', true)), 0, 8);
        if (wpc_fs_put($temp, $json) === false || !@rename($temp, $file)) {
            @unlink($temp);
        }
    }

    private function dependency_files_exist(array $files)
    {
        foreach ($files as $file) {
            if (!is_string($file) || strpos($file, self::DEPENDENCY_FILE_PREFIX) !== 0 || !is_file($this->combined_dir . $file)) {
                return false;
            }
        }
        return true;
    }

    private function input_fingerprint($html)
    {
        if ($this->combine_external) {
            return '';
        }
        $parts = [(int) (bool) current_user_can('manage_wpc_settings'), (int) $this->combine_inline_scripts, (string) $this->filesize_cap,
            md5(json_encode($this->all_excludes)), (int) $this->hmwpReplace, (string) $this->zone_name];
        preg_match_all(self::SCRIPT_PATTERN, $html, $tags);
        foreach ($tags[0] as $tag) {
            $parts[] = $tag;
            $src = $this->script_src($tag);
            if ($src !== null && !$this->url_key_class->is_external($src)) {
                $path = $this->local_path($src);
                $parts[] = $path !== '' && is_file($path) ? (int) @filesize($path) . ':' . (int) @filemtime($path) : '-';
            }
        }
        return hash('sha256', implode("\x00", $parts));
    }

    public function combine($section, $whole_page = false)
    {
        $html = $section[0];
        $sections = $whole_page ? $this->sections($html) : [$this->current_section => [[$html, 0]]];
        $moves = [];
        $scripts = [];
        foreach ($sections as $name => $matches) {
            foreach ($matches as $match) {
                list($part, $start) = $match;
                $end = $start + strrpos($part, '</');
                if (!$whole_page || $end < $start) {
                    $end = $start + strlen($part);
                }
                preg_match_all(self::SCRIPT_PATTERN, $part, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
                foreach ($tags as $tag) {
                    list($original, $at) = $tag[0];
                    $offset = $start + $at;
                    $body = $this->combine_body($original);
                    if ($body !== null) {
                        $scripts[$name][$offset] = [[$original, $offset], $body];
                        $moves[$offset] = [wps_ic_script_graph::PARSE, $end];
                    }
                }
            }
        }
        $protected = wps_ic_script_graph::for_request()->protected_tags($html, $moves);
        if ($whole_page && $protected !== []) {
            $this->dependency_files = [];
        }
        $tags = [];
        $edits = [];
        foreach ($sections as $name => $matches) {
            if ($whole_page) {
                $this->current_section = $name;
                $this->file_count = 1;
            }
            foreach (array_diff_key($scripts[$name] ?? [], $protected) as $offset => $script) {
                $tags[] = [$script[0]];
                $edits[$offset] = '';
                $this->append_script($script[1]);
            }
            if ($whole_page) {
                $this->write_file_and_next();
            }
        }
        return wps_ic_script_graph::replace_tags($html, $tags, $edits);
    }

    private function sections($html)
    {
        preg_match_all('/<head(.*?)<\/head>/si', $html, $head, PREG_OFFSET_CAPTURE);
        preg_match_all('/<\/head>(.*?)<\/body>/si', $html, $body, PREG_OFFSET_CAPTURE);
        return ['header' => $head[0], 'footer' => $body[0]];
    }

    private function script_src($tag)
    {
        preg_match('/<script(.*?)>/si', $tag, $opening);
        return preg_match('/src=["|\'](.*?)["|\']/si', $opening[0] ?? '', $src) ? str_replace(['src=', "'", '"'], '', $src[0]) : null;
    }

    public function script_combine_and_replace($tag)
    {
        $body = $this->combine_body($tag[0]);
        if ($body === null) {
            return $tag[0];
        }
        $this->append_script($body);
        return '';
    }

    private function combine_body($tag)
    {
        if (self::$excludes->strInArray($tag, $this->all_excludes) || current_user_can('manage_wpc_settings')) {
            return null;
        }
        $src = $this->script_src($tag);
        if ($src !== null) {
            $external = $this->url_key_class->is_external($src);
            if ($external && !$this->combine_external) {
                return null;
            }
            if ($this->reuse !== null && !$external) {
                $content = in_array($src, $this->reuse['excludes'], true) ? false : '/**/';
            } else {
                $content = $external ? $this->getRemoteContent($src) : $this->getLocalContent($src);
            }
            if (!$content) {
                $this->no_content_excludes[] = $src;
                return null;
            }
        } elseif ($this->combine_inline_scripts) {
            $src = 'Inline Script';
            $content = trim(preg_replace(['/\<script(.*?)\>/', '/<\/script>/'], '', $tag));
            if (strpos($content, '<') === 0 || strpos($content, '{') === 0) {
                $this->no_content_excludes[] = $tag;
                return null;
            }
        } else {
            return null;
        }

        return "/* SCRIPT : $src */" . PHP_EOL . preg_replace('/^[\pZ\pC]+|[\pZ\pC]+$/u', '', $content) . PHP_EOL;
    }

    private function append_script($body)
    {
        $this->current_file .= $body;
        if (mb_strlen($this->current_file, '8bit') >= $this->filesize_cap) {
            $this->write_file_and_next();
        }
    }

    public function replace($html)
    {
        $sections = $this->sections($html);
        $head = $sections['header'][0] ?? null;
        $body = $sections['footer'][0] ?? null;
        $headEnd = $head === null ? -1 : $head[1] + strripos($head[0], '</head>');
        $bodyEnd = $body === null ? -1 : $body[1] + strripos($body[0], '</body>');
        preg_match_all(self::SCRIPT_PATTERN, $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $moves = [];
        $edits = [];
        foreach ($tags as $tag) {
            list($original, $offset) = $tag[0];
            if ($this->remove_scripts([$original]) !== '') {
                continue;
            }
            $edits[$offset] = '';
            if (!self::$excludes->strInArray($original, $this->all_excludes)) {
                $moves[$offset] = [wps_ic_script_graph::PARSE, $offset < $headEnd ? $headEnd : ($bodyEnd >= 0 ? $bodyEnd : PHP_INT_MAX)];
            }
        }
        if (wps_ic_script_graph::for_request()->protected_tags($html, $moves) !== []) {
            return $this->build($html);
        }
        return $this->insert_combined_scripts(wps_ic_script_graph::replace_tags($html, $tags, $edits));
    }

    public function remove_scripts($tag)
    {
        $tag = $tag[0];
        if (self::$excludes->strInArray($tag, $this->no_content_excludes) || current_user_can('manage_wpc_settings')) {
            return $tag;
        }
        $src = $this->script_src($tag);
        if ($src === null ? !$this->combine_inline_scripts : (!$this->combine_external && $this->url_key_class->is_external($src))) {
            return $tag;
        }
        return '';
    }

    public function insert_combined_scripts($html)
    {
        $files = $this->dependency_files;
        if ($files === null) {
            $files = [];
            foreach (new \FilesystemIterator($this->combined_dir) as $file) {
                if (strpos($file->getFilename(), self::DEPENDENCY_FILE_PREFIX) !== 0) {
                    $files[] = $file->getFilename();
                }
            }
        }
        $header_links = '';
        $footer_links = '';
        foreach ($files as $file) {
            $link = '<script type="text/javascript" src="' . self::$rewrite->adjust_src_url($this->combined_url_base . $file) . '"></script>' . PHP_EOL;
            if (strpos($file, 'wps_header') !== false || strpos($file, self::DEPENDENCY_FILE_PREFIX . 'header_') === 0) {
                $header_links .= $link;
            } else {
                $footer_links .= $link;
            }
        }

        if ($this->hmwpReplace) {
            $table = $this->hmwp_table();
            foreach ($table['from'] as $key => $value) {
                if (!isset($table['to'][$key])) {
                    continue;
                }
                $replace = $table['to'][$key];
                $header_links = str_replace($value, $replace, $header_links);
                $footer_links = str_replace($value, $replace, $footer_links);
            }
        }

        $html = preg_replace('/<\/head>/', $header_links . '</head>', $html);
        return preg_replace('/<\/body>/', $footer_links . '</body>', $html);
    }

    // v7.10.659 — twin of combine_css::wpc_looks_like_html_doc (B1). A real script is never
    // an HTML DOCUMENT; match document markers near the start only, so JS with `<` in a string
    // or comparison is not misflagged.
    public function wpc_looks_like_html_doc($s)
    {
        if (!is_string($s) || $s === '') {
            return false;
        }
        // START-anchored: an error page BEGINS with the doctype or a document root tag; valid
        // JS/CSS never does. Matching those markers anywhere in the first 512 bytes would
        // misflag legitimate JS that carries `<body`/`<html` inside a string
        // (document.write("<body ...">), innerHTML assignments) — a common, real false positive.
        $head = strtolower(ltrim($s));
        return strncmp($head, '<!doctype html', 14) === 0
            || strncmp($head, '<html', 5) === 0
            || strncmp($head, '<head>', 6) === 0
            || strncmp($head, '<head ', 6) === 0
            || strncmp($head, '<body', 5) === 0;
    }

    public function getRemoteContent($url)
    {
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }

        $data = wp_remote_get($url, array('timeout' => (int) apply_filters('wpc_combine_fetch_timeout', 3)));


        if (is_wp_error($data)) {
            return false;
        }

        // v7.10.659 (B1 js_stub twin) — this path had NO response-code check at all, so a source
        // script fetched as a 404, or a server answering a missing .js with its HTML error
        // template at 200 (soft-404), was concatenated straight into the combined JS bundle,
        // where markup is a syntax error that breaks EVERY script on the page. Reject non-200
        // and any HTML-document response; the caller then leaves that script un-combined
        // (fail-open) rather than poisoning the bundle.
        if ((int) wp_remote_retrieve_response_code($data) !== 200) {
            return false;
        }
        $body = wp_remote_retrieve_body($data);
        $content_type = strtolower((string) wp_remote_retrieve_header($data, 'content-type'));
        if (strpos($content_type, 'text/html') !== false || $this->wpc_looks_like_html_doc($body)) {
            return false;
        }

        return $body;
    }

    public function getLocalContent($url)
    {
        $fullPath = $this->local_path($url);

        if ($fullPath === '' || !is_file($fullPath)) {
            return false;
        }

        $content = @file_get_contents($fullPath);

        if (!$content) {
            return false;
        }

        return $content;
    }

    private function local_path($url)
    {

        $tableBuilt = false;
        if ($this->hmwpReplace) {
            $table = $this->hmwp_table();
            $tableBuilt = $table['to'] !== [];

            foreach ($table['to'] as $key => $value) {
                if (!isset($table['from'][$key])) {
                    continue;
                }
                $replace = $table['from'][$key];
                $url = str_replace($value, $replace, $url);
            }
        }

        if (strpos($url, $this->zone_name) !== false) {
            preg_match('/a:(.*?)(\?|$)/', $url, $match);
            $url = $match[1];
        }


        //$url = preg_replace('/\?.*/', '', $url);

        //$path = wp_make_link_relative($url);
        //$path = ltrim($path, '/');


        if (strpos($url, '?') !== false) {
            $url = explode('?', $url);
            $url = $url[0];
        }

        if (strpos($url, 'http:') !== false || strpos($url, 'https:') !== false) {
            $path = wp_make_link_relative($url);
            $path = ltrim($path, '/');
        } else {
            $path = ltrim($url, '/');
        }

        if ($this->hmwpReplace && !$tableBuilt && apply_filters('wpc_corpus_hmwp_map', true)) {
            if ($this->hmwp_prefixes === null) {
                $this->hmwp_prefixes = wpc_hmwp_prefixes();
            }
            $path = ltrim(wpc_hmwp_real_path($path, site_url(), $this->hmwp_prefixes), '/');
        }

        $last_abspath = basename(ABSPATH);
        $first_path = explode('/', $path)[0];
        if ($last_abspath == $first_path) {
            $path = substr($path, strlen($first_path));
            $path = ltrim($path, '/');
        }

        $path = urldecode($path);
        return strtolower(substr($path, -3)) === '.js' ? (string) wpc_install_file_real(ABSPATH . $path) : '';
    }

    public function setup_dirs()
    {
        mkdir(WPS_IC_COMBINE . $this->urlKey . '/js', 0777, true);
    }

}
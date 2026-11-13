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
        $exists = is_dir($this->combined_dir);
        if ($exists) {
            $exists = (new \FilesystemIterator($this->combined_dir))->valid();
        }

        return $exists;
    }

    public function write_file_and_next()
    {
        if ($this->current_file != '') {
            $file_name = 'wps_' . $this->current_section . '_' . $this->file_count . '.js';
            wpc_fs_put($this->combined_dir . $file_name, $this->current_file);
            $this->wpc_written_files[] = $file_name;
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

            $html = $this->replace($html);
            return $html;
        }
        @unlink(rtrim(WPS_IC_COMBINE . $this->urlKey, '/') . '/.wpc-stale');

        $this->no_content_excludes = [];

        $this->current_file = '';
        $this->file_count = 1;

        $this->setup_dirs();

        $this->current_section = 'header';
        $html = preg_replace_callback('/<head(.*?)<\/head>/si', [$this, 'combine'], $html);

        $this->write_file_and_next();
        $this->current_section = 'footer';
        $this->file_count = 1;
        $html = preg_replace_callback('/<\/head>(.*?)<\/body>/si', [$this, 'combine'], $html);

        $this->write_file_and_next();
        $this->wpc_sweep_unwritten_combined_files();

        $this->write_no_content_excludes();
        $html = $this->insert_combined_scripts($html);

        return $html;
    }

    public function combine($html)
    {
        $html = $html[0];
        $html = preg_replace_callback('/<script\b[^>]*>(.*?)<\/script>/si', [$this, 'script_combine_and_replace'], $html);
        return $html;
    }

    public function script_combine_and_replace($tag)
    {
        $tag = $tag[0];
        $src = '';

        if (self::$excludes->strInArray($tag, $this->all_excludes) || current_user_can('manage_wpc_settings')) {
            return $tag;
            #return print_r(array($tag),true);
        }


        preg_match('/<script(.*?)>/si', $tag, $tag_start);
        $tag_start = $tag_start[0];
        $is_src_set = preg_match('/src=["|\'](.*?)["|\']/si', $tag_start, $src);

        #return print_r(array($src),true);

        if ($is_src_set == 1) {

            $src = str_replace('src=', '', $src);
            $src = str_replace(["'", '"'], "", $src);
            $src = $src[0];

            #return print_r(array($src,$this->url_key_class->is_external($src)),true);


            if (!$this->combine_external && $this->url_key_class->is_external($src)) {
                return $tag;
            } else if ($this->combine_external && $this->url_key_class->is_external($src)) {
                $content = $this->getRemoteContent($src);
            } else {
                $content = $this->getLocalContent($src);
            }


            if (!$content) {
                $this->no_content_excludes[] = $src;
                return $tag;
            }

        } else if ($this->combine_inline_scripts) {

            // TODO: Testing
            //return $tag;

            $src = 'Inline Script';
            $content = $tag;
            $content = preg_replace('/<script(.*?)>/', '', $content);
            $content = preg_replace('/<\/script>/', '', $content);
            $content = trim($content);
            if (strpos($content, '<') === 0 || strpos($content, '{') === 0) {
                $this->no_content_excludes[] = $tag;
                return $tag;
            }
        } else {
            return $tag;
        }


        $content = preg_replace('/^[\pZ\pC]+|[\pZ\pC]+$/u', '', $content);

        $this->current_file .= "/* SCRIPT : $src */" . PHP_EOL;
        $this->current_file .= $content . PHP_EOL;

        if (mb_strlen($this->current_file, '8bit') >= $this->filesize_cap) {
            $this->write_file_and_next();
        }

        return '';
    }

    public function replace($html)
    {

        $html = preg_replace_callback('/<script\b[^>]*>(.*?)<\/script>/si', [$this, 'remove_scripts'], $html);
        $html = $this->insert_combined_scripts($html);

        return $html;
    }

    public function remove_scripts($tag)
    {
        $tag = $tag[0];
        $src = '';

        if (self::$excludes->strInArray($tag, $this->all_excludes) || current_user_can('manage_wpc_settings')) {
            #return $tag;
            #return print_r(array($tag),true);
        }

        if (self::$excludes->strInArray($tag, $this->no_content_excludes) || current_user_can('manage_wpc_settings')) {

            return $tag;
        }


        preg_match('/<script(.*?)>/si', $tag, $tag_start);
        $tag_start = $tag_start[0];
        $is_src_set = preg_match('/src=["|\'](.*?)["|\']/si', $tag_start, $src);

        #return print_r(array($src),true);

        if ($is_src_set == 1) {

            $src = str_replace('src=', '', $src);
            $src = str_replace(["'", '"'], "", $src);
            $src = $src[0];

            #return print_r(array($src,$this->url_key_class->is_external($src)),true);


            if (!$this->combine_external && $this->url_key_class->is_external($src)) {
                return $tag;
            }

        } else if ($this->combine_inline_scripts) {

            // TODO: Testing
            //return $tag;

            $src = 'Inline Script';
            $content = $tag;
            $content = preg_replace('/<script(.*?)>/', '', $content);
            $content = preg_replace('/<\/script>/', '', $content);
        } else {
            return $tag;
        }


        return '';
    }

    public function insert_combined_scripts($html)
    {

        $combined_files = new \FilesystemIterator($this->combined_dir);
        $header_links = '';
        $footer_links = '';

        foreach ($combined_files as $file) {
            $url = $this->combined_url_base . basename($file);

            if (strpos($file, 'wps_header') !== false) {
                $header_links .= '<script type="text/javascript" src="' . self::$rewrite->adjust_src_url($url) . '"></script>' . PHP_EOL;
            } else {
                $footer_links .= '<script type="text/javascript" src="' . self::$rewrite->adjust_src_url($url) . '"></script>' . PHP_EOL;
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
        //$html = preg_replace( '/<head>/', '<head>' . $header_links, $html );
        //footer
        $html = preg_replace('/<\/body>/', $footer_links . '</body>', $html);

        return $html;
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
        $fullPath = strtolower(substr($path, -3)) === '.js' ? wpc_install_file_real(ABSPATH . $path) : '';

        if ($fullPath === '' || !is_file($fullPath)) {
            return false;
        }

        $content = @file_get_contents($fullPath);

        if (!$content) {
            return false;
        }

        return $content;
    }

    public function setup_dirs()
    {
        mkdir(WPS_IC_COMBINE . $this->urlKey . '/js', 0777, true);
    }

}
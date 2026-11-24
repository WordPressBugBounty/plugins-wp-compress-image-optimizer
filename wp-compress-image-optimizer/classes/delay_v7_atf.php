<?php
/** One data-driven rule: measured renderers retain their declared dependency closure and inline companions. */
trait WpcDelayV7Atf
{
    protected $wpc_v7_widget_ids = [];

    /** Same ordered deferred lane as v6's menu-live tags, with its own marker and no priority hint. */
    public static function wpc_v7_widget_tag(array $attributes, $content = '')
    {
        $type = strtolower(trim((string) ($attributes['type'] ?? '')));
        if ($type !== '' && !in_array($type, ['text/javascript', 'application/javascript'], true)) { return null; }
        $attrs = '';
        foreach ($attributes as $name => $value) {
            $name = strtolower((string) $name);
            if (!preg_match('/^[a-z][\w:-]*$/', $name) || in_array($name, ['src', 'type', 'defer', 'async', 'priorityrun', 'data-wpc-v7-atf'], true)) { continue; }
            $attrs .= $value === true ? ' ' . $name : ' ' . $name . '="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8', false) . '"';
        }
        $src = (string) ($attributes['src'] ?? '');
        if ($src === '') {
            if ($content === '') { return null; }
            $src = 'data:text/javascript;charset=utf-8;base64,' . base64_encode(wpc_csp_carrier_body((string) $content));
            $attrs .= wpc_csp_carrier_attr();
        }
        return '<script' . $attrs . ' defer src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8', false) . '" data-wpc-v7-atf="1"></script>';
    }

    /** Pure planner, also used by the offline capture harness. No fetching or executing script bodies. */
    public static function wpc_v7_widget_plan(array $scripts, $manifest, array $registered)
    {
        $byId = [];
        $bases = [];
        foreach ($scripts as $script) {
            $id = (string) ($script['id'] ?? '');
            if ($id === '') { continue; }
            $byId[$id] = $script;
            if (!empty($script['src'])) {
                $base = strtolower(basename((string) parse_url($script['src'], PHP_URL_PATH)));
                $bases[$base][$id] = true;
            }
        }
        $keep = [];
        foreach (self::wpc_manifest_keep_entries($manifest) as $entry) {
            $key = $entry[1];
            foreach ($byId as $id => $script) {
                $src = (string) ($script['src'] ?? '');
                $path = (string) parse_url($src, PHP_URL_PATH);
                $base = strtolower(basename($path));
                $matches = $key === $id
                    || (strpos($key, '/') !== false && $path !== '' && (string) parse_url($key, PHP_URL_PATH) === $path)
                    || ($src !== '' && strtolower($key) === $base && count($bases[$base] ?? []) === 1);
                if (!$matches || !preg_match('/^(.+)-js$/', $id, $match)) { continue; }
                $stack = [$match[1]];
                $seen = [];
                $valid = true;
                while ($stack && count($seen) < 200) {
                    $handle = array_pop($stack);
                    if (isset($seen[$handle])) { continue; }
                    if (!array_key_exists($handle, $registered)) { $valid = false; break; }
                    $seen[$handle] = true;
                    $node = $byId[$handle . '-js'] ?? [];
                    if (!empty($node['blocked'])) { $valid = false; break; }
                    $type = strtolower(trim((string) ($node['type'] ?? '')));
                    // Consent/optimizer-owned inert types and modules retain their owner and lane.
                    if ($type !== '' && !in_array($type, ['text/javascript', 'application/javascript'], true)) { $valid = false; break; }
                    foreach ((array) $registered[$handle] as $dep) {
                        if (!is_string($dep) || $dep === '') { $valid = false; break 2; }
                        if (!isset($seen[$dep])) { $stack[] = $dep; }
                    }
                }
                if ($stack) { $valid = false; }
                foreach ($seen as $handle => $_) {
                    foreach (['-js-before', '-js-after', '-js-extra'] as $suffix) {
                        $companion = $byId[$handle . $suffix] ?? [];
                        if (!empty($companion['blocked'])) { $valid = false; }
                        $type = strtolower(trim((string) ($companion['type'] ?? '')));
                        if ($type !== '' && !in_array($type, ['text/javascript', 'application/javascript'], true)) { $valid = false; }
                    }
                }
                if (!$valid) { continue; }
                foreach ($seen as $handle => $_) {
                    foreach (['-js', '-js-before', '-js-after', '-js-extra'] as $suffix) {
                        if (isset($byId[$handle . $suffix])) { $keep[$handle . $suffix] = true; }
                    }
                }
            }
        }
        return array_keys($keep);
    }

    protected function wpc_v7_prepare_widgets($html, $manifest)
    {
        $this->wpc_v7_widget_ids = [];
        $flags = self::wpc_v7_runtime_flags();
        if (empty($flags['atfWidgets']) || !is_array($manifest)) { return; }
        if (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_csp_refuses_data_scripts') && wps_cdn_rewrite::wpc_csp_refuses_data_scripts((string) $html)) { return; }
        $scripts = [];
        if (preg_match_all('/<script\b[^>]*>(.*?)<\/script>/is', $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $attrs = $this->parse_script_attributes($match[0]);
                $src = html_entity_decode((string) ($attrs['src'] ?? ''));
                $blocked = !empty($this->userForceDelay)
                    && ($this->checkKeyword($src, $this->userForceDelay) || $this->checkKeyword($match[1], $this->userForceDelay));
                // Author opt-out (data-nodefer and friends) wins over the widget lane.
                if (function_exists('wpc_script_opted_out') && wpc_script_opted_out($attrs)) { $blocked = true; }
                if ($src !== '') {
                    $blocked = $blocked || (!empty($this->wpc_src_force_delay) && $this->checkKeyword(strtolower($src), $this->wpc_src_force_delay))
                        || (!empty($this->wpc_lane_force_delay) && $this->checkKeyword(strtolower($src), $this->wpc_lane_force_delay));
                    if (stripos($src, 'jquery') !== false && !$this->wpc_fdj_off && apply_filters('wpc_force_delay_jquery', self::wpc_force_delay_on('jquery'))) { $blocked = true; }
                    if ($this->wpc_fdj_holds($attrs)) { $blocked = true; }
                    if (preg_match('/recaptcha|hcaptcha|turnstile|challenges\.cloudflare/i', $src)
                        && apply_filters('wpc_force_delay_captcha', self::wpc_force_delay_on('captcha'))) { $blocked = true; }
                }
                $scripts[] = ['id' => (string) ($attrs['id'] ?? ''), 'src' => $src, 'type' => (string) ($attrs['type'] ?? ''), 'blocked' => $blocked];
            }
        }
        $deps = [];
        foreach ((array) ($GLOBALS['wp_scripts']->registered ?? []) as $handle => $script) {
            $deps[$handle] = (array) ($script->deps ?? []);
        }
        $this->wpc_v7_widget_ids = array_fill_keys(self::wpc_v7_widget_plan($scripts, $manifest, $deps), true);
    }
}

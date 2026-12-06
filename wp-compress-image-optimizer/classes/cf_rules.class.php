<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/cf_rules.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (is_file(__DIR__ . '/../addons/cache/wpc-shim.php')) {
    include __DIR__ . '/../addons/cache/wpc-shim.php';
}
















class wps_ic_cf_rules
{
    const OPTION_CONVERGED = 'wpc_cf_rules_converged';
    const WAIT_TRANSIENT = 'wpc_cf_rules_converge_wait';
    const WAIT_SKIP_TRANSIENT = 'wpc_cf_skip_converge_wait';
    const AUDIT_OPTION = 'wpc_cf_audit';
    const AUDIT_EVENT = 'wpc_cf_audit';
    const AUDIT_TRIES = 3;
    const IP_ALLOW_OPTION = 'wpc_cf_ip_allow';
    const EGRESS_OPTION = 'wpc_crit_egress_ips';
    const EGRESS_URL = 'https://crit-push.zapwp.net/v1/egress-ips';
    const IP_ALLOW_DUE = 72000;
    const ROTATE_UNSYNCED_CAP = 3;
    const REF_BROWSER_TTL_MEDIA = 'wpc-browser-ttl-media';
    const REF_BROWSER_TTL_STATIC = 'wpc-browser-ttl-static';
    private const DESCRIPTION_BYPASS = '[DO NOT EDIT] Bypass cache for admin/login/commerce';
    private const DESCRIPTION_STATIC = '[DO NOT EDIT] Static assets cache';
    private const DESCRIPTION_HOMEPAGE = '[DO NOT EDIT] Homepage HTML cache';
    private const DESCRIPTION_FULLHTML = '[DO NOT EDIT] Full HTML cache';
    private const DESCRIPTION_ROBOTS = '[DO NOT EDIT] Robots + sitemap edge cache';
    private const DESCRIPTION_BROWSER_TTL_MEDIA = 'WPC Browser TTL Media [DO NOT EDIT]';
    private const DESCRIPTION_BROWSER_TTL_STATIC = 'WPC Browser TTL Static [DO NOT EDIT]';

    




    const SKIP_KEY = 'wpc-origin-bypass';
    const SKIP_DESCRIPTION = 'Optimizer Bypass [DO NOT EDIT]';
    
    const SKIP_TOKEN_SLOT = '{bypass-token}';
    const SKIP_PHASES = ['http_request_firewall_managed', 'http_ratelimit', 'http_request_sbfm'];

    
    const EDGE_MODES = ['off', 'home', 'all'];

    
    const QUERY_BYPASS = 'lower(http.request.uri.query) contains "nocache=" or lower(http.request.uri.query) contains "no-cache=" or lower(http.request.uri.query) contains "wc-ajax=" or lower(http.request.uri.query) contains "add-to-cart=" or lower(http.request.uri.query) contains "edd_action=" or lower(http.request.uri.query) contains "preview=" or lower(http.request.uri.query) contains "currency=" or lower(http.request.uri.query) contains "wc-api="';

    
    const COOKIE_BYPASS = 'http.cookie contains "wordpress_logged_in_" or http.cookie contains "wordpress_sec_" or http.cookie contains "wp-postpass_" or http.cookie contains "woocommerce_cart_hash" or http.cookie contains "woocommerce_items_in_cart" or http.cookie contains "wp_woocommerce_session_" or http.cookie contains "wp_woocs_session_" or http.cookie contains "edd_"'
        . ' or http.cookie contains "comment_author_"';

    const PATH_BYPASS = 'starts_with(http.request.uri.path, "/wp-admin")'
        . ' or http.request.uri.path contains "/wp-login.php"'
        . ' or http.request.uri.path contains "/wp-cron.php"'
        . ' or http.request.uri.path contains "/xmlrpc.php"'
        . ' or http.request.uri.path eq "/wp-json" or starts_with(http.request.uri.path, "/wp-json/")'
        . ' or http.request.uri.path contains "/admin-ajax.php"'
        . ' or http.request.uri.path eq "/cart" or http.request.uri.path contains "/cart/"'
        . ' or http.request.uri.path eq "/checkout" or http.request.uri.path contains "/checkout/"'
        . ' or http.request.uri.path contains "/wc-api/" or http.request.uri.path contains "/my-account"';

    const AUTHORIZATION_BYPASS = 'any(http.request.headers["authorization"][*] ne "") or any(http.request.headers["authorization"][*] eq "")';

    
    public static function hosts()
    {
        $host = (string) parse_url(get_site_url(), PHP_URL_HOST);
        if ($host === '') {
            return [];
        }
        return strpos($host, 'www.') === 0 ? [$host, substr($host, 4)] : [$host, 'www.' . $host];
    }

    public static function purge_hosts($zoneId)
    {
        $hosts = self::hosts();
        if ($hosts === [] || !defined('WPS_IC_CF_CNAME')) {
            return $hosts;
        }

        $cname = get_option(WPS_IC_CF_CNAME);
        $cname = is_string($cname) ? strtolower(trim($cname)) : '';
        $cf = get_option(WPS_IC_CF);
        if ($cname === '' || !is_array($cf) || ($cf['zone'] ?? '') !== (string) $zoneId
            || !is_string($cf['zoneName'] ?? null)) {
            return $hosts;
        }

        $zone = strtolower(trim($cf['zoneName']));
        if ($zone !== '' && ($cname === $zone || substr($cname, -strlen($zone) - 1) === '.' . $zone)
            && filter_var($cname, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            && !in_array($cname, array_map('strtolower', $hosts), true)) {
            $hosts[] = $cname;
        }
        return $hosts;
    }

    private static function host_list()
    {
        return implode(' ', array_map(function ($host) { return '"' . $host . '"'; }, self::hosts()));
    }

    private static function combined_mode()
    {
        return wpc_cf_deploy_combined();
    }

    




    public static function edge_mode($value, $keep = 'off')
    {
        if (is_scalar($value) && ((string) $value === '' || (string) $value === '0')) {
            return 'off';
        }
        if (is_string($value) && in_array($value, self::EDGE_MODES, true)) {
            return $value;
        }
        return (is_string($keep) && in_array($keep, self::EDGE_MODES, true)) ? $keep : 'off';
    }

    



    public static function edge_value_kept($value)
    {
        if (is_int($value)) {
            $value = (string) $value;
        }
        return is_string($value) && $value !== '0' && !in_array($value, self::EDGE_MODES, true) && preg_match('/^[A-Za-z0-9_.-]{1,32}$/', $value) === 1;
    }

    



    public static function edge_mode_saved($value, $stored = 'off')
    {
        if (is_int($stored)) {
            $stored = (string) $stored;
        }
        if (is_string($value) && $value === $stored && self::edge_value_kept($stored)) {
            return $stored;
        }
        return self::edge_mode($value, $stored);
    }

    




    private static function panel_settings()
    {
        $cf = get_option(WPS_IC_CF);
        if (!is_array($cf) || !isset($cf['settings']) || !is_array($cf['settings'])) {
            return ['assets' => true, 'edge-cache' => 'all'];
        }
        $settings = $cf['settings'];
        $edge = isset($settings['edge-cache']) ? (string) $settings['edge-cache'] : 'all';
        if ($edge === '' || $edge === '0') {
            $edge = 'off';
        }
        return ['assets' => (string) ($settings['assets'] ?? '1') !== '0', 'edge-cache' => $edge];
    }

    
    
    

    public static function private_request_expression()
    {
        return '(' . self::PATH_BYPASS . ') or (' . self::COOKIE_BYPASS . ') or (' . self::QUERY_BYPASS . ') or (' . self::AUTHORIZATION_BYPASS . ')';
    }

    public static function owned_definitions()
    {
        return [
            WPC_BYPASS_RULE_REF => [self::DESCRIPTION_BYPASS],
            WPC_STATIC_RULE_REF => [self::DESCRIPTION_STATIC, '[DO NOT EDIT] Static asset TTL'],
            WPC_HOMEPAGE_RULE_REF => [self::DESCRIPTION_HOMEPAGE],
            WPC_FULLHTML_RULE_REF => [self::DESCRIPTION_FULLHTML],
            WPC_ROBOTS_RULE_REF => [self::DESCRIPTION_ROBOTS],
            self::REF_BROWSER_TTL_MEDIA => [self::DESCRIPTION_BROWSER_TTL_MEDIA],
            self::REF_BROWSER_TTL_STATIC => [self::DESCRIPTION_BROWSER_TTL_STATIC],
        ];
    }

    public static function bypass_rule()
    {
        return ['ref' => WPC_BYPASS_RULE_REF, 'action' => 'set_cache_settings', 'description' => self::DESCRIPTION_BYPASS, 'enabled' => true,
            'expression' => '(http.host in {' . self::host_list() . '}) and ((http.request.method ne "GET" and http.request.method ne "HEAD") or (' . self::private_request_expression() . '))',
            'action_parameters' => ['cache' => false]];
    }

    




    public static function static_assets_rule()
    {
        return ['ref' => WPC_STATIC_RULE_REF, 'action' => 'set_cache_settings', 'description' => self::DESCRIPTION_STATIC, 'enabled' => true,
            'expression' => '(http.host in {' . self::host_list() . '}) and (http.request.method in {"GET" "HEAD"}) and not (' . self::private_request_expression() . ')'
                . ' and lower(http.request.uri.path.extension) in {"css" "js" "mjs" "json" "map" "jpg" "jpeg" "png" "gif" "webp" "avif" "svg" "ico" "ttf" "otf" "woff" "woff2" "eot" "mp4" "webm" "ogg"} and not starts_with(http.request.uri.path, "/cdn-cgi/")',
            'action_parameters' => ['cache' => true, 'edge_ttl' => ['mode' => 'respect_origin'],
                'browser_ttl' => ['mode' => 'override_origin', 'default' => (int) apply_filters('wpc_cf_static_browser_ttl', 31536000)],
                'cache_key' => ['ignore_query_strings_order' => true]]];
    }

    




    public static function robots_rule()
    {
        return ['ref' => WPC_ROBOTS_RULE_REF, 'action' => 'set_cache_settings', 'description' => self::DESCRIPTION_ROBOTS, 'enabled' => true,
            'expression' => '(http.host in {' . self::host_list() . '}) and (http.request.method in {"GET" "HEAD"}) and not (' . self::private_request_expression() . ')'
                . ' and (http.request.uri.path eq "/robots.txt" or ends_with(http.request.uri.path, "sitemap.xml") or ends_with(http.request.uri.path, "sitemap_index.xml"))',
            'action_parameters' => ['cache' => true,
                'edge_ttl' => ['mode' => 'override_origin', 'default' => (int) apply_filters('wpc_cf_robots_edge_ttl', 3600)],
                'browser_ttl' => ['mode' => 'respect_origin']]];
    }

    









    private static function html_action_parameters()
    {
        $params = ['cache' => true, 'edge_ttl' => ['mode' => 'respect_origin'], 'browser_ttl' => ['mode' => 'respect_origin'],
            'serve_stale' => ['disable_stale_while_updating' => false]];
        if (!self::combined_mode()) {
            $params['cache_key'] = ['cache_by_device_type' => true, 'ignore_query_strings_order' => true];
        }
        return $params;
    }

    public static function homepage_html_rule()
    {
        return ['ref' => WPC_HOMEPAGE_RULE_REF, 'action' => 'set_cache_settings', 'description' => self::DESCRIPTION_HOMEPAGE, 'enabled' => true,
            'expression' => '(http.host in {' . self::host_list() . '}) and (http.request.method in {"GET" "HEAD"}) and not (' . self::private_request_expression() . ')'
                . ' and http.request.uri.path eq "/" and not starts_with(http.request.uri.path, "/cdn-cgi/")',
            'action_parameters' => self::html_action_parameters()];
    }

    public static function full_html_rule()
    {
        return ['ref' => WPC_FULLHTML_RULE_REF, 'action' => 'set_cache_settings', 'description' => self::DESCRIPTION_FULLHTML, 'enabled' => true,
            'expression' => '(http.host in {' . self::host_list() . '}) and (http.request.method in {"GET" "HEAD"}) and not (' . self::private_request_expression() . ')'
                . ' and not starts_with(http.request.uri.path, "/cdn-cgi/") and (http.request.uri.path.extension eq "" or lower(http.request.uri.path.extension) in {"html" "htm" "xhtml"})',
            'action_parameters' => self::html_action_parameters()];
    }

    




    public static function browser_ttl_rules()
    {
        return [
            self::REF_BROWSER_TTL_MEDIA => ['ref' => self::REF_BROWSER_TTL_MEDIA, 'action' => 'set_cache_settings', 'description' => self::DESCRIPTION_BROWSER_TTL_MEDIA, 'enabled' => true,
                'expression' => '(http.host in {' . self::host_list() . '}) and http.request.uri.path.extension in {"jpg" "jpeg" "png" "gif" "svg" "webp" "avif" "ico" "woff" "woff2" "ttf" "otf"}',
                'action_parameters' => ['browser_ttl' => ['mode' => 'override_origin', 'default' => 31536000]]],
            self::REF_BROWSER_TTL_STATIC => ['ref' => self::REF_BROWSER_TTL_STATIC, 'action' => 'set_cache_settings', 'description' => self::DESCRIPTION_BROWSER_TTL_STATIC, 'enabled' => true,
                'expression' => '(http.host in {' . self::host_list() . '}) and http.request.uri.path.extension in {"css" "js"}',
                'action_parameters' => ['browser_ttl' => ['mode' => 'override_origin', 'default' => 604800]]],
        ];
    }

    public static function skip_expression($token)
    {
        return 'any(http.request.headers["x-origin-auth"][*] == "' . $token . '")';
    }

    











    public static function skip_rule()
    {
        return ['action' => 'skip', 'description' => self::SKIP_DESCRIPTION, 'enabled' => true,
            'expression' => self::skip_expression(self::SKIP_TOKEN_SLOT),
            'action_parameters' => ['products' => ['zoneLockdown', 'uaBlock', 'bic', 'hot', 'securityLevel', 'rateLimit', 'waf'],
                'phases' => self::SKIP_PHASES, 'ruleset' => 'current']];
    }

    









    public static function desired($zoneId)
    {
        $panel = self::panel_settings();
        $htmlRef = '';
        if ($panel['edge-cache'] === 'all') {
            $htmlRef = WPC_FULLHTML_RULE_REF;
        } elseif ($panel['edge-cache'] === 'home') {
            $htmlRef = WPC_HOMEPAGE_RULE_REF;
        }
        if ($htmlRef !== '' && !(apply_filters('wpc_cf_html_respect_origin', true) && apply_filters('wpc_cf_html_ensure_rules', true))) {
            $htmlRef = '';
        }

        $set = [];
        if ($panel['assets'] || $htmlRef !== '') {
            $set[WPC_BYPASS_RULE_REF] = self::bypass_rule();
        }
        if ($panel['assets']) {
            $set[WPC_STATIC_RULE_REF] = self::static_assets_rule();
        }
        if ($htmlRef === WPC_FULLHTML_RULE_REF) {
            $set[WPC_FULLHTML_RULE_REF] = self::full_html_rule();
        } elseif ($htmlRef === WPC_HOMEPAGE_RULE_REF) {
            $set[WPC_HOMEPAGE_RULE_REF] = self::homepage_html_rule();
        }
        if (apply_filters('wpc_cf_browser_ttl', true)) {
            $set += self::browser_ttl_rules();
            if (self::static_covers_media($set)) {
                unset($set[self::REF_BROWSER_TTL_MEDIA]);
            }
        }
        if (apply_filters('wpc_cf_robots_rule', true)) {
            $set[WPC_ROBOTS_RULE_REF] = self::robots_rule();
        }
        $set[self::SKIP_KEY] = self::skip_rule();
        return $set;
    }

    
    public static function fingerprint($zoneId)
    {
        $set = self::desired($zoneId);
        $retire = array_keys(self::switched_off_rules($set));
        if ($retire !== []) {
            sort($retire);
            $set['~retire'] = $retire;
        }
        self::ksort_deep($set);
        return sha1((string) wp_json_encode($set));
    }

    private static function ksort_deep(&$value)
    {
        if (!is_array($value)) {
            return;
        }
        ksort($value);
        foreach ($value as &$child) {
            self::ksort_deep($child);
        }
        unset($child);
    }

    




    public static function needs_converge($zoneId)
    {
        $record = get_option(self::OPTION_CONVERGED);
        if (!is_array($record) || (string) ($record['zone'] ?? '') !== (string) $zoneId) {
            return true;
        }
        return (string) ($record['fp'] ?? '') !== self::fingerprint($zoneId);
    }

    

    




    private static function governed_keys(array $desired)
    {
        $keys = array_keys($desired['action_parameters']);
        if (in_array($desired['ref'], [WPC_HOMEPAGE_RULE_REF, WPC_FULLHTML_RULE_REF], true) && !in_array('cache_key', $keys, true)) {
            $keys[] = 'cache_key';
        }
        return $keys;
    }

    




    private static function find_deployed(array $deployed, array $desired)
    {
        foreach ($deployed as $rule) {
            if (isset($rule['ref']) && $rule['ref'] === $desired['ref']) { return $rule; }
        }
        $legacy = null;
        foreach ($deployed as $rule) {
            if (self::matches_cache_rule_description($rule, $desired) && self::cache_rule_covers_site($rule)) {
                if ($rule['description'] === $desired['description']) { return $rule; }
                $legacy = $legacy ?? $rule;
            }
        }
        return $legacy;
    }

    private static function matches_cache_rule_description(array $rule, array $definition)
    {
        $ref = $rule['ref'] ?? '';
        $usesDefaultRef = $ref === '' || (!empty($rule['id']) && $ref === $rule['id']);
        $description = $rule['description'] ?? '';
        return $usesDefaultRef && ($description === $definition['description']
            || ($definition['ref'] === self::REF_BROWSER_TTL_MEDIA
                && in_array($description, ['WPC Browser TTL', 'WPC Browser TTL [DO NOT EDIT]'], true)));
    }

    private static function cache_rule_covers_site(array $rule)
    {
        $hosts = self::expression_hosts($rule['expression'] ?? '');
        return $hosts === [] || array_intersect($hosts, self::hosts()) !== [];
    }

    private static function removable_cache_rules(array $deployed, array $definition, $keepId = null)
    {
        $copies = [];
        foreach ($deployed as $rule) {
            if (empty($rule['id']) || $rule['id'] === $keepId) {
                continue;
            }
            if ((($rule['ref'] ?? '') === $definition['ref'] || self::matches_cache_rule_description($rule, $definition))
                && self::cache_rule_covers_site($rule)) {
                $copies[] = $rule;
            }
        }
        return $copies;
    }

    
    private static function expression_hosts($expression)
    {
        if (!preg_match('/http\.host in \{([^}]*)\}/', (string) $expression, $m)) {
            return [];
        }
        preg_match_all('/"([^"]+)"/', $m[1], $hosts);
        return $hosts[1];
    }

    
    private static function with_hosts($expression, array $hosts)
    {
        $list = implode(' ', array_map(function ($host) { return '"' . $host . '"'; }, $hosts));
        return preg_replace('/http\.host in \{[^}]*\}/', 'http.host in {' . $list . '}', (string) $expression, 1);
    }

    






    private static function expression_ok(array $deployed, array $desired)
    {
        $expr = (string) ($deployed['expression'] ?? '');
        if (strpos($desired['expression'], 'http.host in {') === false) {
            return $expr === $desired['expression'];
        }
        $deployedHosts = self::expression_hosts($expr);
        foreach (self::hosts() as $host) {
            if (!in_array($host, $deployedHosts, true)) { return false; }
        }
        return self::with_hosts($desired['expression'], $deployedHosts) === $expr;
    }

    private static function parameters_ok(array $deployed, array $desired)
    {
        $ap = isset($deployed['action_parameters']) && is_array($deployed['action_parameters']) ? $deployed['action_parameters'] : [];
        foreach (self::governed_keys($desired) as $k) {
            $want = $desired['action_parameters'][$k] ?? null;
            $have = $ap[$k] ?? null;
            if ($k === 'cache_key') {
                if ($want === null) {
                    if (!empty($have)) { return false; }
                    continue;
                }
                
                foreach ((array) $want as $flag => $v) { if (($have[$flag] ?? null) != $v) { return false; } }
                if (!isset($want['cache_by_device_type']) && !empty($have['cache_by_device_type'])) { return false; }
                continue;
            }
            if ($want != $have) { return false; }
        }
        return !empty($deployed['enabled']) === !empty($desired['enabled']);
    }

    




    private static function patch_body(array $rule, array $desired, $expressionOk)
    {
        $patch = $rule;
        if (!$expressionOk) {
            $patch['expression'] = $desired['expression'];
            if (strpos($desired['expression'], 'http.host in {') !== false) {
                $hosts = array_values(array_unique(array_merge(self::expression_hosts($rule['expression'] ?? ''), self::hosts())));
                $patch['expression'] = self::with_hosts($desired['expression'], $hosts);
            }
        }
        $patch['enabled'] = $desired['enabled'];
        $patch['action_parameters'] = is_array($rule['action_parameters'] ?? null) ? $rule['action_parameters'] : [];
        foreach (self::governed_keys($desired) as $k) {
            if (isset($desired['action_parameters'][$k])) {
                $patch['action_parameters'][$k] = $desired['action_parameters'][$k];
            } else {
                unset($patch['action_parameters'][$k]);
            }
        }
        unset($patch['last_updated'], $patch['version']);
        return $patch;
    }

    



    private static function other_mode_html_rule(array $desiredSet)
    {
        if (isset($desiredSet[WPC_FULLHTML_RULE_REF])) { return self::homepage_html_rule(); }
        if (isset($desiredSet[WPC_HOMEPAGE_RULE_REF])) { return self::full_html_rule(); }
        return null;
    }

    private static function static_covers_media(array $desiredSet)
    {
        return ($desiredSet[WPC_STATIC_RULE_REF]['action_parameters']['browser_ttl']['default'] ?? null) === 31536000;
    }

    private static function switched_off_rules(array $desiredSet)
    {
        $panel = self::panel_settings();
        $off = [];
        $htmlSelected = $panel['edge-cache'] !== 'off';
        if (!$panel['assets'] && !isset($desiredSet[WPC_STATIC_RULE_REF])) {
            $off[WPC_STATIC_RULE_REF] = self::static_assets_rule();
        }
        if (!$htmlSelected) {
            $off[WPC_FULLHTML_RULE_REF] = self::full_html_rule();
            $off[WPC_HOMEPAGE_RULE_REF] = self::homepage_html_rule();
        }
        if (!$panel['assets'] && !$htmlSelected && !isset($desiredSet[WPC_BYPASS_RULE_REF])) {
            $off[WPC_BYPASS_RULE_REF] = self::bypass_rule();
        }
        if (self::static_covers_media($desiredSet)) {
            $off[self::REF_BROWSER_TTL_MEDIA] = self::browser_ttl_rules()[self::REF_BROWSER_TTL_MEDIA];
        }
        return $off;
    }

    




    public static function apply_panel_result($result, array $stored, $newAssets, $newEdgeCache, $sdk)
    {
        $out = ['settings' => $stored, 'errors' => [], 'failed' => false];
        if (!is_array($result)) {
            $out['failed'] = true;
            $why = is_wp_error($result) ? $result->get_error_message() : 'no answer';
            $out['errors'][] = sprintf('Cloudflare settings: the change was not applied, your previous settings are kept (%s)', $why);
            return $out;
        }
        $checks = [
            'static' => ['Static Assets', 'Zone - Cache Rules - Edit', 'assets', $newAssets],
            'homepage' => ['Homepage Cache', 'Zone - Cache Rules - Edit', 'edge-cache', $newEdgeCache],
            'fullhtml' => ['Full HTML Cache', 'Zone - Cache Rules - Edit', 'edge-cache', $newEdgeCache],
            'tiered_cache' => ['Tiered Cache', 'Zone - Zone Settings - Edit', '', null],
        ];
        foreach ($checks as $key => $c) {
            if (isset($result[$key]) && is_wp_error($result[$key])) {
                $formatted = $sdk->formatError($result[$key], $c[0], $c[1]);
                if ($formatted) {
                    $out['errors'][] = $formatted;
                }
            } elseif ($c[2] !== '') {
                $out['settings'][$c[2]] = $c[3];
            }
        }
        return $out;
    }

    






    private static function remove_other_mode_rule($sdk, $zoneId, array $leftover, $ref)
    {
        $deployedHosts = self::expression_hosts($leftover['expression'] ?? '');
        $remainingHosts = array_values(array_diff($deployedHosts, self::hosts()));
        if ($deployedHosts !== [] && count($remainingHosts) === count($deployedHosts)) {
            return null;
        }
        if ($remainingHosts === []) {
            return ['deleted', $sdk->deleteCacheRule($zoneId, $leftover['id'], $ref)];
        }
        $patch = $leftover;
        $patch['expression'] = self::with_hosts($leftover['expression'], $remainingHosts);
        unset($patch['last_updated'], $patch['version']);
        return ['hosts-removed', $sdk->patchCacheRule($zoneId, $leftover['id'], $patch)];
    }

    private static function wait_ttl($openUntil, $failed, $refused)
    {
        return $openUntil > time() && $refused > 0 && $failed === $refused ? max(1, $openUntil - time()) : HOUR_IN_SECONDS;
    }

    
    private static function write_ok($resp)
    {
        return !is_wp_error($resp) && (!is_array($resp) || !array_key_exists('success', $resp) || $resp['success']);
    }

    








    public static function converge($zoneId, $reason)
    {
        $t0 = microtime(true);
        $report = ['ok' => false, 'why' => '', 'rules' => [], 'capabilities' => ['cache_rules' => '', 'waf_skip' => ''], 'ms' => 0];
        if (empty($zoneId)) { $report['why'] = 'no-zone'; return $report; }
        $cacheWait = $reason !== 'refresh' && get_transient(self::WAIT_TRANSIENT);
        $skipWait = !in_array($reason, ['refresh', 'origin-reach'], true) && get_transient(self::WAIT_SKIP_TRANSIENT);
        if ($cacheWait && $skipWait) {
            $report['why'] = 'wait';
            $report['capabilities'] = ['cache_rules' => 'wait', 'waf_skip' => 'wait'];
            return $report;
        }
        $cf = get_option(WPS_IC_CF);
        if (!is_array($cf) || empty($cf['token'])) { $report['why'] = 'no-token'; return $report; }
        $sdk = new WPC_CloudflareAPI($cf['token']);
        $cfOpen = function_exists('wpc_net_breaker_until') ? (int) wpc_net_breaker_until('https://api.cloudflare.com/client/v4/') : 0;

        $desiredSet = self::desired($zoneId);
        $skipDesired = $desiredSet[self::SKIP_KEY];
        unset($desiredSet[self::SKIP_KEY]);

        $failed = 0; $patched = 0; $created = 0; $removed = '';
        $latestRules = null;
        $cacheRead = false;
        if ($cacheWait) {
            $report['why'] = 'wait';
            $report['capabilities']['cache_rules'] = 'wait';
        } else {
            $cache = self::converge_cache_rules($sdk, $zoneId, $desiredSet, $report);
            $failed += $cache['failed'];
            $patched += $cache['patched'];
            $created += $cache['created'];
            $removed = $cache['removed'];
            $latestRules = $cache['latest'];
            $cacheRead = $cache['read'];
            $report['capabilities']['cache_rules'] = $cache['read'] ? ($cache['failed'] === 0 ? 'ok' : 'failed:' . $cache['failed']) : 'failed:' . $report['why'];
            if ($cache['failed'] > 0) { set_transient(self::WAIT_TRANSIENT, 1, self::wait_ttl($cfOpen, $cache['failed'], $cache['refused'])); }
        }

        if ($skipWait) {
            $report['capabilities']['waf_skip'] = 'wait';
        } else {
            $skip = self::converge_skip($sdk, $zoneId, $skipDesired);
            $report['rules'][self::SKIP_KEY] = $skip['outcome'];
            $report['capabilities']['waf_skip'] = $skip['outcome'];
            $report['skip_twins'] = (int) ($skip['twins'] ?? 0);
            $report['skip_token'] = (string) ($skip['token'] ?? '');
            if (strpos($skip['outcome'], 'failed') === 0) {
                $failed++;
                $skipRefused = function_exists('wpc_net_breaker_refused') && wpc_net_breaker_refused($skip['result'] ?? null) ? 1 : 0;
                $skipOpen = $cfOpen;
                if ($skipRefused && function_exists('wpc_net_breaker_until') && defined('WPS_IC_KEYSURL')) {
                    $skipOpen = max($cfOpen, (int) wpc_net_breaker_until(WPS_IC_KEYSURL));
                }
                set_transient(self::WAIT_SKIP_TRANSIENT, 1, self::wait_ttl($skipOpen, 1, $skipRefused));
            } else {
                delete_transient(self::WAIT_SKIP_TRANSIENT);
                if (in_array($skip['outcome'], ['created', 'created-not-first'], true)) {
                    $created++;
                } elseif (in_array($skip['outcome'], ['recreated', 'recreated-not-first', 'patched'], true) || $report['skip_token'] === 'adopted') {
                    $patched++;
                }
            }
        }

        $report['ip_allow'] = self::converge_ip_allow($sdk, $zoneId);

        $report['ok'] = ($failed === 0 && !$cacheWait && !$skipWait);
        if ($report['ok']) {
            update_option(self::OPTION_CONVERGED, ['fp' => self::fingerprint($zoneId), 'zone' => (string) $zoneId, 't' => time()], false);
            delete_transient(self::WAIT_TRANSIENT);
        }
        if ($cacheRead) {
            $sdk->recordHtmlKeyState($zoneId, self::combined_mode(), $latestRules, $cache['read_id']);
            $report['tiered'] = $sdk->applyTieredVerdict($zoneId);
        }
        self::receipt($reason, $report, $t0, $patched, $created, $failed, $removed);
        return $report;
    }

    



    private static function converge_cache_rules($sdk, $zoneId, array $desiredSet, array &$report)
    {
        $out = ['failed' => 0, 'patched' => 0, 'created' => 0, 'removed' => '', 'latest' => null, 'read' => false, 'refused' => 0];
        $readId = wpc_cf_devkey_current_write();
        $deployed = $sdk->listCacheRules($zoneId);
        if (is_wp_error($deployed)) {
            if (function_exists('wpc_net_breaker_refused') && wpc_net_breaker_refused($deployed)) {
                $out['refused'] = 1;
            }
            $report['why'] = 'readback:' . substr($deployed->get_error_message(), 0, 120);
            $out['failed'] = 1;
            return $out;
        }
        $out['read'] = true;
        $latestRules = (array) $deployed;
        $kept = $missing = [];
        foreach ($desiredSet as $ref => $desired) {
            $rule = self::find_deployed((array) $deployed, $desired);
            if (!$rule) {
                $missing[$ref] = $desired;
                continue;
            }
            $kept[$ref] = $rule;
            $expressionOk = self::expression_ok($rule, $desired);
            if ($expressionOk && self::parameters_ok($rule, $desired)) {
                $report['rules'][$ref] = 'equal';
                continue;
            }
            $latestRules = null;
            $resp = $sdk->patchCacheRule($zoneId, $rule['id'], self::patch_body($rule, $desired, $expressionOk));
            if (self::cache_rule_write_outcome($ref, 'patched', $resp, $report, $out, $latestRules)) {
                $out['patched']++;
            }
        }

        $off = self::switched_off_rules($desiredSet);
        $media = $off[self::REF_BROWSER_TTL_MEDIA] ?? null;
        if (isset($missing[WPC_STATIC_RULE_REF]) || strpos($report['rules'][WPC_STATIC_RULE_REF] ?? '', 'failed') === 0) {
            unset($off[self::REF_BROWSER_TTL_MEDIA]);
        }
        foreach ($kept as $ref => $rule) {
            if (isset($rule['id']) && strpos($report['rules'][$ref], 'failed') !== 0) {
                $copies = self::removable_cache_rules($deployed, $desiredSet[$ref], $rule['id']);
                self::remove_cache_rule_copies($sdk, $zoneId, $ref, $copies, $report, $out, $latestRules);
            }
        }
        foreach ($off as $ref => $definition) {
            $copies = self::removable_cache_rules($deployed, $definition);
            self::remove_cache_rule_copies($sdk, $zoneId, $ref, $copies, $report, $out, $latestRules);
        }

        foreach ($missing as $ref => $desired) {
            $position = null;
            if ($ref === WPC_STATIC_RULE_REF) {
                $following = array_column(array_diff_key($kept, [WPC_BYPASS_RULE_REF => true]), 'id');
                foreach ($deployed as $rule) {
                    if (in_array($rule['id'] ?? null, $following, true)) {
                        $position = ['before' => $rule['id']];
                        break;
                    }
                }
            }
            $latestRules = null;
            $resp = $sdk->addCacheRule($zoneId, $desired, $position);
            if (self::cache_rule_write_outcome($ref, 'created', $resp, $report, $out, $latestRules)) {
                $out['created']++;
                if ($ref === WPC_STATIC_RULE_REF && $media) {
                    $copies = self::removable_cache_rules($deployed, $media);
                    self::remove_cache_rule_copies($sdk, $zoneId, $media['ref'], $copies, $report, $out, $latestRules);
                }
            }
        }

        $otherMode = self::other_mode_html_rule($desiredSet);
        $selectedHtmlOutcome = $report['rules'][WPC_FULLHTML_RULE_REF] ?? $report['rules'][WPC_HOMEPAGE_RULE_REF] ?? '';
        if ($otherMode && strpos($selectedHtmlOutcome, 'failed') !== 0) {
            $copies = self::removable_cache_rules($deployed, $otherMode);
            self::remove_cache_rule_copies($sdk, $zoneId, $otherMode['ref'], $copies, $report, $out, $latestRules);
        }

        $out['latest'] = $latestRules;
        $out['read_id'] = $sdk->cacheRuleWriteId() ?? $readId;
        return $out;
    }

    private static function remove_cache_rule_copies($sdk, $zoneId, $ref, array $copies, array &$report, array &$out, &$latestRules)
    {
        foreach ($copies as $copy) {
            $removal = self::remove_other_mode_rule($sdk, $zoneId, $copy, $ref);
            if ($removal === null) { continue; }
            $latestRules = null;
            list($action, $resp) = $removal;
            if (self::cache_rule_write_outcome($ref, $action, $resp, $report, $out, $latestRules)) {
                $out['removed'] .= ($out['removed'] === '' ? '' : ',') . $ref . ':' . $action . ':' . $copy['id'];
            }
        }
    }

    private static function cache_rule_write_outcome($ref, $action, $resp, array &$report, array &$out, &$latestRules)
    {
        if (!self::write_ok($resp)) {
            $report['rules'][$ref] = 'failed:' . self::why($resp);
            $out['failed']++;
            if (function_exists('wpc_net_breaker_refused') && wpc_net_breaker_refused($resp)) {
                $out['refused']++;
            }
            return false;
        }
        if (strpos($report['rules'][$ref] ?? '', 'failed') !== 0) {
            $report['rules'][$ref] = $action;
        }
        $latestRules = (is_array($resp) && isset($resp['result']['rules']) && is_array($resp['result']['rules'])) ? $resp['result']['rules'] : null;
        return true;
    }

    

    
    public static function vary_images_value()
    {
        return [
            'jpeg' => ['image/webp', 'image/avif'],
            'jpg'  => ['image/webp', 'image/avif'],
            'png'  => ['image/webp', 'image/avif'],
            'gif'  => ['image/webp', 'image/avif'],
        ];
    }

    













    public static function converge_vary_images($sdk, $zoneId)
    {
        if (defined('WPC_CF_VARY_IMAGES_OFF') && WPC_CF_VARY_IMAGES_OFF) {
            return self::vary_images_outcome($zoneId, 'off', '', false);
        }
        $current = $sdk->getCacheVariants($zoneId, true);
        if (is_wp_error($current)) {
            list($result, $code) = self::vary_images_refusal($current);
            return self::vary_images_outcome($zoneId, $result === 'failed' ? 'unanswered' : $result, $code, false);
        }
        if (!is_array($current) || ($current['success'] ?? null) !== true || !is_array($current['result'] ?? null)
            || !is_array($current['result']['value'] ?? [])) {
            return self::vary_images_outcome($zoneId, 'unanswered', '', false);
        }
        $value = $current['result']['value'] ?? [];
        if (self::vary_images_cover($value)) {
            return self::vary_images_outcome($zoneId, 'equal', '', true);
        }
        foreach (self::vary_images_value() as $ext => $types) {
            $value[$ext] = array_values(array_unique(array_merge((array) ($value[$ext] ?? []), $types)));
        }
        $written = $sdk->patchCacheVariants($zoneId, $value);
        if (is_wp_error($written) || (is_array($written) && array_key_exists('success', $written) && !$written['success'])) {
            list($result, $code) = self::vary_images_refusal($written);
            return self::vary_images_outcome($zoneId, $result, $code, false);
        }
        $readback = $sdk->getCacheVariants($zoneId);
        if (!is_wp_error($readback) && self::vary_images_cover($readback['result']['value'] ?? [])) {
            return self::vary_images_outcome($zoneId, 'set', '', true);
        }
        return self::vary_images_outcome($zoneId, is_wp_error($readback) ? 'failed' : 'mismatch',
            is_wp_error($readback) ? self::vary_images_refusal($readback)[1] : '', false);
    }

    
    private static function vary_images_cover($value)
    {
        if (!is_array($value)) { return false; }
        foreach (self::vary_images_value() as $ext => $types) {
            if (!isset($value[$ext]) || !is_array($value[$ext]) || array_diff($types, $value[$ext]) !== []) { return false; }
        }
        return true;
    }

    

    private static function vary_images_refusal($resp)
    {
        $code = '';
        $data = is_wp_error($resp) ? $resp->get_error_data() : (is_array($resp) ? ($resp['errors'] ?? null) : null);
        if (is_array($data) && isset($data[0]['code'])) { $code = (string) $data[0]['code']; }
        if ((WPC_CloudflareAPI::classifyResult($resp)['mode'] ?? '') === 'permission') { return ['permission', $code]; }
        if ($code !== '' || (is_array($resp) && !is_wp_error($resp))) { return ['refused', $code]; }
        return ['failed', is_wp_error($resp) ? (string) $resp->get_error_code() : ''];
    }

    private static function vary_images_outcome($zoneId, $result, $code, $witnessed)
    {
        $before = class_exists('WPC_Delivery_Resolver') && WPC_Delivery_Resolver::cf_vary_images_witnessed();
        $after = $before;
        if ($result !== 'unanswered') {
            $stored = is_array(get_option(WPC_CF_VARY_IMAGES_OPTION));
            if ($witnessed) {
                update_option(WPC_CF_VARY_IMAGES_OPTION, ['t' => time(), 'zone' => (string) $zoneId], false);
            } else {
                delete_option(WPC_CF_VARY_IMAGES_OPTION);
            }
            $after = class_exists('WPC_Delivery_Resolver') && WPC_Delivery_Resolver::cf_vary_images_witnessed();
            if (($before !== $after || ($stored && !$witnessed)) && class_exists('wps_ic_htaccess')) {
                (new wps_ic_htaccess())->syncWebpReplace(get_option(WPS_IC_SETTINGS));
            }
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('cf-vary-images', '', '', ['result' => $result, 'code' => $code, 'witness' => $after ? 1 : 0]);
        }
        return ['result' => $result, 'code' => $code];
    }


    

    














    public static function audit($zoneId)
    {
        $t0 = microtime(true);
        $cf = get_option(WPS_IC_CF);
        if (empty($zoneId) || !is_array($cf) || empty($cf['token'])) { return ['status' => 'none']; }
        $prev = get_option(self::AUDIT_OPTION);
        $prev = is_array($prev) && (string) ($prev['zone'] ?? '') === (string) $zoneId ? $prev : [];
        $sdk = new WPC_CloudflareAPI($cf['token']);
        $checks = []; $issues = []; $unanswered = []; $converge = false; $revoked = false;
        $rotate = is_array($prev['rotate'] ?? null) ? $prev['rotate'] : [];
        $skipRetry = 0;

        $zoneName = $sdk->getZoneName($zoneId);
        if (is_wp_error($zoneName)) {
            $kind = self::audit_failure($zoneName);
            $checks['zone'] = $kind;
            if ($kind === 'transient') { $unanswered[] = 'zone'; }
            elseif ($kind === 'revoked' || $kind === 'permission') { $revoked = true; $checks['token'] = 'rejected'; }
            else { $issues[] = 'zone-' . $kind; }
            $zoneName = '';
        } else {
            $checks['zone'] = 'ok';
            $verified = $sdk->verifyToken('');
            if ($verified['id'] !== '' && $verified['status'] !== 'active') {
                $revoked = true;
                $checks['token'] = $verified['status'] !== '' ? $verified['status'] : 'inactive';
            } else {
                $checks['token'] = $verified['id'] !== '' ? 'active' : 'unverified';
            }
        }

        if (!$revoked && !in_array('zone', $unanswered, true) && ($checks['zone'] ?? '') === 'ok') {
            $rules = self::audit_rules($sdk, $zoneId, $checks, $issues, $unanswered);
            $skip = self::audit_skip($sdk, $zoneId, $checks, $issues, $unanswered, $rotate);
            $skipRetry = (int) $skip['retry_at'];
            self::audit_cname($sdk, $zoneId, (string) $zoneName, $checks, $issues, $unanswered);
            $vary = self::converge_vary_images($sdk, $zoneId);
            $checks['vary'] = $vary['result'];
            if ($vary['result'] === 'failed' || $vary['result'] === 'unanswered') { $unanswered[] = 'vary'; }
            elseif ($vary['result'] === 'mismatch') { $issues[] = 'vary-mismatch'; }
            $verifiedPurge = get_option('wpc_cf_purge_verified');
            $earned = is_array($verifiedPurge) && strpos((string) ($verifiedPurge['method'] ?? ''), 'tiered') !== false
                && !empty($verifiedPurge['t']) && (time() - (int) $verifiedPurge['t']) < 8 * DAY_IN_SECONDS;
            $tiered = $sdk->getTieredCacheState($zoneId);
            $checks['tiered'] = !$tiered ? 'off' : ($earned ? 'on-proven' : 'on-unproven');
            $converge = $rules['converge'] || $skip['converge'];
        }

        $tries = 0; $retryAt = 0;
        if ($unanswered !== []) {
            $tries = !empty($prev['transient']) ? min(99, (int) ($prev['tries'] ?? 0) + 1) : 1;
            if ($tries >= self::AUDIT_TRIES) { $issues[] = 'unanswered:' . implode(',', array_unique($unanswered)); }
            else { $retryAt = time() + 900 * $tries; }
        }
        if ($skipRetry > 0 && ($retryAt === 0 || $skipRetry < $retryAt)) { $retryAt = $skipRetry; }
        if ($revoked) { $status = 'revoked'; }
        elseif ($issues !== []) { $status = 'degraded'; }
        elseif ($unanswered !== []) {
            $status = (string) ($prev['status'] ?? 'ok');
            $issues = array_merge($issues, (array) ($prev['issues'] ?? []));
        }
        else { $status = 'ok'; }
        if (isset($prev['checks']['renderer_allow'])) { $checks['renderer_allow'] = $prev['checks']['renderer_allow']; }
        $record = ['t' => time(), 'zone' => (string) $zoneId, 'status' => $status,
            'since' => $status === 'ok' ? 0 : ((($prev['status'] ?? 'ok') !== 'ok' && !empty($prev['since'])) ? (int) $prev['since'] : time()),
            'last_ok' => $status === 'ok' ? time() : (int) ($prev['last_ok'] ?? 0),
            'issues' => array_values(array_unique($issues)), 'checks' => $checks, 'transient' => $unanswered !== [], 'tries' => $tries,
            'rotate' => $rotate, 'retry_at' => $retryAt, 'converge' => $converge && !$revoked, 'ms' => (int) round((microtime(true) - $t0) * 1000)];
        update_option(self::AUDIT_OPTION, $record, false);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('cf-audit', '', '', ['status' => $status, 'issues' => implode(',', $record['issues']), 'unanswered' => implode(',', array_unique($unanswered)),
                'tries' => $tries, 'converge' => $record['converge'] ? 1 : 0, 'ms' => $record['ms']]);
        }
        return $record;
    }

    
    private static function audit_failure($error)
    {
        $class = WPC_CloudflareAPI::classifyResult($error);
        if ($class['mode'] === 'unreachable' || (is_wp_error($error) && $error->get_error_code() === 'cloudflare_rate_limited')) { return 'transient'; }
        if ($class['mode'] === 'permission') { return 'permission'; }
        if ($class['mode'] === 'misconfig') { return 'zone'; }
        $data = is_wp_error($error) ? $error->get_error_data() : null;
        $hasCode = false;
        foreach ((array) $data as $entry) { if (is_array($entry) && isset($entry['code'])) { $hasCode = true; } }
        return $hasCode ? 'other' : 'transient';
    }

    private static function audit_rules($sdk, $zoneId, array &$checks, array &$issues, array &$unanswered)
    {
        $out = ['converge' => false];
        $readId = wpc_cf_devkey_current_write();
        $deployed = $sdk->listCacheRules($zoneId);
        if (is_wp_error($deployed)) {
            $kind = self::audit_failure($deployed);
            $checks['rules'] = $kind;
            if ($kind === 'transient') { $unanswered[] = 'rules'; } else { $issues[] = 'rules-' . $kind; }
            return $out;
        }
        $sdk->recordHtmlKeyState($zoneId, self::combined_mode(), $deployed, $readId);
        $desiredSet = self::desired($zoneId);
        unset($desiredSet[self::SKIP_KEY]);
        $drift = [];
        $positions = [];
        foreach ($desiredSet as $ref => $desired) {
            $rule = self::find_deployed((array) $deployed, $desired);
            if (!$rule) { $drift[] = 'rule-missing:' . $ref; continue; }
            $positions[] = array_search($rule, (array) $deployed, true);
            if (!self::expression_ok($rule, $desired) || !self::parameters_ok($rule, $desired)) { $drift[] = 'rule-drift:' . $ref; }
            if (self::removable_cache_rules($deployed, $desired, $rule['id'] ?? null) !== []) { $drift[] = 'rule-stale:' . $ref; }
        }
        foreach (self::switched_off_rules($desiredSet) as $offRef => $offDef) {
            if (self::removable_cache_rules($deployed, $offDef) !== []) { $drift[] = 'rule-stale:' . $offRef; }
        }
        $otherMode = self::other_mode_html_rule($desiredSet);
        if ($otherMode && self::removable_cache_rules($deployed, $otherMode) !== []) { $drift[] = 'rule-stale:' . $otherMode['ref']; }
        $sorted = $positions;
        sort($sorted);
        $checks['rules'] = $drift === [] ? 'ok' : 'drift';
        $checks['rules_order'] = $positions === $sorted ? 'ok' : 'moved';
        foreach ($drift as $item) { $issues[] = $item; }
        $out['converge'] = $drift !== [];
        return $out;
    }

    private static function audit_skip($sdk, $zoneId, array &$checks, array &$issues, array &$unanswered, array &$rotate)
    {
        $out = ['converge' => false, 'retry_at' => 0];
        $entry = $sdk->getFirewallCustomEntrypoint($zoneId);
        if (is_wp_error($entry)) {
            $kind = self::audit_failure($entry);
            $checks['skip'] = $kind;
            if ($kind === 'transient') { $unanswered[] = 'skip'; } elseif ($kind !== 'permission') { $issues[] = 'skip-' . $kind; }
            return $out;
        }
        $index = null;
        foreach ($entry['rules'] as $i => $rule) {
            if (($rule['description'] ?? '') === self::SKIP_DESCRIPTION) { $index = $i; break; }
        }
        if ($index === null) {
            if ($sdk->hasLegacyBypassRule($zoneId)) {
                $checks['skip'] = 'legacy';
                $legacyReply = $sdk->getCdnBypassState();
                if (is_array($legacyReply) && $legacyReply['rotate_due'] === true) { $issues[] = 'skip-rotate-legacy-rule'; }
                return $out;
            }
            $checks['skip'] = 'missing';
            $issues[] = 'skip-missing';
            $out['converge'] = true;
            return $out;
        }
        $rule = $entry['rules'][$index];
        $checks['skip'] = $index === 0 ? 'first' : 'not-first';
        if ($index !== 0) { $issues[] = 'skip-not-first'; $out['converge'] = true; }
        if (empty($rule['enabled'])) { $issues[] = 'skip-disabled'; $out['converge'] = true; }

        $reply = $sdk->getCdnBypassState();
        $rotated = false;
        if (is_array($reply) && $reply['rotate_due'] === true) {
            $step = self::audit_rotate($sdk, $zoneId, $checks, $issues, $unanswered, $rotate);
            $rotated = $step['rotated'];
            $out['retry_at'] = $step['retry_at'];
        }
        $known = (string) get_option('wpc_cf_bypass_tok2114');
        $keysToken = is_array($reply) && WPC_CloudflareAPI::isBypassToken($reply['token']) ? $reply['token'] : '';
        $narrow = '';
        if (!$rotated && $keysToken !== '' && !isset($checks['skip_rotate']) && count(WPC_CloudflareAPI::bypassMembers($rule['expression'] ?? '')) > 1
            && in_array($keysToken, WPC_CloudflareAPI::bypassMembers($rule['expression'] ?? ''), true)) {
            if ($reply['synced'] === true) {
                $narrow = $sdk->scheduleBypassNarrow($zoneId, $keysToken, (string) $rule['expression']);
                $rotate = [];
            } else {
                $narrow = 'unsynced';
                $count = (int) ($rotate['unsynced'] ?? 0);
                if ($count >= self::ROTATE_UNSYNCED_CAP && time() - (int) ($rotate['t'] ?? 0) >= 3 * DAY_IN_SECONDS) { $count = 0; }
                if ($count < self::ROTATE_UNSYNCED_CAP) { $count++; $rotate = ['unsynced' => $count, 't' => time()]; }
                if ($count >= self::ROTATE_UNSYNCED_CAP) { $issues[] = 'skip-rotate-unsynced'; }
                else { $out['retry_at'] = time() + HOUR_IN_SECONDS + 300; }
            }
            if ($narrow !== '') { $checks['skip_narrow'] = $narrow; }
        }
        if ($narrow === '' && !$rotated && is_array($reply) && $reply['rotate_due'] === false) {
            $rotate = [];
        }
        $truth = $keysToken !== '' ? $keysToken : $known;
        if ($rotated) {
            $checks['skip_token'] = 'rotated';
        } elseif ($truth === '') {
            $checks['skip_token'] = 'unknown';
        } elseif (strpos((string) ($rule['expression'] ?? ''), $truth) === false) {
            $checks['skip_token'] = 'differs';
            $issues[] = 'skip-token-differs';
            $out['converge'] = true;
        } else {
            $checks['skip_token'] = 'agrees';
            if ($keysToken !== '' && $known !== $keysToken) { update_option('wpc_cf_bypass_tok2114', $keysToken, false); }
        }
        return $out;
    }

    






    private static function audit_rotate($sdk, $zoneId, array &$checks, array &$issues, array &$unanswered, array &$rotate)
    {
        $out = ['rotated' => false, 'retry_at' => 0];
        $count = (int) ($rotate['unsynced'] ?? 0);
        $since = (int) ($rotate['t'] ?? 0);
        if ($count >= self::ROTATE_UNSYNCED_CAP && $since > 0 && time() - $since < 3 * DAY_IN_SECONDS) {
            $checks['skip_rotate'] = 'unsynced-capped';
            $issues[] = 'skip-rotate-unsynced';
            return $out;
        }
        if ($count >= self::ROTATE_UNSYNCED_CAP) { $count = 0; }
        $result = $sdk->rotateCdnBypassToken($zoneId);
        if ($result === 'rate-limited') {
            $checks['skip_rotate'] = 'rate-limited';
            return $out;
        }
        if ($result === 'pods-refused') {
            $checks['skip_rotate'] = 'pods-refused';
            return $out;
        }
        if ($result === 'legacy-rule') {
            $checks['skip_rotate'] = 'legacy';
            $issues[] = 'skip-rotate-legacy-rule';
            return $out;
        }
        if (!is_array($result) || empty($result['rotated'])) {
            $checks['skip_rotate'] = 'failed';
            $unanswered[] = 'rotate';
            return $out;
        }
        $out['rotated'] = true;
        if (!empty($result['pods_synced'])) {
            $checks['skip_rotate'] = 'rotated';
            $rotate = [];
            return $out;
        }
        $count++;
        $rotate = ['unsynced' => $count, 't' => time()];
        $checks['skip_rotate'] = 'unsynced';
        if ($count >= self::ROTATE_UNSYNCED_CAP) { $issues[] = 'skip-rotate-unsynced'; }
        else { $out['retry_at'] = time() + HOUR_IN_SECONDS + 300; }
        return $out;
    }

    private static function audit_cname($sdk, $zoneId, $zoneName, array &$checks, array &$issues, array &$unanswered)
    {
        $host = defined('WPS_IC_CF_CNAME') ? strtolower(trim((string) get_option(WPS_IC_CF_CNAME))) : '';
        $zoneName = strtolower($zoneName);
        if ($host === '') { $checks['cname'] = 'none'; return; }
        if ($zoneName !== '' && $host !== $zoneName && substr($host, -strlen('.' . $zoneName)) !== '.' . $zoneName) {
            $checks['cname'] = 'outside-zone';
            return;
        }
        $answer = $sdk->listDNSRecords($zoneId, ['name' => $host, 'type' => 'CNAME']);
        if (is_wp_error($answer)) {
            $kind = self::audit_failure($answer);
            $checks['cname'] = $kind;
            if ($kind === 'transient') { $unanswered[] = 'cname'; } elseif ($kind !== 'permission') { $issues[] = 'cname-' . $kind; }
            return;
        }
        $record = !empty($answer['result'][0]) && is_array($answer['result'][0]) ? $answer['result'][0] : null;
        if ($record === null) { $checks['cname'] = 'missing'; $issues[] = 'cname-missing'; return; }
        $target = (string) apply_filters('wpc_cf_cname_target', 'cdn-mc.zapwp.net');
        if (strcasecmp(rtrim((string) ($record['content'] ?? ''), '.'), $target) !== 0) { $checks['cname'] = 'target'; $issues[] = 'cname-target'; return; }
        if (empty($record['proxied'])) { $checks['cname'] = 'unproxied'; $issues[] = 'cname-unproxied'; return; }
        $checks['cname'] = 'ok';
    }

    

    






















    public static function converge_skip($sdk, $zoneId, ?array $desired = null)
    {
        $desired = $desired ?: self::skip_rule();
        $preflight = $sdk->getFirewallCustomEntrypoint($zoneId);
        if (is_wp_error($preflight) && (WPC_CloudflareAPI::classifyResult($preflight)['mode'] ?? '') !== 'permission') {
            return ['outcome' => 'failed:readback:' . self::why($preflight), 'result' => $preflight];
        }
        try { $sdk->addCdnHostExemptRule($zoneId); } catch (\Throwable $e) {}

        $entry = $sdk->getFirewallCustomEntrypoint($zoneId);
        if (is_wp_error($entry)) {
            $mode = WPC_CloudflareAPI::classifyResult($entry)['mode'] ?? '';
            return ['outcome' => $mode === 'permission' ? 'permission' : 'failed:readback:' . self::why($entry), 'result' => $entry];
        }
        $index = null;
        $twins = 0;
        foreach ($entry['rules'] as $i => $rule) {
            if ($index === null && ($rule['description'] ?? '') === self::SKIP_DESCRIPTION && !empty($rule['id'])) { $index = $i; continue; }
            if (strpos((string) ($rule['expression'] ?? ''), 'x-origin-auth') !== false) { $twins++; }
        }
        $follow = ['state' => '', 'expression' => null];
        if ($index !== null && self::skip_token_due()) {
            $follow = self::skip_token_follow($sdk, $zoneId, $entry, $index);
            if ($follow['expression'] !== null) { $entry['rules'][$index]['expression'] = $follow['expression']; }
        }
        $answer = self::converge_skip_found($sdk, $zoneId, $desired, $entry, $index);
        if ($follow['state'] !== 'failed' && in_array($answer['outcome'], ['equal', 'created', 'recreated', 'created-not-first', 'recreated-not-first', 'patched'], true)) {
            try { $sdk->retireRendererAllowRule($zoneId); } catch (\Throwable $e) {}
        }
        $answer['twins'] = $twins;
        $answer['token'] = $follow['state'];
        return $answer;
    }

    
    private static function skip_token_due()
    {
        $record = get_option(self::AUDIT_OPTION);
        return is_array($record) && in_array('skip-token-differs', (array) ($record['issues'] ?? []), true);
    }

    







    private static function skip_token_follow($sdk, $zoneId, array $entry, $index)
    {
        $out = ['state' => 'unknown', 'expression' => null];
        $deployed = $entry['rules'][$index];
        $expression = (string) ($deployed['expression'] ?? '');
        $reply = $sdk->getCdnBypassState();
        if ($expression === '' || !is_array($reply) || !WPC_CloudflareAPI::isBypassToken($reply['token'])) { return $out; }
        $token = $reply['token'];
        if (strpos($expression, $token) !== false) {
            if ((string) get_option('wpc_cf_bypass_tok2114') !== $token) { update_option('wpc_cf_bypass_tok2114', $token, false); }
            $out['state'] = 'agrees';
            return $out;
        }
        $rule = ['ruleset' => (string) ($entry['ruleset'] ?? ''), 'rule' => (string) ($deployed['id'] ?? ''), 'expression' => $expression, 'shape' => $deployed];
        $union = $sdk->adoptCdnBypassToken($zoneId, $token, $rule, $reply['synced'] === true);
        if ($union === false) {
            $out['state'] = 'failed';
            return $out;
        }
        $out['state'] = 'adopted';
        $out['expression'] = $union;
        return $out;
    }

    
    private static function converge_skip_found($sdk, $zoneId, array $desired, array $entry, $index)
    {
        if ($index === null) {
            if ($sdk->hasLegacyBypassRule($zoneId)) {
                return ['outcome' => 'legacy', 'result' => true];
            }
            $token = $sdk->getCdnBypassToken();
            if (!$token) {
                $keysOpen = function_exists('wpc_net_breaker_until') && defined('WPS_IC_KEYSURL') ? (int) wpc_net_breaker_until(WPS_IC_KEYSURL) : 0;
                return ['outcome' => 'failed:no-bypass-token', 'result' => $keysOpen > time() ? new WP_Error('wpc_net_breaker', 'keys host paused') : false];
            }
            $rule = $desired;
            $rule['expression'] = self::skip_expression($token);
            return self::skip_write_outcome('created', self::create_skip_first($sdk, $zoneId, $entry, $rule));
        }

        $deployed = $entry['rules'][$index];
        $params = is_array($deployed['action_parameters'] ?? null) ? $deployed['action_parameters'] : [];
        if ($index === 0 && !empty($params['phases']) && !empty($params['ruleset']) && !empty($deployed['enabled'])) {
            return ['outcome' => 'equal', 'result' => true];
        }
        if (!apply_filters('wpc_cf_bypass_phase_upgrade', true)) {
            return ['outcome' => 'kept:filtered', 'result' => true];
        }
        $expression = (string) ($deployed['expression'] ?? '');
        if ($index !== 0 && $expression !== '') {
            $deleted = $sdk->deleteFirewallCustomRule($zoneId, $entry['ruleset'], $deployed['id']);
            if (self::write_ok($deleted) && !empty($deleted['success'])) {
                $rule = $desired;
                $rule['expression'] = $expression;
                $rest = $entry;
                unset($rest['rules'][$index]);
                $rest['rules'] = array_values($rest['rules']);
                return self::skip_write_outcome('recreated', self::create_skip_first($sdk, $zoneId, $rest, $rule));
            }
            
        }
        $patch = ['action' => 'skip', 'description' => self::SKIP_DESCRIPTION, 'enabled' => true, 'expression' => $expression,
            'action_parameters' => array_merge($params, ['phases' => self::SKIP_PHASES, 'ruleset' => 'current'])];
        $resp = $sdk->patchFirewallCustomRule($zoneId, $entry['ruleset'], $deployed['id'], $patch);
        if (!self::write_ok($resp) || empty($resp['success'])) {
            
            $patch['action_parameters']['phases'] = array_values(array_diff(self::SKIP_PHASES, ['http_request_sbfm']));
            $resp = $sdk->patchFirewallCustomRule($zoneId, $entry['ruleset'], $deployed['id'], $patch);
        }
        if (self::write_ok($resp) && !empty($resp['success'])) {
            return ['outcome' => 'patched', 'result' => $resp];
        }
        
        
        return ['outcome' => 'kept:' . self::why($resp), 'result' => true];
    }

    




    private static function create_skip_first($sdk, $zoneId, array $entry, array $rule)
    {
        $products = $rule['action_parameters']['products'];
        $shapes = [
            $rule['action_parameters'],
            ['products' => $products, 'phases' => array_values(array_diff(self::SKIP_PHASES, ['http_request_sbfm'])), 'ruleset' => 'current'],
            ['products' => $products, 'ruleset' => 'current'],
            ['products' => $products],
        ];
        $first = !empty($entry['rules'][0]['id']) ? (string) $entry['rules'][0]['id'] : '';
        $alone = empty($entry['rules']);
        $resp = false;
        foreach ($shapes as $shape) {
            $rule['action_parameters'] = $shape;
            if ($entry['ruleset'] !== '' && $first !== '') {
                $resp = $sdk->postFirewallCustomRule($zoneId, $entry['ruleset'], $rule + ['position' => ['before' => $first]]);
                if (self::write_ok($resp) && !empty($resp['success'])) { return ['resp' => $resp, 'first' => true]; }
            }
            $resp = $sdk->postFirewallCustomRule($zoneId, $entry['ruleset'], $rule);
            if (self::write_ok($resp) && !empty($resp['success'])) { return ['resp' => $resp, 'first' => $alone]; }
        }
        return ['resp' => $resp, 'first' => false];
    }

    private static function skip_write_outcome($action, array $created)
    {
        $resp = $created['resp'];
        if (self::write_ok($resp) && !empty($resp['success'])) {
            return ['outcome' => $created['first'] ? $action : $action . '-not-first', 'result' => $resp];
        }
        $mode = WPC_CloudflareAPI::classifyResult($resp)['mode'] ?? '';
        return ['outcome' => $mode === 'permission' ? 'permission' : 'failed:' . self::why($resp), 'result' => $resp];
    }

    private static function ip_key($ip)
    {
        $packed = @inet_pton(strtolower(trim((string) $ip)));
        return $packed === false ? '' : (string) inet_ntop($packed);
    }

    public static function egress_static()
    {
        $ips = [];
        if (defined('WPC_API_WHITELIST') && is_readable(WPC_API_WHITELIST)) {
            foreach (explode("\n", (string) file_get_contents(WPC_API_WHITELIST)) as $line) {
                $key = self::ip_key($line);
                if ($key !== '') { $ips[$key] = $key; }
            }
        }
        return ['version' => 'static', 'ips' => array_values($ips)];
    }

    
    public static function egress_list($fetch = false)
    {
        if ($fetch) { return self::egress_fetch(); }
        $kept = get_option(self::EGRESS_OPTION);
        if (is_array($kept) && !empty($kept['ips']) && is_array($kept['ips']) && !empty($kept['version'])) {
            return ['version' => (string) $kept['version'], 'ips' => array_values($kept['ips'])];
        }
        return self::egress_static();
    }

    private static function egress_fetch()
    {
        $args = ['timeout' => (int) apply_filters('wpc_egress_ips_timeout', 6), 'redirection' => 0, 'sslverify' => true];
        if (defined('WPS_IC_API_USERAGENT')) { $args['user-agent'] = WPS_IC_API_USERAGENT; }
        $answer = wpc_tls_request('wp_remote_get', self::EGRESS_URL, $args);
        $data = (!is_wp_error($answer) && (int) wp_remote_retrieve_response_code($answer) === 200)
            ? json_decode((string) wp_remote_retrieve_body($answer), true) : null;
        $version = is_array($data) && isset($data['version']) && is_scalar($data['version']) ? substr(preg_replace('/[^A-Za-z0-9._-]/', '', (string) $data['version']), 0, 40) : '';
        $ips = [];
        if ($version !== '') {
            foreach (['v4' => FILTER_FLAG_IPV4, 'v6' => FILTER_FLAG_IPV6] as $family => $flag) {
                foreach (is_array($data[$family] ?? null) ? $data[$family] : [] as $ip) {
                    if (is_string($ip) && filter_var(trim($ip), FILTER_VALIDATE_IP, $flag) !== false) {
                        $key = self::ip_key($ip);
                        $ips[$key] = $key;
                    }
                }
            }
        }
        if ($ips === []) {
            return self::egress_list(false);
        }
        $list = ['version' => $version, 'ips' => array_values($ips)];
        update_option(self::EGRESS_OPTION, $list + ['t' => time()], false);
        return $list;
    }

    



    public static function converge_ip_allow($sdk, $zoneId)
    {
        $list = self::egress_list(true);
        $result = $sdk->whitelistIPs($zoneId, $list);
        $why = '';
        if (function_exists('wpc_net_breaker_refused') && wpc_net_breaker_refused($result)) {
            $held = get_option(self::IP_ALLOW_OPTION);
            return is_array($held) ? $held : ['zone' => (string) $zoneId, 'version' => (string) $list['version'], 'ok' => 0, 'why' => 'refused', 'checked_at' => 0, 't' => 0];
        }
        if (is_wp_error($result)) {
            $failed = $result->get_error_data();
            $why = is_array($failed) && $failed !== [] && is_string(reset($failed)) && count($failed) < count($list['ips']) ? 'partial' : 'api_error';
        } elseif ($result !== true) {
            $why = 'api_error';
        } elseif (empty($sdk->ipAllowVerified)) {
            $why = 'partial';
        }
        $prev = get_option(self::IP_ALLOW_OPTION);
        $checked = is_array($prev) && (string) ($prev['zone'] ?? '') === (string) $zoneId && (string) ($prev['version'] ?? '') === (string) $list['version'] ? (int) ($prev['checked_at'] ?? 0) : 0;
        if ($why === '') { $checked = time(); }
        $state = ['zone' => (string) $zoneId, 'version' => (string) $list['version'], 'ok' => $why === '' ? 1 : 0, 'why' => $why, 'checked_at' => $checked, 't' => time()];
        update_option(self::IP_ALLOW_OPTION, $state, false);
        return $state;
    }

    
    public static function refresh_ip_allow($zoneId)
    {
        $cf = get_option(WPS_IC_CF);
        if (empty($zoneId) || !is_array($cf) || empty($cf['token'])) { return null; }
        $state = get_option(self::IP_ALLOW_OPTION);
        if (is_array($state) && (string) ($state['zone'] ?? '') === (string) $zoneId && (time() - (int) ($state['t'] ?? 0)) < self::IP_ALLOW_DUE) { return null; }
        return self::converge_ip_allow(new WPC_CloudflareAPI($cf['token']), $zoneId);
    }

    
    public static function ip_allow_receipt()
    {
        $receipt = self::ip_allow_state_receipt();
        $token = trim((string) get_option('wpc_cf_bypass_tok2114', ''));
        if ($token !== '') { $receipt['tok'] = hash('sha256', $token . ':' . (int) $receipt['checked_at'] . ':' . (string) $receipt['version'] . ':' . ((int) $receipt['ok'] ? 1 : 0)); }
        return $receipt;
    }

    private static function ip_allow_state_receipt()
    {
        $cf = get_option(WPS_IC_CF);
        $state = get_option(self::IP_ALLOW_OPTION);
        $state = is_array($state) ? $state : [];
        $version = (string) ($state['version'] ?? '');
        $checked = (int) ($state['checked_at'] ?? 0);
        if (!is_array($cf) || empty($cf['token'])) { return ['version' => $version, 'ok' => 0, 'checked_at' => $checked, 'why' => 'no_token']; }
        if (empty($cf['zone'])) { return ['version' => $version, 'ok' => 0, 'checked_at' => $checked, 'why' => 'no_zone']; }
        if ($state === [] || (string) ($state['zone'] ?? '') !== (string) $cf['zone']) { return ['version' => '', 'ok' => 0, 'checked_at' => 0, 'why' => 'never']; }
        if (!empty($state['ok'])) { return ['version' => $version, 'ok' => 1, 'checked_at' => $checked]; }
        $why = (string) ($state['why'] ?? '');
        return ['version' => $version, 'ok' => 0, 'checked_at' => $checked, 'why' => in_array($why, ['partial', 'api_error'], true) ? $why : 'api_error'];
    }

    private static function why($resp)
    {
        if (is_wp_error($resp)) { return substr($resp->get_error_message(), 0, 120); }
        if (is_array($resp) && !empty($resp['errors'][0]['message'])) { return substr((string) $resp['errors'][0]['message'], 0, 120); }
        return 'unknown';
    }

    private static function receipt($reason, array &$report, $t0, $patched = 0, $created = 0, $failed = 0, $removed = '')
    {
        $report['ms'] = (int) round((microtime(true) - $t0) * 1000);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('cf-rules-converged', '', '', ['reason' => (string) $reason, 'ok' => $report['ok'] ? 1 : 0, 'why' => $report['why'],
                'patched' => $patched, 'created' => $created, 'failed' => $failed, 'removed' => $removed,
                'skip' => (string) ($report['rules'][self::SKIP_KEY] ?? ''), 'skip_twins' => (int) ($report['skip_twins'] ?? 0), 'skip_token' => (string) ($report['skip_token'] ?? ''), 'ip_allow' => !empty($report['ip_allow']['ok']) ? 1 : 0, 'ms' => $report['ms']]);
        }
    }
}

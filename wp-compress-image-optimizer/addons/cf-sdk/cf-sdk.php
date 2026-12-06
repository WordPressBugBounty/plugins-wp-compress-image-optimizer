<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cf-sdk/cf-sdk.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (is_file(__DIR__ . '/../cache/wpc-shim.php')) {
    include __DIR__ . '/../cache/wpc-shim.php';
}
if (!function_exists('wpc_cf_permission_rows')) {
    











    function wpc_cf_permission_rows()
    {
        $t = defined('WPS_IC_TEXTDOMAIN') ? WPS_IC_TEXTDOMAIN : 'default';
        return [
            [
                'key' => 'Zone Read', 'action' => __('Read Zones', $t),
                'path' => 'Zone → Zone', 'recipe' => 'Zone → Zone → Read', 'tier' => 'req',
                'feature' => '',
                'why'    => __('Lets WP Compress find and verify your Cloudflare zone.', $t),
                'impact' => __('Without it we cannot identify your zone, so no Cloudflare feature can work.', $t),
            ],
            [
                'key' => 'Cache Purge', 'action' => __('Purge Cache', $t),
                'path' => 'Zone → Cache Purge', 'recipe' => 'Zone → Cache Purge → Purge', 'tier' => 'req',
                'feature' => '',
                'why'    => __('Clears specific pages from Cloudflare instantly after content or optimization updates.', $t),
                'impact' => __('Without it Cloudflare keeps serving old HTML after every edit, update and optimization — including after plugin updates.', $t),
            ],
            [
                'key' => 'Zone Settings Edit', 'action' => __('Edit Zone Settings', $t),
                'path' => 'Zone → Zone Settings', 'recipe' => 'Zone → Zone Settings → Edit', 'tier' => 'risk',
                'feature' => __('Rocket Loader conflict handling', $t),
                'why'    => __('Detects and resolves Rocket Loader conflicts automatically.', $t),
                'impact' => __('If Rocket Loader is enabled on this zone we cannot turn it off, and it will conflict with JS delay and optimization.', $t),
            ],
            [
                'key' => 'Firewall Services Edit', 'action' => __('Edit Firewall Services', $t),
                'path' => 'Zone → Firewall Services', 'recipe' => 'Zone → Firewall Services → Edit', 'tier' => 'risk',
                'feature' => __('firewall & access rules', $t),
                'why'    => __('Whitelists our optimization servers so they are never blocked.', $t),
                'impact' => __('Our optimization servers may be challenged or blocked by your firewall, so critical CSS and warmup can fail intermittently.', $t),
            ],
            [
                'key' => 'Cache Rules Edit', 'action' => __('Edit Cache Rules', $t),
                'path' => 'Zone → Cache Rules', 'recipe' => 'Zone → Cache Rules → Edit', 'tier' => 'feature',
                'feature' => __('edge-cache optimization rules', $t),
                'why'    => __('Creates the edge rules that serve your pages from Cloudflare\'s global network.', $t),
                'impact' => __('Pages will not be served from Cloudflare\'s edge; everything still works, just from your origin.', $t),
            ],
            [
                'key' => 'DNS Edit', 'action' => __('Edit DNS', $t),
                'path' => 'Zone → DNS', 'recipe' => 'Zone → DNS → Edit', 'tier' => 'feature',
                'feature' => __('automatic CNAME setup', $t),
                'why'    => __('Sets up the CDN hostname (CNAME) for you automatically.', $t),
                'impact' => __('You will have to create the CDN CNAME record yourself instead of us doing it.', $t),
            ],
            [
                'key' => 'Analytics Read', 'action' => __('Read Analytics', $t),
                'path' => 'Zone → Analytics', 'recipe' => 'Zone → Analytics → Read', 'tier' => 'feature',
                'feature' => __('the Cloudflare analytics panel', $t),
                'why'    => __('Powers the Cloudflare traffic panel in your dashboard.', $t),
                'impact' => __('The Cloudflare traffic panel stays empty. Nothing else is affected.', $t),
            ],
            [
                'key' => 'Zone WAF Edit', 'action' => __('Edit Zone WAF', $t),
                'path' => 'Zone → Zone WAF', 'recipe' => 'Zone → Zone WAF → Edit', 'tier' => 'feature',
                'feature' => __('the security-bypass rule', $t),
                'why'    => __('Writes the WAF custom rule that tells Cloudflare never to challenge our optimizer or the asset host. Firewall Services is the legacy API and does not cover it.', $t),
                'impact' => __('Cloudflare may challenge our optimizer on some plans; the rule is skipped and logged. Everything else works.', $t),
            ],
        ];
    }
}

if (!function_exists('wpc_cf_permission_row_lines')) {
    




    function wpc_cf_permission_row_lines($row)
    {
        $t = defined('WPS_IC_TEXTDOMAIN') ? WPS_IC_TEXTDOMAIN : 'default';
        return [
            'allows'  => sprintf(__('Allows: %s', $t), (string) ($row['why'] ?? '')),
            'missing' => sprintf(__('If missing: %s', $t), (string) ($row['impact'] ?? '')),
        ];
    }
}

if (!function_exists('wpc_cf_store_privileges')) {
    




    function wpc_cf_store_privileges($privs)
    {
        $token = (is_array($privs) && isset($privs['token']) && is_array($privs['token'])) ? $privs['token'] : null;
        if (is_array($privs)) {
            unset($privs['token']);
        }
        update_option('wpc_cf_privileges', ['t' => time(), 'privs' => $privs, 'token' => $token], false);
    }
}

if (!function_exists('wpc_cf_permission_verdict')) {
    




    function wpc_cf_permission_verdict($tests)
    {
        $tests = is_array($tests) ? $tests : [];
        $out = ['checked' => (bool) $tests, 'missing' => [], 'req_missing' => [], 'soft_missing' => [], 'unverified' => []];
        foreach (wpc_cf_permission_rows() as $row) {
            $res = isset($tests[$row['key']]) ? (string) $tests[$row['key']] : '';
            if ($res === '' || strpos($res, 'OK') === 0) {
                continue;
            }
            if (strpos($res, 'Not verified') === 0) {
                $out['unverified'][] = $row;
                continue;
            }
            $out['missing'][] = $row;
            if ($row['tier'] === 'req') {
                $out['req_missing'][] = $row;
            } else {
                $out['soft_missing'][] = $row;
            }
        }
        $out['can_proceed'] = $out['checked'] && !$out['req_missing'];
        return $out;
    }
}




const WPC_BYPASS_RULE_REF = 'wpc-bypass-cache';
const WPC_STATIC_RULE_REF = 'wpc-static-assets';
const WPC_HOMEPAGE_RULE_REF = 'wpc-homepage-html';
const WPC_FULLHTML_RULE_REF = 'wpc-full-html';
const WPC_CONFIG_INJECT_RULE_REF = 'wpc-config-inject'; 
const WPC_ROBOTS_RULE_REF = 'wpc-robots-sitemap';



if (!class_exists('wps_ic_cf_rules') && defined('WPS_IC_DIR') && function_exists('wpc_plugin_dependency_load')) {
    wpc_plugin_dependency_load('classes/cf_rules.class.php', 'class', 'wps_ic_cf_rules');
}


class WPC_CloudflareAPI
{
    const BYPASS_DESCRIPTION   = 'Optimizer Bypass [DO NOT EDIT]';
    const RENDERER_DESCRIPTION = 'WPC Renderer Allow [DO NOT EDIT]';
    const EXEMPT_DESCRIPTION   = 'Optimizer CDN Host Exempt [DO NOT EDIT]';
    const WHITELIST_NOTE       = 'WP Compress API Endpoint';
    const RETIRED_ACCESS_IPS   = ['109.224.229.192', '109.224.229.188', '109.224.229.186', '109.224.230.19', '109.224.230.12', '109.224.229.241'];
    private const DEVICE_KEY_PROBE_REF = 'wpc-devkey-probe';
    private const DEVICE_KEY_PROBE_EXPRESSION = '(http.host eq "wpc-devkey-probe.invalid")';

    private $apiToken;
    private $apiBase = 'https://api.cloudflare.com/client/v4/';

    




    public function __construct($apiToken = '')
    {

        if (empty($apiToken)) {
            
            return false;
        }

        $this->apiToken = $apiToken;
    }


    public function configureCF($htmlCacheMode, $staticAssetsEnabled)
    {
        $requests = new wps_ic_requests();

        $cfSettings = get_option(WPS_IC_CF);
        $zoneInput = $cfSettings['zone'];
        $token = $cfSettings['token'];

        $options = get_option(WPS_IC_OPTIONS);
        $apikey = $options['api_key'];

        $siteUrl = site_url();
        $zoneName = str_replace(array('http://', 'https://', '/'), '', $siteUrl);

        
        
        
        
        
        
        $keys = $requests->keys('updateCFConfig', ['token' => $token, 'zone' => $zoneInput, 'zoneName' => $zoneName, 'siteUrl' => $siteUrl, 'apikey' => $apikey, 'time' => microtime(true), 'staticAssets' => $staticAssetsEnabled, 'htmlCache' => $htmlCacheMode], (int) apply_filters('wpc_cf_keys_timeout', 15));

        if ($keys['ok']) {
            return (array) $keys['data'];
        }
        return new WP_Error('wpc_cf_config_failed', 'Cloudflare configuration was not applied (' . (string) $keys['why'] . ')', ['why' => (string) $keys['why'], 'code' => (string) ($keys['code'] ?? '')]);
    }


    




    public function checkRocketLoader($zoneId)
    {
        $rlResp = $this->getRequest("zones/$zoneId/settings/rocket_loader");

        if (is_wp_error($rlResp)) {
            if (function_exists('wpc_net_breaker_refused') && wpc_net_breaker_refused($rlResp)) {
                return $rlResp;
            }
            
            $results[$zoneId] = new WP_Error('cloudflare_api_error', "Failed to fetch Rocket Loader " . $rlResp->get_error_message());

            return 'failed to fetch rocket loader';
        }

        
        if (!empty($rlResp['result']) && isset($rlResp['result']['value'])) {
            $results[$zoneId] = ['value' => $rlResp['result']['value'],       
                'modified_on' => $rlResp['result']['modified_on'] ?? null, 'editable' => $rlResp['result']['editable'] ?? null,];

            return $results;
        } else {
            $results[$zoneId] = new WP_Error('cloudflare_api_error', "Unexpected response while fetching Rocket Loader");

            return false;
        }
    }


    private function getRequest($endpoint, $query = [], $requireHttpSuccess = false, $includeHttpError = false)
    {
        $url = add_query_arg($query, $this->apiBase . $endpoint);

        $response = wp_remote_get($url, ['headers' => $this->getHeaders(), 'timeout' => (int) apply_filters('wpc_cf_api_timeout', 8)]);
        if (!$requireHttpSuccess || is_wp_error($response)) {
            return $this->processResponse($response);
        }
        $status = (int) wp_remote_retrieve_response_code($response);
        $success = $status >= 200 && $status < 300;
        if ($includeHttpError && !$success) {
            return new WP_Error('cloudflare_http_error', 'HTTP ' . $status, [
                'status' => $status,
                'body' => wp_remote_retrieve_body($response),
            ]);
        }
        if ($status < 500) {
            $result = $this->processResponse($response);
            if (is_wp_error($result) || $success) {
                return $result;
            }
        }
        return new WP_Error('cloudflare_api_error', 'unsuccessful response (http ' . $status . ')');
    }

    




    private function getHeaders()
    {
        return ['Authorization' => 'Bearer ' . $this->apiToken, 'Content-Type' => 'application/json',];
    }

    





    private function processResponse($response)
    {
        if (is_wp_error($response)) {
            return $response;
        }

        
        
        
        if ((int) wp_remote_retrieve_response_code($response) === 429) {
            return new WP_Error('cloudflare_rate_limited', 'rate limited (http 429)', ['retry_after' => wp_remote_retrieve_header($response, 'retry-after')]);
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        
        
        if (!is_array($data)) {
            return new WP_Error('cloudflare_api_error', 'non-json response (http ' . (int) wp_remote_retrieve_response_code($response) . ')');
        }

        if (!empty($data['errors'])) {
            $error_messages = array_map(function ($error) {
                return $error['message']; 
            }, $data['errors']);

            $error_message = implode(', ', $error_messages); 

            return new WP_Error('cloudflare_api_error', $error_message, $data['errors']);
        }

        return $data;
    }


    public static function classifyResult($result)
    {
        if ($result === true) {
            return ['ok' => true, 'mode' => 'ok', 'detail' => 'OK'];
        }
        if (is_array($result)) {
            if (array_key_exists('success', $result) && !$result['success']) {
                $m = !empty($result['errors'][0]['message']) ? (string) $result['errors'][0]['message'] : 'Cloudflare reported failure';
                return ['ok' => false, 'mode' => 'unknown', 'detail' => $m];
            }
            return ['ok' => true, 'mode' => 'ok', 'detail' => 'OK'];
        }
        if (is_wp_error($result)) {
            $code = (string) $result->get_error_code();
            $msg  = (string) $result->get_error_message();
            
            if ($code === 'http_request_failed'
                || stripos($msg, 'timed out') !== false || stripos($msg, 'timeout') !== false
                || stripos($msg, 'could not resolve') !== false || stripos($msg, 'failed to connect') !== false
                || stripos($msg, 'connection') !== false || stripos($msg, 'resolve host') !== false) {
                return ['ok' => false, 'mode' => 'unreachable',
                    'detail' => 'Could not reach Cloudflare (' . ($msg !== '' ? $msg : 'no response') . '). This is usually transient — try Reconnect again.'];
            }
            
            $data  = $result->get_error_data();
            $codes = [];
            if (is_array($data)) {
                foreach ($data as $e) {
                    if (is_array($e) && isset($e['code'])) $codes[] = (int) $e['code'];
                }
            }
            $permCodes = [10000, 9109, 9106, 9103, 1000];
            $zoneCodes = [7003, 7000, 1001, 1049, 1061];
            foreach ($codes as $c) {
                if (in_array($c, $permCodes, true)) {
                    return ['ok' => false, 'mode' => 'permission',
                        'detail' => 'Cloudflare rejected it — your API token is missing a permission for this call (rule writes need Zone → Zone WAF → Edit; cache rules need Cache Rules → Edit; purges need Cache Purge). CF said: ' . $msg];
                }
            }
            foreach ($codes as $c) {
                if (in_array($c, $zoneCodes, true)) {
                    return ['ok' => false, 'mode' => 'misconfig',
                        'detail' => 'Cloudflare zone looks misconfigured (' . $msg . '). Check the zone is active and the token is scoped to it.'];
                }
            }
            if (stripos($msg, 'authentication') !== false || stripos($msg, 'unauthor') !== false || stripos($msg, 'not authorized') !== false || stripos($msg, 'permission') !== false) {
                return ['ok' => false, 'mode' => 'permission',
                    'detail' => 'Cloudflare rejected it — token permissions. CF said: ' . $msg];
            }
            return ['ok' => false, 'mode' => 'unknown', 'detail' => $msg !== '' ? $msg : 'Cloudflare error'];
        }

        return ['ok' => false, 'mode' => 'unknown',
            'detail' => 'Could not complete — no Cloudflare response captured (likely a token or connection issue). Try Reconnect again.'];
    }

    




    public function listZones($page = 1)
    {
        return $this->getRequest('zones', ['per_page' => 50, 'page' => $page]);
    }

    public function getZoneName($zoneId)
    {
        $answer = $this->getRequest('zones/' . rawurlencode((string) $zoneId));
        if (is_wp_error($answer)) {
            return $answer;
        }
        $name = isset($answer['result']['name']) ? strtolower(trim((string) $answer['result']['name'])) : '';
        return $name !== '' ? $name : new WP_Error('zone-name-missing', 'Cloudflare answered without a zone name.');
    }

    public function getZonePlan($zoneId)
    {
        $answer = $this->getRequest('zones/' . rawurlencode((string) $zoneId));
        return is_wp_error($answer) ? '' : (string) ($answer['result']['plan']['legacy_id'] ?? '');
    }

    





    public function purgeCache($zoneId)
    {
        $wpc_r = $this->postRequest("zones/$zoneId/purge_cache", ['purge_everything' => true,]);
        $this->wpc_ledger('purge_everything', 'zone', 1, $wpc_r, '');
        return $wpc_r;
    }


    public function purgeSiteHosts($zoneId, $deferred = false)
    {
        $hosts = wps_ic_cf_rules::purge_hosts($zoneId);
        if (!$deferred) {
            return $this->purgeByHosts($zoneId, $hosts);
        }
        return $this->purgeByHosts($zoneId, $hosts, (bool) apply_filters('wpc_cf_purge_blocking', true),
            (int) apply_filters('wpc_cf_async_purge_timeout', 3));
    }


    public function purgeFilesAsync($zoneId, $files)
    {
        if (empty($files) || !is_array($files)) return null;
        $url = $this->apiBase . "zones/$zoneId/purge_cache";

        
        
        $wpc_blk = (bool) apply_filters('wpc_cf_purge_blocking', true); 
        $response = wp_remote_post($url, [
            'headers'  => $this->getHeaders(),
            'body'     => json_encode(['files' => array_values(array_slice($files, 0, 100))]),
            'timeout'  => $wpc_blk ? (int) apply_filters('wpc_cf_async_purge_timeout', 3) : 1,
            'blocking' => $wpc_blk,
        ]);
        $wpc_r = $wpc_blk ? $this->processResponse($response) : ['success' => true, 'fire_and_forget' => true];
        $this->wpc_ledger('files', 'url', count($files), $wpc_r, implode(' ', array_slice(array_values($files), 0, 3)));
        return $wpc_r;
    }


    public function purgeByTags($zoneId, $tags)
    {
        $tags = array_values(array_unique(array_filter(array_map('strval', (array) $tags), 'strlen')));
        if (empty($tags)) return null;
        $response = wp_remote_post($this->apiBase . "zones/$zoneId/purge_cache", [
            'headers' => $this->getHeaders(),
            'body'    => json_encode(['tags' => array_slice($tags, 0, 100)]), 
            'timeout' => (int) apply_filters('wpc_cf_async_purge_timeout', 3),
        ]);
        
        
        $wpc_r = $this->processResponse($response);
        $this->wpc_ledger('tags', 'tag', count($tags), $wpc_r, implode(' ', array_slice($tags, 0, 3)));
        return $wpc_r;
    }


    public function purgeByPrefixes($zoneId, $prefixes)
    {
        $prefixes = array_values(array_unique(array_filter(array_map('strval', (array) $prefixes), 'strlen')));
        if (empty($prefixes)) return null;
        $wpc_blk = (bool) apply_filters('wpc_cf_purge_blocking', true); 
        $response = wp_remote_post($this->apiBase . "zones/$zoneId/purge_cache", [
            'headers'  => $this->getHeaders(),
            'body'     => json_encode(['prefixes' => array_slice($prefixes, 0, 30)]), 
            'timeout'  => $wpc_blk ? (int) apply_filters('wpc_cf_async_purge_timeout', 3) : 1,
            'blocking' => $wpc_blk,
        ]);
        $wpc_r = $wpc_blk ? $this->processResponse($response) : ['success' => true, 'fire_and_forget' => true];
        $this->wpc_ledger('prefixes', 'prefix', count($prefixes), $wpc_r, implode(' ', array_slice($prefixes, 0, 3)));
        return $wpc_r;
    }


    public function purgeByHosts($zoneId, $hosts, $blocking = true, $timeout = null)
    {
        $hosts = array_values(array_unique(array_filter(array_map('strval', (array) $hosts), 'strlen')));
        if (empty($hosts)) return null;
        $endpoint = 'zones/' . rawurlencode((string) $zoneId) . '/purge_cache';
        $body = ['hosts' => array_slice($hosts, 0, 25)];
        if ($blocking) {
            $wpc_r = $this->postRequest($endpoint, $body, $timeout);
        } else {
            $response = wp_remote_post($this->apiBase . $endpoint, [
                'headers'  => $this->getHeaders(),
                'body'     => json_encode($body),
                'timeout'  => 1,
                'blocking' => false,
            ]);
            $wpc_r = is_wp_error($response) ? $response : ['success' => true, 'fire_and_forget' => true];
        }
        $this->wpc_ledger('hosts', 'host', count($hosts), $wpc_r, implode(' ', array_slice($hosts, 0, 3)));
        return $wpc_r;
    }

    
    
    
    public static function authRefusal($result)
    {
        if (!is_wp_error($result)) {
            return false;
        }
        foreach ((array) $result->get_error_data() as $e) {
            if (is_array($e) && in_array((int) ($e['code'] ?? 0), [10000, 9109, 9106, 9103, 6003, 6103, 6111], true)) {
                return true;
            }
        }
        return false;
    }

    private function wpc_ledger($method, $scope, $count, $response, $sample)
    {
        if (!empty($GLOBALS['wpc_settings_save_running']) && self::authRefusal($response)) {
            $GLOBALS['wpc_settings_save_auth_refused'] = true;
        }
        if (!function_exists('wpc_purge_ledger_add')) {
            return;
        }
        
        
        if (is_array($response) && !empty($response['fire_and_forget'])) { $method .= ':async'; }
        $wpc_ok = !is_wp_error($response) && is_array($response) && !empty($response['success']);
        wpc_purge_ledger_add($method, $scope, $count, $wpc_ok, $sample);
    }


    private function postRequest($endpoint, $body = [], $timeout = null)
    {
        $url = $this->apiBase . $endpoint;

        $response = wp_remote_post($url, ['headers' => $this->getHeaders(), 'body' => json_encode($body), 'timeout' => $timeout ?? (int) apply_filters('wpc_cf_api_timeout', 8)]);

        return $this->noteWrite($endpoint, $body, $this->processResponse($response));
    }


    public function purgeFiles($zoneId, $files)
    {
        $wpc_r = $this->postRequest("zones/$zoneId/purge_cache", ['files' => $files,]);
        $this->wpc_ledger('files', 'url', is_array($files) ? count($files) : 1, $wpc_r, is_array($files) ? (string) reset($files) : '');
        return $wpc_r;
    }


    public function purgeScoped($zoneId, $hosts)
    {
        $hosts = array_values(array_filter(array_unique(array_map('strval', (array) $hosts)), 'strlen'));
        return ['scoped' => !empty($hosts), 'hosts' => $hosts, 'result' => $this->purgeByHosts($zoneId, $hosts)];
    }


    public function verifyCfCnameLive($cfCname, $tries = 3, $timeout = 8)
    {
        $cfCname = trim((string) $cfCname);
        if ($cfCname === '' || !function_exists('wp_remote_get')) {
            return false;
        }
        
        $probe = 'https://' . $cfCname . '/wp-content/uploads/wpc-cname-verify.png?cb=' . (function_exists('wp_rand') ? wp_rand() : 1);
        
        
        
        
        
        $probeHeaders = [];
        $storedCname = (defined('WPS_IC_CF_CNAME') && function_exists('get_option')) ? strtolower(trim((string) get_option(WPS_IC_CF_CNAME, ''))) : '';
        $tokenHostOk = $storedCname !== '' && $storedCname === strtolower($cfCname);
        if ($tokenHostOk && apply_filters('wpc_cf_verify_rides_token', true)) {
            $bypassToken = function_exists('get_option') ? trim((string) get_option('wpc_cf_bypass_tok2114', '')) : '';
            if ($bypassToken === '') {
                $bypassToken = (string) $this->getCdnBypassToken();
            }
            if ($bypassToken !== '') {
                $probeHeaders['x-origin-auth'] = $bypassToken;
            }
        }
        $challengeWitness = null;
        $probe_code = 0;
        $probe_why = '';
        
        
        
        $probe_rr = '';
        for ($i = 0; $i < max(1, (int) $tries); $i++) {
            $r = wpc_tls_request('wp_remote_get', $probe, ['timeout' => max(2, (int) $timeout), 'sslverify' => true, 'redirection' => 0, 'headers' => $probeHeaders]);
            if (is_wp_error($r)) {
                $probe_why = preg_match('/ssl|certificate|tls/i', (string) $r->get_error_message()) ? 'tls' : 'unreachable';
            } else {
                $code    = (int) wp_remote_retrieve_response_code($r);
                $probe_code = $code;
                $probe_rr = substr((string) wp_remote_retrieve_header($r, 'x-redirect-reason'), 0, 64);
                $body    = (string) wp_remote_retrieve_body($r);
                $cfRay   = wp_remote_retrieve_header($r, 'cf-ray');
                $ctype   = (string) wp_remote_retrieve_header($r, 'content-type');
                $cfMitigated = (string) wp_remote_retrieve_header($r, 'cf-mitigated');
                $through_cf = !empty($cfRay);
                $site_not_found = (stripos($body, 'Site not found') !== false) || (stripos($body, '"hasApikey":false') !== false);


                $resolved_status = ($code === 404) || ($code === 200 && stripos($ctype, 'image/') !== false) || in_array($code, [301, 302, 307, 308], true);
                if ($through_cf && !$site_not_found && $resolved_status) {
                    if (function_exists('delete_option')) {
                        delete_option('wpc_cf_verify_challenged2114');
                    }
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('cname-selfprobe', '', '', ['host' => $cfCname, 'ok' => 1, 'code' => $probe_code, 'rr' => $probe_rr]);
                    }
                    return true;
                }
                if ($through_cf && ($cfMitigated === 'challenge' || $code === 403)) {
                    $challengeWitness = ['t' => time(), 'code' => $code, 'mitigated' => $cfMitigated, 'tokened' => ($probeHeaders !== [])];
                }
            }
            if ($i + 1 < $tries) {
                wpc_diag_sleep(2, 'cf-cname-verify');
            }
        }
        
        
        if ($challengeWitness !== null && function_exists('update_option')) {
            update_option('wpc_cf_verify_challenged2114', $challengeWitness, false);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('cname-selfprobe', '', '', ['host' => $cfCname, 'ok' => 0, 'code' => $probe_code, 'rr' => $probe_rr, 'why' => $probe_why]);
        }
        return false;
    }

    





    public function getCdnBypassToken() {
        $data = $this->cdnBypassReply('getCdnBypassToken');
        if ($data === false) {
            return false;
        }

        
        
        if (function_exists('update_option')) {
            update_option('wpc_cf_bypass_tok2114', (string) $data['token'], false);
        }
        return $data['token'];
    }

    




    public function getCdnBypassState()
    {
        $data = $this->cdnBypassReply('getCdnBypassState');
        if ($data === false) {
            return false;
        }
        $flag = function ($key) use ($data) {
            return array_key_exists($key, $data) && $data[$key] !== null ? filter_var($data[$key], FILTER_VALIDATE_BOOLEAN) : null;
        };
        return ['token' => (string) $data['token'], 'rotate_due' => $flag('rotate_due'), 'synced' => array_key_exists('pods_synced', $data) && $data['pods_synced'] !== null ? $data['pods_synced'] === true : null];
    }

    
    public static function isBypassToken($token)
    {
        return is_string($token) && preg_match('/^[A-Za-z0-9_.\-]{8,128}$/', $token) === 1;
    }

    private function cdnBypassReply($label)
    {
        $options = get_option(WPS_IC_OPTIONS);
        if (empty($options['api_key'])) {
            error_log('[WPC] ' . $label . ': no api_key in options');
            return false;
        }

        $response = wpc_tls_request('wp_remote_get',
            WPS_IC_KEYSURL . '?action=get_cf_bypass_token&apikey=' . $options['api_key'],
            ['timeout' => 15, 'sslverify' => wpc_service_sslverify(WPS_IC_KEYSURL)]
        );

        if (is_wp_error($response)) {
            error_log('[WPC] ' . $label . ': wp_remote_get error: ' . $response->get_error_message());
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($body['success']) || empty($body['data']['token'])) {
            error_log('[WPC] ' . $label . ': refused, status ' . (int) wp_remote_retrieve_response_code($response) . ', reason ' . (empty($body['success']) ? 'not-success' : 'no-token'));
            return false;
        }
        if (!self::isBypassToken($body['data']['token'])) {
            error_log('[WPC] ' . $label . ': refused, status ' . (int) wp_remote_retrieve_response_code($response) . ', reason token-shape');
            return false;
        }
        return (array) $body['data'];
    }


    public function retireRendererAllowRule($zoneId)
    {
        if (empty($zoneId)) {
            return false;
        }
        if (get_transient('wpc_cf_rr_gone_' . $zoneId)) {
            return true;
        }
        $held = $this->bypassRuleHeldReason($zoneId);
        if ($held !== '') {
            $this->noteRendererAllow($held);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('cf-renderer-retire-kept', '', '', ['zone' => substr((string) $zoneId, 0, 12), 'why' => $held]);
            }
            return false;
        }
        $custom = $this->removeOwnedFirewallRules($zoneId, [self::RENDERER_DESCRIPTION]);
        $access = $this->removeAccessRulesWhere($zoneId, function ($rule) {
            return isset($rule['notes'], $rule['configuration']['target'])
                && $rule['notes'] === WPC_CloudflareAPI::RENDERER_DESCRIPTION
                && $rule['configuration']['target'] === 'asn';
        });
        $clean = $custom['failed'] === 0 && !$custom['read_failed'] && $access['failed'] === 0 && !$access['read_failed'];
        if (function_exists('wpc_cache_first_log') && ($custom['removed'] > 0 || $access['removed'] > 0 || !$clean)) {
            wpc_cache_first_log($clean ? 'cf-renderer-retired' : 'cf-renderer-retire-failed', '', '', [
                'zone'    => substr((string) $zoneId, 0, 12),
                'rules'   => (int) $custom['removed'],
                'access'  => (int) $access['removed'],
            ]);
        }
        if ($clean) {
            set_transient('wpc_cf_rr_gone_' . $zoneId, 1, 12 * HOUR_IN_SECONDS);
        }
        $this->noteRendererAllow($clean ? 'retired' : 'retire-failed');
        return $clean;
    }

    
    private function bypassRuleHeldReason($zoneId)
    {
        $presented = (string) get_option('wpc_cf_bypass_tok2114', '');
        if (!self::isBypassToken($presented)) {
            return 'token-unknown';
        }
        $entry = $this->getFirewallCustomEntrypoint($zoneId);
        if (is_wp_error($entry)) {
            return (self::classifyResult($entry)['mode'] ?? '') === 'permission' ? 'waf-denied' : 'waf-unreadable';
        }
        $preceded = false;
        $owned = [self::BYPASS_DESCRIPTION, self::EXEMPT_DESCRIPTION, self::RENDERER_DESCRIPTION];
        foreach ($entry['rules'] as $rule) {
            if (($rule['description'] ?? '') !== self::BYPASS_DESCRIPTION) {
                if (!in_array($rule['description'] ?? '', $owned, true)
                    && (!array_key_exists('enabled', $rule) || !empty($rule['enabled']))
                    && in_array($rule['action'] ?? '', ['challenge', 'block', 'js_challenge', 'managed_challenge'], true)) {
                    $preceded = true;
                }
                continue;
            }
            if (empty($rule['enabled'])) {
                return 'bypass-disabled';
            }
            $expression = (string) ($rule['expression'] ?? '');
            $members = self::bypassMembers($expression);
            if (!in_array($presented, $members, true)) {
                return 'bypass-token';
            }
            foreach ($members as $member) {
                $expression = str_replace($this->bypassExpression($member), '1', $expression);
            }
            do {
                $previous = $expression;
                $expression = preg_replace('/\(\s*1\s*\)|\b1\s+or\s+1\b/', '1', $expression);
            } while ($expression !== $previous);
            if (trim($expression) !== '1') {
                return 'bypass-token';
            }
            if (($rule['action'] ?? '') !== 'skip') {
                return 'bypass-action';
            }
            $params = is_array($rule['action_parameters'] ?? null) ? $rule['action_parameters'] : [];
            $required = wps_ic_cf_rules::skip_rule()['action_parameters'];
            if (($params['ruleset'] ?? '') !== $required['ruleset']) {
                return 'bypass-coverage';
            }
            foreach (['products', 'phases'] as $part) {
                if (!is_array($params[$part] ?? null) || array_diff($required[$part], $params[$part]) !== []) {
                    return 'bypass-coverage';
                }
            }
            return $preceded ? 'bypass-preceded' : '';
        }
        return 'bypass-absent';
    }

    private function noteRendererAllow($state)
    {
        $record = get_option(wps_ic_cf_rules::AUDIT_OPTION);
        if (is_array($record)) {
            $record['checks']['renderer_allow'] = (string) $state;
            update_option(wps_ic_cf_rules::AUDIT_OPTION, $record, false);
        }
    }

    private function listAccessRules($zoneId)
    {
        $rules = [];
        for ($page = 1; $page <= 40; $page++) {
            $response = $this->getRequest('zones/' . $zoneId . '/firewall/access_rules/rules?page=' . $page . '&per_page=50');
            if (is_wp_error($response)) {
                return $response;
            }
            if (!isset($response['result']) || !is_array($response['result']) || (array_key_exists('success', $response) && !$response['success'])) {
                return new WP_Error('cloudflare_api_error', 'access rules unreadable');
            }
            $rules = array_merge($rules, $response['result']);
            if (count($response['result']) < 50) {
                break;
            }
        }
        return $rules;
    }

    private function removeAccessRulesWhere($zoneId, $match, $rules = null)
    {
        $out = ['removed' => 0, 'failed' => 0, 'read_failed' => false];
        if ($rules === null) {
            $rules = $this->listAccessRules($zoneId);
        }
        if (is_wp_error($rules)) {
            $out['read_failed'] = true;
            return $out;
        }
        foreach ($rules as $rule) {
            if (empty($rule['id']) || !call_user_func($match, $rule)) {
                continue;
            }
            $deleted = $this->deleteRequest('zones/' . $zoneId . '/firewall/access_rules/rules/' . $rule['id']);
            if (is_wp_error($deleted)) { $out['failed']++; } else { $out['removed']++; }
        }
        return $out;
    }

    private static function normalizeIp($ip)
    {
        $ip = strtolower(trim((string) $ip));
        $packed = @inet_pton($ip);
        return $packed === false ? $ip : (string) inet_ntop($packed);
    }

    
    
    
    
    
    
    public function addCdnHostExemptRule($zoneId) {
        if (!apply_filters('wpc_cf_cdn_host_exempt', true)) {
            return false;
        }
        $cdnHost = defined('WPS_IC_CF_CNAME') ? trim((string) get_option(WPS_IC_CF_CNAME, '')) : '';
        if ($cdnHost === '' || strpos($cdnHost, '"') !== false) {
            return false; 
        }
        $ruleDescription = self::EXEMPT_DESCRIPTION;
        $ruleExpression = 'http.host eq "' . $cdnHost . '"';
        $skipPhases = ['http_request_firewall_managed', 'http_ratelimit', 'http_request_sbfm'];

        $firstRuleId = '';
        $entrypoint = $this->getFirewallCustomEntrypoint($zoneId);
        if (is_wp_error($entrypoint)) {
            self::wpc_log_cf_rule_error('addCdnHostExemptRule', $entrypoint);
            return $entrypoint;
        }
        $wafRules = ['result' => ['id' => $entrypoint['ruleset'], 'rules' => $entrypoint['rules']]];
        if (!empty($wafRules['result']['rules'])) {
            $firstRuleId = !empty($wafRules['result']['rules'][0]['id']) ? (string) $wafRules['result']['rules'][0]['id'] : '';
            foreach ($wafRules['result']['rules'] as $rule) {
                if (!empty($rule['description']) && $rule['description'] === $ruleDescription) {
                    $deployedExpression = isset($rule['expression']) ? (string) $rule['expression'] : '';
                    $deployedEnabled = !array_key_exists('enabled', $rule) || !empty($rule['enabled']);
                    if ($deployedExpression === $ruleExpression && $deployedEnabled) {
                        return true;
                    }
                    $deployedRulesetId = (string) ($wafRules['result']['id'] ?? '');
                    if ($deployedRulesetId === '' || empty($rule['id'])) {
                        return false;
                    }
                    $reshaped = $rule;
                    $reshaped['expression'] = $ruleExpression;
                    $reshaped['enabled'] = true;
                    unset($reshaped['id'], $reshaped['version'], $reshaped['last_updated'], $reshaped['ref']);
                    $patched = $this->patchFirewallCustomRule($zoneId, $deployedRulesetId, (string) $rule['id'], $reshaped);
                    if (is_wp_error($patched)) {
                        self::wpc_log_cf_rule_error('addCdnHostExemptRule', $patched);
                        return $patched;
                    }
                    return !empty($patched['success']) ? true : $patched;
                }
            }
        }

        $exemptRule = [
            'action'            => 'skip',
            'description'       => $ruleDescription,
            'enabled'           => true,
            'expression'        => $ruleExpression,
            'action_parameters' => [
                'products' => ['uaBlock', 'bic', 'hot', 'securityLevel', 'rateLimit', 'waf'],
                'phases'   => $skipPhases,
                'ruleset'  => 'current',
            ],
        ];
        $ruleset = $this->getRequest("zones/$zoneId/rulesets");
        if (is_wp_error($ruleset)) {
            self::wpc_log_cf_rule_error('addCdnHostExemptRule', $ruleset);
            return $ruleset;
        }
        $rulesetId = '';
        if (!empty($ruleset['result'])) {
            foreach ($ruleset['result'] as $rs) {
                if (isset($rs['phase']) && $rs['phase'] === 'http_request_firewall_custom' && isset($rs['kind']) && $rs['kind'] === 'zone') {
                    $rulesetId = $rs['id'];
                    break;
                }
            }
        }
        $paramShapes = [
            $exemptRule['action_parameters'],
            ['products' => $exemptRule['action_parameters']['products'],
             'phases'   => array_values(array_diff($skipPhases, ['http_request_sbfm'])),
             'ruleset'  => 'current'],
            ['products' => $exemptRule['action_parameters']['products'], 'ruleset' => 'current'],
        ];
        $result = false;
        foreach ($paramShapes as $actionParams) {
            $exemptRule['action_parameters'] = $actionParams;
            if ($rulesetId !== '') {
                if ($firstRuleId !== '') {
                    $result = $this->postRequest("zones/$zoneId/rulesets/$rulesetId/rules",
                        $exemptRule + ['position' => ['before' => $firstRuleId]]);
                    if (!is_wp_error($result) && !empty($result['success'])) {
                        break;
                    }
                }
                $result = $this->postRequest("zones/$zoneId/rulesets/$rulesetId/rules", $exemptRule);
            } else {
                $result = $this->postRequest("zones/$zoneId/rulesets", ['name' => 'WPC Firewall Rules', 'kind' => 'zone', 'phase' => 'http_request_firewall_custom', 'rules' => [$exemptRule]]);
            }
            if (!is_wp_error($result) && !empty($result['success'])) {
                break;
            }
        }
        if (is_wp_error($result)) {
            self::wpc_log_cf_rule_error('addCdnHostExemptRule', $result);
            return $result;
        }
        return $result;
    }

    







    public function addCdnBypassRule($zoneId) {
        $skip = wps_ic_cf_rules::converge_skip($this, $zoneId);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('cf-skip-rule', '', '', ['outcome' => $skip['outcome'], 'twins' => (int) ($skip['twins'] ?? 0)]);
        }
        if (is_wp_error($skip['result'])) {
            self::wpc_log_cf_rule_error('addCdnBypassRule', $skip['result']);
        }
        return $skip['result'];
    }

    

    




    public function getFirewallCustomEntrypoint($zoneId)
    {
        $answer = $this->getRequest("zones/$zoneId/rulesets/phases/http_request_firewall_custom/entrypoint");
        if (is_wp_error($answer)) {
            $codes = array_map(function ($e) { return is_array($e) ? (int) ($e['code'] ?? 0) : 0; }, (array) $answer->get_error_data());
            if (in_array(10003, $codes, true) || stripos($answer->get_error_message(), 'could not find entrypoint') !== false) {
                return ['ruleset' => '', 'rules' => []];
            }
            return $answer;
        }
        return ['ruleset' => (string) ($answer['result']['id'] ?? ''),
            'rules' => isset($answer['result']['rules']) && is_array($answer['result']['rules']) ? $answer['result']['rules'] : []];
    }

    
    public function postFirewallCustomRule($zoneId, $rulesetId, array $rule)
    {
        if ($rulesetId === '') {
            return $this->postRequest("zones/$zoneId/rulesets", ['name' => 'WPC Firewall Rules', 'kind' => 'zone', 'phase' => 'http_request_firewall_custom', 'rules' => [$rule]]);
        }
        return $this->postRequest("zones/$zoneId/rulesets/$rulesetId/rules", $rule);
    }

    public function patchFirewallCustomRule($zoneId, $rulesetId, $ruleId, array $rule)
    {
        return $this->patchRequest("zones/$zoneId/rulesets/$rulesetId/rules/$ruleId", $rule);
    }

    public function deleteFirewallCustomRule($zoneId, $rulesetId, $ruleId)
    {
        return $this->deleteRequest("zones/$zoneId/rulesets/$rulesetId/rules/$ruleId");
    }

    
    public function hasLegacyBypassRule($zoneId)
    {
        $legacy = $this->getRequest('zones/' . $zoneId . '/firewall/rules');
        if (is_wp_error($legacy) || empty($legacy['result'])) {
            return false;
        }
        foreach ($legacy['result'] as $rule) {
            if (!empty($rule['description']) && $rule['description'] === wps_ic_cf_rules::SKIP_DESCRIPTION) {
                return true;
            }
        }
        return false;
    }

    public function wpc_find_bypass_rule($zoneId)
    {
        $found = ['ruleset' => '', 'rule' => '', 'expression' => '', 'legacy' => false, 'shape' => []];
        $ruleset = $this->getRequest("zones/$zoneId/rulesets");
        if (!is_wp_error($ruleset) && !empty($ruleset['result'])) {
            foreach ($ruleset['result'] as $rs) {
                if (!isset($rs['phase']) || $rs['phase'] !== 'http_request_firewall_custom'
                    || !isset($rs['kind']) || $rs['kind'] !== 'zone') {
                    continue;
                }
                $detail = $this->getRequest("zones/$zoneId/rulesets/" . $rs['id']);
                if (!is_wp_error($detail) && !empty($detail['result']['rules'])) {
                    foreach ($detail['result']['rules'] as $rule) {
                        if (!empty($rule['description']) && $rule['description'] === 'Optimizer Bypass [DO NOT EDIT]' && !empty($rule['id'])) {
                            $found['ruleset']    = (string) $rs['id'];
                            $found['rule']       = (string) $rule['id'];
                            $found['expression'] = isset($rule['expression']) ? (string) $rule['expression'] : '';
                            $found['shape']      = $rule;
                            return $found;
                        }
                    }
                }
                break;
            }
        }
        $legacy = $this->getRequest('zones/' . $zoneId . '/firewall/rules');
        if (!is_wp_error($legacy) && !empty($legacy['result'])) {
            foreach ($legacy['result'] as $rule) {
                if (!empty($rule['description']) && $rule['description'] === 'Optimizer Bypass [DO NOT EDIT]') {
                    $found['legacy'] = true;
                    break;
                }
            }
        }
        return $found;
    }

    











    public function rotateCdnBypassToken($zoneId, $tighten = true)
    {
        $options = get_option(WPS_IC_OPTIONS);
        if (empty($options['api_key'])) {
            error_log('[WPC] rotateCdnBypassToken: no api_key in options');
            return false;
        }
        if (empty($zoneId)) {
            error_log('[WPC] rotateCdnBypassToken: no zone');
            return false;
        }

        
        
        $deployedRule = $this->wpc_find_bypass_rule($zoneId);
        if ($deployedRule['rule'] === '') {
            if ($deployedRule['legacy']) {
                error_log('[WPC] rotateCdnBypassToken: rule exists only under the deprecated firewall/rules API — not rotating');
                return 'legacy-rule';
            }
            return $this->addCdnBypassRule($zoneId);
        }

        $keysResponse = wpc_tls_request('wp_remote_get',
            WPS_IC_KEYSURL . '?action=rotate_cf_bypass_token&apikey=' . urlencode((string) $options['api_key']),
            ['timeout' => (int) apply_filters('wpc_cf_keys_timeout', 20), 'sslverify' => wpc_service_sslverify(WPS_IC_KEYSURL)]
        );
        if (is_wp_error($keysResponse)) {
            error_log('[WPC] rotateCdnBypassToken: keys request error: ' . $keysResponse->get_error_message());
            return false;
        }
        if ((int) wp_remote_retrieve_response_code($keysResponse) === 429) {
            error_log('[WPC] rotateCdnBypassToken: rate limited (1/apikey/hour)');
            return 'rate-limited';
        }
        if ((int) wp_remote_retrieve_response_code($keysResponse) === 503) {
            error_log('[WPC] rotateCdnBypassToken: keys could not sync its pods, nothing stored');
            return 'pods-refused';
        }
        $keysBody = json_decode(wp_remote_retrieve_body($keysResponse), true);
        if (empty($keysBody['success']) || empty($keysBody['data']['token'])) {
            error_log('[WPC] rotateCdnBypassToken: refused, status ' . (int) wp_remote_retrieve_response_code($keysResponse) . ', reason ' . (empty($keysBody['success']) ? 'not-success' : 'no-token'));
            return false;
        }
        if (!self::isBypassToken($keysBody['data']['token'])) {
            error_log('[WPC] rotateCdnBypassToken: refused, status ' . (int) wp_remote_retrieve_response_code($keysResponse) . ', reason token-shape');
            return false;
        }
        $newToken  = (string) $keysBody['data']['token'];
        $newExpression = $this->bypassExpression($newToken);

        $unionExpression = $this->widenBypassRule($zoneId, $deployedRule, $newToken, $newExpression);
        if ($unionExpression === false) {
            return false;
        }

        $synced = ($keysBody['data']['pods_synced'] ?? null) === true;
        if ($tighten && $synced) {
            $this->scheduleBypassTighten($zoneId, $newExpression);
        }

        return ['rotated' => true, 'union' => $unionExpression, 'expression' => $newExpression,
                'pods_synced' => $synced];
    }

    






    public function adoptCdnBypassToken($zoneId, $token, array $deployedRule, $synced = false)
    {
        $token = (string) $token;
        if (!self::isBypassToken($token) || empty($zoneId)) {
            return false;
        }
        $expression = $this->bypassExpression($token);
        $union = $this->widenBypassRule($zoneId, $deployedRule, $token, $expression);
        if ($union !== false && $synced) {
            $this->scheduleBypassTighten($zoneId, $expression);
        }
        return $union;
    }

    private function bypassExpression($token)
    {
        return 'any(http.request.headers["x-origin-auth"][*] == "' . $token . '")';
    }

    
    public static function bypassMembers($expression)
    {
        if (preg_match_all('/headers\["x-origin-auth"\]\[\*\]\s*==\s*"([^"]+)"/', (string) $expression, $found) < 1) {
            return [];
        }
        return array_values(array_unique($found[1]));
    }

    





    public function scheduleBypassNarrow($zoneId, $token, $deployedExpression)
    {
        $members = self::bypassMembers($deployedExpression);
        if (count($members) < 2) {
            return 'none';
        }
        if (!self::isBypassToken((string) $token) || !in_array((string) $token, $members, true)) {
            return 'absent';
        }
        $expression = $this->bypassExpression((string) $token);
        if (function_exists('wp_next_scheduled') && wp_next_scheduled('wpc_cf_bypass_tighten', [(string) $zoneId, $expression]) !== false) {
            return 'pending';
        }
        $this->scheduleBypassTighten($zoneId, $expression);
        return 'scheduled';
    }

    
    private function widenBypassRule($zoneId, array $deployedRule, $newToken, $newExpression)
    {
        $unionExpression = $newExpression;
        if ($deployedRule['expression'] !== ''
            && strpos($deployedRule['expression'], $newToken) === false) {
            $unionExpression = '(' . $newExpression . ') or (' . $deployedRule['expression'] . ')';
        }

        $patchResult = $this->wpc_write_bypass_expression($zoneId, $deployedRule, $unionExpression);
        if ($patchResult === false || is_wp_error($patchResult) || empty($patchResult['success'])) {
            error_log('[WPC] bypass rule re-key failed — the OLD token is still live, so the lane is not broken');
            return false;
        }
        if (function_exists('update_option')) {
            update_option('wpc_cf_bypass_tok2114', $newToken, false);
        }
        return $unionExpression;
    }

    private function scheduleBypassTighten($zoneId, $expression)
    {
        if (function_exists('wp_schedule_single_event')) {
            $tightenDelay = (int) apply_filters('wpc_cf_bypass_tighten_delay', 20 * MINUTE_IN_SECONDS);
            wp_schedule_single_event(time() + $tightenDelay, 'wpc_cf_bypass_tighten', [(string) $zoneId, (string) $expression]);
        }
    }

    public function wpc_write_bypass_expression($zoneId, $deployedRule, $expression)
    {
        if (empty($deployedRule['ruleset']) || empty($deployedRule['rule']) || $expression === '') {
            return false;
        }
        $ruleBody = [
            'action'      => 'skip',
            'description' => 'Optimizer Bypass [DO NOT EDIT]',
            'enabled'     => true,
            'expression'  => $expression,
        ];
        $ruleBody['action_parameters'] = (!empty($deployedRule['shape']['action_parameters']))
            ? $deployedRule['shape']['action_parameters']
            : ['products' => ['zoneLockdown', 'uaBlock', 'bic', 'hot', 'securityLevel', 'rateLimit', 'waf']];
        return $this->patchRequest(
            'zones/' . $zoneId . '/rulesets/' . $deployedRule['ruleset'] . '/rules/' . $deployedRule['rule'],
            $ruleBody
        );
    }

    



    public function tightenCdnBypassRule($zoneId, $expression)
    {
        $deployedRule = $this->wpc_find_bypass_rule($zoneId);
        if ($deployedRule['rule'] === '' || $deployedRule['expression'] === $expression) {
            return false;
        }
        if (strpos($deployedRule['expression'], $expression) === false) {
            error_log('[WPC] tightenCdnBypassRule: deployed rule no longer contains the token we minted — a newer rotation won, standing down');
            return false;
        }
        return $this->wpc_write_bypass_expression($zoneId, $deployedRule, $expression);
    }

    





    public function removeCdnBypassRule($zoneId) {
        $out = $this->removeOwnedFirewallRules($zoneId, [self::BYPASS_DESCRIPTION]);
        return $out['removed'] > 0;
    }

    
    public function removeOwnedFirewallRules($zoneId, array $descriptions)
    {
        $out = ['removed' => 0, 'failed' => 0, 'read_failed' => false];

        $ruleset = $this->getRequest("zones/$zoneId/rulesets");
        if (is_wp_error($ruleset)) {
            $out['read_failed'] = true;
        } elseif (!empty($ruleset['result'])) {
            foreach ($ruleset['result'] as $rs) {
                if (isset($rs['phase']) && $rs['phase'] === 'http_request_firewall_custom' && isset($rs['kind']) && $rs['kind'] === 'zone') {
                    $detail = $this->getRequest("zones/$zoneId/rulesets/" . $rs['id']);
                    if (is_wp_error($detail)) {
                        $out['read_failed'] = true;
                    } elseif (!empty($detail['result']['rules'])) {
                        foreach ($detail['result']['rules'] as $rule) {
                            if (!empty($rule['description']) && in_array($rule['description'], $descriptions, true) && !empty($rule['id'])) {
                                $deleted = $this->deleteRequest("zones/$zoneId/rulesets/" . $rs['id'] . '/rules/' . $rule['id']);
                                if (is_wp_error($deleted)) { $out['failed']++; } else { $out['removed']++; }
                            }
                        }
                    }
                    break;
                }
            }
        }

        $url = 'zones/' . $zoneId . '/firewall/rules';
        $existing = $this->getRequest($url);
        if (is_wp_error($existing)) {
            $out['read_failed'] = true;
        } elseif (!empty($existing['result'])) {
            foreach ($existing['result'] as $rule) {
                if (!empty($rule['description']) && in_array($rule['description'], $descriptions, true) && !empty($rule['id'])) {
                    $deleted = $this->deleteRequest($url . '/' . $rule['id']);
                    if (is_wp_error($deleted)) { $out['failed']++; } else { $out['removed']++; }
                }
            }
        }
        return $out;
    }

    
    public static function teardownOwned($token, $zoneId, $cnameHost = '')
    {
        $steps = [];
        $token = trim((string) $token);
        $zoneId = trim((string) $zoneId);
        $cnameHost = trim((string) $cnameHost);
        $exemptKept = $cnameHost !== '';
        if ($token === '' || $zoneId === '') {
            foreach (['cache_rules', 'waf_rules', 'renderer_access', 'ip_whitelist'] as $step) {
                $steps[$step] = ['status' => 'skipped', 'why' => 'no-credentials'];
            }
            self::forgetOwnedCacheState();
            return ['steps' => $steps, 'dns_kept' => $cnameHost, 'host_exempt_kept' => $exemptKept];
        }
        $sdk = new self($token);
        $steps['cache_rules'] = $sdk->removeOwnedCacheRules($zoneId);
        try {
            $owned = [self::BYPASS_DESCRIPTION, self::RENDERER_DESCRIPTION];
            if (!$exemptKept) {
                $owned[] = self::EXEMPT_DESCRIPTION;
            }
            $waf = $sdk->removeOwnedFirewallRules($zoneId, $owned);
            $steps['waf_rules'] = ($waf['failed'] > 0 || $waf['read_failed'])
                ? ['status' => 'failed', 'removed' => (int) $waf['removed']]
                : ['status' => 'ok', 'removed' => (int) $waf['removed']];
        } catch (\Throwable $e) {
            $steps['waf_rules'] = ['status' => 'failed', 'removed' => 0];
        }
        if ($exemptKept) {
            $steps['host_exempt'] = ['status' => 'kept', 'host' => $cnameHost];
        }
        foreach (['renderer_access' => self::RENDERER_DESCRIPTION, 'ip_whitelist' => self::WHITELIST_NOTE] as $step => $note) {
            try {
                $answer = $sdk->removeIpAccessRuleByNote($zoneId, $note);
                $steps[$step] = is_string($answer) ? ['status' => 'failed'] : ['status' => 'ok'];
            } catch (\Throwable $e) {
                $steps[$step] = ['status' => 'failed'];
            }
        }
        if ($steps['waf_rules']['status'] === 'ok' && $steps['renderer_access']['status'] === 'ok' && function_exists('delete_transient')) {
            delete_transient('wpc_cf_rr_gone_' . $zoneId);
        }
        self::forgetOwnedCacheState();
        return ['steps' => $steps, 'dns_kept' => $cnameHost, 'host_exempt_kept' => $exemptKept];
    }

    private static function forgetOwnedCacheState()
    {
        foreach ([wps_ic_cf_rules::OPTION_CONVERGED, 'wpc_cf_devkey_verified', wps_ic_cf_rules::AUDIT_OPTION, WPC_CF_VARY_IMAGES_OPTION] as $option) {
            delete_option($option);
        }
        foreach ([wps_ic_cf_rules::WAIT_TRANSIENT, wps_ic_cf_rules::WAIT_SKIP_TRANSIENT, 'wpc_cf_selftest_gate'] as $transient) {
            delete_transient($transient);
        }
        if (!function_exists('_get_cron_array') || !function_exists('wp_unschedule_event')) {
            return;
        }
        $ownedHooks = [wps_ic_cf_rules::AUDIT_EVENT, 'wpc_cf_selftest', 'wpc_cf_rules_converge', 'wpc_cf_devkey_edge'];
        foreach ((array) _get_cron_array() as $timestamp => $hooks) {
            foreach ($ownedHooks as $hook) {
                foreach ($hooks[$hook] ?? [] as $event) {
                    wp_unschedule_event($timestamp, $hook, $event['args'] ?? []);
                }
            }
        }
    }


    public function whitelistIPs($zoneId, ?array $list = null)
    {
        $list = $list !== null ? $list : wps_ic_cf_rules::egress_list(false);
        $ipList = isset($list['ips']) && is_array($list['ips']) ? $list['ips'] : [];
        if (empty($ipList)) {
            error_log('[WPC] whitelistIPs: no egress addresses to allow');
            return false;
        }
        $version = isset($list['version']) ? (string) $list['version'] : 'static';
        $retired = array_map([__CLASS__, 'normalizeIp'], self::RETIRED_ACCESS_IPS);
        $this->ipAllowVerified = false;

        $existing = $this->listAccessRules($zoneId);
        if (is_wp_error($existing)) {
            return $existing;
        }
        $present = self::activeAllowIps($existing);

        $wanted = [];
        $failed = [];
        $attempted = 0;
        foreach ($ipList as $ip) {
            $key = self::normalizeIp($ip);
            if (in_array($key, $retired, true)) {
                continue;
            }
            $wanted[$key] = true;
            if (isset($present[$key])) {
                continue;
            }
            $attempted++;
            $success = $this->addIpAccessRule($zoneId, $ip, $version);
            if (is_wp_error($success) || $success === false) {
                $failed[] = $ip;
            }
        }

        $sweep = function ($rules, $verified) use ($zoneId, $wanted, $retired) {
            $this->removeAccessRulesWhere($zoneId, function ($rule) use ($wanted, $retired, $verified) {
                $note = (string) ($rule['notes'] ?? '');
                $ip = self::normalizeIp($rule['configuration']['value'] ?? '');
                if (($rule['mode'] ?? '') !== 'whitelist' || !in_array($rule['configuration']['target'] ?? '', ['ip', 'ip6'], true)) {
                    return false;
                }
                if (in_array($ip, $retired, true)) {
                    return self::isOurAccessNote($note);
                }
                return $verified && strpos($note, self::WHITELIST_NOTE . ' v:') === 0 && !isset($wanted[$ip]);
            }, $rules);
        };
        if (!empty($failed)) {
            $sweep($existing, false);
            return new WP_Error('cloudflare_api_error',
                'Unable to whitelist IPs: ' . count($failed) . ' of ' . $attempted
                . ' failed (' . implode(', ', array_slice($failed, 0, 3)) . ')', $failed);
        }
        $readBack = $existing;
        if ($attempted > 0) {
            $readBack = $this->listAccessRules($zoneId);
        }
        if (is_wp_error($readBack)) {
            $sweep($existing, false);
            return $readBack;
        }
        $this->ipAllowVerified = $wanted !== [] && !array_diff_key($wanted, self::activeAllowIps($readBack));
        $sweep($readBack, $this->ipAllowVerified);
        return true;
    }

    public $ipAllowVerified = false;

    private static function activeAllowIps(array $rules)
    {
        $active = [];
        foreach ($rules as $rule) {
            if (in_array($rule['configuration']['target'] ?? '', ['ip', 'ip6'], true) && ($rule['mode'] ?? '') === 'whitelist') {
                $active[self::normalizeIp($rule['configuration']['value'] ?? '')] = true;
            }
        }
        return $active;
    }

    private static function isOurAccessRuleShape($rule, $note)
    {
        $targets = $note === self::WHITELIST_NOTE ? ['ip', 'ip6'] : ['asn'];
        return ($rule['mode'] ?? '') === 'whitelist' && in_array($rule['configuration']['target'] ?? '', $targets, true);
    }

    public function whitelistOutcome($zoneId, ?array $list = null)
    {
        $result = $this->whitelistIPs($zoneId, $list);
        if ($result === true && !$this->ipAllowVerified) {
            return ['ok' => false, 'mode' => 'unknown', 'detail' => 'Cloudflare did not list every allow address after the write'];
        }
        return self::classifyResult($result);
    }

    public static function isOurAccessNote($note)
    {
        $note = (string) $note;
        return $note === self::WHITELIST_NOTE || strpos($note, self::WHITELIST_NOTE . ' v:') === 0;
    }


    public function removeWhitelistIP($zoneId)
    {
        $r = [];
        $r[] = $this->removeIpAccessRuleByNote($zoneId, 'WP Compress API Endpoint');


        return $r;
    }

    public function removeIpAccessRuleByNote($zoneId, $note)
    {
        $url = 'zones/' . $zoneId . '/firewall/access_rules/rules';
        $allRules = [];
        $page = 1;
        $perPage = 50; 

        do {
            
            $response = $this->getRequest($url . "?page=$page&per_page=$perPage");

            if (is_wp_error($response)) {
                return $response->get_error_message();
            }

            if (!empty($response['result'])) {
                $allRules = array_merge($allRules, $response['result']);
            }

            $page++;
        } while (!empty($response['result'])); 

        if (!empty($allRules)) {
            foreach ($allRules as $rule) {
                if (!empty($rule['notes']) && ($rule['notes'] === $note || ($note === self::WHITELIST_NOTE && self::isOurAccessNote($rule['notes']))) && self::isOurAccessRuleShape($rule, $note)) {
                    $r = $this->deleteRequest('zones/' . $zoneId . '/firewall/access_rules/rules/' . $rule['id']);
                    if (is_wp_error($r)) {
                        return $r->get_error_message();
                    }
                }
            }
            return true;
        }

        return false;
    }

    public function deleteRequest($endpoint)
    {
        $url = $this->apiBase . $endpoint;

        $response = wp_remote_request($url, ['method' => 'DELETE', 'headers' => $this->getHeaders(), 'timeout' => (int) apply_filters('wpc_cf_api_timeout', 8),]);

        return $this->noteWrite($endpoint, [], $this->processResponse($response));
    }

    public function removeFirewallRule($zoneId, $ip)
    {
        $url = 'zones/' . $zoneId . '/firewall/rules';

        
        $response = $this->getRequest($url);

        if (is_wp_error($response)) {
            return $response->get_error_message();
        }

        if (!empty($response['result'])) {
            $expectedExpression = "ip.src in {$ip}";

            foreach ($response['result'] as $rule) {
                if ($rule['filter']['expression'] === $expectedExpression) {

                    $ruleId = $rule['id'];
                    $this->deleteRequest('zones/' . $zoneId . '/firewall/rules/' . $ruleId);
                    return true;
                }
            }
        }
    }

    public function addFirewallRule($zoneId, $ip)
    {
        $url = 'zones/' . $zoneId . '/firewall/rules';
        $body = ["action" => "allow", "description" => "WP Compress API - IPv6 Range", "filter" => ["expression" => "ip.src in {\"$ip\"}", "paused" => false]];

        $response = $this->postRequest($url, $body);
    }

    public function addIpAccessRule($zoneId, $ip, $version = '')
    {
        $url = 'zones/' . $zoneId . "/firewall/access_rules/rules";

        $note = (string) $version === '' ? self::WHITELIST_NOTE : self::WHITELIST_NOTE . ' v:' . $version;
        $body = ["mode" => 'whitelist', "configuration" => ["target" => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? "ip6" : "ip", "value" => $ip,], "notes" => $note];

        $response = $this->postRequest($url, $body);
        
        if (is_wp_error($response)) {

            if ($response->get_error_message() == 'firewallaccessrules.api.duplicate_of_existing') {
                $error = 'Invalid request headers - Invalid API Token.';
                return true;
            }

            return false;
        } else {
            return true;
        }
    }

    public function removeIpAccessRule($zoneId, $ip)
    {
        $url = 'zones/' . $zoneId . '/firewall/access_rules/rules';

        
        $response = $this->getRequest($url);

        if (is_wp_error($response)) {
            return $response->get_error_message();
        }

        if (!empty($response['result'])) {
            foreach ($response['result'] as $rule) {
                if (strpos($ip, ':') !== false) {
                    $expandedIp = $this->expandIPv6($ip);
                }

                if ($rule['configuration']['value'] === $ip || (strpos($ip, ':') !== false && $rule['configuration']['value'] === $expandedIp)) {

                    $ruleId = $rule['id'];
                    $r = 'found ip ' . $ip . "\r\n";
                    
                    return $r;
                }
            }
        }
    }

    public function expandIPv6($ip)
    {
        
        $segments = explode(':', $ip);

        
        if (strpos($ip, '::') !== false) {
            $missingSegments = 8 - count($segments) + 1; 
            $expandedSegments = [];
            foreach ($segments as $segment) {
                if ($segment === '') {
                    
                    for ($i = 0; $i < $missingSegments; $i++) {
                        $expandedSegments[] = '0000';
                    }
                } else {
                    $expandedSegments[] = $segment;
                }
            }
            $segments = $expandedSegments;
        }

        
        foreach ($segments as &$segment) {
            $segment = str_pad($segment, 4, '0', STR_PAD_LEFT);
        }

        
        return implode(':', $segments);
    }


    public function setRocketLoader($zoneId, $value)
    {
        if (!in_array($value, ['on', 'off'])) {
            return new WP_Error('invalid_value', 'Value must be "on" or "off"');
        }

        return $this->patchRequest("zones/$zoneId/settings/rocket_loader", ['value' => $value]);
    }


    private function patchRequest($endpoint, $body = [])
    {
        $url = $this->apiBase . $endpoint;

        $response = wp_remote_request($url, ['method' => 'PATCH', 'headers' => $this->getHeaders(), 'body' => json_encode($body), 'timeout' => (int) apply_filters('wpc_cf_api_timeout', 8),]);

        return $this->noteWrite($endpoint, $body, $this->processResponse($response));
    }


    public function updateWPCCacheConfig($zoneId, $staticAssetsEnabled, $htmlCacheMode)
    {
        $results = [];
        $results['debug'] = [];

        
        $results['debug']['input'] = ['zoneId' => $zoneId, 'staticAssetsEnabled' => $staticAssetsEnabled, 'htmlCacheMode' => $htmlCacheMode];

        
        $anyCacheEnabled = $staticAssetsEnabled || ($htmlCacheMode !== 'off');
        $results['debug']['anyCacheEnabled'] = $anyCacheEnabled;

        
        if ($anyCacheEnabled) {
            $results['debug']['bypass_action'] = 'ensuring current domain is in rule';
            $bypassResult = $this->addCacheRule($zoneId, $this->getBypassRule(), ['index' => 1]);
            $results['bypass'] = $bypassResult;
            if (is_wp_error($bypassResult)) {
                $results['debug']['bypass_error'] = $bypassResult->get_error_message();
            }
        } else {
            $results['debug']['bypass_action'] = 'removing current domain from rule';
            $results['bypass'] = $this->deleteCacheRuleByRef($zoneId, WPC_BYPASS_RULE_REF);
        }

        
        if ($staticAssetsEnabled) {
            $results['debug']['static_action'] = 'ensuring current domain is in rule';
            $staticResult = $this->addCacheRule($zoneId, $this->getStaticAssetsRule());
            $results['static'] = $staticResult;
            if (is_wp_error($staticResult)) {
                $results['debug']['static_error'] = $staticResult->get_error_message();
            }
        } else {
            $results['debug']['static_action'] = 'removing current domain from rule';
            $results['static'] = $this->deleteCacheRuleByRef($zoneId, WPC_STATIC_RULE_REF);
        }

        
        if ($htmlCacheMode === 'home' || $htmlCacheMode === 'all') {
            $results['debug']['homepage_action'] = 'ensuring current domain is in rule';
            $homepageResult = $this->addCacheRule($zoneId, $this->getHomepageHTMLRule());
            $results['homepage'] = $homepageResult;
            if (is_wp_error($homepageResult)) {
                $results['debug']['homepage_error'] = $homepageResult->get_error_message();
            } else {
                $results['fullhtml'] = $this->deleteCacheRuleByRef($zoneId, WPC_FULLHTML_RULE_REF);
            }
        } else {
            $results['debug']['homepage_action'] = 'removing current domain from rule';
            $results['homepage'] = $this->deleteCacheRuleByRef($zoneId, WPC_HOMEPAGE_RULE_REF);
        }

        
        if ($htmlCacheMode === 'all') {
            $results['debug']['fullhtml_action'] = 'ensuring current domain is in rule';
            $fullhtmlResult = $this->addCacheRule($zoneId, $this->getFullHTMLRule());
            $results['fullhtml'] = $fullhtmlResult;
            if (is_wp_error($fullhtmlResult)) {
                $results['debug']['fullhtml_error'] = $fullhtmlResult->get_error_message();
            } else {
                $results['homepage'] = $this->deleteCacheRuleByRef($zoneId, WPC_HOMEPAGE_RULE_REF);
            }
        } else {
            $results['debug']['fullhtml_action'] = 'removing current domain from rule';
            $results['fullhtml'] = $this->deleteCacheRuleByRef($zoneId, WPC_FULLHTML_RULE_REF);
        }


        $results['debug']['tiered_cache_action'] = 'enabling (tag purge is tier-agnostic)';
        $results['tiered_cache'] = $this->enableTieredCache($zoneId);

        return $results;
    }


    public function addCacheRule($zoneId, $rule, $position = null)
    {
        $ruleRef = $rule['ref'];

        
        $existingRule = $this->findCacheRuleByRef($zoneId, $ruleRef);

        if ($existingRule) {

            $currentDomains = $this->getCurrentDomainVariations();
            return $this->addDomainsToRule($zoneId, $ruleRef, $currentDomains);
        }

        
        $rulesetId = $this->getCacheRulesRulesetId($zoneId);

        
        if (is_wp_error($rulesetId)) {
            return $this->writeCacheRule($zoneId, $ruleRef, 'postRequest', "zones/$zoneId/rulesets", ['name' => 'Cache Rules', 'kind' => 'zone', 'phase' => 'http_request_cache_settings', 'rules' => [$rule]]);
        }

        
        $body = $rule;
        if ($position !== null) {
            $body['position'] = $position;
        }

        
        return $this->writeCacheRule($zoneId, $ruleRef, 'postRequest', "zones/$zoneId/rulesets/$rulesetId/rules", $body);
    }

    
    public function patchCacheRule($zoneId, $ruleId, array $rule)
    {
        $rulesetId = $this->getCacheRulesRulesetId($zoneId);
        if (is_wp_error($rulesetId)) { return $rulesetId; }
        return $this->writeCacheRule($zoneId, $rule['ref'] ?? '', 'patchRequest', "zones/$zoneId/rulesets/$rulesetId/rules/$ruleId", $rule);
    }


    public function listPageRules($zoneId)
    {
        return $this->getRequest("zones/$zoneId/pagerules");
    }


    public function getZoneCacheState($zoneId)
    {
        $out = [];
        $cl = $this->getRequest("zones/$zoneId/settings/cache_level");
        $out['cache_level'] = is_wp_error($cl) ? ('ERR: ' . $cl->get_error_message()) : ($cl['result']['value'] ?? ($cl['value'] ?? 'unknown'));
        $apo = $this->getRequest("zones/$zoneId/settings/automatic_platform_optimization");
        $out['apo'] = is_wp_error($apo) ? ('ERR: ' . $apo->get_error_message()) : ($apo['result']['value'] ?? ($apo['value'] ?? 'unknown'));
        $cr = $this->getRequest("zones/$zoneId/cache/cache_reserve");
        $out['cache_reserve'] = is_wp_error($cr) ? ('ERR: ' . $cr->get_error_message()) : ($cr['result']['value'] ?? ($cr['value'] ?? 'unknown'));


        $tc = $this->getRequest("zones/$zoneId/argo/tiered_caching");
        $out['tiered_caching'] = is_wp_error($tc) ? ('ERR: ' . $tc->get_error_message()) : ($tc['result']['value'] ?? ($tc['value'] ?? 'unknown'));
        $st = $this->getRequest("zones/$zoneId/cache/tiered_cache_smart_topology_enable");
        $out['smart_tiered_topology'] = is_wp_error($st) ? ('ERR: ' . $st->get_error_message()) : ($st['result']['value'] ?? ($st['value'] ?? 'unknown'));


        $rt = $this->getRequest("zones/$zoneId/cache/regional_tiered_cache");
        $out['regional_tiered_cache'] = is_wp_error($rt) ? ('ERR: ' . $rt->get_error_message()) : ($rt['result']['value'] ?? ($rt['value'] ?? 'unknown'));
        $wr = $this->getRequest("zones/$zoneId/workers/routes");
        if (is_wp_error($wr)) {
            $out['worker_routes'] = 'ERR: ' . $wr->get_error_message();
        } else {
            $wrl = (isset($wr['result']) && is_array($wr['result'])) ? $wr['result'] : (is_array($wr) ? $wr : []);
            $out['worker_routes'] = array_map(function ($w) {
                return ['pattern' => $w['pattern'] ?? '', 'script' => $w['script'] ?? ($w['script_name'] ?? '(none)')];
            }, $wrl);
        }
        return $out;
    }


    public function enableTieredCache($zoneId)
    {
        $out = [];
        $r1 = $this->patchRequest("zones/$zoneId/cache/tiered_cache_smart_topology_enable", ['value' => 'on']);
        $out['smart_topology_on'] = is_wp_error($r1) ? ('ERR: ' . $r1->get_error_message()) : (!empty($r1['success']) ? 'ok' : ($r1['errors'][0]['message'] ?? 'fail'));
        $r2 = $this->patchRequest("zones/$zoneId/argo/tiered_caching", ['value' => 'on']);
        $out['tiered_caching_on'] = is_wp_error($r2) ? ('ERR: ' . $r2->get_error_message()) : (!empty($r2['success']) ? 'ok' : ($r2['errors'][0]['message'] ?? 'fail'));
        return $out;
    }

    












    public function probeDeviceKeySupport($zoneId)
    {
        $ref = self::DEVICE_KEY_PROBE_REF;
        $out = ['supported' => false, 'detail' => ''];
        try {
            
            $rule = [
                'ref'         => $ref,
                'action'      => 'set_cache_settings',
                'description' => '[DO NOT EDIT] WPC device-key capability probe (auto-removed)',
                'enabled'     => false,
                'expression'  => self::DEVICE_KEY_PROBE_EXPRESSION,
                'action_parameters' => [
                    'cache'     => true,
                    'edge_ttl'  => ['mode' => 'respect_origin'],
                    'cache_key' => ['cache_by_device_type' => true],
                ],
            ];
            $add = $this->addCacheRule($zoneId, $rule);
            if (is_wp_error($add)) {
                $out['detail'] = 'add rejected: ' . $add->get_error_message();
                return $out;
            }
            if (is_array($add) && empty($add['success']) && !empty($add['errors'][0]['message'])) {
                $out['detail'] = 'add rejected: ' . $add['errors'][0]['message'];
                return $out;
            }
            $back = $this->findCacheRuleByRef($zoneId, $ref);
            if (!is_array($back)) {
                $out['detail'] = 'probe rule not found after create';
                return $out;
            }
            $ap = (isset($back['action_parameters']) && is_array($back['action_parameters']))
                ? $back['action_parameters'] : [];
            $out['supported'] = !empty($ap['cache_key']['cache_by_device_type']);
            $out['detail'] = $out['supported']
                ? 'zone echoed cache_by_device_type back'
                : 'zone accepted the rule but dropped cache_by_device_type';
            return $out;
        } catch (\Throwable $e) {
            $out['detail'] = 'threw: ' . substr($e->getMessage(), 0, 90);
            return $out;
        } finally {
            
            try { $this->deleteCacheRuleByRef($zoneId, $ref); } catch (\Throwable $e) {}
        }
    }

    







    public function getTieredCacheState($zoneId)
    {
        try {
            $r = $this->getRequest("zones/$zoneId/argo/tiered_caching");
            if (is_wp_error($r) || empty($r['success'])) {
                return false;
            }
            $v = isset($r['result']['value']) ? strtolower((string) $r['result']['value']) : '';
            return $v === 'on';
        } catch (\Throwable $e) {
            return false;
        }
    }

    private const TIERED_CACHE_PATHS = [
        'smart_topology' => 'cache/tiered_cache_smart_topology_enable',
        'tiered_caching' => 'argo/tiered_caching',
        'regional_tiered' => 'cache/regional_tiered_cache',
    ];

    private static function isRegionalTieredPlanUnavailable($answer)
    {
        if (!is_wp_error($answer) || $answer->get_error_code() !== 'cloudflare_http_error') {
            return false;
        }
        $error = $answer->get_error_data();
        if (!in_array($error['status'], [400, 403], true)) {
            return false;
        }
        $body = json_decode($error['body'], true);
        foreach ((array) ($body['errors'] ?? []) as $detail) {
            $message = $detail['message'] ?? null;
            if (is_string($message) && stripos($message, 'not available for your plan') !== false) {
                return true;
            }
        }
        return false;
    }

    private function getTieredCacheValues($zoneId)
    {
        $values = [];
        foreach (self::TIERED_CACHE_PATHS as $setting => $path) {
            $answer = $this->getRequest("zones/$zoneId/$path", [], true, true);
            $values[$setting] = null;
            if ($setting === 'regional_tiered' && self::isRegionalTieredPlanUnavailable($answer)) {
                $values[$setting] = 'unavailable';
                continue;
            }
            if (!is_array($answer) || (array_key_exists('success', $answer) && !$answer['success'])) {
                continue;
            }
            $value = $answer['result']['value'] ?? $answer['value'] ?? null;
            if ($value === 'off' && ($answer['result']['editable'] ?? $answer['editable'] ?? null) === false) {
                $values[$setting] = 'unavailable';
            } elseif (in_array($value, ['on', 'off'], true)) {
                $values[$setting] = $value;
            }
        }
        return $values;
    }

    public function readTieredCacheSettings($zoneId)
    {
        $values = $this->getTieredCacheValues($zoneId);
        return in_array(null, $values, true) ? null : $values;
    }

    public function disableTieredCache($zoneId, array $previousSettings = ['smart_topology' => 'off', 'tiered_caching' => 'off', 'regional_tiered' => 'off'])
    {
        $out = [];
        foreach (self::TIERED_CACHE_PATHS as $setting => $path) {
            if (($previousSettings[$setting] ?? null) !== 'off') {
                continue;
            }
            $answer = $this->patchRequest("zones/$zoneId/$path", ['value' => 'off']);
            $out[$setting . '_off'] = is_wp_error($answer) ? ('ERR: ' . $answer->get_error_message()) : (!empty($answer['success']) ? 'ok' : ($answer['errors'][0]['message'] ?? 'fail'));
        }
        return $out;
    }

    private static function cacheRuleHostScope($expression)
    {
        $expression = trim((string) $expression);
        if (strpos($expression, chr(92)) !== false || !preg_match(
            '~^(?:\(\s*(http\.host\s+(?:in\s*\{[^}]+\}|(?:eq|==)\s*"[^"]+"))\s*\)|(http\.host\s+(?:in\s*\{[^}]+\}|(?:eq|==)\s*"[^"]+")))(?=\s*(?:and\b|&&|$))~i',
            $expression, $m
        )) {
            return [];
        }
        preg_match_all('~"[^"]*"|[()]|\bor\b|\|\||\bxor\b|\^\^~i', substr($expression, strlen($m[0])), $tokens);
        $depth = 0;
        foreach ($tokens[0] as $token) {
            if ($token === '(') {
                $depth++;
            } elseif ($token === ')') {
                $depth--;
            } elseif ($depth <= 0 && in_array(strtolower($token), ['or', '||', 'xor', '^^'], true)) {
                return [];
            }
        }
        if (strpos($m[0], '{') !== false && !preg_match('/\{\s*(?:"[^"]+"\s*)+\}/', $m[0])) {
            return [];
        }
        preg_match_all('/"([^"]+)"/', $m[0], $hosts);
        return $hosts[1];
    }

    public function htmlRuleKeyState($zoneId, $deployedRules = null)
    {
        if ($deployedRules === null) {
            $deployedRules = $this->listCacheRules($zoneId);
        }
        $out = ['rules' => ['homepage' => ['present' => false], 'fullhtml' => ['present' => false]],
            'devkey' => false, 'anykey' => false, 'supported' => false, 'overridden' => false, 'found' => 0,
            'hosts' => [], 'rule_count' => is_array($deployedRules) ? count($deployedRules) : null,
            'read' => is_array($deployedRules)];
        if (!$out['read']) {
            return $out;
        }

        $labels = [WPC_HOMEPAGE_RULE_REF => 'homepage', WPC_FULLHTML_RULE_REF => 'fullhtml'];
        $legacy = ['[DO NOT EDIT] Homepage HTML cache' => 'homepage', '[DO NOT EDIT] Full HTML cache' => 'fullhtml'];
        $host = strtolower((string) parse_url(home_url('/'), PHP_URL_HOST));
        $witness = [];
        $unkeyed = false;
        foreach ($deployedRules as $rule) {
            if (empty($rule['enabled']) && isset($rule['enabled'])) {
                continue;
            }
            if (($rule['action'] ?? 'set_cache_settings') !== 'set_cache_settings') {
                continue;
            }
            $expression = (string) ($rule['expression'] ?? '');
            $hosts = array_map('strtolower', self::cacheRuleHostScope($expression));
            if ($hosts !== [] && !in_array($host, $hosts, true)) {
                continue;
            }
            $ap = (array) ($rule['action_parameters'] ?? []);
            $hasKey = array_key_exists('cache_key', $ap);
            $deviceKey = ($ap['cache_key']['cache_by_device_type'] ?? false) === true;
            if ($out['supported'] && $hasKey && !$deviceKey) {
                $out['overridden'] = true;
                $out['override_rule'] = (string) ($rule['description'] ?? $rule['ref'] ?? '');
            }
            $ref = (string) ($rule['ref'] ?? '');
            $label = $ref !== '' ? ($labels[$ref] ?? '') : ($legacy[$rule['description'] ?? ''] ?? '');
            if ($label !== '' && $hosts !== [] && ($ap['cache'] ?? true) === true) {
                $out['rules'][$label] = [
                    'present' => true, 'devkey' => $deviceKey, 'anykey' => $hasKey, 'enabled' => true,
                    'edge_mode' => (string) ($ap['edge_ttl']['mode'] ?? ''), 'edge_def' => (int) ($ap['edge_ttl']['default'] ?? 0),
                ];
                $out['hosts'] = array_values(array_unique(array_merge($out['hosts'], $hosts)));
                $out['anykey'] = $out['anykey'] || $hasKey;
                $out['supported'] = $out['supported'] || $deviceKey;
                $unkeyed = $unkeyed || !$deviceKey;
                $out['found']++;
                $witness[] = [$ref, $expression, $ap];
            } elseif ($out['supported'] && $hasKey) {
                $witness[] = [$ref, $expression, $ap['cache_key']];
            }
        }
        $out['devkey'] = $out['supported'] && !$unkeyed && !$out['overridden'];
        $out['fingerprint'] = hash('sha256', (string) wp_json_encode($witness));
        return $out;
    }

    private $cacheRuleWriteId = null;

    public function cacheRuleWriteId()
    {
        return $this->cacheRuleWriteId;
    }

    private function writeCacheRule($zoneId, $ref, $method, $endpoint, $body = [])
    {
        $rule = $body['rules'][0] ?? $body;
        $disabledProbe = $ref === self::DEVICE_KEY_PROBE_REF && ($rule['enabled'] ?? null) === false
            && ($rule['expression'] ?? '') === self::DEVICE_KEY_PROBE_EXPRESSION;
        if (!$disabledProbe) {
            $this->cacheRuleWriteId = $this->invalidateHtmlKeyState($zoneId);
        }
        $result = $method === 'deleteRequest' ? $this->deleteRequest($endpoint) : $this->$method($endpoint, $body);
        if (in_array($ref, [WPC_HOMEPAGE_RULE_REF, WPC_FULLHTML_RULE_REF], true)
            && !is_wp_error($result) && !empty($result['success'])) {
            $this->invalidateHtmlKeyState($zoneId, $this->cacheRuleWriteId);
        }
        return $result;
    }

    private function invalidateHtmlKeyState($zoneId, $htmlWrite = null)
    {
        $cf = get_option(WPS_IC_CF, []);
        if (($cf['zone'] ?? '') !== (string) $zoneId) {
            return '';
        }
        if ($htmlWrite === null) {
            $writeId = uniqid('', true);
            update_option('wpc_cf_devkey_write_id', $writeId, false);
        } else {
            $writeId = $htmlWrite;
            if ($writeId !== wpc_cf_devkey_current_write()) {
                return $writeId;
            }
        }
        $stamp = (array) get_option('wpc_cf_devkey_verified', []);
        $stamp['src'] = 'write';
        $stamp['devkey'] = 0;
        if ($htmlWrite !== null) {
            if (!empty($stamp['edge_t']) && function_exists('wpc_cf_devkey_purge_schedule')) {
                wpc_cf_devkey_purge_schedule();
            }
            $stamp['probe_id'] = $writeId;
            unset($stamp['edge_t'], $stamp['edge_zone'], $stamp['edge_host'], $stamp['edge']);
        }
        update_option('wpc_cf_devkey_verified', $stamp, false);
        return $writeId;
    }

    public function recordHtmlKeyState($zoneId, $combined, $deployedRules = null, $readId = null)
    {
        $readId = $deployedRules === null || $readId === null ? wpc_cf_devkey_current_write() : $readId;
        $state = $this->htmlRuleKeyState($zoneId, $deployedRules);
        $cf = get_option(WPS_IC_CF, []);
        if (!$state['read'] || (string) ($cf['zone'] ?? '') !== (string) $zoneId || wpc_cf_devkey_current_write() !== $readId) {
            return $state;
        }
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete('wpc_cf_devkey_verified', 'options');
        }
        $previous = (array) get_option('wpc_cf_devkey_verified', []);
        $sameZone = ($previous['zone'] ?? '') === (string) $zoneId;
        $stamp = ['t' => time(), 'devkey' => (int) $state['devkey'], 'src' => 'readback', 'zone' => (string) $zoneId,
            'hosts' => $state['hosts'], 'overridden' => $state['overridden'], 'found' => $state['found'],
            'want' => $combined ? 'combined' : 'split', 'fingerprint' => $state['fingerprint'], 'write_id' => $readId];
        if ($sameZone || ($previous['src'] ?? '') === 'write') {
            $stamp += array_intersect_key($previous, ['probe_id' => true]);
        }
        $sameRule = $sameZone && ($previous['fingerprint'] ?? '') === $state['fingerprint'] && $state['devkey'];
        if ($sameRule) {
            $stamp += array_intersect_key($previous, array_flip(['edge', 'edge_t', 'edge_zone', 'edge_host', 'edge_id']));
        }
        update_option('wpc_cf_devkey_verified', $stamp, false);
        if (function_exists('wpc_cf_devkey_edge_schedule')) {
            wpc_cf_devkey_edge_schedule($stamp);
        }
        if (!$sameRule && !empty($previous['edge_t']) && function_exists('wpc_cf_devkey_purge_schedule')) {
            wpc_cf_devkey_purge_schedule();
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('cf-devkey-readback', '', '', ['devkey' => $stamp['devkey'], 'found' => $stamp['found'],
                'want' => $stamp['want'], 'overridden' => $stamp['overridden'] ? 1 : 0]);
        }
        return $state;
    }

    




    public function getCacheVariants($zoneId, $requireHttpSuccess = false)
    {
        return $this->getRequest("zones/$zoneId/cache/variants", [], $requireHttpSuccess);
    }

    
    public function patchCacheVariants($zoneId, array $value)
    {
        return $this->patchRequest("zones/$zoneId/cache/variants", ['value' => $value]);
    }

    public function applyTieredVerdict($zoneId)
    {
        $verified = get_option('wpc_cf_purge_verified');
        $earned = is_array($verified) && strpos((string) ($verified['method'] ?? ''), 'tiered') !== false
            && !empty($verified['t']) && (time() - (int) $verified['t']) < 8 * DAY_IN_SECONDS;
        if ($earned) { return 'earned'; }
        $values = $this->getTieredCacheValues($zoneId);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('cf-tiered-read', '', '', [
                'zone' => substr((string) $zoneId, 0, 12),
                'smart' => $values['smart_topology'],
                'argo' => $values['tiered_caching'],
                'regional' => $values['regional_tiered'],
            ]);
        }
        if (in_array(null, $values, true)) {
            return 'unread';
        }
        return in_array('on', $values, true) ? 'on' : 'off';
    }

    public function findCacheRuleByRef($zoneId, $ref)
    {
        $rules = $this->listCacheRules($zoneId);

        if (is_wp_error($rules)) {
            return null;
        }

        foreach ($rules as $rule) {
            if (isset($rule['ref']) && $rule['ref'] === $ref) {
                return $rule;
            }
        }

        return null;
    }


    public function listCacheRules($zoneId)
    {
        $rulesetId = $this->getCacheRulesRulesetId($zoneId);

        if (is_wp_error($rulesetId)) {
            
            if ($rulesetId->get_error_code() === 'no_ruleset') {
                return [];
            }

            return $rulesetId;
        }

        return $this->readCacheRules($zoneId, $rulesetId);
    }

    private function readCacheRules($zoneId, $rulesetId)
    {
        $response = $this->getRequest("zones/$zoneId/rulesets/$rulesetId");

        if (is_wp_error($response)) {
            return $response;
        }

        $ruleset = $response['result'] ?? null;
        if (empty($response['success']) || !is_array($ruleset)
            || (array_key_exists('rules', $ruleset) && !is_array($ruleset['rules']))) {
            return new WP_Error('cloudflare_api_error', 'Cache Rules readback returned no ruleset');
        }
        return $ruleset['rules'] ?? [];
    }

    




    private function getCurrentDomainVariations()
    {
        $domain = $this->getDomain();

        
        if (strpos($domain, 'www.') === 0) {
            $base_domain = substr($domain, 4);
            return [$domain, $base_domain];
        } else {
            $www_domain = 'www.' . $domain;
            return [$domain, $www_domain];
        }
    }


    public function getDomain()
    {
        $current_host = parse_url(get_site_url(), PHP_URL_HOST);

        
        if (strpos($current_host, 'www.') === 0) {
            $current_host = substr($current_host, 4);
        }

        return $current_host;
    }


    private function addDomainsToRule($zoneId, $ruleRef, $newDomains)
    {
        
        $rule = $this->findCacheRuleByRef($zoneId, $ruleRef);
        if (!$rule) {
            return new WP_Error('rule_not_found', "Rule with ref '$ruleRef' not found");
        }

        
        $currentDomains = $this->extractDomainsFromExpression($rule['expression']);

        
        $allDomains = array_unique(array_merge($currentDomains, $newDomains));

        
        $rule['expression'] = $this->updateDomainsInExpression($rule['expression'], $allDomains);

        
        $rulesetId = $this->getCacheRulesRulesetId($zoneId);
        if (is_wp_error($rulesetId)) {
            return $rulesetId;
        }

        return $this->writeCacheRule($zoneId, $ruleRef, 'patchRequest', "zones/$zoneId/rulesets/$rulesetId/rules/{$rule['id']}", $rule);
    }


    private function extractDomainsFromExpression($expression)
    {
        
        if (preg_match('/http\.host in \{([^}]+)\}/', $expression, $matches)) {
            $domainString = $matches[1];
            
            preg_match_all('/"([^"]+)"/', $domainString, $domainMatches);
            return $domainMatches[1];
        }
        return [];
    }


    private function updateDomainsInExpression($expression, $domains, $limit = -1)
    {
        
        $domainList = array_map(function ($domain) {
            return '"' . $domain . '"';
        }, $domains);
        $domainString = implode(' ', $domainList);

        
        return preg_replace('/http\.host\s+in\s*\{[^}]+\}/i', 'http.host in {' . $domainString . '}', $expression, $limit);
    }

    private function getBypassRule()        { return wps_ic_cf_rules::bypass_rule(); }


    public function deleteCacheRuleByRef($zoneId, $ref)
    {
        $currentDomains = $this->getCurrentDomainVariations();
        return $this->removeDomainsFromRule($zoneId, $ref, $currentDomains);
    }


    private function removeDomainsFromRule($zoneId, $ruleRef, $domainsToRemove)
    {
        
        $rule = $this->findCacheRuleByRef($zoneId, $ruleRef);
        if (!$rule) {
            
            return ['success' => true, 'message' => 'Rule not found, nothing to remove'];
        }

        
        $currentDomains = $this->extractDomainsFromExpression($rule['expression']);

        
        $remainingDomains = array_diff($currentDomains, $domainsToRemove);

        
        if (empty($remainingDomains)) {
            return $this->deleteCacheRule($zoneId, $rule['id'], $ruleRef, $rule);
        }

        
        $rule['expression'] = $this->updateDomainsInExpression($rule['expression'], $remainingDomains);

        
        $rulesetId = $this->getCacheRulesRulesetId($zoneId);
        if (is_wp_error($rulesetId)) {
            return $rulesetId;
        }

        return $this->writeCacheRule($zoneId, $ruleRef, 'patchRequest', "zones/$zoneId/rulesets/$rulesetId/rules/{$rule['id']}", $rule);
    }


    public function deleteCacheRule($zoneId, $ruleId, $ref = '', array $rule = [])
    {
        $rulesetId = $this->getCacheRulesRulesetId($zoneId);

        if (is_wp_error($rulesetId)) {
            return $rulesetId;
        }

        return $this->writeCacheRule($zoneId, $ref, 'deleteRequest', "zones/$zoneId/rulesets/$rulesetId/rules/$ruleId", $rule);
    }


    private function getCacheRulesRulesetId($zoneId)
    {
        $response = $this->getRequest("zones/$zoneId/rulesets");

        if (is_wp_error($response)) {
            return $response;
        }

        if (empty($response['success']) || !is_array($response['result'] ?? null)) {
            return new WP_Error('cloudflare_api_error', 'Cache Rules ruleset list could not be read');
        }
        if ($response['result'] !== []) {
            foreach ($response['result'] as $ruleset) {
                if (($ruleset['phase'] ?? '') === 'http_request_cache_settings') {
                    return !empty($ruleset['id']) ? $ruleset['id'] : new WP_Error('cloudflare_api_error', 'Cache Rules ruleset has no ID');
                }
            }
        }

        return new WP_Error('no_ruleset', 'No cache rules ruleset found');
    }

    private function getStaticAssetsRule()  { return wps_ic_cf_rules::static_assets_rule(); }


    private function getHomepageHTMLRule()  { return wps_ic_cf_rules::homepage_html_rule(); }

    private function getFullHTMLRule()      { return wps_ic_cf_rules::full_html_rule(); }


    public function setTieredCache($zoneId, $enabled)
    {
        $value = $enabled ? 'on' : 'off';

        return $this->patchRequest("zones/$zoneId/argo/tiered_caching", ['value' => $value]);
    }

    public function removeCacheRules($zoneId)
    {
        try {
            return $this->removeOwnedCacheRules($zoneId);
        } finally {
            self::forgetOwnedCacheState();
        }
    }

    private function removeOwnedCacheRules($zoneId)
    {
        $out = ['status' => 'ok', 'removed' => 0, 'patched' => 0, 'rules' => []];
        try {
            $rulesetId = $this->getCacheRulesRulesetId($zoneId);
            if (is_wp_error($rulesetId) && $rulesetId->get_error_code() === 'no_ruleset') {
                return $out;
            }
            $rules = is_wp_error($rulesetId) ? $rulesetId : $this->readCacheRules($zoneId, $rulesetId);
        } catch (\Throwable $e) {
            $rules = new WP_Error('cloudflare_api_error');
        }
        if (is_wp_error($rules)) {
            return array_replace($out, ['status' => 'failed', 'rules' => 'unanswered']);
        }

        $definitions = wps_ic_cf_rules::owned_definitions();
        $descriptions = array_flip(array_merge(...array_values($definitions)));
        $siteHosts = array_map('strtolower', wps_ic_cf_rules::hosts());
        foreach ($rules as $index => $rule) {
            $ref = (string) ($rule['ref'] ?? '');
            if ($ref !== '' ? !isset($definitions[$ref]) : !isset($descriptions[$rule['description'] ?? ''])) {
                continue;
            }
            $id = (string) ($rule['id'] ?? '');
            $expression = (string) ($rule['expression'] ?? '');
            $hosts = self::cacheRuleHostScope($expression);
            $remaining = array_filter($hosts, function ($host) use ($siteHosts) {
                return !in_array(strtolower($host), $siteHosts, true);
            });
            if ($hosts !== [] && $remaining === $hosts) {
                continue;
            }
            if ($id === '' || ($hosts === [] && stripos($expression, 'http.host') !== false)) {
                $out['status'] = 'failed';
                $out['rules'][$id !== '' ? $id : '#' . $index] = $id === '' ? 'missing-id' : 'unreadable-hosts';
                continue;
            }

            $endpoint = "zones/$zoneId/rulesets/$rulesetId/rules/$id";
            $delete = $remaining === [];
            try {
                if ($delete) {
                    $answer = $this->writeCacheRule($zoneId, $ref, 'deleteRequest', $endpoint);
                } else {
                    $body = array_intersect_key($rule, array_flip(['action', 'action_parameters', 'description', 'enabled', 'ref', 'logging']));
                    $body['expression'] = $this->updateDomainsInExpression($expression, $remaining, 1);
                    $answer = $this->writeCacheRule($zoneId, $ref, 'patchRequest', $endpoint, $body);
                }
            } catch (\Throwable $e) {
                $answer = false;
            }
            if (is_wp_error($answer) || empty($answer['success'])) {
                $out['status'] = 'failed';
                $out['rules'][$id] = $delete ? 'delete-failed' : 'patch-failed';
                continue;
            }
            $out[$delete ? 'removed' : 'patched']++;
            $out['rules'][$id] = $delete ? 'deleted' : 'hosts-removed';
        }
        return $out;
    }


    public function checkWPCCacheRulesStatus($zoneId)
    {
        return ['bypass' => $this->findCacheRuleByRef($zoneId, WPC_BYPASS_RULE_REF) !== null, 'static' => $this->findCacheRuleByRef($zoneId, WPC_STATIC_RULE_REF) !== null, 'homepage' => $this->findCacheRuleByRef($zoneId, WPC_HOMEPAGE_RULE_REF) !== null, 'fullhtml' => $this->findCacheRuleByRef($zoneId, WPC_FULLHTML_RULE_REF) !== null,];
    }


    public function deleteDNSRecord($zoneId, $recordId)
    {
        return $this->deleteRequest("zones/$zoneId/dns_records/$recordId");
    }


    public function addCfCname($zoneId, $recordId = false, $persist = true)
    {
        if ($recordId) {
            $cdn_subdomain = $recordId;
        } else {
            $cdn_subdomain = $this->getCfCname();
        }

        $target = (string) apply_filters('wpc_cf_cname_target', 'cdn-mc.zapwp.net');

        
        $existingRecord = $this->findDNSRecord($zoneId, $cdn_subdomain, 'CNAME');

        if ($existingRecord && strcasecmp(rtrim((string) ($existingRecord['content'] ?? ''), '.'), $target) !== 0) {
            return new WP_Error('dns-name-taken', 'A CNAME for ' . $cdn_subdomain . ' already exists in this zone and points elsewhere.',
                ['name' => $cdn_subdomain, 'content' => rtrim((string) ($existingRecord['content'] ?? ''), '.')]);
        }

        
        $sslCheck = $this->checkAndSetSSL($zoneId);
        if (is_wp_error($sslCheck)) {
            return $sslCheck;
        }

        if ($existingRecord) {
            
            $result = $this->updateDNSRecord($zoneId, $existingRecord['id'], ['type' => 'CNAME', 'name' => $cdn_subdomain, 'content' => $target, 'ttl' => 1, 
                'proxied' => true]);
        } else {
            
            $result = $this->addDNSRecord($zoneId, ['type' => 'CNAME', 'name' => $cdn_subdomain, 'content' => $target, 'ttl' => 1, 
                'proxied' => true]);
        }

        
        if ($persist && !is_wp_error($result) && !empty($result['success'])) {
			wpc_cf_cname_persist($cdn_subdomain, 'cf-dns-record');
        }

        return $result;
    }


    public function getCfCname()
    {
		$cfCname = get_option(WPS_IC_CF_CNAME);

        
        if (!empty($cfCname)) {
            return $cfCname;
        }

        $current_host = $this->getDomain();
        $root_domain = $this->getRootDomain();

        
        
        if ($current_host !== $root_domain && strpos($current_host, '.' . $root_domain) !== false) {
            
            $subdomain = str_replace('.' . $root_domain, '', $current_host);
            $cdn_subdomain = 'cdn-' . $subdomain . '.' . $root_domain;
        } else {
            
            $cdn_subdomain = 'cdn.' . $root_domain;
        }

        return $cdn_subdomain;
    }

    




    private function getRootDomain()
    {
        $cf = get_option(WPS_IC_CF);
        return $cf['zoneName']; 
    }

    





    private function checkAndSetSSL($zoneId)
    {
        
        $response = $this->getRequest("zones/$zoneId/settings/ssl");

        if (is_wp_error($response)) {
            return new WP_Error('cloudflare_ssl_check_error', 'Failed to check SSL/TLS setting: ' . $response->get_error_message());
        }

        
        if (empty($response['result']) || !isset($response['result']['value'])) {
            return new WP_Error('cloudflare_ssl_check_error', 'Unexpected response while checking SSL/TLS setting');
        }

        $currentSslMode = $response['result']['value'];

        
        if (in_array($currentSslMode, ['full', 'strict'])) {
            return true;
        }

        
        $setResponse = $this->patchRequest("zones/$zoneId/settings/ssl", ['value' => 'full']);

        if (is_wp_error($setResponse)) {
            return new WP_Error('cloudflare_ssl_set_error', 'Failed to set SSL/TLS to Full: ' . $setResponse->get_error_message());
        }

        
        if (empty($setResponse['success'])) {
            return new WP_Error('cloudflare_ssl_set_error', 'Failed to set SSL/TLS to Full. Please set SSL/TLS encryption mode to "Full" in your Cloudflare dashboard under SSL/TLS settings.');
        }

        return true;
    }


    public function findDNSRecord($zoneId, $name, $type)
    {
        $response = $this->listDNSRecords($zoneId, ['name' => $name, 'type' => $type]);

        if (is_wp_error($response)) {
            return null;
        }

        if (!empty($response['result']) && is_array($response['result'])) {
            return $response['result'][0];
        }

        return null;
    }


    public function listDNSRecords($zoneId, $filters = [])
    {
        return $this->getRequest("zones/$zoneId/dns_records", $filters);
    }


    public function updateDNSRecord($zoneId, $recordId, $record)
    {
        return $this->putRequest("zones/$zoneId/dns_records/$recordId", $record);
    }


    private function putRequest($endpoint, $body = [])
    {
        $url = $this->apiBase . $endpoint;

        $response = wp_remote_request($url, ['method' => 'PUT', 'headers' => $this->getHeaders(), 'body' => json_encode($body),]);

        return $this->noteWrite($endpoint, $body, $this->processResponse($response));
    }


    public function addDNSRecord($zoneId, $record)
    {
        
        $required = ['type', 'name', 'content'];
        foreach ($required as $field) {
            if (empty($record[$field])) {
                return new WP_Error('missing_field', "Required field '$field' is missing");
            }
        }

        
        $validTypes = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'NS', 'SRV', 'CAA', 'PTR'];
        if (!in_array(strtoupper($record['type']), $validTypes)) {
            return new WP_Error('invalid_type', 'Invalid DNS record type');
        }

        
        $defaults = ['ttl' => 1, 
            'proxied' => false];

        $record = array_merge($defaults, $record);

        return $this->postRequest("zones/$zoneId/dns_records", $record);
    }

    





    public function removeCfCname($zoneId)
    {
        $cfCname = get_option(WPS_IC_CF_CNAME);
        if (!empty($cfCname)) {
            $cdn_subdomain = $cfCname;
            delete_option(WPS_IC_CF_CNAME);
        } else {
            return null;
        }


        return null; 
    }


    public function getZoneAnalytics($from, $to)
    {
        
        $cf = get_option(WPS_IC_CF);
        if (!$cf || empty($cf['zone'])) {
            return new WP_Error('missing_zone', 'Cloudflare zone ID not found in settings');
        }
        $zoneId = $cf['zone'];

        
        $hostname = $this->getDomain();
        $cdnCname = $this->getCfCname();

        
        $fromDate = new DateTime($from, new DateTimeZone('UTC'));
        $toDate = new DateTime($to, new DateTimeZone('UTC'));
        $toDate->setTime(23, 59, 59); 

        $combined = [];

        
        $currentDate = clone $fromDate;
        while ($currentDate <= $toDate) {
            $dayStart = $currentDate->format('Y-m-d') . 'T00:00:00Z';
            $dayEnd = $currentDate->format('Y-m-d') . 'T23:59:59Z';

            
            $nonWwwStats = $this->fetchHostnameStatsForDay($zoneId, $dayStart, $dayEnd, $hostname);
            $wwwStats = $this->fetchHostnameStatsForDay($zoneId, $dayStart, $dayEnd, 'www.' . $hostname);
            $cdnStats = $this->fetchHostnameStatsForDay($zoneId, $dayStart, $dayEnd, $cdnCname);


            if (is_wp_error($nonWwwStats)) {
                return $nonWwwStats;
            }

            if (is_wp_error($wwwStats)) {
                return $wwwStats;
            }

            if (is_wp_error($cdnStats)) {
                return $cdnStats;
            }

            
            $date = $currentDate->format('Y-m-d');
            $combined[$date] = ['bytes' => 0, 'requests' => 0];

            
            if (!empty($nonWwwStats)) {
                foreach ($nonWwwStats as $stat) {
                    $combined[$date]['bytes'] += $stat['sum']['edgeResponseBytes'] ?? 0;
                    $combined[$date]['requests'] += $stat['count'] ?? 0;
                }
            }

            
            if (!empty($wwwStats)) {
                foreach ($wwwStats as $stat) {
                    $combined[$date]['bytes'] += $stat['sum']['edgeResponseBytes'] ?? 0;
                    $combined[$date]['requests'] += $stat['count'] ?? 0;
                }
            }

            
            if (!empty($cdnStats)) {
                foreach ($cdnStats as $stat) {
                    $combined[$date]['bytes'] += $stat['sum']['edgeResponseBytes'] ?? 0;
                    $combined[$date]['requests'] += $stat['count'] ?? 0;
                }
            }

            
            $currentDate->modify('+1 day');
        }

        ksort($combined);
        return $combined;
    }


    private function fetchHostnameStatsForDay($zoneId, $dayStart, $dayEnd, $hostname)
    {
        $query = <<<'GQL'
query(
  $zoneTag: String!,
  $datetimeStart: Time!,
  $datetimeEnd: Time!,
  $hostname: String!
) {
  viewer {
    zones(filter: { zoneTag: $zoneTag }) {
      httpRequestsAdaptiveGroups(
        limit: 1,
        filter: {
          datetime_geq: $datetimeStart,
          datetime_leq: $datetimeEnd,
          clientRequestHTTPHost: $hostname
        }
      ) {
        count
        sum {
          edgeResponseBytes
        }
      }
    }
  }
}
GQL;

        $variables = ['zoneTag' => $zoneId, 'datetimeStart' => $dayStart, 'datetimeEnd' => $dayEnd, 'hostname' => $hostname,];

        $response = $this->graphqlRequest($query, $variables);

        if (is_wp_error($response)) {
            return $response;
        }

        
        if (isset($response['errors']) && !empty($response['errors'])) {
            $errorMessages = array_map(function ($error) {
                return $error['message'] ?? 'Unknown GraphQL error';
            }, $response['errors']);

            return new WP_Error('cloudflare_graphql_error', implode(', ', $errorMessages), $response['errors']);
        }

        
        $series = $response['data']['viewer']['zones'][0]['httpRequestsAdaptiveGroups'] ?? [];

        return $series;
    }


    
    
    
    public function wpc_cf_inspect_security_layers($zoneId, $cdnHost = '')
    {
        $out = ['rules' => null, 'bot' => null, 'seclevel' => null, 'events' => null, 'errors' => []];

        $ep = $this->getRequest("zones/$zoneId/rulesets/phases/http_request_firewall_custom/entrypoint");
        if (is_wp_error($ep)) {
            $out['errors'][] = 'rules: ' . $ep->get_error_message();
        } elseif (!empty($ep['result']['rules'])) {
            $out['rules'] = [];
            foreach ($ep['result']['rules'] as $i => $r) {
                $out['rules'][] = [
                    'pos'     => $i,
                    'desc'    => isset($r['description']) ? (string) $r['description'] : '(none)',
                    'action'  => isset($r['action']) ? (string) $r['action'] : '?',
                    'enabled' => !isset($r['enabled']) || !empty($r['enabled']),
                    'ruleset' => !empty($r['action_parameters']['ruleset']) ? (string) $r['action_parameters']['ruleset'] : '',
                    'phases'  => !empty($r['action_parameters']['phases']) ? count((array) $r['action_parameters']['phases']) : 0,
                    'ours'    => isset($r['description']) && strpos((string) $r['description'], 'Optimizer') === 0,
                ];
            }
        } else {
            $out['rules'] = [];
        }

        $bot = $this->getRequest("zones/$zoneId/bot_management");
        if (is_wp_error($bot)) {
            $out['errors'][] = 'bot_management: ' . $bot->get_error_message();
        } elseif (isset($bot['result']) && is_array($bot['result'])) {
            $out['bot'] = array_intersect_key($bot['result'], array_flip(['fight_mode', 'enable_js', 'sbfm_definitely_automated', 'sbfm_likely_automated', 'sbfm_verified_bots']));
        }

        $sl = $this->getRequest("zones/$zoneId/settings/security_level");
        if (!is_wp_error($sl) && isset($sl['result']['value'])) {
            $out['seclevel'] = (string) $sl['result']['value'];
        }

        if ($cdnHost !== '') {
            $q = 'query($zoneTag: string, $start: Time, $end: Time, $host: string) { viewer { zones(filter: {zoneTag: $zoneTag}) {'
               . ' firewallEventsAdaptive(filter: {datetime_geq: $start, datetime_leq: $end, clientRequestHTTPHost: $host},'
               . ' limit: 12, orderBy: [datetime_DESC]) {'
               . ' action source ruleId clientRequestPath datetime clientCountryName userAgent } } } }';
            $vars = ['zoneTag' => (string) $zoneId, 'start' => gmdate('Y-m-d\TH:i:s\Z', time() - 6 * 3600),
                     'end' => gmdate('Y-m-d\TH:i:s\Z'), 'host' => $cdnHost];
            $ev = $this->graphqlRequest($q, $vars);
            if (is_wp_error($ev)) {
                $out['errors'][] = 'events: ' . $ev->get_error_message();
            } elseif (!empty($ev['errors'])) {
                $out['errors'][] = 'events: ' . (isset($ev['errors'][0]['message']) ? (string) $ev['errors'][0]['message'] : 'graphql error');
            } else {
                $out['events'] = isset($ev['data']['viewer']['zones'][0]['firewallEventsAdaptive'])
                    ? (array) $ev['data']['viewer']['zones'][0]['firewallEventsAdaptive'] : [];
            }
        }
        return $out;
    }

    private function graphqlRequest($query, $variables = [])
    {
        $url = 'https://api.cloudflare.com/client/v4/graphql';

        $response = wp_remote_post($url, ['headers' => $this->getHeaders(), 'body' => json_encode(['query' => $query, 'variables' => $variables]), 'timeout' => 30,]);

        return $this->processResponse($response);
    }

    





    public static function wpc_log_cf_rule_error($lane, $err)
    {
        $msg = is_wp_error($err) ? (string) $err->get_error_message() : (string) $err;
        $cls = self::classifyResult($err);
        $perm = is_array($cls) && ($cls['mode'] ?? '') === 'permission';
        $line = '[WPC] ' . $lane . ': ' . ($perm
            ? 'the Cloudflare token lacks Zone → Zone WAF → Edit, so the optional security-bypass rule is skipped (add the permission in Cloudflare and reconnect). CF said: '
            : 'CF API error: ') . $msg;
        if (function_exists('wpc_is_admin_lane_held') && function_exists('wpc_hold_admin_lane')) {
            if (wpc_is_admin_lane_held('wpc_cf_rule_log71_' . $lane)) {
                return;
            }
            wpc_hold_admin_lane('wpc_cf_rule_log71_' . $lane, DAY_IN_SECONDS);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('cf-rule-' . ($perm ? 'unauthorized' : 'error'), '', '', ['lane' => $lane, 'msg' => substr($msg, 0, 120)]);
        }
        error_log($line);
    }

    private static $writeSeen = [];

    private function writeCapability($endpoint, $body)
    {
        $endpoint = (string) $endpoint;
        if (strpos($endpoint, '/purge_cache') !== false) {
            return 'Cache Purge';
        }
        if (strpos($endpoint, '/dns_records') !== false) {
            return 'DNS Edit';
        }
        if (strpos($endpoint, '/firewall/') !== false) {
            return 'Firewall Services Edit';
        }
        if (strpos($endpoint, '/settings/') !== false) {
            return 'Zone Settings Edit';
        }
        if (strpos($endpoint, '/rulesets') !== false && is_array($body)) {
            $action = isset($body['action']) ? (string) $body['action'] : (isset($body['rules'][0]['action']) ? (string) $body['rules'][0]['action'] : '');
            if ($action === 'set_cache_settings') {
                return 'Cache Rules Edit';
            }
            if (in_array($action, ['skip', 'block', 'challenge', 'managed_challenge', 'js_challenge', 'log'], true)) {
                return 'Zone WAF Edit';
            }
        }
        return '';
    }

    private function noteWrite($endpoint, $body, $response)
    {
        if (is_wp_error($response) || !is_array($response) || (array_key_exists('success', $response) && !$response['success'])) {
            return $response;
        }
        $capability = $this->writeCapability($endpoint, $body);
        if ($capability === '') {
            return $response;
        }
        self::$writeSeen[$capability] = time();
        if (function_exists('get_option') && function_exists('update_option')) {
            $tokenId = substr(md5((string) $this->apiToken), 0, 8);
            $stored = get_option('wpc_cf_write_seen');
            $seen = (is_array($stored) && ($stored['tok'] ?? '') === $tokenId && is_array($stored['seen'] ?? null)) ? $stored['seen'] : [];
            if (!isset($seen[$capability]) || (int) $seen[$capability] < time() - HOUR_IN_SECONDS) {
                $seen[$capability] = time();
                update_option('wpc_cf_write_seen', ['tok' => $tokenId, 'seen' => $seen], false);
            }
        }
        return $response;
    }

    public function observedWrites()
    {
        $seen = self::$writeSeen;
        $stored = function_exists('get_option') ? get_option('wpc_cf_write_seen') : false;
        if (is_array($stored) && ($stored['tok'] ?? '') === substr(md5((string) $this->apiToken), 0, 8) && is_array($stored['seen'] ?? null)) {
            foreach ($stored['seen'] as $capability => $at) {
                if ((int) $at >= time() - 7 * DAY_IN_SECONDS && !isset($seen[$capability])) {
                    $seen[$capability] = (int) $at;
                }
            }
        }
        return $seen;
    }

    public function checkPrivileges($zoneId = null)
    {
        
        if (!$zoneId) {
            $cf = get_option(WPS_IC_CF);
            $zoneId = $cf['zone'] ?? null;
        }

        if (!$zoneId) {
            return new WP_Error('cloudflare_missing_zone', 'Zone ID is required to check permissions');
        }

        $missingPermissions = [];
        $permissionTests = [];


        
        
        
        
        
        
        $cfOk = function ($response) {
            if (is_wp_error($response) || !is_array($response)) {
                return false;
            }
            return !isset($response['success']) || $response['success'] === true;
        };

        
        $authFail = function ($response) {
            if (!is_wp_error($response)) {
                return false;
            }
            $codes = [];
            foreach ((array) $response->get_error_data() as $e) {
                if (!is_array($e)) {
                    continue;
                }
                $codes[] = (int) ($e['code'] ?? 0);
                foreach ((array) ($e['error_chain'] ?? []) as $c) {
                    if (is_array($c)) {
                        $codes[] = (int) ($c['code'] ?? 0);
                    }
                }
            }
            
            
            
            foreach ([6003, 6103, 6111, 9103, 9106, 10000] as $a) {
                if (in_array($a, $codes, true)) {
                    return true;
                }
            }
            
            return !$codes && strpos((string) $response->get_error_message(), 'non-json') !== false;
        };

        $isPermissionError = function ($response) {
            if (!is_wp_error($response)) {
                return false;
            }
            $data = $response->get_error_data();
            if (is_array($data)) {
                foreach ($data as $error) {
                    if (is_array($error) && in_array((int) ($error['code'] ?? 0), [9109, 10000, 1095], true)) {
                        return true;
                    }
                }
            }
            return false;
        };

        $states = [];
        $evidence = [];
        $writeSeen = $this->observedWrites();
        $recordProbe = function ($key, $state, $why) use (&$states, &$evidence, &$permissionTests) {
            $states[$key] = $state;
            $evidence[$key] = $why;
            if ($state === 'verified') {
                $permissionTests[$key] = 'OK';
            } elseif ($state === 'denied') {
                $permissionTests[$key] = 'Failed';
            } else {
                $permissionTests[$key] = 'Not verified (' . $why . ')';
            }
        };
        $readStateOf = function ($response) use ($cfOk, $authFail) {
            if ($cfOk($response)) {
                return ['verified', 'read'];
            }
            if (!is_wp_error($response)) {
                return ['unknown', 'no-answer'];
            }
            $code = (string) $response->get_error_code();
            if ($code === 'cloudflare_rate_limited') {
                return ['unknown', 'rate-limited'];
            }
            if ($code === 'http_request_failed') {
                return ['unknown', 'transport'];
            }
            if (!is_array($response->get_error_data()) && strpos((string) $response->get_error_message(), 'non-json') !== false) {
                return ['unknown', 'non-json'];
            }
            return ['denied', 'refused'];
        };
        $writeStateOf = function ($key, $response) use ($readStateOf, $writeSeen) {
            list($state, $why) = $readStateOf($response);
            if ($state !== 'verified') {
                return [$state, $why];
            }
            return isset($writeSeen[$key]) ? ['verified', 'write'] : ['unknown', 'read-only'];
        };

        
        $zonesResponse = $this->getRequest('zones', ['per_page' => 1]);
        if ($authFail($zonesResponse)) {
            return new WP_Error('cloudflare_invalid_token',
                'Cloudflare rejected the API token itself, so no permission can be verified. Re-enter a valid token, then re-check.');
        }
        list($state, $why) = $readStateOf($zonesResponse);
        $recordProbe('Zone Read', $state, $why);
        if ($state === 'denied') {
            $missingPermissions[] = 'Zone - Zone - Read';
        }

        
        $settingsResponse = $this->getRequest("zones/{$zoneId}/settings/rocket_loader");
        list($state, $why) = $writeStateOf('Zone Settings Edit', $settingsResponse);
        $recordProbe('Zone Settings Edit', $state, $why);
        if ($state === 'denied') {
            $missingPermissions[] = 'Zone - Zone Settings - Edit';
        }

        
        
        
        $cacheResponse = $this->postRequest("zones/{$zoneId}/purge_cache", ['files' => []]);
        if (!is_wp_error($cacheResponse) && is_array($cacheResponse)) {
            $state = 'verified'; $why = 'probe';
        } elseif ($isPermissionError($cacheResponse) || $authFail($cacheResponse)) {
            $state = 'denied'; $why = 'refused';
        } elseif (isset($writeSeen['Cache Purge'])) {
            $state = 'verified'; $why = 'write';
        } else {
            $cacheCodes = [];
            foreach (is_wp_error($cacheResponse) ? (array) $cacheResponse->get_error_data() : [] as $cacheError) {
                if (is_array($cacheError) && !empty($cacheError['code'])) {
                    $cacheCodes[] = (int) $cacheError['code'];
                }
            }
            if (is_wp_error($cacheResponse) && $cacheResponse->get_error_code() === 'cloudflare_api_error' && $cacheCodes) {
                $state = 'verified'; $why = 'probe';
            } else {
                $state = 'unknown';
                $why = is_wp_error($cacheResponse) && $cacheResponse->get_error_code() === 'cloudflare_rate_limited' ? 'rate-limited'
                    : (is_wp_error($cacheResponse) && $cacheResponse->get_error_code() === 'http_request_failed' ? 'transport' : 'no-answer');
            }
        }
        $recordProbe('Cache Purge', $state, $why);
        if ($state === 'denied') {
            $missingPermissions[] = 'Zone - Cache Purge - Purge';
        }

        
        $firewallResponse = $this->getRequest("zones/{$zoneId}/firewall/access_rules/rules", ['per_page' => 1]);
        list($state, $why) = $writeStateOf('Firewall Services Edit', $firewallResponse);
        $recordProbe('Firewall Services Edit', $state, $why);
        if ($state === 'denied') {
            $missingPermissions[] = 'Zone - Firewall Services - Edit';
        }

        
        $dnsResponse = $this->getRequest("zones/{$zoneId}/dns_records", ['per_page' => 1]);
        list($state, $why) = $writeStateOf('DNS Edit', $dnsResponse);
        $recordProbe('DNS Edit', $state, $why);
        if ($state === 'denied') {
            $missingPermissions[] = 'Zone - DNS - Edit';
        }

        
        $zoneDetailsResponse = $this->getRequest("zones/{$zoneId}");
        $analyticsResponse = $this->graphqlRequest(
            'query($zoneTag: String!, $d: Date!) { viewer { zones(filter: { zoneTag: $zoneTag }) { httpRequests1dGroups(limit: 1, filter: { date_geq: $d }) { sum { requests } } } } }',
            ['zoneTag' => $zoneId, 'd' => gmdate('Y-m-d', time() - 86400)]
        );
        if (is_array($analyticsResponse) && isset($analyticsResponse['data']['viewer'])) {
            $state = 'verified'; $why = 'read';
        } elseif (is_wp_error($analyticsResponse)
            && preg_match('/authoriz|permission|not have access|does not have/i', (string) $analyticsResponse->get_error_message())) {
            $state = 'denied'; $why = 'refused';
        } else {
            $state = 'unknown';
            $why = is_wp_error($analyticsResponse) && $analyticsResponse->get_error_code() === 'cloudflare_rate_limited' ? 'rate-limited'
                : (is_wp_error($analyticsResponse) && $analyticsResponse->get_error_code() === 'http_request_failed' ? 'transport' : 'no-answer');
        }
        $recordProbe('Analytics Read', $state, $why);
        if ($state === 'denied') {
            $missingPermissions[] = 'Zone - Analytics - Read';
        }

        
        $rulesetsResponse = $this->getRequest("zones/{$zoneId}/rulesets");
        list($state, $why) = $writeStateOf('Cache Rules Edit', $rulesetsResponse);
        $recordProbe('Cache Rules Edit', $state, $why);
        if ($state === 'denied') {
            $missingPermissions[] = 'Zone - Cache Rules - Edit';
        }

        $wafPhaseResponse = $this->getRequest("zones/{$zoneId}/rulesets/phases/http_request_firewall_custom/entrypoint");
        $wafPhaseEmpty = false;
        if (is_wp_error($wafPhaseResponse)) {
            foreach ((array) $wafPhaseResponse->get_error_data() as $wafError) {
                if (is_array($wafError) && isset($wafError['code']) && (int) $wafError['code'] === 10003) {
                    $wafPhaseEmpty = true;
                    break;
                }
            }
        }
        list($state, $why) = $wafPhaseEmpty ? ['verified', 'read'] : $readStateOf($wafPhaseResponse);
        if ($state === 'verified' && !isset($writeSeen['Zone WAF Edit'])) {
            $state = 'unknown'; $why = 'read-only';
        } elseif ($state === 'verified') {
            $why = 'write';
        }
        $recordProbe('Zone WAF Edit', $state, $why);
        if ($state === 'denied') {
            $missingPermissions[] = 'Zone - Zone WAF - Edit';
        }


        $criticalRefs = ['Zone - Zone - Read', 'Zone - Cache Purge - Purge'];


        
        $cfLabel = [
            'Zone - Zone - Read'              => 'Zone → Read',
            'Zone - Cache Purge - Purge'      => 'Cache Purge → Purge',
            'Zone - Zone Settings - Edit'     => 'Zone Settings → Edit',
            'Zone - Firewall Services - Edit' => 'Firewall Services → Edit',
            'Zone - DNS - Edit'               => 'DNS → Edit',
            'Zone - Analytics - Read'         => 'Analytics → Read',
            'Zone - Cache Rules - Edit'       => 'Cache Rules → Edit',
            'Zone - Zone WAF - Edit'          => 'Zone WAF → Edit',
        ];
        $featureFor = [
            'Zone - Zone Settings - Edit'     => 'auto Rocket-Loader conflict handling',
            'Zone - Firewall Services - Edit' => 'firewall / access rules',
            'Zone - DNS - Edit'               => 'automatic CNAME setup',
            'Zone - Analytics - Read'         => 'the Cloudflare analytics panel',
            'Zone - Cache Rules - Edit'       => 'edge-cache optimization rules',
            'Zone - Zone WAF - Edit'          => 'the Optimizer Bypass + CDN Host Exempt rules — without it Cloudflare may challenge our image servers and asset fetches',
        ];
        $critical_missing = [];
        $optional_missing = [];
        foreach ($missingPermissions as $perm) {
            $label = $cfLabel[$perm] ?? $perm;
            if (in_array($perm, $criticalRefs, true)) {
                $critical_missing[] = $label;
            } else {
                $optional_missing[] = $label . (isset($featureFor[$perm]) ? ' (enables ' . $featureFor[$perm] . ')' : '');
            }
        }

        
        
        
        $accountId = (is_array($zoneDetailsResponse) && !empty($zoneDetailsResponse['result']['account']['id']))
            ? (string) $zoneDetailsResponse['result']['account']['id'] : '';

        $unverified = [];
        foreach ($states as $stateKey => $stateValue) {
            if ($stateValue === 'unknown') {
                $unverified[] = $stateKey;
            }
        }

        return [
            'ok'               => empty($critical_missing),
            'critical_missing' => $critical_missing,
            'optional_missing' => $optional_missing,
            'tests'            => $permissionTests,
            'states'           => $states,
            'evidence'         => $evidence,
            'unverified'       => $unverified,
            'all_verified'     => !$missingPermissions && !$unverified,
            'token'            => $this->verifyToken($accountId),
        ];
    }

    




    public function verifyToken($accountId = '')
    {
        $paths = ['user/tokens/verify'];
        if ($accountId !== '') {
            $paths[] = 'accounts/' . rawurlencode($accountId) . '/tokens/verify';
        }
        $why = '';
        foreach ($paths as $path) {
            $answer = $this->getRequest($path);
            if (is_array($answer) && !empty($answer['result']['id'])) {
                $out = [
                    'id'     => (string) $answer['result']['id'],
                    'status' => (string) ($answer['result']['status'] ?? ''),
                    't'      => time(),
                ];
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('cf-token-verified', '', '', ['id_prefix' => substr($out['id'], 0, 6), 'status' => $out['status']]);
                }
                return $out;
            }
            $why = is_wp_error($answer) ? $answer->get_error_code() : 'no-id';
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('cf-token-verify-failed', '', '', ['why' => $why, 'paths' => count($paths)]);
        }
        return ['id' => '', 'status' => 'unverified', 't' => time()];
    }


    public function getZoneAnalyticsUnfiltered($from, $to)
    {
        
        $cf = get_option(WPS_IC_CF);
        if (!$cf || empty($cf['zone'])) {
            return new WP_Error('missing_zone', 'Cloudflare zone ID not found in settings');
        }
        $zoneId = $cf['zone'];

        
        $fromDate = new DateTime($from, new DateTimeZone('UTC'));
        $toDate = new DateTime($to, new DateTimeZone('UTC'));

        $dateStart = $fromDate->format('Y-m-d');
        $dateEnd = $toDate->format('Y-m-d');

        $query = <<<'GQL'
query(
  $zoneTag: String!,
  $dateStart: Date!,
  $dateEnd: Date!
) {
  viewer {
    zones(filter: { zoneTag: $zoneTag }) {
      httpRequests1dGroups(
        limit: 1000,
        filter: {
          date_geq: $dateStart,
          date_leq: $dateEnd
        }
      ) {
        dimensions {
          date
        }
        sum {
          requests
          bytes
          cachedBytes
          cachedRequests
        }
      }
    }
  }
}
GQL;

        $variables = ['zoneTag' => $zoneId, 'dateStart' => $dateStart, 'dateEnd' => $dateEnd,];

        $response = $this->graphqlRequest($query, $variables);

        if (is_wp_error($response)) {
            return $response;
        }

        
        if (isset($response['errors']) && !empty($response['errors'])) {
            $errorMessages = array_map(function ($error) {
                return $error['message'] ?? 'Unknown GraphQL error';
            }, $response['errors']);

            return new WP_Error('cloudflare_graphql_error', implode(', ', $errorMessages), $response['errors']);
        }

        
        $series = $response['data']['viewer']['zones'][0]['httpRequests1dGroups'] ?? [];

        $formatted = [];
        foreach ($series as $dataPoint) {
            $date = $dataPoint['dimensions']['date'] ?? null;
            if ($date) {
                
                $formatted[$date] = ['bytes' => (int)($dataPoint['sum']['bytes'] ?? 0), 'requests' => (int)($dataPoint['sum']['requests'] ?? 0), 'cached_bytes' => (int)($dataPoint['sum']['cachedBytes'] ?? 0), 'cached_requests' => (int)($dataPoint['sum']['cachedRequests'] ?? 0),];
            }
        }

        ksort($formatted);
        return $formatted;
    }


    public function getDomainsInRule($zoneId, $ruleRef)
    {
        $rule = $this->findCacheRuleByRef($zoneId, $ruleRef);

        if (!$rule) {
            return new WP_Error('rule_not_found', "Rule with ref '$ruleRef' not found");
        }

        return $this->extractDomainsFromExpression($rule['expression']);
    }


    public function formatError($wp_error, $context = '', $required_permission = '')
    {
        if (!is_wp_error($wp_error)) {
            return null;
        }

        $error_data = $wp_error->get_error_data();
        $error_code = null;
        $error_message = '';

        
        if (!empty($error_data[0]['code'])) {
            $error_code = $error_data[0]['code'];
        }
        if (!empty($error_data[0]['message'])) {
            $error_message = $error_data[0]['message'];
        }

        
        $permission_codes = [9109, 10000, 1095, 9103];
        if (in_array($error_code, $permission_codes)) {
            $msg = $context ? "{$context}: API token is missing required permissions" : "API token is missing required permissions";
            if ($required_permission) {
                $msg .= " ({$required_permission})";
            }
            return $msg;
        }

        
        if (empty($error_message)) {
            $error_message = $wp_error->get_error_message();
        }

        return $context ? "{$context}: {$error_message}" : $error_message;
    }


    public function ensureWpcConfigInjection($zoneId, $signedValue)
    {
        if (empty($signedValue) || !is_string($signedValue)) {
            return new WP_Error('wpc_no_signed_value', 'Refusing to write an empty x-wpc-config injection rule');
        }

        $cdnHost = $this->getCfCname();
        if (empty($cdnHost)) {
            return new WP_Error('wpc_no_cdn_host', 'No CDN CNAME resolved for this zone');
        }

        $rule = [
            'ref'         => WPC_CONFIG_INJECT_RULE_REF,
            'description' => '[DO NOT EDIT] WP Compress signed config injection',
            'expression'  => '(http.host eq "' . $cdnHost . '")',
            'action'      => 'rewrite',
            'enabled'     => true,
            'action_parameters' => [
                'headers' => [
                    'apikey'       => ['operation' => 'remove'],
                    'x-wpc-config' => ['operation' => 'set', 'value' => $signedValue],
                ],
            ],
        ];

        
        $rulesetId = $this->getTransformRulesRulesetId($zoneId);
        if (is_wp_error($rulesetId)) {
            
            return $this->postRequest("zones/$zoneId/rulesets", [
                'name'  => 'WP Compress Transform Rules',
                'kind'  => 'zone',
                'phase' => 'http_request_late_transform',
                'rules' => [$rule],
            ]);
        }

        
        $existing = $this->findTransformRuleByRef($zoneId, $rulesetId, WPC_CONFIG_INJECT_RULE_REF);
        if ($existing && !empty($existing['id'])) {
            return $this->patchRequest("zones/$zoneId/rulesets/$rulesetId/rules/{$existing['id']}", $rule);
        }
        return $this->postRequest("zones/$zoneId/rulesets/$rulesetId/rules", $rule);
    }


    public function removeWpcConfigInjection($zoneId)
    {
        $rulesetId = $this->getTransformRulesRulesetId($zoneId);
        if (is_wp_error($rulesetId)) {
            return false;
        }

        $existing = $this->findTransformRuleByRef($zoneId, $rulesetId, WPC_CONFIG_INJECT_RULE_REF);
        if ($existing && !empty($existing['id'])) {
            return $this->deleteRequest("zones/$zoneId/rulesets/$rulesetId/rules/{$existing['id']}");
        }
        return false;
    }


    private function getTransformRulesRulesetId($zoneId)
    {
        $response = $this->getRequest("zones/$zoneId/rulesets");
        if (is_wp_error($response)) {
            return $response;
        }

        if (!empty($response['result'])) {
            foreach ($response['result'] as $ruleset) {
                if (isset($ruleset['phase']) && $ruleset['phase'] === 'http_request_late_transform') {
                    return $ruleset['id'];
                }
            }
        }

        return new WP_Error('no_ruleset', 'No http_request_late_transform ruleset found');
    }


    private function findTransformRuleByRef($zoneId, $rulesetId, $ref)
    {
        $response = $this->getRequest("zones/$zoneId/rulesets/$rulesetId");
        if (is_wp_error($response)) {
            return null;
        }

        $rules = $response['result']['rules'] ?? [];
        foreach ($rules as $rule) {
            if (isset($rule['ref']) && $rule['ref'] === $ref) {
                return $rule;
            }
        }

        return null;
    }

}
if (function_exists('add_action') && !has_action('wpc_cf_bypass_tighten')) {
    add_action('wpc_cf_bypass_tighten', function ($zoneId = '', $expression = '') {
        if ($zoneId === '' || $expression === '' || !class_exists('WPC_CloudflareAPI')
            || !defined('WPS_IC_CF') || !function_exists('get_option')) {
            return;
        }
        $cfSettings = get_option(WPS_IC_CF);
        if (empty($cfSettings['token'])) {
            return;
        }
        $cloudflare = new WPC_CloudflareAPI($cfSettings['token']);
        $cloudflare->tightenCdnBypassRule((string) $zoneId, (string) $expression);
    }, 10, 2);
}

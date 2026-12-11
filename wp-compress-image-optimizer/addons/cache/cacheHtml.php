<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cache/cacheHtml.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
if (is_file(__DIR__ . '/wpc-shim.php')) {
    include __DIR__ . '/wpc-shim.php';
}
if (is_file(__DIR__ . '/wpc-fs.php')) {
    include_once __DIR__ . '/wpc-fs.php';
}
if (!function_exists('wpc_crit_keep_stores') && is_file(__DIR__ . '/wpc-keep.php')) {
    include_once __DIR__ . '/wpc-keep.php';
}

if (!function_exists('wpc_copy_render_inputs')) {
    function wpc_copy_render_inputs($withoutMeasuredPreload = false)
    {
        $on = [];
        $cohorts = function_exists('wpc_policy_get') ? wpc_policy_get('cohorts', []) : [];
        foreach (is_array($cohorts) ? $cohorts : [] as $name => $value) {
            if ((int) $value !== 1 || ($withoutMeasuredPreload && $name === 'preload_measured_only')
                || !preg_match('/^[a-z][a-z0-9_]{0,63}$/D', (string) $name)
                || (function_exists('wpc_policy_cohort_class') && wpc_policy_cohort_class($name) === 'nonrender')) { continue; }
            $lever = strpos($name, 'lever_') === 0 ? substr($name, 6) : '';
            if ($lever !== '' && function_exists('wpc_lever_cohorts') && isset(wpc_lever_cohorts()[$lever]) && function_exists('wpc_lever_blocked') && wpc_lever_blocked($lever)) { continue; }
            $on[] = $name;
        }
        sort($on, SORT_STRING);
        $renderPart = $withoutMeasuredPreload ? wpc_cohort_stamp_now('preload_measured_only') : null;
        $cfg = function_exists('wpc_delivery_config_signature') ? (string) wpc_delivery_config_signature(null, $renderPart) : '';
        return ['cfg' => preg_match('/^[0-9a-f]{12}$/D', $cfg) ? $cfg : 'unknown', 'sw' => implode(',', $on),
            'pv' => function_exists('wpc_policy_version') ? wpc_policy_version() : 0];
    }

    function wpc_copy_jq_word()
    {
        $jq = isset($GLOBALS['wpc_copy_jq']) ? (string) $GLOBALS['wpc_copy_jq'] : 'none:not-run';
        return preg_match('/^(?:deferred|foreign|none:[a-z0-9-]{1,40})$/D', $jq) === 1 ? $jq : 'none:other';
    }

    function wpc_jq_defer_home_read()
    {
        $held = function_exists('get_option') ? get_option('wpc_jq_defer_home', []) : [];
        $read = [];
        foreach (['desktop', 'mobile'] as $device) {
            if (is_array($held) && isset($held[$device]) && is_array($held[$device]) && isset($held[$device]['state'], $held[$device]['at'])
                && is_string($held[$device]['state']) && preg_match('/^(?:deferred|foreign|none:[a-z0-9-]{1,40})$/D', $held[$device]['state']) === 1) {
                $read[$device] = ['state' => $held[$device]['state'], 'at' => (int) $held[$device]['at']];
            }
        }
        return $read;
    }

    function wpc_jq_defer_home_note($prefix, $state)
    {
        $device = (string) $prefix === '' ? 'desktop' : (strpos((string) $prefix, 'mobile') === 0 ? 'mobile' : '');
        if ($device === '' || !function_exists('update_option') || preg_match('/^(?:deferred|foreign|none:[a-z0-9-]{1,40})$/D', (string) $state) !== 1) {
            return false;
        }
        $held = wpc_jq_defer_home_read();
        if (isset($held[$device]) && $held[$device]['state'] === $state) {
            return false;
        }
        $held[$device] = ['state' => (string) $state, 'at' => time()];
        ksort($held);
        update_option('wpc_jq_defer_home', $held, false);
        return true;
    }

    function wpc_copy_mark($html, $withoutMeasuredPreload = false, $policyVersion = null)
    {
        $inputs = !$withoutMeasuredPreload && isset($GLOBALS['wpc_copy_inputs']) && is_array($GLOBALS['wpc_copy_inputs'])
            ? $GLOBALS['wpc_copy_inputs'] : wpc_copy_render_inputs($withoutMeasuredPreload);
        $decision = isset($GLOBALS['wpc_copy_lqip']) ? (string) $GLOBALS['wpc_copy_lqip'] : 'none:pipeline-not-run';
        if (preg_match('#<style\b[^>]*\bid=["\']wpc-hero-lqip["\']#i', $html)) {
            $decision = 'served';
        } elseif ($decision === 'served' || $decision === 'none:present') {
            $decision = 'none:removed';
        }
        if (!preg_match('/^(?:served|none:[a-z0-9-]{1,40})$/D', $decision)) { $decision = 'none:unknown'; }
        $jq = wpc_copy_jq_word();
        $cfg = preg_match('/^(?:[0-9a-f]{12}|unknown)$/D', (string) $inputs['cfg']) ? $inputs['cfg'] : 'unknown';
        $sw = preg_match('/^[a-z0-9_,]*$/D', (string) $inputs['sw']) ? $inputs['sw'] : '';
        $pattern = <<<'WPC_TAG'
~<!--.*?(?:-->|$)|<![^>]*(?:>|$)|<(/?)([a-z][a-z0-9:-]*)(?=[\s/>])(?:[^>"']|"[^"]*"|'[^']*')*>~is
WPC_TAG;
        $clean = '';
        $cursor = 0;
        $head = null;
        $end = null;
        while (true) {
            $found = preg_match($pattern, $html, $tag, PREG_OFFSET_CAPTURE, $cursor);
            if ($found === false || $found === null || preg_last_error() !== PREG_NO_ERROR) { return $html; }
            if ($found !== 1) { break; }
            $text = $tag[0][0];
            $at = $tag[0][1];
            $clean .= substr($html, $cursor, $at - $cursor);
            $cursor = $at + strlen($text);
            if (preg_match('/^<!-- wpc-copy [^>]*-->$/D', $text)) { continue; }
            $name = isset($tag[2]) ? strtolower($tag[2][0]) : '';
            $closing = isset($tag[1]) && $tag[1][0] === '/';
            if ($closing && preg_match('~^</(?:head|html)\s*>$~iD', $text)) {
                if ($name === 'head' && $head === null) { $head = strlen($clean); }
                if ($name === 'html' && $end === null) { $end = strlen($clean); }
            }
            $clean .= $text;
            if (!$closing && in_array($name, ['script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes'], true)) {
                $closed = preg_match('~</' . $name . '\s*>~i', $html, $close, PREG_OFFSET_CAPTURE, $cursor);
                if ($closed === false || $closed === null || preg_last_error() !== PREG_NO_ERROR) { return $html; }
                if ($closed === 1) {
                    $next = $close[0][1] + strlen($close[0][0]);
                } else {
                    $next = strlen($html);
                }
                $clean .= substr($html, $cursor, $next - $cursor);
                $cursor = $next;
            }
        }
        $clean .= substr($html, $cursor);
        if ($head === null && $end === null) { return $html; }
        $built = substr(md5(serialize([$clean, $cfg, $sw, $decision])), 0, 12);
        $version = function_exists('wpc_copy_policy_version') ? ($policyVersion ?? $inputs['pv'] ?? wpc_copy_policy_version()) : 0;
        $pv = is_int($version) && $version > 0 ? ' pv=' . $version : '';
        $mark = sprintf('<!-- wpc-copy built=%s cfg=%s sw=%s lqip=%s jq=%s%s -->', $built, $cfg, $sw, $decision, $jq, $pv);
        $at = $head !== null && ($end === null || $head < $end) ? $head : $end;
        return substr($clean, 0, $at) . $mark . substr($clean, $at);
    }
}

if (!function_exists('wpc_response_cache_guard')) {

    function wpc_response_cache_guard()
    {
        try {
            if (!empty($GLOBALS['wpc_cc_guarded']) || isset($GLOBALS['wpc_cc_skip'])) {
                return;
            }

            if (is_admin()) { $GLOBALS['wpc_cc_skip'] = 'admin'; return; }
            if (function_exists('wpc_request_excluded_from_plugin') && wpc_request_excluded_from_plugin() !== false) { $GLOBALS['wpc_cc_skip'] = 'plugin-exclude'; return; }
            if (function_exists('is_user_logged_in') && is_user_logged_in()) { $GLOBALS['wpc_cc_skip'] = 'logged-in'; return; }
            if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] !== 'GET') { $GLOBALS['wpc_cc_skip'] = 'method'; return; }
            if (function_exists('wp_doing_ajax') && wp_doing_ajax()) { $GLOBALS['wpc_cc_skip'] = 'ajax'; return; }
            if (defined('REST_REQUEST') && REST_REQUEST) { $GLOBALS['wpc_cc_skip'] = 'rest'; return; }

            if (class_exists('wps_cacheHtml') && method_exists('wps_cacheHtml', 'wpc_matched_personal_cookie')
                && wps_cacheHtml::wpc_matched_personal_cookie() !== '') {
                if (function_exists('do_action')) { do_action('litespeed_control_set_nocache', 'wpc: personal-cookie render'); }
                if (!headers_sent()) {
                    header('Cache-Control: no-store, max-age=0');
                    header('Expires: ' . gmdate('D, d M Y H:i:s') . ' GMT');
                    header('X-LiteSpeed-Cache-Control: no-cache');
                    header('X-WPC-CC: no-store-personal-cookie');
                }
                $GLOBALS['wpc_cc_skip'] = 'personal-cookie-64';
                return;
            }

            $wpc_cc_set = (defined('WPS_IC_SETTINGS') && function_exists('get_option')) ? get_option(WPS_IC_SETTINGS) : false;
            if (!is_array($wpc_cc_set) || empty($wpc_cc_set['cache']['advanced']) || $wpc_cc_set['cache']['advanced'] == '0') {
                $GLOBALS['wpc_cc_skip'] = 'cache-off';
                return;
            }
            if (headers_sent($wpc_hsf, $wpc_hsl)) {
                $GLOBALS['wpc_cc_skip'] = 'headers-sent@' . basename((string) $wpc_hsf) . ':' . (int) $wpc_hsl;
                return;
            }

            if (!empty($wpc_cc_set['developer_mode']) && $wpc_cc_set['developer_mode'] == '1') {
                header('X-WPC-CC: no-store-developer-mode');
            }
            if (!apply_filters('wpc_response_cache_guard', true)) { $GLOBALS['wpc_cc_skip'] = 'filter'; return; }
            header('Cache-Control: no-store, max-age=0');

            header('Expires: ' . gmdate('D, d M Y H:i:s') . ' GMT');
            $GLOBALS['wpc_cc_guarded'] = true;
        } catch (\Throwable $e) {
        }
    }

    add_action('send_headers', 'wpc_response_cache_guard', 1);
    add_action('send_headers', function () {
        if (function_exists('wpc_miss_send')) {
            wpc_miss_send();
        }
    }, 2);
}

if (!function_exists('wpc_edge_smaxage')) {

    function wpc_edge_smaxage()
    {
        try {
            if (!apply_filters('wpc_edge_smaxage_on', true)) {
                return 0;
            }
            $cf = function_exists('get_option') ? get_option(defined('WPS_IC_CF') ? WPS_IC_CF : 'wps-ic-cf') : null;
            if (!is_array($cf) || empty($cf['token']) || empty($cf['zone'])) {
                return 0;
            }
            return max(0, (int) apply_filters('wpc_cf_html_edge_ttl', 86400));
        } catch (\Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('wpc_edge_swr')) {

    function wpc_edge_swr()
    {
        try {

            return max(0, (int) apply_filters('wpc_html_swr', 0));
        } catch (\Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('wpc_cc_freshness')) {

    function wpc_cc_freshness($maxAge, $sMaxAge, $swr)
    {
        $cc = 'public, max-age=' . (int) $maxAge;
        if ((int) $sMaxAge > 0) {
            return $cc . ', s-maxage=' . (int) $sMaxAge . ', stale-while-revalidate=86400';
        }
        return $cc . ((int) $swr > 0 ? ', stale-while-revalidate=' . (int) $swr : ', must-revalidate');
    }
}

if (!function_exists('wpc_copy_links_registry_sources')) {

    function wpc_copy_links_registry_sources($html)
    {
        $sources = [];
        $from = 0;
        $anchor = 'var wpcScriptRegistry=';
        while (is_string($html) && ($at = strpos($html, $anchor, $from)) !== false) {
            $start = $at + strlen($anchor);
            $from = $start;
            $end = false;
            foreach ([';var wpcDelayV3Cfg=', ';</script>'] as $marker) {
                $found = strpos($html, $marker, $start);
                if ($found !== false && ($end === false || $found < $end)) {
                    $end = $found;
                }
            }
            if ($end === false) {
                break;
            }
            $entries = json_decode(substr($html, $start, $end - $start), true);
            foreach ((array) $entries as $entry) {
                if (!is_array($entry) || empty($entry['src']) || !is_string($entry['src'])) {
                    continue;
                }
                $source = !empty($entry['encoded']) ? base64_decode($entry['src'], true) : $entry['src'];
                if (is_string($source) && $source !== '') {
                    $sources[] = $source;
                }
            }
        }
        return $sources;
    }
}

if (!function_exists('wpc_copy_links_scan')) {

    function wpc_copy_links_scan($html)
    {
        $found = [];
        try {
            if (!is_string($html) || $html === '' || !function_exists('content_url') || !function_exists('site_url') || !defined('WPINC')) {
                return [];
            }
            if (preg_match_all('#wpc-assets\\\\?/delay\\\\?/(r-[0-9a-f]{32}\.(?:js|json))\b#', $html, $sidecars)) {
                foreach ($sidecars[1] as $sidecar) {
                    $found['s:' . $sidecar] = true;
                }
            }
            if (preg_match_all('#wpc-assets\\\\?/(wpc-body-[0-9a-f]{12}\.js)\b#', $html, $bodies)) {
                foreach ($bodies[1] as $body) {
                    $found['b:' . $body] = true;
                }
            }
            if (stripos($html, 'wpc-hero-ext') !== false) {
                $heroCopies = (int) preg_match_all('#wpc-hero-ext(?:\\\\?/|%2F)([0-9a-f]{40}-\d{2,4}\.avif)#i', $html, $heroes);
                foreach ($heroCopies > 0 ? $heroes[1] : [] as $hero) {
                    $found['h:' . strtolower($hero)] = true;
                }
                if ($heroCopies < substr_count(strtolower($html), 'wpc-hero-ext')) {
                    $found['h:*'] = true;
                }
            }
            $values = preg_match_all('/(?<![\w:-])[\w:-]*(?:href|src)\s*=\s*(["\'])(.*?)\1/is', $html, $attributes) ? $attributes[2] : [];
            $values = array_merge($values, wpc_copy_links_registry_sources($html));
            if (stripos($html, 'data-wpc-rest') !== false && preg_match_all('/\sdata-wpc-rest\s*=\s*(["\'])(.*?)\1/is', $html, $parked)) {
                $restAll = function_exists('wpc_policy_cohort') && ((int) wpc_policy_cohort('hero_same_origin') === 1 || (int) wpc_policy_cohort('bg_mobile_src') === 1);
                foreach ($parked[2] as $restValue) {
                    if ($restAll || stripos($restValue, '/cache/critical/used-css/') !== false || preg_match('#\.phone-[0-9a-f]{12}\.css(?:[?\#]|$)#i', html_entity_decode($restValue, ENT_QUOTES, 'UTF-8'))) {
                        $values[] = $restValue;
                    }
                }
            }
            if ($values === []) {
                return array_keys($found);
            }
            $roots = [
                'c' => rtrim((string) parse_url(content_url(), PHP_URL_PATH), '/'),
                'i' => rtrim((string) parse_url(site_url('/' . WPINC . '/'), PHP_URL_PATH), '/'),
            ];
            $bare = function ($host) {
                $host = strtolower(trim((string) $host));
                return strpos($host, 'www.') === 0 ? substr($host, 4) : $host;
            };
            $own = [];
            $hosts = function_exists('wpc_crit_own_hosts') ? wpc_crit_own_hosts() : [];
            $hosts[] = function_exists('wpc_cdn_host') ? wpc_cdn_host() : '';
            $hosts[] = (string) parse_url(content_url(), PHP_URL_HOST);
            $hosts[] = (string) parse_url(site_url('/'), PHP_URL_HOST);
            foreach ($hosts as $host) {
                if ($bare($host) !== '') {
                    $own[$bare($host)] = true;
                }
            }
            $known = [];
            $stores = [];
            $kept = [];
            foreach ($values as $value) {
                if (stripos($value, '.css') === false && stripos($value, '.js') === false) {
                    continue;
                }
                $url = trim(html_entity_decode($value, ENT_QUOTES, 'UTF-8'));
                $url = substr($url, 0, strcspn($url, '?#'));
                if (!preg_match('/\.(?:css|js)$/i', $url)) {
                    continue;
                }
                if (($at = strrpos($url, '://')) !== false) {
                    $rest = substr($url, $at + 3);
                } elseif (strpos($url, '//') === 0) {
                    $rest = substr($url, 2);
                } else {
                    $rest = null;
                }
                if ($rest !== null) {
                    $slash = strpos($rest, '/');
                    if ($slash === false || strpos(substr($rest, 0, $slash), '@') !== false) {
                        continue;
                    }
                    $host = preg_replace('/:\d+$/', '', substr($rest, 0, $slash));
                    if (!isset($own[$bare($host)])) {
                        continue;
                    }
                    $path = substr($rest, $slash);
                } elseif ($url[0] === '/') {
                    $path = $url;
                } else {
                    continue;
                }
                foreach ($roots as $root => $prefix) {
                    if ($prefix === '' || strpos($path, $prefix . '/') !== 0) {
                        continue;
                    }
                    $relative = rawurldecode(substr($path, strlen($prefix) + 1));
                    if ($relative !== '' && $root === 'c' && strpos($relative, '..') === false && preg_match('#^cache/wp-cio/(css|js)/(.+)$#', $relative, $store)) {
                        $stores[count($stores) < 200 && preg_match('#^[A-Za-z0-9._/-]{1,200}$#', $store[2]) ? 'w:' . $store[1] . '/' . $store[2] : 'w:*'] = true;
                        break;
                    }
                    if ($relative !== '' && $root === 'c' && strpos($relative, '..') === false && preg_match('#^cache/((?:combine|critical/(?:combined|used-css|sidecar))/.+)$#', $relative, $keep)) {
                        if (count($kept) < 100 && preg_match('#^[A-Za-z0-9._/-]{1,200}$#', $keep[1])) {
                            $kept['k:' . $keep[1]] = true;
                        }
                        break;
                    }
                    if ($relative === '' || strpos($relative, '..') !== false || preg_match('/[\x00-\x1f\\\\]/', $relative)
                        || preg_match('#^cache/(?:wp-cio|wp-cio-fonts|critical|combine)/|(?:^|/)wpc-assets/#', $relative)) {
                        break;
                    }
                    $token = $root . ':' . $relative;
                    if (!isset($found[$token]) && !wpc_copy_links_missing($token, $known)) {
                        $found[$token] = true;
                    }
                    break;
                }
                if (count($found) >= 400) {
                    $stores['w:*'] = true;
                    break;
                }
            }
        } catch (\Throwable $e) {
            return [];
        }
        return array_merge(array_keys($found), array_keys($stores), array_keys($kept));
    }

    function wpc_copy_links_file($token)
    {
        $token = (string) $token;
        $relative = substr($token, 2);
        if (strlen($token) < 3 || $token[1] !== ':' || $relative[0] === '/' || strpos($relative, '..') !== false) {
            return '';
        }
        if ($token[0] === 'c' && defined('WP_CONTENT_DIR')) {
            return rtrim(WP_CONTENT_DIR, '/') . '/' . $relative;
        }
        if ($token[0] === 'i' && defined('ABSPATH') && defined('WPINC')) {
            return rtrim(ABSPATH, '/') . '/' . WPINC . '/' . $relative;
        }
        return '';
    }

    function wpc_copy_links_missing($token, array &$known = [])
    {
        $token = (string) $token;
        if (!isset($known[$token])) {
            $file = wpc_copy_links_file($token);
            $known[$token] = $file !== '' && !@is_file($file);
        }
        return $known[$token];
    }

    function wpc_copy_links_record($file, $html)
    {
        try {
            $tokens = wpc_copy_links_scan($html);
            $tmp = $file . '.tmp.' . wpc_host_call('getmypid') . '.' . substr(md5(uniqid('', true)), 0, 8);
            if (wpc_fs_put($tmp, implode("\n", array_merge(['v:2', 'b:' . strlen((string) $html)], $tokens)) . "\n") === false || !@rename($tmp, $file)) {
                @unlink($tmp);
                @unlink($file);
                return 0;
            }
            if (function_exists('wpc_missing_asset_audit_arm')) {
                foreach ($tokens as $token) {
                    if (strpos($token, 'w:') !== 0 && strpos($token, 'k:') !== 0 && strpos($token, 'h:') !== 0) {
                        wpc_missing_asset_audit_arm();
                        break;
                    }
                }
            }
            return count($tokens);
        } catch (\Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('wpc_br_prestore')) {

    function wpc_br_prestore($brFile, $md5File, $document)
    {
        if (!function_exists('brotli_compress') || !is_string($document) || strlen($document) > (int) apply_filters('wpc_br_prestore_max_bytes', 1500000)
            || wpc_preload_admission($document, true) === null) {
            return false;
        }
        if (empty($GLOBALS['wpc_br_prestore_queue'])) {
            register_shutdown_function('wpc_br_prestore_run');
        }
        $GLOBALS['wpc_br_prestore_queue'][$brFile] = [$md5File, $document];
        return true;
    }

    function wpc_br_prestore_run()
    {
        $written = 0;
        try {
            $queue = isset($GLOBALS['wpc_br_prestore_queue']) ? (array) $GLOBALS['wpc_br_prestore_queue'] : [];
            unset($GLOBALS['wpc_br_prestore_queue']);
            if ($queue === []) {
                return 0;
            }
            if (function_exists('wpc_finish_request') && empty($GLOBALS['wpc_response_released'])) {
                wpc_finish_request();
            }
            if (function_exists('ignore_user_abort')) {
                @wpc_host_call('ignore_user_abort', true);
            }
            foreach ($queue as $target => $job) {
                if (strtolower(trim((string) @file_get_contents($job[0]))) !== md5($job[1])) {
                    continue;
                }
                $pair = function_exists('wpc_br_compress_split') ? wpc_br_compress_split($job[1], 11) : null;
                $packed = $pair !== null ? $pair[0] : @brotli_compress($job[1], 11);
                if (!is_string($packed) || $packed === '') {
                    continue;
                }
                $tailTarget = function_exists('wpc_br_tail_path') ? wpc_br_tail_path($target) : $target . 'tail';
                $publish = wpc_page_copy_guard();
                if (!$publish) {
                    continue;
                }
                $tmp = $target . '.tmp.' . wpc_host_call('getmypid') . '.' . substr(md5(uniqid('', true)), 0, 8);
                if (wpc_fs_put($tmp, $packed) === false) {
                    @unlink($tmp);
                    fclose($publish);
                    continue;
                }
                if (strtolower(trim((string) @file_get_contents($job[0]))) !== md5($job[1]) || !@rename($tmp, $target)) {
                    @unlink($tmp);
                    fclose($publish);
                    continue;
                }
                $tailTmp = $tailTarget . '.tmp.' . wpc_tmp_token();
                if ($pair !== null && wpc_fs_put($tailTmp, $pair[1]) !== false && @rename($tailTmp, $tailTarget)) {
                    $pair = null;
                }
                if ($pair !== null) {
                    @unlink($tailTmp);
                    @unlink($tailTarget);
                }
                $written++;
                fclose($publish);
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('br-prestored', basename(dirname($target)), '', ['bytes' => strlen($packed), 'device' => strpos(basename($target), 'mobile_') === 0 ? 'mobile' : 'desktop']);
                }
            }
        } catch (\Throwable $e) {
        }
        return $written;
    }
}

if (!function_exists('wpc_served_head_matcher')) {

    function wpc_served_head_matcher()
    {
        $zone = '[^"\'\s\/>:]*\.zapwp\.(?:com|net)';
        if (function_exists('wpc_cdn_host')) {
            $host = (string) wpc_cdn_host();
            if ($host !== '') {
                $zone .= '|' . preg_quote($host, '~');
            }
        }
        return [
            'crit' => '~(?<![\w:-])id\s*=\s*["\']?wpc-(?:critical-css|font-faces|font-subsets|font-fallbacks|crit-faces|fonts-css|font-carrier|live-faces)~i',
            'tag'  => '~' . implode('|', [
                '(?<![\w:-])id\s*=\s*["\']?(?:wpc-|wpcompress|wps[-_]ic)',
                '(?<![\w:-])class\s*=\s*(["\'])(?:(?!\1)[^>])*?(?<![\w-])(?:wpc-|wps-inline|wps-ic)',
                '(?<=[\s"\'])data-(?:wpc|wps-ic)[\w-]*',
                '(?<=[\s"\'])data-script-id\s*=',
                '(?<![\w:-])(?:type|rel)\s*=\s*["\']?(?:text\/)?wpc[-\/]',
                '(?<![\w:-])name\s*=\s*["\']?wpc-',
                '(?<![\w:-])(?:src|href)\s*=\s*["\']?[^"\'\s>]*(?:\/plugins\/wp-compress-image-optimizer\/|\/cache\/wp-cio\/|\/wpc-assets\/|\/wpc-yield-)',
                '^<link\b(?=[^>]*(?<![\w:-])rel\s*=\s*["\']?(?:dns-prefetch|preconnect|preload|prefetch|modulepreload)\b)[^>]*(?<![\w:-])href\s*=\s*["\']?(?:https?:)?\/\/(?:' . $zone . ')(?:[\/"\'\s>:]|$)',
            ]) . '~i',
            'theme' => '~(?<![\w:-])(?:type|rel)\s*=\s*["\']?wpc-(?:mobile-)?stylesheet\b~i',
            'body' => '~^\s*(?:(?:picture)?\.wpc-|var\s+(?:n489D_vars|integrationActive)\b|window\.(?:__)?wpc|\(function\(\)\s*\{\s*\/\/\s*Flag to track if our handler is active)~i',
        ];
    }

    function wpc_served_head_slices($html)
    {
        if (!is_string($html) || $html === '' || preg_match('~<head(?=[\s>/])~i', $html, $opening, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }
        $start = $opening[0][1];
        $matcher = wpc_served_head_matcher();
        $rawText = ['script' => 1, 'style' => 1, 'title' => 1, 'textarea' => 1, 'noscript' => 1, 'template' => 1];
        $slices = ['crit' => '', 'wpc' => '', 'other' => ''];
        if (preg_match('~\G<head\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>~i', $html, $tag, 0, $start) !== 1) {
            return null;
        }
        $slices['other'] .= $tag[0];
        $at = $start + strlen($tag[0]);
        $limit = $start + 4194304;
        while ($at < $limit) {
            $lt = strpos($html, '<', $at);
            if ($lt === false) {
                return null;
            }
            if ($lt > $at) {
                $slices['other'] .= substr($html, $at, $lt - $at);
            }
            $at = $lt;
            $next = isset($html[$at + 1]) ? $html[$at + 1] : '';
            if ($next === '!' && substr($html, $at, 4) === '<!--') {
                $end = strpos($html, '-->', $at + 4);
                if ($end === false) {
                    return null;
                }
                $slices['other'] .= substr($html, $at, $end + 3 - $at);
                $at = $end + 3;
                continue;
            }
            if ($next === '!' || $next === '?') {
                $end = strpos($html, '>', $at);
                if ($end === false) {
                    return null;
                }
                $slices['other'] .= substr($html, $at, $end + 1 - $at);
                $at = $end + 1;
                continue;
            }
            if ($next === '/') {
                $closing = preg_match('~\G</([a-zA-Z][a-zA-Z0-9:-]*)[^>]*+>~', $html, $tag, 0, $at);
                if ($closing === false) {
                    return null;
                }
                if ($closing !== 1) {
                    $slices['other'] .= '<';
                    $at++;
                    continue;
                }
                $slices['other'] .= $tag[0];
                $at += strlen($tag[0]);
                if (strtolower($tag[1]) === 'head') {
                    return ['head' => substr($html, $start, $at - $start)] + $slices;
                }
                continue;
            }
            $opened = preg_match('~\G<([a-zA-Z][a-zA-Z0-9:-]*+)(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>~', $html, $tag, 0, $at);
            if ($opened === false) {
                return null;
            }
            if ($opened !== 1) {
                $slices['other'] .= '<';
                $at++;
                continue;
            }
            $name = strtolower($tag[1]);
            if ($name === 'body') {
                return null;
            }
            $end = $at + strlen($tag[0]);
            if (isset($rawText[$name])) {
                $close = stripos($html, '</' . $name, $end);
                $closeEnd = $close === false ? false : strpos($html, '>', $close);
                if ($closeEnd === false) {
                    return null;
                }
                $end = $closeEnd + 1;
            }
            $piece = substr($html, $at, $end - $at);
            $owner = 'other';
            $crit = preg_match($matcher['crit'], $tag[0]);
            $mark = $crit === 1 ? 0 : preg_match($matcher['tag'], $name === 'noscript' || $name === 'template' ? $piece : $tag[0]);
            if ($crit === false || $mark === false) {
                return null;
            }
            if ($crit === 1) {
                $owner = 'crit';
            } elseif ($mark === 1 && !($name === 'style' && preg_match($matcher['theme'], $tag[0]) === 1)) {
                $owner = 'wpc';
            } elseif (($name === 'style' || $name === 'script') && stripos($tag[0], ' src') === false) {
                $inline = preg_match($matcher['body'], substr($piece, strlen($tag[0]), 96));
                if ($inline === false) {
                    return null;
                }
                $owner = $inline === 1 ? 'wpc' : 'other';
            }
            $slices[$owner] .= $piece;
            $at = $end;
        }
        return null;
    }

    function wpc_served_head_measure($html, $device)
    {
        if (!function_exists('gzencode')) {
            return null;
        }
        $slices = wpc_served_head_slices($html);
        if ($slices === null) {
            return null;
        }
        $gz = function ($bytes) {
            return $bytes === '' ? 0 : strlen((string) gzencode($bytes, 6));
        };
        return [
            'raw_b'        => strlen($slices['head']),
            'gz6_b'        => $gz($slices['head']),
            'crit_b'       => strlen($slices['crit']),
            'crit_gz6_b'   => $gz($slices['crit']),
            'wpc_b'        => strlen($slices['wpc']),
            'wpc_gz6_b'    => $gz($slices['wpc']),
            'other_b'      => strlen($slices['other']),
            'other_gz6_b'  => $gz($slices['other']),
            'device'       => $device === 'mobile' ? 'mobile' : 'desktop',
            'stored_at'    => 0,
        ];
    }

    function wpc_served_head_record($file, $html, $prefix, $copyFile)
    {
        try {
            $head = wpc_served_head_measure($html, strpos((string) $prefix, 'mobile') === 0 ? 'mobile' : 'desktop');
            if ($head !== null) {
                clearstatcache(true, $copyFile);
                $head['stored_at'] = (int) @filemtime($copyFile);
            }
            if ($head === null || $head['stored_at'] <= 0) {
                @unlink($file);
                return false;
            }
            $tmp = $file . '.tmp.' . wpc_host_call('getmypid') . '.' . substr(md5(uniqid('', true)), 0, 8);
            if (wpc_fs_put($tmp, json_encode($head)) === false || !@rename($tmp, $file)) {
                @unlink($tmp);
                @unlink($file);
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

class wps_cacheHtml
{

    private $siteUrl;
    private $urlKey;
    private $cacheCopy;

    private $host;
    private $cachePath;
    private $pageIdentity = '';
    private $requestAddress = '';
    private $userFolder = '';
    private $options;
    private $url_key_class;

    public function __construct()
    {

        $this->options = get_option(WPS_IC_SETTINGS);

        $this->url_key_class = new wps_ic_url_key();
        if (!method_exists($this->url_key_class, 'requestCacheHost')) {
            return;
        }
        $this->urlKey = $this->url_key_class->setup();
        if ($this->urlKey === '' && !wps_ic_url_key::requestCacheHost()) {
            return;
        }

        if (!is_dir(WPS_IC_CACHE) && !@mkdir(rtrim(WPS_IC_CACHE, '/'), 0755, true) && !is_dir(WPS_IC_CACHE)) {
            return;
        }

        $this->userFolder = wps_ic_url_key::userFolder();

        $this->cachePath = WPS_IC_CACHE . $this->userFolder . $this->urlKey . wps_ic_url_key::cookieSuffix() . '/';
        $this->pageIdentity = wps_ic_url_key::pageIdentity();
        $this->requestAddress = wps_ic_url_key::sanitizeSameHostUrl(wps_ic_url_key::requestHostPath());
    }

    public static function isPageBuilderFE()
    {
        if (class_exists('BT_BB_Root')) {
            if (is_user_logged_in() && !is_admin()) {
                return true;
            }
        }

        return false;
    }

    public function init()
    {
        return '';
    }

    public function cacheEnabled($buffer = false)
    {

        if (!empty($_GET['test_cache'])) {
            return true;
        }

        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
            return false;
        }

        if (wpc_render_store_refused()
            && !($buffer && wpc_render_dncp_foreign() && wpc_render_unshared_why() === ''
                && wpc_render_cache_only_why() === '' && wpc_force_dncp_allowed())) {
            return false;
        }

        if (isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], 'cornerstone') !== false) {
            return false;
        }

        if (empty($this->options['cache']['advanced']) || $this->options['cache']['advanced'] == '0') {
            return false;
        }

        return true;
    }

    public function cacheValid($prefix = '')
    {
        $cacheFile = $this->cachePath . $prefix . wpc_copy_family_on_disk($this->cachePath, $prefix) . 'index.html';

        if ((!file_exists($cacheFile) || filesize($cacheFile) <= 0) && (!file_exists($cacheFile . '_gzip') || filesize($cacheFile . '_gzip') <= 0)) {
            return false;
        }

        return true;
    }

    public function cacheExpired($prefix = '')
    {

        return false;

        if (!empty($prefix)) {
            $prefix = $prefix . '_';
        }

        $cacheFile = $this->cachePath . $prefix . 'index.html';

        if (!file_exists($cacheFile . '_gzip') && !file_exists($cacheFile)) {
            return true;
        }

        $expireInterval = $this->options['cache']['expire'] * 60 * 60;
        $fileModifiedTime = filemtime($cacheFile);

        if ($fileModifiedTime + $expireInterval < time()) {
            unlink($cacheFile);
            return true;
        } else {
            return false;
        }
    }

    public function cacheExists($prefix = '')
    {
        $this->cacheCopy = null;
        if (function_exists('wpc_policy_preview') && wpc_policy_preview() !== null) {
            return false;
        }
        if ($this->cachePath === null || wpc_crit_mode_pending() || !empty($_GET['disable_cache']) || self::wpc_matched_personal_cookie() !== '') {
            return false;
        }
        if (self::wpc_load_url_key() && method_exists('wps_ic_url_key', 'serveRefusal') && wps_ic_url_key::serveRefusal(function_exists('is_user_logged_in') ? (bool) is_user_logged_in() : null) !== '') {
            return false;
        }

        if (!empty($prefix)) {
            $prefix = $prefix . '_';
        }

        if (wpc_warm_request()) {
            if (function_exists('ignore_user_abort')) {
                @wpc_host_call('ignore_user_abort', true);
            }
            return false;
        }
        if (function_exists('wpc_identity_foreign') && wpc_identity_foreign($this->cachePath, $this->pageIdentity)) {
            return false;
        }

        $family = wpc_copy_family_on_disk($this->cachePath, $prefix);
        $stale = wpc_stale_serve_plan($this->cachePath, $prefix . $family);
        if ($stale === 'miss') {
            if (($GLOBALS['wpc_shed_seen'] ?? '') !== rtrim($this->cachePath, '/') . '/' . $prefix . $family) {
                wpc_stale_unlink_copies($this->cachePath, $prefix . $family);
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('stale-serve-miss', (string) $this->urlKey, '', ['variant' => $prefix . $family]);
            }
            return false;
        }
        if ($stale === 'stale' && wpc_stale_skip_newer_post($this->cachePath, $prefix . $family, (string) $this->urlKey)) {
            return false;
        }
        if ($stale === 'stale' && $this->pageIsExcluded()) {
            return false;
        }
        $this->cacheCopy = wpc_admit_cached_page($this->cachePath, $prefix, $family, $stale === 'stale');
        if ($this->cacheCopy !== null && did_action('wp_loaded') && class_exists('wps_rewriteLogic')) {
            $stored = get_option('wpc_crit_mode_stored');
            if ($stored === 'combined' || $stored === 'split') {
                $combined = wps_rewriteLogic::wpc_combined_crit_on((array) get_option(WPS_IC_SETTINGS));
                if ($stored !== ($combined ? 'combined' : 'split')) {
                    wpc_crit_mode_schedule();
                    $this->cacheCopy = null;
                }
            }
        }
        return $this->cacheCopy !== null;
    }

    private function pageIsExcluded()
    {
        if (!function_exists('get_option') || !class_exists('wps_ic_url_key') || (class_exists('wps_ic_cache_integrations') && wps_ic_cache_integrations::excludeRetireOff())) {
            return false;
        }
        $excludes = get_option('wpc-excludes');
        if (!is_array($excludes)) {
            return false;
        }
        $list = isset($excludes['cache']) ? (is_array($excludes['cache']) ? $excludes['cache'] : explode("\n", (string) $excludes['cache'])) : [];
        if ($list && wps_ic_url_key::requestCacheExcludedBy($list) !== false) {
            return true;
        }
        $pageKeys = get_option('wpc-excluded-page-keys');
        return is_array($pageKeys) && isset($pageKeys['keys']) && is_array($pageKeys['keys']) && in_array((string) $this->urlKey, $pageKeys['keys'], true);
    }

    public static function critBgPreload($buffer, $imagePreloads = null)
    {
        if (!$imagePreloads instanceof wps_ic_image_preload_set) {
            return $buffer;
        }
        if (!is_string($buffer) || wpc_lcp_bg_preloaded($buffer)
            || strpos($buffer, 'id="wpc-crit-bg-preload"') !== false
            || !apply_filters('wpc_crit_bg_preload', true)
            || !preg_match('/<style[^>]*id="wpc-critical-css"[^>]*>(.*?)<\/style>/s', $buffer, $wpc_pm)) {
            return $buffer;
        }
        $wpc_pick = self::critBgPick($wpc_pm[1]);
        if ($wpc_pick === null) {
            return $buffer;
        }
        $wpc_chrome_veto = $wpc_pick['veto'];
        if ($wpc_pick['url'] === '') {
            if (function_exists('wpc_belt_receipt')) {
                wpc_belt_receipt('crit-bg-preload-vetoed', $wpc_chrome_veto, true);
            }
            return $buffer;
        }

        if (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_page_lcp_json_file')
            && (string) wps_rewriteLogic::wpc_page_lcp_json_file() !== '') {

            if (function_exists('wpc_belt_receipt')) {
                wpc_belt_receipt('crit-bg-preload-skipped', ['why' => 'observation-present', 'src' => substr((string) $wpc_pick['url'], -120)], true);
            }
            return $buffer;
        }
        $wpc_text = $wpc_pick['text'];
        $wpc_url = $wpc_pick['url'];
        $wpc_matched = $wpc_pick['matched'];
        $wpc_set = null;
        if (class_exists('wps_rewriteLogic') && wps_rewriteLogic::bg_hero_match_on()) {
            $wpc_set = self::critBgSet($wpc_pm[1], (int) strpos($wpc_pm[1], $wpc_text));
            if ($wpc_set !== null && self::critBgDense($wpc_set)) {
                if (function_exists('wpc_belt_receipt')) {
                    wpc_belt_receipt('crit-bg-preload-vetoed', ['why' => 'density-set', 'src' => substr($wpc_set['url'], -120)]
                        + ($wpc_chrome_veto === null ? [] : ['after' => 'ui-chrome']), true);
                }
                return $buffer;
            }
        }
        if ($wpc_chrome_veto !== null && function_exists('wpc_belt_receipt')) {
            wpc_belt_receipt('crit-bg-preload-vetoed', $wpc_chrome_veto, true);
        }
        $wpc_preload_device = 'both';
        if (class_exists('wps_ic_atf_observation') && wps_ic_atf_observation::heroFold()) {
            $wpc_standdown = [];
            foreach (['mobile', 'desktop'] as $wpc_stand_device) {
                if (wps_ic_atf_observation::lcpHeld($wpc_stand_device) || wps_ic_atf_observation::lcpUnknown($wpc_stand_device)) {
                    $wpc_standdown[] = $wpc_stand_device;
                }
            }
            if (!empty($wpc_standdown)) {
                $wpc_combined = class_exists('wps_rewriteLogic') && wps_rewriteLogic::wpc_combined_crit_on();
                $wpc_render_device = (function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile()) ? 'mobile' : 'desktop';
                if (!$wpc_combined) {
                    if (in_array($wpc_render_device, $wpc_standdown, true)) {
                        $imagePreloads->declined('lcp-hold');
                        return $buffer;
                    }
                } elseif (count($wpc_standdown) > 1) {
                    $imagePreloads->declined('lcp-hold');
                    return $buffer;
                } else {
                    $wpc_preload_device = $wpc_standdown[0] === 'mobile' ? 'desktop' : 'mobile';
                }
            }
        }
        if ($wpc_matched !== null && class_exists('wps_rewriteLogic') && wps_rewriteLogic::wpc_combined_crit_on()) {
            if ($wpc_preload_device === 'both') {
                $wpc_preload_device = count($wpc_matched) === 2 ? 'both' : $wpc_matched[0];
            } elseif (!in_array($wpc_preload_device, $wpc_matched, true)) {
                return $buffer;
            }
        }
        $wpc_ph = html_entity_decode($wpc_url, ENT_QUOTES);
        if (strpos($wpc_ph, '//') === 0) {
            $wpc_ph = 'https:' . $wpc_ph;
        } elseif ($wpc_ph[0] === '/' && !empty($_SERVER['HTTP_HOST'])) {
            $wpc_ph = 'https://' . $_SERVER['HTTP_HOST'] . $wpc_ph;
        }
        if (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_align_crit_urls_to_zone')) {
            $aligned_href = wps_rewriteLogic::wpc_align_crit_urls_to_zone('url(' . $wpc_ph . ')');
            if (is_string($aligned_href) && preg_match('#url\((https?://[^)]+)\)#i', $aligned_href, $aligned_match)) {
                $wpc_ph = $aligned_match[1];
            }
        }
        $wpc_inlined = ['mobile' => wpc_lcp_bg_inlined($buffer, 'mobile'), 'desktop' => wpc_lcp_bg_inlined($buffer, 'desktop')];
        if ($wpc_preload_device !== 'both' ? $wpc_inlined[$wpc_preload_device]
            : (wpc_lcp_both_blobs($buffer) ? ($wpc_inlined['mobile'] && $wpc_inlined['desktop']) : ($wpc_inlined['mobile'] || $wpc_inlined['desktop']))) {
            $imagePreloads->declined('inline-bg');
            return $buffer;
        }
        $wpc_type = '';
        $wpc_painted = self::critBgPainted($wpc_set);
        if ($wpc_painted !== null) {
            $wpc_ph = $wpc_painted[0];
            $wpc_type = $wpc_painted[1];
        }
        $imagePreloads->add('wpc-crit-bg-preload', esc_url($wpc_ph), $wpc_preload_device, 'crit-bg',
            wps_ic_image_preload_set::RANK_CRIT_BACKGROUND, ['kind' => wps_ic_image_preload_set::KIND_BACKGROUND] + ($wpc_type !== '' ? ['type' => $wpc_type] : [])
            + ($wpc_matched === null ? [] : ['supersedes' => [wps_ic_image_preload_set::SLOT_ATF_BG], 'exact' => true]));
        return $buffer;
    }

    public static function critBgPick($crit)
    {
        $wpc_rx = '/background(?:-image)?\s*:\s*[^;{}]*url\(\s*([\'"]?)((?:https?:)?\/[^)\'"]{8,500}\.(?:jpe?g|png|webp|avif|svg)(?:\?[^)\'"]{0,120})?)\1/i';
        if (!is_string($crit) || !preg_match($wpc_rx, $crit, $wpc_pu, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $wpc_text = $wpc_pu[0][0];
        $wpc_url = $wpc_pu[2][0];
        $wpc_matched = null;
        $wpc_chrome_veto = null;
        if (self::critBgChrome($wpc_url)) {
            $wpc_next = self::critBgPastChrome($crit, $wpc_pu[0][1] + strlen($wpc_text), $wpc_rx);
            $wpc_chrome_veto = ['why' => 'ui-chrome', 'src' => substr((string) $wpc_url, -120)]
                + ($wpc_next === null ? [] : ['then' => substr((string) $wpc_next[1], -120)]);
            if ($wpc_next === null) {
                return ['text' => $wpc_text, 'url' => '', 'matched' => null, 'veto' => $wpc_chrome_veto];
            }
            list($wpc_text, $wpc_url, $wpc_matched) = $wpc_next;
        }
        return ['text' => $wpc_text, 'url' => $wpc_url, 'matched' => $wpc_matched, 'veto' => $wpc_chrome_veto];
    }

    private const CRIT_BG_CHROME = '/default-skin|photoswipe|sprite|\/icons?[\/.-]|loading|spinner|arrow/i';

    private static function critBgChrome($url)
    {
        return preg_match(self::CRIT_BG_CHROME, (string) $url) === 1;
    }

    private static function critBgPastChrome($css, $from, $rx)
    {
        if (!class_exists('wps_ic_atf_observation') || !class_exists('wps_rewriteLogic') || wps_rewriteLogic::bg_preload_scan_off()) {
            return null;
        }
        $devices = wps_rewriteLogic::wpc_combined_crit_on() ? ['mobile', 'desktop'] : [(function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile()) ? 'mobile' : 'desktop'];
        $measured = [];
        foreach ($devices as $device) {
            $url = wps_ic_atf_observation::lcpBackgroundUrl($device);
            if ($url !== '') {
                $measured[$device] = $url;
            }
        }
        if (!$measured || !preg_match_all($rx, (string) substr((string) $css, $from), $found, PREG_SET_ORDER)) {
            return null;
        }
        foreach ($found as $candidate) {
            if (self::critBgChrome($candidate[2])) {
                continue;
            }
            $matched = [];
            foreach ($measured as $device => $url) {
                if (wps_ic_image_preload_set::sameRendition($candidate[2], $url)) {
                    $matched[] = $device;
                }
            }
            if ($matched) {
                return [$candidate[0], $candidate[2], $matched];
            }
        }
        return null;
    }

    private static function critBgSet($css, $offset)
    {
        $open = strrpos(substr((string) $css, 0, $offset), '{');
        $close = strpos((string) $css, '}', $offset);
        if ($open === false || $close === false) {
            return null;
        }
        $block = substr((string) $css, $open + 1, $close - $open - 1);
        foreach (['(?<![-\w])image-set', '-webkit-image-set'] as $function) {
            if (!preg_match_all('/background(?:-image)?\s*:\s*[^;{}]*?(' . $function . ')\(\s*(?:url\(\s*(?<q>[\'"]?)(?<u>[^)\'"\s]+)\k<q>\s*\)|(?<sq>[\'"])(?<s>[^\'"]+)\k<sq>)(?:\s*type\(\s*(?<tq>[\'"])(?<t>[^\'"]+)\k<tq>\s*\))?/i', $block, $matches, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $last = count($matches[0]) - 1;
            $paren = $matches[1][$last][1] + strlen($matches[1][$last][0]);
            $depth = 0;
            $quote = '';
            $args = null;
            for ($i = $paren, $length = strlen($block); $i < $length; $i++) {
                $char = $block[$i];
                if ($quote !== '') {
                    if ($char === '\\') {
                        $i++;
                    } elseif ($char === $quote) {
                        $quote = '';
                    }
                } elseif ($char === '"' || $char === "'") {
                    $quote = $char;
                } elseif ($char === '(') {
                    $depth++;
                } elseif ($char === ')' && --$depth === 0) {
                    $args = substr($block, $paren + 1, $i - $paren - 1);
                    break;
                }
            }
            $candidate = $matches['u'][$last][0] !== '' ? $matches['u'][$last][0] : $matches['s'][$last][0];
            return ['url' => html_entity_decode($candidate, ENT_QUOTES), 'type' => isset($matches['t'][$last][0]) ? $matches['t'][$last][0] : '', 'args' => $args];
        }
        return null;
    }

    private static function critBgDense(array $set)
    {
        if ($set['args'] === null) {
            return false;
        }
        $bare = preg_replace('/url\(\s*(?:"[^"]*"|\'[^\']*\'|[^)]*)\s*\)|"[^"]*"|\'[^\']*\'/i', ' ', $set['args']);
        return is_string($bare) && preg_match('/(?<![\w.-])(?:\d+\.?\d*|\.\d+)(?:x|dpi|dppx|dpcm)(?![\w-])/i', $bare) === 1;
    }

    private static function critBgPainted($set)
    {
        if (!is_array($set) || $set['args'] === null || self::critBgChrome($set['url'])) {
            return null;
        }
        return [$set['url'], $set['type']];
    }

    public static function bricksAtfUnveil($buffer)
    {
        if (!is_string($buffer) || strpos($buffer, 'bricks-lazy-hidden') === false
            || strpos($buffer, 'id="wpc-bricks-unveil"') !== false || !apply_filters('wpc_bricks_unveil', true)) {
            return $buffer;
        }
        if (!preg_match('/<style[^>]*id="wpc-critical-css"[^>]*>(.*?)<\/style>/s', $buffer, $wpc_bm)) {

            $strippedTags = 0;
            $wpc_st = preg_replace_callback('/<[a-z][a-z0-9-]*\b[^>]*\bclass=["\'][^"\']*bricks-lazy-hidden[^"\']*["\'][^>]*>/i', function ($m) {
                return preg_replace('/\s*\bbricks-lazy-hidden\b/', '', $m[0]);
            }, $buffer, -1, $strippedTags);

            if (is_string($wpc_st) && $strippedTags > 0 && function_exists('wpc_belt_receipt')) {
                wpc_belt_receipt('bricks-unveil', ['how' => 'class-stripped', 'n' => $strippedTags], true);
            }
            return is_string($wpc_st) ? $wpc_st : $buffer;
        }
        $wpc_out = '';
        $unveiledRules = 0;
        if (preg_match_all('/([^{}]+)\{([^{}]*)\}/', $wpc_bm[1], $wpc_br, PREG_SET_ORDER)) {
            foreach ($wpc_br as $wpc_r) {
                if (strlen($wpc_out) > 8192 || strpos($wpc_r[1], 'bricks-lazy-hidden') !== false) {
                    continue;
                }
                if (!preg_match_all('/(?:^|;)\s*(background(?:-image)?)\s*:\s*([^;]+)/i', $wpc_r[2], $wpc_bd, PREG_SET_ORDER)) {
                    continue;
                }
                $wpc_sels = [];
                foreach (explode(',', $wpc_r[1]) as $wpc_s) {
                    $wpc_s = trim($wpc_s);
                    if ($wpc_s === '' || $wpc_s[0] === '@') {
                        continue;
                    }

                    $wpc_lz = '.bricks-lazy-hidden.bricks-lazy-hidden.bricks-lazy-hidden';
                    if (preg_match('/^(.*?)((?:::?[a-zA-Z-]+(?:\([^()]*\))?)+)$/', $wpc_s, $wpc_pm) && $wpc_pm[1] !== '') {
                        $wpc_sels[] = $wpc_pm[1] . $wpc_lz . $wpc_pm[2];
                    } else {
                        $wpc_sels[] = $wpc_s . $wpc_lz;
                    }
                }
                if (!$wpc_sels) {
                    continue;
                }
                $wpc_decl = '';
                foreach ($wpc_bd as $wpc_d) {
                    $wpc_v = trim(preg_replace('/\s*!important\s*/i', '', $wpc_d[2]));
                    if ($wpc_v === '' || stripos($wpc_v, 'none') === 0) {
                        continue;
                    }

                    if (!preg_match('/\burl\(|\bimage-set\(|-gradient\(/i', $wpc_v)) {
                        continue;
                    }
                    $wpc_decl .= strtolower($wpc_d[1]) . ':' . $wpc_v . ' !important;';
                }
                if ($wpc_decl !== '') {
                    $wpc_out .= implode(',', $wpc_sels) . '{' . $wpc_decl . '}';
                    $unveiledRules++;
                }
            }
        }
        if ($wpc_out !== '') {

            $buffer = str_replace($wpc_bm[0], $wpc_bm[0] . '<style id="wpc-bricks-unveil">@layer wpc-unveil{' . $wpc_out . '}</style>', $buffer);

            if (function_exists('wpc_belt_receipt')) {
                wpc_belt_receipt('bricks-unveil', ['how' => 'rules-reasserted', 'n' => $unveiledRules], true);
            }
        }
        return $buffer;
    }

    public static function wpc_make_managed_css_live($buffer)
    {
        $lateFaces = 0;
        $flipLinks = 0;
        $restLinks = 0;
        $buffer = (string) preg_replace_callback('~<style\b(?=[^>]*id=["\']wpc-late-faces["\'])' . WPC_CSS_TAG_ATTRIBUTES . '>~i', function ($m) use (&$lateFaces) {
            if (wpc_css_opt_out($m[0])) {
                return $m[0];
            }
            $tag = preg_replace('/(<style\b[^>]*id=["\']wpc-late-faces["\'][^>]*?)\s*media=["\']not all["\']/i', '$1', $m[0], 1, $changed);
            $tag = preg_replace('/\s+type=["\']wpc\/late-faces["\']/i', '', (string) ($tag ?? $m[0]), 1, $typed);
            $lateFaces += $changed + $typed;
            return $tag ?? $m[0];
        }, $buffer);
        $buffer = (string) preg_replace_callback('~<link\b(?=[^>]*data-wpc-lf-href=["\']([^"\']+)["\'])' . WPC_CSS_TAG_ATTRIBUTES . '>~i', function ($lf) use (&$flipLinks) {
            if (wpc_css_opt_out($lf[0])) {
                return $lf[0];
            }
            $flipLinks++;
            return '<link rel="stylesheet" href="' . $lf[1] . '" />';
        }, $buffer);
        $buffer = (string) preg_replace_callback('~<link\b(?=[^>]*id=["\']wpc-used-css-rest["\'])' . WPC_CSS_TAG_ATTRIBUTES . '>~i', function ($ur) use (&$restLinks) {
            if (!wpc_css_opt_out($ur[0]) && preg_match('/data-wpc-rest=["\']([^"\']+)["\']/i', $ur[0], $uh)) {
                $restLinks++;
                return '<link rel="stylesheet" id="wpc-used-css-rest" href="' . $uh[1] . '" />';
            }
            return $ur[0];
        }, $buffer);

        if (($lateFaces + $flipLinks + $restLinks) > 0 && function_exists('wpc_belt_receipt')) {
            wpc_belt_receipt('css-total-live-disarmed', [
                'why' => !empty($GLOBALS['wpc_crit_park_refused']) ? 'park-refused' : 'passthrough',
                'late_faces' => $lateFaces, 'flip_links' => $flipLinks, 'rest' => $restLinks,
            ], true);
        }
        return $buffer;
    }

    public static function wpc_css_total_live()
    {
        if (!empty($GLOBALS['wpc_crit_park_refused'])) {
            return true;
        }

        return function_exists('get_option') && get_option('wpc_css_passthrough') === '1'
            && apply_filters('wpc_css_passthrough', true);
    }

    public static function wpc_is_sidecar_reachable($url, $expect_len, $force_probe = false)
    {
        static $verdict = null;
        if ($verdict !== null && !$force_probe) {
            return $verdict === 'ok';
        }
        if (!apply_filters('wpc_css_sidecar_probe', true)) {
            $verdict = 'ok';
            return true;
        }
        if (!function_exists('get_option') || !function_exists('wp_remote_get')) {
            $verdict = 'down';
            return false;
        }
        if (function_exists('wpc_under_pressure') && wpc_under_pressure()) {

            $verdict = 'down';
            return false;
        }
        $plugin_version = defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '';
        $stored_probe = get_option('wpc_sidecar_probe358', []);
        $carried_ok = false;
        $carried_from = '';
        $carried_age = 0;
        if (is_array($stored_probe) && !empty($stored_probe['v']) && !empty($stored_probe['t'])) {
            $probe_age = time() - (int) $stored_probe['t'];
            $verdict_ttl = $stored_probe['v'] === 'ok' ? 30 * DAY_IN_SECONDS : 6 * HOUR_IN_SECONDS;
            if ($probe_age < $verdict_ttl) {
                if ((string) (isset($stored_probe['pv']) ? $stored_probe['pv'] : '') === $plugin_version) {
                    $verdict = (string) $stored_probe['v'];
                    return $verdict === 'ok';
                }
                $carried_ok = $stored_probe['v'] === 'ok' && !$force_probe;
                $carried_from = (string) (isset($stored_probe['pv']) ? $stored_probe['pv'] : '');
                $carried_age = $probe_age;
            }
        }
        $response = wpc_tls_request('wp_remote_get', $url, ['timeout' => 2, 'redirection' => 0,
            'sslverify' => wpc_tls_loopback_sslverify($url), 'headers' => ['Cache-Control' => 'no-cache']]);
        $probe_queued = false;
        if (function_exists('wpc_net_defer_on_render_guard') && wpc_net_defer_on_render_guard($response, 'sidecar358', function () use ($url, $expect_len) { wps_cacheHtml::wpc_is_sidecar_reachable($url, $expect_len, true); }, $probe_queued, true)) {
            $carried_ok = $carried_ok && $probe_queued === true;
            $verdict = $carried_ok ? 'ok' : 'down';
            if ($carried_ok && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('sidecar-probe-carried', '', '', ['from' => $carried_from, 'age' => $carried_age]);
            }
            return $carried_ok;
        }
        $status_code = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);
        $reachable = ($status_code >= 200 && $status_code < 300 && strlen($body) === (int) $expect_len);
        $verdict = $reachable ? 'ok' : 'down';
        update_option('wpc_sidecar_probe358', ['v' => $verdict, 't' => time(), 'code' => $status_code,
            'pv' => $plugin_version], false);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('sidecar-probe', '', '', ['v' => $verdict, 'code' => $status_code,
                'len' => strlen($body), 'want' => (int) $expect_len]);
        }
        return $reachable;
    }

    public static function wpc_css_sidecar($buffer)
    {
        try {
            if (!is_string($buffer) || $buffer === ''
                || !apply_filters('wpc_css_sidecar', true)
                || !defined('WPS_IC_CRITICAL') || !defined('WPS_IC_CRITICAL_URL')) {
                return $buffer;
            }
            $min_bytes = (int) apply_filters('wpc_css_sidecar_min_bytes', 8192);
            $max_blocks = (int) apply_filters('wpc_css_sidecar_max', 8);
            if ($min_bytes < 4096 || $max_blocks < 1) {
                return $buffer;
            }
            if (!preg_match_all('~<style\b((?=[^>]*\btype=["\'](wpc-(?:late-|mobile-)?stylesheet)["\'])'
                    . WPC_CSS_TAG_ATTRIBUTES . ')>(.*?)</style>~is',
                    $buffer, $style_matches, PREG_SET_ORDER)) {
                return $buffer;
            }
            $optOutParents = wpc_css_opt_out_parents($buffer);
            $sidecar_dir = rtrim(WPS_IC_CRITICAL, '/') . '/sidecar/';
            if (!@is_dir($sidecar_dir)) {

                $parent_dir = rtrim(WPS_IC_CRITICAL, '/');
                @mkdir($sidecar_dir, 0755, true);
                clearstatcache(true, $sidecar_dir);
                if (!@is_dir($sidecar_dir)) {

                    $parent_perms = @fileperms($parent_dir);
                    if ($parent_perms !== false) {
                        @mkdir($sidecar_dir, $parent_perms & 0777, true);
                        clearstatcache(true, $sidecar_dir);
                    }
                }
                if (!@is_dir($sidecar_dir)) {
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('sidecar-nodir', '', '', [
                            'dir'          => $sidecar_dir,
                            'parent_is'    => @is_dir($parent_dir) ? 1 : 0,
                            'parent_write' => @is_writable($parent_dir) ? 1 : 0,
                            'parent_perms' => @is_dir($parent_dir) ? substr(sprintf('%o', @fileperms($parent_dir)), -4) : '-',
                            'err'          => substr((string) (error_get_last()['message'] ?? ''), 0, 120),
                        ]);
                    }
                    return $buffer;
                }
            }
            $moved_count = 0;
            foreach ($style_matches as $style_match) {
                if (wpc_css_opt_out($style_match[0], $optOutParents)) {
                    continue;
                }
                if ($moved_count >= $max_blocks) {
                    break;
                }
                $css = (string) $style_match[3];
                $css_len = strlen($css);
                if ($css_len < $min_bytes) {
                    continue;
                }

                if (strpos($css, '</') !== false) {
                    continue;
                }
                $style_id = '';
                if (preg_match('/\bid=["\']([^"\']{1,80})["\']/i', $style_match[1], $id_match)) {
                    $style_id = (string) $id_match[1];
                }

                if ($style_id !== '' && stripos($style_id, 'wpc-') === 0) {
                    continue;
                }
                if (class_exists('wps_cdn_rewrite') && wps_cdn_rewrite::local_bg_carriers_active() && wps_cdn_rewrite::$rewriteLogic) {
                    $css = wps_cdn_rewrite::$rewriteLogic->rewriteLocalBackgroundDeclarations($css, rtrim(WPS_IC_CRITICAL_URL, '/') . '/sidecar/sheet.css');
                    $css_len = strlen($css);
                }
                $css_hash = md5($css);
                $sidecar_file = $sidecar_dir . $css_hash . '.css';
                if (!@is_file($sidecar_file) || (int) @filesize($sidecar_file) !== $css_len) {
                    $tmp_file = $sidecar_file . '.tmp.' . wpc_tmp_token();
                    if (wpc_fs_put($tmp_file, $css, LOCK_EX) === false || !@rename($tmp_file, $sidecar_file)) {
                        @unlink($tmp_file);
                        if (function_exists('wpc_cache_first_log')) {
                            wpc_cache_first_log('sidecar-nowrite', '', '', ['bytes' => $css_len,
                                'dir_write' => @is_writable($sidecar_dir) ? 1 : 0,
                                'err' => substr((string) (error_get_last()['message'] ?? ''), 0, 120)]);
                        }
                        continue;
                    }
                }
                clearstatcache(true, $sidecar_file);

                if (!@is_file($sidecar_file) || (int) @filesize($sidecar_file) !== $css_len) {
                    continue;
                }

                $sidecar_url = rtrim(WPS_IC_CRITICAL_URL, '/') . '/sidecar/' . $css_hash . '.css';
                if (!self::wpc_is_sidecar_reachable($sidecar_url, $css_len)) {
                    continue;
                }
                $media = 'all';
                if (preg_match('/\bmedia=["\']([^"\']{1,60})["\']/i', $style_match[1], $media_match)) {
                    $media = $media_match[1];
                }
                $id_attr = $style_id !== '' ? ' id="' . $style_id . '"' : '';
                $hold_attr = preg_match('/\bdata-wpc-hold=["\']([a-z]{1,16})["\']/i', $style_match[1], $hold_match) ? ' data-wpc-hold="' . $hold_match[1] . '"' : '';
                $link_tag = '<link rel="' . $style_match[2] . '"' . $id_attr
                    . ' href="' . esc_url($sidecar_url) . '" media="' . esc_attr($media) . '" data-wpc-sc="1"' . $hold_attr . ' />';
                $style_pos = strpos($buffer, $style_match[0]);
                if ($style_pos === false) {
                    continue;
                }
                $buffer = substr_replace($buffer, $link_tag, $style_pos, strlen($style_match[0]));
                $moved_count++;
            }
            if ($moved_count && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('css-sidecar', '', '', ['n' => $moved_count]);
            }
            return $buffer;
        } catch (\Throwable $e) {
            return $buffer;
        }
    }

    public static function wpc_atf_aspect_width($buffer)
    {
        try {
            if (!is_string($buffer) || $buffer === '' || !apply_filters('wpc_atf_aspect_width', true)) {
                return $buffer;
            }
            if (!preg_match('/<style[^>]*id=["\']wpc-critical-css["\'][^>]*>(.*?)<\/style>/is', $buffer, $critMatch)) {
                return $buffer;
            }
            $crit = (string) $critMatch[1];
            if (stripos($crit, 'aspect-ratio') === false) {
                return $buffer;
            }
            $selectors = [];
            if (preg_match_all('/([^{}]{1,300})\{([^{}]{0,600}?aspect-ratio[^{}]{0,600})\}/i', $crit, $rules, PREG_SET_ORDER)) {
                foreach ($rules as $rule) {
                    $body = (string) $rule[2];
                    if (preg_match('/(?:^|[;{\s])width\s*:/i', $body) || preg_match('/position\s*:\s*(?:absolute|fixed)/i', $body)) {
                        continue;
                    }
                    foreach (explode(',', (string) $rule[1]) as $selector) {
                        $selector = trim($selector);
                        if (!preg_match('/^\.([A-Za-z][\w-]{2,60})$/', $selector, $classMatch)) {
                            continue;
                        }
                        $wrapsMedia = '/class=["\'][^"\']*\\b' . preg_quote($classMatch[1], '/')
                            . '\\b[^"\']*["\'][^>]*>[\\s\\S]{0,2000}?<(?:img|picture|video)\\b/i';
                        if (!preg_match($wrapsMedia, $buffer)) {
                            continue;
                        }
                        $selectors['.' . $classMatch[1]] = 1;
                        if (count($selectors) >= 4) {
                            break 2;
                        }
                    }
                }
            }
            if (!empty($selectors) && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('sizing-drift', '', isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '',
                    ['what' => 'atf-aspect-width', 'sel' => implode(',', array_keys($selectors))]);
            }
            return $buffer;
        } catch (\Throwable $e) {
            return $buffer;
        }
    }

    public static function wpc_css_passthrough_restore($buffer)
    {
      try {
        if (!is_string($buffer)) {
            return $buffer;
        }
        $passthroughOn = get_option('wpc_css_passthrough') === '1'
            && apply_filters('wpc_css_passthrough', true);

        if (!$passthroughOn) {
            return $buffer;
        }

        $parkedLinks = (int) preg_match_all('/<link\b[^>]*(?:rel|type)=["\']wpc-(?:late-|mobile-)?stylesheet["\']/i', $buffer);
        $parkedStyles = (int) preg_match_all('/<style\b[^>]*type=["\']wpc-stylesheet["\']/i', $buffer);
        $buffer = self::wpc_restore_parked_styles($buffer);
        if (preg_match('/<link\b[^>]*(?:rel|type)=["\']wpc-(?:late-|mobile-)?stylesheet["\']/i', $buffer)) {
        $buffer = preg_replace_callback('~<link\b' . WPC_CSS_TAG_ATTRIBUTES . '>~i', function ($lm) {
            if (wpc_css_opt_out($lm[0])) {
                return $lm[0];
            }
            return str_replace(
                ['rel="wpc-late-stylesheet"', "rel='wpc-late-stylesheet'",
                 'rel="wpc-stylesheet"', "rel='wpc-stylesheet'",
                 'rel="wpc-mobile-stylesheet"', "rel='wpc-mobile-stylesheet'",
                 'type="wpc-stylesheet"', "type='wpc-stylesheet'",
                 'type="wpc-mobile-stylesheet"', "type='wpc-mobile-stylesheet'"],
                ['rel="stylesheet"', "rel='stylesheet'",
                 'rel="stylesheet"', "rel='stylesheet'",
                 'rel="stylesheet"', "rel='stylesheet'",
                 'type="text/css"', "type='text/css'",
                 'type="text/css"', "type='text/css'"],
                $lm[0]
            );
        }, $buffer);
        $buffer = self::wpc_restore_parked_styles($buffer);
        }

        if (($parkedLinks + $parkedStyles) > 0 && function_exists('wpc_belt_receipt')) {
            wpc_belt_receipt('css-passthrough', ['links' => $parkedLinks, 'styles' => $parkedStyles], true);
        }
        return $buffer;
      } catch (\Throwable $e) { return $buffer; }
    }

    public static function wpc_restore_parked_styles($buffer)
    {
        if (!is_string($buffer) || stripos($buffer, 'wpc-stylesheet') === false) {
            return $buffer;
        }
        $optOutParents = wpc_css_opt_out_parents($buffer);
        $out = preg_replace_callback('~<style\b' . WPC_CSS_TAG_ATTRIBUTES . '>~i', function ($sm) use ($optOutParents) {
            if (wpc_css_opt_out($sm[0], $optOutParents)) {
                return $sm[0];
            }
            return str_replace(
                ['type="wpc-stylesheet"', "type='wpc-stylesheet'"],
                ['type="text/css"', "type='text/css'"],
                $sm[0]
            );
        }, $buffer);
        return is_string($out) ? $out : $buffer;
    }

    public static function wpc_personal_cookie_names()
    {
        return self::wpc_load_url_key() ? wps_ic_url_key::personalCookieNames() : [];
    }

    public static function wpc_matched_personal_cookie()
    {
        return self::wpc_load_url_key() ? wps_ic_url_key::personalCookieMatch() : '';
    }

    private static function wpc_load_url_key()
    {
        if (!class_exists('wps_ic_url_key') && is_readable(dirname(__DIR__, 2) . '/traits/url_key.php')) {
            include_once dirname(__DIR__, 2) . '/traits/url_key.php';
        }
        return class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'personalCookieMatch');
    }

    private static function wpc_name_early_refusal($reason)
    {
        if (function_exists('wpc_miss_note')) {
            wpc_miss_note($reason === 'query' ? 'query' : 'nostore-' . $reason);
            wpc_miss_send();
        }
        if (!empty($GLOBALS['wpc_cc_guarded']) && !headers_sent() && function_exists('wpc_send_header')) {
            wpc_send_header('X-WPC-CC: no-store-' . $reason);
        }
    }

    private static function wpc_name_store_refusal($reason, $detail = '')
    {
        if (function_exists('wpc_store_refusal_name')) {
            wpc_store_refusal_name($reason, $detail);
        }
    }

    private static function wpc_log_store_verdict(array $verdict, $urlKey)
    {
        if (wpc_warm_request() || !function_exists('wpc_cache_first_log')
            || !function_exists('get_transient') || (string) $urlKey === '') {
            return;
        }
        $sampleKey = 'wpc_store_verdict_seen_' . md5((string) $urlKey . '|' . (string) $verdict['reason']);
        if (get_transient($sampleKey)) {
            return;
        }
        set_transient($sampleKey, 1, 120);
        wpc_cache_first_log('store-verdict', (string) $urlKey, '', [
            'local' => !empty($verdict['local']) ? 1 : 0,
            'edge' => !empty($verdict['edge']) ? 1 : 0,
            'reason' => (string) $verdict['reason'],
        ] + (in_array($verdict['reason'], ['forced-dncp', 'donotcachepage'], true) && function_exists('wpc_dncp_fields') ? wpc_dncp_fields(false, $verdict['reason'] === 'forced-dncp') : []));
    }

    private function storedCopyBytes()
    {
        if (!function_exists('wpc_cache_p1_on') || !wpc_cache_p1_on()) {
            return 0;
        }
        $device = $this->is_mobile() ? 'mobile_' : '';
        $record = wpc_copy_links_read($this->cachePath . $device . wpc_copy_family_on_disk($this->cachePath, $device) . 'links.txt');
        foreach ($record === null ? [] : $record['tokens'] as $token) {
            if (preg_match('/^b:(\d+)$/', $token, $size)) {
                return (int) $size[1];
            }
        }
        return 0;
    }

    public function saveCache($buffer, $prefix = '')
    {
        $ages = null;
        $private = false;
        $html = $this->storeRender($buffer, $prefix, $ages, $private);
        return wpc_finish_dated_render($html, $ages, $private);
    }

    private function shedCopyAllowed()
    {
        $code = function_exists('http_response_code') ? http_response_code() : false;
        return !wpc_warm_request()
            && (string) $this->urlKey !== ''
            && $this->userFolder === ''
            && defined('WPS_IC_CACHE')
            && $this->cachePath === WPS_IC_CACHE . $this->urlKey . '/'
            && ($code === false || (int) $code === 200)
            && (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] === 'GET');
    }

    private function renderStoreVerdict($buffer, $prefix, $admission = '')
    {
        $verdict = function_exists('wpc_store_verdict') ? wpc_store_verdict($buffer, [
            'url_key' => (string) $this->urlKey,
            'cache_logged_in' => $this->cacheLoggedIn(),
            'user_keyed' => $this->userFolder !== '',
            'old_bytes' => $admission === '' ? $this->storedCopyBytes() : 0,
            'ignore_server_control' => !empty($this->options['cache']['ignore-server-control'])
                && $this->options['cache']['ignore-server-control'] != '0',
            'admission' => $admission, 'request_url' => $this->requestAddress,
            'page_identity' => $this->pageIdentity, 'variant' => (string) $prefix,
        ]) : ['local' => false, 'edge' => false, 'reason' => 'no-verdict'];
        if (isset($verdict['warm'])) {
            wpc_warm_shed_enqueue($verdict['warm']);
        }
        return $verdict;
    }

    private function storeRender($buffer, $prefix, &$wpc_dated_ages, &$wpc_dated_private)
    {
        if (!method_exists('wps_ic_url_key', 'requestCacheHost') || !wps_ic_url_key::requestCacheHost()) {
            wpc_send_header('Cache-Control: private, no-store, max-age=0', true);
            self::wpc_name_early_refusal('foreign-host');
            return $buffer;
        }

        if (function_exists('wpc_lever_test_active') && wpc_lever_test_active()) {
            if (function_exists('wpc_lever_test_headers')) {
                wpc_lever_test_headers();
            }
            self::wpc_name_early_refusal('lever-test');
            return function_exists('wpc_requote_crit_urls') ? wpc_requote_crit_urls($buffer) : $buffer;
        }
        if ($this->refuseExcludedStore()) {
            return $buffer;
        }
        if (function_exists('wpc_page_cache_blocked') && wpc_page_cache_blocked()) {
            self::wpc_name_store_refusal('nostore-page-cache-blocked');
            return $buffer;
        }
        $wpc_pressure_buffer = ($GLOBALS['wpc_rewrite_was_shed'] ?? false) === 'pressure' ? $buffer : null;
        if (function_exists('wpc_requote_crit_urls')) {
            $buffer = wpc_requote_crit_urls($buffer);
        }
        if (!empty($GLOBALS['wpc_trial_render_private'])) {
            wpc_policy_trial_headers();
            self::wpc_name_early_refusal('cohort-trial');
            return $buffer;
        }

        $wpc_query_string = isset($_SERVER['QUERY_STRING']) ? (string) $_SERVER['QUERY_STRING'] : '';
        if ($wpc_query_string !== '') {
            if (class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'queryIsCacheable')) {
                if (!wps_ic_url_key::queryIsCacheable($wpc_query_string, 'write')) {
                    self::wpc_name_early_refusal('query');
                    return $buffer;
                }
            } else {
                parse_str($wpc_query_string, $wpc_query_params);
                foreach (array_keys((array) $wpc_query_params) as $wpc_query_key) {
                    $wpc_query_key = strtolower((string) $wpc_query_key);
                    if (strpos($wpc_query_key, 'utm_') !== 0
                        && !in_array($wpc_query_key, ['fbclid', 'gclid', 'gclsrc', 'dclid', 'msclkid', 'mc_cid', 'mc_eid', 'ref', '_ga', 'igshid', 'ttclid'], true)) {
                        self::wpc_name_early_refusal('query');
                        return $buffer;
                    }
                }
            }
        }

        $isWarmRender = wpc_warm_request() && function_exists('wpc_cache_first_log');
        $wpc_wgate = function ($g, $x = []) use ($isWarmRender, $prefix) {

            if (function_exists('wpc_debug_detail_request') && wpc_debug_detail_request() && !headers_sent()) {
                if (function_exists('wpc_send_header')) {
                    wpc_send_header('X-WPC-Cache-Save: skip-' . $g, false);
                } else {
                    header('X-WPC-Cache-Save: skip-' . $g, false);
                }
            }
            if ($isWarmRender) {
                wpc_cache_first_log('warm-drop-' . $g, (string) $this->urlKey, '', array_merge(['variant' => (string) $prefix], $x));
                if (function_exists('wpc_p2_note_refused')) {
                    wpc_p2_note_refused((string) $this->urlKey, (string) $prefix, $g);
                }
            }
        };
        if ($isWarmRender) {
            wpc_cache_first_log('warm-rx', (string) $this->urlKey, '', ['variant' => (string) $prefix]);

            if (function_exists('set_transient') && (string) $this->urlKey !== '') {
                set_transient('wpc_warm_rx_seen_' . md5((string) $this->urlKey), function_exists('wpc_warm_now') ? wpc_warm_now() : time(), HOUR_IN_SECONDS);
            }
        }

        if (!empty($_GET['disable_cache'])) {
            $wpc_wgate('disable-param');
            self::wpc_name_early_refusal('disable-param');
            return $buffer;
        }

        try {
            $wpc_announce_key = 'wpc_land_announced55_' . md5((string) $this->urlKey);
            $wpc_announced_uuid = function_exists('get_transient') ? (string) get_transient($wpc_announce_key) : '';
            if ($wpc_announced_uuid !== '' && defined('WPS_IC_CRITICAL') && !get_transient('wpc_land_repoll55_' . md5((string) $this->urlKey))) {
                $wpc_landed_uuid = preg_replace('/[^A-Za-z0-9-]/', '', (string) @file_get_contents(rtrim(WPS_IC_CRITICAL, '/') . '/' . $this->urlKey . '/land_uuid.txt'));

                if ($wpc_landed_uuid === $wpc_announced_uuid
                    || (function_exists('wpc_gen_dispatched_before') && wpc_gen_dispatched_before((string) $this->urlKey, $wpc_announced_uuid, $wpc_landed_uuid))) {
                    delete_transient($wpc_announce_key);
                } elseif (function_exists('wp_next_scheduled') && !wp_next_scheduled('wpc_land_repoll55', [(string) $this->urlKey, $wpc_announced_uuid])) {
                    set_transient('wpc_land_repoll55_' . md5((string) $this->urlKey), 1, 300);
                    if (function_exists('wpc_pl_sched')) {
                        wpc_pl_sched(time() + 5, 'wpc_land_repoll55', [(string) $this->urlKey, $wpc_announced_uuid]);
                    } else {
                        wp_schedule_single_event(time() + 5, 'wpc_land_repoll55', [(string) $this->urlKey, $wpc_announced_uuid]);
                    }
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('land-repoll55', (string) $this->urlKey, '', ['announced' => substr($wpc_announced_uuid, 0, 8), 'landed' => substr($wpc_landed_uuid, 0, 8)]);
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        if (!is_string($buffer)) {
            return $buffer;
        }

        if (function_exists('wpc_copy_admissible')) {
            $wpc_admission_refusal = wpc_copy_admissible($buffer, (string) $this->urlKey, (string) $prefix);
            if ($wpc_admission_refusal !== '') {
                $wpc_shed_copy = in_array($wpc_admission_refusal, ['shed-breaker', 'shed-pressure', 'shed-budget'], true);
                if (($wpc_pressure_buffer !== null || $wpc_shed_copy) && ($wpc_publish = wpc_page_copy_guard())) {
                    $wpc_shed_verdict = $this->renderStoreVerdict($wpc_pressure_buffer ?? $buffer, $prefix, strpos($wpc_admission_refusal, 'shed-') === 0 ? '' : $wpc_admission_refusal);
                    if ($wpc_shed_copy && (string) ($wpc_shed_verdict['reason'] ?? '') === 'rewrite-shed' && $this->shedCopyAllowed()) {
                        wpc_shed_copy_store($this->cachePath, strpos((string) $prefix, 'mobile') !== false ? 'mobile_' : '', $wpc_pressure_buffer ?? $buffer);
                    }
                    fclose($wpc_publish);
                }
                if (!headers_sent()) {
                    wpc_send_header('Cache-Control: ' . (strpos($wpc_admission_refusal, 'shed-') === 0 ? 'no-store, max-age=0' : 'private, no-store, max-age=0'), true);
                }
                $wpc_refusal_name = strpos($wpc_admission_refusal, 'shed-') === 0 ? $wpc_admission_refusal : 'admission-' . $wpc_admission_refusal;
                self::wpc_name_early_refusal($wpc_refusal_name);
                $wpc_wgate($wpc_refusal_name);
                return $wpc_pressure_buffer ?? $buffer;
            }
        }

        if (function_exists('wpc_lane_detect_split')) {
            wpc_lane_detect_split($buffer);
        }

        $buffer = self::wpc_css_passthrough_restore($buffer);
        $buffer = self::wpc_atf_aspect_width($buffer);

        $wpc_crit_families = [];
        if (is_string($buffer) && preg_match('/<style[^>]*id=["\']wpc-critical-css["\'][^>]*>(.*?)<\/style>/s', $buffer, $wpc_crit_style_match)
            && preg_match_all('/font-family\s*:\s*["\']?([^;,"\'}<]+)/i', $wpc_crit_style_match[1], $wpc_crit_family_matches)) {
            foreach ($wpc_crit_family_matches[1] as $wpc_crit_family) {
                $wpc_crit_family = strtolower(trim($wpc_crit_family));
                if ($wpc_crit_family !== '' && strlen($wpc_crit_family) <= 40 && strpos($wpc_crit_family, 'var(') === false
                    && strpos($wpc_crit_family, '--') === false && stripos($wpc_crit_family, 'fallback') === false) {
                    $wpc_crit_families[$wpc_crit_family] = 1;
                }
            }
        }
        $wpc_has_live_faces = is_string($buffer) && strpos($buffer, 'wpc-live-faces') !== false;
        $wpc_live_face_families = [];
        if ($wpc_has_live_faces && preg_match_all('/<style\b[^>]*wpc-live-faces[^>]*>(.*?)<\/style>/is', $buffer, $wpc_live_face_blocks)) {
            foreach ($wpc_live_face_blocks[1] as $wpc_live_face_css) {
                if (preg_match_all('/font-family\s*:\s*[\'"]?([^;\'"}]+)/i', $wpc_live_face_css, $wpc_live_family_matches)) {
                    foreach ($wpc_live_family_matches[1] as $wpc_live_family) {
                        $wpc_live_face_families[strtolower(trim($wpc_live_family))] = 1;
                    }
                }
            }
        }
        if (is_string($buffer)
            && strpos($buffer, 'id="wpc-critical-css"') !== false
            && apply_filters('wpc_late_faces', true)
            && ($wpc_has_live_faces
                || (($wpc_subsets_seen_at = (int) get_option('wpc_subsets_seen', 0)) && (time() - $wpc_subsets_seen_at) < 7 * DAY_IN_SECONDS))) {
            $wpc_late_face_links = '';
            $wpc_split_count = 0;

            $wpc_pinned_families = [];

            if (preg_match_all('/@font-face\s*\{[^{}]*font-family\s*:\s*[\'"]?([^;\'"}]+?) Fallback[\'"]?\s*[;}]/i', $buffer, $wpc_fallback_face_matches)) {
                foreach ($wpc_fallback_face_matches[1] as $wpc_fallback_family) {
                    $wpc_pinned_families[strtolower(trim($wpc_fallback_family))] = 1;
                }
            }
            if (preg_match_all('/font-family\s*:\s*[\'"]?([^;\'"}]+)[\'"]?\s*;[^}]{0,400}data:font\/woff2/i', $buffer, $wpc_subset_family_matches)) {
                foreach ($wpc_subset_family_matches[1] as $wpc_subset_family) {
                    $wpc_pinned_families[strtolower(trim($wpc_subset_family))] = 1;
                }
            }
            $fontDelivery = class_exists('wps_cdn_rewrite') ? wps_cdn_rewrite::font_delivery_policy() : null;
            $fontCopySuffix = !empty($fontDelivery['zoneHosts']) ? '-' . substr(md5(serialize($fontDelivery)), 0, 8) : '';
            $buffer = preg_replace_callback(
                '/<link\b(?=[^>]*rel=["\'](?:wpc-(?:mobile-|late-)?)?stylesheet["\'])' . WPC_CSS_TAG_ATTRIBUTES . '>/i',
                function ($lm) use (&$wpc_late_face_links, &$wpc_split_count, $wpc_pinned_families, $wpc_has_live_faces, $wpc_live_face_families, $wpc_crit_families, $fontDelivery, $fontCopySuffix) {
                    if ($wpc_split_count >= 8 || wpc_css_opt_out($lm[0]) || !preg_match('/href=["\']([^"\']+)["\']/', $lm[0], $hm)) {
                        return $lm[0];
                    }
                    if (stripos($lm[0], 'wpc-used-css') !== false) {
                        return $lm[0];
                    }
                    $href = html_entity_decode($hm[1], ENT_QUOTES);
                    $cp = strrpos($href, 'wp-content/');
                    if ($cp === false || !preg_match('/\.css(\?|$)/', $href)) {
                        return $lm[0];
                    }
                    $rel = (string) preg_replace('/[?#].*$/', '', substr($href, $cp));
                    if (strpos($rel, '..') !== false || substr($rel, -12) === '.nofaces.css') {
                        return $lm[0];
                    }

                    if (strpos($rel, '/et-cache/') !== false) {
                        return $lm[0];
                    }
                    $path = trailingslashit(ABSPATH) . $rel;
                    if (wpc_install_file_real($path) === '' || !@is_readable($path)) {
                        return $lm[0];
                    }
                    $mt = (int) @filemtime($path);
                    $sib = substr($path, 0, -4) . $fontCopySuffix . '.nofaces.css';
                    $fsib = substr($path, 0, -4) . $fontCopySuffix . '.faces.css';
                    $wpc_remote_ranges = get_option('wpc_font_remote_ranges', []);
                    if (!is_array($wpc_remote_ranges)) { $wpc_remote_ranges = []; }
                    if (!empty($wpc_remote_ranges)) { ksort($wpc_remote_ranges); }
                    $wpc_pin_hash = substr(md5(
                        implode(',', array_keys($wpc_pinned_families))
                        . (empty($wpc_remote_ranges) ? '' : '|rr2:' . md5(serialize($wpc_remote_ranges)))
                    ), 0, 8);
                    if (!@is_readable($sib) || (int) @filemtime($sib) < $mt
                        || ($fontCopySuffix !== '' && (!@is_readable($fsib) || (int) @filemtime($fsib) < $mt))
                        || strpos((string) @file_get_contents($sib, false, null, 0, 24), $wpc_pin_hash) === false) {

                        if (!$wpc_has_live_faces
                            && !((function_exists('wp_doing_ajax') && wp_doing_ajax())
                            || (defined('DOING_CRON') && DOING_CRON)
                            || wpc_warm_request())) {
                            return $lm[0];
                        }
                        $css = (string) @file_get_contents($path);
                        if ($css === '' || stripos($css, '@font-face') === false || stripos($css, 'url(') === false) {
                            return $lm[0];
                        }
                        if ($fontCopySuffix !== '') {
                            $css = wps_cdn_rewrite::rewrite_fontface_css($css, wps_cdn_rewrite::font_source_sheet($href, $path), $fontDelivery);
                        }
                        $faces = '';
                        $stripped = preg_replace_callback('/@font-face\s*\{[^{}]*\}/is', function ($fm) use (&$faces, $wpc_pinned_families) {
                            if (stripos($fm[0], 'url(') !== false && stripos($fm[0], 'data:') === false) {
                                if (preg_match('/font-family\s*:\s*[\'"]?([^;\'"}]+)/i', $fm[0], $wpc_face_family_match)
                                    && empty($wpc_pinned_families[strtolower(trim($wpc_face_family_match[1]))])) {
                                    return $fm[0];
                                }
                                $faces .= $fm[0];
                                return '';
                            }
                            return $fm[0];
                        }, $css);
                        if (!is_string($stripped) || $faces === '') {
                            return $lm[0];
                        }
                        if (class_exists('wps_ic_combine_css')) {
                            try {
                                $wpc_minified = (new wps_ic_combine_css())->minifyCSS($stripped);
                                if (is_string($wpc_minified) && $wpc_minified !== '') {
                                    $stripped = $wpc_minified;
                                }
                            } catch (\Throwable $e) {
                            }
                        }
                        $wpc_sib_put = wpc_fs_put($sib, '/*pf:' . $wpc_pin_hash . '*/' . $stripped, LOCK_EX);
                        if ($wpc_sib_put === false && (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('off_write_proof') !== 1)) {
                            if (function_exists('wpc_render_belt_note')) {
                                wpc_render_belt_note('write-unproven', ['lane' => 'nofaces', 'n' => 1]);
                            }
                            return $lm[0];
                        }
                        if (wpc_fs_put($fsib, $faces, LOCK_EX) === false && $fontCopySuffix !== '') {
                            return $lm[0];
                        }
                        @touch($sib, $mt);
                        @touch($fsib, $mt);
                    }
                    if ((!function_exists('wpc_policy_cohort') || wpc_policy_cohort('off_write_proof') !== 1)
                        && !wpc_fs_file_nonempty($sib)) {
                        if (function_exists('wpc_render_belt_note')) {
                            wpc_render_belt_note('write-unproven', ['lane' => 'nofaces', 'n' => 1]);
                        }
                        return $lm[0];
                    }
                    if (!@is_readable($fsib) || (int) @filesize($fsib) < 1) {
                        return $lm[0];
                    }
                    $wpc_face_families = [];
                    if (preg_match_all('/font-family\s*:\s*["\']?([^;"\'}]+)/i', (string) @file_get_contents($fsib, false, null, 0, 65536), $wpc_face_family_matches)) {
                        foreach ($wpc_face_family_matches[1] as $wpc_face_family) {
                            $wpc_face_families[strtolower(trim($wpc_face_family))] = 1;
                        }
                    }

                    if (array_intersect_key($wpc_crit_families, $wpc_face_families) !== []) {
                        return $lm[0];
                    }
                    if (function_exists('wpc_split_sibling_note')) {
                        wpc_split_sibling_note(substr($rel, 11, -4) . $fontCopySuffix . '.nofaces.css', $sib);
                    }
                    $wpc_split_count++;
                    $base = substr($href, 0, $cp);
                    $stem = $base . substr($rel, 0, -4) . $fontCopySuffix;
                    $newHref = $stem . '.nofaces.css?nf=' . $mt;
                    $faceHref = $stem . '.faces.css?nf=' . $mt;

                    $wpc_skip_face_link = $wpc_has_live_faces && !empty($wpc_live_face_families) && $wpc_face_families !== []
                        && array_diff_key($wpc_face_families, $wpc_live_face_families) === [];
                    if (!$wpc_skip_face_link) {
                        $wpc_late_face_links .= '<link rel="stylesheet" data-wpc-lf-href="' . esc_url($faceHref) . '" media="not all" data-wpc-lf="1"'
                            . ($wpc_face_families !== [] ? ' data-wpc-lf-fam="' . esc_attr(implode(',', array_keys($wpc_face_families))) . '"' : '') . ' />';
                    }
                    return str_replace($hm[1], esc_url($newHref), $lm[0]);
                },
                $buffer
            );
            if ($wpc_late_face_links !== '') {
                $buffer = str_ireplace('</head>', $wpc_late_face_links . '</head>', $buffer);
                if (strpos($buffer, 'id="wpc-delay-v3-loader"') !== false) {
                    $buffer = wps_ic_js_delay_v3::wpc_font_loader_tag($buffer);
                }
            }
        }

        if (self::wpc_css_total_live() || (class_exists('wps_cdn_rewrite') && wps_cdn_rewrite::wpc_csp_engine_stands_down($buffer))) {
            $buffer = self::wpc_make_managed_css_live($buffer);
        }

        $wpc_publish = wpc_page_copy_guard();
        if (!$wpc_publish) {
            wpc_page_copy_no_store();
            self::wpc_name_store_refusal('nostore-save-generation');
            return $wpc_pressure_buffer ?? $buffer;
        }
        $wpc_verdict = $this->renderStoreVerdict($wpc_pressure_buffer ?? $buffer, $prefix);
        $wpc_reason = (string) $wpc_verdict['reason'];

        self::wpc_log_store_verdict($wpc_verdict, (string) $this->urlKey);
        $wpc_preload_until = wpc_copy_preload_until($buffer);
        if ($wpc_preload_until !== 0 && !headers_sent()) {
            wpc_drop_cache_control_overrides();
            wpc_remove_header('Expires');
            if (empty($GLOBALS['wpc_cc_guarded'])) {
                wpc_send_header('Cache-Control: ' . WPC_CC_NO_STORE);
            }
        }

        $wpc_cohort_stamp = function_exists('wpc_cohort_stamp_now') ? wpc_cohort_stamp_now() : '';
        $wpc_policy_version = function_exists('wpc_copy_policy_version') ? wpc_copy_policy_version() : 0;
        if (empty($GLOBALS['wpc_cc_guarded'])) {
            if ($wpc_reason !== 'personal-cookie' && !headers_sent() && !is_admin()
                && !(function_exists('is_user_logged_in') && is_user_logged_in())) {
                if ($wpc_pressure_buffer !== null) {
                    wpc_send_header('Cache-Control: ' . WPC_CC_NO_STORE);
                }
                wpc_send_header('X-WPC-CC: unguarded-' . (isset($GLOBALS['wpc_cc_skip']) ? (string) $GLOBALS['wpc_cc_skip'] : 'never-ran'));
                if (function_exists('wpc_miss_note')) {
                    wpc_miss_note('nostore-unguarded-' . (isset($GLOBALS['wpc_cc_skip']) ? (string) $GLOBALS['wpc_cc_skip'] : 'never-ran'));
                    wpc_miss_send();
                }
            }
        } elseif (headers_sent($wpc_headers_sent_file, $wpc_headers_sent_line)) {
            if (function_exists('wpc_cache_first_log') && !get_transient('wpc_cc_hs_log')) {
                set_transient('wpc_cc_hs_log', 1, 60);
                wpc_cache_first_log('cc-headers-sent', (string) $this->urlKey, '', ['variant' => (string) $prefix,
                    'at' => basename((string) $wpc_headers_sent_file) . ':' . (int) $wpc_headers_sent_line]);
            }
            unset($GLOBALS['wpc_cc_guarded']);
        } elseif (empty($wpc_verdict['local'])) {
            wpc_send_header('Cache-Control: ' . WPC_CC_NO_STORE);
            wpc_send_header('X-WPC-CC: no-store-' . $wpc_reason);
            if (function_exists('wpc_miss_note')) {
                wpc_miss_note($wpc_reason === 'personal-cookie' ? 'cookie' : ($wpc_reason === 'query' ? 'query' : 'nostore-' . $wpc_reason));
                wpc_miss_send();
            }
            unset($GLOBALS['wpc_cc_guarded']);
        } elseif (empty($wpc_verdict['edge'])) {

            wpc_send_header('Cache-Control: ' . WPC_CC_LOCAL_ONLY);
            $wpc_dated_private = true;
            wpc_send_header('X-WPC-CC: local-only-' . $wpc_reason);
            if (function_exists('wpc_miss_note')) {
                wpc_miss_note('cold');
                wpc_miss_send();
            }
            unset($GLOBALS['wpc_cc_guarded']);
        } elseif (function_exists('wpc_update_window_active') && wpc_update_window_active()) {

            wpc_send_header('Cache-Control: ' . WPC_CC_LOCAL_ONLY);
            $wpc_dated_private = true;
            wpc_send_header('Expires: ' . gmdate('D, d M Y H:i:s') . ' GMT');
            wpc_send_header('X-WPC-CC: private-update-window');
            if (function_exists('wpc_miss_note')) {
                wpc_miss_note('nostore-update-window');
                wpc_miss_send();
            }
            unset($GLOBALS['wpc_cc_guarded']);
        } else {

            self::wpc_log_session_headers_stripped('render', (bool) apply_filters('wpc_strip_setcookie_on_public', true));
            if (function_exists('header_remove') && apply_filters('wpc_strip_setcookie_on_public', true)) {
                @header_remove('Set-Cookie');
            }
            $wpc_html_max_age_s = max(0, (int) apply_filters('wpc_html_max_age', 300));
            $wpc_edge_smaxage_s  = function_exists('wpc_edge_smaxage') ? wpc_edge_smaxage() : 0;

            if (function_exists('header_remove')) {
                @header_remove('Pragma');
            }
            if ($wpc_preload_until === 0) {
                $now = time();
                $wpc_cc = wpc_cc_freshness($wpc_html_max_age_s, $wpc_edge_smaxage_s, function_exists('wpc_edge_swr') ? wpc_edge_swr() : 0);
                wpc_send_header('Expires: ' . gmdate('D, d M Y H:i:s', $now + $wpc_html_max_age_s) . ' GMT');
                wpc_send_header('Cache-Control: ' . $wpc_cc);
            } else {
                $wpc_dated_ages = [$wpc_html_max_age_s, $wpc_edge_smaxage_s];
            }

            wpc_send_header('Server-Timing: wpc-mint;desc=' . time(), false);
            if (function_exists('wpc_miss_note')) {
                wpc_miss_note('cold');
                wpc_miss_send();
            }
            if (function_exists('wpc_cohort_timing_send') && function_exists('wpc_cohort_stamp_with_version')) {
                wpc_cohort_timing_send(wpc_cohort_stamp_with_version($wpc_cohort_stamp, $wpc_policy_version));
            } elseif ($wpc_cohort_stamp !== '') {
                wpc_send_header('Server-Timing: wpc-coh;desc=' . $wpc_cohort_stamp, false);
            }
            if ($wpc_preload_until === 0 && function_exists('wpc_link_headers_send') && function_exists('wpc_copy_link_header_stored') && wpc_copy_link_header_stored($buffer)) {
                wpc_link_headers_send($buffer);
            }
            if (function_exists('wpc_views_24h_bump')) { wpc_views_24h_bump((string) $this->urlKey); }

            if (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_natural_assets_reason')) {
                wpc_send_header('Server-Timing: wpc-nat;desc=' . wps_rewriteLogic::wpc_natural_assets_reason(), false);
            }
            unset($GLOBALS['wpc_cc_guarded']);
        }

        if (empty($wpc_verdict['local'])) {

            $wpc_gate_names = ['personal-cookie' => 'personal-cookie-62'];
            foreach (['empty-buffer', 'combine-param', 'cdn-suppressed', 'crit-missing-parked-sheets', 'collecting', 'exception', 'no-verdict'] as $wpc_unarmed_reason) {
                $wpc_gate_names[$wpc_unarmed_reason] = 'unarmed';
            }
            $wpc_wgate(isset($wpc_gate_names[$wpc_reason]) ? $wpc_gate_names[$wpc_reason] : $wpc_reason);
            if ($wpc_reason === 'donotcachepage') {
                global $post;
                if (!empty($post->ID)) {
                    $preload_warmup = new wps_ic_preload_warmup();
                    $preload_warmup->addError($post->ID, 'DONOTCACHEPAGE');
                }
            }
            self::wpc_name_store_refusal($wpc_reason === 'personal-cookie' ? 'cookie' : ($wpc_reason === 'query' ? 'query' : 'nostore-' . $wpc_reason));
            return $wpc_pressure_buffer ?? $buffer;
        }
        if ($wpc_reason === 'forced-dncp') {
            wpc_drop_cache_control_overrides(true);
            wpc_send_header('Cache-Control: ' . WPC_CC_LOCAL_ONLY);
            wpc_remove_header('Cache-Tag');
            wpc_remove_header('Pragma');
            wpc_send_header('X-WPC-CC: forced-dncp');
            wpc_send_header('X-LiteSpeed-Cache-Control: no-cache');
            if (empty($wpc_verdict['edge'])) {
                wpc_send_header('Expires: ' . gmdate('D, d M Y H:i:s') . ' GMT');
            }
        }
        $wpc_copy_family = function_exists('wpc_copy_family') ? wpc_copy_family($wpc_verdict) : '';

        $purge_rules = get_option('wps_ic_purge_rules');
        if (!isset($purge_rules['post-publish'])) {
            $options = new wps_ic_options();
            $purge_rules = $options->get_preset('purge_rules');
        }
        $type_lists = [];
        if (!empty($purge_rules['type-lists'])) {
            $type_lists = array_filter((array) $purge_rules['type-lists'], 'is_array');
        }

        if (is_archive() || is_category() || is_tag() || is_author() || is_date() || is_post_type_archive() || is_tax()) {
            if (!isset($type_lists['archive-pages'])) {
                $type_lists['archive-pages'] = [];
            }
            if (!in_array($this->urlKey, $type_lists['archive-pages'])) {
                $type_lists['archive-pages'][] = $this->urlKey;
            }
        }

        if ($this->hasRecentPostsWidget($buffer)) {
            if (!isset($type_lists['recent-posts-widget'])) {
                $type_lists['recent-posts-widget'] = [];
            }
            if (!in_array($this->urlKey, $type_lists['recent-posts-widget'])) {
                $type_lists['recent-posts-widget'][] = $this->urlKey;
            }
        }

        $wpc_req_webp = (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'image/webp') !== false)
            && apply_filters('wpc_webp_cache_variant', false);
        $prefix = $this->is_mobile() ? ($wpc_req_webp ? 'mobile-webp' : 'mobile') : ($wpc_req_webp ? 'webp' : '');

        if (!empty($prefix)) {
            $prefix = $prefix . '_';
        }

        if (!is_dir($this->cachePath) && !@mkdir(rtrim($this->cachePath, '/'), 0777, true) && !is_dir($this->cachePath)) {
            self::wpc_name_store_refusal('nostore-mkdir-failed');
            return $buffer;
        }
        if (class_exists('wps_ic_cache_integrations', false)) {
            wps_ic_cache_integrations::variantIndexForget();
        }

        $wpc_map_file = $this->cachePath . 'url.txt';
        if (class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'sanitizeSameHostUrl')) {
            $wpc_map_url = wps_ic_url_key::sanitizeSameHostUrl(wps_ic_url_key::requestHostPath());
            if ($wpc_map_url !== '' && (!@file_exists($wpc_map_file) || trim((string) @file_get_contents($wpc_map_file)) !== $wpc_map_url)) {
                $wpc_map_tmp = $wpc_map_file . '.' . uniqid('tmp', true);
                if (wpc_fs_put($wpc_map_tmp, $wpc_map_url) === false || !@rename($wpc_map_tmp, $wpc_map_file)) {
                    @unlink($wpc_map_tmp);
                }
            }
        }

        if ($this->urlKey && function_exists('wpc_tpl_key_refresh') && class_exists('wps_ic_url_key') && defined('WPS_IC_CRITICAL')
            && is_dir(rtrim(WPS_IC_CRITICAL, '/') . '/' . $this->urlKey . '/')) {
            wpc_tpl_key_refresh($this->urlKey, $this->userFolder === '' && $this->cachePath === WPS_IC_CACHE . $this->urlKey . '/');
        }

        if (!empty($this->options['cache']['headers']) && $this->options['cache']['headers'] == '1') {
            wpc_fs_put($this->cachePath . 'headers.json', json_encode(self::storedHeaderSet(wpc_header_lines())));
        }

        $buffer = self::wpc_css_sidecar($buffer);

        if (function_exists('gzencode')) {
            $this->saveGzCache($buffer, $prefix, $wpc_copy_family, $wpc_reason, $wpc_cohort_stamp, null, $wpc_policy_version);
        } else {
            self::wpc_name_store_refusal('nostore-no-gzip');
        }

        do_action('wpc_cache_buffer_ready', $buffer, $url ?? '', $prefix);

        $purge_rules['type-lists'] = $type_lists;
        update_option('wps_ic_purge_rules', $purge_rules, false);

        return $buffer;
    }

    public static function storedHeaderSet(array $lines)
    {
        $headers = [];
        $ours = isset($GLOBALS['wpc_link_header_sent']) && is_array($GLOBALS['wpc_link_header_sent']) ? $GLOBALS['wpc_link_header_sent'] : [];
        foreach ($lines as $line) {
            $parts = explode(':', (string) $line, 2);
            if (count($parts) == 2 && strcasecmp(trim($parts[0]), 'Link') === 0 && in_array(trim($parts[1]), $ours, true)) {
                continue;
            }
            if (count($parts) == 2 && strcasecmp(trim($parts[0]), 'Server-Timing') === 0 && stripos(ltrim($parts[1]), 'wpc-cache') === 0) {
                continue;
            }
            if (count($parts) == 2 && strcasecmp(trim($parts[0]), 'X-WPC-Plan') === 0) {
                continue;
            }
            if (count($parts) == 2 && strcasecmp(trim($parts[0]), 'X-WPC-CC') !== 0 && strcasecmp(trim($parts[0]), 'X-WPC-Cache') !== 0 && strcasecmp(trim($parts[0]), 'Set-Cookie') !== 0) {
                $headers[trim($parts[0])] = trim($parts[1]);
            }
        }

        return $headers;
    }

    public function cacheLoggedIn()
    {

        if (!empty($this->options['cache']['cache-logged-in']) && $this->options['cache']['cache-logged-in'] == '1') {
            return true;
        }

        return false;
    }

    public function hasRecentPostsWidget($buffer)
    {
        if (empty($buffer)) {
            return false;
        }

        $primary_markers = ['widget_recent_entries', 'wp-block-latest-posts', 'class="recent-posts'];

        foreach ($primary_markers as $marker) {
            if (strpos($buffer, $marker) !== false) {
                return true;
            }
        }

        if (strpos($buffer, '[recent_posts') !== false || strpos($buffer, '[display-posts') !== false) {
            return true;
        }

        return false;
    }

    public function is_mobile()
    {

        if (function_exists('wpc_ua_is_mobile')) {
            return wpc_ua_is_mobile();
        }

        if (!empty($_GET['simulate_mobile'])) {
            return true;
        }

        if (isset($_SERVER['HTTP_USER_AGENT'])) {
            $agent = strtolower($_SERVER['HTTP_USER_AGENT']);
            if (strpos($agent, 'ipad') !== false || strpos($agent, 'tablet') !== false
                || strpos($agent, 'windows phone') !== false || strpos($agent, 'mobile') !== false) {
                return true;
            }
            if (preg_match('#^.*(2.0\ MMP|240x320|400X240|mobile|AvantGo|BlackBerry|Blazer|Cellphone|Danger|DoCoMo|Elaine/3.0|EudoraWeb|Googlebot-Mobile|hiptop|IEMobile|KYOCERA/WX310K|LG/U990|MIDP-2.|MMEF20|MOT-V|NetFront|Newt|Nintendo\ Wii|Nitro|Nokia|Opera\ Mini|Palm|PlayStation\ Portable|portalmmm|Proxinet|ProxiNet|SHARP-TQ-GX10|SHG-i900|Small|SonyEricsson|Symbian\ OS|SymbianOS|TS21i-10|UP.Browser|UP.Link|webOS|Windows\ CE|WinWAP|YahooSeeker/M1A1-R2D2|iPhone|iPod|Android|BlackBerry9530|LG-TU915\ Obigo|LGE\ VX|webOS|Nokia5800).*#i', $agent) || preg_match('#^(w3c\ |w3c-|acs-|alav|alca|amoi|audi|avan|benq|bird|blac|blaz|brew|cell|cldc|cmd-|dang|doco|eric|hipt|htc_|inno|ipaq|ipod|jigs|kddi|keji|leno|lg-c|lg-d|lg-g|lge-|lg/u|maui|maxo|midp|mits|mmef|mobi|mot-|moto|mwbp|nec-|newt|noki|palm|pana|pant|phil|play|port|prox|qwap|sage|sams|sany|sch-|sec-|send|seri|sgh-|shar|sie-|siem|smal|smar|sony|sph-|symb|t-mo|teli|tim-|tosh|tsm-|upg1|upsi|vk-v|voda|wap-|wapa|wapi|wapp|wapr|webc|winw|winw|xda\ |xda-).*#i', substr($agent, 0, 4))) {
                return true;
            }
        }

        return false;
    }

    public function saveGzCache($buffer, $prefix, $family = '', $reason = '', $cohort = null, $plan = null, $policyVersion = null)
    {
        if ($this->refuseExcludedStore()) {
            return $buffer;
        }
        if (function_exists('wpc_page_cache_blocked') && wpc_page_cache_blocked()) {
            return $buffer;
        }
        if (!empty($_GET['disable_cache'])) {
            return true;
        }
        if ((string) $this->urlKey === '') {
            self::wpc_name_store_refusal('nostore-no-url-key');
            return $buffer;
        }
        $publish = wpc_page_copy_guard();
        if (!$publish) {
            self::wpc_name_store_refusal('nostore-save-generation');
            return $buffer;
        }
        $family = (string) $family;

        if (!function_exists('wpc_fs_maybe_wrap_below_fold')) {
            @(include_once __DIR__ . '/fold-split.php');
        }
        if (function_exists('wpc_fs_maybe_wrap_below_fold')) {
            $buffer = wpc_fs_maybe_wrap_below_fold($buffer);
        }
        if (!is_string($buffer) || strlen($buffer) < 1024 || stripos($buffer, '</html>') === false) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('gz-drop-body-floor', '', '', ['variant' => (string) $prefix, 'len' => is_string($buffer) ? strlen($buffer) : -1]);
            }
            self::wpc_name_store_refusal('nostore-body-floor');
            return $buffer;
        }

        $policyVersion = $policyVersion ?? (function_exists('wpc_copy_policy_version') ? wpc_copy_policy_version() : 0);
        $buffer = wpc_copy_mark($buffer, false, $policyVersion);
        $preloadUntil = wpc_copy_preload_until($buffer);
        $wasDated = $preloadUntil !== 0;
        $wpc_stored = false;
        $wpc_names = wpc_copy_names($this->cachePath, (string) $prefix, $family);
        $final = $wpc_names['gzip'];
        if (function_exists('wpc_identity_claim')) {
            wpc_identity_claim($this->cachePath, $this->pageIdentity, $this->requestAddress);
        }

        @unlink($wpc_names['br']);
        @unlink($wpc_names['br'] . 'tail');
        $tmp   = $final . '.tmp.' . wpc_host_call('getmypid') . '.' . substr(md5(uniqid('', true)), 0, 8);
        $fp = @fopen($tmp, 'w+');
        if ($fp === false) {
            if (wpc_warm_request() && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('warm-drop-fopen', '', '', ['variant' => (string) $prefix, 'path' => substr($final, -60)]);
            }
            self::wpc_name_store_refusal('nostore-write-failed', 'fopen');
            return $buffer;
        }
        $bytes = wpc_gzip_copy_bytes($tmp, $buffer, $preloadUntil, $policyVersion);
        $complete = is_string($bytes) && fwrite($fp, $bytes) === strlen($bytes);
        if (!fclose($fp) || !$complete || !wpc_copy_prepare_forced($this->cachePath, (string) $prefix, $family, $reason) || !@rename($tmp, $final)) {
            @unlink($tmp);
            if (wpc_warm_request() && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('warm-drop-rename', '', '', ['variant' => (string) $prefix, 'path' => substr($final, -60)]);
            }
            self::wpc_name_store_refusal('nostore-write-failed', $complete ? 'rename' : 'write');
        } else {
            $wpc_stored = true;
            wpc_fs_put($wpc_names['md5'], md5($buffer));
            wpc_copy_links_record($wpc_names['links'], $buffer);
            wpc_served_head_record($wpc_names['head'], $buffer, (string) $prefix, $final);
            if ($family === '' && $this->userFolder === '' && defined('WPC_CACHE_LOGGED_IN') && function_exists('wpc_cache_phase_on') && wpc_cache_phase_on('p4')) {
                wpc_br_prestore($wpc_names['br'], $wpc_names['md5'], $buffer);
            }
            if ($wasDated && $preloadUntil === 0) {
                $cohort = wpc_cohort_stamp_now('preload_measured_only');
            } elseif ($cohort === null) {
                $cohort = function_exists('wpc_cohort_stamp_now') ? wpc_cohort_stamp_now() : '';
            }
            $stamp = $this->userFolder === '' ? (string) $cohort : '';
            if ($this->userFolder === '' && function_exists('wpc_cohort_stamp_with_version')) {
                $stamp = wpc_cohort_stamp_with_version($stamp, $policyVersion);
            }
            if (wpc_copy_settle($this->cachePath, (string) $prefix, $family, $reason, $stamp,
                $this->userFolder === '' && wpc_copy_link_header_stored($buffer), $plan === null ? wpc_plan_line_sent() : (string) $plan) === false) {
                self::wpc_name_store_refusal('nostore-write-failed', 'reason');
                return $buffer;
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('copy-written', (string) $this->urlKey, '', [
                    'family' => $family === '' ? 'public' : 'localonly',
                    'device' => (string) $prefix === '' ? 'desktop' : rtrim((string) $prefix, '_'),
                ]);
            }
            if (wpc_warm_request()) {
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('warm-wrote', '', '', ['variant' => (string) $prefix, 'bytes' => strlen($bytes)]);
                }
                if ($this->userFolder === '' && $this->cachePath === WPS_IC_CACHE . $this->urlKey . '/'
                    && function_exists('wpc_update_window_home_warm_landed')) {
                    wpc_update_window_home_warm_landed((string) $this->urlKey);
                }
            }

            if (function_exists('update_option')) {
                update_option('wpc_cache_lastwrite288', [
                    't' => time(), 'key' => (string) $this->urlKey, 'variant' => (string) $prefix,
                    'bytes' => strlen($bytes), 'path_tail' => substr($final, -80),
                ], false);
            }
        }

        $mirrorUri = $this->mirrorUri();
        if ($mirrorUri !== null) {
            if ($family === '' && $preloadUntil === 0 && $reason !== 'forced-dncp') {
                $this->writeStaticMirror($buffer, $prefix, $mirrorUri);
            } else {

                $this->unlinkStaticMirrorCopy($prefix, $mirrorUri, $reason === 'forced-dncp' ? 'forced-dncp' : ($family === '' ? 'preload-expiry' : 'localonly'));
            }
        }

        if ($wpc_stored && $this->userFolder === '' && $this->cachePath === WPS_IC_CACHE . $this->urlKey . '/') {
            if (function_exists('wpc_p2_note_stored')) {
                wpc_p2_note_stored((string) $this->urlKey);
            }
            if ($family === '' && !wpc_warm_request() && function_exists('wpc_warm_note_miss')) {
                wpc_warm_note_miss((string) $this->urlKey);
            }
            if (strpos($buffer, '<!-- wpc-copy built=') !== false && function_exists('wpc_gen_service_is_home_key') && wpc_gen_service_is_home_key((string) $this->urlKey)) {
                wpc_jq_defer_home_note($prefix, wpc_copy_jq_word());
            }
        }

        return $buffer;
    }

    public static function urlIsCacheExcluded($url = null)
    {
        $cache = get_option('wpc-excludes');
        $plugin = get_option('wpc-url-excludes');
        return (is_array($cache) && !empty($cache['cache'])
                && wps_ic_url_key::requestCacheExcludedBy($cache['cache'], $url) !== false)
            || (is_array($plugin) && !empty($plugin['exclude-url-from-all'])
                && wps_ic_url_key::excludedBy($plugin['exclude-url-from-all'], wps_ic_url_key::requestHostPath($url)) !== false);
    }

    private function refuseExcludedStore()
    {
        if (!self::urlIsCacheExcluded()) {
            return false;
        }
        $uri = $this->mirrorUri();
        if ($uri !== null) {
            self::retireStaticMirrorCopies('https://' . self::staticMirrorHost() . $uri . '/', true, true);
        }
        self::wpc_name_store_refusal('nostore-cache-exclude');
        return true;
    }

    private function mirrorUri()
    {
        if ($this->cachePath !== WPS_IC_CACHE . $this->urlKey . '/') {
            return null;
        }
        if (function_exists('is_user_logged_in') && is_user_logged_in()) {
            return null;
        }
        $hostHeader = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
        $mirrorHosts = wpc_cache_host_config(false, [function_exists('home_url') ? home_url('/') : '', function_exists('site_url') ? site_url('/') : '']);
        if (wpc_cache_host_origin($hostHeader, $mirrorHosts) === '') {
            return null;
        }
        $request = wps_ic_url_key::requestHostPath();
        if (strpos($request, $hostHeader) !== 0 || $this->url_key_class->keyFor($request) !== (string) $this->urlKey) {
            return null;
        }
        $uri = rtrim((string) substr($request, strlen($hostHeader)), '/');
        if ($uri !== '' && ($uri[0] !== '/' || strpos($uri, '//') === 0)) {
            return null;
        }
        if (strpos($uri, '..') !== false || strpos($uri, "\0") !== false) {
            return null;
        }

        return $uri;
    }

    public static function staticMirrorHost()
    {
        return self::mirrorFolderName(function_exists('home_url') ? (string) wp_parse_url(home_url(), PHP_URL_HOST) : '');
    }

    private static function mirrorFolderName($host)
    {
        $host = (string) $host;

        return ($host === '' || strlen($host) > 253 || $host[0] === '.' || preg_match('/[\\\\\/\x00-\x20\x7f]/', $host) === 1) ? '' : $host;
    }

    private function unlinkStaticMirrorCopy($prefix, $uri, $reason = 'localonly')
    {
        if (!defined('WPS_IC_CACHE')) {
            return;
        }
        $host = self::staticMirrorHost();
        if ($host === '' || wpc_fs_link_below(WPS_IC_CACHE, WPS_IC_CACHE . $host . $uri)) {
            return;
        }
        if (function_exists('wpc_land_mirror_is_key_folder') && wpc_land_mirror_is_key_folder(WPS_IC_CACHE . $host . $uri, (string) $this->urlKey)) {
            return;
        }
        $device = (strpos((string) $prefix, 'mobile') !== false) ? 'mobile_' : '';
        $removed = 0;
        foreach (['index.html_gzip', 'index.html', 'links.txt'] as $name) {
            $path = WPS_IC_CACHE . $host . $uri . '/' . $device . $name;
            if (@is_file($path) && @unlink($path) && $name !== 'links.txt') {
                $removed++;
            }
        }
        if ($removed && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('mirror-unlinked', (string) $this->urlKey, '', ['reason' => $reason, 'device' => $device === '' ? 'desktop' : 'mobile']);
        }
    }

    private function writeStaticMirror($buffer, $prefix, $uri)
    {
        if (!apply_filters('wpc_static_serve', defined('WPC_STATIC_SERVE') && WPC_STATIC_SERVE)) {
            return;
        }
        $publish = wpc_page_copy_guard();
        if (!$publish) {
            return;
        }

        if (stripos((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''), 'nginx') !== false
            && !apply_filters('wpc_mirror_on_nginx', false)) {
            $mirrorHost = self::staticMirrorHost();
            $mirrorPath = $uri;
            if ($mirrorHost !== '' && strpos($mirrorPath, '..') === false && strpos($mirrorPath, "\0") === false
                && !wpc_fs_link_below(WPS_IC_CACHE, WPS_IC_CACHE . $mirrorHost . $mirrorPath)) {
                foreach (['index.html_gzip', 'mobile_index.html_gzip', 'index.html', 'mobile_index.html', 'links.txt', 'mobile_links.txt'] as $mirrorFileName) {
                    $mirrorFilePath = WPS_IC_CACHE . $mirrorHost . $mirrorPath . '/' . $mirrorFileName;
                    if (@file_exists($mirrorFilePath)) {
                        @unlink($mirrorFilePath);
                    }
                }
            }
            return;
        }

        $host = self::staticMirrorHost();
        if ($host === '') {
            return;
        }

        if (strpos($uri, '..') !== false || strpos($uri, "\0") !== false) {
            return;
        }

        $htPrefix = (strpos((string) $prefix, 'mobile') !== false) ? 'mobile_' : '';
        $dir = WPS_IC_CACHE . $host . $uri . '/';
        if (!file_exists($dir)) {
            @mkdir(rtrim($dir, '/'), 0777, true);
        }
        if (!is_dir($dir)) {
            return;
        }
        $final = $dir . $htPrefix . 'index.html' . '_gzip';
        if (!is_string($buffer) || strlen($buffer) < 1024 || stripos($buffer, '</html>') === false) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('mirror-drop-body-floor', '', '', ['len' => is_string($buffer) ? strlen($buffer) : -1]);
            }
            return;
        }
        $tmp   = $final . '.tmp.' . wpc_host_call('getmypid') . '.' . substr(md5(uniqid('', true)), 0, 8);
        $fp = @fopen($tmp, 'w+');
        if ($fp === false) {
            return;
        }
        fwrite($fp, gzencode($buffer, 8));
        fclose($fp);
        if (!@rename($tmp, $final)) {
            @unlink($tmp);
        } else {
            wpc_copy_links_record($dir . $htPrefix . 'links.txt', $buffer);
        }

        self::ensureStaticMirrorHeaderHtaccess($dir, 'https://' . $host . ($uri === '' ? '/' : $uri . '/'));
    }

    public static function wpc_mirror_url_tag($url)
    {

        if (function_exists('wpc_cf_url_tag')) {
            return wpc_cf_url_tag($url);
        }
        $p    = parse_url((string) $url);
        $host = strtolower((string) (isset($p['host']) ? $p['host'] : ''));
        $host = preg_replace('/:\d+$/', '', $host);
        if (strpos($host, 'www.') === 0) { $host = substr($host, 4); }
        $path = (isset($p['path']) && $p['path'] !== '') ? (string) $p['path'] : '/';
        $path = '/' . trim($path, '/');
        if ($path !== '/') { $path .= '/'; }
        return 'wpc-u-' . substr(md5($host . $path), 0, 20);
    }

    public static function ensureStaticMirrorHeaderHtaccess($dirOverride = null, $urlOverride = null)
    {
        if (!defined('WPS_IC_CACHE') || !function_exists('home_url')) {
            return false;
        }
        $host = self::staticMirrorHost();
        if ($host === '') {
            return false;
        }

        $mirrorUrl = ($urlOverride !== null && $urlOverride !== '') ? (string) $urlOverride : home_url('/');
        $dir  = ($dirOverride !== null && $dirOverride !== '')
            ? rtrim((string) $dirOverride, '/') . '/'
            : rtrim(WPS_IC_CACHE, '/') . '/' . $host . '/';
        $file = $dir . '.htaccess';
        $urlTag = self::wpc_mirror_url_tag($mirrorUrl);

        $edgeMaxAge = function_exists('wpc_edge_smaxage') ? (int) wpc_edge_smaxage() : 0;

        $wpc_marker = '# wpc-mirror-headers-v10-s' . $edgeMaxAge . '-' . $urlTag;
        if (@file_exists($file) && strpos((string) @file_get_contents($file), $wpc_marker) !== false) {
            return true;
        }
        if (!is_dir($dir)) {
            if (!function_exists('wp_mkdir_p') || !wp_mkdir_p($dir)) {
                return false;
            }
        }

        $wpc_hma = max(0, (int) apply_filters('wpc_html_max_age', 300));

        $wpc_swr = function_exists('wpc_edge_swr') ? (int) wpc_edge_swr() : 0;
        $wpc_cc  = function_exists('wpc_cc_freshness')
            ? wpc_cc_freshness($wpc_hma, $edgeMaxAge, $wpc_swr)
            : 'public, max-age=' . $wpc_hma
                . ($edgeMaxAge > 0 ? ', s-maxage=' . $edgeMaxAge . ', stale-while-revalidate=86400'
                    : ($wpc_swr > 0 ? ', stale-while-revalidate=' . $wpc_swr : ', must-revalidate'));

        $c = $wpc_marker . ' — marks + governs responses served straight from this static mirror (zero PHP).' . PHP_EOL
           . '<IfModule mod_headers.c>' . PHP_EOL
           . 'Header set X-Cache-By "Advanced Cache - Static"' . PHP_EOL
           . 'Header set Cache-Tag "wpc-html,' . $urlTag . '"' . PHP_EOL
           . 'Header set Cache-Control "' . $wpc_cc . '"' . PHP_EOL
           . 'Header set Server-Timing "wpc-cache;desc=hit"' . PHP_EOL
           . 'Header set ' . wpc_cache_verdict::HEADER . ' "' . wpc_cache_verdict::HIT . ';r=' . wpc_cache_verdict::HIT_MIRROR . '"' . PHP_EOL
           . '</IfModule>' . PHP_EOL;
        return (bool) wpc_fs_put($file, $c);
    }

    public function getCache($prefix = '')
    {
        $copy = $this->cacheCopy;
        if ($copy === null || !wpc_forced_dncp_copy_ok($copy['path'])) {
            return false;
        }
        wpc_serve_cache_copy($copy + ['public' => $this->userFolder === ''], function () use ($copy) {
            $ages = $this->setupCacheHeaders($copy['path'], $copy['family'], $copy);
            wpc_serve_hit_kick((string) $this->urlKey, $copy);
            $private = $this->userFolder !== '' || ($copy['until'] !== 0 && $ages === null);
            if ($copy['stale']) {
                wpc_serve_stale_copy($this->cachePath, $copy['prefix'], $private, (string) $this->urlKey);
            }
            if (function_exists('wpc_views_24h_bump')) { wpc_views_24h_bump((string) $this->urlKey); }
            return $ages;
        }, true);
        return false;
    }

    public static function wpc_log_session_headers_stripped($via, $withCookies = true)
    {
        if (!function_exists('headers_list') || !function_exists('wpc_belt_receipt')) {
            return;
        }
        $setCookie = 0;
        $pragma = 0;
        foreach ((array) headers_list() as $line) {
            $name = strtolower(trim(strtok((string) $line, ':')));
            if ($name === 'set-cookie' && $withCookies) {
                $setCookie++;
            } elseif ($name === 'pragma') {
                $pragma++;
            }
        }
        if (($setCookie + $pragma) > 0) {
            wpc_belt_receipt('session-headers-stripped', ['via' => (string) $via, 'set_cookie' => $setCookie, 'pragma' => $pragma], true);
        }
    }

    public function setupCacheHeaders($cache_filepath, $family = '', array $copy = [])
    {
        if (!wpc_forced_dncp_copy_ok($cache_filepath)) { return null; }
        $wpc_signed_in_copy = $this->userFolder !== '';
        $deadline = $copy['until'] ?? 0;
        if ($deadline !== 0) {
            wpc_drop_cache_control_overrides();
        }

        if (function_exists('header_remove') && apply_filters('wpc_strip_setcookie_on_public', true)) {
            self::wpc_log_session_headers_stripped('reader');
            @header_remove('Set-Cookie');
            @header_remove('Pragma');
        }
        wpc_send_header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $copy['mtime'] ?? filemtime($cache_filepath)) . ' GMT');

        $wpc_forced_dncp = !$wpc_signed_in_copy && wpc_copy_reason_label($cache_filepath) === 'forced-dncp';
        if ($wpc_forced_dncp) {
            wpc_drop_cache_control_overrides(true);
            wpc_remove_header('Cache-Tag');
            wpc_remove_header('Pragma');
            wpc_send_header('X-WPC-CC: forced-dncp');
            wpc_send_header('X-LiteSpeed-Cache-Control: no-cache');
        }

        if ($wpc_forced_dncp || (string) $family !== '' || $wpc_signed_in_copy) {
            wpc_send_header('Cache-Control: ' . WPC_CC_LOCAL_ONLY);
            wpc_send_header('Expires: ' . gmdate('D, d M Y H:i:s') . ' GMT');
            if (!wpc_off_flag('off_wire_gzip')) {
                wpc_send_header('Vary: Accept-Encoding', false);
            }
            wpc_send_header('X-WPC-CC: ' . ($wpc_forced_dncp ? 'forced-dncp' : 'local-only-' . ($wpc_signed_in_copy ? 'signed-in' : wpc_copy_reason_label($cache_filepath))));
            wpc_cache_reason_set('hit', wpc_cache_verdict::HIT_LOCAL_ONLY);
            if (function_exists('wpc_plan_header_send_copy')) {
                wpc_plan_header_send_copy($cache_filepath);
            }
            wpc_send_header('X-Cache-By: Advanced Cache - Gzip');
            return;
        }

        $browserMaxAge = max(0, (int) apply_filters('wpc_html_max_age', 300));
        $edgeMaxAge = function_exists('wpc_edge_smaxage') ? wpc_edge_smaxage() : 0;
        if ($deadline === 0) {
            $now = time();
            wpc_send_header('Cache-Control: ' . wpc_cc_freshness($browserMaxAge, $edgeMaxAge, function_exists('wpc_edge_swr') ? wpc_edge_swr() : 0));
            wpc_send_header('Expires: ' . gmdate('D, d M Y H:i:s', $now + $browserMaxAge) . ' GMT');
        }
        if (!wpc_off_flag('off_wire_gzip')) {
            wpc_send_header('Vary: Accept-Encoding', false);
        }

        $tagHost = strtolower((string) preg_replace('/:\d+$/', '', isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : ''));
        if (strpos($tagHost, 'www.') === 0) { $tagHost = substr($tagHost, 4); }
        $tagPath = (string) (parse_url(isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH) ?: '/');
        $tagPath = '/' . trim($tagPath, '/');
        if ($tagPath !== '/') { $tagPath .= '/'; }
        if ($tagHost !== '') {
            wpc_send_header('Cache-Tag: wpc-html,wpc-u-' . substr(md5($tagHost . $tagPath), 0, 20), false);
        }

        wpc_cache_reason_set('hit', wpc_cache_verdict::HIT_STORED);
        $wpc_cohort_stamp = function_exists('wpc_copy_cohort_stamp') ? wpc_copy_cohort_stamp($cache_filepath) : '';
        if (function_exists('wpc_cohort_timing_send')) {
            wpc_cohort_timing_send($wpc_cohort_stamp);
        } elseif ($wpc_cohort_stamp !== '') {
            wpc_send_header('Server-Timing: wpc-coh;desc=' . $wpc_cohort_stamp, false);
        }
        if ($deadline === 0 && function_exists('wpc_link_headers_send_copy')) {
            wpc_link_headers_send_copy($cache_filepath, null, $copy);
        }
        if (function_exists('wpc_plan_header_send_copy')) {
            wpc_plan_header_send_copy($cache_filepath);
        }

        wpc_send_header('X-Cache-By: Advanced Cache - Gzip');
        if ($deadline !== 0) {
            return [$browserMaxAge, $edgeMaxAge];
        }
    }

    public function dropCopiesOfGonePage()
    {
        $held = false;
        foreach ((array) @scandir($this->cachePath) as $name) {
            if (preg_match('/(?:index|stale)\.html(?:_gzip|_br)?$/', (string) $name) === 1) {
                $held = true;
                break;
            }
        }
        $mirrorUri = $this->mirrorUri();
        if (!$held && $mirrorUri === null) {
            return false;
        }
        $url = wps_ic_url_key::sanitizeSameHostUrl(wps_ic_url_key::requestHostPath());
        if ($url === '' || !class_exists('wps_ic_cache_integrations')) {
            return false;
        }
        if (wpc_page_address_differs($this->cachePath, $url)) {
            return false;
        }
        wps_ic_cache_integrations::purgeUrlHtml((string) $this->urlKey, $url, ['context' => 'gone-page', 'warm' => false, 'force' => true]);
        return true;
    }

    public function holdsServableCopy($url)
    {
        $folders = [rtrim((string) $this->cachePath, '/')];
        if (class_exists('wps_ic_cache_integrations')) {
            foreach (wps_ic_cache_integrations::variantFolders((string) $this->urlKey) as $variantDir) {
                $folders[] = rtrim((string) $variantDir, '/');
            }
        }
        $mirror = $url === '' ? '' : self::staticMirrorDir($url);
        if ($mirror !== '') {
            $folders[] = rtrim($mirror, '/');
        }
        foreach ($folders as $folder) {
            foreach ((array) @scandir($folder) as $name) {
                if (preg_match('/(?:index|stale)\.html(?:_gzip|_br)?$/', (string) $name) === 1) {
                    return true;
                }
            }
        }
        return false;
    }

    public function dropCopiesOfExcludedPage()
    {
        if (!class_exists('wps_ic_cache_integrations') || wps_ic_cache_integrations::excludeRetireOff()) {
            return false;
        }
        $url = wps_ic_url_key::sanitizeSameHostUrl(wps_ic_url_key::requestHostPath());
        if ($url === '' || wpc_page_address_differs($this->cachePath, $url)) {
            return false;
        }
        $pathKeyIsOwn = $this->url_key_class->keyFor(wps_ic_url_key::requestHostPath()) === (string) $this->urlKey;
        if ($pathKeyIsOwn && wps_ic_url_key::requestQuery() !== '') {
            return false;
        }
        $ownUrl = $pathKeyIsOwn ? $url : '';
        if (!$this->holdsServableCopy($ownUrl)) {
            return false;
        }
        return wps_ic_cache_integrations::retireExcludedPage((string) $this->urlKey, $ownUrl, 'excluded-page', true);
    }

    public function removeCacheFiles($post_id, $mode = null)
    {
        if ($post_id === 'home') {
            $post_id = 0;
        }

        if (wpc_purge_scope_all($post_id)) {
            $saving = wpc_settings_save_active();
            $journalFile = !$saving && function_exists('wpc_cflog_path') ? wpc_cflog_path() : '';
            $journalTail = $journalFile !== '' && function_exists('wpc_cflog_tail') ? wpc_cflog_tail(1048576) : '';
            $isSoftPurge = function_exists('wpc_purge_is_soft') && wpc_purge_is_soft($mode);
            if ($isSoftPurge) {
                wpc_mark_site_stale();
                self::wpc_stale_walk_after_response();
            } else {
                $keep = wpc_cache_root_keep();
                $root = rtrim(WPS_IC_CACHE, '/');
                $retired = ($saving || apply_filters('wpc_purge_rename_first', true))
                    && wpc_cache_retire_entries($root, $keep, true);
                if (!$retired) {
                    if ($saving) {
                        wpc_settings_save_purge_failed('html');
                        return false;
                    }
                    foreach ((array) @scandir($root) as $entry) {
                        if ($entry === '.' || $entry === '..' || in_array($entry, $keep, true) || strpos($entry, '.purging-') === 0) {
                            continue;
                        }
                        $path = $root . '/' . $entry;
                        is_dir($path) ? wpc_fs_remove_tree($path, true) : @unlink($path);
                    }
                }
            }

            $preload = WP_CONTENT_DIR . '/cache/wp-preload/';
            if ($saving) {
                if (!wpc_cache_retire_entries($preload, [], false, true)) {
                    wpc_settings_save_purge_failed('html');
                    return false;
                }
                wpc_settings_save_queue('used-template-markers');
            }
            if (!$isSoftPurge && function_exists('wpc_stale_hard_purge_done') && wpc_stale_hard_purge_done() === false) {
                return false;
            }
            if (!$saving) {
                self::removeDirectory($preload);
                self::removeUsedTemplateMarkers();
            }
            if ($journalTail !== '' && $journalFile !== '') {
                @mkdir(rtrim(WPS_IC_CACHE, '/'), 0777, true);
                if (!@is_file($journalFile)) {
                    wpc_fs_put($journalFile, WPC_CFLOG_HEADER . $journalTail);
                }
            }

        } else {
            if ($post_id != 0) {
                $url = get_permalink($post_id);
            } else {
                $url = home_url();
            }

            $urlKey = $this->url_key_class->setup($url);
            $gone = false;
            if ($post_id > 0 && function_exists('get_post') && class_exists('wps_ic_cache') && !wps_ic_cache::takedownOff()) {
                $row = get_post((int) $post_id);
                $gone = is_object($row) && !wps_ic_cache::postIsPublic($row);
            }
            if (!$gone && function_exists('wpc_purge_is_soft') && wpc_purge_is_soft($mode)) {
                $marked = self::wpc_stale_mark_page($urlKey, $url);
                $variantsMarked = $marked['variants'];
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('purge-soft-url', (string) $urlKey, '', ['renamed' => $marked['renamed'], 'mirror' => $marked['mirror'], 'variants' => $variantsMarked]);
                }
            } else {
                self::removeDirectory(WPS_IC_CACHE . $urlKey);
                if (class_exists('wps_ic_cache_integrations')) {
                    wps_ic_cache_integrations::purgeVariantFolders($urlKey);
                }
                self::removeDirectory(WP_CONTENT_DIR . '/cache/wp-preload/' . $urlKey);
                self::removeStaticMirror($url);
            }
        }
    }

    public static function removeUsedTemplateMarkers()
    {
        if (!defined('WPS_IC_CRITICAL')) {
            return true;
        }
        $removed = 0;
        $ok = true;
        foreach ((array) @glob(rtrim(WPS_IC_CRITICAL, '/') . '/*/used_tpl.txt') as $marker) {
            if ($removed >= 200) {
                break;
            }
            if (!@is_link(dirname($marker))) {
                if (@unlink($marker)) {
                    $removed++;
                } elseif (is_file($marker)) {
                    $ok = false;
                }
            }
        }
        return $ok;
    }

    public static function wpc_stale_mark_page($urlKey, $url = '')
    {
        $renamed = self::wpc_stale_mark_page_dir(WPS_IC_CACHE . $urlKey);
        $folders = [WPS_IC_CACHE . $urlKey];
        $variants = 0;
        if (class_exists('wps_ic_cache_integrations')) {
            foreach (wps_ic_cache_integrations::variantFolders($urlKey) as $variantDir) {
                $variants += self::wpc_stale_mark_page_dir($variantDir);
                $folders[] = $variantDir;
            }
        }
        if ($url === '' && class_exists('wps_ic_url_key')) {
            $url = wps_ic_url_key::sanitizeSameHostUrl(wps_ic_url_key::getUrlFromKey((string) $urlKey));
        }
        return ['renamed' => $renamed, 'mirror' => $url === '' ? 0 : self::retireStaticMirrorCopies($url), 'variants' => $variants, 'holds' => self::wpc_folders_hold_servable_copy($folders)];
    }

    public static function wpc_folders_hold_servable_copy($folders)
    {
        foreach ((array) $folders as $folder) {
            foreach (['', 'mobile_'] as $device) {
                foreach (['', WPC_COPY_FAMILY_LOCALONLY] as $family) {
                    $plan = wpc_stale_serve_plan($folder, $device . $family);
                    if ($plan !== 'miss' && wpc_admit_cached_page($folder, $device, $family, $plan === 'stale') !== null) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    private static function wpc_stale_family_before($base, $encodings, $epoch)
    {
        foreach ($encodings as $encoding) {
            $path = $base . 'index.html' . $encoding;
            $mtime = (int) @filemtime($path);
            if ($mtime > 0 && $mtime < $epoch && @is_file($path)) {
                return true;
            }
        }
        return false;
    }

    public static function wpc_stale_mark_page_dir($dir, $retire = false, $epoch = null)
    {
        $dir = rtrim((string) $dir, '/');
        $n = 0;
        if ($dir === '' || !@is_dir($dir) || (defined('WPS_IC_CACHE') && wpc_fs_link_below(WPS_IC_CACHE, $dir))) {
            return 0;
        }
        $prefixes = ['', 'mobile_', WPC_COPY_FAMILY_LOCALONLY, 'mobile_' . WPC_COPY_FAMILY_LOCALONLY];
        $encodings = ['_br', '_gzip', ''];
        if ($epoch !== null) {
            $prefixes = array_filter($prefixes, static function ($prefix) use ($dir, $encodings, $epoch) {
                return self::wpc_stale_family_before($dir . '/' . $prefix, $encodings, $epoch);
            });
            if ($prefixes === []) {
                return 0;
            }
        }
        $publish = $retire ? true : wpc_page_copy_guard();
        if (!$publish) {
            return 0;
        }
        if ($epoch !== null) {
            clearstatcache();
        }

        foreach ($prefixes as $copy_prefix) {
            $base = $dir . '/' . $copy_prefix;
            if ($epoch !== null && !self::wpc_stale_family_before($base, $encodings, $epoch)) {
                continue;
            }
            if ($epoch === null && @is_file($base . 'stale.shed')) {
                wpc_copy_unlink_all($dir, $copy_prefix);
                $n++;
                continue;
            }
            $rendered = 0;
            foreach ($encodings as $encoding) {
                $source_path = $base . 'index.html' . $encoding;
                $stale_path = $base . 'stale.html' . $encoding;
                $source_mtime = (int) @filemtime($source_path);
                if (@is_file($source_path) && @rename($source_path, $stale_path)) {
                    try {
                        @touch($stale_path);
                    } catch (\Throwable $e) {
                    }
                    $rendered = max($rendered, $source_mtime);
                    $n++;
                }
            }
            if ($rendered > 0 && function_exists('wpc_stale_skip_newer_post_on') && wpc_stale_skip_newer_post_on()) {
                @file_put_contents($base . 'stale-rendered.txt', (string) $rendered);
            }
            if ($epoch === null || $rendered > 0) {
                @unlink($base . 'index.html_md5');
            }
        }
        return $n;
    }

    public static function wpc_stale_walk_cache_tree($epoch, $budget_s = 20.0)
    {
        if (!defined('WPS_IC_CACHE')) {
            return ['n' => 0, 'done' => false];
        }
        $root = rtrim(WPS_IC_CACHE, '/');
        $t0 = microtime(true);
        $n = 0;
        $done = true;
        try {
            foreach ((array) @scandir($root) as $top_entry) {
                if ($top_entry === '.' || $top_entry === '..' || $top_entry === 'css' || $top_entry === 'js' || strpos($top_entry, '.purging-') === 0 || !@is_dir($root . '/' . $top_entry) || @is_link($root . '/' . $top_entry)) {
                    continue;
                }
                $top = $root . '/' . $top_entry;
                $n += self::wpc_stale_mark_page_dir($top, false, (int) $epoch);
                $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($top, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
                foreach ($it as $entry) {
                    if ($entry->isDir() && !$entry->isLink()) {
                        $n += self::wpc_stale_mark_page_dir($entry->getPathname(), false, (int) $epoch);
                    }
                    if ((microtime(true) - $t0) > $budget_s) {
                        $done = false;
                        break 2;
                    }
                }
                if ((microtime(true) - $t0) > $budget_s) {
                    $done = false;
                    break;
                }
            }
        } catch (\Throwable $e) {
            $done = false;
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('purge-soft-walk', '', '', ['renamed' => $n, 'ms' => (int) round((microtime(true) - $t0) * 1000), 'done' => $done ? 1 : 0]);
        }
        return ['n' => $n, 'done' => $done];
    }

    public static function wpc_stale_walk_after_response()
    {
        if (wpc_settings_save_active()) {
            return wpc_settings_save_queue('stale-walk', [time()]);
        }
        static $armed = false, $epoch = 0;
        $epoch = time();
        if ($armed || !function_exists('add_action')) {
            return false;
        }
        $armed = true;
        $walk = function () use (&$armed, &$epoch) {
            $armed = false;
            if (function_exists('wpc_finish_request') && empty($GLOBALS['wpc_response_released'])) {
                wpc_finish_request();
            }
            if (function_exists('ignore_user_abort')) {
                @wpc_host_call('ignore_user_abort', true);
            }
            @wpc_host_call('set_time_limit', 60);
            self::wpc_stale_walk_cache_tree($epoch);
        };
        if (function_exists('doing_action') && doing_action('shutdown')) {
            register_shutdown_function($walk);
        } else {
            add_action('shutdown', $walk, 97);
        }
        return true;
    }

    private static function staticMirrorDir($url, $ruleHost = null)
    {
        $parts = function_exists('wp_parse_url') ? wp_parse_url((string) $url) : parse_url((string) $url);
        $host  = isset($parts['host']) ? (string) $parts['host'] : '';
        $mirrorHost = self::staticMirrorHost();
        $host = ($mirrorHost !== '' && wps_ic_url_key::excludeHost($host) === wps_ic_url_key::excludeHost($mirrorHost))
            ? $mirrorHost
            : self::mirrorFolderName($host);
        if ($ruleHost !== null) {
            $host = self::mirrorFolderName($ruleHost);
        }
        if ($host === '') {
            return '';
        }
        $path = rtrim(isset($parts['path']) ? (string) $parts['path'] : '', '/');
        if (strpos($path, '..') !== false || strpos($path, "\0") !== false) {
            return '';
        }
        if (wpc_fs_link_below(WPS_IC_CACHE, WPS_IC_CACHE . $host . $path)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('purge-link-refused', '', WPS_IC_CACHE . $host . $path, []);
            }
            return '';
        }
        return WPS_IC_CACHE . $host . $path;
    }

    public static function staticMirrorFolder($url)
    {
        return self::staticMirrorDir($url);
    }

    public static function staticHomeMirrorFolder($home)
    {
        if (class_exists('wps_ic_htaccess') && method_exists('wps_ic_htaccess', 'storedHomeHost')) {
            return self::staticMirrorDir(wps_ic_htaccess::storedHomeUrl(), wps_ic_htaccess::storedHomeHost());
        }
        return self::staticMirrorDir($home);
    }

    public static function policyHomeCopy()
    {
        $empty = ['r' => 0, 'kind' => '', 'rewarm' => ''];
        $copies = ['desktop' => $empty, 'mobile' => $empty];
        if (!defined('WPS_IC_CACHE') || !class_exists('wps_ic_url_key') || !function_exists('home_url')) {
            return $copies;
        }
        $home = home_url('/');
        $key = (new wps_ic_url_key())->keyFor($home);
        if ($key === '') {
            return $copies;
        }
        $dir = WPS_IC_CACHE . $key . '/';
        $mirror = (int) get_option('wpc_static_serve_active', 0) === 1 ? self::staticHomeMirrorFolder($home) : '';
        $settings = (array) get_option(WPS_IC_SETTINGS);
        $php = !empty($settings['cache']['advanced']) && !wpc_page_cache_blocked() && !self::urlIsCacheExcluded($home)
            && !wpc_fs_link_below(WPS_IC_CACHE, $dir) && !wpc_identity_foreign($dir, wps_ic_url_key::pageIdentity($home, []));
        if (!wpc_crit_mode_pending()) {
            $shed = $GLOBALS['wpc_shed_seen'] ?? null;
            try {
                foreach (['desktop' => '', 'mobile' => 'mobile_'] as $device => $prefix) {
                    $copy = $mirror === '' ? null : wpc_admit_page_file($mirror . '/' . $prefix . 'index.html_gzip', 'gzip');
                    if ($copy === null && $mirror !== '') {
                        $copy = wpc_admit_page_file($mirror . '/' . $prefix . 'index.html', 'html');
                    }
                    $kind = 'mirror';
                    if ($copy === null && $php) {
                        $family = wpc_copy_family_on_disk($dir, $prefix);
                        $plan = wpc_stale_serve_plan($dir, $prefix . $family);
                        $kind = $plan === 'stale' ? 'stale' : 'stored';
                        if ($plan !== 'miss' && ($plan !== 'stale' || !wpc_stale_skip_newer_post($dir, $prefix . $family, $key))) {
                            $copy = wpc_admit_cached_page($dir, $prefix, $family, $plan === 'stale');
                        }
                    }
                    if ($copy !== null) {
                        $html = $copy['html'] ?? wpc_cache_copy_html($copy);
                        $copies[$device]['kind'] = $kind;
                        if (preg_match('/<!-- wpc [^\s<>]+ r:(\d{1,11})\b/', substr((string) $html, -65536), $match) === 1) {
                            $copies[$device]['r'] = (int) $match[1];
                        }
                        fclose($copy['stream']);
                    }
                }
            } finally {
                if ($shed === null) {
                    unset($GLOBALS['wpc_shed_seen']);
                } else {
                    $GLOBALS['wpc_shed_seen'] = $shed;
                }
            }
        }
        $fire = $refused = $received = $written = [];
        foreach (wpc_cflog_entries(1048576) as $entry) {
            $event = $entry['event'] ?? '';
            $layers = $entry['layers'] ?? [];
            if (($layers['page'] ?? $entry['key'] ?? '') !== $key) {
                continue;
            }
            $variant = $layers['variant'] ?? $layers['device'] ?? null;
            if ($variant === null) {
                continue;
            }
            $device = strpos((string) $variant, 'mobile') === 0 ? 'mobile' : 'desktop';
            $at = (int) ($entry['t'] ?? 0);
            if ($event === 'stale-fire') {
                $fire[$device] = $at;
                $copies[$device]['rewarm'] = ($layers['rung'] ?? '') === '' ? 'unsent' : 'fired';
            } elseif ($event === 'stale-serve-wait' && !empty($layers['unsent'])) {
                $copies[$device]['rewarm'] = 'unsent';
            } elseif ($event === 'stale-serve-pressure' || $event === 'stale-serve-cap') {
                $copies[$device]['rewarm'] = substr($event, strlen('stale-serve-'));
            } elseif (strpos($event, 'warm-drop-') === 0) {
                $refused[$device] = $at;
            } elseif ($event === 'warm-rx') {
                $received[$device] = $at;
            } elseif ($event === 'copy-written') {
                $written[$device] = $at;
            }
        }
        foreach ($copies as $device => &$copy) {
            $at = $fire[$device] ?? 0;
            $drop = $refused[$device] ?? 0;
            $rx = $received[$device] ?? 0;
            if ($copy['rewarm'] === 'fired' && $copy['r'] < $at && ($written[$device] ?? 0) < $at
                && (($drop > 0 && abs($drop - $at) <= 20) || ($rx > 0 && abs($rx - $at) <= 20 && time() - $rx >= 120))) {
                $copy['rewarm'] = 'not stored';
            }
        }
        return $copies;
    }

    private static function staticMirrorIsStoreFolder($dir, $url)
    {
        if (apply_filters('wpc_static_serve', defined('WPC_STATIC_SERVE') && WPC_STATIC_SERVE)) {
            return false;
        }
        if (!class_exists('wps_ic_url_key')) {
            return true;
        }
        $keys = new wps_ic_url_key();
        $key = (string) $keys->setup((string) $url);
        $mirror = @realpath((string) $dir);
        return $key !== '' && $mirror !== false && $mirror === @realpath(rtrim(WPS_IC_CACHE, '/') . '/' . $key);
    }

    public static function removeStaticMirror($url)
    {
        $dir = self::staticMirrorDir($url);
        if ($dir === '' || self::staticMirrorIsStoreFolder($dir, $url)) {
            return;
        }
        $parts = function_exists('wp_parse_url') ? wp_parse_url((string) $url) : parse_url((string) $url);
        if (rtrim(isset($parts['path']) ? (string) $parts['path'] : '', '/') === '') {
            @unlink($dir . '/index.html' . '_gzip');
            @unlink($dir . '/mobile_index.html' . '_gzip');
            @unlink($dir . '/links.txt');
            @unlink($dir . '/mobile_links.txt');
        } else {
            foreach ((array) @scandir($dir) as $name) {
                $name = (string) $name;
                if ($name === '' || $name[0] === '.') {
                    continue;
                }
                if (@is_link($dir . '/' . $name) || @is_file($dir . '/' . $name)) {
                    @unlink($dir . '/' . $name);
                }
            }
            @rmdir($dir);
        }
    }

    public static function removeStaticMirrorSubtree($url)
    {
        $dir = self::staticMirrorDir($url);
        if ($dir === '') {
            return;
        }
        $parts = function_exists('wp_parse_url') ? wp_parse_url((string) $url) : parse_url((string) $url);
        if (rtrim(isset($parts['path']) ? (string) $parts['path'] : '', '/') === '') {
            self::removeStaticMirror($url);
            return;
        }
        $front = function_exists('home_url') ? self::staticMirrorDir(home_url('/')) : '';
        if ($front !== '' && ($dir === $front || strpos($front . '/', $dir . '/') === 0)) {
            self::removeStaticMirror($url);
            return;
        }
        if (self::staticMirrorIsStoreFolder($dir, $url)) {
            return;
        }
        self::removeDirectory($dir);
    }

    public static function retireStaticMirrorCopies($url, $log = true, $soft = false)
    {
        $dir = self::staticMirrorDir($url);
        if ($dir === '' || !@is_dir($dir) || self::staticMirrorIsStoreFolder($dir, $url)) {
            return 0;
        }
        $removed = $soft ? self::wpc_stale_mark_page_dir($dir, true) : 0;
        $names = $soft ? ['links.txt', 'mobile_links.txt'] : ['index.html_gzip', 'mobile_index.html_gzip', 'index.html', 'mobile_index.html', 'links.txt', 'mobile_links.txt'];
        foreach ($names as $name) {
            if (@is_file($dir . '/' . $name) && @unlink($dir . '/' . $name)) {
                $removed++;
            }
        }
        if ($removed && $log && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('mirror-retired', '', '', ['n' => $removed]);
        }
        return $removed;
    }

    private static $excludedRetireArmed = false;

    public static function retireExcludedAfterResponse()
    {
        if (self::$excludedRetireArmed || !function_exists('add_action')) {
            return false;
        }
        self::$excludedRetireArmed = true;
        add_action('shutdown', function () {
            self::$excludedRetireArmed = false;
            if (function_exists('wpc_finish_request') && empty($GLOBALS['wpc_response_released'])) {
                wpc_finish_request();
            }
            if (function_exists('ignore_user_abort')) {
                @wpc_host_call('ignore_user_abort', true);
            }
            @wpc_host_call('set_time_limit', 60);
            self::retireExcludedStaticMirror(true);
        }, 97);
        return true;
    }

    private static function excludedList($option, $value)
    {
        $key = $option === 'wpc-excludes' ? 'cache' : 'exclude-url-from-all';
        return is_array($value) && !empty($value[$key]) ? $value[$key] : [];
    }

    public static function retireExcludedOnUpdate($option, $old, $new)
    {
        return self::excludedList($option, $old) !== self::excludedList($option, $new) ? self::retireExcludedAfterResponse() : false;
    }

    public static function retireExcludedOnAdd($option, $value)
    {
        return self::excludedList($option, $value) !== [] ? self::retireExcludedAfterResponse() : false;
    }

    public static function retireExcludedContinue()
    {
        if (function_exists('ignore_user_abort')) {
            @wpc_host_call('ignore_user_abort', true);
        }
        @wpc_host_call('set_time_limit', 60);
        return self::retireExcludedStaticMirror(false);
    }

    public static function retireExcludedStaticMirror($fresh = true)
    {
        $home = function_exists('home_url') ? (string) home_url('/') : '';
        $root = rtrim((string) self::staticMirrorDir($home), '/');
        $host = self::staticMirrorHost();
        if ($root === '' || $host === '' || !@is_dir($root) || !class_exists('wps_ic_url_key') || !function_exists('wpc_land_mirror_sweep_dir')) {
            return 0;
        }
        $held = $fresh ? null : get_option('wpc_excluded_retire_at');
        $at = is_array($held) && isset($held['at']) && is_string($held['at']) ? trim($held['at'], '/') : '';
        $run = is_array($held) && isset($held['run']) ? (string) $held['run'] : '';
        if (!$fresh && ($at === '' || $run === '')) {
            return 0;
        }
        if ($fresh) {
            $run = md5(microtime(true) . '|' . mt_rand());
            update_option('wpc_excluded_retire_at', ['run' => $run, 'at' => ''], false);
        }
        $cache = get_option('wpc-excludes');
        $plugin = get_option('wpc-url-excludes');
        $state = [
            'seen' => 0, 'limit' => PHP_INT_MAX, 'next' => '', 'n' => 0, 'looked' => 0, 'last' => null,
            'deadline' => microtime(true) + (float) apply_filters('wpc_excluded_retire_budget', 20),
            'host' => $host . rtrim((string) wp_parse_url($home, PHP_URL_PATH), '/'), 'base' => rtrim($home, '/'),
            'visit' => ['wps_cacheHtml', 'retireExcludedVisit'],
            'lists' => [
                'cache'  => is_array($cache) && !empty($cache['cache']) ? $cache['cache'] : [],
                'plugin' => is_array($plugin) && !empty($plugin['exclude-url-from-all']) && is_array($plugin['exclude-url-from-all']) ? $plugin['exclude-url-from-all'] : [],
            ],
        ];
        $done = true;
        $failed = false;
        if ($state['lists']['cache'] !== [] || $state['lists']['plugin'] !== []) {
            try {
                $done = wpc_land_mirror_sweep_dir($root, '', $at === '' ? [] : array_slice(explode('/', $at), 0, 17), 0, $state);
            } catch (\Throwable $e) {
                $done = false;
                $failed = true;
            }
        }
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete('wpc_excluded_retire_at', 'options');
        }
        $now = get_option('wpc_excluded_retire_at');
        $mine = is_array($now) && isset($now['run']) && (string) $now['run'] === $run;
        if ($mine && ($done || $failed)) {
            delete_option('wpc_excluded_retire_at');
            if (function_exists('wp_clear_scheduled_hook')) {
                wp_clear_scheduled_hook('wpc_excluded_retire_continue');
            }
        } elseif ($mine) {
            update_option('wpc_excluded_retire_at', ['run' => $run, 'at' => $state['next']], false);
            if (function_exists('wp_schedule_single_event') && !wp_next_scheduled('wpc_excluded_retire_continue')) {
                wp_schedule_single_event(time() + 5, 'wpc_excluded_retire_continue');
            }
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('mirror-retired', '', '', ['n' => $state['n'], 'looked' => $state['looked'], 'why' => 'excluded', 'done' => $done ? 1 : 0] + ($failed ? ['failed' => 1] : []) + ($mine ? [] : ['newer' => 1]));
        }
        return $state['n'];
    }

    public static function retireExcludedVisit($rel, $name, &$state)
    {
        if ($state['last'] === $rel) {
            return;
        }
        $state['last'] = $rel;
        $state['looked']++;
        $hostPath = $state['host'] . $rel . '/';
        if ((!empty($state['lists']['cache']) && wps_ic_url_key::cacheExcludedBy($state['lists']['cache'], $hostPath, '') !== false)
            || (!empty($state['lists']['plugin']) && wps_ic_url_key::excludedBy($state['lists']['plugin'], $hostPath) !== false)) {
            $state['n'] += self::retireStaticMirrorCopies($state['base'] . $rel . '/', false, true);
            if (class_exists('wps_ic_cache_integrations') && !wps_ic_cache_integrations::excludeRetireOff()) {
                $key = (new wps_ic_url_key())->keyFor($hostPath);
                self::wpc_stale_mark_page_dir(WPS_IC_CACHE . $key, true);
                wps_ic_cache_integrations::staleMarkVariantFolders($key, true);
            }
        }
    }

    public static function wipeCriticalKeepStores($dir)
    {
        $dir = rtrim((string) $dir, '/');
        foreach ((array) @scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..' || in_array($entry, wpc_crit_keep_stores(), true)) {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                self::removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
    }

    public static function removeDirectory($path)
    {

        $path = rtrim($path, '/');
        if (defined('WPS_IC_CACHE') && rtrim(WPS_IC_CACHE, '/') === $path) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('purge-root-refused', '', $path, []);
            }
            return;
        }
        wpc_fs_remove_tree($path);
    }

    public function removeCacheFilesByKey($urlKey)
    {
        $mirrorUrl = class_exists('wps_ic_url_key') ? wps_ic_url_key::sanitizeSameHostUrl(wps_ic_url_key::getUrlFromKey((string) $urlKey)) : '';
        self::removeDirectory(WPS_IC_CACHE . $urlKey);
        if (class_exists('wps_ic_cache_integrations')) {
            wps_ic_cache_integrations::purgeVariantFolders($urlKey);
        }
        self::removeDirectory(WP_CONTENT_DIR . '/cache/wp-preload/' . $urlKey);
        if ($mirrorUrl !== '') {
            self::removeStaticMirror($mirrorUrl);
        }
    }

    public function removeCombinedFiles($post_id)
    {

        if (wpc_purge_scope_all($post_id)) {
            update_option('wpc_combine_stale_epoch', time(), false);
            return;
        }

        if ($post_id != 0) {
            $url = get_permalink($post_id);
        } else {
            $url = home_url();
        }

        $urlKey = $this->url_key_class->setup($url);
        wpc_fs_put(WPS_IC_COMBINE . $urlKey . '/.wpc-stale', (string) time());
    }

    public function removeCriticalFiles($post_id)
    {

        if (function_exists('wpc_crit_bypass_start')) {
            wpc_crit_bypass_start();
        }

        if (function_exists('wpc_cache_first_log')) {
            $wpc_tw_via = [];
            foreach (array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 9), 1, 7) as $wpc_tw_f) {
                $wpc_tw_via[] = (isset($wpc_tw_f['class']) ? $wpc_tw_f['class'] . '::' : '') . ($wpc_tw_f['function'] ?? '?');
            }
            wpc_cache_first_log('crit-wipe', is_scalar($post_id) ? (string) $post_id : gettype($post_id), '', [
                'hook' => function_exists('current_action') ? (string) current_action() : '',
                'via'  => implode('<', $wpc_tw_via),
            ]);
        }
        if (wpc_purge_scope_all($post_id)) {

            if (class_exists('wps_ic_cache_integrations') && method_exists('wps_ic_cache_integrations', 'wipeCriticalPreservingStores')) {
                wps_ic_cache_integrations::wipeCriticalPreservingStores(WPS_IC_CRITICAL);
            } else {
                self::wipeCriticalKeepStores(WPS_IC_CRITICAL);
            }
            global $wpdb;
            $options_table = $wpdb->options;

            $wpdb->query("DELETE FROM $options_table
             WHERE option_name LIKE '_transient_wpc_critical_key_%'
             OR option_name LIKE '_transient_timeout_wpc_critical_key_%'
             OR option_name LIKE '_transient_wpc_critical_uuid_%'
             OR option_name LIKE '_transient_timeout_wpc_critical_uuid_%'
             OR option_name LIKE '_transient_wpc_critical_ajax_%'
             OR option_name LIKE '_transient_timeout_wpc_critical_ajax_%'
             OR option_name LIKE '_transient_wpc_push_nope_%'
             OR option_name LIKE '_transient_timeout_wpc_push_nope_%'
             OR option_name LIKE '_transient_wpc_push_domain_%'
             OR option_name LIKE '_transient_timeout_wpc_push_domain_%'");

            if (function_exists('wpc_land_cooldown_clear')) { wpc_land_cooldown_clear('all'); }

            return;
        }

        if ($post_id != 0) {
            $url = get_permalink($post_id);
        } else {
            $url = home_url();
        }

        $urlKey = $this->url_key_class->setup($url);

        if (class_exists('wps_ic_cache_integrations') && method_exists('wps_ic_cache_integrations', 'removeFiles')) {
            wps_ic_cache_integrations::removeFiles(WPS_IC_CRITICAL . $urlKey);
        } else {
            self::removeDirectory(WPS_IC_CRITICAL . $urlKey);
        }

        if (function_exists('wpc_land_cooldown_clear')) { wpc_land_cooldown_clear($urlKey); }

        delete_transient('wpc_critical_key_' . $urlKey);
        delete_transient('wpc_critical_uuid_' . $urlKey);
    }

    public function recursiveDelete($folder)
    {
        wpc_fs_remove_tree($folder, true);
    }

    private function getAllHeaders()
    {
        $headers = array();
        foreach ($_SERVER as $name => $value) {
            if (substr($name, 0, 5) == 'HTTP_') {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))));
                $headers[$name] = $value;
            } elseif ($name == 'CONTENT_TYPE' || $name == 'CONTENT_LENGTH') {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', $name))));
                $headers[$name] = $value;
            }
        }
        return $headers;
    }

}

if (function_exists('add_action')) {
    foreach (['wpc-excludes', 'wpc-url-excludes'] as $wpc_excluded_mirror_option) {
        add_action('update_option_' . $wpc_excluded_mirror_option, function ($old, $new) use ($wpc_excluded_mirror_option) {
            wps_cacheHtml::retireExcludedOnUpdate($wpc_excluded_mirror_option, $old, $new);
        }, 10, 2);
        add_action('add_option_' . $wpc_excluded_mirror_option, function ($option, $value) use ($wpc_excluded_mirror_option) {
            wps_cacheHtml::retireExcludedOnAdd($wpc_excluded_mirror_option, $value);
        }, 10, 2);
    }
    unset($wpc_excluded_mirror_option);
    add_action('wpc_excluded_retire_continue', ['wps_cacheHtml', 'retireExcludedContinue']);
}

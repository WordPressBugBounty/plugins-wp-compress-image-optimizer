<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-delivery-verify.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('wpc_dv_triggers')) {
    function wpc_dv_triggers()
    {
        return ['connect', 'cname', 'version', 'retry'];
    }

    function wpc_dv_gap_seconds($trigger)
    {
        return 600;
    }

    function wpc_dv_site_connected()
    {
        if (!function_exists('get_option') || !defined('WPS_IC_OPTIONS')) {
            return false;
        }
        $options = get_option(WPS_IC_OPTIONS);
        return is_array($options) && !empty($options['api_key']);
    }

    function wpc_dv_ext_of($url)
    {
        $url = (string) $url;
        if (preg_match('#/u:(https?://[^\s"\']+)#i', $url, $inner)) {
            $url = $inner[1];
        }
        $path = (string) parse_url($url, PHP_URL_PATH);
        $dot = strrpos($path, '.');
        return $dot === false ? '' : strtolower(substr($path, $dot + 1));
    }

    function wpc_dv_attr($tag, $names)
    {
        $found = [];
        if (preg_match_all('/\s([a-z][a-z0-9_:-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', (string) $tag, $all, PREG_SET_ORDER)) {
            foreach ($all as $one) {
                $name = strtolower($one[1]);
                if (in_array($name, $names, true) && !isset($found[$name])) {
                    $found[$name] = html_entity_decode(isset($one[3]) && $one[3] !== '' ? $one[3] : $one[2], ENT_QUOTES);
                }
            }
        }
        return $found;
    }

    function wpc_dv_urls($text)
    {
        return preg_match_all('#https?://[^\s"\'<>,]+#i', (string) $text, $all) ? $all[0] : [];
    }

    function wpc_dv_blocks($html, $limit = 2000)
    {
        $html = (string) $html;
        $body = stripos($html, '<body') !== false ? substr($html, stripos($html, '<body')) : $html;
        $body = (string) preg_replace('#<(script|style|noscript|template)\b[^>]*>.*?</\1>#is', ' ', $body);
        $blocks = [];
        if (preg_match_all('#<picture\b[^>]*>.*?</picture>#is', $body, $pictures)) {
            foreach ($pictures[0] as $picture) {
                $blocks[] = $picture;
            }
            $body = (string) preg_replace('#<picture\b[^>]*>.*?</picture>#is', ' ', $body);
        }
        if (preg_match_all('#' . wps_rewriteLogic::IMG_TAG . '#i', $body, $images)) {
            foreach ($images[0] as $image) {
                $blocks[] = $image;
            }
        }
        return array_slice($blocks, 0, $limit);
    }

    function wpc_dv_inspect_block($block, array $x)
    {
        $uploads = isset($x['uploads']) && $x['uploads'] !== '' ? (string) $x['uploads'] : '/wp-content/uploads/';
        $zone = isset($x['cdn_host']) ? strtolower((string) $x['cdn_host']) : '';
        $img = preg_match('#' . wps_rewriteLogic::IMG_TAG . '#i', $block, $tag) ? $tag[0] : $block;
        $attrs = wpc_dv_attr($img, ['src', 'data-src', 'data-lazy-src', 'data-wpc-qw-src', 'data-wpc-fb', 'srcset', 'data-srcset', 'data-wpc-qw-srcset']);
        $origin = '';
        foreach (['data-wpc-fb', 'src', 'data-src', 'data-lazy-src', 'data-wpc-qw-src', 'srcset', 'data-srcset', 'data-wpc-qw-srcset'] as $name) {
            if (empty($attrs[$name]) || strpos($attrs[$name], 'data:') === 0) {
                continue;
            }
            $urls = wpc_dv_urls($attrs[$name]);
            if ($urls && strpos($urls[0], $uploads) !== false) {
                $origin = $urls[0];
                break;
            }
        }
        if ($origin === '') {
            return null;
        }
        $ext = wpc_dv_ext_of($origin);
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }
        if (!in_array($ext, ['jpg', 'png', 'gif', 'webp'], true)) {
            return null;
        }
        $zoned = false;
        $avif = stripos($block, 'type="image/avif"') !== false || stripos($block, "type='image/avif'") !== false;
        $webp = stripos($block, 'type="image/webp"') !== false || stripos($block, "type='image/webp'") !== false || strpos($block, '/wp:1/') !== false;
        foreach (wpc_dv_urls($block) as $url) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if ($host !== '' && (($zone !== '' && $host === $zone) || preg_match('/\.zapwp\.(?:com|net)$/', $host))) {
                $zoned = true;
            }
            $urlExt = wpc_dv_ext_of($url);
            if ($urlExt === 'avif') {
                $avif = true;
            } elseif ($urlExt === 'webp' && $ext !== 'webp') {
                $webp = true;
            }
        }
        return ['ext' => $ext, 'origin' => $origin, 'zoned' => $zoned, 'avif' => $avif, 'webp' => $webp];
    }

    function wpc_dv_ext_label($ext)
    {
        return $ext === 'webp' ? 'WebP' : strtoupper((string) $ext);
    }

    function wpc_dv_classify($html, array $x)
    {
        $html = (string) $html;
        $x += ['cdn' => false, 'local' => false, 'crit' => false, 'cdn_host' => '', 'uploads' => '', 'format_off' => [], 'fresh' => false,
            'safe_mode' => '', 'variant_exists' => null, 'depends' => []];
        $result = ['status' => 'ok', 'reason' => '', 'gaps' => [], 'pending' => [], 'facts' => [], 'depends' => $x['depends']];
        if (stripos($html, '</html>') === false) {
            $result['status'] = 'inconclusive';
            $result['reason'] = 'incomplete';
            return $result;
        }
        if (!preg_match('/<!-- wpc \S+ r:\d+/', $html)) {
            $result['status'] = 'gap';
            $result['facts']['marker'] = 0;
            $result['gaps'][] = ['id' => 'pipeline', 'text' => $x['safe_mode'] !== ''
                ? 'Optimization is paused (safe mode), so the home page is served exactly as WordPress built it.'
                : 'The home page was served without optimization: the processing marker is missing from its source.'];
            return $result;
        }
        $result['facts']['marker'] = 1;

        $total = 0;
        $zoned = 0;
        $avif = 0;
        $webp = 0;
        $byExt = [];
        $ignored = [];
        foreach (wpc_dv_blocks($html) as $block) {
            $one = wpc_dv_inspect_block($block, $x);
            if ($one === null) {
                continue;
            }
            $total++;
            $zoned += $one['zoned'] ? 1 : 0;
            $avif += $one['avif'] ? 1 : 0;
            $webp += $one['webp'] ? 1 : 0;
            $ext = $one['ext'];
            if (!isset($byExt[$ext])) {
                $byExt[$ext] = ['total' => 0, 'unprocessed' => 0];
            }
            $byExt[$ext]['total']++;
            $processed = $one['zoned'] || $one['avif'] || $one['webp'] || $ext === 'webp';
            if (!$processed) {
                $byExt[$ext]['unprocessed']++;
                if (($x['cdn'] || $x['local']) && is_callable($x['variant_exists']) && count($ignored) < 12) {
                    $siblings = call_user_func($x['variant_exists'], $one['origin']);
                    if (!empty($siblings)) {
                        $ignored[$one['origin']] = 1;
                    }
                }
            }
        }
        $unprocessed = [];
        foreach ($byExt as $ext => $row) {
            if ($row['unprocessed'] > 0) {
                $unprocessed[$ext] = $row['unprocessed'];
            }
        }
        $result['facts'] += ['images' => $total, 'zoned' => $zoned, 'avif' => $avif, 'webp' => $webp, 'unprocessed' => $unprocessed];

        $found = [];
        if ($x['cdn']) {
            foreach ($byExt as $ext => $row) {
                if ($row['unprocessed'] >= 2 && $row['unprocessed'] * 2 >= $row['total']) {
                    $label = wpc_dv_ext_label($ext);
                    $text = sprintf('%1$s images are not converted: %2$d of %3$d %1$ss served as %1$s.', $label, $row['unprocessed'], $row['total']);
                    if (!empty($x['format_off'][$ext])) {
                        $text .= ' The ' . $label . ' delivery setting is off.';
                    }
                    $found[] = ['id' => 'ext-' . $ext, 'text' => $text];
                }
            }
        }
        if ($x['cdn'] && $total >= 2 && $zoned * 2 < $total && !$found) {
            $found[] = ['id' => 'cdn', 'text' => 'Images are not served from the CDN: ' . $zoned . ' of ' . $total . ' images on the home page use it.'];
        }
        $settling = [];
        if ($x['crit'] && !preg_match('#<style[^>]*id=["\']wpc-critical-css["\'][^>]*>\s*[^\s<]#i', $html)) {
            $state = preg_match('/<!-- wpc \S+ r:\d+[^>]*? cs:(\S+)/', $html, $cs) ? $cs[1] : '';
            if (!in_array($state, ['x', 'u', 'p'], true)) {
                $found[] = ['id' => 'crit', 'text' => 'Critical CSS is not on the home page, so its styles load as full stylesheets.'];
            }
        }
        $kept = [];
        foreach ($found as $gap) {
            if ($x['fresh']) {
                $settling[] = $gap;
            } else {
                $kept[] = $gap;
            }
        }
        $found = $kept;
        if ($ignored) {
            $found[] = ['id' => 'variants', 'text' => 'Optimized copies exist on disk but the page does not use them: ' . count($ignored) . ' image' . (count($ignored) === 1 ? '' : 's') . ' still served as the original file.'];
        }
        $result['gaps'] = $found;
        $result['pending'] = $settling;
        if ($found) {
            $result['status'] = 'gap';
        } elseif ($settling) {
            $result['status'] = 'inconclusive';
            $result['reason'] = 'settling';
        }
        return $result;
    }

    function wpc_dv_verdict_of_answer($code, $head, $body, $complete)
    {
        if (function_exists('wpc_selfcheck_verdict')) {
            list($verdict, $reason) = wpc_selfcheck_verdict($code, $head, $body, $complete);
            return $verdict === 'ok' ? ['ok', ''] : ['inconclusive', $verdict === 'fail' ? 'site-answer' : $reason];
        }
        if ((int) $code === 0) {
            return ['inconclusive', 'no-response'];
        }
        if ((int) $code !== 200) {
            return ['inconclusive', 'http-' . (int) $code];
        }
        if (preg_match('/^cf-mitigated:/im', (string) $head) || preg_match('/Just a moment|cf-chl|Attention Required/i', (string) $body)) {
            return ['inconclusive', 'challenge'];
        }
        return stripos((string) $body, '</html>') !== false ? ['ok', ''] : ['inconclusive', 'incomplete'];
    }

    function wpc_dv_expectations()
    {
        $s = defined('WPS_IC_SETTINGS') ? get_option(WPS_IC_SETTINGS) : [];
        $s = is_array($s) ? $s : [];
        $plan = class_exists('wps_ic_plan');
        $lite = $plan && wps_ic_plan::is_lite();
        $images = !$lite && (!$plan || wps_ic_plan::allows('images'));
        $host = function_exists('wpc_cdn_host') ? (string) wpc_cdn_host() : '';
        $suppressed = function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed();
        $live = isset($s['live-cdn']) && (string) $s['live-cdn'] === '1';
        $on = class_exists('WPC_Negotiated_Delivery')
            ? WPC_Negotiated_Delivery::cdn_images_enabled($s)
            : (isset($s['serve']['jpg']) && (string) $s['serve']['jpg'] === '1');
        $cdn = $images && $live && $host !== '' && !$suppressed && $on;
        $ceiling = class_exists('WPC_Delivery_Resolver') ? WPC_Delivery_Resolver::effective_ceiling($s) : 'off';
        $local = $images && !$cdn && $ceiling !== 'off' && (!$live || $suppressed);
        $crit = !$lite && (!$plan || wps_ic_plan::allows('crit')) && (function_exists('wpc_crit_setting_on') ? wpc_crit_setting_on($s) : (isset($s['critical']['css']) && (string) $s['critical']['css'] === '1'));
        $off = [];
        if ($cdn) {
            foreach (['jpg', 'png', 'gif'] as $ext) {
                if (class_exists('WPC_Negotiated_Delivery') ? !WPC_Negotiated_Delivery::cdn_format_enabled($ext, $s) : (isset($s['serve'][$ext]) && (string) $s['serve'][$ext] !== '1')) {
                    $off[$ext] = true;
                }
            }
        }
        $depends = [];
        if ($cdn) {
            $depends[] = 'Live CDN';
            $depends[] = 'Image delivery (JPG, PNG, GIF)';
        }
        if ($local) {
            $depends[] = 'Next-gen image format';
        }
        if ($crit) {
            $depends[] = 'Critical CSS';
        }
        $upload = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        $uploadsPath = !empty($upload['baseurl']) ? (string) parse_url((string) $upload['baseurl'], PHP_URL_PATH) : '';
        return [
            'cdn' => $cdn, 'local' => $local, 'crit' => $crit, 'cdn_host' => $host, 'format_off' => $off, 'depends' => $depends,
            'uploads' => $uploadsPath !== '' ? rtrim($uploadsPath, '/') . '/' : '',
            'safe_mode' => function_exists('wpc_safe_mode_source') ? (string) wpc_safe_mode_source() : '',
            'variant_exists' => 'wpc_dv_variant_on_disk',
        ];
    }

    function wpc_dv_variant_on_disk($originUrl)
    {
        $upload = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        if (empty($upload['baseurl']) || empty($upload['basedir'])) {
            return false;
        }
        $url = preg_match('#/u:(https?://[^\s"\']+)#i', (string) $originUrl, $inner) ? $inner[1] : (string) $originUrl;
        $relative = wpc_uploads_rel((string) parse_url($url, PHP_URL_PATH));
        if ($relative === '') {
            return false;
        }
        $decoded = rawurldecode($relative);
        if ($decoded === '' || strpos($decoded, "\0") !== false || wpc_path_has_dot_segment($decoded)) {
            return false;
        }
        $relative = '/' . $decoded;
        $stem = (string) preg_replace('/\.[A-Za-z0-9]+$/', '', $relative);
        foreach (['.avif', '.webp'] as $suffix) {
            if (@file_exists(rtrim((string) $upload['basedir'], '/') . $stem . $suffix)) {
                return true;
            }
        }
        return false;
    }

    function wpc_dv_fetch($publicOnly = false)
    {
        $none = ['code' => 0, 'head' => '', 'body' => '', 'complete' => 0, 'rung' => '', 'tries' => ''];
        if (!function_exists('home_url') || !function_exists('wpc_loopback_send') || !function_exists('wpc_loopback_target')) {
            return $none + ['no_target' => 1];
        }
        $url = add_query_arg('wpcnc', time(), home_url('/'));
        $target = wpc_loopback_target($url);
        if (!$target) {
            return $none + ['no_target' => 1];
        }
        $headers = [
            'User-Agent'      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0 Safari/537.36 wpc-delivery-verify',
            'Accept'          => 'text/html',
            'Accept-Encoding' => 'identity',
            'Cache-Control'   => 'no-cache',
        ];
        if (function_exists('wpc_warm_header_for')) {
            $headers['X-WPC-Diag'] = wpc_warm_header_for($url, 'diag');
        }
        $sent = wpc_loopback_send($target, $headers, 4194304, true, false, (bool) $publicOnly);
        return $sent + $none;
    }

    function wpc_dv_judge(array $answer, array $x)
    {
        if (!empty($answer['no_target'])) {
            return ['status' => 'inconclusive', 'reason' => 'no-target', 'gaps' => [], 'pending' => [], 'facts' => [], 'depends' => $x['depends']];
        }
        list($verdict, $reason) = wpc_dv_verdict_of_answer($answer['code'], $answer['head'], $answer['body'], $answer['complete']);
        if ($verdict !== 'ok') {
            return ['status' => 'inconclusive', 'reason' => $reason, 'gaps' => [], 'pending' => [], 'facts' => ['http' => (int) $answer['code']], 'depends' => $x['depends']];
        }
        $result = wpc_dv_classify($answer['body'], $x);
        $result['facts']['http'] = (int) $answer['code'];
        return $result;
    }

    function wpc_dv_marker_unconfirmed(array $result, $rung, array $x)
    {
        if ($result['status'] !== 'gap' || !isset($result['facts']['marker']) || (int) $result['facts']['marker'] !== 0) {
            return false;
        }
        if (isset($x['safe_mode']) && (string) $x['safe_mode'] !== '') {
            return false;
        }
        $host = function_exists('home_url') ? (string) parse_url(home_url('/'), PHP_URL_HOST) : '';
        return (string) $rung !== '' && $host !== '' && strtolower((string) $rung) !== strtolower($host);
    }

    function wpc_dv_publish(array $stored)
    {
        if (function_exists('wpc_clear_state_notice')) {
            wpc_clear_state_notice('delivery_verify');
        }
    }

    function wpc_dv_summary()
    {
        $stored = function_exists('get_option') ? get_option('wpc_dv_result') : false;
        if (!is_array($stored) || empty($stored['at'])) {
            return [];
        }
        $ids = [];
        foreach ((array) (isset($stored['gaps']) ? $stored['gaps'] : []) as $gap) {
            if (is_array($gap) && isset($gap['id'])) {
                $ids[] = (string) $gap['id'];
            }
        }
        $facts = isset($stored['facts']) && is_array($stored['facts']) ? $stored['facts'] : [];
        return [
            'status' => isset($stored['status']) ? (string) $stored['status'] : '', 'reason' => isset($stored['reason']) ? (string) $stored['reason'] : '',
            'gaps' => $ids, 'at' => (int) $stored['at'], 'trigger' => isset($stored['trigger']) ? (string) $stored['trigger'] : '',
            'ver' => isset($stored['ver']) ? (string) $stored['ver'] : '', 'public' => !empty($facts['public']) ? 1 : 0,
            'images' => isset($facts['images']) ? (int) $facts['images'] : 0,
        ];
    }

    function wpc_dv_run($trigger, $attempt = 0)
    {
        if (!in_array($trigger, wpc_dv_triggers(), true) || !wpc_dv_site_connected()) {
            return null;
        }
        $last = (int) get_option('wpc_dv_run_at', 0);
        if ($last > 0 && time() - $last < wpc_dv_gap_seconds($trigger) - 5) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('delivery-verify', '', '', ['status' => 'skipped', 'trigger' => $trigger, 'ago' => time() - $last]);
            }
            return null;
        }
        update_option('wpc_dv_run_at', time(), false);
        $started = microtime(true);
        $x = wpc_dv_expectations();
        $x['fresh'] = in_array($trigger, ['connect', 'cname'], true) && (int) $attempt === 0;
        $answer = wpc_dv_fetch();
        $result = wpc_dv_judge($answer, $x);
        $rung = isset($answer['rung']) ? (string) $answer['rung'] : '';
        $viaPublic = 0;
        if (wpc_dv_marker_unconfirmed($result, $rung, $x)) {
            $answer = wpc_dv_fetch(true);
            $result = wpc_dv_judge($answer, $x);
            $rung = isset($answer['rung']) ? (string) $answer['rung'] : '';
            $viaPublic = 1;
        }
        $result['facts']['public'] = $viaPublic;
        $stored = [
            'v' => 1, 'at' => time(), 'status' => $result['status'], 'reason' => $result['reason'], 'gaps' => $result['gaps'],
            'pending' => $result['pending'], 'facts' => $result['facts'], 'depends' => $result['depends'],
            'trigger' => $trigger, 'attempt' => (int) $attempt, 'ver' => defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '',
        ];
        update_option('wpc_dv_result', $stored, false);
        if (function_exists('wpc_cache_first_log')) {
            $ids = [];
            foreach (array_merge($result['gaps'], $result['pending']) as $gap) {
                $ids[] = $gap['id'];
            }
            wpc_cache_first_log('delivery-verify', '', '', [
                'status' => $result['status'], 'reason' => $result['reason'], 'gaps' => implode(',', $ids), 'trigger' => $trigger,
                'attempt' => (int) $attempt, 'http' => isset($result['facts']['http']) ? $result['facts']['http'] : 0, 'rung' => $rung, 'public' => $viaPublic,
                'images' => isset($result['facts']['images']) ? $result['facts']['images'] : 0, 'ms' => (int) round((microtime(true) - $started) * 1000),
            ]);
        }
        wpc_dv_publish($stored);
        if ($result['reason'] === 'settling' && (int) $attempt === 0) {
            wpc_dv_request('retry', 660, 1);
        }
        return $stored;
    }

    function wpc_dv_request($trigger, $delay = 0, $attempt = 0)
    {
        if (!in_array($trigger, wpc_dv_triggers(), true) || !function_exists('wp_schedule_single_event') || !wpc_dv_site_connected()) {
            return false;
        }
        if (wp_next_scheduled('wpc_delivery_verify_run')) {
            return true;
        }
        $when = max(time() + (int) $delay, (int) get_option('wpc_dv_run_at', 0) + wpc_dv_gap_seconds($trigger));
        update_option('wpc_dv_pending', ['trigger' => $trigger, 'attempt' => (int) $attempt], false);
        return (bool) wp_schedule_single_event($when, 'wpc_delivery_verify_run');
    }

    function wpc_dv_reads_cname()
    {
        if (!function_exists('wpc_cdn_custom_host_pick') || !function_exists('wpc_delivery_event_held') || !defined('WPS_IC_SETTINGS')) {
            return false;
        }
        $s = get_option(WPS_IC_SETTINGS);
        $inputs = null;
        return is_array($s) && isset($s['live-cdn']) && (string) $s['live-cdn'] === '1' && wpc_cdn_custom_host_pick($inputs) !== '';
    }

    function wpc_dv_cron()
    {
        $pending = get_option('wpc_dv_pending');
        $held = is_array($pending) ? (int) ($pending['held'] ?? 0) : 0;
        if (wpc_dv_reads_cname() && wpc_delivery_event_held('wpc_delivery_verify_run', $held)) {
            $pending = is_array($pending) ? $pending : ['trigger' => 'retry', 'attempt' => 0];
            unset($pending['held']);
            update_option('wpc_dv_pending', ['held' => $held + 1] + $pending, false);
            return;
        }
        if (function_exists('wpc_cdn_cname_probe_due')) {
            wpc_cdn_cname_probe_due();
        }
        delete_option('wpc_dv_pending');
        $pending = is_array($pending) ? $pending : [];
        wpc_dv_run(isset($pending['trigger']) ? (string) $pending['trigger'] : 'retry', isset($pending['attempt']) ? (int) $pending['attempt'] : 0);
    }

    if (function_exists('add_action')) {
        add_action('wpc_delivery_verify_run', 'wpc_dv_cron');
        add_action('update_option_wpc_connected_at', function ($old, $new) {
            wpc_dv_request('connect', 30);
        }, 10, 2);
        add_action('add_option_wpc_connected_at', function () {
            wpc_dv_request('connect', 30);
        }, 10, 0);
        add_action('update_option_wpc_cf_cname_verified', function ($old, $new) {
            if ((string) $new === '1' && (string) $old !== '1') {
                wpc_dv_request('cname', 30);
            }
        }, 10, 2);
        add_action('add_option_wpc_cf_cname_verified', function ($option, $value) {
            if ((string) $value === '1') {
                wpc_dv_request('cname', 30);
            }
        }, 10, 2);
        add_action('update_option_wpc_core_version', function ($old, $new) {
            if ((string) $old !== (string) $new) {
                wpc_dv_request('version', 60);
            }
        }, 10, 2);
    }
}

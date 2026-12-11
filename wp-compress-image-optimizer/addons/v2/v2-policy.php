<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-policy.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
include __DIR__ . '/../cache/wpc-shim.php';

if (!defined('ABSPATH')) {
    exit;
}

if (!is_file(__DIR__ . '/v2-service.php')) {
    if (function_exists('wpc_plugin_dependency_load')) {
        wpc_plugin_dependency_load('addons/v2/v2-service.php', 'callable', 'wpc_v2_orchestrator_url');
    }
    return;
}
include_once __DIR__ . '/v2-service.php';

if (!function_exists('wpc_policy_normalize')) {
    function wpc_policy_normalize($p)
    {
        if (!is_array($p)) {
            return null;
        }
        $out = [];
        if (isset($p['serve']) && in_array($p['serve'], ['edge', 'origin'], true)) {
            $out['serve'] = $p['serve'];
        }
        if (isset($p['land'])) {
            $l = $p['land'];
            if ($l === 'on' || $l === 'off') {
                $out['land'] = $l;
            } elseif (is_bool($l) || $l === 1 || $l === 0 || $l === '1' || $l === '0') {
                $out['land'] = ((bool) $l) ? 'on' : 'off';
            }
        }
        if (isset($p['scope']) && in_array($p['scope'], ['site', 'homepage'], true)) {
            $out['scope'] = $p['scope'];
        }
        if (isset($p['formats']) && in_array($p['formats'], ['webp', 'avif', 'off'], true)) {
            $out['formats'] = $p['formats'];
        }
        if (isset($p['pages']) && in_array($p['pages'], ['split', 'combined', 'auto'], true)) {
            $out['pages'] = $p['pages'];
            if (isset($p['pages_force']) && ($p['pages_force'] === true || $p['pages_force'] === 1 || $p['pages_force'] === '1')) {
                $out['pages_force'] = true;
            }
        }
        if (isset($p['budget']) && is_numeric($p['budget'])) {
            $out['budget'] = max(0, (int) $p['budget']);
        }
        if (isset($p['version']) && is_numeric($p['version'])) {
            $out['version'] = max(0, (int) $p['version']);
        }
        $cohorts = [];
        foreach ($p as $k => $v) {
            if (!is_string($k) || !preg_match('/^[a-z][a-z0-9_]{0,39}$/', $k) || in_array($k, wpc_policy_reserved_keys(), true)) {
                continue;
            }
            if ($k === 'tls_verify' && $v === false) {
                continue;
            }
            if (is_array($v) && count($v) === 1 && isset($v['trial_until']) && is_int($v['trial_until']) && $v['trial_until'] > 0) {
                $out['trial_until'][$k] = $v['trial_until'];
                $cohorts[$k] = 1;
                continue;
            }
            if ($v === 1 || $v === 0 || $v === true || $v === false || $v === '1' || $v === '0') {
                $cohorts[$k] = ($v === 1 || $v === true || $v === '1') ? 1 : 0;
            }
        }
        if (!empty($cohorts)) {
            $out['cohorts'] = $cohorts;
        }
        if (array_key_exists('wpc_levers', $p)) {
            $levers = wpc_policy_levers_normalize($p['wpc_levers']);
            if ($levers !== null) {
                $out['wpc_levers'] = $levers;
            }
        }
        if (array_key_exists('wpc_lists', $p)) {
            $lists = wpc_policy_lists_normalize($p['wpc_lists']);
            if ($lists !== []) {
                $out['wpc_lists'] = $lists;
            }
        }
        if (isset($p['wpc_trial']) && is_array($p['wpc_trial'])) {
            $of = isset($p['wpc_trial']['of']) && is_numeric($p['wpc_trial']['of']) ? max(0, (int) $p['wpc_trial']['of']) : 0;
            $step = isset($p['wpc_trial']['step']) && is_numeric($p['wpc_trial']['step']) ? max(0, (int) $p['wpc_trial']['step']) : 0;
            if ($of > 0 && $step > 0) {
                $out['wpc_trial'] = [
                    'step'       => min($step, $of),
                    'of'         => $of,
                    'started_at' => isset($p['wpc_trial']['started_at']) && is_numeric($p['wpc_trial']['started_at']) ? max(0, (int) $p['wpc_trial']['started_at']) : 0,
                ];
            }
        }
        if (isset($p['pull_poll_s']) && is_numeric($p['pull_poll_s']) && (int) $p['pull_poll_s'] > 0) {
            $out['pull_poll_s'] = min(3600, max(60, (int) $p['pull_poll_s']));
        }
        if (array_key_exists('plan_kill', $p)) {
            $out['plan_kill'] = wpc_plan_kill_normalize($p['plan_kill']);
        }
        if (array_key_exists('kid_revoked', $p) && class_exists('wps_ic_plan_envelope')) {
            $kids = wps_ic_plan_envelope::kidList($p['kid_revoked']);
            if ($kids !== null && $kids !== []) {
                $out['kid_revoked'] = $kids;
            }
        }
        return $out;
    }
}

if (!function_exists('wpc_policy_reserved_keys')) {
    function wpc_policy_reserved_keys()
    {
        return ['serve', 'land', 'scope', 'formats', 'budget', 'version', 'source', 'received_at', 'cohorts', 'wpc_levers', 'wpc_lists', 'wpc_trial', 'wins', 'pull_poll_s', 'pages', 'pages_force', 'trial_until'];
    }
}

if (!function_exists('wpc_policy_pull_poll_s')) {
    function wpc_policy_pull_poll_s()
    {
        if (!function_exists('wpc_policy_get') || !apply_filters('wpc_pull_poll', true)) {
            return 0;
        }
        $s = wpc_policy_get('pull_poll_s', 0);
        return is_numeric($s) && (int) $s > 0 ? min(3600, max(60, (int) $s)) : 0;
    }

    function wpc_pull_poll_refresh()
    {
        return function_exists('wpc_pull_poll_sync') ? wpc_pull_poll_sync(wpc_policy_pull_poll_s()) : false;
    }
}

if (!function_exists('wpc_policy_wins_normalize')) {
    function wpc_policy_wins_normalize($wins)
    {
        if (!is_array($wins) || ($wins['metric'] ?? null) !== 'psi_mobile_median3'
            || !in_array($wins['parity'] ?? null, ['pass', 'fail', 'unknown'], true)) {
            return null;
        }
        $out = ['metric' => $wins['metric']];
        foreach (['off' => 100, 'on' => 100, 'days' => 365, 'checked_at' => current_time('timestamp', true)] as $key => $max) {
            $value = $wins[$key] ?? null;
            if (!is_int($value) || $value < ($key === 'checked_at' ? 1 : 0) || $value > $max) {
                return null;
            }
            $out[$key] = $value;
        }
        $out['parity'] = $wins['parity'];
        return $out;
    }
}

if (!function_exists('wpc_policy_lists_allowed')) {

    function wpc_policy_lists_allowed()
    {
        return [
            'cdn_dirs'         => ['kind' => 'path', 'cohort' => 'cdn_directories'],
            'crit_personal_paths' => ['kind' => 'path', 'cohort' => 'crit_personal_paths'],
            'cache_force_dncp_urls' => ['kind' => 'url', 'cohort' => 'cache_force_dncp'],
            'slider_first_url' => ['kind' => 'url', 'cohort' => 'slider_lcp'],
            'img_extra_ext'    => ['kind' => 'extension', 'cohort' => 'img_extra_ext'],
            'ad_delay_hosts'   => ['kind' => 'host', 'cohort' => 'ads_after_lcp'],
            'third_party_keep_hosts' => ['kind' => 'host', 'cohort' => 'after_lcp_third_party'],
            'interaction_ids'     => ['kind' => 'script_id', 'cohort' => 'after_lcp_on_interaction'],
            'keep_eager_ids'      => ['kind' => 'script_id', 'cohort' => 'element_keep_eager'],
            'no_picture_wrap_sel' => ['kind' => 'selector', 'cohort' => 'element_no_picture_wrap'],
            'no_lazy_sel'         => ['kind' => 'selector', 'cohort' => 'element_no_lazy'],
        ];
    }
}

if (!function_exists('wpc_policy_list_hosts')) {

    function wpc_policy_list_hosts()
    {
        $home = function_exists('home_url') ? strtolower((string) wp_parse_url((string) home_url(), PHP_URL_HOST)) : '';
        $zones = [];
        $raws = [function_exists('wpc_cdn_host') ? (string) wpc_cdn_host() : '', function_exists('get_option') ? (string) get_option('ic_cdn_zone_name') : ''];
        foreach ($raws as $raw) {
            $host = strtolower(preg_replace('#/.*$#', '', trim($raw)));
            if ($host !== '' && !in_array($host, $zones, true)) {
                $zones[] = $host;
            }
        }
        return [preg_replace('/^www\./', '', $home), $zones];
    }
}

if (!function_exists('wpc_policy_host_entry_ok')) {

    function wpc_policy_host_entry_ok($entry)
    {
        $refuse = static function ($why) use ($entry) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('policy-host-refused', is_string($entry) ? substr($entry, 0, 60) : '', '', ['why' => $why]);
            }
            return false;
        };
        if (!is_string($entry) || $entry === '' || strlen($entry) > 253) {
            return $refuse('form');
        }
        $labels = explode('.', $entry);
        if (count($labels) < 2 || preg_match('/\A[A-Za-z]{2,63}\z/', $labels[count($labels) - 1]) !== 1) {
            return $refuse('form');
        }
        foreach ($labels as $label) {
            if (preg_match('/\A[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\z/', $label) !== 1) {
                return $refuse('form');
            }
        }
        $entry = strtolower($entry);
        $labels = explode('.', (string) preg_replace('/^www\./', '', $entry));
        if (count($labels) < 2 || count($labels) === 2 && strlen($labels[1]) === 2 && in_array($labels[0], ['co', 'com', 'org', 'net', 'gov', 'edu', 'ac', 'or', 'ne', 'go', 'mil', 'nom', 'sch', 'ltd', 'plc', 'me', 'info', 'biz'], true)) {
            return $refuse('suffix');
        }
        list($home, $zones) = wpc_policy_list_hosts();
        foreach (array_merge([$home], $zones) as $own) {
            if ($own !== '' && wpc_policy_host_listed('https://' . $own . '/', [$entry])) {
                return $refuse('own-host');
            }
        }
        return true;
    }
}

if (!function_exists('wpc_policy_host_listed')) {

    function wpc_policy_host_listed($url, array $hosts)
    {
        $url = trim((string) $url);
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }
        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), ['http', 'https'], true))) {
            return false;
        }
        $host = preg_replace('/^www\./', '', rtrim(strtolower((string) $parts['host']), '.'));
        foreach ($hosts as $listed) {
            $listed = preg_replace('/^www\./', '', strtolower((string) $listed));
            if ($listed !== '' && ($host === $listed || substr($host, -(strlen($listed) + 1)) === '.' . $listed)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('wpc_policy_list_entry_ok')) {

    function wpc_policy_list_entry_ok($key, $entry)
    {
        $allowed = wpc_policy_lists_allowed();
        if (!isset($allowed[$key]) || !is_string($entry) || $entry === '' || strlen($entry) > 300) {
            return false;
        }
        if ($allowed[$key]['kind'] === 'extension') {
            return in_array($entry, ['avif', 'webp', 'jpg', 'jpeg', 'png', 'gif', 'svg', 'ico', 'bmp'], true);
        }
        if ($allowed[$key]['kind'] === 'host') {
            return wpc_policy_host_entry_ok($entry);
        }
        if ($allowed[$key]['kind'] === 'script_id') {
            return preg_match('/\A(?:[A-Za-z0-9_-]{1,80}|inline:[0-9a-f]{16})\z/', $entry) === 1;
        }
        if ($allowed[$key]['kind'] === 'selector') {
            return strlen($entry) <= 120 && preg_match('/\A(?:[a-z][a-z0-9]{0,31})?(?:#[A-Za-z_][A-Za-z0-9_-]{0,63})?(?:\.-?[A-Za-z_][A-Za-z0-9_-]{0,63}){0,3}\z/', $entry) === 1;
        }
        if ($allowed[$key]['kind'] === 'path') {
            if (preg_match('#^/?[A-Za-z0-9._~\-]+(?:/[A-Za-z0-9._~\-]+)*/?\z#', $entry) !== 1) {
                return false;
            }
            foreach (explode('/', trim($entry, '/')) as $segment) {
                if ($segment[0] === '.' || stripos($segment, 'wp-') === 0 || preg_match('/\.(?=[A-Za-z0-9]*[A-Za-z])[A-Za-z0-9]{1,10}\z/', $segment) === 1) {
                    return false;
                }
            }
            return true;
        }
        if (preg_match('/[\s"\'<>\x00-\x1f\x7f]/', $entry) === 1) {
            return false;
        }
        $parts = wp_parse_url($entry);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return false;
        }
        if (strtolower($parts['scheme']) === 'http' && function_exists('home_url') && strtolower((string) wp_parse_url((string) home_url(), PHP_URL_SCHEME)) === 'https') {
            return false;
        }
        $host = strtolower((string) $parts['host']);
        list($home, $zones) = wpc_policy_list_hosts();
        return ($home !== '' && preg_replace('/^www\./', '', $host) === $home) || in_array($host, $zones, true);
    }
}

if (!function_exists('wpc_policy_list_clean')) {

    function wpc_policy_list_clean($key, $entries)
    {
        $allowed = wpc_policy_lists_allowed();
        $key = (string) $key;
        $out = [];
        if (!isset($allowed[$key]) || !is_array($entries)) {
            return $out;
        }
        $cap = in_array($allowed[$key]['kind'], ['script_id', 'selector'], true) ? 32 : 8;
        foreach ($entries as $entry) {
            if (count($out) >= $cap) {
                break;
            }
            if (!wpc_policy_list_entry_ok($key, $entry)) {
                continue;
            }
            if ($allowed[$key]['kind'] === 'path') {
                $entry = trim($entry, '/');
            } elseif ($allowed[$key]['kind'] === 'host') {
                $entry = strtolower($entry);
            }
            if (!in_array($entry, $out, true)) {
                $out[] = $entry;
            }
        }
        if ($allowed[$key]['kind'] === 'path') {
            sort($out, SORT_STRING);
        }
        return $out;
    }
}

if (!function_exists('wpc_policy_lists_normalize')) {

    function wpc_policy_lists_normalize($raw)
    {
        $out = [];
        if (!is_array($raw)) {
            return $out;
        }
        foreach (array_keys(wpc_policy_lists_allowed()) as $key) {
            if (!isset($raw[$key])) {
                continue;
            }
            $kept = wpc_policy_list_clean($key, $raw[$key]);
            if ($kept !== []) {
                $out[$key] = $kept;
            }
        }
        return $out;
    }
}

if (!function_exists('wpc_policy_list')) {

    function wpc_policy_list($key)
    {
        $lists = wpc_policy_get('wpc_lists', null);
        $key = (string) $key;
        if (!is_array($lists) || !isset($lists[$key])) {
            return [];
        }
        return wpc_policy_list_clean($key, $lists[$key]);
    }
}

if (!function_exists('wpc_element_list')) {

    function wpc_element_list($key)
    {
        $allowed = wpc_policy_lists_allowed();
        $key = (string) $key;
        if (!isset($allowed[$key]) || !in_array($allowed[$key]['kind'], ['script_id', 'selector'], true)
            || wpc_policy_cohort($allowed[$key]['cohort']) !== 1 || apply_filters('wpc_element_rules', true) === false) {
            return [];
        }
        return wpc_policy_list($key);
    }
}

if (!function_exists('wpc_element_rules_state')) {

    function wpc_element_rules_state()
    {
        $out = ['kill_filter' => apply_filters('wpc_element_rules', true) === false ? 1 : 0];
        foreach (wpc_policy_lists_allowed() as $key => $def) {
            if (!in_array($def['kind'], ['script_id', 'selector'], true)) {
                continue;
            }
            $out[$key] = ['cohort' => $def['cohort'], 'on' => wpc_policy_cohort($def['cohort']), 'entries' => wpc_policy_list($key), 'acting' => wpc_element_list($key)];
        }
        return $out;
    }
}

if (!function_exists('wpc_image_extra_extensions')) {
    function wpc_image_extra_extensions()
    {
        return wpc_policy_cohort('img_extra_ext') === 1
            ? array_values(array_diff(wpc_policy_list('img_extra_ext'), ['jpg', 'jpeg', 'png', 'gif', 'svg', 'ico', 'webp'])) : [];
    }
}

if (!function_exists('wpc_image_extra_source')) {
    function wpc_image_extra_source($url)
    {
        $path = (string) wp_parse_url((string) $url, PHP_URL_PATH);
        return in_array(strtolower((string) pathinfo($path, PATHINFO_EXTENSION)), wpc_image_extra_extensions(), true);
    }
}

if (!function_exists('wpc_image_extension_pattern')) {
    function wpc_image_extension_pattern($base)
    {
        $extra = wpc_image_extra_extensions();
        return $base . ($extra === [] ? '' : '|' . implode('|', $extra));
    }
}

if (!function_exists('wpc_policy_lists_counts')) {

    function wpc_policy_lists_counts()
    {
        $counts = [];
        foreach (array_keys(wpc_policy_lists_allowed()) as $key) {
            $n = count(wpc_policy_list($key));
            if ($n > 0) {
                $counts[$key] = $n;
            }
        }
        return $counts;
    }
}

if (!function_exists('wpc_policy_lever_scalar')) {

    function wpc_policy_lever_scalar($value)
    {
        if (!is_scalar($value)) {
            return null;
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_string($value) && strlen($value) > 64) {
            return null;
        }
        return $value;
    }
}

if (!function_exists('wpc_policy_levers_normalize')) {
    function wpc_policy_levers_normalize($raw)
    {
        if (!is_array($raw) || empty($raw)) {
            return null;
        }
        $rev = isset($raw['rev']) && is_numeric($raw['rev']) ? max(0, (int) $raw['rev']) : 0;
        $src = isset($raw['levers']) && is_array($raw['levers']) ? $raw['levers'] : array_diff_key($raw, ['rev' => 1, 'scope' => 1, 'levers' => 1]);
        $levers = [];
        foreach ($src as $name => $value) {
            $name = is_string($name) ? strtolower($name) : '';
            if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $name)) {
                continue;
            }
            if (is_array($value)) {
                $byDevice = [];
                foreach ($value as $device => $one) {
                    $one = wpc_policy_lever_scalar($one);
                    if (is_string($device) && $one !== null) {
                        $byDevice[strtolower($device)] = $one;
                    }
                }
                $value = [];
                foreach (['mobile', 'desktop'] as $device) {
                    if (isset($byDevice[$device])) {
                        $value[$device] = $byDevice[$device];
                    }
                }
                if ($value === []) {
                    continue;
                }
            } else {
                $value = wpc_policy_lever_scalar($value);
                if ($value === null) {
                    continue;
                }
            }
            $levers[$name] = $value;
        }
        $scope = [];
        if (isset($raw['scope']) && is_array($raw['scope'])) {
            foreach ($raw['scope'] as $path) {
                if (is_string($path) && $path !== '' && strlen($path) <= 300) {
                    $scope[] = '/' . ltrim($path, '/');
                }
            }
        }
        return ['rev' => $rev, 'levers' => $levers, 'scope' => array_values(array_unique($scope))];
    }
}

if (!function_exists('wpc_policy_builtin_cohorts')) {
    function wpc_policy_builtin_cohorts()
    {
        return wpc_policy_builtin_cohorts_for_site();
    }
}

if (!function_exists('wpc_policy_effective_cohorts')) {
    function wpc_policy_effective_cohorts($stored, $builtin = [])
    {
        if (is_array($stored) && $stored !== []) {
            return isset($stored['cohorts']) && is_array($stored['cohorts']) ? wpc_policy_with_default_cohorts($stored['cohorts']) : [];
        }
        return is_array($builtin) && $builtin !== [] ? wpc_policy_with_default_cohorts($builtin) : [];
    }
}

if (!function_exists('wpc_policy')) {
    function wpc_policy($refresh = false, &$inputs = null)
    {
        return wpc_policy_snapshot($refresh, $inputs);
    }
}

if (!function_exists('wpc_policy_trial_pending')) {
    function wpc_policy_trial_pending(array $policy)
    {
        return function_exists('wpc_policy_trial_due') ? wpc_policy_trial_due($policy) : [];
    }
}

if (!function_exists('wpc_policy_get')) {
    function wpc_policy_get($key, $default = null, &$inputs = null)
    {
        $before = $inputs;
        $p = wpc_policy(false, $inputs);
        if ($key === 'cohorts') {
            $preview = wpc_policy_preview();
            $due = wpc_policy_trial_pending($p);
            if ($due !== [] && $preview === null && wpc_policy_trial_expire($p)) {
                $inputs = $before;
                $p = wpc_policy(false, $inputs);
                $due = [];
            }
            $cohorts = array_key_exists($key, $p) ? $p[$key] : $default;
            if ($due !== []) {
                $cohorts = array_replace((array) $cohorts, $due);
            }
            return $preview === null ? $cohorts : array_replace((array) $cohorts, $preview['cohorts']);
        }
        if ($key === 'serve' || $key === 'formats') {
            $preview = wpc_policy_preview();
            if (isset($preview[$key])) {
                if ($key === 'serve' && $preview[$key] === 'edge' && (wpc_policy_local($inputs)['serve'] ?? '') === 'origin') {
                    return 'origin';
                }
                return $preview[$key];
            }
        }
        return array_key_exists($key, $p) ? $p[$key] : $default;
    }
}

if (!function_exists('wpc_policy_serve')) {
    function wpc_policy_serve(&$inputs = null)
    {
        return (string) wpc_policy_get('serve', 'edge', $inputs);
    }
}

if (!function_exists('wpc_policy_land')) {
    function wpc_policy_land()
    {
        if (function_exists('wpc_cdn_drives_images') && !wpc_cdn_drives_images()) {
            return 'on';
        }
        return (string) wpc_policy_get('land', 'on');
    }
}

if (!function_exists('wpc_policy_formats')) {
    function wpc_policy_formats()
    {
        return (string) wpc_policy_get('formats', 'avif');
    }
}

if (!function_exists('wpc_policy_scope')) {
    function wpc_policy_scope()
    {
        return (string) wpc_policy_get('scope', 'site');
    }
}

if (!function_exists('wpc_policy_version')) {
    function wpc_policy_version()
    {
        $s = wpc_policy_stored();
        $version = $s['version'] ?? null;
        if (is_string($version) && ctype_digit($version)) {
            $digits = ltrim($version, '0');
            $version = (int) $digits;
            if ((string) $version !== $digits) {
                return 0;
            }
        }
        return is_int($version) && $version > 0 ? $version : 0;
    }
}

if (!function_exists('wpc_policy_ingest')) {
    function wpc_policy_ingest($rbody)
    {
        if (!is_array($rbody) || wpc_policy_preview() !== null) {
            return false;
        }
        if (function_exists('wpc_gen_repush_from_reply')) {
            wpc_gen_repush_from_reply($rbody);
        }
        $raw = null;
        if (isset($rbody['policy']) && is_array($rbody['policy'])) {
            $raw = $rbody['policy'];
        } elseif (!empty($rbody['zones']) && is_array($rbody['zones'])) {
            foreach ($rbody['zones'] as $rz) {
                if (is_array($rz) && isset($rz['policy']) && is_array($rz['policy'])) {
                    $raw = $rz['policy'];
                    break;
                }
            }
        }
        if ($raw === null) {
            return false;
        }
        $accepted = wpc_policy_accept($raw);
        $wins_applied = wpc_policy_wins_ingest($raw, $accepted);
        return $accepted || $wins_applied;
    }
}

if (!function_exists('wpc_policy_wins_stored')) {
    function wpc_policy_wins_stored()
    {
        return wpc_policy_wins_normalize(get_option('wpc_policy_wins', null));
    }
}

if (!function_exists('wpc_policy_wins_ingest')) {
    function wpc_policy_wins_ingest(array $raw, $accepted)
    {
        if (!$accepted && (wpc_policy_normalize($raw) !== [] || !(array_key_exists('wins', $raw) || $raw === []))) {
            return false;
        }
        $now = wpc_policy_wins_normalize($raw['wins'] ?? null);
        $stored = get_option('wpc_policy_wins', null);
        if ($now === null && $stored === null) {
            return false;
        }
        if ($now === null) {
            delete_option('wpc_policy_wins');
        } elseif ($stored !== $now) {
            update_option('wpc_policy_wins', $now, true);
        }
        if (function_exists('wpc_review_ask_sync')) {
            wpc_review_ask_sync($now);
        }
        return true;
    }
}

function wpc_policy_with_pages_lock(callable $run, $wait = 2)
{
    $network = is_multisite();
    $outer = $GLOBALS['wpc_settings_save_guard'] ?? false;
    $borrowed = !$network && wpc_settings_save_active() && is_resource($outer)
        && stream_get_meta_data($outer)['uri'] === wpc_settings_save_directory() . '/pages.lock';
    $name = $network ? 'policy-' . (int) get_current_blog_id() : 'pages';
    $guard = $borrowed ? $outer : wpc_settings_save_pages_acquire($unavailable, $wait, $name);
    try {
        if ($wait === 0 && (!$guard || !empty($unavailable))) {
            return false;
        }
        if (function_exists('wp_cache_delete')) {
            foreach ([WPC_POLICY_OPTION, 'alloptions', 'notoptions'] as $key) {
                wp_cache_delete($key, 'options');
            }
        }
        return $run(empty($unavailable) ? $guard : false);
    } finally {
        if ($guard && !$borrowed) {
            fclose($guard);
        }
    }
}

function wpc_policy_trial_expire($policy = null)
{
    $policy = $policy ?? wpc_policy();
    if (wpc_policy_trial_pending($policy) === [] || wpc_policy_preview() !== null) {
        return false;
    }
    return wpc_policy_with_pages_lock(static function ($guard) {
        if (!is_resource($guard)) {
            return false;
        }
        $stored = wpc_policy_stored();
        $due = is_array($stored) ? wpc_policy_trial_pending($stored) : [];
        if ($due === []) {
            wpc_policy(true);
            return true;
        }
        $stored['cohorts'] = array_replace($stored['cohorts'], $due);
        return wpc_policy_accept_locked($stored, $guard, true);
    }, 0);
}

function wpc_policy_replay_changed($was, $was_levers, $now, $now_levers)
{
    $before = ['cohorts' => $was, 'wpc_levers' => $was_levers];
    $after = ['cohorts' => $now, 'wpc_levers' => $now_levers];
    $scope = array_merge((array) ($was_levers['scope'] ?? []), (array) ($now_levers['scope'] ?? []));
    foreach (array_merge([null], array_map('wpc_lever_path_norm', $scope)) as $path) {
        foreach (['mobile', 'desktop'] as $device) {
            if (wpc_policy_replay_keep_typed_for($before, $path, $device) !== wpc_policy_replay_keep_typed_for($after, $path, $device)) {
                return true;
            }
        }
    }
    return false;
}

function wpc_policy_render_flip($guard, $was, $was_levers, $was_lists, $now, $now_levers, $now_lists, $was_written)
{
    $single_site = !is_multisite();
    $written = wpc_policy_stored();
    $replay = $single_site && wpc_policy_replay_changed($was_written, $was_levers, wpc_policy_with_default_cohorts(wpc_policy_effective_cohorts($written, wpc_policy_builtin_cohorts())),
        is_array($written) && isset($written['wpc_levers']) ? $written['wpc_levers'] : null);
    if (function_exists('wpc_delivery_config_version_flip')
        && ($replay || wpc_policy_render_part($was, $was_levers, $was_lists) !== wpc_policy_render_part($now, $now_levers, $now_lists))) {
        $hard = $single_site && ($replay || wpc_policy_cohort('render_flip_hard_purge') === 1);
        wpc_delivery_config_version_flip(true, $hard, true);
        if ($hard && is_resource($guard)) {
            wpc_settings_save_pages_cutoff($guard);
        }
    }
}

if (!function_exists('wpc_policy_accept')) {
    function wpc_policy_accept($raw)
    {
        if (wpc_policy_preview() !== null) {
            return false;
        }
        $new = wpc_policy_normalize($raw);
        if (!is_array($new) || empty($new)) {
            return false;
        }
        return wpc_policy_with_pages_lock(static function ($guard) use ($new) {
            return wpc_policy_accept_locked($new, $guard);
        });
    }

    function wpc_policy_pages_value()
    {
        $s = get_option(WPS_IC_SETTINGS, []);
        $v = is_array($s) && isset($s['combined-crit']) ? (string) $s['combined-crit'] : '';
        return $v === '1' ? 'combined' : ($v === '0' ? 'split' : 'auto');
    }

    function wpc_policy_pages_served()
    {
        if (!class_exists('wps_rewriteLogic') && defined('WPS_IC_DIR') && is_readable(WPS_IC_DIR . 'addons/cdn/rewriteLogic.php')) {
            include_once WPS_IC_DIR . 'addons/cdn/rewriteLogic.php';
        }
        if (!class_exists('wps_rewriteLogic')) {
            $v = wpc_policy_pages_value();
            return ['mode' => $v === 'combined' ? 'combined' : 'split', 'floor' => ''];
        }
        $floor = '';
        $s = get_option(WPS_IC_SETTINGS, []);
        $on = wps_rewriteLogic::wpc_combined_crit_on(is_array($s) ? $s : [], $floor);
        return ['mode' => $on ? 'combined' : 'split', 'floor' => (string) $floor];
    }

    function wpc_policy_pages_split_blocker()
    {
        $proof = function_exists('wpc_cf_devkey_proof') ? wpc_cf_devkey_proof() : ['ok' => false, 'why' => 'no-proof'];
        if (!empty($proof['ok'])) {
            return '';
        }
        $cf = get_option(defined('WPS_IC_CF') ? WPS_IC_CF : 'wps-ic-cf', []);
        if (is_array($cf) && !empty($cf['token']) && !empty($cf['zone'])) {
            return 'cf-html-cache:' . (string) $proof['why'];
        }
        if (function_exists('wpc_cf_fronted_html') && wpc_cf_fronted_html()) {
            return 'cf-fronted:' . (string) $proof['why'];
        }
        if (function_exists('wpc_foreign_device_blind_cache') && wpc_foreign_device_blind_cache()) {
            return 'foreign-blind';
        }
        return '';
    }

    function wpc_policy_pages_apply(array $new)
    {
        $map = ['split' => '0', 'combined' => '1', 'auto' => ''];
        if (!isset($new['pages']) || !isset($map[$new['pages']])) {
            return;
        }
        $want = (string) $new['pages'];
        $s = get_option(WPS_IC_SETTINGS, []);
        $s = is_array($s) ? $s : [];
        $from = wpc_policy_pages_value();
        $state = get_option('wpc_policy_pages', []);
        $state = is_array($state) ? $state : [];
        $why = '';
        $forced = !empty($new['pages_force']);
        $forceLive = $forced && ($state['forced'] ?? '') !== $want;
        if ($from !== $want) {
            if (isset($s['combined-crit']) && in_array((string) $s['combined-crit'], ['0', '1'], true)
                && !$forceLive && function_exists('wpc_setting_chosen') && wpc_setting_chosen('combined-crit')) {
                $why = 'owner-set';
            }
            if ($why === '' && $want === 'split') {
                $why = wpc_policy_pages_split_blocker();
            }
        }
        if ($why !== '') {
            if ((($state['refused'] ?? '') !== $why || ($state['asked'] ?? '') !== $want) && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('policy-pages-refused', '', '', ['from' => $from, 'to' => $want, 'why' => $why]);
            }
            update_option('wpc_policy_pages', ['asked' => $want, 'refused' => $why, 'forced' => $forced ? (string) ($state['forced'] ?? '') : '', 'at' => time()], false);
            return;
        }
        if ($from !== $want) {
            $s['combined-crit'] = $map[$want];
            if (function_exists('wpc_settings_written_as')) {
                wpc_settings_written_as('policy', function () use ($s) {
                    update_option(WPS_IC_SETTINGS, $s);
                });
            } else {
                update_option(WPS_IC_SETTINGS, $s);
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('policy-pages-applied', '', '', ['from' => $from, 'to' => $want, 'why' => $forceLive ? 'forced' : 'policy']);
            }
        }
        update_option('wpc_policy_pages', ['asked' => $want, 'refused' => '', 'forced' => $forced ? $want : '', 'at' => time()], false);
    }

    function wpc_policy_accept_locked(array $new, $guard, $expiring = false)
    {
        $old = wpc_policy_stored();
        $has_trial = !empty($new['trial_until']) || !empty($old['trial_until']);
        if ($has_trial && !is_resource($guard)) {
            return false;
        }
        if (is_array($old) && isset($old['version']) && isset($new['version']) && (int) $new['version'] < (int) $old['version']) {
            return false;
        }
        if (is_array($old) && isset($old['version']) && !isset($new['version'])) {
            $new['version'] = (int) $old['version'];
        }
        if (is_array($old) && isset($old['version']) && isset($new['version']) && (int) $new['version'] === (int) $old['version']) {
            $held = [];
            foreach (['serve', 'land', 'scope', 'formats'] as $k) {
                $was = array_key_exists($k, $old) ? $old[$k] : null;
                if (isset($new[$k]) && $new[$k] !== $was) {
                    $held[$k] = [$was, $new[$k]];
                }
                if ($was === null) {
                    unset($new[$k]);
                } else {
                    $new[$k] = $was;
                }
            }
            if (!empty($held) && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('policy-same-version', '', '', ['held' => $held, 'version' => (int) $old['version']]);
            }
        }
        if (is_array($old) && !empty($new['wpc_levers']['levers']) && isset($new['wpc_levers']['rev'], $old['wpc_levers']['rev'])
            && (int) $new['wpc_levers']['rev'] < (int) $old['wpc_levers']['rev']) {
            $new['wpc_levers'] = $old['wpc_levers'];
        }
        $was_kill = wpc_plan_kill_state($old);
        if (!isset($new['plan_kill'])) {
            if ($was_kill['held']) {
                $new['plan_kill'] = $old['plan_kill'];
            }
        } elseif ($was_kill['held'] && empty($new['plan_kill']['bad']) && (int) $new['plan_kill']['rev'] < $was_kill['rev']) {
            $new['plan_kill'] = $old['plan_kill'];
        }
        $due = wpc_policy_trial_pending($new);
        if ($due !== []) {
            $new['cohorts'] = array_replace($new['cohorts'], $due);
        }
        if (!$expiring) {
            $new['received_at'] = time();
        }
        $builtin_was = wpc_policy_builtin_cohorts();
        $was_written = wpc_policy_with_default_cohorts(wpc_policy_effective_cohorts($old, $builtin_was));
        $updated = update_option(WPC_POLICY_OPTION, $new, false);
        if (!$updated && $has_trial && $new !== $old) {
            return false;
        }
        wpc_policy(true);
        if (!$expiring) {
            wpc_policy_pages_apply($new);
            wpc_pull_poll_refresh();
            wpc_plan_kill_signal_prune();
        }
        if ($builtin_was !== []) {
            $now_fx = isset($new['cohorts']) ? $new['cohorts'] : [];
            wpc_policy_cohort_effects(array_merge($now_fx, $builtin_was), $now_fx);
        }
        wpc_policy_cohort_effects(is_array($old) && isset($old['cohorts']) ? $old['cohorts'] : [], isset($new['cohorts']) ? $new['cohorts'] : []);
        $changed = [];
        foreach (['serve', 'land', 'scope', 'formats'] as $k) {
            $was = is_array($old) && isset($old[$k]) ? $old[$k] : null;
            if (isset($new[$k]) && $new[$k] !== $was) {
                $changed[$k] = [$was, $new[$k]];
            }
        }
        if (!empty($changed)) {
            wpc_policy_transition($changed);
        }
        $was_levers = is_array($old) && isset($old['wpc_levers']) ? $old['wpc_levers'] : null;
        $now_levers = isset($new['wpc_levers']) ? $new['wpc_levers'] : null;
        $was_cohorts = wpc_policy_effective_cohorts($old, $builtin_was);
        $now_cohorts = wpc_policy_effective_cohorts($new);
        if (class_exists('wps_ic_hero_land')) {
            wps_ic_hero_land::armReset($was_cohorts, $now_cohorts);
        }
        $was_lists = is_array($old) && isset($old['wpc_lists']) ? $old['wpc_lists'] : null;
        $now_lists = isset($new['wpc_lists']) ? $new['wpc_lists'] : null;
        wpc_policy_render_flip($guard, $was_cohorts, $was_levers, $was_lists, $now_cohorts, $now_levers, $now_lists, $was_written);
        if (wpc_policy_cache_force_changed($was_cohorts, $was_lists, $now_cohorts, $now_lists) && function_exists('wpc_forced_dncp_purge')) {
            wpc_forced_dncp_purge();
        }
        if ($updated && function_exists('wpc_dispatch_after_response_queue_policy')
            && wpc_policy_plan_state($was_cohorts, $was_levers) !== wpc_policy_plan_state($now_cohorts, $now_levers)) {
            wpc_dispatch_after_response_queue_policy();
        }
        wpc_policy_plan_flip($was_cohorts, $was_levers, $now_cohorts, $now_levers, $was_lists, $now_lists, $was_kill, wpc_plan_kill_state($new));
        if (($was_levers !== $now_levers || $was_cohorts !== $now_cohorts || $was_lists !== $now_lists) && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('policy-levers', '', '', [
                'rev_from' => is_array($was_levers) ? (int) $was_levers['rev'] : 0,
                'rev_to'   => is_array($now_levers) ? (int) $now_levers['rev'] : 0,
                'levers'   => is_array($now_levers) ? count($now_levers['levers']) : 0,
                'cohorts'  => count($now_cohorts),
                'lists'    => is_array($now_lists) ? count($now_lists) : 0,
            ]);
        }
        return true;
    }
}

if (!function_exists('wpc_policy_cache_force_changed')) {
    function wpc_policy_cache_force_changed($was, $wasLists, $now, $nowLists)
    {
        $before = (int) ($was['cache_force_dncp'] ?? 0) === 1;
        $after = (int) ($now['cache_force_dncp'] ?? 0) === 1;
        return $before && (!$after || ($wasLists['cache_force_dncp_urls'] ?? []) !== ($nowLists['cache_force_dncp_urls'] ?? []));
    }
}

if (!function_exists('wpc_policy_cohort_effects')) {
    function wpc_policy_cohort_effects($was, $now)
    {
        $was = is_array($was) ? $was : [];
        $now = is_array($now) ? $now : [];
        if (function_exists('wpc_v2_pull_cron_ensure') && function_exists('wpc_dispatch_after_response_on')
            && wpc_dispatch_after_response_on()) {
            wpc_v2_pull_cron_ensure();
        }
        if (function_exists('wpc_cache_p1_sync')) {
            wpc_cache_p1_sync(!empty($now['cache_p1']));
        }
        if (function_exists('wpc_views_on_cache_hit_sync')) {
            wpc_views_on_cache_hit_sync(!empty($now['views_on_cache_hit']));
        }
        if (function_exists('wpc_newest_post_sync')) {
            wpc_newest_post_sync(!empty($now['stale_skip_newer_post']));
        }
        if (function_exists('wpc_vitals_early_off_sync')) {
            wpc_vitals_early_off_sync(!empty($now['off_vitals_early']));
        }
        if (function_exists('wpc_doc_tail_sync') && function_exists('wpc_doc_tail_levers_sync')) {
            $tailKilled = !empty($now['off_doc_tail']);
            $tailSpec = $tailKilled ? [] : wpc_doc_tail_lever_specs(wpc_policy_get('wpc_levers', null), !empty($now['lever_doc_tail']) ? 1 : 0);
            wpc_doc_tail_sync(!$tailKilled && (!empty($now['lever_doc_tail']) || (isset($tailSpec['doc_tail']) && ($tailSpec['doc_tail']['m'] || $tailSpec['doc_tail']['d']))));
            wpc_doc_tail_levers_sync($tailSpec);
        }
        if (function_exists('wpc_plan_obey_sync')) {
            wpc_plan_obey_sync(!empty($now['plan_obey']));
        }
        if (function_exists('wpc_off_flag_names')) {
            foreach (wpc_off_flag_names() as $flagName) {
                wpc_off_flag_sync($flagName, !empty($now[$flagName]));
            }
        }
        if (!empty($now['off_bc_htaccess']) || !empty($was['off_bc_htaccess'])) {
            wpc_policy_browser_cache_form();
        }
        if (((int) ($now['htaccess_upload_hosts'] ?? 0) === 1) !== ((int) ($was['htaccess_upload_hosts'] ?? 0) === 1)) {
            wpc_policy_upload_hosts_effects();
        }
        foreach (['cache_p4' => 'wpc_cache_p4_sync', 'cache_p3' => 'wpc_cache_p3_sync'] as $name => $sync) {
            if (!empty($now[$name]) !== !empty($was[$name]) && function_exists($sync)) {
                $sync(!empty($now[$name]));
            }
        }
        if (((int) ($now['nextgen_ceiling_reader'] ?? 0) === 1) !== ((int) ($was['nextgen_ceiling_reader'] ?? 0) === 1)) {
            wpc_policy_nextgen_ceiling_effects();
        }
        if (!empty($now['font_display_declared']) !== !empty($was['font_display_declared'])
            && function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled') && !wp_next_scheduled('wpc_fontdisplay_rebake_event')) {
            wp_schedule_single_event(time() + 20, 'wpc_fontdisplay_rebake_event');
        }
        if ((int) ($now['devmix_clear'] ?? 0) === 1 && (int) ($was['devmix_clear'] ?? 0) !== 1 && function_exists('wpc_device_mix_clear')) {
            wpc_device_mix_clear('remote');
        }
        if (!empty($was['front_cache_report']) && empty($now['front_cache_report']) && function_exists('wpc_clear_state_notice')) {
            wpc_clear_state_notice('front_cache');
        }
        if (class_exists('wps_ic_hero_land')) {
            wps_ic_hero_land::armWalkSync();
        }
    }
}

if (!function_exists('wpc_policy_upload_hosts_effects')) {
    function wpc_policy_upload_hosts_effects()
    {
        if (!class_exists('wps_ic_htaccess') && defined('WPS_IC_DIR') && is_readable(WPS_IC_DIR . 'classes/htaccess.class.php')) {
            include_once WPS_IC_DIR . 'classes/htaccess.class.php';
        }
        if (!class_exists('wps_ic_htaccess') || !defined('WPS_IC_SETTINGS') || !function_exists('get_option')) {
            return;
        }
        $htaccess = new wps_ic_htaccess();
        $htaccess->syncWebpReplace(get_option(WPS_IC_SETTINGS));
        $htaccess->applyMissingVariantFallback();
        $htaccess->refreshStaticServeBlock();
    }
}

if (!function_exists('wpc_policy_nextgen_ceiling_effects')) {
    function wpc_policy_nextgen_ceiling_effects()
    {
        if (!class_exists('wps_ic_htaccess') && defined('WPS_IC_DIR') && is_readable(WPS_IC_DIR . 'classes/htaccess.class.php')) {
            include_once WPS_IC_DIR . 'classes/htaccess.class.php';
        }
        if (class_exists('wps_ic_htaccess') && defined('WPS_IC_SETTINGS') && function_exists('get_option')) {
            (new wps_ic_htaccess())->syncWebpReplace(get_option(WPS_IC_SETTINGS));
        }
        if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled') && !wp_next_scheduled('wpc_v2_deferred_config_sync')) {
            $held = function_exists('get_transient') && get_transient('wpc_v2_deferred_sync_lock');
            wp_schedule_single_event(time() + ($held ? 65 : 5), 'wpc_v2_deferred_config_sync');
        }
    }
}

if (!function_exists('wpc_policy_browser_cache_form')) {
    function wpc_policy_browser_cache_form()
    {
        if (!class_exists('wps_ic_htaccess') && defined('WPS_IC_DIR') && is_readable(WPS_IC_DIR . 'classes/htaccess.class.php')) {
            include_once WPS_IC_DIR . 'classes/htaccess.class.php';
        }
        if (!class_exists('wps_ic_htaccess')) {
            return false;
        }
        return (new wps_ic_htaccess())->wpcSyncBrowserCacheForm();
    }
}

if (!function_exists('wpc_policy_drop_service_keys')) {
    function wpc_policy_drop_service_keys()
    {
        if (wpc_policy_preview() !== null) {
            return null;
        }
        return wpc_policy_with_pages_lock('wpc_policy_drop_service_keys_locked');
    }

    function wpc_policy_drop_service_keys_locked($guard)
    {
        $stored = wpc_policy_stored();
        if (!is_array($stored) || (!empty($stored['trial_until']) && !is_resource($guard))
            || !array_intersect(['cohorts', 'wpc_levers', 'wpc_lists', 'wpc_trial', 'version', 'pull_poll_s', 'trial_until'], array_keys($stored))) {
            return null;
        }
        $was = isset($stored['cohorts']) ? $stored['cohorts'] : [];
        $was_effective = wpc_policy_effective_cohorts($stored);
        $was_written = wpc_policy_with_default_cohorts($was_effective);
        $was_levers = isset($stored['wpc_levers']) ? $stored['wpc_levers'] : null;
        $was_lists = isset($stored['wpc_lists']) ? $stored['wpc_lists'] : null;
        unset($stored['cohorts'], $stored['wpc_levers'], $stored['wpc_lists'], $stored['wpc_trial'], $stored['version'], $stored['pull_poll_s'], $stored['trial_until']);
        update_option(WPC_POLICY_OPTION, $stored, false);
        wpc_policy(true);
        wpc_pull_poll_refresh();
        wpc_policy_cohort_effects($was, []);
        $now_effective = wpc_policy_effective_cohorts($stored, wpc_policy_builtin_cohorts());
        wpc_policy_render_flip($guard, $was_effective, $was_levers, $was_lists, $now_effective, null, null, $was_written);
        if (wpc_policy_cache_force_changed($was_effective, $was_lists, $now_effective, null) && function_exists('wpc_forced_dncp_purge')) {
            wpc_forced_dncp_purge();
        }
        $kill = wpc_plan_kill_state($stored);
        wpc_policy_plan_flip($was_effective, $was_levers, $now_effective, null, $was_lists, null, $kill, $kill);
        return ['was' => $was_effective, 'now' => $now_effective];
    }
}

if (!function_exists('wpc_policy_forget_service_keys')) {
    function wpc_policy_forget_service_keys()
    {
        $cleared = false;
        if (get_option('wpc_policy_wins', null) !== null) {
            delete_option('wpc_policy_wins');
            if (function_exists('wpc_review_ask_sync')) {
                wpc_review_ask_sync(null);
            }
            $cleared = true;
        }
        return wpc_policy_drop_service_keys() !== null || $cleared;
    }
}

if (!function_exists('wpc_policy_cohort_source')) {

    function wpc_policy_cohort_source()
    {
        $source = wpc_policy_get('source', '');
        return $source === 'orchestrator' ? 'stored' : (is_string($source) && preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $source) ? $source : 'default');
    }
}

function wpc_policy_replay_keep_typed(?callable $cohort = null)
{
    $cohort = $cohort ?? 'wpc_policy_cohort';
    return $cohort('off_replay_keep_typed') !== 1
        && ($cohort('replay_keep_typed') === 1
            || (class_exists('wps_ic_js_delay_v3') && wps_ic_js_delay_v3::REPLAY_KEEP_TYPED_DEFAULT === 1));
}

function wpc_policy_replay_keep_typed_for(array $policy, $path, $device)
{
    $levers = $policy['wpc_levers'] ?? [];
    $devices = wpc_lever_scope_admits($levers['scope'] ?? [], $path) ? ($levers['levers'] ?? []) : [];
    return wpc_policy_replay_keep_typed(static function ($name) use ($policy, $device, $devices) {
        $restriction = $devices[$name . '_device'] ?? null;
        return (int) ((int) ($policy['cohorts'][$name] ?? 0) === 1
            && ($restriction === null || wpc_policy_device_admits($restriction, $device)));
    });
}

function wpc_policy_replay_device_varies()
{
    $policy = wpc_policy();
    $policy['cohorts'] = wpc_policy_get('cohorts', []);
    $path = wpc_lever_request_path();
    return wpc_policy_replay_keep_typed_for($policy, $path, 'mobile') !== wpc_policy_replay_keep_typed_for($policy, $path, 'desktop');
}

if (!function_exists('wpc_policy_cohort')) {
    function wpc_policy_cohort($name, &$inputs = null, $device = null)
    {
        $cohorts = wpc_policy_get('cohorts', [], $inputs);
        if (!(is_array($cohorts) && isset($cohorts[(string) $name]) && (int) $cohorts[(string) $name] === 1)) {
            return 0;
        }
        $restriction = wpc_policy_cohort_device_value((string) $name, $inputs);
        return $restriction === null || wpc_policy_device_admits($restriction, $device) ? 1 : 0;
    }
}

if (!function_exists('wpc_policy_cohort_for_page')) {
    function wpc_policy_cohort_for_page($name, $path = null, $device = null)
    {
        if ($path === null) { return wpc_policy_cohort($name) === 1; }
        $cohorts = wpc_policy_get('cohorts', []);
        if (!is_array($cohorts) || !isset($cohorts[(string) $name]) || (int) $cohorts[(string) $name] !== 1) { return false; }
        $levers = wpc_policy_get('wpc_levers', null);
        $key = (string) $name . '_device';
        if (!is_array($levers) || !isset($levers['levers']) || !is_array($levers['levers']) || !array_key_exists($key, $levers['levers'])
            || !function_exists('wpc_lever_scope_admits') || !function_exists('wpc_lever_path_norm')) { return true; }
        $home = function_exists('home_url') && function_exists('wp_parse_url') ? rtrim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/') : '';
        $page = rawurldecode((string) $path);
        if ($home !== '' && ($page === $home || strpos($page, $home . '/') === 0)) { $page = substr($page, strlen($home)); }
        if (!wpc_lever_scope_admits(isset($levers['scope']) ? $levers['scope'] : [], wpc_lever_path_norm($page))) { return true; }
        return wpc_policy_device_admits($levers['levers'][$key], $device);
    }
}

if (!function_exists('wpc_policy_cohort_for_device')) {

    function wpc_policy_cohort_for_device($name, $device, &$inputs = null)
    {
        $cohorts = wpc_policy_get('cohorts', [], $inputs);
        if (!(is_array($cohorts) && isset($cohorts[(string) $name]) && (int) $cohorts[(string) $name] === 1)) {
            return 0;
        }
        $value = wpc_policy_cohort_device_value((string) $name, $inputs, true);
        return $value === null || wpc_policy_device_admits($value, $device) ? 1 : 0;
    }
}

if (!function_exists('wpc_policy_cohort_device_value')) {

    function wpc_policy_cohort_device_value($name, &$inputs = null, $anyPage = false)
    {
        $key = $name . '_device';
        $value = null;
        $signed = $anyPage ? null : wpc_lever_test_request();
        if (is_array($signed) && array_key_exists($key, $signed['levers'])) {
            $value = $signed['levers'][$key];
        } else {
            $levers = wpc_policy_get('wpc_levers', null, $inputs);
            if (is_array($levers) && isset($levers['levers']) && is_array($levers['levers']) && array_key_exists($key, $levers['levers'])
                && ($anyPage || wpc_lever_in_scope(isset($levers['scope']) ? $levers['scope'] : []))) {
                $value = $levers['levers'][$key];
            }
        }
        if ($value === null || in_array($name, wpc_policy_nonrender_cohorts(), true)) {
            return null;
        }
        return $value;
    }
}

if (!function_exists('wpc_policy_device_companion_of')) {

    function wpc_policy_device_companion_of($name, $cohorts)
    {
        $cohorts = (array) $cohorts;
        return substr($name, -7) === '_device' && strlen($name) > 7 && array_key_exists(substr($name, 0, -7), $cohorts);
    }
}

if (!function_exists('wpc_policy_device_admits')) {

    function wpc_policy_device_admits($value, $device = null)
    {
        if (!is_string($value)) {
            return false;
        }
        if ($value === 'both') {
            return true;
        }
        if ($value !== 'mobile' && $value !== 'desktop') {
            return false;
        }
        return $value === ($device !== null ? $device : (function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile() ? 'mobile' : 'desktop'));
    }
}

if (!function_exists('wpc_safe_delay_on')) {

    function wpc_safe_delay_on($part = '')
    {
        $name = $part === 'families' ? 'safe_delay_families' : 'safe_delay';
        if (wpc_policy_cohort($name) !== 1) {
            return false;
        }
        return !function_exists('apply_filters') || apply_filters('wpc_' . $name, true) !== false;
    }
}

if (!function_exists('wpc_lever_acting_names')) {
    function wpc_lever_acting_names()
    {
        return ['delay_js', 'scripts_late', 'delay_onload', 'menu_early', 'lazy_skip', 'hero_eager', 'lcp_density_cap', 'fonts_origin', 'cv_below_fold', 'font_preload_drop',
            'preload_cap', 'preload_gap_ms', 'css_barrier', 'late_css_timer_cap', 'style_hold_ms', 'submit_hold_ms', 'menu_resize_hold_ms', 'loader_pace_ms',
            'late_css_timer', 'late_css_lcp', 'late_css_cap', 'late_css_backstop', 'menu_early_lcp', 'menu_early_bytes', 'delay_timeout',
            'loader_after_lcp_cap_ms', 'loader_after_lcp_settle_ms', 'after_hero_cap_ms', 'after_hero_paint_ms', 'img_after_hero_cap_ms', 'hero_painted_timeout_ms', 'after_hero_entry_cap_ms', 'hero_lqip_load_cap_ms',
            'atf_inline_faces_cap', 'fonts_css_inline_max', 'localize_inline_fonts_cap', 'font_preload_max',
            'hero_lqip_image_max', 'hero_lqip_inline_max', 'hero_lqip_selector_max', 'hero_lqip_layers_max', 'hero_lqip_images_max',
            'img_lqip_image_max', 'img_lqip_width_max', 'async_order_ms', 'video_fold_pct', 'video_margin_px', 'atf_discover', 'text_lcp_show', 'doc_tail', 'doc_tail_ttfb_ms', 'atf_conceal_max', 'atf_conceal_h_max'];
    }
}

if (!function_exists('wpc_lever_nonrender_names')) {

    function wpc_lever_nonrender_names()
    {
        return ['doc_tail', 'doc_tail_ttfb_ms'];
    }
}

if (!function_exists('wpc_doc_tail_lever_specs')) {

    function wpc_doc_tail_lever_specs($levers, $base)
    {
        $out = [];
        if (!is_array($levers) || !isset($levers['levers']) || !is_array($levers['levers'])) {
            return $out;
        }
        $home = function_exists('home_url') && function_exists('wp_parse_url') ? rtrim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/') : '';
        foreach (['doc_tail', 'doc_tail_ttfb_ms'] as $name) {
            if (!isset($levers['levers'][$name]) || wpc_lever_blocked($name, $levers['levers'][$name])) {
                continue;
            }
            $value = $levers['levers'][$name];
            $bare = $name === 'doc_tail' ? (int) $base : 0;
            $spec = ['m' => $bare, 'd' => $bare, 's' => [], 'h' => $home, 'b' => $bare];
            foreach (['mobile' => 'm', 'desktop' => 'd'] as $device => $key) {
                $one = is_array($value) ? (isset($value[$device]) && is_scalar($value[$device]) ? $value[$device] : null) : (is_scalar($value) ? $value : null);
                if ($one === null) {
                    continue;
                }
                if ($name === 'doc_tail') {
                    $spec[$key] = wpc_lever_value_off($one) ? 0 : 1;
                } elseif (!is_bool($one) && is_numeric($one) && is_finite((float) $one)) {
                    $spec[$key] = max(0, min(5000, (int) round((float) $one)));
                }
            }
            if (isset($levers['scope']) && is_array($levers['scope'])) {
                $spec['s'] = array_values(array_unique(array_map('wpc_lever_path_norm', $levers['scope'])));
            }
            $out[$name] = $spec;
        }
        return $out;
    }
}

if (!function_exists('wpc_lever_cohorts')) {

    function wpc_lever_cohorts()
    {
        return [
            'delay_js'          => ['lever_delay_js'],
            'scripts_late'      => ['lever_scripts_late'],
            'delay_onload'      => ['lever_delay_onload'],
            'menu_early'        => ['lever_menu_early', 'menu_early'],
            'hero_eager'        => ['lever_hero_eager'],
            'fonts_origin'      => ['lever_fonts_origin'],
            'cv_below_fold'     => ['lever_cv_below_fold'],
            'font_preload_drop' => ['lever_font_preload_drop'],
            'atf_discover'      => ['lever_atf_discover'],
            'text_lcp_show'     => ['lever_text_lcp_show'],
            'doc_tail'          => ['lever_doc_tail'],
        ];
    }
}

if (!function_exists('wpc_lever_cohort_on')) {

    function wpc_lever_cohort_on($name)
    {
        $map = wpc_lever_cohorts();
        $name = (string) $name;
        if (!isset($map[$name])) {
            return false;
        }
        foreach ($map[$name] as $cohort) {
            if (wpc_policy_cohort($cohort) === 1) {
                return !wpc_lever_blocked($name);
            }
        }
        return false;
    }
}

if (!function_exists('wpc_policy_nonrender_cohorts')) {

    function wpc_policy_nonrender_cohorts()
    {
        return ['cache_force_dncp', 'lcp_record_purge', 'render_flip_hard_purge', 'tls_verify', 'eov_formats_off', 'sig_enforce', 'off_sig_403', 'land_sig_required', 'off_bc_htaccess', 'off_shared_docroot_scope', 'off_post_takedown', 'off_exclude_retires_copy', 'off_scope_narrow',
            'off_key_check', 'off_comms_ajax_door', 'off_rung_bound', 'off_wire_gzip', 'off_gone_drop', 'off_warm_sig', 'off_land_shape', 'off_async_only_accept', 'corpus_noscript',
            'off_font_seen_only', 'off_upgrade_go_links', 'crit_personal_paths',
            'crit_first_retry',
            'off_variant_values', 'off_cache_identity',
            'hero_land_first', 'off_hero_land_wake', 'off_hero_land_disk_prove',
            'off_beacon_proof',
            'off_vitals_early',
            'vitals_push', 'off_vitals_sched_any',
            'cache_p1', 'cache_p2', 'cache_p3', 'cache_p4', 'hc_auth_legs', 'devmix_clear', 'off_lcp_preload_guard_per_device', 'off_cache_without_lcp_preload',
            'host_cache_purge', 'crit_leg_reopen', 'used_css_observation', 'land_purge_mirror', 'front_cache_report', 'views_on_cache_hit',
            'off_doc_tail', 'off_loopback_honest', 'lever_doc_tail', 'stale_skip_newer_post',
            'off_cf_purge_claim', 'off_landing_selfcheck', 'off_cf_owed_lock', 'off_cf_zone_host', 'listing_stale', 'off_policy_visit_pull', 'off_wake_self_poll', 'off_wake_ack_first', 'dispatch_after_response', 'off_crit_repush', 'off_home_push_prompt', 'off_home_first_connect', 'off_phone_copy_defer', 'off_fp_settled_only', 'off_menu_candidates', 'off_cname_probe_spool', 'off_hero_land_arm_walk', 'avif_mime_heal', 'input_stale_echo', 'off_edge_auth_final', 'off_landing_check_rearm', 'off_store_refusal_receipts', 'off_exclusion_broad_notice', 'tpl_key_redispatch', 'off_updated_event', 'off_dropin_bake_key', 'zone_settle_front', 'htaccess_upload_hosts', 'off_hero_land_reset', 'off_plan_gen_purge', 'self_update', 'wake_recovery', 'plan_update_drift', 'crit_input_ignore_dncp'];
    }
}

if (!function_exists('wpc_policy_render_cohorts')) {

    function wpc_policy_render_cohorts()
    {
        return ['sizing_v1', 'sizing_rungs_v1', 'sizing_beacon', 'own_assets_after_hero', 'lcp_demote_all', 'preload_measured_only', 'nd_metaless_ladder', 'off_header_logo_pick', 'off_header_logo_preload', 'off_video_after_hero', 'video_defer_force', 'video_defer_interaction',
            'plain_paths', 'encode_on_view', 'off_attach_match', 'off_avif_url_match', 'off_avif_ask_first', 'off_avif_disk_only', 'off_zone_crit_urls', 'delay_trusted', 'menu_fix', 'css_order', 'body_js_ext', 'starter_hero_painted', 'body_js_after_hero', 'own_scripts_after_load', 'script_queue_after_load', 'delay_release_after_queue', 'replay_keep_typed', 'off_replay_keep_typed', 'deferred_needs_hero', 'adaptive_after_hero', 'element_keep_eager', 'element_no_picture_wrap', 'element_no_lazy',
            'fetchpriority_hero', 'hero_fold', 'faces_range', 'atf_faces', 'asset_icv', 'crit_after_global', 'click_record', 'off_first_screen_swap', 'click_serviced', 'bg_hero_match', 'off_bg_preload_scan', 'off_painted_follow', 'native_assets', 'phone_hero', 'after_hero', 'img_after_hero', 'icon_font_preload_drop', 'late_faces_handover', 'late_faces_below_fold', 'release_no_transition', 'swap_no_transition', 'inline_data_pct', 'doc_trim', 'release_needs_gesture', 'css_release_idle', 'crit_retire', 'rest_swap_hold', 'embed_hold', 'menu_early', 'subset_face_swap', 'font_display_declared', 'faces_first_screen', 'hidden_until_js_idle', 'tap_first', 'form_submit_hold', 'bg_mobile_src', 'bg_mobile_edge_rung', 'hero_lqip', 'hero_lqip_early', 'img_lqip', 'img_lqip_combined', 'hero_one_url', 'slice_keyframes', 'slice_page_sheets', 'refused_face_first', 'icon_guard_release', 'ar_pin_exact', 'hero_decode_sync', 'lazy_margin_native', 'atf_complete_lazy', 'hero_same_origin', 'ar_pin_disk', 'deferred_after_lcp', 'faces_base64_trim', 'menu_toggle_live', 'release_on_lcp_entry', 'img_hold_first_screen', 'faces_after_lcp', 'first_party_typed', 'lever_delay_js', 'lever_scripts_late', 'lever_delay_onload', 'lever_menu_early', 'lever_hero_eager', 'lever_fonts_origin', 'lever_cv_below_fold', 'lever_font_preload_drop', 'off_retire_live_gate', 'phone_bg_derive', 'safe_delay', 'safe_delay_families', 'delay_host_rule', 'divi_live_css_off', 'off_first_n_trim', 'off_icon_preload_unseen', 'off_gf_hold', 'off_data_only_call_guard', 'off_cio_rebase_fix', 'off_lcp_entry_match', 'off_rescan_late_faces', 'off_first_n_measured_fold', 'off_hidden_slide_defer', 'off_loader_after_lcp', 'off_bg_rung_fit', 'off_bg_rung_pair', 'off_cf_bg_named', 'off_img_load_unhold', 'off_preload_before_crit', 'off_rest_at_crit', 'rest_at_crit', 'off_late_chain_gate', 'off_cv_transition_guard', 'off_rest_focus_guard', 'off_offscreen_video', 'off_lcp_kind_gate', 'off_slider_fold_lazy', 'off_hero_lqip_after_paint', 'off_hero_lqip_combined', 'off_lcp_copy_low', 'off_el_stretch_fit', 'off_el_pin_reach', 'off_lcp_size_floor', 'ucss_heal', 'off_el_heal_px', 'theme_bg_cdn', 'etcache_live_inline', 'lscwp_keep_inline', 'lcp_bg_path_exact', 'lcp_link_header', 'link_header_preconnects', 'cdn_directories', 'slider_lcp', 'ads_after_lcp', 'lcp_paint_exact', 'ar_pin_width_only', 'force_delay_jquery', 'atf_wire_clear', 'off_picture_inherit', 'off_picture_pct', 'off_source_px_sizes', 'off_write_proof', 'off_local_bg_rules', 'off_avif_mime_probe', 'off_measured_sizes', 'sizes_no_shrink', 'img_extra_ext', 'lcp_hint_preload', 'el_panel_fix', 'off_delay_v6', 'delay_v6_fold_form', 'delay_v6_preloader', 'delay_v6_fold_images', 'delay_v6_menu_outcome', 'off_delay_v7', 'delay_v7_atf_widgets', 'delay_v7_divi_menu_guard', 'delay_v7_heavy_chain', 'delay_v7_menu_resize_guard', 'delay_v7_error_not_live', 'carousel_start', 'carousel_paint', 'data_inline_strict', 'widget_start', 'page_hidden_start', 'divi_deps_keep', 'jq_late_load', 'widget_fast', 'pic_guard_struct', 'delay_after_first_paint', 'el_anim_css_live', 'font_url_same_origin', 'delay_async_order', 'keep_fn_inline', 'menu_early_el_family', 'analytics_keep_src', 'csp_carrier_safe', 'analytics_timed_boot', 'csp_violation_fallback', 'stem_strip_rung', 'off_consent_auto', 'images_master_readers', 'nextgen_ceiling_reader', 'delay_provider_order', 'scripts_late_standdown', 'off_census_fallback', 'menu_hold_width_release', 'menu_early_wide', 'consent_css_inline', 'local_bg_carriers', 'park_lazy_picture', 'bg_set_important', 'lazy_rule_backgrounds', 'hero_typed', 'off_preload_file_check', 'preload_origin_files', 'phone_only_corpus', 'off_font_file_check', 'hero_sheet_override', 'hero_record_exact', 'lcp_hint_painted_first', 'hero_need_px', 'listing_img_lazy', 'loading_fill_lazy', 'loading_fill_override_wp', 'slider_img_verbatim', 'off_rtl_sheet_src', 'off_sentinel_get', 'defer_family_order', 'data_inline_call_hold', 'icon_kit_after_hero', 'off_icon_faces_after_hero', 'off_imageset_typed_preload', 'off_bg_served_bound', 'off_phone_hero_twin', 'off_faces_after_lcp_all', 'off_img_hold_teasers', 'off_menu_binder_scan', 'off_menu_native_hold', 'off_sticky_early', 'off_rum_runtime', 'rum_close_any', 'rum_v3', 'off_video_posters', 'off_hero_match_strict', 'off_video_poster_infold', 'off_icon_scoped_hold', 'off_nav_hover_hold', 'off_lazy_loader_keep', 'preload_lcp_only', 'preload_directive_only', 'plan_obey', 'off_plan_combined_shared', 'off_plan_preload', 'off_plan_priority', 'off_plan_keep_early', 'off_plan_after_lcp', 'off_plan_img_after_lcp', 'off_plan_video_after_lcp', 'off_plan_hero_phone', 'off_plan_img_swap', 'off_plan_on_interaction', 'off_plan_lazy', 'off_plan_drop_preload', 'off_plan_reorder', 'off_plan_css_defer', 'off_plan_css_inline', 'off_plan_own_host', 'off_jq_order', 'off_inline_provider_wait', 'off_hero_unlazy_any', 'off_helper_layer', 'off_cmb_fallback', 'off_ads_late_handlers', 'off_popup_interim', 'off_imgnote_fixes', 'off_webp_ladder_cover', 'off_wc_gallery_after_lcp', 'slider_dummy_skip', 'off_tap_nav_once', 'off_wc_face_block_live', 'off_prelcp_window', 'off_cv_position_guard', 'lever_atf_discover', 'off_atf_discover', 'lever_text_lcp_show', 'off_text_lcp_show', 'si_reserve', 'off_si_reserve', 'off_fp_sync', 'atf_same_origin', 'off_atf_same_origin', 'off_first_screen_slider_keep', 'off_srcset_quoted', 'off_picwrap_guard', 'off_unlazy_placeholder_srcset', 'off_foreign_preload_typed', 'css_preload_name_park', 'off_wc_gallery_main_eager', 'bg_after_hero', 'img_hold_text_lcp', 'img_hold_crit_box', 'img_hold_receipt', 'off_delazy_data_srcset', 'lazy_lane_after_lcp', 'off_slider_keep_lcp_only', 'off_body_guard_bg', 'off_data_url_match', 'off_face_census_rule', 'off_counters_load_replay', 'off_flip_icon_trim', 'hero_slider_lane', 'off_closed_doc_write', 'hero_foreign_copy', 'off_hero_foreign_copy', 'off_zone_ready_gate', 'off_slider_entry_usable', 'off_lcp_foreign_rows', 'tpl_key_build_stamp', 'hero_land_disk_shapes', 'after_lcp_degrade_manifest', 'after_lcp_degrade_guard',
            'after_lcp_third_party', 'after_lcp_on_interaction', 'late_chain_bound', 'critical_css_on', 'crit_plan_override', 'off_plan_font_after_lcp', 'after_lcp_degrade_inline', 'after_lcp_degrade_eager', 'off_plan_swap_src', 'off_plan_swap', 'off_plan_attr', 'off_plan_head', 'plan_css_drop', 'plan_group_atomic', 'plan_css_swap_compose', 'plan_script_veto_overrides', 'plan_preload', 'plan_priority', 'plan_swap_img', 'plan_swap_media', 'plan_swap_font', 'plan_swap_css', 'plan_swap_script', 'plan_swap_url', 'plan_copy', 'plan_asset', 'plan_when', 'plan_attr', 'plan_head', 'plan_css', 'plan_loader', 'plan_first_frame', 'own_scripts_with_loader', 'off_plan_first_frame', 'off_plan_icon_subset', 'off_plan_mask', 'plan_kit_store', 'consent_prefill', 'banner_text_prefill', 'plan_cv_sections', 'plan_poster_after_lcp'];
    }
}

if (!function_exists('wpc_policy_cohort_class')) {

    function wpc_policy_cohort_class($name)
    {
        $name = (string) $name;
        if (in_array($name, wpc_policy_nonrender_cohorts(), true)) {
            return 'nonrender';
        }
        return in_array($name, wpc_policy_render_cohorts(), true) ? 'render' : 'unclassified';
    }
}

if (!function_exists('wpc_policy_render_part')) {

    function wpc_policy_render_part($cohorts, $levers, $lists = null, $withPlan = false)
    {
        $cohortsOn = [];
        $plan = $withPlan ? [] : wpc_policy_plan_cohorts();
        if (is_array($cohorts)) {
            foreach ($cohorts as $name => $value) {
                if ((int) $value === 1 && wpc_policy_cohort_class($name) !== 'nonrender' && !isset($plan[(string) $name])) {
                    $leverOf = strpos((string) $name, 'lever_') === 0 ? substr((string) $name, 6) : '';
                    if ($leverOf !== '' && isset(wpc_lever_cohorts()[$leverOf]) && wpc_lever_blocked($leverOf)) {
                        continue;
                    }
                    $cohortsOn[] = (string) $name;
                }
            }
        }
        sort($cohortsOn);
        $leversOn = [];
        $scope = [];
        if (is_array($levers) && isset($levers['levers']) && is_array($levers['levers'])) {
            foreach (wpc_lever_acting_names() as $name) {
                if (!isset($levers['levers'][$name]) || in_array($name, wpc_lever_nonrender_names(), true) || wpc_lever_blocked($name, $levers['levers'][$name])) {
                    continue;
                }
                $value = $levers['levers'][$name];
                if (is_scalar($value)) {
                    $leversOn[$name] = (string) $value;
                } elseif (is_array($value)) {
                    $both = [];
                    foreach (['mobile', 'desktop'] as $device) {
                        $both[$device] = isset($value[$device]) && is_scalar($value[$device]) ? (string) $value[$device] : null;
                    }
                    if ($both['mobile'] !== null || $both['desktop'] !== null) {
                        $leversOn[$name] = $both;
                    }
                }
            }
            ksort($leversOn);
            if ($leversOn !== [] && isset($levers['scope']) && is_array($levers['scope'])) {
                $scope = array_values(array_unique(array_map('strval', $levers['scope'])));
                sort($scope);
            }
        }
        $devicesOn = [];
        if (is_array($levers) && isset($levers['levers']) && is_array($levers['levers'])) {
            foreach ($cohortsOn as $name) {
                $key = $name . '_device';
                if (!array_key_exists($key, $levers['levers']) || in_array($name, wpc_policy_nonrender_cohorts(), true)) {
                    continue;
                }
                $one = $levers['levers'][$key];
                if ($one === 'both') {
                    continue;
                }
                $devicesOn[$name] = $one === 'mobile' || $one === 'desktop' ? $one : 'off';
            }
            ksort($devicesOn);
            if ($devicesOn !== [] && $scope === [] && isset($levers['scope']) && is_array($levers['scope'])) {
                $scope = array_values(array_unique(array_map('strval', $levers['scope'])));
                sort($scope);
            }
        }
        $listsOn = [];
        if (is_array($lists)) {
            foreach (wpc_policy_lists_allowed() as $key => $def) {
                $clean = isset($lists[$key]) && in_array($def['cohort'], $cohortsOn, true) ? wpc_policy_list_clean($key, $lists[$key]) : [];
                if ($clean !== []) {
                    $listsOn[$key] = $clean;
                }
            }
            ksort($listsOn);
        }
        if ($cohortsOn === [] && $leversOn === []) {
            return '';
        }
        $parts = $listsOn === [] ? [$cohortsOn, $leversOn, $scope] : [$cohortsOn, $leversOn, $scope, $listsOn];
        if ($devicesOn !== []) {
            $parts[] = ['devices' => $devicesOn];
        }
        return substr(md5(serialize($parts)), 0, 12);
    }
}

if (!function_exists('wpc_policy_render_signature')) {
    function wpc_policy_render_signature($omitCohort = '', $withPlan = false)
    {
        $cohorts = wpc_policy_get('cohorts', []);
        if ($omitCohort !== '' && is_array($cohorts)) {
            unset($cohorts[$omitCohort]);
        }
        return wpc_policy_render_part($cohorts, wpc_policy_get('wpc_levers', null), wpc_policy_get('wpc_lists', null), $withPlan);
    }
}

if (!function_exists('wpc_policy_plan_cohorts')) {

    function wpc_policy_plan_cohorts()
    {
        $map = ['plan_obey' => ['*'], 'off_plan_combined_shared' => ['*'], 'plan_group_atomic' => ['*'], 'plan_css_swap_compose' => ['*'], 'plan_script_veto_overrides' => ['*'], 'plan_kit_store' => ['own_host']];
        $map += ['off_plan_keep_early' => ['keep_early', 'when:eager'], 'off_plan_after_lcp' => ['after_lcp', 'when:after_lcp'], 'off_plan_on_interaction' => ['on_interaction', 'when:on_interaction'],
            'off_plan_img_after_lcp' => ['img_after_lcp', 'when:after_lcp']];
        foreach (wpc_policy_render_cohorts() as $name) {
            if (isset($map[$name])) {
                continue;
            }
            if (strpos($name, 'off_plan_') === 0) {
                $verb = substr($name, 9);
                $map[$name] = [$verb === 'swap_src' ? 'img_swap' : $verb];
            } elseif (strpos($name, 'plan_') === 0) {
                $verb = substr($name, 5);
                $map[$name] = [strpos($verb, 'swap_') === 0 ? 'swap:' . substr($verb, 5) : ($verb === 'css_drop' ? 'css:drop' : $verb)];
            }
        }
        return $map;
    }
}

if (!function_exists('wpc_policy_plan_state')) {
    function wpc_policy_plan_state($cohorts, $levers)
    {
        $out = [];
        $set = is_array($levers) && isset($levers['levers']) && is_array($levers['levers']) ? $levers['levers'] : [];
        foreach (wpc_policy_plan_cohorts() as $name => $verbs) {
            if (!(is_array($cohorts) && isset($cohorts[$name]) && (int) $cohorts[$name] === 1)) {
                $out[$name] = 0;
                continue;
            }
            $device = array_key_exists($name . '_device', $set) ? $set[$name . '_device'] : null;
            if ($device === null || $device === 'both') {
                $out[$name] = 1;
                continue;
            }
            $scope = isset($levers['scope']) && is_array($levers['scope']) ? array_values(array_unique(array_map('strval', $levers['scope']))) : [];
            sort($scope);
            $out[$name] = [is_scalar($device) ? (string) $device : 'off', $scope];
        }
        return $out;
    }
}

if (!function_exists('wpc_policy_plan_flip')) {

    function wpc_policy_plan_flip($wasCohorts, $wasLevers, $nowCohorts, $nowLevers, $wasLists = null, $nowLists = null, $wasKill = null, $nowKill = null)
    {
        wpc_policy_plan_restamp($wasCohorts, $wasLevers, $nowCohorts, $nowLevers, $wasLists, $nowLists);
        $was = wpc_policy_plan_state($wasCohorts, $wasLevers);
        $now = wpc_policy_plan_state($nowCohorts, $nowLevers);
        $map = wpc_policy_plan_cohorts();
        $verbs = [];
        $restriction = function ($state) {
            return is_array($state) ? [$state[0], array_map('wpc_lever_path_norm', $state[1])] : [$state === 1 ? 'both' : 'off', []];
        };
        $turnsOff = function ($name, $before, $after) use ($restriction) {
            if (strpos($name, 'off_') === 0) {
                [$before, $after] = [$after, $before];
            }
            [$beforeDevice, $beforeScope] = $restriction($before);
            [$afterDevice, $afterScope] = $restriction($after);
            $scopeCovered = $beforeScope === [] || ($afterScope !== [] && array_diff($afterScope, $beforeScope) === []);
            foreach (['mobile', 'desktop'] as $device) {
                if (!wpc_policy_device_admits($afterDevice, $device) && (wpc_policy_device_admits($beforeDevice, $device) || !$scopeCovered)) {
                    return true;
                }
            }
            return false;
        };
        $kill = false;
        foreach ($now as $name => $state) {
            if ($state !== $was[$name]) {
                $kill = $kill || $turnsOff($name, $was[$name], $state);
            }
        }
        if (is_array($wasKill) && is_array($nowKill)) {
            $nowEntries = isset($nowKill['entries']) && is_array($nowKill['entries']) ? $nowKill['entries'] : [];
            $wasEntries = isset($wasKill['entries']) && is_array($wasKill['entries']) ? $wasKill['entries'] : [];
            $kill = $kill || wpc_plan_kill_diff_verbs(['entries' => $wasEntries], ['entries' => array_merge($wasEntries, array_diff($nowEntries, $wasEntries))]) !== [];
        }
        if ($now['plan_obey'] !== $was['plan_obey']) {
            $verbs = ['*'];
        } elseif ($now['plan_obey'] !== 0) {
            foreach ($now as $name => $state) {
                if ($state !== $was[$name]) {
                    $verbs = array_merge($verbs, $map[$name]);
                }
            }
            if (is_array($wasKill) && is_array($nowKill)) {
                $verbs = array_merge($verbs, wpc_plan_kill_diff_verbs($wasKill, $nowKill));
            }
        }
        if ($verbs === [] || !function_exists('wpc_plan_pages_purge')) {
            return null;
        }
        $verbs = in_array('*', $verbs, true) ? ['*'] : array_values(array_unique($verbs));
        sort($verbs);
        return wpc_plan_pages_purge($verbs, $kill ? 'plan-kill' : 'plan-flip');
    }

    function wpc_policy_plan_restamp($wasCohorts, $wasLevers, $nowCohorts, $nowLevers, $wasLists, $nowLists)
    {
        if (!function_exists('wpc_delivery_config_signature') || !function_exists('get_option')
            || wpc_policy_render_part($wasCohorts, $wasLevers, $wasLists) !== wpc_policy_render_part($nowCohorts, $nowLevers, $nowLists)) {
            return false;
        }
        $stored = (string) get_option('wpc_dcv');
        $current = wpc_delivery_config_signature();
        if ($stored === '' || $stored === $current) {
            return false;
        }
        $legacy = [
            wpc_delivery_config_signature(null, wpc_policy_render_part($wasCohorts, $wasLevers, $wasLists, true)),
            wpc_delivery_config_signature(null, wpc_policy_render_part($nowCohorts, $nowLevers, $nowLists, true)),
        ];
        if (!in_array($stored, $legacy, true)) {
            return false;
        }
        update_option('wpc_dcv', $current, false);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('dcv-restamp', $current, '', ['ctx' => 'plan']);
        }
        return true;
    }
}

if (!function_exists('wpc_plan_kill_tokens')) {
    function wpc_plan_kill_v1_tokens()
    {
        return ['keep_early', 'after_lcp', 'on_interaction', 'lazy', 'drop_preload', 'reorder', 'css_defer', 'css_inline', 'own_host', 'hero_phone',
            'img_after_lcp', 'video_after_lcp', 'font_after_lcp', 'img_swap', 'icon_subset', 'preload', 'priority'];
    }

    function wpc_plan_kill_tokens()
    {
        return array_merge(['*'], wpc_plan_kill_v1_tokens(), ['copy', 'asset', 'attr', 'loader', 'first_frame', 'mask', 'cv_sections', 'poster_after_lcp',
            'swap', 'swap:img', 'swap:media', 'swap:font', 'swap:css', 'swap:script', 'swap:url',
            'when', 'when:eager', 'when:after_lcp', 'when:on_interaction', 'when:after_load', 'when:drop', 'when:extern',
            'head', 'head:add', 'head:drop', 'css', 'css:add', 'css:inline', 'css:defer', 'css:drop']);
    }

    function wpc_plan_kill_token_ok($token)
    {
        return is_string($token) && (in_array($token, wpc_plan_kill_tokens(), true) || preg_match('/^id:[a-z0-9]{10}$/D', $token) === 1);
    }

    function wpc_plan_kill_normalize($raw)
    {
        $rev = is_array($raw) && isset($raw['rev']) && is_int($raw['rev']) && $raw['rev'] >= 0 ? $raw['rev'] : null;
        $list = is_array($raw) && isset($raw['entries']) && is_array($raw['entries']) && array_values($raw['entries']) === $raw['entries'] ? $raw['entries'] : null;
        $ok = $rev !== null && $list !== null && count($list) <= 512;
        foreach ($ok ? $list : [] as $token) {
            if (!wpc_plan_kill_token_ok($token)) {
                $ok = false;
                break;
            }
        }
        if (!$ok) {
            return ['rev' => $rev === null ? 0 : $rev, 'entries' => ['*'], 'bad' => 1];
        }
        $list = array_values(array_unique($list));
        sort($list, SORT_STRING);
        return ['rev' => $rev, 'entries' => $list];
    }

    function wpc_plan_kill_state($doc)
    {
        if (is_array($doc) && isset($doc['plan_kill']) && is_array($doc['plan_kill'])) {
            $k = $doc['plan_kill'];
            $entries = isset($k['entries']) && is_array($k['entries']) ? array_values(array_filter($k['entries'], 'is_string')) : ['*'];
            return ['rev' => isset($k['rev']) ? max(0, (int) $k['rev']) : 0, 'entries' => !empty($k['bad']) ? ['*'] : $entries, 'bad' => !empty($k['bad']) ? 1 : 0, 'held' => 1];
        }
        return ['rev' => 0, 'entries' => [], 'bad' => 0, 'held' => 0];
    }

    function wpc_plan_kill_diff_verbs(array $was, array $now)
    {
        $a = isset($was['entries']) && is_array($was['entries']) ? $was['entries'] : [];
        $b = isset($now['entries']) && is_array($now['entries']) ? $now['entries'] : [];
        $changed = array_merge(array_diff($a, $b), array_diff($b, $a));
        if (in_array('*', $changed, true)) {
            return ['*'];
        }
        return array_values(array_filter($changed, 'wpc_plan_kill_token_ok'));
    }

    function wpc_plan_kill_since()
    {
        $m = function_exists('get_option') ? get_option('wpc_plan_kill_since', null) : null;
        return is_array($m) && isset($m['t']) ? (int) $m['t'] : 0;
    }

    function wpc_plan_kill_mark()
    {
        if (wpc_policy_preview() !== null) {
            return false;
        }
        $m = get_option('wpc_plan_kill_since', null);
        $ver = defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '0';
        if (is_array($m) && isset($m['v'], $m['t']) && version_compare((string) $m['v'], $ver, '>=')) {
            return false;
        }
        update_option('wpc_plan_kill_since', ['v' => $ver, 't' => time()], true);
        if (!wpc_plan_kill_state(wpc_policy_stored())['held'] && function_exists('wpc_policy_note_wake')) {
            wpc_policy_note_wake();
            wpc_policy_schedule_resync(1);
        }
        return true;
    }
    add_action('init', 'wpc_plan_kill_mark');

    function wpc_plan_kill_signal()
    {
        $s = function_exists('get_option') ? get_option('wpc_plan_kill_signal', null) : null;
        if (!is_array($s) || !isset($s['rev'], $s['at']) || !wpc_plan_kill_signal_kid_ok($s)) {
            return ['rev' => 0, 'at' => 0];
        }
        return ['rev' => (int) $s['rev'], 'at' => (int) $s['at']];
    }

    function wpc_plan_kill_signal_kid_ok(array $s)
    {
        if (!array_key_exists('kid', $s)) {
            return true;
        }
        return class_exists('wps_ic_plan_envelope') && wps_ic_plan_envelope::kidLive($s['kid']);
    }

    function wpc_plan_kill_signal_prune()
    {
        $s = get_option('wpc_plan_kill_signal', null);
        if (is_array($s) && !wpc_plan_kill_signal_kid_ok($s)) {
            delete_option('wpc_plan_kill_signal');
            return true;
        }
        return false;
    }

    function wpc_plan_kill_effective($now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $state = wpc_plan_kill_state(wpc_policy_stored());
        $signal = wpc_plan_kill_signal();
        $since = wpc_plan_kill_since();
        $last = wpc_policy_last_pull();
        $why = '';
        if ($state['bad']) {
            $why = 'malformed';
        } elseif (!$state['held'] && $since > 0 && $last < $since) {
            $why = $now - $since >= 86400 ? 'stale' : 'never_pulled';
        } elseif ($last > 0 && $now - $last > 86400) {
            $why = 'stale';
        } elseif ($signal['rev'] > $state['rev']) {
            $why = 'signal';
        }
        return ['rev' => $state['rev'], 'entries' => $why !== '' ? ['*'] : $state['entries'], 'why' => $why, 'signal_at' => $signal['at']];
    }

    function wpc_plan_kill_reason()
    {
        $why = wpc_plan_kill_effective()['why'];
        return $why === '' ? '' : 'kill_state_' . $why;
    }

    function wpc_plan_killed($tokens)
    {
        $tokens = array_values(array_filter((array) $tokens, 'is_string'));
        if ($tokens === []) {
            return false;
        }
        $entries = wpc_plan_kill_effective()['entries'];
        if (in_array('*', $entries, true) || array_intersect($tokens, $entries) !== []) {
            return true;
        }
        if (function_exists('wpc_policy_cohort')) {
            foreach (array_intersect($tokens, wpc_plan_kill_v1_tokens()) as $token) {
                if (wpc_policy_cohort('off_plan_' . $token) === 1) {
                    return true;
                }
            }
        }
        return false;
    }

    function wpc_plan_kill_note_page($key)
    {
        $key = (string) $key;
        if ($key === '' || $key !== basename($key) || $key[0] === '.' || wpc_policy_preview() !== null
            || !in_array(wpc_plan_kill_effective()['why'], ['never_pulled', 'signal'], true)) {
            return false;
        }
        for ($try = 0; $try < 5; $try++) {
            $held = wpc_policy_opt_fresh('wpc_plan_kill_noted', null);
            $noted = is_array($held) ? array_values($held) : [];
            if (in_array($key, $noted, true) || count($noted) >= 2400) {
                return false;
            }
            $noted[] = $key;
            if (wpc_plan_kill_noted_swap($held, $noted)) {
                return true;
            }
        }
        return false;
    }

    function wpc_plan_kill_noted_swap($held, $next)
    {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) {
            return false;
        }
        $name = 'wpc_plan_kill_noted';
        $was = is_array($held) ? serialize($held) : (string) $held;
        if ($held === null) {
            $query = $wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, serialize($next));
        } elseif ($next === null) {
            $query = $wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND BINARY option_value = %s", $name, $was);
        } else {
            $query = $wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = %s", serialize($next), $name, $was);
        }
        $done = (int) $wpdb->query($query) === 1;
        wp_cache_delete($name, 'options');
        wp_cache_delete('notoptions', 'options');
        return $done;
    }

    function wpc_plan_kill_purge($verbs, $context, $keys = null, $discover = false)
    {
        $cohorts = wpc_policy_effective_cohorts(wpc_policy_stored(), wpc_policy_builtin_cohorts());
        $levers = wpc_policy_stored();
        $levers = is_array($levers) && isset($levers['wpc_levers']) ? $levers['wpc_levers'] : null;
        if (wpc_policy_plan_state($cohorts, $levers)['plan_obey'] === 0 || !function_exists('wpc_plan_pages_purge')) {
            return null;
        }
        return wpc_plan_pages_purge($verbs, $context, $keys, $keys !== null, $discover);
    }

    function wpc_plan_kill_tick($now = null)
    {
        if (wpc_policy_preview() !== null) {
            return null;
        }
        $now = $now === null ? time() : (int) $now;
        $eff = wpc_plan_kill_effective($now);
        $episode = get_option('wpc_plan_kill_episode', null);
        $out = null;
        if ($eff['why'] === 'stale' || ($eff['why'] === 'signal' && $now - $eff['signal_at'] >= 60)) {
            if (!is_array($episode)) {
                $out = wpc_plan_kill_purge(['*'], 'kill-' . $eff['why']);
                if ($out !== null) {
                    update_option('wpc_plan_kill_episode', ['why' => $eff['why'], 'at' => $now, 'kr' => $eff['rev']], false);
                }
            }
        } elseif ($eff['why'] === '') {
            $lifted = is_array($episode) && delete_option('wpc_plan_kill_episode');
            $keys = [];
            for ($try = 0; $try < 5; $try++) {
                $noted = wpc_policy_opt_fresh('wpc_plan_kill_noted', null);
                if ($noted === null) {
                    break;
                }
                if (wpc_plan_kill_noted_swap($noted, null)) {
                    $keys = is_array($noted) ? array_values($noted) : [];
                    break;
                }
            }
            if ($lifted || $keys !== []) {
                $out = wpc_plan_kill_purge(['*'], 'kill-lift', $keys, $lifted);
            }
        }
        if ($out !== null && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('plan-kill-tick', '', '', ['why' => $eff['why'], 'kr' => $eff['rev'], 'pages' => isset($out['pages']) ? (int) $out['pages'] : 0, 't' => $now]);
        }
        return $out;
    }
}

if (!function_exists('wpc_lever_setting_keys')) {
    function wpc_lever_setting_keys($name)
    {
        $map = [
            'lazy_skip'     => ['lazySkipCount'],
            'delay_timeout' => ['delay-js-v3-timeout', 'maximum-mobile'],
            'delay_js'      => ['delay-js-v3', 'delay-js-v2', 'delay-js'],
            'delay_onload'  => ['maximum-mobile'],
            'menu_early'    => ['maximum-mobile'],
            'fonts_origin'  => ['replace-fonts'],
            'fetchpriority' => ['fetchpriority-high'],
            'lcp_density_cap' => ['retina'],
            'page_cache'    => ['cache.advanced'],
        ];
        return isset($map[(string) $name]) ? $map[(string) $name] : [];
    }
}

if (!function_exists('wpc_lever_on_only_setting_keys')) {
    function wpc_lever_on_only_setting_keys($name)
    {
        return (string) $name === 'delay_timeout' ? ['maximum-mobile'] : [];
    }
}

if (!function_exists('wpc_lever_kill_names')) {

    function wpc_lever_kill_names()
    {
        return ['delay_js'];
    }
}

if (!function_exists('wpc_lever_value_off')) {
    function wpc_lever_value_off($value)
    {
        foreach ((array) $value as $one) {
            if (in_array($one, [0, '0', 'off', false], true)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('wpc_lever_recorded_only_names')) {
    function wpc_lever_recorded_only_names()
    {
        return ['delay_js'];
    }
}

if (!function_exists('wpc_lever_blocked')) {
    function wpc_lever_blocked($name, $value = null)
    {
        if (!function_exists('wpc_setting_chosen')) {
            return false;
        }
        if ($value !== null && in_array((string) $name, wpc_lever_kill_names(), true) && wpc_lever_value_off($value)) {
            return false;
        }
        $recorded_only = in_array((string) $name, wpc_lever_recorded_only_names(), true);
        $chosen = $recorded_only ? get_option('wpc_settings_chosen', []) : [];
        $on_only = wpc_lever_on_only_setting_keys($name);
        foreach (wpc_lever_setting_keys($name) as $key) {
            if (in_array($key, $on_only, true)) {
                $stored = get_option(defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings', []);
                if (!is_array($stored) || empty($stored[$key]) || $stored[$key] != '1') {
                    continue;
                }
            }
            if ($recorded_only ? (is_array($chosen) && isset($chosen[$key]) && (int) $chosen[$key] > 0) : wpc_setting_chosen($key)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('wpc_lever_path_norm')) {
    function wpc_lever_path_norm($path)
    {
        $path = rtrim(rawurldecode((string) $path), '/');
        return '/' . ltrim($path, '/');
    }
}

if (!function_exists('wpc_lever_request_uri')) {
    function wpc_lever_request_uri()
    {
        $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
        return function_exists('wp_unslash') ? (string) wp_unslash($uri) : $uri;
    }
}

if (!function_exists('wpc_lever_request_path')) {
    function wpc_lever_request_path()
    {
        $uri = wpc_lever_request_uri();
        if ($uri === '') {
            return null;
        }
        $q = strpos($uri, '?');
        $path = rawurldecode($q === false ? $uri : substr($uri, 0, $q));
        $home = function_exists('home_url') && function_exists('wp_parse_url') ? rtrim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/') : '';
        if ($home !== '' && ($path === $home || strpos($path, $home . '/') === 0)) {
            $path = substr($path, strlen($home));
        }
        return wpc_lever_path_norm($path);
    }
}

if (!function_exists('wpc_lever_in_scope')) {
    function wpc_lever_in_scope($scope)
    {
        return wpc_lever_scope_admits($scope);
    }

    function wpc_lever_scope_admits($scope, $path = false)
    {
        if (empty($scope) || !is_array($scope)) {
            return true;
        }
        if ($path === false) {
            $path = wpc_lever_request_path();
        }
        if ($path === null) {
            return false;
        }
        foreach ($scope as $one) {
            if (wpc_lever_path_norm($one) === $path) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('wpc_lever_sign')) {
    function wpc_lever_sign($key, $path, $lever_query, $exp)
    {
        return hash_hmac('sha256', (string) $path . '|' . (string) $lever_query . '|' . (string) $exp, (string) $key);
    }
}

if (!function_exists('wpc_lever_test_request')) {
    function wpc_lever_test_request($now = null)
    {
        $uri = wpc_lever_request_uri();
        $pos = strpos($uri, '?');
        if ($pos === false || strpos($uri, 'wpc_sig=') === false) {
            return null;
        }
        static $memo = [];
        $memo_key = null;
        if ($now === null) {
            $memo_key = $uri . "\0" . (strpos($uri, 'wpc_preview=') !== false
                ? (string) get_current_blog_id()
                : (function_exists('wpc_v2_get_apikey') ? (string) wpc_v2_get_apikey() : ''));
        }
        if ($memo_key !== null && array_key_exists($memo_key, $memo)) {
            return $memo[$memo_key];
        }
        $verdict = wpc_lever_test_verify($uri, $pos, $now);
        if ($memo_key !== null) {
            $memo[$memo_key] = $verdict;
        }
        return $verdict;
    }
}

function wpc_policy_preview()
{
    if (strpos((string) ($_SERVER['REQUEST_URI'] ?? ''), 'wpc_preview=') === false
        || !function_exists('wpc_lever_test_request')) {
        return null;
    }
    return wpc_lever_test_request()['preview'] ?? null;
}

function wpc_policy_preview_payload($raw)
{
    if (!is_string($raw) || strlen($raw) > 6000) {
        return null;
    }
    $p = json_decode($raw, true, 4);
    if (!is_array($p) || !isset($p['on'], $p['off'], $p['kid'], $p['nonce'])
        || array_diff(array_keys($p), ['on', 'off', 'kid', 'nonce', 'serve', 'formats']) !== []
        || !is_string($p['kid']) || !preg_match('/^[a-f0-9]{16}$/D', $p['kid'])
        || !is_string($p['nonce']) || !preg_match('/^[a-f0-9]{32}$/D', $p['nonce'])) {
        return null;
    }
    foreach (['on', 'off'] as $list) {
        if (!is_array($p[$list]) || $p[$list] !== array_values($p[$list])) {
            return null;
        }
        foreach ($p[$list] as $name) {
            if (!is_string($name) || !preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $name)
                || in_array($name, wpc_policy_reserved_keys(), true)) {
                return null;
            }
        }
        $p[$list] = array_values(array_unique($p[$list]));
        sort($p[$list], SORT_STRING);
    }
    if (array_intersect($p['on'], $p['off']) !== []
        || (array_key_exists('serve', $p) && !in_array($p['serve'], ['edge', 'origin'], true))
        || (array_key_exists('formats', $p) && !in_array($p['formats'], ['webp', 'avif', 'off'], true))) {
        return null;
    }
    return $p;
}

function wpc_policy_preview_claim($nonce, $exp, $now)
{
    global $wpdb;
    if (!is_object($wpdb) || empty($wpdb->options)) {
        return false;
    }
    $prefix = 'wpc_preview_nonce_';
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
        $wpdb->esc_like($prefix) . '%', $now));
    return (int) $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
        $prefix . $nonce, (string) $exp)) === 1;
}

if (!function_exists('wpc_lever_test_verify')) {
    function wpc_lever_test_verify($uri, $pos, $now)
    {
        $path = substr($uri, 0, $pos);
        $query = substr($uri, $pos + 1);
        parse_str($query, $q);
        $sig = isset($q['wpc_sig']) && is_string($q['wpc_sig']) ? strtolower($q['wpc_sig']) : '';
        $exp = isset($q['wpc_exp']) && is_string($q['wpc_exp']) && ctype_digit($q['wpc_exp']) && strlen($q['wpc_exp']) <= 12 ? $q['wpc_exp'] : '';
        if (strlen($sig) !== 64 || !ctype_xdigit($sig) || $exp === '') {
            return null;
        }
        $t = $now === null ? time() : (int) $now;
        if ((int) $exp < $t || (int) $exp > $t + 600) {
            return null;
        }
        $preview = null;
        if (array_key_exists('wpc_preview', $q)) {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !preg_match('/(?:^|&)wpc_preview=/', $query)
                || (class_exists('wps_ic_url_key') && !wps_ic_url_key::queryIsPlain($query))
                || ($preview = wpc_policy_preview_payload($q['wpc_preview'])) === null) {
                return null;
            }
        }
        $params = [];
        foreach ($q as $k => $v) {
            if ($k !== 'wpc_preview' && strpos((string) $k, 'wpc_lever_') !== 0) {
                continue;
            }
            if (!is_string($v)) {
                return null;
            }
            $params[(string) $k] = $v;
        }
        if (empty($params)) {
            return null;
        }
        ksort($params, SORT_STRING);
        $pairs = [];
        foreach ($params as $k => $v) {
            $pairs[] = rawurlencode($k) . '=' . rawurlencode($v);
        }
        $key = function_exists('wpc_v2_get_apikey') ? (string) wpc_v2_get_apikey() : '';
        if ($key === '' || !hash_equals(wpc_lever_sign($key, $path, implode('&', $pairs), $exp), $sig)) {
            return null;
        }
        $out = ['exp' => (int) $exp, 'test' => 0, 'levers' => []];
        if ($preview !== null) {
            $kid = substr(hash('sha256', $key . '|' . home_url('/')), 0, 16);
            if (!hash_equals($kid, $preview['kid']) || !wpc_policy_preview_claim($preview['nonce'], (int) $exp, $t)) {
                return null;
            }
            $out['preview'] = [
                'set' => substr(hash('sha256', json_encode([$preview['on'], $preview['off']])), 0, 12),
                'cohorts' => array_fill_keys($preview['on'], 1) + array_fill_keys($preview['off'], 0),
            ] + array_intersect_key($preview, ['serve' => true, 'formats' => true]);
            unset($params['wpc_preview']);
        } elseif (function_exists('wpc_cmd_census')) {
            wpc_cmd_census('get:wpc_lever', 'key-hmac', true);
        }
        foreach ($params as $k => $v) {
            $n = substr($k, strlen('wpc_lever_'));
            if ($n === 'test') {
                $out['test'] = $v === '1' ? 1 : 0;
            } elseif (preg_match('/^[a-z][a-z0-9_]{0,39}$/', $n)) {
                $out['levers'][$n] = $v;
            }
        }
        return $out;
    }
}

if (!function_exists('wpc_lever_test_active')) {
    function wpc_lever_test_active()
    {
        return wpc_lever_test_request() !== null;
    }
}

if (!function_exists('wpc_lever')) {
    function wpc_lever($name, $device = null)
    {
        $name = (string) $name;
        $value = null;
        $set = false;
        $signed = wpc_lever_test_request();
        if (is_array($signed) && array_key_exists($name, $signed['levers'])) {
            $value = $signed['levers'][$name];
            $set = true;
        } else {
            $levers = wpc_policy_get('wpc_levers', null);
            if (is_array($levers) && isset($levers['levers'][$name]) && wpc_lever_in_scope(isset($levers['scope']) ? $levers['scope'] : [])) {
                $value = $levers['levers'][$name];
                if (is_array($value)) {
                    if ($device !== 'mobile' && $device !== 'desktop') {
                        $device = function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile() ? 'mobile' : 'desktop';
                    }
                    $value = isset($value[$device]) && is_scalar($value[$device]) ? $value[$device] : null;
                }
                $set = $value !== null;
            }
        }
        if (!$set) {
            return wpc_lever_cohort_on($name) ? 1 : null;
        }
        if (wpc_lever_blocked($name, $value)) {
            return null;
        }
        return $value;
    }
}

if (!function_exists('wpc_lever_num')) {
    function wpc_lever_num($name, $default, $min, $max, $device = null)
    {
        try {
            return wpc_lever_num_pick(wpc_lever($name, $device), $default, $min, $max);
        } catch (\Throwable $e) {
            return $default;
        }
    }

    function wpc_lever_num_pick($value, $default, $min, $max)
    {
        if (is_array($value)) {
            $device = function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile() ? 'mobile' : 'desktop';
            $value = isset($value[$device]) && is_scalar($value[$device]) ? $value[$device] : null;
        }
        if ($value === null || is_bool($value) || !is_numeric($value) || !is_finite((float) $value)) {
            return $default;
        }
        $n = max((float) $min, min((float) $max, (float) $value));
        return is_float($default) ? $n : (int) round($n);
    }
}

if (!function_exists('wpc_df_seen')) {
    function wpc_df_seen()
    {
        if (!function_exists('wpc_df_list')) {
            return [];
        }
        $seen = [];
        foreach (wpc_df_list() as $name => $rule) {
            if (function_exists($name)) {
                try {
                    $native = (new \ReflectionFunction($name))->isInternal();
                } catch (\Throwable $e) {
                    $native = true;
                }
                if ($native) {
                    continue;
                }
                if (strpos($name, 'opcache_') === 0 && !extension_loaded('Zend OPcache')) {
                    continue;
                }
                $seen[] = $name;
                continue;
            }
            $provided = strpos($name, 'opcache_') === 0 ? extension_loaded('Zend OPcache') : ($name === 'fastcgi_finish_request' && PHP_SAPI === 'fpm-fcgi');
            if ($rule === 'missing' || is_callable($name) || $provided) {
                $seen[] = $name;
            }
        }
        sort($seen);
        return $seen;
    }
}

if (!function_exists('wpc_features_effective')) {
    function wpc_features_effective()
    {
        $settings = defined('WPS_IC_SETTINGS') && function_exists('get_option') ? get_option(WPS_IC_SETTINGS, []) : [];
        $settings = is_array($settings) ? $settings : [];
        $levered = function_exists('wpc_levered_settings') ? wpc_levered_settings($settings) : $settings;
        $levered = is_array($levered) ? $levered : [];
        $shed = function_exists('wpc_safe_mode') && wpc_safe_mode();
        $dev = isset($settings['developer_mode']) && (string) $settings['developer_mode'] === '1';
        $delay = !$shed && class_exists('wps_ic_js_delay_v3') && wps_ic_js_delay_v3::wpc_delay_master_on($levered);
        $mode = 'off';
        if ($delay) {
            $mode = wps_ic_js_delay_v3::wpc_aggr_live() ? 'aggressive' : 'standard';
        }
        $cdn = !$shed && function_exists('wpc_cdn_drives_images') && wpc_cdn_drives_images();
        $cache = function_exists('wpc_page_cache_blocked_settings') ? wpc_page_cache_blocked_settings($settings) : $settings;
        return [
            'critical_css'      => !$shed && function_exists('wpc_crit_state') && wpc_crit_state() === 'on' ? 1 : 0,
            'delay_js'          => $delay ? 1 : 0,
            'delay_js_mode'     => $mode,
            'cdn_drives_images' => $cdn ? 1 : 0,
            'page_cache'        => !$shed && !$dev && isset($cache['cache']['advanced']) && (string) $cache['cache']['advanced'] === '1' ? 1 : 0,
            'lazy'              => !$shed && isset($levered['lazy']) && (string) $levered['lazy'] === '1' ? 1 : 0,
            'auto_mode'         => function_exists('wpc_auto_mode_on') && wpc_auto_mode_on() ? 1 : 0,
        ];
    }
}

if (!function_exists('wpc_policy_echo_fields')) {
    function wpc_policy_echo_fields()
    {
        $f = [
            'policy_version'      => (int) wpc_policy_version(),
            'levers_rev_seen'     => 0,
            'levers_unknown'      => [],
            'levers_overridden'   => [],
            'plain_paths_seen'    => wpc_policy_cohort('plain_paths'),
            'encode_on_view_seen' => wpc_policy_cohort('encode_on_view'),
            'tls_verify_seen'     => wpc_policy_cohort('tls_verify'),
            'eov_formats_off_seen' => wpc_policy_cohort('eov_formats_off'),
            'constrained_host_seen' => function_exists('wpc_is_constrained_host') && wpc_is_constrained_host() ? 1 : 0,
        ];
        $f['policy_version_seen'] = $f['policy_version'];
        $storedPolicy = wpc_policy_stored();
        if (!empty($storedPolicy['trial_until'])) {
            $now = time();
            $trials = [];
            foreach ($storedPolicy['trial_until'] as $name => $until) {
                $trials[$name] = ['trial_until' => $until, 'state' => $until > $now ? 'active' : 'expired'];
            }
            $f['cohort_trials'] = (object) $trials;
        }
        if (is_array($storedPolicy) && isset($storedPolicy['pages'])) {
            $served = wpc_policy_pages_served();
            $pagesState = get_option('wpc_policy_pages', []);
            $f['pages'] = (string) $served['mode'];
            $f['pages_setting'] = (string) wpc_policy_pages_value();
            $f['pages_refused'] = is_array($pagesState) && !empty($pagesState['refused']) ? (string) $pagesState['refused'] : (string) $served['floor'];
            $f['pages_edge'] = $served['floor'] !== '' ? (string) $served['floor'] : (function_exists('wpc_cf_devkey_proof') ? (string) wpc_cf_devkey_proof()['why'] : 'no-proof');
        }
        $seen = [];
        foreach ((array) wpc_policy_get('cohorts', []) as $name => $v) {
            $seen[(string) $name] = (int) $v === 1 ? 1 : 0;
        }
        $f['cohorts_seen'] = (object) $seen;
        $pull = (array) get_option('wpc_policy23_pull_last', []);
        $f['policy_pull_last'] = [
            'at' => (int) ($pull['at'] ?? 0),
            'reason' => (string) ($pull['reason'] ?? ''),
            'ok' => (int) ($pull['ok'] ?? 0),
            'stage' => (string) ($pull['stage'] ?? ''),
        ];
        $f['pull_retry_at'] = (int) get_option('wpc_policy23_pull_retry_at', 0);
        $f['pull_fails'] = (int) get_option('wpc_policy23_pull_fails', 0);
        $f['pull_owed'] = (int) get_option('wpc_policy23_resync_owed', 0);
        $f['pull_served'] = (int) get_option('wpc_policy23_resync_served', 0);
        if (class_exists('wps_cacheHtml') && method_exists('wps_cacheHtml', 'policyHomeCopy')) {
            $f['home_copy'] = wps_cacheHtml::policyHomeCopy();
        }
        if ((string) wpc_policy_get('source', '') === 'builtin') {
            $f['cohorts_builtin_seen'] = 1;
        }
        $f['wpc_lists'] = (object) wpc_policy_lists_counts();
        $f['policy_effective'] = ['serve' => (string) wpc_policy_serve(), 'land' => (string) wpc_policy_land()];
        $levers = wpc_policy_get('wpc_levers', null);
        if (is_array($levers)) {
            $f['levers_rev_seen'] = (int) $levers['rev'];
            foreach (array_keys($levers['levers']) as $name) {
                if (!in_array($name, wpc_lever_acting_names(), true) && !wpc_policy_device_companion_of((string) $name, $f['cohorts_seen'])) {
                    $f['levers_unknown'][] = (string) $name;
                }
                if (wpc_lever_blocked($name, $levers['levers'][$name])) {
                    $f['levers_overridden'][] = (string) $name;
                }
            }
        }
        if (function_exists('wpc_connected_at') && wpc_connected_at() > 0) {
            $f['connected_at'] = gmdate('Y-m-d\TH:i:s\Z', wpc_connected_at());
        }
        if (function_exists('wpc_auto_mode_on')) {
            $f['auto_mode'] = wpc_auto_mode_on() ? 1 : 0;
        }
        $tls = function_exists('get_option') ? get_option('wpc_tls_verify_fail', null) : null;
        if (is_array($tls) && (int) ($tls['at'] ?? 0) > 0) {
            $f['tls_verify_fail_at'] = gmdate('Y-m-d\TH:i:s\Z', (int) $tls['at']);
        }
        $mismatch = function_exists('get_option') ? get_option('wpc_cb_sig_mismatch', null) : null;
        $f['sig_mismatch_seen'] = is_array($mismatch) ? max(0, (int) ($mismatch['n'] ?? 0)) : 0;
        if (is_array($mismatch) && (int) ($mismatch['at'] ?? 0) > 0) {
            $f['sig_mismatch_at'] = gmdate('Y-m-d\TH:i:s\Z', (int) $mismatch['at']);
        }
        if (function_exists('wpc_crit_off_state')) {
            $off = wpc_crit_off_state();
            if (is_array($off)) {
                $f['crit_off'] = $off;
            }
        }
        $f['critical_css_on'] = (int) wpc_policy_cohort('critical_css_on');
        $f['crit_plan_override'] = (int) wpc_policy_cohort('crit_plan_override');
        if (function_exists('wpc_crit_effective')) {
            $f['crit_effective'] = wpc_crit_effective();
        }
        if (function_exists('wpc_sized_health_echo')) {
            $f = array_merge($f, wpc_sized_health_echo());
        }
        if (function_exists('wpc_site_noprescr_counts')) {
            $f = array_merge($f, wpc_site_noprescr_counts());
        }
        if (function_exists('wpc_host_cache_echo')) {
            $f = array_merge($f, wpc_host_cache_echo());
        }
        if (function_exists('wpc_crit_leg_echo')) {
            $f = array_merge($f, wpc_crit_leg_echo());
        }
        if (function_exists('wpc_vitals_push_echo')) {
            $f = array_merge($f, wpc_vitals_push_echo());
        }
        if (function_exists('wpc_front_door_echo')) {
            $f = array_merge($f, wpc_front_door_echo());
        } else {
            $f['front_door_ok'] = false;
            $f['front_door_reason'] = 'receiver_missing';
        }
        $f['features_effective'] = wpc_features_effective();
        $f['df_seen'] = wpc_df_seen();
        return $f;
    }
}

if (!function_exists('wpc_callback_sig_mismatch_note')) {
    function wpc_callback_sig_mismatch_note($uuid, array $tried, $why, $enforced)
    {
        $seen = function_exists('get_option') ? get_option('wpc_cb_sig_mismatch', null) : null;
        $n = is_array($seen) ? max(0, (int) ($seen['n'] ?? 0)) : 0;
        $fresh = is_array($seen) && abs(time() - (int) ($seen['at'] ?? 0)) < 60;
        if (!$fresh && function_exists('update_option')) {
            $n++;
            update_option('wpc_cb_sig_mismatch', ['n' => $n, 'at' => time()], false);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log($enforced ? 'callback-sig-refused' : 'callback-sig-mismatch', '', '',
                ['uuid' => substr((string) $uuid, 0, 8), 'tried' => implode('+', $tried), 'why' => (string) $why, 'n' => $n]);
        }
        return $n;
    }
}

if (!function_exists('wpc_policy_transition')) {
    function wpc_policy_transition($changed)
    {
        if (!is_array($changed) || empty($changed) || wpc_policy_preview() !== null) {
            return;
        }
        if (isset($changed['land']) && $changed['land'][1] === 'on' && $changed['land'][0] === 'off') {
            wpc_policy_materialize();
        }
        if (isset($changed['serve']) && function_exists('wpc_crit_invalidate')) {
            wpc_crit_invalidate('all', 'policy-serve', 'stale');
        }
        if (isset($changed['formats']) && function_exists('update_option')) {
            $s = get_option(WPS_IC_SETTINGS, []);
            $s = is_array($s) ? $s : [];
            $map = ['avif' => 'auto', 'webp' => 'webp', 'off' => 'off'];
            $rank = ['off' => 0, 'webp' => 1, 'avif' => 2];
            $want = $changed['formats'][1];
            if (isset($map[$want]) && class_exists('WPC_Delivery_Resolver') && defined('WPC_Delivery_Resolver::NEXTGEN_OPTION')) {
                $owner = (string) WPC_Delivery_Resolver::effective_ceiling($s);
                $owner_rank = isset($rank[$owner]) ? $rank[$owner] : 2;
                if ($rank[$want] < $owner_rank) {
                    $s[WPC_Delivery_Resolver::NEXTGEN_OPTION] = $map[$want];
                    if (function_exists('wpc_settings_written_as')) {
                        wpc_settings_written_as('policy', function () use ($s) {
                            update_option(WPS_IC_SETTINGS, $s);
                        });
                    } else {
                        update_option(WPS_IC_SETTINGS, $s);
                    }
                } elseif ($rank[$want] > $owner_rank && function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('policy-formats-kept', '', '', ['owner' => $owner, 'policy' => $want]);
                }
            }
        }
        if (isset($changed['serve']) || isset($changed['scope'])) {
            if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'purgeAllCache')) {
                try {
                    wps_ic_cache::purgeAllCache();
                } catch (\Throwable $e) {
                }
            }
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('policy-changed', '', '', ['changed' => $changed, 'version' => wpc_policy_version()]);
        }
        do_action('wpc_policy23_changed', $changed);
    }
}

if (!function_exists('wpc_v2_fetch_variants_list')) {
    function wpc_v2_fetch_variants_list($cursor = '', $limit = 200)
    {
        $orch   = function_exists('wpc_v2_orchestrator_url') ? wpc_v2_orchestrator_url() : '';
        $apikey = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        if ($orch === '' || $apikey === '') {
            return ['ok' => false, 'reason' => 'not_connected'];
        }
        $query = 'apikey=' . rawurlencode($apikey) . '&cursor=' . rawurlencode((string) $cursor) . '&limit=' . (int) $limit;

        $signed = 'apikey=' . $apikey . '&cursor=' . (string) $cursor . '&limit=' . (int) $limit;
        $resp = wp_remote_get(rtrim($orch, '/') . '/optimize-v2/variants/list?' . $query, [
            'timeout' => 15,
            'headers' => wpc_v2_service_sign($apikey, $signed),
        ]);
        if (is_wp_error($resp)) {
            return ['ok' => false, 'reason' => 'transport', 'detail' => preg_replace('~apikey=[^&\s]*~i', 'apikey=*', (string) $resp->get_error_message())];
        }
        $code = (int) wp_remote_retrieve_response_code($resp);
        $body = json_decode((string) wp_remote_retrieve_body($resp), true);
        if ($code < 200 || $code >= 300 || !is_array($body) || empty($body['ok'])) {
            return ['ok' => false, 'reason' => 'http_' . $code, 'detail' => is_array($body) && isset($body['error']) ? (string) $body['error'] : ''];
        }
        return [
            'ok'          => true,
            'entries'     => isset($body['entries']) && is_array($body['entries']) ? $body['entries'] : [],
            'next_cursor' => isset($body['next_cursor']) ? (string) $body['next_cursor'] : '',
            'total'       => isset($body['total']) ? (int) $body['total'] : 0,
        ];
    }
}

if (!function_exists('wpc_policy_store_entry_to_manifest')) {
    function wpc_policy_store_entry_to_manifest($e)
    {
        if (!is_array($e) || empty($e['path']) || empty($e['url'])) {
            return null;
        }
        $path = '/' . ltrim((string) $e['path'], '/');
        $ext  = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if ($ext !== 'avif' && $ext !== 'webp') {
            return null;
        }
        $stem = substr($path, 0, -(strlen($ext) + 1));
        $up   = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        $orig_ext = 'jpg';
        $rel = wpc_uploads_rel($stem);
        if (!empty($up['basedir']) && $rel !== '') {
            $rel = '/' . $rel;
            $src_stem = preg_replace('/-\d{2,4}x\d{2,4}$/', '', $rel);

            $source = function_exists('wpc_v2_source_beside') ? wpc_v2_source_beside(rtrim($up['basedir'], '/') . $src_stem . '.' . $ext) : '';
            if ($source !== '') {
                $orig_ext = strtolower((string) pathinfo($source, PATHINFO_EXTENSION));
            }
        }
        $home = function_exists('site_url') ? rtrim(site_url(), '/') : '';
        return [
            'origin_url' => $home . $stem . '.' . $orig_ext,
            'filename'   => basename($path),
            'sizeLabel'  => '',
            'format'     => $ext,
            'fetchUrl'   => (string) $e['url'],
            'sha256'     => isset($e['sha256']) ? (string) $e['sha256'] : '',
            'bytes'      => isset($e['bytes']) ? (int) $e['bytes'] : 0,
            'lazy_cdn'   => 1,
        ];
    }
}

if (!function_exists('wpc_policy_materialize')) {
    function wpc_policy_materialize($cursor = '')
    {
        if (!apply_filters('wpc_policy23_materialize_on', true)) {
            return 0;
        }
        if (function_exists('update_site_option')) {
            update_site_option('wpc_v2_pull_enabled', 1);
        }
        $landed = 0;
        $refused = [];
        $list = wpc_v2_fetch_variants_list($cursor, 200);
        if (!empty($list['ok'])) {
            foreach ($list['entries'] as $e) {
                $m = wpc_policy_store_entry_to_manifest($e);
                if ($m === null) {
                    continue;
                }
                if (function_exists('wpc_v2_lazy_cdn_ingest_state')) {
                    $state = wpc_v2_lazy_cdn_ingest_state($m);
                    if ($state === 'landed') {
                        $landed++;
                    } elseif ($state === 'refused' && count($refused) < 50) {
                        $refused[] = wpc_v2_failed_receipt_row(
                            '',
                            '',
                            $m['format'],
                            isset($GLOBALS['wpc_v2_lazy_last_outcome']) ? (string) $GLOBALS['wpc_v2_lazy_last_outcome'] : 'refused',
                            $m['sha256']
                        );
                    }
                } elseif (function_exists('wpc_v2_lazy_cdn_ingest') && wpc_v2_lazy_cdn_ingest($m)) {
                    $landed++;
                }
            }
            if (!empty($refused) && function_exists('wpc_v2_pull_manifest_ack')) {
                wpc_v2_pull_manifest_ack([], ['seen' => count($list['entries']), 'ingested' => $landed, 'failed' => $refused]);
            }
            if ($list['next_cursor'] !== '') {
                if (!(function_exists('wpc_pl_sched') && wpc_pl_sched(time() + 5, WPC_POLICY_MATERIALIZE_HOOK, [$list['next_cursor']]))
                    && function_exists('wp_schedule_single_event')) {
                    wp_schedule_single_event(time() + 5, WPC_POLICY_MATERIALIZE_HOOK, [$list['next_cursor']]);
                }
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('policy-materialize', '', '', ['source' => 'store', 'landed' => $landed, 'refused' => count($refused), 'entries' => count($list['entries']), 'next' => $list['next_cursor'] !== '' ? 1 : 0]);
            }
            return $landed;
        }
        if (function_exists('wpc_v2_pull_set_cursor')) {
            wpc_v2_pull_set_cursor(0);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('policy-materialize', '', '', ['source' => 'manifest', 'reason' => isset($list['reason']) ? $list['reason'] : '']);
        }
        if (function_exists('wpc_pl_sched')) {
            wpc_pl_sched(time() + 5, 'wpc_v2_pull_cron');
        } elseif (function_exists('wp_schedule_single_event')) {
            wp_schedule_single_event(time() + 5, 'wpc_v2_pull_cron');
        }
        return $landed;
    }
    add_action(WPC_POLICY_MATERIALIZE_HOOK, 'wpc_policy_materialize', 10, 1);
}
if (!function_exists('wpc_policy_tighten')) {
    function wpc_policy_tighten($key, $value)
    {
        if (wpc_policy_preview() !== null) {
            return false;
        }
        $local = wpc_policy_local();
        if ($key === 'serve') {
            if ($value === 'origin') {
                $local['serve'] = 'origin';
            } else {
                unset($local['serve']);
            }
        } elseif ($key === 'land') {
            if ($value === 'on') {
                $local['land'] = 'on';
            } else {
                unset($local['land']);
            }
        } else {
            return false;
        }
        $before = wpc_policy();
        update_option(WPC_POLICY_LOCAL_OPTION, $local, false);
        $after = $before;
        $after[$key] = $value;
        $stored = wpc_policy_stored();
        if ($key === 'serve' && $value !== 'origin') {
            $after['serve'] = is_array($stored) && isset($stored['serve']) ? $stored['serve'] : wpc_policy_defaults()['serve'];
        }
        if ($key === 'land' && $value !== 'on') {
            $after['land'] = is_array($stored) && isset($stored['land']) ? $stored['land'] : 'on';
        }
        if ($after[$key] !== $before[$key]) {
            wpc_policy_transition([$key => [$before[$key], $after[$key]]]);
        }
        return true;
    }
}

if (!function_exists('wpc_policy_resync')) {
    function wpc_policy_resync()
    {
        if (!function_exists('wpc_v2_config_sync_site')) {
            return false;
        }
        $r = wpc_v2_config_sync_site();
        return !(is_array($r) && isset($r['reason']) && $r['reason'] === 'not_connected');
    }
}

if (!function_exists('wpc_policy_schedule_resync')) {
    function wpc_policy_schedule_resync($delay = 5, $sooner = false)
    {
        $at = time() + (int) $delay;
        $scheduled = function_exists('wp_next_scheduled') ? wp_next_scheduled(WPC_POLICY_RESYNC_HOOK) : false;
        if ($scheduled !== false) {
            if (!$sooner || $scheduled <= $at || !wp_unschedule_event($scheduled, WPC_POLICY_RESYNC_HOOK)) {
                return false;
            }
        }
        if (!$sooner && function_exists('wpc_pl_sched') && wpc_pl_sched($at, WPC_POLICY_RESYNC_HOOK)) {
            return true;
        }
        if (function_exists('wp_schedule_single_event')) {
            if (wp_schedule_single_event($at, WPC_POLICY_RESYNC_HOOK)) {
                return true;
            }
            if ($scheduled !== false && !wp_next_scheduled(WPC_POLICY_RESYNC_HOOK)) {
                wp_schedule_single_event($scheduled, WPC_POLICY_RESYNC_HOOK);
            }
        }
        return false;
    }
}

if (!function_exists('wpc_policy_clock')) {

    function wpc_policy_clock()
    {
        return microtime(true);
    }
}

if (!function_exists('wpc_policy_sleep')) {

    function wpc_policy_sleep($seconds)
    {
        usleep((int) round(max(0.0, (float) $seconds) * 1000000));
    }
}

if (!function_exists('wpc_policy_now_ms')) {

    function wpc_policy_now_ms()
    {
        return (int) round(wpc_policy_clock() * 1000);
    }
}

if (!function_exists('wpc_policy_opt_fresh')) {

    function wpc_policy_opt_fresh($key, $default = 0)
    {
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete($key, 'options');
        }
        return get_option($key, $default);
    }
}

if (!function_exists('wpc_policy_note_wake')) {

    function wpc_policy_note_wake()
    {
        $run   = wpc_policy_opt_fresh('wpc_policy23_resync_run', null);
        $floor = max((int) wpc_policy_opt_fresh('wpc_policy23_resync_owed', 0), is_array($run) ? (int) $run['start'] : 0);
        $mark  = max(wpc_policy_now_ms(), $floor + 1);
        update_option('wpc_policy23_resync_owed', $mark, false);
        return $mark;
    }
}

if (!function_exists('wpc_policy_owed')) {

    function wpc_policy_owed()
    {
        $owed = (int) wpc_policy_opt_fresh('wpc_policy23_resync_owed', 0);
        return $owed > (int) wpc_policy_opt_fresh('wpc_policy23_resync_served', 0) ? $owed : 0;
    }
}

if (!function_exists('wpc_policy_claim')) {
    function wpc_policy_claim($key, $value, $stale)
    {
        global $wpdb;
        $held = wpc_policy_opt_fresh($key, null);
        $at   = is_array($held) ? (int) (isset($held['at']) ? $held['at'] : 0) : (int) $held;
        if ($at > 0 && time() - $at < (int) $stale) {
            return false;
        }
        $encoded = is_array($value) ? serialize($value) : (string) $value;
        if ($held === null) {
            $query = $wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $key, $encoded);
        } else {
            $previous = is_array($held) ? serialize($held) : (string) $held;
            $query = $wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $encoded, $key, $previous);
        }
        if ((int) $wpdb->query($query) !== 1) {
            return false;
        }
        wp_cache_delete($key, 'options');
        wp_cache_delete('notoptions', 'options');
        return true;
    }
}

if (!function_exists('wpc_policy_change_owned_claim')) {
    function wpc_policy_claim_by_token($key, $token)
    {
        $held = wpc_policy_opt_fresh($key, null);
        return $token !== '' && is_array($held) && ($held['token'] ?? '') === $token ? $held : null;
    }

    function wpc_policy_change_owned_claim($key, $token, $renew = false)
    {
        global $wpdb;
        $held = wpc_policy_claim_by_token($key, $token);
        if ($held === null) {
            return false;
        }
        $previous = serialize($held);
        if ($renew) {
            $held['at'] = time();
            $next = serialize($held);
            if ($next === $previous) {
                return true;
            }
            $query = $wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = %s", $next, $key, $previous);
        } else {
            $query = $wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND BINARY option_value = %s", $key, $previous);
        }
        if ((int) $wpdb->query($query) !== 1) {
            return false;
        }
        wp_cache_delete($key, 'options');
        wp_cache_delete('notoptions', 'options');
        return true;
    }
}

if (!function_exists('wpc_policy_config_claim')) {
    function wpc_policy_config_claim()
    {
        $key = 'wpc_policy23_resync_run';
        $site = wpc_lock_name($key);
        if (isset($GLOBALS['wpc_policy_config_claims'][$site]) || !wpc_worker_lock($key, 0)) {
            return null;
        }
        try {
            $claim = [
                'start' => max(wpc_policy_now_ms(), (int) wpc_policy_opt_fresh('wpc_policy23_resync_owed', 0)),
                'at' => time(),
                'token' => bin2hex(random_bytes(16)),
            ];
            if (!wpc_policy_claim($key, $claim, 120)) {
                return null;
            }
            $GLOBALS['wpc_policy_config_claims'][$site] = $claim['token'];
            return $claim;
        } finally {
            if (!isset($GLOBALS['wpc_policy_config_claims'][$site])) {
                wpc_worker_unlock($key);
            }
        }
    }

    function wpc_policy_config_owns(array $claim)
    {
        $key = 'wpc_policy23_resync_run';
        $site = wpc_lock_name($key);
        $token = $claim['token'] ?? '';
        return $token !== '' && ($GLOBALS['wpc_policy_config_claims'][$site] ?? '') === $token
            && wpc_policy_claim_by_token($key, $token) !== null;
    }

    function wpc_policy_config_release(array $claim)
    {
        $key = 'wpc_policy23_resync_run';
        $site = wpc_lock_name($key);
        if (($GLOBALS['wpc_policy_config_claims'][$site] ?? null) !== ($claim['token'] ?? '')) {
            return;
        }
        try {
            wpc_policy_change_owned_claim($key, $claim['token']);
        } finally {
            unset($GLOBALS['wpc_policy_config_claims'][$site]);
            wpc_worker_unlock($key);
        }
    }
}

if (!function_exists('wpc_policy_lane_ok')) {
    function wpc_policy_lane_ok($lane)
    {
        if ($lane === 'wake') {
            return !empty($GLOBALS['wpc_signed_wake_request']);
        }
        if ($lane === 'visit') {
            return !empty($GLOBALS['wpc_policy_visit_active']) && !empty($GLOBALS['wpc_response_released']);
        }
        return function_exists('wp_doing_cron') ? (bool) wp_doing_cron() : (defined('DOING_CRON') && DOING_CRON);
    }
}

if (!function_exists('wpc_policy_pull_run')) {

    function wpc_policy_pull_run($stage, $deadline = null, $clear_wake_backoff = null)
    {
        if ($stage === 'visit' && !wpc_policy_lane_ok('visit')) {
            return ['ran' => false, 'ok' => false, 'why' => 'lane'];
        }
        if (!function_exists('wpc_v2_config_sync_site')) {
            return ['ran' => false, 'ok' => false, 'why' => 'absent'];
        }
        $wake_pull = $stage === 'wake' && $clear_wake_backoff !== null && wpc_policy_lane_ok('wake');
        if (!$wake_pull && function_exists('wpc_mc_up') && !wpc_mc_up()) {
            return ['ran' => false, 'ok' => false, 'why' => 'mc_breaker_open'];
        }
        $claim = wpc_policy_config_claim();
        if ($claim === null) {
            return ['ran' => false, 'ok' => false, 'why' => 'busy'];
        }
        $start = $claim['start'];
        $t0 = wpc_policy_clock();
        try {
            if ($stage === 'visit') {
                if (!wpc_policy_visit_due(wpc_policy_visit_read_state())) {
                    return ['ran' => false, 'ok' => false, 'why' => 'not_due'];
                }
                if (!update_option('wpc_policy23_visit_at', (int) wpc_policy_clock(), false)) {
                    return ['ran' => false, 'ok' => false, 'why' => 'visit_claim'];
                }
            } else {
                if (!$wake_pull && (int) wpc_policy_opt_fresh('wpc_policy23_pull_retry_at', 0) > time()) {
                    return ['ran' => false, 'ok' => false, 'why' => 'backoff'];
                }
                if (in_array($stage, ['periodic', 'self-poll', 'key-repair'], true) ? ($stage === 'periodic' && !wpc_policy_poll_due(true)) : wpc_policy_owed() === 0) {
                    return ['ran' => false, 'ok' => false, 'why' => 'not_due'];
                }
            }
            if ($stage === 'self-poll') {
                if (!wpc_wake_self_poll_due()) { return ['ran' => false, 'ok' => false, 'why' => 'not_due']; }
                update_option('wpc_wake_self_attempt', time(), false);
            }
            $key_owed = (bool) get_option('wpc_wake_key_owed', false);
            if ($stage === 'key-repair') {
                if (!$key_owed || time() - (int) wpc_policy_opt_fresh('wpc_wake_key_attempt', 0) < 900) {
                    return ['ran' => false, 'ok' => false, 'why' => 'not_due'];
                }
                update_option('wpc_wake_key_attempt', time(), false);
            }
            $claim['stage'] = $stage;
            $claim['deadline'] = $deadline;
            if ($wake_pull) {
                $claim['bypass_mc'] = true;
                if ($clear_wake_backoff) {
                    delete_option('wpc_policy23_pull_retry_at');
                }
            }
            $r = wpc_v2_config_sync_site($claim);
            if (!wpc_policy_config_owns($claim)) {
                return ['ran' => true, 'ok' => false, 'why' => 'claim_lost'];
            }
            $ok     = is_array($r) && !empty($r['ok']);
            $reason = is_array($r) && isset($r['reason']) ? (string) $r['reason'] : '';
            if ($ok) {
                update_option('wpc_policy23_pulled_at', time(), false);
                update_option('wpc_policy23_resync_served', max($start, (int) wpc_policy_opt_fresh('wpc_policy23_resync_served', 0)), false);
                delete_option('wpc_policy23_pull_fails');
                delete_option('wpc_policy23_pull_retry_at');
            } elseif ($reason === 'not_connected') {
                update_option('wpc_policy23_resync_served', max($start, (int) wpc_policy_opt_fresh('wpc_policy23_resync_served', 0)), false);
            } else {
                $fails = (int) get_option('wpc_policy23_pull_fails', 0) + 1;
                update_option('wpc_policy23_pull_fails', $fails, false);
                update_option('wpc_policy23_pull_retry_at', time() + min(900, 30 * (1 << min($fails - 1, 5))), false);
            }
            update_option('wpc_policy23_pull_last', [
                'at' => time(), 'reason' => explode(':', $reason, 2)[0], 'ok' => $ok ? 1 : 0, 'stage' => $stage,
            ], false);
            if (isset($r['confirm_policy'])) {
                $confirmPolicy = $r['confirm_policy'];
                $confirmPolicy();
            }
        } finally {
            wpc_policy_config_release($claim);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('policy-pull-' . $stage, '', '', [
                'ok'     => $ok ? 1 : 0,
                'reason' => $reason,
                'http'   => is_array($r) && isset($r['http_code']) ? (int) $r['http_code'] : 0,
                'ms'     => (int) round((wpc_policy_clock() - $t0) * 1000),
                'owed'   => wpc_policy_owed() > 0 ? 1 : 0,
                'policy' => function_exists('wpc_policy_version') ? (int) wpc_policy_version() : -1,
            ]);
        }
        return ['ran' => true, 'ok' => $ok, 'why' => $reason];
    }
}

if (!function_exists('wpc_policy_drain_owed')) {

    function wpc_policy_drain_owed($lane, $clear_wake_backoff = null)
    {
        if (!wpc_policy_lane_ok($lane) || wpc_policy_owed() === 0) {
            return 0;
        }
        if ($lane === 'wake' && empty($GLOBALS['wpc_response_released'])) {
            wpc_policy_schedule_resync(5, $clear_wake_backoff === true);
            return 0;
        }
        $waits    = $lane === 'wake';
        $quiet_ms = (int) round(max(0.0, (float) apply_filters('wpc_policy_settle_s', 3)) * 1000);
        $deadline = wpc_policy_clock() + max(0.0, (float) apply_filters('wpc_policy_drain_cap_s', 20));
        $pulls    = 0;
        $halted   = '';
        $drainer = 'wpc_policy23_resync_drainer';
        $token = bin2hex(random_bytes(16));
        if (wpc_policy_claim($drainer, ['at' => time(), 'token' => $token], 120)) {
            try {
                while ($pulls < 2) {
                    $wake_backoff = $pulls === 0 && $lane === 'wake' ? $clear_wake_backoff : null;
                    if ($wake_backoff === null && (int) get_option('wpc_policy23_pull_retry_at', 0) > time()) {
                        $halted = 'backoff';
                        break;
                    }
                    while ($waits && ($owed = wpc_policy_owed()) > 0 && wpc_policy_now_ms() - $owed < $quiet_ms && wpc_policy_clock() < $deadline) {
                        wpc_policy_sleep(0.25);
                    }
                    if (wpc_policy_owed() === 0) {
                        break;
                    }
                    $res = wpc_policy_pull_run($pulls === 0 ? $lane : 'trailing', null, $wake_backoff);
                    if (!$res['ran']) {
                        if ($res['why'] === 'busy' && $waits && wpc_policy_clock() < $deadline) {
                            wpc_policy_sleep(0.5);
                            if (wpc_policy_change_owned_claim($drainer, $token, true)) {
                                continue;
                            }
                        }
                        $halted = (string) $res['why'];
                        break;
                    }
                    $pulls++;
                    if (!$res['ok']) {
                        $halted = 'failed';
                        break;
                    }
                    if (!wpc_policy_change_owned_claim($drainer, $token, true)) {
                        break;
                    }
                }
            } finally {
                wpc_policy_change_owned_claim($drainer, $token);
            }
        }
        if (wpc_policy_owed() > 0) {
            $retry_in = (int) get_option('wpc_policy23_pull_retry_at', 0) - time();
            $sooner = $lane === 'wake' && $clear_wake_backoff === true && $pulls === 0 && $retry_in <= 0 && $halted !== 'mc_breaker_open';
            $delay = $sooner ? 5 : max(30, $retry_in);
            wpc_policy_schedule_resync($halted === 'mc_breaker_open' ? max(60, $delay) : $delay, $sooner);
        }
        return $pulls;
    }
}

if (!function_exists('wpc_policy_resync_run')) {

    function wpc_policy_resync_run()
    {
        return wpc_policy_drain_owed('cron');
    }
    add_action(WPC_POLICY_RESYNC_HOOK, 'wpc_policy_resync_run');
}

if (!function_exists('wpc_policy_poll_interval')) {

    function wpc_policy_poll_interval()
    {
        return max(600, (int) apply_filters('wpc_policy_poll_interval', 3600));
    }
}

if (!function_exists('wpc_policy_poll_jitter')) {

    function wpc_policy_poll_jitter($interval = null)
    {
        $interval = $interval === null ? wpc_policy_poll_interval() : max(1, (int) $interval);
        $seed = (function_exists('wpc_v2_get_apikey') ? (string) wpc_v2_get_apikey() : '') . '|' . (function_exists('site_url') ? (string) site_url() : '');
        return (int) (hexdec(substr(md5('wpc-policy-poll|' . $seed), 0, 8)) % $interval);
    }
}

if (!function_exists('wpc_policy_last_pull')) {
    function wpc_policy_last_pull($fresh = false)
    {
        $read = $fresh ? 'wpc_policy_opt_fresh' : 'get_option';
        return max((int) $read('wpc_policy23_pulled_at', 0), (int) $read('wpc_v2_config_synced_at', 0));
    }
}

if (!function_exists('wpc_policy_poll_due')) {

    function wpc_policy_poll_due($fresh = false)
    {
        $interval = wpc_policy_poll_interval();
        $last = wpc_policy_last_pull($fresh);
        return $last <= 0 || time() - $last >= $interval + wpc_policy_poll_jitter($interval);
    }
}

if (!function_exists('wpc_wake_self_poll_due')) {
    function wpc_wake_self_poll_due($check_age = true)
    {
        $wake = (int) get_option('wpc_policy23_resync_owed', 0);
        return wpc_policy_cohort('off_wake_self_poll') !== 1 && apply_filters('wpc_wake_self_poll', true) && ($wake <= 0 || time() - (int) ($wake / 1000) >= 900)
            && (!$check_age || (time() - wpc_policy_last_pull(true) >= 900
            && time() - (int) wpc_policy_opt_fresh('wpc_wake_self_attempt', 0) >= 900));
    }
}

if (!function_exists('wpc_policy_poll_tick')) {

    function wpc_policy_poll_tick()
    {
        if (wpc_policy_preview() !== null) {
            return false;
        }
        wpc_policy_trial_expire();
        if (function_exists('wpc_gen_repush_reconcile')) {
            wpc_gen_repush_reconcile();
        }
        if (!wpc_policy_lane_ok('cron')) {
            return false;
        }
        if (!function_exists('wpc_v2_get_apikey') || (string) wpc_v2_get_apikey() === '') {
            return false;
        }
        wpc_policy_visit_seed_state();
        if (get_option('wpc_wake_key_owed', false)) {
            $res = wpc_policy_pull_run('key-repair');
            if (!empty($res['ran'])) { return true; }
        }
        if (wpc_policy_owed() > 0) {
            return wpc_policy_drain_owed('cron') > 0;
        }
        if (!(function_exists('wpc_under_pressure') && wpc_under_pressure()) && wpc_wake_self_poll_due(false)) {
            if (!wpc_wake_self_poll_due()) { return false; }
            $res = wpc_policy_pull_run('self-poll');
            return !empty($res['ran']);
        }
        if (!wpc_policy_poll_due() || (int) get_option('wpc_policy23_pull_retry_at', 0) > time()) {
            return false;
        }
        $res = wpc_policy_pull_run('periodic');
        return !empty($res['ran']);
    }
    if (!function_exists('wpc_plan_purge_drain')) {
        function wpc_plan_purge_drain($unused = null)
        {
            if (function_exists('wpc_plan_purge_settle_owed')) {
                return wpc_plan_purge_settle_owed($unused);
            }
            if ($unused === 'kill' && function_exists('wp_schedule_single_event')) {
                wp_schedule_single_event(time() + 61, 'wpc_plan_purge_drain', ['kill']);
            }
            return null;
        }
    }
    if (!function_exists('wpc_plan_signal_pull_run')) {
        function wpc_plan_signal_pull_run($key = '', $pv = 0, $attempt = 1, $gen = '')
        {
            if ($gen !== '' && function_exists('wpc_plan_signal_run')) {
                return wpc_plan_signal_run($key, (int) $pv, max(1, (int) $attempt), $gen);
            }
            if (function_exists('wpc_plan_signal_repull')) {
                return wpc_plan_signal_repull($key, $pv, $attempt);
            }
            if (function_exists('wp_schedule_single_event')) {
                wp_schedule_single_event(time() + 61, 'wpc_plan_signal_pull', $gen === '' ? [$key, $pv, $attempt] : [$key, $pv, $attempt, $gen]);
            }
            return null;
        }
    }
    add_action('wpc_v2_pull_cron', 'wpc_policy_poll_tick', 30);
    add_action('wpc_policy23_poll', 'wpc_policy_poll_tick');
    add_action('wpc_v2_pull_cron', 'wpc_plan_purge_drain', 40);
    add_action('wpc_policy23_poll', 'wpc_plan_purge_drain', 40);
    add_action('wpc_plan_purge_drain', 'wpc_plan_purge_drain');
    add_action('wpc_plan_signal_pull', 'wpc_plan_signal_pull_run', 10, 4);
}

if (!function_exists('wpc_policy_poll_ensure')) {

    function wpc_policy_poll_ensure()
    {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_event')) {
            return;
        }
        $connected = function_exists('wpc_v2_get_apikey') && (string) wpc_v2_get_apikey() !== '';
        if (!$connected || wp_next_scheduled('wpc_v2_pull_cron')) {
            if (wp_next_scheduled('wpc_policy23_poll') && function_exists('wp_clear_scheduled_hook')) {
                wp_clear_scheduled_hook('wpc_policy23_poll');
            }
            return;
        }
        if (!wp_next_scheduled('wpc_policy23_poll')) {
            wp_schedule_event(time() + 60 + (wpc_policy_poll_jitter(300)), 'wpc_v2_5min', 'wpc_policy23_poll');
        }
    }
    add_action('init', 'wpc_policy_poll_ensure', 25);
}

if (!function_exists('wpc_policy_visit_state')) {
    function wpc_policy_visit_state()
    {
        $all = wp_cache_get('alloptions', 'options');
        $state = isset($all['wpc_policy23_visit_state']) ? maybe_unserialize($all['wpc_policy23_visit_state']) : null;
        return is_array($state) ? $state : [];
    }

    function wpc_policy_visit_read_state()
    {
        wp_cache_delete('notoptions', 'options');
        $policy = wpc_policy_opt_fresh(WPC_POLICY_OPTION, []);
        $account = wpc_policy_opt_fresh(WPS_IC_OPTIONS, []);
        $last = wpc_policy_last_pull(true);
        return [
            'off' => (int) ($policy['cohorts']['off_policy_visit_pull'] ?? 0) === 1,
            'connected' => !empty($account['api_key']),
            'last_seen' => $last > 0 ? $last : (int) wpc_policy_opt_fresh('wpc_connected_at', 0),
            'attempt_at' => (int) wpc_policy_opt_fresh('wpc_policy23_visit_at', 0),
            'retry_at' => (int) wpc_policy_opt_fresh('wpc_policy23_pull_retry_at', 0),
        ];
    }

    function wpc_policy_visit_refresh_state()
    {
        update_option('wpc_policy23_visit_state', wpc_policy_visit_read_state(), true);
    }

    function wpc_policy_visit_seed_state()
    {
        if (!wpc_policy_visit_state() && !is_array(get_option('wpc_policy23_visit_state', null))) {
            wpc_policy_visit_refresh_state();
        }
    }

    function wpc_policy_visit_connection_changed($old, $new)
    {
        if (($old['api_key'] ?? '') !== ($new['api_key'] ?? '')) {
            wpc_policy_visit_refresh_state();
        }
    }

    foreach ([WPC_POLICY_OPTION, 'wpc_connected_at', 'wpc_policy23_pulled_at', 'wpc_v2_config_synced_at', 'wpc_policy23_visit_at', 'wpc_policy23_pull_retry_at'] as $wpc_visit_option) {
        add_action('add_option_' . $wpc_visit_option, 'wpc_policy_visit_refresh_state', 10, 0);
        add_action('update_option_' . $wpc_visit_option, 'wpc_policy_visit_refresh_state', 10, 0);
        add_action('delete_option_' . $wpc_visit_option, 'wpc_policy_visit_refresh_state', 10, 0);
    }
    unset($wpc_visit_option);
    add_action('add_option_' . WPS_IC_OPTIONS, 'wpc_policy_visit_refresh_state', 20, 0);
    add_action('update_option_' . WPS_IC_OPTIONS, 'wpc_policy_visit_connection_changed', 20, 2);
    add_action('delete_option_' . WPS_IC_OPTIONS, 'wpc_policy_visit_refresh_state', 20, 0);
    add_action('admin_init', 'wpc_policy_visit_seed_state', 2, 0);
}

if (!function_exists('wpc_policy_visit_shutdown')) {
    function wpc_policy_visit_due(array $state)
    {
        if (!empty($state['off']) || empty($state['connected'])) {
            return false;
        }
        $now = (int) wpc_policy_clock();
        if ((int) ($state['retry_at'] ?? 0) > $now) {
            return false;
        }
        $interval = wpc_policy_poll_interval();
        $last = (int) ($state['last_seen'] ?? 0);
        $attempt = (int) ($state['attempt_at'] ?? 0);
        return ($last <= 0 || $now - $last >= 2 * $interval) && ($attempt <= 0 || $now - $attempt >= $interval);
    }

    function wpc_policy_visit_shutdown($sapi = null)
    {
        if ((defined('WPC_POLICY_VISIT_PULL_OFF') && WPC_POLICY_VISIT_PULL_OFF)
            || !function_exists('wpc_finish_request')
            || !empty($GLOBALS['wpc_signed_wake_request'])
            || (!function_exists('fastcgi_finish_request') && !function_exists('litespeed_finish_request'))) {
            return;
        }
        $state = wpc_policy_visit_state();
        $unseeded = $state === [];
        if (!$unseeded && !wpc_policy_visit_due($state)) {
            return;
        }
        if (!function_exists('wpc_render_guard_lane') || wpc_render_guard_lane($sapi) !== 'visitor'
            || wpc_policy_lane_ok('cron') || wp_doing_ajax() || isset($_GET['rest_route'])
            || !wpc_policy_visit_page_view() || wpc_render_self_started() !== ''
            || wpc_policy_cohort('off_policy_visit_pull') === 1
            || (function_exists('wpc_under_pressure') && wpc_under_pressure())
            || (function_exists('wpc_is_constrained_host') && wpc_is_constrained_host())
            || (is_callable(['wps_cdn_rewrite', 'wpc_render_breaker_tripped']) && wps_cdn_rewrite::wpc_render_breaker_tripped())) {
            return;
        }
        if (empty($GLOBALS['wpc_response_released']) && !wpc_finish_request()) {
            return;
        }
        @wpc_host_call('ignore_user_abort', true);
        if ($unseeded) {
            wpc_policy_visit_seed_state();
            if (!wpc_policy_visit_due(wpc_policy_visit_state())) {
                return;
            }
        }
        $GLOBALS['wpc_policy_visit_active'] = true;
        try {
            wpc_policy_pull_run('visit');
        } finally {
            unset($GLOBALS['wpc_policy_visit_active']);
        }
    }
    add_action('shutdown', 'wpc_policy_visit_shutdown', PHP_INT_MAX, 0);
}

if (!function_exists('wpc_v2_attachment_paths')) {
    function wpc_v2_attachment_paths($imageID)
    {
        $imageID = (int) $imageID;
        $paths = [];
        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        $base_path = !empty($up['baseurl']) ? rtrim((string) wp_parse_url($up['baseurl'], PHP_URL_PATH), '/') : '/wp-content/uploads';
        $file = function_exists('get_post_meta') ? (string) get_post_meta($imageID, '_wp_attached_file', true) : '';
        if ($file === '') {
            return $paths;
        }
        $dir = (strpos($file, '/') !== false) ? substr($file, 0, strrpos($file, '/') + 1) : '';
        $paths[] = $base_path . '/' . ltrim($file, '/');
        $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($imageID) : [];
        if (is_array($meta)) {
            if (!empty($meta['original_image'])) {
                $paths[] = $base_path . '/' . $dir . $meta['original_image'];
            }
            if (!empty($meta['sizes']) && is_array($meta['sizes'])) {
                foreach ($meta['sizes'] as $s) {
                    if (is_array($s) && !empty($s['file'])) {
                        $paths[] = $base_path . '/' . $dir . $s['file'];
                    }
                }
            }
        }
        if (class_exists('wps_ic_image_variants')) {
            $ext = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
            foreach (wps_ic_image_variants::landed_stems($imageID) as $name) {
                $paths[] = $base_path . '/' . $dir . $name . '.' . $ext;
            }
        }
        return array_values(array_unique($paths));
    }
}

if (!function_exists('wpc_v2_attachment_stems')) {
    function wpc_v2_attachment_stems($paths)
    {
        $stems = [];
        foreach ((array) $paths as $p) {
            $p = (string) $p;
            if ($p === '' || strpos($p, '.') === false) {
                continue;
            }
            $stem = preg_replace('/(?:-scaled)?(?:-\d+x\d+)?\.[a-z0-9]+$/i', '', $p);
            if (is_string($stem) && $stem !== '' && $stem !== $p) {
                $stems[$stem] = 1;
            }
        }
        foreach (array_keys($stems) as $stem) {
            if (preg_match('/^(.+)-\d+w$/', $stem, $m) && isset($stems[$m[1]])) {
                unset($stems[$stem]);
            }
        }
        return array_keys($stems);
    }
}
if (!function_exists('wpc_v2_forget_target')) {
    function wpc_v2_forget_target()
    {
        $orch   = function_exists('wpc_v2_orchestrator_url') ? wpc_v2_orchestrator_url() : '';
        $apikey = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        if ($orch === '' || $apikey === '' || !function_exists('wpc_v2_manifest_sign_body')) {
            return null;
        }
        return [rtrim($orch, '/'), $apikey];
    }

    function wpc_v2_forget_spool_edit(callable $edit)
    {
        $locked = function_exists('wpc_landed_purge_acquire_lock') ? wpc_landed_purge_acquire_lock(WPC_FORGET_SPOOL_LOCK_OPTION) : true;
        if (!$locked) {
            return null;
        }
        $spool = get_option(WPC_FORGET_SPOOL_OPTION, []);
        $spool = is_array($spool) ? $spool : [];
        $result = $edit($spool);
        if (empty($spool)) {
            delete_option(WPC_FORGET_SPOOL_OPTION);
        } else {
            update_option(WPC_FORGET_SPOOL_OPTION, $spool, false);
        }
        if (function_exists('wpc_landed_purge_release_lock')) {
            wpc_landed_purge_release_lock(WPC_FORGET_SPOOL_LOCK_OPTION);
        }
        return $result;
    }

    function wpc_v2_forget_limits()
    {
        $limits = function_exists('wpc_v2_landed_limits') ? wpc_v2_landed_limits() : [];
        return [
            'max_age'     => isset($limits['max_age']) ? (int) $limits['max_age'] : 259200,
            'backoff_max' => isset($limits['backoff_max']) ? (int) $limits['backoff_max'] : 3600,
        ];
    }

    function wpc_v2_forget_dropped($count, $why)
    {
        if ($count > 0 && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('variant-forget-dropped', '', '', ['n' => (int) $count, 'reason' => (string) $why]);
        }
    }

    function wpc_v2_forget_spool_key($imageID, $reason, $exact)
    {
        return (int) $imageID . ':' . (string) $reason . ($exact ? ':exact' : '');
    }

    function wpc_v2_forget_spool_merge(array &$spool, array $entry)
    {
        $key = wpc_v2_forget_spool_key($entry['id'], $entry['reason'], $entry['exact']);
        $had = isset($spool[$key]) && is_array($spool[$key]) ? $spool[$key] : [];
        $spool[$key] = [
            'id'     => (int) $entry['id'],
            'reason' => (string) $entry['reason'],
            'exact'  => $entry['exact'] ? 1 : 0,
            'paths'  => array_values(array_unique(array_merge(isset($had['paths']) ? (array) $had['paths'] : [], array_map('strval', $entry['paths'])))),
            't'      => isset($had['t']) ? (int) $had['t'] : time(),
            'lease'  => isset($had['lease']) ? (int) $had['lease'] : 0,
        ];
        $over = 0;
        if (count($spool) > 2000) {
            uasort($spool, function ($a, $b) { return (int) ($a['t'] ?? 0) - (int) ($b['t'] ?? 0); });
            $over = count($spool) - 2000;
            $spool = array_slice($spool, -2000, null, true);
        }
        return $over;
    }

    function wpc_v2_forget_spool_pending($entry = null, $take = false)
    {
        static $held = [];
        static $armed = false;
        if ($entry !== null) {
            if (!isset($entry['blog'])) {
                $entry['blog'] = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 0;
            }
            $held[] = $entry;
            if (!$armed && function_exists('add_action')) {
                $armed = true;
                add_action('shutdown', 'wpc_v2_forget_spool_drain_pending', 97);
            }
        }
        $out = $held;
        if ($take) {
            $held = [];
        }
        return $out;
    }

    function wpc_v2_forget_in_blog($blog, callable $run)
    {
        $switch = (int) $blog > 0 && function_exists('switch_to_blog') && function_exists('restore_current_blog')
            && function_exists('get_current_blog_id') && (int) get_current_blog_id() !== (int) $blog;
        if ($switch) {
            switch_to_blog((int) $blog);
        }
        try {
            return $run();
        } finally {
            if ($switch) {
                restore_current_blog();
            }
        }
    }

    function wpc_v2_forget_spool_drain_pending()
    {
        $held = wpc_v2_forget_spool_pending(null, true);
        if (empty($held)) {
            return [];
        }
        $byBlog = [];
        foreach ($held as $entry) {
            $byBlog[isset($entry['blog']) ? (int) $entry['blog'] : 0][] = $entry;
        }
        $keys = [];
        $kept = [];
        foreach ($byBlog as $blog => $entries) {
            $outcome = wpc_v2_forget_in_blog($blog, function () use ($entries) {
                $over = 0;
                $stored = null;
                for ($try = 0; $try < 3 && $stored === null; $try++) {
                    $stored = wpc_v2_forget_spool_edit(function (array &$spool) use ($entries, &$over) {
                        $keys = [];
                        foreach ($entries as $entry) {
                            $over += wpc_v2_forget_spool_merge($spool, $entry);
                            $keys[] = wpc_v2_forget_spool_key($entry['id'], $entry['reason'], $entry['exact']);
                        }
                        return $keys;
                    });
                }
                if ($stored !== null) {
                    wpc_v2_forget_dropped($over, 'cap');
                    return ['keys' => $stored, 'kept' => []];
                }
                $kept = [];
                foreach ($entries as $entry) {
                    if (!wpc_v2_forget_schedule(time() + 30, wpc_v2_forget_event_args($entry))) {
                        $kept[] = $entry;
                    }
                }
                return ['keys' => [], 'kept' => $kept];
            });
            $keys = array_merge($keys, $outcome['keys']);
            $kept = array_merge($kept, $outcome['kept']);
        }
        static $retried = false;
        foreach ($kept as $entry) {
            wpc_v2_forget_spool_pending($entry);
        }
        if (!empty($kept) && !$retried && function_exists('add_action')) {
            $retried = true;
            add_action('shutdown', 'wpc_v2_forget_spool_drain_pending', 99);
        }
        wpc_v2_forget_dropped(count($kept), 'unsaved');
        return $keys;
    }

    function wpc_v2_forget_spool_add($imageID, $reason, array $paths, $exact)
    {
        $entry = ['id' => (int) $imageID, 'reason' => (string) $reason, 'exact' => $exact ? 1 : 0, 'paths' => array_values($paths)];
        $key = wpc_v2_forget_spool_key($imageID, $reason, $exact);
        $over = 0;
        $stored = wpc_v2_forget_spool_edit(function (array &$spool) use ($entry, &$over) {
            $over = wpc_v2_forget_spool_merge($spool, $entry);
            return true;
        });
        if ($stored === null) {
            wpc_v2_forget_spool_pending($entry);
            return $key;
        }
        wpc_v2_forget_dropped($over, 'cap');
        return $key;
    }

    function wpc_v2_forget_event_args(array $entry)
    {
        $args = [(int) $entry['id'], (string) $entry['reason'], array_values((array) $entry['paths'])];
        if (!empty($entry['exact'])) {
            $args[] = true;
        }
        return $args;
    }

    function wpc_v2_forget_schedule($at, array $args)
    {
        if (function_exists('wpc_pl_sched') && wpc_pl_sched($at, WPC_VARIANT_FORGET_HOOK, $args)) {
            return true;
        }
        if (function_exists('wp_schedule_single_event')) {
            $queued = wp_schedule_single_event($at, WPC_VARIANT_FORGET_HOOK, $args);
            if ($queued !== false && !is_wp_error($queued)) {
                return true;
            }
            return function_exists('wp_next_scheduled') && wp_next_scheduled(WPC_VARIANT_FORGET_HOOK, $args) !== false;
        }
        return false;
    }

    function wpc_v2_forget_spool_claim()
    {
        $spool = get_option(WPC_FORGET_SPOOL_OPTION, []);
        if (!is_array($spool) || empty($spool)) {
            return [];
        }
        $expired = 0;
        $oldest = time() - wpc_v2_forget_limits()['max_age'];
        $batch = wpc_v2_forget_spool_edit(function (array &$spool) use ($oldest, &$expired) {
            $now = time();
            $room = 200;
            $batch = [];
            foreach ($spool as $key => $entry) {
                if (!is_array($entry) || empty($entry['paths']) || empty($entry['id'])) {
                    unset($spool[$key]);
                    continue;
                }
                if ((int) ($entry['t'] ?? 0) < $oldest) {
                    unset($spool[$key]);
                    $expired++;
                    continue;
                }
                if ((int) ($entry['lease'] ?? 0) > $now) {
                    continue;
                }
                if (empty($batch)) {
                    $batch = ['reason' => (string) $entry['reason'], 'exact' => !empty($entry['exact']), 'take' => []];
                }
                if ((string) $entry['reason'] !== $batch['reason'] || !empty($entry['exact']) !== $batch['exact']) {
                    continue;
                }
                if ($room <= 0) {
                    break;
                }
                $slice = array_slice(array_values((array) $entry['paths']), 0, $room);
                $room -= count($slice);
                $batch['take'][$key] = ['id' => (int) $entry['id'], 'paths' => $slice];
                $spool[$key]['lease'] = $now + 60;
            }
            return empty($batch['take']) ? [] : $batch;
        });
        wpc_v2_forget_dropped($expired, 'age');
        return is_array($batch) ? $batch : [];
    }

    function wpc_v2_forget_spool_settle(array $take, $sent)
    {
        $done = wpc_v2_forget_spool_edit(function (array &$spool) use ($take, $sent) {
            $finished = [];
            foreach ($take as $key => $part) {
                if (!isset($spool[$key])) {
                    continue;
                }
                if (!$sent) {
                    $spool[$key]['lease'] = 0;
                    continue;
                }
                $left = array_values(array_diff((array) $spool[$key]['paths'], $part['paths']));
                if (empty($left)) {
                    unset($spool[$key]);
                    $finished[] = $key;
                } else {
                    $spool[$key]['paths'] = $left;
                    $spool[$key]['lease'] = 0;
                }
            }
            return $finished;
        });
        return is_array($done) ? $done : [];
    }

    function wpc_v2_forget_hold($response, $code, array $batch)
    {
        $hold = get_option(WPC_FORGET_HOLD_OPTION, []);
        $fails = (is_array($hold) ? (int) ($hold['fails'] ?? 0) : 0) + 1;
        $delay = min(wpc_v2_forget_limits()['backoff_max'], 300 * (int) pow(2, min($fails - 1, 12)));
        if (($code === 429 || $code === 503) && function_exists('wpc_v2_retry_after_seconds')) {
            $header = wp_remote_retrieve_header($response, 'retry-after');
            $header = is_array($header) ? (string) reset($header) : (string) $header;
            $seconds = wpc_v2_retry_after_seconds($header);
            if ($seconds > 0) {
                $delay = $seconds;
            }
        }
        $first = reset($batch['take']);
        $scheduled = $first !== false && wpc_v2_forget_schedule(time() + $delay, wpc_v2_forget_event_args(['id' => $first['id'], 'reason' => $batch['reason'], 'paths' => $first['paths'], 'exact' => $batch['exact']]));
        update_option(WPC_FORGET_HOLD_OPTION, ['until' => time() + $delay, 'scheduled' => $scheduled ? 1 : 0, 'fails' => $fails], false);
        return $delay;
    }

    function wpc_v2_forget_held()
    {
        $hold = get_option(WPC_FORGET_HOLD_OPTION, []);
        if (!is_array($hold) || (int) ($hold['until'] ?? 0) <= time()) {
            return false;
        }
        if (empty($hold['scheduled'])) {
            $spool = get_option(WPC_FORGET_SPOOL_OPTION, []);
            $entry = is_array($spool) ? reset($spool) : false;
            if (is_array($entry) && !empty($entry['paths']) && wpc_v2_forget_schedule((int) $hold['until'], wpc_v2_forget_event_args($entry))) {
                update_option(WPC_FORGET_HOLD_OPTION, ['until' => (int) $hold['until'], 'scheduled' => 1, 'fails' => (int) ($hold['fails'] ?? 0)], false);
            }
        }
        return true;
    }

    function wpc_v2_forget_flush()
    {
        $finished = [];
        $target = wpc_v2_forget_target();
        if ($target === null) {
            return $finished;
        }
        for ($round = 0; $round < 5; $round++) {
            if (wpc_v2_forget_held()) {
                return $finished;
            }
            $batch = wpc_v2_forget_spool_claim();
            if (empty($batch)) {
                return $finished;
            }
            $paths = [];
            $stems = [];
            $ids = [];
            foreach ($batch['take'] as $part) {
                $paths = array_merge($paths, $part['paths']);
                if (!$batch['exact']) {
                    $stems = array_merge($stems, wpc_v2_attachment_stems($part['paths']));
                }
                $ids[] = $part['id'];
            }
            $body_raw = wp_json_encode(['paths' => array_values(array_unique($paths)), 'stems' => array_values(array_unique($stems)), 'image_ids' => array_values(array_unique($ids)), 'reason' => $batch['reason']]);
            $resp = wp_remote_post($target[0] . '/optimize-v2/variants/delete?apikey=' . rawurlencode($target[1]), [
                'timeout' => 8,
                'headers' => array_merge(['Content-Type' => 'application/json'], wpc_v2_manifest_sign_body($target[1], $body_raw)),
                'body'    => $body_raw,
            ]);
            $code = is_wp_error($resp) ? 0 : (int) wp_remote_retrieve_response_code($resp);
            $store_ok = ($code >= 200 && $code < 300);
            $done = wpc_v2_forget_spool_settle($batch['take'], $store_ok);
            if ($store_ok) {
                delete_option(WPC_FORGET_HOLD_OPTION);
                foreach ($done as $key) {
                    set_transient('wpc_forget_done14_' . $batch['take'][$key]['id'], $batch['reason'], 10 * MINUTE_IN_SECONDS);
                }
                $finished = array_merge($finished, $done);
            } else {
                wpc_v2_forget_hold($resp, $code, $batch);
            }
            if (function_exists('wpc_cache_first_log')) {
                foreach ($batch['take'] as $part) {
                    wpc_cache_first_log('variant-forget', (string) $part['id'], '', ['reason' => $batch['reason'], 'paths' => count($part['paths']), 'store' => $store_ok, 'http' => $code, 'batch' => count($batch['take'])]);
                }
            }
            if (!$store_ok) {
                return $finished;
            }
        }
        $spool = get_option(WPC_FORGET_SPOOL_OPTION, []);
        $entry = is_array($spool) ? reset($spool) : false;
        if (is_array($entry) && !empty($entry['paths'])) {
            wpc_v2_forget_schedule(time() + 30, wpc_v2_forget_event_args($entry));
        }
        return $finished;
    }
}
if (!function_exists('wpc_v2_forget_variants')) {
    function wpc_v2_forget_variants($imageID, $reason = 'delete', $paths = [], $exact = false)
    {
        $imageID = (int) $imageID;
        if ($imageID <= 0) {
            return false;
        }
        if (function_exists('get_transient') && get_transient('wpc_forget_done14_' . $imageID) === (string) $reason) {
            return true;
        }
        if ($exact && (!is_array($paths) || empty($paths))) {
            return true;
        }
        $paths = is_array($paths) && !empty($paths) ? $paths : wpc_v2_attachment_paths($imageID);
        if (wpc_v2_forget_target() === null || empty($paths)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('variant-forget', (string) $imageID, '', ['reason' => (string) $reason, 'paths' => count($paths), 'store' => null, 'http' => null]);
            }
            return false;
        }
        $key = wpc_v2_forget_spool_add($imageID, (string) $reason, $paths, $exact);
        return in_array($key, wpc_v2_forget_flush(), true);
    }
    add_action(WPC_VARIANT_FORGET_HOOK, 'wpc_v2_forget_variants', 10, 4);
    function wpc_v2_forget_tick()
    {
        $spool = get_option(WPC_FORGET_SPOOL_OPTION, []);
        if (is_array($spool) && !empty($spool)) {
            wpc_v2_forget_flush();
        }
    }
    add_action('wpc_natural_converge_hook', 'wpc_v2_forget_tick', 20);
}
if (!function_exists('wpc_v2_forget_variants_queue')) {
    function wpc_v2_forget_variants_queue($imageID, $reason)
    {
        $imageID = (int) $imageID;
        if ($imageID <= 0) {
            return false;
        }
        if (!apply_filters('wpc_v2_variant_forget23_on', true)) {
            return false;
        }
        if (function_exists('get_transient') && get_transient('wpc_forget_q23_' . $imageID)) {
            return true;
        }
        if (function_exists('set_transient')) {
            set_transient('wpc_forget_q23_' . $imageID, (string) $reason, 60);
        }
        $paths = wpc_v2_attachment_paths($imageID);
        wpc_v2_variant_detach($imageID, (string) $reason, $paths);
        if (function_exists('wpc_pl_sched') && wpc_pl_sched(time() + 5, WPC_VARIANT_FORGET_HOOK, [$imageID, (string) $reason, $paths])) {
            return true;
        }
        if (function_exists('wp_schedule_single_event')) {
            wp_schedule_single_event(time() + 5, WPC_VARIANT_FORGET_HOOK, [$imageID, (string) $reason, $paths]);
            return true;
        }
        return false;
    }
    function wpc_v2_variant_detach($imageID, $reason, $paths)
    {
        if (!function_exists('add_action') || empty($paths)) {
            return false;
        }
        if (wpc_v2_forget_target() !== null) {
            wpc_v2_forget_spool_add($imageID, (string) $reason, $paths, false);
        }
        add_action('shutdown', function () {
            if (function_exists('wpc_finish_request') && empty($GLOBALS['wpc_response_released'])) {
                wpc_finish_request();
            }
            @wpc_host_call('ignore_user_abort', true);
            wpc_v2_forget_flush();
        }, 99);
        return true;
    }
    add_action('delete_attachment', function ($id) { wpc_v2_forget_variants_queue($id, 'delete'); }, 5);
    add_action('wpc_image_restored', function ($id) { wpc_v2_forget_variants_queue($id, 'restore'); }, 5);
    function wpc_v2_forget_variants_meta($meta_id, $object_id, $meta_key, $meta_value)
    {
        if ($meta_key === 'ic_status' && $meta_value === 'restored') {
            wpc_v2_forget_variants_queue((int) $object_id, 'restore');
        }
    }
    add_action('updated_post_meta', 'wpc_v2_forget_variants_meta', 10, 4);
    add_action('added_post_meta', 'wpc_v2_forget_variants_meta', 10, 4);
}

if (!function_exists('wpc_twin_floor_arm')) {
    function wpc_twin_floor_hook()
    {
        return 'wpc_twin_floor_run';
    }

    function wpc_twin_floor_claim_key()
    {
        return 'wpc_twin_floor_' . preg_replace('/[^0-9a-z]+/i', '_', defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '0');
    }

    function wpc_twin_floor_state()
    {
        $state = get_option('wpc_twin_floor_state', []);
        return is_array($state) ? $state : [];
    }

    function wpc_twin_floor_save(array $state)
    {
        update_option('wpc_twin_floor_state', $state, true);
    }

    function wpc_twin_floor_url_path($abs)
    {
        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        if (empty($up['basedir']) || empty($up['baseurl']) || strpos((string) $abs, (string) $up['basedir']) !== 0) {
            return '';
        }
        return rtrim((string) wp_parse_url($up['baseurl'], PHP_URL_PATH), '/') . substr((string) $abs, strlen((string) $up['basedir']));
    }

    function wpc_twin_floor_arm()
    {
        if (!function_exists('wp_schedule_single_event') || !function_exists('wp_next_scheduled') || !defined('WPC_PLUGIN_VERSION')) {
            return;
        }
        $state = wpc_twin_floor_state();
        $claim_key = wpc_twin_floor_claim_key();
        $current = (string) ($state['v'] ?? '') === (string) WPC_PLUGIN_VERSION;
        $claimed = !$current && add_option($claim_key, time(), '', 'no');
        if (!$claimed && !$current) {
            $held = get_option($claim_key, 'saved');
            $claimed = is_numeric($held) && time() - (int) $held > 300;
        }
        if ($claimed) {
            wpc_twin_floor_save(['v' => (string) WPC_PLUGIN_VERSION, 'cursor' => 0, 'armed' => time(), 'done' => 0, 'runs' => 0, 'attachments' => 0, 'removed' => 0, 'bytes' => 0]);
            update_option($claim_key, 'saved');
            if (!wp_next_scheduled(wpc_twin_floor_hook())) {
                wp_schedule_single_event(time() + 180, wpc_twin_floor_hook());
            }
            return;
        }
        if (!empty($state) && empty($state['done']) && !wp_next_scheduled(wpc_twin_floor_hook())
            && time() - (int) (isset($state['t']) ? $state['t'] : (isset($state['armed']) ? $state['armed'] : 0)) > 3600) {
            wp_schedule_single_event(time() + 60, wpc_twin_floor_hook());
        }
    }

    function wpc_twin_floor_settle($id, array $removed)
    {
        $paths = [];
        foreach ($removed as $file) {
            $url = wpc_twin_floor_url_path($file);
            if ($url !== '') {
                $paths[] = $url;
            }
            if (function_exists('wpc_v2_enqueue_landed_purge') && function_exists('wpc_v2_get_apikey') && (string) wpc_v2_get_apikey() !== '') {
                wpc_v2_enqueue_landed_purge($file);
            }
        }
        if (!empty($paths) && apply_filters('wpc_v2_variant_forget23_on', true)) {
            $args = [(int) $id, 'twin-floor', array_values(array_unique($paths)), true];
            if (wpc_v2_forget_target() !== null) {
                wpc_v2_forget_spool_add((int) $id, 'twin-floor', $args[2], true);
            }
            if (!(function_exists('wpc_pl_sched') && wpc_pl_sched(time() + 30, WPC_VARIANT_FORGET_HOOK, $args)) && function_exists('wp_schedule_single_event')) {
                wp_schedule_single_event(time() + 30, WPC_VARIANT_FORGET_HOOK, $args);
            }
        }
        if (function_exists('wpc_v2_purge_html_for_attachment')) {
            wpc_v2_purge_html_for_attachment((int) $id, 'twin-floor', 'hard');
        }
    }

    function wpc_twin_floor_run()
    {
        global $wpdb;
        if (!wpc_policy_lane_ok('cron') || !class_exists('wps_ic_image_variants')) {
            return;
        }
        $state = wpc_twin_floor_state();
        if (empty($state) || !empty($state['done'])) {
            if (function_exists('wp_clear_scheduled_hook')) {
                wp_clear_scheduled_hook(wpc_twin_floor_hook());
            }
            return;
        }
        if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled') && !wp_next_scheduled(wpc_twin_floor_hook())) {
            wp_schedule_single_event(time() + 60, wpc_twin_floor_hook());
        }
        if (function_exists('wpc_under_pressure') && wpc_under_pressure()) {
            if (function_exists('wpc_cache_first_log') && !get_transient('wpc_twin_floor_shed')) {
                set_transient('wpc_twin_floor_shed', 1, 3600);
                wpc_cache_first_log('twin-floor-deferred', '', '', ['why' => 'pressure', 'cursor' => (int) ($state['cursor'] ?? 0)]);
            }
            return;
        }
        $batch = max(1, (int) apply_filters('wpc_twin_floor_batch', 50));
        $budget = (float) apply_filters('wpc_twin_floor_seconds', 8.0);
        $started = microtime(true);
        $mimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'];
        $ids = [];
        if (isset($wpdb) && is_object($wpdb) && method_exists($wpdb, 'get_col')) {
            $ids = (array) $wpdb->get_col($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN (" . implode(',', array_fill(0, count($mimes), '%s')) . ") AND ID > %d ORDER BY ID ASC LIMIT %d",
                ...array_merge($mimes, [(int) ($state['cursor'] ?? 0), $batch])
            ));
        }
        if (empty($ids) && isset($wpdb) && is_object($wpdb) && !empty($wpdb->last_error)) {
            return;
        }
        if (!empty($state['open'])) {
            $state['skipped'] = (int) ($state['skipped'] ?? 0) + 1;
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('twin-floor-skipped', '', '', ['attachment' => (int) $state['open'], 'skipped' => $state['skipped']]);
            }
            $state['open'] = 0;
        }
        $before = $state;
        $state['runs'] = (int) ($state['runs'] ?? 0) + 1;
        $state['t'] = time();
        $tick = ['attachments' => 0, 'removed' => 0, 'bytes' => 0];
        $finished = true;
        foreach ($ids as $id) {
            if ($tick['attachments'] > 0 && microtime(true) - $started >= $budget) {
                $finished = false;
                break;
            }
            $id = (int) $id;
            $state['cursor'] = $id;
            $state['open'] = $id;
            wpc_twin_floor_save($state);
            $res = wps_ic_image_variants::drop_oversized($id, 'twin-floor');
            $lost = count($res['paths']);
            if ($lost > 0) {
                wpc_twin_floor_settle($id, $res['paths']);
                $tick['removed'] += $lost;
                $tick['bytes'] += (int) $res['bytes'];
            }
            $tick['attachments']++;
            foreach (['attachments', 'removed', 'bytes'] as $key) {
                $state[$key] = (int) ($before[$key] ?? 0) + $tick[$key];
            }
            $state['open'] = 0;
            wpc_twin_floor_save($state);
        }
        $ended = $finished && count($ids) < $batch;
        if ($ended) {
            $state['done'] = 1;
            if (function_exists('wp_clear_scheduled_hook')) {
                wp_clear_scheduled_hook(wpc_twin_floor_hook());
            }
        }
        wpc_twin_floor_save($state);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('twin-floor', '', '', ['cursor' => (int) $state['cursor'], 'attachments' => $tick['attachments'], 'removed' => $tick['removed'], 'bytes' => $tick['bytes'], 'done' => $ended ? 1 : 0]);
            if ($ended) {
                wpc_cache_first_log('twin-floor-done', '', '', ['attachments' => (int) $state['attachments'], 'removed' => (int) $state['removed'], 'bytes' => (int) $state['bytes'], 'runs' => (int) $state['runs']]);
            }
        }
        return $tick;
    }

    function wpc_twin_floor_report()
    {
        $state = wpc_twin_floor_state();
        if (empty($state)) {
            return null;
        }
        $out = [];
        foreach (['v', 'done', 'cursor', 'runs', 'attachments', 'removed', 'bytes', 'skipped', 't'] as $key) {
            $out[$key] = isset($state[$key]) ? $state[$key] : 0;
        }
        return $out;
    }

    if (function_exists('add_action') && !defined('SHORTINIT')) {
        add_action(wpc_twin_floor_hook(), 'wpc_twin_floor_run');
        add_action('init', 'wpc_twin_floor_arm', 22);
    }
}

if (!function_exists('wpc_policy_ui')) {
    function wpc_policy_ui()
    {
        if (!function_exists('current_user_can') || !current_user_can('manage_wpc_settings')) {
            return;
        }
        $p = wpc_policy();
        $stored = wpc_policy_stored();
        $orch_serve = is_array($stored) && isset($stored['serve']) ? $stored['serve'] : wpc_policy_defaults()['serve'];
        $orch_land  = is_array($stored) && isset($stored['land']) ? $stored['land'] : 'on';
        $cdn_serves = function_exists('wpc_cdn_drives_images') && wpc_cdn_drives_images();
        $smart = function_exists('wpc_get_optimization_mode') && wpc_get_optimization_mode() === 'lazy_cdn';
        $nonce = wp_create_nonce(WPC_POLICY_OPTION);
        $current = $p['serve'] === 'origin' ? 'origin' : (wpc_policy_land() === 'off' ? 'edge_only' : 'edge_land');
        $tile = get_option(WPS_IC_SETTINGS);
        $tile_on = is_array($tile) && isset($tile['live-cdn']) && (string) $tile['live-cdn'] === '1';
        $show_choices = $cdn_serves || ($tile_on && $current === 'origin');
        $choices = [
            'edge_land' => ['label' => __('CDN + this server', WPS_IC_TEXTDOMAIN), 'chip' => __('Recommended', WPS_IC_TEXTDOMAIN), 'chipClass' => 'wpc-chip--success', 'tip' => __('Keeps delivering optimized files if the CDN is off.', WPS_IC_TEXTDOMAIN), 'serve' => 'edge', 'land' => 'on', 'allowed' => ($orch_serve === 'edge')],
            'edge_only' => ['label' => __('CDN only', WPS_IC_TEXTDOMAIN), 'chip' => __('Saves Space', WPS_IC_TEXTDOMAIN), 'chipClass' => 'wpc-chip--info', 'tip' => __('Optimized files stay on the CDN only, with no copy using disk space on this server.', WPS_IC_TEXTDOMAIN), 'serve' => 'edge', 'land' => 'off', 'allowed' => ($orch_serve === 'edge' && $orch_land === 'off')],
        ];
        $plan_option = get_option(class_exists('wps_ic_plan') ? wps_ic_plan::PLAN_OPTION : 'wpc_plan');
        $plan_name = is_array($plan_option) && !empty($plan_option['plan']) ? ucfirst(sanitize_key((string) $plan_option['plan'])) : '';
        $lock_text = $plan_name !== '' ? sprintf(__('Not included in your %s plan', WPS_IC_TEXTDOMAIN), $plan_name) : __('Not included in your plan', WPS_IC_TEXTDOMAIN);
        $locked = [];
        foreach ($choices as $val => $c) {
            if (!$c['allowed'] && $current !== $val) {
                $locked[$val] = $c['label'];
            }
        }
        $served_here = !$cdn_serves || $current === 'origin';
        $meta = sprintf(__('Plan setting: %s, %s. Version %d.', WPS_IC_TEXTDOMAIN), $orch_serve === 'edge' ? 'CDN edge' : 'this server', $orch_land === 'on' ? 'copy on disk' : 'no copy on disk', wpc_policy_version());
        if ($show_choices) {
            $help = ($smart ? __('Where Smart Delivery keeps the files it optimizes. Your plan sets the widest option; you can always choose a stricter one.', WPS_IC_TEXTDOMAIN) : __('Where optimized images are kept. Your plan sets the widest option; you can always choose a stricter one.', WPS_IC_TEXTDOMAIN)) . ' ' . $meta;
            $title = __('Keep optimized files on', WPS_IC_TEXTDOMAIN);
        } else {
            $help = $smart ? __('Smart Delivery serves images from this server and keeps optimizing them as visitors view them.', WPS_IC_TEXTDOMAIN) : __('Images are served from this server.', WPS_IC_TEXTDOMAIN);
            $title = __('Delivery', WPS_IC_TEXTDOMAIN);
        }
        $error_text = __('Could not save this setting. Try again.', WPS_IC_TEXTDOMAIN);
        ?>
        <div class="wpc-box-for-checkbox wpc-policy-box" data-nonce="<?php echo esc_attr($nonce); ?>">
            <div class="wpc-box-content">
                <div class="wpc-checkbox-title-holder">
                    <div class="circle-check active"></div>
                    <h4><?php echo esc_html($title); ?></h4>
                </div>
                <p><?php echo esc_html($help); ?></p>
            </div>
            <div class="wpc-policy-keep">
                <?php if ($show_choices) : ?>
                    <?php $picked = isset($choices[$current]) ? $choices[$current] : null; ?>
                    <div class="wpc-custom-dropdown wpc-policy-keep-dropdown">
                        <button type="button" class="wpc-custom-dropdown-trigger" aria-haspopup="listbox" aria-label="<?php echo esc_attr($title); ?>">
                            <span class="wpc-custom-dropdown-label"><?php echo esc_html($picked ? $picked['label'] : __('Choose', WPS_IC_TEXTDOMAIN)); ?></span>
                            <svg width="10" height="6" viewBox="0 0 10 6" fill="none"><path d="M1 1l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                        <div class="wpc-custom-dropdown-menu wpc-policy-keep-group" role="listbox" aria-label="<?php echo esc_attr($title); ?>">
                            <?php foreach ($choices as $val => $c) : ?>
                                <?php $is_locked = isset($locked[$val]); $is_on = !$is_locked && $current === $val; ?>
                                <div role="option" aria-selected="<?php echo $is_on ? 'true' : 'false'; ?>"<?php echo $is_locked ? ' aria-disabled="true"' : ''; ?> class="wpc-custom-dropdown-item wpc-policy-keep-choice<?php echo $is_on ? ' wpc-active' : ''; ?><?php echo $is_locked ? ' wpc-policy-keep-locked' : ''; ?>" data-value="<?php echo esc_attr($val); ?>" data-serve="<?php echo esc_attr($c['serve']); ?>" data-land="<?php echo esc_attr($c['land']); ?>" data-label="<?php echo esc_attr($c['label']); ?>" data-tip="<?php echo esc_attr($c['tip']); ?>">
                                    <span class="wpc-dropdown-check"><?php echo $is_locked ? '<i class="wpc-gray-lock"></i>' : ($is_on ? '&#10003;' : ''); ?></span>
                                    <span class="wpc-dropdown-item-content">
                                        <span class="wpc-dropdown-item-label"><?php echo esc_html($c['label']); ?> <span class="wpc-dropdown-badge <?php echo esc_attr($c['chipClass']); ?>"><?php echo esc_html($c['chip']); ?></span></span>
                                        <span class="wpc-dropdown-tooltip"><?php echo esc_html($c['tip']); ?></span>
                                        <?php if ($is_locked) : ?><span class="wpc-policy-keep-lock-note"><i class="wpc-gray-lock"></i><?php echo esc_html($lock_text); ?></span><?php endif; ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <span class="wpc-policy-keep-hint"<?php echo $picked ? '' : ' hidden'; ?>><?php echo esc_html($picked ? $picked['tip'] : ''); ?></span>
                <?php endif; ?>
                <?php if ($served_here) : ?>
                    <span class="wpc-policy-served"><?php esc_html_e('Served from this server', WPS_IC_TEXTDOMAIN); ?> &middot; <a href="#" data-wpc-open-tab="cdn-delivery-options"><?php esc_html_e('CDN settings', WPS_IC_TEXTDOMAIN); ?></a></span>
                <?php endif; ?>
                <?php if ($show_choices) : ?>
                    <?php if (class_exists('wps_ic_admin_notice')) : ?>
                        <?php echo wps_ic_admin_notice::render_inline('warning', $error_text, '', '', 'wpc-policy-error'); ?>
                    <?php else : ?>
                        <div class="wpc-inline-notice is-warning wpc-policy-error" role="status"><span><?php echo esc_html($error_text); ?></span></div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <script>
        (function(){
            var box = document.querySelector('.wpc-policy-box'); if (!box) return;
            var link = box.querySelector('[data-wpc-open-tab]');
            if (link) {
                var tab = document.querySelector('a[data-tab="' + link.getAttribute('data-wpc-open-tab') + '"]');
                if (tab) { link.addEventListener('click', function(e){ e.preventDefault(); tab.click(); }); }
                else { link.replaceWith(document.createTextNode(link.textContent)); }
            }
            var group = box.querySelector('.wpc-policy-keep-group'); if (!group) return;
            var dd = box.querySelector('.wpc-policy-keep-dropdown');
            var label = dd.querySelector('.wpc-custom-dropdown-label');
            var hint = box.querySelector('.wpc-policy-keep-hint');
            var error = box.querySelector('.wpc-policy-error');
            if (error) { error.hidden = true; }
            function send(key, value){
                var fd = new FormData(); fd.append('action','wpc_policy_tighten'); fd.append('nonce', box.getAttribute('data-nonce')); fd.append('key', key); fd.append('value', value);
                return fetch(ajaxurl, {method:'POST', credentials:'same-origin', body: fd}).then(function(r){ return r.json(); }).then(function(j){ if (!j || !j.success) { throw new Error('policy'); } });
            }
            function mark(item){
                [].forEach.call(group.querySelectorAll('.wpc-policy-keep-choice'), function(b){ if (b.getAttribute('aria-disabled') === 'true') return; var on = b === item; b.setAttribute('aria-selected', on ? 'true' : 'false'); b.classList.toggle('wpc-active', on); b.querySelector('.wpc-dropdown-check').innerHTML = on ? '&#10003;' : ''; });
                if (label) { label.textContent = item ? item.getAttribute('data-label') : label.textContent; }
                if (hint) { hint.textContent = item ? item.getAttribute('data-tip') : ''; hint.hidden = !item; }
            }
            function close(){
                dd.classList.remove('wpc-open');
                for (var p = dd.parentNode; p && p.classList; p = p.parentNode) { p.classList.remove('wpc-dropdown-open'); }
            }
            group.addEventListener('click', function(e){
                var item = e.target.closest ? e.target.closest('.wpc-policy-keep-choice') : null;
                if (!item) return;
                e.preventDefault(); e.stopPropagation();
                if (item.getAttribute('aria-disabled') === 'true') return;
                close();
                if (item.getAttribute('aria-selected') === 'true') return;
                var prev = group.querySelector('.wpc-policy-keep-choice[aria-selected="true"]');
                mark(item);
                if (error) { error.hidden = true; }
                send('serve', item.getAttribute('data-serve')).then(function(){ return send('land', item.getAttribute('data-land')); }).catch(function(){ mark(prev); if (error) { error.hidden = false; } });
            });
        })();
        </script>
        <?php
    }
    add_action('wpc_policy_ui', 'wpc_policy_ui');
}

if (!function_exists('wpc_policy_tighten_ajax')) {
    function wpc_policy_tighten_ajax()
    {
        if (!current_user_can('manage_wpc_settings') || !isset($_POST['nonce']) || !wp_verify_nonce((string) $_POST['nonce'], WPC_POLICY_OPTION)) {
            wp_send_json_error(['error' => 'forbidden'], 403);
        }
        $key = isset($_POST['key']) ? sanitize_key((string) $_POST['key']) : '';
        $value = isset($_POST['value']) ? sanitize_key((string) $_POST['value']) : '';
        $stored = wpc_policy_stored();
        if ($key === 'serve' && $value === 'edge') {
            $orch_serve = is_array($stored) && isset($stored['serve']) ? $stored['serve'] : wpc_policy_defaults()['serve'];
            if ($orch_serve !== 'edge') {
                wp_send_json_error(['error' => 'plan_does_not_allow'], 403);
            }
        }
        if ($key === 'land' && $value === 'off') {
            $orch_land = is_array($stored) && isset($stored['land']) ? $stored['land'] : 'on';
            if ($orch_land !== 'off') {
                wp_send_json_error(['error' => 'plan_does_not_allow'], 403);
            }
        }
        $ok = wpc_policy_tighten($key, $value);
        if ($ok) {
            $policy = wpc_policy();
            if (is_array($policy) && isset($policy['wpc_lists'])) {
                $policy['wpc_lists'] = (object) wpc_policy_lists_counts();
            }
            wp_send_json_success(['policy' => $policy]);
        }
        wp_send_json_error(['error' => 'bad_key'], 400);
    }
    add_action('wp_ajax_wpc_policy_tighten', 'wpc_policy_tighten_ajax');
}

if (!function_exists('wpc_add_twin_bytes')) {
    function wpc_add_twin_bytes($delta)
    {
        $c = get_option(WPC_TWIN_BYTES_OPTION, ['bytes' => 0, 'since' => time()]);
        $c = is_array($c) ? $c : ['bytes' => 0, 'since' => time()];
        $c['bytes'] = max(0, (int) $c['bytes'] + (int) $delta);
        update_option(WPC_TWIN_BYTES_OPTION, $c, false);
        return (int) $c['bytes'];
    }
}
if (!function_exists('wpc_v2_health_snapshot')) {
    function wpc_v2_health_snapshot()
    {
        $up = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        $base = !empty($up['basedir']) ? (string) $up['basedir'] : (defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : '/');
        $free = function_exists('disk_free_space') ? @disk_free_space($base) : false; $total = function_exists('disk_total_space') ? @disk_total_space($base) : false;
        $load = function_exists('wpc_load_average') ? wpc_load_average() : (function_exists('sys_getloadavg') ? @sys_getloadavg() : null);
        $capacity = function_exists('wpc_cpu_capacity') ? wpc_cpu_capacity() : [];
        $twin = get_option(WPC_TWIN_BYTES_OPTION, ['bytes' => 0, 'since' => 0]);
        $snapshot = [
            'plugin_version'  => defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '',
            'mode'            => function_exists('wpc_get_optimization_mode') ? wpc_get_optimization_mode() : '',
            'policy'          => ['version' => function_exists('wpc_policy_version') ? (int) wpc_policy_version() : 0, 'serve' => function_exists('wpc_policy_serve') ? wpc_policy_serve() : '', 'land' => function_exists('wpc_policy_land') ? wpc_policy_land() : ''],
            'last_sync'       => get_option('wpc_v2_sync_last20', null),
            'queue'           => ['depth' => function_exists('wpc_rail_depth') ? (int) wpc_rail_depth() : -1, 'parked' => (int) get_option('wpc_rail_parked28', 0), 'purge_spool' => count((array) get_option('wpc_landed_purge_spool88', []))],
            'pressure'        => [
                'hot'       => function_exists('wpc_under_pressure') ? (int) wpc_under_pressure() : -1,
                'load1'     => is_array($load) && isset($load[0]) ? round((float) $load[0], 2) : -1,
                'cores'     => function_exists('wpc_box_cores') ? (int) ceil(wpc_box_cores()) : -1,
                'cpu_quota' => $capacity['quota'] ?? null,
                'throttled' => function_exists('wpc_cpu_throttle_ratio') ? wpc_cpu_throttle_ratio() : null,
            ],
            'disk'            => ['free' => $free === false ? null : (int) $free, 'total' => $total === false ? null : (int) $total, 'twin_bytes' => is_array($twin) ? (int) $twin['bytes'] : 0, 'twin_since' => is_array($twin) ? (int) $twin['since'] : 0],
            'safe_mode'       => function_exists('wpc_safe_mode') ? (int) wpc_safe_mode() : -1,
            'time'            => time(),
        ];
        if (function_exists('wpc_policy_lists_counts')) {
            $snapshot['wpc_lists'] = (object) wpc_policy_lists_counts();
        }
        if (function_exists('wpc_host_cache_echo')) {
            $snapshot = array_merge($snapshot, wpc_host_cache_echo());
        }
        if (function_exists('wpc_crit_leg_echo')) {
            $snapshot = array_merge($snapshot, wpc_crit_leg_echo());
        }
        return $snapshot;
    }
    add_action('rest_api_init', function () {
        register_rest_route('wpc/v2', '/health', [
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'callback'            => function ($request) {
                $sig = $request->get_header('X-WPC-Sig');
                $v = function_exists('wpc_v2_verify_hmac') ? wpc_v2_verify_hmac($sig, '', 300) : ['ok' => false, 'reason' => 'no_verifier'];
                if (empty($v['ok'])) {
                    return new WP_REST_Response(['error' => 'hmac_fail'], 401);
                }
                return new WP_REST_Response(wpc_v2_health_snapshot(), 200);
            },
        ]);
    });
}
if (!function_exists('wpc_run_selfcheck_request')) {

    function wpc_selfcheck_verdict($code, $head, $body, $complete)
    {
        $code = (int) $code;
        $head = (string) $head;
        $body = (string) $body;
        if ($code === 0) {
            return ['inconclusive', 'no-response'];
        }
        if (preg_match('/^cf-mitigated:/im', $head)) {
            return ['inconclusive', 'challenge'];
        }
        $encoding = preg_match('/^Content-Encoding:\s*([a-z0-9-]+)/im', $head, $encodingMatch) ? strtolower($encodingMatch[1]) : '';
        if ($encoding !== '' && $encoding !== 'identity') {
            $plain = ($encoding === 'gzip' || $encoding === 'x-gzip') && function_exists('gzdecode') ? @gzdecode($body) : false;
            if (!is_string($plain)) {
                return ['inconclusive', 'encoded'];
            }
            $body = $plain;
        }
        $challenge = false;
        foreach (['Just a moment', 'cf-chl', 'Attention Required', 'Checking your browser'] as $marker) {
            if (stripos($body, $marker) !== false) {
                $challenge = true;
                break;
            }
        }
        if ($code === 200) {
            if (preg_match('/(?:^|\n|<b>)\s*(?:PHP )?(?:Fatal|Parse) error(?:<\/b>)?:\s/i', $body)) {
                return ['fail', 'php-fatal'];
            }
            if (stripos($body, '</html>') !== false) {
                return ['ok', ''];
            }
            if ($challenge) {
                return ['inconclusive', 'challenge'];
            }
            return $complete ? ['fail', 'no-html-end'] : ['inconclusive', 'incomplete'];
        }
        if ($challenge) {
            return ['inconclusive', 'challenge'];
        }
        if ($code >= 500 && $code !== 503) {
            return ['fail', 'http-' . $code];
        }
        return ['inconclusive', ($code >= 300 && $code < 400 ? 'redirect-' : 'http-') . $code];
    }
    function wpc_run_selfcheck_request()
    {
        if (!apply_filters('wpc_selfcheck', true) || !function_exists('home_url') || !function_exists('wpc_loopback_send') || !function_exists('wpc_loopback_target')) {
            return null;
        }
        $t0 = microtime(true);
        $version = defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '';
        $target = wpc_loopback_target(add_query_arg(['wpcnc' => 1, 'wpc_selfcheck' => 1], home_url('/')));
        $sent = $target ? wpc_loopback_send($target, ['User-Agent' => 'WPCompress-SelfCheck/' . $version, 'Accept' => 'text/html', 'Accept-Encoding' => 'identity'], 4194304) : [];
        $code = isset($sent['code']) ? (int) $sent['code'] : 0;
        list($verdict, $reason) = $target
            ? wpc_selfcheck_verdict($code, isset($sent['head']) ? $sent['head'] : '', isset($sent['body']) ? $sent['body'] : '', !empty($sent['complete']))
            : ['inconclusive', 'no-target'];
        $ok = $verdict === 'ok';
        $ms = (int) round((microtime(true) - $t0) * 1000);
        $rung = isset($sent['rung']) ? (string) $sent['rung'] : '';
        $tries = isset($sent['tries']) ? (string) $sent['tries'] : '';
        if ($verdict === 'inconclusive') {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('selfcheck-inconclusive', '', '', ['http' => $code, 'reason' => $reason, 'rung' => $rung, 'tries' => $tries, 'ms' => $ms, 'v' => $version]);
            }
            return null;
        }
        $fails = $ok ? 0 : (int) get_option('wpc_selfcheck_fails29', 0) + 1;
        update_option('wpc_selfcheck_fails29', $fails, false);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log($ok ? 'selfcheck-ok' : 'selfcheck-fail', '', '', ['http' => $code, 'reason' => $reason, 'rung' => $rung, 'tries' => $tries, 'ms' => $ms, 'fails' => $fails, 'v' => $version]);
        }

        if ($ok && function_exists('wpc_safe_mode_source') && wpc_safe_mode_source() === 'selfcheck') {
            $since = (int) get_option('wpc_safe_mode_at', 0);
            update_option('wpc_safe_mode', 0);
            delete_option('wpc_safe_mode_src');
            delete_option('wpc_safe_mode_at');
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('selfcheck-standdown-cleared', '', '', ['since' => $since, 'legacy' => $since ? 0 : 1]);
            }
        }
        if ($fails >= 2 && apply_filters('wpc_selfcheck_standdown', true)) {

            if (!get_option('wpc_safe_mode', 0)) {
                update_option('wpc_safe_mode', 1);
                update_option('wpc_safe_mode_src', 'selfcheck', false);
                update_option('wpc_safe_mode_at', time(), false);
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('selfcheck-standdown', '', '', ['fails' => $fails]);
            }
        }
        return $ok;
    }
    function wpc_arm_selfcheck_request()
    {
        static $armed = false;
        if ($armed || !function_exists('add_action')) {
            return false;
        }
        $armed = true;
        add_action('shutdown', function () {
            if (function_exists('wpc_finish_request') && empty($GLOBALS['wpc_response_released'])) {
                wpc_finish_request();
            }
            @wpc_host_call('ignore_user_abort', true);
            wpc_run_selfcheck_request();
        }, 97);
        return true;
    }

    function wpc_selfcheck_rearm_while_tripped()
    {
        if (!function_exists('wpc_safe_mode_source') || wpc_safe_mode_source() !== 'selfcheck') {
            return false;
        }
        $every = max(300, (int) apply_filters('wpc_selfcheck_rearm_secs', 3600));
        if (time() - (int) get_option('wpc_selfcheck_rearm_at', 0) < $every) {
            return false;
        }

        update_option('wpc_selfcheck_rearm_at', time(), false);
        return wpc_arm_selfcheck_request();
    }
    add_action('admin_init', 'wpc_selfcheck_rearm_while_tripped', 2);
}

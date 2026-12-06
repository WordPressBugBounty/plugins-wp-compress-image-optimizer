<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-cmd-census.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('wpc_cmd_door')) {
    



    function wpc_cmd_door($key = '')
    {
        return strtolower(wpc_cmd_door_raw($key));
    }
}

if (!function_exists('wpc_cmd_door_raw')) {
    function wpc_cmd_door_raw($key = '')
    {
        $pattern = '/[^A-Za-z0-9_\-\/]/';
        $cleanKey = preg_replace($pattern, '', $key);
        $clean = function ($v) use ($pattern, $key, $cleanKey) {
            if (!is_string($v)) {
                return '';
            }
            if ($key !== '') {
                $v = str_ireplace([$key, rawurlencode($key)], 'masked', $v);
            }
            $v = preg_replace($pattern, '', $v);
            return substr($cleanKey === '' ? $v : str_ireplace($cleanKey, 'masked', $v), 0, 48);
        };
        $action = $_REQUEST['comms_action'] ?? '';
        if (is_string($action) && $action !== '') {
            $name = function_exists('wpc_comms_action_name') ? wpc_comms_action_name($action) : '';
            return 'comms:' . ($name === '' ? 'unknown' : $clean($name));
        }
        if (((function_exists('wp_doing_ajax') && wp_doing_ajax()) || (defined('DOING_AJAX') && DOING_AJAX)) && isset($_REQUEST['action']) && $clean($_REQUEST['action']) !== '') {
            return 'ajax:' . $clean($_REQUEST['action']);
        }
        if (isset($_GET['rest_route']) && $clean($_GET['rest_route']) !== '') {
            return 'rest:' . ltrim($clean($_GET['rest_route']), '/');
        }
        $path = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) : '';
        $rest = strpos($path, '/wp-json/');
        if ($rest !== false) {
            return 'rest:' . $clean(substr($path, $rest + 9));
        }
        foreach (['criticalDone', 'pagespeedDone', 'wpc_optimization_done', 'wpc_start_test', 'fetchTest', 'apiGenerateCritical', 'apiPreload', 'runPurge', 'purge_other_cache', 'wpc_action', 'wps_ic_action', 'run_restore', 'run_compress'] as $flag) {
            if (isset($_GET[$flag])) {
                return 'get:' . $flag;
            }
        }
        foreach (array_keys($_GET) as $name) {
            if (is_string($name) && !in_array(strtolower($name), ['apikey', 'key', 'url', 't', 'ts', 'sig', 'hash'], true) && $clean($name) !== '') {
                return 'get:' . $clean($name);
            }
        }
        return 'path:' . $clean(basename($path));
    }
}

if (!function_exists('wpc_cmd_key_form')) {
    
    function wpc_cmd_key_form($given)
    {
        if (!is_string($given) || $given === '') {
            return 'key-body';
        }
        if (in_array($given, array_filter((array) $_GET, 'is_string'), true)) {
            return 'key-url';
        }
        $query = isset($_SERVER['QUERY_STRING']) && is_string($_SERVER['QUERY_STRING']) ? $_SERVER['QUERY_STRING'] : '';
        return ($query !== '' && strpos(rawurldecode($query), $given) !== false) ? 'key-url' : 'key-body';
    }
}

if (!defined('WPC_CMD_PUBKEYS')) {
    define('WPC_CMD_PUBKEYS', [
        'crit1' => 'nasOJHjz+HiE71LgXfHAI+OKrR+S9cbkpf8IPyH3OuM=',
        'crit2' => 'wP822i/Kw0tlgoLlekhG3dwtSZUXBnh/kBKHLvvv3oA=',
    ]);
}

if (!function_exists('wpc_cmd_signature_state')) {
    
    function wpc_cmd_signature_parts()
    {
        $header = isset($_SERVER['HTTP_X_WPC_CMD']) && is_string($_SERVER['HTTP_X_WPC_CMD']) ? trim($_SERVER['HTTP_X_WPC_CMD']) : '';
        if ($header === '') {
            return null;
        }
        $parts = [];
        foreach (explode(',', $header) as $kv) {
            $eq = strpos($kv, '=');
            if ($eq !== false) {
                $parts[trim(substr($kv, 0, $eq))] = trim(substr($kv, $eq + 1));
            }
        }
        if (($parts['v'] ?? '') !== '1' || !isset($parts['kid'], $parts['t'], $parts['sig']) || !ctype_digit($parts['t'])) {
            return [];
        }
        return $parts;
    }

    
    function wpc_cmd_signature_kid()
    {
        $parts = wpc_cmd_signature_parts();
        return is_array($parts) && isset($parts['kid']) ? (string) $parts['kid'] : '';
    }

    






    function wpc_cmd_signature_state($door, $now = null, $keys = null)
    {
        $parts = wpc_cmd_signature_parts();
        if ($parts === null) {
            return 'none';
        }
        if ($parts === []) {
            return 'malformed';
        }
        $revocable = !is_array($keys);
        $keys = is_array($keys) ? $keys : WPC_CMD_PUBKEYS;
        $pub = isset($keys[$parts['kid']]) ? base64_decode((string) $keys[$parts['kid']], true) : false;
        if (!is_string($pub) || strlen($pub) !== 32) {
            return 'nokey';
        }
        if ($revocable && class_exists('wps_ic_plan_envelope') && method_exists('wps_ic_plan_envelope', 'kidList') && function_exists('wpc_policy_stored')) {
            $stored = wpc_policy_stored();
            $revoked = is_array($stored) && isset($stored['kid_revoked']) ? wps_ic_plan_envelope::kidList($stored['kid_revoked']) : null;
            if (is_array($revoked) && in_array($parts['kid'], $revoked, true)) {
                return 'nokey';
            }
        }
        $now = $now === null ? time() : (int) $now;
        if (abs($now - (int) $parts['t']) > 300) {
            return 'stale';
        }
        $sig = base64_decode($parts['sig'], true);
        if (!is_string($sig) || strlen($sig) !== 64) {
            return 'bad';
        }
        if (!function_exists('sodium_crypto_sign_verify_detached') && defined('ABSPATH') && defined('WPINC') && @is_file(ABSPATH . WPINC . '/sodium_compat/autoload.php')) {
            require_once ABSPATH . WPINC . '/sodium_compat/autoload.php';
        }
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            return 'nosodium';
        }
        $home = function_exists('home_url') ? home_url() : (function_exists('get_option') ? (string) get_option('home') : '');
        $host = strtolower((string) parse_url($home, PHP_URL_HOST));
        if ($host === '') {
            return 'bad';
        }
        $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
        $query = isset($_SERVER['QUERY_STRING']) && is_string($_SERVER['QUERY_STRING']) ? $_SERVER['QUERY_STRING'] : '';
        $digest = hash_init('sha256');
        hash_update($digest, $query . "\n");
        $input = @fopen('php://input', 'rb');
        if ($input) {
            hash_update_stream($digest, $input);
            fclose($input);
        }
        $message = 'wpc-cmd|v1|' . $host . '|' . $parts['t'] . '|' . $method . '|' . strtolower((string) $door) . '|' . hash_final($digest);
        try {
            if (!sodium_crypto_sign_verify_detached($sig, $message, $pub)) {
                return 'bad';
            }
        } catch (\Throwable $e) {
            return 'bad';
        }
        $claim = wpc_cmd_signature_claim($sig);
        return $claim === null ? 'bad' : ($claim ? 'ok' : 'replay');
    }

    function wpc_cmd_signature_claim($sig)
    {
        $name = 'wpc_cmdr_' . substr(hash('sha256', (string) $sig), 0, 32);
        if (isset($GLOBALS['wpc_cmd_sig_claimed'][$name])) {
            return true;
        }
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'query') || !method_exists($wpdb, 'prepare') || !isset($wpdb->options)) {
            return true;
        }
        $now = time();
        $res = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) $now));
        if ($res === false) {
            return null;
        }
        $won = (int) $res === 1;
        if ($won) {
            $GLOBALS['wpc_cmd_sig_claimed'][$name] = true;
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d LIMIT 50", $wpdb->esc_like('wpc_cmdr_') . '%', $now - 600));
        }
        return $won;
    }
}

if (!function_exists('wpc_server_door_authed')) {
    








    function wpc_server_door_authed($door = null)
    {
        $authed = isset($GLOBALS['wpc_server_door_authed']) && is_string($GLOBALS['wpc_server_door_authed']) ? $GLOBALS['wpc_server_door_authed'] : '';
        if ($door !== null && $authed === '') {
            $authed = (string) $door !== '' ? (string) $door : 'door';
            $GLOBALS['wpc_server_door_authed'] = $authed;
        }
        return (function_exists('did_action') && did_action('template_redirect')) ? '' : $authed;
    }
}

if (!function_exists('wpc_cmd_census')) {
    





    function wpc_cmd_census($door, $auth, $renders_page = false)
    {
        $door = substr(strtolower(preg_replace('/[^A-Za-z0-9_:.\-\/]/', '', (string) $door)), 0, 64);
        $auth = substr(preg_replace('/[^a-z0-9\-]/', '', strtolower((string) $auth)), 0, 16);
        if (!$renders_page) {
            wpc_server_door_authed($door !== '' ? $door : 'door');
        }
        $state = wpc_cmd_signature_state($door);
        if ($door === '' || !function_exists('get_option')) {
            return $state;
        }
        try {
            $census = get_option('wpc_cmd_census');
            $census = is_array($census) ? $census : [];
            $now = time();
            $row = isset($census[$door]) && is_array($census[$door]) ? $census[$door] : ['f' => $now, 'l' => 0, 'a' => [], 's' => []];
            $new = !isset($row['a'][$auth]) || !isset($row['s'][$state]);
            if (!$new && $now - (int) $row['l'] < 3600) {
                return $state;
            }
            if (!isset($census[$door]) && count($census) >= 100) {
                return $state;
            }
            $row['a'][$auth] = $now;
            $row['s'][$state] = $now;
            $row['l'] = $now;
            $census[$door] = $row;
            update_option('wpc_cmd_census', $census, false);
        } catch (\Throwable $e) {
        }
        return $state;
    }
}

if (!function_exists('wpc_cmd_census_echo')) {
    
    function wpc_cmd_census_echo()
    {
        $census = function_exists('get_option') ? get_option('wpc_cmd_census') : [];
        $out = [];
        $since = time() - 30 * 86400;
        foreach (is_array($census) ? $census : [] as $door => $row) {
            if (!is_array($row) || (int) ($row['l'] ?? 0) < $since) {
                continue;
            }
            $out[] = ['door' => (string) $door, 'auth' => array_map('intval', (array) ($row['a'] ?? [])), 'signed' => array_map('intval', (array) ($row['s'] ?? [])), 'first' => (int) ($row['f'] ?? 0), 'last' => (int) $row['l']];
        }
        return $out;
    }
}

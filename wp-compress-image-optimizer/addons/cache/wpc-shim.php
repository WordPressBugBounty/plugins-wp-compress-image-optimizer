<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cache/wpc-shim.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
if (!function_exists('wpc_link_hmac')) {
    function wpc_link_hmac($purpose, $secret)
    {
        return hash_hmac('sha256', $purpose, $secret);
    }
}

if (!function_exists('wpc_plugin_dependency_load')) {
    function wpc_plugin_dependency_load($file, $kind, $name, array $methods = [], $root = null)
    {
        if (!empty($GLOBALS['wpc_plugin_dependency_failure'])) {
            return false;
        }
        $root = $root === null ? __DIR__ . '/../..' : $root;
        try {
            $loaded = true;
            if ($kind !== 'function' || !function_exists($name)) {
                set_error_handler(function ($severity) { return $severity === E_WARNING; });
                try {
                    $loaded = include_once $root . '/' . $file;
                } finally {
                    restore_error_handler();
                }
            }
            $ready = $loaded !== false && ($kind === 'trait' ? trait_exists($name, false)
                : ($kind === 'class' ? class_exists($name, false) : function_exists($name)));
            foreach ($methods as $method) {
                $ready = $ready && method_exists($name, $method);
            }
            if ($ready && $kind === 'function') {
                $list = $name();
                $required = $name === 'wpc_df_list' ? ['opcache_reset' => 'disabled'] + wpc_df_io_list() : ['curl_exec' => 'missing'];
                $ready = (array) $list === $list;
                foreach ($required as $capability => $state) {
                    $ready = $ready && isset($list[$capability]);
                }
                foreach ((array) $list as $capability => $state) {
                    $ready = $ready && (string) $capability === $capability && ($state === 'missing' || $state === 'disabled');
                }
            }
            if ($ready && empty($GLOBALS['wpc_plugin_dependency_failure'])) {
                return true;
            }
        } catch (\Throwable $e) {
        }
        if (empty($GLOBALS['wpc_plugin_dependency_failure'])) {
            $GLOBALS['wpc_plugin_dependency_failure'] = $file;
            if (isset($GLOBALS['wpc_plugin_boot_scope'])) {
                throw new RuntimeException($file);
            }
            if (!function_exists('wpc_plugin_tree_stand_down')) {
                if (is_readable($root . '/wp-compress-boot.php')) {
                    include_once $root . '/wp-compress-boot.php';
                }
            }
            if (function_exists('wpc_plugin_tree_stand_down')) {
                wpc_plugin_tree_stand_down([$file]);
            } elseif (function_exists('wpc_plugin_boot_stand_down')) {
                wpc_plugin_boot_stand_down([$file]);
            }
            if (empty($GLOBALS['wpc_plugin_tree_journaled']) && !(function_exists('is_admin') && is_admin())) {
                if (is_readable(__DIR__ . '/wpc-fs.php')) {
                    include_once __DIR__ . '/wpc-fs.php';
                }
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('plugin-tree-incomplete', '', '', ['missing' => [$file]]);
                }
                $GLOBALS['wpc_plugin_tree_journaled'] = true;
            }
        }
        return false;
    }
}

if (!function_exists('wpc_tls_request') && is_file(__DIR__ . '/wpc-tls.php')) {
    include_once __DIR__ . '/wpc-tls.php';
}

if (!function_exists('wpc_plugin_dependencies_ready')) {
    function wpc_plugin_dependencies_ready($root = null)
    {
        return wpc_plugin_dependency_load('addons/cache/callbacks.php', 'class', 'WPC_Callbacks', ['startOutput', 'call', 'callWithValue'], $root)
            && wpc_plugin_dependency_load('addons/cache/host-io-capabilities.php', 'function', 'wpc_df_io_list', [], $root)
            && wpc_plugin_dependency_load('addons/cache/host-capabilities.php', 'function', 'wpc_df_list', [], $root)
            && wpc_plugin_dependency_load('addons/cache/wpc-tls.php', 'callable', 'wpc_tls_request', [], $root)
            && wpc_plugin_dependency_load('addons/cdn/csp-policy.php', 'trait', 'WPC_Cdn_Csp_Policy', [
                'wpc_csp_enforced_policies', 'wpc_csp_head_metas', 'wpc_csp_effective_sources', 'wpc_csp_refuses_inline',
                'wpc_csp_blocks_inline_scripts', 'wpc_csp_script_nonce', 'wpc_csp_inline_nonce', 'wpc_csp_engine_stands_down',
                'wpc_csp_script_policies', 'wpc_csp_meta_attributes', 'wpc_csp_attribute_text',
                'wpc_csp_refuses_eval', 'wpc_csp_refuses_data_scripts', 'wpc_csp_blocks_inline_styles', 'wpc_csp_refuses_data_images',
            ], $root)
            && wpc_plugin_dependency_load('addons/cdn/missing-family-faces.php', 'trait', 'WPC_Cdn_Missing_Family_Faces', ['absorbMissingFamilyFaces'], $root);
    }
}

if (!function_exists('wpc_host_call')) {
    function wpc_host_call($name, ...$args)
    {
        $fallbacks = ['set_time_limit' => false, 'ignore_user_abort' => 0, 'tempnam' => false, 'getmypid' => 0];
        if (!array_key_exists($name, $fallbacks)) {
            return false;
        }
        $setting = 'disable_functions';
        $disabled = array_map('trim', explode(',', strtolower((string) ini_get($setting))));
        if (!function_exists($name) || in_array($name, $disabled, true)) {
            return $fallbacks[$name];
        }
        return @$name(...$args);
    }
}

if (!function_exists('wpc_host_standins')) {
    function wpc_host_standins()
    {
        $core = PHP_VERSION_ID >= 80000;
        $opc = $core || (function_exists('extension_loaded') && !extension_loaded('Zend OPcache'));
        if ($opc && !function_exists('opcache_reset'))      { function opcache_reset() { return false; } }
        if ($opc && !function_exists('opcache_invalidate')) { function opcache_invalidate($filename, $force = false) { return false; } }
        if ($opc && !function_exists('opcache_get_status')) { function opcache_get_status($include_scripts = true) { return false; } }
    }
}

if (!function_exists('wpc_tmp_token')) {
    function wpc_tmp_token()
    {
        $pid = function_exists('getmypid') ? (int) wpc_host_call('getmypid') : 0;
        try {
            $rand = bin2hex(random_bytes(4));
        } catch (\Throwable $e) {
            $rand = substr(md5(uniqid('', true)), 0, 8);
        }
        return $pid . '.' . $rand;
    }
}

if (!function_exists('wpc_glob')) {
    function wpc_glob($pattern, $flags = 0)
    {
        if (!function_exists('glob')) {
            return [];
        }
        $found = @glob((string) $pattern, (int) $flags);
        return is_array($found) ? $found : [];
    }
}

if (!function_exists('wpc_send_file')) {
    function wpc_send_file($path)
    {
        $path = (string) $path;
        if (!is_file($path) || !is_readable($path)) {
            return false;
        }
        if (function_exists('readfile')) {
            return @readfile($path);
        }
        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return false;
        }
        $sent = 0;
        while (!feof($fh)) {
            $chunk = @fread($fh, 65536);
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
            $sent += strlen($chunk);
        }
        fclose($fh);
        return $sent;
    }
}

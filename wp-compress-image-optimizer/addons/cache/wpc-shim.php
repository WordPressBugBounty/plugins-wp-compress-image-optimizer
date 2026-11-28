<?php

if (!function_exists('wpc_host_standins')) {
    function wpc_host_standins()
    {
        $core = PHP_VERSION_ID >= 80000;
        $opc = $core || (function_exists('extension_loaded') && !extension_loaded('Zend OPcache'));
        if ($core && !function_exists('getmypid'))          { function getmypid() { return 0; } }
        if ($core && !function_exists('set_time_limit'))    { function set_time_limit($seconds) { return false; } }
        if ($core && !function_exists('ignore_user_abort')) { function ignore_user_abort($enable = null) { return 0; } }
        if ($opc && !function_exists('opcache_reset'))      { function opcache_reset() { return false; } }
        if ($opc && !function_exists('opcache_invalidate')) { function opcache_invalidate($filename, $force = false) { return false; } }
        if ($opc && !function_exists('opcache_get_status')) { function opcache_get_status($include_scripts = true) { return false; } }
    }
}

if (!function_exists('wpc_tmp_token')) {
    function wpc_tmp_token()
    {
        $pid = function_exists('getmypid') ? (int) getmypid() : 0;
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

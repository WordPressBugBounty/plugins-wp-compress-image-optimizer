<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/asset_version.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */












class wps_ic_asset_version
{
    const SALT_OPTION = 'wpc_asset_ver_salt';
    const TTL = 43200;

    protected static $memo = [];

    
    public static function for_url($url)
    {
        $path = self::local_path($url);
        return $path !== '' ? self::for_path($path) : self::fallback();
    }

    
    public static function for_path($path)
    {
        $path = (string) $path;
        if ($path === '' || !@is_file($path)) {
            return self::fallback();
        }
        if (isset(self::$memo[$path])) {
            return self::$memo[$path];
        }
        $key = 'wpc_av_' . md5(self::salt() . '|' . $path);
        $hit = function_exists('get_transient') ? get_transient($key) : false;
        if (is_string($hit) && preg_match('/^[a-f0-9]{8}$/', $hit)) {
            return self::$memo[$path] = $hit;
        }
        $mt = (int) @filemtime($path);
        $sz = (int) @filesize($path);
        if ($mt <= 0 || $sz <= 0) {
            return self::fallback();
        }
        $v = substr(md5($mt . $sz), 0, 8);
        if (function_exists('set_transient')) {
            set_transient($key, $v, self::TTL);
        }
        return self::$memo[$path] = $v;
    }

    



    public static function local_path($url)
    {
        $path = (string) parse_url(html_entity_decode((string) $url, ENT_QUOTES), PHP_URL_PATH);
        if ($path === '' || strpos($path, '..') !== false) {
            return '';
        }
        if (($i = strpos($path, '/wp-content/')) !== false && defined('WP_CONTENT_DIR')) {
            $f = rtrim(WP_CONTENT_DIR, '/') . substr($path, $i + 11);
        } elseif ((($i = strpos($path, '/wp-includes/')) !== false || ($i = strpos($path, '/wp-admin/')) !== false) && defined('ABSPATH')) {
            $f = rtrim(ABSPATH, '/') . substr($path, $i);
        } else {
            return '';
        }
        $real = wpc_install_file_real($f);
        return ($real !== '' && @is_file($real)) ? $real : '';
    }

    
    public static function reset()
    {
        self::$memo = [];
        if (function_exists('update_option')) {
            update_option(self::SALT_OPTION, (string) time() . '.' . mt_rand(1000, 9999), false);
        }
    }

    
    public static function forget($path)
    {
        $path = (string) $path;
        unset(self::$memo[$path]);
        if ($path !== '' && function_exists('delete_transient')) {
            delete_transient('wpc_av_' . md5(self::salt() . '|' . $path));
        }
    }

    protected static function salt()
    {
        return function_exists('get_option') ? (string) get_option(self::SALT_OPTION, '0') : '0';
    }

    protected static function fallback()
    {
        return defined('WPC_PLUGIN_VERSION') ? preg_replace('/[^0-9.]/', '', (string) WPC_PLUGIN_VERSION) : '0';
    }
}

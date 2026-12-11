<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cache/wpc-tls.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
if (!function_exists('wpc_tls_request')) {
    function wpc_tls_request($transport, $url, array $args = [], $deadline = null)
    {
        if ($deadline !== null) {
            $send = $transport;
            $transport = static function ($url, array $args) use ($send, $deadline) {
                $now = function_exists('wpc_policy_clock') ? wpc_policy_clock() : microtime(true);
                $args['timeout'] = min($args['timeout'], $deadline - $now);
                if ($args['timeout'] <= 0) {
                    return new WP_Error('wpc_http_deadline', 'Request deadline reached');
                }
                $args['redirection'] = 0;
                return $send($url, $args);
            };
        }
        $args['sslverify'] = $args['sslverify'] ?? (!function_exists('wpc_service_sslverify') || wpc_service_sslverify($url));
        $response = $transport($url, $args);
        if (empty($args['sslverify']) || !is_wp_error($response) || !defined('WPINC')) {
            return $response;
        }
        $message = $response->get_error_message();
        if (stripos($message, 'SSL certificate') === false && !preg_match('/\bcURL error (60|77)\b/i', $message)) {
            return $response;
        }
        $args['sslverify'] = true;
        $args['sslcertificates'] = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
        $response = $transport($url, $args);
        $dir = wpc_state_dir();
        if ($dir !== '' && (is_dir($dir) || @mkdir($dir, 0755, true) || is_dir($dir)) && function_exists('wpc_cache_first_log')) {
            $day = gmdate('Ymd');
            $site = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 0;
            [$saved, $claimed] = wpc_fs_update($dir . '/tls-ca-' . $site, static function ($previous) use ($day) {
                return $previous === $day ? [null, false] : [$day, true];
            }, true);
            if ($saved && $claimed) {
                wpc_cache_first_log('tls-ca-fallback', '', '', ['host' => strtolower((string) parse_url($url, PHP_URL_HOST))]);
            }
        }
        return $response;
    }
}

if (!function_exists('wpc_tls_loopback_sslverify')) {
    function wpc_tls_loopback_sslverify($url, $preserve_filter = false)
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $local_hosts = ['127.0.0.1', '[::1]'];
        foreach (['home_url', 'site_url'] as $site_url) {
            if (function_exists($site_url)) {
                $local_hosts[] = strtolower((string) parse_url($site_url(), PHP_URL_HOST));
            }
        }
        if ($host !== '' && in_array($host, $local_hosts, true)) {
            return $preserve_filter ? (bool) apply_filters('wpc_service_sslverify', false, $url) : false;
        }
        return !function_exists('wpc_service_sslverify') || wpc_service_sslverify($url);
    }
}

if (!function_exists('wpc_tls_loopback_request')) {
    function wpc_tls_loopback_request($transport, $url, array $args)
    {
        $args['sslverify'] = wpc_tls_loopback_sslverify($url);
        if ($args['sslverify']) {
            return wpc_tls_request($transport, $url, $args);
        }
        $args['redirection'] = $args['redirection'] ?? apply_filters('http_request_redirection_count', 5, $url);
        if (function_exists('wpc_service_http_args')) {
            $args = wpc_service_http_args($args, $url);
        }
        $redirects = max(0, (int) $args['redirection']);
        $remaining = $redirects;
        while (true) {
            $args['redirection'] = $args['sslverify'] ? $remaining : 0;
            $response = wpc_tls_request($transport, $url, $args);
            $code = (int) wp_remote_retrieve_response_code($response);
            if ($redirects === 0 || $args['sslverify'] || $code < 300 || $code >= 400) {
                return $response;
            }
            $location = wp_remote_retrieve_header($response, 'location');
            if (!is_string($location) || $location === '') {
                return $response;
            }
            if ($remaining-- <= 0) {
                return new WP_Error('http_request_failed', 'Too many redirects.');
            }
            $url = preg_match('~^https?://~i', $location) ? $location : WP_Http::make_absolute_url($location, $url);
            $args['sslverify'] = wpc_tls_loopback_sslverify($url);
        }
    }
}

<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/requests.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (is_file(__DIR__ . '/../addons/cache/wpc-shim.php')) {
    include __DIR__ . '/../addons/cache/wpc-shim.php';
}






class wps_ic_requests
{

  public $responseCode;
  public $responseBody;

  public function __construct() {

  }


  public function getResponseCode($call) {
    $this->responseCode = wp_remote_retrieve_response_code($call);
    return $this->responseCode;
  }


  public function getResponseBody($call) {
    $this->responseBody = wp_remote_retrieve_body($call);
    return $this->responseBody;
  }

  public function getErrorMessage($call) {
    return $call->get_error_message();
  }


  public function POST($url, $urlParams, $configParams = ['timeout' => 30]) {
    $urlParams = ['body' => wp_json_encode($urlParams)];
    $params = array_merge($urlParams, $configParams);
    $call = wpc_tls_request('wp_remote_post', $url, $params);
    return $call;
  }


  public function GET($baseUrl, $params, $configParams = null) {

    
    $url = add_query_arg($params, $baseUrl);

    if ($configParams === null) {
      $configParams = ['timeout' => 30, 'sslverify' => wpc_service_sslverify($url), 'user-agent' => WPS_IC_API_USERAGENT];
    }

    if (!isset($configParams['timeout']) || $configParams['timeout'] == '0') {
      $configParams['timeout'] = 30;
    }


    $call = wpc_tls_request('wp_remote_get', $url, $configParams);

    if (wp_remote_retrieve_response_code($call) == 200) {
      
      $body = wp_remote_retrieve_body($call);
      $bodyDecoded = json_decode($body);

      if (empty($bodyDecoded)) {
        return $body;
      } else {
        return $bodyDecoded;
      }

    } else {
      return false;
    }
  }


  public function keys_cf_post($action, array $params, array $args) {
    unset($params['action']);
    $url = add_query_arg('action', $action, WPS_IC_KEYSURL);
    $args['body'] = $params;
    $args['sslverify'] = true;
    return wpc_tls_request('wp_remote_post', $url, $args);
  }


  
















  public function keys($action, array $params, $timeout = 8) {
    $t0   = microtime(true);
    if (in_array($action, ['setupCF', 'refreshCF', 'updateCFConfig', 'disconnectCF', 'updateCFCname'], true)) {
      $call = $this->keys_cf_post($action, $params, ['timeout' => (int) $timeout, 'user-agent' => WPS_IC_API_USERAGENT]);
    } else {
      $url  = add_query_arg(array_merge(['action' => $action], $params), WPS_IC_KEYSURL);
      $call = wpc_tls_request('wp_remote_get', $url, ['timeout' => (int) $timeout, 'sslverify' => wpc_service_sslverify($url), 'user-agent' => WPS_IC_API_USERAGENT]);
    }
    $out  = ['ok' => false, 'data' => null, 'why' => '', 'code' => '', 'step' => '', 'empty' => false, 'ms' => 0];
    if (is_wp_error($call)) {
      $msg = $call->get_error_message();
      $out['why'] = (stripos($msg, 'timed out') !== false || stripos($msg, 'timeout') !== false) ? 'timeout' : 'transport:' . substr($msg, 0, 60);
    } else {
      $code = (int) wp_remote_retrieve_response_code($call);
      if ($code !== 200) {
        $out['why'] = 'http:' . $code;
        $out['empty'] = trim((string) wp_remote_retrieve_body($call)) === '';
      } else {
        $body = json_decode(wp_remote_retrieve_body($call));
        if (!is_object($body)) {
          $out['why'] = 'non-json';
        } elseif (isset($body->success) && $body->success === false) {
          $refusal = $body->data ?? null;
          if (is_object($refusal)) {
            $out['code'] = isset($refusal->code) && is_scalar($refusal->code) ? substr(preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $refusal->code), 0, 60) : '';
            $out['step'] = isset($refusal->step) && is_scalar($refusal->step) ? substr(preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $refusal->step), 0, 60) : '';
          }
          $named = $out['code'] !== '' ? $out['code'] : $out['step'];
          $out['why'] = 'refused:' . ($named !== '' ? $named : (is_string($refusal) ? substr($refusal, 0, 80) : 'no reason'));
        } elseif (!isset($body->data)) {
          $out['why'] = 'no-data';
        } else {
          $out['ok']   = true;
          $out['data'] = $body->data;
        }
      }
    }
    $out['ms'] = (int) round((microtime(true) - $t0) * 1000);
    if (!$out['ok'] && function_exists('wpc_cache_first_log')) {
      wpc_cache_first_log('keys-call-failed', '', '', ['action' => (string) $action, 'why' => $out['why'], 'ms' => $out['ms']]);
    }
    return $out;
  }


  









  public static function keys_cf_parts($data, $action = '') {
    $block = is_object($data) && isset($data->cf) ? $data->cf : (is_array($data) && isset($data['cf']) ? $data['cf'] : null);
    $block = is_object($block) ? (array) $block : (is_array($block) ? $block : []);
    $labels = ['ip_allow' => 'IP allow list', 'cache_rules' => 'cache rules', 'dns' => 'DNS record'];
    $out = ['parts' => [], 'failed' => [], 'detail' => ''];
    $said = [];
    foreach ($labels as $name => $label) {
      if (!isset($block[$name])) {
        continue;
      }
      $part = is_object($block[$name]) ? (array) $block[$name] : (is_array($block[$name]) ? $block[$name] : []);
      $ok = !empty($part['ok']);
      $error = (!$ok && isset($part['error']) && is_scalar($part['error'])) ? substr(trim(strip_tags((string) $part['error'])), 0, 160) : '';
      $out['parts'][$name] = ['ok' => $ok, 'error' => $error];
      if (!$ok) {
        $out['failed'][] = $name;
      }
      $said[] = $label . ' ' . ($ok ? 'ok' : 'failed' . ($error !== '' ? ' (' . $error . ')' : ''));
    }
    if ($said) {
      $out['detail'] = 'Cloudflare writes by the provisioning server: ' . implode(', ', $said);
      if (function_exists('wpc_cache_first_log')) {
        $fields = ['action' => (string) $action];
        foreach ($out['parts'] as $name => $part) {
          $fields[$name] = $part['ok'] ? 'ok' : ('failed' . ($part['error'] !== '' ? ':' . substr($part['error'], 0, 80) : ''));
        }
        wpc_cache_first_log('keys-cf-parts', '', '', $fields);
      }
    }
    return $out;
  }


}

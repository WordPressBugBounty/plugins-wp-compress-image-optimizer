<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/connect.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */



class wps_ic_connect extends wps_ic
{


    public static $Requests;
    public static $options;

    const REFUSAL_CODES = ['site-address-refused', 'site-already-connected'];
    const REFUSAL_MSG_MAX = 300;

    public static function refusal($answer)
    {
        if (!is_object($answer) || !empty($answer->success) || !isset($answer->data) || !is_object($answer->data)) {
            return null;
        }
        $code = isset($answer->data->code) && is_string($answer->data->code) ? $answer->data->code : '';
        if (!in_array($code, self::REFUSAL_CODES, true)) {
            return null;
        }
        $msg = '';
        if (isset($answer->data->msg) && is_string($answer->data->msg)) {
            $msg = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $answer->data->msg));
            if (function_exists('mb_substr')) {
                $msg = mb_substr($msg, 0, self::REFUSAL_MSG_MAX, 'UTF-8');
            } else {
                $msg = substr($msg, 0, self::REFUSAL_MSG_MAX);
            }
        }
        return ['code' => $code, 'msg' => $msg];
    }

    public static function refusal_copy($refusal)
    {
        if (!is_array($refusal) || empty($refusal['code'])) {
            return '';
        }
        if (!empty($refusal['msg']) && is_string($refusal['msg'])) {
            return $refusal['msg'];
        }
        if ($refusal['code'] === 'site-already-connected') {
            return __('Your site is already connected to a different access key.', WPS_IC_TEXTDOMAIN);
        }
        return '';
    }

    public function __construct()
    {
        self::$Requests = new wps_ic_requests();
        self::$options = new wps_ic_options();
    }


    public function connectLite($return = false)
    {
        if (!current_user_can('manage_wpc_settings')) {
            if ($return) {
                return false;
            } else {
                wp_send_json_error('Forbidden.');
            }
        }

        
        $siteurl = urlencode(site_url());
        delete_option('wpsShowAdvanced');

        
        $uri = WPS_IC_KEYSURL . '?action=connectLite&domain=' . $siteurl . '&plugin_version=' . self::$version . '&hash=' . md5(time()) . '&time_hash=' . time();

        
        $call = false;
        $proof = '';
        try {
            $proof = bin2hex(random_bytes(32));
            if (update_option('wpc_lite_connect_proof', ['value' => $proof, 'expires' => time() + 120], false)) {
                $call = self::$Requests->GET(WPS_IC_KEYSURL, ['action' => 'connectLite', 'domain' => $siteurl, 'plugin_version' => self::$version, 'hash' => md5(time()), 'time_hash' => time(), 'proof' => $proof], ['timeout' => 60, 'sslverify' => true]);
            }
        } finally {
            $pendingProof = get_option('wpc_lite_connect_proof');
            if (is_array($pendingProof) && ($pendingProof['value'] ?? '') === $proof) {
                delete_option('wpc_lite_connect_proof');
            }
        }

        if (!empty($call)) {
            if ($call->success && $call->data->apikey != '') {
                $options = new wps_ic_options();
                if (class_exists('wps_ic_plan')) {
                    wps_ic_plan::keep_settled_features();
                }
                $options->set_option('api_key', $call->data->apikey);
                $options->set_option('version', 'lite');

                update_option('ic_cdn_zone_name', '');

                $settings = get_option(WPS_IC_SETTINGS);
                $sizes = get_intermediate_image_sizes();

                if (!empty($sizes)) {
                    foreach ($sizes as $key => $value) {
                        $settings['thumbnails'][$value] = 1;
                    }
                }


                $default_Settings = self::$options->get_preset('lite');
                if (function_exists('wpc_drop_preset_advanced_cache_if_foreign')) {
                    $default_Settings = wpc_drop_preset_advanced_cache_if_foreign($default_Settings);
                }
                $settings = array_merge($default_Settings, $settings);

                update_option(WPS_IC_SETTINGS, $settings);
                update_option(WPS_IC_GUI, 'lite');
                update_option('wpsShowAdvanced', 'true');
                delete_option('wps_ic_allow_live');


                
                if (function_exists('wpc_apply_link_preset')) {
                    wpc_apply_link_preset('connect-lite');
                }

                if (function_exists('wpc_warm_home_dispatch_queue') && function_exists('wpc_warm_home_push_on') && wpc_warm_home_push_on()) {
                    wpc_warm_home_dispatch_queue('connect', 60);
                }

                if ($return) {
                    return ['connected' => true, 'liveMode' => $call->data->liveMode, 'localMode' => $call->data->localMode];
                } else {
                    wp_send_json_success(['liveMode' => $call->data->liveMode, 'localMode' => $call->data->localMode]);
                }

            } else {
                
                $refusal = self::refusal($call);
                if ($refusal !== null && self::refusal_copy($refusal) !== '') {
                    if ($return) {
                        return ['connected' => false, 'code' => $refusal['code'], 'msg' => self::refusal_copy($refusal)];
                    }
                    wp_send_json_error(['msg' => $refusal['code'], 'text' => self::refusal_copy($refusal)]);
                }
                if ($return) {
                    return 'call-failed';
                } else {
                    wp_send_json_error(['msg' => 'api-issue', 'url' => $uri]);
                }
            }

        } else {
            if ($return) {
                return 'call-failed';
            } else {
                wp_send_json_error(['msg' => 'api-issue', 'url' => $uri]);
            }
        }

    }


    public static function serveLiteProof()
    {
        wpc_send_header('Cache-Control: private, no-store, max-age=0');
        $proof = get_option('wpc_lite_connect_proof');
        if (!is_array($proof) || !isset($proof['value'], $proof['expires'])
            || !is_string($proof['value']) || !preg_match('/^[a-f0-9]{64}$/', $proof['value'])
            || (int) $proof['expires'] <= time() || !delete_option('wpc_lite_connect_proof')) {
            wp_send_json(['proof' => ''], 404);
        }
        wp_send_json(['proof' => $proof['value']]);
    }

    






    public function connectWithKey($apikey)
    {
        if (!is_string($apikey) || trim($apikey) === '') {
            return ['success' => false, 'code' => 'empty-key', 'url' => '', 'data' => null];
        }

        $siteurl = urlencode(site_url());
        
        $wpc_prev = get_option(WPS_IC_OPTIONS);
        $wpc_lite_apikey = (is_array($wpc_prev) && !empty($wpc_prev['api_key']) && isset($wpc_prev['version']) && $wpc_prev['version'] === 'lite') ? (string) $wpc_prev['api_key'] : '';
        $wpc_prev_features = class_exists('wps_ic_plan') ? wps_ic_plan::settled_features() : null;

        
        $uri = WPS_IC_KEYSURL . '?action=connectV6&apikey=' . $apikey . '&domain=' . $siteurl . '&plugin_version=' . self::$version . '&hash=' . md5(time()) . '&time_hash=' . time();

        
        $call = self::$Requests->GET(WPS_IC_KEYSURL, ['action' => 'connectV6', 'apikey' => $apikey, 'lite_apikey' => $wpc_lite_apikey, 'domain' => $siteurl, 'plugin_version' => self::$version, 'hash' => md5(time()), 'time_hash' => time()], ['timeout' => 60]);

        if (empty($call)) {
            return ['success' => false, 'code' => 'call-empty', 'url' => $uri, 'data' => null];
        }

        if (!empty($call->data->code)) {
            if ($call->data->code == 'site-user-different' || $call->data->code == 'site-already-connected') {
                
                return ['success' => false, 'code' => 'site-already-connected', 'url' => $uri, 'data' => $call->data];
            } elseif ($call->data->code == 'apikey-in-use') {
                return ['success' => false, 'code' => 'apikey-in-use', 'url' => $uri, 'data' => $call->data];
            }
        }

        $refusal = self::refusal($call);
        if ($refusal !== null && $refusal['code'] === 'site-address-refused' && self::refusal_copy($refusal) !== '') {
            return ['success' => false, 'code' => 'site-address-refused', 'url' => $uri, 'data' => $call->data, 'msg' => self::refusal_copy($refusal)];
        }

        if (!empty($call->success)
            && is_string($call->data->apikey ?? null) && $call->data->apikey !== ''
            && is_string($call->data->response_key ?? null) && $call->data->response_key !== '') {
            
            
            wpc_v2_identity_clear();

            $options = new wps_ic_options();
            $options->set_option('api_key', $call->data->apikey);
            $options->set_option('response_key', $call->data->response_key);
            $options->set_option('version', 'pro');

            update_option(WPS_IC_GUI, 'lite');
            update_option('wpsShowAdvanced', 'true');


            $zone_name = $call->data->zone_name ?? '';

            if (!empty($zone_name)) {
                update_option('ic_cdn_zone_name', $zone_name);
            }


            if (isset($call->data->zone_id) && ctype_digit((string) $call->data->zone_id)) {
                update_option('wpc_v2_zone_id', (string) $call->data->zone_id, false);
            }

            $settings = get_option(WPS_IC_SETTINGS);

            
            
            
            
            
            
            
            
            
            
            
            
            $settings = is_array($settings) ? $settings : [];
            $alreadyConfigured = isset($settings['live-cdn']) || isset($settings['serve']);

            if (!$alreadyConfigured) {
                $sizes = get_intermediate_image_sizes();
                if ($sizes) {
                    foreach ($sizes as $key => $value) {
                        $settings['thumbnails'][$value] = 1;
                    }
                }


                $default_Settings = self::$options->get_preset('aggressive');
                if (function_exists('wpc_drop_preset_advanced_cache_if_foreign')) {
                    $default_Settings = wpc_drop_preset_advanced_cache_if_foreign($default_Settings);
                }
                
                
                $settings = array_merge($default_Settings, $settings);

                $settings['live-cdn'] = '1';
                update_option(WPS_IC_SETTINGS, $settings);

                
                
                
                update_option(WPS_IC_PRESET, 'aggressive');
            }


            
            if (function_exists('wpc_apply_link_preset')) {
                wpc_apply_link_preset('connect');
            }

            

            $cache = new wps_ic_cache_integrations();
            $cache::purgeAll();
            delete_option('wps_ic_url_changed');

            update_option('wpc_v2_force_provision', 1, false);

            delete_transient('wps_ic_account_status');

            if (class_exists('wps_ic_plan') && (!isset($call->data->version) || wps_ic_plan::apply_payload($call->data, 'key', $wpc_prev_features) === false)) {
                wps_ic_plan::restore_settled_features();
            }
            if (function_exists('wpc_warm_home_dispatch_queue') && function_exists('wpc_warm_home_push_on') && wpc_warm_home_push_on()) {
                wpc_warm_home_dispatch_queue('connect', 60);
            }
            return ['success' => true, 'code' => 'connected', 'url' => $uri, 'data' => $call->data];
        }

        return ['success' => false, 'code' => 'not-successful', 'url' => $uri, 'data' => isset($call->data) ? $call->data : null];
    }


    public function connect()
    {
        ini_set('max_execution_time', '120');

        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wpc_live_connect')) {
            wp_send_json_error('Forbidden.');
        }

        
        $apikey = sanitize_text_field($_POST['apikey']);
        $siteurl = urlencode(site_url());

        
        $uri = WPS_IC_KEYSURL . '?action=connectV6&apikey=' . $apikey . '&domain=' . $siteurl . '&plugin_version=' . self::$version . '&hash=' . md5(time()) . '&time_hash=' . time();

        
        if (!empty($apikey)) {
            if ($apikey == '1') {
                wp_send_json_error(['msg' => 'api-issue', 'code' => 'call-empty', 'url' => $uri]);
            } else if ($apikey == '2') {
                wp_send_json_error(['msg' => 'api-issue', 'code' => 'not-successful', 'url' => $uri]);
            } else if ($apikey == '3') {
                wp_send_json_error(['msg' => 'apikey-in-use', 'url' => $uri]);
            } else if ($apikey == '4') {
                wp_send_json_error(['msg' => 'site-already-connected', 'url' => $uri]);
            }
        }

        $result = $this->connectWithKey($apikey);

        if ($result['success']) {
            wp_send_json_success(['liveMode' => $result['data']->liveMode, 'localMode' => $result['data']->localMode]);
        }

        if ($result['code'] == 'site-address-refused' && !empty($result['msg'])) {
            wp_send_json_error(['msg' => 'site-address-refused', 'text' => $result['msg']]);
        }

        if ($result['code'] == 'site-already-connected' || $result['code'] == 'apikey-in-use') {
            wp_send_json_error(['msg' => $result['code'], 'url' => $result['url']]);
        }

        wp_send_json_error(['msg' => 'api-issue', 'code' => $result['code'], 'url' => $result['url']]);
    }


}

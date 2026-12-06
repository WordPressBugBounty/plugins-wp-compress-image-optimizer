<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/ajax.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (is_file(__DIR__ . '/../addons/cache/wpc-shim.php')) {
    include __DIR__ . '/../addons/cache/wpc-shim.php';
}
if (!function_exists('wpc_plugin_dependency_load') || !wpc_plugin_dependency_load('addons/legacy/restore-plan.php', 'callable', 'wpc_restore_attached_path')) {
    return;
}


if (!function_exists('wpc_loopback_connect')) {
    




    function wpc_loopback_connect($remote, &$errno, &$errstr, $timeout, $context)
    {
        return @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
    }
}




class wps_ic_ajax extends wps_ic
{
    
    const BULK_DRAIN_CRON = 'wpc_bulk_drain_cron';

    public static $API_URL = WPS_IC_CRITICAL_API_URL;
    public static $PAGESPEED_URL = WPS_IC_PAGESPEED_API_URL;
    public static $PAGESPEED_URL_HOME = WPS_IC_PAGESPEED_API_URL_HOME;
    public static $CRITICAL_URL_HOME = WPS_IC_CRITICAL_API_URL_HOME;


    public static $local;
    public static $options;
    public static $settings;
    public static $accountStatus;

    public static $logo_compressed;
    public static $logo_uncompressed;
    public static $logo_excluded;
    public static $count_thumbs;

    public static $cacheIntegrations;

    public static $version;
    public static $Requests;
    public static $apikey;

    public static function wpc_requests()
    {
        if (!self::$Requests instanceof wps_ic_requests) {
            self::$Requests = new wps_ic_requests();
        }
        return self::$Requests;
    }

    public function __construct()
    {
        self::$Requests = new wps_ic_requests();
        add_action('wp_ajax_wpc_lite_proof', ['wps_ic_connect', 'serveLiteProof']);
        add_action('wp_ajax_nopriv_wpc_lite_proof', ['wps_ic_connect', 'serveLiteProof']);

        if (is_admin()) {
            self::$version = str_replace('.', '', parent::$version);
            self::$cacheIntegrations = new wps_ic_cache_integrations();
            self::$settings = get_option(WPS_IC_SETTINGS);
            self::$options = get_option(WPS_IC_OPTIONS);


            if (empty(self::$settings['live-cdn']) || self::$settings['live-cdn'] != '1') {
                $cfSettings = get_option(WPS_IC_CF);
                if (!empty($cfSettings['settings']['cdn']) && $cfSettings['settings']['cdn'] == '1') {
                    self::$settings['live-cdn'] = '1';
                } else {
                    $cdnOn = WPC_Negotiated_Delivery::serve_lane_on(self::$settings);
                    if (!$cdnOn && (!empty(self::$settings['css']) && self::$settings['css'] == '1')) $cdnOn = true;
                    if (!$cdnOn && (!empty(self::$settings['js']) && self::$settings['js'] == '1')) $cdnOn = true;
                    if (!$cdnOn && (!empty(self::$settings['fonts']) && self::$settings['fonts'] == '1')) $cdnOn = true;
                    if ($cdnOn) self::$settings['live-cdn'] = '1';
                }
            }

            self::$apikey = parent::$api_key;
            self::$count_thumbs = count(get_intermediate_image_sizes());
            self::$local = parent::$local;
            self::$logo_compressed = WPS_IC_URI . 'assets/images/legacy/logo-compressed.svg';
            self::$logo_uncompressed = WPS_IC_URI . 'assets/images/legacy/logo-not-compressed.svg';
            self::$logo_excluded = WPS_IC_URI . 'assets/images/legacy/logo-excluded.svg';

            
            $this->add_ajax('wpsChangeGui');
            
            
            $this->add_ajax('wpc_v2_diag');
            
            add_action('wp_ajax_wpc_image_doctor', ['wps_ic_image_doctor', 'ajax']);

            
            
            if ($this->isAgencyPortal()) {
                $this->add_ajax('wps_ic_ajax_v2_checkbox_batch');
                $this->add_ajax('wps_ic_save_mode');
                $this->add_ajax('wps_ic_save_excludes_settings');
                $this->add_ajax('wps_ic_get_setting');
                $this->add_ajax('wpc_agency_fetch_gps');
                
                $this->add_ajax('wpsScanFonts');
                $this->add_ajax('wpsRemoveFont');
                $this->add_ajax('wpsPurgeFontCache');
                
                $this->add_ajax('wpc_ic_checkCFToken');
                $this->add_ajax('wpc_ic_checkCFConnect');
                $this->add_ajax('wpc_cf_check_permissions');
                $this->add_ajax('wpc_natural_diag');
                $this->add_ajax('wpc_legacy_lever');
                $this->add_ajax('wpc_natural_force');
                $this->add_ajax('wpc_img_diag');
                $this->add_ajax('wpc_ic_checkCFDisconnect');
                $this->add_ajax('wpc_ic_refreshCFConnection');
                $this->add_ajax('wpc_ic_setupCF');
                $this->add_ajax('wps_ic_save_cf_cdn');
                $this->add_ajax('wps_ic_get_cf_cdn');
                
                
                
                
                $this->add_ajax('wps_ic_cname_add');
                $this->add_ajax('wps_ic_cname_retry');
                $this->add_ajax('wps_ic_remove_cname');
                $this->add_ajax('wps_ic_get_purge_rules');
                $this->add_ajax('wps_ic_save_purge_hooks_settings');
                $this->add_ajax('wps_ic_get_cache_cookies');
                $this->add_ajax('wps_ic_save_cache_cookies_settings');
                $this->add_ajax('wps_ic_get_cache_query_params');
                $this->add_ajax('wps_ic_save_cache_query_params_settings');
                $this->add_ajax('wps_ic_purge_after_save');
                $this->add_ajax('wpc_ic_ajax_set_preset');
                
                $this->add_ajax('wps_ic_export_settings');
                $this->add_ajax('wps_ic_import_settings');
                $this->add_ajax('wps_ic_set_default_settings');


                $this->add_ajax('wps_ic_optimize_start');
                $this->add_ajax('wps_ic_optimize_status');
            }

            if (!empty(parent::$api_key)) {
                
                $this->add_ajax('wps_fetchInitialTest');
                $this->add_ajax('wpc_psi_progress');
                $this->add_ajax('wps_ic_pull_stats');

                
                $this->add_ajax('wpsRemoveFont');
                $this->add_ajax('wpsScanFonts');
                $this->add_ajax('wpsPurgeFontCache');

                
                $this->add_ajax('wpc_ic_checkCFToken');
                $this->add_ajax('wpc_ic_checkCFConnect');
                $this->add_ajax('wpc_cf_check_permissions');
                $this->add_ajax('wpc_natural_diag');
                $this->add_ajax('wpc_legacy_lever');
                $this->add_ajax('wpc_natural_force');
                $this->add_ajax('wpc_img_diag');
                $this->add_ajax('wpc_ic_checkCFDisconnect');
                $this->add_ajax('wpc_ic_refreshCFConnection');
                $this->add_ajax('wpc_ic_setupCF');

                
                $this->add_ajax('wps_ic_critical_get_assets');
                $this->add_ajax('wps_ic_critical_run');
                $this->add_ajax('wps_ic_get_setting');
                $this->add_ajax('wps_ic_save_excludes_settings');

                
                $this->add_ajax('wps_ic_remove_key');
                $this->add_ajax('wpc_ic_set_mode');
                $this->add_ajax('wpc_ic_ajax_set_preset');
                $this->add_ajax('wps_ic_cname_add');
                $this->add_ajax('wps_ic_cname_retry');
                $this->add_ajax('wps_ic_remove_cname');
                $this->add_ajax('wps_ic_exclude_list');
                $this->add_ajax('wps_ic_geolocation');
                $this->add_ajax('wps_ic_geolocation_force');

                
                $this->add_ajax('wps_ic_StopBulk');
                $this->add_ajax('wps_ic_getBulkStats');
                $this->add_ajax('wps_ic_bulkCompressHeartbeat');
                $this->add_ajax('wps_ic_bulkRestoreHeartbeat');
                $this->add_ajax('wps_ic_isBulkRunning');
                $this->add_ajax('wpc_ic_start_bulk_restore');
                $this->add_ajax('wpc_ic_start_bulk_compress');
                $this->add_ajax('wps_ic_doBulkCompress');
                $this->add_ajax('wpc_bulk_v2_drain');
                $this->add_ajax('wpc_bulk_v2_restore_drain');
                $this->add_ajax('wpc_bulk_v2_restore_drain_loop');       
                $this->add_ajax_nopriv('wpc_bulk_v2_restore_drain_loop');
                $this->add_ajax('wpc_bulk_v2_drain_loop');               
                $this->add_ajax_nopriv('wpc_bulk_v2_drain_loop');
                $this->add_ajax('wpc_bulk_ledger_dump');
                $this->add_ajax('wpc_v2_compress_probe');
                $this->add_ajax('wpc_v2_full_debug');
                $this->add_ajax('wpc_wire_doctor');
                $this->add_ajax('wps_ic_bulkCompressCleanup');
                $this->add_ajax('wps_ic_bulkRestoreCleanup');
                $this->add_ajax('wps_ic_media_library_bulk_heartbeat');
                $this->add_ajax('wps_ic_doBulkRestore');
                $this->add_ajax('wps_ic_RestoreFinished');

                $this->add_ajax('wps_ic_media_library_heartbeat');
                $this->add_ajax('wps_ic_compress_live');
                $this->add_ajax('wps_ic_restore_live');


                $this->add_ajax('wpc_async_phase_a');
                $this->add_ajax_nopriv('wpc_async_phase_a');
                $this->add_ajax('wpc_async_restore_regen');
                $this->add_ajax_nopriv('wpc_async_restore_regen');


                $this->add_ajax('wpc_delivery_verify_async');
                $this->add_ajax_nopriv('wpc_delivery_verify_async');


                $this->add_ajax('wpc_async_image_bg_retry');
                $this->add_ajax_nopriv('wpc_async_image_bg_retry');
                $this->add_ajax('wps_ic_get_card');  
                $this->add_ajax('wps_ic_variant_count');
                $this->add_ajax('wps_ic_check_customer_activity');  
                $this->add_ajax('wps_ic_pull_manifest');
                
                
                
                add_action('wp_ajax_nopriv_wps_ic_check_customer_activity', function () { wp_send_json_success(['enabled' => false]); });
                add_action('wp_ajax_nopriv_wps_ic_pull_manifest', function () { wp_send_json_success(['enabled' => false]); });
                
                
                add_action('wp_ajax_wpc_v2_pull_drain_loop',        'wpc_v2_pull_drain_loop_handler');
                add_action('wp_ajax_nopriv_wpc_v2_pull_drain_loop', 'wpc_v2_pull_drain_loop_handler');
                $this->add_ajax('wpc_bulk_clear_stuck_compressing');
                $this->add_ajax('wpc_purge_variants');
                $this->add_ajax('wps_ic_exclude_live');
                $this->add_ajax('wps_ic_purge_local_variants');
                $this->add_ajax('wpc_ic_unviewed_images_count');
                $this->add_ajax('wps_ic_image_stats');

                $this->add_ajax('wps_ic_ajax_v2_checkbox');
                $this->add_ajax('wps_ic_ajax_v2_checkbox_batch');
                $this->add_ajax('wps_ic_purge_after_save');
                $this->add_ajax('wps_ic_ajax_checkbox');

                $this->add_ajax('wps_ic_purge_cdn');
                $this->add_ajax('wps_ic_purge_html');
                $this->add_ajax('wpc_purge_receipts');
                $this->add_ajax('wpc_cf_doctor');
                $this->add_ajax('wps_ic_purge_critical_css');
            $this->add_ajax('wps_ic_crit_land_check');
                $this->add_ajax('wps_ic_preload_page');
                $this->add_ajax('wps_ic_generate_critical_css');
                $this->add_ajax('wps_ic_rebuild_optimizations');

                $this->add_ajax('wps_ic_dismiss_notice');
                $this->add_ajax('wps_ic_fix_notice');
                $this->add_ajax('wps_ic_save_mode');
                $this->add_ajax('wps_ic_get_optimization_status_pages');
                $this->add_ajax('wps_ic_save_optimization_status');

                $this->add_ajax('wps_ic_get_page_excludes_popup_html');
                $this->add_ajax('wps_ic_save_page_excludes_popup');
                $this->add_ajax('wps_ic_resetTest');
                $this->add_ajax('wps_ic_optimize_start');
                $this->add_ajax('wps_ic_optimize_status');
                $this->add_ajax('wps_ic_run_tests');
                $this->add_ajax('wps_ic_start_optimizations');
                $this->add_ajax('wps_ic_stop_optimizations');
                $this->add_ajax('wpsRunQuickTest');
                $this->add_ajax('wps_ic_run_single_optimization');
                $this->add_ajax('wps_ic_get_per_page_settings_html');
                $this->add_ajax('wps_ic_save_per_page_settings');
                $this->add_ajax('wps_ic_save_purge_hooks_settings');
                $this->add_ajax('wps_ic_save_cache_cookies_settings');
                $this->add_ajax('wps_ic_get_cache_cookies');
                $this->add_ajax('wps_ic_save_cache_query_params_settings');
                $this->add_ajax('wps_ic_get_cache_query_params');
                $this->add_ajax('wps_ic_get_purge_rules');
                $this->add_ajax('wps_ic_export_settings');
                $this->add_ajax('wps_ic_import_settings');
                $this->add_ajax('wps_ic_set_default_settings');
                $this->add_ajax('wps_ic_save_cf_cdn');
                $this->add_ajax('wps_ic_get_cf_cdn');

                

                
                $this->add_ajax('wps_ic_count_uncompressed_images');

                
                $this->add_ajax('wps_ic_settings_change');

                
                $this->add_ajax('wpc_delivery_save');
                $this->add_ajax('wpc_delivery_recheck');

                
                $this->add_ajax('wps_ic_simple_exclude_image');
                $this->add_ajax('wps_lite_connect');
                $this->add_ajax('wps_ic_live_connect');
                $this->add_ajax('wpc_claim');
                $this->add_ajax('wpc_claim_status');
            } else {
                
                $this->add_ajax('wps_lite_connect');
                $this->add_ajax('wps_ic_live_connect');
                $this->add_ajax('wpc_claim');
                $this->add_ajax('wpc_claim_status');
            }

            $this->add_ajax('wps_ic_check_optimization_status');
            $this->add_ajax('wpc_send_critical_remote');
            $this->add_ajax_nopriv('wpc_send_critical_remote');
        } else {
            $this->add_ajax('wpc_ic_set_mode');
            $this->add_ajax('wpc_send_critical_remote');
            $this->add_ajax_nopriv('wpc_send_critical_remote');
            $this->add_ajax('wps_ic_purge_html');
            $this->add_ajax('wpc_purge_receipts');
            $this->add_ajax('wpc_cf_doctor');
            $this->add_ajax('wps_ic_purge_cdn');
            $this->add_ajax('wps_ic_purge_critical_css');
            $this->add_ajax('wps_ic_preload_page');
            $this->add_ajax('wps_ic_generate_critical_css');
            $this->add_ajax('wps_ic_rebuild_optimizations');
        }


        $this->add_ajax('wps_ic_refresh_nonce');
        $this->add_ajax('wpc_gf_refresh_nonce');
        $this->add_ajax_nopriv('wpc_gf_refresh_nonce');

        
        add_action('admin_post_wpc_clear_error_log', function () {
            check_admin_referer('wpc_clear_error_log');
            if (!current_user_can('manage_options')) {
                wp_die('Forbidden.');
            }
            delete_option('wpc_error_debug_log');
            wp_redirect(wpc_settings_page_url('&view=debug_tool'));
            exit;
        });
    }

    public function add_ajax($hook)
    {
        add_action('wp_ajax_' . $hook, [$this, $hook]);
    }

    public function add_ajax_nopriv($hook)
    {
        add_action('wp_ajax_nopriv_' . $hook, [$this, $hook]);
    }


    public function wps_ic_crit_land_check()
    {
        if (!function_exists('current_user_can') || !current_user_can('manage_options')) {
            wp_send_json_error(['e' => 'cap']);
        }
        self::wpc_require_ajax_nonce('wps_ic_nonce');
        $out = ['landed' => false, 'nudged' => false];
        try {
            
            
            if (function_exists('_get_cron_array') && function_exists('wp_unschedule_event')
                && !(function_exists('wpc_gen_backoff_active') && wpc_gen_backoff_active())
                && !(function_exists('wpc_under_pressure') && wpc_under_pressure())) {
                $wpc_cr = _get_cron_array();
                $wpc_ran = 0;
                if (is_array($wpc_cr)) {
                    foreach ($wpc_cr as $wpc_ts => $wpc_hooks) {
                        if ($wpc_ts > time() || $wpc_ran >= 3) {
                            break;
                        }
                        foreach ((array) $wpc_hooks as $wpc_h => $wpc_evs) {
                            if (strpos($wpc_h, 'wpc_') !== 0 && strpos($wpc_h, 'wps_ic_') !== 0) {
                                continue;
                            }
                            
                            
                            if (in_array($wpc_h, ['wpc_lcp_repull', 'wpc_url_warm', 'wpc_crit_snapshot_send', 'wpc_plan_store_run'], true)) {
                                continue;
                            }
                            foreach ((array) $wpc_evs as $wpc_ev) {
                                if ($wpc_ran >= 3) {
                                    break 3;
                                }
                                if (!empty($wpc_ev['schedule'])) {
                                    continue; 
                                }
                                $wpc_args = isset($wpc_ev['args']) ? (array) $wpc_ev['args'] : [];
                                wp_unschedule_event($wpc_ts, $wpc_h, $wpc_args);
                                do_action_ref_array($wpc_h, $wpc_args);
                                $wpc_ran++;
                            }
                        }
                    }
                }
                $out['ran'] = $wpc_ran;
            }
            $wpc_home = home_url('/');
            $wpc_uk = class_exists('wps_ic_url_key') ? (new wps_ic_url_key())->setup($wpc_home) : '';
            if ($wpc_uk !== '' && defined('WPS_IC_CRITICAL')) {
                $wpc_d = rtrim(WPS_IC_CRITICAL, '/') . '/' . $wpc_uk . '/critical_desktop.css';
                $wpc_m = rtrim(WPS_IC_CRITICAL, '/') . '/' . $wpc_uk . '/critical_mobile.css';
                $wpc_since = (int) get_option('wpc_crit_soft_purge_at');
                $wpc_ok = @filesize($wpc_d) > 64 && @filesize($wpc_m) > 64;
                $wpc_mt = max((int) @filemtime($wpc_d), (int) @filemtime($wpc_m));
                if ($wpc_ok && ($wpc_since === 0 || $wpc_mt >= $wpc_since)) {
                    $out['landed'] = true;
                    $out['age'] = max(0, time() - $wpc_mt);
                    
                    if (!get_transient('wpc_landck_purged') && class_exists('wps_ic_cache_integrations')
                        && method_exists('wps_ic_cache_integrations', 'purgeUrlHtml')) {
                        set_transient('wpc_landck_purged', 1, 120);
                        wps_ic_cache_integrations::purgeUrlHtml($wpc_uk, '', ['context' => 'land-check']);
                    }
                } else {
                    
                    
                    
                    if (class_exists('wps_criticalCss')) {
                        try {
                            $wpc_cc = new wps_criticalCss();
                            if (method_exists($wpc_cc, 'pullDerivedArtifacts') && $wpc_cc->pullDerivedArtifacts($wpc_uk)) {
                                $out['landed'] = true;
                                $out['db_free'] = true;
                            }
                        } catch (\Throwable $e) {
                        }
                    }
                    if (empty($out['landed']) && function_exists('wpc_warm_url_queue')) {
                        
                        $out['nudged'] = (bool) wpc_warm_url_queue($wpc_home, 'land-check');
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        wp_send_json_success($out);
    }

    public function wps_ic_refresh_nonce()
    {
        if (!current_user_can('upload_files') && !current_user_can('manage_options') && !current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['msg' => 'forbidden'], 403);
        }
        wp_send_json_success(['nonce' => wp_create_nonce('wps_ic_nonce_action')]);
    }

    public function wpc_gf_refresh_nonce()
    {
        $form_id = isset($_REQUEST['form_id']) ? absint($_REQUEST['form_id']) : 0;
        if ($form_id < 1) {
            wp_send_json_error();
        }
        $action = apply_filters('wpc_gf_nonce_action', 'gform_submit_' . $form_id, $form_id);
        $field  = apply_filters('wpc_gf_nonce_field', '_gform_submit_nonce_' . $form_id, $form_id);
        wp_send_json_success(['field' => (string) $field, 'nonce' => wp_create_nonce($action)]);
    }

    
    private static function wpc_delivery_guard()
    {
        $nonce = isset($_POST['wps_ic_nonce']) ? $_POST['wps_ic_nonce'] : '';
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($nonce, 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }
        if (!class_exists('WPC_Delivery_Resolver')) {
            wp_send_json_error('resolver-unavailable');
        }
    }

    




    public function wpc_delivery_save()
    {
        self::wpc_delivery_guard();
        $settings = get_option(WPS_IC_SETTINGS);
        if (!is_array($settings)) $settings = [];

        if (isset($_POST['mode'])) {
            $mode = strtolower(sanitize_text_field(wp_unslash($_POST['mode'])));
            if (!in_array($mode, ['auto', 'webp', 'off'], true)) {
                wp_send_json_error('bad-mode');
            }
            $settings[WPC_Delivery_Resolver::NEXTGEN_OPTION] = $mode;
            
            $ceiling = ($mode === 'auto') ? 'avif' : $mode;
            foreach (WPC_Delivery_Resolver::settings_for_ceiling($ceiling) as $k => $v) {
                $settings[$k] = $v;
            }
        }

        if (isset($_POST['override'])) {
            $ov = strtolower(sanitize_text_field(wp_unslash($_POST['override'])));
            if (!in_array($ov, ['auto', 'picture', 'htaccess', 'cdn', 'edge'], true)) $ov = 'auto';
            $settings[WPC_Delivery_Resolver::OVERRIDE_OPTION] = $ov;


            $settings[WPC_Delivery_Resolver::EDGE_ORIGIN_OPTION] = ($ov === 'edge') ? '1' : '0';
        }

        update_option(WPS_IC_SETTINGS, $settings);


        if (class_exists('wps_ic_cache_integrations')) {
            wps_ic_cache_integrations::purgeAll(false, true, false, false, true);
        }
        wp_send_json_success(WPC_Delivery_Resolver::resolve_verbose(true));
    }

    
    public function wpc_delivery_recheck()
    {
        self::wpc_delivery_guard();


        if (function_exists('delete_option'))    delete_option('wpc_v2_cf_asset_mime_ok');
        if (function_exists('delete_transient')) {
            delete_transient('wpc_v2_cf_asset_mime_retry');
            delete_transient('wpc_v2_asset_probe_inflight');
        }


        if (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'natural_assets_on')) {
            wps_rewriteLogic::natural_assets_on();
        }


        if (function_exists('wpc_v2_provision_ensure_bg')) {
            if (function_exists('delete_option'))    delete_option('wpc_v2_selfheal_attempts');
            if (function_exists('delete_transient')) delete_transient('wpc_v2_selfheal_backoff');


            if (function_exists('update_option')) update_option('wpc_v2_force_provision', 1, false);
            wpc_v2_provision_ensure_bg('recheck');
        }
        wp_send_json_success(WPC_Delivery_Resolver::resolve_verbose(true));
    }

    
    
    
    
    
    public static function wpc_split_exclude_patterns($raw)
    {
        if (is_array($raw)) {
            $raw = implode("\n", $raw);
        }
        $parts = preg_split('/[\r\n,]+/', (string) $raw);
        if (!is_array($parts)) {
            return [];
        }
        $out = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p !== '') {
                $out[] = $p;
            }
        }
        return array_values(array_unique($out));
    }

    public static function wpc_ic_checkCFDisconnect()
    {
        $isAgency = defined('WPS_IC_AGENCY') && WPS_IC_AGENCY;
        if ((!$isAgency && !current_user_can('manage_wpc_settings')) || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $requests = new wps_ic_requests();

        if ($isAgency) {
            global $api;
            $apikey    = sanitize_text_field($_POST['apikey'] ?? '');
            $cfSettings = (!empty($apikey) && !empty($api) && !empty($api::$comms)) ? $api::$comms->getRemoteCFOption($apikey) : [];
            $siteUrl   = (!empty($apikey) && !empty($api) && !empty($api::$comms)) ? $api::$comms->getSiteUrl($apikey) : site_url();
        } else {
            $cfSettings = get_option(WPS_IC_CF);
            $options    = get_option(WPS_IC_OPTIONS);
            $apikey     = $options['api_key'];
            $siteUrl    = site_url();
        }

        $zoneInput = $cfSettings['zone'] ?? '';
        $token     = $cfSettings['token'] ?? '';
        $zoneName  = str_replace(['http://', 'https://', '/'], '', $siteUrl);
        $cnameHost = (!$isAgency && defined('WPS_IC_CF_CNAME')) ? trim((string) get_option(WPS_IC_CF_CNAME)) : '';
        $remoteDisconnect = [];

        
        
        if ($isAgency) {
            if (!empty($apikey) && !empty($api) && !empty($api::$comms)) {
                $remoteDisconnect = $api::$comms->deleteRemoteCFOption($apikey);
            }
        } else {
            delete_option(WPS_IC_CF);
            delete_transient('wpc_cdn_backup');
        }


        if (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'invalidate_asset_mime_proof')) {
            wps_rewriteLogic::invalidate_asset_mime_proof();
        }
        if (class_exists('WPC_Delivery_Resolver') && function_exists('delete_option')) {
            delete_option(WPC_Delivery_Resolver::STATE_OPTION);
        }
        if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
            && !wp_next_scheduled('wpc_delivery_verify')) {
            wp_schedule_single_event(time() + 5, 'wpc_delivery_verify');
        }


        try {
            if (get_option('ic_custom_cname')) {
                if (!class_exists('wps_ic_cname')) {
                    @(include_once WPS_IC_DIR . 'classes/cname.class.php');
                }
                if (class_exists('wps_ic_cname')) {
                    (new wps_ic_cname())->remove(false, true);
                }
            }
            if (defined('WPS_IC_CF_CNAME')) {
                delete_option(WPS_IC_CF_CNAME);
            }
            delete_option('wpc_cf_cname_retire');
            if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                && !wp_next_scheduled('wpc_v2_deferred_config_sync')) {
                wp_schedule_single_event(time(), 'wpc_v2_deferred_config_sync');
            }
        } catch (\Throwable $e) {

        }


        if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
            wps_ic_cache::removeHtmlCacheFiles('all');
        }

        
        
        if (!$isAgency && !class_exists('WPC_CloudflareAPI') && is_readable(WPS_IC_DIR . 'addons/cf-sdk/cf-sdk.php')) {
            include_once WPS_IC_DIR . 'addons/cf-sdk/cf-sdk.php';
        }
        if (!$isAgency && class_exists('WPC_CloudflareAPI')) {
            $teardown = WPC_CloudflareAPI::teardownOwned($token, $zoneInput, $cnameHost);
        } else {
            $remote = is_array($remoteDisconnect) ? ($remoteDisconnect['data'] ?? $remoteDisconnect) : [];
            $skipped = array_fill_keys(['cache_rules', 'waf_rules', 'renderer_access', 'ip_whitelist'], ['status' => 'skipped']);
            $teardown = ['steps' => is_array($remote['remote'] ?? null) ? $remote['remote'] : $skipped, 'dns_kept' => $remote['dns_kept'] ?? $cnameHost];
        }
        $keysAnswer = $requests->keys_cf_post('disconnectCF', ['token' => $token, 'zone' => $zoneInput, 'zoneName' => $zoneName, 'siteUrl' => $siteUrl, 'apikey' => $apikey, 'time' => microtime(true)], ['timeout' => 15]);
        $teardown['steps']['keys_notify'] = ['status' => wp_remote_retrieve_response_code($keysAnswer) == 200 ? 'ok' : 'failed'];

        wp_send_json_success(['remote' => $teardown['steps'], 'dns_kept' => $teardown['dns_kept']]);
    }


    private static function wpc_cf_error_payload($result, $token = '')
    {
        $class = class_exists('WPC_CloudflareAPI')
            ? WPC_CloudflareAPI::classifyResult($result)
            : ['ok' => false, 'mode' => 'unknown', 'detail' => ''];
        $detail = (string) $class['detail'];


        $wpc_tok_kind = '';
        if (is_string($token) && $token !== '') {
            if (strpos($token, 'cfat_') === 0) { $wpc_tok_kind = 'account'; }
            elseif (strpos($token, 'cfut_') === 0) { $wpc_tok_kind = 'user'; }
        }
        $codes  = [];
        if (is_wp_error($result)) {
            $data = $result->get_error_data();
            if (is_array($data)) {
                foreach ($data as $e) {
                    if (is_array($e) && isset($e['code'])) {
                        $codes[] = (int) $e['code'];
                    }
                }
            }
        }
        if ($class['mode'] === 'unreachable') {
            $msg = 'Your server could not reach the Cloudflare API (' . $detail . '). This is a hosting/network issue'
                . ' — your token may be perfectly fine. We already retried once automatically; try again in a minute,'
                . ' and if it keeps happening ask your host to allow outbound HTTPS to api.cloudflare.com.';
        } elseif (in_array(6003, $codes, true)) {
            $msg = 'Cloudflare says the token value is malformed (code 6003). Re-copy the token from Cloudflare'
                . ' — watch for leading/trailing spaces or a truncated paste.';
        } elseif (in_array(9109, $codes, true) || in_array(10000, $codes, true) || in_array(1000, $codes, true)) {
            $serverIp = !empty($_SERVER['SERVER_ADDR']) ? sanitize_text_field($_SERVER['SERVER_ADDR']) : '';
            $msg = 'Cloudflare rejected the token as invalid or unauthorized (' . $detail . '). Check, in this order:'
                . ' (1) the token was not rolled or deleted, (2) its TTL window has not expired,'
                . ' (3) Client IP Address Filtering on the token — these API calls come from your SERVER'
                . ($serverIp !== '' ? ' (this server reports IP ' . $serverIp . '; the outbound IP can differ on some hosts)' : '')
                . ', not your browser, so an IP filter set to your office/home IP blocks them. Remove the filter or include the server IP.';
            if ($wpc_tok_kind === 'account') {
                $msg .= ' Note: this is an ACCOUNT-owned token (cfat_) — also confirm its Account Resources'
                    . ' include the account that owns this zone, and its Zone Resources include this site.';
            }
        } elseif ($class['mode'] === 'permission') {
            $msg = $detail;
        } else {
            $msg = 'Cloudflare error: ' . ($detail !== '' ? $detail : 'no detail returned') . '.';
        }
        return ['msg' => $msg, 'kind' => $class['mode'], 'cf_codes' => $codes];
    }


    private static function wpc_cf_list_zones_retry($cfapi, $page = 1)
    {
        $zones = $cfapi->listZones($page);
        if (is_wp_error($zones) && class_exists('WPC_CloudflareAPI')) {
            $class = WPC_CloudflareAPI::classifyResult($zones);
            if (!empty($class['mode']) && $class['mode'] === 'unreachable') {
                usleep(700000);
                $zones = $cfapi->listZones($page);
            }
        }
        return $zones;
    }

    public static function wpc_cf_zone_site_url($legacyUrl)
    {
        if (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_cf_zone_host') === 1) {
            return (string) $legacyUrl;
        }
        return (string) home_url();
    }

    public static function wpc_cf_zone_site_mismatch($siteUrl, $zoneName)
    {
        $normalize = function ($value) {
            $value = strtolower(trim((string) $value));
            if ($value !== '' && strpos($value, '//') === false) {
                $value = 'http://' . $value;
            }
            $host = (string) parse_url($value, PHP_URL_HOST);
            $host = rtrim($host, '.');
            return strpos($host, 'www.') === 0 ? substr($host, 4) : $host;
        };
        $siteHost = $normalize($siteUrl);
        $zone = $normalize($zoneName);
        if ($siteHost === '' || $zone === '') {
            return ['msg' => 'The site address or the Cloudflare zone name could not be read, so the zone cannot be matched to this site.',
                'kind' => 'zone-unverified', 'site_host' => $siteHost, 'zone_name' => $zone];
        }
        if ($siteHost === $zone || substr($siteHost, -strlen($zone) - 1) === '.' . $zone) {
            return null;
        }
        return ['msg' => 'The Cloudflare zone ' . $zone . ' does not belong to this site (' . $siteHost . '). Select the zone for this domain.',
            'kind' => 'zone-site-mismatch', 'site_host' => $siteHost, 'zone_name' => $zone];
    }

    public static function wpc_ic_checkCFConnect()
    {
        $isAgency = defined('WPS_IC_AGENCY') && WPS_IC_AGENCY;
        if ((!$isAgency && !current_user_can('manage_wpc_settings')) || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $token = sanitize_text_field($_POST['token']);
        $zoneInput = sanitize_text_field($_POST['zone']);

        $cfapi = new WPC_CloudflareAPI($token);
        $check = $cfapi->checkPrivileges($zoneInput);
        if (is_wp_error($check)) {
            
            wp_send_json_error(['msg' => $check->get_error_message(), 'kind' => 'misconfig']);
        }

        $privileges = is_array($check) ? array_diff_key($check, ['token' => true]) : $check;

        if (is_array($check) && !empty($check['critical_missing'])) {
            wpc_cf_store_privileges($check);
            wp_send_json_error([
                'privileges'       => $privileges,
                'msg'              => 'Your Cloudflare API token is missing required permission(s): '
                    . implode(', ', $check['critical_missing'])
                    . '. In Cloudflare go to My Profile → API Tokens → edit this token, add the permission(s) above'
                    . ' (each is a "Permissions" row: Zone → [Group] → [Access]), Save, then reconnect here.'
                    . (!empty($check['optional_missing'])
                        ? ' Optional (not required to connect — each unlocks a feature): ' . implode('; ', $check['optional_missing']) . '.'
                        : ''),
                'critical_missing' => $check['critical_missing'],
                'optional_missing' => $check['optional_missing'],
                'tests'            => $check['tests'],
            ]);
        }
        $wpc_optional_missing = (is_array($check) && !empty($check['optional_missing'])) ? $check['optional_missing'] : [];
        $zones = self::wpc_cf_list_zones_retry($cfapi);

        if (is_wp_error($zones)) {
            $payload = self::wpc_cf_error_payload($zones, $token);
            if ($token !== '') {
                $payload['msg'] = str_replace($token, '[redacted]', $payload['msg']);
            }
            wp_send_json_error($payload);
        } else {
            $zonesOutput = [];
            foreach ($zones['result'] as $zone) {
                $zonesOutput[$zone['id']] = $zone['name'];
            }

            for ($i = 2; $i <= 20; $i++) {
                $zonesPage = self::wpc_cf_list_zones_retry($cfapi, $i);
                if (!is_wp_error($zonesPage) && !empty($zonesPage['result'])) {
                    foreach ($zonesPage['result'] as $zone) {
                        $zonesOutput[$zone['id']] = $zone['name'];
                    }
                } else {
                    break;
                }
            }
        }

        if (!empty($zonesOutput) && !empty($zonesOutput[$zoneInput])) {
            $save = ['token' => $token, 'zone' => $zoneInput, 'zoneName' => $zonesOutput[$zoneInput]];
            if ($isAgency) {
                global $api;
                $apikey = sanitize_text_field($_POST['apikey'] ?? '');
                $connectSiteUrl = (!empty($apikey) && !empty($api) && !empty($api::$comms)) ? $api::$comms->getSiteUrl($apikey) : '';
            } else {
                $connectSiteUrl = self::wpc_cf_zone_site_url(home_url());
            }
            $mismatch = self::wpc_cf_zone_site_mismatch($connectSiteUrl, $zonesOutput[$zoneInput]);
            if ($mismatch !== null) {
                wp_send_json_error($mismatch);
            }
            if ($isAgency) {
                if (!empty($apikey) && !empty($api) && !empty($api::$comms)) {
                    $api::$comms->saveRemoteCFOption($apikey, $save);
                }
            } else {
                update_option(WPS_IC_CF, wpc_cf_option_keep_settings($save, get_option(WPS_IC_CF)));
            }


            if (is_array($check)) {
                wpc_cf_store_privileges($check);
            }
            wp_send_json_success(array_merge(array_diff_key($save, ['token' => true]),
                ['optional_missing' => $wpc_optional_missing, 'privileges' => $privileges]));
        }


        if (empty($zonesOutput)) {
            wp_send_json_error([
                'msg'  => 'The token authenticated with Cloudflare but sees NO zones. In the token settings'
                    . ' (Cloudflare → My Profile → API Tokens → edit), under Zone Resources choose'
                    . ' Include → Specific zone → your domain (or All zones), Save, then reconnect.',
                'kind' => 'zone-visibility',
            ]);
        }
        wp_send_json_error([
            'msg'  => 'The token authenticated but cannot see the selected zone. It can see: '
                . implode(', ', array_values($zonesOutput))
                . '. Re-select your zone here, or fix the token\'s Zone Resources to include it, then reconnect.',
            'kind' => 'zone-mismatch',
        ]);
    }

    public static function wpc_ic_checkCFToken()
    {
        $isAgency = defined('WPS_IC_AGENCY') && WPS_IC_AGENCY;
        if ((!$isAgency && !current_user_can('manage_wpc_settings')) || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $token = sanitize_text_field($_POST['token']);
        $cfapi = new WPC_CloudflareAPI($token);
        $zones = self::wpc_cf_list_zones_retry($cfapi);

        if (is_wp_error($zones)) {


            wp_send_json_error(self::wpc_cf_error_payload($zones, $token));
        } else {
            $zonesOutput = [];

            foreach ($zones['result'] as $zone) {
                $zonesOutput[$zone['id']] = $zone['name'];
            }

            if (!empty($zonesOutput)) {
                $zonesDropdown = '';

                foreach ($zonesOutput as $zoneID => $zoneName) {
                    $zonesDropdown .= '<div data-selected-zone="' . esc_attr($zoneName) . '" data-selected-zone-id="' . esc_attr($zoneID) . '">' . esc_html($zoneName) . '</div>';
                }

                for ($i = 2; $i <= 20; $i++) {


                    $zones = self::wpc_cf_list_zones_retry($cfapi, $i);
                    if (!is_wp_error($zones) && !empty($zones['result'])) {
                        foreach ($zones['result'] as $zone) {
                            $zonesDropdown .= '<div data-selected-zone="' . esc_attr($zone['name']) . '" data-selected-zone-id="' . esc_attr($zone['id']) . '">' . esc_html($zone['name']) . '</div>';
                        }
                    } else {
                        break;
                    }
                }

                wp_send_json_success($zonesDropdown);
            }
        }

        if (empty($zones['result'])) {


            wp_send_json_error([
                'msg'  => 'The token authenticated with Cloudflare but sees NO zones. In the token settings'
                    . ' (Cloudflare → My Profile → API Tokens → edit) make sure it has Zone → Zone → Read,'
                    . ' and under Zone Resources choose Include → Specific zone → your domain (or All zones).'
                    . ' Save, then try again.',
                'kind' => 'zone-visibility',
            ]);
        } else {
            wp_send_json_error(['msg' => 'Unexpected Cloudflare response — please try again.', 'kind' => 'unknown']);
        }
    }

    public static function isFeatureEnabled($featureName)
    {
        
        if (function_exists('wpc_caps_enabled')) {
            return wpc_caps_enabled($featureName);
        }
        $feature = get_transient($featureName . 'Enabled');
        return !(!$feature || $feature == '0');
    }


    public function wpc_ic_refreshCFConnection()
    {
        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $requests = new wps_ic_requests();
        $t0 = microtime(true);
        $portal = $this->isAgencyPortal();

        if ($portal) {
            global $api;
            $apikey   = sanitize_text_field($_POST['apikey'] ?? '');
            $cf       = (!empty($apikey) && !empty($api) && !empty($api::$comms)) ? $api::$comms->getRemoteCFOption($apikey) : [];
            $siteUrl  = (!empty($apikey) && !empty($api) && !empty($api::$comms)) ? $api::$comms->getSiteUrl($apikey) : site_url();
        } else {
            $options  = get_option(WPS_IC_OPTIONS);
            $apikey   = $options['api_key'];
            $cf       = get_option(WPS_IC_CF);
            $siteUrl  = site_url();
        }

        $token     = sanitize_text_field($cf['token'] ?? '');
        $zoneInput = sanitize_text_field($cf['zone'] ?? '');
        $zoneName  = str_replace(['http://', 'https://', '/'], '', $siteUrl);

        
        
        
        $report = [];
        $privileges = null;
        if ($token !== '' && $zoneInput !== '') {
            $cfsdk = new WPC_CloudflareAPI($token);
            list($report['rules'], $report['bypass_rule']) = $this->cfRulesReportRows($cfsdk, $zoneInput, 'refresh', $portal);
            if (!$portal) { $report['pages'] = $this->cfPagesReportRow(); }
            $report['vary_images'] = $this->cfVaryImagesReportRow($cfsdk, $zoneInput, $portal);
            $report['whitelist'] = $cfsdk->whitelistOutcome($zoneInput);
            try {
                $privileges = $cfsdk->checkPrivileges($zoneInput);
                if (is_array($privileges)) {
                    wpc_cf_store_privileges($privileges);
                }
            } catch (\Throwable $e) {
            }
        } else {
            $report['rules'] = ['ok' => false, 'mode' => 'failed', 'detail' => 'No Cloudflare token or zone stored'];
            $report['vary_images'] = ['ok' => false, 'mode' => 'skipped', 'detail' => 'Not attempted (no token)'];
        }

        
        
        
        $keys = $requests->keys('refreshCF', ['token' => $token, 'zone' => $zoneInput, 'siteUrl' => $siteUrl, 'zoneName' => $zoneName,
            'staticAssets' => $cf['settings']['assets'] ?? '1', 'htmlCache' => $cf['settings']['edge-cache'] ?? 'all',
            'cdn' => $cf['settings']['cdn'] ?? '1', 'apikey' => $apikey, 'time' => microtime(true)], 8);
        $reload = false;
        if ($keys['ok']) {
            $data        = (array) $keys['data'];
            $cfCname     = (string) ($data['cfName'] ?? '');
            $cnameLive   = false;
            if ($portal) {
                if (!empty($apikey) && !empty($api) && !empty($api::$comms)) {
                    $api::$comms->saveRemoteCFOption($apikey, null, $cfCname, $cf['settings'] ?? []);
                }
            } else {
                
                
                if ($cfCname !== '' && wpc_cf_cname_persist($cfCname, 'ajax-cf-refresh')) {
                    $reload = true;
                }
                self::$options = get_option(WPS_IC_SETTINGS);
                self::$options['cf'] = $cf['settings'] ?? [];
                update_option(WPS_IC_SETTINGS, self::$options);
                delete_option('wpc_cf_setup_pending');
                if ($cfCname !== '' && isset($cfsdk) && $cfsdk->verifyCfCnameLive($cfCname, 1, 5)) {
                    
                    if (wpc_cf_cname_gate_legacy()) {
                        update_option('wpc_cf_cname_verified', 1, false);
                    }
                    $cnameLive = true;
                }
            }
            
            
            if (isset($cfsdk)) {
                $cfsdk->applyTieredVerdict($zoneInput);
            }
            $report['keys']  = $this->cfKeysAnsweredRow($keys, 'refreshCF');
            $report['cname'] = ['ok' => $cnameLive, 'mode' => $cnameLive ? 'ok' : 'pending',
                'detail' => $cnameLive ? 'Resolving (edge-live)' : 'Not yet edge-live — promotes automatically via the heartbeat once it propagates'];
        } else {
            $report['keys']  = $this->cfKeysFailedRow($keys);
            $report['cname'] = ['ok' => false, 'mode' => 'pending', 'detail' => 'Unchanged until the provisioning server answers'];
            
            
            
            if (!$portal && $keys['why'] === 'timeout') {
                $this->cfArmSetupRetry($zoneInput);
            }
        }
        if (!$portal) {
            update_option('wpc_v2_force_provision', 1, false);
            if (function_exists('wpc_v2_schedule_config_sync')) {
                wpc_v2_schedule_config_sync();
            }
            $report['v2_sync'] = ['ok' => true, 'mode' => 'scheduled',
                'detail' => 'Scheduled (non-blocking) — re-provisions out-of-band; confirms on the next heartbeat'];
        }

        
        
        
        
        
        
        if (!$portal) {
            try {
                $naturalRow = ['ok' => false, 'mode' => 'pending', 'detail' => 'Not verified'];
                if (function_exists('wpc_v2_asset_mime_probe_run')) {
                    
                    
                    
                    
                    delete_transient('wpc_v2_cf_asset_mime_retry');
                    delete_transient('wpc_v2_asset_probe_inflight');
                    $hadNaturalProof = ((string) get_option('wpc_v2_cf_asset_mime_ok', '') === '1');
                    $naturalOk = wpc_v2_asset_mime_probe_run();
                    $naturalLast = get_option('wpc_v2_cf_asset_mime_last', []);
                    $naturalCode = is_array($naturalLast) && isset($naturalLast['code']) ? (int) $naturalLast['code'] : 0;
                    $naturalType = is_array($naturalLast) && !empty($naturalLast['ct']) ? (string) $naturalLast['ct'] : '-';
                    
                    $naturalType .= is_array($naturalLast) && !empty($naturalLast['rr']) ? ', CDN reason ' . (string) $naturalLast['rr'] : '';
                    if ($naturalOk) {
                        $naturalRow = ['ok' => true, 'mode' => 'ok',
                            'detail' => 'Natural asset URLs verified — the zone answered 200 + text/css; CSS/JS serve clean URLs'];
                        
                        
                        if (!$hadNaturalProof) {
                            if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
                                wps_ic_cache::removeHtmlCacheFiles('all');
                            }
                            if (function_exists('wpc_cache_first_log')) {
                                wpc_cache_first_log('natural-converged', '', '', ['src' => 'refresh']);
                            }
                        }
                    } else {
                        $naturalRow = ['ok' => false, 'mode' => 'pending',
                            'detail' => 'Zone is not serving plain asset paths yet (HTTP ' . $naturalCode . ', ' . $naturalType
                                . ') — needs natural-static routing enabled on the zone; re-checked hourly and applied automatically once it answers 200 + text/css'];
                    }
                }
                $report['natural_assets'] = $naturalRow;
            } catch (\Throwable $e) {
            }
            try {
                if (function_exists('wpc_corp_guard_tick')) {
                    $corpGuard = wpc_corp_guard_tick(true);
                    if ($corpGuard !== null) { $report['corp_guard'] = $corpGuard; }
                }
            } catch (\Throwable $e) {
            }
        }

        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('cf-refresh', '', '', ['rules' => $report['rules']['mode'] ?? '', 'bypass' => $report['bypass_rule']['mode'] ?? '',
                'whitelist' => $report['whitelist']['mode'] ?? '', 'keys' => $report['keys']['mode'] ?? '',
                'ms' => (int) round((microtime(true) - $t0) * 1000)]);
        }
        wp_send_json_success(['message' => 'cf-refreshed', 'report' => $report, 'privileges' => $privileges, 'reload' => $reload]);
    }

    private function cfPagesReportRow()
    {
        $proof = wpc_cf_devkey_proof();
        $floor = '';
        $settings = get_option(WPS_IC_SETTINGS, []);
        $deployCombined = wpc_cf_deploy_combined($settings);
        $combined = class_exists('wps_rewriteLogic')
            ? wps_rewriteLogic::wpc_combined_crit_on($settings, $floor) : ($deployCombined || !$proof['ok']);
        if ($combined) {
            $why = $floor !== '' ? preg_replace('/^cf-fronted:/', '', $floor)
                : ($deployCombined ? 'combined-crit on' : $proof['why']);
            return ['ok' => true, 'mode' => 'ok', 'detail' => 'Combined: ' . $why];
        }
        $stamp = get_option('wpc_cf_devkey_verified', []);
        $detail = 'Per-device pages: on';
        if ($proof['ok']) {
            $detail .= ' (edge proven ' . gmdate('Y-m-d H:i', (int) $stamp['edge_t']) . ' UTC)';
        }
        return ['ok' => true, 'mode' => 'ok', 'detail' => $detail];
    }

    






    private function cfRulesReportRows($cfsdk, $zoneId, $reason, $portal)
    {
        if ($portal) {
            $skip = wps_ic_cf_rules::converge_skip($cfsdk, $zoneId);
            return [['ok' => true, 'mode' => 'skipped', 'detail' => 'Cache rules are converged by the site itself (its own Refresh Connection or its next update)'],
                $this->cfBypassReportRow($skip['outcome'], (int) ($skip['twins'] ?? 0))];
        }
        $rules = wps_ic_cf_rules::converge($zoneId, $reason);
        $outcomes = (array) $rules['rules'];
        $skip = (string) ($outcomes[wps_ic_cf_rules::SKIP_KEY] ?? ('failed:' . $rules['why']));
        unset($outcomes[wps_ic_cf_rules::SKIP_KEY]);
        $failed = array_filter($outcomes, function ($outcome) { return strpos((string) $outcome, 'failed') === 0; });
        if ($rules['why'] === '' && $failed === []) {
            return [['ok' => true, 'mode' => 'ok', 'detail' => 'Cache rules converged'], $this->cfBypassReportRow($skip, (int) ($rules['skip_twins'] ?? 0))];
        }
        $why = $rules['why'] !== '' ? $rules['why']
            : implode(', ', array_map(function ($ref, $outcome) { return $ref . ' ' . $outcome; }, array_keys($failed), $failed));
        return [['ok' => false, 'mode' => 'failed', 'detail' => 'Cache rules: ' . $why], $this->cfBypassReportRow($skip, (int) ($rules['skip_twins'] ?? 0))];
    }

    



    private function cfVaryImagesReportRow($cfsdk, $zoneId, $portal)
    {
        if ($portal) {
            return ['ok' => true, 'mode' => 'skipped', 'detail' => 'Set by the site itself on its own Refresh Connection'];
        }
        $vary = wps_ic_cf_rules::converge_vary_images($cfsdk, $zoneId);
        $code = $vary['code'] !== '' ? ' (Cloudflare code ' . $vary['code'] . ')' : '';
        switch ($vary['result']) {
            case 'equal':
            case 'set':
                return ['ok' => true, 'mode' => 'ok', 'detail' => 'Set: converted images are served shared-cacheable'];
            case 'refused':
                return ['ok' => true, 'mode' => 'skipped', 'detail' => 'Not available on this plan (Cloudflare Pro and above); converted images stay private' . $code];
            case 'permission':
                return ['ok' => true, 'mode' => 'skipped', 'detail' => 'Not permitted by the token (needs Zone Settings Edit); converted images stay private' . $code];
            case 'off':
                return ['ok' => true, 'mode' => 'skipped', 'detail' => 'Not attempted (switched off on this site)'];
            case 'mismatch':
                return ['ok' => false, 'mode' => 'failed', 'detail' => 'Cloudflare did not keep the setting; converted images stay private'];
            case 'unanswered':
                return ['ok' => false, 'mode' => 'failed', 'detail' => 'Could not reach Cloudflare; the setting was left as it is'];
            default:
                return ['ok' => false, 'mode' => 'failed', 'detail' => 'Could not reach Cloudflare' . $code . '; converted images stay private'];
        }
    }

    



    private function cfBypassReportRow($outcome, $twins = 0)
    {
        if ($outcome === 'permission') {
            return ['ok' => false, 'mode' => 'pending',
                'detail' => 'Optional — add "Zone → Zone WAF → Edit" to the token to enable the security-bypass rule (guarantees our optimization fetches are never blocked by Cloudflare security). Everything else works without it.'];
        }
        if (strpos($outcome, 'failed') === 0) {
            return ['ok' => false, 'mode' => 'failed', 'detail' => 'Security bypass rule: ' . substr($outcome, 7)];
        }
        if ($outcome === 'created-not-first' || $outcome === 'recreated-not-first') {
            $text = ($outcome === 'created-not-first' ? 'Created (not first)' : 'Re-created (not first)')
                . ': Cloudflare refused the first position, so an earlier custom rule on the zone can still block our optimization fetches. Move the rule "WP Compress CDN Bypass" to the top of Security → WAF → Custom rules.';
            if ($twins > 0) {
                $text .= ' ' . $twins . ' other rule(s) on the zone also test the origin token (not ours to change).';
            }
            return ['ok' => false, 'mode' => 'pending', 'detail' => $text];
        }
        $detail = ['equal' => 'Present and first', 'created' => 'Created (first rule)', 'recreated' => 'Moved back to the first position',
            'patched' => 'Shape updated', 'legacy' => 'Present (legacy firewall rules API)'];
        $text = $detail[$outcome] ?? ('Present; Cloudflare refused the fuller shape (' . substr($outcome, 5) . ')');
        if ($twins > 0) {
            $text .= '; ' . $twins . ' other rule(s) on the zone also test the origin token (not ours to change)';
        }
        return ['ok' => true, 'mode' => 'ok', 'detail' => $text];
    }

    
    private function cfKeysFailedRow(array $keys)
    {
        if ($keys['why'] === 'timeout') {
            return ['ok' => false, 'mode' => 'pending',
                'detail' => 'Provisioning server did not answer within 8 s (timeout) — registration continues in the background automatically'];
        }
        if (($keys['code'] ?? '') === 'cf-token-missing') {
            
            
            return ['ok' => false, 'mode' => 'failed',
                'detail' => 'Provisioning server refused: no Cloudflare token was sent (cf-token-missing). Nothing was changed there; the CDN hostname stays as it was. Refresh from the WP Compress settings on the site itself, or reconnect Cloudflare there'];
        }
        return ['ok' => false, 'mode' => 'failed',
            'detail' => 'Provisioning server answered with an error (' . $keys['why'] . ') — the Cloudflare steps above still ran'];
    }

    





    private function cfKeysAnsweredRow(array $keys, $action)
    {
        $parts = wps_ic_requests::keys_cf_parts($keys['data'], $action);
        $detail = 'Registered with the provisioning server (' . $keys['ms'] . ' ms)';
        if ($parts['detail'] !== '') {
            $detail .= '. ' . $parts['detail'];
        }
        return $parts['failed']
            ? ['ok' => false, 'mode' => 'failed', 'detail' => $detail]
            : ['ok' => true, 'mode' => 'ok', 'detail' => $detail];
    }

    
    private function cfArmSetupRetry($zoneId)
    {
        update_option('wpc_cf_setup_pending', ['t' => time(), 'zone' => $zoneId], false);
        if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled') && !wp_next_scheduled('wpc_cf_setup_retry', [1])) {
            wp_schedule_single_event(time() + 60, 'wpc_cf_setup_retry', [1]);
        }
        if (function_exists('wpc_spawn_cron')) {
            wpc_spawn_cron();
        }
    }


    public function wpc_cf_check_permissions()
    {
        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings'))
            || !wp_verify_nonce($_POST['wps_ic_nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error(['msg' => 'Forbidden.'], 403);
        }
        $cf = get_option(WPS_IC_CF);
        if (empty($cf['token']) || empty($cf['zone'])) {
            wp_send_json_error(['msg' => 'Cloudflare is not connected on this site.', 'kind' => 'misconfig']);
        }
        if (!class_exists('WPC_CloudflareAPI') && defined('WPS_IC_DIR') && file_exists(WPS_IC_DIR . 'addons/cf-sdk/cf-sdk.php')) {
            @(include_once WPS_IC_DIR . 'addons/cf-sdk/cf-sdk.php');
        }
        if (!class_exists('WPC_CloudflareAPI')) {
            wp_send_json_error(['msg' => 'Cloudflare SDK unavailable.', 'kind' => 'unknown']);
        }
        try {
            $sdk   = new WPC_CloudflareAPI($cf['token']);
            $privs = $sdk->checkPrivileges($cf['zone']);
        } catch (\Throwable $e) {
            wp_send_json_error(['msg' => 'Permission check failed: ' . substr($e->getMessage(), 0, 120), 'kind' => 'unknown']);
        }
        if (is_wp_error($privs)) {
            wp_send_json_error(['msg' => $privs->get_error_message(), 'kind' => 'misconfig']);
        }
        wpc_cf_store_privileges($privs);


        wp_send_json_success(['t' => time(), 'privileges' => $privs, 'purge_verified' => get_option('wpc_cf_purge_verified')]);
    }

    public function wpc_legacy_lever()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['wps_ic_nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error(['msg' => 'Forbidden.'], 403);
        }
        $lever = isset($_POST['lever']) ? sanitize_key((string) $_POST['lever']) : '';
        $lever_value  = (isset($_POST['on']) && (string) $_POST['on'] === '1') ? '1' : '0';
        $levers = function_exists('wpc_legacy_levers') ? wpc_legacy_levers() : [];
        if ($lever === '' || !isset($levers[$lever])) {
            wp_send_json_error(['msg' => 'Unknown lever.']);
        }
        if ($lever_value === '1' && !(defined('WPC_LAB_UI') && WPC_LAB_UI)) {
            wp_send_json_error(['msg' => 'Enabling requires WPC_LAB_UI.']);
        }
        $settings = get_option(WPS_IC_SETTINGS);
        if (!is_array($settings)) { $settings = []; }
        $settings[$lever] = $lever_value;
        update_option(WPS_IC_SETTINGS, $settings);
        if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
            wps_ic_cache::removeHtmlCacheFiles('all');
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('legacy-flip', '', '', ['k' => $lever, 'on' => $lever_value]);
        }
        wp_send_json_success(['lever' => $lever, 'on' => $lever_value]);
    }

    public function wpc_natural_diag()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['wps_ic_nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error(['msg' => 'Forbidden.'], 403);
        }
        $s     = get_option(WPS_IC_SETTINGS);
        $zone  = '';
        if (class_exists('wps_rewriteLogic') && !empty(wps_rewriteLogic::$zoneName)) {
            $zone = preg_replace('#/.*$#', '', trim((string) wps_rewriteLogic::$zoneName));
        }
        if ($zone === '') {
            $cf_cname = defined('WPS_IC_CF_CNAME') ? trim((string) get_option(WPS_IC_CF_CNAME, '')) : '';
            $zone = $cf_cname !== '' ? $cf_cname : trim((string) get_option('ic_custom_cname', ''));
            if ($zone === '') { $zone = trim((string) get_option('ic_cdn_zone_name', '')); }
            $zone = preg_replace('#/.*$#', '', $zone);
        }
        $gates = [
            'live_cdn'   => is_array($s) && !empty($s['live-cdn']) && (string) $s['live-cdn'] === '1',
            'zone'       => $zone !== '',
            'suppressed' => function_exists('wpc_v2_zone_cdn_suppressed') ? (bool) wpc_v2_zone_cdn_suppressed() : false,
            'forced'     => (string) get_option('wpc_natural_force', '') === '1',
            'proven'     => (string) get_option('wpc_v2_cf_asset_mime_ok', '') === '1',
        ];
        if (function_exists('wpc_v2_asset_mime_probe_run')) {
            delete_transient('wpc_v2_cf_asset_mime_retry');
            delete_transient('wpc_v2_asset_probe_inflight');
            $gates['proven'] = (bool) wpc_v2_asset_mime_probe_run($zone);
        }
        wp_send_json_success([
            'gates'  => $gates,
            'levers' => function_exists('wpc_legacy_lever_states') ? wpc_legacy_lever_states() : [],
            'zone'   => $zone,
            'canary' => $zone !== '' ? 'https://' . $zone . '/wp-includes/css/dist/block-library/style.min.css' : '',
            'last'   => get_option('wpc_v2_cf_asset_mime_last', []),
        ]);
    }

    public function wpc_img_diag()
    {
        if (!current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['msg' => 'Forbidden.'], 403);
        }
        $id  = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
        $url = isset($_REQUEST['url']) ? esc_url_raw((string) $_REQUEST['url']) : '';
        if ($id <= 0 && $url !== '' && function_exists('attachment_url_to_postid')) {
            $clean_url = (string) preg_replace('/\?.*$/', '', $url);
            $id = (int) attachment_url_to_postid($clean_url);
            if ($id <= 0) {
                $id = (int) attachment_url_to_postid((string) preg_replace('/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $clean_url));
            }
        }
        if ($id <= 0) {
            wp_send_json_error(['msg' => 'Pass ?id=<attachment id> or ?url=<full image url>.']);
        }
        $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($id) : false;
        $file = function_exists('get_attached_file') ? (string) get_attached_file($id) : '';
        $sizes = [];
        if (is_array($meta) && !empty($meta['sizes']) && is_array($meta['sizes'])) {
            foreach ($meta['sizes'] as $sk => $sv) {
                $sizes[$sk] = (isset($sv['width']) ? (int) $sv['width'] : 0) . 'x' . (isset($sv['height']) ? (int) $sv['height'] : 0)
                    . (empty($sv['file']) ? ' NO-FILE' : '');
            }
        }
        wp_send_json_success([
            'id'             => $id,
            'file'           => $file,
            'file_exists'    => $file !== '' && @file_exists($file),
            'mime'           => function_exists('get_post_mime_type') ? (string) get_post_mime_type($id) : '',
            'meta_ok'        => is_array($meta) && !empty($meta['file']),
            'full'           => is_array($meta) ? ((int) ($meta['width'] ?? 0)) . 'x' . ((int) ($meta['height'] ?? 0)) . ' ' . (string) ($meta['file'] ?? '') : null,
            'sizes'          => $sizes,
            'processable'    => (class_exists('WPC_Modern_Delivery') && method_exists('WPC_Modern_Delivery', 'is_processable'))
                ? WPC_Modern_Delivery::is_processable($id) : null,
            'offloaded'      => (class_exists('WPC_Modern_Delivery') && method_exists('WPC_Modern_Delivery', 'is_offloaded'))
                ? WPC_Modern_Delivery::is_offloaded($id) : null,
            'ic_status'      => function_exists('get_post_meta') ? get_post_meta($id, 'ic_status', true) : null,
            'url'            => function_exists('wp_get_attachment_url') ? (string) wp_get_attachment_url($id) : '',
            'cdn_exclude_hit' => call_user_func(function () use ($id) {
                $u = function_exists('wp_get_attachment_url') ? (string) wp_get_attachment_url($id) : '';
                $x = get_option('wpc-excludes', []);
                $l = (is_array($x) && !empty($x['cdn']) && is_array($x['cdn'])) ? $x['cdn'] : [];
                foreach ($l as $t) {
                    if ((string) $t !== '' && $u !== '' && strpos($u, (string) $t) !== false) { return (string) $t; }
                }
                return '';
            }),
            'cdn_excludes'   => call_user_func(function () {
                $x = get_option('wpc-excludes', []);
                return (is_array($x) && !empty($x['cdn']) && is_array($x['cdn'])) ? array_slice(array_values($x['cdn']), 0, 50) : [];
            }),
            'local_variants' => function_exists('get_post_meta') ? get_post_meta($id, 'ic_local_variants', true) : null,
        ]);
    }

    public function wpc_natural_force()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['wps_ic_nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error(['msg' => 'Forbidden.'], 403);
        }
        $on = isset($_POST['on']) && (string) $_POST['on'] === '1';
        if ($on) {
            update_option('wpc_natural_force', '1', true);
        } else {
            delete_option('wpc_natural_force');
        }
        if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
            wps_ic_cache::removeHtmlCacheFiles('all');
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('natural-forced', '', '', ['on' => $on ? 1 : 0]);
        }
        wp_send_json_success(['forced' => $on]);
    }

    public function wpc_ic_setupCF()
    {
        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $requests  = new wps_ic_requests();
        $token     = sanitize_text_field($_POST['token']);
        $zoneInput = sanitize_text_field($_POST['zone']);
        $portal    = $this->isAgencyPortal();

        if ($portal) {
            global $api;
            $apikey  = sanitize_text_field($_POST['apikey'] ?? '');
            $cf      = (!empty($apikey) && !empty($api) && !empty($api::$comms)) ? $api::$comms->getRemoteCFOption($apikey) : [];
            $siteUrl = (!empty($apikey) && !empty($api) && !empty($api::$comms)) ? $api::$comms->getSiteUrl($apikey) : site_url();
        } else {
            $options = get_option(WPS_IC_OPTIONS);
            $apikey  = $options['api_key'];
            $cf      = get_option(WPS_IC_CF);
            $siteUrl = site_url();
        }
        if (!is_array($cf)) {
            $cf = [];
        }

        $zoneName = str_replace(['http://', 'https://', '/'], '', $siteUrl);
        $zoneCheckUrl = $portal ? $siteUrl : self::wpc_cf_zone_site_url($siteUrl);

        $verifiedZoneName = (!empty($cf['zone']) && (string) $cf['zone'] === $zoneInput && !empty($cf['zoneName'])) ? (string) $cf['zoneName'] : '';
        if ($verifiedZoneName === '') {
            $lookup = (new WPC_CloudflareAPI($token))->getZoneName($zoneInput);
            if (is_wp_error($lookup)) {
                wp_send_json_error(['msg' => 'The Cloudflare zone could not be read, so it cannot be matched to this site: ' . $lookup->get_error_message(),
                    'kind' => 'zone-unverified', 'site_host' => (string) parse_url((string) $zoneCheckUrl, PHP_URL_HOST), 'zone_name' => '']);
            }
            $verifiedZoneName = (string) $lookup;
        }
        $mismatch = self::wpc_cf_zone_site_mismatch($zoneCheckUrl, $verifiedZoneName);
        if ($mismatch !== null) {
            wp_send_json_error($mismatch);
        }

        
        
        
        $cf['settings'] = wpc_cf_panel_settings($cf);
        if (!$portal) {
            update_option(WPS_IC_CF, $cf);
        }

        
        
        
        $cfsdk = new WPC_CloudflareAPI($token);
        $cf_report = [];
        list($cf_report['rules'], $cf_report['bypass_rule']) = $this->cfRulesReportRows($cfsdk, $zoneInput, 'connect', $portal);
        if (!$portal) { $cf_report['pages'] = $this->cfPagesReportRow(); }
        $cf_report['vary_images'] = $this->cfVaryImagesReportRow($cfsdk, $zoneInput, $portal);
        $cf_report['whitelist']   = $cfsdk->whitelistOutcome($zoneInput);

        $keysZoneName = (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_cf_zone_host') === 1) ? ($cf['zoneName'] ?? $zoneName) : $verifiedZoneName;
        $keys = $requests->keys('setupCF', ['token' => $token, 'zone' => $zoneInput, 'siteUrl' => $siteUrl, 'zoneName' => $keysZoneName,
            'staticAssets' => $cf['settings']['assets'], 'htmlCache' => $cf['settings']['edge-cache'], 'cdn' => $cf['settings']['cdn'], 'apikey' => $apikey, 'time' => microtime(true)], 8);
        $keysOk      = $keys['ok'];
        $data        = $keysOk ? (array) $keys['data'] : [];
        $cfCname     = $keysOk ? (string) ($data['cfName'] ?? '') : '';

        if ($cfCname !== '') {
            $cf['custom_cname'] = $cfCname;
        }

        if ($portal) {
            if ($keysOk && !empty($apikey) && !empty($api) && !empty($api::$comms)) {
                
                
                
                
                
                
                
                
                $cf['token'] = $token;
                $api::$comms->saveRemoteCFOption($apikey, $cf, $cfCname);
            }
        } elseif ($cfCname !== '') {
            update_option(WPS_IC_CF, $cf);
            wpc_cf_cname_persist($cfCname, 'ajax-connect');
        }

        
        
        if ($keysOk) {
            $cfsdk->applyTieredVerdict($zoneInput);
        }

        
        $cf_cname_live = ($cfCname !== '' && !$portal && $cfsdk->verifyCfCnameLive($cfCname, 1, 5));
        if ($cf_cname_live && wpc_cf_cname_gate_legacy()) {
            update_option('wpc_cf_cname_verified', 1, false);
        }

        if (!$portal) {
            update_option('wpc_v2_force_provision', 1, false);
            if (function_exists('wpc_v2_schedule_config_sync')) {
                wpc_v2_schedule_config_sync();
            }
            
            
            
            if (!$keysOk && strpos((string) $keys['why'], 'refused:') !== 0) {
                $this->cfArmSetupRetry($zoneInput);
            } else {
                delete_option('wpc_cf_setup_pending');
            }
        }

        
        
        
        
        $cf_report['keys']  = $keysOk
            ? $this->cfKeysAnsweredRow($keys, 'setupCF')
            : $this->cfKeysFailedRow($keys);
        $cf_report['cname'] = $keysOk
            ? ['ok' => (bool) $cf_cname_live, 'mode' => $cf_cname_live ? 'ok' : 'pending',
               'detail' => $cf_cname_live ? 'Resolving (edge-live)' : 'Not yet edge-live — promotes automatically via the heartbeat once it propagates']
            : ['ok' => false, 'mode' => 'pending',
               'detail' => 'The CDN hostname is finished in the background once the provisioning server answers (no action needed)'];
        $cf_report['v2_sync'] = ['ok' => true, 'mode' => 'scheduled',
            'detail' => 'Scheduled (non-blocking) — provisions out-of-band; confirms on the next heartbeat'];

        wp_send_json_success(['message' => $keysOk ? 'cf-connected-successfully' : 'cf-connected-cname-pending', 'report' => $cf_report,
            'keys_code' => $keys['code'] !== '' ? $keys['code'] : $keys['step']]);
    }


    public function wpc_send_critical_remote() {
        
        
        $request_origin = !empty($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : (!empty($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '');
        $site_host  = strtolower((string) parse_url(home_url(), PHP_URL_HOST));
        $origin_host  = strtolower((string) parse_url($request_origin, PHP_URL_HOST));
        $strip_www = function ($h) { return strpos((string) $h, 'www.') === 0 ? substr($h, 4) : (string) $h; };
        if ($origin_host === '' || $strip_www($origin_host) !== $strip_www($site_host)) {
            wp_send_json_error('bad-origin');
        }

        $criticalCSS = new wps_criticalCss();

        $realUrl = urldecode($_POST['realUrl']);
        $realUrl = esc_url_raw($realUrl);
        $postID = sanitize_text_field($_POST['postID']);

        


        if (strpos($realUrl, 'https://') === false && strpos($realUrl, 'http://') === false) {
            $realUrl = 'https://' . $realUrl;
        }

        


        $keys = new wps_ic_url_key();

        $allowed_params = $keys->get_allowed_params();
        $parsed_url = parse_url($realUrl);
        parse_str((string) ($parsed_url['query'] ?? ''), $query_params);

        
        $filtered_params = array_intersect_key($query_params, array_flip($allowed_params));

        
        $disallowed_params = array_diff_key($query_params, array_flip($allowed_params));

        if (!empty($disallowed_params) || !wps_ic_url_key::allowedParamValuesOk($filtered_params, (string) ($parsed_url['query'] ?? ''))) {
            wp_send_json_success('skipped');
        }

        
        $new_query = http_build_query($filtered_params);

        
        $url_host = strtolower((string) ($parsed_url['host'] ?? ''));
        if ($url_host === '' || $strip_www($url_host) !== $strip_www($site_host)) {
            wp_send_json_success('skipped');
        }

        
        $homePort = parse_url(home_url(), PHP_URL_PORT);
        $realUrl = parse_url(home_url(), PHP_URL_HOST) . ($homePort ? ':' . $homePort : '') . (isset($parsed_url['path']) ? $parsed_url['path'] : '') . '?' . $new_query;
        $realUrl = rtrim($realUrl, '?');
        $realUrl = rtrim($realUrl, '/');

        $pageUrl = (parse_url(home_url(), PHP_URL_SCHEME) ?: 'https') . '://' . $realUrl;
        $pageKey = ltrim((string) $keys->keyFor($pageUrl), '/');
        if ($pageKey === '' || !function_exists('wpc_repull_kick_now') || !function_exists('wpc_kick_key_known')
            || (function_exists('wpc_beacon_refused_by_settings') && wpc_beacon_refused_by_settings($pageUrl, $pageKey) !== '')) {
            wp_send_json_success(['skipped', $realUrl]);
        }
        $pageKnown = wpc_kick_key_known($pageKey);
        if (!$pageKnown && !(function_exists('wpc_site_page_proven') && wpc_site_page_proven($pageUrl))) {
            wp_send_json_success(['skipped', $realUrl]);
        }

        


        $criticalCSSExists = $criticalCSS->criticalExistsAjax($realUrl);
        if (!empty($criticalCSSExists)) {
            $criticalCSS->urlKey = ltrim((string) $criticalCSS->urlKey, '/');
            if (!empty($criticalCSS->criticalExists())) {
                wp_send_json_success(['exists', $realUrl, $criticalCSSExists]);
            }
        }

        
        
        
        
        
        
        
        
        
        if (!$pageKnown && !wps_ic_url_key::persistKeyUrl($pageKey, $pageUrl)) {
            wp_send_json_success(['skipped', $realUrl]);
        }
        $kicked = wpc_repull_kick_now($pageKey, false, 'interaction');

        wp_send_json_success([$kicked ? 'kicked' : 'not-kicked', $realUrl]);
    }


    public function wpc_send_critical_remote_old()
    {
        $criticalCSS = new wps_criticalCss();

        $realUrl = urldecode($_POST['realUrl']);
        $realUrl = esc_url_raw($realUrl);
        $postID = sanitize_text_field($_POST['postID']);

        


        $keys = new wps_ic_url_key();

        $allowed_params = $keys->get_allowed_params();
        $parsed_url = parse_url($realUrl);
        parse_str((string) ($parsed_url['query'] ?? ''), $query_params);

        
        $filtered_params = array_intersect_key($query_params, array_flip($allowed_params));

        
        $disallowed_params = array_diff_key($query_params, array_flip($allowed_params));

        if (!empty($disallowed_params)) {
            wp_send_json_success('skipped');
        }

        
        $new_query = http_build_query($filtered_params);

        
        $realUrl = $parsed_url['host'] . (isset($parsed_url['path']) ? $parsed_url['path'] : '') . '?' . $new_query;
        $realUrl = rtrim($realUrl, '?');
        $realUrl = rtrim($realUrl, '/');

        


        $criticalCSSExists = $criticalCSS->criticalExistsAjax($realUrl);
        if (!empty($criticalCSSExists)) {
            wp_send_json_success(['exists', $realUrl, $criticalCSSExists]);
        }


        


        $ccss_debug = get_option('ccss_debug');
        if (empty($ccss_debug) || $ccss_debug == 'false') {
            $running = get_transient('wpc_critical_ajax_' . $postID);
            if (!empty($running) && $running == 'true') {
                wp_send_json_success(['already-running', $realUrl]);
            }
        }


        $home = false;
        $home_url = rtrim(home_url(), '/');
        $realUrl_stripped = preg_replace('#^https?://#', '', $realUrl);
        $home_url_stripped = preg_replace('#^https?://#', '', $home_url);

        if ($home_url_stripped == $realUrl_stripped) {
            $home = true;
        }

        
        set_transient('wpc_critical_ajax_' . $postID, 'true', 60);

        $requests = new wps_ic_requests();

        if (!empty($home)) {
            $args = ['url' => (function_exists('wpc_canonical_url') ? wpc_canonical_url($realUrl) : $realUrl) . '?criticalCombine=true&testCompliant=true', 'source' => 'admin-ajax', 'version' => self::$version, 'async' => 'false', 'dbg' => 'true', 'hash' => time() . mt_rand(100, 9999), 'apikey' => get_option(WPS_IC_OPTIONS)['api_key']];
        } else {
            $args = ['url' => (function_exists('wpc_canonical_url') ? wpc_canonical_url($realUrl) : $realUrl) . '?criticalCombine=true&testCompliant=true', 'source' => 'admin-ajax', 'home' => $home_url, 'version' => self::$version, 'async' => 'false', 'dbg' => 'true', 'hash' => time() . mt_rand(100, 9999), 'apikey' => get_option(WPS_IC_OPTIONS)['api_key']];
        }


        $settings = function_exists('wpc_levered_settings') ? wpc_levered_settings(get_option(WPS_IC_SETTINGS)) : get_option(WPS_IC_SETTINGS);
        if (is_array($settings) && (!isset($settings['delay-js-v2']) || $settings['delay-js-v2'] == '1')
            && (!isset($settings['delay-js-v3']) || $settings['delay-js-v3'] != '0')
            && apply_filters('wpc_delay_manifest_capability', true)) {
            $args['capabilities'] = ['delay_manifest' => 1, 'consolidated_callback' => 1];
        }
        if (function_exists('wpc_hero_rendition_capability')) {
            wpc_hero_rendition_capability($args);
        }
        if (function_exists('wpc_hero_lqip_capability')) {
            wpc_hero_lqip_capability($args);
        }
        if (function_exists('wpc_bg_mobile_edge_rung_capability')) {
            wpc_bg_mobile_edge_rung_capability($args);
        }
        if (function_exists('wpc_signed_artifacts_capability')) {
            wpc_signed_artifacts_capability($args);
        }
        if (function_exists('wpc_atf_faces_apply_capability')) {
            wpc_atf_faces_apply_capability($args);
        }
        try {
            $url_key_helper   = new wps_ic_url_key();
            $url_key = $url_key_helper->setup($realUrl);
            if (!empty($url_key)) {
                if (function_exists('wpc_used_css_apply_demand')) {
                    wpc_used_css_apply_demand($args, $url_key);
                }
                if (empty($args['tpl_key']) && function_exists('wpc_dispatch_tpl_key')
                    && apply_filters('wpc_send_tpl_key_always', true)) {
                    $tpl_key = wpc_dispatch_tpl_key($url_key);
                    if ($tpl_key !== '') { $args['tpl_key'] = $tpl_key; }
                }
                if (function_exists('wpc_saved_page_read') && function_exists('wpc_crit_corpus_id')) {
                    $saved_corpus_id = wpc_crit_corpus_id(wpc_saved_page_read($url_key));
                    if ($saved_corpus_id !== '') { $args['corpus_id'] = $saved_corpus_id; }
                }
            }
        } catch (\Throwable $error) {

        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('gen-dispatch', isset($url_key) ? (string) $url_key : '', (string) $realUrl, [
                'path' => 'runCriticalAjax',
                'caps' => isset($args['capabilities']) && is_array($args['capabilities']) ? implode(',', array_keys($args['capabilities'])) : '',
            ]);
        }

        $door = wpc_gen_with_capacity(isset($url_key) ? (string) $url_key : '', static function ($commit) use ($requests, $args, $home) {
            if (!$commit()) {
                return ['sent' => false, 'refused' => 'dispatch-budget-store'];
            }
            return ['sent' => true, 'response' => !empty($home)
                ? $requests->GET(self::$CRITICAL_URL_HOME, $args, ['timeout' => 2, 'blocking' => false])
                : $requests->GET(self::$API_URL, $args, ['timeout' => 3, 'blocking' => false])];
        }, wpc_gen_dispatch_class() === 'automatic');
        if (empty($door['sent'])) {
            wpc_gen_capacity_refused(isset($url_key) ? (string) $url_key : '', 'wpc_send_critical_remote_old', (string) ($door['refused'] ?? ''));
            wp_send_json_success(['refused', (string) ($door['refused'] ?? '')]);
        }

        wp_send_json_success('sent');
    }

    public function wps_fetchInitialTest()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        
        
        
        wps_ic_comms::sendGpsRunState();
    }


    public function wpc_psi_progress()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        wp_send_json_success(wpc_psi_progress_view());
    }

    public function wpc_agency_fetch_gps()
    {
        if (!$this->isAgencyPortal() || !current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $relayed = function_exists('wpc_agency_forward') ? wpc_agency_forward('getGpsResult') : null;
        if (is_array($relayed)) {
            nocache_headers();
            wp_send_json($relayed);
        }
        wp_send_json_error('not-done');
    }


    public function custom_merge(array $array1, array $array2)
    {
        $result = $array1;

        foreach ($array2 as $key => $value) {
            if (is_array($value) && isset($result[$key]) && is_array($result[$key])) {
                
                $result[$key] = $this->custom_merge($result[$key], $value);
            } elseif (!isset($result[$key])) {
                
                $result[$key] = $value;
            }
        }

        return $result;
    }

    


    public function wps_ic_settings_change()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        
        if (!current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
            wp_die();
        }

        global $wps_ic;

        $what = sanitize_text_field($_POST['what']);
        $value = sanitize_text_field($_POST['value']);
        $checked = sanitize_text_field($_POST['checked']);
        $checkbox = sanitize_text_field($_POST['checkbox']);


        $options = new wps_ic_options();
        $settings = $options->get_settings();

        if ($what == 'thumbnails') {
            if (!isset($value) || empty($value)) {
                $settings['thumbnails'] = [];
            } else {
                $settings['thumbnails'] = [];
                $value = rtrim($value, ',');
                $value = explode(',', $value);
                foreach ($value as $i => $thumb_size) {
                    $settings['thumbnails'][$thumb_size] = 1;
                }
            }
        } else {
            if ($what == 'autopilot') {
                if ($checked == 'checked') {
                } else {
                    $settings['otto'] = 'automated';
                }
            }

            if ($checkbox == 'true') {
                if ($checked === 'false') {
                    $settings[$what] = 0;
                } else {
                    $settings[$what] = 1;
                }
            } else {
                $settings[$what] = $value;
            }
        }

        if ($what == 'live_autopilot') {
            if ($value == '1') {
                
                delete_option('wps_ic_bg_stop');
                delete_option('wps_ic_bg_process_stop');
                delete_option('wps_ic_bg_stopping');
                delete_option('wps_ic_bg_process');
                delete_option('wps_ic_bg_process_done');
                delete_option('wps_ic_bg_process_running');
                delete_option('wps_ic_bg_process_stats');
                delete_option('wps_ic_bg_last_run_compress');
                delete_option('wps_ic_bg_last_run_restore');
            }
        } elseif ($what == 'css' || $what == 'js') {
            
            $this->purge_cdn_assets();
        }

        self::$cacheIntegrations->purgeAll();

        update_option(WPS_IC_SETTINGS, $settings);

        wp_send_json_success();
    }

    public function purge_cdn_assets()
    {
        $options = get_option(WPS_IC_OPTIONS);

        $call = self::wpc_requests()->GET(WPS_IC_KEYSURL, ['action' => 'cdn_purge', 'domain' => site_url(), 'apikey' => $options['api_key']]);

        if (!empty($call)) {
            if ($call->success == 'true') {
                return true;
            } else {
                return false;
            }
        } else {
            return false;
        }
    }

    public function wps_ic_ajax_checkbox()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        
        if (!current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
            wp_die();
        }

        $setting_name = sanitize_text_field($_POST['setting_name']);
        $setting_value = sanitize_text_field($_POST['value']);
        $setting_checked = sanitize_text_field($_POST['checked']);

        $settings = get_option(WPS_IC_SETTINGS);

        $value = ($setting_checked == 'false') ? '0' : '1';

        
        preg_match_all('/\[([^\]]+)\]/', $setting_name, $matches);
        $keys = !empty($matches[1]) ? $matches[1] : [$setting_name];

        
        
        
        
        
        
        
        
        
        
        
        
        
        
        if (count($keys) === 2 && $keys[0] === 'permissions') {
            $granted = class_exists('wps_ic_users') && wps_ic_users::setGrant($keys[1], $value);
            if ($granted) {
                new wps_ic_users();
            }
            wp_send_json_success(['granted' => $granted ? 1 : 0]);
        }

        $pillar_key = (count($keys) === 2) ? [$keys[0], $keys[1]] : $keys[0];
        if (function_exists('wpc_lite_apply_pillar_riders')) {
            $settings = wpc_lite_apply_pillar_riders($settings, $pillar_key, $value);
        } elseif (count($keys) === 2) {
            $settings[$keys[0]][$keys[1]] = $value;
        } else {
            $settings[$keys[0]] = $value;
        }

        if ($settings['live-cdn'] == '0') {
            $settings['js'] = '0';
            $settings['css'] = '0';
        }

        
        
        
        
        
        $write = function () use ($settings) {
            update_option(WPS_IC_SETTINGS, $settings);
        };
        function_exists('wpc_settings_submitted_as') ? wpc_settings_submitted_as([implode('.', $keys)], $write) : $write();


        self::purgeBreeze();

        
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }

        
        if (defined('LSCWP_V')) {
            do_action('litespeed_purge_all');
        }

        
        if (defined('WPHB_VERSION')) {
            do_action('wphb_clear_page_cache');
        }

        wp_send_json_success(['new_value' => $value, 'setting_name' => $setting_name, 'value' => $setting_value]);
    }

    


    public static function purgeBreeze()
    {
        $ok = true;
        if (defined('BREEZE_VERSION')) {
            $path = breeze_get_cache_base_path(is_network_admin(), true);
            $ok = !is_dir($path) || wpc_fs_remove_tree($path, true);

            if (function_exists('wp_cache_flush')) {
                if (function_exists('wpc_object_cache_flush')) { wpc_object_cache_flush('breeze'); } else { @wp_cache_flush(); }
            }
        }
        return $ok;
    }

    public function wps_ic_dismiss_notice()
    {
        if (!check_ajax_referer('wpc_admin_notices', 'nonce', false) && !check_ajax_referer('wps_ic_nonce_action', 'nonce', false)) {
            wp_send_json_error('Forbidden.');
        }
        self::wpc_require_bulk_capability();

        $notice_dismiss_info = get_option('wps_ic_notice_info');
        $tag = sanitize_text_field($_POST['id']);

        if (!empty ($tag)) {
            $notice_dismiss_info[$tag] = 0;
            update_option('wps_ic_notice_info', $notice_dismiss_info);
            wp_send_json_success();
        }
        wp_send_json_error();

    }

    public function wps_ic_fix_notice()
    {
        if (!check_ajax_referer('wpc_admin_notices', 'nonce', false) && !check_ajax_referer('wps_ic_nonce_action', 'nonce', false)) {
            wp_send_json_error('Forbidden.');
        }
        self::wpc_require_bulk_capability();

        $plugin = sanitize_text_field($_POST['plugin']);
        $setting = sanitize_text_field($_POST['setting']);

        if (!empty($plugin) && !empty($setting)) {
            $integrations = new wps_ic_integrations();
            $fix = $integrations->fix($plugin, $setting);

            if ($fix) {
                wp_send_json_success();
            }
        }
        wp_send_json_error();

    }

    


    public function wps_ic_get_setting()
    {
        
        if (!isset($_POST['wps_ic_nonce']) || !check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error(['message' => 'Invalid nonce'], 403);
            wp_die();
        }

        if (!current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
            wp_die();
        }

        $option_name   = sanitize_text_field($_POST['name']);
        $option_subset = sanitize_text_field($_POST['subset']);

        if (!in_array($option_name, ['wpc-excludes', 'wpc-inline', 'wpc-url-excludes'])) {
            wp_send_json_error('Forbidden.');
        }

        
        if ($this->isAgencyPortal()) {
            global $api;
            $apikey = sanitize_text_field($_POST['apikey'] ?? '');
            if (!empty($apikey) && !empty($api) && !empty($api::$comms)) {
                $data = $api::$comms->getRemoteExcludes($apikey, $option_name, $option_subset);
                wp_send_json_success($data);
            }
            wp_send_json_error('missing-apikey');
        }

        $option = get_option($option_name);
        if ($option_name === 'wpc-excludes') {
            
            $option = wpc_delay_excludes_fold($option);
            $option_subset = wpc_delay_excludes_key($option_subset);
        }
        $value = $option[$option_subset];
        $default_excludes = $option[$option_subset . '_default_excludes_disabled'];
        $exclude_themes = $option[$option_subset . '_exclude_themes'];
        $exclude_plugins = $option[$option_subset . '_exclude_plugins'];
        $exclude_wp = $option[$option_subset . '_exclude_wp'];
        $exclude_third = $option[$option_subset . '_exclude_third'];
        $min_mobile_width = get_option('wpc-min-mobile-width');

        if (empty($value)) {
            $value = '';
        } else {
            $value = implode("\n", $value);
        }

        wp_send_json_success(['value' => $value, 'default_excludes' => $default_excludes, 'exclude_themes' => $exclude_themes, 'exclude_plugins' => $exclude_plugins, 'exclude_wp' => $exclude_wp, 'exclude_third' => $exclude_third, 'min_mobile_width' => $min_mobile_width]);
    }

    public function wps_ic_save_excludes_settings()
    {

        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $setting_name = sanitize_text_field($_POST['setting_name']);
        $setting_group = sanitize_text_field($_POST['group_name']);

        
        if ($this->isAgencyPortal()) {
            global $api;
            $apikey = sanitize_text_field($_POST['apikey'] ?? '');
            if (!empty($apikey) && !empty($api) && !empty($api::$comms)) {
                $data = [
                    'groupName'        => $setting_group,
                    'settingName'      => $setting_name,
                    'value'            => $_POST['excludes'] ?? '',
                    'default_enabled'  => sanitize_text_field($_POST['default_enabled']  ?? '0'),
                    'exclude_themes'   => sanitize_text_field($_POST['exclude_themes']   ?? '0'),
                    'exclude_plugins'  => sanitize_text_field($_POST['exclude_plugins']  ?? '0'),
                    'exclude_wp'       => sanitize_text_field($_POST['exclude_wp']       ?? '0'),
                    'exclude_third'    => sanitize_text_field($_POST['exclude_third']    ?? '0'),
                    'min_mobile_width' => sanitize_text_field($_POST['min_mobile_width'] ?? 'false'),
                ];
                $api::$comms->sendSiteExcludes($apikey, $data);
            }
            wp_send_json_success();
        }

        if ($setting_group == 'wpc-url-excludes') {
            
            $excludes = $_POST['excludes'];
            $excludes = rtrim($excludes, "\n");
            $excludes = explode("\n", $excludes);


            $wpc_excludes = get_option($setting_group);
            $wpc_excludes[$setting_name] = $excludes;

            $updated = update_option($setting_group, $wpc_excludes);
        } elseif ($setting_group == 'wpc-excludes' || $setting_group == 'wpc-inline') {
            $excludes = self::wpc_split_exclude_patterns($_POST['excludes']);

            $default_enabled = sanitize_text_field($_POST['default_enabled']);
            $exclude_themes = sanitize_text_field($_POST['exclude_themes']);
            $exclude_plugins = sanitize_text_field($_POST['exclude_plugins']);
            $exclude_wp = sanitize_text_field($_POST['exclude_wp']);
            $exclude_third = sanitize_text_field($_POST['exclude_third']);
            $min_mobile_width = sanitize_text_field($_POST['min_mobile_width']);


            $wpc_excludes = get_option($setting_group);
            if ($setting_group === 'wpc-excludes') {
                
                
                
                
                $wpc_excludes = wpc_delay_excludes_fold($wpc_excludes);
                $setting_name = wpc_delay_excludes_key($setting_name);
            }
            $wpc_excludes[$setting_name] = $excludes;
            $wpc_excludes[$setting_name . '_default_excludes_disabled'] = $default_enabled;
            $wpc_excludes[$setting_name . '_exclude_themes'] = $exclude_themes;
            $wpc_excludes[$setting_name . '_exclude_plugins'] = $exclude_plugins;
            $wpc_excludes[$setting_name . '_exclude_wp'] = $exclude_wp;
            $wpc_excludes[$setting_name . '_exclude_third'] = $exclude_third;

            
            if (isset($_POST['lastLoadScript'])) {
                $wpc_excludes['lastLoadScript'] = self::wpc_split_exclude_patterns(sanitize_textarea_field($_POST['lastLoadScript']));
            }

            if (isset($_POST['deferScript'])) {
                $wpc_excludes['deferScript'] = self::wpc_split_exclude_patterns(sanitize_textarea_field($_POST['deferScript']));
            }

            if ($min_mobile_width !== 'false') {
                $updated1 = update_option('wpc-min-mobile-width', $min_mobile_width);
            }

            $updated2 = update_option($setting_group, $wpc_excludes);

            $updated = $updated1 || $updated2;
        } else {
            wp_send_json_error('Forbidden.');
        }


        if ($updated) {
            $cache = new wps_ic_cache_integrations();
            $cache::purgeAll();

            if ($setting_name == 'combine_js' || $setting_name == 'delay_js') {
                $cache::purgeCombinedFiles();
            }

            if ($setting_name == 'critical_css') {
                $cache::invalidateCritical('all', 'excludes-save', 'stale');
            }


        }


        wp_send_json_success($wpc_excludes);

    }

    


    public function wps_ic_critical_run()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $criticalCSS = new wps_criticalCss();
        $wpc_page_id = $_POST['pageID'];
        
        wpc_gen_as_human('critical-run', function () use ($criticalCSS, $wpc_page_id) {
            $criticalCSS->sendCriticalUrl('', $wpc_page_id);
        });
        wp_send_json_success();
    }

    public function wps_ic_pull_stats()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $options = get_option(WPS_IC_OPTIONS);

        self::wpc_requests()->GET(WPS_IC_KEYSURL, ['apikey' => $options['api_key'], 'action' => 'pullStats']);
        wp_send_json_success();
    }

    


    public function wps_ic_critical_get_assets()
    {
        
        if (!isset($_POST['wps_ic_nonce']) || !check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error(['message' => 'Invalid nonce'], 403);
            wp_die();
        }

        
        if (!current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
            wp_die();
        }

        $criticalCSS = new wps_criticalCss();
        $count = $criticalCSS->sendCriticalUrlGetAssets('', $_POST['pageID']);
        wp_send_json_success($count);
    }

    


    public function wps_ic_ajax_v2_checkbox()
    {
        
        if (!isset($_POST['wps_ic_nonce']) || !check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error(['message' => 'Invalid nonce'], 403);
            wp_die();
        }

        
        if (!current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
            wp_die();
        }

        $options = get_option(WPS_IC_SETTINGS);
        $wpc_livecdn_before = isset($options['live-cdn']) ? (string) $options['live-cdn'] : '';

        $optionName = sanitize_text_field($_POST['optionName']);
        $optionValue = sanitize_text_field($_POST['optionValue']);

        $optionName = explode(',', $optionName);

        if (is_array($optionName) && count($optionName) > 1 && $optionName[0] === 'permissions') {
            $granted = class_exists('wps_ic_users') && wps_ic_users::setGrant($optionName[1], $optionValue);
            if ($granted) {
                new wps_ic_users();
            }
            wp_send_json_success(['granted' => $granted ? 1 : 0]);
        }

        
        if (is_array($optionName) && count($optionName) > 1 && $optionName[0] === 'cf') {
            $cf = get_option(WPS_IC_CF);
            if (!empty($cf)) {
                if (!isset($cf['settings'])) {
                    $cf['settings'] = ['assets' => '1', 'edge-cache' => 'all', 'cdn' => '1'];
                }
                $cfValue = $optionName[1] === 'edge-cache' ? wps_ic_cf_rules::edge_mode_saved($optionValue, $cf['settings']['edge-cache'] ?? 'home') : $optionValue;
                $newValue = $cf['settings'][$optionName[1]] = $cfValue;
                update_option(WPS_IC_CF, $cf);
            } else {
                $newValue = $optionValue;
            }
        } elseif (is_array($optionName) && count($optionName) > 1 && function_exists('wpc_lite_is_pillar') && wpc_lite_is_pillar([$optionName[0], $optionName[1]])) {
            $options = wpc_lite_apply_pillar_riders($options, [$optionName[0], $optionName[1]], $optionValue);
            $newValue = $options[$optionName[0]][$optionName[1]];
            $write = function () use ($options) {
                update_option(WPS_IC_SETTINGS, $options);
            };
            function_exists('wpc_settings_submitted_as') ? wpc_settings_submitted_as([$optionName[0] . '.' . $optionName[1]], $write) : $write();
        } elseif (is_array($optionName) && count($optionName) > 1) {
            $newValue = $options[$optionName[0]][$optionName[1]] = $optionValue;

            if ($optionName[0] === 'serve' && $optionName[1] === 'jpg' && class_exists('WPC_Negotiated_Delivery')) {
                $options = WPC_Negotiated_Delivery::mirror_images_master($options);
            }

            if ($optionName[0] === 'serve') {
                $cdnOn = WPC_Negotiated_Delivery::image_lane_on($options);
                if (!$cdnOn && !empty($options['css']) && $options['css'] == '1') $cdnOn = true;
                if (!$cdnOn && !empty($options['js']) && $options['js'] == '1') $cdnOn = true;
                if (!$cdnOn && !empty($options['fonts']) && $options['fonts'] == '1') $cdnOn = true;
                $options['live-cdn'] = $cdnOn ? '1' : '0';
            }

            update_option(WPS_IC_SETTINGS, $options);
        } else {
            $optionName = $optionName[0];
            if (function_exists('wpc_lite_is_pillar') && wpc_lite_is_pillar($optionName)) {
                $options = wpc_lite_apply_pillar_riders($options, $optionName, $optionValue);
                $newValue = $options[$optionName];
            } else {
                $newValue = $options[$optionName] = $optionValue;
            }

            
            if ($optionName === 'replace-fonts' && $newValue === 'local') {
                $fontsMap = get_option(WPS_IC_FONTS_MAP);
                if (empty($fontsMap)) {
                    $fonts = new wps_ic_fonts();
                    $fonts->scanAndLocalize(home_url());
                }
            }

            
            if (in_array($optionName, ['css', 'js', 'fonts'])) {
                $cdnOn = WPC_Negotiated_Delivery::image_lane_on($options);
                if (!$cdnOn && !empty($options['css']) && $options['css'] == '1') $cdnOn = true;
                if (!$cdnOn && !empty($options['js']) && $options['js'] == '1') $cdnOn = true;
                if (!$cdnOn && !empty($options['fonts']) && $options['fonts'] == '1') $cdnOn = true;
                $options['live-cdn'] = $cdnOn ? '1' : '0';
            }

            update_option(WPS_IC_SETTINGS, $options);
        }


        $wpc_livecdn_after = isset($options['live-cdn']) ? (string) $options['live-cdn'] : $wpc_livecdn_before;
        if ($wpc_livecdn_before !== $wpc_livecdn_after) {
            self::wpc_fleet_frontend_purge('per-key save');
        }

        wp_send_json_success(['newValue' => $newValue, 'optionName' => $optionName]);
    }

    



    public function wps_ic_ajax_v2_checkbox_batch()
    {
        if (!isset($_POST['wps_ic_nonce']) || !check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error(['message' => 'Invalid nonce'], 403);
            wp_die();
        }

        if (!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
            wp_die();
        }

        if (!$this->isAgencyPortal() && !empty($_POST['save_check'])) {
            wpc_settings_save_rearm(true);
            wpc_settings_save_reply();
        }
        $changes = json_decode(stripslashes($_POST['changes']), true);
        if (empty($changes) || !is_array($changes)) {
            wp_send_json_error(['message' => 'No changes provided']);
            wp_die();
        }

        $agency = $this->isAgencyPortal();
        if (!$agency && !wpc_settings_save_begin()) {
            wp_send_json_error();
        }
        $options = $agency ? [] : (array) get_option(WPS_IC_SETTINGS);
        $cfChanges = [];
        $changedKeys = [];
        $serveChanged = false;
        $assetChanged = false;
        $imagesChanged = false;
        $nextgenChanged = false;
        $overrideChanged = false;

        $grantsChanged = false;
        foreach ($changes as $change) {
            $optionName = explode(',', sanitize_text_field($change['name']));
            $optionValue = sanitize_text_field($change['value']);

            if (count($optionName) > 1 && $optionName[0] === 'permissions') {
                if (!$this->isAgencyPortal() && class_exists('wps_ic_users') && wps_ic_users::setGrant($optionName[1], $optionValue)) {
                    $grantsChanged = true;
                }
                continue;
            }
            $changedKeys[] = implode(',', $optionName);

            if (count($optionName) > 1 && $optionName[0] === 'cf') {
                $cfChanges[$optionName[1]] = $optionValue;
            } elseif (count($optionName) > 1 && function_exists('wpc_lite_is_pillar')
                      && wpc_lite_is_pillar([$optionName[0], $optionName[1]])) {
                
                
                
                
                $options = wpc_lite_apply_pillar_riders($options, [$optionName[0], $optionName[1]], $optionValue);
            } elseif (count($optionName) > 1) {
                $options[$optionName[0]][$optionName[1]] = $optionValue;
                if ($optionName[0] === 'serve') {
                    $serveChanged = true;
                    if (isset($optionName[1]) && $optionName[1] === 'jpg') $imagesChanged = true;
                }
            } elseif (function_exists('wpc_lite_is_pillar') && wpc_lite_is_pillar($optionName[0])) {
                $options = wpc_lite_apply_pillar_riders($options, $optionName[0], $optionValue);
                if ($optionName[0] === 'cdnAll') {
                    
                    
                    $serveChanged = true;
                    $assetChanged = true;
                }
                if ($optionName[0] === 'imagesPreset') {
                    $nextgenChanged = true; 
                }
            } else {
                $name = $optionName[0];
                $options[$name] = $optionValue;
                if (in_array($name, ['css', 'js', 'fonts'])) $assetChanged = true;
                if ($name === 'wpc_nextgen') $nextgenChanged = true; 
                if (class_exists('WPC_Delivery_Resolver') && $name === WPC_Delivery_Resolver::OVERRIDE_OPTION) $overrideChanged = true; 
            }
        }


        if ($imagesChanged && isset($options['serve']) && is_array($options['serve']) && class_exists('WPC_Negotiated_Delivery')) {
            $options = WPC_Negotiated_Delivery::mirror_images_master($options);
        }


        if ($nextgenChanged && class_exists('WPC_Delivery_Resolver')) {
            $m = strtolower((string) ($options['wpc_nextgen'] ?? ''));
            if (!in_array($m, ['auto', 'webp', 'off'], true)) $m = 'auto';
            $options['wpc_nextgen'] = $m;


            if ($m !== 'off' && function_exists('set_transient')) {
                set_transient('wpc_ngd_just_enabled', 1, defined('MINUTE_IN_SECONDS') ? 5 * MINUTE_IN_SECONDS : 300);
            }
            $ceiling = ($m === 'auto') ? 'avif' : $m;
            if (method_exists('WPC_Delivery_Resolver', 'settings_for_ceiling')) {
                foreach (WPC_Delivery_Resolver::settings_for_ceiling($ceiling) as $k => $v) {
                    $options[$k] = $v;
                }
            }
        }


        if ($overrideChanged && class_exists('WPC_Delivery_Resolver')) {
            $ov = strtolower((string) ($options[WPC_Delivery_Resolver::OVERRIDE_OPTION] ?? 'auto'));
            if (!in_array($ov, ['auto', 'picture', 'htaccess', 'cdn', 'edge'], true)) $ov = 'auto';
            $options[WPC_Delivery_Resolver::OVERRIDE_OPTION]    = $ov;
            $options[WPC_Delivery_Resolver::EDGE_ORIGIN_OPTION] = ($ov === 'edge') ? '1' : '0';
        }

        
        if ($serveChanged || $assetChanged) {
            $cdnOn = WPC_Negotiated_Delivery::image_lane_on($options);
            if (!$cdnOn && !empty($options['css']) && $options['css'] == '1') $cdnOn = true;
            if (!$cdnOn && !empty($options['js']) && $options['js'] == '1') $cdnOn = true;
            if (!$cdnOn && !empty($options['fonts']) && $options['fonts'] == '1') $cdnOn = true;
            $options['live-cdn'] = $cdnOn ? '1' : '0';
        }


        if (apply_filters('wpc_fonts_cdn_serve', (bool) get_site_option('wpc_fonts_cdn_serve', true))) {
            if (!isset($options['serve']) || !is_array($options['serve'])) {
                $options['serve'] = isset($options['serve']) ? (array) $options['serve'] : [];
            }
            $options['serve']['fonts'] = (!empty($options['fonts']) && $options['fonts'] == '1') ? '1' : '0';
        }

        
        if (isset($options['qualityLevel'])) {
            $qualityMap = ['1' => 'lossless', '2' => 'intelligent', '3' => 'ultra'];
            $options['optimization'] = $qualityMap[$options['qualityLevel']] ?? 'intelligent';
        }

        
        if ($this->isAgencyPortal()) {
            global $api;
            $apikey = sanitize_text_field($_POST['apikey'] ?? '');
            if (empty($apikey) || empty($api) || empty($api::$comms) || !is_callable([$api::$comms, 'sendSiteSettings'])) {
                wp_send_json_error();
            }
            wpc_settings_save_relay_reply($api::$comms->sendSiteSettings($apikey, [
                'apikey' => $apikey, 'options' => $options, 'cf_settings' => $cfChanges, 'save_check' => !empty($_POST['save_check']),
            ]), ['saved' => count($changes)]);
        }

        try {
            $before = (array) get_option(WPS_IC_SETTINGS, []);
            if ($grantsChanged) {
                new wps_ic_users();
            }
            if ($changedKeys) {
                $cfChanged = $cfChanges && wpc_settings_save_cf_changes($cfChanges);
                $write = function () use ($options) {
                    update_option(WPS_IC_SETTINGS, $options);
                };
                function_exists('wpc_settings_submitted_as') ? wpc_settings_submitted_as($changedKeys, $write) : $write();
                wpc_delivery_config_version_flip();
                wpc_settings_save_effects($before, $changedKeys, false, $cfChanged);
            }
        } finally {
            wpc_settings_save_end();
        }
        if (!$changedKeys && empty($GLOBALS['wpc_settings_save_failed'])) {
            wp_send_json_success(['saved' => count($changes)]);
        }
        wpc_settings_save_reply(['saved' => count($changes)]);
    }

    public function wps_ic_purge_after_save()
    {
        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) || !check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error('Forbidden.');
        }

        if ($this->isAgencyPortal()) {
            global $api;
            $apikey = sanitize_text_field($_POST['apikey'] ?? '');
            $changedKeys = array_map('sanitize_text_field', (array) ($_POST['changed_keys'] ?? []));
            if (empty($apikey) || empty($api) || empty($api::$comms) || !is_callable([$api::$comms, 'purgeRemoteCaches'])) {
                wp_send_json_error();
            }
            wpc_settings_save_relay_reply($api::$comms->purgeRemoteCaches($apikey, $changedKeys));
        }

        wpc_settings_save_legacy_reply(array_map('sanitize_text_field', (array) ($_POST['changed_keys'] ?? [])));
    }

    



    public function wps_ic_generate_critical_css()
    {
        
        if (!self::wpc_verify_toolbar_nonce($_POST['wps_ic_nonce'] ?? '')) {
            wp_send_json_error(['message' => 'Invalid nonce'], 403);
            wp_die();
        }

        
        if (!current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
            wp_die();
        }

        $options = get_option(WPS_IC_OPTIONS);

        if (empty($options['api_key'])) {
            wp_send_json_error('API Key empty!');
        }

        
        
        
        
        
        $GLOBALS['wpc_critical_generate_forced'] = 1;
        $criticalCSS = new wps_criticalCss($_SERVER['HTTP_REFERER']);
        $generation = $criticalCSS->generateCriticalAjax();
        unset($GLOBALS['wpc_critical_generate_forced']);

        
        if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'cfPurgeAllHtml')) {
            try { wps_ic_cache::cfPurgeAllHtml(true, true); } catch (\Throwable $e) {}
        }

        
        
        
        
        wp_send_json_success($this->wpc_human_generation_outcome($generation, (string) $criticalCSS->urlKey));
    }

    


















    private function wpc_human_generation_outcome($generation, $urlKey = '')
    {
        $generation = is_array($generation) ? $generation : [];
        $answer = isset($generation['answer']) && is_array($generation['answer']) ? $generation['answer'] : [];
        $outcome = ['status' => 'not-sent', 'type' => '', 'retry_after' => 0, 'retry_at' => 0,
            'uuid' => '', 'served' => '', 'landed' => false, 'message' => ''];

        if (empty($generation['sent'])) {
            $outcome['type'] = isset($generation['refused']) && $generation['refused'] !== '' ? (string) $generation['refused'] : 'no-dispatch';
            if ($outcome['type'] === 'single-flight') {
                $outcome['message'] = 'Nothing sent: a generation for this page was started a few seconds ago.';
            } elseif ($outcome['type'] === 'no-page') {
                $outcome['message'] = 'Nothing sent yet: this page has no saved copy. The next logged-out visit saves one and asks for critical CSS then.';
            } else {
                $outcome['message'] = 'Nothing sent to the service (' . $outcome['type'] . ').';
            }
            return $outcome;
        }

        $code = (int) ($answer['code'] ?? 0);
        $outcome['type'] = (string) ($answer['error_type'] ?? '');
        $outcome['served'] = (string) ($answer['served'] ?? '');
        $outcome['uuid'] = (string) ($generation['uuid'] ?? '');
        if ($outcome['type'] === 'demand_deferred') {
            $outcome['status'] = 'waiting';
            $outcome['message'] = 'Waiting for visitors: generated automatically, nothing to do';
            return $outcome;
        }
        
        if (empty($answer['refused']) || $outcome['type'] === 'fleet_queued') {
            $outcome['status'] = 'accepted';
            $outcome['landed'] = !empty($generation['landed']) && !empty($answer['accepted']);
            $outcome['message'] = $outcome['landed'] ? 'Generated and applied.' : 'Accepted by the service; applies when it lands.';
            return $outcome;
        }

        $outcome['status'] = 'refused';
        if ($outcome['type'] === '') {
            $outcome['type'] = $code === 0 ? 'transport' : 'http_' . $code;
        }
        $outcome['retry_after'] = (int) ($answer['retry_after'] ?? 0);
        $outcome['retry_at'] = (int) ($answer['retry_at'] ?? 0);
        if ($outcome['retry_at'] > 0 && function_exists('wpc_gen_service_hold_until') && wpc_gen_service_hold_until($urlKey) >= $outcome['retry_at']) {
            $outcome['retry_at'] = 0;
        }
        $outcome['message'] = 'Refused by the service (' . $outcome['type'] . ', retry_after ' . $outcome['retry_after'] . ' s); '
            . ($outcome['retry_at'] > 0 ? 'this site retries in ' . max(0, $outcome['retry_at'] - time()) . ' s.' : 'no retry is scheduled.');
        return $outcome;
    }

    



    













    
    
    
    private function wpc_resolve_page_target($raw)
    {
        if (!class_exists('wps_ic_url_key') && defined('WPS_IC_DIR')) {
            @(include_once WPS_IC_DIR . 'traits/url_key.php');
        }
        $clean_url = class_exists('wps_ic_url_key') ? wps_ic_url_key::sanitizeSameHostUrl((string) $raw) : '';
        if ($clean_url === '' || !wps_ic_url_key::isPageUrl($clean_url)) {
            wp_send_json_error(['message' => 'That URL is not a page on this site.'], 400);
        }
        $url_key = ltrim((string) (new wps_ic_url_key())->setup($clean_url), '/');
        if ($url_key === '') {
            wp_send_json_error(['message' => 'Could not resolve this page.'], 400);
        }
        return [$clean_url, $url_key];
    }

    private function wpc_crit_hold_begin()
    {
        $prior = get_option('wpc_crit_soft_purge_at', null);
        update_option('wpc_crit_soft_purge_at', time(), false);
        return ['had' => $prior !== null, 'at' => $prior];
    }

    private function wpc_crit_hold_release($prior)
    {
        if (!empty($prior['had'])) {
            update_option('wpc_crit_soft_purge_at', $prior['at'], false);
        } else {
            delete_option('wpc_crit_soft_purge_at');
        }
    }

    private function wpc_crit_hold_release_unless_accepted($prior)
    {
        $homeKey = class_exists('wps_ic_url_key') ? ltrim((string) (new wps_ic_url_key())->setup(home_url('/')), '/') : '';
        return function ($generation) use ($prior, $homeKey) {
            $outcome = $this->wpc_human_generation_outcome($generation, $homeKey);
            if ($outcome['status'] !== 'accepted') {
                $this->wpc_crit_hold_release($prior);
            }
        };
    }

    
    
    
    
    
    private function wpc_rebuild_page($raw)
    {
        list($clean_url, $url_key) = $this->wpc_resolve_page_target($raw);
        if (!function_exists('wpc_crit_generation_off') || wpc_crit_generation_off((string) $url_key, (string) $clean_url)) {
            wp_send_json_error(['message' => 'Critical CSS is not enabled.'], 400);
        }
        $crit_dir = defined('WPS_IC_CRITICAL') ? rtrim(WPS_IC_CRITICAL, '/') . '/' . $url_key . '/' : '';
        $dispatched_at = $crit_dir !== '' ? (int) @filemtime($crit_dir . 'dispatch_ts.txt') : 0;
        $landed_at = $crit_dir !== '' ? (int) @filemtime($crit_dir . 'land_ts.txt') : 0;
        if ($dispatched_at > 0 && $dispatched_at > $landed_at && (time() - $dispatched_at) < 180 && empty($_POST['anyway'])) {
            wp_send_json_success(['situation' => 'already-regenerating', 'scope' => 'page',
                'message' => 'A fresh version of this page is already being generated — it applies automatically when it lands.']);
        }
        if (empty($_POST['anyway']) && function_exists('wpc_land_cooldown_active') && wpc_land_cooldown_active($url_key)) {
            wp_send_json_success(['situation' => 'cooldown', 'scope' => 'page',
                'message' => 'This page was rebuilt moments ago. Give the new version a minute to settle — if it still looks wrong after that, rebuild again.']);
        }
        $actions = [];
        $hold_prior = null;
        if ($crit_dir !== '' && function_exists('wpc_crit_invalidate')
            && (@is_file($crit_dir . 'critical_desktop.css') || @is_file($crit_dir . 'critical_mobile.css'))) {
            if (class_exists('wps_ic_url_key') && function_exists('home_url')
                && ltrim((string) (new wps_ic_url_key())->setup(home_url('/')), '/') === $url_key) {
                $hold_prior = $this->wpc_crit_hold_begin();
            }
            $page_marked = (int) wpc_crit_invalidate($url_key, 'rebuild-page', 'stale');
            if ($hold_prior !== null && $page_marked < 1) {
                $this->wpc_crit_hold_release($hold_prior);
                $hold_prior = null;
            }
            $actions[] = 'stale-marked:page';
            
            
            
            if (function_exists('wpc_crit_bypass_page_start') && wpc_crit_bypass_page_start($url_key)) {
                $actions[] = 'bypass:page';
            }
            if (class_exists('wps_ic_cache_integrations') && method_exists('wps_ic_cache_integrations', 'purgeAll')) {
                try {
                    wps_ic_cache_integrations::purgeAll($url_key, false, false, false, true);
                    $actions[] = 'purged:page-html';
                } catch (\Throwable $e) {
                }
            }
        }
        $GLOBALS['wpc_critical_generate_forced'] = 1;
        if (!class_exists('wps_criticalCss')) {
            @(include_once WPS_IC_DIR . 'addons/criticalCss/criticalCss-v2.php');
        }
        
        
        $generationOutcome = null;
        if (class_exists('wps_criticalCss')) {
            try {
                $critical_css = new wps_criticalCss($clean_url);
                $generationOutcome = $this->wpc_human_generation_outcome($critical_css->generateCriticalAjax(true), $url_key);
                $actions[] = $generationOutcome['status'] === 'accepted' ? 'regen-dispatched(sync)' : 'regen-' . $generationOutcome['status'] . '(' . $generationOutcome['type'] . ')';
            } catch (\Throwable $e) {
                $actions[] = 'regen-failed';
            }
        }
        unset($GLOBALS['wpc_critical_generate_forced']);
        if ($hold_prior !== null && (!is_array($generationOutcome) || $generationOutcome['status'] !== 'accepted')) {
            $this->wpc_crit_hold_release($hold_prior);
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('rebuild-page', $url_key, $clean_url, ['did' => implode(' ', $actions)]);
        }
        wp_send_json_success(['situation' => 'rebuilding-page', 'scope' => 'page', 'did' => $actions,
            'generation' => $generationOutcome,
            'message' => 'Rebuilding this page. It shows plain theme styling right away and switches to the fresh optimized version automatically (usually under a minute).']);
    }

    public function wps_ic_rebuild_optimizations()
    {
        if (!isset($_POST['wps_ic_nonce']) || !check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error(['message' => 'Invalid nonce'], 403);
        }
        if (!current_user_can('manage_wpc_purge') && !current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
        }

        if (!empty($_POST['page_url'])) {
            return $this->wpc_rebuild_page((string) wp_unslash($_POST['page_url']));
        }

        
        
        $crit_census = wpc_crit_dispatch_census();
        $crit_page_count = $crit_census['pages'];
        $pending_count = $crit_census['pending'];
        $has_cached_html = false;
        if (defined('WPS_IC_CACHE') && @is_dir(WPS_IC_CACHE)) {
            $cache_entries = @scandir(WPS_IC_CACHE);
            $has_cached_html = is_array($cache_entries) && count($cache_entries) > 2;
        }
        $under_pressure = (function_exists('wpc_under_pressure') && wpc_under_pressure())
            || (function_exists('wpc_safe_mode') && wpc_safe_mode());

        
        
        if ($pending_count > 0 && empty($_POST['anyway'])) {
            wp_send_json_success([
                'situation' => 'already-regenerating',
                'pending'   => $pending_count,
                'did'       => [],
                'message'   => 'A fresh generation is already in flight (' . (int) $pending_count
                    . ' pending). Pages keep serving while it lands — nothing else to do.',
            ]);
        }

        $actions = [];
        $homeGenerationOutcome = null;
        $all_hold_prior = null;

        if ($crit_page_count > 0) {
            if (function_exists('wpc_crit_invalidate')) {
                $all_hold_prior = $this->wpc_crit_hold_begin();
                $all_marked = (int) wpc_crit_invalidate('all', 'rebuild-all', 'stale');
                if ($all_marked < 1) {
                    $this->wpc_crit_hold_release($all_hold_prior);
                    $all_hold_prior = null;
                }
                $actions[] = 'stale-marked:' . $all_marked;
            }
            
            
            if (function_exists('wpc_delay_manifest_reset')) {
                $delay_reset = wpc_delay_manifest_reset('rebuild');
                $actions[] = 'delay-reset:' . (int) $delay_reset['files'] . 'f/' . (int) $delay_reset['options'] . 'o';
            }
            
            
            if (function_exists('wpc_crit_bypass_start')) {
                wpc_crit_bypass_start();
                $actions[] = 'bypass-window';
            }
            if (!$has_cached_html) {
                $actions[] = 'html-purge-skipped(nothing-cached)';
            } elseif ($under_pressure) {
                $actions[] = 'html-purge-deferred(under-pressure)';
            } elseif (function_exists('wpc_r2_purge_html_layers')) {
                wpc_r2_purge_html_layers();
                $actions[] = 'purged(html+varnish+edge-html)';
            }
        } else {
            
            
            $actions[] = 'no-artifacts(purge-skipped)';
        }

        
        
        
        $GLOBALS['wpc_critical_generate_forced'] = 1;
        if (!class_exists('wps_criticalCss')) {
            @(include_once WPS_IC_DIR . 'addons/criticalCss/criticalCss-v2.php');
        }
        if (class_exists('wps_criticalCss')) {
            try {
                
                
                
                $critical_css = new wps_criticalCss(home_url('/'));
                
                
                $homeGenerationOutcome = $this->wpc_human_generation_outcome($critical_css->generateCriticalAjax(true), (string) $critical_css->urlKey);
                $actions[] = $homeGenerationOutcome['status'] === 'accepted' ? 'regen-dispatched(sync)' : 'regen-' . $homeGenerationOutcome['status'] . '(' . $homeGenerationOutcome['type'] . ')';
            } catch (\Throwable $e) {
                $actions[] = 'regen-failed';
            }
        }
        unset($GLOBALS['wpc_critical_generate_forced']);
        if ($all_hold_prior !== null && (!is_array($homeGenerationOutcome) || $homeGenerationOutcome['status'] !== 'accepted')) {
            $this->wpc_crit_hold_release($all_hold_prior);
        }

        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('rebuild-optimizations', '', '', [
                'arts' => $crit_page_count, 'html' => $has_cached_html ? 1 : 0,
                'shed' => $under_pressure ? 1 : 0, 'did' => implode(' ', $actions),
            ]);
        }

        wp_send_json_success([
            'situation' => $crit_page_count > 0 ? ($under_pressure ? 'rebuilt-deferred' : 'rebuilt') : 'first-run',
            'artifacts' => $crit_page_count,
            'did'       => $actions,
            'generation' => $homeGenerationOutcome,
            'message'   => $crit_page_count > 0
                ? ($under_pressure
                    ? 'Fresh generation dispatched. The cache drop was deferred because the server is under load — it lands with the new version.'
                    : 'Rebuilding. Pages render with full theme CSS (correct, slightly slower) until the fresh version lands, then speed up automatically. Images and the CDN were not touched.')
                : 'No existing optimizations to replace — a first generation has been dispatched. Nothing was purged.',
        ]);
    }

    private static function wpc_verify_toolbar_nonce($nonce)
    {
        return is_string($nonce) && (wp_verify_nonce($nonce, 'wps_ic_nonce_action') || wp_verify_nonce($nonce, 'wpc_toolbar'));
    }

    public function wps_ic_preload_page()
    {
        
        
        
        
        
        if (!self::wpc_verify_toolbar_nonce($_POST['wps_ic_nonce'] ?? '')
            || (!current_user_can('manage_wpc_settings') && !current_user_can('manage_wpc_purge'))) {
            wp_send_json_error('Forbidden.');
        }

        
        $referer  = isset($_SERVER['HTTP_REFERER']) ? esc_url_raw((string) $_SERVER['HTTP_REFERER']) : '';
        $site_host = wp_parse_url(home_url(), PHP_URL_HOST);
        $referer_host   = $referer !== '' ? wp_parse_url($referer, PHP_URL_HOST) : '';
        if ($referer === '' || !$referer_host || strcasecmp((string) $referer_host, (string) $site_host) !== 0) {
            wp_send_json_error('Preload needs a same-site page reference.');
        }

        $options = get_option(WPS_IC_OPTIONS);

        if (empty($options['api_key'])) {
            wp_send_json_error('API Key empty!');
        }

        $url = WPS_IC_PRELOADER_API_URL;

        self::wpc_requests()->POST($url, ['single_url' => $referer, 'apikey' => $options['api_key']]);

        
        
        wp_send_json_success();
    }

    



    public function wps_ic_purge_html()
    {
        if ((!current_user_can('manage_wpc_settings') && !current_user_can('manage_wpc_purge')) || !self::wpc_verify_toolbar_nonce($_POST['wps_ic_nonce'] ?? '')) {
            wp_send_json_error('Forbidden.');
        }

        $options = get_option(WPS_IC_OPTIONS);

        if (empty($options['api_key'])) {
            wp_send_json_error('API Key empty!');
        }

        
        
        
        
        if (!empty($_POST['page_url'])) {
            list($wpc_page_url, $wpc_page_key) = $this->wpc_resolve_page_target((string) wp_unslash($_POST['page_url']));
            $wpc_page_throttle_key = 'wpc_pgref_' . md5($wpc_page_key);
            if (get_transient($wpc_page_throttle_key) && empty($_POST['anyway'])) {
                wp_send_json_success(['scope' => 'page', 'situation' => 'just-refreshed',
                    'message' => 'This page was refreshed less than a minute ago — the newest copy is already being prepared.']);
            }
            set_transient($wpc_page_throttle_key, 1, MINUTE_IN_SECONDS);
            $wpc_page_layers = [];
            if (class_exists('wps_ic_cache_integrations')) {
                $wpc_page_layers = wps_ic_cache_integrations::purgeUrlHtml($wpc_page_key, $wpc_page_url, ['context' => 'adminbar-page']);
            }
            if (function_exists('wpc_pl_sched')) {
                wpc_pl_sched(time() + 5, 'wpc_url_warm', [$wpc_page_url, 1]);
            } elseif (function_exists('wp_schedule_single_event')) {
                wp_schedule_single_event(time() + 5, 'wpc_url_warm', [$wpc_page_url, 1]);
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('purge-page', $wpc_page_key, $wpc_page_url, ['layers' => array_keys(array_filter((array) $wpc_page_layers))]);
            }
            wp_send_json_success(['scope' => 'page', 'situation' => 'refreshed',
                'layers' => array_keys(array_filter((array) $wpc_page_layers)),
                'message' => 'This page\'s cache was refreshed — a fresh copy is being prepared right now.']);
        }

        
        
        
        
        try {
        delete_transient('wps_ic_css_cache');
        delete_option('wps_ic_modified_css_cache');
        delete_option('wps_ic_css_combined_cache');


        $wpc_warm_list = [];
        if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'wpcHtmlUrlList')) {
            
            
            
            $wpc_warm_max = max(1, (int) apply_filters('wpc_warm_batch_max', defined('WPC_WARM_BATCH_MAX') ? (int) WPC_WARM_BATCH_MAX : 6));
            $wpc_warm_list = array_slice((array) wps_ic_cache::wpcHtmlUrlList(max(12, $wpc_warm_max)), 0, $wpc_warm_max);
        }
        $cache = new wps_ic_cache_integrations();
        
        
        
        $cache::purgeAll(false, true, false, false, true, true, 'hard');

        
        $cache::purgeCombinedFiles();


        $wpc_purged = [];
        if (class_exists('WpeCommon')) {
            if (method_exists('WpeCommon', 'purge_memcached'))     { WpeCommon::purge_memcached();     $wpc_purged[] = 'wpe-memcached'; }
            if (method_exists('WpeCommon', 'purge_varnish_cache')) { WpeCommon::purge_varnish_cache(); $wpc_purged[] = 'wpe-varnish'; }
            if (method_exists('WpeCommon', 'clear_cdn_cache'))     { WpeCommon::clear_cdn_cache();     $wpc_purged[] = 'wpe-cdn'; }
        }
        $cfSettings = function_exists('get_option') ? get_option(WPS_IC_CF) : false;
        if (!empty($cfSettings['token']) && !empty($cfSettings['zone'])) {


            if (time() - (int) get_option('wpc_cf_rules_normalized_at', 0) > 6 * HOUR_IN_SECONDS) {
                update_option('wpc_cf_rules_normalized_at', time(), false);
                try {
                    if (!class_exists('WPC_CloudflareAPI') && defined('WPS_IC_DIR')) {
                        @(include_once WPS_IC_DIR . '/addons/cf-sdk/cf-sdk.php');
                    }
                    if (class_exists('wps_ic_cf_rules')) {
                        $normalizeReport = wps_ic_cf_rules::converge($cfSettings['zone'], 'normalize');
                        $normalizeWrites = array_filter($normalizeReport['rules'], function ($outcome) { return $outcome !== 'equal'; });
                        $wpc_purged[] = 'cf-rule-normalize:' . (!$normalizeReport['ok'] ? 'failed' : (!empty($normalizeWrites) ? 'patched-' . count($normalizeWrites) : 'in-target'));
                    }
                } catch (\Throwable $wpc_normalize_error) {
                    $wpc_purged[] = 'cf-rule-normalize-skip';
                }
            }


            if (apply_filters('wpc_cf_purge_html_full', false)) {

                if (!class_exists('WPC_CloudflareAPI') && defined('WPS_IC_DIR')) {
                    @(include_once WPS_IC_DIR . '/addons/cf-sdk/cf-sdk.php');
                }
                if (class_exists('WPC_CloudflareAPI')) {
                    $cfapi = new WPC_CloudflareAPI($cfSettings['token']);
                    if ($cfapi) {
                        $cfRes = $cfapi->purgeSiteHosts($cfSettings['zone']);
                        $wpc_purged[] = $cfRes === null ? 'cf-edge-skip' : (is_wp_error($cfRes) || empty($cfRes['success']) ? 'cf-edge-FAIL' : 'cf-edge');
                    }
                }
            } elseif (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'cfPurgeAllHtml')) {


                $wpc_cf_purge_result = wps_ic_cache::cfPurgeAllHtml(true);
                $wpc_purged[]  = $wpc_cf_purge_result ? ('cf-html-' . $wpc_cf_purge_result) : 'cf-html-FAIL';


                if ($wpc_cf_purge_result) {
                    wpc_diag_sleep(2, 'purge-html');
                    $wpc_verify_response = wp_remote_get(home_url('/'), wpc_own_edge_request_args(home_url('/'), [
                        'timeout' => 8, 'redirection' => 0,
                        'headers' => ['Accept' => 'text/html'],
                        'user-agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126 Safari/537.36',
                    ]));
                    $wpc_verify_challenged = wpc_response_is_challenge($wpc_verify_response);
                    $wpc_verify_cache_status = is_wp_error($wpc_verify_response) || $wpc_verify_challenged ? '' : strtoupper((string) wp_remote_retrieve_header($wpc_verify_response, 'cf-cache-status'));
                    $wpc_verify_age  = is_wp_error($wpc_verify_response) ? 0 : (int) wp_remote_retrieve_header($wpc_verify_response, 'age');
                    if ($wpc_verify_challenged) {
                        $wpc_purged[] = 'cf-verify:skipped(challenge)';
                    } elseif ($wpc_verify_cache_status === '') {
                        $wpc_purged[] = 'cf-verify:skipped(no-cf-header)';
                    } elseif ($wpc_verify_cache_status === 'HIT' && $wpc_verify_age > 15) {
                        $wpc_purged[] = 'cf-verify-FAIL:still-cached(age=' . $wpc_verify_age . 's)';
                    } else {
                        $wpc_purged[] = 'cf-verify:purged(' . strtolower($wpc_verify_cache_status) . ($wpc_verify_age ? ',age=' . $wpc_verify_age . 's' : '') . ')';
                    }
                }
            } elseif (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'purgeEdgeHtmlUrls')) {

                $wpc_cf_ok = wps_ic_cache::purgeEdgeHtmlUrls([home_url('/'), home_url()], true);
                $wpc_purged[] = ($wpc_cf_ok ? 'cf-edge-home:' : 'cf-edge-home-FAIL:') . '2urls';
            }
        }
        if (!empty($wpc_purged)) {
            $plog = get_option('wpc_purge_debug_log', []);
            $plog[] = date('Y-m-d H:i:s') . ' | Purge HTML (direct): ' . implode(', ', $wpc_purged);
            update_option('wpc_purge_debug_log', array_slice($plog, -20), false);
        }


        
        if (function_exists('wpc_warm_url_queue')) {
            if (empty($wpc_warm_list)) { $wpc_warm_list = [home_url('/')]; }
            foreach ($wpc_warm_list as $wpc_warm_url) {
                wpc_warm_url_queue((string) $wpc_warm_url, 'purge-html-button');
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('warm-batch', '', '', ['src' => 'purge-html-button', 'n' => count($wpc_warm_list)]);
            }
            $wpc_purged[] = 'prewarm:' . count($wpc_warm_list);
        }
        
        if (function_exists('wpc_warm_home_dispatch_queue') && wpc_warm_home_dispatch_queue('purge-html-button')) {
            $wpc_purged[] = 'home-crit:queued';
        }
        
        
        delete_transient('wps_ic_purging_cdn');


        $wpc_purge_log = get_option('wpc_purge_debug_log', []);
        wpc_clear_stamp('page', time());
        wp_send_json_success([
            'layers'     => $wpc_purged,
            'log'        => array_slice(is_array($wpc_purge_log) ? $wpc_purge_log : [], -6),
            'cleared_at' => wpc_clear_stamp('page'),
            'label'      => wpc_clear_state('page')['label'],
        ]);
        } catch (\Throwable $wpc_purge_error) {
            $wpc_last_layer = isset($wpc_purged) && is_array($wpc_purged) && !empty($wpc_purged)
                ? (string) end($wpc_purged) : 'pre-layers';
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('purge-html-throw', '', '', [
                    'ex' => get_class($wpc_purge_error), 'after' => $wpc_last_layer,
                    'msg' => substr((string) $wpc_purge_error->getMessage(), 0, 140),
                ]);
            }
            wp_send_json_error('Purge threw ' . get_class($wpc_purge_error) . ' after layer [' . $wpc_last_layer . ']: '
                . substr((string) $wpc_purge_error->getMessage(), 0, 160)
                . ' — layers before it completed; details in the purge journal.');
        }
    }


    public function wpc_purge_receipts()
    {
        if (!current_user_can('manage_options') && !current_user_can('manage_wpc_settings')) {
            wp_send_json_error('Forbidden.');
        }
        $plog = get_option('wpc_purge_debug_log', []);
        $cfl  = get_option('wpc_cache_first_log', []);
        wp_send_json_success([
            'version'    => defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '',
            'purge_log'  => is_array($plog) ? array_slice($plog, -20) : [],
            'cf_events'  => is_array($cfl) ? array_slice($cfl, -12) : [],
        ]);
    }


    private function wpcCfControlTest($sdk, $zone, $probe)
    {
        
        
        
        
        
        
        $allowed_hosts = array_map('strtolower', wps_ic_cf_rules::hosts());
        $home_host = strtolower((string) parse_url(home_url(), PHP_URL_HOST));
        if ($home_host !== '') {
            $allowed_hosts[] = $home_host;
            $allowed_hosts[] = strpos($home_host, 'www.') === 0 ? substr($home_host, 4) : 'www.' . $home_host;
        }
        $probe_urls = [home_url('/')];
        if (isset($_POST['probe_url']) && $_POST['probe_url'] !== '') {
            $submitted_url = $_POST['probe_url'];
            if (!is_string($submitted_url) || !preg_match('~^https?://~i', ltrim($submitted_url))) {
                return ['verdict' => 'probe-refused: host', 'content_moved' => 'NO'];
            }
            array_unshift($probe_urls, esc_url_raw($submitted_url));
        }
        foreach ($probe_urls as $probe_url) {
            $parts = parse_url($probe_url);
            $scheme = strtolower($parts['scheme'] ?? '');
            $host = strtolower($parts['host'] ?? '');
            if (($scheme !== 'http' && $scheme !== 'https') || $host === '' || !in_array($host, $allowed_hosts, true)) {
                return ['verdict' => 'probe-refused: host', 'content_moved' => 'NO'];
            }
        }
        $url = $probe_urls[0];
        $hit = ['cf' => ''];
        $miss_reason = '';
        foreach ($probe_urls as $probe_url) {
            $url = $probe_url;
            for ($i = 0; $i < 5; $i++) {
                $hit = $probe($url);
                if (strtoupper((string) ($hit['cf'] ?? '')) === 'HIT') { break; }
                usleep(400000);
            }
            if (strtoupper((string) ($hit['cf'] ?? '')) === 'HIT') { $miss_reason = ''; break; }
            $cf_status = strtoupper((string) ($hit['cf'] ?? ''));
            $cache_control = strtolower((string) ($hit['cc'] ?? ''));
            $miss_reason = 'never reached HIT (cf=' . ($cf_status ?: 'none') . ')'
                . (strpos($cache_control, 'no-store') !== false
                    ? ' — origin sent no-store, so this URL is deliberately uncacheable' : '');
        }
        
        
        
        
        
        
        
        
        $method = 'url';
        $purge  = method_exists($sdk, 'purgeFilesAsync') ? $sdk->purgeFilesAsync($zone, [$url]) : null;
        if (function_exists('wpc_cf_url_tag') && method_exists($sdk, 'purgeByTags')) {
            $method .= '+tag:' . wpc_cf_url_tag($url);
            $sdk->purgeByTags($zone, [wpc_cf_url_tag($url)]);
        }
        
        
        
        
        
        $origin_purge = ['hook' => false, 'sg' => ''];
        if (function_exists('wpc_purge_foreign_caches')) {
            
            
            $origin_purge['hook'] = (bool) wpc_purge_foreign_caches(false, 'cf-doctor-control');
        }
        if (class_exists('wps_ic_siteground')) {
            try {
                $siteground = new wps_ic_siteground();
                $origin_purge['sg'] = $siteground->is_active()
                    ? (string) $siteground->purge_cache()
                    : 'inactive';
            } catch (\Throwable $sg_error) {
                $origin_purge['sg'] = 'err:' . substr($sg_error->getMessage(), 0, 60);
            }
        }
        
        
        
        
        
        
        
        $stamp_before = (string) ($hit['stamp'] ?? '');
        $post = $hit;
        $wait_count = 0;
        for ($poll_index = 0; $poll_index < 15; $poll_index++) {
            wpc_diag_sleep(3, 'cf-controltest');
            $wait_count++;
            $post = $probe($url);
            $poll_status = strtoupper((string) ($post['cf'] ?? ''));
            $poll_stamp = (string) ($post['stamp'] ?? '');
            
            if ($poll_status !== 'HIT' || ($poll_stamp !== '' && $poll_stamp !== $stamp_before)) {
                break;
            }
        }
        
        
        
        
        
        
        $was     = strtoupper((string) ($hit['cf'] ?? '')) === 'HIT';
        $still   = strtoupper((string) ($post['cf'] ?? '')) === 'HIT';
        $s0      = (string) ($hit['stamp'] ?? '');
        $s1      = (string) ($post['stamp'] ?? '');
        
        
        
        
        
        
        $s2 = ''; $refill_tries = 0;
        if ($was && !$still) {
            for ($refill_index = 0; $refill_index < 6; $refill_index++) {
                $refill_tries++;
                $refill_probe = $probe($url);
                $s2 = (string) ($refill_probe['stamp'] ?? '');
                if ($s2 !== '' && $s2 !== $s0) { break; }
                if ($refill_index < 5) { wpc_diag_sleep(3, 'cf-controltest-poll'); }
            }
        }
        $moved   = ($s0 !== '' && (($s1 !== '' && $s1 !== $s0) || ($s2 !== '' && $s2 !== $s0)));
        if (!$was) {
            $verdict = 'INCONCLUSIVE — ' . ($miss_reason !== '' ? $miss_reason : 'the probe URL never cached')
                . '. Nothing was proven and nothing was changed.';
        } elseif ($still) {
            $verdict = 'NOT EVICTED after ' . ($wait_count * 3) . 's of polling';
        } elseif (!$moved) {
            $verdict = 'STALE-REFILL — status cleared but the bytes did not change (upper tier still holds it)';
        } else {
            $verdict = 'EVICTED';
        }
        $purge_refused = $purge !== null && (is_wp_error($purge) || empty($purge['success']));
        if ($purge_refused && $verdict === 'EVICTED') {
            $verdict = 'PURGE REFUSED — Cloudflare did not accept the purge request, so this proves nothing. Nothing was changed.';
        }
        if ($was && !$still && $moved && !$purge_refused) {
            $tier_suffix = '';
            try {
                if (method_exists($sdk, 'getTieredCacheState')) {
                    $tier_suffix = !empty($sdk->getTieredCacheState($zone)) ? '+tiered' : '';
                }
            } catch (\Throwable $e) {
            }
            update_option('wpc_cf_purge_verified', ['t' => time(), 'method' => $method . $tier_suffix, 'via' => 'doctor'], false);
        }
        return [
            'url'          => $url,
            'origin_purge' => $origin_purge,
            'stamp_before' => $s0,
            'stamp_after'  => $s1,
            'stamp_refill' => $s2,
            'refill_probes' => $refill_tries,
            'purge_waits'  => $wait_count,
            'waited_s'     => $wait_count * 3,
            'probe_note'   => $miss_reason,
            'content_moved' => $moved ? 'yes' : 'NO',
            'purge_method' => $method,
            'purge_api'    => is_wp_error($purge) ? ('ERROR: ' . $purge->get_error_message()) : (!empty($purge['success']) ? 'ok' : 'fail'),
            'cached'       => $hit,
            'after_purge'  => $post,
            'verdict'      => $verdict,
        ];
    }

    public function wpc_cf_doctor()
    {
        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings'))
            || !self::wpc_verify_toolbar_nonce($_POST['wps_ic_nonce'] ?? '')) {
            wp_send_json_error(['msg' => 'Forbidden.'], 403);
        }
        $mode = isset($_POST['mode']) ? sanitize_key((string) $_POST['mode']) : 'doctor';
        $cf = get_option(WPS_IC_CF);
        if (empty($cf['token']) || empty($cf['zone'])) {
            if ($mode === 'report') {
                $floor = '';
                $eff = class_exists('wps_rewriteLogic') ? wps_rewriteLogic::wpc_combined_crit_on(null, $floor) : null;
                wp_send_json_success(['mode' => $mode, 'report' => [
                    'effective_mode' => $eff === null ? 'unknown' : ($eff ? 'combined' : 'split'),
                    'safety_floor' => $eff && $floor !== '' ? $floor : 'not engaged',
                    'devkey_supported' => 'UNKNOWN',
                    'devkey_proof' => wpc_cf_devkey_proof(),
                ], 'verdict' => $this->cfPagesReportRow()['detail']]);
                return;
            }
            wp_send_json_error(['msg' => 'Cloudflare is not connected on this site.']);
        }
        if (!class_exists('WPC_CloudflareAPI') && defined('WPS_IC_DIR')) {
            @(include_once WPS_IC_DIR . 'addons/cf-sdk/cf-sdk.php');
        }
        if (!class_exists('WPC_CloudflareAPI')) {
            wp_send_json_error(['msg' => 'Cloudflare SDK unavailable.']);
        }
        $sdk  = new WPC_CloudflareAPI($cf['token']);
        $out  = ['version' => defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '', 'zone' => $cf['zone'], 'mode' => $mode];


        $probe = function ($url = '') {
            $r = wp_remote_get($url !== '' ? $url : home_url('/'), [
                'timeout'     => 10,
                'redirection' => 0,
                'user-agent'  => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126 Safari/537.36',
                'headers'     => ['Accept' => 'text/html'],
            ]);
            if (is_wp_error($r)) { return ['error' => $r->get_error_message()]; }
            return [
                'http'     => (int) wp_remote_retrieve_response_code($r),
                'cf'       => (string) wp_remote_retrieve_header($r, 'cf-cache-status'),
                'age'      => (string) wp_remote_retrieve_header($r, 'age'),
                'cc'       => (string) wp_remote_retrieve_header($r, 'cache-control'),
                'colo'     => (string) preg_replace('/^.*-/', '', (string) wp_remote_retrieve_header($r, 'cf-ray')),
                'location' => (string) wp_remote_retrieve_header($r, 'location'),
                
                
                
                
                'stamp'    => (function ($b) {
                    if (preg_match('/<!-- wpc [0-9.]+ r:(\d+)/', $b, $m)) { return 'r' . $m[1]; }
                    return 'h' . substr(md5($b), 0, 10);
                })((string) wp_remote_retrieve_body($r)),
            ];
        };

        try {
            if ($mode === 'everything') {
                $res = $sdk->purgeCache($cf['zone']);
                $out['purge_everything'] = is_wp_error($res) ? ('ERROR: ' . $res->get_error_message()) : (!empty($res['success']) ? 'ok' : 'fail');
                wpc_diag_sleep(3, 'cf-doctor');
                $out['probe_after'] = $probe();
                $out['verdict'] = 'purge_everything sent — reload the site and check cf-cache-status.';
                wp_send_json_success($out);
            }
            if ($mode === 'tiered-off') {


                @wpc_host_call('set_time_limit', 90);
                $out['tiered_disable'] = method_exists($sdk, 'disableTieredCache') ? $sdk->disableTieredCache($cf['zone']) : 'n/a';
                $out['control'] = $this->wpcCfControlTest($sdk, $cf['zone'], $probe);
                $out['verdict'] = 'Control with tiered OFF: ' . $out['control']['verdict']
                    . ' — note: v7.10.105 policy keeps tiered ON fleet-wide (normalize/link re-enable it); use Enable Tiered + Test to restore now.';
                wp_send_json_success($out);
            }
            if ($mode === 'tiered-on') {
                $priorTiered = $sdk->readTieredCacheSettings($cf['zone']);
                if ($priorTiered === null) {
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('cf-tiered-experiment-skipped', '', '', ['via' => 'doctor', 'why' => 'unread']);
                    }
                    $out['verdict'] = 'SKIPPED — Cloudflare did not return all three tiered cache settings.';
                    wp_send_json_success($out);
                    return;
                }
                @wpc_host_call('set_time_limit', 240);
                $tieredRevertArmed = true;
                register_shutdown_function(function () use ($sdk, $cf, $priorTiered, &$tieredRevertArmed) {
                    if (!$tieredRevertArmed) {
                        return;
                    }
                    try {
                        $reverted = $sdk->disableTieredCache($cf['zone'], $priorTiered);
                        if (function_exists('wpc_cache_first_log')) {
                            wpc_cache_first_log('cf-tiered-reverted', '', '', ['via' => 'doctor-shutdown', 'pending' => array_diff($reverted, ['ok']) !== []]);
                        }
                    } catch (\Throwable $e) {
                    }
                });
                $out['tiered_enable'] = $sdk->enableTieredCache($cf['zone']);
                $out['control'] = $this->wpcCfControlTest($sdk, $cf['zone'], $probe);
                $eviction_proven = ($out['control']['verdict'] === 'EVICTED');
                $out['tiered_reverted'] = $sdk->disableTieredCache($cf['zone'], $priorTiered);
                $tieredRevertArmed = array_diff($out['tiered_reverted'], ['ok']) !== [];
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('cf-tiered-reverted', '', '', ['verdict' => (string) $out['control']['verdict'], 'pending' => $tieredRevertArmed]);
                }
                $out['verdict'] = $eviction_proven
                    ? 'EARNED — eviction proven with tiers ACTIVE and the body stamp moved ('
                        . $out['control']['stamp_before'] . ' -> '
                        . ($out['control']['stamp_refill'] !== '' ? $out['control']['stamp_refill'] : $out['control']['stamp_after'])
                        . ').'
                    : 'NOT EARNED (' . $out['control']['verdict'] . ') — content_moved=' . $out['control']['content_moved'] . '.';
                $out['verdict'] .= $tieredRevertArmed ? ' Restoration of the original tiered settings is pending.' : ' Original tiered settings restored.';
                wp_send_json_success($out);
            }
            if ($mode === 'normalize') {
                update_option('wpc_cf_rules_normalized_at', time(), false);
                $res = wps_ic_cf_rules::converge($cf['zone'], 'selftest');
                $out['normalize_raw'] = $res;
                $ruleWrites = array_filter($res['rules'], function ($outcome) { return $outcome !== 'equal'; });
                $out['verdict'] = !$res['ok']
                    ? 'Rule normalize FAILED — see normalize_raw (a missing Zone > Cache Rules > Edit scope shows here verbatim).'
                    : (empty($ruleWrites) ? 'Rules already in target state (no writes needed).' : 'Rules patched — old-keyed HTML entries are now orphaned; test Purge HTML.');
                wp_send_json_success($out);
            }


            @wpc_host_call('set_time_limit', 90);
            
            
            
            
            
            if ($mode === 'report') {
                $set = get_option(WPS_IC_SETTINGS, []);
                $combined = wpc_cf_deploy_combined($set);
                $ks = $sdk->recordHtmlKeyState($cf['zone'], $combined);
                if (!$ks['read']) {
                    $cap = ['supported' => null, 'detail' => 'Cache Rules readback failed'];
                } elseif ($ks['supported']) {
                    $cap = ['supported' => true, 'detail' => 'Enabled device-keyed HTML rule read back for this site'];
                } elseif ($ks['rule_count'] >= 10 && $sdk->getZonePlan($cf['zone']) === 'free') {
                    $cap = ['supported' => null, 'detail' => sprintf('Cache Rules limit reached (%d/10)', $ks['rule_count'])];
                } else {
                    $cap = ['supported' => null, 'detail' => 'No enabled device-keyed HTML rule read back for this site'];
                }
                if (isset($cap['supported'])) {
                    update_option('wpc_cf_devkey_capable', [
                        't' => time(), 'capable' => (int) $cap['supported'], 'detail' => (string) ($cap['detail'] ?? ''),
                    ], false);
                }
                $floorWhy = '';
                $eff = class_exists('wps_rewriteLogic') ? wps_rewriteLogic::wpc_combined_crit_on($set, $floorWhy) : null;
                $safetyFloor = $eff && $floorWhy !== '' ? $floorWhy : 'not engaged';
                $proof = wpc_cf_devkey_proof();
                $dk  = get_option('wpc_cf_devkey_verified');
                $pv  = get_option('wpc_cf_purge_verified');
                $key = (class_exists('wps_ic_url_key') && function_exists('home_url'))
                    ? (new wps_ic_url_key())->setup(home_url('/')) : '';
                $dir = ($key !== '' && defined('WPS_IC_CRITICAL')) ? rtrim(WPS_IC_CRITICAL, '/') . '/' . $key . '/' : '';
                $sz  = function ($f) use ($dir) { return ($dir !== '' && @is_file($dir . $f)) ? (int) @filesize($dir . $f) : 0; };
                $mob = $sz('critical_mobile.css'); $des = $sz('critical_desktop.css'); $cmb = $sz('critical_combined.css');
                
                $peek = function ($ua) {
                    $r = wp_remote_get(home_url('/'), wpc_own_edge_request_args(home_url('/'), ['timeout' => 12, 'redirection' => 0, 'user-agent' => $ua,
                        'headers' => ['Accept' => 'text/html']]));
                    if (is_wp_error($r)) { return ['error' => $r->get_error_message()]; }
                    if (wpc_response_is_challenge($r)) { return ['error' => 'challenge', 'http' => (int) wp_remote_retrieve_response_code($r)]; }
                    $b = (string) wp_remote_retrieve_body($r);
                    $n = 0;
                    if (preg_match('/<style[^>]*id="wpc-critical-css"[^>]*>(.*?)<\/style>/s', $b, $m)) { $n = strlen($m[1]); }
                    return [
                        'http'     => (int) wp_remote_retrieve_response_code($r),
                        'cf'       => (string) wp_remote_retrieve_header($r, 'cf-cache-status'),
                        'age'      => (string) wp_remote_retrieve_header($r, 'age'),
                        'cc'       => (string) wp_remote_retrieve_header($r, 'cache-control'),
                        'bucket'   => function_exists('wpc_cf_devkey_bucket') ? wpc_cf_devkey_bucket($b) : '',
                        'combined' => (strpos($b, 'wpc-critical-css-combined') !== false) ? 1 : 0,
                        'crit_b'   => $n,
                        'ver'      => preg_match('/<!-- wpc ([0-9.]+)/', $b, $mv) ? $mv[1] : '',
                    ];
                };
                $uaM = 'Mozilla/5.0 (Linux; Android 11; moto g power) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126 Mobile Safari/537.36';
                $uaD = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126 Safari/537.36';
                $pm = $peek($uaM); $pd = $peek($uaD);
                $devkeyOk = $cap['supported'] === null ? 'UNKNOWN' : ($cap['supported'] ? 'YES' : 'NO');
                $wants = $combined ? 'combined' : 'split';
                if (in_array((string) ($set['combined-crit'] ?? ''), ['0', '1'], true)) {
                    $wants .= ' (forced)';
                }
                $htmlMode = (string) ($cf['settings']['edge-cache'] ?? 'all');
                $missingRules = [];
                if ($htmlMode === 'all' && empty($ks['rules']['fullhtml']['present'])) {
                    $missingRules[] = 'fullhtml';
                } elseif ($htmlMode === 'home' && empty($ks['rules']['homepage']['present']) && empty($ks['rules']['fullhtml']['present'])) {
                    $missingRules[] = 'homepage';
                }
                $out['report'] = [
                    'plugin'          => $out['version'],
                    'devkey_supported' => $devkeyOk,
                    'devkey_probe'    => $cap,
                    'devkey_proof'    => $proof,
                    'rule_state'      => $ks,
                    'rules_missing'   => $missingRules,
                    'devkey_stamp'    => $dk ?: 'never-read',
                    'purge_crown'     => $pv ?: 'none',
                    'setting_wants'   => $wants,
                    'effective_mode'  => ($eff === null) ? 'unknown' : ($eff ? 'combined' : 'split'),
                    'safety_floor'    => $safetyFloor,
                    'artifacts'       => ['mobile' => $mob, 'desktop' => $des, 'combined' => $cmb,
                        'mobile_saving_vs_combined' => ($cmb && $mob) ? ($cmb - $mob) : 0],
                    'live_mobile'     => $pm,
                    'live_desktop'    => $pd,
                    'cross_device_ok' => (!isset($pm['combined'], $pd['combined']) || empty($pm['bucket']) || empty($pd['bucket']))
                        ? 'unverified' : (($pm['combined'] === $pd['combined'] && ($pm['combined'] || ($pm['bucket'] === 'm' && $pd['bucket'] === 'd')))
                            ? 'consistent' : 'MISMATCH — one device is getting the other shape'),
                ];
                $L = [];
                $L[] = 'WPC ' . $out['version'] . '  zone ' . $cf['zone'];
                $L[] = 'device-key SUPPORTED              : ' . $devkeyOk
                     . '   [' . (string) ($cap['detail'] ?? '') . ']';
                $L[] = 'device-key deployed on live rules : ' . (!empty($ks['devkey']) ? 'yes' : 'no')
                     . '   (expected NO while combined — combined strips cache_key by design)';
                $L[] = 'html rules found                  : ' . (int) ($ks['found'] ?? 0)
                     . ($missingRules === [] ? '' : '   MISSING: ' . implode(', ', $missingRules));
                $L[] = 'setting wants                     : ' . $wants;
                $L[] = 'EFFECTIVE mode                    : ' . (($eff === null) ? 'unknown' : ($eff ? 'COMBINED' : 'SPLIT'));
                $L[] = 'safety floor                      : ' . $safetyFloor;
                $L[] = 'purge crown                       : ' . (is_array($pv) ? ('verified, method=' . ($pv['m'] ?? $pv['method'] ?? '?')) : 'none');
                $L[] = 'artifacts  mobile/desktop/combined: ' . $mob . ' / ' . $des . ' / ' . $cmb . ' b';
                $L[] = 'potential mobile saving           : ' . (($cmb && $mob) ? ($cmb - $mob) : 0) . ' b raw';
                $L[] = 'live mobile   : v' . ($pm['ver'] ?? '?') . '  crit=' . ($pm['crit_b'] ?? 0) . 'b  combined=' . ($pm['combined'] ?? '?') . '  bk=' . ($pm['bucket'] ?? '?') . '  cf=' . ($pm['cf'] ?? '?') . '  age=' . ($pm['age'] ?? '?');
                $L[] = 'live desktop  : v' . ($pd['ver'] ?? '?') . '  crit=' . ($pd['crit_b'] ?? 0) . 'b  combined=' . ($pd['combined'] ?? '?') . '  bk=' . ($pd['bucket'] ?? '?') . '  cf=' . ($pd['cf'] ?? '?') . '  age=' . ($pd['age'] ?? '?');
                $L[] = 'cross-device  : ' . $out['report']['cross_device_ok'];
                $out['text'] = implode("\n", $L);
                $out['verdict'] = strpos((string) $cap['detail'], 'Cache Rules limit reached') === 0
                    ? $cap['detail'] : $this->cfPagesReportRow()['detail'];
                wp_send_json_success($out);
            }
            $out['zone_state'] = method_exists($sdk, 'getZoneCacheState') ? $sdk->getZoneCacheState($cf['zone']) : 'n/a';


            $out['probe_before'] = $probe();
            $wpc_h = (string) wp_parse_url(home_url(), PHP_URL_HOST);
            $wpc_alt = (strpos($wpc_h, 'www.') === 0) ? substr($wpc_h, 4) : ('www.' . $wpc_h);
            $wpc_home_urls = [home_url('/'), home_url(),
                str_replace('://' . $wpc_h, '://' . $wpc_alt, home_url('/')),
                str_replace('://' . $wpc_h, '://' . $wpc_alt, home_url())];
            $out['purged_urls'] = $wpc_home_urls;
            $res  = $sdk->purgeFilesAsync($cf['zone'], $wpc_home_urls);
            $out['plain_purge'] = is_wp_error($res) ? ('ERROR: ' . $res->get_error_message())
                : (!empty($res['success']) ? 'ok' : ('fail: ' . (isset($res['errors'][0]['message']) ? $res['errors'][0]['message'] : 'unknown')));
            wpc_diag_sleep(3, 'cf-doctor');
            $out['probe_after'] = $probe();
            $wpc_b = isset($out['probe_before']['cf']) ? strtoupper((string) $out['probe_before']['cf']) : '';
            $wpc_a = isset($out['probe_after']['cf']) ? strtoupper((string) $out['probe_after']['cf']) : '';
            $out['url_purge_arm'] = ($wpc_b !== 'HIT')
                ? 'INCONCLUSIVE — homepage not cached (cf=' . $wpc_b . ') at probe time'
                : (($wpc_a === 'HIT' && (int) ($out['probe_after']['age'] ?? 0) >= (int) ($out['probe_before']['age'] ?? 0))
                    ? 'SURVIVED — expected: non-Enterprise zones no longer honor per-URL file purges; the tag control below is the operative mechanism'
                    : 'EVICTED — this zone still honors per-URL file purges (bonus, not relied upon)');


            $out['control'] = $this->wpcCfControlTest($sdk, $cf['zone'], $probe);
            if ($out['control']['verdict'] === 'EVICTED') {
                $out['verdict'] = 'EVICTED — Cache-Tag purge works on this zone (crown stored: wpc_cf_purge_verified).';
            } elseif ($out['control']['verdict'] === 'NOT EVICTED') {
                $out['verdict'] = 'NOT EVICTED — tag purge failed: check tag_emission below (origin must send Cache-Tag) and rules_snapshot; a fill served by a header-stripping page cache carries no tag.';
            } elseif (strpos((string) $out['control']['verdict'], 'STALE-REFILL') === 0) {
                $out['verdict'] = 'STALE-REFILL — Cloudflare purged but the ORIGIN re-served old bytes: a hosting-layer cache (see control.origin_purge for which purge strategies fired). On SiteGround, verify the socket purge armed; otherwise purge the hosting panel cache and re-run.';
            } else {
                $out['verdict'] = 'INCONCLUSIVE — control URL did not cache (rule/bypass matched it, or the self-fetch bypassed Cloudflare — no cf-cache-status). Test from a browser and re-run.';
            }
            
            $out['tag_emission'] = [
                'hook_registered'     => function_exists('wpc_cf_emit_html_tags') && (bool) has_action('send_headers', 'wpc_cf_emit_html_tags'),
                'homepage_tag'        => function_exists('wpc_cf_url_tag') ? wpc_cf_url_tag(home_url('/')) : 'n/a (warm.php not loaded)',
                'untagged_serve_risk' => (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'cfUntaggedServesPossible')) ? wps_ic_cache::cfUntaggedServesPossible() : null,
            ];
            $out['purge_verified'] = get_option('wpc_cf_purge_verified');
            
            
            
            
            $out['fetch_skip'] = (function () use ($sdk, $cf) {
                try {
                    if (!method_exists($sdk, 'wpc_find_bypass_rule')) {
                        return 'n/a (sdk)';
                    }
                    $bypass_rule = $sdk->wpc_find_bypass_rule($cf['zone']);
                    if (empty($bypass_rule['rule'])) {
                        return $bypass_rule['legacy']
                            ? 'LEGACY-API rule only (the owner keeps it; delete it in Cloudflare and press Refresh Connection to get the phased skip)'
                            : 'MISSING — service fetches face challenges; press Refresh Connection to re-provision';
                    }
                    $action_params = isset($bypass_rule['shape']['action_parameters']) && is_array($bypass_rule['shape']['action_parameters'])
                        ? $bypass_rule['shape']['action_parameters'] : [];
                    return [
                        'rule'    => 'present',
                        'phases'  => !empty($action_params['phases']) ? $action_params['phases'] : 'MISSING (products-only skip: managed challenges still fire)',
                        'ruleset' => !empty($action_params['ruleset']) ? $action_params['ruleset'] : 'MISSING (customer custom rules still run first)',
                        'header'  => strpos((string) $bypass_rule['expression'], 'x-origin-auth') !== false ? 'x-origin-auth' : 'UNEXPECTED-EXPRESSION',
                    ];
                } catch (\Throwable $e) {
                    return 'ERROR: ' . $e->getMessage();
                }
            })();
            
            $wpc_rules = method_exists($sdk, 'listCacheRules') ? $sdk->listCacheRules($cf['zone']) : null;
            if (is_wp_error($wpc_rules)) {
                $out['rules_snapshot'] = 'ERROR: ' . $wpc_rules->get_error_message();
            } else {
                $out['rules_snapshot'] = array_map(function ($r) {
                    return [
                        'ref'        => isset($r['ref']) ? $r['ref'] : '(foreign)',
                        'desc'       => isset($r['description']) ? substr((string) $r['description'], 0, 60) : '',
                        'enabled'    => !empty($r['enabled']),
                        'expression' => isset($r['expression']) ? substr((string) $r['expression'], 0, 120) : '',
                        'edge_ttl'   => isset($r['action_parameters']['edge_ttl']) ? $r['action_parameters']['edge_ttl'] : null,
                        'cache_key'  => isset($r['action_parameters']['cache_key']) ? $r['action_parameters']['cache_key'] : '(default)',
                    ];
                }, is_array($wpc_rules) ? $wpc_rules : []);
            }
            $wpc_pr = method_exists($sdk, 'listPageRules') ? $sdk->listPageRules($cf['zone']) : null;
            $out['page_rules'] = is_wp_error($wpc_pr) ? ('ERROR: ' . $wpc_pr->get_error_message())
                : array_map(function ($p) {
                    return ['status' => $p['status'] ?? '', 'targets' => isset($p['targets'][0]['constraint']['value']) ? $p['targets'][0]['constraint']['value'] : '', 'actions' => array_map(function ($a) { return ($a['id'] ?? '') . (isset($a['value']) && is_scalar($a['value']) ? '=' . $a['value'] : ''); }, isset($p['actions']) && is_array($p['actions']) ? $p['actions'] : [])];
                }, (is_array($wpc_pr) && isset($wpc_pr['result']) && is_array($wpc_pr['result'])) ? $wpc_pr['result'] : (is_array($wpc_pr) ? $wpc_pr : []));
            
            $wpc_privs = $sdk->checkPrivileges($cf['zone']);
            $out['privileges'] = is_wp_error($wpc_privs) ? ('ERROR: ' . $wpc_privs->get_error_message()) : $wpc_privs;
            wp_send_json_success($out);
        } catch (\Throwable $e) {
            $out['fatal'] = substr($e->getMessage(), 0, 200);
            wp_send_json_error($out);
        }
    }


    public static function wpc_fleet_frontend_purge($reason = '', $skip_cf = false)
    {
        static $done = false;
        if ($done) return;
        $done = true;


        
        if (class_exists('wps_ic_cache_integrations')) {
            wps_ic_cache_integrations::purgeAll(false, true, false, false, true);
        }
        if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
            wps_ic_cache::removeHtmlCacheFiles('all');
        }

        if (wpc_settings_save_active()) {
            wpc_settings_save_queue('fleet-purge', [$reason, $skip_cf]);
            return;
        }
        self::wpc_fleet_purge_layers($reason, $skip_cf);
    }

    public static function wpc_fleet_purge_layers($reason, $skip_cf, $confirmed = false)
    {
        $ok = true;
        $purged = [];
        if (class_exists('WpeCommon')) {
            $ok = wps_ic_cache_integrations::wpc_purge_wp_engine(false, $confirmed);
            $purged[] = $ok ? 'wpengine' : 'wpengine-FAIL';
        }


        $cf = function_exists('get_option') ? get_option(WPS_IC_CF) : false;
        if (!$skip_cf && !empty($cf['token']) && !empty($cf['zone'])) {
            if (apply_filters('wpc_cf_purge_html_full', false)) {

                if (!class_exists('WPC_CloudflareAPI') && defined('WPS_IC_DIR')) {
                    @(include_once WPS_IC_DIR . '/addons/cf-sdk/cf-sdk.php');
                }
                if (class_exists('WPC_CloudflareAPI')) {
                    $cfapi = new WPC_CloudflareAPI($cf['token']);
                    if ($cfapi) {
                        $r = $cfapi->purgeSiteHosts($cf['zone']);
                        $cf_ok = $r === null || (!is_wp_error($r) && !empty($r['success']));
                        $ok = $cf_ok && $ok;
                        $purged[] = $r === null ? 'cf-edge-skip' : ($cf_ok ? 'cf-edge' : 'cf-edge-FAIL');
                    }
                }
            } elseif (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'cfPurgeAllHtml')) {


                $cf_html_result = wps_ic_cache::cfPurgeAllHtml(true);
                $ok = (bool) $cf_html_result && $ok;
                $purged[] = $cf_html_result ? ('cf-html-' . $cf_html_result) : 'cf-html-FAIL';
            } elseif (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'purgeEdgeHtmlUrls')) {

                $wpc_fleet_ok = wps_ic_cache::purgeEdgeHtmlUrls([home_url('/'), home_url()], true);
                $ok = (bool) $wpc_fleet_ok && $ok;
                $purged[] = ($wpc_fleet_ok ? 'cf-edge-home:' : 'cf-edge-home-FAIL:') . '2urls';
            }
        }

        $plog = get_option('wpc_purge_debug_log', []);
        if (!is_array($plog)) $plog = [];
        $plog[] = date('Y-m-d H:i:s') . ' | live-cdn flip (' . $reason . '): ' . implode(', ', $purged);
        update_option('wpc_purge_debug_log', array_slice($plog, -20), false);
        return $ok;
    }

    public function wpc_purgeCF($return = false)
    {
        $cfSettings = get_option(WPS_IC_CF);

        
        
        if (!empty($cfSettings) && !empty($cfSettings['zone']) && !empty($cfSettings['token'])) {
            $zone = $cfSettings['zone'];
            $cfapi = new WPC_CloudflareAPI($cfSettings['token']);
            if ($cfapi) {
                $cfapi->purgeSiteHosts($zone);
                
                
            }
        }

        if ($return) {
            return true;
        }

        wp_send_json_success();
    }

    



    public function wps_ic_purge_critical_css()
    {
        if (!self::wpc_verify_toolbar_nonce($_POST['wps_ic_nonce'] ?? '')) {
            wp_send_json_error('Forbidden.');
        }
        
        
        
        $click_debug = [
            'caps' => (current_user_can('manage_wpc_settings') ? 's' : '') . (current_user_can('manage_wpc_purge') ? 'p' : ''),
            'hard' => !empty($_POST['hard_purge']) ? 1 : 0,
            'nonce' => isset($_POST['wps_ic_nonce']) ? (self::wpc_verify_toolbar_nonce($_POST['wps_ic_nonce'] ?? '') ? 'ok' : 'bad') : 'absent',
        ];
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('purge-click', 'crit', '', $click_debug);
        }
        try {
            return $this->wps_ic_purge_critical_css_run($click_debug);
        } catch (\Throwable $e) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('purge-click-fatal', 'crit', '', ['msg' => substr($e->getMessage(), 0, 160), 'at' => basename($e->getFile()) . ':' . $e->getLine()]);
            }
            wp_send_json_error('Purge error: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
        }
    }

    private function wps_ic_purge_critical_css_run($click_debug = [])
    {
        if ((!current_user_can('manage_wpc_settings') && !current_user_can('manage_wpc_purge')) || !self::wpc_verify_toolbar_nonce($_POST['wps_ic_nonce'] ?? '')) {
            wp_send_json_error('Forbidden.');
        }

        $options = get_option(WPS_IC_OPTIONS);

        if (empty($options['api_key'])) {
            wp_send_json_error('API Key empty!');
        }

        
        
        
        $is_hard = !empty($_POST['hard_purge']) || apply_filters('wpc_crit_purge_hard', false);
        
        
        
        $is_nuclear = $is_hard && apply_filters('wpc_purge_nuclear', false);

        
        
        $detached = false;
        if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request')) && !apply_filters('wpc_purge_crit_sync', false)) {
            @wpc_host_call('ignore_user_abort', true);
            @wpc_host_call('set_time_limit', 120);
            status_header(200);
            header('Content-Type: application/json; charset=utf-8');
            echo wp_json_encode(['success' => true, 'data' => ['mode' => $is_hard ? 'hard-deleted:detached' : 'stale-marked:detached']]);
            wpc_finish_request();
            $detached = true;
        }

        
        global $wpdb;

        
        $options_table = $wpdb->options;

        
        
        
        do {
            $deleted_rows = $wpdb->query($wpdb->prepare("DELETE FROM $options_table WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s LIMIT 500", $wpdb->esc_like('_transient_wpc_critical_key_') . '%', $wpdb->esc_like('_transient_timeout_wpc_critical_key_') . '%', $wpdb->esc_like('wps_critical_css_') . '%'));
            if ($deleted_rows >= 500) {
                usleep(50000);
            }
        } while ($deleted_rows >= 500);

        delete_transient('wps_ic_css_cache');
        delete_option('wps_ic_modified_css_cache');
        delete_option('wps_ic_css_combined_cache');

        $cache = new wps_ic_cache_integrations();

        
        
        
        
        $purge_mode = 'hard-deleted';
        $purge_hold_prior = null;
        if (!$is_hard) {
            $purge_hold_prior = $this->wpc_crit_hold_begin();
            $marked_count = $cache::invalidateCritical('all', 'purge-critical', 'stale');
            if (function_exists('wpc_crit_purge_used_css')) {
                wpc_crit_purge_used_css('purge-critical');
            }
            if ($marked_count < 1) {
                $this->wpc_crit_hold_release($purge_hold_prior);
                $purge_hold_prior = null;
            }
            
            
            $purge_mode = ($marked_count > 0) ? 'stale-marked:' . (int) $marked_count : 'nothing-to-mark';
        } elseif (!$is_nuclear) {
            
            
            
            
            
            
            
            $deleted_dirs = $cache::invalidateCritical('all', 'remove-critical', 'wipe');
            update_option('wpc_crit_soft_purge_at', time(), false);
            
            
            
            
            
            
            if (function_exists('wpc_r2_purge_html_layers')) {
                wpc_r2_purge_html_layers('hard');
            }
            if (function_exists('wpc_delay_manifest_reset')) {
                wpc_delay_manifest_reset('crit-hard-purge');
            }
            $purge_mode = 'hard-deleted:dirs:' . (int) $deleted_dirs;
        } else {
            
            $cache::invalidateCritical('all', 'purge-nuclear', 'wipe');
            $cache::purgeCriticalFiles();
            delete_option('wpc_crit_soft_purge_at');
        }


        if ($is_nuclear) {
            $cache::purgeAll(false, true, false, false, true);


            if (function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache() && function_exists('wp_cache_flush')) {
                if (function_exists('wpc_object_cache_flush')) { wpc_object_cache_flush('purge-hard'); } else { @wp_cache_flush(); }
            }
        }


        
        
        $critGenerationOff = function_exists('wpc_crit_generation_off') && wpc_crit_generation_off('');

        if (!$critGenerationOff && function_exists('set_transient')) {
            set_transient('wpc_crit_regen_pending', 1, 10 * (defined('MINUTE_IN_SECONDS') ? MINUTE_IN_SECONDS : 60));
        }


        
        
        
        if (function_exists('wpc_crit_purge_redispatch')) {
            wpc_crit_purge_redispatch(false, $purge_hold_prior !== null ? $this->wpc_crit_hold_release_unless_accepted($purge_hold_prior) : null);
        }

        if (function_exists('wpc_warm_url_queue')) {
            wpc_warm_url_queue(home_url('/'), 'purge-critical-button');
        }

        
        
        if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
            && !wp_next_scheduled('wpc_cf_selftest')) {
            wp_schedule_single_event(time() + 90, 'wpc_cf_selftest');
        }

        
        delete_transient('wps_ic_purging_cdn');

        
        
        
        
        
        if (!$critGenerationOff && apply_filters('wpc_crit_purge_regenerates', true)) {
            $GLOBALS['wpc_critical_generate_forced'] = 1;
            if (!class_exists('wps_criticalCss')) {
                @(include_once WPS_IC_DIR . 'addons/criticalCss/criticalCss-v2.php');
            }
            if (class_exists('wps_criticalCss')) {
                try {
                    $homeCriticalCss = new wps_criticalCss();
                    $homeCriticalCss->generateCriticalCSS('home');
                } catch (\Throwable $e) {
                }
            }
            unset($GLOBALS['wpc_critical_generate_forced']);
            if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'cfPurgeAllHtml')) {
                try { wps_ic_cache::cfPurgeAllHtml(true, true); } catch (\Throwable $e) {}
            }
        }

        wpc_clear_stamp('crit', time());
        if ($detached) {
            exit; 
        }
        
        wp_send_json_success(['mode' => $purge_mode, 'cleared_at' => wpc_clear_stamp('crit'), 'label' => wpc_clear_state('crit')['label']]);
    }

    



    public function wps_ic_purge_cdn()
    {
        if ((!current_user_can('manage_wpc_settings') && !current_user_can('manage_wpc_purge')) || !self::wpc_verify_toolbar_nonce($_POST['wps_ic_nonce'] ?? '')) {
            wp_send_json_error('Forbidden.');
        }

        $oldOptions = $options = get_option(WPS_IC_OPTIONS);

        if (empty($options['api_key'])) {
            wp_send_json_error('API Key empty!');
        }

        $cdn_wait = wpc_cdn_clear_wait();
        if ($cdn_wait > 0) {
            $cdn_state = wpc_clear_state('cdn');
            wp_send_json_error([
                'message'    => 'The CDN was cleared ' . wpc_clear_ago(time() - $cdn_state['at']) . '. You can clear it again in ' . max(1, (int) ceil($cdn_wait / 60)) . ' min.',
                'throttled'  => true,
                'retry_in'   => $cdn_wait,
                'cleared_at' => $cdn_state['at'],
                'label'      => $cdn_state['label'],
            ]);
        }

        
        $cache = new wps_ic_cache_integrations();
        
        $cache::purgeAll();

        if (class_exists('wps_ic_asset_version')) { wps_ic_asset_version::reset(); }

        if (!class_exists('wps_ic_log')) {
            include_once WPS_IC_DIR . 'classes/log.class.php';
        }

        if (class_exists('wps_ic_log')) {
            $log = new wps_ic_log();
            $log->logCachePurging($oldOptions, $options, 'wps_ic_purge_cdn');
        }

        update_option(WPS_IC_OPTIONS, $options);

        delete_transient('wps_ic_css_cache');
        delete_option('wps_ic_modified_css_cache');
        delete_option('wps_ic_css_combined_cache');

        set_transient('wps_ic_purging_cdn', 'true', 30);

        


        $cdn_report = ['attempted' => false];
        if (function_exists('wpc_customer_purge')) {
            if (function_exists('set_time_limit')) {
                @wpc_host_call('set_time_limit', 60);
            }
            $purge = wpc_customer_purge('', 'all', [], 'manual_purge', true); 
            $cdn_report = [
                'attempted'   => true,
                'ok'          => !empty($purge['ok']),
                'duration_ms' => isset($purge['duration_ms']) ? (int) $purge['duration_ms'] : 0,
                'layers'      => isset($purge['layers']) ? $purge['layers'] : [],
            ];
        }


        if (method_exists(__CLASS__, 'wpc_fleet_frontend_purge')) {


            self::wpc_fleet_frontend_purge('manual purge button', function_exists('wpc_customer_purge'));
        }


        self::wpc_requests()->GET(
            WPS_IC_KEYSURL,
            ['action' => 'cdn_purge', 'apikey' => $options['api_key']],
            ['timeout' => 1, 'blocking' => false, 'sslverify' => wpc_service_sslverify(WPS_IC_KEYSURL), 'user-agent' => WPS_IC_API_USERAGENT]
        );

        delete_transient('wps_ic_purging_cdn');

        
        

        wpc_clear_stamp('cdn', time());
        $cdn_state = wpc_clear_state('cdn');

        wp_send_json_success([
            'local'      => true,
            'cdn'        => $cdn_report,
            'cleared_at' => $cdn_state['at'],
            'label'      => $cdn_state['label'],
            'retry_in'   => $cdn_state['wait'],
        ]);
    }

    



    public function wps_ic_purge_local_variants()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }
        $imageID = (int) ($_POST['attachment_id'] ?? 0);
        if (!$imageID || get_post_type($imageID) !== 'attachment') {
            wp_send_json_error('invalid_image');
        }
        $removed = wps_ic_image_variants::delete_twins($imageID, 'purge');
        if ($removed > 0 && function_exists('wpc_v2_purge_html_for_attachment')) {
            wpc_v2_purge_html_for_attachment($imageID, 'purge-local-variants', 'hard');
        }
        if (function_exists('wpc_purge_variants_for_image')) {
            wpc_purge_variants_for_image($imageID);
        }
        wp_send_json_success(['removed' => $removed]);
    }

    public function wps_ic_exclude_live()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        global $wps_ic;

        $output = '';
        $action = sanitize_text_field($_POST['do_action']);
        $attachment_id = sanitize_text_field($_POST['attachment_id']);
        $filedata = get_attached_file($attachment_id);
        $basename = sanitize_title(basename($filedata));
        $exclude_list = get_option('wps_ic_exclude_list');

        if (!$exclude_list) {
            $exclude_list = [];
        }

        $exclude = get_post_meta($attachment_id, 'wps_ic_exclude_live', true);

        $filedata = get_attached_file($attachment_id);

        
        $filesize = filesize($filedata);
        $wpScaledFilesize = wps_ic_format_bytes($filesize, null, null, false);

        
        $originalFilepath = wp_get_original_image_path($attachment_id);
        $originalFilesize = filesize($originalFilepath);
        $filesize = wps_ic_format_bytes($originalFilesize, null, null, false);

        if ($action == 'exclude') {
            $exclude_list[$attachment_id] = $basename;
            update_post_meta($attachment_id, 'wps_ic_exclude_live', 'true');
        } else {
            unset($exclude_list[$attachment_id]);
            delete_post_meta($attachment_id, 'wps_ic_exclude_live');
        }

        update_option('wps_ic_exclude_list', $exclude_list);

        
        $output = $wps_ic->media_library->compress_details($attachment_id);
        wp_send_json_success(['html' => $output]);
    }

    



    public function wps_ic_simple_exclude_image()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        global $wps_ic;
        $wps_ic = new wps_ic_compress();
        $wps_ic->simple_exclude($_POST, 'html');
    }

    


    public function wps_ic_api_mu_connect()
    {
        global $wps_ic;

        
        $sites = get_sites();

        
        $apikey = sanitize_text_field($_POST['apikey']);
        $affiliate_code = get_option('wps_ic_affiliate_code');

        if ($sites && is_multisite()) {
            $error = false;

            foreach ($sites as $key => $site) {

                $call = self::wpc_requests()->GET(WPS_IC_KEYSURL, ['action' => 'connect', 'apikey' => $apikey, 'site' => urlencode($site->domain . $site->path), 'affiliate_code' => $affiliate_code]);

                if (!empty($call)) {

                    if ($call->success && $call->data->api_key != '' && $call->data->response_key != '') {
                        $options = new wps_ic_options();
                        $options->set_option('api_key', $call->data->api_key);
                        $options->set_option('response_key', $call->data->response_key);
                        $options->set_option('orp', $call->data->orp);

                        $settings = get_option(WPS_IC_SETTINGS);

                        $sizes = get_intermediate_image_sizes();
                        foreach ($sizes as $key => $value) {
                            $settings['thumbnails'][$value] = 1;
                        }

                        update_option(WPS_IC_SETTINGS, $settings);
                    }
                } else {
                    $error = true;
                }
            }

            if ($error) {
                wp_send_json_error();
            } else {
                wp_send_json_success();
            }
        }

        wp_send_json_error('0');
    }


    


    public function wps_lite_connect()
    {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'wpc_live_connect')) {
            wp_send_json_error('Forbidden.');
        }
        $connect = new wps_ic_connect();
        $call = $connect->connectLite();
    }

    
    public function wpc_claim()
    {
        $nonce = isset($_POST['nonce']) ? (string) $_POST['nonce'] : '';
        if (!current_user_can('manage_wpc_settings') || (!wp_verify_nonce($nonce, 'wps_ic_nonce_action') && !wp_verify_nonce($nonce, 'wpc_live_connect'))) {
            wp_send_json_error(['msg' => 'Forbidden.']);
        }
        $r = wps_ic_plan::claim(isset($_POST['value']) ? wp_unslash((string) $_POST['value']) : '');
        if (isset($r['state']) && $r['state'] === 'error') {
            wp_send_json_error($r);
        }
        wp_send_json_success($r);
    }

    public function wpc_claim_status()
    {
        $nonce = isset($_POST['nonce']) ? (string) $_POST['nonce'] : '';
        if (!current_user_can('manage_wpc_settings') || (!wp_verify_nonce($nonce, 'wps_ic_nonce_action') && !wp_verify_nonce($nonce, 'wpc_live_connect'))) {
            wp_send_json_error(['msg' => 'Forbidden.']);
        }
        wp_send_json_success(wps_ic_plan::status());
    }


    public function wpsRemoveFont()
    {
        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $fontId = sanitize_text_field($_POST['fontId']);

        if ($this->isAgencyPortal()) {
            global $api;
            $apikey = sanitize_text_field($_POST['apikey'] ?? '');
            if (!empty($apikey) && !empty($api) && !empty($api::$comms)) {
                $api::$comms->sendSiteRemoveFont($apikey, $fontId);
            }
            wp_send_json_success();
        }

        $font = new wps_ic_fonts();
        $font->removeFont($fontId);

        wp_send_json_success();
    }


    public function wpsScanFonts()
    {
        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $url = sanitize_url($_POST['scanUrl']);
        if (empty($url)) {
            wp_send_json_error('No URL provided.');
        }

        if ($this->isAgencyPortal()) {
            global $api;
            $apikey = sanitize_text_field($_POST['apikey'] ?? '');
            if (!empty($apikey) && !empty($api) && !empty($api::$comms)) {
                $api::$comms->sendSiteScanFonts($apikey, $url);
            }
            wp_send_json_success(['found' => false]);
        }

        $fonts = new wps_ic_fonts();
        $scan = $fonts->scanAndLocalize($url);
        if ($scan['failed'] !== '') {
            wp_send_json_error($scan, in_array($scan['failed'], ['no-url', 'foreign-host'], true) ? 400 : 502);
        }

        wp_send_json_success(['found' => $scan['found']]);
    }


    public function wpsPurgeFontCache()
    {
        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        if ($this->isAgencyPortal()) {
            global $api;
            $apikey = sanitize_text_field($_POST['apikey'] ?? '');
            if (!empty($apikey) && !empty($api) && !empty($api::$comms)) {
                $api::$comms->sendSitePurgeFontCache($apikey);
            }
            wp_send_json_success();
        }

        $fonts = new wps_ic_fonts();
        $scan = $fonts->scanAndLocalize(home_url(), true);
        if ($scan['failed'] !== '') {
            wp_send_json_error($scan, 502);
        }

        wp_send_json_success(['found' => $scan['found']]);
    }

    public function wpsChangeGui()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $view = sanitize_text_field($_POST['view']);
        update_option(WPS_IC_GUI, $view);
        update_option('wpsShowAdvanced', 'true');
        wp_send_json_success();
    }


    


    public function wps_ic_live_connect()
    {
        if (!is_string($_POST['nonce'] ?? null) || !wp_verify_nonce($_POST['nonce'], 'wpc_live_connect')) {
            wp_send_json_error('Forbidden.');
        }
        $connect = new wps_ic_connect();
        $call = $connect->connect();
    }

    


    public function wps_ic_deauthorize_api()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        global $wps_ic;

        
        $site = site_url();
        $options = new wps_ic_options();
        $apikey = $options->get_option('api_key');

        
        self::wpc_requests()->GET(WPS_IC_KEYSURL, ['action' => 'disconnect', 'apikey' => $apikey, 'site' => urlencode($site)]);

        $options->set_option('api_key', '');
        $options->set_option('response_key', '');
        $options->set_option('orp', '');
    }

    


    public function wps_ic_media_library_heartbeat()
    {
        self::wpc_require_ajax_nonce();
        self::wpc_require_media_action_capability();
        global $wps_ic, $wpdb;
        $html = [];

        
        
        $hb_request_arrival_t = isset($_SERVER['REQUEST_TIME_FLOAT'])
            ? (float) $_SERVER['REQUEST_TIME_FLOAT']
            : microtime(true);


        $active = [];
        $entries = $_POST['active'] ?? [];
        foreach (is_array($entries) ? $entries : [] as $entry) {
            $id = is_array($entry) ? ($entry['id'] ?? 0) : $entry;
            $id = is_scalar($id) ? (int) $id : 0;
            if ($id > 0 && !isset($active[$id]) && current_user_can('edit_post', $id)) {
                $active[$id] = $id;
                if (count($active) >= 50) break;
            }
        }
        foreach ($active as $id) {
            self::wpc_v2_stale_compress_watchdog($id);
        }
        if (!$active) {
            
            $like_fast = $wpdb->esc_like('_transient_wps_ic_heartbeat_') . '%';
            $any_hb = $wpdb->get_var($wpdb->prepare(
                "SELECT option_id FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 1",
                $like_fast
            ));
            if (!$any_hb) {
                if (function_exists('wpc_v2_telemetry_record')) {
                    $hb_ms_fast = (int) round((microtime(true) - $hb_request_arrival_t) * 1000);
                    wpc_v2_telemetry_record('heartbeat', $hb_ms_fast, [
                        'active_count' => 0,
                        'image_count'  => 0,
                        'fast_path'    => true,
                    ]);
                }
                wp_send_json_error();
            }
        }

        $like = $wpdb->esc_like('_transient_wps_ic_heartbeat_') . '%';

        $heartbeatData = $wpdb->get_results($wpdb->prepare("SELECT *
         FROM {$wpdb->options}
         WHERE option_name LIKE %s", $like));

        if ($heartbeatData) {
            foreach ($heartbeatData as $transient) {
                $data = @unserialize($transient->option_value, ['allowed_classes' => false]);
                if (!is_array($data) || !is_numeric($data['imageID'] ?? null)) continue;
                $imageID = (int) $data['imageID'];
                if ($imageID <= 0 || !current_user_can('edit_post', $imageID)) continue;
                $status = $data['status'] ?? '';

                if ($status === 'compressed') {
                    $html_str = $wps_ic->media_library->compress_details($imageID);
                    $is_compressed_render = (strpos($html_str, 'wpc-ml-card--compressed') !== false);

                    if (!$is_compressed_render) {
                        delete_transient('wps_ic_heartbeat_' . $imageID);
                        continue;
                    }

                    $event = $data['event'] ?? null;
                    $html[$imageID] = [
                        'html'            => $html_str,
                        'status'          => 'compressed',
                        'event'           => $event,
                        'bg_variant_fmt'  => $data['bg_variant_fmt']  ?? null,
                        'bg_variant_size' => $data['bg_variant_size'] ?? null,
                    ];
                    delete_transient('wps_ic_compress_' . $imageID);
                    delete_transient('wps_ic_heartbeat_' . $imageID);
                } elseif ($status === 'restored') {
                    $html[$imageID] = ['html' => $wps_ic->media_library->compress_details($imageID), 'status' => 'restored'];
                    delete_transient('wps_ic_compress_' . $imageID);
                    delete_transient('wps_ic_heartbeat_' . $imageID);
                }
            }
        }


        if (!empty($active)) {
            foreach ($active as $imageID) {
                $aug = $this->wpc_compute_heartbeat_payload($imageID);
                if (empty($aug)) continue;
                if (isset($html[$imageID])) {


                    foreach (['chip', 'savings_pct', 'recent', 'warming'] as $k) {
                        if (isset($aug[$k])) $html[$imageID][$k] = $aug[$k];
                    }
                } else {


                    $html[$imageID] = $aug;
                }
            }
        }


        if (function_exists('wpc_v2_telemetry_record')) {
            $hb_ms = (int) round((microtime(true) - $hb_request_arrival_t) * 1000);
            wpc_v2_telemetry_record('heartbeat', $hb_ms, [
                'active_count' => count($active),
                'image_count'  => count($html),
            ]);
        }


        if (function_exists('wpc_v2_journal_dir') && function_exists('wpc_v2_journal_drain_run')) {
            $hb_journal_dir = wpc_v2_journal_dir();
            if ($hb_journal_dir !== '' && is_dir($hb_journal_dir)) {
                $hb_has_files = false;
                if ($hb_dh = @opendir($hb_journal_dir)) {
                    while (($hb_f = readdir($hb_dh)) !== false) {
                        if (substr($hb_f, -6) === '.jsonl') { $hb_has_files = true; break; }
                    }
                    closedir($hb_dh);
                }
                if ($hb_has_files) {


                    wpc_v2_journal_drain_run();
                }
            }
        }

        if (empty($html)) {
            wp_send_json_error();
        }

        wp_send_json_success(['html' => $html]);
    }


    private function wpc_compute_heartbeat_payload($imageID)
    {
        if ($imageID <= 0) return [];
        
        
        $post_type = get_post_type($imageID);
        if ($post_type !== 'attachment') return [];

        wp_cache_delete($imageID, 'post_meta');
        $variants  = get_post_meta($imageID, 'ic_local_variants', true);
        $ic        = get_post_meta($imageID, 'ic_compressing', true);
        $status    = (is_array($ic) && !empty($ic['status'])) ? (string) $ic['status'] : 'optimizing';
        $announced = get_transient('wpc_v2_announced_' . $imageID);
        if (!is_array($announced)) $announced = [];

        $count = 0; $jpeg = 0; $webp = 0; $avif = 0;
        $recent = [];

        if (is_array($variants)) {
            foreach ($variants as $vkey => $ventry) {
                if (!empty($ventry['bg_no_improvement'])) continue;
                if (empty($ventry['size'])) continue;
                $count++;
                if (strpos((string) $vkey, '-avif') !== false)      { $avif++; $fmt = 'AVIF'; }
                elseif (strpos((string) $vkey, '-webp') !== false)  { $webp++; $fmt = 'WEBP'; }
                else                                                 { $jpeg++; $fmt = 'JPEG'; }

                if (!empty($ventry['bg_upgraded_ms'])) {
                    $ts = (int) $ventry['bg_upgraded_ms'];
                } else {
                    $ts = isset($ventry['bg_upgraded']) ? ((int) $ventry['bg_upgraded']) * 1000 : 0;
                }
                if (isset($announced[$vkey]['announced_ms'])) {
                    $ts = (int) $announced[$vkey]['announced_ms'];
                }

                $size_label = (string) $vkey;
                foreach (['-avif', '-webp', '-jpeg', '-jpg', '-png'] as $suffix) {
                    if (substr($size_label, -strlen($suffix)) === $suffix) {
                        $size_label = substr($size_label, 0, -strlen($suffix));
                        break;
                    }
                }
                $recent[] = [
                    'fmt'       => $fmt,
                    'size'      => ucfirst(str_replace(['_', '-'], ' ', $size_label)),
                    'ts'        => $ts,
                    'savings'   => isset($ventry['savings']) ? (int) $ventry['savings'] : 0,
                    'is_parent' => ($size_label === 'original'),
                ];
            }
        }


        
        
        if ($status === 'compressed' && !empty($announced)) {
            foreach ($announced as $vkey => $aentry) {
                if (isset($variants[$vkey])) continue;
                if (!empty($aentry['noImprovement'])) continue;
                $ts = isset($aentry['announced_ms']) ? (int) $aentry['announced_ms'] : 0;
                if ($ts <= 0) continue;
                $fmt_lower = isset($aentry['format']) ? (string) $aentry['format'] : '';
                if ($fmt_lower === 'jpg') $fmt_lower = 'jpeg';
                $fmt_up = strtoupper($fmt_lower);
                $size_label = isset($aentry['sizeLabel']) ? (string) $aentry['sizeLabel'] : '';
                foreach (['-avif', '-webp', '-jpeg', '-jpg', '-png'] as $suffix) {
                    if (substr($size_label, -strlen($suffix)) === $suffix) {
                        $size_label = substr($size_label, 0, -strlen($suffix));
                        break;
                    }
                }
                if ($size_label === '' || $fmt_up === '') continue;
                $recent[] = [
                    'fmt'       => $fmt_up,
                    'size'      => ucfirst(str_replace(['_', '-'], ' ', $size_label)),
                    'ts'        => $ts,
                    'savings'   => isset($aentry['savings']) ? (int) $aentry['savings'] : 0,
                    'is_parent' => ($size_label === 'original'),
                ];
            }
        }

        
        usort($recent, function ($a, $b) { return $a['ts'] - $b['ts']; });

        $ic_savings  = get_post_meta($imageID, 'ic_savings', true);
        $savings_pct = is_numeric($ic_savings) ? (float) $ic_savings : 0.0;
        $warming     = (bool) get_transient('wpc_v2_warming_' . $imageID);

        $payload = [
            'status'      => $status,
            'chip'        => ['count' => $count, 'jpeg' => $jpeg, 'webp' => $webp, 'avif' => $avif],
            'savings_pct' => $savings_pct,
            'recent'      => $recent,
            'warming'     => $warming,
        ];


        if ($status === 'compressed') {
            global $wps_ic;
            if (isset($wps_ic) && isset($wps_ic->media_library)
                && method_exists($wps_ic->media_library, 'compress_details')) {
                $payload['html'] = $wps_ic->media_library->compress_details($imageID);
            }
        }

        return $payload;
    }

    public function wps_ic_bulkRestoreHeartbeat()
    {
        self::wpc_require_ajax_nonce();
        self::wpc_require_bulk_capability();
        $isDone = get_transient('wps_ic_bulk_done');
        $parsedImages = get_option('wps_ic_parsed_images');
        $bulkStatus = get_option('wps_ic_BulkStatus');

        $bulkProcess = get_option('wps_ic_bulk_process');
        if ($bulkProcess && $bulkProcess['status'] != 'restoring') {
            wp_send_json_error(['msg' => 'bulk-process-failed']);
        }
        
        

        if ($bulkProcess && !$isDone && function_exists('wpc_bulk_heartbeat_touch')) {
            wpc_bulk_heartbeat_touch();
        }


        if (!$isDone) {
            $wd_queue = get_transient('wps_ic_restore_queue');
            $wd_tick  = (int) get_option('wpc_bulk_restore_last_tick', 0);
            $wd_fired = (int) get_option('wpc_bulk_restore_wd_fired', 0);
            if (!empty($wd_queue['queue']) && $wd_tick && (time() - $wd_tick) > 12 && (time() - $wd_fired) > 10) {
                update_option('wpc_bulk_restore_wd_fired', time(), false);
                $this->wpc_arm_restore_slice_on_shutdown();
                error_log('[WPC Bulk Restore] WATCHDOG: no progress for ' . (time() - $wd_tick) . 's with '
                    . count($wd_queue['queue']) . ' queued — re-firing drain loopback');
                if (method_exists($this, 'wpc_bulk_v2_restore_fire_loopback')) {
                    self::wpc_bulk_v2_restore_fire_loopback();
                }
            }
        }


        if ($isDone) {
            $output = [];
            $bulkStatus = get_option('wps_ic_BulkStatus');
            $imagesInRestoreQueue = !empty($bulkStatus['foundImageCount']) ? $bulkStatus['foundImageCount'] : 0;
            $imagesRestored = !empty($bulkStatus['restoredImageCount']) ? $bulkStatus['restoredImageCount'] : 0;
            $progressBar = ($imagesInRestoreQueue > 0) ? round(($imagesRestored / $imagesInRestoreQueue) * 100) : 100;

            $output['status'] = 'done';
            $output['finished'] = $imagesRestored;
            $output['total'] = $imagesInRestoreQueue;
            $output['progress'] = $progressBar;


            $bytes_restored_done = 0;
            $finished_stamps = [];
            if (is_array($parsedImages)) {
                foreach ($parsedImages as $pid => $meta) {
                    if ($pid === 'total') continue;
                    if (isset($meta['bytes'])) {
                        $bytes_restored_done += (int) $meta['bytes'];
                    } else {
                        $p = function_exists('wp_get_original_image_path') ? wp_get_original_image_path($pid) : get_attached_file($pid);
                        $b = ($p && file_exists($p)) ? (int) @filesize($p) : 0;
                        $bytes_restored_done += $b;
                    }
                    if (!empty($meta['restored_at'])) $finished_stamps[] = (int) $meta['restored_at'];
                }
            }
            $started_ms_done = (int) get_option('wpc_bulk_restore_started_ms', 0);


            $done_ms_done = (int) get_option('wpc_bulk_restore_done_ms', 0);
            if ($done_ms_done <= 0) {
                $done_ms_done = (int) round(microtime(true) * 1000);
                update_option('wpc_bulk_restore_done_ms', $done_ms_done, false);
            }
            $elapsed_done    = ($started_ms_done > 0 && $done_ms_done > $started_ms_done)
                ? (int) round(($done_ms_done - $started_ms_done) / 1000)
                : 0;
            $avg_done = null;
            if (count($finished_stamps) >= 2) {
                sort($finished_stamps);
                $tail_done = array_slice($finished_stamps, -5);
                $avg_done  = round((end($tail_done) - reset($tail_done)) / max(1, count($tail_done) - 1), 1);
            } elseif ($imagesRestored > 0 && $elapsed_done > 0) {
                $avg_done = round($elapsed_done / $imagesRestored, 1);
            }
            $output['bytes_restored']       = $bytes_restored_done;
            $output['bytes_restored_h']     = $bytes_restored_done > 0
                ? wps_ic_format_bytes($bytes_restored_done, null, null, false)
                : '';
            $output['elapsed_seconds']      = $elapsed_done;
            $output['avg_seconds_per_image']= $avg_done;


            if (function_exists('wpc_chain_next_pending_regen')) {
                wpc_chain_next_pending_regen(0);
            }

            wp_send_json_success($output);
        }

        
        $imagesInRestoreQueue = !empty($bulkStatus['foundImageCount']) ? $bulkStatus['foundImageCount'] : 0;
        $imagesRestored = !empty($bulkStatus['restoredImageCount']) ? $bulkStatus['restoredImageCount'] : 0;


        
        if (empty($parsedImages)) {
            wp_send_json_success(['status' => 'parsing', 'message' => 'We have found ' . $imagesInRestoreQueue . ($imagesInRestoreQueue == 1 ? ' image' : ' images') . ' to restore...']);
        }

        $progressBar = ($imagesInRestoreQueue > 0) ? round(($imagesRestored / $imagesInRestoreQueue) * 100) : 0;

        
        if ($progressBar == 0) {
            $progressBar = 3;
        }

        
        $onlyImages = $parsedImages;
        unset($onlyImages['total']);

        $lastID = null;
        if (!empty($onlyImages)) {
            $lastID = array_key_last($onlyImages);
        }

        
        if ($lastID === null) {
            wp_send_json_success(['status' => 'parsing', 'message' => 'Restoring images...', 'finished' => $imagesRestored, 'total' => $imagesInRestoreQueue, 'progress' => $progressBar]);
        }

        $lastProgress = isset($_POST['lastProgress']) ? $_POST['lastProgress'] : 0;

        
        
        $currentThumb = wp_get_attachment_url($lastID);
        $currentFile  = get_attached_file($lastID);
        $currentPath  = function_exists('wp_get_original_image_path') ? wp_get_original_image_path($lastID) : $currentFile;
        $currentSize  = ($currentPath && file_exists($currentPath)) ? @filesize($currentPath) : 0;


        $bytes_restored = 0;
        foreach ($parsedImages as $pid => $meta) {
            if ($pid === 'total') continue;
            if (isset($meta['bytes'])) {
                $bytes_restored += (int) $meta['bytes'];
                continue;
            }
            
            $p = function_exists('wp_get_original_image_path') ? wp_get_original_image_path($pid) : get_attached_file($pid);
            $b = ($p && file_exists($p)) ? (int) @filesize($p) : 0;
            $parsedImages[$pid]['bytes'] = $b;
            $bytes_restored += $b;
        }
        if (count($parsedImages) > 1) {
            
            update_option('wps_ic_parsed_images', $parsedImages, false);
        }

        
        
        $eta_seconds = null;
        $recent_stamps = [];
        foreach ($parsedImages as $pid => $meta) {
            if ($pid === 'total') continue;
            if (!empty($meta['restored_at'])) $recent_stamps[] = (int) $meta['restored_at'];
        }
        if (count($recent_stamps) >= 2) {
            sort($recent_stamps);
            $tail = array_slice($recent_stamps, -5);
            $avg  = (end($tail) - reset($tail)) / max(1, count($tail) - 1);
            $remaining = max(0, $imagesInRestoreQueue - $imagesRestored);
            if ($avg > 0 && $remaining > 0) $eta_seconds = (int) round($avg * $remaining);
        }

        $output = [];
        $output['status']        = 'working';
        $output['parsedImages']  = $parsedImages;
        
        
        $output['html']          = $this->bulkRestoreHtml($lastID, $lastProgress);
        $output['finished']      = $imagesRestored;
        $output['total']         = $imagesInRestoreQueue;
        $output['progress']      = $progressBar;
        $output['parsedImage']   = isset($parsedImages[$lastID]) ? $parsedImages[$lastID] : [];

        
        $output['driver']        = 'v2';
        $output['current']       = [
            'id'    => (int) $lastID,
            'name'  => $currentThumb ? basename($currentThumb) : ('Image #' . (int) $lastID),
            'size'  => $currentSize,
            'size_h'=> $currentSize > 0 ? wps_ic_format_bytes($currentSize, null, null, false) : '',
            'url'   => (string) $currentThumb,
        ];
        $output['eta_seconds']      = $eta_seconds;
        
        $started_ms = (int) get_option('wpc_bulk_restore_started_ms', 0);
        $output['elapsed_seconds'] = $started_ms > 0
            ? (int) round((microtime(true) * 1000 - $started_ms) / 1000)
            : 0;

        
        
        $output['bytes_restored']   = (int) $bytes_restored;
        $output['bytes_restored_h'] = $bytes_restored > 0
            ? wps_ic_format_bytes($bytes_restored, null, null, false)
            : '';


        $avg_seconds = null;
        if (count($recent_stamps) >= 2) {
            sort($recent_stamps);
            $tail = array_slice($recent_stamps, -5);
            $avg_seconds = round((end($tail) - reset($tail)) / max(1, count($tail) - 1), 1);
        } elseif ($imagesRestored > 0 && $output['elapsed_seconds'] > 0) {
            $avg_seconds = round($output['elapsed_seconds'] / $imagesRestored, 1);
        }
        $output['avg_seconds_per_image'] = $avg_seconds;


        $file_started = null;
        if (!empty($recent_stamps)) {
            $file_started = max($recent_stamps);
        }
        $output['file_elapsed_seconds'] = $file_started ? max(0, time() - (int) $file_started) : 0;


        $recent_titles = [];
        $recent_ids = array_keys($parsedImages);
        $recent_ids = array_filter($recent_ids, function($k) { return $k !== 'total'; });
        $recent_ids = array_slice(array_reverse($recent_ids), 0, 8);
        foreach ($recent_ids as $rid) {
            $rid = (int) $rid;
            $url   = wp_get_attachment_url($rid);
            $thumb = (string) wp_get_attachment_image_url($rid, 'thumbnail');
            if (!$thumb) $thumb = (string) wp_get_attachment_image_url($rid, 'medium');
            if (!$thumb && $url) $thumb = $url;
            $bytes = isset($parsedImages[$rid]['bytes']) ? (int) $parsedImages[$rid]['bytes'] : 0;
            $stamp = isset($parsedImages[$rid]['restored_at']) ? (int) $parsedImages[$rid]['restored_at'] : 0;

            $mode = (string) get_post_meta($rid, 'wpc_backup_mode', true);
            $source = 'auto';
            if ($mode && in_array($mode, ['local', 'local-cloud', 'full', 'originals'], true)) {
                $source = 'local';
            } elseif (get_post_meta($rid, 'wpc_backup_path', true)) {
                $source = 'local';
            } elseif (get_post_meta($rid, 'ic_backup_images', true)) {
                $source = 'local';
            }

            $recent_titles[] = [
                'id'      => $rid,
                'name'    => $url ? basename($url) : ('Image #' . $rid),
                'thumb'   => $thumb,
                'bytes'   => $bytes,
                'bytes_h' => $bytes > 0 ? wps_ic_format_bytes($bytes, null, null, false) : '',
                'source'  => $source,
                'ms'      => $stamp * 1000,
            ];
        }
        $output['recent'] = $recent_titles;


        $queue_t = get_transient('wps_ic_restore_queue');
        $queue   = (is_array($queue_t) && !empty($queue_t['queue'])) ? $queue_t['queue'] : [];
        $done_ids = array_flip(array_filter($recent_ids, function ($k) { return $k !== 'total'; }));
        
        $done_ids[(int) $lastID] = true;
        foreach (array_keys($parsedImages) as $pid) {
            if ($pid === 'total') continue;
            $done_ids[(int) $pid] = true;
        }
        $up_next = [];
        foreach ($queue as $qid) {
            $qid = (int) $qid;
            if (isset($done_ids[$qid])) continue;
            $url = wp_get_attachment_url($qid);
            $up_next[] = [
                'id'   => $qid,
                'name' => $url ? basename($url) : ('Image #' . $qid),
            ];
            if (count($up_next) >= 4) break;
        }
        $output['up_next'] = $up_next;

        if ($imagesRestored >= $imagesInRestoreQueue) {
            delete_option('wps_ic_bulk_process');
            set_transient('wps_ic_bulk_done', true, 60);
            $output['status'] = 'done';
        }

        wp_send_json_success($output);
    }

    public function bulkRestoreHtml($imageID, $lastProgress = '')
    {
        


        
        

        $thumbUrl = wp_get_attachment_url($imageID);
        if (empty($thumbUrl)) $thumbUrl = '';
        $image_full_filename = $thumbUrl ? basename($thumbUrl) : ('Image #' . (int) $imageID);

        $originalPath = function_exists('wp_get_original_image_path') ? wp_get_original_image_path($imageID) : '';
        $original_filesize = ($originalPath && file_exists($originalPath)) ? @filesize($originalPath) : 0;
        $sizeDisplay = $original_filesize > 0 ? wps_ic_format_bytes($original_filesize, null, null, false) : 'Restoring…';

        $bulkStatus    = get_option('wps_ic_BulkStatus');
        $restoredCount = !empty($bulkStatus['restoredImageCount']) ? (int) $bulkStatus['restoredImageCount'] : 0;
        $totalCount    = !empty($bulkStatus['foundImageCount']) ? (int) $bulkStatus['foundImageCount'] : 0;
        $pct = ($totalCount > 0) ? min(100, (int) round(100 * $restoredCount / $totalCount)) : 0;

        $output  = '<div class="wps-ic-bulk-html-wrapper">';
        $output .= '<div class="wpc-restore-card">';
        $output .=   '<div class="wpc-restore-card-body">';

        
        $output .=     '<div class="wpc-restore-thumb">';
        if ($thumbUrl) {
            $output .= '<div class="wpc-restore-thumb-img" style="background-image:url(' . esc_url($thumbUrl) . ');"></div>';
        } else {
            $output .= '<div class="wpc-restore-thumb-img wpc-restore-thumb-empty">';
            $output .=   '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>';
            $output .= '</div>';
        }
        $output .=     '</div>';

        
        $output .=     '<div class="wpc-restore-meta">';
        $output .=       '<div class="wpc-chip-row">';
        $output .=         '<span class="wpc-chip wpc-chip-success">&#10003; ' . esc_html__('Restored', WPS_IC_TEXTDOMAIN) . '</span>';
        $output .=         '<span class="wpc-chip wpc-chip-ghost">' . esc_html($sizeDisplay) . '</span>';
        $output .=       '</div>';
        $output .=       '<h3 class="wpc-restore-filename" title="' . esc_attr($image_full_filename) . '">' . esc_html($image_full_filename) . '</h3>';
        $output .=     '</div>';

        
        $output .=     '<div class="wpc-restore-counter bulk-restore-status-top-right">';
        $output .=       '<h3 class="wpc-counter-main">' . $restoredCount . '<span class="wpc-counter-divider">/</span>' . $totalCount . '</h3>';
        $output .=       '<div class="wpc-counter-label">' . esc_html__('Images Restored', WPS_IC_TEXTDOMAIN) . '</div>';
        $output .=       '<span class="wpc-percent-badge">' . $pct . '% ' . esc_html__('complete', WPS_IC_TEXTDOMAIN) . '</span>';
        $output .=     '</div>';

        $output .=   '</div>'; 

        
        $output .=   '<div class="wpc-restore-progress-track bulk-status-progress-bar">';
        $output .=     '<div class="wpc-restore-progress-fill progress-bar-inner" style="width:' . $pct . '%;"></div>';
        $output .=   '</div>';

        $output .= '</div>'; 
        $output .= '</div>'; 

        return $output;
    }

    public function wps_ic_bulkCompressHeartbeat()
    {
        self::wpc_require_ajax_nonce();
        self::wpc_require_bulk_capability();


        $bulkRunning = get_option('wps_ic_bulk_process');


        if (empty($bulkRunning)) {


            $final_sess = get_transient('wpc_bulk_session_ids') ?: [];
            $f_orig = 0; $f_now = 0; $f_variants = 0;
            
            $f_pct_sum = 0.0; $f_pct_n = 0;
            if (is_array($final_sess)) {
                foreach ($final_sess as $fid) {
                    $fid = (int) $fid;
                    if ($fid <= 0) continue;
                    wp_cache_delete($fid, 'post_meta');
                    $fv = get_post_meta($fid, 'ic_local_variants', true);
                    if (!is_array($fv)) continue;
                    $img_o = 0; $img_n = 0;
                    foreach ($fv as $vv) {
                        if (!is_array($vv)) continue;
                        $f_variants++;
                        $img_o += (int) ($vv['originalSize'] ?? 0);
                        $img_n += (int) ($vv['size'] ?? 0);
                    }
                    $f_orig += $img_o;
                    $f_now  += $img_n;
                    if ($img_o > 0) {
                        $f_pct_sum += (100.0 * max(0, $img_o - $img_n) / $img_o);
                        $f_pct_n++;
                    }
                }
            }
            $f_saved   = max(0, $f_orig - $f_now);
            $f_pct     = $f_orig > 0 ? round(100 * $f_saved / $f_orig, 1) : 0;
            $f_pct_avg = $f_pct_n > 0 ? round($f_pct_sum / $f_pct_n, 1) : 0;
            
            
            
            
            $completion = self::wpc_bulk_completion_json();
            $run = self::wpc_bulk_run_json();
            wp_send_json_success([
                'driver'          => 'v2',
                'status'          => ($run && $run['ended']) ? 'done' : 'stopped',
                'running'         => false,
                'total'           => $run ? (int) $run['total'] : 0,
                'processed'       => $run ? (int) $run['landed'] : 0,
                'dispatched'      => $run ? (int) $run['dispatched'] : 0,
                'refused'         => $run ? $run['refused'] : [],
                'missing'         => wps_ic_image_library::counts()['missing'],
                'ledger'          => $run,
                'completion'      => $completion,
                'pending_drain'   => 0,
                'queue_empty'     => true,
                'cumulative_orig' => $f_orig,
                'cumulative_now'  => $f_now,
                'bytes_saved'     => $f_saved,
                'savings_pct'     => $f_pct,
                'savings_pct_avg' => $f_pct_avg,
                'variants_total'  => $f_variants,
                'active'          => [],
                'completed'       => [],
                'new_variants'    => [],
            ]);
        }

        $this->bulkCompressHeartbeat_v2($bulkRunning);
    }


    protected function bulkCompressHeartbeat_v2($bulkRunning)
    {


        $_wpc_hb_start_t = microtime(true);
        $session_ids = get_transient('wpc_bulk_session_ids') ?: [];
        $queue_data  = self::wpc_bulk_queue_read() ?: ['queue' => [], 'total_images' => 0];
        $total       = (int) ($queue_data['total_images'] ?? (count($session_ids) + count($queue_data['queue'])));

        $cumulative_orig = 0;
        $cumulative_now  = 0;
        $variants_total  = 0;


        $img_pct_sum = 0.0;
        $img_pct_n   = 0;
        $active    = [];
        $completed = [];


        $pending_drain_in_completed = 0;


        $cache_key = 'wpc_bulk_completed_cache';
        $completed_cache = get_transient($cache_key);
        if (!is_array($completed_cache)) $completed_cache = [];
        $cache_dirty = false;

        foreach ($session_ids as $id) {
            $id = (int) $id;


            if (isset($completed_cache[$id])) {
                $c = $completed_cache[$id];
                $cached_full = isset($c['expected']) && isset($c['variants'])
                    && (int) $c['expected'] > 0
                    && (int) $c['variants'] >= (int) $c['expected'];
                if ($cached_full) {
                    $completed[]      = $c['entry'];
                    $cumulative_orig += (int) $c['orig'];
                    $cumulative_now  += (int) $c['now'];
                    $variants_total  += (int) $c['variants'];
                    $c_orig = (int) $c['orig'];
                    $c_now  = (int) $c['now'];
                    if ($c_orig > 0) {
                        $img_pct_sum += (100.0 * max(0, $c_orig - $c_now) / $c_orig);
                        $img_pct_n++;
                    }
                    continue;
                }
                
                
                unset($completed_cache[$id]);
                $cache_dirty = true;
            }


            wp_cache_delete($id, 'post_meta');
            $variants = get_post_meta($id, 'ic_local_variants', true);
            if (!is_array($variants)) $variants = [];
            $variant_count = count($variants);
            $variants_total += $variant_count;

            $img_orig = 0;
            $img_now  = 0;
            foreach ($variants as $v) {
                if (!is_array($v)) continue;
                $img_orig += (int) ($v['originalSize'] ?? 0);
                $img_now  += (int) ($v['size'] ?? 0);
            }
            $cumulative_orig += $img_orig;
            $cumulative_now  += $img_now;
            if ($img_orig > 0) {
                $img_pct_sum += (100.0 * max(0, $img_orig - $img_now) / $img_orig);
                $img_pct_n++;
            }


            $ic_st = get_post_meta($id, 'ic_compressing', true);
            $img_status = (is_array($ic_st) && !empty($ic_st['status']))
                ? (string) $ic_st['status']
                : 'optimizing';
            $expected = is_array($ic_st) ? (int) ($ic_st['expected_variants'] ?? 0) : 0;

            
            $pending = get_transient('wpc_v2_pending_' . $id);
            $still_draining = !empty($pending) && !empty($pending['pending']);
            $phase_a_done = (bool) get_transient('wpc_v2_phase_a_done_' . $id);


            $accounted = 0;
            if (is_array($variants)) {
                foreach ($variants as $v) {
                    if (!is_array($v)) continue;
                    if (!empty($v['size']) || !empty($v['bg_no_improvement'])) {
                        $accounted++;
                    }
                }
            }


            $threshold_pct = (float) apply_filters('wpc_v2_early_advance_pct', 0.90);
            $early_threshold = $expected > 10
                ? max(1, (int) ceil($expected * $threshold_pct))
                : $expected;

            $is_completed_full  = $expected > 0 && $accounted >= $expected;
            $is_completed_early = $expected > 0 && $accounted >= $early_threshold;
            $is_completed = ($img_status === 'compressed') && $is_completed_early;


            if (!$is_completed && $expected === 0 && !empty($variants)) {
                $is_completed = $phase_a_done
                    && !$still_draining
                    && ($img_status === 'compressed');
                $is_completed_full = $is_completed;
            }

            
            


            if ($is_completed && !$is_completed_full && function_exists('wpc_v2_fire_image_bg_retry')) {
                $retry_fired_key = 'wpc_v2_bg_retry_fired_' . $id;
                if (!get_transient($retry_fired_key)) {
                    set_transient($retry_fired_key, time(), 60);
                    wpc_v2_fire_image_bg_retry($id);
                }
            }

            
            
            $thumb = (string) wp_get_attachment_image_url($id, 'medium_large');
            if (!$thumb) $thumb = (string) wp_get_attachment_image_url($id, 'medium');
            if (!$thumb) $thumb = (string) wp_get_attachment_image_url($id, 'thumbnail');
            if (!$thumb) $thumb = (string) wp_get_attachment_image_url($id, 'full');


            $file_path = get_attached_file($id);
            $file_name = $file_path ? basename($file_path) : '';
            if ($file_name !== '') {
                $file_name = preg_replace('/\.[a-zA-Z0-9]+$/', '', $file_name);
                $file_name = preg_replace('/-scaled$/', '', $file_name);
            }
            $title = $file_name !== '' ? $file_name : get_the_title($id);

            if ($is_completed) {


                $ml_payload_c = $this->wpc_compute_heartbeat_payload($id);
                $c_jpeg = (int) ($ml_payload_c['chip']['jpeg'] ?? 0);
                $c_webp = (int) ($ml_payload_c['chip']['webp'] ?? 0);
                $c_avif = (int) ($ml_payload_c['chip']['avif'] ?? 0);
                $entry = [
                    'id'    => $id,
                    'title' => $title,
                    'orig'  => $img_orig,
                    'now'   => $img_now,
                    'pct'   => (float) ($ml_payload_c['savings_pct'] ?? 0),
                    'thumb' => $thumb,
                    'count' => $c_jpeg + $c_webp + $c_avif,
                    'jpeg'  => $c_jpeg,
                    'webp'  => $c_webp,
                    'avif'  => $c_avif,
                ];
                $completed[] = $entry;


                if ($expected > 0 && $accounted < $expected) {
                    $pending_drain_in_completed++;
                }


                $completed_cache[$id] = [
                    'entry'        => $entry,
                    'orig'         => $img_orig,
                    'now'          => $img_now,
                    'variants'     => $accounted,
                    'expected'     => $expected,
                    'variant_data' => $variants,
                ];
                $cache_dirty = true;
            } else {
                $ml_payload = $this->wpc_compute_heartbeat_payload($id);
                $a_jpeg = (int) ($ml_payload['chip']['jpeg'] ?? 0);
                $a_webp = (int) ($ml_payload['chip']['webp'] ?? 0);
                $a_avif = (int) ($ml_payload['chip']['avif'] ?? 0);
                $a_savings = (float) ($ml_payload['savings_pct'] ?? 0);
                $active[] = [
                    'id'    => $id,
                    'title' => $title,
                    'thumb' => $thumb,
                    'count' => $a_jpeg + $a_webp + $a_avif,
                    'jpeg'  => $a_jpeg,
                    'webp'  => $a_webp,
                    'avif'  => $a_avif,
                    'savings_pct' => $a_savings,
                ];


                if (apply_filters('wpc_bulk_debug_chip', (bool) get_option('wpc_bulk_debug_chip', false))) {
                    error_log(sprintf(
                        '[WPC BulkHB DEBUG] active imageID=%d status=%s expected=%d accounted=%d ml_chip=J%d/W%d/A%d ml_pct=%.1f ml_count=%d variant_count=%d raw_pending=%s',
                        $id,
                        $img_status,
                        $expected,
                        $accounted,
                        $a_jpeg, $a_webp, $a_avif,
                        $a_savings,
                        (int) ($ml_payload['chip']['count'] ?? -1),
                        $variant_count,
                        json_encode($pending)
                    ));
                }


                if ($accounted > 0 && $accounted < $expected
                    && function_exists('wpc_v2_fire_image_bg_retry')) {
                    $retry_fired_key = 'wpc_v2_bg_retry_fired_' . $id;
                    if (!get_transient($retry_fired_key)) {
                        set_transient($retry_fired_key, time(), 60);
                        wpc_v2_fire_image_bg_retry($id);
                        error_log(sprintf(
                            '[WPC BulkHB] imageID=%d active_bg_retry_fired accounted=%d expected=%d',
                            $id, $accounted, $expected
                        ));
                    }
                }
            }
        }

        if ($cache_dirty) {


            set_transient($cache_key, $completed_cache, 6 * HOUR_IN_SECONDS);
        }


        $since_ms = isset($_POST['since_ms']) ? (int) $_POST['since_ms'] : 0;
        $new_variants = [];


        $is_initial = ($since_ms === 0);
        foreach ($session_ids as $id) {
            $id = (int) $id;
            $cached_variants = null;


            wp_cache_delete($id, 'post_meta');
            $variants = get_post_meta($id, 'ic_local_variants', true);
            if (!is_array($variants)) continue;


            $p_thumb = (string) wp_get_attachment_image_url($id, 'medium_large');
            if (!$p_thumb) $p_thumb = (string) wp_get_attachment_image_url($id, 'medium');
            if (!$p_thumb) $p_thumb = (string) wp_get_attachment_image_url($id, 'thumbnail');
            if (!$p_thumb) $p_thumb = (string) wp_get_attachment_image_url($id, 'full');


            $p_file_path = get_attached_file($id);
            $p_file_name = $p_file_path ? basename($p_file_path) : '';
            if ($p_file_name !== '') {
                $p_file_name = preg_replace('/\.[a-zA-Z0-9]+$/', '', $p_file_name);
                $p_file_name = preg_replace('/-scaled$/', '', $p_file_name);
            }
            $p_title = $p_file_name !== '' ? $p_file_name : get_the_title($id);
            foreach ($variants as $key => $v) {
                if (!is_array($v)) continue;


                if (!empty($v['bg_upgraded_ms'])) {
                    $ms = (int) $v['bg_upgraded_ms'];
                } elseif (!empty($v['bg_upgraded'])) {
                    $ms = (int) $v['bg_upgraded'] * 1000;
                } else {
                    $ms = 0;
                }
                if ($ms <= $since_ms) continue;


                $last_dash = strrpos($key, '-');
                if ($last_dash === false) {
                    
                    $size_label = $key;
                    $format     = 'jpeg';
                } else {
                    $size_label = substr($key, 0, $last_dash);
                    $format     = substr($key, $last_dash + 1);
                }
                $format = strtolower($format);
                if ($format === 'jpg') $format = 'jpeg';
                
                
                if (!in_array($format, ['jpeg', 'webp', 'avif'], true)) continue;
                
                if (empty($v['size'])) continue;
                $bytes_v    = (int) ($v['size'] ?? 0);
                $orig_v     = (int) ($v['originalSize'] ?? 0);
                $saved_v    = max(0, $orig_v - $bytes_v);
                $pct_v      = $orig_v > 0 ? (int) round(100 * $saved_v / $orig_v) : 0;
                $new_variants[] = [
                    'id'         => $id,
                    'title'      => $p_title,
                    'thumb'      => $p_thumb,
                    'key'        => $key,
                    'format'     => strtolower($format),
                    'size_label' => $size_label,
                    'bytes'      => $bytes_v,
                    'saved'      => $saved_v,
                    'pct'        => $pct_v,
                    'ms'         => $ms,
                ];
            }
        }


        
        $persisted_keys_by_image = [];
        foreach ($new_variants as $nv) {
            $persisted_keys_by_image[$nv['id']][$nv['key']] = true;
        }
        $now_s = time();
        foreach ($session_ids as $id) {
            $id = (int) $id;
            if (isset($completed_cache[$id])) continue;
            $announced = get_transient('wpc_v2_announced_' . $id);
            if (!is_array($announced) || empty($announced)) continue;
            
            $p_thumb = (string) wp_get_attachment_image_url($id, 'thumbnail');
            if (!$p_thumb) $p_thumb = (string) wp_get_attachment_image_url($id, 'full');
            $p_title = get_the_title($id);
            foreach ($announced as $key => $a) {
                if (!is_array($a)) continue;
                if (isset($persisted_keys_by_image[$id][$key])) continue;
                $exp = (int) ($a['expires_at'] ?? 0);
                if ($exp > 0 && $exp < $now_s) continue;
                $ann_ms = (int) ($a['announced_ms'] ?? 0);
                if ($ann_ms <= $since_ms) continue;
                $new_variants[] = [
                    'id'            => $id,
                    'title'         => $p_title,
                    'thumb'         => $p_thumb,
                    'key'           => (string) $key,
                    'format'        => (string) ($a['format'] ?? ''),
                    'size_label'    => (string) ($a['sizeLabel'] ?? ''),
                    'bytes'         => (int) ($a['bytes_est'] ?? 0),


                    'saved'         => (int) ($a['originalSize'] ?? 0) - (int) ($a['bytes_est'] ?? 0),
                    'pct'           => (int) ($a['savings'] ?? 0),
                    'ms'            => $ann_ms,
                    'pending'       => true,
                    'noImprovement' => !empty($a['noImprovement']),
                ];
            }
        }


        usort($new_variants, function ($a, $b) { return $b['ms'] - $a['ms']; });
        $new_variants = array_slice($new_variants, 0, 200);

        
        $completed = array_reverse($completed);
        $bytes_saved = max(0, $cumulative_orig - $cumulative_now);
        $savings_pct = $cumulative_orig > 0
            ? round(100 * $bytes_saved / $cumulative_orig, 1)
            : 0;


        $savings_pct_avg = $img_pct_n > 0 ? round($img_pct_sum / $img_pct_n, 1) : 0;


        $queue_empty = empty($queue_data['queue']);


        $all_in_completed = ($total > 0) && (count($completed) >= $total) && empty($active);
        $bulk_done   = ($queue_empty && empty($bulkRunning)) || $all_in_completed;
        if ($all_in_completed) {


            set_transient('wps_ic_bulk_done', true, 60);


            $queue_empty = true;


            if (!get_transient('wpc_bulk_completion_cleanup_done')) {
                set_transient('wpc_bulk_completion_cleanup_done', time(), 300);


                delete_option('wps_ic_bulk_process');
                delete_transient('wps_ic_bulk_running');
                foreach ($session_ids as $cid) {
                    $cid = (int) $cid;
                    if ($cid <= 0) continue;
                    $cic = get_post_meta($cid, 'ic_compressing', true);
                    $cstatus = is_array($cic) ? ($cic['status'] ?? '') : '';
                    if ($cstatus !== 'compressed') {
                        if (function_exists('wpc_v2_ic_compressing_set_status')) {
                            wpc_v2_ic_compressing_set_status($cid, 'compressed');
                        } else {
                            $new = is_array($cic) ? $cic : [];
                            $new['status'] = 'compressed';
                            update_post_meta($cid, 'ic_compressing', $new);
                        }
                    }


                    if (get_post_meta($cid, 'ic_status', true) !== 'compressed') {
                        update_post_meta($cid, 'ic_status', 'compressed');
                        
                        if (function_exists('wpc_invalidate_local_cache')) wpc_invalidate_local_cache();
                    }
                    set_transient('wpc_v2_phase_a_done_' . $cid, time(), 3600);
                    
                    
                    delete_transient('wps_ic_compress_' . $cid);
                    delete_transient('wpc_v2_pending_' . $cid);
                    delete_transient('wpc_v2_warming_' . $cid);
                    wp_cache_delete($cid, 'post_meta');
                }
                error_log(sprintf('[WPC BulkHB] all_in_completed cleanup fired for %d session images', count($session_ids)));
            }
        }


        $up_next = [];
        if (!empty($queue_data['queue'])) {
            $upcoming = array_slice(array_map('intval', $queue_data['queue']), 0, 3);
            foreach ($upcoming as $uid) {
                $u_thumb = (string) wp_get_attachment_image_url($uid, 'medium_large');
                if (!$u_thumb) $u_thumb = (string) wp_get_attachment_image_url($uid, 'thumbnail');
                if (!$u_thumb) $u_thumb = (string) wp_get_attachment_image_url($uid, 'full');
                $up_next[] = [
                    'id'    => $uid,
                    'thumb' => $u_thumb,
                    'title' => get_the_title($uid),
                ];
            }
        }

        
        
        $this->wpc_log_bulk_heartbeat_telemetry(
            $_wpc_hb_start_t, count($session_ids), $variants_total,
            count($active), count($completed), count($new_variants)
        );

        if (!empty($queue_data['queue']) && empty(self::wpc_bulk_inflight_ids())
            && !get_transient('wpc_bulk_stop_signal')
            && !get_transient('wpc_bulk_compress_draining')
            && !(function_exists('wpc_v2_is_store_broken_active') && wpc_v2_is_store_broken_active())) {
            self::wpc_bulk_v2_fire_loopback();
        }
        
        
        
        $completion = $queue_empty ? self::wpc_bulk_completion_json() : null;
        $run = self::wpc_bulk_run_json();
        $run_total = $run ? (int) $run['total'] : 0;
        $run_done = $run ? (int) $run['verified'] : count($completed);
        $inflight_ids = self::wpc_bulk_inflight_ids();
        if ($run && !empty($inflight_ids) && !empty($active)) {
            $active = array_values(array_filter($active, function ($a) use ($inflight_ids) {
                return is_array($a) && isset($a['id']) && isset($inflight_ids[(int) $a['id']]);
            }));
        }

        wp_send_json_success([
            
            'driver'          => 'v2',
            'total'           => $run_total > 0 ? $run_total : $total,
            'processed'       => $run_done,


            'pending_drain'   => count($active) + $pending_drain_in_completed,
            'inflight'        => count(self::wpc_bulk_inflight_ids()),
            'ledger'          => $run,
            'completion'      => $completion,
            'halt'            => [
                'stop'         => (bool) get_transient('wpc_bulk_stop_signal'),
                'store_broken' => function_exists('wpc_v2_is_store_broken_active') && wpc_v2_is_store_broken_active(),
                
                'service_hold' => (static function () {
                    $h = wps_ic_image_optimize::service_hold();
                    return $h === null ? null : ['reason' => (string) ($h['reason'] ?? ''), 'until' => (int) ($h['until'] ?? 0)];
                })(),
            ],
            'generated_at'    => time(),
            'cumulative_orig' => $cumulative_orig,
            'cumulative_now'  => $cumulative_now,
            'bytes_saved'     => $bytes_saved,
            'savings_pct'     => $savings_pct,
            'savings_pct_avg' => $savings_pct_avg,
            'variants_total'  => $variants_total,


            'active'          => $active,
            'completed'       => $completed,
            'new_variants'    => $new_variants,
            'queue_empty'     => $queue_empty,


            'queue_ids'       => array_map('intval', $queue_data['queue'] ?? []),
            'active_ids'      => array_map(function($a){ return (int) $a['id']; }, $active),
            'completed_ids'   => array_map(function($c){ return (int) $c['id']; }, $completed),
            'up_next'         => $up_next,


            'progress'                 => ($run_total > 0 ? $run_total : $total) > 0 ? round(100 * $run_done / ($run_total > 0 ? $run_total : $total)) : 0,
            'progressCompressedImages' => '<h3>' . $run_done . '/' . ($run_total > 0 ? $run_total : $total) . '</h3><h5>Original Images</h5>',
            'progressTotalSavings'     => '<h3>' . wps_ic_format_bytes($bytes_saved, null, null, false) . '</h3><h5>Total Savings</h5>',
            'progressAvgReduction'     => '<h3>' . $savings_pct . '%</h3><h5>Average Savings</h5>',
            'progressCompressedThumbs' => '',
            'status'                   => ($bulk_done && empty($active)) ? 'done' : 'compressing',
        ]);


    }


    private function wpc_log_bulk_heartbeat_telemetry($start_t, $session_count, $variants_total, $active_count, $completed_count, $new_variants_count)
    {


        if (mt_rand(1, 10) !== 1) return;

        $wall_ms = (int) round((microtime(true) - $start_t) * 1000);
        $peak_mb = round(memory_get_peak_usage(true) / 1048576, 1);
        $mem_mb  = round(memory_get_usage(true)      / 1048576, 1);
        $limit   = (string) ini_get('memory_limit');
        error_log(sprintf(
            '[WPC BulkHB] tele wall_ms=%d peak_mb=%s used_mb=%s limit=%s session=%d variants=%d active=%d completed=%d new_variants=%d',
            $wall_ms, $peak_mb, $mem_mb, $limit,
            (int) $session_count, (int) $variants_total,
            (int) $active_count,  (int) $completed_count, (int) $new_variants_count
        ));
    }

    public function bulkCompressHtml($imageID)
    {
        $output = '';

        $thumbnail = wp_get_attachment_image_src($imageID, 'large');
        $full = wp_get_attachment_image_src($imageID, 'full');

        $image_filename = basename($thumbnail[0]);
        $image_full_filename = basename($full[0]);

        
        $ic_savings = get_post_meta($imageID, 'ic_savings', true);
        $ic_baseline = get_post_meta($imageID, 'ic_savings_baseline', true);
        $ic_saved_bytes = get_post_meta($imageID, 'ic_savings_bytes', true);

        
        if ($ic_baseline > 0) {
            $original_filesize = wps_ic_format_bytes($ic_baseline, null, null, false);
            $after_size = $ic_baseline - $ic_saved_bytes;
            $compressed_filesize = wps_ic_format_bytes($after_size, null, null, false);
            $savings = floatval($ic_savings);
        } else {
            
            $stats = get_post_meta($imageID, 'ic_stats', true);
            if (empty($stats)) {
                $uploadfile = get_attached_file($imageID);
                $stats['original']['original']['size'] = @filesize($uploadfile) ?: 0;
                $stats['original']['compressed']['size'] = 0;
            }
            $original_filesize = wps_ic_format_bytes($stats['original']['original']['size'], null, null, false);
            $compressed_filesize = wps_ic_format_bytes($stats['original']['compressed']['size'], null, null, false);
            $savings = ($stats['original']['original']['size'] > 0 && $stats['original']['compressed']['size'] > 0)
                ? round((1 - ($stats['original']['compressed']['size'] / $stats['original']['original']['size'])) * 100, 1)
                : 0;
        }

        
        $backup_images = get_post_meta($imageID, 'ic_backup_images', true);
        if (!empty($backup_images['full']) && !file_exists($backup_images['full'])) {
            $original_image = $thumbnail[0];
        } else {
            $original_image = $full[0];
        }

        $savingsHTML = '';
        if ($savings <= 0.9) {
            $savingsHTML = 'No further savings';
        } else {
            $savingsHTML = $savings . '% Savings';
        }

        $output .= '<div class="wps-ic-bulk-html-wrapper">';

        $output .= '<div class="wps-ic-bulk-header">';
        $output .= '<div class="wps-ic-bulk-before">';
        $output .= '<div class="image-holder">';

        $output .= '<div class="image-holder-inner">';
        $output .= '<div style="background-image:url(' . $original_image . ');" class="image-holder-bg"></div>';
        $output .= '</div>';

        $output .= '<div class="image-info-holder">';
        $output .= '<h4>Before</h4>';
        $output .= '<h3>' . $original_filesize . '</h3>';
        $output .= '</div>';

        $output .= '</div>';
        $output .= '</div>';
        $output .= '<div class="wps-ic-bulk-logo">';
        $output .= '<div class="logo-holder">';
        $output .= '<div class="wps-ic-bulk-preparing-logo-container">
        <div class="wps-ic-bulk-preparing-logo">
          <img src="' . WPS_IC_URI . 'assets/images/logo/blue-icon.svg" class="bulk-logo-prepare"/>
          <svg class="bulk-preparing" xmlns="http://www.w3.org/2000/svg" width="200" height="200" viewBox="0 0 100 100" preserveAspectRatio="xMidYMid"><circle cx="50" cy="50" r="30" stroke="var(--wpc-brand-bg, #eff7ff)" stroke-width="5" fill="none"></circle><circle cx="50" cy="50" r="30" stroke="var(--wpc-brand-primary, #4c89eb)" stroke-width="3" stroke-linecap="round" fill="none"><animateTransform attributeName="transform" type="rotate" repeatCount="indefinite" dur="2s" values="0 50 50;180 50 50;720 50 50" keyTimes="0;0.5;1"></animateTransform><animate attributeName="stroke-dasharray" repeatCount="indefinite" dur="2s" values="18.85 169.65;94.25 94.25;18.85 169.65" keyTimes="0;0.5;1"></animate></circle></svg>
        </div>
      </div>';
        $output .= '</div>';
        $output .= '<div class="wps-ic-percent-savings">';
        $output .= '<h3>' . $savingsHTML . '</h3>';
        $output .= '</div>';
        $output .= '<div class="wps-ic-bulk-loading">';
        $output .= '';
        $output .= '</div>';
        $output .= '</div>';
        $output .= '<div class="wps-ic-bulk-after">';
        $output .= '<div class="image-holder">';

        $output .= '<div class="image-holder-inner">';
        $output .= '<div style="background-image:url(' . $thumbnail[0] . ');" class="image-holder-bg"></div>';
        $output .= '</div>';

        $output .= '<div class="image-info-holder">';
        $output .= '<h4>After</h4>';
        $output .= '<h3>' . $compressed_filesize . '</h3>';
        $output .= '</div>';

        $output .= '</div>';
        $output .= '</div>';
        $output .= '</div>';

        $output .= '</div>';

        return $output;
    }

    public static function wpc_bulk_stop($block_callbacks = true)
    {
        set_transient('wpc_bulk_stop_signal', time(), 60);

        global $wpdb;

        $session_ids = get_transient('wpc_bulk_session_ids') ?: [];


        foreach ($session_ids as $sid) {
            if ($block_callbacks) {
                set_transient('wpc_v2_callbacks_blocked_' . (int) $sid, time(), 600);
            }
            delete_transient('wpc_v2_pending_' . (int) $sid);
        }

        self::wpc_bulk_ledger_close();
        delete_option('wps_ic_parsed_images');
        delete_option('wps_ic_BulkStatus');
        delete_option('wps_ic_bulk_process');
        set_transient('wps_ic_bulk_done', true, 60);

        self::wpc_bulk_queue_write(null);
        delete_option(WPC_BULK_INFLIGHT_OPTION);
        delete_transient('wps_ic_restore_queue');
        delete_transient('wpc_bulk_session_ids');
        delete_transient('wps_ic_bulk_running');
        delete_transient('wpc_bulk_completed_cache');

        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like('wps_ic_compress_') . '%'));

        if (function_exists('wp_clear_scheduled_hook')) { wp_clear_scheduled_hook(self::BULK_DRAIN_CRON); }
        delete_transient('wpc_bulk_loopback_unconfirmed');
        wpc_worker_unlock('wpc_bulk_v2_chain');
        wpc_worker_unlock('wpc_bulk_v2_restore_chain');


        delete_option('wpc_v2_drain_alive_until_ms');
        delete_transient('wpc_v2_drain_running');


        delete_transient('wpc_bulk_heartbeat');
    }

    public function wps_ic_StopBulk()
    {
        self::wpc_require_ajax_nonce('nonce', 'manage_wpc_settings');


        @wpc_host_call('ignore_user_abort', true);

        self::wpc_bulk_stop();

        $settle_start    = microtime(true);
        $settle_max_ms   = 2500;
        $settle_quiet_ms = 600;
        $settle_tick_ms  = 150;
        $last_seen_write = (int) get_option('wpc_v2_last_meta_write_at', 0);
        $last_change_at  = microtime(true);
        while (((microtime(true) - $settle_start) * 1000) < $settle_max_ms) {
            usleep($settle_tick_ms * 1000);
            wp_cache_delete('wpc_v2_last_meta_write_at', 'options');
            wp_cache_delete('alloptions', 'options');
            $now_val = (int) get_option('wpc_v2_last_meta_write_at', 0);
            if ($now_val !== $last_seen_write) {
                $last_seen_write = $now_val;
                $last_change_at  = microtime(true);
                continue;
            }
            if (((microtime(true) - $last_change_at) * 1000) >= $settle_quiet_ms) {
                break;
            }
        }


        $counts = wps_ic_image_library::counts();


        wp_send_json_success([
            'uncompressed' => $counts['population'],
            'compressed'   => $counts['compressed'],
            'missing'      => $counts['missing'],
        ]);


    }

    public function wps_ic_getBulkStats()
    {
        self::wpc_require_ajax_nonce();
        self::wpc_require_bulk_capability();
        $bulkStatus = get_option('wps_ic_BulkStatus');
        $parsedImages = get_option('wps_ic_parsed_images');

        $output = '<div class="wps-ic-bulk-html-wrapper">';
        $output .= '<div class="wps-ic-bulk-header">';
        $output .= '<div class="wps-ic-bulk-logo">';

        $output .= '<div class="logo-holder">';
        $output .= '<img src="' . WPS_IC_URI . 'assets/images/bulk/compress-complete.svg' . '">';
        $output .= '</div>';

        if ($_POST['type'] == 'compress') {
            $output .= '<div class="wps-ic-percent-savings">';
            $output .= '<h2>Image Compression Complete!</h2>';
            $output .= '</div>';

            
            
            $run = wps_ic_image_library::progress();
            if ($run !== null) {
                $totalImages = (int) $run['verified'];
                $totalThumbs = 0;
                $originalSize = 0;
                $compressedSize = 0;
                foreach ($run['verified_ids'] as $verified_id) {
                    foreach (wps_ic_image_variants::get($verified_id) as $v) {
                        if (!is_array($v)) continue;
                        $totalThumbs++;
                        $originalSize += (int) ($v['originalSize'] ?? 0);
                        $compressedSize += (int) ($v['size'] ?? 0);
                    }
                }
                $savings = $originalSize - $compressedSize;
                $avgReduction = ($originalSize > 0 && $totalThumbs > 0) ? round((1 - ($compressedSize / $originalSize)) * 100, 1) : 0;

                $output .= '<div class="wpc-completion-stats">';

                $output .= '<div class="wpc-completion-stat">';
                $output .= '<div class="wpc-completion-icon"><img src="' . WPS_IC_URI . 'assets/icons/bulk/original-images.svg" /></div>';
                $output .= '<h3>' . $totalImages . '</h3><h5>Original Images</h5>';
                $output .= '</div>';

                $output .= '<div class="wpc-completion-stat">';
                $output .= '<div class="wpc-completion-icon"><img src="' . WPS_IC_URI . 'assets/icons/bulk/total-images.svg" /></div>';
                $output .= '<h3>' . $totalThumbs . '</h3><h5>Image files incl. sizes</h5>';
                $output .= '</div>';

                $output .= '<div class="wpc-completion-stat">';
                $output .= '<div class="wpc-completion-icon"><img src="' . WPS_IC_URI . 'assets/icons/bulk/total-savings.svg" /></div>';
                $output .= '<h3>' . wps_ic_format_bytes($savings, null, null, false) . '</h3><h5>Total Savings</h5>';
                $output .= '</div>';

                $output .= '<div class="wpc-completion-stat">';
                $output .= '<div class="wpc-completion-icon"><img src="' . WPS_IC_URI . 'assets/icons/bulk/average-savings.svg" /></div>';
                $output .= '<h3>' . $avgReduction . '%</h3><h5>Average Savings</h5>';
                $output .= '</div>';

                $output .= '</div>';
            }
        } else {
            $output .= '<div class="wps-ic-percent-savings" style="margin-bottom:40px;">';
            $output .= '<h2>Image Restore Complete</h2>';
            $output .= '</div>';

            
            if (!empty($bulkStatus)) {
                $restoredCount = !empty($bulkStatus['restoredImageCount']) ? $bulkStatus['restoredImageCount'] : 0;
                $output .= '<div class="bulk-restore-status-progress" style="display:flex;justify-content:center;margin-top:10px;">';
                $output .= '<div class="bulk-images-restored" style="text-align:center;padding:20px 40px;border:1px solid #e2e8f0;border-radius:12px;background:#f8fafc;">';
                $output .= '<div style="margin-bottom:8px;"><svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#22b73a" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg></div>';
                $output .= '<h3 style="font-size:28px;font-weight:700;margin:0 0 4px;">' . $restoredCount . '</h3>';
                $output .= '<h5 style="margin:0;color:#64748b;font-size:13px;">Images Restored</h5>';
                $output .= '</div>';
                $output .= '</div>';
            }
        }

        $output .= '</div>';
        $output .= '</div>';
        $output .= '</div>';

        delete_option('wps_ic_parsed_images');
        delete_option('wps_ic_BulkStatus');
        delete_option('wps_ic_bulk_process');
        set_transient('wps_ic_bulk_done', true, 60);

        wp_send_json_success(['html' => $output]);
    }


    public function wps_ic_check_customer_activity()
    {


        if (!isset($_POST['wps_ic_nonce']) || !check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error('Invalid nonce');
        }
        if (!current_user_can('manage_wpc_settings')) {
            wp_send_json_error('forbidden');
        }
        if (!function_exists('wpc_v2_head_poll_enabled') || !wpc_v2_head_poll_enabled()) {
            wp_send_json_success(['enabled' => false]);
        }
        if (!function_exists('wpc_v2_orchestrator_url')) {
            wp_send_json_success(['enabled' => true, 'error' => 'orchestrator_url_resolver_missing']);
        }

        $orch_url = wpc_v2_orchestrator_url();


        $apikey   = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        if ($orch_url === '' || empty($apikey)) {
            wp_send_json_success(['enabled' => true, 'error' => 'no_orchestrator_or_apikey']);
        }

        $url = rtrim($orch_url, '/') . '/admin/customer-activity?apikey=' . rawurlencode($apikey);

        $resp = wp_remote_request($url, [
            'method'  => 'HEAD',
            'timeout' => 4,
            'headers' => ['Authorization' => 'Bearer ' . $apikey],
        ]);

        if (is_wp_error($resp)) {
            wp_send_json_success(['enabled' => true, 'error' => 'http_error', 'detail' => $resp->get_error_message()]);
        }
        $code = (int) wp_remote_retrieve_response_code($resp);
        if ($code < 200 || $code >= 300) {
            wp_send_json_success(['enabled' => true, 'error' => 'http_status', 'code' => $code]);
        }


        
        $last_ts = (int) wp_remote_retrieve_header($resp, 'x-wpc-last-callback-at');
        $seen    = (int) get_option('wpc_v2_last_customer_activity_at', 0);
        $busted  = false;

        if ($last_ts > 0 && $last_ts > $seen) {
            update_option('wpc_v2_last_customer_activity_at', $last_ts, false);
            $busted = true;
        }

        wp_send_json_success([
            'enabled'        => true,
            'lastCallbackAt' => $last_ts,
            'seen'           => $seen,
            'busted'         => $busted,
        ]);
    }


    public function wps_ic_pull_manifest()
    {
        if (!isset($_POST['wps_ic_nonce']) || !check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error('Invalid nonce');
        }
        if (!current_user_can('manage_wpc_settings')) {
            wp_send_json_error('forbidden');
        }
        if (!function_exists('wpc_v2_pull_enabled') || !wpc_v2_pull_enabled()) {
            wp_send_json_success(['enabled' => false]);
        }
        if (!function_exists('wpc_v2_pull_manifest_tick')) {
            wp_send_json_success(['enabled' => true, 'error' => 'pull_manifest_module_missing']);
        }


        $wait_ms = isset($_POST['wait_ms']) ? (int) $_POST['wait_ms'] : 0;
        $limit   = isset($_POST['limit'])   ? (int) $_POST['limit']   : 100;

        
        if (function_exists('wpc_under_pressure') && wpc_under_pressure()) { $wait_ms = 0; }
        $wait_ms = max(0, min($wait_ms, 30000));

        $poll_started_at = microtime(true);
        $result = wpc_v2_pull_manifest_tick($limit, $wait_ms);
        
        
        if ($wait_ms > 0) {
            $held_ms = (int) round((microtime(true) - $poll_started_at) * 1000);
            $GLOBALS['wpc_sr_waived_ms'] = (isset($GLOBALS['wpc_sr_waived_ms']) ? (int) $GLOBALS['wpc_sr_waived_ms'] : 0)
                + min($held_ms, $wait_ms);
        }
        $result['enabled'] = true;
        wp_send_json_success($result);
    }

    



    public function wps_ic_isBulkRunning()
    {
        self::wpc_require_bulk_capability();
        $bulkRunning = get_option('wps_ic_bulk_process');
        if (!$bulkRunning || empty($bulkRunning['status'])
            || ($bulkRunning['status'] === 'compressing' && wpc_bulk_compress_error() !== '')) {
            wp_send_json_error('not-running');
        }

        $status = ($bulkRunning['status'] === 'compressing') ? 'compressing' : 'restoring';
        $driver = !empty($bulkRunning['driver']) ? (string) $bulkRunning['driver'] : 'v1';


        if ($driver === 'sequential') {
            $queue_data = self::wpc_bulk_queue_read();
            $remaining = (is_array($queue_data) && !empty($queue_data['queue']))
                ? array_values(array_map('intval', $queue_data['queue']))
                : [];
            wp_send_json([
                'success' => true,
                'data'    => $status,
                'driver'  => $driver,
                'queue'   => $remaining,
            ]);
        }


        wp_send_json([
            'success' => true,
            'data'    => $status,
            'driver'  => $driver,
        ]);
    }

    



    public function wpc_ic_start_bulk_restore()
    {
        self::wpc_require_ajax_nonce('nonce', 'manage_wpc_settings');
        
        if (function_exists('webp_uploads_create_sources_property')) {
            wp_send_json_error(['msg' => 'performance-lab-compatibility']);
        }

        $throttled = function_exists('wpc_restore_all_remaining') ? wpc_restore_all_remaining() : 0;
        if ($throttled > 0) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('bulk-restore-refused', '', '', ['reason' => 'throttled', 'retry_in' => $throttled]);
            }
            wp_send_json_error([
                'msg'      => 'Restore all can run once every 24 hours. Available again in ' . wpc_restore_all_hours($throttled) . '.',
                'reason'   => 'throttled',
                'retry_in' => $throttled,
            ]);
        }

        $inflight = get_transient('wpc_restore_start_inflight');
        if (!empty($inflight)) {
            status_header(409);
            wp_send_json_error(['msg' => 'bulk-start-inflight']);
        }
        set_transient('wpc_restore_start_inflight', time(), 10);


        $rs_t0 = microtime(true);
        error_log('[WPC RestoreStart] handler ENTERED at ' . gmdate('H:i:s'));

        
        delete_transient('wps_ic_bulk_done');
        delete_option('wps_ic_parsed_images');

        $local = new wps_ic_local();
        $prep_t0 = microtime(true);
        $imagesToRestore = $local->prepareRestoreImages();
        error_log(sprintf('[WPC RestoreStart] prepareRestoreImages took %dms (found %d compressed)',
            (int) round((microtime(true) - $prep_t0) * 1000),
            is_array($imagesToRestore['compressed'] ?? null) ? count($imagesToRestore['compressed']) : 0
        ));

        
        


        if (!empty($imagesToRestore['compressed'])) {
            $image_ids = array_keys($imagesToRestore['compressed']);
            $total     = count($image_ids);

            update_option('wpc_restore_all_at', time(), false);
            if (function_exists('wpc_sd_feed_reset')) {
                wpc_sd_feed_reset();
            }
            if (!empty($_POST['pause_sd']) && function_exists('wpc_sd_state') && wpc_sd_state() === 'smart') {
                wpc_sd_pause();
            }

            set_transient('wps_ic_restore_queue', [
                'queue' => array_values($image_ids),
                'total' => $total,
            ], 2 * HOUR_IN_SECONDS);

            update_option('wps_ic_BulkStatus', [
                'foundImageCount'    => $total,
                'restoredImageCount' => 0,
            ]);

            update_option('wps_ic_bulk_process', [
                'date'   => date('y-m-d H:i:s'),
                'status' => 'restoring',
                'driver' => 'v2',
            ]);
            set_transient('wps_ic_bulk_running', date('y-m-d H:i:s'), 2 * HOUR_IN_SECONDS);
            if (function_exists('wpc_bulk_heartbeat_touch')) { wpc_bulk_heartbeat_touch(); }
            
            delete_transient('wpc_bulk_stop_signal');


            update_option('wpc_bulk_restore_started_ms', (int) round(microtime(true) * 1000), false);

            
            self::wpc_bulk_v2_restore_fire_loopback();
            $this->wpc_arm_restore_slice_on_shutdown();

            error_log(sprintf("[WPC RestoreStart] returning bulk-restored \u{2014} total handler wall %dms (queued %d images)",
                (int) round((microtime(true) - $rs_t0) * 1000), $total));
            wp_send_json_success('bulk-restored');
        }

        
        
        
        
        delete_transient('wpc_restore_start_inflight');
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('bulk-restore-refused', '', '', ['reason' => 'nothing-compressed']);
        }
        wp_send_json_error(['msg' => 'No optimized images to restore.', 'reason' => 'nothing-compressed']);
    }

    public function olderBackup($imageID)
    {
        return false;
        $backup_images = get_post_meta($imageID, 'ic_backup_images', true);

        if (!empty($backup_images) && is_array($backup_images)) {
            $compressed_images = get_post_meta($imageID, 'ic_compressed_images', true);

            
            if (!empty($compressed_images)) {

                foreach ($compressed_images as $index => $path) {
                    if (strpos($index, 'webp') !== false) {
                        if (file_exists($path)) {
                            unlink($path);
                        }
                    }
                }

            }

            $upload_dir = wp_get_upload_dir();
            $sizes = get_intermediate_image_sizes();
            foreach ($sizes as $i => $size) {
                clearstatcache();
                $image = image_get_intermediate_size($imageID, $size);
                if ($image['path']) {
                    $path = $upload_dir['basedir'] . '/' . $image['path'];
                    if (file_exists($path)) {
                        unlink($path);
                    }
                }
            }

            $path_to_image = get_attached_file($imageID);

            
            $restore_image_path = $backup_images['full'];

            
            if (file_exists($restore_image_path)) {
                unlink($path_to_image);

                
                $copy = copy($restore_image_path, $path_to_image);

                
                unlink($restore_image_path);
            }

            clearstatcache();

            wp_update_attachment_metadata($imageID, wp_generate_attachment_metadata($imageID, $path_to_image));

            delete_transient('wps_ic_compress_' . $imageID);
            delete_post_meta($imageID, 'ic_bulk_running');

            
            delete_post_meta($imageID, 'ic_stats');
            delete_post_meta($imageID, 'ic_compressed_images');
            delete_post_meta($imageID, 'ic_compressed_thumbs');
            delete_post_meta($imageID, 'ic_backup_images');
            delete_post_meta($imageID, 'wpc_reopt_intent');
            update_post_meta($imageID, 'ic_status', 'restored');
            do_action('wpc_image_restored', (int) $imageID);

            return true;
        }

        return false;
    }

    



    public function wpc_ic_unviewed_images_count()
    {
        if (!current_user_can('manage_wpc_settings') || !isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $count = count(wps_ic_image_library::unviewed_ids());
        $message = '';
        if ($count > 0) {
            $message = sprintf(
                _n(
                    'New uploads are optimized right away. %s existing image has never been viewed. Optimize them now?',
                    'New uploads are optimized right away. %s existing images have never been viewed. Optimize them now?',
                    $count,
                    'wp-compress-image-optimizer'
                ),
                number_format_i18n($count)
            );
        }

        wp_send_json_success([
            'count'    => $count,
            'message'  => $message,
            'bulk_url' => admin_url('options-general.php?page=' . wps_ic::$slug . '&view=bulk'),
        ]);
    }

    public function wpc_ic_start_bulk_compress()
    {
        self::wpc_require_ajax_nonce('nonce', 'manage_wpc_settings');

        if (($error = wpc_bulk_compress_error()) !== '') {
            wp_send_json_error(['msg' => $error]);
        }

        if (function_exists('webp_uploads_create_sources_property')) {
            wp_send_json_error(['msg' => 'performance-lab-compatibility']);
        }


        $inflight = get_transient('wpc_bulk_start_inflight');
        if (!empty($inflight)) {
            status_header(409);
            wp_send_json_error(['msg' => 'bulk-start-inflight']);
        }
        set_transient('wpc_bulk_start_inflight', time(), 10);

        
        delete_transient('wps_ic_bulk_done');
        delete_option('wps_ic_parsed_images');
        delete_option('wps_ic_bulk_counter');

        
        
        
        $image_ids = !empty($_POST['unviewed']) ? wps_ic_image_library::unviewed_ids() : wps_ic_image_library::population();
        $total = count($image_ids);

        if ($total === 0) {
            delete_transient('wpc_bulk_start_inflight');
            wp_send_json_error(['msg' => 'no-images-found']);
        }


        self::wpc_bulk_queue_write([
            'queue' => array_values($image_ids),
            'total_images' => $total,
        ]);
        delete_option(WPC_BULK_INFLIGHT_OPTION);
        delete_option('wps_ic_BulkStatus');
        self::wpc_bulk_ledger_init(array_values($image_ids));


        $sequential = (bool) get_option('wpc_bulk_sequential', 0);
        $driver = $sequential ? 'sequential' : 'v2';

        update_option('wps_ic_bulk_process', [
            'date'   => date('y-m-d H:i:s'),
            'status' => 'compressing',
            'driver' => $driver,
        ]);
        set_transient('wps_ic_bulk_running', date('y-m-d H:i:s'), 3600);


        if (function_exists('wpc_bulk_heartbeat_touch')) { wpc_bulk_heartbeat_touch(); }

        if ($driver === 'sequential') {
            
            
            set_transient('wpc_bulk_session_ids', array_values(array_map('intval', $image_ids)), 2 * HOUR_IN_SECONDS);
            delete_transient('wpc_bulk_stop_signal');
            delete_transient('wpc_bulk_completed_cache');
            delete_transient('wpc_bulk_completion_cleanup_done');
            

            wp_send_json([
                'success' => true,
                'data'    => [
                    'status' => 'success',
                    'total'  => $total,
                    'queue'  => array_values(array_map('intval', $image_ids)),
                ],
                'driver'  => $driver,
            ]);
        }

        if ($driver === 'v2') {
            set_transient('wpc_bulk_session_ids', [], 2 * HOUR_IN_SECONDS);
            delete_transient('wpc_bulk_stop_signal');
            delete_transient('wpc_bulk_completed_cache');
            
            
            delete_transient('wpc_bulk_completion_cleanup_done');
            self::wpc_bulk_v2_fire_loopback();
        }

        wp_send_json([
            'success' => true,
            'data'    => ['status' => 'success', 'total' => $total],
            'driver'  => $driver,
        ]);
    }


    public function wps_ic_doBulkCompress()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        if (($error = wpc_bulk_compress_error()) !== '') {
            wp_send_json_error(['msg' => $error]);
        }


        if (function_exists('wpc_bulk_heartbeat_touch')) { wpc_bulk_heartbeat_touch(); }


        $bulkRunning = get_option('wps_ic_bulk_process');
        if (!empty($bulkRunning['driver']) && $bulkRunning['driver'] === 'v2') {
            $queue = self::wpc_bulk_queue_read();
            $session_ids = get_transient('wpc_bulk_session_ids') ?: [];
            $any_active = false;
            foreach ($session_ids as $sid) {
                $pending = get_transient('wpc_v2_pending_' . (int) $sid);
                if (!empty($pending['pending'])) {
                    $any_active = true;
                    break;
                }
            }
            $truly_finished = empty($queue['queue']) && !$any_active;
            wp_send_json_success([
                'finished'             => $truly_finished,
                'driver_v2_owns_queue' => true,
                'progress'             => 0,
                'finished_count'       => count($session_ids),
                'leftover'             => empty($queue['queue']) ? 0 : count($queue['queue']),
                'savings'              => '0',
                'title'                => '',
                'skipped'              => true,
            ]);
        }

        if (function_exists('wpc_raise_memory_limit')) {
            wpc_raise_memory_limit('2048M');
        }
        ini_set('max_execution_time', '180');

        $queue_data = self::wpc_bulk_queue_read();
        if (empty($queue_data['queue'])) {
            
            self::wpc_bulk_ledger_close();
            delete_option('wps_ic_bulk_process');
            delete_transient('wps_ic_bulk_running');
            set_transient('wps_ic_bulk_done', true, 60);
            wp_send_json_success(['finished' => true]);
        }

        
        
        if (wps_ic_image_optimize::service_hold() !== null) {
            wp_send_json_success(['held' => wps_ic_image_optimize::service_hold()]);
        }

        
        $imageID = intval($queue_data['queue'][0]);
        unset($queue_data['queue'][0]);
        $queue_data['queue'] = array_values($queue_data['queue']);
        self::wpc_bulk_queue_write($queue_data);


        $compress = new wps_local_compress();
        $backup = $compress->backup_result($imageID);
        if ($backup !== 'ok') {
            $backup_fail_reason = self::wpc_bulk_backup_fail_reason($imageID);
            set_transient('wpc_v2_compress_failed_' . $imageID, $backup_fail_reason, 900);
            error_log('[WPC Bulk] SKIPPED image=' . $imageID . ' — backup failed: ' . $backup_fail_reason);
            self::wpc_bulk_ledger_mark($imageID, 'skipped', $backup === 'source-missing' ? 'source-missing' : 'backup-failed');
        } else {


            $used_v2 = false;
            if (function_exists('wpc_use_v2_protocol') && wpc_use_v2_protocol() && class_exists('WPS_LocalV2')) {
                $v2_result = wps_ic_image_optimize::dispatch($imageID, 'bulk');
                if (empty($v2_result['ok']) && wps_ic_image_optimize::service_hold() !== null
                    && (($v2_result['reason'] ?? '') === 'service-hold' || in_array($v2_result['error'] ?? '', ['pool_full', 'invalid_apikey'], true))) {
                    
                    
                    $queue_data = self::wpc_bulk_queue_read();
                    $queue_data = is_array($queue_data) ? $queue_data : [];
                    $queue_data['queue'] = array_values(array_unique(array_merge([$imageID], array_map('intval', (array) ($queue_data['queue'] ?? [])))));
                    self::wpc_bulk_queue_write($queue_data);
                    wp_send_json_success(['held' => wps_ic_image_optimize::service_hold()]);
                }
                if (!empty($v2_result['ok'])) {
                    self::wpc_bulk_ledger_mark($imageID, 'inflight', ($v2_result['outcome'] ?? '') === wps_ic_image_optimize::DEDUPLICATED ? wps_ic_image_optimize::DEDUPLICATED : '');
                    $used_v2 = true;
                } elseif (!empty($v2_result['refused'])) {
                    self::wpc_bulk_ledger_mark($imageID, self::wpc_bulk_ledger_state_for_refusal($v2_result['reason']), (string) $v2_result['reason']);
                    $used_v2 = true;
                } elseif (($v2_result['error'] ?? '') === 'encode_on_view') {
                    self::wpc_bulk_ledger_mark($imageID, 'skipped', 'encode_on_view');
                    $used_v2 = true;
                } elseif (($v2_result['error'] ?? '') === wps_ic_image_optimize::BUSY_EXHAUSTED) {
                    self::wpc_bulk_ledger_mark($imageID, 'skipped', wps_ic_image_optimize::BUSY_EXHAUSTED);
                    $used_v2 = true;
                }
            }
            if (!$used_v2) {
                $compress->singleCompressV4($imageID, 'silent', false, 'bulk');
            }
        }

        
        $status = get_post_meta($imageID, 'ic_status', true);
        $total = $queue_data['total_images'];
        $leftover = count($queue_data['queue']);

        if ($status === 'compressed') {
            self::wpc_bulk_ledger_mark($imageID, 'verified');
        }
        $run = wps_ic_image_library::progress();
        $done = $run ? (int) $run['verified'] : 0;
        $progress = $total > 0 ? round(($done / $total) * 100) : 100;

        wp_send_json_success([
            'done' => $imageID,
            'skipped' => ($status !== 'compressed'),
            'progress' => $progress,
            'finished_count' => $done,
            'leftover' => $leftover,
            'total' => $total,
            'savings' => get_post_meta($imageID, 'ic_savings', true),
            'title' => get_the_title($imageID),
        ]);
    }

    







    





    public static function loopback_connect_chain($host, $is_https, $port)
    {
        $host = (string) $host;
        $chain = apply_filters('wpc_loopback_connect_host', ['127.0.0.1', 'localhost', $host], $host, $is_https, $port);
        if (is_string($chain) && $chain !== '') { $chain = [$chain]; }
        if (!is_array($chain) || empty($chain)) { $chain = ['127.0.0.1', 'localhost', $host]; }
        return array_values(array_unique(array_filter(array_map('strval', $chain))));
    }

    








    public static function loopback_order(array $chain)
    {
        $refused = self::loopback_refused_hosts();
        $kept = array_values(array_filter($chain, static function ($h) use ($refused) { return !isset($refused[$h]); }));
        if (empty($kept)) {
            return $chain;
        }
        $remembered = (string) get_transient('wpc_loopback_host');
        if ($remembered !== '' && in_array($remembered, $kept, true)) {
            $kept = array_values(array_merge([$remembered], array_diff($kept, [$remembered])));
        }
        return $kept;
    }

    
    public static function loopback_refused_hosts()
    {
        $map = get_transient('wpc_loopback_refused');
        $out = [];
        foreach (is_array($map) ? $map : [] as $h => $t) {
            if ((int) $t > time() - DAY_IN_SECONDS) {
                $out[(string) $h] = (int) $t;
            }
        }
        return $out;
    }

    
    public static function loopback_unsent_reason(array $answers)
    {
        $parts = [];
        foreach ($answers as $rung => $answer) {
            if ($answer !== 'connected') {
                $parts[] = $rung . ':' . $answer;
            }
        }
        return empty($parts) ? 'no-rung' : substr(implode(',', $parts), 0, 160);
    }

    



    public static function loopback_remember($connected, array $refused)
    {
        $connected = (string) $connected;
        $map = self::loopback_refused_hosts();
        $before = $map;
        foreach ($refused as $h) {
            $map[(string) $h] = time();
        }
        if ($connected !== '') {
            unset($map[$connected]);
        }
        if ($map !== $before) {
            if (empty($map)) {
                delete_transient('wpc_loopback_refused');
            } else {
                set_transient('wpc_loopback_refused', $map, DAY_IN_SECONDS);
            }
        }
        if ($connected !== '' && (string) get_transient('wpc_loopback_host') !== $connected) {
            set_transient('wpc_loopback_host', $connected, DAY_IN_SECONDS);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('loopback-host', '', '', ['chosen' => $connected, 'refused' => array_keys($map)]);
            }
        }
    }

    public static function wpc_loopback_open_socket($host, $port, $is_https, $connect_budget = 0.2, &$answers = null)
    {
        if (function_exists('wpc_upgrade_in_progress') && wpc_upgrade_in_progress()) { return false; }
        $host = (string) $host;
        if ($host === '') { return false; }
        if (function_exists('wpc_render_guard_active') && wpc_render_guard_active()) { return false; }
        $port           = (int) $port;
        $is_https       = (bool) $is_https;
        $connect_budget = max(0.05, (float) $connect_budget);


        $connect_chain = self::loopback_order(self::loopback_connect_chain($host, $is_https, $port));
        if (empty($connect_chain)) { return false; }


        $ssl_ctx = $is_https ? stream_context_create(['ssl' => [
            'peer_name'         => $host,
            'SNI_enabled'       => true,
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
        ]]) : stream_context_create();

        $miss = [];
        $refused = [];
        foreach ($connect_chain as $chost) {
            if ($chost === '') { continue; }
            $errno  = 0;
            $errstr = '';
            $remote = ($is_https ? 'tls://' : 'tcp://') . $chost . ':' . $port;
            $sock   = wpc_loopback_connect($remote, $errno, $errstr, $connect_budget, $ssl_ctx);
            if ($sock) {
                if (is_array($answers)) {
                    $answers[$chost] = 'connected';
                }
                self::loopback_remember($chost, $refused);
                return $sock; 
            }
            if (is_array($answers)) {
                $answers[$chost] = 'error:connect-' . (int) $errno;
            }
            $miss[] = $chost . '(' . $errno . ')';
            $refused[] = $chost;
        }
        self::loopback_remember('', $refused);
        
        error_log('[WPC LoopbackOpen] all_rungs_miss port=' . $port . ' tries=' . implode(',', $miss));
        return false;
    }

    
















    public static function wpc_bulk_v2_fire_loopback()
    {
        if (wpc_bulk_compress_error() !== '') { return false; }
        
        $q = self::wpc_bulk_queue_read();
        if (empty($q['queue'])
            && !(get_option('wps_ic_bulk_process') && !empty(self::wpc_bulk_inflight_ids()))) { return false; }
        
        self::wpc_bulk_drain_cron_arm();
        
        
        if (($lock_ts = (int) get_transient('wpc_bulk_compress_draining')) > 0) {
            set_transient('wpc_bulk_compress_redrain_pending', time(), 60);
            return false;
        }
        
        
        if ((int) get_transient('wpc_bulk_loopback_unconfirmed') > 0) {
            return false;
        }
        set_transient('wpc_bulk_compress_draining', time(), 15);
        $apikey = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        if ($apikey === '') {
            delete_transient('wpc_bulk_compress_draining');
            self::wpc_bulk_drain_stalled('no-apikey');
            return false;
        }
        $ts  = time();
        $sig = hash_hmac('sha256', 'wpc_bulk_compress_drain.' . $ts, $apikey); 
        $url   = admin_url('admin-ajax.php');
        $parts = wp_parse_url($url);                                           
        if (empty($parts['host'])) { delete_transient('wpc_bulk_compress_draining'); return false; }
        $is_https = (!empty($parts['scheme']) && $parts['scheme'] === 'https');
        $port = $is_https ? 443 : 80;
        $host = (string) $parts['host'];
        $path = (!empty($parts['path']) ? $parts['path'] : '/') . '?action=wpc_bulk_v2_drain_loop';
        $body = http_build_query(['t' => $ts, 'sig' => $sig]);
        $req  = "POST {$path} HTTP/1.1\r\nHost: {$host}\r\nContent-Type: application/x-www-form-urlencoded\r\n"
              . "Content-Length: " . strlen($body) . "\r\nConnection: close\r\nUser-Agent: WPCBulkCompressDrain/1.0\r\n\r\n" . $body;


        $fp = self::wpc_loopback_open_socket($host, $port, $is_https, 0.2);
        if (!$fp) {
            delete_transient('wpc_bulk_compress_draining');
            error_log('[WPC BulkCompressDrain] loopback_connect_failed host=' . $host . ' port=' . $port);
            self::wpc_bulk_drain_stalled('loopback-refused', ['host' => $host]);
            return false;
        }
        @fwrite($fp, $req);
        $answer = self::wpc_loopback_read_answer($fp, (float) apply_filters('wpc_loopback_confirm_timeout', 2.5, 'wpc_bulk_v2_drain_loop', 0));
        @fclose($fp);
        if (!self::wpc_loopback_answer_queued($answer)) {
            delete_transient('wpc_bulk_compress_draining');
            set_transient('wpc_bulk_loopback_unconfirmed', time(), 10 * MINUTE_IN_SECONDS);
            $status = preg_match('#^HTTP/\S+\s+(\d{3})#', $answer, $m) ? (int) $m[1] : 0;
            self::wpc_bulk_drain_stalled('loopback-unconfirmed', ['host' => $host, 'status' => $status]);
            return false;
        }
        delete_transient('wpc_bulk_loopback_unconfirmed');
        delete_transient('wpc_bulk_compress_redrain_pending');
        return true;
    }

    
    public static function wpc_loopback_answer_queued($answer)
    {
        return (bool) preg_match('#^HTTP/\d(?:\.\d)?\s+2\d\d\b#', (string) $answer)
            && (bool) preg_match('#\r\n\r\n(?:[0-9a-fA-F]+\r\n)?queued#', (string) $answer);
    }

    
    public static function wpc_loopback_read_answer($fp, $budget)
    {
        $budget = max(0.1, (float) $budget);
        $deadline = microtime(true) + $budget;
        @stream_set_timeout($fp, (int) floor($budget), (int) (($budget - floor($budget)) * 1000000));
        $buf = '';
        while (microtime(true) < $deadline && strlen($buf) < 1024) {
            $chunk = @fread($fp, 512);
            if ($chunk === false || $chunk === '') {
                $meta = @stream_get_meta_data($fp);
                if (@feof($fp) || !empty($meta['timed_out'])) { break; }
                usleep(20000);
                continue;
            }
            $buf .= $chunk;
            if (self::wpc_loopback_answer_queued($buf)) { break; }
        }
        return $buf;
    }

    




    public static function wpc_bulk_drain_cron_arm($delay = 60)
    {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')) { return; }
        if (!wp_next_scheduled(self::BULK_DRAIN_CRON)) {
            wp_schedule_single_event(time() + max(1, (int) $delay), self::BULK_DRAIN_CRON);
        }
    }

    
    public static function wpc_bulk_has_work()
    {
        $q = self::wpc_bulk_queue_read();
        return !empty($q['queue']) || !empty(self::wpc_bulk_inflight_ids());
    }

    
    public static function wpc_bulk_drain_cron_run()
    {
        $bp = get_option('wps_ic_bulk_process');
        if (empty($bp) || ($bp['driver'] ?? '') !== 'v2' || ($bp['status'] ?? '') !== 'compressing') { return; }
        @wpc_host_call('ignore_user_abort', true);
        self::run_compress_drain_slice();
    }

    





    public static function wpc_bulk_drain_stalled($reason, array $fields = [])
    {
        $reason = (string) $reason;
        $seen = get_transient('wpc_bulk_drain_stalled_seen');
        $seen = is_array($seen) ? $seen : [];
        if (isset($seen[$reason]) && (int) $seen[$reason] > time() - 10 * MINUTE_IN_SECONDS) { return; }
        $seen[$reason] = time();
        set_transient('wpc_bulk_drain_stalled_seen', $seen, 10 * MINUTE_IN_SECONDS);
        $q = self::wpc_bulk_queue_read();
        $fields = ['reason' => $reason, 'queued' => is_array($q) ? count((array) ($q['queue'] ?? [])) : 0] + $fields;
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('bulk-drain-stalled', '', '', $fields);
        }
        error_log('[WPC Bulk] drain stalled reason=' . $reason);
    }


    public function wpc_bulk_v2_drain()
    {
        self::wpc_require_ajax_nonce();
        if (!current_user_can('manage_wpc_settings')) {
            wp_die('', '', ['response' => 403]);
        }
        self::run_compress_drain_slice();
        wp_die('', '', ['response' => 200]);
    }

    




    public function wpc_bulk_v2_drain_loop()
    {
        
        $apikey = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        $ts     = isset($_POST['t']) ? (int) $_POST['t'] : 0;
        $sig    = isset($_POST['sig']) ? (string) $_POST['sig'] : '';
        if ($apikey === '' || $ts <= 0 || $sig === '' || abs(time() - $ts) > 60) { http_response_code(401); exit('auth'); }
        $expected = hash_hmac('sha256', 'wpc_bulk_compress_drain.' . $ts, $apikey); 
        if (!hash_equals($expected, $sig)) { http_response_code(401); exit('sig'); }
        if (function_exists('wpc_cmd_census')) { wpc_cmd_census(wpc_cmd_door(), 'self-hmac'); }
        
        
        @wpc_host_call('ignore_user_abort', true);
        
        
        http_response_code(200);
        echo 'queued';
        if (!(function_exists('wpc_finish_request') && wpc_finish_request())) {
            wpc_close_output_buffers(true);
            @flush();
        }
        @wpc_host_call('set_time_limit', 60); 
        self::run_compress_drain_slice();
        exit;
    }

    private static function run_compress_drain_slice()
    {
        if (wpc_bulk_compress_error() !== '') { return; }
        delete_transient('wpc_bulk_compress_draining');
        if (!get_option('wps_ic_bulk_process')) {
            
            return;
        }

        if (function_exists('wpc_raise_memory_limit')) {
            wpc_raise_memory_limit('512M');
        }
        @ini_set('max_execution_time', '60');
        @wpc_host_call('ignore_user_abort', true);

        global $wpdb;
        
        
        $got = wpc_worker_lock('wpc_bulk_v2_chain', 0) ? 1 : 0;
        if (!$got) {
            
            
            self::wpc_bulk_drain_cron_arm();
            return;
        }

        $pipeline_depth = max(1, (int) apply_filters('wpc_bulk_depth', defined('WPC_BULK_DEPTH') ? WPC_BULK_DEPTH : 4));
        $batch_K       = defined('WPC_BULK_K') ? max(1, (int) WPC_BULK_K) : $pipeline_depth;


        $wall_budget_s = 45.0;


        $sequential = (bool) get_option('wpc_bulk_sequential', 0);
        if ($sequential) {
            $batch_K = 1;


            $wall_budget_s = 30.0;
        }
        $started       = microtime(true);
        $iter_count    = 0;
        $service_hold  = null;

        try {
            while ((microtime(true) - $started) < $wall_budget_s) {


                if (wpc_bulk_compress_error() !== '' || get_transient('wpc_bulk_stop_signal') || !get_option('wps_ic_bulk_process')) {
                    error_log('[WPC Bulk] drain paused mid-iteration');
                    break;
                }
                
                if (function_exists('wpc_bulk_heartbeat_touch')) { wpc_bulk_heartbeat_touch(); }
                
                
                $mem_guard = function_exists('wpc_memory_guard_bytes') ? wpc_memory_guard_bytes() : PHP_INT_MAX;
                if (memory_get_usage(true) > $mem_guard) {
                    error_log('[WPC Bulk] drain slice mem-cap break usage=' . memory_get_usage(true) . ' guard=' . $mem_guard);
                    break;
                }
                if (function_exists('wpc_v2_is_store_broken_active') && wpc_v2_is_store_broken_active()) {
                    set_transient('wpc_bulk_stop_signal', 1, 600);
                    error_log('[WPC Bulk] HALT — broken-store flag armed (DB writes not persisting); bulk stopped, admin notice live');
                    break;
                }
                
                
                
                
                $service_hold = wps_ic_image_optimize::service_hold();
                if ($service_hold !== null) {
                    break;
                }
                $queue_data = self::wpc_bulk_queue_read();
                if (empty($queue_data['queue'])) {

                    if (!$sequential && !empty(self::wpc_bulk_inflight_ids())) {
                        if (!self::wpc_drain_bulk_pipeline()) {
                            break;
                        }
                        continue;
                    }
                    self::wpc_bulk_status_count();
                    self::wpc_bulk_ledger_close();
                    delete_option('wps_ic_bulk_process');
                    delete_transient('wps_ic_bulk_running');
                    delete_option(WPC_BULK_INFLIGHT_OPTION);
                    set_transient('wps_ic_bulk_done', true, 60);
                    break;
                }

                $free_slots = $batch_K;
                if (!$sequential) {
                    $free_slots = $pipeline_depth - count(self::wpc_bulk_inflight_ids());
                    if ($free_slots <= 0) {
                        if (!self::wpc_drain_bulk_pipeline()) {
                            break;
                        }
                        continue;
                    }
                }
                
                $batch = array_map('intval', array_slice($queue_data['queue'], 0, min($batch_K, $free_slots)));
                $queue_data['queue'] = array_values(array_slice($queue_data['queue'], count($batch)));
                self::wpc_bulk_queue_write($queue_data);

                
                $session_ids = get_transient('wpc_bulk_session_ids') ?: [];
                foreach ($batch as $id) {
                    $session_ids[] = $id;
                }
                set_transient('wpc_bulk_session_ids', $session_ids, 2 * HOUR_IN_SECONDS);

                
                
                
                $preps = [];
                $held_back = [];
                $compress = new wps_local_compress();
                $ledger = self::wpc_bulk_ledger_get();
                foreach ($batch as $id) {


                    if (get_post_meta($id, 'wps_ic_exclude_live', true) === 'true') {
                        error_log('[WPC Bulk] SKIPPED image=' . $id . ' — excluded mid-bulk');
                        self::wpc_bulk_ledger_mark($id, 'skipped', 'excluded');
                        continue;
                    }
                    $refused_by = wps_ic_image_optimize::admit($id, 'bulk');
                    if ($refused_by === 'service-hold') {
                        $held_back[] = $id;
                        continue;
                    }
                    if ($refused_by !== null) {
                        self::wpc_bulk_ledger_mark($id, self::wpc_bulk_ledger_state_for_refusal($refused_by), $refused_by);
                        continue;
                    }
                    $backup = $compress->backup_result($id);
                    if ($backup === 'source-missing') {
                        
                        
                        self::wpc_bulk_ledger_mark($id, 'skipped', 'source-missing');
                        continue;
                    }
                    if ($backup !== 'ok') {
                        error_log('[WPC Bulk] SKIPPED image=' . $id . ' — backup failed');
                        if (function_exists('wpc_v2_bump_attempts')) { wpc_v2_bump_attempts($id, 'backup_failed'); }
                        self::wpc_bulk_ledger_mark($id, 'skipped', 'backup-failed');
                        continue;
                    }
                    $preps[$id] = [
                        'triggerContext' => 'bulk-compress',
                        'run_id'         => $ledger !== false ? (string) $ledger['run_id'] : '',
                    ];
                }

                if (!empty($preps)) {
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('bulk-batch', '', '', ['n' => count($preps), 'ids' => implode(',', array_slice(array_keys($preps), 0, 12))]);
                    }
                    $dispatched = wps_ic_image_optimize::dispatch_batch($preps, 'bulk');
                    $inflight_ids = get_option(WPC_BULK_INFLIGHT_OPTION);
                    if (!is_array($inflight_ids)) { $inflight_ids = []; }
                    foreach ($dispatched['refused'] as $refused_id => $refused_by) {
                        if ($refused_by === 'service-hold') {
                            $held_back[] = (int) $refused_id;
                            continue;
                        }
                        self::wpc_bulk_ledger_mark((int) $refused_id, self::wpc_bulk_ledger_state_for_refusal($refused_by), $refused_by);
                    }
                    foreach ($dispatched['failed'] as $failed_id => $error) {
                        error_log('[WPC Bulk] FAILED image=' . $failed_id . ' — ' . $error);
                        if ($error === 'pool_full' || $error === 'invalid_apikey') {
                            $held_back[] = (int) $failed_id;   
                            continue;
                        }
                        self::wpc_bulk_ledger_mark((int) $failed_id, 'skipped', (string) $error);
                    }
                    foreach ($dispatched['sent'] as $sent_id) {
                        $inflight_ids[(int) $sent_id] = time();
                        self::wpc_bulk_ledger_mark((int) $sent_id, 'inflight', in_array((int) $sent_id, $dispatched['deduplicated'], true) ? wps_ic_image_optimize::DEDUPLICATED : '');
                    }
                    update_option(WPC_BULK_INFLIGHT_OPTION, $inflight_ids, false);


                    if (function_exists('wpc_v2_pull_enabled') && wpc_v2_pull_enabled()) {
                        $drain_deadline = (int) (microtime(true) * 1000) + 60000;
                        $current_deadline = (int) get_option('wpc_v2_drain_alive_until_ms', 0);
                        if ($drain_deadline > $current_deadline) {
                            update_option('wpc_v2_drain_alive_until_ms', $drain_deadline, false);
                        }
                        if (function_exists('wpc_v2_pull_drain_fire')) {
                            wpc_v2_pull_drain_fire();
                        }
                    }


                    self::wpc_bulk_status_count();
                }
                if (!empty($held_back)) {
                    
                    $queue_data = self::wpc_bulk_queue_read();
                    $rest = is_array($queue_data) && isset($queue_data['queue']) ? array_map('intval', (array) $queue_data['queue']) : [];
                    $queue_data = is_array($queue_data) ? $queue_data : [];
                    $queue_data['queue'] = array_values(array_unique(array_merge($held_back, $rest)));
                    self::wpc_bulk_queue_write($queue_data);
                }
                $iter_count++;


                if (!$sequential && !empty($preps)) {
                    self::wpc_drain_bulk_pipeline();
                }
                
                if ($sequential && !empty($preps)) {
                    $wait_img_id    = (int) array_keys($preps)[0];
                    $wait_start     = microtime(true);
                    $wait_max_s     = 25.0;
                    while (true) {
                        
                        if ((microtime(true) - $started) >= $wall_budget_s) break;
                        if ((microtime(true) - $wait_start) >= $wait_max_s) break;
                        if (get_transient('wpc_bulk_stop_signal')) break;

                        wp_cache_delete($wait_img_id, 'post_meta');


                        $status = get_post_meta($wait_img_id, 'ic_status', true);
                        if ($status === 'compressed' || $status === 'failed') break;
                        $ic_c = get_post_meta($wait_img_id, 'ic_compressing', true);
                        $ic_c_status = is_array($ic_c) ? ($ic_c['status'] ?? '') : '';
                        if ($ic_c_status === 'compressed') break;

                        usleep(250000); 
                    }
                }
            }
        } finally {
            wpc_worker_unlock('wpc_bulk_v2_chain');
        }


        if ($service_hold === null) {
            $service_hold = wps_ic_image_optimize::service_hold();
        }
        if ($service_hold !== null && get_option('wps_ic_bulk_process')) {
            
            self::wpc_bulk_drain_cron_arm(max(10, (int) $service_hold['until'] - time() + 1));
            error_log('[WPC Bulk] drain holding for the service: ' . (string) ($service_hold['reason'] ?? '') . ' until ' . (int) $service_hold['until']);
            return;
        }

        $queue_data = self::wpc_bulk_queue_read();
        $redrain    = (int) get_transient('wpc_bulk_compress_redrain_pending') > 0;
        if ($redrain) { delete_transient('wpc_bulk_compress_redrain_pending'); }


        $chain_ok = true;
        if (!empty($queue_data['queue']) && is_array($queue_data['queue'])) {
            $queue_signature = md5((string) $queue_data['queue'][0] . ':' . count($queue_data['queue'])
                . ':' . count(self::wpc_bulk_inflight_ids()));
            $state_file  = '';
            $journal_dir = function_exists('wpc_v2_journal_root') ? wpc_v2_journal_root(true) : '';
            if ($journal_dir !== '') {
                $state_file = $journal_dir . '/.bulk_state';
            }
            if ($state_file !== '') {
                $bulk_state = json_decode((string) @file_get_contents($state_file), true);
                $repeat_count = (is_array($bulk_state) && isset($bulk_state['sig']) && $bulk_state['sig'] === $queue_signature)
                    ? (int) $bulk_state['reps'] + 1 : 1;
                wpc_fs_put($state_file, json_encode(['sig' => $queue_signature, 'reps' => $repeat_count]));
                if ($repeat_count >= 3) {
                    $chain_ok = false;
                    error_log(sprintf('[WPC Bulk] no-progress x%d (queue head/len unchanged) — self-chain halted; the cron retries once a minute', $repeat_count));
                    self::wpc_bulk_drain_stalled('no-progress', ['slices' => $repeat_count]);
                }
            }
        }
        $drain_tail = empty($queue_data['queue']) && get_option('wps_ic_bulk_process')
            && !empty(self::wpc_bulk_inflight_ids());
        if (($chain_ok && !empty($queue_data['queue'])) || $redrain || $drain_tail) {
            self::wpc_bulk_v2_fire_loopback();
        } elseif (!empty($queue_data['queue']) && get_option('wps_ic_bulk_process')) {
            
            self::wpc_bulk_drain_cron_arm();
        }

        error_log(sprintf('[WPC Bulk] drain slice complete iters=%d K=%d wall=%.2fs',
            $iter_count, $batch_K, microtime(true) - $started));
    }


    public static function wpc_bulk_queue_read()
    {
        $o = get_option('wpc_bulk_queue199');
        if (is_array($o) && isset($o['queue'])) {
            return $o;
        }
        $t = get_transient('wps_ic_compress_queue');
        return (is_array($t) && isset($t['queue'])) ? $t : false;
    }

    public static function wpc_bulk_queue_write($data)
    {
        if (!is_array($data)) {
            delete_option('wpc_bulk_queue199');
            delete_transient('wps_ic_compress_queue');
            return;
        }
        update_option('wpc_bulk_queue199', $data, false);
        set_transient('wps_ic_compress_queue', $data, HOUR_IN_SECONDS);
    }

    public static function wpc_bulk_inflight_ids()
    {
        $m = get_option(WPC_BULK_INFLIGHT_OPTION);
        if (!is_array($m)) {
            $m = [];
        }
        $out = [];
        foreach ($m as $id => $ts) {
            $id = (int) $id;
            if ($id <= 0 || (time() - (int) $ts) > (int) apply_filters('wpc_bulk_slot_ttl', 120)) {
                continue;
            }
            wp_cache_delete($id, 'post_meta');
            $st = get_post_meta($id, 'ic_compressing', true);
            $sv = is_array($st) && !empty($st['status']) ? (string) $st['status'] : '';
            if ($sv !== 'optimizing' && $sv !== 'queueing') {
                continue;
            }
            $exp = is_array($st) ? (int) ($st['expected_variants'] ?? 0) : 0;
            if ($exp > 0) {
                $vs = get_post_meta($id, 'ic_local_variants', true);
                $acc = 0;
                if (is_array($vs)) {
                    foreach ($vs as $v) {
                        if (is_array($v) && (!empty($v['size']) || !empty($v['bg_no_improvement']))) $acc++;
                    }
                }
                if ($acc >= $exp) {
                    update_post_meta($id, 'ic_compressing', ['status' => 'compressed']);
                    update_post_meta($id, 'ic_status', 'compressed');
                    error_log('[WPC Bulk] slot released on accounting imageID=' . $id . ' acc=' . $acc . '/' . $exp . ' (status flip was transient-held)');
                    continue;
                }
            }
            $out[$id] = (int) $ts;
        }
        if ($out !== $m) {
            update_option(WPC_BULK_INFLIGHT_OPTION, $out, false);
        }
        return $out;
    }

    public static function wpc_bulk_ledger_get()
    {
        $l = get_option('wpc_bulk_run_ledger');
        return (is_array($l) && !empty($l['run_id'])) ? $l : false;
    }

    public static function wpc_bulk_ledger_init(array $ids)
    {
        $l = [
            'run_id'  => 'r' . dechex(time()) . substr(md5(uniqid('', true)), 0, 6),
            'started' => time(),
            'images'  => [],
        ];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $l['images'][$id] = ['st' => 'queued', 'ts' => time()];
            }
        }
        update_option('wpc_bulk_run_ledger', $l, false);
        if (defined('WPC_BULK_DEBUG') && WPC_BULK_DEBUG) {
            error_log('[WPC BulkLedger] init run=' . $l['run_id'] . ' images=' . count($l['images']));
        }
        return $l['run_id'];
    }

    






    public static function wpc_bulk_ledger_mark($id, $st, $why = '')
    {
        $id = (int) $id;
        if ($id <= 0 || !in_array($st, ['queued', 'inflight', 'verified', 'parked', 'skipped'], true)) {
            return;
        }
        $l = self::wpc_bulk_ledger_get();
        if ($l === false) {
            return;
        }
        $prev = isset($l['images'][$id]['st']) ? (string) $l['images'][$id]['st'] : '';
        if ($prev === $st || $prev === 'verified') {
            return;
        }
        $row = ['st' => $st, 'ts' => time()];
        if ($st === 'inflight' || !empty($l['images'][$id]['sent'])) {
            $row['sent'] = 1;
        }
        if (($st === 'inflight' && $why === 'deduplicated') || !empty($l['images'][$id]['dedup'])) {
            $row['dedup'] = 1;
            $why = '';
        }
        if ($why !== '') {
            $row['why'] = (string) $why;
        }
        $l['images'][$id] = $row;
        update_option('wpc_bulk_run_ledger', $l, false);
        if (defined('WPC_BULK_DEBUG') && WPC_BULK_DEBUG) {
            error_log('[WPC BulkLedger] image=' . $id . ' ' . ($prev === '' ? '(new)' : $prev) . '->' . $st . ' run=' . $l['run_id']);
        }
    }

    public static function wpc_bulk_ledger_close()
    {
        $l = self::wpc_bulk_ledger_get();
        if ($l === false) {
            return 0;
        }
        $n = 0;
        foreach ($l['images'] as $lid => $row) {
            $lst = is_array($row) && isset($row['st']) ? (string) $row['st'] : '';
            if ($lst === 'queued' || $lst === 'inflight') {
                $l['images'][(int) $lid] = ['st' => 'skipped', 'ts' => time()] + (!empty($row['sent']) ? ['sent' => 1] : []) + (!empty($row['dedup']) ? ['dedup' => 1] : []);
                $n++;
            }
        }
        if ($n > 0) {
            update_option('wpc_bulk_run_ledger', $l, false);
            error_log('[WPC BulkLedger] run closed — ' . $n . ' unfinished image(s) marked skipped (retry on next bulk run)');
        }
        return $n;
    }

    public static function wpc_wire_doctor_report($urlKey, $html)
    {
        $lanes = [];
        $set = get_option(WPS_IC_SETTINGS);
        $set = is_array($set) ? $set : [];
        $cd = defined('WPS_IC_CRITICAL') ? rtrim(WPS_IC_CRITICAL, '/') . '/' . $urlKey . '/' : '';

        
        
        
        
        foreach (['desktop', 'mobile'] as $dv) {
            $crit_blob = $cd !== '' ? (string) @file_get_contents($cd . 'critical_' . $dv . '.css') : '';
            $crit_paints = $crit_blob !== '' && class_exists('wps_rewriteLogic') && wps_rewriteLogic::crit_payload_present($crit_blob);
            $lanes['crit_' . $dv] = [
                'verdict' => $crit_paints ? 'PASS' : 'FAIL',
                'detail'  => $crit_paints ? 'crit on disk, ' . strlen($crit_blob) . ' bytes, parks'
                    : ($crit_blob === '' ? 'no crit artifact on disk' : 'crit on disk paints nothing (faces/comments only)'),
            ];
            if (!$crit_paints) {
                $lanes['crit_' . $dv]['fix'] = 'Refresh Auto Mode / wait for land';
            }
        }
        if (function_exists('wpc_crit_bypass_active') && wpc_crit_bypass_active($urlKey)) {
            $lanes['crit_desktop']['detail'] = (isset($lanes['crit_desktop']['detail']) ? $lanes['crit_desktop']['detail'] : '') . ' | BYPASS WINDOW ACTIVE';
        }

        $ucs_on = !empty($set['used-css']) && $set['used-css'] == '1';
        $tpl = $cd !== '' ? trim((string) @file_get_contents($cd . 'used_tpl.txt')) : '';
        
        
        
        
        if ($tpl === '' && function_exists('wpc_dispatch_tpl_key')) {
            $dispatch_tpl_candidate = (string) wpc_dispatch_tpl_key($urlKey);
            if ($dispatch_tpl_candidate !== '' && function_exists('wpc_used_css_path') && @is_readable(wpc_used_css_path($dispatch_tpl_candidate))) {
                $tpl = $dispatch_tpl_candidate;
                if ($cd !== '' && function_exists('wpc_crit_meta_write')) {
                    wpc_crit_meta_write($cd . 'used_tpl.txt', $tpl);
                }
            }
        }
        $ucs_file = ($tpl !== '' && function_exists('wpc_used_css_path')) ? wpc_used_css_path($tpl) : '';
        if (function_exists('wpc_used_css_observation_on') && wpc_used_css_observation_on()) {
            $retry = $ucs_file !== '' ? json_decode((string) @file_get_contents((string) preg_replace('/\.css$/', '.retry.json', $ucs_file)), true) : null;
            $busy = $cd !== '' ? json_decode((string) @file_get_contents($cd . 'used_css_retry.json'), true) : null;
            if (is_array($busy)) { $retry = $busy + (is_array($retry) ? $retry : []); }
            if (is_array($retry)) {
                $retry['verdict'] = !empty($retry['busy']) || !empty($retry['giveup']) ? 'WARN' : 'INFO';
                $retry['detail'] = !empty($retry['busy']) ? 'retry ' . $retry['why'] . ', tick due ' . (int) $retry['due']
                    : 'observation ' . (string) ($retry['obs'] ?? '') . ', attempts ' . (int) ($retry['attempts'] ?? 0) . (!empty($retry['giveup']) ? ', giveup' : '');
                $lanes['used_css_retry'] = $retry;
            }
        }
        $crit_on = !empty($set['critical']['css']) && $set['critical']['css'] == '1';
        if (!$ucs_on && $crit_on && !isset($set['used-css'])) {
            $lanes['used_css'] = ['verdict' => 'FAIL',
                'detail' => 'PILLAR DRIFT: Optimize CSS is ON but the used-css rider is unset (saved pre-.148)',
                'fix' => 'toggle Optimize CSS off/on (rewrites the .825 rider), then Refresh'];
        } elseif (!$ucs_on) {
            $lanes['used_css'] = ['verdict' => 'FAIL', 'detail' => 'setting OFF — originals restore post-paint (~30-40 rows)', 'fix' => 'enable Used CSS (Optimize CSS pillar) + Refresh'];
        } elseif ($ucs_file !== '' && @is_readable($ucs_file)) {
            $lanes['used_css'] = ['verdict' => 'PASS', 'detail' => 'tpl ' . $tpl . ' landed'];
            
            
            
            if (function_exists('wpc_heal_stored_css_host_twins')) {
                $twin_hosts_healed = 0; $twin_files_healed = 0;
                foreach (['', 'desktop', 'mobile'] as $sheet_device) {
                    $sheet_path = wpc_used_css_path($tpl, $sheet_device);
                    if ($sheet_path === '' || !@is_readable($sheet_path)) { continue; }
                    $sheet_css = (string) @file_get_contents($sheet_path);
                    if ($sheet_css === '') { continue; }
                    $healed_css = wpc_heal_stored_css_host_twins($sheet_css);
                    if (function_exists('wpc_strip_used_css_font_faces')) { $healed_css = wpc_strip_used_css_font_faces($healed_css); }
                    if (function_exists('wpc_park_used_css_backgrounds')) { $healed_css = wpc_park_used_css_backgrounds($healed_css); }
                    if (is_string($healed_css) && $healed_css !== $sheet_css) {
                        $sheet_tmp = $sheet_path . '.tmp.' . wpc_tmp_token();
                        if (wpc_fs_put($sheet_tmp, $healed_css, LOCK_EX) !== false && @rename($sheet_tmp, $sheet_path)) {
                            $twin_files_healed++;
                            $twin_hosts_healed += substr_count($sheet_css, '://') - substr_count($healed_css, '://');
                        } else {
                            @unlink($sheet_tmp);
                        }
                    }
                }
                if ($twin_files_healed > 0) {
                    $lanes['used_css']['twin_heal'] = 'healed ' . $twin_files_healed . ' stored file(s) - purge HTML cache so the mint links the new ?uv=';
                    if (function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('doctor-twin-healed', (string) $urlKey, '', ['files' => $twin_files_healed, 'tpl' => $tpl]);
                    }
                } else {
                    $foreign_residue = 0;
                    foreach (['', 'desktop', 'mobile'] as $sheet_device) {
                        $sheet_path = wpc_used_css_path($tpl, $sheet_device);
                        if ($sheet_path !== '' && @is_readable($sheet_path)) {
                            $residue_css = (string) @file_get_contents($sheet_path);
                            if (preg_match_all('#url\(\s*["\']?https?://([^/"\')\s]+)/wp-content/#i', $residue_css, $residue_host_matches)) {
                                foreach ($residue_host_matches[1] as $residue_host) {
                                    if (strcasecmp($residue_host, (string) parse_url(home_url('/'), PHP_URL_HOST)) !== 0) { $foreign_residue++; }
                                }
                            }
                        }
                    }
                    $lanes['used_css']['twin_heal'] = $foreign_residue > 0
                        ? 'FOREIGN RESIDUE: ' . $foreign_residue . ' foreign-host urls remain (no local twin or serve-on)'
                        : 'clean (no foreign-host urls in stored css)';
                }
            }
            if (function_exists('wpc_used_css_sheets_land') && function_exists('wpc_used_css_load_sheets')) {
                if (!wpc_used_css_load_sheets($tpl)) {
                    $lanes['used_css']['sheets'] = wpc_used_css_sheets_land($cd, $tpl) ? 'landed-now (droplist arms on next mint - purge HTML cache)' : 'NO MANIFEST (originals will restore; droplist inert)';
                } else {
                    $sheet_manifest = wpc_used_css_load_sheets($tpl);
                    $lanes['used_css']['sheets'] = count($sheet_manifest) < 3
                        ? 'THIN manifest (n=' . count($sheet_manifest) . ') - service sheets enumeration incomplete; droplist cannot drop; combine lane covers the restore'
                        : 'present (droplist active, n=' . count($sheet_manifest) . ')';
                }
            }
        } else {
            $lanes['used_css'] = ['verdict' => 'PENDING', 'detail' => 'setting on, no template landed (tpl=' . ($tpl === '' ? 'none' : $tpl) . ')',
                'fix' => 'pointer artifacts{} consume lands it on the next tick; check log pointer-usedcss-landed / pointer-artifacts-unmatched'];
            
            
            if (defined('WPS_IC_CRITICAL_API_URL') && function_exists('home_url')) {
                $pluginOptions = (array) get_option(defined('WPS_IC_OPTIONS') ? WPS_IC_OPTIONS : 'wps_ic');
                if (!empty($pluginOptions['api_key'])) {
                    $latestAnswer = wp_remote_get(wpc_crit_service_read_url('/v2/latest', ['url' => home_url('/'), 'apikey' => (string) $pluginOptions['api_key']],
                        ltrim((string) (new wps_ic_url_key())->setup(home_url('/')), '/')), ['timeout' => 6]);
                    $latestCode = !is_wp_error($latestAnswer) ? (int) wp_remote_retrieve_response_code($latestAnswer) : 0;
                    $latestJson = $latestCode === 200 ? json_decode((string) wp_remote_retrieve_body($latestAnswer), true) : null;
                    $latestKeyForeign = is_array($latestJson) && function_exists('wpc_crit_latest_key_foreign')
                        && wpc_crit_latest_key_foreign($latestJson, home_url('/'));
                    if ($latestKeyForeign && function_exists('wpc_cache_first_log')) {
                        wpc_cache_first_log('crit-latest-key-mismatch', (string) $urlKey, home_url('/'), ['via' => 'doctor']);
                    }
                    if (is_array($latestJson) && !$latestKeyForeign) {
                        if (function_exists('wpc_rum_sample_store')) {
                            wpc_rum_sample_store($latestJson);
                        }
                        $latestArtifacts = isset($latestJson['artifacts']) && is_array($latestJson['artifacts']) ? $latestJson['artifacts'] : [];
                        $lanes['used_css']['latest_probe'] = [
                            'ready'          => (int) !empty($latestJson['ready']),
                            'artifact_keys'  => implode(',', array_slice(array_keys($latestArtifacts), 0, 14)),
                            'used_css_url'   => !empty($latestArtifacts['used_css']) ? 'present' : 'ABSENT',
                            'tpl_derivable'  => (!empty($latestArtifacts['tpl_key']) || !empty($latestJson['tpl_key'])
                                || (!empty($latestArtifacts['used_css_mobile']) && strpos((string) $latestArtifacts['used_css_mobile'], 'tpl-') !== false)) ? 'yes'
                                : ((function_exists('wpc_dispatch_tpl_key') && wpc_dispatch_tpl_key($urlKey) !== '') ? 'local-tpl' : 'NO-and-no-local-tpl-yet'),
                        ];
                        
                        
                        
                        
                        $latest_used_css_url = '';
                        foreach ([$latestArtifacts, $latestJson] as $latest_source) {
                            foreach (['used_css_url', 'used_css', 'usedCss'] as $latest_key) {
                                if ($latest_used_css_url === '' && !empty($latest_source[$latest_key]) && is_string($latest_source[$latest_key])
                                    && strpos($latest_source[$latest_key], 'http') === 0) {
                                    $latest_used_css_url = trim($latest_source[$latest_key]);
                                }
                            }
                        }
                        $latest_tpl_key = function_exists('wpc_dispatch_tpl_key') ? (string) wpc_dispatch_tpl_key($urlKey) : '';
                        $latest_is_home = class_exists('wps_ic_url_key') && $urlKey === (string) (new wps_ic_url_key())->setup(home_url('/'));
                        if ($latest_used_css_url !== '' && $latest_tpl_key !== '' && !$latest_is_home) {
                            $lanes['used_css']['latest_probe']['usedcss-skipped'] = 'not-home';
                        } elseif ($latest_used_css_url !== '' && $latest_tpl_key !== '' && function_exists('wpc_crit_purge_stale_home') && wpc_crit_purge_stale_home((string) $urlKey)) {
                            $lanes['used_css']['latest_probe']['usedcss-skipped'] = 'purge-hold';
                        } elseif ($latest_used_css_url !== '' && $latest_tpl_key !== '' && $cd !== '' && function_exists('wpc_used_css_fetch') && function_exists('wpc_used_css_land_generation')
                            && function_exists('wpc_used_css_path') && !@is_readable(wpc_used_css_path($latest_tpl_key))) {
                            if (function_exists('wpc_crit_meta_write')) {
                                wpc_crit_meta_write($cd . 'used_tpl.txt', $latest_tpl_key);
                            }
                            $latest_fetch_why = '';
                            $latest_landed = false;
                            $latest_lanes = ['union' => $latest_used_css_url];
                            foreach (['mobile', 'desktop'] as $latest_device) {
                                foreach ([$latestArtifacts, $latestJson] as $latest_source) {
                                    foreach (['used_css_' . $latest_device, 'used_css_' . $latest_device . '_url'] as $latest_key) {
                                        if (empty($latest_lanes[$latest_device]) && !empty($latest_source[$latest_key]) && is_string($latest_source[$latest_key])
                                            && strpos($latest_source[$latest_key], 'http') === 0) {
                                            $latest_lanes[$latest_device] = trim($latest_source[$latest_key]);
                                        }
                                    }
                                }
                            }
                            $latest_land_opts = ['key' => (string) $urlKey, 'via' => 'doctor', 'purge' => false];
                            if (function_exists('wpc_used_css_observation_on') && wpc_used_css_observation_on()) { $latest_land_opts = wpc_used_css_observation_opts($latest_land_opts, $latestJson); }
                            $latest_land = wpc_used_css_land_generation($cd, $latest_tpl_key, $latest_lanes, $latest_land_opts);
                            $latest_landed = !empty($latest_land['pulled']) && empty($latest_land['failed']);
                            $latest_fetch_why = isset($latest_land['lanes']['union']['why']) ? (string) $latest_land['lanes']['union']['why'] : '';
                            if ($latest_landed && function_exists('wpc_used_css_scoped_purge')) { wpc_used_css_scoped_purge($latest_tpl_key); }
                            if ($latest_landed && function_exists('wpc_cache_first_log')) {
                                wpc_cache_first_log('doctor-usedcss-landed', (string) $urlKey, '', ['tpl' => $latest_tpl_key]);
                            }
                            if ($latest_landed && function_exists('wpc_used_css_sheets_land')) {
                                $latest_sheets_url = '';
                                foreach ([$latestArtifacts, $latestJson] as $sheets_source) {
                                    if ($latest_sheets_url === '' && !empty($sheets_source['used_css_sheets']) && is_string($sheets_source['used_css_sheets'])
                                        && strpos($sheets_source['used_css_sheets'], 'http') === 0) {
                                        $latest_sheets_url = trim($sheets_source['used_css_sheets']);
                                    }
                                }
                                $lanes['used_css']['latest_probe']['sheets'] = wpc_used_css_sheets_land($cd, $latest_tpl_key, $latest_sheets_url) ? 'landed' : 'no-manifest';
                            }
                            $lanes['used_css']['latest_probe']['landed_now'] = $latest_landed ? 'yes'
                                : 'fetch-failed:' . ($latest_fetch_why !== '' ? $latest_fetch_why : 'unknown') . ' url=' . substr($latest_used_css_url, 0, 120);
                            if ($latest_landed) {
                                $lanes['used_css']['verdict'] = 'PASS';
                                $lanes['used_css']['detail']  = 'landed by doctor from /v2/latest (tpl ' . $latest_tpl_key . ')';
                                $lanes['used_css']['fix']     = '';
                            }
                        }
                    } else {
                        $lanes['used_css']['latest_probe'] = ['http' => $latestCode, 'body' => $latestKeyForeign ? 'url-key-is-another-page' : 'not-json-or-error'];
                    }
                }
            }
        }

        
        
        
        try {
            $wpc_cflog_file = function_exists('wpc_cflog_path') ? wpc_cflog_path() : '';
            if ($wpc_cflog_file !== '' && @is_readable($wpc_cflog_file)) {
                $wpc_cflog_size = (int) @filesize($wpc_cflog_file);
                $wpc_cflog_handle = @fopen($wpc_cflog_file, 'r');
                $wpc_combine_receipts = [];
                if ($wpc_cflog_handle) {
                    if ($wpc_cflog_size > 65536) { @fseek($wpc_cflog_handle, -65536, SEEK_END); @fgets($wpc_cflog_handle); }
                    while (($wpc_cflog_line = fgets($wpc_cflog_handle)) !== false) {
                        if (strpos($wpc_cflog_line, 'critcombine-receipt') === false
                            && strpos($wpc_cflog_line, 'crit-misses-page-sections') === false) { continue; }
                        $wpc_cflog_row = json_decode(trim($wpc_cflog_line), true);
                        if (is_array($wpc_cflog_row)) {
                            $wpc_combine_receipts[] = gmdate('H:i:s', (int) ($wpc_cflog_row['t'] ?? 0)) . 'Z '
                                . json_encode($wpc_cflog_row['layers'] ?? []);
                        }
                    }
                    @fclose($wpc_cflog_handle);
                }
                if (!empty($wpc_combine_receipts)) {
                    $lanes['critcombine'] = ['verdict' => 'INFO', 'receipts' => array_slice($wpc_combine_receipts, -6)];
                }
            }
        } catch (\Throwable $e) {
        }

        $wpc_nl = !empty($set['nativeLazy']) && $set['nativeLazy'] == '1';
        $wpc_vl = !empty($set['lazy']) && $set['lazy'] == '1';
        $lanes['images_lazy'] = [
            'verdict' => ($wpc_nl || $wpc_vl) ? 'PASS' : 'FAIL',
            'detail'  => 'nativeLazy=' . (int) $wpc_nl . ' viewportLazy=' . (int) $wpc_vl
                . ($wpc_nl && !$wpc_vl ? ' — NOTE: native lazy still fetches near-viewport images in lab runs (huge Chrome threshold); Viewport mode parks BTF for the clean wire' : ''),
            'fix' => ($wpc_nl || $wpc_vl) ? '' : 'enable Native Lazy or Lazy by Viewport',
        ];

        $delay_on = class_exists('wps_ic_js_delay_v3') && is_callable(['wps_ic_js_delay_v3', 'wpc_delay_master_on'])
            ? (bool) wps_ic_js_delay_v3::wpc_delay_master_on(function_exists('wpc_levered_settings') ? wpc_levered_settings($set) : $set) : false;
        $lanes['js_delay'] = ['verdict' => $delay_on ? 'PASS' : 'FAIL', 'detail' => $delay_on ? 'delay master on' : 'delay OFF'];

        
        
        
        
        try {
            $cdn_state = [];
            foreach (['lazy', 'live-cdn', 'css', 'js', 'fonts'] as $cdn_key) {
                $cdn_state[$cdn_key] = isset($set[$cdn_key]) ? (string) $set[$cdn_key] : 'unset';
            }
            foreach (['jpg', 'png', 'gif', 'svg'] as $serve_type) {
                $cdn_state['serve.' . $serve_type] = isset($set['serve'][$serve_type]) ? (string) $set['serve'][$serve_type] : 'unset';
            }
            $cdn_state['ic_custom_cname'] = (string) get_option('ic_custom_cname', '');
            $cdn_state['ic_cdn_zone_name'] = (string) get_option('ic_cdn_zone_name', '');
            $cdn_state['suppressed'] = (function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed()) ? 1 : 0;
            $mintApiUrl = '';
            if (is_string($html) && $html !== '' && preg_match('/"api_url":"([^"]+)"/', $html, $api_url_match)) {
                $mintApiUrl = stripslashes($api_url_match[1]);
            }
            $cdn_state['mint_api_url'] = $mintApiUrl !== '' ? $mintApiUrl : 'absent';
            $servesOn = WPC_Negotiated_Delivery::image_lane_on($set);
            $cdn_leak = ($cdn_state['suppressed'] === 1 || !$servesOn) && $mintApiUrl !== '';
            $lanes['cdn'] = [
                'verdict' => $cdn_leak ? 'FAIL' : 'INFO',
                'detail'  => ($cdn_leak ? 'CDN RESURRECTION: zone emitted while CDN is off - lazy runtime re-fetches images through the zone (dup downloads). ' : '')
                    . 'state: ' . json_encode($cdn_state),
            ];
            if ($cdn_leak) { $lanes['cdn']['fix'] = 'strip api_url when suppressed/all-serve-off (plugin) + purge; verify which key still reads on'; }
        } catch (\Throwable $e) {
        }
        if (is_string($html) && $html !== '') {
            $wpc_page_loader = class_exists('wps_ic_js_delay_v3') ? wps_ic_js_delay_v3::wpc_loader_in_html($html) : null;
            if ($wpc_page_loader !== null) {
                $cur = defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '';
                $lanes['cache_freshness'] = $wpc_page_loader['ver'] === $cur
                    ? ['verdict' => 'PASS', 'detail' => 'mint carries current loader ' . $wpc_page_loader['ver']]
                    : ['verdict' => 'FAIL', 'detail' => 'STALE MINT: cached page carries loader ' . $wpc_page_loader['ver'] . ' vs installed ' . $cur, 'fix' => 'purge HTML cache'];
            } else {
                $lanes['cache_freshness'] = ['verdict' => 'WARN', 'detail' => 'no loader in cached copy'];
            }
            if (function_exists('wpc_stale_serve_plan') && defined('WPS_IC_CACHE') && !empty($urlKey)) {
                $wpc_stale_plans = [];
                foreach (['', 'mobile_'] as $wpc_stale_variant) {
                    $wpc_stale_plans[] = ($wpc_stale_variant === '' ? 'desktop' : 'mobile') . ':' . wpc_stale_serve_plan(WPS_IC_CACHE . $urlKey . '/', $wpc_stale_variant);
                }
                $wpc_stale_mark_file = rtrim(WPS_IC_CACHE, '/') . '/wpc-stale43.txt';
                $lanes['cache_freshness']['detail'] .= ' | stale43: ' . implode(' ', $wpc_stale_plans)
                    . ' mark=' . (@is_file($wpc_stale_mark_file) ? (time() - (int) @file_get_contents($wpc_stale_mark_file)) . 's-ago' : 'none');
            }
            if (strpos($html, 'KGZ1bmN0aW9uKCl7dmFyIG5kPWZhbHNl') !== false) {
                $lanes['frozen_backstop'] = ['verdict' => 'FAIL',
                    'detail' => 'delay registry carries a FROZEN font backstop (pre-nodefer mint) — replays old font code every view',
                    'fix' => 'purge HTML cache'];
            
            
            
            } elseif ((strpos($html, 'id="wpc-lf-flip924"') !== false
                    && strpos($html, 'data-nodefer="1" id="wpc-lf-flip924"') === false)
                || (strpos($html, 'id="wpc-late-faces-flip"') !== false
                    && strpos($html, 'data-nodefer="1" id="wpc-late-faces-flip"') === false)) {
                $lanes['frozen_backstop'] = ['verdict' => 'FAIL', 'detail' => 'backstop tag without data-nodefer (pre-.212 mint)', 'fix' => 'purge HTML cache'];
            } else {
                $lanes['frozen_backstop'] = ['verdict' => 'PASS', 'detail' => 'no swallowed font scripts'];
            }
            if (preg_match('/wpcDelayV3Cfg=\{"timeout":(\d+),"aggr":(\d+)/', $html, $tm)) {
                $lanes['js_delay']['detail'] .= $tm[1] === '0'
                    ? ' | interaction-only (lab-clean)' : ' | timed fallback ' . $tm[1] . 's (unmeasured page)';
            }
            
            
            
            
            
            if (preg_match_all('/<script\b[^>]*\bsrc=["\']([^"\']+)["\'][^>]*>/i', $html, $wpc_script_matches)) {
                $wpc_eager_scripts = [];
                foreach ($wpc_script_matches[0] as $wpc_script_index => $wpc_script_tag) {
                    if (stripos($wpc_script_tag, 'wpc-delayed') !== false || stripos($wpc_script_tag, 'text/wpc') !== false) { continue; }
                    
                    
                    if (stripos($wpc_script_matches[1][$wpc_script_index], 'data:') === 0) { continue; }
                    $wpc_script_name = basename((string) parse_url($wpc_script_matches[1][$wpc_script_index], PHP_URL_PATH));
                    if ($wpc_script_name === '' || stripos($wpc_script_name, 'delay-v3-loader') !== false
                        || stripos($wpc_script_name, 'local-lazy') !== false || strpos($wpc_script_name, 'wpc-body-') === 0) { continue; }
                    $wpc_eager_scripts[] = $wpc_script_name;
                }
                if (!empty($wpc_eager_scripts)) {
                    $lanes['js_delay']['eager_js'] = count($wpc_eager_scripts) . ' eager: '
                        . implode(',', array_slice($wpc_eager_scripts, 0, 14))
                        . (count($wpc_eager_scripts) > 14 ? ',+' . (count($wpc_eager_scripts) - 14) : '');
                    if (count($wpc_eager_scripts) > 6) {
                        $lanes['js_delay']['fix'] = 'keep closure is broad - name the member that NEEDS eager and cut the rest';
                    }
                }
            }
            $wpc_img_total = substr_count($html, '<img');
            $wpc_img_parked = substr_count($html, 'src="data:image/svg+xml');
            $lanes['images_lazy']['detail'] .= ' | mint imgs: ' . $wpc_img_total . ', true-parked: ' . $wpc_img_parked
                . ($wpc_img_parked === 0 && $wpc_img_total > 12 ? ' (NOT PARKED - every src fetches in lab)' : '');
            $lanes['fonts'] = [
                'verdict' => 'INFO',
                'detail' => '@font-face in mint: ' . substr_count($html, '@font-face')
                    . ' | inline data: subsets: ' . substr_count($html, 'url(data:font')
                    . ' | late-faces: ' . (strpos($html, 'id="wpc-late-faces"') !== false ? 'present' : 'absent'),
            ];
        } else {
            
            
            $wpc_cache_notes = [];
            $wpc_settings = (function_exists('get_option') && defined('WPS_IC_SETTINGS')) ? get_option(WPS_IC_SETTINGS) : [];
            
            
            $wpc_cache_notes[] = 'setting=' . ((is_array($wpc_settings) && !empty($wpc_settings['cache']['advanced']) && $wpc_settings['cache']['advanced'] == '1') ? 'on' : 'OFF');
            $wpc_cache_notes[] = 'wp_cache=' . ((defined('WP_CACHE') && WP_CACHE) ? '1' : '0');
            $wpc_dropin_file = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/advanced-cache.php' : '';
            $wpc_cache_notes[] = 'dropin=' . (($wpc_dropin_file !== '' && @is_file($wpc_dropin_file))
                ? ((strpos((string) @file_get_contents($wpc_dropin_file), 'wpc') !== false || strpos((string) @file_get_contents($wpc_dropin_file), 'WPC') !== false) ? 'ours' : 'FOREIGN')
                : 'MISSING');
            if (function_exists('wpc_cache_dir_for')) {
                $wpc_cache_dir = (string) wpc_cache_dir_for($urlKey);
                $wpc_cache_notes[] = 'dir=' . ($wpc_cache_dir !== '' && is_dir($wpc_cache_dir) ? (is_writable($wpc_cache_dir) ? 'writable' : 'READONLY') : 'absent');
            } elseif (defined('WPS_IC_CACHE')) {
                $wpc_cache_notes[] = 'dir=' . (is_dir(WPS_IC_CACHE) ? (is_writable(WPS_IC_CACHE) ? 'writable' : 'READONLY') : 'ABSENT');
            }
            
            
            
            $wpc_last_write = function_exists('get_option') ? get_option('wpc_cache_lastwrite288') : null;
            $wpc_cache_notes[] = 'lastwrite=' . (is_array($wpc_last_write)
                ? ((time() - (int) $wpc_last_write['t']) . 's-ago ' . $wpc_last_write['variant'] . ' ' . $wpc_last_write['bytes'] . 'b [' . $wpc_last_write['key'] . ']')
                : 'NEVER');
            if (defined('WPS_IC_CACHE') && !empty($urlKey)) {
                foreach (['index.html', 'index.html_gzip', 'mobile_index.html', 'mobile_index.html_gzip', 'localonly_index.html_gzip', 'mobile_localonly_index.html_gzip'] as $wpc_page_variant) {
                    $wpc_variant_file = WPS_IC_CACHE . $urlKey . '/' . $wpc_page_variant;
                    $wpc_cache_notes[] = $wpc_page_variant . '=' . (@is_file($wpc_variant_file)
                        ? ((int) @filesize($wpc_variant_file) . 'b/' . (time() - (int) @filemtime($wpc_variant_file)) . 's')
                        : 'ABSENT');
                }
                $wpc_cache_notes[] = 'key=' . $urlKey;
                $wpc_stale_mark_file = rtrim(WPS_IC_CACHE, '/') . '/wpc-stale43.txt';
                $wpc_cache_notes[] = 'stale43_mark=' . (@is_file($wpc_stale_mark_file) ? (time() - (int) @file_get_contents($wpc_stale_mark_file)) . 's-ago' : 'none');
            }
            if ($wpc_dropin_file !== '' && @is_file($wpc_dropin_file)
                && preg_match('/Version:\s*([0-9.]+)/', (string) @file_get_contents($wpc_dropin_file), $wpc_dropin_version_match)) {
                $wpc_cache_notes[] = 'dropin_v=' . $wpc_dropin_version_match[1];
            }
            $lanes['cache_freshness'] = ['verdict' => 'WARN',
                'detail' => 'no cached copy found (uncached or purged) | ' . implode(' ', $wpc_cache_notes)];
        }
        
        
        
        
        try {
            $health_facts = [];
            $health_facts['under_pressure'] = (function_exists('wpc_under_pressure') && wpc_under_pressure()) ? 1 : 0;
            $health_facts['loadavg'] = function_exists('sys_getloadavg') ? implode(',', array_map(function ($v) { return round($v, 2); }, (array) sys_getloadavg())) : 'n/a';
            $health_facts['update_window_until'] = (int) get_option('wpc_update_window_until', 0) - time();
            $health_facts['crit_bypass'] = (function_exists('wpc_crit_bypass_active') && wpc_crit_bypass_active($urlKey)) ? 1 : 0;
            $health_facts['kick_dead'] = (function_exists('wpc_kick_is_dead') && wpc_kick_is_dead($urlKey)) ? 1 : 0;
            $health_facts['kick_admissions_left'] = function_exists('wpc_kick_admit_room') ? wpc_kick_admit_room() : -1;
            $health_facts['service_holds'] = function_exists('wpc_gen_holds_for') ? implode(' ', array_map(function ($hold) {
                return $hold['scope'] . ':' . $hold['type'] . ($hold['until'] < PHP_INT_MAX ? ':' . ($hold['until'] - time()) . 's' : '') . ($hold['pass'] ? ':corpus-passes' : '');
            }, wpc_gen_holds_for($urlKey))) : '';
            foreach (['upgrade', 'all'] as $stale_scope) {
                $stale_marked_at = (int) get_transient('wpc_crit_stale_' . md5($stale_scope));
                if ($stale_marked_at > 0) { $health_facts['stale_mark_' . $stale_scope] = (time() - $stale_marked_at) . 's ago'; }
            }
            if ($cd !== '') {
                foreach (['critical_desktop.css', 'critical_mobile.css', 'tpl.txt'] as $crit_file) {
                    $health_facts[$crit_file] = @is_readable($cd . $crit_file)
                        ? (int) @filesize($cd . $crit_file) . 'b/' . (time() - (int) @filemtime($cd . $crit_file)) . 's'
                        : 'ABSENT';
                }
            }
            $health_facts['combined_on'] = class_exists('wps_rewriteLogic') ? (int) wps_rewriteLogic::wpc_combined_crit_on() : -1;
            $health_facts['cf_fronted_seen'] = (int) !empty(get_option('wpc_cf_fronted_seen', 0));
            $health_facts['devkey'] = wpc_cf_devkey_proof()['why'];
            $health_facts['combined_artifact'] = ($cd !== '' && @is_readable($cd . 'critical_combined.css'))
                ? (int) @filesize($cd . 'critical_combined.css') . 'b' : 'ABSENT';
            if (is_string($html) && $html !== '' && preg_match('/id="wpc-critical-css" class="([^"]+)"/', $html, $crit_class_match)) {
                $health_facts['mint_crit_class'] = $crit_class_match[1];
            }
            if ($health_facts['cf_fronted_seen'] === 1 && $health_facts['devkey'] !== 'ok'
                && $health_facts['combined_on'] !== 1) {
                $health_facts['VERDICT'] = 'DEVICE-SPLIT ON A DEVICE-BLIND EDGE - floor failed to hold';
            }
            $lanes['render_health'] = [
                'verdict' => ($health_facts['under_pressure'] || $health_facts['crit_bypass']) ? 'WARN' : 'INFO',
                'detail'  => json_encode($health_facts),
            ];
        } catch (\Throwable $e) {
        }
        return $lanes;
    }

    public function wpc_wire_doctor()
    {
        if (!current_user_can('manage_options') && !current_user_can('manage_wpc_settings')) {
            wp_send_json_error('forbidden');
        }
        $urlKey = class_exists('wps_ic_url_key') ? (string) (new wps_ic_url_key())->setup(home_url('/')) : '';
        if (!empty($_GET['url']) && class_exists('wps_ic_url_key')) {
            $urlKey = (string) (new wps_ic_url_key())->setup(esc_url_raw((string) $_GET['url']));
        }
        $html = '';
        if (defined('WPS_IC_CACHE')) {
            foreach ([WPS_IC_CACHE . $urlKey . '/index.html', WPS_IC_CACHE . $urlKey . '/mobile_index.html'] as $f) {
                if (@is_readable($f)) { $html = (string) @file_get_contents($f); break; }
            }
            if ($html === '') {
                $html = wpc_copy_read_gzip(WPS_IC_CACHE . $urlKey);
            }
        }
        wp_send_json_success([
            'url_key' => $urlKey,
            'version' => defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '',
            'lanes'   => self::wpc_wire_doctor_report($urlKey, $html),
        ]);
    }

    public function wpc_bulk_ledger_dump()
    {
        if (!current_user_can('manage_options') && !current_user_can('manage_wpc_settings')) {
            wp_send_json_error('forbidden');
        }
        wp_send_json_success([
            'ledger'    => self::wpc_bulk_ledger_get(),
            'summary'   => wps_ic_image_library::progress(),
            'inflight'  => self::wpc_bulk_inflight_ids(),
        ]);
    }

    






    public static function wpc_bulk_status_count()
    {
        $session_ids = get_transient('wpc_bulk_session_ids') ?: [];
        if (!is_array($session_ids)) {
            $session_ids = [];
        }
        $ledger = self::wpc_bulk_ledger_get();
        if (is_array($ledger)) {
            foreach ((array) ($ledger['images'] ?? []) as $lid => $row) {
                if (is_array($row) && !empty($row['sent'])) {
                    $session_ids[] = (int) $lid;
                }
            }
        }
        if (empty($session_ids)) {
            return;
        }
        foreach (array_values(array_unique(array_map('intval', $session_ids))) as $id) {
            if ($id <= 0 || (is_array($ledger) && ($ledger['images'][$id]['st'] ?? '') === 'verified')) {
                continue;
            }
            wp_cache_delete($id, 'post_meta');
            if (get_post_meta($id, 'ic_status', true) === 'compressed') {
                self::wpc_bulk_ledger_mark($id, 'verified');
            }
        }
    }

    
    private static function wpc_bulk_completion_json()
    {
        self::wpc_bulk_status_count();
        return wps_ic_image_library::completion();
    }

    
    private static function wpc_bulk_run_json()
    {
        $run = wps_ic_image_library::progress();
        if ($run !== null) {
            unset($run['verified_ids']);
        }
        return $run;
    }

    
    private static function wpc_bulk_ledger_state_for_refusal($refused_by)
    {
        return ($refused_by === 'parked' || $refused_by === 'parked_attempt_cap') ? 'parked' : 'skipped';
    }

    public static function wpc_drain_bulk_pipeline()
    {
        if (!function_exists('wpc_v2_pull_enabled') || !wpc_v2_pull_enabled()) {
            return false;
        }
        if (function_exists('wpc_v2_pull_manifest_tick')) {
            $wait_ms = max(0, (int) apply_filters('wpc_bulk_longpoll_ms', 25000));
            wpc_v2_pull_manifest_tick(100, $wait_ms);
        }
        if (function_exists('wpc_v2_journal_drain_run')) {
            try { wpc_v2_journal_drain_run(); } catch (\Throwable $e) {}
        }
        self::wpc_bulk_status_count();
        return true;
    }

    




    public static function wpc_bulk_v2_restore_fire_loopback()
    {
        
        $q = get_transient('wps_ic_restore_queue');
        if (empty($q['queue'])) { return false; }
        
        
        if (($lock_ts = (int) get_transient('wpc_bulk_restore_draining')) > 0) {
            set_transient('wpc_bulk_restore_redrain_pending', time(), 60);
            return false;
        }
        set_transient('wpc_bulk_restore_draining', time(), 15);
        $apikey = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        if ($apikey === '') { delete_transient('wpc_bulk_restore_draining'); return false; }
        $ts  = time();
        $sig = hash_hmac('sha256', 'wpc_bulk_restore_drain.' . $ts, $apikey); 
        $url   = admin_url('admin-ajax.php');
        $parts = wp_parse_url($url);                                           
        if (empty($parts['host'])) { delete_transient('wpc_bulk_restore_draining'); return false; }
        $is_https = (!empty($parts['scheme']) && $parts['scheme'] === 'https');
        $port = $is_https ? 443 : 80;
        $host = (string) $parts['host'];
        $path = (!empty($parts['path']) ? $parts['path'] : '/') . '?action=wpc_bulk_v2_restore_drain_loop';
        $body = http_build_query(['t' => $ts, 'sig' => $sig]);
        $req  = "POST {$path} HTTP/1.1\r\nHost: {$host}\r\nContent-Type: application/x-www-form-urlencoded\r\n"
              . "Content-Length: " . strlen($body) . "\r\nConnection: close\r\nUser-Agent: WPCBulkRestoreDrain/1.0\r\n\r\n" . $body;


        $fp = self::wpc_loopback_open_socket($host, $port, $is_https, 0.2);
        if (!$fp) { delete_transient('wpc_bulk_restore_draining'); if (function_exists('wpc_cache_first_log')) { wpc_cache_first_log('restore-loopback-failed', '', $host, []); } error_log('[WPC BulkRestoreDrain] loopback_connect_failed host=' . $host . ' port=' . $port); return false; }
        @stream_set_timeout($fp, 0, 100000); @fwrite($fp, $req); @fclose($fp);
        delete_transient('wpc_bulk_restore_redrain_pending');
        return true;
    }


    public function wpc_bulk_v2_restore_drain()
    {
        self::wpc_require_ajax_nonce();
        if (!current_user_can('manage_wpc_settings')) {
            wp_die('', '', ['response' => 403]);
        }
        $this->run_restore_drain_slice();
        wp_die('', '', ['response' => 200]);
    }

    




    public function wpc_bulk_v2_restore_drain_loop()
    {
        
        $apikey = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : '';
        $ts     = isset($_POST['t']) ? (int) $_POST['t'] : 0;
        $sig    = isset($_POST['sig']) ? (string) $_POST['sig'] : '';
        if ($apikey === '' || $ts <= 0 || $sig === '' || abs(time() - $ts) > 60) { http_response_code(401); exit('auth'); }
        $expected = hash_hmac('sha256', 'wpc_bulk_restore_drain.' . $ts, $apikey); 
        if (!hash_equals($expected, $sig)) { http_response_code(401); exit('sig'); }
        if (function_exists('wpc_cmd_census')) { wpc_cmd_census(wpc_cmd_door(), 'self-hmac'); }
        
        if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request')))       { http_response_code(200); echo 'queued'; wpc_finish_request(); }
        elseif (function_exists('litespeed_finish_request')) { http_response_code(200); echo 'queued'; @litespeed_finish_request(); }
        @wpc_host_call('ignore_user_abort', true);
        @wpc_host_call('set_time_limit', 60); 
        $this->run_restore_drain_slice();
        exit;
    }

    public function wpc_arm_restore_slice_on_shutdown()
    {
        static $armed = false;
        if ($armed || !function_exists('add_action')) {
            return false;
        }
        $armed = true;
        $self = $this;
        add_action('shutdown', function () use ($self) {
            if (function_exists('wpc_finish_request') && empty($GLOBALS['wpc_response_released'])) {
                wpc_finish_request();
            }
            @wpc_host_call('ignore_user_abort', true);
            @wpc_host_call('set_time_limit', 60);
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('restore-slice-detach', '', '', []);
            }
            $self->run_restore_drain_slice();
        }, 96);
        return true;
    }

    





    public static function wpc_bulk_restore_finish()
    {
        delete_option('wps_ic_bulk_process');
        delete_transient('wps_ic_bulk_running');
        delete_transient('wps_ic_restore_queue');
        set_transient('wps_ic_bulk_done', true, 60);

        if (function_exists('wpc_purge_compat')) {
            try {
                $purge_res = wpc_purge_compat('all', [], 'restore_all', '', true);
                $purge_ok  = is_array($purge_res) && !empty($purge_res['ok']);
                error_log('[WPC Purge] restore_all (bulk drain) ok=' . ($purge_ok ? '1' : '0')
                    . ' result=' . (is_array($purge_res) ? wp_json_encode($purge_res) : 'n/a'));
            } catch (\Throwable $e) {
                error_log('[WPC Purge] restore_all purge error: ' . $e->getMessage());
            }
        }
    }

    







    public static function wpc_bulk_restore_reap()
    {
        wp_cache_delete('wps_ic_bulk_process', 'options');
        $bp = get_option('wps_ic_bulk_process');
        if (!is_array($bp) || ($bp['status'] ?? '') !== 'restoring') {
            return '';
        }
        $q = get_transient('wps_ic_restore_queue');
        if (is_array($q) && !empty($q['queue'])) {
            return '';
        }
        if (!wpc_worker_lock('wpc_bulk_v2_restore_chain', 0)) {
            return '';
        }
        $why = '';
        try {
            wp_cache_delete('wps_ic_bulk_process', 'options');
            $bp = get_option('wps_ic_bulk_process');
            $q  = get_transient('wps_ic_restore_queue');
            if (is_array($bp) && ($bp['status'] ?? '') === 'restoring' && !(is_array($q) && !empty($q['queue']))) {
                $why        = ($q === false) ? 'queue-expired' : 'queue-empty';
                $started_ms = (int) get_option('wpc_bulk_restore_started_ms', 0);
                $age        = $started_ms > 0 ? max(0, time() - (int) floor($started_ms / 1000)) : -1;
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('restore-stale-cleared', '', '', ['why' => $why, 'age' => $age]);
                }
                self::wpc_bulk_restore_finish();
            }
        } finally {
            wpc_worker_unlock('wpc_bulk_v2_restore_chain');
        }
        return $why;
    }

    private function run_restore_drain_slice()
    {
        delete_transient('wpc_bulk_restore_draining');
        if (!get_option('wps_ic_bulk_process')) {
            return;
        }

        if (function_exists('wpc_raise_memory_limit')) {
            wpc_raise_memory_limit('512M');
        }
        @ini_set('max_execution_time', '60');
        @wpc_host_call('ignore_user_abort', true);

        global $wpdb;
        $got = wpc_worker_lock('wpc_bulk_v2_restore_chain', 0) ? 1 : 0;
        if (!$got) {
            return;
        }

        try {
            $started = microtime(true);
            
            
            $wall_budget_s = 8.0;
            $compress = new wps_local_compress();
            $processed = 0;

            while ((microtime(true) - $started) < $wall_budget_s) {
                
                if (get_transient('wpc_bulk_stop_signal') || !get_option('wps_ic_bulk_process')) {
                    error_log('[WPC Bulk Restore] drain paused mid-iteration');
                    break;
                }
                
                if (function_exists('wpc_bulk_heartbeat_touch')) { wpc_bulk_heartbeat_touch(); }
                
                
                $mem_guard = function_exists('wpc_memory_guard_bytes') ? wpc_memory_guard_bytes() : PHP_INT_MAX;
                if (memory_get_usage(true) > $mem_guard) {
                    error_log('[WPC Bulk Restore] drain slice mem-cap break usage=' . memory_get_usage(true) . ' guard=' . $mem_guard);
                    break;
                }
                $queue = get_transient('wps_ic_restore_queue');
                if (empty($queue['queue'])) {
                    self::wpc_bulk_restore_finish();
                    break;
                }

                $imageID = (int) $queue['queue'][0];
                $queue['queue'] = array_values(array_slice($queue['queue'], 1));
                set_transient('wps_ic_restore_queue', $queue, 2 * HOUR_IN_SECONDS);


                update_option('wpc_bulk_restore_last_tick', time(), false);
                try {
                    $compress->restoreV4($imageID);
                } catch (\Throwable $e) {
                    error_log('[WPC Bulk Restore] image=' . $imageID . ' threw (' . $e->getMessage() . ') — skipped, chain continues');
                }


                $parsed = get_option('wps_ic_parsed_images') ?: [];
                $orig_path = function_exists('wp_get_original_image_path') ? wp_get_original_image_path($imageID) : get_attached_file($imageID);
                $orig_bytes = ($orig_path && file_exists($orig_path)) ? (int) @filesize($orig_path) : 0;
                $parsed[$imageID] = [
                    'restored_at' => time(),
                    'bytes'       => $orig_bytes,
                ];
                update_option('wps_ic_parsed_images', $parsed, false);

                
                $bulkStatus = get_option('wps_ic_BulkStatus') ?: [];
                $bulkStatus['restoredImageCount'] = ($bulkStatus['restoredImageCount'] ?? 0) + 1;
                update_option('wps_ic_BulkStatus', $bulkStatus);

                $processed++;


                $sleep_ms = (int) apply_filters('wpc_bulk_restore_iteration_sleep_ms', 1250);
                $sleep_ms = max(0, min(5000, $sleep_ms));
                if ($sleep_ms > 0) {
                    usleep($sleep_ms * 1000);
                }
            }
        } finally {
            wpc_worker_unlock('wpc_bulk_v2_restore_chain');
        }

        
        
        $queue   = get_transient('wps_ic_restore_queue');
        $redrain = (int) get_transient('wpc_bulk_restore_redrain_pending') > 0;
        if ($redrain) { delete_transient('wpc_bulk_restore_redrain_pending'); }
        if (!empty($queue['queue']) || $redrain) {
            self::wpc_bulk_v2_restore_fire_loopback();
        }

        error_log(sprintf('[WPC Bulk Restore] drain slice complete processed=%d wall=%.2fs',
            $processed, microtime(true) - $started));
    }

    




    public function wps_ic_bulkCompressCleanup()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error('forbidden');
        }


        $session_snapshot = get_transient('wpc_bulk_session_ids') ?: [];
        delete_option('wps_ic_bulk_process');
        delete_transient('wps_ic_bulk_running');
        delete_transient('wpc_bulk_session_ids');
        delete_transient('wps_ic_bulk_done');
        
        
        foreach ($session_snapshot as $id) {
            $id = (int) $id;
            if ($id <= 0) continue;
            delete_transient('wpc_v2_announced_'       . $id);  
            delete_transient('wpc_v2_bg_retry_fired_'  . $id);  
            delete_transient('wpc_v2_phase_a_done_'    . $id);  
            delete_transient('wpc_v2_pending_'         . $id);  
            delete_transient('wps_ic_compress_'        . $id);
            delete_transient('wps_ic_heartbeat_'       . $id);  
            delete_transient('wpc_v2_t0_ms_'           . $id);  
            delete_transient('wpc_v2_warming_'         . $id);  
            delete_transient('wpc_v2_callbacks_blocked_' . $id);
        }
        wp_send_json_success(['ok' => true, 'cleaned' => count($session_snapshot)]);
    }


    public function wps_ic_bulkRestoreCleanup()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error('forbidden');
        }


        $restore_queue   = get_transient('wps_ic_restore_queue') ?: [];
        $restore_ids     = is_array($restore_queue) ? ($restore_queue['queue'] ?? []) : [];
        delete_option('wps_ic_bulk_process');
        delete_option('wps_ic_parsed_images');
        delete_option('wpc_bulk_restore_started_ms');
        delete_option('wpc_bulk_restore_done_ms');
        delete_transient('wps_ic_bulk_done');
        delete_transient('wps_ic_restore_queue');
        foreach ($restore_ids as $id) {
            $id = (int) $id;
            if ($id <= 0) continue;
            delete_transient('wpc_v2_announced_'         . $id);
            delete_transient('wpc_v2_callbacks_blocked_' . $id);
            delete_transient('wps_ic_heartbeat_'         . $id);  
        }
        wp_send_json_success(['ok' => true, 'cleaned' => count($restore_ids)]);
    }

    








    private function agencyCnameRelay($method, $cname = '')
    {
        global $api;

        $apikey = sanitize_text_field($_POST['apikey'] ?? '');
        if (empty($apikey)) {
            wp_send_json_error(['msg' => 'No site selected for this action.']);
        }
        if (empty($api) || empty($api::$comms) || !method_exists($api::$comms, $method)) {
            wp_send_json_error(['msg' => 'Agency comms unavailable — update the agency API plugin.']);
        }

        if ($method === 'cnameRemove') {
            $api::$comms->cnameRemove($apikey);
        } else {
            $api::$comms->$method($apikey, $cname);
        }

        
        wp_send_json_error(['msg' => 'The site did not answer.']);
    }

    public function wps_ic_remove_cname()
    {
        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings'))
            || !wp_verify_nonce($_POST['wps_ic_nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        if ($this->isAgencyPortal()) {
            $this->agencyCnameRelay('cnameRemove');
        }

        $cname_class = new wps_ic_cname();
        $cname_class->remove();
    }

    public function wps_ic_cname_retry()
    {
        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings'))
            || !wp_verify_nonce($_POST['wps_ic_nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        if ($this->isAgencyPortal()) {
            
            
            $this->agencyCnameRelay('cnameRetry', sanitize_text_field($_POST['cname'] ?? ''));
        }

        $cname_class = new wps_ic_cname();
        $cname_class->retry();
    }

    public function wps_ic_remove_key()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $cache = new wps_ic_cache_integrations();
        $cache->remove_key('disconnect-button');

        wp_send_json_success();
    }

    public function wpc_ic_set_mode()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $options = new wps_ic_options();
        $preset = sanitize_text_field($_POST['value']);
        $configuration = $options->get_preset($preset);
        if (function_exists('wpc_drop_preset_advanced_cache_if_foreign')) {
            $configuration = wpc_drop_preset_advanced_cache_if_foreign($configuration);
        }
        update_option(WPS_IC_SETTINGS, $configuration);
        wp_send_json_success($configuration);
    }

    public function wpc_ic_ajax_set_preset()
    {
        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $options = new wps_ic_options();
        $preset = sanitize_text_field($_POST['value']);
        $configuration = $options->get_preset($preset);
        wp_send_json_success($configuration);
    }

    public function wps_ic_cname_add()
    {
        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings'))
            || !wp_verify_nonce($_POST['wps_ic_nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $cname_input = !empty($_POST['cname']) ? $_POST['cname'] : null;

        if ($this->isAgencyPortal()) {
            $cname_remote = sanitize_text_field((string) $cname_input);
            
            
            
            if ($cname_remote === '') {
                wp_send_json_error(['msg' => 'Enter the domain you have pointed at the CDN.']);
            }
            $this->agencyCnameRelay('cnameAdd', $cname_remote);
        }

        $cname_class = new wps_ic_cname();
        $cname_class->add($cname_input);
    }


    public function wps_ic_exclude_list()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $excludeList = $_POST['excludeList'];
        $lazyExcludeList = $_POST['lazyExcludeList'];
        $delayExcludeList = $_POST['delayExcludeList'];

        if (!empty($excludeList)) {
            $excludeList = rtrim($excludeList, "\n");
            $excludeList = explode("\n", $excludeList);
            update_option('wpc-ic-external-url-exclude', $excludeList);
        } else {
            delete_option('wpc-ic-external-url-exclude');
        }

        
        
        $lazyEntries = !empty($lazyExcludeList) ? self::wpc_split_exclude_patterns($lazyExcludeList) : [];
        if (function_exists('wpc_purge_as_human_save')) {
            wpc_purge_as_human_save('exclude-list', function () use ($lazyEntries) {
                wpc_lazy_excludes_write($lazyEntries);
            });
        } else {
            wpc_lazy_excludes_write($lazyEntries);
        }

        if (!empty($delayExcludeList)) {
            $delayExcludeList = self::wpc_split_exclude_patterns($delayExcludeList);
            update_option('wpc-ic-delay-js-exclude', $delayExcludeList);
        } else {
            delete_option('wpc-ic-delay-js-exclude');
        }

        wp_send_json_success();
    }

    public function wps_ic_geolocation_force()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        global $wps_ic;

        $post = $_POST['location'];

        if ($post == 'Automatic') {
            $geolocation = $this->geoLocateAjax();
            wp_send_json_success($geolocation);
        }

        $location_data = ['server' => 'frankfurt.zapwp.net', 'continent' => 'EU', 'continent_name' => 'Europe', 'country' => 'DE', 'country_name' => 'Germany'];

        switch ($post) {
            case 'EU':
                break;
            case 'US':
                $location_data = ['server' => 'nyc.zapwp.net', 'continent' => 'US', 'continent_name' => 'United States', 'country' => 'US', 'country_name' => 'United States'];
                break;
            case 'OC':
                $location_data = ['server' => 'sydney.zapwp.net', 'continent' => 'OC', 'continent_name' => 'Oceania', 'country' => 'AU', 'country_name' => 'Australia'];
                break;
            case 'AS':
                $location_data = ['server' => 'singapore.zapwp.net', 'continent' => 'AS', 'continent_name' => 'Asia', 'country' => 'Singapore', 'country_name' => 'Singapore'];
                break;
        }

        update_option('wpc-ic-force-location', $location_data);
        update_option('wps_ic_geo_locate_v2', $location_data);

        wp_send_json_success($location_data);
    }

    public function wps_ic_geolocation()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        global $wps_ic;
        $geolocation = $this->geoLocateAjax();
        wp_send_json_success($geolocation);
    }

    public function wps_ic_RestoreFinished()
    {
        self::wpc_require_bulk_capability();
        global $wps_ic;

        $count = absint($_POST['count'] ?? 0) . ' of ' . absint($_POST['count'] ?? 0);

        $output = '<div class="wps-ic-bulk-html-wrapper">';
        $output .= '<div class="bulk-restore-container">';

        $output .= '<div class="bulk-restore-preview-container">';
        $output .= '<div class="bulk-restore-preview-inner">';
        $output .= '<div class="bulk-restore-preview-image-holder">';
        $output .= '<img src="' . WPS_IC_URI . 'assets/images/bulk/restore-completed-image_opt.png' . '">';
        $output .= '</div>';
        $output .= '</div>';
        $output .= '</div>';

        $output .= '<div class="bulk-restore-info">';

        $output .= '<div class="bulk-restore-status-top-left">';
        $output .= '<img src="' . WPS_IC_URI . 'assets/images/shield.svg' . '">';
        $output .= '<span class="badge">';
        $output .= '<i class="icon-check"></i> Restored';
        $output .= '</span>';
        $output .= '</div>';

        $output .= '<div class="bulk-restore-status-top-right">';
        $output .= '<h3>' . $count . '</h3>';
        $output .= '<h5>Images Restored</h5>';
        $output .= '</div>';

        $output .= '<div class="bulk-restore-status-container">';
        $output .= '<h4>Image Restore Complete!</h4>';
        $output .= '<span>We have successfully restored all of your images.</span>';
        $output .= '<div class="bulk-status-progress-bar">
              <div class="progress-bar-outer">
                <div class="progress-bar-inner" style="width: 100%;"></div>
              </div>
            </div>';
        $output .= '</div>';

        $output .= '</div>';

        $output .= '</div>';

        wp_send_json_success(['html' => $output]);
    }

    public function wps_ic_doBulkRestore()
    {
        self::wpc_require_ajax_nonce();
        global $wps_ic;

        if (!current_user_can('manage_options')) {
            wp_send_json_error('unauthorized');
        }

        $lastProgress = $_POST['lastProgress'];
        $bulkStats = get_transient('wps_ic_bulk_stats');
        $compressed_images_queue = get_transient('wps_ic_restore_queue');

        if (empty($bulkStats['images_restored'])) {
            $bulkStats['images_restored'] = 0;
        }

        if ($compressed_images_queue['queue']) {
            $attID = $compressed_images_queue['queue'][0];

            
            set_transient('wps_ic_restore_' . $attID, ['imageID' => $attID, 'status' => 'restoring'], 300);


            self::$local->restoreV4($attID);

            set_transient('wps_ic_restore_' . $attID, ['imageID' => $attID, 'status' => 'restored'], 300);

            unset($compressed_images_queue['queue'][0]);
            $compressed_images_queue['queue'] = array_values($compressed_images_queue['queue']);


            


            $leftover_images = count($compressed_images_queue['queue']);
            $total_images = $compressed_images_queue['total_images'];
            $done_images = $total_images - $leftover_images;
            $progress_percent = round(($done_images / $total_images) * 100);

            
            $bulkStats['images_restored'] += 1;

            set_transient('wps_ic_bulk_stats', $bulkStats, 1800);
            set_transient('wps_ic_restore_queue', $compressed_images_queue, 1800);

            wp_send_json_success(['done' => $attID, 'progress' => $progress_percent, 'finished' => $done_images, 'leftover' => $leftover_images, 'total' => $total_images, 'todo' => $compressed_images_queue, 'html' => $this->bulkRestoreHtml($attID, $lastProgress)]);
        }

        wp_send_json_error();
    }

    public function wps_ic_media_library_bulk_heartbeat()
    {
        self::wpc_require_ajax_nonce();
        self::wpc_require_bulk_capability();
        global $wpdb, $wps_ic;
        $like_compress = $wpdb->esc_like('_transient_wps_ic_compress_') . '%';
        $like_restore  = $wpdb->esc_like('_transient_wps_ic_restore_') . '%';

        $heartbeat_query = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT *
         FROM {$wpdb->options}
         WHERE option_name LIKE %s
            OR option_name LIKE %s",
                $like_compress,
                $like_restore
            )
        );

        $html = [];
        if ($heartbeat_query) {
            foreach ($heartbeat_query as $heartbeat_item) {
                $value = @unserialize(untrailingslashit($heartbeat_item->option_value), ['allowed_classes' => false]);
                if (!is_array($value) || !is_numeric($value['imageID'] ?? null)) continue;
                $imageID = (int) $value['imageID'];
                if ($imageID > 0 && in_array($value['status'] ?? '', ['compressed', 'restored'], true)) {
                    $html[$imageID] = $wps_ic->media_library->compress_details($imageID);
                    delete_transient('wps_ic_compress_' . $imageID);
                    delete_transient('wps_ic_restore_' . $imageID);
                }
            }

            wp_send_json_success($html);
        }

        wp_send_json_error();
    }

    


    public static function wpc_require_bulk_capability()
    {
        if (!function_exists('current_user_can') || (!current_user_can('manage_wpc_settings') && !current_user_can('manage_options'))) {
            wp_send_json_error(['msg' => 'forbidden'], 403);
        }
    }

    public static function wpc_require_ajax_nonce($field = 'nonce', $capability = '')
    {
        $valid = check_ajax_referer('wps_ic_nonce_action', $field, false);
        if ($capability !== '' && !current_user_can($capability)) wp_send_json_error('Forbidden.');
        if (!$valid) {
            wp_send_json_error(['msg' => 'bad-nonce'], 403);
        }
    }

    public static function wpc_require_media_action_capability()
    {
        $attachment_id = isset($_POST['attachment_id']) ? absint($_POST['attachment_id']) : 0;
        if (!function_exists('current_user_can') || !current_user_can('upload_files')
            || ($attachment_id > 0 && !current_user_can('edit_post', $attachment_id))) {
            wp_send_json_error(['msg' => 'forbidden'], 403);
        }
    }

    public function wps_ic_restore_live()
    {
        self::wpc_require_ajax_nonce();
        self::wpc_require_media_action_capability();
        if (function_exists('webp_uploads_create_sources_property')) {
            wp_send_json_error(['msg' => 'performance-lab-compatibility']);
        }
        @wpc_host_call('set_time_limit', 120);

        
        $restore_request_arrival_t = isset($_SERVER['REQUEST_TIME_FLOAT'])
            ? (float) $_SERVER['REQUEST_TIME_FLOAT']
            : microtime(true);

        $imageID = absint($_POST['attachment_id']);

        if (!function_exists('wpc_attachment_restore_plan') || !function_exists('wpc_log_restore_refusal')) {
            wp_send_json_error(['msg' => 'The plugin files are being updated; try again in a moment.']);
        }
        $plan = wpc_attachment_restore_plan($imageID);
        if ($plan['reason'] !== null) {
            wpc_log_restore_refusal($imageID, $plan);
            wp_send_json_error(['msg' => 'failed-to-get-backup', 'reason' => $plan['reason'], 'mode' => $plan['mode']]);
        }
        unset($plan);

        set_transient('wps_ic_compress_' . $imageID, [
            'imageID' => $imageID,
            'status'  => 'restoring',
            'time'    => time(),
        ], 120);


        if (self::dispatch_async_loopback('wpc_async_restore_regen', $imageID)) {
            if (function_exists('wpc_v2_telemetry_record')) {
                wpc_v2_telemetry_record('restore', (int) round((microtime(true) - $restore_request_arrival_t) * 1000), [
                    'image_id' => $imageID,
                    'outcome'  => 'dispatched_async',
                ]);
            }
            error_log('[WPC AsyncDispatch] restore_live imageID=' . $imageID . ' dispatched_async — returning queued in ~300ms (no compress_details render)');
            wp_send_json_success([
                'queued'    => true,
                'immediate' => false,
            ]);
        }


        if (!self::claim_async_token_for_sync('wpc_async_restore_regen', $imageID)) {
            if (function_exists('wpc_v2_telemetry_record')) {
                wpc_v2_telemetry_record('restore', (int) round((microtime(true) - $restore_request_arrival_t) * 1000), [
                    'image_id' => $imageID,
                    'outcome'  => 'sync_fallback_stand_down',
                ]);
            }
            error_log('[WPC AsyncDispatch] restore_live imageID=' . $imageID . ' sync_fallback_stand_down — worker owns restore, wpcWatchCard will track');
            wp_send_json_success(['queued' => true, 'immediate' => false]);
        }

        
        
        $purge_urls_pre_sync = function_exists('wpc_customer_purge_attachment_urls')
            ? wpc_customer_purge_attachment_urls($imageID) : [];
        self::$local->restoreV4($imageID);

        
        $status = get_post_meta($imageID, 'ic_status', true);
        if ($status !== 'restored') {
            if (function_exists('wpc_v2_telemetry_record')) {
                wpc_v2_telemetry_record('restore', (int) round((microtime(true) - $restore_request_arrival_t) * 1000), [
                    'image_id' => $imageID,
                    'outcome'  => 'failed_no_backup',
                ]);
            }
            wp_send_json_error(['msg' => 'failed-to-get-backup']);
        }


        if (function_exists('wpc_purge_compat')) {
            $purge_urls = $purge_urls_pre_sync;
            if (!empty($purge_urls)) {


                
                
                try {
                    wpc_purge_compat('urls', $purge_urls, 'restore_image', '', false);
                    error_log('[WPC Purge] restore_image dispatched (non-blocking, on-click sync path) urls=' . count($purge_urls));
                } catch (\Throwable $e) {
                    error_log('[WPC Purge] restore_image purge error: ' . $e->getMessage());
                }
            }
        }

        
        global $wps_ic;
        $html = $wps_ic->media_library->compress_details($imageID);
        if (function_exists('wpc_v2_telemetry_record')) {
            wpc_v2_telemetry_record('restore', (int) round((microtime(true) - $restore_request_arrival_t) * 1000), [
                'image_id' => $imageID,
                'outcome'  => 'success',
            ]);
        }
        wp_send_json_success(['html' => $html, 'immediate' => true]);
    }


    public function wpc_purge_variants()
    {
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['msg' => 'forbidden'], 403);
        }
        
        check_ajax_referer('wpc_purge_variants', 'nonce');

        $imageID = isset($_REQUEST['imageID']) ? (int) $_REQUEST['imageID'] : 0;
        if (!$imageID || get_post_type($imageID) !== 'attachment') {
            wp_send_json_error(['msg' => 'invalid_image', 'imageID' => $imageID], 400);
        }

        if (!function_exists('wpc_purge_variants_for_image')) {
            wp_send_json_error(['msg' => 'helper_unavailable'], 500);
        }

        $result = wpc_purge_variants_for_image($imageID);
        wp_send_json_success($result);
    }


    public function wps_ic_variant_count()
    {
        self::wpc_require_ajax_nonce();
        self::wpc_require_media_action_capability();
        $imageID = absint($_POST['attachment_id'] ?? 0);
        if ($imageID <= 0) {
            wp_send_json_error(['msg' => 'invalid-id']);
        }


        wp_cache_delete($imageID, 'post_meta');

        $variants = get_post_meta($imageID, 'ic_local_variants', true);
        $count = 0; $jpeg = 0; $webp = 0; $avif = 0;


        $since  = isset($_POST['since']) ? (int) $_POST['since'] : 0;
        $recent = [];


        $ic_early = get_post_meta($imageID, 'ic_compressing', true);
        $status_early = (is_array($ic_early) && !empty($ic_early['status']))
            ? (string) $ic_early['status']
            : 'optimizing';


        $announced = get_transient('wpc_v2_announced_' . $imageID);
        if (!is_array($announced)) $announced = [];

        if (is_array($variants)) {
            foreach ($variants as $vkey => $ventry) {
                if (!empty($ventry['bg_no_improvement'])) continue;
                if (empty($ventry['size'])) continue;
                $count++;
                if (strpos((string) $vkey, '-avif') !== false)      { $avif++; $fmt = 'AVIF'; }
                elseif (strpos((string) $vkey, '-webp') !== false)  { $webp++; $fmt = 'WEBP'; }
                else                                                 { $jpeg++; $fmt = 'JPEG'; }

                if (!empty($ventry['bg_upgraded_ms'])) {
                    $ts = (int) $ventry['bg_upgraded_ms'];
                } else {
                    $ts = isset($ventry['bg_upgraded']) ? ((int) $ventry['bg_upgraded']) * 1000 : 0;
                }


                if (isset($announced[$vkey]['announced_ms'])) {
                    $ts = (int) $announced[$vkey]['announced_ms'];
                }
                if ($ts > $since) {


                    $size_label = (string) $vkey;
                    foreach (['-avif', '-webp', '-jpeg', '-jpg', '-png'] as $suffix) {
                        if (substr($size_label, -strlen($suffix)) === $suffix) {
                            $size_label = substr($size_label, 0, -strlen($suffix));
                            break;
                        }
                    }
                    $sv = isset($ventry['savings']) ? (int) $ventry['savings'] : 0;
                    $is_parent = ($size_label === 'original');
                    $recent[] = [
                        'fmt'       => $fmt,
                        'size'      => ucfirst(str_replace(['_', '-'], ' ', $size_label)),
                        'ts'        => $ts,
                        'savings'   => $sv,
                        'is_parent' => $is_parent,
                    ];
                }
            }
        }


        if (!empty($announced) && $status_early === 'compressed') {
            foreach ($announced as $vkey => $aentry) {
                if (isset($variants[$vkey])) continue;
                if (!empty($aentry['noImprovement'])) continue;
                $ts = isset($aentry['announced_ms']) ? (int) $aentry['announced_ms'] : 0;
                if ($ts <= $since) continue;
                $fmt_lower = isset($aentry['format']) ? (string) $aentry['format'] : '';
                if ($fmt_lower === 'jpg') $fmt_lower = 'jpeg';
                $fmt_up = strtoupper($fmt_lower);
                $size_label = isset($aentry['sizeLabel']) ? (string) $aentry['sizeLabel'] : '';
                
                
                foreach (['-avif', '-webp', '-jpeg', '-jpg', '-png'] as $suffix) {
                    if (substr($size_label, -strlen($suffix)) === $suffix) {
                        $size_label = substr($size_label, 0, -strlen($suffix));
                        break;
                    }
                }
                if ($size_label === '' || $fmt_up === '') continue;
                $recent[] = [
                    'fmt'       => $fmt_up,
                    'size'      => ucfirst(str_replace(['_', '-'], ' ', $size_label)),
                    'ts'        => $ts,
                    'savings'   => isset($aentry['savings']) ? (int) $aentry['savings'] : 0,
                    'is_parent' => ($size_label === 'original'),
                ];
            }
        }

        
        usort($recent, function ($a, $b) { return $a['ts'] - $b['ts']; });
        
        $status = $status_early;


        $ic_savings = get_post_meta($imageID, 'ic_savings', true);
        $savings_pct = is_numeric($ic_savings) ? (float) $ic_savings : 0.0;


        $phase_a_done = (bool) get_transient('wpc_v2_phase_a_done_' . $imageID);


        $warming = (bool) get_transient('wpc_v2_warming_' . $imageID);


        $pending = get_transient('wpc_v2_pending_' . $imageID);
        $still_draining = !empty($pending) && !empty($pending['pending']);
        $phase_b_done = $phase_a_done
            && ($status === 'compressed')
            && !$still_draining
            && $count > 0;

        $payload = [
            'count'        => $count,
            'jpeg'         => $jpeg,
            'webp'         => $webp,
            'avif'         => $avif,
            'status'       => $status,
            'warming'      => $warming,
            'savings_pct'  => $savings_pct,
            'phase_a_done' => $phase_a_done,
            'phase_b_done' => $phase_b_done,
            'recent'       => $recent,
        ];


        if ($status === 'compressed' && !empty($_POST['want_html'])) {
            global $wps_ic;
            if ($wps_ic && $wps_ic->media_library) {
                
                
                wp_cache_delete('_transient_wps_ic_compress_' . $imageID, 'options');
                wp_cache_delete('_transient_timeout_wps_ic_compress_' . $imageID, 'options');
                wp_cache_delete($imageID, 'post_meta');
                $payload['html'] = $wps_ic->media_library->compress_details($imageID);
            }
        }

        wp_send_json_success($payload);
    }


    public function wpc_bulk_clear_stuck_compressing()
    {
        if (!current_user_can('manage_wpc_settings') ||
            !wp_verify_nonce($_POST['nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }
        $imageID = absint($_POST['imageID'] ?? 0);
        if ($imageID <= 0) {
            wp_send_json_error(['msg' => 'invalid-id']);
        }
        wp_cache_delete($imageID, 'post_meta');

        $ic = get_post_meta($imageID, 'ic_compressing', true);
        $status = is_array($ic) ? (string) ($ic['status'] ?? '') : '';
        if ($status !== 'queueing' && $status !== 'optimizing') {
            wp_send_json_success(['cleared' => false, 'reason' => 'not-stuck', 'status' => $status]);
        }

        $variants = get_post_meta($imageID, 'ic_local_variants', true);
        $variant_count = is_array($variants) ? count($variants) : 0;
        $pending = get_transient('wpc_v2_pending_' . $imageID);
        $has_pending = !empty($pending) && !empty($pending['pending']);


        
        if ($has_pending && $variant_count === 0) {
            wp_send_json_success(['cleared' => false, 'reason' => 'phase-b-pending-no-variants-yet']);
        }


        if ($variant_count > 0) {
            
            $expected_sizes = ['thumbnail','medium','medium_large','large','1536x1536','2048x2048','scaled','original'];
            $expected_fmts  = ['jpeg', 'webp', 'avif'];
            $missing_keys = [];
            foreach ($expected_sizes as $sz_label) {
                foreach ($expected_fmts as $fmt_label) {
                    $key = function_exists('wpc_v2_variant_key')
                        ? wpc_v2_variant_key($sz_label, $fmt_label)
                        : ($fmt_label === 'jpeg' ? $sz_label : $sz_label . '-' . $fmt_label);
                    if (!isset($variants[$key]) || !is_array($variants[$key]) || empty($variants[$key]['size'])) {
                        $missing_keys[] = $key;
                    }
                }
            }

            
            
            $retry_queued = 0;
            if (!empty($missing_keys)
                && function_exists('wpc_v2_pull_manifest_fetch')
                && function_exists('wpc_v2_pull_manifest_queue_for_drain')) {
                $t0_ms = (int) get_transient('wpc_v2_t0_ms_' . $imageID);
                if ($t0_ms > 0) {
                    $retry = wpc_v2_pull_manifest_fetch(max(0, $t0_ms - 1000), 200, 0);
                    if (!empty($retry['ok']) && !empty($retry['variants'])) {
                        $my_variants = [];
                        foreach ($retry['variants'] as $v) {
                            if (isset($v['imageID']) && (int) $v['imageID'] === $imageID) {
                                $my_variants[] = $v;
                            }
                        }
                        if (!empty($my_variants)) {
                            $q = wpc_v2_pull_manifest_queue_for_drain($my_variants);
                            $retry_queued = (int) $q['queued'];
                            if ($retry_queued > 0 && function_exists('wpc_v2_journal_fire_loopback_fast')) {
                                wpc_v2_journal_fire_loopback_fast();
                            }
                        }
                    }
                }
            }

            $new_ic = is_array($ic) ? $ic : [];
            $new_ic['status'] = 'compressed';
            update_post_meta($imageID, 'ic_compressing', $new_ic);
            delete_transient('wps_ic_compress_' . $imageID);
            delete_transient('wpc_v2_pending_' . $imageID);
            delete_transient('wpc_v2_warming_' . $imageID);


            set_transient('wpc_v2_phase_a_done_' . $imageID, time(), 3600);
            error_log(sprintf(
                '[WPC BulkCleanup] imageID=%d force_flipped_at_ceiling variants=%d missing=[%s] retry_queued=%d',
                $imageID, $variant_count, implode(', ', $missing_keys), $retry_queued
            ));


            $bg_missing = $missing_keys;
            $bg_t0_ms   = isset($t0_ms) ? (int) $t0_ms : (int) get_transient('wpc_v2_t0_ms_' . $imageID);
            if (!empty($bg_missing) && $bg_t0_ms > 0 && function_exists('wpc_v2_pull_manifest_fetch')) {
                $out = wp_json_encode([
                    'success' => true,
                    'data'    => [
                        'cleared'        => true,
                        'imageID'        => $imageID,
                        'force_flipped'  => true,
                        'variants'       => $variant_count,
                        'missing'        => $missing_keys,
                        'retry_queued'   => $retry_queued,
                        'bg_retry_30s'   => true,
                    ],
                ]);
                if (!headers_sent()) {
                    header('Content-Type: application/json; charset=' . get_option('blog_charset'));
                    header('Content-Length: ' . strlen($out));
                }
                echo $out;
                if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'))) wpc_finish_request();
                wpc_host_call('ignore_user_abort', true);
                @wpc_host_call('set_time_limit', 60);

                $bg_deadline = time() + 30;
                $bg_attempt  = 0;
                while (time() < $bg_deadline) {
                    $bg_attempt++;
                    
                    wp_cache_delete($imageID, 'post_meta');
                    $cur_variants = get_post_meta($imageID, 'ic_local_variants', true);
                    if (!is_array($cur_variants)) $cur_variants = [];
                    $still_missing = [];
                    foreach ($bg_missing as $miss_key) {
                        if (!isset($cur_variants[$miss_key])
                            || !is_array($cur_variants[$miss_key])
                            || empty($cur_variants[$miss_key]['size'])) {
                            $still_missing[] = $miss_key;
                        }
                    }
                    if (empty($still_missing)) {
                        error_log(sprintf(
                            '[WPC BulkCleanup] imageID=%d bg_retry_complete attempt=%d (all missing filled)',
                            $imageID, $bg_attempt
                        ));
                        break;
                    }


                    $retry = wpc_v2_pull_manifest_fetch(max(0, $bg_t0_ms - 1000), 200, 5000);
                    if (!empty($retry['ok']) && !empty($retry['variants'])) {
                        $my_variants = [];
                        foreach ($retry['variants'] as $v) {
                            if (isset($v['imageID']) && (int) $v['imageID'] === $imageID) {
                                $my_variants[] = $v;
                            }
                        }
                        if (!empty($my_variants) && function_exists('wpc_v2_pull_manifest_queue_for_drain')) {
                            $q = wpc_v2_pull_manifest_queue_for_drain($my_variants);
                            if ((int) $q['queued'] > 0 && function_exists('wpc_v2_journal_fire_loopback_fast')) {
                                wpc_v2_journal_fire_loopback_fast();
                            }
                        }
                    }
                    error_log(sprintf(
                        '[WPC BulkCleanup] imageID=%d bg_retry attempt=%d still_missing=[%s]',
                        $imageID, $bg_attempt, implode(', ', $still_missing)
                    ));
                    
                    $poll_now = microtime(true);
                    if (isset($last_poll_at) && ($poll_now - $last_poll_at) < 1.0) {
                        usleep((int) ((1.0 - ($poll_now - $last_poll_at)) * 1000000));
                    }
                    $last_poll_at = microtime(true);
                    if (function_exists('get_transient') && (int) get_transient('wpc_v2_pull_cooloff') > 0) {
                        error_log(sprintf('[WPC BulkCleanup] imageID=%d cooloff_active — standing down at attempt=%d', $imageID, $bg_attempt));
                        break;
                    }
                }
                if (time() >= $bg_deadline) {
                    error_log(sprintf(
                        '[WPC BulkCleanup] imageID=%d bg_retry_deadline_reached attempts=%d',
                        $imageID, $bg_attempt
                    ));
                }
                exit;
            }

            wp_send_json_success([
                'cleared'       => true,
                'imageID'       => $imageID,
                'force_flipped' => true,
                'variants'      => $variant_count,
                'missing'       => $missing_keys,
                'retry_queued'  => $retry_queued,
            ]);
        }

        
        delete_post_meta($imageID, 'ic_compressing');
        delete_transient('wps_ic_compress_' . $imageID);
        delete_transient('wpc_v2_warming_' . $imageID);
        error_log(sprintf('[WPC BulkCleanup] imageID=%d ic_compressing cleared (no variants, no pending) after bulk ceiling', $imageID));
        wp_send_json_success(['cleared' => true, 'imageID' => $imageID]);
    }

    
    
    
    
    
    
    
    
    public static function wpc_v2_stale_compress_watchdog($imageID)
    {
        $imageID = (int) $imageID;
        if ($imageID <= 0) return false;
        wp_cache_delete($imageID, 'post_meta');
        $ic = get_post_meta($imageID, 'ic_compressing', true);
        $st = is_array($ic) && !empty($ic['status']) ? (string) $ic['status'] : '';
        if ($st !== 'queueing' && $st !== 'optimizing') return false;
        $started = is_array($ic) ? (int) ($ic['time'] ?? 0) : 0;
        if ($started <= 0) return false;
        $deadline = (int) apply_filters('wpc_v2_compress_stall_seconds', 90, $imageID);
        if ((time() - $started) < $deadline) return false;
        
        if (!empty(get_transient('wpc_v2_pending_' . $imageID))) return false;
        $vs = get_post_meta($imageID, 'ic_local_variants', true);
        if (is_array($vs) && !empty($vs)) return false;
        
        delete_post_meta($imageID, 'ic_compressing');
        delete_transient('wps_ic_compress_' . $imageID);
        delete_transient('wpc_v2_pending_' . $imageID);
        delete_transient('wpc_lazy_v2_trigger_' . $imageID);
        
        
        
        
        $worker_reached = !empty(get_transient('wpc_v2_worker_reached_' . $imageID));
        if (!$worker_reached) {
            update_option('wpc_v2_async_unreliable', time(), false);
            $reason = 'the background optimization worker did not survive on this host (dispatch never left the server) — future optimizes will run synchronously; re-optimize this image to complete it';
            error_log('[WPC Watchdog] imageID=' . $imageID . ' DETACH-DEATH (no worker breadcrumb) — async marked unreliable, sync forced site-wide');
        } else {
            $reason = 'no_variants_after_' . $deadline . 's — the worker dispatched but the service returned no result (service-side); re-optimize to retry';
            error_log('[WPC Watchdog] imageID=' . $imageID . ' worker reached dispatch but no variants — service-side, NOT blaming detach');
        }
        delete_transient('wpc_v2_worker_reached_' . $imageID);
        set_transient('wpc_v2_compress_failed_' . $imageID, $reason, 900);
        wp_cache_delete($imageID, 'post_meta');
        return true;
    }

    
    
    
    
    public function wpc_v2_compress_probe()
    {
        self::wpc_require_ajax_nonce();
        if (!current_user_can('manage_options') && !current_user_can('manage_wpc_settings')) {
            wp_send_json_error('forbidden');
        }
        $imageID = absint($_REQUEST['attachment_id'] ?? 0);
        $out = [
            'plugin_version' => defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '',
            'orchestrator'   => function_exists('wpc_v2_orchestrator_url') ? wpc_v2_orchestrator_url() : '',
            'has_apikey'     => function_exists('wpc_v2_get_apikey') ? (wpc_v2_get_apikey() !== '') : null,
            'v2_protocol'    => function_exists('wpc_use_v2_protocol') ? (bool) wpc_use_v2_protocol() : null,
            'pull_enabled'   => function_exists('wpc_v2_pull_enabled') ? (bool) wpc_v2_pull_enabled() : null,
            'async_enabled'  => (bool) apply_filters('wpc_v2_async_dispatch_enabled', true),
            'can_detach'     => function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'),
            'store_broken'   => function_exists('wpc_v2_is_store_broken_active') && wpc_v2_is_store_broken_active(),
            'async_dispatch_ok' => self::wpc_v2_async_dispatch_ok(),
            'async_unreliable_since' => (int) get_option('wpc_v2_async_unreliable', 0),
            'last_dispatch_error' => get_option('wpc_v2_last_dispatch_error', null),
        ];
        
        if (function_exists('wpc_v2_pull_manifest_fetch')) {
            $t0 = microtime(true);
            $r  = wpc_v2_pull_manifest_fetch(0, 1, 0);
            $out['reachability'] = [
                'ok'      => !empty($r['ok']),
                'reason'  => isset($r['error']) ? (string) $r['error'] : (empty($r['ok']) ? 'unknown' : 'reached'),
                'wall_ms' => (int) round((microtime(true) - $t0) * 1000),
                'note'    => !empty($r['ok'])
                    ? 'outbound apikey-signed call reached the service — egress OK; the stall is NOT connectivity'
                    : 'outbound call did NOT reach the service — host egress/firewall/DNS to the orchestrator is the stall cause',
            ];
        } else {
            $out['reachability'] = ['ok' => null, 'reason' => 'manifest_fetch_unavailable'];
        }
        $out['post_reachability'] = self::wpc_v2_probe_post();
        
        $out['loopback'] = ['admin_ajax' => admin_url('admin-ajax.php')];
        if ($imageID > 0) {
            wp_cache_delete($imageID, 'post_meta');
            $ic = get_post_meta($imageID, 'ic_compressing', true);
            $out['image'] = [
                'id'             => $imageID,
                'ic_status'      => get_post_meta($imageID, 'ic_status', true),
                'ic_compressing' => is_array($ic) ? $ic : $ic,
                'attempts'       => get_post_meta($imageID, 'ic_v2_attempts', true),
                'pending'        => !empty(get_transient('wpc_v2_pending_' . $imageID)),
                'last_error'     => get_transient('wpc_v2_compress_failed_' . $imageID),
                'admit'          => wps_ic_image_optimize::refusal($imageID, 'bulk') ?? true,
                'variants'       => is_array(get_post_meta($imageID, 'ic_local_variants', true)) ? count(get_post_meta($imageID, 'ic_local_variants', true)) : 0,
                'worker_reached' => !empty(get_transient('wpc_v2_worker_reached_' . $imageID)),
                'last_envelope'  => get_transient('wpc_v2_last_envelope_' . $imageID),
            ];
        }
        wp_send_json_success($out);
    }

    
    
    
    
    
    public static function wpc_v2_probe_post($force = false)
    {
        if (!function_exists('wpc_v2_orchestrator_url') || !function_exists('wp_remote_post')) {
            return ['ok' => null, 'reason' => 'unavailable'];
        }
        if (!$force) {
            $c = get_transient('wpc_v2_probe_small_cache');
            if (is_array($c)) { $c['cached'] = true; return $c; }
        }
        $url = rtrim((string) wpc_v2_orchestrator_url(), '/') . '/optimize-v2/manifest';
        $apikey = function_exists('wpc_v2_get_apikey') ? (string) wpc_v2_get_apikey() : '';
        $t0 = microtime(true);
        $resp = wp_remote_post($url, [
            'timeout'     => (int) apply_filters('wpc_v2_probe_post_timeout', 8),
            'redirection' => 0,
            'blocking'    => true,
            'headers'     => ['Content-Type' => 'application/json', 'Accept' => 'application/json',
                              'X-WPC-Probe' => '1', 'X-WPC-Apikey-Present' => ($apikey !== '' ? '1' : '0')],
            'body'        => wp_json_encode(['probe' => 1]),
        ]);
        $ms = (int) round((microtime(true) - $t0) * 1000);
        if (is_wp_error($resp)) {
            $out = ['ok' => false, 'http_code' => 0, 'wall_ms' => $ms,
                'error' => $resp->get_error_code() . ': ' . $resp->get_error_message(),
                'note'  => 'POST to the service FAILED (GET works, POST does not) — a proxy/WAF is holding or blocking outbound POST from this host; that is why the encode dispatch hangs'];
            set_transient('wpc_v2_probe_small_cache', $out, 300);
            return $out;
        }
        $code = (int) wp_remote_retrieve_response_code($resp);
        $out = ['ok' => true, 'http_code' => $code, 'wall_ms' => $ms,
            'note' => 'POST reached the service (HTTP ' . $code . ' in ' . $ms . 'ms) — outbound POST is NOT the blocker; any non-2xx here is just the endpoint rejecting a probe body'];
        set_transient('wpc_v2_probe_small_cache', $out, 300);
        return $out;
    }

    
    
    
    
    
    public static function wpc_v2_probe_post_large($force = false)
    {
        if (!function_exists('wpc_v2_orchestrator_url') || !function_exists('wp_remote_post')) {
            return ['ok' => null, 'reason' => 'unavailable'];
        }
        
        if (!$force) {
            $cached = get_transient('wpc_v2_probe_large_cache');
            if (is_array($cached)) { $cached['cached'] = true; return $cached; }
        }
        $url = rtrim((string) wpc_v2_orchestrator_url(), '/') . '/optimize-v2';
        $pad = str_repeat('x', 100 * 1024); 
        $body = wp_json_encode(['apikey' => 'invalid-probe-key-0000', 'imageID' => '0', 'probe' => 1, 'pad' => $pad]);
        $t0 = microtime(true);
        $resp = wp_remote_post($url, [
            'timeout'     => (int) apply_filters('wpc_v2_probe_post_timeout', 15),
            'redirection' => 0,
            'blocking'    => true,
            'headers'     => ['Content-Type' => 'application/json', 'X-WPC-Probe' => 'large'],
            'body'        => $body,
        ]);
        $ms = (int) round((microtime(true) - $t0) * 1000);
        if (is_wp_error($resp)) {
            
            
            
            $err_code = $resp->get_error_code();
            $timed_out = stripos((string) $resp->get_error_message(), 'timed out') !== false
                || stripos((string) $resp->get_error_message(), 'cURL error 28') !== false
                || $err_code === 'http_request_failed';
            if ($timed_out && !self::wpc_v2_prefer_source_url()) {
                update_option('wpc_v2_prefer_source_url', time(), false);
                error_log('[WPC ProbeLarge] large-body blackhole detected — armed source.url dispatch proactively (no 30s click-wait)');
            }
            $out = ['ok' => false, 'bytes' => strlen($body), 'wall_ms' => $ms,
                'error' => $err_code . ': ' . $resp->get_error_message(),
                'armed_source_url' => self::wpc_v2_prefer_source_url(),
                'note'  => 'LARGE POST body did NOT arrive (small probe does) — this host blackholes large outbound POST bodies (MSS/PMTUD or an outbound security appliance). THIS is why encode dispatch times out. Auto-armed source.url (~1KB envelope) so optimizes dodge it now; fix host-side to restore inline.'];
            set_transient('wpc_v2_probe_large_cache', $out, 300);
            return $out;
        }
        $code = (int) wp_remote_retrieve_response_code($resp);
        $out = ['ok' => true, 'http_code' => $code, 'bytes' => strlen($body), 'wall_ms' => $ms,
            'note' => 'large body arrived (HTTP ' . $code . ' in ' . $ms . 'ms) — the ~100KB path is NOT blackholed; the encode timeout is elsewhere'];
        set_transient('wpc_v2_probe_large_cache', $out, 300);
        return $out;
    }

    
    
    
    
    public function wpc_v2_full_debug()
    {
        self::wpc_require_ajax_nonce();
        if (!current_user_can('manage_options') && !current_user_can('manage_wpc_settings')) {
            wp_send_json_error('forbidden');
        }
        $ids = [];
        if (!empty($_REQUEST['ids'])) {
            foreach (explode(',', (string) $_REQUEST['ids']) as $wpc_id) {
                $wpc_id = (int) trim($wpc_id);
                if ($wpc_id > 0) $ids[] = $wpc_id;
            }
        }
        $reach = null;
        if (function_exists('wpc_v2_pull_manifest_fetch')) {
            $t0 = microtime(true);
            $r  = wpc_v2_pull_manifest_fetch(0, 1, 0);
            $reach = ['ok' => !empty($r['ok']), 'reason' => isset($r['error']) ? (string) $r['error'] : 'reached', 'wall_ms' => (int) round((microtime(true) - $t0) * 1000)];
        }
        $post_reach = self::wpc_v2_probe_post();
        $post_reach_large = self::wpc_v2_probe_post_large();
        $out = [
            'plugin_version'         => defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '',
            'at'                     => time(),
            'orchestrator'           => function_exists('wpc_v2_orchestrator_url') ? wpc_v2_orchestrator_url() : '',
            'has_apikey'             => function_exists('wpc_v2_get_apikey') ? (wpc_v2_get_apikey() !== '') : null,
            'reachability'           => $reach,
            'post_reachability'      => $post_reach,
            'post_reachability_large'=> $post_reach_large,
            'dispatch' => [
                'v2_protocol'        => function_exists('wpc_use_v2_protocol') ? (bool) wpc_use_v2_protocol() : null,
                'pull_enabled'       => function_exists('wpc_v2_pull_enabled') ? (bool) wpc_v2_pull_enabled() : null,
                'async_enabled'      => (bool) apply_filters('wpc_v2_async_dispatch_enabled', true),
                'async_dispatch_ok'  => self::wpc_v2_async_dispatch_ok(),
                'async_unreliable_since' => (int) get_option('wpc_v2_async_unreliable', 0),
                'prefer_source_url'  => self::wpc_v2_prefer_source_url(),
                'prefer_source_url_since' => (int) get_option('wpc_v2_prefer_source_url', 0),
                'can_detach'         => function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'),
                'last_dispatch_error'=> get_option('wpc_v2_last_dispatch_error', null),
                'store_broken'       => function_exists('wpc_v2_is_store_broken_active') && wpc_v2_is_store_broken_active(),
                'store_broken_note'  => get_option('wps_ic', null) ? null : null,
            ],
            'bulk' => [
                'process'            => get_option('wps_ic_bulk_process', null),
                'heartbeat'          => (int) get_transient('wpc_bulk_heartbeat'),
                'queue_len'          => (function () { $q = self::wpc_bulk_queue_read(); return is_array($q) && isset($q['queue']) ? count($q['queue']) : 0; })(),
                'inflight'           => self::wpc_bulk_inflight_ids(),
                'ledger'             => self::wpc_bulk_run_json(),
                'draining'           => (int) get_transient('wpc_bulk_compress_draining'),
                'stop_signal'        => (bool) get_transient('wpc_bulk_stop_signal'),
                'sequential'         => (bool) get_option('wpc_bulk_sequential', 0),
            ],
            'server' => [
                'php'                => PHP_VERSION,
                'memory_limit'       => (string) @ini_get('memory_limit'),
                'max_execution_time' => (string) @ini_get('max_execution_time'),
                'admin_ajax'         => admin_url('admin-ajax.php'),
                'curl'               => function_exists('curl_init'),
            ],
            'images' => [],
        ];
        foreach ($ids as $imageID) {
            wp_cache_delete($imageID, 'post_meta');
            self::wpc_v2_stale_compress_watchdog($imageID);
            wp_cache_delete($imageID, 'post_meta');
            $ic = get_post_meta($imageID, 'ic_compressing', true);
            $vs = get_post_meta($imageID, 'ic_local_variants', true);
            $out['images'][] = [
                'id'             => $imageID,
                'exists'         => get_post_type($imageID) === 'attachment',
                'mime'           => get_post_mime_type($imageID),
                'ic_status'      => get_post_meta($imageID, 'ic_status', true),
                'ic_compressing' => is_array($ic) ? $ic : $ic,
                'attempts'       => get_post_meta($imageID, 'ic_v2_attempts', true),
                'admit'          => wps_ic_image_optimize::refusal($imageID, 'bulk') ?? true,
                'pending'        => !empty(get_transient('wpc_v2_pending_' . $imageID)),
                'worker_reached' => !empty(get_transient('wpc_v2_worker_reached_' . $imageID)),
                'last_error'     => get_transient('wpc_v2_compress_failed_' . $imageID),
                'last_envelope'  => get_transient('wpc_v2_last_envelope_' . $imageID),
                'variants'       => is_array($vs) ? count($vs) : 0,
                'excluded'       => get_post_meta($imageID, 'wps_ic_exclude_live', true) === 'true',
            ];
        }
        wp_send_json_success($out);
    }

    public function wps_ic_get_card()
    {
        self::wpc_require_ajax_nonce();
        self::wpc_require_media_action_capability();
        $imageID = absint($_POST['attachment_id'] ?? 0);
        if ($imageID <= 0) {
            wp_send_json_error(['msg' => 'invalid-id']);
        }
        self::wpc_v2_stale_compress_watchdog($imageID);
        $failure_reason = get_transient('wpc_v2_compress_failed_' . $imageID);
        global $wps_ic;
        if (!$wps_ic || !$wps_ic->media_library) {
            wp_send_json_error(['msg' => 'not-ready']);
        }
        $html = $wps_ic->media_library->compress_details($imageID);

        
        $pending = (
            (strpos($html, 'is-restoring') !== false) ||
            (strpos($html, 'is-compressing') !== false) ||
            !empty(get_transient('wps_ic_compress_' . $imageID)) ||
            !empty(get_post_meta($imageID, '_wpc_pending_thumb_regen', true))
        );

        if (!empty($failure_reason)) { $pending = false; }
        if ($pending && function_exists('wpc_schedule_thumb_regen')) {
            wpc_schedule_thumb_regen($imageID);
        }
        wp_send_json_success([
            'html'      => $html,
            'pending'   => $pending,
            'imageID'   => $imageID,
            'ic_status' => get_post_meta($imageID, 'ic_status', true),
            'failed'    => !empty($failure_reason),
            'error'     => $failure_reason ? (string) $failure_reason : '',
        ]);
    }

    public function wps_ic_compress_live()
    {
        self::wpc_require_ajax_nonce();
        self::wpc_require_media_action_capability();
        if (function_exists('webp_uploads_create_sources_property')) {
            wp_send_json_error(['msg' => 'performance-lab-compatibility']);
        }
        @wpc_host_call('set_time_limit', 120);


        $compress_request_arrival_t = isset($_SERVER['REQUEST_TIME_FLOAT'])
            ? (float) $_SERVER['REQUEST_TIME_FLOAT']
            : microtime(true);
        $compress_telemetry_image_id = absint($_POST['attachment_id'] ?? 0);
        register_shutdown_function(function () use ($compress_request_arrival_t, $compress_telemetry_image_id) {
            if (!function_exists('wpc_v2_telemetry_record')) return;
            $ms = (int) round((microtime(true) - $compress_request_arrival_t) * 1000);
            wpc_v2_telemetry_record('compress_live', $ms, [
                'image_id' => $compress_telemetry_image_id,
            ]);
        });

        $imageID = absint($_POST['attachment_id']);
        $status = get_post_meta($imageID, 'ic_status', true);
        if (!empty($status) && $status == 'compressed') {


            global $wps_ic;
            $html = (isset($wps_ic) && isset($wps_ic->media_library))
                ? $wps_ic->media_library->compress_details($imageID)
                : '';
            wp_send_json_error(['msg' => 'file-already-compressed', 'html' => $html]);
        }


        $async_will_fire = apply_filters('wpc_v2_async_dispatch_enabled', true)
            && function_exists('wpc_use_v2_protocol') && wpc_use_v2_protocol()
            && class_exists('WPS_LocalV2');
        if (!$async_will_fire && method_exists(self::$local, 'wait_for_regen_or_clear_stale')) {
            self::$local->wait_for_regen_or_clear_stale($imageID, 15);
        }


        if (method_exists('wps_local_compress', 'preempt_ladder_for')) {
            wps_local_compress::preempt_ladder_for($imageID);
        }


        set_transient('wps_ic_compress_' . $imageID, ['imageID' => $imageID, 'status' => 'compressing', 'time' => time()], 120);


        if (!$async_will_fire) {
            $backupOk = self::$local->backup_all_sizes($imageID);
            if (!$backupOk) {
                wp_send_json_error(['msg' => 'backup-failed']);
            }
        }


        if (function_exists('wpc_use_v2_protocol') && wpc_use_v2_protocol() && class_exists('WPS_LocalV2')) {
            
            
            
            
            
            $async_ok = self::wpc_v2_async_dispatch_ok();

            if ($async_ok && self::dispatch_async_loopback('wpc_async_phase_a', $imageID)) {


                $expected_seed = function_exists('wpc_v2_compute_expected_variants')
                    ? wpc_v2_compute_expected_variants($imageID)
                    : 0;
                update_post_meta($imageID, 'ic_compressing', [
                    'status'            => 'queueing',
                    'expected_variants' => $expected_seed,
                    'time'              => time(),
                ]);
                
                
                
                
                
                
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('media-async-handoff', (string) $imageID, '', []);
                }
                if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled')
                    && !wp_next_scheduled('wpc_async_verify353', [(int) $imageID])) {
                    wp_schedule_single_event(time() + 20, 'wpc_async_verify353', [(int) $imageID]);
                }


                if (function_exists('wpc_v2_pull_enabled') && wpc_v2_pull_enabled()) {
                    $deadline = (int) (microtime(true) * 1000) + 60000;
                    $current  = (int) get_option('wpc_v2_drain_alive_until_ms', 0);
                    if ($deadline > $current) {
                        update_option('wpc_v2_drain_alive_until_ms', $deadline, false);
                    }
                    if (function_exists('wpc_v2_pull_drain_fire')) {
                        wpc_v2_pull_drain_fire();
                    }
                }
                error_log('[WPC AsyncDispatch] compress_live imageID=' . $imageID . ' dispatched_async — returning queued in ~300ms instead of holding worker for Phase A wall');
                wp_send_json_success([
                    'queued'    => true,
                    'immediate' => false,
                    'imageID'   => $imageID,
                    'v2'        => true,
                ]);
            }


            if ($async_ok && !self::claim_async_token_for_sync('wpc_async_phase_a', $imageID)) {
                global $wps_ic;
                wp_cache_delete($imageID, 'post_meta');
                $inflight_html = (isset($wps_ic) && isset($wps_ic->media_library))
                    ? $wps_ic->media_library->compress_details($imageID)
                    : '';
                error_log('[WPC V2Route] imageID=' . $imageID . ' sync_fallback_stand_down — worker owns compress, heartbeat will track');
                wp_send_json_success(['html' => $inflight_html, 'immediate' => false, 'v2' => true, 'in_flight' => true]);
            }
            if (isset(self::$local) && method_exists(self::$local, 'backup_all_sizes')) {
                $backupOk_sync = self::$local->backup_all_sizes($imageID);
                if (!$backupOk_sync) {
                    wp_send_json_error(['msg' => 'backup-failed']);
                }
            }
            
            
            
            
            set_transient('wpc_v2_worker_reached_' . $imageID, time(), 600);
            $v2_result = wps_ic_image_optimize::dispatch($imageID, 'ml-button', ['resubmit_reason' => 'user_recompress']);
            if (!empty($v2_result['ok'])) {
                global $wps_ic;


                wp_cache_delete('_transient_wps_ic_compress_' . $imageID, 'options');
                wp_cache_delete('_transient_timeout_wps_ic_compress_' . $imageID, 'options');
                wp_cache_delete($imageID, 'post_meta');

                $html = $wps_ic->media_library->compress_details($imageID);


                set_transient('wpc_v2_phase_a_done_' . $imageID, time(), 3600);
                error_log('[WPC V2Route] imageID=' . $imageID . ' SUCCESS wall_ms=' . ((int) ($v2_result['wall_ms'] ?? 0)) . ' jobId=' . substr((string) ($v2_result['jobId'] ?? ''), 0, 8));
                wp_send_json_success(['html' => $html, 'immediate' => true, 'v2' => true, 'jobId' => $v2_result['jobId'] ?? null]);
            }


            if (!empty($v2_result['error']) && $v2_result['error'] === 'already_in_flight') {
                global $wps_ic;
                wp_cache_delete($imageID, 'post_meta');
                $html = (isset($wps_ic) && isset($wps_ic->media_library))
                    ? $wps_ic->media_library->compress_details($imageID)
                    : '';
                error_log('[WPC V2Route] imageID=' . $imageID . ' already_in_flight — JS will heartbeat-poll for completion');
                wp_send_json_success(['html' => $html, 'immediate' => false, 'v2' => true, 'in_flight' => true]);
            }
            
            error_log(sprintf(
                '[WPC V2Route] imageID=%d FAILED error=%s http_code=%d detail=%s wall_ms=%d — falling through to v1',
                $imageID,
                $v2_result['error']  ?? 'unknown',
                (int) ($v2_result['http_code'] ?? 0),
                substr((string) ($v2_result['detail'] ?? ''), 0, 200),
                (int) ($v2_result['wall_ms'] ?? 0)
            ));
            
            
            
            
            
            
            
            
            
            $transport_failed = empty($v2_result['ok'])
                && (($v2_result['error'] ?? '') === 'transport'
                    || (int) ($v2_result['http_code'] ?? 0) === 0
                    || stripos((string) ($v2_result['detail'] ?? ''), 'timed out') !== false
                    || stripos((string) ($v2_result['detail'] ?? ''), 'cURL error 28') !== false);
            if ($transport_failed && !self::wpc_v2_prefer_source_url()) {
                update_option('wpc_v2_prefer_source_url', time(), false);
                error_log('[WPC V2Route] imageID=' . $imageID . ' TRANSPORT TIMEOUT with inline body — host blackholes large POST; switched to source.url dispatch, retrying inline-free');
                $retry_result = wps_ic_image_optimize::dispatch($imageID, 'ml-button', ['resubmit_reason' => 'source_url_retry', 'force_url_source' => true]);
                if (!empty($retry_result['ok'])) {
                    global $wps_ic;
                    wp_cache_delete($imageID, 'post_meta');
                    $details_html = (isset($wps_ic) && isset($wps_ic->media_library)) ? $wps_ic->media_library->compress_details($imageID) : '';
                    set_transient('wpc_v2_phase_a_done_' . $imageID, time(), 3600);
                    error_log('[WPC V2Route] imageID=' . $imageID . ' source.url retry SUCCESS');
                    wp_send_json_success(['html' => $details_html, 'immediate' => true, 'v2' => true, 'source_url_retry' => true, 'jobId' => $retry_result['jobId'] ?? null]);
                }
                $v2_result = $retry_result; 
            }
            if (empty($v2_result['ok']) && ($v2_result['error'] ?? '') !== 'already_in_flight') {
                $dispatch_error = 'dispatch to the optimization service failed: ' . (string) ($v2_result['error'] ?? 'unknown')
                    . ' (http ' . (int) ($v2_result['http_code'] ?? 0) . ')'
                    . (($v2_result['detail'] ?? '') !== '' ? ' — ' . substr((string) $v2_result['detail'], 0, 240) : '');
                set_transient('wpc_v2_compress_failed_' . $imageID, $dispatch_error, 900);
                update_option('wpc_v2_last_dispatch_error', ['id' => $imageID, 'err' => $dispatch_error, 't' => time()], false);
                $compressing_meta = get_post_meta($imageID, 'ic_compressing', true);
                if (is_array($compressing_meta) && in_array(($compressing_meta['status'] ?? ''), ['optimizing', 'queueing'], true)) {
                    delete_post_meta($imageID, 'ic_compressing');
                }
                delete_transient('wps_ic_compress_' . $imageID);
                error_log('[WPC V2Route] imageID=' . $imageID . ' dispatch error surfaced + optimizing state cleared: ' . $dispatch_error);
            }


            wp_cache_delete('_transient_wps_ic_compress_' . $imageID, 'options');
            wp_cache_delete('_transient_timeout_wps_ic_compress_' . $imageID, 'options');
            wp_cache_delete($imageID, 'post_meta');
            $ic_compressing_now = get_post_meta($imageID, 'ic_compressing', true);
            if (is_array($ic_compressing_now) && ($ic_compressing_now['status'] ?? '') === 'compressed') {
                global $wps_ic;
                $html = $wps_ic->media_library->compress_details($imageID);
                error_log('[WPC V2Route] imageID=' . $imageID . ' eager_already_compressed — skipping v1 fallthrough');
                wp_send_json_success(['html' => $html, 'immediate' => true, 'v2_eager_kept' => true]);
            }
        }


        self::$local->singleCompressV4($imageID, 'silent', true, 'single');

        $newStatus = get_post_meta($imageID, 'ic_status', true);
        global $wps_ic;
        $html = $wps_ic->media_library->compress_details($imageID);

        if ($newStatus === 'compressed') {
            wp_send_json_success(['html' => $html, 'immediate' => true]);
        }
        wp_send_json_error(['msg' => 'unable-to-contact-api', 'html' => $html]);
    }


    




    public static function run_v2_optimize($imageID, array $option_overrides = [])
    {
        return wps_ic_image_optimize::dispatch((int) $imageID, 'ml-button', $option_overrides);
    }


    public static function prepare_v2_optimize($imageID, array $option_overrides = [])
    {
        $imageID = (int) $imageID;
        if ($imageID <= 0 || get_post_type($imageID) !== 'attachment') {
            return ['ok' => false, 'error' => 'invalid_imageID'];
        }

        $options = get_option(WPS_IC_OPTIONS);
        $apikey  = is_array($options) && !empty($options['api_key']) ? (string) $options['api_key'] : '';
        if ($apikey === '') {
            return ['ok' => false, 'error' => 'no_apikey'];
        }


        $plugin_max_width = is_array($options) && !empty($options['maxWidth'])
            ? (int) $options['maxWidth']
            : 2560;

        if (!function_exists('wpc_v2_orchestrator_url')) {
            return ['ok' => false, 'error' => 'orchestrator_url_resolver_missing'];
        }
        $orchestrator_url = wpc_v2_orchestrator_url();
        if ($orchestrator_url === '') {
            return ['ok' => false, 'error' => 'no_orchestrator_url'];
        }


        $meta = wp_get_attachment_metadata($imageID);
        $abs_parent = get_attached_file($imageID);
        $parent_dir = $abs_parent ? dirname($abs_parent) : '';

        $build_filenames = static function ($label) use ($imageID) {
            $names = [];
            foreach (['jpeg', 'webp', 'avif'] as $fmt_name) {
                $name = function_exists('wpc_v2_variant_filename') ? wpc_v2_variant_filename($imageID, $label, $fmt_name) : '';
                if ($name === '') {
                    return null;
                }
                $names[$fmt_name] = $name;
            }
            return $names;
        };


        $needed_widths = [];
        if (isset($option_overrides['needed_widths']) && is_array($option_overrides['needed_widths'])) {
            foreach ($option_overrides['needed_widths'] as $w) {
                $w = (int) $w;
                if ($w > 0) $needed_widths[] = $w;
            }
        }
        $size_in_needed = function ($size_width) use ($needed_widths) {
            if (empty($needed_widths)) return true;
            foreach ($needed_widths as $need) {
                if (abs((int) $size_width - $need) <= 15) return true;
            }
            return false;
        };


        $iw_ceiling = 0;
        $envelope_on_rv = apply_filters('wpc_envelope_ideal_widths', (string) get_option('wpc_envelope_ideal_widths', '1') === '1');
        if ($envelope_on_rv) {
            $iw_mem_rv = get_post_meta($imageID, 'wpc_ideal_widths', true);
            if (is_array($iw_mem_rv) && !empty($iw_mem_rv)) {
                $iw_ceiling = (int) round(max(array_map('intval', $iw_mem_rv)) * 1.3);
            }
        }

        $variants = [];
        $seen_labels = [];
        $smart_skipped = [];
        if (is_array($meta) && !empty($meta['sizes'])) {
            foreach ($meta['sizes'] as $label => $info) {
                if (!is_string($label) || $label === '') continue;
                $size_w = isset($info['width']) ? (int) $info['width'] : 0;
                if (!$size_in_needed($size_w)) {
                    $smart_skipped[] = $label . '(' . $size_w . 'w)';
                    continue;
                }
                if ($iw_ceiling > 0 && $size_w > $iw_ceiling) {
                    $smart_skipped[] = $label . '(' . $size_w . 'w>ceiling' . $iw_ceiling . ')';
                    continue;
                }
                $sub_file  = isset($info['file']) ? (string) $info['file'] : '';
                $sub_path  = ($sub_file !== '' && $parent_dir !== '') ? $parent_dir . '/' . $sub_file : '';
                $sub_bytes = ($sub_path !== '' && is_file($sub_path)) ? (int) filesize($sub_path) : 0;
                $variants[] = [
                    'sizeLabel'     => (string) $label,
                    'maxWidth'      => $size_w,
                    'maxHeight'     => isset($info['height']) ? (int) $info['height'] : 0,
                    'crop'          => function_exists('wpc_v2_subsize_crop') ? wpc_v2_subsize_crop($label, (array) $info, $meta) : ($label === 'thumbnail'),
                    'filenames'     => $sub_file !== '' ? $build_filenames($label) : null,
                    'originalBytes' => $sub_bytes,
                ];
                $seen_labels[$label] = true;
            }
        }
        if (!empty($needed_widths)) {
            error_log(sprintf(
                '[WPC PrepV2] imageID=%d smart_lazy needed_widths=[%s] kept_sub_sizes=%d skipped=[%s]',
                $imageID,
                implode(',', $needed_widths),
                count($variants),
                implode(',', $smart_skipped)
            ));
        }


        if (apply_filters('wpc_envelope_ideal_widths', (string) get_option('wpc_envelope_ideal_widths', '1') === '1')) {
            $iw_env = get_post_meta($imageID, 'wpc_ideal_widths', true);
            $nat_w_env = is_array($meta) && !empty($meta['width']) ? (int) $meta['width'] : 0;
            $nat_h_env = is_array($meta) && !empty($meta['height']) ? (int) $meta['height'] : 0;
            $stem_env = '';
            if ($abs_parent) {
                $b_env = basename($abs_parent);
                $d_env = strrpos($b_env, '.');
                $stem_env = preg_replace('/-scaled$/', '', $d_env === false ? $b_env : substr($b_env, 0, $d_env));
            }
            if ($nat_w_env > 0 && $nat_h_env > 0 && $stem_env !== '') {
                $env_added = 0;
                $iw_env = is_array($iw_env) ? array_map('intval', $iw_env) : [];


                rsort($iw_env, SORT_NUMERIC);
                foreach ($iw_env as $w_env) {
                    if ($env_added >= 6) break;
                    $w_env = (int) $w_env;
                    if ($w_env < 200 || $w_env >= $nat_w_env) continue;
                    $near_env = false;
                    foreach ($variants as $ve) {
                        $vw = isset($ve['maxWidth']) ? (int) $ve['maxWidth'] : 0; 
                        if ($vw >= $w_env && $vw > 0 && ($vw - $w_env) / $w_env < 0.08) { $near_env = true; break; }
                    }
                    if ($near_env) continue;
                    $h_env = (int) round($w_env * $nat_h_env / $nat_w_env);
                    if ($h_env < 1) continue;
                    $suffix_env = wpc_v2_adaptive_variant_suffix($w_env, $meta);
                    $label_env = ltrim($suffix_env, '-');
                    if (isset($seen_labels[$label_env])) continue;
                    $seen_labels[$label_env] = true;
                    $variant_env = [
                        'sizeLabel'     => $label_env,
                        'maxWidth'      => $w_env,
                        'maxHeight'     => $h_env,
                        'crop'          => false,
                        'filenames'     => ['jpeg' => $stem_env . $suffix_env . '.jpg', 'webp' => $stem_env . $suffix_env . '.webp', 'avif' => $stem_env . $suffix_env . '.avif'],
                        'originalBytes' => 0,
                    ];


                    if (apply_filters('wpc_envelope_per_variant_formats', (string) get_option('wpc_envelope_per_variant_formats', '1') === '1')) {
                        $variant_env['formats'] = ['avif'];
                        if (class_exists('WPC_Delivery_Resolver')) {
                            $iw_set = get_option(WPS_IC_SETTINGS);
                            $iw_set = is_array($iw_set) ? $iw_set : [];
                            if (WPC_Delivery_Resolver::format_barred('avif', $iw_set)) {
                                if (WPC_Delivery_Resolver::format_barred('webp', $iw_set)) {
                                    unset($seen_labels[$label_env]);
                                    continue;
                                }
                                $variant_env['formats'] = ['webp'];
                            }
                        }
                    }
                    $variants[] = $variant_env;
                    $env_added++;
                }
            }
        }

        if (!empty($option_overrides['extra_variants']) && is_array($option_overrides['extra_variants'])) {
            foreach ($option_overrides['extra_variants'] as $extra_variant) {
                if (is_array($extra_variant) && !empty($extra_variant['sizeLabel']) && is_string($extra_variant['sizeLabel']) && empty($seen_labels[$extra_variant['sizeLabel']])) {
                    $seen_labels[$extra_variant['sizeLabel']] = true;
                    $variants[] = $extra_variant;
                }
            }
        }

        $is_smart_lazy_trim = !empty($needed_widths);
        $include_scaled = empty($seen_labels['scaled'])
            && (!$is_smart_lazy_trim || $size_in_needed($plugin_max_width));
        $include_original = empty($seen_labels['original'])
            && (!$is_smart_lazy_trim || $size_in_needed($plugin_max_width));

        if ($include_scaled) {
            $scaled_bytes = ($abs_parent && is_file($abs_parent)) ? (int) filesize($abs_parent) : 0;
            $variants[] = [
                'sizeLabel'     => 'scaled',
                'maxWidth'      => $plugin_max_width,
                'maxHeight'     => $plugin_max_width,
                'crop'          => false,
                'filenames'     => $abs_parent ? $build_filenames('scaled') : null,
                'originalBytes' => $scaled_bytes,
            ];
        }
        if ($include_original) {
            $orig_path = function_exists('wp_get_original_image_path') ? wp_get_original_image_path($imageID) : $abs_parent;
            if (!$orig_path) $orig_path = $abs_parent;
            $orig_bytes = ($orig_path && is_file($orig_path)) ? (int) filesize($orig_path) : 0;
            $variants[] = [
                'sizeLabel'     => 'original',
                'maxWidth'      => $plugin_max_width,
                'maxHeight'     => $plugin_max_width,
                'crop'          => false,
                'parent'        => true,
                'filenames'     => $orig_path ? $build_filenames('original') : null,
                'originalBytes' => $orig_bytes,
            ];
        }


        if ($is_smart_lazy_trim && !$include_original && !empty($variants)) {
            $has_parent = false;
            foreach ($variants as $v) {
                if (!empty($v['parent'])) { $has_parent = true; break; }
            }
            if (!$has_parent) {
                $largest_idx = 0;
                $largest_w = 0;
                foreach ($variants as $idx => $v) {
                    $w = isset($v['maxWidth']) ? (int) $v['maxWidth'] : 0;
                    if ($w > $largest_w) {
                        $largest_w = $w;
                        $largest_idx = $idx;
                    }
                }
                $variants[$largest_idx]['parent'] = true;
            }
        }


        update_post_meta($imageID, '_wpc_compress_started_at', time());

        


        delete_transient('wpc_v2_pending_' . $imageID);


        delete_transient('wpc_v2_callbacks_blocked_' . $imageID);


        
        
        
        
        
        
        
        $env_formats = ['jpeg', 'webp', 'avif'];
        if (apply_filters('wpc_envelope_formats_v2', (string) get_option('wpc_envelope_formats_v2', '1') === '1')) {
            $s_fmt    = get_option(WPS_IC_SETTINGS);
            $s_fmt    = is_array($s_fmt) ? $s_fmt : [];
            $ceil_fmt = class_exists('WPC_Delivery_Resolver') ? WPC_Delivery_Resolver::effective_ceiling($s_fmt) : 'avif';
            $env_formats = ['jpeg'];
            $bar_w_fmt = class_exists('WPC_Delivery_Resolver') && WPC_Delivery_Resolver::format_barred('webp', $s_fmt);
            $bar_a_fmt = class_exists('WPC_Delivery_Resolver') && WPC_Delivery_Resolver::format_barred('avif', $s_fmt);
            if (!$bar_w_fmt && ($ceil_fmt === 'webp' || $ceil_fmt === 'avif' || !empty($s_fmt['generate_webp']))) $env_formats[] = 'webp';
            if (!$bar_a_fmt && ($ceil_fmt === 'avif' || !empty($s_fmt['picture_avif']))) $env_formats[] = 'avif';
        } elseif (class_exists('WPC_Delivery_Resolver')) {
            $s_fmt = get_option(WPS_IC_SETTINGS);
            $s_fmt = is_array($s_fmt) ? $s_fmt : [];
            foreach (['webp', 'avif'] as $fmt_off) {
                if (WPC_Delivery_Resolver::format_barred($fmt_off, $s_fmt)) { $env_formats = array_values(array_diff($env_formats, [$fmt_off])); }
            }
        }
        if (function_exists('wpc_should_rewrite_jpeg_inplace') && !wpc_should_rewrite_jpeg_inplace()) {
            $env_formats = array_values(array_diff($env_formats, ['jpeg']));
            if (empty($env_formats)) {
                $env_formats = ['avif'];
                if (class_exists('WPC_Delivery_Resolver')) {
                    $fb_set = get_option(WPS_IC_SETTINGS);
                    $fb_set = is_array($fb_set) ? $fb_set : [];
                    if (WPC_Delivery_Resolver::format_barred('avif', $fb_set)) {
                        $env_formats = WPC_Delivery_Resolver::format_barred('webp', $fb_set) ? ['jpeg'] : ['webp'];
                    }
                }
            }
        }
        if (function_exists('wpc_encode_on_view_formats_off') && wpc_encode_on_view_formats_off((string) ($option_overrides['dispatch_reason'] ?? ''))) {
            $env_formats = array_values(array_diff($env_formats, ['webp', 'avif']));
        }
        $formats = is_array($option_overrides['formats'] ?? null) ? $option_overrides['formats'] : $env_formats;
        $expected_now = 0;
        if (!empty($variants)) {
            $expected_now = count($variants) * max(1, count($formats));
        }
        update_post_meta($imageID, 'ic_compressing', [
            'status'            => 'optimizing',
            'expected_variants' => $expected_now,
            'time'              => time(),
        ]);
        wp_cache_delete($imageID, 'post_meta');
        
        
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('media-dispatch', (string) $imageID, '', ['ctx' => (string) ($option_overrides['triggerContext'] ?? 'single'), 'ev' => $expected_now, 'vc' => is_array($variants) ? count($variants) : -1, 'fmts' => implode(',', (array) $formats)]);
        }

        $t0 = microtime(true);


        
        
        set_transient('wpc_v2_t0_ms_' . $imageID, (int) round($t0 * 1000), 1800);


        delete_transient('wpc_v2_phase_a_done_' . $imageID);


        delete_transient('wpc_v2_bg_retry_count_' . $imageID);
        delete_transient('wpc_v2_bg_retry_fired_' . $imageID);


        $client = new WPS_LocalV2($apikey, $orchestrator_url);
        
        
        
        $dispatch_options = array_merge([
            'level'          => function_exists('wpc_v2_level') ? wpc_v2_level() : 'intelligent',
            'formats'        => $env_formats,
            'triggerContext' => 'media-library-click',
            'callback_url'   => rest_url('wpc/v2/bg_swap'),
            'force_url_source' => self::wpc_v2_prefer_source_url(),
        ], $option_overrides);

        return [
            'ok'       => true,
            'client'   => $client,
            'variants' => $variants,
            'options'  => $dispatch_options,
            't0'       => $t0,
        ];
    }


    private static function compute_variant_dimensions_string($key, $imageID, $cached_meta = null)
    {
        $key = (string) $key;
        $imageID = (int) $imageID;
        if ($imageID <= 0) return '';

        
        $base = preg_replace('/-(avif|webp|png|jpe?g)$/i', '', $key);

        
        if ($cached_meta === null) {
            $cached_meta = wp_get_attachment_metadata($imageID);
        }
        if (!is_array($cached_meta)) $cached_meta = [];

        
        if (preg_match('/^wpc_(\d+)$/i', $base, $m)) {
            $w = (int) $m[1];
            $h = self::compute_proportional_height_for_modal($imageID, $w, $cached_meta);
            return $h > 0 ? ($w . '×' . $h) : ($w . '×?');
        }
        if (preg_match('/^(\d+)w$/i', $base, $m)) {
            $w = (int) $m[1];
            $h = self::compute_proportional_height_for_modal($imageID, $w, $cached_meta);
            return $h > 0 ? ($w . '×' . $h) : ($w . '×?');
        }

        
        if (!empty($cached_meta['sizes'][$base]['width']) && !empty($cached_meta['sizes'][$base]['height'])) {
            return (int) $cached_meta['sizes'][$base]['width'] . '×' . (int) $cached_meta['sizes'][$base]['height'];
        }


        
        
        if (preg_match('/^(\d+)x(\d+)$/i', $base, $m)) {
            return (int) $m[1] . '×' . (int) $m[2];
        }

        


        $base_lower = strtolower($base);
        if ($base_lower === 'original' || $base_lower === 'unscaled') {
            $sw = 0; $sh = 0;
            if (function_exists('wp_get_original_image_path')) {
                $orig_path = wp_get_original_image_path($imageID);
                if ($orig_path && file_exists($orig_path)) {
                    $sz = @getimagesize($orig_path);
                    if (is_array($sz) && !empty($sz[0]) && !empty($sz[1])) {
                        $sw = (int) $sz[0]; $sh = (int) $sz[1];
                    }
                }
            }
            if (($sw <= 0 || $sh <= 0) && !empty($cached_meta['width']) && !empty($cached_meta['height'])) {
                $sw = (int) $cached_meta['width']; $sh = (int) $cached_meta['height'];
            }
            if ($sw <= 0 || $sh <= 0) return '';

            $wpsic_opts = get_option('wps_ic');
            $maxw = (is_array($wpsic_opts) && !empty($wpsic_opts['maxWidth'])) ? (int) $wpsic_opts['maxWidth'] : 2560;
            if ($maxw < 1) $maxw = 2560;

            if (function_exists('wp_constrain_dimensions')) {
                $cd = wp_constrain_dimensions($sw, $sh, $maxw, $maxw);
                if (is_array($cd) && !empty($cd[0]) && !empty($cd[1])) {
                    return (int) $cd[0] . '×' . (int) $cd[1];
                }
            }
            
            $longest = max($sw, $sh);
            if ($longest > $maxw) {
                $scale = $maxw / $longest;
                $sw = (int) round($sw * $scale);
                $sh = (int) round($sh * $scale);
            }
            return $sw . '×' . $sh;
        }

        
        if ($base_lower === 'scaled') {
            if (!empty($cached_meta['width']) && !empty($cached_meta['height'])) {
                return (int) $cached_meta['width'] . '×' . (int) $cached_meta['height'];
            }
            return '';
        }

        
        if ($base_lower === 'thumb' && !empty($cached_meta['sizes']['thumbnail']['width'])) {
            return (int) $cached_meta['sizes']['thumbnail']['width'] . '×' . (int) $cached_meta['sizes']['thumbnail']['height'];
        }

        
        return '';
    }

    





    private static function compute_proportional_height_for_modal($imageID, $width, $meta)
    {
        $width = (int) $width;
        if ($width <= 0) return 0;

        $src_w = 0; $src_h = 0;
        if (function_exists('wp_get_original_image_path')) {
            $orig = wp_get_original_image_path($imageID);
            if ($orig && file_exists($orig)) {
                $sz = @getimagesize($orig);
                if (is_array($sz) && !empty($sz[0]) && !empty($sz[1])) {
                    $src_w = (int) $sz[0]; $src_h = (int) $sz[1];
                }
            }
        }
        if ($src_w === 0 || $src_h === 0) {
            if (is_array($meta) && !empty($meta['width']) && !empty($meta['height'])) {
                $src_w = (int) $meta['width']; $src_h = (int) $meta['height'];
            }
        }
        if ($src_w === 0 || $src_h === 0) return 0;
        return (int) round($width * ($src_h / $src_w));
    }


    private static function format_variant_dimensions($key, $imageID)
    {
        $key = (string) $key;

        
        $base = preg_replace('/-(avif|webp|png|jpe?g)$/i', '', $key);

        
        if (preg_match('/^wpc_(\d+)$/i', $base, $m)) {
            return $m[1] . 'w';
        }

        
        if (preg_match('/^(\d+)w$/i', $base)) {
            return $base;
        }


        if ($base === '1536x1536' || $base === '2048x2048') {
            $meta_fd = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata((int) $imageID) : false;
            if (is_array($meta_fd) && !empty($meta_fd['sizes'][$base]['width']) && !empty($meta_fd['sizes'][$base]['height'])) {
                return (int) $meta_fd['sizes'][$base]['width'] . 'x' . (int) $meta_fd['sizes'][$base]['height'];
            }
            return $base === '1536x1536' ? 'Max 1536' : 'Max 2048';
        }

        
        
        return ucfirst(str_replace(['_', '-'], ' ', $base));
    }

    


    public function wps_ic_image_stats()
    {
        self::wpc_require_ajax_nonce('wps_ic_nonce');


        if (!current_user_can('upload_files')) {
            wp_send_json_error('Unauthorized');
        }

        $imageID = absint($_POST['attachment_id'] ?? 0);
        if (!$imageID) wp_send_json_error();
        if (!current_user_can('edit_post', $imageID)) wp_send_json_error('Unauthorized', 403);

        $variants   = get_post_meta($imageID, 'ic_local_variants', true);

        if (empty($variants) || !is_array($variants)) {
            wp_send_json_error(['msg' => 'No variant data available']);
        }


        $display_signature = '';
        foreach ($variants as $vkey => $vdata) {
            $display_signature .= $vkey . ':'
                . (int) ($vdata['size'] ?? 0) . ':'
                . (int) ($vdata['originalSize'] ?? 0) . ':'
                . (int) ($vdata['savings'] ?? 0) . ':'
                . (!empty($vdata['bg_no_improvement']) ? '1' : '0') . ';';
        }
        $variants_hash = md5($display_signature);


        $cache_key     = 'wpc_stats_html_v13_' . $imageID . '_' . $variants_hash;
        $cached_html   = get_transient($cache_key);
        if (is_string($cached_html) && $cached_html !== '') {
            wp_send_json_success(['html' => function_exists('wpc_ml_purge_into_modal') ? wpc_ml_purge_into_modal($cached_html, $imageID) : $cached_html, 'cached' => true]);
        }

        $_render_start = microtime(true);

        $ic_savings = get_post_meta($imageID, 'ic_savings', true);
        $ic_base    = get_post_meta($imageID, 'ic_savings_baseline', true);
        $ic_bytes   = get_post_meta($imageID, 'ic_savings_bytes', true);
        $ic_format  = get_post_meta($imageID, 'ic_savings_format', true);
        $ic_ai      = get_post_meta($imageID, 'ic_ai_meta', true);
        $title      = get_the_title($imageID);

        if (empty($variants) || !is_array($variants)) {
            wp_send_json_error(['msg' => 'No variant data available']);
        }

        
        $quality_grade = '';
        if (!empty($ic_ai['ssim'])) {
            $ssim = floatval($ic_ai['ssim']);
            if ($ssim >= 0.999) $quality_grade = 'A+';
            elseif ($ssim >= 0.997) $quality_grade = 'A';
            elseif ($ssim >= 0.995) $quality_grade = 'A-';
            elseif ($ssim >= 0.99) $quality_grade = 'B+';
            else $quality_grade = 'B';
        }

        
        $brand_svg = class_exists('whtlbl_whitelabel_plugin')
            ? '<svg width="28" height="28" viewBox="0 0 640 512" fill="currentColor"><path d="M528-16l-32 0 0 64-64 0 0 32 64 0 0 64 32 0 0-64 64 0 0-32-64 0 0-64zM288 320c80.6-35.8 128.6-57.2 144-64-15.4-6.8-63.4-28.2-144-64-35.8-80.6-57.2-128.6-64-144-6.8 15.4-28.2 63.4-64 144-80.6 35.8-128.6 57.2-144 64 15.4 6.8 63.4 28.2 144 64 35.8 80.6 57.2 128.6 64 144 6.8-15.4 28.2-63.4 64-144zm-64 65.2l-34.8-78.2-5-11.2-11.2-5-78.2-34.8 78.2-34.8 11.2-5 5-11.2 34.8-78.2 34.8 78.2 5 11.2 11.2 5 78.2 34.8-78.2 34.8-11.2 5-5 11.2-34.8 78.2zM496 384l0-16-32 0 0 64-64 0 0 32 64 0 0 64 32 0 0-64 64 0 0-32-64 0 0-48z"/></svg>'
            : '<svg width="28" height="28" viewBox="0 0 512 512" fill="currentColor"><path d="M322.4 192C358.9 59.4 379.4-15.3 384-32L340.9 3.9 38.4 256 0 288 198.4 288 189.6 320c-36.5 132.6-57 207.3-61.6 224l43.1-35.9 302.5-252.1 38.4-32-198.4 0 8.8-32zm101.2 64L185.9 454.1c34.3-124.6 52.4-190.6 54.5-198.1l-152 0 237.7-198.1C291.8 182.5 273.7 248.5 271.6 256l152 0z"/></svg>';


        $wp_meta      = wp_get_attachment_metadata($imageID);
        $wp_orig_path = function_exists('wp_get_original_image_path') ? wp_get_original_image_path($imageID) : null;
        $backup_dir   = WP_CONTENT_DIR . '/wpc-backups/';
        $attached_rel = is_array($wp_meta) && !empty($wp_meta['file']) ? $wp_meta['file'] : '';


        $canonical_orig = function ($base) use ($imageID, $wp_meta, $variants) {
            if (class_exists('WPC_Modern_Delivery')
                && method_exists('WPC_Modern_Delivery', 'canonical_original_size')) {
                return WPC_Modern_Delivery::canonical_original_size($imageID, $base, $wp_meta, $variants);
            }
            return 0;
        };


        $full_orig = 0;
        foreach (['scaled', 'full', 'original'] as $fb) {
            $full_orig = (int) $canonical_orig($fb);
            if ($full_orig > 0) break;
        }
        if ($full_orig <= 0 && function_exists('get_attached_file')) {
            $af = get_attached_file($imageID);
            if (is_string($af) && $af !== '' && @file_exists($af)) $full_orig = (int) @filesize($af);
        }
        if ($full_orig <= 0 && function_exists('wp_get_original_image_path')) {
            $op = wp_get_original_image_path($imageID);
            if (is_string($op) && $op !== '' && @file_exists($op)) $full_orig = (int) @filesize($op);
        }

        
        $optimized_rows = [];
        $skipped_rows = [];
        foreach ($variants as $label => $data) {
            $opt        = intval($data['size'] ?? 0);
            $is_skipped = !empty($data['skipped']);


            $base = preg_replace('/-(avif|webp|jpe?g|png)$/i', '', $label);
            $orig = $canonical_orig($base);

            


            if ($orig <= 0) {
                $orig = intval($data['originalSize'] ?? 0);
            }


            if ($orig <= 0 && $opt > 0) {
                foreach ($variants as $sib_key => $sib_data) {
                    $sib_base = preg_replace('/-(avif|webp|jpe?g|png)$/i', '', $sib_key);
                    if ($sib_base === $base && (int) ($sib_data['originalSize'] ?? 0) > 0) {
                        $orig = (int) $sib_data['originalSize'];
                        break;
                    }
                }
            }


            $orig_is_full = false;
            if ($orig <= 0 && $full_orig > 0) { $orig = $full_orig; $orig_is_full = true; }

            
            


            $pct = ($orig > 0 && $opt > 0 && $opt < $orig)
                ? round((1 - $opt / $orig) * 100, 2)
                : 0;


            if ($opt <= 0) continue;
            if ($orig > 0 && !$orig_is_full && $pct >= 99.9) continue;

            $fmt_class = 'wpc-fmt-jpeg';
            $fmt_label = 'JPEG';
            if (strpos($label, 'webp') !== false) { $fmt_class = 'wpc-fmt-webp'; $fmt_label = 'WebP'; }
            elseif (strpos($label, 'avif') !== false) { $fmt_class = 'wpc-fmt-avif'; $fmt_label = 'AVIF'; }
            elseif (strpos($label, 'png') !== false) { $fmt_class = 'wpc-fmt-png'; $fmt_label = 'PNG'; }


            $display_label = self::format_variant_dimensions($label, $imageID);


            $dimensions_str = self::compute_variant_dimensions_string($label, $imageID, $wp_meta);


            $t_ms = isset($data['bg_t_from_click_ms']) ? (int) $data['bg_t_from_click_ms'] : 0;

            $row = ['orig' => $orig, 'opt' => $opt, 'pct' => $pct, 'fmt_class' => $fmt_class, 'fmt_label' => $fmt_label, 'display_label' => $display_label, 'dimensions' => $dimensions_str, 't_ms' => $t_ms];
            if ($is_skipped) { $skipped_rows[] = $row; } else { $optimized_rows[] = $row; }
        }
        usort($optimized_rows, function($a, $b) { return $b['pct'] <=> $a['pct']; });


        $html  = '<style>';


        $html .= 'body .swal2-popup.wpc-stats-swal,body .wpc-stats-swal.swal2-popup{';
        $html .= 'padding:30px 28px 24px !important;border-radius:14px !important;';
        $html .= 'max-height:calc(100vh - 80px) !important;margin:40px auto !important;max-width:calc(100% - 32px) !important;';
        $html .= 'overflow:hidden !important;animation:none !important;transform:none !important;}';


        $html .= '.swal2-container:has(.wpc-stats-swal){left:160px !important;right:0 !important;width:auto !important;}';
        $html .= 'body.folded .swal2-container:has(.wpc-stats-swal),body.auto-fold .swal2-container:has(.wpc-stats-swal){left:36px !important;}';
        $html .= '@media screen and (max-width:782px){.swal2-container:has(.wpc-stats-swal){left:0 !important;}}';
        
        $html .= 'body .wpc-stats-swal .swal2-html-container,body .wpc-stats-swal .swal2-content{';
        $html .= 'max-height:calc(85vh - 120px) !important;overflow-y:auto !important;';


        $html .= 'margin:0 -18px 0 0 !important;padding:0 18px 0 0 !important;text-align:left !important;}';
        
        $html .= '.wpc-stats-swal .swal2-html-container::-webkit-scrollbar,';
        $html .= '.wpc-stats-swal .swal2-content::-webkit-scrollbar{width:6px;}';
        $html .= '.wpc-stats-swal .swal2-html-container::-webkit-scrollbar-track,';
        $html .= '.wpc-stats-swal .swal2-content::-webkit-scrollbar-track{background:transparent;}';
        $html .= '.wpc-stats-swal .swal2-html-container::-webkit-scrollbar-thumb,';
        $html .= '.wpc-stats-swal .swal2-content::-webkit-scrollbar-thumb{background:rgba(0,0,0,0.12);border-radius:3px;}';
        $html .= '.wpc-stats-swal .swal2-html-container::-webkit-scrollbar-thumb:hover,';
        $html .= '.wpc-stats-swal .swal2-content::-webkit-scrollbar-thumb:hover{background:rgba(0,0,0,0.22);}';
        $html .= '.wpc-stats-swal .swal2-html-container,.wpc-stats-swal .swal2-content{';
        $html .= 'scrollbar-width:thin;scrollbar-color:rgba(0,0,0,0.12) transparent;}';
        
        $html .= '.wpc-stats-swal .swal2-close{top:12px !important;right:16px !important;font-size:24px !important;}';
        
        $html .= '.wpc-stats-modal{padding:0;}';
        
        $html .= '.wpc-stats-modal-header{padding-bottom:14px;margin-bottom:14px;border-bottom:1px solid #eef1f5;}';


        $html .= '.wpc-stats-swal .wpc-stats-grid{border-collapse:separate !important;border-spacing:0 !important;}';


        $html .= 'body .wpc-stats-swal .wpc-stats-grid thead th,body .wpc-stats-swal .wpc-stats-grid thead tr th{';
        $html .= 'position:sticky !important;top:0 !important;background:#fff !important;z-index:4 !important;';
        $html .= 'box-shadow:0 1px 0 #eef1f5 !important;}';

        $html .= '.wpc-th-tplus,.wpc-td-tplus{display:none !important;}';
        $html .= '</style>';
        $html .= '<div class="wpc-stats-modal">';
        $html .= '<div class="wpc-stats-modal-header"><div>';
        $html .= '<h2 class="wpc-stats-modal-title">' . esc_html__('Optimization Results', 'wp-compress-image-optimizer') . '</h2>';
        $html .= '<p class="wpc-stats-modal-sub">' . esc_html($title) . ' &middot; #' . (int) $imageID . ' &middot; ' . esc_html(count($variants)) . ' ' . esc_html__('variants', 'wp-compress-image-optimizer') . '</p>';
        $html .= '</div></div>';
        $html .= '<div class="wpc-stats-table-wrap"><table class="wpc-stats-grid" id="wpc-stats-table">';
        $html .= '<thead><tr>';
        $html .= '<th class="wpc-th-variant">' . esc_html__('Variant', 'wp-compress-image-optimizer') . '</th>';
        
        
        $html .= '<th class="wpc-th-dimensions">' . esc_html__('Dimensions', 'wp-compress-image-optimizer') . '</th>';
        
        

        
        
        $html .= '<th class="wpc-th-tplus" style="display:none">T+</th>';
        $html .= '<th class="wpc-th-orig">' . esc_html__('Original', 'wp-compress-image-optimizer') . '</th>';
        $html .= '<th class="wpc-th-opt">' . esc_html__('Optimized', 'wp-compress-image-optimizer') . '</th>';
        $html .= '<th class="wpc-th-savings wpc-th-active-sort">' . esc_html__('Savings', 'wp-compress-image-optimizer') . ' <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg></th>';
        $html .= '</tr></thead><tbody>';

        
        $fmt_tplus = function ($ms) {
            if (!$ms || $ms <= 0) return "\u{2014}";
            return number_format($ms / 1000, 2) . 's';
        };

        
        foreach ($optimized_rows as $r) {
            $html .= '<tr class="wpc-row-enter">';
            $html .= '<td class="wpc-td-variant"><div class="wpc-cell-variant"><span class="wpc-format-badge ' . esc_attr($r['fmt_class']) . '">' . esc_html($r['fmt_label']) . '</span><span class="wpc-variant-name">' . esc_html($r['display_label']) . '</span></div></td>';
            $html .= '<td class="wpc-td-dimensions wpc-size-muted">' . esc_html($r['dimensions']) . '</td>';
            $html .= '<td class="wpc-td-tplus wpc-size-muted" style="display:none">' . esc_html($fmt_tplus($r['t_ms'])) . '</td>';
            $html .= '<td class="wpc-size-muted">' . ($r['orig'] > 0 ? esc_html(wps_ic_format_bytes($r['orig'])) : '&mdash;') . '</td>';
            $html .= '<td class="wpc-size-opt">' . esc_html(wps_ic_format_bytes($r['opt'])) . '</td>';

            if ($r['orig'] > 0) {
                $html .= '<td class="wpc-td-savings"><div class="wpc-cell-savings"><span class="wpc-savings-pct">' . esc_html(number_format($r['pct'], 1)) . '%</span><div class="wpc-bar-track"><div class="wpc-bar-fill" data-target="' . $r['pct'] . '"></div></div></div></td>';
            } else {
                $html .= '<td class="wpc-td-savings"><div class="wpc-cell-savings"><span class="wpc-savings-pct wpc-size-muted">&mdash;</span></div></td>';
            }
            $html .= '</tr>';
        }

        
        if (!empty($skipped_rows)) {
            $html .= '<tr class="wpc-skipped-toggle-row"><td colspan="6">';
            $html .= '<button class="wpc-skipped-toggle-btn" onclick="(function(b){var r=document.querySelectorAll(\'.wpc-skipped-row\'),s=b.querySelector(\'span\'),v=b.classList.toggle(\'is-active\');r.forEach(function(el,i){if(v){setTimeout(function(){el.classList.add(\'is-visible\')},i*30)}else{el.classList.remove(\'is-visible\')}});s.textContent=v?\'Hide skipped variants\':\'Show ' . count($skipped_rows) . ' skipped variants\'})(this)">';
            $html .= '<span>' . sprintf(esc_html__('Show %d skipped variants', 'wp-compress-image-optimizer'), count($skipped_rows)) . '</span>';
            $html .= '<svg class="wpc-skipped-toggle-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>';
            $html .= '</button></td></tr>';

            
            foreach ($skipped_rows as $r) {
                $html .= '<tr class="wpc-skipped-row">';
                $html .= '<td class="wpc-td-variant"><div class="wpc-cell-variant"><span class="wpc-format-badge ' . esc_attr($r['fmt_class']) . '">' . esc_html($r['fmt_label']) . '</span><span class="wpc-variant-name">' . esc_html($r['display_label']) . '</span></div></td>';
                $html .= '<td class="wpc-td-dimensions wpc-size-muted">' . esc_html($r['dimensions']) . '</td>';
                $html .= '<td class="wpc-td-tplus wpc-size-muted" style="display:none">' . esc_html($fmt_tplus($r['t_ms'])) . '</td>';
                $html .= '<td class="wpc-size-muted">' . esc_html(wps_ic_format_bytes($r['orig'])) . '</td>';
                $html .= '<td class="wpc-size-muted">' . esc_html(wps_ic_format_bytes($r['orig'])) . '</td>';
                $html .= '<td class="wpc-td-savings"><div class="wpc-cell-savings"><span class="wpc-skipped-badge">' . esc_html__('Skipped — optimal', 'wp-compress-image-optimizer') . '</span></div></td>';
                $html .= '</tr>';
            }
        }

        $html .= '</tbody></table></div></div>';


        if (isset($variants_hash, $cache_key) && isset($_render_start)) {
            $_render_ms = (int) round((microtime(true) - $_render_start) * 1000);
            set_transient($cache_key, $html, 300);


            error_log('[WPC StatsModal] imageID=' . $imageID . ' cold_render_ms=' . $_render_ms . ' variants=' . count($variants) . ' html_kb=' . round(strlen($html) / 1024));
        }

        wp_send_json_success(['html' => function_exists('wpc_ml_purge_into_modal') ? wpc_ml_purge_into_modal($html, $imageID) : $html]);
    }

    


    public function wps_ic_count_uncompressed_images()
    {
        self::wpc_require_ajax_nonce();
        if (!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings') && !current_user_can('manage_options')) {
            wp_send_json_error('Forbidden.');
        }

        
        $args = ['post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids',
            'posts_per_page' => (int) apply_filters('wpc_uncompressed_count_cap', 2000),
            'no_found_rows' => true, 'update_post_meta_cache' => false, 'update_post_term_cache' => false,
            'meta_query' => ['relation' => 'AND', ['key' => 'wps_ic_data', 'compare' => 'NOT EXISTS'], ['key' => 'wps_ic_exclude', 'compare' => 'NOT EXISTS']]];

        $uncompressed_attachments = new WP_Query($args);
        $total_file_size = 0;
        foreach ((array) $uncompressed_attachments->posts as $postID) {
            $attachment_meta = wp_get_attachment_metadata($postID);
            if (is_array($attachment_meta) && !empty($attachment_meta['filesize'])) {
                $total_file_size += (int) $attachment_meta['filesize'];
            } else {
                $file_size = @filesize((string) get_attached_file($postID));
                $total_file_size += (int) $file_size;
            }
        }

        wp_send_json_success(['uncompressed' => $total_file_size, 'unit' => 'Bytes']);
    }

    public function wps_ic_save_mode()
    {
        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) || !wp_verify_nonce($_POST['nonce'], 'wpc_save_mode')) {
            wp_send_json_error('Forbidden.');
        }
        if (!$this->isAgencyPortal() && !empty($_POST['save_check'])) {
            wpc_settings_save_rearm(true);
            wpc_settings_save_reply();
        }
        $preset = sanitize_text_field($_POST['mode']);
        $cdn = sanitize_text_field($_POST['cdn']);
        $options = new wps_ic_options();
        $settings = $options->get_preset($preset);


        if ($cdn == 'true') {
            $settings['live-cdn'] = '1';
            $settings['serve'] = ['jpg' => '1', 'png' => '1', 'gif' => '1', 'svg' => '1', 'fonts' => '1'];
            $settings['css'] = 1;
            $settings['js'] = 1;
            $settings['fonts'] = 1;
            $settings['generate_adaptive'] = 1;
            $settings['generate_webp'] = 1;


            $settings['picture_webp'] = 1;
            $settings['picture_avif'] = 1;
            $settings['wpc_nextgen'] = 'auto';
            $settings['retina'] = 1;
        } else {
            $settings['live-cdn'] = '0';
            $settings['serve'] = ['jpg' => '0', 'png' => '0', 'gif' => '0', 'svg' => '0', 'fonts' => '0'];
            $settings['css'] = 0;
            $settings['js'] = 0;
            $settings['fonts'] = 0;
            $settings['generate_adaptive'] = 0;
            $settings['generate_webp'] = 0;
            $settings['retina'] = 0;
        }

        if ($this->isAgencyPortal()) {
            global $api;
            $apikey = sanitize_text_field($_POST['apikey'] ?? '');
            if (empty($apikey) || empty($api) || empty($api::$comms) || !is_callable([$api::$comms, 'save_mode'])) {
                wp_send_json_error();
            }
            wpc_settings_save_relay_reply($api::$comms->save_mode($apikey, $preset, $cdn));
        }

        if (!wpc_settings_save_begin()) {
            wp_send_json_error();
        }
        $before = (array) get_option(WPS_IC_SETTINGS);
        $wpc_excludes = get_option('wpc-inline');
        $wpc_excludes['inline_js'] = explode(',', "jquery.min,adaptive,jquery-migrate,wp-includes");
        update_option('wpc-inline', $wpc_excludes);

        $wpc_excludes = get_option('wpc-excludes');
        $wpc_excludes['delay_js'] = [];
        update_option('wpc-excludes', $wpc_excludes);

        if (function_exists('wpc_drop_preset_advanced_cache_if_foreign')) {
            $settings = wpc_drop_preset_advanced_cache_if_foreign($settings);
        }

        update_option(WPS_IC_SETTINGS, $settings);
        update_option(WPS_IC_PRESET, $preset);

        
        delete_option('wps_ic_gen_hp_url');

        if (!class_exists('wps_ic_htaccess')) {
            include_once WPS_IC_DIR . 'classes/htaccess.class.php';
        }

        $htaccess = new wps_ic_htaccess();

        if ($preset == 'safe') {
            $htaccess->removeHtaccessRules();
            $htaccess->removeAdvancedCache();
            $htaccess->setWPCache(false);
        } elseif (!empty($settings['cache']['advanced'])) {
            
            
            $htaccess->setWPCache(true);
            $htaccess->setAdvancedCache();
        }

        wpc_settings_save_effects($before, [], true);

        if (!empty($_POST['activation']) && $_POST['activation']) {
            wpc_settings_save_queue('preset-activation');
        }

        wpc_settings_save_end();
        wpc_settings_save_reply(['saved' => $preset]);
    }

    public function wps_ic_get_per_page_settings_html()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $id = sanitize_text_field($_POST['id']);

        $wpc_excludes = get_option('wpc-excludes', []);
        $settings = isset($wpc_excludes['per_page_settings'][$id]) ? $wpc_excludes['per_page_settings'][$id] : [];

        if (isset($settings['skip_lazy'])) {
            $skip_lazy = $settings['skip_lazy'];
        } else {
            $skip_lazy = '';
        }

        if (isset($settings['purge_on_new_post'])) {
            $purge_on_new_post = 'checked';
        } else {
            $purge_on_new_post = '';
        }

        
        $html = '<div class="cdn-popup-loading" style="display: none;">';
        $html .= '<div class="wpc-popup-saving-logo-container">';
        $html .= '<div class="wpc-popup-saving-preparing-logo">';
        $html .= '<img src="' . WPS_IC_URI . 'assets/images/logo/blue-icon.svg" class="wpc-ic-popup-logo-saving"/>';
        $html .= '<span class="wpc-ic-popup-logo-saving-loader" aria-hidden="true"></span>'; 
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '<div class="cdn-popup-content">';
        $html .= '<div class="cdn-popup-top">';
        $html .= '<div class="inline-heading">';
        $html .= '<div class="inline-heading-icon">';
        $html .= '<img src="' . WPS_IC_URI . 'assets/images/icon-exclude-from-cdn.svg"/>';
        $html .= '</div>';
        $html .= '<div class="inline-heading-text">';
        $html .= '<h3>Per Page Settings</h3>';
        $html .= '<p>These settings will apply only to the current page.</p>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '<form method="post" class="wpc-save-popup-data" action="#">';
        $html .= '<div class="cdn-popup-content-full">';
        $html .= '<div class="cdn-popup-content-inner">';
        $html .= '<div class="wps-default-excludes-container">';

        $html .= '<div style="display:flex;align-items:baseline;">';
        $html .= '<strong>Skip Lazy Loading: &nbsp</strong>';
        $html .= '<p>Skip &nbsp</p> <input type="number" class="per_page_lazy_skip" min="0" max="99" value="' . esc_attr($skip_lazy) . '"/> <p>&nbsp Images</p>';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '<div class="wps-default-excludes-container">';
        $html .= '<div class="wps-default-excludes-enabled-checkbox-container" style="padding-left: 0">';
        $html .= '<input type="checkbox" class="wps-default-excludes-enabled-checkbox wps-purge-on-new-post" ' . $purge_on_new_post . '>';
        $html .= '<p>Purge cache on new post</p>';
        $html .= '</div>';


        $html .= '</div>';
        $html .= '<div class="wps-empty-row">&nbsp;</div>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '<a href="#" class="btn btn-primary btn-active btn-save btn-exclude-pages-save">' . esc_html__('Save', WPS_IC_TEXTDOMAIN) . '</a>';
        $html .= '</form>';
        $html .= '</div>';


        
        wp_send_json_success(['html' => $html]);
    }

    public function wps_ic_save_per_page_settings()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        if (empty($_POST['id'])) {
            wp_send_json_error('Forbidden.');
        }

        $id = sanitize_text_field($_POST['id']);
        $skip_lazy = false;
        $purge_on_new_post = false;

        if (isset($_POST['skip_lazy'])) {
            $skip_lazy = sanitize_text_field($_POST['skip_lazy']);
        }

        if (isset($_POST['purge_on_new_post'])) {
            $purge_on_new_post = sanitize_text_field($_POST['purge_on_new_post']);
        }

        $wpc_excludes = get_option('wpc-excludes', []);

        if (!isset($wpc_excludes['per_page_settings'])) {
            $wpc_excludes['per_page_settings'] = [];
        }

        if (empty($wpc_excludes['per_page_settings'][$id])) {
            $wpc_excludes['per_page_settings'][$id] = [];
        }

        
        
        
        
        
        
        if ($purge_on_new_post === 'true') {
            $wpc_excludes['per_page_settings'][$id]['purge_on_new_post'] = 'true';
        } else {
            unset($wpc_excludes['per_page_settings'][$id]['purge_on_new_post']);
        }

        if ($skip_lazy !== false) {
            $wpc_excludes['per_page_settings'][$id]['skip_lazy'] = $skip_lazy;
        } else {
            unset($wpc_excludes['per_page_settings'][$id]['skip_lazy']);
        }

        
        update_option('wpc-excludes', $wpc_excludes);

        if ($id == 'home') {
            $url = home_url();
        } else {
            $url = get_permalink($id);
        }
        $keys = new wps_ic_url_key();
        $url_key = $keys->setup($url);

        $cache = new wps_ic_cache_integrations();
        $cache::purgeAll($url_key);


        wp_send_json_success($url_key);

    }

    public function wps_ic_get_page_excludes_popup_html()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $id = sanitize_text_field($_POST['id']);
        $setting = sanitize_text_field($_POST['setting']);

        
        $wpc_excludes = get_option('wpc-excludes', []);
        $excludes = isset($wpc_excludes['page_excludes_files'][$id]) ? $wpc_excludes['page_excludes_files'][$id] : [];

        if (!empty($excludes[$setting])) {
            $current_excludes = implode("\n", $excludes[$setting]);
        } else {
            $current_excludes = '';
        }

        $setting_name = ['cdn' => esc_html__('CDN', WPS_IC_TEXTDOMAIN), 'adaptive' => esc_html__('Adaptive Images', WPS_IC_TEXTDOMAIN), 'advanced_cache' => esc_html__('Advanced Cache', WPS_IC_TEXTDOMAIN), 'critical_css' => esc_html__('Critical CSS', WPS_IC_TEXTDOMAIN), 'delay_js' => esc_html__('JavaScript', WPS_IC_TEXTDOMAIN), 'delay_js_v2' => esc_html__('JavaScript', WPS_IC_TEXTDOMAIN)];

        
        $html = '<div class="cdn-popup-loading" style="display: none;">';
        $html .= '<div class="wpc-popup-saving-logo-container">';
        $html .= '<div class="wpc-popup-saving-preparing-logo">';
        $html .= '<img src="' . WPS_IC_URI . 'assets/images/logo/blue-icon.svg" class="wpc-ic-popup-logo-saving"/>';
        $html .= '<span class="wpc-ic-popup-logo-saving-loader" aria-hidden="true"></span>'; 
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '<div class="cdn-popup-content">';
        $html .= '<div class="cdn-popup-top">';
        $html .= '<div class="inline-heading">';
        $html .= '<div class="inline-heading-icon">';
        $html .= '<img src="' . WPS_IC_URI . 'assets/images/icon-exclude-from-cdn.svg"/>';
        $html .= '</div>';
        $html .= '<div class="inline-heading-text">';
        $html .= '<h3>' . sprintf(esc_html__('Exclude from %s', WPS_IC_TEXTDOMAIN), $setting_name[$setting]) . '</h3>';
        $html .= '<p>' . esc_html__('List files or paths to exclude. Partial names work too — we match automatically.', WPS_IC_TEXTDOMAIN) . '</p>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '<form method="post" class="wpc-save-popup-data" action="#">';
        $html .= '<div class="cdn-popup-content-full">';
        $html .= '<div class="cdn-popup-content-inner">';
        $html .= '<textarea name="exclude-pages" data-setting-name="' . $setting . '" data-page-id="' . $id . '" class="exclude-list-textarea-value" placeholder="' . esc_attr__('e.g. plugin-name/js/script.js, scripts.js, anyimage.jpg', WPS_IC_TEXTDOMAIN) . '">';
        $html .= esc_textarea($current_excludes);
        $html .= '</textarea>';
        $html .= '<div class="wps-empty-row">&nbsp;</div>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '<a href="#" class="btn btn-primary btn-active btn-save btn-exclude-pages-save">' . esc_html__('Save', WPS_IC_TEXTDOMAIN) . '</a>';
        $html .= '<div class="wps-example-section">';
        $html .= '<button type="button" class="wps-example-toggle-btn">' . esc_html__('See Examples', WPS_IC_TEXTDOMAIN) . ' <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg></button>';
        $html .= '<div class="wps-example-list" style="display:none;">';
        $html .= '<div><div>';
        $html .= '<p>' . esc_html__('.svg would exclude all assets with that extension', WPS_IC_TEXTDOMAIN) . '</p>';
        $html .= '<p>' . esc_html__('imagename would exclude any file with that name', WPS_IC_TEXTDOMAIN) . '</p>';
        $html .= '<p>' . esc_html__('/myplugin/image.jpg would exclude that specific file', WPS_IC_TEXTDOMAIN) . '</p>';
        $html .= '<p>' . esc_html__('/wp-content/myplugin/ would exclude everything using that path', WPS_IC_TEXTDOMAIN) . '</p>';
        $html .= '</div></div>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</form>';
        $html .= '</div>';


        
        wp_send_json_success(['html' => $html]);
    }

    public function wps_ic_save_page_excludes_popup()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        if (empty($_POST['id']) || empty($_POST['setting'])) {
            wp_send_json_error('Forbidden.');
        }

        $id = sanitize_text_field($_POST['id']);
        $setting = sanitize_text_field($_POST['setting']);
        $excludes = $_POST['excludes'];
        $excludes = self::wpc_split_exclude_patterns($excludes);

        
        $wpc_excludes = get_option('wpc-excludes', []);

        
        if (!isset($wpc_excludes['page_excludes_files'])) {
            $wpc_excludes['page_excludes_files'] = [];
        }

        if (empty($wpc_excludes['page_excludes_files'][$id])) {
            $wpc_excludes['page_excludes_files'][$id] = [];
        }

        $wpc_excludes['page_excludes_files'][$id][$setting] = $excludes;

        
        update_option('wpc-excludes', $wpc_excludes);

        if ($id == 'home') {
            $url = home_url();
        } else {
            $url = get_permalink($id);
        }
        $keys = new wps_ic_url_key();
        $url_key = $keys->setup($url);

        $cache = new wps_ic_cache_integrations();
        $cache::purgeAll($url_key);

        if ($setting == 'combine_js' || $setting == 'delay_js') {
            $cache::purgeCombinedFiles($url_key);
        }

        if ($setting == 'critical_css') {
            $cache::invalidateCritical($url_key, 'page-settings', 'wipe');
        }

        wp_send_json_success();
    }

    public function wps_ic_get_optimization_status_pages()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        if (isset($_POST['post_type']) && is_array($_POST['post_type'])) {
            $post_type = array_map('sanitize_text_field', $_POST['post_type']);
        } else {
            $post_type = ['page', 'post', 'product'];
        }

        $search = '';
        if (!empty($_POST['search'])) {
            $search = sanitize_text_field($_POST['search']);
        }

        $page = isset($_POST['page']) ? $_POST['page'] : 1;
        $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
        $limit = 10;

        $process_all = false;
        if (isset($_POST['post_status']) && is_array($_POST['post_status'])) {
            $post_status = array_map('sanitize_text_field', $_POST['post_status']);
            
            $process_all = true;
        } else {
            $post_status = ['optimized', 'skipped', 'unoptimized'];
        }

        $cf = get_option(WPS_IC_CF);
        $cfLive = false;
        if ($cf && isset($cf['settings'])) {
            $cfLive = ($cf['settings']['assets'] == '1' && $cf['settings']['cdn'] == '0');
        }
        $allowLive = get_option('wps_ic_allow_live') && !$cfLive;
        if ($allowLive) {
            $allowLive = '1';
        }

        $warmup_class = new wps_ic_preload_warmup();
        if ($process_all) {
            $pages = $warmup_class->getPagesForFiltering($post_type, $post_status, $page, $offset, $search);
            $response = ['pages' => $pages['pages'], 'total_pages' => ceil($pages['total'] / 10), 'global_settings' => self::$settings, 'allow_live' => $allowLive];
        } else {
            $pages = $warmup_class->getOptimizationsStatus($post_type, $page, $offset, $limit, $search);

            wp_reset_postdata();
            $args = ['post_type' => $post_type, 'limit' => $limit, 'fields' => 'ids', 'post_status' => 'publish', 's' => $search];

            $query = new WP_Query($args);

            $response = ['pages' => $pages, 'total_pages' => $query->max_num_pages, 'global_settings' => self::$settings, 'allow_live' => $allowLive];
        }


        $locked = [];
        $locked['cdn'] = false;
        $locked['advanced_cache'] = false;
        $locked['adaptive'] = false;
        $locked['critical_css'] = false;
        $locked['delay_js'] = false;

        $response['locked'] = $locked;

        wp_send_json_success($response);
    }

    public function wps_ic_save_optimization_status()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $id = sanitize_text_field($_POST['id']);
        $setting_name = sanitize_text_field($_POST['setting_name']);
        $setting_action = sanitize_text_field($_POST['setting_action']);
        $changed = false;

        if ($setting_action == 'purge') {
            $keys = new wps_ic_url_key();
            if ($id == 'home') {
                $url_key = $keys->setup(home_url());
            } else {
                $url_key = $keys->setup(get_permalink($id));
            }

            $cache = new wps_ic_cache_integrations();

            if ($setting_name == 'combine_js' || $setting_name == 'delay_js') {
                $cache::purgeCombinedFiles($url_key);
            }
            if ($setting_name == 'critical_css') {
                
                
                
                
                
                
                $cache::invalidateCritical($url_key, 'page-critical-toggle', 'wipe');
                if (apply_filters('wpc_crit_purge_regenerates', true)) {
                    $GLOBALS['wpc_critical_generate_forced'] = 1;
                    if (!class_exists('wps_criticalCss')) {
                        @(include_once WPS_IC_DIR . 'addons/criticalCss/criticalCss-v2.php');
                    }
                    if (class_exists('wps_criticalCss')) {
                        try {
                            $critical_css = new wps_criticalCss();
                            $critical_css->generateCriticalCSS($id);
                        } catch (\Throwable $e) {
                        }
                    }
                    unset($GLOBALS['wpc_critical_generate_forced']);
                    
                    
                    if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'cfPurgeAllHtml')) {
                        try { wps_ic_cache::cfPurgeAllHtml(true, true); } catch (\Throwable $e) {}
                    }
                }
            }

            $cache::purgeAll($url_key);
        } else if ($setting_action == 'generate' && $setting_name == 'critical_css') {
            
            $GLOBALS['wpc_critical_generate_forced'] = 1;
            $critical = new wps_criticalCss();
            $critical->generateCriticalCSS($id);
            unset($GLOBALS['wpc_critical_generate_forced']);
            if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'cfPurgeAllHtml')) {
                try { wps_ic_cache::cfPurgeAllHtml(true, true); } catch (\Throwable $e) {}
            }
        } else {

            $wpc_excludes = get_option('wpc-excludes', []);

            
            if (!isset($wpc_excludes['page_excludes'])) {
                $wpc_excludes['page_excludes'] = [];
            }


            
            if (!isset($wpc_excludes['page_excludes'][$id])) {
                $wpc_excludes['page_excludes'][$id] = [];
            }

            $current_value = isset($wpc_excludes['page_excludes'][$id][$setting_name]) ? $wpc_excludes['page_excludes'][$id][$setting_name] : null;
            if ($setting_action == 'force_on') {
                if ($current_value !== '1') {
                    $wpc_excludes['page_excludes'][$id][$setting_name] = '1';
                    $changed = true;
                }
            } elseif ($setting_action == 'force_off') {
                if ($current_value !== '0') {
                    $wpc_excludes['page_excludes'][$id][$setting_name] = '0';
                    $changed = true;
                }
            } elseif ($setting_action === 'global') {
                if ($current_value !== null) {
                    unset($wpc_excludes['page_excludes'][$id][$setting_name]);
                    $changed = true;
                }
            }


            if ($changed) {

                $keys = new wps_ic_url_key();
                if ($id == 'home') {
                    $url_key = $keys->setup(home_url());
                } else {
                    $url_key = $keys->setup(get_permalink($id));
                }

                $cache = new wps_ic_cache_integrations();

                if ($setting_name == 'combine_js' || $setting_name == 'delay_js') {
                    $cache::purgeCombinedFiles($url_key);
                }
                if ($setting_name == 'critical_css') {
                    $cache::invalidateCritical($url_key, 'page-settings-save', 'wipe');
                }

                $cache::purgeAll($url_key);

                
                update_option('wpc-excludes', $wpc_excludes);
                wps_ic_cache_integrations::syncExcludedPageKeys();

                if ($setting_name == 'advanced_cache' && $setting_action == 'force_off') {
                    $cache::retireExcludedPage($url_key, $id == 'home' ? home_url() : (string) get_permalink($id), 'excluded-page-toggle', false, wps_ic_cache_integrations::postIsPublished($id));
                }
            }
        }

        wp_send_json_success();
    }


    public function wpsRunQuickTest()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        if (empty(self::$options['api_key'])) {
            wp_send_json_error('not-connected');
        }

        if (get_transient('wpc_test_running')) {
            wp_send_json_error('already-running');
        }

        $id = sanitize_text_field($_POST['id']);
        $dash = true;

        set_transient('wpc_test_running', 'running', 5 * 60);

        $warmup_class = new wps_ic_preload_warmup();
        $warmup_class->optimizeSingle('home', true, $dash);
        wp_send_json_error('error');
    }


    public function wps_ic_run_single_optimization()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        if (empty(self::$options['api_key'])) {
            wp_send_json_error('not-connected');
        }

        $id = sanitize_text_field($_POST['id']);
        if (!empty($_POST['dash'])) {
            $dash = sanitize_text_field($_POST['dash']);
        } else {
            $dash = false;
        }


        $warmup_class = new wps_ic_preload_warmup();
        $warmup_class->optimizeSingle($id, true, $dash);
        wp_send_json_error('error');
    }


    public function wps_ic_resetTest()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $url = home_url();
        $url_key_class = new wps_ic_url_key();
        $url_key = $url_key_class->setup($url);

        
        
        $cache = new wps_ic_cache_integrations();
        $cache::purgeCacheFiles($url_key);

        $tests = get_option(WPS_IC_TESTS);
        unset($tests['home']);
        update_option(WPS_IC_TESTS, $tests);

        
        $history = get_option(WPS_IC_LITE_GPS_HISTORY);
        if (empty($history)) {
            $history = [];
        }
        $history[time()] = get_option(WPS_IC_LITE_GPS);
        update_option(WPS_IC_LITE_GPS_HISTORY, $history);

        
        delete_transient('wpc_test_running');
        delete_transient('wpc_initial_test');
        delete_option(WPS_IC_LITE_GPS);
        delete_option(WPC_WARMUP_LOG_SETTING);

        set_transient('wpc_initial_test', 'running', 5 * 60);

        
        
        
        delete_transient('wpc_psi_uuid');
        delete_transient('wpc_psi_dispatched_at');
        $psiUuid = wpc_psi_dispatch(true);
        set_transient(WPS_IC_JOB_TRANSIENT, $psiUuid !== '' ? $psiUuid : 'failed', 60 * 10);
        if ($psiUuid !== '') {
            wp_send_json_success('started');
        }

        wp_send_json_error();
    }


    public function wps_ic_optimize_start()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error(['msg' => 'Forbidden.']);
        }
        $desktop = (!empty($_POST['desktop']) && $_POST['desktop'] == '1') ? 1 : 0;


        if (function_exists('wpc_agency_forward_json')) {
            wpc_agency_forward_json('optimizeStart', ['desktop' => (string) $desktop]);
        }

        $res = self::optimizeStartRun($desktop);
        if (!empty($res['ok'])) {
            wp_send_json_success($res['data']);
        }
        wp_send_json_error($res['data']);
    }


    public static function optimizeStartRun($desktop)
    {
        $opts   = get_option(WPS_IC_OPTIONS);
        $apikey = (is_array($opts) && !empty($opts['api_key'])) ? $opts['api_key'] : '';
        if ($apikey === '') {
            return ['ok' => false, 'data' => ['msg' => "Connect the site first \u{2014} no API key found."]];
        }
        $desktop  = ((string) $desktop === '1') ? 1 : 0;
        $endpoint = defined('WPS_IC_OPTIMIZE_API_URL') ? WPS_IC_OPTIMIZE_API_URL : 'https://pagespeed.zapwp.net/optimize';
        $requests = new wps_ic_requests();
        $args = [
            'url'     => home_url('/'),
            'apikey'  => $apikey,
            'version' => str_replace('.', '', (string) wps_ic::$version),
            'desktop' => $desktop,
            'uuid'    => 'wpc-' . time() . '-' . mt_rand(1000, 9999),
        ];
        $response = $requests->POST($endpoint, $args, ['timeout' => 20, 'blocking' => true, 'headers' => ['Content-Type' => 'application/json']]);
        if (is_wp_error($response)) {
            return ['ok' => false, 'data' => ['msg' => "Couldn't reach the optimizer service \u{2014} " . $response->get_error_message()]];
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($code === 200 && is_array($data) && !empty($data['run_id']) && (($data['status'] ?? '') === 'accepted')) {
            return ['ok' => true, 'data' => ['run_id' => (string) $data['run_id'], 'mode' => (string) ($data['mode'] ?? 'advisory_dry_run')]];
        }
        
        
        $raw = '';
        if (is_array($data)) {
            if (!empty($data['status']) && stripos((string) $data['status'], 'accepted') === false) {
                $raw = preg_replace('/^failed\s*-\s*/i', '', (string) $data['status']);
            } elseif (!empty($data['error'])) {
                $raw = (string) $data['error'];
            }
        }
        if ($raw === '') {
            $raw = 'http_' . $code;
        }
        return ['ok' => false, 'data' => ['msg' => self::wpc_optimize_error_text($raw), 'raw' => $raw]];
    }


    public function wps_ic_optimize_status()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'] ?? '', 'wps_ic_nonce_action')) {
            wp_send_json_error(['msg' => 'Forbidden.']);
        }
        $run_id = isset($_POST['run_id']) ? sanitize_text_field($_POST['run_id']) : '';

        if (function_exists('wpc_agency_forward_json')) {
            wpc_agency_forward_json('optimizeStatus', ['run_id' => $run_id]);
        }

        $res = self::optimizeStatusRun($run_id);
        if (!empty($res['ok'])) {
            wp_send_json_success($res['data']);
        }
        wp_send_json_error($res['data']);
    }


    public static function optimizeStatusRun($run_id)
    {
        $run_id = (string) $run_id;

        if ($run_id === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{2,120}$/', $run_id)) {
            return ['ok' => false, 'data' => ['msg' => 'Invalid run id.']];
        }
        $base     = defined('WPS_IC_OPTIMIZE_STATUS_API_URL') ? WPS_IC_OPTIMIZE_STATUS_API_URL : 'https://pagespeed.zapwp.net/optimize-status';
        $endpoint = add_query_arg(['run_id' => $run_id], $base);


        $response = wpc_tls_request('wp_remote_get', $endpoint, ['timeout' => 5, 'sslverify' => true, 'user-agent' => defined('WPS_IC_API_USERAGENT') ? WPS_IC_API_USERAGENT : 'WPCompress']);
        if (is_wp_error($response)) {
            return ['ok' => false, 'data' => ['msg' => "Couldn't reach the optimizer \u{2014} " . $response->get_error_message(), 'transient' => true]];
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode((string) wp_remote_retrieve_body($response), true);


        if ($code === 404 || (is_array($data) && (($data['status'] ?? '') === 'not_found'))) {
            return ['ok' => true, 'data' => ['state' => 'pending']];
        }
        if ($code !== 200 || !is_array($data)) {
            return ['ok' => false, 'data' => ['msg' => 'Optimizer returned an unexpected response (HTTP ' . $code . ').', 'transient' => true]];
        }
        return ['ok' => true, 'data' => $data]; 
    }


    private static function wpc_optimize_error_text($raw)
    {
        $raw = strtolower(trim((string) $raw));
        $map = [
            'bad version provided' => 'The optimizer needs a newer plugin version — update WP Compress and retry.',
            'no api key provided'  => 'Connect the site first — no API key found.',
            'no url provided'      => 'Could not determine the site URL to scan.',
            'invalid url'          => 'The site URL looks invalid to the optimizer.',
            'blocked'              => 'This site is blocked from the optimizer — contact support.',
            'rate_limited'         => 'Daily advisory-scan limit reached — try again tomorrow.',
        ];
        foreach ($map as $needle => $text) {
            if (strpos($raw, $needle) !== false) {
                return $text;
            }
        }
        return 'The optimizer could not start this scan (' . esc_html($raw) . ').';
    }


    public function wps_ic_save_cache_cookies_settings()
    {

        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        if ($this->isAgencyPortal()) {
            global $api;
            $apikey          = sanitize_text_field($_POST['apikey'] ?? '');
            $cache_cookies   = array_values(array_filter(explode("\n", rtrim(sanitize_textarea_field($_POST['cache_cookies'] ?? ''), "\n"))));
            $exclude_cookies = array_values(array_filter(explode("\n", rtrim(sanitize_textarea_field($_POST['exclude_cookies'] ?? ''), "\n"))));
            $form            = ['cookies' => $cache_cookies, 'exclude_cookies' => $exclude_cookies];
            if (!empty($apikey) && !empty($api) && !empty($api::$comms)) {
                $api::$comms->saveRemoteCacheCookies($apikey, $form);
            }
            wp_send_json_success();
        }

        $cookies_setting = get_option('wps_ic_cache_cookies', []);

        $cache_cookies = sanitize_textarea_field($_POST['cache_cookies']);
        $cache_cookies = rtrim($cache_cookies, "\n");
        $cache_cookies = explode("\n", $cache_cookies);
        $cookies_setting['cookies'] = $cache_cookies;

        $exclude_cookies = sanitize_textarea_field($_POST['exclude_cookies']);
        $exclude_cookies = rtrim($exclude_cookies, "\n");
        $exclude_cookies = explode("\n", $exclude_cookies);
        $cookies_setting['exclude_cookies'] = $exclude_cookies;

        $updated = update_option('wps_ic_cache_cookies', $cookies_setting);

        if ($updated) {
            $cache = new wps_ic_cache_integrations();


            $cache::purgeAll(false, true, false, false, true);

            $settings = get_option(WPS_IC_SETTINGS);
            if (!empty($settings['cache']['advanced']) && $settings['cache']['advanced'] == '1') {
                if (!class_exists('wps_ic_htaccess')) {
                    include_once WPS_IC_DIR . 'classes/htaccess.class.php';
                }

                $htaccess = new wps_ic_htaccess();
                $htaccess->setAdvancedCache();
            }
        }

        wp_send_json_success();
    }

    public function wps_ic_get_cache_cookies()
    {
        self::wpc_require_bulk_capability();
        self::wpc_require_ajax_nonce('wps_ic_nonce');
        if ($this->isAgencyPortal()) {
            global $api;
            $apikey          = sanitize_text_field($_POST['apikey'] ?? '');
            $cookies_setting = (!empty($apikey) && !empty($api) && !empty($api::$comms))
                               ? $api::$comms->getRemoteCacheCookies($apikey)
                               : [];
            $cache_cookies   = !empty($cookies_setting['cookies'])         ? implode("\n", $cookies_setting['cookies'])         : '';
            $exclude_cookies = !empty($cookies_setting['exclude_cookies'])  ? implode("\n", $cookies_setting['exclude_cookies'])  : '';
            wp_send_json_success(['cache_cookies' => $cache_cookies, 'exclude_cookies' => $exclude_cookies]);
        }

        $cookies_setting = get_option('wps_ic_cache_cookies');

        if ($cookies_setting === false) {
            $options = new wps_ic_options();
            $cookies_setting = $options->get_preset('cache_cookies');
            update_option('wps_ic_cache_cookies', $cookies_setting);
        }

        if (!empty($cookies_setting['cookies'])) {
            $cache_cookies = implode("\n", $cookies_setting['cookies']);
        }

        if (!empty($cookies_setting['exclude_cookies'])) {
            $exclude_cookies = implode("\n", $cookies_setting['exclude_cookies']);
        }

        wp_send_json_success(['cache_cookies' => $cache_cookies ?? '', 'exclude_cookies' => $exclude_cookies ?? '']);
    }


    





    public function wps_ic_save_cache_query_params_settings()
    {
        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        if ($this->isAgencyPortal()) {
            global $api;
            $apikey         = sanitize_text_field($_POST['apikey'] ?? '');
            $query_params   = array_values(array_filter(explode("\n", rtrim(sanitize_textarea_field($_POST['cache_query_params'] ?? ''), "\n"))));
            $ignore_params  = array_values(array_filter(explode("\n", rtrim(sanitize_textarea_field($_POST['ignore_query_params'] ?? ''), "\n"))));
            $form           = ['params' => $query_params, 'exclude_params' => $ignore_params];
            if (!empty($apikey) && !empty($api) && !empty($api::$comms)) {
                $api::$comms->saveRemoteCacheQueryParams($apikey, $form);
            }
            wp_send_json_success();
        }

        $query_params_setting = get_option('wps_ic_cache_query_params', []);
        $query_params_setting = is_array($query_params_setting) ? $query_params_setting : [];

        $query_params = sanitize_textarea_field($_POST['cache_query_params'] ?? '');
        $query_params = rtrim($query_params, "\n");
        $query_params_setting['params'] = array_values(array_filter(array_map('trim', explode("\n", $query_params)), 'strlen'));

        $ignore_params = sanitize_textarea_field($_POST['ignore_query_params'] ?? '');
        $ignore_params = rtrim($ignore_params, "\n");
        $query_params_setting['exclude_params'] = array_values(array_filter(array_map('trim', explode("\n", $ignore_params)), 'strlen'));

        $updated = update_option('wps_ic_cache_query_params', $query_params_setting);

        if ($updated) {
            
            
            $cache = new wps_ic_cache_integrations();
            $cache::purgeAll(false, true, false, false, true);

            $settings = get_option(WPS_IC_SETTINGS);
            if (!empty($settings['cache']['advanced']) && $settings['cache']['advanced'] == '1') {
                if (!class_exists('wps_ic_htaccess')) {
                    include_once WPS_IC_DIR . 'classes/htaccess.class.php';
                }

                $htaccess = new wps_ic_htaccess();
                $htaccess->setAdvancedCache();
            }
        }

        wp_send_json_success();
    }

    



    public function wps_ic_get_cache_query_params()
    {
        self::wpc_require_bulk_capability();
        if ($this->isAgencyPortal()) {
            global $api;
            $apikey               = sanitize_text_field($_POST['apikey'] ?? '');
            $query_params_setting = (!empty($apikey) && !empty($api) && !empty($api::$comms))
                                    ? $api::$comms->getRemoteCacheQueryParams($apikey)
                                    : [];
            $query_params  = !empty($query_params_setting['params'])         ? implode("\n", $query_params_setting['params'])         : '';
            $ignore_params = !empty($query_params_setting['exclude_params']) ? implode("\n", $query_params_setting['exclude_params']) : '';
            wp_send_json_success(['cache_query_params' => $query_params, 'ignore_query_params' => $ignore_params]);
        }

        $query_params_setting = get_option('wps_ic_cache_query_params', []);
        $query_params_setting = is_array($query_params_setting) ? $query_params_setting : [];

        $query_params  = !empty($query_params_setting['params'])         ? implode("\n", $query_params_setting['params'])         : '';
        $ignore_params = !empty($query_params_setting['exclude_params']) ? implode("\n", $query_params_setting['exclude_params']) : '';

        wp_send_json_success(['cache_query_params' => $query_params, 'ignore_query_params' => $ignore_params]);
    }

    public function wps_ic_run_tests()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        die();

        $id = sanitize_text_field($_POST['id']);
        $retest = sanitize_text_field($_POST['retest']);

        $warmup_class = new wps_ic_preload_warmup();
        if ($warmup_class->isOptimized($id) == '1') {
            $warmup_class->doTest($id, $retest, true);
            
        } else {
            $warmup_class->optimizeSingle($id);
        }
    }

    public function wps_ic_check_optimization_status()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        
        if ($this->isAgencyPortal()) {
            global $api;
            $apikey = sanitize_text_field($_POST['apikey'] ?? '');
            if (empty($apikey) || empty($api) || empty($api::$comms)) {
                wp_send_json_error('missing-apikey');
            }
            $data = $api::$comms->getRemoteOptimizationStatus($apikey);
            wp_send_json_success($data);
            return;
        }

        if (empty(self::$options['api_key'])) {
            wp_send_json_error('not-connected');
        }

        if (isset($_POST['optimize']) && is_array($_POST['optimize'])) {
            $optimize = array_map('sanitize_text_field', $_POST['optimize']);
            update_option('wpc-warmup-selector', $optimize);
        } elseif (isset($_POST['optimize']) && $_POST['optimize'] == 'false') {

        } elseif (isset($_POST['optimize']) && $_POST['optimize'] == 'do-not-optimize') {
            update_option('wpc-warmup-selector', 'do-not-optimize');
        } else {
            delete_option('wpc-warmup-selector');
        }

        $warmup_class = new wps_ic_preload_warmup();
        $pages = $warmup_class->getPagesToOptimize();

        
        
        $status = $warmup_class->get_optimization_status();
        $next_page = null;


        if ($pages['unoptimized'] == 0) {
            $check = get_transient('wpc-page-optimizations-status-check');
            if ($check === false) {

                $transient = get_transient('wpc-page-optimizations-status');
                set_transient('wpc-page-optimizations-status', $transient, 60);
                set_transient('wpc-page-optimizations-status-check', 'true', 62);
            }
        }

        $response = ['optimizationStatus' => $status, 'optimized' => $pages['total'] - $pages['unoptimized'], 'total' => $pages['total'], 'connectivity' => true, $next_page, $pages['pages'],
            'run' => function_exists('wpc_warm_run_status') ? wpc_warm_run_status() : ['live' => false]];
        wp_send_json_success($response);
    }

    public function wps_ic_start_optimizations()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        delete_option('wpc-warmup-errors');
        $warmup_class = new wps_ic_preload_warmup();
        $warmup_class->startOptimizations();
    }

    public function wps_ic_stop_optimizations()
    {
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($_POST['nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        $warmup_class = new wps_ic_preload_warmup();
        $warmup_class->stopOptimizations();
    }

    public function wps_ic_save_purge_hooks_settings()
    {

        if ((!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings') && !current_user_can('manage_wpc_purge')) || !wp_verify_nonce($_POST['wps_ic_nonce'], 'wps_ic_nonce_action')) {
            wp_send_json_error('Forbidden.');
        }

        if ($this->isAgencyPortal()) {
            global $api;
            $apikey = sanitize_text_field($_POST['apikey'] ?? '');
            $hooks  = sanitize_textarea_field($_POST['hooks'] ?? '');
            $hooks  = array_values(array_filter(explode("\n", rtrim($hooks, "\n"))));
            $form   = [
                'post-publish' => [
                    'all-pages'           => sanitize_text_field($_POST['all_pages'] ?? '0'),
                    'home-page'           => sanitize_text_field($_POST['home_page'] ?? '0'),
                    'recent-posts-widget' => sanitize_text_field($_POST['recent_posts_widget'] ?? '0'),
                    'archive-pages'       => sanitize_text_field($_POST['archive_pages'] ?? '0'),
                ],
                'hooks'     => $hooks,
                'scheduled' => sanitize_text_field($_POST['scheduled'] ?? ''),
            ];
            if (!empty($apikey) && !empty($api) && !empty($api::$comms)) {
                $api::$comms->saveRemotePurgeRules($apikey, $form);
            }
            wp_send_json_success();
        }

        $purge_rules = get_option('wps_ic_purge_rules', []);
        if (!isset($purge_rules['post-publish'])) {
            $purge_rules['post-publish'] = [];
        }

        $all_pages = sanitize_text_field($_POST['all_pages']);
        $home_page = sanitize_text_field($_POST['home_page']);
        $recent_posts_widget = sanitize_text_field($_POST['recent_posts_widget']);
        $archive_pages = sanitize_text_field($_POST['archive_pages']);
        $purge_rules['post-publish']['all-pages'] = $all_pages;
        $purge_rules['post-publish']['home-page'] = $home_page;
        $purge_rules['post-publish']['recent-posts-widget'] = $recent_posts_widget;
        $purge_rules['post-publish']['archive-pages'] = $archive_pages;

        $hooks = sanitize_textarea_field($_POST['hooks']);
        $hooks = rtrim($hooks, "\n");
        $hooks = explode("\n", $hooks);
        $purge_rules['hooks'] = $hooks;

        $scheduled = sanitize_text_field($_POST['scheduled']);
        $purge_rules['scheduled'] = $scheduled;

        $updated = update_option('wps_ic_purge_rules', $purge_rules, false);

        if ($updated) {
            $cache = new wps_ic_cache_integrations();
            $cache::purgeAll(false, false, false, false);
        }

        wp_send_json_success();
    }

    public function wps_ic_get_purge_rules()
    {
        
        if (!isset($_POST['wps_ic_nonce']) || !check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error(['message' => 'Invalid nonce'], 403);
            wp_die();
        }

        
        if (!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
            wp_die();
        }

        if ($this->isAgencyPortal()) {
            global $api;
            $apikey      = sanitize_text_field($_POST['apikey'] ?? '');
            $purge_rules = (!empty($apikey) && !empty($api) && !empty($api::$comms))
                           ? $api::$comms->getRemotePurgeRules($apikey)
                           : [];
        } else {
            $purge_rules = get_option('wps_ic_purge_rules');
            if (empty($purge_rules)) {
                $options = new wps_ic_options();
                $purge_rules = $options->get_preset('purge_rules');
                update_option('wps_ic_purge_rules', $purge_rules, false);
            }
        }

        $post_publish = $purge_rules['post-publish'];

        
        $all_pages = 0;
        $home_page = 0;
        $recent_posts_widget = 0;
        $archive_pages = 0;
        if (!empty($post_publish['all-pages']) && $post_publish['all-pages'] == '1') {
            $all_pages = 1;
        }
        if (!empty($post_publish['home-page']) && $post_publish['home-page'] == '1') {
            $home_page = 1;
        }
        if (!empty($post_publish['recent-posts-widget']) && $post_publish['recent-posts-widget'] == '1') {
            $recent_posts_widget = 1;
        }
        if (!empty($post_publish['archive-pages']) && $post_publish['archive-pages'] == '1') {
            $archive_pages = 1;
        }


        if (empty($purge_rules['hooks'])) {
            $hooks = '';
        } else {
            $hooks = implode("\n", $purge_rules['hooks']);
        }

        $scheduled = '';
        if (!empty($purge_rules['scheduled'])) {
            $scheduled = $purge_rules['scheduled'];
        }

        wp_send_json_success(['hooks' => $hooks, 'all_pages' => $all_pages, 'home_page' => $home_page, 'recent_posts_widget' => $recent_posts_widget, 'archive_pages' => $archive_pages, 'scheduled' => $scheduled]);
    }

    public function wps_ic_export_settings()
    {
        
        if (!isset($_POST['wps_ic_nonce']) || !check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error(['message' => 'Invalid nonce'], 403);
            wp_die();
        }

        
        if (!current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
            wp_die();
        }

        
        
        
        $box_ticked = function ($box) {
            return in_array(strtolower(sanitize_text_field($_POST[$box] ?? '')), ['true', '1'], true);
        };
        $settings           = $box_ticked('settings');
        $excludes           = $box_ticked('excludes');
        $cache              = $box_ticked('cache');
        $cache_cookies      = $box_ticked('cookies');
        $cache_query_params = $box_ticked('query_params');
        $apikey             = sanitize_text_field($_POST['apikey'] ?? '');

        
        
        if ($apikey && $this->isAgencyPortal()) {
            global $api;
            $remoteSettings = $api::$comms->getRemoteSettings($apikey);
            $this->injectRemoteSettingsAsOptions($remoteSettings);
        }

        $json = [];

        if ($settings) {
            $json['settings'] = wps_ic_users::keepLocalOnlySettings(get_option(WPS_IC_SETTINGS), []);
        }

        if ($excludes) {
            $json['excludes'] = get_option('wpc-excludes', []);
            
            
            $json['url_excludes'] = get_option('wpc-url-excludes', []);
        }

        if ($cache) {
            if ($apikey && $this->isAgencyPortal()) {
                global $api;
                $json['cache'] = $api::$comms->getRemotePurgeRules($apikey);
            } else {
                $json['cache'] = get_option('wps_ic_purge_rules', []);
            }
            unset($json['cache']['type-lists']);
        }

        if ($cache_cookies) {
            if ($apikey && $this->isAgencyPortal()) {
                global $api;
                $json['cache_cookies'] = $api::$comms->getRemoteCacheCookies($apikey);
            } else {
                $json['cache_cookies'] = get_option('wps_ic_cache_cookies', []);
            }
        }

        if ($cache_query_params) {
            if ($apikey && $this->isAgencyPortal()) {
                global $api;
                $json['cache_query_params'] = method_exists($api::$comms, 'getRemoteCacheQueryParams')
                                              ? $api::$comms->getRemoteCacheQueryParams($apikey)
                                              : [];
            } else {
                $json['cache_query_params'] = get_option('wps_ic_cache_query_params', []);
            }
        }

        wp_send_json_success($json);
    }


    public function wps_ic_import_settings()
    {
        
        if (!isset($_POST['wps_ic_nonce']) || !check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error(['message' => 'Invalid nonce'], 403);
            wp_die();
        }

        
        if (!current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
            wp_die();
        }

        
        $import_data = $_POST['importData'];
        $apikey      = sanitize_text_field($_POST['apikey'] ?? '');

        if (empty($import_data)) {
            wp_send_json_error(['msg' => 'No import data provided']);
        }

        if (is_string($import_data)) {
            $decoded_data = json_decode($import_data, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                wp_send_json_error(['message' => 'JSON decode error: ' . json_last_error_msg()]);
            }

            $import_data = $decoded_data;
        }

        if (empty($import_data)) {
            wp_send_json_error(['msg' => 'No import data provided']);
        }

        if (!wpc_import_groups_ok($import_data)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('import-refused', '', '', ['door' => 'ajax']);
            }
            wp_send_json_error(['msg' => 'Invalid import data']);
        }

        
        if ($apikey && $this->isAgencyPortal()) {
            global $api;
            $call = $api::$comms->importRemoteSettings($apikey, $import_data);
            if (!$call || empty($call['success'])) {
                wp_send_json_error($call['data'] ?? 'Remote import failed.');
            }
            wp_send_json_success(['msg' => 'Settings imported to remote site successfully']);
        }

        $options_class = new wps_ic_options();

        if (isset($import_data['settings'])) {
            $import_data['settings'] = $options_class->setMissingSettings(wps_ic_users::keepLocalOnlySettings($import_data['settings'], get_option(WPS_IC_SETTINGS)));
            update_option(WPS_IC_SETTINGS, $import_data['settings']);
        }

        if (isset($import_data['excludes'])) {
            
            update_option('wpc-excludes', wpc_delay_excludes_fold(wpc_excludes_shape($import_data['excludes'])));
        }

        $url_excludes = wpc_url_excludes_import($import_data['url_excludes'] ?? null);
        if ($url_excludes !== null) {
            update_option('wpc-url-excludes', $url_excludes);
        }

        if (isset($import_data['cache'])) {
            update_option('wps_ic_purge_rules', $import_data['cache'], false);
        }

        
        if (isset($import_data['cache_cookies'])) {
            update_option('wps_ic_cache_cookies', $import_data['cache_cookies']);
        }

        $query_params = wpc_cache_query_params_import($import_data['cache_query_params'] ?? null);
        if ($query_params !== null) {
            update_option('wps_ic_cache_query_params', $query_params);
        }

        
        
        
        if (isset($import_data['cache_cookies']) || $query_params !== null) {
            wpc_rebake_advanced_cache_if_on();
        }

        $cache = new wps_ic_cache_integrations();

        
        $cache::invalidateCritical('all', 'settings-import', 'stale');
        $cache::purgeAll();

        wp_send_json_success(['msg' => 'Settings imported successfully']);
    }


    public function wps_ic_set_default_settings()
    {
        
        if (!isset($_POST['wps_ic_nonce']) || !check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error(['message' => 'Invalid nonce'], 403);
            wp_die();
        }

        
        if (!current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
            wp_die();
        }

        $options = new wps_ic_options();
        $purge_rules = $options->get_preset('purge_rules');
        update_option('wps_ic_purge_rules', $purge_rules, false);

        $configuration = $options->get_preset('aggressive');
        if (function_exists('wpc_drop_preset_advanced_cache_if_foreign')) {
            $configuration = wpc_drop_preset_advanced_cache_if_foreign($configuration);
        }
        update_option(WPS_IC_SETTINGS, $configuration);
        update_option(WPS_IC_PRESET, 'aggressive');

        delete_option('wpc-excludes');

        $cache = new wps_ic_cache_integrations();

        $cache::invalidateCritical('all', 'settings-defaults', 'stale');
        $cache::purgeAll(false, false, false, false);

        wp_send_json_success();
    }

    public function wps_ic_save_cf_cdn()
    {
        if (!isset($_POST['wps_ic_nonce']) || !check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error(['message' => 'Invalid nonce'], 403);
            wp_die();
        }

        
        if (!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
            wp_die();
        }

        
        
        if (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'invalidate_asset_mime_proof')) {
            wps_rewriteLogic::invalidate_asset_mime_proof();
        }

        $cname = sanitize_text_field($_POST['cname'] ?? '');
        if (empty($cname)) {
            wp_send_json_error('Empty CNAME');
        }

        $requests = new wps_ic_requests();

        if ($this->isAgencyPortal()) {
            global $api;
            $apikey  = sanitize_text_field($_POST['apikey'] ?? '');
            $cf      = (!empty($apikey) && !empty($api) && !empty($api::$comms)) ? $api::$comms->getRemoteCFOption($apikey) : [];
            $siteUrl = (!empty($apikey) && !empty($api) && !empty($api::$comms)) ? $api::$comms->getSiteUrl($apikey) : site_url();
        } else {
            $cf          = get_option(WPS_IC_CF);
            $siteUrl     = site_url();
            $options     = get_option(WPS_IC_OPTIONS);
            $apikey      = $options['api_key'];
        }

        if (empty($cf)) {
            wp_send_json_error(['message' => 'Cloudflare not connected']);
            wp_die();
        }

        $zoneName = str_replace(['http://', 'https://', '/'], '', $siteUrl);

        
        
        
        
        
        
        $keys = $requests->keys('updateCFCname', ['apikey' => $apikey, 'cname' => $cname, 'token' => $cf['token'] ?? '', 'zoneName' => $zoneName, 'siteUrl' => $siteUrl, 'zone' => $cf['zone'] ?? '', 'time' => microtime(true)], 30);
        if (!$keys['ok']) {
            $code = $keys['code'] !== '' ? $keys['code'] : ($keys['step'] !== '' ? $keys['step'] : $keys['why']);
            $msg = $keys['code'] === 'cf-token-missing'
                ? ($this->isAgencyPortal()
                    ? 'The portal holds no Cloudflare token for this site, so the host cannot be changed from here. Change it in the WP Compress settings on the site itself. Nothing was changed.'
                    : 'No Cloudflare token is stored. Reconnect Cloudflare, then save the host again. Nothing was changed.')
                : 'The provisioning server did not accept the new host (' . $code . '). Nothing was changed.';
            wp_send_json_error(['code' => $code, 'msg' => $msg]);
        }
        $data    = (array) $keys['data'];
        $cfCname = (string) ($data['cfName'] ?? '');
        $body    = $keys['data'];

        if ($cfCname !== '') {
            if ($this->isAgencyPortal()) {
                if (!empty($apikey) && !empty($api) && !empty($api::$comms)) {
                    $api::$comms->saveRemoteCFOption($apikey, null, $cfCname);
                }
            } else {
                
                
                if (wpc_cf_cname_persist($cfCname, 'ajax-cf-save')) {
                    if (class_exists('WPC_CloudflareAPI') && !empty($cf['token'])) {
                        $cfapi_verify = new WPC_CloudflareAPI($cf['token']);
                        if ($cfapi_verify && $cfapi_verify->verifyCfCnameLive($cfCname, 1, 5) && wpc_cf_cname_gate_legacy()) {
                            update_option('wpc_cf_cname_verified', 1, false);
                        }
                    }
                }
            }
        }

        if (!$this->isAgencyPortal()) {
            $cache = new wps_ic_cache_integrations();
            $cache->purgeAll(false, false, false, false);
        }
        
        
        wp_send_json_success($body);
    }

    public function wps_ic_get_cf_cdn()
    {
        if (!isset($_POST['wps_ic_nonce']) || !check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error(['message' => 'Invalid nonce'], 403);
            wp_die();
        }

        
        if (!$this->isAgencyPortal() && !current_user_can('manage_wpc_settings')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
            wp_die();
        }

        if ($this->isAgencyPortal()) {
            global $api;
            $apikey = sanitize_text_field($_POST['apikey'] ?? '');
            $cname  = (!empty($apikey) && !empty($api) && !empty($api::$comms)) ? $api::$comms->getRemoteCFCname($apikey) : '';
            wp_send_json_success(['cname' => $cname]);
        }

        $cfsdk = new WPC_CloudflareAPI();
        $cname = $cfsdk->getCfCname();

        wp_send_json_success(['cname' => $cname]);
    }


    public function wpc_v2_diag()
    {
        
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['error' => 'forbidden_capability'], 403);
        }


        if (!check_ajax_referer('wps_ic_nonce_action', 'wps_ic_nonce', false)) {
            wp_send_json_error(['error' => 'bad_nonce'], 403);
        }

        
        $meta = function ($id, $key) {
            if ($id <= 0) return null;
            $v = get_post_meta((int) $id, $key, true);
            return ($v === '' || $v === false) ? null : $v;
        };
        $opt = function ($key, $default = null) {
            return get_option($key, $default);
        };
        $trans = function ($key) {


            $v = get_transient($key);
            return ($v === false) ? null : $v;
        };
        $trans_exists = function ($key) {
            
            return get_transient($key) !== false;
        };

        $now    = time();
        $now_ms = (int) round(microtime(true) * 1000);

        $image_id = 0;
        if (isset($_REQUEST['image_id']))          $image_id = (int) $_REQUEST['image_id'];
        elseif (isset($_REQUEST['attachment_id'])) $image_id = (int) $_REQUEST['attachment_id'];


        $version = isset(parent::$version) ? parent::$version : null;

        $out = [
            'ok'             => true,
            'generated_at'   => function_exists('current_time') ? current_time('mysql') : date('Y-m-d H:i:s'),
            'now_unixtime'   => $now,
            'plugin_version' => is_string($version) ? $version : (string) $version,
            'image_id'       => $image_id,
            'image'          => null,
            'drain'          => [],
            'bulk'           => [],
            'account'        => [],
            'telemetry'      => null,
        ];


        if ($image_id > 0) {
            $ic_compressing = $meta($image_id, 'ic_compressing');
            $variants_raw   = $meta($image_id, 'ic_local_variants');


            $fmt_counts   = ['jpeg' => 0, 'webp' => 0, 'avif' => 0, 'other' => 0];
            $size_labels  = [];
            $variant_keys = [];
            if (is_array($variants_raw)) {
                foreach ($variants_raw as $vkey => $vval) {
                    $vkey = (string) $vkey;
                    $variant_keys[] = $vkey;

                    if (is_array($vval) && !empty($vval['format'])) {
                        $fmt = strtolower((string) $vval['format']);
                        if ($fmt === 'jpg') $fmt = 'jpeg';
                    } elseif (substr($vkey, -5) === '-avif') {
                        $fmt = 'avif';
                    } elseif (substr($vkey, -5) === '-webp') {
                        $fmt = 'webp';
                    } else {
                        $fmt = 'jpeg';
                    }
                    if (isset($fmt_counts[$fmt])) $fmt_counts[$fmt]++; else $fmt_counts['other']++;

                    
                    $sl = $vkey;
                    if (substr($sl, -5) === '-avif' || substr($sl, -5) === '-webp') {
                        $sl = substr($sl, 0, -5);
                    }
                    $size_labels[$sl] = true;
                }
            }
            $variants_serialized_bytes = is_array($variants_raw) ? strlen(@serialize($variants_raw)) : 0;

            
            $hb = $trans('wps_ic_heartbeat_' . $image_id);
            $hb_out = is_array($hb) ? [
                'status'          => isset($hb['status']) ? $hb['status'] : null,
                'event'           => isset($hb['event']) ? $hb['event'] : null,
                'time'            => isset($hb['time']) ? (int) $hb['time'] : null,
                'age_s'           => isset($hb['time']) ? max(0, $now - (int) $hb['time']) : null,
                'bg_variant_fmt'  => isset($hb['bg_variant_fmt']) ? $hb['bg_variant_fmt'] : null,
                'bg_variant_size' => isset($hb['bg_variant_size']) ? $hb['bg_variant_size'] : null,
            ] : null;


            $cmp = $trans('wps_ic_compress_' . $image_id);

            
            $t0  = $trans('wpc_v2_t0_ms_' . $image_id);
            $t0i = ($t0 !== null) ? (int) $t0 : null;

            
            $pad = $trans('wpc_v2_phase_a_done_' . $image_id);

            
            
            $pending = $trans('wpc_v2_pending_' . $image_id);
            if (is_array($pending)) {
                $pmap = (isset($pending['pending']) && is_array($pending['pending'])) ? $pending['pending'] : $pending;
                $pending_out = [
                    'jobId'       => isset($pending['jobId']) ? $pending['jobId'] : null,
                    'count'       => is_array($pmap) ? count($pmap) : 0,
                    'keys'        => is_array($pmap) ? array_map('strval', array_keys($pmap)) : [],
                    'recorded_at' => isset($pending['recorded_at']) ? (int) $pending['recorded_at'] : null,
                ];
            } else {
                $pending_out = ['count' => 0, 'keys' => []];
            }


            $rst = $trans('wps_ic_restore_' . $image_id);

            $out['image'] = [
                'image_id'                          => $image_id,
                'ic_status'                         => $meta($image_id, 'ic_status'),
                'ic_compressing'                    => $ic_compressing,
                'ic_compressing_status'             => is_array($ic_compressing) && isset($ic_compressing['status']) ? $ic_compressing['status'] : null,
                'ic_compressing_expected_variants'  => is_array($ic_compressing) && isset($ic_compressing['expected_variants']) ? (int) $ic_compressing['expected_variants'] : null,
                'ic_compressing_time'               => is_array($ic_compressing) && isset($ic_compressing['time']) ? (int) $ic_compressing['time'] : null,

                'ic_local_variants' => [
                    'count'                 => is_array($variants_raw) ? count($variants_raw) : 0,
                    'by_format'             => $fmt_counts,
                    'size_labels'           => array_keys($size_labels),
                    'variant_keys'          => $variant_keys,
                    'serialized_bytes'      => $variants_serialized_bytes,
                    
                    'raw'                   => ($variants_serialized_bytes > 0 && $variants_serialized_bytes <= 8192) ? $variants_raw : null,
                    'raw_omitted_too_large' => ($variants_serialized_bytes > 8192),
                ],


                'async_tokens_armed' => [
                    'wpc_async_phase_a'        => $trans_exists('wpc_async_token_wpc_async_phase_a_' . $image_id),
                    'wpc_async_restore_regen'  => $trans_exists('wpc_async_token_wpc_async_restore_regen_' . $image_id),
                    'wpc_async_image_bg_retry' => $trans_exists('wpc_async_token_wpc_async_image_bg_retry_' . $image_id),
                ],

                'heartbeat'         => $hb_out,
                'compress_state'    => $cmp,                         
                'restore_state'     => is_array($rst) ? ['status' => isset($rst['status']) ? $rst['status'] : null] : $rst,
                'restoring_guard'   => $trans_exists('wpc_restoring_' . $image_id),
                't0_ms'             => $t0i,
                't0_age_ms'         => ($t0i !== null) ? max(0, $now_ms - $t0i) : null,
                'phase_a_done'      => ($pad !== null) ? (int) $pad : null,
                'pending'           => $pending_out,
            ];
        }


        $drain_running = $trans('wpc_v2_drain_running');
        $cooloff       = $trans('wpc_v2_pull_cooloff');
        $pull_trail    = function_exists('wpc_v2_pull_state_report') ? wpc_v2_pull_state_report() : [];
        $out['drain'] = [
            'drain_running'      => ($drain_running !== null),
            'drain_running_ts'   => is_numeric($drain_running) ? (int) $drain_running : null,
            'drain_lock_age_s'   => is_numeric($drain_running) ? max(0, $now - (int) $drain_running) : null,
            'redrain_pending'    => $trans_exists('wpc_v2_redrain_pending'),
            'pull_cooloff_until' => is_numeric($cooloff) ? (int) $cooloff : null,
            'pull_cursor_ms'     => function_exists('wpc_v2_pull_get_cursor')
                                        ? (int) wpc_v2_pull_get_cursor()
                                        : (int) $opt('wpc_v2_pull_cursor_ms', 0),
            'pull_enabled'       => function_exists('wpc_v2_pull_enabled') ? (bool) wpc_v2_pull_enabled() : null,

            'last_drain_skip'    => isset($pull_trail['fire']) ? $pull_trail['fire'] : null,        
            'last_extdrain'      => isset($pull_trail['loopstart']) ? $pull_trail['loopstart'] : null, 
            'pull_state'         => $pull_trail,
            'last_drain_stats'   => $opt('wpc_v2_last_drain_stats'),  
        ];


        $bp = $opt('wps_ic_bulk_process', null);
        $cq = $trans('wps_ic_compress_queue'); 
        $rq = $trans('wps_ic_restore_queue');


        $rq_queue = (is_array($rq) && isset($rq['queue']) && is_array($rq['queue'])) ? array_map('intval', $rq['queue']) : [];
        $out['bulk'] = [
            'stop_signal'         => $trans_exists('wpc_bulk_stop_signal'),
            'bulk_process'        => is_array($bp) ? $bp : $bp,
            'bulk_process_status' => is_array($bp) && isset($bp['status']) ? $bp['status'] : null,
            'active_restore'      => (is_array($bp) && isset($bp['status']) && $bp['status'] === 'restoring'),


            'compress_draining'        => $trans_exists('wpc_bulk_compress_draining'),
            'compress_redrain_pending' => $trans_exists('wpc_bulk_compress_redrain_pending'),
            'restore_draining'         => $trans_exists('wpc_bulk_restore_draining'),
            'restore_redrain_pending'  => $trans_exists('wpc_bulk_restore_redrain_pending'),
            'restore_queue'       => is_array($rq)
                ? [
                    'present'      => true,
                    'total_images' => isset($rq['total_images']) ? (int) $rq['total_images'] : null,
                    'queue_len'    => count($rq_queue),
                    'head_ids'     => array_slice($rq_queue, 0, 5),
                  ]
                : ['present' => false],
            'compress_queue'      => is_array($cq)
                ? [
                    'present'      => true,
                    'total_images' => isset($cq['total_images']) ? (int) $cq['total_images'] : null,
                    'queue_len'    => (isset($cq['queue']) && is_array($cq['queue'])) ? count($cq['queue']) : 0,
                    'head_ids'     => (isset($cq['queue']) && is_array($cq['queue'])) ? array_slice(array_map('intval', $cq['queue']), 0, 5) : [],
                  ]
                : ['present' => false],
        ];


        $apikey   = function_exists('wpc_v2_get_apikey') ? wpc_v2_get_apikey() : (isset(self::$apikey) ? self::$apikey : '');
        $live_cdn = isset(self::$settings['live-cdn']) ? (string) self::$settings['live-cdn'] : null;
        $out['account'] = [
            'apikey_present'         => (is_string($apikey) && $apikey !== ''), 
            'live_cdn'               => ($live_cdn === '1'),
            'live_cdn_raw'           => $live_cdn,
            'zone_id'                => function_exists('wpc_v2_get_zone_id') ? wpc_v2_get_zone_id() : null,
            'cf_asset_mime_ok'       => ((string) $opt('wpc_v2_cf_asset_mime_ok', '') === '1'),
            'cf_asset_mime_retry'    => $trans_exists('wpc_v2_cf_asset_mime_retry'),
            
            'async_dispatch_enabled' => (bool) apply_filters('wpc_v2_async_dispatch_enabled', true),
        ];


        if (function_exists('wpc_v2_telemetry_stats')) {
            $stats = wpc_v2_telemetry_stats();
            $out['telemetry'] = is_array($stats) ? $stats : null;
        }

        wp_send_json_success($out);
    }


    public static function wpc_v2_prefer_source_url()
    {
        
        
        
        
        
        $t = (int) get_option('wpc_v2_prefer_source_url', 0);
        return $t > 0 && (time() - $t) < 7 * DAY_IN_SECONDS;
    }

    public static function wpc_v2_async_dispatch_ok()
    {
        if (!apply_filters('wpc_v2_async_dispatch_enabled', true)) return false;
        $un = (int) get_option('wpc_v2_async_unreliable', 0);
        if ($un > 0 && (time() - $un) < 7 * DAY_IN_SECONDS) return false; 
        return true;
    }

    public static function dispatch_async_loopback($action, $imageID)
    {
        if (function_exists('wpc_upgrade_in_progress') && wpc_upgrade_in_progress()) { return false; }
        if (!function_exists('wp_remote_post')) return false;
        
        
        if (!apply_filters('wpc_v2_async_dispatch_enabled', true)) return false;

        $imageID = (int) $imageID;
        if ($imageID <= 0) return false;

        $token = wp_generate_password(32, false, false);
        $token_key = 'wpc_async_token_' . $action . '_' . $imageID;
        set_transient($token_key, $token, 60); 

        $url   = admin_url('admin-ajax.php');
        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            
            
            delete_transient($token_key);
            error_log('[WPC AsyncDispatch] loopback bad_admin_url action=' . $action . ' imageID=' . $imageID . ' url=' . $url);
            return false;
        }

        $is_https = (!empty($parts['scheme']) && $parts['scheme'] === 'https');
        
        
        $port = !empty($parts['port']) ? (int) $parts['port'] : ($is_https ? 443 : 80);
        $host = (string) $parts['host'];


        $path = (!empty($parts['path']) ? $parts['path'] : '/admin-ajax.php');


        $connect_chain = self::loopback_order(self::loopback_connect_chain($host, $is_https, $port));


        $can_detach   = (function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'));
        $confirm_want = $can_detach && ((float) apply_filters('wpc_loopback_confirm_timeout', 2.5, $action, $imageID) > 0);

        
        
        $total_budget   = (float) apply_filters('wpc_loopback_total_budget', 2.5, $action, $imageID);
        $hard_deadline  = microtime(true) + max(0.3, $total_budget);
        $connect_budget = $is_https ? 0.7 : 0.4;

        $ssl_ctx = $is_https ? stream_context_create(['ssl' => [
            'peer_name'         => $host,
            'SNI_enabled'       => true,
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
        ]]) : stream_context_create();

        $landed    = false;
        $used_host = '';
        $connected_host = '';
        $refused_hosts  = [];
        foreach ($connect_chain as $chost) {
            if ($chost === '') continue;
            if (microtime(true) >= $hard_deadline) break;

            $is_loopback_literal = ($chost === '127.0.0.1' || $chost === '::1' || strtolower($chost) === 'localhost');


            $send_token = $is_loopback_literal || $confirm_want;
            $body = http_build_query(array_filter([
                'action'   => $action,
                'image_id' => $imageID,
                'token'    => $send_token ? $token : '',
            ], static function ($v) { return $v !== ''; }));
            $req = "POST {$path} HTTP/1.1\r\n"
                 . "Host: {$host}\r\n"
                 . "Content-Type: application/x-www-form-urlencoded\r\n"
                 . "Content-Length: " . strlen($body) . "\r\n"
                 . "Connection: close\r\n"
                 . "User-Agent: WPCAsyncDispatch/1.0\r\n"
                 . "\r\n"
                 . $body;

            $errno   = 0;
            $errstr  = '';
            $remote  = ($is_https ? 'tls://' : 'tcp://') . $chost . ':' . $port;
            $cbudget = min($connect_budget, max(0.05, $hard_deadline - microtime(true)));
            $sock    = wpc_loopback_connect($remote, $errno, $errstr, $cbudget, $ssl_ctx);
            if (!$sock) {
                error_log('[WPC AsyncDispatch] loopback connect_miss action=' . $action . ' imageID=' . $imageID
                    . ' try=' . $chost . ' port=' . $port . ' errno=' . $errno . ' err=' . $errstr);
                $refused_hosts[] = $chost;
                continue;
            }
            if ($connected_host === '') {
                $connected_host = $chost;
            }


            $written = @fwrite($sock, $req);
            if ($written === false || $written < strlen($req)) {
                @fclose($sock);
                error_log('[WPC AsyncDispatch] loopback write_fail action=' . $action . ' imageID=' . $imageID
                    . ' try=' . $chost . ' wrote=' . var_export($written, true));
                continue;
            }

            if (!$confirm_want || !$send_token) {
                
                
                @fclose($sock);
                $used_host = $chost;
                if ($send_token) break;
                continue;
            }


            @stream_set_blocking($sock, false);
            $buf = '';
            while (microtime(true) < $hard_deadline && strlen($buf) < 512) {
                $slice = $hard_deadline - microtime(true);
                if ($slice <= 0) break;
                $r = [$sock]; $w = null; $e = null;
                $sec = (int) floor($slice);
                $usec = (int) round(($slice - $sec) * 1000000);
                $ready = @stream_select($r, $w, $e, $sec, $usec);
                if ($ready === false) break;
                if ($ready === 0) break;
                $chunk = @fread($sock, 512);
                if ($chunk === '' || $chunk === false) {
                    if (feof($sock)) break;
                    continue;
                }
                $buf .= $chunk;
                
                
                if (preg_match('#^HTTP/\d(?:\.\d)?\s+(2\d\d)\b#', $buf) || strpos($buf, "\r\n\r\nqueued") !== false) {
                    $landed    = true;
                    $used_host = $chost;
                    break;
                }
            }
            @fclose($sock);
            if ($landed) break;
            error_log('[WPC AsyncDispatch] loopback connected_no_confirm action=' . $action . ' imageID=' . $imageID
                . ' try=' . $chost . ' bytes=' . strlen($buf));
        }

        self::loopback_remember($connected_host, $refused_hosts);

        if ($landed) {
            
            
            error_log('[WPC AsyncDispatch] loopback CONFIRMED action=' . $action . ' imageID=' . $imageID . ' via=' . $used_host);
            return true;
        }


        $still_armed = (get_transient($token_key) === $token);
        error_log('[WPC AsyncDispatch] loopback UNCONFIRMED action=' . $action . ' imageID=' . $imageID
            . ' via=' . $used_host . ' token_' . ($still_armed ? 'present_caller_will_sync' : 'consumed_worker_owns_it'));
        return false;
    }

    



    private static function verify_async_token($action)
    {
        $imageID = isset($_POST['image_id']) ? (int) $_POST['image_id'] : 0;
        $token   = isset($_POST['token'])    ? (string) $_POST['token'] : '';
        if ($imageID <= 0 || $token === '') return false;
        $token_key = 'wpc_async_token_' . $action . '_' . $imageID;
        $stored = get_transient($token_key);
        if (!$stored || !hash_equals((string) $stored, $token)) return false;
        delete_transient($token_key);
        return $imageID;
    }


    public static function wpc_bulk_backup_fail_reason($imageID)
    {
        $imageID = (int) $imageID;
        if (wps_ic_image_library::source_state($imageID) === 'missing') {
            $att = (string) get_attached_file($imageID);
            return 'source file missing on disk (' . basename($att) . ') - restore or re-upload the file';
        }
        $up   = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        $base = isset($up['basedir']) ? (string) $up['basedir'] : '';
        if ($base !== '' && function_exists('wp_is_writable') && !wp_is_writable($base)) {
            return 'backup folder not writable (' . $base . ')';
        }
        return 'backup copy failed - check disk space and folder permissions';
    }

    public static function claim_async_token_for_sync($action, $imageID)
    {
        $imageID = (int) $imageID;
        if ($imageID <= 0) return true;
        $token_key = 'wpc_async_token_' . $action . '_' . $imageID;
        if (get_transient($token_key) === false) {
            error_log('[WPC AsyncDispatch] sync_fallback STAND_DOWN action=' . $action
                . ' imageID=' . $imageID . ' token_consumed_by_worker');
            return false;
        }
        delete_transient($token_key);
        error_log('[WPC AsyncDispatch] sync_fallback CLAIMED action=' . $action
            . ' imageID=' . $imageID . ' running_inline');
        return true;
    }


    public function wpc_async_phase_a()
    {
        $arrival_t = isset($_SERVER['REQUEST_TIME_FLOAT'])
            ? (float) $_SERVER['REQUEST_TIME_FLOAT']
            : microtime(true);

        $imageID = self::verify_async_token('wpc_async_phase_a');
        if (!$imageID) {
            
            
            status_header(403);
            exit;
        }


        @wpc_host_call('ignore_user_abort', true);
        if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request')))       { http_response_code(200); echo 'queued'; wpc_finish_request(); }
        elseif (function_exists('litespeed_finish_request')) { http_response_code(200); echo 'queued'; @litespeed_finish_request(); }
        @wpc_host_call('set_time_limit', 120);


        if (isset(self::$local) && method_exists(self::$local, 'backup_all_sizes')) {
            $backupOk_async = self::$local->backup_all_sizes($imageID);
            if (!$backupOk_async) {
                error_log('[WPC AsyncDispatch] async_phase_a imageID=' . $imageID . ' backup_failed — aborting Phase A');
                if (function_exists('wpc_v2_telemetry_record')) {
                    wpc_v2_telemetry_record('async_phase_a', (int) round((microtime(true) - $arrival_t) * 1000), [
                        'image_id' => $imageID,
                        'outcome'  => 'failed_backup',
                    ]);
                }
                
                update_post_meta($imageID, 'ic_compressing', [
                    'status' => 'backup_failed',
                    'time'   => time(),
                ]);
                status_header(200);
                exit;
            }
        }


        if (isset(self::$local) && method_exists(self::$local, 'wait_for_regen_or_clear_stale')) {
            self::$local->wait_for_regen_or_clear_stale($imageID, 15);
        }

        
        
        
        
        
        
        
        set_transient('wpc_v2_worker_reached_' . $imageID, time(), 600);
        $outcome = 'unknown';
        $result = wps_ic_image_optimize::dispatch($imageID, 'ml-button');
        $outcome = !empty($result['ok']) ? 'success' : ('failed_' . ($result['error'] ?? 'unknown'));

        if (function_exists('wpc_v2_telemetry_record')) {
            $ms = (int) round((microtime(true) - $arrival_t) * 1000);
            wpc_v2_telemetry_record('async_phase_a', $ms, [
                'image_id' => $imageID,
                'outcome'  => $outcome,
            ]);
        }

        
        
        status_header(200);
        exit;
    }


    




    public function wpc_delivery_verify_async()
    {
        $tok    = isset($_POST['tok']) ? (string) $_POST['tok'] : '';
        $expect = (string) get_transient('wpc_delivery_verify_tok');
        if ($tok === '' || $expect === '' || !hash_equals($expect, $tok)) {
            wp_die('bad token', 403);
        }
        delete_transient('wpc_delivery_verify_tok');
        @wpc_host_call('ignore_user_abort', true);
        @wpc_host_call('set_time_limit', 120);
        if (class_exists('WPC_Delivery_Resolver')) {
            WPC_Delivery_Resolver::cron_verify();
        }
        wp_die('ok', 200);
    }

    public function wpc_async_restore_regen()
    {
        $arrival_t = isset($_SERVER['REQUEST_TIME_FLOAT'])
            ? (float) $_SERVER['REQUEST_TIME_FLOAT']
            : microtime(true);

        $imageID = self::verify_async_token('wpc_async_restore_regen');
        if (!$imageID) {
            status_header(403);
            exit;
        }


        @wpc_host_call('ignore_user_abort', true);
        if ((function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request')))       { http_response_code(200); echo 'queued'; wpc_finish_request(); }
        elseif (function_exists('litespeed_finish_request')) { http_response_code(200); echo 'queued'; @litespeed_finish_request(); }
        @wpc_host_call('set_time_limit', 120);

        
        
        $outcome = 'unknown';
        if (isset(self::$local) && method_exists(self::$local, 'restoreV4')) {


            $purge_urls_pre = function_exists('wpc_customer_purge_attachment_urls')
                ? wpc_customer_purge_attachment_urls($imageID) : [];
            self::$local->restoreV4($imageID);
            $status = get_post_meta($imageID, 'ic_status', true);
            $outcome = ($status === 'restored') ? 'success' : 'failed_' . ((string) $status);


            if ($outcome === 'success' && function_exists('wpc_purge_compat')) {
                $purge_urls = $purge_urls_pre;
                if (!empty($purge_urls)) {


                    
                    try {
                        $purge_res = wpc_purge_compat('urls', $purge_urls, 'restore_image', '', true);
                        $purge_ok  = is_array($purge_res) && !empty($purge_res['ok']);
                        error_log('[WPC Purge] restore_image (async worker) ok=' . ($purge_ok ? '1' : '0')
                            . ' urls=' . count($purge_urls)
                            . ' result=' . (is_array($purge_res) ? wp_json_encode($purge_res) : 'n/a'));
                    } catch (\Throwable $e) {
                        error_log('[WPC Purge] restore_image purge error: ' . $e->getMessage());
                    }
                }
            }
        } else {
            $outcome = 'no_local_handler';
        }

        if (function_exists('wpc_v2_telemetry_record')) {
            $ms = (int) round((microtime(true) - $arrival_t) * 1000);
            wpc_v2_telemetry_record('async_restore', $ms, [
                'image_id' => $imageID,
                'outcome'  => $outcome,
            ]);
        }

        status_header(200);
        exit;
    }


    public function wpc_async_image_bg_retry()
    {
        $arrival_t = isset($_SERVER['REQUEST_TIME_FLOAT'])
            ? (float) $_SERVER['REQUEST_TIME_FLOAT']
            : microtime(true);

        $imageID = self::verify_async_token('wpc_async_image_bg_retry');
        if (!$imageID) {
            status_header(403);
            exit;
        }

        @wpc_host_call('ignore_user_abort', true);
        @wpc_host_call('set_time_limit', 60);


        if (get_transient('wpc_bulk_stop_signal')) {
            error_log('[WPC BGRetry] imageID=' . $imageID . ' stop_signal — aborting retry chain');
            status_header(200);
            exit;
        }


        


        if (function_exists('wpc_v2_active_restore_count') && wpc_v2_active_restore_count() > 0) {
            error_log('[WPC BGRetry] imageID=' . $imageID . ' yield_to_restore — aborting retry chain');
            status_header(200);
            exit;
        }

        $t0_ms = (int) get_transient('wpc_v2_t0_ms_' . $imageID);
        if ($t0_ms <= 0) {
            
            status_header(200);
            exit;
        }

        
        $ic = get_post_meta($imageID, 'ic_compressing', true);
        $expected = is_array($ic) ? (int) ($ic['expected_variants'] ?? 0) : 0;
        if ($expected <= 0) {
            status_header(200);
            exit;
        }

        $expected_sizes = ['thumbnail','medium','medium_large','large','1536x1536','2048x2048','scaled','original'];
        $expected_fmts  = ['jpeg', 'webp', 'avif'];

        $deadline = time() + 30;
        $attempt  = 0;
        while (time() < $deadline) {
            $attempt++;
            wp_cache_delete($imageID, 'post_meta');
            $variants = get_post_meta($imageID, 'ic_local_variants', true);
            if (!is_array($variants)) $variants = [];

            $accounted = 0;
            foreach ($variants as $v) {
                if (!is_array($v)) continue;
                if (!empty($v['size']) || !empty($v['bg_no_improvement'])) $accounted++;
            }
            if ($accounted >= $expected) {
                error_log(sprintf(
                    '[WPC BGRetry] imageID=%d complete attempt=%d accounted=%d/%d',
                    $imageID, $attempt, $accounted, $expected
                ));
                break;
            }

            
            
            $missing = [];
            foreach ($expected_sizes as $sz) {
                foreach ($expected_fmts as $fmt) {
                    $key = function_exists('wpc_v2_variant_key')
                        ? wpc_v2_variant_key($sz, $fmt)
                        : ($fmt === 'jpeg' ? $sz : $sz . '-' . $fmt);
                    if (isset($variants[$key]) && is_array($variants[$key])) {
                        if (!empty($variants[$key]['size']) || !empty($variants[$key]['bg_no_improvement'])) continue;
                    }
                    $missing[] = $key;
                }
            }
            if (empty($missing)) break;

            if (function_exists('wpc_v2_pull_manifest_fetch')
                && function_exists('wpc_v2_pull_manifest_queue_for_drain')) {


                $retry = wpc_v2_pull_manifest_fetch(max(0, $t0_ms - 1000), 200, 5000);
                if (!empty($retry['ok']) && !empty($retry['variants'])) {
                    $my = [];
                    foreach ($retry['variants'] as $v) {
                        if (isset($v['imageID']) && (int) $v['imageID'] === $imageID) $my[] = $v;
                    }
                    if (!empty($my)) {
                        $q = wpc_v2_pull_manifest_queue_for_drain($my);
                        if ((int) ($q['queued'] ?? 0) > 0 && function_exists('wpc_v2_journal_fire_loopback_fast')) {
                            wpc_v2_journal_fire_loopback_fast();
                        }
                    }
                }
            }
            error_log(sprintf(
                '[WPC BGRetry] imageID=%d attempt=%d accounted=%d/%d still_missing=%d',
                $imageID, $attempt, $accounted, $expected, count($missing)
            ));
            
            
            
            
            $poll_now = microtime(true);
            if (isset($last_poll_at) && ($poll_now - $last_poll_at) < 1.0) {
                usleep((int) ((1.0 - ($poll_now - $last_poll_at)) * 1000000));
            }
            $last_poll_at = microtime(true);
            if (function_exists('get_transient') && (int) get_transient('wpc_v2_pull_cooloff') > 0) {
                error_log(sprintf('[WPC BGRetry] imageID=%d cooloff_active — standing down at attempt=%d', $imageID, $attempt));
                break;
            }
        }


        $deadline_hit = (time() >= $deadline);
        $still_incomplete = false;
        if ($deadline_hit) {
            wp_cache_delete($imageID, 'post_meta');
            $final_variants = get_post_meta($imageID, 'ic_local_variants', true);
            if (!is_array($final_variants)) $final_variants = [];
            $final_accounted = 0;
            foreach ($final_variants as $v) {
                if (!is_array($v)) continue;
                if (!empty($v['size']) || !empty($v['bg_no_improvement'])) $final_accounted++;
            }
            $still_incomplete = ($final_accounted < $expected);

            $cnt_key = 'wpc_v2_bg_retry_count_' . $imageID;
            $attempts_so_far = (int) get_transient($cnt_key);
            $attempts_so_far++;
            set_transient($cnt_key, $attempts_so_far, 600);

            if ($still_incomplete && $attempts_so_far < 3) {
                error_log(sprintf(
                    '[WPC BGRetry] imageID=%d deadline_reached attempts_so_far=%d accounted=%d/%d \xe2\x86\x92 chaining next retry',
                    $imageID, $attempts_so_far, $final_accounted, $expected
                ));


                delete_transient('wpc_v2_bg_retry_fired_' . $imageID);
                if (function_exists('wpc_v2_fire_image_bg_retry')) {
                    wpc_v2_fire_image_bg_retry($imageID);
                }
            } else if ($still_incomplete) {


                $expected_sizes_e = ['thumbnail','medium','medium_large','large','1536x1536','2048x2048','scaled','original'];
                $expected_fmts_e  = ['jpeg', 'webp', 'avif'];
                $marked = 0;
                $given_up = [];
                foreach ($expected_sizes_e as $sz_e) {
                    foreach ($expected_fmts_e as $fmt_e) {
                        $key_e = function_exists('wpc_v2_variant_key')
                            ? wpc_v2_variant_key($sz_e, $fmt_e)
                            : ($fmt_e === 'jpeg' ? $sz_e : $sz_e . '-' . $fmt_e);
                        if (isset($final_variants[$key_e]) && is_array($final_variants[$key_e])) {
                            if (!empty($final_variants[$key_e]['size'])
                                || !empty($final_variants[$key_e]['bg_no_improvement'])) continue;
                        }
                        $given_up[$key_e] = [
                            'bg_no_improvement'     => true,
                            'no_improvement_reason' => 'retry_exhausted',
                            'bg_upgraded'           => time(),
                            'bg_upgraded_ms'        => (int) round(microtime(true) * 1000),
                            'phase_b_v2'            => true,
                        ];
                        $marked++;
                    }
                }
                if ($marked > 0) {
                    
                    
                    wps_ic_image_variants::record($imageID, $given_up, 'bg-retry-exhausted');
                }
                error_log(sprintf(
                    '[WPC BGRetry] imageID=%d giving_up_after_3_attempts attempts_total=%d accounted=%d/%d marked_no_improvement=%d',
                    $imageID, $attempts_so_far, $final_accounted, $expected, $marked
                ));
            } else {
                error_log(sprintf(
                    '[WPC BGRetry] imageID=%d final_pass_filled attempts_total=%d accounted=%d/%d',
                    $imageID, $attempts_so_far, $final_accounted, $expected
                ));
            }
        }

        if (function_exists('wpc_v2_telemetry_record')) {
            $ms = (int) round((microtime(true) - $arrival_t) * 1000);
            wpc_v2_telemetry_record('image_bg_retry', $ms, [
                'image_id'         => $imageID,
                'attempts_in_loop' => $attempt,
                'deadline_hit'     => $deadline_hit,
                'still_incomplete' => $still_incomplete,
            ]);
        }
        status_header(200);
        exit;
    }

}

if (!function_exists('wpc_v2_fire_image_bg_retry')) {
    





    function wpc_v2_fire_image_bg_retry($imageID)
    {
        if (!class_exists('wps_ic_ajax')) return false;
        return wps_ic_ajax::dispatch_async_loopback('wpc_async_image_bg_retry', $imageID);
    }
}

<?php
include_once(ABSPATH . 'wp-admin/includes/plugin.php');

spl_autoload_register(function ($class_name) {
    if (strpos($class_name, 'wps_ic_') !== false) {
        $class_name = str_replace('wps_ic_', '', $class_name);
        $class_name = $class_name . '.php';

        // Try main integrations folder first
        if (file_exists(WPS_IC_DIR . 'integrations/' . $class_name)) {
            include WPS_IC_DIR . 'integrations/' . $class_name;
        }
        // Try hosting subfolder
        else if (file_exists(WPS_IC_DIR . 'integrations/hosting/' . $class_name)) {
            include WPS_IC_DIR . 'integrations/hosting/' . $class_name;
        }
    }
});

class wps_ic_integrations extends wps_ic
{
    protected $plugin_checks = [];
    protected $overrides;
    protected $int_option;

    protected $wps_settings;
    protected $notices_class;
    protected $list;

    public function __construct()
    {
        $this->int_option = get_option('wps_ic_integrations');

        if (!$this->int_option) {
            $this->int_option = [];
        }

        $this->wps_settings = parent::$settings;
        $this->notices_class = new wps_ic_notices();
    }

    public function render_plugin_notices(){
      $this->notices_class->render_plugin_notices();
    }

    public function fix($plugin, $setting)
    {
        $this->init();

        foreach ($this->plugin_checks as $plugin_check) {
            if (get_class($plugin_check) === 'wps_ic_' . $plugin) {
                if (method_exists($plugin_check, 'fix_setting')) {
                    return $plugin_check->fix_setting($setting);
                }
            }
        }

        return false;
    }

    public function init($confirmed = false)
    {
        $list = [];

        //This should only be done in admin, it saves all needed fixes, notices, filters and hooks to option
        $this->int_option['overrides'] = [];
        $this->int_option['front_filters'] = [];
        $this->int_option['admin_filters'] = [];
        $this->int_option['admin_hooks'] = [];

        $this->plugin_checks = [
            new wps_ic_rocket(),
            new wps_ic_perfmatters(),
            new wps_ic_litespeed(),
            new wps_ic_optimizepress(),
            new wps_ic_elementor(),
            new wps_ic_beaverbuilder(),
            new wps_ic_avada(),
            new wps_ic_simplecustomcss(),
            new wps_ic_bridge(),
            new wps_ic_advanced_custom_fields(),
            new wps_ic_studiopress(),
            // Cache Plugins
            new wps_ic_wp_optimize(),
            new wps_ic_wp_super_cache(),
            new wps_ic_w3_total_cache(),
            new wps_ic_wp_fastest_cache(),
            new wps_ic_cachify(),
            new wps_ic_comet_cache(),
            new wps_ic_zen_cache(),
            new wps_ic_breeze(),
            new wps_ic_swift_performance(),
            new wps_ic_hummingbird(),
            new wps_ic_autoptimize(),
            new wps_ic_nginx_helper(),
            new wps_ic_varnish_http_purge(),
            // CDN/Cloudflare
            new wps_ic_cloudflare(),
            new wps_ic_wp_cloudflare_page_cache(),
            // Hosting Providers
            new wps_ic_pantheon(),
            new wps_ic_pressidium(),
            new wps_ic_pagely(),
            new wps_ic_presslabs(),
            new wps_ic_siteground(),
            new wps_ic_kinsta(),
            new wps_ic_wpengine(),
            new wps_ic_cloudways(),
            new wps_ic_pressable(),
            new wps_ic_savvii(),
            new wps_ic_spinupwp(),
            new wps_ic_o2switch(),
            new wps_ic_godaddy(),
            new wps_ic_wordpresscom(),
            new wps_ic_dreampress(),
            new wps_ic_flywheel(),
            new wps_ic_wp_serveur(),

            new wps_ic_yith_wcmcs_currency_switcher()
        ];


        foreach ($this->plugin_checks as $plugin_check) {
            if ($plugin_check->is_active()) {
                if (method_exists($plugin_check, 'getConflictsList')) {
                    $list[get_class($plugin_check)] = $plugin_check->getConflictsList();
                }

                if (method_exists($plugin_check, 'do_frontend_filters')) {
                    $this->int_option['front_filters'][get_class($plugin_check)] = $plugin_check->do_frontend_filters();
                }

                if (method_exists($plugin_check, 'do_admin_filters')) {
                    $this->int_option['admin_filters'][get_class($plugin_check)] = $plugin_check->do_admin_filters();
                }

                if (method_exists($plugin_check, 'add_admin_hooks')) {
                    $this->int_option['admin_hooks'][get_class($plugin_check)] = $plugin_check->add_admin_hooks();
                }
            }
        }

        // Write-on-change only: these ran as unconditional UPDATEs on every admin request
        if (get_option('wps_ic_conflicts') !== $list) {
            update_option('wps_ic_conflicts', $list);
        }
        if (get_option('wps_ic_integrations') !== $this->int_option) {
            update_option('wps_ic_integrations', $this->int_option);
        }

        //These are conflicted settings checks that dont have to run on every load.
        // DURABLE gate (options, not transient): with a flushed object cache the transient
        // guard dies and this block — including a SYNCHRONOUS Cloudflare API call and a
        // possible purgeAll — ran on EVERY request. Once per 12h, stamped before the work.
        $checked_at = (int) get_option('wpc_conflicts_checked_at');
        if (time() - $checked_at < 43200) {
            return true;
        }
        if (wpc_settings_save_request()) {
            wpc_settings_save_queue('integration-checks');
            return;
        }
        if (!$confirmed) {
            update_option('wpc_conflicts_checked_at', time(), false);
        }

        foreach ($this->plugin_checks as $plugin_check) {
            if ($plugin_check->is_active()) {
                if (!wpc_settings_save_operation_ok($plugin_check->do_checks()) && $confirmed) {
                    return false;
                }
            }
        }

        //CF checks
        $cf = get_option(WPS_IC_CF);
        if (!empty($cf) && !empty($cf['token'])){
            require_once WPS_IC_DIR.'/addons/cf-sdk/cf-sdk.php';
            $cfsdk = new WPC_CloudflareAPI($cf['token']);
            $rocketSettings = $cfsdk->checkRocketLoader($cf['zone']);
            if (!$rocketSettings || $rocketSettings === 'failed to fetch rocket loader' || is_wp_error($rocketSettings)) {
                if ($confirmed) {
                    return false;
                }
              // Do nothing!
            } else {
                if (isset($rocketSettings[$cf['zone']]['value']) && $rocketSettings[$cf['zone']]['value'] == 'on') {
                    if (!wpc_settings_save_operation_ok($cfsdk->setRocketLoader($cf['zone'], 'off')) && $confirmed) {
                        return false;
                    }
                    $cache = new wps_ic_cache_integrations();
                    $cache->purgeAll();
                }
            }
        }

        set_transient('wps_ic_conflicts_check', true, 6 * HOUR_IN_SECONDS);
        if ($confirmed) {
            update_option('wpc_conflicts_checked_at', time(), false);
        }
        return true;
    }

    public function add_admin_hooks()
    {
        if (isset($this->int_option['admin_hooks']) && is_array($this->int_option['admin_hooks'])) {
            foreach ($this->int_option['admin_hooks'] as $class => $hooks) {
                $plugin_instance = new $class();
                if (!empty($hooks) && is_array($hooks)) {
                    $owned = function_exists('wpc_builder_file_clear_hooks') ? wpc_builder_file_clear_hooks() : [];
                    foreach ($hooks as $hook => $data) {
                        // A hook a builder fires after deleting its generated files has one owner,
                        // the hard purge in warm.php. This list is an option that init() rewrites
                        // only on some admin requests, so after an update it can still carry the
                        // soft listener an older version registered (rig, 2026-10-01: Beaver's
                        // clear ran that listener first and the hard purge found the request
                        // already marked cleared).
                        if (isset($owned[$hook])) {
                            continue;
                        }
                        $callback = [$plugin_instance, $data['callback']];
                        if ($hook === 'wps_ic_purge_all_cache') {
                            $callback = function (...$args) use ($callback) {
                                $result = $callback(...$args);
                                if (!empty($GLOBALS['wpc_settings_save_foreign_purge']) && !wpc_settings_save_operation_ok($result)) {
                                    $GLOBALS['wpc_settings_save_failed'] = true;
                                }
                            };
                        }
                        add_action($hook, $callback, $data['priority'], $data['args']);
                    }
                }
            }
        }
    }

    public function getConflicts()
    {
        return get_option('wps_ic_conflicts', []);
    }

    public function apply_frontend_filters()
    {
        if (isset($this->int_option['front_filters']) && is_array($this->int_option['front_filters'])) {
            foreach ($this->int_option['front_filters'] as $class => $hooks) {
                $plugin_instance = new $class();
                if (!empty($hooks) && is_array($hooks)) {
                    foreach ($hooks as $hook => $data) {
                        add_filter($hook, [$plugin_instance, $data['callback']], $data['priority'], $data['args']);
                    }
                }
            }
        }
    }

    public function apply_admin_filters()
    {
        if (isset($this->int_option['admin_filters']) && is_array($this->int_option['admin_filters'])) {
            foreach ($this->int_option['admin_filters'] as $class => $hooks) {
                $plugin_instance = new $class();
                if (!empty($hooks) && is_array($hooks)) {
                    foreach ($hooks as $hook => $data) {
                        add_filter($hook, [$plugin_instance, $data['callback']], $data['priority'], $data['args']);
                    }
                }
            }
        }
    }
}

<?php


class wps_ic_comms extends wps_ic
{

    const EXCLUDE_OPTIONS = ['wpc-excludes', 'wpc-inline', 'wpc-url-excludes'];

    const ACTIONS = [
        'change_setting', 'deactivate', 'test_connection', 'get_stats', 'save_excludes', 'get_excludes',
        'fetch_plugin_settings', 'media_compressed', 'remote_status', 'isActive', 'saveExcludes', 'getExcludes',
        'getGpsResult', 'resetTest', 'getCFOption', 'getCFCname', 'saveCFOption', 'deleteCFOption', 'getPurgeRules',
        'savePurgeRules', 'purgeAfterSave', 'getCacheCookies', 'getCacheQueryParams', 'saveCacheQueryParams',
        'importSettings', 'saveCacheCookies', 'getOptimizationStatus', 'saveSettings', 'save_mode', 'getSettings',
        'doctor', 'autoModeStatus', 'autoModeSet', 'autoModeRevert', 'linkSafeMode', 'optimizeStart',
        'optimizeStatus', 'scanFonts', 'removeFont', 'purgeFontCache', 'deactivatePlugin', 'reEnableCDN',
        'disableCDN', 'cnameAdd', 'cnameRetry', 'cnameRemove', 'settingsCheck'
    ];

    const AJAX_ACTION = 'wpc_comms';
    const AJAX_REPLAY_TTL = 600;
    const AJAX_BAD_LIMIT = 20;
    const AJAX_BAD_WINDOW = 600;
    const AJAX_BAN = 600;
    const AJAX_BANNED_BODY_MAX = 65536;
    const AJAX_BAD_OPTION = 'wpc_comms_ajax_bad';
    const AJAX_BAD_ROWS = 200;
    const AJAX_UNCOUNTED = ['replay', 'request', 'query', 'content_type'];

    public static $door = 'front';

    public function __construct()
    {
        add_action('wp_ajax_' . self::AJAX_ACTION, [$this, 'ajax_door']);
        add_action('wp_ajax_nopriv_' . self::AJAX_ACTION, [$this, 'ajax_door']);

        if (!is_admin()) {
            if ((!empty($_POST['apikey']) && !empty($_POST['comms_action'])) || (!empty($_GET['apikey']) && !empty($_GET['comms_action']))) {
                if (wpc_comms_action_named(self::request_pair()[1]) === 'getGpsResult') {
                    $this->start_comms();
                }
                add_action('send_headers', [$this, 'start_comms']);
            }
        }
    }


    public static function change_setting()
    {
        $settings = get_option(WPS_IC_SETTINGS);

        $setting_group = sanitize_text_field($_GET['group'] ?? '');
        $setting_key = sanitize_text_field($_GET['setting'] ?? '');
        $setting_value = sanitize_text_field($_GET['value'] ?? '');

        if ($setting_key === '' || wps_ic_users::isLocalOnlySetting($setting_group) || ($setting_group === '' && wps_ic_users::isLocalOnlySetting($setting_key))) {
            wp_send_json_error('refused');
        }

        if ($setting_key == 'cdn') {
            // First check if CDN Zone already exists
            $options = get_option(WPS_IC_OPTIONS);

            $request_params = [];
            $request_params['apiv3'] = 'true';
            $request_params['apikey'] = $options['api_key'];
            $request_params['action'] = 'cdn_check';
            $request_params['url'] = site_url();

            $params = ['method' => 'POST', 'timeout' => 30, 'redirection' => 3, 'sslverify' => wpc_service_sslverify(WPS_IC_APIURL), 'httpversion' => '1.0', 'blocking' => true, // TODO: Mozda true?
                'headers' => [], 'body' => $request_params, 'cookies' => []];

            // Send call to API
            $call = wp_remote_post(WPS_IC_APIURL, $params);
        }

        if (isset($setting_group) && $setting_group != '') {
            $settings[$setting_group][$setting_key] = $setting_value;
        } else {
            $settings[$setting_key] = $setting_value;
        }

        if ((string) ($_GET['by'] ?? ($_POST['by'] ?? '')) === 'crit' && $setting_group === 'critical' && $setting_key === 'css' && function_exists('wpc_settings_written_as')) {
            wpc_settings_written_as('crit', function () use ($settings) {
                update_option(WPS_IC_SETTINGS, $settings);
            });
        } else {
            $write = function () use ($settings) {
                update_option(WPS_IC_SETTINGS, $settings);
            };
            function_exists('wpc_settings_submitted_as') ? wpc_settings_submitted_as([$setting_group !== '' ? $setting_group . '.' . $setting_key : $setting_key], $write) : $write();
        }

        wp_send_json_success();
    }


    public static function deactivate()
    {
        $settings = get_option(WPS_IC_SETTINGS);
        $settings['hide_compress'] = 0;
        update_option(WPS_IC_SETTINGS, $settings);

        if (function_exists('wpc_record_key_removal')) {
            wpc_record_key_removal('portal-deactivate');
        }
        $options = get_option(WPS_IC_OPTIONS);
        $options['api_key'] = '';
        $options['response_key'] = '';
        update_option(WPS_IC_OPTIONS, $options);

        delete_option('wps_ic_gen_hp_url');

        wp_send_json_success();
    }


    public static function test_connection()
    {
        global $wpdb;

        if (!function_exists('download_url')) {
            require_once(ABSPATH . "wp-admin" . '/includes/image.php');
            require_once(ABSPATH . "wp-admin" . '/includes/file.php');
            require_once(ABSPATH . "wp-admin" . '/includes/media.php');
        }

        // Get attachment
        $attachments = $wpdb->get_results(
            $wpdb->prepare(
                "
        SELECT ID
        FROM {$wpdb->prefix}posts
        WHERE post_type = %s
          AND post_status = %s
          AND post_mime_type = %s
        ORDER BY post_date DESC
        LIMIT 1
        ",
                'attachment',
                'inherit',
                'image/jpeg'
            )
        );

        if ($attachments) {

            $attachment_Path = get_attached_file($attachments[0]->ID);
            $attachment_URL = wp_get_attachment_image_src($attachments[0]->ID, 'full');

            if (!empty($attachment_Path) && !empty($attachment_URL)) {
                global $wps_ic;

                $original_filesize = filesize($attachment_Path);

                $compressed = get_post_meta($attachments[0]->ID, 'wps_ic_compressed', true);
                if ($compressed == 'true') {
                    // Restore first
                    $file_name = basename($attachment_Path);
                    $file_path = str_replace($file_name, '', $attachment_Path);

                    // Find image source on site
                    $image = wp_get_attachment_image_src($attachments[0]->ID, 'full');
                    $file_name = basename($image[0]);

                    $call = wp_remote_get(WPS_IC_APIURL . '?get_restore=true&site=' . site_url('/') . '&attachment_id=' . $attachments[0]->ID . '&file_name=' . $file_name, ['timeout' => 25, 'sslverify' => false]);

                    $original_image = wp_remote_retrieve_body($call);
                    $original_image = json_decode($original_image, true);
                    $original_image = $original_image['data'];

                    if (wp_remote_retrieve_response_code($call) == 200) {
                        $body = wp_remote_retrieve_body($call);
                        $body = json_decode($body);

                        if ($body->success == 'true') {

                            $temp = download_url($body->data);

                            if (!is_wp_error($temp) && filesize($temp) > 0) {
                                clearstatcache();

                                // Remove file
                                if (class_exists('wps_ic_image_library')) {
                                    wps_ic_image_library::file_deleted($attachments[0]->ID, $file_path . $file_name, 'comms-restore');
                                }
                                unlink($file_path . $file_name);

                                // New file
                                $fp = @fopen($file_path . $file_name, 'w+');
                                if ($fp) {
                                    fclose($fp);
                                }

                                copy($temp, $file_path . $file_name);

                                $query = $wpdb->prepare("UPDATE " . $wpdb->prefix . "ic_compressed SET restored='1' WHERE attachment_ID=%d",$attachments[0]->ID);
                                $wpdb->query($query);

                                $attach_data = wp_generate_attachment_metadata($attachments[0]->ID, $attachment_Path);
                                wp_update_attachment_metadata($attachments[0]->ID, $attach_data);

                                // Delete compress data
                                delete_post_meta($attachments[0]->ID, 'wps_ic_started');
                                delete_post_meta($attachments[0]->ID, 'wps_ic_reset');
                                delete_post_meta($attachments[0]->ID, 'wps_ic_times');
                                delete_post_meta($attachments[0]->ID, 'wps_ic_compressed');
                                delete_post_meta($attachments[0]->ID, 'wps_ic_data');
                                delete_post_meta($attachments[0]->ID, 'wps_ic_cdn');
                                delete_post_meta($attachments[0]->ID, 'wps_ic_in_bulk');
                                delete_post_meta($attachments[0]->ID, 'wps_ic_compressing');
                                delete_post_meta($attachments[0]->ID, 'wps_ic_restoring');

                            }
                        }

                    }

                    // Set compressing
                    delete_post_meta($attachments[0]->ID, 'wps_ic_reset');
                    delete_post_meta($attachments[0]->ID, 'wps_ic_started');
                    delete_post_meta($attachments[0]->ID, 'wps_ic_restoring');
                    delete_post_meta($attachments[0]->ID, 'wps_ic_in_bulk');

                    $original_filesize = filesize($attachment_Path);

                }

                $wps_ic->compress->single_bulk_v2(['attachment_id' => $attachments[0]->ID]);

                $compressed_filesize = filesize($attachment_Path);

                wp_send_json_success(['original_size' => $original_filesize, 'compressed_size' => $compressed_filesize]);
            }
        } else {
            wp_send_json_error('no-images');
        }
    }


    public static function get_stats()
    {
        global $wpdb;

        if (empty($_GET['range'])) {
            $_GET['range'] = 'current_month';
        }

        $range = $_GET['range'];

        if ($range == 'current_month') {

            $month_start = strtotime('first day of this month', time());
            $month_end = strtotime('last day of this month', time());

            $start_date = date('Y-m-d', $month_start);
            $end_date = date('Y-m-d', $month_end);

            $stats = $wpdb->get_results($wpdb->prepare("SELECT COUNT(ID) AS count,
               created,
               original,
               compressed,
               saved
        FROM {$wpdb->prefix}ic_stats
        WHERE created >= %s
          AND created <= %s
        GROUP BY attachment_ID
        ORDER BY created DESC
        ", $start_date, $end_date));

        } elseif ($range == 'last_month') {

            $month_start = strtotime('first day of last month', time());
            $month_end = strtotime('last day of last month', time());

            $start_date = date('Y-m-d', $month_start);
            $end_date = date('Y-m-d', $month_end);

            $stats = $wpdb->get_results($wpdb->prepare("SELECT COUNT(ID) AS count,
               created,
               original,
               compressed,
               saved
        FROM {$wpdb->prefix}ic_stats
        WHERE created >= %s
          AND created <= %s
        GROUP BY attachment_ID
        ORDER BY created DESC", $start_date, $end_date));

        } elseif ($range == 'get_month') {

            $month = sanitize_text_field($_GET['month']);

            $month_start = strtotime('first day of this month', strtotime($month));
            $month_end = strtotime('last day of this month', strtotime($month));

            $start_date = date('Y-m-d', $month_start);
            $end_date = date('Y-m-d', $month_end);

            $stats = $wpdb->get_results($wpdb->prepare("SELECT COUNT(ID) AS count,
               created,
               original,
               compressed,
               saved
        FROM {$wpdb->prefix}ic_stats
        WHERE created >= %s
          AND created <= %s
        GROUP BY attachment_ID
        ORDER BY created DESC", $start_date, $end_date));

        } else {
            $stats = $wpdb->get_results("SELECT COUNT(ID) AS count,
           created,
           original,
           compressed,
           saved
    FROM {$wpdb->prefix}ic_stats
    GROUP BY attachment_ID
    ORDER BY created DESC");
        }

        $output = [];

        if ($stats) {
            foreach ($stats as $stat) {
                $output[$stat->created]['count'] += $stat->count;
                $output[$stat->created]['original'] += $stat->original;
                $output[$stat->created]['compressed'] += $stat->compressed;
                $output[$stat->created]['saved'] += $stat->saved;
            }
        } else {
            $output[date('Y-m-d', $month_start)]['count'] = 0;
            $output[date('Y-m-d', $month_start)]['original'] = 0;
            $output[date('Y-m-d', $month_start)]['compressed'] = 0;
            $output[date('Y-m-d', $month_start)]['saved'] = 0;
        }

        wp_send_json_success($output);
    }


    public static function save_excludes()
    {

        $form = $_POST['form'];
        $savedForm = [];
        parse_str($form, $savedForm);

        if (!empty($savedForm)) {
            foreach ($savedForm as $settingName => $settingData) {

                if (!in_array($settingName, self::EXCLUDE_OPTIONS, true)) {
                    wp_send_json_error('Forbidden.');
                }

                $option = get_option($settingName);
                if ($settingName === 'wpc-excludes') {
                    // One Delay JS exclude list: a `delay_js_v2` box saves into `delay_js_v3`.
                    $option = wpc_delay_excludes_fold($option);
                }
                if (!empty($settingData)) {
                    foreach ($settingData as $settingSubset => $settingValue) {
                        $settingValue = rtrim($settingValue, "\n");
                        $settingValue = explode("\n", $settingValue);
                        if ($settingName === 'wpc-excludes') {
                            $settingSubset = wpc_delay_excludes_key($settingSubset);
                        }
                        $option[$settingSubset] = $settingValue;
                    }
                }

                update_option($settingName, $option);
            }

            wp_send_json_success();
        }

        wp_send_json_error();
    }


    public static function get_excludes()
    {
        $name = isset($_GET['name']) && is_string($_GET['name']) ? $_GET['name'] : '';
        if (!in_array($name, self::EXCLUDE_OPTIONS, true)) {
            wp_send_json_error('Forbidden.');
        }
        $option = get_option($name);
        $subset = isset($_GET['subset']) && is_scalar($_GET['subset']) ? (string) $_GET['subset'] : '';
        if ($name === 'wpc-excludes') {
            $option = wpc_delay_excludes_fold($option);
            $subset = wpc_delay_excludes_key($subset);
        }
        $value = is_array($option) && isset($option[$subset]) ? $option[$subset] : '';

        if (empty($value)) {
            $value = '';
        } else {
            $value = implode("\n", (array) $value);
        }

        wp_send_json_success($value);
    }


    public static function fetch_plugin_settings()
    {
        global $wpdb, $wps_ic;

        wpc_close_output_buffers(false);
        ob_start();

        $wps_ic = new wps_ic();
        $output = [];

        if (is_multisite()) {
            $current_blog_id = get_current_blog_id();
            switch_to_blog($current_blog_id);
            $settings = get_option(WPS_IC_SETTINGS);
        } else {
            $settings = get_option(WPS_IC_SETTINGS);
        }

        if (!empty($settings)) {
            foreach ($settings as $key => $value) {
                $output['settings'][$key] = $value;
            }
        }

        $output['settings']['version'] = $wps_ic::$version;

        wp_send_json_success($output);
    }


    public static function media_compressed()
    {
        $imageID = sanitize_text_field($_GET['imageID']);
        $imageHash = sanitize_text_field($_GET['imageHash']);

    }


    public function remote_status()
    {
        $remote_action = get_option('ic_remote_action');
        if (!$remote_action || empty($remote_action)) {
            wp_send_json_success('empty');
        } else {
            wp_send_json_success($remote_action);
        }
    }


    public function isActive()
    {
        wp_send_json_success(parent::$version);
    }


    public function saveExcludes()
    {
        $options = get_option(WPS_IC_OPTIONS);
        $form = json_decode(stripslashes($_GET['form']), true);

        if (!self::authed_for(__FUNCTION__, $form)) {
            wp_send_json_error('bad-apikey', $form);
            wpc_comms_ajax_exit();
        }

        $form['groupName'] = sanitize_text_field($form['groupName']);

        if (!in_array($form['groupName'], ['wpc-excludes', 'wpc-inline', 'wpc-url-excludes'])) {
            wp_send_json_error('Forbidden.');
        }

        $option = get_option($form['groupName']);
        if ($form['groupName'] === 'wpc-excludes') {
            // THE AGENCY PORTAL'S DELAY BOX SENDS `delay_js_v2`. It is stored in the one list,
            // `delay_js_v3`, and a stored v2 copy is folded away first: two copies are why a
            // removal made here came back from the site's own box (acrystalglass.com, ticket 12056).
            $option = wpc_delay_excludes_fold($option);
            $form['settingName'] = wpc_delay_excludes_key((string) $form['settingName']);
        }

        $excludedList = rtrim($form['value'], "\n");
        $excludedList = explode("\n", $excludedList);
        $excludedList = array_values(array_filter(array_map('trim', $excludedList)));

        $form['default_enabled'] = !empty($form['default_enabled']) ? sanitize_text_field($form['default_enabled']) : '0';
        $form['exclude_themes'] = !empty($form['exclude_themes']) ? sanitize_text_field($form['exclude_themes']) : '0';
        $form['exclude_plugins'] = !empty($form['exclude_plugins']) ? sanitize_text_field($form['exclude_plugins']) : '0';
        $form['exclude_wp'] = !empty($form['exclude_wp']) ? sanitize_text_field($form['exclude_wp']) : '0';
        $form['exclude_third'] = !empty($form['exclude_third']) ? sanitize_text_field($form['exclude_third']) : '0';


        $option[$form['settingName']] = $excludedList;
        $option[$form['settingName'] . '_default_excludes_disabled'] = $form['default_enabled'];
        $option[$form['settingName'] . '_exclude_themes'] = $form['exclude_themes'];
        $option[$form['settingName'] . '_exclude_plugins'] = $form['exclude_plugins'];
        $option[$form['settingName'] . '_exclude_wp'] = $form['exclude_wp'];
        $option[$form['settingName'] . '_exclude_third'] = $form['exclude_third'];
        update_option($form['groupName'], $option);

        if (!empty($form['min_mobile_width']) && $form['min_mobile_width'] !== 'false') {
            update_option('wpc-min-mobile-width', sanitize_text_field($form['min_mobile_width']));
        }

        wp_send_json_success();
    }


    public function getExcludes()
    {
        $options = get_option(WPS_IC_OPTIONS);
        $form = json_decode(stripslashes($_GET['form']), true);

        if (!self::authed_for(__FUNCTION__, $form)) {
            wp_send_json_error('bad-apikey');
            wpc_comms_ajax_exit();
        }

        $group_name = sanitize_text_field($form['groupName']);
        $setting_name = sanitize_text_field($form['settingName']);

        if (!in_array($group_name, ['wpc-excludes', 'wpc-inline', 'wpc-url-excludes'])) {
            wp_send_json_error('Forbidden.');
        }

        $option = get_option($group_name);
        if ($group_name === 'wpc-excludes') {
            // The portal box shows the one Delay JS list, the same entries the site's box shows.
            $option = wpc_delay_excludes_fold($option);
            $setting_name = wpc_delay_excludes_key($setting_name);
        }
        $value = !empty($option[$setting_name]) ? $option[$setting_name] : [];
        $default_excludes = isset($option[$setting_name . '_default_excludes_disabled']) ? $option[$setting_name . '_default_excludes_disabled'] : '';
        $exclude_themes   = isset($option[$setting_name . '_exclude_themes'])   ? $option[$setting_name . '_exclude_themes']   : '';
        $exclude_plugins  = isset($option[$setting_name . '_exclude_plugins'])  ? $option[$setting_name . '_exclude_plugins']  : '';
        $exclude_wp       = isset($option[$setting_name . '_exclude_wp'])       ? $option[$setting_name . '_exclude_wp']       : '';
        $exclude_third    = isset($option[$setting_name . '_exclude_third'])    ? $option[$setting_name . '_exclude_third']    : '';
        $min_mobile_width = get_option('wpc-min-mobile-width');

        if (empty($value)) {
            $value = '';
        } else {
            $value = implode("\n", $value);
        }

        wp_send_json_success([
            'value'           => $value,
            'default_excludes' => $default_excludes,
            'exclude_themes'  => $exclude_themes,
            'exclude_plugins' => $exclude_plugins,
            'exclude_wp'      => $exclude_wp,
            'exclude_third'   => $exclude_third,
            'min_mobile_width' => $min_mobile_width,
        ]);
    }


    public function getGpsResult()
    {
        self::sendGpsRunState();
    }


    /**
     * The speed-test run state, the one answer both pollers get (the agency relay through
     * getGpsResult, the site's own admin through wps_ic_ajax::wps_fetchInitialTest):
     *   done    ['success' => true, 'data' => <WPS_IC_LITE_GPS>]
     *   running ['success' => false, 'data' => 'not-done', 'state' => 'running', 'retry_after' => 30]
     *   failed  ['success' => false, 'data' => 'failed', 'state' => 'failed', 'reason' => dispatch-failed|run-lost|window-closed]
     *   idle    ['success' => false, 'data' => 'idle', 'state' => 'idle']
     * Both pollers used to get `not-done` in every state but done, so a run that never finished
     * was polled forever: ecotechie.io (ticket 12241, 14 Oct) had the portal's poll every 10 s,
     * each one booting WordPress and each one answered 499, until the box sat at 100 % CPU.
     * A pollable answer has to be able to say "stop".
     *
     * A run reads running for at most 10 minutes after its dispatch (wpc_psi_dispatched_at).
     * While running, the answer first collects the result itself (at most once every 30 s, only
     * for a dispatch at least 60 s old): the result was only ever pulled by WP-cron or an admin
     * visit, so on a site whose cron never runs it never landed and the poll never ended.
     */
    public static function gpsRunState()
    {
        $state = self::gpsRunStateNow();
        if (($state['state'] ?? '') === 'running' && self::gpsPullDue()) {
            self::gpsPullResult();
            $state = self::gpsRunStateNow();
        }
        if (($state['state'] ?? '') === 'failed') {
            self::gpsFailedReceipt($state['reason']);
        }
        return $state;
    }


    /** Send gpsRunState() as the HTTP answer: never cached, Retry-After on a running answer. */
    public static function sendGpsRunState()
    {
        $state = self::gpsRunState();
        // Loaded by wp-includes/functions.php long before send_headers and admin-ajax, so both
        // pollers' ends have it; its Cache-Control carries no-store and max-age=0.
        nocache_headers();
        if (($state['state'] ?? '') === 'running') {
            wpc_send_header('Retry-After: ' . (int) $state['retry_after']);
        }
        if (!empty($state['success'])) {
            wp_send_json_success($state['data']);
        }
        wp_send_json($state);
    }


    /** The state as stored right now, without collecting anything. */
    private static function gpsRunStateNow()
    {
        $gps = get_option(WPS_IC_LITE_GPS);
        if (!empty($gps) && !empty($gps['result'])) {
            return ['success' => true, 'data' => $gps];
        }
        $uuid = (string) get_transient('wpc_psi_uuid');
        if ($uuid !== '') {
            $dispatchedAt = (int) get_transient('wpc_psi_dispatched_at');
            if ($dispatchedAt <= 0) {
                // A uuid with no dispatch time (sent by an older build, or the stamp lost by the
                // object cache) would read running until the uuid expires and never be pulled:
                // its clock starts at the first poll that sees it.
                $dispatchedAt = time();
                set_transient('wpc_psi_dispatched_at', $dispatchedAt, 30 * MINUTE_IN_SECONDS);
            }
            if (time() - $dispatchedAt >= 10 * MINUTE_IN_SECONDS) {
                return ['success' => false, 'data' => 'failed', 'state' => 'failed', 'reason' => 'window-closed'];
            }
            return ['success' => false, 'data' => 'not-done', 'state' => 'running', 'retry_after' => 30];
        }
        $due = (int) get_option('wpc_psi_due_at');
        $late = time() - $due;
        if ($due > 0 && $late <= 3600) {
            if ($late <= wpc_psi_poll_window()) {
                return ['success' => false, 'data' => 'not-done', 'state' => 'running', 'retry_after' => 30];
            }
            return ['success' => false, 'data' => 'failed', 'state' => 'failed', 'reason' => 'window-closed'];
        }
        if (get_transient(WPS_IC_JOB_TRANSIENT) === 'failed') {
            return ['success' => false, 'data' => 'failed', 'state' => 'failed', 'reason' => 'dispatch-failed'];
        }
        if (get_transient('wpc_initial_test')) {
            return ['success' => false, 'data' => 'failed', 'state' => 'failed', 'reason' => 'run-lost'];
        }
        return ['success' => false, 'data' => 'idle', 'state' => 'idle'];
    }


    /**
     * Whether this answer may collect the result itself: the dispatch is at least 60 s old (the
     * first run took ~70 s) and no answer collected in the last 30 s. The stamp is a time value
     * compared here, not a transient left to expire, so a stalled object cache cannot unthrottle it.
     */
    private static function gpsPullDue()
    {
        $dispatchedAt = (int) get_transient('wpc_psi_dispatched_at');
        if ($dispatchedAt <= 0 || time() - $dispatchedAt < 60) {
            return false;
        }
        $pulledAt = (int) get_transient('wpc_gps_pull_at');
        return $pulledAt <= 0 || time() - $pulledAt >= 30;
    }


    /** One get-results read through saveBenchmark(), the one reader, keyed as wpc_first_run_psi_now() keys it. */
    private static function gpsPullResult()
    {
        set_transient('wpc_gps_pull_at', time(), 10 * MINUTE_IN_SECONDS);
        if (!class_exists('wps_criticalCss')) {
            include_once WPS_IC_DIR . 'addons/criticalCss/criticalCss-v2.php';
        }
        if (!class_exists('wps_criticalCss')) {
            return;
        }
        $key = wpc_home_page_key();
        if ($key === '') {
            return;
        }
        try {
            (new wps_criticalCss())->saveBenchmark($key, (string) get_transient('wpc_psi_uuid'));
        } catch (\Throwable $e) {
            // A transport error leaves the state as it was: the next due answer tries again.
        }
    }


    /** `gps-run-failed {reason}` once per run, not once per poll (a poll is a request). */
    private static function gpsFailedReceipt($reason)
    {
        $run = (string) get_transient(WPS_IC_JOB_TRANSIENT);
        $marker = $reason . ':' . ($run !== '' ? $run : (string) get_transient('wpc_initial_test'));
        if ((string) get_transient('wpc_gps_failed_logged') === $marker) {
            return;
        }
        set_transient('wpc_gps_failed_logged', $marker, DAY_IN_SECONDS);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('gps-run-failed', '', '', ['reason' => $reason]);
        }
    }


    public function resetTest()
    {
        // If a test is already in progress, don't start another one
        if ((self::gpsRunStateNow()['state'] ?? '') === 'running' || get_transient('wpc_test_running')) {
            wp_send_json_success('already-running');
        }

        // Purge homepage HTML cache (same as reset button on user site)
        $url = home_url();
        $url_key_class = new wps_ic_url_key();
        $url_key = $url_key_class->setup($url);
        $cache = new wps_ic_cache_integrations();
        $cache::purgeCacheFiles($url_key);

        // Clear home test entry from WPS_IC_TESTS
        $tests = get_option(WPS_IC_TESTS);
        unset($tests['home']);
        update_option(WPS_IC_TESTS, $tests);


        $history = get_option(WPS_IC_LITE_GPS_HISTORY);
        if (empty($history)) {
            $history = [];
        }
        $history[time()] = get_option(WPS_IC_LITE_GPS);
        update_option(WPS_IC_LITE_GPS_HISTORY, $history);

        // Clear current results and flags
        delete_transient('wpc_test_running');
        delete_option(WPS_IC_LITE_GPS);
        delete_option(WPC_WARMUP_LOG_SETTING);

        // Mark test as running
        set_transient('wpc_initial_test', 'running', 5 * 60);

        // Kick off the PageSpeed run under a uuid the poll reads (wpc_psi_dispatch explains why).
        // The previous run's uuid and dispatch time go first, so a failed dispatch cannot leave
        // the poll reading the old run as running.
        delete_transient('wpc_psi_uuid');
        delete_transient('wpc_psi_dispatched_at');
        $psiUuid = wpc_psi_dispatch(true);
        set_transient(WPS_IC_JOB_TRANSIENT, $psiUuid !== '' ? $psiUuid : 'failed', 60 * 10);
        if ($psiUuid !== '') {
            wp_send_json(['success' => true, 'data' => 'started', 'uuid' => $psiUuid]);
        }

        wp_send_json_error();
    }


    public function getCFOption()
    {
        wp_send_json_success(self::cf_without_token(get_option(WPS_IC_CF)));
    }

    /** The Cloudflare connection as the portal may see it: everything but the API token. */
    public static function cf_without_token($cf)
    {
        if (!is_array($cf)) {
            return [];
        }
        unset($cf['token']);
        return $cf;
    }

    public function getCFCname()
    {
        $cname = get_option(WPS_IC_CF_CNAME);
        wp_send_json_success($cname ?: '');
    }

    public function saveCFOption()
    {
        $form = json_decode(stripslashes($_GET['form'] ?? '{}'), true);
        if (!is_array($form) || (!empty($form['cf']) && !is_array($form['cf']))) {
            wp_send_json_error('invalid-payload');
        }
        if (!empty($form['cf'])) {
            $incoming_zone  = $form['cf']['zone'] ?? '';
            $incoming_token = $form['cf']['token'] ?? '';
            if (!is_string($incoming_zone) || !is_string($incoming_token)) {
                wp_send_json_error('invalid-payload');
            }
            $current_cf   = get_option(WPS_IC_CF);
            $current_zone = is_array($current_cf) ? (string) ($current_cf['zone'] ?? '') : '';
            if (trim($incoming_zone) !== '' && trim($incoming_zone) !== $current_zone && trim($incoming_token) === '') {
                wp_send_json_error('zone-change-needs-token');
            }
        }
        // Rule: the relay never erases the Cloudflare token. The portal does not hold it
        // (getSettings stopped sending it in 7.24.22), so its Refresh and Connect relay a cf array
        // with an empty token; writing that erased the site's token and every later Cloudflare
        // call failed. An empty token keeps the stored one.
        if (!empty($form['cf'])) {
            $relayed_cf = $form['cf'];
            if (is_array($relayed_cf) && trim((string) ($relayed_cf['token'] ?? '')) === '') {
                $stored_cf    = get_option(WPS_IC_CF);
                $stored_token = is_array($stored_cf) ? (string) ($stored_cf['token'] ?? '') : '';
                $relayed_cf['token'] = $stored_token;
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('cf-relay-token-empty', '', '', ['kept' => $stored_token !== '' ? 1 : 0]);
                }
            }
            if (is_array($relayed_cf) && isset($relayed_cf['settings']) && is_array($relayed_cf['settings'])
                && array_key_exists('edge-cache', $relayed_cf['settings']) && class_exists('wps_ic_cf_rules')) {
                $stored_cf   = isset($stored_cf) ? $stored_cf : get_option(WPS_IC_CF);
                $stored_edge = is_array($stored_cf) && isset($stored_cf['settings']['edge-cache']) ? $stored_cf['settings']['edge-cache'] : 'home';
                $relayed_cf['settings']['edge-cache'] = wps_ic_cf_rules::edge_mode_saved($relayed_cf['settings']['edge-cache'], $stored_edge);
            }
            update_option(WPS_IC_CF, wpc_cf_option_keep_settings($relayed_cf, isset($stored_cf) ? $stored_cf : get_option(WPS_IC_CF)));
        }
        if (!empty($form['cname'])) {
            wpc_cf_cname_persist($form['cname'], 'portal-relay');
        }
        if (isset($form['settings_cf'])) {
            $settings = get_option(WPS_IC_SETTINGS);
            $settings['cf'] = $form['settings_cf'];
            update_option(WPS_IC_SETTINGS, $settings);
        }
        wp_send_json_success();
    }

    public function deleteCFOption()
    {
        $stored_cf = get_option(WPS_IC_CF);
        $token     = is_array($stored_cf) ? (string) ($stored_cf['token'] ?? '') : '';
        $zone      = is_array($stored_cf) ? (string) ($stored_cf['zone'] ?? '') : '';
        $cnameHost = defined('WPS_IC_CF_CNAME') ? trim((string) get_option(WPS_IC_CF_CNAME)) : '';

        delete_option(WPS_IC_CF);
        delete_transient('wpc_cdn_backup');

        if (!class_exists('WPC_CloudflareAPI') && defined('WPS_IC_DIR') && is_file(WPS_IC_DIR . 'addons/cf-sdk/cf-sdk.php')) {
            include_once WPS_IC_DIR . 'addons/cf-sdk/cf-sdk.php';
        }
        if (class_exists('WPC_CloudflareAPI')) {
            $teardown = WPC_CloudflareAPI::teardownOwned($token, $zone, $cnameHost);
        } else {
            $teardown = ['steps' => ['waf_rules' => ['status' => 'skipped'], 'renderer_access' => ['status' => 'skipped'], 'ip_whitelist' => ['status' => 'skipped']], 'dns_kept' => $cnameHost];
        }
        wp_send_json_success(['remote' => $teardown['steps'], 'dns_kept' => $teardown['dns_kept'], 'host_exempt_kept' => !empty($teardown['host_exempt_kept'])]);
    }

    public function getPurgeRules()
    {
        $purge_rules = get_option('wps_ic_purge_rules');
        if (empty($purge_rules)) {
            $options = new wps_ic_options();
            $purge_rules = $options->get_preset('purge_rules');
        }
        wp_send_json_success($purge_rules ?: []);
    }

    public function savePurgeRules()
    {
        $form = json_decode(stripslashes($_GET['form'] ?? '{}'), true);
        $purge_rules = get_option('wps_ic_purge_rules', []);
        if (!empty($form['post-publish'])) {
            $purge_rules['post-publish'] = $form['post-publish'];
        }
        if (isset($form['hooks'])) {
            $purge_rules['hooks'] = $form['hooks'];
        }
        if (isset($form['scheduled'])) {
            $purge_rules['scheduled'] = $form['scheduled'];
        }
        update_option('wps_ic_purge_rules', $purge_rules, false);
        wp_send_json_success();
    }

    public function purgeAfterSave()
    {
        $form = json_decode(stripslashes($_POST['form'] ?? $_GET['form'] ?? '{}'), true);
        wpc_settings_save_legacy_reply((array) ($form['changed_keys'] ?? []));
    }

    public function getCacheCookies()
    {
        $cookies_setting = get_option('wps_ic_cache_cookies');
        if ($cookies_setting === false) {
            $options = new wps_ic_options();
            $cookies_setting = $options->get_preset('cache_cookies');
        }
        wp_send_json_success($cookies_setting ?: []);
    }

    /**
     * comms_action=getCacheQueryParams — hands the agency portal this site's query-parameter
     * lists (`params` vary the cache, `exclude_params` are stripped from the key) so the
     * "Cache by Query Parameter" popup can be filled in from the portal.
     */
    public function getCacheQueryParams()
    {
        $query_params_setting = get_option('wps_ic_cache_query_params', []);
        wp_send_json_success(is_array($query_params_setting) ? $query_params_setting : []);
    }

    /**
     * comms_action=saveCacheQueryParams — stores the lists the portal pushed. Each key is written
     * only when the portal sent it, so a relay that carries one list cannot blank the other.
     */
    public function saveCacheQueryParams()
    {
        $form                 = json_decode(stripslashes($_GET['form'] ?? '{}'), true);
        $query_params_setting = get_option('wps_ic_cache_query_params', []);
        $query_params_setting = is_array($query_params_setting) ? $query_params_setting : [];
        if (isset($form['params'])) {
            $query_params_setting['params'] = $form['params'];
        }
        if (isset($form['exclude_params'])) {
            $query_params_setting['exclude_params'] = $form['exclude_params'];
        }
        update_option('wps_ic_cache_query_params', $query_params_setting);

        // The drop-in reads the baked constants, so the lists only take effect once it is re-baked.
        $settings = get_option(WPS_IC_SETTINGS);
        if (!empty($settings['cache']['advanced']) && $settings['cache']['advanced'] == '1') {
            if (!class_exists('wps_ic_htaccess')) {
                include_once WPS_IC_DIR . 'classes/htaccess.class.php';
            }
            $htaccess = new wps_ic_htaccess();
            $htaccess->setAdvancedCache();
        }

        $cache = new wps_ic_cache_integrations();
        $cache::purgeAll(false, true, false, false, true);

        wp_send_json_success();
    }

    public function importSettings()
    {
        $form = json_decode(stripslashes($_GET['form'] ?? '{}'), true);

        if (!wpc_import_groups_ok($form)) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('import-refused', '', '', ['door' => 'comms']);
            }
            wp_send_json_error('invalid-import');
        }

        $options_class = new wps_ic_options();

        if (isset($form['settings'])) {
            $settings = $options_class->setMissingSettings(wps_ic_users::keepLocalOnlySettings($form['settings'], get_option(WPS_IC_SETTINGS)));
            update_option(WPS_IC_SETTINGS, $settings);
        }

        if (isset($form['excludes'])) {
            // An export from an older site carries two Delay JS lists; store the one.
            update_option('wpc-excludes', wpc_delay_excludes_fold(wpc_excludes_shape($form['excludes'])));
        }

        $url_excludes = wpc_url_excludes_import($form['url_excludes'] ?? null);
        if ($url_excludes !== null) {
            update_option('wpc-url-excludes', $url_excludes);
        }

        if (isset($form['cache'])) {
            update_option('wps_ic_purge_rules', $form['cache'], false);
        }

        if (isset($form['cache_cookies'])) {
            update_option('wps_ic_cache_cookies', $form['cache_cookies']);
        }

        $query_params = wpc_cache_query_params_import($form['cache_query_params'] ?? null);
        if ($query_params !== null) {
            update_option('wps_ic_cache_query_params', $query_params);
        }

        // Same rebuild as the site's own import: the drop-in carries these lists baked in.
        if (isset($form['cache_cookies']) || $query_params !== null) {
            wpc_rebake_advanced_cache_if_on();
        }

        $cache = new wps_ic_cache_integrations();

        // The same call the site's own import makes.
        $cache::invalidateCritical('all', 'settings-import', 'stale');

        $cache::purgeAll(false, true, false, false, true);

        wp_send_json_success(['msg' => 'Settings imported successfully']);
    }

    public function saveCacheCookies()
    {
        $form            = json_decode(stripslashes($_GET['form'] ?? '{}'), true);
        $cookies_setting = get_option('wps_ic_cache_cookies', []);
        if (isset($form['cookies'])) {
            $cookies_setting['cookies'] = $form['cookies'];
        }
        if (isset($form['exclude_cookies'])) {
            $cookies_setting['exclude_cookies'] = $form['exclude_cookies'];
        }
        update_option('wps_ic_cache_cookies', $cookies_setting);
        wp_send_json_success();
    }

    public function getOptimizationStatus()
    {
        $warmup_class = new wps_ic_preload_warmup();
        $pages  = $warmup_class->getPagesToOptimize();
        $status = $warmup_class->get_optimization_status();
        $response = [
            'optimizationStatus' => $status,
            'optimized'          => ($pages['total'] ?? 0) - ($pages['unoptimized'] ?? 0),
            'total'              => $pages['total'] ?? 0,
            'connectivity'       => true,
        ];
        wp_send_json_success($response);
    }


    public function saveSettings()
    {
        if (empty($_POST['form'])) {
            $form = json_decode(stripslashes($_GET['form']), true);
        } else {
            $form = json_decode(stripslashes($_POST['form']), true);
        }

        if (!self::authed_for(__FUNCTION__, $form)) {
            wp_send_json_error(['msg' => 'bad-apikey']);
            wpc_comms_ajax_exit();
        }

        if (!empty($form['save_check'])) {
            wpc_settings_save_rearm(true);
            wpc_settings_save_reply();
        }

        if (!wpc_settings_save_begin()) {
            wp_send_json_error();
        }
        try {
            $before = $settings = (array) get_option(WPS_IC_SETTINGS);

            if (isset($form['options']) && is_array($form['options'])) {
                foreach (array_keys($form['options']) as $key) {
                    if (wps_ic_users::isLocalOnlySetting($key)) {
                        unset($form['options'][$key]);
                    }
                }
            }

            $serveSubmitted = (isset($form['options']['serve']) && is_array($form['options']['serve'])) ? $form['options']['serve'] : [];
            $submittedKeys = [];
            if (isset($form['options']) && is_array($form['options'])) {
                foreach ($form['options'] as $key => $value) {
                    if (is_array($value)) {
                        foreach (array_keys($value) as $k) {
                            $submittedKeys[] = $key . '.' . $k;
                        }
                    } else {
                        $submittedKeys[] = (string) $key;
                    }
                }
            }

            if (!empty($settings)) {
                foreach ($settings as $key => $value) {
                    if (isset($form['options'][$key])) {
                        if (!is_array($value)) {
                            $settings[$key] = $form['options'][$key];
                            unset($form['options'][$key]);
                        } else {
                            foreach ($value as $k => $v) {
                                if (isset($form['options'][$key][$k])) {
                                    $settings[$key][$k] = $form['options'][$key][$k];
                                    unset($form['options'][$key][$k]);
                                }
                            }
                            unset($form['options'][$key]);
                        }
                    }
                }
            }


            if (!empty($form['options'])) {
                foreach ($form['options'] as $key => $value) {
                    if (!is_array($value)) {
                        $settings[$key] = $value;
                    } else {
                        foreach ($value as $k => $v) {
                            $settings[$key][$k] = $form['options'][$key][$k];
                        }
                    }

                }
            }


            if (isset($serveSubmitted['jpg']) && class_exists('WPC_Negotiated_Delivery')) {
                $formatsApart = false;
                foreach (['png', 'gif', 'svg'] as $_k) {
                    if (isset($serveSubmitted[$_k]) && (string) $serveSubmitted[$_k] !== (string) $serveSubmitted['jpg']) {
                        $formatsApart = true;
                    }
                }
                if ($formatsApart) {
                    $settings['serve_formats_split'] = '1';
                } else {
                    $settings = WPC_Negotiated_Delivery::mirror_images_master($settings);
                }
            }

            $cdnEnabled = WPC_Negotiated_Delivery::image_lane_on($settings) ? '1' : '0';
            if (!$cdnEnabled && !empty($settings['css'])   && $settings['css']   == '1') $cdnEnabled = '1';
            if (!$cdnEnabled && !empty($settings['js'])    && $settings['js']    == '1') $cdnEnabled = '1';
            if (!$cdnEnabled && !empty($settings['fonts']) && $settings['fonts'] == '1') $cdnEnabled = '1';
            $settings['live-cdn'] = $cdnEnabled;

            $cfChanged = !empty($form['cf_settings']) && wpc_settings_save_cf_changes($form['cf_settings']);
            $write = function () use ($settings) {
                update_option(WPS_IC_SETTINGS, $settings);
            };
            function_exists('wpc_settings_submitted_as') ? wpc_settings_submitted_as($submittedKeys, $write) : $write();

            // The negotiation block follows the settings the portal just saved (the opt-out for the
            // private negotiated body rides this row), not the next admin page load on the site.
            if (!class_exists('wps_ic_htaccess')) {
                include_once WPS_IC_DIR . 'classes/htaccess.class.php';
            }
            (new wps_ic_htaccess())->syncWebpReplace($settings);

            if (empty($before['modern_image_delivery']) && !empty($settings['modern_image_delivery'])) {
                wpc_settings_save_queue('modern-reset');
            }

            wpc_delivery_config_version_flip();
            wpc_settings_save_effects($before, [], false, $cfChanged);
        } finally {
            wpc_settings_save_end();
        }
        wpc_settings_save_reply();
    }

    private static function mode_applied($preset, $settings)
    {
        $inline = get_option('wpc-inline');
        $excludes = get_option('wpc-excludes');
        $stored = get_option(WPS_IC_SETTINGS);
        if (!is_array($stored) || serialize($stored) !== serialize($settings)
            || get_option(WPS_IC_PRESET) !== $preset
            || !is_array($inline) || !isset($inline['inline_js']) || $inline['inline_js'] !== explode(',', 'jquery.min,adaptive,jquery-migrate,wp-includes')
            || !is_array($excludes) || !isset($excludes['delay_js']) || $excludes['delay_js'] !== []) {
            return false;
        }
        $dropin = wpc_advanced_cache_dropin_state();
        if (!class_exists('wps_ic_htaccess')) {
            include_once WPS_IC_DIR . 'classes/htaccess.class.php';
        }
        $htaccess = new wps_ic_htaccess();
        if ($preset == 'safe') {
            return in_array($dropin, ['absent', 'empty'], true) && !$htaccess->wpCacheWouldChange(false);
        }
        if (!empty($settings['cache']['advanced'])) {
            return function_exists('wpc_page_cache_blocked') && wpc_page_cache_blocked()
                || (in_array($dropin, ['ours', 'foreign'], true) && !$htaccess->wpCacheWouldChange(true));
        }
        return true;
    }

    public function save_mode()
    {
        $form = json_decode(stripslashes($_POST['form'] ?? $_GET['form'] ?? '{}'), true);
        if (!self::authed_for(__FUNCTION__, $form)) {
            wp_send_json_error('bad-apikey');
            wpc_comms_ajax_exit();
        }

        $preset = $form['mode'];
        $cdn = $form['cdn'];
        $options_class = new wps_ic_options();
        $settings = $options_class->get_preset($preset);

        if ($cdn == 'true') {
            $settings['live-cdn'] = '1';
            $settings['serve'] = ['jpg' => '1', 'png' => '1', 'gif' => '1', 'svg' => '1', 'css' => '1', 'js' => '1', 'fonts' => '0'];
            $settings['css'] = 1;
            $settings['js'] = 1;
            $settings['fonts'] = 0;
            $settings['generate_adaptive'] = 1;
            $settings['generate_webp'] = 1;


            $settings['picture_webp'] = 1;
            $settings['picture_avif'] = 1;
            $settings['wpc_nextgen'] = 'auto';
            $settings['retina'] = 1;
        } else {
            $settings['live-cdn'] = '0';
            $settings['serve'] = ['jpg' => '0', 'png' => '0', 'gif' => '0', 'svg' => '0', 'css' => '0', 'js' => '0', 'fonts' => '0'];
            $settings['css'] = 0;
            $settings['js'] = 0;
            $settings['fonts'] = 0;
            $settings['generate_adaptive'] = 0;
            $settings['generate_webp'] = 0;
            $settings['retina'] = 0;
        }


        if (function_exists('wpc_drop_preset_advanced_cache_if_foreign')) {
            $settings = wpc_drop_preset_advanced_cache_if_foreign($settings);
        }

        if (self::mode_applied($preset, $settings)) {
            wpc_settings_save_rearm(true);
            wpc_settings_save_reply();
        }
        if (!wpc_settings_save_begin()) {
            wp_send_json_error();
        }
        try {
            $before = (array) get_option(WPS_IC_SETTINGS);
            $wpc_excludes = get_option('wpc-inline');
            $wpc_excludes['inline_js'] = explode(',', "jquery.min,adaptive,jquery-migrate,wp-includes");
            update_option('wpc-inline', $wpc_excludes);

            $wpc_excludes = get_option('wpc-excludes');
            $wpc_excludes['delay_js'] = [];
            update_option('wpc-excludes', $wpc_excludes);

            update_option(WPS_IC_SETTINGS, $settings);
            update_option(WPS_IC_PRESET, $preset);

            // Remove generateCriticalCSS Options
            delete_option('wps_ic_gen_hp_url');

            if (!class_exists('wps_ic_htaccess')) {
                include_once WPS_IC_DIR . 'classes/htaccess.class.php';
            }

            $htaccess = new wps_ic_htaccess();

            if ($preset == 'safe') {
                // Setup Advanced Caching
                $htaccess->removeHtaccessRules();
                $htaccess->removeAdvancedCache();
                $htaccess->setWPCache(false);
            } elseif (!empty($settings['cache']['advanced'])) {
                // Setup Advanced Caching
                // Add WP_CACHE to wp-config.php
                $htaccess->setWPCache(true);
                $htaccess->setAdvancedCache();
            }

            wpc_settings_save_effects($before, [], true);
        } finally {
            wpc_settings_save_end();
        }
        wpc_settings_save_reply();
    }


    private static function critical_off_by($settings)
    {
        if (function_exists('wpc_settings_crit_on') && wpc_settings_crit_on($settings)) {
            return '';
        }
        if ((string) get_option('wpc_link_safe_mode', '') === '1') {
            return 'safe-mode';
        }
        $caps = get_option('wpc_caps', []);
        if (is_array($caps) && empty($caps['un']) && isset($caps['caps']['css']) && (string) $caps['caps']['css'] === '0') {
            return 'account-package';
        }
        return '';
    }

    public function getSettings()
    {
        $options = get_option(WPS_IC_SETTINGS);
        $options['live-cdn'] = '0';

        if (class_exists('WPC_Negotiated_Delivery', false)) {
            if (WPC_Negotiated_Delivery::serve_lane_on($options)) {
                $options['live-cdn'] = '1';
            }
        } elseif (isset($options['serve'])) {
            foreach ($options['serve'] as $file => $status) {
                if (!empty($options['serve'][$file]) && $options['serve'][$file] == '1') {
                    $options['live-cdn'] = '1';
                    break;
                }
            }
        }

        // The portal's Delay JS popup reads `excludes['delay_js_v2']` from this answer. It gets the
        // one list under both names (the v2 name is a view, never stored), so the portal box and
        // the site's box show the same entries without a portal change.
        $excludes = wpc_delay_excludes_fold(get_option('wpc-excludes'));
        if (is_array($excludes)) {
            $excludes['delay_js_v3'] = isset($excludes['delay_js_v3']) && is_array($excludes['delay_js_v3']) ? $excludes['delay_js_v3'] : [];
            $excludes['delay_js_v2'] = $excludes['delay_js_v3'];
        }
        $inlines = get_option('wpc-inline');
        $url_excludes = get_option('wpc-url-excludes');
        $mode = get_option(WPS_IC_PRESET);
        $allow_live = get_option('wps_ic_allow_live', false);
        $gps = get_option(WPS_IC_LITE_GPS);
        $tests = get_option(WPS_IC_TESTS);
        $plugin_options = get_option(WPS_IC_OPTIONS);
        $plan_version = $plugin_options['version'] ?? '';
        $fonts_map = get_option(WPS_IC_FONTS_MAP);

        $cf = self::cf_without_token(get_option(WPS_IC_CF));
        $cf_cname = get_option(WPS_IC_CF_CNAME) ?: '';

        // The agency portal renders OUR settings template against ITS OWN options, so every
        // get_option() the CDN card and the Custom DNS popup make has to be shipped here or it
        // resolves against the portal install. These two never were: the portal drew the card in
        // its "not configured" state for every site (no Connected Domain, no Remove), and the
        // popup told the customer to point a CNAME at an empty string. Not injected = not a
        // "blank" state, it is the portal's own value or nothing — both are wrong for the client.
        $custom_cname   = (string) get_option('ic_custom_cname');
        $cdn_zone_name  = (string) get_option('ic_cdn_zone_name');

        // The plugins, theme and server block is wpc_site_facts(), the one reader the doctor's
        // site compartment and a ticket bundle also report; the portal reads these three keys.
        if (!function_exists('wpc_site_facts')) {
            require_once WPS_IC_DIR . 'addons/doctor/doctor.php';
        }
        $site_facts = wpc_site_facts();
        $settings_chosen = get_option('wpc_settings_chosen', []);
        if (!class_exists('WPC_Delivery_Resolver')) {
            require_once WPS_IC_DIR . 'addons/cdn/delivery-resolver.php';
        }
        $delivery_summary = WPC_Delivery_Resolver::stored_summary();
        if (!function_exists('wpc_local_trigger_state')) {
            require_once WPS_IC_DIR . 'addons/v2/v2-local-trigger.php';
        }
        $delivery_summary = (is_array($delivery_summary) ? $delivery_summary : []) + ['local_trigger' => wpc_local_trigger_state()];

        if (!function_exists('wpc_dv_summary')) {
            require_once WPS_IC_DIR . 'addons/v2/v2-delivery-verify.php';
        }
        wp_send_json_success([
            'settings'       => function_exists('wpc_crit_shown_settings') ? wpc_crit_shown_settings($options) : $options,
            'settings_chosen' => (object) (is_array($settings_chosen) ? $settings_chosen : []),
            'jq_defer_home'  => (object) (function_exists('wpc_jq_defer_home_read') ? wpc_jq_defer_home_read() : []),
            'delivery_state' => (object) $delivery_summary,
            'delivery_check' => (object) wpc_dv_summary(),
            'excludes'       => $excludes,
            'inline'         => $inlines,
            'wpc-url-excludes' => $url_excludes,
            'mode'           => $mode,
            'allow_live'     => $allow_live,
            'gps'            => $gps,
            'tests'          => $tests,
            'plan_version'   => $plan_version,
            'fonts_map'      => $fonts_map,
            'cf'             => $cf,
            'cf_cname'       => $cf_cname,
            'custom_cname'   => $custom_cname,
            'cdn_zone_name'  => $cdn_zone_name,
            'zone_ready'     => (object) WPC_Delivery_Resolver::zone_ready_summary(),
            'door'           => self::$door,
            'site_url'       => site_url(),
            'home_url'       => home_url(),
            'active_plugins' => $site_facts['active_plugins'],
            'active_theme'   => $site_facts['active_theme'],
            'server_info'    => $site_facts['server_info'],


            'vitals'         => function_exists('wpc_vitals_export') ? wpc_vitals_export() : null,
            'auto_mode'      => [
                'on'    => function_exists('wpc_auto_mode_on') ? (bool) wpc_auto_mode_on() : false,
                'state' => function_exists('wpc_auto_state') ? wpc_auto_state(true) : [],
            ],
            'delazy_data_srcset' => !(function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_delazy_data_srcset') === 1),
            'picwrap_guard'  => class_exists('wps_ic_picture_wrap', false) ? wps_ic_picture_wrap::on() : false,
            'element_rules'  => function_exists('wpc_element_rules_state') ? (object) wpc_element_rules_state() : null,
            'slider_keep_lcp_only' => class_exists('wps_ic_js_delay_v3') ? (bool) wps_ic_js_delay_v3::wpc_slider_keep_lcp_only_on() : false,
            'crit_off'       => function_exists('wpc_crit_off_state') ? wpc_crit_off_state() : null,
            'origin_avif_mime' => (object) (function_exists('wpc_origin_avif_mime_state') ? wpc_origin_avif_mime_state() : []),
            'avif_mime_heal' => (object) ['on' => function_exists('wpc_origin_avif_mime_heal_on') && wpc_origin_avif_mime_heal_on(), 'at' => (int) get_option('wpc_avif_mime_heal_at', 0)],
            'critical_off_by' => self::critical_off_by($options),
            'landing_check'  => (object) (is_array($lc = get_option('wpc_landing_check', [])) ? $lc : []),
            'crit_folder'    => function_exists('wpc_folder_state') && defined('WPS_IC_CRITICAL') ? wpc_folder_state(WPS_IC_CRITICAL) : null,
            'bg_after_hero'  => function_exists('wpc_bg_after_hero_on') ? (bool) wpc_bg_after_hero_on() : false,
            'img_hold_text_lcp' => function_exists('wpc_img_hold_text_lcp_on') ? (bool) wpc_img_hold_text_lcp_on() : false,
            'img_hold_crit_box' => function_exists('wpc_img_hold_crit_box_on') ? (bool) wpc_img_hold_crit_box_on() : false,
            'img_hold_receipt' => function_exists('wpc_img_hold_receipt_on') ? (bool) wpc_img_hold_receipt_on() : false,
            'stale_skip_newer_post' => function_exists('wpc_stale_skip_newer_post_on') ? (bool) wpc_stale_skip_newer_post_on() : false,
            'vitals_sched_any' => function_exists('wpc_vitals_sched_any_on') ? (bool) wpc_vitals_sched_any_on() : false,
            'last_rewarm'    => function_exists('wpc_last_rewarm') ? wpc_last_rewarm() : null,
            'input_stale_echo' => function_exists('wpc_input_stale_echo_state') ? wpc_input_stale_echo_state() : null,
            'lazy_lane_after_lcp' => [
                'cohort' => function_exists('wpc_policy_cohort') ? (int) wpc_policy_cohort('lazy_lane_after_lcp') : 0,
                'killed' => apply_filters('wpc_lazy_lane_after_lcp', true) === false,
                'on'     => function_exists('wpc_lazy_lane_after_lcp_on') ? (bool) wpc_lazy_lane_after_lcp_on() : false,
            ],
            'body_guard_bg_yield' => function_exists('wpc_body_bg_class_yield_on') ? (bool) wpc_body_bg_class_yield_on() : null,
            'face_census_rule' => class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_face_census_rule_on') ? (bool) wps_cdn_rewrite::wpc_face_census_rule_on() : null,
            'flip_icon_trim' => class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_flip_icon_trim_on') ? (bool) wps_cdn_rewrite::wpc_flip_icon_trim_on() : null,
            'slider_entry_usable' => class_exists('wps_ic_js_delay_v3') && method_exists('wps_ic_js_delay_v3', 'wpc_slider_entry_usable_on') ? (bool) wps_ic_js_delay_v3::wpc_slider_entry_usable_on() : null,
            'htaccess_host_scope' => class_exists('wps_ic_htaccess') && method_exists('wps_ic_htaccess', 'hostScopeOn') ? (bool) wps_ic_htaccess::hostScopeOn() : null,
            'htaccess_host_scope_blocked' => class_exists('wps_ic_htaccess') && method_exists('wps_ic_htaccess', 'hostScopeBlocked') ? (string) wps_ic_htaccess::hostScopeBlocked() : null,
            'counters_load_replay' => !((function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_counters_load_replay') === 1) || apply_filters('wpc_counters_load_replay', true) === false),
            'upgrade_go_links' => function_exists('wpc_upgrade_go_on') ? (bool) wpc_upgrade_go_on() : null,
            'hero_slider_lane' => class_exists('wps_ic_hero_land') ? (bool) wps_ic_hero_land::sliderOn() : false,
            'closed_doc_write' => !((function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_closed_doc_write') === 1) || apply_filters('wpc_closed_doc_write', true) === false),
            'hero_foreign_copy' => class_exists('wps_ic_hero_land') ? (bool) wps_ic_hero_land::foreignOn() : false,
            'home_first_connect' => function_exists('wpc_home_first_on') ? (bool) wpc_home_first_on() : null,
            'lcp_foreign_rows' => class_exists('wps_ic_atf_observation') ? (bool) wps_ic_atf_observation::foreignRowsOn() : null,
            'store_refusal_receipts' => !((function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_store_refusal_receipts') === 1) || apply_filters('wpc_store_refusal_receipts', true) === false),
            'exclusion_broad_notice' => !((function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_exclusion_broad_notice') === 1) || apply_filters('wpc_exclusion_broad_notice', true) === false),
            'variant_values' => class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'variantValuesOn') ? (bool) wps_ic_url_key::variantValuesOn() : null,
            'updated_event' => !((function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_updated_event') === 1) || apply_filters('wpc_updated_event', true) === false),
            'dropin_bake_key' => !((function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_dropin_bake_key') === 1) || apply_filters('wpc_dropin_bake_key', true) === false),
            'tpl_key_build_stamp' => function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('tpl_key_build_stamp') === 1 && apply_filters('wpc_tpl_key_build_stamp', true) !== false,
            'img_lqip_combined' => class_exists('wps_ic_atf_observation') ? (bool) wps_ic_atf_observation::imgLqipCombinedOn() : false,
            'tpl_key_redispatch' => function_exists('wpc_tpl_key_redispatch_on') ? (bool) wpc_tpl_key_redispatch_on() : false,
        ]);
    }


    /**
     * comms_action=doctor: the doctor's report (or ticket bundle) for the agency portal, read-only.
     * The form is what the portal's callSiteAction() sends: compartments, url, probe, bundle,
     * hours, device (addons/doctor/doctor.php, wpc_doctor_request()).
     */
    public function doctor()
    {
        if (!function_exists('wpc_doctor_comms')) {
            require_once WPS_IC_DIR . 'addons/doctor/doctor.php';
        }
        $raw = isset($_POST['form']) ? $_POST['form'] : ($_GET['form'] ?? '{}');
        $form = is_array($raw) ? $raw : json_decode(stripslashes((string) $raw), true);
        wp_send_json_success(wpc_doctor_comms(is_array($form) ? $form : []));
    }


    public function autoModeStatus()
    {
        if (!function_exists('wpc_auto_mode_build_status')) {
            wp_send_json_error(['msg' => 'Auto Mode is not available on this site.']);
        }
        wp_send_json_success(wpc_auto_mode_build_status());
    }


    public function autoModeSet()
    {
        if (!function_exists('wpc_auto_mode_apply_set')) {
            wp_send_json_error(['msg' => 'Auto Mode is not available on this site.']);
        }
        $form = json_decode(stripslashes($_GET['form'] ?? '{}'), true);
        $on   = isset($form['on']) && (string) $form['on'] === '1';
        wp_send_json_success(wpc_auto_mode_apply_set($on));
    }


    public function autoModeRevert()
    {
        if (!function_exists('wpc_auto_mode_do_revert')) {
            wp_send_json_error(['msg' => 'Auto Mode is not available on this site.']);
        }
        wp_send_json_success(wpc_auto_mode_do_revert());
    }


    public function linkSafeMode()
    {
        if (!function_exists('wpc_link_preset_safe_mode')) {
            wp_send_json_error(['msg' => 'Safe mode is not available on this site.']);
        }
        $ok = wpc_link_preset_safe_mode();
        wp_send_json_success([
            'safe_mode' => (bool) $ok,
            'journal'   => array_reverse(array_slice((array) get_option('wpc_link_preset_journal', []), -6)),
        ]);
    }


    public function optimizeStart()
    {
        $form    = json_decode(stripslashes($_GET['form'] ?? '{}'), true);
        $desktop = (isset($form['desktop']) && (string) $form['desktop'] === '1') ? 1 : 0;

        $res = wps_ic_ajax::optimizeStartRun($desktop);
        if (!empty($res['ok'])) {
            wp_send_json_success($res['data']);
        }
        wp_send_json_error($res['data']);
    }


    public function optimizeStatus()
    {
        $form   = json_decode(stripslashes($_GET['form'] ?? '{}'), true);
        $run_id = isset($form['run_id']) ? sanitize_text_field($form['run_id']) : '';

        $res = wps_ic_ajax::optimizeStatusRun($run_id);
        if (!empty($res['ok'])) {
            wp_send_json_success($res['data']);
        }
        wp_send_json_error($res['data']);
    }


    public function scanFonts()
    {
        $form = json_decode(stripslashes($_GET['form'] ?? '{}'), true);

        $url = sanitize_url($form['scanUrl'] ?? '');
        if (empty($url)) {
            wp_send_json_error('no-url');
        }

        $fonts = new wps_ic_fonts();
        $scan = $fonts->scanAndLocalize($url);

        wp_send_json_success($scan);
    }


    public function removeFont()
    {
        $form = json_decode(stripslashes($_GET['form'] ?? '{}'), true);

        $fontId = sanitize_text_field($form['fontId'] ?? '');
        if (empty($fontId)) {
            wp_send_json_error('no-font-id');
        }

        $font = new wps_ic_fonts();
        $font->removeFont($fontId);

        wp_send_json_success();
    }


    public function purgeFontCache()
    {
        $form = json_decode(stripslashes($_GET['form'] ?? '{}'), true);
        $scanUrl = !empty($form['scanUrl']) ? sanitize_url($form['scanUrl']) : home_url();

        $fonts = new wps_ic_fonts();
        $scan = $fonts->scanAndLocalize($scanUrl, true);

        wp_send_json_success($scan);
    }


    public function deactivatePlugin()
    {
        if (function_exists('wpc_record_key_removal')) {
            wpc_record_key_removal('portal-deactivate-plugin');
        }
        $options = get_option(WPS_IC_OPTIONS);
        $options['api_key'] = '';
        $options['response_key'] = '';
        $options['orp'] = '';
        $options['regExUrl'] = '';
        $options['regexpDirectories'] = '';
        update_option(WPS_IC_OPTIONS, $options);
        wp_send_json_success($options);
    }

    private static function request_pair()
    {
        $apikey = '';
        $action = '';

        if (!empty($_POST['apikey'])) {
            $apikey = sanitize_text_field($_POST['apikey']);
        }

        if (!empty($_POST['comms_action'])) {
            $action = sanitize_text_field($_POST['comms_action']);
        }

        if (empty($apikey) || empty($action)) {
            $apikey = sanitize_text_field($_GET['apikey'] ?? '');
            $action = sanitize_text_field($_GET['comms_action'] ?? '');
        }

        return [$apikey, $action];
    }

    private static function is_comms_action($action)
    {
        $name = wpc_comms_action_name($action);
        return $name === '' ? false : $name;
    }

    private static function authed_for($action, $form)
    {
        if (self::$door === 'ajax') {
            return wpc_comms_ajax_authed() === $action;
        }
        return wpc_site_key_matches(is_array($form) ? ($form['apikey'] ?? null) : null);
    }

    private static function answer_headers()
    {
        ini_set('display_errors', 0);
        error_reporting(0);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('X-Robots-Tag: noindex, nofollow');
        }
    }

    public function start_comms()
    {
        self::answer_headers();
        self::$door = 'front';

        list($apikey, $action) = self::request_pair();

        if (!empty($apikey) && !empty($action)) {
            $options = get_option(WPS_IC_OPTIONS);
            if (empty($options)) {
                wp_send_json_error('Hacking?');
                wpc_comms_ajax_exit();
            }

            // Constant-time: a loose != leaks the key's shape through timing and type juggling,
            // and this door answers with the site's settings and state.
            if (!wpc_site_key_matches($apikey)) {
                wp_send_json_error('Hacking?');
                wpc_comms_ajax_exit();
            }

            $this->run_action($action);
        }
        wp_send_json_error('#155');
    }

    private function run_action($action)
    {
        $name = self::is_comms_action($action);
        if ($name === false) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('comms-refused', '', '', ['action' => substr((string) $action, 0, 64)]);
            }
            wp_send_json_error('Function does not exist');
            wpc_comms_ajax_exit();
        }

        self::$name();
        wp_send_json_error('#155');
        wpc_comms_ajax_exit();
    }

    public function ajax_door()
    {
        self::answer_headers();
        self::$door = 'ajax';
        wpc_comms_ajax_authed('');

        $blocked = self::ajax_blocked();
        if ($blocked === 'off') {
            wp_send_json_error('off');
            wpc_comms_ajax_exit();
        }
        $client = self::ajax_client();
        $banned = $blocked === 'banned' || self::ajax_banned($client);
        if ($blocked === 'banned') {
            status_header(429);
            wp_send_json_error('throttled', 429);
            wpc_comms_ajax_exit();
        }

        $refused = wpc_comms_ajax_refusal();
        if ($refused === '' && !wpc_comms_ajax_claim($_SERVER['HTTP_X_WPC_SIG'], self::AJAX_REPLAY_TTL)) {
            $refused = 'replay';
        }
        if ($refused !== '') {
            if ($banned) {
                status_header(429);
                wp_send_json_error('throttled', 429);
                wpc_comms_ajax_exit();
            }
            if (!in_array($refused, self::AJAX_UNCOUNTED, true)) {
                self::ajax_bad($client);
            }
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('comms-ajax-refused', '', '', ['why' => $refused]);
            }
            wp_send_json_error('refused');
            wpc_comms_ajax_exit();
        }

        $action = wpc_comms_action_named((string) $_POST['comms_action']);
        wpc_comms_ajax_authed($action);
        if (function_exists('wpc_cmd_census')) {
            wpc_cmd_census(wpc_cmd_door(), 'key-hmac');
        }
        $_GET = $_POST;

        $this->run_action($action);
    }

    private static function ajax_client()
    {
        if (!function_exists('wp_salt')) {
            return '';
        }
        return substr(hash_hmac('sha256', isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '', wp_salt('auth')), 0, 16);
    }

    public static function ajax_blocked()
    {
        if (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_comms_ajax_door') === 1) {
            return 'off';
        }
        $length = isset($_SERVER['CONTENT_LENGTH']) && is_scalar($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
        if ($length > self::AJAX_BANNED_BODY_MAX && !function_exists('wp_salt')) {
            return 'unsalted';
        }
        if ($length > self::AJAX_BANNED_BODY_MAX && self::ajax_banned(self::ajax_client())) {
            return 'banned';
        }
        return '';
    }

    private static function ajax_banned($client)
    {
        if ($client === '') {
            return false;
        }
        $rows = get_option(self::AJAX_BAD_OPTION, []);
        return is_array($rows) && isset($rows[$client]['b']) && (int) $rows[$client]['b'] > time();
    }

    private static function ajax_bad($client)
    {
        if ($client === '') {
            return;
        }
        $now = time();
        $rows = get_option(self::AJAX_BAD_OPTION, []);
        $rows = is_array($rows) ? $rows : [];
        foreach ($rows as $id => $row) {
            if (!is_array($row) || max((int) ($row['b'] ?? 0), (int) ($row['s'] ?? 0) + self::AJAX_BAD_WINDOW) <= $now) {
                unset($rows[$id]);
            }
        }
        $row = isset($rows[$client]) ? $rows[$client] : ['n' => 0, 's' => $now, 'b' => 0];
        $row['n'] = (int) $row['n'] + 1;
        if ($row['n'] >= self::AJAX_BAD_LIMIT) {
            $row['b'] = $now + self::AJAX_BAN;
        }
        $rows[$client] = $row;
        if (count($rows) > self::AJAX_BAD_ROWS) {
            uasort($rows, function ($a, $b) {
                return (int) $a['s'] <=> (int) $b['s'];
            });
            $rows = array_slice($rows, -self::AJAX_BAD_ROWS, null, true);
        }
        update_option(self::AJAX_BAD_OPTION, $rows, false);
    }


    public function reEnableCDN()
    {
        $settings = get_option(WPS_IC_SETTINGS . '_tmp');
        if (!$settings || empty($settings)) {
            wp_send_json_success();
        }

        delete_option(WPS_IC_SETTINGS . '_tmp');
        update_option(WPS_IC_SETTINGS, $settings);
        wp_send_json_success($settings);
    }


    public function disableCDN()
    {
        $settings = get_option(WPS_IC_SETTINGS);
        $tmpSettings = get_option(WPS_IC_SETTINGS . '_tmp');
        if (empty($tmpSettings)) {
            update_option(WPS_IC_SETTINGS . '_tmp', $settings);
        }

        foreach ($settings['serve'] as $key => $value) {
            $settings['serve'][$key] = 0;
        }

        $settings['css'] = 0;
        $settings['js'] = 0;
        update_option(WPS_IC_SETTINGS, $settings);
        wp_send_json_success('done disablecdn');
    }


    public function cnameAdd()
    {
        $cname_input = !empty($_GET['cname']) ? $_GET['cname'] : null;

        $cname_class = new wps_ic_cname();
        $cname_class->add($cname_input);
    }

    public function cnameRetry()
    {
        $cname_class = new wps_ic_cname();
        $cname_class->retry();
    }

    public function cnameRemove()
    {
        $cname_class = new wps_ic_cname();
        $cname_class->remove();
    }

    public function settingsCheck()
    {
        $options = get_option(WPS_IC_OPTIONS);

        if (empty($options) || empty($options['api_key'])) {
            wp_send_json_error(['reason' => 'no_api_key']);
        }

        $pushed = null;
        foreach (['cdn_enabled', 'local_enabled', 'suspended'] as $pushed_key) {
            if (isset($_POST[$pushed_key])) {
                if ($pushed === null) {
                    $pushed = new stdClass();
                }
                $pushed->$pushed_key = (int) $_POST[$pushed_key];
            }
        }

        $url = 'https://apiv3.wpcompress.com/api/site/credits';
        $started_at = microtime(true);
        $call = wp_remote_get($url, ['timeout' => 30, 'sslverify' => wpc_service_sslverify($url), 'user-agent' => WPS_IC_API_USERAGENT, 'headers' => ['apikey' => $options['api_key'], 'plugin-version' => defined('WPC_PLUGIN_VERSION') ? WPC_PLUGIN_VERSION : '']]);
        $elapsed_ms = (int) round((microtime(true) - $started_at) * 1000);

        $fail = null;
        $data = null;
        if (is_wp_error($call)) {
            $fail = ['reason' => 'api_unreachable', 'error' => $call->get_error_message(), 'http' => 0, 'ms' => $elapsed_ms];
        } else {
            $body = wp_remote_retrieve_body($call);
            $response_code = (int) wp_remote_retrieve_response_code($call);
            if ($response_code !== 200) {
                $fail = ['reason' => 'api_http_' . $response_code, 'error' => substr((string) $body, 0, 200), 'http' => $response_code, 'ms' => $elapsed_ms];
            } else {
                $data = json_decode($body);
                if (json_last_error() !== JSON_ERROR_NONE || !is_object($data)) {
                    $fail = ['reason' => 'api_bad_json', 'error' => substr((string) $body, 0, 200), 'http' => 200, 'ms' => $elapsed_ms];
                    $data = null;
                }
            }
        }

        $source = 'settings-check';
        if ($data === null && $pushed !== null) {
            $data = $pushed;
            $source = 'settings-check-pushed';
        }
        if ($data === null) {
            if (function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('credits-check-failed', 'settings-check', '', ['err' => substr((string) $fail['error'], 0, 160), 'http' => (int) $fail['http'], 'ms' => $elapsed_ms]);
            }
            wp_send_json_error($fail);
        }

        $flags = wpc_account_flags_sync($data, $source, 'push');
        $allow_local = $flags['allow_local'];
        $allow_live = $flags['allow_live'];
        $updated_local = $flags['updated_local'];
        $updated_live = $flags['updated_live'];
        wp_send_json_success(['updated_local' => $updated_local, 'updated_live' => $updated_live, 'allow_local' => $allow_local, 'allow_live' => $allow_live, 'source' => $source, 'api' => $fail, 'ms' => $elapsed_ms]);
    }


}

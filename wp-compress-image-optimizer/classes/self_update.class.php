<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/self_update.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


class wps_ic_self_update
{
    const CONSENT = 'wpc_self_update_allowed';
    const WINDOW = 300;

    public static function on()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('self_update') === 1;
    }

    public static function authorized()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $_GET !== [] || did_action('template_redirect')
            || ($_POST['comms_action'] ?? null) !== 'selfUpdate'
            || !wpc_site_key_matches($_POST['apikey'] ?? null)) {
            return false;
        }
        if (array_diff(array_keys($_POST), ['apikey', 'comms_action', 'timestamp', 'nonce', 'signature']) !== []) {
            return false;
        }
        $ts = $_POST['timestamp'] ?? null;
        $nonce = $_POST['nonce'] ?? null;
        $sig = $_POST['signature'] ?? null;
        $options = get_option(WPS_IC_OPTIONS);
        $secret = is_array($options) ? ($options['response_key'] ?? null) : null;
        if (!is_string($secret) || strlen($secret) < 32 || hash_equals($secret, $_POST['apikey'])
            || !is_string($ts) || !preg_match('/^[0-9]{10}$/D', $ts) || abs(time() - (int) $ts) > self::WINDOW
            || !is_string($nonce) || !preg_match('/^[0-9a-f]{32}$/D', $nonce)
            || !is_string($sig) || !preg_match('/^[0-9a-f]{64}$/D', $sig)) {
            return false;
        }
        $message = "wpc-self-update-v1\n" . site_url() . "\n" . self::basename() . "\n" . $ts . "\n" . $nonce;
        if (!hash_equals(hash_hmac('sha256', $message, $secret), $sig)
            || !self::on() || get_option(self::CONSENT, '0') !== '1') {
            return false;
        }
        return wpc_comms_ajax_claim(hash('sha256', 'selfUpdate|' . $sig), self::WINDOW * 2 + 1);
    }

    public static function save_consent()
    {
        if (!current_user_can('manage_options') || !current_user_can('update_plugins') || !isset($_POST['wpc_settings_save_nonce'])
            || !is_string($_POST['wpc_settings_save_nonce']) || !wp_verify_nonce($_POST['wpc_settings_save_nonce'], 'wpc_settings_save')
            || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !self::on()
            || !empty(wpc_comms_ajax_authed()) || !empty($_GET['comms_action']) || !empty($_POST['comms_action'])
            || !wps_ic_users::canEditGrants() || empty($_POST['wpc_self_update_consent_form'])) {
            return;
        }
        update_option(self::CONSENT, ($_POST['wpc_self_update_allowed'] ?? null) === '1' ? '1' : '0', false);
    }

    private static function basename()
    {
        return plugin_basename(WPS_IC_DIR . 'wp-compress.php');
    }

    private static function version()
    {
        $data = get_file_data(WPS_IC_DIR . 'wp-compress.php', ['Version' => 'Version'], 'plugin');
        return (string) ($data['Version'] ?? '');
    }

    public static function reply($error = '', $old = null)
    {
        nocache_headers();
        $new = self::version();
        $active = function_exists('is_plugin_active') ? is_plugin_active(self::basename()) : in_array(self::basename(), (array) get_option('active_plugins', []), true);
        $active = $active || isset(((array) get_site_option('active_sitewide_plugins', []))[self::basename()]);
        wp_send_json(['success' => $error === '', 'data' => [
            'old_version' => $old === null ? $new : $old, 'new_version' => $new,
            'active' => (bool) $active, 'error' => $error,
        ]]);
        wpc_comms_ajax_exit();
    }

    public static function run()
    {
        if (!self::on() || get_option(self::CONSENT, '0') !== '1') {
            self::reply('not-allowed');
            return;
        }
        $old = self::version();
        if (!wp_is_file_mod_allowed('plugin')) {
            self::reply('not-allowed', $old);
            return;
        }
        $error = 'update-failed';
        $pin = null;
        $download = null;
        try {
            global $wp_filesystem;
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/update.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
            if (get_filesystem_method([], WP_PLUGIN_DIR) !== 'direct' || !WP_Filesystem(false, WP_PLUGIN_DIR)
                || !is_object($wp_filesystem) || !$wp_filesystem->is_writable(WP_PLUGIN_DIR)
                || !$wp_filesystem->is_writable(dirname(WPS_IC_DIR . 'wp-compress.php'))) {
                $error = 'fs-not-writable';
            } else {
                wp_update_plugins();
                $updates = get_site_transient('update_plugins');
                $basename = self::basename();
                $offer = is_object($updates) && isset($updates->response[$basename]) ? $updates->response[$basename] : null;
                if (!$offer || (is_object($offer) && isset($offer->new_version) && version_compare((string) $offer->new_version, $old, '<='))) {
                    $error = 'no-update';
                } elseif (is_object($offer) && isset($offer->package, $offer->new_version)
                    && is_string($offer->package) && is_string($offer->new_version)
                    && preg_match('/^[0-9]+(?:\.[0-9]+)+(?:[a-zA-Z0-9.-]*)$/D', $offer->new_version)
                    && $offer->package === 'https://downloads.wordpress.org/plugin/wp-compress-image-optimizer.' . $offer->new_version . '.zip') {
                    $offer = clone $offer;
                    $pin = function ($value) use ($basename, $offer) {
                        $value = is_object($value) ? clone $value : new stdClass();
                        $value->response = isset($value->response) && is_array($value->response) ? $value->response : [];
                        $value->response[$basename] = clone $offer;
                        return $value;
                    };
                    $download = function ($reply, $package) use ($offer) {
                        return $package === $offer->package && $reply === false ? false : new WP_Error('update-failed');
                    };
                    add_filter('site_transient_update_plugins', $pin, PHP_INT_MAX);
                    add_filter('upgrader_pre_download', $download, PHP_INT_MAX, 2);
                    $skin = new WP_Ajax_Upgrader_Skin();
                    $upgrader = new Plugin_Upgrader($skin);
                    $results = $upgrader->bulk_upgrade([$basename], ['clear_update_cache' => true]);
                    $result = is_array($results) && isset($results[$basename]) ? $results[$basename] : false;
                    if (is_wp_error($result) && in_array($result->get_error_code(), ['fs_unavailable', 'fs_error', 'fs_no_plugins_dir', 'files_not_writable', 'mkdir_failed_destination'], true)) {
                        $error = 'fs-not-writable';
                    }
                    if ($result && !is_wp_error($result) && !is_wp_error($skin->result)
                        && $skin->get_errors()->get_error_code() === '' && version_compare(self::version(), $old, '>')) {
                        $error = '';
                    }
                }
            }
        } catch (\Throwable $e) {
            $error = 'update-failed';
        } finally {
            if ($pin !== null) { remove_filter('site_transient_update_plugins', $pin, PHP_INT_MAX); }
            if ($download !== null) { remove_filter('upgrader_pre_download', $download, PHP_INT_MAX); }
        }
        self::reply($error, $old);
    }
}

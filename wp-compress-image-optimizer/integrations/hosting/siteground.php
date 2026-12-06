<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: integrations/hosting/siteground.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (!defined('ABSPATH')) {
    exit; 
}

class wps_ic_siteground extends wps_ic_integrations {

    public function is_active() {
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        
        if ( is_plugin_active( 'sg-cachepress/sg-cachepress.php' ) ) {
            return true;
        }

        
        return self::is_siteground_server();
    }

    



    public static function is_siteground_server() {
        
        
        
        
        
        $hostname = (string) @php_uname( 'n' );
        if ( $hostname !== '' && preg_match( '/\.sgvps\.net$/i', $hostname ) ) {
            return true;
        }
        if ( self::open_basedir_set() ) {
            return false;
        }
        return @file_exists( '/etc/yum.repos.d/baseos.repo' ) && @file_exists( '/Z' );
    }

    private static function open_basedir_set() {
        $key = 'open_basedir';
        return ! empty( ini_get( $key ) );
    }

    public function do_checks() {
        
    }

    public function fix_setting($setting) {
        
    }

    public function add_admin_hooks() {
        return [
            'wps_ic_purge_all_cache' => [
                'callback' => 'purge_cache',
                'priority' => 10,
                'args' => 1
            ]
        ];
    }

    public function purge_cache($url_key = false) {


        
        if (function_exists('sg_cachepress_purge_cache')) {
            $result = sg_cachepress_purge_cache();
            if (!empty($GLOBALS['wpc_settings_save_foreign_purge']) && !wpc_settings_save_operation_ok($result)) {
                return false;
            }
            self::bust_object_cache();
            return 'sg-plugin-api';
        }

        
        
        if (class_exists('\SiteGround_Optimizer\Supercacher\Supercacher') &&
            method_exists('\SiteGround_Optimizer\Supercacher\Supercacher', 'purge_cache')) {
            $result = \SiteGround_Optimizer\Supercacher\Supercacher::purge_cache();
            if (!empty($GLOBALS['wpc_settings_save_foreign_purge']) && !wpc_settings_save_operation_ok($result)) {
                return false;
            }
            self::bust_object_cache();
            return 'supercacher';
        }

        
        if (isset($GLOBALS['sg_cachepress_supercacher']) &&
            $GLOBALS['sg_cachepress_supercacher'] instanceof \SG_CachePress_Supercacher &&
            method_exists($GLOBALS['sg_cachepress_supercacher'], 'purge_cache')) {
            $result = $GLOBALS['sg_cachepress_supercacher']->purge_cache();
            if (!empty($GLOBALS['wpc_settings_save_foreign_purge']) && !wpc_settings_save_operation_ok($result)) {
                return false;
            }
            self::bust_object_cache();
            return 'legacy-supercacher';
        }

        
        if (self::purge_via_socket()) {
            self::bust_object_cache();
            return 'socket';
        }

        
        $files = self::purge_file_cache();
        self::bust_object_cache();
        return $files ? 'file-fallback' : false;
    }


    private static function bust_object_cache() {
        if (function_exists('wp_cache_delete')) {
            @wp_cache_delete('alloptions', 'options');
            if (defined('WPS_IC_SETTINGS')) {
                @wp_cache_delete(WPS_IC_SETTINGS, 'options');
            }
        }
    }

    





    private static function purge_via_socket() {
        $socket_file = '/chroot/tmp/site-tools.sock';

        
        
        
        if ( ! self::open_basedir_set() && ! @file_exists( $socket_file ) ) {
            return false;
        }

        
        $hostname = wp_parse_url( home_url(), PHP_URL_HOST );
        if ( empty( $hostname ) ) {
            return false;
        }
        $hostname = preg_replace( '/^www\./i', '', $hostname );

        $request = array(
            'api'      => 'domain-all',
            'cmd'      => 'update',
            'settings' => array( 'json' => 1 ),
            'params'   => array(
                'flush_cache' => '1',
                'id'          => $hostname,
                'path'        => '(.*)',
            ),
        );

        $fp = @stream_socket_client( 'unix://' . $socket_file, $errno, $errstr, 5 );
        if ( false === $fp ) {
            return false;
        }
        stream_set_timeout($fp, 5);

        
        fwrite( $fp, json_encode( $request, JSON_FORCE_OBJECT ) . "\n" );
        $response = fgets( $fp, 32 * 1024 );
        fclose( $fp );

        $result = @json_decode( $response, true );

        
        if ( !is_array($result) || isset( $result['err_code'] ) ) {
            return false;
        }

        return true;
    }

    



    private static function purge_file_cache() {
        $cache_dir = WP_CONTENT_DIR . '/cache/sgo-cache/';

        return !is_dir($cache_dir) || wpc_fs_remove_tree($cache_dir);
    }

}

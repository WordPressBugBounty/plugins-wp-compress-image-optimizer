<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: integrations/elementor.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (!defined('ABSPATH')) {
    exit; 
}

if (is_file(__DIR__ . '/../addons/cache/wpc-shim.php')) {
    include __DIR__ . '/../addons/cache/wpc-shim.php';
}

class wps_ic_elementor
{

    public $delayActive;

    public function __construct()
    {

    }

    public function is_active()
    {
        return defined('ELEMENTOR_VERSION');
    }

    public function do_checks()
    {

    }

    public function fix_setting($setting)
    {

    }

    public function add_admin_hooks()
    {
        return [
            'elementor/maintenance_mode/mode_changed' => [
                'callback' => 'clear_cache',
                'priority' => 10,
                'args' => 1
            ],
            'update_option__elementor_global_css' => [
                'callback' => 'clear_cache',
                'priority' => 10,
                'args' => 1
            ],
            'delete_option__elementor_global_css' => [
                'callback' => 'clear_cache',
                'priority' => 10,
                'args' => 1
            ],
            'save_post' => [
              'callback' => 'clear_cache',
              'priority' => 10,
              'args' => 1
            ]
        ];
    }

    public function do_admin_filters()
    {
        return [
            'wps_ic_purge_all_url_key' => [
                'callback' => 'filter_url_key',
                'priority' => 10,
                'args' => 2
            ]
        ];
    }

    public function filter_url_key($url_key, $critSave)
    {
        
        
        
        if (defined('ELEMENTOR_VERSION') && !$critSave) {
            return false;
        }
        return $url_key;
    }

    public function clear_cache()
    {
        $cache = new wps_ic_cache_integrations();
        $cache::purgeAll(false, false, false, false);
    }

    public function runIntegration($html, $imageReader = null)
    {

        
        
        
        if (!(function_exists('is_user_logged_in') && is_user_logged_in())) {

            $html = $this->delayBackgrounds($html, $imageReader);

        }

        return $html;
    }

    public function delayBackgrounds($html, $imageReader = null)
    {
        
        
        
        
        
        
        
        
        
        
        $skip = (int) apply_filters('wpc_delay_overlay_skip', 1);
        $n = 0;
        $overlay = '<([a-z][a-z0-9-]*)\b[^>]*class="[^"]*\belementor-background-overlay\b[^"]*"[^>]*>';
        $parked = $imageReader !== null && $imageReader->hasExcludedImages();
        $plan = class_exists('wps_cdn_rewrite') ? wps_cdn_rewrite::wpc_cv_position_plan() : null;
        $sections = $plan === null ? array() : wps_cdn_rewrite::wpc_cv_position_sections($html);
        $cursor = 0;
        $out = preg_replace_callback(
            '/' . ($parked ? $imageReader->imageScanPattern($overlay, false) : $overlay) . '/i',
            function ($m) use (&$n, &$cursor, $skip, $parked, $imageReader, $overlay, $plan, $sections, $html) {
                $at = $plan === null ? false : strpos($html, $m[0], $cursor);
                if ($at !== false) {
                    $cursor = $at + 1;
                }
                if ($parked && !isset($m[1])) {
                    $n += preg_match('/' . $overlay . '/i', $imageReader->imageTag($m[0])) ? 1 : 0;
                    return $m[0];
                }
                $n++;
                if ($n <= $skip || stripos($m[0], 'data-wpc-cv') !== false || ($plan !== null && wps_cdn_rewrite::wpc_cv_position_overlay_skips($n, $at, $plan, $sections))) {
                    return $m[0];
                }
                return '<' . $m[1] . ' data-wpc-cv="1"' . substr($m[0], strlen($m[1]) + 1);
            },
            $html
        );

        return is_string($out) ? $out : $html;
    }

    


    public function intercept_css_404() {
        
        if ( ! is_404() ) {
            return;
        }

        
        if ( ! did_action( 'elementor/loaded' ) ) {
            return;
        }

        
        $request_uri = $_SERVER['REQUEST_URI'] ?? '';

        if ( strpos( $request_uri, '/elementor/css/' ) === false ) {
            return;
        }

        $css_details = $this->parse_css_filename( $request_uri );

        if ( ! $css_details ) {
            return;
        }

        
        $this->regenerate_and_serve_css( $css_details );
    }

    





    private function parse_css_filename( $uri ) {
        $uploads = wp_upload_dir( null, false );
        if ( empty( $uploads['baseurl'] ) || ! empty( $uploads['error'] ) ) {
            return false;
        }
        $base_path = wp_parse_url( $uploads['baseurl'], PHP_URL_PATH );
        if ( $base_path === false ) {
            return false;
        }
        $prefix = rtrim( (string) $base_path, '/' ) . '/elementor/css/';
        $path = explode( '?', $uri, 2 )[0];

        if ( preg_match( '~\A' . preg_quote( $prefix, '~' ) . '(post|loop)-([1-9][0-9]*)\.css\z~', $path, $matches )
            && (string) (int) $matches[2] === $matches[2] ) {
            return array(
                'type' => $matches[1],
                'id'   => (int) $matches[2],
            );
        }

        return false;
    }

    




    private function regenerate_and_serve_css( $css_details ) {
        $type = $css_details['type'];
        $id   = $css_details['id'];

        $post = get_post( $id );
        if ( ! $post || $post->post_status !== 'publish' || $post->post_password !== '' ) {
            return;
        }

        $lock_key = "elementor_css_regen_{$id}";
        if ( get_transient( $lock_key ) ) {
            
            
            $this->serve_css_file( $type, $id );
            return;
        }

        if ( ! $this->is_built_with_elementor( $id ) ) {
            return;
        }

        $claimed = wp_using_ext_object_cache()
            ? wp_cache_add( $lock_key, true, 'transient', 300 )
            : set_transient( $lock_key, true, 300 );
        if ( ! $claimed ) {
            $this->serve_css_file( $type, $id );
            return;
        }

        if ( $this->regenerate_css_file( $type, $id ) ) {
            $this->serve_css_file( $type, $id );
        }
    }

    





    private function is_built_with_elementor( $post_id ) {
        if ( ! class_exists( \Elementor\Plugin::class ) || ! isset( \Elementor\Plugin::$instance->documents ) ) {
            return false;
        }
        $document = \Elementor\Plugin::$instance->documents->get( $post_id );
        return $document && $document->is_built_with_elementor();
    }


    private function regenerate_css_file( $type, $id ) {
        try {
            
            $document = \Elementor\Plugin::$instance->documents->get_doc_for_frontend( $id );

            if ( ! $document ) {
                return false;
            }

            
            
            $css_file = \Elementor\Core\Files\CSS\Post::create( $id );

            if ( ! $css_file ) {
                return false;
            }

            
            $css_file->update();

            return true;

        } catch ( \Throwable $e ) {
            
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( sprintf(
                    'Elementor CSS Regenerator: Failed to regenerate %s-%d.css - %s',
                    $type,
                    $id,
                    $e->getMessage()
                ) );
            }
            return false;
        }
    }

    





    private function serve_css_file( $type, $id ) {
        
        $upload_dir = wp_upload_dir();
        $css_file_path = sprintf(
            '%s/elementor/css/%s-%d.css',
            $upload_dir['basedir'],
            $type,
            $id
        );

        
        if ( ! file_exists( $css_file_path ) ) {
            return;
        }

        
        status_header( 200 );

        
        header( 'Content-Type: text/css; charset=UTF-8' );
        header( 'Cache-Control: public, max-age=31536000' );
        header( 'Expires: ' . gmdate( 'D, d M Y H:i:s', time() + 31536000 ) . ' GMT' );
        header( 'Content-Length: ' . filesize( $css_file_path ) );

        
        if ( function_exists( 'wpc_send_file' ) ) {
            wpc_send_file( $css_file_path );
        } else {
            @readfile( $css_file_path );
        }

        
        exit;
    }

}

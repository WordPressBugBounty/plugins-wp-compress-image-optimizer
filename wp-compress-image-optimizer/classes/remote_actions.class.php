<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/remote_actions.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (is_file(__DIR__ . '/../addons/cache/wpc-shim.php')) {
    include __DIR__ . '/../addons/cache/wpc-shim.php';
}


class wps_ic_remote_actions extends wps_ic {


  public function __construct() {
  }


  public function restore_all() {
    global $wps_ic, $wpdb;


    if ( ! defined('ABSPATH')) {
      
      require_once(dirname(__FILE__) . '/wp-load.php');
    }

    if ( ! function_exists('download_url')) {
      require_once(ABSPATH . "wp-admin" . '/includes/image.php');
      require_once(ABSPATH . "wp-admin" . '/includes/file.php');
      require_once(ABSPATH . "wp-admin" . '/includes/media.php');
    }

    if ( ! function_exists('update_option')) {
      require_once(ABSPATH . "wp-includes" . '/option.php');
    }

    
      $compressed_attachments = $wpdb->get_results(
          $wpdb->prepare(
              "
        SELECT p.ID
        FROM {$wpdb->prefix}posts p
        LEFT JOIN {$wpdb->prefix}postmeta pm
            ON pm.post_id = p.ID
        WHERE p.post_type = %s
          AND p.post_status = %s
          AND pm.meta_key = %s
          AND pm.meta_value = %s
        ORDER BY p.post_date DESC
        ",
              'attachment',        
              'inherit',           
              'wps_ic_compressed',
              'true'
          )
      );

    if ($compressed_attachments) {
      foreach ($compressed_attachments as $attachment) {
        $attachment_id = (int)$attachment->ID;

        $wps_ic->log->write_log($attachment_id, 'Restore Started');

        $compress_data  = get_post_meta($attachment_id, 'wps_ic_data', true);
        $original_image = get_post_meta($attachment_id, 'wps_ic_remote_img', true);

        if ($compress_data == 'not_able') {
          

          


          $thumbnailsUrl = site_url('?secret_key=' . $wps_ic::$api_key . '&thumbnails=true&attachment_ID=' . $attachment_id);
          $thumbnails = wpc_tls_request('wp_remote_get', $thumbnailsUrl, wpc_own_edge_request_args($thumbnailsUrl, ['timeout' => 2, 'blocking' => false, 'sslverify' => wpc_tls_loopback_sslverify($thumbnailsUrl, true)]));

          
          delete_post_meta($attachment_id, 'wps_ic_reset');
          delete_post_meta($attachment_id, 'wps_ic_times');
          delete_post_meta($attachment_id, 'wps_ic_compressed');
          delete_post_meta($attachment_id, 'wps_ic_data');
          delete_post_meta($attachment_id, 'wps_ic_cdn');
          delete_post_meta($attachment_id, 'wps_ic_in_bulk');
          delete_post_meta($attachment_id, 'wps_ic_compressing');
          delete_post_meta($attachment_id, 'wps_ic_restoring');

          
          $wpdb->update($wpdb->prefix . 'ic_compressed', ['restored' => '1'], ['attachment_ID' => $attachment_id]);

          
          $wps_ic->queue->remove_queue($attachment_id);

          
          $uploadfile  = get_attached_file($attachment_id);
          $attach_data = wp_generate_attachment_metadata($attachment_id, $uploadfile);
          wp_update_attachment_metadata($attachment_id, $attach_data);

        } else if ($original_image != '') {

          
          if ( ! preg_match('/https\:/', $original_image)) {
            
            $original_image = WPS_IC_APIURL . '?find_restore=' . $original_image;

            
            $call = wpc_tls_request('wp_remote_get', $original_image, ['timeout' => 25]);

            if (wp_remote_retrieve_response_code($call) == 200) {
              $body           = wp_remote_retrieve_body($call);
              $body           = json_decode($body);
              $original_image = $body->data;
            } else {
              
              $wps_ic->queue->remove_queue($attachment_id, false);
              $wps_ic->log->write_log($attachment_id, 'S3 not file');

              
              $uploadfile  = get_attached_file($attachment_id);
              $attach_data = wp_generate_attachment_metadata($attachment_id, $uploadfile);
              wp_update_attachment_metadata($attachment_id, $attach_data);

              continue;
            }
          }

          
          $file_data = get_attached_file($attachment_id);
          $file_name = basename($file_data);
          $file_path = str_replace($file_name, '', $file_data);

          
          clearstatcache();

          $tempfile = download_url($original_image, 60);

          if ($tempfile) {

            $wps_ic->log->write_log($attachment_id, 'Restore Unlink and Copy - Have original image #1507');
            $wps_ic->log->write_log($attachment_id, $original_image);
            $wps_ic->log->write_log($attachment_id, $file_path . $file_name);

            
            if ( ! copy($tempfile, $file_path . $file_name)) {
              $wps_ic->log->write_log($attachment_id, 'Restore Copy Failed');
            } else {
              
              
            }

            
            $uploadfile  = get_attached_file($attachment_id);
            $attach_data = wp_generate_attachment_metadata($attachment_id, $uploadfile);
            wp_update_attachment_metadata($attachment_id, $attach_data);

          } else {
            
            $wps_ic->queue->remove_queue($attachment_id, false);
            $wps_ic->log->write_log($attachment_id, 'S3 could not download ' . $original_image);
          }

          
          $wpdb->update($wpdb->prefix . 'ic_compressed', ['restored' => '1'], ['attachment_ID' => $attachment_id]);

          
          delete_post_meta($attachment_id, 'wps_ic_reset');
          delete_post_meta($attachment_id, 'wps_ic_times');
          delete_post_meta($attachment_id, 'wps_ic_compressed');
          delete_post_meta($attachment_id, 'wps_ic_data');
          delete_post_meta($attachment_id, 'wps_ic_cdn');
          delete_post_meta($attachment_id, 'wps_ic_in_bulk');
          delete_post_meta($attachment_id, 'wps_ic_compressing');
          delete_post_meta($attachment_id, 'wps_ic_restoring');
          delete_post_meta($attachment_id, 'wps_ic_started');

          
          $wps_ic->queue->remove_queue($attachment_id, false);

          $wps_ic->log->write_log($attachment_id, 'Restore Add Queue');

          
          $image_src = wp_get_attachment_image_src($attachment_id, 'full');

        } else if (empty($original_image)) {
          
          delete_post_meta($attachment_id, 'wps_ic_reset');
          delete_post_meta($attachment_id, 'wps_ic_times');
          delete_post_meta($attachment_id, 'wps_ic_compressed');
          delete_post_meta($attachment_id, 'wps_ic_data');
          delete_post_meta($attachment_id, 'wps_ic_cdn');
          delete_post_meta($attachment_id, 'wps_ic_in_bulk');
          delete_post_meta($attachment_id, 'wps_ic_compressing');
          delete_post_meta($attachment_id, 'wps_ic_restoring');

          
          $wpdb->update($wpdb->prefix . 'ic_compressed', ['restored' => '1'], ['attachment_ID' => $attachment_id]);

          
          $wps_ic->queue->remove_queue($attachment_id);

          
          $uploadfile  = get_attached_file($attachment_id);
          $attach_data = wp_generate_attachment_metadata($attachment_id, $uploadfile);
          wp_update_attachment_metadata($attachment_id, $attach_data);
        }
      }
    }

    wp_send_json_success('remote-restore-done');
  }


}
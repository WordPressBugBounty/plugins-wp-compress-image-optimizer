<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: integrations/themes/avada.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
if (!defined('ABSPATH')) {
    exit; 
}

class wpc_avada {

  public function __construct() {

  }

  public function runIntegration($html) {
    return $html;
  }

  public function delayBackgrounds($html) {

    return $html;
  }

}
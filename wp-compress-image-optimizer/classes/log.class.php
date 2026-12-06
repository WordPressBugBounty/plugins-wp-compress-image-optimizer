<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/log.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */



class wps_ic_log {

	public static $log_path;
	public static $debug;


	public function __construct($log_file = 'log') {
		$this::$log_path = WPS_IC_LOG . $log_file . '.txt';
	}


	public function write($log_file, $event, $message, $force = false) {

		if (!WPS_IC_DEBUG_LOG) {
			return;
		}

		if (empty($log_file)) {
			$log_file = $this::$log_path;
		}

		if ( ! file_exists($log_file)) {
			fopen($log_file, 'w');
		}

		$log = file_get_contents($log_file);

		if ($message == '-') {
			$log .= '--' . "\r\n";
		} else {
			if ( ! is_object($message) && ! is_object($event)) {
				$log .= '[' . date('d.m.Y H:i:s') . '] Event occured: ' . $event . ' - ' . $message . "\r\n";
			}
		}

		wpc_fs_put($log_file, $log);

	}


    public function logCachePurging($oldOptions, $newOptions, $message, $file = 'cachePurging') {
        if (!defined('WPS_IC_DEBUG_LOG') || !WPS_IC_DEBUG_LOG) {
            return;
        }

        $mask = function_exists('wpc_cflog_mask') ? 'wpc_cflog_mask' : function ($v) { return $v; };
        $this->write(WPS_IC_LOG . $file . '.txt', 'Cache Purged: ' . $message, 'Old Options: ' . print_r($mask($oldOptions), true) . ' - New Options: ' . print_r($mask($newOptions), true));
    }


}
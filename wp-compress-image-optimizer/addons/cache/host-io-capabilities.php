<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cache/host-io-capabilities.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

function wpc_df_io_list()
{
    return [
    'stream_socket_client' => 'missing', 'fsockopen' => 'missing', 'ini_get' => 'missing', 'ini_set' => 'missing',
    'ob_list_handlers' => 'missing', 'readfile' => 'missing', 'curl_exec' => 'missing', 'curl_multi_exec' => 'missing',
    'flush' => 'missing', 'usleep' => 'missing', 'sleep' => 'missing', 'error_log' => 'missing',
    ];
}

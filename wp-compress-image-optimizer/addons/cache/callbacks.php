<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cache/callbacks.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

class WPC_Callbacks
{
    public static function startOutput($owner, $method)
    {
        return ob_start([$owner, $method]);
    }

    public static function call($callback)
    {
        return call_user_func($callback);
    }

    public static function callWithValue($callback, $value)
    {
        return call_user_func($callback, $value);
    }
}

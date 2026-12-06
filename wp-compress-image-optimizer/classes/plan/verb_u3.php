<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan/verb_u3.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


class wps_ic_plan_verb_u3
{
    public static function bind($html, $device, array $items, callable $refuse)
    {
        wps_ic_plan_store::bindItems('asset', (string) $html, $device, $items, $refuse);
    }

    public static function apply($html, $device, array $items, callable $refuse, callable $write)
    {
        wps_ic_plan_store::applyItems('asset', $items, $refuse, $write);
        return $html;
    }
}

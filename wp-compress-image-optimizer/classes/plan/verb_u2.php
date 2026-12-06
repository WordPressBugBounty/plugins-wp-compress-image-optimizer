<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan/verb_u2.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


class wps_ic_plan_verb_u2
{
    public static function bind($html, $device, array $items, callable $refuse)
    {
        wps_ic_plan_store::bindItems('copy', (string) $html, $device, $items, $refuse);
    }

    public static function apply($html, $device, array $items, callable $refuse, callable $write)
    {
        wps_ic_plan_store::applyItems('copy', $items, $refuse, $write);
        return $html;
    }
}

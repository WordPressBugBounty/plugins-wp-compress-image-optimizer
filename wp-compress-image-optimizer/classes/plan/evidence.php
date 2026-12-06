<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan/evidence.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


class wps_ic_plan_evidence
{
    const HEURISTICS = ['fontawesome' => 'kit_reserve', 'jquery' => 'consumer_graph'];
    const VERIFIERS = ['kit_reserve' => 'kitReserve'];

    
    public static function lifts($heuristic, array $legs, $device)
    {
        $kind = self::HEURISTICS[$heuristic] ?? null;
        $verify = $kind === null ? null : (self::VERIFIERS[$kind] ?? null);
        if ($verify === null || !self::open()) { return false; }
        $ids = wps_ic_plan_verb_when::ids($legs);
        if ($ids === [] || count($ids) !== count($legs)) { return false; }
        foreach ($ids as $id) {
            $entry = wps_ic_plan_verb_when::entryOf($id);
            $ev = is_array($entry) && isset($entry['ev']) && is_array($entry['ev']) ? $entry['ev'] : null;
            if ($ev === null || $ev['kind'] !== $kind || !self::accepts($ev, $device)) { return false; }
        }
        return true;
    }

    
    public static function accepts(array $ev, $device)
    {
        $verify = self::VERIFIERS[$ev['kind']] ?? null;
        if ($verify === null || !self::open()) { return false; }
        if ($device !== null && $ev['leg'] !== ($device === 'mobile' ? 'm' : 'd')) { return false; }
        return self::$verify($ev);
    }

    private static function open()
    {
        foreach (['is_user_logged_in', 'is_cart', 'is_checkout'] as $closed) {
            if (function_exists($closed) && $closed()) { return false; }
        }
        return true;
    }

    private static function kitReserve(array $ev)
    {
        if (!class_exists('wps_ic_atf_observation', false) || !method_exists('wps_ic_atf_observation', 'kitReserve')) { return false; }
        $have = wps_ic_atf_observation::kitReserve($ev['leg']);
        return $have['gen'] !== '' && $have['h'] !== '' && hash_equals($have['gen'], $ev['gen']) && hash_equals($have['h'], $ev['h']);
    }
}

<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan/mask.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


class wps_ic_plan_mask
{
    const MAX_RULES = 8;
    const MAX_BODY_BYTES = 524288;
    const MAX_RENDER_BYTES = 2097152;
    const MAX_OPS = 100000;

    private static $bytes = 0;
    private static $ops = 0;
    private static $exceeded = false;
    private static $lastExceeded = false;

    public static function reset()
    {
        self::$bytes = 0;
        self::$ops = 0;
        self::$exceeded = false;
        self::$lastExceeded = false;
    }

    public static function stats()
    {
        return ['bytes' => self::$bytes, 'ops' => self::$ops, 'exceeded' => self::$exceeded, 'last_exceeded' => self::$lastExceeded];
    }

    public static function exceeded()
    {
        return self::$exceeded;
    }

    public static function lastExceeded()
    {
        return self::$lastExceeded;
    }

    public static function killed()
    {
        return (function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_plan_mask') === 1)
            || (function_exists('wpc_plan_killed') && wpc_plan_killed('mask'));
    }

    
    public static function fromPlan()
    {
        $read = class_exists('wps_ic_plan_envelope') ? wps_ic_plan_envelope::read() : ['st' => ''];
        if (($read['st'] ?? '') !== 'ok' || !property_exists($read['plan'], 'mask') || !is_array($read['plan']->mask)) { return []; }
        $out = [];
        foreach ($read['plan']->mask as $entry) {
            if (is_object($entry) && isset($entry->k, $entry->c, $entry->n) && is_string($entry->k) && $entry->k !== '' && is_int($entry->n) && $entry->n >= 0) {
                $out[] = [$entry->k, $entry->c, $entry->n];
                if (count($out) >= self::MAX_RULES) { break; }
            }
        }
        return $out;
    }

    
    public static function apply($body, array $mask, $keyOrder = false)
    {
        self::$lastExceeded = false;
        $body = (string) $body;
        if ($mask === []) { return $body; }
        $bounded = !self::killed();
        $length = strlen($body);
        if ($length === 0) { return $body; }
        if ($bounded && ($length > self::MAX_BODY_BYTES || self::$bytes + $length > self::MAX_RENDER_BYTES || self::$ops >= self::MAX_OPS)) {
            self::$lastExceeded = true;
            self::$exceeded = true;
            return $body;
        }
        $rules = [];
        $clipped = false;
        foreach ($mask as $entry) {
            if (!is_array($entry) || count($entry) < 3) { continue; }
            list($key, $class, $n) = $entry;
            $key = (string) $key;
            $n = (int) $n;
            if ($key === '' || $n < 0) { continue; }
            if ($bounded && count($rules) >= self::MAX_RULES) {
                $clipped = true;
                break;
            }
            $rules[] = ['key' => $key, 'key_len' => strlen($key), 'set' => $class === 'hex' ? '0123456789abcdef' : 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789', 'n' => $n, 'hit' => null, 'scan' => 0];
        }
        if ($rules === []) { return $body; }
        if ($clipped) {
            self::$lastExceeded = true;
            self::$exceeded = true;
        }
        if ($bounded) { self::$bytes += $length; }
        $ruleCount = count($rules);
        $out = '';
        $from = 0;
        while ($from < $length) {
            $best = null;
            foreach ($rules as &$rule) {
                if ($rule['hit'] === null || ($rule['hit'] !== false && $rule['hit'][0] < $from)) {
                    $rule['hit'] = false;
                    $search = $rule['scan'] > $from ? $rule['scan'] : $from;
                    while ($search <= $length && ($at = strpos($body, $rule['key'], $search)) !== false) {
                        if ($bounded && self::$ops >= self::MAX_OPS) {
                            unset($rule);
                            self::$lastExceeded = true;
                            self::$exceeded = true;
                            return $body;
                        }
                        if ($bounded) { self::$ops++; }
                        $start = $at + $rule['key_len'];
                        $search = $at + 1;
                        if ($keyOrder || strspn($body, $rule['set'], $start, $rule['n'] + 1) === $rule['n']) {
                            $rule['hit'] = [$at, $start];
                            break;
                        }
                    }
                    $rule['scan'] = $search;
                }
                if ($rule['hit'] !== false && ($best === null || $rule['hit'][0] < $best[0])) { $best = [$rule['hit'][0], $rule['hit'][1], $rule['n'], $rule['set']]; }
            }
            unset($rule);
            if ($best === null) { break; }
            if ($bounded && self::$ops + $ruleCount > self::MAX_OPS) {
                self::$ops = self::MAX_OPS;
                self::$lastExceeded = true;
                self::$exceeded = true;
                return $body;
            }
            if ($bounded) { self::$ops += $ruleCount; }
            if ($keyOrder && strspn($body, $best[3], $best[1], $best[2] + 1) !== $best[2]) {
                $out .= substr($body, $from, $best[0] + 1 - $from);
                $from = $best[0] + 1;
                continue;
            }
            $out .= substr($body, $from, $best[1] - $from) . str_repeat('0', $best[2]);
            $from = $best[1] + $best[2];
        }
        return $out . substr($body, $from);
    }
}

<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cache/gen-executor.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
if (!defined('ABSPATH')) {
    exit;
}

const WPC_DISPATCH_POLICY_JOB = 'policy:exec';
const WPC_DISPATCH_POLICY_SOURCE = 'policy-exec';
const WPC_DISPATCH_POLICY_STAMP = 'policy_exec';

if (!function_exists('wpc_gen_executor_args')) {
    function wpc_gen_executor_args(array $args, string $urlKey = ''): array
    {
        unset($args['exec']);
        if (!function_exists('wpc_policy_cohort')) {
            return $args;
        }
        try {
            if (!class_exists('wps_ic_plan_envelope')) {
                return $args;
            }
            if ($urlKey === '' && isset($args['url']) && is_string($args['url']) && method_exists('wps_ic_url_key', 'keyFor')) {
                $urlKey = (string) (new wps_ic_url_key())->keyFor($args['url']);
            }
            $exec = wp_json_encode(wps_ic_plan_envelope::exec($urlKey));
            if (is_string($exec)) {
                $args['exec'] = $exec;
            }
        } catch (\Throwable $e) {
        }
        return $args;
    }
}

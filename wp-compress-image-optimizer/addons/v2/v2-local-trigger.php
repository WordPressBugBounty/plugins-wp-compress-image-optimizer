<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/v2/v2-local-trigger.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


if (!defined('ABSPATH')) {
    exit;
}

if (!defined('WPC_LOCAL_TRIGGER_OPTION')) {
    define('WPC_LOCAL_TRIGGER_OPTION', 'wpc_local_trigger');
}

if (!function_exists('wpc_local_trigger_pending')) {

    function wpc_local_trigger_pending($op = '', $a = null, $b = null)
    {
        static $pending = ['sent' => 0, 'why' => null, 'weak' => true, 'land' => null];
        static $armed = false;
        if ($op === 'take') {
            $armed = false;
            $out = $pending;
            $pending = ['sent' => 0, 'why' => null, 'weak' => true, 'land' => null];
            return $out;
        }
        if ($op === '') {
            return $pending;
        }
        if ($op === 'sent') {
            $pending['sent'] = (int) round(microtime(true) * 1000);
            $pending['why'] = '';
            $pending['weak'] = false;
        } elseif ($op === 'why') {
            if ($pending['sent'] === 0 && ($pending['why'] !== 'spooled' || $a === 'spooled')) {
                $pending['why'] = (string) $a;
                $pending['weak'] = (bool) $b;
            }
        } elseif ($op === 'land') {
            $pending['land'] = [(int) round(microtime(true) * 1000), (int) $a, (string) $b];
        }
        if (!$armed && function_exists('register_shutdown_function')) {
            $armed = true;
            register_shutdown_function('wpc_local_trigger_flush');
        }
        return $pending;
    }

    function wpc_local_trigger_sent()
    {
        wpc_local_trigger_pending('sent');
    }

    function wpc_local_trigger_answered($code)
    {
        $code = (int) $code;
        if ($code >= 200 && $code < 300) {
            wpc_local_trigger_sent();
            return;
        }
        wpc_local_trigger_refused($code === 0 ? 'transport_failed' : 'http_' . $code);
    }

    function wpc_local_trigger_refused($reason, $weak = false)
    {
        $reason = strtolower(preg_replace('/[^a-z0-9]+/i', '_', (string) $reason));
        $reason = trim(substr($reason, 0, 48), '_');
        if ($reason !== '') {
            wpc_local_trigger_pending('why', $reason, $weak);
        }
    }

    function wpc_local_trigger_landed($imageID, $format)
    {
        $imageID = (int) $imageID;
        $format = strtolower(substr(preg_replace('/[^a-z0-9]+/i', '', (string) $format), 0, 12));
        if ($imageID > 0 && $format !== '') {
            wpc_local_trigger_pending('land', $imageID, $format);
        }
    }

    function wpc_local_trigger_stored()
    {
        $row = function_exists('get_option') ? get_option(WPC_LOCAL_TRIGGER_OPTION, []) : [];
        $row = is_array($row) ? $row : [];
        $land = isset($row['land']) && is_array($row['land']) ? array_values($row['land']) : [];
        return [
            'sent' => isset($row['sent']) ? max(0, (int) $row['sent']) : 0,
            'why'  => isset($row['why']) && is_string($row['why']) ? substr($row['why'], 0, 48) : '',
            'land' => count($land) === 3 ? [max(0, (int) $land[0]), max(0, (int) $land[1]), substr((string) $land[2], 0, 12)] : [0, 0, ''],
            'wts'  => isset($row['wts']) ? max(0, (int) $row['wts']) : 0,
        ];
    }

    function wpc_local_trigger_flush()
    {
        try {
            $now = wpc_local_trigger_pending('take');
            if ($now['sent'] === 0 && $now['why'] === null && $now['land'] === null) {
                return false;
            }
            if (!function_exists('get_option') || !function_exists('update_option')) {
                return false;
            }
            $was = wpc_local_trigger_stored();
            $row = $was;
            if ($now['sent'] > 0) {
                $row['sent'] = $now['sent'];
            }
            if ($now['why'] !== null && $now['why'] !== $was['why'] && !($now['weak'] && $was['why'] === 'spooled')
                && !($now['weak'] && $was['why'] !== '' && time() - $was['wts'] < 3600 && time() >= $was['wts'])) {
                $row['why'] = (string) $now['why'];
                $row['wts'] = time();
            }
            if ($now['land'] !== null) {
                $row['land'] = $now['land'];
            }
            if ($row === $was) {
                return false;
            }
            update_option(WPC_LOCAL_TRIGGER_OPTION, $row, true);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    function wpc_local_trigger_state()
    {
        $row = wpc_local_trigger_stored();
        return [
            'v'              => 1,
            'last_sent_ts'   => $row['sent'],
            'not_sent_reason' => $row['why'],
            'last_land'      => ['ts' => $row['land'][0], 'imageID' => $row['land'][1], 'format' => $row['land'][2]],
            'last_ask'       => null,
            'deferred'       => null,
            'counts_7d'      => null,
        ];
    }
}

<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/delay_v6_flags.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */
























trait WpcDelayV6Flags
{
    
    public static function wpc_v6_flag_names()
    {
        return [
            'foldForm'      => 'fold_form',      
            'preloader'     => 'preloader',      
            'foldImages'    => 'fold_images',    
            'menuOutcome'   => 'menu_outcome',   
        ];
    }

    
    public static function wpc_v6_on($value)
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on', 'enabled'], true);
        }
        return false;
    }

    
    public static function wpc_v6_killed()
    {
        if (defined('WPC_DELAY_V6_OFF') && WPC_DELAY_V6_OFF) {
            return true;
        }
        if (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_delay_v6') === 1) {
            return true;
        }
        return function_exists('apply_filters') && !self::wpc_v6_on(apply_filters('wpc_delay_v6', true));
    }

    
    public static function wpc_v6_flag_on($suffix)
    {
        if (self::wpc_v6_killed()) {
            return false;
        }
        $suffix = (string) $suffix;
        $on = function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('delay_v6_' . $suffix) === 1;
        if (function_exists('apply_filters')) {
            $on = self::wpc_v6_on(apply_filters('wpc_delay_v6_' . $suffix, $on));
        }
        return $on;
    }

    
    public static function wpc_v6_runtime_flags()
    {
        
        if (!is_file(__DIR__ . '/../assets/js/v6/delay-v3-loader.min.js')) {
            return [];
        }
        $flags = [];
        $any = false;
        foreach (self::wpc_v6_flag_names() as $key => $suffix) {
            $flags[$key] = self::wpc_v6_flag_on($suffix) ? 1 : 0;
            $any = $any || $flags[$key] === 1;
        }
        return $any ? $flags : [];
    }

    
    public static function wpc_v6_config($cfg)
    {
        $flags = self::wpc_v6_runtime_flags();
        if ($flags && is_array($cfg)) {
            $cfg['v6'] = $flags;
        }
        return $cfg;
    }

    




    public static function wpc_v6_bootstrap_tag($v6 = [])
    {
        if (!is_array($v6) || (empty($v6['foldImages']) && empty($v6['preloader']))) {
            return '';
        }
        static $code = null;
        if ($code === null) {
            $file = __DIR__ . '/../assets/js/v6/delay-v6-fold.min.js';
            $code = is_file($file) ? (string) @file_get_contents($file) : '';
            if (stripos($code, '</script') !== false) {
                $code = '';
            }
        }
        if ($code === '') {
            return '';
        }
        $fold = ['foldImages' => empty($v6['foldImages']) ? 0 : 1, 'preloader' => empty($v6['preloader']) ? 0 : 1];
        return '<script id="wpc-v6-fold" data-no-optimize="1">window.wpcV6Flags=' . json_encode($fold) . ';' . $code . '</script>';
    }

    
    public static function wpc_v6_loader_dir($v6)
    {
        return $v6 ? 'assets/js/v6/' : 'assets/js/';
    }
}

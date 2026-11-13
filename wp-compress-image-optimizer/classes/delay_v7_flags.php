<?php
/** v7 additions to v6. All switches default off; each uses the loaded policy cohort and a filter. */
trait WpcDelayV7Flags
{
    public static function wpc_v7_flag_names()
    {
        return [
            'atfWidgets' => 'atf_widgets',
            'diviMenuGuard' => 'divi_menu_guard',
            'heavyChain' => 'heavy_chain',
            'menuResizeGuard' => 'menu_resize_guard',
            'errorNotLive' => 'error_not_live',
        ];
    }

    public static function wpc_v7_on($value)
    {
        if (is_bool($value)) { return $value; }
        if (is_int($value) || is_float($value)) { return $value == 1; }
        return is_string($value) && in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on', 'enabled'], true);
    }

    public static function wpc_v7_flag_on($suffix)
    {
        if ((defined('WPC_DELAY_V7_OFF') && WPC_DELAY_V7_OFF)
            || (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_delay_v7') === 1)
            || (function_exists('apply_filters') && !self::wpc_v7_on(apply_filters('wpc_delay_v7', true)))) {
            return false;
        }
        $on = function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('delay_v7_' . $suffix) === 1;
        return function_exists('apply_filters') ? self::wpc_v7_on(apply_filters('wpc_delay_v7_' . $suffix, $on)) : $on;
    }

    public static function wpc_v7_runtime_flags()
    {
        static $cached = null;
        if ($cached !== null) { return $cached; }
        if (!is_file(__DIR__ . '/../assets/js/v7/delay-v3-loader.min.js')
            || !is_file(__DIR__ . '/../assets/js/v7/delay-v7-dom.min.js')) { return $cached = []; }
        $flags = [];
        foreach (self::wpc_v7_flag_names() as $key => $suffix) { $flags[$key] = self::wpc_v7_flag_on($suffix) ? 1 : 0; }
        return $cached = array_filter($flags) ? $flags : [];
    }

    public static function wpc_v7_config($cfg)
    {
        $flags = self::wpc_v7_runtime_flags();
        if ($flags && is_array($cfg)) { $cfg['v7'] = $flags; }
        return $cfg;
    }

    public static function wpc_v7_bootstrap_tag($flags = [])
    {
        if (empty($flags['diviMenuGuard']) && empty($flags['menuResizeGuard'])) { return ''; }
        $file = __DIR__ . '/../assets/js/v7/delay-v7-dom.min.js';
        $code = is_file($file) ? (string) file_get_contents($file) : '';
        if ($code === '' || stripos($code, '</script') !== false) { return ''; }
        // Own flags let the eager helper work even if another optimizer parks the registry.
        $dom = ['diviMenuGuard' => empty($flags['diviMenuGuard']) ? 0 : 1, 'menuResizeGuard' => empty($flags['menuResizeGuard']) ? 0 : 1];
        return '<script id="wpc-v7-dom" data-no-optimize="1">window.wpcV7Flags=' . json_encode($dom) . ';' . $code . '</script>';
    }
}

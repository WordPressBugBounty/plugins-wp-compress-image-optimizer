<?php
/**
 * Delay JS loader v6: opt-in mechanisms. Every one is OFF until switched on.
 *
 * Switching one on (any of these; the filter has the last word):
 *   - cohort   delay_v6_<name> = 1   the plugin's own staged-rollout switch (an unlisted cohort is treated as render-changing, so a flip re-renders cached pages)
 *   - filter   wpc_delay_v6_<name>   receives the decision so far (cohort), returns the final value
 * <name> is one of the suffixes in wpc_v6_flag_names().
 *
 * Kill switch (any one of these; it wins over every switch above):
 *   - constant WPC_DELAY_V6_OFF
 *   - cohort   off_delay_v6 = 1
 *   - filter   wpc_delay_v6          returning anything but an explicit on-value (return false to kill)
 *
 * Reader: only an explicit on-value is on. "false", "no", "off", "0", "", null, an array and an unknown word are all OFF
 * (a PHP truthiness cast of the stored string would switch "false" ON).
 *
 * With every switch off nothing is added to the page: no config key, no extra script, and the loader is the stock
 * assets/js/delay-v3-loader.min.js (same bytes, same name, same copy under uploads). With at least one switch on the page
 * carries wpcDelayV3Cfg.v6 = {key: 0|1, ...} and names assets/js/v6/delay-v3-loader.min.js: the stock loader source built with the
 * v6 hooks on (./build-loader.sh). Its uploads copy keeps the stock name pattern
 * delay-v3-loader-<version>-<hash>.min.js, so every reader of that name keeps working. foldImages and preloader are served by a small
 * inline helper (assets/js/v6/delay-v6-fold.min.js) that does not depend on the loader.
 */
trait WpcDelayV6Flags
{
    /** Runtime key (read by the loader) => filter / cohort suffix. The order is the emitted order. */
    public static function wpc_v6_flag_names()
    {
        return [
            'nativeDetails' => 'native_details', // M7: a tap on <details><summary> is never replayed
            'foldForm'      => 'fold_form',      // G: a Forminator form above the fold gets its script family early
            'preloader'     => 'preloader',      // M8: a full-screen decorative preloader is released at load
            'foldImages'    => 'fold_images',    // C: above-the-fold images parked behind a delayed lazy loader get their file at load
            'menuOutcome'   => 'menu_outcome',   // M1/M1b: one outcome-checked replay for a hamburger the stock selector misses (tier2)
        ];
    }

    /** True only for an explicit on-value. Never a PHP truthiness cast. */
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

    /** True while the kill switch is pulled: no v6 key, no v6 loader, the page is the stock page. */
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

    /** One mechanism's switch by its suffix, with the kill switch applied. */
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

    /** The loader's switches as {key: 0|1}, or [] when none is on (then the page carries no v6 trace at all). */
    public static function wpc_v6_runtime_flags()
    {
        // A partial deploy without the v6 loader must fall back to the stock page; never name a file that is not there.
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

    /** $cfg with the v6 switches added, or $cfg untouched when none is on. */
    public static function wpc_v6_config($cfg)
    {
        $flags = self::wpc_v6_runtime_flags();
        if ($flags && is_array($cfg)) {
            $cfg['v6'] = $flags;
        }
        return $cfg;
    }

    /**
     * The inline fold helper (foldImages, preloader) for a page whose v6 switches include either of them, else ''.
     * It is inline and marked data-no-optimize so it neither costs a request nor can another optimizer hold it, and it reads its own
     * switches (window.wpcV6Flags), not the delay config: another optimizer can hold the registry and the loader until a gesture.
     */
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

    /** The directory under the plugin that holds the loader a page names: the stock one, or the v6 build when $v6 is true. */
    public static function wpc_v6_loader_dir($v6)
    {
        return $v6 ? 'assets/js/v6/' : 'assets/js/';
    }
}

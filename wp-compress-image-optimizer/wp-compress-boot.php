<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: wp-compress-boot.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
if (!function_exists('wpc_rung_original_suffixes')) {
    function wpc_rung_original_suffixes()
    {
        static $suffixes;
        if ($suffixes !== null) {
            return $suffixes;
        }
        $suffixes = [];
        foreach (['', '-scaled'] as $prefix) {
            foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
                $spellings = [''];
                foreach (str_split($ext) as $letter) {
                    $next = [];
                    foreach ($spellings as $spelling) {
                        $next[] = $spelling . $letter;
                        $next[] = $spelling . strtoupper($letter);
                    }
                    $spellings = $next;
                }
                foreach (array_unique(array_merge([$ext, strtoupper($ext), ucfirst($ext)], $spellings)) as $spelling) {
                    $suffixes[] = $prefix . '.' . $spelling;
                }
            }
        }
        return $suffixes;
    }
}

if (!function_exists('wpc_rung_originals_on_disk')) {
    function wpc_rung_originals_on_disk($stem)
    {
        foreach (wpc_rung_original_suffixes() as $suffix) {
            if (@is_file($stem . $suffix)) {
                yield $suffix;
            }
        }
    }
}

if (!function_exists('wpc_plugin_boot_manifest')) {

    function wpc_plugin_boot_manifest($lane = '')
    {
        $shared = ['wp-compress-core.php', 'classes/lazy_verdict.class.php'];
        $early = [
            'addons/cache/wpc-tls.php',
            'classes/cache.class.php',
            'classes/requests.class.php',
            'addons/cdn/fast404-guard.php',
            'addons/v2/v2-fast-404.php',
        ];
        $cron = [
            'wp-compress-cron.php',
            'defines.php',
            'debug.php',
            'classes/branding.php',
            'addons/v2/v2-bootstrap.php',
        ];
        if ($lane !== '') {
            return array_merge($shared, $lane === 'cron' ? $cron : $early);
        }
        return array_merge($shared, $early, $cron, [
            'addons/bgLazy/bgLazy.class.php',
            'addons/cache/advancedCache.php',
            'addons/cache/beacon.php',
            'addons/cache/cacheHtml.php',
            'addons/cache/callbacks.php',
            'addons/cache/settings-save.php',
            'addons/cache/crit-leg-reopen.php',
            'addons/cache/gen-executor.php',
            'addons/cache/host-admission.php',
            'addons/cache/host-cache-purge.php',
            'addons/cache/host-capabilities.php',
            'addons/cache/host-io-capabilities.php',
            'addons/cache/html-br-land.php',
            'addons/cache/link-preset.php',
            'addons/cache/warm.php',
            'addons/cache/wpc-fs.php',
            'addons/cache/wpc-keep.php',
            'addons/cache/wpc-shim.php',
            'addons/cache/wpc-trace.php',
            'addons/cdn/atf-wire-clear.php',
            'addons/cdn/cdn-rewrite.php',
            'addons/cdn/corp-guard.php',
            'addons/cdn/csp-policy.php',
            'addons/cdn/css-url-zoneify.php',
            'addons/cdn/delivery-resolver.php',
            'addons/cdn/img-lqip.php',
            'addons/cdn/modern-delivery.php',
            'addons/cdn/missing-family-faces.php',
            'addons/cdn/negotiated-delivery.php',
            'addons/cdn/render-pipeline.php',
            'addons/cdn/rewriteLogic.php',
            'addons/cdn/si-reserve.php',
            'addons/cf-sdk/cf-sdk.php',
            'addons/criticalCss/criticalCss-v2.php',
            'addons/criticalCss/criticalCss.php',
            'addons/criticalCss/css-lanes.php',
            'addons/debug/db-health.php',
            'addons/doctor/compartment.php',
            'addons/doctor/compartments/assets.php',
            'addons/doctor/compartments/cache.php',
            'addons/doctor/compartments/crit.php',
            'addons/doctor/compartments/logs.php',
            'addons/doctor/compartments/render.php',
            'addons/doctor/compartments/site.php',
            'addons/doctor/context.php',
            'addons/doctor/doctor.php',
            'addons/fonts/fonts.class.php',
            'addons/legacy/compress.php',
            'addons/legacy/restore-plan.php',
            'addons/minify/html.php',
            'addons/offloading/offloading.class.php',
            'addons/rail/rail.php',
            'addons/v2/origin-reach.php',
            'addons/v2/v2-callback.php',
            'addons/v2/v2-capabilities.php',
            'addons/v2/v2-client.php',
            'addons/v2/v2-cmd-census.php',
            'addons/v2/v2-concurrency.php',
            'addons/v2/v2-config-sync.php',
            'addons/v2/v2-customer-purge.php',
            'addons/v2/v2-delivery-verify.php',
            'addons/v2/v2-direct-entry.php',
            'addons/v2/v2-html-cache-purge.php',
            'addons/v2/v2-inbound.php',
            'addons/v2/v2-journal.php',
            'addons/v2/v2-landed.php',
            'addons/v2/v2-lazy-cdn.php',
            'addons/v2/v2-lcp-health.php',
            'addons/v2/v2-lcp-nocache.php',
            'addons/v2/v2-level.php',
            'addons/v2/v2-local-trigger.php',
            'addons/v2/v2-natural-url-buffer.php',
            'addons/v2/v2-policy.php',
            'addons/v2/v2-pull-manifest.php',
            'addons/v2/v2-pull.php',
            'addons/v2/v2-recovery.php',
            'addons/v2/v2-rendered-width-beacon.php',
            'addons/v2/v2-report-stamp.php',
            'addons/v2/v2-rung-intercept.php',
            'addons/v2/v2-sd-activity.php',
            'addons/v2/v2-service.php',
            'addons/v2/v2-signed-header.php',
            'addons/v2/v2-sized-spool.php',
            'addons/v2/v2-sized-trigger.php',
            'addons/v2/v2-sse.php',
            'addons/v2/v2-store.php',
            'addons/v2/v2-telemetry.php',
            'addons/v2/v2-trigger-scanner.php',
            'addons/v2/v2-variant-identity.php',
            'addons/v2/v2-wake.php',
            'addons/vitals/v.php',
            'addons/vitals/vitals.php',
            'classes/ajax.class.php',
            'classes/amp.class.php',
            'classes/asset_version.class.php',
            'classes/atf_observation.class.php',
            'classes/cache-integrations.class.php',
            'classes/cf_rules.class.php',
            'classes/cname.class.php',
            'classes/combine_css.class.php',
            'classes/combine_js.class.php',
            'classes/comms.class.php',
            'classes/compress.class.php',
            'classes/config.class.php',
            'classes/connect.class.php',
            'classes/controller.class.php',
            'classes/crit_corpus.class.php',
            'classes/crit_snapshot.class.php',
            'classes/delay_v6_flags.php',
            'classes/delay_v7_atf.php',
            'classes/delay_v7_flags.php',
            'classes/enqueues.class.php',
            'classes/hero_land.class.php',
            'classes/htaccess.class.php',
            'classes/image_doctor.class.php',
            'classes/image_library.class.php',
            'classes/image_optimize.class.php',
            'classes/image_sizing.class.php',
            'classes/image_variants.class.php',
            'classes/integrations.class.php',
            'classes/jquery_dependency.class.php',
            'classes/js_delay.class.php',
            'classes/js_delay_v2.class.php',
            'classes/js_delay_v3.class.php',
            'classes/local.class.php',
            'classes/log.class.php',
            'classes/logger.class.php',
            'classes/mainwp.class.php',
            'classes/media_library_live.class.php',
            'classes/menu.class.php',
            'classes/modes.class.php',
            'classes/mu.class.php',
            'classes/notices.class.php',
            'classes/oEmbed.class.php',
            'classes/options.class.php',
            'classes/picture_wrap.class.php',
            'classes/plan.class.php',
            'classes/plan/evidence.php',
            'classes/plan/mask.php',
            'classes/plan/tag.php',
            'classes/plan/verb_attr.php',
            'classes/plan/verb_cv_sections.php',
            'classes/plan/verb_head.php',
            'classes/plan/verb_loader.php',
            'classes/plan/verb_poster_after_lcp.php',
            'classes/plan/verb_u1.php',
            'classes/plan/verb_u2.php',
            'classes/plan/verb_u3.php',
            'classes/plan/verb_u7.php',
            'classes/plan/verb_u9.php',
            'classes/plan/verb_when.php',
            'classes/plan_dispatch.class.php',
            'classes/plan_envelope.class.php',
            'classes/plan_rules.class.php',
            'classes/plan_store.class.php',
            'classes/preload_warmup.class.php',
            'classes/queue.class.php',
            'classes/remote_restore.class.php',
            'classes/script_graph.class.php',
            'classes/self_update.class.php',
            'classes/speculation_rules.class.php',
            'classes/stats.class.php',
            'classes/templates.class.php',
            'classes/upgrader.class.php',
            'classes/users.class.php',
            'classes/visitor_mode.class.php',
            'integrations/elementor.php',
            'integrations/themes/theme.integrations.php',
            'traits/agency.php',
            'traits/excludes.php',
            'traits/url_key.php',
            'wp-compress-boot.php',
            'wp-compress-cli.php',
        ]);
    }
}
if (!function_exists('wpc_plugin_boot_missing_files')) {

    function wpc_plugin_boot_missing_files($fresh = false)
    {
        static $missing = null;
        if ($missing !== null && !$fresh) {
            return $missing;
        }
        if ($fresh) {
            clearstatcache(true);
        }
        $files = wpc_plugin_boot_manifest();
        $missing = [];
        foreach ($files as $file) {
            if (!is_readable(__DIR__ . '/' . $file)) {
                $missing[] = $file;
            }
        }
        return $missing;
    }
}
if (!function_exists('wpc_plugin_boot_stand_down')) {

    function wpc_plugin_boot_stand_down(array $missing)
    {
        if (isset($GLOBALS['wpc_plugin_boot_scope'])) {
            $GLOBALS['wpc_plugin_boot_scope']['missing'] = $missing;
            throw new RuntimeException(implode(', ', $missing));
        }
        if (!empty($GLOBALS['wpc_plugin_tree_incomplete'])) {
            return;
        }
        $GLOBALS['wpc_plugin_tree_incomplete'] = $missing;
        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI', false) && method_exists('WP_CLI', 'warning')) {
            WP_CLI::warning('WP Compress stood down: plugin files are missing or incomplete (' . implode(', ', array_slice($missing, 0, 5)) . (count($missing) > 5 ? ', ...' : '') . '). Reinstall or update the plugin.');
        }
        wpc_plugin_boot_rollback();
        if (function_exists('wpc_plugin_tree_register_repair')) {
            wpc_plugin_tree_register_repair($missing);
        } elseif (function_exists('wpc_plugin_tree_stand_down')) {
            wpc_plugin_tree_stand_down($missing);
        }
    }
}
if (!function_exists('wpc_plugin_boot_ready')) {

    function wpc_plugin_boot_ready($lane = 'early')
    {
        static $ready = [];
        if (!empty($GLOBALS['wpc_plugin_tree_incomplete'])) {
            return false;
        }
        if (isset($ready[$lane])) {
            return true;
        }
        if ($lane !== 'early') {
            $missing = wpc_plugin_boot_missing_files();
            if ($missing) {
                wpc_plugin_boot_stand_down($missing);
                return false;
            }
            return $ready[$lane] = true;
        }
        $files = wpc_plugin_boot_manifest($lane);
        $files[] = 'wp-compress.php';
        foreach ($files as $file) {
            if (!is_readable(__DIR__ . '/' . $file)) {
                $missing = isset($GLOBALS['wpc_plugin_boot_scope']) ? [] : wpc_plugin_boot_missing_files(true);
                wpc_plugin_boot_stand_down($missing ?: [$file]);
                return false;
            }
        }
        return $ready[$lane] = true;
    }
}
if (!function_exists('wpc_plugin_boot_hooks')) {
    function wpc_plugin_boot_hooks()
    {
        $hooks = [];
        foreach ($GLOBALS['wp_filter'] ?? [] as $tag => $hook) {
            if ($hook instanceof WP_Hook) {
                $hooks[$tag] = $hook->callbacks;
            }
        }
        return $hooks;
    }
}
if (!function_exists('wpc_plugin_boot_rollback')) {
    function wpc_plugin_boot_rollback()
    {
        foreach ($GLOBALS['wpc_plugin_boot_hooks'] ?? [] as $tag => $priorities) {
            foreach ($priorities as $priority => $callbacks) {
                foreach ($callbacks as $id => $change) {
                    $current = $GLOBALS['wp_filter'][$tag]->callbacks[$priority][$id] ?? null;
                    if ($current === $change['added']) {
                        remove_filter($tag, $current['function'], $priority);
                        if ($change['previous'] !== null) {
                            $previous = $change['previous'];
                            add_filter($tag, $previous['function'], $priority, $previous['accepted_args']);
                        }
                    }
                }
            }
        }
        foreach ($GLOBALS['wpc_plugin_boot_autoloaders'] ?? [] as $loader) {
            spl_autoload_unregister($loader);
        }
        unset($GLOBALS['wpc_plugin_boot_hooks'], $GLOBALS['wpc_plugin_boot_autoloaders']);
    }
}
if (!function_exists('wpc_plugin_boot_start')) {
    function wpc_plugin_boot_start()
    {
        if (!empty($GLOBALS['wpc_plugin_tree_incomplete'])) {
            return false;
        }
        $GLOBALS['wpc_plugin_boot_scope'] = [
            'hooks' => wpc_plugin_boot_hooks(),
            'autoloaders' => spl_autoload_functions() ?: [],
            'buffer_level' => ob_get_level(),
            'display_errors' => ini_get('display_errors'),
            'error_reporting' => error_reporting(),
        ];
        $previous = set_error_handler(function ($severity, $message, $file, $line, ...$context) use (&$previous) {
            if ($severity === E_WARNING
                && preg_match('/^include(?:_once)?\((.+)\): Failed to open stream:/i', $message, $path)
                && strpos($path[1], __DIR__ . '/') === 0) {
                $GLOBALS['wpc_plugin_boot_scope']['failed_file'] = substr($path[1], strlen(__DIR__) + 1);
                throw new ErrorException($message, 0, $severity, $file, $line);
            }
            $capture = $GLOBALS['wpc_plugin_boot_scope']['error_handler'] ?? null;
            if ($capture) {
                $capture($severity, $message, $file, $line);
            }
            return $previous ? $previous($severity, $message, $file, $line, ...$context) : false;
        }, E_WARNING | E_NOTICE | E_DEPRECATED);
        return true;
    }
}
if (!function_exists('wpc_plugin_boot_torn_files')) {
    function wpc_plugin_boot_torn_files($error)
    {
        $members = wpc_plugin_boot_manifest();
        if ($error instanceof ParseError) {
            $path = $error->getFile();
            $file = strpos($path, __DIR__ . '/') === 0 ? substr($path, strlen(__DIR__) + 1) : '';
            if (!in_array($file, $members, true)) {
                return [];
            }
            $members = [$file];
        }
        $manifest = __DIR__ . '/classes/boot-file-sizes.json';
        $sizes = is_file($manifest) && is_readable($manifest) ? json_decode((string) @file_get_contents($manifest), true) : [];
        $torn = [];
        foreach ($members as $file) {
            $size = @filesize(__DIR__ . '/' . $file);
            $expected = $sizes[$file] ?? null;
            if ($size === 0 || ($size !== false && is_int($expected) && $expected > 0 && $size !== $expected)) {
                $torn[] = $file;
            }
        }
        return $torn;
    }
}
if (!function_exists('wpc_plugin_boot_finish')) {
    function wpc_plugin_boot_finish($error = null)
    {
        restore_error_handler();
        $scope = $GLOBALS['wpc_plugin_boot_scope'];
        unset($GLOBALS['wpc_plugin_boot_scope']);
        foreach (wpc_plugin_boot_hooks() as $tag => $priorities) {
            if (isset($scope['hooks'][$tag]) && $priorities === $scope['hooks'][$tag]) {
                continue;
            }
            foreach ($priorities as $priority => $callbacks) {
                foreach ($callbacks as $id => $callback) {
                    $previous = $scope['hooks'][$tag][$priority][$id] ?? null;
                    if ($previous !== $callback) {
                        $first = $GLOBALS['wpc_plugin_boot_hooks'][$tag][$priority][$id] ?? null;
                        $GLOBALS['wpc_plugin_boot_hooks'][$tag][$priority][$id] = [
                            'added' => $callback,
                            'previous' => $first === null ? $previous : $first['previous'],
                        ];
                    }
                }
            }
        }
        foreach (spl_autoload_functions() ?: [] as $loader) {
            if (!in_array($loader, $scope['autoloaders'], true)) {
                $GLOBALS['wpc_plugin_boot_autoloaders'][] = $loader;
            }
        }
        $suspect = $scope['failed_file'] ?? $GLOBALS['wpc_plugin_dependency_failure'] ?? null;
        $missing = $error !== null || $suspect !== null || isset($scope['missing'])
            ? wpc_plugin_boot_missing_files(true) : [];
        if (!$missing && isset($scope['failed_file'])) {
            $missing = [$scope['failed_file']];
        }
        if (!$missing && isset($scope['missing'])) {
            $missing = $scope['missing'];
        }
        if (!$missing && !empty($GLOBALS['wpc_plugin_dependency_failure'])) {
            $missing = [$GLOBALS['wpc_plugin_dependency_failure']];
        }
        if (!$missing && $error !== null) {
            $missing = wpc_plugin_boot_torn_files($error);
        }
        if ($missing) {
            if (function_exists('ini_set')) {
                ini_set('display_errors', (string) $scope['display_errors']);
            }
            error_reporting($scope['error_reporting']);
            while (ob_get_level() > $scope['buffer_level'] && ob_end_clean()) {
            }
            wpc_plugin_boot_stand_down($missing);
            return false;
        }
        if ($error !== null) {
            throw $error;
        }
        if (isset($scope['error_handler'])) {
            set_error_handler($scope['error_handler'], E_WARNING | E_NOTICE | E_DEPRECATED);
        }
        return true;
    }
}
if (!function_exists('wpc_plugin_boot_load')) {

    function wpc_plugin_boot_load(array $files)
    {
        if (isset($GLOBALS['wpc_plugin_boot_scope'])) {
            foreach ($files as $file) {
                if (!is_readable(__DIR__ . '/' . $file)) {
                    wpc_plugin_boot_stand_down([$file]);
                }
                include_once __DIR__ . '/' . $file;
            }
            return true;
        }
        if (!wpc_plugin_boot_start()) {
            return false;
        }
        $error = null;
        try {
            foreach ($files as $file) {
                if (!is_readable(__DIR__ . '/' . $file)) {
                    wpc_plugin_boot_stand_down([$file]);
                }
                include_once __DIR__ . '/' . $file;
            }
        } catch (Throwable $caught) {
            $error = $caught;
        }
        return wpc_plugin_boot_finish($error);
    }
}


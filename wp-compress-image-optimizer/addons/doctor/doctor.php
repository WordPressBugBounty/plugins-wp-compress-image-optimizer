<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/doctor/doctor.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

if (is_file(__DIR__ . '/../cache/wpc-shim.php')) {
    include __DIR__ . '/../cache/wpc-shim.php';
}






















if (!function_exists('wpc_plugin_dependency_load') || !wpc_plugin_dependency_load('addons/doctor/compartment.php', 'class', 'wps_ic_doctor_compartment')) {
    return;
}
if (!function_exists('wpc_plugin_dependency_load') || !wpc_plugin_dependency_load('addons/doctor/context.php', 'class', 'wps_ic_doctor_context')) {
    return;
}
if (!function_exists('wpc_plugin_dependency_load') || !wpc_plugin_dependency_load('addons/doctor/compartments/cache.php', 'class', 'wps_ic_doctor_cache')) {
    return;
}
if (!function_exists('wpc_plugin_dependency_load') || !wpc_plugin_dependency_load('addons/doctor/compartments/crit.php', 'class', 'wps_ic_doctor_crit')) {
    return;
}
if (!function_exists('wpc_plugin_dependency_load') || !wpc_plugin_dependency_load('addons/doctor/compartments/render.php', 'class', 'wps_ic_doctor_render')) {
    return;
}
if (!function_exists('wpc_plugin_dependency_load') || !wpc_plugin_dependency_load('addons/doctor/compartments/assets.php', 'class', 'wps_ic_doctor_assets')) {
    return;
}
if (!function_exists('wpc_plugin_dependency_load') || !wpc_plugin_dependency_load('addons/doctor/compartments/site.php', 'class', 'wps_ic_doctor_site')) {
    return;
}
if (!function_exists('wpc_plugin_dependency_load') || !wpc_plugin_dependency_load('addons/doctor/compartments/logs.php', 'class', 'wps_ic_doctor_logs')) {
    return;
}

if (!function_exists('wpc_doctor_registry')) {
    
    define('WPC_DOCTOR_SCHEMA', 1);

    
    function wpc_doctor_registry()
    {
        return [
            'site'   => 'wps_ic_doctor_site',
            'cache'  => 'wps_ic_doctor_cache',
            'crit'   => 'wps_ic_doctor_crit',
            'render' => 'wps_ic_doctor_render',
            'assets' => 'wps_ic_doctor_assets',
            'logs'   => 'wps_ic_doctor_logs',
        ];
    }

    





    function wpc_doctor_url($url)
    {
        $url = trim((string) $url);
        $home = function_exists('home_url') ? (string) home_url('/') : '';
        if ($url === '') {
            return $home;
        }
        if ($url[0] === '/' && (strlen($url) === 1 || $url[1] !== '/')) {
            return rtrim($home, '/') . $url;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $homeHost = strtolower((string) parse_url($home, PHP_URL_HOST));
        return ($host !== '' && $host === $homeHost && in_array($scheme, ['http', 'https'], true)) ? $url : '';
    }

    





    function wpc_site_facts($withVersions = false)
    {
        if (!function_exists('get_plugins') && defined('ABSPATH') && is_file(ABSPATH . 'wp-admin/includes/plugin.php')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $all = function_exists('get_plugins') ? get_plugins() : [];
        $active = get_option('active_plugins', []);
        $plugins = [];
        foreach (is_array($active) ? $active : [] as $path) {
            $slug = explode('/', $path)[0];
            $plugin = ['slug' => $slug, 'name' => $all[$path]['Name'] ?? $slug, 'path' => $path];
            if ($withVersions) {
                $plugin['version'] = (string) ($all[$path]['Version'] ?? '');
            }
            $plugins[] = $plugin;
        }
        $theme = wp_get_theme();
        $activeTheme = [
            'slug' => $theme->get_stylesheet(),
            'name' => $theme->get('Name'),
            'type' => 'theme',
        ];
        if ($withVersions) {
            $activeTheme['version'] = (string) $theme->get('Version');
            $activeTheme['parent'] = $theme->get_template() !== $theme->get_stylesheet() ? (string) $theme->get_template() : '';
        }
        return [
            'active_plugins' => $plugins,
            'active_theme'   => $activeTheme,
            'server_info'    => [
                'php_version'  => phpversion(),
                'wp_version'   => isset($GLOBALS['wp_version']) ? $GLOBALS['wp_version'] : '',
                'max_upload'   => function_exists('size_format') && function_exists('wp_max_upload_size') ? size_format(wp_max_upload_size()) : '',
                'memory_limit' => ini_get('memory_limit'),
            ],
        ];
    }

    
    function wpc_doctor_event_claimed($event, array $prefixes)
    {
        foreach ($prefixes as $prefix) {
            if ($prefix !== '' && strpos((string) $event, (string) $prefix) === 0) {
                return true;
            }
        }
        return false;
    }

    







    function wpc_doctor_group_receipts(wps_ic_doctor_context $ctx, array $registry)
    {
        $claimed = [];
        $unclaimed = [];
        foreach ($ctx->journal as $entry) {
            $event = (string) ($entry['event'] ?? '');
            $mine = $ctx->entry_is_mine($entry);
            $any = false;
            foreach ($registry as $name => $class) {
                if (!wpc_doctor_event_claimed($event, $class::EVENTS)) {
                    continue;
                }
                $any = true;
                if ($mine) {
                    $claimed[$name][] = $entry;
                }
            }
            if (!$any) {
                $unclaimed[$event] = ($unclaimed[$event] ?? 0) + 1;
                foreach ($registry as $name => $class) {
                    if ($mine && $class::UNCLAIMED) {
                        $claimed[$name][] = $entry;
                    }
                }
            }
        }
        arsort($unclaimed);
        return ['claimed' => $claimed, 'unclaimed' => $unclaimed];
    }

    





    function wpc_doctor_run(array $names = [], $url = '', array $opts = [])
    {
        $started = microtime(true);
        $registry = wpc_doctor_registry();
        $errors = [];
        $wanted = [];
        foreach ($names as $name) {
            $name = strtolower(trim((string) $name));
            if ($name === '') {
                continue;
            }
            if (isset($registry[$name])) {
                $wanted[$name] = true;
            } else {
                $errors[] = 'unknown compartment: ' . preg_replace('/[^a-z0-9_-]/', '', $name);
            }
        }
        $wanted = $wanted ? array_keys($wanted) : ($names ? [] : array_keys($registry));

        $pageUrl = wpc_doctor_url($url);
        if ($pageUrl === '') {
            $errors[] = 'not a URL of this site: the report is for the homepage';
        }
        $ctx = new wps_ic_doctor_context($pageUrl, $opts);
        $grouped = wpc_doctor_group_receipts($ctx, $registry);

        $reports = [];
        foreach ($wanted as $name) {
            $class = $registry[$name];
            $began = microtime(true);
            $report = [
                'title'     => $class::TITLE,
                'symptoms'  => $class::SYMPTOMS,
                'verdict'   => ['level' => 'unknown', 'code' => 'no-verdict', 'line' => ''],
                'facts'     => [],
                'artifacts' => [],
                'receipts'  => [],
                'errors'    => [],
            ];
            $compartment = new $class();
            try {
                $collected = $compartment->collect($ctx);
                foreach (['verdict', 'facts', 'artifacts'] as $part) {
                    if (isset($collected[$part]) && is_array($collected[$part])) {
                        $report[$part] = $collected[$part];
                    }
                }
            } catch (\Throwable $e) {
                $report['errors'][] = get_class($e) . ': ' . $e->getMessage();
            }
            $mine = isset($grouped['claimed'][$name]) ? $grouped['claimed'][$name] : [];
            $report['receipt_count'] = count($mine);
            $report['receipts'] = array_slice($mine, -30);
            if (!empty($opts['probe'])) {
                try {
                    $report['probe'] = $compartment->probe($ctx);
                } catch (\Throwable $e) {
                    $report['errors'][] = 'probe: ' . get_class($e) . ': ' . $e->getMessage();
                }
            }
            $report['ms'] = round((microtime(true) - $began) * 1000, 1);
            $reports[$name] = $report;
        }

        $result = [
            'meta' => [
                'plugin_version' => defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '',
                'schema'         => WPC_DOCTOR_SCHEMA,
                'generated_at'   => gmdate('Y-m-d\TH:i:s\Z', $ctx->now),
                'url'            => $ctx->url,
                'key'            => $ctx->key,
                'page_id'        => $ctx->page_id,
                'hours'          => $ctx->hours,
                'probe'          => !empty($opts['probe']),
                'bundle'         => !empty($opts['bundle']),
                'journal'        => $ctx->journal_meta,
                'errors'         => array_merge($errors, $ctx->errors),
                'ms'             => round((microtime(true) - $started) * 1000, 1),
            ],
            'compartments' => $reports,
        ];
        if (!empty($opts['bundle'])) {
            $result['journal'] = $ctx->journal;
        }
        $result = wpc_doctor_redact($result);
        
        
        $result['unclaimed'] = $grouped['unclaimed'];
        return $result;
    }

    






    function wpc_doctor_bundle($url = '', array $opts = [])
    {
        return wpc_doctor_run([], $url, ['bundle' => true] + $opts);
    }

    






    function wpc_doctor_is_secret_key($name, $parent = '')
    {
        $name = strtolower((string) $name);
        $parent = strtolower((string) $parent);
        if ($name === '' || $name === 'key' || preg_match('/(^|_)url_?key$/', $name)) {
            return false;
        }
        if (preg_match('/(^|[^a-z])(key|token|tokens|secret|secrets|auth|password|passwd|pwd|credential|credentials|signature|sig)([^a-z]|$)/', $name)) {
            return true;
        }
        foreach (['apikey', 'devkey', 'privatekey', 'accesskey', 'secretkey', 'authkey', 'nonce', 'license', 'cookie_hash'] as $needle) {
            if (strpos($name, $needle) !== false) {
                return true;
            }
        }
        $cloudflare = ($parent === 'cf' || strpos($parent, 'cloudflare') !== false || strpos($parent, 'cf_') === 0);
        return $cloudflare && preg_match('/(email|id|zone|account)/', $name) === 1;
    }

    






    function wpc_doctor_secret_values()
    {
        $values = [];
        $walk = function ($node, $name, $parent) use (&$walk, &$values) {
            if (is_array($node)) {
                foreach ($node as $childName => $child) {
                    $walk($child, is_int($childName) ? $name : (string) $childName, (string) $name);
                }
                return;
            }
            if (is_scalar($node) && strlen((string) $node) >= 8 && wpc_doctor_is_secret_key($name, $parent)) {
                $values[(string) $node] = true;
            }
        };
        foreach ([defined('WPS_IC_OPTIONS') ? WPS_IC_OPTIONS : 'wps_ic', defined('WPS_IC_CF') ? WPS_IC_CF : 'wps-ic-cf'] as $option) {
            $walk(get_option($option), '', '');
        }
        $direct = [
            (string) get_option('wpc_cb_secret650', ''),
            function_exists('wpc_perf_debug_token') ? (string) wpc_perf_debug_token(false) : (string) get_option('wpc_perf_debug_token', ''),
        ];
        foreach ($direct as $value) {
            if (strlen($value) >= 8) {
                $values[$value] = true;
            }
        }
        $values = array_keys($values);
        
        usort($values, function ($a, $b) {
            return strlen($b) - strlen($a);
        });
        return $values;
    }

    






    function wpc_doctor_redact($value, $name = '', $parent = '', $secrets = null)
    {
        $top = $secrets === null;
        if ($top) {
            $secrets = wpc_doctor_secret_values();
        }
        
        
        if ($name !== '' && !is_int($name) && !is_int($value) && !is_float($value) && !is_bool($value) && wpc_doctor_is_secret_key($name, $parent)) {
            $value = '[redacted]';
        } elseif (is_array($value)) {
            foreach ($value as $childName => $child) {
                $value[$childName] = wpc_doctor_redact($child, is_int($childName) ? '' : $childName, is_int($name) ? '' : (string) $name, $secrets);
            }
        } elseif (is_string($value) && $value !== '') {
            foreach ($secrets as $secret) {
                if (strpos($value, $secret) !== false) {
                    $value = str_replace($secret, '[redacted]', $value);
                }
            }
            if (strpos($value, '@') !== false && preg_match_all('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', $value, $found)) {
                foreach (array_unique($found[0]) as $email) {
                    
                    
                    if (preg_match('/\.(php|js|css|json|html?|txt|log)$/i', $email)) {
                        continue;
                    }
                    $masked = class_exists('wps_ic_plan') ? wps_ic_plan::mask_email($email) : '[email]';
                    $value = str_replace($email, $masked, $value);
                }
            }
        }
        if ($top && function_exists('wpc_cflog_mask')) {
            $value = wpc_cflog_mask($value);
        }
        return $value;
    }

    
    function wpc_doctor_cell($value)
    {
        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }
        if ($value === null) {
            return '-';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }
        $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        return is_string($json) ? $json : '?';
    }

    



    function wpc_doctor_table_lines(array $report)
    {
        $meta = isset($report['meta']) && is_array($report['meta']) ? $report['meta'] : [];
        $journal = isset($meta['journal']) && is_array($meta['journal']) ? $meta['journal'] : [];
        $lines = [];
        $lines[] = sprintf('WP Compress %s doctor  url=%s  key=%s  page=%s  %s', $meta['plugin_version'] ?? '', $meta['url'] ?? '', $meta['key'] ?? '', wpc_doctor_cell($meta['page_id'] ?? ''), $meta['generated_at'] ?? '');
        $lines[] = sprintf('journal: %d lines (limit %d), %s .. %s%s', (int) ($journal['lines'] ?? 0), (int) ($journal['limit'] ?? 0),
            !empty($journal['first']) ? gmdate('Y-m-d H:i:s\Z', (int) $journal['first']) : '-',
            !empty($journal['last']) ? gmdate('Y-m-d H:i:s\Z', (int) $journal['last']) : '-',
            !empty($meta['probe']) ? '  (with probes)' : '');
        foreach ((array) ($meta['errors'] ?? []) as $error) {
            $lines[] = 'error: ' . $error;
        }
        foreach ((array) ($report['compartments'] ?? []) as $name => $card) {
            $verdict = isset($card['verdict']) && is_array($card['verdict']) ? $card['verdict'] : [];
            $lines[] = '';
            $lines[] = sprintf('[%s] %s %s  (%s, %sms)', $name, strtoupper((string) ($verdict['level'] ?? 'unknown')), (string) ($verdict['line'] ?? ''), (string) ($verdict['code'] ?? ''), (string) ($card['ms'] ?? ''));
            foreach ((array) ($card['errors'] ?? []) as $error) {
                $lines[] = '  error: ' . $error;
            }
            foreach ((array) ($card['facts'] ?? []) as $fact) {
                $lines[] = sprintf('  %s: %s  (%s)', (string) ($fact['label'] ?? ''), wpc_doctor_cell($fact['value'] ?? null), (string) ($fact['source'] ?? ''));
            }
            if (!empty($card['artifacts'])) {
                $lines[] = '  artifacts:';
                foreach ((array) $card['artifacts'] as $artifact) {
                    $lines[] = sprintf('    %s  %d B  %s', (string) ($artifact['path'] ?? ''), (int) ($artifact['bytes'] ?? 0), !empty($artifact['mtime']) ? gmdate('Y-m-d H:i:s\Z', (int) $artifact['mtime']) : '-');
                }
            }
            if (isset($card['probe'])) {
                $lines[] = '  probe: ' . wpc_doctor_cell($card['probe']);
            }
            $lines[] = sprintf('  receipts: %d in the window, last %d:', (int) ($card['receipt_count'] ?? 0), count((array) ($card['receipts'] ?? [])));
            foreach ((array) ($card['receipts'] ?? []) as $entry) {
                $lines[] = sprintf('    %s %s %s %s', !empty($entry['t']) ? gmdate('H:i:s\Z', (int) $entry['t']) : '-', (string) ($entry['event'] ?? ''), (string) ($entry['key'] ?? ''), wpc_doctor_cell($entry['layers'] ?? []));
            }
        }
        if (!empty($report['unclaimed'])) {
            $lines[] = '';
            $lines[] = 'unclaimed events in the window (no compartment claims them): ' . wpc_doctor_cell($report['unclaimed']);
        }
        return $lines;
    }

    





    function wpc_doctor_request(array $input, $relay = false)
    {
        $names = isset($input['compartments']) ? $input['compartments'] : [];
        $names = is_array($names) ? $names : explode(',', (string) $names);
        $opts = [
            'probe'  => !empty($input['probe']),
            'bundle' => !empty($input['bundle']),
            'hours'  => isset($input['hours']) ? (int) $input['hours'] : 24,
        ];
        if (isset($input['device']) && (string) $input['device'] !== '') {
            $opts['device'] = (string) $input['device'];
        }
        if ($opts['bundle'] && $relay) {
            $opts['lines'] = 5000;
        }
        return [$opts['bundle'] ? [] : array_map('strval', $names), isset($input['url']) ? (string) $input['url'] : '', $opts];
    }

    
    function wpc_doctor_answer(array $input, $relay = false)
    {
        list($names, $url, $opts) = wpc_doctor_request($input, $relay);
        return $opts['bundle'] ? wpc_doctor_bundle($url, $opts) : wpc_doctor_run($names, $url, $opts);
    }

    







    function wpc_doctor_ajax()
    {
        $nonce = isset($_REQUEST['wps_ic_nonce']) ? (string) $_REQUEST['wps_ic_nonce'] : '';
        if (!current_user_can('manage_wpc_settings') || !wp_verify_nonce($nonce, 'wps_ic_nonce_action')) {
            wp_send_json_error('forbidden', 403);
        }
        $input = [];
        foreach (['compartments', 'url', 'probe', 'bundle', 'hours', 'device'] as $field) {
            if (isset($_REQUEST[$field])) {
                $input[$field] = (string) wp_unslash($_REQUEST[$field]);
            }
        }
        nocache_headers();
        if (function_exists('wpc_agency_forward_json')) {
            list($names, $url, $opts) = wpc_doctor_request($input);
            wpc_agency_forward_json('doctor', [
                'compartments' => $names,
                'url'          => $url,
                'probe'        => $opts['probe'] ? 1 : 0,
                'bundle'       => $opts['bundle'] ? 1 : 0,
                'hours'        => $opts['hours'],
                'device'       => $opts['device'] ?? '',
            ]);
        }
        wp_send_json_success(wpc_doctor_answer($input));
    }
    if (function_exists('add_action')) {
        add_action('wp_ajax_wpc_doctor', 'wpc_doctor_ajax');
    }

    



    function wpc_doctor_comms($form)
    {
        return wpc_doctor_answer(is_array($form) ? $form : [], true);
    }

    
    function wpc_doctor_cli(array $args, array $assoc)
    {
        $input = ['compartments' => $args, 'url' => isset($assoc['url']) ? (string) $assoc['url'] : ''];
        foreach (['probe', 'bundle', 'hours', 'device'] as $field) {
            if (isset($assoc[$field])) {
                $input[$field] = $assoc[$field];
            }
        }
        $report = wpc_doctor_answer($input);
        if (!empty($input['bundle']) || (isset($assoc['format']) && $assoc['format'] === 'json')) {
            WP_CLI::line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR));
            return;
        }
        foreach (wpc_doctor_table_lines($report) as $line) {
            WP_CLI::line($line);
        }
    }
}

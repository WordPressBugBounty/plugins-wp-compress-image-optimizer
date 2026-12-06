<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cdn/csp-policy.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

trait WPC_Cdn_Csp_Policy
{
    private static function wpc_csp_enforced_policies($html, $headers = null, $browser = false)
    {
        $policies = [];
        if (is_string($html) && $html !== '' && ($browser !== 'script'
            || (stripos($html, '<meta') !== false && stripos($html, 'http-equiv') !== false))) {
            $metas = self::wpc_csp_head_metas($html, $browser === true);
            if ($metas === null) {
                $policies[] = "default-src 'none'";
                $metas = [];
            }
            foreach ($metas as $metaTag) {
                if ($browser) {
                    $attributes = self::wpc_csp_meta_attributes(substr($metaTag, 5, -1));
                    if ($attributes === null) { $policies[] = "default-src 'none'"; continue; }
                    if (!isset($attributes['http-equiv'], $attributes['content'])) { continue; }
                    $equiv = self::wpc_csp_attribute_text($attributes['http-equiv']);
                    if ($equiv !== null && strtr($equiv, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz') !== 'content-security-policy') { continue; }
                    $content = self::wpc_csp_attribute_text($attributes['content']);
                    if ($content === null || ($browser === 'script' && $equiv === null)) {
                        $policies[] = "default-src 'none'";
                        continue;
                    }
                    foreach (explode(',', $content) as $metaPolicy) { $policies[] = $metaPolicy; }
                    continue;
                }
                if (!preg_match('/\bhttp-equiv\s*=\s*(?:"\s*Content-Security-Policy\s*"|\'\s*Content-Security-Policy\s*\')/i', $metaTag)
                    || !preg_match('/\bcontent\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $metaTag, $metaCsp)) {
                    continue;
                }
                $policies[] = (string) (isset($metaCsp[2]) && $metaCsp[2] !== '' ? $metaCsp[2] : $metaCsp[1]);
            }
        }
        if ($headers === null && function_exists('headers_list')) {
            $headers = headers_list();
        }
        foreach ((array) $headers as $headerLine) {
            $parts = explode(':', (string) $headerLine, 2);
            if (!isset($parts[1]) || strcasecmp(rtrim($parts[0], " \t\n\v\f\r"), 'content-security-policy') !== 0) { continue; }
            foreach (explode(',', $parts[1]) as $headerPolicy) {
                if (trim($headerPolicy) !== '') { $policies[] = $headerPolicy; }
            }
        }
        return $policies;
    }

    private static function wpc_csp_meta_attributes($bytes)
    {
        $attributes = [];
        if (preg_match_all('/([^\t\n\f\r \/>][^\t\n\f\r \/>=]*+)(?:[\t\n\f\r ]*+=[\t\n\f\r ]*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\t\n\f\r >"\'][^\t\n\f\r >]*+))?)?/', $bytes, $found, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL) === false) {
            return null;
        }
        foreach ($found as $attribute) {
            $name = strtr($attribute[1], 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
            $attributes[$name] = $attributes[$name] ?? $attribute[2] ?? $attribute[3] ?? $attribute[4] ?? '';
        }
        return $attributes;
    }

    private static function wpc_csp_attribute_text($value)
    {
        $unsure = false;
        $text = preg_replace_callback('/&(?:#[xX]([0-9a-fA-F]++);?|#([0-9]++);?|([A-Za-z0-9]++)(;?)(?=(.?)))/s', static function ($ref) use (&$unsure) {
            if (isset($ref[3]) && $ref[3] !== '') {
                $decoded = html_entity_decode('&' . $ref[3] . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($ref[4] === ';') { return $decoded; }
                if ($ref[5] !== '=' && $decoded !== '&' . $ref[3] . ';') { $unsure = true; }
                return $ref[0];
            }
            $digits = ltrim($ref[1] !== '' ? $ref[1] : $ref[2], '0');
            $point = $digits === '' ? 0 : ($ref[1] !== '' ? hexdec($digits) : (int) $digits);
            return ($point >= 0x20 && $point <= 0x7E) || in_array($point, [9, 10, 12, 13], true) ? chr($point) : "\xEF\xBF\xBD";
        }, (string) $value);
        return $text === null || $unsure ? null : $text;
    }

    private static function wpc_csp_head_metas($html, $browser = false)
    {
        if ($browser) { return self::wpc_csp_browser_head_metas($html); }
        $attrs = '(?:[^>"\']|"[^"]*"|\'[^\']*\')*';
        $token = '~<!--.*?(?:-->|\z)|<(script|style|noscript|template|textarea|title|iframe|xmp|noembed|noframes)\b' . $attrs . '>.*?(?:</\1\s*>|\z)|(<meta(?=[\s/>])' . $attrs . '>)|(</head\s*>)|<(?:html|head|base|link|basefont|bgsound)\b' . $attrs . '>|<(?![/!?])(?!(?:html|head|base|link|basefont|bgsound|meta)\b)[a-z]~is';
        $metas = [];
        $at = 0;
        $afterHead = false;
        while (preg_match($token, $html, $found, PREG_OFFSET_CAPTURE, $at)) {
            if ($afterHead && trim((string) preg_replace('~<[^>]*>~', '', substr($html, $at, $found[0][1] - $at))) !== '') {
                break;
            }
            $at = $found[0][1] + strlen($found[0][0]);
            if (isset($found[2]) && $found[2][1] >= 0) {
                $metas[] = $found[2][0];
            } elseif (isset($found[3]) && $found[3][1] >= 0) {
                $afterHead = true;
            } elseif (strncmp($found[0][0], '<!--', 4) !== 0 && !(isset($found[1]) && $found[1][1] >= 0) && !preg_match('~^<(?:html|head|base|link|basefont|bgsound)\b~i', $found[0][0])) {
                break;
            }
        }
        if (preg_last_error() !== PREG_NO_ERROR) {
            return preg_match_all('/<meta\b[^>]*>/i', $html, $every) === false ? null : $every[0];
        }
        return $metas;
    }

    private static function wpc_csp_browser_head_metas($html)
    {
        $attrs = '(?:[\t\n\f\r /]++|[^\t\n\f\r />][^\t\n\f\r />=]*+(?:(?![\t\n\f\r ]*+=)|[\t\n\f\r ]*+=[\t\n\f\r ]*+(?:"[^"]*+"|\'[^\']*+\'|[^\t\n\f\r >"\'][^\t\n\f\r >]*+|(?=>))))*+';
        $end = '(?=[\t\n\f\r />])' . $attrs . '>';
        $token = '~<!--(?:-?>|.*?--!?>|.*\z)|<(?:!(?!--)|\?|/(?![a-z]))[^>]*+(?:>|\z)|<(script|style|noscript|textarea|title|iframe|xmp|noembed|noframes)' . $end . '(.*?)(?:</\1' . $end . '|\z)'
            . '|(<meta' . $end . ')|(</head' . $end . ')|</[a-z][^\t\n\f\r />]*+' . $end . '|<(?:html|head|base|link|basefont|bgsound)' . $end . '|(<template(?![^\t\n\f\r />]))|(<[a-z])~is';
        $metas = [];
        $at = 0;
        $afterHead = false;
        while (($matched = preg_match($token, $html, $found, PREG_OFFSET_CAPTURE, $at)) === 1) {
            if ($afterHead) {
                $text = trim(substr($html, $at, $found[0][1] - $at), " \t\n\f\r\0");
                if ($text !== '' && strpos($text, '&') !== false) { return null; }
                if ($text !== '') { break; }
            }
            $at = $found[0][1] + strlen($found[0][0]);
            if (isset($found[5]) && $found[5][1] >= 0) { return null; }
            if (isset($found[6]) && $found[6][1] >= 0) { break; }
            if (isset($found[3]) && $found[3][1] >= 0) {
                $metas[] = $found[3][0];
            } elseif (isset($found[4]) && $found[4][1] >= 0) {
                $afterHead = true;
            } elseif (isset($found[1]) && $found[1][1] >= 0 && strcasecmp($found[1][0], 'script') === 0) {
                $escaped = preg_match('~<!--.*<script[\t\n\f\r />]~is', $found[2][0]);
                if ($escaped !== 0) { return null; }
            }
        }
        if ($matched === false || preg_last_error() !== PREG_NO_ERROR) { return null; }
        return $metas;
    }

    



    private static function wpc_csp_effective_sources($policy, array $chain, $fold = true, $browser = false)
    {
        $named = [];
        foreach (explode(';', (string) $policy) as $directive) {
            if ($browser) {
                $directive = trim($directive, " \t\n\f\r");
                $name = strtolower((string) strtok($directive, " \t\n\f\r"));
                if (!array_key_exists($name, $named)) {
                    $invalid = preg_match('/[^\x21-\x7e \t\n\f\r]/', $directive);
                    if ($invalid === false) { return []; }
                    $named[$name] = $invalid ? null : $directive;
                }
                continue;
            }
            $directive = trim($directive);
            $name = strtolower((string) strtok($directive, " \t\r\n"));
            if (in_array($name, $chain, true) && !isset($named[$name])) { $named[$name] = $directive; }
        }
        foreach ($chain as $name) {
            if (isset($named[$name])) {
                $sources = preg_split('/\s+/', $fold ? strtolower($named[$name]) : $named[$name], -1, PREG_SPLIT_NO_EMPTY) ?: [];
                array_shift($sources);
                return $sources;
            }
        }
        return null;
    }

    private static function wpc_csp_refuses_inline($sources, $strictDynamicRefuses)
    {
        foreach ($sources as $source) {
            if (strpos($source, "'nonce-") === 0 || preg_match("/^'sha(?:256|384|512)-/", $source)) return true;
            if ($strictDynamicRefuses && $source === "'strict-dynamic'") return true;
        }
        return !in_array("'unsafe-inline'", $sources, true);
    }

    private static function wpc_csp_script_policies($html, $headers)
    {
        $served = self::wpc_csp_enforced_policies('', $headers, 'script');
        foreach ($served as $policy) {
            $sandbox = self::wpc_csp_effective_sources($policy, ['sandbox'], true, true);
            if ($sandbox !== null && !in_array('allow-scripts', $sandbox, true)) { return [[], ["default-src 'none'"]]; }
        }
        return [self::wpc_csp_enforced_policies($html, [], 'script'), $served];
    }

    public static function wpc_csp_blocks_inline_scripts($html, $headers = null)
    {
        return self::wpc_csp_inline_nonce($html, $headers) !== null;
    }

    public static function wpc_csp_script_nonce($html, $headers = null)
    {
        return (string) self::wpc_csp_inline_nonce($html, $headers);
    }

    public static function wpc_csp_inline_nonce($html, $headers = null)
    {
        list($metas, $served) = self::wpc_csp_script_policies($html, $headers);
        $common = null;
        foreach (array_merge($metas, $served) as $policy) {
            $sources = self::wpc_csp_effective_sources($policy, ['script-src-elem', 'script-src', 'default-src'], false, true);
            if ($sources === null || !self::wpc_csp_refuses_inline(array_map('strtolower', $sources), true)) { continue; }
            $listed = [];
            foreach ($sources as $source) {
                if (preg_match("~^'nonce-([A-Za-z0-9+/_-]++={0,2})'\$~iD", $source, $nonce)
                    && strlen($nonce[1]) >= 8 && strlen($nonce[1]) <= 128) { $listed[$nonce[1]] = true; }
            }
            $common = $common === null ? $listed : array_intersect_key($common, $listed);
            if ($common === []) { return ''; }
        }
        if ($common === null) { return null; }
        $carried = [];
        foreach ($metas as $policy) {
            if (preg_match_all("/'nonce-([A-Za-z0-9+\/_=-]{8,128})'/i", $policy, $metaNonces)) { $carried += array_flip($metaNonces[1]); }
        }
        if (array_intersect_key($common, $carried) === [] && is_string($html) && stripos($html, 'nonce') !== false && class_exists('wps_ic_script_graph')) {
            foreach (wps_ic_script_graph::scripts($html) as $tag) {
                $attrs = self::wpc_csp_meta_attributes($tag[1][0]);
                if (isset($attrs['nonce']) && ($value = self::wpc_csp_attribute_text($attrs['nonce'])) !== null) { $carried[$value] = true; }
            }
        }
        foreach ($common as $nonce => $_) {
            if (isset($carried[$nonce])) { return (string) $nonce; }
        }
        return '';
    }

    
    public static function wpc_csp_engine_stands_down($html)
    {
        $served = function_exists('wpc_response_header_lines') ? wpc_response_header_lines() : [];

        return self::wpc_csp_inline_nonce($html, is_array($served) && $served !== [] ? $served : null) === '';
    }

    
    public static function wpc_csp_refuses_eval($html, $headers = null)
    {
        foreach (array_merge(...self::wpc_csp_script_policies($html, $headers)) as $policy) {
            $sources = self::wpc_csp_effective_sources($policy, ['script-src', 'default-src'], true, true);
            if ($sources !== null && !in_array("'unsafe-eval'", $sources, true)) return true;
        }
        return false;
    }

    public static function wpc_csp_refuses_data_scripts($html, $headers = null)
    {
        foreach (array_merge(...self::wpc_csp_script_policies($html, $headers)) as $policy) {
            $sources = self::wpc_csp_effective_sources($policy, ['script-src-elem', 'script-src', 'default-src'], true, true);
            if ($sources !== null && (!in_array('data:', $sources, true) || in_array("'strict-dynamic'", $sources, true))) return true;
        }
        return false;
    }

    




    public static function wpc_csp_blocks_inline_styles($html, $headers = null)
    {
        foreach (self::wpc_csp_enforced_policies($html, $headers) as $policy) {
            $sources = self::wpc_csp_effective_sources($policy, ['style-src-elem', 'style-src', 'default-src']);
            if ($sources !== null && self::wpc_csp_refuses_inline($sources, false)) return true;
        }
        return false;
    }

    public static function wpc_csp_refuses_self_sheets($html, $headers = null, $home = '', $fontsOnly = false)
    {
        $documents = self::wpc_csp_home_documents($home);
        $headerPolicies = self::wpc_csp_enforced_policies('', $headers, true);
        foreach ($headerPolicies as $policy) {
            $sandbox = self::wpc_csp_effective_sources($policy, ['sandbox'], true, true);
            if ($sandbox !== null && !in_array('allow-same-origin', $sandbox, true)) { return true; }
        }
        $fonts = ['font-src', 'default-src'];
        $chains = $fontsOnly ? [$fonts] : [['style-src-elem', 'style-src', 'default-src'], $fonts, ['img-src', 'default-src']];
        foreach (array_merge(self::wpc_csp_enforced_policies($html, [], true), $headerPolicies) as $policy) {
            foreach ($chains as $chain) {
                $sources = self::wpc_csp_effective_sources($policy, $chain, true, true);
                if ($sources === null) { continue; }
                $allowed = in_array("'self'", $sources, true) || in_array('*', $sources, true);
                if (!$allowed && $documents !== []) {
                    $allowed = true;
                    foreach ($documents as $document) {
                        $matched = false;
                        foreach ($sources as $source) { $matched = $matched || self::wpc_csp_source_matches($source, $document); }
                        $allowed = $allowed && $matched;
                    }
                }
                if (!$allowed) { return true; }
            }
        }
        return false;
    }

    private static function wpc_csp_home_documents($home)
    {
        if (!is_string($home) || !preg_match('~^([a-z0-9\-]+(?:\.[a-z0-9\-]+)*)(?::(\d{1,5}))?$~iD', $home, $found)) { return []; }
        $host = strtolower($found[1]);
        $documents = [['scheme' => 'http', 'host' => $host, 'port' => 80], ['scheme' => 'https', 'host' => $host, 'port' => 443]];
        if (isset($found[2]) && $found[2] !== '') {
            $documents[] = ['scheme' => 'http', 'host' => $host, 'port' => (int) $found[2]];
            $documents[] = ['scheme' => 'https', 'host' => $host, 'port' => (int) $found[2]];
        }
        return $documents;
    }

    private static function wpc_csp_source_matches($source, array $document)
    {
        if (preg_match('/^([a-z][a-z0-9+.\-]*):$/D', $source, $scheme)) {
            return $scheme[1] === $document['scheme'] || ($scheme[1] === 'http' && $document['scheme'] === 'https');
        }
        if (!preg_match('~^(?:([a-z][a-z0-9+.\-]*)://)?(\*\.[a-z0-9.\-]+|[a-z0-9.\-]+)(?::(\d{1,5}|\*))?/?$~D', $source, $found)) { return false; }
        if (isset($found[1]) && $found[1] !== '' && $found[1] !== $document['scheme'] && !($found[1] === 'http' && $document['scheme'] === 'https')) { return false; }
        $port = isset($found[3]) ? $found[3] : '';
        if (isset($found[1]) && $found[1] === 'http' && $document['scheme'] === 'https' && $port !== '' && $port !== '*') { return false; }
        if ($port !== '*' && (int) ($port === '' ? ($document['scheme'] === 'https' ? 443 : 80) : $port) !== $document['port']) { return false; }
        $host = $found[2];
        if (strpos($host, '*.') === 0) {
            $suffix = substr($host, 1);
            return substr($document['host'], -strlen($suffix)) === $suffix && !filter_var($document['host'], FILTER_VALIDATE_IP);
        }
        return $host === $document['host'];
    }

    public static function wpc_csp_refuses_data_images($html, $headers = null)
    {
        foreach (self::wpc_csp_enforced_policies($html, $headers) as $policy) {
            $sources = self::wpc_csp_effective_sources($policy, ['img-src', 'default-src']);
            if ($sources !== null && !in_array('data:', $sources, true)) return true;
        }
        return false;
    }
}

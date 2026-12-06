<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/cdn/missing-family-faces.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

trait WPC_Cdn_Missing_Family_Faces
{
    






    private static function absorbMissingFamilyFaces($html, $set, $imageReader = null)
    {
        if (stripos($html, '</head>') === false) {
            return $html;
        }
        $document = $imageReader === null ? $html : $imageReader->imageReadDocument($html, false);
        $declared = [];
        if (preg_match_all('/@font-face\s*\{[^{}]*?font-family\s*:\s*["\']?([^;"\'}]+)/is', $document, $faceNames)) {
            foreach ((array) $faceNames[1] as $name) {
                $name = strtolower(trim((string) preg_replace('/\s+fallback(?:\s+\S+)?$/i', '', trim($name))));
                if ($name !== '') { $declared[$name] = 1; }
            }
        }
        $generic =['serif' => 1, 'sans-serif' => 1, 'monospace' => 1, 'cursive' => 1, 'fantasy' => 1,
            'system-ui' => 1, 'inherit' => 1, 'initial' => 1, 'unset' => 1, 'arial' => 1, 'helvetica' => 1,
            'helvetica neue' => 1, 'georgia' => 1, 'times' => 1, 'times new roman' => 1, 'courier' => 1,
            'courier new' => 1, 'verdana' => 1, 'tahoma' => 1, 'trebuchet ms' => 1, 'roboto' => 1,
            '-apple-system' => 1, 'blinkmacsystemfont' => 1, 'segoe ui' => 1, 'etmodules' => 1];
        
        
        
        $raw = [];
        if (preg_match_all('/font-family\s*:\s*(?:var\([^)]*\)\s*,\s*)?["\']?([^;,"\'}<]+)/i', $document, $used)) {
            $raw = (array) $used[1];
        }
        if (preg_match_all('/--[a-z0-9_-]*font[a-z0-9_-]*\s*:\s*["\']([^;"\'}]{3,40})["\']/i', $document, $vars)) {
            $raw = array_merge($raw, (array) $vars[1]);
        }
        $missing = [];
        foreach ($raw as $family) {
            $family = strtolower(trim((string) $family, " \t\"'"));
            if ($family === '' || strlen($family) > 64 || isset($generic[$family])
                || strpos($family, 'var(') !== false || strpos($family, '@') !== false
                || substr($family, -9) === ' fallback'
                || $set->has($family) || isset($declared[$family])) {
                continue;
            }
            $missing[$family] = 1;
            if (count($missing) >= 4) { break; }
        }
        if (!$missing) {
            return $html;
        }
        $found = [];
        $added = '';
        if (preg_match_all('/<link\b[^>]*rel=["\']wpc-[a-z-]*stylesheet["\'][^>]*>/i', $html, $links)) {
            foreach (array_slice((array) $links[0], 0, 24) as $tag) {
                if (count($found) >= count($missing)) { break; }
                if (!preg_match('/href=["\']([^"\']+)["\']/i', $tag, $href)) { continue; }
                $file = self::localSheetPath($href[1]);
                if ($file === '' || (int) @filesize($file) > 262144) { continue; }
                $key = 'wpc_sheet_faces_' . md5($file . '|' . (int) @filemtime($file));
                $faces = function_exists('get_transient') ? get_transient($key) : false;
                if (!is_string($faces)) {
                    $css = (string) @file_get_contents($file);
                    $faces = '';
                    if ($css !== '' && stripos($css, '@font-face') !== false
                        && preg_match_all('/@font-face\s*\{[^{}]*\}/is', $css, $blocks)) {
                        $faces = implode('', (array) $blocks[0]);
                    }
                    if (function_exists('set_transient')) { set_transient($key, $faces, 3600); }
                }
                if ($faces === '') { continue; }
                foreach (array_keys($missing) as $family) {
                    if (isset($found[$family])) { continue; }
                    if (!preg_match_all('/@font-face\s*\{[^{}]*?font-family\s*:\s*["\']?' . preg_quote($family, '/') . '["\'\s;][^{}]*\}/is', $faces, $hit)) {
                        continue;
                    }
                    $block = implode('', array_slice((array) $hit[0], 0, 8));
                    if (strlen($added) + strlen($block) <= 20480) {
                        $added .= self::wpc_rebase_css_urls($block, html_entity_decode($href[1], ENT_QUOTES));
                        $found[$family] = 1;
                    }
                }
            }
        }
        if ($added === '') {
            return $html;
        }
        $set->add(self::wpc_inline_font_faces_as_data($added, $added . $document), 'missing-family');
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('missing-family-faces', implode(',', array_keys($found)), '', ['n' => count($found)]);
        }

        return $html;
    }
}

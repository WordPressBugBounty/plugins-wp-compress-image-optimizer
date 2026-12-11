<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/atf_observation.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
class wps_ic_atf_observation
{
    private static $planEnvelope = null;
    private static $planRaw = null;
    private static $planState = 'absent';
    private static $planProof = null;
    private static $planBytes = 0;
    private static $planGen = '';
    const SCOPE_ATF = 'atf';
    const SCOPE_OVERSIZED = 'oversized';
    const SCOPE_ALL = 'atf+oversized';

    const ATF_COMPLETE_SELF_LIFT_SVC = '3.198.365';
    const PAGE_ROWS = ['lcp_element', 'lcp', 'atf_images', 'oversized_images', 'wire_images', 'cv_containers', 'img_boxes', 'atf_complete', 'plan', 'video_posters', 'carried_from', 'atf_interactive', 'atf_reveal', 'atf_conceal'];

    const HERO_LQIP_IMAGE_MAX = 10240;
    const HERO_LQIP_INLINE_MAX = 12288;
    const HERO_LQIP_SELECTOR_MAX = 300;
    const HERO_LQIP_LAYERS_MAX = 2048;
    const HERO_LQIP_IMAGES_MAX = 8;

    const HERO_LQIP_MEDIA_MAX = 767.98;
    const HERO_LQIP_RUNG = '/-\d{2,4}w$/';

    const IMG_LQIP_IMAGE_MAX = 10240;
    const IMG_LQIP_WIDTH_MAX = 2048;
    const IMG_LQIP_PHONE_MAX = 450;
    const FIRST_SCREEN_MAX_AGE = 2592000;

    public static function num($const)
    {
        $levers = [
            'HERO_LQIP_IMAGE_MAX'    => ['hero_lqip_image_max', 2560, 40960],
            'HERO_LQIP_INLINE_MAX'   => ['hero_lqip_inline_max', 3072, 49152],
            'HERO_LQIP_SELECTOR_MAX' => ['hero_lqip_selector_max', 75, 1200],
            'HERO_LQIP_LAYERS_MAX'   => ['hero_lqip_layers_max', 512, 8192],
            'HERO_LQIP_IMAGES_MAX'   => ['hero_lqip_images_max', 2, 32],
            'IMG_LQIP_IMAGE_MAX'     => ['img_lqip_image_max', 2560, 40960],
            'IMG_LQIP_WIDTH_MAX'     => ['img_lqip_width_max', 512, 4096],
        ];
        $const = (string) $const;
        $default = defined(self::class . '::' . $const) ? (int) constant(self::class . '::' . $const) : 0;
        if (!isset($levers[$const]) || !function_exists('wpc_lever_num')) {
            return $default;
        }
        return wpc_lever_num($levers[$const][0], $default, $levers[$const][1], $levers[$const][2]);
    }

    const INTERACTIVE_FIELD = 'atf_interactive';
    const INTERACTIVE_KINDS = ['menu_toggle', 'slider', 'sticky'];
    const INTERACTIVE_ATTRIBS = ['stack', 'handler', 'none'];
    const INTERACTIVE_MAX = 8;

    const FONT_PRELOAD_UNUSED_FIELD = 'font_preload_unused';
    const FONT_PRELOAD_UNUSED_MAX = 40;
    const FONT_PRELOAD_URL_MAX = 2048;

    const ATF_HANDOVER_FIELD = 'atf_handover';
    const ATF_HANDOVER_NAME = 'wpc-atf-handover';
    const ATF_HANDOVER_MAX = 8192;
    const ATF_HANDOVER_PINS = [
        1 => '87b7a2da4288ea264f08b3944bf1f8445488e46a97f8dce6b27dbd4d7d128293',
        2 => '3649248fd3bc468fa4c71215c0826165065c419cad6e95f153caacafaed2f19d',
    ];

    const CV_CONTAINERS_FIELD = 'cv_containers';
    const CV_CONTAINERS_MAX = 40;
    const CV_SELECTOR_MAX = 240;
    const CV_IDENT = '-?[A-Za-z_][A-Za-z0-9_-]*';
    const CV_SELECTOR = '/\A(?:#' . self::CV_IDENT . '|(?:body|#' . self::CV_IDENT . '|\.' . self::CV_IDENT . ') ?> ?\.' . self::CV_IDENT . '(?:\.' . self::CV_IDENT . ')*)\z/';

    private static $documents = [];
    private static $documentMtimes = [];
    private static $foreignSources = [];
    private static $foreignLast = [];

    private static $rows = [];
    private static $sizingRows = [];
    private static $widths = [];
    private static $imgBoxes = false;
    private static $multiUse = [];
    private static $naturalSizes = null;
    private static $collided = [];
    private static $interactive = [];
    private static $cvContainers = [];
    private static $fontPreloadUnused = [];
    private static $atfHandover = null;
    private static $hero = [];
    private static $heroLqip = [];
    private static $imgLqip = [];
    private static $bgDerived = [];

    public static function rows($scope, $device)
    {
        $cache_key = $scope . '|' . $device;
        if (isset(self::$rows[$cache_key])) {
            return self::$rows[$cache_key];
        }
        self::$rows[$cache_key] = [];
        if ($scope === self::SCOPE_ALL) {
            self::$rows[$cache_key] = array_merge(
                self::rows(self::SCOPE_ATF, $device),
                self::rows(self::SCOPE_OVERSIZED, $device)
            );
            return self::$rows[$cache_key];
        }

        $field = ($scope === self::SCOPE_OVERSIZED) ? 'oversized_images' : 'atf_images';
        $document = self::document();
        if (!is_array($document) || empty($document[$field]) || !is_array($document[$field])) {
            return self::$rows[$cache_key];
        }
        $lists = $document[$field];
        $list = (isset($lists[$device]) && is_array($lists[$device])) ? $lists[$device] : [];
        if (empty($list) && empty($lists['mobile']) && empty($lists['desktop']) && isset($lists[0])) {
            $list = $lists; 
        }

        $out = [];
        $notLaidOut = 0;
        foreach ((array) $list as $entry) {
            if (!is_array($entry) || empty($entry['stem']) || !is_string($entry['stem'])) {
                continue;
            }
            if (!self::entry_is_laid_out($entry)) {
                $notLaidOut++;
                continue;
            }
            $out[] = self::with_proven_selector($entry);
        }

        if ($notLaidOut > 0 && function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('atf-entry-not-laid-out', [(string) $device => $notLaidOut]);
        }
        self::$rows[$cache_key] = $out;
        return self::$rows[$cache_key];
    }

    public static function sizingFor($device, $kind, $url, $matchesSelector)
    {
        if (!isset(self::$sizingRows[$device])) {
            $document = self::document(true);
            $dpr = self::measuredDpr($device, true);
            $byImage = [];
            foreach (['oversized_images', 'wire_images'] as $field) {
                foreach ((array) ($document[$field][$device] ?? []) as $entry) {
                    if (!is_array($entry) || !is_string($entry['stem'] ?? null)
                        || !is_numeric($entry['need_px'] ?? null) || (float) $entry['need_px'] <= 0
                        || (float) $entry['need_px'] > 32768) {
                        continue;
                    }
                    $entry['nat_w'] = $entry['nat_w'] ?? $entry['natural_w'] ?? null;
                    $entry['nat_h'] = $entry['nat_h'] ?? $entry['natural_h'] ?? null;
                    if (!self::entry_is_laid_out($entry)) {
                        continue;
                    }
                    $type = $entry['kind'] ?? 'img';
                    $stem = self::joinStem($entry['stem']);
                    if ($stem === '' || !in_array($type, ['img', 'bg'], true)) {
                        continue;
                    }
                    $need = (int) ceil((float) $entry['need_px']);
                    $css = is_numeric($entry['css_w'] ?? null) ? (float) $entry['css_w'] : 0;
                    $css = $css > 0 && $css <= 32768 ? $css : 0;
                    $ratio = $dpr > 0 ? $dpr : ($css > 0 ? $need / $css : 1);
                    $entry = self::with_proven_selector($entry);
                    $byImage[$type][$stem][] = [
                        'need' => $need,
                        'css' => max((int) ceil($css), (int) ceil($need / $ratio)),
                        'sel' => $entry['sel'] ?? '',
                        'multiple' => self::reports_multiple_uses($entry),
                    ];
                }
            }
            self::$sizingRows[$device] = $byImage;
        }

        $rows = self::$sizingRows[$device][$kind][self::joinStem($url)] ?? [];
        $scoped = in_array(true, array_column($rows, 'multiple'), true);
        $answer = ['need' => 0, 'css' => 0];
        foreach ($rows as $row) {
            if ($scoped && ($row['sel'] === '' || !$matchesSelector($row['sel']))) {
                continue;
            }
            $answer['need'] = max($answer['need'], $row['need']);
            $answer['css'] = max($answer['css'], $row['css']);
        }
        return $answer;
    }

    public static function stemJoinOn()
    {
        if (defined('WPC_STEM_STRIP_RUNG_OFF') && WPC_STEM_STRIP_RUNG_OFF) {
            return false;
        }
        $on = function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('stem_strip_rung') === 1;
        return function_exists('apply_filters') ? (bool) apply_filters('wpc_stem_strip_rung', $on) : $on;
    }

    public static function joinStem($value, $rotated = null)
    {
        $rotated = $rotated === null ? self::stemJoinOn() : (bool) $rotated;
        $name = strtolower((string) $value);
        $name = (string) preg_replace('/[?#].*$/', '', $name);
        $name = (string) basename($name);
        $name = (string) preg_replace('/(?:\.(?:jpe?g|png|gif|webp|avif|svg|bmp|tiff?))+$/', '', $name);
        do {
            $before = $name;
            $name = (string) preg_replace($rotated ? '/^(.*?)(?:-\d+x\d+|-scaled|@\dx|-rotated)$/' : '/^(.*?)(?:-\d+x\d+|-scaled|@\dx)$/', '$1', $name);
            if (preg_match('/^(.*?)-([1-9]\d{1,3})w$/', $name, $rung) && (int) $rung[2] >= 16) {
                $name = $rung[1];
            }
        } while ($name !== $before);
        return $name;
    }

    public static function critStem($value)
    {
        return self::joinStem($value, true);
    }

    private static function entryFileKey($entry)
    {
        if (!is_array($entry) || empty($entry['url']) || !is_string($entry['url'])) {
            return '';
        }
        return wps_ic_image_sizing::fileStem($entry['url']);
    }

    private static function collidedJoinStems($page = false)
    {
        $memoKey = $page ? 'page' : 'any';
        if (isset(self::$collided[$memoKey])) {
            return self::$collided[$memoKey];
        }
        self::$collided[$memoKey] = [];
        $document = self::document($page);
        if (!is_array($document)) {
            return self::$collided[$memoKey];
        }
        foreach (['mobile', 'desktop'] as $device) {
            $names = [];
            foreach (['atf_images', 'oversized_images'] as $field) {
                $lists = (isset($document[$field]) && is_array($document[$field])) ? $document[$field] : [];
                $list = (isset($lists[$device]) && is_array($lists[$device])) ? $lists[$device] : [];
                if (empty($list) && empty($lists['mobile']) && empty($lists['desktop']) && isset($lists[0])) {
                    $list = $lists;
                }
                foreach ($list as $entry) {
                    if (is_array($entry) && !empty($entry['stem']) && is_string($entry['stem'])) {
                        $file = self::entryFileKey($entry);
                        $names[self::joinStem($entry['stem'])][$file !== '' ? $file : strtolower($entry['stem'])] = true;
                    }
                }
            }
            foreach ($names as $joined => $own) {
                if (count($own) > 1) {
                    self::$collided[$memoKey][$joined] = true;
                }
            }
        }
        return self::$collided[$memoKey];
    }

    public static function rowKey($stem, $page = false, $entry = null)
    {
        $own = strtolower((string) $stem);
        if (!self::stemJoinOn()) {
            return $own;
        }
        $joined = self::joinStem($own);
        if ($joined === '') {
            return $own;
        }
        if (isset(self::collidedJoinStems($page)[$joined])) {
            $file = self::entryFileKey($entry);
            return $file !== '' ? $file : $own;
        }
        return $joined;
    }

    public static function joinKey($file, $legacy, $page = false)
    {
        if (!self::stemJoinOn()) {
            return $legacy;
        }
        $joined = self::joinStem($file);
        return ($joined === '' || isset(self::collidedJoinStems($page)[$joined])) ? (string) $legacy : $joined;
    }

    public static function widths($scope)
    {
        $memoKey = $scope . '|' . (int) self::stemJoinOn();
        if (isset(self::$widths[$memoKey])) {
            return self::$widths[$memoKey];
        }

        $multi_use = self::multiUseStems($scope);

        $map = [];
        foreach (['m' => 'mobile', 'd' => 'desktop'] as $leg => $device) {
            foreach (self::rows($scope, $device) as $entry) {
                if (empty($entry['css_w'])) {
                    continue;
                }
                $stem = self::rowKey((string) $entry['stem'], false, $entry);
                if ($stem === '' || isset($multi_use[$stem])) {
                    continue;
                }
                if (!isset($map[$stem])) {
                    $map[$stem] = ['m' => 0, 'd' => 0, 'mh' => 0, 'dh' => 0];
                }
                if ($map[$stem][$leg] !== 0) {
                    continue; 
                }
                $map[$stem][$leg] = (int) round((float) $entry['css_w']);
                $map[$stem][$leg . 'h'] = isset($entry['css_h']) ? (int) round((float) $entry['css_h']) : 0;
            }
        }
        foreach ($map as $stem => $record) {
            $map[$stem] = self::clamp_shrunken_desktop($record);
        }
        self::$widths[$memoKey] = $map;
        return self::$widths[$memoKey];
    }

    public static function naturalSizes()
    {
        if (self::$naturalSizes !== null) {
            return self::$naturalSizes;
        }
        self::$naturalSizes = [];
        $document = self::document();
        if (!is_array($document)) {
            return self::$naturalSizes;
        }
        foreach (['atf_images', 'oversized_images'] as $field) {
            $lists = (isset($document[$field]) && is_array($document[$field])) ? $document[$field] : [];
            $perDevice = [];
            foreach (['mobile', 'desktop'] as $device) {
                if (isset($lists[$device]) && is_array($lists[$device])) {
                    $perDevice[] = $lists[$device];
                }
            }
            if (empty($perDevice) && isset($lists[0])) {
                $perDevice[] = $lists; 
            }
            foreach ($perDevice as $list) {
                foreach ($list as $entry) {
                    if (!is_array($entry) || empty($entry['stem']) || !is_string($entry['stem'])) {
                        continue;
                    }
                    $natW = isset($entry['nat_w']) ? (int) $entry['nat_w'] : 0;
                    $natH = isset($entry['nat_h']) ? (int) $entry['nat_h'] : 0;
                    if ($natW > 0 && $natH > 0 && !wps_ic_image_sizing::isPlaceholderSize($natW, $natH)) {
                        self::$naturalSizes[strtolower($entry['stem'])][$natW . 'x' . $natH] = [$natW, $natH];
                    }
                }
            }
        }
        return self::$naturalSizes;
    }

    public static function multiUseStems($scope)
    {
        $memoKey = $scope . '|' . (int) self::stemJoinOn();
        if (isset(self::$multiUse[$memoKey])) {
            return self::$multiUse[$memoKey];
        }
        $multi_use = [];
        foreach (['mobile', 'desktop'] as $device) {
            foreach (self::rows($scope, $device) as $entry) {
                if (self::reports_multiple_uses($entry)) {
                    $multi_use[self::rowKey((string) $entry['stem'], false, $entry)] = true;
                }
            }
        }
        self::$multiUse[$memoKey] = $multi_use;
        return $multi_use;
    }

    public static function entry_is_laid_out($entry)
    {
        if (!is_array($entry)) {
            return false;
        }
        if (isset($entry['nat_w']) && (int) $entry['nat_w'] === 0) {
            return false;
        }
        $nat_w = isset($entry['nat_w']) ? (int) $entry['nat_w'] : 0;
        $nat_h = isset($entry['nat_h']) ? (int) $entry['nat_h'] : 0;
        if (wps_ic_image_sizing::isPlaceholderSize($nat_w, $nat_h)) {
            return false;
        }
        $css_w = isset($entry['css_w']) ? (int) $entry['css_w'] : 0;
        $css_h = isset($entry['css_h']) ? (int) $entry['css_h'] : 0;
        if ($nat_w > 0 && $nat_h > 0 && $css_w > 0 && $css_h > 0
            && abs(($css_w / $css_h) / ($nat_w / $nat_h) - 1) > 0.34) {
            return false;
        }
        return true;
    }

    private static function reports_multiple_uses($entry)
    {
        return isset($entry['dom_n']) && (int) $entry['dom_n'] > 1;
    }

    private static function clamp_shrunken_desktop($record)
    {
        if ($record['m'] >= 24 && $record['d'] >= 24 && $record['d'] * 4 < $record['m'] * 3) {
            $record['d'] = $record['m'];
            $record['dh'] = $record['mh'];
        }
        return $record;
    }

    public static function lcpElement($device, $page = false, $exact = false, $firstScreen = false, $keepHeldUrls = false)
    {
        $document = self::document($page, $exact);
        if (!is_array($document)) {
            return [];
        }
        $containers = [];
        if (isset($document['lcp'][$device]) && is_array($document['lcp'][$device])) {
            $containers[] = $document['lcp'][$device];
        }
        if (isset($document['lcp_element'][$device]) && is_array($document['lcp_element'][$device])) {
            $containers[] = $document['lcp_element'][$device];
        }
        if (isset($document[$device]['lcp_element']) && is_array($document[$device]['lcp_element'])) {
            $containers[] = $document[$device]['lcp_element'];
        }
        if (isset($document['lcp_element']) && is_array($document['lcp_element'])
            && (isset($document['lcp_element']['stem']) || isset($document['lcp_element']['url']) || ($firstScreen && isset($document['lcp_element']['type'])))) {
            $containers[] = $document['lcp_element'];
        }
        if ($firstScreen) {
            if (!isset($document['lcp_element']) && isset($document['lcp']) && is_array($document['lcp'])
                && (isset($document['lcp']['stem']) || isset($document['lcp']['src']) || isset($document['lcp']['bg']))) {
                $containers[] = $document['lcp'];
            }
            $containers = array_reverse($containers);
            if (!isset($document['lcp_element']) && !isset($document[$device]['lcp_element']) && !empty($containers[0]['bg'])) {
                $containers[0]['type'] = 'bg';
            }
            if (isset($containers[0]['type']) && in_array($containers[0]['type'], ['img', 'bg', 'text', 'video'], true)) {
                $containers = [$containers[0]];
            }
        }
        $element = [];
        $isVideo = false;
        foreach ($containers as $container) {

            $container = self::with_proven_selector($container);
            $isVideo = $isVideo || (isset($container['type']) && $container['type'] === 'video')
                || (isset($container['tag']) && is_string($container['tag']) && strtolower($container['tag']) === 'video');
            foreach ($container as $field => $value) {
                $empty = ($value === null || (is_string($value) && trim($value) === '') || $value === []);
                if (!$empty && !array_key_exists($field, $element)) {
                    $element[$field] = $value;
                }
            }
        }

        if (!$isVideo && ((isset($element['url']) && is_string($element['url']) && self::names_video_file($element['url']))
            || (isset($element['stem']) && is_string($element['stem']) && self::names_video_file($element['stem'])))) {
            $isVideo = true;
            unset($element['url'], $element['net_url']);
        }
        if ($isVideo) {
            $element['type'] = 'video';
        }

        if (!$keepHeldUrls && self::heroFold() && self::documentHolds($document, $device)) {
            unset($element['url'], $element['net_url']);
        }
        if (isset($element['nat_w'], $element['nat_h']) && wps_ic_image_sizing::isPlaceholderSize($element['nat_w'], $element['nat_h'])) {
            unset($element['nat_w'], $element['nat_h']);
        }
        return $element;
    }

    public static function lcpBackgroundUrl($device)
    {
        $element = self::lcpElement($device, true);
        if (!isset($element['type'], $element['url']) || !is_string($element['type']) || !is_string($element['url'])
            || strtolower(trim($element['type'])) !== 'bg') {
            return '';
        }
        $url = trim($element['url']);
        return ($url === '' || stripos($url, 'data:') === 0) ? '' : $url;
    }

    public static function lcpBackgroundPreload($device, $html, $document = null)
    {
        $document = $document ?? self::document(true);
        $row = $document['lcp_element'][$device] ?? null;
        if (!is_array($row) || ($row['type'] ?? '') !== 'bg'
            || !is_string($row['preload_url'] ?? null)
            || !in_array($row['preload_type'] ?? null, ['image/avif', 'image/webp', 'image/png', 'image/jpeg', 'image/svg+xml', 'image/gif'], true)) {
            return [];
        }
        $url = $row['preload_url'];
        $measured = $row['url'] ?? ($row['net_url'] ?? '');
        if (!is_string($measured) || strlen($url) > 2048
            || !preg_match('#^https?://[^/?\x00-\x20\x7f"\'<>\\\\]+/[^\x00-\x20\x7f"\'<>\\\\]+$#iD', $url)
            || preg_match('/%0[ad]/i', $url)) {
            return [];
        }
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $stem = self::heroName($url);
        if ($host === '' || isset($parts['user']) || isset($parts['pass'])
            || $stem === '' || $stem !== self::heroName($measured)
            || self::documentHolds($document, $device)
            || ($document['leg_status'][$device]['measured'] ?? true) === false) {
            return [];
        }
        $home = function_exists('home_url') ? strtolower((string) parse_url(home_url(), PHP_URL_HOST)) : '';
        if ($host !== $home) {
            $options = [];
            $custom = function_exists('wpc_cdn_custom_host_pick') && function_exists('get_option')
                ? wpc_cdn_custom_host_pick($options) : '';
            $zone = function_exists('get_option') ? (string) get_option('ic_cdn_zone_name', '') : '';
            $activeZone = class_exists('wps_cdn_rewrite', false) ? (string) wps_cdn_rewrite::$zone_name : '';
            $zoneHosts = array_map('wpc_cdn_cname_host_norm', [$custom, $zone, $activeZone]);
            if (!in_array($host, $zoneHosts, true) && !self::pageImageSetNames($html, $url)) {
                return [];
            }
        }
        return ['href' => $url, 'type' => $row['preload_type'], 'measured' => $measured];
    }

    private static function pageImageSetNames($html, $url)
    {
        if (!is_string($html) || !preg_match('/image-set\s*\(/i', $html)) {
            return false;
        }
        $html = preg_replace('#<!--.*?-->|<(script|noscript|template|textarea)\b[^>]*>.*?</\1\s*>#is', '', $html);
        preg_match_all('#<style\b[^>]*>(.*?)</style\s*>#is', $html, $styles);
        preg_match_all('/<[a-z][^>]*?\sstyle\s*=\s*(["\'])(.*?)\1/is', $html, $inline);
        $css = html_entity_decode(implode("\n", array_merge($styles[1], $inline[2])), ENT_QUOTES);
        $css = preg_replace('#/\*.*?\*/#s', '', $css);
        if (!preg_match_all('/(?<![\w-])(?:-webkit-)?image-set\s*\(((?:[^()]|\([^()]*\))*)\)/i', $css, $sets)) {
            return false;
        }
        $candidate = preg_quote($url, '~');
        $relative = preg_quote(substr($url, strpos($url, ':') + 1), '~');
        foreach ($sets[1] as $set) {
            if (preg_match('~(?:^|,)\s*(?:(?i:url)\(\s*(["\']?)(?:' . $candidate . '|' . $relative . ')\1\s*\)|(["\'])(?:'
                . $candidate . '|' . $relative . ')\2)(?=\s|,|$)~', $set)) {
                return true;
            }
        }
        return false;
    }

    public static function lcpPaintedUrl($device)
    {
        $document = self::document(true);
        if (!is_array($document) || self::documentHolds($document, $device)) {
            return '';
        }
        $leg = (isset($document['leg_status'][$device]) && is_array($document['leg_status'][$device])) ? $document['leg_status'][$device] : [];
        if (array_key_exists('measured', $leg) && empty($leg['measured'])) {
            return '';
        }
        $element = self::lcpElement($device, true);
        if (!isset($element['type'], $element['src']) || !is_string($element['type']) || !is_string($element['src'])
            || strtolower(trim($element['type'])) !== 'bg') {
            return '';
        }
        $src = trim($element['src']);
        if (strlen($src) > 2048 || !preg_match('#^https?://[^/?\#\s"\'<>\\\\]+/[^?\#\s"\'<>\\\\]*\.(?:jpe?g|png|webp|avif|gif)(?:\?src=[a-z0-9]{3,4})?$#i', $src)
            || !self::ownHost((string) parse_url($src, PHP_URL_HOST))) {
            return '';
        }
        return $src;
    }

    public static function paintedUrl($device)
    {
        $document = self::document(false);
        if (!is_array($document) || self::documentHolds($document, $device)) {
            return '';
        }
        $element = self::lcpElement($device);
        if (!isset($element['painted_url']) || !is_string($element['painted_url'])) {
            return '';
        }
        if (isset($element['type']) && is_string($element['type']) && in_array(strtolower(trim($element['type'])), ['video', 'text'], true)) {
            return '';
        }
        $painted = trim($element['painted_url']);
        if ($painted === '' || strlen($painted) > 300 || !preg_match('#^https?://[^/?\#\s"\'<>\\\\]+/[^\#\s"\'<>\\\\]*$#i', $painted)
            || !self::ownHost((string) parse_url($painted, PHP_URL_HOST))) {
            return '';
        }
        return $painted;
    }

    private static function with_proven_selector($node)
    {
        if (!is_array($node) || !isset($node['sel'])) {
            return $node;
        }
        if (($node['sel_unique'] ?? null) !== true || !is_string($node['sel']) || trim($node['sel']) === ''
            || (self::heroRecordExactOn() && self::heroPseudoWhy($node) !== '')) {
            unset($node['sel'], $node['sel_raw']);
        }
        return $node;
    }

    public static function heroRecordExactOn()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('hero_record_exact') === 1;
    }

    public static function heroRecordWhy($document)
    {
        return self::heroRecordExactOn() && self::census_fallback($document, true) ? 'unconfirmed-record' : '';
    }

    const PHONE_CSS_WIDTH = 412;
    const PHONE_RATIO = 1.75;

    public static function phoneServedAddress(array $row)
    {
        $type = isset($row['type']) && is_string($row['type']) ? strtolower(trim($row['type'])) : '';
        if ($type !== 'img') {
            return '';
        }
        foreach (['painted_url', 'entry_url', 'url'] as $recorded) {
            if (!empty($row[$recorded]) && is_string($row[$recorded])) {
                return '';
            }
        }
        $need = (int) ceil(self::PHONE_CSS_WIDTH * self::PHONE_RATIO);
        $picked = '';
        $pickedWidth = 0;
        $srcset = isset($row['srcset']) && is_string($row['srcset']) && strlen($row['srcset']) <= 8192 ? $row['srcset'] : '';
        foreach ($srcset !== '' && function_exists('wpc_srcset_parse') ? wpc_srcset_parse($srcset) : [] as $candidate) {
            if (!preg_match('/^(\d+(?:\.\d+)?)([wx])$/i', (string) $candidate[1], $descriptor)) {
                continue;
            }
            $width = (int) round((float) $descriptor[1] * (strtolower($descriptor[2]) === 'x' ? self::PHONE_CSS_WIDTH : 1));
            $better = $picked === '' || ($pickedWidth < $need ? $width > $pickedWidth : ($width >= $need && $width < $pickedWidth));
            if ($width > 0 && $better) {
                $picked = (string) $candidate[0];
                $pickedWidth = $width;
            }
        }
        if ($picked === '' && isset($row['src']) && is_string($row['src'])) {
            $picked = $row['src'];
        }
        return strlen($picked) < 2048 ? trim($picked) : '';
    }

    public static function heroAddresses(array $row, $scope = false)
    {
        $exact = self::heroRecordExactOn();
        $fields = $exact ? ['painted_url', 'entry_url', 'url', 'src', 'fetched_url']
            : ($scope ? ['fetched_url', 'src', 'url'] : ['fetched_url', 'src', 'url', 'entry_url']);
        $out = [];
        foreach ($fields as $field) {
            if (!empty($row[$field]) && is_string($row[$field]) && (!$exact || $field !== 'fetched_url' || strlen($row[$field]) < 300)) {
                $out[$field] = $row[$field];
            }
        }
        return $out;
    }

    private static function heroPseudoWhy(array $row)
    {
        return array_key_exists('pseudo', $row) && !in_array($row['pseudo'], ['::before', '::after'], true) ? 'sheet-pseudo' : '';
    }

    private static function names_video_file($url)
    {
        return (bool) preg_match('/\.(?:mp4|webm|ogv|ogg|mov|m4v|m3u8)(?:[?#]|$)/i', (string) $url);
    }

    public static function lcpPreloadHints($device = null)
    {
        $document = self::document();
        if (!is_array($document) || empty($document['hints']['lcp_preload']) || !is_array($document['hints']['lcp_preload'])) {
            return [];
        }
        $hints = [];
        foreach ($document['hints']['lcp_preload'] as $hint) {
            if (is_array($hint) && function_exists('wpc_policy_cohort') && wpc_policy_cohort('lcp_hint_painted_first') === 1
                && isset($hint['painted_url']) && self::lcpHintUrl($hint['painted_url'])) {
                $hint['url'] = trim($hint['painted_url']);
            }
            if (!is_array($hint) || empty($hint['url']) || !is_string($hint['url'])) {
                continue;
            }

            if (self::names_video_file($hint['url'])) {
                if (function_exists('wpc_cache_first_log')) {
                    wpc_cache_first_log('lcp-preload-skip-video', '', '', ['dev' => isset($hint['device']) ? (string) $hint['device'] : 'both']);
                }
                continue;
            }
            $for = isset($hint['device']) ? (string) $hint['device'] : 'both';
            if ($device !== null && $for !== $device && $for !== 'both') {
                continue;
            }
            $hints[] = $hint;
        }
        return $hints;
    }

    public static function lcpHint($device)
    {
        $document = self::document(true);
        $element = self::lcpElement($device, true);
        return self::imageLcpHint($device, $document, $element);
    }

    public static function measuredLcp($device, $allowVideo = false)
    {
        $document = self::document(true, true);
        if (!is_array($document) || !in_array($device, ['mobile', 'desktop'], true)) {
            return [];
        }
        $observed = $document['page']['url_key'] ?? '';
        if (is_string($observed) && trim($observed) !== '') {
            $keys = new wps_ic_url_key();
            $request = $keys->keyFor(wps_ic_url_key::requestUrl());
            if ($observed !== $request && $keys->keyFor($observed) !== $request) {
                return [];
            }
        }
        $rows = array_filter([
            $document['lcp_element'][$device] ?? null,
            $document[$device]['lcp_element'] ?? null,
            $document['lcp'][$device] ?? null,
        ], 'is_array');
        $leg = $document['leg_status'][$device] ?? [];
        if ($rows === [] || (isset($leg['measured']) && !$leg['measured'])
            || (isset($leg['lcp_read']) && !$leg['lcp_read']) || self::census_fallback($document, true)
            || (is_array($document['lcp_element'] ?? null) && array_key_exists($device, $document['lcp_element'])
                && $document['lcp_element'][$device] === null)) {
            return [];
        }
        $element = [];
        foreach ($rows as $row) {
            if (!empty($row['lcp_confidence']) && $row['lcp_confidence'] !== 'measured') {
                return [];
            }
            $element += self::with_proven_selector($row);
        }
        $element['type'] = strtolower(trim((string) ($element['type'] ?? (!empty($element['bg']) ? 'bg' : 'img'))));
        if (strtolower((string) ($element['tag'] ?? '')) === 'video'
            || self::names_video_file($element['url'] ?? '') || self::names_video_file($element['src'] ?? '')) {
            if (!$allowVideo) { return []; }
            $element['type'] = 'video';
        }
        return $element;
    }

    public static function freshImageLcp($device)
    {
        $element = self::measuredLcp($device);
        if ($element === []) {
            return [];
        }
        $now = time();
        $document = self::document(true, true, $modified);
        $leg = $document['carried_from'][$device] ?? [];
        $carried = $leg['lcp_element'] ?? $leg['lcp'] ?? null;
        $carriedAge = $carried === null ? 0 : ($carried['age_s'] ?? null);
        if ($modified === false || $modified > $now || !is_numeric($carriedAge) || $carriedAge < 0
            || $now - $modified + $carriedAge >= 7 * 86400) {
            return [];
        }
        $hint = self::imageLcpHint($device, $document, $element);
        return $hint === [] ? [] : $hint + ['expires' => $modified + 7 * 86400 - (int) $carriedAge];
    }

    private static function imageLcpHint($device, $document, array $element)
    {
        $leg = isset($document['leg_status'][$device]) && is_array($document['leg_status'][$device]) ? $document['leg_status'][$device] : [];
        $type = isset($element['type']) && is_string($element['type']) ? strtolower(trim($element['type'])) : '';
        if (!in_array($device, ['mobile', 'desktop'], true) || !in_array($type, ['img', 'bg', 'bg-img'], true)
            || self::documentHolds($document, $device)
            || (array_key_exists('measured', $leg) && empty($leg['measured']))
            || (array_key_exists('lcp_read', $leg) && $leg['lcp_read'] === false)
            || (isset($element['nat_w']) && (int) $element['nat_w'] === 0)
            || ($type === 'img' && !self::entry_is_laid_out($element))
            || self::reports_multiple_uses($element)) {
            return [];
        }
        $url = '';
        foreach (['painted_url', 'src', 'url', 'net_url'] as $field) {
            if (!empty($element[$field]) && self::lcpHintUrl($element[$field])) {
                $url = trim($element[$field]);
                break;
            }
        }
        if ($url === '') {
            return [];
        }
        foreach (['atf_images', 'oversized_images'] as $list) {
            $rows = isset($document[$list][$device]) && is_array($document[$list][$device]) ? $document[$list][$device] : [];
            foreach ($rows as $row) {
                if (!is_array($row) || empty($row['url']) || !class_exists('wps_ic_image_preload_set')
                    || wps_ic_image_preload_set::imageKey($row['url']) !== wps_ic_image_preload_set::imageKey($url)) {
                    continue;
                }
                if ((isset($row['nat_w']) && (int) $row['nat_w'] === 0) || self::reports_multiple_uses($row)
                    || ($type === 'img' && !self::entry_is_laid_out($row))) {
                    return [];
                }
            }
        }
        $srcset = isset($element['srcset']) && is_string($element['srcset']) && strlen($element['srcset']) <= 8192 ? $element['srcset'] : '';
        foreach (wpc_srcset_urls($srcset) as $candidate) {
            if (!self::lcpHintUrl($candidate)) {
                $srcset = '';
                break;
            }
        }
        return ['url' => $url, 'type' => $type, 'sel' => isset($element['sel']) ? $element['sel'] : '',
            'srcset' => $srcset, 'sizes' => $srcset !== '' && isset($element['sizes']) && is_string($element['sizes']) ? $element['sizes'] : ''];
    }

    private static function lcpHintUrl($url)
    {
        return is_string($url) && strlen($url) <= 2048
            && preg_match('#^https?://[^/?\#\s"\'<>\\\\]+/[^\#\s"\'<>\\\\]*\.(?:jpe?g|png|webp|avif|gif|svg)(?:\?[^\#\s"\'<>\\\\]*)?$#i', $url)
            && self::ownHost((string) wp_parse_url($url, PHP_URL_HOST));
    }

    public static function observedPageKey()
    {
        $document = self::document();
        return (is_array($document) && isset($document['page']['url_key']) && is_string($document['page']['url_key']))
            ? $document['page']['url_key'] : '';
    }

    public static function measuredDpr($device, $page = false)
    {
        $document = self::document($page);
        $key = $device . '_dpr';
        if (!is_array($document) || !isset($document['meta'][$key]) || !is_numeric($document['meta'][$key])) {
            return 0.0;
        }
        $dpr = (float) $document['meta'][$key];
        return ($dpr > 0 && $dpr <= 4) ? $dpr : 0.0;
    }

    public static function preconnectOrigins()
    {
        $document = self::document();
        if (!is_array($document) || empty($document['hints']['preconnect']) || !is_array($document['hints']['preconnect'])) {
            return [];
        }
        $origins = [];
        foreach ($document['hints']['preconnect'] as $entry) {
            if (count($origins) >= 4) {
                break;
            }
            if (!is_string($entry)) {
                continue;
            }
            $origin = rtrim(trim($entry), '/');
            if (!preg_match('#^https://[a-z0-9.\-]+(?::\d+)?$#i', $origin)) {
                continue;
            }
            $host = strtolower((string) parse_url($origin, PHP_URL_HOST));
            if ($host === '' || isset($origins[$host])) {
                continue;
            }
            $origins[$host] = $origin;
        }
        return array_values($origins);
    }

    public static function topsByStem($device)
    {
        $document = self::document(true);
        if (!is_array($document)) {
            return [];
        }
        $lists = [];
        if (isset($document['atf_images'][$device]) && is_array($document['atf_images'][$device])) {
            $lists[] = $document['atf_images'][$device];
        }
        if (self::heroFold() && isset($document['oversized_images'][$device]) && is_array($document['oversized_images'][$device])) {
            $lists[] = $document['oversized_images'][$device];
        }
        $tops = [];
        foreach ($lists as $list) {
            foreach ($list as $entry) {
                if (!is_array($entry) || empty($entry['stem']) || !is_string($entry['stem']) || !isset($entry['top']) || !is_numeric($entry['top'])) {
                    continue;
                }
                $stem = self::rowKey($entry['stem'], true, $entry);
                $top = (int) $entry['top'];
                if (!isset($tops[$stem]) || $top < $tops[$stem]) {
                    $tops[$stem] = $top;
                }
            }
        }
        return $tops;
    }

    public static function measuredTops($device)
    {
        $device = $device === 'mobile' ? 'mobile' : 'desktop';
        $document = self::document(true);
        if (!is_array($document)) {
            return [];
        }
        $out = [];
        foreach (['atf_images', 'oversized_images'] as $field) {
            if (!isset($document[$field][$device]) || !is_array($document[$field][$device])) {
                continue;
            }
            foreach ($document[$field][$device] as $entry) {
                if (is_array($entry) && !empty($entry['sel']) && is_string($entry['sel']) && isset($entry['top']) && is_numeric($entry['top'])) {
                    $out[] = ['sel' => $entry['sel'], 'top' => (int) $entry['top'], 'exact' => false];
                }
            }
        }
        $containers = self::cvContainers($device);
        if ($containers['state'] === 'measured') {
            foreach ($containers['entries'] as $entry) {
                $own = trim(substr(strrchr(' > ' . $entry['sel'], '>'), 1));
                $out[] = ['sel' => $own, 'top' => (int) $entry['top'], 'exact' => true];
            }
        }
        return $out;
    }

    public static function revealRules($device)
    {
        $document = self::document(true);
        if (!is_array($document)) {
            return [];
        }
        $items = isset($document['atf_reveal'][$device]['items']) ? $document['atf_reveal'][$device]['items'] : null;
        if (empty($items) || !is_array($items)) {
            $lcpNode = isset($document['lcp_element'][$device]) ? self::with_proven_selector($document['lcp_element'][$device]) : [];
            $lcpSelector = isset($lcpNode['sel']) ? trim((string) $lcpNode['sel']) : '';
            if ($lcpSelector !== '' && self::heroRecordExactOn() && isset($lcpNode['pseudo'])) {
                $lcpSelector .= $lcpNode['pseudo'];
            }
            $textRule = self::textLcpRule($document, $device);
            if ($lcpSelector !== '' && strlen($lcpSelector) <= 512 && !preg_match('/[{}<>@\\\\]/', $lcpSelector)) {
                $revealed = [['sel' => $lcpSelector, 'props' => ['visibility' => 'visible']]];
                if ($textRule !== null) {
                    $revealed[] = $textRule;
                }
                return $revealed;
            }
            return [];
        }
        $rules = [];
        foreach ($items as $item) {
            if (!is_array($item) || empty($item['sel']) || empty($item['props']) || !is_array($item['props'])) {
                continue;
            }
            $selector = trim((string) $item['sel']);
            if ($selector === '' || strlen($selector) > 512 || preg_match('/[{}<>@\\\\]/', $selector)) {
                continue;
            }
            $props = [];
            foreach ($item['props'] as $property => $value) {
                $property = strtolower(trim((string) $property));
                if (!in_array($property, ['opacity', 'visibility', 'display'], true)) {
                    continue;
                }
                $value = trim((string) $value);
                if ($value === '' || strlen($value) > 64 || !preg_match('/^[a-z0-9 .%-]+$/i', $value)) {
                    continue;
                }
                $props[$property] = $value;
            }
            if (empty($props)) {
                continue;
            }
            $rules[] = ['sel' => $selector, 'props' => $props];
            if (count($rules) >= 24) {
                break;
            }
        }
        $textRule = count($rules) < 24 ? self::textLcpRule($document, $device) : null;
        if ($textRule !== null) {
            $rules[] = $textRule;
        }
        return $rules;
    }

    public static function concealedBoxes($device)
    {
        $document = self::document(true);
        if (!is_array($document) || self::census_fallback($document) || !isset($document['atf_conceal']) || !is_array($document['atf_conceal'])) {
            return [];
        }
        $entries = [];
        if (isset($document['atf_conceal'][$device]) && is_array($document['atf_conceal'][$device])) {
            $entries = $document['atf_conceal'][$device];
        } elseif (!isset($document['atf_conceal']['desktop'])) {
            $entries = $document['atf_conceal'];
        }
        if (isset($entries['items']) && is_array($entries['items'])) {
            $entries = $entries['items'];
        }
        $boxes = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $selector = isset($entry['sel']) ? trim((string) $entry['sel']) : '';
            $height = null;
            foreach (['final_h', 'h', 'height', 'box_h'] as $heightKey) {
                if (isset($entry[$heightKey]) && is_numeric($entry[$heightKey])) {
                    $height = (float) $entry[$heightKey];
                    break;
                }
            }
            if ($height === null && isset($entry['box']) && is_array($entry['box'])) {
                if (isset($entry['box'][1]) && is_numeric($entry['box'][1])) {
                    $height = (float) $entry['box'][1];
                } elseif (isset($entry['box']['h']) && is_numeric($entry['box']['h'])) {
                    $height = (float) $entry['box']['h'];
                }
            }
            if ($selector === '' || $height === null || ($entry['sel_unique'] ?? null) !== true) {
                continue;
            }
            $boxes[] = ['sel' => $selector, 'height' => $height, 'sel_unique' => true];
        }
        return $boxes;
    }

    public static function selectorVerdicts()
    {
        $document = self::document(true);
        $verdicts = [];
        if (is_array($document)) {
            self::harvest_selector_verdicts($document, $verdicts);
            if (self::census_fallback($document)) {
                $verdicts = array_filter($verdicts, function ($verdict) {
                    return !$verdict;
                });
            }
        }
        return $verdicts;
    }

    public static function census_fallback($decoded, $hero = false)
    {
        if (function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_census_fallback') === 1) {
            return false;
        }
        return is_array($decoded) && isset($decoded['census_source']) && is_string($decoded['census_source']) && ($hero ? (in_array($decoded['census_source'], ['hermetic_fallback', 'hermetic_retry'], true) && (!isset($decoded['lcp_read_live']) || $decoded['lcp_read_live'] !== true)) : $decoded['census_source'] !== '');
    }

    private static function harvest_selector_verdicts($node, &$verdicts)
    {
        if (isset($node['sel']) && is_string($node['sel']) && $node['sel'] !== ''
            && array_key_exists('sel_unique', $node)) {
            $selector = $node['sel'];
            if (!isset($verdicts[$selector]) || $verdicts[$selector]) {
                $verdicts[$selector] = (bool) $node['sel_unique'];
            }
        }
        foreach ($node as $child) {
            if (is_array($child)) {
                self::harvest_selector_verdicts($child, $verdicts);
            }
        }
    }

    public static function aboveFoldSelectors()
    {
        $document = self::document(true);
        if (!is_array($document)) {
            return [];
        }
        $selectors = [];
        if (isset($document['lcp_element']) && is_array($document['lcp_element'])) {
            foreach (['mobile', 'desktop'] as $device) {
                if (!empty($document['lcp_element'][$device]['sel'])) {
                    $selectors[] = (string) $document['lcp_element'][$device]['sel'];
                }
            }
        }
        if (isset($document['atf_images']) && is_array($document['atf_images'])) {
            $perDevice = self::heroFold() && (array_key_exists('mobile', $document['atf_images']) || array_key_exists('desktop', $document['atf_images']));
            foreach (['mobile', 'desktop'] as $device) {
                if ($perDevice) {
                    $list = (isset($document['atf_images'][$device]) && is_array($document['atf_images'][$device])) ? $document['atf_images'][$device] : [];
                } else {
                    $list = isset($document['atf_images'][$device]) ? $document['atf_images'][$device] : $document['atf_images'];
                }
                foreach ((array) $list as $entry) {
                    if (is_array($entry) && !empty($entry['sel'])) {
                        $selectors[] = (string) $entry['sel'];
                    }
                }
            }
        }
        return $selectors;
    }

    public static function firstPaintImages($device)
    {
        $document = self::document(true);
        $entries = $document['atf_images'] ?? [];
        if (isset($entries['desktop']) || isset($entries['mobile'])) { $entries = $entries[$device] ?? []; }
        return is_array($entries) ? $entries : [];
    }

    public static function heroFold()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('hero_fold') === 1;
    }

    public static function discoverOn()
    {
        if (!function_exists('wpc_lever') || (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_atf_discover') === 1)) {
            return false;
        }
        $lever = wpc_lever('atf_discover');
        return $lever === 'on' || $lever === 1 || $lever === '1' || $lever === true;
    }

    public static function textShowOn()
    {
        if (!function_exists('wpc_lever') || (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_text_lcp_show') === 1)) {
            return false;
        }
        $lever = wpc_lever('text_lcp_show');
        return $lever === 'on' || $lever === 1 || $lever === '1' || $lever === true;
    }

    private static function textLcpRule($document, $device)
    {
        if (!self::textShowOn()) {
            return null;
        }
        $node = isset($document['lcp_element'][$device]) ? self::with_proven_selector($document['lcp_element'][$device]) : [];
        if (!is_array($node) || !isset($node['type']) || !is_string($node['type']) || strtolower(trim($node['type'])) !== 'text'
            || isset($node['pseudo']) || !isset($node['sel']) || !is_string($node['sel'])) {
            return null;
        }
        $selector = trim($node['sel']);
        if ($selector === '' || strlen($selector) > 480 || preg_match('/[{}<>@\\\\,]|::/', $selector)) {
            return null;
        }
        return ['sel' => $selector . ':not(#wpc-tl)', 'props' => ['opacity' => '1', 'visibility' => 'visible']];
    }

    public static function hintPreloadOn()
    {
        return (function_exists('wpc_policy_cohort') && wpc_policy_cohort('lcp_hint_preload') === 1) || self::discoverOn();
    }

    public static function bgRungFitOn()
    {
        if (defined('WPC_BG_RUNG_FIT_OFF') && WPC_BG_RUNG_FIT_OFF) {
            return false;
        }
        return !(function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_bg_rung_fit') === 1);
    }

    public static function bgRungPairOn()
    {
        if (defined('WPC_BG_RUNG_PAIR_OFF') && WPC_BG_RUNG_PAIR_OFF) {
            return false;
        }
        return !(function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_bg_rung_pair') === 1);
    }

    public static function lcpBoxWidth($device, $url)
    {
        $element = self::lcpElement($device);
        $type = (is_array($element) && isset($element['type']) && is_string($element['type'])) ? strtolower(trim($element['type'])) : '';
        if ($type !== 'bg' && $type !== 'bg-img') {
            return 0;
        }
        $key = wps_ic_image_preload_set::imageKey((string) $url);
        if ($key === '' || !isset($element['css_w']) || !is_numeric($element['css_w'])) {
            return 0;
        }
        $width = (int) ceil((float) $element['css_w']);
        $height = isset($element['css_h']) && is_numeric($element['css_h']) ? (int) ceil((float) $element['css_h']) : 0;
        if ($height > $width) {
            $natW = isset($element['nat_w']) && is_numeric($element['nat_w']) ? (float) $element['nat_w'] : 0;
            $natH = isset($element['nat_h']) && is_numeric($element['nat_h']) ? (float) $element['nat_h'] : 0;
            $width = ($natW > 0 && $natH > 0) ? max($width, (int) ceil($height * $natW / $natH)) : 0;
        }
        if ($width < 64 || $width > 2048) {
            return 0;
        }
        foreach (['net_url', 'url'] as $field) {
            if (!empty($element[$field]) && is_string($element[$field]) && wps_ic_image_preload_set::imageKey($element[$field]) === $key) {
                return $width;
            }
        }
        return 0;
    }

    public static function atfCompleteLazyOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('atf_complete_lazy') === 1;
    }

    public static function phoneHeroOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('phone_hero') === 1;
    }

    public static function phoneHero($device)
    {
        if ($device !== 'mobile' || !self::phoneHeroOn()) {
            return [];
        }
        $document = self::document(true);
        if (!is_array($document) || self::documentHolds($document, 'mobile')) {
            return [];
        }
        $leg = (isset($document['leg_status']['mobile']) && is_array($document['leg_status']['mobile'])) ? $document['leg_status']['mobile'] : [];
        if (array_key_exists('measured', $leg) && empty($leg['measured'])) {
            return [];
        }
        $element = (isset($document['lcp_element']['mobile']) && is_array($document['lcp_element']['mobile'])) ? $document['lcp_element']['mobile'] : [];
        $rendition = (isset($element['rendition']) && is_array($element['rendition'])) ? $element['rendition'] : [];
        if (!isset($element['type']) || !in_array($element['type'], ['img', 'bg'], true) || !isset($rendition['v'], $rendition['src'], $rendition['w'], $rendition['fit'])
            || $rendition['v'] !== 1 || $rendition['fit'] !== 'width' || !is_int($rendition['w']) || $rendition['w'] < 64 || $rendition['w'] > 4096
            || !is_string($rendition['src']) || strlen($rendition['src']) > 2048
            || !preg_match('#^https?://[^/?\#\s"\'<>\\\\]+/[^?\#\s"\'<>\\\\]*\.(?:jpe?g|png|webp|avif)$#i', $rendition['src'])
            || !self::ownHost((string) parse_url($rendition['src'], PHP_URL_HOST))) {
            return [];
        }
        $width = $rendition['w'];
        if (function_exists('wpc_retina_on') && !wpc_retina_on()) {
            $ratio = (isset($document['meta']['mobile_dpr']) && is_numeric($document['meta']['mobile_dpr']) && $document['meta']['mobile_dpr'] > 0 && $document['meta']['mobile_dpr'] <= 4)
                ? (float) $document['meta']['mobile_dpr'] : 1.75;
            $slot = (isset($element['css_w']) && is_numeric($element['css_w']) && $element['css_w'] > 0) ? (int) ceil((float) $element['css_w']) : (int) ceil($width / $ratio);
            $width = min($width, max(64, $slot));
        }
        return ['src' => $rendition['src'], 'w' => $width, 'fit' => 'width'];
    }

    public static function bgMobileSourceOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('bg_mobile_src') === 1;
    }

    const BG_EDGE_RUNG_MAX = 2560;

    public static function bgMobileEdgeRungOn()
    {
        return self::bgMobileSourceOn() && (int) wpc_policy_cohort('bg_mobile_edge_rung') === 1
            && self::bgMobileCdnOn() && self::bgMobileZoneHost() !== ''
            && function_exists('wpc_cdn_drives_images') && wpc_cdn_drives_images();
    }

    public static function bgMobileCdnOn()
    {
        if (class_exists('wps_cdn_rewrite') && isset(wps_cdn_rewrite::$cdnEnabled)) {
            return (string) wps_cdn_rewrite::$cdnEnabled === '1';
        }
        return function_exists('wpc_cdn_active') && wpc_cdn_active()['on'];
    }

    public static function bgMobileZoneHost()
    {
        $zone = function_exists('get_option') ? strtolower(trim((string) strtok((string) get_option('ic_cdn_zone_name'), '/'))) : '';
        return preg_match('/^[a-z0-9-]{1,63}\.zapwp\.com$/', $zone) ? $zone : '';
    }

    public static function bgMobileEdgeWhy($to, $was, $need, &$found)
    {
        $found = [];
        $zone = self::bgMobileZoneHost();
        if ($zone === '' || !is_string($to) || !preg_match('#^https://([a-z0-9.-]+)(/[^?\#\s"\'<>\\\\@]*)$#Di', $to, $address) || strtolower($address[1]) !== $zone) {
            return 'zone';
        }
        if (!class_exists('wps_rewriteLogic') || !wps_rewriteLogic::wpc_rung_zone_lane((string) $was)) {
            return 'lane';
        }
        $wasPath = (string) parse_url((string) $was, PHP_URL_PATH);
        if (strpos($wasPath, '..') !== false || strpos($wasPath, '//') !== false || strpos($address[2], '..') !== false || strpos($address[2], '//') !== false
            || !preg_match('#^(/(?:[^/]+/)*)([^/]+)\.(jpe?g|png|webp|avif)$#Di', $wasPath, $upload) || preg_match('/-\d+x\d+$|-\d+w$/i', $upload[2])) {
            return 'upload';
        }
        if (!preg_match('#^' . preg_quote($upload[1] . $upload[2], '#') . '-([1-9]\d{1,4})w\.' . preg_quote($upload[3], '#') . '$#D', $address[2], $rung)) {
            return 'name';
        }
        $w = (int) $rung[1];
        if ($w !== $need || $w > self::BG_EDGE_RUNG_MAX) {
            return 'size';
        }
        $wasFile = self::installFile($was);
        if ($wasFile === '' || !@is_file($wasFile)) {
            return 'file';
        }
        $dims = function_exists('wpc_image_file_dims') ? wpc_image_file_dims($wasFile) : null;
        if (!is_array($dims) || (float) $dims[0] <= 0 || (float) $dims[1] <= 0) {
            return 'dims';
        }
        if ($w >= (int) $dims[0]) {
            return 'size';
        }
        $found = ['w' => $w, 'h' => max(1, (int) round($w * (float) $dims[1] / (float) $dims[0])), 'file' => $wasFile];
        return '';
    }

    public static function bgDeriveOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('phone_bg_derive') === 1;
    }

    public static function setBgDerived(array $record)
    {
        self::$bgDerived = $record;
        unset(self::$hero['one']);
    }

    public static function bgDerived()
    {
        return self::$bgDerived;
    }

    public static function bgMobileSource($device)
    {
        if ($device !== 'mobile') {
            return [];
        }
        $crit = self::bgMobileSourceCrit($device);
        if ($crit !== [] && (self::bgMobileSourceStands($crit) || self::$bgDerived === [])) {
            return $crit;
        }
        return self::$bgDerived;
    }

    public static function bgMobileSourceStands(array $crit)
    {
        return $crit !== [] && !(isset($crit['state'], $crit['why']) && $crit['state'] === 'refused' && $crit['why'] === 'lane');
    }

    const LCP_READ_SKIPPED_REASON = 'completeness_only';

    const BG_DERIVE_WIDTH = 768;

    public static function bgDeriveNeed()
    {
        return self::BG_DERIVE_WIDTH;
    }

    public static function bgMobileAddressWhy($to, $was)
    {
        $address = '#^https?://[^/?\#\s"\'<>\\\\]+/[^?\#\s"\'<>\\\\]*\.(?:jpe?g|png|webp|avif)$#i';
        if (!is_string($to) || !is_string($was) || strlen($to) > 2048 || strlen($was) > 2048 || !preg_match($address, $to) || !preg_match($address, $was)) {
            return 'url';
        }
        if (!self::ownHost((string) parse_url($to, PHP_URL_HOST)) || !self::ownHost((string) parse_url($was, PHP_URL_HOST))) {
            return 'host';
        }
        return '';
    }

    public static function uploadFileExists($url)
    {
        $file = is_string($url) ? self::installFile($url) : '';
        return $file !== '' && @is_file($file);
    }

    public static function uploadFilePath($url)
    {
        $file = is_string($url) ? self::installFile($url) : '';
        return $file !== '' && @is_file($file) ? $file : '';
    }

    public static function bgMobileSizeWhy($to, $was, $need, &$found)
    {
        $found = [];
        $toPath = (string) parse_url($to, PHP_URL_PATH);
        $wasPath = (string) parse_url($was, PHP_URL_PATH);
        $folder = substr($wasPath, 0, (int) strrpos($wasPath, '/') + 1);
        $wasBase = substr($wasPath, strlen($folder));
        $dot = (int) strrpos($wasBase, '.');
        $name = substr($wasBase, 0, $dot);
        $ext = substr($wasBase, $dot + 1);
        if (strpos($toPath, $folder) !== 0 || !preg_match('#^' . preg_quote($name, '#') . '-(\d{2,5})x(\d{2,5})\.' . preg_quote($ext, '#') . '$#', substr($toPath, strlen($folder)), $size)) {
            return 'name';
        }
        $toFile = self::installFile($to);
        $wasFile = self::installFile($was);
        if ($toFile === '' || $wasFile === '' || !@is_file($toFile) || !@is_file($wasFile)) {
            return 'file';
        }
        $dims = function_exists('wpc_image_file_dims') ? wpc_image_file_dims($wasFile) : null;
        if (!is_array($dims) || (float) $dims[0] <= 0 || (float) $dims[1] <= 0) {
            return 'dims';
        }
        $w = (int) $size[1];
        $h = (int) $size[2];
        if ($w >= (int) $dims[0] || $w < $need) {
            return 'size';
        }
        $aspect = (float) $dims[0] / (float) $dims[1];
        if ($h < 1 || abs(($w / $h) - $aspect) > 0.02 * $aspect) {
            return 'aspect';
        }
        $found = ['w' => $w, 'h' => $h, 'file' => $toFile];
        return '';
    }

    public static function bgMobileSourceCrit($device, $given = null)
    {
        if ($device !== 'mobile' || !self::bgMobileSourceOn()) {
            return [];
        }
        $document = is_array($given) ? $given : self::document(true);
        if (!is_array($document) || self::documentHolds($document, 'mobile')) {
            return [];
        }
        $leg = (isset($document['leg_status']['mobile']) && is_array($document['leg_status']['mobile'])) ? $document['leg_status']['mobile'] : [];
        if (array_key_exists('measured', $leg) && empty($leg['measured'])) {
            return [];
        }
        $element = (isset($document['lcp_element']['mobile']) && is_array($document['lcp_element']['mobile'])) ? $document['lcp_element']['mobile'] : [];
        if (!isset($element['bg_mobile_src']) || !is_array($element['bg_mobile_src'])) {
            return [];
        }
        $record = $element['bg_mobile_src'];
        $refuse = static function ($why) {
            return ['state' => 'refused', 'why' => $why];
        };
        $to = isset($record['to']) ? $record['to'] : null;
        $was = (isset($record['was']) && is_array($record['was']) && isset($record['was']['url'])) ? $record['was']['url'] : null;
        $need = isset($record['need_px']) ? $record['need_px'] : null;
        $edge = isset($record['kind']) && $record['kind'] === 'edge_rung' && self::bgMobileEdgeRungOn();
        if (!isset($record['v']) || $record['v'] !== 1 || !isset($record['kind']) || ($record['kind'] !== 'wp_intermediate' && !$edge)
            || !is_string($to) || !is_string($was) || !is_int($need) || $need < 1 || $need > 8192) {
            return $refuse('shape');
        }
        if (!isset($element['type']) || $element['type'] !== 'bg') {
            return $refuse('type');
        }
        $why = self::bgMobileAddressWhy($to, $was);
        if ($why !== '') {
            return $refuse($why);
        }
        if (isset($record['from']) && $record['from'] !== $was) {
            return $refuse('from');
        }
        if (!isset($element['url']) || $element['url'] !== $to) {
            return $refuse('element');
        }
        $why = $edge ? self::bgMobileEdgeWhy($to, $was, $need, $found) : self::bgMobileSizeWhy($to, $was, $need, $found);
        if ($why !== '') {
            return $refuse($why);
        }
        $ok = ['state' => 'ok', 'to' => $to, 'was' => $was, 'w' => $found['w'], 'h' => $found['h'], 'need_px' => $need, 'file' => $found['file'], 'src' => 'crit'];
        if ($edge) {
            $ok['edge'] = true;
        }
        return $ok;
    }

    public static function bgMobileSourceNamed($device)
    {
        if ($device !== 'mobile') {
            return false;
        }
        $document = self::document(true);
        $element = (is_array($document) && isset($document['lcp_element']['mobile']) && is_array($document['lcp_element']['mobile'])) ? $document['lcp_element']['mobile'] : [];
        $record = (isset($element['bg_mobile_src']) && is_array($element['bg_mobile_src'])) ? $element['bg_mobile_src'] : [];
        return $record !== [] && isset($element['type'], $element['url'], $record['v'], $record['kind'], $record['to'], $record['was']['url'])
            && $element['type'] === 'bg' && $record['v'] === 1 && ($record['kind'] === 'wp_intermediate' || ($record['kind'] === 'edge_rung' && self::bgMobileEdgeRungOn()))
            && is_string($record['to']) && is_string($record['was']['url']) && $element['url'] === $record['to'];
    }

    public static function heroLqipOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('hero_lqip') === 1;
    }

    public static function heroLqipEarlyOn()
    {
        if (defined('WPC_HERO_LQIP_EARLY_OFF') && WPC_HERO_LQIP_EARLY_OFF) {
            return false;
        }
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('hero_lqip_early') === 1;
    }

    public static function heroLqipCombinedOn()
    {
        if (defined('WPC_HERO_LQIP_COMBINED_OFF') && WPC_HERO_LQIP_COMBINED_OFF) {
            return false;
        }
        if (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_hero_lqip_combined') === 1) {
            return false;
        }
        return !function_exists('apply_filters') || apply_filters('wpc_hero_lqip_combined', true) !== false;
    }

    public static function heroLqipCombinedLane()
    {
        return class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_combined_crit_on')
            && wps_rewriteLogic::wpc_combined_crit_on() && self::heroLqipCombinedOn();
    }

    public static function heroLqip($device)
    {
        if ($device !== 'mobile' || !self::heroLqipOn()) {
            return [];
        }
        if (isset(self::$heroLqip[$device])) {
            return self::$heroLqip[$device];
        }
        return self::$heroLqip[$device] = self::heroLqipRecord();
    }

    private static function heroLqipRecord()
    {
        if (!class_exists('wps_rewriteLogic')) {
            return [];
        }
        if (wps_rewriteLogic::wpc_combined_crit_on() && !self::heroLqipCombinedOn()) {
            return ['state' => 'skipped', 'why' => 'combined-crit'];
        }
        $document = self::document(true);
        if (!is_array($document)) {
            return ['state' => 'skipped', 'why' => 'no-document'];
        }
        if (self::documentHolds($document, 'mobile')) {
            return ['state' => 'skipped', 'why' => 'held'];
        }
        $leg = (isset($document['leg_status']['mobile']) && is_array($document['leg_status']['mobile'])) ? $document['leg_status']['mobile'] : [];
        if (array_key_exists('measured', $leg) && empty($leg['measured'])) {
            return ['state' => 'skipped', 'why' => 'unmeasured'];
        }
        $container = (isset($document['lcp_element']['mobile']) && is_array($document['lcp_element']['mobile'])) ? $document['lcp_element']['mobile'] : [];
        if (!array_key_exists('hero_lqip', $container)) {
            return ['state' => 'skipped', 'why' => 'no-record'];
        }
        $refuse = static function ($why) {
            return ['state' => 'refused', 'why' => $why];
        };
        $record = $container['hero_lqip'];
        if (!is_array($record) || !isset($record['v']) || $record['v'] !== 2
            || !isset($record['kind'], $record['sel'], $record['layers_tpl'], $record['token'], $record['media'], $record['hero_url'], $record['sig'], $record['images'])
            || $record['kind'] !== 'hero_lqip'
            || !is_string($record['sel']) || !is_string($record['layers_tpl']) || !is_string($record['token']) || !is_string($record['media']) || !is_string($record['hero_url']) || !is_string($record['sig'])
            || !preg_match('/^[A-Za-z0-9{}_\-]{1,32}$/D', $record['token'])
            || !is_array($record['images']) || array_values($record['images']) !== $record['images']) {
            return $refuse('shape');
        }
        $element = self::lcpElement('mobile', true);
        if (!isset($element['type']) || $element['type'] !== 'bg') {
            return $refuse('type');
        }
        if (isset($element['pseudo']) && is_string($element['pseudo']) && $element['pseudo'] !== '') {
            return $refuse('pseudo');
        }
        $heroPicture = self::heroLqipFile($record['hero_url'], true);
        $ownsHero = false;
        if ($heroPicture !== '') {
            foreach (['url', 'entry_url', 'net_url', 'zone_url', 'src'] as $field) {
                if (isset($element[$field]) && is_string($element[$field]) && self::heroLqipFile($element[$field], true) === $heroPicture) {
                    $ownsHero = true;
                }
            }
        }
        if (!$ownsHero) {
            return $refuse('element');
        }
        $sel = $record['sel'];
        $compound = '(?=[A-Za-z#.])(?:[A-Za-z][A-Za-z0-9-]*)?(?:[#.][A-Za-z_-][A-Za-z0-9_-]*)*(?::nth-of-type\(\d+\))*';
        if ($sel === '' || strlen($sel) > self::num('HERO_LQIP_SELECTOR_MAX')
            || !preg_match('/^' . $compound . '(?:(?: *> *| +)' . $compound . ')*$/D', $sel)) {
            return $refuse('sel');
        }
        $token = $record['token'];
        $template = $record['layers_tpl'];
        $rest = str_replace($token, '', $template);
        if (strlen($template) > self::num('HERO_LQIP_LAYERS_MAX') || substr_count($template, $token) !== 1
            || !preg_match('/^[A-Za-z0-9#%(),.\s+\-\/]*$/', $rest)
            || (preg_match_all('/([A-Za-z-]+)\s*\(/', $rest, $functions) && array_diff(array_map('strtolower', $functions[1]), ['linear-gradient', 'radial-gradient', 'conic-gradient', 'repeating-linear-gradient', 'repeating-radial-gradient', 'repeating-conic-gradient', 'rgb', 'rgba', 'hsl', 'hsla']) !== [])) {
            return $refuse('layers');
        }
        $layers = str_replace($token, '{lqip}', $template);
        if (!preg_match('/^[A-Za-z0-9_-]{6,64}$/D', $record['sig'])) {
            return $refuse('sig');
        }
        $media = $record['media'];
        if (strlen($media) < 1 || strlen($media) > 200 || !preg_match('/^[A-Za-z0-9() :.,\-]+$/D', $media) || strpos($media, '(') === false) {
            return $refuse('media');
        }
        $media = self::heroLqipMedia($media);
        if (wps_rewriteLogic::wpc_combined_crit_on() && stripos($media, 'max-width') === false) {
            return $refuse('media');
        }
        $images = $record['images'];
        if ($images === [] || count($images) > self::num('HERO_LQIP_IMAGES_MAX')) {
            return $refuse('images');
        }
        $uris = [];
        foreach ($images as $entry) {
            if (!is_array($entry) || !isset($entry['type'], $entry['uri']) || !is_string($entry['type']) || !is_string($entry['uri']) || array_key_exists($entry['type'], $uris)) {
                return $refuse('images');
            }
            $uris[$entry['type']] = $entry['uri'];
        }
        if (!isset($uris['image/webp'])) {
            return $refuse('image');
        }
        $webp = self::heroLqipImage($uris['image/webp'], 'webp');
        $avif = isset($uris['image/avif']) ? self::heroLqipImage($uris['image/avif'], 'avif') : '';
        if ($webp === null || $avif === null) {
            return $refuse('image');
        }
        $keepAvif = $avif !== '';
        $capped = false;
        if ($keepAvif && strlen($webp) + strlen($avif) > self::num('HERO_LQIP_INLINE_MAX')) {
            $keepAvif = false;
            $capped = true;
        }
        $names = [$record['hero_url']];
        foreach (['url', 'entry_url', 'net_url', 'zone_url', 'src'] as $field) {
            if (isset($element[$field]) && is_string($element[$field])) {
                $names[] = $element[$field];
            }
        }
        if (isset($container['bg_mobile_src']) && is_array($container['bg_mobile_src'])) {
            foreach ([isset($container['bg_mobile_src']['to']) ? $container['bg_mobile_src']['to'] : null, isset($container['bg_mobile_src']['was']['url']) ? $container['bg_mobile_src']['was']['url'] : null] as $name) {
                if (is_string($name)) {
                    $names[] = $name;
                }
            }
        }
        return [
            'state'  => 'ok',
            'sel'    => $sel,
            'layers' => $layers,
            'media'  => $media,
            'webp'   => $uris['image/webp'],
            'avif'   => $keepAvif ? $uris['image/avif'] : '',
            'sig'    => $record['sig'],
            'url'    => $record['hero_url'],
            'names'  => array_values(array_unique($names)),
            'capped' => $capped,
            'bytes'  => strlen($webp) + ($keepAvif ? strlen($avif) : 0),
        ];
    }

    public static function heroLqipMedia($media)
    {
        $media = (string) $media;
        $max = (float) self::HERO_LQIP_MEDIA_MAX;
        $out = preg_replace_callback('/\bmax-width\s*:\s*(\d+(?:\.\d+)?)px/i', static function ($m) use ($max) {
            return (float) $m[1] > $max ? 'max-width: ' . self::HERO_LQIP_MEDIA_MAX . 'px' : $m[0];
        }, $media);
        return is_string($out) ? $out : $media;
    }

    public static function heroLqipFile($url, $picture = false)
    {
        $u = html_entity_decode((string) $url, ENT_QUOTES);
        $inner = strrpos($u, '/u:http');
        if ($inner !== false) {
            $u = substr($u, $inner + 3);
        }
        if (preg_match('#^https?://[^/]+/m:0/a:(https?://.+)$#i', $u, $wrapped)) {
            $u = $wrapped[1];
        }
        $path = (string) parse_url($u, PHP_URL_PATH);
        if ($path === '') {
            return '';
        }
        $at = strrpos($path, '/wp-content/');
        $id = rawurldecode($at !== false ? substr($path, $at) : basename($path));
        $id = (string) preg_replace('/\.(avif|webp)$/i', '', $id);
        $id = (string) preg_replace('/\.[a-z0-9]{2,5}$/i', '', $id);
        if ($picture) {
            $id = (string) preg_replace(self::HERO_LQIP_RUNG, '', $id);
            $id = (string) preg_replace('/-(?:scaled|rotated)$/i', '', (string) preg_replace('/-\d+x\d+$/', '', $id));
            $id = (string) preg_replace(self::HERO_LQIP_RUNG, '', $id);
        }
        return strlen($id) > 1 ? strtolower($id) : '';
    }

    private static function heroLqipImage($uri, $format)
    {
        if (strlen($uri) > 16000 || !preg_match('#^data:image/(webp|avif);base64,([A-Za-z0-9+/]+={0,2})$#D', $uri, $parts) || $parts[1] !== $format) {
            return null;
        }
        $bytes = base64_decode($parts[2], true);
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > self::num('HERO_LQIP_IMAGE_MAX')) {
            return null;
        }
        if ($format === 'webp') {
            return (strlen($bytes) > 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') ? $bytes : null;
        }
        $head = substr($bytes, 0, 32);
        return (strlen($bytes) > 12 && substr($bytes, 4, 4) === 'ftyp' && (strpos($head, 'avif') !== false || strpos($head, 'avis') !== false)) ? $bytes : null;
    }

    public static function imgLqipOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('img_lqip') === 1;
    }

    public static function imgLqipCombinedOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('img_lqip_combined') === 1
            && (!function_exists('apply_filters') || apply_filters('wpc_img_lqip_combined', true) !== false);
    }

    public static function imgLqipCombinedLane()
    {
        return self::imgLqipOn() && class_exists('wps_rewriteLogic') && wps_rewriteLogic::wpc_combined_crit_on() && self::imgLqipCombinedOn();
    }

    public static function imgLqip($device)
    {
        if ($device !== 'mobile' || !self::imgLqipOn()) {
            return [];
        }
        if (isset(self::$imgLqip[$device])) {
            return self::$imgLqip[$device];
        }
        return self::$imgLqip[$device] = self::imgLqipRecord();
    }

    private static function imgLqipRecord()
    {
        if (!class_exists('wps_rewriteLogic')) {
            return [];
        }
        if (wps_rewriteLogic::wpc_combined_crit_on() && !self::imgLqipCombinedOn()) {
            return ['state' => 'skipped', 'why' => 'combined-crit'];
        }
        $document = self::document(true);
        if (!is_array($document)) {
            return ['state' => 'skipped', 'why' => 'no-document'];
        }
        if (self::documentHolds($document, 'mobile')) {
            return ['state' => 'skipped', 'why' => 'held'];
        }
        $leg = (isset($document['leg_status']['mobile']) && is_array($document['leg_status']['mobile'])) ? $document['leg_status']['mobile'] : [];
        if (array_key_exists('measured', $leg) && empty($leg['measured'])) {
            return ['state' => 'skipped', 'why' => 'unmeasured'];
        }
        $container = (isset($document['lcp_element']['mobile']) && is_array($document['lcp_element']['mobile'])) ? $document['lcp_element']['mobile'] : [];
        if (!array_key_exists('img_lqip', $container)) {
            return ['state' => 'skipped', 'why' => 'no-record'];
        }
        $refuse = static function ($why) {
            return ['state' => 'refused', 'why' => $why];
        };
        $r = $container['img_lqip'];
        if (!is_array($r) || !isset($r['v'], $r['kind'], $r['hero_url'], $r['sig'], $r['source_sig'], $r['match'], $r['box_css'], $r['nat'], $r['fit'], $r['images'])
            || $r['v'] !== 1 || $r['kind'] !== 'img_lqip' || !is_string($r['hero_url']) || !is_string($r['sig']) || !is_string($r['source_sig'])
            || !is_array($r['match']) || !isset($r['match']['key'], $r['match']['file']) || !is_string($r['match']['key']) || !is_string($r['match']['file'])
            || !is_array($r['box_css']) || !is_array($r['nat']) || !is_array($r['fit']) || !is_array($r['images']) || array_values($r['images']) !== $r['images']
            || !isset($r['vp']['w'], $r['vp']['h']) || !is_int($r['vp']['w']) || !is_int($r['vp']['h']) || $r['vp']['w'] < 1 || $r['vp']['h'] < 1) {
            return $refuse('shape');
        }
        foreach (['lazy', 'picture', 'srcset'] as $flag) {
            if (!isset($r[$flag]) || !is_bool($r[$flag])) {
                return $refuse('shape');
            }
        }
        if (!preg_match('/^[0-9a-f]{16}$/D', $r['sig']) || !preg_match('/^[0-9a-f]{16}$/D', $r['source_sig'])) {
            return $refuse('sig');
        }
        $key = self::heroLqipFile($r['hero_url'], true);
        if ($key === '' || $r['match']['key'] !== $key || $r['match']['file'] !== self::heroLqipFile($r['hero_url'])) {
            return $refuse('match');
        }
        $element = self::lcpElement('mobile', true);
        if (!isset($element['type']) || $element['type'] !== 'img') {
            return $refuse('type');
        }
        $owns = false;
        foreach (['url', 'entry_url', 'net_url', 'zone_url', 'src'] as $field) {
            if (isset($element[$field]) && is_string($element[$field]) && self::heroLqipFile($element[$field], true) === $key) {
                $owns = true;
            }
        }
        if (!$owns) {
            return $refuse('element');
        }
        $fit = $r['fit'];
        $sizes = ['cover' => 'cover', 'fill' => '100% 100%'];
        if (!isset($fit['object_fit'], $fit['size'], $fit['position']) || !is_string($fit['object_fit']) || !isset($sizes[$fit['object_fit']])
            || $fit['size'] !== $sizes[$fit['object_fit']] || !is_string($fit['position']) || strlen($fit['position']) > 40
            || !preg_match('/^-?\d+(?:\.\d+)?(?:px|%) -?\d+(?:\.\d+)?(?:px|%)$/D', $fit['position'])) {
            return $refuse('fit');
        }
        $box = $r['box_css'];
        if (!isset($box['w'], $box['h']) || !is_int($box['w']) || !is_int($box['h']) || $box['w'] < 1 || $box['h'] < 1 || $box['w'] > 4096 || $box['h'] > 4096) {
            return $refuse('box');
        }
        $nat = $r['nat'];
        if (!isset($nat['w'], $nat['h']) || !is_int($nat['w']) || !is_int($nat['h']) || $nat['w'] < 1 || $nat['h'] < 1) {
            return $refuse('shape');
        }
        if ($nat['w'] > self::num('IMG_LQIP_WIDTH_MAX')) {
            return $refuse('too-wide');
        }
        $image = count($r['images']) === 1 ? $r['images'][0] : null;
        if (!is_array($image) || !isset($image['type'], $image['uri'], $image['w'], $image['h']) || $image['type'] !== 'image/webp' || !is_string($image['uri'])
            || !is_int($image['w']) || !is_int($image['h']) || $image['w'] < 1 || $image['h'] < 1) {
            return $refuse('image');
        }
        $bytes = self::imgLqipImage($image['uri']);
        $area = $box['w'] * $box['h'];
        if ($bytes === null || abs(($image['w'] / $image['h']) / ($nat['w'] / $nat['h']) - 1) > 0.01 || $image['w'] * $image['h'] < $area
            || strlen($bytes) * 8 / $area < 0.08 || strlen($bytes) * 8 / ($image['w'] * $image['h']) < 0.08) {
            return $refuse('image');
        }
        $vw = $r['vp']['w'];
        if ($vw > self::IMG_LQIP_PHONE_MAX || $image['w'] * $image['h'] < min($nat['w'] * $nat['h'], $area * pow(self::IMG_LQIP_PHONE_MAX / $vw, 2))) {
            return $refuse('bound');
        }
        if (wps_rewriteLogic::wpc_combined_crit_on()) {
            $desktop = self::lcpElement('desktop', true);
            if ($desktop !== []) {
                $shared = false;
                foreach (['url', 'entry_url', 'net_url', 'zone_url', 'src'] as $field) {
                    if (isset($desktop[$field]) && is_string($desktop[$field]) && self::heroLqipFile($desktop[$field], true) === $key) {
                        $shared = true;
                    }
                }
                if (!$shared) {
                    return $refuse('desktop-hero');
                }
            }
        }
        return [
            'state'    => 'ok',
            'sig'      => $r['sig'],
            'url'      => $r['hero_url'],
            'key'      => $key,
            'uri'      => $image['uri'],
            'bytes'    => strlen($bytes),
            'size'     => $fit['size'],
            'position' => $fit['position'],
            'box'      => [$box['w'], $box['h']],
            'lazy'     => $r['lazy'],
            'picture'  => $r['picture'],
            'srcset'   => $r['srcset'],
        ];
    }

    private static function imgLqipImage($uri)
    {
        if (strlen($uri) > 60000 || !preg_match('#^data:image/webp;base64,([A-Za-z0-9+/]+={0,2})$#D', $uri, $parts)) {
            return null;
        }
        $bytes = base64_decode($parts[1], true);
        if (!is_string($bytes) || strlen($bytes) <= 12 || strlen($bytes) > self::num('IMG_LQIP_IMAGE_MAX')) {
            return null;
        }
        return (substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') ? $bytes : null;
    }

    private static function installFile($url)
    {
        if (!function_exists('wpc_install_file_real') || !defined('ABSPATH')) {
            return '';
        }
        $path = (string) parse_url((string) $url, PHP_URL_PATH);
        if ($path === '' || $path[0] !== '/' || strpos($path, '..') !== false || strpos($path, "\0") !== false) {
            return '';
        }
        $uploads = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        if (is_array($uploads) && !empty($uploads['baseurl']) && !empty($uploads['basedir'])) {
            $basePath = rtrim((string) parse_url((string) $uploads['baseurl'], PHP_URL_PATH), '/');
            if ($basePath !== '' && strpos($path, $basePath . '/') === 0) {
                return wpc_install_file_real(rtrim((string) $uploads['basedir'], '/') . substr($path, strlen($basePath)));
            }
        }
        $sitePath = function_exists('site_url') ? rtrim((string) parse_url((string) site_url('/'), PHP_URL_PATH), '/') : '';
        $relative = ($sitePath !== '' && strpos($path, $sitePath . '/') === 0) ? substr($path, strlen($sitePath)) : $path;
        return wpc_install_file_real(rtrim((string) ABSPATH, '/') . $relative);
    }

    public static function heroOneUrlOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('hero_one_url') === 1;
    }

    public static function heroPhoneUrl($device = 'mobile')
    {
        if ($device !== 'mobile' || (!self::heroOneUrlOn() && self::$bgDerived === []) || !class_exists('wps_ic_image_preload_set')) {
            return [];
        }
        if (array_key_exists('one', self::$hero)) {
            return self::$hero['one'];
        }
        self::$hero['one'] = [];
        $record = self::bgMobileSource('mobile');
        if ($record !== [] && $record['state'] === 'ok') {
            if (!empty($record['edge'])) {
                return self::$hero['one'] = ['source' => 'bg_mobile_src', 'url' => $record['to'], 'was' => $record['was'], 'key' => wps_ic_image_preload_set::imageKey($record['to'], true), 'edge' => true];
            }
            return self::$hero['one'] = ['source' => 'bg_mobile_src', 'url' => $record['to'], 'was' => $record['was'], 'key' => wps_ic_image_preload_set::imageKey($record['to'])];
        }
        if (!self::heroOneUrlOn()) {
            return [];
        }
        $document = self::document(true);
        if (!is_array($document) || self::documentHolds($document, 'mobile')) {
            return [];
        }
        $leg = (isset($document['leg_status']['mobile']) && is_array($document['leg_status']['mobile'])) ? $document['leg_status']['mobile'] : [];
        if (array_key_exists('measured', $leg) && empty($leg['measured'])) {
            return [];
        }
        $element = self::lcpElement('mobile', true);
        if (!isset($element['type']) || $element['type'] !== 'bg') {
            return [];
        }
        $address = '#^https?://[^/?\#\s"\'<>\\\\]+/[^?\#\s"\'<>\\\\]*\.(?:jpe?g|png|webp|avif)(?:\?src=[a-z0-9]{3,4})?$#i';
        $named = [];
        foreach (['net_url', 'url', 'entry_url', 'src', 'fetched_url'] as $field) {
            if (isset($element[$field]) && is_string($element[$field])) {
                $value = trim($element[$field]);
                if (strlen($value) <= 2048 && preg_match($address, $value) && self::ownHost((string) parse_url($value, PHP_URL_HOST))) {
                    $named[] = $value;
                }
            }
        }
        if ($named === []) {
            return [];
        }
        $key = wps_ic_image_preload_set::imageKey($named[0]);
        $same = [];
        foreach ($named as $value) {
            if ($key !== '' && wps_ic_image_preload_set::imageKey($value) === $key) {
                $same[] = $value;
            }
        }
        if ($same === []) {
            return [];
        }
        $cheapest = $same[0];
        foreach ($same as $value) {
            if (self::heroCostsMore($cheapest, $value)) {
                $cheapest = $value;
            }
        }
        if (class_exists('wps_ic_hero_land') && self::heroNeedPx('mobile') > 0) {
            $rung = wps_ic_hero_land::needRungUrl($cheapest, 'mobile');
            if ($rung !== '') {
                return self::$hero['one'] = ['source' => 'crit', 'url' => $rung, 'key' => $key, 'need' => true];
            }
        }
        $rung = self::heroCheapestRung($cheapest, $element);
        if ($rung !== '') {
            $cheapest = $rung;
        }
        return self::$hero['one'] = ['source' => 'crit', 'url' => $cheapest, 'key' => $key];
    }

    private static function heroCheapestRung($sample, array $element)
    {
        $inner = self::heroInner($sample);
        $path = (string) parse_url($inner, PHP_URL_PATH);
        $name = self::heroName($inner);
        if ($name === '' || strpos($path, '/wp-content/') === false || strpos($path, '..') !== false) {
            return '';
        }
        $need = self::heroNeed($element);
        $stem = (string) preg_replace('/-\d{2,5}x\d{2,5}$/', '', $name);
        $folder = rawurldecode(substr($path, 0, (int) strrpos($path, '/') + 1));
        $dir = '';
        foreach (['avif', 'webp', 'jpg', 'jpeg', 'png', 'gif'] as $format) {
            $file = self::installFile($folder . $name . '.' . $format);
            if ($file !== '' && @is_file($file)) {
                $dir = dirname($file);
                break;
            }
        }
        if ($need < 64 || $stem === '' || $dir === '') {
            return '';
        }
        $reference = self::heroAspect($folder . $name . '.jpg');
        if ($reference <= 0) {
            return '';
        }
        $names = [];
        foreach ((array) @glob($dir . '/' . preg_replace('/([\[\]*?\\\\])/', '\\\\$1', $stem) . '*') as $file) {
            $base = (string) preg_replace('/\.[a-z0-9]{2,5}$/i', '', basename($file));
            if (($base === $stem || preg_match('/^' . preg_quote($stem, '/') . '-\d{2,5}x\d{2,5}$/', $base)) && !in_array($base, $names, true)) {
                $names[] = $base;
            }
        }
        $fetched = (isset($element['fetched_url']) && is_string($element['fetched_url'])) ? self::heroName($element['fetched_url']) : '';
        $fetchedBytes = (isset($element['fetched_bytes']) && (is_int($element['fetched_bytes']) || (is_string($element['fetched_bytes']) && ctype_digit($element['fetched_bytes'])))) ? (int) $element['fetched_bytes'] : 0;
        $candidates = [];
        foreach ($names as $base) {
            $address = $folder . $base . '.jpg';
            $aspect = self::heroAspect($address);
            if ($aspect <= 0 || abs($aspect - $reference) > 0.02 * $reference || self::heroWidth($address) < $need) {
                continue;
            }
            $bytes = self::heroFileBytes($address);
            if ($bytes !== []) {
                $candidates[] = ['name' => $base, 'bytes' => $bytes];
            }
        }
        if (count($candidates) < 2) {
            return '';
        }
        foreach (['avif', 'webp', 'jpg', 'png', 'gif'] as $format) {
            $best = null;
            foreach ($candidates as $candidate) {
                if (!isset($candidate['bytes'][$format])) {
                    continue 2;
                }
                $size = ($candidate['name'] === $fetched && $fetchedBytes > 0 && $fetchedBytes <= 50000000 && ($format === 'avif' || $format === 'webp'))
                    ? $fetchedBytes : (int) $candidate['bytes'][$format];
                if ($best === null || $size < $best['size'] || ($size === $best['size'] && $candidate['name'] === $name)) {
                    $best = ['name' => $candidate['name'], 'size' => $size];
                }
            }
            return $best['name'] === $name ? '' : self::heroRename($sample, $name, $best['name']);
        }
        return '';
    }

    private static function heroNeed(array $element)
    {
        $phone = self::phoneHero('mobile');
        if ($phone !== [] && isset($phone['w'], $phone['src']) && wps_ic_image_preload_set::imageKey($phone['src']) !== ''
            && wps_ic_image_preload_set::imageKey($phone['src']) === wps_ic_image_preload_set::imageKey(isset($element['url']) ? (string) $element['url'] : '')) {
            return (int) $phone['w'];
        }
        $measured = self::heroFold() ? self::needPx('mobile', true) : 0;
        if ($measured > 0) {
            return $measured;
        }
        $dpr = self::measuredDpr('mobile');
        $box = (isset($element['css_w']) && is_numeric($element['css_w'])) ? (float) $element['css_w'] : 0.0;
        return $box > 0 ? (int) ceil($box * ($dpr > 0 ? $dpr : 2)) : 0;
    }

    private static function heroAspect($url)
    {
        $name = self::heroName($url);
        if (preg_match('/-(\d{2,5})x(\d{2,5})$/', $name, $size)) {
            return (float) $size[1] / (float) $size[2];
        }
        $path = (string) parse_url(self::heroInner($url), PHP_URL_PATH);
        if ($name === '' || strpos($path, '/wp-content/') === false || strpos($path, '..') !== false || !function_exists('wpc_image_file_dims')) {
            return 0.0;
        }
        $folder = substr($path, 0, (int) strrpos($path, '/') + 1);
        foreach (['jpg', 'jpeg', 'png', 'webp', 'avif'] as $format) {
            $file = self::installFile(rawurldecode($folder) . $name . '.' . $format);
            if ($file !== '' && @is_file($file)) {
                $dims = wpc_image_file_dims($file);
                if (is_array($dims) && (float) $dims[0] > 0 && (float) $dims[1] > 0) {
                    return (float) $dims[0] / (float) $dims[1];
                }
            }
        }
        return 0.0;
    }

    private static function heroRename($url, $name, $target)
    {
        foreach (array_unique([$name, rawurlencode($name)]) as $spelling) {
            $at = strrpos($url, '/' . $spelling . '.');
            if ($at !== false) {
                return substr($url, 0, $at + 1) . rawurlencode($target) . substr($url, $at + 1 + strlen($spelling));
            }
        }
        return '';
    }

    public static function heroOwnForm($url, $only = '')
    {
        $one = self::heroPhoneUrl();
        if ($one === [] || ($only !== '' && $one['source'] !== $only) || !is_string($url) || $url === '') {
            return '';
        }
        $name = self::heroName($url);
        $target = self::heroName($one['url']);
        if ($name === '' || $target === '' || strcasecmp($name, $target) === 0 || wps_ic_image_preload_set::imageKey($url) !== $one['key']) {
            return '';
        }
        $swap = !empty($one['need']) || (($one['source'] === 'bg_mobile_src')
            ? (strcasecmp($name, self::heroName($one['was'])) === 0 || (self::$bgDerived !== [] && self::heroWidth($url) > self::heroWidth($one['url'])))
            : self::heroCostsMore($url, $one['url']));
        if (!$swap) {
            return '';
        }
        if (!empty($one['edge'])) {
            $ext = static function ($address) {
                return strtolower((string) pathinfo((string) parse_url((string) $address, PHP_URL_PATH), PATHINFO_EXTENSION));
            };
            return $ext($url) === $ext($one['was']) ? $one['url'] : '';
        }
        return self::heroRename($url, $name, $target);
    }

    public static function heroCostsMore($url, $reference)
    {
        if (!is_string($url) || !is_string($reference) || $url === '' || $reference === '') {
            return false;
        }
        $mine = self::heroFileBytes($url);
        $theirs = self::heroFileBytes($reference);
        foreach ($mine as $format => $bytes) {
            if (isset($theirs[$format])) {
                return $bytes > $theirs[$format];
            }
        }
        $width = self::heroWidth($url);
        $other = self::heroWidth($reference);
        return $width > 0 && $other > 0 && $width > $other;
    }

    private static function heroName($url)
    {
        $inner = self::heroInner($url);
        $name = rawurldecode(basename((string) parse_url($inner, PHP_URL_PATH)));
        $name = (string) preg_replace('/\.(?:avif|webp)$/i', '', $name);
        return (string) preg_replace('/\.[a-z0-9]{2,5}$/i', '', $name);
    }

    private static function heroInner($url)
    {
        $inner = html_entity_decode((string) $url, ENT_QUOTES);
        $wrapped = strrpos($inner, '/u:http');
        return $wrapped === false ? $inner : substr($inner, $wrapped + 3);
    }

    private static function heroFileBytes($url)
    {
        $inner = self::heroInner($url);
        $path = (string) parse_url($inner, PHP_URL_PATH);
        $name = self::heroName($inner);
        if ($name === '' || strpos($path, '/wp-content/') === false || strpos($path, '..') !== false) {
            return [];
        }
        $folder = substr($path, 0, (int) strrpos($path, '/') + 1);
        $memo = $folder . $name;
        if (isset(self::$hero['bytes'][$memo])) {
            return self::$hero['bytes'][$memo];
        }
        $found = [];
        foreach (['avif', 'webp', 'jpg', 'jpeg', 'png', 'gif'] as $format) {
            $file = self::installFile(rawurldecode($folder) . $name . '.' . $format);
            $size = $file !== '' && @is_file($file) ? (int) @filesize($file) : 0;
            if ($size > 0) {
                $found[$format === 'jpeg' ? 'jpg' : $format] = $size;
            }
        }
        return self::$hero['bytes'][$memo] = $found;
    }

    private static function heroWidth($url)
    {
        $name = self::heroName($url);
        if (preg_match('/-(\d{2,5})x\d{2,5}$/', $name, $size)) {
            return (int) $size[1];
        }
        $inner = self::heroInner($url);
        $path = (string) parse_url($inner, PHP_URL_PATH);
        if ($name === '' || strpos($path, '/wp-content/') === false || strpos($path, '..') !== false || !function_exists('wpc_image_file_dims')) {
            return 0;
        }
        $folder = substr($path, 0, (int) strrpos($path, '/') + 1);
        foreach (['jpg', 'jpeg', 'png', 'webp', 'avif'] as $format) {
            $file = self::installFile(rawurldecode($folder) . $name . '.' . $format);
            if ($file !== '' && @is_file($file)) {
                $dims = wpc_image_file_dims($file);
                if (is_array($dims) && (float) $dims[0] > 0) {
                    return (int) $dims[0];
                }
            }
        }
        return 0;
    }

    public static function ownHost($host)
    {
        $strip = function ($name) {
            $name = strtolower(trim((string) $name));
            return strpos($name, 'www.') === 0 ? substr($name, 4) : $name;
        };
        $host = $strip($host);
        if ($host === '' || !function_exists('home_url')) {
            return false;
        }
        $home = $strip(parse_url(home_url(), PHP_URL_HOST));
        if ($home !== '' && ($host === $home || substr($host, -strlen('.' . $home)) === '.' . $home)) {
            return true;
        }
        foreach (['ic_cdn_zone_name', 'ic_custom_cname'] as $option) {
            $zone = function_exists('get_option') ? $strip(strtok((string) get_option($option), '/')) : '';
            if ($zone !== '' && $host === $zone) {
                return true;
            }
        }
        return false;
    }

    private static function lcpContainers($document, $device)
    {
        $containers = [];
        if (!is_array($document)) {
            return $containers;
        }
        if (isset($document['lcp'][$device]) && is_array($document['lcp'][$device])) {
            $containers[] = $document['lcp'][$device];
        }
        if (isset($document['lcp_element'][$device]) && is_array($document['lcp_element'][$device])) {
            $containers[] = $document['lcp_element'][$device];
        }
        if (isset($document[$device]['lcp_element']) && is_array($document[$device]['lcp_element'])) {
            $containers[] = $document[$device]['lcp_element'];
        }
        if (isset($document['lcp_element']) && is_array($document['lcp_element'])
            && (isset($document['lcp_element']['stem']) || isset($document['lcp_element']['url']))) {
            $containers[] = $document['lcp_element'];
        }
        return $containers;
    }

    public static function backgroundScopeOf(array $document, $device)
    {
        $why = 'sheet-selector';
        foreach (self::lcpContainers($document, $device) as $container) {
            if (($container['type'] ?? '') !== 'bg') {
                continue;
            }
            if (isset($container['dom_n']) && is_numeric($container['dom_n']) && (int) $container['dom_n'] > 1) {
                $why = 'sheet-multi-use';
            }
            if (self::heroRecordExactOn() && self::heroPseudoWhy($container) !== '') {
                return ['selector' => '', 'url' => '', 'why' => self::heroPseudoWhy($container)];
            }
            $container = self::with_proven_selector($container);
            if (empty($container['sel']) || !is_string($container['sel'])) {
                continue;
            }
            $pseudo = isset($container['pseudo']) && in_array($container['pseudo'], ['::before', '::after'], true) ? $container['pseudo'] : '';
            foreach (self::heroAddresses($container, true) as $url) {
                return ['selector' => trim($container['sel']) . $pseudo, 'url' => $url, 'why' => ''];
            }
        }
        return ['selector' => '', 'url' => '', 'why' => $why];
    }

    public static function paintSelector($device, $page = false)
    {
        $document = self::document($page);
        foreach (self::lcpContainers($document, $device) as $container) {
            if (self::heroRecordExactOn() && self::heroPseudoWhy($container) !== '') {
                return '';
            }
            $container = self::with_proven_selector($container);
            if (!isset($container['sel']) || !is_string($container['sel']) || trim($container['sel']) === '') {
                continue;
            }
            $selector = trim($container['sel']);
            $pseudo = (isset($container['pseudo']) && is_string($container['pseudo'])
                && ($container['pseudo'] === '::before' || $container['pseudo'] === '::after')) ? $container['pseudo'] : '';
            return $selector . $pseudo;
        }
        return '';
    }

    public static function lcpHeld($device, $page = false)
    {
        return self::documentHolds(self::document($page), $device);
    }

    public static function preloadHeld(array $devices = [])
    {
        if (!self::heroFold() || (defined('WPC_LCP_PRELOAD_HOLD_OFF') && WPC_LCP_PRELOAD_HOLD_OFF)) {
            return false;
        }
        if ($devices === []) {
            if (!class_exists('wps_rewriteLogic')) {
                return false;
            }
            $devices = wps_rewriteLogic::wpc_combined_crit_on() ? ['mobile', 'desktop'] : [!empty(wps_rewriteLogic::$isMobile) ? 'mobile' : 'desktop'];
        }
        foreach ($devices as $device) {
            if (!self::lcpHeld($device, true)) {
                return false;
            }
        }
        return function_exists('apply_filters') ? (bool) apply_filters('wpc_lcp_preload_honour_hold', true) : true;
    }

    public static function documentHolds($document, $device)
    {
        return is_array($document)
            && isset($document['lcp_element'][$device]['lever_view']) && is_array($document['lcp_element'][$device]['lever_view'])
            && ($document['lcp_element'][$device]['lever_view']['action'] ?? '') === 'hold';
    }

    public static function lcpUnknown($device)
    {
        $document = self::document(true);
        if (!is_array($document)) {
            return false;
        }
        $element = self::lcpElement($device, true);
        foreach (['url', 'net_url', 'stem', 'sel'] as $field) {
            if (!empty($element[$field])) {
                return false;
            }
        }
        $leg = (isset($document['leg_status'][$device]) && is_array($document['leg_status'][$device])) ? $document['leg_status'][$device] : null;

        if ($leg !== null && ($leg['lcp_read_reason'] ?? null) === self::LCP_READ_SKIPPED_REASON) {
            return false;
        }
        if ($leg !== null && (array_key_exists('measured', $leg) && empty($leg['measured']))) {
            return true;
        }
        if ($leg !== null && array_key_exists('lcp_read', $leg) && $leg['lcp_read'] === false) {
            return true;
        }
        return isset($document['lcp_element']) && is_array($document['lcp_element'])
            && array_key_exists($device, $document['lcp_element']) && $document['lcp_element'][$device] === null;
    }

    public static function freshFirstScreen($device, $strict = false)
    {
        $facts = self::foldFacts($device, false, $strict);
        $document = self::document(true, $strict);
        $leg = isset($document['leg_status'][$device]) ? $document['leg_status'][$device] : null;
        $cut = isset($document['atf_cut'][$device]) && is_array($document['atf_cut'][$device]) ? $document['atf_cut'][$device] : [];
        if ($facts === null || !is_array($leg) || empty($leg['measured']) || !is_array($facts['listed']) || count($facts['listed']) > 4096
            || $facts['cut'] > 0 || !empty($cut['dropped']) || !empty($cut['by_min_w']) || !empty($cut['by_max_n']) || !empty($cut['no_url'])
            || $facts['self'] || $facts['reason'] !== '') {
            return null;
        }
        $file = self::file(true, $strict);
        $modified = $file !== '' ? @filemtime($file) : false;
        $age = $modified === false ? PHP_INT_MAX : max(0, time() - (int) $modified);
        $facts['age'] = $age + ($facts['carried_age'] === null ? 0 : $facts['carried_age']);
        $facts['fresh'] = $facts['age'] <= self::FIRST_SCREEN_MAX_AGE;
        $facts['known'] = $facts['listed'];
        $facts['required'] = [];
        foreach (['atf_images', 'oversized_images', 'lcp'] as $field) {
            $entries = $field === 'lcp' ? [self::lcpElement($device, true, $strict, true)]
                : (isset($document[$field][$device]) && is_array($document[$field][$device]) ? $document[$field][$device] : []);
            if (count($entries) > 4096) { return null; }
            foreach ($entries as $entry) {
                if (!is_array($entry)) { continue; }
                $type = $field === 'lcp' ? (isset($entry['type']) ? (string) $entry['type'] : (!empty($entry['bg']) ? 'bg' : 'img')) : 'img';
                if ($field === 'lcp' && $type === 'text') { continue; }
                $names = [];
                foreach ($type === 'video' ? ['url'] : ['stem', 'url', 'src', 'net_url'] as $name) {
                    if (!empty($entry[$name]) && is_string($entry[$name])) {
                        $facts['known'][] = $entry[$name];
                        $names[] = $entry[$name];
                    }
                }
                if ($field !== 'oversized_images') {
                    $facts['required'][] = ['names' => $names, 'background' => $type === 'bg', 'video' => $type === 'video'];
                }
            }
        }
        return $facts;
    }

    public static function foldFacts($device, $trustComplete = false, $exact = false)
    {
        $document = self::document(true, $exact);
        if (!is_array($document)) {
            return null;
        }
        $leg = (isset($document['leg_status'][$device]) && is_array($document['leg_status'][$device])) ? $document['leg_status'][$device] : null;
        $trusted = $trustComplete && self::atfCompleteTrusted($document, $device, $leg);
        $complete = self::atfComplete($document, $device, $leg) || $trusted;
        if ($leg === null && !$complete) {
            return null;
        }
        $leg = $leg === null ? [] : $leg;
        $listed = null;
        if (isset($document['atf_images']) && is_array($document['atf_images'])
            && isset($document['atf_images'][$device]) && is_array($document['atf_images'][$device])) {
            $listed = [];
            foreach ($document['atf_images'][$device] as $entry) {
                if (is_array($entry) && !empty($entry['stem']) && is_string($entry['stem'])) {
                    $listed[] = $entry['stem'];
                }
            }
        }
        $element = self::lcpElement($device, true, $exact);
        $lcp = [];
        foreach (['stem', 'url', 'net_url'] as $field) {
            if (!empty($element[$field]) && is_string($element[$field])) {
                $lcp[] = $field === 'stem' ? $element[$field] : (string) basename((string) strtok($element[$field], '?#'));
            }
        }
        $carriedAge = null;
        if (isset($document['carried_from'][$device]['atf_images']) && is_array($document['carried_from'][$device]['atf_images'])) {
            $carriedAge = isset($document['carried_from'][$device]['atf_images']['age_s'])
                && is_numeric($document['carried_from'][$device]['atf_images']['age_s'])
                ? max(0, (int) $document['carried_from'][$device]['atf_images']['age_s']) : PHP_INT_MAX;
        }
        $facts = [
            'measured' => !empty($leg['measured']) || $complete,
            'complete' => $complete,
            'listed' => $listed,
            'lcp' => $lcp,
            'cut' => self::cutCouldHideAnImage(isset($document['atf_cut'][$device]) ? $document['atf_cut'][$device] : null),
            'self' => (!empty($leg['optimized_page']) || !empty($leg['self_measured']) || !empty($element['self_measured']))
                && !($complete && self::serviceAtLeast($document, self::ATF_COMPLETE_SELF_LIFT_SVC)),
            'carried_age' => $carriedAge,
            'reason' => (isset($leg['atf_reason']) && is_string($leg['atf_reason'])) ? $leg['atf_reason'] : '',
            'lcp_not_img' => self::elementNotImage($element),
        ];
        if ($trustComplete) {
            $facts['trusted'] = $trusted;
        }
        return $facts;
    }

    public static function videoFold($device, $exact = false)
    {
        $device = $device === 'mobile' ? 'mobile' : 'desktop';
        if (!class_exists('wps_rewriteLogic') || !method_exists('wps_rewriteLogic', 'wpc_image_stem')) {
            return null;
        }
        $facts = self::foldFacts($device, false, $exact);
        if ($facts === null || !$facts['measured'] || $facts['reason'] !== ''
            || ($facts['carried_age'] !== null && $facts['carried_age'] > (class_exists('wps_ic_lazy_verdict') ? wps_ic_lazy_verdict::CARRIED_MAX_AGE : 604800))) {
            return null;
        }
        $document = self::document(true, $exact);
        if (!is_array($document)) {
            return null;
        }
        $leg = (isset($document['leg_status'][$device]) && is_array($document['leg_status'][$device])) ? $document['leg_status'][$device] : [];
        if (array_key_exists('lcp_read', $leg) && $leg['lcp_read'] === false) {
            return null;
        }
        $vh = (isset($document['meta'][$device . '_vh']) && is_numeric($document['meta'][$device . '_vh'])) ? (int) $document['meta'][$device . '_vh'] : 0;
        if ($vh < 200) {
            return null;
        }
        $posters = [];
        $list = (isset($document['oversized_images'][$device]) && is_array($document['oversized_images'][$device])) ? $document['oversized_images'][$device] : [];
        foreach ($list as $entry) {
            if (!is_array($entry) || ($entry['kind'] ?? '') !== 'poster' || empty($entry['stem']) || !is_string($entry['stem'])
                || !isset($entry['top']) || !is_numeric($entry['top'])) {
                continue;
            }
            $stem = wps_rewriteLogic::wpc_image_stem($entry['stem']);
            if ($stem !== '' && (!isset($posters[$stem]) || (int) $entry['top'] < $posters[$stem])) {
                $posters[$stem] = (int) $entry['top'];
            }
        }
        $videos = [];
        foreach ($list as $entry) {
            if (!is_array($entry) || ($entry['kind'] ?? '') !== 'video' || empty($entry['src']) || !is_string($entry['src'])
                || !isset($entry['top']) || !is_numeric($entry['top'])) {
                continue;
            }
            $stem = wps_rewriteLogic::wpc_image_stem($entry['src']);
            if ($stem !== '' && (!isset($videos[$stem]) || (int) $entry['top'] < $videos[$stem])) {
                $videos[$stem] = (int) $entry['top'];
            }
        }
        $listed = [];
        foreach ((array) $facts['listed'] as $named) {
            $listed[] = wps_rewriteLogic::wpc_image_stem($named);
        }
        $element = self::lcpElement($device, true, $exact);
        $lcpVideo = isset($element['type']) && $element['type'] === 'video';
        $cv = self::cvContainers($device, $exact);
        return [
            'vh' => $vh,
            'posters' => $posters,
            'videos' => $videos,
            'listed' => $listed,
            'lcp_video' => $lcpVideo,
            'lcp_stem' => ($lcpVideo && !empty($element['stem']) && is_string($element['stem'])) ? wps_rewriteLogic::wpc_image_stem($element['stem']) : '',
            'containers' => $cv['state'] === 'measured' ? $cv['entries'] : [],
        ];
    }

    public static function videoPosters($device)
    {
        $device = $device === 'mobile' ? 'mobile' : 'desktop';
        $document = self::document(true);
        if (!is_array($document) || empty($document['video_posters']) || !is_array($document['video_posters'])) {
            return [];
        }
        $zones = function_exists('wpc_site_cdn_hosts') ? wpc_site_cdn_hosts() : [];
        $posters = [];
        $refused = [];
        foreach ($document['video_posters'] as $entry) {
            if (!is_array($entry) || ($entry['device'] ?? '') !== $device || empty($entry['src']) || !is_string($entry['src'])
                || empty($entry['poster']) || !is_string($entry['poster']) || empty($entry['frame_sha']) || !is_string($entry['frame_sha'])
                || !isset($entry['w'], $entry['h']) || !is_numeric($entry['w']) || !is_numeric($entry['h']) || (int) $entry['w'] < 1 || (int) $entry['h'] < 1) {
                continue;
            }
            $parts = parse_url($entry['poster']);
            if (!is_array($parts) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])
                || empty($parts['host']) || !isset($zones[strtolower(rtrim($parts['host'], '.'))]) || preg_match('/[\s"\'<>]/', $entry['poster'])) {
                continue;
            }
            $src = $entry['src'];
            if (isset($posters[$src]) && $posters[$src]['poster'] !== $entry['poster']) {
                $refused[$src] = true;
                continue;
            }
            $posters[$src] = ['poster' => $entry['poster'], 'w' => (int) $entry['w'], 'h' => (int) $entry['h'], 'frame_sha' => $entry['frame_sha']];
        }
        return array_diff_key($posters, $refused);
    }

    public static function viewportHeight($device, $exact = false)
    {
        $document = self::document(true, $exact);
        $key = ($device === 'mobile' ? 'mobile' : 'desktop') . '_vh';
        $height = isset($document['meta'][$key]) && is_numeric($document['meta'][$key]) ? (float) $document['meta'][$key] : 0;
        return is_finite($height) && $height >= 200 && $height <= 20000 ? $height : 0;
    }

    private static function atfComplete($document, $device, $leg)
    {
        if (!self::atfCompleteLazyOn()) {
            return false;
        }
        return self::atfCompleteStamped($document, $device, $leg);
    }

    private static function atfCompleteTrusted($document, $device, $leg)
    {
        return is_array($leg) && !empty($leg['measured'])
            && self::serviceAtLeast($document, self::ATF_COMPLETE_SELF_LIFT_SVC)
            && self::atfCompleteStamped($document, $device, $leg);
    }

    private static function atfCompleteStamped($document, $device, $leg)
    {
        if (is_array($leg) && ((array_key_exists('measured', $leg) && empty($leg['measured']))
            || (array_key_exists('lcp_read', $leg) && $leg['lcp_read'] === false))) {
            return false;
        }
        $stamps = [];
        if (is_array($leg) && array_key_exists('atf_complete', $leg)) {
            $stamps[] = $leg['atf_complete'];
        }
        if (isset($document['atf_complete']) && is_array($document['atf_complete']) && array_key_exists($device, $document['atf_complete'])) {
            $stamps[] = $document['atf_complete'][$device];
        }
        if ($stamps === []) {
            return false;
        }
        foreach ($stamps as $stamp) {
            if ($stamp !== true) {
                return false;
            }
        }
        return true;
    }

    public static function completeDevices($document)
    {
        $devices = [];
        if (!is_array($document) || !self::atfCompleteLazyOn()) {
            return $devices;
        }
        foreach (['mobile', 'desktop'] as $device) {
            $leg = (isset($document['leg_status'][$device]) && is_array($document['leg_status'][$device])) ? $document['leg_status'][$device] : null;
            if (self::atfComplete($document, $device, $leg)) {
                $devices[] = $device;
            }
        }
        return $devices;
    }

    private static function serviceAtLeast($document, $minimum)
    {
        if (!is_array($document) || !isset($document['svc']) || !is_string($document['svc'])
            || !preg_match('/^\d+\.\d+\.\d+$/', $document['svc'])) {
            return false;
        }
        return version_compare($document['svc'], (string) $minimum, '>=');
    }

    private static function cutCouldHideAnImage($row)
    {
        if (!is_array($row) || !isset($row['dropped']) || !is_numeric($row['dropped'])) {
            return 0;
        }
        $dropped = max(0, (int) $row['dropped']);
        foreach (['by_max_n', 'no_url', 'by_min_w'] as $part) {
            if (!isset($row[$part]) || !is_numeric($row[$part]) || (int) $row[$part] < 0) {
                return $dropped;
            }
        }
        if ((int) $row['by_max_n'] + (int) $row['no_url'] + (int) $row['by_min_w'] !== $dropped
            || (isset($row['min_w']) && is_numeric($row['min_w']) && (int) $row['min_w'] > 64)) {
            return $dropped;
        }
        return (int) $row['by_max_n'] + (int) $row['no_url'];
    }

    public static function lcpKind($device)
    {
        if (!is_array(self::document(true))) {
            return 'none';
        }
        $element = self::lcpElement($device, true);
        return (isset($element['type']) && $element['type'] === 'img' && !empty($element['stem']) && is_string($element['stem'])) ? 'img' : 'other';
    }

    public static function planOn($device = null)
    {
        if ($device === null) {
            return function_exists('wpc_policy_cohort') && wpc_policy_cohort('plan_obey') === 1 && class_exists('wps_ic_plan_rules');
        }
        return function_exists('wpc_policy_cohort_for_device') && wpc_policy_cohort_for_device('plan_obey', $device) === 1 && class_exists('wps_ic_plan_rules');
    }

    const PLAN_RULES = ['keep_early', 'after_lcp', 'on_interaction', 'lazy', 'drop_preload', 'reorder', 'css_defer', 'css_inline', 'own_host', 'hero_phone', 'img_after_lcp', 'video_after_lcp', 'font_after_lcp', 'img_swap', 'icon_subset'];
    const PLAN_RULE_LIMIT = 16;

    public static function planRulesSeen()
    {
        if (!self::planOn()) { return false; }
        if (self::planV2()) { return wps_ic_plan_envelope::read()['st'] !== 'absent'; }
        foreach (['mobile', 'desktop'] as $device) {
            $verbs = self::plan($device);
            foreach (array_merge(['preload', 'priority'], self::PLAN_RULES) as $verb) {
                if ($verbs[$verb]['seen'] && $verbs[$verb]['why'] !== 'killed') { return true; }
            }
        }
        return false;
    }

    public static function planReportsOn()
    {
        if (!function_exists('wpc_policy_cohort')) { return false; }
        foreach (['plan_obey', 'preload_directive_only', 'preload_lcp_only'] as $cohort) {
            if (wpc_policy_cohort($cohort) === 1) { return true; }
        }
        return false;
    }

    public static function planPreloadOwns($device, $combined = false)
    {
        if (!self::planOn()) { return false; }
        foreach ($combined ? ['mobile', 'desktop'] : [$device] as $name) {
            if (self::plan($name)['preload']['state'] !== 'absent') { return true; }
        }
        return false;
    }

    public static function planV2()
    {
        if (!self::planOn() || !class_exists('wps_ic_plan_envelope')) { return false; }
        self::document(true);
        return wps_ic_plan_envelope::carried();
    }

    public static function plan($device)
    {
        $absent = ['state' => 'absent', 'seen' => 0, 'why' => '', 'value' => null];
        $empty = array_fill_keys(array_merge(['preload', 'priority'], self::PLAN_RULES), $absent);
        if (!self::planOn()) { return $empty; }
        if (self::$planEnvelope === null) {
            self::document(true);
            $raw = self::$planRaw;
            $why = '';
            $state = 'absent';
            $v2 = class_exists('wps_ic_plan_envelope') && wps_ic_plan_envelope::carried();
            if ($v2) {
                $read = wps_ic_plan_envelope::read();
                $raw = $read['plan'];
                $state = $read['st'] === 'ok' && !wps_ic_plan_envelope::combined() ? 'obj' : 'absent';
                $why = $read['st'] !== 'ok' ? $read['st'] : ($state === 'absent' ? 'device_scope' : '');
                self::$planGen = $state === 'obj' ? $read['gen'] : '';
            } elseif (self::$planBytes > 16384) {
                $state = 'invalid';
                $why = 'too_large';
            } elseif (is_object($raw) && ($raw->v ?? null) === 1) {
                $key = function_exists('wpc_crit_push_url_key') ? wpc_crit_push_url_key() : '';
                list($state, $why) = self::planV1State($raw, self::file(true), $key);
                self::$planGen = $state === 'obj' ? $raw->gen : '';
            } elseif ($raw !== null) {
                $why = 'version';
            }
            self::$planState = $v2 ? $read['st'] : ($state === 'obj' ? 'ok' : $state);
            if ($state === 'obj' && function_exists('wpc_plan_kill_note_page')) {
                wpc_plan_kill_note_page(basename(dirname(self::file(true))));
            }
            self::$planEnvelope = [];
            foreach (['mobile' => 'm', 'desktop' => 'd'] as $name => $short) {
                $verbs = $empty;
                $leg = is_object($raw) && property_exists($raw, $short) ? $raw->$short : null;
                if ($leg === []) { $leg = (object) []; }
                foreach (array_keys($empty) as $verb) {
                    if ($v2 && in_array($verb, self::PLAN_RULES, true)) { continue; }
                    $seen = is_object($leg) && property_exists($leg, $verb);
                    if ($state !== 'obj') {
                        $verbs[$verb] = ['state' => $state, 'seen' => $seen ? 1 : 0, 'why' => $why, 'value' => null];
                    } elseif (is_object($raw) && property_exists($raw, $short) && !is_object($leg)) {
                        $verbs[$verb] = ['state' => 'invalid', 'seen' => in_array($verb, self::PLAN_RULES, true) ? 0 : 1, 'why' => 'invalid', 'value' => null];
                    } elseif ($seen) {
                        $verbs[$verb] = self::planVerb($verb, $leg->$verb);
                        if ($verbs[$verb]['state'] === 'null' && isset($leg->why) && is_string($leg->why)
                            && preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $leg->why)) { $verbs[$verb]['plan_why'] = $leg->why; }
                    }
                    if ($v2 && in_array($verb, wps_ic_plan_envelope::ROUTED, true) && !in_array($verb, wps_ic_plan_envelope::verbs(), true)) {
                        $verbs[$verb] = ['state' => 'absent', 'seen' => $seen ? 1 : 0, 'why' => 'not_enabled', 'value' => null];
                    }
                    if (function_exists('wpc_plan_killed') && wpc_plan_killed($verb)) {
                        if ($verb === 'own_host' && $verbs[$verb]['state'] === 'obj') { $verbs[$verb]['why'] = 'killed'; }
                        else { $verbs[$verb] = ['state' => 'absent', 'seen' => $seen ? 1 : 0, 'why' => 'killed', 'value' => null]; }
                    }
                    if ($v2 && $state === 'absent' && $seen && in_array($verb, wps_ic_plan_envelope::ROUTED, true) && $read['st'] === 'ok'
                        && !(function_exists('wpc_plan_killed') && wpc_plan_killed($verb)) && wps_ic_plan_envelope::routedSame($verb)) {
                        $verbs[$verb] = self::planVerb($verb, $leg->$verb);
                    }
                    if ($verb === 'preload') {
                        $verbs[$verb]['directive'] = $verbs[$verb]['state'] === 'absent' || !$seen ? 'absent' : self::preloadDirectiveShape($leg->$verb);
                    }
                }
                if (is_object($leg) && !$v2) {
                    foreach (get_object_vars($leg) as $verb => $unused) {
                        if ($verb === 'why' || isset($verbs[$verb])) { continue; }
                        if (strlen($verb) <= 48 && preg_match('/^[a-z][a-z0-9_]*$/D', $verb)) {
                            $verbs[$verb] = ['state' => 'reserved', 'seen' => 1, 'why' => 'reserved', 'value' => null];
                        } else {
                            $index = 0;
                            do { $reservedName = 'reserved_' . $index++; } while (property_exists($leg, $reservedName) || isset($verbs[$reservedName]));
                            $verbs[$reservedName] = ['state' => 'reserved', 'seen' => 1, 'why' => 'reserved', 'value' => null];
                        }
                    }
                }
                self::$planEnvelope[$name] = $verbs;
            }
        }
        return self::$planEnvelope[$device === 'mobile' ? 'mobile' : 'desktop'];
    }

    private static function planV1State($raw, $file, $key)
    {
        $landed = function_exists('wpc_crit_cur_uuid') ? wpc_crit_cur_uuid(dirname($file), true) : '';
        if ($file === '' || $key === '' || basename(dirname($file)) !== $key || !is_string($raw->gen ?? null)
            || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD', $raw->gen)
            || $landed === '' || $raw->gen !== $landed) {
            return ['gen_mismatch', 'gen_mismatch'];
        }
        $ttl = isset($raw->ttl_days) && is_int($raw->ttl_days) && $raw->ttl_days >= 1 && $raw->ttl_days <= 30 ? $raw->ttl_days : 30;
        $modified = @filemtime($file);
        return $modified === false || time() - (int) $modified > $ttl * 86400 ? ['expired', 'expired'] : ['obj', ''];
    }

    private static function planBytes($raw)
    {
        $compact = json_encode($raw, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        return is_string($compact) ? strlen($compact) : PHP_INT_MAX;
    }

    private static function planPageUrl($key, $dir)
    {
        $url = trim((string) @file_get_contents($dir . 'url.txt'));
        if ($url === '' && class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'getUrlFromKey')) {
            $url = (string) wps_ic_url_key::getUrlFromKey($key, null, true, false);
        }
        if ($url === '' && function_exists('wpc_home_page_url') && class_exists('wps_ic_url_key') && method_exists('wps_ic_url_key', 'keyFor')) {
            $home = (string) wpc_home_page_url();
            if ($home !== '' && ltrim((string) (new wps_ic_url_key())->keyFor($home), '/') === $key) { $url = $home; }
        }
        return $url;
    }

    public static function ownHostPlanAt($key)
    {
        if (!is_string($key) || !preg_match('/^[a-z0-9_%\-]+$/D', $key) || !function_exists('wpc_crit_dir')) { return []; }
        $dir = wpc_crit_dir($key);
        if ($dir === '') { return []; }
        $file = $dir . 'lcp.json';
        clearstatcache(true, $file);
        $raw = (string) @file_get_contents($file);
        $document = json_decode($raw);
        if (!is_object($document) || property_exists($document, 'plan_raw') || !is_object($document->plan ?? null)
            || ($document->plan->v ?? null) !== 1 || self::planBytes($document->plan) > 16384) { return []; }
        $plan = $document->plan;
        if (self::planV1State($plan, $file, $key)[0] !== 'obj') { return []; }
        if (isset($document->page->url_key) && is_string($document->page->url_key) && trim($document->page->url_key) !== '') {
            $pageUrl = self::planPageUrl($key, $dir);
            if ($pageUrl === '' || self::foreignBody(json_decode($raw, true), $pageUrl, $key)) { return []; }
        }
        $rules = [];
        foreach (['m' => 'mobile', 'd' => 'desktop'] as $leg => $device) {
            if (self::planOn($device) && isset($plan->$leg->own_host)) {
                $rules[] = self::planVerb('own_host', $plan->$leg->own_host);
            }
        }
        return $rules;
    }

    private static function preloadDirectiveShape($value)
    {
        if ($value === null) { return 'null'; }
        if (!is_array($value)) { return 'absent'; }
        foreach ($value as $entry) { if (is_object($entry) && isset($entry->as) && $entry->as === 'image') { return 'obj'; } }
        return 'null';
    }

    private static function planVerb($verb, $value)
    {
        $out = ['state' => 'invalid', 'seen' => 1, 'why' => 'invalid', 'value' => null];
        if ($value === null) { $out['state'] = 'null'; $out['why'] = ''; return $out; }
        if (in_array($verb, self::PLAN_RULES, true)) {
            $rules = self::planRuleList($verb, $value);
            return $rules === null ? $out : ['state' => 'obj', 'seen' => 1, 'why' => '', 'value' => $rules];
        }
        if ($verb === 'preload') {
            if (!is_array($value)) { return $out; }
            $entry = null;
            foreach ($value as $item) {
                if (is_object($item) && isset($item->as) && $item->as === 'image') { $entry = $item; break; }
            }
            if ($entry === null) { $out['state'] = 'null'; $out['why'] = ''; return $out; }
            $value = $entry;
            if (!isset($value->kind) || !in_array($value->kind, ['img', 'bg'], true)) { return $out; }
        }
        if (!is_object($value) || !isset($value->url)) { return $out; }
        $urlWhy = '';
        if (!self::planUrl($value->url, $urlWhy)) { $out['why'] = $urlWhy; return $out; }
        $clean = ['url' => $value->url];
        if ($verb === 'preload') { $clean['kind'] = $value->kind; }
        foreach (['imagesrcset' => 4096, 'imagesizes' => 1024, 'media' => 512, 'sha' => 128, 'sel' => 512] as $field => $limit) {
            if (!property_exists($value, $field)) { continue; }
            $text = $value->$field;
            if (!is_string($text) || strlen($text) > $limit) { return $out; }
            if (preg_match($field === 'sel' ? '/[\x00-\x1f\x7f<"\'\\\\]/' : '/[\x00-\x1f\x7f<>"\'\\\\]/', $text)) { return $out; }
            if ($field === 'sel') {
                if ($text !== '' && !preg_match('/^(?:[a-z][a-z0-9-]*)?(?:#[a-zA-Z_][\w-]*|(?:\.[a-zA-Z_][\w-]*)+)$/D', $text)) { $out['why'] = 'selector'; return $out; }
                $clean['sel'] = $text;
            } elseif ($verb === 'preload' && $field === 'imagesrcset') {
                if ($text !== '') {
                    foreach (explode(',', $text) as $part) {
                        if (!preg_match('/^\s*(\S+)(?:\s+(?:[1-9][0-9]{0,4}w|(?:[0-9]+\.)?[0-9]+x))?\s*$/D', $part, $entry)) { return $out; }
                        if (!self::planUrl($entry[1], $urlWhy)) { $out['why'] = $urlWhy; return $out; }
                    }
                }
                $clean[$field] = $text;
            } elseif ($verb === 'preload' && in_array($field, ['imagesizes', 'media'], true)) {
                if (!preg_match('/^[a-zA-Z0-9\s(),.:\/\-+%]*$/D', $text)) { return $out; }
                $clean[$field] = $text;
            } elseif ($field === 'sha') {
                if (!preg_match('/^[a-f0-9]{32,128}$/iD', $text)) { return $out; }
                $clean['sha'] = $text;
            }
        }
        $out['state'] = 'obj'; $out['why'] = ''; $out['value'] = $clean;
        return $out;
    }

    public static function planHeroPhone(array $document)
    {
        $plan = $document['plan'] ?? null;
        if (!self::planOn() || !is_array($plan) || ($plan['v'] ?? null) !== 1 || !is_array($plan['m']['hero_phone'] ?? null)
            || (function_exists('wpc_plan_killed') && wpc_plan_killed('hero_phone'))) { return []; }
        $list = self::planRuleList('hero_phone', json_decode((string) json_encode($plan['m']['hero_phone'])));
        return $list === null ? [] : $list;
    }

    public static function planImgSwap(array $document, $device)
    {
        $plan = $document['plan'] ?? null;
        $leg = $device === 'mobile' ? 'm' : 'd';
        if (!self::planOn() || !is_array($plan) || ($plan['v'] ?? null) !== 1 || !is_array($plan[$leg]['img_swap'] ?? null)
            || (function_exists('wpc_plan_killed') && wpc_plan_killed('img_swap'))) { return []; }
        $list = self::planRuleList('img_swap', json_decode((string) json_encode($plan[$leg]['img_swap'])));
        return $list === null ? [] : $list;
    }

    private static function planRuleList($verb, $value)
    {
        if (!is_array($value) || count($value) > (in_array($verb, ['after_lcp', 'on_interaction', 'img_after_lcp', 'video_after_lcp'], true) ? 2 * self::PLAN_RULE_LIMIT : self::PLAN_RULE_LIMIT)) { return null; }
        $rules = [];
        foreach ($value as $entry) {
            if (!is_object($entry)) { return null; }
            if ($verb === 'reorder') {
                if (count(get_object_vars($entry)) !== 1 || !isset($entry->order) || !is_array($entry->order)
                    || $entry->order === [] || count($entry->order) > self::PLAN_RULE_LIMIT) { return null; }
                foreach ($entry->order as $url) {
                    if (!wps_ic_plan_rules::address($url)) { return null; }
                }
                $rules[] = ['order' => $entry->order];
                continue;
            }
            if ($verb === 'font_after_lcp') {
                $named = get_object_vars($entry);
                if (count($named) !== 1) { return null; }
                if (isset($entry->family)) {
                    if (!is_string($entry->family) || trim($entry->family) === '' || strlen($entry->family) > 100 || preg_match('/[\x00-\x1f\x7f"\'<>\\\\{};]/', $entry->family)) { return null; }
                    $rules[] = ['family' => trim($entry->family)];
                } elseif (isset($entry->url) && is_string($entry->url) && wps_ic_plan_rules::address($entry->url)) {
                    $rules[] = ['url' => $entry->url];
                } else {
                    return null;
                }
                continue;
            }
            if ($verb === 'icon_subset') {
                $keys = array_keys(get_object_vars($entry));
                if (array_diff($keys, ['family', 'url', 'weight', 'style', 'id']) || (!isset($entry->family) && !isset($entry->url))) { return null; }
                $row = [];
                if (isset($entry->family)) {
                    if (!is_string($entry->family) || trim($entry->family) === '' || strlen($entry->family) > 100 || preg_match('/[\x00-\x1f\x7f"\'<>\\\\{};]/', $entry->family)) { return null; }
                    $row['family'] = trim($entry->family);
                }
                if (isset($entry->url)) {
                    if (!is_string($entry->url) || !wps_ic_plan_rules::address($entry->url)) { return null; }
                    $row['url'] = $entry->url;
                }
                if (property_exists($entry, 'weight')) {
                    if (is_int($entry->weight)) {
                        if ($entry->weight < 1 || $entry->weight > 1000) { return null; }
                        $row['weight'] = $entry->weight;
                    } elseif (is_string($entry->weight) && preg_match('/^(?:normal|bold|[1-9][0-9]{0,2}|1000)$/iD', trim($entry->weight))) {
                        $w = strtolower(trim($entry->weight));
                        $row['weight'] = $w === 'normal' ? 400 : ($w === 'bold' ? 700 : (int) $w);
                    } else {
                        return null;
                    }
                }
                if (property_exists($entry, 'style')) {
                    if (!is_string($entry->style) || !preg_match('/^(?:normal|italic|oblique)$/iD', trim($entry->style))) { return null; }
                    $row['style'] = strtolower(trim($entry->style)) === 'normal' ? 'normal' : 'italic';
                }
                if (property_exists($entry, 'id')) {
                    if (!is_string($entry->id) || !preg_match('/^[a-z0-9]{10}$/D', $entry->id)) { return null; }
                    $row['id'] = $entry->id;
                }
                $rules[] = $row;
                continue;
            }
            if ($verb === 'after_lcp' && property_exists($entry, 'inline')) {
                if (array_diff(array_keys(get_object_vars($entry)), ['inline', 'stub'])
                    || !is_string($entry->inline) || !preg_match('/^[a-f0-9]{16}$/D', $entry->inline)) { return null; }
                $invalid = property_exists($entry, 'stub') && (!is_array($entry->stub) || count($entry->stub) > 4);
                foreach (is_array($entry->stub ?? null) ? $entry->stub : [] as $stub) {
                    if (!wps_ic_plan_rules::stubName($stub)) { $invalid = true; }
                }
                $rules[] = ['inline' => $entry->inline, 'stub' => $invalid ? [] : ($entry->stub ?? []), 'invalid' => $invalid];
                continue;
            }
            $named = in_array($verb, ['img_after_lcp', 'video_after_lcp'], true);
            $swap = in_array($verb, ['hero_phone', 'img_swap'], true);
            $keys = $swap ? ($verb === 'img_swap' ? ['url', 'sel', 'match', 'to', 'src', 'served'] : ['url', 'sel', 'match', 'to', 'served'])
                : ($verb === 'own_host' ? ['url', 'sel', 'match', 'id'] : ['url', 'sel', 'match']);
            if ($verb === 'own_host' && ($entry->via ?? null) === 'style' && wpc_policy_cohort('plan_kit_store') === 1) { $keys[] = 'via'; }
            if (array_diff(array_keys(get_object_vars($entry)), $keys)
                || (!isset($entry->url) && !($named && isset($entry->sel) && $entry->sel !== ''))
                || (isset($entry->url) && !wps_ic_plan_rules::address($entry->url, $swap || in_array($verb, ['lazy', 'img_after_lcp'], true)))) { return null; }
            if ($swap && (!isset($entry->to) || !is_string($entry->to) || !self::planUrl($entry->to, $toWhy, false)
                || !wps_ic_plan_rules::address($entry->to, true))) { return null; }
            if ($swap && property_exists($entry, 'served') && (!is_string($entry->served) || $entry->served === '' || strlen($entry->served) > 2048 || preg_match('/[\x00-\x20\x7f"\'<>\\\\]/', $entry->served))) { return null; }
            if ($verb === 'img_swap' && (!preg_match('/\.(?:jpe?g|png|webp|avif)$/i', (string) parse_url($entry->to, PHP_URL_PATH)))) { return null; }
            if (property_exists($entry, 'sel') && (!is_string($entry->sel) || strlen($entry->sel) > 512
                || !preg_match('/^(?:[a-z][a-z0-9-]*)?(?:#[a-zA-Z_][\w-]*|(?:\.[a-zA-Z_][\w-]*)+)$/D', $entry->sel))) { return null; }
            if (property_exists($entry, 'match') && $entry->match !== 'path' && ($entry->match !== 'prefix' || !in_array($verb, ['after_lcp', 'on_interaction', 'img_after_lcp', 'video_after_lcp'], true))) { return null; }
            if ($verb === 'own_host' && property_exists($entry, 'id') && (!is_string($entry->id) || !preg_match('/^[a-z0-9]{10}$/D', $entry->id))) { return null; }
            $rules[] = ['url' => $entry->url ?? '', 'sel' => $entry->sel ?? '', 'match' => $entry->match ?? 'exact'] + ($swap ? ['to' => $entry->to] : [])
                + ($swap && isset($entry->served) ? ['served' => $entry->served] : [])
                + ($verb === 'own_host' && isset($entry->id) ? ['id' => $entry->id] : [])
                + ($verb === 'own_host' && isset($entry->via) ? ['via' => $entry->via] : [])
                + ($verb === 'img_swap' && isset($entry->src) ? ['src' => is_string($entry->src) && strlen($entry->src) <= 2048 ? $entry->src : false] : []);
        }
        return $rules;
    }

    public static function planUrl($url, &$why = null, $ownHost = true)
    {
        $why = 'invalid';
        if (!is_string($url) || strlen($url) > 2048 || !preg_match('#^https?://[^/?\#\s"\'<>\\\\]+/[^\#\s"\'<>\\\\]*$#iD', $url)) { return false; }
        foreach (['/u:http', '/a:http'] as $wrapper) {
            $inner = strrpos($url, $wrapper);
            if ($inner !== false && !self::planUrl(substr($url, $inner + 3), $innerWhy, $ownHost)) { $why = $innerWhy; return false; }
        }
        $parts = parse_url($url);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) { return false; }
        if (!preg_match('/\.(?:jpe?g|png|webp|avif|gif|svg|svgz|ico|bmp|tiff?|heic|heif|jxl|apng)$/iD', $parts['path'] ?? '')) { $why = 'map_failed'; return false; }
        $decoded = rawurldecode($url);
        if (preg_match('/[\x00-\x20\x7f<>"\'\\\\]/', $decoded) || preg_match('#(?:^|/)\.\.(?:/|$)#', (string) parse_url($decoded, PHP_URL_PATH))) { return false; }
        if (!$ownHost) { $why = ''; return true; }
        $hosts = [home_url(), site_url(), function_exists('wp_upload_dir') ? (wp_upload_dir()['baseurl'] ?? '') : ''];
        if (class_exists('wps_rewriteLogic')) { $hosts = array_merge($hosts, wps_rewriteLogic::plain_image_hosts(), [wps_rewriteLogic::$zoneName]); }
        if (function_exists('get_option')) { $hosts[] = get_option('ic_cdn_zone_name', ''); }
        foreach ($hosts as $host) {
            if (!is_string($host) || $host === '') { continue; }
            $own = parse_url(strpos($host, '://') === false ? 'https://' . $host : $host);
            if (is_array($own) && strcasecmp($parts['host'], $own['host'] ?? '') === 0 && ($parts['port'] ?? null) === ($own['port'] ?? null)) { $why = ''; return true; }
        }
        return false;
    }

    public static function planFileExists($url, &$file = null)
    {
        $file = '';
        $url = self::heroInner($url);
        if (preg_match('#^https?://[^/]+/m:0/a:(https?://.+)$#i', $url, $wrapped)) { $url = $wrapped[1]; }
        $parts = parse_url($url);
        $zones = class_exists('wps_rewriteLogic') ? array_merge(wps_rewriteLogic::plain_image_hosts(), [strtolower((string) wps_rewriteLogic::$zoneName), strtolower((string) get_option('ic_cdn_zone_name'))]) : [];
        if (is_array($parts) && !empty($parts['host']) && in_array(strtolower($parts['host']), $zones, true)) {
            return !wps_rewriteLogic::wpc_image_preload_missing($url);
        }
        $path = self::installFile($url);
        if ($path === '' || !@is_file($path)) { return false; }
        $file = $path;
        return true;
    }

    public static function planReceipt(array $verb, $applied = 0, $skipped = 0, $why = null)
    {
        $reason = $why === null ? ($verb['why'] ?? '') : $why;
        $allowed = ['', 'invalid', 'expired', 'gen_mismatch', 'too_large', 'reserved', 'killed', 'version', 'absent_derive', 'absent_none', 'map_failed', 'missing_file', 'no_element', 'follow_preload', 'device_scope', 'setting_off', 'js_owned', 'page_owns', 'ambiguous_source', 'stale_30d', 'stale_7d_bg', 'not_in_page',
            'ambiguous', 'consent', 'kept', 'render_critical', 'first_screen', 'no_measure', 'lcp', 'jquery_order', 'dependency', 'conflict', 'unsupported', 'not_enabled', 'no_loader', 'forced_delay', 'ads', 'excluded', 'author_loading', 'author_priority', 'leading_count', 'selector', 'user_preload',
            'unreported', 'not_local', 'size', 'pending', 'no_copy', 'not_stylesheet', 'not_font', 'head_order', 'text_lcp', 'owner_off', 'landing_failed', 'not_mobile', 'not_owned', 'not_on_page', 'user_exclude', 'css_background', 'not_landed', 'bad_format', 'bad_src', 'sri', 'csp'];
        return ['seen' => empty($verb['seen']) ? 0 : 1, 'applied' => min(4096, max(0, (int) $applied)), 'skipped' => min(4096, max(0, (int) $skipped)),
            'why' => in_array($reason, $allowed, true) ? $reason : 'invalid']
            + (isset($verb['plan_why']) && is_string($verb['plan_why']) && preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $verb['plan_why']) ? ['plan_why' => $verb['plan_why']] : []);
    }

    public static function planRumReceipt(array $devices)
    {
        $out = [];
        foreach (['mobile', 'desktop'] as $device) {
            foreach (array_merge(['preload', 'priority'], self::PLAN_RULES) as $verb) {
                $row = $devices[$device][$verb] ?? null;
                if (is_array($row) && isset($row['seen'], $row['applied'], $row['skipped'], $row['why'])
                    && is_int($row['seen']) && is_int($row['applied']) && is_int($row['skipped']) && is_string($row['why'])) {
                    $out[$device][$verb] = self::planReceipt($row, $row['applied'], $row['skipped'], $row['why']);
                }
            }
        }
        return $out;
    }

    public static function planDir()
    {
        $file = self::file(true);
        return $file === '' ? '' : dirname($file);
    }

    public static function planProof()
    {
        if (!self::planOn()) { return null; }
        if (self::$planProof === null) {
            self::plan('mobile');
            $read = class_exists('wps_ic_plan_envelope') && wps_ic_plan_envelope::carried() ? wps_ic_plan_envelope::read() : null;
            $kill = function_exists('wpc_plan_kill_effective') ? wpc_plan_kill_effective() : ['rev' => 0, 'entries' => []];
            $st = in_array('*', (array) $kill['entries'], true) ? 'killed' : self::$planState;
            $gen = preg_match('/^[0-9a-f-]{0,64}$/D', (string) self::$planGen) === 1 ? (string) self::$planGen : '';
            $pv = $read !== null ? max(0, (int) $read['pv']) : 0;
            $kr = max(0, (int) $kill['rev']);
            $rt = (int) floor(microtime(true) * 1000);
            self::$planProof = ['st' => $st, 'gen' => $gen, 'pv' => $pv, 'kr' => $kr, 'rt' => $rt, 'line' => sprintf('st=%s; gen=%s; pv=%s; kr=%s; rt=%s', $st, $gen, $pv, $kr, $rt)];
            if (function_exists('wpc_plan_obey_sync')) { wpc_plan_obey_sync(true); }
        }
        return self::$planProof;
    }

    public static function planHeaderSend($body = null)
    {
        $proof = self::planProof();
        if ($proof === null || headers_sent() || (function_exists('wpc_plan_header_applies') && !wpc_plan_header_applies($body))) {
            return;
        }
        if (function_exists('wpc_send_header')) {
            wpc_send_header('X-WPC-Plan: ' . $proof['line']);
            return;
        }
        header('X-WPC-Plan: ' . $proof['line'], true);
    }

    public static function kitReserve($leg)
    {
        $out = ['gen' => '', 'h' => ''];
        $document = self::document(true);
        $file = self::file(true);
        if (!is_array($document) || $file === '' || !function_exists('wpc_crit_cur_uuid') || ($leg !== 'm' && $leg !== 'd')) { return $out; }
        $landed = (string) wpc_crit_cur_uuid(dirname($file), true);
        $row = isset($document['kit_reserve']) && is_array($document['kit_reserve']) ? $document['kit_reserve'] : [];
        $h = isset($row[$leg]) && is_string($row[$leg]) ? $row[$leg] : '';
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $landed) && preg_match('/^[a-f0-9]{64}$/D', $h)) {
            $out = ['gen' => $landed, 'h' => $h];
        }
        return $out;
    }

    public static function planGen()
    {
        if (self::$planEnvelope === null) { self::plan('mobile'); }
        return self::$planGen;
    }

    public static function preloadLcp($device, $html = '')
    {
        $document = self::document(true);
        $file = self::file(true);
        $key = function_exists('wpc_crit_push_url_key') ? wpc_crit_push_url_key() : '';
        $leg = isset($document['leg_status'][$device]) && is_array($document['leg_status'][$device]) ? $document['leg_status'][$device] : [];
        $modified = $file !== '' ? @filemtime($file) : false;
        $age = $modified === false ? PHP_INT_MAX : max(0, time() - (int) $modified);
        $stamp = isset($document['page']['url_key']) && is_string($document['page']['url_key']) ? $document['page']['url_key'] : '';
        $pageUrl = class_exists('wps_ic_url_key') ? (string) wps_ic_url_key::requestUrl() : '';
        $pageAgrees = $stamp === '' || (function_exists('wpc_crit_latest_key_verdict')
            && wpc_crit_latest_key_verdict(['url_key' => $stamp], $pageUrl) === true);
        if (!is_array($document) || $key === '' || basename(dirname($file)) !== $key
            || !$pageAgrees
            || empty($leg['measured']) || (isset($leg['lcp_read']) && !$leg['lcp_read'])
            || (!empty($document['census_source']) && in_array($document['census_source'], ['hermetic_fallback', 'hermetic_retry'], true) && empty($document['lcp_read_live']))
            || !empty($document['atf_cut'][$device]['dropped']) || self::documentHolds($document, $device)) {
            return null;
        }
        foreach (['lcp', 'lcp_element'] as $field) {
            if (isset($document['carried_from'][$device][$field])) {
                $carried = $document['carried_from'][$device][$field];
                if (!is_array($carried) || !isset($carried['age_s']) || !is_numeric($carried['age_s'])) {
                    return null;
                }
                $age = max($age, max(0, (int) $carried['age_s']) + max(0, time() - (int) $modified));
            }
        }
        $element = self::lcpElement($device, true);
        foreach ([$leg, $element] as $row) {
            if ((isset($row['lcp_confidence']) && $row['lcp_confidence'] !== 'measured')
                || (array_key_exists('confirmed', $row) && !$row['confirmed']) || !empty($row['cut'])) {
                return null;
            }
        }
        $type = isset($element['type']) && is_string($element['type']) ? strtolower(trim($element['type'])) : '';
        if ($age > 30 * 86400) { return ['for' => 'other', 'key' => '', 'why' => 'stale_30d']; }
        if (in_array($type, ['text', 'video', 'none'], true)) {
            return ['for' => 'other', 'key' => ''];
        }
        if (!in_array($type, ['img', 'bg', 'bg-img', 'background'], true) || !class_exists('wps_ic_image_preload_set')) {
            return null;
        }
        $fields = [];
        foreach (['painted_url', 'src', 'url', 'net_url', 'entry_url'] as $field) {
            if (!empty($element[$field]) && is_string($element[$field]) && strlen($element[$field]) <= 2048
                && self::planUrl($element[$field], $urlWhy, false)) { $fields[] = $element[$field]; }
        }
        $visible = null;
        $image = null;
        $background = null;
        foreach ($fields as $url) {
            if ($type === 'img') {
                $matchWhy = '';
                $image = class_exists('wps_ic_lazy_verdict') ? wps_ic_lazy_verdict::recordElement($html, ['url' => $url, 'sel' => $element['sel'] ?? ''], $matchWhy) : null;
                if ($image === null && $matchWhy === 'ambiguous_source') { return ['for' => 'other', 'key' => '', 'why' => $matchWhy]; }
                if ($image !== null) { $visible = $url; break; }
            } else {
                $background = wps_ic_image_preload_set::recordBackgroundAddress($html, $url, $matchWhy);
                if ($matchWhy === 'ambiguous_source') { return ['for' => 'other', 'key' => '', 'why' => $matchWhy]; }
                if ($background !== null) { $visible = $url; break; }
            }
        }
        $unseen = false;
        if ($visible === null && $fields !== []) {
            if ($type === 'img' || !wps_ic_image_preload_set::backgroundMayUseSheet($html, $element['sel'] ?? '')) {
                return ['for' => 'other', 'key' => '', 'why' => 'not_in_page'];
            }
            if ($age > 7 * 86400) { return ['for' => 'other', 'key' => '', 'why' => 'stale_7d_bg']; }
            $visible = $fields[0];
            $unseen = true;
        }
        if ($visible !== null) {
            $identity = wps_ic_image_preload_set::imageKey($visible, true, true);
            $formats = [];
            foreach ($fields as $url) {
                if (wps_ic_image_preload_set::imageKey($url, true, true) === $identity) {
                    $formats = array_merge($formats, wps_ic_image_preload_set::imageFormats($url));
                }
            }
            return $identity === '' ? null : ['for' => 'lcp', 'key' => $identity, 'sel' => $element['sel'] ?? '',
                'formats' => array_unique($formats), 'unseen_bg' => $unseen, 'element' => $image, 'url' => $visible, 'background' => $background];
        }
        return null;
    }

    public static function cssBox($stem, array $devices, $file = '')
    {
        $slots = self::widths(self::SCOPE_ALL);
        if ($stem === '' || $devices === []) {
            return null;
        }
        $crit = self::imgBoxes() === null ? null : self::critBox(self::critStem($file !== '' ? $file : $stem), $devices);
        if ($crit !== null) {
            return $crit === false ? null : $crit;
        }
        if (!isset($slots[$stem])) {
            return null;
        }
        $box = null;
        foreach ($devices as $device) {
            $leg = $device === 'mobile' ? 'm' : 'd';
            $width = (int) $slots[$stem][$leg];
            $height = (int) $slots[$stem][$leg . 'h'];
            if ($width <= 0 || $height <= 0 || ($box !== null && abs(($width / $height) / ($box[0] / $box[1]) - 1) > 0.02)) {
                return null;
            }
            $box = $box === null ? [$width, $height] : $box;
        }
        return $box;
    }

    private static function imgBoxes()
    {
        if (self::$imgBoxes !== false) {
            return self::$imgBoxes;
        }
        self::$imgBoxes = null;
        $document = self::document();
        $field = is_array($document) && isset($document['img_boxes']) ? $document['img_boxes'] : null;
        if (!is_array($field) || !isset($field['v']) || $field['v'] !== 1) {
            return null;
        }
        $legs = [];
        foreach (['mobile', 'desktop'] as $device) {
            $list = isset($field[$device]) ? $field[$device] : null;
            if (!is_array($list)) {
                $legs[$device] = null;
                continue;
            }
            $cut = isset($field['truncated']) && is_array($field['truncated']) && isset($field['truncated'][$device]) ? $field['truncated'][$device] : null;
            $rows = [];
            foreach ($list as $row) {
                if (!is_array($row) || empty($row['stem']) || !is_string($row['stem']) || !empty($row['unloaded']) || !empty($row['placeholder'])) {
                    continue;
                }
                $stem = self::critStem($row['stem']);
                if ($stem === '' || !self::wholePositive($row['css_w'] ?? null) || !self::wholePositive($row['css_h'] ?? null)) {
                    continue;
                }
                $box = [(int) $row['css_w'], (int) $row['css_h']];
                $varies = isset($row['css_w_max']) && (!is_numeric($row['css_w_max']) || (float) $row['css_w_max'] !== (float) $box[0]);
                if (array_key_exists($stem, $rows)) {
                    $rows[$stem] = ($rows[$stem] === $box && !$varies) ? $box : false;
                    continue;
                }
                $rows[$stem] = $varies ? false : $box;
            }
            $legs[$device] = ['rows' => $rows, 'truncated' => is_int($cut) && $cut >= 0 ? $cut : 1];
        }
        self::$imgBoxes = $legs;
        return self::$imgBoxes;
    }

    private static function wholePositive($value)
    {
        return (is_int($value) || (is_float($value) && is_finite($value) && $value === floor($value))) && $value > 0;
    }

    private static function critBox($stem, array $devices)
    {
        $legs = self::imgBoxes();
        $found = [];
        foreach ($devices as $device) {
            $leg = $legs[$device === 'mobile' ? 'mobile' : 'desktop'];
            if ($leg === null || (!array_key_exists($stem, $leg['rows']) && $leg['truncated'] > 0)) {
                return null;
            }
            $found[] = $leg['rows'][$stem] ?? false;
        }
        $box = null;
        foreach ($found as $one) {
            if ($one === false || ($box !== null && abs(($one[0] / $one[1]) / ($box[0] / $box[1]) - 1) > 0.02)) {
                return false;
            }
            $box = $box === null ? $one : $box;
        }
        return $box === null ? false : $box;
    }

    public static function lcpImageStem($device)
    {
        if (self::lcpKind($device) !== 'img') {
            return '';
        }
        $element = self::lcpElement($device, true);
        return (string) $element['stem'];
    }

    public static function elementNotImage($element)
    {
        if (!is_array($element) || $element === []) {
            return false;
        }
        $type = (isset($element['type']) && is_string($element['type'])) ? strtolower(trim($element['type'])) : '';
        if ($type !== '') {
            return in_array($type, ['bg', 'bg-img', 'text', 'video'], true);
        }
        return !empty($element['bg']);
    }

    public static function needPx($device, $page = false)
    {
        return self::needPxOf(self::document($page), $device);
    }

    public static function heroNeedPx($device)
    {
        if (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('hero_need_px') !== 1) {
            return 0;
        }
        $document = self::document(true);
        return self::heroRecordWhy($document) === '' ? self::needPxOf($document, $device, true) : 0;
    }

    public static function needPxOf($document, $device, $keyed = false)
    {
        foreach (self::lcpContainers($document, $device) as $container) {
            if (!array_key_exists('need_px', $container)) {
                continue;
            }
            $raw = $container['need_px'];
            $values = is_array($raw) ? $raw : [$raw];
            if ($keyed && is_array($raw) && array_key_exists($device, $raw)) {
                $values = [$raw[$device]];
            }
            $best = 0;
            foreach ($values as $value) {
                if ((is_int($value) || (is_string($value) && ctype_digit($value))) && (int) $value >= 64 && (int) $value <= 4096) {
                    $best = max($best, (int) $value);
                }
            }
            if ($best > 0) {
                return $best;
            }
        }
        return 0;
    }

    public static function cvContainers($device, $exact = false)
    {
        $device = $device === 'mobile' ? 'mobile' : 'desktop';
        $key = $device . ($exact ? '-exact' : '');
        if (isset(self::$cvContainers[$key])) {
            return self::$cvContainers[$key];
        }
        $out = ['state' => 'absent', 'entries' => []];
        self::$cvContainers[$key] = $out;
        $document = self::document(true, $exact);
        if (!is_array($document) || !isset($document[self::CV_CONTAINERS_FIELD])) {
            return $out;
        }
        if (self::census_fallback($document)) {
            $out['state'] = 'unmeasured';
            return self::$cvContainers[$key] = $out;
        }
        $field = $document[self::CV_CONTAINERS_FIELD];
        if (!is_array($field)) {
            $out['state'] = 'unparseable';
            return self::$cvContainers[$key] = $out;
        }
        if (!array_key_exists($device, $field) || $field[$device] === null) {
            $out['state'] = 'unmeasured';
            return self::$cvContainers[$key] = $out;
        }
        $list = $field[$device];
        if (!is_array($list) || $list !== array_values($list)) {
            $out['state'] = 'unparseable';
            return self::$cvContainers[$key] = $out;
        }
        $entries = [];
        $seen = [];
        foreach (array_slice($list, 0, self::CV_CONTAINERS_MAX) as $raw) {
            $entry = self::cv_container_entry($raw);
            if ($entry === null || isset($seen[$entry['sel']])) {
                $out['state'] = 'unparseable';
                return self::$cvContainers[$key] = $out;
            }
            $seen[$entry['sel']] = true;
            $entries[] = $entry;
        }
        return self::$cvContainers[$key] = ['state' => 'measured', 'entries' => $entries];
    }

    private static function cv_container_entry($raw)
    {
        if (!is_array($raw) || !isset($raw['sel'], $raw['top'], $raw['height'], $raw['contain_intrinsic_size'])
            || !is_string($raw['sel']) || strlen($raw['sel']) > self::CV_SELECTOR_MAX || preg_match(self::CV_SELECTOR, $raw['sel']) !== 1
            || !is_int($raw['top']) || $raw['top'] < 0 || !is_int($raw['height']) || $raw['height'] < 0) {
            return null;
        }
        $size = $raw['contain_intrinsic_size'];
        if (!(is_int($size) || is_float($size)) || !is_finite($size) || round($size, 2) <= 0 || round($size, 2) >= 100000) {
            return null;
        }
        return [
            'sel' => preg_replace('/ ?> ?/', ' > ', $raw['sel'], 1),
            'top' => $raw['top'],
            'height' => $raw['height'],
            'size' => rtrim(rtrim(number_format(round($size, 2), 2, '.', ''), '0'), '.'),
        ];
    }

    public static function interactive($device)
    {
        $device = $device === 'mobile' ? 'mobile' : 'desktop';
        if (isset(self::$interactive[$device])) {
            return self::$interactive[$device];
        }
        $out = ['state' => 'absent', 'entries' => [], 'home' => false, 'dropped' => 0];
        self::$interactive[$device] = $out;
        $document = self::document();
        if (!is_array($document) || !isset($document[self::INTERACTIVE_FIELD])) {
            return $out;
        }
        $field = $document[self::INTERACTIVE_FIELD];
        if (!is_array($field)) {
            $out['state'] = 'unparseable';
            return self::$interactive[$device] = $out;
        }
        if (!array_key_exists($device, $field) || $field[$device] === null) {
            $out['state'] = 'unmeasured';
            return self::$interactive[$device] = $out;
        }
        $list = $field[$device];
        if (!is_array($list) || $list !== array_values($list)) {
            $out['state'] = 'unparseable';
            return self::$interactive[$device] = $out;
        }
        $home = !is_array(self::document(true));
        $entries = [];
        $dropped = 0;
        $known = 0;
        foreach (array_slice($list, 0, self::INTERACTIVE_MAX) as $raw) {
            if (!is_array($raw) || !isset($raw['kind']) || !is_string($raw['kind'])) {
                $out['state'] = 'unparseable';
                return self::$interactive[$device] = $out;
            }
            if (!in_array($raw['kind'], self::INTERACTIVE_KINDS, true)) {
                continue;
            }
            $sticky = $raw['kind'] === 'sticky';
            if ($sticky && function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_sticky_early') === 1) {
                continue;
            }
            $entry = self::interactive_entry($raw);
            if ($entry === null) {
                if ($sticky) {
                    continue;
                }
                $out['state'] = 'unparseable';
                return self::$interactive[$device] = $out;
            }
            $known++;
            if ($home && $entry['kind'] === 'slider') {
                $dropped++;
                continue;
            }
            $entries[] = $entry;
        }
        if ($list !== [] && $known === 0) {
            $out['state'] = 'unparseable';
            return self::$interactive[$device] = $out;
        }
        return self::$interactive[$device] = ['state' => 'measured', 'entries' => $entries, 'home' => $home, 'dropped' => $dropped];
    }

    private static function interactive_entry(array $raw)
    {
        if (!isset($raw['sel'], $raw['attrib'], $raw['binders']) || !is_string($raw['sel']) || $raw['sel'] === '' || strlen($raw['sel']) > 240
            || !is_string($raw['attrib']) || !in_array($raw['attrib'], self::INTERACTIVE_ATTRIBS, true)
            || !is_array($raw['binders']) || $raw['binders'] !== array_values($raw['binders'])) {
            return null;
        }
        $sticky = $raw['kind'] === 'sticky';
        if ($sticky && (strlen($raw['sel']) > 200 || !preg_match('/\A\.elementor-element-[\w-]+\z/', $raw['sel'])
            || !isset($raw['top'], $raw['height']) || !is_int($raw['top']) || !is_int($raw['height']) || $raw['height'] <= 0
            || $raw['attrib'] !== 'stack' || $raw['binders'] === [] || count($raw['binders']) > 3)) {
            return null;
        }
        $binders = [];
        $paths = [];
        foreach ($raw['binders'] as $binder) {
            if (!is_array($binder) || !isset($binder['url'], $binder['bytes']) || !is_string($binder['url']) || $binder['url'] === '' || strlen($binder['url']) > 2048
                || !(is_int($binder['bytes']) || is_float($binder['bytes'])) || $binder['bytes'] < 0
                || (isset($binder['id']) && !is_string($binder['id']))) {
                return null;
            }
            $row = ['url' => $binder['url'], 'id' => isset($binder['id']) ? $binder['id'] : '', 'bytes' => (int) min(round($binder['bytes']), 2147483647)];
            if ($sticky) {
                $url = parse_url($binder['url']);
                $path = $url['path'] ?? '';
                if (empty($url['host']) || !in_array(strtolower($url['scheme'] ?? ''), ['http', 'https'], true)
                    || strpbrk($binder['url'], '?#') !== false || preg_match('/[\x00-\x20\x7f<>"\\\\]/', $binder['url'])
                    || !preg_match('~/(?:elementor(?:-pro)?/assets/js/frontend|elementor-pro/assets/lib/sticky/jquery\.sticky)(?:\.min)?\.js\z~', $path)
                    || isset($paths[$path]) || !is_int($binder['bytes']) || $binder['bytes'] <= 0) {
                    return null;
                }
                $paths[$path] = true;
                $row['id'] = '';
            } elseif (isset($binder['hash']) && is_string($binder['hash']) && preg_match('/^(?:[0-9a-f]{32}|[0-9a-f]{40}|[0-9a-f]{64})$/i', $binder['hash'])) {
                $row['hash'] = strtolower($binder['hash']);
            }
            $binders[] = $row;
        }
        $entry = ['kind' => $raw['kind'], 'sel' => $raw['sel'], 'attrib' => $raw['attrib'], 'binders' => $binders];
        foreach (['top', 'height'] as $box) {
            if (isset($raw[$box]) && (is_int($raw[$box]) || is_float($raw[$box]))) {
                $entry[$box] = $raw[$box];
            }
        }
        return $entry;
    }

    public static function fontPreloadUnused($device)
    {
        $device = $device === 'mobile' ? 'mobile' : 'desktop';
        if (isset(self::$fontPreloadUnused[$device])) {
            return self::$fontPreloadUnused[$device];
        }
        $out = ['state' => 'absent', 'entries' => []];
        self::$fontPreloadUnused[$device] = $out;
        $document = self::document(true);
        if (!is_array($document) || !array_key_exists(self::FONT_PRELOAD_UNUSED_FIELD, $document)) {
            return $out;
        }
        $field = $document[self::FONT_PRELOAD_UNUSED_FIELD];
        if ($field === null || $field === []) {
            $out['state'] = 'unmeasured';
            return self::$fontPreloadUnused[$device] = $out;
        }
        if (!is_array($field) || $field === array_values($field)) {
            $out['state'] = 'unparseable';
            return self::$fontPreloadUnused[$device] = $out;
        }
        if (!array_key_exists($device, $field) || $field[$device] === null) {
            $out['state'] = 'unmeasured';
            return self::$fontPreloadUnused[$device] = $out;
        }
        $list = $field[$device];
        if (!is_array($list) || $list !== array_values($list) || count($list) > self::FONT_PRELOAD_UNUSED_MAX) {
            $out['state'] = 'unparseable';
            return self::$fontPreloadUnused[$device] = $out;
        }
        $entries = [];
        foreach ($list as $url) {
            if (!is_string($url) || strlen($url) > self::FONT_PRELOAD_URL_MAX || preg_match('~\Ahttps?://[^\x00-\x20\x7f"\'<>]+\z~i', $url) !== 1) {
                $out['state'] = 'unparseable';
                return self::$fontPreloadUnused[$device] = $out;
            }
            if (!in_array($url, $entries, true)) {
                $entries[] = $url;
            }
        }
        return self::$fontPreloadUnused[$device] = ['state' => 'measured', 'entries' => $entries];
    }

    public static function atfHandover()
    {
        if (self::$atfHandover !== null) {
            return self::$atfHandover;
        }
        $out = ['state' => 'absent', 'v' => 0, 'js' => ''];
        self::$atfHandover = $out;
        $document = self::document(true);
        if (!is_array($document) || !isset($document[self::ATF_HANDOVER_FIELD]) || $document[self::ATF_HANDOVER_FIELD] === []) {
            return $out;
        }
        $field = $document[self::ATF_HANDOVER_FIELD];
        if (!is_array($field) || $field === array_values($field)
            || !isset($field['name'], $field['v'], $field['js'])
            || $field['name'] !== self::ATF_HANDOVER_NAME || !is_int($field['v'])
            || !is_string($field['js']) || $field['js'] === '' || strlen($field['js']) > self::ATF_HANDOVER_MAX) {
            $out['state'] = 'unparseable';
            return self::$atfHandover = $out;
        }
        if (!isset(self::ATF_HANDOVER_PINS[$field['v']])) {
            $out['state'] = 'unsupported';
            return self::$atfHandover = $out;
        }
        if (!hash_equals(self::ATF_HANDOVER_PINS[$field['v']], hash('sha256', $field['js']))) {
            $out['state'] = $field['v'] === 1 ? 'altered' : 'unsupported';
            return self::$atfHandover = $out;
        }
        return self::$atfHandover = ['state' => 'valid', 'v' => $field['v'], 'js' => $field['js']];
    }

    public static function heroDocument($key = null, $unstripped = false)
    {
        if ($key === null) {
            $file = (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_page_lcp_json_file'))
                ? (string) wps_rewriteLogic::wpc_page_lcp_json_file() : '';
        } else {
            $key = ltrim((string) $key, '/');
            if (!defined('WPS_IC_CRITICAL') || $key === '' || strpos($key, '..') !== false || strpos($key, "\0") !== false) {
                return null;
            }
            $file = rtrim((string) WPS_IC_CRITICAL, '/') . '/' . $key . '/lcp.json';
        }
        if ($file === '' || !@is_readable($file) || (int) @filesize($file) > 1048576) {
            return null;
        }
        $document = json_decode((string) @file_get_contents($file), true);
        if (!is_array($document)) {
            return null;
        }
        if (isset($document['page']['url_key'])) {
            $asked = $key === null ? self::folderPageUrl($file) : (function_exists('wpc_land_page_url') ? (string) wpc_land_page_url($key) : '');
            $foreign = self::foreignBodyNoted($document, $asked, basename(dirname($file)), 'hero-document');
            self::$foreignSources['hero' . ($key === null ? '' : ':' . $key)] = $foreign;
            if ($foreign) {
                $document = self::withoutPageRows($document);
            }
        }
        return $unstripped === true ? $document : self::stripUnlandedPlan($document, $file);
    }

    private static function stripUnlandedPlan(array $document, $file)
    {
        $hasPlan = array_key_exists('plan', $document);
        $hasRaw = array_key_exists('plan_raw', $document);
        if (!$hasPlan && !$hasRaw) {
            return $document;
        }
        $landed = function_exists('wpc_crit_cur_uuid') ? (string) wpc_crit_cur_uuid(dirname($file), true) : '';
        if ($hasPlan && ($landed === '' || ($document['plan']['gen'] ?? '') !== $landed)) {
            unset($document['plan']);
        }
        if ($hasRaw) {
            $raw = is_string($document['plan_raw']) ? json_decode((string) base64_decode($document['plan_raw'], true), true) : null;
            if ($landed === '' || ($raw['gen'] ?? '') !== $landed) {
                unset($document['plan_raw'], $document['plan_sig']);
            }
        }
        return $document;
    }

    public static function folderDocument($dir, &$foreign = null)
    {
        $foreign = false;
        $file = rtrim((string) $dir, '/') . '/lcp.json';
        if (!@is_readable($file)) {
            return null;
        }
        $document = json_decode((string) @file_get_contents($file), true);
        if (!is_array($document)) {
            return null;
        }
        $folder = basename(dirname($file));
        if (isset($document['page']['url_key']) && function_exists('wpc_land_page_url')
            && self::foreignBody($document, (string) wpc_land_page_url($folder), $folder)) {
            $foreign = true;
            return self::withoutPageRows($document);
        }
        return $document;
    }

    public static function foreignPageRows()
    {
        self::document(true);
        return !empty(self::$foreignSources['page']);
    }

    public static function foreignRowsOn()
    {
        return (!function_exists('wpc_policy_cohort') || (int) wpc_policy_cohort('off_lcp_foreign_rows') !== 1) && (!function_exists('apply_filters') || apply_filters('wpc_lcp_foreign_rows', true) !== false);
    }

    public static function foreignBody($document, $pageUrl, $folder = '')
    {
        if (!is_array($document) || !isset($document['page']['url_key']) || !is_string($document['page']['url_key'])
            || trim($document['page']['url_key']) === '' || trim((string) $pageUrl) === ''
            || !function_exists('wpc_crit_latest_key_foreign') || !class_exists('wps_ic_url_key') || !self::foreignRowsOn()) {
            return false;
        }
        if (!wpc_crit_latest_key_foreign(['url_key' => $document['page']['url_key']], (string) $pageUrl)) {
            return false;
        }
        $keys = new wps_ic_url_key();
        return (string) $keys->keyFor($document['page']['url_key']) !== (string) $folder;
    }

    public static function foreignBodyNoted($document, $pageUrl, $folder, $at)
    {
        if (!self::foreignBody($document, $pageUrl, $folder)) {
            return false;
        }
        self::$foreignLast = ['stamp' => substr((string) $document['page']['url_key'], 0, 160), 'folder' => (string) $folder];
        self::foreignReceipt($at);
        return true;
    }

    public static function foreignReceipt($at)
    {
        if (self::$foreignLast === [] || !function_exists('wpc_belt_receipt')) {
            return;
        }
        wpc_belt_receipt('lcp-foreign-rows', self::$foreignLast + ['at' => (string) $at], false, self::$foreignLast['folder'] !== '' ? self::$foreignLast['folder'] : null);
    }

    public static function foreignRowsAnswered()
    {
        return in_array(true, self::$foreignSources, true);
    }

    private static function folderPageUrl($file)
    {
        if ($file === '' || !class_exists('wps_ic_url_key')) {
            return '';
        }
        $folder = basename(dirname($file));
        $keys = new wps_ic_url_key();
        $candidates = [(string) wps_ic_url_key::requestUrl()];
        if (function_exists('home_url')) {
            $path = (string) strtok((string) (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : ''), '?');
            if ($path !== '') {
                $candidates[] = home_url($path);
            }
            $candidates[] = home_url('/');
        }
        foreach ($candidates as $candidate) {
            if ($candidate !== '' && $keys->keyFor($candidate) === $folder) {
                return $candidate;
            }
        }
        return '';
    }

    private static function withoutPageRows(array $document)
    {
        foreach (self::PAGE_ROWS as $field) {
            unset($document[$field]);
        }
        if (isset($document['hints']) && is_array($document['hints'])) {
            unset($document['hints']['lcp_preload'], $document['hints']['fetchpriority']);
        }
        foreach (['mobile', 'desktop'] as $device) {
            if (isset($document[$device]) && is_array($document[$device])) {
                unset($document[$device]['lcp_element']);
            }
            if (isset($document['leg_status'][$device]) && is_array($document['leg_status'][$device])) {
                unset($document['leg_status'][$device]['atf_complete']);
            }
        }
        return $document;
    }

    private static function document($page = false, $exact = false, &$modified = null)
    {
        $source = $exact ? 'page-exact' : ($page ? 'page' : 'page-or-home');
        if (!isset(self::$documents[$source])) {
            self::$documents[$source] = false;
            $stream = false;
            try {
                $file = self::file($page, $exact);
                $stream = $file === '' ? false : @fopen($file, 'rb');
                if ($stream !== false) {
                    $stat = @fstat($stream);
                    $raw = (string) @stream_get_contents($stream);
                    $decoded = json_decode($raw, true);
                    $foreign = isset($decoded['page']['url_key']) && self::foreignBodyNoted($decoded, self::folderPageUrl($file), basename(dirname($file)), 'document');
                    if ($page && !$foreign && self::planOn()) {
                        $typed = json_decode($raw);
                        if (class_exists('wps_ic_plan_envelope')) { wps_ic_plan_envelope::capture($typed, $file); }
                        if (is_object($typed) && property_exists($typed, 'plan')) {
                            self::$planRaw = $typed->plan;
                            self::$planBytes = self::planBytes($typed->plan);
                        }
                    }
                    if (is_array($decoded)) {
                        self::$documents[$source] = $foreign ? self::withoutPageRows($decoded) : $decoded;
                        self::$foreignSources[$source] = $foreign;
                        self::$documentMtimes[$source] = $stat['mtime'] ?? false;
                    }
                }
            } catch (\Throwable $e) {
            } finally {
                if ($stream !== false) {
                    fclose($stream);
                }
            }
        }
        $modified = self::$documentMtimes[$source] ?? false;
        return self::$documents[$source];
    }

    private static function file($page = false, $exact = false)
    {
        $resolver = $page ? 'wpc_page_lcp_json_file' : 'wpc_lcp_json_file';
        if (!$exact && class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', $resolver)) {
            $file = (string) wps_rewriteLogic::$resolver();
            if ($file !== '') {
                return $file;
            }
        }
        if (!class_exists('wps_ic_url_key') || !defined('WPS_IC_CRITICAL')) {
            return '';
        }
        $url = $exact ? wps_ic_url_key::requestUrl() : (function_exists('is_ssl') && is_ssl() ? 'https://' : 'http://')
            . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '')
            . strtok((string) (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/'), '?');
        $keys = new wps_ic_url_key();
        $key = (string) ($exact ? $keys->keyFor($url) : $keys->setup($url));
        if ($key === '') {
            return '';
        }
        return rtrim(WPS_IC_CRITICAL, '/') . '/' . $key . '/lcp.json';
    }

    public static function fallback_sizes($width_attr, $srcset = '')
    {
        $width = preg_match('/^\s*(\d+)\s*(?:px)?\s*$/i', (string) $width_attr, $wm) ? (int) $wm[1] : 0;
        if ($width <= 0 && preg_match_all('/\s(\d+)w\s*(?:,|$)/', ' ' . (string) $srcset, $cm)) {
            $width = (int) max(array_map('intval', $cm[1]));
        }
        return $width > 0 ? '(max-width: ' . $width . 'px) 100vw, ' . $width . 'px' : '';
    }

    public static $retiredLaddersReplaced = 0;

    public static function replace_retired_capped_ladder($sizes, $width_attr, $srcset = '')
    {
        $sizes = trim((string) $sizes);
        if (!preg_match('/^(auto, *)?\(max-width: *600px\) *50vw, *\(max-width: *1024px\) *40vw, *\d+px$/i', $sizes, $lm)) {
            return $sizes;
        }
        self::$retiredLaddersReplaced++;
        $ownWidthSizes = self::fallback_sizes($width_attr, $srcset);
        return ($ownWidthSizes !== '' && !empty($lm[1])) ? 'auto, ' . $ownWidthSizes : $ownWidthSizes;
    }

    public static function reset()
    {
        self::$documents = [];
        self::$documentMtimes = [];
        self::$foreignSources = [];
        self::$foreignLast = [];
        self::$planGen = '';
        self::$planEnvelope = null;
        self::$planRaw = null;
        self::$planBytes = 0;
        self::$planState = 'absent';
        self::$planProof = null;
        if (class_exists('wps_ic_plan_envelope', false)) { wps_ic_plan_envelope::reset(); }
        self::$rows = [];
        self::$sizingRows = [];
        self::$widths = [];
        self::$imgBoxes = false;
        self::$multiUse = [];
        self::$naturalSizes = null;
        self::$collided = [];
        self::$interactive = [];
        self::$cvContainers = [];
        self::$fontPreloadUnused = [];
        self::$atfHandover = null;
        self::$hero = [];
        self::$heroLqip = [];
        self::$imgLqip = [];
        self::$bgDerived = [];
    }
}

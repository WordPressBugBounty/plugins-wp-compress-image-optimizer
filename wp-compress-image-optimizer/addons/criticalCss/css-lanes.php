<?php

function wpc_css_lanes_tags($html, $includeOwn = false)
{
    $tags = [];
    $corpus = null;
    preg_match_all('~<!--[\s\S]*?-->|<(script|noscript|template|svg)\b[^>]*>[\s\S]*?</\1\s*>|(<style\b[^>]*>[\s\S]*?</style\s*>|<link\b[^>]*>)~i', (string) $html, $matches, PREG_SET_ORDER);
    foreach ($matches as $match) {
        if (empty($match[2])) { continue; }
        $tag = $match[2];
        $open = substr($tag, 0, strpos($tag, '>') + 1);
        preg_match_all('/\s([a-z][a-z0-9:_-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/i', $open, $pairs, PREG_SET_ORDER);
        $attrs = [];
        foreach ($pairs as $pair) {
            $name = strtolower($pair[1]);
            if (!array_key_exists($name, $attrs)) {
                $attrs[$name] = html_entity_decode(isset($pair[4]) && $pair[4] !== '' ? $pair[4] : (isset($pair[3]) && $pair[3] !== '' ? $pair[3] : (isset($pair[2]) ? $pair[2] : '')), ENT_QUOTES, 'UTF-8');
            }
        }
        $inline = stripos($tag, '<style') === 0;
        $sheet = preg_match('/(?:^|\s)(?:wpc-(?:mobile-|late-)?stylesheet|stylesheet)(?:\s|$)/i', isset($attrs['rel']) ? $attrs['rel'] : '')
            || (isset($attrs['rel'], $attrs['as'], $attrs['onload']) && strtolower($attrs['rel']) === 'preload' && strtolower($attrs['as']) === 'style' && stripos($attrs['onload'], 'stylesheet') !== false);
        if (!$inline && (empty($attrs['href']) || !$sheet)) { continue; }
        $id = isset($attrs['id']) ? $attrs['id'] : '';
        if (!$includeOwn && preg_match('/^(?:wpc-|critical-css)/i', $id)) { continue; }
        $identity = $id;
        if ($identity === '') {
            if ($inline) {
                $identity = sha1(trim(substr($tag, strlen($open), strripos($tag, '</style') - strlen($open))));
            } else {
                $identity = $attrs['href'];
                if (class_exists('wps_ic_crit_corpus')) {
                    if ($corpus === null) { $corpus = new wps_ic_crit_corpus(); }
                    $path = $corpus->corpus_own_path($identity);
                    if ($path !== '') { $identity = $path . (($query = parse_url($identity, PHP_URL_QUERY)) ? '?' . $query : ''); }
                }
            }
        }
        $tags[] = ['key' => ($id !== '' ? 'id:' : ($inline ? 'style:' : 'link:')) . $identity, 'attrs' => $attrs, 'inline' => $inline];
    }
    return $tags;
}

function wpc_css_lanes_begin($html)
{
    $GLOBALS['wpc_css_lanes_render'] = ['active' => true, 'hash' => sha1((string) $html), 'saved' => [], 'tags' => null, 'inputs' => [], 'replaced' => [], 'park' => 0, 'excluded' => []];
}

function wpc_css_lanes_inputs($html)
{
    if (empty($GLOBALS['wpc_css_lanes_render']['active']) || empty($GLOBALS['wpc_css_lanes_render']['saved'])) { return; }
    foreach (wpc_css_lanes_tags($html) as $tag) { $GLOBALS['wpc_css_lanes_render']['inputs'][$tag['key']] = true; }
}

function wpc_css_lanes_decided($html, $park)
{
    if (empty($GLOBALS['wpc_css_lanes_render']['active']) || empty($GLOBALS['wpc_css_lanes_render']['saved'])) { return; }
    $GLOBALS['wpc_css_lanes_render']['tags'] = wpc_css_lanes_tags($html);
    $GLOBALS['wpc_css_lanes_render']['park'] = $park ? 1 : 0;
}

function wpc_css_lanes_excluded($tag)
{
    if (empty($GLOBALS['wpc_css_lanes_render']['active']) || empty($GLOBALS['wpc_css_lanes_render']['saved'])) { return; }
    foreach (wpc_css_lanes_tags($tag) as $entry) { $GLOBALS['wpc_css_lanes_render']['excluded'][$entry['key']] = true; }
}

function wpc_css_lanes_replaced($before, $after)
{
    if (empty($GLOBALS['wpc_css_lanes_render']['active']) || empty($GLOBALS['wpc_css_lanes_render']['saved'])) { return; }
    $from = wpc_css_lanes_tags($before);
    $to = wpc_css_lanes_tags($after);
    if (count($from) === 1 && count($to) === 1 && $from[0]['key'] !== $to[0]['key']) {
        $GLOBALS['wpc_css_lanes_render']['replaced'][$from[0]['key']] = $to[0]['key'];
    }
}

function wpc_css_lanes_finish($html, $complete)
{
    $state = isset($GLOBALS['wpc_css_lanes_render']) ? $GLOBALS['wpc_css_lanes_render'] : [];
    if (!$state) { return; }
    $GLOBALS['wpc_css_lanes_render']['active'] = false;
    try {
        $pristine = isset($GLOBALS['wpc_pristine_buffer_html']) ? $GLOBALS['wpc_pristine_buffer_html'] : '';
        if (!$complete || empty($state['saved']) || sha1((string) $pristine) !== $state['hash']) { return; }
        $actual = $state['tags'] === null ? wpc_css_lanes_tags($html) : $state['tags'];
        $byKey = [];
        foreach ($actual as $tag) { $byKey[$tag['key']][] = $tag; }
        foreach ($state['replaced'] as $from => $to) {
            if (!isset($byKey[$to]) || count($byKey[$to]) !== 1) { return; }
            $byKey[$from] = $byKey[$to];
        }
        $entries = [];
        $inlineIndex = 0;
        $valid = true;
        $seen = [];
        foreach (wpc_css_lanes_tags($pristine) as $tag) {
            $key = $tag['key'];
            if (isset($seen[$key]) || ($state['tags'] !== null && !isset($state['inputs'][$key]))) { $valid = false; break; }
            $seen[$key] = true;
            $copies = isset($byKey[$key]) ? $byKey[$key] : [];
            if (count($copies) > 1 || (!$copies && $state['tags'] === null)) { $valid = false; break; }
            $a = $copies ? $copies[0]['attrs'] : [];
            $mode = strtolower($copies && $copies[0]['inline'] ? (isset($a['type']) ? $a['type'] : '') : (isset($a['rel']) ? $a['rel'] : ''));
            $parked = in_array($mode, ['wpc-stylesheet', 'wpc-mobile-stylesheet', 'wpc-late-stylesheet'], true);
            $inert = $copies && $copies[0]['inline'] && !$parked && $mode !== '' && $mode !== 'text/css';
            $lane = !$copies || $inert || isset($state['excluded'][$key]) ? 'excluded'
                : ($mode === 'wpc-late-stylesheet' || isset($a['data-wpc-hold']) ? 'gesture' : ($parked ? 'idle' : 'live'));
            $entries[] = ($tag['inline'] ? ['inline_index' => $inlineIndex++] : ['href' => $tag['attrs']['href']]) + ['lane' => $lane];
        }
        $head = [];
        $mask = preg_replace_callback('~<!--[\s\S]*?-->|<(script|style|noscript|template|svg)\b[^>]*>[\s\S]*?</\1\s*>~i', function ($m) { return str_repeat(' ', strlen($m[0])); }, (string) $html);
        $headEnd = stripos((string) $mask, '</head>');
        $headHtml = $headEnd === false ? '' : substr((string) $html, 0, $headEnd);
        foreach (wpc_css_lanes_tags($headHtml, true) as $tag) {
            if ($tag['inline'] && isset($tag['attrs']['id']) && preg_match('/^wpc-[a-z0-9_-]+$/i', $tag['attrs']['id'])) { $head[] = $tag['attrs']['id']; }
        }
        if ($valid) {
            $value = ['park' => $state['park'], 'entries' => $entries, 'head' => $head];
            $json = json_encode(['hash' => $state['hash'], 'value' => $value]);
            if (is_string($json) && strlen($json) <= 65536) {
                foreach ($state['saved'] as $saved) {
                    if ($saved['hash'] === $state['hash']) { wpc_crit_meta_write(wpc_saved_page_lanes_file($saved['key'], $saved['mobile']), $json); }
                }
            }
        }
    } finally {
        foreach ($state['saved'] as $saved) { @flock($saved['lock'], LOCK_UN); @fclose($saved['lock']); }
        unset($GLOBALS['wpc_css_lanes_render']);
    }
}

function wpc_saved_page_lanes_file($urlKey, $mobile = false)
{
    return wpc_saved_page_file($urlKey, $mobile) . '.css_lanes.json';
}

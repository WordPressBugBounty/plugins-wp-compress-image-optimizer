<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan/verb_cv_sections.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
class wps_ic_plan_verb_cv_sections
{
    const SECTIONS = ['section', 'div', 'article', 'main', 'aside', 'footer', 'header', 'nav'];
    const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'];
    const SELECTOR = '/^(?:[a-z][a-z0-9-]*)?(?:#[a-zA-Z_][\w-]*|(?:\.[A-Za-z_][\w-]*)+)$/D';
    const SIZE_TOLERANCE_PX = 1;

    public static function shape($item)
    {
        $selector = isset($item->sel) && is_string($item->sel) && strlen($item->sel) <= wps_ic_atf_observation::CV_SELECTOR_MAX
            && (preg_match(self::SELECTOR, $item->sel) || preg_match(wps_ic_atf_observation::CV_SELECTOR, $item->sel));
        $index = isset($item->index) && is_int($item->index) && $item->index >= 0;
        $height = $item->height ?? null;
        if (array_diff(array_keys(get_object_vars($item)), ['id', 'g', 'sel', 'index', 'height'])
            || (property_exists($item, 'sel') ? !$selector || property_exists($item, 'index') : !$index)
            || !(is_int($height) || is_float($height)) || $height < 1 || $height >= 100000) {
            return 'section';
        }
        return ['height' => rtrim(rtrim(number_format($height, 2, '.', ''), '0'), '.')];
    }

    public static function bind($html, $device, array $entries, callable $refuse)
    {
        foreach ($entries as $entry) {
            $shape = self::shape($entry['item']);
            if (is_string($shape)) { $refuse($entry, 'invalid', $shape); }
        }
    }

    private static function hits(array $nodes, $selector, array $parents)
    {
        $parts = array_reverse(preg_split('/\s*>\s*/', $selector));
        return array_keys(array_filter($nodes, static function ($node, $at) use ($nodes, $parts, $parents) {
            foreach ($parts as $part) {
                if (!isset($nodes[$at])) { return false; }
                $node = $nodes[$at];
                if ($node['name'] !== $part && !wps_ic_lazy_verdict::planSelectorMatches($node['open'], $part)) { return false; }
                $at = $parents[$at] ?? -1;
            }
            return true;
        }, ARRAY_FILTER_USE_BOTH));
    }

    private static function document($html)
    {
        $nodes = $parents = $ends = $stack = $anchors = $blocked = $sections = $tablists = [];
        foreach (wps_ic_plan_rules::tags($html, '*', true) as $at => $tag) {
            $name = $tag['name'];
            if (!empty($tag['close'])) {
                for ($i = count($stack) - 1; $i >= 0; $i--) {
                    if ($nodes[$stack[$i]]['name'] !== $name) { continue; }
                    $ends[$stack[$i]] = $at;
                    array_splice($stack, $i);
                    break;
                }
                continue;
            }
            $attrs = $tag['attrs'];
            $nodes[$at] = $tag;
            $parent = end($stack);
            $parents[$at] = $parent === false ? -1 : $parent;
            $inTablist = $tablists[$parent] ?? false;
            $tablists[$at] = $inTablist || strtolower(trim(wps_rewriteLogic::stableAttributeText($attrs['role'] ?? ''))) === 'tablist';
            if (!in_array($name, self::VOID, true) && $tag['tag'] === $tag['open']) { $stack[] = $at; }
            if ($name === 'section') { $sections[] = $at; }
            if (($name === 'a' || $name === 'area') && isset($attrs['href'])) {
                $href = wps_rewriteLogic::stableAttributeText($attrs['href']);
                $hash = strpos($href, '#');
                if ($hash !== false) { $anchors[rawurldecode(substr($href, $hash + 1))] = true; }
            }
            if ($name === 'form' || $name === 'a' && isset($attrs['name'])
                || wps_ic_lazy_verdict::sliderContainer($name, array_map([wps_rewriteLogic::class, 'stableAttributeText'], $attrs), $inTablist)
                || preg_match('/\bposition\s*:\s*(?:fixed|sticky|-webkit-sticky)\b/i', wps_rewriteLogic::stableAttributeText($attrs['style'] ?? ''))) {
                $blocked[$at] = true;
            }
        }
        foreach ($nodes as $at => $tag) {
            $id = wps_rewriteLogic::stableAttributeText($tag['attrs']['id'] ?? '');
            if ($id !== '' && isset($anchors[$id])) { $blocked[$at] = true; }
        }
        return [$nodes, $parents, $ends, $blocked, $sections];
    }

    public static function apply($html, $device, array $entries, callable $refuse, callable $write)
    {
        [$nodes, $parents, $ends, $blocked, $sections] = self::document($html);
        $proof = [];
        $heroes = [];
        $sliderSelectors = [];
        $devices = wps_ic_plan_envelope::combined() ? ['mobile', 'desktop'] : [$device];
        foreach (['mobile', 'desktop'] as $leg) {
            foreach (wps_ic_atf_observation::interactive($leg)['entries'] as $entry) {
                if ($entry['kind'] !== 'slider') { continue; }
                $selector = $entry['sel'];
                if (isset($sliderSelectors[$selector])) { continue; }
                foreach (self::hits($nodes, $selector, $parents) as $hit) { $blocked[$hit] = true; }
                $sliderSelectors[$selector] = true;
            }
        }
        foreach ($devices as $leg) {
            $hero = wps_ic_atf_observation::measuredLcp($leg, true);
            $hits = self::hits($nodes, $hero['sel'] ?? '', $parents);
            if (count($hits) === 1) { $heroes[] = $hits[0]; }
            $viewport = wps_ic_atf_observation::viewportHeight($leg, true);
            foreach (wps_ic_atf_observation::cvContainers($leg, true)['entries'] as $measure) {
                $hits = self::hits($nodes, $measure['sel'], $parents);
                if (count($hits) === 1 && $viewport > 0) {
                    $at = $hits[0];
                    $size = $measure['height'] > 0 && $measure['top'] >= $viewport ? $measure['size'] : false;
                    $proof[$leg][$at] = ($proof[$leg][$at] ?? $size) === $size ? $size : false;
                }
            }
        }
        $edits = [];
        $canRun = !wps_cdn_rewrite::wpc_csp_blocks_inline_scripts($html);
        $occupied = stripos($html, 'data-wpc-plan-cv') !== false || stripos($html, 'wpc-plan-cv-sections') !== false;
        foreach ($entries as $entry) {
            $item = $entry['item'];
            $hits = isset($item->sel) ? self::hits($nodes, $item->sel, $parents)
                : (isset($sections[$item->index]) ? [$sections[$item->index]] : []);
            if (count($hits) !== 1) {
                $refuse($entry, $hits === [] ? 'not_on_page' : 'ambiguous');
                continue;
            }
            $at = $hits[0];
            if (!isset($ends[$at]) || !in_array($nodes[$at]['name'], self::SECTIONS, true)) {
                $refuse($entry, 'unsupported', 'section');
                continue;
            }
            $end = $ends[$at];
            $why = '';
            foreach ($heroes as $hero) {
                if ($hero >= $at && $hero < $end) { $why = 'lcp'; break; }
            }
            foreach ($blocked as $block => $yes) {
                if ($block >= $at && $block < $end) { $why = $why ?: 'protected_section'; break; }
            }
            if ($why !== '') { $refuse($entry, 'kept', $why); continue; }
            if (count($heroes) !== count($devices)) { $refuse($entry, 'no_measure', 'lcp'); continue; }
            $height = null;
            foreach ($devices as $leg) {
                $size = $proof[$leg][$at] ?? null;
                if ($size === null) { $refuse($entry, 'no_measure', 'fold'); continue 2; }
                if ($size === false) { $refuse($entry, 'kept', 'above_fold'); continue 2; }
                if (abs($item->height - (float) $size) > self::SIZE_TOLERANCE_PX
                    || ($height !== null && abs((float) $height - (float) $size) > self::SIZE_TOLERANCE_PX)) {
                    $refuse($entry, 'kept', 'intrinsic_size');
                    continue 2;
                }
                $height = $height ?? $size;
            }
            if (!$canRun) { $refuse($entry, 'no_loader', 'csp'); continue; }
            if ($occupied || isset($edits[$at])) {
                $refuse($entry, 'conflict');
                continue;
            }
            $tag = $nodes[$at]['open'];
            $new = preg_replace('/^<[a-z]+/i', '$0 data-wpc-plan-cv="' . $height . '"', $tag, 1);
            $edits[$at] = [strlen($tag), $new];
            $write($entry['id'], ['attr' => 1]);
        }
        return $edits === [] ? $html : wpc_inject_before_body_close(wps_ic_plan_rules::edit($html, $edits), self::script(array_keys($sliderSelectors)));
    }

    private static function script(array $sliders)
    {
        $script = <<<'HTML'
<script id="wpc-plan-cv-sections" data-nodefer="1">(function(d,w,sliders){
    if(!w.CSS||!w.CSS.supports("content-visibility","auto"))return;
    var sections=Array.from(d.querySelectorAll("[data-wpc-plan-cv]")),applied=new Map(),retired=new Set(),queued=false;
    function target(){
        var hash=w.location.hash.slice(1);
        try{hash=decodeURIComponent(hash)}catch(e){}
        return hash&&(d.getElementById(hash)||d.getElementsByName(hash)[0]);
    }
    function protectedSection(node,anchor,style){
        if(node.contains(anchor||null)||node.querySelector("form,a[name]"))return true;
        if(sliders.some(function(selector){
            try{return node.matches(selector)||!!node.querySelector(selector)}catch(e){return false}
        }))return true;
        if(/^(fixed|sticky)$/.test(style.position))return true;
        var children=node.querySelectorAll("*");
        for(var i=0;i<children.length;i++){
            if(/^(fixed|sticky)$/.test(w.getComputedStyle(children[i]).position))return true;
        }
        return false;
    }
    function check(){
        queued=false;
        var anchor=target(),fold=d.documentElement.clientHeight,enable=[],disable=[];
        sections.forEach(function(node){
            if(!node.isConnected||retired.has(node))return;
            if(applied.has(node)){
                if(protectedSection(node,anchor,w.getComputedStyle(node)))disable.push(node);
                return;
            }
            if(node.style.contentVisibility||node.style.containIntrinsicSize)return;
            var box=node.getBoundingClientRect();
            if(!box.height||box.top<fold)return;
            var style=w.getComputedStyle(node);
            if(style.contentVisibility==="visible"&&!protectedSection(node,anchor,style))enable.push(node);
        });
        disable.forEach(function(node){
            if(node.style.contentVisibility==="auto")node.style.removeProperty("content-visibility");
            if(node.style.containIntrinsicSize===applied.get(node))node.style.removeProperty("contain-intrinsic-size");
            applied.delete(node);
            retired.add(node);
        });
        enable.forEach(function(node){
            node.style.setProperty("contain-intrinsic-size","none auto "+node.getAttribute("data-wpc-plan-cv")+"px");
            node.style.setProperty("content-visibility","auto");
            applied.set(node,node.style.containIntrinsicSize);
        });
    }
    function schedule(){
        if(queued)return;
        queued=true;
        w.requestAnimationFrame(check);
    }
    schedule();
    w.addEventListener("resize",schedule,{passive:true});
    w.addEventListener("hashchange",schedule);
})(document,window,%SLIDERS%);</script>
HTML;
        $selectors = json_encode($sliders, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
        return str_replace('%SLIDERS%', $selectors, $script);
    }
}

<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan/verb_u9.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


class wps_ic_plan_verb_u9
{
    const AT = 'after_crit';
    const FRAME_IN_CAP = true;
    const U3_REFERENCER = true;
    const RELEASE = ['init_class', 'after_lcp', 'after_load', 'on_interaction'];
    const KEYS = ['id', 'g', 'ov', 'root', 'frame_css', 'release', 'init_class', 'timeout_ms', 'deps', 'same'];
    const TIMEOUT = 4000;
    const TIMEOUT_MIN = 1000;
    const TIMEOUT_MAX = 8000;
    const DEPS_MAX = 16;
    const NAME = '/^[A-Za-z_][A-Za-z0-9_-]{0,63}$/D';
    const ROOT = '/^([#.])([A-Za-z_][A-Za-z0-9_-]{0,63})$/D';
    const HELD = ['after_lcp', 'after_load', 'on_interaction', 'drop'];
    const NO_ROOT = ['html', 'head', 'img', 'video', 'picture', 'area', 'base', 'br', 'col', 'embed', 'hr', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr',
        'script', 'style', 'title', 'textarea', 'iframe', 'xmp', 'noembed', 'noframes', 'plaintext'];

    private static $bound = [];

    
    public static function shape($item)
    {
        if (!is_object($item)) { return [null, '']; }
        foreach (array_keys(get_object_vars($item)) as $key) {
            if (!in_array($key, self::KEYS, true)) { return [null, 'key']; }
        }
        if (property_exists($item, 'same') && !is_bool($item->same)) { return [null, 'key']; }
        if (!isset($item->root) || !is_string($item->root) || !preg_match(self::ROOT, $item->root, $root)) { return [null, 'root']; }
        if (!isset($item->frame_css) || !is_string($item->frame_css) || !preg_match('/^[a-f0-9]{64}$/D', $item->frame_css)) { return [null, 'frame_css']; }
        if (!isset($item->release) || !is_string($item->release) || !in_array($item->release, self::RELEASE, true)) { return [null, 'release']; }
        $init = '';
        if (property_exists($item, 'init_class')) {
            if (!is_string($item->init_class) || !preg_match(self::NAME, $item->init_class)) { return [null, 'init_class']; }
            $init = $item->init_class;
        }
        if ($item->release === 'init_class' && $init === '') { return [null, 'init_class']; }
        $timeout = self::TIMEOUT;
        if (property_exists($item, 'timeout_ms')) {
            if (!is_int($item->timeout_ms) || ($item->timeout_ms === 0 ? $item->release !== 'on_interaction' : ($item->timeout_ms < self::TIMEOUT_MIN || $item->timeout_ms > self::TIMEOUT_MAX))) { return [null, 'timeout_ms']; }
            $timeout = $item->timeout_ms;
        }
        $deps = [];
        if (property_exists($item, 'deps')) {
            if (!is_array($item->deps) || count($item->deps) > self::DEPS_MAX) { return [null, 'deps']; }
            foreach ($item->deps as $dep) {
                if (!is_string($dep) || !preg_match('/^[a-z0-9]{10}$/D', $dep)) { return [null, 'deps']; }
                $deps[] = $dep;
            }
        }
        return [['by' => $root[1] === '#' ? 'id' : 'class', 'v' => $root[2], 'css' => $item->frame_css, 'release' => $item->release,
            'init' => $init, 'timeout' => $timeout, 'deps' => array_values(array_unique($deps))], null];
    }

    private static function killed()
    {
        return function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_plan_first_frame') === 1;
    }

    private static function tokens($raw)
    {
        return preg_split('/[ \t\n\f\r]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY);
    }

    
    public static function hits($html, array $spec)
    {
        $found = [];
        $unsure = false;
        foreach (wps_ic_plan_rules::tags((string) $html, '*') as $at => $tag) {
            $raw = $tag['attrs'][$spec['by']] ?? null;
            if (!is_string($raw)) { continue; }
            $text = wps_rewriteLogic::stableAttributeText($raw);
            if ($text === null) {
                if (strpos($raw, $spec['v']) !== false) { $unsure = true; }
                continue;
            }
            if ($spec['by'] === 'id' ? $text === $spec['v'] : in_array($spec['v'], self::tokens($text), true)) { $found[$at] = $tag; }
        }
        return [$found, $unsure];
    }

    
    private static function rootTag(array $tag)
    {
        if ($tag['head'] || in_array($tag['name'], self::NO_ROOT, true)) { return ['unsupported', 'root_kind']; }
        $class = null;
        foreach (wps_rewriteLogic::tagAttributes($tag['open']) as $attr) {
            if (strcasecmp($attr['name'], 'class') === 0) { $class = $attr; break; }
        }
        if ($class !== null && ($class['raw'] === null || wps_rewriteLogic::stableAttributeText($class['raw']) === null)) { return ['unsupported', 'class'];}
        return null;
    }

    private static function owns(array $tag, array $spec)
    {
        $classes = self::tokens(wps_rewriteLogic::stableAttributeText((string) ($tag['attrs']['class'] ?? '')));
        if (in_array('wpc-ff', $classes, true)) { return 'marked'; }
        if ($spec['init'] !== '' && in_array($spec['init'], $classes, true)) { return 'init_class'; }
        return '';
    }

    private static function nonce($html)
    {
        $served = function_exists('wpc_response_header_lines') ? wpc_response_header_lines() : [];
        $served = is_array($served) && $served !== [] ? $served : null;
        if (!class_exists('wps_cdn_rewrite') || !wps_cdn_rewrite::wpc_csp_blocks_inline_scripts($html, $served)) { return ''; }
        $nonce = wps_cdn_rewrite::wpc_csp_script_nonce($html, $served);
        return $nonce === '' ? null : $nonce;
    }

    public static function bind($html, $device, array $items, callable $refuse)
    {
        self::$bound = [];
        $html = (string) $html;
        $legs = [];
        foreach (wps_ic_plan_envelope::forRender($device) as $other) { $legs[(string) $other['id']] = $other; }
        $final = null;
        $nonce = false;
        $roots = [];
        foreach ($items as $entry) {
            $id = (string) $entry['id'];
            list($spec, $bad) = self::shape($entry['item']);
            if ($bad !== null) { $refuse($entry, 'invalid', $bad); continue; }
            foreach ($spec['deps'] as $dep) {
                if (!isset($legs[$dep]) || $legs[$dep]['verb'] !== 'when') { $refuse($entry, 'invalid', 'deps'); continue 2; }
            }
            if (self::killed()) { $refuse($entry, 'killed'); continue; }
            foreach ($spec['deps'] as $dep) {
                $item = $legs[$dep]['item'];
                if (is_object($item) && isset($item->at) && in_array($item->at, self::HELD, true)) {
                    $allowed = (in_array($spec['release'], ['init_class', 'after_lcp'], true) && in_array($item->at, ['after_lcp', 'after_load'], true))
                        || ($spec['release'] === 'on_interaction' && $item->at === 'on_interaction');
                    if (!$allowed) { $refuse($entry, 'conflict', 'dep_held'); continue 2; }
                }
            }
            list($found, $unsure) = self::hits($html, $spec);
            if ($found === []) { $refuse($entry, $unsure ? 'ambiguous' : 'not_on_page'); continue; }
            if (count($found) > 1 || $unsure) { $refuse($entry, 'ambiguous'); continue; }
            $at = key($found);
            $tag = $found[$at];
            $why = self::rootTag($tag);
            if ($why !== null) { $refuse($entry, $why[0], $why[1]); continue; }
            $own = self::owns($tag, $spec);
            if ($own !== '') { $refuse($entry, 'page_owns', $own); continue; }
            if (isset($roots[$at])) { $refuse($entry, 'unsupported', 'shared_root'); continue; }
            if ($nonce === false) { $nonce = self::nonce($html); }
            if ($nonce === null) { $refuse($entry, 'no_loader', 'csp'); continue; }
            if ($final === null) { $final = wps_ic_plan_dispatch::finalBytes($html); }
            if (stripos($html, '</body>') === false || stripos($final, '</body>') === false) { $refuse($entry, 'no_loader', 'emit'); continue; }
            list($served) = self::hits($final, $spec);
            if (count($served) !== 1) { $refuse($entry, 'unsupported', 'final_bytes'); continue; }
            if (!class_exists('wps_ic_plan_verb_u7') || !method_exists('wps_ic_plan_verb_u7', 'frame')) { $refuse($entry, 'unsupported', 'no_css'); continue; }
            list($frame, $no) = wps_ic_plan_verb_u7::frame($html, $device, $spec['css'], $id, self::AT, self::FRAME_IN_CAP);
            if ($frame === null) { $refuse($entry, $no[0], $no[1]); continue; }
            $roots[$at] = $id;
            $hero = class_exists('wps_ic_atf_observation') ? wps_ic_atf_observation::lcpElement($device, true, true, true) : [];
            $spec['hero'] = isset($hero['sel']) && is_string($hero['sel']) ? $hero['sel'] : '';
            self::$bound[$id] = ['spec' => $spec, 'style' => $frame['style'], 'nonce' => $nonce, 'url' => $frame['url']];
        }
    }

    private static function hold($open, $id)
    {
        $class = null;
        $last = null;
        foreach (wps_rewriteLogic::tagAttributes($open) as $attr) {
            if ($class === null && strcasecmp($attr['name'], 'class') === 0) { $class = $attr; }
            $last = $attr;
        }
        if ($class !== null && $class['quote'] !== '') {
            $end = $class['value_at'] + strlen($class['raw']);
            $open = substr($open, 0, $end) . (trim($class['raw']) === '' ? 'wpc-ff' : ' wpc-ff') . substr($open, $end);
        } elseif ($class !== null) {
            $open = substr($open, 0, $class['value_at']) . '"' . $class['raw'] . ' wpc-ff"' . substr($open, $class['value_at'] + strlen($class['raw']));
        } else {
            $end = strrpos($open, '>');
            if ($end > 0 && $open[$end - 1] === '/' && !($last !== null && $last['quote'] === '' && $last['raw'] !== null && substr($last['raw'], -1) === '/' && $last['end'] === $end)) { $end--; }
            $open = substr($open, 0, $end) . ' class="wpc-ff"' . substr($open, $end);
        }
        return wps_ic_plan_rules::markTag($open, [$id]);
    }

    private static function script($id, array $spec, $nonce)
    {
        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $js = '(function(w,d){var id=' . json_encode($id, $flags) . ',ms=' . (int) $spec['timeout'] . ',mode=' . json_encode($spec['release'], $flags)
            . ',cls=' . json_encode($spec['init'], $flags) . ',hero=' . json_encode($spec['hero'] ?? '', $flags) . ',done=0,offs=[],el=d.querySelector(\'[data-wpc-p~="\'+id+\'"]\'),'
            . 'rt=w.wpcPlanRt=w.wpcPlanRt||{};rt.rel=rt.rel||{};rt.ff_to=rt.ff_to||[];'
            . 'function f(to){if(done)return;done=1;for(var i=0;i<offs.length;i++){try{offs[i]()}catch(e){}}if(to)rt.ff_to.push(id);'
            . 'if(el){if(el.classList)el.classList.remove("wpc-ff");else el.className=(" "+el.className+" ").replace(/[\t\n\f\r]/g," ").replace(" wpc-ff "," ").replace(/^ +| +$/g,"")}'
            . 'rt.rel[id]=w.performance&&performance.now?Math.round(performance.now()):0;sync()}'
            . 'function sync(){try{var p=d.getElementById("wpc-plan-receipt");if(!p)return;var j=JSON.parse(p.textContent);j.rel=rt.rel;j.ff_to=rt.ff_to;p.textContent=JSON.stringify(j)}catch(e){}}'
            . 'if(d.readyState==="loading")d.addEventListener("DOMContentLoaded",function(){if(done)sync()});'
            . 'if(ms>0){var t=setTimeout(function(){f(1)},Math.max(0,ms-(w.performance&&performance.now?performance.now():0)));offs.push(function(){clearTimeout(t)})}'
            . 'function loaded(c){if(d.readyState==="complete")c();else w.addEventListener("load",c)}'
            . 'if(mode==="init_class"){var has=function(){return !!el&&(" "+(el.getAttribute("class")||"")+" ").replace(/[\t\n\f\r]/g," ").indexOf(" "+cls+" ")>-1};'
            . 'if(has())f();else if(el&&w.MutationObserver){var mo=new MutationObserver(function(){if(has())f()});mo.observe(el,{attributes:true,attributeFilter:["class"]});offs.push(function(){mo.disconnect()})}}'
            . 'else if(mode==="after_lcp"){var P=w.PerformanceObserver,ok=!!(P&&P.supportedEntryTypes&&P.supportedEntryTypes.indexOf("largest-contentful-paint")>-1),seen=0,'
            . 'paint=function(){(w.requestAnimationFrame||function(c){setTimeout(c,16)})(function(){f()})};'
            . 'if(ok){try{var o=new P(function(l){if(seen)return;var entries=l.getEntries(),hit=false,node=hero?d.querySelector(hero):null;for(var j=0;j<entries.length;j++){if(!hero||(node&&entries[j].element===node)){hit=true;break}}if(!hit)return;seen=1;o.disconnect();if(d.readyState!=="loading")paint();else d.addEventListener("DOMContentLoaded",paint)});'
            . 'o.observe({type:"largest-contentful-paint",buffered:true});offs.push(function(){o.disconnect()})}catch(e){ok=false}}'
            . 'loaded(function(){if(!ok)f();else if(!seen){var t2=setTimeout(function(){f()},3000);offs.push(function(){clearTimeout(t2)})}})}'
            . 'else if(mode==="after_load"){loaded(function(){if(w.requestIdleCallback)w.requestIdleCallback(function(){f()},{timeout:2000});else setTimeout(function(){f()},1)})}'
            . 'else if(mode==="on_interaction"){var ev=["pointerdown","keydown","touchstart","wheel","scroll"],op={capture:true,passive:true},go=function(){f()};'
            . 'for(var k=0;k<ev.length;k++)w.addEventListener(ev[k],go,op);offs.push(function(){for(var j=0;j<ev.length;j++)w.removeEventListener(ev[j],go,op)})}'
            . '})(window,document);';
        $attr = $nonce === '' ? '' : ' nonce="' . htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') . '"';
        return '<script data-wpc-p="' . $id . '"' . $attr . '>' . $js . '</script>';
    }

    public static function apply($html, $device, array $items, callable $refuse, callable $write)
    {
        $html = (string) $html;
        foreach ($items as $entry) {
            $id = (string) $entry['id'];
            $bound = self::$bound[$id] ?? null;
            if ($bound === null) { continue; }
            list($found, $unsure) = self::hits($html, $bound['spec']);
            if ($found === []) { $refuse($entry, $unsure ? 'ambiguous' : 'not_on_page'); continue; }
            if (count($found) > 1 || $unsure) { $refuse($entry, 'ambiguous'); continue; }
            $at = key($found);
            $head = self::AT === 'head_early' ? wps_ic_plan_verb_u7::headEarly($html) : wps_ic_plan_verb_u7::afterCrit($html);
            if ($head === null || $head >= $at) { $refuse($entry, 'unsupported', self::AT === 'head_early' ? 'no_head' : 'no_crit'); continue; }
            $close = strripos($html, '</body>');
            if ($close === false || $close < $at) { $refuse($entry, 'no_loader', 'emit'); continue; }
            $open = $found[$at]['open'];
            $html = wps_ic_plan_rules::edit($html, [
                $head => [0, $bound['style']],
                $at => [strlen($open), self::hold($open, $id)],
                $close => [0, self::script($id, $bound['spec'], $bound['nonce'])],
            ]);
            $write($id, ['attr' => 1, 'css' => 1, 'inline' => 1]);
        }
        return $html;
    }

    
    public static function refs(array $entry)
    {
        $bound = self::U3_REFERENCER ? (self::$bound[(string) $entry['id']] ?? null) : null;
        return $bound === null ? [] : [$bound['url']];
    }

    public static function finish()
    {
        self::$bound = [];
    }
}

<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/plan/verb_poster_after_lcp.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
class wps_ic_plan_verb_poster_after_lcp
{
    const MARK = 'data-wpc-plan-poster';
    const RATIO = 'data-wpc-plan-poster-ratio';

    public static function shape($item)
    {
        $url = $item->url ?? null;
        if (array_diff(array_keys(get_object_vars($item)), ['id', 'g', 'url'])
            || !is_string($url) || $url === '' || strlen($url) > 2048 || preg_match('~[\x00-\x20\x7f"\'<>\\\\]~', $url)
            || !wps_ic_plan_rules::address($url)) {
            return 'poster';
        }
        return ['url' => $url];
    }

    public static function bind($html, $device, array $entries, callable $refuse)
    {
        foreach ($entries as $entry) {
            $shape = self::shape($entry['item']);
            if (is_string($shape)) { $refuse($entry, 'invalid', $shape); }
        }
    }

    private static function text($raw)
    {
        return html_entity_decode((string) $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function lcp($device)
    {
        $heroes = $urls = [];
        $shared = wps_ic_plan_envelope::combined();
        foreach ($shared ? ['mobile', 'desktop'] : [$device] as $leg) {
            $record = wps_ic_atf_observation::measuredLcp($leg, true);
            $kind = $record['type'] ?? '';
            $selector = $record['sel'] ?? '';
            $observed = [];
            foreach (['painted_url', 'entry_url', 'url', 'net_url', 'src', 'poster', 'fetched_url', 'zone_url'] as $field) {
                if (is_string($record[$field] ?? null) && $record[$field] !== '') { $observed[] = $record[$field]; }
            }
            if (!in_array($kind, ['text', 'img', 'bg', 'video'], true)
                || ($kind === 'text' ? $selector === '' : ($observed === [] && $selector === ''))) { return [[], []]; }
            $media = !$shared ? '' : ($leg === 'mobile' ? wps_ic_image_preload_set::MEDIA_MOBILE : wps_ic_image_preload_set::MEDIA_DESKTOP);
            $heroes[] = ['q' => $selector, 'k' => $kind, 'urls' => $observed, 'm' => $media];
            if (!empty($record['stem']) && is_string($record['stem'])) { $observed[] = $record['stem']; }
            $urls = array_merge($urls, $observed);
        }
        return [$heroes, $urls];
    }

    private static function videoEdit(array $node)
    {
        $attrs = $node['attrs'];
        if ((!array_key_exists(wps_cdn_rewrite::OFFSCREEN_VIDEO_MARK, $attrs) && !isset($attrs['data-wpc-src']))
            || array_key_exists('src', $attrs) || array_key_exists(self::MARK, $attrs)) { return null; }
        $dimensions = [];
        foreach (['width', 'height'] as $dimension) {
            $dimensions[$dimension] = self::text($attrs[$dimension] ?? null);
            if (!preg_match('/^[1-9][0-9]{0,4}$/D', $dimensions[$dimension])) { return null; }
        }
        $tag = $node['open'];
        $edits = [];
        $counts = array_fill_keys(['poster', 'style', 'width', 'height'], 0);
        foreach (wps_rewriteLogic::tagAttributes($tag) as $attribute) {
            $name = strtolower($attribute['name']);
            if (isset($counts[$name]) && ++$counts[$name] > 1) { return null; }
            if ($name === 'poster') { $edits[$attribute['start']] = [strlen($attribute['name']), self::MARK]; }
        }
        if ($edits === []) { return null; }
        $style = preg_replace('~/\*.*?\*/~s', '', self::text($attrs['style'] ?? ''));
        if (!preg_match('/(?:^|;)\s*aspect-ratio\s*:/i', $style)) {
            $ratio = $dimensions['width'] . '/' . $dimensions['height'];
            $rule = 'aspect-ratio:auto ' . $ratio . ';';
            $marker = ' ' . self::RATIO . '="' . $ratio . '"';
            if (isset($attrs['style'])) {
                foreach (wps_rewriteLogic::tagAttributes($tag) as $attribute) {
                    if (strtolower($attribute['name']) !== 'style') { continue; }
                    if ($attribute['quote'] === '') {
                        $edits[$attribute['value_at']] = [strlen($attribute['raw']), '"' . $rule . ' ' . esc_attr(self::text($attribute['raw'])) . '"'];
                    } else {
                        $edits[$attribute['value_at']] = [0, $rule . ' '];
                    }
                }
            } elseif (!array_key_exists('style', $attrs)) {
                $marker .= ' style="' . $rule . '"';
            } else {
                return null;
            }
            $edits[strlen('<video')] = [0, $marker];
        }
        return [strlen($tag), wps_ic_plan_rules::edit($tag, $edits)];
    }

    public static function apply($html, $device, array $entries, callable $refuse, callable $write)
    {
        $nodes = wps_ic_plan_rules::tags($html, '*');
        $posters = [];
        $rules = new wps_ic_plan_rules([]);
        $rules->setDocumentBase($html);
        foreach ($nodes as $at => $node) {
            if ($node['name'] === 'video' && isset($node['attrs']['poster'])) {
                $posters[self::text($node['attrs']['poster'])][$at] = $node;
            }
        }
        [$heroes, $observed] = self::lcp($device);
        $folds = [];
        foreach (['mobile', 'desktop'] as $leg) {
            $folds[$leg] = [wps_ic_atf_observation::videoFold($leg, true), wps_ic_atf_observation::viewportHeight($leg, true)];
        }
        $canRun = !wps_cdn_rewrite::wpc_csp_blocks_inline_scripts($html) && !wps_cdn_rewrite::wpc_csp_blocks_inline_styles($html);
        $occupied = stripos($html, self::MARK) !== false || stripos($html, 'wpc-plan-poster-after-lcp') !== false;
        $headers = function_exists('wpc_header_lines') ? wpc_header_lines() : headers_list();
        $edits = [];
        foreach ($entries as $entry) {
            $url = $entry['item']->url;
            $matches = $posters[$url] ?? [];
            if ($matches === []) { $refuse($entry, 'not_on_page'); continue; }
            if ($heroes === []) { $refuse($entry, 'no_measure', 'lcp'); continue; }
            if (self::lcpPoster($url, $matches, $heroes, $observed)) { $refuse($entry, 'kept', 'lcp'); continue; }
            if (!$canRun) { $refuse($entry, 'no_loader', 'csp'); continue; }
            if ($occupied) { $refuse($entry, 'conflict'); continue; }
            $pending = [];
            foreach ($matches as $at => $node) {
                if (isset($edits[$at])) { $refuse($entry, 'conflict'); continue 2; }
                if (self::text($node['attrs'][wps_cdn_rewrite::OFFSCREEN_VIDEO_MODE] ?? '') === 'after-hero') {
                    $refuse($entry, 'kept', 'above_fold');
                    continue 2;
                }
                $edit = self::videoEdit($node);
                if ($edit === null) { $refuse($entry, 'kept', 'video_or_size'); continue 2; }
                $pending[$at] = $edit;
            }
            $stem = wps_rewriteLogic::wpc_image_stem($url);
            foreach ($folds as [$fold, $viewport]) {
                $top = $fold['posters'][$stem] ?? null;
                if ($top === null || $viewport === 0) { $refuse($entry, 'no_measure', 'poster_fold'); continue 2; }
                if ($top < $viewport) { $refuse($entry, 'kept', 'above_fold'); continue 2; }
            }
            $addresses = [];
            foreach (array_keys($matches) as $at) { $addresses[$rules->absoluteElementUrl($url, $at)] = true; }
            foreach ($headers as $header) {
                if (stripos($header, 'Link:') !== 0 || !preg_match_all('/<([^>]+)>/', $header, $links)) { continue; }
                foreach ($links[1] as $href) {
                    if ($href === $url || isset($addresses[wps_ic_plan_rules::absolute($href)])) {
                        $refuse($entry, 'kept', 'link_header');
                        continue 3;
                    }
                }
            }
            $hints = 0;
            foreach ($nodes as $at => $node) {
                if (isset($matches[$at])) { continue; }
                $attrs = $node['attrs'];
                $link = $node['name'] === 'link' && preg_match('/(?:^|\s)(?:preload|prefetch)(?:\s|$)/i', self::text($attrs['rel'] ?? null));
                $same = static function ($raw) use ($url, $addresses, $rules, $at) {
                    $value = self::text($raw);
                    return $value !== '' && ($value === $url || isset($addresses[$rules->absoluteElementUrl($value, $at)]));
                };
                if ($link && $same($attrs['href'] ?? null) && !isset($attrs['imagesrcset']) && !isset($attrs['data-wpc-lh'])) {
                    $pending[$at] = [strlen($node['open']), ''];
                    $hints++;
                    continue;
                }
                foreach (['href', 'src', 'poster'] as $attr) {
                    if (($attr !== 'href' || $node['name'] === 'link') && $same($attrs[$attr] ?? null)) {
                        $refuse($entry, 'kept', 'shared_url');
                        continue 3;
                    }
                }
                foreach (['srcset', 'imagesrcset'] as $attr) {
                    foreach (wpc_srcset_urls(self::text($attrs[$attr] ?? null)) as $candidate) {
                        if ($same($candidate)) { $refuse($entry, 'kept', 'shared_url'); continue 4; }
                    }
                }
                if (isset($attrs['style']) && strpos(self::text($attrs['style']), $url) !== false
                    || $node['name'] === 'style' && strpos($node['tag'], $url) !== false) {
                    $refuse($entry, 'kept', 'shared_url');
                    continue 2;
                }
            }
            $edits += $pending;
            $write($entry['id'], ['attr' => count($matches)] + ($hints ? ['link' => $hints] : []));
        }
        if ($edits === []) { return $html; }
        $script = wps_ic_js_delay_v3::wpc_hero_painted_tag($heroes, 0, false, [], [
            'id' => 'wpc-plan-poster-after-lcp', 'callback' => self::restore(),
        ]);
        return wpc_inject_before_body_close(wps_ic_plan_rules::edit($html, $edits), $script);
    }

    private static function lcpPoster($url, array $nodes, array $heroes, array $observed)
    {
        $address = wps_ic_plan_rules::address($url, true);
        $stem = wps_rewriteLogic::wpc_image_stem($url);
        foreach ($observed as $value) {
            if ($value === $url || ($address['path'] ?? '') === (wps_ic_plan_rules::address($value, true)['path'] ?? null)
                || ($stem !== '' && $stem === wps_rewriteLogic::wpc_image_stem($value))) { return true; }
        }
        foreach ($heroes as $hero) {
            foreach ($nodes as $node) {
                if ($hero['q'] !== '' && wps_ic_lazy_verdict::planSelectorMatches($node['open'], $hero['q'])) { return true; }
            }
            if ($hero['k'] === 'video' && !preg_match(wps_ic_plan_verb_cv_sections::SELECTOR, $hero['q'])) { return true; }
        }
        return false;
    }

    private static function restore()
    {
        return <<<'JS'
function(){
    var attr="data-wpc-plan-poster",ratioAttr=attr+"-ratio";
    document.querySelectorAll("video["+attr+"]").forEach(function(video){
        if(!video.hasAttribute("poster"))video.setAttribute("poster",video.getAttribute(attr));
        video.removeAttribute(attr);
        var ratio=video.getAttribute(ratioAttr);
        if(!ratio)return;
        var style=video.getAttribute("style")||"",rule="aspect-ratio:auto "+ratio+";";
        if(style.indexOf(rule)===0){
            var rest=style.slice(rule.length);
            if(rest)video.setAttribute("style",rest.replace(/^ /, ""));
            else video.removeAttribute("style");
        }else if(video.style.getPropertyValue("aspect-ratio").replace(/\s/g, "")==="auto"+ratio
            && !video.style.getPropertyPriority("aspect-ratio")){
            video.style.removeProperty("aspect-ratio");
        }
        video.removeAttribute(ratioAttr);
    });
}
JS;
    }
}

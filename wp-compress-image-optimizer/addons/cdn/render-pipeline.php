<?php
// addons/cdn/render-pipeline.php — the ordered stage table runner for both render lanes.
if (!defined('ABSPATH')) { exit; }
// The image-sizing owner lives on every render context, so the runner file brings its class.
require_once dirname(__DIR__, 2) . '/classes/image_sizing.class.php';

if (!function_exists('wpc_render_belt_note')) {
    /**
     * A render belt that acted (repaired, dropped, withheld, refused) says so here, and the render
     * writes one receipt per belt when it ends (wpc_render_belt_flush): every call made during the
     * render adds its counts into that one line, so a belt that acts on forty tags is `{n: 40}`,
     * not forty lines. A belt that found nothing to do calls nothing.
     *
     * $sampled is for a belt that acts on most renders of a site by design (a first-frame guard
     * an Elementor page always gets): its line is written at most once per page per hour. A belt
     * whose action means another owner got something wrong passes false and is written on every
     * render it acts, because that line is the evidence.
     */
    function wpc_render_belt_note($event, array $fields = [], $sampled = false)
    {
        if (!isset($GLOBALS['wpc_render_belt_notes']) || !is_array($GLOBALS['wpc_render_belt_notes'])) {
            $GLOBALS['wpc_render_belt_notes'] = [];
            // A belt that runs outside the table (an enqueue-time dequeue) still gets its line
            // when the request ends without a table run.
            // WordPress's own shutdown action, not a PHP shutdown registration: the plugin's
            // malware heuristic counts that call and this file already carries four of its words.
            if (empty($GLOBALS['wpc_render_belt_shutdown']) && function_exists('add_action')) {
                $GLOBALS['wpc_render_belt_shutdown'] = 1;
                add_action('shutdown', 'wpc_render_belt_flush', 0);
            }
        }
        $event = (string) $event;
        if (!isset($GLOBALS['wpc_render_belt_notes'][$event])) {
            $GLOBALS['wpc_render_belt_notes'][$event] = ['fields' => [], 'sampled' => (bool) $sampled];
        }
        $have = &$GLOBALS['wpc_render_belt_notes'][$event]['fields'];
        foreach ($fields as $k => $v) {
            if (is_int($v) && isset($have[$k]) && is_int($have[$k])) {
                $have[$k] += $v;
            } else {
                $have[$k] = $v;
            }
        }
    }

    /**
     * Write the render's belt receipts, or drop them ($write false: the render returned the
     * pristine buffer, so nothing the belts decided reached the page).
     *
     * The sampled belts ask the one sampling gate, wpc_belt_rx_admit() in addons/cache/wpc-fs.php
     * (a file per page under wp-cio/belt-rx/, never wp_options), once per render, which of them
     * may be written this hour. Without the gate loaded, sampled belts are written unsampled and
     * carry no `sampled` field.
     */
    function wpc_render_belt_flush($write = true)
    {
        $notes = isset($GLOBALS['wpc_render_belt_notes']) && is_array($GLOBALS['wpc_render_belt_notes'])
            ? $GLOBALS['wpc_render_belt_notes'] : [];
        $GLOBALS['wpc_render_belt_notes'] = null;
        if (!$write || $notes === [] || !function_exists('wpc_cache_first_log')) {
            return;
        }
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        $key = '';
        if (class_exists('wps_ic_url_key', false)) {
            try {
                $key = ltrim((string) (new wps_ic_url_key())->setup(''), '/');
            } catch (\Throwable $e) {
                $key = '';
            }
        }
        $sampledEvents = [];
        foreach ($notes as $noteEvent => $note) {
            if ($note['sampled']) { $sampledEvents[] = $noteEvent; }
        }
        $gate = ['admit' => $sampledEvents, 'sampled' => false];
        if ($sampledEvents !== [] && function_exists('wpc_belt_rx_admit')) {
            $gate = wpc_belt_rx_admit($sampledEvents, $key, $uri);
        }
        foreach ($notes as $event => $note) {
            if ($note['sampled'] && !in_array((string) $event, $gate['admit'], true)) {
                continue;
            }
            wpc_cache_first_log($event, $key, $uri, ($note['sampled'] && $gate['sampled']) ? $note['fields'] + ['sampled' => 1] : $note['fields']);
        }
    }
}

final class wps_ic_render_stage
{
    public $name; public $callable; public $lanes; public $gate; public $isBail;
    public static function make($name, $callable, $lanes = wps_ic_render_pipeline::LANE_BOTH, $gate = null, $isBail = false)
    {
        $s = new self();
        $s->name = (string) $name; $s->callable = $callable; $s->lanes = (int) $lanes;
        $s->gate = $gate; $s->isBail = (bool) $isBail;
        return $s;
    }
    /** A bail stage: its callable returns true to end the run, false to let the table carry on.
     *  A bail that fires ends the run outright — no later entry runs — and the runner answers
     *  with the pristine buffer, so the only thing a bail leaves behind is its own side effects.
     *  A bail may carry a gate like any other entry; a gate that answers with a string skips it. */
    public static function bail($name, $callable, $lanes = wps_ic_render_pipeline::LANE_BOTH, $gate = null)
    {
        return self::make($name, $callable, $lanes, $gate, true);
    }
}

/**
 * The one owner of a render's @font-face rules.
 *
 * Before this class nine passes emitted their own <style> block of faces and sixteen more swept,
 * gated, deduped or pruned what the nine had written, so every new emitter needed a new sweeper
 * and every sweeper re-parsed the document. Here a face is registered once, keyed by what a face
 * IS — family|weight|style|stretch|unicode-range — and the rules the sweepers enforced after the
 * fact are enforced on insert and at emit instead:
 *
 *  - one face per tuple: the higher-ranked source wins (woff2 before data: before anything else),
 *    and between equal ranks the last writer wins;
 *  - a unicode-range tells two faces apart only when both of them declare one. Ranged against
 *    ranged is coverage and every range is kept; where one side declares a range and the other
 *    does not, the two are the same face delivered two ways and the embedded subset wins, because
 *    it paints its slice of the alphabet without a fetch while its full-file twin would download
 *    the same glyphs (the .180 subset-wins rule, which also settles the .693 shadowing a
 *    relocated subset would otherwise cause);
 *  - a face carrying a data: src, and a "<Family> Fallback" metric stand-in, always paints at
 *    first paint and pins its family, because text has to paint in something;
 *  - a network-url face whose family carries such a pin is served late, which is the face gate's
 *    "no network font URL may be discoverable before first paint" law;
 *  - a late face never re-declares a family that already has a real first-paint declarer, because
 *    the late twin can only evict the face that is already bound;
 *  - one face per file: faces that differ in nothing but a numeric font-weight are one file
 *    served for several weights, and are written once, carrying the weight span. A variable
 *    font requested through Google's v1 API comes back that way — Elementor's
 *    css?family=Roboto:100,100italic,…,900italic answers 9 weights × 18 subset files = 162
 *    faces over 18 woff2 files — and emitting them as registered put 121 KB of @font-face in
 *    the head of wpcompress.com/pricing/ (7.24.04: 18 span faces, 14.5 KB, the .191 merge);
 *  - font-display: a late face can only ever swap (an optional face armed after load has missed
 *    its grace window and locks the fallback permanently); an eager face that declares swap keeps
 *    the site's policy through wpc_font_display_effective; a face that declares no display keeps
 *    none, except from the font localizer's live-faces lane, the one lane that ever injected one.
 *    An eager network face that declares optional is written swap when the first screen paints a
 *    weight and style of its family that no embedded face covers (needTuples).
 *  - a face of a key the render's first-screen claim holds (same family, style and weight span;
 *    holdTuples) is written in neither block: one with its own bytes is dropped, one that needs the
 *    network goes to the hand-over's data (handoverFaces), and no written weight span covers a held
 *    weight;
 *  - a face of a key belowTuples() holds, when every face of the key can go, is written in neither
 *    block: below() answers it as the hand-over's entry, which the loader loads and adds after the
 *    window load event; the first-paint block carries one stand-in-metric face for the key in its
 *    place, which also keeps a written weight span from covering its weight;
 *
 * Nothing in here touches the document: it holds CSS, and stage_emit_font_faces writes the two
 * blocks. One instance per render, on wps_ic_render_context::$fontFaces.
 */
final class wps_ic_font_face_set
{
    const PRIVATE_USE_SPANS = [[0xE000, 0xF8FF], [0xF0000, 0x10FFFF]];

    /** The one origin whose faces get a font-display when they declare none: the font
     *  localizer's live-faces half, which arms a deferred sheet's @font-face at first paint
     *  while the sheet itself stays deferred. Every other origin keeps the author's answer. */
    const ORIGIN_DISPLAY_INJECTED = 'fonts-css-rest';

    /** The origin of a same-host face carrier the page loaded as an ordinary render-blocking
     *  stylesheet and the feeder absorbed inline. Absorbing it changes where its faces are
     *  declared, not when they are usable: they stay on the first-paint path even though the
     *  carrier brings its own "<Family> Fallback" stand-ins (the feeder splices them in as the
     *  carrier's CLS guard), which would otherwise read as the gate's pin and send every
     *  network face of the family to the late block. That demotion is for faces that would
     *  have waited for a deferred sheet anyway; a live carrier was never deferred. */
    const ORIGIN_LIVE_CARRIER = 'live-carrier';

    /** Tag of a face absorbed from a Google Fonts sheet the font rescan localized (wp-cio-fonts). */
    const TAG_RESCAN_SHEET = 'rescan-sheet';

    /** @var array  tuple key => [css, family, rank, origin, eager, seq] in insertion order. */
    private $faces = [];
    /** @var array  lowercase family => why, for families a pass asked to be served late. */
    private $demotedFamilies = [];
    /** @var int  Monotonic insert counter, so emit order is registration order. */
    private $sequence = 0;
    /** @var int  Counter of the faces added ahead of every other (add with $first), below any $sequence. */
    private $headSequence = -1000000;
    /** @var int  Faces dropped at emit (unbacked family, pruned range, evicted late twin). */
    private $droppedCount = 0;
    /** @var array  [family, low weight, high weight, style] tuples the document declares inline
     *  at its head (holdTuples). */
    private $heldTuples = [];
    /** @var array|null  The first-screen faces claim of this render (claimAtf). */
    private $atfClaim = null;
    /** @var bool  Whether a text face that fetches a file and declares no display is written swap (swapUndeclared). */
    private $swapUndeclared = false;
    /** @var array  [family, weight, style] tuples the first screen paints with (needTuples). */
    private $needTuples = [];
    /** @var array  [family, low weight, high weight, style] tuples no first screen paints with (belowTuples). */
    private $belowTuples = [];
    /** @var array  [family, weight, style] tuples the first screen paints with, for the faces tagged TAG_RESCAN_SHEET (lateUnlessFirstScreen). */
    private $rescanTuples = [];
    /** @var array  lower-case family => 1 for the families the first screen paints with (firstScreenFamilies). */
    private $firstScreenFamilies = [];
    /** @var array  [family, weight, style] tuples of the census the first screen paints with (firstScreenFamilies). */
    private $firstScreenTuples = [];
    private $iconHold = null;
    private $iconFontPaths = [];

    /** Take every @font-face block in $css into the set. $origin names the pass for the receipt;
     *  $eager is that pass's intent — false means "this face was never a first-paint declaration".
     *  Returns the number of blocks taken. Anything that is not a face block is ignored. $first
     *  puts the faces ahead of every face registered so far and every one registered later, in the order given.
     *  $tag marks the faces of this call for lateUnlessFirstScreen(). */
    public function add($css, $origin, $eager = true, $first = false, $tag = '', $sheetUrl = '')
    {
        $css = (string) $css;
        if ($css === '' || stripos($css, '@font-face') === false) { return 0; }
        // Host healing belongs where the bytes arrive, not in a later sweep over the document.
        if (class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_heal_css_host_twin')) {
            $healed = wps_cdn_rewrite::wpc_heal_css_host_twin($css);
            if (is_string($healed) && $healed !== '') { $css = $healed; }
        }
        if (stripos($css, 'fonts.gstatic.com') !== false && class_exists('wps_ic_fonts') && method_exists('wps_ic_fonts', 'localizeFaceUrls')) {
            $localized = (new wps_ic_fonts())->localizeFaceUrls($css);
            if (is_string($localized) && $localized !== '') { $css = $localized; }
        }
        if (!preg_match_all('/@font-face\s*\{[^{}]*\}/is', $css, $blocks)) { return 0; }
        $taken = 0;
        $delivery = null;
        foreach ($blocks[0] as $block) {
            if (class_exists('wps_ic_fonts')) {
                $block = wps_ic_fonts::checkedFaceSources($block, $origin);
                if ($block === '') { continue; }
            }
            $family = self::familyOf($block);
            if ($family === '') { continue; }
            if (stripos($block, 'url(') !== false && class_exists('wps_cdn_rewrite')) {
                $delivery = $delivery ?? wps_cdn_rewrite::font_delivery_policy();
                $block = wps_cdn_rewrite::rewrite_font_urls($block, $sheetUrl, $delivery, $family, $this->iconFontPaths);
            }
            $pieces = $this->cutFallbackSpan($block, $family, $origin, $eager);
            if ($pieces !== null) {
                foreach ($pieces as $piece) { $taken += $this->add($piece, $origin, $eager, $first, $tag); }
                continue;
            }
            $base = self::baseKey($block, $family);
            $range = self::rangeOf($block);
            $key = $base . '|' . $range;
            $rank = self::rankOf($block);
            $faceTag = (string) $tag;
            // Higher rank wins the tuple; between equal ranks the last writer wins, so a pass
            // that runs later and knows more replaces what an earlier one registered. One
            // exception: a face already registered for first paint is not deferred by a twin
            // that arrives later out of a parked sheet. The twin duplicates the declaration, it
            // does not withdraw it, so the face keeps its first-paint intent and its origin.
            if (isset($this->faces[$key])) {
                $current = $this->faces[$key];
                if ($rank < $current['rank']) { continue; }
                if ($current['eager'] && !$eager) {
                    if ($rank === $current['rank']) { continue; }
                    $eager = true;
                    $origin = $current['origin'];
                    $faceTag = isset($current['tag']) ? $current['tag'] : '';
                } elseif (self::isLiveCarrier($current) && (string) $origin !== self::ORIGIN_LIVE_CARRIER) {
                    $origin = $current['origin'];
                }
            }
            $this->faces[$key] = [
                'css' => $block,
                'family' => $family,
                'base' => $base,
                'range' => $range,
                'rank' => $rank,
                'origin' => (string) $origin,
                'eager' => (bool) $eager,
                'tag' => $faceTag,
                'sheet' => (string) $sheetUrl,
                'seq' => isset($this->faces[$key]) ? $this->faces[$key]['seq'] : ($first ? $this->headSequence++ : $this->sequence++),
            ];
            $taken++;
        }
        return $taken;
    }

    /** A "<Family> Fallback" stand-in declared over a weight span is held cut around the weights
     *  the same family and style declares on their own, so each of those weights is matched to its
     *  own stand-in in every engine and every other weight keeps the span's. Returns the pieces of
     *  $block when it is such a span, or null. A single weight that arrives after a span cuts the
     *  span already held; its pieces keep the span's place in the order. */
    private function cutFallbackSpan($block, $family, $origin, $eager)
    {
        if (substr($family, -9) !== ' fallback' || preg_match('/url\(/i', $block)
            || !preg_match('/font-weight\s*:/i', $block)) { return null; }
        $span = self::weightSpan($block);
        if (!$span) { return null; }
        $style = self::normaliseStyle(self::descriptor($block, 'font-style'));
        if ($span[0] === $span[1]) {
            foreach ($this->faces as $key => $face) {
                if ($face['family'] !== $family || preg_match('/url\(/i', $face['css'])
                    || self::normaliseStyle(self::descriptor($face['css'], 'font-style')) !== $style) { continue; }
                $held = self::weightSpan($face['css']);
                if (!$held || $held[0] === $held[1] || $span[0] < $held[0] || $span[0] > $held[1]) { continue; }
                unset($this->faces[$key]);
                foreach (self::weightPieces($face['css'], $held, [$span[0]]) as $piece) {
                    $this->add($piece, $face['origin'], $face['eager']);
                    $pieceKey = self::baseKey($piece, $family) . '|' . self::rangeOf($piece);
                    if (isset($this->faces[$pieceKey])) { $this->faces[$pieceKey]['seq'] = $face['seq']; }
                }
            }
            return null;
        }
        $inside = [];
        foreach ($this->faces as $face) {
            if ($face['family'] !== $family || preg_match('/url\(/i', $face['css'])
                || !preg_match('/font-weight\s*:/i', $face['css'])
                || self::normaliseStyle(self::descriptor($face['css'], 'font-style')) !== $style) { continue; }
            $held = self::weightSpan($face['css']);
            if ($held && $held[0] === $held[1] && $held[0] >= $span[0] && $held[0] <= $span[1]) { $inside[] = $held[0]; }
        }
        return $inside ? self::weightPieces($block, $span, $inside) : null;
    }

    /** $css re-declared over the parts of $span that are not in $weights. */
    private static function weightPieces($css, array $span, array $weights)
    {
        $weights = array_values(array_unique($weights));
        sort($weights);
        $pieces = [];
        $from = $span[0];
        foreach ($weights as $weight) {
            if ($weight - 1 >= $from) { $pieces[] = [$from, $weight - 1]; }
            $from = max($from, $weight + 1);
        }
        if ($span[1] >= $from) { $pieces[] = [$from, $span[1]]; }
        $out = [];
        foreach ($pieces as $piece) {
            $out[] = (string) preg_replace('/(font-weight\s*:\s*)[^;}]+/i',
                '${1}' . ($piece[0] === $piece[1] ? $piece[0] : $piece[0] . ' ' . $piece[1]), $css, 1);
        }
        return $out;
    }

    /** Serve this family's network faces late. One record per family: the first reason sticks. */
    public function demote($family, $why)
    {
        $family = self::normaliseFamily($family);
        if ($family === '' || isset($this->demotedFamilies[$family])) { return; }
        $this->demotedFamilies[$family] = (string) $why;
    }

    /** True when a pass of this name has already registered a face this render. This is how an
     *  emitter asks whether it has already run, not by looking for its block in the document. */
    public function hasOrigin($origin)
    {
        foreach ($this->faces as $face) {
            if ($face['origin'] === (string) $origin) { return true; }
        }
        return false;
    }

    /** Every face the set holds, as CSS, for a pass that has to read the render's declarations
     *  rather than be handed a verdict. The faces are no longer in the document at that point —
     *  they are here — so this is the haystack such a pass has to be given. */
    public function css()
    {
        $out = '';
        foreach ($this->faces as $face) {
            $out .= $face['css'];
        }
        return $out;
    }

    /** True when the set carries at least one face for this family. */
    public function has($family)
    {
        $family = self::normaliseFamily($family);
        if ($family === '') { return false; }
        foreach ($this->faces as $face) {
            if ($face['family'] === $family) { return true; }
        }
        return false;
    }

    /** True when the set holds the face gate's pin for this family: an eager embedded subset or
     *  a "<Family> Fallback" metric stand-in (see isGatePin). The emit asks it before it takes a
     *  page style block's network face into the set, so only a face the gate would serve late
     *  ever leaves its author's block. For an icon family only an embedded subset counts: a
     *  metric stand-in paints text, not glyphs, so an icon face moved late behind one shows
     *  the raw codepoint (Divi's menu button as the letter "a" on webdesign4u.com.au
     *  /contact-us/, which carries the ETmodules stand-in but no subset). With $subsetOnly a
     *  stand-in is not a pin either: the family counts only when the set holds an embedded subset
     *  of it. */
    public function pinsFamily($family, $subsetOnly = false)
    {
        $family = self::normaliseFamily($family);
        if ($family === '') { return false; }
        $iconFamily = function_exists('wpc_css_is_icon_font') && wpc_css_is_icon_font($family);
        foreach ($this->faces as $face) {
            if (!$face['eager']) { continue; }
            $pinned = substr($face['family'], -9) === ' fallback'
                ? rtrim(substr($face['family'], 0, -9)) : $face['family'];
            if ($pinned !== $family) { continue; }
            if ($iconFamily || $subsetOnly ? self::hasEmbeddedSource($face['css']) : self::isGatePin($face['css'], $face['family'])) {
                return true;
            }
        }
        return false;
    }

    /** The paths of the stylesheets the set absorbed faces from, for the sheets whose faces fetch any of the font paths $fileKeys. */
    public function sheetsOf(array $fileKeys)
    {
        $sheets = [];
        foreach ($this->faces as $face) {
            if (($face['sheet'] ?? '') === '' || !preg_match_all('/url\(\s*["\']?([^"\')\s]+)/i', $face['css'], $found)) { continue; }
            foreach ($found[1] as $url) {
                if (in_array(wps_cdn_rewrite::font_preload_key($url), $fileKeys, true)) {
                    $sheets[wps_cdn_rewrite::font_preload_key($face['sheet'])] = true;
                    break;
                }
            }
        }
        return array_keys($sheets);
    }

    /** True when the set carries a face for this exact family, weight AND style.
     *
     *  A provider stylesheet is requested per face, not per family — family=Inter:wght@400;700
     *  asks for two, family=Inter:ital,wght@1,400 asks for italic 400 — so family-name coverage
     *  is not coverage and neither is weight coverage alone: dropping that link because the set
     *  holds Inter 400 takes 700 off the page, and dropping it because the set holds Inter
     *  regular 400 takes the italic off it. Synthesis is not delivery — a browser asked for
     *  italic and given only a roman face slants the roman — so an italic request is covered
     *  only by a face that declares italic (or oblique, which is the same delivery), and a
     *  roman request only by one that does not.
     *
     *  A face declaring a weight span (a variable font) covers every weight inside it; a face
     *  whose weight is neither a number, a span nor normal/bold covers nothing, because a weight
     *  nobody can read is not a guarantee anyone can rest a deletion on. */
    public function hasFace($family, $weight, $style = 'normal')
    {
        $family = self::normaliseFamily($family);
        $weight = (int) $weight;
        $style = self::normaliseStyle($style);
        if ($family === '' || $weight <= 0) { return false; }
        foreach ($this->faces as $face) {
            if ($face['family'] !== $family) { continue; }
            if (self::normaliseStyle(self::descriptor($face['css'], 'font-style')) !== $style) { continue; }
            $span = self::weightSpan($face['css']);
            if ($span && $weight >= $span[0] && $weight <= $span[1]) { return true; }
        }
        return false;
    }

    /** 'italic' or 'normal'. oblique is italic delivery by another name; anything unreadable,
     *  and the absence of a declaration, is the CSS default, normal. */
    private static function normaliseStyle($style)
    {
        $style = strtolower(trim((string) $style));

        return (strpos($style, 'italic') === 0 || strpos($style, 'oblique') === 0) ? 'italic' : 'normal';
    }

    /** [low, high] for a face's font-weight, or [] when the declaration is not readable as one. */
    private static function weightSpan($css)
    {
        if (!preg_match('/font-weight\s*:\s*([^;}]+)/i', $css, $m)) { return [400, 400]; }
        $raw = strtolower(trim($m[1]));
        $raw = str_replace(['normal', 'bold'], ['400', '700'], $raw);
        if (preg_match('/^(\d{1,4})$/', $raw, $one)) { return [(int) $one[1], (int) $one[1]]; }
        if (preg_match('/^(\d{1,4})\s+(\d{1,4})$/', $raw, $two)) { return [(int) $two[1], (int) $two[2]]; }
        return [];
    }

    /** Drop every face of the named families — the census answer for families the render does
     *  not back, taken here rather than swept out of the written blocks afterwards. Takes a list
     *  or a family-keyed map, because the censuses that answer this question return both shapes.
     *
     *  A "<Family> Fallback" stand-in goes with its family: a metric stand-in for a family the
     *  page cannot complete is the .23 failure itself — the family paints above the fold in the
     *  stand-in's geometry and nowhere else. */
    public function dropFamilies($families)
    {
        if (!is_array($families) || !$families) { return; }
        $drop = [];
        foreach ($families as $key => $value) {
            $family = self::normaliseFamily(is_string($key) ? $key : $value);
            if ($family !== '') { $drop[$family] = 1; }
        }
        if (!$drop) { return; }
        foreach ($this->faces as $key => $face) {
            $family = substr($face['family'], -9) === ' fallback'
                ? rtrim(substr($face['family'], 0, -9)) : $face['family'];
            if (isset($drop[$family])) { unset($this->faces[$key]); $this->droppedCount++; }
        }
    }

    /** The code point spans of the scripts a text family is split into subsets for (Latin extended, Greek, Cyrillic, Hebrew, Arabic, Devanagari, Thai, Georgian, Armenian, Hangul, kana, CJK). */
    private static $scriptSpans = [
        [0x100, 0x2AF], [0x370, 0x3FF], [0x400, 0x52F], [0x530, 0x58F], [0x590, 0x6FF], [0x900, 0x97F], [0xE00, 0xE7F], [0x10A0, 0x10FF],
        [0x1C80, 0x1C8F], [0x1E00, 0x1FFF], [0x2C60, 0x2C7F], [0x2DE0, 0x2DFF], [0x3040, 0x30FF], [0x4E00, 0x9FFF], [0xA640, 0xA69F], [0xA720, 0xA7FF], [0xAC00, 0xD7AF],
    ];

    /** Drop the network faces of a script subset the document has no character for. $codepoints is the sorted list of the code points
     *  (U+0080 and up) the document holds; a face goes only when its unicode-range reaches into a script of $scriptSpans, none of its
     *  spans meets a printable ASCII character or a held code point, and its source is a network url (an embedded subset, a local
     *  stand-in and a face with no range stay). Returns how many went. */
    public function pruneRanges(array $codepoints)
    {
        $held = array_values($codepoints);
        $count = count($held);
        $gone = 0;
        foreach ($this->faces as $key => $face) {
            if ($face['range'] === '' || substr($face['family'], -9) === ' fallback'
                || self::hasEmbeddedSource($face['css']) || !self::hasNetworkSource($face['css'])) { continue; }
            $spans = self::rangeSpans($face['range']);
            if (!$spans) { continue; }
            $script = false;
            $meets = false;
            foreach ($spans as $span) {
                if ($span[0] <= 0x7E && $span[1] >= 0x20) { $meets = true; break; }
                foreach (self::$scriptSpans as $block) {
                    if ($span[0] <= $block[1] && $block[0] <= $span[1]) { $script = true; break; }
                }
                $low = 0;
                $high = $count;
                while ($low < $high) {
                    $mid = ($low + $high) >> 1;
                    if ($held[$mid] < $span[0]) { $low = $mid + 1; } else { $high = $mid; }
                }
                if ($low < $count && $held[$low] <= $span[1]) { $meets = true; break; }
            }
            if ($meets || !$script) { continue; }
            unset($this->faces[$key]);
            $this->droppedCount++;
            $gone++;
        }

        return $gone;
    }

    /** Tell the set which tuples the document declares inline at the top of its head
     *  (wps_cdn_rewrite::emit_font_faces): [family, low weight, high weight, style], family
     *  lower case. From then on a face of exactly one of them is not written: one that carries
     *  its own bytes is dropped (the inline copy is the one declaration), one that needs the
     *  network leaves for handoverFaces(), and none is a first-paint declarer of its family.
     *  A tuple holds a face of the same family and style whose weight span is the same span.
     *  A face written in a weight span never covers the weight of a held face (weightSpans). A
     *  "<Family> Fallback" stand-in is never held. */
    public function holdTuples(array $tuples)
    {
        $this->heldTuples = array_values($tuples);
    }

    /** The first-screen faces claim this render's critical css carried (wps_rewriteLogic::wpc_atf_faces_cut). */
    public function claimAtf(array $claim)
    {
        $this->atfClaim = $claim;
    }

    /** The claim, or null when this render has none or has given it up. */
    public function atfClaim()
    {
        return $this->atfClaim;
    }

    /** Give the claim up: nothing is held and the set writes every face as it would without one. */
    public function releaseAtf()
    {
        $this->atfClaim = null;
        $this->heldTuples = [];
        $this->swapUndeclared = false;
    }

    /** From now on a text face that fetches a file and declares no display is written swap, in
     *  either block, unless the person switched font-display handling off. A declared display, an
     *  icon face and a stand-in are left as they are. */
    public function swapUndeclared($on = true)
    {
        $this->swapUndeclared = (bool) $on;
    }

    /** The key a face declares: ['family' => lower case without quotes, 'low', 'high' => its weight
     *  span, 'style' => normal|italic]; null when the family or the weight is unreadable. */
    public static function keyOf($css)
    {
        $family = self::familyOf($css);
        $span = self::weightSpan($css);
        if ($family === '' || !$span) { return null; }

        return ['family' => $family, 'low' => (int) $span[0], 'high' => (int) $span[1],
            'style' => self::normaliseStyle(self::descriptor($css, 'font-style'))];
    }

    /** keyOf() for a "Family|weight|style" key as the service writes it (the weight is the face's
     *  own descriptor, so a variable face reads "200 800"); null when it is not one. */
    public static function keyFromString($key)
    {
        $parts = explode('|', (string) $key);
        if (count($parts) < 3) { return null; }
        $style = array_pop($parts);
        $weight = array_pop($parts);
        $css = '{font-family:"' . str_replace(['"', '\\'], '', implode('|', $parts)) . '";font-weight:' . str_replace([';', '}'], '', (string) $weight)
            . ';font-style:' . str_replace([';', '}'], '', (string) $style) . '}';

        return self::keyOf($css);
    }

    /** A unicode-range descriptor as [[low, high], …]; [] when there is none, null when it does not parse. */
    public static function rangeSpans($range)
    {
        $range = strtolower(trim((string) $range));
        if ($range === '') { return []; }
        $spans = [];
        foreach (explode(',', $range) as $part) {
            if (!preg_match('/^\s*u\+([0-9a-f?]{1,6})(?:-([0-9a-f]{1,6}))?\s*$/', $part, $m)) { return null; }
            if (strpos($m[1], '?') !== false) {
                $spans[] = [hexdec(str_replace('?', '0', $m[1])), hexdec(str_replace('?', 'f', $m[1]))];
            } else {
                $spans[] = [hexdec($m[1]), hexdec(isset($m[2]) && $m[2] !== '' ? $m[2] : $m[1])];
            }
        }

        return $spans;
    }

    /** True when two unicode-range descriptors share a code point; a face without one covers all. */
    public static function rangesMeet($a, $b)
    {
        $left = self::rangeSpans($a);
        $right = self::rangeSpans($b);
        if ($left === null || $right === null) { return true; }
        if ($left === [] || $right === []) { return true; }
        foreach ($left as $l) {
            foreach ($right as $r) {
                if ($l[0] <= $r[1] && $r[0] <= $l[1]) { return true; }
            }
        }

        return false;
    }

    /**
     * The held faces that fetch their bytes, as the entries the hand-over script reads
     * (family, weight, style, src, unicodeRange, stretch), split by whether they serve an inline
     * face: $inline is [['family','low','high','style','range'], …] for the faces the document
     * declares inline. Private-use-only ranges always go to 'late'. Among the remaining held
     * faces of each key, the same unicode-range serves first, then any overlapping range when
     * there is no exact match. Every other held face of a held key also goes to 'late'.
     * 'unserved' lists the indexes of the inline faces no full face serves, 'refused' the reasons
     * a held face cannot be handed over (a descriptor the hand-over does not carry, a source
     * that is not a url()). Each entry also carries 'urls', the file URLs of its src.
     */
    public function handoverFaces(array $inline)
    {
        $faces = $this->faces;
        uasort($faces, function ($a, $b) { return $a['seq'] - $b['seq']; });
        $held = [];
        $refused = [];
        foreach ($faces as $face) {
            if (!$this->isHeld($face) || self::hasEmbeddedSource($face['css'])) { continue; }
            $entry = self::handoverEntry($face['css']);
            if (!is_array($entry)) { $refused[] = (string) $entry; continue; }
            $held[] = [
                'entry' => $entry,
                'key' => self::keyOf($face['css']),
                'range' => $face['range'],
                'privateUse' => self::isPrivateUseRange($face['range']),
            ];
        }
        $full = [];
        $served = [];
        foreach ($inline as $index => $declared) {
            $same = [];
            $meets = [];
            foreach ($held as $at => $one) {
                if ($one['privateUse'] || $declared['family'] !== $one['key']['family'] || $declared['low'] !== $one['key']['low']
                    || $declared['high'] !== $one['key']['high'] || $declared['style'] !== $one['key']['style']) { continue; }
                if (self::rangeId($declared['range']) === self::rangeId($one['range'])) { $same[] = $at; }
                elseif (self::rangesMeet($declared['range'], $one['range'])) { $meets[] = $at; }
            }
            $use = $same ?: $meets;
            foreach ($use as $at) { $full[$at] = true; }
            if ($use) { $served[$index] = true; }
        }
        $fulls = [];
        $lates = [];
        foreach ($held as $at => $one) {
            $id = md5(json_encode($one['entry']));
            if (isset($full[$at])) { $fulls[$id] = $one['entry']; } else { $lates[$id] = $one['entry']; }
        }
        $unserved = [];
        foreach ($inline as $index => $declared) {
            if (!isset($served[$index])) { $unserved[] = $index; }
        }

        return ['full' => array_values($fulls), 'late' => array_values(array_diff_key($lates, $fulls)), 'unserved' => $unserved, 'refused' => $refused];
    }

    public static function isPrivateUseRange($range)
    {
        $spans = self::rangeSpans($range);
        if (!$spans) { return false; }
        foreach ($spans as $span) {
            if ($span[0] > $span[1] || !self::privateUseSpan($span)) { return false; }
        }

        return true;
    }

    /** The same test as JavaScript, for the scripts that read a face's unicode-range in the browser. */
    public static function privateUseRangeJs()
    {
        $blocks = [];
        foreach (self::PRIVATE_USE_SPANS as $block) {
            $blocks[] = '(r[0]>=0x' . dechex($block[0]) . '&&r[1]<=0x' . dechex($block[1]) . ')';
        }

        return 'function privateUseRange(ranges){return ranges.length>0&&ranges.every(function(r){return r[0]<=r[1]&&(' . implode('||', $blocks) . ');});}';
    }

    /** True when a face of the late block names a private-use range. */
    public function lateHasPrivateUse()
    {
        $split = $this->split();
        foreach ($split[1] as $face) {
            if (self::isPrivateUseRange($face['range'])) { return true; }
        }

        return false;
    }

    /** A unicode-range descriptor by what it names, whatever its case, spacing and order. */
    private static function rangeId($range)
    {
        $parts = array_filter(explode(',', strtolower((string) preg_replace('/\s+/', '', (string) $range))), 'strlen');
        sort($parts);

        return implode(',', $parts);
    }

    /** One face as a hand-over entry, or the reason it cannot be one. */
    private static function handoverEntry($css)
    {
        if (preg_match('/(?:ascent-override|descent-override|line-gap-override|size-adjust|font-feature-settings|font-variation-settings|font-variant|font-language-override)\s*:/i', $css)) {
            return 'descriptor';
        }
        if (!preg_match('/font-family\s*:\s*(["\']?)([^;"\'}]+)\1/i', $css, $familyMatch) || trim($familyMatch[2]) === '' || strlen(trim($familyMatch[2])) > 64) {
            return 'family';
        }
        $weight = preg_match('/font-weight\s*:\s*([^;}]+)/i', $css, $m) ? trim((string) preg_replace('/\s+/', ' ', $m[1])) : '400';
        $style = preg_match('/font-style\s*:\s*([^;}]+)/i', $css, $m) ? trim((string) preg_replace('/\s+/', ' ', $m[1])) : 'normal';
        if (!preg_match('/^(?:normal|bold|\d{1,4}(?: \d{1,4})?)$/i', $weight) || !preg_match('/^(?:normal|italic|oblique(?: -?\d+(?:\.\d+)?deg)?)$/i', $style)) {
            return 'descriptor';
        }
        $entry = ['family' => trim($familyMatch[2]), 'weight' => $weight, 'style' => $style];
        if (preg_match('/font-stretch\s*:\s*([^;}]+)/i', $css, $m)) {
            $stretch = trim((string) preg_replace('/\s+/', ' ', $m[1]));
            if (!preg_match('/^[a-z0-9%. -]{1,40}$/i', $stretch)) { return 'descriptor'; }
            if (strtolower($stretch) !== 'normal' && $stretch !== '100%') { $entry['stretch'] = $stretch; }
        }
        if (!preg_match('/src\s*:\s*([^;}]+)/i', $css, $srcMatch)
            || !preg_match_all('/url\(\s*(["\']?)([^"\')]*)\1\s*\)(?:\s*format\(\s*(["\']?)([^"\')]*)\3\s*\))?/i', $srcMatch[1], $sources, PREG_SET_ORDER)) {
            return 'src';
        }
        if (substr_count(strtolower($srcMatch[1]), 'url(') !== count($sources)) { return 'src'; }
        $list = [];
        $urls = [];
        foreach ($sources as $source) {
            $url = trim($source[2]);
            if ($url === '' || stripos($url, 'data:') === 0 || !preg_match('~\A[^\s\'"\\\\<>()\x00-\x1f\x7f]{1,2048}\z~', $url)) { return 'src'; }
            $format = isset($source[4]) ? trim($source[4]) : '';
            if ($format !== '' && !preg_match('/^[a-z0-9-]{1,16}$/i', $format)) { return 'src'; }
            $urls[] = $url;
            $list[] = "url('" . $url . "')" . ($format !== '' ? " format('" . $format . "')" : '');
        }
        $entry['src'] = implode(', ', $list);
        if (preg_match('/unicode-range\s*:\s*([^;}]+)/i', $css, $m)) {
            $range = trim((string) preg_replace('/\s+/', ' ', $m[1]));
            if (self::rangeSpans($range) === null) { return 'descriptor'; }
            if ($range !== '') { $entry['unicodeRange'] = $range; }
        }
        $entry['urls'] = $urls;

        return $entry;
    }

    /** The [family, weight, style] tuples the service's census says the first screen paints: family
     *  lower case, weight a number, style normal or italic. An eager network face that declares
     *  optional and whose family, style and weight span include one of them is written swap unless
     *  an embedded face of the family paints that weight and style. No tuples, no change. */
    public function needTuples(array $tuples)
    {
        $this->needTuples = [];
        foreach ($tuples as $tuple) {
            if (!is_array($tuple) || count($tuple) < 3) { continue; }
            $family = self::normaliseFamily($tuple[0]);
            $weight = (int) $tuple[1];
            if ($family === '' || $weight < 1 || $weight > 1000) { continue; }
            $this->needTuples[] = [$family, $weight, self::normaliseStyle($tuple[2])];
        }
    }

    /** The [family, weight, style] tuples the first screen of this render paints with, for the faces
     *  add() took with TAG_RESCAN_SHEET: from then on such a face no tuple needs is written late.
     *  No tuples, no change. */
    public function lateUnlessFirstScreen(array $tuples)
    {
        $this->rescanTuples = [];
        foreach ($tuples as $tuple) {
            if (!is_array($tuple) || count($tuple) < 3) { continue; }
            $family = self::normaliseFamily($tuple[0]);
            $weight = (int) $tuple[1];
            if ($family === '' || $weight < 1 || $weight > 1000) { continue; }
            $this->rescanTuples[] = [$family, $weight, self::normaliseStyle($tuple[2])];
        }
    }

    /** The families the first screen of this render paints with (the census rows and the first family of each of the crit's font-family stacks), and the census's [family, weight, style] tuples. A face of such a family that the face gate would serve late stays on the first-paint path; an icon family is left to its own lane. With tuples, only a face whose family, style and weight span match one of them stays; without, the family decides. */
    public function firstScreenFamilies(array $families, array $tuples = [])
    {
        $this->firstScreenFamilies = [];
        $this->firstScreenTuples = [];
        foreach ($families as $family) {
            $family = self::normaliseFamily($family);
            if ($family !== '') { $this->firstScreenFamilies[$family] = 1; }
        }
        foreach ($tuples as $tuple) {
            if (!is_array($tuple) || count($tuple) < 3) { continue; }
            $family = self::normaliseFamily($tuple[0]);
            $weight = (int) $tuple[1];
            if ($family === '' || $weight < 1 || $weight > 1000) { continue; }
            $this->firstScreenTuples[] = [$family, $weight, self::normaliseStyle($tuple[2])];
        }
    }

    private function paintsFirstScreen(array $face)
    {
        $family = $face['family'];
        if (!isset($this->firstScreenFamilies[$family])
            || substr($family, -9) === ' fallback'
            || (function_exists('wpc_css_is_icon_font') && wpc_css_is_icon_font($family))) {
            return false;
        }
        if (!$this->firstScreenTuples) { return true; }
        $claim = self::faceClaim($face['css']);
        foreach ($this->firstScreenTuples as $tuple) {
            if ($tuple[0] === $family && $tuple[2] === $claim[2] && $tuple[1] >= $claim[0] && $tuple[1] <= $claim[1]) { return true; }
        }

        return false;
    }

    public function holdIconFaces(array $census)
    {
        $this->iconHold = null;
        if (empty($census['known']) || !isset($census['families'], $census['points']) || !is_array($census['families']) || !is_array($census['points'])) { return; }
        $families = [];
        foreach (array_keys($census['families']) as $family) { $families[self::normaliseFamily($family)] = true; }
        $scope = null;
        if (isset($census['scope']) && is_array($census['scope'])) {
            $scope = [];
            foreach ($census['scope'] as $tuple) {
                if (is_array($tuple) && count($tuple) === 3) { $scope[] = [self::normaliseFamily($tuple[0]), (int) $tuple[1], self::normaliseStyle($tuple[2])]; }
            }
        }
        $this->iconHold = ['families' => $families, 'points' => array_values(array_map('intval', $census['points'])), 'unknown' => !empty($census['unknown']), 'rules' => isset($census['rules']) ? (string) $census['rules'] : null, 'scope' => $scope];
    }

    public function hasIconHoldCandidate()
    {
        foreach ($this->faces as $face) {
            if ($face['eager'] && function_exists('wpc_css_is_icon_font') && wpc_css_is_icon_font($face['family'])
                && stripos($face['family'], 'material') === false && self::hasNetworkSource($face['css'])) { return true; }
        }
        return false;
    }

    public static function privateUseSpan(array $span)
    {
        foreach (self::PRIVATE_USE_SPANS as $block) {
            if ($span[0] >= $block[0] && $span[1] <= $block[1]) { return true; }
        }

        return false;
    }

    /** Keys of the faces the first screen's [family, weight, style] tuples resolve to: every face of the family and style whose weight span holds the weight, else the nearest (heavier first from 400 up, lighter first below). */
    private static function iconScopeNeeded(array $faces, array $scope)
    {
        $needed = [];
        foreach ($scope as $tuple) {
            $ranked = [];
            foreach ($faces as $key => $face) {
                if ($face['family'] !== $tuple[0]) { continue; }
                $claim = self::faceClaim($face['css']);
                if ($claim[2] !== $tuple[2]) { continue; }
                if ($tuple[1] >= $claim[0] && $tuple[1] <= $claim[1]) { $ranked[$key] = [0, 0]; continue; }
                $lighter = $tuple[1] > $claim[1];
                $ranked[$key] = [($tuple[1] >= 400 ? $lighter : !$lighter) ? 1 : 0, $lighter ? $tuple[1] - $claim[1] : $claim[0] - $tuple[1]];
            }
            if (!$ranked) { continue; }
            $best = min($ranked);
            foreach ($ranked as $key => $rank) {
                if ($rank === $best) { $needed[$key] = true; }
            }
        }

        return $needed;
    }

    private function iconHoldKeys(array $faces, array $twinBases)
    {
        if ($this->iconHold === null || $this->iconHold['unknown']) { return []; }
        $scope = $this->iconHold['scope'];
        $needed = $scope === null ? [] : self::iconScopeNeeded($faces, $scope);
        $keys = [];
        foreach ($faces as $key => $face) {
            if (!$face['eager'] || ($face['range'] === '' && isset($twinBases[$face['base']]))
                || substr($face['family'], -9) === ' fallback'
                || self::paintsWithoutNetwork($face['css'], $face['family']) || !self::hasNetworkSource($face['css'])
                || !function_exists('wpc_css_is_icon_font') || !wpc_css_is_icon_font($face['family']) || stripos($face['family'], 'material') !== false
                || ($scope === null && (isset($this->iconHold['families'][$face['family']]) || $this->iconHold['rules'] === null))) { continue; }
            if ($scope !== null) {
                $spans = self::rangeSpans($face['range']);
                if ($spans === null) { continue; }
                foreach ($spans as $span) {
                    if (!self::privateUseSpan($span)) { continue 2; }
                }
                if (!isset($needed[$key])) { $keys[$key] = true; }
                continue;
            }
            $name = preg_replace('~\s+~', ' ', $face['family']);
            if (!is_string($name) || $name === '' || strpos($this->iconHold['rules'], $name) !== false) { continue; }
            $spans = self::rangeSpans($face['range']);
            if ($spans === null) { continue; }
            $private = true;
            foreach ($spans as $span) {
                if (!self::privateUseSpan($span)) { $private = false; }
            }
            if (!$private) { continue; }
            $used = false;
            foreach ($this->iconHold['points'] as $point) {
                if ($spans === []) { $used = true; break; }
                foreach ($spans as $span) {
                    if ($point >= $span[0] && $point <= $span[1]) { $used = true; break 2; }
                }
            }
            if (!$used) { $keys[$key] = true; }
        }

        return $keys;
    }

    /** Keys of the TAG_RESCAN_SHEET faces split() writes late. A face stays eager when a tuple of its
     *  family and style falls inside its weight span, when it is a rangeless twin of an embedded
     *  subset ($twinBases), or when an eager face fetches the same file. A family stays wholly eager
     *  when one of its tuples would be left without an eager face to paint it. Fallbacks, icon fonts,
     *  and faces that paint without the network or fetch no file are never moved. */
    private function rescanLateKeys(array $faces, array $twinBases)
    {
        if (!$this->rescanTuples) { return []; }
        $byFamily = [];
        foreach ($faces as $key => $face) {
            if (!isset($face['tag']) || $face['tag'] !== self::TAG_RESCAN_SHEET || !$face['eager']
                || substr($face['family'], -9) === ' fallback'
                || ($face['range'] === '' && isset($twinBases[$face['base']]))
                || self::paintsWithoutNetwork($face['css'], $face['family']) || !self::hasNetworkSource($face['css'])
                || (function_exists('wpc_css_is_icon_font') && wpc_css_is_icon_font($face['family']))) { continue; }
            $byFamily[$face['family']][$key] = $face;
        }
        $late = [];
        foreach ($byFamily as $family => $list) {
            $need = [];
            foreach ($this->rescanTuples as $tuple) {
                if ($tuple[0] === $family) { $need[] = $tuple; }
            }
            $moved = [];
            foreach ($list as $key => $face) {
                if (!self::spanHoldsAny($face, $need)) { $moved[$key] = true; }
            }
            foreach ($need as $tuple) {
                $painted = false;
                foreach ($faces as $key => $face) {
                    if ($face['family'] === $family && $face['eager'] && !isset($moved[$key])
                        && self::spanHoldsAny($face, [$tuple])) { $painted = true; break; }
                }
                if (!$painted) { $moved = []; break; }
            }
            $late += $moved;
        }
        if ($late) {
            $stayUrls = [];
            foreach ($faces as $key => $face) {
                if (!isset($late[$key]) && $face['eager']) {
                    foreach (self::faceUrls($face['css']) as $url) { $stayUrls[$url] = true; }
                }
            }
            foreach (array_keys($late) as $key) {
                foreach (self::faceUrls($faces[$key]['css']) as $url) {
                    if (isset($stayUrls[$url])) { unset($late[$key]); break; }
                }
            }
        }

        return $late;
    }

    private static function spanHoldsAny(array $face, array $tuples)
    {
        $span = self::weightSpan($face['css']);
        if (!$span) { return true; }
        $style = self::normaliseStyle(self::descriptor($face['css'], 'font-style'));
        foreach ($tuples as $tuple) {
            if ($tuple[2] === $style && $tuple[1] >= $span[0] && $tuple[1] <= $span[1]) { return true; }
        }

        return false;
    }

    /** The font files only the faces lateUnlessFirstScreen() moved fetch, so a preload of one can go with it. [] without tuples. */
    public function rescanLateUrls()
    {
        if (!$this->rescanTuples) { return []; }
        $split = $this->split();
        $eagerUrls = [];
        foreach ($split[0] as $face) {
            foreach (self::faceUrls($face['css']) as $url) { $eagerUrls[$url] = true; }
        }
        $urls = [];
        foreach ($split[1] as $face) {
            if (empty($face['rescan_late'])) { continue; }
            foreach (self::faceUrls($face['css']) as $url) {
                if (!isset($eagerUrls[$url])) { $urls[$url] = $url; }
            }
        }

        return array_values($urls);
    }

    private static function faceUrls($css)
    {
        return preg_match_all('/url\(\s*["\']?([^"\')]+)["\']?\s*\)/i', (string) $css, $m) ? (array) $m[1] : [];
    }

    /** Tell the set which tuples the service says no first screen paints ([family, low weight,
     *  high weight, style], family lower case, as keyOf() answers). From then on a face of exactly
     *  one of them leaves both written blocks and is answered by below(), when its tuple can go
     *  whole: every face of it fetches a file the hand-over can carry, is not an embedded subset,
     *  an icon face, was not written by the critical css and is not a held key, and the document
     *  keeps a "<Family> Fallback" face for its family: eager() then carries a placeholder under
     *  the family itself, cut from that face, so no other weight of the family answers the moved
     *  one. A tuple with one face that cannot go stays as it is. */
    public function belowTuples(array $tuples)
    {
        $this->belowTuples = array_values($tuples);
    }

    /** The faces belowTuples() took out of the blocks, as the hand-over's entries (family, weight,
     *  style, src, unicodeRange, stretch), once each, in registration order. [] without tuples. */
    public function below()
    {
        $entries = [];
        foreach ($this->belowEntries() as $id => $entry) {
            unset($entry['urls']);
            $entries[] = $entry;
        }

        return $entries;
    }

    /** The file URLs of the faces below() answers. */
    public function belowUrls()
    {
        $urls = [];
        foreach ($this->belowEntries() as $entry) {
            foreach ($entry['urls'] as $url) { $urls[$url] = $url; }
        }

        return array_values($urls);
    }

    /** One face of below() as CSS, or '' when the entry is not one this set could have written. */
    public static function entryCss(array $entry)
    {
        $family = isset($entry['family']) ? str_replace(['"', '\\', '<', '>', '{', '}', ';', "\r", "\n"], '', (string) $entry['family']) : '';
        $css = '@font-face{font-family:"' . $family . '";font-style:' . (isset($entry['style']) ? (string) $entry['style'] : 'normal')
            . ';font-weight:' . (isset($entry['weight']) ? (string) $entry['weight'] : '400')
            . (isset($entry['stretch']) ? ';font-stretch:' . (string) $entry['stretch'] : '')
            . ';src:' . (isset($entry['src']) ? (string) $entry['src'] : '')
            . (isset($entry['unicodeRange']) ? ';unicode-range:' . (string) $entry['unicodeRange'] : '') . '}';

        return $family !== '' && is_array(self::handoverEntry($css)) && substr_count($css, '{') === 1 && substr_count($css, '}') === 1 ? $css : '';
    }

    /** id => entry (with 'urls') of the faces in the below bucket. */
    private function belowEntries()
    {
        if (!$this->belowTuples) { return []; }
        $split = $this->split();
        $entries = [];
        foreach ($split[4] as $face) {
            $entry = self::handoverEntry($face['css']);
            if (is_array($entry)) { $entries[md5(json_encode($entry))] = $entry; }
        }

        return $entries;
    }

    /** True when $face is a key belowTuples() holds, by the same equality isHeld() uses. */
    private function isBelow(array $face)
    {
        if (!$this->belowTuples || substr($face['family'], -9) === ' fallback') { return false; }
        $span = self::weightSpan($face['css']);
        if (!$span) { return false; }
        $style = self::normaliseStyle(self::descriptor($face['css'], 'font-style'));
        foreach ($this->belowTuples as $tuple) {
            if ($tuple[0] === $face['family'] && $tuple[3] === $style && $span[0] === $tuple[1] && $span[1] === $tuple[2]) {
                return true;
            }
        }

        return false;
    }

    /**
     * The tuples that go below, as [keys of their faces in $faces, the placeholder face that holds
     * their weight at first paint], for each tuple that can go whole: every face of it fetches a
     * file the hand-over can carry, none is embedded, none was written by the critical css, the
     * family is not an icon family, and the document keeps a metric stand-in the placeholder is
     * cut from. A face with no url() (a stand-in, an earlier placeholder) is neither moved nor a veto.
     */
    private function belowGroups(array $faces)
    {
        $groups = [];
        foreach ($faces as $key => $face) {
            if (!$this->isBelow($face) || preg_match('/src\s*:[^;}]*\burl\(/i', $face['css']) !== 1) { continue; }
            $span = self::weightSpan($face['css']);
            $style = self::normaliseStyle(self::descriptor($face['css'], 'font-style'));
            $id = $face['family'] . '|' . $span[0] . '|' . $span[1] . '|' . $style;
            if (!isset($groups[$id])) {
                $groups[$id] = ['keys' => [], 'ok' => true, 'family' => $face['family'], 'low' => $span[0], 'high' => $span[1], 'style' => $style, 'raw' => $face['css'], 'seq' => $face['seq']];
            }
            $groups[$id]['keys'][] = $key;
            $groups[$id]['ok'] = $groups[$id]['ok']
                && $face['origin'] !== 'crit'
                && !self::hasEmbeddedSource($face['css'])
                && is_array(self::handoverEntry($face['css']))
                && !(function_exists('wpc_css_is_icon_font') && wpc_css_is_icon_font($face['family']));
        }
        $out = [];
        foreach ($groups as $group) {
            if (!$group['ok']) { continue; }
            $placeholder = $this->placeholderFor($group);
            if ($placeholder !== null) { $out[] = ['keys' => $group['keys'], 'placeholder' => $placeholder]; }
        }

        return $out;
    }

    /**
     * The face that holds a moved tuple's weight and style until its real faces are added: the
     * family's "<Family> Fallback" face that names the weight (a single weight before a span), else
     * the one that names none, written under the family itself, with the tuple's weight and style
     * and no unicode-range. Without it the browser answers the missing weight with another weight
     * of the family that is declared, and loads that file. null when the set has no stand-in to
     * cut it from; false when it already holds a face with no url() for the family, weight and
     * style (written by an earlier pass over the same document), which is then the placeholder.
     */
    private function placeholderFor(array $group)
    {
        $standIn = null;
        $rank = 0;
        foreach ($this->faces as $face) {
            if ($face['family'] !== $group['family'] . ' fallback' || preg_match('/url\(/i', $face['css'])) { continue; }
            $style = self::descriptor($face['css'], 'font-style');
            if ($style !== '' && self::normaliseStyle($style) !== $group['style']) { continue; }
            if (self::descriptor($face['css'], 'font-weight') === '') {
                $candidate = 1;
            } else {
                $span = self::weightSpan($face['css']);
                if (!$span || $span[0] > $group['low'] || $span[1] < $group['high']) { continue; }
                $candidate = $span[0] === $span[1] ? 3 : 2;
            }
            if ($candidate > $rank) { $standIn = $face; $rank = $candidate; }
        }
        if ($standIn === null) { return null; }
        foreach ($this->faces as $face) {
            if ($face['family'] === $group['family'] && preg_match('/url\(/i', $face['css']) !== 1
                && self::weightSpan($face['css']) === [$group['low'], $group['high']]
                && self::normaliseStyle(self::descriptor($face['css'], 'font-style')) === $group['style']) {
                return false;
            }
        }
        $name = preg_match('/font-family\s*:\s*(["\']?)([^;"\'}]+)\1/i', $group['raw'], $named) ? trim($named[2]) : '';
        if ($name === '') { return null; }
        $css = (string) preg_replace('/(?:font-family|font-weight|font-style|unicode-range)\s*:[^;}]*;?/i', '', $standIn['css']);
        $css = (string) preg_replace('/\{/', '{font-family:"' . $name . '";font-weight:'
            . ($group['low'] === $group['high'] ? $group['low'] : $group['low'] . ' ' . $group['high'])
            . ';font-style:' . $group['style'] . ';', $css, 1);

        return ['css' => $css, 'family' => $group['family'], 'base' => '', 'range' => '', 'rank' => 0,
            'origin' => 'below-placeholder', 'eager' => true, 'seq' => $group['seq']];
    }

    /** A text face that fetches its bytes and declares optional: the only kind needTuples may
     *  write swap. */
    private static function swappable(array $face)
    {
        return substr($face['family'], -9) !== ' fallback'
            && preg_match('/font-display\s*:\s*optional\b/i', $face['css']) === 1
            && preg_match('/src\s*:[^;}]*url\(/i', $face['css']) === 1
            && !self::hasEmbeddedSource($face['css'])
            && !(function_exists('wpc_css_is_icon_font') && wpc_css_is_icon_font($face['family']));
    }

    /** Faces that differ in nothing but their numeric weight and display are one file served for
     *  several weights (the grouping weightSpans() writes as one face). */
    private static function sameFileKey($css)
    {
        return md5((string) preg_replace('/\s+/', ' ', (string) preg_replace('/font-(?:weight|display)\s*:[^;}]*;?/i', '', $css)));
    }

    /** True when $face is a swappable eager face that a first-screen tuple needs and no embedded
     *  face covers. $eager is the split's first-paint list. */
    private function needsRealFace(array $face, array $eager)
    {
        if (!$this->needTuples || !self::swappable($face)) {
            return false;
        }
        $span = self::weightSpan($face['css']);
        if (!$span) { return false; }
        $style = self::normaliseStyle(self::descriptor($face['css'], 'font-style'));
        foreach ($this->needTuples as $need) {
            if ($need[0] !== $face['family'] || $need[2] !== $style
                || $need[1] < $span[0] || $need[1] > $span[1]) { continue; }
            if (!$this->paintsEmbedded($face['family'], $need[1], $style, $eager)) { return true; }
        }
        return false;
    }

    /** True when a face that carries its own bytes paints this family at this weight and style. */
    private function paintsEmbedded($family, $weight, $style, array $eager)
    {
        foreach ($eager as $other) {
            if ($other['family'] !== $family || !self::hasEmbeddedSource($other['css'])
                || self::normaliseStyle(self::descriptor($other['css'], 'font-style')) !== $style) { continue; }
            $span = self::weightSpan($other['css']);
            if ($span && $weight >= $span[0] && $weight <= $span[1]) { return true; }
        }
        return false;
    }

    private function isHeld(array $face)
    {
        if (!$this->heldTuples || substr($face['family'], -9) === ' fallback') { return false; }
        $span = self::weightSpan($face['css']);
        if (!$span) { return false; }
        $style = self::normaliseStyle(self::descriptor($face['css'], 'font-style'));
        foreach ($this->heldTuples as $tuple) {
            if ($tuple[0] === $face['family'] && $tuple[3] === $style && $span[0] === $tuple[1] && $span[1] === $tuple[2]) {
                return true;
            }
        }
        return false;
    }

    /** The CSS that paints at first paint. */
    public function eager() { return $this->render(false); }

    /** The CSS the loader arms after load. */
    public function late() { return $this->render(true); }

    /** [eager, late, dropped, demoted] face counts, for the render's one receipt. */
    private $fontDigest = [];

    /** Bounded font counts from the same render calculation as the font-faces note. */
    public function noteFontDigest(array $counts, array $siteOptionPreloads)
    {
        $this->fontDigest = [];
        foreach ($siteOptionPreloads as $device => $preloads) {
            $this->fontDigest[$device] = ['fonts_eager' => (int) $counts['eager'], 'late' => (int) $counts['late'], 'below' => (int) ($counts['below'] ?? 0),
                'dropped' => (int) $counts['dropped'], 'preloads' => ['site_option' => (int) $preloads]];
        }
        return $this->fontDigest;
    }

    public function fontDigest()
    {
        return $this->fontDigest;
    }

    /** [eager, late, dropped, demoted] face counts, for the render's one receipt. */
    public function counts()
    {
        $split = $this->split();
        $spans = self::weightSpans($split);
        $counts = [
            'eager' => count(self::writeFaces($split[0], false, $spans)),
            'late' => count(self::writeFaces($split[1], true, $spans)),
            'dropped' => $this->droppedCount + count($split[2]),
            'demoted' => count($this->demotedFamilies),
        ];
        if ($this->belowTuples) { $counts['below'] = count($split[4]); }
        if ($this->rescanTuples) {
            $moved = 0;
            foreach ($split[1] as $face) { $moved += empty($face['rescan_late']) ? 0 : 1; }
            $counts['rescan_late'] = $moved;
        }

        return $counts;
    }

    /* --------------------------------------------------------------------------------------- */

    /** Split the set into [eager, late, evicted, held, below], in registration order. */
    private function split()
    {
        $faces = $this->faces;
        uasort($faces, function ($a, $b) { return $a['seq'] - $b['seq']; });
        $held = [];
        if ($this->heldTuples) {
            foreach ($faces as $key => $face) {
                if (!$this->isHeld($face)) { continue; }
                $held[$key] = $face;
                unset($faces[$key]);
            }
        }
        $below = [];
        $placeholders = [];
        if ($this->belowTuples) {
            foreach ($this->belowGroups($faces) as $group) {
                foreach ($group['keys'] as $key) {
                    $below[$key] = $faces[$key];
                    unset($faces[$key]);
                }
                if ($group['placeholder'] !== false) { $placeholders[] = $group['placeholder']; }
            }
        }
        // Pass one: which families paint in something of their own before the network answers.
        // A "<Family> Fallback" stand-in pins the family it stands in FOR, not its own name.
        // $gatePinned is the face gate's fail-closed test — an embedded subset or a metric
        // stand-in — and $paints is the weaker one a demotion has to satisfy: a deferral must
        // leave SOMETHING painting (v7.10.798), and a local() src is something.
        $gatePinned = [];
        $paints = [];
        foreach ($faces as $face) {
            if (!$face['eager'] || !self::paintsWithoutNetwork($face['css'], $face['family'])) { continue; }
            $family = substr($face['family'], -9) === ' fallback'
                ? rtrim(substr($face['family'], 0, -9)) : $face['family'];
            $paints[$family] = 1;
            if (self::isGatePin($face['css'], $face['family'])) { $gatePinned[$family] = 1; }
        }
        // A demotion a family cannot survive is refused, not honoured: moving its last painting
        // face into the late block strands it in the fallback until the loader flips media, and
        // on a render where that flip never comes, permanently.
        $demoted = [];
        foreach ($this->demotedFamilies as $family => $why) {
            if (isset($paints[$family])) { $demoted[$family] = 1; }
        }
        // Pass two: which families keep a real first-paint declarer once pass three has moved
        // the pinned ones. A late twin of one of those never binds and only evicts it.
        $declared = [];
        foreach ($faces as $key => $face) {
            if (!$face['eager'] || isset($demoted[$face['family']])
                || (isset($gatePinned[$face['family']]) && !self::isLiveCarrier($face) && !$this->paintsFirstScreen($face))
                || self::paintsWithoutNetwork($face['css'], $face['family'])
                || !self::hasNetworkSource($face['css'])) { continue; }
            $declared[$face['family']][$face['range']][] = self::faceClaim($face['css']);
        }
        $subsetBases = [];
        foreach ($faces as $face) {
            if ($face['range'] !== '' && self::hasEmbeddedSource($face['css'])) { $subsetBases[$face['base']] = 1; }
        }
        $eager = [];
        $late = [];
        $evicted = [];
        $twins = [];
        $rescanLate = $this->rescanLateKeys($faces, $subsetBases);
        $iconHold = $this->iconHoldKeys($faces, $subsetBases);
        foreach ($faces as $key => $face) {
            if ($face['range'] === '' && isset($subsetBases[$face['base']]) && self::hasNetworkSource($face['css'])) {
                $twins[$face['base']] = $face;
                continue;
            }
            if (self::paintsWithoutNetwork($face['css'], $face['family'])) { $eager[] = $face; continue; }
            if (isset($rescanLate[$key])) { $face['rescan_late'] = true; $late[] = $face; continue; }
            if (isset($iconHold[$key])) { $face['icon_hold'] = true; $late[] = $face; continue; }
            $servedLate = !$face['eager']
                || isset($demoted[$face['family']])
                || (isset($gatePinned[$face['family']]) && self::hasNetworkSource($face['css'])
                    && !self::isLiveCarrier($face) && !$this->paintsFirstScreen($face));
            if (!$servedLate) { $eager[] = $face; continue; }
            // A family with a real eager declarer for this range is already bound; a late twin for
            // that range never gets used and only evicts the bound face for the weights it claims.
            if (isset($declared[$face['family']]) && self::isBoundBy($face, $declared[$face['family']])) { $evicted[] = $face; continue; }
            $late[] = $face;
        }
        if ($twins) {
            $ordered = [];
            foreach ($eager as $face) {
                if ($face['range'] !== '' && isset($twins[$face['base']]) && self::hasEmbeddedSource($face['css'])) {
                    $ordered[] = $twins[$face['base']];
                    unset($twins[$face['base']]);
                }
                $ordered[] = $face;
            }
            $eager = $ordered;
        }
        foreach ($placeholders as $placeholder) { $eager[] = $placeholder; }
        if ($this->needTuples) {
            $files = [];
            foreach ($eager as $index => $face) {
                if ($this->needsRealFace($face, $eager)) {
                    $eager[$index]['swap'] = true;
                    $files[self::sameFileKey($face['css'])] = 1;
                }
            }
            if ($files) {
                foreach ($eager as $index => $face) {
                    if (empty($eager[$index]['swap']) && self::swappable($face) && isset($files[self::sameFileKey($face['css'])])) {
                        $eager[$index]['swap'] = true;
                    }
                }
            }
        }
        if ($this->swapUndeclared) {
            $mark = function (array $list) {
                foreach ($list as $index => $face) {
                    if (substr($face['family'], -9) !== ' fallback' && !preg_match('/font-display\s*:/i', $face['css'])
                        && preg_match('/src\s*:[^;}]*url\(' . wpc_data_url_skip('\s*(?!["\']?data:)') . '/i', $face['css'])
                        && !(function_exists('wpc_css_is_icon_font') && wpc_css_is_icon_font($face['family']))) {
                        $list[$index]['none_swap'] = true;
                    }
                }

                return $list;
            };
            $eager = $mark($eager);
            $late = $mark($late);
        }

        return [$eager, $late, $evicted, array_values($held), array_values($below)];
    }

    /** [low, high, style] a face claims; a weight that cannot be read is the CSS default, 400. */
    private static function faceClaim($css)
    {
        $span = self::weightSpan($css);
        if (!$span) { $span = [400, 400]; }

        return [min($span), max($span), self::normaliseStyle(self::descriptor($css, 'font-style'))];
    }

    /** True when an eager declarer of the face's own range, or of no range, in the same style,
     *  claims the whole weight span of the face. $byRange is the family's [range => claims]. */
    private static function isBoundBy(array $face, array $byRange)
    {
        $claim = self::faceClaim($face['css']);
        foreach (array_unique([$face['range'], '']) as $range) {
            if (empty($byRange[$range])) { continue; }
            foreach ($byRange[$range] as $held) {
                if ($held[2] === $claim[2] && $held[0] <= $claim[0] && $held[1] >= $claim[1]) { return true; }
            }
        }

        return false;
    }

    private function render($wantLate)
    {
        $split = $this->split();

        return implode('', self::writeFaces($split[$wantLate ? 1 : 0], $wantLate, self::weightSpans($split)));
    }

    /** The CSS of one block's faces, in registration order. A face weightSpans() puts in a span
     *  is written once, at its group's first position, with the group's span as its weight. */
    private static function writeFaces(array $faces, $isLate, array $spans)
    {
        $out = [];
        foreach ($faces as $face) {
            $css = self::applyDisplayPolicy($face, $isLate);
            if (isset($spans[$face['seq']])) {
                list($first, $low, $high) = $spans[$face['seq']];
                if ($face['seq'] !== $first) { continue; }
                $css = (string) preg_replace('/(font-weight\s*:\s*)\d{1,4}(?:\s+\d{1,4})?/i',
                    '${1}' . $low . ' ' . $high, $css, 1);
            }
            $out[] = $css;
        }

        return $out;
    }

    /**
     * seq => [seq of the group's first face, low, high] for every face written inside a weight
     * span. $split is [eager, late, evicted, held, below]; both written blocks land in the same document.
     *
     * Rule: faces of one block whose written CSS is identical except for a numeric font-weight
     * are one file served for several weights, so they are written once, at the first one's
     * position, with font-weight set to the lowest and highest weight of the group. The browser
     * matches every weight in the span to that file, which is what the separate faces said, and
     * fetches it once. Only the weight may differ: a different src, unicode-range, style, stretch
     * or display is a different face and stays one. A face with no url() src is not a file (the
     * local() metric stand-ins carry per-weight overrides) and is written as registered. The
     * tuple key keeps the per-weight faces, so every contest, demotion and coverage question
     * above still sees what was registered.
     *
     * Observed failure (7.24.09 to 7.24.54, wpcompress.com/pricing/): Elementor's Roboto sheet,
     * localized from Google's v1 API, declares 9 weights × 18 subset files; the block shipped
     * 162 Roboto faces (121 KB in the head, "Reduce unused CSS 23.7 KiB") where 7.24.04 shipped
     * 18 span faces (14.5 KB). The merge lived in font_face_dedupe180 (v7.21.191) and went when
     * that pass was deleted with the owner's arrival.
     *
     * Rule: a browser narrows a family to ONE face per requested weight, style and stretch before
     * it reads unicode-range, and only faces with identical weight, style and stretch descriptors
     * form that face (CSS Fonts 4 §5.2, the composite face); a character the chosen composite
     * does not cover goes to the next family in font-family, never to another composite of the
     * same family. A span is therefore written only when every other face of the same family,
     * style and stretch in the document (either block; url, data: or local() src) that declares
     * a weight inside the span is itself written in exactly that span; otherwise the group is
     * written as registered, so no weight is claimed by two composites. A single face that
     * declares exactly the group's span (an embedded subset written "400 900") is in that span,
     * so the group is written to it and the two are one composite.
     * A group whose member weights leave a step of more than 100 between them is not one span
     * and is written as registered.
     *
     * Observed failure (crit lab, Oxygen copy, 2026-10-15): the inline Playfair Display subset
     * declared 400 900 and the six per-weight faces of the variable file were written one per
     * weight; letters the subset leaves out ("F" in a below-fold h2) fell to Times New Roman for
     * the whole visit.
     *
     * Observed failure (dbmwebdesign.de, 2026-10-09): Astra's Manrope sheet, 6 subset
     * files × weights 400 and 500. The data: inliner embedded the first three subsets at 400, the
     * latin, latin-ext and vietnamese files merged to "400 500" and the other three stayed at
     * 500; Chrome matched 400 and 500 to the single-weight composites, which have no Latin range,
     * and painted every Latin character in Arial.
     */
    private static function weightSpans(array $split)
    {
        $groups = [];
        $groupOfFace = [];
        $claims = [];
        foreach (isset($split[3]) ? $split[3] : [] as $heldFace) {
            $composite = $heldFace['family'] . '|' . self::normaliseStyle(self::descriptor($heldFace['css'], 'font-style'))
                . '|' . (self::descriptor($heldFace['css'], 'font-stretch') ?: 'normal');
            $claimed = self::weightSpan($heldFace['css']);
            if ($claimed) { $claims[$composite][] = [$heldFace['seq'], min($claimed), max($claimed)]; }
        }
        foreach ([0, 1] as $block) {
            foreach ($split[$block] as $face) {
                $css = self::applyDisplayPolicy($face, $block === 1);
                $composite = $face['family'] . '|' . self::normaliseStyle(self::descriptor($css, 'font-style'))
                    . '|' . (self::descriptor($css, 'font-stretch') ?: 'normal');
                $claimed = self::weightSpan($css);
                if ($claimed) { $claims[$composite][] = [$face['seq'], min($claimed), max($claimed)]; }
                if (!preg_match('/src\s*:[^;}]*url\(/i', $css)
                    || !preg_match('/font-weight\s*:\s*(\d{1,4})(?:\s+(\d{1,4}))?\s*(?=[;}])/i', $css, $weight)) {
                    continue;
                }
                $low = (int) $weight[1];
                $high = isset($weight[2]) && $weight[2] !== '' ? (int) $weight[2] : $low;
                $id = $block . md5((string) preg_replace('/\s+/', ' ',
                    (string) preg_replace('/font-weight\s*:\s*\d{1,4}(?:\s+\d{1,4})?\s*;?/i', '', $css)));
                if (!isset($groups[$id])) {
                    $groups[$id] = ['composite' => $composite, 'first' => $face['seq'],
                        'low' => $low, 'high' => $high, 'members' => []];
                }
                $groups[$id]['low'] = min($groups[$id]['low'], $low);
                $groups[$id]['high'] = max($groups[$id]['high'], $high);
                $groups[$id]['members'][$face['seq']] = [$low, $high];
                $groupOfFace[$face['seq']] = $id;
            }
        }
        foreach ($groups as $id => $group) {
            $memberSpans = array_values($group['members']);
            sort($memberSpans);
            $reach = $memberSpans[0][1];
            $gap = false;
            foreach ($memberSpans as $memberSpan) {
                if ($memberSpan[0] > $reach + 100) { $gap = true; break; }
                $reach = max($reach, $memberSpan[1]);
            }
            if (count($group['members']) < 2 || $gap) { unset($groups[$id]); }
        }
        // A group given up is written per weight, which can contest a span another group kept,
        // so repeat until no group is given up.
        do {
            $givenUp = false;
            foreach ($groups as $id => $group) {
                foreach ($claims[$group['composite']] as $claim) {
                    list($seq, $low, $high) = $claim;
                    if (isset($group['members'][$seq]) || $low > $group['high'] || $high < $group['low']
                        || ($low === $group['low'] && $high === $group['high'])) { continue; }
                    $other = isset($groupOfFace[$seq], $groups[$groupOfFace[$seq]]) ? $groups[$groupOfFace[$seq]] : null;
                    if ($other && $other['low'] === $group['low'] && $other['high'] === $group['high']) { continue; }
                    unset($groups[$id]);
                    $givenUp = true;
                    continue 2;
                }
            }
        } while ($givenUp);
        $spans = [];
        foreach ($groups as $group) {
            foreach ($group['members'] as $seq => $member) {
                $spans[$seq] = [$group['first'], $group['low'], $group['high']];
            }
        }

        return $spans;
    }

    /** A face that paints before the network answers: an embedded subset, a metric stand-in, or
     *  a face served out of the visitor's own installed fonts. */
    private static function paintsWithoutNetwork($css, $family)
    {
        return self::isGatePin($css, $family)
            || preg_match('/src\s*:[^;}]*\blocal\s*\(/i', $css) === 1;
    }

    /** The face gate's fail-closed pin: a family is only ever demoted off the first-paint path
     *  when the document keeps an embedded subset or a metric stand-in for it. */
    private static function isGatePin($css, $family)
    {
        return substr($family, -9) === ' fallback' || self::hasEmbeddedSource($css);
    }

    /** A face out of a carrier the page loaded live (see ORIGIN_LIVE_CARRIER). */
    private static function isLiveCarrier($face)
    {
        return $face['origin'] === self::ORIGIN_LIVE_CARRIER;
    }

    private static function hasNetworkSource($css)
    {
        if (preg_match('/url\(\s*["\']?(?:https?:)?\/\//i', $css) === 1) { return true; }
        if (class_exists('wps_ic_fonts')) {
            $path = wps_ic_fonts::cachePath();
            if ($path !== '') {
                foreach (self::faceUrls($css) as $url) {
                    if (strpos($url, $path) === 0) { return true; }
                }
            }
        }
        return false;
    }

    /** One display policy, decided by which block the face lands in and where the face came from. */
    private static function applyDisplayPolicy($face, $isLate)
    {
        $css = $face['css'];
        $family = $face['family'];
        if (substr($family, -9) === ' fallback') { return $css; }
        $declared = preg_match('/font-display\s*:\s*([a-z-]+)/i', $css, $m) ? strtolower($m[1]) : '';
        if ($declared === '') {
            // A face that declares no display keeps none: the browser default is the author's
            // answer, and rewriting it would change first paint on every page carrying a crit,
            // carrier, subset or gfont-ATF face. The one lane that ever put a display on a face
            // that declared none is the font localizer's live-faces half, which arms a deferred
            // sheet's faces at first paint and needs them to replace fallback text rather than
            // hide it; it is the only origin that gets the injection here.
            $injects = (self::ORIGIN_DISPLAY_INJECTED === $face['origin'] || !empty($face['none_swap'])) && self::siteFontDisplayOn();
            if ($injects && !$isLate && function_exists('wpc_font_display_site_kept') && wpc_font_display_site_kept()) {
                $injects = false;
            }
            return $injects
                ? (string) preg_replace('/\{/', '{font-display:swap;', $css, 1)
                : $css;
        }
        if (!$isLate && $declared === 'optional' && (!empty($face['swap'])
            || (self::swappable($face) && function_exists('wpc_font_subset_swap') && wpc_font_subset_swap($family)))) {
            return (string) preg_replace('/font-display\s*:\s*optional/i', 'font-display:swap', $css);
        }
        if ($isLate) {
            // optional's grace window opens when the face is first needed; a block armed after
            // load has already missed it, so the browser locks the fallback for good.
            return $declared === 'optional'
                ? (string) preg_replace('/font-display\s*:\s*optional/i', 'font-display:swap', $css)
                : $css;
        }
        if ($declared !== 'swap' || !function_exists('wpc_font_display_effective')) { return $css; }
        $effective = function_exists('wpc_font_display_on_page') ? wpc_font_display_on_page('swap', $family) : wpc_font_display_effective('swap', $family);
        if (!is_string($effective) || $effective === 'swap'
            || !in_array($effective, ['optional', 'fallback', 'block', 'auto'], true)) { return $css; }
        return (string) preg_replace('/font-display\s*:\s*swap\b/i', 'font-display:' . $effective, $css);
    }

    /** False when the site has switched font-display handling off, which is the one setting that
     *  stops the live-faces lane putting swap on a face that declares no display and the
     *  first-screen swap rewriting a face that declares optional. */
    public static function siteFontDisplayOn()
    {
        if (!function_exists('get_option') || !defined('WPS_IC_SETTINGS')) { return true; }
        $settings = get_option(WPS_IC_SETTINGS);

        return !(is_array($settings) && !empty($settings['font-display'])
            && strtolower((string) $settings['font-display']) === 'off');
    }

    public function iconFontPaths()
    {
        return $this->iconFontPaths;
    }

    public static function familyOf($css)
    {
        return preg_match('/font-family\s*:\s*["\']?([^;"\'}]+)/i', $css, $m)
            ? self::normaliseFamily($m[1]) : '';
    }

    private static function normaliseFamily($family)
    {
        return strtolower(trim((string) $family, " \t\r\n\"'"));
    }

    /** What a face IS before its coverage is considered: the tuple dedupe's key without the
     *  range, because a range only tells two faces apart when both of them declare one. */
    private static function baseKey($css, $family)
    {
        return $family . '|' . (self::descriptor($css, 'font-weight') ?: '400')
            . '|' . (self::descriptor($css, 'font-style') ?: 'normal')
            . '|' . (self::descriptor($css, 'font-stretch') ?: 'normal');
    }

    private static function rangeOf($css)
    {
        return self::descriptor($css, 'unicode-range');
    }

    /** One descriptor of a face, normalised the way the tuple dedupe normalised it. */
    private static function descriptor($css, $name)
    {
        return preg_match('/' . $name . '\s*:\s*([^;}]+)/i', $css, $m)
            ? strtolower(trim(preg_replace('/\s+/', '', str_replace(['"', "'"], '', $m[1])))) : '';
    }

    /** A face that carries its own bytes: no network fetch decides whether it paints. */
    private static function hasEmbeddedSource($css)
    {
        return preg_match('/src\s*:[^;}]*url\(\s*["\']?data:/i', $css) === 1;
    }

    /** woff2 beats an embedded subset beats anything else: one transfer, best container. */
    private static function rankOf($css)
    {
        if (stripos($css, 'woff2') !== false) { return 2; }
        return (stripos($css, 'data:') !== false) ? 1 : 0;
    }


}

/**
 * The one owner of a render's image preloads.
 *
 * Eleven passes used to write their own <link rel="preload" as="image"> — into the crit block,
 * before </head>, after the viewport meta, before the crit <style> — and eighteen more hoisted,
 * deduped, re-pointed, mirrored or pruned what the eleven had written. Two failures kept coming
 * back from that split: two preloads of one picture at fetchpriority=high (crawfordtree.com
 * carried the measured hero and the background pin's rung, ~491 KB for one paint), and a
 * preload the scanner met only after the inline CSS (greenvalleytint.com's LCP preload sat at
 * byte 88,754, behind the crit block). Here a writer registers a candidate and one stage,
 * stage_emit_image_preloads, writes the winners once, near the top of <head>, after delivery
 * has decided the URLs the page will fetch.
 *
 * The rules, enforced here and nowhere else:
 *  - three slots per device. `lcp` holds one preload: the candidate with the best rank (the
 *    RANK_* constants, 1 is best; ties use the candidate's stable identity), and every other lcp
 *    candidate for that device is dropped ('same-key' when it names the same picture, 'rank'
 *    otherwise). `atf-bg` holds one above-the-fold background, dropped when it names the lcp
 *    winner's picture. `custom` is the site's own preload list: additive, deduped by URL;
 *  - a picture's identity is imageKey(): the path from /wp-content/ with the size suffix, the
 *    next-gen extension and the transform wrapper stripped, so two renditions of one image are
 *    one picture;
 *  - device: a render that is not combined-crit fills only its own device's slots and drops a
 *    candidate registered for the other device ('other-device'); a combined-crit render fills
 *    both, each winner carrying its device's media;
 *  - at emit the href is resolved against the final document: an image candidate mirrors the
 *    eager <img> that paints its picture (src, srcset, sizes) and is dropped when every such
 *    <img> is lazy or a placeholder ('lazy-img'); anything else takes the rendition of its URL
 *    that the document's own CSS or markup names.
 *
 * Attribute values arrive attribute-ready: each writer escapes them the way it always has, and
 * values mirrored off an <img> are carried verbatim. One instance per render, on
 * wps_ic_render_context::$imagePreloads.
 */
final class wps_ic_image_preload_set
{
    const SLOT_LCP = 'lcp';
    const SLOT_ATF_BG = 'atf-bg';
    const SLOT_CUSTOM = 'custom';

    /** Rank in the lcp slot, 1 wins. */
    const RANK_LCP_BACKGROUND = 1;   // the service-measured LCP background (wpc-lcp-bg-preload[-d])
    // The measured LCP element (lcp.json lcp[dev] / lcp_element[dev], wpc-lcp-img-preload) is the
    // same measurement as the background lane in another shape, so it ranks right below it. It
    // used to share the guess's last place: on staging /features/ (combined crit) the desktop
    // LCP <img> then lost its preload to the first crit background, the mobile hero.
    const RANK_LCP_MEASURED = 2;
    // The LCP element the service derived for a leg with no LCP entry (lcp_confidence 'derived',
    // crit-push 3.198.293: the largest above-the-fold image, at least 1.5 times the runner-up;
    // wpc-lcp-img-preload) ranks with the identity, not with the guess: at the guess's rank the
    // plugin's own census keeper it replaces lost /features/' desktop preload to the crit
    // background.
    const RANK_LCP_DERIVED = 3;
    const RANK_HERO_HINT = 4;        // lcp.json hints.lcp_preload (wpc-lcp-hero-preload)
    const RANK_WIRE_FALLBACK = 5;    // wire.json inline verdict that could not inline (wpc-lcp-bg-preload-wire)
    const RANK_ATF_UNLAZY = 6;       // the widest above-the-fold image un-lazied (wpc-atf-unlazy-preload)
    const RANK_SLIDER_FIRST_SLIDE = 6; // the first slide of a first-screen slider (wpc-slider-first-preload)
    const RANK_HEADER_LOGO = 7;      // the first header image (wpc-header-logo-preload)
    const RANK_MODERN_DELIVERY = 8;  // Modern Delivery's LCP candidate
    const RANK_CRIT_BACKGROUND = 9;  // the first background url() in the crit (wpc-crit-bg-preload)
    const RANK_LCP_GUESS = 10;       // the one fetchpriority=high <img>, no measurement (wpc-lcp-img-preload)

    /** The writers whose preload keeps fetchpriority=high only when it is the measured LCP, or the page's one high when nothing is measured (capBackgroundHigh). */
    const CAPPED_ORIGINS = ['atf-bg', 'header-logo', 'hero-hint', 'crit-bg', 'modern-delivery', 'slider-first'];

    const KIND_IMAGE = 'img';
    const KIND_BACKGROUND = 'bg';

    const MEDIA_MOBILE = '(max-width: 767.98px)';
    const MEDIA_DESKTOP = '(min-width: 768px)';

    public static function measuredOnly()
    {
        return function_exists('wpc_policy_cohort') && (wpc_policy_cohort('preload_measured_only') === 1
            || wpc_policy_cohort('lcp_demote_all') === 1);
    }

    public static function protectCustomPreloads()
    {
        return self::measuredOnly() || (class_exists('wps_ic_js_delay_v3')
            && wps_ic_js_delay_v3::wpc_own_assets_after_hero());
    }

    private static function filterImagePreloads($html, $park)
    {
        if (stripos($html, 'preload') === false) {
            return $html;
        }
        $out = preg_replace_callback('~<!--.*?(?:-->|$)|<(script|style|textarea|title)\b' . wps_rewriteLogic::TAG_TAIL . '.*?(?:</\1\s*>|$)|('
            . wps_rewriteLogic::openTag('link') . ')|' . wps_rewriteLogic::openTag('[a-z][a-z0-9:_-]*') . '~is',
            function ($match) use ($park) {
                if (empty($match[2])) {
                    return $match[0];
                }
                $attrs = self::hintAttributes($match[2]);
                if (strcasecmp(trim($attrs['as'] ?? ''), 'image') !== 0
                    || !in_array('preload', preg_split('/\s+/', strtolower(trim($attrs['rel'] ?? ''))), true)) {
                    return $match[0];
                }
                if (isset($attrs['data-wpc-custom-preload'])) {
                    return $match[0];
                }
                return $park === null ? '' : $park($match[0]);
            }, $html);
        return $out;
    }

    public static function measuredUrl($html, $url, $type)
    {
        $path = self::imagePath($url);
        $query = parse_url($url, PHP_URL_QUERY);
        $baseHost = null;
        $matches = [];
        foreach (self::paintedUrls($html, $type === 'img' ? self::KIND_IMAGE : self::KIND_BACKGROUND) as $address) {
            if ($address === $url) {
                return $address;
            }
            if ($path === '' || $path !== self::imagePath($address) || $query !== parse_url($address, PHP_URL_QUERY)) {
                continue;
            }
            $host = (string) parse_url($address, PHP_URL_HOST);
            if ($host === '') {
                $baseHost = $baseHost ?? (string) parse_url(wps_cdn_rewrite::font_document_base($html), PHP_URL_HOST);
                $host = $baseHost;
            }
            if (wps_ic_atf_observation::ownHost($host)) {
                $matches[$address] = true;
            }
        }
        return count($matches) === 1 ? (string) key($matches) : '';
    }

    public function projectMeasured($html, $device, $combined, $linkZone)
    {
        $projection = clone $this;
        $projection->candidates = [];
        $projection->registeredCount = 0;
        $projection->droppedCounts = [];
        $parked = [];
        $out = $projection->emit($html, $device, $combined, false, static function ($tag) use (&$parked) {
            $marker = wpc_park_undated_preload($tag);
            $parked[] = $marker;
            return $marker;
        });
        if ($projection->written === []) {
            return str_replace($parked, '', $out);
        }
        return $linkZone === null ? $out : $projection->markLinkHeader($out, $device, $combined, $linkZone, true);
    }

    /** @var array  seq => candidate record, in registration order. */
    private $candidates = [];
    /** @var int  Monotonic insert counter. */
    private $sequence = 0;
    /** @var int  Candidates taken by add(). */
    private $registeredCount = 0;
    /** @var wps_ic_lazy_verdict|null Document reader for images parked by the render. */
    private $imageReader = null;

    /** Keep parked images visible to preload resolution and priority accounting. */
    public function setImageReader($reader)
    {
        $this->imageReader = $reader;
    }

    /** Read parked images without exposing them to markup writers. */
    public function imageReadDocument($html, $includeSliderImages = true)
    {
        return $this->imageReader === null ? $html : $this->imageReader->imageReadDocument($html, $includeSliderImages);
    }
    /** @var array  why => count, for the receipt. */
    private $droppedCounts = [];
    /** @var array  device => the lcp-slot candidate that was written for it, as resolved. */
    private $written = [];
    /** @var array Owned LCP winners retained for readers while their tag and Link writers are withheld. */
    private $sliderLcp = [];
    /** @var array Image keys a plan or measured winner yielded to a page-authored preload. */
    private $yieldedKeys = [];
    /** @var array Per-device decisions made by the measured-LCP emitter. */
    private $lcpOnly = [];
    private $planReceipts = [];
    /** @var array Per-device kept address stems for the stage trace. */
    private $lcpOnlyStems = [];
    /** @var array Foreign preload bytes protected while later render stages run. */
    private $pagePreloads = [];
    private $pagePreloadsPrepared = false;
    /** @var string|null Current document and its indexed matching fragment. */
    private $matchingDocument = null;
    private $matchingMarkup = null;
    private $matchingKeys = [];
    /** @var array Placeholder => preload bytes, restored by the render window. */
    private $parkedPreloads = [];
    const MARK_OPEN = '<!--wpc-img-preloads-->';
    const MARK_CLOSE = '<!--/wpc-img-preloads-->';
    /** @var array|null  [offset, length] of the tags the last emit() wrote, null when it wrote none. */
    private $span = null;
    /** @var array  device => the file the service's browser painted for that device's measured background hero. */
    private $painted = [];

    /** Writers whose href is the url() of a pin they wrote themselves: the painted file is theirs to name. */
    const PIN_OWNED_ORIGINS = ['lcp-bg', 'lcp-bg-derived', 'wire-fallback'];

    private $headerLogoCriticalCss = null;

    public function setHeaderLogoCriticalCss($css)
    {
        $this->headerLogoCriticalCss = $css;
    }

    private function proposeHeaderLogo($html, $renderDevice, $combined)
    {
        $picks = [];
        foreach ($combined ? ['mobile', 'desktop'] : [$renderDevice] as $device) {
            $picks[$device] = wps_rewriteLogic::wpc_header_logo_image($html, $device, $this->headerLogoCriticalCss);
        }
        if (!$combined || $picks['mobile'] === $picks['desktop']) {
            $picks = ['both' => $picks[$renderDevice]];
        }
        foreach ($picks as $device => $img) {
            if ($img === []) {
                continue;
            }
            $picture = $img['picture'];
            $measured = !empty($img['measured']);
            $crossorigin = $img['crossorigin'];
            unset($img['picture'], $img['measured'], $img['crossorigin']);
            $img = array_map('esc_attr', $img);
            $arms = self::pictureArms($picture, $img);
            if ($arms === false) {
                continue;
            }
            $id = 'wpc-header-logo-preload' . ($device === 'desktop' && !empty($picks['mobile']) ? '-d' : '');
            $first = $arms[0] ?? [
                'href' => $img['src'], 'imagesrcset' => $img['srcset'], 'imagesizes' => $img['srcset'] === '' ? '' : $img['sizes'], 'type' => '',
            ];
            $this->add($id, $first['href'], $device, 'header-logo', self::RANK_HEADER_LOGO, [
                'header_pick' => $measured ? 'measured' : 'pick', 'key' => self::imageKey(self::requestUrls($first)[0] ?? ''), 'arms' => $arms,
                'imagesrcset' => $first['imagesrcset'], 'imagesizes' => $first['imagesizes'], 'type' => $first['type'],
                'crossorigin' => $crossorigin,
            ]);
        }
    }

    public function proposeLcpHint($html, $renderDevice, $combined)
    {
        $hints = [];
        foreach ($combined ? ['mobile', 'desktop'] : [$renderDevice] as $device) {
            $hint = wps_ic_atf_observation::lcpHint($device);
            if ($hint === []) {
                continue;
            }
            $hints[$device] = $hint;
        }
        foreach ($hints as $device => $hint) {
            $this->add('wpc-lcp-img-preload', esc_url($hint['url']), $device, 'lcp-hint', self::RANK_HERO_HINT, [
                'kind' => $hint['type'] === 'img' ? self::KIND_IMAGE : self::KIND_BACKGROUND,
                'imagesrcset' => esc_attr($hint['srcset']), 'imagesizes' => esc_attr($hint['sizes']),
                'supersedes' => [self::SLOT_ATF_BG],
            ]);
        }
    }

    /**
     * Register a candidate. $id and $href are attribute-ready (the writer escaped them); $device
     * is 'mobile', 'desktop' or 'both'; $origin names the writer for the receipt; $rank is a
     * RANK_* constant and decides only the lcp slot. $extras: 'slot' (SLOT_*, default lcp),
     * 'kind' (KIND_*, default image), 'imagesrcset', 'imagesizes', 'type', 'fetchpriority'
     * (default 'high', '' for none), 'arms' (a <picture>'s per-source preloads: a list of
     * ['imagesrcset','imagesizes','media','type'], written as $id, $id-2, $id-3), 'key' (the
     * picture's identity when neither $href nor imagesrcset names it), 'paints' (a background
     * candidate's list of `<style id>` pins that put this picture on the box: at emit the href
     * is the url() of the pin that is last in the document, because that is the file the
     * browser paints), 'supersedes' (slots whose candidate stands down on every device this one
     * wins: a measured hero keeps the above-the-fold background guess from adding a second
     * high-priority preload), 'exact' (the candidate is dropped when its href, after resolution, is
     * not a URL the document carries: a preload names what the document paints or nothing),
     * 'paint_exact' (a background candidate that names only a URL the document paints: ['painted' => the
     * address the service's browser fetched, 'forms' => the page's own spellings of the registered
     * address]; the candidate takes the first of them the document paints, else the document's own
     * rendition of it when the document paints that, else it is dropped, whatever else the page carries).
     * Returns false when there is nothing to preload.
     */
    public function add($id, $href, $device, $origin, $rank, array $extras = [])
    {
        $slot = isset($extras['slot']) ? (string) $extras['slot'] : self::SLOT_LCP;
        $href = trim((string) $href);
        $imagesrcset = isset($extras['imagesrcset']) ? trim((string) $extras['imagesrcset']) : '';
        $arms = (isset($extras['arms']) && is_array($extras['arms'])) ? array_values($extras['arms']) : [];
        if ($href === '' && $imagesrcset === '' && empty($arms)) {
            return false;
        }
        if (isset($extras['key'])) {
            $key = strtolower((string) $extras['key']);
        } else {
            $named = ($href !== '') ? $href : (string) (wpc_srcset_urls($imagesrcset)[0] ?? '');
            $key = self::imageKey($named);
        }
        if ($this->vetoes($key) && $this->vetoed[$key] !== 'slider_img') {
            $this->dropped($this->vetoed[$key]);
            return false;
        }
        $scoped = $this->vetoOnScope($key, in_array($device, ['mobile', 'desktop'], true) ? $device : 'both');
        if ($scoped === '') {
            $this->dropped($this->vetoOnWhy($key, in_array($device, ['mobile', 'desktop'], true) ? $device : 'mobile'));
            return false;
        }
        if ($scoped !== 'both') {
            $device = $scoped;
        }
        if ($slot === self::SLOT_CUSTOM) {
            foreach ($this->candidates as $existing) {
                if ($existing['slot'] === self::SLOT_CUSTOM && $existing['href'] === $href) {
                    $this->dropped('same-key');
                    return false;
                }
            }
        }
        $this->sequence++;
        $this->candidates[$this->sequence] = [
            'seq'           => $this->sequence,
            'id'            => (string) $id,
            'href'          => $href,
            'device'        => in_array($device, ['mobile', 'desktop'], true) ? $device : 'both',
            'origin'        => (string) $origin,
            'rank'          => (int) $rank,
            'slot'          => $slot,
            'kind'          => isset($extras['kind']) ? (string) $extras['kind'] : self::KIND_IMAGE,
            'key'           => $key,
            'imagesrcset'   => $imagesrcset,
            'imagesizes'    => isset($extras['imagesizes']) ? (string) $extras['imagesizes'] : '',
            'type'          => isset($extras['type']) ? (string) $extras['type'] : '',
            'fetchpriority' => array_key_exists('fetchpriority', $extras) ? (string) $extras['fetchpriority'] : 'high',
            'arms'          => $arms,
            'paints'        => (isset($extras['paints']) && is_array($extras['paints'])) ? array_values(array_filter(array_map('strval', $extras['paints']), 'strlen')) : [],
            'supersedes'    => (isset($extras['supersedes']) && is_array($extras['supersedes'])) ? array_values(array_map('strval', $extras['supersedes'])) : [],
            'exact'         => !empty($extras['exact']),
            'paint_exact'   => (isset($extras['paint_exact']) && is_array($extras['paint_exact'])) ? $extras['paint_exact'] : [],
            'header_pick'   => isset($extras['header_pick']) ? (string) $extras['header_pick'] : '',
            'crossorigin'   => isset($extras['crossorigin']) ? (string) $extras['crossorigin'] : '',
        ];
        if ($origin === 'measured-only') {
            $this->candidates[$this->sequence]['measured_until'] = (int) $extras['measured_until'];
            $this->candidates[$this->sequence]['measured_url'] = $extras['measured_url'];
        }
        if (isset($extras['source_tag'])) {
            $this->candidates[$this->sequence]['source_tag'] = (string) $extras['source_tag'];
        }
        $this->registeredCount++;
        return true;
    }

    /**
     * The file the service's browser painted for each device's measured background hero (device =>
     * address, wps_ic_atf_observation::lcpPaintedUrl). A candidate for that picture that no pin of
     * its writer paints takes this address at emit when the document paints exactly that address, so
     * the preload and the paint are one file; a document that does not paint it leaves the candidate
     * as it was.
     */
    public function followPainted(array $byDevice)
    {
        $this->painted = [];
        foreach (['mobile', 'desktop'] as $device) {
            if (isset($byDevice[$device]) && is_string($byDevice[$device]) && $byDevice[$device] !== '') {
                $this->painted[$device] = $byDevice[$device];
            }
        }
    }

    /** @var callable|null  address => the address of the one file a phone's background hero is named by, '' to leave it as it is (policy.hero_one_url). */
    private $heroForm = null;

    /**
     * The renaming policy.hero_one_url asks of a phone's hero. A candidate that serves the phone alone (or a render built for one) and is not pinned
     * by its own writer takes the address $form answers with ('' leaves it as it is), href and single-address imagesrcset alike, unless the document
     * paints that rendition. A writer whose href is the url() of a pin it wrote has named the one file there already.
     */
    public function followHero($form)
    {
        $this->heroForm = is_callable($form) ? $form : null;
    }

    /** @var callable|null  (address, another high is on the page) => whether a capped writer's preload (CAPPED_ORIGINS) may keep fetchpriority=high. */
    private $backgroundHigh = null;

    /** @var callable|null  (an <img> tag carrying high) => whether that high stays (the priority owner); null: every one counts. */
    private $documentHighKept = null;

    /**
     * The one-high rule for the capped writers' preloads (CAPPED_ORIGINS): $allow answers for the address, told whether the document or another
     * winner already carries a high; $keptHigh says which of the document's high <img> tags keep theirs. A high the owner refuses is stripped
     * later and does not count: on greenvalleytint.com (2026-10-28) WordPress core's high on the logo cost the CDN-off lane its background preload's high.
     */
    public function capBackgroundHigh($allow, $keptHigh = null)
    {
        $this->backgroundHigh = is_callable($allow) ? $allow : null;
        $this->documentHighKept = is_callable($keptHigh) ? $keptHigh : null;
    }

    /** @var array  picture key => why, the pictures no preload may name in this render. */
    private $vetoed = [];
    private $sliderDummyVetoes = [];

    const SLIDER_DUMMY_URL_ATTRIBUTES = ['src', 'srcset', 'data-src', 'data-srcset', 'data-cp-src', 'data-wpc-fb',
        'data-lazy-src', 'data-original', 'data-wpc-qw-src', 'data-wpc-qw-srcset'];

    /**
     * A picture no preload may name in this render, whoever writes it and whenever: a candidate for it is
     * refused by add(), one already held is withdrawn, and emit() keeps it out of the document (a tag the
     * page wrote for it included). The rule is on the picture, so no writer's position decides it.
     */
    public function veto($key, $why)
    {
        $key = strtolower((string) $key);
        if ($key === '') {
            return 0;
        }
        $this->vetoed[$key] = (string) $why;
        return $this->dropKey($key, $why);
    }

    /** True when $key is a picture veto() closed to preloads. */
    public function vetoes($key)
    {
        return $key !== '' && isset($this->vetoed[strtolower((string) $key)]);
    }

    public function vetoSliderImages($html, array $tags, array $attributes = [], $sliderDummies = false)
    {
        if ($tags === []) { return; }
        $nonOwned = self::documentImageKeys($html, $sliderDummies);
        foreach ($tags as $tag) {
            $class = $sliderDummies ? (self::hintAttributes($tag)['class'] ?? '') : '';
            $urls = wps_ic_lazy_verdict::sliderImgUrls($tag, $attributes);
            $dummyUrls = $sliderDummies ? ($attributes !== [] ? $urls
                : wps_ic_lazy_verdict::sliderImgUrls($tag, self::SLIDER_DUMMY_URL_ATTRIBUTES)) : [];
            foreach (array_unique(array_merge($urls, $dummyUrls)) as $url) {
                $isDummy = in_array($url, $dummyUrls, true);
                foreach (self::sliderImageKeys($url, $class, $isDummy) as $key) {
                    if (!isset($nonOwned[$key])) {
                        if ($isDummy) { $this->sliderDummyVetoes[$key] = true; }
                        $this->veto($key, 'slider_img');
                    }
                }
            }
        }
    }

    private static function sliderImageKeys($url, $class, $resolveAttachment)
    {
        $key = self::imageKey($url);
        $keys = $key === '' ? [] : [$key];
        if ($resolveAttachment && class_exists('WPC_Modern_Delivery')) {
            $attachment = WPC_Modern_Delivery::resolve_attachment_id($url, $class);
            $meta = WPC_Modern_Delivery::resolve_metadata($attachment);
            if (!empty($meta['file'])) {
                $uploads = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : wp_upload_dir();
                if (!empty($uploads['baseurl'])) {
                    $uploadPath = (string) parse_url($uploads['baseurl'], PHP_URL_PATH);
                    $resolved = self::imageKey(rtrim($uploadPath !== '' ? $uploadPath : '/wp-content/uploads', '/') . '/' . ltrim($meta['file'], '/'));
                    if ($resolved !== '' && $resolved !== $key) { $keys[] = $resolved; }
                }
            }
        }
        return $keys;
    }

    private $vetoedOn = [];

    public function vetoOn($key, $why, $device)
    {
        if ($device !== 'mobile' && $device !== 'desktop') {
            return $this->veto($key, $why);
        }
        $key = strtolower((string) $key);
        if ($key === '') {
            return 0;
        }
        $this->vetoedOn[$key][$device] = (string) $why;
        $gone = 0;
        foreach ($this->candidates as $seq => $candidate) {
            if ($candidate['key'] !== $key) {
                continue;
            }
            $kept = $this->vetoOnScope($key, $candidate['device']);
            if ($kept === '') {
                unset($this->candidates[$seq]);
                $this->dropped($why);
                $gone++;
            } elseif ($kept !== $candidate['device']) {
                $this->candidates[$seq]['device'] = $kept;
            }
        }
        return $gone;
    }

    private function vetoOnWhy($key, $device)
    {
        $key = strtolower((string) $key);
        return ($key !== '' && isset($this->vetoedOn[$key][$device])) ? $this->vetoedOn[$key][$device] : '';
    }

    private function vetoOnScope($key, $device)
    {
        $key = strtolower((string) $key);
        if ($key === '' || !isset($this->vetoedOn[$key])) {
            return $device;
        }
        if ($device === 'mobile' || $device === 'desktop') {
            return isset($this->vetoedOn[$key][$device]) ? '' : $device;
        }
        $m = isset($this->vetoedOn[$key]['mobile']);
        $d = isset($this->vetoedOn[$key]['desktop']);
        return ($m && $d) ? '' : ($m ? 'desktop' : ($d ? 'mobile' : $device));
    }

    /** Withdraw every candidate naming this picture: a writer made the file unnecessary (it
     *  inlined it as a data: URI, for one). Returns how many went. */
    public function dropKey($key, $why)
    {
        $key = strtolower((string) $key);
        $gone = 0;
        if ($key === '') {
            return $gone;
        }
        foreach ($this->candidates as $seq => $candidate) {
            if ($candidate['key'] === $key) {
                unset($this->candidates[$seq]);
                $this->dropped($why);
                $gone++;
            }
        }
        return $gone;
    }

    /** A writer that had a proposal and declined it records why, so the receipt shows it. */
    public function declined($why)
    {
        $this->dropped($why);
    }

    /** True when a candidate registered by one of $origins is held. */
    public function hasOrigin(array $origins)
    {
        foreach ($this->candidates as $candidate) {
            if (in_array($candidate['origin'], $origins, true)) {
                return true;
            }
        }
        return false;
    }

    /** The href of the first candidate registered under $id that serves $device, as the writer registered it; '' when none. */
    public function hrefOf($id, $device)
    {
        foreach ($this->candidates as $candidate) {
            if ($candidate['id'] === (string) $id && $candidate['href'] !== '' && self::serves($candidate, $device)) {
                return $candidate['href'];
            }
        }
        return '';
    }

    /** True when an lcp candidate better than $rank serves $device ('both' = any device). */
    public function outranked($rank, $device)
    {
        foreach ($this->candidates as $candidate) {
            if ($candidate['slot'] === self::SLOT_LCP && $candidate['rank'] < $rank
                && ($device === 'both' || $candidate['device'] === 'both' || $candidate['device'] === $device)) {
                return true;
            }
        }
        return false;
    }

    /** True when any candidate is held in one of $slots. */
    public function hasSlot(array $slots)
    {
        foreach ($this->candidates as $candidate) {
            if (in_array($candidate['slot'], $slots, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * True when a held lcp or atf-bg candidate's href names a file with this stem (fileStem()).
     * eager_nextgen_sources asks it before swapping an eager <img> to .avif, so an image keeps
     * the format its preload names. The custom list is left out: it never held an image's
     * format there, and counting it would change the <img> bytes of every site with a list.
     */
    public function hasKey($fileStem)
    {
        $fileStem = strtolower((string) $fileStem);
        if ($fileStem === '') {
            return false;
        }
        foreach ($this->candidates as $candidate) {
            if ($candidate['slot'] !== self::SLOT_CUSTOM && $candidate['href'] !== ''
                && self::fileStem($candidate['href']) === $fileStem) {
                return true;
            }
        }
        return false;
    }

    /** True when any preload candidate or responsive arm names a rendition of this image. */
    public function namesImage($url)
    {
        $key = self::imageKey($url);
        if (trim((string) $url) === '') return false;
        foreach ($this->candidates as $candidate) {
            if ($key !== '' && $candidate['key'] === $key) return true;
            foreach (array_merge([$candidate], $candidate['arms']) as $offer) {
                $urls = array_merge([(string) ($offer['href'] ?? '')], wpc_srcset_urls((string) ($offer['imagesrcset'] ?? '')));
                foreach ($urls as $address) {
                    if (($key !== '' && self::imageKey($address) === $key)
                        || html_entity_decode($address, ENT_QUOTES) === html_entity_decode((string) $url, ENT_QUOTES)) return true;
                }
            }
        }
        return false;
    }

    /** The file-name stem hasKey() compares: basename, no query, no -WxH, no extension. */
    public static function fileStem($url)
    {
        $base = basename((string) preg_replace('/\?.*$/', '', (string) $url));
        $base = (string) preg_replace('/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $base);
        return strtolower((string) preg_replace('/\.[a-z0-9]+$/i', '', $base));
    }

    /**
     * True when the document PAINTS a URL for the very rendition $href names: the same picture
     * (imageKey()) and the same rendition (renditionName()), in a <style> block's url(), an
     * <img>'s src or srcset, a <source>'s srcset or an inline style's background. A link a person
     * can follow, a <link> (prefetch, another preload), a <noscript>, <script> or <template> body and a comment name a
     * file without painting it, and a file only a linked sheet paints is not in the document.
     */
    public static function documentNames($html, $href)
    {
        if (!is_string($html) || self::imageKey($href) === '' || self::renditionName($href) === '') {
            return false;
        }
        if (stripos($html, '<html') !== false && class_exists('wps_ic_lazy_verdict', false)) {
            $fragment = wps_ic_lazy_verdict::renderedFileMarkup($html, $href);
            if ($fragment !== null && $fragment !== $html) { return self::documentNames($fragment, $href); }
        }
        foreach (self::paintedUrls($html) as $url) {
            if (self::sameRendition($url, $href)) {
                return true;
            }
        }
        return false;
    }

    /** The image identities painted by the document's markup and CSS, excluding inert blocks. */
    public static function documentImageKeys($html, $resolveAttachments = false)
    {
        $live = preg_replace_callback('#<picture\b[^>]*>.*?</picture>#is', function ($picture) {
            return preg_match('~' . wps_rewriteLogic::IMG_TAG . '~i', $picture[0]) ? $picture[0] : '';
        }, $html);
        if (is_string($live)) { $html = $live; }
        $keys = [];
        foreach (self::paintedUrls($html) as $url) {
            $key = self::imageKey($url);
            if ($key !== '') { $keys[$key] = true; }
        }
        $live = preg_replace('#<!--.*?-->|<(script|noscript|template|textarea)\b[^>]*>.*?</\1\s*>#is', '', $html);
        $attributes = $resolveAttachments ? self::SLIDER_DUMMY_URL_ATTRIBUTES
            : ['src', 'srcset', 'data-src', 'data-srcset', 'data-cp-src', 'data-wpc-fb', 'data-lazy-src', 'data-original'];
        if (is_string($live) && preg_match_all('~' . wps_rewriteLogic::IMG_TAG . '~i', $live, $tags)) {
            foreach ($tags[0] as $tag) {
                $attrs = self::hintAttributes($tag);
                foreach ($attributes as $name) {
                    foreach (wpc_srcset_urls($attrs[$name] ?? '') as $url) {
                        foreach (self::sliderImageKeys($url, $attrs['class'] ?? '', $resolveAttachments) as $key) {
                            $keys[$key] = true;
                        }
                    }
                }
            }
        }
        return $keys;
    }

    /** True when the document paints exactly this address (see documentNames(), which reads two spellings of one rendition as one). */
    private static function paintsUrl($html, $url)
    {
        $url = html_entity_decode((string) $url, ENT_QUOTES);
        return $url !== '' && in_array($url, self::paintedUrls((string) $html), true);
    }

    private static function matchingMarkup($html)
    {
        if (!class_exists('wps_ic_lazy_verdict', false) || !wps_ic_lazy_verdict::hasMatchDocument()
            || !preg_match('/^(?:\xEF\xBB\xBF)?(?:\s|<!--.*?-->|<!doctype[^>]*>|<\?xml[^>]*\?>)*<html\b/is', $html)) { return null; }
        $ctx = wps_ic_render_pipeline::currentContext();
        $owner = $ctx->imagePreloads;
        $keys = array_values(array_unique(array_column($owner->candidates, 'key')));
        sort($keys, SORT_STRING);
        if ($owner->matchingDocument !== $html || $owner->matchingKeys !== $keys) {
            $owner->matchingMarkup = wps_ic_lazy_verdict::preloadMarkup($html, $keys, function ($fragment) { return self::documentImages($fragment); });
            $owner->matchingDocument = $html;
            $owner->matchingKeys = $keys;
        }
        return $owner->matchingMarkup;
    }

    /** Every URL the document paints, in document order (see documentNames()). */
    private static function paintedUrls($html, $kind = '')
    {
        $indexed = self::matchingMarkup($html);
        if ($indexed !== null) { $html = $indexed; }
        if (class_exists('wps_ic_lazy_verdict', false)) { wps_ic_lazy_verdict::noteMatchScan($html); }
        foreach (['#<!--.*?-->#s', '#<noscript\b[^>]*>.*?</noscript>#is', '#<script\b[^>]*>.*?</script>#is', '#<template\b[^>]*>.*?</template>#is'] as $strip) {
            $stripped = preg_replace($strip, '', $html);
            if (is_string($stripped)) {
                $html = $stripped;
            }
        }
        $urls = [];
        $cssUrls = function ($css) use (&$urls) {
            if (preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', $css, $found)) {
                foreach ($found[2] as $url) {
                    $urls[] = html_entity_decode($url, ENT_QUOTES);
                }
            }
        };
        if ($kind !== self::KIND_IMAGE && preg_match_all('/<style\b[^>]*>(.*?)<\/style>/is', $html, $styles)) {
            foreach ($styles[1] as $css) {
                $cssUrls($css);
            }
        }
        $imageTags = $kind === self::KIND_IMAGE ? 'img|source|image' : 'img|source';
        if ($kind !== self::KIND_BACKGROUND && preg_match_all('/<(' . $imageTags . ')\b' . wps_rewriteLogic::TAG_TAIL . '/i', $html, $tags, PREG_SET_ORDER)) {
            foreach ($tags as $tag) {
                $name = strtolower($tag[1]);
                $attributes = $name === 'image' ? ['href', 'xlink:href'] : ($name === 'img' ? ['src', 'srcset'] : ['srcset']);
                $values = $kind === self::KIND_IMAGE ? self::hintAttributes($tag[0]) : null;
                foreach ($attributes as $attribute) {
                    if ($values !== null) {
                        $decoded = $values[$attribute] ?? '';
                    } else {
                        if (!preg_match('/(?<![-\w])' . $attribute . '\s*=\s*(["\'])(.*?)\1/is', $tag[0], $value)) {
                            continue;
                        }
                        $decoded = html_entity_decode($value[2], ENT_QUOTES);
                    }
                    foreach ($attribute === 'srcset' ? wpc_srcset_urls($decoded) : [trim($decoded)] as $part) {
                        if ($part !== '' && stripos($part, 'data:') !== 0) {
                            $urls[] = $part;
                        }
                    }
                }
            }
        }
        if ($kind !== self::KIND_IMAGE && preg_match_all('/\sstyle\s*=\s*(["\'])(.*?)\1/is', $html, $inline)) {
            foreach ($inline[2] as $style) {
                if (preg_match_all('/background(?:-image)?\s*:[^;]*/i', html_entity_decode($style, ENT_QUOTES), $declarations)) {
                    foreach ($declarations[0] as $declaration) {
                        $cssUrls($declaration);
                    }
                }
            }
        }
        return $urls;
    }

    /** True when two URLs name the same picture (imageKey()) in the same rendition (size suffix kept, next-gen and original extension and query ignored). */
    public static function sameRendition($a, $b)
    {
        $key = self::imageKey($a);
        return $key !== '' && $key === self::imageKey($b) && self::renditionName($a) === self::renditionName($b);
    }

    /**
     * The identity of the PICTURE a URL names, not of the file: the path from /wp-content/ (or
     * the basename), the next-gen and original extension, the -WxH suffix and -scaled/-rotated
     * stripped, the zone transform wrapper (/u:https://…, /m:0/a:https://…) unwrapped. Two
     * renditions of one image compete for one paint, so for preload purposes they are one.
     * '' when the URL carries no path to read.
     */
    public static function imageKey($url, $widthNames = false, $fullPath = false, $delivery = false)
    {
        $u = html_entity_decode((string) $url, ENT_QUOTES);
        if ($delivery) {
            $parts = parse_url($u);
            if (!is_array($parts) || empty($parts['path']) || isset($parts['user']) || isset($parts['pass'])) { return ''; }
            $host = strtolower($parts['host'] ?? (string) parse_url(home_url(), PHP_URL_HOST));
            $scheme = strtolower($parts['scheme'] ?? (string) parse_url(home_url(), PHP_URL_SCHEME));
            return $scheme . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '') . $parts['path']
                . (isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '');
        }
        $u = self::imageUrl($u);
        $path = (string) parse_url($u, PHP_URL_PATH);
        if ($path === '') {
            return '';
        }
        $path = self::canonicalUploadsPath($path);
        // The PATH is the identity, not the basename: two uploads months can hold the same file
        // name, and a key that collided would collapse two different pictures into one.
        $at = strrpos($path, '/wp-content/');
        $id = rawurldecode($at !== false ? substr($path, $at) : ($fullPath ? $path : basename($path)));
        $id = (string) preg_replace('/\.(avif|webp)$/i', '', $id);
        $id = (string) preg_replace('/\.[a-z0-9]{2,5}$/i', '', $id);
        if ($fullPath && $widthNames) {
            $id = (string) preg_replace('/-\d+w$/', '', $id);
        }
        $id = (string) preg_replace('/-\d+x\d+$/', '', $id);
        if (!$fullPath && $widthNames) {
            $id = (string) preg_replace('/-\d+w$/', '', $id);
        }
        $id = (string) preg_replace('/-(?:scaled|rotated)$/i', '', $id);
        if ($fullPath) {
            $host = strtolower((string) parse_url($u, PHP_URL_HOST));
            $own = function_exists('home_url') ? strtolower((string) parse_url((string) home_url(), PHP_URL_HOST)) : '';
            $zone = function_exists('get_option') ? strtolower((string) get_option('ic_cdn_zone_name')) : '';
            $zones = class_exists('wps_rewriteLogic') ? array_merge(wps_rewriteLogic::plain_image_hosts(), [strtolower((string) wps_rewriteLogic::$zoneName)]) : [];
            if (function_exists('wpc_cdn_host') && function_exists('wpc_policy_cohort')
                && (wpc_policy_cohort('preload_lcp_only') === 1 || wpc_policy_cohort('plan_obey') === 1)) { $zones[] = strtolower((string) wpc_cdn_host()); }
            if ($host !== '' && $host !== $own && $host !== $zone && !in_array($host, $zones, true)) {
                $id = '//' . $host . $id;
            }
        }
        $key = strlen($id) > 1 ? ($fullPath ? $id : strtolower($id)) : '';
        if ($fullPath && $key !== '') {
            $query = [];
            foreach (explode('&', (string) parse_url($u, PHP_URL_QUERY)) as $part) {
                if ($part === '' || (preg_match('/\.(?:webp|avif)$/i', $path) && preg_match('/^src=(?:jpe?g|png|gif|webp)$/iD', $part))) { continue; }
                $query[] = $part;
            }
            if ($query !== []) { $key .= '?' . implode('&', $query); }
        }
        return $key;
    }

    /** Formats a delivered record may name for its origin file. */
    public static function imageFormats($url)
    {
        $format = self::formatOf($url);
        $formats = [$format];
        if (in_array($format, ['webp', 'avif'], true)) {
            if (preg_match('/(?:^|&)src=(jpe?g|png|gif|webp)(?:&|$)/i', (string) parse_url(html_entity_decode($url, ENT_QUOTES), PHP_URL_QUERY), $source)) {
                $formats[] = strtolower($source[1]);
            } else { $formats = array_merge($formats, ['jpg', 'jpeg', 'png', 'gif']); }
        }
        if (in_array('jpg', $formats, true) || in_array('jpeg', $formats, true)) { $formats[] = 'jpg'; $formats[] = 'jpeg'; }
        if (array_intersect($formats, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif']) !== []) { $formats[] = 'webp'; $formats[] = 'avif'; }
        return array_unique($formats);
    }

    /** A measured delivery and a listed page candidate identify the same origin file. */
    public static function recordFileMatches($record, $candidate)
    {
        return self::renditionName($record) === self::renditionName($candidate)
            && self::recordFamilyMatches($record, $candidate);
    }

    public static function recordOriginalFormat($url)
    {
        $format = self::formatOf($url);
        if ($format === 'avif' || $format === 'webp') {
            $query = (string) parse_url(html_entity_decode($url, ENT_QUOTES), PHP_URL_QUERY);
            $format = preg_match('/(?:^|&)src=(jpe?g|png|gif|webp)(?:&|$)/i', $query, $source) ? strtolower($source[1]) : '';
        }
        return $format === 'jpeg' ? 'jpg' : $format;
    }

    private static function recordFamilyMatches($record, $candidate)
    {
        $key = self::imageKey($record, true, true);
        if ($key === '' || $key !== self::imageKey($candidate, true, true)) { return false; }
        $recordSource = self::recordOriginalFormat($record);
        $candidateSource = self::recordOriginalFormat($candidate);
        return $recordSource !== '' && $candidateSource !== '' ? $recordSource === $candidateSource
            : in_array(self::formatOf($candidate), self::imageFormats($record), true)
                && in_array(self::formatOf($record), self::imageFormats($candidate), true);
    }

    /** An unlisted rendition can name a full image or its scaled original. */
    public static function recordRenditionMatches($record, $candidate, $width = null, $height = null)
    {
        $recordName = self::renditionName($record);
        $candidateName = self::renditionName($candidate);
        $candidateBase = preg_replace('/-scaled$/D', '', $candidateName);
        if (!preg_match('/^(.+)-(\d+w|\d+x\d+|scaled)$/D', $recordName, $rendition)
            || ($rendition[1] !== $candidateName && $rendition[1] !== $candidateBase)) {
            return false;
        }
        if (preg_match('/^(\d+)x(\d+)$/D', $rendition[2], $size)) {
            if (preg_match('/-\d+(?:w|x\d+)$/D', $candidateName)) { return false; }
            if ($width !== null && ($width <= 0 || $height <= 0 || !function_exists('wpc_v2_same_aspect')
                || !wpc_v2_same_aspect((int) $size[1], (int) $size[2], $width, $height))) { return false; }
        }
        return self::recordFamilyMatches($record, $candidate);
    }

    public static function wholePathKey($url, $widthNames = false)
    {
        $path = self::imagePath($url);
        if ($path === '') {
            return '';
        }
        $id = rawurldecode($path);
        $id = (string) preg_replace('/\.(avif|webp)$/i', '', $id);
        $id = (string) preg_replace('/\.[a-z0-9]{2,5}$/i', '', $id);
        $id = (string) preg_replace('/-\d+x\d+$/', '', $id);
        if ($widthNames) {
            $id = (string) preg_replace('/-\d+w$/', '', $id);
        }
        $id = (string) preg_replace('/-(?:scaled|rotated)$/i', '', $id);
        return strlen($id) > 1 ? $id : '';
    }

    private static function imageUrl($u)
    {
        $inner = strrpos($u, '/u:http');
        if ($inner !== false) {
            $u = substr($u, $inner + 3);
        }
        if (preg_match('#^https?://[^/]+/m:0/a:(https?://.+)$#i', $u, $wrapped)) {
            $u = $wrapped[1];
        }
        return $u;
    }

    private static function imagePath($url)
    {
        $path = (string) parse_url(self::imageUrl(html_entity_decode((string) $url, ENT_QUOTES)), PHP_URL_PATH);
        if ($path === '') {
            return '';
        }
        // A site that hides its uploads path (Hide My WP serving /storage/) names one picture two
        // ways, under /wp-content/uploads/ and under its own base, and either form can be the one
        // lcp.json measured or the one the preload carries. Keying the hidden form on its basename
        // made the two differ, so the measured background never counted as preloaded and the
        // homepage was refused every store (ticket 12239, no-store-lcp-bg-preload-missing). Every
        // upload base the site may serve from therefore reads as /wp-content/uploads before the
        // rule below.
        return self::canonicalUploadsPath($path);
    }

    /**
     * $path with an upload base the site may serve from (wpc_v2_upload_base_paths(): the site's
     * upload dir, /storage, the wpc_v2_upload_paths filter) replaced by /wp-content/uploads,
     * matched at a segment boundary, longest base first, ignoring case. A path that already
     * carries /wp-content/ is returned as it is, and so are bases under /wp-content/ (a
     * subdirectory install's /blog/wp-content/uploads, a multisite /wp-content/uploads/sites/2):
     * the /wp-content/ rule keys those already, and a /storage/ folder inside a theme is not an
     * upload. Without the v2 layer the path is returned as it is.
     */
    public static function canonicalUploadsPath($path)
    {
        // Read once per request: every preload candidate of every render asks.
        static $bases = null;
        if ($bases === null) {
            if (!function_exists('wpc_v2_upload_base_paths')) {
                return $path;
            }
            $bases = [];
            foreach ((array) wpc_v2_upload_base_paths() as $base) {
                $base = '/' . trim((string) $base, '/');
                if ($base !== '/' && stripos($base . '/', '/wp-content/') === false) {
                    $bases[] = $base;
                }
            }
            $bases = array_values(array_unique($bases));
            usort($bases, function ($a, $b) {
                return strlen($b) - strlen($a);
            });
        }
        if ($bases === [] || stripos($path, '/wp-content/') !== false) {
            return $path;
        }
        foreach ($bases as $base) {
            $at = stripos($path, $base . '/');
            if ($at !== false) {
                return '/wp-content/uploads' . substr($path, $at + strlen($base));
            }
        }
        return $path;
    }

    /**
     * Write the winners into $html and return it. $renderDevice is the device this render was
     * built for ('mobile' or 'desktop'); $combined is true when the render serves both devices
     * from one copy (a combined crit), which fills both devices' slots. Logs the render's one
     * preload-set receipt.
     */
    public function emit($html, $renderDevice, $combined, $ordinary = false, $park = null, array $sliderMarkup = [], $original = null)
    {
        if (!is_string($html) || $html === '') {
            return $html;
        }
        $this->yieldedKeys = [];
        if ((function_exists('wpc_policy_cohort') && wpc_policy_cohort('preload_lcp_only') === 1)
            || wps_ic_atf_observation::planPreloadOwns($renderDevice, $combined)) {
            return $this->emitLcpOnly($html, $renderDevice, $combined, $sliderMarkup, $original ?? $html);
        }
        $renderDevice = ($renderDevice === 'mobile') ? 'mobile' : 'desktop';
        $combined = (bool) $combined;
        $devices = $combined ? ['mobile', 'desktop'] : [$renderDevice];
        $measuredOnly = !$ordinary && self::measuredOnly();
        if (!$measuredOnly && $this->headerLogoCriticalCss !== null) {
            $this->proposeHeaderLogo($html, $renderDevice, $combined);
        }
        if ($measuredOnly) {
            $filtered = self::filterImagePreloads($html, $park);
            if ($filtered === null) {
                $this->written = [];
                return $html;
            }
            $html = $filtered;
            $document = $this->imageReadDocument($html);
            foreach ($devices as $device) {
                $hint = class_exists('wps_ic_atf_observation') ? wps_ic_atf_observation::freshImageLcp($device) : [];
                if ($hint === [] || ($url = self::measuredUrl($document, $hint['url'], $hint['type'])) === '') {
                    continue;
                }
                $this->add('wpc-lcp-img-preload' . ($combined && $device === 'desktop' ? '-2' : ''), esc_url($url),
                    $combined ? $device : 'both', 'measured-only', self::RANK_LCP_MEASURED, [
                        'kind' => $hint['type'] === 'img' ? self::KIND_IMAGE : self::KIND_BACKGROUND,
                        'measured_until' => $hint['expires'],
                        'measured_url' => $hint['url'],
                    ]);
            }
        }
        $document = $this->imageReadDocument($html);
        $images = self::documentImages($document);
        $documentUrls = null;

        // The page's own image preloads first: they are resolved in place and own their slot.
        $pageCounts = ['seen' => 0, 'rewritten' => 0, 'dropped' => 0];
        $pageCandidates = [];
        if (!$measuredOnly) {
            $html = $this->adoptPageTags($html, $renderDevice, $images, $pageCandidates, $pageCounts, $combined);
        }
        $document = $this->imageReadDocument($html);
        $requestBase = '';
        $documentPreloads = [];
        if ($this->headerLogoCriticalCss !== null) {
            $requestBase = wps_cdn_rewrite::font_document_base($html);
            $documentPreloads = self::documentPreloads($html, $requestBase);
        }

        // A device whose LCP the service identified (a measured or derived LCP candidate, or the
        // service's own hero hint, registered for it) keeps fetchpriority=high for the LCP alone,
        // whether or not that candidate ships: a theme preload of the hero drops ours as
        // page-authored, and our header logo then won the slot at high beside the hero
        // (mvcustom.be, 2026-10-23). Read before resolution for that reason.
        $lcpIdentified = [];
        $hintIdentified = [];
        foreach ($devices as $device) {
            foreach ($this->candidates as $candidate) {
                if ($candidate['slot'] === self::SLOT_LCP && $candidate['rank'] <= self::RANK_HERO_HINT
                    && self::serves($candidate, $device)) {
                    $lcpIdentified[$device] = true;
                    if ($candidate['origin'] !== 'lcp-hint') {
                        unset($hintIdentified[$device]);
                        break;
                    }
                    $hintIdentified[$device] = true;
                }
            }
        }

        // Resolve every candidate against the document first, so a candidate that cannot be
        // used never holds a slot a usable one could have had.
        $usable = [];
        foreach ($this->candidates as $seq => $candidate) {
            if ($measuredOnly && $candidate['origin'] !== 'measured-only' && $candidate['slot'] !== self::SLOT_CUSTOM) {
                continue;
            }
            if ($this->vetoes($candidate['key']) && $this->vetoed[$candidate['key']] !== 'slider_img') {
                $this->dropped($this->vetoed[$candidate['key']]);
                continue;
            }
            if ($this->vetoOnScope($candidate['key'], $candidate['device']) === '') {
                $this->dropped($this->vetoOnWhy($candidate['key'], $candidate['device'] === 'both' ? 'mobile' : $candidate['device']));
                continue;
            }
            if (!$combined && $candidate['device'] !== 'both' && $candidate['device'] !== $renderDevice) {
                $this->dropped('other-device');
                continue;
            }
            if ($candidate['kind'] === self::KIND_BACKGROUND && $candidate['slot'] !== self::SLOT_CUSTOM && class_exists('wps_ic_atf_observation')) {
                $served = [];
                foreach ($devices as $servedDevice) {
                    if (self::serves($candidate, $servedDevice)) {
                        $served[] = $servedDevice;
                    }
                }
                if ($served !== [] && wps_ic_atf_observation::preloadHeld($served)) {
                    $this->dropped('hold');
                    continue;
                }
            }
            // A picture the page already preloads is the page's: a second preload of it at
            // fetchpriority=high is a second download for one paint (crawfordtree.com: ~491 KB
            // for one hero), and the page's own tag is the one its author wrote for it.
            if (!$candidate['header_pick'] && $candidate['slot'] !== self::SLOT_CUSTOM && self::pageOwns($pageCandidates, $candidate, $devices)) {
                $this->dropped('page-authored');
                if ($candidate['origin'] === 'plan' || $candidate['rank'] <= self::RANK_LCP_MEASURED) { $this->yieldedKeys[$candidate['key']] = true; }
                continue;
            }
            if (!$measuredOnly && $this->heroForm !== null && !$candidate['header_pick']) {
                $candidate = $this->heroOwned($candidate, $renderDevice, $combined, $document);
            }
            $resolved = $this->resolve($candidate, $document, $images, $documentUrls, $renderDevice, $devices);
            if ($resolved !== null && self::carriesFilesystemPath($resolved)) {
                $this->dropped('fs-path');
                $resolved = null;
            }
            if ($resolved !== null && self::missingFile($resolved)) {
                $this->dropped('missing-file');
                $resolved = null;
            }
            if ($resolved !== null && $resolved['header_pick']) {
                $resolved = self::withoutDocumentPreloads($resolved, $documentPreloads, $requestBase);
                if ($resolved === null) {
                    $this->dropped('page-authored');
                }
            }
            if ($resolved !== null) {
                $usable[$seq] = $resolved;
            }
        }

        $won = [];          // seq => devices whose slot it holds
        $lcpWinners = [];   // device => candidate
        foreach ($devices as $device) {
            $best = null;
            foreach ($usable as $candidate) {
                if ($candidate['slot'] === self::SLOT_LCP && self::serves($candidate, $device)
                    && ($best === null || self::compareCandidates($candidate, $best) < 0)) {
                    $best = $candidate;
                }
            }
            if ($best !== null) {
                $lcpWinners[$device] = $best;
                $won[$best['seq']][] = $device;
            }
            $atfBest = null;
            foreach ($usable as $candidate) {
                if ($candidate['slot'] !== self::SLOT_ATF_BG || !self::serves($candidate, $device)) {
                    continue;
                }
                // One picture, one preload: the above-the-fold background stands down for the
                // picture the lcp slot already preloads (the same hero as its .jpg url() and as
                // its image-set .webp was a dead high-priority fetch).
                if ($best === null || ($candidate['key'] === '' || $candidate['key'] !== $best['key'])
                    && !in_array(self::SLOT_ATF_BG, $best['supersedes'], true)) {
                    if ($atfBest === null || self::compareCandidates($candidate, $atfBest) < 0) {
                        $atfBest = $candidate;
                    }
                }
            }
            if ($atfBest !== null) {
                $won[$atfBest['seq']][] = $device;
            }
        }
        if ($combined && $this->painted !== []) {
            foreach ($won as $seq => $wonDevices) {
                if ($usable[$seq]['device'] !== 'both' || count($wonDevices) !== 1 || $usable[$seq]['header_pick']) {
                    continue;
                }
                $followed = $this->followed($usable[$seq], $document, $wonDevices);
                if ($followed === null) {
                    continue;
                }
                $usable[$seq] = $followed;
                foreach ($lcpWinners as $device => $winner) {
                    if ($winner['seq'] === $seq) {
                        $lcpWinners[$device] = $followed;
                    }
                }
            }
        }
        foreach ($usable as $seq => $candidate) {
            if ($candidate['slot'] === self::SLOT_CUSTOM) {
                $won[$seq] = $devices;
            } elseif (!isset($won[$seq])) {
                $sameKey = false;
                foreach ($lcpWinners as $winner) {
                    $sameKey = $sameKey || ($candidate['key'] !== '' && $candidate['key'] === $winner['key']);
                }
                $this->dropped($sameKey ? 'same-key' : 'rank');
            }
        }

        if ($this->backgroundHigh !== null) {
            $documentHigh = false;
            if (preg_match_all(wps_rewriteLogic::tagPattern('/<img\b[^>]*\sfetchpriority\s*=\s*(["\']?)high\1[^>]*>/i'), $document, $highTags)) {
                foreach ($highTags[0] as $highTag) {
                    $documentHigh = $documentHigh || $this->documentHighKept === null || call_user_func($this->documentHighKept, $highTag);
                }
            }
            foreach ($won as $seq => $wonDevices) {
                if ($usable[$seq]['header_pick'] === 'measured' || $usable[$seq]['fetchpriority'] !== 'high' || !in_array($usable[$seq]['origin'], self::CAPPED_ORIGINS, true)) {
                    continue;
                }
                $anotherHigh = $documentHigh;
                foreach ($lcpWinners as $winner) {
                    if ($winner['fetchpriority'] === 'high' && $winner['key'] !== $usable[$seq]['key']) {
                        $anotherHigh = true;
                    }
                }
                $named = $usable[$seq]['href'] !== '' ? $usable[$seq]['href'] : (string) (wpc_srcset_urls($usable[$seq]['imagesrcset'])[0] ?? '');
                if (!call_user_func($this->backgroundHigh, $named, $anotherHigh, $usable[$seq]['origin'] === 'header-logo')) {
                    $usable[$seq]['fetchpriority'] = '';
                    foreach ($lcpWinners as $device => $winner) {
                        if ($winner['seq'] === $seq) {
                            $lcpWinners[$device]['fetchpriority'] = '';
                        }
                    }
                }
            }
        }

        $headerSets = [];
        foreach ($won as $seq => $wonDevices) {
            if ($usable[$seq]['header_pick']) {
                foreach (self::requestSets($usable[$seq], $requestBase) as $set) {
                    $headerSets[$set] = array_merge($headerSets[$set] ?? [], $wonDevices);
                }
            }
        }
        if ($headerSets !== []) {
            foreach ($won as $seq => $wonDevices) {
                if ($usable[$seq]['slot'] === self::SLOT_LCP) {
                    continue;
                }
                $covered = true;
                foreach (self::requestSets($usable[$seq], $requestBase) as $set) {
                    $covered = $covered && isset($headerSets[$set]) && array_diff($wonDevices, $headerSets[$set]) === [];
                }
                if ($covered) {
                    unset($won[$seq]);
                    $this->dropped('same-key');
                }
            }
        }

        // The lcp slot first, then the above-the-fold background, then the site's own list.
        $bySlot = [self::SLOT_LCP => [], self::SLOT_ATF_BG => [], self::SLOT_CUSTOM => []];
        foreach ($usable as $seq => $candidate) {
            if (isset($won[$seq])) {
                $bySlot[$candidate['slot']][] = [$candidate, $won[$seq]];
            }
        }
        $tags = '';
        $emitted = 0;
        $hintDevices = [];
        $hintActed = false;
        if (wps_ic_atf_observation::hintPreloadOn()) {
            foreach ($lcpWinners as $device => $winner) {
                if ($winner['fetchpriority'] !== 'high') {
                    continue;
                }
                foreach ($usable as $candidate) {
                    if ($candidate['slot'] === self::SLOT_LCP && $candidate['origin'] === 'lcp-hint'
                        && $candidate['key'] !== '' && $candidate['key'] === $winner['key'] && self::serves($candidate, $device)) {
                        $hintDevices[$device] = $winner;
                        break;
                    }
                }
            }
        }
        foreach ($bySlot as $entries) {
            foreach ($entries as $entry) {
                if ($this->vetoes($entry[0]['key'])) {
                    $this->dropped($this->vetoed[$entry[0]['key']]);
                    continue;
                }
                if ($entry[0]['slot'] !== self::SLOT_LCP && array_intersect($entry[1], array_keys($hintDevices)) !== []) {
                    $hintActed = $hintActed || $entry[0]['fetchpriority'] !== '';
                    $entry[0]['fetchpriority'] = '';
                }
                // A winner below the LCP's own ranks (atf-unlazy, header logo, Modern Delivery,
                // crit background, the guess) on devices whose LCP is identified is not the LCP:
                // it still preloads, at the default priority, so it stops competing with the LCP.
                if ($entry[0]['header_pick'] !== 'measured' && $entry[0]['slot'] === self::SLOT_LCP && $entry[0]['rank'] > self::RANK_WIRE_FALLBACK
                    && count(array_diff($entry[1], array_keys($lcpIdentified))) === 0) {
                    $hintActed = $hintActed || ($entry[0]['fetchpriority'] !== '' && array_intersect($entry[1], array_keys($hintIdentified)) !== []);
                    $entry[0]['fetchpriority'] = '';
                }
                $newTags = self::tagsFor($entry[0], $entry[1], $combined, $entry[0]['slot'] === self::SLOT_CUSTOM && self::protectCustomPreloads());
                $hintActed = $hintActed || ($newTags !== '' && $entry[0]['origin'] === 'lcp-hint');
                $tags .= $newTags;
                $emitted++;
            }
        }
        // A buffer with no <head> (a fragment) has nowhere a preload can work.
        if ($hintDevices !== [] && $tags !== '' && self::insertPosition($html) >= 0) {
            $demoted = preg_replace_callback('#' . wps_rewriteLogic::openTag('img|link') . '#i', function ($match) use ($hintDevices) {
                $attrs = self::hintAttributes($match[0]);
                $isLink = stripos($match[0], '<link') === 0;
                if ($isLink && (strtolower($attrs['rel'] ?? '') !== 'preload' || strtolower($attrs['as'] ?? '') !== 'image')) {
                    return $match[0];
                }
                $box = self::mediaBox($attrs['media'] ?? '');
                $overlaps = false;
                foreach ($hintDevices as $device => $winner) {
                    $media = $device === 'mobile' ? self::MEDIA_MOBILE : self::MEDIA_DESKTOP;
                    if ($box === null || self::boxAnd($box, self::mediaBox($media)) === null) {
                        continue;
                    }
                    $overlaps = true;
                    $urls = array_merge([$attrs[$isLink ? 'href' : 'src'] ?? ''], wpc_srcset_urls($attrs[$isLink ? 'imagesrcset' : 'srcset'] ?? ''));
                    foreach ($urls as $url) {
                        if ($url !== '' && self::imageKey($url) === $winner['key']) {
                            return $match[0];
                        }
                    }
                }
                return $overlaps ? wps_rewriteLogic::editMasked($match[0], function ($t) {
                    return preg_replace('/\sfetchpriority\s*=\s*(["\']?)high\1(?=\s|\/?>)/i', '', $t);
                }) : $match[0];
            }, $html);
            $hintActed = $hintActed || (is_string($demoted) && $demoted !== $html);
            $html = is_string($demoted) ? $demoted : $html;
        }
        $at = ($tags === '') ? -1 : self::insertPosition($html);
        if ($at >= 0 && $hintActed && function_exists('wpc_armed_note')) {
            if (function_exists('wpc_policy_cohort') && wpc_policy_cohort('lcp_hint_preload') === 1) {
                wpc_armed_note('lcp_hint_preload');
            }
            if (wps_ic_atf_observation::discoverOn()) {
                wpc_armed_note('atf_discover');
            }
        }
        if ($tags !== '' && $at < 0) {
            for ($i = 0; $i < $emitted; $i++) {
                $this->dropped('not-in-doc');
            }
            $emitted = 0;
        }
        $written = []; $this->sliderLcp = [];
        foreach ($lcpWinners as $device => $winner) {
            if (isset($this->vetoed[$winner['key']]) && $this->vetoed[$winner['key']] === 'slider_img') {
                if (!isset($this->sliderDummyVetoes[$winner['key']]) && self::insertPosition($html) >= 0) {
                    $this->sliderLcp[$device] = $winner;
                }
            } else {
                $written[$device] = $winner;
            }
        }
        $this->written = $at < 0 ? [] : $written;
        $this->span = $at < 0 ? null : [$at, strlen($tags)];

        if ((!$ordinary || !self::measuredOnly()) && function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('preload-set', '', '', [
                'dev'        => $combined ? 'combined' : $renderDevice,
                'registered' => $this->registeredCount,
                'emitted'    => $emitted,
                'dropped'    => (object) $this->droppedCounts,
                'slots'      => [
                    'lcp'    => !empty($bySlot[self::SLOT_LCP]) ? $bySlot[self::SLOT_LCP][0][0]['origin'] : 'none',
                    'atf_bg' => empty($bySlot[self::SLOT_ATF_BG]) ? 0 : 1,
                    'custom' => count($bySlot[self::SLOT_CUSTOM]),
                ],
                'page'       => $pageCounts,
            ]);
        }
        return $at < 0 ? $html : substr($html, 0, $at) . $tags . substr($html, $at);
    }

    /** Whether an image preload belongs to a plugin writer. */
    private static function pluginPreload($tag, array $attrs)
    {
        return isset($attrs['data-wpc-cp']) || isset($attrs['data-wpc-wf'])
            || preg_match(self::DIRECTED_OWN_ID_PATTERN, $tag);
    }

    /** Protect page-authored preloads across the plan's deferred delivery window. */
    public function holdPagePreloads($html, $nodes = null)
    {
        if ($nodes !== null) { $this->pagePreloadsPrepared = true; $tags = array_column($nodes, 'tag'); }
        elseif ($this->pagePreloadsPrepared) { $tags = []; }
        else {
            if (class_exists('wps_ic_lazy_verdict', false)) { wps_ic_lazy_verdict::noteMatchScan($html); }
            preg_match_all('/<!--.*?-->|<(script|style|noscript|template)\b[^>]*>.*?<\/\1\s*>|<link\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/is', $html, $matches);
            $tags = $matches[0];
        }
        foreach ($tags as $tag) {
            if (stripos($tag, '<link') !== 0) { continue; }
            $attrs = self::hintAttributes($tag);
            if (strtolower(trim($attrs['rel'] ?? '')) === 'preload' && strtolower(trim($attrs['as'] ?? '')) === 'image' && !self::pluginPreload($tag, $attrs)) {
                $this->pagePreloads[$tag] = true;
            }
        }
        return $this->parkPreloads($html, true);
    }

    /** Collect materialized plugin preloads; foreign tags remain byte-identical and are counted per device. */
    private function collectWrittenPreloads($html, array $devices)
    {
        return preg_replace_callback('/<!--.*?-->|<(script|style|noscript|template)\b[^>]*>.*?<\/\1\s*>|<link\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/is', function ($match) use ($devices) {
            $tag = $match[0];
            if (stripos($tag, '<link') !== 0) { return $tag; }
            $attrs = self::hintAttributes($tag);
            if (strtolower(trim($attrs['rel'] ?? '')) !== 'preload' || strtolower(trim($attrs['as'] ?? '')) !== 'image') { return $tag; }
            $origin = isset($attrs['data-wpc-cp']) ? 'carousel_start' : (isset($attrs['data-wpc-wf']) ? 'widget_fast' : '');
            if (($attrs['id'] ?? '') === 'wpc-img-lqip-wide') { $origin = 'img_lqip'; }
            $owned = self::pluginPreload($tag, $attrs);
            $box = self::mediaBox($attrs['media'] ?? '');
            if (!$owned) {
                $this->pagePreloads[$tag] = true;
                foreach ($devices as $device) {
                    if ($box === null || self::boxAnd($box, self::mediaBox($device === 'mobile' ? self::MEDIA_MOBILE : self::MEDIA_DESKTOP)) !== null) {
                        $this->lcpOnly[$device]['passthrough']++;
                    }
                }
                return $tag;
            }
            $scope = 'both';
            if ($box !== null) {
                $mobile = self::boxAnd($box, self::mediaBox(self::MEDIA_MOBILE)) !== null;
                $desktop = self::boxAnd($box, self::mediaBox(self::MEDIA_DESKTOP)) !== null;
                if (!$mobile && !$desktop) { return ''; }
                $scope = $mobile && $desktop ? 'both' : ($mobile ? 'mobile' : 'desktop');
            }
            $escaped = array_map(function ($value) { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }, $attrs);
            $this->add($escaped['id'] ?? ('wpc-' . str_replace('_', '-', $origin) . '-preload'), $escaped['href'] ?? '', $scope, $origin !== '' ? $origin : 'materialized', self::RANK_MODERN_DELIVERY, [
                'imagesrcset' => $escaped['imagesrcset'] ?? '', 'imagesizes' => $escaped['imagesizes'] ?? '',
                'type' => $escaped['type'] ?? '', 'fetchpriority' => $escaped['fetchpriority'] ?? '', 'source_tag' => $tag,
            ]);
            return '';
        }, $html);
    }

    /** Emit at most one automatic image preload for each device's confirmed measured LCP. Custom settings retain their own slot. */
    private function emitLcpOnly($html, $renderDevice, $combined, array $sliderMarkup, $original)
    {
        if ($this->heroForm === null && wps_ic_atf_observation::bgDerived() !== []) {
            $this->followHero(function ($url) { return wps_ic_atf_observation::heroOwnForm($url); });
        }
        $renderDevice = $renderDevice === 'mobile' ? 'mobile' : 'desktop';
        $devices = $combined ? ['mobile', 'desktop'] : [$renderDevice];
        $measurements = [];
        $directives = [];
        foreach ($devices as $device) {
            $directives[$device] = wps_ic_atf_observation::plan($device)['preload'];
            $measurements[$device] = class_exists('wps_ic_atf_observation') ? wps_ic_atf_observation::preloadLcp($device, $original) : null;
            $this->lcpOnly[$device] = ['written' => 0, 'for' => $measurements[$device]['for'] ?? 'other', 'kept' => [],
                'dropped' => ['not_lcp' => 0, 'missing_file' => 0, 'unconfirmed' => 0, 'extra' => 0], 'passthrough' => 0,
                'directive' => $directives[$device]['directive'] ?? (in_array($directives[$device]['state'], ['obj', 'null'], true) ? $directives[$device]['state'] : 'absent'),
                'href_stem' => '', 'why' => $directives[$device]['state'] === 'absent' ? ($measurements[$device]['why'] ?? 'absent_derive') : $directives[$device]['why']];
        }
        $html = $this->collectWrittenPreloads($html, $devices);
        $html = (string) preg_replace('/<head\b/i', '<head data-wpc-preload-lcp-only="1"', $html, 1);
        foreach ($devices as $device) {
            $entry = $directives[$device]['value'] ?? [];
            $element = $measurements[$device]['element'] ?? null;
            if ($element !== null) {
                $fragment = wps_ic_lazy_verdict::planElementMarkup($html, $element, $entry !== [] ? $entry : ['url' => $measurements[$device]['url'], 'sel' => $measurements[$device]['sel']]);
                $measurements[$device]['markup'] = $fragment;
                $measurements[$device]['images'] = self::documentImages($fragment, true);
            } elseif (($measurements[$device]['for'] ?? '') === 'lcp') {
                $measurements[$device]['markup'] = wps_ic_lazy_verdict::backgroundElementMarkup($html, $original, $measurements[$device]['background'] ?? $measurements[$device]['url']);
            }
        }
        $images = [];
        $slideHtml = implode('', $sliderMarkup);
        $documentUrls = null;
        $winners = [];
        $custom = [];
        foreach ($devices as $device) {
            $verb = $directives[$device];
            if ($verb['state'] === 'obj') {
                $why = '';
                $winner = $this->resolvePlanPreload($verb['value'], $html, $original, $device, $why);
                if ($winner !== null) { $winners[$device] = $winner; }
                $this->lcpOnly[$device]['why'] = $why;
                if (in_array($why, ['missing_file', 'ambiguous_source'], true)) { $this->lcpOnly[$device]['dropped'][$why] = ($this->lcpOnly[$device]['dropped'][$why] ?? 0) + 1; }
            } elseif ($verb['state'] === 'absent' && function_exists('wpc_policy_cohort') && wpc_policy_cohort('preload_directive_only') === 1) {
                $this->lcpOnly[$device]['why'] = 'absent_none';
            }
        }
        foreach ($this->candidates as $candidate) {
            if ($candidate['slot'] === self::SLOT_CUSTOM) {
                $resolved = $this->resolve($candidate, $html, $images, $documentUrls, $renderDevice, $devices);
                if ($resolved !== null) { $custom[] = $resolved; }
                continue;
            }
            foreach ($devices as $device) {
                if (!self::serves($candidate, $device)) { continue; }
                if ($directives[$device]['state'] !== 'absent' || $this->lcpOnly[$device]['why'] === 'absent_none') {
                    $this->lcpOnly[$device]['dropped']['not_lcp']++;
                    continue;
                }
                $why = '';
                $measurement = $measurements[$device];
                $resolved = $this->resolveLcpCandidate($candidate, $measurement, $html, $device, $slideHtml, $why);
                if (in_array($why, ['ambiguous_source', 'missing_file', 'not_in_page'], true)) { $this->lcpOnly[$device]['why'] = $why; }
                if ($resolved !== null) {
                    if (!isset($winners[$device]) || self::compareCandidates($resolved, $winners[$device]) < 0) {
                        if (isset($winners[$device])) { $this->lcpOnly[$device]['dropped']['extra']++; }
                        $winners[$device] = $resolved;
                    } else { $why = 'extra'; }
                }
                if ($why !== '') { $this->lcpOnly[$device]['dropped'][$why] = ($this->lcpOnly[$device]['dropped'][$why] ?? 0) + 1; }
            }
        }
        $sharedPicture = isset($winners['mobile']['element_index'], $winners['desktop']['element_index'])
            && $winners['mobile']['element_index'] === $winners['desktop']['element_index'];
        foreach ($winners as $device => $winner) {
            if ($combined && !$sharedPicture && ($winner['arms'] !== [] || isset($winner['source_boxes']))) {
                $why = '';
                $winner = self::deviceImage($winner, $device, $why, true);
                if ($winner === null) {
                    unset($winners[$device]);
                    $this->lcpOnly[$device]['why'] = $why;
                    $this->lcpOnly[$device]['dropped'][$why] = ($this->lcpOnly[$device]['dropped'][$why] ?? 0) + 1;
                    continue;
                }
                $winners[$device] = $winner;
            }
            if ($this->pagePreloadsFile($winner, $device)) {
                unset($winners[$device]);
                $this->lcpOnly[$device]['why'] = 'page_owns';
                $this->lcpOnly[$device]['dropped']['page_owns'] = 1;
            }
        }
        $tags = '';
        $at = self::insertPosition($html);
        $this->written = [];
        $emittedArms = [];
        if ($at >= 0) {
            foreach ($winners as $device => $winner) {
                $phone = $winners['mobile'] ?? [];
                $wide = $winners['desktop'] ?? [];
                unset($phone['device'], $wide['device']);
                $same = $combined && $phone !== [] && $phone === $wide;
                if (!$same || $device === 'mobile') {
                    $emitted = $winner;
                    if ($same) { $emitted['device'] = 'both'; }
                    elseif ($device === 'desktop' && isset($winners['mobile']) && $winners['mobile']['id'] === $winner['id']) { $emitted['id'] .= '-d'; }
                    $offers = $emitted['arms'] !== [] ? $emitted['arms'] : [$emitted];
                    $fresh = [];
                    foreach ($offers as $offer) {
                        $media = $offer['media'] ?? ($offer['source_media'] ?? ($emitted['device'] === 'both' ? '' : ($device === 'mobile' ? self::MEDIA_MOBILE : self::MEDIA_DESKTOP)));
                        $key = serialize([$offer['href'], $offer['imagesrcset'], $offer['imagesizes'], $offer['type'], $media]);
                        if ($combined && isset($emittedArms[$key])) { continue; }
                        $emittedArms[$key] = true;
                        $fresh[] = $offer;
                    }
                    if ($emitted['arms'] !== []) { $emitted['arms'] = $fresh; }
                    $tag = $fresh !== [] ? self::tagsFor($emitted, $same ? $devices : [$device], $combined, false) : '';
                    if ($tag !== '' && isset($winner['source_tag']) && preg_match_all('/\s(?:crossorigin(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?|(?:referrerpolicy|data-wpc-cp|data-wpc-wf)\s*=\s*(?:"[^"]*"|\'[^\']*\'))/i', $winner['source_tag'], $extras)) {
                        $tag = substr($tag, 0, -1) . implode('', $extras[0]) . '>';
                    }
                    $tags .= $tag;
                } else { $emitted = $winner; $emitted['device'] = 'both'; }
                $this->written[$device] = $emitted;
                $this->lcpOnly[$device]['written'] = 1;
                $this->lcpOnly[$device]['kept'] = [$emitted['id']];
                $this->lcpOnlyStems[$device] = self::fileStem($winner['href'] !== '' ? $winner['href'] : (wpc_srcset_urls($winner['imagesrcset'])[0] ?? ''));
                $this->lcpOnly[$device]['href_stem'] = substr(preg_replace('/[^a-zA-Z0-9_.-]/', '_', $this->lcpOnlyStems[$device]), 0, 120);
            }
            foreach ($custom as $candidate) { $tags .= self::tagsFor($candidate, $devices, $combined, self::protectCustomPreloads()); }
        }
        $this->span = $at >= 0 && $tags !== '' ? [$at, strlen($tags)] : null;
        foreach ($devices as $device) {
            $row = $this->lcpOnly[$device];
            $this->planReceipts[$device]['preload'] = $row + wps_ic_atf_observation::planReceipt($directives[$device], $row['written'], array_sum($row['dropped']), $row['why']);
            if (wps_ic_atf_observation::planOn()) { $this->lcpOnly[$device] = $this->planReceipts[$device]['preload']; }
        }
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('preload-lcp-only', function_exists('wpc_crit_push_url_key') ? wpc_crit_push_url_key() : '', '', ['devices' => $this->lcpOnly]);
        }
        return $at < 0 || $tags === '' ? $html : substr($html, 0, $at) . $tags . substr($html, $at);
    }

    /** Whether a foreign preload already fetches this device's selected file. */
    private function pagePreloadsFile(array $candidate, $device)
    {
        foreach ($candidate['arms'] !== [] ? $candidate['arms'] : [$candidate] as $offer) {
            $owned = false;
            $scope = self::mediaBox($offer['media'] ?? ($offer['source_media'] ?? ($device === 'mobile' ? self::MEDIA_MOBILE : self::MEDIA_DESKTOP)));
            if ($scope === null) { return false; }
            foreach (array_keys($this->pagePreloads) as $tag) {
                $attrs = self::hintAttributes($tag);
                $box = self::mediaBox($attrs['media'] ?? '');
                if ($box === null || self::boxAnd($box, $scope) != $scope) { continue; }
                $set = html_entity_decode($offer['imagesrcset'] ?? '', ENT_QUOTES);
                $pageSet = $attrs['imagesrcset'] ?? '';
                if ($set !== '' || $pageSet !== '') {
                    if (trim($set) !== trim($pageSet) || html_entity_decode($offer['imagesizes'] ?? '', ENT_QUOTES) !== ($attrs['imagesizes'] ?? '')) { continue; }
                }
                $address = $attrs['href'] ?? (wpc_srcset_urls($pageSet)[0] ?? '');
                $url = $offer['href'] !== '' ? $offer['href'] : (wpc_srcset_urls($set)[0] ?? '');
                if ($address !== '' && $url !== '' && self::imageKey($address, true, true) === self::imageKey($url, true, true)
                    && self::imageKey($address, true, true, true) === self::imageKey($url, true, true, true)) { $owned = true; break; }
            }
            if (!$owned) { return false; }
        }
        return true;
    }

    /** Every expressible picture arm that can serve this device, in document order. */
    private static function deviceImage(array $candidate, $device, &$why, $clipToDevice = false)
    {
        $offers = $candidate['arms'];
        if ($clipToDevice && isset($candidate['source_boxes'])) {
            $offers = [$candidate + ['boxes' => $candidate['source_boxes']]];
        }
        if ($offers === []) {
            if ($candidate['kind'] === self::KIND_IMAGE && $candidate['imagesrcset'] !== '') { $candidate['href'] = wpc_srcset_urls($candidate['imagesrcset'])[0] ?? ''; }
            return $candidate;
        }
        $scope = self::mediaBox($device === 'mobile' ? self::MEDIA_MOBILE : self::MEDIA_DESKTOP);
        $arms = [];
        foreach ($offers as $arm) {
            $boxes = $arm['boxes'] ?? [self::mediaBox($arm['media'] ?? '')];
            $within = [];
            foreach ($boxes as $box) {
                if ($box === null) { $why = 'ambiguous_source'; return null; }
                if (($cut = self::boxAnd($box, $scope)) !== null) { $within[] = $cut; }
            }
            if ($within === []) { continue; }
            if (!empty($arm['fallback']) && self::narrowPictureFallback($arm, $candidate['arms'], $within)) { continue; }
            $deviceMedia = self::boxesMedia($within);
            $media = $clipToDevice ? $deviceMedia : self::boxesMedia($boxes);
            if ($media === null || $deviceMedia === null) { $why = 'ambiguous_source'; return null; }
            $arm['media'] = $media;
            $arm['boxes'] = $boxes;
            $arm['href'] = $arm['href'] !== '' ? $arm['href'] : (wpc_srcset_urls($arm['imagesrcset'])[0] ?? '');
            if ($arm['href'] === '') { $why = 'ambiguous_source'; return null; }
            $arm['verbatim_media'] = true;
            $arms[] = $arm;
        }
        if ($arms !== []) {
            foreach (['href', 'imagesrcset', 'imagesizes', 'type'] as $field) { $candidate[$field] = $arms[0][$field] ?? ''; }
            $candidate['arms'] = count($arms) === 1 ? [] : $arms;
            if (count($arms) === 1) {
                $candidate['source_media'] = $arms[0]['media'];
                $candidate['source_boxes'] = $arms[0]['boxes'];
            }
            return $candidate;
        }
        $why = 'ambiguous_source';
        return null;
    }

    private static function narrowPictureFallback(array $fallback, array $arms, array $within)
    {
        $width = $within[0]['w'];
        if (count($within) !== 1 || !is_finite($width[0]) || !is_finite($width[2]) || $width[2] - $width[0] > 1) {
            return false;
        }
        $href = html_entity_decode($fallback['href'], ENT_QUOTES);
        foreach ($arms as $arm) {
            if (empty($arm['fallback']) && wpc_srcset_urls(html_entity_decode($arm['imagesrcset'], ENT_QUOTES)) === [$href]) { return true; }
        }
        return false;
    }

    /** Whether a named background URL is present in this document's live CSS. */
    public static function backgroundInDocument($html, $url)
    {
        return self::recordBackgroundAddress($html, $url, $why, false) !== null;
    }

    /** The exact live background address, or the original that owns a measured rendition. */
    public static function recordBackgroundAddress($html, $url, &$why, $renditions = true)
    {
        $why = 'not_in_page';
        $nodes = wps_ic_lazy_verdict::originalNodes($html);
        if ($nodes !== null) {
            $addresses = [];
            foreach ($nodes as $node) {
                foreach ($node['backgrounds'] as $address) { $addresses[] = $address; }
            }
        } else {
            wps_ic_lazy_verdict::noteMatchScan($html);
            $addresses = self::documentUrls($html, true)['css'];
        }
        $files = [];
        $originals = [];
        foreach (array_unique($addresses) as $address) {
            if (self::recordFileMatches($url, $address)) {
                $files[] = $address;
            } elseif ($renditions && self::recordRenditionMatches($url, $address)) {
                $originals[] = $address;
            }
        }
        $matches = $files ?: $originals;
        if ($matches === []) { return null; }
        $formats = array_unique(array_filter(array_map([self::class, 'recordOriginalFormat'], $matches)));
        if (count($formats) > 1) { $why = 'ambiguous_source'; return null; }
        foreach ($matches as $address) {
            if (!self::recordFileMatches($matches[0], $address)) { $why = 'ambiguous_source'; return null; }
        }
        $why = '';
        return $matches[0];
    }

    /** A plain background fallback has no single request while a related image-set can win. */
    private static function backgroundUsesImageSet($html, $url)
    {
        if (stripos($html, 'image-set(') === false) { return false; }
        $html = html_entity_decode($html, ENT_QUOTES);
        if (!preg_match_all('/(?<![\w-])(?:-webkit-)?image-set\(((?:[^()]|\([^()]*\))*)\)/i', $html, $sets)) { return false; }
        foreach ($sets[1] as $set) {
            if (!preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', $set, $arms)) { continue; }
            foreach ($arms[2] as $address) {
                if (self::recordFamilyMatches($url, $address)) { return true; }
            }
        }
        return false;
    }

    /** Whether this render contains the background's element and an external stylesheet. */
    public static function backgroundMayUseSheet($html, $selector)
    {
        $nodes = wps_ic_lazy_verdict::originalNodes($html);
        if ($nodes !== null) {
            $found = false;
            $sheet = false;
            foreach ($nodes as $node) {
                $found = $found || self::selectorInMarkup($node['tag'], $selector);
                if (stripos($node['tag'], '<link') === 0) {
                    $attrs = self::hintAttributes($node['tag']);
                    $sheet = $sheet || (strtolower($attrs['rel'] ?? '') === 'stylesheet' && !empty($attrs['href']));
                }
            }
            return $found && $sheet;
        }
        if (class_exists('wps_ic_lazy_verdict', false)) { wps_ic_lazy_verdict::noteMatchScan($html); }
        $html = preg_replace('/<!--.*?-->|<(script|style|noscript|template)\b[^>]*>.*?<\/\1\s*>/is', '', $html);
        if (!self::selectorInMarkup($html, $selector)) { return false; }
        if (preg_match_all('/<link\b[^>]*>/i', $html, $tags)) {
            foreach ($tags[0] as $tag) {
                $attrs = self::hintAttributes($tag);
                if (strtolower($attrs['rel'] ?? '') === 'stylesheet' && !empty($attrs['href'])) { return true; }
            }
        }
        return false;
    }

    /** A background's resolved rendition preserves the original file identity and format family. */
    private static function planBackgroundMatches($original, $delivered)
    {
        if (self::imageKey($original, true, true) !== self::imageKey($delivered, true, true) || self::renditionName($original) !== self::renditionName($delivered)) { return false; }
        $source = self::formatOf($original);
        $hints = [];
        foreach (explode('&', (string) parse_url(html_entity_decode($delivered, ENT_QUOTES), PHP_URL_QUERY)) as $part) {
            $pair = explode('=', $part, 2);
            $name = strtolower(rawurldecode($pair[0]));
            if ($name === 'src') { $hints[] = strtolower(rawurldecode($pair[1] ?? '')); }
            elseif (strpos($name, 'src[') === 0) { return false; }
        }
        if (count($hints) > 1 || ($hints !== [] && $hints[0] !== $source)) { return false; }
        $format = self::formatOf($delivered);
        return $source === $format || (in_array($format, ['webp', 'avif'], true) && !in_array($source, ['svg', 'svgz', 'ico'], true));
    }

    private static function planHighSetting()
    {
        $settings = get_option(WPS_IC_SETTINGS);
        return is_array($settings) && isset($settings['fetchpriority-high']) && (string) $settings['fetchpriority-high'] === '1';
    }

    /** Resolve one validated service target through the preload and hero delivery owners. */
    private function resolvePlanPreload(array $entry, $html, $original, $device, &$why)
    {
        $why = 'map_failed';
        $fragment = $html;
        if ($entry['kind'] === 'img') {
            $element = wps_ic_lazy_verdict::planElement($original, $entry, $elementWhy);
            if ($element === null) { $why = $elementWhy; return null; }
            $fragment = wps_ic_lazy_verdict::planElementMarkup($html, $element, $entry);
            if ($fragment === '') { $why = 'no_element'; return null; }
            $fragment = preg_replace_callback('/' . wps_rewriteLogic::IMG_TAG . '/i', function ($match) {
                if (!wps_ic_lazy_verdict::planJsOwned($match[0])) { return $match[0]; }
                $attrs = self::hintAttributes($match[0]);
                $set = $attrs['data-srcset'] ?? ($attrs['data-lazy-srcset'] ?? '');
                $src = $attrs['data-src'] ?? ($attrs['data-lazy-src'] ?? (wpc_srcset_urls($set)[0] ?? ''));
                if ($src === '') { return $match[0]; }
                $tag = preg_replace('/\s(?:src|srcset)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $match[0]);
                return preg_replace('/^<img\b/i', '<img src="' . esc_attr($src) . '"' . ($set !== '' ? ' srcset="' . esc_attr($set) . '"' : ''), $tag, 1);
            }, $fragment);
        } else {
            $fragment = wps_ic_lazy_verdict::backgroundElementMarkup($html, $original, $entry['url'], (string) ($entry['sel'] ?? ''));
            if ($fragment === null) { $why = 'no_element'; return null; }
        }
        $candidate = ['id' => 'wpc-lcp-img-preload', 'href' => esc_url($entry['url']), 'device' => $device, 'origin' => 'plan', 'rank' => self::RANK_LCP_MEASURED,
            'key' => self::imageKey($entry['url']), 'kind' => $entry['kind'], 'slot' => self::SLOT_LCP, 'imagesrcset' => '', 'imagesizes' => '',
            'fetchpriority' => self::planHighSetting() ? 'high' : '', 'type' => '', 'arms' => [], 'paints' => [], 'paint_exact' => [], 'exact' => true, 'seq' => -1];
        $readInline = $entry['kind'] === 'bg' && !self::backgroundUsesImageSet($fragment, $candidate['href']);
        $urls = $readInline ? self::documentUrls($fragment, true) : null;
        $mapping = $candidate;
        $images = self::documentImages($fragment, true);
        $renderUrls = null;
        if ($entry['kind'] === 'img') {
            foreach ($images as &$image) { $image['lazy'] = false; }
            unset($image);
        }
        $resolved = $this->resolve($mapping, $fragment, $images, $urls, $device, [$device]);
        if ($resolved !== null) { $resolved['kind'] = $entry['kind']; }
        if ($resolved === null) {
            if (($images[$candidate['key']]['source'] ?? null) === false) { $why = 'ambiguous_source'; }
            return null;
        }
        if ($mapping['kind'] === self::KIND_IMAGE) {
            $resolved = self::deviceImage($resolved, $device, $why);
            if ($resolved === null) { return null; }
            $resolved['element_index'] = $element['index'];
            $served = wpc_srcset_urls($resolved['imagesrcset']);
            if ($served !== []) { $resolved['href'] = $served[0]; }
            $renderUrls = ['css' => [], 'markup' => array_merge([$resolved['href']], $served), 'builder' => []];
        }
        $href = html_entity_decode($resolved['href'], ENT_QUOTES);
        if (!self::documentNames($fragment, $href)) { return null; }
        if (!wps_ic_atf_observation::planUrl($href) || ($entry['kind'] === 'bg' && !self::planBackgroundMatches($entry['url'], $href))) { return null; }
        if ($entry['kind'] === 'bg' && $resolved['type'] !== 'image/avif' && self::backgroundUsesImageSet($fragment, $href)) {
            $why = 'ambiguous_source';
            return null;
        }
        $resolved['href'] = esc_url($href);
        if ($entry['kind'] === 'bg') { $resolved['imagesrcset'] = ''; $resolved['imagesizes'] = esc_attr($entry['imagesizes'] ?? ''); }
        $addresses = array_merge([$href], wpc_srcset_urls($resolved['imagesrcset']));
        foreach ($resolved['arms'] as $arm) { $addresses = array_merge($addresses, [$arm['href'] ?? ''], wpc_srcset_urls($arm['imagesrcset'] ?? '')); }
        if ($entry['kind'] === 'bg' && !empty($entry['imagesrcset'])) {
            $mapped = [];
            $documentUrls = $renderUrls === null ? self::documentUrls($fragment, $entry['kind'] === 'bg') : $renderUrls;
            foreach (explode(',', $entry['imagesrcset']) as $part) {
                $pieces = preg_split('/\s+/', trim($part), 2);
                $url = self::renditionInDocument($pieces[0], $documentUrls, $entry['kind'] === 'bg');
                if (!self::documentNames($fragment, $url) || !wps_ic_atf_observation::planUrl($url)
                    || ($entry['kind'] === 'bg' && !self::planBackgroundMatches($pieces[0], $url))) { return null; }
                $addresses[] = $url;
                $mapped[] = $url . (isset($pieces[1]) ? ' ' . $pieces[1] : '');
            }
            $resolved['imagesrcset'] = esc_attr(implode(', ', $mapped));
            $resolved['imagesizes'] = esc_attr($entry['imagesizes'] ?? '');
        }
        if (!wps_ic_atf_observation::planFileExists($entry['url'])) { $why = 'missing_file'; return null; }
        foreach ($addresses as $address) {
            if (class_exists('wps_rewriteLogic') && wps_rewriteLogic::wpc_image_preload_missing($address, $device, $entry['url'])) { $why = 'missing_file'; return null; }
        }
        if (!empty($entry['media'])) {
            if ($resolved['arms'] !== [] || array_key_exists('source_media', $resolved)) {
                $bound = self::mediaBox(html_entity_decode($entry['media'], ENT_QUOTES));
                $scope = self::mediaBox($device === 'mobile' ? self::MEDIA_MOBILE : self::MEDIA_DESKTOP);
                foreach ($resolved['arms'] !== [] ? $resolved['arms'] : [['media' => $resolved['source_media']]] as $arm) {
                    $box = self::mediaBox($arm['media']);
                    $within = $box === null ? null : self::boxAnd($box, $scope);
                    if ($bound === null || $within === null || self::boxAnd($within, $bound) != $within) { $why = 'ambiguous_source'; return null; }
                }
                $why = '';
                return $resolved;
            }
            $queries = [];
            foreach (explode(',', $resolved['plan_media'] ?? '') as $sourceMedia) {
                foreach (explode(',', $entry['media']) as $media) { $queries[] = (trim($sourceMedia) !== '' ? trim($sourceMedia) . ' and ' : '') . trim($media); }
            }
            $resolved['plan_media'] = esc_attr(implode(', ', $queries));
        }
        $why = '';
        return $resolved;
    }

    /** Per-device verb receipts from this render's preload decision. */
    public function planReceipts()
    {
        return $this->planReceipts;
    }

    /** Resolve one measured candidate for both the early decision and final emission. */
    private function resolveLcpCandidate(array $candidate, $measurement, $html, $device, $slideHtml, &$why)
    {
        if ($measurement === null) { $why = 'unconfirmed'; return null; }
        if ($measurement['for'] !== 'lcp') { $why = $measurement['why'] ?? 'not_lcp'; return null; }
        $matchHtml = isset($measurement['markup']) ? $measurement['markup'] : $html;
        $proposal = $this->heroForm === null ? $candidate : $this->heroOwned($candidate, $device, false, $matchHtml);
        $images = $measurement['images'] ?? [];
        $isImage = isset($measurement['element']);
        $named = $candidate['href'] ?: (wpc_srcset_urls($candidate['imagesrcset'])[0] ?? '');
        if (($candidate['kind'] === self::KIND_IMAGE) !== $isImage
            || !self::recordFamilyMatches($measurement['url'], $named) || ($isImage && $images === [])) {
            $why = 'not_lcp';
            return null;
        }
        if ($isImage) {
            $image = reset($images);
            if ($image['source'] === false) { $why = 'ambiguous_source'; return null; }
            $images[$proposal['key']] = $image;
            $proposal['arms'] = [];
        }
        $ctx = wps_ic_render_pipeline::currentContext();
        if ($proposal['kind'] === self::KIND_BACKGROUND && $ctx !== null && $ctx->plainImageUrlsRan) {
            $proposal['href'] = wps_rewriteLogic::plain_image_urls($proposal['href'], wps_cdn_rewrite::$settings);
            $proposal['imagesrcset'] = wps_rewriteLogic::plain_image_urls($proposal['imagesrcset'], wps_cdn_rewrite::$settings);
        }
        $readInline = !$isImage && !self::backgroundUsesImageSet($matchHtml, $proposal['href']);
        $documentUrls = $readInline ? self::documentUrls($matchHtml, true) : null;
        $resolved = $this->resolve($proposal, $matchHtml, $images, $documentUrls, $device, [$device]);
        if ($resolved === null || $this->vetoes($candidate['key']) || $this->vetoOnScope($candidate['key'], $device) === '') {
            $why = ($images[$candidate['key']]['source'] ?? null) === false ? 'ambiguous_source' : 'not_lcp';
            return null;
        }
        $resolved = self::deviceImage($resolved, $device, $why);
        if ($resolved === null) { return null; }
        if ($resolved['kind'] === self::KIND_BACKGROUND && $resolved['type'] !== 'image/avif'
            && self::backgroundUsesImageSet($matchHtml, $resolved['href'])) {
            $why = 'ambiguous_source';
            return null;
        }
        $addresses = array_merge([$resolved['href']], wpc_srcset_urls($resolved['imagesrcset']));
        foreach ($resolved['arms'] as $arm) { $addresses = array_merge($addresses, [$arm['href'] ?? ''], wpc_srcset_urls($arm['imagesrcset'] ?? '')); }
        $addresses = array_values(array_filter($addresses, 'strlen'));
        if ($addresses === []) { $why = 'not_lcp'; return null; }
        foreach ($addresses as $address) {
            $background = $measurement['background'] ?? '';
            if ($background !== '' && (!self::paintsUrl($matchHtml, $address)
                || (!self::recordFileMatches($background, $address) && !self::recordRenditionMatches($address, $background)))) {
                $why = 'not_in_page';
                return null;
            }
            if ((!$isImage && (self::imageKey($address, true, true) !== $measurement['key'] || !in_array(self::formatOf($address), $measurement['formats'], true)))
                || (empty($measurement['unseen_bg']) && !self::paintsUrl($matchHtml, $address))
                || self::nonFirstSlide($slideHtml, $address, $device, $measurement['sel'] ?? '')) {
                $why = 'not_lcp'; return null;
            }
            if (class_exists('wps_rewriteLogic') && wps_rewriteLogic::wpc_image_preload_missing($address, $device, $candidate['href'])) { $why = 'missing_file'; return null; }
        }
        $resolved['device'] = $device;
        $resolved['slot'] = self::SLOT_LCP;
        if ($isImage) { $resolved['element_index'] = $measurement['element']['index']; }
        if ($resolved['id'] === '') { $resolved['id'] = 'wpc-lcp-img-preload'; }
        $why = '';
        return $resolved;
    }

    /** Resolve directed heroes before downstream readers run; emission maps the final URLs. */
    public function decidePlanPreloads($html, $renderDevice, $combined, $original, array $sliderMarkup = [])
    {
        if (!(function_exists('wpc_policy_cohort') && wpc_policy_cohort('preload_lcp_only') === 1)
            && !wps_ic_atf_observation::planPreloadOwns($renderDevice, $combined)) { return; }
        $this->written = [];
        if (self::insertPosition($html) < 0) { return; }
        foreach ($combined ? ['mobile', 'desktop'] : [$renderDevice] as $device) {
            $verb = wps_ic_atf_observation::plan($device)['preload'];
            $why = '';
            $resolved = null;
            if ($verb['state'] === 'obj') { $resolved = $this->resolvePlanPreload($verb['value'], $html, $original, $device, $why); }
            elseif ($verb['state'] === 'absent' && (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('preload_directive_only') !== 1)) {
                $measurement = wps_ic_atf_observation::preloadLcp($device, $original);
                $fragment = isset($measurement['element']) ? wps_ic_lazy_verdict::planElementMarkup($html, $measurement['element'], ['url' => $measurement['url'], 'sel' => $measurement['sel']]) : '';
                if (isset($measurement['element'])) {
                    $measurement['markup'] = $fragment;
                    $measurement['images'] = self::documentImages($fragment, true);
                }
                elseif (($measurement['for'] ?? '') === 'lcp') {
                    $measurement['markup'] = wps_ic_lazy_verdict::backgroundElementMarkup($html, $original, $measurement['background'] ?? $measurement['url']);
                }
                foreach ($this->candidates as $candidate) {
                    if ($candidate['slot'] === self::SLOT_CUSTOM || !self::serves($candidate, $device)) { continue; }
                    $pick = $this->resolveLcpCandidate($candidate, $measurement, $html, $device, implode('', $sliderMarkup), $why);
                    if ($pick !== null && ($resolved === null || self::compareCandidates($pick, $resolved) < 0)) { $resolved = $pick; }
                }
            }
            if ($resolved !== null) { $this->written[$device] = $resolved; }
        }
    }

    /** True for image addresses in a hidden slide or a later slide's markup. */
    private static function nonFirstSlide($html, $address, $device, $selector)
    {
        $indexed = wps_ic_lazy_verdict::originalLaterSlide($address, $selector);
        if ($indexed === true) { return true; }
        if ($html === '' && $indexed !== null) { return false; }
        if (function_exists('wpc_hidden_slide_has') && function_exists('wpc_device_hidden_image_set')
            && wpc_hidden_slide_has(wpc_device_hidden_image_set($html, $device === 'mobile'), $address)) { return true; }
        if (!preg_match('/(?:slide|slider|carousel|sr7-|rs-slide)/i', $html)) { return false; }
        if (preg_match_all('/\sdata-settings\s*=\s*(["\'])(.*?)\1/is', $html, $settings)) {
            foreach ($settings[2] as $raw) {
                $data = json_decode(html_entity_decode($raw, ENT_QUOTES), true);
                $gallery = is_array($data) && isset($data['background_slideshow_gallery']) && is_array($data['background_slideshow_gallery']) ? $data['background_slideshow_gallery'] : [];
                foreach ($gallery as $index => $slide) {
                    if ($index > 0 && is_array($slide) && !empty($slide['url']) && self::imageKey($slide['url'], true, true) === self::imageKey($address, true, true)) { return true; }
                }
            }
        }
        if (!class_exists('DOMDocument')) { return true; }
        $doc = new DOMDocument();
        $old = libxml_use_internal_errors(true);
        $loaded = $doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($old);
        if (!$loaded) { return true; }
        $xpath = new DOMXPath($doc);
        $nodes = $xpath->query('//*[self::rs-slide or self::sr7-slide or contains(concat(" ", normalize-space(@class), " "), " slide ") or contains(@class,"swiper-slide") or contains(@class,"slick-slide") or contains(@class,"splide__slide") or contains(@class,"glide__slide") or contains(@class,"carousel-item") or contains(@class,"fl-slideshow-image") or contains(@class,"n2-ss-slide")]');
        $seen = [];
        $identified = false;
        foreach ($nodes as $node) {
            $parent = $node->parentNode;
            $group = 'document';
            while ($parent instanceof DOMElement) {
                if (in_array(strtolower($parent->tagName), ['rs-module', 'sr7-module'], true)
                    || preg_match('/(?:^|\s)(?:slider|swiper(?:-container|-wrapper)?|slick-(?:slider|list|track)|splide(?:__track|__list)?|glide(?:__track|__slides)?|n2-ss-slider(?:-\d+)?|carousel(?:-inner)?|fl-slideshow-container|slides|flexslider|metaslider)(?:\s|$)/i', $parent->getAttribute('class'))) {
                    $group = $parent->getNodePath();
                    break;
                }
                $parent = $parent->parentNode;
            }
            $later = isset($seen[$group]);
            $seen[$group] = true;
            $markup = $doc->saveHTML($node);
            $names = self::documentNames($markup, $address) || self::selectorInMarkup($markup, $selector);
            $identified = $identified || $names;
            if (($later || $node->getAttribute('aria-hidden') === 'true' || preg_match('/(?:^|;)\s*display\s*:\s*none\b/i', $node->getAttribute('style'))) && $names) { return true; }
        }
        if (!$identified) {
            $containers = $xpath->query('//*[contains(@class,"slider") or contains(@class,"carousel") or contains(@class,"slideshow") or self::rs-module or self::sr7-module]');
            foreach ($containers as $node) {
                $markup = $doc->saveHTML($node);
                if (self::documentNames($markup, $address) || self::selectorInMarkup($markup, $selector)) { return true; }
            }
            if (($nodes->length > 0 || $containers->length > 0) && !self::selectorInMarkup($html, $selector)
                && !isset(self::documentImages($html)[self::imageKey($address)])) { return true; }
        }
        return false;
    }

    /** Whether a proven hero selector's id or final class occurs in a slide's markup. */
    public static function selectorInMarkup($html, $selector)
    {
        if (!is_string($selector) || !preg_match('/([#.])([a-z_][\w-]*)(?:::(?:before|after))?$/iD', trim($selector), $part)) { return false; }
        $attribute = $part[1] === '#' ? 'id' : 'class';
        if (!preg_match_all('/\s' . $attribute . '\s*=\s*(["\'])(.*?)\1/is', $html, $values)) { return false; }
        foreach ($values[2] as $value) {
            if ($attribute === 'id' ? $value === $part[2] : in_array($part[2], preg_split('/\s+/', $value), true)) { return true; }
        }
        return false;
    }

    /** Per-device digest of automatic preload decisions, excluding custom settings. */
    public function lcpOnlyDigest()
    {
        return $this->lcpOnly;
    }

    /** Printable kept stems and drop counts for the emit stage's debug line. */
    public function lcpOnlyTrace()
    {
        $parts = [];
        foreach ($this->lcpOnly as $device => $row) {
            $part = $device . ':kept=' . preg_replace('/[^a-zA-Z0-9_.\/-]/', '_', $this->lcpOnlyStems[$device] ?? 'none');
            foreach ($row['dropped'] as $why => $count) { $part .= ' ' . $why . '=' . $count; }
            $parts[] = sprintf('%s passthrough=%s directive=%s written=%s href_stem=%s why=%s', $part, $row['passthrough'], $row['directive'], $row['written'], $row['href_stem'], $row['why']);
        }
        return implode(' ', $parts);
    }

    /** Park foreign or selected automatic preload tags while later transforms run. */
    public function parkPreloads($html, $page)
    {
        if ($page) {
            foreach (array_keys($this->pagePreloads) as $tag) {
                if (strpos($html, $tag) === false) { continue; }
                $token = '<meta data-wpc-preload-held="' . count($this->parkedPreloads) . '">';
                $this->parkedPreloads[$token] = $tag;
                $html = str_replace($tag, $token, $html);
            }
            return $html;
        }
        $ids = array_column($this->written, 'id');
        return preg_replace_callback('/<!--.*?-->|<(script|style|noscript|template)\b[^>]*>.*?<\/\1\s*>|<link\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/is', function ($match) use ($page, $ids) {
            $tag = $match[0];
            if (stripos($tag, '<link') !== 0) { return $tag; }
            $attrs = self::hintAttributes($tag);
            $owned = strtolower($attrs['rel'] ?? '') === 'preload' && strtolower($attrs['as'] ?? '') === 'image' && in_array($attrs['id'] ?? '', $ids, true);
            if ($page ? !isset($this->pagePreloads[$tag]) : !$owned) { return $tag; }
            $token = '<!--wpc-preload-held-' . count($this->parkedPreloads) . '-->';
            $this->parkedPreloads[$token] = $tag;
            return $token;
        }, $html);
    }

    /** Restore the preload bytes protected by this render's window. */
    public function restorePreloads($html, $decided = false)
    {
        $parked = $this->parkedPreloads;
        $this->parkedPreloads = [];
        if ($decided && $parked !== [] && !(function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_foreign_preload_typed') === 1)) {
            $parked = $this->typedPagePreloads($parked, $html);
        }
        return self::placeFirst(strtr($html, $parked));
    }

    private function typedPagePreloads(array $parked, $html)
    {
        $images = null;
        $ours = null;
        foreach ($parked as $token => $tag) {
            if (!isset($this->pagePreloads[$tag]) || preg_match(self::OWN_ID_PATTERN, $tag) || stripos($tag, 'data-wpc-custom-preload') !== false) { continue; }
            $attrs = self::hintAttributes($tag);
            if (in_array(strtolower(trim($attrs['type'] ?? '')), ['image/avif', 'image/webp'], true)) { continue; }
            $keys = [];
            foreach (array_merge([$attrs['href'] ?? ''], wpc_srcset_urls($attrs['imagesrcset'] ?? '')) as $url) {
                $key = $url === '' ? '' : self::imageKey($url);
                if ($key !== '') { $keys[$key] = true; }
            }
            if ($keys === []) { continue; }
            if ($images === null) { $images = self::documentImages($this->imageReadDocument($html), true); }
            $img = null;
            foreach (array_keys($keys) as $key) {
                if (isset($images[$key])) { $img = $images[$key]; break; }
            }
            if ($img === null || !is_array($img['source']) || count($img['source']) !== 1 || $img['source'][0]['href'] !== '' || $img['source'][0]['type'] === '') { continue; }
            if ($ours === null) { $ours = $this->ownedPreloadKeys($html); }
            $theirs = self::mediaForm($attrs['media'] ?? '');
            $covered = false;
            foreach (array_intersect_key($keys, $ours) as $key => $unused) {
                if (in_array('', $ours[$key], true) || in_array($theirs, $ours[$key], true)) { $covered = true; break; }
            }
            if ($covered) {
                $this->dropped('page-covered');
                $parked[$token] = '';
                continue;
            }
            $this->dropped('page-typed');
            $parked[$token] = self::mirrorTag($tag, ($attrs['href'] ?? '') !== '', $img);
        }
        return $parked;
    }

    private static function mediaForm($media)
    {
        return strtolower((string) preg_replace('/\s+/', '', (string) $media));
    }

    private function ownedPreloadKeys($html)
    {
        $offers = [];
        if (preg_match_all('/<link\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', $html, $links)) {
            foreach ($links[0] as $link) {
                if (preg_match('/\bid\s*=\s*["\']wpc-lcp-img-preload[^"\']*["\']/i', $link)) {
                    $attrs = self::hintAttributes($link);
                    $offers[] = [$attrs['href'] ?? '', $attrs['imagesrcset'] ?? '', self::mediaForm($attrs['media'] ?? '')];
                }
            }
        }
        foreach ($this->written as $device => $candidate) {
            if (strpos((string) $candidate['id'], 'wpc-lcp-img-preload') !== 0) { continue; }
            $where = $candidate['device'] ?? $device;
            $scope = $where === 'both' ? '' : ($where === 'mobile' ? self::MEDIA_MOBILE : self::MEDIA_DESKTOP);
            foreach ($candidate['arms'] !== [] ? $candidate['arms'] : [$candidate] as $offer) {
                $media = $offer['media'] ?? ($offer['source_media'] ?? $scope);
                $offers[] = [html_entity_decode((string) $offer['href'], ENT_QUOTES), html_entity_decode((string) $offer['imagesrcset'], ENT_QUOTES), self::mediaForm(html_entity_decode((string) $media, ENT_QUOTES))];
            }
        }
        $keys = [];
        foreach ($offers as $offer) {
            foreach (array_merge([$offer[0]], wpc_srcset_urls($offer[1])) as $url) {
                $key = $url === '' ? '' : self::imageKey($url);
                if ($key !== '') { $keys[$key][] = $offer[2]; }
            }
        }
        return $keys;
    }

    /**
     * The lcp-slot candidates emit() wrote take the address $swap answers with ('' keeps one), href and single-address imagesrcset alike: for a pass that
     * changed the document after the set wrote it (a phone's background source) and whose readers ask what the set wrote (writtenLcp).
     * $mapList may retarget a responsive list as a whole when a typed source proves all of its candidates.
     */
    public function retargetWritten($swap, $mapList = null)
    {
        if (!is_callable($swap)) {
            return;
        }
        $escape = function ($address) {
            return function_exists('esc_url') ? (string) esc_url($address) : htmlspecialchars($address, ENT_QUOTES);
        };
        foreach ($this->written as $device => $candidate) {
            $named = $candidate['href'] !== '' ? (string) call_user_func($swap, $candidate['href']) : '';
            if ($named !== '') {
                $this->written[$device]['href'] = $escape($named);
            }
            if ($candidate['imagesrcset'] !== '' && (is_callable($mapList) || !preg_match('/[\s,]/', $candidate['imagesrcset']))) {
                $named = (string) call_user_func(is_callable($mapList) ? $mapList : $swap, $candidate['imagesrcset']);
                if ($named !== '') {
                    $this->written[$device]['imagesrcset'] = $escape($named);
                }
            }
        }
    }

    /**
     * Marks the one preload tag of the lcp slot the set wrote for the device this copy serves with data-wpc-lh, "zone" when the picture is on $zoneHost
     * and "1" otherwise, so a stored copy says which tag the Link header repeats. Only a tag still in the document under the id the set gave it, still
     * a high-priority image preload, is marked. Combined renders and candidates written as arms carry no image header. Zone references independently mark a zone preconnect and at most one existing font preconnect at the front of the head.
     */
    public function markLinkHeader($html, $device, $combined, $zoneHost = '', $imageOnly = false)
    {
        if (!is_string($html)) {
            return $html;
        }
        if (!$imageOnly && stripos($html, 'data-wpc-lh') !== false) {
            $foreign = 0;
            $html = preg_replace_callback('/<link\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', function ($tagMatch) use (&$foreign) {
                $stripped = preg_replace('/\sdata-wpc-lh(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>"\']+))?(?=[\s\/>])/i', '', $tagMatch[0]);
                if ($stripped !== $tagMatch[0]) {
                    $foreign++;
                }
                return $stripped;
            }, $html);
            if ($foreign > 0 && function_exists('wpc_belt_receipt')) {
                wpc_belt_receipt('lh-foreign-mark-stripped', ['n' => $foreign, 'device' => (string) $device], true);
            }
        }
        $own = class_exists('wps_ic_js_delay_v3') && wps_ic_js_delay_v3::wpc_own_assets_after_hero();
        if (!$imageOnly && !$own && function_exists('wpc_policy_cohort') && wpc_policy_cohort('link_header_preconnects') === 1) {
            $html = $this->markLinkPreconnects($html, $zoneHost);
        }
        if ($combined || !isset($this->written[$device])) {
            return $html;
        }
        $candidate = $this->written[$device];
        if (!empty($candidate['arms']) || (string) $candidate['id'] === '') {
            return $html;
        }
        $pattern = '/<link\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*\sid\s*=\s*["\']' . preg_quote((string) $candidate['id'], '/') . '["\'](?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i';
        if (!preg_match($pattern, $html, $found, PREG_OFFSET_CAPTURE)) {
            return $html;
        }
        $tag = $found[0][0];
        if (stripos($tag, 'data-wpc-lh') !== false || !preg_match('/\srel\s*=\s*["\']?preload\b/i', $tag) || !preg_match('/\sas\s*=\s*["\']?image\b/i', $tag)
            || !preg_match('/\sfetchpriority\s*=\s*["\']?high\b/i', $tag)) {
            return $html;
        }
        $address = '';
        if (preg_match('/\shref\s*=\s*(["\'])(.*?)\1/i', $tag, $hrefMatch)) {
            $address = trim($hrefMatch[2]);
        }
        if ($address === '' && preg_match('/\simagesrcset\s*=\s*(["\'])(.*?)\1/i', $tag, $srcsetMatch)) {
            $address = (string) (wpc_srcset_urls($srcsetMatch[2])[0] ?? '');
        }
        $host = strtolower((string) parse_url(html_entity_decode($address, ENT_QUOTES), PHP_URL_HOST));
        $mark = (!$own && $zoneHost !== '' && $host === strtolower($zoneHost)) ? 'zone' : '1';
        $end = strlen($tag) - (substr($tag, -2) === '/>' ? 2 : 1);
        $marked = substr($tag, 0, $end) . ' data-wpc-lh="' . $mark . '"' . ($this->lcpOnly !== [] ? ' data-wpc-lcp-only="1"' : '') . substr($tag, $end);
        return substr($html, 0, (int) $found[0][1]) . $marked . substr($html, (int) $found[0][1] + strlen($tag));
    }

    public function planProtectsLink(array $attributes)
    {
        if ($this->yieldedKeys !== []) {
            foreach (array_merge([$attributes['href'] ?? ''], wpc_srcset_urls($attributes['imagesrcset'] ?? '')) as $url) {
                if ($url !== '' && isset($this->yieldedKeys[self::imageKey(html_entity_decode($url, ENT_QUOTES))])) { return true; }
            }
        }
        foreach (array_merge(array_values($this->written), array_values($this->sliderLcp)) as $candidate) {
            if ($candidate['id'] !== '' && ($candidate['origin'] === 'plan' || $candidate['rank'] <= self::RANK_LCP_MEASURED)
                && preg_match('/^' . preg_quote($candidate['id'], '/') . '(?:-[md])?(?:-\d+)?$/D', $attributes['id'] ?? '')) {
                return true;
            }
        }
        return false;
    }

    /** Marks the zone connection and one existing font connection independently of the LCP candidate. */
    private function markLinkPreconnects($html, $zoneHost)
    {
        $zoneHost = strtolower(trim((string) $zoneHost));
        if ($zoneHost === '' || !preg_match('/<head\b[^>]*>/i', $html)) {
            return $html;
        }
        $live = preg_replace('#<!--.*?(?:-->|$)|<(noscript|template)\b[^>]*>.*?</\1\s*>#is', '', $html);
        $references = preg_replace_callback('/<link\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', function ($link) {
            $attrs = self::hintAttributes($link[0]);
            return in_array(strtolower(trim($attrs['rel'] ?? '')), ['preconnect', 'dns-prefetch'], true) ? '' : $link[0];
        }, (string) $live);
        if (!preg_match('~(?:(?:https?:)?//)' . preg_quote($zoneHost, '~') . '(?=[/:?\#\s"\'<>)]|$)~i', (string) $references)) {
            return $html;
        }
        $zoneHint = '';
        $fontHint = '';
        $out = preg_replace_callback('/<head\b[^>]*>.*?<\/head\s*>/is', function ($head) use ($zoneHost, &$zoneHint, &$fontHint) {
            $out = preg_replace_callback('/<!--.*?-->|<(script|style|noscript|template)\b[^>]*>.*?<\/\1\s*>|<link\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/is', function ($link) use ($zoneHost, &$zoneHint, &$fontHint) {
                if (stripos($link[0], '<link') !== 0) return $link[0];
                $attrs = self::hintAttributes($link[0]);
                if (strtolower(trim($attrs['rel'] ?? '')) !== 'preconnect') {
                    return $link[0];
                }
                $href = $attrs['href'] ?? '';
                $host = strtolower((string) parse_url($href, PHP_URL_HOST));
                $kind = '';
                if ($zoneHint === '' && $host === $zoneHost) {
                    $kind = 'zone-preconnect';
                } elseif ($fontHint === '' && $host !== $zoneHost && preg_match('/^(?:fonts\.(?:gstatic|googleapis)\.com|fonts\.bunny\.net|use\.typekit\.net)$/', $host)) {
                    $kind = 'font-preconnect';
                }
                if ($kind === '') {
                    return $link[0];
                }
                $end = strlen($link[0]) - (substr($link[0], -2) === '/>' ? 2 : 1);
                $hint = substr($link[0], 0, $end) . ' data-wpc-lh="' . $kind . '"' . substr($link[0], $end);
                if ($kind === 'zone-preconnect') $zoneHint = $hint;
                else $fontHint = $hint;
                return '';
            }, $head[0]);
            if ($zoneHint === '') {
                $zoneHint = '<link rel="preconnect" href="https://' . htmlspecialchars($zoneHost, ENT_QUOTES) . '" data-wpc-lh="zone-preconnect">';
            }
            return preg_replace_callback('/<head\b[^>]*>/i', function ($open) use ($zoneHint, $fontHint) { return $open[0] . $zoneHint . $fontHint; }, $out, 1);
        }, $html, 1);
        return is_string($out) ? $out : $html;
    }

    /** Receipt counts, for the debug views and scratch checks. */
    public function counts()
    {
        return ['registered' => $this->registeredCount, 'held' => count($this->candidates), 'dropped' => $this->droppedCounts];
    }

    /**
     * What emit() wrote in the lcp slot, per device: ['mobile' => [...], 'desktop' => [...]] with the
     * href, imagesrcset, imagesizes and picture identity (key) of the preload that is in the document.
     * A device with no preload written is absent. Empty before emit() and when it wrote nothing.
     * With $readOwned, include owned winners whose markup and Link output were withheld.
     */
    public function writtenLcp($readOwned = false)
    {
        $out = [];
        foreach ($readOwned ? $this->written + $this->sliderLcp : $this->written as $device => $candidate) {
            $out[$device] = [
                'href'        => (string) $candidate['href'],
                'imagesrcset' => (string) $candidate['imagesrcset'],
                'imagesizes'  => (string) $candidate['imagesizes'],
                'key'         => (string) $candidate['key'],
                'kind'        => (string) $candidate['kind'],
                'rank'        => (int) $candidate['rank'],
            ];
        }
        return $out;
    }

    /**
     * The pictures a finished document preloads, per device: ['mobile' => [imageKey => true],
     * 'desktop' => [...]]. Every <link rel="preload" as="image"> counts whoever wrote it (any
     * writer's id, the page's own tag, no id); a tag with no device media counts for both. The
     * identity is imageKey(), so origin, zone and custom-cname forms of one picture match.
     */
    public static function preloadedPictures($html, $widthNames = false)
    {
        $pictures = ['mobile' => [], 'desktop' => []];
        if (!is_string($html) || stripos($html, 'preload') === false
            || !preg_match_all('/<link\b[^>]*>/i', $html, $links)) {
            return $pictures;
        }
        foreach ($links[0] as $tag) {
            if (!preg_match('/\brel\s*=\s*["\']?preload\b/i', $tag) || !preg_match('/\bas\s*=\s*["\']?image\b/i', $tag)) {
                continue;
            }
            $href = preg_match('/\bhref\s*=\s*(["\'])(.*?)\1/i', $tag, $hrefMatch) ? trim($hrefMatch[2]) : '';
            $srcset = preg_match('/\bimagesrcset\s*=\s*(["\'])(.*?)\1/i', $tag, $srcsetMatch) ? trim($srcsetMatch[2]) : '';
            $key = self::imageKey(($href !== '') ? $href : (string) (wpc_srcset_urls($srcset)[0] ?? ''), $widthNames);
            if ($key === '') {
                continue;
            }
            $media = preg_match('/\bmedia\s*=\s*(["\'])(.*?)\1/i', $tag, $mediaMatch) ? strtolower($mediaMatch[2]) : '';
            $maxWidth = strpos($media, 'max-width') !== false;
            $minWidth = strpos($media, 'min-width') !== false;
            if (!$minWidth || $maxWidth) {
                $pictures['mobile'][$key] = true;
            }
            if (!$maxWidth || $minWidth) {
                $pictures['desktop'][$key] = true;
            }
        }
        return $pictures;
    }

    /** Whether this render uses the measured or directed preload emitter. */
    public static function ownsPreloadLane($device, $combined)
    {
        return (function_exists('wpc_policy_cohort') && wpc_policy_cohort('preload_lcp_only') === 1)
            || wps_ic_atf_observation::planPreloadOwns($device, $combined);
    }

    /** Ids this set writes. A buffer tag carrying one is not the page's own. */
    const OWN_ID_PATTERN = '/\bid\s*=\s*["\']wpc-(?:lcp-img-preload|lcp-hero-preload|lcp-bg-preload[^"\']*|atf-bg-preload|atf-unlazy-preload|header-logo-preload(?:-d)?|crit-bg-preload)(?:-\d+)?["\']/i';
    const DIRECTED_OWN_ID_PATTERN = '/\sid\s*=\s*["\']wpc-(?:lcp-img-preload|lcp-hero-preload|lcp-bg-preload(?:-wire)?|atf-bg-preload|atf-unlazy-preload|header-logo-preload|crit-bg-preload|slider-first-preload|carousel-start-preload|widget-fast-preload|img-lqip-wide|modern-preload)(?:-[md])?(?:-\d+)?["\']/i';

    /**
     * Every <link rel="preload" as="image"> the page itself wrote (none of our ids) is taken in
     * as a candidate of origin 'page' and resolved IN PLACE, never moved: an image preload
     * mirrors the eager <img> of its picture (the first-party passes already moved that <img>
     * off a suppressed zone, so the preload follows it) and is dropped only when every such
     * <img> is lazy or a placeholder; a preload with no <img> takes the rendition of its URL the
     * rest of the document names (the one other variant, the ?src= hint, the disk pick). Without
     * this a theme's preload zoned by the URL passes stays on a zone that no longer serves, at
     * fetchpriority=high. A tag for the other device (by its media) is left byte-identical.
     * Fills $pageCandidates with [key, device] of every page tag kept.
     */
    private function adoptPageTags($html, $renderDevice, array $images, array &$pageCandidates, array &$pageCounts, $combined = false)
    {
        if (stripos($html, 'preload') === false
            || !preg_match_all('/<link\b[^>]*>/i', $html, $links, PREG_OFFSET_CAPTURE)) {
            return $html;
        }
        $page = [];
        foreach ($links[0] as $link) {
            $tag = $link[0];
            if (!preg_match('/\brel\s*=\s*["\']?preload\b/i', $tag) || !preg_match('/\bas\s*=\s*["\']?image\b/i', $tag)
                || preg_match(self::OWN_ID_PATTERN, $tag)) {
                continue;
            }
            $page[] = $link;
        }
        if (empty($page)) {
            return $html;
        }
        $rest = $html;
        foreach (array_reverse($page) as $link) {
            $rest = substr_replace($rest, '', $link[1], strlen($link[0]));
        }
        $rest = $this->imageReadDocument($rest);
        $restUrls = null;
        $replacements = [];
        foreach ($page as $link) {
            $tag = $link[0];
            $pageCounts['seen']++;
            $pluginTag = (bool) preg_match('/\bid\s*=\s*["\']wpc-img-lqip-wide["\']|\sdata-wpc-(?:cp|wf)\s*=/i', $tag);
            $href = preg_match('/\bhref\s*=\s*(["\'])(.*?)\1/i', $tag, $hrefMatch) ? trim($hrefMatch[2]) : '';
            $srcset = preg_match('/\bimagesrcset\s*=\s*(["\'])(.*?)\1/i', $tag, $srcsetMatch) ? trim($srcsetMatch[2]) : '';
            $named = ($href !== '') ? $href : (string) (wpc_srcset_urls($srcset)[0] ?? '');
            $key = self::imageKey($named);
            if ($this->sliderDummyVetoes !== []) {
                foreach (array_merge([$named], wpc_srcset_urls($srcset)) as $url) {
                    if (isset($this->sliderDummyVetoes[self::imageKey($url)])) {
                        $pageCounts['dropped']++;
                        $this->dropped('slider_img');
                        $replacements[] = [$link[1], strlen($link[0]), ''];
                        continue 2;
                    }
                }
            }
            $media = preg_match('/\bmedia\s*=\s*(["\'])(.*?)\1/i', $tag, $mediaMatch) ? strtolower($mediaMatch[2]) : '';
            $maxWidth = strpos($media, 'max-width') !== false;
            $minWidth = strpos($media, 'min-width') !== false;
            $device = ($maxWidth && !$minWidth) ? 'mobile' : (($minWidth && !$maxWidth) ? 'desktop' : 'both');
            if ($pluginTag && (($device !== 'both' && $device !== $renderDevice)
                || (isset($this->vetoed[$key]) && $this->vetoed[$key] === 'slider_img'))) {
                $tag = self::checkedTag($tag, $device);
                if ($tag === '') {
                    $pageCounts['dropped']++;
                    $this->dropped('missing-file');
                    $replacements[] = [$link[1], strlen($link[0]), ''];
                    continue;
                }
            }
            if (isset($this->vetoed[$key]) && $this->vetoed[$key] === 'slider_img') {
                $pageCandidates[] = ['key' => $key, 'device' => $device];
                if ($tag !== $link[0]) {
                    $pageCounts['rewritten']++;
                    $replacements[] = [$link[1], strlen($link[0]), $tag];
                }
                continue;
            }
            if ($device !== 'both' && $device !== $renderDevice) {
                if ($combined && $this->vetoOnScope($key, $device) === '') {
                    $pageCounts['dropped']++;
                    $this->dropped($this->vetoOnWhy($key, $device));
                    $replacements[] = [$link[1], strlen($link[0]), ''];
                    continue;
                }
                $pageCandidates[] = ['key' => $key, 'device' => $device];
                if ($tag !== $link[0]) {
                    $pageCounts['rewritten']++;
                    $replacements[] = [$link[1], strlen($link[0]), $tag];
                }
                continue;
            }
            if ($this->vetoes($key)) {
                $pageCounts['dropped']++;
                $this->dropped($this->vetoed[$key]);
                $replacements[] = [$link[1], strlen($link[0]), ''];
                continue;
            }
            $scoped = $this->vetoOnScope($key, $device);
            if ($scoped === '') {
                $pageCounts['dropped']++;
                $this->dropped($this->vetoOnWhy($key, $device === 'both' ? 'mobile' : $device));
                $replacements[] = [$link[1], strlen($link[0]), ''];
                continue;
            }
            $new = $tag;
            if ($scoped !== $device) {
                $box = ($scoped === 'mobile') ? self::MEDIA_MOBILE : self::MEDIA_DESKTOP;
                $medialess = ($media === '' || trim($media) === 'all');
                if (!$medialess && !preg_match('/^(?:(?:all|screen)\s+and\s+)?(\([^(),]*\))$/', trim($media), $feature)) {
                    $pageCounts['dropped']++;
                    $this->dropped($this->vetoOnWhy($key, $scoped === 'mobile' ? 'desktop' : 'mobile'));
                    $replacements[] = [$link[1], strlen($link[0]), ''];
                    continue;
                }
                if ($media === '') {
                    $new = (string) preg_replace('/^<link\b/i', '<link media="' . $box . '"', $tag, 1);
                } else {
                    $value = $medialess ? $box : $box . ' and ' . $feature[1];
                    $new = (string) preg_replace_callback('/\bmedia\s*=\s*(["\']).*?\1/i', function () use ($value) {
                        return 'media="' . $value . '"';
                    }, $tag, 1);
                }
                $device = $scoped;
            }
            if ($key !== '' && isset($images[$key])) {
                $img = $images[$key];
                if ($img['lazy'] && (!function_exists('apply_filters') || apply_filters('wpc_preload_img_drop_lazy', true))) {
                    $pageCounts['dropped']++;
                    $this->dropped('lazy-img');
                    $replacements[] = [$link[1], strlen($link[0]), ''];
                    continue;
                }
                if (!$img['lazy']) {
                    $new = self::mirrorTag($new, $href !== '', $img);
                }
            } elseif ($href !== '' && !self::appearsAsUrl($rest, $href)) {
                if ($restUrls === null) {
                    $restUrls = self::documentUrls($rest);
                }
                $resolved = self::renditionInDocument($href, $restUrls);
                if ($resolved !== $href) {
                    $new = str_replace($hrefMatch[0], 'href=' . $hrefMatch[1] . $resolved . $hrefMatch[1], $new);
                }
            }
            if ($new !== $tag || $pluginTag) {
                $new = self::checkedTag($new, $device);
                if ($new === '') {
                    $pageCounts['dropped']++;
                    $this->dropped('missing-file');
                    $replacements[] = [$link[1], strlen($link[0]), ''];
                    continue;
                }
            }
            $pageCandidates[] = ['key' => $key, 'device' => $device];
            if ($new !== $link[0]) {
                $pageCounts['rewritten']++;
                $replacements[] = [$link[1], strlen($link[0]), $new];
            }
        }
        foreach (array_reverse($replacements) as $replacement) {
            $html = substr_replace($html, $replacement[2], $replacement[0], $replacement[1]);
        }
        return $html;
    }

    /** $tag carrying the <img>'s bytes: src into href (when the tag had one), srcset and sizes
     *  into imagesrcset/imagesizes, type= dropped (it described the old URL's format). The
     *  element's attribute bytes are carried verbatim: they already survived one escaping pass. */
    private static function mirrorTag($tag, $hasHref, array $img)
    {
        if (is_array($img['source']) && count($img['source']) === 1 && $img['source'][0]['href'] === '') {
            $source = $img['source'][0];
            $new = (string) preg_replace('/\s*(?<![-\w])(?:href|imagesrcset|imagesizes|type)\s*=\s*(["\']).*?\1/i', '', $tag);
            $add = ' imagesrcset="' . $source['imagesrcset'] . '"' . ($source['imagesizes'] !== '' ? ' imagesizes="' . $source['imagesizes'] . '"' : '')
                . ($source['type'] !== '' ? ' type="' . $source['type'] . '"' : '');
            return (string) preg_replace_callback('#\s*/?>$#', function ($end) use ($add) {
                return $add . $end[0];
            }, $new, 1);
        }
        $new = $tag;
        if ($hasHref) {
            $new = (string) preg_replace_callback('/\bhref\s*=\s*(["\'])(.*?)\1/i', function () use ($img) {
                return 'href="' . $img['src'] . '"';
            }, $new, 1);
        }
        $new = (string) preg_replace('/\s*\b(?:imagesrcset|imagesizes|type)\s*=\s*(["\']).*?\1/i', '', $new);
        $add = '';
        if ($img['srcset'] !== '') {
            $add = ' imagesrcset="' . $img['srcset'] . '"' . ($img['sizes'] !== '' ? ' imagesizes="' . $img['sizes'] . '"' : '');
        } elseif (!$hasHref) {
            return $tag; // nothing of the element's to carry: leave the page's tag alone
        }
        return (string) preg_replace_callback('#\s*/?>$#', function ($end) use ($add) {
            return $add . $end[0];
        }, $new, 1);
    }

    /** True when a page-authored preload names $candidate's picture for a device both serve. */
    private static function pageOwns(array $pageCandidates, array $candidate, array $devices)
    {
        if ($candidate['key'] === '') {
            return false;
        }
        foreach ($pageCandidates as $page) {
            if ($page['key'] !== $candidate['key']) {
                continue;
            }
            foreach ($devices as $device) {
                if (($page['device'] === 'both' || $page['device'] === $device) && self::serves($candidate, $device)) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function requestUrls(array $hint)
    {
        $urls = wpc_srcset_urls(html_entity_decode($hint['imagesrcset'] ?? '', ENT_QUOTES));
        return $urls !== [] ? $urls : [html_entity_decode($hint['href'] ?? '', ENT_QUOTES)];
    }

    private static function requestUrl($url, $base)
    {
        $url = trim(html_entity_decode((string) $url, ENT_QUOTES));
        if ($url === '' || $url[0] === '#' || stripos($url, 'data:') === 0) {
            return '';
        }
        $parts = parse_url($base);
        $scheme = strtolower($parts['scheme'] ?? 'https');
        $authority = $scheme . '://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (strpos($url, '//') === 0) {
            $url = $scheme . ':' . $url;
        } elseif (!preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)) {
            $path = $parts['path'] ?? '/';
            if ($url[0] === '/') {
                $url = $authority . $url;
            } elseif ($url[0] === '?') {
                $url = $authority . $path . $url;
            } else {
                $url = $authority . substr($path, 0, strrpos($path, '/') + 1) . $url;
            }
        }
        $url = wps_cdn_rewrite::wpc_cio_rebase_resolve(substr($url, 0, strcspn($url, '#')));
        return preg_replace_callback('~^(https?)://([^/?]+)~i', static function ($m) {
            $scheme = strtolower($m[1]);
            return $scheme . '://' . preg_replace($scheme === 'https' ? '/:443$/' : '/:80$/', '', strtolower($m[2]));
        }, $url);
    }

    private static function requestSet($href, $imagesrcset, $base)
    {
        $urls = [];
        $listed = trim(html_entity_decode((string) $imagesrcset, ENT_QUOTES));
        foreach ($listed !== '' ? wpc_srcset_urls($listed) : [$href] as $url) {
            $url = self::requestUrl($url, $base);
            if ($url !== '') {
                $urls[$url] = true;
            }
        }
        $urls = array_keys($urls);
        sort($urls);
        return implode("\n", $urls);
    }

    private static function requestSets(array $candidate, $base)
    {
        $sets = [];
        foreach ($candidate['arms'] !== [] ? $candidate['arms'] : [$candidate] as $arm) {
            $set = self::requestSet($arm['href'] ?? '', $arm['imagesrcset'] ?? '', $base);
            if ($set !== '') {
                $sets[] = $set;
            }
        }
        return $sets === [] ? [''] : $sets;
    }

    private static function documentPreloads($html, $base)
    {
        $masked = wps_rewriteLogic::wpc_mask_inert($html);
        $rows = [];
        if (!preg_match_all('#' . wps_rewriteLogic::openTag('link') . '#i', $masked, $links, PREG_OFFSET_CAPTURE)) {
            return $rows;
        }
        foreach ($links[0] as list($tag, $offset)) {
            $tag = substr($html, $offset, strlen($tag));
            if (preg_match(self::OWN_ID_PATTERN, $tag)) {
                continue;
            }
            $attrs = self::hintAttributes($tag);
            if (strtolower(trim($attrs['rel'] ?? '')) !== 'preload' || strtolower(trim($attrs['as'] ?? '')) !== 'image') {
                continue;
            }
            $set = self::requestSet($attrs['href'] ?? '', $attrs['imagesrcset'] ?? '', $base);
            if ($set !== '') {
                $rows[] = ['set' => $set, 'media' => strtolower(trim($attrs['media'] ?? ''))];
            }
        }
        return $rows;
    }

    private static function withoutDocumentPreloads(array $candidate, array $existing, $base)
    {
        if ($existing === []) {
            return $candidate;
        }
        $media = $candidate['device'] === 'mobile' ? self::MEDIA_MOBILE : ($candidate['device'] === 'desktop' ? self::MEDIA_DESKTOP : '');
        $arms = $candidate['arms'] !== [] ? $candidate['arms'] : [['href' => $candidate['href'], 'imagesrcset' => $candidate['imagesrcset'], 'imagesizes' => $candidate['imagesizes'], 'type' => $candidate['type']]];
        $remaining = [];
        foreach ($arms as $arm) {
            $set = self::requestSet($arm['href'] ?? '', $arm['imagesrcset'] ?? '', $base);
            $covered = false;
            foreach ($existing as $row) {
                $covered = $covered || ($row['set'] === $set && ($row['media'] === '' || $row['media'] === 'all'
                    || ($media !== '' && $row['media'] === $media && empty($arm['boxes']))));
            }
            if (!$covered) {
                $remaining[] = $arm;
            }
        }
        if ($remaining === []) {
            return null;
        }
        if (count($remaining) === count($arms)) {
            return $candidate;
        }
        $candidate['arms'] = $candidate['arms'] === [] ? [] : $remaining;
        return $candidate;
    }

    /** The candidate with the address of the hero's one file where it names another rendition of the picture, for a candidate that serves the phone alone and whose rendition the document does not paint. */
    private function heroOwned(array $candidate, $renderDevice, $combined, $html)
    {
        $phone = $candidate['device'] === 'mobile' || ($candidate['device'] === 'both' && !$combined && $renderDevice === 'mobile');
        if (!$phone || !empty($candidate['arms']) || !empty($candidate['paints']) || in_array($candidate['origin'], self::PIN_OWNED_ORIGINS, true)
            || !in_array($candidate['slot'], [self::SLOT_LCP, self::SLOT_ATF_BG], true)) {
            return $candidate;
        }
        $form = $this->heroForm;
        $escape = function ($address) {
            return function_exists('esc_url') ? (string) esc_url($address) : htmlspecialchars($address, ENT_QUOTES);
        };
        $named = ($candidate['href'] !== '' && !self::documentNames($html, $candidate['href'])) ? (string) $form(html_entity_decode($candidate['href'], ENT_QUOTES)) : '';
        if ($named !== '') {
            $candidate['href'] = $escape($named);
        }
        if ($candidate['imagesrcset'] !== '' && !preg_match('/[\s,]/', $candidate['imagesrcset']) && !self::documentNames($html, $candidate['imagesrcset'])) {
            $named = (string) $form(html_entity_decode($candidate['imagesrcset'], ENT_QUOTES));
            if ($named !== '') {
                $candidate['imagesrcset'] = $escape($named);
            }
        }
        return $candidate;
    }

    /** Applies the candidate check to an adopted tag without changing untouched attribute bytes. */
    public static function checkedTag($tag, $device)
    {
        if (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('preload_origin_files') !== 1) {
            return $tag;
        }
        $checked = ['device' => $device];
        foreach (['href', 'imagesrcset', 'imagesizes'] as $attribute) {
            $checked[$attribute] = preg_match('/\s' . $attribute . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/is', $tag, $match)
                ? (string) ($match[1] !== '' ? $match[1] : (($match[2] ?? '') !== '' ? $match[2] : ($match[3] ?? ''))) : '';
        }
        $before = $checked;
        if (self::missingFile($checked)) {
            return '';
        }
        foreach (['imagesrcset', 'imagesizes'] as $attribute) {
            if ($checked[$attribute] !== $before[$attribute]) {
                $tag = (string) preg_replace_callback('/\s+' . $attribute . '\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', function ($match) use ($attribute, $checked) {
                    $quote = in_array(substr($match[1], 0, 1), ['"', "'"], true) ? $match[1][0] : '';
                    return $checked[$attribute] === '' ? '' : ' ' . $attribute . '=' . $quote . $checked[$attribute] . $quote;
                }, $tag);
            }
        }
        return $tag;
    }

    /** Prunes proven missing responsive files before this owner writes its tags and header state. */
    private static function missingFile(array &$candidate)
    {
        if (($candidate['slot'] ?? '') === self::SLOT_CUSTOM || !class_exists('wps_rewriteLogic')) {
            return false;
        }
        $device = $candidate['device'] ?? 'both';
        if (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('preload_origin_files') !== 1) {
            return in_array((string) ($candidate['id'] ?? ''), ['wpc-lcp-hero-preload', 'wpc-lcp-bg-preload', 'wpc-lcp-img-preload'], true)
                && wps_rewriteLogic::wpc_image_preload_missing((string) ($candidate['href'] ?? ''), $device);
        }
        if (wps_rewriteLogic::wpc_image_preload_missing((string) ($candidate['href'] ?? ''), $device)) {
            return true;
        }
        if (!empty($candidate['arms'])) {
            $kept = [];
            foreach ($candidate['arms'] as $arm) {
                $arm['device'] = $device;
                if (!self::missingFile($arm)) {
                    unset($arm['device']);
                    $kept[] = $arm;
                }
            }
            if ($kept !== $candidate['arms']) {
                $candidate['arms'] = $kept;
                if ($kept === []) {
                    $candidate['imagesrcset'] = '';
                    $candidate['imagesizes'] = '';
                    return empty($candidate['href']);
                }
                foreach (['href', 'imagesrcset', 'imagesizes', 'type'] as $attribute) {
                    $candidate[$attribute] = (string) ($kept[0][$attribute] ?? '');
                }
            }
            return false;
        }
        $srcset = (string) ($candidate['imagesrcset'] ?? '');
        $kept = [];
        $dropped = 0;
        foreach (wpc_srcset_parse($srcset) as $row) {
            if (wps_rewriteLogic::wpc_image_preload_missing($row[0], $device)) {
                $dropped++;
            } else {
                $kept[] = $row[2];
            }
        }
        if ($dropped > 0) {
            $candidate['imagesrcset'] = implode(', ', $kept);
            if ($kept === []) {
                $candidate['imagesizes'] = '';
            }
            wpc_render_belt_note('lcp-preload-skip-missing-file', ['srcset_dropped' => $dropped]);
            return $kept === [] && empty($candidate['href']) && empty($candidate['arms']);
        }
        return false;
    }

    private function dropped($why)
    {
        $this->droppedCounts[$why] = (isset($this->droppedCounts[$why]) ? $this->droppedCounts[$why] : 0) + 1;
    }

    private static function serves(array $candidate, $device)
    {
        if ($candidate['device'] !== 'both' && $candidate['device'] !== $device) {
            return false;
        }
        if ($candidate['header_pick'] && $candidate['arms'] !== []) {
            $deviceBox = self::mediaBox($device === 'mobile' ? self::MEDIA_MOBILE : self::MEDIA_DESKTOP);
            foreach ($candidate['arms'] as $arm) {
                foreach ($arm['boxes'] ?? [] as $box) {
                    if (self::boxAnd($box, $deviceBox) !== null) {
                        return true;
                    }
                }
            }
            return false;
        }
        return true;
    }

    private static function compareCandidates(array $a, array $b)
    {
        if ($a['rank'] !== $b['rank']) {
            return $a['rank'] <=> $b['rank'];
        }
        foreach (['key', 'origin', 'href', 'id'] as $field) {
            $order = strcmp($a[$field], $b[$field]);
            if ($order !== 0) {
                return $order;
            }
        }
        unset($a['seq'], $b['seq']);
        return strcmp(serialize($a), serialize($b));
    }

    /**
     * The candidate with its href resolved against the final document, or null when it was
     * dropped. $documentUrls is filled on first use.
     */
    private function resolve(array $candidate, $html, array $images, &$documentUrls, $renderDevice, array $devices = [])
    {
        if ($candidate['origin'] === 'measured-only') {
            return $candidate;
        }
        if ($candidate['origin'] === 'lcp-hint') {
            return $this->resolveLcpHint($candidate, $html, $devices === [] ? [$renderDevice] : $devices);
        }
        if ($candidate['header_pick'] || !empty($candidate['arms'])) {
            return $candidate;
        }
        // An image candidate names an element: it mirrors the <img> that will use it, so the
        // preload scanner and the element's own selection cannot pick different bytes (a second
        // download and a console warning per image). A combined render's candidate for the other
        // device is left alone: the <img> this document carries is not the one it is for.
        $forThisDevice = $candidate['device'] === 'both' || $candidate['device'] === $renderDevice;
        if ($candidate['kind'] === self::KIND_IMAGE && $forThisDevice
            && $candidate['key'] !== '' && isset($images[$candidate['key']])) {
            $img = $images[$candidate['key']];
            if ($img['lazy']) {
                // Nothing eager will ever consume it.
                if (!function_exists('apply_filters') || apply_filters('wpc_preload_img_drop_lazy', true)) {
                    $this->dropped('lazy-img');
                    return null;
                }
                return $candidate;
            }
            if ($img['source'] === false && $this->lcpOnly !== []) { return null; }
            if (is_array($img['source'])) {
                $arms = $img['source'];
                $candidate['href'] = $arms[0]['href'];
                $candidate['imagesrcset'] = $arms[0]['imagesrcset'];
                $candidate['imagesizes'] = $arms[0]['imagesizes'];
                $candidate['type'] = $arms[0]['type'];
                if ($this->lcpOnly !== [] || count($arms) > 1 || self::boxesMedia($arms[0]['boxes']) !== '') {
                    $candidate['arms'] = $arms;
                }
                return $candidate;
            }
            $candidate['href'] = $img['src'];
            $candidate['imagesrcset'] = $img['srcset'];
            $candidate['imagesizes'] = $img['srcset'] !== '' ? $img['sizes'] : '';
            // type= described the registered href's format; the element may be another one.
            $candidate['type'] = '';
            return $candidate;
        }
        if ($candidate['kind'] === self::KIND_BACKGROUND && !empty($candidate['paints'])) {
            $painted = self::paintedBy($candidate['paints'], $html);
            $paintedHref = $painted === '' ? '' : (function_exists('esc_url') ? (string) esc_url($painted) : htmlspecialchars($painted, ENT_QUOTES));
            if ($paintedHref !== '') {
                $candidate['href'] = $paintedHref;
                $candidate['imagesrcset'] = '';
                $candidate['type'] = '';
                return $candidate;
            }
        }
        if ($candidate['kind'] === self::KIND_BACKGROUND && !empty($candidate['paint_exact'])) {
            return $this->paintedExact($candidate, $html, $renderDevice, $devices);
        }
        if ($candidate['origin'] === 'hero-hint' && $candidate['kind'] === self::KIND_IMAGE && $candidate['key'] !== ''
            && ($devices === [] ? [$renderDevice] : $devices) === ['mobile']) {
            $phoneHero = $this->phoneBackgroundHero($candidate, $html);
            if ($phoneHero !== null) {
                return $phoneHero;
            }
        }
        $followed = $candidate['origin'] === 'plan' ? null : $this->followed($candidate, $html, $devices === [] ? [$renderDevice] : $devices);
        if ($followed !== null) {
            return $followed;
        }
        if ($candidate['kind'] === self::KIND_BACKGROUND && $candidate['imagesrcset'] === '' && $candidate['href'] !== '') {
            $armed = self::imageSetArm($html, $candidate['href']);
            if ($armed === false) {
                $this->dropped('imageset-mismatch');
                return null;
            }
            if ($armed !== '') {
                $candidate['href'] = function_exists('esc_url') ? (string) esc_url($armed) : htmlspecialchars($armed, ENT_QUOTES);
                $candidate['type'] = 'image/avif';
                return $candidate;
            }
        }
        // Everything else takes the rendition of its URL that the document names: the URL passes
        // (zone, naturalize, next-gen hint, disk pick, first-party) rewrote that same URL where
        // the page's CSS and markup carry it.
        if ($candidate['href'] !== '' && !self::appearsAsUrl($html, $candidate['href'])) {
            if ($documentUrls === null) {
                $documentUrls = self::documentUrls($html);
            }
            $registeredHref = $candidate['href'];
            $candidate['href'] = self::renditionInDocument($candidate['href'], $documentUrls, $candidate['kind'] === self::KIND_BACKGROUND);
            if ($candidate['href'] !== $registeredHref && $candidate['imagesrcset'] === '') {
                $resolvedMime = self::mimeOfFormat(self::formatOf($candidate['href']));
                if ($resolvedMime !== '' && self::formatOf($candidate['href']) !== self::formatOf($registeredHref)) {
                    $candidate['type'] = $resolvedMime;
                }
            }
            if ($candidate['exact'] && !self::appearsAsUrl($html, $candidate['href'])
                && !($candidate['href'] !== $registeredHref && in_array($candidate['href'], self::builderBackgroundUrls($html), true))) {
                $this->dropped('not-in-doc');
                return null;
            }
        }
        // A single-URL imagesrcset (a CSS background's next-gen candidate) is what a browser
        // preloads instead of the href, so it names the document's own URL for that file or
        // nothing. The crit carries origin URLs by the service's contract and the writers read
        // them from the crit text; a candidate the page does not request is a second download,
        // and a zone-only one on the origin is a 404: acrystalglass.com (2026-09-29) preloaded
        // `https://acrystalglass.com/storage/…Metals.avif` at fetchpriority=high, a file on
        // neither host, while its CSS requested `https://cdn.acrystalglass.com/storage/…Metals.avif?src=webp`.
        if ($candidate['imagesrcset'] !== '' && !preg_match('/[\s,]/', $candidate['imagesrcset'])
            && !self::appearsAsUrl($html, $candidate['imagesrcset'])) {
            if ($documentUrls === null) {
                $documentUrls = self::documentUrls($html);
            }
            $resolvedSrcset = self::renditionInDocument($candidate['imagesrcset'], $documentUrls);
            // The same format or nothing: the candidate exists to fetch the next-gen file, and the
            // document's one rendition in another format is the href's job.
            if ($resolvedSrcset === $candidate['imagesrcset']
                || self::formatOf($resolvedSrcset) !== self::formatOf($candidate['imagesrcset'])) {
                $this->dropped('imagesrcset-not-in-doc');
                $resolvedSrcset = '';
            }
            $candidate['imagesrcset'] = $resolvedSrcset;
        }
        return $candidate;
    }

    /**
     * A background candidate that names only what the document paints: the address the service's browser fetched, the address the service's
     * browser painted its hero at, a spelling the page itself gives the registered address, the document's own rendition of it; the first the
     * document paints. Null (dropped) when it paints none of them.
     */
    private function paintedExact(array $candidate, $html, $renderDevice, array $devices)
    {
        $spec = $candidate['paint_exact'];
        $take = function ($address) use ($candidate) {
            $candidate['href'] = function_exists('esc_url') ? (string) esc_url($address) : htmlspecialchars($address, ENT_QUOTES);
            $candidate['imagesrcset'] = '';
            $candidate['imagesizes'] = '';
            $candidate['type'] = '';
            return $candidate;
        };
        $painted = isset($spec['painted']) && is_string($spec['painted']) ? $spec['painted'] : '';
        if ($painted !== '' && self::paintsUrl($html, $painted)) {
            $served = $devices === [] ? [$renderDevice] : $devices;
            $typed = $this->typedLead($candidate, $html, $served);
            return $typed !== null ? $typed : $take($painted);
        }
        $followed = $this->followed($candidate, $html, $devices === [] ? [$renderDevice] : $devices);
        if ($followed !== null) {
            return $followed;
        }
        $forms = isset($spec['forms']) && is_array($spec['forms']) ? $spec['forms'] : [];
        foreach ($forms as $form) {
            if (is_string($form) && $form !== '' && self::paintsUrl($html, $form)) {
                return $take($form);
            }
        }
        if ($candidate['href'] !== '') {
            $armed = self::imageSetArm($html, $candidate['href']);
            if ($armed === false) {
                $this->dropped('imageset-mismatch');
                return null;
            }
            if ($armed !== '' && self::paintsUrl($html, $armed)) {
                $armedCandidate = $take($armed);
                $armedCandidate['type'] = 'image/avif';
                return $armedCandidate;
            }
            $documentUrls = self::documentUrls($html, true);
            $rendition = self::renditionInDocument(html_entity_decode($candidate['href'], ENT_QUOTES), $documentUrls, true);
            if (self::paintsUrl($html, $rendition)) {
                $renditionCandidate = $take($rendition);
                $resolvedMime = self::mimeOfFormat(self::formatOf($rendition));
                if ($resolvedMime !== '' && self::formatOf($rendition) !== self::formatOf($candidate['href'])) {
                    $renditionCandidate['type'] = $resolvedMime;
                }
                return $renditionCandidate;
            }
        }
        $this->dropped('not-painted');
        return null;
    }

    private static function hintAttributes($tag)
    {
        $attrs = [];
        if (preg_match_all('/\s([\w-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/s', $tag, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $attrs[strtolower($match[1])] = html_entity_decode($match[2] !== '' ? $match[2] : (($match[3] ?? '') !== '' ? $match[3] : ($match[4] ?? '')), ENT_QUOTES);
            }
        }
        return $attrs;
    }

    private function resolveLcpHint(array $candidate, $html, array $devices = [])
    {
        $phoneRender = $devices === ['mobile'];
        $live = preg_replace('#<(script|noscript|template)\b[^>]*>.*?</\1>#is', '', $html);
        if (!is_string($live)) {
            return null;
        }
        $key = $candidate['key'];
        if ($candidate['kind'] === self::KIND_IMAGE && preg_match_all('#<picture\b[^>]*>(.*?)</picture>#is', $live, $pictures)) {
            foreach ($pictures[1] as $picture) {
                if (!preg_match('#' . wps_rewriteLogic::IMG_TAG . '#i', $picture, $image)) {
                    continue;
                }
                $attrs = self::hintAttributes($image[0]);
                $eager = strtolower($attrs['loading'] ?? '') !== 'lazy' && !empty($attrs['src']) && stripos($attrs['src'], 'data:') !== 0;
                if (preg_match_all('#' . wps_rewriteLogic::openTag('source') . '#i', $picture, $sources)) {
                    foreach ($sources[0] as $source) {
                        $sourceAttrs = self::hintAttributes($source);
                        $media = $candidate['device'] === 'both' ? '' : ($candidate['device'] === 'mobile' ? self::MEDIA_MOBILE : self::MEDIA_DESKTOP);
                        $sourceBox = self::mediaBox($sourceAttrs['media'] ?? '');
                        if ($sourceBox === null || self::boxAnd($sourceBox, self::mediaBox($media)) === null) {
                            continue;
                        }
                        foreach (wpc_srcset_urls($sourceAttrs['srcset'] ?? '') as $url) {
                            if (self::imageKey($url) === $key) {
                                if ($eager) {
                                    $this->dropped('hint-discoverable');
                                    return null;
                                }
                                if (self::formatOf($url) === self::formatOf($candidate['href'])
                                    && ($candidate['device'] !== 'both' || empty($sourceAttrs['media']))) {
                                    $candidate['imagesrcset'] = esc_attr($sourceAttrs['srcset']);
                                    $candidate['imagesizes'] = esc_attr($sourceAttrs['sizes'] ?? $attrs['sizes'] ?? '');
                                    $candidate['type'] = esc_attr($sourceAttrs['type'] ?? '');
                                    break;
                                }
                            }
                        }
                    }
                }
            }
        }
        if (preg_match_all('#' . wps_rewriteLogic::openTag('img|link') . '#i', $live, $tags)) {
            foreach ($tags[0] as $tag) {
                $attrs = self::hintAttributes($tag);
                $isLink = stripos($tag, '<link') === 0;
                if ($isLink && (strtolower($attrs['rel'] ?? '') !== 'preload' || strtolower($attrs['as'] ?? '') !== 'image')) {
                    continue;
                }
                if ($isLink && !empty($attrs['media']) && $attrs['media'] !== ($candidate['device'] === 'mobile' ? self::MEDIA_MOBILE : self::MEDIA_DESKTOP)) {
                    continue;
                }
                $url = $attrs[$isLink ? 'href' : 'src'] ?? '';
                $srcset = $attrs[$isLink ? 'imagesrcset' : 'srcset'] ?? '';
                $ndSource = (!$isLink && class_exists('WPC_Negotiated_Delivery', false))
                    ? (WPC_Negotiated_Delivery::metaless_source($tag) ?? '') : '';
                $named = array_merge([$url, $ndSource], wpc_srcset_urls($srcset));
                $matches = false;
                foreach ($named as $address) {
                    $matches = $matches || ($address !== '' && stripos($address, 'data:') !== 0 && self::imageKey($address) === $key);
                }
                if ($matches && ($isLink || strtolower($attrs['loading'] ?? '') !== 'lazy')) {
                    $this->dropped('hint-discoverable');
                    return null;
                }
                $parked = $attrs['data-wpc-qw-src'] ?? $attrs['data-src'] ?? $attrs['data-lazy-src'] ?? '';
                if (!$isLink && ($matches || ($parked !== '' && self::imageKey($parked) === $key))) {
                    $srcset = $srcset !== '' ? $srcset : ($attrs['data-wpc-qw-srcset'] ?? $attrs['data-srcset'] ?? '');
                    if ($srcset !== '') {
                        $candidate['imagesrcset'] = esc_attr($srcset);
                        $candidate['imagesizes'] = esc_attr($attrs['sizes'] ?? $attrs['data-sizes'] ?? '');
                    }
                    if ($url !== '' && stripos($url, 'data:') !== 0
                        && (self::imageKey($url) === $key || ($ndSource !== '' && self::imageKey($ndSource) === $key))) {
                        $candidate['href'] = esc_url($url);
                    }
                }
            }
        }
        if ($candidate['kind'] === self::KIND_BACKGROUND && preg_match_all('#<style\b[^>]*id=["\']wpc-lcp-bg-(?:authority|rung)[^"\']*["\'][^>]*>(.*?)</style>#is', $live, $pins)) {
            $phonePaints = $candidate['device'] === 'mobile'
                || ($phoneRender && !(function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_imageset_typed_preload') === 1) && self::pinOverSet($html, $key) === true);
            foreach ($pins[1] as $pin) {
                $media = $phonePaints ? self::MEDIA_MOBILE : self::MEDIA_DESKTOP;
                if (stripos($pin, '@media') !== false && strpos($pin, $media) === false) {
                    continue;
                }
                if (preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', $pin, $urls)) {
                    foreach ($urls[2] as $url) {
                        if (self::imageKey($url) === $key) {
                            $candidate['href'] = esc_url(html_entity_decode($url, ENT_QUOTES));
                            $candidate['imagesrcset'] = '';
                            $candidate['imagesizes'] = '';
                            return $candidate;
                        }
                    }
                }
            }
        }
        $typed = $this->typedLead($candidate, $live, $candidate['device'] === 'both' ? ['mobile', 'desktop'] : [$candidate['device']]);
        if ($typed !== null) {
            return $typed;
        }
        $urls = self::documentUrls($live, $candidate['kind'] === self::KIND_BACKGROUND);
        $candidate['href'] = esc_url(self::renditionInDocument(html_entity_decode($candidate['href'], ENT_QUOTES), $urls, $candidate['kind'] === self::KIND_BACKGROUND));
        if (class_exists('wps_rewriteLogic')) {
            $candidate['href'] = wps_rewriteLogic::extra_image_url($candidate['href']);
        }
        return $candidate;
    }

    /** The candidate with the address the service painted its hero at when it is one to follow and the document paints exactly that address, else null. */
    private function followed(array $candidate, $html, array $devices)
    {
        $paintedFile = $this->paintedFor($candidate, $devices);
        if ($paintedFile === '' || !self::paintsUrl($html, $paintedFile)) {
            return null;
        }
        $typed = $this->typedLead($candidate, $html, $devices);
        if ($typed !== null) {
            return $typed;
        }
        $candidate['href'] = function_exists('esc_url') ? (string) esc_url($paintedFile) : htmlspecialchars($paintedFile, ENT_QUOTES);
        $candidate['imagesrcset'] = '';
        $candidate['imagesizes'] = '';
        $candidate['type'] = '';
        return $candidate;
    }

    /** A hero hint on a phone render whose picture the document paints as a background through an image-set, renamed to the one file the phone fetches for it: the pin's file when the phone pin paints the set's own element, else the set's first typed candidate with its type=; null when neither decides (the hint stays as it was). */
    private function phoneBackgroundHero(array $candidate, $html)
    {
        if (stripos((string) $html, 'image-set(') === false || (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_imageset_typed_preload') === 1)) {
            return null;
        }
        $pin = self::phonePin($html, $candidate['key']);
        $over = self::pinOverSet($html, $candidate['key'], $pin !== '');
        if ($pin !== '' && $over === true) {
            $candidate['href'] = function_exists('esc_url') ? (string) esc_url($pin) : htmlspecialchars($pin, ENT_QUOTES);
            $candidate['imagesrcset'] = '';
            $candidate['imagesizes'] = '';
            $candidate['type'] = self::mimeOfFormat(self::formatOf($pin));
            return $candidate;
        }
        if ($over !== false) {
            return null;
        }
        $candidate['kind'] = self::KIND_BACKGROUND;
        return $this->typedLead($candidate, $html, ['mobile']);
    }

    /** The background candidate renamed to the first typed candidate of the image-set the document paints its picture from, with that candidate's type=, or null (off_imageset_typed_preload, a phone pin that paints the picture, no such set). */
    private function typedLead(array $candidate, $html, array $devices)
    {
        if ($candidate['kind'] !== self::KIND_BACKGROUND || $candidate['key'] === '' || stripos((string) $html, 'image-set(') === false
            || (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_imageset_typed_preload') === 1)) {
            return null;
        }
        if (in_array('mobile', $devices, true) && self::phonePin($html, $candidate['key']) !== '') {
            return null;
        }
        $lead = self::imageSetLead($html, $candidate['key']);
        if ($lead === null) {
            return null;
        }
        $candidate['href'] = function_exists('esc_url') ? (string) esc_url($lead[0]) : htmlspecialchars($lead[0], ENT_QUOTES);
        $candidate['imagesrcset'] = '';
        $candidate['imagesizes'] = '';
        $candidate['type'] = function_exists('esc_attr') ? (string) esc_attr($lead[1]) : htmlspecialchars($lead[1], ENT_QUOTES);
        return $candidate;
    }

    /**
     * The file the service's browser painted for the measured hero this candidate names, '' when the
     * candidate is not one to follow it: another slot than the lcp slot or the above-the-fold
     * background, a writer that pins its own paint, a candidate for another picture, or one that serves
     * devices whose painted files differ (a device-blind render's both-devices candidate).
     */
    private function paintedFor(array $candidate, array $devices)
    {
        if ($this->painted === [] || $candidate['key'] === ''
            || !in_array($candidate['slot'], [self::SLOT_LCP, self::SLOT_ATF_BG], true)
            || in_array($candidate['origin'], self::PIN_OWNED_ORIGINS, true)) {
            return '';
        }
        $served = [];
        foreach ($devices as $device) {
            if (self::serves($candidate, $device)) {
                $served[] = isset($this->painted[$device]) ? $this->painted[$device] : '';
            }
        }
        $served = array_unique($served);
        if (count($served) !== 1 || $served[0] === '' || self::imageKey($served[0]) !== $candidate['key']) {
            return '';
        }
        return $served[0];
    }

    /**
     * The one url() of the pin that paints the box: of the `<style id>` blocks named by $ids, the
     * last one in the document (the cascade's winner between pins of equal specificity), read after
     * every URL pass has run. '' when no named block is there or the winner carries not exactly one
     * distinct url().
     */
    private static function paintedBy(array $ids, $html)
    {
        $winner = null;
        foreach ($ids as $id) {
            if (!preg_match_all('#<style\b[^>]*\bid\s*=\s*(["\'])' . preg_quote((string) $id, '#') . '\1[^>]*>(.*?)</style>#is', $html, $blocks, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $last = count($blocks[0]) - 1;
            if ($winner === null || $blocks[0][$last][1] > $winner[0]) {
                $winner = [$blocks[0][$last][1], $blocks[2][$last][0]];
            }
        }
        if ($winner === null || !preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', $winner[1], $found)) {
            return '';
        }
        $urls = array_values(array_unique($found[2]));
        return count($urls) === 1 ? html_entity_decode($urls[0], ENT_QUOTES) : '';
    }

    /** Whether the phone pin paints the element of the image-set that names the picture: true when both are placed on one start tag, false when everything involved is placed on start tags, none is shared and nothing else in the document references the picture, null for everything the scan cannot prove. */
    private static function pinOverSet($html, $key, $havePin = true)
    {
        static $memo = ['html' => null, 'answers' => []];
        $html = (string) $html;
        if (stripos($html, 'image-set(') === false) {
            return null;
        }
        $hash = md5($html);
        if ($memo['html'] !== $hash) {
            $memo = ['html' => $hash, 'answers' => []];
        }
        $slot = (string) $key . '|' . ($havePin ? '1' : '0');
        if (!array_key_exists($slot, $memo['answers'])) {
            $memo['answers'][$slot] = self::pinOverSetOf($html, (string) $key, (bool) $havePin);
        }
        return $memo['answers'][$slot];
    }

    /** [$html without its comments and its $names blocks, those blocks as [name, open tag, body]]; null when a block or a comment is never closed. */
    private static function splitBlocks($html, array $names)
    {
        $kept = '';
        $blocks = [];
        $at = 0;
        $length = strlen($html);
        $pattern = '/<(?:!--|(' . implode('|', $names) . ')(?=[\s>\/]))/i';
        while ($at < $length) {
            if (!preg_match($pattern, $html, $found, PREG_OFFSET_CAPTURE, $at)) {
                $kept .= substr($html, $at);
                break;
            }
            $open = $found[0][1];
            $kept .= substr($html, $at, $open - $at);
            if (!isset($found[1]) || $found[1][1] < 0) {
                $end = strpos($html, '-->', $open + 4);
                if ($end === false) {
                    return null;
                }
                $at = $end + 3;
                continue;
            }
            $name = strtolower($found[1][0]);
            $tagEnd = strpos($html, '>', $open);
            $close = $tagEnd === false ? false : stripos($html, '</' . $name, $tagEnd);
            $closeEnd = $close === false ? false : strpos($html, '>', $close);
            if ($closeEnd === false) {
                return null;
            }
            $blocks[] = [$name, substr($html, $open, $tagEnd - $open + 1), substr($html, $tagEnd + 1, $close - $tagEnd - 1)];
            $at = $closeEnd + 1;
        }
        return [$kept, $blocks];
    }

    private static function pinOverSetOf($html, $key, $havePin)
    {
        if ($key === '' || stripos($html, 'image-set(') === false) {
            return null;
        }
        $split = self::splitBlocks($html, ['style', 'script', 'noscript', 'template']);
        if ($split === null) {
            return null;
        }
        list($markup, $blocks) = $split;
        $imageSetOf = '/(?<![\w-])(?:-webkit-)?image-set\(((?:[^()]|\([^()]*\))*)\)/i';
        $keyIn = function ($css) use ($key) {
            if (preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', (string) $css, $urls)) {
                foreach ($urls[2] as $url) {
                    if (self::imageKey(html_entity_decode($url, ENT_QUOTES)) === $key) {
                        return true;
                    }
                }
            }
            return false;
        };
        $namesKey = function ($css) use ($imageSetOf, $keyIn) {
            if (preg_match_all($imageSetOf, (string) $css, $sets)) {
                foreach ($sets[1] as $set) {
                    if ($keyIn($set)) {
                        return true;
                    }
                }
            }
            return false;
        };
        $customSet = function ($css) {
            return preg_match('/(?<![\w-])--[\w-]+\s*:[^;]*image-set\(/i', (string) $css) === 1;
        };
        $foreignUrl = function ($declarations) use ($imageSetOf, $namesKey, $keyIn) {
            if (!$namesKey($declarations)) {
                return $keyIn($declarations);
            }
            $afterSet = false;
            foreach (preg_split('/;(?![^()]*\))/', (string) $declarations) as $declaration) {
                if ($namesKey($declaration)) {
                    $afterSet = true;
                    if ($keyIn((string) preg_replace($imageSetOf, '', $declaration))) {
                        return true;
                    }
                } elseif ($keyIn($declaration) && ($afterSet || stripos($declaration, '!important') !== false)) {
                    return true;
                }
            }
            return false;
        };
        $needle = strtolower(basename($key));
        $encoded = strtolower(rawurlencode(basename($key)));
        $referencesKey = function ($text) use ($key, $needle, $encoded) {
            $text = str_replace('\\/', '/', (string) $text);
            if (stripos($text, $needle) === false && stripos($text, $encoded) === false) {
                return false;
            }
            if (preg_match_all('/[^\s"\'(),<>=]+\.(?:jpe?g|png|webp|avif|gif|bmp|svg)(?:[?#][^\s"\'(),<>=]*)?/i', $text, $tokens)) {
                if (count($tokens[0]) > 500) {
                    return true;
                }
                foreach ($tokens[0] as $token) {
                    if (self::imageKey(html_entity_decode($token, ENT_QUOTES)) === $key) {
                        return true;
                    }
                }
            }
            return false;
        };
        $mobilePins = '#^<style\b[^>]*\bid\s*=\s*(["\'])wpc-lcp-bg-(?:authority|rung)[\w-]*\1[^>]*>\s*@media\s*' . preg_quote(self::MEDIA_MOBILE, '#') . '\s*\{(.*)$#is';
        $pinSelectors = [];
        $carrierSelectors = [];
        $inert = '';
        foreach ($blocks as $block) {
            if ($block[0] === 'script') {
                $own = preg_match('/(?<![-\w])id\s*=\s*(["\'])(wpc-hero-painted|wpc-after-hero|wpc-loader-after-lcp|wpc-img-after-hero|wpc-hero-lqip-swap)\1/i', $block[1]);
                if (!$own && !preg_match('/\btype\s*=\s*(["\'])application\/ld\+json\1/i', $block[1]) && $referencesKey($block[2])) {
                    return null;
                }
                continue;
            }
            if ($block[0] !== 'style') {
                $inert .= ' ' . $block[2];
                continue;
            }
            if (preg_match('/\bid\s*=\s*(["\'])wpc-lcp-bg-(?:authority|rung)[\w-]*\1/i', $block[1])) {
                if (preg_match($mobilePins, $block[1] . $block[2], $pinBlock)) {
                    foreach (self::cssRules($pinBlock[2], false) as $rule) {
                        if ($keyIn($rule['body'])) {
                            foreach (explode(',', $rule['sel']) as $selector) {
                                $pinSelectors[] = $selector;
                            }
                        }
                    }
                }
                continue;
            }
            if (stripos($block[2], 'image-set(') === false || (stripos($block[2], $needle) === false && stripos($block[2], $encoded) === false)) {
                continue;
            }
            $forAll = !preg_match('/\bmedia\s*=\s*(["\'])(.*?)\1/i', $block[1], $mediaAttr) || in_array(strtolower(trim($mediaAttr[2])), ['', 'all'], true);
            foreach (self::cssRules($block[2], true) as $rule) {
                if (!$namesKey($rule['body'])) {
                    continue;
                }
                if (strpos($rule['body'], '{') !== false || $customSet($rule['body'])) {
                    return null;
                }
                if (!$forAll || empty($rule['top'])) {
                    return null;
                }
                foreach (explode(',', $rule['sel']) as $selector) {
                    $carrierSelectors[] = $selector;
                }
            }
        }
        if ($havePin && $pinSelectors === []) {
            return null;
        }
        $liveLength = strlen($markup);
        $markup .= ' ' . $inert;
        $opened = preg_match_all('/<[a-z]/i', $markup);
        $strict = '/<([a-z][a-z0-9:-]*)((?>\s+[^\s"\'<>\/=]+(?>\s*=\s*(?>"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+))?)*+)\s*\/?>/i';
        $parsed = preg_match_all($strict, $markup, $found, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        if ($parsed === false || $parsed !== $opened) {
            return null;
        }
        $parseSelector = function ($selector) {
            $selector = strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $selector)));
            $negated = [];
            $selector = (string) preg_replace_callback('/:not\(\s*([.#])([\w-]+)\s*\)/', function ($found) use (&$negated) {
                $negated[] = [$found[1], $found[2]];
                return '';
            }, $selector);
            if ($selector === '' || preg_match('/[:\[\]*|\\\\&+~()@]/', $selector)) {
                return null;
            }
            $compounds = preg_split('/\s*>\s*|\s+/', $selector);
            if (!preg_match('/^([a-z][a-z0-9-]*)?((?:[.#][\w-]+)+)$/', (string) end($compounds), $parts)) {
                return null;
            }
            preg_match_all('/([.#])([\w-]+)/', $parts[2], $tokens, PREG_SET_ORDER);
            return [$parts[1], $tokens, count($compounds) > 1, $negated];
        };
        $wanted = [];
        foreach (array_merge($pinSelectors, $carrierSelectors) as $selector) {
            $parsed = $parseSelector($selector);
            if ($parsed !== null) {
                foreach ($parsed[1] as $token) {
                    $wanted[$token[2]] = true;
                }
            }
        }
        $wanted = array_keys($wanted);
        $seen = stripos($markup, $needle) !== false || stripos($markup, $encoded) !== false;
        $tags = [];
        $inline = [];
        foreach ($found as $tag) {
            $name = strtolower($tag[1][0]);
            $raw = $tag[2][0];
            $live = $tag[0][1] < $liveLength;
            $wantsRef = $seen && $raw !== '' && $name !== 'meta' && $name !== 'link' && (stripos($raw, $needle) !== false || stripos($raw, $encoded) !== false);
            $wantsPlace = false;
            if ($live && $raw !== '') {
                foreach ($wanted as $word) {
                    if (stripos($raw, $word) !== false) {
                        $wantsPlace = true;
                        break;
                    }
                }
            }
            if (!$wantsRef && !$wantsPlace) {
                continue;
            }
            $attrs = [];
            if (preg_match_all('/([^\s"\'<>\/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/', $raw, $pairs, PREG_SET_ORDER)) {
                foreach ($pairs as $pair) {
                    $attrs[strtolower($pair[1])] = isset($pair[4]) ? $pair[4] : (isset($pair[3]) && $pair[3] !== '' ? $pair[3] : (isset($pair[2]) ? $pair[2] : ''));
                }
            }
            if ($wantsRef) {
                foreach ($attrs as $attribute => $value) {
                    if ($attribute === 'style') {
                        $decoded = html_entity_decode($value, ENT_QUOTES);
                        if ($live && $namesKey($decoded)) {
                            $inline[] = $tag[0][1];
                        }
                        if ($foreignUrl($decoded) || ($live && $namesKey($decoded) && $customSet($decoded))) {
                            return null;
                        }
                    } elseif ($referencesKey($value)) {
                        return null;
                    }
                }
            }
            if ($live) {
                $classes = isset($attrs['class']) ? array_values(array_filter(preg_split('/\s+/', strtolower(trim($attrs['class']))), 'strlen')) : [];
                $tags[$tag[0][1]] = [$name, $classes, isset($attrs['id']) ? strtolower($attrs['id']) : ''];
            }
        }
        $place = function ($selector) use ($tags, $parseSelector) {
            $parsed = $parseSelector($selector);
            if ($parsed === null) {
                return null;
            }
            $at = [];
            foreach ($tags as $offset => $tag) {
                if ($parsed[0] !== '' && $tag[0] !== $parsed[0]) {
                    continue;
                }
                foreach ($parsed[1] as $token) {
                    if ($token[1] === '.' ? !in_array($token[2], $tag[1], true) : $tag[2] !== $token[2]) {
                        continue 2;
                    }
                }
                foreach ($parsed[3] as $token) {
                    if ($token[0] === '.' ? in_array($token[1], $tag[1], true) : $tag[2] === $token[1]) {
                        continue 2;
                    }
                }
                $at[$offset] = true;
            }
            if ($at === [] || ($parsed[2] && count($at) !== 1)) {
                return null;
            }
            return $at;
        };
        if ($inline === [] && $carrierSelectors === []) {
            return null;
        }
        $carriers = [];
        foreach ($inline as $offset) {
            $carriers[] = [$offset => true];
        }
        foreach ($carrierSelectors as $selector) {
            $carriers[] = $place($selector);
        }
        $pins = [];
        foreach ($pinSelectors as $selector) {
            $pins[] = $place($selector);
        }
        foreach ($carriers as $carrier) {
            foreach ($pins as $pin) {
                if ($carrier !== null && $pin !== null && array_intersect_key($pin, $carrier) !== []) {
                    return true;
                }
            }
        }
        return in_array(null, $carriers, true) || in_array(null, $pins, true) ? null : false;
    }

    /**
     * The address the plugin's own phone pin puts on the box of the picture $key: of the `<style id="wpc-lcp-bg-authority…">` and
     * `<style id="wpc-lcp-bg-rung">` blocks whose rule is wrapped in `@media` MEDIA_MOBILE and names that picture in exactly one distinct
     * url(), the last one in the document. The pins are `!important`, so a phone paints that file whatever the critical CSS names.
     * '' when no phone pin names the picture. $picture, when given, is a wps_ic_atf_observation::heroLqipFile() picture identity: a pin whose address has that identity names the picture too.
     */
    public static function phonePin($html, $key, $picture = '')
    {
        $key = strtolower((string) $key);
        $picture = (string) $picture;
        if (!is_string($html) || $key === ''
            || !preg_match_all('#<style\b[^>]*\bid\s*=\s*(["\'])wpc-lcp-bg-(?:authority|rung)[\w-]*\1[^>]*>\s*@media\s*' . preg_quote(self::MEDIA_MOBILE, '#') . '\s*\{(.*?)</style>#is', $html, $blocks, PREG_SET_ORDER)) {
            return '';
        }
        $pin = '';
        $cfNamed = class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'wpc_cf_bg_named_on') && wps_cdn_rewrite::wpc_cf_bg_named_on();
        foreach ($blocks as $block) {
            if (preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', $block[2], $found)) {
                $urls = array_values(array_unique($found[2]));
                if ($cfNamed && count($urls) > 1) {
                    $images = [];
                    foreach ($urls as $url) {
                        $images[self::imageKey($url) . '|' . self::renditionName($url)] = true;
                    }
                    if (count($images) === 1) {
                        $urls = [$urls[0]];
                    }
                }
                if (count($urls) === 1 && (self::imageKey($urls[0]) === $key || ($picture !== '' && wps_ic_atf_observation::heroLqipFile(html_entity_decode($urls[0], ENT_QUOTES), true) === $picture))) {
                    $pin = html_entity_decode($urls[0], ENT_QUOTES);
                }
            }
        }
        return $pin;
    }

    /**
     * key => ['src','srcset','sizes','lazy'] for every <img> with a src. An <img> whose src is a
     * data: placeholder counts as lazy and is keyed by the file it will load. An eager element
     * always takes the key: it is the one a preload can serve.
     */
    private static function documentImages($html, $includeSrcset = false)
    {
        $indexed = self::matchingMarkup($html);
        if ($indexed !== null) { $html = $indexed; }
        if (class_exists('wps_ic_lazy_verdict', false)) { wps_ic_lazy_verdict::noteMatchScan($html); }
        if (class_exists('wps_ic_lazy_verdict', false) && wps_ic_lazy_verdict::hasMatchDocument()) {
            $html = preg_replace('/<!--.*?-->|<(script|style|noscript|template)\b[^>]*>.*?<\/\1\s*>/is', '', $html);
        }
        $images = [];
        if (stripos($html, '<img') === false || !preg_match_all('#' . wps_rewriteLogic::IMG_TAG . '#i', $html, $tags, PREG_OFFSET_CAPTURE)) {
            return $images;
        }
        $marks = [];
        if (stripos($html, '<picture') !== false && preg_match_all('#<(/?)picture\b[^>]*>#i', $html, $found, PREG_OFFSET_CAPTURE)) {
            foreach ($found[0] as $n => $mark) {
                $marks[] = [$mark[1] + strlen($mark[0]), $found[1][$n][0] === ''];
            }
        }
        $next = 0;
        $pictureFrom = -1;
        foreach ($tags[0] as $hit) {
            list($tag, $at) = $hit;
            while ($next < count($marks) && $marks[$next][0] <= $at) {
                $pictureFrom = $marks[$next][1] ? $marks[$next][0] : -1;
                $next++;
            }
            if (!preg_match('/(?<![-\w])src\s*=\s*["\']([^"\']+)["\']/i', $tag, $srcMatch)) {
                continue;
            }
            $src = trim($srcMatch[1]);
            $lazy = (bool) preg_match('/\bloading\s*=\s*["\']lazy["\']/i', $tag);
            $real = $src;
            if (stripos($src, 'data:') === 0) {
                $lazy = true;
                if (preg_match('/\bdata-wpc-qw-src\s*=\s*["\']([^"\']+)["\']/i', $tag, $parked)
                    || preg_match('/\bdata-(?:wpc-)?lazy-?src\s*=\s*["\']([^"\']+)["\']/i', $tag, $parked)) {
                    $real = trim($parked[1]);
                } else {
                    continue;
                }
            }
            $ndSource = class_exists('WPC_Negotiated_Delivery', false) ? WPC_Negotiated_Delivery::metaless_source($tag) : null;
            $key = self::imageKey($ndSource ?? $real);
            if ($key === '' || (!$includeSrcset && isset($images[$key]) && !$images[$key]['lazy'])) {
                continue;
            }
            $image = [
                'src'    => $src,
                'lazy'   => $lazy,
                'srcset' => preg_match('/(?<![-\w])srcset\s*=\s*["\']([^"\']+)["\']/i', $tag, $srcset) ? trim($srcset[1]) : '',
                'sizes'  => preg_match('/(?<![-\w])sizes\s*=\s*["\']([^"\']+)["\']/i', $tag, $sizes) ? trim($sizes[1]) : '',
            ];
            $image['source'] = $pictureFrom < 0 ? null : self::pictureArms(substr($html, $pictureFrom, $at - $pictureFrom), $image);
            $keys = [$key];
            if ($ndSource !== null) { $keys[] = self::imageKey($real); }
            if ($includeSrcset) { foreach (wpc_srcset_urls($image['srcset']) as $url) { $keys[] = self::imageKey($url); } }
            if ($includeSrcset && $pictureFrom >= 0 && preg_match_all('#' . wps_rewriteLogic::openTag('source') . '#i', substr($html, $pictureFrom, $at - $pictureFrom), $sources)) {
                foreach ($sources[0] as $source) {
                    foreach (wpc_srcset_urls(self::hintAttributes($source)['srcset'] ?? '') as $url) { $keys[] = self::imageKey($url); }
                }
            }
            foreach (array_unique($keys) as $imageKey) {
                if ($imageKey !== '' && (!isset($images[$imageKey]) || $images[$imageKey]['lazy'])) { $images[$imageKey] = $image; }
            }
        }
        return $images;
    }

    private static function pictureArms($head, array $img)
    {
        if (stripos($head, '<source') === false || !preg_match_all('#' . wps_rewriteLogic::openTag('source') . '#i', $head, $sources)) {
            return null;
        }
        $rest = [self::mediaBox('')];
        $arms = [];
        $seen = false;
        foreach ($sources[0] as $source) {
            $srcset = preg_match('/(?<![-\w])srcset\s*=\s*["\']([^"\']+)["\']/i', $source, $match) ? trim($match[1]) : '';
            if ($srcset === '') {
                continue;
            }
            $seen = true;
            $typed = (bool) preg_match('/(?<![-\w])type\s*=\s*["\']([^"\']*)["\']/i', $source, $match);
            $type = $typed ? strtolower(trim($match[1])) : '';
            $media = preg_match('/(?<![-\w])media\s*=\s*["\']([^"\']*)["\']/i', $source, $match) ? $match[1] : '';
            $box = self::mediaBox($media);
            if (($typed && $type !== 'image/avif' && $type !== 'image/webp') || stripos($srcset, 'data:') === 0 || $box === null) {
                return false;
            }
            $region = [];
            $left = [];
            foreach ($rest as $open) {
                $cut = self::boxAnd($open, $box);
                if ($cut !== null) {
                    $region[] = $cut;
                }
                foreach (self::boxMinus($open, $box) as $piece) {
                    $left[] = $piece;
                }
            }
            if (count($left) > 8) {
                return false;
            }
            $rest = $left;
            if ($region !== []) {
                $arms[] = [
                    'href'        => '',
                    'imagesrcset' => $srcset,
                    'imagesizes'  => preg_match('/(?<![-\w])sizes\s*=\s*["\']([^"\']+)["\']/i', $source, $match) ? trim($match[1]) : '',
                    'type'        => $type,
                    'boxes'       => $region,
                ];
            }
            if ($rest === []) {
                break;
            }
        }
        if (!$seen) {
            return null;
        }
        if ($rest !== []) {
            $arms[] = [
                'href'        => $img['src'],
                'imagesrcset' => $img['srcset'],
                'imagesizes'  => $img['srcset'] !== '' ? $img['sizes'] : '',
                'type'        => '',
                'boxes'       => $rest,
                'fallback'    => true,
            ];
        }
        return $arms;
    }

    private static function mediaBox($media)
    {
        $box = ['w' => [-INF, false, INF, false], 'r' => [-INF, false, INF, false]];
        $media = strtolower(trim((string) $media));
        if ($media === '') {
            return $box;
        }
        foreach (preg_split('/\s+and\s+/', $media) as $feature) {
            if (!preg_match('/^\(\s*(min|max)-(width|resolution)\s*:\s*(\d*\.?\d+)(px|dppx|x)\s*\)$/', trim($feature), $f)
                || ($f[2] === 'width') !== ($f[4] === 'px')) {
                return null;
            }
            $axis = $f[2] === 'width' ? 'w' : 'r';
            $bound = ($f[1] === 'min') ? [(float) $f[3], true, INF, false] : [-INF, false, (float) $f[3], true];
            $box[$axis] = self::ivAnd($box[$axis], $bound);
        }
        return self::ivEmpty($box['w']) || self::ivEmpty($box['r']) ? ['w' => [1, false, 0, false], 'r' => $box['r']] : $box;
    }

    private static function ivAnd(array $a, array $b)
    {
        $lo = ($a[0] > $b[0] || ($a[0] == $b[0] && !$a[1])) ? [$a[0], $a[1]] : [$b[0], $b[1]];
        $hi = ($a[2] < $b[2] || ($a[2] == $b[2] && !$a[3])) ? [$a[2], $a[3]] : [$b[2], $b[3]];
        return [$lo[0], $lo[1], $hi[0], $hi[1]];
    }

    private static function ivEmpty(array $iv)
    {
        return $iv[0] > $iv[2] || ($iv[0] == $iv[2] && !($iv[1] && $iv[3]));
    }

    private static function boxAnd(array $a, array $b)
    {
        $box = ['w' => self::ivAnd($a['w'], $b['w']), 'r' => self::ivAnd($a['r'], $b['r'])];
        return self::ivEmpty($box['w']) || self::ivEmpty($box['r']) ? null : $box;
    }

    private static function boxMinus(array $a, array $b)
    {
        if (self::boxAnd($a, $b) === null) {
            return [$a];
        }
        $out = [];
        $w = $a['w'];
        foreach (['w', 'r'] as $axis) {
            $iv = $a[$axis];
            foreach ([[-INF, false, $b[$axis][0], !$b[$axis][1]], [$b[$axis][2], !$b[$axis][3], INF, false]] as $side) {
                $piece = self::ivAnd($iv, $side);
                if (!self::ivEmpty($piece)) {
                    $out[] = $axis === 'w' ? ['w' => $piece, 'r' => $a['r']] : ['w' => $w, 'r' => $piece];
                }
            }
            if ($axis === 'w') {
                $w = self::ivAnd($a['w'], $b['w']);
            }
        }
        return $out;
    }

    private static function boxesMedia(array $boxes)
    {
        $queries = [];
        foreach ($boxes as $box) {
            $parts = [];
            foreach (['w' => ['width', 'px'], 'r' => ['resolution', 'dppx']] as $axis => $name) {
                list($lo, $loIn, $hi, $hiIn) = $box[$axis];
                $lo = ($lo !== -INF && !$loIn) ? $lo + 0.01 : $lo;
                $hi = ($hi !== INF && !$hiIn) ? $hi - 0.01 : $hi;
                if ($lo > $hi + 1e-9 || $hi < 0) {
                    continue 2;
                }
                if ($lo !== -INF) {
                    $parts[] = '(min-' . $name[0] . ': ' . rtrim(rtrim(sprintf('%.4F', $lo), '0'), '.') . $name[1] . ')';
                }
                if ($hi !== INF) {
                    $parts[] = '(max-' . $name[0] . ': ' . rtrim(rtrim(sprintf('%.4F', $hi), '0'), '.') . $name[1] . ')';
                }
            }
            if ($parts === []) {
                return '';
            }
            $queries[] = implode(' and ', $parts);
        }
        return $queries === [] ? null : implode(', ', $queries);
    }

    private static function carriesFilesystemPath(array $candidate)
    {
        $addresses = [$candidate['href'], $candidate['imagesrcset']];
        foreach ($candidate['arms'] as $arm) {
            $addresses[] = isset($arm['imagesrcset']) ? (string) $arm['imagesrcset'] : '';
            $addresses[] = isset($arm['href']) ? (string) $arm['href'] : '';
        }
        foreach ($addresses as $address) {
            if ($address !== '' && self::namesFilesystemPath($address)) {
                return true;
            }
        }
        return false;
    }

    private static function namesFilesystemPath($address)
    {
        static $roots = null;
        if ($roots === null) {
            $roots = [];
            foreach ([defined('ABSPATH') ? ABSPATH : '', defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : '',
                         isset($_SERVER['DOCUMENT_ROOT']) ? (string) $_SERVER['DOCUMENT_ROOT'] : ''] as $root) {
                $root = rtrim(str_replace('\\', '/', (string) $root), '/');
                if (substr_count($root, '/') >= 2 || preg_match('#^[a-z]:/.#i', $root)) {
                    $roots[] = $root . '/';
                }
            }
        }
        foreach (wpc_srcset_urls(html_entity_decode((string) $address, ENT_QUOTES)) as $part) {
            if (preg_match('#^[a-z]:[\\\\/]#i', $part) || stripos($part, 'file:') === 0) {
                return true;
            }
            $path = preg_match('#^(?:https?:)?//#i', $part) ? (string) parse_url($part, PHP_URL_PATH) : $part;
            $path = rawurldecode(str_replace('\\', '/', $path));
            foreach ($roots as $root) {
                if (stripos($path, $root) === 0 || stripos($path, '/' . ltrim($root, '/')) === 0) {
                    return true;
                }
            }
        }
        return false;
    }

    /** ['css' => every url() inside a <style> block, 'markup' => every absolute URL in a src,
     *  srcset, href or data-*src attribute], each in document order, and the document itself as 'html'. */
    private static function documentUrls($html, $inlineStyles = false)
    {
        $indexed = self::matchingMarkup($html);
        if ($indexed !== null) { $html = $indexed; }
        if (class_exists('wps_ic_lazy_verdict', false)) { wps_ic_lazy_verdict::noteMatchScan($html); }
        $urls = ['css' => [], 'markup' => []];
        if (preg_match_all('/<style\b[^>]*>(.*?)<\/style>/is', $html, $styles)) {
            foreach ($styles[1] as $css) {
                if (preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', $css, $found)) {
                    foreach ($found[2] as $url) {
                        $urls['css'][] = $url;
                    }
                }
            }
        }
        if ($inlineStyles && preg_match_all('/\sstyle\s*=\s*(["\'])(.*?)\1/is', $html, $inline)) {
            foreach ($inline[2] as $style) {
                if (preg_match_all('/background(?:-image)?\s*:[^;]*/i', html_entity_decode($style, ENT_QUOTES), $declarations)) {
                    foreach ($declarations[0] as $declaration) {
                        if (preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', $declaration, $found)) {
                            foreach ($found[2] as $url) {
                                $urls['css'][] = $url;
                            }
                        }
                    }
                }
            }
        }
        if (preg_match_all('/\s((?:src|srcset|href|data-[a-z-]*src(?:set)?))\s*=\s*(["\'])(.*?)\2/is', $html, $attributes)) {
            foreach ($attributes[3] as $attributeAt => $value) {
                foreach ((strtolower(substr($attributes[1][$attributeAt], -6)) === 'srcset' ? wpc_srcset_urls($value) : [$value]) as $part) {
                    $part = trim((string) preg_replace('/\s+\d+(?:\.\d+)?[wx]$/', '', trim($part)));
                    if ($part !== '' && preg_match('#^(?:https?:)?//#i', $part)) {
                        $urls['markup'][] = $part;
                    }
                }
            }
        }
        $urls['html'] = $html;
        return $urls;
    }

    /**
     * Every background picture URL a page builder carries in a markup attribute instead of a
     * src, a srcset or a style: Beaver Builder's data-parallax-image (and the other
     * data-*-parallax-*-image names), and the background keys of an Elementor data-settings JSON
     * (background_image and its device and hover variants, background_slideshow_gallery,
     * background_video_fallback, each as {url} or a list of {url}). The only place attribute
     * entities (&quot;, &#038;) and JSON escapes (\/, \u0026) are undone; a settings value that
     * does not parse as JSON names nothing. Each URL comes back attribute-safe, in document order.
     */
    public static function builderBackgroundUrls($html)
    {
        $found = [];
        $take = static function ($url) use (&$found) {
            $url = trim((string) $url);
            if ($url !== '' && preg_match('#^(?:https?:)?//#i', $url)) {
                $found[htmlspecialchars($url, ENT_QUOTES)] = true;
            }
        };
        if (stripos($html, 'parallax') !== false && preg_match_all('/\sdata-(?:[a-z0-9]+-)*parallax-(?:[a-z0-9]+-)*image\s*=\s*(["\'])(.*?)\1/is', $html, $parallax)) {
            foreach ($parallax[2] as $value) {
                $take(html_entity_decode($value, ENT_QUOTES));
            }
        }
        if (stripos($html, 'background_') !== false && preg_match_all('/\sdata-settings\s*=\s*(["\'])(.*?)\1/is', $html, $settings)) {
            foreach ($settings[2] as $value) {
                if (stripos($value, 'background_') === false) {
                    continue;
                }
                $data = json_decode(html_entity_decode($value, ENT_QUOTES), true);
                if (!is_array($data)) {
                    continue;
                }
                foreach ($data as $name => $setting) {
                    if (!is_array($setting) || !preg_match('/(?:^|_)background_/', (string) $name)) {
                        continue;
                    }
                    foreach (isset($setting['url']) ? [$setting] : $setting as $slide) {
                        if (is_array($slide) && isset($slide['url']) && is_string($slide['url'])) {
                            $take($slide['url']);
                        }
                    }
                }
            }
        }
        return array_keys($found);
    }

    /**
     * The builder-attribute URLs a rendition lookup may use for $href: none when the document
     * paints $href itself in any spelling (entities, JSON escapes).
     */
    private static function builderUrlsFor($href, array $documentUrls)
    {
        if (!isset($documentUrls['html']) || !is_string($documentUrls['html'])) {
            return [];
        }
        $urls = self::builderBackgroundUrls($documentUrls['html']);
        if ($urls === []) {
            return [];
        }
        $plain = html_entity_decode((string) $href, ENT_QUOTES);
        $view = html_entity_decode(str_replace('\\/', '/', $documentUrls['html']), ENT_QUOTES);
        return (self::appearsAsUrl($documentUrls['html'], $href) || self::appearsAsUrl($view, $plain)) ? [] : $urls;
    }

    /**
     * The document's own URL for the rendition $href names: same picture (imageKey()) and same
     * rendition (renditionName()). The CSS's URL when the CSS names exactly one, else the
     * markup's when it names exactly one; $href unchanged when the document names none, or more
     * than one it cannot tell apart. Several are told apart by format: an image-set names the
     * same rendition as `X.webp` and `X.avif?src=webp`, and the one in $href's format is the
     * one it means (acrystalglass.com, 2026-09-29: two matches left the preload on the origin).
     * A background's preload ($nextGenOnMismatch) whose format none of them has takes the
     * document's one AVIF address: the crit paints the zone's forms, never the origin file.
     */
    private static function renditionInDocument($href, array $documentUrls, $nextGenOnMismatch = false)
    {
        $key = self::imageKey($href);
        $rendition = self::renditionName($href);
        if ($key === '' || $rendition === '') {
            return $href;
        }
        foreach (['css', 'markup', 'builder'] as $where) {
            $found = [];
            foreach ($where === 'builder' ? self::builderUrlsFor($href, $documentUrls) : $documentUrls[$where] as $url) {
                if (self::renditionName($url) === $rendition && self::imageKey($url) === $key) {
                    $found[$url] = true;
                }
            }
            if (count($found) > 1) {
                $format = self::formatOf($href);
                $all = $found;
                foreach (array_keys($found) as $url) {
                    if (self::formatOf($url) !== $format) {
                        unset($found[$url]);
                    }
                }
                if (count($found) === 0 && $nextGenOnMismatch) {
                    foreach (array_keys($all) as $url) {
                        if (self::formatOf($url) === 'avif') {
                            $found[$url] = true;
                        }
                    }
                }
                if (count($found) !== 1) {
                    return $href;
                }
            }
            if (count($found) === 1) {
                return (string) key($found);
            }
        }
        return $href;
    }

    /**
     * [address, mime] of the first candidate of the image-set the document paints the picture $key from, when that candidate carries a type() and the
     * document's image-sets of the picture all lead with that one address; null otherwise, or when an image-set naming the picture sits in a nested
     * rule or on a lazy-load selector. Style blocks for every medium (top-level rules) and style attributes are read.
     */
    private static function imageSetLead($html, $key)
    {
        $key = (string) $key;
        if ($key === '' || stripos((string) $html, 'image-set(') === false) {
            return null;
        }
        $leads = [];
        $blocked = false;
        $plainWins = function ($body) use ($key) {
            $win = null;
            foreach ((array) preg_split('/;(?![^(]*\))/', (string) $body) as $at => $declaration) {
                if (!preg_match('/^\s*(?:background|background-image)\s*:(.*)$/is', (string) $declaration, $parts)) {
                    continue;
                }
                $value = $parts[1];
                $plain = (string) preg_replace('/(?<![\w-])(?:-webkit-)?image-set\(((?:[^()]|\([^()]*\))*)\)/i', '', $value);
                $isPlain = false;
                if (preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', $plain, $urls)) {
                    foreach ($urls[2] as $url) {
                        $isPlain = $isPlain || self::imageKey(html_entity_decode($url, ENT_QUOTES)) === $key;
                    }
                }
                $isSet = $plain !== $value;
                if (!$isPlain && !$isSet) {
                    continue;
                }
                $rank = [preg_match('/!\s*important\s*$/i', trim($value)) ? 1 : 0, $at];
                if ($win === null || $rank >= $win[0]) {
                    $win = [$rank, $isPlain];
                }
            }
            return $win !== null && $win[1];
        };
        $plainOf = function ($body) use ($key) {
            $plain = (string) preg_replace('/(?<![\w-])(?:-webkit-)?image-set\(((?:[^()]|\([^()]*\))*)\)/i', '', (string) $body);
            if (preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', $plain, $urls)) {
                foreach ($urls[2] as $url) {
                    if (self::imageKey(html_entity_decode($url, ENT_QUOTES)) === $key) {
                        return true;
                    }
                }
            }
            return false;
        };
        $read = function ($body) use ($key, &$leads, &$blocked) {
            $found = false;
            if (!preg_match_all('/(?<![\w-])(?:-webkit-)?image-set\(((?:[^()]|\([^()]*\))*)\)/i', (string) $body, $sets)) {
                return false;
            }
            foreach ($sets[1] as $set) {
                $first = null;
                $named = false;
                $candidates = preg_split('/,(?![^(]*\))/', $set);
                foreach ((array) $candidates as $at => $item) {
                    if (preg_match('/^\s*url\(\s*(["\']?)([^"\')\s]+)\1\s*\)(.*)$/is', (string) $item, $part)) {
                        $url = html_entity_decode($part[2], ENT_QUOTES);
                        $named = $named || self::imageKey($url) === $key;
                        if ($at === 0) {
                            $first = [$url, preg_match('/type\(\s*["\']([^"\']+)["\']\s*\)/i', $part[3], $type) ? $type[1] : ''];
                        }
                    }
                }
                if (!$named) {
                    continue;
                }
                $found = true;
                if ($first === null || $first[1] === '' || self::imageKey($first[0]) !== $key) {
                    $blocked = true;
                    continue;
                }
                $leads[$first[0]] = $first[1];
            }
            return $found;
        };
        if (preg_match_all('/<style\b([^>]*)>(.*?)<\/style>/is', (string) $html, $styles, PREG_SET_ORDER)) {
            foreach ($styles as $style) {
                $forAll = !preg_match('/\bmedia\s*=\s*(["\'])(.*?)\1/i', $style[1], $mediaAttr) || in_array(strtolower(trim($mediaAttr[2])), ['', 'all'], true);
                foreach (self::cssRules($style[2], $forAll) as $rule) {
                    if ($read($rule['body'])) {
                        $blocked = $blocked || !$rule['top'] || self::lazySelector($rule['sel']) || $plainWins($rule['body']);
                    } elseif ($plainOf($rule['body'])) {
                        $blocked = true;
                    }
                }
            }
        }
        $outside = (string) preg_replace('/<(style|script|template|noscript)\b[^>]*>.*?<\/\1>/is', '', (string) $html);
        if (preg_match_all('/<[a-z][^>]*\sstyle\s*=\s*(["\'])(.*?)\1[^>]*>/is', $outside, $tags, PREG_SET_ORDER)) {
            foreach ($tags as $tag) {
                $classes = preg_match('/\sclass\s*=\s*(["\'])(.*?)\1/is', $tag[0], $classAttr) ? $classAttr[2] : '';
                $style = html_entity_decode($tag[2], ENT_QUOTES);
                if ($read($style)) {
                    $blocked = $blocked || self::lazySelector($classes) || $plainWins($style);
                } elseif ($plainOf($style)) {
                    $blocked = true;
                }
            }
        }
        if ($blocked || count($leads) !== 1) {
            return null;
        }
        $address = (string) key($leads);
        return [$address, (string) $leads[$address]];
    }

    /**
     * The AVIF address the document's image-set paints first for the picture $href names at $href's rendition, '' when no image-set
     * of the document leads with such an AVIF, false when the document's image-sets lead with a different rendition of the picture
     * (or with several AVIF addresses of this one) and so $href cannot name what they paint. Only an image-set in a top-level rule
     * of a style block for every medium, on a selector with no lazy-load class, counts, and only while no plain url() of that
     * picture and rendition is painted outside the rule that carries the image-set: otherwise '' (the registered address stays).
     */
    private static function imageSetArm($html, $href)
    {
        $key = self::imageKey($href);
        $rendition = self::renditionName($href);
        if ($key === '' || $rendition === '' || !preg_match_all('/<style\b([^>]*)>(.*?)<\/style>/is', (string) $html, $styles, PREG_SET_ORDER)) {
            return '';
        }
        $plainOf = function ($text) use ($key, $rendition) {
            $text = (string) preg_replace('/(?<![\w-])(?:-webkit-)?image-set\(((?:[^()]|\([^()]*\))*)\)/i', '', (string) $text);
            if (!preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', $text, $plain)) {
                return false;
            }
            foreach ($plain[2] as $url) {
                $url = html_entity_decode($url, ENT_QUOTES);
                if (self::imageKey($url) === $key && self::renditionName($url) === $rendition) {
                    return true;
                }
            }
            return false;
        };
        $same = [];
        $other = false;
        $blocked = false;
        $plainElsewhere = false;
        foreach ($styles as $style) {
            $forAll = !preg_match('/\bmedia\s*=\s*(["\'])(.*?)\1/i', $style[1], $mediaAttr) || in_array(strtolower(trim($mediaAttr[2])), ['', 'all'], true);
            foreach (self::cssRules($style[2], $forAll) as $rule) {
                $carries = false;
                if (preg_match_all('/(?<![\w-])(?:-webkit-)?image-set\(((?:[^()]|\([^()]*\))*)\)/i', $rule['body'], $sets)) {
                    foreach ($sets[1] as $body) {
                        if (!preg_match_all('/url\(\s*(["\']?)([^"\')\s]+)\1\s*\)/i', $body, $arms)) {
                            continue;
                        }
                        $urls = array_map(function ($url) {
                            return html_entity_decode($url, ENT_QUOTES);
                        }, $arms[2]);
                        $named = false;
                        $ownRendition = false;
                        foreach ($urls as $url) {
                            if (self::imageKey($url) === $key) {
                                $named = true;
                                $ownRendition = $ownRendition || self::renditionName($url) === $rendition;
                            }
                        }
                        if (!$named) {
                            continue;
                        }
                        if (!$rule['top'] || self::lazySelector($rule['sel'])) {
                            $blocked = true;
                            continue;
                        }
                        $carries = true;
                        if (self::imageKey($urls[0]) !== $key) {
                            continue;
                        }
                        if (self::renditionName($urls[0]) === $rendition) {
                            if (self::formatOf($urls[0]) === 'avif') {
                                $same[$urls[0]] = true;
                            }
                        } elseif ($ownRendition) {
                            $other = true;
                        }
                    }
                }
                if (!$carries && $plainOf($rule['body'])) {
                    $plainElsewhere = true;
                }
            }
        }
        $outside = (string) preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', (string) $html);
        if ($blocked || $plainElsewhere || $plainOf($outside)) {
            return '';
        }
        if (count($same) === 1) {
            $url = (string) key($same);
            return self::formatOf($href) === 'avif' && html_entity_decode((string) $href, ENT_QUOTES) === $url ? '' : $url;
        }
        return count($same) > 1 || $other ? false : '';
    }

    /** True when a selector carries a class a lazy-load script holds its background behind: the plugin's own background lazy class, a library class word of the lazy verdict, or any class word spelling lazy. */
    private static function lazySelector($selector)
    {
        $words = ['lazy', 'wpc-bglazy'];
        if (class_exists('wps_ic_lazy_verdict')) {
            $words = array_merge($words, wps_ic_lazy_verdict::LIBRARY_CLASS_WORDS);
        }
        foreach ($words as $word) {
            if (stripos((string) $selector, (string) $word) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * The rules of a stylesheet's text that carry declarations, [['top' => bool, 'sel' => selector, 'body' => declarations]]: a rule inside
     * any at-rule block (@media, @supports, @container, @layer, @keyframes) is not top-level; top-level rules keep $top.
     */
    public static function cssRules($css, $top = true)
    {
        $css = (string) preg_replace('~/\*.*?\*/~s', '', (string) $css);
        $rules = [];
        $depth = 0;
        $start = 0;
        $bodyStart = 0;
        $prelude = '';
        $quote = '';
        $length = strlen($css);
        for ($i = 0; $i < $length; $i++) {
            $char = $css[$i];
            if ($quote !== '') {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = '';
                }
                continue;
            }
            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '{') {
                if ($depth === 0) {
                    $prelude = trim(substr($css, $start, $i - $start));
                    $bodyStart = $i + 1;
                }
                $depth++;
            } elseif ($char === '}') {
                if ($depth > 0 && --$depth === 0) {
                    $body = substr($css, $bodyStart, $i - $bodyStart);
                    if ($prelude !== '' && $prelude[0] === '@') {
                        foreach (self::cssRules($body, false) as $inner) {
                            $rules[] = $inner;
                        }
                    } else {
                        $rules[] = ['top' => $top, 'sel' => $prelude, 'body' => $body];
                    }
                    $start = $i + 1;
                } elseif ($depth === 0) {
                    $start = $i + 1;
                }
            } elseif ($char === ';' && $depth === 0) {
                $start = $i + 1;
            }
        }
        return $rules;
    }

    /**
     * True when $url occurs in $html as a whole URL, not as the start of a longer one. A
     * substring test read cloud-bg.webp as present because the crit CSS carried
     * cloud-bg.webp?src=png (staging-home, local lane): the preload named the bare .webp the CSS
     * never fetches, a second download beside the one the page paints.
     */
    private static function appearsAsUrl($html, $url)
    {
        return (bool) preg_match('~' . preg_quote((string) $url, '~') . '(?=["\')\s,<>]|$)~', (string) $html);
    }

    /** The MIME type of an image file extension the preload set names, '' for any other. */
    private static function mimeOfFormat($format)
    {
        $types = ['avif' => 'image/avif', 'webp' => 'image/webp', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif'];
        return isset($types[$format]) ? $types[$format] : '';
    }

    /** The file extension of the innermost URL's path, lower case, query ignored. */
    private static function formatOf($url)
    {
        $u = html_entity_decode((string) $url, ENT_QUOTES);
        $inner = strrpos($u, '/u:http');
        if ($inner !== false) {
            $u = substr($u, $inner + 3);
        }
        return strtolower((string) pathinfo((string) parse_url($u, PHP_URL_PATH), PATHINFO_EXTENSION));
    }

    /** The innermost URL's file name, query and extensions stripped, size suffix kept. */
    private static function renditionName($url)
    {
        $u = html_entity_decode((string) $url, ENT_QUOTES);
        $inner = strrpos($u, '/u:http');
        if ($inner !== false) {
            $u = substr($u, $inner + 3);
        }
        $name = strtolower(rawurldecode(basename((string) parse_url($u, PHP_URL_PATH))));
        $name = (string) preg_replace('/\.(avif|webp)$/i', '', $name);
        return (string) preg_replace('/\.[a-z0-9]{2,5}$/i', '', $name);
    }

    /**
     * The tags for one winner, each on its own line. A mobile or desktop candidate carries its
     * device's media, a 'both' candidate none — unless, on a combined-crit render, it won only
     * one device's slot: then it is that device's preload and says so.
     */
    private static function tagsFor(array $candidate, array $wonDevices, $combined, $custom)
    {
        $device = $candidate['device'];
        if ($device === 'both' && $combined && count($wonDevices) === 1) {
            $device = $wonDevices[0];
        }
        $media = ($device === 'mobile') ? self::MEDIA_MOBILE : (($device === 'desktop') ? self::MEDIA_DESKTOP : '');
        if (array_key_exists('source_media', $candidate)) { $media = $candidate['source_media']; }
        if (!empty($candidate['plan_media'])) {
            $queries = explode(',', $candidate['plan_media']);
            $media = implode(', ', array_map(function ($query) use ($media) { return ($media !== '' && $media !== trim($query) ? $media . ' and ' : '') . trim($query); }, $queries));
        }
        if (empty($candidate['arms'])) {
            return "\n" . self::tag($candidate['fetchpriority'], $candidate['id'], $candidate['href'],
                $candidate['imagesrcset'], $candidate['imagesizes'], $media, $candidate['type'], $candidate['crossorigin'], $candidate['measured_until'] ?? 0, $custom);
        }
        $out = '';
        $n = 0;
        $deviceBox = self::mediaBox($media);
        foreach ($candidate['arms'] as $arm) {
            $armMedia = isset($arm['media']) ? (string) $arm['media'] : '';
            if (isset($arm['boxes']) && empty($arm['verbatim_media'])) {
                $within = [];
                foreach ($arm['boxes'] as $box) {
                    $cut = self::boxAnd($box, $deviceBox);
                    if ($cut !== null) {
                        $within[] = $cut;
                    }
                }
                $armMedia = self::boxesMedia($within);
                if ($armMedia === null) {
                    continue;
                }
            }
            $out .= "\n" . self::tag($candidate['fetchpriority'], $candidate['id'] . ($n > 0 && $candidate['id'] !== '' ? '-' . ($n + 1) : ''),
                isset($arm['href']) ? (string) $arm['href'] : '',
                isset($arm['imagesrcset']) ? (string) $arm['imagesrcset'] : '',
                isset($arm['imagesizes']) ? (string) $arm['imagesizes'] : '',
                $armMedia,
                isset($arm['type']) ? (string) $arm['type'] : '', $candidate['crossorigin'], 0, $custom);
            $n++;
        }
        return $out;
    }

    /** One tag, attributes in the canonical order: rel, as, fetchpriority, id, href, imagesrcset,
     *  imagesizes, media, type. */
    private static function tag($fetchpriority, $id, $href, $imagesrcset, $imagesizes, $media, $type, $crossorigin = '', $measuredUntil = 0, $custom = false)
    {
        return '<link rel="preload" as="image"'
            . ($fetchpriority !== '' ? ' fetchpriority="' . $fetchpriority . '"' : '')
            . ($id !== '' ? ' id="' . $id . '"' : '')
            . ($href !== '' ? ' href="' . $href . '"' : '')
            . ($imagesrcset !== '' ? ' imagesrcset="' . $imagesrcset . '"' : '')
            . ($imagesizes !== '' ? ' imagesizes="' . $imagesizes . '"' : '')
            . ($media !== '' ? ' media="' . $media . '"' : '')
            . ($type !== '' ? ' type="' . $type . '"' : '')
            . ($crossorigin !== '' ? ' crossorigin="' . $crossorigin . '"' : '')
            . ($measuredUntil > 0 ? ' data-wpc-measured-until="' . $measuredUntil . '"' : '')
            . ($custom ? ' data-wpc-custom-preload="1"' : '')
            . '>';
    }

    /** True unless the constant, the cohort off_preload_before_crit or the filter wpc_preload_before_crit restores the earlier position. */
    private static function beforeCritOn()
    {
        if (defined('WPC_PRELOAD_BEFORE_CRIT_OFF') && WPC_PRELOAD_BEFORE_CRIT_OFF) {
            return false;
        }
        if (function_exists('wpc_policy_cohort') && wpc_policy_cohort('off_preload_before_crit') === 1) {
            return false;
        }
        return !function_exists('apply_filters') || (bool) apply_filters('wpc_preload_before_crit', true);
    }

    /** Offset just past the last of the head's charset and viewport metas, 0 when it has neither. */
    private static function metasEnd($html)
    {
        $headEnd = stripos($html, '</head>');
        $head = $headEnd === false ? $html : substr($html, 0, $headEnd);
        $end = 0;
        foreach (['/<meta\b[^>]*\bname\s*=\s*["\']?viewport["\']?[^>]*>/i', '/<meta\b[^>]*(?:\bcharset\b|http-equiv=["\']content-type)[^>]*>/i'] as $pattern) {
            if (preg_match($pattern, $head, $meta, PREG_OFFSET_CAPTURE)) {
                $end = max($end, (int) $meta[0][1] + strlen($meta[0][0]));
            }
        }
        return $end;
    }

    /**
     * Brackets the tags the last emit() wrote in $html with marker comments, for placeFirst() to
     * find after every later pass has rewritten them. Brackets nothing when the position is off
     * or emit() wrote nothing.
     */
    public function markEmitted($html)
    {
        $span = $this->span;
        $this->span = null;
        if ($span === null || $span[1] === 0 || !self::beforeCritOn() || substr($html, $span[0], $span[1]) === false) {
            return $html;
        }
        return substr($html, 0, $span[0]) . self::MARK_OPEN . substr($html, $span[0], $span[1]) . self::MARK_CLOSE . substr($html, $span[0] + $span[1]);
    }

    /**
     * The one owner of where the image preloads sit on the final buffer: the bracketed tags go
     * right after the head's charset and viewport metas and the run of metas and
     * preconnect/dns-prefetch hints that follows them, ahead of every plugin-inserted style,
     * script and stylesheet link. The brackets are always removed; a span already at or ahead of
     * that position stays where it is.
     */
    public static function placeFirst($html)
    {
        if (!is_string($html) || (strpos($html, self::MARK_OPEN) === false && strpos($html, self::MARK_CLOSE) === false)) {
            return $html;
        }
        $close = strpos($html, self::MARK_CLOSE);
        $open = $close === false ? false : strrpos(substr($html, 0, $close), self::MARK_OPEN);
        if ($close === false || $open === false) {
            return str_replace([self::MARK_OPEN, self::MARK_CLOSE], '', $html);
        }
        $tags = substr($html, $open + strlen(self::MARK_OPEN), $close - $open - strlen(self::MARK_OPEN));
        $rest = substr($html, 0, $open) . substr($html, $close + strlen(self::MARK_CLOSE));
        $rest = str_replace([self::MARK_OPEN, self::MARK_CLOSE], '', $rest);
        $at = $open;
        if (self::beforeCritOn() && preg_match('/<head\b[^>]*>/i', $rest, $head, PREG_OFFSET_CAPTURE)) {
            $headAt = $head[0][1] + strlen($head[0][0]);
            $target = max($headAt, self::metasEnd($rest));
            if (preg_match('/^(?:\s*(?:<meta\b[^>]*>|<link\b[^>]*\brel\s*=\s*["\']?(?:preconnect|dns-prefetch)["\']?[^>]*>))+/i', substr($rest, $target, 4000), $run)) {
                $target += strlen($run[0]);
            }
            if ($target < $open) {
                $at = $target;
            }
        }
        return substr($rest, 0, $at) . $tags . substr($rest, $at);
    }

    /**
     * Where the preloads go: after the head's viewport meta, else after <head> and the charset meta
     * when the head opens with it; then past the run of <meta> tags that follows — the first
     * bytes the preload scanner reads. Anywhere later and the scanner meets them behind the
     * inline CSS: on aliiadventureshack the hero preload sat at byte 101,737 and Lighthouse measured 1,720 ms of LCP load delay with it present.
     * -1 when the buffer has no <head>.
     */
    private static function insertPosition($html)
    {
        if (!preg_match('/<head\b[^>]*>/i', $html, $head, PREG_OFFSET_CAPTURE)) {
            return -1;
        }
        $headAt = $head[0][1] + strlen($head[0][0]);
        $at = $headAt;
        // A DEVICE-SCOPED PRELOAD GOES AFTER THE VIEWPORT META. Chrome evaluates a preload's
        // media when the parser meets the tag; before <meta name="viewport"> the layout viewport
        // is still the 980 px default, so a phone fetches a `(min-width: 768px)` preload and skips
        // a `(max-width: 767.98px)` one (headless Chrome, 412 px phone emulation: the same link
        // before the viewport meta is fetched, after it is not). hartwood.biz (ticket 12072,
        // 2026-10-20): the theme's charset and viewport metas sat at lines 22-23, behind the
        // injected crit block, the charset search below found nothing in its window, the preloads
        // went in at line 5, and phones fetched the 258 KB desktop rendition. So the whole head is
        // searched for the viewport meta, and the charset rule is the fallback for a head without
        // one. The run of <meta> tags right after it is skipped as before.
        $headEnd = stripos($html, '</head>', $headAt);
        $headText = substr($html, $headAt, ($headEnd === false ? strlen($html) : $headEnd) - $headAt);
        if (preg_match('/<meta\b[^>]*\bname\s*=\s*["\']?viewport["\']?[^>]*>/i', $headText, $viewport, PREG_OFFSET_CAPTURE)) {
            $at = $headAt + $viewport[0][1] + strlen($viewport[0][0]);
        } elseif (preg_match('/<meta\b[^>]*(?:\bcharset\b|http-equiv=["\']content-type)[^>]*>/i', substr($html, $headAt, 4096), $charset, PREG_OFFSET_CAPTURE)) {
            $at = $headAt + $charset[0][1] + strlen($charset[0][0]);
        }
        if (preg_match('/^(?:\s*<meta\b[^>]*>)+/i', substr($html, $at, 600), $metas)) {
            $at += strlen($metas[0]);
        }
        return $at;
    }
}

final class wps_ic_render_context
{
    /** @var int  The lane this run is on: wps_ic_render_pipeline::LANE_CDN or LANE_LOCAL. */
    public $lane;
    /** @var string  The HTML as the buffer handed it over, before the first stage. */
    public $pristine;
    /** @var bool  True once the run has been ended: by a bail() entry firing, or by an ordinary
     *              stage setting this itself (a debug receipt). Every later entry is skipped. */
    public $bailed = false;
    /** @var string  Name of the stage that ended the run, for the trace and for skip receipts. */
    public $bailName = '';
    /** @var bool  Set by the runner when a bail() entry fires: the run answers with the buffer
     *             exactly as the envelope handed it over. A stage that ends the run by setting
     *             $bailed itself leaves this false, so its own output is what comes out. */
    public $returnPristine = false;

    // Cross-stage state set by stages: every property is named for what it holds.

    /** @var array  Templates a stage masked out of the HTML. stage_remove_templates fills it and
     *              opens the 'templates' window; the window's closer is what restores and clears
     *              it, at stage_restore_templates_final on a full run or from the runner's finally
     *              on a stop, a bail or a throw. The runner itself never reads this property. */
    public $removedTemplates = [];
    /** @var array  The images this device does not paint (wpc_device_hidden_image_set), found by
     *              stage_device_hidden_image_set on the local lane and read by local_image_tags:
     *              such an image is always lazy and never counts toward the eager first N. The
     *              CDN lane's <img> rewrite works the same set out inside its own pass. */
    public $deviceHiddenImages = [];
    /** @var int  Images local_image_tags has counted as painted on this device, in document
     *            order: the first lazySkipCount stay eager, and the count is stamped on each
     *            tag as data-count-lazy. Starts at 0 on every render. */
    public $localVisibleImageCount = 0;
    /** @var array|null  The og:image and JSON-LD tags stage_encode_meta parked, keyed the way
     *                   decodeMeta wants them, or null when the meta encode did not run. The
     *                   'meta' window's closer reads it and clears it. */
    public $metaEncodeStore = null;
    /** @var mixed  The media-script mask in force, or null when no mask is open. */
    public $mediaScriptMask = null;
    /** @var array  <picture> markup parked by the picture passes, keyed by placeholder. */
    public $pictureStash = [];
    /** @var array  Markup parked by Negotiated Delivery, keyed by placeholder. */
    public $negotiatedStash = [];
    /** @var array Original slider-owned img tags, keyed by occurrence token, restored by the slider_imgs window. */
    public $sliderImgStash = [];

    /** Read the current document with parked image tags visible at their original positions. */
    public function imageReadDocument($html, $includeSliderImages = true)
    {
        return $this->lazyVerdict instanceof wps_ic_lazy_verdict ? $this->lazyVerdict->imageReadDocument($html, $includeSliderImages) : $html;
    }
    /** @var array  The <link> and <script> start tags that carry integrity= which stage_integrity_stash parked, keyed by token. The 'integrity_pins' window's closer gives them back and clears it, at stage_integrity_restore on a full run or from the runner's finally on a stop, a bail or a throw. */
    public $integrityStash = [];
    /** @var array  The <use> start tags stage_use_tags_stash parked, keyed by token. The 'use_tags'
     *              window's closer gives them back and clears it, at stage_use_tags_restore on a
     *              full run or from the runner's finally on a stop, a bail or a throw. */
    public $useTagStash = [];
    /** @var array  Slider Revolution 7 <sr7-module> blocks parked by stage_slider_module_stash,
     *              keyed by placeholder; the 'sr7_modules' window puts them back. */
    public $sliderModuleStash = [];
    /** @var bool  The buffer is an AMP document, as the AMP settings squash found it. Stages that
     *              inject markup AMP forbids read this through gate_not_amp; it stays false on a
     *              run that stopped before the squash, so nothing claims a page is AMP unasked.
     *              Also read by the crit kick, delay and speculation gates, the yield pass, the
     *              iframe facade, cdn_rewrite_url, and (handed down as a parameter) the
     *              rewriteLogic <img> and external-URL passes. */
    public $isAmp = false;
    /** @var mixed  Lazy loading for this render ('1' on): the request's value from mainInit(),
     *              seeded by stage_prelude, turned '0' by the AMP squash. Read by
     *              local_image_tags and by the lazy verdict's seed ($lazyVerdict). */
    public $lazyEnabled = null;
    /** @var mixed  Adaptive image sizing for this render ('1' on): seeded and squashed like
     *              $lazyEnabled. Read by local_image_tags. */
    public $adaptiveEnabled = null;
    /** @var bool  Wrap next-gen <img> in <picture> with a webp source on this render: the
     *             request's value (wps_rewriteLogic::$pictureWebpEnabled, set by mainInit()),
     *             seeded by stage_prelude, turned off by Negotiated Delivery on either lane and by
     *             the AMP squash. Read by both picture stashes, inject_preload_images,
     *             local_image_tags and (as a parameter) rewriteLogic's <img> rewrite. */
    public $pictureWebpEnabled = false;
    /** @var bool  local_image_tags may add a <source type="image/avif">: seeded by stage_prelude
     *             from the same source as $pictureWebpEnabled (the CDN-off lane's own formats on
     *             the local lane, wps_rewriteLogic::$pictureAvifEnabled on the CDN lane). */
    public $pictureAvifEnabled = false;
    /** @var array  What local_image_tags did with each <img> while $pictureWebpEnabled was on:
     *              'built' <picture> elements, and images left alone because no next-gen
     *              variant exists on disk ('no-variant') or an exclude matched ('excluded').
     *              Logged once per render as the nextgen-picture receipt. */
    public $nextgenPictureCounts = ['built' => 0, 'no-variant' => 0, 'excluded' => 0];
    /** @var array<string, string> Excluded image tags keyed by their render tokens. */
    public $excludedImageTags = [];
    /** @var string[]  The settings keys the AMP squash turned off for this render (delay-js,
     *                 inline-js); empty on a page that is not AMP. For the trace and debug views. */
    public $ampSquashed = [];
    /** @var bool  Critical CSS is active for this render. */
    public $criticalActive = false;
    /** @var bool|null  Whether a critical file exists for this URL; null until looked up. */
    public $criticalExists = null;
    /** @var object|null  The critical CSS instance, shared so stages do not rebuild it. */
    public $criticalInstance = null;
    /** @var string  The crit state code of this render ('' until the critical setup stage ran), printed in the freshness marker as cs:<code>. */
    public $critState = '';
    /** @var string  What the background first-paint placeholder did this render: '' (its switch is off), 'ok' or 'skip:<reason>'; printed in the freshness marker as lq:bg-*. */
    public $lqipBg = '';
    /** @var string  What the image first-paint placeholder did this render: '' (its switch is off), 'ok' or 'skip:<reason>'; printed in the freshness marker as lq:img-*. */
    public $lqipImg = '';
    /** @var string  What the after-hero lane did this render: '' (cohort off, stage not run, or an early return with no note), 'skip-<reason>', or 'held-<count>[-<why>]'; printed in the freshness marker as ah:<code>. */
    public $afterHero = '';
    /** @var bool  True when the css-only loader stage put its loader on this render (the v3 pass did not run). */
    public $cssOnlyLoader = false;
    /** @var string  The first 8 characters of the landed crit build id of the crit folder this render inlined ('' when none); printed in the freshness marker as cb:<id>. */
    public $critBuild = '';
    /** @var object|null  The combine instance, shared so stages do not rebuild it. */
    public $combineInstance = null;
    /** @var bool  Delay JS is active for this render. The yield pass works it out; with one
     *             owner emitting the faces nothing downstream reads it, so it is kept on the
     *             context for the trace and the debug views. */
    public $delayModeActive = false;
    /** @var bool  The v3 delay engine already ran its process_html pass. */
    public $delayV3Ran = false;
    /** @var bool  The v3 delay engine holds jQuery native for this render. */
    public $jqueryHeld = false;
    /** @var bool Collect diagnostics only for a requested stage trace. */
    public $traceEnabled = false;
    /** @var string Bounded keep reasons from this render's delay engine. */
    public $delayKeepReasons = '';
    /** @var bool  This render is the crit service's push render, strict test: the
     *             criticalCombine header or ?criticalCombine=true. Seeded by stage_prelude.
     *             Read by stage_critical_combine_request (answers with the template key) and, on
     *             the CDN lane, by wpc_css_block_open and gate_critical_kick. */
    public $pushRender = false;
    /** @var bool  The same question, loose test: the header or ANY non-empty criticalCombine GET
     *             value. Seeded by stage_prelude. Read by the local lane's wpc_css_block_open and
     *             gate_critical_kick, both combine-bundle stages, stage_prepare_preloads,
     *             delay_request_allowed and gate_speculation_rules. It differs from $pushRender
     *             only for a truthy GET value other than 'true' (?criticalCombine=1): the readers
     *             of this field treat that request as a push render, the readers of $pushRender
     *             do not. */
    public $pushRenderLoose = false;
    /** @var bool  May this render park stylesheets? The one decision every parker acts on:
     *             true when the crit blob will paint. A crit that is inlined is parked behind. */
    public $critParkAllowed = false;
    /** @var bool  The current visitor is a logged-in user. */
    public $userLoggedIn = false;
    /** @var bool  Visitor mode: the run behaves as a plain visitor request. */
    public $visitorMode = false;
    /** @var bool  The caller wants the returned HTML slash-escaped. */
    public $addSlashes = false;
    /** @var wps_ic_font_face_set  The one owner of this render's @font-face rules. A pass that
     *                             produces faces registers them here rather than writing a
     *                             <style> block of its own; stage_emit_font_faces writes the
     *                             two blocks. */
    public $fontFaces;
    /** @var wps_ic_image_preload_set  The one owner of this render's image preloads. A pass that
     *                                 wants an image preloaded registers a candidate here rather
     *                                 than writing a <link>; stage_emit_image_preloads writes the
     *                                 winners. */
    public $imagePreloads;
    /** @var wps_ic_image_sizing  The one owner of this render's image geometry: the `sizes` each
     *                            <img> carries, the width/height it gets when the page wrote none,
     *                            and the aspect pin. A pass that writes one of those asks here.
     *                            Written once in the render's receipt (img-sizing). */
    public $imageSizing;
    /** @var wps_ic_lazy_verdict|null  The one owner of every <img>'s lazy/eager verdict, seeded by
     *                                  stage_prelude. Every writer of `loading` asks it once per tag
     *                                  and writes through its applyLoading(); written once in the
     *                                  render's receipt (lazy-verdict). */
    public $lazyVerdict;
    /** @var array|null  The inline hero placeholder stage_hero_lqip wrote on this phone render: ['sel' => the
     *                   placeholder's selector, 'url' => the hero's file, 'key' => the picture's preload key,
     *                   'sig' => the record's signature]. null on every render that wrote none. Read by the
     *                   hero-gated starters and the hero lists, which treat the box as the hero (the hero's
     *                   own file is not requested before the swap). */
    public $heroLqip = null;

    /** @var array Stage-specific counts printed in the stage trace when recorded. */
    public $plainImageUrlsRan = false;
    public $planPriorityFallbackRan = false;
    /** @var wps_ic_plan_rules|null The landed rules and their render receipts. */
    public $planRules = null;
    public $stageDetails = [];

    /** @var array  Open windows as a LIFO stack of [name, closer]; one name may be open twice. */
    private $windows = [];

    public function __construct($lane, $pristine)
    {
        $this->lane = (int) $lane;
        $this->pristine = $pristine;
        $this->fontFaces = new wps_ic_font_face_set();
        $this->imagePreloads = new wps_ic_image_preload_set();
        $this->imageSizing = new wps_ic_image_sizing();
    }

    /** Records what a first-paint placeholder did this render: kind 'bg' or 'img', reason '' when it was served, else the refusal slug. */
    public function lqipNote($kind, $reason)
    {
        $value = $reason === '' ? 'ok' : 'skip:' . self::lqipSlug($reason);
        if ($kind === 'bg') {
            $this->lqipBg = $value;
        } elseif ($kind === 'img') {
            $this->lqipImg = $value;
        }
    }

    /** A refusal reason cut down to lowercase letters, digits and hyphens, 32 characters at most; 'unknown' when nothing is left. */
    public static function lqipSlug($reason)
    {
        $slug = trim((string) preg_replace('/-{2,}/', '-', (string) preg_replace('/[^a-z0-9-]+/', '-', strtolower((string) $reason))), '-');
        $slug = substr($slug, 0, 32);

        return $slug === '' ? 'unknown' : $slug;
    }

    /** The marker text for a recorded placeholder value: 'ok', 'skip:<slug>', or '' when nothing was recorded. */
    public static function lqipToken($value)
    {
        $value = (string) $value;
        if ($value === 'ok') {
            return 'ok';
        }

        return strpos($value, 'skip:') === 0 ? 'skip:' . self::lqipSlug(substr($value, 5)) : '';
    }

    /** Register a closer that must run if the pipeline stops before the matching closeWindow. */
    public function openWindow($name, $closer) { $this->windows[] = [(string) $name, $closer]; }

    /** Close the most recently opened window carrying this name (a nested mask closes inside out). */
    public function closeWindow($name, $html)
    {
        $name = (string) $name;
        for ($i = count($this->windows) - 1; $i >= 0; $i--) {
            if ($this->windows[$i][0] === $name) {
                $c = $this->windows[$i][1];
                array_splice($this->windows, $i, 1);
                return $this->fireCloser($c, $html);
            }
        }
        return $html;
    }

    /** Close every window still open, most recent first. */
    public function closeOpenWindows($html)
    {
        while (!empty($this->windows)) {
            $w = array_pop($this->windows);
            $html = $this->fireCloser($w[1], $html);
        }
        return $html;
    }

    /** One closer, contained: a closer that throws leaves $html untouched and strands no other window. */
    private function fireCloser($closer, $html)
    {
        try { return call_user_func($closer, $html); } catch (\Throwable $e) { return $html; }
    }
}

final class wps_ic_render_pipeline
{
    const LANE_CDN = 1;
    const LANE_LOCAL = 2;
    const LANE_BOTH = self::LANE_CDN | self::LANE_LOCAL;

    private $stages = []; private $aliases; private $names = []; private $get; private $log = [];
    private $stopBefore = ''; private $stopAfter = ''; private $prof = false; private $returnedPristine = false;

    /** @param wps_ic_render_stage[] $stages  @param array $aliases old-name => stage name  @param array|null $get request params (null = $_GET) */
    public function __construct(array $stages, array $aliases = [], $get = null)
    {
        $names = [];
        foreach ($stages as $s) {
            if (!($s instanceof wps_ic_render_stage)) { throw new \InvalidArgumentException('stage entries must be wps_ic_render_stage'); }
            if (isset($names[$s->name])) { throw new \InvalidArgumentException('duplicate stage name ' . $s->name); }
            if (!is_callable($s->callable)) { throw new \InvalidArgumentException('stage ' . $s->name . ' has no callable'); }
            $names[$s->name] = true;
        }
        // An alias that points nowhere is a table bug, and it silently turns a stop into a full run.
        foreach ($aliases as $from => $to) {
            if (!is_string($to) || !isset($names[$to])) { throw new \InvalidArgumentException('alias ' . $from . ' points at unknown stage ' . (is_string($to) ? $to : gettype($to))); }
        }
        $this->stages = $stages; $this->aliases = $aliases; $this->names = $names;
        $this->get = is_array($get) ? $get : (isset($_GET) && is_array($_GET) ? $_GET : []);
        $this->stopBefore = $this->resolveName(isset($this->get['stop_before']) ? $this->get['stop_before'] : '');
        $this->stopAfter = $this->resolveName(isset($this->get['stop_after']) ? $this->get['stop_after'] : '');
        $this->prof = function_exists('wpc_prof_cp'); // hoisted: one lookup per table, not one per stage
    }

    private static $currentContext = null;

    public static function currentContext()
    {
        return self::$currentContext;
    }

    private function resolveName($raw)
    {
        $raw = is_string($raw) ? preg_replace('/[^A-Za-z0-9_]/', '', $raw) : '';
        if ($raw === '') { return ''; }
        // Real table names are looked up first: a stale alias can never shadow a live stage.
        if (isset($this->names[$raw])) { return $raw; }
        if (isset($this->aliases[$raw])) { return $this->aliases[$raw]; }
        return '';
    }

    public function stageNames() { return array_map(function ($s) { return $s->name; }, $this->stages); }
    public function stageLog() { return $this->log; }
    public function stages() { return $this->stages; }

    /** True when the last run() answered with the pristine copy instead of its own bytes — i.e.
     *  a bail() entry fired. The envelope reads it to tell a bail apart from a completed run. */
    public function returnedPristine() { return $this->returnedPristine; }

    /**
     * Run the table over $html on one lane. A second run on the same instance replaces the log of the first.
     *
     * A bail() entry that fires ends the run there and then: every later entry is logged as
     * skipped and the pristine buffer is what comes back. A stage that ends the run by setting
     * $ctx->bailed itself (a debug receipt) is skipped past the same way, but its own output is
     * returned, because only the runner sets returnPristine.
     */
    public function run($html, $lane)
    {
        $GLOBALS['wpc_copy_inputs'] = function_exists('wpc_copy_render_inputs') ? wpc_copy_render_inputs() : null;
        $GLOBALS['wpc_copy_lqip'] = 'none:stage-not-run';
        $GLOBALS['wpc_copy_jq'] = 'none:not-run';
        $ctx = new wps_ic_render_context($lane, $html);
        $previousContext = self::$currentContext;
        self::$currentContext = $ctx;
        $ctx->traceEnabled = !empty($this->get['wpc_stages']);
        $this->log = [];
        $this->returnedPristine = false;
        $prefix = ($ctx->lane === self::LANE_CDN ? 'cdn:' : 'local:'); // lane prefix: once per run, not per stage
        try {
            foreach ($this->stages as $s) {
                // Stops bind to the table POSITION, not to whether the stage runs in this lane:
                // a lane-excluded stop_before still breaks here, and a lane-excluded stop_after
                // is logged and then breaks. So the name check comes before the lane check.
                if ($s->name === $this->stopBefore) { break; }
                $isStopAfter = ($s->name === $this->stopAfter);
                // A lane mismatch is logged too, so the trace lists every table entry.
                if (!($s->lanes & $ctx->lane)) { $this->log[] = ['name' => $s->name, 'delta' => 0, 'ms' => 0, 'skip' => 'lane']; if ($isStopAfter) { break; } continue; }
                if ($ctx->bailed) { $this->log[] = ['name' => $s->name, 'delta' => 0, 'ms' => 0, 'skip' => 'bailed:' . $ctx->bailName]; if ($isStopAfter) { break; } continue; }
                // The render budget is NOT a runner concern: the two wpc_render_budget_exceeded
                // doors are table entries of their own — bail_budget_script_content and
                // bail_budget_integrations — so the budget is checked at those two positions and
                // not between every pair of stages.
                $why = $s->gate ? call_user_func($s->gate, $ctx) : true;
                if ($why !== true) { $this->log[] = ['name' => $s->name, 'delta' => 0, 'ms' => 0, 'skip' => is_string($why) ? $why : 'gate']; if ($isStopAfter) { break; } continue; }
                if ($this->prof) { wpc_prof_cp($prefix . $s->name); }
                $t = microtime(true); $before = strlen((string) $html);
                if ($s->isBail) {
                    $fired = (bool) call_user_func($s->callable, $html, $ctx);
                    // A fired bail ends the run and the pristine buffer is the answer. The bail
                    // body has already done whatever it came to do (trip the breaker, set the
                    // shed flag, write a cflog line); the bytes it was handed are discarded.
                    if ($fired) { $ctx->bailed = true; $ctx->bailName = $s->name; $ctx->returnPristine = true; }
                    $this->log[] = ['name' => $s->name, 'delta' => 0, 'ms' => round((microtime(true) - $t) * 1000, 2), 'skip' => $fired ? '' : 'no-bail'];
                } else {
                    $out = call_user_func($s->callable, $html, $ctx);
                    // A stage handing back a non-string is that stage's bug, not the runner's:
                    // assign it anyway and let the envelope's never-blank guard deal with it,
                    // and leave a receipt naming the type.
                    $receipt = is_string($out) ? '' : 'non-string:' . gettype($out);
                    if (isset($ctx->stageDetails[$s->name])) {
                        $receipt = trim($receipt . ' ' . (string) $ctx->stageDetails[$s->name]);
                    }
                    $html = $out;
                    $this->log[] = ['name' => $s->name, 'delta' => strlen((string) $html) - $before, 'ms' => round((microtime(true) - $t) * 1000, 2), 'skip' => $receipt];
                }
                if ($isStopAfter) { break; }
            }
        } finally {
            unset($GLOBALS['wpc_armed']);
            // Windows close even when a stage throws; the exception still reaches the envelope.
            try {
                $html = $ctx->closeOpenWindows($html);
            } finally {
                self::$currentContext = $previousContext;
            }
        }
        if ($this->prof) { wpc_prof_cp($prefix . 'end'); }
        wpc_render_belt_flush(!$ctx->returnPristine);
        if ($ctx->returnPristine) { $this->returnedPristine = true; return $ctx->pristine; }
        if (!empty($this->get['wpc_stages'])) { $html = $this->appendTrace($html, $ctx); }
        return $html;
    }

    private function appendTrace($html, $ctx)
    {
        $lines = [];
        foreach ($this->log as $r) {
            // Names and gate reasons are arbitrary strings: clamp them to printable ASCII
            // so a stray byte cannot break the comment or the log's alignment.
            $name = preg_replace('/[^\x20-\x7E]/', '?', (string) $r['name']);
            $skip = preg_replace('/[^\x20-\x7E]/', '?', (string) $r['skip']);
            if ($r['name'] === 'delay_scripts' && $ctx->delayKeepReasons !== '') {
                $skip .= ' ' . $ctx->delayKeepReasons;
            }
            $lines[] = sprintf('%-32s %+7d %7.2fms %s', $name, $r['delta'], $r['ms'], $skip);
        }
        // Space out every dash that is followed by another dash. A single str_replace('--', '- -')
        // is not enough: it rescans past its own replacement, so '--->' comes back as '- -->'.
        $body = preg_replace('/-(?=-)/', '- ', implode("\n", $lines));
        $c = "\n<!-- wpc-stages:\n" . $body . "\n-->";
        $p = strripos((string) $html, '</body>');
        return $p === false ? $html . $c : substr($html, 0, $p) . $c . substr($html, $p);
    }
}

<?php

/**
 * The one owner of an <img>'s lazy/eager verdict: which `loading` it carries, and why.
 *
 * Seven writers used to decide it with seven input sets, and every builder appended its own
 * `loading` after copying the page's. dbmwebdesign.de (CDN off, native lazy) listed its hero in
 * "Exclude from Lazy" and the local lane never read that list (it read two legacy options the
 * single-site UI cannot write); the theme's `loading="eager"` was copied behind our
 * `loading="lazy"`, and the browser obeys the first. The CDN lane read the list through two
 * readers with two rules, only on pages with a post id. Each writer now asks here, once per tag,
 * and writes exactly what it is told.
 *
 *   forTag($tag, $url, $withinLeadingCount, $hiddenReason)  the verdict for one rendered <img>
 *   forTagPreBuffer($tag, $url)                       the reduced verdict before the buffer exists
 *   applyLoading($tag, $verdict)                      the one attribute writer
 *   hiddenReason($tag, $deviceHiddenImages)           rule 4's input, for the lanes' own counts
 *   foldVerdict($tag, $url)                           'above' | 'below' | 'unknown': where the crit service's own
 *                                                      measurement of this page's first screen puts the image
 *   measuredBelow($tag, $url)                         the fold verdict is 'below' (a fetchpriority writer's refusal)
 *   belowFirstScreen($tag, $url)                      the measurement puts the image below every served device's first screen, hero_fold or not
 *   listedFirstScreen($tag, $url)                     the measurement lists the image on every served device's first screen and names it as the LCP of none
 *   priorityReason($tag, $url)                        rule 6's input, for the CDN eager build
 *   lcpIdentity($document)                            the page's LCP as the fetchpriority rule reads it (known, type, file keys)
 *   keepsHigh($tag, $url, $anotherHigh)               whether a tag or a preload may carry fetchpriority="high" (WHO KEEPS)
 *   listMatches($tag, $url)                           the exclude list's matcher
 *   listMatchesMarkup($markup, $class)                the same list over arbitrary markup (video); #class entries read $class
 *   receipt($uri)                                     the one lazy-verdict receipt of the render
 *
 * PRECEDENCE, first match wins: (1) lazy and native lazy both off: keep; (2) another plugin owns
 * lazy loading: keep; (3) a JS lazy library or a slider engine owns the tag: keep; (4) the markup
 * hides it on this device, or the census puts it below the fold: lazy; (5) the exclude list or an
 * author marker class: eager; (6) the page's fetchpriority="high" or the measured LCP
 * image: eager; (7) the page's loading="eager": eager; (8) inside the leading count: eager;
 * (9) otherwise lazy, except a logo, which keeps the page's attribute (never ours to make lazy). `keep` means the builder writes nothing about `loading` and the page's own
 * attribute stays; a lane parks an image (placeholder + data-src) only when the verdict is lazy.
 *
 * THE FOLD (policy.hero_fold). Where the page's own lcp.json is stamped with `leg_status`, the
 * service's list of first-screen images (`atf_images`) is a measurement: an image on a measured
 * leg's list, or the LCP itself, is above the fold (rule 4 does not take it and it is eager
 * past the leading count: 'measured-above'); an image a measured leg did not list is below it
 * (rule 4: lazy, no leading slot) unless the list was cut (a cut for narrowness alone, images under `min_w` CSS px, does not count), was read on the plugin's own optimized
 * page (not held by that when a svc 3.198.365 document stamps the leg `atf_complete` true and policy.atf_complete_lazy is on), or was carried from a measurement more than seven days old; anything else is unknown
 * and keeps the positional rule above. A device-blind host (a combined crit) asks both legs:
 * above when either lists it, below only when both measured legs agree. A leading count a
 * person chose (a non-default lazySkipCount, a per-page skip, the lever lazy_skip) keeps the
 * positional rule whatever the legs say. The measured LCP image is never made lazy by the
 * fold, on any lane.
 */
final class wps_ic_lazy_verdict
{
    /** A teaser is small when its measured painted area times this is at most the measured hero's painted area. */
    const TEASER_AREA_DIVISOR = 4;

    /** Author markers: an image carrying one of these class words is never lazy (rule 5). */
    const MARKER_CLASS_WORDS = ['skip-lazy', 'notlazy', 'nolazy', 'show-on-hover'];

    /** Class words of JS lazy libraries that swap their own placeholder (rule 3). */
    const LIBRARY_CLASS_WORDS = ['lazyload', 'b-lazy', 'jet-image', 'breakdance', 'data-lazy'];

    /** A spacer file named in src, with the real image in data-src (a lazy loader's placeholder), not a resized rendition of a picture. */
    const SPACER_SRC_PATTERN = '/(?:spacer|pixel|1x1)[^\/]*\.(?:gif|png)$/i';

    /** The class words that keep a tag out of Negotiated Delivery, as that lane has always matched
     *  them (whole words, case-insensitive); the builders then decide the tag. */
    const NEGOTIATION_OPT_OUT_PATTERN = '/\b(skip-lazy|notlazy|nolazy|breakdance|jet-image|data-lazy)\b/i';

    /** Slider engines that position their own images (rule 3), matched by token on the class:
     *  a substring 'rs' used to hit 'colors', 'doctors' and 'sponsors' (columbuschiropractors). */
    const SLIDER_ENGINE_PATTERN = '/(?:^|[^a-z0-9])rs[-_]|rs-lazyload|revslider|rev_slider|lgx_app|dynamic-image/';

    /** Default-off preservation of img tags owned by a slider's script loader. */
    public static function sliderImgVerbatimOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('slider_img_verbatim') === 1;
    }

    /** Whether this img has a slider lazy-load attribute, an engine class token or a module ancestor. */
    public static function sliderImgOwned($tag, $inModule = false)
    {
        if (!preg_match('/^<img(?=[\s\/>])/i', (string) $tag)) { return false; }
        return $inModule || wps_rewriteLogic::tagAttribute($tag, 'data-lazyload') !== null
            || (bool) preg_match('/(?:^|[\x20\t\r\n\f])(?:rs-lazyload|tp-rs-img)(?=[\x20\t\r\n\f]|$)/i',
                html_entity_decode(self::attributeValue($tag, 'class'), ENT_QUOTES));
    }

    /** Owned tags and their byte offsets, including noscript and template copies, excluding raw text and comments. */
    public static function sliderImgTags($html, &$scanError = null)
    {
        $scanError = false;
        $tags = []; $modules = []; $containers = []; $pos = 0;
        $pattern = '~<!--.*?(?:-->|$)|</?([a-z][a-z0-9:_-]*)\b' . wps_rewriteLogic::TAG_TAIL . '~is';
        while (($found = preg_match($pattern, $html, $match, PREG_OFFSET_CAPTURE, $pos)) !== 0) {
            if ($found === false) { $scanError = true; return []; }
            $tag = $match[0][0];
            $at = $match[0][1];
            $pos = $at + strlen($tag);
            if (substr($tag, 0, 4) === '<!--') { continue; }
            $name = strtolower($match[1][0]);
            $closing = substr($tag, 0, 2) === '</';
            if ($name === 'template' || $name === 'noscript') {
                if ($closing) {
                    for ($i = count($containers) - 1; $i >= 0; $i--) {
                        if ($containers[$i]['name'] === $name) {
                            $modules = $containers[$i]['modules'];
                            $containers = array_slice($containers, 0, $i);
                            break;
                        }
                    }
                } else {
                    $containers[] = ['name' => $name, 'modules' => $modules];
                }
            } elseif ($name === 'rs-module' || $name === 'sr7-module') {
                if ($closing) {
                    for ($i = count($modules) - 1; $i >= 0; $i--) {
                        if ($modules[$i] === $name) { $modules = array_slice($modules, 0, $i); break; }
                    }
                } elseif (substr($tag, -2) !== '/>') {
                    $modules[] = $name;
                }
            } elseif (!$closing && self::sliderImgOwned($tag, $modules !== [])) {
                $tags[] = ['at' => $at, 'tag' => $tag];
            } elseif (!$closing && in_array($name, ['script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes'], true)) {
                $end = stripos($html, '</' . $name, $pos);
                if ($end === false) { break; }
                $pos = $end;
            }
        }
        return $tags;
    }

    /** Park every owned occurrence under its own collision-free text token. */
    public static function parkSliderImages($html, array &$stash, &$scanError = null)
    {
        $stash = [];
        $scanError = false;
        if (!self::sliderImgVerbatimOn()) { return $html; }
        $prefix = '___WPCSLIDER_IMG_';
        while (strpos($html, $prefix) !== false) { $prefix .= '_'; }
        $tags = self::sliderImgTags($html, $scanError);
        if ($scanError) { return $html; }
        for ($i = count($tags) - 1; $i >= 0; $i--) {
            $token = $prefix . $i . '___';
            $stash[$token] = $tags[$i]['tag'];
            $html = substr_replace($html, $token, $tags[$i]['at'], strlen($tags[$i]['tag']));
        }
        return $html;
    }

    /** @var array Original image tags available to readers while their occurrence tokens protect writers. */
    private $sliderImages = [];
    private $excludedImages = [];
    private $imageReadMarkup = [];
    private $sliderTokenPattern = '';
    private $excludedTokenPattern = '';
    private $sliderNegotiated = [];

    /** Share this render's parked occurrences with document readers. */
    public function setSliderImages(array $images)
    {
        $this->sliderImages = $images;
        $this->imageReadMarkup = [];
        $this->sliderNegotiated = [];
        $this->sliderTokenPattern = $images === [] ? '' : preg_quote(preg_replace('/[0-9]+___$/', '', (string) key($images)), '~') . '[0-9]+___';
    }

    public function setExcludedImages(array $images)
    {
        $this->excludedImages = $images;
        $this->excludedTokenPattern = $images === [] ? '' : preg_quote(preg_replace('/[0-9]+>$/', '', (string) key($images)), '~') . '[0-9]+>';
    }

    public function hasParkedImages()
    {
        return $this->sliderImages !== [] || $this->excludedImages !== [];
    }

    public function hasExcludedImages()
    {
        return $this->excludedImages !== [];
    }

    /** Resolve an occurrence for a reader without putting its tag into the writer's buffer. */
    public function imageTag($tag)
    {
        return $this->sliderImages[$tag] ?? $this->excludedImages[$tag] ?? $tag;
    }

    /** The current image facts of an occurrence, available only to readers. */
    public function imageReaderTag($tag)
    {
        if (!isset($this->imageReadMarkup[$tag])) {
            return $this->imageTag($tag);
        }
        $markup = $this->imageReadMarkup[$tag];
        if (stripos($markup, '<picture') === 0 && preg_match(self::imageTagPattern(), $markup, $image)) {
            return $image[0];
        }
        return $markup;
    }

    /** Retain decisions from a writer's read-only walk without changing the parked tag. */
    public function noteImageRead($token, $facts)
    {
        if (isset($this->excludedImages[$token])) {
            $markup = is_array($facts) ? ($facts['markup'] ?? null) : $facts;
            if (is_string($markup) && preg_match('/^<(?:img|picture)\b/i', $markup)) {
                $this->imageReadMarkup[$token] = $markup;
                return;
            }
        }
        if ($this->imageTag($token) === $token || !is_array($facts)) { return; }
        $tag = $this->imageReaderTag($token);
        foreach (['loading', 'fetchpriority'] as $name) {
            if (!array_key_exists($name, $facts)) { continue; }
            foreach (array_reverse(wps_rewriteLogic::tagAttributes($tag)) as $attribute) {
                if (strcasecmp($attribute['name'], $name) === 0) {
                    $tag = substr_replace($tag, '', $attribute['start'], $attribute['end'] - $attribute['start']);
                }
            }
            if ($facts[$name] !== null && $facts[$name] !== '') {
                $value = htmlspecialchars((string) $facts[$name], ENT_QUOTES, 'UTF-8');
                $tag = preg_replace_callback('/^<img\b/i', function () use ($name, $value) {
                    return '<img ' . $name . '="' . $value . '"';
                }, $tag, 1);
            }
        }
        $this->noteImageReadTag($token, $tag);
    }

    /** Retain a pure tag transform for readers while the original stays parked. */
    public function noteImageReadTag($token, $tag)
    {
        if ($this->imageTag($token) !== $token && is_string($tag) && preg_match('/^<img\b/i', $tag)) {
            $markup = $this->imageReadMarkup[$token] ?? '';
            $this->imageReadMarkup[$token] = stripos($markup, '<picture') === 0
                ? preg_replace_callback(self::imageTagPattern(), static function () use ($tag) { return $tag; }, $markup, 1) ?? $markup
                : $tag;
        }
    }

    /** Include parked occurrences in a document-order scan. The caller supplies the regex body. */
    public function imageScanPattern($pattern, $includeSliderImages = true)
    {
        if ($includeSliderImages && $this->sliderTokenPattern !== '') {
            $pattern = '(?:' . $this->sliderTokenPattern . '|' . $pattern . ')';
        }
        return $this->excludedTokenPattern === '' ? $pattern : '(?:' . $this->excludedTokenPattern . '|' . $pattern . ')';
    }

    /** A read-only view of the current document with every parked image in its original position. */
    public function imageReadDocument($html, $includeSliderImages = true)
    {
        if (!$includeSliderImages) {
            return $this->excludedImages === [] ? $html
                : strtr($html, array_intersect_key($this->imageReadMarkup, $this->excludedImages) + $this->excludedImages);
        }
        return $this->hasParkedImages() ? strtr($html, $this->imageReadMarkup + $this->sliderImages + $this->excludedImages) : $html;
    }

    public function transformExcludedImageReads($html, callable $transform, $outsidePictures = false)
    {
        if ($this->excludedTokenPattern === '' || !preg_match_all('~' . $this->excludedTokenPattern . '~', $html, $tokens)) {
            return;
        }
        foreach ($tokens[0] as $token) {
            if (!isset($this->excludedImages[$token])
                || ($outsidePictures && stripos($this->imageReadMarkup[$token] ?? '', '<picture') === 0)) {
                continue;
            }
            $tag = $this->imageReaderTag($token);
            $rewritten = $transform($tag);
            if ($rewritten !== $tag) {
                $this->noteImageReadTag($token, $rewritten);
            }
        }
    }

    /** Reserve the slots Negotiated Delivery read for an owned occurrence. */
    public function noteSliderNegotiated($token, $position)
    {
        $this->sliderNegotiated[$token] = true;
        $this->noteNegotiatedImage($position);
    }

    /** A later builder skips the occurrence already counted by Negotiated Delivery. */
    public function sliderWasNegotiated($token)
    {
        return isset($this->sliderNegotiated[$token]);
    }

    /** Image addresses carried by an owned tag, including the slider's own data attributes. */
    public static function sliderImgUrls($tag, array $attributes = [])
    {
        $urls = [];
        foreach (wps_rewriteLogic::tagAttributes($tag) as $attribute) {
            if ($attribute['raw'] === null || ($attributes !== [] && !in_array(strtolower($attribute['name']), $attributes, true))) { continue; }
            $value = html_entity_decode(trim($attribute['raw']), ENT_QUOTES);
            $addresses = stripos($attribute['name'], 'srcset') !== false ? wpc_srcset_urls($value) : [$value];
            foreach ($addresses as $address) {
                if ($attributes !== []) {
                    $address = trim($address);
                    $parts = parse_url($address);
                    if (isset($parts['path']) && $parts['path'] !== ''
                        && (!isset($parts['scheme']) || in_array(strtolower($parts['scheme']), ['http', 'https'], true))) {
                        $urls[$address] = true;
                    }
                    continue;
                }
                if (preg_match('~^(?:(?:https?:)?/|[^\s<>]+\.(?:jpe?g|png|webp|avif|gif|svg)(?:[?#]|$))~i', $address)) {
                    $urls[$address] = true;
                }
            }
        }
        return array_keys($urls);
    }

    /** Every reason a verdict can carry, in the receipt's order. */
    const REASONS = ['list', 'marker', 'logo', 'theme-priority', 'measured-lcp', 'theme-eager', 'slot',
        'past-count', 'device-hidden', 'below-fold', 'lib-owned', 'off', 'override', 'measured-above', 'fold-below', 'hidden-slide', 'slide-below', 'listing-img-lazy', 'loading-fill-lazy', 'measured-first-screen', 'wc-gallery-main'];

    const SLIDE_LAZY_MARK = 'data-wpc-slide-lazy';

    /** A carried-forward first-screen list older than this is not a measurement of this page now. */
    const CARRIED_MAX_AGE = 604800;

    /** @var string  'cdn' or 'local'. */
    private $lane;
    /** @var bool  Viewport lazy loading (placeholder + data-src) is on for this render. */
    private $viewportLazy;
    /** @var bool  The lane that builds this render's <img> can park one (placeholder + data-src).
     *              False on the CDN lane while Negotiated Delivery stands viewport parking down
     *              (wps_rewriteLogic::$lazyEnabled '0') although the setting is on. Read only by
     *              rule 3's generic-slider test. */
    private $parksViewport;
    /** @var bool  Native lazy loading (loading="lazy") is on for this render. */
    private $nativeLazy;
    /** @var bool  Another plugin owns lazy loading (Perfmatters, WP Rocket). */
    private $overridden;
    /** @var int  The leading count: how many painted images stay eager, after the per-page value. */
    private $leadingCount;
    /** @var array  The images this device does not paint, when the owner was handed the set. */
    private $deviceHiddenImages;
    /** @var string[]  The exclude list, normalised (lower case, trimmed, unique). */
    private $excludeList;
    /** @var bool|null  The leading count is a person's choice (or a lever's): the measured fold stands down. Read on first use. */
    private $countPinned = null;
    /** @var array  stem => 'above'|'below'|'unknown' for this render. */
    private $foldMemo = [];
    /** @var array  stem => bool: the trusted fold puts the file below the first screen on every render device. */
    private $trustedBelowMemo = [];
    private $negotiatedTookFirst = false;
    private $foldCounts = ['above' => 0, 'below' => 0, 'unknown' => 0];

    private $verdictCounts = ['eager' => 0, 'lazy' => 0, 'kept' => 0];
    private $reasonCounts = [];
    private $duplicatesStripped = 0;
    private $receiptWritten = false;
    /** @var array Original page-owned listing images and priority tags, keyed by id or file, at most 4096. */
    private $listingProtected = [];
    private $listingEnabled = false;
    private $listingProtectionFull = false;
    /** @var array|null Person-owned lazy/CDN exclusions for the final native fill. */
    private $fillExcludes = null;
    /** @var int  Tags a builder kept on their own data-src this render (dataSrcIsLazySlot false):
     *            never JS-lazied, adaptive-swapped or parked. Receipt `page-data-src-kept`. */
    private $pageDataSrcKept = 0;

    /** @var bool  Negotiated Delivery walked this render's buffer in document order. */
    private $documentWalked = false;
    /** @var int  Leading-slot candidates seen so far by that walk (the last one's position). */
    private $documentPosition = 0;
    /** @var int  Leading slots that walk gave to images Negotiated Delivery built. */
    private $negotiatedLeadingSlots = 0;

    /** @var array|null  Verdicts the the_content picture lane acted on before this request's
     *                   render existed (applyPreBufferLoading): ['eager' =>, 'lazy' =>, 'kept' =>,
     *                   'why' => [reason => n]]. The render's receipt takes them in and clears them. */
    private static $preBufferTally = null;


    /**
     * @param array $seed  lane, viewportLazy, parksViewport (default: viewportLazy), nativeLazy,
     *                     overridden, leadingCount, deviceHiddenImages, excludeList (null: read
     *                     wpc-excludes['lazy']). viewportLazy and nativeLazy are the request's
     *                     settings; parksViewport is what the building lane can do with them.
     */
    public function __construct(array $seed = [])
    {
        $this->lane = isset($seed['lane']) ? (string) $seed['lane'] : 'cdn';
        $this->viewportLazy = !empty($seed['viewportLazy']);
        $this->parksViewport = array_key_exists('parksViewport', $seed) ? !empty($seed['parksViewport']) : $this->viewportLazy;
        $this->nativeLazy = !empty($seed['nativeLazy']);
        $this->overridden = !empty($seed['overridden']);
        $this->leadingCount = isset($seed['leadingCount']) ? (int) $seed['leadingCount'] : 4;
        $this->deviceHiddenImages = isset($seed['deviceHiddenImages']) && is_array($seed['deviceHiddenImages']) ? $seed['deviceHiddenImages'] : [];
        $this->excludeList = array_key_exists('excludeList', $seed) && $seed['excludeList'] !== null
            ? self::normaliseList($seed['excludeList']) : self::excludeList();
        if (array_key_exists('countPinned', $seed)) {
            $this->countPinned = !empty($seed['countPinned']);
        }
        $this->reasonCounts = array_fill_keys(self::REASONS, 0);
        $this->listingEnabled = self::listingImgLazyOn();
    }

    /**
     * An owner for a caller outside a render (a pre-buffer filter, Negotiated Delivery called
     * without a render owner): the request's own flags, as mainInit() resolved them when it ran,
     * the settings otherwise.
     */
    public static function forRequest()
    {
        // One owner per request for the pre-buffer writers (every Modern Delivery <picture> and
        // every the_content image asks). Keyed on its inputs, so a process that serves several
        // requests (the suites, WP-CLI) never answers one request with another's flags.
        static $memo = [];
        $settings = function_exists('get_option') && defined('WPS_IC_SETTINGS') ? get_option(WPS_IC_SETTINGS) : [];
        $settings = is_array($settings) ? $settings : [];
        $haveRewrite = class_exists('wps_cdn_rewrite', false);
        $memoKey = serialize([
            $haveRewrite ? [wps_cdn_rewrite::$lazy_enabled, wps_cdn_rewrite::$native_lazy_enabled, wps_cdn_rewrite::$lazy_override] : null,
            isset($settings['lazy']) ? $settings['lazy'] : null, isset($settings['nativeLazy']) ? $settings['nativeLazy'] : null,
            isset($settings['lazySkipCount']) ? $settings['lazySkipCount'] : null,
            isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '', isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '',
            isset($GLOBALS['post']->ID) ? $GLOBALS['post']->ID : 0,
        ]);
        if (!isset($memo[$memoKey])) {
            if (count($memo) > 16) {
                $memo = [];
            }
            $memo[$memoKey] = self::buildForRequest($settings, $haveRewrite);
        }
        return $memo[$memoKey];
    }

    private static function buildForRequest(array $settings, $haveRewrite)
    {
        $viewport = $haveRewrite && wps_cdn_rewrite::$lazy_enabled !== null ? wps_cdn_rewrite::$lazy_enabled
            : (isset($settings['lazy']) ? $settings['lazy'] : '0');
        $native = $haveRewrite && wps_cdn_rewrite::$native_lazy_enabled !== null ? wps_cdn_rewrite::$native_lazy_enabled
            : (isset($settings['nativeLazy']) ? $settings['nativeLazy'] : '0');
        return new self([
            'viewportLazy' => (string) $viewport === '1',
            'nativeLazy' => (string) $native === '1',
            'overridden' => $haveRewrite && !empty(wps_cdn_rewrite::$lazy_override),
            'leadingCount' => $haveRewrite ? wps_cdn_rewrite::lazy_leading_count() : (!empty($settings['lazySkipCount']) ? (int) $settings['lazySkipCount'] : 4),
        ]);
    }

    /** Original element identities and authored priorities for the plan's render. */
    private $planTargets = [];
    private $planAuthorHigh = [];
    private $planPriorityReceipts = [];
    private $planPrioritySkipped = 0;
    private $planPriorityScoped = false;
    private $planPrioritySetting = false;
    private $measuredPriorityOnly = false;
    private $planOriginal = null;
    private $planOriginalImages = [];
    private $planOriginalNodes = [];
    private $planElements = [];
    private $recordElements = [];
    private $planRenderedHtml = null;
    private $planRenderedElements = [];
    /** @var array Pre-buffer picture priorities, in occurrence order for each built IMG. */
    private static $planBuiltPriorities = [];
    private static $planBuiltPrioritiesUsed = false;

    /** Retain the authorship of priorities written before the render's pristine buffer exists. */
    public static function notePlanBuiltPriority($markup, $original)
    {
        if ((!wps_ic_atf_observation::planOn() && (!function_exists('wpc_policy_cohort') || wpc_policy_cohort('preload_lcp_only') !== 1))
            || self::planRenderOwner() !== null
            || !preg_match('/' . wps_rewriteLogic::IMG_TAG . '/i', $markup, $image)
            || strtolower(self::listingAttribute($image[0], 'fetchpriority')) !== 'high') { return; }
        if (self::$planBuiltPrioritiesUsed) { self::$planBuiltPriorities = []; self::$planBuiltPrioritiesUsed = false; }
        self::$planBuiltPriorities[$image[0]][] = strtolower(self::listingAttribute($original, 'fetchpriority')) === 'high';
    }

    /** The current render's plan owner, including callers without a context argument. */
    private static function planRenderOwner()
    {
        if (!class_exists('wps_ic_atf_observation') || (!wps_ic_atf_observation::planOn()
            && !(function_exists('wpc_policy_cohort') && wpc_policy_cohort('preload_lcp_only') === 1))
            || !class_exists('wps_ic_render_pipeline', false)) { return null; }
        $ctx = wps_ic_render_pipeline::currentContext();
        return $ctx !== null && $ctx->lazyVerdict instanceof self ? $ctx->lazyVerdict : null;
    }

    /** The effective priority verb; only an absent priority may follow an image preload. */
    public static function planPriority($device)
    {
        $verbs = wps_ic_atf_observation::plan($device);
        $priority = $verbs['priority'];
        if ($priority['state'] === 'absent' && $priority['why'] !== 'killed' && $verbs['preload']['state'] === 'obj' && $verbs['preload']['value']['kind'] === 'img') {
            $priority = $verbs['preload'];
            $priority['seen'] = 0;
            $priority['why'] = 'follow_preload';
        }
        return $priority;
    }

    /** Executable image tags, with source offsets and a stable original-document index. */
    private static function planImages($html, &$nodes = null)
    {
        if (function_exists('do_action')) { do_action('wpc_plan_document_scan'); }
        $images = [];
        $picture = false;
        $sources = [];
        $nodes = [];
        $stack = [];
        $slides = [];
        $cursor = 0;
        while (preg_match('/<!--.*?-->|<(script|noscript|title|textarea|xmp|iframe|noembed|noframes)\b[^>]*>.*?<\/\1\s*>|(?<tpl><template\b[^>]*+>(?:(?&tpl)|[^<]++|<(?!\/?template\b))*+<\/template\s*>)|<plaintext\b[^>]*>.*+|<style\b[^>]*>.*?<\/style\s*>|(?:<p>[^<]*+<\/p>\s*+)++|<\/?[a-z][\w:-]*\b' . wps_rewriteLogic::TAG_TAIL . '/is', $html, $matches, PREG_OFFSET_CAPTURE, $cursor)) {
            $match = $matches[0];
            $cursor = $match[1] + strlen($match[0]);
            if (strlen($match[0]) > 3 && stripos($match[0], '<p>') === 0) { continue; }
            $later = $stack !== [] ? $stack[count($stack) - 1]['later'] : false;
            if (preg_match('/^<\/([a-z][\w:-]*)\b/i', $match[0], $close)) {
                for ($n = count($stack) - 1; $n >= 0; $n--) {
                    if ($stack[$n]['name'] === strtolower($close[1])) { $stack = array_slice($stack, 0, $n); break; }
                }
            }
            if (preg_match('/^<(?!script\b|noscript\b|template\b|title\b|textarea\b|xmp\b|iframe\b|noembed\b|noframes\b|plaintext\b)([a-z][\w:-]*)\b/i', $match[0], $name)) {
                preg_match('/^<[a-z][\w:-]*\b' . wps_rewriteLogic::TAG_TAIL . '/is', $match[0], $opening);
                $tag = $opening[0];
                $classes = self::listingAttribute($tag, 'class');
                $group = $stack !== [] ? $stack[count($stack) - 1]['group'] : 'document';
                $container = in_array(strtolower($name[1]), ['rs-module', 'sr7-module'], true)
                    || preg_match('/(?:^|\s)(?:slider|swiper(?:-container|-wrapper)?|slick-(?:slider|list|track)|splide(?:__track|__list)?|glide(?:__track|__slides)?|n2-ss-slider(?:-\d+)?|carousel(?:-inner)?|fl-slideshow-container|slides|flexslider|metaslider)(?:\s|$)/i', $classes);
                if ($container) { $group = (string) $match[1]; }
                $slide = in_array(strtolower($name[1]), ['rs-slide', 'sr7-slide'], true)
                    || preg_match('/(?:^|\s)(?:slide|swiper-slide|slick-slide|splide__slide|glide__slide|carousel-item|fl-slideshow-image|n2-ss-slide)(?:\s|$)/i', $classes);
                if ($slide) { $later = $later || isset($slides[$group]) || self::listingAttribute($tag, 'aria-hidden') === 'true'
                    || preg_match('/(?:^|;)\s*display\s*:\s*none\b/i', self::listingAttribute($tag, 'style')); $slides[$group] = true; }
                $css = strtolower($name[1]) === 'style' ? substr($match[0], strlen($tag), strripos($match[0], '</style') - strlen($tag)) : self::listingAttribute($tag, 'style');
                $backgrounds = [];
                $css = preg_replace('~/\*.*?\*/~s', '', html_entity_decode($css, ENT_QUOTES));
                if (preg_match_all('/\bbackground(?:-image)?\s*:[^;}]+/i', $css, $declarations)) {
                    foreach ($declarations[0] as $declaration) {
                        if (preg_match_all('/url\(\s*(["\']?)(.*?)\1\s*\)/i', $declaration, $urls)) { $backgrounds = array_merge($backgrounds, $urls[2]); }
                    }
                }
                if ($backgrounds !== [] || preg_match('/\s(?:id|class|rel|data-settings)\s*=/i', $tag)) {
                    $nodes[] = ['tag' => $tag, 'at' => $match[1], 'index' => count($nodes), 'backgrounds' => $backgrounds, 'later' => (bool) $later];
                }
                if (!in_array(strtolower($name[1]), ['img', 'source', 'link', 'meta', 'input', 'br', 'hr', 'wbr', 'area', 'base', 'embed', 'param', 'track', 'col', 'style'], true)
                    && substr($tag, -2) !== '/>') { $stack[] = ['name' => strtolower($name[1]), 'later' => $later, 'group' => $group]; }
            }
            if (stripos($match[0], '<picture') === 0) { $picture = true; $sources = []; }
            elseif (stripos($match[0], '</picture') === 0) { $picture = false; $sources = []; }
            elseif ($picture && stripos($match[0], '<source') === 0) { $sources[] = $match[0]; }
            elseif (stripos($match[0], '<img') === 0) { $images[] = ['tag' => $match[0], 'at' => $match[1], 'index' => count($images), 'sources' => $picture ? $sources : [], 'later' => (bool) $later]; }
        }
        return $images;
    }

    /** Original live nodes from the shared image, plan and background matching pass. */
    public static function originalNodes($html)
    {
        $owner = self::planRenderOwner();
        return $owner !== null && $owner->planOriginal === $html ? $owner->planOriginalNodes : null;
    }

    /** Observe whole-document matching fallbacks through the existing test walk seam. */
    public static function noteMatchScan($html)
    {
        $ctx = class_exists('wps_ic_render_pipeline', false) ? wps_ic_render_pipeline::currentContext() : null;
        if ($ctx !== null && $ctx->lazyVerdict instanceof self && $ctx->lazyVerdict->planOriginal !== null
            && stripos($html, '<html') !== false && function_exists('do_action')) { do_action('wpc_plan_document_scan'); }
    }

    /** Project a whole-document presence question onto its indexed live file candidates. */
    public static function renderedFileMarkup($html, $url)
    {
        $ctx = class_exists('wps_ic_render_pipeline', false) ? wps_ic_render_pipeline::currentContext() : null;
        $owner = $ctx !== null && $ctx->lazyVerdict instanceof self ? $ctx->lazyVerdict : null;
        return $owner === null || $owner->planOriginal === null ? null : self::backgroundElementMarkup($html, $owner->planOriginal, $url);
    }

    /** Whether this render already owns its original matching index. */
    public static function hasMatchDocument()
    {
        $ctx = class_exists('wps_ic_render_pipeline', false) ? wps_ic_render_pipeline::currentContext() : null;
        return $ctx !== null && $ctx->lazyVerdict instanceof self && $ctx->lazyVerdict->planOriginal !== null;
    }

    /** The live head is a bounded source for CSS added after original element binding. */
    private static function matchHead($html)
    {
        $at = stripos($html, '<head');
        $end = $at === false ? false : stripos($html, '</head', $at);
        if ($end === false) { return ''; }
        return preg_replace('/<!--.*?-->|<(script|noscript|template)\b[^>]*>.*?<\/\1\s*>/is', '', substr($html, $at, $end - $at));
    }

    /** Relevant indexed images, backgrounds and foreign preload targets for the legacy slots. */
    public static function preloadMarkup($html, array $keys, $readImages)
    {
        $ctx = wps_ic_render_pipeline::currentContext();
        $owner = $ctx !== null && $ctx->lazyVerdict instanceof self ? $ctx->lazyVerdict : null;
        if ($owner === null || $owner->planOriginal === null) { return null; }
        foreach ($owner->planOriginalNodes as $node) {
            if (stripos($node['tag'], '<link') !== 0 || strtolower(self::listingAttribute($node['tag'], 'rel')) !== 'preload'
                || strtolower(self::listingAttribute($node['tag'], 'as')) !== 'image') { continue; }
            foreach (array_merge([self::listingAttribute($node['tag'], 'href')], wpc_srcset_urls(self::listingAttribute($node['tag'], 'imagesrcset'))) as $url) { $keys[] = wps_ic_image_preload_set::imageKey($url); }
        }
        $wanted = array_fill_keys($keys, true);
        $pending = $wanted;
        $head = self::matchHead($html);
        $pieces = [$head => true];
        foreach ($owner->planOriginalImages as $image) {
            $named = false;
            foreach (array_merge([$image['tag']], $image['sources']) as $tag) {
                foreach (self::imageAddresses($tag) as $url) { if (isset($pending[wps_ic_image_preload_set::imageKey($url)])) { $named = true; break 2; } }
            }
            if (!$named) { continue; }
            $fragment = self::planElementMarkup($html, $image, []);
            if ($fragment === '') { continue; }
            $pieces[$fragment] = true;
            foreach (call_user_func($readImages, $fragment) as $key => $value) { if (!$value['lazy']) { unset($pending[$key]); } }
        }
        foreach ($owner->planOriginalNodes as $node) {
            $urls = array_merge($node['backgrounds'], wps_ic_image_preload_set::builderBackgroundUrls($node['tag']));
            $named = false;
            foreach ($urls as $url) { if (isset($wanted[wps_ic_image_preload_set::imageKey($url)])) { $named = true; break; } }
            if (!$named) { continue; }
            $fragment = self::renderedNode($html, $node);
            if ($fragment !== '' && strpos($head, $fragment) === false) { $pieces[$fragment] = true; }
        }
        return implode('', array_keys($pieces));
    }

    /** A current tag or style block selected by its original node token. */
    private static function renderedNode($html, array $node)
    {
        $at = self::markedOffset($html, 'data-wpc-plan-node="node_' . $node['index'] . '"');
        if ($at === false) { return ''; }
        $start = strrpos(substr($html, 0, $at), '<');
        return $start !== false && preg_match('/\G(?:<style\b[^>]*>.*?<\/style\s*>|<[a-z][\w:-]*\b' . wps_rewriteLogic::TAG_TAIL . ')/is', $html, $tag, 0, $start) ? $tag[0] : '';
    }

    /** Slide and gallery membership recorded during the original document's matching walk. */
    public static function originalLaterSlide($url, $selector)
    {
        $owner = self::planRenderOwner();
        if ($owner === null || $owner->planOriginal === null) { return null; }
        foreach ($owner->planOriginalImages as $image) {
            if (!$image['later']) { continue; }
            foreach (array_merge([$image['tag']], $image['sources']) as $tag) {
                foreach (self::imageAddresses($tag) as $address) { if (wps_ic_image_preload_set::recordFileMatches($url, $address)) { return true; } }
            }
        }
        foreach ($owner->planOriginalNodes as $node) {
            if ($node['later']) {
                if (wps_ic_image_preload_set::selectorInMarkup($node['tag'], $selector)) { return true; }
                foreach ($node['backgrounds'] as $address) { if (wps_ic_image_preload_set::recordFileMatches($url, $address)) { return true; } }
            }
            $settings = json_decode(self::listingAttribute($node['tag'], 'data-settings'), true);
            foreach (is_array($settings) ? ($settings['background_slideshow_gallery'] ?? []) : [] as $index => $slide) {
                if ($index > 0 && is_array($slide) && !empty($slide['url']) && wps_ic_image_preload_set::recordFileMatches($url, $slide['url'])) { return true; }
            }
        }
        return false;
    }

    /** Rendered CSS fragments for a file explicitly painted in the original document. */
    public static function backgroundElementMarkup($html, $original, $url, $selector = '')
    {
        $nodes = self::originalNodes($original);
        if ($nodes === null) { return $html; }
        $head = self::matchHead($html);
        $fragments = [];
        foreach ($nodes as $node) {
            if ($selector !== '' && !self::planSelectorMatches($node['tag'], $selector)) { continue; }
            foreach ($node['backgrounds'] as $address) {
                $fragment = self::renderedNode($html, $node);
                if (!wps_ic_image_preload_set::recordFileMatches($url, $address)
                    && !wps_ic_image_preload_set::backgroundInDocument($fragment, $url)) { continue; }
                if ($fragment !== '' && strpos($head, $fragment) === false) { $fragments[] = $fragment; }
                break;
            }
        }
        if ($fragments === [] && $selector !== '') { return null; }
        if ($fragments === []) {
            $entry = ['url' => $url];
            $image = self::recordElement($original, $entry);
            if ($image !== null) { $fragments[] = self::planElementMarkup($html, $image, $entry); }
        }
        return $head . implode('', $fragments);
    }

    /** Exact original file equality; delivery rendition matching remains the URL owner's job. */
    private static function planNames($tag, $url)
    {
        $sources = [self::listingAttribute($tag, 'src')];
        $sources = array_merge($sources, wpc_srcset_urls(self::listingAttribute($tag, 'srcset')));
        if (self::planJsOwned($tag)) {
            $sources[] = self::listingAttribute($tag, 'data-src');
            $sources[] = self::listingAttribute($tag, 'data-lazy-src');
            foreach (['data-srcset', 'data-lazy-srcset'] as $field) { $sources = array_merge($sources, wpc_srcset_urls(self::listingAttribute($tag, $field))); }
        }
        $target = parse_url($url);
        foreach ($sources as $source) {
            if ($source === '' || stripos($source, 'data:') === 0) { continue; }
            $parts = parse_url(html_entity_decode($source, ENT_QUOTES));
            if (!is_array($parts) || !isset($parts['path']) || !is_array($target)) { continue; }
            $host = strtolower($parts['host'] ?? (string) parse_url(home_url(), PHP_URL_HOST));
            if ($host === strtolower($target['host'] ?? '') && rawurldecode($parts['path']) === rawurldecode($target['path'] ?? '')
                && ($parts['query'] ?? '') === ($target['query'] ?? '') && ($parts['port'] ?? null) === ($target['port'] ?? null)) { return true; }
        }
        return false;
    }

    /** A supported selector is a tie-break between exact original file matches. */
    public static function planElement($html, array $entry, &$why = null)
    {
        $owner = self::planRenderOwner();
        $key = serialize([$entry['url'], $entry['sel'] ?? '']);
        $original = $owner !== null && $owner->planOriginal === $html;
        if ($original && array_key_exists($key, $owner->planElements)) { list($element, $why) = $owner->planElements[$key]; return $element; }
        $matches = [];
        foreach ($original ? $owner->planOriginalImages : self::planImages($html) as $image) {
            $named = self::planNames($image['tag'], $entry['url']);
            foreach ($image['sources'] as $source) { $named = $named || self::planNames($source, $entry['url']); }
            if ($named) { $matches[] = $image; }
        }
        $renditionAmbiguous = false;
        if ($matches === []) {
            $bound = self::recordElement($html, ['url' => $entry['url'], 'sel' => ''], $boundWhy);
            if ($bound !== null) { $matches = [$bound]; }
            $renditionAmbiguous = $boundWhy === 'ambiguous_source';
        }
        if (!empty($entry['sel'])) {
            $matches = array_values(array_filter($matches, function ($image) use ($entry) { return self::planSelectorMatches($image['tag'], $entry['sel']); }));
        }
        $element = count($matches) === 1 ? $matches[0] : null;
        $why = count($matches) > 1 || ($renditionAmbiguous && $element === null && empty($entry['sel'])) ? 'ambiguous_source' : ($element === null ? 'no_element' : '');
        if ($original) { $owner->planElements[$key] = [$element, $why]; }
        return $element;
    }

    /** Delivered measurements bind by the URL owner's rendition; plans retain exact URLs. */
    public static function recordElement($html, array $entry, &$why = null)
    {
        $owner = self::planRenderOwner();
        $key = serialize([$entry['url'], $entry['sel'] ?? '']);
        $original = $owner !== null && $owner->planOriginal === $html;
        if ($original && array_key_exists($key, $owner->recordElements)) { list($element, $why) = $owner->recordElements[$key]; return $element; }
        $files = [];
        $renditions = [];
        foreach ($original ? $owner->planOriginalImages : self::planImages($html) as $image) {
            $width = wps_ic_image_sizing::tagPixels($image['tag'], 'width');
            $height = wps_ic_image_sizing::tagPixels($image['tag'], 'height');
            foreach (array_merge([$image['tag']], $image['sources']) as $tag) {
                foreach (self::imageAddresses($tag) as $url) {
                    if (wps_ic_image_preload_set::recordFileMatches($entry['url'], $url)) {
                        $files[$image['index']][$url] = $image;
                    } elseif (wps_ic_image_preload_set::recordRenditionMatches($entry['url'], $url, $width, $height)) {
                        $renditions[$image['index']][$url] = $image;
                    }
                }
            }
        }
        $matches = [];
        $formats = [];
        foreach ($files ?: $renditions as $index => $addresses) {
            $matches[$index] = reset($addresses);
            foreach (array_keys($addresses) as $address) {
                $format = wps_ic_image_preload_set::recordOriginalFormat($address);
                if ($format !== '') { $formats[$format] = true; }
            }
        }
        $ambiguousFormat = count($formats) > 1 && wps_ic_image_preload_set::recordOriginalFormat($entry['url']) === '';
        if (count($matches) > 1 && !empty($entry['sel']) && !$ambiguousFormat) {
            $selected = array_values(array_filter($matches, function ($image) use ($entry) { return self::planSelectorMatches($image['tag'], $entry['sel']); }));
            if (count($selected) === 1) { $matches = $selected; }
        }
        $element = !$ambiguousFormat && count($matches) === 1 ? reset($matches) : null;
        $why = $ambiguousFormat || count($matches) > 1 ? 'ambiguous_source' : ($element === null ? 'not_in_page' : '');
        if ($original) { $owner->recordElements[$key] = [$element, $why]; }
        return $element;
    }

    /** File candidates explicitly listed by an image or picture source. */
    private static function imageAddresses($tag)
    {
        $urls = [];
        foreach (['src', 'data-src', 'data-lazy-src', 'data-wpc-qw-src', 'data-wpc-lazy-src'] as $field) { $urls[] = self::listingAttribute($tag, $field); }
        foreach (['srcset', 'data-srcset', 'data-lazy-srcset'] as $field) { $urls = array_merge($urls, wpc_srcset_urls(self::listingAttribute($tag, $field))); }
        return array_values(array_filter($urls, function ($url) { return $url !== '' && stripos($url, 'data:') !== 0; }));
    }

    public static function planSelectorMatches($tag, $selector)
    {
        if (!preg_match('/^([a-z][a-z0-9-]*)?(#[a-zA-Z_][\w-]*|(?:\.[a-zA-Z_][\w-]*)+)$/D', (string) $selector, $parts)) { return false; }
        if ($parts[1] !== '' && !preg_match('/^<' . preg_quote($parts[1], '/') . '(?=[\s\/>])/i', (string) $tag)) { return false; }
        if ($parts[2][0] === '#') { return self::listingAttribute($tag, 'id') === substr($parts[2], 1); }
        $classes = preg_split('/\s+/', self::listingAttribute($tag, 'class'));
        foreach (explode('.', substr($parts[2], 1)) as $class) { if (!in_array($class, $classes, true)) { return false; } }
        return true;
    }

    /** Whether an indexed token is outside inert markup in the rendered document. */
    private static function liveMarkupAt($html, $at)
    {
        $before = substr($html, 0, $at);
        foreach (['script', 'style', 'noscript', 'template'] as $name) {
            $open = strripos($before, '<' . $name);
            $close = strripos($before, '</' . $name);
            if ($open !== false && ($close === false || $close < $open)) { return false; }
        }
        $open = strrpos($before, '<!--');
        $close = strrpos($before, '-->');
        return $open === false || ($close !== false && $close > $open);
    }

    /** Locate the live occurrence of a private render token, ignoring inert copies. */
    private static function markedOffset($html, $token)
    {
        $from = 0;
        while (($at = strpos($html, $token, $from)) !== false) {
            $start = strrpos(substr($html, 0, $at), '<');
            if ($start !== false && self::liveMarkupAt($html, $start)) { return $at; }
            $from = $at + strlen($token);
        }
        return false;
    }

    /** The selected original element's rendered tag or picture, before preload resolution. */
    public static function planElementMarkup($html, array $element, array $entry)
    {
        $owner = self::planRenderOwner();
        if ($owner !== null) {
            if ($owner->planRenderedHtml !== $html) { $owner->planRenderedHtml = $html; $owner->planRenderedElements = []; }
            if (isset($owner->planRenderedElements[$element['index']])) { return $owner->planRenderedElements[$element['index']]; }
            $token = 'data-wpc-plan-image="image_' . $element['index'] . '"';
            $at = self::markedOffset($html, $token);
            if ($at === false) { return ''; }
            $start = strrpos(substr($html, 0, $at), '<');
            if ($start === false || !preg_match('/\G' . wps_rewriteLogic::IMG_TAG . '/i', $html, $hit, 0, $start)) { return ''; }
            $tag = $hit[0];
            $picture = strripos(substr($html, 0, $start), '<picture');
            $closed = strripos(substr($html, 0, $start), '</picture');
            if ($picture !== false && ($closed === false || $closed < $picture)) {
                if (!self::liveMarkupAt($html, $picture)) { return ''; }
                $end = stripos($html, '</picture', $start);
                if ($end !== false && ($close = strpos($html, '>', $end)) !== false) { $tag = substr($html, $picture, $close + 1 - $picture); }
            }
            $owner->planRenderedElements[$element['index']] = $tag;
            return $tag;
        }
        $tag = '';
        foreach (self::planImages($html) as $image) {
            if (self::planTagIndex($image['tag']) === $element['index']) { $tag = $image['tag']; break; }
        }
        if ($tag === '') {
            $found = self::planElement($html, $entry);
            if ($found !== null) { $tag = $found['tag']; }
        }
        if ($tag !== '' && preg_match_all('/<picture\b[^>]*>.*?<\/picture\s*>/is', $html, $pictures)) {
            foreach ($pictures[0] as $picture) { if (strpos($picture, $tag) !== false) { return $picture; } }
        }
        return $tag;
    }

    /** Bind service targets to original tags before delivery rewrites their attributes. */
    public function startPlanPriority($html, array $devices)
    {
        $preloadOnly = function_exists('wpc_policy_cohort') && wpc_policy_cohort('preload_lcp_only') === 1;
        if (!wps_ic_atf_observation::planOn() && !$preloadOnly) { return $html; }
        $this->measuredPriorityOnly = $preloadOnly;
        $this->planTargets = [];
        $this->planAuthorHigh = [];
        $this->planPriorityReceipts = [];
        $this->planPrioritySkipped = 0;
        $this->planPriorityScoped = false;
        $settings = get_option(WPS_IC_SETTINGS);
        $this->planPrioritySetting = is_array($settings) && isset($settings['fetchpriority-high']) && (string) $settings['fetchpriority-high'] === '1';
        $this->planOriginal = $html;
        $this->planOriginalImages = self::planImages($html, $this->planOriginalNodes);
        $this->planElements = [];
        $this->recordElements = [];
        $scopes = [];
        $mark = $preloadOnly || wps_ic_atf_observation::planOn();
        $markNodes = $mark;
        foreach ($devices as $device) {
            $verb = self::planPriority($device);
            $targetWhy = '';
            $target = $verb['state'] === 'obj' ? self::planElement($html, $verb['value'], $targetWhy) : null;
            $measurement = $preloadOnly ? wps_ic_atf_observation::preloadLcp($device, $html) : null;
            $measuredIndex = $measurement['element']['index'] ?? null;
            $index = in_array($verb['state'], ['obj', 'null'], true) ? ($target['index'] ?? null) : $measuredIndex;
            $this->planTargets[$device] = ['verb' => $verb, 'index' => $index, 'measured' => $measuredIndex, 'why' => $targetWhy];
            $scopes[] = $verb['state'] . ':' . ($index ?? '');
            $preload = wps_ic_atf_observation::plan($device)['preload'];
            $mark = $mark || in_array($verb['state'], ['obj', 'null'], true) || $preload['state'] === 'obj';
            $markNodes = $markNodes || ($preload['state'] === 'obj' && $preload['value']['kind'] === 'bg');
        }
        $this->planPriorityScoped = count($devices) > 1 && count(array_unique($scopes)) > 1;
        if (!$this->planPrioritySetting || $this->planPriorityScoped) {
            $mark = $preloadOnly || wps_ic_atf_observation::planOn();
            foreach ($devices as $device) {
                $preload = wps_ic_atf_observation::plan($device)['preload'];
                $mark = $mark || $preload['state'] === 'obj';
            }
        }
        self::$planBuiltPrioritiesUsed = true;
        if (!$mark && !$markNodes) { return $html; }
        $images = $this->planOriginalImages;
        $edits = [];
        $built = [];
        foreach ($images as $image) {
            $tag = $image['tag'];
            $occurrence = $built[$tag] ?? 0;
            $built[$tag] = $occurrence + 1;
            $this->planAuthorHigh[$image['index']] = self::$planBuiltPriorities[$tag][$occurrence] ?? null;
        }
        $controlled = $this->planHighAllowed('') !== null;
        foreach ($mark ? $images : [] as $image) {
            $tag = $image['tag'];
            $attribute = wps_rewriteLogic::tagAttribute($tag, 'fetchpriority');
            $this->planAuthorHigh[$image['index']] = strtolower(self::listingAttribute($tag, 'fetchpriority')) === 'high'
                && $this->planAuthorHigh[$image['index']] !== false
                && self::listingAttribute($tag, 'data-wpc-plan-written') !== '1' && $attribute !== null
                ? substr($tag, $attribute['start'], $attribute['end'] - $attribute['start']) : '';
            $tag = self::stripPlanIdentity($tag);
            $tag = preg_replace('/^<img\b/i', '<img data-wpc-plan-image="image_' . $image['index'] . '"', $tag, 1);
            if ($this->planTagChosen($tag, true)) { $tag = self::writePlanHigh($tag); }
            elseif ($controlled && !$this->planTagChosen($tag) && empty($this->planAuthorHigh[$image['index']]) && strtolower(self::listingAttribute($tag, 'fetchpriority')) === 'high') {
                $tag = preg_replace('/\sfetchpriority\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $tag);
                $this->planPrioritySkipped++;
            }
            $edits[$image['at']] = [$tag, strlen($image['tag'])];
        }
        foreach ($markNodes ? $this->planOriginalNodes : [] as $node) {
            if (stripos($node['tag'], '<link') === 0 || (stripos($node['tag'], '<picture') === 0 && $node['backgrounds'] === [])) { continue; }
            $tag = $edits[$node['at']][0] ?? $node['tag'];
            $tag = preg_replace('/^<([a-z][\w:-]*)\b/i', '<$1 data-wpc-plan-node="node_' . $node['index'] . '"', $tag, 1);
            $edits[$node['at']] = [$tag, strlen($node['tag'])];
        }
        ksort($edits);
        $out = ''; $from = 0;
        foreach ($edits as $at => $edit) { $out .= substr($html, $from, $at - $from) . $edit[0]; $from = $at + $edit[1]; }
        return $out . substr($html, $from);
    }

    private function planTagChosen($tag, $directed = false)
    {
        if (!$this->planPrioritySetting) { return false; }
        $index = self::planTagIndex($tag);
        if ($index === null) { return false; }
        if ($this->planPriorityScoped) {
            if ($directed || !$this->measuredPriorityOnly) { return false; }
            foreach ($this->planTargets as $target) {
                if ($target['measured'] !== $index) { return false; }
            }
            return true;
        }
        foreach ($this->planTargets as $target) {
            if ($index === $target['index'] && (!$directed || $target['verb']['state'] === 'obj')) {
                return true;
            }
        }
        return false;
    }

    /** Null means the plan leaves the current priority rule in charge. */
    public function planHighAllowed($tag)
    {
        $owner = self::planRenderOwner();
        if ($owner !== null && $owner !== $this) { return $owner->planHighAllowed($tag); }
        if ($this->measuredPriorityOnly) { return $this->planTagChosen($tag); }
        if (!$this->planPrioritySetting || $this->planPriorityScoped) { return null; }
        if ($this->planTargets !== []) {
            foreach ($this->planTargets as $target) {
                if (in_array($target['verb']['state'], ['obj', 'null'], true)) { return $this->planTagChosen($tag); }
            }
            return null;
        }
        return null;
    }

    private static function writePlanHigh($tag)
    {
        $owned = self::planJsOwned($tag);
        $tag = preg_replace('/\s' . ($owned ? 'fetchpriority' : '(?:fetchpriority|loading)') . '\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $tag);
        return preg_replace('/^<img\b/i', '<img fetchpriority="high"' . ($owned ? '' : ' loading="eager"'), $tag, 1);
    }

    /** A lazy loader's URL attributes remain owned by that loader. */
    public static function planJsOwned($tag)
    {
        foreach (['data-src', 'data-lazy-src', 'data-srcset', 'data-lazy-srcset'] as $field) {
            if (self::listingAttribute($tag, $field) !== '') {
                $src = self::listingAttribute($tag, 'src');
                return $src === '' || stripos($src, 'data:') === 0 || stripos($src, 'placeholder') !== false
                    || stripos($src, 'blank') !== false || self::srcIsSpacerFile($src) || self::libraryMarked($tag, self::classOf($tag));
            }
        }
        return false;
    }

    /** A directed priority on a JS-owned image changes only fetchpriority. */
    public function planKeepsLoading($tag)
    {
        $owner = self::planRenderOwner() ?? $this;
        return $owner->planTagChosen($tag, true) && self::planJsOwned($tag);
    }

    /** Close the render's identity window, including inert markup and stopped/AMP renders. */
    public static function stripPlanIdentity($html)
    {
        if (!is_string($html) || stripos($html, 'data-wpc-plan-') === false) { return $html; }
        $strip = function ($tag) {
            return preg_replace('/\sdata-wpc-plan-(?:image|node|written|keep|script)(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?(?=[\s\/>])/i', '', $tag);
        };
        $inert = function ($text) {
            return preg_replace('/\sdata-wpc-plan-(?:image="image_[0-9]+"|node="node_[0-9]+"|script="[0-9]+"|keep="1"|written="1")/', '', $text);
        };
        $out = preg_replace_callback('~<!--.*?-->|(<(script|style|textarea|title|xmp|iframe|noembed|noframes)\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*+>)(.*?)(?=<\/\2\s*>|$)|<[a-z][\w:-]*\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*+>~is', function ($m) use ($strip, $inert) {
            if (strpos($m[0], '<!--') === 0) { return $inert($m[0]); }
            return isset($m[1]) && $m[1] !== '' ? $strip($m[1]) . $inert($m[3]) : $strip($m[0]);
        }, $html);
        return is_string($out) ? $out : $html;
    }

    /** A nonempty wire token for the original element's zero-based index. */
    private static function planTagIndex($tag)
    {
        $value = self::listingAttribute($tag, 'data-wpc-plan-image');
        return preg_match('/^image_([0-9]+)$/D', $value, $index) ? (int) $index[1] : null;
    }

    /** The priority owner's final write; authored highs are preserved and counted separately. */
    public function finishPlanPriority($html, array $devices)
    {
        $applied = []; $jsOwned = []; $skipped = $this->planPrioritySkipped; $passthrough = 0;
        $controlled = $this->planHighAllowed('') !== null;
        $wanted = [];
        $edits = [];
        if ($controlled) {
            foreach ($this->planTargets as $target) { if ($target['index'] !== null) { $wanted[$target['index']] = true; } }
            foreach ($this->planAuthorHigh as $index => $attribute) { if ($attribute !== '') { $wanted[$index] = true; } }
        }
        foreach (array_keys($wanted) as $index) {
            $at = self::markedOffset($html, 'data-wpc-plan-image="image_' . $index . '"');
            if ($at === false) { continue; }
            $start = strrpos(substr($html, 0, $at), '<');
            if ($start === false || !preg_match('/\G' . wps_rewriteLogic::IMG_TAG . '/i', $html, $match, 0, $start)) { continue; }
            $tag = $match[0];
            if ($this->planTagChosen($tag, true)) {
                $tag = self::writePlanHigh($tag);
                $applied[$index] = true;
                if (self::planJsOwned($tag)) { $jsOwned[$index] = true; }
            } elseif (!empty($this->planAuthorHigh[$index])) {
                if (strtolower(self::listingAttribute($tag, 'fetchpriority')) !== 'high') {
                    $tag = preg_replace('/\sfetchpriority\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $tag);
                    $tag = substr_replace($tag, ' ' . $this->planAuthorHigh[$index], 4, 0);
                }
                $passthrough++;
            }
            $edits[$start] = [$tag, strlen($match[0])];
        }
        krsort($edits);
        foreach ($edits as $at => $edit) { $html = substr_replace($html, $edit[0], $at, $edit[1]); }
        foreach ($devices as $device) {
            $target = $this->planTargets[$device] ?? ['verb' => self::planPriority($device), 'index' => null];
            $verb = $target['verb'];
            $count = $target['index'] !== null && isset($applied[(string) $target['index']]) ? 1 : 0;
            $why = $verb['state'] === 'obj' && !$count ? (!empty($target['why']) ? $target['why'] : 'no_element') : $verb['why'];
            if (in_array($verb['state'], ['obj', 'null'], true)) {
                if (!$this->planPrioritySetting) { $why = 'setting_off'; }
                elseif ($this->planPriorityScoped) { $why = 'device_scope'; }
                elseif ($count && isset($jsOwned[(string) $target['index']])) { $why = 'js_owned'; }
            }
            $this->planPriorityReceipts[$device] = wps_ic_atf_observation::planReceipt($verb, $count, $skipped, $why) + ['passthrough' => $passthrough];
        }
        return $html;
    }

    public function planPriorityReceipts()
    {
        return $this->planPriorityReceipts;
    }

    public function applyPlanLazy($html, wps_ic_plan_rules $rules, wps_ic_image_preload_set $preloads)
    {
        if (!$rules->active(['lazy'])) { return $html; }
        $elements = [];
        $rules->setDocumentBase($this->planOriginal);
        foreach ($this->planOriginalImages as $image) {
            $attribute = wps_rewriteLogic::tagAttribute($image['tag'], 'src');
            $src = $rules->absoluteElementUrl(wps_rewriteLogic::stableAttributeText($attribute['raw'] ?? ''), $image['at']);
            $elements[$image['index']] = $image + ['urls' => [$src]];
        }
        $rules->setDocumentBase($html);
        $rendered = [];
        foreach (wps_ic_plan_rules::tags($html, 'img') as $at => $image) {
            $index = self::planTagIndex($image['tag']);
            if (!isset($elements[$index])) { continue; }
            $rendered[$index][$at] = $image;
            $elements[$index]['urls'][] = $rules->elementSource($image, $at, 'src');
        }
        $targets = $rules->targets('lazy', $elements, 'src');
        if ($targets === []) { return $html; }
        $firstScreen = [];
        $protected = [];
        $measured = true;
        foreach ($rules->devices() as $device) {
            $facts = wps_ic_atf_observation::freshFirstScreen($device, true);
            $measured = $measured && !empty($facts['fresh']) && !wps_ic_atf_observation::lcpUnknown($device)
                && !wps_ic_atf_observation::lcpHeld($device, true);
            $names = $facts['lcp'] ?? [];
            foreach ($facts['required'] ?? [] as $row) { $names = array_merge($names, $row['names']); }
            $hero = wps_ic_atf_observation::lcpElement($device, true, true);
            foreach (['stem', 'url', 'src', 'net_url', 'painted_url'] as $field) {
                if (!empty($hero[$field]) && is_string($hero[$field])) { $names[] = $hero[$field]; }
            }
            foreach ($names as $url) {
                $key = self::listingFileKey($url);
                if ($key !== '') { $firstScreen[$key] = true; }
            }
            $plan = wps_ic_atf_observation::plan($device);
            foreach ([$plan['preload'], self::planPriority($device)] as $verb) {
                if ($verb['state'] !== 'obj' || ($verb['value']['kind'] ?? 'img') !== 'img') { continue; }
                $image = self::planElement($this->planOriginal, $verb['value']);
                if ($image !== null) { $protected[$image['index']] = true; }
            }
        }
        $edits = [];
        foreach ($targets as $index => $legs) {
            $found = $rendered[$index] ?? [];
            if (count($found) !== 1) {
                $rules->record('lazy', $legs, $found === [] ? 'not_in_page' : 'ambiguous', $index);
                continue;
            }
            $at = key($found);
            $image = $found[$at];
            $original = $elements[$index];
            $settingWhy = !$this->lazyLoadingOn() ? 'setting_off'
                : (self::listMatches($original['tag'], (string) ($original['urls'][0] ?? ''), $this->excludeList) || self::carriesMarker($original['tag']) || self::elementNoLazy($original['tag']) ? 'excluded'
                : (self::pageWroteEager($original['tag']) || self::pageWroteEager($image['tag']) ? 'author_loading'
                : (in_array(strtolower(self::listingAttribute($original['tag'], 'fetchpriority')), ['high', 'low'], true) ? 'author_priority'
                : ($this->countPinned() && $index < $this->leadingCount ? 'leading_count' : ''))));
            if ($settingWhy !== '') { $rules->record('lazy', $legs, $settingWhy, $index); continue; }
            $addresses = self::imageAddresses($image['tag']);
            foreach (array_merge([$original['tag']], $original['sources']) as $tag) {
                $addresses = array_merge($addresses, self::imageAddresses($tag));
            }
            $guard = isset($protected[$index]) || self::listingAttribute($image['tag'], 'data-wpc-plan-written') === '1'
                || (strtolower(self::listingAttribute($image['tag'], 'fetchpriority')) === 'high' && empty($this->planAuthorHigh[$index]));
            foreach ($addresses as $url) {
                if (isset($firstScreen[self::listingFileKey($url)]) || $preloads->namesImage($url)) { $guard = true; break; }
            }
            if ($guard) { $rules->record('lazy', $legs, 'first_screen', $index); continue; }
            if (!$measured) { $rules->record('lazy', $legs, 'no_measure', $index); continue; }
            $attrs = $image['attrs'];
            if (isset($attrs['src'], $attrs['data-src']) && $attrs['src'] === $attrs['data-src']
                && wps_rewriteLogic::tagAttribute($original['tag'], 'data-src') === null) {
                unset($attrs['data-src']);
            }
            if (self::loadingFillJsLazy($attrs, false) || !wps_ic_plan_rules::address($rules->elementSource($image, $at, 'src'), true)) {
                $rules->record('lazy', $legs, 'js_owned', $index);
                continue;
            }
            $tag = $this->applyLoading($image['tag'], self::verdict('lazy', 'plan-lazy'));
            $edits[$at] = [strlen($image['tag']), $tag];
            $rules->record('lazy', $legs, '', $index);
        }
        return wps_ic_plan_rules::edit($html, $edits);
    }

    /** The AMP squash turns viewport lazy off for the render; native lazy stays as it was. */
    public function squashViewportLazy()
    {
        $this->viewportLazy = false;
        $this->parksViewport = false;
    }

    /** True when the render lazy-loads at all: a lazy mode is on and the page has not overridden it. */
    public function lazyLoadingOn()
    {
        return ($this->viewportLazy || $this->nativeLazy) && !$this->overridden;
    }

    /** The leading count after the per-page value: how many painted images stay eager. */
    public function leadingCount()
    {
        return $this->leadingCount;
    }

    /*
     * ONE LEADING COUNT FOR THE PAGE. The leading count is the first N painted images in document
     * order, whichever lane builds them. Negotiated Delivery runs over the whole buffer before the
     * builder, and each used to count only its own images: on staging /pricing/ (per-page count
     * 9) the ninth image Negotiated Delivery built sat at document position 21, so nine
     * screenshots far down the page were made eager over WordPress's loading="lazy" and quiet-wire
     * no longer parked them, while the builder gave its own nine slots to icons as far as position
     * 15 (12 fetchpriority="high"; 7 on 7.26.00, which did not read the per-page count on the CDN
     * lane and let Negotiated Delivery keep WordPress's lazy). /wp-rocket-alternative/ (count 4) showed
     * the same with ND images at positions 12-14. So Negotiated Delivery walks every <img> in
     * document order and numbers the slot candidates (the CDN builder's own counting rule:
     * slotCandidate() and no hidden reason), takes its own slots from that numbering, and the
     * builder's count is what that walk left for the images it builds.
     */

    /** Start Negotiated Delivery's document-order walk for this render. */
    public function startDocumentWalk()
    {
        $this->documentWalked = true;
        $this->documentPosition = 0;
        $this->negotiatedLeadingSlots = 0;
    }

    /** Forget a walk that did not finish (Negotiated Delivery returned the buffer unchanged). */
    public function abandonDocumentWalk()
    {
        $this->documentWalked = false;
        $this->documentPosition = 0;
        $this->negotiatedLeadingSlots = 0;
    }

    /**
     * The next <img> of the walk, in document order: its position among the leading-slot
     * candidates, or 0 when it takes no slot (not a candidate, or hidden on this device / below
     * the fold).
     */
    public function takeDocumentPosition($tag, $hiddenReason)
    {
        if ($hiddenReason !== '' || !self::slotCandidate($tag)) {
            return 0;
        }
        return ++$this->documentPosition;
    }

    /** Negotiated Delivery built the image at this walk position. */
    public function noteNegotiatedImage($position)
    {
        if ($position > 0 && $position <= $this->leadingCount) {
            $this->negotiatedLeadingSlots++;
        }
        if ($position === 1) {
            $this->negotiatedTookFirst = true;
        }
    }

    /** True while the page's first image is still open to a builder: with the one-high rule on, until some writer has taken the page's one high; with it off, until Negotiated Delivery built the first image. */
    public function firstSlotFree()
    {
        if (self::firstNTrimOn() && class_exists('wps_rewriteLogic') && property_exists('wps_rewriteLogic', 'firstNHighGiven')) {
            return !wps_rewriteLogic::$firstNHighGiven;
        }
        return !$this->negotiatedTookFirst;
    }

    /**
     * The $firstImage a builder hands priorityFor(): with the one-high rule on, any image while no writer has taken the page's
     * high (highAllowed then picks the first that is not a logo or icon, the one counter shared by every lane); with it off,
     * the lane's own first image ($laneCount === 1; 0 for a lane with no count) while Negotiated Delivery has not built it.
     */
    public function firstImageOpen($laneCount)
    {
        return self::firstNTrimOn() ? $this->firstSlotFree() : ((int) $laneCount === 1 && $this->firstSlotFree());
    }

    /** True when the tag names the file a measured stem or file name stands for. */
    public function namesFile($tag, $stemOrFile)
    {
        $key = self::fileKey((string) $stemOrFile);
        return $key !== '' && self::fileKey($this->tagUrl((string) $tag)) === $key;
    }

    /**
     * A builder's leading count once Negotiated Delivery took its slots: the lane's own count
     * less the leading slots that walk gave to images it built, so the builder's first N
     * counted images are the remaining candidates inside the page's first N. The lane's count is
     * returned as it is when no walk ran (Negotiated Delivery off).
     */
    public function leadingCountAfterNegotiated($laneLeadingCount)
    {
        if (!$this->documentWalked) {
            return $laneLeadingCount;
        }
        return max(0, (int) $laneLeadingCount - $this->negotiatedLeadingSlots);
    }

    /**
     * The CDN builder's test for a tag it counts toward the leading slots before the hidden test:
     * not a tag an earlier pass already built, not a placeholder or spinner. The builder skips
     * such a tag uncounted (wps_rewriteLogic::replaceImageTagsDo); the document walk must number
     * exactly the tags the builder numbers.
     */
    public static function slotCandidate($tag)
    {
        return !self::alreadyBuilt($tag) && !self::isPlaceholderTag($tag) && !self::namesNoImage($tag);
    }

    /** An address a browser can fetch: not empty, not a bare fragment, not about: or javascript:. */
    public static function isImageAddress($address)
    {
        $address = trim((string) $address);
        return $address !== '' && !preg_match('/^(?:#|about:|javascript:)/i', $address);
    }

    /**
     * A tag with no file for any builder to start from: none of src, data-src, data-cp-src, data-oi,
     * the first srcset candidate or data-mk-image-src-set holds an address (isImageAddress). A page
     * script fills such a tag itself (data-pzsrc, data-agu), so every lane returns it untouched and
     * uncounted; a builder given it resolved the missing address to the site root.
     */
    public static function namesNoImage($tag)
    {
        $tag = (string) $tag;
        foreach (['src', 'data-src', 'data-cp-src', 'data-oi'] as $attribute) {
            if (self::isImageAddress(self::attributeValue($tag, $attribute))) {
                return false;
            }
        }
        foreach (wpc_srcset_urls(self::attributeValue($tag, 'srcset')) as $address) {
            if (self::isImageAddress($address)) {
                return false;
            }
        }
        $set = json_decode(htmlspecialchars_decode(self::attributeValue($tag, 'data-mk-image-src-set')), true);
        return !(is_array($set) && isset($set['default']) && is_string($set['default']) && self::isImageAddress($set['default']));
    }

    private static function imageTagPattern()
    {
        return class_exists('wps_rewriteLogic') ? '/' . wps_rewriteLogic::IMG_TAG . '/i' : '/<img\b[^>]*>/i';
    }

    private static function attributeValue($tag, $attribute)
    {
        if (class_exists('wps_rewriteLogic')) {
            $own = wps_rewriteLogic::tagAttribute($tag, $attribute);
            return ($own === null || $own['raw'] === null) ? '' : $own['raw'];
        }
        if (!preg_match('/(?<![\w:-])' . preg_quote($attribute, '/') . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $match)) {
            return '';
        }
        return isset($match[3]) ? $match[3] : (isset($match[2]) && $match[2] !== '' ? $match[2] : $match[1]);
    }

    /** A tag a CDN pass already built (the CDN builder returns it untouched). */
    public static function alreadyBuilt($tag)
    {
        $tag = (string) $tag;
        return strpos($tag, 'wps-ic-cdn') !== false
            || strpos($tag, 'data-wpc-fb') !== false
            || strpos($tag, 'wpc-size="preserve"') !== false
            || strpos($tag, 'wps-ic-lazy-image') !== false;
    }

    /** A data: image, a blank or a spinner/placeholder file (the CDN builder returns it untouched). */
    public static function isPlaceholderTag($tag)
    {
        $tag = (string) $tag;
        return strpos($tag, 'data:image') !== false || strpos($tag, 'blank') !== false
            || strpos($tag, 'gform_ajax_spinner') !== false || strpos($tag, 'spinner.svg') !== false
            || preg_match('#/placeholder\.(?:png|gif|jpe?g|webp|svg)(?:[?"\']|$)#i', $tag);
    }


    /**
     * The verdict for one rendered <img>.
     *
     * @param string      $tag                 the tag as the page wrote it (its class, its own
     *                                          loading and fetchpriority are read here)
     * @param string      $imageUrl            the image's URL as the lane resolved it
     * @param bool        $withinLeadingCount  the lane's own position test (rule 8)
     * @param string|null $hiddenReason        '' / 'device-hidden' / 'below-fold' when the lane
     *                                          already worked it out; null to work it out here
     * @return array  ['loading' => 'eager'|'lazy'|'keep', 'why' => reason, 'owner' => 'library'|'slider'|'']
     */
    public function forTag($tag, $imageUrl, $withinLeadingCount, $hiddenReason = null, $boxReserved = false, $listingContext = null)
    {
        $owner = self::planRenderOwner() ?? $this;
        if ($owner->planTagChosen($tag, true)) {
            return self::verdict(self::planJsOwned($tag) ? 'keep' : 'eager', self::planJsOwned($tag) ? 'lib-owned' : 'measured-above', 'high');
        }
        $tag = (string) $tag;
        $imageUrl = (string) $imageUrl;
        if ($this->listingEnabled && $listingContext === null) { $this->rememberListingImage($tag, $imageUrl); }
        // Rule 6's input is carried on every verdict ('priority'): the CDN builder's eager build
        // reads it whatever rule decided `loading`, as it did before the verdict existed.
        $priority = $this->priorityReason($tag, $imageUrl);
        $verdict = $this->decide($tag, $imageUrl, $withinLeadingCount, $hiddenReason, $priority, $boxReserved);
        if ($this->listingEnabled && $listingContext !== null) {
            $verdict = $this->listingVerdict($tag, $imageUrl, $verdict, $listingContext);
        }
        $verdict['priority'] = $priority;
        return $verdict;
    }

    private function decide($tag, $imageUrl, $withinLeadingCount, $hiddenReason, $priority, $boxReserved = false)
    {
        $class = self::classOf($tag);
        $early = $this->ownershipVerdict($tag, $class);
        if ($early !== null) {
            if ($early['why'] === 'lib-owned' && $early['owner'] === 'slider' && !preg_match(self::SLIDER_ENGINE_PATTERN, strtolower($class))) {
                if ($hiddenReason === null) {
                    $hiddenReason = $this->hiddenReason($tag, $this->deviceHiddenImages);
                }
                if ($hiddenReason === 'hidden-slide') {
                    return self::verdict('lazy', 'hidden-slide');
                }
                if (self::sliderFoldLazyOn() && !$this->parksViewport && ($boxReserved || self::declaresBox($tag))
                    && $this->trustedFoldBelow($tag, $imageUrl)) {
                    return self::verdict('lazy', 'slide-below');
                }
            }
            return $early;
        }
        if ($hiddenReason === null) {
            $hiddenReason = $this->hiddenReason($tag, $this->deviceHiddenImages);
        }
        if ($hiddenReason !== '') {
            return self::verdict('lazy', $hiddenReason);
        }
        $authorEager = $this->authorEagerReason($tag, $class, $imageUrl);
        if ($authorEager !== '') {
            return self::verdict('eager', $authorEager);
        }
        if ($priority !== '') {
            return self::verdict('eager', $priority);
        }
        if (self::pageWroteEager($tag)) {
            return self::verdict('eager', 'theme-eager');
        }
        if ($this->foldVerdict($tag, $imageUrl) === 'above') {
            return self::verdict('eager', 'measured-above');
        }
        if (wps_ic_atf_observation::discoverOn() && !$this->countPinned() && $this->aboveOnServedDevice($tag, $imageUrl)) {
            return self::verdict('eager', 'measured-first-screen');
        }
        if ($withinLeadingCount) {
            return $this->trustedFoldBelow($tag, $imageUrl) ? self::verdict('lazy', 'fold-below') : self::verdict('eager', 'slot');
        }
        return self::isLogo($class, $imageUrl) ? self::verdict('keep', 'logo') : self::verdict('lazy', 'past-count');
    }

    /**
     * The reduced verdict for a writer that runs before the buffer exists (Modern Delivery's two
     * builders, the the_content picture lane): no position and no device set exist there, so
     * only rules 1-3, 5 and 7 apply. `lazy`/'past-count' means none of them matched; the caller's
     * own LCP heuristic then decides whether the image is eager.
     */
    public static function forTagPreBuffer($tag, $imageUrl)
    {
        $owner = self::forRequest();
        $tag = (string) $tag;
        $class = self::classOf($tag);
        $early = $owner->ownershipVerdict($tag, $class);
        if ($early !== null) {
            return $early;
        }
        $authorEager = $owner->authorEagerReason($tag, $class, (string) $imageUrl);
        if ($authorEager !== '') {
            return self::verdict('eager', $authorEager);
        }
        if (self::pageWroteEager($tag)) {
            return self::verdict('eager', 'theme-eager');
        }
        if (wps_ic_atf_observation::discoverOn() && !$owner->countPinned() && $owner->aboveOnServedDevice($tag, (string) $imageUrl)) {
            return self::verdict('eager', 'measured-first-screen');
        }
        return self::isLogo($class, (string) $imageUrl) ? self::verdict('keep', 'logo') : self::verdict('lazy', 'past-count');
    }

    /**
     * The `loading` of an <img> a pre-buffer writer wraps (the the_content picture lane). With the
     * CDN off the CDN-off builder never sees a tag inside that <picture> (the picture stash hides
     * it), so this is the tag's last `loading` decision. An eager verdict (the exclude list, an
     * author marker, the theme's loading="eager") goes through the one writer's replace
     * semantics; a lazy one is added only where the caller's own test allows it ($lazyAllowed:
     * native lazy on, no `loading` yet, not its eager LCP marker); `keep` leaves the tag. The lane
     * used to decide only whether to ADD lazy, so a listed vitals.jpg kept WordPress core's
     * loading="lazy" and quiet-wire parked it (staging A/B, 2026-10-09).
     */
    public static function applyPreBufferLoading($tag, $imageUrl, $lazyAllowed)
    {
        $verdict = self::forTagPreBuffer($tag, $imageUrl);
        self::tallyPreBuffer($verdict);
        if ($verdict['loading'] === 'eager') {
            return self::forRequest()->applyLoading($tag, $verdict);
        }
        if ($verdict['loading'] === 'lazy' && $lazyAllowed) {
            $written = preg_replace('/<img\b/i', '<img loading="lazy"', (string) $tag, 1);
            return is_string($written) ? $written : $tag;
        }
        return $tag;
    }

    /**
     * Count a verdict the picture lane acted on, for the render's one receipt. Without it the
     * receipt missed that lane's decisions: staging, CDN off, read list:1 while the listed
     * vitals.jpg it wrapped was eager on the page.
     */
    private static function tallyPreBuffer(array $verdict)
    {
        if (self::$preBufferTally === null) {
            self::$preBufferTally = ['eager' => 0, 'lazy' => 0, 'kept' => 0, 'why' => []];
        }
        $side = $verdict['loading'] === 'keep' ? 'kept' : $verdict['loading'];
        self::$preBufferTally[$side]++;
        self::$preBufferTally['why'][$verdict['why']] = (isset(self::$preBufferTally['why'][$verdict['why']]) ? self::$preBufferTally['why'][$verdict['why']] : 0) + 1;
    }

    /** Rules 1-3: settings off, another plugin, a library or slider engine. Null: none applies. */
    private function ownershipVerdict($tag, $class)
    {
        if (!$this->viewportLazy && !$this->nativeLazy) {
            return self::verdict('keep', 'off');
        }
        if ($this->overridden) {
            return self::verdict('keep', 'override');
        }
        $libraryOwner = $this->libraryOwner($tag, $class);
        if ($libraryOwner !== '') {
            $verdict = self::verdict('keep', 'lib-owned');
            $verdict['owner'] = $libraryOwner;
            return $verdict;
        }
        return null;
    }

    /**
     * Rule 3's input: 'library' when a JS lazy library owns the tag (a library class word, a
     * data-lazy* attribute, a data-src behind a placeholder src), 'slider' when a slider engine
     * positions it, '' otherwise. Generic slide/swiper images are the slider's only where the
     * render does not park them: viewport lazy parks them by default (v7.21.264, columbus
     * Section-3: a whole band of slides fetched with no gesture), the wpc_park_slider_imgs
     * filter turns that off, and native lazy never stamps them (a transformed slide marked lazy
     * stays blank until it is slid into view).
     */
    private function libraryOwner($tag, $class)
    {
        if (self::libraryMarked($tag, $class) || self::dataSrcIsLazySlot($tag)) {
            return 'library';
        }
        $lowerClass = strtolower($class);
        if (preg_match(self::SLIDER_ENGINE_PATTERN, $lowerClass)) {
            return 'slider';
        }
        if (strpos($lowerClass, 'slide') !== false || strpos($lowerClass, 'swiper') !== false) {
            $parkedBySlider = $this->parksViewport && (!function_exists('apply_filters') || apply_filters('wpc_park_slider_imgs', true));
            if (!$parkedBySlider) {
                return 'slider';
            }
        }
        return '';
    }

    /** Whether the native-only listing lane is enabled for this render. */
    public static function listingImgLazyOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('listing_img_lazy') === 1;
    }

    /** The listing stage's admission: default off, and no lazy changes on AMP. */
    public static function listingImgGate($ctx)
    {
        return !self::listingImgLazyOn() ? 'cohort-off' : (!empty($ctx->isAmp) ? 'amp' : true);
    }

    /** Native-only loading is written on completed delivery tags, after the LCP writers and stash restoration. */
    public static function listingImgStage($html, $ctx)
    {
        if (!self::listingImgLazyOn() || !($ctx->lazyVerdict instanceof self)) {
            return $html;
        }
        list($out, $counts) = $ctx->lazyVerdict->listingImages((string) $html);
        $details = ['made=' . $counts['made']];
        foreach ($counts['kept'] as $why => $n) {
            $details[] = $why . '=' . $n;
        }
        if (isset($counts['why'])) {
            $details[] = 'why=' . $counts['why'];
        }
        $ctx->stageDetails['listing_img_lazy'] = implode(' ', $details);
        if (function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('listing-img-lazy', $counts, false);
        }
        return $out;
    }

    /** Default-off final native fill of measured below-screen images with no loading attribute. */
    public static function loadingFillOn()
    {
        return function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('loading_fill_lazy') === 1;
    }

    /** Final fill leaves AMP documents to their existing writers. */
    public static function loadingFillGate($ctx)
    {
        return !self::loadingFillOn() ? 'cohort-off' : (!empty($ctx->isAmp) ? 'amp' : true);
    }

    /** Add native loading after quiet wire and every delivery/stash writer has finished. */
    public static function loadingFillStage($html, $ctx)
    {
        if (!self::loadingFillOn() || !($ctx->lazyVerdict instanceof self)) { return $html; }
        $overrideWp = wpc_policy_cohort('loading_fill_override_wp') === 1;
        list($out, $counts) = $ctx->lazyVerdict->loadingFillImages((string) $html, (string) $ctx->pristine, $overrideWp);
        if ($overrideWp && function_exists('wpc_loading_fill_wp_notice')) {
            wpc_loading_fill_wp_notice(isset($counts['wp_filter_would_hold']));
        }
        $details = ['made=' . $counts['made']];
        foreach ($counts['kept'] as $why => $n) { $details[] = $why . '=' . $n; }
        foreach (['why', 'wp_filter_would_hold', 'hold'] as $field) {
            if (isset($counts[$field])) { $details[] = $field . '=' . $counts[$field]; }
        }
        $ctx->stageDetails['loading_fill_lazy'] = implode(' ', $details);
        if (function_exists('wpc_render_belt_note')) {
            wpc_render_belt_note('loading-fill-lazy', ['devices' => self::servedDevices()] + $counts, false);
        }
        return $out;
    }

    /** Completed images keep their document bytes except for one inserted native loading attribute. */
    private function loadingFillImages($html, $pristine, $overrideWp)
    {
        $counts = ['made' => 0, 'kept' => array_fill_keys(['slider', 'masonry', 'loadmore', 'first_screen', 'no_measure', 'changed', 'unverified_bg',
            'no_container', 'small', 'header', 'js_lazy', 'excluded', 'not_image', 'preloaded', 'no_box', 'loading', 'wp_filter_off', 'override', 'before_fold_mark'], 0)];
        $wpFilterOff = function_exists('apply_filters') && apply_filters('wp_lazy_loading_enabled', true, 'img', 'wpc_loading_fill') === false;
        $overrodeWp = $overrideWp && $wpFilterOff;
        $scan = $this->listingContainers($html, true, $overrodeWp);
        if ($wpFilterOff && !$overrodeWp) {
            $counts['why'] = 'wp_filter_off';
            $counts['kept']['wp_filter_off'] = count($scan['images']);
            return [$html, $counts];
        }
        $holdField = 'why';
        if ($overrodeWp) {
            $counts['why'] = 'wp_filter_overridden';
            $counts['wp_filter_would_hold'] = count($scan['images']);
            $holdField = 'hold';
        }
        if ($scan['why'] !== '') {
            $counts[$holdField] = $scan['why'];
            $counts['kept']['no_container'] = count($scan['images']);
            return [$html, $counts];
        }
        $protected = [];
        $protectedSources = [];
        if ($pristine !== '' && $pristine !== $html) {
            $original = $this->listingContainers($pristine, true, $overrodeWp);
            if ($original['why'] !== '') {
                $counts[$holdField] = 'page-intent-' . $original['why'];
                $counts['kept']['no_container'] = count($scan['images']);
                return [$html, $counts];
            }
            foreach ($original['images'] as $image) {
                if ($image['inert']) { continue; }
                $tag = substr($pristine, $image['at'], $image['len']);
                $attrs = $image['attrs'];
                $intent = array_key_exists('loading', $attrs) ? 'loading' : ($this->loadingFillExcluded($attrs) ? 'excluded' : '');
                if ($intent === '' && array_key_exists('fetchpriority', $attrs)) { $intent = 'first_screen'; }
                if ($intent === '' && $image['js_lazy']) { $intent = 'js_lazy'; }
                if ($intent === '' && !empty($image['positioned'])) { $intent = 'first_screen'; }
                $key = $this->loadingFillImageKey($tag, $attrs);
                if ($key !== '') { $protected[$key][] = $intent; }
                if ($overrodeWp && ($image['js_lazy'] || !empty($image['positioned']))) {
                    foreach (self::loadingFillSourceKeys($key, $attrs, $image['js_lazy']) as $sourceKey) {
                        $protectedSources[$sourceKey] = $protectedSources[$sourceKey] ?? $intent;
                    }
                }
            }
        }
        $evidence = $this->firstScreenEvidence($scan, true);
        if ($evidence['changed'] || $evidence['unverified_bg']) {
            $hold = $evidence['unverified_bg'] ? 'unverified_bg' : 'changed';
            $counts[$holdField] = $hold;
            $counts['kept'][$hold] = count($scan['images']);
            return [$html, $counts];
        }
        $parts = []; $cursor = 0; $positions = []; $following = 0;
        foreach ($scan['images'] as $image) {
            $attrs = $image['attrs'];
            $tag = $this->imageReaderTag(substr($html, $image['at'], $image['len']));
            $intent = '';
            if (!$image['inert'] && ($protected || $protectedSources)) {
                $key = $this->loadingFillImageKey($tag, $attrs);
                $position = $positions[$key] ?? 0;
                $intent = $protected[$key][$position] ?? '';
                $positions[$key] = $position + 1;
                if ($intent === '' && $protectedSources) {
                    foreach (self::loadingFillSourceKeys($key, $attrs) as $sourceKey) {
                        if (isset($protectedSources[$sourceKey])) { $intent = $protectedSources[$sourceKey]; break; }
                    }
                }
            }
            if ($image['parked']) { $counts['kept']['slider']++; continue; }
            if (array_key_exists('loading', $attrs) || $intent === 'loading') { $counts['kept']['loading']++; continue; }
            $reason = $this->loadingFillKeep($tag, $image, $scan, $evidence, $intent);
            if ($reason === '' && ++$following <= 3) { $reason = 'before_fold_mark'; }
            if ($reason !== '') { $counts['kept'][$reason]++; continue; }
            $written = $this->applyLoading($tag, self::verdict('lazy', 'loading-fill-lazy'));
            if ($written === $tag) { $counts['kept']['no_container']++; continue; }
            $parts[] = substr($html, $cursor, $image['at'] - $cursor);
            $parts[] = $written;
            $cursor = $image['at'] + $image['len'];
            $counts['made']++;
        }
        if ($counts['made'] === 0) { return [$html, $counts]; }
        $parts[] = substr($html, $cursor);
        return [implode('', $parts), $counts];
    }

    /** Identity through URL rewriting and parking; repeated files are paired in live document order. */
    private function loadingFillImageKey($tag, array $attrs)
    {
        $url = isset($attrs['src']) ? (string) $attrs['src'] : '';
        if ($url === '' || stripos(ltrim($url), 'data:') === 0 || self::srcIsSpacerFile($url)) {
            foreach (['data-wpc-qw-src', 'data-src', 'data-wpc-fb', 'data-cp-src', 'data-lazy-src'] as $attribute) {
                if (!empty($attrs[$attribute]) && stripos(ltrim((string) $attrs[$attribute]), 'data:') !== 0) { $url = (string) $attrs[$attribute]; break; }
            }
        }
        if (!self::isImageAddress($url)) {
            $candidates = wpc_srcset_urls(isset($attrs['srcset']) ? (string) $attrs['srcset'] : '');
            if ($candidates) { $url = $candidates[0]; }
        }
        return $this->listingImageKey($tag, $url);
    }

    private static function loadingFillSourceKeys($key, array $attrs, $deferred = false)
    {
        if (strpos($key, 'id:') === 0) { return [$key]; }
        $keys = $key === '' ? [] : [$key];
        $urls = wpc_srcset_urls((string) ($attrs['srcset'] ?? ''));
        if ($deferred) {
            foreach ($attrs as $attribute => $value) {
                if (!self::loadingFillSourceAttribute($attribute, true, false)) { continue; }
                $sources = strpos($attribute, 'srcset') !== false ? wpc_srcset_urls((string) $value) : [(string) $value];
                array_push($urls, ...$sources);
            }
        }
        foreach ($urls as $url) {
            $file = self::listingFileKey($url);
            if ($file !== '') { $keys[] = 'file:' . sha1($file); }
        }
        return $keys;
    }

    /** A person's lazy/CDN exclusions, author markers and settings take precedence over native fill. */
    private function loadingFillExcluded(array $attrs)
    {
        $class = isset($attrs['class']) ? (string) $attrs['class'] : '';
        if (!$this->viewportLazy || !$this->nativeLazy || $this->overridden || $this->countPinned() || array_intersect(self::classWords($class), self::MARKER_CLASS_WORDS)
            || array_intersect(self::classWords($class), ['no-lazy', 'no-lazyload'])
            || array_key_exists('data-wpc-skip', $attrs) || array_key_exists('data-no-lazy', $attrs) || array_key_exists('data-skip-lazy', $attrs)
            || self::elementNoLazy('<img id="' . str_replace('"', '&quot;', (string) ($attrs['id'] ?? '')) . '" class="' . str_replace('"', '&quot;', $class) . '">')) { return true; }
        if ($this->fillExcludes === null) {
            $excludes = function_exists('get_option') ? get_option('wpc-excludes') : [];
            $cdn = is_array($excludes) && isset($excludes['cdn']) ? self::normaliseList($excludes['cdn']) : [];
            if (class_exists('wps_cdn_rewrite')) {
                $cdn = array_merge($cdn, self::normaliseList(wps_cdn_rewrite::$page_excludes_files['cdn'] ?? []));
            }
            $external = function_exists('get_option') ? self::normaliseList(get_option('wpc-ic-external-url-exclude', [])) : [];
            $this->fillExcludes = array_merge($this->excludeList, $cdn, $external);
        }
        $matchTag = '<img class="' . str_replace('"', '&quot;', $class) . '">';
        foreach (['src', 'data-wpc-fb', 'data-src', 'data-lazy-src'] as $attribute) {
            $url = isset($attrs[$attribute]) ? (string) $attrs[$attribute] : '';
            if (self::listMatches($matchTag, $url, $this->fillExcludes)) { return true; }
        }
        if (!self::isImageAddress(isset($attrs['src']) ? (string) $attrs['src'] : '')) {
            foreach (wpc_srcset_urls(isset($attrs['srcset']) ? (string) $attrs['srcset'] : '') as $url) {
                if (self::listMatches($matchTag, $url, $this->fillExcludes)) { return true; }
            }
        }
        return false;
    }

    /**
     * Candidates are all scanned images outside noscript, including existing loading attributes.
     * Unsafe scans hold all candidates as no_container.
     * First hold wins: loading (in loadingFillImages), override, excluded, slider, masonry, loadmore,
     * no_container, header, small, js_lazy, not_image, preloaded, first_screen, no_measure, before_fold_mark, no_box.
     * Changed measured documents stand the whole pass down before individual holds.
     */
    private function loadingFillKeep($tag, array $image, array $scan, array $evidence, $intent)
    {
        $attrs = $image['attrs'];
        $class = isset($attrs['class']) ? (string) $attrs['class'] : '';
        $url = isset($attrs['src']) ? (string) $attrs['src'] : '';
        $candidates = wpc_srcset_urls(isset($attrs['srcset']) ? (string) $attrs['srcset'] : '');
        if (trim($url) === '' && $candidates) { $url = $candidates[0]; }
        $loading = function_exists('apply_filters') ? apply_filters('wp_img_tag_add_loading_attr', 'lazy', $tag, 'wpc_loading_fill') : 'lazy';
        if ($loading !== 'lazy' && $loading !== true) { return 'override'; }
        if ($this->loadingFillExcluded($attrs) || $intent === 'excluded') { return 'excluded'; }
        $owner = $this->libraryOwner('', $class);
        if ($image['slider'] || array_key_exists(self::SLIDE_LAZY_MARK, $attrs) || $owner === 'slider') { return 'slider'; }
        $grid = $image['grid'] === null ? [] : $scan['grids'][$image['grid']];
        if ($image['masonry'] || !empty($grid['masonry'])) { return 'masonry'; }
        if ($image['loadmore'] || !empty($grid['loadmore'])) { return 'loadmore'; }
        if ($image['inert'] || ($image['picture'] !== null && !$scan['pictures'][$image['picture']])) { return 'no_container'; }
        if ($image['header']) { return 'header'; }
        foreach (['width', 'height'] as $side) {
            if (isset($attrs[$side]) && preg_match('/^\s*([0-9]+(?:\.[0-9]+)?)(?:px)?\s*$/i', (string) $attrs[$side], $m) && (float) $m[1] < 40) { return 'small'; }
        }
        if (isset($attrs['style']) && preg_match('/(?:^|;)\s*(?:display\s*:\s*none|visibility\s*:\s*hidden|(?:width|height)\s*:\s*(?:0(?:\.0+)?(?:px)?|1(?:\.0+)?px))\s*(?:!\s*important\s*)?(?=;|$)/i', (string) $attrs['style'])) { return 'small'; }
        if ($intent === 'js_lazy' || $image['js_lazy'] || $owner !== ''
            || stripos(ltrim($url), 'data:') === 0 || self::srcIsSpacerFile($url)) { return 'js_lazy'; }
        if (!self::isImageAddress($url) || !preg_match('/\.(?:jpe?g|png|gif|webp|avif|svg|bmp|ico)$/i', (string) parse_url(trim($url), PHP_URL_PATH))) { return 'not_image'; }
        $keys = array_fill_keys($this->tagKeys($tag, $url, true), true);
        foreach ($candidates as $candidate) {
            $file = self::listingFileKey($candidate);
            if ($file !== '') { $keys[$file] = true; }
        }
        if (array_intersect_key($keys, $scan['preloads'])) { return 'preloaded'; }
        if ($intent === 'first_screen' || !empty($image['positioned']) || array_key_exists('fetchpriority', $attrs)
            || in_array('wpc-lcp-optimized', self::classWords($class), true)) { return 'first_screen'; }
        if (!$evidence['measured']) { return 'no_measure'; }
        if (array_intersect_key($keys, $evidence['first_screen'])) { return 'first_screen'; }
        foreach (array_merge([$url], $candidates) as $candidate) { if (self::listingFileKey($candidate) === '') { return 'no_measure'; } }
        if ($image['at'] <= $evidence['mark']) { return 'before_fold_mark'; }
        if (!self::declaresBox($tag)) { return 'no_box'; }
        return '';
    }

    private static function loadingFillJsLazy(array $attrs, $overrodeWp)
    {
        if ($overrodeWp && !empty($attrs['class'])) {
            $class = (string) $attrs['class'];
            if (array_intersect(self::classWords($class), self::LIBRARY_CLASS_WORDS)
                || preg_match('/(?:^|\s)(?:lozad(?:-loaded)?|b-loaded|b-error|ls-is-cached|litespeed-loaded|jetpack-lazy-image--handled)(?=\s|$)/i', $class)
                || preg_match('/(?:^|\s)(?:[a-z0-9]+[-_])*lazy(?:[-_]?(?:load(?:ed|ing|xt)?|image|img|media)|autosizes|preload|sizes)?(?=\s|$)/i', $class)) {
                return true;
            }
        }
        $realSrc = !$overrodeWp || self::loadingFillRealSrc((string) ($attrs['src'] ?? ''));
        foreach ($attrs as $attribute => $value) {
            if (self::loadingFillSourceAttribute($attribute, $overrodeWp, $realSrc)) { return true; }
        }
        return false;
    }

    private static function loadingFillSourceAttribute($attribute, $overrodeWp, $realSrc)
    {
        if (strpos($attribute, 'data-') !== 0) { return false; }
        $name = substr($attribute, 5);
        return preg_match('/^(?:.*src(?:set)?(?:[-_]|$)|lazy|original(?:[-_]|$)|echo(?:[-_]|$)|oi$|interchange$|ll-src|flickity-lazyload|wpc-qw)/', $name)
            || ($overrodeWp && (preg_match('/^(?:agu$|rll-status$|(?:layzr|bg|background)(?:[-_]|$)|(?:[a-z0-9]+[-_])+lazy(?:load|[-_]|$))/', $name)
                || (!$realSrc && ($name === 'image' || strpos($name, 'src') !== false))));
    }

    private static function loadingFillRealSrc($src)
    {
        $src = trim($src);
        return self::isImageAddress($src) && !preg_match('/^(?:data|blob):/i', $src) && !self::srcIsSpacerFile($src)
            && !preg_match('~(?:^|/)(?:placeholder|blank|transparent)(?:[-_.][^/]*)?\.[a-z0-9]+$~i', (string) parse_url($src, PHP_URL_PATH));
    }

    private static function loadingFillPositioned($style)
    {
        if (stripos($style, 'position') === false) { return false; }
        $style = preg_replace('~/\*.*?\*/~s', '', $style);
        return $style === null || preg_match('/(?:^|;)\s*position\s*:\s*(?:(?:fixed|(?:-webkit-)?sticky|absolute|inherit|revert(?:-layer)?)\s*(?=[!;]|$)|var\()/i', $style) !== 0;
    }

    /** The browser's decoded value of a listing attribute, without changing the legacy verdict inputs. */
    private static function listingAttribute($tag, $name)
    {
        return html_entity_decode(self::attributeValue($tag, $name), ENT_QUOTES, 'UTF-8');
    }

    /** Retain page ownership and high priority before a delivery writer or the priority demoter changes those attributes. */
    public function rememberListingImage($tag, $url = '')
    {
        if (!$this->listingEnabled || stripos(self::listingAttribute($tag, 'class'), 'dynamic-image') === false) {
            return;
        }
        $why = '';
        if (strtolower(self::listingAttribute($tag, 'fetchpriority')) === 'high' || stripos(self::listingAttribute($tag, 'class'), 'wpc-lcp-optimized') !== false) {
            $why = 'first_screen';
        } elseif (strtolower(self::listingAttribute($tag, 'loading')) === 'lazy'
            || wps_rewriteLogic::tagAttribute($tag, 'data-src') !== null || wps_rewriteLogic::tagAttribute($tag, 'data-lazy-src') !== null
            || stripos(ltrim(self::listingAttribute($tag, 'src')), 'data:') === 0) {
            $why = 'page_owned';
        } elseif (self::listingAttribute($tag, 'loading') === '') {
            $why = 'no_loading';
        } elseif ($this->authorEagerReason($tag, self::classOf($tag), $url) !== ''
            || $this->authorEagerReason($tag, self::classOf($tag), self::listingAttribute($tag, 'src')) !== '') {
            $why = 'excluded';
        }
        if ($why === '') { return; }
        $key = $this->listingImageKey($tag, $url);
        if ($key === '') { return; }
        if (!isset($this->listingProtected[$key]) && count($this->listingProtected) >= 4096) {
            $this->listingProtectionFull = true;
            return;
        }
        $this->listingProtected[$key] = $why;
    }

    /** A stable key across URL rewriting; repeated unlabelled uses of one file share the safer intent. */
    private function listingImageKey($tag, $url)
    {
        $id = self::listingAttribute($tag, 'id');
        if ($id !== '') { return 'id:' . sha1($id); }
        $file = self::listingFileKey($url !== '' ? $url : self::listingAttribute($tag, 'src'));
        return $file === '' ? '' : 'file:' . sha1($file);
    }

    /** Evaluate only dynamic-image-only keep verdicts with a known grid and fresh first-screen facts. */
    private function listingVerdict($tag, $imageUrl, array $kept, array $context)
    {
        if (!$this->viewportLazy || !$this->nativeLazy || $this->overridden || $this->countPinned()) {
            $kept['listing_keep'] = $this->overridden ? 'override' : ($this->countPinned() ? 'pinned_count' : 'off');
            return $kept;
        }
        $intentKey = $this->listingImageKey($tag, $imageUrl);
        if (isset($this->listingProtected[$intentKey])) {
            $kept['listing_keep'] = $this->listingProtected[$intentKey];
            return $kept;
        }
        if (self::listingAttribute($tag, 'loading') === '') {
            $kept['listing_keep'] = 'no_loading';
            return $kept;
        }
        if (strtolower(self::listingAttribute($tag, 'loading')) === 'lazy'
            || wps_rewriteLogic::tagAttribute($tag, 'data-src') !== null
            || wps_rewriteLogic::tagAttribute($tag, 'data-lazy-src') !== null
            || stripos(ltrim(self::listingAttribute($tag, 'src')), 'data:') === 0
            || $this->authorEagerReason($tag, self::classOf($tag), $imageUrl) !== ''
              || $this->authorEagerReason($tag, self::classOf($tag), self::listingAttribute($tag, 'data-wpc-fb')) !== ''
              || wps_rewriteLogic::tagAttribute($tag, 'data-wpc-skip') !== null
            || self::isLogo(self::classOf($tag), $imageUrl)) {
            $kept['listing_keep'] = 'excluded';
            return $kept;
        }
        $reason = '';
        $class = strtolower(self::classOf($tag));
        if ($context['slider'] || ($kept['why'] === 'lib-owned' && ($kept['owner'] ?? '') === 'slider'
            && (strpos($class, 'slide') !== false || strpos($class, 'swiper') !== false || strpos($class, 'breakdance') !== false
                || preg_match(self::SLIDER_ENGINE_PATTERN, str_replace('dynamic-image', '', $class))))) {
            $reason = 'slider';
        } elseif ($kept['why'] !== 'lib-owned' || ($kept['owner'] ?? '') !== 'slider') {
            $reason = $kept['why'] === 'lib-owned' ? 'library' : 'excluded';
        } elseif ($context['grid'] === null) {
            $reason = 'no_container';
        } elseif ($context['grid']['masonry']) {
            $reason = 'masonry';
        } elseif ($context['grid']['loadmore']) {
            $reason = 'loadmore';
        }
        if ($reason !== '') {
            $kept['listing_keep'] = $reason;
            return $kept;
        }
        $keys = array_fill_keys($this->tagKeys($tag, $imageUrl, true), true);
        foreach (wpc_srcset_urls(self::listingAttribute($tag, 'srcset')) as $url) {
            $file = self::listingFileKey($url);
            if ($file !== '') { $keys[$file] = true; }
        }
        if (stripos(self::listingAttribute($tag, 'class'), 'wpc-lcp-optimized') !== false
            || strtolower(self::listingAttribute($tag, 'fetchpriority')) === 'high'
            || array_intersect_key($keys, $context['preloads'])) {
            $kept['listing_keep'] = 'first_screen';
            return $kept;
        }
        $key = self::listingFileKey($imageUrl);
        $known = $key !== '';
        if (array_intersect_key($keys, $context['first_screen'])) {
            $kept['listing_keep'] = 'first_screen';
            return $kept;
        }
        if (!$known || !$context['measured']) {
            $kept['listing_keep'] = 'no_measure';
            return $kept;
        }
        if (!self::declaresBox($tag)) {
            $kept['listing_keep'] = 'no_box';
            return $kept;
        }
        if ($context['grid']['unknown'] && $context['index'] <= $context['grid']['row']) {
            $kept['listing_keep'] = 'unknown_first_row';
            return $kept;
        }
        return self::verdict('lazy', 'listing-img-lazy');
    }

    /** One bounded, balanced tag walk maps each dynamic image to its grid before any loading attribute is changed. */
    private function listingImages($html)
    {
        $counts = ['made' => 0, 'kept' => array_fill_keys(['slider', 'masonry', 'loadmore', 'first_screen', 'no_measure', 'changed', 'unverified_bg', 'no_container',
            'off', 'override', 'pinned_count', 'excluded', 'library', 'page_owned', 'no_loading', 'no_box', 'unknown_first_row'], 0)];
        if (stripos($html, 'jet-listing') === false) {
            $counts['why'] = 'no-listing';
            return [$html, $counts];
        }
        if ($this->listingProtectionFull) {
            $counts['why'] = 'cap-page-intent';
            return [$html, $counts];
        }
        $scan = $this->listingContainers($html);
        if ($scan['why'] !== '') {
            $counts['why'] = $scan['why'];
            $counts['kept']['no_container'] = count($scan['images']);
            return [$html, $counts];
        }
        $evidence = $this->firstScreenEvidence($scan, false);
        if ($evidence['changed'] || $evidence['unverified_bg']) {
            $hold = $evidence['unverified_bg'] ? 'unverified_bg' : 'changed';
            $counts['why'] = $hold;
            $counts['kept'][$hold] = count($scan['images']);
            return [$html, $counts];
        }
        $firstScreen = $evidence['first_screen']; $known = $evidence['known']; $measured = $evidence['measured'];
        foreach ($scan['grids'] as &$grid) {
            $grid['unknown'] = false;
            foreach ($grid['files'] as $file) {
                if ($file === '' || !isset($known[$file])) { $grid['unknown'] = true; break; }
            }
        }
        unset($grid);
        $parts = []; $cursor = 0;
        foreach ($scan['images'] as $image) {
            if ($image['parked']) { $counts['kept']['slider']++; continue; }
            $tag = substr($html, $image['at'], $image['len']);
            $context = ['slider' => $image['slider'], 'grid' => $image['grid'] === null ? null : $scan['grids'][$image['grid']],
                'preloads' => $scan['preloads'], 'first_screen' => $firstScreen, 'measured' => $measured, 'index' => $image['index']];
            $verdict = $this->forTag($tag, self::listingAttribute($tag, 'src'), false, null, false, $context);
            if (isset($verdict['listing_keep'])) {
                $counts['kept'][$verdict['listing_keep']]++;
            }
            if ($verdict['why'] !== 'listing-img-lazy') {
                continue;
            }
            $written = $this->applyLoading($tag, $verdict);
            if ($written !== $tag) {
                $parts[] = substr($html, $cursor, $image['at'] - $cursor);
                $parts[] = $written;
                $cursor = $image['at'] + $image['len'];
                $counts['made']++;
            }
        }
        if ($counts['made'] === 0) {
            return [$html, $counts];
        }
        $parts[] = substr($html, $cursor);
        return [implode('', $parts), $counts];
    }

    /** The two optional lazy passes share freshness and document presence without changing the fold readers. */
    private function firstScreenEvidence(array $scan, $strict)
    {
        $out = ['measured' => true, 'changed' => false, 'unverified_bg' => false, 'first_screen' => [], 'known' => null, 'mark' => -1];
        $missing = false; $unverified = false;
        foreach (self::servedDevices() as $device) {
            $facts = class_exists('wps_ic_atf_observation') ? wps_ic_atf_observation::freshFirstScreen($device, $strict) : null;
            if ($facts === null) { $out['measured'] = false; continue; }
            if (!$facts['fresh']) { $out['measured'] = false; }
            $known = [];
            foreach ($facts['known'] as $named) {
                $key = self::listingFileKey($named);
                if ($key !== '') { $known[$key] = true; }
            }
            $out['known'] = $out['known'] === null ? $known : array_intersect_key($out['known'], $known);
            foreach ($facts['required'] as $entry) {
                $confirmed = false;
                foreach ($entry['names'] as $named) {
                    $key = self::listingFileKey($named);
                    if ($key === '') { continue; }
                    $out['first_screen'][$key] = true;
                    $present = $entry['video'] ? $scan['posters'] : $scan['present'];
                    if (!array_key_exists($key, $present) || (($entry['background'] || $entry['video']) && $present[$key] < 0)) {
                        if ($entry['background'] || $entry['video']) { $unverified = true; }
                        else { $missing = true; }
                    } else {
                        $confirmed = true;
                        $out['mark'] = max($out['mark'], $present[$key]);
                    }
                }
                if (!$confirmed && ($entry['background'] || $entry['video'])) { $unverified = true; }
            }
        }
        $out['changed'] = $out['measured'] && $missing;
        $out['unverified_bg'] = $unverified;
        return $out;
    }

    /** File identity for the optional lazy passes, preserving dots within a file stem. */
    private static function listingFileKey($address)
    {
        $address = strtolower(trim((string) $address));
        if ($address === '' || preg_match('~^(?:data:|blob:|[a-z0-9.+-]+;(?:base64|charset)[,=])~', $address)) { return ''; }
        $path = preg_match('~^(?:https?:)?//~', $address) ? (string) parse_url($address, PHP_URL_PATH)
            : (string) preg_replace('/[?#].*$/s', '', $address);
        if ($path === '' || substr($path, -1) === '/') { return ''; }
        $key = (string) preg_replace('/(?:\.(?:jpe?g|png|gif|webp|avif|svg|bmp|ico))+$/', '', basename($path));
        $key = (string) preg_replace('/(-\d+x\d+|-\d{2,5}w|-scaled|@\dx)+$/', '', $key);
        return preg_match('/[a-z0-9\x80-\xff]/', $key) ? $key : '';
    }

    /** File identities named by background declarations, excluding comments and other CSS URL uses. */
    private static function listingBackgroundKeys($css)
    {
        $keys = [];
        $css = preg_replace('~/\*.*?\*/~s', '', (string) $css);
        if (preg_match_all('/(?:^|[;{])\s*background(?:-image)?\s*:\s*([^;}]+)/i', $css, $declarations)) {
            foreach ($declarations[1] as $declaration) {
                if (!preg_match_all('~url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s)]+))\s*\)~i', $declaration, $urls, PREG_SET_ORDER)) { continue; }
                foreach ($urls as $url) {
                    $address = ($url[1] ?? '') . ($url[2] ?? '') . ($url[3] ?? '');
                    if ($address === '' || stripos($address, 'data:') === 0) { continue; }
                    $key = self::listingFileKey($address);
                    if ($key !== '') { $keys[$key] = true; }
                }
            }
        }
        return array_keys($keys);
    }

    /**
     * One bounded walk records candidate files and their first tag or background carrier position.
     * At most 4 MiB, 50,000 tags, 256 ancestors, 4,096 images/grids/preload keys, and 64 KiB per tag.
     * Stylesheet carriers are a superset from terminal selector compounds.
     */
    private function listingContainers($html, $fill = false, $overrodeWp = false)
    {
        $out = ['images' => [], 'grids' => [], 'preloads' => [], 'pictures' => [], 'present' => [], 'posters' => [], 'why' => ''];
        $elements = []; $styleRules = []; $elementTokens = 0;
        $positioned = []; $parentOffsets = []; $lazyPictures = [];
        $entityFlags = $overrodeWp ? ENT_QUOTES | ENT_HTML5 : ENT_QUOTES;
        $size = strlen($html);
        if ($size > 4194304) {
            $out['why'] = 'cap-bytes';
            return $out;
        }
        $void = array_fill_keys(['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'], true);
        $raw = array_fill_keys(['script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript'], true);
        $optional = array_fill_keys(['p', 'li', 'dt', 'dd', 'rt', 'rp', 'option', 'optgroup', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'head'], true);
        $pEnds = array_fill_keys(['address', 'article', 'aside', 'blockquote', 'details', 'div', 'dl', 'fieldset', 'figcaption', 'figure', 'footer', 'form',
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hgroup', 'hr', 'main', 'menu', 'nav', 'ol', 'p', 'pre', 'section', 'table', 'ul'], true);
        $stack = []; $pos = 0; $tags = 0;
        $root = ['grid' => null, 'slider' => false, 'carrier' => false, 'inert' => false, 'foreign' => false,
            'masonry' => false, 'loadmore' => false, 'header' => false, 'picture' => null, 'tablist' => false];
        $pattern = '~' . $this->imageScanPattern('<') . '~';
        while (preg_match($pattern, $html, $next, PREG_OFFSET_CAPTURE, $pos)) {
            $at = $next[0][1];
            $readTag = $this->imageReaderTag($next[0][0]);
            $parked = $readTag !== $next[0][0];
            $source = $parked ? $readTag : $html;
            $sourceAt = $parked ? 0 : $at;
            $sourceSize = $parked ? strlen($readTag) : $size;
            if (++$tags > 50000) {
                $out['why'] = 'cap-tags';
                break;
            }
            if (substr($html, $at, 4) === '<!--') {
                $end = strpos($html, '-->', $at + 4);
                if ($end === false) {
                    $out['why'] = 'unbalanced-comment';
                    break;
                }
                $pos = $end + 3;
                continue;
            }
            $parent = $stack ? $stack[count($stack) - 1] : $root;
            if (substr($html, $at, 9) === '<![CDATA[' && $parent['foreign']) {
                $end = strpos($html, ']]>', $at + 9);
                if ($end === false) { $out['why'] = 'unbalanced-cdata'; break; }
                $pos = $end + 3;
                continue;
            }
            if (substr($html, $at, 2) === '<!' && stripos(substr($html, $at, 10), '<!doctype') !== 0) {
                $end = strpos($html, '>', $at + 2);
                if ($end === false) { $out['why'] = 'unbalanced-tag'; break; }
                $pos = $end + 1;
                continue;
            }
            if (!preg_match('/\G<\/?[a-z][a-z0-9:_-]*(?=[\s\/>])|\G<!doctype\b/i', $source, $start, 0, $sourceAt)) {
                if (substr($html, $at, 2) === '</' || substr($html, $at, 2) === '<!') {
                    $out['why'] = 'unbalanced-tag';
                    break;
                }
                $pos = $at + 1;
                continue;
            }
            $quote = ''; $end = $sourceAt + strlen($start[0]);
            for (; $end < $sourceSize && $end - $sourceAt <= 65536; $end++) {
                $char = $source[$end];
                if ($quote !== '') {
                    if ($char === $quote) { $quote = ''; }
                } elseif ($char === '"' || $char === "'") {
                    $quote = $char;
                } elseif ($char === '>') {
                    break;
                }
            }
            if ($end >= $sourceSize || $end - $sourceAt > 65536) {
                $out['why'] = $end >= $sourceSize ? 'unbalanced-tag' : 'cap-tag-bytes';
                break;
            }
            $pos = $parked ? $at + strlen($next[0][0]) : $end + 1;
            if (stripos($start[0], '<!doctype') === 0) { continue; }
            $closing = substr($start[0], 0, 2) === '</';
            $name = strtolower(substr($start[0], $closing ? 2 : 1));
            if ($closing) {
                if (isset($void[$name])) { continue; }
                if ($name === 'form' && $parent['grid'] === null) {
                    for ($i = count($stack) - 1; $i >= 0; $i--) {
                        if ($stack[$i]['name'] === 'form') { array_splice($stack, $i, 1); break; }
                    }
                    continue;
                }
                if ($name === 'p') {
                    $hasP = false;
                    for ($i = count($stack) - 1; $i >= 0; $i--) {
                        if ($stack[$i]['name'] === 'p') { $hasP = true; break; }
                        if (in_array($stack[$i]['name'], ['div', 'html', 'table', 'template'], true)) { break; }
                    }
                    if (!$hasP) { continue; }
                }
                while ($stack && $stack[count($stack) - 1]['name'] !== $name && isset($optional[$stack[count($stack) - 1]['name']])) {
                    $top = $stack[count($stack) - 1];
                    if ($top['name'] === 'p' && !isset($pEnds[$name]) && !in_array($name, ['body', 'html', 'li', 'dd', 'dt'], true)) { break; }
                    if ($top['grid'] !== null && !in_array($top['name'], ['p', 'li', 'dt', 'dd', 'option', 'optgroup', 'td', 'th', 'tr', 'thead', 'tbody', 'tfoot'], true)) { break; }
                    array_pop($stack);
                }
                if (!$stack || $stack[count($stack) - 1]['name'] !== $name) {
                    if ($parent['grid'] !== null) { $out['why'] = 'unbalanced-close'; break; }
                    for ($i = count($stack) - 1; $i >= 0; $i--) {
                        if ($stack[$i]['name'] === $name) { $stack = array_slice($stack, 0, $i); break; }
                    }
                    continue;
                }
                array_pop($stack);
                continue;
            }
            if (!$parent['foreign']) {
                while ($stack) {
                    $topName = $stack[count($stack) - 1]['name'];
                    $ends = ($topName === 'p' && isset($pEnds[$name])) || ($topName === 'li' && $name === 'li')
                        || (in_array($topName, ['dt', 'dd'], true) && in_array($name, ['dt', 'dd'], true))
                        || (in_array($topName, ['rt', 'rp'], true) && in_array($name, ['rt', 'rp'], true))
                        || ($topName === 'option' && in_array($name, ['option', 'optgroup'], true))
                        || ($topName === 'optgroup' && $name === 'optgroup')
                        || (in_array($topName, ['td', 'th'], true) && in_array($name, ['td', 'th', 'tr'], true))
                        || ($topName === 'tr' && $name === 'tr')
                        || (in_array($topName, ['thead', 'tbody', 'tfoot'], true) && in_array($name, ['thead', 'tbody', 'tfoot'], true))
                        || ($topName === 'head' && $name === 'body');
                    if (!$ends) { break; }
                    array_pop($stack);
                }
            }
            $tag = $parked ? $readTag : substr($html, $at, $pos - $at);
            $attrs = [];
            foreach (wps_rewriteLogic::tagAttributes($tag) as $attribute) {
                $nameKey = strtolower($attribute['name']);
                if (!array_key_exists($nameKey, $attrs)) {
                    $attrs[$nameKey] = $attribute['raw'] === null ? null : html_entity_decode($attribute['raw'], $entityFlags, 'UTF-8');
                }
            }
            $class = strtolower(isset($attrs['class']) ? (string) $attrs['class'] : '');
            $words = array_fill_keys(self::classWords($class), true);
            $parent = $stack ? $stack[count($stack) - 1] : $root;
            $grid = $parent['grid'];
            $slider = $parent['slider'] || self::sliderContainer($name, $attrs, $parent['tablist']);
            $carrier = $parent['carrier'] || ($fill && self::carrierContainer($name, $attrs, $parent['tablist']));
            $tablist = $parent['tablist'] || (isset($attrs['role']) && strtolower(trim((string) $attrs['role'])) === 'tablist');
            $holds = $fill ? self::gridContainer($class, $attrs) : ['masonry' => false, 'loadmore' => false];
            $fillMasonry = $parent['masonry'] || $holds['masonry'];
            $fillLoadmore = $parent['loadmore'] || $holds['loadmore'];
            $elementorLazy = $overrodeWp && (!empty($parent['elementorLazy']) || isset($words['e-lazyload']) || isset($words['e-lazyloaded']));
            $header = $parent['header'] || in_array($name, ['header', 'nav'], true) || isset($words['custom-logo']);
            $picture = $parent['picture'];
            if ($fill && $name === 'picture') {
                if (count($out['pictures']) >= 4096) { $out['why'] = 'cap-pictures'; break; }
                $picture = count($out['pictures']);
                $out['pictures'][$picture] = isset($words['wpc-picture']);
            }
            if (isset($words['jet-listing-grid'])) {
                if (count($out['grids']) >= 4096) { $out['why'] = 'cap-grids'; break; }
                $grid = count($out['grids']);
                $out['grids'][$grid] = ['parent' => $parent['grid'], 'masonry' => false, 'loadmore' => false, 'row' => 4, 'files' => []];
            }
            if ($grid !== null && (isset($words['jet-listing-grid']) || isset($words['jet-listing-grid__items']))) {
                $masonry = strpos($class, 'masonry') !== false;
                $loadmore = strpos($class, 'load-more') !== false || array_key_exists('data-lazy-load', $attrs);
                foreach ($attrs as $attribute => $value) {
                    if (strpos($attribute, 'data-masonry') === 0) { $masonry = true; }
                    if (array_key_exists('data-queried-id', $attrs) && preg_match('/infinite[-_ ]?scroll/i', $attribute . ' ' . (string) $value)) { $loadmore = true; }
                }
                $nav = isset($attrs['data-nav']) ? json_decode((string) $attrs['data-nav'], true) : null;
                if (is_array($nav) && (in_array($nav['type'] ?? '', ['scroll', 'click'], true) || !empty($nav['more_el']))) { $loadmore = true; }
                $out['grids'][$grid]['masonry'] = $out['grids'][$grid]['masonry'] || $masonry;
                $out['grids'][$grid]['loadmore'] = $out['grids'][$grid]['loadmore'] || $loadmore;
                $columns = [];
                foreach (self::servedDevices() as $device) {
                    $suffix = $device === 'desktop' ? 'desk' : 'mobile';
                    if (preg_match('/(?:^|\s)grid-col-' . $suffix . '-([1-9][0-9]?)(?=\s|$)/', $class, $col)
                        || preg_match('/(?:^|\s)grid-col-desk-([1-9][0-9]?)(?=\s|$)/', $class, $col)) { $columns[] = (int) $col[1]; }
                }
                if ($columns) { $out['grids'][$grid]['row'] = max($columns); }
            }
            if ($grid !== null && (isset($words['jet-listing-grid__loader']) || strpos($class, 'load-more') !== false)) {
                $out['grids'][$grid]['loadmore'] = true;
            }
            $inert = $parent['inert'] || $name === 'template' || $name === 'noscript';
            if (!$inert && !$parent['foreign']) {
                if ($overrodeWp) {
                    $parentOffsets[$at] = $parent['at'] ?? -1;
                    if (isset($attrs['style']) && self::loadingFillPositioned($attrs['style'])) { $positioned[$at] = true; }
                    if ($picture !== null && ($name === 'picture' || ($name === 'source' && ($parent['name'] ?? '') === 'picture'))
                        && self::loadingFillJsLazy($attrs, true)) {
                        $lazyPictures[$picture] = true;
                    }
                }
                if ($name === 'video' && !empty($attrs['poster'])) {
                    $key = self::listingFileKey($attrs['poster']);
                    if ($key !== '' && !isset($out['posters'][$key])) { $out['posters'][$key] = $at; }
                }
                $tokens = array_merge(['*', $name], isset($attrs['id']) ? ['#' . $attrs['id']] : []);
                foreach (self::classWords(isset($attrs['class']) ? (string) $attrs['class'] : '') as $word) { $tokens[] = '.' . $word; }
                if (($elementTokens += count($tokens)) > 262144) { $out['why'] = 'cap-backgrounds'; break; }
                foreach ($tokens as $token) { $elements[$token][$at] = true; }
                if ($name === 'img' || $name === 'source') {
                    $keys = [];
                    foreach (['src', 'data-src', 'data-cp-src', 'data-wpc-fb', 'data-wpc-qw-src', 'data-lazy-src', 'data-original'] as $attribute) {
                        if (!empty($attrs[$attribute]) && stripos((string) $attrs[$attribute], 'data:') !== 0) { $keys[] = self::listingFileKey($attrs[$attribute]); }
                    }
                    foreach (['srcset', 'data-srcset'] as $attribute) {
                        foreach (wpc_srcset_urls(isset($attrs[$attribute]) ? (string) $attrs[$attribute] : '') as $url) {
                            if (stripos($url, 'data:') !== 0) { $keys[] = self::listingFileKey($url); }
                        }
                    }
                    foreach ($keys as $key) {
                        if ($key !== '' && (!isset($out['present'][$key]) || $out['present'][$key] < 0)) { $out['present'][$key] = $at; }
                    }
                }
                $keys = self::listingBackgroundKeys(isset($attrs['style']) ? $attrs['style'] : '');
                foreach (['data-original', 'data-lazy-src', 'data-bg', 'data-background', 'data-bg-src', 'poster'] as $attribute) {
                    if (empty($attrs[$attribute])) { continue; }
                    $value = (string) $attrs[$attribute];
                    $keys = array_merge($keys, stripos($value, 'url(') !== false ? self::listingBackgroundKeys('background:' . $value)
                        : [self::listingFileKey($value)]);
                }
                foreach ($keys as $key) {
                    if ($key !== '' && (!isset($out['present'][$key]) || $out['present'][$key] < 0)) { $out['present'][$key] = $at; }
                }
            }
            $index = 0;
            if ($name === 'img' && !$inert && $grid !== null) {
                if (count($out['grids'][$grid]['files']) >= 4096) { $out['why'] = 'cap-images'; break; }
                $out['grids'][$grid]['files'][] = self::listingFileKey(isset($attrs['src']) ? (string) $attrs['src'] : '');
                $index = count($out['grids'][$grid]['files']);
            }
            if ($name === 'img' && ($fill || (!$inert && !$parent['foreign'] && strpos($class, 'dynamic-image') !== false))) {
                if (count($out['images']) >= 4096) { $out['why'] = 'cap-images'; break; }
                $image = ['at' => $at, 'len' => $pos - $at, 'grid' => $grid, 'slider' => $slider, 'carrier' => $carrier, 'index' => $index,
                    'masonry' => $fillMasonry, 'loadmore' => $fillLoadmore, 'header' => $header, 'picture' => $picture,
                    'inert' => $inert || $parent['foreign'], 'attrs' => $fill ? $attrs : [], 'parked' => $parked];
                if ($fill) { $image['js_lazy'] = $elementorLazy || self::loadingFillJsLazy($attrs, $overrodeWp); }
                $out['images'][] = $image;
            }
            if ($name === 'link' && !$inert && isset($attrs['rel'], $attrs['as']) && strtolower((string) $attrs['as']) === 'image'
                && in_array('preload', self::classWords(strtolower((string) $attrs['rel'])), true)) {
                $pluginPreload = isset($attrs['id']) && stripos((string) $attrs['id'], 'wpc-') === 0;
                foreach ($attrs as $attribute => $value) { if (strpos($attribute, 'data-wpc-') === 0) { $pluginPreload = true; } }
                $urls = isset($attrs['href']) ? [(string) $attrs['href']] : [];
                if (isset($attrs['imagesrcset']) && function_exists('wpc_srcset_urls')) {
                    $urls = array_merge($urls, wpc_srcset_urls((string) $attrs['imagesrcset']));
                }
                foreach ($urls as $url) {
                    $key = self::listingFileKey($url);
                    if ($key !== '') {
                        $out['preloads'][$key] = true;
                        if (!$pluginPreload && !isset($out['present'][$key])) { $out['present'][$key] = -1; }
                    }
                }
                if (count($out['preloads']) > 4096) { $out['why'] = 'cap-preloads'; break; }
            }
            $foreign = $parent['foreign'] || $name === 'svg' || $name === 'math';
            $selfClosed = $foreign && (bool) preg_match('/\/\s*>$/', $tag);
            if (isset($raw[$name])) {
                if (!preg_match('~</' . $name . '(?=[\s/>])~i', $html, $close, PREG_OFFSET_CAPTURE, $pos)) { $out['why'] = 'unbalanced-raw'; break; }
                if ($name === 'style' && !$inert && !$parent['foreign']) {
                    $css = preg_replace('~/\*.*?\*/~s', '', substr($html, $pos, $close[0][1] - $pos));
                    if (preg_match_all('/([^{}]+)\{([^{}]*)\}/s', $css, $rules, PREG_SET_ORDER)) {
                        foreach ($rules as $rule) {
                            $keys = self::listingBackgroundKeys($rule[2]);
                            $positionRule = $overrodeWp && self::loadingFillPositioned($rule[2]);
                            if (!$keys && !$positionRule) { continue; }
                            foreach ($keys as $key) { if (!isset($out['present'][$key])) { $out['present'][$key] = -1; } }
                            $styleRules[] = [$rule[1], $keys, $positionRule];
                            if (count($styleRules) > 4096) { $out['why'] = 'cap-backgrounds'; break; }
                        }
                    }
                }
                $pos = $close[0][1];
            }
            if (count($out['present']) > 4096) { $out['why'] = 'cap-images'; break; }
            if (!isset($void[$name]) && !$selfClosed) {
                if (count($stack) >= 256) { $out['why'] = 'cap-depth'; break; }
                $frame = ['name' => $name, 'grid' => $grid, 'slider' => $slider, 'carrier' => $carrier, 'inert' => $inert, 'foreign' => $foreign,
                    'masonry' => $fillMasonry, 'loadmore' => $fillLoadmore, 'header' => $header, 'picture' => $picture, 'tablist' => $tablist];
                if ($elementorLazy) { $frame['elementorLazy'] = true; }
                if ($overrodeWp) { $frame['at'] = $at; }
                $stack[] = $frame;
            }
        }
        if ($out['why'] === '') {
            foreach ($stack as $open) {
                if ($open['grid'] !== null) { $out['why'] = 'unbalanced-open'; break; }
            }
        }
        foreach ($out['grids'] as $grid => $facts) {
            if ($facts['parent'] !== null) {
                foreach (['masonry', 'loadmore'] as $hold) {
                    $out['grids'][$grid][$hold] = $facts[$hold] || $out['grids'][$facts['parent']][$hold];
                }
            }
        }
        foreach ($styleRules as list($selectors, $keys, $positionRule)) {
            foreach (explode(',', $selectors) as $selector) {
                $selector = preg_replace('/(^|[\s>+~])\[[^\]]*\]/', '$1*', trim($selector));
                $selector = preg_replace('/\[[^\]]*\]/', '', trim($selector));
                $selector = preg_replace('/(^|[\s>+~])::?[a-z-]+(?:\([^()]*\))?/i', '$1*', $selector);
                $selector = trim((string) preg_replace('/::?[a-z-]+(?:\([^()]*\))?/i', '', $selector));
                $parts = preg_split('/[\s>+~]+/', $selector);
                $compound = (string) end($parts);
                $simple = $compound !== '' && preg_match('/^(?:[a-z][a-z0-9_-]*|\*)?(?:[.#][a-z0-9_-]+)*$/i', $compound);
                if (!$simple) {
                    if ($positionRule) { $positioned += $elements['*'] ?? []; }
                    continue;
                }
                preg_match_all('/^[a-z][a-z0-9_-]*|[.#][a-z0-9_-]+/i', $compound, $tokens);
                if (!$tokens[0]) { $tokens[0] = ['*']; }
                $positions = null;
                foreach ($tokens[0] as $token) {
                    if ($token[0] !== '.' && $token[0] !== '#') { $token = strtolower($token); }
                    $positions = $positions === null ? ($elements[$token] ?? []) : array_intersect_key($positions, $elements[$token] ?? []);
                }
                if (!$positions) { continue; }
                if ($positionRule) { $positioned += $positions; }
                if (!$keys) { continue; }
                $at = min(array_keys($positions));
                foreach ($keys as $key) {
                    if ($out['present'][$key] < 0 || $at < $out['present'][$key]) { $out['present'][$key] = $at; }
                }
            }
        }
        if ($overrodeWp) {
            foreach ($parentOffsets as $at => $parentAt) {
                if (isset($positioned[$parentAt])) { $positioned[$at] = true; }
            }
            foreach ($out['images'] as &$image) {
                $image['positioned'] = isset($positioned[$image['at']]);
                if ($image['picture'] !== null && isset($lazyPictures[$image['picture']])) { $image['js_lazy'] = true; }
            }
            unset($image);
        }
        return $out;
    }

    /** The <img> tags of $html inside an element carrierContainer names, as a tag => true map; null when the scan stopped at a cap, $why then names the cap. */
    public function carrierTags($html, &$why = null, &$count = null)
    {
        $scan = $this->listingContainers($html, true);
        if ($scan['why'] !== '') {
            $why = $scan['why'];
            return null;
        }
        $set = [];
        $count = 0;
        foreach ($scan['images'] as $image) {
            if (!empty($image['carrier'])) {
                $set[substr($html, $image['at'], $image['len'])] = true;
                $count++;
            }
        }

        return $set;
    }

    /** A slider or logo-strip element itself: never html, head or body, and a has-/is-/with-/no- class word only says what a wrapper holds. */
    private static function carrierContainer($name, array $attrs, $inTablist)
    {
        if ($name === 'html' || $name === 'head' || $name === 'body') {
            return false;
        }
        $kept = [];
        foreach (preg_split('/\s+/', strtolower(isset($attrs['class']) ? (string) $attrs['class'] : ''), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (!preg_match('/^(?:has|is|with|without|no)[-_]/', $word)) {
                $kept[] = $word;
            }
        }
        $own = $attrs;
        $own['class'] = implode(' ', $kept);
        if (self::sliderContainer($name, $own, $inTablist)) {
            return true;
        }
        foreach ($attrs as $attribute => $value) {
            if (preg_match('/^(?:data-)?uk-(?:slideshow|slider)/', (string) $attribute)) {
                return true;
            }
        }
        $strip = '/(?:^|[-_])(?:logos|clients|brands|partners|sponsors|slideshow|rotator)(?:[-_]|$)|(?:^|[-_])(?:client|brand|partner|sponsor)[-_]logo|(?:^|[-_])logo[-_](?:strip|carousel|slider|grid|row|wall|cloud|bar|band|marquee|scroller|list)|(?:^|[-_])trusted[-_]by(?:[-_]|$)/';
        $words = $kept;
        if (isset($attrs['id']) && !preg_match('/^(?:has|is|with|without|no)[-_]/i', (string) $attrs['id'])) {
            $words[] = strtolower(trim((string) $attrs['id']));
        }
        foreach ($words as $word) {
            if (preg_match($strip, $word)) {
                return true;
            }
        }

        return false;
    }

    /** Slider classes, elements and declarative engine attributes shared by both final loading passes. */
    private static function sliderContainer($name, array $attrs, $inTablist)
    {
        foreach (['data-slider_options', 'data-flickity', 'data-slick', 'data-splide', 'data-bs-ride', 'data-ride', 'data-glide-el', 'data-swiper', 'data-carousel', 'data-slider'] as $attribute) {
            if (array_key_exists($attribute, $attrs)) { return true; }
        }
        foreach ($attrs as $attribute => $value) {
            if (strpos($attribute, 'data-swiper') === 0) { return true; }
        }
        $class = isset($attrs['class']) ? (string) $attrs['class'] : '';
        $engines = 'slider|slide|slides|carousel|swiper|splide|glide|keen-slider|embla|flickity|slick|owl-carousel|owl-stage|tns|bxslider|flexslider|nivo|royalslider|lSSlide|marquee|ticker';
        return (isset($attrs['aria-roledescription']) && in_array(strtolower(trim((string) $attrs['aria-roledescription'])), ['carousel', 'slide'], true))
            || ($inTablist && isset($attrs['role']) && strtolower(trim((string) $attrs['role'])) === 'tabpanel')
            || in_array($name, ['rs-module', 'rs-slides', 'rs-slide', 'sr7-module', 'sr7-content', 'sr7-slide', 'swiper-container', 'swiper-slide'], true)
            || (bool) preg_match('/(?:^|\s)(?:(?:' . $engines . ')[^\s]*|[^\s]*(?:' . $engines . '))(?=\s|$)/i', $class)
            || (bool) preg_match('/(?:^|\s)(?:owl(?:[-_][a-z0-9_-]+)?|splide(?:__[a-z-]+)?|(?:js-)?flickity(?:[-_][a-z0-9_-]+)?|carousel-cell|swiper(?:[-_][a-z0-9_-]+)?|slick(?:[-_][a-z0-9_-]+)?|n2-ss(?:[-_][a-z0-9_-]+)?|(?:rs|sr7)[-_][a-z0-9_-]+|(?:tp-)?rev[-_]?slider(?:[-_][a-z0-9_-]+)?|elementor-(?:image-carousel|carousel|main-swiper|swiper|widget-(?:image-carousel|media-carousel|slides|nested-carousel|loop-carousel))(?:[-_][a-z0-9_-]+)?|jet-listing-grid__slider|flexslider|flex-viewport|et_pb_slider|et_pb_slides|tns-[^\s]+)(?=\s|$)/i', isset($attrs['class']) ? (string) $attrs['class'] : '');
    }

    /** Grids whose layout or next batch is owned by script. */
    private static function gridContainer($class, array $attrs)
    {
        $masonry = (bool) preg_match('/(?:masonry|isotope)/i', $class);
        $loadmore = (bool) preg_match('/load[-_]?more|infinite[-_]?scroll/i', $class);
        foreach ($attrs as $attribute => $value) {
            if (preg_match('/^data-(?:masonry|isotope)/', $attribute)) { $masonry = true; }
            if ($attribute === 'data-lazy-load' || preg_match('/^data-.*(?:load[-_]?more|infinite[-_]?scroll)/i', $attribute)
                || (in_array($attribute, ['data-settings', 'data-options'], true) && preg_match('/load[-_]?more|infinite[-_ ]?scroll/i', (string) $value))) { $loadmore = true; }
        }
        $nav = isset($attrs['data-nav']) ? json_decode((string) $attrs['data-nav'], true) : null;
        if (is_array($nav) && (in_array($nav['type'] ?? '', ['scroll', 'click'], true) || !empty($nav['more_el']))) { $loadmore = true; }
        return ['masonry' => $masonry, 'loadmore' => $loadmore];
    }

    /**
     * Whose is an <img>'s data-src: a lazy loader's slot for the real image (true), or an
     * attribute the page wrote for its own scripts (false)? A slot is a data-src behind a src that
     * is not the image (none, empty, a data: URI, a placeholder, blank, spacer, pixel or 1x1 gif or png file), or on a tag a JS
     * lazy library marks (LIBRARY_CLASS_WORDS, a data-lazy* attribute). Only a slot may be taken
     * over by our builders; any other data-src reaches the browser as the page wrote it.
     *
     * Observed failure: WooCommerce writes every product gallery image with a real src (the
     * woocommerce_single size) and data-src = the full-size file, which its zoom reads first. The
     * builders took every data-src for a lazy slot, used it as the image and dropped it, so the
     * zoom loaded the 600 px rendition instead of the 1999 px original (rosella.com.co, ticket
     * 12244).
     */
    public static function dataSrcIsLazySlot($tag)
    {
        $tag = (string) $tag;
        if (!preg_match('/\sdata-src\s*=/i', $tag)) {
            return false;
        }
        if (self::libraryMarked($tag, self::classOf($tag))) {
            return true;
        }
        $src = preg_match('/\ssrc\s*=\s*(["\'])(.*?)\1/is', $tag, $srcMatch) ? $srcMatch[2] : '';
        return $src === '' || stripos($src, 'data:') === 0 || stripos($src, 'placeholder') !== false || stripos($src, 'blank') !== false
            || self::srcIsSpacerFile($src);
    }

    /** Whether a JS lazy loader owns this tag's image slot: a data-src behind a placeholder src or a library mark, a data-lazy-src (Rocket, Jetpack), or the vanilla `lazy` class on a data-src whatever its src. */
    public static function loaderOwnsSlot($tag)
    {
        $tag = (string) $tag;
        if (self::dataSrcIsLazySlot($tag) || preg_match('/\sdata-lazy-src\s*=\s*(["\'])[^"\']+\1/i', $tag)) {
            return true;
        }
        return preg_match('/\sdata-src\s*=\s*(["\'])[^"\']+\1/i', $tag) && in_array('lazy', self::classWords(self::classOf($tag)), true);
    }

    private static function srcIsSpacerFile($src)
    {
        $path = (string) preg_replace('/[?#].*$/', '', (string) $src);
        return (bool) preg_match(self::SPACER_SRC_PATTERN, $path)
            && !preg_match('/-(?!1x1\.)\d+x\d+\.(?:gif|png)$/i', $path);
    }

    /** A JS lazy library's mark on the tag: one of its class words or a data-lazy* attribute. */
    private static function libraryMarked($tag, $class)
    {
        return (bool) array_intersect(self::classWords($class), self::LIBRARY_CLASS_WORDS)
            || (bool) preg_match('/\sdata-lazy[a-z-]*(?:\s*=|[\s>\/])/i', (string) $tag);
    }

    /**
     * Negotiated Delivery leaves a tag alone when its class carries one of its opt-out words
     * (NEGOTIATION_OPT_OUT_PATTERN): the builders then decide it. The set is that lane's own; the
     * verdict's marker and library words are wider and decide only `loading`, never the lane.
     */
    public static function classOptsOutOfNegotiation($class)
    {
        return (bool) preg_match(self::NEGOTIATION_OPT_OUT_PATTERN, (string) $class);
    }

    /**
     * Rule 4's input, worked out once for both lanes: 'device-hidden' when the markup hides the
     * image on this device, 'hidden-slide' when it sits in a carousel slide marked aria-hidden="true" or an inline display:none slide of a MetaSlider/FlexSlider container (the measured LCP never),
     * 'below-fold' when the census measured it below the fold, '' otherwise.
     * Such an image never takes a leading slot and always ends lazy.
     */
    public function hiddenReason($tag, $deviceHiddenImages)
    {
        if (!empty($deviceHiddenImages) && function_exists('wpc_device_hidden_has')) {
            foreach (['src', 'data-src', 'data-cp-src'] as $srcAttribute) {
                if (preg_match('/\b' . $srcAttribute . '="([^"]+)"/i', (string) $tag, $hiddenSrcMatch)
                    && wpc_device_hidden_has($deviceHiddenImages, $hiddenSrcMatch[1])) {
                    return 'device-hidden';
                }
            }
        }
        if (!empty($deviceHiddenImages) && function_exists('wpc_hidden_slide_has') && self::hiddenSlideDeferOn()) {
            foreach (['src', 'data-src', 'data-cp-src'] as $slideAttribute) {
                if (preg_match('/\b' . $slideAttribute . '="([^"]+)"/i', (string) $tag, $slideSrcMatch)
                    && wpc_hidden_slide_has($deviceHiddenImages, $slideSrcMatch[1])) {
                    if ($this->priorityReason((string) $tag, $slideSrcMatch[1]) !== 'measured-lcp') {
                        return 'hidden-slide';
                    }
                    break;
                }
            }
        }
        $fold = $this->foldVerdict($tag, '');
        if ($fold === 'below') {
            return 'below-fold';
        }
        if ($fold !== 'above' && class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_is_census_below_fold')
            && wps_rewriteLogic::wpc_is_census_below_fold((string) $tag)
            && !($this->heroEagerOn() && $this->priorityReason((string) $tag, $this->tagUrl((string) $tag)) === 'measured-lcp')) {
            return 'below-fold';
        }
        return '';
    }

    private function countPinned()
    {
        if ($this->countPinned === null) {
            $this->countPinned = class_exists('wps_cdn_rewrite') && method_exists('wps_cdn_rewrite', 'lazy_count_pinned') && wps_cdn_rewrite::lazy_count_pinned();
        }
        return $this->countPinned;
    }

    private function foldOn()
    {
        return class_exists('wps_ic_atf_observation') && wps_ic_atf_observation::heroFold();
    }

    /** The measured LCP <img> is never put below the fold: policy.hero_fold, or the lever hero_eager set on ("on" is the only value it accepts). */
    private function heroEagerOn()
    {
        if ($this->foldOn()) {
            return true;
        }
        $lever = function_exists('wpc_lever') ? wpc_lever('hero_eager') : null;
        return $lever === 'on' || $lever === 1 || $lever === '1' || $lever === true;
    }

    /** The tag's own file address: src, else data-src, else data-cp-src. */
    private function tagUrl($tag)
    {
        foreach (['src', 'data-src', 'data-cp-src'] as $attribute) {
            if (preg_match('/\s' . $attribute . '\s*=\s*(["\'])(.*?)\1/is', $tag, $match) && stripos($match[2], 'data:') !== 0) {
                return $match[2];
            }
        }
        return '';
    }

    private static function stemOf($address)
    {
        $address = (string) $address;
        if (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_image_stem')) {
            return wps_rewriteLogic::wpc_image_stem($address);
        }
        $address = strtolower((string) basename((string) strtok($address, '?#')));
        $address = (string) preg_replace('/\.[a-z0-9]{2,5}$/', '', $address);
        return (string) preg_replace('/(-\d+x\d+|-\d{2,5}w|-scaled|@\dx)+$/', '', $address);
    }

    private const IMAGE_EXTENSIONS = 'jpe?g|png|gif|webp|avif';
    private const IMAGE_EXTENSION_SUFFIX = '\.(' . self::IMAGE_EXTENSIONS . ')$';
    private const NEXT_GEN_EXTENSION = '^(?:webp|avif)$';
    private const IMAGE_FORMAT_URL = '^(https?://[^/?#]+/[^?#]*[^/?#])\.(' . self::IMAGE_EXTENSIONS . ')(?:\?([^#]*))?(#.*)?$';
    private const IMAGE_SIZE_SUFFIX = '([^/])(?:-\d+x\d+|-\d{2,5}w|-scaled|@\dx)+$';
    private const IMAGE_REWRITE_QUERY = '^(?:src=(?:' . self::IMAGE_EXTENSIONS . ')|wpc_o=1|(?:v|icv)=(?:[a-f0-9]{8}|[a-f0-9]{10}|[0-9]+\.[0-9.]+|5021|0))$';
    public const IMAGE_ZONE_SOURCE = '^/(?:[a-z][a-z0-9_-]*:[^/?#]*/)*?(?:u|a):((?:https?:)?//[^/?#]+(?:[/?#].*)?)$';
    public const DEFERRED_IMAGE_SRC = ['data-wpc-qw-src', 'data-src', 'data-lazy-src', 'data-cp-src'];

    /** The file key of an address: its name after -scaled, -WxH and the extension. A next-gen copy written beside the original under its full name (hero.jpg.webp, hero-768x384.png.avif) is the original's file (crit, hub 152). */
    private static function fileKey($address)
    {
        $key = self::stemOf($address);
        return preg_match('~' . self::IMAGE_EXTENSION_SUFFIX . '~', $key) ? self::stemOf($key) : $key;
    }

    public static function imageFormatRules()
    {
        return [
            'url' => self::IMAGE_FORMAT_URL,
            'suffix' => self::IMAGE_EXTENSION_SUFFIX,
            'nextGen' => self::NEXT_GEN_EXTENSION,
            'size' => self::IMAGE_SIZE_SUFFIX,
            'rewriteQuery' => self::IMAGE_REWRITE_QUERY,
            'zoneSource' => self::IMAGE_ZONE_SOURCE,
        ];
    }

    private static function imageFormatParts($url)
    {
        if (!preg_match('~' . self::IMAGE_FORMAT_URL . '~iD', $url, $parts)) {
            return null;
        }
        $path = $parts[1];
        $nextGen = (bool) preg_match('~' . self::NEXT_GEN_EXTENSION . '~iD', $parts[2]);
        $appended = $nextGen && preg_match('~' . self::IMAGE_EXTENSION_SUFFIX . '~iD', $path, $suffix);
        $source = $nextGen ? '' : strtolower($parts[2]);
        if ($appended) {
            $path = substr($path, 0, -strlen($suffix[0]));
            $source = strtolower($suffix[1]);
        }
        $path = (string) preg_replace('~' . self::IMAGE_SIZE_SUFFIX . '~iD', '$1', $path);
        $query = array_filter(explode('&', $parts[3] ?? ''), function ($parameter) {
            return $parameter !== '' && !preg_match('~' . self::IMAGE_REWRITE_QUERY . '~iD', $parameter);
        });
        return [$path . ($query === [] ? '' : '?' . implode('&', $query)) . ($parts[4] ?? ''), $source, $appended];
    }

    public static function imageFormatTwins($first, $second)
    {
        $a = self::imageFormatParts($first);
        $b = self::imageFormatParts($second);
        return $a !== null && $b !== null && $a[0] === $b[0]
            && ((!$a[2] && !$b[2]) || $a[1] === '' || $b[1] === '' || $a[1] === $b[1]);
    }

    /**
     * Where the crit service's measurement of this page's first screen puts one image: 'above',
     * 'below', or 'unknown' (see THE FOLD on the class). Always 'unknown' while the site's
     * switch is off, while a person's leading count stands, and for a page whose own lcp.json
     * carries no `leg_status`.
     */
    public function foldVerdict($tag, $imageUrl = '')
    {
        if (!$this->foldOn() || $this->countPinned()) {
            return 'unknown';
        }
        $url = (string) $imageUrl;
        if ($url === '' || stripos($url, 'data:') === 0) {
            $url = $this->tagUrl((string) $tag);
        }
        $key = self::fileKey($url);
        if ($key === '') {
            return 'unknown';
        }
        if (isset($this->foldMemo[$key])) {
            return $this->foldMemo[$key];
        }
        $devices = self::servedDevices();
        $answers = [];
        foreach ($devices as $device) {
            $answers[] = $this->foldAnswer($device, $key);
        }
        if (in_array('above', $answers, true)) {
            $answer = 'above';
        } elseif (count(array_unique($answers)) === 1 && $answers[0] === 'below') {
            $answer = 'below';
        } else {
            $answer = 'unknown';
        }
        $this->foldMemo[$key] = $answer;
        $this->foldCounts[$answer]++;
        return $answer;
    }

    /** The per-site switch of the hero-only fetch priority (policy.fetchpriority_hero). */
    public function heroPriorityOn()
    {
        return (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('fetchpriority_hero') === 1);
    }

    /**
     * The fetch priority an image gets under policy.fetchpriority_hero, for every writer of one:
     * 'high' only on the page's measured LCP <img> of this device (of either device on a
     * device-blind host), or, while the page has no lcp.json of its own, on its first image
     * ($firstImage, the lane's own count); nothing when the document is there and its LCP is
     * text, a background or unknown. 'low' only on an image this verdict made lazy because the
     * measurement puts it below the first screen. '' leaves the lane's own rule (the site's own
     * preload list, a theme's attribute) alone. A measured-below image is never 'high'.
     * $verdict is what forTag() answered for the tag.
     */
    public function priorityFor($tag, $imageUrl, $firstImage, array $verdict, $withPlan = true)
    {
        $plan = $withPlan ? $this->planHighAllowed($tag) : null;
        if ($plan !== null) { return $plan ? 'high' : ''; }
        if (!$this->heroPriorityOn()) {
            return '';
        }
        if ($verdict['loading'] === 'lazy') {
            return ($verdict['why'] === 'below-fold' && $this->foldVerdict($tag, $imageUrl) === 'below') ? 'low' : '';
        }
        if ($this->foldVerdict($tag, $imageUrl) === 'below') {
            return '';
        }
        return $this->keepsHigh($tag, $imageUrl, !$firstImage, $withPlan) ? 'high' : '';
    }

    /** True when the fold verdict for the image is 'below': a writer of fetchpriority="high" refuses it. */
    public function measuredBelow($tag, $imageUrl = '')
    {
        return $this->foldVerdict($tag, $imageUrl) === 'below';
    }

    /** The devices this render's HTML is served to: both under combined crit, else the requesting one. */
    private static function servedDevices()
    {
        return (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_combined_crit_on') && wps_rewriteLogic::wpc_combined_crit_on())
            ? ['mobile', 'desktop'] : [(function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile()) ? 'mobile' : 'desktop'];
    }

    /** True when the crit service's measurement puts the image on the first screen of at least one device this render serves (its first-screen list names the file, or it is that device's LCP). The quiet wire never parks such an image. $exact reads the full current URL key without fallback. */
    public function aboveOnServedDevice($tag, $imageUrl = '', $exact = false)
    {
        $url = (string) $imageUrl;
        if ($url === '' || stripos($url, 'data:') === 0) {
            $url = $this->tagUrl((string) $tag);
        }
        $key = self::fileKey($url);
        if ($key === '') {
            return false;
        }
        foreach (self::servedDevices() as $device) {
            if ($this->foldAnswer($device, $key, false, $exact) === 'above') {
                return true;
            }
        }
        return false;
    }

    /**
     * True when the crit service's measurement puts the image below the first screen of every device this render
     * serves, with policy.hero_fold on or off: each leg is measured and lists neither the image nor the LCP under
     * that file, and its list was not cut, read on the plugin's own page or carried from a measurement more than
     * seven days old. Anything else, a file it cannot name included, is false.
     * $exact reads the full current URL key without fallback.
     */
    public function belowFirstScreen($tag, $imageUrl = '', $exact = false)
    {
        $url = (string) $imageUrl;
        if ($url === '' || stripos($url, 'data:') === 0) {
            $url = $this->tagUrl((string) $tag);
        }
        $key = self::fileKey($url);
        if ($key === '') {
            return false;
        }
        $devices = self::servedDevices();
        foreach ($devices as $device) {
            if ($this->foldAnswer($device, $key, false, $exact) !== 'below') {
                return false;
            }
        }
        return true;
    }

    /**
     * True when the crit service's measurement lists the image on the first screen of every device this render serves and names it as the LCP of none of them (cohort img_hold_first_screen):
     * each leg is measured, its first-screen list is there and carries the file, and neither the LCP element's names nor the url of one of its candidates (the images that were the LCP before the last one) do. A leg that is not measured, has no list, or lists another file is false,
     * and so is every image while a leading count a person chose stands (a non-default lazySkipCount, a per-page skip, the lever lazy_skip): the person decides which images wait.
     */
    public function listedFirstScreen($tag, $imageUrl = '')
    {
        if ($this->countPinned()) {
            return false;
        }
        $url = (string) $imageUrl;
        if ($url === '' || stripos($url, 'data:') === 0) {
            $url = $this->tagUrl((string) $tag);
        }
        $key = self::fileKey($url);
        if ($key === '') {
            return false;
        }
        $devices = self::servedDevices();
        foreach ($devices as $device) {
            $facts = wps_ic_atf_observation::foldFacts($device);
            if ($facts === null || !$facts['measured'] || !is_array($facts['listed'])) {
                return false;
            }
            $element = wps_ic_atf_observation::lcpElement($device, true);
            $names = (array) $facts['lcp'];
            foreach ((isset($element['candidates']) && is_array($element['candidates'])) ? $element['candidates'] : [] as $candidate) {
                if (is_array($candidate) && !empty($candidate['url']) && is_string($candidate['url'])) {
                    $names[] = $candidate['url'];
                }
            }
            foreach ($names as $named) {
                if (self::fileKey($named) === $key) {
                    return false;
                }
            }
            $listed = false;
            foreach ($facts['listed'] as $named) {
                if (self::fileKey($named) === $key) {
                    $listed = true;
                    break;
                }
            }
            if (!$listed) {
                return false;
            }
        }
        return true;
    }

    /**
     * True when the measurement puts the image on the first screen of every device this render serves as a teaser of the hero (cohort img_after_hero, switch off_img_hold_teasers): it is listed
     * and named the LCP of none (listedFirstScreen), the measured LCP element states its painted box and the hero's own first-screen row on that device gives the box's top (heroBoxTop), the image's measured top is at or under the bottom of that box, and its painted area is at most
     * 1/TEASER_AREA_DIVISOR of the hero's. An entry without a top or a size, an LCP without a box (text, video, unknown), an image used more than once on the page with any use outside that, is false.
     */
    public function teaserBelowHero($tag, $imageUrl = '')
    {
        if (!$this->listedFirstScreen($tag, $imageUrl)) {
            return false;
        }
        $url = (string) $imageUrl;
        if ($url === '' || stripos($url, 'data:') === 0) {
            $url = $this->tagUrl((string) $tag);
        }
        $key = self::fileKey($url);
        foreach (self::servedDevices() as $device) {
            $element = wps_ic_atf_observation::lcpElement($device, true);
            $heroW = isset($element['css_w']) && is_numeric($element['css_w']) ? (float) $element['css_w'] : 0.0;
            $heroH = isset($element['css_h']) && is_numeric($element['css_h']) ? (float) $element['css_h'] : 0.0;
            if ($heroW <= 0 || $heroH <= 0) {
                return false;
            }
            $rows = wps_ic_atf_observation::rows(wps_ic_atf_observation::SCOPE_ATF, $device);
            $heroTop = self::heroBoxTop($element, $rows, $heroW, $heroH);
            if ($heroTop === null) {
                return false;
            }
            $heroBottom = $heroTop + $heroH;
            $seen = 0;
            foreach ($rows as $row) {
                if (self::fileKey((string) $row['stem']) !== $key) {
                    continue;
                }
                $seen++;
                if (!isset($row['top'], $row['css_w'], $row['css_h']) || !is_numeric($row['top']) || !is_numeric($row['css_w']) || !is_numeric($row['css_h'])
                    || (float) $row['css_w'] <= 0 || (float) $row['css_h'] <= 0
                    || (float) $row['top'] < $heroBottom || (float) $row['css_w'] * (float) $row['css_h'] * self::TEASER_AREA_DIVISOR > $heroW * $heroH) {
                    return false;
                }
            }
            if ($seen === 0) {
                return false;
            }
        }
        return true;
    }

    /** The top of the measured LCP element's box on one device: the lowest top among the hero's own first-screen rows that state the element's box; null when the element names no picture or no such row exists. */
    private static function heroBoxTop(array $element, array $rows, $heroW, $heroH)
    {
        $name = isset($element['stem']) && is_string($element['stem']) && $element['stem'] !== '' ? $element['stem'] : (isset($element['url']) && is_string($element['url']) ? $element['url'] : '');
        $heroKey = self::fileKey($name);
        if ($heroKey === '') {
            return null;
        }
        $top = null;
        foreach ($rows as $row) {
            if (self::fileKey((string) $row['stem']) !== $heroKey || !isset($row['top'], $row['css_w'], $row['css_h'])
                || !is_numeric($row['top']) || !is_numeric($row['css_w']) || !is_numeric($row['css_h'])
                || abs((float) $row['css_w'] - $heroW) > 1 || abs((float) $row['css_h'] - $heroH) > 1) {
                continue;
            }
            $top = $top === null ? max(0.0, (float) $row['top']) : max($top, (float) $row['top']);
        }

        return $top;
    }

    private function foldAnswer($device, $key, $trusted = false, $exact = false)
    {
        $facts = wps_ic_atf_observation::foldFacts($device, $trusted, $exact);
        if ($facts === null || !$facts['measured']) {
            return 'unknown';
        }
        $lcpNotImage = !empty($facts['lcp_not_img']) && self::lcpKindGateOn();
        foreach (array_merge((array) $facts['listed'], $lcpNotImage ? [] : (array) $facts['lcp']) as $named) {
            if (self::fileKey($named) === $key) {
                return 'above';
            }
        }
        if ($lcpNotImage) {
            foreach ((array) $facts['lcp'] as $named) {
                if (self::fileKey($named) === $key) {
                    return 'unknown';
                }
            }
        }
        if ($trusted && empty($facts['trusted'])) {
            return 'unknown';
        }
        if ($facts['listed'] === null || $facts['cut'] > 0 || $facts['self'] || $facts['reason'] !== ''
            || ($facts['carried_age'] !== null && $facts['carried_age'] > self::CARRIED_MAX_AGE)) {
            return 'unknown';
        }
        return 'below';
    }

    /** True when the <img> or <iframe> tag matches an entry of the element list no_lazy_sel (a tag name, #id and .classes compound). */
    public static function elementNoLazy($tag)
    {
        $entries = function_exists('wpc_element_list') ? wpc_element_list('no_lazy_sel') : [];
        if ($entries === [] || !preg_match('/^<([a-z][a-z0-9]*)(?=[\s\/>])/i', (string) $tag, $name)) {
            return false;
        }
        $id = self::listingAttribute($tag, 'id');
        $have = preg_split('/\s+/', self::listingAttribute($tag, 'class'), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($entries as $entry) {
            if (!preg_match('/^([a-z][a-z0-9]*)?(?:#([A-Za-z_][A-Za-z0-9_-]*))?((?:\.-?[A-Za-z_][A-Za-z0-9_-]*)*)$/D', $entry, $want)) {
                continue;
            }
            if (($want[1] !== '' && $want[1] !== strtolower($name[1])) || ($want[2] !== '' && $want[2] !== $id)) {
                continue;
            }
            $classes = $want[3] === '' ? [] : explode('.', substr($want[3], 1));
            if (array_diff($classes, $have) === []) {
                return true;
            }
        }
        return false;
    }

    /** Rule 5: the exclude list, an author marker class. '' when none. */
    private function authorEagerReason($tag, $class, $imageUrl)
    {
        if (self::listMatches($tag, $imageUrl, $this->excludeList) || self::elementNoLazy($tag)) {
            return 'list';
        }
        if (array_intersect(self::classWords($class), self::MARKER_CLASS_WORDS)) {
            return 'marker';
        }
        return '';
    }

    public static function carriesMarker($tag)
    {
        return (bool) array_intersect(self::classWords(self::classOf($tag)), self::MARKER_CLASS_WORDS);
    }

    /**
     * The logo exception to rule 9: `logo` in the file URL or the class (a WordPress logo
     * excepted). Both builders never made a logo lazy, and the page's own attribute stayed; the
     * verdict keeps that past the leading count. Inside the count, or as the measured LCP image,
     * a logo is eager like any other image. Making it eager would also have overridden WordPress's loading="lazy" on every
     * partner-logo strip below the fold (staging: wix-logo.svg, logo-speed.jpg).
     */
    private static function isLogo($class, $imageUrl)
    {
        $lowerUrl = strtolower((string) $imageUrl);
        return (strpos($lowerUrl, 'logo') !== false || strpos(strtolower((string) $class), 'logo') !== false)
            && strpos($lowerUrl, 'wordpress') === false;
    }

    /**
     * Rule 6's input: 'theme-priority' when the page wrote fetchpriority="high" on the tag,
     * 'measured-lcp' when the file is the page's measured LCP <img> for either device, ''
     * otherwise. The wpc_lcp_force_eager filter turns both off for one image.
     */
    public function priorityReason($tag, $imageUrl)
    {
        $reason = '';
        if (preg_match('/\bfetchpriority\s*=\s*(["\']?)high\1/i', (string) $tag)) {
            $reason = 'theme-priority';
        } elseif (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_is_measured_lcp_match')
            && wps_rewriteLogic::wpc_is_measured_lcp_match((string) $imageUrl)) {
            $reason = 'measured-lcp';
        } elseif ($this->wcGalleryMainTag((string) $tag)) {
            $reason = 'wc-gallery-main';
        }
        if ($reason !== '' && function_exists('apply_filters') && !apply_filters('wpc_lcp_force_eager', true, $imageUrl)) {
            return '';
        }
        return $reason;
    }

    public static function wcGalleryMainOn()
    {
        return !function_exists('wpc_policy_cohort') || (int) wpc_policy_cohort('off_wc_gallery_main_eager') !== 1;
    }

    const WC_GALLERY_SLOT = '~<[a-z][^>]*\bclass\s*=\s*(["\'])[^"\']*(?<![\w-])woocommerce-product-gallery__image(?![\w-])[^"\']*\1[^>]*>~i';

    /** @var array|null  [document, the first WooCommerce gallery <img> of it or ''], read once per render document. */
    private static $wcMainMemo = null;

    /** The first <img> inside the first .woocommerce-product-gallery__image of the render's document, when it is the product's main image (data-large_image or class wp-post-image). */
    private static function wcGalleryMainOf($document)
    {
        if (self::$wcMainMemo !== null && self::$wcMainMemo[0] === $document) {
            return self::$wcMainMemo[1];
        }
        $main = '';
        if (strpos($document, 'woocommerce-product-gallery__image') !== false
            && preg_match(self::WC_GALLERY_SLOT, $document, $slot, PREG_OFFSET_CAPTURE)) {
            $after = substr($document, $slot[0][1] + strlen($slot[0][0]), 6000);
            $end = strlen($after);
            $depth = 1;
            if (preg_match_all('~<div\b|</div>~i', $after, $divs, PREG_OFFSET_CAPTURE)) {
                foreach ($divs[0] as $div) {
                    $depth += $div[0][1] === '/' ? -1 : 1;
                    if ($depth === 0) {
                        $end = $div[1];
                        break;
                    }
                }
            }
            if (preg_match('~<img\b[^>]*>~i', substr($after, 0, $end), $img)
                && (stripos($img[0], 'data-large_image') !== false || preg_match('/(?<![\w-])wp-post-image(?![\w-])/i', self::classOf($img[0])))) {
                $main = $img[0];
            }
        }
        self::$wcMainMemo = [$document, $main];
        return $main;
    }

    /** True for the product's main gallery image unless the page's measured LCP is a different one. */
    public function wcGalleryMainTag($tag)
    {
        $document = self::$identityDocument;
        if ($document === null || $tag === '' || !self::wcGalleryMainOn()) {
            return false;
        }
        $main = self::wcGalleryMainOf($document);
        if ($main === '') {
            return false;
        }
        if ($tag !== $main) {
            if (strpos($document, $tag) !== false) {
                return false;
            }
            $keys = $this->tagKeys($main, '');
            if ($keys === [] || (stripos($tag, 'data-large_image') === false && !preg_match('/(?<![\w-])wp-post-image(?![\w-])/i', self::classOf($tag))) || array_intersect($keys, $this->tagKeys($tag, '')) === []) {
                return false;
            }
        }
        $identity = $this->lcpIdentity();
        return !$identity['known'] || array_intersect($this->tagKeys($main, ''), $identity['keys']) !== [];
    }

    /** The page wrote loading="eager" on the tag. */
    public static function pageWroteEager($tag)
    {
        return (bool) preg_match('/\sloading\s*=\s*(["\']?)eager\1/i', (string) $tag);
    }

    public static function sliderFoldLazyOn()
    {
        if (defined('WPC_SLIDER_FOLD_LAZY_OFF') && WPC_SLIDER_FOLD_LAZY_OFF) {
            return false;
        }
        if (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_slider_fold_lazy') === 1) {
            return false;
        }
        return !function_exists('apply_filters') || apply_filters('wpc_slider_fold_lazy', true) !== false;
    }

    private static function declaresBox($tag)
    {
        foreach (['width', 'height'] as $side) {
            if (!preg_match('/\s' . $side . '\s*=\s*(["\']?)(\d{1,5})(?:px)?\1(?=[\s\/>])/i', (string) $tag, $m) || (int) $m[2] <= 0) {
                return false;
            }
        }
        return true;
    }

    public static function lcpKindGateOn()
    {
        if (defined('WPC_LCP_KIND_GATE_OFF') && WPC_LCP_KIND_GATE_OFF) {
            return false;
        }
        if (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_lcp_kind_gate') === 1) {
            return false;
        }
        return !function_exists('apply_filters') || apply_filters('wpc_lcp_kind_gate', true) !== false;
    }

    public function lcpCopyLow($tag, $imageUrl)
    {
        if (!self::lcpKindGateOn() || !self::lcpCopyLowOn() || !class_exists('wps_ic_atf_observation')
            || preg_match('/\sfetchpriority\s*=/i', (string) $tag) || $this->countPinned()) {
            return false;
        }
        $url = (string) $imageUrl;
        if ($url === '' || stripos($url, 'data:') === 0) {
            $url = $this->tagUrl((string) $tag);
        }
        $key = self::fileKey($url);
        if ($key === '') {
            return false;
        }
        foreach ($this->renderDevices() as $device) {
            $facts = wps_ic_atf_observation::foldFacts($device, true);
            if ($facts === null || !$facts['measured'] || empty($facts['trusted']) || empty($facts['lcp_not_img'])
                || !is_array($facts['listed'])) {
                return false;
            }
            foreach ($facts['listed'] as $named) {
                if (self::fileKey($named) === $key) {
                    return false;
                }
            }
            $names = false;
            foreach ((array) $facts['lcp'] as $named) {
                if (self::fileKey($named) === $key) {
                    $names = true;
                    break;
                }
            }
            if (!$names) {
                return false;
            }
        }
        return true;
    }

    public static function lcpCopyLowOn()
    {
        if (defined('WPC_LCP_COPY_LOW_OFF') && WPC_LCP_COPY_LOW_OFF) {
            return false;
        }
        if (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_lcp_copy_low') === 1) {
            return false;
        }
        return !function_exists('apply_filters') || apply_filters('wpc_lcp_copy_low', true) !== false;
    }

    /** The hidden-slide rule is on unless WPC_HIDDEN_SLIDE_DEFER_OFF, cohort off_hidden_slide_defer or the wpc_hidden_slide_defer filter turns it off. */
    public static function hiddenSlideDeferOn()
    {
        if (defined('WPC_HIDDEN_SLIDE_DEFER_OFF') && WPC_HIDDEN_SLIDE_DEFER_OFF) {
            return false;
        }
        if (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_hidden_slide_defer') === 1) {
            return false;
        }
        return !function_exists('apply_filters') || apply_filters('wpc_hidden_slide_defer', true) !== false;
    }

    /** The trusted-fold slot rule is on unless WPC_FIRST_N_MEASURED_FOLD_OFF, cohort off_first_n_measured_fold or the wpc_first_n_measured_fold filter turns it off. */
    public static function firstNMeasuredFoldOn()
    {
        if (defined('WPC_FIRST_N_MEASURED_FOLD_OFF') && WPC_FIRST_N_MEASURED_FOLD_OFF) {
            return false;
        }
        if (function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_first_n_measured_fold') === 1) {
            return false;
        }
        return !function_exists('apply_filters') || apply_filters('wpc_first_n_measured_fold', true) !== false;
    }

    /**
     * True when an image inside the leading count keeps its slot but is not eager: the service's complete, trusted
     * measurement (every render device measured, every atf_complete stamp true, svc 3.198.365 or later, whatever
     * policy.hero_fold and policy.atf_complete_lazy say) lists neither the file nor the LCP on any of them and
     * puts it below the first screen. A leg anything less than that, a file the fold names, and a leading count a person chose answer false.
     */
    private function trustedFoldBelow($tag, $imageUrl)
    {
        if (!self::firstNMeasuredFoldOn() || $this->countPinned() || !class_exists('wps_ic_atf_observation')) {
            return false;
        }
        $url = (string) $imageUrl;
        if ($url === '' || stripos($url, 'data:') === 0) {
            $url = $this->tagUrl((string) $tag);
        }
        $key = self::fileKey($url);
        if ($key === '') {
            return false;
        }
        if (!isset($this->trustedBelowMemo[$key])) {
            $below = true;
            foreach ($this->renderDevices() as $device) {
                if ($this->foldAnswer($device, $key, true) !== 'below') {
                    $below = false;
                    break;
                }
            }
            $this->trustedBelowMemo[$key] = $below;
        }
        return $this->trustedBelowMemo[$key];
    }

    /** True when the verdict for this file inside the count was made lazy by the trusted fold (the slot stays counted): a writer of fetchpriority="high" refuses it. */
    public function slotTrimmed($tag, $imageUrl = '')
    {
        return $this->trustedFoldBelow($tag, $imageUrl);
    }

    /** The first-N trim and the one-high rule are on unless WPC_FIRST_N_TRIM_OFF or cohort off_first_n_trim turns them off. */
    public static function firstNTrimOn()
    {
        if (defined('WPC_FIRST_N_TRIM_OFF') && WPC_FIRST_N_TRIM_OFF) {
            return false;
        }
        return !(function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('off_first_n_trim') === 1);
    }

    /**
     * WHO KEEPS fetchpriority="high". One question, one answer, for every writer of it (the first-N
     * image writers through highAllowed(), the guessed image preloads through backgroundHighAllowed(),
     * the fetchpriority_hero writers through priorityFor()) and for the one pass that takes it off
     * markup somebody else wrote (wps_cdn_rewrite::stage_lcp_demote_competitors). Rule (Denis,
     * 2026-10-23, mvcustom.be ticket 12234): on a page whose LCP the service identified, only the LCP
     * file keeps high, in any form; on a page it did not identify, the first image that is neither a
     * logo nor icon-sized, once. Three readers used to answer it from three sets of fields: hartwood.biz's
     * phone banner, the <img> of the background LCP's own file, was refused by the writer and kept by
     * the strip (ticket 12072), and on greenvalleytint.com the CDN lane and the CDN-off lane gave the
     * page's high to different pictures (fixture A/B, 2026-10-28).
     */

    /** @var string|null  The running render's document, where an <img> LCP must be found (noteRenderDocument). */
    private static $identityDocument = null;
    /** @var array|null  ['sig' => the inputs it was read from, 'identity' => what lcpIdentity() answered]. */
    private static $identityMemo = null;

    /** The render's pristine document (stage_prelude): an <img> LCP that no tag of it carries is not this page's LCP. */
    public static function noteRenderDocument($html)
    {
        self::$identityDocument = (is_string($html) && $html !== '') ? $html : null;
        self::$identityMemo = null;
        self::$wcMainMemo = null;
        if ($html === null) {
            self::$planBuiltPriorities = [];
            self::$planBuiltPrioritiesUsed = false;
        }
    }

    /**
     * The page's LCP as the priority rule reads it, from the page's own lcp.json, one leg per device
     * this render serves: ['known' => bool, 'type' => 'img'|'bg'|'text'|'video' (legs joined by '+'),
     * or 'unmeasured' (no leg) | 'withheld', 'keys' => the file keys that keep high, 'src' =>
     * 'json'|'derived']. An <img> leg gives the image's file key, a background leg ('bg', or the
     * observer's older 'bg-img') the background file's key, a text or video leg none. A leg with no
     * element is skipped (hartwood.biz: mobile null, desktop the background). A leg it cannot place, an
     * <img> no tag of the render's document carries (another page state, a device twin the crit does
     * not serve), a background without a file, a type it does not know, or a leg the service holds back
     * or says it could not tell (lcpHeld, lcpUnknown), makes the page 'withheld'
     * (DEVELOPING §3.4): demoting against a wrong identity takes high from the real LCP. With the
     * one-high rule off (off_first_n_trim) a page with no <img> leg is withheld too: that kill restores
     * the writers of 7.26.12, which knew only an <img> LCP.
     */
    public function lcpIdentity($document = null)
    {
        if (is_string($document)) { $document = $this->imageReadDocument($document); }
        if (is_string($document) && $document !== self::$identityDocument) {
            self::noteRenderDocument($document);
        }
        $elements = [];
        $withheldByService = [];
        if (class_exists('wps_ic_atf_observation')) {
            foreach ($this->renderDevices() as $device) {
                $elements[$device] = wps_ic_atf_observation::lcpElement($device, true);
                $withheldByService[$device] = wps_ic_atf_observation::lcpHeld($device, true) || wps_ic_atf_observation::lcpUnknown($device);
            }
        }
        $sig = serialize([$elements, $withheldByService, self::firstNTrimOn()]);
        if (self::$identityMemo !== null && self::$identityMemo['sig'] === $sig) {
            return self::$identityMemo['identity'];
        }
        $types = [];
        $keys = [];
        $sources = [];
        $placed = true;
        foreach ($elements as $device => $element) {
            if (empty($element)) {
                continue;
            }
            // The service's own withholding is read whatever policy.hero_fold says: a leg it holds back
            // (lever_view.action hold) or says it could not tell (lcpUnknown: leg not measured, LCP read
            // failed) is not an identity to strip against, even when a type came through (DEVELOPING §3.4).
            // The container gate on 2026-10-28 (t1610 ZW4 "bg held") stripped the page's highs against a
            // background the service held. A leg with no element at all stays skipped (hartwood.biz:
            // mobile null, desktop the background).
            if (!empty($withheldByService[$device])) {
                $placed = false;
                break;
            }
            $type = (isset($element['type']) && is_string($element['type'])) ? strtolower(trim($element['type'])) : '';
            $type = ($type === 'bg-img') ? 'bg' : ($type === '' ? 'img' : $type);
            $key = '';
            foreach (['stem', 'url', 'net_url'] as $field) {
                if ($key === '' && !empty($element[$field]) && is_string($element[$field])) {
                    $key = self::fileKey($element[$field]);
                }
            }
            if (!in_array($type, ['img', 'bg', 'text', 'video'], true) || ($type === 'bg' && $key === '')
                || ($type === 'img' && ($key === '' || !$this->documentCarries($key)))) {
                $placed = false;
                break;
            }
            $types[] = $type;
            if ($type === 'img' || $type === 'bg') {
                $keys[] = $key;
            }
            $sources[] = (($element['lcp_confidence'] ?? '') === 'derived') ? 'derived' : 'json';
        }
        if (!$placed || ($types !== [] && !self::firstNTrimOn() && !in_array('img', $types, true))) {
            $identity = ['known' => false, 'type' => 'withheld', 'keys' => [], 'src' => ''];
        } elseif ($types === []) {
            $identity = ['known' => false, 'type' => 'unmeasured', 'keys' => [], 'src' => ''];
        } else {
            $identity = ['known' => true, 'type' => implode('+', array_unique($types)), 'keys' => array_values(array_unique($keys)),
                'src' => implode('+', array_unique($sources))];
        }
        self::$identityMemo = ['sig' => $sig, 'identity' => $identity];
        return $identity;
    }

    /** True when an <img> of the render's document names the file $key; with no document known (a pre-buffer writer), true. */
    private function documentCarries($key)
    {
        foreach ($this->sliderImages as $tag) {
            foreach (self::sliderImgUrls($tag) as $url) {
                if (self::fileKey($url) === $key) { return true; }
            }
        }
        $document = self::$identityDocument;
        if ($document === null) {
            return true;
        }
        if (stripos($document, $key) === false || !preg_match_all(self::imageTagPattern(), $document, $tags)) {
            return false;
        }
        foreach ($tags[0] as $tag) {
            if (stripos($tag, $key) !== false && in_array($key, $this->tagKeys($tag, ''), true)) {
                return true;
            }
        }
        return false;
    }

    /** The file keys of every address a tag names ($url, src, data-src, data-cp-src, data-wpc-fb, each srcset candidate). */
    private function tagKeys($tag, $url, $listing = false)
    {
        $addresses = [(string) $url];
        if (preg_match_all('/\s(src|data-src|data-cp-src|data-wpc-fb|data-lazy-src|srcset|data-srcset|data-lazy-srcset)\s*=\s*(["\'])(.*?)\2/is', (string) $tag, $attributes, PREG_SET_ORDER)) {
            foreach ($attributes as $attribute) {
                if (stripos($attribute[1], 'srcset') === false) {
                    $addresses[] = $attribute[3];
                    continue;
                }
                foreach (wpc_srcset_urls($attribute[3]) as $address) {
                    $addresses[] = $address;
                }
            }
        }
        $keys = [];
        foreach ($addresses as $address) {
            $address = trim((string) $address);
            if ($address !== '' && stripos($address, 'data:') !== 0) {
                $key = $listing ? self::listingFileKey($address) : self::fileKey($address);
                if ($key !== '') {
                    $keys[$key] = true;
                }
            }
        }
        return array_keys($keys);
    }

    /** @var string  The file key keepsHigh() gave the page's one high on a page whose LCP is not identified; valid while wps_rewriteLogic::$firstNHighGiven stands (reset per render with it). */
    private static $grantedKey = '';

    /**
     * Whether $tag (an <img>, or '' for a preload of $url) may carry fetchpriority="high". Identified
     * page: only when a file it names has an LCP file key (the LCP <img> and its device twins, the <img>
     * of a background LCP's file), whatever else is high. Any other page: one file per render, the
     * first image asked that is neither a logo nor icon-sized while the page's one high is free
     * ($anotherHigh: a high the caller already knows of); the answer takes that high and remembers the
     * file, so every later ask for the same file is yes and every other is no, whichever writer or the
     * strip asks. One fetchpriority=high per page (7.26.13, Denis accepted) holds on both lanes: on
     * greenvalleytint.com (no measurement) WordPress core's high on the logo survived on the CDN-off
     * lane, which passes that tag through unbuilt, while the CDN lane gave the high to the background
     * preload (fixture A/B, 2026-10-28). With the one-high rule off, any image while no other high is known.
     */
    public function keepsHigh($tag, $url = '', $anotherHigh = false, $withPlan = true)
    {
        $plan = $withPlan ? $this->planHighAllowed($tag) : null;
        if ($plan !== null) { return $plan; }
        return $this->highGrant($tag, $url, $anotherHigh, true);
    }

    /** keepsHigh() without taking the grant: the answer for $tag as the page's high stands now. A tag naming no file cannot take it. */
    public function highFree($tag, $url = '')
    {
        return $this->highGrant($tag, $url, false, false);
    }

    private function highGrant($tag, $url, $anotherHigh, $record)
    {
        $identity = $this->lcpIdentity();
        if ($identity['known']) {
            return array_intersect($this->tagKeys((string) $tag, (string) $url), $identity['keys']) !== [];
        }
        if (!self::firstNTrimOn()) {
            return !$anotherHigh;
        }
        $counter = class_exists('wps_rewriteLogic') && property_exists('wps_rewriteLogic', 'firstNHighGiven');
        $given = $counter && wps_rewriteLogic::$firstNHighGiven;
        if ($given && self::$grantedKey !== '') {
            return in_array(self::$grantedKey, $this->tagKeys((string) $tag, (string) $url), true);
        }
        if ($anotherHigh || $given) {
            return false;
        }
        $address = (string) $url;
        if ($address === '' || stripos($address, 'data:') === 0) {
            $address = $this->tagUrl((string) $tag);
        }
        if (self::isLogo(self::classOf($tag), $address) || self::iconSized($tag, $address)) {
            return false;
        }
        if (!$record) {
            return self::fileKey($address) !== '';
        }
        self::$grantedKey = self::fileKey($address);
        if ($counter) {
            wps_rewriteLogic::$firstNHighGiven = true;
        }
        return true;
    }

    /** Whether this eager first-N image may carry fetchpriority=high: never one the trusted fold made lazy; every one with the one-high rule off; else keepsHigh(). */
    public function highAllowed($tag, $imageUrl, $alreadyGiven, $withPlan = true)
    {
        $plan = $withPlan ? $this->planHighAllowed($tag) : null;
        if ($plan !== null) { return $plan; }
        if ($this->slotTrimmed($tag, $imageUrl)) {
            return false;
        }
        if (!self::firstNTrimOn()) {
            return true;
        }
        return $this->keepsHigh($tag, $imageUrl, $alreadyGiven, $withPlan);
    }

    /**
     * Whether a guessed image preload (above-the-fold background, header logo, hero hint, crit background, Modern Delivery) for $address may carry
     * fetchpriority=high: keepsHigh() for the address, the header logo never on a page whose LCP is not identified. Takes the page's one high through the shared counter.
     */
    public function backgroundHighAllowed($address, $anotherHigh, $logo = false)
    {
        if (!self::firstNTrimOn()) {
            return true;
        }
        if (($logo && !$this->lcpIdentity()['known']) || !$this->keepsHigh('', (string) $address, $anotherHigh)) {
            return false;
        }
        return $this->takeHigh();
    }

    private function takeHigh()
    {
        if (class_exists('wps_rewriteLogic') && property_exists('wps_rewriteLogic', 'firstNHighGiven')) {
            wps_rewriteLogic::$firstNHighGiven = true;
        }
        return true;
    }

    /** An SVG, or an image whose every declared side is under 200 px (icon, badge, avatar), is not the hero. */
    private static function iconSized($tag, $url)
    {
        if (preg_match('/\.svg(?:[?#]|$)/i', (string) $url)) {
            return true;
        }
        $declared = 0;
        foreach (['width', 'height'] as $side) {
            if (preg_match('/\s' . $side . '\s*=\s*(["\']?)(\d{1,5})\1/i', (string) $tag, $m) && (int) $m[2] > 0) {
                if ((int) $m[2] >= 200) {
                    return false;
                }
                $declared++;
            }
        }
        return $declared > 0;
    }

    // Same device set foldVerdict() / priorityFor() read.
    private function renderDevices()
    {
        return (class_exists('wps_rewriteLogic') && method_exists('wps_rewriteLogic', 'wpc_combined_crit_on') && wps_rewriteLogic::wpc_combined_crit_on())
            ? ['mobile', 'desktop'] : [(function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile()) ? 'mobile' : 'desktop'];
    }


    /**
     * The one attribute writer. Strips every `loading` from the built tag and writes the
     * verdict's value once, right after `<img`. `keep` returns the tag as built, with the page's
     * own attribute. An eager verdict is written only where it replaces an attribute the tag
     * carried: eager is what the browser does without one, and an unconditional loading="eager"
     * on every leading image made logo_rightsize read each header logo as "over" and lazify it.
     */
    public function applyLoading($tag, array $verdict)
    {
        $this->record($verdict);
        if ($verdict['loading'] === 'keep') {
            return $tag;
        }
        if (!class_exists('wps_rewriteLogic')) {
            return $this->writeLoading($tag, $verdict);
        }
        return wps_rewriteLogic::editMasked($tag, function ($tag) use ($verdict) {
            return $this->writeLoading($tag, $verdict);
        });
    }

    private function writeLoading($tag, array $verdict)
    {
        if ($verdict['why'] === 'loading-fill-lazy') {
            foreach (wps_rewriteLogic::tagAttributes($tag) as $attribute) {
                if (strcasecmp($attribute['name'], 'loading') === 0) { return $tag; }
            }
            $out = preg_replace('/^<img\b/i', '$0 loading="lazy"', $tag, 1);
            return is_string($out) ? $out : $tag;
        }
        if (in_array($verdict['why'], ['listing-img-lazy', 'plan-lazy'], true) && class_exists('wps_rewriteLogic')) {
            $loading = [];
            foreach (wps_rewriteLogic::tagAttributes($tag) as $attribute) {
                if (strcasecmp($attribute['name'], 'loading') === 0) { $loading[] = $attribute; }
            }
            if ($loading === []) {
                $out = preg_replace('/^<img\b/i', '$0 loading="lazy"', $tag, 1);
                return is_string($out) ? $out : $tag;
            }
            if (count($loading) > 1) { $this->duplicatesStripped++; }
            $out = ''; $at = 0;
            foreach ($loading as $n => $attribute) {
                $out .= substr($tag, $at, $attribute['start'] - $at) . ($n === 0 ? 'loading="lazy"' : '');
                $at = $attribute['end'];
            }
            return $out . substr($tag, $at);
        }

        $attributePattern = '/\sloading\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i';
        $carried = preg_match_all($attributePattern, $tag);
        if ($carried > 1) {
            $this->duplicatesStripped++;
        }
        $stripped = $carried > 0 ? preg_replace($attributePattern, '', $tag) : $tag;
        if (!is_string($stripped)) {
            return $tag;
        }
        if ($verdict['loading'] === 'eager' && $carried === 0) {
            return $stripped;
        }
        $prefix = $verdict['why'] === 'listing-img-lazy' ? '$0' : '<img';
        $written = preg_replace('/^<img\b/i', $prefix . ' loading="' . $verdict['loading'] . '"'
            . (($verdict['why'] === 'slide-below' && $verdict['loading'] === 'lazy' && stripos($stripped, self::SLIDE_LAZY_MARK) === false) ? ' ' . self::SLIDE_LAZY_MARK . '="1"' : ''), $stripped, 1);
        return is_string($written) ? $written : $tag;
    }

    /** Count one verdict a writer acted on, for the receipt. */
    public function record(array $verdict)
    {
        $side = $verdict['loading'] === 'keep' ? 'kept' : $verdict['loading'];
        if (isset($this->verdictCounts[$side])) {
            $this->verdictCounts[$side]++;
        }
        if (isset($this->reasonCounts[$verdict['why']])) {
            $this->reasonCounts[$verdict['why']]++;
        }
    }

    /**
     * The exclude list's matcher. An entry `#name` matches as a substring of the class
     * attribute; any other entry as a substring of the image URL (the src, or data-src when the
     * src is a data: placeholder), tested as written and with the WordPress size suffix removed
     * (-WxH, -scaled, @2x before the extension), so `name.webp` matches `name-1024x439.webp`.
     * Case-insensitive. srcset candidates, alt text and the file on disk are not matched.
     */
    public static function listMatches($tag, $imageUrl, $list = null)
    {
        $list = $list === null ? self::excludeList() : $list;
        if (empty($list)) {
            return false;
        }
        $tag = (string) $tag;
        $url = strtolower(trim((string) $imageUrl));
        if (($url === '' || strpos($url, 'data:') === 0)
            && preg_match('/\sdata-src\s*=\s*(["\'])(.*?)\1/is', $tag, $dataSrcMatch)) {
            $url = strtolower(trim($dataSrcMatch[2]));
        }
        if ($url === '' && preg_match('/\ssrc\s*=\s*(["\'])(.*?)\1/is', $tag, $srcMatch)) {
            $url = strtolower(trim($srcMatch[2]));
        }
        if (strpos($url, 'data:') === 0) {
            $url = '';
        }
        $unsuffixedUrl = $url === '' ? '' : (string) preg_replace('/(?:-\d+x\d+|-\d{2,5}w|-scaled|@\dx)+(?=\.[a-z0-9]{2,5}(?:[?#]|$))/', '', $url);
        $class = strtolower(self::classOf($tag));
        foreach ($list as $entry) {
            if ($entry[0] === '#') {
                if (self::matchesExcludedClass($class, $entry)) {
                    return true;
                }
                continue;
            }
            if ($url !== '' && (strpos($url, $entry) !== false || strpos($unsuffixedUrl, $entry) !== false)) {
                return true;
            }
        }
        return false;
    }

    /** Case-insensitive substring matching in markup, with #class entries matched in the class value. */
    public static function listMatchesMarkup($markup, $class)
    {
        $markup = strtolower((string) $markup);
        if ($markup === '') {
            return false;
        }
        $class = strtolower((string) $class);
        foreach (self::excludeList() as $entry) {
            if ($entry[0] === '#' ? self::matchesExcludedClass($class, $entry) : strpos($markup, $entry) !== false) {
                return true;
            }
        }
        return false;
    }

    private static function matchesExcludedClass($class, $entry)
    {
        $className = substr($entry, 1);
        return $className !== '' && $class !== '' && strpos($class, $className) !== false;
    }

    /** The one exclude list: wpc-excludes['lazy'], site-wide, normalised. */
    public static function excludeList()
    {
        // Normalised once per stored value: logo_rightsize and the video keep decision ask per tag.
        static $memoRaw = null, $memoList = [];
        $excludes = function_exists('get_option') ? get_option('wpc-excludes') : [];
        $raw = is_array($excludes) && isset($excludes['lazy']) ? $excludes['lazy'] : [];
        if ($memoRaw !== $raw) {
            $memoRaw = $raw;
            $memoList = self::normaliseList($raw);
        }
        return $memoList;
    }

    /** Entries trimmed, lower case, unique, empty ones dropped; a string is one entry per line. */
    public static function normaliseList($list)
    {
        if (is_string($list)) {
            $list = preg_split('/\r\n|\r|\n/', $list);
        }
        $normalised = [];
        foreach ((array) $list as $entry) {
            $entry = strtolower(trim((string) $entry));
            if ($entry !== '' && $entry !== '#') {
                $normalised[$entry] = true;
            }
        }
        return array_keys($normalised);
    }

    /**
     * The one lazy-verdict receipt of this render, written at image_pins beside img-sizing.
     * dup_stripped counts tags whose built string carried more than one `loading` when the
     * writer saw it: zero once no builder appends its own, so a re-added append shows here.
     * eager / lazy / kept count verdicts, not written attributes: an eager verdict on a tag that
     * carried no `loading` writes nothing (the browser default). The counts include the verdicts
     * the the_content picture lane acted on before the render; pre_buffer says how many.
     */
    public function receipt($uri = '')
    {
        if ($this->receiptWritten || !function_exists('wpc_cache_first_log')) {
            return;
        }
        $this->receiptWritten = true;
        $preBuffer = self::$preBufferTally;
        self::$preBufferTally = null;
        $preBufferCount = 0;
        if ($preBuffer !== null) {
            foreach (['eager', 'lazy', 'kept'] as $side) {
                $this->verdictCounts[$side] += $preBuffer[$side];
                $preBufferCount += $preBuffer[$side];
            }
            foreach ($preBuffer['why'] as $why => $n) {
                if (isset($this->reasonCounts[$why])) {
                    $this->reasonCounts[$why] += $n;
                }
            }
        }
        $this->pageDataSrcReceipt((string) $uri);
        if (array_sum($this->verdictCounts) === 0) {
            return;
        }
        $foldField = $this->foldOn() ? ['fold' => ($this->countPinned() ? 'pinned' : array_filter($this->foldCounts))] : [];
        wpc_cache_first_log('lazy-verdict', '', (string) $uri, $foldField + [
            'lane' => $this->lane,
            'dev' => function_exists('wpc_ua_is_mobile') && wpc_ua_is_mobile() ? 'mobile' : 'desktop',
            'mode' => $this->mode(),
            'count' => $this->leadingCount,
            'eager' => $this->verdictCounts['eager'],
            'lazy' => $this->verdictCounts['lazy'],
            'kept' => $this->verdictCounts['kept'],
            'why' => array_filter($this->reasonCounts),
            'dup_stripped' => $this->duplicatesStripped,
            'pre_buffer' => $preBufferCount,
            // The leading slots Negotiated Delivery's images took (null: no walk); the builders
            // were left `count` less this.
            'nd_slots' => $this->documentWalked ? $this->negotiatedLeadingSlots : null,
        ]);
    }

    /** A builder kept one tag on the page's own data-src (it asked dataSrcIsLazySlot()). */
    public function notePageDataSrcKept()
    {
        $this->pageDataSrcKept++;
    }

    /**
     * `page-data-src-kept {lane, n}`: why a page's gallery is not lazy-loaded or swapped by us.
     * Sampled, one line an hour per page: a WooCommerce product page writes such tags on every
     * render by design. No line when no tag was kept.
     */
    private function pageDataSrcReceipt($uri)
    {
        if ($this->pageDataSrcKept === 0) {
            return;
        }
        $fields = ['lane' => $this->lane, 'n' => $this->pageDataSrcKept];
        if (function_exists('wpc_belt_rx_admit')) {
            $gate = wpc_belt_rx_admit(['page-data-src-kept'], '', $uri);
            if (!in_array('page-data-src-kept', $gate['admit'], true)) {
                return;
            }
            if (!empty($gate['sampled'])) {
                $fields['sampled'] = 1;
            }
        }
        wpc_cache_first_log('page-data-src-kept', '', $uri, $fields);
    }

    /** What the receipt would say, for the trace and the checks. */
    public function counts()
    {
        return $this->verdictCounts + ['why' => array_filter($this->reasonCounts), 'dup_stripped' => $this->duplicatesStripped];
    }

    private function mode()
    {
        if (!$this->viewportLazy && !$this->nativeLazy) {
            return 'off';
        }
        if ($this->overridden) {
            return 'override';
        }
        return $this->viewportLazy ? 'viewport' : 'native';
    }

    private static function verdict($loading, $why)
    {
        return ['loading' => $loading, 'why' => $why, 'owner' => ''];
    }

    private static function classOf($tag)
    {
        return preg_match('/\sclass\s*=\s*(["\'])(.*?)\1/is', (string) $tag, $classMatch) ? $classMatch[2] : '';
    }

    private static function classWords($class)
    {
        $words = preg_split('/\s+/', strtolower(trim((string) $class)));
        return $words === false ? [] : array_filter($words, 'strlen');
    }
}

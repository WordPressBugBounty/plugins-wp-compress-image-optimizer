<?php

if (!defined('ABSPATH')) exit;

class WPC_Delivery_Resolver
{
    const TIER_CDN_EDGE = 0;
    const TIER_HTACCESS = 1;
    const TIER_PICTURE  = 2;
    const TIER_JPEG     = 3;

    /** Cached resolution state: ['sig'=>string,'verify'=>array,'at'=>int,'fails'=>int]. */
    const STATE_OPTION = 'wpc_delivery_state';
    /** Re-verify after this many seconds even if the signature is unchanged. */
    const VERIFY_TTL = 43200; // 12h
    /**
     * Demote-hysteresis: a proven clean-URL tier must not fall back to <picture> on a single
     * failed re-verify — those are usually transient (cold POP, loopback 502, probe timeout) and
     * the visitor never sees them. Keep serving the last verified-good tier through this many
     * CONSECUTIVE failures before demoting. Promote fast, demote slow.
     */
    const VERIFY_FAIL_GRACE = 3;
    // Cold-miss (no-200 = OTF rendition not warm yet) re-verify attempts before settling to picture.
    const VERIFY_COLD_GRACE = 6;
    /**
     * The plugin-update window purges the zone and re-warms it, so probes taken inside it measure
     * a half-empty edge, not this site's delivery. Written by the window's end handler; the
     * resolver stays off the wire until UPDATE_WINDOW_GRACE seconds past it.
     */
    const UPDATE_WINDOW_OPTION = 'wpc_update_window_until';
    const UPDATE_WINDOW_END_OPTION = 'wpc_update_window_ended';
    const UPDATE_WINDOW_GRACE = 300;

    /** The ONE user-facing control: 'auto' (best — AVIF→WebP→JPEG) | 'webp' | 'off'. Default auto. */
    const NEXTGEN_OPTION = 'wpc_nextgen';
    /** Advanced, optional: force a mechanism — 'auto' | 'picture' | 'htaccess' | 'cdn'. */
    const OVERRIDE_OPTION = 'wpc_delivery_override';
    /**
     * Byte-source opt-in — decouples "edge negotiates" from "CDN serves bytes". When '1' AND a
     * zone/CNAME exists but live-cdn is OFF, the resolver still promotes TIER_CDN_EDGE with
     * redirect_target='origin': the edge does only the per-Accept 302, the local origin serves
     * the bytes (no CDN bandwidth). Default off → inert (edge stays gated on cdn_on).
     */
    const EDGE_ORIGIN_OPTION = 'wpc_edge_origin_bytes';

    public static function tier_name($tier)
    {
        $n = [
            self::TIER_CDN_EDGE => 'cdn-edge',
            self::TIER_HTACCESS => 'htaccess',
            self::TIER_PICTURE  => 'picture',
            self::TIER_JPEG     => 'jpeg',
        ];
        return isset($n[$tier]) ? $n[$tier] : 'unknown';
    }

    /** The tier name the stored state and the applied fingerprint record; reads two options, no resolution, no I/O. */
    public static function stored_tier($state = null)
    {
        if (!is_array($state)) {
            $state = get_option(self::STATE_OPTION, []);
            if (!is_array($state)) $state = [];
        }
        $fingerprint = get_option('wpc_delivery_applied_fp', '');
        $tier = is_string($fingerprint) && preg_match('/^([0-3]):[01]:(?:off|webp|avif)(?::(?:plain|names))?$/D', $fingerprint, $match)
            ? self::tier_name((int) $match[1]) : 'unknown';
        if (isset($state['tier']) && is_int($state['tier']) && in_array($state['tier'], [0, 1, 2, 3], true)) {
            $tier = self::tier_name($state['tier']);
        }
        return $tier;
    }

    public static function stored_summary()
    {
        $state = get_option(self::STATE_OPTION, []);
        if (!is_array($state)) $state = [];
        $verify = isset($state['verify']) && is_array($state['verify']) ? $state['verify'] : [];
        $cdn = isset($verify['cdn']) && is_array($verify['cdn']) ? $verify['cdn'] : [];
        return [
            'tier' => self::stored_tier($state),
            'cdn_ok' => isset($cdn['ok']) && is_bool($cdn['ok']) ? $cdn['ok'] : null,
            'fails' => isset($state['fails']) ? max(0, (int) $state['fails']) : 0,
            'detail' => isset($cdn['detail']) && is_string($cdn['detail']) ? $cdn['detail'] : '',
            'checked' => isset($state['at']) ? max(0, (int) $state['at']) : 0,
            'reason' => isset($state['reason']) && is_string($state['reason']) ? $state['reason'] : '',
            'warnings' => isset($state['warnings']) && is_array($state['warnings']) ? array_values(array_filter($state['warnings'], 'is_string')) : [],
            'cf_unkeyed' => isset($state['cf_unkeyed']) && is_bool($state['cf_unkeyed']) ? $state['cf_unkeyed'] : null,
        ] + self::landed_counts();
    }

    /** @return array{landed:int|null, images:int|null} images whose local variants landed (the set the origin <picture> reads), out of the library's optimizable images */
    public static function landed_counts()
    {
        global $wpdb;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_var')) {
            return ['landed' => null, 'images' => null];
        }
        $mimes = function_exists('wpc_optimizable_mimes') ? array_values((array) wpc_optimizable_mimes()) : ['image/jpeg', 'image/png', 'image/gif'];
        if ($mimes === [] || !method_exists($wpdb, 'prepare')) {
            return ['landed' => null, 'images' => null];
        }
        $placeholders = implode(',', array_fill(0, count($mimes), '%s'));
        $images = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status <> 'trash' AND post_mime_type IN ($placeholders)", ...$mimes));
        $landed = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = 'ic_status' AND pm.meta_value = 'compressed' AND p.post_type = 'attachment' AND p.post_status <> 'trash' AND p.post_mime_type IN ($placeholders)", ...$mimes));
        return ['landed' => $landed === null ? null : (int) $landed, 'images' => $images === null ? null : (int) $images];
    }


    //  PURE CORE — no IO, no globals. The brain. Fully unit-testable.


    /**
     * Classify an image by its leading magic bytes. $head = raw bytes (>= 12 recommended).
     * @return 'avif'|'webp'|'jpeg'|'png'|'gif'|'unknown'
     */
    public static function classify_format($head)
    {
        if (!is_string($head) || $head === '') return 'unknown';
        $hex = strtoupper(bin2hex(substr($head, 0, 16)));
        if (strncmp($hex, 'FFD8FF', 6) === 0) return 'jpeg';
        if (strncmp($hex, '89504E47', 8) === 0) return 'png';
        if (strncmp($hex, '47494638', 8) === 0) return 'gif';                       // GIF8
        if (strncmp($hex, '52494646', 8) === 0 && strpos($hex, '57454250') !== false) return 'webp'; // RIFF…WEBP
        // ISO-BMFF: bytes 4..7 = 'ftyp', then a brand. AVIF brands: avif / avis / mif1 / msf1.
        if (strpos($hex, '66747970') !== false) {
            foreach (['61766966', '61766973', '6D696631', '6D736631'] as $brand) {
                if (strpos($hex, $brand) !== false) return 'avif';
            }
        }
        return 'unknown';
    }


    private static function verify_soft_degrade_ok($caps, $verify)
    {
        if (!self::edge_usable(is_array($caps) ? $caps : array())) return false;
        if (!is_array($caps) || (isset($caps['orch_native_accept_vary']) ? $caps['orch_native_accept_vary'] : null) !== true) return false;
        $v = (is_array($verify) && isset($verify['cdn'])) ? $verify['cdn'] : null;
        if (!is_array($v) || !array_key_exists('ok', $v) || $v['ok'] !== false) return false;
        $d = isset($v['detail']) ? (string) $v['detail'] : '';
        if ($d === '') return false;
        if (strpos($d, 'no-200') !== false || strpos($d, 'loop') !== false
            || strpos($d, 'error') !== false || strpos($d, 'pending') !== false) return false;


        return (strpos($d, 'got-png') !== false) || (strpos($d, 'got-jpeg') !== false) || (strpos($d, 'got-jpg') !== false);
    }

    /**
     * Does this probe's answer contradict the Accept it was sent with? The legacy probe advertises
     * no next-gen format, so webp/avif back from it is the edge replaying a cached object for every
     * Accept — an edge state (a zone mid-purge and re-warm after a plugin upgrade is the one that
     * bit us), not a statement about this site's negotiation. Such a verdict gets retried; it never
     * becomes a TTL-long negative.
     */
    public static function probe_contradicts_accept($probe_class, $format)
    {
        return $probe_class === 'legacy' && ($format === 'webp' || $format === 'avif');
    }

    public static function evaluate_cdn_probes($probes)
    {
        $out = ['ok' => false, 'classes' => [], 'vary' => false, 'detail' => '', 'pending_orch' => false, 'inconsistent' => false];
        $want = ['avif' => ['avif', 'webp', 'jpeg'], 'webp' => ['webp', 'jpeg'], 'legacy' => ['jpeg', 'png']];
        if (!is_array($probes)) { $out['detail'] = 'no-probes'; return $out; }
        foreach (['avif', 'webp', 'legacy'] as $pc) {
            if (isset($probes[$pc]['url']) && !self::cdn_probe_url_negotiable($probes[$pc]['url'])) return null;
        }
        if (isset($probes['legacy']['cf_cache']) && in_array($probes['legacy']['cf_cache'], ['hit', 'miss', 'expired', 'stale', 'updating', 'revalidated'], true)) {
            $out['cf_cached'] = true;
        }
        // Note the interim-AVIF signal (additive — does NOT change pass/fail). Lets the UI
        // distinguish "edge is generating AVIF in the background" from a genuine miss.
        foreach (['avif', 'webp', 'legacy'] as $pc) {
            if (isset($probes[$pc]['avif_source']) && strpos((string) $probes[$pc]['avif_source'], 'pending') !== false) {
                $out['pending_orch'] = true; break;
            }
        }


        $mode_b = false;
        foreach (['avif', 'webp', 'legacy'] as $pc) {
            if (!empty($probes[$pc]['natural_mode'])) { $mode_b = true; break; }
        }


        if (!$mode_b) {
            $is_neg_redirect = function ($p) {
                $c = is_array($p) ? (int) (isset($p['code']) ? $p['code'] : 0) : 0;
                return ($c >= 300 && $c < 400) && !empty($p['location']);
            };
            if ($is_neg_redirect(isset($probes['avif']) ? $probes['avif'] : null)
                && $is_neg_redirect(isset($probes['webp']) ? $probes['webp'] : null)) {
                $mode_b = true;
            }
        }
        if ($mode_b) {


            $want_b = ['avif' => ['avif', 'webp'], 'webp' => ['webp'], 'legacy' => ['jpeg', 'png']];
            foreach (['avif', 'webp', 'legacy'] as $cls) {
                $p = isset($probes[$cls]) ? $probes[$cls] : null;
                $code = is_array($p) ? (int) (isset($p['code']) ? $p['code'] : 0) : 0;
                // Accept a direct 200 (e.g. legacy .jpg served inline) OR a 3xx negotiate redirect.
                $ok_code = ($code === 200) || ($code >= 300 && $code < 400);
                if (!is_array($p) || !$ok_code) {
                    $out['classes'][$cls] = 'no-200-no-redirect';
                    $out['detail'] = $cls . ':no-200-no-redirect (302-negotiate)';
                    return $out;
                }
                // Reject a same-URL redirect (Location == request URL, sans query/fragment):
                // an edge that 302s a URL to itself loops the browser.
                if ($code >= 300 && $code < 400) {
                    $loc = isset($p['location']) ? preg_replace('/[?#].*$/', '', (string) $p['location']) : '';
                    $req = isset($p['url']) ? preg_replace('/[?#].*$/', '', (string) $p['url']) : '';
                    if ($loc !== '' && $req !== '' && $loc === $req) {
                        $out['detail'] = $cls . ':same-url-302-loop';
                        return $out;
                    }
                }
                $fmt = isset($p['fmt']) ? $p['fmt'] : 'unknown';
                $out['classes'][$cls] = $fmt;


                $allow = $want_b[$cls];
                if ($cls === 'webp' && isset($out['classes']['avif']) && $out['classes']['avif'] === 'avif') {
                    $allow = ['webp', 'jpeg'];
                }
                if (!in_array($fmt, $allow, true)) {
                    $out['detail'] = $cls . ':got-' . $fmt . ' (302-negotiate)';
                    $out['inconsistent'] = self::probe_contradicts_accept($cls, $fmt);
                    return $out;
                }
            }
            $rank_b = ['avif' => 3, 'webp' => 2, 'jpeg' => 1, 'png' => 1, 'unknown' => 0];
            if ((isset($rank_b[$out['classes']['avif']]) ? $rank_b[$out['classes']['avif']] : 0)
                < (isset($rank_b[$out['classes']['webp']]) ? $rank_b[$out['classes']['webp']] : 0)) {
                $out['detail'] = 'avif-class-worse-than-webp (302-negotiate)';
                return $out;
            }
            $out['vary'] = true;
            $out['mode_b'] = true;
            $out['ok'] = true;
            $out['detail'] = 'ok-302-negotiate';
            return $out;
        }

        $vary_seen = false;
        foreach (['avif', 'webp', 'legacy'] as $cls) {
            $p = isset($probes[$cls]) ? $probes[$cls] : null;
            if (!is_array($p) || (int) ($p['code'] ?? 0) !== 200) {
                $out['classes'][$cls] = 'no-200';
                $out['detail'] = $cls . ':no-200';
                return $out;
            }
            $fmt = isset($p['fmt']) ? $p['fmt'] : 'unknown';
            $out['classes'][$cls] = $fmt;
            if (!in_array($fmt, $want[$cls], true)) {
                $out['detail'] = $cls . ':got-' . $fmt;
                $out['inconsistent'] = self::probe_contradicts_accept($cls, $fmt);
                return $out;
            }
            if (!empty($p['vary'])) $vary_seen = true;
        }
        // Must improve with capability: avif class should not serve a WORSE format than webp class.
        $rank = ['avif' => 3, 'webp' => 2, 'jpeg' => 1, 'png' => 1, 'unknown' => 0];
        if (($rank[$out['classes']['avif']] ?? 0) < ($rank[$out['classes']['webp']] ?? 0)) {
            $out['detail'] = 'avif-class-worse-than-webp';
            return $out;
        }


        if (!$vary_seen) {
            $distinct_fmts = count(array_unique(array_values($out['classes'])));


            $cfc_w    = (defined('WPS_IC_CF_CNAME') && function_exists('get_option')) ? trim((string) get_option(WPS_IC_CF_CNAME, '')) : '';
            $cf_set_w = (defined('WPS_IC_CF') && function_exists('get_option')) ? get_option(WPS_IC_CF) : false;
            $is_cf    = ($cfc_w !== '' && is_array($cf_set_w) && !empty($cf_set_w['settings']['cdn']));
            if ($distinct_fmts > 1 && !$is_cf) {
                $vary_seen = true;
                $out['vary_via'] = 'content-type'; // Bunny strips Vary:Accept; per-Accept Content-Type is the witness
            }
        }
        $out['vary'] = $vary_seen;
        if (!$vary_seen) { $out['detail'] = 'no-vary'; return $out; }
        $out['ok'] = true;
        $out['detail'] = isset($out['vary_via']) ? 'ok-content-type-vary' : 'ok';
        return $out;
    }


    public static function evaluate_htaccess_probes($webp_probe, $jpeg_probe)
    {
        $out = ['ok' => false, 'served_webp' => null, 'served_legacy' => null, 'vary' => false, 'detail' => ''];
        foreach ([['webp_probe', $webp_probe], ['jpeg_probe', $jpeg_probe]] as $pair) {
            if (!is_array($pair[1]) || (int) ($pair[1]['code'] ?? 0) !== 200) {
                $out['detail'] = $pair[0] . ':no-200';
                return $out;
            }
        }
        $out['served_webp']   = isset($webp_probe['fmt']) ? $webp_probe['fmt'] : 'unknown';
        $out['served_legacy'] = isset($jpeg_probe['fmt']) ? $jpeg_probe['fmt'] : 'unknown';
        $out['vary'] = !empty($webp_probe['vary']);


        if (!empty($webp_probe['cf_polish'])) {
            $out['detail'] = 'cf-polish-not-htaccess';
            return $out;
        }
        if ($out['served_webp'] !== 'webp' && $out['served_webp'] !== 'avif') {
            $out['detail'] = 'webp-accept-got-' . $out['served_webp'];
            return $out;
        }
        if ($out['served_legacy'] !== 'jpeg' && $out['served_legacy'] !== 'png') {
            $out['detail'] = 'legacy-accept-got-' . $out['served_legacy'];
            return $out;
        }
        if (!$out['vary']) { $out['detail'] = 'no-vary'; return $out; }
        $out['ok'] = true;
        $out['detail'] = 'ok';
        return $out;
    }


    public static function resolve_tier_from($caps, $verify, $override = 'auto')
    {
        $caps_merged = array_merge([
            'cdn_on' => false, 'is_apache' => false, 'htaccess_writable' => false,
            'has_variants' => false, 'picture_allowed' => true, 'generate_webp' => true,
            'orch_native_accept_vary' => null,
            'cdn_disabled' => false,
            'auto_disabled' => false,
            'cf_unkeyed' => false,
        ], is_array($caps) ? $caps : []);
        $verify_merged = array_merge(['cdn' => null, 'htaccess' => null], is_array($verify) ? $verify : []);
        $warnings = [];


        if (!empty($caps_merged['cdn_disabled'])) {
            if (!empty($caps_merged['has_variants']) && !empty($caps_merged['picture_allowed'])) {
                return self::result(self::TIER_PICTURE, 'cdn_disabled (orch master kill)', $warnings);
            }
            return self::result(self::TIER_JPEG, 'cdn_disabled (orch master kill)', $warnings);
        }


        if (!empty($caps_merged['auto_disabled'])) {
            if (!empty($caps_merged['has_variants']) && !empty($caps_merged['picture_allowed'])) {
                return self::result(self::TIER_PICTURE, 'auto_disabled (cdn liveness)', $warnings);
            }
            return self::result(self::TIER_JPEG, 'auto_disabled (cdn liveness)', $warnings);
        }


        if (isset($caps_merged['ceiling']) && $caps_merged['ceiling'] === 'off') {
            return self::result(self::TIER_JPEG, 'next-gen off (ceiling)', $warnings);
        }

        $edge_closed = self::edge_blocked_by_cloudflare($caps_merged);
        if ($edge_closed && ($override === 'cdn' || $override === 'edge')) {
            $override = 'auto';
        }

        if ($override === 'picture') {
            if ($caps_merged['has_variants']) return self::result(self::TIER_PICTURE, 'forced: picture', $warnings);
            $warnings[] = 'override_picture_unavailable';
        } elseif ($override === 'htaccess') {
            if ($caps_merged['is_apache'] && $caps_merged['htaccess_writable'] && is_array($verify_merged['htaccess']) && !empty($verify_merged['htaccess']['ok'])) {
                return self::result(self::TIER_HTACCESS, 'forced: htaccess (verified)', $warnings);
            }
            $warnings[] = 'override_htaccess_unavailable';
        } elseif ($override === 'cdn') {
            if (self::edge_usable($caps_merged) && is_array($verify_merged['cdn']) && !empty($verify_merged['cdn']['ok'])
                && self::redirect_target_ready(self::edge_redirect_target($caps_merged), $verify_merged['cdn'])) {
                return self::result(self::TIER_CDN_EDGE, 'forced: cdn (verified)', $warnings, self::edge_redirect_target($caps_merged));
            }


            if (self::verify_soft_degrade_ok($caps_merged, $verify_merged)) {
                $warnings[] = 'forced_cdn_orch_witness_soft_degrade';
                return self::result(self::TIER_CDN_EDGE, 'forced: cdn (orch-witness, canary soft-degrade)', $warnings, self::edge_redirect_target($caps_merged));
            }
            $warnings[] = 'override_cdn_unavailable';
        } elseif ($override === 'edge') {


            if (self::edge_usable($caps_merged) && is_array($verify_merged['cdn']) && !empty($verify_merged['cdn']['ok'])
                && self::redirect_target_ready(self::edge_redirect_target($caps_merged), $verify_merged['cdn'])) {
                return self::result(self::TIER_CDN_EDGE, 'forced: edge (verified)', $warnings, self::edge_redirect_target($caps_merged));
            }


            if (self::verify_soft_degrade_ok($caps_merged, $verify_merged)) {
                $warnings[] = 'forced_edge_orch_witness_soft_degrade';
                return self::result(self::TIER_CDN_EDGE, 'forced: edge (orch-witness, canary soft-degrade)', $warnings, self::edge_redirect_target($caps_merged));
            }
            $warnings[] = 'override_edge_unavailable';
        }


        if ($edge_closed) {
            if ($override !== 'picture' && $override !== 'htaccess') $warnings[] = 'cdn_edge_cloudflare_unkeyed';
        } elseif (self::edge_usable($caps_merged)) {


            if ($caps_merged['orch_native_accept_vary'] === true && is_array($verify_merged['cdn'])) {
                if (!empty($verify_merged['cdn']['mode_b'])) {
                    $warnings[] = 'orch_nav_disagreement:edge-302-but-orch-direct';
                } elseif (empty($verify_merged['cdn']['ok'])) {
                    $warnings[] = 'orch_nav_disagreement:probe-failed-but-orch-direct';
                }
            }
            $rt = self::edge_redirect_target($caps_merged);
            if (is_array($verify_merged['cdn']) && !empty($verify_merged['cdn']['ok']) && self::redirect_target_ready($rt, $verify_merged['cdn'])) {
                return self::result(self::TIER_CDN_EDGE, 'cdn-edge verified', $warnings, $rt);
            }
            // Verified edge, but redirect_target='origin' needs a Mode-B edge this probe didn't
            // prove → can't origin-redirect yet; fall through (safe).
            if ($rt === 'origin' && is_array($verify_merged['cdn']) && !empty($verify_merged['cdn']['ok']) && empty($verify_merged['cdn']['mode_b'])) {
                $warnings[] = 'edge_origin_needs_mode_b';
            } elseif (is_array($verify_merged['cdn']) && !empty($verify_merged['cdn']['cf_url_keyed'])) {
                $warnings[] = 'cdn_inconclusive_cf_url_keyed:' . (isset($verify_merged['cdn']['detail']) ? $verify_merged['cdn']['detail'] : '?');
            } elseif (is_array($verify_merged['cdn'])) {
                $warnings[] = 'cdn_verify_failed:' . (isset($verify_merged['cdn']['detail']) ? $verify_merged['cdn']['detail'] : '?');
            } else {
                $warnings[] = 'cdn_pending_verify';
            }
            if (is_array($verify_merged['cdn']) && !empty($verify_merged['cdn']['pending_orch'])) $warnings[] = 'cdn_pending_orch';
        }

        // TIER 1 — origin .htaccess negotiation. Same promote-on-proof rule.
        if ($caps_merged['is_apache'] && $caps_merged['htaccess_writable']) {
            if (is_array($verify_merged['htaccess']) && !empty($verify_merged['htaccess']['ok'])) {
                return self::result(self::TIER_HTACCESS, 'htaccess negotiation verified', $warnings);
            }
            if (is_array($verify_merged['htaccess'])) $warnings[] = 'htaccess_verify_failed:' . (isset($verify_merged['htaccess']['detail']) ? $verify_merged['htaccess']['detail'] : '?');
            else $warnings[] = 'htaccess_pending_verify';
        }

        // TIER 2 — <picture>. Universal, needs no verification. The next-gen floor.
        if ($caps_merged['has_variants'] && $caps_merged['picture_allowed']) {
            return self::result(self::TIER_PICTURE, 'picture (universal, browser-picks)', $warnings);
        }

        // TIER 3 — optimized jpg/png. Guard against SILENT next-gen loss.
        if ($caps_merged['has_variants'] && !$caps_merged['picture_allowed']) {
            // Variants exist but the only universal path (picture) is disabled and no verified
            // clean-URL path is available → visitors get jpg-only. Never silent — warn loudly.
            $warnings[] = 'next_gen_disabled_jpeg_only';
        } elseif (!$caps_merged['generate_webp']) {
            $warnings[] = 'next_gen_not_generated';
        } elseif (!$caps_merged['has_variants']) {
            $warnings[] = 'no_variants_on_disk';
        }
        return self::result(self::TIER_JPEG, 'jpeg floor', $warnings);
    }

    private static function result($tier, $reason, $warnings, $redirect_target = 'samehost')
    {


        return ['tier' => $tier, 'tier_name' => self::tier_name($tier), 'reason' => $reason, 'warnings' => $warnings, 'redirect_target' => $redirect_target];
    }

    /**
     * Is the CDN edge usable for negotiation? True when byte-serving CDN is on, OR a zone exists
     * and the edge-origin opt-in is set (the "negotiate at the edge, serve bytes from origin"
     * decouple). Inert by default (opt-in off → same as the cdn_on-only gate).
     */
    private static function edge_usable($caps)
    {
        if (!empty($caps['cdn_on'])) return true;
        return !empty($caps['edge_available']) && !empty($caps['edge_origin_opt_in']);
    }

    /**
     * Is the CDN-edge tier closed? True while Cloudflare delivers the images directly and no Vary
     * for Images witness was read back. A forced cdn or edge override, the soft-degrade and the
     * automatic edge all ask this one question.
     */
    private static function edge_blocked_by_cloudflare($caps)
    {
        return !empty($caps['cf_unkeyed']) && self::edge_usable($caps);
    }


    /** Where the edge tier serves bytes: 'samehost' (CDN/CF serves) or 'origin' (origin serves). */
    private static function edge_redirect_target($caps)
    {
        return !empty($caps['cdn_on']) ? 'samehost' : 'origin';
    }


    private static function redirect_target_ready($redirect_target, $verify_cdn)
    {
        if ($redirect_target !== 'origin') return true;
        return is_array($verify_cdn) && !empty($verify_cdn['mode_b']);
    }


    public static function ceiling_from_settings($settings)
    {
        $s = is_array($settings) ? $settings : [];
        $gw = !empty($s['generate_webp']) && (string) $s['generate_webp'] === '1';
        if (!$gw) return 'off';
        $av = !empty($s['picture_avif']) && (string) $s['picture_avif'] === '1';
        return $av ? 'avif' : 'webp';
    }

    /**
     * The legacy keys to WRITE for a chosen ceiling, so every existing reader stays correct.
     * 'picture_webp' stays on whenever next-gen is on (the universal fallback the resolver leans
     * on). 'modern_image_delivery' is intentionally NOT set here — it's mechanism-owned by the
     * resolver, so we leave its stored value untouched for its existing readers.
     */
    public static function settings_for_ceiling($ceiling)
    {
        switch ($ceiling) {
            case 'avif':
                return ['generate_webp' => '1', 'picture_webp' => '1', 'picture_avif' => '1'];
            case 'webp':
                return ['generate_webp' => '1', 'picture_webp' => '1', 'picture_avif' => '0'];
            case 'off':
            default:
                return ['generate_webp' => '0', 'picture_avif' => '0'];
        }
    }


    public static function mode_ceiling($settings)
    {
        $s = is_array($settings) ? $settings : [];
        if (isset($s[self::NEXTGEN_OPTION]) && $s[self::NEXTGEN_OPTION] !== '') {
            $m = strtolower((string) $s[self::NEXTGEN_OPTION]);
            if ($m === 'auto') return 'avif';
            if ($m === 'webp') return 'webp';   // DELIBERATE webp-only pin — honored forever
            if ($m === 'off')  return 'off';
        }
        // Unset: next-gen ON ⇒ 'avif', OFF ⇒ 'off' (derived from generate_webp). NOT
        // ceiling_from_settings() — see the docblock (that was the de-sync root cause).
        $gw = !empty($s['generate_webp']) && (string) $s['generate_webp'] === '1';
        return $gw ? 'avif' : 'off';
    }

    public static function effective_ceiling($settings)
    {
        static $reading = false;
        $s = is_array($settings) ? $settings : [];
        $ceiling = self::mode_ceiling($s);
        if ($ceiling === 'off' || $reading) {
            return $ceiling;
        }
        $gw = !empty($s['generate_webp']) && (string) $s['generate_webp'] === '1';
        $pa = !empty($s['picture_avif']) && (string) $s['picture_avif'] === '1';
        if ($gw && ($pa || $ceiling !== 'avif')) {
            return $ceiling;
        }
        $reading = true;
        try {
            if (!self::ceiling_reader_on() || !function_exists('wpc_setting_chosen')) {
                return $ceiling;
            }
            if (!$gw && wpc_setting_chosen('generate_webp')) {
                return 'off';
            }
            if ($ceiling === 'avif' && !$pa && wpc_setting_chosen('picture_avif')) {
                return 'webp';
            }
        } finally {
            $reading = false;
        }
        return $ceiling;
    }

    public static function cohort_ceiling($settings = null)
    {
        if (!self::ceiling_reader_on()) {
            return '';
        }
        $s = is_array($settings) ? $settings : (function_exists('get_option') && defined('WPS_IC_SETTINGS') ? get_option(WPS_IC_SETTINGS) : []);
        $s = is_array($s) ? $s : [];
        $mode_set = isset($s[self::NEXTGEN_OPTION]) && $s[self::NEXTGEN_OPTION] !== '';
        $gw = !empty($s['generate_webp']) && (string) $s['generate_webp'] === '1';
        if (!$mode_set && !$gw && !(function_exists('wpc_setting_chosen') && wpc_setting_chosen('generate_webp'))) {
            return '';
        }
        return self::effective_ceiling($s);
    }

    public static function cohort_mode($settings)
    {
        $map = ['avif' => 'auto', 'webp' => 'webp', 'off' => 'off'];
        $c = self::cohort_ceiling($settings);
        return isset($map[$c]) ? $map[$c] : '';
    }

    public static function format_barred($format, $settings = null)
    {
        $c = self::cohort_ceiling($settings);
        if ($c === '') {
            return false;
        }
        return (string) $format === 'avif' ? $c !== 'avif' : $c === 'off';
    }

    public static function url_names_barred($url, $settings = null)
    {
        $url = trim((string) $url, " \t\r\n\"'");
        if ($url === '' || stripos($url, 'data:') === 0) {
            return false;
        }
        $path = preg_replace('/[?#].*$/', '', $url);
        $ext = strtolower((string) pathinfo((string) $path, PATHINFO_EXTENSION));
        if ($ext !== 'avif' && $ext !== 'webp') {
            return false;
        }
        return self::format_barred($ext, $settings);
    }

    public static function any_barred($settings = null)
    {
        return self::cohort_ceiling($settings) !== '' && (self::format_barred('avif', $settings) || self::format_barred('webp', $settings));
    }

    public static function css_without_barred($css, $settings = null)
    {
        $css = (string) $css;
        if ($css === '' || stripos($css, 'image-set(') === false || !self::any_barred($settings)) {
            return $css;
        }
        $avif = self::format_barred('avif', $settings);
        $webp = self::format_barred('webp', $settings);
        if (!($avif && stripos($css, 'avif') !== false) && !($webp && stripos($css, 'webp') !== false)) {
            return $css;
        }
        $out = '';
        $pos = 0;
        $changed = false;
        while (preg_match('/(?:-webkit-)?image-set\(/i', $css, $found, PREG_OFFSET_CAPTURE, $pos)) {
            $start = (int) $found[0][1];
            $open = $start + strlen($found[0][0]);
            $end = self::css_group_end($css, $open);
            if ($end < 0) {
                break;
            }
            $arms = self::css_split_arms(substr($css, $open, $end - 1 - $open));
            $allowed = [];
            foreach ($arms as $arm) {
                if (!self::css_arm_barred($arm, $settings)) {
                    $allowed[self::css_arm_resolution($arm)] = true;
                }
            }
            $keep = [];
            foreach ($arms as $arm) {
                if (!self::css_arm_barred($arm, $settings) || !isset($allowed[self::css_arm_resolution($arm)])) {
                    $keep[] = $arm;
                }
            }
            if ($keep && count($keep) !== count($arms)) {
                $out .= substr($css, $pos, $start - $pos) . $found[0][0] . implode(',', $keep) . ')';
                $changed = true;
            } else {
                $out .= substr($css, $pos, $end - $pos);
            }
            $pos = $end;
        }
        return $changed ? $out . substr($css, $pos) : $css;
    }

    private static function css_group_end($css, $from)
    {
        $depth = 1;
        $n = strlen($css);
        for ($i = $from; $i < $n; $i++) {
            $ch = $css[$i];
            if ($ch === '"' || $ch === "'") {
                for ($i++; $i < $n; $i++) {
                    if ($css[$i] === '\\') {
                        $i++;
                        continue;
                    }
                    if ($css[$i] === $ch) {
                        break;
                    }
                }
                continue;
            }
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
                if ($depth === 0) {
                    return $i + 1;
                }
            }
        }
        return -1;
    }

    private static function css_split_arms($inner)
    {
        $arms = [];
        $depth = 0;
        $from = 0;
        $n = strlen($inner);
        for ($i = 0; $i < $n; $i++) {
            $ch = $inner[$i];
            if ($ch === '"' || $ch === "'") {
                for ($i++; $i < $n; $i++) {
                    if ($inner[$i] === '\\') {
                        $i++;
                        continue;
                    }
                    if ($inner[$i] === $ch) {
                        break;
                    }
                }
                continue;
            }
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
            } elseif ($ch === ',' && $depth === 0) {
                $arms[] = substr($inner, $from, $i - $from);
                $from = $i + 1;
            }
        }
        $arms[] = substr($inner, $from);
        return $arms;
    }

    private static function css_arm_resolution($arm)
    {
        $rest = trim((string) preg_replace('/\btype\([^)]*\)/i', ' ', (string) $arm));
        $rest = trim((string) preg_replace('/^(?:url\(\s*(?:"[^"]*"|\'[^\']*\'|[^)]*)\s*\)|"[^"]*"|\'[^\']*\')/i', '', $rest));
        if ($rest === '') {
            return '1x';
        }
        if (preg_match('/^(\d+(?:\.\d+)?|\.\d+)(x|dppx)$/i', $rest, $found)) {
            return ((string) (float) $found[1]) . 'x';
        }
        return '?' . strtolower($rest) . '#' . md5((string) $arm);
    }

    private static function css_arm_barred($arm, $settings)
    {
        if (preg_match('/\btype\(\s*(["\'])image\/(avif|webp)\1\s*\)/i', $arm, $typed) && self::format_barred(strtolower($typed[2]), $settings)) {
            return true;
        }
        if (preg_match('/^\s*(?:url\(\s*)?(["\']?)([^"\'()\s]+)\1/i', $arm, $named)) {
            return self::url_names_barred($named[2], $settings);
        }
        return false;
    }

    public static function ceiling_reader_on()
    {
        if (defined('WPC_NEXTGEN_CEILING_READER_OFF') && WPC_NEXTGEN_CEILING_READER_OFF) {
            return false;
        }
        $on = function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('nextgen_ceiling_reader') === 1;
        return function_exists('apply_filters') ? (bool) apply_filters('wpc_nextgen_ceiling_reader', $on) : $on;
    }

    public static function ceiling_widens_nextgen($settings)
    {
        $s = is_array($settings) ? $settings : [];
        if (self::effective_ceiling($s) === 'off' || (!empty($s['generate_webp']) && $s['generate_webp'] == '1')) {
            return false;
        }
        if (!self::ceiling_reader_on()) {
            return false;
        }
        return !(function_exists('wpc_setting_chosen') && wpc_setting_chosen('generate_webp'));
    }

    public static function emits_nextgen($settings)
    {
        $s = is_array($settings) ? $settings : [];
        if (self::effective_ceiling($s) !== 'off' && !empty($s['generate_webp']) && $s['generate_webp'] == '1') {
            return true;
        }
        return self::ceiling_widens_nextgen($s);
    }

    /** The advanced mechanism override; 'auto' (resolver decides) unless explicitly forced. */
    public static function override_mechanism($settings)
    {
        $s = is_array($settings) ? $settings : [];
        $o = isset($s[self::OVERRIDE_OPTION]) ? strtolower((string) $s[self::OVERRIDE_OPTION]) : 'auto';
        return in_array($o, ['picture', 'htaccess', 'cdn', 'edge'], true) ? $o : 'auto';
    }

    public static function single_url_format_mode($settings = null)
    {
        $s = $settings === null && defined('WPS_IC_SETTINGS') ? get_option(WPS_IC_SETTINGS) : $settings;
        $mode = is_array($s) && isset($s['single-url-image-format']) && is_string($s['single-url-image-format']) ? $s['single-url-image-format'] : 'auto';
        if (!in_array($mode, ['auto', 'same-ext', 'webp', 'avif'], true)) $mode = 'auto';
        $mode = apply_filters('wpc_single_url_image_format', $mode);
        return in_array($mode, ['auto', 'same-ext', 'webp', 'avif'], true) ? $mode : 'auto';
    }

    /**
     * May a response the Apache block negotiated by Accept (x.jpg answered with the .webp or .avif
     * body) enter a shared cache? 'shared-ok' or 'private'; $why names the input that decided it.
     *
     * Rule: 'shared-ok' only when the edge is known to key the body by Accept: the owner of the
     * site switched the opt-out on (their CDN honours Vary: Accept), or this plugin set Cloudflare's
     * "Vary for Images" on the connected zone and read it back (wps_ic_cf_rules::converge, the
     * witness option). Everything else is 'private'. Observed failure: Cloudflare ignores
     * Vary: Accept without Vary for Images, so a webp body cached under a .jpg URL reached Safari 15
     * as a broken image (7.21.34); the private floor that fixed it makes every negotiated body a
     * Cloudflare BYPASS (ticket 12001), which is why the two ways out are explicit.
     * The block writer (wps_ic_htaccess::syncWebpReplace) is the one caller that turns this into
     * headers; the settings save, the agency relay and the Cloudflare converge all reach it there.
     */
    public static function negotiated_cache_policy(&$why = null)
    {
        $settings = function_exists('get_option') && defined('WPS_IC_SETTINGS') ? get_option(WPS_IC_SETTINGS) : [];
        if (is_array($settings) && isset($settings[WPC_NEGOTIATED_PUBLIC_SETTING])
            && (string) $settings[WPC_NEGOTIATED_PUBLIC_SETTING] === '1') {
            $why = 'setting';
            return 'shared-ok';
        }
        if (self::cf_vary_images_witnessed()) {
            $why = 'cf-vary-images';
            return 'shared-ok';
        }
        $why = 'default';
        return 'private';
    }

    /**
     * The zone this site is connected to has Vary for Images, as the last converge read it back.
     * A witness for another zone (the site was reconnected elsewhere) or with no connection left
     * proves nothing about the edge in front of the site now. WPC_CF_VARY_IMAGES_OFF ignores it.
     */
    public static function cf_vary_images_witnessed()
    {
        if (defined('WPC_CF_VARY_IMAGES_OFF') && WPC_CF_VARY_IMAGES_OFF) return false;
        if (!function_exists('get_option') || !defined('WPS_IC_CF')) return false;
        $witness = get_option(WPC_CF_VARY_IMAGES_OPTION);
        $cf = get_option(WPS_IC_CF);
        if (!is_array($witness) || !is_array($cf) || empty($cf['token']) || empty($cf['zone'])
            || !isset($witness['zone']) || (string) $witness['zone'] !== (string) $cf['zone']) {
            return false;
        }
        $maxAge = (int) apply_filters('wpc_cf_vary_witness_max_age', self::CF_VARY_WITNESS_MAX_AGE);
        $age = time() - (int) ($witness['t'] ?? 0);
        return $maxAge > 0 && (int) ($witness['t'] ?? 0) > 0 && $age >= -300 && $age <= $maxAge;
    }

    const CF_VARY_WITNESS_MAX_AGE = 345600;

    /** Stable signature of the inputs that affect tiering → re-verify when it changes. */
    public static function env_signature($caps)
    {
        $parts = self::env_signature_parts($caps);
        $parts['ihost'] = isset($caps['image_host']) ? (string) $caps['image_host'] : '';
        return substr(md5(wp_json_encode($parts)), 0, 16);
    }

    /** The form of the signature a verdict carries when it names no image host. */
    public static function env_signature_stored_form($caps)
    {
        $c = is_array($caps) ? $caps : [];
        $parts = self::env_signature_parts($c);
        if (!empty($c['cf_unkeyed'])) {
            $parts['ihost'] = isset($c['image_host']) ? (string) $c['image_host'] : '';
        }
        return substr(md5(wp_json_encode($parts)), 0, 16);
    }

    private static function env_signature_parts($caps)
    {
        $c = is_array($caps) ? $caps : [];


        $parts = [
            'cdn'  => !empty($c['cdn_on']) ? 1 : 0,
            'gw'   => !empty($c['generate_webp']) ? 1 : 0,
            'pic'  => !empty($c['picture_allowed']) ? 1 : 0,
            'host' => isset($c['host']) ? (string) $c['host'] : '',
        ];
        if (!empty($c['format_mode']) && $c['format_mode'] !== 'auto') {
            $parts['format'] = (string) $c['format_mode'];
        }
        if (!empty($c['plain_paths'])) {
            $parts['plain'] = 1;
        }


        if (!empty($c['edge_origin_opt_in'])) {
            $parts['edge'] = (!empty($c['edge_available']) ? '1' : '0') . '1';
        }
        if (!empty($c['cf_unkeyed'])) {
            $parts['cfu'] = 1;
        }
        return $parts;
    }

    /** The stored verdict, re-stamped when it carries a prior signature of the same environment. */
    private static function state_for_signature($state, $caps, $sig)
    {
        if (!is_array($state) || !isset($state['sig']) || array_key_exists('sig_version', $state)) {
            return $state;
        }
        $previousCaps = $caps;
        unset($previousCaps['format_mode'], $previousCaps['plain_paths']);
        if ($state['sig'] !== $sig && $state['sig'] !== self::env_signature($previousCaps)
            && (array_key_exists('ihost', $state)
                || ($state['sig'] !== self::env_signature_stored_form($caps)
                    && $state['sig'] !== self::env_signature_stored_form($previousCaps)))) {
            return $state;
        }
        $state['sig'] = $sig;
        $state['sig_version'] = 1;
        $state['ihost'] = isset($caps['image_host']) ? (string) $caps['image_host'] : '';
        if (function_exists('update_option') && (self::can_verify_inline() || (defined('DOING_CRON') && DOING_CRON))) {
            update_option(self::STATE_OPTION, $state, false);
        }
        return $state;
    }


    //  IO LAYER — capability detection + live loopback probes. Thin; smoke-tested.


    /** Gather environment capabilities (no network). */
    public static function gather_capabilities()
    {
        self::capture_server_software();
        $settings = defined('WPS_IC_SETTINGS') ? get_option(WPS_IC_SETTINGS) : [];
        if (!is_array($settings)) $settings = [];
        $host = function_exists('parse_url') ? (string) parse_url(self::site_url(), PHP_URL_HOST) : '';
        // ONE control drives format: ceiling = off | webp | avif. Mechanism is resolver-owned.
        $ceiling = self::effective_ceiling($settings);
        $nextgen_on = ($ceiling !== 'off');
        return [
            'cdn_on'            => self::is_cdn_on($settings),
            'edge_available'    => self::is_edge_available(),
            'edge_origin_opt_in'=> (!empty($settings[self::EDGE_ORIGIN_OPTION]) && (string) $settings[self::EDGE_ORIGIN_OPTION] === '1'),
            'orch_native_accept_vary' => self::orch_nav_signal(),
            'cdn_disabled'      => (function_exists('wpc_v2_zone_cdn_disabled') && wpc_v2_zone_cdn_disabled())
                || (function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed()),
            'auto_disabled'     => (function_exists('wpc_v2_zone_auto_disabled') && wpc_v2_zone_auto_disabled()),
            'is_apache'         => self::is_apache(),
            'htaccess_writable' => self::htaccess_writable(),
            'has_variants'      => $nextgen_on,


            'picture_allowed'   => apply_filters(
                'wpc_picture_allowed',
                $nextgen_on && (string) get_option('wpc_picture_compat', '1') !== '0'
            ),
            'generate_webp'     => $nextgen_on,
            'ceiling'           => $ceiling,
            'format_mode'       => self::single_url_format_mode($settings),
            'plain_paths'       => function_exists('wpc_image_plain_on') && wpc_image_plain_on(),
            'avif_enabled'      => ($ceiling === 'avif'),
            'host'              => $host,
            'cf_unkeyed'        => self::cf_edge_closed(),
            'image_host'        => self::image_cdn_host(),
        ];
    }

    private static function site_url()
    {
        return function_exists('site_url') ? site_url() : '';
    }

    /**
     * Does Cloudflare deliver the images directly with nothing saying its edge keys a body by Accept
     * (negotiated_cache_policy: the owner's opt-out or the Vary for Images witness)? The one answer
     * behind the capability cf_unkeyed; whoever turns a single URL's format into one body per
     * Accept asks it too (wps_rewriteLogic::wpc_single_url_format).
     */
    public static function cf_edge_closed()
    {
        return self::cf_delivers_images() && self::negotiated_cache_policy() !== 'shared-ok';
    }

    /** Do the images ride the Cloudflare cname: Cloudflare's CDN switch on and a cname stored (defines.php, loaded by every lane). */
    private static function cf_delivers_images()
    {
        return function_exists('wpc_cf_cname_emit_host') && wpc_cf_cname_emit_host() !== '';
    }

    /** The host the image URLs are emitted on ('' when none is configured). */
    private static function image_cdn_host()
    {
        if (!class_exists('WPC_Negotiated_Delivery') && defined('WPS_IC_DIR')
            && @file_exists(WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php')) {
            require_once WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php';
        }
        return (class_exists('WPC_Negotiated_Delivery') && method_exists('WPC_Negotiated_Delivery', 'cdn_host'))
            ? (string) WPC_Negotiated_Delivery::cdn_host() : '';
    }

    private static function is_cdn_on($settings)
    {
        if (!empty($settings['live-cdn']) && $settings['live-cdn'] == '1') return true;
        return false;
    }

    /**
     * Is a CDN edge available for NEGOTIATION (independent of byte-serving)? True when a Bunny
     * zone name or custom CNAME is configured — what makes "edge negotiates, origin serves bytes"
     * possible with live-cdn off.
     */
    private static function is_edge_available()
    {
        if (!function_exists('get_option')) return false;
        return !empty(get_option('ic_cdn_zone_name')) || !empty(get_option('ic_custom_cname'));
    }


    public static function orch_nav_signal()
    {
        if (!function_exists('get_option') || !function_exists('wpc_v2_get_zone_id')) return null;
        $sk = function_exists('sanitize_key');


        $zone = (string) wpc_v2_get_zone_id();
        if ($zone !== '') {
            $v = get_option('wpc_v2_orch_nav_' . ($sk ? sanitize_key($zone) : $zone), null);
            if ($v !== null && $v !== false && $v !== '') {
                return ($v === '1' || $v === 1 || $v === true);
            }
        }


        if (function_exists('wpc_v2_orch_witness_cname_keys')) {
            foreach (wpc_v2_orch_witness_cname_keys() as $cn) {
                $v = get_option('wpc_v2_orch_nav_' . ($sk ? sanitize_key($cn) : $cn), null);
                if ($v !== null && $v !== false && $v !== '') {
                    return ($v === '1' || $v === 1 || $v === true);
                }
            }
        }
        return null;
    }

    private static function is_apache()
    {
        $sw = isset($_SERVER['SERVER_SOFTWARE']) ? strtolower((string) $_SERVER['SERVER_SOFTWARE']) : '';


        if ($sw === '' && function_exists('get_option')) {
            $sw = strtolower((string) get_option('wpc_server_software', ''));
        }
        // LiteSpeed honors .htaccess/mod_rewrite, so it counts as "apache-like" here.
        if (strpos($sw, 'apache') !== false || strpos($sw, 'litespeed') !== false || strpos($sw, 'lsws') !== false) {
            return true;
        }
        // Some hosts hide SERVER_SOFTWARE; presence of apache_get_modules is a positive signal.
        if (function_exists('apache_get_modules')) return true;
        return false;
    }

    /** Persist SERVER_SOFTWARE from a real web request so CLI/cron can detect the server. */
    private static function capture_server_software()
    {
        if (empty($_SERVER['SERVER_SOFTWARE'])) return;                 // CLI/cron → nothing to capture
        if (defined('WP_CLI') && WP_CLI) return;
        if (!function_exists('get_option') || !function_exists('update_option')) return;
        $sw = (string) $_SERVER['SERVER_SOFTWARE'];
        if (get_option('wpc_server_software', '') !== $sw) update_option('wpc_server_software', $sw, false);
    }

    private static function htaccess_writable()
    {
        $root = defined('ABSPATH') ? ABSPATH : '';
        if ($root === '') return false;
        $path = rtrim($root, '/\\') . '/.htaccess';
        if (file_exists($path)) return is_writable($path);
        return is_writable(rtrim($root, '/\\'));
    }

    /**
     * Probe one URL with a given Accept header. Returns a normalized result the PURE
     * evaluators understand. Uses wp_remote_get (honors WP HTTP stack / proxies).
     */
    public static function probe($url, $accept)
    {
        $res = ['code' => 0, 'ctype' => '', 'vary' => false, 'fmt' => 'unknown', 'error' => '', 'avif_source' => '', 'location' => '', 'natural_mode' => false, 'url' => (string) $url];
        if (!function_exists('wp_remote_get')) { $res['error'] = 'no-http'; return $res; }
        $resp = wp_remote_get($url, [
            'timeout'     => 5,
            'redirection' => 0,
            'sslverify'   => false,
            'headers'     => ['Accept' => $accept],
        ]);
        if (function_exists('is_wp_error') && is_wp_error($resp)) {
            $res['error'] = $resp->get_error_message();
            return $res;
        }
        $res['code']  = (int) wp_remote_retrieve_response_code($resp);
        $res['ctype'] = strtolower((string) wp_remote_retrieve_header($resp, 'content-type'));
        $vary         = strtolower((string) wp_remote_retrieve_header($resp, 'vary'));
        $xvary        = strtolower((string) wp_remote_retrieve_header($resp, 'x-vary-mode'));
        $res['vary']  = (strpos($vary, 'accept') !== false) || ($xvary !== '');


        $res['avif_source'] = strtolower((string) wp_remote_retrieve_header($resp, 'x-avif-source'));


        $res['cf_polish'] = (string) wp_remote_retrieve_header($resp, 'cf-polished');
        $res['cf_cache'] = strtolower((string) wp_remote_retrieve_header($resp, 'cf-cache-status'));
        $body         = (string) wp_remote_retrieve_body($resp);
        $res['fmt']   = self::classify_format($body);


        if ($res['code'] >= 300 && $res['code'] < 400) {
            $res['location']     = (string) wp_remote_retrieve_header($resp, 'location');
            $reason              = strtolower((string) wp_remote_retrieve_header($resp, 'x-redirect-reason'));
            $res['natural_mode'] = ((string) wp_remote_retrieve_header($resp, 'x-natural-mode') !== '')
                                   || (strpos($reason, 'redirect_to_local_') !== false);
            if ($res['location'] !== '' && $res['fmt'] === 'unknown') {
                $res['fmt'] = self::classify_format_by_ext($res['location']);
            }
        }
        return $res;
    }

    /**
     * Classify image format by URL extension (for 302-negotiate redirect targets,
     * where there's no body to sniff). Strips any query string first.
     */
    private static function classify_format_by_ext($url)
    {
        $u = strtolower((string) $url);
        $u = preg_replace('/[?#].*$/', '', $u);
        if (substr($u, -5) === '.avif') return 'avif';
        if (substr($u, -5) === '.webp') return 'webp';
        if (substr($u, -4) === '.jpg' || substr($u, -5) === '.jpeg') return 'jpeg';
        if (substr($u, -4) === '.png') return 'png';
        return 'unknown';
    }

    private static function cdn_probe_url_negotiable($url)
    {
        $path = parse_url((string) $url, PHP_URL_PATH);
        return is_string($path) && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'webp', 'avif'], true);
    }

    /** Run the live verifications for whichever optimistic tiers are applicable. */
    public static function run_verifications($caps)
    {
        $verify = ['cdn' => null, 'htaccess' => null];
        $test = self::pick_test_image();
        if (!$test) return $verify;

        if (self::edge_usable(is_array($caps) ? $caps : []) && !empty($test['cdn_webp_url'])
            && self::cdn_probe_url_negotiable($test['cdn_webp_url'])) {


            $probe_url = $test['cdn_webp_url'];


            if (self::edge_redirect_target(is_array($caps) ? $caps : []) === 'origin') {
                // Mode-B (edge-origin): constant tokens make the edge 302-negotiate per-request (stable key).
                $probe_url .= (strpos($probe_url, '?') === false ? '?' : '&') . '_wpc_m=r&_redirect_target=origin';
            }
            $verify['cdn'] = self::evaluate_cdn_probes([
                'avif'   => self::probe($probe_url, 'image/avif,image/webp,*/*'),
                'webp'   => self::probe($probe_url, 'image/webp,*/*'),
                'legacy' => self::probe($probe_url, 'image/*,*/*'),
            ]);


            if (empty($test['local_variant']) && is_array($verify['cdn']) && !empty($verify['cdn']['ok'])) {
                $wf = isset($verify['cdn']['classes']['webp']) ? $verify['cdn']['classes']['webp'] : '';
                if ($wf !== 'webp' && $wf !== 'avif') {
                    $verify['cdn'] = null;
                }
            }
        }
        if (!empty($caps['is_apache']) && !empty($caps['htaccess_writable']) && !empty($test['origin_jpg_url'])) {
            $verify['htaccess'] = self::evaluate_htaccess_probes(
                self::probe($test['origin_jpg_url'], 'image/webp,*/*'),
                self::probe($test['origin_jpg_url'], 'image/jpeg')
            );
        }
        return $verify;
    }

    /**
     * Find one real attachment that has the sibling files we need to probe against.
     * Returns ['origin_jpg_url'=>…, 'cdn_webp_url'=>…] or null. Best-effort, cached per request.
     */
    public static function pick_test_image()
    {
        static $cache = false;
        if ($cache !== false) return $cache;
        $cache = null;
        if (!function_exists('get_posts')) return $cache;


        if (!class_exists('WPC_Negotiated_Delivery') && defined('WPS_IC_DIR')
            && @file_exists(WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php')) {
            require_once WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php';
        }


        $origin_only = null;
        $st = self::wpc_ensure_selftest_image();
        if (is_array($st) && !empty($st['url'])
            && class_exists('WPC_Negotiated_Delivery') && method_exists('WPC_Negotiated_Delivery', 'build_probe_url')) {
            $st_webp = (string) WPC_Negotiated_Delivery::build_probe_url('wpc-selftest.png', ['file' => 'wpc-selftest.png']);
            if (!self::cdn_probe_url_negotiable($st_webp)) $st_webp = '';
            if ($st_webp !== '' && $st_webp !== $st['url']) {
                $cache = ['attachment_id' => 0, 'origin_jpg_url' => $st['url'], 'cdn_webp_url' => $st_webp, 'local_variant' => false, 'selftest' => true];
                return $cache;
            }
            $origin_only = ['attachment_id' => 0, 'origin_jpg_url' => $st['url'], 'cdn_webp_url' => '', 'local_variant' => false, 'selftest' => true];
        }

        $fallback = null;
        $seen = [];
        foreach (['image/jpeg', 'image/png'] as $mime) {
        $atts = get_posts([
            'post_type'      => 'attachment',
            'post_mime_type' => $mime,
            'post_status'    => 'inherit',
            'posts_per_page' => 8,
            'orderby'        => 'ID',
            'order'          => 'DESC',
            'fields'         => 'ids',
        ]);
        foreach ((array) $atts as $id) {
            if (isset($seen[(int) $id])) continue;
            $seen[(int) $id] = true;
            $file = function_exists('get_attached_file') ? get_attached_file($id) : '';
            if (!$file || !file_exists($file)) continue;

            $jpg_url = function_exists('wp_get_attachment_url') ? wp_get_attachment_url($id) : '';
            if (!$jpg_url) continue;

            $cdn_webp = '';
            if (class_exists('WPC_Negotiated_Delivery') && method_exists('WPC_Negotiated_Delivery', 'build_probe_url')) {
                $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($id) : [];
                if (is_array($meta) && !empty($meta['file'])) {
                    $cdn_webp = WPC_Negotiated_Delivery::build_probe_url(basename((string) $meta['file']), $meta);
                }
            }
            if (!self::cdn_probe_url_negotiable($cdn_webp)) $cdn_webp = '';


            // The swapped-name twins are asked of their owner, which withholds one a same-stem rival
            // source makes no one's (ticket 12192); the double-extension names carry their source.
            $has_local = file_exists($file . '.webp') || file_exists($file . '.avif')
                      || wpc_nextgen_variant_exists($file, 'webp')
                      || wpc_nextgen_variant_exists($file, 'avif');
            if (!$has_local) {
                $lv = function_exists('get_post_meta') ? get_post_meta($id, 'ic_local_variants', true) : '';
                if (is_array($lv) && function_exists('wp_get_upload_dir')) {
                    $ud   = wp_get_upload_dir();
                    $burl = !empty($ud['baseurl']) ? (string) $ud['baseurl'] : '';
                    $bdir = !empty($ud['basedir']) ? (string) $ud['basedir'] : '';
                    foreach ($lv as $vv) {
                        if (!is_array($vv) || empty($vv['local']) || !empty($vv['skipped'])) continue;
                        $vu = isset($vv['url']) ? (string) $vv['url'] : '';
                        if (!preg_match('/\.(avif|webp)(\?|$)/i', $vu)) continue;
                        if ($burl !== '' && $bdir !== '' && strpos($vu, $burl) === 0) {
                            $vpath = preg_replace('/\?.*$/', '', $bdir . substr($vu, strlen($burl)));
                            if (@file_exists($vpath)) { $has_local = true; break; }
                        }
                    }
                }
            }
            $entry = ['attachment_id' => (int) $id, 'origin_jpg_url' => $jpg_url, 'cdn_webp_url' => $cdn_webp, 'local_variant' => $has_local];
            if ($cdn_webp === '') {
                if ($origin_only === null) $origin_only = $entry;
                continue;
            }
            if ($has_local) { $cache = $entry; return $cache; }


            if ($fallback === null) $fallback = $entry;
        }
        if ($fallback !== null) break;
        }
        $cache = $fallback !== null ? $fallback : $origin_only;
        return $cache;
    }


    /**
     * Up to $limit probe candidates, newest first. One un-landed upload must never be able to
     * decide the whole site's delivery — the verify passes if ANY candidate serves next-gen.
     */
    public static function pick_real_image_probes($limit = 3)
    {
        $out = [];
        if (!function_exists('get_posts')) return $out;
        if (!class_exists('WPC_Negotiated_Delivery') && defined('WPS_IC_DIR')
            && @file_exists(WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php')) {
            require_once WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php';
        }
        if (!class_exists('WPC_Negotiated_Delivery') || !method_exists('WPC_Negotiated_Delivery', 'build_probe_url')) {
            return $out;
        }
        $limit = max(1, min(5, (int) $limit));
        $seen = [];
        foreach (['image/jpeg', 'image/png'] as $mime) {
        $atts = get_posts([
            'post_type'      => 'attachment',
            'post_mime_type' => $mime,
            'post_status'    => 'inherit',
            'posts_per_page' => 12,
            'orderby'        => 'ID',
            'order'          => 'DESC',
            'fields'         => 'ids',
            'suppress_filters' => true,
        ]);
        foreach ((array) $atts as $id) {
            if (isset($seen[(int) $id])) continue;
            $seen[(int) $id] = true;
            $file = function_exists('get_attached_file') ? get_attached_file($id) : '';
            if (!$file || !@file_exists($file)) continue;
            $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($id) : [];
            if (!is_array($meta) || empty($meta['file'])) continue;
            $sub_file  = basename((string) $meta['file']);
            $best_area = PHP_INT_MAX;
            if (!empty($meta['sizes']) && is_array($meta['sizes'])) {
                foreach ($meta['sizes'] as $sz) {
                    if (empty($sz['file']) || empty($sz['width']) || empty($sz['height'])) continue;
                    $area = (int) $sz['width'] * (int) $sz['height'];
                    if ($area > 0 && $area < $best_area) { $best_area = $area; $sub_file = (string) $sz['file']; }
                }
            }
            $cdn_webp = (string) WPC_Negotiated_Delivery::build_probe_url($sub_file, $meta);
            if (!self::cdn_probe_url_negotiable($cdn_webp)) continue;
            $out[] = ['attachment_id' => (int) $id, 'cdn_webp_url' => $cdn_webp];
            if (count($out) >= $limit) break 2;
        }
        }
        return $out;
    }

    public static function pick_real_image_probe()
    {
        static $cache = false;
        if ($cache !== false) return $cache;
        $picked = self::pick_real_image_probes(1);
        $cache = !empty($picked[0]) ? $picked[0] : null;
        return $cache;
    }


    public static function wpc_ensure_selftest_image()
    {
        if (!function_exists('wp_get_upload_dir')) return false;
        $ud = wp_get_upload_dir();
        if (!is_array($ud) || empty($ud['basedir']) || empty($ud['baseurl'])) return false;
        $path = rtrim((string) $ud['basedir'], '/\\') . '/wpc-selftest.png';
        $url  = rtrim((string) $ud['baseurl'], '/')   . '/wpc-selftest.png';
        if (@file_exists($path) && @filesize($path) > 0) return ['path' => $path, 'url' => $url];
        // Generate it. GD is a WP requirement on virtually all hosts; if absent, fall back to a real image.
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng')) return false;
        if (!@is_writable((string) $ud['basedir'])) return false;
        $w = 400; $h = 300;
        $im = @imagecreatetruecolor($w, $h);
        if (!$im) return false;
        for ($x = 0; $x < $w; $x++) {
            $r   = (int) (255 * $x / $w);
            $col = imagecolorallocate($im, $r, 128, 255 - $r);
            imageline($im, $x, 0, $x, $h, $col);
        }
        $ok = @imagepng($im, $path);
        if (function_exists('imagedestroy')) imagedestroy($im);
        if (!$ok || !@file_exists($path) || @filesize($path) <= 0) return false;
        return ['path' => $path, 'url' => $url];
    }


    //  ORCHESTRATION — cache, re-verify on signature change, public API.


    /**
     * The resolved delivery tier for THIS site (cached). Safe-by-default: if the cache is stale
     * or the optimistic tiers aren't yet verified, returns the universal fallback and schedules
     * a verify, so we never serve via an unproven path.
     */
    public static function resolve($force = false)
    {
        $r = self::resolve_verbose($force);
        return $r['tier'];
    }

    public static function resolve_verbose($force = false)
    {
        $caps = self::gather_capabilities();
        $settings = defined('WPS_IC_SETTINGS') ? get_option(WPS_IC_SETTINGS) : [];
        $override = self::override_mechanism(is_array($settings) ? $settings : []);
        $sig  = self::env_signature($caps);
        $state = self::state_for_signature(function_exists('get_option') ? get_option(self::STATE_OPTION) : null, $caps, $sig);
        $fresh = is_array($state)
            && isset($state['sig']) && $state['sig'] === $sig
            && isset($state['at']) && (self::now() - (int) $state['at']) < self::VERIFY_TTL;

        // A verification inside the update window (or the grace after its end purge) reads an edge
        // that is being emptied and re-warmed, not this site's delivery: a probe minutes after an
        // upgrade answered webp on all three Accept variants and pinned the verdict false for the
        // whole TTL, dropping every page to <picture>. Keep the last verdict, verify afterwards.
        if (($force || !$fresh) && self::update_window_settles_at() > self::now()) {
            self::schedule_verify_after_update_window();
            // A probe inside the update window reads an edge our own purge is emptying, so the
            // last verdict is kept and the verification moves past the window. Sampled: every
            // request in the window takes this branch.
            if (function_exists('wpc_render_belt_note')) {
                wpc_render_belt_note('resolver-verify-held', ['why' => 'update-window', 'until' => (string) self::update_window_settles_at()], true);
            }
            $verify = (is_array($state) && isset($state['sig']) && $state['sig'] === $sig && isset($state['verify']))
                ? $state['verify'] : ['cdn' => null, 'htaccess' => null];
        } elseif ($force || !$fresh) {


            $is_cron      = defined('DOING_CRON') && DOING_CRON;
            $cold_pending = is_array($state) && isset($state['sig']) && $state['sig'] === $sig && !empty($state['cold']);
            if ($force || (self::can_verify_inline() && ($is_cron || !$cold_pending))) {
                $fresh_verify = self::run_verifications($caps);
                // Demote-hysteresis: don't drop a proven tier on a single failed probe.
                $persist = self::persist_after_verify($sig, $state, $fresh_verify);
                $persist['sig_version'] = 1;
                $persist['ihost'] = isset($caps['image_host']) ? (string) $caps['image_host'] : '';
                $verify  = $persist['verify'];
                $decided = self::resolve_tier_from($caps, $verify, $override);
                $persist['tier'] = $decided['tier'];
                $persist['reason'] = (string) $decided['reason'];
                $persist['warnings'] = array_values(array_filter((array) $decided['warnings'], 'is_string'));
                $persist['cf_unkeyed'] = !empty($caps['cf_unkeyed']);
                if (function_exists('update_option')) {
                    update_option(self::STATE_OPTION, $persist, false);
                }
            } else {
                self::schedule_verify();
                $verify = (is_array($state) && isset($state['sig']) && $state['sig'] === $sig && isset($state['verify']))
                    ? $state['verify'] : ['cdn' => null, 'htaccess' => null];
            }
        } else {
            $verify = isset($state['verify']) ? $state['verify'] : ['cdn' => null, 'htaccess' => null];
        }

        $out = self::resolve_tier_from($caps, $verify, $override);
        // A forced cdn/edge override is accepted on the orchestrator's witness although the
        // canary failed: the canary probes m:0/a: on the zapwp host, not what the page emits.
        // Sampled: the stored verdict answers the same on every request.
        if (!empty($out['warnings']) && function_exists('wpc_render_belt_note')) {
            foreach ((array) $out['warnings'] as $warning) {
                if (is_string($warning) && strpos($warning, '_orch_witness_soft_degrade') !== false) {
                    wpc_render_belt_note('resolver-soft-degrade', ['override' => (string) $override, 'tier' => (string) $out['tier_name']], true);
                }
            }
        }
        $out['capabilities'] = $caps;
        $out['ceiling'] = isset($caps['ceiling']) ? $caps['ceiling'] : 'off';
        $out['override'] = $override;
        $out['verify'] = $verify;
        $out['signature'] = $sig;


        self::maybe_purge_on_delivery_change($out['tier'], $verify, $caps);
        return $out;
    }


    private static function maybe_purge_on_delivery_change($tier, $verify, $caps)
    {


        $admin_ctx = (function_exists('is_admin') && is_admin())
            || (defined('WP_CLI') && WP_CLI)
            || (defined('DOING_CRON') && DOING_CRON)
            || (defined('REST_REQUEST') && REST_REQUEST);
        if (!$admin_ctx) return;
        if (function_exists('apply_filters') && !apply_filters('wpc_delivery_tier_purge_enabled', true)) return;
        if (!function_exists('get_option') || !function_exists('update_option')) return;

        $cdn_ok      = (isset($verify['cdn']['ok']) && $verify['cdn']['ok'] === true) ? '1' : '0';
        $ceiling     = isset($caps['ceiling']) ? (string) $caps['ceiling'] : 'off';
        $fingerprint = (string) $tier . ':' . $cdn_ok . ':' . $ceiling
            . ((function_exists('wpc_image_plain_on') && wpc_image_plain_on()) ? ':plain'
                : ((function_exists('wpc_image_names_nw') && wpc_image_names_nw()) ? ':names' : ''));

        $prev = get_option('wpc_delivery_applied_fp', null);
        if ($prev === null || $prev === false || $prev === '') {
            // First observation — record the current mode WITHOUT purging (nothing to invalidate yet).
            update_option('wpc_delivery_applied_fp', $fingerprint, false);
            return;
        }
        if ((string) $prev === $fingerprint) return;

        // Effective delivery mode genuinely changed → emitted markup differs → purge once + record.
        update_option('wpc_delivery_applied_fp', $fingerprint, false);
        if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
            wps_ic_cache::removeHtmlCacheFiles('all');
        } elseif (function_exists('do_action')) {
            wpc_purge_foreign_caches(false, 'delivery-resolver');
        }
        if (function_exists('error_log')) {
            error_log(sprintf('[WPC DeliveryTierPurge] delivery mode %s -> %s — full HTML cache purge', (string) $prev, $fingerprint));
        }
    }


    private static function persist_after_verify($sig, $prior_state, $fresh_verify)
    {
        $prior_for_sig = is_array($prior_state)
            && isset($prior_state['sig']) && $prior_state['sig'] === $sig
            && isset($prior_state['verify']) && is_array($prior_state['verify']);

        if ($prior_for_sig && (!isset($fresh_verify['cdn'])
                || (is_array($fresh_verify['cdn']) && (!array_key_exists('ok', $fresh_verify['cdn']) || $fresh_verify['cdn']['ok'] === null)))
            && isset($prior_state['verify']['cdn']) && is_array($prior_state['verify']['cdn'])) {
            $ht = isset($fresh_verify['htaccess']) && is_array($fresh_verify['htaccess']) ? $fresh_verify['htaccess'] : [];
            $keep_checked_at = false;
            if (isset($ht['ok']) && is_bool($ht['ok'])) {
                $prior_ht_ok = isset($prior_state['verify']['htaccess']['ok']) && $prior_state['verify']['htaccess']['ok'] === true;
                if ($ht['ok']) {
                    $prior_state['fails'] = 0;
                } elseif ($prior_ht_ok) {
                    $prior_state['fails'] = (int) (isset($prior_state['fails']) ? $prior_state['fails'] : 0) + 1;
                }
                if ($ht['ok'] || !$prior_ht_ok || $prior_state['fails'] >= self::VERIFY_FAIL_GRACE) {
                    $prior_state['verify']['htaccess'] = $ht;
                } else {
                    $keep_checked_at = true;
                }
            }
            $prior_state['held'] = 1;
            $prior_state['inconclusive'] = 1;
            $prior_state['at'] = $keep_checked_at ? (int) (isset($prior_state['at']) ? $prior_state['at'] : 0) : self::now();
            return $prior_state;
        }

        $prior_proven = $prior_for_sig && (
            (isset($prior_state['verify']['cdn']['ok']) && $prior_state['verify']['cdn']['ok'] === true)
            || (isset($prior_state['verify']['htaccess']['ok']) && $prior_state['verify']['htaccess']['ok'] === true)
        );

        $fresh_proven = (isset($fresh_verify['cdn']['ok']) && $fresh_verify['cdn']['ok'] === true)
            || (isset($fresh_verify['htaccess']['ok']) && $fresh_verify['htaccess']['ok'] === true);


        if (!$prior_proven && !$fresh_proven) {
            $fcdn = (isset($fresh_verify['cdn']) && is_array($fresh_verify['cdn'])) ? $fresh_verify['cdn'] : null;
            if (is_array($fcdn) && !empty($fcdn['inconsistent']) && !empty($fcdn['cf_cached'])) {
                $fcdn['ok'] = null;
                $fcdn['cf_url_keyed'] = true;
                return [
                    'sig'          => $sig,
                    'verify'       => ['cdn' => $fcdn, 'htaccess' => (isset($fresh_verify['htaccess']) ? $fresh_verify['htaccess'] : null)],
                    'at'           => self::now(),
                    'fails'        => 0,
                    'inconclusive' => 1,
                ];
            }
            // Cold miss (no-200 = the rendition is not warm yet) and a self-contradicting probe set
            // both describe the edge's state, not this site's: pending, with a short retry, never a
            // 12h negative that drops every page to <picture>.
            $cdn_cold_miss = is_array($fcdn) && array_key_exists('ok', $fcdn) && $fcdn['ok'] === false
                && ((isset($fcdn['detail']) && strpos((string) $fcdn['detail'], 'no-200') !== false)
                    || !empty($fcdn['inconsistent']));
            if ($cdn_cold_miss) {
                $cold = (int) ($prior_for_sig && isset($prior_state['cold']) ? $prior_state['cold'] : 0) + 1;
                if ($cold < self::VERIFY_COLD_GRACE) {
                    return [
                        'sig'    => $sig,
                        'verify' => ['cdn' => null, 'htaccess' => (isset($fresh_verify['htaccess']) ? $fresh_verify['htaccess'] : null)],
                        'at'     => 0,
                        'fails'  => 0,
                        'cold'   => $cold,
                    ];
                }
                // Stayed cold across VERIFY_COLD_GRACE re-verifies → genuinely unservable; fall through.
            }
        }

        if ($prior_proven && !$fresh_proven) {


            $prior_cdn_ok = isset($prior_state['verify']['cdn']['ok']) && $prior_state['verify']['cdn']['ok'] === true;
            $prior_ht_ok  = isset($prior_state['verify']['htaccess']['ok']) && $prior_state['verify']['htaccess']['ok'] === true;
            // A self-contradicting probe set is not a failure of the proven tier — it is the edge
            // answering from cache regardless of Accept — so it must not spend a demote credit.
            $cdn_failed = isset($fresh_verify['cdn']) && is_array($fresh_verify['cdn'])
                && array_key_exists('ok', $fresh_verify['cdn']) && $fresh_verify['cdn']['ok'] === false
                && empty($fresh_verify['cdn']['inconsistent']);
            $ht_failed  = isset($fresh_verify['htaccess']) && is_array($fresh_verify['htaccess'])
                && array_key_exists('ok', $fresh_verify['htaccess']) && $fresh_verify['htaccess']['ok'] === false;
            $proven_conclusively_failed = ($prior_cdn_ok && $cdn_failed) || ($prior_ht_ok && $ht_failed);

            if (!$proven_conclusively_failed) {


                return [
                    'sig'          => $sig,
                    'verify'       => $prior_state['verify'],
                    'at'           => (int) (isset($prior_state['at']) ? $prior_state['at'] : 0),
                    'fails'        => (int) (isset($prior_state['fails']) ? $prior_state['fails'] : 0),
                    'held'         => 1,
                    'inconclusive' => 1,
                ];
            }

            // Conclusive failure of the proven clean-URL tier.
            $fails = (int) (isset($prior_state['fails']) ? $prior_state['fails'] : 0) + 1;
            if ($fails < self::VERIFY_FAIL_GRACE) {
                // Hold last-good; keep 'at' stale so we keep re-verifying soon (not after the TTL).
                return [
                    'sig'    => $sig,
                    'verify' => $prior_state['verify'],
                    'at'     => (int) (isset($prior_state['at']) ? $prior_state['at'] : 0),
                    'fails'  => $fails,
                    'held'   => 1,
                ];
            }
            // Confirmed broken across VERIFY_FAIL_GRACE consecutive PROBED checks → accept demotion.
            return ['sig' => $sig, 'verify' => $fresh_verify, 'at' => self::now(), 'fails' => $fails];
        }

        // Passing re-verify, first proof, or real env change → take fresh, reset the counter.
        return ['sig' => $sig, 'verify' => $fresh_verify, 'at' => self::now(), 'fails' => 0];
    }

    private static function can_verify_inline()
    {
        if (defined('DOING_CRON') && DOING_CRON) return true;
        if (function_exists('is_admin') && is_admin() && !(defined('DOING_AJAX') && DOING_AJAX)) return true;
        return false;
    }

    private static function schedule_verify()
    {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')) return;
        if (!wp_next_scheduled('wpc_delivery_verify')) {
            wp_schedule_single_event(self::now() + 30, 'wpc_delivery_verify');
        }
    }

    /**
     * The timestamp from which probes measure the site again: the end of an open update window,
     * or UPDATE_WINDOW_GRACE past the end purge of the one that just closed. 0 when neither ran
     * recently, which is the normal state.
     */
    public static function update_window_settles_at()
    {
        if (!function_exists('get_option')) return 0;
        $settles_at = 0;
        $window_until = (int) get_option(self::UPDATE_WINDOW_OPTION, 0);
        // A value further out than any legitimate open is corrupt state, not a window.
        if ($window_until > self::now() && $window_until < self::now() + 3600) {
            $settles_at = $window_until + self::UPDATE_WINDOW_GRACE;
        }
        $window_ended = (int) get_option(self::UPDATE_WINDOW_END_OPTION, 0);
        if ($window_ended > 0 && $window_ended <= self::now() && $window_ended + self::UPDATE_WINDOW_GRACE > $settles_at) {
            $settles_at = $window_ended + self::UPDATE_WINDOW_GRACE;
        }
        return $settles_at;
    }

    /** Move the pending verification past the update window instead of burning it inside one. */
    private static function schedule_verify_after_update_window()
    {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')) return;
        $run_at = self::update_window_settles_at() + 15;
        $already = wp_next_scheduled('wpc_delivery_verify');
        if ($already && (int) $already >= $run_at) return;
        if ($already && function_exists('wp_unschedule_event')) {
            wp_unschedule_event((int) $already, 'wpc_delivery_verify');
        } elseif ($already) {
            return;
        }
        wp_schedule_single_event($run_at, 'wpc_delivery_verify');
    }

    /** Cron/manual hook target: force a fresh verification + cache write. */
    public static function cron_verify()
    {
        self::resolve_verbose(true);
    }

    private static function now()
    {
        return function_exists('current_time') ? (int) current_time('timestamp', true) : (defined('WPC_TEST_NOW') ? WPC_TEST_NOW : 0);
    }
}

if (function_exists('add_action')) {
    add_action('wpc_delivery_verify', ['WPC_Delivery_Resolver', 'cron_verify']);
    // Overdue single event: spawn on admin visits, throttled.
    add_action('admin_init', function () {
        $wpc_dvts = function_exists('wp_next_scheduled') ? wp_next_scheduled('wpc_delivery_verify') : false;
        if ($wpc_dvts && $wpc_dvts < time() - 600 && function_exists('spawn_cron') && !get_transient('wpc_dv_spawned')) {
            set_transient('wpc_dv_spawned', 1, 600);
            wpc_spawn_cron();
        }
    });
}

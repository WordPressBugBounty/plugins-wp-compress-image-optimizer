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
    const OBSERVED_TIER_OPTION = 'wpc_delivery_observed_tier';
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

    const ZONE_READY_OPTION = 'wpc_zone_ready';
    const ZONE_READY_EVENT = 'wpc_zone_ready_probe';
    const ZONE_READY_FAIL_OPEN = 1800;
    const ZONE_READY_BACKOFF_FIRST = 30;
    const ZONE_READY_BACKOFF_MAX = 300;
    const ZONE_READY_CLAIM_OPTION = 'wpc_zone_ready_claim';
    const ZONE_READY_SERVED_OPTION = 'wpc_zone_ready_served';
    private static $zone_ready_ignored = false;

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

    public static function stored_tier($state = null)
    {
        if (!is_array($state)) {
            $state = get_option(self::STATE_OPTION, []);
            if (!is_array($state)) $state = [];
        }
        if (isset($state['tier']) && is_int($state['tier']) && in_array($state['tier'], [0, 1, 2, 3], true)) {
            return self::tier_name($state['tier']);
        }
        $observed = get_option(self::OBSERVED_TIER_OPTION, '');
        return self::tier_name(is_scalar($observed) && in_array((string) $observed, ['0', '1', '2', '3'], true)
            ? (int) $observed : self::fingerprint_tier(get_option('wpc_delivery_applied_fp', '')));
    }

    private static function fingerprint_tier($fingerprint)
    {
        return is_string($fingerprint) && preg_match('/^([0-3]):[01]:(?:off|webp|avif)(?::(?:plain|names))?$/D', $fingerprint, $match)
            ? (int) $match[1] : -1;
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

    public static function evaluate_cdn_probes($probes, &$inputs = null)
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


            $cfc_w    = (defined('WPS_IC_CF_CNAME') && function_exists('get_option')) ? trim((string) wpc_delivery_read_option($inputs, WPS_IC_CF_CNAME, '')) : '';
            $cf_set_w = (defined('WPS_IC_CF') && function_exists('get_option')) ? wpc_delivery_read_option($inputs, WPS_IC_CF) : false;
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

    public static function effective_ceiling($settings, &$inputs = null)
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
            if (!self::ceiling_reader_on($inputs) || !function_exists('wpc_setting_chosen')) {
                return $ceiling;
            }
            if (!$gw && wpc_setting_chosen('generate_webp', $inputs)) {
                return 'off';
            }
            if ($ceiling === 'avif' && !$pa && wpc_setting_chosen('picture_avif', $inputs)) {
                return 'webp';
            }
        } finally {
            $reading = false;
        }
        return $ceiling;
    }

    public static function cohort_ceiling($settings = null, &$inputs = null)
    {
        if (!self::ceiling_reader_on($inputs)) {
            return '';
        }
        if ($inputs !== null && is_array($settings) && defined('WPS_IC_SETTINGS')) {
            wpc_delivery_record_option($inputs, WPS_IC_SETTINGS, $settings,
                [self::NEXTGEN_OPTION => true, 'generate_webp' => true, 'picture_avif' => true]);
        }
        $s = is_array($settings) ? $settings : (function_exists('get_option') && defined('WPS_IC_SETTINGS')
            ? wpc_delivery_read_option($inputs, WPS_IC_SETTINGS) : []);
        $s = is_array($s) ? $s : [];
        $mode_set = isset($s[self::NEXTGEN_OPTION]) && $s[self::NEXTGEN_OPTION] !== '';
        $gw = !empty($s['generate_webp']) && (string) $s['generate_webp'] === '1';
        if (!$mode_set && !$gw && !(function_exists('wpc_setting_chosen') && wpc_setting_chosen('generate_webp', $inputs))) {
            return '';
        }
        return self::effective_ceiling($s, $inputs);
    }

    public static function cohort_mode($settings)
    {
        $map = ['avif' => 'auto', 'webp' => 'webp', 'off' => 'off'];
        $c = self::cohort_ceiling($settings);
        return isset($map[$c]) ? $map[$c] : '';
    }

    public static function format_barred($format, $settings = null, &$inputs = null)
    {
        $c = self::cohort_ceiling($settings, $inputs);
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

    public static function ceiling_reader_on(&$inputs = null)
    {
        if (defined('WPC_NEXTGEN_CEILING_READER_OFF') && WPC_NEXTGEN_CEILING_READER_OFF) {
            return false;
        }
        $on = function_exists('wpc_policy_cohort') && (int) wpc_policy_cohort('nextgen_ceiling_reader', $inputs) === 1;
        $enabled = function_exists('apply_filters') ? (bool) apply_filters('wpc_nextgen_ceiling_reader', $on) : $on;
        if ($inputs !== null) wpc_delivery_record_decision($inputs, 'wpc_nextgen_ceiling_reader', $on, $enabled);
        return $enabled;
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

    public static function single_url_format_mode($settings = null, &$inputs = null)
    {
        $s = $settings === null && defined('WPS_IC_SETTINGS') ? wpc_delivery_read_option($inputs, WPS_IC_SETTINGS) : $settings;
        if ($inputs !== null && $settings !== null && defined('WPS_IC_SETTINGS')) {
            wpc_delivery_record_option($inputs, WPS_IC_SETTINGS, $settings, ['single-url-image-format' => true]);
        }
        $mode = is_array($s) && isset($s['single-url-image-format']) && is_string($s['single-url-image-format']) ? $s['single-url-image-format'] : 'auto';
        $modes = ['auto', 'same-ext', 'webp', 'avif'];
        if (!in_array($mode, $modes, true)) $mode = 'auto';
        $baseline = $mode;
        $mode = apply_filters('wpc_single_url_image_format', $mode);
        $mode = in_array($mode, $modes, true) ? $mode : 'auto';
        if ($inputs !== null) wpc_delivery_record_decision($inputs, 'wpc_single_url_image_format', $baseline, $mode);
        return $mode;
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
    public static function negotiated_cache_policy(&$why = null, &$inputs = null)
    {
        $settings = function_exists('get_option') && defined('WPS_IC_SETTINGS') ? wpc_delivery_read_option($inputs, WPS_IC_SETTINGS) : [];
        if (is_array($settings) && isset($settings[WPC_NEGOTIATED_PUBLIC_SETTING])
            && (string) $settings[WPC_NEGOTIATED_PUBLIC_SETTING] === '1') {
            $why = 'setting';
            return 'shared-ok';
        }
        if (self::cf_vary_images_witnessed($inputs)) {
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
    public static function cf_vary_images_witnessed(&$inputs = null)
    {
        if (defined('WPC_CF_VARY_IMAGES_OFF') && WPC_CF_VARY_IMAGES_OFF) return false;
        if (!function_exists('get_option') || !defined('WPS_IC_CF')) return false;
        $witness = wpc_delivery_read_option($inputs, WPC_CF_VARY_IMAGES_OPTION);
        $cf = wpc_delivery_read_option($inputs, WPS_IC_CF);
        if (!is_array($witness) || !is_array($cf) || empty($cf['token']) || empty($cf['zone'])
            || !isset($witness['zone']) || (string) $witness['zone'] !== (string) $cf['zone']) {
            return false;
        }
        $maxAge = (int) apply_filters('wpc_cf_vary_witness_max_age', self::CF_VARY_WITNESS_MAX_AGE);
        if ($inputs !== null) wpc_delivery_record_decision($inputs, 'wpc_cf_vary_witness_max_age', self::CF_VARY_WITNESS_MAX_AGE, $maxAge);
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
    public static function gather_capabilities(&$stored_settings = null, &$inputs = null)
    {
        self::capture_server_software();
        $stored_settings = defined('WPS_IC_SETTINGS') ? wpc_delivery_read_option($inputs, WPS_IC_SETTINGS) : null;
        $settings = $stored_settings;
        if (!is_array($settings)) $settings = [];
        $host = function_exists('parse_url') ? (string) parse_url(self::site_url(), PHP_URL_HOST) : '';
        // ONE control drives format: ceiling = off | webp | avif. Mechanism is resolver-owned.
        $ceiling = self::effective_ceiling($settings, $inputs);
        $nextgen_on = ($ceiling !== 'off');
        return [
            'cdn_on'            => self::is_cdn_on($settings),
            'edge_available'    => self::is_edge_available($inputs),
            'edge_origin_opt_in'=> (!empty($settings[self::EDGE_ORIGIN_OPTION]) && (string) $settings[self::EDGE_ORIGIN_OPTION] === '1'),
            'orch_native_accept_vary' => self::orch_nav_signal($inputs),
            'cdn_disabled'      => (function_exists('wpc_v2_zone_cdn_disabled') && wpc_v2_zone_cdn_disabled($inputs))
                || (function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed($inputs)),
            'auto_disabled'     => (function_exists('wpc_v2_zone_auto_disabled') && wpc_v2_zone_auto_disabled($inputs)),
            'is_apache'         => self::is_apache(null, $inputs),
            'htaccess_writable' => self::htaccess_writable(),
            'has_variants'      => $nextgen_on,


            'picture_allowed'   => self::picture_allowed($nextgen_on, $inputs),
            'generate_webp'     => $nextgen_on,
            'ceiling'           => $ceiling,
            'format_mode'       => self::single_url_format_mode($settings, $inputs),
            'plain_paths'       => function_exists('wpc_image_plain_on') && wpc_image_plain_on(),
            'avif_enabled'      => ($ceiling === 'avif'),
            'host'              => $host,
            'cf_unkeyed'        => self::cf_edge_closed($inputs),
            'image_host'        => self::image_cdn_host($inputs),
        ];
    }

    private static function site_url()
    {
        return function_exists('site_url') ? site_url() : '';
    }

    private static function picture_allowed($nextgen_on, &$inputs)
    {
        $baseline = $nextgen_on && (string) wpc_delivery_read_option($inputs, 'wpc_picture_compat', '1') !== '0';
        $allowed = apply_filters('wpc_picture_allowed', $baseline);
        if ($inputs !== null) wpc_delivery_record_decision($inputs, 'wpc_picture_allowed', $baseline, (bool) $allowed);
        return $allowed;
    }

    /**
     * Does Cloudflare deliver the images directly with nothing saying its edge keys a body by Accept
     * (negotiated_cache_policy: the owner's opt-out or the Vary for Images witness)? The one answer
     * behind the capability cf_unkeyed; whoever turns a single URL's format into one body per
     * Accept asks it too (wps_rewriteLogic::wpc_single_url_format).
     */
    public static function cf_edge_closed(&$inputs = null)
    {
        return self::cf_delivers_images($inputs) && self::negotiated_cache_policy($why, $inputs) !== 'shared-ok';
    }

    /** Do the images ride the Cloudflare cname: Cloudflare's CDN switch on and a cname stored (defines.php, loaded by every lane). */
    private static function cf_delivers_images(&$inputs = null)
    {
        return function_exists('wpc_cf_cname_emit_host') && wpc_cf_cname_emit_host($inputs) !== '';
    }

    /** The host the image URLs are emitted on ('' when none is configured). */
    private static function image_cdn_host(&$inputs)
    {
        if (!class_exists('WPC_Negotiated_Delivery') && defined('WPS_IC_DIR')
            && @file_exists(WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php')) {
            require_once WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php';
        }
        return (class_exists('WPC_Negotiated_Delivery') && method_exists('WPC_Negotiated_Delivery', 'cdn_host'))
            ? (string) WPC_Negotiated_Delivery::cdn_host($inputs) : '';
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
    private static function is_edge_available(&$inputs)
    {
        if (!function_exists('get_option')) return false;
        return !empty(wpc_delivery_read_option($inputs, 'ic_cdn_zone_name')) || !empty(wpc_delivery_read_option($inputs, 'ic_custom_cname'));
    }


    public static function orch_nav_signal(&$inputs = null)
    {
        if (!function_exists('get_option') || !function_exists('wpc_v2_get_zone_id')) return null;
        $sk = function_exists('sanitize_key');


        $zone = (string) wpc_v2_get_zone_id($inputs);
        if ($zone !== '') {
            $v = wpc_delivery_read_option($inputs, 'wpc_v2_orch_nav_' . ($sk ? sanitize_key($zone) : $zone), null);
            if ($v !== null && $v !== false && $v !== '') {
                return ($v === '1' || $v === 1 || $v === true);
            }
        }


        if (function_exists('wpc_v2_orch_witness_cname_keys')) {
            foreach (wpc_v2_orch_witness_cname_keys($inputs) as $cn) {
                $v = wpc_delivery_read_option($inputs, 'wpc_v2_orch_nav_' . ($sk ? sanitize_key($cn) : $cn), null);
                if ($v !== null && $v !== false && $v !== '') {
                    return ($v === '1' || $v === 1 || $v === true);
                }
            }
        }
        return null;
    }

    private static function is_apache($software = null, &$inputs = null)
    {
        if ($software === null) {
            $software = (string) ($_SERVER['SERVER_SOFTWARE'] ?? '');
            if ($software === '' && function_exists('get_option')) {
                $software = (string) wpc_delivery_read_option($inputs, 'wpc_server_software', '');
            }
        }
        $sw = strtolower($software);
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
    public static function run_verifications($caps, &$inputs = null)
    {
        $verify = ['cdn' => null, 'htaccess' => null];
        $test = self::pick_test_image($inputs);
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
            ], $inputs);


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
    public static function pick_test_image(&$inputs = null)
    {
        static $cache = false;
        static $probe_inputs = [];
        if ($cache === false) {
            $cache = null;
            $cache = self::find_test_image($probe_inputs);
        }
        if ($inputs !== null) $inputs = array_merge($inputs, $probe_inputs);
        return $cache;
    }

    private static function find_test_image(&$inputs)
    {
        if (!function_exists('get_posts')) return null;

        if (!class_exists('WPC_Negotiated_Delivery') && defined('WPS_IC_DIR')
            && @file_exists(WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php')) {
            require_once WPS_IC_DIR . 'addons/cdn/negotiated-delivery.php';
        }


        $origin_only = null;
        $st = self::wpc_ensure_selftest_image();
        if (is_array($st) && !empty($st['url'])
            && class_exists('WPC_Negotiated_Delivery') && method_exists('WPC_Negotiated_Delivery', 'build_probe_url')) {
            $st_webp = (string) WPC_Negotiated_Delivery::build_probe_url('wpc-selftest.png', ['file' => 'wpc-selftest.png'], $inputs);
            if (!self::cdn_probe_url_negotiable($st_webp)) $st_webp = '';
            if ($st_webp !== '' && $st_webp !== $st['url']) {
                return ['attachment_id' => 0, 'origin_jpg_url' => $st['url'], 'cdn_webp_url' => $st_webp, 'local_variant' => false, 'selftest' => true];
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
                    $cdn_webp = WPC_Negotiated_Delivery::build_probe_url(basename((string) $meta['file']), $meta, $inputs);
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
            if ($has_local) return $entry;


            if ($fallback === null) $fallback = $entry;
        }
        if ($fallback !== null) break;
        }
        return $fallback !== null ? $fallback : $origin_only;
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
        $fingerprint_context = (function_exists('is_admin') && is_admin())
            || (defined('WP_CLI') && WP_CLI)
            || (defined('DOING_CRON') && DOING_CRON)
            || (defined('REST_REQUEST') && REST_REQUEST);
        $initial_rows = $fingerprint_context ? wpc_delivery_stored_options([WPC_POLICY_OPTION, self::STATE_OPTION]) : null;
        $legacy_fingerprint = (int) ($initial_rows[WPC_POLICY_OPTION]['cohorts']['off_fp_settled_only'] ?? 0) === 1;
        $inputs = $fingerprint_context && !$legacy_fingerprint ? [] : null;
        $caps = self::gather_capabilities($cap_settings, $inputs);
        $settings = defined('WPS_IC_SETTINGS') ? wpc_delivery_read_option($inputs, WPS_IC_SETTINGS) : [];
        $override = self::override_mechanism(is_array($settings) ? $settings : []);
        $sig  = self::env_signature($caps);
        $prior_state = function_exists('get_option') ? get_option(self::STATE_OPTION) : null;
        $state_settled = $initial_rows !== null && $prior_state === ($initial_rows[self::STATE_OPTION] ?? false);
        $state = self::state_for_signature($prior_state, $caps, $sig);
        $fresh = is_array($state)
            && isset($state['sig']) && $state['sig'] === $sig
            && isset($state['at']) && (self::now() - (int) $state['at']) < self::VERIFY_TTL;

        // A verification inside the update window (or the grace after its end purge) reads an edge
        // that is being emptied and re-warmed, not this site's delivery: a probe minutes after an
        // upgrade answered webp on all three Accept variants and pinned the verdict false for the
        // whole TTL, dropping every page to <picture>. Keep the last verdict, verify afterwards.
        if (($force || !$fresh) && self::update_window_settles_at($inputs) > self::now()) {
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
                $fresh_verify = self::run_verifications($caps, $inputs);
                // Demote-hysteresis: don't drop a proven tier on a single failed probe.
                $persist = self::persist_after_verify($sig, $state, $fresh_verify);
                $persist['sig_version'] = 1;
                $persist['ihost'] = isset($caps['image_host']) ? (string) $caps['image_host'] : '';
                $verify  = $persist['verify'];
                if ($inputs !== null && self::has_verification($verify)) {
                    $plain = wpc_image_plain_resolve('stored_inputs');
                    $settled = wpc_delivery_context_settled() && $state_settled && $plain !== null
                        && self::fingerprint_stored_inputs(array_merge($inputs, $plain['options'])) !== null;
                    if (!$settled || (!empty($state['fp_unsettled']) && $verify !== $fresh_verify)) {
                        $persist['fp_unsettled'] = true;
                    } else {
                        unset($persist['fp_unsettled']);
                    }
                }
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


        if ($fingerprint_context) {
            self::maybe_purge_on_delivery_change($out['tier'], $verify, $caps, $settings === $cap_settings ? $settings : null,
                $inputs, $state_settled, $legacy_fingerprint);
        }
        return $out;
    }

    private static function fingerprint_stored_inputs(array $inputs, array $names = [])
    {
        $network_names = [];
        $transients = [];
        $multisite = function_exists('is_multisite') && is_multisite();
        foreach ($inputs as $input) {
            if (isset($input['filter'])) {
                if ($input['value'] !== $input['baseline']) return null;
            } elseif (isset($input['transient'])) {
                $transients[$input['transient']][] = $input['value'];
            } elseif ($multisite && $input['network']) {
                $network_names[] = $input['option'];
            } else {
                $names[] = $input['option'];
            }
        }
        $cached_transients = $transients && function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache();
        if (!$cached_transients) {
            foreach ($transients as $key => $values) {
                $names[] = '_transient_' . $key;
                $names[] = '_transient_timeout_' . $key;
            }
        }
        $stored = wpc_delivery_stored_options($names);
        $network = $network_names ? wpc_delivery_stored_options($network_names, true) : [];
        if ($stored === null || $network === null) return null;

        foreach ($inputs as $input) {
            if (!isset($input['option'])) continue;
            $name = $input['option'];
            $rows = $multisite && $input['network'] ? $network : $stored;
            if (!array_key_exists($name, $rows)) return null;
            $raw = $rows[$name];
            if ($input['keys'] !== null && is_array($raw)) $raw = array_intersect_key($raw, $input['keys']);
            if (!wpc_delivery_option_values_match($input['value'], $raw)) return null;
        }
        foreach ($transients as $key => $values) {
            $raw = wpc_delivery_stored_transient($key, $stored, $cached_transients);
            if (!in_array($raw, ['ok', 'down'], true)) return null;
            foreach ($values as $value) {
                if ($value !== $raw) return null;
            }
        }
        return $stored;
    }

    private static function has_verification($verify)
    {
        return is_bool($verify['cdn']['ok'] ?? null) || is_bool($verify['htaccess']['ok'] ?? null);
    }

    private static function fingerprint_inputs_settled($tier, $verify, $caps, $settings, array $inputs, &$previous)
    {
        if (!wpc_delivery_context_settled() || !is_array($settings) || !isset($settings['live-cdn'])
            || (!isset($settings['generate_webp']) && !in_array(strtolower((string) ($settings[self::NEXTGEN_OPTION] ?? '')), ['auto', 'webp', 'off'], true))
            || !function_exists('wpc_policy')
            || !function_exists('wpc_image_plain_resolve')
            || !function_exists('wpc_v2_zone_cdn_suppressed')) {
            return false;
        }

        $effective = wpc_policy(false, $inputs);
        $plain = wpc_image_plain_resolve('stored_inputs');
        if ($plain === null || $plain['on'] !== $caps['plain_paths']) return false;
        $inputs = array_merge($inputs, $plain['options']);
        $stored = self::fingerprint_stored_inputs($inputs, [self::STATE_OPTION, 'wpc_delivery_applied_fp',
            'wpc_server_software', 'wps_ic_allow_live']);
        if ($stored === null) return false;

        $policy = $stored[WPC_POLICY_OPTION] ?? null;
        if (!in_array($policy['serve'] ?? null, ['edge', 'origin'], true) || ($effective['source'] ?? '') !== 'orchestrator') {
            return false;
        }
        $local = $stored[WPC_POLICY_LOCAL_OPTION] ?? null;
        $serve = ($local['serve'] ?? '') === 'origin' ? 'origin' : $policy['serve'];
        if (($effective['serve'] ?? null) !== $serve) return false;
        foreach (['plain_paths', 'nextgen_ceiling_reader'] as $name) {
            if ((int) ($effective['cohorts'][$name] ?? 0) !== (int) ($policy['cohorts'][$name] ?? 0)) return false;
        }

        if ($plain['cohort'] !== (int) ($policy['cohorts']['plain_paths'] ?? 0)) return false;
        if (empty($_SERVER['SERVER_SOFTWARE']) && !function_exists('apache_get_modules')) {
            $software = $stored['wpc_server_software'] ?? null;
            if (!is_string($software) || $software === '') return false;
        }
        if (!empty($caps['cdn_on']) || !empty($caps['edge_origin_opt_in'])) {
            if (empty($caps['image_host'])) return false;
            if ($serve === 'edge' && !isset($stored['wps_ic_allow_live'])) return false;
        }

        $cdn_ok = $verify['cdn']['ok'] ?? null;
        $htaccess_ok = $verify['htaccess']['ok'] ?? null;
        if (($tier !== self::TIER_JPEG || $caps['ceiling'] !== 'off')
            && ((self::edge_usable($caps) && !is_bool($cdn_ok))
                || (!empty($caps['is_apache']) && !empty($caps['htaccess_writable']) && !is_bool($htaccess_ok)))) {
            return false;
        }
        if (self::has_verification($verify) && (!empty($stored[self::STATE_OPTION]['fp_unsettled'])
            || ($stored[self::STATE_OPTION]['verify'] ?? null) !== $verify)) return false;
        $previous = $stored['wpc_delivery_applied_fp'] ?? null;
        return true;
    }

    private static function sync_observed_tier($tier, $applied)
    {
        $observed = get_option(self::OBSERVED_TIER_OPTION, '');
        if (self::fingerprint_tier($applied) === $tier) {
            if ($observed !== '') delete_option(self::OBSERVED_TIER_OPTION);
        } elseif (!wpc_delivery_option_values_match($observed, $tier)) {
            update_option(self::OBSERVED_TIER_OPTION, (string) $tier, false);
        }
    }

    private static function maybe_purge_on_delivery_change($tier, $verify, $caps, $settings, $inputs, $state_settled, $legacy)
    {
        if (function_exists('apply_filters') && !apply_filters('wpc_delivery_tier_purge_enabled', true)) return;
        if (!function_exists('get_option') || !function_exists('update_option')) return;
        if ($legacy) {
            $prev = get_option('wpc_delivery_applied_fp', null);
        } elseif (!$state_settled || !self::fingerprint_inputs_settled($tier, $verify, $caps, $settings, $inputs, $prev)) {
            self::sync_observed_tier($tier, get_option('wpc_delivery_applied_fp', ''));
            return;
        }

        $cdn_ok      = (isset($verify['cdn']['ok']) && $verify['cdn']['ok'] === true) ? '1' : '0';
        $ceiling     = isset($caps['ceiling']) ? (string) $caps['ceiling'] : 'off';
        $fingerprint = (string) $tier . ':' . $cdn_ok . ':' . $ceiling
            . ((function_exists('wpc_image_plain_on') && wpc_image_plain_on()) ? ':plain'
                : ((function_exists('wpc_image_names_nw') && wpc_image_names_nw()) ? ':names' : ''));

        if ((string) $prev === $fingerprint) {
            self::sync_observed_tier($tier, $prev);
            return;
        }

        $written = update_option('wpc_delivery_applied_fp', $fingerprint, false);
        if ($written) self::sync_observed_tier($tier, $fingerprint);
        if ((!$written && !$legacy) || $prev === null || $prev === false || $prev === '') return;
        self::purge_pages_for_delivery();
        if (function_exists('error_log')) {
            error_log(sprintf('[WPC DeliveryTierPurge] delivery mode %s -> %s — full HTML cache purge', (string) $prev, $fingerprint));
        }
    }

    private static function purge_pages_for_delivery()
    {
        if (class_exists('wps_ic_cache') && method_exists('wps_ic_cache', 'removeHtmlCacheFiles')) {
            wps_ic_cache::removeHtmlCacheFiles('all');
        } elseif (function_exists('do_action')) {
            wpc_purge_foreign_caches(false, 'delivery-resolver');
        }
    }

    public static function zone_ready_state(&$inputs = null)
    {
        if (!function_exists('get_option')) return null;
        $state = get_option(self::ZONE_READY_OPTION, false);
        if ($state !== false) wpc_delivery_record_option($inputs, self::ZONE_READY_OPTION, $state);
        return is_array($state) && isset($state['zone'], $state['seen_at']) ? $state : null;
    }

    public static function zone_ready_wanted(&$inputs = null)
    {
        if (!function_exists('get_option') || !defined('WPS_IC_SETTINGS')) return false;
        $settings = wpc_delivery_read_option($inputs, WPS_IC_SETTINGS, []);
        if (!is_array($settings) || empty($settings['live-cdn']) || $settings['live-cdn'] != '1') return false;
        $allowed = wpc_delivery_read_option($inputs, 'wps_ic_allow_live', 'unset');
        return $allowed === 'unset' || (bool) $allowed;
    }

    public static function zone_ready(&$inputs = null)
    {
        if (!function_exists('get_option') || self::$zone_ready_ignored) return true;
        $ready = true;
        $cohort = function_exists('wpc_policy_cohort') ? (int) wpc_policy_cohort('off_zone_ready_gate', $inputs) : 0;
        $gate = !function_exists('apply_filters') || (bool) apply_filters('wpc_zone_ready_gate', true);
        wpc_delivery_record_decision($inputs, 'wpc_zone_ready_gate', true, $gate);
        if ($cohort !== 1 && $gate) {
            $zone = self::zone_ready_norm(wpc_delivery_read_option($inputs, 'ic_cdn_zone_name', ''));
            $state = self::zone_ready_state($inputs);
            if ($zone !== '' && $state !== null && (string) $state['zone'] === $zone
                && empty($state['ready_at']) && self::now() < (int) $state['seen_at'] + self::ZONE_READY_FAIL_OPEN
                && self::zone_ready_wanted($inputs)) {
                $ready = false;
            }
        }
        return $ready;
    }

    private static function zone_ready_gate_enabled()
    {
        return (!function_exists('wpc_policy_cohort') || (int) wpc_policy_cohort('off_zone_ready_gate') !== 1)
            && (!function_exists('apply_filters') || (bool) apply_filters('wpc_zone_ready_gate', true));
    }

    public static function zone_ready_holds_alone()
    {
        if (self::zone_ready()) return false;
        self::$zone_ready_ignored = true;
        try {
            $other = function_exists('wpc_v2_zone_cdn_suppressed') && wpc_v2_zone_cdn_suppressed();
        } finally {
            self::$zone_ready_ignored = false;
        }
        return !$other;
    }

    public static function zone_ready_backoff($failures)
    {
        $failures = max(1, (int) $failures);
        return (int) min(self::ZONE_READY_BACKOFF_MAX, self::ZONE_READY_BACKOFF_FIRST * pow(2, min($failures - 1, 8)));
    }

    public static function zone_ready_norm($zone)
    {
        $zone = preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', trim((string) $zone));
        return strtolower(trim((string) strtok($zone, '/')));
    }

    public static function zone_ready_note_added($option, $value = '')
    {
        self::zone_ready_note($value);
    }

    public static function zone_ready_note_updated($old = '', $value = '')
    {
        $old = self::zone_ready_norm($old);
        $new = self::zone_ready_norm($value);
        if ($old === $new) return;
        if ($old !== '') self::zone_ready_remember_served($old);
        self::zone_ready_note($new);
    }

    public static function zone_ready_note_deleted($option = '')
    {
        if ($option !== 'ic_cdn_zone_name') return;
        $old = self::zone_ready_norm(function_exists('get_option') ? get_option('ic_cdn_zone_name', '') : '');
        if ($old !== '') self::zone_ready_remember_served($old);
    }

    private static function zone_ready_served()
    {
        $served = function_exists('get_option') ? get_option(self::ZONE_READY_SERVED_OPTION, []) : [];
        return is_array($served) ? array_values(array_filter(array_map('strval', $served))) : [];
    }

    private static function zone_ready_known($zone)
    {
        if (in_array($zone, self::zone_ready_served(), true)) return true;
        $canary = (string) get_option('wpc_v2_cdn_canary', '');
        return $canary !== '' && self::zone_ready_norm($canary) === $zone;
    }

    private static function zone_ready_pending($state, $zone = '')
    {
        return $state !== null && (string) $state['zone'] === $zone
            && empty($state['ready_at']) && self::now() < (int) $state['seen_at'] + self::ZONE_READY_FAIL_OPEN;
    }

    private static function zone_ready_remember_served($zone)
    {
        if (!function_exists('update_option') || $zone === '') return;
        if (self::zone_ready_pending(self::zone_ready_state(), $zone)) return;
        $served = self::zone_ready_served();
        if (in_array($zone, $served, true)) return;
        $served[] = $zone;
        update_option(self::ZONE_READY_SERVED_OPTION, array_slice($served, -8), true);
    }

    private static function zone_ready_note($zone)
    {
        if (!function_exists('update_option')) return;
        $zone = self::zone_ready_norm($zone);
        if ($zone === '') return;
        if (self::zone_ready_known($zone)) return;
        $state = self::zone_ready_state();
        if ($state !== null && (string) $state['zone'] === $zone) return;
        $now = self::now();
        $next = [
            'zone' => $zone, 'seen_at' => $now, 'ver' => defined('WPC_PLUGIN_VERSION') ? (string) WPC_PLUGIN_VERSION : '',
            'tries' => 0, 'ready_at' => 0, 'code' => 0, 'via' => '',
        ];
        if ($state !== null && empty($state['ready_at']) && $now < (int) $state['seen_at'] + self::ZONE_READY_FAIL_OPEN) {
            $held = (int) ($state['held_from'] ?? 0);
            $next['held_from'] = $held > 0 ? min($held, (int) $state['seen_at']) : (int) $state['seen_at'];
        }
        if (function_exists('delete_option')) delete_option(self::ZONE_READY_CLAIM_OPTION);
        update_option(self::ZONE_READY_OPTION, $next, true);
        if (self::zone_ready_wanted()) self::zone_ready_schedule($now);
    }

    public static function zone_ready_wake()
    {
        if (!function_exists('get_option')) return;
        $zone = self::zone_ready_norm(get_option('ic_cdn_zone_name', ''));
        if ($zone === '' || !self::zone_ready_wanted()) return;
        if (!self::zone_ready_pending(self::zone_ready_state(), $zone)) return;
        self::zone_ready_schedule(self::now());
    }

    private static function zone_ready_schedule($at)
    {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')) return;
        if (!wp_next_scheduled(self::ZONE_READY_EVENT)) {
            wp_schedule_single_event((int) $at, self::ZONE_READY_EVENT);
        }
    }

    public static function zone_ready_object()
    {
        $zone = function_exists('get_option') ? self::zone_ready_norm(get_option('ic_cdn_zone_name', '')) : '';
        if ($zone === '') return null;
        $upload = self::zone_ready_upload_url();
        $path = $upload === '' ? null : parse_url($upload, PHP_URL_PATH);
        if (!is_string($path) || $path === '' || $path[0] !== '/') return null;
        return ['url' => 'https://' . $zone . $path];
    }

    private static function zone_ready_upload_url()
    {
        $canary = (string) get_option('wpc_v2_cdn_canary', '');
        if ($canary !== '' && preg_match('#^https?://[^/]+/m:0/a:(https?://.+)$#', $canary, $m)) {
            $local = function_exists('wpc_nextgen_url_to_path') ? (string) wpc_nextgen_url_to_path($m[1]) : '';
            if ($local !== '' && @is_file($local)) return $m[1];
        }
        if (!function_exists('get_posts') || !function_exists('wp_get_attachment_url')) return '';
        $ids = get_posts(['post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 20, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC', 'suppress_filters' => true]);
        foreach ((array) $ids as $id) {
            $file = function_exists('get_attached_file') ? get_attached_file($id) : '';
            $url = $file && @is_file($file) ? wp_get_attachment_url($id) : '';
            if ($url) return (string) $url;
        }
        return '';
    }

    private static function zone_ready_fetch($url)
    {
        $res = ['code' => 0, 'ctype' => '', 'len' => 0, 'body' => ''];
        if (!function_exists('wp_remote_get')) return $res;
        $resp = wp_remote_get($url, [
            'timeout'             => 5,
            'redirection'         => 0,
            'sslverify'           => function_exists('wpc_service_sslverify') ? wpc_service_sslverify($url) : false,
            'limit_response_size' => 8192,
            'headers'             => ['Accept' => '*/*'],
        ]);
        if (function_exists('is_wp_error') && is_wp_error($resp)) return $res;
        $body = (string) wp_remote_retrieve_body($resp);
        $res['code']  = (int) wp_remote_retrieve_response_code($resp);
        $res['ctype'] = strtolower(trim((string) wp_remote_retrieve_header($resp, 'content-type')));
        $res['len']   = strlen($body);
        $res['body']  = substr($body, 0, 8192);
        return $res;
    }

    public static function zone_ready_proof(array $res)
    {
        return (int) $res['code'] === 200 && (int) $res['len'] >= 1 && strpos((string) $res['ctype'], 'image/') === 0;
    }

    private static function zone_ready_reload()
    {
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete(self::ZONE_READY_OPTION, 'options');
            wp_cache_delete('alloptions', 'options');
        }
        return self::zone_ready_state();
    }

    private static function zone_ready_same($state, array $other)
    {
        return $state !== null && (string) $state['zone'] === (string) $other['zone'] && (int) $state['seen_at'] === (int) $other['seen_at'];
    }

    public static function cron_zone_ready()
    {
        $state = self::zone_ready_state();
        if ($state === null || !empty($state['ready_at'])) return false;
        $zone = self::zone_ready_norm(get_option('ic_cdn_zone_name', ''));
        if ($zone === '' || (string) $state['zone'] !== $zone || !self::zone_ready_wanted()) return false;
        $now = self::now();
        $object = self::zone_ready_object();
        $res = ['code' => 0, 'ctype' => '', 'len' => 0, 'body' => ''];
        if ($object !== null) $res = self::zone_ready_fetch($object['url']);
        $fresh = self::zone_ready_reload();
        if (!self::zone_ready_same($fresh, $state) || !empty($fresh['ready_at'])) return false;
        $state = $fresh;
        $state['tries'] = (int) ($state['tries'] ?? 0) + 1;
        $state['code'] = (int) $res['code'];
        $state['ctype'] = (string) $res['ctype'];
        $state['len'] = (int) $res['len'];
        $via = '';
        if ($object !== null && self::zone_ready_proof($res)) {
            $via = 'probe';
        } elseif ($now >= (int) $state['seen_at'] + self::ZONE_READY_FAIL_OPEN) {
            $via = 'fail_open';
        }
        if ($via === '') {
            update_option(self::ZONE_READY_OPTION, $state, true);
            $delay = self::zone_ready_backoff((int) $state['tries']);
            $delay = min($delay, max(1, (int) $state['seen_at'] + self::ZONE_READY_FAIL_OPEN - $now));
            self::zone_ready_schedule($now + $delay);
            return false;
        }
        return self::zone_ready_settle($state, $via, $now);
    }

    public static function zone_ready_lane()
    {
        if (!function_exists('get_option')) return false;
        $zone = self::zone_ready_norm(get_option('ic_cdn_zone_name', ''));
        if ($zone === '') return false;
        $state = self::zone_ready_state();
        if ($state === null) {
            self::zone_ready_remember_served($zone);
            return false;
        }
        if (!empty($state['ready_at']) || (string) $state['zone'] !== $zone || !self::zone_ready_wanted()) return false;
        $now = self::now();
        if ($now >= (int) $state['seen_at'] + self::ZONE_READY_FAIL_OPEN) {
            return self::zone_ready_settle($state, 'fail_open', $now);
        }
        self::zone_ready_schedule($now);
        return false;
    }

    public static function zone_ready_front()
    {
        if (!function_exists('get_option') || !function_exists('wpc_policy_cohort') || (int) wpc_policy_cohort('zone_settle_front') !== 1) return false;
        if ((function_exists('is_admin') && is_admin()) || (function_exists('wp_doing_cron') && wp_doing_cron())
            || (function_exists('wp_doing_ajax') && wp_doing_ajax()) || defined('WP_CLI') || defined('REST_REQUEST')) return false;
        $zone = self::zone_ready_norm(get_option('ic_cdn_zone_name', ''));
        $state = self::zone_ready_state();
        if ($zone === '' || $state === null || !empty($state['ready_at']) || (string) $state['zone'] !== $zone) return false;
        $now = self::now();
        $opens = (int) $state['seen_at'] + self::ZONE_READY_FAIL_OPEN;
        if ($now < $opens || !self::zone_ready_wanted()) return false;
        if (!function_exists('wpc_finish_request') || !wpc_finish_request(true)) return false;
        $window = (int) floor(($now - $opens) / self::ZONE_READY_FAIL_OPEN);
        $claim = 'wpc_zone_ready_front_' . (int) $state['seen_at'] . '_';
        if (!add_option($claim . $window, $now, '', 'no')) return false;
        if ($window > 0) delete_option($claim . ($window - 1));
        @ignore_user_abort(true);
        $settled = self::zone_ready_lane();
        if ($settled) delete_option($claim . $window);
        return $settled;
    }

    private static function zone_ready_settle(array $state, $via, $now)
    {
        if (!function_exists('add_option') || !function_exists('update_option')) return false;
        $fresh = self::zone_ready_reload();
        if (!self::zone_ready_same($fresh, $state) || !empty($fresh['ready_at'])) return false;
        $mark = (string) $state['zone'] . '|' . (int) $state['seen_at'];
        if (!add_option(self::ZONE_READY_CLAIM_OPTION, $mark, '', 'no')) return false;
        $state['ready_at'] = $now;
        $state['via'] = (string) $via;
        update_option(self::ZONE_READY_OPTION, $state, true);
        if (function_exists('wpc_cache_first_log')) {
            wpc_cache_first_log('zone_ready_at', '', '', ['zone' => (string) $state['zone'], 'tries' => (int) ($state['tries'] ?? 0), 'via' => (string) $via, 'after' => $now - (int) $state['seen_at']]);
        }
        if (self::zone_ready_gate_enabled() && function_exists('wpc_used_css_zoneify_stored')) {
            $since = (int) $state['seen_at'];
            if ((int) ($state['held_from'] ?? 0) > 0) $since = min($since, (int) $state['held_from']);
            $walk = wpc_used_css_zoneify_stored($since);
            if (is_array($walk) && function_exists('wpc_cache_first_log')) {
                wpc_cache_first_log('zone_ready_css', '', '', ['zone' => (string) $state['zone'], 'since' => $since, 'rewritten' => (int) $walk['rewritten'], 'capped' => (bool) $walk['capped']]);
            }
        }
        self::purge_pages_for_delivery();
        if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_single_event') && !wp_next_scheduled('wpc_v2_deferred_config_sync')) {
            wp_schedule_single_event($now + 5, 'wpc_v2_deferred_config_sync');
        }
        return true;
    }

    public static function zone_ready_summary()
    {
        $state = self::zone_ready_state();
        $zone = function_exists('get_option') ? self::zone_ready_norm(get_option('ic_cdn_zone_name', '')) : '';
        if ($state === null || (string) $state['zone'] !== $zone) return ['zone' => $zone, 'at' => 0, 'tries' => 0];
        return ['zone' => (string) $state['zone'], 'at' => (int) ($state['ready_at'] ?? 0), 'tries' => (int) ($state['tries'] ?? 0)];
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
        if (function_exists('is_admin') && is_admin()
            && !(function_exists('wp_doing_ajax') ? wp_doing_ajax() : (defined('DOING_AJAX') && DOING_AJAX))) return !get_option('wpc_settings_delivery_verify');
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
    public static function update_window_settles_at(&$inputs = null)
    {
        if (!function_exists('get_option')) return 0;
        $settles_at = 0;
        $window_until = (int) wpc_delivery_read_option($inputs, self::UPDATE_WINDOW_OPTION, 0);
        // A value further out than any legitimate open is corrupt state, not a window.
        if ($window_until > self::now() && $window_until < self::now() + 3600) {
            $settles_at = $window_until + self::UPDATE_WINDOW_GRACE;
        }
        $window_ended = (int) wpc_delivery_read_option($inputs, self::UPDATE_WINDOW_END_OPTION, 0);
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

    public static function queue_settings_verify()
    {
        update_option('wpc_settings_delivery_verify', wp_generate_password(20, false, false), false);
        wpc_set_state_notice('delivery_verify', 'info', __('Checking delivery', WPS_IC_TEXTDOMAIN));
        return wpc_settings_save_queue('delivery-verify');
    }

    /** Cron/manual hook target: force a fresh verification + cache write. */
    public static function cron_verify()
    {
        $pending = get_option('wpc_settings_delivery_verify');
        if (!$pending && !empty($GLOBALS['wpc_settings_save_running'])) {
            return true;
        }
        $retry = 0;
        if ($pending && empty($GLOBALS['wpc_settings_save_running']) && !wp_next_scheduled('wpc_delivery_verify')) {
            $retry = time() + 120;
            wp_schedule_single_event($retry, 'wpc_delivery_verify');
        }
        self::resolve_verbose(true);
        if ($pending && self::update_window_settles_at() <= self::now()
            && !empty(get_option(self::STATE_OPTION)['sig'])) {
            wp_cache_delete('wpc_settings_delivery_verify', 'options');
            if (get_option('wpc_settings_delivery_verify') === $pending) {
                delete_option('wpc_settings_delivery_verify');
                wpc_clear_state_notice('delivery_verify');
                if ($retry) {
                    wp_unschedule_event($retry, 'wpc_delivery_verify');
                }
            }
        }
        return !get_option('wpc_settings_delivery_verify');
    }

    private static function now()
    {
        return function_exists('current_time') ? (int) current_time('timestamp', true) : (defined('WPC_TEST_NOW') ? WPC_TEST_NOW : 0);
    }
}

if (function_exists('add_action')) {
    add_action('wpc_delivery_verify', ['WPC_Delivery_Resolver', 'cron_verify']);
    add_action(WPC_Delivery_Resolver::ZONE_READY_EVENT, ['WPC_Delivery_Resolver', 'cron_zone_ready']);
    add_action('shutdown', ['WPC_Delivery_Resolver', 'zone_ready_front'], PHP_INT_MAX - 1);
    add_action('add_option_ic_cdn_zone_name', ['WPC_Delivery_Resolver', 'zone_ready_note_added'], 10, 2);
    add_action('update_option_ic_cdn_zone_name', ['WPC_Delivery_Resolver', 'zone_ready_note_updated'], 10, 2);
    add_action('delete_option', ['WPC_Delivery_Resolver', 'zone_ready_note_deleted'], 10, 1);
    foreach ([defined('WPS_IC_SETTINGS') ? WPS_IC_SETTINGS : 'wps_ic_settings', 'wps_ic_allow_live'] as $wpc_zr_option) {
        add_action('add_option_' . $wpc_zr_option, ['WPC_Delivery_Resolver', 'zone_ready_wake'], 10, 0);
        add_action('update_option_' . $wpc_zr_option, ['WPC_Delivery_Resolver', 'zone_ready_wake'], 10, 0);
    }
    unset($wpc_zr_option);
    // Overdue single event: spawn on admin visits, throttled.
    add_action('admin_init', function () {
        if (function_exists('wpc_settings_save_request') && wpc_settings_save_request()) {
            return;
        }
        if (function_exists('current_user_can') && (current_user_can('manage_wpc_settings') || current_user_can('manage_options'))) {
            WPC_Delivery_Resolver::zone_ready_lane();
        }
        $wpc_dvts = function_exists('wp_next_scheduled') ? wp_next_scheduled('wpc_delivery_verify') : false;
        if ($wpc_dvts && $wpc_dvts < time() - 600 && function_exists('spawn_cron') && !get_transient('wpc_dv_spawned')) {
            set_transient('wpc_dv_spawned', 1, 600);
            wpc_spawn_cron();
        }
    });
}

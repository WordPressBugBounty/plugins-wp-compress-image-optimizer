typeof WPC_V6 !== "undefined" && WPC_V6 && function() {
        "use strict";
        if (window.wpcV6) return;
        var cfg = window.wpcDelayV3Cfg, flags = cfg && cfg.v6;
        if (!flags || typeof flags !== "object") return;
        var on = function(key) { return +flags[key] === 1; };
        if (!on("foldForm")/* tier2 */ && !on("menuOutcome")/* end tier2 */) return;
        var nativeAdd = EventTarget.prototype.addEventListener;
        var api = window.wpcV6 = { flags: flags, promoted: [] };
        // Decisions the helper took, for the lab and for support (window.wpcV6Evidence). Bounded.
        api.note = function(kind, value) {
            var e = window.wpcV6Evidence || (window.wpcV6Evidence = { decisions: [] });
            if (e.decisions.length < 60) e.decisions.push({ kind: kind, value: value, at: Math.round(performance.now()) });
        };
        // Rendered, in the viewport, and (hit=true) the element that answers a tap at its centre.
        api.visible = function(el, hit) {
            if (!el || !el.isConnected) return false;
            var r = el.getBoundingClientRect(), s = getComputedStyle(el);
            if (r.width < 2 || r.height < 2 || r.bottom <= 0 || r.top >= innerHeight || r.right <= 0 || r.left >= innerWidth
                || s.display === "none" || s.visibility === "hidden" || +s.opacity === 0) return false;
            for (var n = el.parentElement; n; n = n.parentElement) {
                s = getComputedStyle(n);
                if (s.display === "none" || s.visibility === "hidden" || +s.opacity === 0) return false;
            }
            if (!hit) return true;
            var x = Math.max(1, Math.min(innerWidth - 2, r.left + r.width / 2));
            var y = Math.max(1, Math.min(innerHeight - 2, r.top + r.height / 2));
            var top = document.elementFromPoint(x, y);
            return !!top && (top === el || el.contains(top));
        };
        api.inFold = function(el) {
            var r = el.getBoundingClientRect();
            return r.width > 1 && r.height > 1 && r.bottom > 0 && r.top < innerHeight && r.right > 0 && r.left < innerWidth;
        };
    
        /* ---- G foldForm ------------------------------------------------------------------------------------------------------
         * A Forminator form in the first viewport whose controls are not there yet (the script family that builds them is delayed)
         * gets exactly that family early, through the loader's own early lane (wpcEarlyRun: one entry at a time, a thrown error puts
         * the entry back for the normal replay, the load / DOMContentLoaded listeners it registered are flushed). Scoped to that one
         * case: a form below the fold, a rendered form, or a page without Forminator costs nothing.                                */
        var FORM_SRC = /forminator/i, FORM_BODY = /\b(?:forminatorFront|forminatorUI|forminator_form|forminatorLoadForms)\b|\.forminator(?:Front|UI)?\s*\(/i;
        var DEPS = /^(?:jquery(?:-core|-migrate)?|wp-hooks|wp-i18n|wp-util|underscore)-js(?:-(?:before|after|extra))?$/;
        // "Rendered" means displayed, not hit-testable: a banner over a finished form must not pull its scripts.
        api.needForm = function() {
            return Array.prototype.some.call(document.querySelectorAll(".forminator-custom-form"), function(form) {
                return api.inFold(form) && !Array.prototype.some.call(form.querySelectorAll("input:not([type=hidden]),textarea,select"), function(i) { return api.visible(i); });
            });
        };
        api.formFamily = function(registry, decode) {
            var handleOf = function(e) { return e.attributes && e.attributes.id || ""; };
            var hit = registry.filter(function(e) {
                var src = e.src ? decode(e.src, !!e.encoded) : "", body = !e.src ? decode(e.content || "", !!e.encoded) : "";
                return FORM_SRC.test(src + " " + handleOf(e)) || FORM_BODY.test(body);
            });
            if (!hit.length) return [];
            var stems = hit.map(function(e) { return String(handleOf(e)).replace(/-(?:before|after|extra)$/, ""); });
            // Family companions (-before/-after/-extra) and the core libraries they depend on, in document order.
            return registry.filter(function(e) {
                var handle = handleOf(e), src = e.src ? decode(e.src, !!e.encoded) : "";
                return hit.indexOf(e) !== -1 || DEPS.test(handle) || /\/jquery(?:-migrate)?(?:\.min)?\.js(?:[?#]|$)/.test(src)
                    || stems.some(function(s) { return s && handle.replace(/-(?:before|after|extra)$/, "") === s; });
            });
        };
        api.form = function(h) {
            if (!on("foldForm") || h.started() || !api.needForm()) return;
            h.bodies().then(function() {
                var registry = window.wpcScriptRegistry;
                if (h.started() || !Array.isArray(registry)) return;
                var family = api.formFamily(registry, h.decode);
                if (!family.length) return;
                api.note("form-family", family.length);
                var ids = family.map(function(e) { return e.id; }), tries = 0;
                var go = function() {
                    if (h.started()) return;                                 // the gesture came first: the normal replay owns them
                    if (h.busy() || !h.ready()) { if (tries++ < 120) setTimeout(go, 50); return; }
                    h.run(ids);
                };
                go();
            }, function() {});
        };
    
        /* ---- M1 menuOutcome ---- */
        /* Stock behaviour this changes (only for a control that has EVIDENCE of a closed menu panel, see menuControl):
         *  - M1b, a toggle the stock loader matches (Bootstrap offcanvas / collapse): the stock ladder judges the replay by the toggle's own aria-expanded / class, which an
         *    offcanvas never changes, so it keeps clicking (8 clicks, the panel flaps, 2 of 4 end closed). The panel becoming visible now counts as "serviced": the ladder
         *    stops. This can only remove clicks.
         *  - M1, a control the stock selector does not match (HFE, UiCore, ...): the stock does ONE blind click 60 ms after wpc-scripts-loaded, which is lost when the page's
         *    handler binds seconds later. That one click is deferred until a click listener is bound on the control (the loader records them in window.wpcClickBoundEls), or
         *    a cap, then sent ONCE. No second click ever; a trusted human gesture in the meantime cancels it; a link with a real destination is never touched.
         * Nothing here prevents a default action or cancels a navigation. */
        var MENU_CAP_MS = 8000;
        // Bind evidence that outlives the release. The stock puts the native addEventListener back once the scripts ran, so a listener a page binds
        // seconds later (the case this mechanism exists for) is in no record. With menuOutcome on, one pass-through wrapper is installed under the
        // stock's patch (the stock saves it as its "native" and restores it): it notes the element a click listener is bound to and calls through.
        // It never changes arguments, return values or the stock's own records (window.wpcClickBoundEls).
        var menuBound = typeof WeakSet === "function" ? new WeakSet() : null, menuDocClicks = 0;
        if (on("menuOutcome") && menuBound) {
            try {
                var P = EventTarget.prototype, cur = P.addEventListener, base = cur.__wpcCR || cur;
                if (!cur.__wpcV6) {
                    var rec = function(t) {
                        if (t === "click" && this) {
                            if (this.nodeType === 1 && this !== document.documentElement && this !== document.body) { try { menuBound.add(this); } catch (e) {} }
                            else if (this === window || this === document || this === document.documentElement || this === document.body) menuDocClicks++;
                        }
                        return base.apply(this, arguments);
                    };
                    rec.__wpcV6 = 1;
                    P.addEventListener = rec;
                }
            } catch (e) {}
        }
        // displayed (not hit-tested): display, visibility and opacity of the element and its ancestors up to `root` (default: the document), and a box
        var shown = function(el, root) {
            for (var n = el; n && n.nodeType === 1; n = n.parentElement) {
                var s = getComputedStyle(n);
                if (s.display === "none" || s.visibility === "hidden" || +s.opacity === 0) return false;
                if (n === root) break;
            }
            var r = el.getBoundingClientRect();
            return r.width > 1 && r.height > 1;
        };
        var linksOf = function(panel) { return Array.prototype.slice.call(panel.querySelectorAll("a[href]")); };
        // open = the panel is displayed and one of its links is in the viewport and answers a tap at its centre (an off-canvas drawer parked
        // off-screen with a transform is displayed but closed)
        api.panelOpen = function(panel) { return shown(panel) && linksOf(panel).some(function(a) { return api.visible(a, true); }); };
        var explicitPanels = function(c) {
            var out = [];
            ["aria-controls", "data-target", "data-bs-target", "data-toggle-target"].forEach(function(attr) {
                var v = c.getAttribute(attr);
                if (!v) return;
                v.split(/\s+/).forEach(function(id) {
                    if (!id) return;
                    var el = null;
                    try { el = document.getElementById(id.replace(/^#/, "")) || (id.charAt(0) === "#" || id.charAt(0) === "." ? document.querySelector(id) : null); } catch (e) {}
                    if (el && el !== c && !el.contains(c) && out.indexOf(el) === -1) out.push(el);
                });
            });
            return out;
        };
        // A closed panel that is a menu: at least two links. Siblings of the control or of its first ancestors, inside the header / nav that holds the control.
        var structuralPanels = function(c) {
            var out = [], scope = c.closest("header,nav,[role=navigation],[data-elementor-type=header],.elementor-location-header,#masthead,#main-header");
            if (!scope) return out;
            for (var n = c, i = 0; n && n !== document.body && i < 5; n = n.parentElement, i++) {
                Array.prototype.forEach.call(n.parentElement ? n.parentElement.children : [], function(sib) {
                    if (sib === n || sib.contains(c) || out.indexOf(sib) !== -1 || !sib.matches("nav,ul,[role=menu],[role=navigation],div,section")) return;
                    if (linksOf(sib).length >= 2 && sib.querySelector("ul,[role=menu],nav,a[href]")) out.push(sib);
                });
                if (out.length || n === scope) break;
            }
            return out;
        };
        // The control's own name (aria-label, title, text). A name that says something other than "menu" / "navigation" (Search, Cart, Dark mode,
        // Close, Login) is a different control: no action. An icon with no name at all stays a candidate.
        var MENU_NAME = /men[uüú]|meny|меню|nav|burger|☰|≡/i;
        var otherName = function(c) {
            var names = [c.getAttribute("aria-label"), c.getAttribute("title"), c.textContent].map(function(x) { return (x || "").replace(/\s+/g, " ").trim(); }).filter(Boolean);
            return names.length > 0 && !names.some(function(x) { return MENU_NAME.test(x); });
        };
        // The control a tap belongs to, and its menu panels, or null: no evidence, no action.
        api.menuControl = function(t) {
            if (!t || !t.closest) return null;
            if (t.closest("a[href]")) return null;                   // a link is never ours: no hold, no deferral, no click, whatever its href
            if (t.closest("input,select,textarea,label,[contenteditable],summary,details")) return null;
            var chain = [], n = t;
            for (var i = 0; n && n !== document.body && i < 5; n = n.parentElement, i++) chain.push(n);
            for (var k = 0; k < chain.length; k++) {
                var c = chain[k];
                if (c.tagName === "BUTTON" && c.form && /^(?:submit|)$/i.test(c.getAttribute("type") || "")) return null;
                var panels = explicitPanels(c);
                if (panels.length) {
                    // a declared target that is not a menu (a search box, a cart, a modal) names the control's job: never fall back to a nearby menu
                    panels = panels.filter(function(p) { return linksOf(p).length >= 2; });
                    if (!panels.length) return null;
                    if (otherName(c)) return null;
                    return { c: c, panels: panels, explicit: true };
                }
                panels = structuralPanels(c);
                if (panels.length) return otherName(c) ? null : { c: c, panels: panels, explicit: false };
            }
            return null;
        };
        // At tap time (the loader stores it on its pending tap): which control, which panels, and whether one was already open.
        api.menuNote = function(t) {
            if (!on("menuOutcome")) return null;
            var m = api.menuControl(t);
            return m ? { c: m.c, panels: m.panels, explicit: m.explicit, open: m.panels.some(api.panelOpen) } : null;
        };
        // The panel became visible although it was closed at tap time: the tap was serviced (by the page itself or by a replay).
        api.menuServiced = function(p) {
            var v = p && p.v6;
            return !!(on("menuOutcome") && v && !v.open && v.panels.some(api.panelOpen));
        };
        // A click handler can reach the tapped element: a listener on it or its first ancestors (the stock's record before the release, ours after it,
        // an onclick attribute or property, jQuery's own), or a jQuery handler delegated from an ancestor or the document whose selector matches it.
        api.bound = function(p) {
            var rec = window.wpcClickBoundEls, jq = window.jQuery, t = p.t, data = jq && typeof jq._data === "function" ? jq._data : null;
            for (var n = t, i = 0; n && n.nodeType === 1 && n !== document.body && i < 6; n = n.parentNode, i++) {
                if (rec && rec.has && rec.has(n)) return true;
                if (menuBound && menuBound.has(n)) return true;
                if (n.getAttribute && n.getAttribute("onclick") || typeof n.onclick === "function") return true;
            }
            if (!data) return false;
            for (n = t, i = 0; n; n = n.parentNode, i++) {
                var ev = null;
                try { ev = data(n, "events"); } catch (e) {}
                var hs = ev && ev.click;
                for (var j = 0; hs && j < hs.length; j++) {
                    var sel = hs[j].selector;
                    if (!sel) { if (i < 6 && n.nodeType === 1 && n !== document.body && n !== document.documentElement) return true; continue; }   // direct, on the control or a near ancestor
                    try { var hit = t.closest(sel); if (hit && (n === document || n.contains(hit))) return true; } catch (e) {}                    // delegated, its selector matches the control
                }
                if (n === document) break;
            }
            return false;
        };
        // The stock non-toggle replay, held back until it can land. Returns true when it took the tap over; go(p) then sends the stock's one click.
        // Already bound when the stock would fire: the stock's own path, same click, same time.
        api.menuDefer = function(p, go, claim) {
            var v = p && p.v6;
            if (!on("menuOutcome") || !v || p.tog || !v.panels.length || v.open || !p.t || !p.t.isConnected) return false;
            if (api.bound(p)) { api.note("menu-bound-at-release", 1); return false; }
            api.note("menu-doc-listeners", menuDocClicks);
            claim();
            var started = performance.now(), timer = 0, stopped = false;
            var types = ["pointerdown", "touchstart", "keydown", "click"];
            var stop = function() { stopped = true; clearTimeout(timer); types.forEach(function(type) { document.removeEventListener(type, human, true); }); };
            var human = function(e) { if (e.isTrusted) { api.note("menu-cancelled-by-human", 1); stop(); } };
            types.forEach(function(type) { nativeAdd.call(document, type, human, { capture: true, passive: true }); });
            api.note("menu-deferred", 1);
            var fire = function() { if (stopped) return; stop(); api.note("menu-replay", Math.round(performance.now() - started)); go(p); };
            var check = function() {
                if (stopped) return;
                if (!p.t.isConnected) { api.note("menu-detached", 1); stop(); return; }
                if (api.menuServiced(p)) { api.note("menu-serviced", 1); stop(); return; }                    // the page opened it by itself: no click at all
                if (api.bound(p)) { timer = setTimeout(fire, 120); return; }                                    // bound: one click, after a short settle
                if (performance.now() - started > MENU_CAP_MS) { fire(); return; }
                timer = setTimeout(check, 100);
            };
            timer = setTimeout(check, 100);
            return true;
        };
        /* ---- end M1 ---- */
    
        /* The loader calls boot() once, from the place it arms its own early lane. Everything here waits for the window load event. */
        api.boot = function(h) {
            var run = function() {
                try { api.form(h); } catch (e) { api.note("form-error", String(e && e.message).slice(0, 80)); }
            };
            if (document.readyState === "complete") setTimeout(run, 0);
            else nativeAdd.call(window, "load", function() { setTimeout(run, 0); }, { once: true });
        };
    }();
window.wpcElementorActionSelector = "a[href^='#elementor-action'], a[href^='%23elementor-action']";
window.wpcElementorAction = function(a) {
    try {
        var h = decodeURIComponent(a.getAttribute("href") || "");
        if (h.indexOf("#elementor-action:") !== 0) { return null; }
        var am = h.match(/[:&]action=([^&]+)/);
        return am ? { name: am[1], href: h } : null;
    } catch (z) { return null; }
};
window.wpcUrlActionBound = function(name) {
    try {
        var ef = window.elementorFrontend, ua = ef && ef.utils && ef.utils.urlActions;
        return !!(ua && ua.actions && typeof ua.actions[name] === "function");
    } catch (z) { return false; }
};
!function() {
    "use strict";
    if (window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.cssOnly === 1) {
        try {
            if (+window.wpcDelayV3Cfg.rootGuard !== 0) {
                var wpcRootGuardEl = document.createElement("style");
                wpcRootGuardEl.id = "wpc-root-guard";
                wpcRootGuardEl.textContent = 'html[style*="display: none"],html[style*="display:none"]{display:block!important}';
                (document.head || document.documentElement).appendChild(wpcRootGuardEl);
            }
        } catch (e) {}
        // The owned-class helper (wpc-bgl255 / wpc-css-live / wpc-js-live re-asserted against any
        // className clobber) is defined inside this IIFE in the shipped min; the return above
        // would skip it and fireGestureQueue would throw on the first gesture. Idempotent, so the later
        // definition is a no-op wherever it lives.
        window.wpcOwnedRootClasses = window.wpcOwnedRootClasses || {};
        window.wpcOwnRootClass = window.wpcOwnRootClass || function(c) {
            window.wpcOwnedRootClasses[c] = 1;
            try { document.documentElement.classList.add(c); } catch (e) {}
        };
        try {
            if (!window.wpcOwnedClassObserverInstalled) {
                window.wpcOwnedClassObserverInstalled = 1;
                new MutationObserver(function() {
                    var de = document.documentElement;
                    for (var c in window.wpcOwnedRootClasses) {
                        if (!de.classList.contains(c)) { de.classList.add(c); }
                    }
                }).observe(document.documentElement, { attributes: true, attributeFilter: ["class"] });
            }
        } catch (e) {}
        return;
    }
    /* ------------------------------------------------------------------------------------
     * PRE-RENAME NAME BRIDGE — one release cycle only, delete in 7.26.
     *
     * The versioned loader copy under uploads/wpc-assets/ is overwritten with the CURRENT
     * bytes on every upgrade (classes/js_delay_v3.class.php, the retro-heal): the contract is
     * what is stable, not the bytes. So a page a third-party cache, a CDN or a visitor's disk
     * still serves from before 7.24.10 pairs OLD markup with THIS loader — the head-top heavy
     * embed gate, the jQuery-defer marker script, the hamburger arm script and a wpcDelayV3Cfg
     * carrying the old key. Unbridged, that page's gate goes on pushing held iframe and script
     * srcs into window.__wpcEmbQ40 while this loader drains __wpcHeavyEmbedQueue: no embed is
     * ever released and the old queue stays populated for the life of the page.
     *
     * Each old name is republished as an accessor onto its new one, so the two are ONE
     * property rather than two copies that drift — old markup reading or writing the old name
     * reaches exactly what this loader reads and writes, in both directions and at any time.
     * A value the old markup set before this line ran is carried across first. An old name
     * that is still undefined stays undefined (the hamburger diagnostics accessor is the
     * responder's own liveness signal, and publishing it early would stand the old arm script
     * down on a page whose responder never armed).
     *
     * It sits below the CSS-only stand-down, which stays the first statement of this IIFE:
     * a page the delay engine never ran on carries none of the markup bridged here, so there
     * is nothing for it to reach, and everything that reads these names is below this line.
     *
     * Once every cache that can hold pre-7.24.10 HTML has cycled, delete this block, the two
     * data-wpc-tap34 reads in wpcConsumePreLoaderTap, and nothing else.
     * ---------------------------------------------------------------------------------- */
    (function wpcBridgePreRenameNames() {
        try {
            var bridge = function(oldName, newName) {
                var carried = window[oldName];
                try {
                    Object.defineProperty(window, oldName, {
                        configurable: true,
                        get: function() { return window[newName]; },
                        set: function(v) { window[newName] = v; }
                    });
                } catch (e) { return; }
                if (window[newName] === undefined && carried !== undefined) { window[newName] = carried; }
            };
            // The heavy-embed gate: its queue, its released flag, its flusher, and the parked
            // background restorer the old gate calls by name at the end of its own drain.
            bridge("__wpcEmbQ40", "__wpcHeavyEmbedQueue");
            bridge("__wpcEmbRel40", "__wpcHeavyEmbedsReleased");
            bridge("wpcEmbFlush40", "wpcFlushHeavyEmbeds");
            bridge("wpcBgAll41", "wpcRestoreAllParkedBackgrounds");
            // The jQuery-defer marker: old markup mints the object at head top, this loader
            // hangs its replay callbacks on it, and the old DOMContentLoaded handler fires them.
            bridge("wpcJqDef47", "wpcJqueryDeferMarker");
            // The hamburger responder's diagnostics accessor. The old arm script reads it to
            // decide the responder is live and stand its own capture listener down, so it must
            // stay undefined until the responder actually arms — which the accessor preserves.
            bridge("wpcHamState365", "wpcHamburgerState");
            // The Elementor-heal kill switch is one wpcDelayV3Cfg key, renamed in place.
            var cfg = window.wpcDelayV3Cfg;
            if (cfg && cfg.elementorHeal === undefined && cfg.ef364 !== undefined) {
                cfg.elementorHeal = cfg.ef364;
            }
        } catch (e) {}
    })();
    // The bodies of parked inline scripts live in a sidecar (wpcDelayV3Cfg.registryUrl), not in
    // the document. Fetched at low priority once the page has loaded, merged into the registry
    // entries marked ext before the replay starts; a gesture before the fetch settles waits for it.
    // If the sidecar cannot be read, the page itself is asked for the inline form, and each entry takes
    // the body its ext picks out: ext 2, the body of the script whose tag has the same id attribute
    // (a handle, which nonces and order do not change; entries with one id are paired in order); a
    // hash, the body with that hash (a script with no id); ext 1, written by an older release, the body
    // at the entry's own id. An entry left without a body stays parked (wpcRegistryBodiesUnmatched).
    var wpcRegistryBodies = function() {
        var p = null;
        var merge = function(b, f) {
            var r = window.wpcScriptRegistry, n = 0, u = 0, t = Object.create(null);
            if (!b || !Array.isArray(r)) return 0;
            for (var i = 0; i < r.length; i++) {
                var x = r[i];
                if (x && x.ext && x.id) {
                    var c = void 0, g = x.attributes && typeof x.attributes.id === "string" ? x.attributes.id : "";
                    if (!f) {
                        c = b[x.id];
                    } else if (x.ext === 1) {
                        c = f.d[x.id];
                    } else if (g) {
                        var j = t[g] || 0;
                        t[g] = j + 1;
                        c = f.t[g] && f.t[g][j];
                    } else if (typeof x.ext === "string") {
                        c = b[x.ext];
                    }
                    if (typeof c === "string") {
                        x.content = c;
                        delete x.ext;
                        n++;
                    } else {
                        u++;
                    }
                }
            }
            window.wpcRegistryBodiesUnmatched = u;
            return n;
        };
        var sidecar = function(u) {
            var key = /\/(r-[0-9a-f]{32})\.js(?:[?#]|$)/.exec(u);
            if (key) {
                return new Promise(function(ok, fail) {
                    var s = document.createElement("script");
                    s.src = u;
                    s.async = true;
                    s.setAttribute("data-wpc-registry", "1");
                    s.onload = function() {
                        var j = window.wpcRegistrySidecar && window.wpcRegistrySidecar[key[1]];
                        j && j.b ? ok(j.b) : fail(new Error("registry sidecar shape"));
                    };
                    s.onerror = function() { fail(new Error("registry sidecar load")); };
                    (document.head || document.documentElement).appendChild(s);
                });
            }
            return fetch(u, { credentials: "same-origin", priority: "low" }).then(function(res) {
                if (!res.ok) throw new Error("registry sidecar " + res.status);
                return res.json();
            }).then(function(j) {
                if (!j || !j.b) throw new Error("registry sidecar shape");
                return j.b;
            });
        };
        var page = function() {
            var u = String(location.href).split("#")[0];
            u += (u.indexOf("?") > -1 ? "&" : "?") + "wpc_registry_inline=1";
            return fetch(u, { credentials: "same-origin", cache: "no-store" }).then(function(res) {
                return res.text();
            }).then(function(t) {
                var m = /var wpcScriptRegistry=(\[[\s\S]*?\]);var wpcDelayV3Cfg=/.exec(t);
                if (!m) throw new Error("registry inline missing");
                var b = Object.create(null), d = Object.create(null), g = Object.create(null), a = JSON.parse(m[1]);
                for (var i = 0; i < a.length; i++) {
                    var e = a[i];
                    if (!e || typeof e.content !== "string") continue;
                    if (e.h) b[e.h] = e.content;
                    if (e.id) d[e.id] = e.content;
                    if (e.attributes && typeof e.attributes.id === "string" && e.attributes.id) (g[e.attributes.id] = g[e.attributes.id] || []).push(e.content);
                }
                return [b, { d: d, t: g }];
            });
        };
        var start = function() {
            if (p) return p;
            var cfg = window.wpcDelayV3Cfg, u = cfg && cfg.registryUrl;
            if (!u || typeof fetch !== "function") return (p = Promise.resolve(0));
            p = sidecar(u).then(merge, function() {
                return page().then(function(f) { return merge(f[0], f[1]); });
            }).then(function(n) {
                window.wpcRegistryBodiesMerged = n;
                return n;
            }).catch(function(err) {
                window.wpcRegistryBodiesMerged = 0;
                try { console.warn("[WPC] delayed inline scripts unavailable:", err && err.message); } catch (z) {}
                return 0;
            });
            return p;
        };
        try {
            if (window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.registryUrl) {
                var kick = function() { setTimeout(start, 0); };
                "complete" === document.readyState ? kick() : window.addEventListener("load", kick, { once: true });
            }
        } catch (z) {}
        return start;
    }();
    function wpcHeavyEmbedHeld(v) {
        try {
            if (window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.embedGate === 0) return false;
            if (window.__wpcEngaged || window.__wpcHeavyEmbedsReleased) return false;
            var s = String(v || "");
            if (!s || s.indexOf("about:") === 0 || s.indexOf("data:") === 0 || s.indexOf("javascript:") === 0) return false;
            var cfg = window.wpcDelayV3Cfg || {}, list = Array.isArray(cfg.heavyEmbeds) ? cfg.heavyEmbeds.slice() : [];
            list.push("youtube.com/iframe_api", "youtube.com/player_api", "player.vimeo.com/api/player.js", "fast.wistia.com/assets/external/", "fast.wistia.net/assets/external/");
            for (var j = 0; j < list.length; j++) {
                if (list[j] === "connect.facebook.net/" ? /^(?:https?:)?\/\/connect[.]facebook[.]net\/(?:[^/?#]+\/)?sdk[.]js(?:[?#]|$)/i.test(s) : s.indexOf(list[j]) !== -1) return true;
            }
        } catch (z) {}
        return false;
    }
    function wpcDomDescriptor(target, name) {
        for (var proto = target; proto; proto = Object.getPrototypeOf(proto)) {
            var descriptor = Object.getOwnPropertyDescriptor(proto, name);
            if (descriptor) return descriptor;
        }
    }
    function wpcDomCall(active, owner, target, args) {
        if (typeof owner !== "function" || active.some(function(call) {
            return call.owner === owner && call.target === target && Object.is(call.args[0], args[0]) && Object.is(call.args[1], args[1]);
        })) return;
        active.push({ owner: owner, target: target, args: args });
        try { return owner.apply(target, args); } finally { active.pop(); }
    }
    function wpcDomMethod(target, name, skipOwn) {
        var active = [], inherited = function(receiver) {
            var proto = Object.getPrototypeOf(target);
            return proto && Reflect.get(proto, name, receiver);
        };
        var initial = inherited(target), own = !skipOwn && Object.prototype.hasOwnProperty.call(target, name) && target[name];
        return function() {
            var current = inherited(this);
            var owner = current === initial && own && !active.some(function(call) { return call.owner === own; }) ? own : current;
            return wpcDomCall(active, owner, this, arguments);
        };
    }
    // A keyless Maps loader (key=&) can never initialize — 365KB of dead weight some
    // form plugins inject at runtime. Refuse the src at set-time; keyed Maps untouched.
    !function() {
        try {
            var mk = function(v) {
                return /maps\.googleapis\.com\/maps\/api\/js/.test(String(v)) && /[?&]key=(?:&|$)/.test(String(v));
            };
            var previousCreate = document.createElement, previousFlush = window.wpcFlushHeavyEmbeds;
            var legacyGate = previousFlush && !previousFlush.wpcLiveEmbedOwners;
            var create = previousCreate.wpcEmbedCreateBase || wpcDomMethod(document, "createElement", legacyGate);
            var wrapped = new WeakMap();
            // v7.21.186 — LANE-ESCAPE BELT. A kept/deferred script can inject at runtime a src the
            // registry already delays (Elementor's frontend pulls its own carousel engine the moment
            // it initializes widgets), bypassing the delayed copy and landing the widget-init task in
            // the trace. The registry is the verdict: until release, an injected script whose URL
            // pathname equals a registry entry's pathname parks; release re-sets the real src so the
            // injector's onload chain resolves normally. Kill: wpcDelayV3Cfg.parkEscape=0.
            var pp = function(v) {
                try {
                    return new URL(String(v), document.baseURI || location.href).pathname;
                } catch (z) {
                    return "";
                }
            };
            var pk = function(el, v, write) {
                try {
                    if (window.__wpcParkedSrcReleased || window.__wpcEarlyBuild) return false;
                    if (window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.parkEscape === 0) return false;
                    var r = window.wpcScriptRegistry;
                    if (!Array.isArray(r) || !r.length) return false;
                    if (!window.__wpcParkedScriptPaths) {
                        var s = {}, i, x, p;
                        for (i = 0; i < r.length; i++) {
                            x = r[i] && r[i].src;
                            if (!x) continue;
                            if (r[i].encoded) {
                                try { x = atob(x); } catch (z2) { continue; }
                            }
                            p = pp(x);
                            if (p && p !== "/") s[p] = 1;
                        }
                        window.__wpcParkedScriptPaths = s;
                        window.__wpcParkedSrcQueue = [];
                        window.wpcFlushParkedScriptSrcs = function() {
                            window.__wpcParkedSrcReleased = 1;
                            var q = window.__wpcParkedSrcQueue || [];
                            window.__wpcParkedSrcQueue = [];
                            for (var j = 0; j < q.length; j++) {
                                try { q[j][2](q[j][1]); } catch (z3) {}
                            }
                        };
                    }
                    var p2 = pp(v);
                    if (p2 && p2 !== "/" && window.__wpcParkedScriptPaths[p2]) {
                        window.__wpcParkedSrcQueue.push([el, v, write]);
                        return true;
                    }
                } catch (z) {}
                return false;
            };
            window.__wpcHeavyEmbedQueue = window.__wpcHeavyEmbedQueue || [];
            window.wpcFlushHeavyEmbeds = function() {
                window.__wpcHeavyEmbedsReleased = 1;
                var q = window.__wpcHeavyEmbedQueue || [];
                window.__wpcHeavyEmbedQueue = [];
                for (var j = 0; j < q.length; j++) {
                    try {
                        var el = q[j][1];
                        if (legacyGate && !q[j][3] && el && (el.tagName === "IFRAME" || el.tagName === "SCRIPT")) {
                            wrap(el, el.tagName === "SCRIPT", true);
                            var write = wrapped.get(el);
                            if (write) write(q[j][2]);
                            else el.src = q[j][2];
                        } else q[j][0].call(el, q[j][2]);
                    } catch (z3) {}
                }
                try { window.wpcRestoreAllParkedBackgrounds && window.wpcRestoreAllParkedBackgrounds(); } catch (z4) {}
            };
            window.wpcFlushHeavyEmbeds.wpcLiveEmbedOwners = 1;
            var eg = function(el, v, setter) {
                if (!wpcHeavyEmbedHeld(v)) return false;
                window.__wpcHeavyEmbedQueue.push([setter, el, v, 1]);
                try { el.setAttribute("data-wpc-embed-held", "1"); } catch (z) {}
                return true;
            };
            var wrap = function(el, script, skipOwn) {
                var inherited = function() { return wpcDomDescriptor(Object.getPrototypeOf(el), "src") || {}; };
                var initial = inherited();
                if (wrapped.has(el) || !initial.set) return;
                try {
                    var active = [], attr = wpcDomMethod(el, "setAttribute", skipOwn), attrValues = [];
                    var ownSrc = !skipOwn && Object.getOwnPropertyDescriptor(el, "src");
                    var srcOwner = function(kind) {
                        var current = inherited()[kind], previous = ownSrc && ownSrc[kind];
                        return previous && current === initial[kind] && !active.some(function(call) { return call.owner === previous; }) ? previous : current;
                    };
                    var reentering = function(v) {
                        return attrValues.includes(v) || active.some(function(call) { return call.args.length && Object.is(call.args[0], v); });
                    };
                    var writeSrc = function(v) {
                        var own = Object.getOwnPropertyDescriptor(el, "src");
                        if (!own || own.set !== setSrc) { el.src = v; return; }
                        wpcDomCall(active, srcOwner("set"), el, [ v ]);
                    };
                    var setSrc = function(v) {
                        if (!reentering(v) && (script && (mk(v) || pk(el, v, writeSrc)) || eg(el, v, writeSrc))) return;
                        wpcDomCall(active, srcOwner("set"), el, [ v ]);
                    };
                    var forwardAttr = function(n, v) {
                        if (String(n).toLowerCase() !== "src") return attr.apply(this, arguments);
                        attrValues.push(v);
                        try { return attr.apply(this, arguments); } finally { attrValues.pop(); }
                    };
                    var setAttr = function(n, v) {
                        if (!reentering(v) && String(n).toLowerCase() === "src") {
                            var writeAttr = function(x) {
                                if (el.setAttribute === setAttr) forwardAttr.call(el, n, x);
                                else el.setAttribute(n, x);
                            };
                            if (script && (mk(v) || pk(el, v, writeAttr)) || eg(el, v, writeAttr)) return;
                        }
                        return forwardAttr.apply(this, arguments);
                    };
                    Object.defineProperty(el, "src", {
                        configurable: true,
                        get: function() { return wpcDomCall(active, srcOwner("get"), el, []); },
                        set: setSrc
                    });
                    el.setAttribute = setAttr;
                    wrapped.set(el, writeSrc);
                } catch (e) {}
            };
            document.createElement = function() {
                var el = create.apply(this, arguments);
                if (el && (el.tagName === "SCRIPT" || el.tagName === "IFRAME")) wrap(el, el.tagName === "SCRIPT");
                return el;
            };
        } catch (e) {}
    }();
    // v7.21.108 — ROOT-HIDE GUARD. Google Translate's engine (gtranslate auto-switch)
    // sets display:none on <html> while it swaps text nodes and restores it ~84ms later.
    // Plugin-off that window sits before first content (invisible); with our early paint
    // it lands on a painted page = one full-white frame (falknerei: hide 49ms after the
    // first gesture, restore +84ms — the customer's "white flash / loads again"; also
    // fires hands-off when the chain loads naturally, the old 7285ms white). Author
    // !important beats non-important inline style, and the [style*=] scope keeps the
    // rule inert unless something inline-hides the root; both serializations covered.
    // Kill: wpcDelayV3Cfg.rootGuard=0 (cfg script precedes the loader tag).
    !function() {
        try {
            if (window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.rootGuard === 0) return;
            var g = document.createElement("style");
            g.id = "wpc-root-guard";
            g.textContent = 'html[style*="display: none"],html[style*="display:none"]{display:block!important}';
            (document.head || document.documentElement).appendChild(g);
        } catch (e) {}
    }();
    function e() {
        if ("undefined" != typeof DEBUG) try {
            console.log("%c[SCRIPT-DELAY]", "background:#f0ad4e;color:#000", [].slice.call(arguments).join(" "));
        } catch (e) {}
    }
    function t(e, t) {
        if (!e) return e;
        if (!t) return e;
        try {
            for (var r = atob(e), n = new Uint8Array(r.length), a = 0; a < r.length; a++) n[a] = r.charCodeAt(a);
            return new TextDecoder("utf-8").decode(n);
        } catch (t) {
            return e;
        }
    }
    function r(e, t) {
        if (t) for (var r in t) try {
            e.setAttribute(r, t[r]);
        } catch (e) {}
    }
    function n(e) {
        return e && (!0 === e.async || e.attributes && "async" in e.attributes);
    }
    function a(e) {
        return e && e.tagName && ("SCRIPT" === e.tagName || "LINK" === e.tagName);
    }
    function wpcIsEmbed(e) {
        var t = e && e.tagName;
        return "IFRAME" === t || "FRAME" === t || "OBJECT" === t || "EMBED" === t;
    }
    function wpcSameOrigin(w) {
        if (!w || /^(about|javascript):/i.test(w)) return !0;
        try {
            return new URL(w, location.href).origin === location.origin;
        } catch (x) {
            return !1;
        }
    }
    function wpcLoaded(e) {
        var t = e.tagName;
        if ("IMG" === t) return !(!e.complete || !e.currentSrc && !e.getAttribute("src"));
        if (!wpcIsEmbed(e)) return !0;
        if (!1 === e.isConnected || e.hasAttribute("data-wpc-src")) return !1;
        var u = e.getAttribute("src") || "", w = e.src || e.data || "";
        if (wpcSameOrigin(w)) try {
            var d = e.contentDocument;
            if (d) return "complete" === d.readyState && !("about:blank" === d.URL && "" !== u && "about:blank" !== u && 0 !== u.indexOf("javascript:"));
        } catch (x) {}
        var m = wpcHeadLoads || wpcEmbedSeen;
        if (!m) return null;
        if (m.has(e)) return m.get(e) === w;
        if (wpcHeadLoads && !(wpcHeadBefore && wpcHeadBefore.has(e)) || !wpcEmbedAtBoot.has(e)) return !1;
        try {
            if (w && !wpcRtFull && !performance.getEntriesByName(w).length && !performance.getEntriesByName(w.split("#")[0]).length) return !1;
        } catch (x) {}
        return null;
    }
    // An image's load listener added before the release is native; one that throws before the release is called again at it.
    var wpcImgWraps = [];
    function wpcImgCap(r) {
        return "boolean" == typeof r ? r : !(!r || !r.capture);
    }
    function wpcImgNative(e) {
        var g = window.wpcDelayV3Cfg;
        return !c && "IMG" === e.tagName && !(g && 1 === +g.imgLoadHold);
    }
    function wpcImgAdd(e, t, r) {
        if (!t || "function" != typeof t && "function" != typeof t.handleEvent) return y.call(e, "load", t, r);
        var k = wpcImgCap(r), i;
        for (i = 0; i < wpcImgWraps.length; i++) if (wpcImgWraps[i].target === e && wpcImgWraps[i].listener === t && wpcImgWraps[i].cap === k && !(wpcImgWraps[i].opt && wpcImgWraps[i].opt.signal && wpcImgWraps[i].opt.signal.aborted)) return;
        var w = function(ev) {
            if (r && "object" == typeof r && r.once) wpcImgDrop(e, t, k);
            if (c) return "function" == typeof t ? t.call(this, ev) : t.handleEvent(ev);
            try {
                return "function" == typeof t ? t.call(this, ev) : t.handleEvent(ev);
            } catch (x) {
                wpcImgDrop(e, t, k);
                try {
                    f.call(e, "load", w, r);
                } catch (z) {}
                wpcImgRequeue(e, t, r, k);
            }
        };
        y.call(e, "load", w, r);
        wpcImgWraps.push({
            target: e,
            listener: t,
            cap: k,
            wrap: w,
            opt: r
        });
    }
    function wpcImgDrop(e, t, k) {
        for (var i = 0; i < wpcImgWraps.length; i++) if (wpcImgWraps[i].target === e && wpcImgWraps[i].listener === t && wpcImgWraps[i].cap === k) return wpcImgWraps.splice(i, 1)[0];
        return null;
    }
    function wpcImgRequeue(e, t, r, k) {
        var n = {
            target: e,
            listener: t,
            options: r,
            cap: k,
            fired: !0,
            held: !0
        }, g = r && "object" == typeof r ? r.signal : null;
        if (g) {
            if (g.aborted) return;
            y.call(g, "abort", function() {
                n.removed = !0;
            });
        }
        p.load.push(n);
    }
    function wpcElementLoadListener(e, t, r) {
        if (!e.nodeType) return y.call(e, "load", t, r);
        if (wpcImgNative(e)) return wpcImgAdd(e, t, r);
        var n = {
            target: e,
            listener: t,
            options: r,
            cap: "boolean" == typeof r ? r : !(!r || !r.capture),
            fired: !1,
            held: !c
        };
        y.call(e, "load", t, r), n.held && f.call(e, "load", t, r);
        var g = r && "object" == typeof r ? r.signal : null;
        if (g) {
            if (g.aborted) return;
            y.call(g, "abort", function() {
                n.removed = !0;
            });
        }
        y.call(e, "load", function() {
            n.fired = !0;
        }, {
            once: !0
        }), p.load.push(n);
    }
    function wpcFireLoad(t) {
        try {
            var r = new Event("load");
            try {
                Object.defineProperty(r, "target", {
                    value: t.target === window ? window : t.target,
                    writable: !1
                });
            } catch (e) {}
            "function" == typeof t.listener ? wpcKeepInvoke(t.listener, t.target, [ r ]) : t.listener && "function" == typeof t.listener.handleEvent && wpcKeepInvoke(t.listener.handleEvent, t.listener, [ r ]);
        } catch (t) {
            e("load listener error:", t);
        }
    }
    // Suppress only the next native duplicate for this element and source. Keep listening
    // during the guard so a source change can deliver its own load immediately.
    function wpcFireLoadOnce(t) {
        var g = window.wpcDelayV3Cfg, el = t.target, done = !1, guard, back,
            replaySrc = el.src, replayCurrentSrc = el.currentSrc || el.src;
        if (!(g && 1 === +g.replayLoadOnce) || t.fired || t.options && t.options.once) return wpcFireLoad(t);
        back = function() {
            if (done) return;
            done = !0;
            f.call(el, "load", guard, t.options);
            if (!t.removed) y.call(el, "load", t.listener, t.options);
        };
        guard = function(ev) {
            var duplicate = el.src === replaySrc && (el.currentSrc || el.src) === replayCurrentSrc;
            back();
            if (!duplicate && !t.removed) {
                if ("function" == typeof t.listener) t.listener.call(el, ev);
                else if (t.listener && "function" == typeof t.listener.handleEvent) t.listener.handleEvent(ev);
            }
        };
        try {
            f.call(el, "load", t.listener, t.options);
            y.call(el, "load", guard, t.options);
        } catch (x) {
            return wpcFireLoad(t);
        }
        setTimeout(back, 1e3);
        wpcFireLoad(t);
    }
    function wpcElementReplay(t) {
        if (!t.removed) {
            var k = !(!t.options || !t.options.once), g = t.fired && !(wpcIsEmbed(t.target) && t.target.hasAttribute("data-wpc-src")) ? t.held : wpcLoaded(t.target), z = function() {
                if (k) try {
                    f.call(t.target, "load", t.listener, t.options);
                } catch (x) {}
                wpcFireLoadOnce(t);
            };
            if (t.held && !(g && k)) try {
                y.call(t.target, "load", t.listener, t.options);
            } catch (x) {}
            null === g ? setTimeout(function() {
                t.removed || t.fired || z();
            }, 2e3) : g && (t.held ? wpcFireLoadOnce(t) : z());
        }
    }
    // Zone failover: delayed srcs may ride the CDN host (cfg.cdnHost). Natural-form zone URLs
    // carry the origin path verbatim, so recovery is a host swap; legacy /a: URLs embed the
    // origin outright. One executed-script error flips the whole session to origin-first.
    var wpcCdnH = "", wpcZoneDn = 0;
    try {
        wpcCdnH = window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.cdnHost ? String(window.wpcDelayV3Cfg.cdnHost) : "";
    } catch (e) {}
    try {
        wpcZoneDn = sessionStorage.getItem("wpcJsZoneDown") ? 1 : 0;
    } catch (e) {}
    function wpcOriginOf(u) {
        if (!wpcCdnH || !u || u.indexOf("//" + wpcCdnH) === -1) return "";
        var p = u.indexOf("//" + wpcCdnH) + 2 + wpcCdnH.length, rest = u.slice(p);
        // The legacy /a: form is a PREFIX of the zone path, never a substring anywhere in it.
        // Matching it loose turned a natural URL whose own path contains "/a:" (a plugin dir
        // literally named a:b) into a wrong origin, so its failover 404'd forever.
        var m = /^\/(?:m:[01]\/|font:true\/)?a:(.+)$/.exec(rest);
        if (m) {
            var o = m[1];
            if (o.indexOf("//") === 0) o = "https:" + o;
            if (o.indexOf("http") !== 0) o = location.origin + "/" + o.replace(/^\/+/, "");
            return o;
        }
        return location.origin + rest;
    }
    function wpcZoneFail() {
        wpcZoneDn = 1;
        try {
            sessionStorage.setItem("wpcJsZoneDown", "1");
        } catch (e) {}
    }
    function wpcJsDecode(s, en) {
        return t(s, en);
    }
    function wpcJsSrc(u) {
        if (wpcZoneDn) {
            var o = wpcOriginOf(u);
            if (o) return o;
        }
        return u;
    }
    function wpcEarlySrc(n, u, s) {
        var prev = window.__wpcEarlyBuild;
        s.hasAttribute && s.hasAttribute("data-wpc-early") && (window.__wpcEarlyBuild = 1);
        try {
            n.src = u;
        } finally {
            window.__wpcEarlyBuild = prev;
        }
    }
    function wpcFbErr(s, p) {
        return function() {
            var o = wpcOriginOf(s.src);
            if (!o || s.getAttribute("data-wpc-fb")) return p();
            wpcZoneFail();
            // A FRESH element, never cloneNode: the platform copies the "already started" flag
            // onto a script clone, so a clone of a failed tag never fetches, never fires load or
            // error, and the awaited retry held the whole replay chain forever (namaum.com).
            var n = document.createElement("script"), at = s.attributes, al = at ? at.length : 0, fbFired = 0, fb = function() { if (!fbFired) { fbFired = 1; p(); } };
            for (var ai = 0; ai < al; ai++) { if (at[ai].name !== "src") { try { n.setAttribute(at[ai].name, at[ai].value); } catch (z) {} } }
            // async/defer are IDL properties here, not content attributes: a fresh element
            // defaults async=true, so the retry would be order-free without this.
            n.async = s.async, n.defer = s.defer,
            wpcEntryOf && wpcEntryOf.has(s) && wpcEarlyBind(n, wpcEntryOf.get(s)),
            wpcEarlySrc(n, o, s), n.setAttribute("data-wpc-fb", "1"),
            y.call(n, "load", fb, { once: !0 }), y.call(n, "error", fb, { once: !0 }),
            setTimeout(fb, 30000),
            s.parentNode ? s.parentNode.replaceChild(n, s) : (document.head || document.documentElement).appendChild(n);
        };
    }
    var wpcEv = {
        on: 0,
        re: 0,
        n: 0,
        log: [],
        seen: new WeakMap,
        had: new WeakMap,
        jqAdd: 0,
        closed: 0
    };
    var wpcEvPending = [], wpcEvQueued = !1, wpcEvIds = new WeakMap, wpcEvSeq = 0, wpcEvUnwrap = [];
    var wpcNativeTimeout = window.setTimeout, wpcYieldChannel = null, wpcYieldQueue = [], wpcReadyDrain = null, wpcReadyIn = 0;
    if (window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.afterFirstPaint === 1) (function() {
        var promise, resolve, ready = !1, cap, frame, timer;
        var add = EventTarget.prototype.addEventListener, remove = EventTarget.prototype.removeEventListener;
        function finish() {
            if (ready) return;
            ready = !0;
            clearTimeout(cap);
            clearTimeout(timer);
            if (frame && window.cancelAnimationFrame) window.cancelAnimationFrame(frame);
            remove.call(document, "visibilitychange", visibility, !0);
            if (resolve) resolve();
        }
        function tick() {
            timer = wpcNativeTimeout.call(window, function() {
                if (ready) return;
                if (!window.__wpcEngaged && !document.hidden && document.visibilityState === "visible" && typeof window.requestAnimationFrame === "function"
                    && window.PerformanceObserver && PerformanceObserver.supportedEntryTypes && PerformanceObserver.supportedEntryTypes.indexOf("paint") !== -1
                    && !performance.getEntriesByType("paint").length) { frame = window.requestAnimationFrame(tick); return; }
                finish();
            }, 0);
        }
        function visibility() {
            if (document.hidden || document.visibilityState !== "visible") tick();
        }
        function wait() {
            if (window.__wpcEngaged) finish();
            if (!promise) promise = ready ? Promise.resolve() : new Promise(function(done) {
                resolve = done;
                cap = wpcNativeTimeout.call(window, finish, 250);
                if (document.hidden || document.visibilityState !== "visible" || typeof window.requestAnimationFrame !== "function") tick();
                else frame = window.requestAnimationFrame(tick);
            });
            return promise;
        }
        function gate(fn, returnsPromise) {
            return function() {
                if (window.__wpcEngaged) finish();
                if (ready) return fn.apply(this, arguments);
                var self = this, args = arguments, press = wpcPressNow, late = wpcPressLate;
                var pending = wait().then(function() {
                    var previous = wpcPressNow, previousLate = wpcPressLate;
                    wpcPressNow = press;
                    wpcPressLate = late;
                    try { return fn.apply(self, args); } finally { wpcPressNow = previous; wpcPressLate = previousLate; }
                });
                if (returnsPromise) return pending;
            };
        }
        function gesture(fn) {
            return function() {
                var ev = arguments[1] && arguments[1].type ? arguments[1] : arguments[0];
                if (ev && ev.isTrusted && /^(?:pointerdown|touchstart|keydown|click|wheel)$/.test(ev.type)) finish();
                return fn.apply(this, arguments);
            };
        }
        add.call(document, "visibilitychange", visibility, !0);
        wpcAfterInput = gesture(wpcAfterInput);
        wpcTapDefer = gesture(wpcTapDefer);
        wpcEarlyRun = gate(wpcEarlyRun, !0);
        S = gate(S, !0);
        D = gate(D, !1);
        I = gate(I, !1);
    })();
    function wpcReleaseOn(key) {
        var cfg = window.wpcDelayV3Cfg;
        return !!(cfg && +cfg[key] === 1);
    }
    function wpcGestureBeforeBoot() {
        if (wpcReleaseOn("releaseNeedsGesture")) return window.wpcGestureSeen === 1;
        return window.wpcGestureSeen === 1 || !!(document.documentElement.classList && document.documentElement.classList.contains("wpc-bgl255"));
    }
    function wpcTrustedCohort() {
        var cfg = window.wpcDelayV3Cfg;
        return !!cfg && +cfg.trusted === 1;
    }
    function wpcFineMoveOn() {
        if (!window.wpcDelayV3Cfg || 1 !== +window.wpcDelayV3Cfg.trustedFineMove || !wpcTrustedCohort()) return !1;
        try {
            return !!(window.matchMedia && window.matchMedia("(hover: hover) and (pointer: fine)").matches);
        } catch (z) {
            return !1;
        }
    }
    var wpcFineMoveFrom = null;
    function wpcFineMoveShort(ev) {
        if (!ev || ev.isTrusted !== !0 || !/^(?:mousemove|pointermove)$/.test(ev.type) || !wpcFineMoveOn()) return !1;
        var x = +ev.clientX || 0, y = +ev.clientY || 0;
        if (!wpcFineMoveFrom) {
            wpcFineMoveFrom = [ x, y ];
            return !0;
        }
        return Math.abs(x - wpcFineMoveFrom[0]) + Math.abs(y - wpcFineMoveFrom[1]) < 4;
    }
    function wpcHintEvent(ev) {
        if (ev && ev.isTrusted === !0 && /^(?:mousemove|pointermove)$/.test(ev.type) && wpcFineMoveOn()) return !1;
        return !!ev && wpcTrustedCohort() && /^(?:mousemove|mouseover|pointermove|scroll)$/.test(ev.type);
    }
    function wpcHardEvent(ev) {
        return !!ev && ev.isTrusted !== false && /^(?:pointerdown|touchstart|keydown|click|wheel)$/.test(ev.type);
    }
    function wpcHardStart() {
        return wpcTrustedCohort() ? window.wpcHardSeen === 1 : wpcGestureBeforeBoot() || window.wpcAfterHeroGesture === 1;
    }
    function wpcHardNote() {
        window.wpcHardSeen = 1;
        if (window.wpcFreshDue === 1) {
            window.wpcFreshDue = 0;
            try {
                localStorage.setItem("fresh", String(Date.now()));
            } catch (z) {}
        }
    }
    function wpcFreshWrite() {
        if ((wpcScriptQueue || wpcReleaseAfterQueue) && !wpcRegistryOpen) return;
        if (!wpcTrustedCohort() || window.wpcHardSeen === 1) {
            try {
                localStorage.setItem("fresh", String(Date.now()));
            } catch (z) {}
            return;
        }
        if (window.wpcFreshDue === 1) return;
        window.wpcFreshDue = 1;
        var types = [ "pointerdown", "touchstart", "keydown", "click", "wheel" ], on = function(ev) {
            if (!wpcHardEvent(ev)) return;
            for (var i = 0; i < types.length; i++) f.call(window, types[i], on, !0);
            wpcHardNote();
        };
        for (var i = 0; i < types.length; i++) y.call(window, types[i], on, {
            capture: !0,
            passive: !0
        });
    }
    function wpcYield(next) {
        try {
            if (window.scheduler && "function" == typeof window.scheduler.yield) {
                window.scheduler.yield().then(next, next);
                return;
            }
        } catch (z) {}
        try {
            if ("function" == typeof MessageChannel) {
                if (!wpcYieldChannel) {
                    wpcYieldChannel = new MessageChannel;
                    wpcYieldChannel.port1.onmessage = function() {
                        var f = wpcYieldQueue.shift();
                        f && f();
                    };
                }
                wpcYieldQueue.push(next);
                wpcYieldChannel.port2.postMessage(0);
                return;
            }
        } catch (z) {}
        wpcNativeTimeout.call(window, next, 0);
    }
    function wpcEach(list, fn, done) {
        if (!wpcReleaseOn("releaseYield")) {
            list.forEach(fn);
            done();
            return;
        }
        var items = list.slice(), at = 0;
        (function step() {
            if (at >= items.length) {
                done();
                return;
            }
            var item = items[at++];
            try {
                fn(item);
            } catch (x) {
                e("release step error:", x);
            }
            at < items.length ? wpcYield(step) : step();
        })();
    }
    var wpcNoTransitionEl = null, wpcNoTransitionBelt = null, wpcNoTransitionDue = 0, wpcNoTransitionEnded = 0;
    function wpcNoTransitionOn() {
        wpcNoTransitionDue = 0;
        if (wpcNoTransitionEl || !wpcReleaseOn("releaseNoTransition")) return;
        try {
            var st = document.createElement("style");
            st.id = "wpc-release-no-transition";
            st.textContent = "*,*::before,*::after{transition:none!important}";
            (document.head || document.documentElement).appendChild(st);
            wpcNoTransitionEl = st;
            wpcNoTransitionBelt = wpcNativeTimeout.call(window, wpcNoTransitionOff, 1e4);
        } catch (z) {}
        if (wpcNoTransitionEnded) {
            wpcNoTransitionEnded = 0;
            wpcNoTransitionEnd();
        }
    }
    function wpcNoTransitionOff() {
        var st = wpcNoTransitionEl;
        if (!st) return;
        wpcNoTransitionEl = null;
        wpcNoTransitionBelt && clearTimeout(wpcNoTransitionBelt);
        wpcNoTransitionBelt = null;
        try {
            st.parentNode && st.parentNode.removeChild(st);
        } catch (z) {}
    }
    function wpcNoTransitionEnd() {
        if (!wpcNoTransitionEl) {
            wpcNoTransitionDue && (wpcNoTransitionEnded = 1);
            return;
        }
        var gone = function() {
            wpcNoTransitionOff();
        };
        try {
            if (window.requestAnimationFrame) {
                window.requestAnimationFrame(function() {
                    window.requestAnimationFrame(gone);
                });
                return;
            }
        } catch (z) {}
        gone();
    }
    var wpcScriptQueue = !!(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.scriptQueue > 0), wpcQueueOpen = false, wpcQueueDcl = false;
    var wpcQueueLoadSeen = wpcScriptQueue && typeof WeakSet === "function" ? new WeakSet : null;
    var wpcReleaseAfterQueue = !!(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.releaseAfterQueue > 0), wpcRegistryOpen = false, wpcQueueContinue = null;
    var wpcKeepReplay = null, wpcKeepDisabled = false, wpcKeepPhases = 0, wpcKeepClosed = false, wpcKeepSubmittedForms = [];
    function wpcKeepEligible(el) {
        return el && el.ownerDocument === document && el.isConnected && document.documentElement.contains(el)
            && (!el.getRootNode || el.getRootNode() === document) && /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName)
            && !/^(password|file|hidden|submit|button|reset|image)$/i.test(el.type || "") && !el.disabled && !el.readOnly && !Element.prototype.hasAttribute.call(el, "readonly")
            && !(el.matches && el.matches(":disabled")) && !el.isContentEditable && (!el.form || wpcKeepSubmittedForms.indexOf(el.form) < 0)
            && !(el.closest && el.closest("[data-wpc-no-keep]")) && !(el.form && Element.prototype.hasAttribute.call(el.form, "data-wpc-no-keep"));
    }
    function wpcKeepState(el, defaults) {
        if (el.tagName === "SELECT") {
            var options = el.options || [], state = [], selected = -1;
            if (defaults && !el.multiple) {
                for (var j = 0; j < options.length; j++) {
                    if (options[j].defaultSelected) selected = j;
                }
                if (selected < 0 && el.size <= 1) {
                    for (var j = 0; j < options.length; j++) {
                        if (!options[j].disabled && !(options[j].parentNode && options[j].parentNode.tagName === "OPTGROUP" && options[j].parentNode.disabled)) { selected = j; break; }
                    }
                }
            }
            for (var j = 0; j < options.length; j++) state.push(defaults ? el.multiple ? options[j].defaultSelected : j === selected : options[j].selected);
            return state.join(",");
        }
        if (/^(checkbox|radio)$/i.test(el.type || "")) return defaults ? el.defaultChecked : el.checked;
        if (defaults && el.tagName === "INPUT" && el.value !== el.defaultValue && (/^(number|range|color|date|datetime-local|month|week|time|url|email)$/i.test(el.type || "") || /[\r\n]/.test(el.defaultValue || ""))) {
            var copy = el.cloneNode(false);
            copy.value = copy.defaultValue;
            return copy.value;
        }
        return defaults ? el.defaultValue : el.value;
    }
    function wpcKeepDrop() {
        if (wpcKeepClosed || wpcKeepDisabled) wpcKeepSubmittedForms = [];
        var replay = wpcKeepReplay;
        if (!replay) return;
        wpcKeepReplay = null;
        clearTimeout(replay.cap);
        clearTimeout(replay.soon);
        clearTimeout(replay.tail);
        f.call(document, "input", wpcKeepChanged, true);
        f.call(document, "change", wpcKeepChanged, true);
        f.call(document, "submit", wpcKeepSubmitted, true);
        replay.controls = [];
    }
    function wpcKeepSave(saved, el, trusted) {
        var state = wpcKeepState(el, false), at = -1;
        for (var k = 0; k < saved.length; k++) {
            var prior = saved[k];
            if (prior.el === el || (!prior.el.isConnected && el.form && prior.form === el.form && prior.name && prior.name === el.name
                && prior.tag === el.tagName && prior.type === el.type && (!/^(checkbox|radio)$/i.test(el.type || "") || prior.value === el.value))) { at = k; break; }
        }
        if (state === wpcKeepState(el, true)) {
            if (trusted && at >= 0) saved.splice(at, 1);
            return;
        }
        if (at >= 0) { saved[at].el = el; saved[at].state = state; }
        else if (saved.length < 500) saved.push({ el: el, state: state, tag: el.tagName, type: el.type, name: el.name || "", form: el.form, value: el.value });
    }
    function wpcKeepChanged(ev) {
        try {
            var replay = wpcKeepReplay, el = ev.target;
            if (!replay || ev.isTrusted !== true || !wpcKeepEligible(el)) return;
            if (el.type === "radio" && el.name) {
                replay.controls.slice().forEach(function(rec) {
                    if (rec.type === "radio" && rec.name === el.name && rec.form === el.form && wpcKeepEligible(rec.el)) wpcKeepSave(replay.controls, rec.el, true);
                });
            }
            wpcKeepSave(replay.controls, el, true);
            if (!replay.controls.length) wpcKeepDrop();
        } catch (x) { wpcKeepDisabled = true; wpcKeepDrop(); }
    }
    function wpcKeepDropForm(form) {
        if (!wpcKeepClosed && wpcKeepSubmittedForms.indexOf(form) < 0) wpcKeepSubmittedForms.push(form);
        var replay = wpcKeepReplay;
        if (!replay) return;
        replay.controls = replay.controls.filter(function(rec) { return rec.form !== form; });
        if (!replay.controls.length) wpcKeepDrop();
    }
    function wpcKeepSubmitted(ev) {
        if (ev.isTrusted === true) wpcKeepDropForm(ev.target);
    }
    function wpcKeepReplayStart(phase) {
        try {
            if (!(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.replayKeepTyped === 1) || wpcKeepDisabled || wpcKeepClosed
                || (wpcKeepPhases & phase) || (wpcKeepReplay && wpcKeepReplay.ending)) return;
            wpcKeepPhases |= phase;
            if (!document.forms || !document.forms.length) return;
            var walker = document.createTreeWalker ? document.createTreeWalker(document.documentElement, 1, {
                acceptNode: function(el) { return /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) ? 1 : 3; }
            }) : null;
            var controls = walker ? null : document.querySelectorAll("input,textarea,select"), saved = wpcKeepReplay ? wpcKeepReplay.controls : [];
            for (var j = 0; j < 500; j++) {
                var el = walker ? walker.nextNode() : controls[j];
                if (!el) break;
                if (wpcKeepEligible(el)) wpcKeepSave(saved, el, false);
            }
            if (saved.length && !wpcKeepReplay) {
                var replay = wpcKeepReplay = { controls: saved, ending: false, cap: 0, soon: 0, tail: 0 };
                replay.cap = wpcNativeTimeout.call(window, function() { if (wpcKeepReplay === replay) { wpcKeepClosed = true; wpcKeepDrop(); } }, 3000);
                y.call(document, "input", wpcKeepChanged, true);
                y.call(document, "change", wpcKeepChanged, true);
                y.call(document, "submit", wpcKeepSubmitted, true);
            }
        } catch (x) { wpcKeepDisabled = true; wpcKeepDrop(); }
    }
    var wpcDelayedOn = !!(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.tapNavOnce === 1);
    var wpcDelayedRun = 0, wpcDelayedEls = wpcDelayedOn && "function" == typeof WeakSet ? new WeakSet : null;
    function wpcKeepInvoke(fn, target, args) {
        if (!wpcDelayedOn) { return fn.apply(target, args || []); }
        wpcDelayedRun++;
        try { return fn.apply(target, args || []); } finally { wpcDelayedRun--; }
    }
    function wpcDelayedOrigin() {
        var cs = document.currentScript;
        return wpcDelayedRun > 0 || !!(cs && wpcDelayedEls && wpcDelayedEls.has(cs));
    }
    if (wpcDelayedOn) { window.wpcDelayedOrigin = wpcDelayedOrigin; }
    if (wpcDelayedOn) {
        window.setTimeout = function(fn) {
            if ("function" != typeof fn || !wpcDelayedOrigin()) { return wpcNativeTimeout.apply(window, arguments); }
            var args = Array.prototype.slice.call(arguments);
            args[0] = function() { return wpcKeepInvoke(fn, this, arguments); };
            return wpcNativeTimeout.apply(window, args);
        };
    }
    function wpcKeepSet(el, key, value) {
        var proto = el.tagName === "SELECT" ? HTMLSelectElement.prototype : el.tagName === "TEXTAREA" ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
        Object.getOwnPropertyDescriptor(proto, key).set.call(el, value);
    }
    function wpcKeepRestore(replay) {
        try {
            if (!replay || wpcKeepReplay !== replay || wpcKeepDisabled) return;
            var pending = [];
            replay.controls.forEach(function(rec) {
                var el = rec.el;
                if (!el.isConnected || !document.documentElement.contains(el)) {
                    el = null;
                    if (rec.name && rec.form && rec.form.isConnected && document.documentElement.contains(rec.form)) {
                        var controls = rec.form.elements;
                        for (var j = 0; j < controls.length && j < 500; j++) {
                            var candidate = controls[j];
                            if (wpcKeepEligible(candidate) && candidate.form === rec.form && candidate.name === rec.name && candidate.tagName === rec.tag && candidate.type === rec.type
                                && (!/^(checkbox|radio)$/i.test(rec.type) || candidate.value === rec.value)
                                && wpcKeepState(candidate, false) === wpcKeepState(candidate, true)
                                && !replay.controls.some(function(other) { return other !== rec && other.el === candidate; })
                                && !pending.some(function(p) { return p.el === candidate; })) { el = candidate; break; }
                        }
                    }
                }
                if (!wpcKeepEligible(el) || !el.isConnected || !document.documentElement.contains(el) || el.tagName !== rec.tag || el.type !== rec.type || (el.name || "") !== rec.name) return;
                var before = wpcKeepState(el, false);
                if (before !== wpcKeepState(el, true) || before === rec.state) return;
                if (el.type === "radio" && el.name) {
                    var group = el.form ? el.form.elements : document.querySelectorAll('input[type="radio"]');
                    for (var j = 0; j < group.length && j < 500; j++) {
                        if (group[j].type === "radio" && group[j].name === el.name && group[j].form === el.form && group[j].checked !== group[j].defaultChecked) return;
                    }
                }
                pending.push({ el: el, state: rec.state, before: before, rec: rec });
            });
            pending.forEach(function(rec) {
                var el = rec.el;
                if (el.tagName === "SELECT") {
                    var selected = rec.state.split(",");
                    if (el.multiple) {
                        var setter = Object.getOwnPropertyDescriptor(HTMLOptionElement.prototype, "selected").set;
                        for (var j = 0; j < el.options.length; j++) setter.call(el.options[j], selected[j] === "true");
                    } else {
                        var at = selected.indexOf("true");
                        wpcKeepSet(el, "value", at < 0 ? "" : el.options[at].value);
                        if (el.selectedIndex !== at) wpcKeepSet(el, "selectedIndex", at);
                    }
                } else wpcKeepSet(el, /^(checkbox|radio)$/i.test(el.type || "") ? "checked" : "value", rec.state);
                rec.rec.el = el;
            });
            pending.forEach(function(rec) {
                if (rec.el.isConnected && wpcKeepState(rec.el, false) !== rec.before) {
                    rec.el.dispatchEvent(new Event("input", { bubbles: true }));
                    rec.el.dispatchEvent(new Event("change", { bubbles: true }));
                }
            });
        } catch (x) { wpcKeepDisabled = true; wpcKeepDrop(); }
    }
    function wpcKeepReplayEnd() {
        try {
            wpcKeepClosed = true;
            wpcKeepSubmittedForms = [];
            var replay = wpcKeepReplay;
            if (!replay || replay.ending) return;
            replay.ending = true;
            wpcKeepRestore(replay);
            if (wpcKeepReplay !== replay) return;
            replay.soon = wpcNativeTimeout.call(window, function() { replay.soon = 0; wpcKeepRestore(replay); }, 0);
            replay.tail = wpcNativeTimeout.call(window, function() {
                replay.tail = 0;
                try { wpcKeepRestore(replay); }
                finally { if (wpcKeepReplay === replay) wpcKeepDrop(); }
            }, 250);
        } catch (x) { wpcKeepDisabled = true; wpcKeepDrop(); }
    }
    var wpcQueueTrigger = "", wpcQueueCause = "queue", wpcRegistryCause = "gesture", wpcReplayCause;
    function wpcQueueRelease(registry, gestureAccepted, trigger) {
        if (registry === true && wpcTrustedCohort() && !gestureAccepted && !wpcHardStart() && !wpcRegistryOpen && !(trigger === "content-hidden" && wpcContentHiddenReason())) return;
        var cause = trigger === "cap" || trigger === "content-hidden" ? "timeout" : registry === true ? "gesture" : "queue";
        if (cause === "gesture") wpcLcpFinalize();
        if (cause === "gesture" && !wpcLcpGo) wpcNativeTimeout.call(window, wpcLcpPass, 0);
        if (!wpcQueueOpen) {
            wpcQueueTrigger = trigger || (registry === true ? "registry" : "explicit");
            wpcQueueCause = cause;
        }
        wpcQueueOpen = true;
        if (registry === true) {
            if (!wpcRegistryOpen) wpcRegistryCause = cause;
            wpcRegistryOpen = true;
            try {
                if (typeof window.wpcOwnRootClass === "function") {
                    window.__wpcEngaged = 1;
                    window.wpcOwnRootClass("wpc-bgl255");
                }
            } catch (x) {}
            try { window.wpcFlushHeavyEmbeds && window.wpcFlushHeavyEmbeds(); } catch (x) {}
            if (window.wpcScriptsLoadedAt) wpcFreshWrite();
            if (wpcQueueContinue) { var resume = wpcQueueContinue; wpcQueueContinue = null; resume(); }
        }
        if (wpcQueueDcl) D();
    }
    function wpcContentHiddenReason() {
        var cfg = window.wpcDelayV3Cfg, reason = cfg && cfg.pageHiddenStart;
        return /^(body|content)$/.test(reason) && document.visibilityState === "visible" && window.innerWidth > 0 && window.innerHeight > 0 ? reason : "";
    }
    function wpcStartContentHidden() {
        var reason = wpcContentHiddenReason(), cfg = window.wpcDelayV3Cfg;
        if (!cfg || !/^(body|content)$/.test(cfg.pageHiddenStart) || reason && window.wpcContentHiddenStart === reason) return;
        var why = !reason ? "visibility" : c && (wpcRegistryOpen || !wpcScriptQueue || wpcReleaseAfterQueue || !Array.isArray(wpcScriptRegistry) || !wpcScriptRegistry.some(function(entry) {
            return !(entry.attributes && entry.attributes["data-wpc-queue"] === "1");
        })) ? "already-started" : window.wpcJqueryDeferMarker && !window.wpcJqueryDeferMarker.r ? "jquery-defer"
            : wpcRealRS() === "loading" || (wpcScriptQueue || wpcReleaseAfterQueue) && !wpcQueueDcl ? "dom-ready" : +cfg.afterFirstPaint === 1 ? "paint-gate" : "";
        if (why) {
            cfg.pageHiddenStart = 1;
            window.wpcContentHiddenStart = "refused:" + why;
            return;
        }
        if (+cfg.pageHiddenReplay === 1) cfg.replayLoadOnce = 1;
        if (wpcScriptQueue || wpcReleaseAfterQueue) wpcQueueRelease(true, false, "content-hidden");
        else D("timeout");
        window.wpcContentHiddenStart = reason;
    }
    function wpcQueueNativeScript() {
        var s = document.currentScript;
        return !!(s && /^(?:wpc-(?:body-js|body-instruments|rum-beacon|vitals|vitals-config|dev-check|font-rt|embed-gate)$|wpc-cfg-)/.test(s.id || "") || s && !s.src && /^\s*(?:window\.wpcVitals\s*=\s*\{|function\s+wpcVSend\s*\()/.test(s.text || s.textContent || ""));
    }
    var o = 0, c = !1, i = !1, l = "loading", d = !1, s = !1, eventsReplayed = !1, wpcContentLoadedSent = false, u = [], p = {
        load: [],
        DOMContentLoaded: [],
        readystatechange: [],
        pageshow: [],
        visibilitychange: []
    }, y = EventTarget.prototype.addEventListener.__wpcCR || EventTarget.prototype.addEventListener, f = EventTarget.prototype.removeEventListener, h = EventTarget.prototype.dispatchEvent;
    var wpcAddListener, wpcRemoveListener, wpcDispatchEvent, wpcOwnersHeld = false;
    window.wpcRestoreOwners = function() {
        if (wpcScriptQueue) return;
        if ("function" == typeof window.wpcReplayHeld && window.wpcReplayHeld()) { wpcOwnersHeld = true; return; }
        wpcOwnersHeld = false;
        if (EventTarget.prototype.addEventListener === wpcAddListener) EventTarget.prototype.addEventListener = wpcStickyLifecycle ? wpcStickyAddEventListener : y;
        if (EventTarget.prototype.removeEventListener === wpcRemoveListener) EventTarget.prototype.removeEventListener = wpcStickyLifecycle ? wpcStickyRemoveEventListener : f;
    };
    window.wpcOwnersHeld = function() { return wpcOwnersHeld; };
    var wpcHeadLoads = "function" == typeof WeakMap && window.wpcEmbedLoads instanceof WeakMap ? window.wpcEmbedLoads : null, wpcHeadBefore = wpcHeadLoads && "function" == typeof WeakSet && window.wpcEmbedBefore instanceof WeakSet ? window.wpcEmbedBefore : null, wpcEmbedSeen = "function" == typeof WeakMap && "function" == typeof WeakSet ? new WeakMap : null, wpcEmbedAtBoot = wpcEmbedSeen ? new WeakSet : null, wpcRtFull = !1;
    try {
        wpcEmbedSeen && (y.call(document, "load", function(e) {
            var t = e && e.target;
            wpcIsEmbed(t) && wpcEmbedSeen.set(t, t.src || t.data || "");
        }, !0), [].forEach.call(document.querySelectorAll("iframe,frame,object,embed"), function(e) {
            wpcEmbedAtBoot.add(e);
        }));
        wpcRtFull = performance.getEntriesByType("resource").length >= 250, y.call(performance, "resourcetimingbufferfull", function() {
            wpcRtFull = !0;
        });
    } catch (x) {}
    document.readyState;
    // v7.21.170 — NEVER REPORT A STAGE EARLIER THAN THE NATIVE ONE (customer-diagnosed,
    // twice, to the exact getter). .162's "truth until replay" INVERTED the race: the
    // moment interaction triggered the replay (c), the getter regressed a complete
    // document back to "loading" — so one-shot readyState gates (JetPlugins evaluates its
    // block condition once, never retries) now failed for every EARLY-interacting human
    // while zero-interaction robots passed 9/9. readyState is MONOTONIC in the platform;
    // ours is now too: report the native value, always. The staged l walk still drives
    // the synthetic readystatechange/DCL/load replay for captured listeners — the event
    // side needs no lie from the getter.
    function wpcRealRS() {
        try { return document.readyState || l; } catch (e) { return l; }
    }
    if (wpcScriptQueue || wpcReleaseAfterQueue) {
        wpcQueueDcl = !!window.wpcDelayV3Cfg.scriptQueueDcl || wpcRealRS() === "complete";
        try {
            var queueNavigation = performance.getEntriesByType("navigation")[0];
            wpcQueueDcl = wpcQueueDcl || !!(queueNavigation && queueNavigation.domContentLoadedEventStart > 0)
                || !!(performance.timing && performance.timing.domContentLoadedEventStart > 0);
        } catch (x) {}
        y.call(document, "DOMContentLoaded", function() {
            wpcQueueDcl = true;
            if (wpcQueueOpen) D();
        }, { once: true });
    }
    var g = window.jQuery, m = [], v = !1;
    // v7.22.62 — jQuery ready flushes at the DCL stage of the replay, BEFORE the load stage:
    // native order is DCL -> ready -> load. Flushing after the load hop meant a window "load"
    // listener registered inside a delayed script's ready callback bound natively after the
    // real load and never fired (Favorites: $(window).on('load', getFavorites) never ran, so
    // favorites_array never loaded, buttons never reflected state, the list page stayed empty).
    // Once flushed, v stays set so later ready callbacks run at once (native). cfg readyAtDcl=0 keeps
    // the old post-load position.
    function wpcReadyFlushAtDomContentLoaded() {
        return !(window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.readyAtDcl !== undefined && +window.wpcDelayV3Cfg.readyAtDcl === 0);
    }
    function wpcFlushJqueryReadyQueue(done) {
        if (!g || v) {
            done && done();
            return;
        }
        wpcKeepReplayStart(2);
        v = !0;
        var q = m.splice(0, m.length), fin = function() {
            if (g.Deferred && g.ready && g.ready.promise) try {
                var a = g.ready.promise();
                a && "function" == typeof a.resolveWith && wpcKeepInvoke(a.resolveWith, a, [ document, [ g ] ]);
            } catch (t) {
                e("jQuery ready promise resolve error:", t);
            }
            wpcReplayJqueryReadyEvent();
            done && done();
        };
        if (!wpcReleaseOn("releaseYield")) {
            q.forEach((function(t) {
                try {
                    wpcKeepInvoke(t, undefined, [ g ]);
                } catch (t) {
                    e("jQuery ready cb error:", t);
                }
            }));
            fin();
            return;
        }
        var at = 0;
        wpcReadyDrain = q;
        (function step() {
            if (at >= q.length) {
                wpcReadyDrain = null;
                fin();
                return;
            }
            var cb = q[at++];
            wpcReadyIn++;
            try {
                wpcKeepInvoke(cb, undefined, [ g ]);
            } catch (t) {
                e("jQuery ready cb error:", t);
            }
            wpcReadyIn--;
            at < q.length ? wpcYield(step) : step();
        })();
    }
    function wpcMarkJqueryReadyHandlersRan(jq) {
        try {
            var ev = jq && jq._data ? jq._data(document, "events") : null, l = ev && ev.ready ? ev.ready : [];
            for (var i = 0; i < l.length; i++) {
                if (l[i]) { l[i].wpcReadyRan = 1; }
            }
        } catch (z) {}
    }
    function wpcArmJqueryReadyEventOnInstance(jq) {
        try {
            if (!jq || !jq.fn || !jq.fn.on || !jq._data || jq.wpcReadyEventArmed) { return; }
            jq.wpcReadyEventArmed = 1;
            if (jq.isReady && !(jq.readyWait > 0)) {
                wpcMarkJqueryReadyHandlersRan(jq);
                if (parseInt(jq.fn.jquery, 10) < 3 || jq.migrateVersion) { jq.wpcReadyEventFired = 1; }
            }
            var sentinel = function() {
                jq.wpcReadyEventFired = 1;
                wpcMarkJqueryReadyHandlersRan(jq);
            };
            sentinel.wpcIsReadySentinel = 1;
            jq(document).on("ready", sentinel);
        } catch (z) {}
    }
    function wpcReplayJqueryReadyEvent() {
        try {
            if (!g || !g._data || !g.event || !g.wpcReadyEventFired) { return; }
            var ev = g._data(document, "events"), l = ev && ev.ready ? ev.ready : [], due = !1;
            for (var i = 0; i < l.length; i++) {
                if (l[i] && !l[i].wpcReadyRan && !(l[i].handler && l[i].handler.wpcIsReadySentinel)) { due = !0; }
            }
            if (!due) { return; }
            var sp = g.event.special.ready || (g.event.special.ready = {}),
                had = Object.prototype.hasOwnProperty.call(sp, "handle"), prev = sp.handle;
            sp.handle = function(evt) {
                var h = evt && evt.handleObj;
                if (!h || h.wpcReadyRan || (h.handler && h.handler.wpcIsReadySentinel)) { return; }
                h.wpcReadyRan = 1;
                return wpcKeepInvoke(h.handler, this, arguments);
            };
            try {
                g(document).triggerHandler("ready");
            } finally {
                if (had) { sp.handle = prev; } else { delete sp.handle; }
            }
        } catch (t) {
            e("jQuery ready event replay error:", t);
        }
    }
    var wpcClickWide = "function" == typeof WeakSet && window.wpcClickBoundEls instanceof WeakSet;
    var wpcClickEls = "function" != typeof WeakSet ? null : wpcClickWide ? window.wpcClickBoundEls : new WeakSet;
    window.wpcClickBoundEls = wpcClickEls;
    window.wpcClickWide = wpcClickWide;
    function wpcClickNote(el, fn, opts) {
        if (wpcClickEls && el && 1 === el.nodeType) {
            try { wpcClickEls.add(el); } catch (z) {}
        }
        if (typeof window.wpcReplayClickBound === "function") window.wpcReplayClickBound(el, fn, opts);
    }
    function wpcQueueProperty(target, name, type) {
        var own = Object.getOwnPropertyDescriptor(target, name), active = [];
        var inherited = function() { return wpcDomDescriptor(Object.getPrototypeOf(target), name) || {}; };
        var initial = inherited().set;
        var forward = function(value) {
            var live = inherited().set;
            return wpcDomCall(active, own && live === initial ? own.set : live, target, [ value ]);
        };
        var current = target[name], held = false, entry = null, revision = 0, delivered = "";
        try {
            Object.defineProperty(target, name, {
                configurable: true,
                enumerable: true,
                get: function() { return current; },
                set: function(fn) {
                    if (active.length) { forward(fn); return; }
                    current = fn;
                    revision++;
                    if (wpcStickyLifecycle && target === window && type === "load") {
                        if (entry) entry.removed = true;
                        forward(null);
                        entry = typeof fn === "function" ? { target: target, listener: fn } : null;
                        if (entry) wpcStickyQueueLoad(entry);
                        return;
                    }
                    if (!c || wpcQueueNativeScript() || wpcRealRS() !== "complete") {
                        forward(fn);
                        return;
                    }
                    forward(null);
                    if (!held) {
                        held = true;
                        entry = { target: target, listener: function(ev) {
                            var key = revision + ":" + (type === "readystatechange" ? wpcRealRS() : "load");
                            if (delivered === key) return;
                            delivered = key;
                            if (typeof current === "function") current.call(target, ev);
                        } };
                        p[type].push(entry);
                    }
                    if (type === "load" && s || type === "readystatechange" && l === "complete") {
                        setTimeout(function() { entry.listener(new Event(type)); }, 0);
                    }
                }
            });
        } catch (x) {}
    }
    /** Deliver only missed jQuery load handler records through their captured dispatcher. */
    function wpcQueueJqueryLoad(target, listener, ev) {
        var jq = window.jQuery, handlers;
        try {
            if (!wpcQueueLoadSeen || !jq || !jq._data || !jq.event || !jq.event.special || jq._data(target, "handle") !== listener) return false;
            handlers = jq._data(target, "events");
            if (!handlers || !handlers.load) return false;
            if (!handlers.load.some(function(rec) { return !wpcQueueLoadSeen.has(rec); })) return true;
        } catch (x) { return false; }
        var special = jq.event.special.load || (jq.event.special.load = {}), had = Object.prototype.hasOwnProperty.call(special, "handle"), previous = special.handle;
        special.handle = function(event) {
            var rec = event && event.handleObj;
            if (!rec || wpcQueueLoadSeen.has(rec)) return;
            wpcQueueLoadSeen.add(rec);
            return (previous || rec.handler).apply(this, arguments);
        };
        try { listener.call(target, ev); }
        finally { if (had) special.handle = previous; else delete special.handle; }
        return true;
    }
    if (wpcScriptQueue) {
        wpcQueueProperty(window, "onload", "load");
        wpcQueueProperty(document, "onreadystatechange", "readystatechange");
    }
    if (window.WPC_STRICT_ORDER = !!window.WPC_STRICT_ORDER, function() {
        try {
            if (typeof document.write !== "function") return;
            var write = wpcDomMethod(document, "write");
            document.write = function() {
                return window.WPC_STRICT_ORDER = !0, write.apply(document, arguments);
            };
        } catch (e) {}
    }(), EventTarget.prototype.addEventListener = wpcAddListener = function(t, r, n) {
        if (wpcScriptQueue && wpcQueueNativeScript()) {
            var result = y.call(this, t, r, n);
            if (t === "click" && typeof window.wpcReplayClickBound === "function") window.wpcReplayClickBound(this, r, n);
            return result;
        }
        if (wpcStickyLifecycle && t === "load" && this === window) return wpcStickyAddEventListener.call(this, t, r, n);
        if (wpcScriptQueue && ((t === "DOMContentLoaded" && (this === document || this === window)) || this === document && t === "readystatechange" || this === window && t === "load")) {
            var target = this, cap = typeof n === "boolean" ? n : !!(n && n.capture), list = p[t];
            if (!r || n && n.signal && n.signal.aborted) return;
            if (list.some(function(x) { return !x.removed && x.target === target && x.original === r && x.cap === cap; })) return;
            var entry = { target: target, original: r, cap: cap, removed: false, ran: false, listener: function(ev) {
                if (entry.removed) return;
                if (entry.ran && (t !== "readystatechange" || n && n.once)) {
                    if (t === "load") wpcQueueJqueryLoad(target, r, ev);
                    return;
                }
                if (t === "readystatechange") {
                    var state = wpcRealRS();
                    if (entry.state === state) return;
                    entry.state = state;
                }
                entry.ran = true;
                if (t === "load" && wpcQueueJqueryLoad(target, r, ev)) return;
                if (typeof r === "function") r.call(target, ev);
                else if (r && typeof r.handleEvent === "function") r.handleEvent(ev);
            } };
            list.push(entry);
            if (t === "DOMContentLoaded" && d || t === "load" && s || t === "readystatechange" && l === "complete") {
                setTimeout(function() { entry.listener(new Event(t)); }, 0);
            }
            return;
        }
        wpcEarlyStep && wpcEarlyNote("listener");
        if ("click" === t && wpcEarlyLane && !wpcEv.jqAdd && this && 1 === this.nodeType && wpcEarlyLaneBinds()) try { wpcEarlyBoundEls.add(this); } catch (z) {}
        if (("load" === t || "error" === t) && a(this)) return y.call(this, t, r, n);
        if ("load" === t && !s && null != this && this !== window && this !== document) return wpcElementLoadListener(this, r, n);
        var wpcLate = wpcAdsLateOwn(t, this);
        if (wpcLate && t in p) return p[t].push({
            target: this,
            listener: r,
            options: n,
            by: wpcLate
        }), void wpcAdsLateKick(wpcLate);
        var o = !1;
        return ("DOMContentLoaded" !== t || d) && ("load" !== t || s) ? "readystatechange" === t && "complete" !== l ? o = !0 : ("pageshow" === t || "visibilitychange" === t) && !eventsReplayed && (o = !0) : o = !0,
        o && t in p ? (e("Intercepting event listener for:", t), void p[t].push({
            target: this,
            listener: r,
            options: n,
            by: wpcAdsBy()
        })) : (y.call(this, t, r, n), "click" === t && wpcClickNote(this, r, n), void ((wpcEv.on || wpcEv.re) && wpcEvOnAdd(this, t, r)));
    }, EventTarget.prototype.removeEventListener = wpcRemoveListener = function(t, r, n) {
        if (wpcScriptQueue && p[t]) {
            var cap = typeof n === "boolean" ? n : !!(n && n.capture);
            p[t].forEach(function(x) { if (x.target === this && x.original === r && x.cap === cap) x.removed = true; }, this);
        }
        if ("load" === t && null != this && this !== window && this !== document) {
            var wpcW = wpcImgDrop(this, r, wpcImgCap(n));
            if (wpcW) try {
                f.call(this, "load", wpcW.wrap, wpcW.opt);
            } catch (z) {}
        }
        if ("load" === t && null != this && this !== window && this !== document) for (var o = "boolean" == typeof n ? n : !(!n || !n.capture), i = 0; i < p.load.length; i++) "held" in p.load[i] && p.load[i].target === this && p.load[i].listener === r && p.load[i].cap === o && (p.load[i].removed = !0);
        if ("click" === t && window.wpcLateClickOff) { window.wpcLateClickOff(this, r, n); }
        return wpcStickyLifecycle ? wpcStickyRemoveEventListener.call(this, t, r, n) : f.call(this, t, r, n);
    }, EventTarget.prototype.dispatchEvent = wpcDispatchEvent = function(t) {
        return "load" !== t.type && "error" !== t.type || !a(this) ? (-1 !== [ "load", "DOMContentLoaded", "readystatechange", "pageshow" ].indexOf(t.type) && (u.push({
            type: t.type,
            target: this,
            bubbles: !!t.bubbles,
            cancelable: !!t.cancelable,
            detail: t.detail || null
        }), e("Captured real event:", t.type, "on", this.constructor && this.constructor.name || "node")), 
        c || -1 === [ "load", "DOMContentLoaded", "readystatechange" ].indexOf(t.type) ? wpcEv.on ? wpcEvDispatch(this, t) : h.call(this, t) : (e("Suppressing event:", t.type), 
        !0)) : h.call(this, t);
    }, 1) {
        // NO READY TRAP AT BOOT. Before the replay trigger no delayed script can run, so every
        // jQuery ready call made until then comes from a script that is NOT delayed, and it
        // belongs at the native DOMContentLoaded. Trapping a jQuery that already exists at boot
        // (a blocking jQuery: the jQuery-defer lane stands down when jQuery is on the Delay JS
        // exclusions) held those callbacks until a gesture: on acrystalglass.com the pixfort
        // bundle (deferred by WordPress, not by us) runs `jQuery(document).ready(...)` to start
        // its reveal, the page was interaction-only, and the logo and menu stayed hidden for
        // good. The trap is installed at the replay trigger instead, which is what every page
        // whose jQuery is deferred already ran (jQuery did not exist at boot there).
    }
    window.wpcNativeAddEventListener = y;
    // v7.22.30 — THE READY TRAP MUST TRAP THE jQUERY THAT ARRIVES. It was installed once at
    // boot on window.jQuery; on every site where jQuery is deferred (.47 lane) jQuery did not
    // exist yet, the trap was never installed, and delayed scripts' ready callbacks ran the
    // instant each script executed instead of after the whole replay — register-then-init
    // phasing gone (lawyerscolumbusohio, Oxygen: pro-menu setup ran before AOS.init, AOS
    // scanned the sub-menus as animated-in, every dropdown open). Installed at the replay
    // trigger on whatever jQuery is live then (and by the jQuery setter once the replay has
    // started), never at boot; idempotent per instance.
    function wpcInstallJqueryReadyTrap() {
        var jq = window.jQuery;
        if (!jq || !jq.fn || !jq.fn.ready || jq.fn.__wpcJqReadyTrapInstalled) return;
        var nativeReady = jq.fn.ready;
        g = jq;
        jq.fn.__wpcJqReadyTrapInstalled = 1;
        jq.fn.ready = function(t) {
            if (!c) {
                var batch = wpcStickyBatch;
                if (batch && batch.ready) {
                    wpcStickyNoteReady(batch, jq);
                    var target = this, args = arguments;
                    batch.ready.push(function() { nativeReady.apply(target, args); });
                    return this;
                }
                return nativeReady.apply(this, arguments);
            }
            if (c && v && wpcReadyDrain && !wpcReadyIn) {
                return wpcReadyDrain.push(t), this;
            }
            if (c && v) {
                try {
                    wpcKeepInvoke(t, undefined, [ jq ]);
                } catch (x) {
                    e("Error in jQuery ready callback:", x);
                }
                return this;
            }
            if (wpcSidOf) {
                var wpcCs = document.currentScript, wpcCsId = wpcCs && wpcSidOf.get(wpcCs);
                if (wpcCs && wpcCs.getAttribute && wpcCs.getAttribute("data-wpc-jump") && "function" == typeof t) {
                    wpcNativeTimeout.call(window, (function() {
                        try {
                            wpcKeepInvoke(t, undefined, [ jq ]);
                        } catch (x) {
                            e("Error in jQuery ready callback:", x);
                        }
                    }), 0);
                    return this;
                }
                wpcCsId && "function" == typeof t && wpcReadyFrom.set(t, wpcCsId);
            }
            return e("Capturing jQuery ready callback"), m.push(t), this;
        };
        if (wpcStickyBatch && jq.ready && typeof jq.ready.then === "function" && typeof jq.Deferred === "function") {
            var nativeThen = jq.ready.then;
            jq.ready.then = function() {
                var batch = wpcStickyBatch;
                if (batch && batch.ready) {
                    wpcStickyNoteReady(batch, jq);
                    var target = this, args = arguments, result = jq.Deferred();
                    batch.ready.push(function() {
                        nativeThen.apply(target, args).progress(result.notify).done(result.resolve).fail(result.reject);
                    });
                    return result.promise();
                }
                return nativeThen.apply(this, arguments);
            };
        }
    }
    // THE ONE PRELOAD GATE. Every preload path funnels through w(), so the burst limit lives here
    // rather than at the call sites: capping only wpcPreloadDelayed left b()'s batch loop still
    // appending the whole registry in a single tick. A 127-entry registry opened 127 origin
    // connections at once; eloorac's origin answered every one with ERR_CONNECTION_RESET, so the
    // delayed chain never arrived and jQuery UI initialised against missing dependencies.
    // Preloading is advisory — the replay does not depend on it — so the queue drains at cap per
    // tick and a slow drain costs warmth, never correctness.
    // v7.22.27 — KEPT SCRIPTS' READY CALLBACKS FLUSH AT THE GESTURE, IN ORDER. The trap exists
    // for DELAYED scripts (register-then-init phasing across the replay). Callbacks captured
    // BEFORE the replay starts come from kept/deferred scripts that natively ran at DCL —
    // Elementor's own `jQuery(() => elementorFrontend.init())` among them — and holding them
    // until the whole replay had run left no widget hook bus for ~450ms after the gesture
    // (columbus: mega-menu opened at 220px, UAEL width JS not yet bound). They now run the
    // instant the replay is triggered, in registration order (Elementor init in its natural
    // slot, after the kept listeners that attach to it); one that throws (an undeclared
    // runtime dependency still in the delayed lane) is re-queued for the end-of-replay flush.
    function wpcRunJqueryReadyAtReplayStart() {
        if (!g || !m.length) return;
        wpcMediaPull();
        wpcKeepReplayStart(2);
        var pre = m.splice(0, m.length), again = [];
        for (var i = 0; i < pre.length; i++) {
            try { wpcKeepInvoke(pre[i], pre, [ g ]); } catch (x) { again.push(pre[i]); e("ready cb deferred to replay end:", x); }
        }
        if (again.length) m = again.concat(m);
    }
    // v7.22.35 — KEPT SCRIPTS' DOMContentLoaded LISTENERS FLUSH AT THE GESTURE TOO (.27 for the
    // raw DCL listener). Bricks (kept, native defer) registers ONE DOMContentLoaded listener
    // that binds every menu/submenu handler; registered after boot it was captured and replayed
    // only at the END of the replay — 2–3s after the first hover on a page whose registry
    // carries a slow third party (aliiadventureshack: fareharbor). The hover that started the
    // replay found no listener, so the dropdown never opened (li never got .open; native opens
    // in 250ms). Listeners captured BEFORE the trigger come from kept/inline scripts that
    // natively ran at DCL, before any delayed script — so they run at the trigger, in order,
    // before the replay starts; one that throws (a delayed global it expects) is re-queued for
    // the end-of-replay pass. .171 still holds: while the document is natively parsing the
    // flush waits for the real DCL, never before it.
    function wpcFlushDomContentLoadedQueue() {
        try {
            if (!p.DOMContentLoaded.length) { return; }
            if (wpcRealRS() === "loading") {
                if (wpcFlushDomContentLoadedQueue.w) { return; }
                wpcFlushDomContentLoadedQueue.w = 1;
                y.call(document, "DOMContentLoaded", function() { wpcFlushDomContentLoadedQueue(); }, { once: !0 });
                return;
            }
            wpcMediaPull();
            wpcKeepReplayStart(1);
            var pre = p.DOMContentLoaded.splice(0, p.DOMContentLoaded.length), again = [];
            for (var i = 0; i < pre.length; i++) {
                try { wpcKeepInvoke(pre[i].listener, pre[i].target, [ new Event("DOMContentLoaded") ]); } catch (x) { again.push(pre[i]); e("DCL listener deferred to replay end:", x); }
            }
            if (again.length) { p.DOMContentLoaded = again.concat(p.DOMContentLoaded); }
        } catch (z) {}
    }
    var wpcPlQ = [], wpcPlOn = false, wpcPlIn = 0;
    function wpcPlDone() {
        if (wpcPlIn > 0) { wpcPlIn--; }
        if (wpcPlQ.length) { wpcPlPump(); }
    }
    function wpcPlPump() {
        var c = window.wpcDelayV3Cfg || {};
        var cap = +c.preloadCap > 0 ? +c.preloadCap : 6;
        var gap = +c.preloadGapMs >= 0 ? +c.preloadGapMs : 120;
        // IN-FLIGHT, not per-tick. Staggering starts alone does not bound concurrency: on a slow
        // link each preload outlives the gap, so N ticks leave cap*N connections open at once —
        // measured on the live document, peak in-flight only fell 58 to 46. The counter is
        // decremented by the link's own load/error, so this is a true ceiling on open connections.
        while (wpcPlIn < cap && wpcPlQ.length) {
            wpcPlIn++;
            try { wpcPlQ.shift()(wpcPlDone, gap); } catch (e) { wpcPlDone(); }
        }
        if (!wpcPlQ.length && !wpcPlIn) { wpcPlOn = false; }
    }
    function w(e, t, r) {
        if (wpcScriptQueue && !c) return;
        if (!c && !wpcLcpOk()) return void wpcAfterLcp(function() { w(e, t, r); });
        if (e) {
            e = wpcJsSrc(e);
            if ((wpcScriptQueue || wpcReleaseAfterQueue) && wpcHeavyEmbedHeld(e)) return;
            // Preload would warm a src the set-time gate refuses — skip keyless Maps here too.
            if (/maps\.googleapis\.com\/maps\/api\/js/.test(String(e)) && /[?&]key=(?:&|$)/.test(String(e))) return;
            wpcPlQ.push(function(done, gap) {
                var n = 'link[rel="' + ("module" === t ? "modulepreload" : "preload") + '"][href="' + e + '"]';
                if (document.querySelector(n)) { done(); return; }
                var a = document.createElement("link"), fired = 0;
                // PER-ITEM belt, never a shared one. A pump-level timeout that reset the counter
                // stacked one timer per pump call and each reset released another `cap`: measured
                // peak in-flight 67 at 300ms latency and 224 at 6s, against a cap of 6. The slot
                // is released by whichever comes first, exactly once, so the ceiling is real.
                // The belt must outlast any link that is merely SLOW, not hung: releasing a slot
                // the browser still holds re-opens the same leak in miniature — at an 8s belt a
                // 12s link measured peak 12, i.e. cap x ceil(latency/belt). At 30s the ceiling
                // holds exactly through the whole realistic band; beyond that a link is not slow,
                // it is broken, and preloading is advisory either way.
                var fin = function() { if (!fired) { fired = 1; done(); } };
                setTimeout(fin, (+gap >= 0 ? +gap : 120) + 30000);
                a.rel = "module" === t ? "modulepreload" : "preload", "module" !== t && (a.as = "script"),
                a.onload = fin, a.onerror = fin,
                a.href = e, r && r.crossorigin && (a.crossOrigin = r.crossorigin), r && r.integrity && (a.integrity = r.integrity),
                r && r.referrerpolicy && (a.referrerPolicy = r.referrerpolicy), (document.head || document.documentElement).appendChild(a);
            });
            // Scheduled, never inline: draining on enqueue emptied the queue as fast as the
            // caller filled it, so every w() drained its own item and the cap never batched.
            if (!wpcPlOn) { wpcPlOn = true; setTimeout(wpcPlPump, 0); }
        }
    }
    function b(e, r) {
        for (var n = 0; n < e.length; n++) {
            var a = e[n];
            a.src && w(t(a.src, !!a.encoded), r, a.attributes);
        }
    }
    function E(e) {
        var a = document.createElement("script");
        return a.type = e.type || "text/javascript", e.src ? (
        a.src = wpcJsSrc(t(e.src, !!e.encoded)),
        r(a, e.attributes), n(e) ? a.async = !0 : (a.async = !1, (e.defer || e.attributes && e.attributes.defer) && (a.defer = !0), 
        e.attributes && e.attributes.nomodule && (a.noModule = !0)), {
            el: a,
            inline: !1
        }) : (r(a, e.attributes), a.text = function(x) {
            // landing executes synchronously — a syntax error there is uncaught by design;
            // parse-check first so a broken script lands as a named warn, not a red error.
            // ONLY SyntaxError skips: strict-CSP sites throw EvalError for EVERY new Function —
            // those must land unvalidated, not be skipped wholesale
            try {
                new Function(x);
            } catch (err) {
                if (err && err.name === "SyntaxError") {
                    return "console.warn('[WPC] delayed inline script skipped (syntax error): '+" + JSON.stringify(String(e.id || "")) + "+' — '+" + JSON.stringify(String(err.message || "")) + ");";
                }
            }
            return x;
        }(t(e.content || "", !!e.encoded)), {
            el: a,
            inline: !0
        });
    }
    function C(e, t, early) {
        early || wpcMediaPull();
        wpcSidOf && t && wpcSidOf.set(e, t);
        wpcDelayedEls && wpcDelayedEls.add(e);
        var r = document.querySelector('script[data-script-id="' + t + '"]');
        r && r.parentNode ? r.parentNode.replaceChild(e, r) : (document.head || document.body || document.documentElement).appendChild(e);
    }
    function wpcJqUses(t) {
        return /jQuery|\$\s*\(/.test(t || "");
    }
    function wpcJqGate(t, r) {
        // A jquery tag can be pending (defer not executed yet / origin-failover in flight)
        // while a stub/mini-jQuery shadows window.jQuery — landing dependents then binds
        // them to the shadow and loses the handlers. Gate on REAL capability (fn.on).
        // On timeout with a provably incapable jQuery, SKIP (named warn): landing would
        // throw the same lost-handler outcome as an uncaught error instead of a warn.
        if (!wpcJqUses(t)) return r(!1);
        if (!document.querySelector('script[src*="jquery"]')) return r(!1);
        var a = Date.now();
        !function o() {
            var i = window.jQuery;
            if (i && i.fn && i.fn.on) return r(!1);
            if (Date.now() - a > 1e4) return r(!0);
            setTimeout(o, 80);
        }();
    }
    function S(a, early) {
        early || wpcMediaPull();
        return new Promise((function(c) {
            try {
                if ("importmap" === a.type) {
                    var i = function(e) {
                        var n = document.createElement("script");
                        return n.type = "importmap", e.src ? n.src = wpcJsSrc(t(e.src, !!e.encoded)) : n.text = t(e.content || "", !!e.encoded),
                        r(n, e.attributes), n;
                    }(a), l = function() {
                        wpcProvMark(a.id), o++, c();
                    };
                    return a.src && (y.call(i, "load", l, {
                        once: !0
                    }), y.call(i, "error", wpcFbErr(i, l), {
                        once: !0
                    })), C(i, a.id, early), void (a.src || l());
                }
                if ("module" !== a.type) {
                    var d = E(a), s = d.el, u = d.inline, p = function() {
                        wpcProvMark(a.id), o++, c();
                    };
                    early && wpcEarlyBind(s, a);
                    if (wpcStickyBatch && wpcStickyBatch.entry === a) s.setAttribute("data-wpc-sticky-batch", a.id);
                    var tag = early ? wpcEarlyLaneAdd(a) : "";
                    if (u) {
                        // inline: land through the jQuery-capability gate, then resolve
                        return void wpcJqGate(s.text, (function(k) {
                            k ? s.text = "console.warn('[WPC] delayed inline script skipped: jQuery never became capable — '+" + JSON.stringify(String(a.id || "")) + ");" : tag && (s.text += "\n//# sourceURL=" + tag),
                            C(s, a.id, early), p();
                        }));
                    }
                    if ((wpcScriptQueue || wpcReleaseAfterQueue) && s.hasAttribute("data-wpc-embed-held")) { C(s, a.id, early); p(); return; }
                    return early && (s.setAttribute("fetchpriority", "low"), s.setAttribute("data-wpc-early", "1")), y.call(s, "load", p, {
                        once: !0
                    }), y.call(s, "error", wpcFbErr(s, p), {
                        once: !0
                    }), void C(s, a.id, early);
                }
                var f = function(e) {
                    var n = document.createElement("script");
                    return n.type = "module", n.src = wpcJsSrc(t(e.src, !!e.encoded)), r(n, e.attributes), early && (n.setAttribute("fetchpriority", "low"), n.setAttribute("data-wpc-early", "1")), n;
                }(a), h = !1, g = function() {
                    h || (h = !0, wpcProvMark(a.id), o++, c());
                };
                early && wpcEarlyBind(f, a);
                y.call(f, "load", g, {
                    once: !0
                }), y.call(f, "error", wpcFbErr(f, g), {
                    once: !0
                }), C(f, a.id, early);
            } catch (t) {
                e("Exception in L_parallel for:", a && a.id, t), wpcProvMark(a && a.id), o++, c();
            }
        }));
    }
    function R(e) {
        for (var t = [], r = [], a = [], o = [], c = [], i = 0; i < e.length; i++) {
            var l = e[i], d = (l.type || "text/javascript").toLowerCase();
            "importmap" !== d ? n(l) ? t.push(l) : l.src ? "module" !== d ? c.push(l) : (c.length && (a.push(c), 
            c = []), o.push(l)) : (c.length && (a.push(c), c = []), a.push([ l ])) : (c.length && (a.push(c), 
            c = []), r.push(l));
        }
        return c.length && a.push(c), {
            asyncFire: t,
            importMaps: r,
            classicBatches: a,
            moduleChain: o
        };
    }
    function wpcReplayRestart() {
        d = s = v = eventsReplayed = false;
        l = "loading";
    }
    function L(done) {
        // addEventListener stays patched until the pageshow stage: restoring it here opened a
        // window where a script landed BY the replay (readyState still "interactive") bound
        // window "load" natively — after the real load, outside p.load — and waited forever.
        // AutoScroll autoStart is exactly that shape: mounted marquee, frozen transform. The
        // patch's own d/s/l flags already stop capture per stage, so staying installed is safe.
        // v7.21.171 — EVENTS ARE MONOTONIC TOO (the getter's .170 rule, event edition):
        // an interaction-triggered replay fired the synthetic DCL while the document was
        // NATIVELY still loading; scripts executing after that stage but before real DCL
        // (deferred jQuery on a slow parse) registered listeners into a window nothing
        // would ever fire — jQuery.ready lost, JetPlugins.init never ran (optica load10:
        // bulkBlocksInit logged, init() absent). If the document is natively still
        // parsing, park the WHOLE event replay until the real DCL has passed; the
        // resource loading it follows is untouched.
        if (wpcRealRS() === "loading") {
            e("Native DCL pending - parking event replay until it fires");
            y.call(document, "DOMContentLoaded", function() { setTimeout(function() { L(done); }, 0); }, { once: !0 });
            return;
        }
        var wpcStages = function() {
            setTimeout((function() {
                var afterDcl = function() {
                    var next = function() {
                        setTimeout((function() {
                            l = "complete";
                            var r = new Event("readystatechange");
                            if (!wpcScriptQueue) wpcKeepInvoke(h, document, [ r ]);
                            wpcEach(p.readystatechange, (function(t) {
                                try {
                                    wpcKeepInvoke(t.listener, t.target, [ r ]);
                                } catch (t) {
                                    e("readystatechange (complete) error:", t);
                                }
                            }), (function() {
                                setTimeout((function() {
                                    if (s) { return; }
                                    wpcKeepReplayStart(4);
                                    s = !0;
                                    wpcEach((wpcScriptQueue ? [] : u).filter((function(e) {
                                        return "load" === e.type;
                                    })), (function(e) {
                                        var t = new Event("load", {
                                            bubbles: e.bubbles,
                                            cancelable: e.cancelable
                                        });
                                        try {
                                            Object.defineProperty(t, "target", {
                                                value: e.target,
                                                writable: !1
                                            });
                                        } catch (e) {}
                                        wpcKeepInvoke(e.target.dispatchEvent, e.target, [ t ]);
                                    }), (function() {
                                        // v7.10.648 — POST-PAINT YIELD between the element load-event dispatches
                                        // (whose handlers write DOM) and the window load-listener replay (whose
                                        // handlers read layout). Same task meant every read was a forced layout
                                        // charged to this loader (service trace: one of its two 71ms sites).
                                        // rAF→setTimeout(0) is the house post-paint hook; ordering within the
                                        // replay chain is unchanged — everything downstream rides the same hop.
                                        var wpcReplayLoadListenersAfterPaint = function() {
                                            wpcEach(p.load, (function(t) {
                                                try {
                                                    "held" in t ? wpcElementReplay(t) : wpcFireLoad(t);
                                                } catch (x) {
                                                    e("load listener error:", x);
                                                }
                                            }), (function() {
                                                wpcKeepReplayEnd();
                                                setTimeout((function() {
                                                    window.wpcRestoreOwners();
                                                    wpcEvClose();
                                                    var r = new Event("pageshow");
                                                    h.call(window, r);
                                                    wpcEach(p.pageshow, (function(t) {
                                                        try {
                                                            wpcKeepInvoke(t.listener, t.target, [ r ]);
                                                        } catch (t) {
                                                            e("pageshow listener error:", t);
                                                        }
                                                    }), (function() {
                                                        var n = new Event("visibilitychange");
                                                        h.call(document, n);
                                                        wpcEach(p.visibilitychange, (function(t) {
                                                            try {
                                                                wpcKeepInvoke(t.listener, t.target, [ n ]);
                                                            } catch (t) {
                                                                e("visibilitychange listener error:", t);
                                                            }
                                                        }), (function() {
                                                            wpcFlushJqueryReadyQueue((function() {
                                                                try {
                                                                    if (!wpcContentLoadedSent && (Array.isArray(wpcScriptRegistry) ? wpcScriptRegistry : []).some((function(e) {
                                                                        return e.src && -1 !== t(e.src, !!e.encoded).indexOf("wp-compress-image-optimizer");
                                                                    }))) {
                                                                        wpcContentLoadedSent = true;
                                                                        var o = new Event("WPCContentLoaded");
                                                                        window.dispatchEvent(o), e("WPCContentLoaded dispatched");
                                                                    }
                                                                } catch (t) {
                                                                    e("WPCContentLoaded dispatch error:", t);
                                                                }
                                                                window.wpcScriptsLoadedAt = performance.now();
                                                                try {
                                                                    var rt = window.__wpcRt || (window.__wpcRt = {});
                                                                    rt.release = { ms: Math.round(window.wpcScriptsLoadedAt), cause: wpcReplayCause };
                                                                } catch (x) {}
                                                                var c = new CustomEvent("wpc-scripts-loaded", {
                                                                    detail: {
                                                                        totalScripts: Array.isArray(wpcScriptRegistry) ? wpcScriptRegistry.length : 0
                                                                    }
                                                                });
                                                                try {
                                                                if (window.dispatchEvent(c), e("Dispatched wpc-scripts-loaded"), "undefined" != typeof elementorFrontend && elementorFrontend.elements && elementorFrontend.elements.$window) {
                                                                    window.wpcResizeWithMenusIsolated(function() { elementorFrontend.elements.$window.trigger("resize"); });
                                                                    var wpcLoopMo = new MutationObserver((function(e) {
                                                                        var t = !1;
                                                                        e.forEach((function(e) {
                                                                            e.addedNodes.forEach((function(e) {
                                                                                if (1 === e.nodeType) {
                                                                                    var r = jQuery(e).find(".wpc-delay-elementor").addBack(".wpc-delay-elementor");
                                                                                    r.length > 0 && (r.removeClass("wpc-delay-elementor"), t = !0);
                                                                                }
                                                                            }));
                                                                        }));
                                                                    }));
                                                                    jQuery(document).ready((function() {
                                                                        document.querySelectorAll(".elementor-loop-container").forEach((function(t) {
                                                                            wpcLoopMo.observe(t, {
                                                                                childList: !0,
                                                                                subtree: !0
                                                                            });
                                                                        }));
                                                                    }));
                                                                }
                                                                wpcNoTransitionEnd();
                                                                } finally { done && done(); }
                                                            }));
                                                        }));
                                                    }));
                                                }), 20);
                                            }));
                                        };
                                        if (window.requestAnimationFrame) {
                                            requestAnimationFrame((function() {
                                                setTimeout(wpcReplayLoadListenersAfterPaint, 0);
                                            }));
                                        } else {
                                            setTimeout(wpcReplayLoadListenersAfterPaint, 0);
                                        }
                                    }));
                                }), 20);
                            }));
                        }), 20);
                    };
                    wpcReadyFlushAtDomContentLoaded() ? wpcFlushJqueryReadyQueue(next) : next();
                };
                if (d) {
                    afterDcl();
                    return;
                }
                wpcKeepReplayStart(1);
                d = !0;
                wpcEach((wpcScriptQueue ? [] : u).filter((function(e) {
                    return "DOMContentLoaded" === e.type;
                })), (function(e) {
                    var t = new Event("DOMContentLoaded", {
                        bubbles: e.bubbles,
                        cancelable: e.cancelable
                    });
                    try {
                        Object.defineProperty(t, "target", {
                            value: e.target,
                            writable: !1
                        });
                    } catch (e) {}
                    wpcKeepInvoke(e.target.dispatchEvent, e.target, [ t ]);
                }), (function() {
                    wpcEach(p.DOMContentLoaded, (function(t) {
                        try {
                            wpcKeepInvoke(t.listener, t.target, [ new Event("DOMContentLoaded") ]);
                        } catch (t) {
                            e("DOMContentLoaded listener error:", t);
                        }
                    }), afterDcl);
                }));
            }), 20);
        };
        if (e("Replaying captured events and restoring prototypes"), eventsReplayed = !0,
        EventTarget.prototype.dispatchEvent === wpcDispatchEvent && (EventTarget.prototype.dispatchEvent = h),
        "loading" === l) {
            l = "interactive";
            var r = new Event("readystatechange");
            if (!wpcScriptQueue) wpcKeepInvoke(h, document, [ r ]);
            wpcEach(p.readystatechange, (function(t) {
                try {
                    wpcKeepInvoke(t.listener, t.target, [ r ]);
                } catch (t) {
                    e("readystatechange (interactive) error:", t);
                }
            }), wpcStages);
        } else {
            wpcStages();
        }
    }
    var T = !1, O = null;
    function I() {
        try {
            if (!Array.isArray(window.wpcScriptRegistry)) return;
            var h = wpcScriptRegistry.filter((function(x) {
                return x && x.io && x.src;
            }));
            if (!h.length) return;
            wpcScriptRegistry = wpcScriptRegistry.filter((function(x) {
                return !(x && x.io);
            }));
            var g = [ "mousemove", "pointermove", "pointerdown", "wheel", "click", "keydown", "touchstart", "scroll" ], f = function(ev) {
                if (ev && !1 === ev.isTrusted && wpcTrustedCohort()) return;
                if (wpcFineMoveShort(ev)) return;
                if (wpcHintEvent(ev)) return;
                if (window.wpcJqueryDeferMarker && !window.wpcJqueryDeferMarker.r) {
                    window.wpcJqueryDeferMarker.cb2 = f;
                    return;
                }
                g.forEach((function(v) {
                    document.removeEventListener(v, f, {
                        passive: !0
                    });
                }));
                h.forEach((function(x) {
                    try {
                        var s = document.createElement("script");
                        s.src = wpcJsSrc(t(x.src, !!x.encoded)), s.async = !0, r(s, x.attributes),
                        y.call(s, "error", wpcFbErr(s, function() {}), {
                            once: !0
                        }), (document.head || document.documentElement).appendChild(s);
                    } catch (z) {}
                }));
            };
            g.forEach((function(v) {
                document.addEventListener(v, f, {
                    passive: !0
                });
            }));
        } catch (z) {}
    }
    // v7.21.33 — LATE-LISTENER SNAPSHOT. When Elementor booted EAGER (promotion pulled
    // jQuery+Elementor into the eager bucket while third-party widget scripts stayed
    // delayed), its one-shot elementor/frontend/init fired at page load — before any lane
    // script could register a listener. Snapshot the handlers registered at lane start;
    // everything that appears after the replay is a listener that provably MISSED the
    // event and never ran (so re-invoking it cannot double-bind anything).
    function wpcSnapshotElementorInitHandlers() {
        try {
            window.wpcElementorBootedBeforeLoader = !!(window.jQuery && jQuery._data && window.elementorFrontend
                && elementorFrontend.elementsHandler && elementorFrontend.elementsHandler.runReadyTrigger);
            window.wpcElementorInitHandlersAtBoot = [];
            if (window.wpcElementorBootedBeforeLoader) {
                var ev = jQuery._data(window, "events");
                var l = ev && ev["elementor/frontend/init"] ? ev["elementor/frontend/init"] : [];
                for (var i = 0; i < l.length; i++) {
                    if (l[i] && l[i].handler) { window.wpcElementorInitHandlersAtBoot.push(l[i].handler); }
                }
            }
        } catch (z) {
            window.wpcElementorBootedBeforeLoader = false;
        }
    }
    // v7.21.364 — THE ONE-SHOT HAS ONE OWNER (staging.wpcompress.com hamburger fired 4x
    // per tap: open/close/open/close = menu dead). Three belts each re-delivered
    // elementor/frontend/init on their own guess at which listeners had already run:
    // .618 and .321 re-FIRED the event blanket-wide, so every already-run registrar ran
    // again and re-registered its element_ready hooks; .33 diffed against a LANE-START
    // snapshot, which cannot see a native fire that happens mid-replay AFTER a late
    // registrar registered. Four hook registrations -> one element_ready dispatch bound
    // four click handlers on the toggle. Traced live: FIRE#1 the .618 ladder, FIRE#2
    // wpcFireElementorInitOnce, four identical binds inside 3ms.
    // Ground truth about "who already ran" exists at exactly one moment: the dispatch
    // itself. jQuery dispatches over a COPY of the handler list, so the registered list
    // at fire time IS the ran-set. A sentinel listener — installed from inside jQuery's
    // own assignment via a window.jQuery accessor, provably before any later replayed
    // script can fire init — records that set. Every belt now routes through
    // wpcFireMissedElementorInitHandlers(), which invokes ONLY handlers in neither the ran-set nor the
    // healed-set, and records the frontend/element_ready/ types they register so callers
    // can runReadyTrigger just those widgets. Re-firing the event is banned outright.
    // v7.22.15 — A RESIZE MUST NOT BE MEASURED WITH A MENU OPEN. Elementor's sticky
    // re-measures its spacer on every resize; our replay-end resize (and the RUM lane's)
    // fired while a NATIVE-opened dropdown sat in flow inside the header, so the sticky
    // baked the open menu's height into its spacer (388px vs 76px) and the close left a
    // white band on top (James: "a bit of a white bg on top when closing", only after a
    // long dwell = only when the tap landed post-native-bind and replay finished during
    // the dwell). Every resize we dispatch now runs with open Elementor dropdown panels
    // height-isolated for the duration of the synchronous dispatch, then restored.
    var wpcResizeQueue = [], wpcMenusOpenAtStart = null, wpcResizeHoldEnd = 0;
    function wpcOpenMenus() {
        var open = [];
        try {
            var nodes = document.querySelectorAll('[aria-expanded="true"],.site-navigation-toggle-holder.elementor-active');
            for (var i = 0; i < nodes.length; i++) {
                var el = nodes[i];
                if (el.getAttribute("aria-expanded") === "true" && !el.matches("button,a,[role=button],summary")) continue;
                if (el.closest("header,nav,[role=navigation],.site-header,.elementor-widget-nav-menu")) open.push(el);
            }
        } catch (z) {}
        return open;
    }
    function wpcMenusSnapshot(none) {
        if (wpcMenusOpenAtStart === null && window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.menuResizeHold === 1) {
            if (none) {
                wpcMenusOpenAtStart = [];
                return;
            }
            var opened = wpcOpenMenus(), shim = window.wpcMenuLiveFired;
            wpcMenusOpenAtStart = shim && "function" == typeof shim.contains ? opened.filter((function(el) {
                return !(el === shim || el.contains(shim) || shim.contains(el));
            })) : opened;
        }
    }
    function wpcMenuOpenedSinceStart() {
        var now = wpcOpenMenus();
        for (var i = 0; i < now.length; i++) if (wpcMenusOpenAtStart.indexOf(now[i]) === -1) return true;
        return false;
    }
    function wpcResizeHeld(fire) {
        if (!window.wpcDelayV3Cfg || +window.wpcDelayV3Cfg.menuResizeHold !== 1 || wpcMenusOpenAtStart === null || !wpcMenuOpenedSinceStart()) return false;
        wpcResizeQueue.push(fire);
        if (wpcResizeQueue.length === 1) {
            if (!wpcResizeHoldEnd) {
                wpcResizeHoldEnd = 1;
                (window.wpcNativeAddEventListener || EventTarget.prototype.addEventListener).call(window, "pagehide", function() { wpcResizeQueue.length = 0; });
            }
            var until = Date.now() + (+window.wpcDelayV3Cfg.menuResizeHoldMs > 0 ? +window.wpcDelayV3Cfg.menuResizeHoldMs : 6e4);
            var holdWidth = window.innerWidth;
            var poll = function() {
                if (!wpcResizeQueue.length) return;
                var capped = Date.now() >= until;
                if (wpcMenuOpenedSinceStart()) {
                    if (+window.wpcDelayV3Cfg.menuHoldWidthRelease === 1 && window.innerWidth !== holdWidth) {
                        var moved = wpcResizeQueue.splice(0);
                        for (var m = 0; m < moved.length; m++) wpcResizeNow(moved[m]);
                        return;
                    }
                    wpcNativeTimeout.call(window, poll, 400);
                    return;
                }
                var queued = wpcResizeQueue.splice(0);
                for (var i = 0; i < queued.length; i++) {
                    if (capped) wpcResizeNow(queued[i]); else window.wpcResizeWithMenusIsolated(queued[i]);
                }
            };
            wpcNativeTimeout.call(window, poll, 400);
        }
        return true;
    }
    window.wpcResizeWithMenusIsolated = function(fire) {
        if (typeof WPC_V7 !== "undefined" && WPC_V7) {
            try { if (window.wpcV7DOM && window.wpcV7DOM.holdResize && window.wpcV7DOM.holdResize()) return; } catch (z) {}
        }
        if (wpcResizeHeld(fire)) return;
        wpcResizeNow(fire);
    };
    function wpcResizeNow(fire) {
        var held = [];
        try {
            var togs = document.querySelectorAll(".elementor-menu-toggle.elementor-active");
            for (var i = 0; i < togs.length; i++) {
                var w = togs[i].closest ? togs[i].closest(".elementor-widget-nav-menu") : null;
                var dd = w ? w.querySelector(".elementor-nav-menu__container.elementor-nav-menu--dropdown") : null;
                if (!dd || dd.style.getPropertyValue("position") === "absolute") { continue; }
                var r = dd.getBoundingClientRect();
                if (r.width < 10) { continue; }
                dd.style.setProperty("width", Math.round(r.width) + "px");
                dd.style.setProperty("position", "absolute");
                held.push(dd);
            }
        } catch (z) {}
        try { fire(); } catch (z) {}
        for (var j = 0; j < held.length; j++) {
            try { held[j].style.removeProperty("position"); held[j].style.removeProperty("width"); } catch (z) {}
        }
    }
    // v7.22.03 — INTERIM HAMBURGER RESPONDER. Elementor Pro ships the nav-menu handler
    // as an async chunk (nav-menu.<hash>.bundle.min.js) that only starts loading once
    // replay reaches Pro's frontend — measured on staging: 2,975ms of dead taps between
    // the first gesture and a responsive menu. Until the real handler binds, the loader
    // answers the tap itself with the EXACT native mutations (measured on the
    // plugin-disabled page): toggle elementor-active + aria-expanded, container
    // aria-hidden, --menu-height set to scrollHeight. The moment real jQuery click
    // handlers exist on the toggle it stands down forever — closing its own open state
    // first, so the native handler starts from the consistent closed position. Zero
    // network, zero score cost; capture listener installed eagerly at boot.
    (function() {
        try {
            var hamburgerStoodDown = 0, hamburgerOwnedOpenToggle = null, hamburgerArmedSection = null, hamburgerQueuedToggle = null;
            var hamburgerPinProps = ["position", "top", "left", "width", "margin-top", "margin-bottom", "z-index"];
            var hamburgerPinOriginal = null, hamburgerPinValues = null, hamburgerPinObserver = null;
            var wpcHamPinPxOn = function() {
                return !(window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.elementorHealPxWidth !== undefined
                    && +window.wpcDelayV3Cfg.elementorHealPxWidth === 0);
            };
            var wpcHamPinRestore = function(el, props) {
                for (var i = 0; i < props.length; i++) {
                    var p = props[i];
                    if (!hamburgerPinValues || el.style.getPropertyValue(p) !== hamburgerPinValues[p]) { continue; }
                    if (hamburgerPinOriginal[p][0]) { el.style.setProperty(p, hamburgerPinOriginal[p][0], hamburgerPinOriginal[p][1]); }
                    else { el.style.removeProperty(p); }
                }
            };
            var wpcHamPinHandoff = function(sec) {
                try {
                    if (!hamburgerPinValues || !sec) { return; }
                    if (hamburgerPinObserver) { hamburgerPinObserver.disconnect(); hamburgerPinObserver = null; }
                    wpcHamPinRestore(sec, ["left", "z-index"]);
                    var jq = window.jQuery, backup = jq && typeof jq.data === "function" ? jq.data(sec, "css-backup-unsticky") : null, fixed = 0;
                    if (backup && typeof backup === "object") {
                        for (var p in backup) {
                            if (hamburgerPinValues.hasOwnProperty(p) && backup[p] === hamburgerPinValues[p]) { backup[p] = hamburgerPinOriginal[p][0]; fixed++; }
                        }
                    }
                    var id = sec.getAttribute("data-id"), spacers = document.querySelectorAll(".elementor-sticky__spacer"), n = 0;
                    for (var i = 0; i < spacers.length; i++) {
                        if (spacers[i] !== sec && (id ? spacers[i].getAttribute("data-id") === id : spacers[i] === sec.nextElementSibling)) {
                            wpcHamPinRestore(spacers[i], hamburgerPinProps); n++;
                        }
                    }
                    wpcHamburgerDebugLog("pin-handoff", "spacers=" + n + " backup=" + (backup ? fixed : -1));
                } catch (z) {}
            };
            var wpcHamPinArm = function(sec) {
                var rect = sec.getBoundingClientRect(), clientWidth = document.documentElement.clientWidth, i;
                var width = clientWidth > 0 && rect.width > clientWidth ? clientWidth : rect.width;
                var left = clientWidth > 0 ? Math.max(0, Math.min(rect.left, clientWidth - width)) : rect.left;
                hamburgerPinOriginal = {};
                for (i = 0; i < hamburgerPinProps.length; i++) {
                    hamburgerPinOriginal[hamburgerPinProps[i]] = [sec.style.getPropertyValue(hamburgerPinProps[i]), sec.style.getPropertyPriority(hamburgerPinProps[i])];
                }
                sec.style.setProperty("position", "fixed");
                sec.style.setProperty("top", "0px");
                sec.style.setProperty("left", left + "px");
                sec.style.setProperty("width", width + "px");
                sec.style.setProperty("margin-top", "0px");
                sec.style.setProperty("margin-bottom", "0px");
                sec.style.setProperty("z-index", "2000");
                hamburgerPinValues = {};
                for (i = 0; i < hamburgerPinProps.length; i++) {
                    hamburgerPinValues[hamburgerPinProps[i]] = sec.style.getPropertyValue(hamburgerPinProps[i]);
                }
                wpcHamburgerDebugLog("pin", "w=" + Math.round(width) + " l=" + Math.round(left) + " rw=" + Math.round(rect.width) + " cw=" + clientWidth);
                try {
                    if (typeof MutationObserver === "function") {
                        hamburgerPinObserver = new MutationObserver(function() {
                            try {
                                var armed = hamburgerArmedSection, next = armed && armed.nextElementSibling;
                                if (armed && ((" " + armed.className + " ").indexOf(" elementor-sticky--active ") !== -1
                                    || (next && (" " + next.className + " ").indexOf(" elementor-sticky__spacer ") !== -1))) { wpcHamPinHandoff(armed); }
                            } catch (z) {}
                        });
                        hamburgerPinObserver.observe(sec, { attributes: true, attributeFilter: ["class"] });
                        if (sec.parentNode) { hamburgerPinObserver.observe(sec.parentNode, { childList: true }); }
                    }
                } catch (z) {}
            };
            var wpcHamPinRelease = function(sec) {
                var nativeOwns = (" " + sec.className + " ").indexOf(" elementor-sticky--active ") !== -1;
                wpcHamburgerDebugLog("pin-release", nativeOwns ? "handoff" : "restore");
                if (nativeOwns) { wpcHamPinHandoff(sec); }
                else {
                    if (hamburgerPinObserver) { hamburgerPinObserver.disconnect(); hamburgerPinObserver = null; }
                    wpcHamPinRestore(sec, hamburgerPinProps);
                }
                hamburgerPinValues = null; hamburgerPinOriginal = null;
            };

            // v7.22.19 — NOTHING BEFORE THE PAGE'S OWN CSS. James: "works if I wait ~1s; a tap
            // right on refresh does the white collapse, or white while open". Before the
            // parked stylesheets restore, the header is UNSTYLED — fixing it puts a
            // viewport-tall white block over the page, and the panel has no styling to
            // measure. A tap before CSS-live is queued and performed the frame the parked
            // CSS is gone (or html.wpc-css-live lands); a second tap while queued cancels.
            var wpcHamburgerCssLive = function() {
                try {
                    if (document.documentElement.classList.contains("wpc-css-live")) { return true; }
                    return !document.querySelector('link[rel^="wpc-"], style[type^="wpc-"]');
                } catch (z) { return true; }
            };
            // v7.22.13 — DIAGNOSTICS BUILT IN. window.wpcHamburgerState() returns the responder's
            // own view (why it did or did not arm, what it measured, its event timeline); with
            // localStorage.wpcHamDebug=1 every decision also logs to the console as it happens.
            var hamburgerDebugRows = [], hamburgerArmReason = "";
            var wpcHamburgerDebugLog = function(ev, info) {
                try {
                    var row = [Math.round(performance.now()), ev, info || ""];
                    hamburgerDebugRows.push(row); if (hamburgerDebugRows.length > 60) { hamburgerDebugRows.shift(); }
                    var on = false; try { on = localStorage.getItem("wpcHamDebug") === "1"; } catch (z) {}
                    if (on) { console.log("[wpcHam]", row[0] + "ms", ev, info || ""); }
                } catch (z) {}
            };
            var wpcElPinNotReached = function(sec) {
                try {
                    if (window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.elPinReachOff === 1) { return false; }
                    var top = sec.getBoundingClientRect().top;
                    if (!(top >= 1)) { return false; }
                    if (hamburgerArmReason !== "sticky-not-reached") { wpcHamburgerDebugLog("sticky-wait", "top=" + Math.round(top)); }
                    hamburgerArmReason = "sticky-not-reached";
                    return true;
                } catch (z) { return false; }
            };
            window.wpcHamburgerState = function() {
                try {
                    var tog = document.querySelector(".elementor-menu-toggle");
                    var dd = tog && tog.closest(".elementor-widget-nav-menu") ? tog.closest(".elementor-widget-nav-menu").querySelector(".elementor-nav-menu__container.elementor-nav-menu--dropdown") : null;
                    var sec = document.querySelector('[data-settings*="sticky"]');
                    var crit = document.getElementById("wpc-critical-css");
                    var r = dd ? dd.getBoundingClientRect() : null;
                    var jq = window.jQuery;
                    return {
                        standDown: !!hamburgerStoodDown, ownsOpen: hamburgerOwnedOpenToggle === tog && !!tog, armed: !!hamburgerArmedSection, why: hamburgerArmReason, queued: !!hamburgerQueuedToggle, cssLive: wpcHamburgerCssLive(),
                        toggle: tog ? { open: tog.classList.contains("elementor-active"), aria: tog.getAttribute("aria-expanded"),
                            handlers: jq && jq._data ? ((jq._data(tog, "events") || {}).click || []).length : -1 } : null,
                        panel: r ? { x: Math.round(r.x), y: Math.round(r.y), w: Math.round(r.width), h: Math.round(r.height), pos: getComputedStyle(dd).position, inline: String(dd.getAttribute("style") || "").slice(0, 160) } : null,
                        section: sec ? { pos: getComputedStyle(sec).position, active: /elementor-sticky--active/.test(sec.className), inline: String(sec.getAttribute("style") || "").slice(0, 120) } : null,
                        crit: crit ? { bytes: crit.textContent.length } : "NONE",
                        cfg: window.wpcDelayV3Cfg ? { timeout: window.wpcDelayV3Cfg.timeout, aggr: window.wpcDelayV3Cfg.aggr } : null,
                        log: hamburgerDebugRows.slice()
                    };
                } catch (z) { return { error: String(z) }; }
            };
            // elPanelFix (default off; a missing/0 key = stock behaviour). The interim open pins the dropdown
            // position:absolute to keep its height out of the header's flow measurement. With z-index:auto an
            // abspos panel paints UNDER every later positioned section (Elementor sections/columns are
            // position:relative), so the opened links are visible but not hittable ("links covered").
            //   bit 1: pin only while the interim holds the header section fixed (hamburgerArmedSection). Not armed
            //          (no sticky declared, sticky not reached yet, native sticky already fixed, section height 0):
            //          native Elementor leaves the panel in flow and the page pushes down, as on the WPC-off page.
            //          Stretch menus keep the stock path: Elementor's own CSS makes them absolute (z-index 9997).
            //   bit 2: whenever the panel IS pinned, lift it above the sections that follow it.
            var wpcElPanelFix = function() {
                var v = window.wpcDelayV3Cfg ? +window.wpcDelayV3Cfg.elPanelFix : 0;
                return v > 0 && v < 4 ? v : 0;
            };
            var wpcElStretchDir = function(tog) {
                try {
                    if (window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.elStretchFitOff === 1) { return ""; }
                    var wrap = tog.closest(".elementor-widget-nav-menu");
                    if (!wrap || !wrap.classList.contains("elementor-nav-menu--stretch")) { return ""; }
                    var efc = window.elementorFrontendConfig;
                    var rtl = efc && typeof efc === "object" ? !!efc.is_rtl : String(document.documentElement.getAttribute("dir") || "").toLowerCase() === "rtl";
                    return rtl ? "right" : "left";
                } catch (z) { return ""; }
            };
            var wpcElStretchOurs = function(dd, dir) {
                var mine = dd.wpcElStretchWrote;
                if (mine === 0) { return false; }
                var w = dd.style.getPropertyValue("width"), side = dd.style.getPropertyValue(dir);
                if (mine ? (w === mine[0] && side === mine[1]) : (!w && !side)) { return true; }
                dd.wpcElStretchWrote = 0;
                wpcHamburgerDebugLog("stretch-foreign", "w=" + w + " " + dir + "=" + side);
                return false;
            };
            var wpcElStretchApply = function(dd, dir) {
                var containerWidth = document.documentElement.clientWidth;
                var rect = dd.getBoundingClientRect();
                var isFixed = getComputedStyle(dd).position === "fixed";
                var offset = isFixed ? 0 : rect.left + (window.pageXOffset || 0);
                if (!isFixed) {
                    if (dir === "right") { offset = containerWidth - (rect.width + offset); }
                    offset = -offset;
                }
                dd.style.setProperty("width", containerWidth + "px");
                dd.style.setProperty(dir, offset + "px");
                dd.wpcElStretchWrote = [dd.style.getPropertyValue("width"), dd.style.getPropertyValue(dir)];
                wpcHamburgerDebugLog("stretch", "w=" + containerWidth + " " + dir + "=" + dd.wpcElStretchWrote[1]);
            };
            var wpcSetHamburgerOpen = function(tog, dd, open) {
                tog.classList[open ? "add" : "remove"]("elementor-active");
                tog.setAttribute("aria-expanded", open ? "true" : "false");
                if (dd) {
                    dd.setAttribute("aria-hidden", open ? "false" : "true");
                    // close writes 0 EXACTLY like the native handler — removing the
                    // property lets height:var(--menu-height) fall back to auto on themes
                    // whose nav CSS is already live: a viewport-tall invisible white block
                    // that pushes the hero below the fold (James's screenshot).
                    dd.style.setProperty("--menu-height", open ? dd.scrollHeight + "px" : "0px");
                    if (!open) {
                        var closeStretchDir = wpcElStretchDir(tog), closeStretchOurs = closeStretchDir && wpcElStretchOurs(dd, closeStretchDir);
                        dd.style.removeProperty("position");
                        if (!closeStretchDir || closeStretchOurs) { dd.style.removeProperty("width"); }
                        if (closeStretchOurs) { dd.style.removeProperty(closeStretchDir); dd.wpcElStretchWrote = null; }
                        dd.style.removeProperty("top");
                        dd.style.removeProperty("margin-top");
                        if (dd.wpcElZWrote) { dd.style.removeProperty("z-index"); dd.wpcElZWrote = 0; }
                    }
                    // v7.22.07 — IDENTICAL TO DISABLED, structurally. On the disabled
                    // page the panel is plain in-flow; what stops it pushing the page is
                    // Elementor's sticky JS having made the header SECTION fixed
                    // (measured inline recipe: position:fixed; width:<vw>px; top:0;
                    // margins 0; z-index 2000). The .05/.06 attempts repositioned the
                    // PANEL with guessed/measured anchors and broke on real devices.
                    // The interim now replicates the page's OWN declared sticky — the
                    // ancestor carrying "sticky":"top" in data-settings — plus a spacer
                    // holding its flow height, and touches nothing else. Themes with no
                    // sticky declared push natively too: doing nothing IS parity there.
                    if (open) {
                        // v7.22.12 — ONE SETTLE-WATCH, NOTHING TRUSTED ONCE. Every earlier
                        // shape trusted a single early measurement forever and each one broke
                        // on James's device (.06 pinned a pre-CSS width, .10 pinned a narrow
                        // early-layout width, the sticky arm skipped a 0-height header and
                        // never retried = white collapse). While the menu is interim-open,
                        // every frame (~10s cap): (a) arm the declared sticky if not yet
                        // armed, (b) re-measure the panel's NATURAL width and re-pin the
                        // height-isolating absolute only when it changed, (c) re-write the
                        // height when scrollHeight changed. Stops the moment the menu closes.
                        var wpcArmStickyHeaderSection = function() {
                            if (hamburgerArmedSection) { return; }
                            var ancestorEl = tog, stickySection = null, dataSettings;
                            while (ancestorEl && ancestorEl !== document.body) {
                                dataSettings = ancestorEl.getAttribute && ancestorEl.getAttribute("data-settings");
                                if (dataSettings && dataSettings.indexOf('"sticky":"top"') !== -1) { stickySection = ancestorEl; break; }
                                ancestorEl = ancestorEl.parentElement;
                            }
                            if (stickySection && !wpcHamburgerCssLive()) { hamburgerArmReason = "css-not-live-waiting"; return; }
                            if (!stickySection) { hamburgerArmReason = "no-sticky-declared"; }
                            else if (getComputedStyle(stickySection).position === "fixed") { hamburgerArmReason = "native-already-fixed"; }
                            else if (!(stickySection.getBoundingClientRect().height > 0)) { hamburgerArmReason = "section-height-0-retrying"; }
                            else if (wpcElPinNotReached(stickySection)) { return; }
                            if (stickySection && getComputedStyle(stickySection).position !== "fixed"
                                && stickySection.getBoundingClientRect().height > 0) {
                                hamburgerArmReason = "armed"; wpcHamburgerDebugLog("sticky-armed", "h=" + Math.round(stickySection.getBoundingClientRect().height));
                                if (wpcHamPinPxOn()) { wpcHamPinArm(stickySection); } else {
                                    stickySection.style.setProperty("position", "fixed");
                                    stickySection.style.setProperty("top", "0px");
                                    stickySection.style.setProperty("left", "0px");
                                    stickySection.style.setProperty("width", "100%");
                                    stickySection.style.setProperty("margin-top", "0px");
                                    stickySection.style.setProperty("margin-bottom", "0px");
                                    stickySection.style.setProperty("z-index", "2000");
                                }
                                hamburgerArmedSection = stickySection;
                            }
                        };
                        var lastPanelWidth = -1, lastPanelHeight = -1, lastToggleBottom = -1;
                        var stretchDir = wpcElStretchDir(tog);
                        var panelFix = wpcElPanelFix(), panelPinned = -1;
                        var wpcFitDropdownPanel = function() {
                            var stretchOurs = stretchDir && wpcElStretchOurs(dd, stretchDir);
                            dd.style.removeProperty("position");
                            if (!stretchDir || stretchOurs) { dd.style.removeProperty("width"); }
                            if (stretchOurs) { dd.style.removeProperty(stretchDir); dd.wpcElStretchWrote = null; }
                            dd.style.removeProperty("top");
                            dd.style.removeProperty("margin-top");
                            var panelWidth = Math.round(dd.getBoundingClientRect().width);
                            var panelHeight = dd.scrollHeight;
                            var toggleBottom = Math.round(tog.getBoundingClientRect().bottom);
                            var panelNoPin = (panelFix & 1) && !hamburgerArmedSection && !stretchDir;
                            if (panelFix && panelPinned !== (panelNoPin ? 0 : 1)) { wpcHamburgerDebugLog("panel-fix", "bits=" + panelFix + " pin=" + (panelNoPin ? 0 : 1)); }
                            panelPinned = panelNoPin ? 0 : 1;
                            if (panelNoPin && dd.wpcElZWrote) { dd.style.removeProperty("z-index"); dd.wpcElZWrote = 0; }
                            if (panelWidth >= 10 && !panelNoPin) {
                                // a flex container gives an abspos child the container's TOP as
                                // its static position, not "after the toggle": key the top on
                                // the toggle's bottom + the panel's own margin (native's rule),
                                // relative to the panel's containing block
                                var panelMarginTop = parseFloat(getComputedStyle(dd).marginTop) || 0;
                                var containingBlockRect = dd.offsetParent && dd.offsetParent.getBoundingClientRect ? dd.offsetParent.getBoundingClientRect() : null;
                                var containingBlockTop = containingBlockRect ? containingBlockRect.top : 0;
                                if (!stretchDir) { dd.style.setProperty("width", panelWidth + "px"); }
                                else if (stretchOurs) { wpcElStretchApply(dd, stretchDir); panelWidth = Math.round(dd.getBoundingClientRect().width); panelHeight = dd.scrollHeight; }
                                var panelTop = Math.round(toggleBottom + panelMarginTop - containingBlockTop);
                                dd.style.setProperty("top", panelTop + "px");
                                dd.style.setProperty("margin-top", "0px");
                                dd.style.setProperty("position", "absolute");
                                if (panelFix & 2) { dd.style.setProperty("z-index", "9997"); dd.wpcElZWrote = 1; }
                                // FEEDBACK, not faith: a theme margin-top !important beats the
                                // inline 0 and lands the panel low; whatever the cause, measure
                                // where it actually landed and correct by the error once.
                                var landedRect = dd.getBoundingClientRect();
                                var landedTopError = Math.round(landedRect.top - (toggleBottom + panelMarginTop));
                                if (landedTopError) { dd.style.setProperty("top", (panelTop - landedTopError) + "px"); }
                                if (panelWidth !== lastPanelWidth || toggleBottom !== lastToggleBottom) { wpcHamburgerDebugLog("fit", "w=" + panelWidth + " top=" + panelTop + " err=" + landedTopError + " mt=" + panelMarginTop); }
                            }
                            if (panelHeight > 0 && panelHeight !== lastPanelHeight) {
                                dd.style.setProperty("--menu-height", panelHeight + "px");
                            }
                            lastPanelWidth = panelWidth; lastPanelHeight = panelHeight; lastToggleBottom = toggleBottom;
                        };
                        wpcArmStickyHeaderSection();
                        wpcFitDropdownPanel();
                        var remeasureFrames = 0;
                        var wpcRemeasureOpenMenuFrame = function() {
                            if (!tog.classList.contains("elementor-active")) { return; }
                            wpcArmStickyHeaderSection();
                            // cheap probe first: only unpin+re-measure when something moved
                            var probePanelWidth = Math.round(dd.getBoundingClientRect().width);
                            var probeToggleBottom = Math.round(tog.getBoundingClientRect().bottom);
                            if (probePanelWidth !== lastPanelWidth || probeToggleBottom !== lastToggleBottom || dd.scrollHeight !== lastPanelHeight || !hamburgerArmedSection
                                || ((panelFix & 1) && !stretchDir && panelPinned !== (hamburgerArmedSection ? 1 : 0))) { wpcFitDropdownPanel(); }
                            if (remeasureFrames++ < 600 && typeof requestAnimationFrame === "function") { requestAnimationFrame(wpcRemeasureOpenMenuFrame); }
                        };
                        if (typeof requestAnimationFrame === "function") { requestAnimationFrame(wpcRemeasureOpenMenuFrame); }
                    } else if (hamburgerArmedSection) {
                        // v7.22.09/.10 — OWNERSHIP-AWARE RELEASE. Elementor's own sticky
                        // can initialize DURING our hold and overwrite these very inline
                        // props. Stripping then rips the fixed state out from under
                        // native = orphan spacer whitespace, and the next open lands on
                        // the corpse. If native took over, leave every property to it —
                        // and nothing more: the .09 re-measure nudge made native briefly
                        // unfix mid-frame (the split-second white cascade on close); with
                        // the panel height-isolated the measurement is honest from the
                        // start and no nudge is needed.
                        var nativeOwnsSticky = false;
                        try {
                            nativeOwnsSticky = (" " + hamburgerArmedSection.className + " ").indexOf(" elementor-sticky--active ") !== -1
                                || !!document.querySelector(".elementor-sticky__spacer");
                        } catch (z) {}
                        wpcHamburgerDebugLog("release", nativeOwnsSticky ? "native-owns-leave" : "restore-ours");
                        if (hamburgerPinValues) { wpcHamPinRelease(hamburgerArmedSection); } else if (!nativeOwnsSticky) {
                            hamburgerArmedSection.style.removeProperty("position");
                            hamburgerArmedSection.style.removeProperty("top");
                            hamburgerArmedSection.style.removeProperty("left");
                            hamburgerArmedSection.style.removeProperty("width");
                            hamburgerArmedSection.style.removeProperty("margin-top");
                            hamburgerArmedSection.style.removeProperty("margin-bottom");
                            hamburgerArmedSection.style.removeProperty("z-index");
                        }
                        hamburgerArmedSection = null;
                    }
                }
            };
            var popupInterim = null, popupQueued = null;
            var wpcPopupEvidence = function(ev, info) {
                wpcHamburgerDebugLog("popup-" + ev, info);
                try {
                    var e = window.wpcMenuFirstTapEvidence || (window.wpcMenuFirstTapEvidence = []);
                    if (e.length < 30) { e.push([Math.round(performance.now()), "popup-" + ev, info || ""]); }
                } catch (z) {}
            };
            var wpcPopupProLive = function(id) {
                try {
                    var pf = window.elementorProFrontend, ef = window.elementorFrontend;
                    return !!(pf && pf.modules && pf.modules.popup && ef && ef.documentsManager && ef.documentsManager.documents
                        && (id === undefined || ef.documentsManager.documents[id]));
                } catch (z) { return false; }
            };
            var wpcPopupParse = function(a) {
                try {
                    var am0 = window.wpcElementorAction(a), h = am0 ? am0.href : "", am = am0 ? [0, am0.name] : null;
                    if (!am || (am[1] !== "popup:open" && am[1] !== "popup:close")) { return null; }
                    if (am[1] === "popup:close") { return { action: am[1], id: null, toggle: false }; }
                    var m = h.match(/[:&]settings=([^&]+)/), s = m ? JSON.parse(atob(m[1])) : null;
                    return s && /^[0-9]+$/.test(String(s.id)) ? { action: am[1], id: String(s.id), toggle: !!s.toggle } : null;
                } catch (z) { return null; }
            };
            var wpcPopupRealDoc = function(id) {
                var list = document.querySelectorAll(".elementor-popup-modal:not([data-wpc-interim])");
                for (var i = 0; i < list.length; i++) {
                    var d = list[i].querySelector('[data-elementor-id="' + id + '"]');
                    if (d) { return d; }
                }
                return null;
            };
            var wpcPopupHoldCancel = function(id) {
                try { if (typeof window.wpcPopupHoldCancel === "function") { window.wpcPopupHoldCancel(id); } } catch (z) {}
            };
            var wpcPopupSetting = function(st, key) {
                var w = window.innerWidth || 1024, v;
                if (w <= 767 && st[key + "_mobile"]) { v = st[key + "_mobile"]; }
                else if (w <= 1024 && st[key + "_tablet"]) { v = st[key + "_tablet"]; }
                else { v = st[key]; }
                return v;
            };
            var wpcPopupInterimClose = function(why) {
                var cur = popupInterim;
                if (!cur) { return; }
                popupInterim = null;
                try { cur.w.parentNode && cur.w.parentNode.removeChild(cur.w); } catch (z) {}
                try { if (cur.scroll) { document.body.classList.remove("dialog-prevent-scroll"); } } catch (z) {}
                if (why !== "handoff") { wpcPopupHoldCancel(cur.id); }
                wpcPopupEvidence(why === "handoff" ? "handoff" : "close", why);
            };
            var wpcPopupOnShow = function(e) {
                try {
                    var d = e && e.detail, cur = popupInterim;
                    if (!cur || cur.handing || !d || String(d.id) !== cur.id) { return; }
                    cur.handing = 1;
                    var s = document.createElement("style"), sel = "#elementor-popup-modal-" + cur.id + ":not([data-wpc-interim]) .dialog-widget-content";
                    s.textContent = sel + "{animation:none!important}";
                    (document.head || document.documentElement).appendChild(s);
                    var frames = 0, swap = function() {
                        if (popupInterim !== cur) { return; }
                        var real = wpcPopupRealDoc(cur.id), ok = false;
                        try {
                            var m = real && real.closest(".elementor-popup-modal"), r = real && real.getBoundingClientRect();
                            ok = !!(r && r.width > 0 && r.height > 0 && getComputedStyle(m).position === "fixed" && getComputedStyle(m).display !== "none");
                        } catch (z) { ok = true; }
                        if (ok || ++frames > 90) { wpcPopupInterimClose("handoff"); return; }
                        requestAnimationFrame(swap);
                    };
                    swap();
                    var tries = 0, lift = function() {
                        var c = document.querySelector(sel);
                        if (tries++ < 50 && c && cur.anim && c.classList.contains(cur.anim)) { setTimeout(lift, 100); return; }
                        try { s.parentNode && s.parentNode.removeChild(s); } catch (z) {}
                    };
                    setTimeout(lift, cur.dur + 100);
                } catch (z) {}
            };
            var wpcPopupInterimOpen = function(id, doc) {
                if (popupInterim || wpcPopupProLive(id) || !doc.isConnected) { return; }
                var st = {};
                try { st = JSON.parse(doc.getAttribute("data-elementor-settings") || "{}") || {}; } catch (z) {}
                var w = document.createElement("div"), c = document.createElement("div"), x = document.createElement("div"), msg = document.createElement("div");
                w.id = "elementor-popup-modal-" + id;
                w.className = "dialog-widget dialog-lightbox-widget dialog-type-buttons dialog-type-lightbox elementor-popup-modal"
                    + (typeof st.classes === "string" && /^[\w -]+$/.test(st.classes) ? " " + st.classes : "");
                w.setAttribute("data-wpc-interim", id);
                w.setAttribute("role", "dialog");
                w.setAttribute("aria-modal", "true");
                c.className = "dialog-widget-content dialog-lightbox-widget-content animated";
                var anim = wpcPopupSetting(st, "entrance_animation"), dur = st.entrance_animation_duration && +st.entrance_animation_duration.size > 0 ? +st.entrance_animation_duration.size * 1000 : 0;
                anim = typeof anim === "string" && /^[A-Za-z]+$/.test(anim) ? anim : "";
                if (anim) {
                    c.classList.add(anim);
                    setTimeout(function() { c.classList.remove(anim); }, dur || 1200);
                }
                x.className = "dialog-close-button dialog-lightbox-close-button";
                x.setAttribute("role", "button");
                x.setAttribute("tabindex", "0");
                x.setAttribute("aria-label", "Close");
                x.innerHTML = '<svg aria-hidden="true" class="e-font-icon-svg e-eicon-close" viewBox="0 0 1000 1000" xmlns="http://www.w3.org/2000/svg"><path d="M742 167L500 408 258 167C246 154 233 150 217 150 196 150 179 158 167 167 154 179 150 196 150 212 150 229 154 242 171 254L408 500 167 742C138 771 138 800 167 829 196 858 225 858 254 829L496 587 738 829C750 842 767 846 783 846 800 846 817 842 829 829 842 817 846 804 846 783 846 767 842 750 829 737L588 500 833 258C863 229 863 200 833 171 804 137 775 137 742 167Z"></path></svg>';
                msg.className = "dialog-message dialog-lightbox-message";
                if (!document.getElementById("wpc-popup-interim-css")) {
                    var base = document.createElement("style"), iw = ":where([data-wpc-interim])";
                    base.id = "wpc-popup-interim-css";
                    base.textContent = iw + " .dialog-widget-content{background-color:var(--e-a-bg-default);border-radius:3px;box-shadow:2px 8px 23px 3px rgba(0,0,0,.2);overflow:hidden;position:absolute}"
                        + iw + " .dialog-message{box-sizing:border-box;line-height:1.5}"
                        + iw + " .dialog-close-button{color:var(--e-a-color-txt);cursor:pointer;font-size:15px;inset-inline-end:15px;line-height:1;margin-block-start:15px;position:absolute;transition:var(--e-a-transition-hover)}"
                        + iw + ".dialog-type-lightbox{background-color:rgba(0,0,0,.8);bottom:0;height:100%;left:0;position:fixed;-webkit-user-select:none;-moz-user-select:none;user-select:none;width:100%;z-index:9999}";
                    (document.head || document.documentElement).appendChild(base);
                }
                var copy = doc.cloneNode(true);
                ["data-elementor-type", "data-elementor-id", "data-elementor-settings", "data-elementor-post-type"].forEach(function(a) { copy.removeAttribute(a); });
                copy.setAttribute("data-wpc-interim-doc", id);
                copy.style.setProperty("display", "block");
                msg.appendChild(copy);
                c.appendChild(msg);
                if (st.close_button_position === "outside") { w.appendChild(x); } else { c.insertBefore(x, c.firstChild); }
                w.appendChild(c);
                document.body.appendChild(w);
                popupInterim = { id: id, w: w, bg: !st.prevent_close_on_background_click, esc: !st.prevent_close_on_esc_key, anim: anim, dur: dur || 1200, scroll: !!st.prevent_scroll };
                if (popupInterim.scroll) { document.body.classList.add("dialog-prevent-scroll"); }
                wpcPopupEvidence("interim-open", id);
                if (!wpcPopupInterimOpen.armed) {
                    wpcPopupInterimOpen.armed = 1;
                    window.addEventListener("elementor/popup/show", wpcPopupOnShow);
                    document.addEventListener("keydown", function(k) {
                        if (popupInterim && popupInterim.esc && (k.key === "Escape" || k.keyCode === 27)) { wpcPopupInterimClose("esc"); }
                    }, true);
                }
                var cur = popupInterim, polls = 0, poll = function() {
                    if (popupInterim !== cur || cur.handing || ++polls > 240) { return; }
                    var owed = false;
                    try { owed = typeof window.wpcPopupHoldPending === "function" && window.wpcPopupHoldPending(id); } catch (z) {}
                    if (!owed && wpcPopupProLive(id)) {
                        wpcPopupEvidence("ask-pro", id);
                        try { window.elementorProFrontend.modules.popup.showPopup({ id: +id }); } catch (z) {}
                        if (popupInterim !== cur) { return; }
                    }
                    if (wpcPopupRealDoc(id)) { wpcPopupOnShow({ detail: { id: id } }); return; }
                    setTimeout(poll, 250);
                };
                setTimeout(poll, 250);
            };
            var wpcPopupTap = function(ev) {
                try {
                    if (ev.__wpcReplay || ev.isTrusted === false) { return; }
                    if (window.wpcDelayV3Cfg && (+window.wpcDelayV3Cfg.popupInterim === 0
                        || window.wpcDelayV3Cfg.elementorHeal !== undefined && +window.wpcDelayV3Cfg.elementorHeal === 0)) { return; }
                    var t = ev.target;
                    if (!t || !t.closest) { return; }
                    var a = t.closest(window.wpcElementorActionSelector), info = a ? wpcPopupParse(a) : null;
                    if (popupInterim && !popupInterim.w.isConnected) { popupInterim = null; }
                    if (popupInterim) {
                        if (popupInterim.w.contains(t)) {
                            if (info && info.action === "popup:open" && info.id !== popupInterim.id) { return; }
                            ev.__wpcInterim = 1;
                            if (t.closest(".dialog-close-button") || (t === popupInterim.w && popupInterim.bg) || (info && info.action === "popup:close")) {
                                ev.preventDefault();
                                wpcPopupInterimClose(t === popupInterim.w ? "backdrop" : "button");
                            } else if (info) {
                                ev.preventDefault();
                            }
                            return;
                        }
                        if (info && info.action === "popup:open" && info.id === popupInterim.id && info.toggle) {
                            ev.__wpcInterim = 1;
                            ev.preventDefault();
                            wpcPopupInterimClose("toggle");
                        }
                        return;
                    }
                    if (!info || info.action !== "popup:open" || wpcPopupProLive(info.id)) { return; }
                    var id = info.id, doc = document.querySelector('[data-elementor-type="popup"][data-elementor-id="' + id + '"]');
                    if (!doc || doc.closest(".elementor-popup-modal")) { return; }
                    if (popupQueued) {
                        popupQueued = null;
                        ev.__wpcInterim = 1;
                        ev.preventDefault();
                        wpcPopupHoldCancel(id);
                        wpcPopupEvidence("queue-cancel", id);
                        return;
                    }
                    if (!wpcHamburgerCssLive()) {
                        var q = popupQueued = { id: id }, frames = 0;
                        wpcPopupEvidence("queue-open", id);
                        var wpcPopupAwaitCss = function() {
                            if (popupQueued !== q) { return; }
                            if (wpcHamburgerCssLive() || frames > 600) { popupQueued = null; wpcPopupInterimOpen(id, doc); return; }
                            frames++;
                            requestAnimationFrame(wpcPopupAwaitCss);
                        };
                        requestAnimationFrame(wpcPopupAwaitCss);
                    } else {
                        wpcPopupInterimOpen(id, doc);
                    }
                } catch (z) {}
            };
            document.addEventListener("click", wpcPopupTap, true);
            var wpcHamburgerClickHandler = function(ev) {
                try {
                    if (hamburgerStoodDown) { return; }
                    if (window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.elementorHeal !== undefined
                        && +window.wpcDelayV3Cfg.elementorHeal === 0) { wpcHamburgerDebugLog("kill-switch"); return; }
                    var tog = ev.target && ev.target.closest ? ev.target.closest(".elementor-menu-toggle") : null;
                    if (!tog) { return; }
                    var wrap = tog.closest(".elementor-widget-nav-menu");
                    var dd = wrap ? wrap.querySelector(".elementor-nav-menu__container.elementor-nav-menu--dropdown") : null;
                    var jq = window.jQuery;
                    if (jq && jq._data) {
                        var evd = jq._data(tog, "events");
                        if (evd && evd.click && evd.click.length) {
                            // the real handler owns it now — hand off from CLOSED
                            hamburgerStoodDown = 1; wpcHamburgerDebugLog("stand-down", "real handlers=" + evd.click.length + " ownedOpen=" + (hamburgerOwnedOpenToggle === tog));
                            document.removeEventListener("click", wpcHamburgerClickHandler, true);
                            if (hamburgerOwnedOpenToggle === tog && tog.classList.contains("elementor-active")) {
                                // we own an OPEN state: this tap means "close". Do the close
                                // ourselves and consume the click — letting the native handler
                                // also run would toggle from the closed state we just wrote
                                // and re-open the menu under the user's finger.
                                wpcSetHamburgerOpen(tog, dd, false);
                                hamburgerOwnedOpenToggle = null;
                                ev.preventDefault();
                                ev.stopPropagation();
                            }
                            return;
                        }
                    }
                    var open = !tog.classList.contains("elementor-active");
                    if (hamburgerQueuedToggle) {
                        // second tap while queued = the user changed their mind
                        hamburgerQueuedToggle = null; wpcHamburgerDebugLog("queue-cancel"); ev.preventDefault(); return;
                    }
                    if (open && !wpcHamburgerCssLive()) {
                        hamburgerQueuedToggle = tog; wpcHamburgerDebugLog("queue-open", "css not live");
                        var queuedFrames = 0;
                        var wpcAwaitCssLiveThenOpenMenu = function() {
                            if (hamburgerQueuedToggle !== tog) { return; }
                            if (wpcHamburgerCssLive() || queuedFrames > 600) {
                                hamburgerQueuedToggle = null;
                                if (hamburgerStoodDown) { return; }
                                wpcHamburgerDebugLog("queue-fire", queuedFrames + " frames");
                                wpcSetHamburgerOpen(tog, dd, true);
                                hamburgerOwnedOpenToggle = tog;
                                return;
                            }
                            queuedFrames++;
                            if (typeof requestAnimationFrame === "function") { requestAnimationFrame(wpcAwaitCssLiveThenOpenMenu); }
                        };
                        if (typeof requestAnimationFrame === "function") { requestAnimationFrame(wpcAwaitCssLiveThenOpenMenu); }
                        ev.preventDefault();
                        return;
                    }
                    wpcHamburgerDebugLog(open ? "interim-open" : "interim-close", "dd=" + (dd ? 1 : 0));
                    wpcSetHamburgerOpen(tog, dd, open);
                    hamburgerOwnedOpenToggle = open ? tog : null;
                    ev.preventDefault();
                } catch (z) {}
            };
            document.addEventListener("click", wpcHamburgerClickHandler, true);
            // v7.22.34 — A TAP BEFORE THE LOADER IS A TAP, NOT A DEAD ONE. The head arm records a
            // pre-loader tap on the toggle as data-wpc-early-tap="<ms>:<index>" (a second tap clears
            // it). Consumed once at boot and fed to the responder's own path — queued to CSS-live
            // like any live tap — unless the intent expired: older than 1.5s, or the visitor has
            // scrolled since. An expired intent must never open a menu on its own.
            function wpcConsumePreLoaderTap() {
                try {
                    // data-wpc-tap34 is the pre-7.24.10 spelling of the same stamp, which HTML
                    // a third-party cache is still serving carries. Read both, clear both.
                    var el = document.documentElement,
                        v = el.getAttribute("data-wpc-early-tap") || el.getAttribute("data-wpc-tap34");
                    if (!v) { return; }
                    el.removeAttribute("data-wpc-early-tap");
                    el.removeAttribute("data-wpc-tap34");
                    var parts = String(v).split(":"), age = performance.now() - (+parts[0]), idx = +parts[1] || 0;
                    if (!(age >= 0 && age <= 1500) || (window.pageYOffset || 0) > 0) { wpcHamburgerDebugLog("pre-tap-dropped", Math.round(age) + "ms"); return; }
                    var tog = document.querySelectorAll(".elementor-menu-toggle")[idx] || document.querySelector(".elementor-menu-toggle");
                    if (!tog) { return; }
                    wpcHamburgerDebugLog("pre-tap-replay", Math.round(age) + "ms");
                    wpcHamburgerClickHandler({ target: tog, preventDefault: function() {}, stopPropagation: function() {} });
                } catch (z) {}
            }
            wpcConsumePreLoaderTap();
        } catch (z) {}
    })();
    function wpcElementorHealingDisabled() {
        return !!(window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.elementorHeal !== undefined
            && +window.wpcDelayV3Cfg.elementorHeal === 0);
    }
    function wpcArmElementorInitCapture() {
        try {
            if (wpcElementorHealingDisabled()) { return; }
            var reg = function(jq) {
                try {
                    if (!jq || !jq.fn || !jq.fn.on || !jq._data || jq.wpcInitCaptureArmed) { return; }
                    jq.wpcInitCaptureArmed = 1;
                    window.wpcElementorInitHandlersRan = window.wpcElementorInitHandlersRan || [];
                    window.wpcElementorInitHandlersMaybeMissed = window.wpcElementorInitHandlersMaybeMissed || [];
                    var grab = function(into) {
                        var ev = jq._data(window, "events");
                        var l = ev && ev["elementor/frontend/init"] ? ev["elementor/frontend/init"] : [];
                        for (var i = 0; i < l.length; i++) {
                            var h = l[i] && l[i].handler;
                            if (h && !h.wpcIsInitSentinel && into.indexOf(h) === -1) { into.push(h); }
                        }
                    };
                    // anything registered BEFORE the sentinel may already have run — if the
                    // fire is never observed, these are skipped rather than risked
                    grab(window.wpcElementorInitHandlersMaybeMissed);
                    var sent = function() {
                        window.wpcElementorInitSentinelFired = 1;
                        grab(window.wpcElementorInitHandlersRan);
                    };
                    sent.wpcIsInitSentinel = 1;
                    jq(window).on("elementor/frontend/init", sent);
                } catch (z) {}
            };
            wpcOnJqueryArrival("elementorInit", reg);
        } catch (z) {}
    }
    var wpcJqueryArrivalNames = [], wpcJqueryArrivalArms = [];
    function wpcOnJqueryArrival(name, arm) {
        try {
            if (wpcJqueryArrivalNames.indexOf(name) === -1) {
                wpcJqueryArrivalNames.push(name);
                wpcJqueryArrivalArms.push(arm);
            }
            if (window.jQuery) { arm(window.jQuery); }
            if (window.wpcJqueryAccessorTrapInstalled) { return; }
            var d = Object.getOwnPropertyDescriptor(window, "jQuery");
            if (!d || d.configurable) {
                window.wpcJqueryAccessorTrapInstalled = 1;
                var cur = window.jQuery;
                Object.defineProperty(window, "jQuery", {
                    configurable: true,
                    enumerable: true,
                    get: function() { return cur; },
                    set: function(v) {
                        cur = v;
                        for (var i = 0; i < wpcJqueryArrivalArms.length; i++) {
                            try { wpcJqueryArrivalArms[i](v); } catch (x) {}
                        }
                        try { if (c || wpcStickyBatch) { wpcInstallJqueryReadyTrap(); } } catch (x) {}
                    }
                });
            }
        } catch (z) {}
    }
    // v364 — OUR HEALS GET ONE DISPATCH DOOR. Two of our own dispatchers hit the same
    // widget (ladder + names-pass) and Elementor 3.3x's chunk system delivered a third,
    // native dispatch for the same late-registered handler (staging: binds 4 -> 3 until
    // this). The door: (a) one shared per-element stamp, (b) stand down entirely when a
    // NATIVE element_ready delivery is observed after our last registrar invocation —
    // modern Elementor replays queued elements itself once a handler registers, so if
    // that machinery is alive, healing on top of it is the double-bind.
    window.wpcWrapRunReadyTrigger = function() {
        try {
            var eh = window.elementorFrontend && elementorFrontend.elementsHandler;
            if (!eh || !eh.runReadyTrigger || eh.wpcReadyTriggerWrapped) { return; }
            eh.wpcReadyTriggerWrapped = 1;
            var orig = eh.runReadyTrigger;
            eh.runReadyTrigger = function(el) {
                if (!window.wpcInOwnReadyTrigger) { window.wpcNativeReadyTriggerAt = performance.now(); }
                return orig.apply(this, arguments);
            };
        } catch (z) {}
    };
    // verdict: 0 = dispatch now, -1 = stand down (Elementor's own replay is alive),
    // >0 = wait — we invoked registrars moments ago and modern Elementor replays
    // element_ready itself when the handler chunk resolves (staging: our dispatch at
    // 2494ms vs its replay at 2502ms — 8ms apart; a fixed settle is a race, an
    // observed-native rule is not). Legacy Elementor never replays, so a quiet 3s
    // after the invocation opens the door.
    window.wpcReadyTriggerVerdict = function() {
        try {
            window.wpcWrapRunReadyTrigger();
            if (window.wpcNativeReadyTriggerAt && window.wpcNativeReadyTriggerAt > (window.wpcRegistrarInvokedAt || 0)) { return -1; }
            if (window.wpcRegistrarInvokedAt) {
                var msSinceRegistrars = performance.now() - window.wpcRegistrarInvokedAt;
                if (msSinceRegistrars < 3000) { return Math.max(200, 3000 - msSinceRegistrars); }
            }
            return 0;
        } catch (z) { return 0; }
    };
    window.wpcRunReadyTriggerForElement = function(el) {
        try {
            if (wpcElementorHealingDisabled()) { return false; }
            window.wpcWrapRunReadyTrigger();
            if (!el || !window.elementorFrontend || !elementorFrontend.elementsHandler
                || !elementorFrontend.elementsHandler.runReadyTrigger) { return false; }
            if (el.getAttribute && el.getAttribute("data-wpc-ready-triggered") === "1") { return false; }
            if (window.wpcReadyTriggerVerdict() !== 0) { return false; }
            if (el.setAttribute) { el.setAttribute("data-wpc-ready-triggered", "1"); }
            window.wpcInOwnReadyTrigger = 1;
            try { elementorFrontend.elementsHandler.runReadyTrigger(el); } catch (z) {}
            window.wpcInOwnReadyTrigger = 0;
            return true;
        } catch (z) { window.wpcInOwnReadyTrigger = 0; return false; }
    };
    window.wpcFireMissedElementorInitHandlers = function() {
        var names = [];
        try {
            if (wpcElementorHealingDisabled() || wpcStickyBatch && !wpcStickyLifecycle.ready) { return names; }
            window.wpcWrapRunReadyTrigger();
            var jq = window.jQuery;
            if (!jq || !jq._data || !window.elementorFrontend || !elementorFrontend.hooks
                || !elementorFrontend.elementsHandler || !elementorFrontend.elementsHandler.runReadyTrigger) {
                return names;
            }
            window.wpcElementorInitHandlersRan = window.wpcElementorInitHandlersRan || [];
            window.wpcElementorInitHandlersMaybeMissed = window.wpcElementorInitHandlersMaybeMissed || [];
            var done = window.wpcElementorInitHandlersRan, maybe = window.wpcElementorInitHandlersMaybeMissed;
            var ev = jq._data(window, "events");
            var cur = ev && ev["elementor/frontend/init"] ? ev["elementor/frontend/init"].slice() : [];
            var late = [], owned = jq.wpcStickyInitOwned;
            for (var i = 0; i < cur.length; i++) {
                var record = cur[i], h = record && record.handler;
                if (!h || h.wpcIsInitSentinel || (owned ? record.wpcStickyRan : done.indexOf(h) !== -1)) { continue; }
                // fire never observed by the sentinel: a pre-sentinel handler may have run
                // in a dispatch we could not see — never risk the double-bind
                if (!window.wpcElementorInitSentinelFired && (owned ? record.wpcStickyMaybeMissed : maybe.indexOf(h) !== -1)
                    && !wpcElementorProHandlerMissedInit(h)) { continue; }
                late.push(owned ? record : h);
            }
            if (!late.length) { return names; }
            var oa = elementorFrontend.hooks.addAction;
            elementorFrontend.hooks.addAction = function(n) {
                try {
                    if (String(n).indexOf("frontend/element_ready/") === 0) { names.push(String(n).slice(23)); }
                } catch (z) {}
                return oa.apply(this, arguments);
            };
            var evt = null;
            try { evt = jq.Event("elementor/frontend/init"); } catch (z) {}
            window.wpcRegistrarInvokedAt = performance.now();
            for (var j = 0; j < late.length; j++) {
                try {
                    if (owned) {
                        wpcStickyFireJquery(jq, "elementor/frontend/init", late[j]);
                    } else {
                        done.push(late[j]);
                        late[j].call(window, evt);
                    }
                } catch (z) {}
            }
            elementorFrontend.hooks.addAction = oa;
        } catch (z) {}
        return names;
    };
    // v7.22.33 — THE ONE-SHOT IS MISSED WITHOUT ANY REPLAY, AND ONLY THE REPLAY HEALED IT.
    // jQuery (native defer) executes while readyState is already "interactive", so its ready
    // fires on a timer task that can land BETWEEN two deferred scripts: Elementor core inits
    // and fires elementor/frontend/init before Pro's frontend has registered for it (staging:
    // init 1510ms, Pro registers 1593ms — nav handler 0, sticky never, for the life of the
    // page). Our low fetchpriority on the family widens that gap. Every heal hung off the
    // replay, and a page whose gesture came before the loader had no replay. Now: the sentinel
    // arms at BOOT (a precise ran-set for every fire after boot, the accessor's trap install
    // still gated on the replay so kept jQuery keeps its native ready); a fire before boot is
    // marked, and Pro's own registrar is decidable by effect (elementorProFrontend.modules is
    // {} until it runs); diff-fire + the widget pass run once from the native load event
    // whenever no replay owns them.
    function wpcElementorProHandlerMissedInit(h) {
        try {
            return !!(window.wpcElementorInitFiredBeforeBoot && h && h.name === "bound onElementorFrontendInit"
                && window.elementorProFrontend && elementorProFrontend.modules
                && !Object.keys(elementorProFrontend.modules).length);
        } catch (z) { return false; }
    }
    function wpcMarkElementorPreBootFire() {
        try {
            if (window.wpcElementorInitFiredBeforeBoot === undefined && window.elementorFrontend
                && elementorFrontend.elements && elementorFrontend.elementsHandler) {
                window.wpcElementorInitFiredBeforeBoot = window.wpcElementorInitSentinelFired ? 0 : 1;
            }
        } catch (z) {}
    }
    function wpcRetriggerWidgetsByName(names) {
        var tries = 0;
        var go = function() {
            try {
                var wv = window.wpcReadyTriggerVerdict ? window.wpcReadyTriggerVerdict() : 0;
                if (wv === -1) { return; }
                if (wv > 0) { if (tries++ < 8) { setTimeout(go, wv); } return; }
                var seen = {};
                for (var k = 0; k < names.length; k++) {
                    var w = String(names[k]).split(".")[0];
                    if (!w || seen[w]) { continue; }
                    seen[w] = 1;
                    var els = document.querySelectorAll(".elementor-widget-" + w);
                    for (var m = 0; m < els.length; m++) {
                        try { window.wpcRunReadyTriggerForElement && window.wpcRunReadyTriggerForElement(els[m]); } catch (z) {}
                    }
                }
            } catch (z) {}
        };
        setTimeout(go, 300);
    }
    function wpcHealElementorAtBoot() {
        try {
            if (wpcElementorHealingDisabled()) { return; }
            wpcMarkElementorPreBootFire();
            wpcArmElementorInitCapture();
            var n = 0;
            var go = function(afterSticky) {
                try {
                    if (c && !(afterSticky && s)) { return; }
                    if (wpcStickyBatch && !wpcStickyLifecycle.ready) { return; }
                    wpcMarkElementorPreBootFire();
                    if (!window.elementorFrontend || !elementorFrontend.elements || !window.jQuery || !jQuery._data) {
                        if (!afterSticky && n++ < 40) { setTimeout(go, 250); }
                        return;
                    }
                    var names = window.wpcFireMissedElementorInitHandlers ? window.wpcFireMissedElementorInitHandlers() : [];
                    if (names.length) { wpcRetriggerWidgetsByName(names); }
                } catch (z) {}
            };
            var start = function() { setTimeout(go, 250); };
            "complete" === document.readyState ? start() : y.call(window, "load", start, { once: true });
            return go;
        } catch (z) {}
    }
    wpcOnJqueryArrival("readyEvent", wpcArmJqueryReadyEventOnInstance);
    var wpcStickyBootHeal = wpcHealElementorAtBoot();
    var wpcPressNow = null, wpcMediaHeld = null, wpcMediaNow = 0;
    function wpcPressStart(t) {
        var cause = t.type === "wpc-onload" ? "load" : t.__wpcOwn ? t.__wpcStartCause : "gesture";
        wpcPressNow = t;
        try {
            wpcEarlyTapStart(t, function() { D(cause); });
        } finally {
            wpcPressNow = null;
        }
    }
    function wpcMediaPull() {
        var m = wpcMediaHeld;
        wpcMediaHeld = null;
        if (!m) return;
        wpcMediaNow++;
        try {
            m();
        } finally {
            wpcMediaNow--;
        }
    }
    var wpcPressLate = 0;
    function wpcPressLateRun(fn) {
        wpcPressLate++;
        try {
            fn();
        } finally {
            wpcPressLate--;
        }
    }
    function wpcMediaRelease() {
        wpcMediaHeld = function() {
            try {
                !((wpcScriptQueue || wpcReleaseAfterQueue) && !wpcRegistryOpen) && window.wpcFlushHeavyEmbeds && window.wpcFlushHeavyEmbeds();
            } catch (z) {}
            try {
                window.wpcRestoreHeldVideoSources && window.wpcRestoreHeldVideoSources();
            } catch (z) {}
        };
        if (wpcPressNow && !wpcPrePaint) {
            wpcAfterInput(wpcMediaPull, wpcPressNow, 1);
            return;
        }
        if (wpcPressLate && !wpcPrePaint) {
            wpcAfterPaint(wpcMediaPull);
            return;
        }
        wpcPaintFirst(wpcMediaPull) || wpcMediaPull();
    }
    function wpcNoTransitionRelease() {
        if (wpcPressNow && !wpcPrePaint && wpcReleaseOn("releaseNoTransition")) {
            wpcNoTransitionDue = 1;
            wpcAfterInput(wpcNoTransitionOn, wpcPressNow);
            return;
        }
        if (wpcPressLate && !wpcPrePaint && wpcReleaseOn("releaseNoTransition")) {
            wpcNoTransitionDue = 1;
            wpcAfterPaint(function() {
                wpcNoTransitionDue && wpcNoTransitionOn();
            });
            return;
        }
        wpcNoTransitionOn();
    }
    var wpcProvSt = Object.create(null), wpcProvKnown = null;
    function wpcProvGet(id) {
        var st = wpcProvSt[id];
        st || (st = wpcProvSt[id] = {
            d: 0
        });
        st.p || (st.p = new Promise((function(r) {
            st.r = r;
            st.d && r();
        })));
        return st;
    }
    function wpcProvMark(id) {
        if (id) {
            var st = wpcProvSt[id];
            st ? st.d || (st.d = 1, st.r && st.r()) : wpcProvSt[id] = {
                d: 1
            };
        }
    }
    function wpcProvPending(entry) {
        for (var ids = entry && Array.isArray(entry.after) ? entry.after : [], i = 0; i < ids.length; i++) if (wpcProvKnown && wpcProvKnown[ids[i]] && !(wpcProvSt[ids[i]] && wpcProvSt[ids[i]].d)) return !0;
        return !1;
    }
    function wpcProvRun(entry, ms) {
        if (!(ms > 0) || !wpcProvPending(entry)) return S(entry);
        var timer = 0, timedOut = 0;
        return Promise.race([ Promise.all(entry.after.filter((function(id) {
            return wpcProvKnown[id];
        })).map((function(id) {
            return wpcProvGet(id).p;
        }))), new Promise((function(q) {
            timer = setTimeout((function() {
                timedOut = 1;
                q();
            }), ms);
        })) ]).then((function() {
            clearTimeout(timer);
            timedOut && (wpcEarlyRc().provTimeout = (wpcEarlyRc().provTimeout || 0) + 1);
            return S(entry);
        }));
    }
    function wpcAoHoldFor(d, ord, prom) {
        for (var last = -1, i = 0; i < d.length; i++) last = Math.max(last, ord.indexOf(d[i]));
        return prom.filter((function(x) {
            return ord.indexOf(x.e) < last && !wpcProvPending(x.e);
        })).map((function(x) {
            return x.p;
        }));
    }
    function D(cause) {
        if (cause === "gesture") wpcLcpFinalize();
        if (cause === "gesture" && !wpcLcpGo) wpcNativeTimeout.call(window, wpcLcpPass, 0);
        if (wpcStickyBatch) { if (!wpcStickyBatch.replay) wpcStickyBatch.cause = cause; wpcStickyBatch.replay = true; return; }
        if ((wpcScriptQueue || wpcReleaseAfterQueue) && !wpcQueueOpen) return;
        if (wpcScriptQueue && !wpcQueueDcl) return;
        if (wpcReleaseAfterQueue && !wpcQueueDcl) { wpcQueueOpen = true; return; }
        if (window.wpcJqueryDeferMarker && !window.wpcJqueryDeferMarker.r) {
            window.wpcJqueryDeferMarker.cb = function() { D(cause); };
            return;
        }
        if (!c) {
            var cfg = window.wpcDelayV3Cfg;
            if (wpcScriptQueue || wpcReleaseAfterQueue) wpcReplayCause = wpcQueueCause;
            else if (cause === "gesture" || cause === "timeout" || cause === "load") wpcReplayCause = cause;
            else wpcReplayCause = cfg && (+cfg.carouselStart === 2 || +cfg.widgetStart === 2) ? "load" : null;
        }
        if (!c && wpcScriptQueue) {
            window.wpcScriptQueueReleasedAt = performance.now();
            window.wpcScriptQueueReleaseTrigger = wpcQueueTrigger;
        }
        // Held video sources go back BEFORE the first delayed script is appended, whichever
        // trigger got here (gesture, timer, scroll, wpcStartDelayed): a builder script that sizes
        // or reveals a video from its metadata must never find it empty. webdesign4u 2026-09-24:
        // the Divi 4 hero's source was held for a gesture while the 4 s timer replayed Divi, so
        // desktop kept the grey preload box forever and mobile sized the video from an empty
        // 300x150 box (half-covered hero), and the first video frame came ~6 s late.
        c ? e("Loading already started, ignoring duplicate call") : (O && (clearTimeout(O),
        O = null), c = !0, wpcKeepReplayStart(1), wpcEv.on && (wpcEv.re = 1), window.__wpcParkedSrcReleased = 1, wpcMediaRelease(), window.__wpcParkedSrcQueue && window.__wpcParkedSrcQueue.length && wpcMediaPull(), window.wpcFlushParkedScriptSrcs && window.wpcFlushParkedScriptSrcs(),
        e("Triggered resource loading"), wpcMenusSnapshot(), wpcNoTransitionRelease(), wpcSnapshotElementorInitHandlers(), wpcArmElementorInitCapture(), wpcArmJqueryReadyEventOnInstance(window.jQuery), wpcMarkJqueryReadyHandlersRan(window.jQuery), wpcInstallJqueryReadyTrap(), wpcFlushDomContentLoadedQueue(), wpcRunJqueryReadyAtReplayStart(), async function() {
            if (i) e("Already loading resources, ignoring duplicate call"); else {
                i = !0;
                try {
                    await wpcRegistryBodies();
                    var pendingRegistry = wpcScriptRegistry;
                    if (wpcScriptQueue) {
                        var queue = pendingRegistry.filter(function(x) { return x.attributes && x.attributes["data-wpc-queue"] === "1"; });
                        var held = pendingRegistry.filter(function(x) { return !(x.attributes && x.attributes["data-wpc-queue"] === "1"); });
                        for (var qi = 0; qi < queue.length; qi++) {
                            var qe = queue[qi];
                            if (qe.attributes && "nomodule" in qe.attributes && "noModule" in HTMLScriptElement.prototype) {
                                var qn = E(qe);
                                C(qn.el, qe.id);
                                o++;
                            } else await S(qe);
                        }
                        if (held.length) {
                            if (!wpcReleaseAfterQueue && !wpcRegistryOpen) {
                                await new Promise(function(resume) {
                                    L(function() {
                                        if (wpcRegistryOpen) resume();
                                        else wpcQueueContinue = resume;
                                    });
                                });
                                wpcReplayCause = wpcRegistryCause;
                                wpcReplayRestart();
                            }
                            pendingRegistry = held;
                        } else { L(); return; }
                    }
                    wpcEarlyBusy && await Promise.race([ wpcEarlyBusy, wpcEarlyPause(4e3) ]);
                    wpcAdsOpen && await Promise.race([ wpcAdsOpen, wpcEarlyPause(4e3) ]);
                    if (!wpcScriptQueue) pendingRegistry = wpcScriptRegistry;
                    wpcAdsLate = [];
                    wpcEv.on = 0;
                    var wpcAoMs = window.wpcDelayV3Cfg ? +window.wpcDelayV3Cfg.asyncOrderMs : 0, wpcAoOrd = wpcAoMs > 0 && Array.isArray(pendingRegistry) && pendingRegistry.some((function(x) {
                        return !!(x && x.ao);
                    })) ? pendingRegistry.slice() : null, wpcAoProm = [], wpcAoBudget = null, wpcAoTimer = 0;
                    if (Array.isArray(pendingRegistry) && pendingRegistry.length && pendingRegistry.sort((function(e, t) {
                        var r = !0 === e.defer || e.attributes && e.attributes.defer, n = !0 === t.defer || t.attributes && t.attributes.defer, a = "module" === e.type, o = "module" === t.type, c = r && !e.fo || a, i = n && !t.fo || o;
                        return c && !i ? 1 : !c && i ? -1 : 0;
                    })), window.WPC_STRICT_ORDER) {
                        e("STRICT mode enabled (document.write detected or forced). Loading sequentially.");
                        for (var t = 0; t < pendingRegistry.length; t++) wpcAdsLate.length && await wpcAdsDrain(pendingRegistry[t]), await S(pendingRegistry[t]);
                        return wpcAdsLate.length && await wpcAdsDrain(), L(), void (i = !1);
                    }
                    // Zoned registries replay classic batches one-at-a-time: async=false append
                    // order cannot hold across an origin retry (the failed slot has already been
                    // released when error fires), so ordering must come from the await, not the DOM.
                    // wpcJsDecode, NOT t: a later `var t` loop counter hoists over the decoder here.
                    var wpcZs = !!wpcCdnH && pendingRegistry.some((function(x) {
                        return !!(x && x.src) && wpcJsDecode(x.src, !!x.encoded).indexOf("//" + wpcCdnH) > -1;
                    }));
                    var wpcPoMs = window.wpcDelayV3Cfg ? +window.wpcDelayV3Cfg.providerOrderMs : 0;
                    if (wpcPoMs > 0 && Array.isArray(pendingRegistry) && pendingRegistry.some((function(x) {
                        return !!(x && x.after);
                    }))) {
                        wpcProvKnown = Object.create(null);
                        for (var wpcPk = 0; wpcPk < pendingRegistry.length; wpcPk++) pendingRegistry[wpcPk] && pendingRegistry[wpcPk].id && (wpcProvKnown[pendingRegistry[wpcPk].id] = 1);
                    }
                    for (var r = R(pendingRegistry), n = 0; n < r.asyncFire.length; n++) wpcSidOf && (r.asyncFire[n].__wpcRan = 1), wpcAoOrd && r.asyncFire[n].ao ? wpcAoProm.push({
                        e: r.asyncFire[n],
                        p: wpcProvRun(r.asyncFire[n], wpcPoMs)
                    }) : wpcProvRun(r.asyncFire[n], wpcPoMs);
                    if (wpcAoProm.length) {
                        wpcAoBudget = new Promise((function(q) {
                            wpcAoTimer = setTimeout(q, wpcAoMs);
                        }));
                        Promise.all(wpcAoProm.map((function(x) {
                            return x.p;
                        }))).then((function() {
                            clearTimeout(wpcAoTimer);
                        }));
                    }
                    for (var a = 0; a < r.classicBatches.length; a++) b(r.classicBatches[a].filter((function(e) {
                        return e.src && "module" !== (e.type || "text/javascript");
                    })), "script");
                    b(r.moduleChain, "module");
                    for (var c = 0; c < r.importMaps.length; c++) await S(r.importMaps[c]);
                    for (var l = 0; l < r.classicBatches.length; l++) {
                        await new Promise((function(qq) {
                            (window.requestAnimationFrame || setTimeout)((function() {
                                setTimeout(qq, 0);
                            }));
                        }));
                        wpcJumpReq && await wpcJumpRun();
                        var d = r.classicBatches[l];
                        wpcAdsLate.length && await wpcAdsDrain(d[0]);
                        if (wpcSidOf) {
                            d = d.filter((function(x) {
                                return !x.__wpcJump;
                            }));
                            if (!d.length) continue;
                            d.forEach((function(x) {
                                x.__wpcRan = 1;
                            }));
                        }
                        var wpcAoHold = wpcAoProm.length ? wpcAoHoldFor(d, wpcAoOrd, wpcAoProm) : null;
                        wpcAoHold && wpcAoHold.length && await Promise.race([ Promise.all(wpcAoHold), wpcAoBudget ]);
                        if (wpcZs) {
                            // Only SRC entries need the await (a retry must not reorder them).
                            // Inline entries keep the direct build+land of the normal batch path:
                            // routing them through S() would send each one into the jQuery
                            // capability gate, which polls up to 10s EACH — N inline scripts on a
                            // page whose jQuery is failing would serialize into N x 10s of stall.
                            for (var zq = 0; zq < d.length; zq++) {
                                if (d[zq] && d[zq].src) { await S(d[zq]); }
                                else { var zi = E(d[zq]); C(zi.el, d[zq].id); wpcProvMark(d[zq].id); o++; }
                            }
                            continue;
                        }
                        if (1 !== d.length || d[0].src) {
                            for (var s = [], u = 0; u < d.length; u++) {
                                var p = E(d[u]).el;
                                wpcProvKnown && wpcProvKnown[d[u].id] && function(el, id) {
                                    var fin = function() {
                                        wpcProvMark(id);
                                    };
                                    y.call(el, "load", fin, {
                                        once: !0
                                    }), y.call(el, "error", fin, {
                                        once: !0
                                    });
                                }(p, d[u].id);
                                C(p, d[u].id);
                                if (!(wpcReleaseAfterQueue && p.hasAttribute("data-wpc-embed-held"))) s.push(p);
                            }
                            if (s.length) await new Promise((function(e) {
                                var t = s[s.length - 1], r = !1, n = function() {
                                    r || (r = !0, e());
                                };
                                y.call(t, "load", n, {
                                    once: !0
                                }), y.call(t, "error", n, {
                                    once: !0
                                });
                            }));
                            o += d.length, wpcProvKnown && d.forEach((function(x) {
                                wpcProvMark(x.id);
                            }));
                        } else await S(d[0]);
                    }
                    wpcAdsLate.length && await wpcAdsDrain();
                    for (var f = 0; f < r.moduleChain.length; f++) await S(r.moduleChain[f]);
                    wpcAdsLate.length && await wpcAdsDrain();
                    L();
                } catch (t) {
                    e("Error in resource loading sequence", t);
                } finally {
                    i = !1;
                }
            }
        }());
    }
    var wpcEvDeny = /^(?:load|DOMContentLoaded|readystatechange|pageshow|pagehide|visibilitychange|error|abort|scroll|resize|orientationchange|focus|blur|focusin|focusout|click|dblclick|mouse\w*|pointer\w*|touch\w*|key\w*|wheel|input|change|submit|reset|select|wpc-.*)$/i;
    function wpcEvRecord(el, ev, data, jq, only) {
        try {
            var type = String("string" == typeof ev ? ev : ev && ev.type || "").split(".")[0];
            if (!type || wpcEvDeny.test(type) || "ready" === type && el === document
                || wpcStickyLifecycle && type === "elementor/frontend/init" && el === window) return;
            if (!jq && ev.isTrusted !== !1) return;
            if (wpcEv.log.length >= 40) {
                wpcEarlyRc().cap++;
                return;
            }
            wpcEarlyRc().rec++;
            wpcEv.log.push({
                id: ++wpcEv.n,
                el: el,
                type: type,
                ev: jq ? null : ev,
                data: [].concat(null == data ? [] : data),
                bubbles: jq ? !only : !!ev.bubbles,
                att: el === window || el === document || !!el && 1 === el.nodeType && el.isConnected !== !1,
                jq: !!jq
            });
        } catch (z) {}
    }
    function wpcEvDispatch(el, ev) {
        var res = h.call(el, ev);
        wpcEv.on && wpcEvRecord(el, ev);
        return res;
    }
    function wpcEvKey(el) {
        var id = wpcEvIds.get(el);
        id || wpcEvIds.set(el, id = ++wpcEvSeq);
        return id;
    }
    function wpcEvDeliver(key, tag, rec, call) {
        var seen = wpcEv.seen.get(key);
        seen || wpcEv.seen.set(key, seen = {});
        if (seen[tag + rec.id]) return;
        seen[tag + rec.id] = 1;
        wpcEvPending.push({
            id: rec.id,
            n: ++wpcEvSeq,
            call: call
        });
        wpcEvQueued || (wpcEvQueued = !0, setTimeout(wpcEvFlush, 0));
    }
    function wpcEvFlush() {
        wpcEvQueued = !1;
        var batch = wpcEvPending.sort((function(a, b) {
            return a.id - b.id || a.n - b.n;
        }));
        wpcEvPending = [];
        batch.forEach((function(x) {
            try {
                x.call();
            } catch (z) {
                e("event redelivery error:", z);
            }
        }));
    }
    function wpcEvClone(ev, target, current) {
        var c;
        try {
            c = "detail" in ev ? new CustomEvent(ev.type, {
                detail: ev.detail,
                bubbles: !!ev.bubbles,
                cancelable: !!ev.cancelable
            }) : new Event(ev.type, {
                bubbles: !!ev.bubbles,
                cancelable: !!ev.cancelable
            });
            Object.defineProperty(c, "target", {
                value: target,
                configurable: !0
            });
            Object.defineProperty(c, "currentTarget", {
                value: current,
                configurable: !0
            });
            Object.defineProperty(c, "eventPhase", {
                value: target === current ? 2 : 3,
                configurable: !0
            });
        } catch (z) {
            return ev;
        }
        return c;
    }
    function wpcEvClose() {
        if (!wpcEv.on && !wpcEv.re && !wpcEvUnwrap.length) return;
        wpcEv.on = wpcEv.re = 0;
        wpcEv.closed = 1;
        wpcEv.log.length = 0;
        wpcEv.had = new WeakMap;
        wpcEv.seen = new WeakMap;
        wpcEvUnwrap.forEach((function(u) {
            try {
                u();
            } catch (z) {}
        }));
        wpcEvUnwrap = [];
    }
    function wpcEvOnAdd(el, type, fn) {
        try {
            if (wpcEv.jqAdd) return;
            if (!fn || "object" != typeof fn && "function" != typeof fn) return;
            var mine = wpcEv.had.get(fn), first = !0;
            mine || wpcEv.had.set(fn, mine = []);
            mine.forEach((function(m) {
                m.el === el && m.type === type && (first = !1);
            }));
            first && mine.push({
                el: el,
                type: type
            });
            if (!first || !wpcEv.re || !wpcEv.log.length) return;
            wpcEv.log.forEach((function(rec) {
                if (rec.jq || rec.type !== type) return;
                if (!(rec.el === el || rec.bubbles && (el === window ? rec.att : "function" == typeof el.contains && el.contains(rec.el)))) return;
                wpcEvDeliver(fn, "n" + wpcEvKey(el) + "|", rec, (function() {
                    var evt = wpcEvClone(rec.ev, rec.el, el);
                    "function" == typeof fn ? fn.call(el, evt) : fn.handleEvent && fn.handleEvent(evt);
                }));
            }));
        } catch (z) {}
    }
    function wpcEvJqAdd(jq, elem, types, handler, data, selector) {
        String(types).split(/\s+/).forEach((function(name) {
            var type = name.split(".")[0];
            if (!type) return;
            wpcEv.log.forEach((function(rec) {
                if (rec.type !== type) return;
                var at = elem;
                if (selector) {
                    if (!(rec.bubbles && rec.el !== elem && elem.contains && elem.contains(rec.el))) return;
                    for (at = rec.el; at && at !== elem; at = at.parentNode) {
                        if (1 === at.nodeType && at.matches && at.matches(selector)) break;
                    }
                    if (!at || at === elem) return;
                } else if (!(rec.el === elem || rec.bubbles && rec.el !== elem && elem.contains && elem.contains(rec.el))) return;
                wpcEvDeliver(handler, "j" + (selector || "") + "|" + wpcEvKey(elem) + "|", rec, (function() {
                    var evt;
                    try {
                        evt = jq.Event ? jq.Event(rec.jq ? type : wpcEvClone(rec.ev, rec.el, at)) : {
                            type: type
                        };
                    } catch (z) {
                        evt = {
                            type: type
                        };
                    }
                    evt.target = rec.el;
                    evt.currentTarget = at;
                    evt.data = data;
                    handler.apply(at, [ evt ].concat(rec.data));
                }));
            }));
        }));
    }
    function wpcEvArmJq(jq) {
        try {
            var ev = jq && jq.event;
            if (wpcEv.closed || !ev || ev.__wpcEv || "function" != typeof ev.trigger || "function" != typeof ev.add) return;
            ev.__wpcEv = 1;
            var trig = ev.trigger, add = ev.add, wrapTrig, wrapAdd, wrapReady;
            ev.trigger = wrapTrig = function(event, data, elem, only) {
                wpcEv.on && wpcEvRecord(elem || document, event, data, !0, only);
                return trig.apply(this, arguments);
            };
            ev.add = wrapAdd = function(elem, types, handler, data, selector) {
                wpcEarlyLearn && wpcEarlyLearn.push(wpcEarlyFrames(2));
                wpcEv.jqAdd++;
                try {
                    var res = add.apply(this, arguments);
                } finally {
                    wpcEv.jqAdd--;
                }
                wpcEarlyStep && wpcEarlyNote("jquery");
                !wpcEarlyLearn && wpcEarlyLane && wpcEarlyBoundJq.length < 60 && /(^|\s)click(?=\.|\s|$)/.test(String(types)) && (wpcEarlyPlumb || wpcEarlyLearnJq(jq), wpcEarlyLaneBinds()) && wpcEarlyBoundJq.push([ elem, "string" == typeof selector ? selector : "" ]);
                wpcEv.re && wpcEv.log.length && "function" == typeof handler && wpcEvJqAdd(jq, elem, types, handler, data, selector);
                return res;
            };
            var ready = jq.fn && jq.fn.ready;
            if ("function" == typeof ready) {
                jq.fn.ready = wrapReady = function() {
                    wpcEarlyStep && wpcEarlyNote("ready");
                    return ready.apply(this, arguments);
                };
            }
            wpcEvUnwrap.push((function() {
                ev.trigger === wrapTrig && (ev.trigger = trig);
                ev.add === wrapAdd && (ev.add = add);
                wrapReady && jq.fn.ready === wrapReady && (jq.fn.ready = ready);
                delete ev.__wpcEv;
            }));
        } catch (z) {}
    }
    var wpcEarlyBusy = null, wpcEarlyMenuLane = null, wpcEarlyFlight = {};
    var wpcStickyIds = [], wpcStickyBatch = null, wpcStickyLifecycle = null;
    var wpcEarlyStep = null, wpcEarlySteps = [], wpcEarlyOrig = null, wpcAdsList = null, wpcAdsOpen = null, wpcAdsLate = null, wpcEarlyWatched = [], wpcEntryOf = null, wpcAdsSettled = [], wpcAdsTimerOwner = null, wpcAdsLateWired = 0, wpcAdsLateReady = [], wpcAdsFired = {}, wpcAdsDeliver = 0;
    wpcAdsWatch();
    var wpcEarlyBoundEls = "function" == typeof WeakSet ? new WeakSet : null, wpcEarlyBoundJq = [], wpcEarlyLane = null, wpcEarlyPlumb = null, wpcEarlyLearn = null;
    function wpcEarlyFrames(skip) {
        var out = [], lim = Error.stackTraceLimit, raised = "number" == typeof lim;
        try {
            raised && (Error.stackTraceLimit = 60);
            var lines = String(new Error().stack).split("\n");
            for (var i = 0, m; i < lines.length; i++) (m = /([^\s()@]+:\d+:\d+)\)?\s*$/.exec(lines[i])) && out.push(m[1]);
        } catch (z) {} finally {
            if (raised) try { Error.stackTraceLimit = lim; } catch (z) {}
        }
        return out.slice(skip);
    }
    function wpcEarlyPath(url) {
        try {
            return new URL(url, location.href).pathname;
        } catch (z) {
            return url;
        }
    }
    function wpcEarlyLaneAdd(entry) {
        var ids = [], tag = "";
        if (entry.src) {
            ids.push(wpcEarlyPath(wpcJsDecode(entry.src, !!entry.encoded)));
        } else {
            tag = "wpc-early-" + String(entry.id || "").replace(/[^\w-]/g, "_") + ".js";
            ids.push(tag, wpcEarlyPath(tag));
        }
        wpcEarlyLane = (wpcEarlyLane || []).concat(ids);
        return tag;
    }
    function wpcEarlyIsLane(pos) {
        var url = pos.replace(/:\d+:\d+$/, "");
        return wpcEarlyLane.indexOf(url) !== -1 || wpcEarlyLane.indexOf(wpcEarlyPath(url)) !== -1;
    }
    function wpcEarlyLaneBinds() {
        var fr = wpcEarlyFrames(3), i = 0;
        while (i < fr.length && wpcEarlyPlumb && wpcEarlyPlumb[fr[i]] === 1) i++;
        return i < fr.length && wpcEarlyIsLane(fr[i]);
    }
    function wpcEarlyLearnJq(jq) {
        var plumb = {}, el = document.createElement("i"), noop = function() {}, tail = 0, forms = [ function(o) {
            tail = wpcEarlyFrames(1).length, o.on("wpcprobe", noop);
        }, function(o) {
            tail = wpcEarlyFrames(1).length, o.on("wpcprobe", "i", noop);
        }, function(o) {
            tail = wpcEarlyFrames(1).length, o.on({
                wpcprobe: noop
            });
        }, function(o) {
            tail = wpcEarlyFrames(1).length, o.one("wpcprobe", noop);
        }, function(o) {
            tail = wpcEarlyFrames(1).length, o.bind("wpcprobe", noop);
        }, function(o) {
            tail = wpcEarlyFrames(1).length, o.delegate("i", "wpcprobe", noop);
        }, function(o) {
            tail = wpcEarlyFrames(1).length, o.click(noop);
        } ];
        wpcEarlyPlumb = plumb;
        forms.forEach((function(form) {
            wpcEarlyLearn = [];
            try {
                form(jq(el));
            } catch (z) {}
            var got = wpcEarlyLearn;
            wpcEarlyLearn = null;
            got.forEach((function(fr) {
                fr.slice(0, fr.length - tail).forEach((function(pos) {
                    plumb[pos] = 1;
                }));
            }));
        }));
        try {
            jq(el).off();
        } catch (z) {}
    }
    function wpcEarlyRc() {
        return window.wpcEarlyReceipt = window.wpcEarlyReceipt || {
            ran: 0,
            back: 0,
            kept: 0,
            rec: 0,
            cap: 0
        };
    }
    function wpcEarlyBind(el, entry) {
        if ("function" != typeof WeakMap) return;
        wpcEntryOf = wpcEntryOf || new WeakMap;
        wpcEntryOf.set(el, entry);
        wpcEntryOf.set(entry, el);
    }
    function wpcEarlyOwn() {
        try {
            var cs = document.currentScript;
            return cs && wpcEntryOf && wpcEntryOf.get(cs) || null;
        } catch (z) {
            return null;
        }
    }
    function wpcAdsBy() {
        var own = wpcAdsList && (wpcEarlyOwn() || wpcAdsTimerOwner);
        return own && wpcAdsList.indexOf(own) !== -1 ? own : void 0;
    }
    function wpcAdsLateOn() {
        var cfg = window.wpcDelayV3Cfg;
        return !(cfg && cfg.adsLateOff);
    }
    function wpcAdsLateOwn(type, target) {
        var own = !c && wpcAdsLateOn() && wpcAdsBy();
        if (!own || wpcAdsSettled.indexOf(own) === -1) return void 0;
        return ("pageshow" === type || "load" === type ? target === window : "readystatechange" === type ? target === document : "DOMContentLoaded" === type && (target === window || target === document)) ? own : void 0;
    }
    function wpcAdsLateKick(own) {
        setTimeout((function() {
            wpcEarlyFlush(wpcAdsMark(own), c && wpcAdsLateReady.length ? 1 : 0, wpcAdsLateReady);
        }), 0);
    }
    function wpcAdsHasFired(type) {
        if (wpcAdsFired[type]) return !0;
        try {
            var nav = performance.getEntriesByType("navigation")[0];
            return !!nav && ("readystatechange" === type ? nav.domComplete > 0 : nav.loadEventEnd > 0);
        } catch (z) {
            return !1;
        }
    }
    function wpcAdsWatch() {
        var cfg = window.wpcDelayV3Cfg;
        if (!cfg || !cfg.adsAfterLcp || cfg.adsLateOff) return;
        [ [ window, "load" ], [ window, "pageshow" ], [ document, "readystatechange" ] ].forEach((function(w) {
            y.call(w[0], w[1], (function() {
                "readystatechange" === w[1] && "complete" !== wpcRealRS() || (wpcAdsFired[w[1]] = 1);
            }));
        }));
    }
    function wpcAdsProp(target, name, type) {
        var base = wpcDomDescriptor(target, name), parked = null, stand = null;
        if (!base || "function" != typeof base.get || "function" != typeof base.set) return;
        try {
            Object.defineProperty(target, name, {
                configurable: !0,
                enumerable: base.enumerable,
                get: function() {
                    var v = parked && parked.fn || base.get.call(this);
                    if ("function" != typeof v || !wpcAdsHasFired(type) || !wpcAdsBy()) return v;
                    if (parked && !parked.ran && parked.fn === v) return v;
                    stand && stand[0] === v || (stand = [ v, function() {
                        if (!wpcAdsDeliver) return v.apply(this, arguments);
                    } ]);
                    return stand[1];
                },
                set: function(fn) {
                    var own = !c && wpcAdsLateOn() && wpcAdsBy();
                    parked && !parked.ran && (parked.fn = null);
                    parked = null;
                    if (!own || "function" != typeof fn || !wpcAdsHasFired(type)) return base.set.call(this, fn);
                    var q = parked = {
                        target: target,
                        by: own,
                        fn: fn,
                        ran: 0,
                        listener: function(ev) {
                            q.ran = 1;
                            wpcAdsDeliver++;
                            try {
                                "function" == typeof q.fn && q.fn.call(target, ev);
                            } finally {
                                wpcAdsDeliver--;
                            }
                        }
                    };
                    base.set.call(this, function() {
                        if (q.ran && "function" == typeof q.fn && (!c || window.wpcScriptsLoadedAt)) return q.fn.apply(this, arguments);
                    });
                    p[type].push(q);
                    wpcAdsSettled.indexOf(own) !== -1 && wpcAdsLateKick(own);
                }
            });
        } catch (z) {}
    }
    function wpcAdsLateWire() {
        if (wpcAdsLateWired || !wpcAdsLateOn()) return;
        wpcAdsLateWired = 1;
        [ "setTimeout", "setInterval" ].forEach((function(name) {
            var orig = window[name];
            if ("function" != typeof orig) return;
            window[name] = function(fn) {
                if ("function" != typeof fn) return orig.apply(this, arguments);
                var own = wpcAdsBy(), args = Array.prototype.slice.call(arguments);
                own && (args[0] = function() {
                    var prev = wpcAdsTimerOwner;
                    wpcAdsTimerOwner = own;
                    try {
                        return fn.apply(this, arguments);
                    } finally {
                        wpcAdsTimerOwner = prev;
                    }
                });
                return orig.apply(this, args);
            };
        }));
        wpcAdsProp(window, "onload", "load");
        wpcAdsProp(document, "onreadystatechange", "readystatechange");
        wpcAdsProp(window, "onpageshow", "pageshow");
    }
    function wpcEarlyNote(kind) {
        var st = wpcEarlyStep;
        if (!st || st.added || wpcEarlyLearn) return;
        try {
            var own = wpcEarlyOwn();
            (own ? own === st.entry : st.file && String(new Error().stack).toLowerCase().indexOf(st.file) !== -1) && (st.added = kind);
        } catch (z) {}
    }
    function wpcEarlyUrl(entry) {
        var el = wpcEntryOf && wpcEntryOf.get(entry);
        return el && el.src ? String(el.src).split(/[?#]/)[0] : "";
    }
    function wpcEarlyOther(step, name, file) {
        for (var i = 0; i < wpcEarlySteps.length; i++) {
            var o = wpcEarlySteps[i];
            if (o !== step && (o.url && o.url === name && step.url !== name || o.tag && o.tag === file && step.tag !== file)) return !0;
        }
        return !1;
    }
    function wpcEarlyEnd(step) {
        var at = wpcEarlySteps.indexOf(step);
        at !== -1 && wpcEarlySteps.splice(at, 1);
    }
    function wpcAdsFit(list) {
        var jq = window.jQuery, brings = !!(jq && jq.fn && jq.fn.on);
        for (var i = 0; i < list.length; i++) {
            if (list[i].src) {
                brings = brings || /\/jquery(?:\.min)?\.js(?:[?#]|$)/i.test(wpcJsDecode(list[i].src, !!list[i].encoded));
            } else if (!brings && wpcJqUses(wpcJsDecode(list[i].content || "", !!list[i].encoded))) {
                return !1;
            }
        }
        return !0;
    }
    function wpcAdsTypes() {
        return wpcAdsLateOn() ? [ "DOMContentLoaded", "readystatechange", "load", "pageshow" ] : [ "DOMContentLoaded", "readystatechange", "load" ];
    }
    function wpcAdsMark(entry) {
        var mark = {};
        wpcAdsTypes().forEach((function(type) {
            mark[type] = p[type].filter((function(q) {
                return q.by !== entry;
            }));
        }));
        return mark;
    }
    function wpcEarlyWatch(on) {
        if (!on) {
            wpcEarlyWatched.forEach((function(w) {
                w[0][w[1]] === w[3] && (w[0][w[1]] = w[2]);
            }));
            wpcEarlyWatched = [];
            return;
        }
        if (wpcEarlyWatched.length) return;
        [ [ window, "setTimeout" ], [ window, "setInterval" ], [ window, "requestAnimationFrame" ], [ window, "requestIdleCallback" ], [ window.MutationObserver && MutationObserver.prototype, "observe" ], [ window.IntersectionObserver && IntersectionObserver.prototype, "observe" ], [ window.ResizeObserver && ResizeObserver.prototype, "observe" ] ].forEach((function(t) {
            var host = t[0], name = t[1], orig = host && host[name];
            if ("function" != typeof orig) return;
            var wrap = function() {
                wpcEarlyNote(name);
                return orig.apply(this, arguments);
            };
            host[name] = wrap;
            wpcEarlyWatched.push([ host, name, orig, wrap ]);
        }));
    }
    function wpcEarlyMark() {
        return {
            DOMContentLoaded: p.DOMContentLoaded.slice(),
            readystatechange: p.readystatechange.slice(),
            load: p.load.slice()
        };
    }
    function wpcEarlyOwnHandle(q, type) {
        try {
            var jq = window.jQuery;
            if (!jq) return !1;
            if ("function" != typeof jq._data) return "load" === type && (q.target === window || q.target === document);
            return "function" == typeof q.listener && [ jq._data(window, "handle"), jq._data(document, "handle") ].indexOf(q.listener) !== -1;
        } catch (z) {
            return !1;
        }
    }
    function wpcEarlyLoaded() {
        try {
            var nav = performance.getEntriesByType("navigation")[0];
            if (nav) return nav.loadEventEnd > 0;
        } catch (z) {}
        return wpcRealRS() === "complete";
    }
    function wpcEarlyCall(x) {
        try {
            if ("ready" === x[0]) {
                wpcKeepInvoke(x[1][1], undefined, [ x[1][0] ]);
            } else if ("load" === x[0]) {
                wpcFireLoad(x[1]);
            } else if ("function" == typeof x[1].listener) {
                x[1].listener.call(x[1].target, new Event(x[0]));
            } else if (x[1].listener && "function" == typeof x[1].listener.handleEvent) {
                x[1].listener.handleEvent(new Event(x[0]));
            }
        } catch (z) {
            e("early listener deferred to replay end:", z);
            "ready" === x[0] ? m.push(x[1][1]) : p[x[0]].push(x[1]);
        }
    }
    function wpcEarlyFlush(mark, jump, ready, types) {
        if (c && !jump) {
            ready && ready.splice(0).forEach((function(r) {
                wpcEarlyCall([ "ready", r ]);
            }));
            return;
        }
        var due = [], later = [];
        (types || (ready ? wpcAdsTypes() : [ "DOMContentLoaded", "readystatechange", "load" ])).forEach((function(type) {
            var keep = [];
            "load" === type && ready && ready.splice(0).forEach((function(r) {
                due.push([ "ready", r ]);
            }));
            p[type].forEach((function(q) {
                mark[type].indexOf(q) === -1 && (ready || !q.by) && !("load" === type && "held" in q) && !wpcEarlyOwnHandle(q, type) ? ("load" === type && !wpcEarlyLoaded() ? later : due).push([ type, q ]) : keep.push(q);
            }));
            p[type] = keep;
        }));
        due.forEach(wpcEarlyCall);
        later.length && y.call(window, "load", (function() {
            setTimeout((function() {
                later.forEach(wpcEarlyCall);
            }), 0);
        }), {
            once: !0
        });
    }
    function wpcEarlyPause(ms) {
        return new Promise((function(done) {
            setTimeout(done, ms);
        }));
    }
    function wpcEarlyFile(entry) {
        try {
            return new URL(wpcJsDecode(entry.src, !!entry.encoded), location.href).pathname.split("/").pop().toLowerCase();
        } catch (z) {
            return "";
        }
    }
    function wpcEarlyBack(orig, entry) {
        var reg = window.wpcScriptRegistry;
        if (!Array.isArray(reg) || reg.indexOf(entry) !== -1) return;
        wpcAdsList && wpcEarlyOrig && wpcEarlyOrig.indexOf(entry) !== -1 && (orig = wpcEarlyOrig);
        for (var oi = orig.indexOf(entry), at = 0, i = 0; i < reg.length; i++) orig.indexOf(reg[i]) < oi && at++;
        reg.splice(at, 0, entry);
    }
    async function wpcAdsDrain(before) {
        for (;wpcAdsLate.length && (!before || wpcEarlyOrig.indexOf(wpcAdsLate[0]) < wpcEarlyOrig.indexOf(before)); ) await S(wpcAdsLate.shift());
    }
    function wpcAdsHand(entry) {
        wpcAdsLate.push(entry);
        i || wpcAdsDrain();
    }
    function wpcEarlyReadyHold(queue, entry) {
        var jq = window.jQuery, fn = jq && jq.fn, ready = fn && fn.ready, off = 0;
        if ("function" != typeof ready) return function() {};
        var hold = function(t) {
            if ("function" != typeof t || wpcAdsBy() !== entry) return ready.apply(this, arguments);
            if (off) {
                if (c || !wpcAdsLateOn() || wpcAdsSettled.indexOf(entry) === -1) return ready.apply(this, arguments);
                wpcAdsLateReady.push([ jq, t ]);
                wpcAdsLateKick(entry);
                return this;
            }
            queue.push([ jq, t ]);
            return this;
        };
        fn.ready = hold;
        return function() {
            off = 1;
            wpcAdsLateOn() || fn.ready !== hold || (fn.ready = ready);
        };
    }
    function wpcStickyNoteReady(batch, jq) {
        wpcEarlyNote("ready");
        if (batch.instances.indexOf(jq) === -1) batch.instances.push(jq);
    }
    function wpcStickyReleaseReady(batch) {
        var jq = window.jQuery, queue = batch.ready;
        if (jq && jq.fn && typeof jq.fn.ready === "function" && batch.instances.indexOf(jq) === -1) batch.instances.push(jq);
        batch.ready = null;
        queue.forEach(function(register) { register(); });
        return Promise.race([ Promise.all(batch.instances.map(function(instance) {
            return new Promise(function(done) {
                instance(document).ready(function() { done(); });
            });
        })), wpcEarlyPause(1e4) ]);
    }
    function wpcStickyJqueryEvent(jq, type, onAdd, canRun) {
        var special = jq.event.special[type] || (jq.event.special[type] = {});
        var add = special.add, handle = special.handle;
        special.add = function(record) {
            if (add) add.apply(this, arguments);
            if (this === window) onAdd(record);
        };
        special.handle = function(event) {
            var record = event.handleObj;
            if (this === window && record.wpcStickyOwned) {
                if (record.wpcStickyRan || canRun && !canRun(record)) return;
                record.wpcStickyRan = true;
            }
            return (handle || record.handler).apply(this, arguments);
        };
    }
    function wpcStickyFireJquery(jq, type, record) {
        var events = jq._data(window, "events"), list = events && events[type];
        if (!list || list.indexOf(record) === -1 || record.wpcStickyRan) return;
        var event = jq.Event(type, {
            target: window, currentTarget: window, delegateTarget: window, handleObj: record, data: record.data
        });
        jq.event.special[type].handle.call(window, event);
    }
    function wpcArmStickyInit(jq) {
        if (!jq || !jq._data || !jq.event || !jq.event.special || jq.wpcStickyInitOwned || wpcElementorHealingDisabled()) return;
        jq.wpcStickyInitOwned = true;
        var type = "elementor/frontend/init", events = jq._data(window, "events");
        var ran = window.wpcElementorInitHandlersRan || [], maybe = window.wpcElementorInitHandlersMaybeMissed || [];
        (events && events[type] || []).forEach(function(record) {
            record.wpcStickyOwned = true;
            record.wpcStickyRan = ran.indexOf(record.handler) !== -1;
            record.wpcStickyMaybeMissed = maybe.indexOf(record.handler) !== -1;
        });
        wpcStickyJqueryEvent(jq, type, function(record) {
            record.wpcStickyOwned = true;
            if (wpcStickyLifecycle.ready && wpcStickyBootHeal && (!c || s)) {
                Promise.resolve().then(function() { wpcStickyBootHeal(true); });
            }
        });
    }
    function wpcStickyFlushLoad() {
        var lifecycle = wpcStickyLifecycle;
        if (lifecycle.ready && lifecycle.loaded) lifecycle.loads.splice(0).forEach(wpcFireLoad);
    }
    function wpcStickyQueueLoad(entry) {
        var listener = entry.listener;
        entry.listener = function(event) {
            if (entry.removed || entry.ran || entry.signal && entry.signal.aborted) return;
            entry.ran = true;
            if (entry.once) wpcStickyDropLoad(entry);
            if (typeof listener === "function") return listener.call(this, event);
            if (listener && typeof listener.handleEvent === "function") return listener.handleEvent(event);
        };
        if (c && !s) {
            p.load.push(entry);
            return;
        }
        var lifecycle = wpcStickyLifecycle;
        lifecycle.loads.push(entry);
        if (lifecycle.ready && lifecycle.loaded && !lifecycle.loadQueued) {
            lifecycle.loadQueued = true;
            Promise.resolve().then(function() {
                lifecycle.loadQueued = false;
                wpcStickyFlushLoad();
            });
        }
    }
    function wpcStickyDropLoad(entry) {
        entry.removed = true;
        var list = wpcStickyLifecycle.listeners, index = list.indexOf(entry);
        if (index !== -1) list.splice(index, 1);
    }
    function wpcStickyAddEventListener(type, listener, options) {
        if (type !== "load" || this !== window) return y.apply(this, arguments);
        var lifecycle = wpcStickyLifecycle;
        if (wpcStickyJqs.some(function(jq) { return jq._data(window, "handle") === listener; })) {
            return y.apply(this, arguments);
        }
        var cap = wpcImgCap(options), signal = options && options.signal;
        if (!listener || signal && signal.aborted || lifecycle.listeners.some(function(record) {
            return record.original === listener && record.cap === cap && !(record.signal && record.signal.aborted);
        })) return;
        var record = { target: window, original: listener, listener: listener, cap: cap, signal: signal, once: options && options.once };
        wpcEarlyNote("listener");
        lifecycle.listeners.push(record);
        wpcStickyQueueLoad(record);
    }
    function wpcStickyRemoveEventListener(type, listener, options) {
        if (type === "load" && this === window) {
            var cap = wpcImgCap(options);
            wpcStickyLifecycle.listeners.slice().forEach(function(record) {
                if (record.original === listener && record.cap === cap) wpcStickyDropLoad(record);
            });
            p.load = p.load.filter(function(record) {
                return record.target !== window || record.listener !== listener || wpcImgCap(record.options) !== cap;
            });
        }
        return f.apply(this, arguments);
    }
    var wpcStickyJqs = [];
    function wpcArmStickyLoad(jq) {
        if (!jq || !jq._data || !jq.event || !jq.event.special || wpcStickyJqs.indexOf(jq) !== -1) return;
        wpcStickyJqs.push(jq);
        wpcStickyJqueryEvent(jq, "load", function(record) {
            var lifecycle = wpcStickyLifecycle, replay = c && !s;
            if (!lifecycle && (!replay || wpcScriptQueue)) return;
            record.wpcStickyOwned = true;
            record.wpcStickyReplayLoad = replay;
            wpcStickyQueueLoad({ target: window, listener: function() { wpcStickyFireJquery(jq, "load", record); } });
        }, function(record) {
            var lifecycle = wpcStickyLifecycle;
            return lifecycle ? lifecycle.ready && (record.wpcStickyReplayLoad ? s : lifecycle.loaded) : s;
        });
    }
    function wpcArmStickyLifecycle() {
        var lifecycle = wpcStickyLifecycle = { ready: false, loaded: wpcEarlyLoaded(), loads: [], listeners: [] };
        if (!lifecycle.loaded) y.call(window, "load", function() {
            lifecycle.loaded = true;
            wpcStickyFlushLoad();
        }, { once: true });
        if (!wpcScriptQueue) wpcQueueProperty(window, "onload", "load");
        wpcOnJqueryArrival("stickyInit", wpcArmStickyInit);
        if (wpcCountersReplayOff) wpcOnJqueryArrival("stickyLoad", wpcArmStickyLoad);
    }
    var wpcCountersReplayOff = !!(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.countersLoadReplayOff === 1);
    if (!wpcCountersReplayOff) wpcOnJqueryArrival("stickyLoad", wpcArmStickyLoad);
    function wpcStickyNativeDcl() {
        var dcl = wpcRealRS() === "complete";
        try {
            var nav = performance.getEntriesByType("navigation")[0];
            dcl = dcl || !!(nav && nav.domContentLoadedEventStart > 0)
                || !!(performance.timing && performance.timing.domContentLoadedEventStart > 0);
        } catch (z) {}
        if (dcl) return;
        return new Promise(function(done) {
            var ready = function() {
                f.call(document, "DOMContentLoaded", ready);
                f.call(window, "load", ready);
                done();
            };
            y.call(document, "DOMContentLoaded", ready);
            y.call(window, "load", ready);
        });
    }
    async function wpcStickyFinish() {
        var batch = wpcStickyBatch;
        try {
            await wpcStickyNativeDcl();
            wpcEarlyFlush(batch.mark, false, null, [ "DOMContentLoaded", "readystatechange" ]);
            await wpcStickyReleaseReady(batch);
            wpcStickyLifecycle.ready = true;
            if (wpcStickyBootHeal) wpcStickyBootHeal(true);
            wpcStickyFlushLoad();
            wpcEarlyFlush(batch.mark, false, null, [ "load" ]);
        } finally {
            wpcStickyBatch = null;
            if (batch.replay) D(batch.cause);
        }
    }
    async function wpcEarlyRun(ids, ads) {
        await wpcRegistryBodies();
        var reg = window.wpcScriptRegistry, list = [];
        if (!Array.isArray(reg)) return;
        var sticky = !ads && wpcStickyIds.length && ids.some(function(id) { return wpcStickyIds.indexOf(id) !== -1; });
        if (sticky) {
            ids = reg.filter(function(entry) {
                return entry && (ids.indexOf(entry.id) !== -1 || wpcStickyIds.indexOf(entry.id) !== -1);
            }).map(function(entry) { return entry.id; });
        }
        for (var i = 0; i < ids.length; i++) {
            var hit = null;
            for (var j = 0; j < reg.length; j++) {
                if (reg[j] && reg[j].id === ids[i]) {
                    hit = reg[j];
                    break;
                }
            }
            if (!hit || hit.ext || hit.io) return;
            list.push(hit);
        }
        if (ads) {
            list.sort((function(a, b) {
                return reg.indexOf(a) - reg.indexOf(b);
            }));
            if (!wpcAdsFit(list)) return;
            wpcAdsList = list;
        }
        var lastSticky = -1;
        if (sticky) for (var si = 0; si < list.length; si++) {
            if (wpcStickyIds.indexOf(list[si].id) !== -1) lastSticky = si;
        }
        wpcEarlyOrig = wpcEarlyOrig || reg.slice();
        var orig = reg.slice(), step = null, shut = null, onErr = function(ev) {
            try {
                if (!step) return;
                var t = ev && ev.target;
                if (t && t !== window && "SCRIPT" === t.tagName) {
                    var batchId = t.getAttribute("data-wpc-sticky-batch");
                    if (batchId !== null && batchId !== String(step.entry.id)) return;
                    t.getAttribute("data-wpc-early") && (!wpcEntryOf || wpcEntryOf.get(t) === step.entry) && (t.getAttribute("data-wpc-fb") || !wpcOriginOf(t.src)) && (step.threw = step.failed = 1);
                    return;
                }
                if (!ev || "string" != typeof ev.message) return;
                var name = String(ev.filename || "").split(/[?#]/)[0], file = name.split("/").pop().toLowerCase();
                (step.inline ? step.live : file && file === step.file) && !wpcEarlyOther(step, name, file) && (step.threw = 1);
            } catch (z) {}
        };
        wpcEv.on = 1;
        y.call(window, "error", onErr, !0);
        ads && wpcAdsLateWire();
        try {
            for (var k = 0; k < list.length; k++) {
                if (c) return;
                var cur = window.wpcScriptRegistry, at = Array.isArray(cur) ? cur.indexOf(list[k]) : -1;
                if (at < 0) continue;
                cur.splice(at, 1);
                var mark = ads ? null : wpcEarlyMark(), pending, readyQ = ads ? [] : null, readyDrop = null;
                var stickyStep = sticky && wpcStickyIds.indexOf(list[k].id) !== -1;
                if (stickyStep) {
                    if (!wpcStickyBatch) {
                        wpcStickyBatch = { mark: mark, entry: null, ready: [], instances: [], replay: false };
                        if (!wpcStickyLifecycle) wpcArmStickyLifecycle();
                        wpcInstallJqueryReadyTrap();
                    }
                    wpcStickyBatch.entry = list[k];
                }
                step = {
                    inline: !list[k].src,
                    live: !0,
                    file: wpcEarlyFile(list[k]),
                    tag: list[k].src ? "" : "wpc-early-" + String(list[k].id || "").replace(/[^\w-]/g, "_").toLowerCase() + ".js",
                    url: "",
                    threw: 0,
                    failed: 0,
                    added: "",
                    entry: list[k]
                };
                wpcEarlySteps.push(step);
                if (ads) {
                    readyDrop = wpcEarlyReadyHold(readyQ, list[k]);
                    ads.indexOf(list[k].id) === -1 && (wpcAdsOpen = new Promise((function(done) {
                        shut = done;
                    })));
                } else {
                    wpcEarlyStep = step;
                    wpcEarlyWatch(!0);
                }
                wpcEarlyRc().ran++;
                wpcEarlyFlight[list[k].id] = 1;
                window.__wpcEarlyBuild = list[k].src ? 1 : 0;
                try {
                    pending = S(list[k], !0);
                } finally {
                    window.__wpcEarlyBuild = 0;
                }
                step.url = wpcEarlyUrl(list[k]);
                if (ads && wpcAdsLateOn()) {
                    var wpcAdsStall = await Promise.race([ pending.then((function() {
                        return 0;
                    })), wpcEarlyPause(3e4).then((function() {
                        return 1;
                    })) ]);
                    wpcAdsStall && e("ads: no answer from", list[k].id, "in 30000 ms, the slice goes on");
                } else await pending;
                step.live = !1;
                await wpcEarlyPause(20);
                wpcEarlyEnd(step);
                delete wpcEarlyFlight[list[k].id];
                if (ads) {
                    readyDrop();
                    if (step.failed || step.threw && ads.indexOf(list[k].id) === -1) {
                        mark = wpcAdsMark(list[k]);
                        for (var type in mark) p[type] = mark[type];
                        readyQ.length = 0;
                        wpcEarlyRc().back++;
                        wpcAdsLate ? wpcAdsHand(list[k]) : wpcEarlyBack(orig, list[k]);
                        return;
                    }
                    step.threw && wpcEarlyRc().kept++;
                    mark = wpcAdsMark(list[k]);
                } else {
                    wpcEarlyWatch(!1);
                    wpcEarlyStep = null;
                    if (step.threw && !(stickyStep && step.failed)) {
                        step.added ? wpcEarlyRc().kept++ : (wpcEarlyRc().back++, wpcEarlyBack(orig, list[k]));
                        if (k < lastSticky) continue;
                        return;
                    }
                }
                if (k === lastSticky) await wpcStickyFinish();
                else if (ads || !wpcStickyBatch) wpcEarlyFlush(mark, 0, readyQ);
                ads && wpcAdsSettled.push(list[k]);
                shut && (shut(), shut = wpcAdsOpen = null);
            }
            return list.length;
        } finally {
            f.call(window, "error", onErr, !0);
            step && wpcEarlyEnd(step);
            for (var fl = 0; fl < list.length; fl++) delete wpcEarlyFlight[list[fl].id];
            shut && (shut(), shut = wpcAdsOpen = null);
            if (ads) {
                readyDrop && readyDrop();
                readyQ && readyQ.splice(0).forEach((function(r) {
                    wpcEarlyCall([ "ready", r ]);
                }));
            } else {
                wpcEarlyWatch(!1);
                wpcEarlyStep = null;
            }
            step = null;
            if (sticky && wpcStickyBatch) await wpcStickyFinish();
        }
    }
    function wpcEarlyTapEntry(target) {
        var map = window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.menuEarlySel, reg = window.wpcScriptRegistry;
        if (!map || "object" != typeof map || !Array.isArray(reg) || !target || "function" != typeof target.closest) return null;
        for (var sel in map) {
            if (!Object.prototype.hasOwnProperty.call(map, sel) || !map[sel] || !Array.isArray(map[sel].i) || !map[sel].i.length) continue;
            if (map[sel].k === "sticky") continue;
            try {
                if (!target.closest(sel)) continue;
            } catch (z) {
                continue;
            }
            var left = map[sel].i.filter((function(id) {
                return reg.some((function(r) {
                    return r && r.id === id;
                }));
            }));
            var fly = wpcNativeHold() && map[sel].i.some((function(id) {
                return wpcEarlyFlight[id];
            }));
            return {
                kind: map[sel].k,
                ran: !left.length && wpcEarlyRc().ran > 0 && !fly,
                fly: fly,
                left: left
            };
        }
        return null;
    }
    function wpcEarlyBoundTap(target) {
        var ctl = null;
        try {
            ctl = target.closest("a,button,[role=button]");
        } catch (z) {}
        if (wpcEarlyBoundEls && (wpcEarlyBoundEls.has(target) || ctl && wpcEarlyBoundEls.has(ctl))) return !0;
        for (var i = 0; i < wpcEarlyBoundJq.length; i++) {
            var elem = wpcEarlyBoundJq[i][0], sel = wpcEarlyBoundJq[i][1];
            if (!elem) continue;
            try {
                if (!sel) {
                    if (elem === target || ctl && elem === ctl) return !0;
                } else {
                    var hit = target.closest(sel);
                    if (hit && elem.contains && elem.contains(hit)) return !0;
                }
            } catch (z) {}
        }
        return !1;
    }
    function wpcEarlyAnswered(target) {
        var hit = wpcEarlyTapEntry(target);
        return !!hit && hit.ran && !wpcBindWait(target) || !!target && "function" == typeof target.closest && (wpcEarlyBoundTap(target) || wpcNativeHold() && wpcKeptBinderTap(target));
    }
    function wpcBindWait(target) {
        return "function" == typeof window.wpcBindNamed && !!window.wpcBindNamed(target) && !wpcEarlyBoundTap(target);
    }
    function wpcNativeHold() {
        var cfg = window.wpcDelayV3Cfg;
        return !!cfg && 1 === +cfg.menuNativeHold;
    }
    var wpcTapInteractive = 'button,a,[role="button"],[aria-expanded],[aria-controls]';
    var wpcTapWord = /(?:^|[\s_-])(?:toggle|toggler|hamburger|burger|navicon|mobile[-_]?(?:nav|menu)|menu[-_]?(?:bar|btn|button|trigger|icon|open|opener))(?:$|[\s_-])/i, wpcTapList = 'ul,ol,li,nav,[role="menu"],[role="menubar"]';
    function wpcTapControl(target) {
        var node = target;
        try {
            var control = target.closest(wpcTapInteractive);
            if (control) return control;
            for (; node && 1 === node.nodeType; node = node.parentElement) if (wpcTapWord.test((node.getAttribute("class") || "") + " " + (node.id || ""))) return node;
        } catch (z) {}
        return null;
    }
    function wpcWrapperToggle(control, wrap) {
        if (control.matches(wpcTapInteractive) || /(?:^|[\s_-])(?:sub[-_]?(?:menu|nav|arrow)|dropdown|menu-item)(?:$|[\s_-])/i.test((control.getAttribute("class") || "") + " " + (control.id || "")) || control.querySelector(wpcTapInteractive + "," + wpcTapList)) return !1;
        for (var node = control; node && node !== wrap; node = node.parentElement) if (node.matches(wpcTapList)) return !1;
        return !0;
    }
    function wpcNamedToggle(named, target) {
        if (named.matches(wpcTapInteractive)) return !0;
        if (named.querySelector(wpcTapInteractive + "," + wpcTapList)) return !1;
        if (target === named) return !0;
        for (var all = named.querySelectorAll("[class],[id]"), seen = !1, i = 0; i < all.length; i++) if (wpcTapWord.test((all[i].getAttribute("class") || "") + " " + (all[i].id || ""))) {
            if (all[i].contains(target)) return !0;
            seen = !0;
        }
        return !seen;
    }
    function wpcKeptBinderTap(target) {
        var list = window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.tapNative, control = Array.isArray(list) ? wpcTapControl(target) : null;
        if (Array.isArray(list)) for (var i = 0; i < list.length; i++) try {
            var named = target.closest(list[i]);
            if (named && (control && control !== named && named.contains(control) ? wpcWrapperToggle(control, named) : wpcNamedToggle(named, target))) return !0;
        } catch (z) {}
        return !1;
    }
    function wpcLaneJqOpen() {
        var cfg = window.wpcDelayV3Cfg, jq = window.jQuery;
        return !!cfg && 1 === +cfg.tapAfterChain && 1 === +cfg.menuLive && 1 === +cfg.menuJq && "function" == typeof jq && !jq.readyWait;
    }
    function wpcEarlyAfterChain(max) {
        return new Promise((function(done) {
            var waited = 0, pace = window.wpcDelayV3Cfg && 1 === +window.wpcDelayV3Cfg.menuLive ? 10 : 50, step = function() {
                if (c) return done(!1);
                if (!(window.wpcJqueryDeferMarker && !window.wpcJqueryDeferMarker.r) || wpcLaneJqOpen()) return done(!0);
                if ((waited += pace) > max) return done(!1);
                wpcNativeTimeout.call(window, step, pace);
            };
            step();
        }));
    }
    var wpcSidOf = function() {
        var cfg = window.wpcDelayV3Cfg;
        return !!cfg && 1 === +cfg.menuPreTap && !!cfg.menuEarlySel && "object" == typeof cfg.menuEarlySel && "function" == typeof WeakMap;
    }() ? new WeakMap : null, wpcReadyFrom = wpcSidOf ? new WeakMap : null, wpcJumpReq = null, wpcJumpUsed = 0;
    function wpcJumpEntry(id) {
        var reg = window.wpcScriptRegistry;
        if (Array.isArray(reg)) for (var j = 0; j < reg.length; j++) if (reg[j] && reg[j].id === id) return reg[j];
        return null;
    }
    function wpcJumpReady(q) {
        var mine = [];
        for (var k = m.length - 1; k >= 0; k--) {
            var id = "function" == typeof m[k] ? wpcReadyFrom.get(m[k]) : "";
            id && q.ids.indexOf(id) !== -1 && mine.unshift(m.splice(k, 1)[0]);
        }
        mine.forEach((function(fn) {
            try {
                fn(g || window.jQuery);
            } catch (x) {
                e("Error in jQuery ready callback:", x);
            }
        }));
        wpcEarlyRc().jumpCb = (wpcEarlyRc().jumpCb || 0) + mine.length;
        return mine.length;
    }
    function wpcJumpSettle(q) {
        var reg = window.wpcScriptRegistry, out = 0;
        q.ids.forEach((function(id) {
            var x = wpcJumpEntry(id);
            x && (x.__wpcRan || x.__wpcJump) && Array.isArray(reg) && (reg.splice(reg.indexOf(x), 1), out++);
        }));
        out && wpcEarlyRc().ran++;
    }
    function wpcJumpTap(ev) {
        try {
            if (wpcJumpUsed || !ev || !1 === ev.isTrusted || window.wpcScriptsLoadedAt || !c && wpcRealRS() !== "loading" && !(window.wpcJqueryDeferMarker && !window.wpcJqueryDeferMarker.r)) return;
            var t = ev.target;
            if (!t || !t.isConnected || "function" != typeof t.closest || t.closest(".elementor-menu-toggle") || wpcMenuLiveTap(t)) return;
            var hit = wpcEarlyTapEntry(t);
            if (!hit || "menu_toggle" !== hit.kind || !hit.left.length) return;
            wpcJumpUsed = 1;
            wpcEarlyRc().jump = c ? "chain" : "loading";
            var q = wpcJumpReq = {
                t: t,
                ids: hit.left.slice(),
                y: window.pageYOffset || 0
            };
            c && (wpcJumpReady(q), wpcJumpSettle(q));
        } catch (z) {}
    }
    async function wpcJumpRun() {
        var q = wpcJumpReq, ran = 0;
        wpcJumpReq = null;
        if (!q || !q.t.isConnected || (window.pageYOffset || 0) !== q.y) return;
        try {
            for (var k = 0; k < q.ids.length; k++) {
                var x = wpcJumpEntry(q.ids[k]);
                if (!x || x.__wpcRan || x.__wpcJump || x.ext || x.io || n(x) || "text/javascript" !== (x.type || "text/javascript").toLowerCase()) continue;
                var y2 = {}, at = {}, file = x.src ? wpcEarlyFile(x) : "", live = !0, threw = 0, mark = wpcEarlyMark(), onErr = function(ev) {
                    if (!ev || "string" != typeof ev.message) return;
                    var got = String(ev.filename || "").split(/[?#]/)[0].split("/").pop().toLowerCase();
                    (file ? got && got === file : live) && (threw = 1);
                };
                for (var a in x) y2[a] = x[a];
                for (a in x.attributes || {}) at[a] = x.attributes[a];
                at["data-wpc-jump"] = "1";
                y2.attributes = at;
                x.__wpcJump = 1;
                y.call(window, "error", onErr, !0);
                try {
                    await S(y2);
                    live = !1;
                    await wpcEarlyPause(20);
                } finally {
                    f.call(window, "error", onErr, !0);
                }
                if (threw) {
                    delete x.__wpcJump;
                    wpcEarlyRc().jumpBack = 1;
                    return;
                }
                wpcEarlyFlush(mark, 1);
                ran++;
            }
            ran += wpcJumpReady(q);
            wpcJumpSettle(q);
            wpcEarlyRc().jumpRan = ran;
            ran && (window.pageYOffset || 0) === q.y && "function" == typeof window.wpcEarlyTapReplay && window.wpcEarlyTapReplay(q.t);
        } catch (z) {
            e("menu tap jump error:", z);
        }
    }
    function wpcEarlyTapStart(ev, start) {
        var held = null;
        try {
            var tapCfg = window.wpcDelayV3Cfg, after = !!tapCfg && 1 === +tapCfg.tapAfterChain, joins = after || !!tapCfg && 1 === +tapCfg.menuLive && 1 === +tapCfg.menuJq;
            var wpcPreTapMenu = !1;
            if (after && ev && "wpc-bgl255" === ev.type) {
                var seen = window.wpcPreTapEv || window.wpcPreBootClick && window.wpcPreBootClick.ev;
                if (seen && seen.target && seen.target.isConnected) ev = seen;
            } else if (ev && "wpc-bgl255" === ev.type && tapCfg && 1 === +tapCfg.menuPreTap) {
                var wpcPreBoot = window.wpcPreBootClick, wpcPreTap = window.wpcPreTapEv || (wpcPreBoot && wpcPreBoot.ev && performance.now() - wpcPreBoot.t <= 1500 && (window.pageYOffset || 0) === wpcPreBoot.y ? wpcPreBoot.ev : null), wpcPreHit = null;
                try {
                    wpcPreHit = wpcPreTap && wpcPreTap.target && wpcPreTap.target.isConnected && !(wpcPreTap.target.closest && wpcPreTap.target.closest(".elementor-menu-toggle")) && !wpcMenuLiveTap(wpcPreTap.target) ? wpcEarlyTapEntry(wpcPreTap.target) : null;
                } catch (z) {
                    wpcPreHit = null;
                }
                if (wpcPreHit && "menu_toggle" === wpcPreHit.kind && wpcPreHit.left.length) {
                    ev = wpcPreTap;
                    wpcPreTapMenu = !0;
                }
            }
            var flying = wpcEarlyBusy, shut = !!(window.wpcJqueryDeferMarker && !window.wpcJqueryDeferMarker.r) && !wpcLaneJqOpen();
            if (!c && ev && /^(?:pointerdown|touchstart|click)$/.test(ev.type) && wpcRealRS() !== "loading" && (!shut || after || wpcPreTapMenu)) {
                var plain = !flying || tapCfg && (1 === +tapCfg.tapFirst || joins), hold = wpcNativeHold(), hit = plain || hold ? wpcEarlyTapEntry(ev.target) : null, mine = plain || hold && !!hit && (hit.fly || flying === wpcEarlyMenuLane && hit.left.length > 0);
                if (mine && hit && "menu_toggle" === hit.kind && (hit.left.length || hit.fly || joins && flying)) {
                    wpcEarlyRc().tap = (wpcEarlyRc().tap || 0) + 1;
                    var fire = function() {
                        var busy = shut ? wpcEarlyBusy : flying, now = shut ? wpcEarlyTapEntry(ev.target) : hit;
                        if (!now || "menu_toggle" !== now.kind) return null;
                        if (!now.left.length && !busy) {
                            now.ran && "function" == typeof window.wpcEarlyTapReplay && window.wpcEarlyTapReplay(ev.target);
                            return null;
                        }
                        if (busy) {
                            return Promise.race([ busy.then((function() {
                                var again = wpcEarlyTapEntry(ev.target);
                                again && again.ran && "function" == typeof window.wpcEarlyTapReplay && window.wpcEarlyTapReplay(ev.target);
                            })), wpcEarlyPause(1500) ]);
                        }
                        wpcEarlyBusy = wpcEarlyRun(now.left.slice()).catch((function() {})).then((function(ran) {
                            wpcEarlyBusy = null;
                            ran && "function" == typeof window.wpcEarlyTapReplay && window.wpcEarlyTapReplay(ev.target);
                        }));
                        return Promise.race([ wpcEarlyBusy, wpcEarlyPause(1500) ]);
                    };
                    held = shut ? wpcEarlyAfterChain(8e3).then((function(open) {
                        return open ? fire() : null;
                    })) : fire();
                }
            }
        } catch (z) {
            held = null;
        }
        var go = function() {
            start();
        }, late = function() {
            wpcMenuLiveClose();
            wpcPressLateRun(start);
        }, first = !held && wpcTapFirst(ev);
        (held || first) && wpcReleaseOn("releaseNoTransition") && (wpcNoTransitionDue = 1);
        held ? held.then(late, late) : first ? wpcTapAfter(late) : go();
    }
    function wpcMenuLiveTap(t) {
        var cfg = window.wpcDelayV3Cfg, list = cfg && 1 === +cfg.menuLive ? cfg.menuToggles : null;
        if (!Array.isArray(list) || !t || "function" != typeof t.closest) return !1;
        try {
            if (t.closest(".elementor-menu-toggle")) return !1;
        } catch (z) {}
        for (var i = 0; i < list.length; i++) try {
            if (t.closest(list[i])) return !0;
        } catch (z) {}
        return !1;
    }
    function wpcTapFirst(ev) {
        var cfg = window.wpcDelayV3Cfg;
        if (!cfg || 1 !== +cfg.tapFirst || c || !ev || !1 === ev.isTrusted || !/^(?:pointerdown|touchstart|mousedown)$/.test(ev.type)) return !1;
        var target = ev.target;
        if (!target || "function" != typeof target.closest) return !1;
        if (window.wpcEarlyAnswered && window.wpcEarlyAnswered(target)) return !0;
        if (wpcNativeHold()) return wpcKeptBinderTap(target);
        var list = cfg.tapNative;
        if (Array.isArray(list)) for (var i = 0; i < list.length; i++) try {
            if (target.closest(list[i])) return !0;
        } catch (z) {}
        return !1;
    }
    function wpcTapAfter(go, ms, frame) {
        var fired = 0, types = [ "click", "pointercancel", "touchcancel", "dragstart", "scroll", "wheel", "keydown", "contextmenu" ];
        var fire = function(direct) {
            if (fired) return;
            fired = 1;
            for (var i = 0; i < types.length; i++) f.call(document, types[i], fire, !0);
            if (frame) {
                if (direct === 1) {
                    go();
                    return;
                }
                var once = 0, fin = function() {
                    if (once) return;
                    once = 1;
                    go();
                };
                "function" == typeof window.requestAnimationFrame && window.requestAnimationFrame((function() {
                    wpcInFrameRun(fin);
                }));
                wpcNativeTimeout.call(window, fin, 120);
                return;
            }
            wpcNativeTimeout.call(window, go, 0);
        };
        for (var i = 0; i < types.length; i++) y.call(document, types[i], fire, {
            capture: !0,
            passive: !0
        });
        wpcNativeTimeout.call(window, (function() {
            fire(1);
        }), ms || 700);
    }
    var wpcTapHold = null;
    function wpcTapHoldable(ev) {
        var cfg = window.wpcDelayV3Cfg;
        if (c || !cfg || 1 !== +cfg.menuLive || !ev || !0 !== ev.isTrusted || !/^(?:pointerdown|touchstart)$/.test(ev.type)) return !1;
        var target = ev.target;
        if (!wpcMenuLiveTap(target)) return !1;
        if (wpcEarlyBusy) return !1;
        if (p.DOMContentLoaded && p.DOMContentLoaded.length) return !1;
        var entry = wpcEarlyTapEntry(target);
        return !(entry && "menu_toggle" === entry.kind && entry.left && entry.left.length);
    }
    function wpcMenuLiveClose() {
        if (window.wpcMenuLiveIq && "function" == typeof window.wpcMenuLiveChk) try {
            window.wpcMenuLiveChk();
        } catch (z) {}
    }
    function wpcTapRelease() {
        var hold = wpcTapHold;
        if (!hold) return;
        wpcMenuLiveClose();
        wpcTapHold = null;
        !c && Object.prototype.hasOwnProperty.call(hold.fns, "c") && wpcReleaseOn("releaseNoTransition") && (wpcNoTransitionDue = 1);
        wpcPrePaintRun((function() {
            for (var i = 0; i < hold.order.length; i++) try {
                hold.fns[hold.order[i]]();
            } catch (z) {}
        }), 0);
    }
    function wpcTapDefer(ev, key, fn) {
        if (!wpcTapHold) {
            if (!wpcTapHoldable(ev)) return !1;
            wpcTapHold = {
                fns: {},
                order: []
            };
            window.wpcDelayV3Cfg && 1 === +window.wpcDelayV3Cfg.menuSnapAtHold && wpcMenusSnapshot();
            wpcTapAfter(wpcTapRelease, 1500, !0);
        }
        if (!Object.prototype.hasOwnProperty.call(wpcTapHold.fns, key)) {
            wpcTapHold.order.push(key);
            wpcTapHold.fns[key] = fn;
        }
        return !0;
    }
    var wpcPrePaint = 0, wpcInFrame = 0, wpcPaintQ = null;
    function wpcInFrameRun(fn) {
        var was = wpcInFrame;
        wpcInFrame = 1;
        try {
            fn();
        } finally {
            wpcInFrame = was;
        }
    }
    function wpcAfterPaint(fn) {
        if (wpcPaintQ) {
            wpcPaintQ.push(fn);
            return;
        }
        var q = wpcPaintQ = [ fn ];
        var run = function() {
            if (wpcPaintQ !== q) return;
            wpcPaintQ = null;
            for (var i = 0; i < q.length; i++) try {
                q[i]();
            } catch (z) {}
        };
        if (wpcInFrame || "function" != typeof window.requestAnimationFrame) {
            wpcNativeTimeout.call(window, run, 0);
            return;
        }
        window.requestAnimationFrame((function() {
            wpcNativeTimeout.call(window, run, 0);
        }));
        wpcNativeTimeout.call(window, run, 250);
    }
    function wpcPaintFirst(fn) {
        if (!wpcPrePaint || wpcMediaNow) return !1;
        wpcAfterPaint(fn);
        return !0;
    }
    function wpcPrePaintRun(go, inFrame) {
        var run = function() {
            wpcPrePaint++;
            try {
                wpcNoTransitionDue && wpcNoTransitionOn();
                go();
            } finally {
                wpcPrePaint--;
            }
        };
        inFrame ? wpcInFrameRun(run) : run();
    }
    function wpcPressAfter(go, ms, late) {
        var fired = 0, framed = 0, now = [ "pointercancel", "touchcancel", "dragstart", "scroll", "wheel", "keydown", "contextmenu" ];
        var fire = function(inFrame) {
            if (fired) return;
            fired = 1;
            f.call(window, "click", frame, !1);
            f.call(window, "click", cap, !0);
            f.call(window, "pointerup", up, !0);
            for (var i = 0; i < now.length; i++) f.call(window, now[i], hit, !0);
            wpcMenuLiveClose();
            wpcPrePaintRun(late ? function() {
                wpcAfterPaint(go);
            } : go, inFrame === 1);
        };
        var frame = function() {
            if (framed || fired) return;
            framed = 1;
            "function" == typeof window.requestAnimationFrame ? window.requestAnimationFrame((function() {
                fire(1);
            })) : wpcNativeTimeout.call(window, fire, 0);
        };
        var hit = function() {
            fire();
        };
        var cap = function() {
            f.call(window, "click", cap, !0);
            frame();
        };
        var up = function() {
            f.call(window, "pointerup", up, !0);
            frame();
            wpcNativeTimeout.call(window, fire, 120);
        };
        y.call(window, "click", frame, {
            capture: !1,
            passive: !0
        });
        y.call(window, "click", cap, {
            capture: !0,
            passive: !0
        });
        y.call(window, "pointerup", up, {
            capture: !0,
            passive: !0
        });
        for (var i = 0; i < now.length; i++) y.call(window, now[i], hit, {
            capture: !0,
            passive: !0
        });
        wpcNativeTimeout.call(window, fire, ms || 1500);
    }
    function wpcAfterInput(fn, ev, late) {
        if (ev && !0 === ev.isTrusted && /^(?:pointerdown|touchstart)$/.test(ev.type)) {
            wpcPressAfter(fn, 1500, late);
            return;
        }
        if (late && ev && wpcPrePaint) {
            wpcAfterPaint(fn);
            return;
        }
        fn();
    }
    function wpcLcpRemaining(entry, ms) {
        if (!window.wpcAfterHero || !entry || typeof entry.startTime !== "number") return ms;
        return Math.max(0, ms - Math.max(0, performance.now() - entry.startTime));
    }
    function wpcEarlyArm() {
        var cfg = window.wpcDelayV3Cfg, ids = cfg && cfg.menuEarly, after = !!cfg && 1 === +cfg.tapAfterChain;
        if (!c && wpcNativeHold() && Array.isArray(cfg.tapNative) && cfg.tapNative.length) window.wpcEarlyAnswered = wpcEarlyAnswered;
        if (!Array.isArray(ids) || !ids.length || c) return;
        var selectors = cfg.menuEarlySel;
        if (selectors) Object.keys(selectors).forEach(function(selector) {
            var row = selectors[selector], batch = row && (row.sticky || (row.k === "sticky" && row.i));
            if (selector.length <= 200 && /^\.elementor-element-[\w-]+$/.test(selector) && Array.isArray(batch)) {
                wpcStickyIds = wpcStickyIds.concat(batch);
            }
        });
        if (after) wpcAfterLcp(function() { try {
            var held = window.wpcScriptRegistry;
            if (Array.isArray(held)) for (var h = 0; h < held.length; h++) {
                var one = held[h], url = one && one.src && !one.io && !one.ext && ids.indexOf(one.id) !== -1 ? one.src : "";
                if (url && one.encoded) try { url = atob(url); } catch (z) { url = ""; }
                if (!url) continue;
                var pre = document.createElement("link");
                pre.rel = "preload";
                pre.as = "script";
                pre.href = wpcJsSrc(url);
                pre.setAttribute("fetchpriority", "low");
                (document.head || document.documentElement).appendChild(pre);
            }
        } catch (z) {} });
        window.wpcEarlyAnswered = wpcEarlyAnswered;
        wpcOnJqueryArrival("earlyEvents", wpcEvArmJq);
        var fired = 0, seen = 0, lateWaited = 0, lateSheets = !!document.querySelector('link[rel="wpc-late-stylesheet"]'), go = function() {
            if (fired || c) return;
            fired = 1;
            var run = function() {
                if (c) return;
                if (wpcEarlyBusy) {
                    if (wpcStickyIds.length) wpcEarlyBusy.then(run);
                    return;
                }
                if (wpcRealRS() === "loading" || window.wpcJqueryDeferMarker && !window.wpcJqueryDeferMarker.r && !wpcLaneJqOpen()) {
                    setTimeout(run, after ? 50 : 250);
                    return;
                }
                if (lateSheets && !window.wpcLateCssDone) {
                    if ((lateWaited += 100) <= 5e3) setTimeout(run, 100);
                    return;
                }
                wpcEarlyMenuLane = wpcEarlyBusy = wpcEarlyRun(ids.slice()).catch((function() {})).then((function() {
                    wpcEarlyBusy = wpcEarlyMenuLane = null;
                }));
            };
            wpcAfterLcp(function() {
                "function" == typeof window.requestIdleCallback ? window.requestIdleCallback(run, {
                    timeout: after ? 200 : 2e3
                }) : setTimeout(run, 0);
            });
        }, earlyAt = typeof cfg.menuEarlyLcp !== "undefined", lcpDelay = earlyAt ? +cfg.menuEarlyLcp || 0 : typeof cfg.lateCssLcp !== "undefined" ? +cfg.lateCssLcp : 2e3;
        if ((earlyAt || lcpDelay > 0) && window.PerformanceObserver) try {
            var po = new PerformanceObserver((function(l) {
                if (l.getEntries().length && !seen) {
                    seen = 1;
                    try {
                        po.disconnect();
                    } catch (z) {}
                    setTimeout(go, wpcLcpRemaining(l.getEntries()[0], lcpDelay));
                }
            }));
            po.observe({
                type: "largest-contentful-paint",
                buffered: !0
            });
        } catch (z) {}
        var afterLoad = function() {
            setTimeout((function() {
                seen || go();
            }), earlyAt ? 0 : typeof cfg.lateCssTimer !== "undefined" ? +cfg.lateCssTimer : 2500);
        };
        "complete" === document.readyState ? afterLoad() : y.call(window, "load", afterLoad, {
            once: !0
        });
    }
    function wpcAdsArm() {
        var cfg = window.wpcDelayV3Cfg;
        if (!cfg || c) return;
        wpcLcpLaneArm(cfg.adsAfterLcp, Array.isArray(cfg.adsOnce) ? cfg.adsOnce : [], 0);
        wpcLcpLaneArm(cfg.lazyAfterLcp, null, 1);
        wpcLcpLaneArm(cfg.wcAfterLcp, null, 2);
    }
    function wpcPageCssSettled() {
        try {
            if (document.querySelector('link[rel="wpc-stylesheet"],link[rel="wpc-mobile-stylesheet"],link[rel="wpc-late-stylesheet"],style[type="wpc-stylesheet"],style[type="wpc-mobile-stylesheet"],style[type="wpc-late-stylesheet"],link[data-wpc-tm][media="print"]')) return false;
            var rl = document.querySelectorAll("link[data-wpc-rest]");
            for (var j = 0; j < rl.length; j++) {
                if (rl[j].getAttribute("href")) {
                    if (rl[j].getAttribute("media") === "print") return false;
                    continue;
                }
                var q = rl[j].getAttribute("data-wpc-ucss-rest") || "all", hit = true;
                try { hit = q === "all" || !window.matchMedia || window.matchMedia(q).matches; } catch (e) {}
                if (hit) return false;
            }
            var ls = document.querySelectorAll('link[rel="stylesheet"]');
            for (var i = 0; i < ls.length; i++) {
                var m = ls[i].getAttribute("media") || "";
                if (m === "not all" || m === "print") continue;
                if (!ls[i].sheet) return false;
            }
            return true;
        } catch (e) { return true; }
    }
    function wpcWcGalleryReserve() {
        try {
            if (document.getElementById("wpc-wcgal-reserve")) return;
            var g = document.querySelector(".woocommerce-product-gallery.woocommerce-product-gallery--with-images"), gwid = g ? g.getBoundingClientRect().width : 0,
                gal = ".woocommerce-product-gallery:not(:has(.flex-viewport)) .woocommerce-product-gallery__image:nth-child(n+2)",
                pin = ".woocommerce-product-gallery.woocommerce-product-gallery--with-images .flex-viewport",
                slide = ">.woocommerce-product-gallery__wrapper>.woocommerce-product-gallery__image:not([style*=\"width\"])",
                css = ".woocommerce-product-gallery .flex-control-thumbs li img{aspect-ratio:auto 1/1}" + gal + " img{aspect-ratio:1/1;object-fit:cover}" + gal + "{vertical-align:top}" + pin + ":has(" + slide + "){container-type:inline-size" + (gwid > 0 ? ";contain-intrinsic-inline-size:" + gwid.toFixed(2) + "px" : "") + "}" + pin + slide + "{width:100cqw;float:left;float:inline-start}";
            var n = g ? g.querySelectorAll(".woocommerce-product-gallery__image").length : 0;
            if (n > 1 && !g.querySelector(".flex-viewport,.flex-control-thumbs")) {
                var probe = document.createElement("style"), ol = document.createElement("ol");
                probe.textContent = css;
                document.head.appendChild(probe);
                ol.className = "flex-control-thumbs";
                ol.style.visibility = "hidden";
                for (var i = 0; i < n; i++) {
                    var li = document.createElement("li");
                    li.appendChild(document.createElement("img"));
                    ol.appendChild(li);
                }
                var box = g.getBoundingClientRect(), first = g.querySelector(".woocommerce-product-gallery__image").getBoundingClientRect();
                g.appendChild(ol);
                var ps = getComputedStyle(ol).position, rows = ps === "absolute" || ps === "fixed" ? 0 : ol.getBoundingClientRect().height, total = first.height + rows;
                g.removeChild(ol);
                document.head.removeChild(probe);
                if (box.width > 0 && first.height > 0 && rows > 0 && total > box.height + 1) css += ".woocommerce-product-gallery.woocommerce-product-gallery--with-images:not(:has(.flex-viewport)){aspect-ratio:" + box.width.toFixed(2) + "/" + total.toFixed(2) + "}";
            }
            var st = document.createElement("style");
            st.id = "wpc-wcgal-reserve";
            st.textContent = css;
            document.head.appendChild(st);
        } catch (e) {}
    }
    function wpcWcGalleryReserveDrop(left) {
        try {
            var st = document.getElementById("wpc-wcgal-reserve");
            if (!st || document.querySelector(".woocommerce-product-gallery .flex-viewport")) return;
            if (left > 0) return void wpcNativeTimeout.call(window, function() {
                wpcWcGalleryReserveDrop(left - 1);
            }, 250);
            st.parentNode && st.parentNode.removeChild(st);
        } catch (e) {}
    }
    function wpcLcpLaneArm(ids, once, lazy) {
        if (!Array.isArray(ids) || !ids.length || c) return;
        var fired = 0, seen = 0, loadAt = -1, waits = 0, cssWaits = 0, cssCapped = 0, run = function() {
            if (fired || c || window.__wpcEngaged) return;
            if (!wpcLcpOk()) return void wpcAfterLcp(run);
            if (lazy === 2 && !wpcPageCssSettled()) {
                if (++cssWaits <= 150) return void wpcNativeTimeout.call(window, run, 100);
                cssCapped = 1;
            }
            if (lazy && wpcEarlyBusy) return void wpcEarlyBusy.then(run);
            if (lazy && (wpcRealRS() === "loading" || window.wpcJqueryDeferMarker && !window.wpcJqueryDeferMarker.r)) {
                if (++waits <= 30) wpcNativeTimeout.call(window, run, 100);
                return;
            }
            fired = 1;
            if (lazy === 2 && !cssCapped && window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.wcReserve) wpcWcGalleryReserve();
            if (lazy) {
                var reg = window.wpcScriptRegistry, live = Array.isArray(reg) ? ids.filter((function(id) {
                    return reg.some((function(r) {
                        return r && r.id === id;
                    }));
                })) : ids.slice();
                wpcEarlyBusy = wpcEarlyRun(live).catch((function() {})).then((function() {
                    wpcEarlyBusy = null;
                    if (lazy === 2) wpcWcGalleryReserveDrop(16);
                }));
                return;
            }
            wpcEarlyRun(ids.slice(), once).catch((function() {}));
        }, idle = function() {
            "function" == typeof window.requestIdleCallback ? window.requestIdleCallback(run, {
                timeout: 200
            }) : setTimeout(run, 0);
        }, settle = function() {
            loadAt = performance.now();
            wpcLcpLoadMark();
            seen ? idle() : setTimeout((function() {
                (wpcLcpFin || !wpcLcpSeen) && (lazy ? idle : run)();
            }), lazy ? 1500 : 3e3);
        };
        wpcLcpWatch(function(got) {
            if (seen) return;
            seen = 1;
            var last = got[got.length - 1];
            if (loadAt < 0) return;
            if (lazy || !(last && last.startTime > loadAt)) return void idle();
            setTimeout(run, Math.max(0, loadAt + 3e3 - performance.now()));
        }, 1);
        wpcEarlyLoaded() ? setTimeout(settle, 0) : y.call(window, "load", (function() {
            setTimeout(settle, 0);
        }), {
            once: !0
        });
    }
    var wpcLcpSeen = null, wpcLcpSubs = null, wpcLcpFinSubs = [], wpcLcpFin = 0, wpcLcpLoaded = 0, wpcLcpTok = 0, wpcLcpPo = null, wpcLcpGo = 0, wpcLcpWait = null;
    function wpcLcpWatch(cb, fin) {
        if (fin) {
            if (wpcLcpFin) return void cb(wpcLcpSeen || []);
            wpcLcpFinSubs.push(cb);
        } else if (wpcLcpSeen) return void cb(wpcLcpSeen);
        else if (wpcLcpSubs) return void wpcLcpSubs.push(cb);
        else wpcLcpSubs = [ cb ];
        if (wpcLcpPo || !window.PerformanceObserver) return;
        wpcLcpSubs = wpcLcpSubs || [];
        try {
            wpcLcpPo = new PerformanceObserver((function(l) {
                var got = l.getEntries();
                if (!got.length || wpcLcpFin) return;
                var first = !wpcLcpSeen;
                wpcLcpSeen = got;
                if (first) {
                    var subs = wpcLcpSubs.splice(0);
                    for (var k = 0; k < subs.length; k++) try { subs[k](got); } catch (z) {}
                }
                wpcLcpTick();
            }));
            wpcLcpPo.observe({
                type: "largest-contentful-paint",
                buffered: !0
            });
        } catch (z) {}
    }
    function wpcLcpTick() {
        if (wpcLcpFin || !wpcLcpSeen) return;
        if (document.visibilityState === "hidden") return void wpcLcpFinalize();
        if (!wpcLcpLoaded) return;
        var tok = ++wpcLcpTok;
        wpcNativeTimeout.call(window, (function() {
            tok === wpcLcpTok && wpcLcpFinalize();
        }), 500);
    }
    function wpcLcpLoadMark() {
        wpcLcpLoaded = 1;
        wpcLcpTick();
    }
    function wpcLcpFinalize() {
        if (wpcLcpFin) return;
        wpcLcpFin = 1;
        try {
            wpcLcpPo && wpcLcpPo.disconnect();
        } catch (z) {}
        var subs = wpcLcpFinSubs.splice(0);
        for (var k = 0; k < subs.length; k++) try { subs[k](wpcLcpSeen || []); } catch (z) {}
    }
    function wpcLcpOn() {
        var cfg = window.wpcDelayV3Cfg;
        if (!cfg || +cfg.preLcp !== 1) return false;
        try {
            return !!window.PerformanceObserver && (PerformanceObserver.supportedEntryTypes || []).indexOf("largest-contentful-paint") !== -1;
        } catch (z) {
            return false;
        }
    }
    function wpcLcpOk() {
        return wpcLcpGo === 1 || !wpcLcpOn() || document.visibilityState === "hidden";
    }
    function wpcLcpPass() {
        if (wpcLcpGo) return;
        wpcLcpGo = 1;
        window.wpcLcpPassedAt = Math.round(performance.now());
        var list = wpcLcpWait ? wpcLcpWait.splice(0) : [];
        for (var k = 0; k < list.length; k++) try { list[k](); } catch (z) {}
    }
    function wpcAfterLcp(fn) {
        if (wpcLcpOk()) return void fn();
        (wpcLcpWait || (wpcLcpWait = [])).push(fn);
    }
    function wpcFpRelease() {
        if (!document.getElementById("wpc-fps")) return;
        document.documentElement.classList.add("wpc-fps-go");
        var held = document.querySelectorAll("img.wpc-fps");
        for (var k = 0; k < held.length; k++) held[k].classList.remove("wpc-fps");
    }
    function wpcLcpGateArm() {
        if (!wpcLcpOn() || wpcLcpGo) return;
        wpcLcpWatch(wpcLcpPass);
        wpcNativeTimeout.call(window, (function() { wpcEarlyLoaded() || wpcLcpPass(); }), (+window.wpcDelayV3Cfg.timeout > 0 ? +window.wpcDelayV3Cfg.timeout : 60) * 1e3);
        var settle = function() {
            wpcLcpLoadMark();
            wpcLcpSeen || wpcNativeTimeout.call(window, wpcLcpPass, 1500);
        };
        wpcEarlyLoaded() ? setTimeout(settle, 0) : y.call(window, "load", (function() {
            setTimeout(settle, 0);
        }), {
            once: !0
        });
    }
    var wpcIdleDone = 0;
    function wpcIdleRelease() {
        var cfg = window.wpcDelayV3Cfg, ids = cfg && cfg.idleRelease;
        if (wpcIdleDone || c || !Array.isArray(ids) || !ids.length) return null;
        wpcIdleDone = 1;
        var work = new Promise((function(done) {
            var waits = 0, step = function() {
                if (c) return done();
                if (wpcEarlyBusy || wpcRealRS() === "loading" || window.wpcJqueryDeferMarker && !window.wpcJqueryDeferMarker.r) {
                    if (++waits > 30) return done();
                    wpcNativeTimeout.call(window, step, 100);
                    return;
                }
                var reg = window.wpcScriptRegistry, live = Array.isArray(reg) ? ids.filter((function(id) {
                    return reg.some((function(r) {
                        return r && r.id === id;
                    }));
                })) : [];
                if (!live.length) return done();
                wpcEarlyBusy = wpcEarlyRun(live).catch((function() {})).then((function() {
                    wpcEarlyBusy = null;
                    done();
                }));
            };
            wpcAfterLcp(step);
        }));
        return Promise.race([ work, wpcEarlyPause(1500) ]);
    }
    // WPC_PLAN_BUILD_BEGIN
    function wpcPlanRun(entry) {
        var mark = wpcEarlyMark(), run;
        window.__wpcEarlyBuild = entry.src ? 1 : 0;
        try { run = S(entry, true); } finally { window.__wpcEarlyBuild = 0; }
        return Promise.race([ run, wpcEarlyPause(5000) ]).then(function() { return wpcEarlyPause(20); }).then(function() {
            wpcEarlyFlush(mark, c ? 1 : 0, null);
        }).catch(function() {});
    }
    function wpcPlanRunAll(entries) {
        return entries.reduce(function(chain, entry) { return chain.then(function() { return wpcPlanRun(entry); }); }, Promise.resolve());
    }
    function wpcArmPlanAfterLcp() {
        var plan = window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.planAfterLcp;
        if (!Array.isArray(plan) || !plan.length) return;
        var remaining = function() { return Math.max(0, 3000 - performance.now()); };
        var release = function() {
            if (!plan) return;
            if (!wpcLcpOk()) return void wpcAfterLcp(release);
            var pending = plan;
            plan = null;
            window.wpcPlanLcp = null;
            clearTimeout(cap);
            wpcPlanRunAll(pending);
        };
        var cap = wpcNativeTimeout.call(window, release, remaining());
        window.wpcPlanLcp = function() {
            if (typeof window.requestIdleCallback === "function") {
                window.requestIdleCallback(release, { timeout: Math.max(1, remaining()) });
            } else {
                wpcNativeTimeout.call(window, release, 0);
            }
        };
    }
    function wpcArmPlanInteraction() {
        var pending = window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.planInteraction;
        if (!Array.isArray(pending) || !pending.length) return;
        window.wpcReleasePlanInteraction = function() {
            window.wpcReleasePlanInteraction = null;
            wpcPlanRunAll(pending.splice(0));
        };
        if (window.wpcPlanGesture === 1) window.wpcReleasePlanInteraction();
    }
    // WPC_PLAN_BUILD_END
    var wpcAnalyticsDone = 0;
    function wpcAnalyticsArm() {
        var cfg = window.wpcDelayV3Cfg, plan = cfg && cfg.analyticsBoot;
        if (wpcAnalyticsDone || c || !plan || !Array.isArray(plan.ids) || !plan.ids.length || !(+plan.t > 0)) return;
        wpcAnalyticsDone = 1;
        var need = +plan.t * 1e3, seen = 0, mark = 0, timer = 0, fired = 0, waits = 0;
        var stop = function() {
            if (!timer) return;
            clearTimeout(timer);
            timer = 0;
            seen += performance.now() - mark;
        };
        var live = function() {
            var reg = window.wpcScriptRegistry;
            if (!Array.isArray(reg)) return null;
            for (var i = 0; i < plan.ids.length; i++) {
                if (!reg.some((function(r) {
                    return r && r.id === plan.ids[i];
                }))) return null;
            }
            return plan.ids.slice();
        };
        var run = function() {
            if (c || window.__wpcEngaged) return;
            if (document.visibilityState !== "visible") {
                seen = need;
                return;
            }
            if (wpcEarlyBusy || wpcRealRS() === "loading" || window.wpcJqueryDeferMarker && !window.wpcJqueryDeferMarker.r) {
                if (++waits < 40) wpcNativeTimeout.call(window, run, 250);
                return;
            }
            var ids = live();
            if (!ids) return;
            fired = 1;
            wpcEarlyBusy = wpcEarlyRun(ids).catch((function() {})).then((function() {
                wpcEarlyBusy = null;
            }));
        };
        var fire = function() {
            timer = 0;
            if (fired || c || window.__wpcEngaged) return;
            wpcAfterLcp(function() {
                "function" == typeof window.requestIdleCallback ? window.requestIdleCallback(run, {
                    timeout: 2e3
                }) : wpcNativeTimeout.call(window, run, 0);
            });
        };
        var begin = function() {
            if (fired || c || timer || document.visibilityState !== "visible") return;
            mark = performance.now();
            timer = wpcNativeTimeout.call(window, fire, Math.max(0, need - seen));
        };
        y.call(document, "visibilitychange", (function() {
            document.visibilityState === "visible" ? begin() : stop();
        }));
        var start = function() {
            begin();
        };
        "complete" === document.readyState ? start() : y.call(window, "load", start, {
            once: !0
        });
    }
    "undefined" != typeof DEBUG && (window.ScriptDelayDebug = {
        scriptRegistry: "undefined" != typeof wpcScriptRegistry ? wpcScriptRegistry : [],
        forceLoad: D,
        status: function() {
            var e = Array.isArray(wpcScriptRegistry) ? wpcScriptRegistry.length : 0, t = Array.isArray(wpcScriptRegistry) ? wpcScriptRegistry.filter((function(e) {
                return e.src;
            })).length : 0;
            return {
                loadedScripts: o,
                totalScripts: e,
                totalExternalScripts: t,
                isLoading: i,
                loadingStarted: c,
                readyState: l,
                domContentFired: d,
                windowLoadFired: s
            };
        }
    }), function() {
        try {
            var wpcWarmed = false;
            var wpcPreSweep = function() {
                if (wpcWarmed) {
                    return;
                }
                wpcWarmed = true;
                try {
                    for (var t = R(Array.isArray(wpcScriptRegistry) ? wpcScriptRegistry : []), r = 0; r < t.classicBatches.length; r++) {
                        b(t.classicBatches[r].filter((function(e) {
                            return e.src && "module" !== (e.type || "text/javascript");
                        })), "script");
                    }
                    b(t.moduleChain, "module");
                } catch (e) {}
            };
            // Warm only on engagement evidence (referrer/engaged/hover/sensors via engaged()) —
            // no evidence means no third-party bytes are spent on that pageview.
            window.wpcWarmDelayed = wpcPreSweep;
            var wpcCfgHS = window.wpcDelayV3Cfg || {};
            if (wpcCfgHS.engagementSignals === 0 || wpcCfgHS.engagementSignals === false || wpcCfgHS.humanSignals === 0 || wpcCfgHS.humanSignals === false) {
                var wpcRafP = window.requestAnimationFrame ? window.requestAnimationFrame.bind(window) : function(f) {
                    setTimeout(f, 60);
                };
                wpcRafP((function() {
                    wpcRafP((function() {
                        setTimeout(wpcPreSweep, 900);
                    }));
                }));
            }
        } catch (e) {}
        // pageYOffset is 0 on an unscrolled page and 0 is falsy, so an `a || b || c || 0` chain
        // would evaluate EVERY branch in the common case — three layout-forcing reads where one
        // suffices, body.scrollTop the dearest. Read the modern property once.
        if (n = typeof window.pageYOffset === "number" ? window.pageYOffset : (document.documentElement || {}).scrollTop || 0,
        a = typeof window.pageXOffset === "number" ? window.pageXOffset : (document.documentElement || {}).scrollLeft || 0,
        (n > 0 || a > 0) && (!wpcTrustedCohort() || window.wpcHardSeen === 1)) return e("Page already scrolled; starting immediately"), T = !0,
        void D("gesture");
        var n, a, o = [ "mousemove", "mouseover", "pointermove", "pointerdown", "wheel", "click", "keydown", "touchstart", "scroll" ];
        function c(t, again) {
            if (t && (t.type === "wpc-onload" || t.__wpcOwn) && !wpcLcpOk()) return void wpcAfterLcp(function() { c(t, again); });
            if (t && t.isTrusted === false && window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.trusted === 1) return;
            if (wpcFineMoveShort(t)) return;
            if (wpcHintEvent(t)) {
                if (wpcFineMoveOn()) return;
                o.forEach((function(e) {
                    /^(?:mousemove|mouseover|pointermove|scroll)$/.test(e) && document.removeEventListener(e, c, {
                        passive: !0
                    });
                }));
                return;
            }
            wpcTrustedCohort() && wpcHardEvent(t) && wpcHardNote();
            if (!again && wpcTapDefer(t, "c", (function() {
                c(t, 1);
            }))) return;
            if (wpcScriptQueue || wpcReleaseAfterQueue) {
                if (t && t.__wpcOwn) return;
                if (!T) {
                    T = true;
                    o.forEach(function(e) { document.removeEventListener(e, c, { passive: true }); });
                }
                wpcQueueRelease(true, true, t && t.type || "event");
                return;
            }
            T || (T = !0, o.forEach((function(e) {
                document.removeEventListener(e, c, {
                    passive: !0
                });
            })), e("User interaction detected:", t.type), wpcMenusSnapshot(), wpcPressStart(t));
        }
        e("Waiting for user interaction to load resources"), o.forEach((function(e) {
            document.addEventListener(e, c, {
                passive: !0
            });
        })), function() {
            // v7.22.33 — A GESTURE BEFORE THE LOADER IS STILL A GESTURE, FOR JS TOO. .29 honoured
            // the head arm's html.wpc-bgl255 for the CSS lane only; the JS lane kept waiting for a
            // movement that had already happened (staging: tap at 0.7s, loader at 1.0s = CSS
            // restored, replay never started, wpc-scripts-loaded never fired, sticky never
            // healed — until the visitor's NEXT gesture). The registry is emitted at body end, so
            // a loader that booted mid-parse starts at DCL, never before.
            try {
                if (wpcHardStart()) {
                    if (window.wpcHardSeen === 1) wpcMenusSnapshot(1);
                    var b = function() { c({ type: "wpc-bgl255" }); };
                    "loading" === document.readyState ? document.addEventListener("DOMContentLoaded", b) : b();
                }
            } catch (x) {}
        }(), !wpcScriptQueue && !wpcReleaseAfterQueue && window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.startOnLoad === 1 && function() {
            var go = function() {
                setTimeout((function() {
                    wpcAfterLcp(function() {
                        T || I();
                        c({ type: "wpc-onload" });
                    });
                }), 0);
            };
            "complete" === document.readyState ? go() : y.call(window, "load", go, { once: !0 });
        }(), window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.timeout > 0 && (O = setTimeout((function() {
            wpcAfterLcp(function() {
                T || (e("Fallback timer reached; starting load"), T = !0, o.forEach((function(e) {
                    document.removeEventListener(e, c, {
                        passive: !0
                    });
                })), I(), D("timeout"));
            });
        }), +window.wpcDelayV3Cfg.timeout * 1e3));
    }();
    try {
        window.wpcAfterLcp = wpcAfterLcp;
        window.wpcLcpOk = wpcLcpOk;
        window.wpcLcpHuman = function() { wpcLcpOn() && !wpcLcpGo && wpcLcpPass(); wpcLcpFinalize(); };
        wpcAfterLcp(wpcFpRelease);
        wpcLcpGateArm();
        if (window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.replayKeepTyped === 1) {
            D.wpcKeepTypedRestore = function() { wpcKeepRestore(wpcKeepReplay); };
            D.wpcKeepTypedSubmit = wpcKeepDropForm;
        }
        window.wpcStartDelayed = D;
        if (wpcLcpOn()) {
            window.wpcStartDelayed = function(cause) {
                cause === "gesture" ? D(cause) : wpcAfterLcp(function() { D(cause); });
            };
            window.wpcStartDelayed.wpcKeepTypedRestore = D.wpcKeepTypedRestore;
            window.wpcStartDelayed.wpcKeepTypedSubmit = D.wpcKeepTypedSubmit;
        }
        if (window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.pageHiddenStart) {
            window.wpcStartContentHidden = wpcStartContentHidden;
            if (wpcContentHiddenReason()) window.wpcStartContentHidden();
        }
        if (wpcScriptQueue || wpcReleaseAfterQueue) {
            window.wpcReleaseScriptQueue = wpcQueueRelease;
            var queueCap = +window.wpcDelayV3Cfg.scriptQueue || +window.wpcDelayV3Cfg.releaseAfterQueue;
            var queueLoad = function() {
                wpcQueueDcl = true;
                var queueGo = function() {
                    if (window.requestIdleCallback) window.requestIdleCallback(function() { wpcQueueRelease(false, false, "load-idle"); }, { timeout: queueCap });
                    else setTimeout(function() { wpcQueueRelease(false, false, "load-task"); }, 0);
                };
                wpcQueueOpen ? queueGo() : wpcAfterLcp(queueGo);
            };
            if (wpcRealRS() === "complete") queueLoad();
            else y.call(window, "load", queueLoad, { once: true });
            if (wpcScriptQueue) y.call(document, "readystatechange", function(ev) {
                if (!c || !d) return;
                wpcEach(p.readystatechange, function(t) { try { wpcKeepInvoke(t.listener, t.target, [ ev ]); } catch (x) { e("readystatechange error:", x); } }, function() {});
            });
            setTimeout(function() { wpcAfterLcp(function() { wpcQueueRelease(false, false, "cap"); }); }, queueCap);
            if (wpcHardStart()) wpcQueueRelease(true, false, "preboot-gesture");
        }
        wpcSidOf && [ "pointerdown", "touchstart" ].forEach((function(k) {
            y.call(document, k, wpcJumpTap, {
                capture: !0,
                passive: !0
            });
        }));
        window.wpcIdleRelease = wpcIdleRelease;
        window.wpcMenuLiveTap = wpcMenuLiveTap;
        window.wpcTapDefer = wpcTapDefer;
        window.wpcMenusSnapshot = wpcMenusSnapshot;
        window.wpcAfterInput = wpcAfterInput;
        window.wpcPaintFirst = wpcPaintFirst;
        window.wpcHardNote = wpcHardNote;
        window.wpcFreshWrite = wpcFreshWrite;
        // WPC_PLAN_BUILD_BEGIN
        wpcArmPlanAfterLcp();
        wpcArmPlanInteraction();
        // WPC_PLAN_BUILD_END
        wpcAnalyticsArm();
        wpcEarlyArm();
        wpcAdsArm();
        if (typeof WPC_V6 !== "undefined" && WPC_V6) {
            try {
                window.wpcV6 && window.wpcV6.boot({
                    started: function() { return !!c; },
                    busy: function() { return !!wpcEarlyBusy; },
                    ready: function() { return wpcRealRS() !== "loading" && !(window.wpcJqueryDeferMarker && !window.wpcJqueryDeferMarker.r && !wpcLaneJqOpen()); },
                    bodies: function() { return wpcRegistryBodies(); },
                    decode: function(s, enc) { return wpcJsDecode(s, enc); },
                    run: function(ids) { wpcEarlyBusy = wpcEarlyRun(ids.slice()).catch(function() {}).then(function(n) { wpcEarlyBusy = null; return n; }); return wpcEarlyBusy; }
                });
            } catch (z) {}
        }
        window.wpcPreloadDelayed = function() {
            try {
                if (Array.isArray(wpcScriptRegistry)) {
                    // Enqueues only — w() owns the burst limit for every preload path.
                    for (var pi = 0; pi < wpcScriptRegistry.length; pi++) {
                        var px = wpcScriptRegistry[pi];
                        if (px && px.src) {
                            w(t(px.src, !!px.encoded), ((px.type || "") + "").toLowerCase() === "module" ? "module" : "", px.attributes);
                        }
                    }
                }
            } catch (e) {}
        };
    } catch (e) {}
}();

(function() {
    "use strict";
    var cfg = window.wpcDelayV3Cfg || {};
    if (!cfg.report) {
        return;
    }
    var errs = [], t0 = 0, booted = false, wdSent = false, realInput = 0;
    function flagged(o) {
        if (+cfg.trusted === 1) {
            o.h = realInput ? 1 : 0;
            o.wd = navigator.webdriver === true ? 1 : 0;
            o.r = cfg.r || "";
        }
        return o;
    }
    if (+cfg.trusted === 1) {
        var realInputEvents = [ "pointerdown", "touchstart", "keydown", "click", "wheel" ];
        var realInputSeen = function(e) {
            if (!(e && e.isTrusted)) {
                return;
            }
            realInput = 1;
            realInputEvents.forEach((function(ev) {
                window.removeEventListener(ev, realInputSeen, true);
            }));
        };
        realInputEvents.forEach((function(ev) {
            window.addEventListener(ev, realInputSeen, {
                passive: true,
                capture: true
            });
        }));
    }
    window.addEventListener("wpc-scripts-loaded", (function() {
        booted = true;
        if (wdSent) {
            try {
                // Late-but-successful boot: RETRACT the strike (b:1) so a slow
                // network never demotes a healthy site.
                var rf = new FormData;
                rf.append("action", "wpc_delay_v3_report");
                rf.append("payload", JSON.stringify(flagged({
                    u: location.pathname.slice(0, 120),
                    s: cfg.rs || "",
                    rn: cfg.rn,
                    b: 1
                })));
                if (navigator.sendBeacon) {
                    navigator.sendBeacon(cfg.report, rf);
                }
            } catch (e) {}
        }
    }), {
        once: true
    });
    // Boot watchdog: a gesture started the load but boot never completed —
    // the one aggressive-delay failure the boot-gated beacon can't see.
    // Armed ONLY on aggressive-default pages (cfg.aggr) so every strike is a
    // page the demote fixes; deadline scales with registry size; 2g skipped.
    function wpcWatchdog() {
        if (booted || wdSent || !(window.wpcScriptRegistry || []).length) {
            return;
        }
        wdSent = true;
        try {
            var atf = 0, els = document.body ? document.body.children : [];
            for (var i = 0; i < els.length && i < 30; i++) {
                var r = els[i].getBoundingClientRect ? els[i].getBoundingClientRect() : 0;
                if (r && r.height > 40 && r.top < window.innerHeight) {
                    atf = 1;
                    break;
                }
            }
            var fd = new FormData;
            fd.append("action", "wpc_delay_v3_report");
            fd.append("payload", JSON.stringify(flagged({
                u: location.pathname.slice(0, 120),
                s: cfg.rs || "",
                rn: cfg.rn,
                e: errs.slice(0, 3),
                b: 0,
                atf: atf,
                n: (window.wpcScriptRegistry || []).length,
                ld: window.__wpcLateDropped | 0
            })));
            if (navigator.sendBeacon) {
                navigator.sendBeacon(cfg.report, fd);
            }
        } catch (e) {}
    }
    [ "pointerdown", "pointermove", "keydown", "touchstart", "wheel", "scroll", "mousemove" ].forEach((function(ev) {
        window.addEventListener(ev, (function(e) {
            if (!t0 && e && e.isTrusted) {
                t0 = Date.now();
                var c = navigator.connection;
                if (+cfg.aggr === 1 && !(c && /(^|-)2g/.test(String(c.effectiveType || "")))) {
                    setTimeout(wpcWatchdog, Math.min(15e3 + 400 * (window.wpcScriptRegistry || []).length, 45e3));
                }
            }
        }), {
            once: true,
            passive: true,
            capture: true
        });
    }));
    function rec(ev) {
        if (errs.length >= 10) {
            return;
        }
        var m = String(ev && ev.message || "");
        if (!m) {
            return;
        }
        errs.push({
            m: m.slice(0, 180),
            f: String(ev && ev.filename || "").slice(0, 160)
        });
    }
    window.addEventListener("error", rec);
    window.addEventListener("wpc-scripts-loaded", (function() {
        setTimeout((function() {
            window.removeEventListener("error", rec);
            // Watchdog already reported this pageview (and the boot listener
            // retracted) — a second errs send would double-count every error.
            if (wdSent) {
                return;
            }
            if (!errs.length && !t0) {
                return;
            }
            try {
                var fd = new FormData;
                fd.append("action", "wpc_delay_v3_report");
                fd.append("payload", JSON.stringify(flagged({
                    u: location.pathname.slice(0, 120),
                    s: cfg.rs || "",
                    rn: cfg.rn,
                    e: errs,
                    d: t0 ? Date.now() - t0 : 0,
                    n: (window.wpcScriptRegistry || []).length,
                    ld: window.__wpcLateDropped | 0
                })));
                if (navigator.sendBeacon) {
                    navigator.sendBeacon(cfg.report, fd);
                }
            } catch (e) {}
        }), 4e3);
    }), {
        once: true
    });
})();

(function() {
    "use strict";
    if (window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.cssOnly === 1) return; // v7.23.15 — cssOnly: no replay, nothing to respond to
    var done = false, pending = null, replayQueue = [];
    // v7.10.617 — pointer bookkeeping for the parked-hover replay below. Touch input
    // has no hover concept, so any touchstart stands the whole belt down.
    var lastPointer = null, touchSeen = false;
    try {
        document.addEventListener("mousemove", function(e) {
            lastPointer = { x: e.clientX, y: e.clientY };
        }, { capture: true, passive: true });
        document.addEventListener("touchstart", function() {
            touchSeen = true;
            lastPointer = null;
        }, { capture: true, passive: true });
    } catch (e) {}
    // v7.10.565 — THE FIRST CLICK ON A DROPDOWN PARENT NAVIGATED. A submenu parent is an
    // <a href>, and the site's own nav script cancels its default action — but that script is
    // in the delay lane, so the very click that starts the replay finds nothing bound and the
    // browser follows the link. Receipt: cold first click, WPC off -> submenu opens, no
    // navigation; WPC on -> navigated to /pricing/. Hold the default action for exactly as
    // long as it takes the real handler to appear, then hand it the click.
    // v7.10.608 — every clause above required an <a>, but Elementor's mobile hamburger is
    // <div class="elementor-menu-toggle" role="button" aria-expanded="false">. It never matched,
    // so the first tap was neither held nor replayed and the mobile menu simply did nothing.
    // Verified identical markup across Elementor sites.
    var menuFix = !!(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.menuFix === 1);
    var wpcTapNavOnce = !!(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.tapNavOnce === 1);
    var clickSkip = !!(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.clickSkip === 1);
    var statelessToggleSelector = ".site-navigation-toggle, .oxy-menu-toggle";
    var queueCohort = !!(window.wpcDelayV3Cfg && (+window.wpcDelayV3Cfg.scriptQueue > 0 || +window.wpcDelayV3Cfg.releaseAfterQueue > 0));
    var queueToggleSelector = ".mobile_nav > .mobile_menu_bar";
    var menuToggleSelector = ".menu-item-has-children > a, li[aria-haspopup] > a, a[aria-haspopup], a[aria-expanded], .elementor-menu-toggle, [role=button][aria-expanded], button[aria-expanded], .menu-toggle, .navbar-toggler" + (menuFix ? ", " + statelessToggleSelector : "") + (queueCohort ? ", " + queueToggleSelector : "");
    var popupInterimOn = !(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.popupInterim === 0);
    var popupActionSelector = popupInterimOn ? window.wpcElementorActionSelector : "a[href^='#elementor-action']";
    var lightboxSelector = "a[data-elementor-open-lightbox=yes], a[data-elementor-open-lightbox=default], a[data-elementor-lightbox-slideshow], a.glightbox, a.fancybox, a.lightbox, a[data-fancybox]";
    var lightboxHold = !!(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.lightboxHold === 1);
    var heldActionSelector = "a.ajax_add_to_cart, a[href='#'], a[href^='#'][role=button]" + (lightboxHold ? ", " + lightboxSelector : "");
    var wpcClickAlreadyBound = function(el, own) {
        if (el.getAttribute("onclick")) { return true; }
        var jq = window.jQuery;
        if (!jq || typeof jq._data !== "function") { return false; }
        for (var n = el; n && n.nodeType === 1 || n === document; n = n === document ? null : (n.parentNode || document)) {
            var evs = null;
            try { evs = jq._data(n, "events"); } catch (e) {}
            var list = evs && evs.click;
            if (!list) { continue; }
            for (var h = 0; h < list.length; h++) {
                if (!list[h].selector) { if (n === el) { return true; } continue; }
                if (own && !wpcBindOwn(list[h].selector)) { continue; }
                try {
                    if (clickSkip || own) { var c = el.closest(list[h].selector); if (c && n.contains(c)) { return true; } }
                    else if (el.matches(list[h].selector)) { return true; }
                } catch (e) { if (!clickSkip) { return true; } }
            }
        }
        return false;
    };
    var wpcClickServiced = function(t) {
        var rec = window.wpcClickBoundEls;
        if (rec && rec.has(t) || typeof t.onclick === "function" || wpcClickAlreadyBound(t)) { return true; }
        var ctl = null;
        try { ctl = t.closest("a,button,[role=button]"); } catch (e) {}
        if (ctl && ctl !== t && ctl !== document.body && ctl !== document.documentElement
            && (rec && rec.has(ctl) || typeof ctl.onclick === "function" || wpcClickAlreadyBound(ctl))) { return true; }
        if (!window.wpcClickWide) { return false; }
        for (var n = t.parentNode; n && n.nodeType === 1 && n !== document.body && n !== document.documentElement; n = n.parentNode) {
            if (rec && rec.has(n) || typeof n.onclick === "function" || wpcClickAlreadyBound(n)) { return true; }
        }
        return false;
    };
    // v7.10.616 — the replay's success observable. aria-expanded alone misses handlers that
    // toggle only classes, inline styles or hidden on the panel. JS-writable attributes ONLY:
    // computed styles are excluded because used-css media flips change them in exactly this
    // window with no handler involved.
    var scriptsLoadedAt = 0, scriptsLoadedDone = 0, replayTimer = 0;
    var wpcToggleStateSnapshot = function(t, withParent) {
        var s = (t.getAttribute("aria-expanded") || "") + "|" + (t.getAttribute("class") || "");
        if (withParent) {
            try { s += "|" + ((t.parentNode && t.parentNode.getAttribute && t.parentNode.getAttribute("class")) || ""); } catch (e) {}
        }
        try {
            var cid = t.getAttribute("aria-controls");
            var p = cid ? document.getElementById(cid) : t.nextElementSibling;
            if (p && p.nodeType === 1) {
                s += "|" + (p.getAttribute("class") || "") + "|" + (p.getAttribute("style") || "")
                   + "|" + (p.getAttribute("aria-hidden") || "") + (p.hidden ? "H" : "");
            }
        } catch (e) {}
        return s;
    };
    var wpcPopupVisible = function() {
        var out = [], list = [];
        try { list = document.querySelectorAll(".elementor-popup-modal:not([data-wpc-interim])"); } catch (e) {}
        for (var i = 0; i < list.length; i++) {
            var shown = !list[i].hidden;
            if (shown) { try { var cs = window.getComputedStyle(list[i]); shown = cs.display !== "none" && cs.visibility !== "hidden"; } catch (e) {} }
            if (shown) { out.push(list[i]); }
        }
        return out;
    };
    var wpcPopupEffect = function(p) {
        if (p.ua) { return !!p.dispatched; }
        if (p.seen) { return true; }
        var visible = wpcPopupVisible();
        var wasOpen = p.modalId && p.shown.some(function(modal) { return modal.id === p.modalId; });
        var now = wasOpen ? !p.popupToggle || !visible.some(function(modal) { return modal.id === p.modalId; })
            : visible.some(function(modal) {
                return p.shown.indexOf(modal) === -1
                    && (!p.modalId || modal.id.indexOf("elementor-popup-modal-") !== 0 || modal.id === p.modalId);
            });
        if (now) { p.seen = 1; }
        return now;
    };
    var wpcReplayKey = function(p) {
        if (p.pop) { return (wpcPopupEffect(p) ? "1|" : "0|") + location.hash; }
        return p.a !== null
            ? (p.t.getAttribute("aria-expanded") || "") + "|" + (p.t.getAttribute("class") || "")
            : wpcToggleStateSnapshot(p.t, p.stateless);
    };
    window.wpcReplayHeld = function() { return replayQueue.length > 0; };
    var wpcPopupOwed = function(id, fn) {
        var any = false;
        replayQueue.forEach(function(p) {
            if (p.pop && !p.h && (!id || p.modalId === "elementor-popup-modal-" + id)) { any = true; if (fn) { fn(p); } }
        });
        return any;
    };
    window.wpcPopupHoldPending = function(id) { return wpcPopupOwed(id); };
    window.wpcPopupHoldCancel = function(id) { wpcPopupOwed(id, function(p) { p.h = 1; }); };
    var wpcEndReplay = function(p) {
        if (!p) return;
        if (pending === p) pending = null;
        var index = replayQueue.indexOf(p);
        if (index !== -1) replayQueue.splice(index, 1);
        if (!replayQueue.length) { clearTimeout(replayTimer); replayTimer = 0; if (window.wpcOwnersHeld()) window.wpcRestoreOwners(); }
        if (typeof p.w === "function") p.w();
    };
    var wpcReplayRungs = [450, 700, 1000, 1400, 1900];
    var wpcReplayWatchTypes = ["pointerdown", "touchstart", "click", "keydown"];
    var wpcReplayWatch = function(p) {
        if (p.w !== undefined) { return; }
        var mo = null, cap = 0;
        var end = function() {
            clearTimeout(cap);
            for (var i = 0; i < wpcReplayWatchTypes.length; i++) {
                document.removeEventListener(wpcReplayWatchTypes[i], human, true);
            }
            if (mo) { try { mo.disconnect(); } catch (e) {} }
            p.w = 0;
        };
        var human = function(ev) {
            if (replayQueue.indexOf(p) === -1) { end(); return; }
            if (ev.isTrusted === true && p.reached) { p.h = 1; }
        };
        var moved = function() {
            if (replayQueue.indexOf(p) === -1) { end(); return; }
            if (p.settle && wpcReplayKey(p) !== p.key) { p.m = 1; }
        };
        p.w = end;
        try {
            var listen = window.wpcNativeAddEventListener || EventTarget.prototype.addEventListener;
            for (var i = 0; i < wpcReplayWatchTypes.length; i++) {
                listen.call(document, wpcReplayWatchTypes[i], human, { capture: true, passive: true });
            }
            if (typeof MutationObserver === "function") {
                mo = new MutationObserver(moved);
                mo.observe(p.t, { attributes: true, attributeFilter: ["aria-expanded", "class"] });
                if (p.a === null && !p.pop) {
                    var wrap = p.stateless ? p.t.parentNode : null;
                    if (wrap && wrap.nodeType === 1) { mo.observe(wrap, { attributes: true, attributeFilter: ["class"] }); }
                    var cid = p.t.getAttribute("aria-controls"), panel = cid ? document.getElementById(cid) : p.t.nextElementSibling;
                    if (panel && panel.nodeType === 1) { mo.observe(panel, { attributes: true, attributeFilter: ["class", "style", "aria-hidden", "hidden"] }); }
                }
            }
        } catch (e) {}
        cap = setTimeout(end, 20000);
    };
    var wpcBindNamed = window.wpcBindNamed = function(target) {
        var cfg = window.wpcDelayV3Cfg, list = cfg && cfg.menuBindWait;
        if (!Array.isArray(list) || !target || "function" != typeof target.closest) return null;
        for (var i = 0; i < list.length; i++) try {
            var hit = target.closest(list[i]);
            if (hit) return hit;
        } catch (z) {}
        return null;
    };
    var wpcBindOwn = window.wpcBindOwn = function(selector) {
        var cfg = window.wpcDelayV3Cfg, list = cfg && cfg.menuBindWait;
        if (!Array.isArray(list) || "string" != typeof selector) return false;
        var norm = function(s) { return String(s).replace(/\s*([>+~])\s*/g, "$1").replace(/\s+/g, " ").trim(); };
        var parts = selector.split(",").map(norm);
        return parts.some(function(part) {
            return list.some(function(entry) {
                var e = norm(entry);
                return !!e && (part === e || part.length > e.length && part.slice(-e.length) === e && /[ >]/.test(part.charAt(part.length - e.length - 1)));
            });
        });
    };
    var wpcBindOpen = function(target) {
        var named = wpcBindNamed(target);
        return named && !wpcReplayBound({ t: named }) ? named : null;
    };
    var wpcReplayBound = function(p) {
        if (p.ua) { return window.wpcUrlActionBound(p.ua); }
        if (p.pop) {
            var pro = window.elementorProFrontend;
            return !!(pro && pro.modules && pro.modules.popup);
        }
        var recorded = window.wpcClickBoundEls;
        return !!(p.bindSeen || recorded && recorded.has(p.t) || wpcClickAlreadyBound(p.t, !!wpcBindNamed(p.t)));
    };
    var wpcLate = [], wpcLateSeq = 0;
    var wpcCapture = function(opts) { return typeof opts === "boolean" ? opts : !!(opts && opts.capture); };
    window.wpcReplayClickBound = function(owner, fn, opts) {
        if (!owner) return;
        replayQueue.forEach(function(p) {
            if (owner === p.t || !p.bn && (owner === window || owner === document || owner.contains && owner.contains(p.t))) p.bindSeen = 1;
        });
        if (wpcTapNavOnce && fn && (pending || replayQueue.length) && window.wpcDelayedOrigin()) { if (wpcLate.length < 1000) { wpcLate.push({ o: owner, r: fn, c: wpcCapture(opts), n: opts, s: ++wpcLateSeq, off: false }); } else { window.__wpcLateDropped = (window.__wpcLateDropped | 0) + 1; } }
    };
    if (wpcTapNavOnce) {
        window.wpcLateClickOff = function(owner, fn, opts) {
            var c = wpcCapture(opts);
            wpcLate.forEach(function(e) { if (e.o === owner && e.r === fn && e.c === c) { e.off = true; } });
        };
    }
    var wpcDiffFire = function(p) {
        var ev = new MouseEvent("click", { bubbles: true, cancelable: true, view: window, clientX: p.x, clientY: p.y });
        var cur = null, phase = 0, imm = false, nodes = [], jq = window.jQuery, data = jq && typeof jq._data === "function" ? jq._data : null;
        var stopImm = ev.stopImmediatePropagation;
        ev.__wpcReplay = true;
        var def = function(k, get) { try { Object.defineProperty(ev, k, { get: get, configurable: true }); } catch (e) {} };
        def("target", function() { return p.t; });
        def("currentTarget", function() { return cur; });
        def("eventPhase", function() { return phase; });
        ev.stopImmediatePropagation = function() { imm = true; return stopImm.call(this); };
        for (var n = p.t; n; n = n.parentNode) { nodes.push(n); }
        nodes.push(window);
        var run = function(fn, self) { try { return fn.call(self, ev); } catch (e) { setTimeout(function() { throw e; }, 0); } };
        var fire = function(n, capture) {
            cur = n;
            phase = n === p.t ? 2 : capture ? 1 : 3;
            wpcLate.slice().forEach(function(e) {
                if (imm || e.off || e.o !== n || e.c !== capture || e.s <= p.sq || p.fd.has(e) || e.n && e.n.signal && e.n.signal.aborted) { return; }
                try { if (data && data(n, "handle") === e.r) { return; } } catch (x) {}
                p.fd.add(e);
                if (e.n && e.n.once) { e.off = true; }
                if (typeof e.r === "function") { run(e.r, n); } else if (e.r && typeof e.r.handleEvent === "function") { run(e.r.handleEvent, e.r); }
            });
            if (capture || imm) { return; }
            var fn = null, evs = null;
            try { fn = n.onclick; } catch (x) {}
            if (typeof fn === "function" && p.rp.get(n) !== fn) {
                p.rp.set(n, fn);
                if (run(fn, n) === false) { ev.preventDefault(); }
            }
            try { evs = data && (n.nodeType === 1 || n === document || n === window) ? data(n, "events") : null; } catch (x) {}
            var recs = evs && evs.click ? evs.click.slice() : [], undo = [];
            if (!recs.some(function(r) { return !p.fd.has(r); })) { return; }
            recs.forEach(function(r) {
                if (!p.fd.has(r)) { p.fd.add(r); return; }
                var h = r.handler;
                r.handler = function() {};
                undo.push(function() { r.handler = h; });
            });
            try { run(jq.event.dispatch, n); } finally { undo.forEach(function(u) { u(); }); }
        };
        for (var i = nodes.length - 1; i >= 0 && !ev.cancelBubble; i--) { fire(nodes[i], true); }
        for (i = 0; i < nodes.length && !ev.cancelBubble; i++) { fire(nodes[i], false); }
        return ev;
    };
    var wpcReplayDiff = function(p) {
        var ev = wpcDiffFire(p);
        if (ev.defaultPrevented || p.cx) { return ev; }
        var a = p.t.closest ? p.t.closest("a[href]") : null;
        if (a ? wpcCanNavigate({ href: a.getAttribute("href") }) : p.t.closest && p.t.closest("button, input[type=submit]")) { wpcActivate(p); }
        return ev;
    };
    var wpcReplayEvent = function(p) {
        if (wpcTapNavOnce && !p.pop && p.fd) { return wpcReplayDiff(p); }
        var ev = new MouseEvent("click", {
            bubbles: true,
            cancelable: true,
            view: window,
            clientX: p.x,
            clientY: p.y
        });
        ev.__wpcReplay = true;
        p.t.dispatchEvent(ev);
        return ev;
    };
    var wpcEffectScope = function(t) {
        var scope = [], n = t.parentElement, menu = /(^|[^a-z])(menu|nav)/i;
        while (n && n !== document.body && n !== document.documentElement) {
            scope.push(n);
            if (/^(NAV|HEADER)$/.test(n.tagName) || "navigation" === n.getAttribute("role") || menu.test(n.id + " " + n.getAttribute("class"))) { return scope; }
            n = n.parentElement;
        }
        return scope.slice(0, 1);
    };
    var wpcEffectMoved = function(p, recs) {
        var cid = p.t.getAttribute("aria-controls"), panel = cid ? document.getElementById(cid) : p.t.nextElementSibling;
        var scope = wpcEffectScope(p.t);
        for (var i = 0; i < recs.length; i++) {
            var n = recs[i].target, name = recs[i].attributeName;
            if (!n || n.nodeType !== 1 || !(n === p.t || p.t.contains(n) || scope.indexOf(n) !== -1 || panel && panel.nodeType === 1 && (n === panel || panel.contains(n)))) { continue; }
            var now = n.getAttribute(name), was = recs[i].oldValue;
            if ("class" === name ? wpcPreClassKey(now) !== wpcPreClassKey(was) : now !== was) { return true; }
        }
        return false;
    };
    var wpcEffectWatch = function() {
        var recs = [], mo = null;
        try {
            mo = new MutationObserver(function(list) { recs.push.apply(recs, list); });
            mo.observe(document.documentElement, { attributes: true, subtree: true, attributeOldValue: true, attributeFilter: ["class", "style", "aria-expanded", "aria-hidden", "hidden"] });
        } catch (e) { mo = null; }
        return function() {
            if (mo) { recs.push.apply(recs, mo.takeRecords()); mo.disconnect(); mo = null; }
            return recs;
        };
    };
    var wpcCanNavigate = function(p) { return !!p.href && p.href.charAt(0) !== "#" && p.href.indexOf("javascript:") !== 0; };
    var wpcActivate = function(p) {
        var click = new MouseEvent("click", { bubbles: true, cancelable: true, view: window, clientX: p.x, clientY: p.y });
        click.__wpcActivate = true;
        try { p.t.dispatchEvent(click); } catch (e) {}
    };
    if (wpcTapNavOnce) { (window.wpcNativeAddEventListener || EventTarget.prototype.addEventListener).call(window, "click", function(e) { if (e.__wpcActivate) { e.stopImmediatePropagation(); } }, true); }
    var wpcDispatchReplayClick = function(p) {
        p.key = wpcReplayKey(p);
        var wasBound = wpcReplayBound(p);
        var body = document.body, bodyClass = body && body.className;
        wpcReplayWatch(p);
        p.dispatched = 1;
        p.n = (p.n || 0) + 1;
        p.last = Date.now();
        var take = wpcTapNavOnce && !p.pop ? wpcEffectWatch() : null;
        try {
            var ev = wpcReplayEvent(p);
            if (take) { var recs = take(); if (wpcEffectMoved(p, recs) || wpcCanNavigate(p)) { p.m = 1; } }
            p.reached = !p.pop && (!p.href && ev.defaultPrevented || body && body.className !== bodyClass);
            p.settle = wasBound || p.reached;
            if (wpcReplayKey(p) !== p.key) { p.m = 1; }
        } catch (e) {}
    };
    var wpcScheduleReplay = function(delay) {
        if (!replayTimer && replayQueue.length) replayTimer = setTimeout(function() {
            replayTimer = 0;
            replayQueue.slice().forEach(wpcVerifyReplayedToggle);
            wpcScheduleReplay(50);
        }, delay);
    };
    var wpcEarlySet = window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.menuEarly;
    if (Array.isArray(wpcEarlySet) && wpcEarlySet.length) window.wpcEarlyTapReplay = function(target) {
        if (!target || done) return;
        var p = replayQueue.find(function(held) { return held.t === target || held.t.contains(target) || target.contains(held.t); }) || pending;
        if (!p || !p.t || !p.t.isConnected || !(p.t === target || p.t.contains(target) || target.contains(p.t))) { return; }
        if (p.h || p.m) { return; }
        if (!p.pop && wpcBindNamed(p.t) && !wpcReplayBound(p)) { return; }
        if (p.tog && wpcToggleStateSnapshot(p.t, p.stateless) !== p.s) {
            wpcEndReplay(p);
            return;
        }
        if (p.tog || p.pop) {
            if (p.ua && !wpcReplayBound(p)) { return; }
            if (!p.dispatched) wpcDispatchReplayClick(p);
        } else {
            wpcEndReplay(p);
            try { wpcReplayEvent(p); } catch (e) {}
        }
    };
    var wpcVerifyReplayedToggle = function(p) {
        if (!p.t.isConnected || p.h || p.m || p.pop && wpcPopupEffect(p)) { wpcEndReplay(p); return; }
        if (typeof WPC_V6 !== "undefined" && WPC_V6) {
            try { if (window.wpcV6 && window.wpcV6.menuServiced(p)) { wpcEndReplay(p); return; } } catch (e) {}
        }
        var now = Date.now(), afterLoad = scriptsLoadedDone && now - scriptsLoadedAt;
        if (p.nativeUntil && wpcReplayKey(p) !== p.nativeKey || p.bn && p.dispatched && !p.pop || p.dispatched && (p.settle || p.a !== null && !p.pop) && wpcReplayKey(p) !== p.key || p.n > wpcReplayRungs.length) {
            wpcEndReplay(p);
            return;
        }
        if (p.nativeUntil && now >= p.nativeUntil) p.nativeUntil = 0;
        var aria = p.t.getAttribute("aria-expanded"), bound = wpcReplayBound(p);
        var canNavigate = p.href && p.href.charAt(0) !== "#" && p.href.indexOf("javascript:") !== 0;
        var waitsForBind = canNavigate && !p.stateless && p.a === null && aria === null && !bound;
        if (now - p.at >= 20000 || scriptsLoadedDone && afterLoad >= 12000 || waitsForBind && scriptsLoadedDone && afterLoad >= 1500) {
            wpcEndReplay(p);
            if (waitsForBind && !p.dispatched) {
                if (wpcTapNavOnce) { try { wpcReplayEvent(p); } catch (e) {} }
                else { try { location.href = p.href; } catch (e) {} }
            }
            return;
        }
        var beforeLoad = p.pop ? bound : window.__wpcParkedSrcReleased
            && (bound || p.a === null && aria !== null) && !(Array.isArray(wpcEarlySet) && wpcEarlySet.length);
        var laneReady = p.ua ? bound : scriptsLoadedDone || beforeLoad && !(wpcTapNavOnce && canNavigate);
        var bindHold = !p.pop && !bound && !(scriptsLoadedDone && afterLoad >= 10000) && !!wpcBindNamed(p.t);
        var next = Math.max(p.nativeUntil || 0, p.dispatched ? (p.settle ? p.last + 450 : bound ? 0 : p.last + wpcReplayRungs[p.n - 1]) : p.at + 60);
        if (laneReady && !waitsForBind && !bindHold && now >= next && (bound || (p.n || 0) < wpcReplayRungs.length)) {
            if (!p.ua) done = true;
            wpcDispatchReplayClick(p);
        }
    };
    var wpcMenuLiveTap = function(t) {
        return "function" == typeof window.wpcMenuLiveTap && window.wpcMenuLiveTap(t);
    };
    // The browser toggles a <details> by itself on a tap of its first <summary>: never held, never fired again (a summary with aria-expanded or aria-controls is a disclosure a script manages; a tap on a link or control inside it is that element's own).
    var wpcNativeSummary = function(t) {
        try {
            var s = t.closest("summary"), d = s && s.parentNode;
            if (!d || d.tagName !== "DETAILS" || s.hasAttribute("aria-expanded") || s.hasAttribute("aria-controls")) { return false; }
            for (var n = t; n && n !== s; n = n.parentNode) { if (n.matches && n.matches("a[href], button, input, select, textarea, label")) { return false; } }
            for (var i = 0; i < d.children.length; i++) { if (d.children[i].tagName === "SUMMARY") { return d.children[i] === s; } }
        } catch (e) {}
        return false;
    };
    var wpcHoldClick = (function(ev) {
        if (typeof WPC_V7 !== "undefined" && WPC_V7) {
            try { if (window.wpcV7DOM && window.wpcV7DOM.tap) { window.wpcV7DOM.tap(ev); } } catch (e) {}
        }
        if (done && !replayQueue.length || ev.__wpcReplay || ev.isTrusted === false || ev.__wpcInterim) {
            return;
        }
        if (wpcMenuLiveTap(ev.target)) {
            return;
        }
        // Modified clicks are the user addressing the BROWSER (new tab, download, save) —
        // never ours to hold.
        if (ev.button || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey || ev.defaultPrevented) {
            return;
        }
        var t = ev.target;
        if (!t || !t.closest) {
            return;
        }
        var held = replayQueue.find(function(p) { return p.t === t || p.t.contains(t); });
        if (held) {
            if (held.pop || held.href && !wpcReplayBound(held)) ev.preventDefault();
            wpcCheckNativeReplayEffect(held);
            return;
        }
        if (wpcNativeSummary(t)) {
            return;
        }
        var tog = null;
        var pop = null, popupAction = "", modalId = "", popupToggle = false, urlActionName = "";
        try {
            pop = t.closest(popupActionSelector);
            if (!popupInterimOn) {
                popupAction = pop ? decodeURIComponent(pop.getAttribute("href") || "") : "";
                if (!/(?:^#elementor-action:|&)action=popup:open(?:&|$)/.test(popupAction)) pop = null;
            } else {
                var urlAction = pop ? window.wpcElementorAction(pop) : null;
                popupAction = urlAction ? urlAction.href : "";
                if (!urlAction) { pop = null; }
                else if (urlAction.name !== "popup:open") {
                    if (window.wpcUrlActionBound(urlAction.name)) { pop = null; } else { urlActionName = urlAction.name; }
                }
            }
        } catch (e) { pop = null; }
        if (pop && !urlActionName) try {
            var encodedSettings = /(?:^|&)settings=([^&]+)/.exec(popupAction);
            var settings = encodedSettings && JSON.parse(atob(encodedSettings[1]));
            if (settings && settings.id) modalId = "elementor-popup-modal-" + settings.id;
            popupToggle = !!(settings && settings.toggle);
        } catch (e) {}
        if (!pop) { try { tog = t.closest(menuToggleSelector) || wpcBindOpen(t); } catch (e) {} }
        if (!tog && !pop && (done || replayQueue.length)) return;
        if (!tog && !pop && (clickSkip && wpcClickServiced(t) || window.wpcEarlyAnswered && window.wpcEarlyAnswered(t))) {
            return;
        }
        // v7.10.608 — Elementor writes aria-expanded="false" into the SERVER markup, so its
        // presence proves nothing about binding. Record the VALUE and decide later on whether it
        // CHANGED — an outcome test, not a capability test.
        var ariaExpandedAtClick = tog ? tog.getAttribute("aria-expanded") : null;
        var stateless = false;
        try { stateless = !!(tog && ariaExpandedAtClick === null && (menuFix && tog.matches(statelessToggleSelector) || queueCohort && tog.matches(queueToggleSelector))); } catch (e) {}
        var act = null;
        if (!tog && !pop && !scriptsLoadedDone) {
            try { act = t.closest(heldActionSelector); } catch (e) {}
            if (!clickSkip && act && wpcClickAlreadyBound(act)) { act = null; }
        }
        if (!tog && !act && !pop && t.closest("a[href], input, textarea, select, label, [contenteditable]")) {
            return;
        }
        // A click on a form's submit button is never recorded for replay: the real click already
        // submitted the form (its default action, or the form script's own handler), so a replay
        // submits it a second time. Ticket 11945: SureForms' <button id="srfm-submit-btn"> has no
        // type (= submit); on a cold first visit the real click sent the form, the replay ~60 ms
        // after wpc-scripts-loaded sent it again with the already-used reCAPTCHA token, and Google
        // answered timeout-or-duplicate ("Google reCAPTCHA verification failed"). This relies on
        // the form's submit handler running at parse: SureForms is kept eager by the form-family
        // keep (js_delay_v3.class.php) because, delayed, the replay was the only thing that
        // delivered a v3 or captcha-less SureForms submit. The button's own type and form owner
        // decide (type="submit", missing or invalid; inside the form or tied to it by form="…");
        // type="button" and type="reset" keep the replay, as do toggles.
        var submitButton = tog || act || pop ? null : t.closest("button");
        if (submitButton && submitButton.type === "submit" && submitButton.form) {
            return;
        }
        if (tog || act || pop) {
            ev.preventDefault();
        }
        var anchor = pop || tog && tog.tagName === "A" && tog;
        if (anchor && !anchor.__wpcReplayHold) {
            anchor.__wpcReplayHold = 1;
            (window.wpcNativeAddEventListener || EventTarget.prototype.addEventListener).call(anchor, "click", function(replayed) {
                if (replayed.__wpcReplay) {
                    if (!wpcTapNavOnce) { replayed.preventDefault(); }
                    else if (!wpcCanNavigate({ href: anchor.getAttribute("href") })) { Event.prototype.preventDefault.call(replayed); }
                }
            });
        }
        if (act) {
            setTimeout(function() {
                if (done || !pending || pending.t !== act || pending.m) { return; }
                done = true;
                var held = pending;
                pending = null;
                if ((act.getAttribute("href") || "").charAt(0) === "#") { return; }
                if (lightboxHold) {
                    var lightbox = false;
                    try { lightbox = act.matches(lightboxSelector); } catch (e) {}
                    if (lightbox && !wpcClickAlreadyBound(act)) { return; }
                }
                if (wpcTapNavOnce && held.fd) { try { wpcReplayEvent(held); } catch (e) {} return; }
                try {
                    var late = new MouseEvent("click", { bubbles: true, cancelable: true, view: window, clientX: ev.clientX, clientY: ev.clientY });
                    late.__wpcReplay = true;
                    act.dispatchEvent(late);
                } catch (e) {}
            }, 12000);
        }
        pending = {
            t: tog || act || pop || t,
            at: Date.now(),
            x: ev.clientX,
            y: ev.clientY,
            tog: tog ? 1 : 0,
            pop: pop ? 1 : 0,
            ua: urlActionName,
            modalId: modalId,
            popupToggle: popupToggle,
            shown: pop ? wpcPopupVisible() : [],
            a: ariaExpandedAtClick,
            stateless: stateless,
            bn: wpcBindNamed(tog || act || pop || t) ? 1 : 0,
            s: tog ? wpcToggleStateSnapshot(tog, stateless) : "",
            fd: wpcTapNavOnce && !pop ? new WeakSet() : null,
            rp: wpcTapNavOnce && !pop ? new WeakMap() : null,
            sq: wpcLateSeq,
            // v7.10.636 — a click the page already serviced must not be replayed: thepttv
            // warm profile, click toggled repeat ON, the +60ms one-shot toggled it OFF.
            // v7.10.639 — but the .636 discriminator (lane STARTED at capture) over-reached:
            // the lane starts at load+150ms on evidenced visits while handlers only exist
            // once it FINISHES, so every fast click in that ~1s gap was captured, stood
            // down, and LOST (thepttv live receipt: warm click@1030, scripts-loaded@1262,
            // no replay ever fired). Key on lane COMPLETION: the jQuery-ready replay runs
            // handlers synchronously in the same task that dispatches wpc-scripts-loaded,
            // so completed-at-capture proves ready-bound handlers saw the original click.
            j: scriptsLoadedDone,
            href: tog ? tog.getAttribute("href") : ""
        };
        if (typeof WPC_V6 !== "undefined" && WPC_V6) {
            pending.v6 = (function() { try { return window.wpcV6 ? window.wpcV6.menuNote(tog || act || t) : null; } catch (e) { return null; } })();
        }
        if (tog || pop) {
            replayQueue.push(pending);
            wpcCheckNativeReplayEffect(pending);
            wpcScheduleReplay(60);
        }
        if (!pop && wpcTapNavOnce) { wpcNativeRanOnce(ev, pending); }
    });
    function wpcWrapHandlers(target, mark, p) {
        var undo = [], jq = window.jQuery, data = jq && typeof jq._data === "function" ? jq._data : null;
        var wrap = function(el) {
            var fn = null, evs = null;
            try { fn = el.onclick; } catch (e) {}
            if (typeof fn === "function") {
                p.rp.set(el, fn);
                var wrapper = function() { var r = fn.apply(this, arguments); if (r === false) { mark(); } return r; };
                try { el.onclick = wrapper; undo.push(function() { if (el.onclick === wrapper) { el.onclick = fn; } }); } catch (e) {}
            }
            try { evs = data && (el.nodeType === 1 || el === document || el === window) ? data(el, "events") : null; } catch (e) {}
            if (evs && evs.click) { evs.click.forEach(function(rec) { p.fd.add(rec); }); }
        };
        for (var n = target; n; n = n.parentNode) { wrap(n); }
        wrap(window);
        return function() { for (var i = 0; i < undo.length; i++) { try { undo[i](); } catch (e) {} } };
    }
    function wpcNativeRanOnce(ev, p) {
        var cancel = 0, nativePrevent = ev.preventDefault;
        var mark = function() { cancel = 1; };
        ev.preventDefault = function() { mark(); return nativePrevent.apply(this, arguments); };
        var undo = wpcWrapHandlers(ev.target, mark, p);
        setTimeout(function() {
            delete ev.preventDefault;
            undo();
            if (cancel) { p.cx = 1; }
        }, 0);
    }
    function wpcCheckNativeReplayEffect(p) {
        var before = wpcReplayKey(p);
        if (wpcReplayBound(p)) {
            p.nativeKey = before;
            p.nativeUntil = Date.now() + 250;
        }
        setTimeout(function() {
            if (replayQueue.indexOf(p) !== -1 && wpcReplayKey(p) !== before) { p.m = 1; }
        }, 0);
    }
    document.addEventListener("click", wpcHoldClick, true);
    if (window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.submitHold === 1) {
        var wpcSubmitHeld = [], wpcSubmitTimer = 0;
        var wpcSubmitRelease = function() {
            try { window.wpcStartDelayed && window.wpcStartDelayed.wpcKeepTypedRestore && window.wpcStartDelayed.wpcKeepTypedRestore(); } catch (x) {}
            clearTimeout(wpcSubmitTimer);
            wpcSubmitTimer = 0;
            var list = wpcSubmitHeld.splice(0);
            for (var i = 0; i < list.length; i++) {
                var form = list[i].form, submitter = list[i].submitter;
                if (!form || !form.isConnected) { continue; }
                try { window.wpcStartDelayed && window.wpcStartDelayed.wpcKeepTypedSubmit && window.wpcStartDelayed.wpcKeepTypedSubmit(form); } catch (x) {}
                form.__wpcResubmit = 1;
                try {
                    var proto = typeof HTMLFormElement !== "undefined" ? HTMLFormElement.prototype : null;
                    var resubmit = proto && typeof proto.requestSubmit === "function" ? proto.requestSubmit : form.requestSubmit;
                    if (typeof resubmit === "function") {
                        try { resubmit.call(form, submitter || undefined); } catch (e) { resubmit.call(form); }
                    } else if (submitter && typeof submitter.click === "function") {
                        submitter.click();
                    } else {
                        (proto && typeof proto.submit === "function" ? proto.submit : form.submit).call(form);
                    }
                } catch (e) {}
                form.__wpcResubmit = 0;
            }
        };
        document.addEventListener("submit", function(ev) {
            var form = ev.target;
            if (!form || form.tagName !== "FORM" || ev.defaultPrevented || ev.isTrusted === false || form.__wpcResubmit || scriptsLoadedDone) { return; }
            if (String(form.getAttribute("method") || "").toLowerCase() !== "post") { return; }
            var registry = window.wpcScriptRegistry;
            if (!Array.isArray(registry) || !registry.length) { return; }
            ev.preventDefault();
            ev.stopImmediatePropagation();
            if (!wpcSubmitHeld.some(function(held) { return held.form === form; })) {
                wpcSubmitHeld.push({ form: form, submitter: ev.submitter || null });
            }
            if (!wpcSubmitTimer) { wpcSubmitTimer = setTimeout(wpcSubmitRelease, +window.wpcDelayV3Cfg.submitHoldMs > 0 ? +window.wpcDelayV3Cfg.submitHoldMs : 3000); }
            if (typeof window.wpcStartDelayed === "function") { window.wpcStartDelayed("gesture"); }
        }, true);
        window.addEventListener("wpc-scripts-loaded", wpcSubmitRelease);
    }
    function wpcPreClassKey(c) {
        return String(c || "").split(/\s+/).filter(function(k) { return k && !/^wpc-|^elementor-invisible$|^(?:no-)?js$|lazy|loaded|sticky|hover|focus|aos|animat|visible|in-?view|fade|ready|appear|reveal|scroll/i.test(k); }).sort().join(" ");
    }
    function wpcPreStyleKey(c) {
        var o = "", r = /(?:^|;)\s*(display|visibility)\s*:\s*([^;]*)/gi, x;
        while ((x = r.exec(c || ""))) { o += x[1].toLowerCase() + ":" + x[2].replace(/\s+/g, "").toLowerCase() + ";"; }
        return o;
    }
    function wpcPreSig(f) {
        return f.ae + "|" + wpcPreClassKey(f.cls) + (f.p ? "|" + wpcPreClassKey(f.p.c) + "|" + f.p.h + "|" + f.p.a + "|" + wpcPreStyleKey(f.p.s) : "");
    }
    function wpcPreLive(t) {
        var f = { ae: t.getAttribute("aria-expanded") || "", cls: t.getAttribute("class") || "", p: null }, c = t.getAttribute("aria-controls"), p = c ? document.getElementById(c) : t.nextElementSibling;
        if (p && p.nodeType === 1) { f.p = { c: p.getAttribute("class") || "", h: p.hidden ? "H" : "", a: p.getAttribute("aria-hidden") || "", s: p.getAttribute("style") || "" }; }
        return f;
    }
    function wpcPreRec(s) {
        var q = String(s).split("|");
        if (q.length === 2) { return { ae: q[0], cls: q[1], p: null }; }
        if (q.length === 5) { return { ae: q[0], cls: q[1], p: { c: q[2], h: /H$/.test(q[4]) ? "H" : "", a: q[4].replace(/H$/, ""), s: q[3] } }; }
        return null;
    }
    function wpcPreMoved(m) {
        try {
            for (var i = 0; m && i + 1 < m.length; i += 2) {
                var t = m[i], r = t && t.nodeType === 1 ? wpcPreRec(m[i + 1]) : null;
                if (!r) { continue; }
                var l = wpcPreLive(t);
                if (!l.p || !r.p) { r.p = l.p = null; }
                if (wpcPreSig(r) !== wpcPreSig(l)) { return true; }
            }
        } catch (e) {}
        return false;
    }
    try {
        var wpcPreClick = window.wpcPreBootClick;
        window.wpcPreBootClick = null;
        if (wpcPreClick && wpcPreClick.ev && wpcPreClick.ev.target && wpcPreClick.ev.target.isConnected && performance.now() - wpcPreClick.t <= (window.wpcDelayV3Cfg && 1 === +window.wpcDelayV3Cfg.tapAfterChain ? 8e3 : 1500)
            && (window.pageYOffset || 0) === wpcPreClick.y && !(wpcPreClick.ev.target.closest && wpcPreClick.ev.target.closest(".elementor-menu-toggle")) && !wpcMenuLiveTap(wpcPreClick.ev.target)) {
            window.wpcPreTapEv = wpcPreClick.ev;
            var wpcPreTog = wpcPreClick.ev.target.closest(menuToggleSelector), wpcPreServiced = false, wpcPreAt = wpcPreClick.m || [];
            for (var wpcPreI = 0; wpcPreTog && wpcPreI + 1 < wpcPreAt.length; wpcPreI += 2) {
                if (wpcPreAt[wpcPreI] === wpcPreTog) { wpcPreServiced = wpcPreAt[wpcPreI + 1] !== wpcToggleStateSnapshot(wpcPreTog, false); break; }
            }
            if (!wpcPreTog && wpcPreMoved(wpcPreAt)) { wpcPreServiced = true; }
            if (!wpcPreServiced) { wpcHoldClick(wpcPreClick.ev); }
        }
    } catch (e) {}
    window.addEventListener("wpc-scripts-loaded", (function() {
        scriptsLoadedAt = Date.now();
        scriptsLoadedDone = 1;
        if (replayQueue.length) {
            wpcScheduleReplay(0);
        } else {
            var fire = function() {
                if (replayQueue.length) return;
                done = true;
                var p = pending;
                wpcEndReplay(p);
                if (!p || !p.t || !p.t.isConnected || p.j || p.m) return;
                try { wpcReplayEvent(p); } catch (e) {}
            };
            var deferred = false;
            if (typeof WPC_V6 !== "undefined" && WPC_V6) {
                try {
                    deferred = window.wpcV6 && pending && window.wpcV6.menuDefer(pending, function(p) {
                        if (pending === p) setTimeout(fire, 60);
                    }, function() { done = true; });
                } catch (e) {}
            }
            if (!deferred) setTimeout(fire, 60);
        }

        // v7.10.617 — PARKED-POINTER HOVER REPLAY (the hover twin of the click replay).
        // A first gesture that ENDS on a menu parent is swallowed: the lane executes and
        // hover handlers bind under a resting cursor, no new mouseenter ever fires, and
        // the dropdown stays shut until the user leaves and re-enters (receipt 2026-07-30:
        // parked 8s, never opened; this sequence opened it). Menu parents only; real-mouse
        // pointers only; every rung re-checks and stops the moment the menu is open. The
        // small-delta mousemove pair arms SmartMenus' real-mouse detection.
        // v7.10.618 — MENU REGISTRATION REPLAY. Field fingerprint (staging 2026-07-30,
        // James's console): Elementor Pro constructed, every chunk fetched, nothing thrown —
        // but its handler registration missed the one-shot elementor/frontend/init, so the
        // nav widget never got SmartMenus (menu dead to hover AND click). Outcome gate only:
        // nav widgets present + SmartMenus lib loaded + init already fired + NO wired menu.
        // Healthy pages are wired and can never double-fire. Verified live: the replay wired
        // the actual failing tab. NOTE: the elementsHandlers registry never lists nav-menu
        // even on healthy loads — it must not be part of any gate.
        // v7.10.636 — first rung 2500->1200 (hawkeye trace: lane done ~1.3s, then a dead
        // ~3s gap that was exactly this ladder's first rung; healthy sites are wired well
        // before 1200 so the ul.sm stop still protects them).
        // v7.10.637 — first rung 1200->400 (hawkeye floor probe 2026-07-31: gate
        // preconditions all pass at scripts-loaded+50 and registration wires the menu;
        // the 1200ms wait was pure designed-in latency for a menu that NEVER self-wires).
        // 400 is the timing .636 already shipped for a pending tap — same gate, same
        // exposure; the special case is subsumed by the first rung and removed (two
        // concurrent attempts at +400 would double-trigger init). A premature attempt
        // on a slow-booting healthy site is caught by the retry rungs + ul.sm stop.
        var navMenuRungDelays = [400, 1200, 2500, 5000, 9000];
        var wpcNavMenuInitRung = function(i) {
            var stop = false;
            try {
                // v7.21.364 — never race the native boot: our dispatch at 1583ms vs
                // Elementor's own handler-chunk dispatch at 2102ms double-bound the
                // toggle. A rung before replay-complete+settle re-schedules itself.
                try { window.wpcWrapRunReadyTrigger && window.wpcWrapRunReadyTrigger(); } catch (e0) {}
                var readyTriggerWait = window.wpcReadyTriggerVerdict ? window.wpcReadyTriggerVerdict() : 0;
                if (readyTriggerWait === -1) { return; }
                if (readyTriggerWait > 0
                    || !window.wpcScriptsLoadedAt || (performance.now() - window.wpcScriptsLoadedAt) < 1200) {
                    // BOUNDED: a replay that died before wpc-scripts-loaded must never
                    // leave this rung re-arming forever (pre-.364 the ladder always
                    // terminated). 30s from the first rung, then stop for good.
                    if (!window.wpcNavMenuLadderStartedAt) { window.wpcNavMenuLadderStartedAt = performance.now(); }
                    if (performance.now() - window.wpcNavMenuLadderStartedAt > 30000) { return; }
                    if (i + 1 < navMenuRungDelays.length) {
                        setTimeout((function() { wpcNavMenuInitRung(i + 1); }), navMenuRungDelays[i + 1] - navMenuRungDelays[i]);
                    } else {
                        setTimeout((function() { wpcNavMenuInitRung(i); }), 1500);
                    }
                    return;
                }
                var navs = document.querySelectorAll(".elementor-widget-nav-menu");
                if (!navs.length || !window.jQuery || !jQuery.fn || !jQuery.fn.smartmenus
                    || !window.elementorFrontend || !elementorFrontend.hooks
                    || !elementorFrontend.elementsHandler || !elementorFrontend.elementsHandler.runReadyTrigger) {
                    stop = !navs.length;
                } else if (document.querySelector("ul.sm,[id^=sm-]")) {
                    stop = true;
                } else {
                    // v7.21.364 — was a blanket trigger: every already-run registrar re-ran
                    // and re-registered element_ready hooks (one of four toggle click binds)
                    try { window.wpcFireMissedElementorInitHandlers && window.wpcFireMissedElementorInitHandlers(); } catch (e) {}
                    setTimeout((function() {
                        try {
                            for (var k = 0; k < navs.length; k++) {
                                window.wpcRunReadyTriggerForElement && window.wpcRunReadyTriggerForElement(navs[k]);
                            }
                        } catch (e) {}
                    }), 300);
                }
            } catch (e) {
                stop = true;
            }
            if (!stop && i + 1 < navMenuRungDelays.length) {
                setTimeout((function() { wpcNavMenuInitRung(i + 1); }), navMenuRungDelays[i + 1] - navMenuRungDelays[i]);
            }
        };
        setTimeout((function() { wpcNavMenuInitRung(0); }), navMenuRungDelays[0]);

        // v7.21.33 — LATE-LISTENER INIT DIFF-REPLAY (generalizes .618 beyond nav-menu).
        // Field receipt: Elementor eager (promotion) + Essential Addons Simple Menu delayed
        // -> the widget registers elementor/frontend/init AFTER the one-shot fired, its
        // element_ready handlers never attach, the mobile hamburger is inert. Diff the
        // listeners on window against the lane-start snapshot: only the NEW ones missed
        // the event, so only they are invoked (no double-init of anything that already
        // ran). While they run, their frontend/element_ready registrations are recorded
        // and ONLY those widget types get runReadyTrigger — never the whole page.
        setTimeout((function() {
            try {
                // v7.21.364 — the lane-start snapshot could not see a native fire that
                // happened mid-replay after a late registrar registered, so this belt
                // re-invoked handlers that had already run (one of four toggle binds).
                // The shared diff-fire owns the ran-set now; this belt keeps only its
                // targeted runReadyTrigger of the widget types the late handlers register.
                var missedWidgetNames = window.wpcFireMissedElementorInitHandlers ? window.wpcFireMissedElementorInitHandlers() : [];
                if (!missedWidgetNames.length) { return; }
                // v364: invoking missed registrars is safe anytime (they never ran);
                // DISPATCHING element_ready is not — wait out the native boot first.
                var wpcWidgetDispatchDelay = function() {
                    return window.wpcScriptsLoadedAt ? Math.max(60, 1200 - (performance.now() - window.wpcScriptsLoadedAt)) : 1200;
                };
                var retriggerTries = 0;
                var wpcRetriggerMissedWidgets = (function() {
                    try {
                        var verdictWait = window.wpcReadyTriggerVerdict ? window.wpcReadyTriggerVerdict() : 0;
                        if (verdictWait === -1) { return; }
                        if (verdictWait > 0) {
                            if (retriggerTries++ < 8) { setTimeout(wpcRetriggerMissedWidgets, verdictWait); }
                            return;
                        }
                        var seenWidgetTypes = {};
                        for (var nameIndex = 0; nameIndex < missedWidgetNames.length; nameIndex++) {
                            var widgetType = String(missedWidgetNames[nameIndex]).split(".")[0];
                            if (!widgetType || seenWidgetTypes[widgetType]) { continue; }
                            seenWidgetTypes[widgetType] = 1;
                            var widgetEls = document.querySelectorAll(".elementor-widget-" + widgetType);
                            for (var elementIndex = 0; elementIndex < widgetEls.length; elementIndex++) {
                                try { window.wpcRunReadyTriggerForElement && window.wpcRunReadyTriggerForElement(widgetEls[elementIndex]); } catch (z) {}
                            }
                        }
                    } catch (z) {}
                });
                setTimeout(wpcRetriggerMissedWidgets, wpcWidgetDispatchDelay());
            } catch (z) {}
        }), 120);

        // v7.10.620 — NEVER-BLANK REVEAL for elementor-invisible. Receipt (staging
        // 2026-07-31): post-scroll, 22 elements stayed visibility:hidden — content
        // scrolled past while invisible. elementor-invisible is a deferral whose
        // undoer (waypoint/animation handler) provably does not run for a subset of
        // elements once lanes are delayed. Outcome law: an element in or above the
        // viewport that is still elementor-invisible ~600ms after entry gets revealed —
        // with its declared animation when parsable, plainly when not. Native reveals
        // that DO run win the race and leave nothing for this belt to do.
        var wpcRevealInvisibleOnViewportEntry = function() {
            try {
                var els = document.querySelectorAll(".elementor-invisible");
                if (!els.length || !window.IntersectionObserver) { return; }
                var reveal = function(el) {
                    try {
                        if (!el.classList.contains("elementor-invisible") || el.hasAttribute("data-wpc-ela")) { return; }
                        var anim = "";
                        try {
                            var ds = el.getAttribute("data-settings");
                            var m = ds && JSON.parse(ds);
                            anim = (m && (m._animation || m.animation || m._animation_mobile)) || "";
                        } catch (e) {}
                        if (window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.elAnimCssLive && !document.documentElement.classList.contains("wpc-css-live")) { anim = ""; }
                        el.classList.remove("elementor-invisible");
                        if (anim && anim !== "none") {
                            el.classList.add("animated");
                            el.classList.add(anim);
                        }
                        try { window.wpcPinVisible && window.wpcPinVisible(el, !!(anim && anim !== "none")); } catch (e) {}
                        // v7.21.335 — CONSUME THE ANIMATION WE JUST PLAYED (justmsp "slider
                        // double loads": idle>3s -> belt reveals -> gesture -> replay ->
                        // Elementor re-runs fadeInUp from invisible = second load). When WE
                        // are the revealer, strip the animation keys from data-settings so
                        // the late animator has nothing to replay; every other settings key
                        // (carousel geometry etc.) stays intact.
                        try { window.wpcScrubAnimationSettings && window.wpcScrubAnimationSettings(el); } catch (e) {}
                    } catch (e) {
                        try { el.classList.remove("elementor-invisible"); } catch (e2) {}
                        try { window.wpcPinVisible && window.wpcPinVisible(el, false); } catch (e2) {}
                    }
                };
                var io = new IntersectionObserver(function(entries) {
                    for (var i = 0; i < entries.length; i++) {
                        var en = entries[i];
                        // above-the-viewport counts: it was scrolled past while hidden
                        if (en.isIntersecting || en.boundingClientRect.bottom < 0) {
                            (function(el) {
                                setTimeout(function() { reveal(el); }, 600);
                            })(en.target);
                            io.unobserve(en.target);
                        }
                    }
                }, { rootMargin: "0px 0px 10% 0px" });
                for (var k = 0; k < els.length; k++) { if (!els[k].hasAttribute("data-wpc-ela")) { io.observe(els[k]); } }
            } catch (e) {}
        };
        setTimeout(wpcRevealInvisibleOnViewportEntry, 1200);

        // v7.10.826 — NEVER-BLANK REVEAL for Divi et-waypoint, the exact twin of the
        // elementor-invisible belt above. Divi hides scroll-animated elements with
        // .et-waypoint:not(.et_pb_counters){opacity:0} and its OWN delayed JS is the only
        // undoer (adds .et-animated). Receipt (clearconpools/gunite-concrete, 7.10.825):
        // every Divi frontend script in the delay manifest, blurb icons at opacity:0 with
        // no revealer until first interaction — and none after it when waypoint init
        // misses. Outcome law: an et-waypoint element in or above the viewport still
        // unrevealed ~600ms after entry gets Divi's own reveal class, so its native
        // et_pb_animation_* animation plays. Native reveals that DO run win the race.
        // v7.21.63 — DIVI 5 TWIN (underscore class): .et_animated{opacity:0;animation-fill-mode:
        // both!important} ships WITHOUT its animation-name class — Divi 5's own JS adds it at
        // waypoint, so with that JS delayed all 51 sections on 4bullmann sat invisible forever
        // (white page, "hero not loading", customer deactivated). Class-agnostic reveal: an
        // et_animated element whose computed animation-name is still "none" after the grace gets
        // inline opacity:1 (beats the class rule); an element Divi has already armed animates
        // natively and is left alone.
        var wpcRevealDiviWaypoints = function() {
            try {
                var els = document.querySelectorAll(".et-waypoint:not(.et-animated):not(.et_pb_animation_off),.et_animated");
                if (!els.length || !window.IntersectionObserver) { return; }
                var reveal = function(el) {
                    try {
                        if (el.classList.contains("et-waypoint")) {
                            if (el.classList.contains("et-animated")) { return; }
                            el.classList.add("et-animated");
                            return;
                        }
                        var an = "";
                        try { an = String(getComputedStyle(el).animationName || ""); } catch (e2) {}
                        if (an === "" || an === "none") { el.style.opacity = "1"; }
                    } catch (e) {}
                };
                var io = new IntersectionObserver(function(entries) {
                    for (var i = 0; i < entries.length; i++) {
                        var en = entries[i];
                        if (en.isIntersecting || en.boundingClientRect.bottom < 0) {
                            (function(el) {
                                setTimeout(function() { reveal(el); }, 600);
                            })(en.target);
                            io.unobserve(en.target);
                        }
                    }
                }, { rootMargin: "0px 0px 10% 0px" });
                for (var k = 0; k < els.length; k++) { io.observe(els[k]); }
            } catch (e) {}
        };
        setTimeout(wpcRevealDiviWaypoints, 1200);

        var hoverRungDelays = [900, 1500, 2500];
        var wpcReopenHoveredSubmenuRung = function(i) {
            var stop = false;
            try {
                if (touchSeen || !lastPointer || !document.elementFromPoint) {
                    stop = true;
                } else {
                    var el = document.elementFromPoint(lastPointer.x, lastPointer.y);
                    var a = el && el.closest ? el.closest("li.menu-item-has-children > a, li[aria-haspopup] > a") : null;
                    if (!a) {
                        stop = true;
                    } else if (a.getAttribute("aria-expanded") === "true") {
                        stop = true;
                    } else {
                        var li = a.parentNode;
                        var sub = li && li.querySelector ? li.querySelector(".sub-menu, ul") : null;
                        if (sub) {
                            var cs = window.getComputedStyle(sub);
                            if (cs.display !== "none" && cs.visibility !== "hidden") {
                                stop = true;
                            }
                        }
                        if (!stop) {
                            var fire = function(type, bubbles, dx) {
                                var ev = new MouseEvent(type, {
                                    bubbles: bubbles,
                                    cancelable: true,
                                    view: window,
                                    clientX: lastPointer.x + dx,
                                    clientY: lastPointer.y,
                                    relatedTarget: document.body
                                });
                                a.dispatchEvent(ev);
                            };
                            fire("mousemove", true, 0);
                            fire("mousemove", true, 1);
                            fire("mousemove", true, 2);
                            fire("mouseover", true, 2);
                            fire("mouseenter", false, 2);
                        }
                    }
                }
            } catch (e) {
                stop = true;
            }
            if (!stop && i + 1 < hoverRungDelays.length) {
                setTimeout((function() { wpcReopenHoveredSubmenuRung(i + 1); }), hoverRungDelays[i + 1]);
            }
        };
        setTimeout((function() { wpcReopenHoveredSubmenuRung(0); }), hoverRungDelays[0]);
    }), {
        once: true
    });
})();

(function() {
    "use strict";
    // v7.23.15 — runs on BOTH lanes. On a cssOnly page the replay calls below are undefined and
    // skip; the CSS half (late-sheet release + synthetic scroll into the gesture arm) is exactly
    // what a delay page gives an evidenced visit — a stamped repeat visitor or a referred arrival
    // must not wait for a gesture just because the site has delay off.
    try {
        window.addEventListener("wpc-scripts-loaded", (function() {
            try {
                if (typeof window.wpcFreshWrite === "function") {
                    window.wpcFreshWrite();
                } else {
                    localStorage.setItem("fresh", String(Date.now()));
                }
            } catch (e) {}
        }), {
            once: true
        });
        var wpcEng = 0;
        try {
            wpcEng = +localStorage.getItem("fresh") || +localStorage.getItem("wpcEngaged") || 0;
            if (!wpcEng && sessionStorage.getItem("wpcEngaged") === "1") {
                wpcEng = Date.now();
            }
        } catch (e) {}
        // v7.10.638 — ONE TIER for engagement-evidenced visits. Referrer / back-forward /
        // #wpch arrivals used to get warm-only (prefetch, no execution) while stamped
        // repeat visitors auto-ran; the bandwidth was already being spent on both, only
        // the CPU was withheld — so referred humans tapped a dead menu the stamp cohort
        // never saw. Now every evidenced visit auto-runs on the same load-event anchor.
        // Automated lab loads carry no referrer and no storage: still gated.
        var visitEvidenced = false;
        try {
            var navigationEntry = performance.getEntriesByType("navigation")[0] || {};
            visitEvidenced = !!(document.referrer && document.referrer.length > 0)
                || navigationEntry.type === "back_forward"
                || /(^#|[#&])wpch\b/.test(location.hash || "");
        } catch (e) {}
        if (((wpcEng && Date.now() - wpcEng < 6048e5) || visitEvidenced) && !(window.wpcDelayV3Cfg && (+window.wpcDelayV3Cfg.scriptQueue > 0 || +window.wpcDelayV3Cfg.releaseAfterQueue > 0))) {
            var kick = function(cause) {
                setTimeout((function() {
                    try {
                        window.wpcSwapLateBarrier && window.wpcSwapLateBarrier();
                    } catch (e) {}
                    try {
                        window.wpcStartDelayed && window.wpcStartDelayed(cause);
                    } catch (e) {}
                    requestAnimationFrame((function() {
                        requestAnimationFrame((function() {
                            try {
                                var own = new Event("scroll");
                                own.__wpcOwn = 1;
                                own.__wpcStartCause = cause;
                                document.dispatchEvent(own);
                            } catch (e) {}
                        }));
                    }));
                }), 50);
            };
            // Never via window load/readyState — both are trapped until the replay itself.
            var kickT0 = Date.now();
            var kickPoll = function() {
                var nav = null;
                try {
                    nav = performance.getEntriesByType("navigation")[0];
                } catch (e) {}
                var loaded = nav && nav.loadEventEnd > 0;
                if (loaded || Date.now() - kickT0 > 6e3) {
                    try {
                        window.wpcPreloadDelayed && window.wpcPreloadDelayed();
                    } catch (e) {}
                    kick(loaded ? "load" : "timeout");
                    return;
                }
                setTimeout(kickPoll, 100);
            };
            setTimeout(kickPoll, 100);
        }
    } catch (e) {}
})();

(function() {
    "use strict";
    if (window.__wpcV3Native) {
        return;
    }
    window.__wpcV3Native = true;
    var wpcSweepArmed = false;
    function wpcSwapNtState() {
        return window.wpcNt || (window.wpcNt = { g: 0, h: 0 });
    }
    function wpcSwapNtOn() {
        if (!window.wpcDelayV3Cfg || 1 !== +window.wpcDelayV3Cfg.swapNoTransition) return;
        var nt = wpcSwapNtState();
        nt.g++;
        if (nt.s) return;
        try {
            var st = document.createElement("style");
            st.id = "wpc-swap-no-transition";
            st.textContent = "html.wpc-nt *,html.wpc-nt *::before,html.wpc-nt *::after{transition:none!important}";
            document.documentElement.classList.add("wpc-nt");
            (document.head || document.documentElement).appendChild(st);
            nt.s = st;
            nt.t = setTimeout(wpcSwapNtOff, 4e3);
        } catch (z) {}
    }
    function wpcSwapNtOff() {
        var nt = window.wpcNt, st = nt && nt.s;
        if (!st) return;
        nt.s = null;
        nt.h = 0;
        nt.t && clearTimeout(nt.t);
        nt.t = 0;
        try {
            st.parentNode && st.parentNode.removeChild(st);
        } catch (z) {}
        try {
            document.documentElement.classList.remove("wpc-nt");
        } catch (z) {}
    }
    function wpcLoaderPaceMs() {
        var cfg = window.wpcDelayV3Cfg, v = cfg && 1 === +cfg.swapNoTransition ? +cfg.loaderPaceMs : 0;
        return v > 0 ? Math.min(v, 4e3) : 0;
    }
    function wpcSwapNtEnd() {
        var nt = window.wpcNt;
        if (!nt || !nt.s) return;
        var gen = ++nt.g, gone = function() {
            gen === nt.g && !nt.h && wpcSwapNtOff();
        }, pace = wpcLoaderPaceMs();
        if (pace) {
            try { nt.w && clearTimeout(nt.w); } catch (z) {}
            nt.w = setTimeout(function() {
                nt.w = 0;
                if (gen !== nt.g) return;
                try {
                    if (window.requestAnimationFrame) {
                        window.requestAnimationFrame(function() {
                            window.requestAnimationFrame(gone);
                        });
                        return;
                    }
                } catch (z) {}
                gone();
            }, pace);
            return;
        }
        try {
            if (window.requestAnimationFrame) {
                window.requestAnimationFrame(function() {
                    window.requestAnimationFrame(gone);
                });
                return;
            }
        } catch (z) {}
        setTimeout(gone, 100);
    }
    function wpcSwapNtHold(el) {
        if (!window.wpcDelayV3Cfg || 1 !== +window.wpcDelayV3Cfg.swapNoTransition) return;
        var nt = wpcSwapNtState(), done = function() {
            nt.h > 0 && nt.h--;
            wpcSwapNtEnd();
        };
        nt.h++;
        wpcSwapNtOn();
        el.addEventListener("load", done, { once: true });
        el.addEventListener("error", done, { once: true });
    }
    try {
        window.wpcDelayV3Cfg && 1 === +window.wpcDelayV3Cfg.swapNoTransition && (window.wpcNativeAddEventListener || EventTarget.prototype.addEventListener).call(document, "load", function(e) {
            var t = e && e.target;
            t && "LINK" === t.tagName && (t.hasAttribute("data-wpc-rest") || t.hasAttribute("data-wpc-ucss") || t.__wpcSwapOnLoad || t.hasAttribute("onload") && (/^stylesheet$/i.test(t.getAttribute("rel") || "") || /^preload$/i.test(t.getAttribute("rel") || "") && /^style$/i.test(t.getAttribute("as") || ""))) && (wpcSwapNtOn(), wpcSwapNtEnd());
        }, !0);
    } catch (z) {}
    function wpcCvRelease(el) {
        if (!el || !el.hasAttribute || !el.hasAttribute("data-wpc-cvg")) return;
        var g = el.__wpcCvG = (el.__wpcCvG || 0) + 1, gone = function() {
            g === el.__wpcCvG && el.removeAttribute("data-wpc-cvg");
        };
        try {
            if (window.requestAnimationFrame) {
                window.requestAnimationFrame(function() {
                    window.requestAnimationFrame(gone);
                });
                return;
            }
        } catch (z) {}
        setTimeout(gone, 100);
    }
    function wpcCvTagContainers() {
        var st = document.getElementById("wpc-cv-containers"), css = st && st.textContent ? String(st.textContent) : "";
        if (!css) return;
        var cvPosCfg = window.wpcDelayV3Cfg, cvPosFloor = cvPosCfg && 1 === +cvPosCfg.cvPosOff ? -1 : 1.5 * window.innerHeight, cvPosTop = window.pageYOffset || 0;
        var tag = function(sel) {
            try {
                var found = [].slice.call(document.querySelectorAll(sel)), tops = found.map(function(el) {
                    return cvPosFloor < 0 ? 0 : el.getBoundingClientRect().top + cvPosTop;
                });
                found.forEach(function(el, at) {
                    el.setAttribute("data-wpc-cvr", "1");
                    tops[at] >= cvPosFloor && el.setAttribute("data-wpc-cv", "1");
                });
            } catch (z) {}
        };
        var scan = function(text, nested) {
            var at = 0;
            while (at < text.length) {
                var open = text.indexOf("{", at);
                if (open < 0) return;
                var head = text.slice(at, open).replace(/^\s+|\s+$/g, ""), depth = 1, end = open + 1;
                while (end < text.length && depth) {
                    var ch = text.charAt(end++);
                    ch === "{" ? depth++ : "}" === ch && depth--;
                }
                at = end;
                if (head.charAt(0) === "@") {
                    if (nested || !/^@media\s/i.test(head) || !window.matchMedia) continue;
                    var mq = false;
                    try {
                        mq = window.matchMedia(head.slice(6).replace(/^\s+/, "")).matches;
                    } catch (z) {}
                    mq && scan(text.slice(open + 1, end - 1), true);
                } else if (head) {
                    tag(head);
                }
            }
        };
        scan(css, false);
    }
    try {
        var wpcCvCfg = window.wpcDelayV3Cfg;
        if (!(wpcCvCfg && 1 === +wpcCvCfg.cvGuardOff) && window.IntersectionObserver && ("oncontentvisibilityautostatechange" in document || window.CSS && "function" == typeof CSS.supports && CSS.supports("content-visibility", "auto"))) {
            wpcCvTagContainers();
            var wpcCvEls = [].slice.call(document.querySelectorAll("[data-wpc-cv],[data-wpc-cvr]"));
            if (wpcCvEls.length) {
                var wpcCvSt = document.createElement("style");
                wpcCvSt.id = "wpc-cv-no-transition";
                wpcCvSt.textContent = "[data-wpc-cvg],[data-wpc-cvg]::before,[data-wpc-cvg]::after,[data-wpc-cvg] *,[data-wpc-cvg] *::before,[data-wpc-cvg] *::after{transition:none!important}";
                (document.head || document.documentElement).appendChild(wpcCvSt);
                wpcCvEls.forEach(function(el) {
                    el.setAttribute("data-wpc-cvg", "1");
                });
                (window.wpcNativeAddEventListener || EventTarget.prototype.addEventListener).call(document, "contentvisibilityautostatechange", function(e) {
                    var t = e && e.target;
                    if (!t || !t.hasAttribute || !t.hasAttribute("data-wpc-cv") && !t.hasAttribute("data-wpc-cvr")) return;
                    if (e.skipped) {
                        t.__wpcCvG = (t.__wpcCvG || 0) + 1;
                        t.setAttribute("data-wpc-cvg", "1");
                    } else {
                        wpcCvRelease(t);
                    }
                }, !0);
            }
        }
    } catch (z) {}
    try {
        // Eager: replay completion IS engagement evidence (gesture or 60s timeout triggered it) —
        // a lazy listener inside attempt() can register after the event already fired.
        window.addEventListener("wpc-scripts-loaded", (function() {
            if (!(window.wpcDelayV3Cfg && (+window.wpcDelayV3Cfg.scriptQueue > 0 || +window.wpcDelayV3Cfg.releaseAfterQueue > 0)) || window.__wpcHeavyEmbedsReleased) window.__wpcEngaged = 1;
            try {
                window.wpcIconFaces && window.wpcIconFaces();
            } catch (e) {}
        }), {
            once: true
        });
    } catch (e) {}
    function wpcCritSweep() {
        if (wpcSweepArmed) {
            return;
        }
        if (window.wpcPaintFirst && window.wpcPaintFirst(wpcCritSweep)) return;
        // v7.21.105 — CRIT LEAVES ONLY BEHIND A GESTURE. (.108 correction: the 7285ms
        // white frame this gate was built for was Google Translate hiding <html> — see
        // the root-hide guard; instrumented replay shows crit removal painting clean.
        // The gate stays: removal after engagement is provably post-used-css, and
        // no gesture ever = crit stays — styled-with-duplication beats any repaint.)
        // Kill: wpcDelayV3Cfg.critSweepGesture=0 restores timer-fired sweeps.
        if (!(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.critSweepGesture === 0) && !window.__wpcCritSweepGestureSeen) {
            if (!window.__wpcCritSweepGestureWindow) {
                window.__wpcCritSweepGestureWindow = 1;
                [ "pointerdown", "keydown", "touchstart", "wheel", "scroll" ].forEach(function (ev) {
                    window.addEventListener(ev, function (e) {
                        var run = function () {
                            window.__wpcCritSweepGestureSeen = 1;
                            try { wpcCritSweep(); } catch (x) {}
                        };
                        typeof window.wpcAfterInput === "function" ? window.wpcAfterInput(run, e, 1) : run();
                    }, { once: true, passive: true, capture: true });
                });
            }
            return;
        }
        wpcSweepArmed = true;
        // Crit may only leave after the used.css that replaces it is LOADED and applied —
        // and never at all if it fails (styled-with-duplication beats naked).
        var sheetOk = function(l) {
            // Chrome fires load (not error) on HTTP-error stylesheets — .sheet alone
            // is not proof. Same-origin: require actual rules. Cross-origin: cssRules
            // throws; presence suffices (non-CSS MIME is rejected, sheet stays null).
            var s = l.sheet;
            if (!s) {
                return false;
            }
            try {
                return s.cssRules.length > 0;
            } catch (e) {
                return true;
            }
        };
        var usedApplied = function() {
            var us = [].slice.call(document.querySelectorAll("link[data-wpc-ucss]"));
            for (var i = 0; i < us.length; i++) {
                var tm = us[i].getAttribute("data-wpc-ucss") || "";
                if (!tm) {
                    continue;
                }
                try {
                    if (window.matchMedia && !window.matchMedia(tm).matches) {
                        continue;
                    }
                } catch (e) {}
                if (us[i].getAttribute("media") !== tm || !sheetOk(us[i])) {
                    return false;
                }
            }
            return true;
        };
        // Crit-removal authority = LOAD-gate, not flip-gate: every flipped theme link
        // must have a readable sheet before crit may leave. Cold post-purge ?icv= URLs
        // load late; removing crit before they land = UA-default flash (thepttv receipt).
        // Retries exhaust into KEEPING crit — additive-safe, late removal costs nothing.
        var flippedSettled = function() {
            var fl = [].slice.call(document.querySelectorAll('link[data-wpc-flip]'));
            for (var i = 0; i < fl.length; i++) {
                var mq = fl[i].getAttribute("media") || "";
                if (mq && mq !== "all" && mq !== "print") {
                    try {
                        if (window.matchMedia && !window.matchMedia(mq).matches) {
                            continue;
                        }
                    } catch (e) {}
                }
                if (!sheetOk(fl[i]) || !wpcFlipLive(fl[i])) {
                    return false;
                }
            }
            return true;
        };
        var tries = 0;
        var attempt = function() {
            if (!usedApplied() || !flippedSettled()) {
                if (tries++ < 150) {
                    setTimeout(attempt, 100);
                }
                return;
            }
            // Swap only with a visitor present (or after replay): the handoff repaint then
            // happens mid-engagement where it cannot be perceived.
            // Crit+used coexisting until then is the cheap, safe state.
if (!window.__wpcEngaged) {
                if (!window.__wpcSweepWait) {
                    window.__wpcSweepWait = 1;
                    var reHum = function() {
                        if (window.__wpcEngaged) {
                            attempt();
                            return;
                        }
                        setTimeout(reHum, 800);
                    };
                    setTimeout(reHum, 800);
                }
                return;
            }
            requestAnimationFrame((function() {
                requestAnimationFrame((function() {
                    var c = document.getElementById("wpc-critical-css");
                    // The ATF subsets ride #wpc-font-faces, which this sweep never touches: they
                    // are registered with the render's face owner rather than minted into a
                    // block of their own. The only block still carrying the #wpc-font-subsets
                    // id is the crit-less carrier, which the sweep refuses to remove anyway.
                    if (!c) {
                        return;
                    }
                    // Generic canary: crit may leave ONLY if removing it changes nothing
                    // visible above the fold. Snapshot a style signature of every ATF-region
                    // element (+ all hidden ones); any drift after removal → restore crit.
                    // Catches menu pops, button/overlay color shifts, vanished bgs — the whole
                    // crit-has-it/used-lacks-it class — regardless of which rule the bundle missed.
                    // v7.10.563 — fontFamily IS part of the signature. Without it the canary was
                    // blind to the one thing the crit is the sole carrier of: on an Elementor site
                    // the base64 @font-face blocks live ONLY here, so removing the crit dropped
                    // every real face and the page fell to its "<Family> Fallback" (= local Arial)
                    // with display/visibility/colour/background all unchanged. Receipted on the
                    // flagship as "starts as proper Circular, then swaps to Arial".
                    var sig = function(el, s) {
                        s = s || getComputedStyle(el);
                        return s.display + "|" + s.visibility + "|" + s.backgroundColor + "|" + s.color + "|" + s.backgroundImage + "|" + s.fontFamily;
                    };
                    var watch = [], snap = [];
                    // v7.10.558 — the snapshot sweep ran synchronously inside this task, after the
                    // loader's own media flips had invalidated style, so the first
                    // getBoundingClientRect FORCED a layout (40 ms on a Moto G Power, PSI
                    // "Forced reflow"). Same reads at a frame boundary are a normal layout the
                    // browser was going to do anyway. Removal + verify stay inside, so ordering
                    // (snapshot -> remove -> compare) is unchanged.
                    requestAnimationFrame((function () {
                    try {
                        // v7.10.389 rect-first: the old order resolved computed style for EVERY
                        // element (twice for watched ones) — two ~46ms style sweeps on a 2.5k-node
                        // DOM. Rects are cheap after one layout; style resolves only for ATF-visible
                        // or zero-size candidates, once, and the scan is bounded.
                        var vh = (window.innerHeight || 800) * 1.1;
                        var all = document.body ? document.body.getElementsByTagName("*") : [];
                        var lim = Math.min(all.length, 1200);
                        for (var i = 0; i < lim && watch.length < 160; i++) {
                            var el = all[i];
                            var r = el.getBoundingClientRect();
                            var cs = null;
                            if (r.width > 0 && r.height > 0) {
                                if (r.top < vh) {
                                    cs = getComputedStyle(el);
                                }
                            } else {
                                cs = getComputedStyle(el);
                                if (cs.display !== "none") {
                                    cs = null;
                                }
                            }
                            if (cs) {
                                watch.push(el);
                                snap.push(sig(el, cs));
                            }
                        }
                    } catch (e) {}
                    // v7.10.563 — the crit may leave, its @font-face blocks may NOT. They are
                    // routinely the document's only declaration of the theme's real faces, and a
                    // face costs nothing to keep (base64: already parsed, no request). Hoisting a
                    // device-scoped face out of its @media only makes it available, never applied.
                    try {
                        if (!document.getElementById("wpc-crit-faces")) {
                            var ff = String(c.textContent || "").match(/@font-face\s*\{[^}]*\}/gi);
                            if (ff && ff.length) {
                                var fst = document.createElement("style");
                                fst.id = "wpc-crit-faces";
                                fst.textContent = ff.join("");
                                (c.parentNode || document.head).insertBefore(fst, c);
                            }
                        }
                    } catch (e) {}
                    var par = c.parentNode;
                    // v7.10.629 — restore is position-EXACT, never appendChild. Crit is a
                    // flattened union carrying rules that LOST the page's cascade at equal
                    // specificity; putting it back last promotes every one of them (FA6's
                    // `.fa:before{content:var(--fa)}` out-ordered FA4's `.fa-thumbs-o-up:before
                    // {content:"\f087"}` -> undefined var -> content:none -> icon vanishes on
                    // gesture). Remove+restore must be a cascade no-op.
                    var anc = c.nextSibling;
                    wpcSwapNtOn();
                    c.remove();
                    wpcSwapNtEnd();
                    requestAnimationFrame((function() {
                        try {
                            for (var j = 0; j < watch.length; j++) {
                                if (watch[j].isConnected && sig(watch[j]) !== snap[j]) {
                                    var p = par || document.head;
                                    if (anc && anc.parentNode === p) {
                                        p.insertBefore(c, anc);
                                    } else {
                                        p.appendChild(c);
                                    }
                                    return;
                                }
                            }
                        } catch (e) {}
                    }));
                    }));
                }));
            }));
        };
        setTimeout(attempt, 100);
    }
    function wpcStampImageSwap(image) {
        try {
            if (!image || image.__wpcRtSwapped) return;
            var rt = window.__wpcRt || (window.__wpcRt = {}), how = window.wpcHeroPaintedHow;
            rt.swaps = (rt.swaps || 0) + (how === "entry" || how === "swap" ? 0 : 1);
            image.__wpcRtSwapped = 1;
        } catch (e) {}
    }
    function wpcRestoreImageSrcset(target, image) {
        var previous = target.getAttribute("srcset");
        var value = target.getAttribute("data-srcset");
        target.setAttribute("srcset", value);
        if (value !== previous) wpcStampImageSwap(image);
    }
    function wpcRemoveParkedPictureSource(source) {
        var picture = source.parentNode;
        var img = picture.querySelector("img");
        var active = source.getAttribute("srcset");
        picture.removeChild(source);
        if (active) wpcStampImageSwap(img);
    }
    // v7.21.238 — NEVER-BLANK IMAGE BELT. Parked imgs (src=data:svg + data-src) depend on
    // the lazy pixel executing; any script failure left placeholders forever (James: "even
    // no crit should not be missing images"). Second restorer, pixel-independent: first
    // gesture restores every parked img; a 5s timer restores the visible ones. Labs (no
    // gesture, pixel alive) see zero extra rows.
    function wpcRestoreParkedImages(all) {
        try {
            if (!all && window.__wpcPixelAlive) { return; }
            var parkedPicks = [];
            [].slice.call(document.querySelectorAll("img[data-src]")).forEach(function(im) {
                try {
                    if ((im.getAttribute("src") || "").indexOf("data:image/svg") !== 0) { return; }
                    if (!all) {
                        var r = im.getBoundingClientRect();
                        if (!(r.width > 0 && r.bottom >= -50 && r.top <= (window.innerHeight || 800) + 50 && getComputedStyle(im).display !== "none")) { return; }
                    }
                    parkedPicks.push(im);
                } catch (e) {}
            });
            parkedPicks.forEach(function(im) {
                try {
                    var previous = im.src;
                    im.src = im.getAttribute("data-src");
                    if (im.src !== previous) wpcStampImageSwap(im);
                    if (im.getAttribute("data-srcset")) { wpcRestoreImageSrcset(im, im); }
                    var pictureParent = im.parentNode;
                    if (pictureParent && pictureParent.tagName === "PICTURE") {
                        [].slice.call(pictureParent.querySelectorAll("source[data-srcset]")).forEach(function(sq) {
                            wpcRestoreImageSrcset(sq, im);
                            sq.removeAttribute("data-srcset");
                        });
                    }
                } catch (e) {}
            });
            // .297 — ORPHANED PARKED SOURCES: an earlier partial restore (img src flipped,
            // picture sources still parked) renders the placeholder via currentSrc even
            // though the img looks restored. All-mode sweeps every parked source whose img
            // is already live.
            if (all) {
                [].slice.call(document.querySelectorAll("picture source[data-srcset]")).forEach(function(sq) {
                    try {
                        // A data:-URI payload is a POISONED park (double-processed cache:
                        // the placeholder overwrote the ladder) — a flipped svg source
                        // shadows a perfectly good img src via currentSrc forever. Remove
                        // the source; the img wins. Real http payloads flip normally.
                        if ((sq.getAttribute("data-srcset") || "").indexOf("data:") === 0) {
                            wpcRemoveParkedPictureSource(sq);
                            return;
                        }
                        var pictureImg = sq.parentNode ? sq.parentNode.querySelector("img") : null;
                        if (pictureImg && (pictureImg.getAttribute("src") || "").indexOf("data:image/svg") === 0) { return; }
                        wpcRestoreImageSrcset(sq, pictureImg);
                        sq.removeAttribute("data-srcset");
                    } catch (e) {}
                });
                [].slice.call(document.querySelectorAll('picture source[srcset^="data:"]')).forEach(function(sq) {
                    try { wpcRemoveParkedPictureSource(sq); } catch (e) {}
                });
            }
        } catch (e) {}
        // .297 — THE BELT IS NO LONGER ONE-SHOT: a gesture during body streaming ran the
        // 400ms all-restore before most imgs existed (beucomply carousel: 4 of 12 parsed
        // at t=366ms, the rest orphaned forever — the 5s pass stands down while the pixel
        // is alive). Re-arm until a run happens on a complete document.
        if (all && document.readyState !== "complete") {
            setTimeout(function() { wpcRestoreParkedImages(true); }, 900);
        }
    }
    setTimeout(function() { wpcRestoreParkedImages(false); }, 5000);
    // v7.21.283 — ENTRANCE-ANIMATION NEVER-BLANK. .elementor-invisible ships
    // visibility:hidden and only Elementor's (delayed) JS reveals it; the server
    // integration covers the first five <div> forms only — staging: 27 invisibles
    // (sections/columns), six ATF headings hidden in EVERY mode, crit or not. Reveal
    // whatever is still concealed once the animator has had its chance: 3s no-gesture
    // (robots and idle humans see content), and post-gesture after the replay window
    // (Elementor animated what it could; the rest must not stay blank).
    // v7.21.342 — PIN WHAT WE REVEAL (service stack-trace, justmsp /houston/: loader
    // strips elementor-invisible at 245ms, Elementor's replayed handler runs fadeInUp
    // at 6014ms on cards visible for 6s = the "double load"; the .335 data-settings
    // scrub cannot reach a settings model jQuery cached before the scrub). A revealed
    // element gets inline opacity/visibility pins so no late handler can re-conceal
    // it, and animation:none once its entrance is settled (immediately on plain
    // reveals; after animationend/5s when the belt played the declared entrance).
    window.wpcPinVisible = window.wpcPinVisible || function(el, played) {
        try {
            el.style.setProperty("opacity", "1", "important");
            el.style.setProperty("visibility", "visible", "important");
            var kill = function() { try { el.style.setProperty("animation", "none", "important"); } catch (e) {} };
            if (played) {
                var done = false, fin = function() { if (!done) { done = true; kill(); } };
                try { el.addEventListener("animationend", fin, { once: true }); } catch (e) {}
                setTimeout(fin, 5000);
            } else { kill(); }
        } catch (e) {}
    };
    function wpcAnimKeys() {
        var c = window.wpcDelayV3Cfg;
        return c && c.animKeys && c.animKeys.forEach ? c.animKeys : ["animation", "_animation", "animation_tablet", "_animation_tablet",
            "animation_mobile", "_animation_mobile", "animation_laptop", "_animation_laptop", "animation_widescreen",
            "_animation_widescreen", "animation_tablet_extra", "_animation_tablet_extra", "animation_mobile_extra",
            "_animation_mobile_extra", "animation_delay", "_animation_delay"];
    }
    window.wpcScrubAnimationSettings = window.wpcScrubAnimationSettings || function(el) {
        try {
            var ks = wpcAnimKeys();
            var ds = el.getAttribute("data-settings");
            if (ds && ds.indexOf("animation") !== -1) {
                var m = JSON.parse(ds);
                if (m && typeof m === "object") {
                    var hit = false;
                    ks.forEach(function(k) { if (k in m) { delete m[k]; hit = true; } });
                    if (hit) { el.setAttribute("data-settings", JSON.stringify(m)); }
                }
            }
            // v7.21.344 — REACH THE CACHED MODEL. Elementor handlers read
            // jQuery(el).data("settings") — a cached OBJECT that survives any attribute
            // rewrite (justmsp: replayed handler re-played fadeInUp from the cache after
            // the attribute was scrubbed). Mutate the cached object itself.
            if (window.jQuery) {
                var jd = window.jQuery(el).data("settings");
                if (jd && typeof jd === "object") { ks.forEach(function(k) { try { delete jd[k]; } catch (e2) {} }); }
            }
        } catch (e) {}
    };
    function wpcUnhideStuckInvisibleBatch(queue, size) {
        try {
            queue = queue || [].slice.call(document.querySelectorAll(".elementor-invisible:not([data-wpc-ela])"));
            var batch = size ? queue.splice(0, size) : queue.splice(0, queue.length), hid = [], mark = {}, back = [], i, el, p, under;
            for (i = 0; size && i < batch.length; i++) {
                try { hid[i] = getComputedStyle(batch[i]).visibility === "hidden"; } catch (e) { hid[i] = false; }
            }
            for (i = 0; i < batch.length; i++) {
                el = batch[i];
                try {
                    if (!size) { hid[i] = getComputedStyle(el).visibility === "hidden"; }
                    if (!hid[i] || el.hasAttribute("data-wpc-ela")) { continue; }
                    under = false;
                    if (size) {
                        for (p = el.parentNode; p; p = p.parentNode) { if (p.__wpcUnhideMark === mark) { under = true; break; } }
                        if (under) { back.push(el); continue; }
                        el.__wpcUnhideMark = mark;
                    }
                    el.classList.remove("elementor-invisible");
                    el.style.visibility = "visible";
                    try { window.wpcPinVisible && window.wpcPinVisible(el, false); } catch (e3) {}
                    try { window.wpcScrubAnimationSettings(el); } catch (e3) {}
                } catch (e) {}
            }
            queue = back.concat(queue);
            if (size && queue.length) {
                var ran = 0, go = function() { if (!ran) { ran = 1; wpcUnhideStuckInvisibleBatch(queue, size); } };
                try {
                    window.requestAnimationFrame && window.requestAnimationFrame(function() { setTimeout(go, 0); });
                } catch (e) {}
                setTimeout(go, 250);
            }
        } catch (e) {}
    }
    function wpcUnhideStuckInvisibleElements() {
        wpcUnhideStuckInvisibleBatch(null, wpcLoaderPaceMs() ? 40 : 0);
    }
    setTimeout(wpcUnhideStuckInvisibleElements, 3000);
    var wpcElaBeltIO = null;
    function wpcElaBeltFix(el, tries) {
        try {
            if (!el.classList.contains("elementor-invisible")) { return; }
            if (el.getAttribute("data-wpc-ela-q") && tries < 6) {
                setTimeout(function() { wpcElaBeltFix(el, tries + 1); }, 1500);
                return;
            }
            el.classList.remove("elementor-invisible");
            try { window.wpcScrubAnimationSettings && window.wpcScrubAnimationSettings(el); } catch (e) {}
            try { window.wpcRestoreVisibleBackgrounds && window.wpcRestoreVisibleBackgrounds(); } catch (e) {}
        } catch (e) {}
    }
    function wpcElaNoLayout(b) {
        return !b.width && !b.height && !b.top && !b.left;
    }
    function wpcElaHiddenByDisplay(el) {
        try {
            for (var n = el; n && n.nodeType === 1; n = n.parentNode) {
                if (getComputedStyle(n).display === "none") { return true; }
            }
        } catch (e) {}
        return false;
    }
    function wpcElaBoxTarget(el) {
        try {
            if (getComputedStyle(el).display === "contents") {
                var all = el.querySelectorAll("*"), i, r;
                for (i = 0; i < all.length && i < 50; i++) {
                    r = all[i].getBoundingClientRect();
                    if (r.width > 0 && r.height > 0) { return all[i]; }
                }
            }
        } catch (e) {}
        return el;
    }
    function wpcElaBeltArm() {
        try {
            var els = [].slice.call(document.querySelectorAll("[data-wpc-ela].elementor-invisible"));
            if (!els.length || !window.IntersectionObserver) {
                for (var n = 0; n < els.length; n++) { wpcElaBeltFix(els[n], 6); }
                return;
            }
            wpcElaBeltIO = new IntersectionObserver(function(entries) {
                for (var i = 0; i < entries.length; i++) {
                    var en = entries[i];
                    if (!en.isIntersecting) { continue; }
                    wpcElaBeltIO.unobserve(en.target);
                    (function(el) { setTimeout(function() { wpcElaBeltFix(el, 0); }, 600); })(en.target.__wpcElaOf || en.target);
                }
            });
            var vw = window.innerWidth || document.documentElement.clientWidth || 0;
            var vh = window.innerHeight || document.documentElement.clientHeight || 0;
            for (var k = 0; k < els.length; k++) {
                var b = els[k].getBoundingClientRect();
                var noLayout = wpcElaNoLayout(b);
                var onScreen = !noLayout && b.bottom >= 0 && b.top <= vh && b.right >= 0 && b.left <= vw;
                if (onScreen) {
                    (function(el) { setTimeout(function() { wpcElaBeltFix(el, 0); }, 600); })(els[k]);
                } else {
                    var watch = noLayout ? wpcElaBoxTarget(els[k]) : els[k];
                    if (watch !== els[k]) { watch.__wpcElaOf = els[k]; }
                    wpcElaBeltIO.observe(watch);
                }
            }
            setTimeout(wpcElaBeltFinal, 15000);
        } catch (e) {}
    }
    function wpcElaBeltFinal() {
        try {
            var els = [].slice.call(document.querySelectorAll("[data-wpc-ela].elementor-invisible"));
            for (var i = 0; i < els.length; i++) {
                if (wpcElaNoLayout(els[i].getBoundingClientRect()) && !wpcElaHiddenByDisplay(els[i])) { wpcElaBeltFix(els[i], 6); }
            }
        } catch (e) {}
    }
    setTimeout(wpcElaBeltArm, 3000);
    // v7.21.299 — STRANDED-WIDGET BELT. Element Pack modules register their widget
    // handlers on jQuery's 'elementor/frontend/init' — an event Elementor fires ONCE,
    // and replay ordering can run the module after the firing: handler never registers,
    // element_ready never runs, the widget's .swiper never inits, and element-pack's
    // own [class*=" elementor-widget-bdt-"] .swiper:not(.swiper-initialized) conceal
    // holds FOREVER (beucomply Client Success Stories: a blue void where 10 reviews
    // live). Post-replay: re-fire init once (registers the late hooks), runReadyTrigger
    // each stranded widget; a beat later force-reveal anything still concealed so
    // content is NEVER missing. No-gesture lane gets the reveal-only pass (no network,
    // no jQuery churn — labs see readable content, not a void).
    var elementorInitRefired = false;
    var wpformsReadyRefired = false;
    function wpcReinitStrandedPlugins(revealOnly) {
        try {
            // .300 — same class, wpforms lane: field modules (phone/intl-tel) register on
            // the one-shot wpformsReady; a stranded phone field still carries its raw name
            // (no wpf-temp twin). Re-fire once — independent of the swiper lane below.
            if (!revealOnly && !wpformsReadyRefired && window.jQuery
                && document.querySelector(".wpforms-form input[type=tel]:not([name^='wpf-temp'])")) {
                wpformsReadyRefired = true;
                try { window.jQuery(document).trigger("wpformsReady"); } catch (e) {}
            }
            // .301 — third costume: free analytics mints per-form state BEFORE pro's
            // stateDefaults filter registers (jQuery-ready fires synchronously in replay,
            // the register-then-init phasing native defer provides is gone) — state lacks
            // .fields and every observer walk throws undefined['id']. Supply the shape
            // pro's addFieldsToState would have.
            try {
                if (!revealOnly && window.WPForms && window.WPForms.Analytics && window.WPForms.Analytics.getState) {
                    [].slice.call(document.querySelectorAll(".wpforms-form[data-formid]")).forEach(function(f) {
                        try {
                            var wpformsFormState = window.WPForms.Analytics.getState(parseInt(f.getAttribute("data-formid"), 10));
                            if (wpformsFormState && !wpformsFormState.fields) { wpformsFormState.fields = {}; }
                        } catch (e) {}
                    });
                }
            } catch (e) {}
            // v7.21.321 — GENERAL STRANDED-WIDGET HEAL (permanent, parity-preserving).
            // Every Elementor Pro interactive widget registers its handler on the one-shot
            // elementor/frontend/init; replay ordering can run the extension AFTER that fired,
            // so the handler never registers and the widget is dead — swipers (galleries/
            // carousels/media/video-sliders), Nested Tabs (videos-gallery "click below to play
            // in the top player"), legacy Tabs. .320 re-fired init ONLY when a stranded swiper
            // existed, so a swiper-less page with a stranded n-tabs/tabs never got the re-fire.
            // Now: re-fire init ONCE whenever Elementor is present (registers ALL late handlers),
            // then runReadyTrigger each UNINITIALIZED widget by its own reliable marker — so
            // already-initialized widgets are never re-triggered (no double-bound handlers) and
            // parity with the un-optimized site is exact. Video widgets are deliberately NOT
            // force-triggered: their autoplay/lazy materialization must stay native (no imposed
            // mute, no off-screen play) — they ride Elementor's own init once handlers register.
            var wpcElementorHandlerApiReady = function() {
                return !!(window.jQuery && window.elementorFrontend
                    && window.elementorFrontend.elementsHandler && window.elementorFrontend.elementsHandler.runReadyTrigger);
            };
            var wpcFireElementorInitOnce = function() {
                // v7.21.364 — was the second blanket re-fire of a one-shot (FIRE#2 in the
                // staging trace). The shared diff-fire is idempotent, so the once-guard is
                // belt-and-braces rather than the only thing preventing a triple-bind.
                if (elementorInitRefired || !wpcElementorHandlerApiReady()) { return; }
                elementorInitRefired = true;
                try { window.wpcFireMissedElementorInitHandlers && window.wpcFireMissedElementorInitHandlers(); } catch (e) {}
            };
            // Each family: an "uninitialized" selector + a per-widget confirm() so an already-
            // live widget self-excludes. The widget is stamped data-wpc-ready-triggered so it triggers
            // at most once, ever. Swiper self-excludes via .swiper-initialized (set synchronously
            // by runReadyTrigger); n-tabs/tabs confirm on their active-state marker.
            var widgetFamilies = [
                { sel: ".swiper:not(.swiper-initialized)", widget: ".elementor-widget", ok: function(w) { return true; } },
                { sel: ".elementor-widget-n-tabs:not([data-wpc-ready-triggered])", widget: ".elementor-widget-n-tabs", ok: function(w) { return !w.querySelector('[role="tab"][aria-selected="true"]'); } },
                { sel: ".elementor-widget-tabs:not([data-wpc-ready-triggered]) .elementor-tabs", widget: ".elementor-widget-tabs", ok: function(w) { return !w.querySelector(".elementor-tab-title.elementor-active"); } }
            ];
            var wpcRetriggerUninitializedWidgets = function() {
                if (!wpcElementorHandlerApiReady()) { return -1; }
                wpcFireElementorInitOnce();
                var n = 0;
                widgetFamilies.forEach(function(fam) {
                    [].slice.call(document.querySelectorAll(fam.sel)).forEach(function(el) {
                        try {
                            var w = el.closest ? el.closest(fam.widget) : null;
                            if (!w || w.getAttribute("data-wpc-ready-triggered") === "1" || !fam.ok(w)) { return; }
                            // v7.21.344 — a re-run of element_ready re-runs the ENTRANCE handler
                            // too: on justmsp the widget faded in twice (native play, then our
                            // re-trigger replayed fadeInUp on 1.5s-visible cards). Settle first:
                            // scrub the animation from attribute AND jQuery cache, strip the
                            // conceal class, pin visible with animation:none.
                            try {
                                if (!w.hasAttribute("data-wpc-ela")) {
                                    if (w.classList.contains("elementor-invisible")) { w.classList.remove("elementor-invisible"); }
                                    window.wpcScrubAnimationSettings && window.wpcScrubAnimationSettings(w);
                                    window.wpcPinVisible && window.wpcPinVisible(w, false);
                                }
                            } catch (e4) {}
                            if (window.wpcRunReadyTriggerForElement && window.wpcRunReadyTriggerForElement(w)) { n++; }
                        } catch (e) {}
                    });
                });
                return n;
            };
            // v7.21.322 — MODULA PAIR HEAL (columbus /photo/ lightbox dead WITH plugin, fine
            // disabled). Modula core fires the one-shot jQuery event modula_api_after_init at
            // its ready-replay (synchronous under our replay); Modula PRO's document listener
            // — the one that constructs the lightbox + filters (config initLightbox =
            // 'modula_pro_init_lightbox' means core defers to pro) — registers only when
            // modula-pro.js lands moments later, so the event fires into the void and clicks
            // do nothing. Re-trigger per initialized gallery, gated on listener-present AND
            // no click delegation on the gallery element (provably missed); once pro
            // constructs, the click handler exists and the gate closes — idempotent without
            // any flag. Same register-then-init law as .301/.321, Modula costume.
            var wpcRetriggerModulaGalleries = function() {
                try {
                    if (!window.jQuery || !jQuery._data) { return; }
                    var mev = jQuery._data(document, "events");
                    if (!mev || !mev.modula_api_after_init) { return; }
                    [].slice.call(document.querySelectorAll(".modula-gallery-initialized")).forEach(function(g) {
                        try {
                            var gev = jQuery._data(g, "events");
                            if (gev && gev.click && gev.click.length) { return; }
                            var inst = jQuery(g).data("plugin_modulaGallery");
                            if (inst) { jQuery(document).trigger("modula_api_after_init", [inst]); }
                        } catch (e) {}
                    });
                } catch (e) {}
            };
            // v7.21.324 — DIVI GALLERY REVEAL (falknerei /tauben-und-kraehenproblem/ Bird Free
            // gallery: right column empty WITH plugin, fine disabled). Divi hides grid gallery
            // items by stylesheet default (.et_pb_gallery_grid .et_pb_gallery_item{display:none})
            // and ONLY its module init reveals the per-page set (inline display:block) + binds
            // pagination/lightbox. Under replay the gallery library registers after
            // et_pb_init_modules already ran — items stay hidden forever (register-then-init,
            // Divi costume; CDP receipt: identical matched rules both modes, only the inline
            // display differs). Gate = a grid gallery whose items are ALL display:none after
            // replay (provably missed); heal = one call to window.et_pb_init_modules() — Divi's
            // own publicly re-callable API (ajax loaders call it by design; live-proven: gallery
            // heals to native per_page reveal, menus not duplicated, zero errors).
            var diviModulesReinited = false;
            var wpcReinitDiviGalleries = function() {
                try {
                    if (diviModulesReinited || typeof window.et_pb_init_modules !== "function") { return; }
                    var gs = [].slice.call(document.querySelectorAll(".et_pb_gallery_grid"));
                    if (!gs.length) { return; }
                    var stranded = gs.some(function(g) {
                        var its = [].slice.call(g.querySelectorAll(".et_pb_gallery_item"));
                        return its.length > 0 && its.every(function(it) {
                            return getComputedStyle(it).display === "none";
                        });
                    });
                    if (!stranded) { return; }
                    diviModulesReinited = true;
                    window.et_pb_init_modules();
                } catch (e) {}
            };
            // v7.21.321 — POPUP BOOT-ORDER HEAL (columbusepoxyflooring: hidden popup played
            // YouTube AUDIO with no visible player; popup triggers dead on service pages).
            // Elementor Pro's popup module subscribes to TWO one-shot lifecycle moments in its
            // constructor — the documents-manager init-classes hook and the components:init
            // emitter. Under replay, Pro can boot AFTER elementorFrontend.init already fired
            // both: the popup document class never registers, popups stay attached in-flow as
            // 'base' documents (their autoplay video gets readied and plays, display:none and
            // all), and popup:open/off_canvas:* URL actions never land (clicks dead).
            // documentClasses.popup missing PROVES the whole Pro components:init wave missed
            // (same constructor registers both), so re-running each module's
            // onFrontendComponentsInit is a pure diff-replay of provably-missed callbacks —
            // urlActions.addAction overwrites by key, so it is idempotent by construction.
            // Then stuck popup docs are re-attached so Pro adopts them natively (detaches from
            // flow, killing the rogue player); popup content is only ever readied again by
            // Pro's own popup-open flow = exact parity with the un-optimized site.
            // v7.21.347 — E-GALLERY TERMINAL PAINT (columbus cleanroom: 6 items visible-empty
            // WITH plugin, painted with disableWPC). EGallery lazyload sets inline
            // background-image from data-thumbnail on Image.onload with NO onerror/retry;
            // under replay the per-item loading latch strands unpainted items (variant-
            // dependent; runReadyTrigger re-construct measured NOT to repaint). The belt is
            // the lib's own paint verbatim: fill only what is still empty — native wins
            // every race, pixel parity by construction.
            var wpcGalleryThumbObserver = null;
            var wpcPaintGalleryThumb = function(el) {
                try {
                    var bg = getComputedStyle(el).backgroundImage;
                    if (bg && bg !== "none") { return; }
                    var th = el.getAttribute("data-thumbnail");
                    if (!th || !/^https?:/i.test(th)) { return; }
                    el.style.backgroundImage = 'url("' + th.replace(/"/g, '%22') + '")';
                    el.classList.add("e-gallery-image-loaded");
                } catch (e) {}
            };
            var wpcFillUnpaintedGalleryThumbs = function() {
                try {
                    if (!wpcGalleryThumbObserver && typeof window.IntersectionObserver === "function") {
                        wpcGalleryThumbObserver = new IntersectionObserver(function(entries) {
                            entries.forEach(function(en) {
                                if (en.isIntersecting) {
                                    wpcGalleryThumbObserver.unobserve(en.target);
                                    wpcPaintGalleryThumb(en.target);
                                }
                            });
                        });
                    }
                    var vh = window.innerHeight || 800;
                    [].slice.call(document.querySelectorAll(".e-gallery-image[data-thumbnail]")).forEach(function(el) {
                        try {
                            var bg = getComputedStyle(el).backgroundImage;
                            if (bg && bg !== "none") { return; }
                            var r = el.getBoundingClientRect();
                            if (r.width > 0 && r.bottom >= 0 && r.top <= vh) { wpcPaintGalleryThumb(el); }
                            else if (wpcGalleryThumbObserver) { wpcGalleryThumbObserver.observe(el); }
                            else { wpcPaintGalleryThumb(el); }
                        } catch (e) {}
                    });
                } catch (e) {}
            };
            // v7.21.347b — YT IFRAME-API ONE-SHOT (columbus /videos-gallery/: Smash Balloon
            // top player never builds; clicks below swap nothing). Native order defines
            // window.onYouTubeIframeAPIReady BEFORE the API script loads; replay inverted it,
            // the API called a not-yet-existing global once and never again (YT.loaded=1,
            // callback defined, players empty — measured; calling it builds sby_player0).
            // Gate = provably missed: API ready + callback present + an sby player wrap
            // still EMPTY. One call, exactly what the API would have done; if it fired
            // naturally the wraps have children and the gate never opens.
            var youtubeApiRearmed = false;
            var youtubeApiTries = 0;
            var wpcRearmYoutubeApiReady = function() {
                try {
                    if (youtubeApiRearmed || youtubeApiTries++ > 15) { return; }
                    // the API lands late in replay: re-arm until it exists or tries run out
                    if (!window.YT || window.YT.loaded !== 1 || typeof window.onYouTubeIframeAPIReady !== "function") {
                        setTimeout(wpcRearmYoutubeApiReady, 800);
                        return;
                    }
                    var empty = [].slice.call(document.querySelectorAll(".sby_player_wrap")).some(function(w) { return !w.querySelector("iframe,video"); });
                    if (!empty) { return; }
                    youtubeApiRearmed = true;
                    window.onYouTubeIframeAPIReady();
                } catch (e) {}
            };
            var wpcRegisterPopupDocumentClass = function() {
                try {
                    var ef = window.elementorFrontend, pf = window.elementorProFrontend;
                    if (!ef || !ef.documentsManager || !ef.hooks || !pf || !pf.modules) { return; }
                    var dm = ef.documentsManager;
                    if (dm.documentClasses && dm.documentClasses.popup) { return; }
                    ef.hooks.doAction("elementor/frontend/documents-manager/init-classes", dm);
                    for (var k in pf.modules) {
                        var m = pf.modules[k];
                        if (m && typeof m.onFrontendComponentsInit === "function") {
                            try { m.onFrontendComponentsInit(); } catch (e) {}
                        }
                    }
                    var stuck = [].slice.call(document.querySelectorAll('[data-elementor-type="popup"]')).filter(function(e) {
                        return !e.closest(".elementor-popup-modal");
                    });
                    stuck.forEach(function(e) {
                        try { delete dm.documents[e.getAttribute("data-elementor-id")]; } catch (x) {}
                    });
                    if (stuck.length) { try { dm.attachDocumentsClasses(); } catch (e) {} }
                } catch (e) {}
            };
            // Full lane: register late handlers unconditionally, then heal stranded widgets.
            if (!revealOnly) { wpcFireElementorInitOnce(); wpcRetriggerUninitializedWidgets(); wpcRegisterPopupDocumentClass(); wpcRetriggerModulaGalleries(); wpcReinitDiviGalleries(); }
            setTimeout(wpcFillUnpaintedGalleryThumbs, 1200);
            setTimeout(wpcRearmYoutubeApiReady, 1200);
            setTimeout(function() {
                if (!revealOnly) { wpcRetriggerUninitializedWidgets(); wpcRegisterPopupDocumentClass(); wpcRetriggerModulaGalleries(); wpcReinitDiviGalleries(); } // re-trigger any that still didn't take
                wpcFillUnpaintedGalleryThumbs();
                [].slice.call(document.querySelectorAll(".swiper:not(.swiper-initialized)")).forEach(function(sw) {
                    try {
                        var cs = getComputedStyle(sw);
                        if (cs.visibility === "hidden" || cs.opacity === "0") { sw.style.visibility = "visible"; sw.style.opacity = "1"; }
                    } catch (e) {}
                });
            }, 1600);
            setTimeout(function() {
                // v364 third pass: the door may hold both earlier passes while Elementor's
                // own late-registration replay gets its turn; on legacy (no replay ever)
                // the door opens 3s after the registrar invocation — this pass collects it.
                if (!revealOnly) { wpcRetriggerUninitializedWidgets(); }
            }, 6200);
        } catch (e) {}
    }
    // v7.21.312 — OWNED CLASSES ARE STATE, NOT ONE-TIME ADDS: a delayed theme script
    // replaying documentElement.className = 'js' (falknerei no-js swap) wiped
    // wpc-bgl255 the same tick the gesture armed it — every :where(html.wpc-bgl255)
    // bg park stayed dead (blank Divi loop cards). Every class the loader owns is
    // re-asserted by a class-attribute observer whenever any writer clobbers it.
    window.wpcOwnedRootClasses = window.wpcOwnedRootClasses || {};
    window.wpcOwnRootClass = window.wpcOwnRootClass || function(c) {
        window.wpcOwnedRootClasses[c] = 1;
        try { document.documentElement.classList.add(c); } catch (e) {}
    };
    try {
        if (!window.wpcOwnedClassObserverInstalled) {
            window.wpcOwnedClassObserverInstalled = 1;
            new MutationObserver(function() {
                var de = document.documentElement;
                for (var c in window.wpcOwnedRootClasses) {
                    if (!de.classList.contains(c)) { de.classList.add(c); }
                }
            }).observe(document.documentElement, { attributes: true, attributeFilter: ["class"] });
        }
    } catch (e) {}
    try {
        window.addEventListener("wpc-scripts-loaded", function() {
            // .303 — never yank an OPEN shim dropdown: stamping mid-hover killed the
            // :hover rule before smartmenus re-opens on the NEXT pointer event (open ->
            // blink closed -> reopen). Defer the stamp until the pointer leaves the menu.
            var wpcHoverHoldEvs = [ "pointerover", "pointerout", "pointermove" ], wpcHoverHoldOn = 0, wpcHoverHoldCap = 0, wpcHoverHoldT = 0;
            var wpcHoverHoldEnd = function() {
                if (wpcHoverHoldCap) { clearTimeout(wpcHoverHoldCap); wpcHoverHoldCap = 0; }
                if (wpcHoverHoldT) { clearTimeout(wpcHoverHoldT); wpcHoverHoldT = 0; }
                if (wpcHoverHoldOn) {
                    wpcHoverHoldOn = 0;
                    for (var k = 0; k < wpcHoverHoldEvs.length; k++) { document.removeEventListener(wpcHoverHoldEvs[k], wpcHoverHoldEv, true); }
                }
            };
            var wpcHoverHoldEv = function(e) {
                if (e && e.isTrusted === false) { return; }
                if (wpcHoverHoldCap) { clearTimeout(wpcHoverHoldCap); wpcHoverHoldCap = 0; }
                if (!wpcHoverHoldT) { wpcHoverHoldT = setTimeout(function() { wpcHoverHoldT = 0; wpcStampJsLiveAfterHover(); }, 120); }
            };
            var wpcStampJsLiveAfterHover = function() {
                try {
                    var g = document.getElementById("wpc-nav-hover-guard"), on = !!(g && g.hasAttribute("data-wpc-hold"));
                    var hold = (on && g && g.getAttribute("data-wpc-hold")) || ".elementor-nav-menu li.menu-item-has-children";
                    var owned = (on && g && g.getAttribute("data-wpc-owned")) || "";
                    var mouse = !on || !window.matchMedia || window.matchMedia("(hover:hover) and (pointer:fine)").matches;
                    var elSel = ".elementor-nav-menu li.menu-item-has-children";
                    var sel = mouse ? hold : (hold.split(",").indexOf(elSel) > -1 ? elSel : "");
                    var hov = sel ? document.querySelectorAll(sel.split(",").join(":hover,") + ":hover") : [];
                    for (var i = 0; i < hov.length; i++) {
                        if (!mouse) { setTimeout(wpcStampJsLiveAfterHover, 250); return; }
                        if (!owned || !hov[i].matches(owned)) {
                            if (!on) { setTimeout(wpcStampJsLiveAfterHover, 250); return; }
                            if (!wpcHoverHoldOn) {
                                wpcHoverHoldOn = 1;
                                for (var k = 0; k < wpcHoverHoldEvs.length; k++) { document.addEventListener(wpcHoverHoldEvs[k], wpcHoverHoldEv, { capture: true, passive: true }); }
                                wpcHoverHoldCap = setTimeout(function() { wpcHoverHoldEnd(); wpcOwnRootClass("wpc-js-live"); }, 30000);
                            }
                            return;
                        }
                    }
                    wpcHoverHoldEnd();
                    wpcOwnRootClass("wpc-js-live");
                } catch (e) {
                    try { wpcHoverHoldEnd(); } catch (x) {}
                    try { wpcOwnRootClass("wpc-js-live"); } catch (x) {}
                }
            };
            wpcStampJsLiveAfterHover();
            setTimeout(function() { wpcReinitStrandedPlugins(false); }, 1200);
        });
    } catch (e) {}
    // v7.23.15 — cssOnly: nothing is delayed, the site's handlers are live from parse, so the
    // nav-hover shim (html:not(.wpc-js-live)) retires at boot instead of waiting for a replay
    // that will never come.
    if (window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.cssOnly === 1) { try { wpcOwnRootClass("wpc-js-live"); } catch (e) {} }
    setTimeout(function() { if (!gestureSeen) { wpcReinitStrandedPlugins(true); } }, 4000);
    var gestureSeen = false, gesturePending = false, gestureQueue = [];
    function wpcOnFirstGesture(f) {
        if (gestureSeen) { f(); return; }
        gestureQueue.push(f);
    }
    (function() {
        var gestureEvents = [ "pointerdown", "keydown", "touchstart", "scroll", "mousemove", "wheel", "click" ];
        var fireGestureQueue = function(ev, again) {
            if (gestureSeen || gesturePending) { return; }
            if (!ev && window.wpcDelayV3Cfg && (+window.wpcDelayV3Cfg.scriptQueue > 0 || +window.wpcDelayV3Cfg.releaseAfterQueue > 0)) {
                var marked = document.documentElement.classList && document.documentElement.classList.contains("wpc-bgl255");
                var seen = +window.wpcDelayV3Cfg.trusted === 1 ? window.wpcHardSeen === 1 : window.wpcGestureSeen === 1 || window.wpcAfterHeroGesture === 1 || marked;
                if (!seen) {
                    if (marked) wpcOwnRootClass("wpc-bgl255");
                    try { window.wpcReleaseScriptQueue && window.wpcReleaseScriptQueue(); } catch (e) {}
                    return;
                }
            }
            if (ev && ev.__wpcOwn && window.wpcDelayV3Cfg && (+window.wpcDelayV3Cfg.scriptQueue > 0 || +window.wpcDelayV3Cfg.releaseAfterQueue > 0)) return;
            if (ev && ev.isTrusted === false && !ev.__wpcOwn && window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.trusted === 1) { return; }
            if (ev && typeof window.wpcMenusSnapshot === "function") { window.wpcMenusSnapshot(); }
            if (ev && window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.trusted === 1 && /^(?:pointerdown|touchstart|keydown|click|wheel)$/.test(ev.type) && ev.isTrusted !== false && typeof window.wpcHardNote === "function") { window.wpcHardNote(); }
            if (ev && !again && typeof window.wpcTapDefer === "function" && window.wpcTapDefer(ev, "g", function() { fireGestureQueue(ev, 1); })) { return; }
            gesturePending = true;
            gestureEvents.forEach(function(ev) { try { window.removeEventListener(ev, fireGestureQueue, true); } catch (e) {} });
            // v7.23.15 — cssOnly: the first gesture IS the engagement evidence. A delay page sets
            // __wpcEngaged when the gesture-triggered replay completes (wpc-scripts-loaded), which
            // never fires without a replay; without this the crit sweep's engagement gate would hold
            // the crit block forever on a direct desktop visit (no referrer, no link hover).
            // The repeat-visitor stamp is written at replay completion on a delay page; here the
            // first gesture is that moment, or the evidenced-visit kick above never fires again.
            if (window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.cssOnly === 1) {
                window.__wpcEngaged = 1;
                try {
                    var wpcCssStamp = function() { localStorage.setItem("fresh", String(Date.now())); };
                    if (+window.wpcDelayV3Cfg.trusted !== 1 || (ev && ev.isTrusted !== false && /^(?:pointerdown|touchstart|keydown|click|wheel)$/.test(ev.type))) { wpcCssStamp(); }
                    else {
                        var wpcCssHard = [ "pointerdown", "touchstart", "keydown", "click", "wheel" ], wpcCssOn = function(h) {
                            if (h.isTrusted === false) { return; }
                            wpcCssHard.forEach(function(t) { window.removeEventListener(t, wpcCssOn, true); });
                            try { wpcCssStamp(); } catch (e) {}
                        };
                        wpcCssHard.forEach(function(t) { window.addEventListener(t, wpcCssOn, { passive: true, capture: true }); });
                    }
                } catch (e) {}
            }
            var flush = function() {
                gesturePending = false;
                if (gestureSeen) { return; }
                gestureSeen = true;
                if (!ev || !ev.__wpcOwn) try { window.wpcReleaseScriptQueue && window.wpcReleaseScriptQueue(true); } catch (e) {}
                wpcOwnRootClass("wpc-bgl255");
                gestureQueue.splice(0).forEach(function(f) { try { f(); } catch (e) {} });
                setTimeout(function() { wpcRestoreParkedImages(true); }, 400);
                setTimeout(wpcUnhideStuckInvisibleElements, 2500);
            };
            if (!again && typeof window.wpcAfterInput === "function") { window.wpcAfterInput(flush, ev); } else { flush(); }
        };
        gestureEvents.forEach(function(ev) { window.addEventListener(ev, fireGestureQueue, { passive: true, capture: true }); });
        // v7.22.29 — A GESTURE BEFORE THE LOADER IS STILL A GESTURE. The head arm records the
        // visitor's first movement as html.wpc-bgl255; a loader arriving after it (slow link,
        // 80KB body-end script) must honour it or the parked CSS waits for a movement that may
        // never come (lawyerscolumbusohio under throttle: css-live true, 8 sheets parked at 12s).
        if ((typeof window.pageYOffset === "number" ? window.pageYOffset : 0) > 0
            || (window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.releaseNeedsGesture === 1 ? window.wpcGestureSeen === 1 : window.wpcGestureSeen === 1 || document.documentElement.classList && document.documentElement.classList.contains("wpc-bgl255"))) { fireGestureQueue(); }
    })();
    // v7.22.29 — CSS-LIVE MEANS ALL CSS. The class is claimed by two writers: the used-css boot
    // (rest attached) and this loader (parked restored). Either alone let JS replay on a
    // half-styled document. The loader's two success paths now wait for the rest link to
    // carry its href (capped at 4s so nothing is withheld forever); the boot side waits for
    // the parked links to be gone.
    function wpcMarkCssLiveWhenRestAttached() {
        try {
            if (!document.querySelector('link[data-wpc-rest]:not([href])')) { wpcOwnRootClass("wpc-css-live"); return; }
            if (wpcMarkCssLiveWhenRestAttached.w) { return; }
            wpcMarkCssLiveWhenRestAttached.w = 1;
            var iv = setInterval(function() {
                if (!document.querySelector('link[data-wpc-rest]:not([href])')) { clearInterval(iv); wpcOwnRootClass("wpc-css-live"); }
            }, 60);
            setTimeout(function() { clearInterval(iv); wpcOwnRootClass("wpc-css-live"); }, 4000);
        } catch (e) { wpcOwnRootClass("wpc-css-live"); }
    }
    var wpcFlipLiveSeen = function(e) {
        var l = e && e.target;
        l && "LINK" === l.tagName && "print" !== l.getAttribute("media") && (!(typeof WPC_V7 !== "undefined" && WPC_V7 && window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.v7 && +window.wpcDelayV3Cfg.v7.errorNotLive === 1) || e.type !== "error") && (l.__wpcLive = 1);
    };
    try {
        var wpcFlipLiveAdd = window.wpcNativeAddEventListener || EventTarget.prototype.addEventListener;
        wpcFlipLiveAdd.call(document, "load", wpcFlipLiveSeen, !0);
        wpcFlipLiveAdd.call(document, "error", wpcFlipLiveSeen, !0);
    } catch (z) {}
    function wpcFlipLive(l) {
        if (!l.hasAttribute("data-wpc-flip") || l.__wpcLive || window.wpcDelayV3Cfg && 1 === +window.wpcDelayV3Cfg.retireLiveOff) return !0;
        var mq = l.getAttribute("media") || "";
        if (mq && "all" !== mq && "print" !== mq) try {
            if (window.matchMedia && !window.matchMedia(mq).matches) return !0;
        } catch (z) {}
        var since = l.__wpcLiveSince || (l.__wpcLiveSince = Date.now());
        return Date.now() - since >= 4e3;
    }
    function wpcRestRetireReady() {
        var parked = [].slice.call(document.querySelectorAll('link[rel^="wpc-"],style[type^="wpc-"],style[type^="wpc/"],link[data-wpc-tm],link[data-wpc-lf]'));
        for (var i = 0; i < parked.length; i++) {
            var el = parked[i];
            if (el.hasAttribute("data-wpc-ucss") || el.hasAttribute("data-wpc-ucss-rest")) { continue; }
            if (el.tagName.toLowerCase() === "link" && /^wpc-/.test(el.getAttribute("rel") || "") === false) {
                if (el.hasAttribute("data-wpc-lf") && el.getAttribute("href") && el.getAttribute("media") !== "print") { continue; }
                if (el.hasAttribute("data-wpc-tm") && !el.hasAttribute("data-wpc-lf") && el.getAttribute("media") !== "print") { continue; }
            }
            return false;
        }
        var live = [].slice.call(document.querySelectorAll('link[rel="stylesheet"]'));
        for (var j = 0; j < live.length; j++) {
            var l = live[j];
            if (l.hasAttribute("data-wpc-ucss") || l.hasAttribute("data-wpc-ucss-rest") || !l.getAttribute("href")) { continue; }
            if (l.getAttribute("media") === "print" && l.hasAttribute("data-wpc-flip")) { return false; }
            if (!l.sheet && !l.__wpcLive) { return false; }
            if (!wpcFlipLive(l)) { return false; }
        }
        return true;
    }
    function wpcCritCopies() {
        if (!window.wpcDelayV3Cfg || +window.wpcDelayV3Cfg.critRetire !== 1) { return []; }
        if (document.querySelector("link[data-wpc-ucss]")) { return []; }
        return [].slice.call(document.querySelectorAll("style#wpc-critical-css,style#wpc-header-css-slice")).filter(function(s) {
            return !s.hasAttribute("data-wpc-retired");
        });
    }
    function wpcKeepFacesOfCopy(copy) {
        try {
            var faces = String(copy.textContent || "").match(/@font-face\s*\{[^}]*\}/gi);
            if (!faces || !faces.length) { return; }
            var carrier = document.getElementById("wpc-crit-faces");
            if (!carrier) {
                carrier = document.createElement("style");
                carrier.id = "wpc-crit-faces";
                (copy.parentNode || document.head).insertBefore(carrier, copy);
            }
            var held = String(carrier.textContent || "");
            var missing = faces.filter(function(f) { return held.indexOf(f) === -1; });
            if (missing.length) { carrier.textContent = held + missing.join(""); }
        } catch (e) {}
    }
    function wpcKeepSliderRulesOfCopy(copy) {
        try {
            var re = /:not\(\.n2-ss-loaded\)|ss3-force-full-width/;
            var collect = function(rules, depth) {
                var out = [];
                for (var i = 0; i < rules.length; i++) {
                    var r = rules[i];
                    if (r.selectorText) {
                        if (re.test(r.selectorText)) { out.push(r.cssText); }
                    } else if (r.cssRules && depth < 3) {
                        var inner = collect(r.cssRules, depth + 1), text = String(r.cssText || ""), at = text.indexOf("{");
                        if (inner.length && at > 0) { out.push(text.substring(0, at).replace(/\s+$/, "") + "{" + inner.join("") + "}"); }
                    }
                }
                return out;
            };
            var keep = collect((copy.sheet && copy.sheet.cssRules) || [], 0);
            if (!keep.length) { return; }
            var carrier = document.getElementById("wpc-crit-keep");
            if (!carrier) {
                carrier = document.createElement("style");
                carrier.id = "wpc-crit-keep";
                (copy.parentNode || document.head).insertBefore(carrier, copy);
            }
            var held = String(carrier.textContent || "");
            var missing = keep.filter(function(t) { return held.indexOf(t) === -1; });
            if (missing.length) { carrier.textContent = held + missing.join(""); }
        } catch (e) {}
    }
    function wpcRetireRestWhenOriginalsLive() {
        if (wpcRetireRestWhenOriginalsLive.armed) { return; }
        wpcRetireRestWhenOriginalsLive.armed = 1;
        var started = Date.now();
        var attempt = function() {
            try {
                var rest = [].slice.call(document.querySelectorAll("link[data-wpc-ucss-rest]")).filter(function(r) {
                    var q = r.getAttribute("data-wpc-ucss-rest") || "all";
                    if (q === "all" || !window.matchMedia) { return true; }
                    try { return window.matchMedia(q).matches; } catch (e) { return true; }
                });
                var copies = wpcCritCopies();
                if (!rest.length && !copies.length) { return true; }
                if (document.readyState !== "complete") { return false; }
                for (var k = 0; k < rest.length; k++) {
                    if (!rest[k].getAttribute("href") || rest[k].getAttribute("media") === "print" || !rest[k].sheet) { return false; }
                }
                if (!wpcRestRetireReady()) { return false; }
                if (copies.length && !document.documentElement.classList.contains("wpc-css-live")) { return false; }
                wpcSwapNtOn();
                try {
                    rest.forEach(function(r) { r.setAttribute("media", "not all"); r.setAttribute("data-wpc-rest-retired", "1"); });
                    wpcRestFocusGuardDrop();
                    copies.forEach(function(s) {
                        wpcKeepFacesOfCopy(s);
                        wpcKeepSliderRulesOfCopy(s);
                        s.setAttribute("media", "not all");
                        s.setAttribute("data-wpc-retired", "1");
                    });
                } finally {
                    wpcSwapNtEnd();
                }
                return true;
            } catch (e) { return true; }
        };
        if (attempt()) { return; }
        var iv = setInterval(function() {
            if (attempt()) { clearInterval(iv); return; }
            if (Date.now() - started > 3e4) { clearInterval(iv); wpcRetireRestWhenOriginalsLive.armed = 0; }
        }, 250);
    }
    window.wpcRetireRestWhenOriginalsLive = wpcRetireRestWhenOriginalsLive;
    // v7.21.282 — CAPTURED, NOT LIVE-QUERIED: the rest-boot consumes its link markers
    // after arming, so a live querySelector here went false post-load and the 2.5s
    // barrier timer restored the parked css + fonts with zero interaction (staging FL
    // 1.1s -> 3.2s). Presence at loader parse is the durable fact.
    // .286 — the links emit at BODY-END and the loader parses before them: parse-time
    // capture read false, and by the 2.5s barrier the rest-boot had consumed the
    // markers, so the live query was false too (staging mobile: cmb+fonts restored on
    // the timer, 276KB back on the lab wire). STICKY capture, re-evaluated at DCL
    // (after body parse, before the boot consumes) and on every gate call until true.
    var usedCssPresent = !!document.querySelector("link[data-wpc-ucss],link[data-wpc-ucss-rest]");
    function wpcMarkUsedCssPresent() {
        if (!usedCssPresent) {
            try { usedCssPresent = !!document.querySelector("link[data-wpc-ucss],link[data-wpc-ucss-rest]"); } catch (e) {}
        }
    }
    if (document.readyState === "loading") { document.addEventListener("DOMContentLoaded", wpcMarkUsedCssPresent); } else { wpcMarkUsedCssPresent(); }
    // v7.21.294 — NO-USED-CSS SITES RIDE THE SAME GATE. Without a used-css template the
    // restores used to run on their own short timers (the lab-visible tail); now they
    // queue for gesture like everywhere else, and this belt flushes the queue at 8s of
    // zero interaction so a never-gesturing visitor (bots, deep-links, idle reads) still
    // ends fully styled. Gesture always wins the race; used-css sites never reach here.
    // .295 — the 8s timer LANDED INSIDE THE LAB WINDOW (datafield GTmetrix: TTI 9.6s,
    // Fully Loaded 9.7s — the trace waited for the wave and TBT's window stretched with
    // it). No timer: a human cannot SEE below-fold content without a gesture (anchor
    // deep-links fire via the pageYOffset>0 boot), so the only gesture-less viewers are
    // labs — exactly who must never see the wave. The belt now flushes on visibility
    // loss instead: a reader who backgrounds the tab returns to a styled page. A timer
    // remains available as an explicit opt-in (noUcssBeltMs cfg), never a default.
    var noUsedCssFlushed = false;
    function wpcFlushGestureQueueWithoutUsedCss() {
        if (noUsedCssFlushed || gestureSeen || usedCssPresent) { return; }
        wpcMarkUsedCssPresent();
        if (usedCssPresent) { return; }
        noUsedCssFlushed = true;
        gestureSeen = true;
        if (!(window.wpcDelayV3Cfg && (+window.wpcDelayV3Cfg.scriptQueue > 0 || +window.wpcDelayV3Cfg.releaseAfterQueue > 0))) wpcOwnRootClass("wpc-bgl255");
        gestureQueue.splice(0).forEach(function(f) { try { f(); } catch (e) {} });
        setTimeout(function() { wpcRestoreParkedImages(true); }, 400);
    }
    // Registered via the on-PROPERTY, not addEventListener: visibilitychange is one of
    // the four events our own AEL patch captures into the replay registry, so a patched
    // registration only fires post-gesture — the void, exactly when it's useless. The
    // property lane bypasses the patch; the page's own handler (rare) is chained.
    try {
        var previousVisibilityHandler = document.onvisibilitychange;
        document.onvisibilitychange = function(ev) {
            try { if (previousVisibilityHandler) { previousVisibilityHandler.call(this, ev); } } catch (e) {}
            if (document.visibilityState === "hidden") { wpcFlushGestureQueueWithoutUsedCss(); }
        };
    } catch (e) {}
    if (+((window.wpcDelayV3Cfg || {}).noUcssBeltMs) > 0) {
        setTimeout(wpcFlushGestureQueueWithoutUsedCss, +window.wpcDelayV3Cfg.noUcssBeltMs);
    }
    var cssIdleReleased = false;
    function wpcReleaseCssAtIdle() {
        if (cssIdleReleased || gestureSeen || !(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.cssReleaseIdle === 1)) { return; }
        cssIdleReleased = true;
        if (!(window.wpcDelayV3Cfg && (+window.wpcDelayV3Cfg.scriptQueue > 0 || +window.wpcDelayV3Cfg.releaseAfterQueue > 0))) wpcOwnRootClass("wpc-bgl255");
        gestureQueue.splice(0).forEach(function(f) { try { f(); } catch (e) {} });
    }
    window.wpcReleaseCssAtIdle = wpcReleaseCssAtIdle;
    function wpcRestoreNeedsGesture() {
        wpcMarkUsedCssPresent();
        return !gestureSeen && !cssIdleReleased && (usedCssPresent || !noUsedCssFlushed)
            && !(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.restoreGesture === 0);
    }
    window.wpcRestoreNeedsGesture = wpcRestoreNeedsGesture;
    // v7.24.05 — A TRAILING INLINE CARRIER NEVER WAITS FOR A GESTURE. The gesture gate exists
    // to keep the parked sheets off the lab wire, and the atomic restore exists so no carrier
    // applies while a LATER sheet that overrides it is still parked. An inline block (or its
    // sidecar) with no parked sheet after it in document order is the last word in the cascade
    // either way; holding it only hides page-scoped rules the crit missed until the visitor
    // moves (wpcompress.com/secret-offer: .wlx .mps{display:none} lived only in the 86KB body
    // block, sidecar'd and parked, so the mobile plan row rendered above the fold as bare text
    // until the first mousemove). Released on the same LCP/interaction/3s path as the crit swap.
    //
    // A carrier is released early only when it carries an above-the-fold rule the crit lacks:
    // a rule whose selector matches an element in the viewport and is not among the crit's own
    // selectors (secret-offer's .wlx .mps). A carrier whose ATF rules the crit already has waits
    // with the parked sheets: webdesign4u.com.au (2026-09-28), the Divi module-design sidecar
    // (91 KB) and the Divi Toolbox sidecar were released at load for rules the crit carried, and
    // their Font Awesome rules pulled three FA woff2 files onto the load (39 requests / 2.8 MB
    // against 24 / 1.3 MB on 7.24.04). The test reads the carrier into a constructed sheet,
    // which is never adopted, so nothing it declares applies or fetches. Anything it cannot
    // answer (no crit tag, no constructable sheets, a failed read, an @import, too many rules)
    // releases as before, so the secret-offer fix can never regress.
    //
    // The question is "would this rule change what is painted before a gesture", so a rule
    // that needs a user action (:hover, :focus, :active, :visited, :focus-within,
    // :focus-visible) is skipped, not stripped and probed, and an element counts only when it
    // is rendered and visible. wpcompress.com/pricing (2026-09-29): the crit carries no
    // interaction states, so every .btn:hover rule for a visible button read as missing, and
    // the closed checkout modal (position:fixed, visibility:hidden, opacity:0; its ribbon
    // display:none, measured through its parent's box) read as in view; the 44 KB sidecar was
    // released at ~350 ms, its relayout repainted the fading consent card into a later LCP
    // candidate and pulled three CircularStd files onto the load: PSI mobile 87-93 against 100
    // on 7.24.04.
    var wpcTrailingCarrier = 0;
    function wpcCarrierRuleIsMissingAtf(sheet, critSelectors) {
        var vh = window.innerHeight || 0, vw = window.innerWidth || 0, seen = 0, t0 = Date.now();
        var isRendered = function(el) {
            if (typeof el.checkVisibility === "function") {
                return el.checkVisibility({ opacityProperty: true, visibilityProperty: true });
            }
            // visibility inherits, so the element's own value answers; display and opacity do
            // not, so every ancestor is read.
            var style = window.getComputedStyle(el);
            if (style.visibility === "hidden" || style.visibility === "collapse") { return false; }
            for (var node = el; node && node.nodeType === 1; node = node.parentElement) {
                var nodeStyle = window.getComputedStyle(node);
                if (nodeStyle.display === "none" || +nodeStyle.opacity === 0) { return false; }
            }
            return true;
        };
        var inView = function(el) {
            if (!isRendered(el)) { return false; }
            // A rendered element with an empty box (an icon or spacer the carrier sizes) is
            // placed by its parent; a hidden one has no place and never borrows one.
            var r = el.getBoundingClientRect();
            if (!r.width && !r.height && el.parentElement) { r = el.parentElement.getBoundingClientRect(); }
            return (r.width || r.height) && r.bottom > 0 && r.top < vh && r.right > 0 && r.left < vw;
        };
        var walk = function(rules) {
            for (var i = 0; i < rules.length; i++) {
                var rule = rules[i];
                if (++seen > 4000 || Date.now() - t0 > 150) { return true; }
                if (rule.cssRules && !rule.selectorText) {
                    if (rule.media && !window.matchMedia(rule.media.mediaText).matches) { continue; }
                    if (walk(rule.cssRules)) { return true; }
                    continue;
                }
                if (!rule.selectorText) { continue; }
                var parts = rule.selectorText.split(",");
                for (var p = 0; p < parts.length; p++) {
                    var selector = parts[p].trim().replace(/\s+/g, " ");
                    if (critSelectors[selector]) { continue; }
                    if (/:(hover|focus|active|visited|focus-within|focus-visible)\b/.test(selector)) { continue; }
                    var probe = selector.replace(/::?(before|after|placeholder|selection|marker|first-line|first-letter)\b/g, "");
                    var els;
                    try { els = document.querySelectorAll(probe || "*:not(*)"); } catch (e) { continue; }
                    for (var k = 0; k < els.length && k < 10; k++) {
                        if (inView(els[k])) { return true; }
                    }
                }
            }
            return false;
        };
        return walk(sheet.cssRules);
    }
    function wpcCarrierDecide(el, critSelectors, release) {
        try {
            if (!critSelectors || typeof CSSStyleSheet !== "function" || !CSSStyleSheet.prototype.replaceSync) { release(); return; }
            var judge = function(text) {
                try {
                    var sheet = new CSSStyleSheet();
                    sheet.replaceSync(String(text || ""));
                    if (/@import/i.test(text) || wpcCarrierRuleIsMissingAtf(sheet, critSelectors)) { release(); }
                } catch (e) { release(); }
            };
            if (el.tagName.toLowerCase() !== "link") { judge(el.textContent); return; }
            if (!window.fetch) { release(); return; }
            fetch(el.href, { credentials: "same-origin" }).then(function(r) {
                if (!r.ok) { throw new Error("status"); }
                return r.text();
            }).then(judge, release);
        } catch (e) { release(); }
    }
    function wpcCritSelectors() {
        try {
            var crit = document.getElementById("wpc-critical-css");
            if (!crit || !crit.sheet) { return null; }
            var out = {};
            var add = function(rules) {
                for (var i = 0; i < rules.length; i++) {
                    if (rules[i].cssRules && !rules[i].selectorText) { add(rules[i].cssRules); continue; }
                    if (!rules[i].selectorText) { continue; }
                    rules[i].selectorText.split(",").forEach(function(s) { out[s.trim().replace(/\s+/g, " ")] = 1; });
                }
            };
            add(crit.sheet.cssRules);
            return out;
        } catch (e) { return null; }
    }
    function wpcReleaseTrailingCarrier() {
        if (wpcTrailingCarrier) { return; }
        wpcTrailingCarrier = 1;
        try {
            var all = [].slice.call(document.querySelectorAll('link[rel="wpc-stylesheet"],link[rel="wpc-mobile-stylesheet"],link[rel="wpc-late-stylesheet"],link[data-wpc-tm][media="print"],style[type="wpc-stylesheet"],style[type="wpc-mobile-stylesheet"],style[type="wpc-late-stylesheet"]'));
            var i = all.length;
            while (i-- > 0) {
                if (all[i].tagName.toLowerCase() === "link" && all[i].getAttribute("data-wpc-sc") !== "1") { break; }
            }
            var critSelectors = wpcCritSelectors();
            for (var j = i + 1; j < all.length; j++) {
                (function(el) {
                    if (el.id && el.id.indexOf("wpc-") === 0) { return; }
                    if (el.hasAttribute("data-wpc-hold")) { return; }
                    wpcCarrierDecide(el, critSelectors, function() {
                        // A gesture may have restored it meanwhile; release only a still-parked carrier.
                        if (el.tagName.toLowerCase() === "link") {
                            if (/^wpc-/.test(el.getAttribute("rel") || "")) { el.__wpcSwapOnLoad = 1; wpcSwapNtHold(el); el.setAttribute("rel", "stylesheet"); wpcOwnRootClass("wpc-trail05"); }
                        } else if (/^wpc-/.test(el.getAttribute("type") || "")) {
                            wpcSwapNtOn(); el.setAttribute("type", "text/css"); wpcSwapNtEnd(); wpcOwnRootClass("wpc-trail05");
                        }
                    });
                })(all[j]);
            }
        } catch (e) {}
    }
    // A Google/Bunny Fonts sheet whose families' first-screen faces (cfg.gfFirst) are all inline in #wpc-font-faces waits with the parked sheets.
    var wpcGfInline = null;
    function wpcGfWeight(w) {
        w = String(w || "400").toLowerCase();
        if (w === "bold") { return 700; }
        if (w === "normal") { return 400; }
        return parseInt(w, 10) || 400;
    }
    function wpcGfName(f) {
        return String(f || "").replace(/["']/g, "").replace(/[-\s]+/g, " ").trim().toLowerCase();
    }
    function wpcGfFaceRows(css, late) {
        var re = /@font-face\s*\{([^{}]*)\}/gi, m;
        while ((m = re.exec(css))) {
            var body = m[1];
            if (!/url\(/i.test(body)) { continue; }
            var fam = wpcGfName((body.match(/font-family\s*:\s*([^;]+)/i) || [])[1]);
            if (!fam || / fallback$/.test(fam)) { continue; }
            var w = ((body.match(/font-weight\s*:\s*([^;]+)/i) || [])[1] || "400").trim().split(/\s+/);
            wpcGfInline.push([fam, wpcGfWeight(w[0]), wpcGfWeight(w[w.length - 1]), /font-style\s*:\s*(?:italic|oblique)/i.test(body) ? "italic" : "normal", late]);
        }
    }
    function wpcGfInlineFaces() {
        if (wpcGfInline) { return wpcGfInline; }
        wpcGfInline = [];
        try {
            var block = document.getElementById("wpc-font-faces");
            wpcGfFaceRows(block ? (block.textContent || "") : "", 0);
            var late = document.getElementById("wpc-late-faces");
            if (late && late.tagName === "STYLE" && (document.getElementById("wpc-cfg-lf") || document.getElementById("wpc-late-faces-flip"))) {
                wpcGfFaceRows(late.textContent || "", 1);
            }
        } catch (e) {}
        return wpcGfInline;
    }
    function wpcGfFamilies(href) {
        var q = String(href || "").split("#")[0], at = q.indexOf("?"), out = [];
        if (at < 0 || !/\/\/(?:fonts\.googleapis\.com\/css|fonts\.bunny\.net\/css)/i.test(q)) { return null; }
        try {
            q.substring(at + 1).split("&").forEach(function(part) {
                var kv = part.split("=");
                if (kv[0] !== "family" || !kv[1]) { return; }
                decodeURIComponent(kv[1].replace(/\+/g, " ")).split("|").forEach(function(f) {
                    f = wpcGfName(f.split(":")[0]);
                    if (f) { out.push(f); }
                });
            });
        } catch (e) { return null; }
        return out.length ? out : null;
    }
    function wpcGfHeld(href) {
        var cfg = window.wpcDelayV3Cfg;
        if (!cfg || +cfg.gfHold !== 1 || !cfg.gfFirst || !(cfg.gfFirst.length > 0)) { return false; }
        var fams = wpcGfFamilies(href);
        if (!fams) { return false; }
        var faces = wpcGfInlineFaces(), late = false;
        for (var i = 0; i < cfg.gfFirst.length; i++) {
            var t = String(cfg.gfFirst[i]).split("|"), fam = wpcGfName(t[0]), w = wpcGfWeight(t[1]), st = t[2] === "italic" ? "italic" : "normal", eager = false, byLate = false;
            if (fams.indexOf(fam) < 0) { continue; }
            for (var j = 0; j < faces.length; j++) {
                if (faces[j][0] === fam && faces[j][3] === st && w >= faces[j][1] && w <= faces[j][2]) {
                    if (faces[j][4] === 1) { byLate = true; } else { eager = true; }
                }
            }
            if (!eager && !byLate) { return false; }
            late = late || !eager;
        }
        return late ? 2 : true;
    }
    function wpcReleaseFontSheets() {
        try {
            var fontSheet = /\/\/(?:fonts\.googleapis\.com\/css|fonts\.bunny\.net\/css|use\.typekit\.net\/)|\/omgf\/|\/google-fonts\/css\//i;
            document.querySelectorAll('link[rel="wpc-stylesheet"],link[rel="wpc-mobile-stylesheet"]').forEach(function(l) {
                var href = l.getAttribute("href") || "";
                if (!fontSheet.test(href)) { return; }
                var held = wpcGfHeld(href);
                if (held) { l.setAttribute("data-wpc-gf-held", "1"); if (held === 2) { l.setAttribute("data-wpc-gf-late", "1"); } return; }
                l.setAttribute("rel", "stylesheet");
            });
        } catch (e) {}
    }
    function wpcBundleGuard(el, finish) {
        var raw = el.getAttribute("data-wpc-fb"), list = [];
        if (!raw || el.tagName.toLowerCase() !== "link") { return; }
        try { list = JSON.parse(raw); } catch (e) {}
        list = (Array.isArray(list) ? list : []).filter(function(h) { return typeof h === "string" && h.length < 600 && /^\/(?!\/)/.test(h); }).slice(0, 64);
        if (!list.length) { return; }
        var failed = function(ev) {
            if (el.__wpcFb) { return; }
            el.__wpcFb = 1;
            ev && ev.stopImmediatePropagation();
            var at = el, pending = list.length, settled = function() { if (--pending === 0 && finish) { finish(true); } };
            list.forEach(function(h) {
                var l2 = document.createElement("link");
                l2.rel = "stylesheet";
                l2.href = h;
                l2.addEventListener("load", settled, { once: true });
                l2.addEventListener("error", settled, { once: true });
                wpcSheetFallbackAt(at, l2);
                at = l2;
            });
        };
        el.addEventListener("error", failed, { once: true });
        el.addEventListener("load", function(ev) {
            var rules = 0;
            try { rules = el.sheet ? el.sheet.cssRules.length : 0; } catch (e) { return; }
            if (!rules) { failed(ev); }
        }, { once: true });
    }
    function wpcSheetFallbackAt(el, l2) {
        l2.__wpcSwapOnLoad = 1;
        var p = el.parentNode;
        if (!p || el.hasAttribute("data-wpc-ucss") || el.hasAttribute("data-wpc-ucss-rest")) {
            (document.head || document.documentElement).appendChild(l2);
            return;
        }
        var m = el.__wpcRealMedia || el.getAttribute("data-wpc-tm") || el.getAttribute("media") || "";
        if (m === "print" && /media/.test(el.getAttribute("onload") || "")) {
            m = "";
        }
        if (m !== "" && m !== "all") {
            l2.setAttribute("media", m);
            if (m === "print") {
                l2.removeAttribute("data-wpc-flip");
            }
        }
        p.insertBefore(l2, el.nextSibling);
    }
    function swapStyles() {
        if (wpcRestoreNeedsGesture()) {
            wpcReleaseFontSheets();
            wpcReleaseTrailingCarrier();
            wpcOnFirstGesture(swapStyles);
            return;
        }
        // No subsets block has to be moved to the end of the body here to keep the restored
        // sheets from out-cascading it: the subsets are registered with the render's face owner
        // and ride #wpc-font-faces in the head, where every other first-paint face sits.
        var sel = '[rel="wpc-stylesheet"],[type="wpc-stylesheet"],[rel="wpc-mobile-stylesheet"],[type="wpc-mobile-stylesheet"]';
        var list = [].slice.call(document.querySelectorAll(sel));
        if (!list.length) {
            // Fully-absorbed pages have no deferred sheets left — the sweep must still arm.
            // .296 — THE OWED RELEASER: conceal-guards scope under html:not(.wpc-css-live);
            // on used-css pages the ucss-boot adds the class, but a no-used-css page had NO
            // adder — html:not() guards (#checkout overlay, mobile nav) concealed FOREVER
            // (wpcompress.com/upgrade: popup opened logically, visibility:hidden won). The
            // restore lane owns the release: nothing parked here = css already live.
            wpcMarkCssLiveWhenRestAttached();
            wpcRetireRestWhenOriginalsLive();
            if (document.querySelector("link[data-wpc-ucss]")) {
                wpcCritSweep();
            }
            return;
        }
        var okCount = 0, total = list.length;
        // v7.10.490 — ATOMIC CASCADE. Restoring each sheet's media on its OWN load applied the
        // deferred sheets one at a time (document.styleSheets 9 -> 34 -> 53), and every intermediate
        // count is a briefly-valid WRONG cascade: the H1 measured 30 -> 42 -> 30px, +-48px twice,
        // while the crit carried the correct value throughout. One synchronous restore at the
        // barrier below = one style recalc. Also fail-OPEN where the per-sheet handler was not: a
        // sheet that hit its timeout without firing load kept media="print" FOREVER.
        var wpcHeld = [], wpcRestored = 0, wpcHeldStyles = [];
        var wpcRestoreAll = function() {
            if (wpcRestored) {
                return;
            }
            wpcRestored = 1;
            (wpcHeld.length || wpcHeldStyles.length) && wpcSwapNtOn();
            for (var wi = 0; wi < wpcHeld.length; wi++) {
                try {
                    wpcHeld[wi][0].setAttribute("media", wpcHeld[wi][1]);
                } catch (e) {}
            }
            wpcHeld = [];
            // Both carrier classes in ONE pass: the links above and the inline styles this
            // lane held. Same task = one recalc, and the 10s belt below releases both.
            for (var si = 0; si < wpcHeldStyles.length; si++) {
                try {
                    wpcHeldStyles[si].removeAttribute("data-wpc-hold-style");
                    wpcHeldStyles[si].setAttribute("type", "text/css");
                } catch (e) {}
            }
            wpcHeldStyles = [];
            wpcSwapNtEnd();
        };
        // Kill switch: wpcDelayV3Cfg.atomicCascade=0 restores the pre-.490 per-sheet behaviour
        // without a rebuild. NOT staging-verified yet — this is the escape hatch.
        // v7.10.504: PHP now emits atomicCascade (default 1). wpc_atomic_cascade => 0 disables.
        var wpcAtomic = !!(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.atomicCascade === 1);
        if (wpcAtomic) { setTimeout(wpcRestoreAll, 1e4); }
        // This lane parks its own links (media=print) until wpcRestoreAll, so an inline
        // style applying before that barrier wins every equal-specificity tie against
        // sheets that used to override it — the same class as the late lane, one barrier
        // earlier. Proven by service-side ablation: with the crit bytes emptied the wrong
        // state still appears (parked=11, inert=0 at 343ms), so the restore lane produces
        // it unaided. Hold only when links here will actually park.
        var wpcHoldInline = wpcAtomic
            && !(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.cssBlockingFlip === 1)
            && list.some(function(el) {
                return el.tagName.toLowerCase() === "link" && !(el.id && el.id.indexOf("wpc-used-css") === 0);
            });
        var wpcInlineLive = 0;
        var ps = list.map((function(el) {
            return new Promise((function(res) {
                var done = false;
                var finish = function(ok) {
                    if (done) {
                        return;
                    }
                    done = true;
                    if (ok) {
                        okCount++;
                    }
                    res();
                };
                wpcBundleGuard(el, finish);
                el.addEventListener("load", (function() {
                    finish(true);
                }), {
                    once: true
                });
                el.addEventListener("error", (function() {
                    try {
                        var h = el.getAttribute("href") || "";
                        var ai = h.indexOf("/a:");
                        if (ai !== -1 && !el.__wpcFb) {
                            el.__wpcFb = 1;
                            var origin = h.substring(ai + 3);
                            if (origin.indexOf("http") === 0) {
                                var l2 = document.createElement("link");
                                l2.rel = "stylesheet";
                                l2.href = origin;
                                l2.setAttribute("data-wpc-flip", "1");
                                el.removeAttribute("data-wpc-flip");
                                l2.addEventListener("load", (function() {
                                    finish(true);
                                }), {
                                    once: true
                                });
                                l2.addEventListener("error", (function() {
                                    finish(false);
                                }), {
                                    once: true
                                });
                                wpcSheetFallbackAt(el, l2);
                                return;
                            }
                        }
                    } catch (e) {}
                    finish(false);
                }), {
                    once: true
                });
                if (el.id && el.id.indexOf("wpc-used-css") === 0) {
                    // used.css self-applies via its onload media-flip; a deferred rel (stale
                    // cached HTML) would never load — restore it, and never print-flip it here.
                    if (el.getAttribute("rel") !== "stylesheet") {
                        el.setAttribute("rel", "stylesheet");
                    }
                    el.setAttribute("type", "text/css");
                    setTimeout((function() {
                        finish(false);
                    }), 8e3);
                    return;
                }
                if (el.tagName.toLowerCase() === "link") {
                    el.setAttribute("data-wpc-flip", "1");
                    if (window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.cssBlockingFlip === 1) {
                        el.__wpcSwapOnLoad = 1;
                        wpcSwapNtHold(el);
                        el.setAttribute("rel", "stylesheet");
                    } else if (!el.__wpcMediaFlip) {
                        el.__wpcMediaFlip = 1;
                        var wpcRealMedia = el.getAttribute("media") || "all";
                        el.__wpcRealMedia = wpcRealMedia;
                        el.setAttribute("media", "print");
                        if (wpcAtomic) {
                            wpcHeld.push([ el, wpcRealMedia ]);
                        } else {
                            el.__wpcSwapOnLoad = 1;
                            el.addEventListener("load", (function() {
                                try { el.setAttribute("media", wpcRealMedia); } catch (e) {}
                            }), { once: true });
                        }
                        el.setAttribute("rel", "stylesheet");
                    }
                } else if (document.querySelector('link[rel="wpc-late-stylesheet"], link[data-wpc-tm][media="print"]:not([data-wpc-tm="print"])')) {
                    // Atomic restore: an inline style going live while the late lane is still
                    // parked lets any rule a parked link used to override win the whole idle
                    // window (core's dark .wp-block-button__link out-ordered the crit's blue).
                    // swapLate converts the lane to rel=stylesheet media=print (data-wpc-tm),
                    // so the parked state must match BOTH shapes — the timer path arrives
                    // after conversion and saw an empty selector (veltri 796ms tie-inversion).
                    // Hold the flip; lateCssFinish applies both carriers in ONE pass.
                    el.setAttribute("data-wpc-hold-style", "1");
                    finish(false);
                    return;
                } else if (wpcHoldInline) {
                    // Same invariant, this lane's own barrier: released in wpcRestoreAll
                    // (with the links, one recalc) and by lateCssFinish as a belt.
                    el.setAttribute("data-wpc-hold-style", "lane");
                    wpcHeldStyles.push(el);
                    finish(false);
                    return;
                }
                if (el.tagName.toLowerCase() !== "link") {
                    wpcSwapNtOn();
                    wpcInlineLive = 1;
                }
                el.setAttribute("type", "text/css");
                setTimeout((function() {
                    finish(false);
                }), 6e3);
            }));
        }));
        wpcInlineLive && wpcSwapNtEnd();
        Promise.all(ps).then((function() {
            // Unconditional and BEFORE the sweep gate: crit leaving and the real cascade arriving in
            // the same task is one recalc, and a sheet must never stay inert because the gate failed.
            wpcRestoreAll();
            wpcMarkCssLiveWhenRestAttached();
            wpcRetireRestWhenOriginalsLive();
            // Inline <style> entries never fire load and dilute okCount below the floor;
            // when used.css links exist THEY are the authority on when crit may leave.
            if (document.querySelector("link[data-wpc-ucss]") || okCount >= Math.ceil(total * .5)) {
                wpcCritSweep();
            }
        }));
    }
    function isHeavyEmbed(u) {
        var list = window.wpcDelayV3Cfg && Array.isArray(window.wpcDelayV3Cfg.heavyEmbeds) ? window.wpcDelayV3Cfg.heavyEmbeds : [];
        for (var i = 0; i < list.length; i++) {
            if (list[i] === "connect.facebook.net/" ? /^(?:https?:)?\/\/connect[.]facebook[.]net\/(?:[^/?#]+\/)?sdk[.]js(?:[?#]|$)/i.test(u) : u.indexOf(list[i]) !== -1) {
                return true;
            }
        }
        return false;
    }
    // Once the visitor has engaged, a parked frame on the heavy list is released within one viewport
    // of the screen. GoHighLevel form frames are released at the replay's end; with no
    // IntersectionObserver every heavy frame is.
    function holdsToViewport(el, u) {
        return !!window.IntersectionObserver && isHeavyEmbed(u) && !el.hasAttribute("data-wpc-form-frame");
    }
    function frameMargin() {
        return Math.max(400, window.innerHeight || 0);
    }
    function frameNear(el) {
        var r = el.getBoundingClientRect(), m = frameMargin(),
            vh = window.innerHeight || document.documentElement.clientHeight || 0, vw = window.innerWidth || document.documentElement.clientWidth || 0;
        return r.width > 0 && r.height > 0 && r.bottom > -m && r.top < vh + m && r.right > -m && r.left < vw + m;
    }
    var viewportIO = null;
    function viewportObserve(el) {
        if (!viewportIO) {
            viewportIO = new IntersectionObserver((function(entries) {
                entries.forEach((function(en) {
                    if (!en.isIntersecting) {
                        return;
                    }
                    var el = en.target, u = el.getAttribute("data-wpc-src");
                    viewportIO.unobserve(el);
                    if (u && u.trim()) {
                        restoreFrame(el, u.trim());
                    }
                }));
            }), {
                rootMargin: frameMargin() + "px"
            });
        }
        viewportIO.observe(el);
    }
    var ambientQ = [], ambientArmed = false, ambientHuman = false;
    function isAmbientMedia(el) {
        var p = el.parentElement, t = p ? p.tagName.toLowerCase() : "";
        return (t === "video" || t === "audio") && p.hasAttribute("autoplay") && (p.muted || p.hasAttribute("muted"));
    }
    function armAmbient() {
        if (ambientArmed) {
            return;
        }
        ambientArmed = true;
        var evs = ["pointerdown", "touchstart", "keydown", "wheel", "touchmove", "mousemove"], fired = false;
        function go(e) {
            if (fired || (e && e.isTrusted === false)) {
                return;
            }
            fired = true;
            ambientHuman = true;
            evs.forEach(function(n) {
                try {
                    removeEventListener(n, go, true);
                } catch (x) {}
            });
            var run = function() {
                var q = ambientQ.slice();
                ambientQ = [];
                q.forEach(function(fn) {
                    try {
                        fn();
                    } catch (x) {}
                });
            };
            typeof window.wpcAfterInput === "function" ? window.wpcAfterInput(run, e, 1) : run();
        }
        evs.forEach(function(n) {
            addEventListener(n, go, {
                capture: true,
                passive: true
            });
        });
    }
    // Once the delayed replay has started (D() sets __wpcParkedSrcReleased) an ambient video is
    // no longer held for a gesture: the replayed scripts may be the ones that size it.
    function restoreFrame(el, u) {
        if (window.wpcLcpOk && !window.wpcLcpOk()) return void window.wpcAfterLcp(function() { if (el.hasAttribute("data-wpc-src")) restoreFrame(el, u); });
        if (window.wpcPaintFirst && window.wpcPaintFirst(function() { restoreFrame(el, u); })) return;
        if (isAmbientMedia(el) && !ambientHuman && !window.__wpcParkedSrcReleased) {
            ambientQ.push(function() {
                restoreFrame(el, u);
            });
            armAmbient();
            return;
        }
        el.setAttribute("src", u);
        el.removeAttribute("data-wpc-src");
        el.classList.remove("wpc-iframe-delay");
        if (el.hasAttribute("data-wpc-pe")) {
            el.style.pointerEvents = el.getAttribute("data-wpc-pe") === "1" ? "" : el.getAttribute("data-wpc-pe");
            el.removeAttribute("data-wpc-pe");
        }
        var p = el.parentElement, pt = p ? p.tagName.toLowerCase() : "";
        if (p && (pt === "video" || pt === "audio") && !p.querySelector("source[data-wpc-src]")) {
            p.load();
            if (p.hasAttribute("autoplay")) {
                var pr = p.play();
                if (pr && pr.catch) {
                    pr.catch((function() {}));
                }
            }
        }
    }
    // Called by D() at the start of the replay, before any delayed script is appended: every
    // media source still held (queued for a gesture, or parsed after the boot tick) and every
    // poster-lane video (video.wpc-video-delay) gets its source back now.
    window.wpcRestoreHeldVideoSources = function() {
        var q = ambientQ.slice();
        ambientQ = [];
        q.forEach(function(fn) {
            try {
                fn();
            } catch (x) {}
        });
        // Each restore is fenced: this runs inside D(), and a throw here must never cost the replay.
        [].slice.call(document.querySelectorAll("source.wpc-iframe-delay")).forEach((function(el) {
            try {
                var u = el.getAttribute("data-wpc-src");
                if (u && u.trim()) {
                    restoreFrame(el, u.trim());
                }
            } catch (x) {}
        }));
        try {
            window.wpcVideoRestore && window.wpcVideoRestore();
        } catch (x) {}
    };
    function frames(heavyOnly, viewportOnly) {
        [].slice.call(document.querySelectorAll(".wpc-iframe-delay")).forEach((function(el) {
            var u = el.getAttribute("data-wpc-src");
            if (!u || !u.trim()) {
                return;
            }
            u = u.trim();
            if (isHeavyEmbed(u) !== !!heavyOnly) {
                return;
            }
            if (holdsToViewport(el, u)) {
                if (frameNear(el)) {
                    restoreFrame(el, u);
                } else {
                    viewportObserve(el);
                }
                return;
            }
            if (!viewportOnly) {
                restoreFrame(el, u);
            }
        }));
    }
    window.wpcWakeViewportFrames = function() {
        frames(true, true);
    };
    // Heavy frames a real visitor scrolls toward restore ahead of boot — a
    // below-fold booking widget loads as they approach (400px margin), while a
    // no-scroll measurement pass never triggers it. Visible-at-load frames
    // restore immediately (visible content loads — the honest semantics).
    var frameIO = null;
    function framesIO() {
        var els = [].slice.call(document.querySelectorAll(".wpc-iframe-delay"));
        if (!els.length || !window.IntersectionObserver) {
            return;
        }
        if (!frameIO) {
            frameIO = new IntersectionObserver((function(entries) {
                entries.forEach((function(en) {
                    if (!en.isIntersecting) {
                        return;
                    }
                    var el = en.target, u = el.getAttribute("data-wpc-src");
                    // v7.22.18 — A HEAVY EMBED NEEDS A HUMAN OR THE VIEWPORT, NOT A MARGIN.
                    // The 400px pre-scroll margin is right for a visitor approaching a
                    // booking widget; on a short page it also reaches a Maps iframe from
                    // the initial viewport, so the lab restored 463KB of Maps JS at ~5s
                    // with no gesture (sproduce: TBT + 16 requests every run). Heavy
                    // frames restore on IO only when actually inside the viewport, or
                    // once a human has engaged (scroll/tap sets __wpcEngaged — and that
                    // scroll re-fires this observer). Light frames keep the margin.
                    if (u && isHeavyEmbed(u.trim()) && !window.__wpcEngaged) {
                        var r = en.boundingClientRect;
                        if (!(r && r.top < (window.innerHeight || 0) && r.bottom > 0)) {
                            return;
                        }
                    }
                    frameIO.unobserve(el);
                    if (u && u.trim()) {
                        restoreFrame(el, u.trim());
                    }
                }));
            }), {
                rootMargin: "400px"
            });
        }
        els.forEach((function(el) {
            frameIO.observe(el);
        }));
    }
    var bgIO = null;
    function bgLazy() {
        var els = [].slice.call(document.querySelectorAll(".wpc-bgLazy"));
        if (!els.length) {
            return;
        }
        if (!("IntersectionObserver" in window)) {
            els.forEach((function(el) {
                el.classList.remove("wpc-bgLazy");
            }));
            return;
        }
        if (!bgIO) {
            bgIO = new IntersectionObserver((function(entries) {
                entries.forEach((function(en) {
                    if (en.isIntersecting) {
                        bgIO.unobserve(en.target);
                        en.target.classList.remove("wpc-bgLazy");
                    }
                }));
            }), {
                rootMargin: "200px 0px"
            });
        }
        els.forEach((function(el) {
            bgIO.observe(el);
        }));
    }
    function reveal() {
        [].slice.call(document.querySelectorAll(".wpc-delay-elementor")).forEach((function(el) {
            el.classList.remove("wpc-delay-elementor");
        }));
        bgLazy();
        atfAnimReveal();
        concealReveal();
        atfPinStuck();
    }
    var atfPinQueued = false, atfPinWaits = 0;
    var atfPinSkip = "nav,[role=navigation],[role=menu],[role=menubar],[role=dialog],[role=tooltip],[role=tabpanel],dialog,[hidden],[inert],[aria-hidden=true],.elementor-invisible,.et-waypoint,.et_animated,.swiper,.swiper-container,.slick-slider,.owl-carousel,.splide,.flickity-enabled,.glide,.keen-slider,.tns-outer,.n2-section-smartslider,rs-module-wrap,rs-module,sr7-module,.rev_slider_wrapper,.elementor-slides-wrapper,.carousel,.metaslider,.soliloquy-container";
    function atfPinStuck() {
        if (atfPinQueued || gestureSeen || gesturePending || window.__wpcEngaged || animOff || document.readyState === "loading") {
            return;
        }
        var cfg = window.wpcDelayV3Cfg || {};
        if (+cfg.atfReveal === 0 || +cfg.cssOnly === 1 || !document.querySelector('script[type="text/placeholder"]')) {
            return;
        }
        atfPinQueued = true;
        var nav = null;
        try {
            nav = performance.getEntriesByType("navigation")[0];
        } catch (e) {}
        if (nav && !(nav.domContentLoadedEventEnd > 0) && atfPinWaits++ < 100) {
            setTimeout(function() {
                atfPinQueued = false;
                atfPinStuck();
            }, 50);
            return;
        }
        var go = function() {
            setTimeout(function() {
                atfPinQueued = false;
                if (gestureSeen || gesturePending || window.__wpcEngaged) {
                    return;
                }
                try {
                    atfPinScan();
                } catch (e) {}
            }, 0);
        };
        try {
            var io = new IntersectionObserver(function() {
                io.disconnect();
                go();
            });
            io.observe(document.body);
        } catch (e) {
            setTimeout(go, 50);
        }
    }
    function atfPinScan() {
        var vw = window.innerWidth || 0, vh = window.innerHeight || 0, body = document.body;
        if (!vw || !vh || !body) {
            return;
        }
        var gx = 24, gy = 16, cw = vw / gx, ch = vh / gy, shown = [], hidden = [], cands = [], budget = 4000, hiddenText = 0;
        var range = document.createRange ? document.createRange() : null;
        var mark = function(map, r) {
            var x0 = Math.max(0, Math.floor(r.left / cw)), x1 = Math.min(gx - 1, Math.floor((r.right - 1) / cw));
            var y0 = Math.max(0, Math.floor(r.top / ch)), y1 = Math.min(gy - 1, Math.floor((r.bottom - 1) / ch));
            for (var y = y0; y <= y1; y++) {
                for (var x = x0; x <= x1; x++) {
                    map[y * gx + x] = 1;
                }
            }
        };
        var walk = function(el, hid) {
            if (--budget < 0) {
                return;
            }
            var r = el.getBoundingClientRect();
            if (r.top >= vh || el.matches && el.matches(atfPinSkip)) {
                return;
            }
            var cs = getComputedStyle(el), at = -1, before = hiddenText;
            if (cs.display === "none" || cs.position === "fixed" || cs.position === "sticky") {
                return;
            }
            if (+cs.opacity === 0 && cs.display !== "contents") {
                var busy = false;
                try {
                    busy = !!(el.getAnimations && el.getAnimations().length);
                } catch (e) {}
                if (busy || cs.visibility === "hidden" || cs.position !== "static" && cs.position !== "relative" || !(r.width > 0 && r.height > 0 && r.bottom > 0)) {
                    return;
                }
                at = cands.push(el) - 1;
                hid = true;
            }
            for (var n = el.firstChild; n; n = n.nextSibling) {
                if (n.nodeType === 1) {
                    walk(n, hid);
                    continue;
                }
                if (n.nodeType !== 3 || !/\S\S/.test(n.nodeValue || "")) {
                    continue;
                }
                var tr = r;
                if (range) {
                    try {
                        range.selectNodeContents(n);
                        tr = range.getBoundingClientRect();
                    } catch (e) {}
                }
                if (tr.width < 1 || tr.height < 1 || tr.bottom <= 0 || tr.top >= vh || tr.right <= 0 || tr.left >= vw) {
                    continue;
                }
                if (hid) {
                    mark(hidden, tr);
                    hiddenText++;
                } else if (cs.visibility !== "hidden") {
                    mark(shown, tr);
                }
            }
            if (at !== -1 && hiddenText === before && !(el.tagName === "IMG" && el.complete && el.naturalWidth > 0)) {
                cands[at] = null;
            }
        };
        walk(body, false);
        var s = 0, h = 0;
        for (var i = 0; i < gx * gy; i++) {
            if (shown[i]) {
                s++;
            } else if (hidden[i]) {
                h++;
            }
        }
        if (h < 12 || h <= s) {
            return;
        }
        cands.forEach(function(el) {
            if (!el) {
                return;
            }
            try {
                var tv = el.style.getPropertyValue("transition"), tp = el.style.getPropertyPriority("transition"), tl = [];
                ["transition-property", "transition-duration", "transition-timing-function", "transition-delay", "transition-behavior"].forEach(function(n) {
                    var v = el.style.getPropertyValue(n);
                    if (v) { tl.push([n, v, el.style.getPropertyPriority(n)]); }
                });
                el.style.setProperty("transition", "none", "important");
                window.wpcPinVisible(el, false);
                var cs = getComputedStyle(el), m = /^matrix\(1, 0, 0, 1, 0, (-?[\d.]+)\)$/.exec(cs.transform);
                if (m && Math.abs(+m[1]) <= 200 && !parseFloat(cs.top) && !parseFloat(cs.bottom)) {
                    el.style.setProperty("transform", "none", "important");
                }
                el.setAttribute("data-wpc-atf-pin", "1");
                requestAnimationFrame(function() {
                    requestAnimationFrame(function() {
                        try {
                            el.style.removeProperty("transition");
                            if (tv) {
                                el.style.setProperty("transition", tv, tp);
                            } else {
                                tl.forEach(function(x) { el.style.setProperty(x[0], x[1], x[2]); });
                            }
                        } catch (e2) {}
                    });
                });
            } catch (e) {}
        });
    }
    function concealReveal() {
        if (animOff || window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.atfReveal === 0) {
            return;
        }
        var list = window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.conceal;
        if (!list || !list.length) {
            return;
        }
        list.forEach((function(cls) {
            [].slice.call(document.querySelectorAll("." + cls)).forEach((function(el) {
                try {
                    if (cls === "elementor-invisible" && el.hasAttribute("data-wpc-ela")) {
                        return;
                    }
                    var live = false, at = el.attributes, i, s;
                    for (i = 0; i < at.length; i++) {
                        if (at[i].name === "class") {
                            continue;
                        }
                        s = (at[i].name + " " + at[i].value).toLowerCase();
                        if (s.indexOf("condition") !== -1) {
                            live = true;
                            break;
                        }
                    }
                    if (!live) {
                        el.classList.remove(cls);
                    }
                } catch (e) {}
            }));
        }));
    }
    var animIO = null, animOff = false, animBooted = false;
    function atfAnimReveal() {
        if (animOff || window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.atfReveal === 0) {
            return;
        }
        var els = [].slice.call(document.querySelectorAll(".elementor-invisible:not([data-wpc-ela])"));
        if (!els.length) {
            return;
        }
        var show = function(el) {
            el.classList.remove("elementor-invisible");
            try {
                var ds = el.getAttribute("data-settings");
                if (ds && ds.indexOf("nimation") !== -1) {
                    var o = JSON.parse(ds), ch = false;
                    wpcAnimKeys().forEach((function(k) {
                        if (k in o) {
                            delete o[k];
                            ch = true;
                        }
                    }));
                    if (ch) {
                        el.setAttribute("data-settings", JSON.stringify(o));
                    }
                }
            } catch (e) {}
        };
        if (!("IntersectionObserver" in window)) {
            els.forEach(show);
            return;
        }
        if (!animIO) {
            animIO = new IntersectionObserver((function(entries) {
                entries.forEach((function(en) {
                    if (!en.isIntersecting) {
                        return;
                    }
                    animIO.unobserve(en.target);
                    if (!animBooted) {
                        show(en.target);
                        return;
                    }
                    setTimeout((function() {
                        try {
                            if (en.target.classList.contains("elementor-invisible")) {
                                show(en.target);
                            }
                        } catch (e) {}
                    }), 1e3);
                }));
            }), {
                rootMargin: "25% 0px"
            });
        }
        els.forEach((function(el) {
            animIO.observe(el);
        }));
    }
    var parkedBackgroundObserver = null;
    function wpcApplyParkedBackground(el) {
        var u = el.getAttribute("data-wpc-bg");
        if (!u) return;
        el.removeAttribute("data-wpc-bg");
        try {
            if (u.indexOf("background-image:") === 0) {
                el.style.cssText += ";" + u;
            } else {
                el.style.backgroundImage = 'url("' + u.replace(/"/g, "%22") + '")';
            }
        } catch (e) {}
    }
    function wpcIsPainted(e) {
        try { return e.getClientRects().length > 0 && getComputedStyle(e).visibility !== "hidden"; } catch (x) { return true; }
    }
    function wpcRestoreParkedBackgrounds(all) {
        var els = [].slice.call(document.querySelectorAll("[data-wpc-bg]"));
        if (!els.length) return;
        if (all || !window.IntersectionObserver) { els.forEach(wpcApplyParkedBackground); return; }
        if (!parkedBackgroundObserver) {
            parkedBackgroundObserver = new IntersectionObserver(function(entries) {
                entries.forEach(function(en) { if (en.isIntersecting && wpcIsPainted(en.target)) { parkedBackgroundObserver.unobserve(en.target); wpcApplyParkedBackground(en.target); } });
            }, { rootMargin: "0px" });
        }
        els.forEach(function(el) { parkedBackgroundObserver.unobserve(el); parkedBackgroundObserver.observe(el); });
    }
    window.wpcRestoreVisibleBackgrounds = function() { wpcRestoreParkedBackgrounds(false); };
    window.wpcRestoreAllParkedBackgrounds = function() { wpcRestoreParkedBackgrounds(true); };
    var deferredStylesSwapped = false;
    function tick() {
        try {
            reveal();
            if (deferredStylesSwapped) {
                swapStyles();
            }
            window.wpcAfterLcp ? window.wpcAfterLcp(function() { frames(false); }) : frames(false);
            wpcRestoreParkedBackgrounds(false);
            framesIO();
        } catch (e) {}
    }
    tick();
    // v7.10.528 — the swap used to fire two frames after FIRST paint, which on a throttled
    // link is before LCP: 87 KiB of deferred CSS then competed with the LCP image for the same
    // pipe, and PSI measured exactly that as a 620 ms "resource load delay". Hold the swap until
    // the LCP element has actually painted. Three independent releases so the CSS can never be
    // stranded: the LCP entry, any user interaction, or a hard timeout.
    function wpcSwapDeferredStylesOnce() {
        if (deferredStylesSwapped) return;
        deferredStylesSwapped = true;
        try { swapStyles(); } catch (e) {}
    }
    try {
        var lcpSeen = false;
        if (window.PerformanceObserver) {
            try {
                var lcpObserver = new PerformanceObserver(function (l) {
                    if (l.getEntries().length) {
                        lcpSeen = true;
                        try { lcpObserver.disconnect(); } catch (e) {}
                        // WPC_PLAN_BUILD_BEGIN
                        if (window.wpcPlanLcp) window.wpcPlanLcp();
                        // WPC_PLAN_BUILD_END
                        requestAnimationFrame(function () { wpcSwapDeferredStylesOnce(); });
                    }
                });
                lcpObserver.observe({ type: 'largest-contentful-paint', buffered: true });
            } catch (e) {}
        }
        // Interaction always wins — a user who scrolls or taps must never wait on this.
        var swapPress = 0;
        var wpcSwapOnInput = function (e) {
            if (typeof window.wpcAfterInput !== "function" || !/^(?:pointerdown|touchstart)$/.test(e && e.type)) { wpcSwapDeferredStylesOnce(); return; }
            if (swapPress) return;
            swapPress = 1;
            window.wpcAfterInput(wpcSwapDeferredStylesOnce, e);
        };
        ['pointerdown','keydown','touchstart','scroll'].forEach(function (ev) {
            window.addEventListener(ev, wpcSwapOnInput, { once: true, passive: true });
        });
        // Backstop: no LCP entry (no PO support, or nothing qualifies) must still style the page.
        setTimeout(wpcSwapDeferredStylesOnce, (window.wpcDelayV3Cfg && window.wpcDelayV3Cfg.styleHoldMs) || 3000);
        requestAnimationFrame((function() {
            requestAnimationFrame((function() {
                if (!window.PerformanceObserver || lcpSeen) { wpcSwapDeferredStylesOnce(); }
            }));
        }));
    } catch (e) {
        deferredStylesSwapped = true;
    }
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", tick);
    }
    setTimeout(tick, 1e3);
    setTimeout((function() {
        deferredStylesSwapped = true;
        tick();
    }), 3e3);
    // Interaction-gated: native content-visibility:auto already renders sections on scroll
    // approach; the full un-containment walker exists only to retire per-milestone re-layout
    // for engaged sessions. A timed reveal would pay the below-fold layout inside the lab's
    // TBT window on throttled mobile — first gesture (which the lab never sends) is the gate.
    (function() {
        var cvSel = "[data-wpc-cv], [data-wpc-cvr], section.elementor-top-section, main.elementor-top-section, footer.elementor-top-section, .awb-cv-auto, .wpc-delay-avada";
        // v7.20.02 — FIRST-VIEWPORT CV RELEASE, no gesture required. hdavid-law (Avada):
        // the theme declares .fusion-fullwidth.awb-cv-auto{content-visibility:auto} and its
        // own near-viewport un-hider is DELAYED with the rest of the scripts, so an in-fold
        // 1px overlap row stayed contained and CLIPPED its overflowing hero content on real
        // phones (WebKit skips a 1px box as not user-relevant; the banner painted over the
        // lawyer + counter). IO is the zero-forced-layout in-viewport test: anything
        // intersecting the first viewport un-contains immediately; everything below keeps
        // the gesture gate so the lab's TBT window never pays the below-fold layout.
        try {
            if (window.IntersectionObserver) {
                var cvIo = new IntersectionObserver(function(ents) {
                    for (var ci = 0; ci < ents.length; ci++) {
                        if (ents[ci].isIntersecting) {
                            try { ents[ci].target.style.contentVisibility = "visible"; } catch (e) {}
                            wpcCvRelease(ents[ci].target);
                            cvIo.unobserve(ents[ci].target);
                        }
                    }
                }, { rootMargin: "25% 0px" });
                [].slice.call(document.querySelectorAll(cvSel)).forEach((function(el) {
                    cvIo.observe(el);
                }));
            }
        } catch (e) {}
        var cvGone = false;
        var cvGo = function(e) {
            if (cvGone) return;
            cvGone = true;
            [ "scroll", "touchstart", "keydown", "pointerdown" ].forEach((function(ev) {
                window.removeEventListener(ev, cvGo, { passive: true });
            }));
            if (typeof window.wpcAfterInput === "function") { window.wpcAfterInput(cvRun, e, 1); } else { cvRun(); }
        };
        var cvRun = function() {
            try {
                var cvEls = [].slice.call(document.querySelectorAll(cvSel));
                var cvIdx = 0;
                // v7.10.648 — READ PHASE THEN WRITE PHASE per slice (service trace: this
                // loop was one of the loader's two forced-layout sites — the write to
                // element N dirtied layout, so the read on element N+1 forced a recalc,
                // alternating every iteration). All reads land on clean layout now; the
                // slice writes only after its reads are done.
                var cvStep = function() {
                    var w = [];
                    while (cvIdx < cvEls.length && w.length < 2) {
                        var el = cvEls[cvIdx++];
                        w.push(el);
                    }
                    for (var wi = 0; wi < w.length; wi++) {
                        try {
                            w[wi].style.contentVisibility = "visible";
                        } catch (e) {}
                        wpcCvRelease(w[wi]);
                    }
                    if (cvIdx < cvEls.length) {
                        (window.requestAnimationFrame || setTimeout)(cvStep);
                    }
                };
                cvStep();
            } catch (e) {}
        };
        if ((typeof window.pageYOffset === "number" ? window.pageYOffset : (document.documentElement || {}).scrollTop || 0) > 0) {
            setTimeout(cvGo, 300);
        } else {
            [ "scroll", "touchstart", "keydown", "pointerdown" ].forEach((function(ev) {
                window.addEventListener(ev, cvGo, { passive: true });
            }));
        }
    })();
    function swapLate() {
        [].slice.call(document.querySelectorAll('[rel="wpc-late-stylesheet"],[type="wpc-late-stylesheet"]')).forEach((function(el) {
            if (el.id && el.id.indexOf("wpc-used-css") === 0 && el.media && window.matchMedia && !window.matchMedia(el.media).matches) {
                try {
                    var mqL = window.matchMedia(el.media);
                    var actL = function() {
                        if (mqL.matches && el.getAttribute("rel") !== "stylesheet") {
                            el.setAttribute("rel", "stylesheet");
                            el.setAttribute("type", "text/css");
                        }
                    };
                    mqL.addEventListener ? mqL.addEventListener("change", actL) : mqL.addListener(actL);
                } catch (e) {}
                return;
            }
            if (wpcRestoreNeedsGesture()) {
                if (!swapLate.__gestureRetryQueued) {
                    swapLate.__gestureRetryQueued = 1;
                    wpcOnFirstGesture(function() { swapLate.__gestureRetryQueued = 0; swapLate(); });
                }
                return;
            }
            if (el.tagName.toLowerCase() === "link") {
                wpcBundleGuard(el, null);
                el.addEventListener("error", (function() {
                    try {
                        var h = el.getAttribute("href") || "", ai = h.indexOf("/a:");
                        if (ai !== -1 && !el.__wpcFb) {
                            el.__wpcFb = 1;
                            var origin = h.substring(ai + 3);
                            if (origin.indexOf("http") === 0) {
                                var l2 = document.createElement("link");
                                l2.rel = "stylesheet";
                                l2.href = origin;
                                wpcSheetFallbackAt(el, l2);
                            }
                        }
                    } catch (e) {}
                }), {
                    once: true
                });
                // Atomic apply: load inert (print) and flip every media in ONE pass at the
                // barrier — sheet-by-sheet application transiently zeroed ATF sections.
                if (!el.getAttribute("data-wpc-tm")) {
                    el.setAttribute("data-wpc-tm", el.media || "all");
                    el.media = "print";
                }
                el.setAttribute("rel", "stylesheet");
            } else {
                wpcSwapNtOn();
                wpcSwapNtEnd();
            }
            el.setAttribute("type", "text/css");
        }));
    }
    // Icon faces ride the engagement signal, not the late-css barrier: the inlined crit subset
    // covers the above-fold glyphs, every remaining one is below the fold. Reuses engaged()
    // — no listeners of its own (a second capture-phase set costs paint, receipted .433).
    window.wpcIconFaces = function() {
        try {
            var ic = document.getElementById("wpc-icon-faces");
            if (!ic || ic.media === "all") {
                return;
            }
            ic.setAttribute("type", "text/css");
            ic.media = "all";
        } catch (e) {}
    };
    function wpcFaceRanges(text, limit) {
        var out = [], parts = String(text || "").split(",");
        for (var i = 0; i < parts.length && (limit == null || i < limit); i++) {
            var m = parts[i].match(/U\+([0-9A-Fa-f?]+)(?:-([0-9A-Fa-f]+))?/i);
            if (!m) { continue; }
            if (m[1].indexOf("?") >= 0) {
                out.push([parseInt(m[1].replace(/\?/g, "0"), 16), parseInt(m[1].replace(/\?/g, "F"), 16)]);
            } else {
                var lo = parseInt(m[1], 16);
                out.push([lo, m[2] ? parseInt(m[2], 16) : lo]);
            }
        }
        return out;
    }
    function wpcFaceCodepoint(ranges, glyphs, limit) {
        for (var i = 0; i < ranges.length && (limit == null || i < limit); i++) {
            for (var glyph in glyphs) {
                var cp = +glyph;
                if (cp >= ranges[i][0] && cp <= ranges[i][1]) { return cp; }
            }
        }
        return -1;
    }
    function wpcHasPrivateUseRange(ranges) {
        return ranges.length > 0 && ranges.every(function(range) {
            return range[0] <= range[1] && ((range[0] >= 0xe000 && range[1] <= 0xf8ff) || (range[0] >= 0xf0000 && range[1] <= 0x10ffff));
        });
    }
    function wpcFaceWeights(text) {
        var parts = String(text || "400").toLowerCase().trim().split(/\s+/), num = function(w) {
            return w === "bold" ? 700 : w === "normal" ? 400 : parseInt(w, 10) || 400;
        };
        return [num(parts[0]), num(parts[parts.length - 1])];
    }
    function wpcFamilyName(raw) {
        return String(raw || "").split(String.fromCharCode(34)).join("").split(String.fromCharCode(39)).join("").trim();
    }
    function wpcPrimaryFontFamily(stack) {
        return wpcFamilyName((stack || "").match(/^\s*(?:"(?:[^"\\]|\\.)*"|'(?:[^'\\]|\\.)*'|[^,]*)/)[0]).toLowerCase();
    }
    function wpcIconFaceUsed(candidate) {
        return wpcFaceCodepoint(candidate.ranges, candidate.glyphs) !== -1;
    }
    function wpcFontUsageScan() {
        var glyphsByFamily = Object.create(null), icons = false, readText, waiters = [];
        function recordGlyphs(text, glyphs, puaOnly) {
            var chars = text.match(puaOnly
                ? /[\ue000-\uf8ff]|[\udb80-\udbff][\udc00-\udfff]/g
                : /[\ud800-\udbff][\udc00-\udfff]|[\s\S]/g);
            for (var i = 0; chars && i < chars.length; i++) {
                var ch = chars[i], cp = ch.charCodeAt(0);
                if (ch.length === 2) { cp = 0x10000 + (cp - 0xd800) * 0x400 + ch.charCodeAt(1) - 0xdc00; }
                glyphs[cp] = 1;
            }
        }
        function decodeContent(text) {
            return text.replace(/\\(?:([0-9a-f]{1,6})(?:\r\n|[ \t\n\r\f])?|(\r\n|[\s\S]))/gi, function(_, hex, literal) {
                if (!hex) { return /[\r\n\f]/.test(literal) ? "" : literal; }
                var cp = parseInt(hex, 16);
                if (!cp || cp > 0x10ffff || (cp >= 0xd800 && cp <= 0xdfff)) { return "\ufffd"; }
                if (cp <= 0xffff) { return String.fromCharCode(cp); }
                cp -= 0x10000;
                return String.fromCharCode(0xd800 + (cp >> 10), 0xdc00 + (cp & 0x3ff));
            });
        }
        function readPseudo(el, pseudo) {
            var style = getComputedStyle(el, pseudo), content = style.content;
            if (!content || content === "none" || content === "normal" || style.display === "none"
                || style.visibility === "hidden" || style.visibility === "collapse") { return; }
            var glyphs = glyphsByFamily[wpcPrimaryFontFamily(style.fontFamily)];
            if (!glyphs) { return; }
            var tokens = /"((?:[^"\\]|\\[\s\S])*)"|'((?:[^'\\]|\\[\s\S])*)'|[()/]/g;
            var token, depth = 0;
            while ((token = tokens.exec(content))) {
                if (token[0] === "(") { depth++; }
                else if (token[0] === ")") { depth--; }
                else if (!depth) {
                    if (token[0] === "/") { break; }
                    recordGlyphs(decodeContent(token[1] || token[2] || ""), glyphs);
                }
            }
        }
        function scan() {
            var started = window.performance && performance.now ? performance.now() : 0;
            var body = document.body, elements = [], index = icons && body ? -1 : 0, hidden = null;
            try { elements = document.querySelectorAll("body *"); } catch (e) {}
            var limit = Math.min(elements.length, icons ? 2000 + index : 600);
            function step() {
                try {
                    var end = Math.min(index + 120, limit);
                    for (; index < end; index++) {
                        var el = index < 0 ? body : elements[index];
                        var style = getComputedStyle(el), stack = (style.fontFamily || "").toLowerCase();
                        var family = wpcPrimaryFontFamily(stack);
                        if (readText && index >= 0 && index < 600 && family) { readText(style, stack, family); }
                        if (!icons || (hidden && hidden.contains(el))) { continue; }
                        hidden = style.display === "none" || style.contentVisibility === "hidden" ? el : null;
                        if (hidden) { continue; }
                        var glyphs = glyphsByFamily[family];
                        if (glyphs && style.visibility !== "hidden" && style.visibility !== "collapse") {
                            for (var node = el.firstChild; node; node = node.nextSibling) {
                                if (node.nodeType === 3) { recordGlyphs(node.nodeValue, glyphs, true); }
                            }
                        }
                        readPseudo(el, "::before");
                        readPseudo(el, "::after");
                    }
                } catch (e) { index = limit; }
                if (index < limit) { setTimeout(step, 0); return; }
                try { window.wpcIconScan = { ms: Math.round((window.performance && performance.now ? performance.now() : 0) - started), n: Math.max(index, 0), faces: waiters.length }; } catch (e) {}
                waiters.forEach(function(ready) { try { ready(); } catch (e) {} });
            }
            step();
        }
        return {
            watchIcon: function(face, ranges) {
                icons = true;
                var family = wpcFamilyName(face.family).toLowerCase();
                var glyphs = glyphsByFamily[family] || (glyphsByFamily[family] = Object.create(null));
                return { face: face, ranges: ranges, glyphs: glyphs };
            },
            after: function(ready, text) {
                if (text) { readText = text; }
                waiters.push(ready);
                if (waiters.length === 1) { setTimeout(scan, 0); }
            }
        };
    }
    function wpcFaceInfo(rule) {
        var st = rule.style;
        return {
            family: wpcFamilyName(st.getPropertyValue("font-family")).toLowerCase(),
            style: String(st.getPropertyValue("font-style") || "normal").toLowerCase().trim(),
            weights: wpcFaceWeights(st.getPropertyValue("font-weight")),
            ranges: wpcFaceRanges(st.getPropertyValue("unicode-range"), 64)
        };
    }
    function wpcFaceNear(a, b) {
        return a.family === b.family && a.style === b.style && a.weights[0] <= b.weights[1] && b.weights[0] <= a.weights[1];
    }
    function wpcFaceMeet(a, b) {
        if (!a.ranges.length || !b.ranges.length) { return true; }
        for (var i = 0; i < a.ranges.length; i++) {
            for (var j = 0; j < b.ranges.length; j++) {
                if (a.ranges[i][0] <= b.ranges[j][1] && b.ranges[j][0] <= a.ranges[i][1]) { return true; }
            }
        }
        return false;
    }
    function wpcMakeFace(family, src, desc) {
        return new FontFace(wpcFamilyName(family), src, desc);
    }
    function wpcFaceOf(rule) {
        var st = rule.style, desc = {};
        ["style:font-style", "weight:font-weight", "unicodeRange:unicode-range", "display:font-display", "stretch:font-stretch"].forEach(function(pair) {
            var kv = pair.split(":"), val = st.getPropertyValue(kv[1]);
            if (val) { desc[kv[0]] = val; }
        });
        return wpcMakeFace(st.getPropertyValue("font-family"), st.getPropertyValue("src"), desc);
    }
    function wpcLateFacesHandover() {
        return !!(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.lateFacesHandover === 1);
    }
    function wpcLateFacesHandoverNote() {
        try {
            var rt = window.__wpcRt || (window.__wpcRt = {}), armed = rt.armed || (rt.armed = []);
            if (armed.length < 64 && armed.indexOf("late_faces_handover") < 0) armed.push("late_faces_handover");
        } catch (x) {}
    }
    function wpcLateFacesSplit(el) {
        var held = [], block = document.getElementById("wpc-font-faces"), served = [];
        var own = block && block.sheet && block.sheet.cssRules;
        if (!own || !el.sheet || !window.FontFace || !document.fonts || "function" != typeof document.fonts.add) { return held; }
        for (var i = 0; i < own.length; i++) {
            if (own[i].type === 5 && String(own[i].style.getPropertyValue("src")).indexOf("data:font") !== -1) { served.push(wpcFaceInfo(own[i])); }
        }
        if (!served.length) { return held; }
        var rules = el.sheet.cssRules, groups = {}, keys = [];
        for (var k = 0; k < rules.length; k++) {
            var rule = rules[k];
            if (rule.type !== 5) { continue; }
            var info = wpcFaceInfo(rule), near = false, meets = false;
            for (var j = 0; j < served.length; j++) {
                if (!wpcFaceNear(info, served[j])) { continue; }
                near = true;
                meets = meets || wpcFaceMeet(info, served[j]);
            }
            if (!near) { continue; }
            var key = info.style + "|" + info.weights.join("-");
            if (!groups[key]) { groups[key] = { required: [], lazy: [], at: [] }; keys.push(key); }
            groups[key].at.push(k);
            groups[key][meets ? "required" : "lazy"].push(rule);
        }
        var drop = [];
        for (var g = 0; g < keys.length; g++) {
            var grp = groups[keys[g]];
            if (!grp.required.length) { continue; }
            held.push({ required: grp.required.map(wpcFaceOf), lazy: grp.lazy.map(wpcFaceOf) });
            drop = drop.concat(grp.at);
        }
        drop.sort(function(x, y) { return y - x; }).forEach(function(at) { el.sheet.deleteRule(at); });
        if (drop.length) wpcLateFacesHandoverNote();
        return held;
    }
    function wpcLateFacesLoad(held, scan) {
        function loadFace(face) {
            try { return face.load(); } catch (x) { return Promise.reject(x); }
        }
        held.forEach(function(grp) {
            var loads = [], icons = [];
            grp.required.forEach(function(face) {
                var ranges = wpcFaceRanges(face.unicodeRange);
                if (wpcHasPrivateUseRange(ranges)) {
                    scan = scan || wpcFontUsageScan();
                    icons.push(scan.watchIcon(face, ranges));
                } else { loads.push(loadFace(face)); }
            });
            if (icons.length) {
                loads.push(new Promise(function(resolve) { scan.after(resolve); }).then(function() {
                    return Promise.all(icons.filter(wpcIconFaceUsed).map(function(icon) { return loadFace(icon.face); }));
                }));
            }
            Promise.all(loads).then(function() {
                grp.required.concat(grp.lazy).forEach(function(face) {
                    document.fonts.add(face);
                });
            }, function() {});
        });
    }
    function wpcLateFacesOn(lf, nudge) {
        if (window.wpcPaintFirst && window.wpcPaintFirst(function() { wpcLateFacesOn(lf, nudge); })) return;
        var faces = [], typed = false;
        if (wpcLateFacesHandover() && lf.getAttribute("type") !== "text/css") {
            try {
                lf.media = "not all";
                lf.setAttribute("type", "text/css");
                typed = true;
                faces = wpcLateFacesSplit(lf);
            } catch (x) {}
        }
        typed || lf.setAttribute("type", "text/css");
        lf.media = "all";
        var scan = nudge ? wpcFontUsageScan() : null;
        wpcLateFacesLoad(faces, scan);
        if (nudge) { wpcLateFacesNudge(scan); }
    }
    function wpcLateLinkOn(l) {
        var fresh = !l.getAttribute("href") && l.getAttribute("data-wpc-lf-href");
        if (fresh) { l.setAttribute("href", l.getAttribute("data-wpc-lf-href")); }
        if (!fresh || !wpcLateFacesHandover()) { l.media = "all"; return; }
        var opened = false, open = function() {
            if (opened) { return; }
            opened = true;
            var faces = [];
            try { faces = wpcLateFacesSplit(l); } catch (x) {}
            l.media = "all";
            wpcLateFacesLoad(faces);
        };
        l.addEventListener("load", open, { once: true });
        l.addEventListener("error", open, { once: true });
        setTimeout(open, 4000);
        l.media = "not all";
        wpcLateFacesHandoverNote();
    }
    function wpcPageCodepoints() {
        var set = {};
        try {
            var text = ((document.body && document.body.textContent) || "").slice(0, 20000);
            for (var i = 0; i < text.length; i++) {
                var cp = text.charCodeAt(i);
                if (cp >= 48 && !(cp >= 8192 && cp <= 8303) && !(cp >= 55296 && cp <= 57343)
                    && cp !== 9676 && !(cp >= 65024 && cp <= 65039)) { set[cp] = 1; }
            }
        } catch (e) {}
        return set;
    }
    function wpcLateFacesNudge(scan) {
        try {
            if (!document.fonts || !document.fonts.forEach) { return; }
            var lfTxt = null;
            var lfUsed = {};
            var lfWNum = function(w) {
                w = String(w || "400").toLowerCase();
                if (w === "bold") { return 700; }
                if (w === "normal") { return 400; }
                return parseInt(w, 10) || 400;
            };
            var lfMatchUse = function(f) {
                var lfFam = wpcFamilyName(f.family).toLowerCase();
                var lfSp = String(f.weight || "400").toLowerCase().split(/\s+/);
                var lfLoW = lfWNum(lfSp[0]);
                var lfHiW = lfWNum(lfSp[lfSp.length - 1]);
                for (var lfK in lfUsed) {
                    var lfP = lfK.split("|");
                    if (lfP[0] !== lfFam) { continue; }
                    if (lfP[2] !== (f.style || "normal")) { continue; }
                    var lfW = lfWNum(lfP[1]);
                    if (lfW >= lfLoW - 100 && lfW <= lfHiW + 100 && lfUsed[lfK] === 2) { return true; }
                }
                return false;
            };
            var lfSrcMap = null;
            var lfNorm = function(v) {
                return String(v || "").split(String.fromCharCode(34)).join("").split(String.fromCharCode(39)).join("").replace(/\s+/g, " ").trim().toLowerCase();
            };
            var lfFaceKey = function(fam, wt, st, ur, sr) {
                var lfWt = lfNorm(wt);
                var lfSt = lfNorm(sr);
                return lfNorm(fam) + "|" + (lfWt === "" || lfWt === "normal" ? "400" : lfWt) + "|" + (lfNorm(st) || "normal") + "|" + (lfNorm(ur) || "u+0-10ffff").split(" ").join("") + "|" + (lfSt === "" || lfSt === "normal" ? "100%" : lfSt);
            };
            var lfKeyOf = function(f) {
                return lfFaceKey(f.family, f.weight, f.style, f.unicodeRange, f.stretch);
            };
            var lfSrcUrls = function(f) {
                if (!lfSrcMap) {
                    lfSrcMap = {};
                    try {
                        var lfSheets = document.styleSheets;
                        for (var lfSi = 0; lfSheets && lfSi < lfSheets.length; lfSi++) {
                            var lfRules = null;
                            try { lfRules = lfSheets[lfSi].cssRules; } catch (e) { continue; }
                            for (var lfRi = 0; lfRules && lfRi < lfRules.length; lfRi++) {
                                var lfR = lfRules[lfRi];
                                if (!lfR || lfR.type !== 5 || !lfR.style) { continue; }
                                var lfUm = String(lfR.style.getPropertyValue("src") || "").match(/url\(\s*(["']?)([^"')]+)\1\s*\)/i);
                                if (!lfUm) { continue; }
                                var lfUrl = lfUm[2];
                                try { lfUrl = new URL(lfUrl, lfSheets[lfSi].href || document.baseURI).href; } catch (e) {}
                                var lfKey = lfFaceKey(lfR.style.getPropertyValue("font-family"), lfR.style.getPropertyValue("font-weight"), lfR.style.getPropertyValue("font-style"), lfR.style.getPropertyValue("unicode-range"), lfR.style.getPropertyValue("font-stretch"));
                                if (!lfSrcMap.hasOwnProperty(lfKey)) { lfSrcMap[lfKey] = []; }
                                if (lfSrcMap[lfKey].indexOf(lfUrl) === -1) { lfSrcMap[lfKey].push(lfUrl); }
                            }
                        }
                    } catch (e) { lfSrcMap = {}; }
                }
                var lfFk = lfKeyOf(f);
                return lfSrcMap.hasOwnProperty(lfFk) ? lfSrcMap[lfFk] : null;
            };
            var lfOncePerFile = function(list) {
                var lfSeen = {};
                var lfOut = [];
                var lfAll = [];
                var lfWin = {};
                var lfKeys = [];
                try {
                    document.fonts.forEach(function(g) {
                        lfAll.push(g);
                        try {
                            if (g.status === "loaded" || g.status === "loading") {
                                var lfGu = lfSrcUrls(g);
                                for (var lfGi = 0; lfGu && lfGi < lfGu.length; lfGi++) { lfSeen[lfGu[lfGi]] = 1; }
                            }
                        } catch (e) {}
                    });
                } catch (e) {}
                for (var lfLi = 0; lfLi < list.length; lfLi++) {
                    lfKeys[lfLi] = null;
                    try {
                        if (lfSrcUrls(list[lfLi])) {
                            lfKeys[lfLi] = lfKeyOf(list[lfLi]);
                            var lfAt = lfAll.indexOf(list[lfLi]);
                            if (!lfWin.hasOwnProperty(lfKeys[lfLi]) || lfAt >= lfWin[lfKeys[lfLi]][1]) { lfWin[lfKeys[lfLi]] = [lfLi, lfAt]; }
                        }
                    } catch (e) {}
                }
                for (var lfMi = 0; lfMi < list.length; lfMi++) {
                    if (lfKeys[lfMi] !== null) {
                        if (lfWin[lfKeys[lfMi]][0] !== lfMi) { continue; }
                        var lfUs = lfSrcMap[lfKeys[lfMi]];
                        var lfHit = false;
                        for (var lfUi = 0; lfUi < lfUs.length; lfUi++) { if (lfSeen[lfUs[lfUi]]) { lfHit = true; break; } }
                        if (lfHit) { continue; }
                        for (var lfUj = 0; lfUj < lfUs.length; lfUj++) { lfSeen[lfUs[lfUj]] = 1; }
                    }
                    lfOut.push(list[lfMi]);
                }
                return lfOut;
            };
            var lfQ = [], lfCandidates = [], lfPuaFaces = [];
            document.fonts.forEach(function(f) {
                try {
                    if (f.status !== "unloaded" || f.display === "optional") { return; }
                    var lfRange = f.unicodeRange;
                    if (!lfRange || lfRange === "U+0-10FFFF") { lfCandidates.push(f); return; }
                    var ranges = wpcFaceRanges(lfRange);
                    if (wpcHasPrivateUseRange(ranges)) {
                        lfPuaFaces.push(scan.watchIcon(f, ranges));
                        return;
                    }
                    if (!lfTxt) { lfTxt = wpcPageCodepoints(); }
                    var lfCp = wpcFaceCodepoint(ranges, lfTxt, 32);
                    if (lfCp === -1) { return; }
                    if (lfCp < 57344) { lfCandidates.push(f); return; }
                    lfQ.push(f);
                } catch (e) {}
            });
            var loadQueuedLateFonts = function() {
                if (lfQ.length) {
                    lfQ = lfOncePerFile(lfQ);
                    var lfJ = 0;
                    var lfStep = function() {
                        var lfE = Math.min(lfJ + 8, lfQ.length);
                        for (; lfJ < lfE; lfJ++) {
                            try { lfQ[lfJ].load().catch(function() {}); } catch (e) {}
                        }
                        if (lfJ < lfQ.length) { setTimeout(lfStep, 0); }
                    };
                    if (wpcRestoreNeedsGesture()) { wpcOnFirstGesture(function() { setTimeout(lfStep, 0); }); } else { setTimeout(lfStep, 0); }
                }
            };
            if (!lfCandidates.length && !lfPuaFaces.length) { loadQueuedLateFonts(); return; }
            scan.after(function() {
                lfPuaFaces.forEach(function(candidate) {
                    if (wpcIconFaceUsed(candidate)) { lfQ.push(candidate.face); }
                });
                lfCandidates.forEach(function(face) {
                    if (lfMatchUse(face)) { lfQ.push(face); }
                });
                loadQueuedLateFonts();
            }, lfCandidates.length ? function(style, stack, family) {
                lfUsed[family + "|" + style.fontWeight + "|" + style.fontStyle] = stack.indexOf(family + " fallback") !== -1 ? 2 : 1;
            } : null);
        } catch (e) {}
    }
    function wpcLateFacesBelowFold() {
        return !!(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.lateFacesBelowFold === 1);
    }
    function wpcRangeHasText(range, text) {
        var ranges = wpcFaceRanges(range, 64);
        return ranges.length ? wpcFaceCodepoint(ranges, text) !== -1 : Object.keys(text).length > 0;
    }
    function wpcBelowFacesAsCss(entries) {
        var css = "";
        entries.forEach(function(e) {
            css += "@font-face{font-family:" + JSON.stringify(String(e.family)) + ";font-style:" + (e.style || "normal") + ";font-weight:" + (e.weight || "400")
                + (e.stretch ? ";font-stretch:" + e.stretch : "") + ";font-display:swap;src:" + e.src + (e.unicodeRange ? ";unicode-range:" + e.unicodeRange : "") + "}";
        });
        if (css) {
            var el = document.createElement("style");
            el.id = "wpc-below-faces-css";
            el.textContent = css;
            (document.head || document.documentElement).appendChild(el);
        }
    }
    var wpcBelowFacesDone = false;
    function wpcBelowFacesOn() {
        if (wpcBelowFacesDone) { return; }
        wpcBelowFacesDone = true;
        var data = document.getElementById("wpc-below-faces"), entries = [];
        try { entries = JSON.parse((data && data.textContent) || "[]") || []; } catch (e) {}
        if (!entries.length) { return; }
        if (!window.FontFace || !document.fonts || "function" != typeof document.fonts.add) {
            wpcBelowFacesAsCss(entries);
            return;
        }
        var text = wpcPageCodepoints(), groups = {}, keys = [];
        entries.forEach(function(e) {
            var face, desc = { style: e.style || "normal", weight: String(e.weight || "400"), display: "swap" };
            if (e.unicodeRange) { desc.unicodeRange = e.unicodeRange; }
            if (e.stretch) { desc.stretch = e.stretch; }
            try { face = wpcMakeFace(e.family, e.src, desc); } catch (x) { return; }
            var key = desc.style + "|" + desc.weight;
            if (!groups[key]) { groups[key] = { required: [], lazy: [] }; keys.push(key); }
            groups[key][wpcRangeHasText(e.unicodeRange, text) ? "required" : "lazy"].push(face);
        });
        wpcLateFacesLoad(keys.map(function(k) { return groups[k]; }));
    }
    if (wpcLateFacesBelowFold()) {
        if (document.readyState === "complete") { wpcBelowFacesOn(); } else { (window.wpcNativeAddEventListener || EventTarget.prototype.addEventListener).call(window, "load", wpcBelowFacesOn, { once: true }); }
    }
    function wpcRestSwapHold() {
        return !!(window.wpcDelayV3Cfg && +window.wpcDelayV3Cfg.restSwapHold === 1);
    }
    function wpcSheetFollows(l) {
        var all = document.querySelectorAll('link[rel*="stylesheet"],style');
        for (var i = 0; i < all.length; i++) {
            if (all[i] !== l && all[i].id !== "wpc-root-guard" && all[i].id !== "wpc-rest-focus-guard" && (l.compareDocumentPosition(all[i]) & 4)) { return true; }
        }
        return false;
    }
    function wpcRestAnchor(l) {
        if (!l || !l.hasAttribute("data-wpc-ucss-rest") || !document.head || !window.wpcDelayV3Cfg || window.wpcDelayV3Cfg.restAtCritOff === undefined || 0 !== +window.wpcDelayV3Cfg.restAtCritOff) { return null; }
        var a = document.head.querySelector("style#wpc-header-css-slice,style#wpc-critical-css");
        return a && a.parentNode === document.head ? a : null;
    }
    window.wpcRestAnchor = wpcRestAnchor;
    
    
    
    
    
    
    
    
    
    
    
    
    
    
    
    function wpcRestFocusGuardDrop() {
        try {
            var g = document.getElementById("wpc-rest-focus-guard");
            if (g && g.parentNode) { g.parentNode.removeChild(g); }
        } catch (e) {}
    }
    function wpcRestFocusGuard() {
        try {
            if (!document.head || window.wpcDelayV3Cfg && 1 === +window.wpcDelayV3Cfg.restFocusGuardOff) { return; }
            var state = ":where(:focus,:hover:is(a,button,input,select,textarea,summary,label,[role=button],[role=link],[role=menuitem],[role=tab],[tabindex]))";
            var props = /^(color|background-color|background-image|border-(top|right|bottom|left)-color|outline-(color|style|width|offset)|box-shadow|text-decoration-(line|color|style|thickness)|text-shadow|opacity|fill|stroke|-webkit-text-fill-color)$/;
            var shorts = ["background", "border", "border-color", "border-top", "border-right", "border-bottom", "border-left", "outline", "text-decoration"];
            
            var split = function(t) {
                var out = [], depth = 0, q = "", from = 0;
                for (var i = 0; i < t.length; i++) {
                    var c = t.charAt(i);
                    if (c === "\\") { i++; continue; }
                    if (q) { if (c === q) { q = ""; } continue; }
                    if (c === '"' || c === "'") { q = c; } else if (c === "(" || c === "[") { depth++; } else if (c === ")" || c === "]") { depth--; } else if (c === "," && depth === 0) { out.push(t.substring(from, i)); from = i + 1; }
                }
                out.push(t.substring(from));
                return out;
            };
            var interactive = function(t) {
                var q = "", bracket = 0;
                for (var i = 0; i < t.length; i++) {
                    var c = t.charAt(i);
                    if (c === "\\") { i++; continue; }
                    if (q) { if (c === q) { q = ""; } continue; }
                    if (c === '"' || c === "'") { q = c; }
                    else if (c === "[") { bracket++; }
                    else if (c === "]") { bracket--; }
                    else if (!bracket && c === ":" && t.charAt(i - 1) !== ":" && /^:(hover|focus)(?![\w-])/i.test(t.substring(i))) { return true; }
                }
                return false;
            };
            
            
            var sel = function(t) {
                var depth = 0, q = "", cut = -1;
                for (var i = 0; i < t.length; i++) {
                    var c = t.charAt(i);
                    if (c === "\\") { i++; continue; }
                    if (q) { if (c === q) { q = ""; } continue; }
                    if (c === '"' || c === "'") { q = c; } else if (c === "(" || c === "[") { depth++; } else if (c === ")" || c === "]") { depth--; } else if (depth === 0) {
                        if (c === " " || c === ">" || c === "+" || c === "~") { cut = -1; } else if (c === ":" && cut < 0 && (t.charAt(i + 1) === ":" || /^:(before|after|first-line|first-letter)(?![\w-])/i.test(t.substring(i)))) { cut = i; }
                    }
                }
                return cut < 0 ? t + state : t.substring(0, cut) + state + t.substring(cut);
            };
            
            
            var decl = function(st) {
                var out = [];
                for (var i = 0; i < st.length; i++) {
                    var n = st[i], v = props.test(n) ? st.getPropertyValue(n) : "";
                    if (v) { out.push(n + ":" + v + (st.getPropertyPriority(n) ? "!important" : "")); }
                }
                for (var j = 0; j < shorts.length; j++) {
                    var sv = st.getPropertyValue(shorts[j]);
                    if (sv && /var\(/i.test(sv)) { out.push(shorts[j] + ":" + sv + (st.getPropertyPriority(shorts[j]) ? "!important" : "")); }
                }
                return out.join(";");
            };
            
            
            var walk = function(rules, depth, out) {
                for (var i = 0; i < rules.length; i++) {
                    var r = rules[i];
                    if (r.selectorText != null) {
                        if (r.cssRules && r.cssRules.length) { continue; }
                        var d = decl(r.style);
                        if (!d) { continue; }
                        var parts = split(String(r.selectorText)), g = [];
                        for (var k = 0; k < parts.length; k++) {
                            var s = parts[k].replace(/^\s+|\s+$/g, "");
                            if (s && s.indexOf("&") < 0 && interactive(s)) { g.push(sel(s)); }
                        }
                        if (g.length) { out.push(g.join(",") + "{" + d + "}"); }
                    } else if (r.cssRules && depth < 3) {
                        var pre = window.CSSMediaRule && r instanceof CSSMediaRule ? "@media " + r.media.mediaText : window.CSSSupportsRule && r instanceof CSSSupportsRule ? "@supports " + r.conditionText : "";
                        if (!pre) { continue; }
                        var inner = [];
                        walk(r.cssRules, depth + 1, inner);
                        if (inner.length) { out.push(pre + "{" + inner.join("") + "}"); }
                    }
                }
            };
            var crit = [].slice.call(document.querySelectorAll("style#wpc-header-css-slice,style#wpc-critical-css")).filter(function(c) {
                return c.sheet && !c.hasAttribute("data-wpc-retired") && c.getAttribute("media") !== "not all";
            });
            var rest = [].slice.call(document.querySelectorAll("link[data-wpc-ucss-rest]")).filter(function(l) {
                return l.getAttribute("href") && !l.hasAttribute("data-wpc-rest-retired") && l.getAttribute("media") !== "not all";
            });
            var last = null, i, j;
            for (i = 0; i < rest.length; i++) {
                for (j = 0; j < crit.length; j++) {
                    if (crit[j].compareDocumentPosition(rest[i]) & 4) { last = rest[i]; break; }
                }
            }
            if (!last) { wpcRestFocusGuardDrop(); return; }
            var g = document.getElementById("wpc-rest-focus-guard");
            if (!g) {
                var out = [];
                for (i = 0; i < crit.length; i++) {
                    try { walk(crit[i].sheet.cssRules, 0, out); } catch (e) {}
                }
                if (!out.length) { return; }
                g = document.createElement("style");
                g.id = "wpc-rest-focus-guard";
                g.textContent = out.join("");
            }
            if (last.nextSibling !== g) { last.parentNode.insertBefore(g, last.nextSibling); }
        } catch (e) {}
    }
    window.wpcRestFocusGuard = wpcRestFocusGuard;
    window.wpcRestFocusGuardDrop = wpcRestFocusGuardDrop;
    function wpcUsedCssLast(l, anchor) {
        var head = document.head;
        if (!l.sheet) { if (anchor) { head.insertBefore(l, anchor); } else { head.appendChild(l); } return; }
        if (l.hasAttribute("data-wpc-rest-retired") || !anchor && !wpcSheetFollows(l)) { return; }
        var next = l.cloneNode(false), settled = false;
        var drop = function() {
            if (settled) { return; }
            settled = true;
            try { if (next.parentNode) { next.parentNode.removeChild(next); } } catch (e) {}
        };
        next.addEventListener("load", function() {
            if (settled) { return; }
            var ok = !!next.sheet;
            if (ok) { try { ok = next.sheet.cssRules.length > 0; } catch (e) { ok = true; } }
            if (!ok) { drop(); return; }
            settled = true;
            try { if (l.parentNode) { l.parentNode.removeChild(l); } } catch (e) {}
        }, { once: true });
        next.addEventListener("error", drop, { once: true });
        setTimeout(function() { if (!next.sheet) { drop(); } }, 1e4);
        if (anchor) { head.insertBefore(next, anchor); } else { head.appendChild(next); }
    }
    var lateCssDone = false, lateCssWaiters = [];
    function lateCssFinish() {
        if (lateCssDone) {
            return;
        }
        lateCssDone = true;
        window.wpcLateCssDone = !0;
        try {
            var wpcLateHeld = document.querySelectorAll('style[data-wpc-hold-style]'), wpcLateTm = document.querySelectorAll("link[data-wpc-tm]");
            (wpcLateHeld.length || wpcLateTm.length) && wpcSwapNtOn();
            wpcLateHeld.forEach((function(s) {
                s.removeAttribute("data-wpc-hold-style");
                s.setAttribute("type", "text/css");
            }));
            wpcLateTm.forEach((function(l) {
                l.media = l.getAttribute("data-wpc-tm") || "all";
            }));
            wpcSwapNtEnd();
            var wpcLateFacesGo = function() {
            try {
            var lf = document.getElementById("wpc-late-faces");
            if (lf && wpcRestoreNeedsGesture()) {
                wpcOnFirstGesture(function() {
                    wpcLateFacesOn(lf);
                });
                lf = null;
            }
            if (lf) { wpcLateFacesOn(lf, true); }
            // A gesture before this style parsed would have found no element to flip;
            // the durable flag is the only record of it.
            if (window.__wpcEngaged) {
                window.wpcIconFaces();
            }
            var wpcAttachLateFontLinks = function() {
                document.querySelectorAll('link[data-wpc-lf]').forEach(wpcLateLinkOn);
            };
            var wpcFaceBlock = document.getElementById("wpc-font-faces");
            if (wpcRestoreNeedsGesture() && wpcFaceBlock && (wpcFaceBlock.textContent || "").indexOf("data:font") !== -1) { wpcOnFirstGesture(wpcAttachLateFontLinks); } else { wpcAttachLateFontLinks(); }
            } catch (e) {}
            };
            window.wpcPaintFirst && window.wpcPaintFirst(wpcLateFacesGo) || wpcLateFacesGo();
            document.querySelectorAll('link[data-wpc-ucss]').forEach((function(l) {
                if (l.media === "print") {
                    wpcSwapNtOn();
                    l.media = l.getAttribute("data-wpc-ucss") || "all";
                }
            }));
            wpcSwapNtEnd();
            // Theme sheets flip in at their own DOM position, far below the used-css links.
            // Cascade follows document order, so a base shorthand (Divi `.et_pb_with_border{
            // border:0 solid}`) out-orders the module rules used-css extracted out of the
            // theme's inline block — border-width goes back to 0 and design is lost. Re-append
            // at THIS barrier: the document is fully parsed, and the media flips above already
            // force one recalc, so used-css lands last inside that same frame (no extra paint).
            try {
                var wpcUc = document.querySelectorAll("link[data-wpc-ucss],link[data-wpc-ucss-rest]");
                for (var wpcI = 0; wpcI < wpcUc.length; wpcI++) {
                    if (wpcUc[wpcI].getAttribute("href") && document.head) {
                        wpcSwapNtOn();
                        var wpcRa = wpcRestAnchor(wpcUc[wpcI]);
                        if (wpcRa && (wpcUc[wpcI].compareDocumentPosition(wpcRa) & 4)) { continue; }
                        if (wpcRestSwapHold()) { wpcUsedCssLast(wpcUc[wpcI], wpcRa); } else if (wpcRa) { document.head.insertBefore(wpcUc[wpcI], wpcRa); } else { document.head.appendChild(wpcUc[wpcI]); }
                    }
                }
                wpcRestFocusGuard();
                wpcSwapNtEnd();
            } catch (e) {}
            // v7.10.675 — reveal in-viewport .elementor-invisible via IntersectionObserver, not
            // a synchronous rect scan. The old post-paint scan read getBoundingClientRect().top
            // on EVERY .elementor-invisible element; each read forces layout of a DISTINCT
            // content-visibility:auto section, so the "one clean layout covers all reads"
            // assumption never held — a ~47-section page spent ~106ms in one post-FCP task
            // (PSI "Forced reflow" / TBT 109), profiled on the flagship (§9). IO runs the same
            // in-viewport test off the main thread (zero synchronous layout) and is the proven
            // reveal path (wpcRevealInvisibleOnViewportEntry): its single initial notification is exactly what reveal
            // needs — the "no second notification" caveat only bites uses that want a later one.
            // This tail is the reveal path on lab/no-gesture loads (wpcRevealInvisibleOnViewportEntry arms only after
            // wpc-scripts-loaded), so it must never block: IO satisfies both. rootMargin bottom
            // 25% == the old innerHeight*1.25 window; scroll now reveals below-fold too (a strict
            // never-blank gain, matching wpcRevealInvisibleOnViewportEntry).
            try {
                var invisibleEls = [].slice.call(document.querySelectorAll(".elementor-invisible:not([data-wpc-ela])"));
                if (invisibleEls.length && window.IntersectionObserver) {
                    var revealObserver = new IntersectionObserver((function(ents) {
                        for (var qi = 0; qi < ents.length; qi++) {
                            var en = ents[qi];
                            if (en.isIntersecting || en.boundingClientRect.bottom < 0) {
                                try { en.target.classList.remove("elementor-invisible"); } catch (e) {}
                                revealObserver.unobserve(en.target);
                            }
                        }
                    }), { rootMargin: "0px 0px 25% 0px" });
                    for (var invisibleIndex = 0; invisibleIndex < invisibleEls.length; invisibleIndex++) {
                        revealObserver.observe(invisibleEls[invisibleIndex]);
                    }
                }
            } catch (e) {}
        } catch (e) {}
        lateCssWaiters.splice(0).forEach((function(f) {
            try {
                f();
            } catch (e) {}
        }));
        try {
            window.dispatchEvent(new CustomEvent("wpc-latecss-applied"));
        } catch (e) {}
    }
    function whenLateCss(cb) {
        if (lateCssDone) {
            try {
                cb();
            } catch (e) {}
            return;
        }
        lateCssWaiters.push(cb);
    }
    var lateSwapStarted = false;
    function swapLateBarrier() {
        if (lateSwapStarted) {
            return;
        }
        if (wpcRestoreNeedsGesture()) {
            if (!swapLateBarrier.__gestureRetryQueued) {
                swapLateBarrier.__gestureRetryQueued = 1;
                wpcOnFirstGesture(function() { swapLateBarrier.__gestureRetryQueued = 0; swapLateBarrier(); });
            }
            return;
        }
        lateSwapStarted = true;
        var cap = window.wpcDelayV3Cfg && typeof window.wpcDelayV3Cfg.cssBarrier !== "undefined" ? +window.wpcDelayV3Cfg.cssBarrier : 2e3;
        var links = [].slice.call(document.querySelectorAll('link[rel="wpc-late-stylesheet"]'));
        try {
            swapLate();
        } catch (e) {}
        if (cap <= 0 || !links.length) {
            lateCssFinish();
            return;
        }
        var pending = links.length;
        var one = function() {
            if (--pending <= 0) {
                lateCssFinish();
            }
        };
        links.forEach((function(el) {
            el.addEventListener("load", one, {
                once: true
            });
            el.addEventListener("error", one, {
                once: true
            });
        }));
        setTimeout(lateCssFinish, cap);
    }
    (function() {
        var gs = [ "mousemove", "pointermove", "pointerdown", "wheel", "click", "keydown", "touchstart", "scroll" ];
        var gf = function(e) {
            if (e && e.isTrusted === false) {
                return;
            }
            gs.forEach((function(v) {
                document.removeEventListener(v, gf, {
                    passive: true
                });
            }));
            typeof window.wpcAfterInput === "function" ? window.wpcAfterInput(swapLateBarrier, e) : swapLateBarrier();
        };
        var sy = typeof window.pageYOffset === "number" ? window.pageYOffset : (document.documentElement || {}).scrollTop || 0;
        if (sy > 0) {
            swapLateBarrier();
            return;
        }
        gs.forEach((function(v) {
            document.addEventListener(v, gf, {
                passive: true
            });
        }));
    })();
    window.addEventListener("wpc-scripts-loaded", (function() {
        swapLateBarrier();
        whenLateCss((function() {
            tick();
            try {
                if (!(window.wpcDelayV3Cfg && (+window.wpcDelayV3Cfg.scriptQueue > 0 || +window.wpcDelayV3Cfg.releaseAfterQueue > 0)) || window.__wpcEngaged) frames(true);
            } catch (e) {}
            animBooted = true;
        }));
    }), {
        once: true
    });
    try {
        window.wpcSwapLateBarrier = swapLateBarrier;
    } catch (e) {}
    var lb = window.wpcDelayV3Cfg && typeof window.wpcDelayV3Cfg.lateCssBackstop !== "undefined" ? window.wpcDelayV3Cfg.lateCssBackstop : 3e4;
    if (lb > 0) {
        setTimeout((function() {
            try {
                swapLateBarrier();
            } catch (e) {}
        }), lb);
    }
    function wpcLcpRemaining(entry, ms) {
        if (!window.wpcAfterHero || !entry || typeof entry.startTime !== "number") return ms;
        return Math.max(0, ms - Math.max(0, performance.now() - entry.startTime));
    }
    var lt = window.wpcDelayV3Cfg && typeof window.wpcDelayV3Cfg.lateCssTimer !== "undefined" ? +window.wpcDelayV3Cfg.lateCssTimer : 2500;
    var ltCap = window.wpcDelayV3Cfg && typeof window.wpcDelayV3Cfg.lateCssTimerCap !== "undefined" ? +window.wpcDelayV3Cfg.lateCssTimerCap : 8e3;
    // v7.21.103 — CONVERGENCE IS PAINT-KEYED, NEVER NETWORK-TAIL-KEYED. loadEventEnd is a
    // long-tail clock: on 3G the load event fires at ~11s and the late sheets landed at 14s
    // (falknerei: the page was visibly wrong until its trio arrived). Two additional
    // releases, both idempotent through lateSwapStarted: LCP + lateCssLcp (default 2000ms —
    // the .714 clearance, so the fetch never re-enters PSI's simulated LCP dependency
    // chain) and a hard wall-clock cap from navigation start (lateCssCap, default 7000ms).
    // Fast loads keep today's behaviour; slow loads converge bounded instead of unbounded.
    if (lt > 0) {
        var ltLcpDelayMs = window.wpcDelayV3Cfg && typeof window.wpcDelayV3Cfg.lateCssLcp !== "undefined" ? +window.wpcDelayV3Cfg.lateCssLcp : 2e3;
        var ltHardCapMs = window.wpcDelayV3Cfg && typeof window.wpcDelayV3Cfg.lateCssCap !== "undefined" ? +window.wpcDelayV3Cfg.lateCssCap : 7e3;
        if (ltLcpDelayMs > 0 && window.PerformanceObserver) {
            try {
                var ltLcpObserver = new PerformanceObserver(function (l) {
                    if (l.getEntries().length) {
                        try { ltLcpObserver.disconnect(); } catch (e) {}
                        setTimeout(function () { try { swapLateBarrier(); } catch (e) {} }, wpcLcpRemaining(l.getEntries()[0], ltLcpDelayMs));
                    }
                });
                ltLcpObserver.observe({ type: 'largest-contentful-paint', buffered: true });
            } catch (e) {}
        }
        if (ltHardCapMs > 0) {
            setTimeout(function () { try { swapLateBarrier(); } catch (e) {} },
                Math.max(1000, ltHardCapMs - performance.now()));
        }
    }
    if (lt > 0) {
        var ltT0 = Date.now();
        var ltPoll = function() {
            var nav = null;
            try {
                nav = performance.getEntriesByType("navigation")[0];
            } catch (e) {}
            if (nav && nav.loadEventEnd > 0) {
                setTimeout((function() {
                    try {
                        swapLateBarrier();
                    } catch (e) {}
                }), lt);
                return;
            }
            if (Date.now() - ltT0 >= ltCap) {
                try {
                    swapLateBarrier();
                } catch (e) {}
                return;
            }
            setTimeout(ltPoll, 100);
        };
        setTimeout(ltPoll, 100);
    }
})();

(function() {
    "use strict";
    var cfg = window.wpcDelayV3Cfg || {};
    if (cfg.engagementSignals === 0 || cfg.engagementSignals === false || cfg.humanSignals === 0 || cfg.humanSignals === false) {
        return;
    }
    var fired = false;
    function unshield() {
        try {
            [].slice.call(document.querySelectorAll("iframe[data-wpc-pe]")).forEach((function(f) {
                f.style.pointerEvents = f.getAttribute("data-wpc-pe") === "1" ? "" : f.getAttribute("data-wpc-pe");
                f.removeAttribute("data-wpc-pe");
            }));
        } catch (e) {}
    }
    var wpcPins = [];
    function wpcPinHeights() {
        try {
            var els = [].slice.call(document.querySelectorAll(".elementor > section.elementor-top-section, .elementor > main.elementor-top-section"));
            var hs = els.map(function(el) {
                return el.getBoundingClientRect().height;
            });
            els.forEach(function(el, i) {
                if (hs[i] > 40) {
                    wpcPins.push([ el, el.style.minHeight ]);
                    el.style.minHeight = hs[i] + "px";
                }
            });
            var unpin = function() {
                (window.requestAnimationFrame || setTimeout)(function() {
                    wpcPins.splice(0).forEach(function(p) {
                        p[0].style.minHeight = p[1];
                    });
                });
            };
            // Unpin during a scroll (anchoring absorbs the correction invisibly); idle backstop.
            var un1 = function() {
                window.removeEventListener("scroll", un1);
                unpin();
            };
            setTimeout(function() {
                window.addEventListener("scroll", un1, { passive: true, once: true });
            }, 2e3);
            setTimeout(un1, 3e4);
        } catch (e) {}
    }
    function engaged(soft, ev) {
        // WPC_PLAN_BUILD_BEGIN
        if (!soft && ev && ev.isTrusted === true
            && /^(?:pointerdown|keydown|touchstart|wheel|click)$/.test(ev.type) && window.wpcReleasePlanInteraction) {
            window.wpcReleasePlanInteraction();
        }
        // WPC_PLAN_BUILD_END
        if (+cfg.scriptQueue > 0 || +cfg.releaseAfterQueue > 0) {
            if (soft || (+cfg.trusted === 1 && (!ev || ev.isTrusted === false))) return;
            try { window.wpcReleaseScriptQueue && window.wpcReleaseScriptQueue(); } catch (e) {}
            return;
        }
        window.__wpcEngaged = 1;
        if (!soft) try { window.wpcLcpHuman && window.wpcLcpHuman(); } catch (e) {}
        if (!soft) try { window.wpcReleaseScriptQueue && window.wpcReleaseScriptQueue(true); } catch (e) {}
        try {
            window.wpcFlushHeavyEmbeds && window.wpcFlushHeavyEmbeds();
        } catch (e) {}
        try {
            window.wpcRestoreAllParkedBackgrounds && window.wpcRestoreAllParkedBackgrounds();
        } catch (e) {}
        try {
            window.wpcWarmDelayed && window.wpcWarmDelayed();
        } catch (e) {}
        try {
            window.wpcVideoRestore && window.wpcVideoRestore();
        } catch (e) {}
        try {
            window.wpcRestAttach && window.wpcRestAttach(false);
        } catch (e) {}
        try {
            window.wpcIconFaces && window.wpcIconFaces();
        } catch (e) {}
        if (fired) {
            return;
        }
        if (soft) {
            unshield();
            return;
        }
        fired = true;
        try {
            window.wpcWakeViewportFrames && window.wpcWakeViewportFrames();
        } catch (e) {}
        wpcPinHeights();
        requestAnimationFrame((function() {
            requestAnimationFrame((function() {
                try {
                    var own = new Event("scroll");
                    own.__wpcOwn = 1;
                    own.__wpcStartCause = soft ? "load" : "gesture";
                    document.dispatchEvent(own);
                } catch (e) {}
            }));
        }));
        unshield();
    }
    function shield() {
        if (fired) {
            return;
        }
        try {
            [].slice.call(document.querySelectorAll("iframe.wpc-iframe-delay, iframe[data-wpc-src]")).forEach((function(f) {
                if (f.hasAttribute("data-wpc-pe")) {
                    return;
                }
                f.setAttribute("data-wpc-pe", f.style.pointerEvents || "1");
                f.style.pointerEvents = "none";
            }));
        } catch (e) {}
    }
    shield();
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", shield);
    }
    window.addEventListener("wpc-scripts-loaded", (function() {
        fired = true;
        unshield();
    }), {
        once: true
    });
    window.addEventListener("blur", (function(ev) {
        try {
            if (document.activeElement && document.activeElement.tagName === "IFRAME") {
                engaged(false, ev);
            }
        } catch (e) {}
    }));
    var m0 = null, o0 = null;
    function sensorsOff() {
        try {
            window.removeEventListener("devicemotion", onMotion);
        } catch (e) {}
        try {
            window.removeEventListener("deviceorientation", onOrient);
        } catch (e) {}
    }
    function wrapDelta(a, b) {
        var d = Math.abs(a - b);
        return Math.min(d, 360 - d);
    }
    var onMotion = function(e) {
        try {
            var a = e.accelerationIncludingGravity || e.acceleration;
            if (!a) {
                return;
            }
            var v = [ a.x || 0, a.y || 0, a.z || 0 ];
            if (m0 === null) {
                m0 = v.slice();
                return;
            }
            var d = Math.abs(v[0] - m0[0]) + Math.abs(v[1] - m0[1]) + Math.abs(v[2] - m0[2]);
            m0 = [ m0[0] + (v[0] - m0[0]) * .02, m0[1] + (v[1] - m0[1]) * .02, m0[2] + (v[2] - m0[2]) * .02 ];
            if (d > .5) {
                sensorsOff();
                engaged(false, e);
            }
        } catch (x) {}
    };
    var onOrient = function(e) {
        try {
            if (e.alpha === null && e.beta === null && e.gamma === null) {
                return;
            }
            var v = [ e.alpha || 0, e.beta || 0, e.gamma || 0 ];
            if (o0 === null) {
                o0 = v.slice();
                return;
            }
            var d = wrapDelta(v[0], o0[0]) + Math.abs(v[1] - o0[1]) + Math.abs(v[2] - o0[2]);
            o0 = [ o0[0] + (v[0] - o0[0]) * .02, o0[1] + (v[1] - o0[1]) * .02, o0[2] + (v[2] - o0[2]) * .02 ];
            if (d > 2.5) {
                sensorsOff();
                engaged(false, e);
            }
        } catch (x) {}
    };
    window.addEventListener("wpc-scripts-loaded", sensorsOff, {
        once: true
    });
    function wpcPolAllows(f) {
        try {
            var p = document.permissionsPolicy || document.featurePolicy;
            return !p || typeof p.allowsFeature !== "function" || p.allowsFeature(f);
        } catch (e) {
            return true;
        }
    }
    try {
        if (wpcPolAllows("accelerometer")) {
            window.addEventListener("devicemotion", onMotion, {
                passive: true
            });
        }
    } catch (e) {}
    try {
        if (wpcPolAllows("accelerometer") && wpcPolAllows("gyroscope")) {
            window.addEventListener("deviceorientation", onOrient, {
                passive: true
            });
        }
    } catch (e) {}
    try {
        window.addEventListener("orientationchange", (function(ev) {
            engaged(false, ev);
        }), {
            passive: true
        });
    } catch (e) {}
    try {
        var wasAway = false;
        window.addEventListener("blur", (function(ev) {
            wasAway = true;
        }), {
            passive: true
        });
        window.addEventListener("focus", (function(ev) {
            if (wasAway) {
                engaged(false, ev);
            }
        }), {
            passive: true
        });
    } catch (e) {}
    function afterFirstPaint(fn) {
        var done = false;
        var go = function() {
            if (done) {
                return;
            }
            done = true;
            setTimeout(fn, 200);
        };
        try {
            if (window.PerformanceObserver) {
                var po = new PerformanceObserver((function(list) {
                    if (list.getEntries().length) {
                        try {
                            po.disconnect();
                        } catch (e) {}
                        go();
                    }
                }));
                po.observe({
                    type: "largest-contentful-paint",
                    buffered: true
                });
            }
        } catch (e) {}
        var raf = window.requestAnimationFrame ? window.requestAnimationFrame.bind(window) : function(f) {
            setTimeout(f, 60);
        };
        raf((function() {
            raf((function() {
                setTimeout(go, 900);
            }));
        }));
    }
    try {
        var nav = window.performance && performance.getEntriesByType ? performance.getEntriesByType("navigation")[0] || {} : {};
        var eng = false;
        try {
            eng = sessionStorage.getItem("wpcEngaged") === "1";
        } catch (e) {}
        var mark = false;
        try {
            if (/(^#|[#&])wpch\b/.test(location.hash || "")) {
                mark = true;
                if (window.history && history.replaceState) {
                    var clean = (location.hash || "").replace(/(^#|[#&])wpch\b/, "").replace(/^#$/, "");
                    history.replaceState(null, "", location.pathname + location.search + (clean && clean !== "#" ? clean : ""));
                }
            }
        } catch (e) {}
        if (mark || eng || document.referrer && document.referrer.length > 0 || nav.type === "back_forward") {
            afterFirstPaint(function() {
                engaged(true);
            });
        }
    } catch (e) {}
    try {
        // v7.21.185 — A PARKED CURSOR IS NOT A HOVER. Headless Chrome (every desktop
        // Lighthouse/PSI run) leaves the cursor at 0,0 where :hover matches the element
        // under it without any human present — this belt released the ENTIRE delay
        // registry at ~1.2s into every desktop lab trace (beucomply: 41 scripts, swiper's
        // 805ms init task, TBT 560ms attributed to scripts the lane had correctly
        // delayed). Hover counts as engagement only after a TRUSTED pointer event has
        // been observed; registered via the ORIGINAL addEventListener so our own patch
        // cannot capture it.
        var trustedPointerSeen = false;
        try {
            y.call(document, "pointermove", function(ev) { if (ev.isTrusted) { trustedPointerSeen = true; } }, { once: !0, passive: !0, capture: !0 });
            y.call(document, "mousemove", function(ev) { if (ev.isTrusted) { trustedPointerSeen = true; } }, { once: !0, passive: !0, capture: !0 });
        } catch (e) {}
        var hoverTries = 0;
        var hoverCheck = function() {
            if (fired) {
                return;
            }
            try {
                if (trustedPointerSeen && document.querySelector(":hover")) {
                    engaged(true);
                    return;
                }
            } catch (e) {
                return;
            }
            hoverTries++;
            if (hoverTries < 4) {
                setTimeout(hoverCheck, hoverTries * 1e3);
            }
        };
        if (document.readyState === "loading") {
            document.addEventListener("DOMContentLoaded", (function() {
                setTimeout(hoverCheck, 250);
            }));
        } else {
            setTimeout(hoverCheck, 250);
        }
    } catch (e) {}
})();

addEventListener("wpc-scripts-loaded", (function() {
    setTimeout((function() {
        requestAnimationFrame((function() {
            requestAnimationFrame((function() {
                try {
                    window.wpcResizeWithMenusIsolated(function() { window.dispatchEvent(new Event("resize")); });
                } catch (e) {}
            }));
        }));
    }), 80);
}), {
    once: true
});

(function() {
    "use strict";
    // A minted variant can lie (bitmap W×sourceH — ratio ≠ declared); drop the picture
    // sources so the OTF srcset (ratio-true by construction) serves instead.
    function check(im) {
        try {
            if (!im || !im.naturalWidth || !im.naturalHeight) {
                return;
            }
            var aw = parseInt(im.getAttribute("width"), 10), ah = parseInt(im.getAttribute("height"), 10);
            if (!aw || !ah) {
                return;
            }
            var da = aw / ah, na = im.naturalWidth / im.naturalHeight;
            if (Math.abs(na - da) / da < .05) {
                return;
            }
            var p = im.parentElement;
            if (!p || p.tagName !== "PICTURE") {
                return;
            }
            var s;
            while ((s = p.getElementsByTagName("source")[0])) {
                s.parentNode.removeChild(s);
            }
        } catch (e) {}
    }
    function sweep() {
        try {
            [].slice.call(document.querySelectorAll("picture img")).forEach((function(im) {
                // Act the moment dimensions are known (header parsed) — earlier than the
                // load event, so a squished source is swapped before it fully paints.
                if (im.naturalWidth > 0) {
                    check(im);
                } else if (!im.__wpcRg) {
                    im.__wpcRg = 1;
                    im.addEventListener("load", (function() {
                        check(im);
                    }), {
                        once: true
                    });
                }
            }));
        } catch (e) {}
    }
    // window load / readyState are trapped until replay — poll instead (element-level
    // load listeners pass through the trap; document-level ones do not). Fast early ticks
    // catch a squished bitmap's dims before paint; slows once the page settles.
    var rgN = 0;
    var rgTick = function() {
        sweep();
        if (++rgN < 40) {
            setTimeout(rgTick, rgN < 12 ? 150 : 600);
        }
    };
    setTimeout(rgTick, 100);
    window.addEventListener("wpc-scripts-loaded", sweep, {
        once: true
    });
})();

(function() {
    "use strict";
    // REST used-css: href-less until a visitor is present.
    // A scrolling user must never outrun it, so first scroll attaches unconditionally.
    function attach(l) {
        try {
            if (!l || l.getAttribute("href")) {
                return;
            }
            // v7.10.674 (§4): only REST is attached (after load). atf (data-wpc-uhref) is never
            // fetched — the crit already paints the fold. Do not fall back to the atf href.
            var u = l.getAttribute("data-wpc-rest");
            if (!u) {
                return;
            }
            l.setAttribute("media", l.getAttribute("data-wpc-ucss-rest") || l.getAttribute("data-wpc-ucss") || "all");
            // Cascade follows DOM order: used-css sits near <head> top while late-flipped theme
            // sheets sit far below, so their base shorthands (Divi `border:0 solid`) out-ordered
            // our module rules and design was lost. Re-append BEFORE setting href — one fetch,
            // final position, used-css always last.
            try {
                if (document.head) {
                    var anchor = window.wpcRestAnchor ? window.wpcRestAnchor(l) : null;
                    if (!anchor) { document.head.appendChild(l); } else if (!(l.compareDocumentPosition(anchor) & 4)) { document.head.insertBefore(l, anchor); }
                }
            } catch (e) {}
            l.setAttribute("href", u);
            try { window.wpcRestFocusGuard && window.wpcRestFocusGuard(); } catch (e) {}

            // v7.10.627 — the never-black shape guard exists only to cover the window
            // before real fill rules land. Retire it once they have, so it can never
            // outlive its purpose (a deferral whose remover must actually run).
            try {
                var shapeGuard = document.getElementById("wpc-shape-fill-guard");
                if (shapeGuard) {
                    var dropShapeGuardOnRestLoad = function() {
                        try { if (shapeGuard.parentNode) { shapeGuard.parentNode.removeChild(shapeGuard); } } catch (e) {}
                    };
                    l.addEventListener("load", dropShapeGuardOnRestLoad, { once: true });
                    setTimeout(dropShapeGuardOnRestLoad, 4000);
                }
            } catch (e) {}
        } catch (e) {}
    }
    function rest(all) {
        try {
            [].slice.call(document.querySelectorAll("link[data-wpc-rest]:not([href])")).forEach((function(l) {
                if (all) {
                    attach(l);
                    return;
                }
                var tm = l.getAttribute("data-wpc-ucss-rest") || l.getAttribute("data-wpc-ucss") || "all";
                var m = true;
                try {
                    m = !window.matchMedia || window.matchMedia(tm).matches;
                } catch (e) {}
                if (m) {
                    attach(l);
                }
            }));
        } catch (e) {}
    }
    window.wpcRestAttach = rest;
    // v7.10.628 — retire the never-black shape guard on a path that ALWAYS runs. The
    // .627 removal lives inside attach(), but REST is now attached at PARSE by the
    // ucss-boot, so attach() never runs for it — and on pages where used-css stood down
    // there is no attach() at all. Real CSS is live by load+~200ms (late-swap) at the
    // latest, so retire shortly after the real load event, however the CSS arrived.
    (function() {
        var shapeGuardDropped = false;
        var dropShapeGuardAfterPageLoad = function() {
            if (shapeGuardDropped) { return; }
            shapeGuardDropped = true;
            try {
                var g = document.getElementById("wpc-shape-fill-guard");
                if (g && g.parentNode) { g.parentNode.removeChild(g); }
            } catch (e) {}
        };
        var shapeGuardPollStartedAt = Date.now();
        var pollLoadThenDropShapeGuard = function() {
            if (shapeGuardDropped) { return; }
            var n = null;
            try { n = performance.getEntriesByType("navigation")[0]; } catch (e) {}
            if ((n && n.loadEventEnd > 0) || Date.now() - shapeGuardPollStartedAt > 10000) {
                setTimeout(dropShapeGuardAfterPageLoad, 1500);
                return;
            }
            setTimeout(pollLoadThenDropShapeGuard, 250);
        };
        setTimeout(pollLoadThenDropShapeGuard, 250);
    })();
    // v7.10.626 — REST MUST NOT WAIT FOR A GESTURE. Receipt (/pricing/ 2026-07-31): the
    // black band below the fold is section 671fd764's shape-divider fill, which lives ONLY
    // in the REST bundle (crit=yes for other rules, atf=NO, rest=YES). Gated on engagement
    // evidence, a 338KB bundle only STARTS downloading when the visitor scrolls — so they
    // scroll into an unstyled section and watch the default black SVG fill until it lands
    // (30s backstop otherwise). Below-fold correctness is not an interaction feature.
    // First paint is untouched: crit + ATF already cover it and this fires only after
    // readyState complete + 1.2s, so it never competes with LCP resources. The gesture and
    // scroll triggers below remain as EARLIER fire paths.
    (function() {
        var restAttached = false;
        var attachRestSheetsOnce = function() {
            if (restAttached) { return; }
            restAttached = true;
            var attach = function() {
                try { rest(false); } catch (e) {}
                try { window.wpcReleaseCssAtIdle && window.wpcReleaseCssAtIdle(); } catch (e) {}
            };
            var held = null;
            try { held = window.wpcIdleRelease ? window.wpcIdleRelease() : null; } catch (e) {}
            if (held) { held.then(attach, attach); } else { attach(); }
        };
        // document.readyState is SHADOWED by this loader (held at "loading" until the lane
        // releases), so a readyState gate here can never fire — proven in test before ship.
        // Navigation Timing is the real, unshadowed load signal.
        var navigationLoadFinished = function() {
            try {
                var n = performance.getEntriesByType && performance.getEntriesByType("navigation")[0];
                if (n && n.loadEventEnd > 0) { return true; }
                if (performance.timing && performance.timing.loadEventEnd > 0) { return true; }
            } catch (e) {}
            return false;
        };
        var restPollStartedAt = Date.now();
        var pollLoadThenAttachRest = function() {
            if (restAttached) { return; }
            if (navigationLoadFinished()) {
                setTimeout(attachRestSheetsOnce, 1200);
                return;
            }
            if (Date.now() - restPollStartedAt > 8000) { attachRestSheetsOnce(); return; }
            setTimeout(pollLoadThenAttachRest, 250);
        };
        setTimeout(pollLoadThenAttachRest, 250);
    })();
    window.addEventListener("wpc-scripts-loaded", (function() {
        rest(false);
    }), {
        once: true
    });
    window.addEventListener("scroll", (function() {
        rest(false);
    }), {
        once: true,
        passive: true,
        capture: true
    });
    // v7.10.561 — POINTER INTENT, not just scroll. A visitor who clicks without scrolling first
    // reached the click with this sheet still href-less, so anything styled ONLY by the rest
    // bundle — runtime-injected UI, i.e. every lightbox/popup/modal — opened unstyled. Measured
    // on staging: rest attached 520 ms AFTER the click, its fetch 4655 ms into the page.
    // pointermove/over fire while the cursor travels to the target, which is the head start the
    // fetch needs; pointerdown/keydown/touchstart are the last-resort catch for a direct hit.
    var restIntent = [ "pointermove", "pointerover", "pointerdown", "keydown", "touchstart" ], restIntentGone = 0;
    var restOnIntent = function(e) {
        if (restIntentGone || e && e.isTrusted === false) {
            return;
        }
        if (e && /^pointer(?:over|move)$/.test(e.type) && e.pointerType === "touch") {
            return;
        }
        restIntentGone = 1;
        for (var i = 0; i < restIntent.length; i++) {
            try { window.removeEventListener(restIntent[i], restOnIntent, true); } catch (x) {}
        }
        if (typeof window.wpcAfterInput === "function") {
            window.wpcAfterInput(function() { rest(false); }, e);
        } else {
            rest(false);
        }
    };
    restIntent.forEach((function(ev) {
        window.addEventListener(ev, restOnIntent, {
            passive: true,
            capture: true
        });
    }));
    try {
        window.addEventListener("orientationchange", (function() {
            rest(true);
        }), {
            passive: true
        });
        var mqR = window.matchMedia ? window.matchMedia("(min-width: 768px)") : null;
        if (mqR && mqR.addEventListener) {
            mqR.addEventListener("change", (function() {
                rest(true);
            }));
        }
    } catch (e) {}
})();

(function() {
    "use strict";
    var human = false, queued = false;
    // Held for a gesture only until the delayed replay starts (D() sets __wpcParkedSrcReleased
    // and calls wpcRestoreHeldVideoSources, which lands here): replayed scripts must find the
    // video with its source.
    function restore() {
        if (!human && !window.__wpcParkedSrcReleased) {
            queued = true;
            return;
        }
        if (window.wpcPaintFirst && window.wpcPaintFirst(restore)) return;
        try {
            [].slice.call(document.querySelectorAll("video.wpc-video-delay[data-wpc-src]")).forEach((function(v) {
                v.src = v.getAttribute("data-wpc-src");
                v.removeAttribute("data-wpc-src");
                v.classList.remove("wpc-video-delay");
                try {
                    v.load();
                } catch (e) {}
                if (v.hasAttribute("autoplay")) {
                    var p = v.play();
                    if (p && p.catch) {
                        p.catch((function() {}));
                    }
                }
            }));
        } catch (e) {}
    }
    var evs = ["pointerdown", "touchstart", "keydown", "wheel", "touchmove", "mousemove"];
    function go(e) {
        if (human || (e && e.isTrusted === false)) {
            return;
        }
        human = true;
        evs.forEach((function(n) {
            try {
                removeEventListener(n, go, true);
            } catch (x) {}
        }));
        if (queued) {
            queued = false;
            typeof window.wpcAfterInput === "function" ? window.wpcAfterInput(restore, e, 1) : restore();
        }
    }
    evs.forEach((function(n) {
        addEventListener(n, go, {
            capture: true,
            passive: true
        });
    }));
    window.wpcVideoRestore = restore;
    // A replay that started before this block ran (an already-scrolled page starts it at boot)
    // found no wpcVideoRestore to call.
    if (window.__wpcParkedSrcReleased) {
        restore();
    }
    window.addEventListener("wpc-scripts-loaded", restore, {
        once: true
    });
})();
// LCP preload correctness beacon. A preload is a promise about which element is the LCP; when
// it names the wrong one it spends the LCP's bandwidth at fetchpriority="high" on the wrong
// resource, and at fleet scale that is invisible without a signal. Reports ONLY on mismatch and
// ONLY once per session, so a correct fleet sends nothing. No timers (GESTURE LAW) and no fetch
// during load — sendBeacon on pagehide costs the page nothing.
(function() {
    "use strict";
    var cfg = window.wpcDelayV3Cfg || {};
    if (!cfg.report || !window.PerformanceObserver) {
        return;
    }
    var lcpUrl = "", sent = false, scrolledAtLcp = 0, synthViewport = 0;
    try {
        if (sessionStorage.getItem("wpcLcpMx") === "1") {
            sent = true;
        }
    } catch (e) {}
    // Compare on the rung-stripped filename stem: the preload and the <img> legitimately
    // resolve to different rungs of the SAME file, which is a match, not a mismatch.
    var norm = function(u) {
        if (!u) {
            return "";
        }
        var s = String(u).split("?")[0].split("#")[0];
        s = s.substring(s.lastIndexOf("/") + 1);
        return s.replace(/\.[a-z0-9]+$/i, "").replace(/-\d+x\d+$/, "").toLowerCase();
    };
    try {
        window.addEventListener("scroll", (function() {
            scrolledAtLcp = 1;
        }), { passive: true, once: true, capture: true });
    } catch (e) {}
    try {
        var po = new PerformanceObserver((function(list) {
            var es = list.getEntries();
            for (var i = 0; i < es.length; i++) {
                if (es[i].url) {
                    lcpUrl = es[i].url;
                } else if (es[i].element && es[i].element.currentSrc) {
                    lcpUrl = es[i].element.currentSrc;
                }
                // A scrolled visitor's LCP is whatever was in THEIR viewport, not the
                // top-of-page hero the preload targets — comparing the two is meaningless
                // and reports a mismatch that is not a defect. Read at entry time (no new
                // listener); scrolling after LCP settles cannot change the verdict.
                try {
                    // A viewport taller than any real browser window is a full-page capture
                    // (screenshot tool, headless shot, print). It resizes rather than scrolls,
                    // so pageYOffset stays 0 while a below-fold image counts as in-view and
                    // wins LCP — a mismatch against the top-of-page preload that is not a defect.
                    if ((window.innerHeight || 0) > 2400) {
                        synthViewport = 1;
                    }
                } catch (e) {}
            }
        }));
        po.observe({
            type: "largest-contentful-paint",
            buffered: true
        });
    } catch (e) {}
    var check = function() {
        if (sent || !lcpUrl) {
            return;
        }
        var pre = document.querySelectorAll('link[rel="preload"][as="image"]');
        if (!pre.length) {
            return;
        }
        var want = norm(lcpUrl), got = "", hit = false;
        for (var i = 0; i < pre.length; i++) {
            // Only a preload whose media matches THIS viewport was a promise to this browser.
            var mq = pre[i].getAttribute("media");
            if (mq) {
                try {
                    if (window.matchMedia && !window.matchMedia(mq).matches) {
                        continue;
                    }
                } catch (e) {}
            }
            var href = pre[i].getAttribute("href") || "";
            var iss = pre[i].getAttribute("imagesrcset") || "";
            if (!got) {
                got = norm(href) || norm(iss.split(",")[0]);
            }
            if (want && (norm(href) === want || (iss && iss.toLowerCase().indexOf(want) !== -1))) {
                hit = true;
                break;
            }
        }
        if (hit) {
            // Positive confirmation: without it "no mismatch reported" cannot be told apart
            // from "never checked", which is the blind spot this beacon exists to close.
            // 1% sampled and once per browser, so the fleet cost stays negligible.
            try {
                if (localStorage.getItem("wpcLcpOk") !== "1" && Math.random() < 0.01) {
                    localStorage.setItem("wpcLcpOk", "1");
                    var okd = new FormData;
                    okd.append("action", "wpc_delay_v3_report");
                    okd.append("payload", JSON.stringify({
                        u: location.pathname.slice(0, 120),
                        s: cfg.rs || "",
                        rn: cfg.rn,
                        lcpok: 1
                    }));
                    if (navigator.sendBeacon) {
                        navigator.sendBeacon(cfg.report, okd);
                    }
                }
            } catch (e) {}
            return;
        }
        // Not a defect: the visitor had scrolled, so their LCP is not the element the
        // top-of-page preload aims at.
        if (scrolledAtLcp || synthViewport) {
            return;
        }
        sent = true;
        try {
            sessionStorage.setItem("wpcLcpMx", "1");
        } catch (e) {}
        try {
            var fd = new FormData;
            fd.append("action", "wpc_delay_v3_report");
            fd.append("payload", JSON.stringify({
                u: location.pathname.slice(0, 120),
                s: cfg.rs || "",
                rn: cfg.rn,
                lcpmx: 1,
                got: got.slice(0, 80),
                want: want.slice(0, 80)
            }));
            if (navigator.sendBeacon) {
                navigator.sendBeacon(cfg.report, fd);
            }
        } catch (e) {}
    };
    window.addEventListener("pagehide", check);
    document.addEventListener("visibilitychange", (function() {
        if (document.visibilityState === "hidden") {
            check();
        }
    }));
})();

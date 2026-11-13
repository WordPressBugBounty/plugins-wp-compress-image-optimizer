/*
 * Delay JS loader v6: fold helper (C foldImages, M8 preloader). Emitted INLINE by classes/delay_v6_flags.php (wpc_v6_bootstrap_tag) in a
 * data-no-optimize tag, and only on a page where foldImages or preloader is switched on, so it runs whether or not the delay loader or its
 * registry ever starts (another optimizer can hold both until the first gesture). It reads window.wpcV6Flags, never the loader's config,
 * touches nothing before the window load event, and only acts on what is visible in the first viewport at that moment.
 */
(function() {
    "use strict";
    var flags = window.wpcV6Flags;
    if (!flags || window.wpcV6Fold) return;
    var on = function(key) { return +flags[key] === 1; };
    if (!on("foldImages") && !on("preloader")) return;
    var nativeAdd = EventTarget.prototype.addEventListener;
    var api = window.wpcV6Fold = { flags: flags, promoted: [] };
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

    /* ---- C foldImages ----------------------------------------------------------------------------------------------------
     * An above-the-fold <img> still parked behind a lazy attribute at the window load event (the lazy loader that would read
     * it is a delayed script, or the plugin's quiet-wire hold waits for a gesture) gets its file. Same restore the quiet-wire
     * lane does for an image near the viewport (srcset, sizes, picture sources, src), applied only to images that are visible
     * in the first viewport. Below-the-fold images are not touched.                                                          */
    var LAZY = ["data-wpc-qw-src", "data-lazy-src", "data-src", "data-lazy"];
    var firstAttr = function(el, names) { for (var i = 0; i < names.length; i++) { var v = el.getAttribute(names[i]); if (v) return v; } return ""; };
    api.loadImage = function(img) {
        var src = firstAttr(img, LAZY);
        if (!src || /^\s*(?:javascript|data):/i.test(src)) return false;
        var current = img.getAttribute("src") || "";
        if (current && !/^data:|transparent|blank\.(?:gif|png|svg)|placeholder/i.test(current) && img.complete && img.naturalWidth > 3) return false;
        if (api.promoted.length < 64) api.promoted.push({ image: img, kind: "fold-image" });
        if (img.getAttribute("loading") === "lazy") img.removeAttribute("loading");
        var parent = img.parentNode;
        if (parent && parent.nodeName === "PICTURE") Array.prototype.forEach.call(parent.querySelectorAll("source"), function(source) {
            var set = source.getAttribute("data-wpc-qw-srcset") || source.getAttribute("data-srcset");
            if (set) { source.setAttribute("srcset", set); source.removeAttribute("data-wpc-qw-srcset"); source.removeAttribute("data-srcset"); }
            var sz = source.getAttribute("data-wpc-qw-sizes");
            if (sz) { source.setAttribute("sizes", sz); source.removeAttribute("data-wpc-qw-sizes"); }
        });
        var set = img.getAttribute("data-wpc-qw-srcset") || img.getAttribute("data-lazy-srcset") || img.getAttribute("data-srcset");
        if (set) img.setAttribute("srcset", set);
        else if (/data:/i.test(img.getAttribute("srcset") || "")) img.removeAttribute("srcset");
        var sizes = img.getAttribute("data-wpc-qw-sizes") || img.getAttribute("data-sizes");
        if (sizes === "auto") img.setAttribute("sizes", Math.max(1, Math.ceil(img.getBoundingClientRect().width || img.width || innerWidth)) + "px");
        else if (sizes) img.setAttribute("sizes", sizes);
        nativeAdd.call(img, "load", function() {
            if (img.naturalWidth && (img.classList.contains("lazyload") || img.classList.contains("lazyloading"))) {
                img.classList.remove("lazyload", "lazyloading"); img.classList.add("lazyloaded");
            }
        }, { once: true });
        img.setAttribute("src", src);
        // Only the consumed attributes go, so another lazy loader cannot write the same file again.
        ["data-wpc-qw-src", "data-lazy-src", "data-src", "data-lazy", "data-wpc-qw-srcset", "data-lazy-srcset", "data-srcset", "data-wpc-qw-sizes", "data-sizes", "data-wpc-qw-hold"].forEach(function(a) { img.removeAttribute(a); });
        api.note("fold-image", 1);
        return true;
    };

    /* ---- M8 preloader ----------------------------------------------------------------------------------------------------
     * A full-viewport, fixed, decorative overlay that the site's own (delayed) script was going to remove stays on screen until
     * the first gesture. At load it is hidden, which is what the site's script does once it runs. Anything that can be read or
     * answered (links, inputs, buttons, forms, video, dialogs, modal surfaces) is a consent wall or a menu, never a preloader. */
    api.releasePreloaders = function() {
        var released = 0;
        Array.prototype.forEach.call(document.querySelectorAll("#preloader,.preloader,#loader,.page-loader,.av-siteloader-wrap"), function(el) {
            var r = el.getBoundingClientRect(), cs = getComputedStyle(el);
            if (cs.position !== "fixed" || r.left > 1 || r.top > 1 || r.right < innerWidth - 1 || r.bottom < innerHeight - 1 || !api.visible(el, true)) return;
            if (el.matches("[role=dialog],[aria-modal=true]") || el.querySelector("a[href],input,button,form,video,audio,iframe,select,textarea")) return;
            el.style.setProperty("display", "none", "important");
            el.style.setProperty("pointer-events", "none", "important");
            el.setAttribute("aria-hidden", "true");
            released++;
        });
        if (released) api.note("preloader", released);
        return released;
    };

    api.fold = function() {
        if (on("foldImages")) Array.prototype.forEach.call(document.querySelectorAll("img[data-src],img[data-lazy-src],img[data-lazy],img[data-wpc-qw-src]"), function(img) {
            if (api.inFold(img) && api.visible(img)) api.loadImage(img);
        });
        if (on("preloader")) api.releasePreloaders();
    };

    var run = function() {
        try { api.fold(); } catch (e) { api.note("fold-error", String(e && e.message).slice(0, 80)); }
    };
    if (document.readyState === "complete") setTimeout(run, 0);
    else nativeAdd.call(window, "load", function() { setTimeout(run, 0); }, { once: true });
})();

(function () {
    "use strict";
    var cfg = window.wpcDelayV3Cfg;
    var f = window.wpcV7Flags || (cfg && cfg.v7);
    if (!f || window.wpcV7DOM) return;
    var api = window.wpcV7DOM = {};
    var add = window.wpcNativeAddEventListener || EventTarget.prototype.addEventListener;
    if (+f.diviMenuGuard === 1) {
        // Keep closed panels out of paint without changing the header/nav layout.
        // Divi's slideDown must see display:none at the trusted gesture; doing that
        // only then also avoids changing a speed-only page's LCP candidate area.
        var protectedMenus = new WeakMap(), style;
        var protect = function (menu) {
            if (protectedMenus.has(menu)) return;
            var owner = menu.closest(".mobile_nav.closed");
            if (!owner) return;
            protectedMenus.set(menu, { value: menu.style.getPropertyValue("visibility"), priority: menu.style.getPropertyPriority("visibility"), armed: false });
            owner.setAttribute("data-wpc-v7-divi", "1");
            menu.style.setProperty("visibility", "hidden");
        };
        var mark = function (scope) {
            if (scope.nodeType !== 1 && scope.nodeType !== 9) return;
            if (scope.matches && scope.matches(".et_mobile_menu")) protect(scope);
            var menus = scope.querySelectorAll(".mobile_nav.closed .et_mobile_menu");
            for (var i = 0; i < menus.length; i++) protect(menus[i]);
        };
        mark(document);
        var observer = new MutationObserver(function (records) {
            for (var i = 0; i < records.length; i++) {
                var nodes = records[i].addedNodes;
                for (var j = 0; j < nodes.length; j++) mark(nodes[j]);
            }
        });
        observer.observe(document.documentElement, { childList: true, subtree: true });
        var arm = function (event) {
            // G1: the loader's replay of a held first tap is the visitor's gesture too. A tap that
            // lands before Divi clones .et_mobile_menu arms nothing (no protected menu yet); the
            // replay that later opens the menu must un-hide it, or it opens invisible.
            if ((!event.isTrusted && event.__wpcReplay !== true) || !event.target || !event.target.closest) return;
            var control = event.target.closest(".mobile_menu_bar");
            var owner = control && control.closest(".mobile_nav.closed");
            if (!owner) return;
            var menus = owner.querySelectorAll(".et_mobile_menu");
            for (var i = 0; i < menus.length; i++) {
                var menu = menus[i], record = protectedMenus.get(menu);
                if (!record || record.armed) continue;
                record.armed = true;
                // jQuery clears inline display while measuring slideDown. Keep a
                // panel-only rule until it explicitly writes display:block.
                if (!style) {
                    style = document.createElement("style");
                    style.id = "wpc-v7-divi";
                    style.textContent = ".et_mobile_menu[data-wpc-v7-divi-arm]{display:none}";
                    (document.head || document.documentElement).appendChild(style);
                }
                menu.setAttribute("data-wpc-v7-divi-arm", "1");
                if (record.value) menu.style.setProperty("visibility", record.value, record.priority);
                else menu.style.removeProperty("visibility");
            }
        };
        ["click"].forEach(function (type) {
            add.call(window, type, arm, { capture: true, passive: true });
        });
    }
    if (+f.menuResizeGuard !== 1) return;
    var records = [];
    var shown = function (e) {
        var r = e.getBoundingClientRect(), s = window.getComputedStyle(e);
        return r.width > 0 && r.height > 0 && s.visibility !== "hidden" && s.display !== "none";
    };
    var open = function (e) {
        if (e.getAttribute("aria-hidden") === "true") return false;
        if (e.getAttribute("aria-expanded") === "true") return true;
        var c = String(e.className && e.className.baseVal || e.className || "");
        return (e.getAttribute("aria-hidden") === "false" || /(?:^|\s)(?:active|opened|show|is-open|elementor-active)(?:\s|$)/.test(c)) && shown(e);
    };
    var panels = function (scope) {
        return Array.prototype.filter.call(scope.querySelectorAll("nav,ul,div,section,[role=menu],[role=navigation]"), function (e) {
            return e.querySelectorAll("a[href]").length >= 2 && open(e);
        });
    };
    var collect = function (record) {
        panels(record.scope).forEach(function (p) {
            if (record.before.indexOf(p) < 0 && record.owned.indexOf(p) < 0) record.owned.push(p);
        });
        record.owned = record.owned.filter(function (p) { return p.isConnected && open(p); });
    };
    var note = function (e) {
        if (!e.isTrusted || !e.target || !e.target.closest) return;
        var control = e.target.closest("button,[role=button],[aria-controls],summary,[class*=toggler],[class*=toggle],.mobile_menu_bar");
        if (!control) return;
        var scope = control.closest("[data-widget_type],nav,header,[role=navigation],.site-header,.mobile_nav");
        if (!scope) return;
        var record = null;
        for (var i = 0; i < records.length; i++) if (records[i].scope === scope) record = records[i];
        if (record) collect(record);
        else {
            record = { scope: scope, before: [], owned: [] };
            records.push(record);
            if (records.length > 16) records.shift();
        }
        record.before = panels(scope);
    };
    ["pointerdown", "touchstart"].forEach(function (type) { add.call(document, type, note, { capture: true, passive: true }); });
    api.tap = note;
    var pre = window.wpcPreBootClick;
    if (pre && pre.ev) note(pre.ev);
    api.holdResize = function () {
        return records.some(function (record) {
            if (!record.scope.isConnected) return false;
            collect(record);
            return record.owned.length > 0;
        });
    };
})();

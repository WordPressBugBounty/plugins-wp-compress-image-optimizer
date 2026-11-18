var wpcAdaptiveHeroConfig = null;
var wpcAdaptiveHeroWaiting = false;
var wpcAdaptiveHeroOpen = false;
var wpcAdaptiveHeroActive = false;
var wpcAdaptiveHeroStarted = Date.now();
var wpcAdaptiveHeroTimer = setTimeout(wpcAdaptiveHeroRelease, 2500);

function wpcAdaptiveHeroRelease() {
    if (wpcAdaptiveHeroOpen) return;
    wpcAdaptiveHeroOpen = true;
    clearTimeout(wpcAdaptiveHeroTimer);
    if (wpcAdaptiveHeroActive) runAdaptiveWhenStyled();
}

function wpcAdaptiveCanSwap(img) {
    wpcAdaptiveHeroActive = true;
    if (!wpcAdaptiveHeroConfig) {
        wpcAdaptiveHeroConfig = document.getElementById("wpc-adaptive-after-hero");
        if (wpcAdaptiveHeroConfig) {
            window.wpcAdaptiveAfterHero = +wpcAdaptiveHeroConfig.getAttribute("content") || 2500;
            window.wpcAdaptiveSwapsBeforeHero = 0;
            clearTimeout(wpcAdaptiveHeroTimer);
            if (!wpcAdaptiveHeroOpen) wpcAdaptiveHeroTimer = setTimeout(wpcAdaptiveHeroRelease,
                Math.max(0, window.wpcAdaptiveAfterHero - (Date.now() - wpcAdaptiveHeroStarted)));
        }
    }
    if (!wpcAdaptiveHeroConfig) return wpcAdaptiveHeroOpen;
    if (!wpcAdaptiveHeroWaiting && !wpcAdaptiveHeroOpen && typeof window.wpcHeroPaintedHow !== "string"
        && typeof window.wpcHeroPainted === "function") {
        wpcAdaptiveHeroWaiting = true;
        window.wpcHeroPainted(wpcAdaptiveHeroRelease);
    }
    if (img.hasAttribute("data-excluded-adaptive") || img.classList.contains("wpc-lcp-optimized") || img.getAttribute("fetchpriority") === "high") return true;
    var painted = typeof window.wpcHeroPaintedHow === "string";
    var box = img.getBoundingClientRect();
    var visible = box.top < window.innerHeight && box.bottom > 0
        && box.left < window.innerWidth && box.right > 0;
    if (painted || wpcAdaptiveHeroOpen || visible) {
        if (!painted) window.wpcAdaptiveSwapsBeforeHero++;
        return true;
    }
    return false;
}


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

var mobileWidth = 1;

var wpcIsMobile = false;

var jsDebug = false;

var isSafari = /^((?!chrome|android).)*safari/i.test(navigator.userAgent);

if (ngf298gh738qwbdh0s87v_vars.js_debug == "true") {
    jsDebug = true;
}

function checkMobile() {
    if (/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent) || window.innerWidth <= 580) {
        wpcIsMobile = true;
        mobileWidth = window.innerWidth;
    }
}

checkMobile();

var wpcInjectedObserver = null;

function wpcWatchInjected(rescan, sel) {
    try {
        if (wpcInjectedObserver || !window.MutationObserver) {
            return;
        }
        if (document.readyState === "loading") {
            document.addEventListener("DOMContentLoaded", function() {
                wpcWatchInjected(rescan, sel);
            }, {
                once: true
            });
            return;
        }
        wpcInjectedObserver = new MutationObserver(function(mutations) {
            var found = false, m, n, node, added;
            for (m = 0; m < mutations.length && !found; m++) {
                added = mutations[m].addedNodes;
                if (!added) {
                    continue;
                }
                for (n = 0; n < added.length; n++) {
                    node = added[n];
                    if (!node || node.nodeType !== 1) {
                        continue;
                    }
                    if (node.tagName === "IMG") {
                        if (node.matches && node.matches(sel)) {
                            found = true;
                            break;
                        }
                    } else if (node.querySelector && node.querySelector(sel)) {
                        found = true;
                        break;
                    }
                }
            }
            if (found) {
                rescan();
            }
        });
        wpcInjectedObserver.observe(document.documentElement, {
            childList: true,
            subtree: true
        });
    } catch (e) {}
}

function wpcSetImageUrl(target, field, url, image) {
    var previous = target[field];
    target[field] = url;
    if (target[field] === previous) return;
    try {
        image = image || target;
        if (image.__wpcRtSwapped) return;
        var rt = window.__wpcRt || (window.__wpcRt = {});
        var how = window.wpcHeroPaintedHow;
        rt.swaps = (rt.swaps || 0) + (how === "entry" || how === "swap" ? 0 : 1);
        image.__wpcRtSwapped = 1;
    } catch (e) {}
}

function SetupNewApiURL(newApiURL, imgWidth, imageElement) {
    if (imgWidth > 0 && !imageElement.classList.contains("wpc-excluded-adaptive")) {
        if (imgWidth > 2560) {
            imgWidth = 2560;
        }
        newApiURL = newApiURL.replace(/w:(\d{1,5})/g, "w:" + imgWidth);
    }
    if (jsDebug) {
        console.log("Set new Width");
        console.log(imageElement);
        console.log(imageElement.width);
        console.log(imageElement.parentElement);
        console.log(imageElement.parentElement.offsetWidth);
        console.log(imgWidth);
    }
    if (window.devicePixelRatio >= 2 && ngf298gh738qwbdh0s87v_vars.retina_enabled == "true" || ngf298gh738qwbdh0s87v_vars.force_retina == "true") {
        newApiURL = newApiURL.replace(/r:0/g, "r:1");
        if (jsDebug) {
            console.log("Retina set to True");
            console.log("DevicePixelRation " + window.devicePixelRatio);
        }
    } else {
        newApiURL = newApiURL.replace(/r:1/g, "r:0");
        if (jsDebug) {
            console.log("Retina set to False");
            console.log("DevicePixelRation " + window.devicePixelRatio);
        }
    }
    if (ngf298gh738qwbdh0s87v_vars.webp_enabled == "true" && isSafari == false) {
        if (!imageElement.classList.contains("wpc-excluded-webp")) {
            newApiURL = newApiURL.replace(/wp:0/g, "wp:1");
        }
        if (jsDebug) {
            console.log("WebP set to True");
        }
    } else {
        newApiURL = newApiURL.replace(/wp:1/g, "wp:0");
        if (jsDebug) {
            console.log("WebP set to False");
        }
    }
    if (ngf298gh738qwbdh0s87v_vars.exif_enabled == "true") {
        newApiURL = newApiURL.replace(/e:0/g, "e:1");
    } else {
        newApiURL = newApiURL.replace(/\/e:1/g, "");
        newApiURL = newApiURL.replace(/\/e:0/g, "");
    }
    if (wpcIsMobile) {
        newApiURL = getSrcset(newApiURL.split(","), mobileWidth, imageElement);
    }
    return newApiURL;
}

function srcSetUpdateWidth(srcSetUrl, imageWidth, imageElement) {
    if (imageElement.classList.contains("wpc-excluded-adaptive")) {
        imageWidth = 1;
    }
    var srcSetWidth = srcSetUrl.split(" ").pop();
    if (srcSetWidth.endsWith("w")) {
        var Width = srcSetWidth.slice(0, -1);
        if (parseInt(Width) <= 5) {
            Width = 1;
        }
        srcSetUrl = srcSetUrl.replace(/w:(\d{1,5})/g, "w:" + Width);
    } else if (srcSetWidth.endsWith("x")) {
        var Width = srcSetWidth.slice(0, -1);
        if (parseInt(Width) <= 3) {
            Width = 1;
        }
        srcSetUrl = srcSetUrl.replace(/w:(\d{1,5})/g, "w:" + Width);
    }
    return srcSetUrl;
}

function getSrcset(sourceArray, imageWidth, imageElement) {
    var changedSrcset = "";
    sourceArray.forEach(function(imageSource) {
        if (jsDebug) {
            console.log("Image src part from array");
            console.log(imageSource);
        }
        newApiURL = srcSetUpdateWidth(imageSource.trimStart(), imageWidth, imageElement);
        changedSrcset += newApiURL + ",";
    });
    return changedSrcset.slice(0, -1);
}

function listHas(list, keyword) {
    var found = false;
    var _wpcArr = Array.prototype.slice.call(list || []);
    for (var _i = 0; _i < _wpcArr.length; _i++) {
        if (String(_wpcArr[_i]).indexOf(keyword) !== -1) {
            found = true;
        }
    }
    if (found) {
        return true;
    } else {
        return false;
    }
}

function wpcSrcsetOffersOtherPicture(img) {
    try {
        var s = String(img.srcset), n = s.length, i = 0, ratios = [], u, d, ch, st, m, w, h;
        while (i < n) {
            while (i < n && /[\s,]/.test(s.charAt(i))) i++;
            if (i >= n) break;
            st = i;
            while (i < n && !/\s/.test(s.charAt(i))) i++;
            u = s.slice(st, i);
            if (/,$/.test(u)) {
                u = u.replace(/,+$/, "");
            } else {
                d = 0;
                while (i < n) {
                    ch = s.charAt(i);
                    if (ch === "(") d++; else if (ch === ")") d = d > 0 ? d - 1 : 0; else if (ch === "," && !d) break;
                    i++;
                }
            }
            m = /-(\d+)x(\d+)(?:\.[a-z0-9]+){1,2}$/i.exec(u.replace(/[?#].*$/, ""));
            if (m && (w = +m[1]) > 0 && (h = +m[2]) > 0) ratios.push(w / h);
        }
        var aw = +img.getAttribute("width"), ah = +img.getAttribute("height");
        var base = aw > 0 && ah > 0 ? aw / ah : ratios[0];
        for (i = 0; i < ratios.length; i++) {
            if (!(Math.abs(ratios[i] / base - 1) <= .02)) return true;
        }
        return false;
    } catch (e) {
        return true;
    }
}

function wpcLateCssPending() {
    return !!document.querySelector("link[rel='wpc-late-stylesheet'],[type='wpc-late-stylesheet']");
}

var wpcAdaptiveDeferred = false;

function runAdaptiveWhenStyled() {
    if (!wpcLateCssPending()) {
        runAdaptive();
        return;
    }
    if (wpcAdaptiveDeferred) return;
    wpcAdaptiveDeferred = true;
    var fired = false;
    var fire = function() {
        if (fired) return;
        fired = true;
        wpcAdaptiveDeferred = false;
        runAdaptive();
    };
    window.addEventListener("wpc-latecss-applied", fire, {
        once: true
    });
    var wpcT0 = new Date().getTime();
    (function wpcPoll() {
        if (fired) return;
        if (!wpcLateCssPending() || new Date().getTime() - wpcT0 > 12e3) {
            fire();
            return;
        }
        setTimeout(wpcPoll, 250);
    })();
}

function runAdaptive() {
    var adaptiveImages = [].slice.call(document.querySelectorAll("img[data-wpc-loaded='true']")).filter(wpcAdaptiveCanSwap);
    if (adaptiveImages.length === 0) return;
    var viewportWidth = window.innerWidth || 1;
    var measuredWidths = adaptiveImages.map(function(img) {
        try {
            return Math.round(parseInt(window.getComputedStyle(img).width)) || 0;
        } catch (e) {
            return 0;
        }
    });
    adaptiveImages.forEach(function(entry, imageIndex) {
        var adaptiveImage = entry;
        if (adaptiveImage.hasAttribute("data-excluded-adaptive")) {
            return;
        }
        if (adaptiveImage.classList.contains("wpc-lcp-optimized") || adaptiveImage.getAttribute("fetchpriority") === "high") {
            adaptiveImage.removeAttribute("data-wpc-loaded");
            return;
        }
        wpc_masonry = adaptiveImage.closest(".masonry");
        wpc_owlSlider = adaptiveImage.closest(".owl-carousel");
        wpc_SlickSlider = adaptiveImage.closest(".slick-slider");
        wpc_SlickList = adaptiveImage.closest(".slick-list");
        wpc_slides = adaptiveImage.closest(".slides");
        if (jsDebug) {
            console.log(wpc_masonry);
            console.log(wpc_owlSlider);
            console.log(wpc_SlickSlider);
            console.log(wpc_SlickList);
            console.log(wpc_slides);
        }
        if (wpc_SlickSlider || wpc_SlickList || wpc_slides || wpc_owlSlider || wpc_masonry) {
            if (typeof adaptiveImage.dataset.src !== "undefined" && adaptiveImage.dataset.src != "") {
                newApiURL = adaptiveImage.dataset.src;
            } else {
                newApiURL = adaptiveImage.src;
            }
            if (typeof adaptiveImage.dataset.srcset !== "undefined" && adaptiveImage.dataset.srcset != "") {
                wpcSetImageUrl(adaptiveImage, "srcset", adaptiveImage.dataset.srcset);
            }
            newApiURL = newApiURL.replace(/w:(\d{1,5})/g, "w:1");
            wpcSetImageUrl(adaptiveImage, "src", newApiURL);
            adaptiveImage.classList.add("ic-fade-in");
            adaptiveImage.classList.add("wpc-remove-lazy");
            adaptiveImage.classList.remove("wps-ic-lazy-image");
            adaptiveImage.removeAttribute("data-wpc-loaded");
            if (typeof adaptiveImage.dataset.src !== "undefined" && adaptiveImage.dataset.src != "") {
                adaptiveImage.removeAttribute("data-src");
            }
            if (typeof adaptiveImage.dataset.srcset !== "undefined" && adaptiveImage.dataset.srcset != "") {
                adaptiveImage.removeAttribute("data-srcset");
            }
            return;
        }
        if (ngf298gh738qwbdh0s87v_vars.adaptive_enabled == "false" || adaptiveImage.classList.toString().includes("logo")) {
            imgWidth = 1;
        } else {
            imgWidth = measuredWidths[imageIndex];
            if (typeof imgWidth == "undefined" || !imgWidth || imgWidth == 0 || isNaN(imgWidth)) {
                imgWidth = viewportWidth;
            }
            if (listHas(adaptiveImage.classList, "slide")) {
                imgWidth = 1;
            }
        }
        if (jsDebug) {
            console.log("Image Stuff 2");
            console.log(adaptiveImage.parentElement.offsetWidth);
            console.log(adaptiveImage.offsetWidth);
            console.log(imgWidth);
            console.log("Image Stuff END");
        }
        if (typeof adaptiveImage.dataset.src !== "undefined" && adaptiveImage.dataset.src != "") {
            newApiURL = adaptiveImage.dataset.src;
            newApiURL = SetupNewApiURL(newApiURL, imgWidth, adaptiveImage);
            wpcSetImageUrl(adaptiveImage, "src", newApiURL);
            if (typeof adaptiveImage.dataset.srcset !== "undefined" && adaptiveImage.dataset.src != "") {
                wpcSetImageUrl(adaptiveImage, "srcset", adaptiveImage.dataset.srcset);
            }
            var parentPicture = adaptiveImage.closest("picture");
            if (parentPicture) {
                parentPicture.querySelectorAll("source[data-srcset]").forEach(function(s) {
                    wpcSetImageUrl(s, "srcset", s.dataset.srcset, adaptiveImage);
                    s.removeAttribute("data-srcset");
                });
            }
        } else if (typeof adaptiveImage.src !== "undefined" && adaptiveImage.src != "") {
            newApiURL = adaptiveImage.src;
            newApiURL = SetupNewApiURL(newApiURL, imgWidth, adaptiveImage);
            wpcSetImageUrl(adaptiveImage, "src", newApiURL);
            if (typeof adaptiveImage.dataset.srcset !== "undefined" && adaptiveImage.dataset.src != "") {
                wpcSetImageUrl(adaptiveImage, "srcset", adaptiveImage.dataset.srcset);
            }
        }
        var wpcBoxW = measuredWidths[imageIndex];
        if (wpcBoxW > 1 && !adaptiveImage.classList.contains("wpc-excluded-adaptive") && typeof adaptiveImage.srcset === "string" && /\d+w(\s|,|$)/.test(adaptiveImage.srcset) && !wpcSrcsetOffersOtherPicture(adaptiveImage)) {
            wpcSetImageUrl(adaptiveImage, "sizes", wpcBoxW + "px");
        }
        adaptiveImage.classList.add("ic-fade-in");
        adaptiveImage.classList.remove("wps-ic-lazy-image");
        adaptiveImage.removeAttribute("data-wpc-loaded");
        srcSetAPI = "";
        if (typeof adaptiveImage.srcset !== "undefined" && adaptiveImage.srcset != "") {
            srcSetAPI = newApiURL = adaptiveImage.srcset;
            if (jsDebug) {
                console.log("Image has srcset");
                console.log(adaptiveImage.srcset);
                console.log(newApiURL);
            }
            newApiURL = SetupNewApiURL(newApiURL, 0, adaptiveImage);
            wpcSetImageUrl(adaptiveImage, "srcset", newApiURL);
        } else if (typeof adaptiveImage.dataset.srcset !== "undefined" && adaptiveImage.dataset.srcset != "") {
            srcSetAPI = newApiURL = adaptiveImage.dataset.srcset;
            if (jsDebug) {
                console.log("Image does not have srcset");
                console.log(newApiURL);
            }
            newApiURL = SetupNewApiURL(newApiURL, 0, adaptiveImage);
            wpcSetImageUrl(adaptiveImage, "srcset", newApiURL);
        }
        adaptiveImage.removeAttribute("data-srcset");
    });
}

document.addEventListener("WPCContentLoaded", function() {
    runAdaptiveWhenStyled();
});

wpcWatchInjected(runAdaptiveWhenStyled, "img[data-wpc-loaded='true']");

var wpcAdaptiveScrollQueued = false;

function onScroll() {
    if (wpcAdaptiveScrollQueued) return;
    wpcAdaptiveScrollQueued = true;
    requestAnimationFrame(function() {
        wpcAdaptiveScrollQueued = false;
        runAdaptiveWhenStyled();
    });
}

window.addEventListener("scroll", onScroll);
var wpcLocalLazyPixel = true;

var mobileWidth = 1;
var wpcIsMobile = false;
var jsDebug = false;
var isSafari = /^((?!chrome|android).)*safari/i.test(navigator.userAgent);

if (ngf298gh738qwbdh0s87v_vars.js_debug == 'true') {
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
            document.addEventListener("DOMContentLoaded", function () {
                wpcWatchInjected(rescan, sel);
            }, {once: true});
            return;
        }
        wpcInjectedObserver = new MutationObserver(function (mutations) {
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
        wpcInjectedObserver.observe(document.documentElement, {childList: true, subtree: true});
    } catch (e) {
    }
}


(function (w) {
    
    
})(window);



var lazyImages = [];
var active;
var activeRegular;
var browserWidth;
var jsDebug = 0;
var wpcLazyUsesPixel = typeof wpcLocalLazyPixel !== "undefined" && wpcLocalLazyPixel;

function wpcIsPlaceholderSrc(e) {
    var s = e.getAttribute("src") || "";
    return s === "" || s.indexOf("data:image/svg+xml") === 0 || s.indexOf("placeholder.svg") !== -1;
}

function wpcIsPainted(e) {
    try { return e.getClientRects().length > 0 && getComputedStyle(e).visibility !== "hidden"; } catch (x) { return true; }
}

if (wpcLazyUsesPixel) {
    ["pointerdown", "keydown", "touchstart", "wheel", "scroll", "mousemove"].forEach(function (ev) {
        addEventListener(ev, function () { window.__wpcHumanSeen = 1; }, {once: true, passive: true, capture: true});
    });
}

function load() {
    if (wpcLazyUsesPixel) window.__wpcPixelAlive = 1;
    browserWidth = window.innerWidth;
    lazyImages = [].slice.call(document.querySelectorAll("img"));
    elementorInvisible = [].slice.call(document.querySelectorAll("section.elementor-invisible:not([data-wpc-ela])"));
    active = false;
    activeRegular = false;
    lazyLoad();
}

if (ngf298gh738qwbdh0s87v_vars.js_debug == 'true') {
    jsDebug = 1;
    console.log('JS Debug is Enabled');
}

function lazyLoad() {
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
    if (active === false) {
        active = true;

        elementorInvisible.forEach(function (elementorSection) {
            if ((elementorSection.getBoundingClientRect().top <= window.innerHeight
                    && elementorSection.getBoundingClientRect().bottom >= 0)
                && getComputedStyle(elementorSection).display !== "none") {
                elementorSection.classList.remove('elementor-invisible');

                elementorInvisible = elementorInvisible.filter(function (section) {
                    return section !== elementorSection;
                });
            }
        });

        lazyImages.forEach(function (lazyImage) {

            if (lazyImage.classList.contains('wps-ic-loaded')) {
                return;
            }

            var margin = wpcLazyUsesPixel ? window.wpcLazyMargin || (ngf298gh738qwbdh0s87v_vars.lazyMargin ? +ngf298gh738qwbdh0s87v_vars.lazyMargin : 120) : 500;
            if ((lazyImage.getBoundingClientRect().top <= window.innerHeight + margin
                    && lazyImage.getBoundingClientRect().bottom >= 0)
                && wpcIsPainted(lazyImage)) {

                if (wpcLazyUsesPixel && !window.__wpcHumanSeen) {
                    var viewportTopBucket = Math.round(lazyImage.getBoundingClientRect().top / 8);
                    if (lazyImage.__wpcViewportTopBucket === undefined || lazyImage.__wpcViewportTopBucket !== viewportTopBucket
                        || performance.now() - (lazyImage.__wpcViewportBucketAt || 0) < 200) {
                        if (lazyImage.__wpcViewportTopBucket !== viewportTopBucket) {
                            lazyImage.__wpcViewportTopBucket = viewportTopBucket;
                            lazyImage.__wpcViewportBucketAt = performance.now();
                        }
                        if (!window.__wpcLazyRescanPending) {
                            window.__wpcLazyRescanPending = 1;
                            setTimeout(function () { window.__wpcLazyRescanPending = 0; lazyLoad(); }, 260);
                        }
                        return;
                    }
                }

                imageExtension = '';
                imageFilename = '';

                if (typeof lazyImage.dataset.src !== 'undefined') {

                    if (lazyImage.dataset.src.endsWith('url:https')) {
                        return;
                    }

                    imageFilename = lazyImage.dataset.src;
                    imageExtension = lazyImage.dataset.src.split('.').pop();
                } else if (typeof lazyImage.src !== 'undefined') {
                    if (lazyImage.src.endsWith('url:https')) {
                        return;
                    }
                    imageFilename = lazyImage.dataset.src;
                    imageExtension = lazyImage.src.split('.').pop();
                }


                if (imageExtension !== '') {
                    if (imageExtension !== 'jpg' && imageExtension !== 'jpeg' && imageExtension !== 'gif' && imageExtension !== 'png' && imageExtension !== 'svg' && lazyImage.src.includes('svg+xml') == false && lazyImage.src.includes('placeholder.svg') == false) {
                        return;
                    }
                }

                
                masonry = lazyImage.closest(".masonry");

                var parentPicture = lazyImage.closest('picture');
                if (parentPicture) {
                    parentPicture.querySelectorAll('source[data-srcset]').forEach(function(s) {
                        wpcSetImageUrl(s, 'srcset', s.dataset.srcset, lazyImage);
                        s.removeAttribute('data-srcset');
                    });
                }

                if (typeof lazyImage.dataset.srcset !== 'undefined' && wpcIsPlaceholderSrc(lazyImage)) {
                    wpcSetImageUrl(lazyImage, 'srcset', lazyImage.dataset.srcset);
                }
                if (typeof lazyImage.dataset.src !== 'undefined' && wpcIsPlaceholderSrc(lazyImage)) {
                    wpcSetImageUrl(lazyImage, 'src', lazyImage.dataset.src);
                }

                var imageSrc = lazyImage.src;
                
                

                lazyImage.classList.add("ic-fade-in");
                lazyImage.classList.add("wps-ic-loaded");
                lazyImage.classList.remove("wps-ic-lazy-image");

                lazyImages = lazyImages.filter(function (image) {
                    return image !== lazyImage;
                });

            }
        });

        active = false;
    }
}

window.addEventListener("resize", lazyLoad);
window.addEventListener("orientationchange", lazyLoad);
document.addEventListener("scroll", lazyLoad);

function wpcLoadWhenStyled() {
    var wpcUcl = document.getElementById('wpc-used-css');
    if (wpcUcl && !document.documentElement.classList.contains('wpc-css-live')) {
        var wpcN = 0;
        var wpcT = setInterval(function () {
            if (document.documentElement.classList.contains('wpc-css-live') || ++wpcN > 40) {
                clearInterval(wpcT);
                load();
            }
        }, 100);
    } else {
        load();
    }
}

if (!wpcLazyUsesPixel) {
    document.addEventListener("DOMContentLoaded", load);
} else if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", wpcLoadWhenStyled);
} else {
    wpcLoadWhenStyled();
}

wpcWatchInjected(load, "img[data-src]");

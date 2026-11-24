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
                    if (ch === "(") d++;
                    else if (ch === ")") d = d > 0 ? d - 1 : 0;
                    else if (ch === "," && !d) break;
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
    var fire = function () {
        if (fired) return;
        fired = true;
        wpcAdaptiveDeferred = false;
        runAdaptive();
    };
    window.addEventListener("wpc-latecss-applied", fire, {once: true});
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
    var adaptiveImages = [].slice.call(document.querySelectorAll("img[data-wpc-loaded='true']"));
    if (adaptiveImages.length === 0) return;
    var viewportWidth = window.innerWidth || 1;
    var measuredWidths = adaptiveImages.map(function (img) {
        try {
            return Math.round(parseInt(window.getComputedStyle(img).width)) || 0;
        } catch (e) {
            return 0;
        }
    });

    adaptiveImages.forEach(function (entry, imageIndex) {
        var adaptiveImage = entry;

        if (adaptiveImage.hasAttribute("data-excluded-adaptive")) {
            return; // skip this image
        }
        if (adaptiveImage.classList.contains("wpc-lcp-optimized") || adaptiveImage.getAttribute("fetchpriority") === "high") {
            adaptiveImage.removeAttribute("data-wpc-loaded");
            return;
        }

        // Integrations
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

        /**
         * Is SlickSlider/List?
         */
        if (wpc_SlickSlider || wpc_SlickList || wpc_slides || wpc_owlSlider || wpc_masonry) {
            if (typeof adaptiveImage.dataset.src !== 'undefined' && adaptiveImage.dataset.src != '') {
                newApiURL = adaptiveImage.dataset.src;
            } else {
                newApiURL = adaptiveImage.src;
            }

            // Check and update the srcset attribute if data-srcset exists
            if (typeof adaptiveImage.dataset.srcset !== 'undefined' && adaptiveImage.dataset.srcset != '') {
                wpcSetImageUrl(adaptiveImage, 'srcset', adaptiveImage.dataset.srcset);
            }

            newApiURL = newApiURL.replace(/w:(\d{1,5})/g, 'w:1');
            wpcSetImageUrl(adaptiveImage, 'src', newApiURL);
            adaptiveImage.classList.add("ic-fade-in");
            adaptiveImage.classList.add("wpc-remove-lazy");
            adaptiveImage.classList.remove("wps-ic-lazy-image");
            adaptiveImage.removeAttribute('data-wpc-loaded');

            // Remove Dataset
            if (typeof adaptiveImage.dataset.src !== 'undefined' && adaptiveImage.dataset.src != '') {
                adaptiveImage.removeAttribute('data-src'); // Remove dataset.src
            }

            if (typeof adaptiveImage.dataset.srcset !== 'undefined' && adaptiveImage.dataset.srcset != '') {
                adaptiveImage.removeAttribute('data-srcset');
            }

            return;
        }

        if (ngf298gh738qwbdh0s87v_vars.adaptive_enabled == 'false' || adaptiveImage.classList.toString().includes('logo')) {
            imgWidth = 1;
        } else {
            imgWidth = measuredWidths[imageIndex];

            if (typeof imgWidth == 'undefined' || !imgWidth || imgWidth == 0 || isNaN(imgWidth)) {
                imgWidth = viewportWidth;
            }

            if (listHas(adaptiveImage.classList, 'slide')) {
                imgWidth = 1;
            }
        }

        if (jsDebug) {
            console.log('Image Stuff 2');
            console.log(adaptiveImage.parentElement.offsetWidth);
            console.log(adaptiveImage.offsetWidth);
            console.log(imgWidth);
            console.log('Image Stuff END');
        }

        // if (isMobile) {
        //     imgWidth = mobileWidth;
        // }

        /**
         * Setup Image SRC only if srcset is empty
         */
        if ((typeof adaptiveImage.dataset.src !== 'undefined' && adaptiveImage.dataset.src != '')) {
            newApiURL = adaptiveImage.dataset.src;

            newApiURL = SetupNewApiURL(newApiURL, imgWidth, adaptiveImage);

            wpcSetImageUrl(adaptiveImage, 'src', newApiURL);
            if (typeof adaptiveImage.dataset.srcset !== 'undefined' && adaptiveImage.dataset.src != '') {
                wpcSetImageUrl(adaptiveImage, 'srcset', adaptiveImage.dataset.srcset);
            }

            // Handle <picture> <source> lazy loading — promote lazy AVIF/WebP <source data-srcset>
            // so the browser self-selects once (no eager pre-fetch + runLazy re-fetch). Mirrors local/lazy.js.
            var parentPicture = adaptiveImage.closest('picture');
            if (parentPicture) {
                parentPicture.querySelectorAll('source[data-srcset]').forEach(function(s) {
                    wpcSetImageUrl(s, 'srcset', s.dataset.srcset, adaptiveImage);
                    s.removeAttribute('data-srcset');
                });
            }
        } else if (typeof adaptiveImage.src !== 'undefined' && adaptiveImage.src != '') {
            newApiURL = adaptiveImage.src;

            newApiURL = SetupNewApiURL(newApiURL, imgWidth, adaptiveImage);

            wpcSetImageUrl(adaptiveImage, 'src', newApiURL);
            if (typeof adaptiveImage.dataset.srcset !== 'undefined' && adaptiveImage.dataset.src != '') {
                wpcSetImageUrl(adaptiveImage, 'srcset', adaptiveImage.dataset.srcset);
            }
        }

        var wpcBoxW = measuredWidths[imageIndex];
        if (wpcBoxW > 1
            && !adaptiveImage.classList.contains('wpc-excluded-adaptive')
            && typeof adaptiveImage.srcset === 'string'
            && /\d+w(\s|,|$)/.test(adaptiveImage.srcset)
            && !wpcSrcsetOffersOtherPicture(adaptiveImage)) {
            wpcSetImageUrl(adaptiveImage, 'sizes', wpcBoxW + 'px');
        }

        adaptiveImage.classList.add("ic-fade-in");
        adaptiveImage.classList.remove("wps-ic-lazy-image");
        adaptiveImage.removeAttribute('data-wpc-loaded');
        srcSetAPI = '';
        if (typeof adaptiveImage.srcset !== 'undefined' && adaptiveImage.srcset != '') {
            srcSetAPI = newApiURL = adaptiveImage.srcset;

            if (jsDebug) {
                console.log('Image has srcset');
                console.log(adaptiveImage.srcset);
                console.log(newApiURL);
            }

            newApiURL = SetupNewApiURL(newApiURL, 0, adaptiveImage);

            wpcSetImageUrl(adaptiveImage, 'srcset', newApiURL);
        } else if (typeof adaptiveImage.dataset.srcset !== 'undefined' && adaptiveImage.dataset.srcset != '') {
            srcSetAPI = newApiURL = adaptiveImage.dataset.srcset;
            if (jsDebug) {
                console.log('Image does not have srcset');
                console.log(newApiURL);
            }

            newApiURL = SetupNewApiURL(newApiURL, 0, adaptiveImage);

            wpcSetImageUrl(adaptiveImage, 'srcset', newApiURL);
        }
        adaptiveImage.removeAttribute('data-srcset');


    });

}

document.addEventListener("WPCContentLoaded", function () {
    runAdaptiveWhenStyled();
});

wpcWatchInjected(runAdaptiveWhenStyled, "img[data-wpc-loaded='true']");

var wpcAdaptiveScrollQueued = false;

function onScroll() {
    if (wpcAdaptiveScrollQueued) return;
    wpcAdaptiveScrollQueued = true;
    requestAnimationFrame(function () {
        wpcAdaptiveScrollQueued = false;
        runAdaptiveWhenStyled();
    });
}

// Attach the scroll event listener
window.addEventListener('scroll', onScroll);

// v7.21.197 — observers hoisted to module scope: runLazy() is re-run for every injected
// batch, and a fresh pair per call would leak observers and re-process the whole page.
// data-wpc-lz marks what has already been claimed.
var wpcBgObserver = null;
var wpcLazyObserver = null;
var wpcLazyOnEntries = null;
var wpcLazyLaneOpen = false;
var wpcLazyLaneArmed = false;
var wpcLazyLaneHeld = [];
var wpcLazyLaneStarted = Date.now();

function wpcLazyLaneRelease() {
    if (wpcLazyLaneOpen) return;
    wpcLazyLaneOpen = true;
    var held = wpcLazyLaneHeld;
    wpcLazyLaneHeld = [];
    if (!held.length || !wpcLazyOnEntries) return;
    held.sort(function (a, b) {
        return a.compareDocumentPosition(b) & 4 ? -1 : 1;
    });
    wpcLazyOnEntries(held.map(function (img) {
        return {isIntersecting: true, target: img};
    }));
}

function wpcLazyLaneArm() {
    wpcLazyLaneArmed = true;
    setTimeout(wpcLazyLaneRelease, Math.max(0, 2500 - (Date.now() - wpcLazyLaneStarted)));
    try {
        new PerformanceObserver(function (list) {
            if (list.getEntries().length) wpcLazyLaneRelease();
        }).observe({type: "largest-contentful-paint", buffered: true});
    } catch (e) {
    }
    if (typeof window.wpcHeroPaintedHow === "string") {
        wpcLazyLaneRelease();
    } else if (typeof window.wpcHeroPainted === "function") {
        window.wpcHeroPainted(wpcLazyLaneRelease);
    }
}

function wpcLazyLaneHolds(img) {
    if (ngf298gh738qwbdh0s87v_vars.lazy_lane_after_lcp != "1" || wpcLazyLaneOpen) return false;
    if (!wpcLazyLaneArmed) wpcLazyLaneArm();
    if (wpcLazyLaneOpen) return false;
    if (img.hasAttribute("data-excluded-adaptive") || img.classList.contains("wpc-lcp-optimized") || img.getAttribute("fetchpriority") === "high") return false;
    if (wpcLazyLaneHeld.indexOf(img) < 0) wpcLazyLaneHeld.push(img);
    return true;
}

function runLazy() {
    var lazyImages = [].slice.call(document.querySelectorAll("img[data-wpc-loaded='true']:not([data-wpc-lz])"));
    var LazyBackgrounds = [].slice.call(document.querySelectorAll(".wpc-bgLazy:not([data-wpc-lz])"));

    if ("IntersectionObserver" in window) {
        wpcBgObserver = wpcBgObserver || new IntersectionObserver(function (entries, observer) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    var lazyBGImage = entry.target;
                    lazyBGImage.classList.remove("wpc-bgLazy");
                    wpcBgObserver.unobserve(lazyBGImage);
                }
            });
        }, {rootMargin: "500px"});


        wpcLazyOnEntries = wpcLazyOnEntries || function (entries, observer) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    var lazyImage = entry.target;
                    if (wpcLazyLaneHolds(lazyImage)) return;

                    // Integrations
                    masonry = lazyImage.closest(".masonry");
                    owlSlider = lazyImage.closest(".owl-carousel");
                    SlickSlider = lazyImage.closest(".slick-slider");
                    SlickList = lazyImage.closest(".slick-list");
                    slides = lazyImage.closest(".slides");

                    if (jsDebug) {
                        console.log(masonry);
                        console.log(owlSlider);
                        console.log(SlickSlider);
                        console.log(SlickList);
                        console.log(slides);
                    }

                    /**
                     * Is SlickSlider/List?
                     */
                    if (SlickSlider || SlickList || slides || owlSlider || masonry) {
                        if (typeof lazyImage.dataset.src !== 'undefined' && lazyImage.dataset.src != '') {
                            newApiURL = lazyImage.dataset.src;
                        } else {
                            newApiURL = lazyImage.src;
                        }

                        // Check and update the srcset attribute if data-srcset exists
                        if (lazyImage.dataset.srcset) {
                            wpcSetImageUrl(lazyImage, 'srcset', lazyImage.dataset.srcset);
                        }

                        newApiURL = newApiURL.replace(/w:(\d{1,5})/g, 'w:1');
                        wpcSetImageUrl(lazyImage, 'src', newApiURL);
                        lazyImage.classList.add("ic-fade-in");
                        lazyImage.classList.add("wpc-remove-lazy");
                        lazyImage.classList.remove("wps-ic-lazy-image");

                        // Remove Dataset
                        if (lazyImage.dataset.src) {
                            lazyImage.removeAttribute('data-src');
                        }

                        if (lazyImage.dataset.srcset) {
                            lazyImage.removeAttribute('data-srcset');
                        }

                        return;
                    }


                    if (ngf298gh738qwbdh0s87v_vars.adaptive_enabled == 'false' || lazyImage.classList.toString().includes('logo')) {
                        imgWidth = 1;
                    } else {
                        imageStyle = window.getComputedStyle(lazyImage);

                        imgWidth = Math.round(parseInt(imageStyle.width));

                        if (typeof imgWidth == 'undefined' || !imgWidth || imgWidth == 0 || isNaN(imgWidth)) {
                            imgWidth = window.innerWidth || 1;
                        }

                        if (listHas(lazyImage.classList, 'slide')) {
                            imgWidth = 1;
                        }
                    }

                    if (jsDebug) {
                        console.log('Image Stuff');
                        console.log(lazyImage);
                        console.log(imageStyle);
                        console.log(imgWidth);
                        console.log('Image Stuff END');
                    }

                    // if (isMobile) {
                    //     imgWidth = mobileWidth;
                    // }

                    /**
                     * Setup Image SRC only if srcset is empty
                     */
                    if ((typeof lazyImage.dataset.src !== 'undefined' && lazyImage.dataset.src != '')) {
                        newApiURL = lazyImage.dataset.src;

                        newApiURL = SetupNewApiURL(newApiURL, imgWidth, lazyImage);

                        wpcSetImageUrl(lazyImage, 'src', newApiURL);
                        if (typeof lazyImage.dataset.srcset !== 'undefined' && lazyImage.dataset.src != '') {
                            wpcSetImageUrl(lazyImage, 'srcset', lazyImage.dataset.srcset);
                        }

                        // Handle <picture> <source> lazy loading — promote the lazy AVIF/WebP
                        // <source data-srcset> so the browser self-selects the right format once
                        // (no eager pre-fetch + no runLazy re-fetch double-load). Mirrors local/lazy.js.
                        var parentPicture = lazyImage.closest('picture');
                        if (parentPicture) {
                            parentPicture.querySelectorAll('source[data-srcset]').forEach(function(s) {
                                wpcSetImageUrl(s, 'srcset', s.dataset.srcset, lazyImage);
                                s.removeAttribute('data-srcset');
                            });
                        }
                    } else if (typeof lazyImage.src !== 'undefined' && lazyImage.src != '') {
                        newApiURL = lazyImage.src;

                        newApiURL = SetupNewApiURL(newApiURL, imgWidth, lazyImage);

                        wpcSetImageUrl(lazyImage, 'src', newApiURL);
                        if (typeof lazyImage.dataset.srcset !== 'undefined' && lazyImage.dataset.src != '') {
                            wpcSetImageUrl(lazyImage, 'srcset', lazyImage.dataset.srcset);
                        }
                    }

                    lazyImage.classList.add("ic-fade-in");
                    lazyImage.classList.remove("wps-ic-lazy-image");

                    //lazyImage.removeAttribute('data-src'); => Had issues with Woo Zoom
                    srcSetAPI = '';
                    if (typeof lazyImage.srcset !== 'undefined' && lazyImage.srcset != '') {
                        srcSetAPI = newApiURL = lazyImage.srcset;

                        if (jsDebug) {
                            console.log('Image has srcset');
                            console.log(lazyImage.srcset);
                            console.log(newApiURL);
                        }

                        newApiURL = SetupNewApiURL(newApiURL, imgWidth, lazyImage);

                        wpcSetImageUrl(lazyImage, 'srcset', newApiURL);
                    } else if (typeof lazyImage.dataset.srcset !== 'undefined' && lazyImage.dataset.srcset != '') {
                        srcSetAPI = newApiURL = lazyImage.dataset.srcset;
                        if (jsDebug) {
                            console.log('Image does not have srcset');
                            console.log(newApiURL);
                        }

                        newApiURL = SetupNewApiURL(newApiURL, imgWidth, lazyImage);

                        wpcSetImageUrl(lazyImage, 'srcset', newApiURL);
                    }
                    lazyImage.removeAttribute('data-srcset');

                    //lazyImage.classList.remove("lazy");
                    wpcLazyObserver.unobserve(lazyImage);
                }
            });
        };
        wpcLazyObserver = wpcLazyObserver || new IntersectionObserver(wpcLazyOnEntries, {rootMargin:"500px"});

        LazyBackgrounds.forEach(function (lazyImage) {
            lazyImage.setAttribute("data-wpc-lz", "1");
            wpcBgObserver.observe(lazyImage);
        });

        lazyImages.forEach(function (lazyImage) {
            lazyImage.setAttribute("data-wpc-lz", "1");
            wpcLazyObserver.observe(lazyImage);
        });

    } else {
        // Possibly fall back to event handlers here
    }
}

document.addEventListener("DOMContentLoaded", function () {
    runLazy();
});


function onScroll() {
    runLazy();
    window.removeEventListener('scroll', onScroll);
}

// Attach the scroll event listener
window.addEventListener('scroll', onScroll);

wpcWatchInjected(runLazy, "img[data-wpc-loaded='true']");

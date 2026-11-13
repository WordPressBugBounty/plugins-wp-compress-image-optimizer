(function () {
  // sliderclass: a first-screen carousel whose scripts are held for a gesture stays an empty box. At window
  // load (every kept script has run by then) look for a carousel root in the first screen that no library
  // has built, and start the delayed replay through the loader's own entry point (a second start is ignored).
  var c = window.wpcDelayV3Cfg;
  if (!c || +c.carouselStart === 0 || +c.startOnLoad === 1) return;
  var S = '[data-settings*="background_slideshow_gallery"],.elementor-swiper,.elementor-image-carousel-wrapper,.swiper,.swiper-container,' +
    '.slick-slider,[data-slick],.elementor-slick-slider,.hajs-slick,.premium-post-ticker__posts-wrapper,.flexslider,[data-flickity],' +
    '.flickity,.pix-slider,.bxslider,.fl-content-slider,.rev_slider_wrapper,rs-module-wrap,sr7-module,.n2-section-smartslider,' +
    '.fl-slideshow-container,.owl-carousel';
  var BUILT = '.swiper-initialized,.swiper-container-initialized,.slick-initialized,.flickity-enabled,.owl-loaded,.flex-viewport,' +
    '.bx-viewport,.revslider-initialised,.n2-ss-loaded,.fl-slideshow-base';
  function built(el) {
    return el.matches(BUILT) || !!el.querySelector(BUILT) || !!(el.parentElement && el.parentElement.closest(BUILT));
  }
  function waiting() {
    try {
      var els = document.querySelectorAll(S), vh = window.innerHeight || 800, n = Math.min(els.length, 24);
      for (var i = 0; i < n; i++) {
        var el = els[i], r = el.getBoundingClientRect();
        // an unstyled custom element (rs-module-wrap) measures 0x0: its box is its parent's
        if (!r.width && !r.height && el.tagName.indexOf('-') > 0 && el.parentElement) r = el.parentElement.getBoundingClientRect();
        if (r.width >= 100 && r.top < vh && (r.height >= 40 ? r.bottom > 0 : r.top >= 0) && !built(el)) return true;
      }
    } catch (e) {}
    return false;
  }
  function check() {
    setTimeout(function () {
      if (+c.startOnLoad !== 1 && waiting()) {
        c.carouselStart = 2;
        // a loader that boots after load (loader-after-LCP) reads startOnLoad and starts at once
        typeof window.wpcStartDelayed === 'function' ? window.wpcStartDelayed() : (c.startOnLoad = 1);
      }
    }, 0);
  }
  document.readyState === 'complete' ? check() : window.addEventListener('load', check, { once: true });
})();

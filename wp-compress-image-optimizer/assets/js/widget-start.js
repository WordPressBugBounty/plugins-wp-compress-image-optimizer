(function () {
  // widgets class: a first-screen widget that only its (delayed) script builds stays empty, hidden or
  // covered until a gesture. At window load (every kept script has run by then) look for a root of a
  // known widget family in the first screen that its script has not built yet, and start the delayed
  // replay through the loader's own entry point (a second start is ignored). Same contract as carousel-start.js.
  var c = window.wpcDelayV3Cfg;
  if (!c || +c.widgetStart === 0 || +c.startOnLoad === 1) return;
  function vis(el) {
    return !el.checkVisibility || el.checkVisibility({ opacityProperty: true, visibilityProperty: true });
  }
  // [root selector, built(el), size rule]; size 'any' = a root its script sizes from 0 (top must be on screen)
  var F = [
    // Gutenberg blocks hydrated from a JSON data-attributes placeholder (bPlugins: h5ap audio/video players,
    // b-blocks). The script replaces the placeholder; until then it is an empty 0-height div.
    ['[class*="wp-block-"][data-attributes]', function (el) { return el.children.length > 0 && el.getBoundingClientRect().height > 20; }, 'any'],
    // myStickymenu welcome bar on a timer: the script adds the animation class that makes it visible
    ['.mysticky-welcomebar-fixed:not([data-after-triger="after_scroll"])', function (el) { return /\bmysticky-welcomebar-animation\b/.test(el.className) || +getComputedStyle(el).opacity > 0.5; }, 'any'],
    // Smash Balloon Instagram feed: the script picks the image resolution class and fades the tiles in
    ['#sb_instagram,.sbi[data-feedid]', function (el) { return /\bsbi_(?:small|medium|large|full)\b/.test(el.className) || !!el.querySelector('.sbi_imgLiquid_ready'); }, 'box'],
    // full-screen preloader overlay its script removes (only when it still covers the screen at load)
    ['.royal-preloader-wrap,#preloader,.preloader,#loader-wrapper,.loader-wrapper,#page-loader,.page-loader,#pageloader,.pageloader,#site-preloader,.site-preloader,#load-screen,.pre-loader',
      function (el) {
        var r = el.getBoundingClientRect(), cs = getComputedStyle(el);
        return !(cs.position === 'fixed' && vis(el) && r.width >= innerWidth * 0.9 && r.height >= innerHeight * 0.9);
      }, 'cover']
  ];
  function waiting() {
    try {
      var vh = window.innerHeight || 800;
      for (var f = 0; f < F.length; f++) {
        var els = document.querySelectorAll(F[f][0]), n = Math.min(els.length, 12);
        for (var i = 0; i < n; i++) {
          var el = els[i], r = el.getBoundingClientRect(), cs = getComputedStyle(el);
          if (cs.display === 'none' || F[f][1](el)) continue;
          if (F[f][2] === 'cover') return true;
          if (F[f][2] === 'any' ? (r.top >= 0 && r.top < vh && r.width >= 100)
            : (r.width >= 100 && r.top < vh && r.bottom > 0)) return true;
        }
      }
    } catch (e) {}
    return false;
  }
  function check() {
    setTimeout(function () {
      if (+c.startOnLoad !== 1 && waiting()) {
        c.widgetStart = 2;
        // a loader that boots after load (loader-after-LCP) reads startOnLoad and starts at once
        typeof window.wpcStartDelayed === 'function' ? window.wpcStartDelayed() : (c.startOnLoad = 1);
      }
    }, 0);
  }
  document.readyState === 'complete' ? check() : window.addEventListener('load', check, { once: true });
})();

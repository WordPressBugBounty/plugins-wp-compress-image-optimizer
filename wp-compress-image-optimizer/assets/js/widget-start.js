(function () {
  
  
  
  
  var c = window.wpcDelayV3Cfg;
  if (!c || +c.widgetStart === 0 || +c.startOnLoad === 1) return;
  function vis(el) {
    return !el.checkVisibility || el.checkVisibility({ opacityProperty: true, visibilityProperty: true });
  }
  
  var F = [
    
    
    ['[class*="wp-block-"][data-attributes]', function (el) { return el.children.length > 0 && el.getBoundingClientRect().height > 20; }, 'any'],
    
    ['.mysticky-welcomebar-fixed:not([data-after-triger="after_scroll"])', function (el) { return /\bmysticky-welcomebar-animation\b/.test(el.className) || +getComputedStyle(el).opacity > 0.5; }, 'any'],
    
    ['#sb_instagram,.sbi[data-feedid]', function (el) { return /\bsbi_(?:small|medium|large|full)\b/.test(el.className) || !!el.querySelector('.sbi_imgLiquid_ready'); }, 'box'],
    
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
        
        typeof window.wpcStartDelayed === 'function' ? window.wpcStartDelayed() : (c.startOnLoad = 1);
      }
    }, 0);
  }
  document.readyState === 'complete' ? check() : window.addEventListener('load', check, { once: true });
})();

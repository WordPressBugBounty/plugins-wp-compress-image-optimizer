(function () {
  
  
  
  
  
  
  
  
  
  
  
  
  
  var c = window.wpcDelayV3Cfg, w = c && c.widgetFast;
  if (!w || typeof w !== 'object') return;
  var ids = w.ids || [], dirs = w.dirs || [], api = w.api || [], loaded = document.readyState === 'complete', mine = [];
  function gate() {
    if (!api.length) return;
    
    var q = window.__wpcHeavyEmbedQueue || (window.__wpcHeavyEmbedQueue = []);
    if (q.wpcWidgetFast) return;
    var push = q.push;
    q.push = function (e) {
      var u = e && String(e[2] || '');
      for (var i = 0; u && i < api.length; i++) {
        if (u.indexOf(api[i]) !== -1) {
          var go = function () {
            try { e[0].call(e[1], e[2]); w.apiRan = (w.apiRan || 0) + 1; } catch (x) {}
            try { e[1].removeAttribute('data-wpc-embed-held'); } catch (x) {}
          };
          if (document.readyState === 'complete') { setTimeout(go, 0); } else { addEventListener('load', function () { setTimeout(go, 0); }); }
          return q.length;
        }
      }
      return push.apply(q, arguments);
    };
    q.wpcWidgetFast = 1;
  }
  function css() {
    if (!dirs.length) return;
    var l = document.querySelectorAll('link[rel="wpc-mobile-stylesheet"],link[rel="wpc-late-stylesheet"]');
    for (var i = 0; i < l.length; i++) {
      var h = l[i].getAttribute('href') || '';
      for (var k = 0; k < dirs.length; k++) {
        if (h.indexOf(dirs[k]) !== -1) { l[i].setAttribute('rel', 'stylesheet'); w.css = (w.css || 0) + 1; break; }
      }
    }
  }
  function run(h) {
    var j = window.jQuery;
    if (h.wpcLateLoadRan) return;
    h.wpcLateLoadRan = 1;
    try { j(window).off('load', h); } catch (x) {}
    try { h.call(window, j.Event('load', { target: window, currentTarget: window })); w.ran = (w.ran || 0) + 1; } catch (x) {
      try { console.error('wpc widget-fast load handler:', x); } catch (z) {}
    }
  }
  function hook() {
    var j = window.jQuery, ev = j && j.event;
    if (!ev || typeof ev.add !== 'function') return false;
    if (ev.add.wpcWidgetFast) return true;
    var add = ev.add;
    ev.add = function (elem, types, handler, data, selector) {
      var r = add.apply(this, arguments);
      try {
        var s = document.currentScript;
        if (elem === window && s && ids.indexOf(s.id) !== -1 && !selector && typeof handler === 'function'
          && /(?:^|\s)load(?:\.|\s|$)/.test(String(types))) {
          loaded ? setTimeout(function () { run(handler); }, 0) : mine.push(handler);
        }
      } catch (x) {}
      return r;
    };
    ev.add.wpcWidgetFast = 1;
    return true;
  }
  gate();
  css();
  hook();
  
  document.addEventListener('DOMContentLoaded', function () {
    css();
    if (!hook()) { var n = 0, t = setInterval(function () { if (hook() || ++n > 100) clearInterval(t); }, 50); }
  });
  
  window.addEventListener('load', function () {
    loaded = true;
    var l = mine.splice(0, mine.length);
    for (var i = 0; i < l.length; i++) run(l[i]);
  });
})();

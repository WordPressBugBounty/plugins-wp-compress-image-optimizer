(function () {
  
  
  
  
  
  
  var c = window.wpcDelayV3Cfg;
  if (!c || +c.jqLateLoad === 0) return;
  var seen = null;
  function list() {
    var j = window.jQuery, ev = j && j._data ? j._data(window, 'events') : null;
    return ev && ev.load ? ev.load.slice() : [];
  }
  
  window.addEventListener('load', function () {
    seen = [];
    var l = list();
    for (var i = 0; i < l.length; i++) { if (l[i] && l[i].handler) seen.push(l[i].handler); }
  });
  function late() {
    var j = window.jQuery;
    
    
    if (!seen || !seen.length || !j || !j.Event) return;
    var l = list(), n = 0;
    for (var i = 0; i < l.length; i++) {
      var h = l[i] && l[i].handler;
      if (!h || seen.indexOf(h) !== -1 || h.wpcLateLoadRan) continue;
      h.wpcLateLoadRan = 1; seen.push(h); n++;
      try { h.call(window, j.Event('load', { target: window, currentTarget: window })); } catch (x) {
        try { console.error('wpc late window-load handler:', x); } catch (z) {}
      }
    }
    if (n) c.jqLateLoad = 2;
  }
  var once = function () { setTimeout(late, 0); };
  document.addEventListener('wpc-scripts-loaded', once);
  window.addEventListener('wpc-scripts-loaded', once);
})();

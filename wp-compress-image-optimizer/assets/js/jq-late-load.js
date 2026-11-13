(function () {
  // widgets class: a delayed script that binds jQuery(window).on("load", fn) runs after the native load
  // event, so fn never runs (a native addEventListener("load") bound late is replayed by the loader; a
  // handler added to jQuery's own list is not, because jQuery's single native handle already fired).
  // Royal theme preloaders, sliders and grids built in such a handler stay hidden for good.
  // At native load, record the jQuery window-load handlers that load itself will run; when the replay
  // ends, run once every handler that joined the list after that moment.
  var c = window.wpcDelayV3Cfg;
  if (!c || +c.jqLateLoad === 0) return;
  var seen = null;
  function list() {
    var j = window.jQuery, ev = j && j._data ? j._data(window, 'events') : null;
    return ev && ev.load ? ev.load.slice() : [];
  }
  // the record is taken by a listener bound before every page script (the inline sits before the loader)
  window.addEventListener('load', function () {
    seen = [];
    var l = list();
    for (var i = 0; i < l.length; i++) { if (l[i] && l[i].handler) seen.push(l[i].handler); }
  });
  function late() {
    var j = window.jQuery;
    // seen empty: jQuery had no window-load list at native load, so its native handle was bound late and
    // the loader's own late-listener replay dispatches the whole list; firing here would run it twice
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

(function (L) {
  
  
  
  
  
  
  var d = document, n = 0;
  function own(p) {
    for (var c = p.firstElementChild; c; c = c.nextElementSibling) { if (c.tagName === 'IMG') return c; }
    return null;
  }
  function T(p) {
    var im = own(p);
    if (!im || !p.parentNode) return false;
    for (var i = 0; i < L.length; i++) {
      var e = L[i], a, b;
      if (e[3]) { try { if (window.matchMedia && !matchMedia(e[3]).matches) continue; } catch (x) { continue; } }
      try { a = im.matches(e[2]); b = (!e[1] || im.matches(e[1])) && p.matches(e[0]); } catch (x) { continue; }
      if (a !== b) {
        try { if (im.complete && im.currentSrc && im.currentSrc.indexOf('data:') !== 0) im.src = im.currentSrc; } catch (x) {}
        try { p.parentNode.insertBefore(im, p); p.parentNode.removeChild(p); n++; d.documentElement.setAttribute('data-wpc-pgs', n); } catch (x) {}
        return true;
      }
    }
    return false;
  }
  
  
  function P(par) {
    for (var k = 0; k < 8; k++) {
      var q = par.children, hit = false;
      for (var i = 0; i < q.length; i++) {
        if (q[i].tagName === 'PICTURE' && (' ' + q[i].className + ' ').indexOf(' wpc-picture ') !== -1 && T(q[i])) { hit = true; break; }
      }
      if (!hit) return;
    }
  }
  function all() {
    var z = d.querySelectorAll('picture.wpc-picture'), s = [], i;
    for (i = 0; i < z.length; i++) { if (z[i].parentNode && s.indexOf(z[i].parentNode) === -1) s.push(z[i].parentNode); }
    for (i = 0; i < s.length; i++) P(s[i]);
  }
  try {
    all();
    var mo = new MutationObserver(function (ms) {
      var s = [];
      for (var a = 0; a < ms.length; a++) {
        var ns = ms[a].addedNodes;
        for (var b = 0; b < ns.length; b++) {
          var t = ns[b];
          if (!t.tagName) continue;
          
          var l = t.tagName === 'PICTURE' ? [t] : t.tagName === 'IMG' ? (t.parentNode && t.parentNode.tagName === 'PICTURE' ? [t.parentNode] : [])
            : (t.querySelectorAll ? t.querySelectorAll('picture.wpc-picture') : []);
          for (var c = 0; c < l.length; c++) { if (l[c].parentNode && s.indexOf(l[c].parentNode) === -1) s.push(l[c].parentNode); }
        }
      }
      for (var i = 0; i < s.length; i++) P(s[i]);
    });
    mo.observe(d.documentElement, { childList: true, subtree: true });
    d.addEventListener('DOMContentLoaded', all);
    addEventListener('load', function () { setTimeout(function () { all(); try { mo.disconnect(); } catch (x) {} }, 2500); });
  } catch (x) {}
})
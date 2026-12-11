








(function () {
    'use strict';

    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    var cfg = window.wpcRWBeacon || {};
    if (!cfg.ajaxurl) {
        return;
    }

    
    var rate = (typeof cfg.sample === 'number') ? cfg.sample : 1;
    if (rate < 1 && (cfg.aggregate ? Math.random() >= rate : Math.random() > rate)) {
        return;
    }

    function collect() {
        var imgs = document.querySelectorAll(
            'img.wps-ic-live-cdn, img.wps-ic-cdn, img[src*="/wp:"], img[src*="/wp-content/uploads/"]'
        );
        var dpr = window.devicePixelRatio || 1;
        var seen = {};
        var out = [];

        for (var i = 0; i < imgs.length && out.length < 50; i++) {
            var el = imgs[i];
            var rect = el.getBoundingClientRect();
            var rendered = Math.round(rect.width * dpr);
            if (rendered <= 0) {
                continue; 
            }
            var url = el.currentSrc || el.src || '';
            if (!url || seen[url]) {
                continue;
            }
            seen[url] = 1;
            out.push({ u: url, r: rendered, n: el.naturalWidth || 0, d: dpr });
        }
        return out;
    }

    function collectAggregate() {
        if (!window.crypto || !window.crypto.subtle || typeof TextEncoder === 'undefined') {
            return Promise.resolve([]);
        }
        var imgs = document.querySelectorAll('img');
        var dpr = Math.round((window.devicePixelRatio || 1) * 100) / 100;
        var seen = Object.create(null);
        var pending = [];
        var encoder = new TextEncoder();

        function add(address, width, kind) {
            if (!address || pending.length >= 50) {
                return;
            }
            var url;
            try {
                url = new URL(address, document.baseURI);
            } catch (error) {
                return;
            }
            if (!/^https?:$/.test(url.protocol)) {
                return;
            }
            var path = url.pathname.replace(/^.*\/(?:u|a):https?:\/\/[^/]+(?=\/)/, '');
            var key = kind + '/' + width + '/' + path;
            if (!/\.(?:jpe?g|png|gif|webp|avif|svg)$/i.test(path) || seen[key]) {
                return;
            }
            seen[key] = true;
            pending.push(window.crypto.subtle.digest('SHA-256', encoder.encode(path)).then(function (digest) {
                var bytes = new Uint8Array(digest);
                var hash = '';
                for (var i = 0; i < bytes.length; i++) {
                    hash += ('0' + bytes[i].toString(16)).slice(-2);
                }
                return { path_hash: hash, css_px: width, dpr: dpr, kind: kind };
            }));
        }

        for (var i = 0; i < imgs.length && pending.length < 50; i++) {
            var el = imgs[i];
            var width = Math.ceil(el.getBoundingClientRect().width);
            if (width <= 0) {
                continue;
            }
            add(el.currentSrc || el.src, width, 'img');
            var link = el.closest('a[href]');
            if (link) {
                add(link.href, width, 'link');
            }
        }
        return Promise.all(pending);
    }

    function sendSamples(samples) {
        if (!samples.length) {
            return;
        }
        var payload = 'action=wpc_v2_rw_beacon' +
            '&nonce=' + encodeURIComponent(cfg.nonce || '') +
            '&samples=' + encodeURIComponent(JSON.stringify(samples));

        try {
            if (navigator.sendBeacon) {
                navigator.sendBeacon(
                    cfg.ajaxurl,
                    new Blob([payload], { type: 'application/x-www-form-urlencoded' })
                );
                return;
            }
        } catch (e) {  }

        try {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', cfg.ajaxurl, true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.send(payload);
        } catch (e2) {  }
    }

    
    function schedule() {
        setTimeout(function () {
            if (cfg.aggregate) {
                collectAggregate().then(sendSamples, function () {});
            } else {
                sendSamples(collect());
            }
        }, 800);
    }
    if (document.readyState === 'complete') {
        schedule();
    } else {
        window.addEventListener('load', schedule);
    }
})();

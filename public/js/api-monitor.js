/*
 * API Monitor — browser side. Loaded in <head> of the main layout (logged-in users).
 * Captures: JS errors, unhandled promise rejections, failed fetch / XHR / axios / jQuery
 * calls, calls to third-party hosts (time + status), and page load time.
 * Each error carries the page path and the last thing the user clicked.
 * Never sends query strings, request / response bodies, or form values.
 * It only watches real traffic and never makes extra API calls (only its own report POST).
 */
(function () {
    'use strict';
    if (window.__apiMonitor) return;
    window.__apiMonitor = true;

    var ENDPOINT = '/monitor/client';
    var origFetch = window.fetch ? window.fetch.bind(window) : null;
    var queue = [];
    var lastAction = null;
    var recent = {};          // dedupe key -> time
    var sentThisMinute = 0;
    setInterval(function () { sentThisMinute = 0; }, 60000);

    function now() { return (window.performance && performance.now) ? performance.now() : Date.now(); }
    function page() { return location.pathname; }
    function strip(url) {
        try {
            var u = new URL(url, location.href);
            return { full: u.host + u.pathname, external: u.origin !== location.origin, path: u.pathname };
        } catch (e) { return { full: String(url).split('?')[0], external: false, path: String(url) }; }
    }
    function ignored(info) { return !info.external && info.path.indexOf('/monitor') === 0; }
    function cut(s, n) { s = String(s == null ? '' : s); return s.length > n ? s.slice(0, n) : s; }

    function push(ev) {
        var key = ev.type + '|' + (ev.message || '') + '|' + (ev.api || '') + '|' + (ev.status || '');
        var t = Date.now();
        if (ev.type !== 'external' && ev.type !== 'pageload') {
            if (recent[key] && t - recent[key] < 10000) return; // same error repeating
            recent[key] = t;
            ev.action = lastAction;
        }
        if (sentThisMinute++ > 60) return;
        ev.page = page();
        queue.push(ev);
        if (queue.length >= 20) flush();
    }

    function flush(final) {
        if (!queue.length || !origFetch) return;
        var events = queue.splice(0, 25);
        var token = document.querySelector('meta[name="csrf-token"]');
        try {
            origFetch(ENDPOINT, {
                method: 'POST',
                keepalive: !!final,
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                           'X-CSRF-TOKEN': token ? token.content : '', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ events: events })
            }).catch(function () {});
        } catch (e) {}
    }
    setInterval(flush, 3000);
    window.addEventListener('pagehide', function () { flush(true); });

    // ── Last user action ────────────────────────────────────────────────
    document.addEventListener('click', function (e) {
        try {
            var el = e.target && e.target.closest ? e.target.closest('a,button,[role=button],input[type=submit],input[type=button],.nav-link,select') : null;
            if (!el) return;
            var label = (el.getAttribute('aria-label') || el.getAttribute('title') || el.innerText || el.value || '').replace(/\s+/g, ' ').trim();
            var id = el.id ? '#' + el.id : (el.classList && el.classList[0] ? '.' + el.classList[0] : '');
            var href = el.tagName === 'A' && el.getAttribute('href') ? ' → ' + String(el.getAttribute('href')).split('?')[0] : '';
            lastAction = cut('Click ' + el.tagName.toLowerCase() + id + (label ? ' "' + cut(label, 60) + '"' : '') + href, 250);
        } catch (err) {}
    }, true);

    // ── JS errors ───────────────────────────────────────────────────────
    window.addEventListener('error', function (e) {
        if (e && e.target && e.target !== window && (e.target.src || e.target.href)) {
            // failed <script>/<img>/<link> load
            var src = strip(e.target.src || e.target.href);
            push({ type: 'network', message: 'Failed to load ' + e.target.tagName.toLowerCase(), api: src.full });
            return;
        }
        var where = e.filename ? ' @ ' + strip(e.filename).path + ':' + (e.lineno || 0) : '';
        push({ type: 'js', message: cut((e.message || 'Script error') + where, 480) });
    }, true);

    window.addEventListener('unhandledrejection', function (e) {
        var r = e.reason;
        push({ type: 'promise', message: cut(r && r.message ? r.message : String(r), 480) });
    });

    // ── Call tracking ───────────────────────────────────────────────────
    function done(method, url, status, ms, errMsg, timeout) {
        var info = strip(url);
        if (ignored(info)) return;
        // Primary NMS doesn't have every warehouse; a 404 there means "read the fallback NMS", not an error.
        if (status === 404 && /^cwcnms\.in(:\d+)?\/api\/nms\/v1\/warehouses\/[^\/]+$/i.test(info.full)) return;
        if (info.external) {
            push({ type: 'external', method: method, api: info.full, status: status, ms: Math.round(ms), message: errMsg, timeout: !!timeout });
        }
        if (!status || status >= 400) {
            push({ type: 'network', api: info.full, status: status || 0, ms: Math.round(ms),
                   message: errMsg || ('HTTP ' + status + ' on ' + method + ' ' + (info.external ? info.full : info.path)) });
        }
    }

    if (origFetch) {
        window.fetch = function (input, init) {
            var url = typeof input === 'string' ? input : (input && input.url) || String(input);
            var method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();
            var t0 = now();
            return origFetch(input, init).then(function (res) {
                try { done(method, url, res.status, now() - t0); } catch (e) {}
                return res;
            }, function (err) {
                try {
                    var timeout = err && (err.name === 'TimeoutError' || err.name === 'AbortError');
                    done(method, url, 0, now() - t0, (timeout ? 'Timeout / aborted: ' : 'Network error: ') + (err && err.message ? err.message : err), timeout);
                } catch (e) {}
                throw err;
            });
        };
    }

    if (window.XMLHttpRequest) {
        var open = XMLHttpRequest.prototype.open;
        var send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) {
            try { this.__am = { method: String(method || 'GET').toUpperCase(), url: url }; } catch (e) {}
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.send = function () {
            var xhr = this, meta = xhr.__am, t0 = now(), timedOut = false;
            if (meta) {
                try {
                    xhr.addEventListener('timeout', function () { timedOut = true; });
                    xhr.addEventListener('loadend', function () {
                        try {
                            done(meta.method, meta.url, xhr.status, now() - t0,
                                 xhr.status ? null : (timedOut ? 'Timeout' : 'Network error / aborted'), timedOut);
                        } catch (e) {}
                    });
                } catch (e) {}
            }
            return send.apply(this, arguments);
        };
    }

    // ── Page load time ──────────────────────────────────────────────────
    window.addEventListener('load', function () {
        setTimeout(function () {
            try {
                var nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
                var ms = nav ? nav.loadEventEnd || nav.duration : (performance.timing.loadEventEnd - performance.timing.navigationStart);
                if (ms > 0) push({ type: 'pageload', ms: Math.round(ms) });
            } catch (e) {}
        }, 0);
    });
})();

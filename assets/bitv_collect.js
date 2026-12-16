/* BITV-Test: sammelt das Ergebnis von Sa11y auf der Seite ein und schickt es an das Backend (nur für angemeldete Benutzer). */
(function () {
    var script = document.currentScript, token = script ? script.getAttribute('data-token') : '', timer = null;
    if (!token) { return; }
    // Sammellauf (?bitv_run=1): Die Developer-Prüfungen von Sa11y (Labels, Buttons, IDs, tabindex, Zoom) für diesen Lauf einschalten
    // und den vorherigen Zustand danach wiederherstellen, damit die eigene Einstellung der Redakteure erhalten bleibt.
    var devSet = false, devPrev = null;
    if (window.__bitvDevSet) {
        // bitv_early.js (im head) hat die Einstellung schon vor dem Start von Sa11y gesetzt; hier nur den alten Wert übernehmen
        devPrev = window.__bitvDevPrev === undefined ? null : window.__bitvDevPrev; devSet = true;
    } else if (/[?&]bitv_run=1(&|$)/.test(location.search)) {
        try { devPrev = localStorage.getItem('sa11y-developer'); localStorage.setItem('sa11y-developer', 'On'); devSet = true; } catch (e) { devSet = false; }
    }
    function restoreDev() {
        if (!devSet) { return; }
        devSet = false;
        try { if (devPrev === null) { localStorage.removeItem('sa11y-developer'); } else { localStorage.setItem('sa11y-developer', devPrev); } } catch (e) { /* Speicher nicht verfügbar */ }
    }
    function path(el) {
        var parts = [];
        while (el && el.nodeType === 1 && el !== document.body && parts.length < 5) {
            if (el.id && /^[A-Za-z][\w-]*$/.test(el.id)) { parts.unshift(el.tagName.toLowerCase() + '#' + el.id); break; }
            var cls = (el.getAttribute('class') || '').split(/\s+/).filter(function (c) { return c && !/^sa11y|^rex-/.test(c); })[0];
            parts.unshift(el.tagName.toLowerCase() + (cls ? '.' + cls : ''));
            el = el.parentElement;
        }
        return parts.join(' > ');
    }
    function plain(content) {
        if (content && typeof content === 'object') { return content.nodeType ? (content.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 200) : ''; }
        return ((new DOMParser().parseFromString(String(content || ''), 'text/html').body.textContent) || '').replace(/\s+/g, ' ').trim();
    }
    // Ergebnisse werden nur im Sammellauf (?bitv_run=1) gespeichert; normale Seitenaufrufe von Redakteuren überschreiben nichts
    // (Einstellung „Auch beim normalen Seitenaufruf einsammeln“ setzt data-passive).
    var runMode = /[?&]bitv_run=1(&|$)/.test(location.search), passive = script && script.getAttribute('data-passive') === '1';
    var axeUrl = script ? (script.getAttribute('data-axe') || '') : '';
    var state = { sa11y: false, axe: false, waitOver: false, okAny: false, notified: false };
    function notifyParent(ok) {
        if (window.parent !== window) { window.parent.postMessage({ bitvCollected: !!ok, url: location.origin + location.pathname }, location.origin); }
    }
    // Mit axe kommen zwei Ergebnisse (Sa11y und axe): Die Seite meldet dem Backend erst, wenn beide da sind (Sa11y höchstens 5 Sekunden nach axe)
    function checkDone() {
        if (state.notified || !state.axe || !(state.sa11y || state.waitOver)) { return; }
        state.notified = true; restoreDev(); notifyParent(state.okAny);
    }
    function post(items, source) {
        var body = new URLSearchParams();
        body.set('bitv_collect', '1');
        body.set('_csrf_token', token);
        body.set('url', location.origin + location.pathname);
        body.set('source', source);
        body.set('items', JSON.stringify(items));
        return fetch(location.pathname + location.search, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (j) { return !!j.ok; })
            .catch(function () { return false; });
    }
    function send(detail) {
        if (!runMode && !passive) { return; }
        if (!detail || !detail.results) { return; }
        clearTimeout(timer);
        timer = setTimeout(function () {
            if (!axeUrl) { restoreDev(); }
            var items = detail.results.filter(function (r) { return r.type === 'error' || r.type === 'warning'; }).map(function (r) {
                var snip = r.element ? (r.element.outerHTML || '').replace(/\s+/g, ' ').trim().slice(0, 300) : '';
                return { test: r.test, type: r.type, message: plain(r.content), selector: r.element ? path(r.element) : '', snippet: snip };
            });
            post(items, 'sa11y').then(function (ok) {
                if (!axeUrl) { notifyParent(ok); return; }
                state.sa11y = true; state.okAny = state.okAny || ok; checkDone();
            });
        }, 600);
    }
    // axe-core (Deque): läuft im Browser der prüfenden Person, ohne dass der Server etwas dafür braucht. Kontraste, ARIA, Sichtbarkeit.
    var AXE_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];
    function axeItems(violations) {
        var items = [];
        violations.forEach(function (v) {
            var type = (v.impact === 'critical' || v.impact === 'serious') ? 'error' : 'warning';
            v.nodes.slice(0, 10).forEach(function (n) {
                var sel = typeof n.target[0] === 'string' ? n.target[0] : '', el = null;
                try { el = sel ? document.querySelector(sel) : null; } catch (e) { el = null; }
                var lines = String(n.failureSummary || '').split('\n').map(function (l) { return l.trim(); }).filter(Boolean);
                var detail = lines.length > 1 ? lines[1] : '';
                items.push({ test: 'axe:' + v.id, type: type, message: (v.help || v.id) + (detail ? ' - ' + detail : ''), selector: el ? path(el) : sel, snippet: String(n.html || '').replace(/\s+/g, ' ').trim().slice(0, 300) });
            });
        });
        return items;
    }
    function runAxe() {
        if (!axeUrl || (!runMode && !passive)) { return; }
        var exclude = (script.getAttribute('data-axe-exclude') || '').split(',').map(function (x) { return x.trim(); }).filter(Boolean).concat(['sa11y-control-panel', '#sa11y-container', '#sa11y-lc-config', '[id^="sa11y"]', '#rex-minibar']).map(function (x) { return [x]; });
        function fail() { state.axe = true; state.waitOver = true; checkDone(); }
        var el = document.createElement('script');
        el.src = axeUrl;
        el.onerror = fail;
        el.onload = function () {
            var loc = script.getAttribute('data-axe-locale') || '';
            (loc ? fetch(loc, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).catch(function () { return null; }) : Promise.resolve(null)).then(function (json) {
                try { if (json) { window.axe.configure({ locale: json }); } } catch (e) { /* Sprache bleibt Englisch */ }
                return window.axe.run({ include: [['html']], exclude: exclude }, { runOnly: { type: 'tag', values: AXE_TAGS }, resultTypes: ['violations'] });
            }).then(function (res) {
                return post(axeItems(res.violations || []), 'axe');
            }).then(function (ok) {
                state.axe = true; state.okAny = state.okAny || ok;
                var hasSa11y = typeof window.Sa11y !== 'undefined' || !!document.querySelector('sa11y-control-panel, #sa11y-container, script[src*="sa11y"]');
                if (!hasSa11y) { state.waitOver = true; } else { setTimeout(function () { state.waitOver = true; checkDone(); }, 5000); }
                checkDone();
            }).catch(fail);
        };
        document.head.appendChild(el);
    }
    // Die Seite zuerst zur Ruhe kommen lassen (Skripte, Animationen), dann prüfen
    function startAxe() { setTimeout(runAxe, 1500); }
    if (document.readyState === 'complete') { startAxe(); } else { window.addEventListener('load', startAxe); }
    document.addEventListener('sa11y-check-complete', function (e) { send(e.detail); });
    if (window.sa11yCheckComplete) { send(window.sa11yCheckComplete); }
    // Aus dem BITV-Test geöffnet (?bitv_mark=Selektor&bitv_msg=Text): die Fundstelle im Frontend hervorheben
    function mark() {
        var q = new URLSearchParams(location.search), sel = q.get('bitv_mark');
        if (!sel) { return; }
        var el = null, found = 0, loose = false;
        // Der Server findet die Stelle im Quelltext, im Browser sieht der Aufbau oft anders aus (Skripte fügen Elemente ein): erst genau, dann ohne Positionsangaben, dann mit immer kürzerem Pfad suchen
        function look(sel2) { try { var l = document.querySelectorAll(sel2); return l.length ? l : null; } catch (e) { return null; } }
        // Mit dem HTML-Ausschnitt aus dem Befund lässt sich die Stelle auch finden, wenn Klassen und Aufbau im Browser anders sind
        var exact = look(sel); if (exact) { el = exact[0]; found = exact.length; }
        var snip = q.get('bitv_snip');
        function norm(h) { return String(h).replace(/<!--[\s\S]*?-->/g, '').replace(/\s+/g, ' ').trim(); }
        try {
            if (snip && !el) {
                var tag = (snip.match(/^\s*<([a-z0-9-]+)/i) || [])[1], want = norm(snip);
                if (tag) {
                    var cand = document.getElementsByTagName(tag);
                    for (var c = 0; c < cand.length; c++) { if (norm(cand[c].outerHTML) === want) { el = cand[c]; found = 1; loose = true; break; } }
                }
            }
        } catch (e) { el = null; }
        var variants = [sel, sel.replace(/:nth-(of-type|child)\(\d+\)/g, '')];
        for (var v = 0; v < variants.length && !el; v++) {
            var segs = variants[v].split(/\s*>\s*/);
            for (var i = 0; i < Math.max(1, segs.length - 1) && !el; i++) {
                var list = look(segs.slice(i).join(' > '));
                if (list) { el = list[0]; found = list.length; loose = (v > 0 || i > 0); }
            }
        }
        var bar = document.createElement('div');
        bar.setAttribute('role', 'status');
        bar.style.cssText = 'position:fixed;left:50%;top:12px;transform:translateX(-50%);z-index:2147483647;max-width:90vw;padding:.6rem 1rem;border-radius:4px;background:#1f2933;color:#fff;font:14px/1.4 system-ui,sans-serif;box-shadow:0 2px 10px rgba(0,0,0,.35)';
        var msg = q.get('bitv_msg') || '';
        var rect = el ? el.getBoundingClientRect() : null, target = el, note = '';
        // Leere oder unsichtbare Elemente (z. B. eine Liste ohne Einträge) haben keine Fläche: den nächsten sichtbaren Elternbereich markieren
        if (el && rect.width === 0 && rect.height === 0) {
            var up = el.parentElement;
            while (up && up !== document.body) { var r = up.getBoundingClientRect(); if (r.width > 0 && r.height > 0) { target = up; break; } up = up.parentElement; }
            if (target !== el) { note = ' (Das Element selbst ist leer oder unsichtbar, markiert ist der Bereich darum.)'; } else { target = null; }
        }
        if (!el) { bar.textContent = 'BITV-Test: Die Stelle wurde auf dieser Seite nicht gefunden.'; }
        else if (!target) { bar.textContent = 'BITV-Test: Die Stelle ist gerade nicht sichtbar (z. B. ein geschlossener Dialog). ' + msg; }
        else {
            target.style.outline = '4px solid #e0605c'; target.style.outlineOffset = '4px';
            target.scrollIntoView({ block: 'center', behavior: 'smooth' });
            try { target.animate([{ boxShadow: '0 0 0 0 rgba(224,96,92,.6)' }, { boxShadow: '0 0 0 18px rgba(224,96,92,0)' }], { duration: 1200, iterations: 3 }); } catch (e) { /* ältere Browser: nur der Rahmen */ }
            bar.textContent = 'BITV-Test: ' + msg + note + (loose ? ' (Die Stelle wurde nur ungefähr gefunden' + (found > 1 ? ', ' + found + ' ähnliche Stellen, markiert ist die erste' : '') + '.)' : '');
        }
        var close = document.createElement('button');
        close.type = 'button'; close.textContent = '×'; close.setAttribute('aria-label', 'Hinweis schließen');
        close.style.cssText = 'margin-left:.75rem;background:none;border:0;color:#fff;font-size:18px;cursor:pointer';
        close.onclick = function () { bar.remove(); if (target) { target.style.outline = ''; } };
        bar.appendChild(close); document.body.appendChild(bar);
    }
    if (document.readyState === 'complete') { mark(); } else { window.addEventListener('load', mark); }
})();

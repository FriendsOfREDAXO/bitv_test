/* BITV-Test: Formulare mit data-bitv-autosave speichern Änderungen automatisch (ohne Seitenwechsel). */
(function () {
    function init(form) {
        if (form.getAttribute('data-bitv-init')) { return; }
        form.setAttribute('data-bitv-init', '1');
        var extra = form.getAttribute('data-bitv-autosave') || '', timer = null, busy = false, again = false;
        form.classList.add('is-autosave'); // blendet die Speichern-Knöpfe aus, sie bleiben nur ohne JavaScript
        var note = document.createElement('div');
        note.className = 'bitv-autosave'; note.setAttribute('role', 'status'); note.setAttribute('aria-live', 'polite');
        document.body.appendChild(note);
        function show(text, kind) { note.textContent = text; note.className = 'bitv-autosave is-visible' + (kind ? ' is-' + kind : ''); clearTimeout(note._t); if (kind !== 'busy') { note._t = setTimeout(function () { note.className = 'bitv-autosave'; }, kind === 'error' ? 6000 : 2200); } }
        function refresh(doc) {
            // Prozent-Abzeichen in Menü und Reitern, Stand-Spalte und Vorschau aus der Antwort übernehmen
            var now = document.querySelectorAll('.bitv-badge'), next = doc.querySelectorAll('.bitv-badge');
            if (now.length === next.length) { now.forEach(function (n, i) { n.className = next[i].className; n.textContent = next[i].textContent; }); }
            var prev = document.querySelector('.bitv-decl-preview'), nextPrev = doc.querySelector('.bitv-decl-preview');
            if (prev && nextPrev) { prev.innerHTML = nextPrev.innerHTML; }
            var st = document.querySelectorAll('td.bitv-col-status'), nst = doc.querySelectorAll('td.bitv-col-status');
            if (st.length === nst.length) { st.forEach(function (c, i) { c.innerHTML = nst[i].innerHTML; }); }
            // Medien: Befund je Zeile nachführen (Alt-Text oder „dekorativ“ geändert)
            doc.querySelectorAll('tr[data-file] td.ui-media-befund').forEach(function (nc) {
                var row = nc.closest('tr'), cur = Array.prototype.slice.call(document.querySelectorAll('tr[data-file]')).filter(function (r) { return r.getAttribute('data-file') === row.getAttribute('data-file'); })[0];
                var cc = cur && cur.querySelector('td.ui-media-befund'); if (cc && cc.innerHTML !== nc.innerHTML) { cc.innerHTML = nc.innerHTML; }
            });
            var t = document.querySelector('.rex-section-title small'), nt = doc.querySelector('.rex-section-title small');
            if (t && nt) { t.textContent = nt.textContent; }
        }
        // Antwort im JSON-Format: Abzeichen und Zähler sofort aktualisieren (ohne die Seite neu zu zeichnen)
        function applyJson(j) {
            Object.keys(j.badges || {}).forEach(function (k) {
                document.querySelectorAll('[data-bitv-q="' + k + '"]').forEach(function (el) { el.className = 'bitv-badge ' + j.badges[k].class; el.textContent = j.badges[k].text; });
            });
            var c = document.querySelector('.bitv-count'); if (c) { c.textContent = j.checked + ' von ' + j.total + ' geprüft'; }
        }
        // Statussymbol der Zeile sofort beim Auswählen ändern (ohne auf den Server zu warten)
        var ICONS = { passed: ['fa-solid fa-circle-check', 'bitv-st-ok', 'erfüllt'], mostly_passed: ['fa-solid fa-circle-check', 'bitv-st-ok', 'eher erfüllt'], partially_passed: ['fa-solid fa-circle-half-stroke', 'bitv-st-mid', 'teilweise erfüllt'], mostly_failed: ['fa-solid fa-circle-xmark', 'bitv-st-bad', 'eher nicht erfüllt'], failed: ['fa-solid fa-circle-xmark', 'bitv-st-bad', 'nicht erfüllt'], not_applicable: ['fa-solid fa-circle-minus', 'bitv-st-na', 'nicht anwendbar'], '': ['fa-regular fa-circle', 'bitv-st-open', 'noch nicht geprüft'] };
        form.addEventListener('change', function (ev) {
            var sel = ev.target.closest && ev.target.closest('select[name^="rating["]'); if (!sel) { return; }
            var row = sel.closest('tr, .ui-step'), cell = row && row.querySelector('.bitv-col-status'), i = ICONS[sel.value] || ICONS[''];
            if (cell) { cell.innerHTML = '<i class="rex-icon ' + i[0] + ' ' + i[1] + '" aria-hidden="true"></i><span class="sr-only">' + i[2] + '</span>'; }
        });
        // Nach dem Speichern gelten die gesendeten Werte als neuer Ausgangsstand (Medienliste: *_seen[] enthält den Ausgangswert und verhindert, dass ungeänderte Felder neuere Werte überschreiben)
        function syncSeen(fd) {
            form.querySelectorAll('input[type=hidden][name*="_seen["]').forEach(function (h) {
                var m = h.name.match(/^(\w+)_seen\[(.*)\]$/); if (!m) { return; }
                var v = fd.get(m[1] + '[' + m[2] + ']');
                h.value = m[1] === 'deco' ? (v ? '1' : '') : (v === null ? h.value : String(v).trim());
            });
        }
        function save() {
            if (busy) { again = true; return; }
            busy = true; show('Speichert …', 'busy');
            var fd = new FormData(form), asJson = form.hasAttribute('data-bitv-json');
            if (extra.indexOf('=') > 0) { fd.set(extra.split('=')[0], extra.split('=').slice(1).join('=')); }
            if (asJson) { fd.set('bitv_ajax', '1'); }
            fetch(form.getAttribute('action') || location.href, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) { throw new Error('http ' + r.status); } return asJson ? r.json() : r.text(); })
                .then(function (html) {
                    if (asJson) {
                        if (!html.ok) { show('Nicht gespeichert: ' + String(html.error || '').slice(0, 140), 'error'); return; }
                        syncSeen(fd); applyJson(html); show('Gespeichert', 'ok'); return;
                    }
                    var doc = new DOMParser().parseFromString(html, 'text/html'), err = doc.querySelector('.rex-alert[data-variant="danger"], .alert-danger');
                    if (err) { show('Nicht gespeichert: ' + err.textContent.trim().slice(0, 140), 'error'); return; }
                    syncSeen(fd); refresh(doc); show('Gespeichert', 'ok');
                })
                .catch(function (e) { show('Ihre Änderung wurde nicht gespeichert (' + (e && e.message ? e.message : 'keine Verbindung zum Server') + '). Bitte laden Sie die Seite neu und versuchen Sie es noch einmal. Hilft das nicht, melden Sie es dem Administrator.', 'error'); })
                .finally(function () { busy = false; if (again) { again = false; save(); } });
        }
        function queue(delay) { clearTimeout(timer); timer = setTimeout(function () { timer = null; save(); }, delay); }
        form.addEventListener('change', function (ev) { if (ev.target.closest('[data-bitv-noauto]')) { return; } queue(300); });
        form.addEventListener('input', function (ev) { if (ev.target.matches('textarea, input[type=text], input[type=search], input[type=email], input[type=number], input[type=url]')) { queue(1200); } });
        // Die Speichern-Knöpfe bleiben als Ausweichlösung; ein Klick speichert sofort ohne Neuladen
        form.addEventListener('submit', function (ev) { if (ev.submitter && ev.submitter.value === 'suggest') { return; } ev.preventDefault(); clearTimeout(timer); timer = null; save(); });
        // Beim Verlassen noch nicht gesendete Änderungen sofort abschicken (ohne Rückfrage)
        window.addEventListener('pagehide', function () { if (timer) { clearTimeout(timer); timer = null; var fd = new FormData(form); if (extra.indexOf('=') > 0) { fd.set(extra.split('=')[0], extra.split('=').slice(1).join('=')); } fetch(form.getAttribute('action') || location.href, { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }); } });
    }
    // Das Skript steht im <head>: erst starten, wenn die Formulare da sind
    function start() { document.querySelectorAll('form[data-bitv-autosave]').forEach(init); }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
    // Nachgeladene Inhalte meldet REDAXO mit „rex:ready“: auch dort die Formulare starten
    document.addEventListener('rex:ready', start);
})();

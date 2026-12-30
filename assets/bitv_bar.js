/* BITV-Test: Listenleiste – Auswahlfelder und Häkchen mit data-bitv-nav öffnen die Adresse der gewählten Option. */
(function () {
    // „Drucken / als PDF“ (ohne Inline-Handler, wegen der Content-Security-Policy)
    document.addEventListener('click', function (ev) {
        if (ev.target.closest && ev.target.closest('[data-bitv-print]')) { ev.preventDefault(); window.print(); }
    });
    document.addEventListener('change', function (ev) {
        var t = ev.target;
        if (!t || !t.closest || !t.closest('.ui-listbar')) { return; }
        if (t.tagName === 'SELECT' && t.hasAttribute('data-bitv-nav')) {
            var o = t.options[t.selectedIndex];
            if (o && o.value) { window.location.href = o.value; }
        } else if (t.type === 'checkbox' && t.hasAttribute('data-bitv-href')) {
            window.location.href = t.getAttribute('data-bitv-href');
        }
    });
})();

/* BITV-Test: Im Sammellauf (?bitv_run=1) die Developer-Prüfungen von Sa11y einschalten, BEVOR Sa11y seine Einstellungen liest.
   Das Skript steht deshalb im <head>; bitv_collect.js (am Ende von body) stellt den vorherigen Zustand wieder her. */
(function () {
    if (!/[?&]bitv_run=1(&|$)/.test(location.search)) { return; }
    try {
        window.__bitvDevPrev = localStorage.getItem('sa11y-developer');
        localStorage.setItem('sa11y-developer', 'On');
        window.__bitvDevSet = true;
    } catch (e) { window.__bitvDevSet = false; }
}());

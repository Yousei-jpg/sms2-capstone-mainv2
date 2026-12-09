/* SMS 2 - Conflict Checker (P15): one conflict. Apply fix turns on once a fix is chosen,
 * and the chosen row is marked. Saving is done by the shared form code in scheduling.js
 * (data-sched-preview with the sample, data-sched-post with the database). */
(function () {
    'use strict';
    var form = document.querySelector('[data-fix-form]');
    if (!form) { return; }
    var apply = form.querySelector('[data-fix-apply]');
    var radios = form.querySelectorAll('input[name="fix"]');
    function sync() {
        var any = false;
        radios.forEach(function (r) {
            var row = r.closest('tr');
            if (row) { row.classList.toggle('is-chosen', r.checked); }
            if (r.checked) { any = true; }
        });
        if (apply) { apply.disabled = !any; }
    }
    form.addEventListener('change', function (ev) {
        if (ev.target.name === 'fix') { sync(); }
    });
    // A click anywhere on the row chooses its fix.
    form.querySelectorAll('#schedFixes tbody tr').forEach(function (row) {
        var radio = row.querySelector('input[name="fix"]');
        if (!radio) { return; }
        row.addEventListener('click', function (ev) {
            if (ev.target.closest('label, a, input')) { return; }
            radio.checked = true;
            sync();
        });
    });
    sync();   // a page kept by the browser may come back with a fix chosen
})();

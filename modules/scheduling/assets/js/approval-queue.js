/*
 * SMS 2 - Approval Queue: item details, sort, selection, Return modal. With the sample data the
 * buttons show a "Preview only" toast; with the database Approve selected and Return post
 * (scheduling.js checks the fields and asks the confirm first).
 */
(function () {
    'use strict';
    var table = document.getElementById('schedQueue');
    if (!table) { return; }
    var toast = window.schedToast || function () {};
    var tbody = table.querySelector('tbody');

    // Show an item's details.
    function show(key) {
        document.querySelectorAll('[data-item-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-item-panel') !== key; });
        tbody.querySelectorAll('tr[data-item]').forEach(function (tr) { tr.classList.toggle('is-selected', tr.getAttribute('data-item') === key); });
    }
    tbody.querySelectorAll('tr[data-item]').forEach(function (tr) {
        tr.addEventListener('click', function (ev) {
            if (ev.target.closest('input, a, button, label')) { return; }
            show(tr.getAttribute('data-item'));
        });
        tr.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); show(tr.getAttribute('data-item')); }
        });
    });

    // Sort by submitted time.
    var sort = document.querySelector('[data-queue-sort]');
    if (sort) {
        sort.addEventListener('change', function () {
            var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr[data-item]'));
            var dir = sort.value === 'desc' ? -1 : 1;
            rows.sort(function (a, b) { return dir * a.getAttribute('data-sort').localeCompare(b.getAttribute('data-sort')); });
            var empty = tbody.querySelector('tr.sched-empty');
            rows.forEach(function (r) { tbody.insertBefore(r, empty); });
        });
    }

    // Approve selected.
    var picks = tbody.querySelectorAll('[data-pick]');
    var count = document.querySelector('[data-selected-count]');
    var approveSel = document.querySelector('[data-approve-selected]');
    var refresh = function () {
        var n = Array.prototype.filter.call(picks, function (c) { return c.checked && !c.closest('tr').hidden; }).length;
        if (count) { count.textContent = n + ' selected'; }
        if (approveSel) { approveSel.disabled = n === 0; }
    };
    picks.forEach(function (c) { c.addEventListener('change', refresh); });
    document.querySelectorAll('[data-filter-chip]').forEach(function (chip) { chip.addEventListener('click', function () { setTimeout(refresh, 0); }); });
    var approveForm = document.getElementById('schedApproveSelForm');
    if (approveSel) {
        approveSel.addEventListener('click', function () {
            if (approveForm) {
                approveForm.querySelectorAll('input[name="items[]"]').forEach(function (i) { i.remove(); });
                Array.prototype.forEach.call(picks, function (c) {
                    if (!c.checked || c.closest('tr').hidden) { return; }
                    var i = document.createElement('input');
                    i.type = 'hidden';
                    i.name = 'items[]';
                    i.value = c.getAttribute('data-pick');
                    approveForm.appendChild(i);
                });
                if (approveForm.requestSubmit) { approveForm.requestSubmit(); } else { approveForm.submit(); }
                return;
            }
            var names = Array.prototype.filter.call(picks, function (c) { return c.checked && !c.closest('tr').hidden; })
                .map(function (c) { return c.closest('tr').querySelector('[data-item-title]').textContent; });
            toast('Preview only: ' + names.join(', ') + ' ' + (names.length === 1 ? 'is' : 'are') + ' not approved yet. Each encoder will be notified when it is.');
        });
    }

    // Return to Staff.
    var dataEl = document.getElementById('schedReturnData');
    var modal = document.getElementById('schedReturnModal');
    if (!dataEl || !modal) { return; }
    var info = {};
    try { info = JSON.parse(dataEl.textContent); } catch (e) { info = {}; }
    var form = modal.querySelector('[data-return-form]');
    document.querySelectorAll('[data-return]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var key = btn.getAttribute('data-return');
            var d = info[key];
            if (!d) { return; }
            form.item.value = key;
            form.comment.value = '';
            form.return_reason.value = '';
            modal.querySelector('[data-r-title]').textContent = d.title;
            modal.querySelector('[data-r-encoder]').textContent = d.encoder;
            modal.querySelector('[data-r-first]').textContent = d.first;
            modal.querySelectorAll('[data-r-what]').forEach(function (el) { el.textContent = d.what; });
            window.bootstrap.Modal.getOrCreateInstance(modal).show();
        });
    });
    form.addEventListener('submit', function (ev) {
        if (form.hasAttribute('data-sched-post')) { return; }   // database: it posts
        ev.preventDefault();
        if (!form.checkValidity()) { form.reportValidity(); return; }
        var d = info[form.item.value] || {};
        window.bootstrap.Modal.getOrCreateInstance(modal).hide();
        toast('Preview only: ' + (d.title || 'the item') + ' is not returned yet. ' + (d.encoder || 'Staff') + ' will get the comment' + (form.email.checked ? ' in the app and by email.' : ' in the app.'));
    });
})();

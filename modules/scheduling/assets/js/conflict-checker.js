/* SMS 2 - Conflict Checker: Resolve and Accept modals. With the sample data they are
 * previews; with the database (forms marked data-sched-post) they post. */
(function () {
    'use strict';
    var el = document.getElementById('schedConflictData');
    if (!el) { return; }
    var data;
    try { data = JSON.parse(el.textContent); } catch (e) { return; }
    var toast = window.schedToast || function () {};
    var esc = function (s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
    };
    var icon = function (n) { return '<i class="ti ti-' + n + '" aria-hidden="true"></i>'; };

    var resolveEl = document.getElementById('schedResolveModal');
    var acceptEl = document.getElementById('schedAcceptModal');
    var resolveForm = resolveEl.querySelector('[data-resolve-form]');
    var acceptForm = acceptEl.querySelector('[data-accept-form]');
    var currentId = null;

    function openResolve(c) {
        resolveEl.querySelector('[data-m-title]').textContent = c.title;
        // summary is built on the server from escaped values with <b> only.
        resolveEl.querySelector('[data-m-summary]').innerHTML = c.summary;
        resolveEl.querySelector('[data-m-cards]').innerHTML = c.cards.map(function (k, i) {
            return (i === 1 ? '<span class="sched-pair-arrow" aria-label="clashes with">' + icon('arrows-left-right') + '</span>' : '') +
                '<div class="sched-pair-card"><div class="d-flex align-items-center gap-2 mb-1"><strong>' + esc(k.section) + '</strong>' +
                '<span class="badge-sms badge-sms--' + ({ Draft: 'muted', Submitted: 'info', Returned: 'warning', Approved: 'success' }[k.status] || 'muted') + '">' + esc(k.status) + '</span></div>' +
                '<div>' + esc(k.subject) + '</div><div class="small text-muted">' + esc(k.when) + ' · ' + esc(k.teacher) + '</div></div>';
        }).join('');
        var fixes = resolveEl.querySelector('[data-m-fixes]');
        if (c.fixes.length) {
            fixes.innerHTML = c.fixes.map(function (f, i) {
                var tag = f.result === 'ok'
                    ? '<span class="badge-sms badge-sms--success">No conflict</span>'
                    : '<span class="badge-sms badge-sms--warning">Over unit limit</span>';
                return '<label class="sched-fix"><input class="form-check-input" type="radio" name="fix" value="' + esc(f.key || i) + '" required>' +
                    '<span class="flex-grow-1">' + f.label + '</span>' + tag + '</label>';
            }).join('');
        } else {
            fixes.innerHTML = '<p class="small text-muted mb-0">No automatic fix found. Open the row and change the teacher, time or room.</p>';
        }
        var links = [];
        if (c.openUrl) { links.push('<a class="btn btn-light btn-sm" href="' + esc(c.openUrl) + '">' + icon('external-link') + ' Open in Section Assignment Tool</a>'); }
        if (c.teacherUrl) { links.push('<a class="btn btn-light btn-sm" href="' + esc(c.teacherUrl) + '">' + icon('user-cog') + ' Change teacher</a>'); }
        resolveEl.querySelector('[data-m-links]').innerHTML = links.join('');
        resolveEl.querySelector('[data-m-apply]').disabled = true;
        resolveForm.conflict_id.value = currentId;
        window.bootstrap.Modal.getOrCreateInstance(resolveEl).show();
    }

    function openAccept(c) {
        acceptEl.querySelector('[data-a-title]').textContent = c.title;
        acceptEl.querySelector('[data-a-summary]').innerHTML = c.summary;
        var staff = acceptEl.querySelector('[data-a-staff]');
        staff.hidden = !c.staffReason;
        staff.textContent = c.staffReason ? 'Staff reason: “' + c.staffReason + '”' : '';
        acceptForm.reason.value = '';
        acceptForm.conflict_id.value = currentId;
        window.bootstrap.Modal.getOrCreateInstance(acceptEl).show();
    }

    document.querySelectorAll('[data-conflict-open]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            currentId = btn.getAttribute('data-conflict-open');
            var c = data[currentId];
            if (!c) { return; }
            if (c.severity === 'hard') { openResolve(c); } else { openAccept(c); }
        });
    });

    resolveForm.addEventListener('change', function (ev) {
        if (ev.target.name === 'fix') { resolveEl.querySelector('[data-m-apply]').disabled = false; }
    });
    resolveForm.addEventListener('submit', function (ev) {
        if (resolveForm.hasAttribute('data-sched-post')) { return; }   // database: it posts
        ev.preventDefault();
        if (!resolveForm.checkValidity()) { resolveForm.reportValidity(); return; }
        var c = data[currentId];
        window.bootstrap.Modal.getOrCreateInstance(resolveEl).hide();
        toast('Preview only: the fix is not applied yet. When saved, ' + (c.encoders.join(' and ') || 'the encoder') + ' will be notified that the row was edited.');
    });
    acceptForm.addEventListener('submit', function (ev) {
        if (acceptForm.hasAttribute('data-sched-post')) { return; }   // database: it posts
        ev.preventDefault();
        if (!acceptForm.checkValidity()) { acceptForm.reportValidity(); return; }
        window.bootstrap.Modal.getOrCreateInstance(acceptEl).hide();
        toast('Preview only: the warning is not accepted yet.');
    });
})();

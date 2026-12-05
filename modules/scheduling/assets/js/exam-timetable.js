/* SMS 2 - Exam Timetable Generator (front-end phase).
 * Edit Slot re-checks the moved exam against every other exam: no section,
 * room or proctor twice in a slot, room big enough and open, at most N exams
 * per section a day. Saving is a preview: nothing is stored yet. */
(function () {
    'use strict';

    // Exam dates follow the chosen exam period.
    var period = document.querySelector('[data-exam-period]');
    var datesOut = document.querySelector('[data-exam-dates]');
    if (period && datesOut) {
        period.addEventListener('change', function () {
            datesOut.textContent = period.options[period.selectedIndex].getAttribute('data-dates') || '';
        });
    }

    var el = document.getElementById('schedExamData');
    var modalEl = document.getElementById('schedExamEditModal');
    if (!el || !modalEl || !window.bootstrap) { return; }
    var data;
    try { data = JSON.parse(el.textContent); } catch (e) { return; }
    var toast = window.schedToast || function () {};
    var form = modalEl.querySelector('[data-exam-edit-form]');
    var dateSel = form.querySelector('#xeDate');
    var slotSel = form.querySelector('#xeSlot');
    var body = form.querySelector('[data-x-sittings]');
    var list = form.querySelector('[data-x-check]');
    var save = form.querySelector('[data-x-save]');
    var current = null;

    var esc = function (s) {
        return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
    };
    var byId = {}; data.exams.forEach(function (x) { byId[x.id] = x; });
    var roomBy = {}; data.rooms.forEach(function (r) { roomBy[r.code] = r; });
    var nameOf = {}; data.teachers.forEach(function (t) { nameOf[t.id] = t.name; });
    var dateLabel = {}; data.dates.forEach(function (d) { dateLabel[d[0]] = d[1]; });
    var icon = function (n) { return '<i class="ti ti-' + n + '" aria-hidden="true"></i>'; };

    data.dates.forEach(function (d) { dateSel.add(new Option(d[1], d[0])); });
    data.slots.forEach(function (label, i) { slotSel.add(new Option(label, String(i))); });

    function options(items, value) {
        return items.map(function (it) {
            return '<option value="' + esc(it[0]) + '"' + (String(it[0]) === String(value) ? ' selected' : '') + '>' + esc(it[1]) + '</option>';
        }).join('');
    }

    function open(id) {
        current = byId[id];
        if (!current) { return; }
        form.querySelector('[data-x-title]').textContent = current.subject + ' ' + current.name;
        dateSel.value = current.date;
        slotSel.value = String(current.slot);
        var roomItems = data.rooms.map(function (r) { return [r.code, r.code + ' · ' + r.capacity + ' seats']; });
        var teacherItems = data.teachers.map(function (t) { return [t.id, t.name]; });
        body.innerHTML = current.sittings.map(function (s, i) {
            return '<tr><td class="sched-code">' + esc(s.section) + ' <small class="text-muted d-block">' + s.students + ' students</small></td>'
                + '<td><select class="form-select form-select-sm" data-x-room="' + i + '" aria-label="Room for ' + esc(s.section) + '">' + options(roomItems, s.room) + '</select></td>'
                + '<td><select class="form-select form-select-sm" data-x-proctor="' + i + '" aria-label="Proctor for ' + esc(s.section) + '">' + options(teacherItems, s.proctor) + '</select></td></tr>';
        }).join('');
        check();
        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    function check() {
        var date = dateSel.value, slot = parseInt(slotSel.value, 10);
        var lines = [];
        var others = data.exams.filter(function (x) { return x.id !== current.id; });
        var same = others.filter(function (x) { return x.date === date && x.slot === slot; });
        var seenRoom = {}, seenProctor = {};
        current.sittings.forEach(function (s, i) {
            var room = body.querySelector('[data-x-room="' + i + '"]').value;
            var proctor = parseInt(body.querySelector('[data-x-proctor="' + i + '"]').value, 10);
            same.forEach(function (x) {
                x.sittings.forEach(function (o) {
                    if (o.section === s.section) { lines.push(s.section + ' already sits ' + x.subject + ' then'); }
                    if (o.room === room) { lines.push(room + ' is used by ' + o.section + ' (' + x.subject + ') then'); }
                    if (o.proctor === proctor) { lines.push(nameOf[proctor] + ' already proctors ' + x.subject + ' then'); }
                });
            });
            var perDay = others.filter(function (x) {
                return x.date === date && x.sittings.some(function (o) { return o.section === s.section; });
            }).length + 1;
            if (perDay > data.maxPerDay) { lines.push(s.section + ' would have ' + perDay + ' exams on ' + dateLabel[date] + ' (max ' + data.maxPerDay + ')'); }
            var r = roomBy[room];
            if (r && r.capacity < s.students) { lines.push(room + ' has ' + r.capacity + ' seats for ' + s.students + ' students'); }
            if (r && r.status !== 'available' && !(r.status === 'under_repair' && r.until && date > r.until)) { lines.push(room + ' is closed on ' + dateLabel[date]); }
            if (seenRoom[room]) { lines.push(room + ' is chosen for two sections'); }
            if (seenProctor[proctor]) { lines.push(nameOf[proctor] + ' is chosen for two sections'); }
            seenRoom[room] = true;
            seenProctor[proctor] = true;
        });
        lines = lines.filter(function (l, i) { return lines.indexOf(l) === i; });
        list.innerHTML = lines.length
            ? lines.map(function (l) { return '<li class="is-hard">' + icon('circle-x') + '<span class="sched-lc-label">Clash</span><span>' + esc(l) + '</span></li>'; }).join('')
            : '<li class="is-ok">' + icon('circle-check') + '<span class="sched-lc-label">No clash</span><span>Every section, room and proctor is free at that time.</span></li>';
        save.disabled = lines.length > 0;
    }

    document.querySelectorAll('[data-edit-exam]').forEach(function (btn) {
        btn.addEventListener('click', function () { open(parseInt(btn.getAttribute('data-edit-exam'), 10)); });
    });
    form.addEventListener('change', function () { if (current) { check(); } });
    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        check();
        if (save.disabled) { return; }
        toast('Preview only: the slot is not saved yet. Moved proctors are notified when the exams are published.');
        window.bootstrap.Modal.getOrCreateInstance(modalEl).hide();
    });
}());

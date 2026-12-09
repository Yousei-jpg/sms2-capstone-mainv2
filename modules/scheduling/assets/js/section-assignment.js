/* SMS 2 - Section Assignment Tool.
 * The live conflict check runs here on the rows the page prints. With the sample
 * data the forms are previews; with the database (forms marked data-sched-post) they
 * post, and the server runs the same check again with the version locked
 * (schedCheckCandidate() in includes/conflict-check.php: keep the two the same).
 * With the database the Edit Assignment check also asks the server (live-check.php,
 * schedLiveRowCheck()): its lines, on the schedule as saved now, replace the page's own. */
(function () {
    'use strict';

    var read = function (id) {
        var el = document.getElementById(id);
        if (!el) { return null; }
        try { return JSON.parse(el.textContent); } catch (e) { return null; }
    };
    var section = read('schedSectionData');
    var live = read('schedLiveData');
    if (!section || !live) { return; }

    var toast = window.schedToast || function () {};
    var mode = (document.querySelector('[data-sched-mode]') || {}).getAttribute ? document.querySelector('[data-sched-mode]').getAttribute('data-sched-mode') : 'staff';
    var DAY_SHORT = { 1: 'Mon', 2: 'Tue', 3: 'Wed', 4: 'Thu', 5: 'Fri', 6: 'Sat', 7: 'Sun' };
    var DAY_NAME = { 1: 'Monday', 2: 'Tuesday', 3: 'Wednesday', 4: 'Thursday', 5: 'Friday', 6: 'Saturday', 7: 'Sunday' };

    // ------------------------------------------------------------ lookups
    var byCode = {};
    section.subjects.forEach(function (s) { byCode[s.code] = s; });
    var teacherById = {};
    live.teachers.forEach(function (t) { teacherById[t.id] = t; });
    var blockByLabel = {};
    live.blocks.forEach(function (b) { blockByLabel[b.label] = b; });
    var roomByCode = {};
    live.rooms.forEach(function (r) { roomByCode[r.code] = r; });

    var esc = function (s) {
        return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
    };
    var mins = function (hm) { var p = hm.split(':'); return parseInt(p[0], 10) * 60 + parseInt(p[1], 10); };
    var fmt = function (hm) {
        var m = mins(hm), h = Math.floor(m / 60), mm = m % 60, ap = h >= 12 ? 'PM' : 'AM', h12 = h % 12 === 0 ? 12 : h % 12;
        return h12 + ':' + (mm < 10 ? '0' : '') + mm + ' ' + ap;
    };
    var range = function (a, b) {
        var x = fmt(a), y = fmt(b);
        if (x.slice(-2) === y.slice(-2)) { x = x.slice(0, -3); }
        return x + ' – ' + y;
    };
    var daysShort = function (days) {
        var d = days.slice().sort().join(',');
        if (d === '1,3,5') { return 'MWF'; }
        if (d === '2,4') { return 'TTh'; }
        return days.map(function (x) { return DAY_SHORT[x]; }).join('/');
    };
    var blockHours = function (b) { return b.days.length * (mins(b.end) - mins(b.start)) / 60; };
    var overlaps = function (a, b) {
        return a.days.some(function (d) { return b.days.indexOf(d) !== -1; }) && mins(a.start) < mins(b.end) && mins(b.start) < mins(a.end);
    };
    var icon = function (name) { return '<i class="ti ti-' + name + '" aria-hidden="true"></i>'; };
    var badge = function (check, short) {
        if (!check) { return '<span class="badge-sms badge-sms--muted">Not scheduled</span>'; }
        if (check.status === 'hard') { return '<span class="sched-check-badge is-hard">' + icon('circle-x') + (short ? 'Hard' : 'Hard conflict') + '</span>'; }
        if (check.status === 'soft') {
            return '<span class="sched-check-badge is-soft">' + icon('alert-triangle') + (check.reason ? (short ? 'Soft · reason' : 'Soft · reason given') : (short ? 'Soft' : 'Soft warning')) + '</span>';
        }
        return '<span class="sched-check-badge is-ok">' + icon('circle-check') + (short ? 'OK' : 'No conflict') + '</span>';
    };

    // ------------------------------------------------------------ the live check
    /** Returns [{label, status: ok|soft|hard|info, text}] for a candidate row. */
    function check(cand, subject, ownRowId, originalTeacherId) {
        var lines = [];
        var t = teacherById[cand.teacher_id];
        var b = blockByLabel[cand.block];
        var room = roomByCode[cand.room];
        var when = daysShort(b.days) + ' ' + range(b.start, b.end);
        var slot = { days: b.days, start: b.start, end: b.end };
        var others = live.bookings.filter(function (x) { return x.id !== ownRowId && overlaps(x, slot); });

        var tClash = others.filter(function (x) { return x.teacher_id === t.id; })[0];
        lines.push(tClash
            ? { label: 'Teacher', status: 'hard', text: t.name + ' already teaches ' + tClash.section + ' (' + tClash.subject + ') at ' + daysShort(tClash.days) + ' ' + range(tClash.start, tClash.end) }
            : { label: 'Teacher', status: 'ok', text: t.name + ' is free at ' + when });

        var rClash = others.filter(function (x) { return x.room === room.code; })[0];
        if (room.status !== 'available') {
            lines.push({ label: 'Room', status: 'hard', text: room.code + ' is under maintenance' });
        } else if (room.capacity < section.max) {
            lines.push({ label: 'Room', status: 'hard', text: room.code + ' has ' + room.capacity + ' seats for ' + section.max + ' students' });
        } else if (rClash) {
            lines.push({ label: 'Room', status: 'hard', text: room.code + ' is used by ' + rClash.section + ' (' + rClash.subject + ') at that time' });
        } else {
            lines.push({ label: 'Room', status: 'ok', text: room.code + ' is free at that time' });
        }

        var sClash = others.filter(function (x) { return x.section === section.code; })[0];
        lines.push(sClash
            ? { label: 'Section', status: 'hard', text: section.code + ' already has ' + sClash.subject + ' at that time' }
            : { label: 'Section', status: 'ok', text: section.code + ' has no other class at that time' });

        var load = t.load + (t.id === originalTeacherId ? 0 : subject.units);
        lines.push(load > t.max
            ? { label: 'Teacher load', status: 'hard', text: load + ' of ' + t.max + ' units after this change — over the limit' }
            : { label: 'Teacher load', status: 'ok', text: load + ' of ' + t.max + ' units after this change' });

        if (!t.availability.length) {
            lines.push({ label: 'Availability', status: 'info', text: t.name + ' has not submitted availability yet' });
        } else {
            var kinds = {};
            b.days.forEach(function (d) {
                for (var m = mins(b.start); m < mins(b.end); m += 15) {
                    var k = 'none';
                    t.availability.forEach(function (slotDef) {
                        if (slotDef[0].indexOf(d) !== -1 && mins(slotDef[1]) <= m && m < mins(slotDef[2])) { k = slotDef[3]; }
                    });
                    kinds[k] = true;
                }
            });
            if (kinds.none || kinds.unavailable) {
                lines.push({ label: 'Availability', status: 'hard', text: 'Outside the teacher\'s submitted availability' });
            } else if (kinds.prefer_not) {
                lines.push({ label: 'Availability', status: 'soft', text: 'Teacher marked this time as \'prefer not\'' });
            } else {
                lines.push({ label: 'Availability', status: 'ok', text: 'Inside the teacher\'s submitted availability' });
            }
        }
        return lines;
    }
    var worst = function (lines) {
        var hard = lines.filter(function (l) { return l.status === 'hard'; })[0];
        if (hard) { return { status: 'hard', message: hard.text }; }
        var soft = lines.filter(function (l) { return l.status === 'soft'; })[0];
        if (soft) { return { status: 'soft', message: soft.text }; }
        return { status: 'ok', message: 'No conflict' };
    };

    // ------------------------------------------------------------ table, chips, submit button
    function ticked(code) {
        var box = document.querySelector('[data-subject-tick="' + code + '"]');
        return !box || box.checked;
    }
    function stats() {
        var s = { subjects: 0, units: 0, filled: 0, clean: 0, soft: 0, hard: 0 };
        section.subjects.forEach(function (sub) {
            if (!ticked(sub.code)) { return; }
            s.subjects++;
            s.units += sub.units;
            if (!sub.row) { return; }
            s.filled++;
            var c = sub.row.check;
            if (c.status === 'hard') { s.hard++; } else if (c.status === 'soft' && !c.reason) { s.soft++; } else { s.clean++; }
        });
        return s;
    }
    function refreshSummary() {
        var s = stats();
        var set = function (sel, v) { var el = document.querySelector(sel); if (el) { el.textContent = v; } };
        set('[data-total-subjects]', s.subjects);
        set('[data-total-units]', s.units);
        set('[data-chip="clean"]', s.clean + ' clean');
        set('[data-chip="soft"]', s.soft + ' soft');
        set('[data-chip="hard"]', s.hard + ' hard');
        var btn = document.querySelector('[data-submit-review]');
        if (btn) {
            btn.disabled = !(s.subjects > 0 && s.filled === s.subjects && s.hard === 0);
            btn.title = btn.disabled ? 'Every subject needs a teacher, room and time, with no hard conflicts' : '';
        }
    }
    function renderRow(sub) {
        var tr = document.querySelector('[data-subject-row="' + sub.code + '"]');
        if (!tr) { return; }
        var r = sub.row;
        var c = r ? r.check : null;
        var b = r ? blockByLabel[r.block] : null;
        var cell = function (name, html) { var td = tr.querySelector('[data-cell="' + name + '"]'); if (td) { td.innerHTML = html; } };
        var dash = '<span class="text-muted">—</span>';
        cell('teacher', r ? esc(teacherById[r.teacher_id].name) : dash);
        cell('room', r ? esc(r.room) : dash);
        cell('days', r ? esc(daysShort(b.days)) : dash);
        cell('time', r ? esc(range(b.start, b.end)) : dash);
        cell('roomtime', r ? esc(r.room) + '<small class="d-block text-muted text-nowrap">' + esc(daysShort(b.days) + ' ' + range(b.start, b.end)) + '</small>' : dash);
        if (mode === 'staff') {
            cell('check', badge(c, false) + (c && c.status !== 'ok' ? '<small class="d-block sched-check-msg is-' + c.status + '">' + esc(c.message) + '</small>' : ''));
        } else {
            cell('check', badge(c, true));
        }
        tr.classList.toggle('sched-row-hard', !!c && c.status === 'hard');
        tr.classList.toggle('sched-row-soft', !!c && c.status === 'soft' && !c.reason);
        var pen = tr.querySelector('[data-edit-subject]');
        if (pen) { pen.innerHTML = icon(r ? 'edit' : 'plus'); pen.setAttribute('aria-label', (r ? 'Edit ' : 'Assign ') + sub.code); }
        var box = document.querySelector('[data-subject-tick="' + sub.code + '"]');
        if (box && section.canEdit) { box.disabled = !!r; }
    }

    document.querySelectorAll('[data-subject-tick]').forEach(function (box) {
        box.addEventListener('change', function () {
            var tr = document.querySelector('[data-subject-row="' + box.getAttribute('data-subject-tick') + '"]');
            if (tr) { tr.hidden = !box.checked; }
            refreshSummary();
        });
    });

    // ------------------------------------------------------------ edit modal
    var modalEl = document.getElementById('schedEditModal');
    var form = modalEl ? modalEl.querySelector('[data-edit-form]') : null;
    var current = null;   // subject being edited
    var list = modalEl ? modalEl.querySelector('[data-live-check]') : null;
    var save = modalEl ? modalEl.querySelector('[data-edit-save]') : null;
    var reasonWrap = modalEl ? modalEl.querySelector('[data-soft-reason-wrap]') : null;
    var iconFor = { ok: 'circle-check', soft: 'alert-triangle', hard: 'circle-x', info: 'info-circle' };
    // Database: the server's answer for the choice srv.key (null while it is asked); shown = what the list shows.
    var askServer = live.checkUrl && window.schedServerCheck ? window.schedServerCheck : null;
    var srv = { key: null, lines: null, seq: 0, timer: 0 };
    var shown = { key: null, status: null };
    var keyOf = function (cand) { return [current.code, cand.teacher_id, cand.block, cand.room].join('|'); };

    function fillSelect(sel, items, value) {
        sel.innerHTML = '';
        var first = document.createElement('option');
        first.value = '';
        first.textContent = 'Choose…';
        sel.appendChild(first);
        items.forEach(function (it) {
            var o = document.createElement('option');
            o.value = it.value;
            o.textContent = it.text;
            sel.appendChild(o);
        });
        sel.value = value == null ? '' : String(value);
    }

    function openEditor(code) {
        current = byCode[code];
        if (!current || !form) { return; }
        var r = current.row;
        modalEl.querySelector('[data-edit-title]').textContent = r ? 'Edit Assignment' : 'Add Assignment';
        modalEl.querySelector('[data-edit-subject-label]').value = current.code + ' · ' + current.name + ' (' + current.units + ' units)';
        modalEl.querySelector('[data-edit-subject-code]').value = current.code;

        var teachers = live.teachers.filter(function (t) { return t.subjects.indexOf(current.code) !== -1; })
            .sort(function (a, b) { return a.name.localeCompare(b.name); });
        fillSelect(form.teacher_id, teachers.map(function (t) {
            return { value: t.id, text: t.name + ' — ' + t.load + '/' + t.max + ' units' };
        }), r ? r.teacher_id : '');

        var isPe = current.kind === 'PE';
        var blocks = live.blocks.filter(function (b) {
            return b.active && Math.abs(blockHours(b) - current.hours) < 0.01 && (b.type === 'pe_nstp') === isPe;
        });
        fillSelect(form.block, blocks.map(function (b) {
            return { value: b.label, text: b.label + ' · ' + b.days.map(function (d) { return DAY_SHORT[d]; }).join(' / ') + ' ' + range(b.start, b.end) };
        }), r ? r.block : '');

        var rooms = live.rooms.filter(function (x) { return x.type === current.roomType && x.status === 'available' && x.capacity >= section.max; });
        if (r && !rooms.some(function (x) { return x.code === r.room; })) {
            var cur = roomByCode[r.room];
            rooms.unshift({ code: cur.code, type: cur.type, capacity: cur.capacity, status: cur.status, note: cur.status !== 'available' ? ' (under maintenance)' : ' (too small)' });
        }
        fillSelect(form.room, rooms.map(function (x) {
            return { value: x.code, text: x.code + ' · ' + x.type + ' · ' + x.capacity + ' seats' + (x.note || '') };
        }), r ? r.room : '');

        form.reason.value = r && r.check && r.check.reason ? r.check.reason : '';
        modalEl.querySelector('[data-block-note]').textContent = current.hours + ' h a week' + (isPe ? ' · PE / NSTP blocks only' : '');
        srv.key = null;   // ask the server again each time the editor opens
        update();
        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    function update() {
        if (!current) { return; }
        var tId = parseInt(form.teacher_id.value, 10);
        var t = teacherById[tId];
        var tNote = modalEl.querySelector('[data-teacher-note]');
        tNote.className = 'form-text ' + (t ? (t.load > t.max ? 'text-danger' : 'text-success') : '');
        tNote.textContent = t ? 'Load ' + t.load + ' / ' + t.max + ' units · ' + t.note : 'Only teachers qualified for ' + current.code + ' are listed.';

        var room = roomByCode[form.room.value];
        modalEl.querySelector('[data-room-note]').textContent = room ? (room.capacity >= section.max ? 'Fits ' + section.max + ' students' : room.capacity + ' seats for ' + section.max + ' students') + ' ·' : 'Rooms of type ' + current.roomType + ' with ' + section.max + '+ seats ·';
        var b = blockByLabel[form.block.value];
        var link = modalEl.querySelector('[data-free-room-link]');
        if (link) {
            if (live.freeRoomUrl) {
                var q = { type: current.roomType, seats: section.max };
                if (b) { q.day = b.days[0]; q.from = b.start; q.to = b.end; }
                link.href = live.freeRoomUrl + '?' + Object.keys(q).map(function (k) { return k + '=' + encodeURIComponent(q[k]); }).join('&');
                link.hidden = false;
            } else {
                link.hidden = true;
            }
        }

        if (!t || !b || !room) {
            list.innerHTML = '<li class="is-info">' + icon('info-circle') + '<span class="sched-lc-label">Waiting</span><span>Choose a teacher, time block and room to run the check.</span></li>';
            save.disabled = true;
            reasonWrap.hidden = true;
            form.reason.required = false;
            changeNote(null);
            srv.key = null;
            srv.seq++;   // an answer still on its way is for another choice
            shown.key = null;
            if (askServer) { window.schedCheckNote(list, ''); }
            return;
        }
        var cand = { teacher_id: tId, block: b.label, room: room.code };
        changeNote(cand);
        var key = keyOf(cand);
        if (askServer && key === srv.key && srv.lines) { show(srv.lines, key); return; }
        // At once: the page's own check; then the server's lines replace it.
        show(check(cand, current, current.row ? current.row.id : null, current.row ? current.row.teacher_id : null), key);
        if (askServer && key !== srv.key) {
            srv.key = key;
            srv.lines = null;
            window.schedCheckNote(list, 'Checking against the schedule as saved now…');
            ask({ check: 'row', section: form.section.value, subject: current.code, teacher_id: tId, block: b.label, room: room.code });
        }
    }

    function show(lines, key) {
        list.innerHTML = lines.map(function (l) {
            return '<li class="is-' + l.status + '">' + icon(iconFor[l.status]) + '<span class="sched-lc-label">' + esc(l.label) + '</span><span>' + esc(l.text) + '</span></li>';
        }).join('');
        var w = worst(lines);
        save.disabled = w.status === 'hard';
        save.title = w.status === 'hard' ? 'Fix the hard conflict first' : '';
        reasonWrap.hidden = w.status !== 'soft';
        form.reason.required = w.status === 'soft';
        shown = { key: key, status: w.status };
    }

    function ask(fields) {
        var seq = ++srv.seq;
        clearTimeout(srv.timer);
        srv.timer = setTimeout(function () {
            askServer(live.checkUrl, fields, function (res) {
                if (seq !== srv.seq) { return; }   // the choice changed meanwhile
                if (res.lines) {
                    srv.lines = res.lines;
                    show(res.lines, srv.key);
                } else {
                    srv.key = null;   // the page's lines stay; the next change asks again
                }
                window.schedCheckNote(list, res.note);
            });
        }, 150);
    }

    function changeNote(cand) {
        var el = modalEl.querySelector('[data-change-note]');
        var r = current.row;
        if (!r || !cand) { el.hidden = true; return; }
        var parts = [];
        if (cand.teacher_id !== r.teacher_id) { parts.push('<s>' + esc(teacherById[r.teacher_id].name) + '</s>'); }
        if (cand.block !== r.block) { var ob = blockByLabel[r.block]; parts.push('<s>' + esc(daysShort(ob.days) + ' ' + range(ob.start, ob.end)) + '</s>'); }
        if (cand.room !== r.room) { parts.push('<s>' + esc(r.room) + '</s>'); }
        if (!parts.length) { el.hidden = true; return; }
        var why = r.check && r.check.status !== 'ok' ? ' — ' + (r.check.status === 'hard' ? 'hard conflict: ' : 'soft warning: ') + esc(r.check.message) : '';
        el.innerHTML = 'Was: ' + parts.join(', ') + why + '.';
        el.hidden = false;
    }

    if (form) {
        ['teacher_id', 'block', 'room'].forEach(function (n) { form[n].addEventListener('change', update); });
        form.addEventListener('submit', function (ev) {
            if (form.hasAttribute('data-sched-post')) {
                // Database: the row is posted (scheduling.js checked the fields); a hard conflict stops it here too
                // (the lines shown, the server's when it has answered for this choice).
                if (ev.defaultPrevented) { return; }
                var cand = { teacher_id: parseInt(form.teacher_id.value, 10), block: form.block.value, room: form.room.value };
                var status = shown.key === keyOf(cand) ? shown.status
                    : worst(check(cand, current, current.row ? current.row.id : null, current.row ? current.row.teacher_id : null)).status;
                if (status === 'hard') { ev.preventDefault(); delete form.dataset.posting; }
                return;
            }
            ev.preventDefault();
            if (!form.checkValidity()) { form.reportValidity(); return; }
            var tId = parseInt(form.teacher_id.value, 10);
            var cand = { teacher_id: tId, block: form.block.value, room: form.room.value };
            var lines = check(cand, current, current.row ? current.row.id : null, current.row ? current.row.teacher_id : null);
            var w = worst(lines);
            if (w.status === 'hard') { return; }
            var id = current.row ? current.row.id : 'new-' + current.code;
            var b = blockByLabel[cand.block];
            var t = teacherById[tId];
            if (current.row && current.row.teacher_id !== tId) {
                var old = teacherById[current.row.teacher_id];
                old.load -= current.units;
                t.load += current.units;
            } else if (!current.row) {
                t.load += current.units;
            }
            current.row = { id: id, teacher_id: tId, room: cand.room, block: cand.block, locked: false,
                check: { status: w.status, message: w.message, reason: w.status === 'soft' ? form.reason.value.trim() : null } };
            live.bookings = live.bookings.filter(function (x) { return x.id !== id; });
            live.bookings.push({ id: id, section: section.code, subject: current.code, teacher_id: tId, room: cand.room, block: cand.block, days: b.days, start: b.start, end: b.end });
            renderRow(current);
            refreshSummary();
            window.bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            toast('Preview only: ' + current.code + ' is changed on this page but not saved.');
        });
    }
    document.querySelectorAll('[data-edit-subject]').forEach(function (btn) {
        btn.addEventListener('click', function () { openEditor(btn.getAttribute('data-edit-subject')); });
    });

    // ------------------------------------------------------------ submit for review (Staff)
    var submitBtn = document.querySelector('[data-submit-review]');
    var submitModal = document.getElementById('schedSubmitModal');
    if (submitBtn && submitModal) {
        var submitForm = submitModal.querySelector('[data-submit-form]');
        submitBtn.addEventListener('click', function () {
            var s = stats();
            submitModal.querySelector('[data-submit-summary]').textContent = s.subjects + ' subjects · ' + s.units + ' units';
            submitModal.querySelector('[data-submit-clean]').textContent = s.clean;
            submitModal.querySelector('[data-submit-soft]').textContent = s.soft;
            submitModal.querySelector('[data-submit-hard]').textContent = s.hard;
            var wrap = submitModal.querySelector('[data-submit-reasons]');
            wrap.innerHTML = '';
            section.subjects.forEach(function (sub) {
                if (!ticked(sub.code) || !sub.row || sub.row.check.status !== 'soft' || sub.row.check.reason) { return; }
                var id = 'reason-' + sub.code;
                wrap.insertAdjacentHTML('beforeend',
                    '<div class="mb-3"><label class="form-label" for="' + id + '">Reason for the soft warning on ' + esc(sub.code) + ' <span class="text-danger">*</span></label>' +
                    '<div class="form-text mt-0 mb-1">' + esc(sub.row.check.message) + '</div>' +
                    '<textarea class="form-control" id="' + id + '" name="reason[' + esc(sub.code) + ']" rows="2" maxlength="300" required></textarea></div>');
            });
            window.bootstrap.Modal.getOrCreateInstance(submitModal).show();
        });
        submitForm.addEventListener('submit', function (ev) {
            if (submitForm.hasAttribute('data-sched-post')) { return; }   // database: it posts
            ev.preventDefault();
            if (!submitForm.checkValidity()) { submitForm.reportValidity(); return; }
            window.bootstrap.Modal.getOrCreateInstance(submitModal).hide();
            toast('Preview only: ' + section.code + ' is not submitted yet. Once saved it goes to the Approval Queue and shows in your Submitted Drafts.');
        });
    }

    // ------------------------------------------------------------ officer: lock, select, row links
    document.querySelectorAll('[data-lock-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var on = btn.getAttribute('aria-pressed') !== 'true';
            btn.setAttribute('aria-pressed', on ? 'true' : 'false');
            btn.classList.toggle('is-locked', on);
            btn.innerHTML = icon(on ? 'lock' : 'lock-open');
            btn.title = on ? 'Locked: click to unlock' : 'Unlocked: click to lock';
            var tr = btn.closest('tr');
            var pen = tr ? tr.querySelector('[data-edit-subject]') : null;
            if (pen) { pen.hidden = on; }
            var code = tr ? tr.getAttribute('data-subject-row') : '';
            if (byCode[code] && byCode[code].row) { byCode[code].row.locked = on; }
            toast('Preview only: ' + code + (on ? ' locked' : ' unlocked') + ' on this page, not saved.');
        });
        // Locked rows can't be edited until unlocked.
        var tr = btn.closest('tr');
        var pen = tr ? tr.querySelector('[data-edit-subject]') : null;
        if (pen && btn.getAttribute('aria-pressed') === 'true') { pen.hidden = true; }
    });
    // Rows that are locked from the server render without a pen; add one that shows after unlocking.
    if (mode === 'officer' && section.canEdit) {
        document.querySelectorAll('[data-lock-toggle][aria-pressed="true"]').forEach(function (btn) {
            var tr = btn.closest('tr');
            var last = tr.lastElementChild;
            if (!last.querySelector('[data-edit-subject]')) {
                var code = tr.getAttribute('data-subject-row');
                last.innerHTML = '<button type="button" class="sched-icon-btn" data-edit-subject="' + esc(code) + '" aria-label="Edit ' + esc(code) + '" title="Edit assignment" hidden>' + icon('edit') + '</button>';
                last.querySelector('button').addEventListener('click', function () { openEditor(code); });
            }
        });
    }

    var selCount = document.querySelector('[data-selected-count]');
    var autoBtn = document.querySelector('[data-auto-assign]');
    var picks = document.querySelectorAll('[data-select-section]');
    var refreshPicks = function () {
        var n = Array.prototype.filter.call(picks, function (c) { return c.checked; }).length;
        if (selCount) { selCount.textContent = n + ' selected'; }
        if (autoBtn) { autoBtn.disabled = n === 0; }
    };
    picks.forEach(function (c) {
        c.addEventListener('change', refreshPicks);
        c.addEventListener('click', function (ev) { ev.stopPropagation(); });
    });
    var autoForm = document.getElementById('schedAutoAssignForm');
    if (autoBtn) {
        autoBtn.addEventListener('click', function () {
            var n = Array.prototype.filter.call(picks, function (c) { return c.checked; }).length;
            if (autoForm) {
                // Database: post the ticked sections (scheduling.js asks the form's confirm first).
                autoForm.querySelectorAll('input[name="sections[]"]').forEach(function (i) { i.remove(); });
                Array.prototype.forEach.call(picks, function (c) {
                    if (!c.checked) { return; }
                    var i = document.createElement('input');
                    i.type = 'hidden';
                    i.name = 'sections[]';
                    i.value = c.getAttribute('data-select-section');
                    autoForm.appendChild(i);
                });
                if (autoForm.requestSubmit) { autoForm.requestSubmit(); } else { autoForm.submit(); }
                return;
            }
            toast('Preview only: the Auto-Assign job for ' + n + ' section' + (n === 1 ? '' : 's') + ' is not started yet. It will run in the background and send a notice when done.');
        });
    }
    document.querySelectorAll('#schedSectionList tbody tr[data-row-filter]').forEach(function (tr) {
        tr.addEventListener('click', function (ev) {
            if (ev.target.closest('a, input, button, label')) { return; }
            var a = tr.querySelector('[data-row-link]');
            if (a) { window.location.href = a.href; }
        });
    });

    refreshSummary();
})();

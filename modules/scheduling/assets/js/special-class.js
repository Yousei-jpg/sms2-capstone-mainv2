/* SMS 2 - Special Class Scheduling.
 * The live check runs here with the same rules as schedSpecialClassCheck()
 * in includes/page-data.php. With the database it also asks the server (live-check.php,
 * schedLiveSpecialCheck()), whose lines, on the schedule as saved now, replace the page's own.
 * With the sample, saving is a preview; with the database the form posts
 * (includes/actions-special.php checks it again). */
(function () {
    'use strict';

    var el = document.getElementById('schedSpecialData');
    var form = document.querySelector('[data-special-form]');
    if (!el || !form) { return; }
    var data;
    try { data = JSON.parse(el.textContent); } catch (e) { return; }
    var toast = window.schedToast || function () {};
    var officer = form.getAttribute('data-mode') === 'officer';

    var DAY_SHORT = { 1: 'Mon', 2: 'Tue', 3: 'Wed', 4: 'Thu', 5: 'Fri', 6: 'Sat', 7: 'Sun' };
    var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    var byId = {}; data.teachers.forEach(function (t) { byId[t.id] = t; });
    var roomBy = {}; data.rooms.forEach(function (r) { roomBy[r.code] = r; });
    var blockBy = {}; data.blocks.forEach(function (b) { blockBy[b.label] = b; });

    var $ = function (sel) { return form.querySelector(sel); };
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
        return days.slice().sort().map(function (x) { return DAY_SHORT[x]; }).join('/');
    };
    // 'Y-m-d' → Date at noon (no time-zone surprises) and helpers.
    var parse = function (ymd) { var p = ymd.split('-'); return new Date(+p[0], +p[1] - 1, +p[2], 12); };
    var isoDay = function (ymd) { var d = parse(ymd).getDay(); return d === 0 ? 7 : d; };
    var dayLabel = function (ymd) { var d = parse(ymd); return DAY_SHORT[isoDay(ymd)] + ' ' + d.getDate() + ' ' + MONTHS[d.getMonth()]; };
    var shortDate = function (ymd) { var d = parse(ymd); return d.getDate() + ' ' + MONTHS[d.getMonth()]; };
    var intersect = function (a, b) { return a.filter(function (x) { return b.indexOf(x) !== -1; }); };
    var icon = function (name) { return '<i class="ti ti-' + name + '" aria-hidden="true"></i>'; };

    function values() {
        var once = $('#scMeets').value === 'once';
        return {
            kind: $('#scKind').value,
            subject: $('#scSubject').value,
            group: $('#scGroup').value,
            students: parseInt($('#scStudents').value, 10) || 0,
            teacher: byId[$('#scTeacher').value] || null,
            room: roomBy[$('#scRoom').value] || null,
            block: blockBy[$('#scBlock').value] || null,
            date: once && $('#scDate').value ? $('#scDate').value : null,
            once: once
        };
    }

    /** Same lines, in the same order, as schedSpecialClassCheck(). */
    function check(v) {
        var lines = [];
        var subject = data.subjects[v.subject];
        if (!v.teacher || !v.block || !v.room || !subject || (v.once && !v.date)) {
            return [{ label: v.once && !v.date ? 'Date' : 'Check', status: 'info',
                text: v.once && !v.date ? 'Choose the date of the class.' : 'Choose a subject, teacher, time block and room to run the check.' }];
        }
        var t = v.teacher, b = v.block, room = v.room, date = v.date;
        var days = date ? [isoDay(date)] : b.days;
        var start = b.start, end = b.end;
        var when = date ? dayLabel(date) + ' ' + range(start, end) : daysShort(days) + ' ' + range(start, end) + ' every week';
        var hits = function (x) {
            return intersect(x.days, days).length > 0 && mins(x.start) < mins(end) && mins(start) < mins(x.end);
        };
        var others = data.bookings.filter(hits);
        data.specials.forEach(function (o) {
            if (o.id === data.ownId || !hits(o)) { return; }
            if (date && o.date && o.date !== date) { return; }
            others.push(o);
        });

        if (date && b.days.indexOf(isoDay(date)) === -1) {
            lines.push({ label: 'Date', status: 'hard', text: dayLabel(date) + ' is not a day of block ' + b.label + ' (' + daysShort(b.days) + ')' });
        } else if (date && (date < data.term.start || date > data.term.end)) {
            lines.push({ label: 'Date', status: 'hard', text: 'Outside the term\'s classes (' + shortDate(data.term.start) + ' – ' + shortDate(data.term.end) + ')' });
        }

        var tClash = others.filter(function (o) { return o.teacher_id === t.id; })[0];
        lines.push(tClash
            ? { label: 'Teacher', status: 'hard', text: t.name + ' already teaches ' + tClash.subject + ' · ' + tClash.section + ' on '
                + daysShort(intersect(tClash.days, days)) + ' ' + range(tClash.start, tClash.end) + ' in ' + tClash.room }
            : { label: 'Teacher', status: 'ok', text: t.name + ' is free ' + when });

        if (t.subjects.indexOf(v.subject) === -1) {
            lines.push({ label: 'Qualification', status: 'hard', text: t.name + ' is not qualified for ' + v.subject });
        }

        var open = room.status === 'available' || (room.status === 'under_repair' && date && room.until && date > room.until);
        var rClash = others.filter(function (o) { return o.room === room.code; })[0];
        if (!open) {
            lines.push({ label: 'Room', status: 'hard', text: room.code + ' is ' + (room.status === 'inactive' ? 'inactive'
                : 'under maintenance' + (room.until ? ' until ' + shortDate(room.until) : '')) });
        } else if (room.type !== subject.roomType) {
            lines.push({ label: 'Room', status: 'hard', text: v.subject + ' needs a ' + subject.roomType.toLowerCase() + ' room; ' + room.code + ' is ' + room.type.toLowerCase() });
        } else if (room.capacity < v.students) {
            lines.push({ label: 'Room', status: 'hard', text: room.code + ' has ' + room.capacity + ' seats for ' + v.students + ' students' });
        } else if (rClash) {
            lines.push({ label: 'Room', status: 'hard', text: room.code + ' is used by ' + rClash.section + ' (' + rClash.subject + ') at that time' });
        } else {
            lines.push({ label: 'Room', status: 'ok', text: room.code + ' is free · ' + room.capacity + ' seats' });
        }

        if (data.sections[v.group] !== undefined) {
            var sClash = others.filter(function (o) { return o.section === v.group; })[0];
            lines.push(sClash
                ? { label: 'Section', status: 'hard', text: v.group + ' already has ' + sClash.subject + ' at that time' }
                : { label: 'Section', status: 'ok', text: v.group + ' has no other class at that time' });
        }

        if (!date) {
            var load = t.load + subject.units;
            lines.push(load > t.max
                ? { label: 'Teacher load', status: 'hard', text: t.load + ' → ' + load + ' of ' + t.max + ' units — over the limit' }
                : { label: 'Teacher load', status: 'ok', text: t.load + ' → ' + load + ' of ' + t.max + ' units' });
        } else {
            lines.push({ label: 'Teacher load', status: 'info', text: 'One meeting · no change to the ' + t.load + ' units' });
        }

        if (date && t.leave.some(function (l) { return date >= l[0] && date <= l[1]; })) {
            lines.push({ label: 'Availability', status: 'hard', text: t.name + ' is on leave that day' });
        }
        var duty = null;
        t.duties.forEach(function (d) {
            if (intersect(d[0], days).length && mins(d[1]) < mins(end) && mins(start) < mins(d[2])) { duty = d[3]; }
        });
        if (duty !== null) {
            lines.push({ label: 'Availability', status: 'hard', text: 'On the teacher\'s ' + duty + ' duty (Faculty Management)' });
        } else if (!t.availability.length) {
            lines.push({ label: 'Availability', status: 'info', text: t.name + ' has not submitted availability yet' });
        } else {
            var kinds = {};
            days.forEach(function (d) {
                for (var m = mins(start); m < mins(end); m += 15) {
                    var k = 'none';
                    t.availability.forEach(function (s) {
                        if (s[0].indexOf(d) !== -1 && mins(s[1]) <= m && m < mins(s[2])) { k = s[3]; }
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

    var list = form.querySelector('[data-live-check]');
    var submitBtn = form.querySelector('[data-submit-btn]');
    var iconFor = { ok: 'circle-check', soft: 'alert-triangle', hard: 'circle-x', info: 'info-circle' };
    var hardNow = false;
    // Database: the server's answer for the choice srv.key (null while it is asked).
    var askServer = data.checkUrl && window.schedServerCheck ? window.schedServerCheck : null;
    var srv = { key: null, lines: null, seq: 0, timer: 0 };

    function render() {
        var v = values();
        // Section → its size; no section → the number typed for the petition list.
        var students = $('#scStudents');
        var note = form.querySelector('[data-students-note]');
        if (data.sections[v.group] !== undefined) {
            students.value = data.sections[v.group];
            students.readOnly = true;
            note.textContent = 'The section\'s size';
        } else {
            students.readOnly = false;
            note.textContent = 'Names go in the attached list';
        }
        form.querySelector('[data-date-wrap]').hidden = !v.once;
        form.querySelector('[data-weeks-wrap]').hidden = v.once;
        $('#scDate').required = v.once;

        var tNote = form.querySelector('[data-teacher-note]');
        if (v.teacher) {
            var subject = data.subjects[v.subject];
            var after = !v.once && subject ? v.teacher.load + subject.units : v.teacher.load;
            tNote.textContent = 'Load ' + v.teacher.load + (after !== v.teacher.load ? ' → ' + after : '') + ' / ' + v.teacher.max + ' units';
            tNote.classList.toggle('text-danger', after > v.teacher.max);
        } else {
            tNote.textContent = '';
        }

        v = values();   // the section's size is filled in above
        var lines = check(v);
        var waiting = lines.length === 1 && lines[0].status === 'info' && (lines[0].label === 'Check' || lines[0].label === 'Date');
        if (!askServer || waiting) {
            srv.key = null;
            srv.seq++;   // an answer still on its way is for another choice
            if (askServer) { window.schedCheckNote(list, ''); }
            show(lines, waiting);
            return;
        }
        var fields = { check: 'special', subject: v.subject, group: v.group, students: v.students, teacher: v.teacher.id,
            room: v.room.code, block: v.block.label, meets: $('#scMeets').value, date: v.date, request: data.ownId };
        var key = JSON.stringify(fields);
        if (key === srv.key && srv.lines) { show(srv.lines, false); return; }
        // At once: the page's own check; then the server's lines replace it.
        show(lines, false);
        if (key !== srv.key) {
            srv.key = key;
            srv.lines = null;
            window.schedCheckNote(list, 'Checking against the schedule as saved now…');
            ask(fields);
        }
    }

    function show(lines, waiting) {
        list.innerHTML = lines.map(function (l) {
            return '<li class="is-' + l.status + '">' + icon(iconFor[l.status]) + '<span class="sched-lc-label">' + esc(l.label) + '</span><span>' + esc(l.text) + '</span></li>';
        }).join('');
        hardNow = lines.some(function (l) { return l.status === 'hard'; });
        submitBtn.disabled = hardNow || waiting;
        submitBtn.title = hardNow ? 'Fix the hard conflict first' : (waiting ? 'Complete the form first' : '');
    }

    function ask(fields) {
        var seq = ++srv.seq;
        clearTimeout(srv.timer);
        srv.timer = setTimeout(function () {
            askServer(data.checkUrl, fields, function (res) {
                if (seq !== srv.seq) { return; }   // the form changed meanwhile
                if (res.lines) {
                    srv.lines = res.lines;
                    show(res.lines, false);
                } else {
                    srv.key = null;   // the page's lines stay; the next change asks again
                }
                window.schedCheckNote(list, res.note);
            });
        }, 200);
    }

    form.addEventListener('change', render);
    form.addEventListener('input', function (ev) { if (ev.target.id === 'scStudents') { render(); } });
    var file = $('#scFile');
    file.addEventListener('change', function () {
        if (file.files && file.files[0]) { form.querySelector('[data-file-name]').textContent = file.files[0].name; }
    });

    // With the database (data-saves) the form posts once the fields pass; with the sample it shows a preview.
    var saves = form.hasAttribute('data-saves');
    form.addEventListener('submit', function (ev) {
        if (form.dataset.posting === '1') { ev.preventDefault(); return; }
        var action = ev.submitter ? ev.submitter.value : 'special_draft';
        if (action === 'special_submit') {
            render();
            if (hardNow) { ev.preventDefault(); toast('Fix the hard conflict before submitting.'); return; }
            if (!form.checkValidity()) { ev.preventDefault(); form.reportValidity(); return; }
            if (saves) { form.dataset.posting = '1'; return; }
            ev.preventDefault();
            toast(officer
                ? 'Preview only: the special class is not added yet. The teacher and Staff will be notified when it is.'
                : 'Preview only: the request is not submitted yet. It will go to the Approval Queue and the Academic Officer will be notified.');
        } else {
            if (!$('#scSubject').value) { ev.preventDefault(); $('#scSubject').reportValidity(); return; }
            if (saves) { form.dataset.posting = '1'; return; }
            ev.preventDefault();
            toast('Preview only: the draft is not saved yet.');
        }
    });
    // Back to a page kept by the browser: the form can post again.
    window.addEventListener('pageshow', function () { delete form.dataset.posting; });

    render();
}());

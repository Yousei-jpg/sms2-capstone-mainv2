/* SMS 2 - Exam Timetable Generator (P14).
 * Configure Exam Schedule: the dates and name follow the exam, the slots of a day are
 * worked out from the time window (same rule as schedExamSlots(): exams of the chosen
 * length, 30 minutes apart), and the form refuses no year level, no day or a window the
 * exam does not fit (the server checks all of it again). "Optimization Engine Running":
 * with the database it shows while a job is queued or running and the page checks again
 * every 5 seconds; with the sample data it plays the steps, then says nothing is saved.
 * Calendar View follows the filters of the table. Edit Slot re-checks the moved exam
 * against every other exam: no section, room or proctor twice in a slot, room big enough
 * and open, at most N exams per section a day. Saving the slot is a preview. */
(function () {
    'use strict';

    var toast = window.schedToast || function () {};
    var GAP = 30;
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };
    var mins = function (hm) { var p = String(hm).split(':'); return parseInt(p[0], 10) * 60 + parseInt(p[1], 10); };
    var clock = function (m) {
        var h = Math.floor(m / 60), mm = m % 60;
        return { text: ((h % 12) || 12) + ':' + pad(mm), ap: h < 12 ? 'AM' : 'PM' };
    };
    var range = function (a, b) {
        var x = clock(a), y = clock(b);
        return (x.ap === y.ap ? x.text : x.text + ' ' + x.ap) + ' – ' + y.text + ' ' + y.ap;
    };
    var lengthText = function (m) {
        var h = Math.floor(m / 60), r = m % 60;
        return ((h ? h + ' h ' : '') + (r ? r + ' min' : '')).trim();
    };

    // ------------------------------------------------ Configure Exam Schedule
    var form = document.querySelector('[data-exam-form]');
    if (form) {
        var period = form.querySelector('[data-exam-period]');
        var datesOut = form.querySelector('[data-exam-dates]');
        var nameOut = document.querySelector('[data-exam-period-name]');
        var start = form.querySelector('[data-exam-start]');
        var end = form.querySelector('[data-exam-end]');
        var hours = form.querySelector('[data-exam-hours]');
        var minsIn = form.querySelector('[data-exam-mins]');
        var slotsOut = form.querySelector('[data-exam-slots]');
        var errorOut = form.querySelector('[data-exam-error]');
        var years = Array.prototype.slice.call(form.querySelectorAll('[data-exam-year]'));
        var days = Array.prototype.slice.call(form.querySelectorAll('[data-exam-day]'));
        var allYears = form.querySelector('[data-exam-all-years]');

        var datesOn = function () {
            var opt = period.options[period.selectedIndex];
            var picked = days.filter(function (d) { return d.checked; }).map(function (d) { return parseInt(d.value, 10); });
            var out = [];
            var d = new Date(opt.getAttribute('data-from') + 'T00:00:00');
            var last = new Date(opt.getAttribute('data-to') + 'T00:00:00');
            for (; d <= last; d.setDate(d.getDate() + 1)) {
                var n = d.getDay() === 0 ? 7 : d.getDay();
                if (picked.indexOf(n) !== -1) { out.push(n); }
            }
            return out;
        };

        var check = function () {
            var problems = [];
            [years[0], days[0], end, hours].forEach(function (el) { if (el) { el.setCustomValidity(''); } });
            if (years.length && !years.some(function (y) { return y.checked; })) {
                years[0].setCustomValidity('Choose at least one year level.');
                problems.push('Choose at least one year level.');
            }
            if (!days.some(function (d) { return d.checked; })) {
                days[0].setCustomValidity('Choose the days the exams may fall on.');
                problems.push('Choose the days the exams may fall on.');
            } else if (period && !datesOn().length) {
                days[0].setCustomValidity('None of the exam dates falls on the chosen days.');
                problems.push('None of the ' + period.options[period.selectedIndex].getAttribute('data-name') + ' exam dates falls on the chosen days.');
            }
            var a = mins(start.value), b = mins(end.value);
            var h = parseInt(hours.value, 10), m = parseInt(minsIn.value, 10);
            var len = (isNaN(h) ? -1 : h) * 60 + (isNaN(m) ? -1 : m);
            var slots = [];
            if (a >= b) {
                end.setCustomValidity('Choose a last end after the early start.');
                problems.push('Choose a last end after the early start.');
            } else if (isNaN(h) || isNaN(m) || h < 0 || m < 0 || m > 59 || len < 30 || len > 240) {
                hours.setCustomValidity('An exam lasts between 30 minutes and 4 hours.');
                problems.push('An exam lasts between 30 minutes and 4 hours.');
            } else {
                for (var t = a; t + len <= b; t += len + GAP) { slots.push(range(t, t + len)); }
                if (!slots.length) {
                    hours.setCustomValidity('The exam does not fit in the time window.');
                    problems.push('A ' + lengthText(len) + ' exam does not fit between ' + start.options[start.selectedIndex].text + ' and ' + end.options[end.selectedIndex].text + '.');
                }
            }
            if (slotsOut) {
                slotsOut.textContent = slots.length ? 'Slots a day (' + slots.length + '): ' + slots.join(' · ') : 'Slots a day: none';
            }
            if (errorOut) {
                errorOut.textContent = problems.join(' ');
                errorOut.hidden = problems.length === 0;
            }
            return problems.length === 0;
        };

        if (period) {
            period.addEventListener('change', function () {
                var opt = period.options[period.selectedIndex];
                if (datesOut) { datesOut.value = opt.getAttribute('data-dates') || ''; }
                if (nameOut) { nameOut.textContent = opt.getAttribute('data-name') || ''; }
            });
        }
        if (allYears) {
            allYears.addEventListener('click', function () { years.forEach(function (y) { y.checked = true; }); check(); });
        }
        form.addEventListener('change', check);
        form.addEventListener('input', check);
        check();
        if (errorOut) { errorOut.hidden = true; }

        // Sample data: play the solver's steps, then say nothing is saved.
        if (form.hasAttribute('data-exam-preview')) {
            form.addEventListener('submit', function (ev) {
                ev.preventDefault();
                if (!check() || !form.checkValidity()) {
                    if (errorOut) { errorOut.hidden = false; }
                    form.reportValidity();
                    return;
                }
                playPreview(form.getAttribute('data-exam-preview'));
            });
        } else {
            form.addEventListener('submit', function () {
                if (errorOut && !check()) { errorOut.hidden = false; }
            });
        }
    }

    // ------------------------------------------------ Optimization Engine Running
    var runEl = document.getElementById('schedExamRunModal');
    var runModal = runEl && window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(runEl) : null;
    var setStep = function (active) {
        if (!runEl) { return; }
        runEl.querySelectorAll('[data-run-step]').forEach(function (li) {
            var i = parseInt(li.getAttribute('data-run-step'), 10);
            li.classList.toggle('is-done', i < active);
            li.classList.toggle('is-active', i === active);
            li.querySelector('[data-run-state]').textContent = i < active ? '(done)' : (i === active ? '(in progress)' : '(to do)');
        });
        var cur = runEl.querySelector('[data-run-step="' + active + '"]');
        runEl.querySelector('[data-run-label]').textContent = cur ? cur.textContent.replace(/\((done|in progress|to do)\)/, '').trim() : 'Timetable ready';
    };
    function playPreview(message) {
        if (!runModal) { toast(message); return; }
        var bar = runEl.querySelector('[data-run-bar]');
        var pct = runEl.querySelector('[data-run-pct]');
        var wrap = runEl.querySelector('.progress');
        var elapsed = runEl.querySelector('[data-run-elapsed]');
        var steps = runEl.querySelectorAll('[data-run-step]').length;
        var total = 3200, begun = Date.now(), timer = null;
        var stop = function () { if (timer) { window.clearInterval(timer); timer = null; } };
        var paint = function () {
            var t = Math.min(1, (Date.now() - begun) / total);
            var p = Math.round(t * 100);
            bar.style.width = p + '%';
            wrap.setAttribute('aria-valuenow', String(p));
            pct.textContent = p + '% complete';
            elapsed.textContent = ((Date.now() - begun) / 1000).toFixed(1) + ' s';
            setStep(t >= 1 ? steps : Math.min(steps - 1, Math.floor(t * steps)));
            if (t >= 1) {
                stop();
                window.setTimeout(function () { runModal.hide(); toast(message); }, 500);
            }
        };
        runEl.addEventListener('hidden.bs.modal', stop, { once: true });
        setStep(0);
        runModal.show();
        timer = window.setInterval(paint, 100);
        paint();
    }
    if (runEl && runModal && runEl.getAttribute('data-exam-run') === 'job') {
        var again = window.setTimeout(function () { window.location.reload(); }, 5000);
        runEl.addEventListener('hidden.bs.modal', function () { window.clearTimeout(again); }, { once: true });
        runModal.show();
    }

    // ------------------------------------------------ Table View / Calendar View: kept in the address and in Run Validation's link
    document.querySelectorAll('[data-tab-param]').forEach(function (seg) {
        var param = seg.getAttribute('data-tab-param');
        seg.querySelectorAll('[data-tab-value]').forEach(function (btn) {
            btn.addEventListener('shown.bs.tab', function () {
                var value = btn.getAttribute('data-tab-value');
                var set = function (href) {
                    var url = new URL(href, window.location.href);
                    if (value) { url.searchParams.set(param, value); } else { url.searchParams.delete(param); }
                    return url;
                };
                window.history.replaceState(null, '', set(window.location.href).toString());
                document.querySelectorAll('[data-keep-view]').forEach(function (a) { a.href = set(a.href).toString(); });
            });
        });
    });

    // ------------------------------------------------ Calendar View follows the filters
    var bar = document.querySelector('[data-sched-list-filters="#schedExams"]');
    var calItems = document.querySelectorAll('[data-exam-cal-item]');
    if (bar && calItems.length) {
        var applyCal = function () {
            var want = {};
            bar.querySelectorAll('select[data-filter-key]').forEach(function (sel) {
                if (sel.value !== '') { want[sel.getAttribute('data-filter-key')] = sel.value; }
            });
            var search = bar.querySelector('[data-filter-search]');
            var q = search ? search.value.trim().toLowerCase() : '';
            calItems.forEach(function (item) {
                var ok = Object.keys(want).every(function (k) {
                    return (item.getAttribute('data-' + k) || '').split(' ').indexOf(want[k]) !== -1;
                }) && (q === '' || (item.getAttribute('data-search') || '').indexOf(q) !== -1);
                item.hidden = !ok;
            });
        };
        bar.querySelectorAll('select[data-filter-key]').forEach(function (sel) { sel.addEventListener('change', applyCal); });
        bar.querySelectorAll('[data-filter-search]').forEach(function (input) { input.addEventListener('input', applyCal); });
        applyCal();
    }
}());

// ------------------------------------------------ Edit Slot
(function () {
    'use strict';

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

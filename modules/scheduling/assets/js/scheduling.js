/* SMS 2 - Class Schedule pages.
 * With the sample data, forms are previews (data-sched-preview): submitting shows a
 * "not saved yet" message. With the database they post (data-sched-post): the fields
 * are checked and data-sched-confirm is asked first (includes/actions.php). */
(function () {
    'use strict';

    function toast(message) {
        var wrap = document.querySelector('.sched-toast-wrap');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.className = 'sched-toast-wrap';
            wrap.setAttribute('aria-live', 'polite');
            document.body.appendChild(wrap);
        }
        var el = document.createElement('div');
        el.className = 'sched-toast';
        el.setAttribute('role', 'status');
        var icon = document.createElement('i');
        icon.className = 'ti ti-info-circle';
        icon.setAttribute('aria-hidden', 'true');
        var text = document.createElement('span');
        text.textContent = message;
        el.appendChild(icon);
        el.appendChild(text);
        wrap.appendChild(el);
        setTimeout(function () {
            el.classList.add('is-leaving');
            setTimeout(function () { el.remove(); }, 260);
        }, 5000);
    }
    window.schedToast = toast;

    // Database mode: the live checks of P11 and P13 also ask the server (live-check.php), which
    // runs the same rules on the schedule as saved now. done({lines, note}) with the server's lines
    // (a save the server would refuse becomes one hard line), or done({error, note}) when it cannot answer.
    window.schedServerCheck = function (url, fields, done) {
        var token = document.querySelector('input[name="csrf_token"]');
        var body = new URLSearchParams();
        Object.keys(fields).forEach(function (k) {
            if (fields[k] !== null && fields[k] !== undefined) { body.append(k, String(fields[k])); }
        });
        body.append('csrf_token', token ? token.value : '');
        var at = function () { return new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }); };
        var failed = function (why) {
            done({ error: why, note: why + ' These lines use the schedule as the page loaded it; saving checks again.' });
        };
        fetch(url, { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (res) { return res.json(); })
            .then(function (r) {
                var note = 'Checked against the schedule as saved at ' + at() + '.';
                if (r && r.ok === true && Array.isArray(r.lines)) {
                    done({ lines: r.lines.map(function (l) {
                        return { label: String(l.label), status: ['ok', 'soft', 'hard', 'info'].indexOf(l.status) !== -1 ? l.status : 'info', text: String(l.text) };
                    }), note: note });
                } else if (r && r.refused) {
                    done({ lines: [{ label: 'Cannot save', status: 'hard', text: String(r.error) }], note: note });
                } else {
                    failed(r && r.error ? String(r.error) : 'The server could not run the check.');
                }
            })
            .catch(function () { failed('The server could not be reached.'); });
    };

    // The line under a live check that says where its lines come from (hidden when text is empty).
    window.schedCheckNote = function (list, text) {
        var box = list.parentNode;
        var el = box.querySelector('[data-live-source]');
        if (!el) {
            el = document.createElement('p');
            el.className = 'sched-livecheck-source';
            el.setAttribute('data-live-source', '');
            box.appendChild(el);
        }
        el.textContent = text || '';
        el.hidden = !text;
    };

    // Preview forms: nothing is saved yet.
    document.querySelectorAll('form[data-sched-preview]').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }
            var ask = form.getAttribute('data-sched-confirm');
            if (ask && !window.confirm(ask)) {
                return;
            }
            toast(form.getAttribute('data-sched-preview') || 'Preview only: nothing is saved yet.');
            var off = form.closest('.offcanvas');
            if (off && window.bootstrap) {
                window.bootstrap.Offcanvas.getOrCreateInstance(off).hide();
            }
            var modal = form.hasAttribute('data-sched-close') ? form.closest('.modal') : null;
            if (modal && window.bootstrap) {
                window.bootstrap.Modal.getOrCreateInstance(modal).hide();
            }
        });
    });

    // Saving forms (database): check the fields, ask data-sched-confirm, then post once.
    document.querySelectorAll('form[data-sched-post]').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (form.dataset.posting === '1') {
                ev.preventDefault();
                return;
            }
            if (!form.checkValidity()) {
                ev.preventDefault();
                form.reportValidity();
                return;
            }
            var ask = form.getAttribute('data-sched-confirm');
            if (ask && !window.confirm(ask)) {
                ev.preventDefault();
                return;
            }
            form.dataset.posting = '1';
        });
    });
    // Back to a page kept by the browser: its forms can post again.
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('form[data-sched-post]').forEach(function (form) { delete form.dataset.posting; });
    });

    // Copy buttons: <button data-sched-copy="#input">.
    document.querySelectorAll('[data-sched-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var field = document.querySelector(btn.getAttribute('data-sched-copy'));
            if (!field) { return; }
            var done = function () { toast('Copied to the clipboard.'); };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(field.value).then(done, function () { field.select(); document.execCommand('copy'); done(); });
            } else {
                field.select();
                document.execCommand('copy');
                done();
            }
        });
    });

    // Buttons that would change data.
    document.querySelectorAll('[data-sched-action]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            toast(btn.getAttribute('data-sched-action'));
        });
    });

    // Filter chips: <div data-sched-filter="#table"> <button data-filter="tth"> ... rows have data-group.
    document.querySelectorAll('[data-sched-filter]').forEach(function (bar) {
        var table = document.querySelector(bar.getAttribute('data-sched-filter'));
        if (!table) { return; }
        var chips = bar.querySelectorAll('[data-filter]');
        chips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                var want = chip.getAttribute('data-filter');
                chips.forEach(function (c) { c.setAttribute('aria-pressed', c === chip ? 'true' : 'false'); });
                table.querySelectorAll('tbody tr[data-group]').forEach(function (row) {
                    row.hidden = want !== 'all' && row.getAttribute('data-group') !== want;
                });
                updateCount(table);
            });
        });
    });

    // Search box: <input data-sched-search="#table">; rows have data-search text.
    document.querySelectorAll('[data-sched-search]').forEach(function (input) {
        var table = document.querySelector(input.getAttribute('data-sched-search'));
        if (!table) { return; }
        input.addEventListener('input', function () {
            var q = input.value.trim().toLowerCase();
            table.querySelectorAll('tbody tr[data-search]').forEach(function (row) {
                row.hidden = q !== '' && row.getAttribute('data-search').indexOf(q) === -1;
            });
            updateCount(table);
        });
    });

    // Select filters: <div data-sched-list-filters="#table"> with <select data-filter-key="program">
    // and chip buttons <button data-filter-chip="severity" data-value="hard">; rows carry
    // data-row-filter and data-<key>="value". An <input data-filter-search> in the bar also
    // matches the row's data-search text. A row shows when every filter matches.
    document.querySelectorAll('[data-sched-list-filters]').forEach(function (bar) {
        var table = document.querySelector(bar.getAttribute('data-sched-list-filters'));
        if (!table) { return; }
        var apply = function () {
            var want = {};
            bar.querySelectorAll('select[data-filter-key]').forEach(function (sel) {
                if (sel.value !== '') { want[sel.getAttribute('data-filter-key')] = sel.value; }
            });
            bar.querySelectorAll('[data-filter-chip][aria-pressed="true"]').forEach(function (chip) {
                var v = chip.getAttribute('data-value');
                if (v !== '') { want[chip.getAttribute('data-filter-chip')] = v; }
            });
            document.querySelectorAll('[data-filter-fixed]').forEach(function (fixed) {
                if (fixed.getAttribute('data-for') === '#' + table.id) {
                    want[fixed.getAttribute('data-filter-fixed')] = fixed.getAttribute('data-value');
                }
            });
            var search = bar.querySelector('[data-filter-search]');
            var q = search ? search.value.trim().toLowerCase() : '';
            table.querySelectorAll('tbody tr[data-row-filter]').forEach(function (row) {
                var ok = Object.keys(want).every(function (k) {
                    var have = (row.getAttribute('data-' + k) || '').split(' ');
                    return have.indexOf(want[k]) !== -1;
                }) && (q === '' || (row.getAttribute('data-search') || '').indexOf(q) !== -1);
                row.hidden = !ok;
            });
            updateCount(table);
        };
        bar.querySelectorAll('select[data-filter-key]').forEach(function (sel) { sel.addEventListener('change', apply); });
        bar.querySelectorAll('[data-filter-search]').forEach(function (input) { input.addEventListener('input', apply); });
        var chips = bar.querySelectorAll('[data-filter-chip]');
        chips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                var key = chip.getAttribute('data-filter-chip');
                chips.forEach(function (c) {
                    if (c.getAttribute('data-filter-chip') === key) { c.setAttribute('aria-pressed', c === chip ? 'true' : 'false'); }
                });
                apply();
            });
        });
        table.schedApplyFilters = apply;
        apply();
    });

    // Export the visible rows of a table: rows carry data-csv='["a","b",…]'.
    document.querySelectorAll('[data-export-csv]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var table = document.querySelector(btn.getAttribute('data-export-csv'));
            if (!table) { return; }
            var head = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
            var lines = [];
            table.querySelectorAll('tbody tr[data-csv]').forEach(function (row) {
                if (row.hidden) { return; }
                try { lines.push(JSON.parse(row.getAttribute('data-csv'))); } catch (e) { /* skip */ }
            });
            var cols = (btn.getAttribute('data-columns') || '').split('|').filter(Boolean);
            var out = [cols.length ? cols : head].concat(lines).map(function (cells) {
                return cells.map(function (c) { return '"' + String(c).replace(/"/g, '""') + '"'; }).join(',');
            }).join('\r\n');
            var blob = new Blob(['\ufeff' + out], { type: 'text/csv;charset=utf-8' });
            var a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = btn.getAttribute('data-filename') || 'export.csv';
            document.body.appendChild(a);
            a.click();
            setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 0);
        });
    });

    // Typed confirmation (Publish Schedule): the button unlocks when the word is typed exactly.
    document.querySelectorAll('[data-publish-form]').forEach(function (form) {
        var input = form.querySelector('[data-publish-confirm]');
        var go = form.querySelector('[data-publish-go]');
        input.addEventListener('input', function () { go.disabled = input.value.trim() !== 'PUBLISH'; });
        form.addEventListener('submit', function (ev) {
            if (form.hasAttribute('data-sched-post')) {
                // Database: it posts once the word is typed (the server checks it again).
                if (input.value.trim() !== 'PUBLISH') { ev.preventDefault(); delete form.dataset.posting; }
                return;
            }
            ev.preventDefault();
            if (input.value.trim() !== 'PUBLISH') { return; }
            var modal = form.closest('.modal');
            if (modal && window.bootstrap) { window.bootstrap.Modal.getOrCreateInstance(modal).hide(); }
            toast('Preview only: the schedule is not published yet.');
        });
    });

    document.querySelectorAll('[data-sched-print]').forEach(function (btn) {
        btn.addEventListener('click', function () { window.print(); });
    });

    // Day tiles (Faculty Home): show one day's list.
    document.querySelectorAll('[data-day-tile]').forEach(function (tile) {
        tile.addEventListener('click', function () {
            var d = tile.getAttribute('data-day-tile');
            document.querySelectorAll('[data-day-tile]').forEach(function (t) {
                var on = t === tile;
                t.classList.toggle('is-on', on);
                t.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            document.querySelectorAll('[data-day-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-day-panel') !== d; });
        });
    });

    // A select that opens another page: <select data-sched-nav="url?section=">.
    document.querySelectorAll('select[data-sched-nav]').forEach(function (sel) {
        sel.addEventListener('change', function () {
            window.location.href = sel.getAttribute('data-sched-nav') + encodeURIComponent(sel.value);
        });
    });

    function updateCount(table) {
        var out = document.querySelector('[data-sched-count="#' + table.id + '"]');
        if (!out) { return; }
        var rows = table.querySelectorAll('tbody tr[data-group], tbody tr[data-search], tbody tr[data-row-filter]');
        var shown = 0;
        rows.forEach(function (r) { if (!r.hidden) { shown++; } });
        out.textContent = 'Showing ' + shown + ' of ' + out.getAttribute('data-total');
        var empty = table.querySelector('tbody tr.sched-empty');
        if (empty) { empty.hidden = shown !== 0; }
    }

    // Time block form: live overlap check against the blocks in data-blocks.
    var blockForm = document.querySelector('[data-sched-block-form]');
    if (blockForm) {
        var blocks = [];
        try { blocks = JSON.parse(blockForm.getAttribute('data-blocks') || '[]'); } catch (e) { blocks = []; }
        var dayNames = { 1: 'Monday', 2: 'Tuesday', 3: 'Wednesday', 4: 'Thursday', 5: 'Friday', 6: 'Saturday', 7: 'Sunday' };
        var out = blockForm.querySelector('[data-sched-overlap]');
        var submit = blockForm.querySelector('[type="submit"]');

        var toMin = function (hm) { var p = hm.split(':'); return parseInt(p[0], 10) * 60 + parseInt(p[1], 10); };
        var fmt = function (m) {
            var h = Math.floor(m / 60), mm = m % 60, ap = h >= 12 ? 'PM' : 'AM';
            var h12 = h % 12 === 0 ? 12 : h % 12;
            return h12 + ':' + (mm < 10 ? '0' : '') + mm + ' ' + ap;
        };
        var range = function (a, b) {
            var x = fmt(a), y = fmt(b);
            if (x.slice(-2) === y.slice(-2)) { x = x.slice(0, -3); }
            return x + ' – ' + y;
        };

        var check = function () {
            var start = blockForm.querySelector('[name="start_time"]').value;
            var end = blockForm.querySelector('[name="end_time"]').value;
            var days = Array.prototype.map.call(blockForm.querySelectorAll('[name="days[]"]:checked'), function (c) { return parseInt(c.value, 10); });
            var label = (blockForm.querySelector('[name="label"]').value || '').trim().toUpperCase();
            var use = blockForm.querySelector('[name="block_type"]');
            var useText = use.options[use.selectedIndex].text.toLowerCase();
            out.className = 'alert sched-alert sched-overlap d-flex gap-2';
            var set = function (tone, icon, html) {
                out.classList.add('alert-' + tone);
                out.innerHTML = '<i class="ti ti-' + icon + '" aria-hidden="true"></i><span>' + html + '</span>';
                submit.disabled = tone === 'danger';
            };
            if (!start || !end || days.length === 0) {
                set('secondary', 'info-circle', 'Pick the days, a start time and an end time to check for overlaps.');
                submit.disabled = true;
                return;
            }
            var s = toMin(start), e = toMin(end);
            if (e <= s) { set('danger', 'alert-triangle', 'The end time must be later than the start time.'); return; }
            var clash = [], same = [];
            blocks.forEach(function (b) {
                var self = b.label.toUpperCase();
                if (!b.active || self === label || self === (blockForm.dataset.editing || '').toUpperCase()) { return; }
                var shared = b.days.filter(function (d) { return days.indexOf(d) !== -1; });
                if (shared.length === 0) { return; }
                var bs = toMin(b.start), be = toMin(b.end);
                var text = b.label + ' ' + range(bs, be);
                if (s < be && bs < e) { clash.push(text); } else { same.push(text); }
            });
            var editing = (blockForm.dataset.editing || '').toUpperCase();
            var dup = label === editing ? null : blocks.filter(function (b) { return b.label.toUpperCase() === label && label !== ''; })[0];
            if (dup) {
                set('danger', 'alert-triangle', 'Block code <strong>' + escapeHtml(dup.label) + '</strong> is already used this term.');
                return;
            }
            var dayShort = ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
            var dayText = days.length === 1 ? dayNames[days[0]] : days.slice().sort().map(function (d) { return dayShort[d]; }).join('/');
            var hours = (e - s) / 60;
            var hoursText = (Math.round(hours * 100) / 100) + ' h';
            if (clash.length) {
                set('danger', 'alert-triangle', 'Overlaps ' + escapeHtml(clash.join(', ')) + ' on ' + dayText + '. Change the time or the days.');
                return;
            }
            var fit = '';
            if (useText.indexOf('laboratory') !== -1) {
                fit = hours === 3 ? ' Length 3 h fits a 3-unit laboratory class (1 meeting).' : ' Laboratory classes usually need a 3 h block.';
            } else if (useText.indexOf('lecture') !== -1) {
                fit = ' Length ' + hoursText + (days.length >= 2 ? ' × ' + days.length + ' meetings = ' + (Math.round(hours * days.length * 100) / 100) + ' h a week.' : ' a week.');
            } else {
                fit = ' Length ' + hoursText + '.';
            }
            var others = same.length ? ' (' + escapeHtml(same.join(', ')) + ')' : '';
            set('success', 'circle-check', 'No overlap with other ' + dayText + ' blocks' + others + '.' + fit);
        };

        blockForm.addEventListener('input', check);
        blockForm.addEventListener('change', check);
        var setMode = function (data) {
            var editing = !!data;
            blockForm.dataset.editing = editing ? data.label : '';
            blockForm.querySelector('[name="block_id"]').value = editing ? data.id : '';
            var code = blockForm.querySelector('[name="label"]');
            code.readOnly = editing;
            code.classList.toggle('sched-readonly', editing);
            var title = document.querySelector('[data-block-title]');
            if (title) { title.textContent = editing ? 'Edit Time Block · ' + data.label : 'Add Time Block'; }
            blockForm.querySelector('[data-block-submit]').textContent = editing ? 'Save Time Block' : 'Add Time Block';
            blockForm.querySelector('[data-block-clear]').textContent = editing ? 'Cancel edit' : 'Clear';
            if (blockForm.hasAttribute('data-sched-preview')) {
                blockForm.setAttribute('data-sched-preview', editing
                    ? 'Preview only: changes to ' + data.label + ' are not saved yet.'
                    : 'Preview only: the time block is not saved yet.');
            }
        };
        blockForm.addEventListener('reset', function () { setMode(null); setTimeout(check, 0); });
        document.querySelectorAll('[data-block-edit]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var data;
                try { data = JSON.parse(btn.getAttribute('data-block-edit')); } catch (e) { return; }
                blockForm.reset();
                setMode(data);
                blockForm.querySelector('[name="label"]').value = data.label;
                blockForm.querySelectorAll('[name="days[]"]').forEach(function (c) { c.checked = data.days.indexOf(parseInt(c.value, 10)) !== -1; });
                blockForm.querySelector('[name="start_time"]').value = data.start;
                blockForm.querySelector('[name="end_time"]').value = data.end;
                blockForm.querySelector('[name="block_type"]').value = data.type;
                setTimeout(check, 0);
                blockForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
                blockForm.querySelector('[name="start_time"]').focus({ preventScroll: true });
            });
        });
        check();
    }

    // Room drawer: fill the form from the clicked row.
    var roomDrawer = document.getElementById('schedRoomDrawer');
    if (roomDrawer) {
        roomDrawer.addEventListener('show.bs.offcanvas', function (ev) {
            var btn = ev.relatedTarget;
            var form = roomDrawer.querySelector('form');
            var data = {};
            if (btn && btn.getAttribute('data-room')) {
                try { data = JSON.parse(btn.getAttribute('data-room')); } catch (e) { data = {}; }
            }
            var isNew = !data.code;
            roomDrawer.querySelector('[data-room-title]').textContent = isNew ? 'Add Room' : 'Edit Room · ' + data.code;
            var code = form.querySelector('[name="code"]');
            code.value = data.code || '';
            code.readOnly = !isNew;
            code.classList.toggle('sched-readonly', !isNew);
            form.querySelector('[name="building_id"]').value = data.building_id || '';
            form.querySelector('[name="floor"]').value = data.floor || '';
            form.querySelector('[name="capacity"]').value = data.capacity || '';
            form.querySelector('[name="room_type_id"]').value = data.room_type_id || '';
            form.querySelector('[name="status"]').value = data.status || 'available';
            form.querySelector('[name="unavailable_until"]').value = data.unavailable_until || '';
            form.querySelector('[name="note"]').value = data.note || '';
            form.querySelector('[data-room-submit]').textContent = isNew ? 'Add room' : 'Save room';
            form.querySelector('[name="room_id"]').value = isNew ? '' : (data.id || '');
            if (form.hasAttribute('data-sched-preview')) {
                form.setAttribute('data-sched-preview', isNew ? 'Preview only: the room is not added yet.' : 'Preview only: room changes are not saved yet.');
            }
            form.dataset.draftRows = JSON.stringify(data.draft_rows || []);
            var affected = roomDrawer.querySelector('[data-room-affected-link] a');
            if (affected) {
                var base = affected.getAttribute('data-base') || affected.getAttribute('href');
                affected.setAttribute('data-base', base);
                affected.setAttribute('href', base + (base.indexOf('?') === -1 ? '?' : '&') + 'room=' + encodeURIComponent(data.code || ''));
            }
            roomStatusChanged(form);
        });
        roomDrawer.querySelector('[name="status"]').addEventListener('change', function () {
            roomStatusChanged(roomDrawer.querySelector('form'));
        });
    }

    function roomStatusChanged(form) {
        var status = form.querySelector('[name="status"]').value;
        var rows = [];
        try { rows = JSON.parse(form.dataset.draftRows || '[]'); } catch (e) { rows = []; }
        var warn = form.querySelector('[data-room-warning]');
        var until = form.querySelector('[data-room-until]');
        until.hidden = status === 'available';
        if (status !== 'available' && rows.length) {
            warn.hidden = false;
            warn.querySelector('[data-room-warning-text]').textContent =
                rows.length + ' section' + (rows.length === 1 ? '' : 's') + ' with draft rows use this room (' + rows.join(', ') + '). ' +
                'Saving flags ' + (rows.length === 1 ? 'it' : 'them') + ' as "Unavailable room" for the Academic Officer.';
        } else {
            warn.hidden = true;
        }
    }

    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // Line graphs (includes/charts.php): hover, tap or arrow keys show one point's value.
    // SVG elements have no .hidden property, so the hidden attribute is set by hand.
    document.querySelectorAll('[data-sched-chart]').forEach(function (box) {
        var pts;
        try { pts = JSON.parse(box.getAttribute('data-sched-chart')); } catch (e) { return; }
        var tip = box.querySelector('.sched-chart-tip');
        var cross = box.querySelector('.sched-chart-cross');
        var dot = box.querySelector('.sched-chart-focus');
        var cur = -1;
        function show(i) {
            if (!pts.length) { return; }
            i = Math.max(0, Math.min(pts.length - 1, i));
            cur = i;
            var p = pts[i];
            cross.setAttribute('x1', p.px);
            cross.setAttribute('x2', p.px);
            cross.removeAttribute('hidden');
            dot.setAttribute('cx', p.px);
            dot.setAttribute('cy', p.py);
            dot.removeAttribute('hidden');
            tip.textContent = '';
            var title = document.createElement('strong');
            title.textContent = p.title + ' ';
            var value = document.createElement('span');
            value.textContent = p.text;
            tip.appendChild(title);
            tip.appendChild(value);
            tip.style.left = p.x + '%';
            tip.style.top = p.y + '%';
            tip.classList.toggle('is-start', p.x < 15);
            tip.classList.toggle('is-end', p.x > 85);
            tip.hidden = false;
        }
        function hide() {
            cur = -1;
            cross.setAttribute('hidden', '');
            dot.setAttribute('hidden', '');
            tip.hidden = true;
        }
        box.querySelectorAll('.sched-chart-hit').forEach(function (hit) {
            var i = parseInt(hit.getAttribute('data-i'), 10);
            hit.addEventListener('mouseenter', function () { show(i); });
            hit.addEventListener('click', function () { show(i); });
        });
        box.addEventListener('mouseleave', function () { if (document.activeElement !== box) { hide(); } });
        box.addEventListener('focus', function () { if (cur < 0) { show(pts.length - 1); } });
        box.addEventListener('blur', hide);
        box.addEventListener('keydown', function (e) {
            var keys = { ArrowLeft: cur - 1, ArrowRight: cur + 1, Home: 0, End: pts.length - 1 };
            if (e.key in keys) {
                e.preventDefault();
                show(keys[e.key]);
            } else if (e.key === 'Escape') {
                hide();
            }
        });
    });

    // "Table view" / "Chart view": every chart has a table with the same numbers.
    document.querySelectorAll('[data-sched-chart-toggle]').forEach(function (btn) {
        var ids = btn.getAttribute('data-sched-chart-toggle').split('|');
        var chart = document.getElementById(ids[0]);
        var table = document.getElementById(ids[1]);
        if (!chart || !table) { return; }
        btn.addEventListener('click', function () {
            var tableOn = btn.getAttribute('aria-pressed') !== 'true';
            btn.setAttribute('aria-pressed', tableOn ? 'true' : 'false');
            chart.hidden = tableOn;
            table.hidden = !tableOn;
            btn.querySelector('span').textContent = tableOn ? 'Chart view' : 'Table view';
            var icon = btn.querySelector('.ti');
            if (icon) {
                icon.classList.toggle('ti-table', !tableOn);
                icon.classList.toggle('ti-chart-line', tableOn);
            }
        });
    });

    // Filters that apply as soon as they change (the Show button is for no-JS only).
    document.querySelectorAll('[data-sched-autosubmit]').forEach(function (select) {
        var form = select.form;
        if (!form) { return; }
        form.querySelectorAll('.sched-noscript-only').forEach(function (b) { b.hidden = true; });
        select.addEventListener('change', function () {
            if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
        });
    });
    // Heatmaps (includes/charts.php): hover or focus shows a cell's tooltip; arrow keys move
    // between cells, so the grid is one Tab stop; Enter opens the cell's link.
    document.querySelectorAll('[data-sched-heat]').forEach(function (box) {
        var tip = box.querySelector('.sched-chart-tip');
        var grid = Array.prototype.map.call(box.querySelectorAll('tbody tr'), function (tr) {
            return Array.prototype.slice.call(tr.querySelectorAll('td > a, td > span'));
        });
        var cells = [].concat.apply([], grid);
        if (!cells.length) { return; }
        cells.forEach(function (c, i) { c.tabIndex = i === 0 ? 0 : -1; });
        function show(c) {
            var t = c.getAttribute('data-tip-title');
            if (!t) { return; }
            tip.textContent = '';
            var title = document.createElement('strong');
            title.textContent = t + ' ';
            var value = document.createElement('span');
            value.textContent = c.getAttribute('data-tip');
            tip.appendChild(title);
            tip.appendChild(value);
            var r = c.getBoundingClientRect();
            var b = box.getBoundingClientRect();
            var x = r.left - b.left + r.width / 2;
            tip.style.left = x + 'px';
            tip.style.top = (r.top - b.top) + 'px';
            tip.classList.toggle('is-start', x < 110);
            tip.classList.toggle('is-end', x > b.width - 110);
            tip.hidden = false;
        }
        function hide() { tip.hidden = true; }
        cells.forEach(function (c) {
            c.addEventListener('mouseenter', function () { show(c); });
            c.addEventListener('focus', function () {
                cells.forEach(function (o) { o.tabIndex = o === c ? 0 : -1; });
                show(c);
            });
            c.addEventListener('blur', hide);
        });
        box.addEventListener('mouseleave', function () { if (!box.contains(document.activeElement)) { hide(); } });
        box.addEventListener('keydown', function (e) {
            var r = -1, k = -1;
            grid.forEach(function (row, ri) { var ci = row.indexOf(document.activeElement); if (ci >= 0) { r = ri; k = ci; } });
            if (r < 0) { return; }
            var moves = { ArrowLeft: [r, k - 1], ArrowRight: [r, k + 1], ArrowUp: [r - 1, k], ArrowDown: [r + 1, k],
                          Home: [r, 0], End: [r, grid[r].length - 1] };
            if (e.key in moves) {
                e.preventDefault();
                var to = moves[e.key];
                var nr = Math.max(0, Math.min(grid.length - 1, to[0]));
                var nc = Math.max(0, Math.min(grid[nr].length - 1, to[1]));
                grid[nr][nc].focus();
            } else if (e.key === 'Escape') {
                hide();
            }
        });
    });
})();

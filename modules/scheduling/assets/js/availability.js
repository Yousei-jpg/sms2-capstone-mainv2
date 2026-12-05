/* SMS 2 - Availability & Preferences (front-end phase): paint the week, rank subjects. */
(function () {
    'use strict';
    var grid = document.querySelector('[data-paint-grid]');
    var form = document.querySelector('[data-avail-form]');
    if (!grid || !form) { return; }
    var NAMES = { preferred: 'Preferred', available: 'Available', prefer_not: 'Prefer not', unavailable: 'Not available', '': 'not set' };
    var readonly = grid.hasAttribute('data-readonly');

    // ------------------------------------------------------------ painting
    var paint = 'preferred';
    document.querySelectorAll('[data-paint]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            paint = btn.getAttribute('data-paint');
            document.querySelectorAll('[data-paint]').forEach(function (b) { b.setAttribute('aria-checked', b === btn ? 'true' : 'false'); });
        });
    });
    function setCell(cell) {
        if (readonly || !cell || cell.disabled) { return; }
        cell.setAttribute('data-kind', paint);
        cell.className = 'sched-paint-cell is-' + (paint || 'none');
        var label = cell.getAttribute('aria-label');
        cell.setAttribute('aria-label', label.replace(/: .*$/, ': ' + NAMES[paint]));
    }
    // Drag painting: every cell between the last pointer position and this one is painted,
    // so a fast drag never skips cells.
    var down = false;
    var last = null;
    var cellAt = function (x, y) {
        var el = document.elementFromPoint(x, y);
        return el ? el.closest('button.sched-paint-cell') : null;
    };
    var paintLine = function (x, y) {
        var steps = last ? Math.max(1, Math.ceil(Math.max(Math.abs(x - last.x), Math.abs(y - last.y)) / 4)) : 1;
        for (var i = 1; i <= steps; i++) {
            var px = last ? last.x + (x - last.x) * i / steps : x;
            var py = last ? last.y + (y - last.y) * i / steps : y;
            var cell = cellAt(px, py);
            if (cell && grid.contains(cell)) { setCell(cell); }
        }
        last = { x: x, y: y };
    };
    grid.addEventListener('pointerdown', function (ev) {
        var cell = ev.target.closest('button.sched-paint-cell');
        if (!cell || ev.button > 0) { return; }
        down = true;
        last = null;
        ev.preventDefault();
        paintLine(ev.clientX, ev.clientY);
    });
    document.addEventListener('pointermove', function (ev) {
        if (down) { paintLine(ev.clientX, ev.clientY); }
    });
    document.addEventListener('pointerup', function () { down = false; last = null; });
    document.addEventListener('pointercancel', function () { down = false; last = null; });
    // Keyboard: Enter or Space paints the focused cell (the click event).
    grid.addEventListener('click', function (ev) {
        var cell = ev.target.closest('button.sched-paint-cell');
        if (cell && ev.detail === 0) { setCell(cell); }
    });

    // ------------------------------------------------------------ ranking
    var list = document.querySelector('[data-rank-list]');
    var renumber = function () {
        list.querySelectorAll('li').forEach(function (li, i) { li.querySelector('.sched-rank-no').textContent = i + 1; });
    };
    var bindItem = function (li) {
        var q = function (sel) { return li.querySelector(sel); };
        if (q('[data-rank-up]')) {
            q('[data-rank-up]').addEventListener('click', function () { if (li.previousElementSibling) { list.insertBefore(li, li.previousElementSibling); renumber(); q('[data-rank-up]').focus(); } });
            q('[data-rank-down]').addEventListener('click', function () { if (li.nextElementSibling) { list.insertBefore(li.nextElementSibling, li); renumber(); q('[data-rank-down]').focus(); } });
            q('[data-rank-remove]').addEventListener('click', function () {
                var opt = document.querySelector('[data-rank-add-select] option[value="' + li.getAttribute('data-code') + '"]');
                if (opt) { opt.hidden = false; opt.disabled = false; }
                li.remove();
                renumber();
            });
        }
        li.addEventListener('dragstart', function (ev) { li.classList.add('is-dragging'); ev.dataTransfer.effectAllowed = 'move'; ev.dataTransfer.setData('text/plain', li.getAttribute('data-code')); });
        li.addEventListener('dragend', function () { li.classList.remove('is-dragging'); renumber(); });
    };
    if (list) {
        list.querySelectorAll('li').forEach(bindItem);
        list.addEventListener('dragover', function (ev) {
            var dragging = list.querySelector('.is-dragging');
            if (!dragging) { return; }
            ev.preventDefault();
            var after = Array.prototype.filter.call(list.querySelectorAll('li:not(.is-dragging)'), function (li) {
                var r = li.getBoundingClientRect();
                return ev.clientY < r.top + r.height / 2;
            })[0];
            list.insertBefore(dragging, after || null);
        });
        renumber();
    }
    var addSel = document.querySelector('[data-rank-add-select]');
    var addBtn = document.querySelector('[data-rank-add]');
    if (addSel && addBtn) {
        addBtn.addEventListener('click', function () {
            var opt = addSel.options[addSel.selectedIndex];
            if (!opt || !opt.value) { addSel.focus(); return; }
            var li = document.createElement('li');
            li.setAttribute('data-code', opt.value);
            li.setAttribute('draggable', 'true');
            var esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
            li.innerHTML = '<i class="ti ti-grip-vertical sched-rank-grip" aria-hidden="true"></i><span class="sched-rank-no"></span>' +
                '<span class="flex-grow-1">' + esc(opt.value + ' ' + opt.getAttribute('data-name')) + '</span>' +
                '<button type="button" class="sched-icon-btn" data-rank-up aria-label="Move ' + esc(opt.value) + ' up"><i class="ti ti-arrow-up" aria-hidden="true"></i></button>' +
                '<button type="button" class="sched-icon-btn" data-rank-down aria-label="Move ' + esc(opt.value) + ' down"><i class="ti ti-arrow-down" aria-hidden="true"></i></button>' +
                '<button type="button" class="sched-icon-btn sched-danger" data-rank-remove aria-label="Remove ' + esc(opt.value) + '"><i class="ti ti-x" aria-hidden="true"></i></button>';
            list.appendChild(li);
            bindItem(li);
            opt.hidden = true;
            opt.disabled = true;
            addSel.value = '';
            renumber();
        });
    }

    // ------------------------------------------------------------ serialise before the (preview) submit
    form.addEventListener('submit', function () {
        var cells = [];
        grid.querySelectorAll('button.sched-paint-cell').forEach(function (c) {
            if (c.getAttribute('data-kind')) { cells.push([parseInt(c.getAttribute('data-day'), 10), c.getAttribute('data-t'), c.getAttribute('data-kind')]); }
        });
        form.querySelector('[data-avail-json]').value = JSON.stringify(cells);
        form.querySelector('[data-pref-json]').value = JSON.stringify(Array.prototype.map.call(list.querySelectorAll('li'), function (li) { return li.getAttribute('data-code'); }));
    }, true);
})();

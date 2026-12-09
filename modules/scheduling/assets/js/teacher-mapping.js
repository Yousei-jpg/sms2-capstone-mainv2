/**
 * SMS 2 - Class Schedule - Teacher Schedule Mapping (P12) page script.
 *   - The open tab is kept in the address (?view=unassigned on the list, ?view=calendar on a
 *     teacher), so a reload or a shared link opens the same view.
 *   - The calendar button of a class opens the Calendar View and points at that class.
 * Assign and Auto-Assign are plain forms (scheduling.js: preview toast with the sample,
 * confirm + post with the database); the filters and Export CSV are scheduling.js too.
 */
(function () {
    'use strict';

    // Keep the open tab in the address: <div data-tab-param="view"> holds buttons with data-tab-value.
    document.querySelectorAll('[data-tab-param]').forEach(function (bar) {
        var param = bar.getAttribute('data-tab-param');
        bar.querySelectorAll('[data-tab-value]').forEach(function (btn) {
            btn.addEventListener('shown.bs.tab', function () {
                var url = new URL(window.location.href);
                var value = btn.getAttribute('data-tab-value');
                if (value) { url.searchParams.set(param, value); } else { url.searchParams.delete(param); }
                window.history.replaceState(null, '', url.toString());
            });
        });
    });

    // Show a class in the Calendar View: open the tab, then point at the class for a moment.
    var calendarTab = document.getElementById('schedTabCalendar');
    document.querySelectorAll('[data-show-class]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!calendarTab || !window.bootstrap) { return; }
            var id = btn.getAttribute('data-show-class');
            var point = function () {
                var block = document.querySelector('.sched-week-class[data-row-id="' + id + '"]');
                if (!block) { return; }
                document.querySelectorAll('.sched-week-class.is-pointed').forEach(function (b) { b.classList.remove('is-pointed'); });
                block.classList.add('is-pointed');
                block.scrollIntoView({ behavior: 'smooth', block: 'center' });
                window.setTimeout(function () { block.classList.remove('is-pointed'); }, 2600);
            };
            if (calendarTab.classList.contains('active')) {
                point();
            } else {
                calendarTab.addEventListener('shown.bs.tab', point, { once: true });
                window.bootstrap.Tab.getOrCreateInstance(calendarTab).show();
            }
        });
    });
}());

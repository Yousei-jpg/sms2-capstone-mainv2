<?php
/**
 * SMS 2 - Class Schedule - Room Availability Checker (P16, mockup p35 + the two new mockups of 10 Dec 2026)
 *
 * Table: every room in a period of one weekday (Day + Time Block), filtered by room type, building and
 * seats, with its state (free, occupied, reserved by a special class, under maintenance) and why.
 * Weekly Use (?room=CODE): the room's week, Monday to Saturday.
 * Counts draft, submitted, approved and published rows, so a room shown free is free everywhere.
 *   Super Admin, Admin, Academic Officer: full (Admin roles also get 'Edit room').
 *   Staff, Faculty: view.
 * GET: day (1–6), time (now | day | HH:MM-HH:MM; from + to are still read, for links from other pages),
 *      type (room type name, empty or 'any' = all), building, seats, room (Weekly Use).
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Room Availability Checker';
$activeModule = 'scheduling';
$activePage   = 'room-availability-checker';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Room Availability Checker', 'url' => null],
];
$pageBannerIcon = 'ti-door';
$pageBannerDescription = 'Which rooms are free, occupied or reserved on a given day and time.';

schedPreflight('room-availability-checker');
$selfUrl = BASE_URL . '/modules/scheduling/pages/room-availability-checker.php';
$weekRoom = isset($_GET['room']) && schedAccess('room-availability-checker') !== null ? schedRoomByCode((string) $_GET['room']) : null;
if ($weekRoom) {
    $breadcrumbs = [
        ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
        ['label' => 'Room Availability Checker', 'url' => $selfUrl],
        ['label' => $weekRoom['code'] . ' weekly use', 'url' => null],
    ];
}
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('room-availability-checker');

// ---------------------------------------------------------------- the period and the filters
$open = SCHED_CAMPUS_OPEN;
$close = SCHED_CAMPUS_CLOSE;
$todayDay = (int) date('N', strtotime(schedToday()));
$nowHm = substr(schedNow(), 11, 5);
$nowOk = $todayDay <= 6 && $nowHm >= $open && $nowHm < $close;

// Time Block options: each time range of the term's blocks, with the days that use it.
$ranges = [];
foreach (schedTimeBlocks() as $b) {
    $key = $b['start_time'] . '-' . $b['end_time'];
    $ranges[$key] = array_values(array_unique(array_merge($ranges[$key] ?? [], $b['days'])));
}
uksort($ranges, static fn(string $x, string $y): int => strcmp($x, $y));

$errors = [];
$day = (int) ($_GET['day'] ?? ($todayDay <= 6 ? $todayDay : 1));
if ($day < 1 || $day > 6) {
    $errors[] = 'Choose a day from Monday to Saturday.';
    $day = $todayDay <= 6 ? $todayDay : 1;
}
$time = (string) ($_GET['time'] ?? '');
if ($time === '' && isset($_GET['from'], $_GET['to'])) {
    $time = (string) $_GET['from'] . '-' . (string) $_GET['to'];
}
if ($time === '') {
    $time = $nowOk && $day === $todayDay ? 'now' : 'day';
}
if ($time === 'now' && !$nowOk) {
    $time = 'day';
}
if ($time === 'now') {
    [$from, $to] = [$nowHm, schedHm(schedMinutes($nowHm) + 1)];
    $periodText = 'now (' . schedTime($nowHm) . ')';
} elseif ($time !== 'day' && preg_match('/^(\d{2}:\d{2})-(\d{2}:\d{2})$/', $time, $m) && $m[1] >= $open && $m[2] <= $close && $m[1] < $m[2]) {
    [$from, $to] = [$m[1], $m[2]];
    $periodText = schedTimeRange($from, $to);
} else {
    if ($time !== 'day') {
        $errors[] = 'That time is not in the list: the whole day is shown.';
    }
    $time = 'day';
    [$from, $to] = [$open, $close];
    $periodText = 'whole day';
}
$isCustom = !in_array($time, ['now', 'day'], true) && !isset($ranges[$time]);

$roomTypes = array_column(schedRoomTypes(), 'name');
$type = (string) ($_GET['type'] ?? '');
if (!in_array($type, $roomTypes, true)) {
    $type = '';   // '', 'any' or an unknown type: every type
}
$buildings = array_column(schedBuildings(), 'name');
$building = (string) ($_GET['building'] ?? '');
if (!in_array($building, $buildings, true)) {
    $building = '';
}
$seatsIn = trim((string) ($_GET['seats'] ?? ''));
$seats = $seatsIn === '' ? 0 : max(0, min(500, (int) $seatsIn));

$query = array_filter(['day' => $day, 'time' => $time, 'type' => $type, 'building' => $building, 'seats' => $seats ?: ''],
    static fn($v): bool => $v !== '' && $v !== null);
$tableUrl = $selfUrl . '?' . http_build_query($query);
$canEditRooms = schedCanEdit('room-management');
$sections = schedSectionRows();
$statusText = static fn(array $r): string => schedSectionStatusLabel($sections[$r['section']]['status'] ?? 'draft');
?>

<div class="sched-page">

<?php if ($weekRoom === null):
    // ---------------------------------------------------------------- the table
    $all = schedRoomStatuses($day, $from, $to);
    $list = array_values(array_filter($all, static fn(array $r): bool =>
        ($type === '' || $r['room_type'] === $type) && ($building === '' || $r['building'] === $building) && $r['capacity'] >= $seats));
    $count = array_count_values(array_column($list, 'state')) + ['free' => 0, 'occupied' => 0, 'reserved' => 0, 'closed' => 0];
    $suffix = $time === 'now' ? ' now' : '';
    $stateLabel = ['free' => 'Available', 'occupied' => 'Occupied', 'reserved' => 'Reserved', 'closed' => 'Closed'];
    $stateTone = ['free' => 'success', 'occupied' => 'danger', 'reserved' => 'warning', 'closed' => 'muted'];
    ?>
    <div class="row g-3">
        <?php foreach ([
            ['ti-door', count($list), 'Rooms', 'is-info'],
            ['ti-door-enter', $count['free'], 'Free' . $suffix, 'is-ok'],
            ['ti-users', $count['occupied'], 'Occupied' . $suffix, 'is-hard'],
            ['ti-alarm', $count['reserved'], 'Reserved' . $suffix, 'is-soft'],
        ] as [$icon, $n, $label, $tone]): ?>
            <div class="col-6 col-lg-3"><div class="sched-mini-stat <?= $tone ?>"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?><strong><?= (int) $n ?></strong><span><?= e($label) ?></span></div></div>
        <?php endforeach; ?>
    </div>

    <section class="card sched-card" aria-labelledby="sched-find-h">
        <div class="card-body">
            <h2 id="sched-find-h" class="visually-hidden">Search</h2>
            <form method="get" action="<?= e($selfUrl) ?>" class="row g-3 align-items-end sched-room-search">
                <div class="col-12 col-sm-6 col-md-4 col-xl">
                    <label class="form-label" for="fDay">Day</label>
                    <select class="form-select" id="fDay" name="day">
                        <?php for ($d = 1; $d <= 6; $d++): ?><option value="<?= $d ?>" <?= $d === $day ? 'selected' : '' ?>><?= SCHED_DAY_NAMES[$d] ?><?= $d === $todayDay ? ' (today)' : '' ?></option><?php endfor; ?>
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-md-4 col-xl-3">
                    <label class="form-label" for="fTime">Time Block</label>
                    <select class="form-select" id="fTime" name="time">
                        <?php if ($nowOk): ?><option value="now" <?= $time === 'now' ? 'selected' : '' ?>>Now (<?= e(schedTime($nowHm)) ?>)</option><?php endif; ?>
                        <option value="day" <?= $time === 'day' ? 'selected' : '' ?>>Whole day (<?= e(schedTimeRange($open, $close)) ?>)</option>
                        <?php if ($isCustom): ?><option value="<?= e($time) ?>" selected><?= e(schedTimeRange($from, $to)) ?> (asked)</option><?php endif; ?>
                        <?php foreach ($ranges as $key => $days): [$s, $eT] = explode('-', $key); ?>
                            <option value="<?= e($key) ?>" <?= $time === $key ? 'selected' : '' ?>><?= e(schedTimeRange($s, $eT)) ?> · <?= e(schedDaysShort($days)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl">
                    <label class="form-label" for="fType">Room Type</label>
                    <select class="form-select" id="fType" name="type">
                        <option value="">All</option>
                        <?php foreach ($roomTypes as $rt): ?><option <?= $rt === $type ? 'selected' : '' ?>><?= e($rt) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl">
                    <label class="form-label" for="fBuilding">Building</label>
                    <select class="form-select" id="fBuilding" name="building">
                        <option value="">All</option>
                        <?php foreach ($buildings as $bn): ?><option <?= $bn === $building ? 'selected' : '' ?>><?= e($bn) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label" for="fSeats">Min Seats</label>
                    <input class="form-control" type="number" id="fSeats" name="seats" min="0" max="500" placeholder="Any" value="<?= $seats ? (int) $seats : '' ?>">
                </div>
                <div class="col-6 col-md-4 col-xl-12 d-grid d-xl-flex justify-content-xl-end">
                    <button type="submit" class="btn btn-primary"><?= smsIcon('ti-search', ['aria-hidden' => 'true']) ?> Check Availability</button>
                </div>
            </form>
            <?php foreach ($errors as $msg): ?>
                <div class="alert alert-warning sched-alert mt-3 mb-0" role="alert"><?= e($msg) ?></div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card sched-card" aria-labelledby="sched-rooms-h">
        <div class="card-body">
            <div class="sched-card-head">
                <h2 id="sched-rooms-h"><?= smsIcon('ti-door', ['aria-hidden' => 'true']) ?> Rooms
                    <span class="sched-sub fw-normal"><?= e(SCHED_DAY_NAMES[$day]) ?>, <?= e($periodText) ?></span></h2>
            </div>
            <div class="table-responsive">
                <table class="table sched-table submodule-table" id="schedRoomList">
                    <thead><tr>
                        <th scope="col">No</th><th scope="col">Room</th><th scope="col">Type</th><th scope="col" class="text-end">Capacity</th>
                        <th scope="col">Building</th><th scope="col">Status</th><th scope="col">Details</th>
                        <th scope="col" class="text-end"><span class="visually-hidden">Weekly use</span></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($list as $i => $r):
                            $weekUrl = $selfUrl . '?' . http_build_query($query + ['room' => $r['code']]); ?>
                            <tr data-csv="<?= e((string) json_encode([$r['code'], $r['room_type'], $r['capacity'], $r['building'] . ', ' . schedFloor((int) $r['floor']), $stateLabel[$r['state']]])) ?>">
                                <td class="text-muted"><?= $i + 1 ?></td>
                                <td class="sched-code"><a href="<?= e($weekUrl) ?>"><?= e($r['code']) ?></a></td>
                                <td><?= e($r['room_type']) ?></td>
                                <td class="text-end"><?= (int) $r['capacity'] ?></td>
                                <td class="text-nowrap"><?= e($r['building']) ?>, <?= e(schedFloor((int) $r['floor'])) ?></td>
                                <td><span class="badge-sms badge-sms--<?= $stateTone[$r['state']] ?>"><?= $r['state'] === 'closed' ? e(SCHED_ROOM_STATUSES[$r['status']] ?? 'Closed') : $stateLabel[$r['state']] ?></span></td>
                                <td class="sched-room-detail">
                                    <?php if ($r['state'] === 'closed'): ?>
                                        <span>Not bookable<?= !empty($r['unavailable_until']) ? ' until ' . e(date('j M', strtotime($r['unavailable_until']))) : '' ?><?= !empty($r['note']) ? ': ' . e($r['note']) : '' ?>.</span>
                                    <?php elseif ($r['state'] === 'occupied'): ?>
                                        <?php foreach (array_slice($r['rows'], 0, 3) as $c): ?>
                                            <span><b class="text-danger"><?= e(schedTimeRange($c['start'], $c['end'])) ?></b> <?= e($c['section']) ?> · <?= e($c['subject']) ?> <?= e($c['subject_name']) ?> · <b><?= e($c['teacher']) ?></b> · <?= e($statusText($c)) ?></span>
                                        <?php endforeach; ?>
                                        <?php if (count($r['rows']) > 3): ?><span class="text-muted">+<?= count($r['rows']) - 3 ?> more: see the weekly use</span><?php endif; ?>
                                    <?php elseif ($r['state'] === 'reserved'): ?>
                                        <?php foreach ($r['reserved'] as $c): ?>
                                            <span>Reserved <b class="text-warning-emphasis"><?= e(schedTimeRange($c['start'], $c['end'])) ?></b> for <?= e($c['subject']) ?> <?= e($c['kind_label']) ?> (<?= e($c['group']) ?>) · <?= $c['status'] === 'approved' ? 'approved' : 'waiting for approval' ?></span>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span>No class occupies this room during the selected period.</span>
                                        <?php if ($time !== 'day'): ?><small class="text-muted">Free <?= $r['free_from'] === $open && $r['free_to'] === $close ? 'all day' : e(schedTimeRange($r['free_from'], $r['free_to'])) ?></small><?php endif; ?>
                                    <?php endif; ?>
                                    <?php foreach ($r['dated'] as $c): ?>
                                        <small class="text-muted"><?= smsIcon('ti-alarm', ['aria-hidden' => 'true']) ?> Reserved on <?= e(date('D, j M', strtotime($c['date']))) ?> only, <?= e(schedTimeRange($c['start'], $c['end'])) ?>: <?= e($c['subject']) ?> <?= e($c['kind_label']) ?></small>
                                    <?php endforeach; ?>
                                </td>
                                <td class="text-end"><a class="sched-icon-btn" href="<?= e($weekUrl) ?>" aria-label="Weekly use of <?= e($r['code']) ?>" title="Weekly use"><?= smsIcon('ti-calendar-week', ['aria-hidden' => 'true']) ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$list): ?>
                            <tr><td colspan="8" class="text-center text-muted py-4">No room has that type, building and number of seats. Try All or fewer seats.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="sched-table-foot">
                <span><?= count($list) ?> room<?= count($list) === 1 ? '' : 's' ?> · counts draft, submitted, approved and published rows, so a room shown free is free everywhere in the term</span>
                <button type="button" class="btn btn-link btn-sm p-0 sched-link" data-export-csv="#schedRoomList" data-filename="rooms-<?= e(strtolower(SCHED_DAY_SHORT[$day])) ?>-<?= e(str_replace([':', '-'], '', $from . $to)) ?>.csv"
                        data-columns="Room|Type|Capacity|Building|Status"<?= $list ? '' : ' disabled' ?>><?= smsIcon('ti-download', ['aria-hidden' => 'true']) ?> Export CSV</button>
            </div>
        </div>
    </section>

<?php else:
    // ---------------------------------------------------------------- one room's week
    $room = $weekRoom;
    $classes = array_values(array_filter(schedScheduleRows(), static fn(array $r): bool => $r['room'] === $room['code']));
    $specials = array_filter(schedSpecialClasses(), static fn(array $c): bool =>
        $c['room'] === $room['code'] && in_array($c['status'], ['submitted', 'approved'], true) && $c['start'] !== '');
    $weekly = array_values(array_filter($specials, static fn(array $c): bool => $c['date'] === null));
    $dated = array_values(array_filter($specials, static fn(array $c): bool => $c['date'] !== null && $c['date'] >= schedToday()));
    $grid = $classes;
    foreach ($weekly as $c) {
        $grid[] = ['days' => $c['days'], 'start' => $c['start'], 'end' => $c['end'], 'subject' => $c['subject'], 'subject_name' => $c['subject_name'] ?? '',
                   'section' => $c['group'], 'room' => $room['code'], 'teacher' => $c['teacher'], 'special' => $c];
    }
    $listRows = $grid;
    usort($listRows, static fn(array $a, array $b): int => [min($a['days']), $a['start']] <=> [min($b['days']), $b['start']]);
    ?>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a class="btn btn-light border btn-sm" href="<?= e($tableUrl) ?>"><?= smsIcon('ti-arrow-left', ['aria-hidden' => 'true']) ?> Back to Table</a>
        <?php if ($canEditRooms && schedPageUrl('room-management')): ?>
            <a class="btn btn-light border btn-sm ms-auto" href="<?= e((string) schedPageUrl('room-management')) ?>"><?= smsIcon('ti-pencil', ['aria-hidden' => 'true']) ?> Edit room</a>
        <?php endif; ?>
    </div>

    <section class="card sched-card" aria-labelledby="sched-week-h">
        <div class="card-body">
            <div class="sched-card-head">
                <h2 id="sched-week-h"><?= smsIcon('ti-calendar-week', ['aria-hidden' => 'true']) ?> <?= e($room['code']) ?> · Weekly Use</h2>
                <span class="sched-sub"><?= e($room['room_type']) ?> · <?= (int) $room['capacity'] ?> seats · <?= e($room['building']) ?>, <?= e(schedFloor((int) $room['floor'])) ?>
                    · <?= count($classes) ?> class<?= count($classes) === 1 ? '' : 'es' ?> a week</span>
            </div>
            <?php if ($room['status'] !== 'available'): ?>
                <div class="alert alert-warning sched-alert d-flex gap-2" role="status"><?= smsIcon('ti-tool', ['aria-hidden' => 'true']) ?>
                    <span><strong><?= e(SCHED_ROOM_STATUSES[$room['status']] ?? $room['status']) ?></strong><?= !empty($room['unavailable_until']) ? ' until ' . e(date('j M', strtotime($room['unavailable_until']))) : '' ?><?= !empty($room['note']) ? ': ' . e($room['note']) : '' ?>.
                        <?= $classes ? 'Its classes below must move to another room (see the Conflict Checker).' : '' ?></span></div>
            <?php endif; ?>
            <?php schedRenderWeekGrid($grid, [], 'Weekly use of ' . $room['code'] . ': ' . count($classes) . ' classes',
                static fn(array $c): string => ($c['subject_name'] ?? '') . ' · ' . $c['teacher'],
                static fn(array $c): string => isset($c['special']) ? 'reserved'
                    : (($sections[$c['section']]['status'] ?? '') === 'approved' ? 'published' : 'subj-0'),
                [], $day); ?>
            <div class="sched-legend mt-2">
                <span><i class="sched-room-key is-draft"></i>Draft / submitted class</span>
                <span><i class="sched-room-key is-approved"></i>Approved class</span>
                <span><i class="sched-room-key is-reserved"></i>Special class (reserved)</span>
            </div>
            <?php if ($dated): ?>
                <p class="small text-muted mt-2 mb-0"><?= smsIcon('ti-alarm', ['aria-hidden' => 'true']) ?> One-date reservations:
                    <?= e(implode('; ', array_map(static fn(array $c): string => date('D, j M', strtotime($c['date'])) . ' ' . schedTimeRange($c['start'], $c['end']) . ' ' . $c['subject'] . ' ' . $c['kind_label'], $dated))) ?>.</p>
            <?php endif; ?>
            <details class="mt-3">
                <summary class="small text-muted">Show as a table</summary>
                <div class="table-responsive mt-2">
                    <table class="table sched-table submodule-table" id="schedRoomWeek">
                        <thead><tr><th scope="col">Days</th><th scope="col">Time</th><th scope="col">Subject</th><th scope="col">Section / group</th><th scope="col">Teacher</th><th scope="col">Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($listRows as $c): ?>
                                <tr>
                                    <td><?= e(schedDaysShort($c['days'])) ?></td>
                                    <td class="text-nowrap"><?= e(schedTimeRange($c['start'], $c['end'])) ?></td>
                                    <td><?= e($c['subject']) ?> <span class="text-muted"><?= e($c['subject_name']) ?></span></td>
                                    <td><?= e($c['section']) ?></td>
                                    <td><?= e($c['teacher']) ?></td>
                                    <td><?= isset($c['special']) ? e($c['special']['kind_label']) . ', ' . ($c['special']['status'] === 'approved' ? 'approved' : 'waiting for approval') : e($statusText($c)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$listRows): ?><tr><td colspan="6" class="text-center text-muted py-3">No class uses this room yet.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    </section>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>

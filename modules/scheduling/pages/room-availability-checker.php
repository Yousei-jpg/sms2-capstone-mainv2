<?php
/**
 * SMS 2 - Class Schedule - Room Availability Checker (P16, mockup p35)
 *
 * Which rooms are free on a given day and time. Counts draft, submitted,
 * approved and published rows, so a room shown free is free everywhere.
 *   Super Admin, Admin, Academic Officer: full (Admin roles also get 'Edit room').
 *   Staff, Faculty: view.
 * GET: day (1–6), from, to (HH:MM), type (room type name, empty = any), seats, room (day view).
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
$pageBannerDescription = 'Which rooms are free on a given day and time.';

schedPreflight('room-availability-checker');
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('room-availability-checker');

// Times offered: 7:00 AM to 9:00 PM every 30 minutes.
$times = [];
for ($m = schedMinutes(SCHED_CAMPUS_OPEN); $m <= schedMinutes(SCHED_CAMPUS_CLOSE); $m += 30) {
    $times[] = schedHm($m);
}
$roomTypes = array_column(schedRoomTypes(), 'name');

// Read and check the search (defaults follow the mockup: Tuesday 1:00 – 2:30 PM, computer lab, 45 seats).
$day = (int) ($_GET['day'] ?? 2);
$from = (string) ($_GET['from'] ?? '13:00');
$to = (string) ($_GET['to'] ?? '14:30');
$type = (string) ($_GET['type'] ?? 'Computer lab');
$seats = (int) ($_GET['seats'] ?? 45);
$errors = [];
if ($day < 1 || $day > 6) { $errors[] = 'Choose a day from Monday to Saturday.'; $day = 2; }
if (!in_array($from, $times, true)) { $errors[] = 'Choose a start time from the list.'; $from = '13:00'; }
if (!in_array($to, $times, true)) { $errors[] = 'Choose an end time from the list.'; $to = '14:30'; }
if (schedMinutes($to) <= schedMinutes($from)) { $errors[] = 'The end time must be later than the start time.'; }
if ($type !== '' && !in_array($type, $roomTypes, true)) { $type = ''; }
$seats = max(0, min(500, $seats));

$free = $errors ? [] : schedFreeRooms($day, $from, $to, $type, $seats);
$closed = array_values(array_filter(schedRooms(), static fn(array $r): bool => $r['status'] !== 'available'));

// Room for the day view: the one asked for, else the first free room.
$roomCode = (string) ($_GET['room'] ?? '');
$room = $roomCode !== '' ? schedRoomByCode($roomCode) : null;
if ($room === null && $free) {
    $room = $free[0];
}
$selfUrl = BASE_URL . '/modules/scheduling/pages/room-availability-checker.php';
$query = ['day' => $day, 'from' => $from, 'to' => $to, 'type' => $type, 'seats' => $seats];
$canEditRooms = schedCanEdit('room-management');
$sections = schedSectionRows();
?>

<div class="sched-page">

<section class="card sched-card" aria-labelledby="sched-find-h">
    <div class="card-body">
        <div class="sched-card-head"><h2 id="sched-find-h"><?= smsIcon('ti-search', ['aria-hidden' => 'true']) ?> Find a free room</h2></div>
        <form method="get" action="<?= e($selfUrl) ?>" class="row g-3 align-items-end">
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="fDay">Day</label>
                <select class="form-select" id="fDay" name="day">
                    <?php for ($d = 1; $d <= 6; $d++): ?><option value="<?= $d ?>" <?= $d === $day ? 'selected' : '' ?>><?= SCHED_DAY_NAMES[$d] ?></option><?php endfor; ?>
                </select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="fFrom">From</label>
                <select class="form-select" id="fFrom" name="from">
                    <?php foreach ($times as $t): ?><option value="<?= $t ?>" <?= $t === $from ? 'selected' : '' ?>><?= e(schedTime($t)) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="fTo">To</label>
                <select class="form-select" id="fTo" name="to">
                    <?php foreach ($times as $t): ?><option value="<?= $t ?>" <?= $t === $to ? 'selected' : '' ?>><?= e(schedTime($t)) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="fType">Room type</label>
                <select class="form-select" id="fType" name="type">
                    <option value="">Any type</option>
                    <?php foreach ($roomTypes as $rt): ?><option <?= $rt === $type ? 'selected' : '' ?>><?= e($rt) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="fSeats">Min. seats</label>
                <input class="form-control" type="number" id="fSeats" name="seats" min="0" max="500" value="<?= (int) $seats ?>">
            </div>
            <div class="col-6 col-md-4 col-xl-2 d-grid">
                <button type="submit" class="btn btn-primary"><?= smsIcon('ti-search', ['aria-hidden' => 'true']) ?> Search</button>
            </div>
        </form>
        <?php foreach ($errors as $msg): ?>
            <div class="alert alert-warning sched-alert mt-3 mb-0" role="alert"><?= e($msg) ?></div>
        <?php endforeach; ?>
    </div>
</section>

<div class="row g-3">
    <div class="col-12 col-xl-5">
        <section class="card sched-card h-100" aria-labelledby="sched-free-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-free-h"><?= smsIcon('ti-door', ['aria-hidden' => 'true']) ?> Free rooms · <?= count($free) ?></h2>
                    <span class="sched-sub"><?= e(SCHED_DAY_NAMES[$day]) ?> <?= e(schedTimeRange($from, $to)) ?></span></div>
                <?php if (!$free): ?>
                    <p class="text-muted small mb-0"><?= $errors ? 'Fix the search to see free rooms.' : 'No room matches the search for the whole time range. Try another time, a smaller seat count or any room type.' ?></p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table sched-table submodule-table">
                            <thead><tr><th scope="col">Room</th><th scope="col">Type · building</th><th scope="col">Seats</th><th scope="col">Free from – to</th></tr></thead>
                            <tbody>
                                <?php foreach ($free as $r): $sel = $room && $room['code'] === $r['code']; ?>
                                    <tr class="<?= $sel ? 'is-selected' : '' ?>">
                                        <td class="sched-code"><a href="<?= e($selfUrl . '?' . http_build_query($query + ['room' => $r['code']])) ?>" <?= $sel ? 'aria-current="true"' : '' ?>><?= e($r['code']) ?></a></td>
                                        <td><?= e($r['room_type']) ?><small class="d-block text-muted"><?= e($r['building']) ?> <?= e(schedFloor((int) $r['floor'])) ?></small></td>
                                        <td><?= (int) $r['capacity'] ?></td>
                                        <td><span class="badge-sms badge-sms--success"><?= $r['free_from'] === SCHED_CAMPUS_OPEN && $r['free_to'] === SCHED_CAMPUS_CLOSE ? 'All day' : e(schedTimeRange($r['free_from'], $r['free_to'])) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <?php if ($closed): ?>
                    <p class="small text-muted mt-2 mb-0">Rooms under maintenance (<?= e(implode(', ', array_column($closed, 'code'))) ?>) are never listed.</p>
                <?php endif; ?>
            </div>
        </section>
    </div>
    <div class="col-12 col-xl-7">
        <section class="card sched-card h-100" aria-labelledby="sched-day-h">
            <div class="card-body">
                <?php if ($room === null): ?>
                    <div class="sched-card-head"><h2 id="sched-day-h"><?= smsIcon('ti-calendar-event', ['aria-hidden' => 'true']) ?> Room day view</h2></div>
                    <p class="text-muted small mb-0">Pick a room to see its day.</p>
                <?php else:
                    $bookings = schedRowsOn($day, null, $room['code']);
                    $startH = 7;
                    $endM = max(schedMinutes('18:00'), schedMinutes($to));
                    foreach ($bookings as $b) { $endM = max($endM, schedMinutes($b['end'])); }
                    $endH = (int) ceil($endM / 60);
                    $span = ($endH - $startH) * 60;
                    $pos = static fn(string $hm): float => round((schedMinutes($hm) - $startH * 60) / $span * 100, 3);
                    ?>
                    <div class="sched-card-head">
                        <h2 id="sched-day-h"><?= smsIcon('ti-calendar-event', ['aria-hidden' => 'true']) ?> <?= e($room['code']) ?> · <?= e(SCHED_DAY_NAMES[$day]) ?></h2>
                        <?php if ($canEditRooms && schedPageUrl('room-management')): ?>
                            <a class="btn btn-light btn-sm" href="<?= e((string) schedPageUrl('room-management')) ?>"><?= smsIcon('ti-pencil', ['aria-hidden' => 'true']) ?> Edit room</a>
                        <?php endif; ?>
                    </div>
                    <p class="small text-muted mt-n2"><?= e($room['room_type']) ?> · <?= (int) $room['capacity'] ?> seats · <?= e($room['building']) ?> <?= e(schedFloor((int) $room['floor'])) ?>
                        <?= $room['status'] !== 'available' ? ' · <strong class="text-warning">' . e(SCHED_ROOM_STATUSES[$room['status']] ?? $room['status']) . '</strong>' : '' ?></p>
                    <div class="sched-timeline" style="--sched-hours: <?= (int) ($endH - $startH) ?>" role="img" aria-label="<?= e($room['code'] . ' on ' . SCHED_DAY_NAMES[$day] . ': ' . (count($bookings) ? count($bookings) . ' classes' : 'no classes')) ?>">
                        <div class="sched-timeline-scale">
                            <?php for ($h = $startH; $h <= $endH; $h++): ?>
                                <span style="left: <?= $pos(sprintf('%02d:00', $h)) ?>%"><?= $h % 12 === 0 ? 12 : $h % 12 ?><?= $h < 12 ? 'a' : 'p' ?></span>
                            <?php endfor; ?>
                        </div>
                        <div class="sched-timeline-track">
                            <?php foreach ($bookings as $b):
                                $approved = in_array($sections[$b['section']]['status'] ?? '', ['approved'], true); ?>
                                <div class="sched-tl-item <?= $approved ? 'is-approved' : 'is-draft' ?>" style="left: <?= $pos($b['start']) ?>%; width: <?= round($pos($b['end']) - $pos($b['start']), 3) ?>%"
                                     title="<?= e($b['subject'] . ' · ' . $b['section'] . ' · ' . schedTimeRange($b['start'], $b['end']) . ' · ' . $b['teacher']) ?>">
                                    <strong><?= e($b['subject']) ?></strong> <span><?= e($b['section']) ?></span>
                                </div>
                            <?php endforeach; ?>
                            <?php if (!$errors): ?>
                                <div class="sched-tl-search" style="left: <?= $pos($from) ?>%; width: <?= round($pos($to) - $pos($from), 3) ?>%">Searched slot</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="sched-legend mt-2">
                        <span><i class="sched-tl-key is-draft"></i>Draft / submitted row</span>
                        <span><i class="sched-tl-key is-approved"></i>Approved row</span>
                        <span><i class="sched-tl-key is-search"></i>Searched slot</span>
                    </div>
                    <?php if ($bookings): ?>
                        <details class="mt-2 small">
                            <summary class="text-muted">Show as list</summary>
                            <ul class="mb-0 mt-1">
                                <?php foreach ($bookings as $b): ?>
                                    <li><?= e(schedTimeRange($b['start'], $b['end'])) ?> · <?= e($b['subject']) ?> · <?= e($b['section']) ?> · <?= e($b['teacher']) ?> (<?= e(schedSectionStatusLabel($sections[$b['section']]['status'] ?? 'draft')) ?>)</li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endif; ?>
                    <div class="alert alert-info sched-alert d-flex gap-2 mt-3 mb-0">
                        <?= smsIcon('ti-info-circle', ['aria-hidden' => 'true']) ?>
                        <span>Counts draft, submitted, approved and published rows, so a room shown free is free everywhere in the term.</span>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>

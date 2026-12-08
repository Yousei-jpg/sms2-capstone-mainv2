<?php
/**
 * SMS 2 - Class Schedule - Room Management (P09, mockup p19)
 *
 * Rooms, room types, capacity and status.
 * Super Admin and Admin: add and edit rooms. Academic Officer: view only.
 * Closing a room (Maintenance or Inactive) flags the draft rows that use it.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'Room Management';
$activeModule = 'scheduling';
$activePage   = 'room-management';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Room Management', 'url' => null],
];
$pageBannerIcon = 'ti-building';
$pageBannerDescription = 'Rooms, room types, capacity and status.';

schedPreflight('room-management');
schedHandlePost('room-management', ['save_room' => 'schedActSaveRoom']);
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('room-management');

$canEdit = schedCanEdit('room-management');
$rooms = schedRooms();
$types = schedRoomTypes();
$buildings = schedBuildings();

$lectureCount = count(array_filter($rooms, static fn(array $r): bool => $r['room_type'] === 'Lecture'));
$labCount = count(array_filter($rooms, static fn(array $r): bool => str_contains(strtolower($r['room_type']), 'lab')));
$closedCount = count(array_filter($rooms, static fn(array $r): bool => $r['status'] === 'under_repair'));
$statusLabel = static fn(string $s): string => SCHED_ROOM_STATUSES[$s] ?? ucfirst($s);
?>

<div class="sched-page">
<?php schedViewOnlyNotice('room-management'); ?>

<div class="row g-3">
    <?php foreach ([
        ['primary', 'ti-building', count($rooms), 'Rooms'],
        ['info', 'ti-presentation', $lectureCount, 'Lecture'],
        ['success', 'ti-device-desktop', $labCount, 'Labs'],
        ['warning', 'ti-tool', $closedCount, 'Maintenance'],
    ] as [$tone, $icon, $value, $label]): ?>
        <div class="col-6 col-xl-3">
            <section class="card stat-card sched-kpi <?= $tone ?> h-100">
                <div class="card-body d-flex align-items-center">
                    <div class="stat-icon me-3"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?></div>
                    <div>
                        <h4 class="mb-0 fw-bold"><?= (int) $value ?></h4>
                        <h6 class="text-muted mb-0 small"><?= e($label) ?></h6>
                    </div>
                </div>
            </section>
        </div>
    <?php endforeach; ?>
</div>

<section class="card sched-card" aria-labelledby="sched-rooms-h">
    <div class="card-body">
        <div class="sched-card-head">
            <h2 id="sched-rooms-h"><?= smsIcon('ti-door', ['aria-hidden' => 'true']) ?> Rooms</h2>
        </div>
        <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
            <div class="input-group" style="max-width: 20rem">
                <span class="input-group-text"><?= smsIcon('ti-search', ['aria-hidden' => 'true']) ?></span>
                <input type="search" class="form-control" placeholder="Search room, building or type" aria-label="Search room, building or type" data-sched-search="#schedRooms">
            </div>
            <?php if ($canEdit): ?>
                <button type="button" class="btn btn-primary" data-bs-toggle="offcanvas" data-bs-target="#schedRoomDrawer">
                    <?= smsIcon('ti-plus', ['aria-hidden' => 'true']) ?> Add Room
                </button>
            <?php endif; ?>
        </div>
        <div class="table-responsive">
            <table class="table sched-table submodule-table" id="schedRooms">
                <thead>
                    <tr>
                        <th scope="col">Room</th><th scope="col">Building</th><th scope="col">Type</th>
                        <th scope="col">Cap.</th><th scope="col">Status</th>
                        <?php if ($canEdit): ?><th scope="col"><span class="visually-hidden">Actions</span></th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rooms as $r):
                        $closed = $r['status'] !== 'available';
                        $search = strtolower($r['code'] . ' ' . $r['building'] . ' ' . $r['room_type']);
                        $roomJson = json_encode(array_intersect_key($r, array_flip(['id', 'code', 'building_id', 'floor', 'room_type_id', 'capacity', 'status', 'unavailable_until', 'note', 'draft_rows'])));
                        ?>
                        <tr data-search="<?= e($search) ?>"<?= $closed ? ' class="sched-row-flag"' : '' ?>>
                            <td class="sched-code"><?= e($r['code']) ?></td>
                            <td><?= e($r['building']) ?> · <?= e(schedFloor((int) $r['floor'])) ?></td>
                            <td><?= e($r['room_type']) ?></td>
                            <td><?= (int) $r['capacity'] ?></td>
                            <td>
                                <?= schedStatusBadge($statusLabel($r['status'])) ?>
                                <?php if ($closed && ($r['note'] !== '' || $r['unavailable_until'])): ?>
                                    <small class="text-muted d-block"><?= e(trim($r['note'] . ($r['unavailable_until'] ? ' · until ' . date('j M', strtotime($r['unavailable_until'])) : ''), ' ·')) ?></small>
                                <?php endif; ?>
                            </td>
                            <?php if ($canEdit): ?>
                                <td class="text-end">
                                    <button type="button" class="sched-icon-btn" data-bs-toggle="offcanvas" data-bs-target="#schedRoomDrawer"
                                            data-room="<?= e((string) $roomJson) ?>" title="Edit <?= e($r['code']) ?>" aria-label="Edit <?= e($r['code']) ?>">
                                        <?= smsIcon('ti-pencil', ['aria-hidden' => 'true']) ?>
                                    </button>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="sched-empty" hidden><td colspan="<?= $canEdit ? 6 : 5 ?>" class="text-center text-muted py-3">No room matches the search.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="sched-table-foot">
            <span><?= $canEdit ? 'Room codes must be unique. Closing a room removes it from the free-room lists.' : 'Rooms under maintenance are left out of the free-room lists.' ?></span>
            <span data-sched-count="#schedRooms" data-total="<?= count($rooms) ?>">Showing <?= count($rooms) ?> of <?= count($rooms) ?></span>
        </div>
    </div>
</section>
</div>

<?php if ($canEdit): ?>
<div class="offcanvas offcanvas-end" tabindex="-1" id="schedRoomDrawer" aria-labelledby="schedRoomDrawerTitle" style="width: min(30rem, 100vw)">
    <form method="post" action="" class="d-flex flex-column h-100" novalidate <?= schedFormMode('Preview only: room changes are not saved yet.') ?>>
        <div class="offcanvas-header border-bottom">
            <h2 class="offcanvas-title h5 d-flex align-items-center gap-2" id="schedRoomDrawerTitle">
                <?= smsIcon('ti-door', ['aria-hidden' => 'true']) ?> <span data-room-title>Edit Room</span>
            </h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body">
            <?= csrfField() ?>
            <?= schedActionField('save_room') ?>
            <input type="hidden" name="room_id" value="">
            <div class="row g-3">
                <div class="col-6">
                    <label class="form-label" for="rCode">Room code <span class="text-danger">*</span></label>
                    <input class="form-control" id="rCode" name="code" maxlength="20" required autocomplete="off">
                </div>
                <div class="col-6">
                    <label class="form-label" for="rCap">Capacity <span class="text-danger">*</span></label>
                    <input class="form-control" type="number" id="rCap" name="capacity" min="1" max="500" required>
                </div>
                <div class="col-8">
                    <label class="form-label" for="rBldg">Building <span class="text-danger">*</span></label>
                    <select class="form-select" id="rBldg" name="building_id" required>
                        <option value="">Choose…</option>
                        <?php foreach ($buildings as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-4">
                    <label class="form-label" for="rFloor">Floor</label>
                    <input class="form-control" type="number" id="rFloor" name="floor" min="0" max="20">
                </div>
                <div class="col-12">
                    <label class="form-label" for="rType">Type <span class="text-danger">*</span></label>
                    <select class="form-select" id="rType" name="room_type_id" required>
                        <option value="">Choose…</option>
                        <?php foreach ($types as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="rStatus">Status</label>
                    <select class="form-select" id="rStatus" name="status">
                        <?php foreach (SCHED_ROOM_STATUSES as $value => $label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12" data-room-until hidden>
                    <label class="form-label" for="rUntil">Unavailable until</label>
                    <input class="form-control" type="date" id="rUntil" name="unavailable_until">
                    <div class="form-text">Leave empty when the end date is not known.</div>
                </div>
                <div class="col-12">
                    <label class="form-label" for="rNote">Note</label>
                    <textarea class="form-control" id="rNote" name="note" rows="3" maxlength="255" placeholder="e.g. Aircon repair"></textarea>
                </div>
            </div>
            <div class="alert alert-warning sched-alert d-flex gap-2 mt-3" data-room-warning hidden>
                <?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
                <div>
                    <span data-room-warning-text></span>
                    <div class="mt-1" data-room-affected-link><?= schedPageLink('conflict-checker', 'View affected drafts') ?></div>
                </div>
            </div>
        </div>
        <div class="offcanvas-footer border-top p-3 d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-light" data-bs-dismiss="offcanvas">Cancel</button>
            <button type="submit" class="btn btn-primary"><?= smsIcon('ti-device-floppy', ['aria-hidden' => 'true']) ?> <span data-room-submit>Save room</span></button>
        </div>
    </form>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>

<?php
/**
 * P07 Overview, Admin dashboard (Dashboards and AI screen 04). Included by index.php for the
 * Admin (full) and the Super Admin (view only). index.php computes $adm (schedOverviewAdminData())
 * before the layout so Export CSV can use it too.
 *   1 Scorecards: room use, computer lab use, rooms under maintenance, rows flagged by setup changes
 *   2 Heatmap: share of open rooms booked per day and hour (cell → Room Availability Checker)
 *   3 Use by room type    4 Next-term forecast (AI, demand model)    5 Rule-based insights
 * Below: the setup checklist and the term deadlines (the Admin's tasks).
 */
$use = $adm['use'];
$map = $adm['map'];
$fc = $adm['forecast'];
$rooms = schedRooms();
$repair = array_values(array_filter($rooms, static fn(array $r): bool => $r['status'] === 'under_repair'));
$flags = schedSetupFlags();
$checklist = schedSetupChecklist();
$allDone = !in_array(false, array_column($checklist, 'done'), true);
$setup = schedDeadline('setup_data');
$activeBlocks = array_values(array_filter(schedTimeBlocks(), static fn(array $b): bool => (int) $b['is_active'] === 1));
$roomsRepair = count($repair);
$roomsUrl = schedPageUrl('room-management');
$conflictUrl = schedPageUrl('conflict-checker');

// Heatmap cells: share of open rooms booked, each linked to the Room Availability Checker.
$hours = array_keys($map['cells'][1] ?? []);
$colLabels = [];
foreach ($hours as $h) {
    $colLabels[$h] = ($h % 12 ?: 12) . ($h < 12 ? 'a' : 'p');
}
$rowLabels = [];
$cells = [];
$openRooms = max(1, $map['open_rooms']);
foreach ($map['cells'] as $d => $byHour) {
    $rowLabels[$d] = SCHED_DAY_SHORT[$d];
    foreach ($byHour as $h => $codes) {
        $n = count($codes);
        $pct = (int) round($n / $openRooms * 100);
        $from = sprintf('%02d:00', $h);
        $to = sprintf('%02d:00', $h + 1);
        $title = SCHED_DAY_SHORT[$d] . ' ' . schedTimeRange($from, $to);
        $text = $n === 0 ? 'no room booked' : $n . ' of ' . $map['open_rooms'] . ' rooms (' . $pct . '%): ' . implode(', ', $codes);
        $cells[$d][$h] = ['value' => $n / $openRooms, 'label' => $n ? $pct . '%' : '', 'title' => $title, 'text' => $text,
            'aria' => $title . ': ' . $text, 'url' => schedPageUrl('room-availability-checker', ['day' => $d, 'from' => $from, 'to' => $to, 'type' => 'any', 'seats' => 0])];
        // type 'any' is not a room type, so the checker searches every type.
    }
}
$insightLink = [
    'peak' => schedPageLink('room-availability-checker', 'Room Availability Checker'),
    'closed' => schedPageLink('room-management', 'Room Management'),
    'evening' => schedPageLink('time-block-customizer', 'Time Block Customizer'),
    'blocks' => schedPageLink('time-block-customizer', 'Time Block Customizer'),
];
$groupRows = static fn(array $groups, callable $pct): array => array_map(
    static fn(string $g, array $x): array => ['label' => $g . ' (' . $x['rooms'] . ')', 'value' => $pct($x), 'display' => $pct($x) . '%'],
    array_keys($groups), array_values($groups));
?>

<?php if ($setup !== null && !$allDone): ?>
    <div class="alert alert-warning sched-alert d-flex gap-2" role="status">
        <?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true']) ?>
        <span><strong><?= e($termLabel) ?></strong> is open. Setup data <?= $daysLeft($setup['due_date']) < 0 ? 'was' : 'is' ?> due
            <strong><?= e(schedShortDate($setup['due_date'])) ?></strong>: finish the open tasks in the setup checklist below.</span>
    </div>
<?php endif; ?>

<div class="sched-dash-toolbar">
    <span class="badge rounded-pill text-bg-light border"><?= smsIcon('ti-calendar', ['aria-hidden' => 'true']) ?> <?= e($termLabel) ?></span>
    <a class="btn btn-sm btn-outline-primary" href="?export=csv" download>
        <?= smsIcon('ti-download', ['aria-hidden' => 'true']) ?> Export CSV
    </a>
</div>

<!-- 1. Scorecards -->
<div class="row g-3">
    <?php
    $tiles = [
        ['ti-building', 'info', $use['all']['pct'] . '%', 'Room use', $adm['note_all'], $adm['spark_all'], null],
        ['ti-device-desktop', 'primary', $use['groups']['Computer labs']['pct'] . '%', 'Computer lab use', $adm['note_labs'], $adm['spark_labs'], null],
        ['ti-tool', 'warning', (string) $roomsRepair, 'Rooms under maintenance',
            $repair ? implode(', ', array_map(static fn(array $r): string => $r['code'] . ($r['unavailable_until'] ? ' until ' . date('j M', strtotime($r['unavailable_until'])) : ''), $repair)) : 'none',
            null, $roomsUrl ? [$roomsUrl, 'Room Management'] : null],
        ['ti-alert-triangle', 'danger', (string) $flags['flagged'], 'Rows flagged by setup changes',
            $flags['flagged'] ? 'need a new room · ' . $flags['detail'] : $flags['detail'], null, $conflictUrl && $flags['flagged'] ? [$conflictUrl, 'Conflict Checker'] : null],
    ];
    foreach ($tiles as [$icon, $kind, $value, $label, $note, $spark, $go]): ?>
        <div class="col-12 col-sm-6 col-xl-3">
            <section class="card sched-card sched-kpi <?= e($kind) ?> h-100">
                <div class="card-body d-flex align-items-start gap-3">
                    <span class="stat-icon flex-shrink-0" style="width:2.6rem;height:2.6rem"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?></span>
                    <div class="flex-grow-1">
                        <div class="small text-muted"><?= e($label) ?></div>
                        <div class="d-flex align-items-end justify-content-between gap-2">
                            <div class="sched-dash-value <?= $kind === 'danger' && $value !== '0' ? 'text-danger' : '' ?>"><?= e($value) ?></div>
                            <?= $spark ?? '' ?>
                        </div>
                        <div class="sched-kpi-note"><?= e($note) ?></div>
                        <?php if ($go): ?><a class="small fw-semibold" href="<?= e($go[0]) ?>"><?= e($go[1]) ?></a><?php endif; ?>
                    </div>
                </div>
            </section>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3">
    <!-- 2. Heatmap -->
    <div class="col-12 col-xl-8">
        <section class="card sched-card h-100" aria-labelledby="sched-ov-heat-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-ov-heat-h"><?= smsIcon('ti-grid-dots', ['aria-hidden' => 'true']) ?> Rooms in use by day and hour</h2>
                        <span class="sched-sub">Share of the <?= (int) $map['open_rooms'] ?> open rooms booked · draft to approved rows</span>
                    </div>
                </div>
                <?= schedHeatmap('schedRoomHeat', $rowLabels, $colLabels, $cells, 'Share of the ' . $map['open_rooms'] . ' open rooms booked, Monday to Saturday, by hour') ?>
                <div class="sched-heat-legend"><span>0%</span><i aria-hidden="true"></i><span>100%</span>
                    <span class="ms-2">Hover or focus a cell for the rooms booked; open it to find a free room.</span></div>
            </div>
        </section>
    </div>
    <!-- 3. Use by room type -->
    <div class="col-12 col-xl-4">
        <section class="card sched-card h-100" aria-labelledby="sched-ov-type-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-ov-type-h"><?= smsIcon('ti-chart-bar', ['aria-hidden' => 'true']) ?> Use by room type</h2>
                        <span class="sched-sub">Booked hours ÷ open hours, Mon–Sat, <?= e(schedTimeRange(SCHED_CAMPUS_OPEN, SCHED_CAMPUS_CLOSE)) ?></span>
                    </div>
                </div>
                <?= schedBarList($groupRows($use['groups'], static fn(array $x): int => $x['pct']), 'of open hours booked', 100) ?>
                <p class="small mt-3 mb-1"><strong>All rooms together: <?= (int) $use['all']['pct'] ?>%</strong>
                    <span class="text-muted">(<?= e(number_format($use['all']['booked'], 0)) ?> of <?= e(number_format($use['all']['open'], 0)) ?> hours a week)</span></p>
                <?php if ($flags['flagged']): ?>
                    <p class="small text-muted mb-0">Rows in a closed room are left out until they get another room.</p>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<div class="row g-3">
    <!-- 4. Next-term forecast -->
    <div class="col-12 col-xl-5">
        <section class="card sched-card h-100" aria-labelledby="sched-ov-fc-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-ov-fc-h"><?= smsIcon('ti-crystal-ball', ['aria-hidden' => 'true']) ?> Next term: rooms needed</h2>
                        <span class="sched-sub"><?= e($adm['forecast_term']) ?> · from the section demand forecast</span>
                    </div>
                    <span class="badge rounded-pill text-bg-light border"><?= smsIcon('ti-brain', ['aria-hidden' => 'true']) ?> AI · Demand v<?= (int) $adm['demand_version'] ?></span>
                </div>
                <?php if ($fc === null): ?>
                    <p class="text-muted mb-0">No forecast yet. The Super Admin trains the demand model in AI Model Training.</p>
                <?php else: ?>
                    <p class="mb-1"><span class="sched-dash-big"><?= (int) $fc['total'] ?></span> sections forecast <span class="text-muted">(range <?= (int) $fc['low'] ?>–<?= (int) $fc['high'] ?>)</span></p>
                    <p class="small text-muted mb-3"><?= (int) $fc['last_year'] ?> in <?= e($adm['forecast_last_year_label']) ?> · <?= (int) $adm['sections_now'] ?> this term</p>
                    <?= schedBarList($groupRows($fc['groups'], static fn(array $x): int => $x['pct']), 'of open hours needed', 100) ?>
                    <p class="small mt-3 mb-1"><strong>All rooms together: <?= (int) $fc['all'] ?>%</strong></p>
                    <p class="small text-muted mb-1">Room hours of <?= e($adm['forecast_last_year_label']) ?>, scaled to the forecast, over the rooms open by the end of this term<?= $repair ? ' (' . e(implode(', ', array_column($repair, 'code'))) . ' included: back before then)' : '' ?>.</p>
                    <?php if (schedPageUrl('ai-model-training') !== null): ?>
                        <?= schedPageLink('ai-model-training', 'Model details', 'sched-link small', ['model' => 'demand']) ?>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </section>
    </div>
    <!-- 5. Insights -->
    <div class="col-12 col-xl-7">
        <section class="card sched-card h-100" aria-labelledby="sched-ov-ins-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-ov-ins-h"><?= smsIcon('ti-bulb', ['aria-hidden' => 'true']) ?> Insights</h2>
                        <span class="sched-sub">Computed from this term's rows</span>
                    </div>
                    <span class="badge rounded-pill text-bg-light border">Rule-based</span>
                </div>
                <?php if (!$adm['insights']): ?>
                    <p class="text-muted small mb-0">Nothing stands out today.</p>
                <?php else: ?>
                    <ul class="sched-insights">
                        <?php foreach ($adm['insights'] as $i): ?>
                            <li class="is-<?= e($i['tone']) ?>"><?= smsIcon($i['icon'], ['aria-hidden' => 'true']) ?>
                                <span><?= e($i['text']) ?><?php if (($insightLink[$i['key']] ?? '') !== ''): ?> <small class="d-block mt-1"><?= $insightLink[$i['key']] ?></small><?php endif; ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-xl-5">
        <section class="card sched-card h-100" aria-labelledby="sched-checklist-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-checklist-h"><?= smsIcon('ti-list-check', ['aria-hidden' => 'true']) ?> Setup checklist</h2>
                </div>
                <ul class="sched-checklist">
                    <?php foreach ($checklist as $item):
                        $detail = $item['detail'];
                        if ($detail === null && $item['page'] === 'time-block-customizer') {
                            $detail = count($activeBlocks) . ' blocks for the term';
                        } elseif ($detail === null && $item['page'] === 'room-management') {
                            $detail = count($rooms) . ' rooms · ' . $roomsRepair . ' under maintenance';
                        }
                        ?>
                        <li>
                            <?= smsIcon($item['done'] ? 'ti-circle-check-filled' : 'ti-circle-dashed', ['class' => 'sched-check' . ($item['done'] ? '' : ' is-open'), 'aria-hidden' => 'true']) ?>
                            <div class="flex-grow-1">
                                <strong><?= e($item['task']) ?> <span class="visually-hidden"><?= $item['done'] ? '(done)' : '(not done)' ?></span></strong>
                                <small><?= e((string) $detail) ?></small>
                            </div>
                            <?= schedPageLink($item['page'], 'Open ' . $item['page_label']) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </section>
    </div>
    <div class="col-12 col-xl-7">
        <?php require __DIR__ . '/term-deadlines.php'; ?>
    </div>
</div>

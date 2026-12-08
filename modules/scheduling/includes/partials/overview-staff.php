<?php
/**
 * P07 Overview, Staff dashboard (Dashboards and AI screen 05). Included by index.php for Staff.
 * Own sections only (assigned to the signed-in Staff member).
 *   1 Scorecards: my sections, submitted or approved (with a bar), returned to me, days to deadline
 *   2 Pace graph: sections submitted or approved each day against the straight pace needed
 *   3 Rule-based insights   4 Return risk (AI, section features only)   5 Teacher suggestions (AI)
 * Below: my sections table (filter by status), returned to me with the comment, quick links.
 */
$me = schedCurrentStaffName();
$due = schedDeadline('staff_drafts');
$sections = schedMySections();
$statusOrder = ['Draft', 'Submitted', 'Returned', 'Approved', 'Not started'];
$statusCounts = array_fill_keys($statusOrder, 0);
foreach ($sections as $s) { $statusCounts[$s['status']] = ($statusCounts[$s['status']] ?? 0) + 1; }
$returned = schedReturnedToMe();
$rows = schedSectionRows();
$mine = array_filter($rows, static fn(array $s): bool => $s['assigned_to'] === $me);
$total = count($mine);
$done = count(array_filter($mine, static fn(array $s): bool => in_array($s['status'], ['submitted', 'approved'], true)));
$donePct = $total ? (int) round($done / $total * 100) : 0;
$programs = array_values(array_unique(array_column($mine, 'program')));
$years = array_values(array_unique(array_column($mine, 'year_level')));
sort($years);
$yearText = implode(' and ', array_map(static fn(int $y): string => strtolower(str_replace(' Year', '', schedYearLabel($y))), $years)) . ' year';
$pace = schedMyPace();
$insights = schedStaffInsights();
$models = schedAiModels();
$riskModel = $models['return_risk'] ?? null;
$matchModel = $models['teacher_match'] ?? null;
$riskOn = $riskModel !== null && $riskModel['status'] === 'active';
$matchOn = $matchModel !== null && $matchModel['status'] === 'active';
$aiBadge = static fn(array $m, bool $low = false): string => '<span class="badge rounded-pill text-bg-light border">' . smsIcon('ti-brain', ['aria-hidden' => 'true'])
    . ' AI · ' . e($m['short']) . ' v' . (int) $m['version'] . ($low ? ' · low data' : '') . '</span>';
$submittedUrl = schedPageUrl('submitted-drafts');

// Return risk: my drafts and returned sections, Medium or High first.
$scores = schedReturnRiskScores();
$atRisk = [];
$low = 0;
foreach ($mine as $code => $s) {
    if (!in_array($s['status'], ['draft', 'returned'], true) || !isset($scores[$code])) {
        continue;
    }
    if ($scores[$code] >= SCHED_RISK_MEDIUM) {
        $atRisk[$code] = $scores[$code];
    } else {
        $low++;
    }
}
arsort($atRisk);

// Teacher suggestions for my empty rows that are still empty.
$teachers = schedTeachers();
$subjects = schedSubjects();
$emptyNow = [];
foreach (schedUnassignedRows() as $u) {
    $emptyNow[$u['section'] . '|' . $u['subject']] = true;
}
$suggestions = array_values(array_filter(schedTeacherSuggestions(), static fn(array $g): bool =>
    isset($mine[$g['section']], $emptyNow[$g['section'] . '|' . $g['subject']])));

// Pace graph points and its table.
$points = [];
if ($pace !== null) {
    $i = 0;
    $n = count($pace['days']);
    foreach ($pace['days'] as $d => $v) {
        $ts = strtotime($d);
        $points[] = ['label' => $i === 0 || $i === $n - 1 ? date('j M', $ts) : ($i % 3 === 0 && $i < $n - 2 ? date('j', $ts) : ''),
                     'tip' => date('D j M', $ts), 'value' => $v['done'], 'ref' => $v['needed']];
        $i++;
    }
}
$paceTip = static fn(array $p): string => ($p['value'] !== null ? $p['value'] . ' done' . ($p['tip'] === date('D j M', strtotime(schedToday())) ? ' so far' : '') . ' · ' : '')
    . 'pace needs about ' . (int) round($p['ref']);
$insightLink = [
    'todo' => schedPageLink('section-assignment-tool', 'Section Assignment Tool'),
    'pace' => '',
    'returns' => schedPageLink('submitted-drafts', 'Submitted Drafts'),
    'reason' => '',
];
?>

<div class="sched-dash-toolbar">
    <span class="badge rounded-pill text-bg-light border"><?= smsIcon('ti-calendar', ['aria-hidden' => 'true']) ?> <?= e($termLabel) ?></span>
    <?php if (($toolUrl = schedPageUrl('section-assignment-tool')) !== null): ?>
        <a class="btn btn-sm btn-primary" href="<?= e($toolUrl) ?>"><?= smsIcon('ti-edit', ['aria-hidden' => 'true']) ?> Section Assignment Tool</a>
    <?php endif; ?>
</div>

<!-- 1. Scorecards -->
<div class="row g-3">
    <?php
    $left = $due ? (int) round((strtotime($due['due_date']) - strtotime(schedToday())) / 86400) : null;
    echo schedDashTile('ti-users-group', 'primary', (string) $total, 'My sections', implode(', ', $programs) . ', ' . $yearText);
    echo schedDashTile('ti-send', 'success', $done . ' of ' . $total, 'Submitted or approved', $donePct . '% done', null, null,
        '<div class="progress mt-1" style="height:6px" role="progressbar" aria-label="Submitted or approved" aria-valuenow="' . $donePct . '" aria-valuemin="0" aria-valuemax="100">'
        . '<div class="progress-bar bg-success" style="width:' . $donePct . '%"></div></div>');
    echo schedDashTile('ti-arrow-back-up', 'danger', (string) count($returned), 'Returned to me',
        $returned ? implode(', ', array_column($returned, 'code')) . ' · see comment' : 'nothing returned',
        null, $returned && $submittedUrl ? [$submittedUrl, 'Submitted Drafts'] : null);
    echo schedDashTile('ti-calendar-event', 'warning', $left === null ? '—' : (string) max(0, $left), 'Days to deadline',
        $due === null ? 'no deadline set' : ($left < 0 ? 'past due · ' : '') . schedShortDate($due['due_date']));
    ?>
</div>

<div class="row g-3">
    <!-- 2. Pace graph -->
    <div class="col-12 col-xl-7">
        <section class="card sched-card h-100" aria-labelledby="sched-ov-pace-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-ov-pace-h"><?= smsIcon('ti-chart-line', ['aria-hidden' => 'true']) ?> My sections vs the pace needed</h2>
                        <span class="sched-sub">Submitted or approved, counted each day</span>
                    </div>
                    <?php if ($pace !== null): ?><?= schedChartToggle('schedPaceChart', 'schedPaceTable') ?><?php endif; ?>
                </div>
                <?php if ($pace === null): ?>
                    <p class="text-muted mb-0">The pace shows once the setup and Staff deadlines are set.</p>
                <?php else: ?>
                    <div class="sched-legend mb-1" aria-hidden="true">
                        <span><i class="is-line"></i>Submitted or approved</span>
                        <span><i class="is-dashed"></i>Pace needed for <?= e(date('j M', strtotime($pace['end']))) ?></span>
                    </div>
                    <?= schedLineChart('schedPaceChart', $points, ['partial_last' => true, 'tip' => $paceTip,
                        'ref_label' => $pace['total'] . ' by ' . date('j M', strtotime($pace['end'])),
                        'aria' => 'My sections submitted or approved each day from ' . date('j M', strtotime($pace['start'])) . ', against the straight pace to all '
                            . $pace['total'] . ' by ' . date('j M', strtotime($pace['end'])) . '. Today: ' . $pace['done'] . ' done, about ' . (int) round($pace['needed_today']) . ' needed']) ?>
                    <?php $dropped = array_filter($mine, static fn(array $s): bool => $s['status'] === 'returned' && $s['reviewed_at'] !== null
                        && substr($s['reviewed_at'], 0, 10) >= $pace['start'] && substr($s['reviewed_at'], 0, 10) <= schedToday());
                    if ($dropped): ?>
                        <p class="small text-muted mb-0 mt-2">A returned section stops counting on the day it is returned:
                            <?= e(implode(', ', array_map(static fn(string $c, array $s): string => $c . ' on ' . date('j M', strtotime($s['reviewed_at'])), array_keys($dropped), $dropped))) ?>.</p>
                    <?php endif; ?>
                    <div id="schedPaceTable" class="table-responsive sched-chart-table" hidden>
                        <table class="table table-sm sched-table mb-0">
                            <caption class="visually-hidden">Sections submitted or approved each day and the pace needed</caption>
                            <thead><tr><th scope="col">Day</th><th scope="col" class="text-end">Submitted or approved</th><th scope="col" class="text-end">Pace needed</th></tr></thead>
                            <tbody>
                                <?php foreach ($pace['days'] as $d => $v): ?>
                                    <tr><td><?= e(date('D, j M', strtotime($d))) ?><?= $d === schedToday() ? ' <small class="text-muted">(today)</small>' : '' ?></td>
                                        <td class="text-end fw-semibold"><?= $v['done'] === null ? '—' : (int) $v['done'] ?></td>
                                        <td class="text-end"><?= e(number_format($v['needed'], 1)) ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
    <!-- 3. Insights -->
    <div class="col-12 col-xl-5">
        <section class="card sched-card h-100" aria-labelledby="sched-ov-sins-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-ov-sins-h"><?= smsIcon('ti-bulb', ['aria-hidden' => 'true']) ?> Insights</h2>
                        <span class="sched-sub">From my drafts and the reviews</span>
                    </div>
                    <span class="badge rounded-pill text-bg-light border">Rule-based</span>
                </div>
                <?php if (!$insights): ?>
                    <p class="text-muted small mb-0">Nothing stands out today.</p>
                <?php else: ?>
                    <ul class="sched-insights">
                        <?php foreach ($insights as $ins): ?>
                            <li class="is-<?= e($ins['tone']) ?>"><?= smsIcon($ins['icon'], ['aria-hidden' => 'true']) ?>
                                <span><?= e($ins['text']) ?><?php if (($insightLink[$ins['key']] ?? '') !== ''): ?> <small class="d-block mt-1"><?= $insightLink[$ins['key']] ?></small><?php endif; ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<div class="row g-3">
    <!-- 4. Return risk -->
    <div class="col-12 col-xl-7">
        <section class="card sched-card h-100" aria-labelledby="sched-ov-risk-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-ov-risk-h"><?= smsIcon('ti-shield-half', ['aria-hidden' => 'true']) ?> Check before you submit</h2>
                        <span class="sched-sub">Chance the Academic Officer returns the section</span>
                    </div>
                    <?= $riskModel ? $aiBadge($riskModel, schedAiModelLowData($riskModel)) : '' ?>
                </div>
                <?php if (!$riskOn): ?>
                    <p class="text-muted small mb-0">The return-risk model is switched off.</p>
                <?php elseif (!$atRisk): ?>
                    <p class="text-muted small mb-0">None of your drafts is at Medium or High risk.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm sched-table mb-2">
                            <thead><tr><th scope="col">Section</th><th scope="col">Return risk</th><th scope="col">Why</th><th scope="col"><span class="visually-hidden">Action</span></th></tr></thead>
                            <tbody>
                                <?php foreach ($atRisk as $code => $pct):
                                    $level = schedRiskLevel($pct);
                                    $why = schedSectionRiskReasons($code);
                                    $hasHard = $why && str_starts_with($why[0], 'Open hard conflict'); ?>
                                    <tr>
                                        <td class="sched-code text-nowrap"><?= e($code) ?><?= $mine[$code]['status'] === 'returned' ? ' ' . schedStatusBadge('Returned') : '' ?></td>
                                        <td class="text-nowrap"><span class="sched-ai-status <?= $level === 'High' ? 'is-off' : 'is-low' ?>"><?= e($level) ?> · <?= (int) $pct ?>%</span></td>
                                        <td class="small sched-risk-why"><?= e(implode('; ', array_slice($why, 0, 2)) ?: 'No single cause stands out.') ?><?= $hasHard ? ' <strong>Fix the hard conflict first.</strong>' : '' ?></td>
                                        <td class="text-end text-nowrap"><?= schedPageLink('section-assignment-tool', 'Open', 'sched-link', ['section' => $code]) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <?php if ($riskOn): ?>
                    <p class="small text-muted mb-0"><?= $low ? $low . ' other draft' . ($low === 1 ? ' is' : 's are') . ' Low (under ' . SCHED_RISK_MEDIUM . '%). ' : '' ?>The model looks at the section's rows and conflicts only, never at who encoded it.<?= schedAiModelLowData($riskModel) ? ' It shows "low data" until ' . number_format($riskModel['rows_recommended']) . ' reviewed sections exist (' . number_format($riskModel['rows']) . ' so far).' : '' ?></p>
                <?php endif; ?>
            </div>
        </section>
    </div>
    <!-- 5. Teacher suggestions -->
    <div class="col-12 col-xl-5">
        <section class="card sched-card h-100" aria-labelledby="sched-ov-sug-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-ov-sug-h"><?= smsIcon('ti-user-search', ['aria-hidden' => 'true']) ?> Teacher suggestions</h2>
                        <span class="sched-sub">Top teachers for an empty row</span>
                    </div>
                    <?= $matchModel ? $aiBadge($matchModel) : '' ?>
                </div>
                <?php if (!$matchOn): ?>
                    <p class="text-muted small mb-0">The teacher-match model is switched off.</p>
                <?php elseif (!$suggestions): ?>
                    <p class="text-muted small mb-0">No empty row to suggest for.</p>
                <?php else: ?>
                    <?php foreach ($suggestions as $g):
                        $subj = $subjects[$g['subject']] ?? ['name' => $g['subject'], 'units' => 0];
                        $over = array_filter($teachers, static fn(array $t): bool => in_array($g['subject'], $t['subjects'], true)
                            && $t['load_units'] + $subj['units'] > $t['max_units']); ?>
                        <p class="mb-2">Empty row: <strong><?= e($g['section']) ?> · <?= e($g['subject']) ?></strong> <?= e($subj['name']) ?></p>
                        <ul class="sched-suggest">
                            <?php foreach ($g['candidates'] as [$tid, $match, $termsTaught]):
                                $t = $teachers[$tid];
                                $after = $t['load_units'] + $subj['units'];
                                $why = 'Qualified; ' . ($termsTaught ? 'taught ' . $g['subject'] . ' in ' . $termsTaught . ' term' . ($termsTaught === 1 ? '' : 's') : 'not taught it before')
                                    . '; ' . $t['load_units'] . ' → ' . $after . ' of ' . $t['max_units'] . ' units' . ($after === $t['max_units'] ? ', at the limit' : ''); ?>
                                <li>
                                    <div class="d-flex justify-content-between gap-2 align-items-baseline">
                                        <strong><?= e($t['name']) ?></strong>
                                        <span class="text-nowrap fw-semibold"><?= (int) $match ?>% match</span>
                                    </div>
                                    <small class="text-muted d-block"><?= e($why) ?></small>
                                    <?= schedPageLink('section-assignment-tool', 'Open the row', 'sched-link small', ['section' => $g['section']]) ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($over): ?>
                            <p class="small text-muted mb-1"><?= e(implode(' and ', array_column($over, 'name'))) ?> <?= count($over) === 1 ? 'is' : 'are' ?> qualified but would pass the unit limit, so <?= count($over) === 1 ? 'is' : 'are' ?> not suggested.</p>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <p class="small text-muted mb-0">Suggestions only: picking one still runs the live conflict check.</p>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-xl-8">
        <section class="card sched-card h-100" aria-labelledby="sched-my-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-my-h"><?= smsIcon('ti-users-group', ['aria-hidden' => 'true']) ?> My sections (<?= count($sections) ?>)</h2>
                </div>
                <div class="sched-chips mb-3" data-sched-filter="#schedMySections" role="group" aria-label="Filter by status">
                    <button type="button" class="sched-chip" data-filter="all" aria-pressed="true">All<span class="sched-chip-count"><?= count($sections) ?></span></button>
                    <?php foreach ($statusCounts as $st => $n): ?>
                        <button type="button" class="sched-chip" data-filter="<?= e(strtolower(str_replace(' ', '-', $st))) ?>" aria-pressed="false"><?= e($st) ?><span class="sched-chip-count"><?= $n ?></span></button>
                    <?php endforeach; ?>
                </div>
                <div class="table-responsive">
                    <table class="table sched-table submodule-table" id="schedMySections">
                        <thead>
                            <tr><th scope="col">Section</th><th scope="col">Year</th><th scope="col">Clean rows</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Action</span></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sections as $s): ?>
                                <tr data-group="<?= e(strtolower(str_replace(' ', '-', $s['status']))) ?>"<?= $s['status'] === 'Returned' ? ' class="sched-row-flag"' : '' ?>>
                                    <td class="sched-code"><?= e($s['code']) ?></td>
                                    <td><?= e($s['year_level']) ?></td>
                                    <td><?= (int) $s['rows_done'] ?> / <?= (int) $s['rows_total'] ?></td>
                                    <td><?= schedStatusBadge($s['status']) ?></td>
                                    <td class="text-end"><?= schedPageLink('section-assignment-tool', 'Open', 'sched-link', ['section' => $s['code']]) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="sched-empty" hidden><td colspan="5" class="text-center text-muted py-3">No sections with this status.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="sched-table-foot">
                    <span>Clean rows = rows with no hard conflict.</span>
                    <span data-sched-count="#schedMySections" data-total="<?= count($sections) ?>">Showing <?= count($sections) ?> of <?= count($sections) ?></span>
                </div>
            </div>
        </section>
    </div>
    <div class="col-12 col-xl-4 d-flex flex-column gap-3">
        <section class="card sched-card" aria-labelledby="sched-ret-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-ret-h"><?= smsIcon('ti-arrow-back-up', ['aria-hidden' => 'true']) ?> Returned to me</h2>
                </div>
                <?php if ($returned === []): ?>
                    <p class="text-muted small mb-0">Nothing returned. Sections the Academic Officer sends back appear here with the comment.</p>
                <?php endif; ?>
                <?php foreach ($returned as $r): ?>
                    <div class="sched-return mb-2">
                        <div class="d-flex align-items-center gap-2"><strong><?= e($r['code']) ?></strong> <?= schedStatusBadge('Returned') ?></div>
                        <small class="text-muted"><?= e($r['reviewer']) ?> · <?= e(date('j M', strtotime($r['returned_on']))) ?></small>
                        <blockquote>“<?= e($r['comment']) ?>”</blockquote>
                        <?= schedPageLink('submitted-drafts', 'Open in Submitted Drafts') ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="card sched-card" aria-labelledby="sched-quick-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-quick-h"><?= smsIcon('ti-bolt', ['aria-hidden' => 'true']) ?> Quick links</h2>
                </div>
                <div class="d-grid gap-2">
                    <?php foreach ([['special-class-scheduling', 'ti-star', 'New special class'], ['room-availability-checker', 'ti-door', 'Find a free room']] as [$slug, $icon, $label]):
                        $url = schedPageUrl($slug); ?>
                        <?php if ($url !== null): ?>
                            <a class="btn btn-light sched-quick" href="<?= e($url) ?>"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?> <?= e($label) ?></a>
                        <?php else: ?>
                            <span class="btn btn-light sched-quick disabled" aria-disabled="true" title="This page is not built yet"><?= smsIcon($icon, ['aria-hidden' => 'true']) ?> <?= e($label) ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    </div>
</div>

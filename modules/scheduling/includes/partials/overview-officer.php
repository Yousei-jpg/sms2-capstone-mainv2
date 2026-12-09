<?php
/**
 * P07 Overview, Academic Officer dashboard (Dashboards and AI screens 06 and 07). Included by
 * index.php for the Academic Officer (full) and the Registrar (view only, Overview tab only).
 * Two tabs, ?tab=ai for the second; both read the same data.
 *   Overview:    1 scorecards (waiting, hard conflicts, approved, review time, publish readiness)
 *                2 sent vs reviewed (running totals, 14 days)   3 faculty teaching load
 *                4 open conflicts by type   5 rule-based insights   + progress by program, deadlines
 *   AI insights: 1 check these first (return risk)   2 sections needed next term (demand)
 *                3 teacher match for empty rows   4 how AI is used here
 */
$aiTabAllowed = schedRole() === 'academic_officer';
$tab = $aiTabAllowed && ($_GET['tab'] ?? '') === 'ai' ? 'ai' : 'overview';
$models = schedAiModels();
$aiOn = static fn(string $key): bool => ($models[$key]['status'] ?? '') === 'active';
$aiBadge = static fn(string $key): string => isset($models[$key]) ? '<span class="badge rounded-pill text-bg-light border">' . smsIcon('ti-brain', ['aria-hidden' => 'true'])
    . ' AI · ' . e(schedAiModelLabel($models[$key])) . (schedAiModelLowData($models[$key]) ? ' · low data' : '') . '</span>' : '';
$items = schedReviewItems();
$waitingSections = count(array_filter($items, static fn(array $i): bool => $i['status'] === 'submitted' && $i['kind'] === 'section'));
$waitingSpecial = count(array_filter($items, static fn(array $i): bool => $i['status'] === 'submitted' && $i['kind'] === 'special'));
?>

<div class="sched-dash-toolbar">
    <span class="badge rounded-pill text-bg-light border"><?= smsIcon('ti-calendar', ['aria-hidden' => 'true']) ?> <?= e($termLabel) ?></span>
</div>

<?php if ($aiTabAllowed): ?>
    <nav class="sched-tabs" aria-label="Overview views">
        <?php foreach (['overview' => ['ti-layout-dashboard', 'Overview'], 'ai' => ['ti-brain', 'AI insights']] as $key => [$icon, $label]): ?>
            <a class="sched-tab" href="<?= e((string) schedPageUrl('overview', $key === 'ai' ? ['tab' => 'ai'] : [])) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>>
                <?= smsIcon($icon, ['aria-hidden' => 'true']) ?> <?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>

<?php if ($tab === 'overview'):
    $counts = schedSectionCounts();
    $conflicts = schedConflictCounts();
    $ready = schedPublishReadiness();
    $publish = schedDeadline('publishing');
    $avg = schedAverageReviewDays();
    $stats = schedReturnStats();
    $approvedPct = $counts['total'] ? (int) round($counts['approved'] / $counts['total'] * 100) : 0;
    $go = static fn(string $slug, string $label): ?array => ($u = schedPageUrl($slug)) !== null ? [$u, $label] : null;
    $col = 'col-12 col-sm-6 col-xl';

    $flow = schedReviewFlow();
    $points = [];
    $i = 0;
    $n = count($flow);
    foreach ($flow as $d => $v) {
        $ts = strtotime($d);
        $points[] = ['label' => $i === 0 || $i === $n - 1 ? date('j M', $ts) : ($i % 2 === 0 && $i < $n - 2 ? date('j', $ts) : ''),
                     'tip' => date('D j M', $ts), 'value' => $v['submitted'], 'ref' => $v['reviewed']];
        $i++;
    }
    $last = end($flow);
    $flowTip = static fn(array $p): string => $p['value'] . ' sent · ' . $p['ref'] . ' reviewed · ' . ($p['value'] - $p['ref']) . ' waiting';

    $load = schedFacultyLoadGroups();
    $over = [];
    foreach ($load as $g) { if ($g['over']) { $over = array_merge($over, $g['names']); } }
    $loadRows = array_map(static fn(string $label, array $g): array => ['label' => $label, 'value' => $g['count'], 'tone' => $g['over'] && $g['count'] ? 'danger' : ''],
        array_keys($load), array_values($load));

    $byType = schedOpenConflictsByType();
    $typeRows = array_map(static fn(string $type, array $c): array => [
        'label' => $c['name'] . ($c['severity'] === 'soft' ? ' (soft)' : ''), 'value' => $c['count'],
        'tone' => $c['severity'] === 'soft' ? 'muted' : '', 'url' => schedPageUrl('conflict-checker', ['type' => $type])], array_keys($byType), array_values($byType));

    $insights = schedOfficerInsights();
    $insightLink = [
        'pace' => '',
        'load' => schedPageLink('teacher-schedule-mapping', 'Teacher Schedule Mapping'),
        'review' => schedPageLink('approval-queue', 'Approval Queue'),
        'absences' => schedPageLink('substitute-assignment-tracker', 'Substitute Assignment Tracker'),
    ];
    ?>

    <!-- 1. Scorecards -->
    <div class="row g-3">
        <?php
        echo schedDashTile('ti-inbox', 'primary', (string) ($waitingSections + $waitingSpecial), 'Waiting for you',
            $waitingSections . ' section' . ($waitingSections === 1 ? '' : 's') . ' · ' . $waitingSpecial . ' special class' . ($waitingSpecial === 1 ? '' : 'es'),
            null, $go('approval-queue', 'Approval Queue'), '', $col);
        echo schedDashTile('ti-circle-x', 'danger', (string) $conflicts['hard'], 'Hard conflicts', '+ ' . $conflicts['soft'] . ' soft warning' . ($conflicts['soft'] === 1 ? '' : 's'),
            null, $go('conflict-checker', 'Conflict Checker'), '', $col);
        echo schedDashTile('ti-circle-check', 'success', $counts['approved'] . ' / ' . $counts['total'], 'Approved', $approvedPct . '% of sections', null, null,
            '<div class="progress mt-1" style="height:6px" role="progressbar" aria-label="Sections approved" aria-valuenow="' . $approvedPct . '" aria-valuemin="0" aria-valuemax="100">'
            . '<div class="progress-bar bg-success" style="width:' . $approvedPct . '%"></div></div>', $col);
        echo schedDashTile('ti-clock-hour-4', 'info', $avg ? $avg['days'] . ' days' : '—', 'Average review time',
            ($avg ? $avg['reviews'] . ' review' . ($avg['reviews'] === 1 ? '' : 's') . ' this term' : 'No review yet') . ($stats['avg_review_days'] !== null ? ' · ' . $stats['avg_review_days'] . ' in ' . $stats['label'] : ''),
            null, null, '', $col);
        echo schedDashTile('ti-speakerphone', 'warning', $ready['passing'] . ' / ' . $ready['total'], 'Publish readiness',
            'checks passing' . ($publish ? ' · due ' . schedShortDate($publish['due_date']) : ''), null, $go('publish-schedule', 'Publish Schedule'), '', $col);
        ?>
    </div>

    <div class="row g-3">
        <!-- 2. Sent vs reviewed -->
        <div class="col-12 col-xl-7">
            <section class="card sched-card h-100" aria-labelledby="sched-ov-flow-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <div>
                            <h2 id="sched-ov-flow-h"><?= smsIcon('ti-chart-line', ['aria-hidden' => 'true']) ?> Sent for review vs reviewed</h2>
                            <span class="sched-sub">Sections and special classes, running totals, last 14 days</span>
                        </div>
                        <?= schedChartToggle('schedFlowChart', 'schedFlowTable') ?>
                    </div>
                    <div class="sched-legend mb-1" aria-hidden="true">
                        <span><i class="is-line"></i>Sent for review</span>
                        <span><i class="is-dashed"></i>Reviewed (approved or returned)</span>
                    </div>
                    <?= schedLineChart('schedFlowChart', $points, ['partial_last' => true, 'tip' => $flowTip, 'ref_label' => $last['reviewed'] . ' reviewed',
                        'aria' => 'Items sent for review and items reviewed, running totals over the last 14 days. Today: ' . $last['submitted'] . ' sent, '
                            . $last['reviewed'] . ' reviewed, ' . ($last['submitted'] - $last['reviewed']) . ' waiting']) ?>
                    <p class="small text-muted mb-0 mt-2">The gap between the lines is what waits for you: <?= (int) ($last['submitted'] - $last['reviewed']) ?> today. When it widens, the queue is growing.</p>
                    <div id="schedFlowTable" class="table-responsive sched-chart-table" hidden>
                        <table class="table table-sm sched-table mb-0">
                            <caption class="visually-hidden">Items sent for review and reviewed, running totals</caption>
                            <thead><tr><th scope="col">Day</th><th scope="col" class="text-end">Sent</th><th scope="col" class="text-end">Reviewed</th><th scope="col" class="text-end">Waiting</th></tr></thead>
                            <tbody>
                                <?php foreach ($flow as $d => $v): ?>
                                    <tr><td><?= e(date('D, j M', strtotime($d))) ?><?= $d === schedToday() ? ' <small class="text-muted">(today)</small>' : '' ?></td>
                                        <td class="text-end fw-semibold"><?= (int) $v['submitted'] ?></td><td class="text-end"><?= (int) $v['reviewed'] ?></td>
                                        <td class="text-end"><?= (int) ($v['submitted'] - $v['reviewed']) ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </div>
        <!-- 3. Faculty teaching load -->
        <div class="col-12 col-xl-5">
            <section class="card sched-card h-100" aria-labelledby="sched-ov-load-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <div>
                            <h2 id="sched-ov-load-h"><?= smsIcon('ti-scale', ['aria-hidden' => 'true']) ?> Faculty teaching load</h2>
                            <span class="sched-sub">Teachers by units this term · <?= count(schedTeachers()) ?> teachers</span>
                        </div>
                    </div>
                    <?= schedBarList($loadRows, 'teachers') ?>
                    <?php if ($over): ?>
                        <p class="small mb-0 mt-3"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true', 'class' => 'text-danger']) ?>
                            <strong>Over the limit:</strong> <?= e(implode(', ', $over)) ?>. Publishing stays blocked until they are within it.
                            <span class="d-block mt-1"><?= schedPageLink('teacher-schedule-mapping', 'Teacher Schedule Mapping') ?></span></p>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>

    <div class="row g-3">
        <!-- 4. Open conflicts by type -->
        <div class="col-12 col-xl-6">
            <section class="card sched-card h-100" aria-labelledby="sched-ov-ctype-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <div>
                            <h2 id="sched-ov-ctype-h"><?= smsIcon('ti-alert-octagon', ['aria-hidden' => 'true']) ?> Open conflicts by type</h2>
                            <span class="sched-sub"><?= (int) $conflicts['hard'] ?> hard · <?= (int) $conflicts['soft'] ?> soft · a bar opens the Conflict Checker</span>
                        </div>
                    </div>
                    <?php if (!$typeRows): ?>
                        <p class="text-muted small mb-0">No open conflicts.</p>
                    <?php else: ?>
                        <?= schedBarList($typeRows, 'open') ?>
                        <div class="sched-legend mt-3" aria-hidden="true">
                            <span><i class="is-primary-swatch"></i>Hard: blocks approval</span>
                            <span><i class="is-muted-swatch"></i>Soft: needs a reason</span>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
        <!-- 5. Insights -->
        <div class="col-12 col-xl-6">
            <section class="card sched-card h-100" aria-labelledby="sched-ov-oins-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <div>
                            <h2 id="sched-ov-oins-h"><?= smsIcon('ti-bulb', ['aria-hidden' => 'true']) ?> Insights</h2>
                            <span class="sched-sub">Deadline risk, load balance and review speed</span>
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
        <div class="col-12 col-xl-7">
            <section class="card sched-card h-100" aria-labelledby="sched-prog-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <h2 id="sched-prog-h"><?= smsIcon('ti-chart-bar', ['aria-hidden' => 'true']) ?> Progress by program</h2>
                        <span class="sched-sub"><?= (int) $counts['approved'] ?> of <?= (int) $counts['total'] ?> sections approved</span>
                    </div>
                    <?php
                    $segments = [
                        'approved' => ['sched-seg-approved', 'Approved'],
                        'submitted' => ['sched-seg-submitted', 'Submitted'],
                        'draft_or_returned' => ['sched-seg-draft', 'Draft / returned'],
                        'not_started' => ['sched-seg-none', 'Not started'],
                    ];
                    foreach (schedProgramProgress() as $p):
                        $title = $p['program'] . ': ' . $p['approved'] . ' approved, ' . $p['submitted'] . ' submitted, '
                            . $p['draft_or_returned'] . ' draft or returned, ' . $p['not_started'] . ' not started';
                        ?>
                        <div class="sched-progress-row">
                            <span class="sched-prog-name"><?= e($p['program']) ?></span>
                            <div class="sched-stack" role="img" aria-label="<?= e($title) ?>" title="<?= e($title) ?>">
                                <?php foreach ($segments as $key => [$class, $segLabel]):
                                    if ((int) $p[$key] === 0) { continue; } ?>
                                    <span class="<?= $class ?>" style="width: <?= round($p[$key] / max(1, $p['total']) * 100, 2) ?>%"></span>
                                <?php endforeach; ?>
                            </div>
                            <span class="sched-prog-note"><?= (int) $p['approved'] ?> of <?= (int) $p['total'] ?> approved</span>
                        </div>
                    <?php endforeach; ?>
                    <div class="sched-legend mt-3" aria-hidden="true">
                        <?php foreach ($segments as [$class, $segLabel]): ?>
                            <span><i class="<?= $class ?>"></i><?= e($segLabel) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <details class="mt-2 small">
                        <summary class="text-muted">Show as table</summary>
                        <table class="table sched-table mt-2">
                            <thead><tr><th scope="col">Program</th><th scope="col">Sections</th><th scope="col">Approved</th><th scope="col">Submitted</th><th scope="col">Draft / returned</th><th scope="col">Not started</th></tr></thead>
                            <tbody>
                                <?php foreach (schedProgramProgress() as $p): ?>
                                    <tr><td class="sched-code"><?= e($p['program']) ?></td><td><?= (int) $p['total'] ?></td><td><?= (int) $p['approved'] ?></td><td><?= (int) $p['submitted'] ?></td><td><?= (int) $p['draft_or_returned'] ?></td><td><?= (int) $p['not_started'] ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </details>
                </div>
            </section>
        </div>
        <div class="col-12 col-xl-5">
            <?php $hideOwner = true; require __DIR__ . '/term-deadlines.php'; ?>
        </div>
    </div>

<?php else:
    // ---------------------------------------------------------------- AI insights tab
    $riskOn = $aiOn('return_risk');
    $ranked = schedWaitingRanked();
    if (!$riskOn) {
        // Without the model: hard conflicts first, then the order they were sent.
        usort($ranked, static fn(array $a, array $b): int => [$b['hard'] > 0, $a['submitted_at']] <=> [$a['hard'] > 0, $b['submitted_at']]);
    }
    $top = array_slice($ranked, 0, 5);
    $chip = static fn(string $level): string => match ($level) {
        'Fix first', 'High' => 'is-off', 'Medium' => 'is-low', 'Low' => 'is-active', default => '',
    };

    $fc = schedSectionForecast();
    $now = array_count_values(array_column(schedSectionRows(), 'program'));
    $fcRows = [];
    $fcTotal = [0, 0, 0, 0];
    foreach ($fc['programs'] as $prog => [$p, $lo, $hi]) {
        $cur = $now[$prog] ?? 0;
        $fcRows[] = ['label' => $prog, 'value' => $p, 'low' => $lo, 'high' => $hi, 'compare' => $cur,
                     'aria' => $prog . ': forecast ' . $p . ' section' . ($p === 1 ? '' : 's') . ', likely ' . $lo . ' to ' . $hi . '; this term ' . $cur];
        $fcTotal = [$fcTotal[0] + $p, $fcTotal[1] + $lo, $fcTotal[2] + $hi, $fcTotal[3] + $cur];
    }
    $fcTerm = 'AY ' . $fc['term']['academic_year'] . ' · ' . $fc['term']['semester'] . ' Semester';

    $cov = schedTeacherMatchCoverage();
    $emptySections = count(array_unique(array_column(schedUnassignedRows(), 'section')));
    $covParts = [
        'strong' => ['Strong match', SCHED_MATCH_STRONG . '% or more', 'is-strong'],
        'fair' => ['Fair match', SCHED_MATCH_FAIR . '–' . (SCHED_MATCH_STRONG - 1) . '%', 'is-fair'],
        'weak' => ['Weak match', 'under ' . SCHED_MATCH_FAIR . '%', 'is-weak'],
        'none' => ['No candidate', 'no qualified teacher under the limit', 'is-none'],
    ];
    $autoUrl = schedPageUrl('section-assignment-tool');
    $modelUrl = schedPageUrl('ai-model-training');
    ?>

    <div class="row g-3">
        <!-- 1. Check these first -->
        <div class="col-12 col-xl-7">
            <section class="card sched-card h-100" aria-labelledby="sched-ai-first-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <div>
                            <h2 id="sched-ai-first-h"><?= smsIcon('ti-list-numbers', ['aria-hidden' => 'true']) ?> Check these first</h2>
                            <span class="sched-sub"><?= count($ranked) ?> waiting item<?= count($ranked) === 1 ? '' : 's' ?> ranked by return risk<?= count($ranked) > 5 ? ' · top 5' : '' ?></span>
                        </div>
                        <?= $aiBadge('return_risk') ?>
                    </div>
                    <?php if (!$ranked): ?>
                        <p class="text-muted small mb-0">Nothing is waiting for review.</p>
                    <?php else: ?>
                        <?php if (!$riskOn): ?><p class="small text-muted">The return-risk model is switched off: items are listed in the order they were sent.</p><?php endif; ?>
                        <div class="table-responsive">
                            <table class="table table-sm sched-table sched-ai-first-table mb-2">
                                <thead><tr><th scope="col">#</th><th scope="col">Waiting item</th><th scope="col">Return risk</th><th scope="col">Main reason</th><th scope="col"><span class="visually-hidden">Action</span></th></tr></thead>
                                <tbody>
                                    <?php foreach ($top as $k => $w): ?>
                                        <tr>
                                            <td class="text-muted"><?= $k + 1 ?></td>
                                            <td><span class="sched-code"><?= e($w['kind'] === 'section' ? $w['code'] : $w['title']) ?></span>
                                                <small class="text-muted d-block"><?= e($w['kind'] === 'section' ? 'Section' : 'Special class') ?> · sent <?= e(date('j M', strtotime($w['submitted_at']))) ?></small></td>
                                            <td class="text-nowrap"><?php if ($w['level'] === 'Fix first' || ($riskOn && $w['risk'] !== null)): ?>
                                                <span class="sched-ai-status <?= $chip($w['level']) ?>"><?= e($w['level']) ?><?= $w['level'] !== 'Fix first' ? ' · ' . (int) $w['risk'] . '%' : '' ?></span>
                                            <?php else: ?><span class="small text-muted">Not scored</span><?php endif; ?></td>
                                            <td class="small sched-risk-why"><?= e($w['reason']) ?></td>
                                            <td class="text-end text-nowrap"><?= schedPageLink('approval-queue', 'Review', 'sched-link', ['item' => $w['key']]) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="small text-muted mb-0">Items with a hard conflict always come first (a rule, not AI). Special classes are not scored; they follow, oldest first.
                            Risk only changes the order: you still decide.<?php if (count($ranked) > 5): ?> <?= count($ranked) - 5 ?> more wait<?= count($ranked) - 5 === 1 ? 's' : '' ?> in the <?= schedPageLink('approval-queue', 'Approval Queue') ?><?php endif; ?></p>
                    <?php endif; ?>
                </div>
            </section>
        </div>
        <!-- 2. Sections needed next term -->
        <div class="col-12 col-xl-5">
            <section class="card sched-card h-100" aria-labelledby="sched-ai-demand-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <div>
                            <h2 id="sched-ai-demand-h"><?= smsIcon('ti-chart-dots', ['aria-hidden' => 'true']) ?> Sections needed next term</h2>
                            <span class="sched-sub"><?= e($fcTerm) ?><?= $fcRows ? ' · ' . $fcTotal[0] . ' forecast vs ' . $fcTotal[3] . ' now' : '' ?></span>
                        </div>
                        <?= $aiBadge($fc['model']) ?>
                    </div>
                    <?php if (!$aiOn($fc['model'])): ?>
                        <p class="text-muted small mb-0">The demand model is switched off.</p>
                    <?php elseif (!$fcRows): ?>
                        <p class="text-muted small mb-0">No forecast yet: the demand model has not predicted next term.</p>
                    <?php else: ?>
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2 flex-wrap">
                            <div class="sched-legend" aria-hidden="true">
                                <span><i class="is-ring"></i>This term</span>
                                <span><i class="is-dot"></i>Forecast</span>
                                <span><i class="is-band"></i>Likely range</span>
                            </div>
                            <?= schedChartToggle('schedDemandPlot', 'schedDemandTable') ?>
                        </div>
                        <?= schedRangePlot('schedDemandPlot', $fcRows) ?>
                        <div id="schedDemandTable" class="table-responsive sched-chart-table" hidden>
                            <table class="table table-sm sched-table mb-0">
                                <caption class="visually-hidden">Sections needed next term per program</caption>
                                <thead><tr><th scope="col">Program</th><th scope="col" class="text-end">This term</th><th scope="col" class="text-end">Forecast</th><th scope="col" class="text-end">Likely range</th></tr></thead>
                                <tbody>
                                    <?php foreach ($fcRows as $r): ?>
                                        <tr><td class="sched-code"><?= e($r['label']) ?></td><td class="text-end"><?= (int) $r['compare'] ?></td><td class="text-end fw-semibold"><?= (int) $r['value'] ?></td><td class="text-end"><?= (int) $r['low'] ?>–<?= (int) $r['high'] ?></td></tr>
                                    <?php endforeach; ?>
                                    <tr class="fw-semibold"><td>Total</td><td class="text-end"><?= $fcTotal[3] ?></td><td class="text-end"><?= $fcTotal[0] ?></td><td class="text-end"><?= $fcTotal[1] ?>–<?= $fcTotal[2] ?></td></tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="small text-muted mb-0 mt-2">Total likely range <?= $fcTotal[1] ?>–<?= $fcTotal[2] ?> sections. Plan rooms and teachers for the upper end.</p>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>

    <div class="row g-3">
        <!-- 3. Teacher match for empty rows -->
        <div class="col-12 col-xl-7">
            <section class="card sched-card h-100" aria-labelledby="sched-ai-match-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <div>
                            <h2 id="sched-ai-match-h"><?= smsIcon('ti-user-search', ['aria-hidden' => 'true']) ?> Teacher match for empty rows</h2>
                            <span class="sched-sub"><?= (int) $cov['total'] ?> row<?= $cov['total'] === 1 ? '' : 's' ?> in <?= $emptySections ?> section<?= $emptySections === 1 ? '' : 's' ?> still have no teacher</span>
                        </div>
                        <?= $aiBadge('teacher_match') ?>
                    </div>
                    <?php if (!$aiOn('teacher_match')): ?>
                        <p class="text-muted small mb-0">The teacher-match model is switched off.</p>
                    <?php elseif ($cov['total'] === 0): ?>
                        <p class="text-muted small mb-0">Every row has a teacher.</p>
                    <?php else: ?>
                        <div class="sched-cover-bar" role="img" aria-label="<?= e(implode(', ', array_map(static fn(string $k): string => $cov[$k] . ' ' . strtolower($covParts[$k][0]), array_keys($covParts)))) ?>">
                            <?php foreach ($covParts as $k => [$label, $range, $class]): if (!$cov[$k]) { continue; } ?>
                                <span class="<?= $class ?>" style="width:<?= round($cov[$k] / $cov['total'] * 100, 2) ?>%"></span>
                            <?php endforeach; ?>
                        </div>
                        <ul class="sched-cover-list">
                            <?php foreach ($covParts as $k => [$label, $range, $class]): ?>
                                <li><i class="<?= $class ?>" aria-hidden="true"></i><strong><?= (int) $cov[$k] ?></strong> <span><?= e($label) ?> <small class="text-muted">(<?= e($range) ?>)</small></span></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($cov['none_rows']): ?>
                            <p class="small mb-2"><?= smsIcon('ti-alert-triangle', ['aria-hidden' => 'true', 'class' => 'text-warning']) ?>
                                <?= e(implode('; ', array_map(static fn(string $sub, array $secs): string => $sub . ' (' . implode(', ', $secs) . ')', array_keys($cov['none_rows']), $cov['none_rows']))) ?>:
                                no qualified teacher stays under the unit limit. Consider an overload request or a new hire.</p>
                        <?php endif; ?>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <?php if ($autoUrl !== null): ?>
                                <a class="btn btn-sm btn-primary" href="<?= e($autoUrl) ?>"><?= smsIcon('ti-wand', ['aria-hidden' => 'true']) ?> Run Auto-Assign with matches</a>
                            <?php endif; ?>
                            <small class="text-muted">Match % looks at one row at a time. Auto-Assign uses it as a preference, shares out each teacher's free units and never breaks a hard rule.</small>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
        <!-- 4. How AI is used here -->
        <div class="col-12 col-xl-5">
            <section class="card sched-card h-100" aria-labelledby="sched-ai-rules-h">
                <div class="card-body">
                    <div class="sched-card-head">
                        <div>
                            <h2 id="sched-ai-rules-h"><?= smsIcon('ti-shield-check', ['aria-hidden' => 'true']) ?> How AI is used here</h2>
                            <span class="sched-sub">Shown to every user who sees an AI result</span>
                        </div>
                    </div>
                    <ul class="sched-insights">
                        <li class="is-info"><?= smsIcon('ti-user-check', ['aria-hidden' => 'true']) ?><span><strong>AI suggests, people decide.</strong> No section is approved, returned or published by AI.</span></li>
                        <li class="is-info"><?= smsIcon('ti-lock', ['aria-hidden' => 'true']) ?><span><strong>Hard rules always win.</strong> Clashes, room capacity and unit limits are checked by fixed rules.</span></li>
                        <li class="is-info"><?= smsIcon('ti-file-search', ['aria-hidden' => 'true']) ?><span><strong>Reasons are shown.</strong> Every score shows its reasons and is logged with the model version.</span></li>
                        <li class="is-info"><?= smsIcon('ti-eye-off', ['aria-hidden' => 'true']) ?><span><strong>No personal traits.</strong> Never age, sex or who encoded a section.</span></li>
                    </ul>
                    <?php if ($modelUrl !== null): ?>
                        <p class="mb-0 mt-3"><a class="sched-link" href="<?= e($modelUrl) ?>">Model details (view only) <?= smsIcon('arrow-right', ['aria-hidden' => 'true']) ?></a></p>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
<?php endif; ?>

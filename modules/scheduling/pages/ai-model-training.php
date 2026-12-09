<?php
/**
 * SMS 2 - Class Schedule - AI Model Training (P26, Dashboards and AI screens 02 and 03)
 *
 * The four prediction models: model list, held-out test against the simple rule,
 * what drives the model, versions (roll back), Train a new version, and the result
 * of a finished training job (Activate or Keep).
 *   ?model=<key>  demand | teacher_match | return_risk | substitute (default demand)
 * Super Admin full; Academic Officer view only. Training, activating and rolling back
 * are previews in the front-end phase (the job runs in the Python service later).
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$pageTitle    = 'AI Model Training';
$activeModule = 'scheduling';
$activePage   = 'ai-model-training';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'AI Model Training', 'url' => null],
];
$pageBannerIcon = 'ti-brain';
$pageBannerDescription = 'Train, test, activate and roll back the four prediction models.';

schedPreflight('ai-model-training');
schedHandlePost('ai-model-training', ['ai_decide' => 'schedActAiDecide', 'ai_roll_back' => 'schedActAiRollBack', 'ai_train' => 'schedActAiTrain']);
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('ai-model-training');

$canEdit = schedCanEdit('ai-model-training');
$models = schedAiModels();
$details = schedAiModelDetails();
$key = (string) ($_GET['model'] ?? '');
if (!isset($models[$key], $details[$key])) {
    $key = array_key_first($models);
}
$m = $models[$key];
$d = $details[$key];
$job = schedAiPendingJob($key);
$active = schedAiActiveVersion($d);
$status = static fn(array $x): string => $x['status'] === 'none' ? 'Not trained' : ($x['status'] !== 'active' ? 'Off' : (schedAiModelLowData($x) ? 'Low data' : 'Active'));
$trained = $m['status'] !== 'none';
$statusChip = static function (string $s): string {
    $cls = $s === 'Active' ? 'is-active' : ($s === 'Low data' ? 'is-low' : 'is-off');
    $icon = $s === 'Active' ? 'ti-circle-check' : ($s === 'Low data' ? 'ti-alert-triangle' : 'ti-circle-off');
    return '<span class="sched-ai-status ' . $cls . '">' . smsIcon($icon, ['aria-hidden' => 'true']) . ' ' . e($s) . '</span>';
};
$listText = static fn(array $x): string => match ($x['metric']) {
    'off_by' => schedAiScoreText($x) . ' sections',
    'top3' => schedAiScoreText($x) . ' top-3 hits',
    default => 'AUC ' . schedAiScoreText($x),
};
$measureText = static fn($v, string $unit): string => $v === null ? '—' : (is_float($v) && $unit === '' ? number_format($v, 2) : $v . $unit);
$day = static fn(string $ymd): string => date('j M Y', strtotime($ymd));
$demandSum = $key === 'demand' ? schedAiDemandTestSummary($d['test']) : null;
$minRows = SCHED_AI_MIN_ROWS;
?>

<div class="sched-page">

<?php if (!$canEdit): ?>
    <div class="alert alert-secondary sched-alert d-flex align-items-center gap-2" role="status">
        <?= smsIcon('eye', ['aria-hidden' => 'true']) ?>
        <span><strong>View only.</strong> You can see each model, its scores and why it predicts what it does. Only the Super Admin trains, activates or rolls back a model.</span>
    </div>
<?php endif; ?>

<div class="sched-ai-layout">
    <!-- 1. Model list -->
        <section class="card sched-card sched-ai-list" aria-labelledby="sched-ai-list-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-ai-list-h"><?= smsIcon('ti-list-details', ['aria-hidden' => 'true']) ?> Models</h2></div>
                <nav aria-label="Prediction models">
                    <ul class="sched-ai-models">
                        <?php foreach ($models as $k => $x):
                            $pending = schedAiPendingJob($k); ?>
                            <li>
                                <a href="?<?= e(http_build_query(['model' => $k])) ?>" class="<?= $k === $key ? 'is-current' : '' ?>" <?= $k === $key ? 'aria-current="page"' : '' ?>>
                                    <span class="sched-ai-models-name"><?= e($x['name']) ?></span>
                                    <?= $statusChip($status($x)) ?>
                                    <span class="sched-ai-models-score"><?= e($x['status'] === 'none' ? 'no version yet' : 'v' . (int) $x['version'] . ' · ' . $listText($x)) ?></span>
                                    <?php if ($pending): ?>
                                        <span class="sched-ai-models-new"><?= smsIcon('ti-flask-2', ['aria-hidden' => 'true']) ?> v<?= (int) $pending['version'] ?> ready to compare</span>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </nav>
                <p class="small text-muted mt-3 mb-0">A model stays switched off until it beats its simple rule on the held-out term.</p>
            </div>
        </section>

    <div class="sched-ai-main d-flex flex-column gap-3">
        <?php if ($job):
            $prev = $active['version'] ?? null;
            $fairOk = $job['fair_share'] <= SCHED_AI_FAIR_SHARE_MAX; ?>
        <!-- Training result (screen 03) -->
        <section class="card sched-card sched-ai-result" id="sched-ai-result" aria-labelledby="sched-ai-res-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <div>
                        <h2 id="sched-ai-res-h"><?= smsIcon('ti-flask-2', ['aria-hidden' => 'true']) ?> Training result · <?= e($m['name']) ?> v<?= (int) $job['version'] ?></h2>
                        <span class="sched-sub">New v<?= (int) $job['version'] ?> against the active v<?= (int) $prev ?>. Tested on <?= e($job['test_term']) ?>, which neither version saw.</span>
                    </div>
                    <span class="sched-check-badge is-ok"><?= smsIcon('ti-circle-check', ['aria-hidden' => 'true']) ?> Job #<?= (int) $job['job_id'] ?> finished · <?= e(date('g:i A', strtotime($job['finished_at']))) ?></span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm sched-table sched-ai-compare mb-2">
                        <caption class="visually-hidden">Simple rule, active v<?= (int) $prev ?> and new v<?= (int) $job['version'] ?> on the held-out term</caption>
                        <thead><tr><th scope="col">Measure</th><th scope="col" class="text-end">Simple rule</th><th scope="col" class="text-end">Active v<?= (int) $prev ?></th><th scope="col" class="text-end">New v<?= (int) $job['version'] ?></th></tr></thead>
                        <tbody>
                            <?php foreach ($job['measures'] as $r): ?>
                                <tr>
                                    <th scope="row" class="fw-normal"><?= e($r['label']) ?></th>
                                    <td class="text-end"><?= e($measureText($r['rule'], $r['unit'])) ?></td>
                                    <td class="text-end"><?= e($measureText($r['active'], $r['unit'])) ?></td>
                                    <td class="text-end fw-semibold"><?= e($measureText($r['new'], $r['unit'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <ul class="sched-insights mb-2">
                    <li class="<?= $fairOk ? 'is-success' : 'is-danger' ?>"><?= smsIcon($fairOk ? 'ti-scale' : 'ti-alert-triangle', ['aria-hidden' => 'true']) ?>
                        <span><strong>Fairness check <?= $fairOk ? 'passed' : 'failed' ?>:</strong> <?= $fairOk
                            ? 'no teacher gets more than ' . (int) $job['fair_share'] . '% of all suggestions, so a few teachers are not overloaded by the model.'
                            : 'one teacher gets ' . (int) $job['fair_share'] . '% of all suggestions (limit ' . (int) SCHED_AI_FAIR_SHARE_MAX . '%), so this version cannot be activated.' ?></span></li>
                </ul>
                <p class="small text-muted mb-3"><?= smsIcon('ti-lock', ['aria-hidden' => 'true']) ?> Activating changes only the order of suggestions. Hard rules (no clashes, unit limits, qualifications) are still checked by the conflict checker and the solver.</p>
                <?php if ($canEdit): ?>
                    <form method="post" novalidate data-no-loader class="d-flex flex-wrap align-items-center gap-2"
                          <?= schedFormMode('Preview only: the choice is saved in the back-end phase and written to the audit log.') ?>>
                        <?= csrfField() ?>
                        <?= schedActionField('ai_decide') ?>
                        <input type="hidden" name="job_id" value="<?= (int) $job['job_id'] ?>">
                        <button type="submit" name="decision" value="keep" class="btn btn-outline-secondary">Keep v<?= (int) $prev ?></button>
                        <button type="submit" name="decision" value="activate" class="btn btn-primary" <?= $fairOk ? '' : 'disabled' ?>><?= smsIcon('ti-player-play', ['aria-hidden' => 'true']) ?> Activate v<?= (int) $job['version'] ?></button>
                        <span class="small text-muted">Activating is logged in the audit log; v<?= (int) $prev ?> stays available for roll back.</span>
                    </form>
                <?php else: ?>
                    <p class="small text-muted mb-0">Waiting for the Super Admin to activate v<?= (int) $job['version'] ?> or keep v<?= (int) $prev ?>.</p>
                <?php endif; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- Model detail -->
        <section class="card sched-card" aria-labelledby="sched-ai-model-h">
            <div class="card-body">
                <div class="sched-card-head">
                    <h2 id="sched-ai-model-h"><?= e($m['name']) ?><?= $trained ? ' v' . (int) $m['version'] : '' ?> <?= $statusChip($status($m)) ?></h2>
                    <span class="badge rounded-pill text-bg-light border"><?= e($m['method']) ?> · <?= e($d['library']) ?></span>
                </div>
                <p class="mb-1"><?= e($m['predicts']) ?>.</p>
                <p class="small text-muted mb-0">
                    <?php if (!$trained): ?>
                    Not trained yet: the Super Admin trains the first version below once there is training data.
                    Source: <?= e($d['source']) ?>.
                    <?php else: ?>
                    Trained <?= $active ? e($day($active['trained_at'])) . ' by ' . e($active['by']) : '' ?> on <?= e($d['data']) ?>.
                    <?= number_format($m['rows']) ?> rows<?= schedAiModelLowData($m) ? ' (' . number_format($m['rows_recommended']) . ' recommended, so it shows Low data)' : '' ?>.
                    Source: <?= e($d['source']) ?>.
                    <?php endif; ?>
                </p>
            </div>
        </section>

        <?php if ($trained): ?>
        <div class="row g-3">
            <!-- 2. Held-out test -->
            <div class="col-12 col-xl-7">
                <section class="card sched-card h-100" aria-labelledby="sched-ai-test-h">
                    <div class="card-body">
                        <div class="sched-card-head">
                            <div>
                                <h2 id="sched-ai-test-h"><?= smsIcon('ti-target-arrow', ['aria-hidden' => 'true']) ?> Test on the held-out term</h2>
                                <span class="sched-sub"><?= e($d['test_term']) ?> · left out of training</span>
                            </div>
                        </div>
                        <?php if (!$d['test']): ?>
                            <p class="small text-muted mb-0">No test results are stored for v<?= (int) $m['version'] ?>. They come with the version from the prediction service.</p>
                        <?php elseif ($demandSum): ?>
                            <p class="mb-2">Off by <strong><?= e(number_format($demandSum['model'], 1)) ?></strong> sections per program on average; the simple rule (<?= e(strtolower($m['rule'])) ?>) is off by <strong><?= e(number_format($demandSum['rule'], 1)) ?></strong>.</p>
                            <div class="table-responsive">
                                <table class="table table-sm sched-table mb-0">
                                    <caption class="visually-hidden">Sections per program: model, simple rule and actual, <?= e($d['test_term']) ?></caption>
                                    <thead><tr><th scope="col">Program</th><th scope="col" class="text-end">Predicted</th><th scope="col" class="text-end">Rule</th><th scope="col" class="text-end">Actual</th><th scope="col" class="text-end">Off by</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($d['test'] as $r): ?>
                                            <tr>
                                                <th scope="row"><?= e($r['program']) ?></th>
                                                <td class="text-end"><?= (int) $r['predicted'] ?></td>
                                                <td class="text-end text-muted"><?= (int) $r['rule'] ?></td>
                                                <td class="text-end"><?= (int) $r['actual'] ?></td>
                                                <td class="text-end fw-semibold"><?= abs($r['predicted'] - $r['actual']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="mb-2"><?= e($m['short']) ?> v<?= (int) $m['version'] ?>: <strong><?= e(schedAiScoreText($m)) ?></strong> against the simple rule (<?= e(strtolower($m['rule'])) ?>).</p>
                            <div class="table-responsive">
                                <table class="table table-sm sched-table mb-0">
                                    <caption class="visually-hidden">Model against the simple rule, <?= e($d['test_term']) ?></caption>
                                    <thead><tr><th scope="col">Measure</th><th scope="col" class="text-end">Simple rule</th><th scope="col" class="text-end">Model v<?= (int) $m['version'] ?></th></tr></thead>
                                    <tbody>
                                        <?php foreach ($d['test'] as $r): ?>
                                            <tr>
                                                <th scope="row" class="fw-normal"><?= e($r['label']) ?><?= $r['lower_better'] ? ' <small class="text-muted">(lower is fairer)</small>' : '' ?></th>
                                                <td class="text-end text-muted"><?= e($measureText($r['rule'], $r['unit'])) ?></td>
                                                <td class="text-end fw-semibold"><?= e($measureText($r['model'], $r['unit'])) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
            <!-- 3. What drives the model -->
            <div class="col-12 col-xl-5">
                <section class="card sched-card h-100" aria-labelledby="sched-ai-drv-h">
                    <div class="card-body">
                        <div class="sched-card-head">
                            <div>
                                <h2 id="sched-ai-drv-h"><?= smsIcon('ti-chart-bar', ['aria-hidden' => 'true']) ?> What drives the <?= $key === 'demand' ? 'forecast' : 'model' ?></h2>
                                <span class="sched-sub">Share of the model's decisions</span>
                            </div>
                        </div>
                        <?php if (!$d['drivers']): ?>
                            <p class="small text-muted mb-0">No inputs are stored for v<?= (int) $m['version'] ?>.</p>
                        <?php else: ?>
                        <?= schedBarList(array_map(static fn(string $label, int $pct): array => ['label' => $label, 'value' => $pct, 'display' => $pct . '%'],
                            array_keys($d['drivers']), array_values($d['drivers'])), 'of the decisions') ?>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
        </div>
        <?php endif; ?>

        <div class="row g-3">
            <!-- 4. Versions -->
            <div class="col-12 col-xl-7">
                <section class="card sched-card h-100" aria-labelledby="sched-ai-ver-h">
                    <div class="card-body">
                        <div class="sched-card-head">
                            <div>
                                <h2 id="sched-ai-ver-h"><?= smsIcon('ti-history', ['aria-hidden' => 'true']) ?> Versions</h2>
                                <span class="sched-sub">Every trained version is kept</span>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm sched-table mb-0">
                                <thead><tr><th scope="col">Version</th><th scope="col">Trained</th><th scope="col">Data</th><th scope="col" class="text-end"><?= e(schedAiScoreHeading($m['metric'])) ?></th><th scope="col">Status</th></tr></thead>
                                <tbody>
                                    <?php if (!$d['versions']): ?>
                                        <tr><td colspan="5" class="text-muted small">No version yet.</td></tr>
                                    <?php endif; ?>
                                    <?php foreach ($d['versions'] as $v): ?>
                                        <tr>
                                            <th scope="row">v<?= (int) $v['version'] ?></th>
                                            <td class="text-nowrap"><?= e($day($v['trained_at'])) ?></td>
                                            <td class="text-nowrap"><?= (int) $v['terms'] ?> terms</td>
                                            <td class="text-end"><?= e(schedAiValueText($m['metric'], $v['score'])) ?></td>
                                            <td>
                                                <?php if ($v['status'] === 'active'): ?>
                                                    <?= $statusChip('Active') ?>
                                                <?php elseif ($v['status'] === 'candidate'): ?>
                                                    <a class="sched-link text-nowrap" href="#sched-ai-result">Waiting for a decision</a>
                                                <?php elseif ($v['status'] === 'previous' && $canEdit): ?>
                                                    <form method="post" novalidate data-no-loader class="d-inline"
                                                          <?= schedFormMode('Preview only: rolling back is saved in the back-end phase and written to the audit log.') ?>>
                                                        <?= csrfField() ?>
                                                        <?= schedActionField('ai_roll_back') ?>
                                                        <input type="hidden" name="model" value="<?= e($key) ?>">
                                                        <button type="submit" name="roll_back" value="<?= (int) $v['version'] ?>" class="btn btn-sm btn-outline-secondary py-0">
                                                            <?= smsIcon('ti-arrow-back-up', ['aria-hidden' => 'true']) ?> Roll back to v<?= (int) $v['version'] ?></button>
                                                    </form>
                                                <?php elseif ($v['status'] === 'previous'): ?>
                                                    <span class="text-muted small">Can be rolled back</span>
                                                <?php else: ?>
                                                    <span class="text-muted small">Retired</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </div>
            <!-- 5. Train a new version -->
            <div class="col-12 col-xl-5">
                <section class="card sched-card h-100" aria-labelledby="sched-ai-train-h">
                    <div class="card-body">
                        <div class="sched-card-head"><h2 id="sched-ai-train-h"><?= smsIcon('ti-player-play', ['aria-hidden' => 'true']) ?> Train a new version</h2></div>
                        <?php if (!$canEdit): ?>
                            <p class="small text-muted mb-0">Only the Super Admin can train a new version.</p>
                        <?php elseif ($job): ?>
                            <p class="small text-muted mb-0">v<?= (int) $job['version'] ?> is waiting for your decision. Activate it or keep v<?= (int) ($active['version'] ?? 0) ?> (above) before you train another version.</p>
                        <?php else: ?>
                        <form method="post" novalidate data-no-loader
                              <?= schedFormMode('Preview only: training runs as a background job in the Python service in the back-end phase (about 1 minute). You get a notice when it finishes, and the result shows at the top of this page.') ?>>
                            <?= csrfField() ?>
                            <?= schedActionField('ai_train') ?>
                            <input type="hidden" name="model" value="<?= e($key) ?>">
                            <div class="mb-2">
                                <?php if ($d['train']['data']): ?>
                                <label class="form-label" for="aiData">Training data</label>
                                <select class="form-select form-select-sm" id="aiData" name="data">
                                    <?php foreach ($d['train']['data'] as $label => $rows): ?>
                                        <option value="<?= e($label) ?>" <?= $rows < $minRows ? 'disabled' : '' ?>><?= e($label . ' (' . number_format($rows) . ' rows' . ($rows < $minRows ? ', too few' : '') . ')') ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <span class="form-label d-block">Training data</span>
                                <p class="small text-muted mb-0">No training data yet. The enrolment counts, Teaching History and substitute log are loaded into the Python service in the API phase.</p>
                                <?php endif; ?>
                            </div>
                            <div class="mb-2">
                                <label class="form-label" for="aiTest">Held-out test term</label>
                                <select class="form-select form-select-sm" id="aiTest" name="test_term">
                                    <option><?= e($d['test_term'] !== '' ? $d['test_term'] : 'The newest closed term') ?></option>
                                </select>
                                <span class="form-text d-block">The newest past term. It is left out of training.</span>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="aiMethod">Method</label>
                                <select class="form-select form-select-sm" id="aiMethod" name="method">
                                    <?php foreach ($d['train']['methods'] as $i => $method): ?>
                                        <option value="<?= e($method) ?>"><?= e($method . ($i === 0 ? ' (recommended)' : '')) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <button type="submit" class="btn btn-primary" <?= $d['train']['data'] ? '' : 'disabled' ?>><?= smsIcon('ti-player-play', ['aria-hidden' => 'true']) ?> Start training</button>
                                <span class="small text-muted">Runs in the background; about 1 minute</span>
                            </div>
                        </form>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
        </div>
    </div>

        <!-- 6. Safety rules -->
        <section class="card sched-card sched-ai-safe" aria-labelledby="sched-ai-safe-h">
            <div class="card-body">
                <div class="sched-card-head"><h2 id="sched-ai-safe-h"><?= smsIcon('ti-shield-check', ['aria-hidden' => 'true']) ?> Safety rules</h2></div>
                <ul class="sched-ai-rules">
                    <li>Training needs at least <?= (int) $minRows ?> rows.</li>
                    <li>A new version never goes live until the Super Admin compares it and clicks Activate.</li>
                    <li>No teacher may get more than <?= (int) SCHED_AI_FAIR_SHARE_MAX ?>% of all suggestions or substitute duties.</li>
                    <li>AI only re-orders suggestions. Clashes, room capacity, qualifications and unit limits stay with the conflict checker and the solver.</li>
                    <li>No personal traits: never age, sex, religion, health or who encoded a section.</li>
                </ul>
            </div>
        </section>
</div>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>

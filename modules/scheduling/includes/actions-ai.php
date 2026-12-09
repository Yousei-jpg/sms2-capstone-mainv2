<?php
/**
 * SMS 2 - Class Schedule - AI models (step 3, Group 6 page):
 *   P26 AI Model Training (Super Admin): Activate or Keep a newly trained version, Roll back to
 *   an earlier version, Start training (queues an ai_training job for the Python service).
 * One model has at most one active version (uq_ai_model_active); none active = switched off.
 * A version is switched on only when it beats its simple rule on the held-out term and passes
 * the fairness check. Switching versions changes only the order of suggestions: the hard rules
 * are still checked by the conflict checker and the solvers.
 * Each handler runs inside the transaction of schedHandlePost() (actions.php).
 */
declare(strict_types=1);

/** Every version of a model, locked for the change, newest first. */
function schedAiVersionsLocked(string $model): array
{
    if (!isset(SCHED_AI_MODEL_INFO[$model])) {
        throw new SchedInputError('Choose a model.');
    }
    return schedDbRows('SELECT * FROM scheduling_ai_models WHERE model_key = ? ORDER BY version DESC FOR UPDATE', [$model]);
}

/** Switches $target (a version row) on: the active version, if any, becomes "previous" (roll back possible). */
function schedAiSwitchOn(array $versions, array $target): ?int
{
    $old = null;
    foreach ($versions as $v) {
        if ($v['status'] === 'active') {
            $old = (int) $v['version'];
            schedDbExec("UPDATE scheduling_ai_models SET status = 'previous' WHERE id = ?", [(int) $v['id']]);
        }
    }
    schedDbExec("UPDATE scheduling_ai_models SET status = 'active', activated_by = ?, activated_at = ? WHERE id = ?",
        [schedUserId(), schedStamp(), (int) $target['id']]);
    return $old;
}

/** Tells the Academic Officer which version now orders the suggestions. */
function schedAiNotifySwitch(string $model, int $version, string $how): void
{
    $name = SCHED_AI_MODEL_INFO[$model]['name'];
    schedNotifyRoles(['academic_officer'], 'system', $name . ' v' . $version . ' is ' . $how,
        'The Super Admin ' . $how . ' ' . $name . ' v' . $version . '. Its suggestions are made again by the prediction service.',
        schedModuleUrl('pages/ai-model-training.php?model=' . $model));
}

/** P26 Activate v… / Keep v…: the Super Admin's decision on a finished training job. */
function schedActAiDecide(array $in): array
{
    $jobId = schedInInt($in, 'job_id') ?? 0;
    $job = schedDbRow("SELECT id, model_key, status, result_payload FROM scheduling_solver_jobs WHERE id = ? AND job_type = 'ai_training' FOR UPDATE", [$jobId]);
    if ($job === null || $job['status'] !== 'done') {
        throw new SchedInputError('That training job has not finished.');
    }
    $model = (string) $job['model_key'];
    $versions = schedAiVersionsLocked($model);
    $new = null;
    foreach ($versions as $v) {
        if ((int) $v['training_job_id'] === $jobId) {
            $new = $v;
        }
    }
    if ($new === null || $new['status'] !== 'candidate') {
        throw new SchedInputError('This version was decided already. Reload the page.');
    }
    $name = SCHED_AI_MODEL_INFO[$model]['name'];
    $decision = schedIn($in, 'decision');
    if ($decision === 'keep') {
        schedDbExec("UPDATE scheduling_ai_models SET status = 'retired' WHERE id = ?", [(int) $new['id']]);
        $active = array_values(array_filter($versions, static fn(array $v): bool => $v['status'] === 'active'))[0] ?? null;
        return ['message' => $name . ': v' . (int) $new['version'] . ' is not used'
            . ($active !== null ? '; v' . (int) $active['version'] . ' stays active.' : '; the model stays switched off.'),
            'to' => schedModuleUrl('pages/ai-model-training.php?model=' . $model)];
    }
    if ($decision !== 'activate') {
        throw new SchedInputError('Choose Activate or Keep.');
    }
    $m = ['metric' => (string) $new['metric'], 'score' => (float) $new['score'], 'rule_score' => (float) $new['rule_score']];
    if (!schedAiModelBeatsRule($m)) {
        throw new SchedInputError($name . ' v' . (int) $new['version'] . ' does not beat its simple rule on the test term, so it cannot be switched on.');
    }
    $result = schedDbJson($job['result_payload']);
    $fair = (float) ($result['fair_share'] ?? 0);
    if ($fair > SCHED_AI_FAIR_SHARE_MAX) {
        throw new SchedInputError('The fairness check failed: one teacher gets ' . (int) $fair . '% of all suggestions (limit '
            . SCHED_AI_FAIR_SHARE_MAX . '%), so v' . (int) $new['version'] . ' cannot be switched on.');
    }
    $old = schedAiSwitchOn($versions, $new);
    schedAiNotifySwitch($model, (int) $new['version'], 'switched on');
    return ['message' => $name . ' v' . (int) $new['version'] . ' is active.' . ($old !== null ? ' v' . $old . ' stays available for roll back.' : ''),
            'to' => schedModuleUrl('pages/ai-model-training.php?model=' . $model)];
}

/** P26 Roll back to v…: an earlier version that was in use is switched on again. */
function schedActAiRollBack(array $in): array
{
    $model = schedIn($in, 'model');
    $versions = schedAiVersionsLocked($model);
    $want = schedInInt($in, 'roll_back') ?? 0;
    $target = array_values(array_filter($versions, static fn(array $v): bool => (int) $v['version'] === $want))[0] ?? null;
    $name = SCHED_AI_MODEL_INFO[$model]['name'];
    if ($target === null || $target['status'] !== 'previous') {
        throw new SchedInputError($name . ' v' . $want . ' cannot be rolled back to: only the version used before the active one can.');
    }
    $old = schedAiSwitchOn($versions, $target);
    schedAiNotifySwitch($model, $want, 'rolled back to');
    return ['message' => $name . ' is back on v' . $want . '.' . ($old !== null ? ' v' . $old . ' stays available for roll back.' : ''),
            'to' => schedModuleUrl('pages/ai-model-training.php?model=' . $model)];
}

/**
 * P26 Start training: queues an ai_training job for the Python service with the chosen data,
 * held-out term and method. Not while a new version waits for a decision or another training
 * of the model is queued or running. The data choices are the training data the service holds
 * (schedAiModelDetails()); in database mode there is none until the API phase loads it.
 */
function schedActAiTrain(array $in): array
{
    $model = schedIn($in, 'model');
    $versions = schedAiVersionsLocked($model);
    $info = SCHED_AI_MODEL_INFO[$model];
    foreach ($versions as $v) {
        if ($v['status'] === 'candidate') {
            throw new SchedInputError($info['name'] . ' v' . (int) $v['version'] . ' is waiting for your decision. Activate it or keep the active version first.');
        }
    }
    $running = schedDbRow(
        "SELECT id FROM scheduling_solver_jobs WHERE job_type = 'ai_training' AND model_key = ? AND status IN ('queued', 'running') LIMIT 1",
        [$model]
    );
    if ($running !== null) {
        throw new SchedInputError('Training job #' . $running['id'] . ' has not finished yet. Start another one when it is done.');
    }
    $data = schedAiModelDetails()[$model]['train']['data'] ?? [];
    if (!$data) {
        throw new SchedInputError('There is no training data yet: the prediction service loads it in the API phase.');
    }
    $label = schedIn($in, 'data');
    if (!isset($data[$label]) || $data[$label] < SCHED_AI_MIN_ROWS) {
        throw new SchedInputError('Choose training data with at least ' . SCHED_AI_MIN_ROWS . ' rows.');
    }
    $method = schedIn($in, 'method');
    if (!in_array($method, $info['methods'], true)) {
        throw new SchedInputError('Choose a method.');
    }
    $job = schedDbInsert('scheduling_solver_jobs', [
        'job_type' => 'ai_training', 'model_key' => $model, 'status' => 'queued', 'input_revision' => 0,
        'settings_json' => json_encode(['method' => $method, 'data' => $label, 'test_term' => schedIn($in, 'test_term')], JSON_UNESCAPED_UNICODE),
        'requested_by' => schedUserId(), 'created_at' => schedStamp(),
    ]);
    return ['message' => 'Training job #' . $job . ' for ' . $info['name'] . ' is queued (' . $method . '). It runs in the background, about 1 minute; you get a notice when it finishes.',
            'to' => schedModuleUrl('pages/ai-model-training.php?model=' . $model)];
}

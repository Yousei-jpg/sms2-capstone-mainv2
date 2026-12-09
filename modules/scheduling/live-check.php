<?php
/**
 * SMS 2 - Class Schedule - the live checks asked of the server (API phase, slice 3).
 *
 *   POST live-check.php  check=row      P11 Edit Assignment: section, subject, teacher_id, block, room
 *   POST live-check.php  check=special  P13 form: kind, subject, group, students, teacher, room, block,
 *                                       meets, date, request
 *
 * The page's own check (section-assignment.js, special-class.js) answers at once from the data
 * printed with the page; this answers with the same rules and lines on the schedule as saved
 * now (schedLiveRowCheck(), schedLiveSpecialCheck()), so a class another user saved after the
 * page opened is seen before Save. Save still locks the version and checks again.
 *
 * Answer (JSON): {"ok": true, "lines": [{"label", "status": ok|soft|hard|info, "text"}]}, or
 * {"ok": false, "refused": true, "error"} when the row cannot be saved at all (the same message
 * Save would give), or {"ok": false, "error"} with 401 (signed out), 403 (expired page or a
 * role that cannot change the page), 404 (sample data: the page's check is the only one),
 * 405 (not POST), 400 (unknown check), 500 (server error).
 * Read only: the check runs in one transaction that is rolled back, so it sees one consistent
 * state of the schedule and can change nothing.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/includes/scheduling.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$reply = static function (int $code, array $body): never {
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    $reply(405, ['ok' => false, 'error' => 'Use POST.']);
}
if (!isAuthenticated()) {
    $reply(401, ['ok' => false, 'error' => 'You are signed out. Sign in again to check against the saved schedule.']);
}
requireAuth();   // maintenance and forced sign-out, as for the pages
if (!csrfVerify()) {
    $reply(403, ['ok' => false, 'error' => 'The page expired. Reload it to check against the saved schedule.']);
}

/** check => [page slug, handler, access levels that may save on that page]. */
$checks = [
    'row' => ['section-assignment-tool', 'schedLiveRowCheck', ['full', 'draft']],
    'special' => ['special-class-scheduling', 'schedLiveSpecialCheck', ['full', 'draft']],
];
$name = is_string($_POST['check'] ?? null) ? $_POST['check'] : '';
if (!isset($checks[$name])) {
    $reply(400, ['ok' => false, 'error' => 'Unknown check.']);
}
[$slug, $handler, $levels] = $checks[$name];
if (!in_array(schedAccess($slug), $levels, true)) {
    $reply(403, ['ok' => false, 'error' => 'Your role (' . schedRoleLabel() . ') cannot change this page.']);
}
if (!schedUsesDatabase()) {
    $reply(404, ['ok' => false, 'error' => 'The pages show sample data: the check on the page is the only one.']);
}

$pdo = schedDb();
try {
    $pdo->beginTransaction();
    $result = $handler(schedPostFields());
    schedRollBack($pdo);
} catch (SchedInputError $e) {
    schedRollBack($pdo);
    $reply(200, ['ok' => false, 'refused' => true, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    schedRollBack($pdo);
    error_log('SMS2 Class Schedule live check ' . $name . ': ' . $e->getMessage());
    $reply(500, ['ok' => false, 'error' => 'The server could not run the check.']);
}

// P11 gives [label, status, text] lists; P13 gives ['lines' => [['label', 'status', 'text']], …].
$lines = [];
foreach ($result['lines'] ?? $result as $l) {
    $lines[] = ['label' => (string) ($l['label'] ?? $l[0]), 'status' => (string) ($l['status'] ?? $l[1]), 'text' => (string) ($l['text'] ?? $l[2])];
}
$reply(200, ['ok' => true, 'lines' => $lines]);

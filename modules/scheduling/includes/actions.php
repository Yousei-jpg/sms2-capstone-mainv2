<?php
/**
 * SMS 2 - Class Schedule - saving forms (back-end phase, step 3).
 *
 * A page that saves data calls schedHandlePost() right after schedPreflight(),
 * before any output:
 *     schedHandlePost('room-management', ['save_room' => 'schedActSaveRoom']);
 * On a POST it checks the sign-in, the CSRF token and the role, runs the handler
 * inside one transaction, writes the audit log (activity_logs, module 'scheduling'),
 * keeps a flash message and sends the browser back to the page (post/redirect/get).
 * schedRequirePage() shows the message at the top of the page.
 *
 * With the sample data (SCHED_DATA_SOURCE = sample, the default) nothing is saved:
 * the forms keep their "Preview only" toast (schedFormMode()), and a POST that gets
 * through anyway only leaves a note.
 *
 * A handler gets the posted fields and returns the success message, or
 * ['message' => …, 'log' => 'create' | 'update' | 'delete', 'to' => url].
 * It throws SchedInputError with a message for the user; the transaction is then
 * rolled back, so a failed save never leaves half a change.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/security.php';
require_once __DIR__ . '/../../../includes/audit.php';
require_once __DIR__ . '/conflict-check.php';
require_once __DIR__ . '/actions-setup.php';
require_once __DIR__ . '/actions-assign.php';
require_once __DIR__ . '/actions-review.php';
require_once __DIR__ . '/actions-faculty.php';
require_once __DIR__ . '/actions-special.php';
require_once __DIR__ . '/actions-clone-exams.php';
require_once __DIR__ . '/actions-ai.php';

/** A message for the user: the save is refused and nothing is changed. */
final class SchedInputError extends RuntimeException
{
}

/**
 * Attribute of a saving form: the preview message with the sample data,
 * data-sched-post with the database (the form then posts; scheduling.js still
 * checks the fields and asks data-sched-confirm first).
 */
function schedFormMode(string $previewMessage): string
{
    return schedUsesDatabase() ? 'data-sched-post' : 'data-sched-preview="' . e($previewMessage) . '"';
}

/** The hidden field naming the action a form runs (not "action": it would hide form.action in scripts). */
function schedActionField(string $action): string
{
    return '<input type="hidden" name="sched_action" value="' . e($action) . '">';
}

/**
 * A button that runs one action, such as Deactivate. With the sample data it is the
 * preview button (data-sched-action toast); with the database it is a small form that posts.
 *   $fields  hidden fields, e.g. ['block_id' => 7]
 *   $label   title and aria-label;  $inner  the button's content (an icon)
 */
function schedActionButton(string $action, array $fields, string $preview, string $class, string $label, string $inner, ?string $confirm = null): string
{
    $attrs = 'class="' . e($class) . '" title="' . e($label) . '" aria-label="' . e($label) . '"';
    if (!schedUsesDatabase()) {
        return '<button type="button" ' . $attrs . ' data-sched-action="' . e($preview) . '">' . $inner . '</button>';
    }
    $hidden = '';
    foreach ($fields as $name => $value) {
        $hidden .= '<input type="hidden" name="' . e((string) $name) . '" value="' . e((string) $value) . '">';
    }
    return '<form method="post" class="d-inline" data-sched-post' . ($confirm !== null ? ' data-sched-confirm="' . e($confirm) . '"' : '') . '>'
        . csrfField() . schedActionField($action) . $hidden
        . '<button type="submit" ' . $attrs . '>' . $inner . '</button></form>';
}

/**
 * Runs the posted action of a page. $actions: action => handler, or
 * action => [handler, access levels allowed] (default ['full'], see SCHED_PAGE_ACCESS).
 * Does nothing on a GET. Always ends the request on a POST (redirect).
 */
function schedHandlePost(string $slug, array $actions): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    requireAuth();
    $back = schedBackUrl();
    if (!csrfVerify()) {
        schedFlash('danger', 'The form expired. Reload the page and try again; nothing was saved.');
        schedRedirect($back);
    }
    $name = is_string($_POST['sched_action'] ?? null) ? $_POST['sched_action'] : '';
    $spec = $actions[$name] ?? null;
    if ($spec === null) {
        schedFlash('danger', 'This page cannot do that action; nothing was saved.');
        schedRedirect($back);
    }
    [$handler, $levels] = is_array($spec) ? [$spec[0], $spec[1]] : [$spec, ['full']];
    if (!in_array(schedAccess($slug), $levels, true)) {
        schedFlash('danger', 'Your role (' . schedRoleLabel() . ') cannot change this page; nothing was saved.');
        schedRedirect($back);
    }
    if (!schedUsesDatabase()) {
        schedFlash('info', 'Preview only: the pages show sample data, so nothing was saved.');
        schedRedirect($back);
    }

    $pdo = schedDb();
    try {
        $pdo->beginTransaction();
        $result = $handler(schedPostFields());
        $pdo->commit();
    } catch (SchedInputError $e) {
        schedRollBack($pdo);
        schedFlash('warning', $e->getMessage());
        schedRedirect($back);
    } catch (Throwable $e) {
        schedRollBack($pdo);
        error_log('SMS2 Class Schedule ' . $slug . ' ' . $name . ': ' . $e->getMessage());
        schedFlash('danger', 'Could not save because of a server error. Nothing was changed; try again.');
        schedRedirect($back);
    }
    $result = is_array($result) ? $result : ['message' => (string) $result];
    logActivity($result['log'] ?? 'update', 'Class Schedule: ' . $result['message'], 'scheduling');
    schedFlash('success', $result['message']);
    schedRedirect($result['to'] ?? $back);
}

function schedRollBack(PDO $pdo): void
{
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

/** The posted fields without the CSRF token and the action name. */
function schedPostFields(): array
{
    $in = $_POST;
    unset($in['csrf_token'], $in['sched_action']);
    return $in;
}

/** Same page, same query (a path on this site only). */
function schedBackUrl(): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    return str_starts_with($uri, '/') && !str_starts_with($uri, '//') ? $uri : BASE_URL . '/modules/scheduling/index.php';
}

function schedRedirect(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

/** Keeps a message for the next page shown ($kind: success, info, warning, danger). */
function schedFlash(string $kind, string $message): void
{
    $_SESSION['sched_flash'][] = [$kind, $message];
}

/** Prints and forgets the kept messages (called by schedRequirePage()). */
function schedFlashMessages(): void
{
    $list = $_SESSION['sched_flash'] ?? [];
    unset($_SESSION['sched_flash']);
    $icons = ['success' => 'circle-check', 'info' => 'info-circle', 'warning' => 'alert-triangle', 'danger' => 'alert-circle'];
    foreach (is_array($list) ? $list : [] as $item) {
        [$kind, $message] = is_array($item) && count($item) === 2 ? $item : ['info', ''];
        $kind = isset($icons[$kind]) ? $kind : 'info';
        if ($message === '') {
            continue;
        }
        echo '<div class="alert alert-' . $kind . ' alert-dismissible sched-alert sched-flash d-flex align-items-center gap-2" role="'
            . ($kind === 'success' || $kind === 'info' ? 'status' : 'alert') . '">'
            . smsIcon('ti-' . $icons[$kind], ['aria-hidden' => 'true'])
            . '<span>' . e((string) $message) . '</span>'
            . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>' . "\n";
    }
}

// ================================================================ shared helpers for the handlers

/** A posted text field, trimmed ('' when missing). */
function schedIn(array $in, string $key): string
{
    return is_string($in[$key] ?? null) ? trim($in[$key]) : '';
}

/** A posted whole number, or null when missing or not a number. */
function schedInInt(array $in, string $key): ?int
{
    $v = schedIn($in, $key);
    return preg_match('/^-?\d{1,9}$/', $v) ? (int) $v : null;
}

/** A posted date (Y-m-d), or null when missing or not a real date. */
function schedInDate(array $in, string $key): ?string
{
    $v = schedIn($in, $key);
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    return $d && $d->format('Y-m-d') === $v ? $v : null;
}

/** One row of a query, or null. */
function schedDbRow(string $sql, array $params = []): ?array
{
    return schedDbRows($sql, $params)[0] ?? null;
}

/** Runs a statement; returns the number of rows changed. */
function schedDbExec(string $sql, array $params = []): int
{
    $stmt = schedDb()->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount();
}

/** Inserts a row; returns its new id. */
function schedDbInsert(string $table, array $row): int
{
    $cols = array_keys($row);
    schedDbExec(
        'INSERT INTO `' . $table . '` (`' . implode('`, `', $cols) . '`) VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')',
        array_values($row)
    );
    return (int) schedDb()->lastInsertId();
}

/** The signed-in user's id (null when signed out, e.g. in the CLI checker). */
function schedUserId(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

/** Address of a module file, e.g. schedModuleUrl('pages/room-management.php'). */
function schedModuleUrl(string $path): string
{
    return (defined('BASE_URL') ? BASE_URL : '') . '/modules/scheduling/' . $path;
}

/** 'Y-m-d H:i:s' of the module's "now" (follows SCHED_TODAY when it pins a date). */
function schedStamp(): string
{
    return schedNow() . ':00';
}

/** The open term, or a SchedInputError when there is none. */
function schedNeedTerm(): array
{
    $term = schedDbCurrentTerm();
    if ($term === null) {
        throw new SchedInputError('No term is open. The Super Admin opens one in Academic Term Setup.');
    }
    return $term;
}

/** A posted list of texts (name[] or name[key]), trimmed; keys kept. */
function schedInList(array $in, string $key): array
{
    $v = $in[$key] ?? [];
    if (!is_array($v)) {
        return [];
    }
    return array_map('trim', array_filter($v, 'is_string'));
}

/** The signed-in user's role is Staff (they work on their own sections only). */
function schedActorIsStaff(): bool
{
    $role = (string) ($_SESSION['user_role_key'] ?? '');
    return (function_exists('smsNormalizeRoleKey') ? smsNormalizeRoleKey($role) : $role) === 'staff';
}

/** In-app notices for the given users (inactive and unknown users are skipped); $email = also by e-mail (the job worker sends it: includes/notices.php). */
function schedNotifyUsers(array $userIds, string $category, string $title, string $message, ?string $link = null, bool $email = false): int
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
    if ($ids === []) {
        return 0;
    }
    $users = schedDbRows(
        "SELECT id FROM users WHERE status = 'active' AND id IN (" . implode(', ', array_fill(0, count($ids), '?')) . ')',
        $ids
    );
    foreach ($users as $u) {
        schedDbInsert('scheduling_notifications', [
            'recipient_user_id' => (int) $u['id'], 'category' => $category,
            'title' => mb_substr($title, 0, 150), 'message' => mb_substr($message, 0, 500), 'link_url' => $link,
            'email_status' => $email ? 'pending' : 'not_required',
        ]);
    }
    return count($users);
}

/**
 * In-app notices (scheduling_notifications) for every active user with one of the roles.
 * $notMe leaves out the signed-in user (they did it, so they already know).
 */
function schedNotifyRoles(array $roles, string $category, string $title, string $message, ?string $link = null, bool $email = false, bool $notMe = false): int
{
    if ($roles === []) {
        return 0;
    }
    $users = schedDbRows(
        "SELECT id FROM users WHERE status = 'active' AND role_key IN (" . implode(', ', array_fill(0, count($roles), '?')) . ')'
        . ($notMe ? ' AND id <> ?' : ''),
        [...array_values($roles), ...($notMe ? [(int) schedUserId()] : [])]
    );
    foreach ($users as $u) {
        schedDbInsert('scheduling_notifications', [
            'recipient_user_id' => (int) $u['id'], 'category' => $category,
            'title' => mb_substr($title, 0, 150), 'message' => mb_substr($message, 0, 500), 'link_url' => $link,
            'email_status' => $email ? 'pending' : 'not_required',
        ]);
    }
    return count($users);
}

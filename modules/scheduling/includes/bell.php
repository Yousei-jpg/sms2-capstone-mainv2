<?php
/**
 * SMS 2 - Class Schedule notices in the site's bell (includes/notifications.php).
 *
 * Reads scheduling_notifications of the signed-in user (the rows the step 3 handlers,
 * the job worker and the deadline reminders write) and marks one as read when it is
 * clicked. Kept small on purpose: it runs on every bell poll (every 15 s), so it does not
 * load the module, only the main database connection (config/database.php: db()).
 * Items carry batch_key "schedule:<id>" and id 0, so they never touch the CRAD tables.
 */

/** Bell icon (Tabler name, without "ti-") of each notice category. */
const SCHED_BELL_ICONS = [
    'deadline' => 'calendar-event', 'submission' => 'send', 'return' => 'arrow-back-up', 'approval' => 'circle-check',
    'publish' => 'speakerphone', 'substitution' => 'user-share', 'exam' => 'calendar-time', 'system' => 'calendar-cog',
];

/** The latest Class Schedule notices of a user, in the bell's item shape, newest first. */
function schedBellItems(int $userId, int $limit = 20): array
{
    $pdo = $userId > 0 && function_exists('db') ? db() : null;
    if ($pdo === null) {
        return [];
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT id, category, title, message, link_url, is_read, created_at
               FROM scheduling_notifications
              WHERE recipient_user_id = ?
              ORDER BY created_at DESC, id DESC
              LIMIT ' . max(1, min(50, $limit))
        );
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // No scheduling tables (another install) or the database is down: the bell shows the rest.
        error_log('SMS2 Class Schedule bell: ' . $e->getMessage());
        return [];
    }
    $base = defined('BASE_URL') ? BASE_URL : '';
    return array_map(static function (array $r) use ($base): array {
        $unread = (int) $r['is_read'] !== 1;
        $body = (string) $r['message'];
        if (trim($body) === trim((string) $r['title'])) {
            $body = '';   // the title says it all: no second line repeating it
        }
        $url = (string) ($r['link_url'] ?? '');
        if ($url === '') {
            $url = $base . '/modules/scheduling/index.php';
        }
        return [
            'id' => 0,
            'batch_key' => 'schedule:' . (int) $r['id'],
            'icon' => SCHED_BELL_ICONS[$r['category']] ?? 'bell',
            'class' => 'text-primary',
            'label' => (string) $r['title'],
            'body' => $body,
            'preview' => function_exists('smsNotificationPreviewText') ? smsNotificationPreviewText($body) : mb_substr($body, 0, 64),
            'status' => $unread ? 'unread' : 'read',
            'is_unread' => $unread,
            'time' => date('M j, Y h:i A', strtotime((string) $r['created_at']) ?: time()),
            'url' => $url,
            'sort_at' => (string) $r['created_at'],
        ];
    }, $rows);
}

/** Marks one notice read, only if it belongs to the user. $batchKey = "schedule:<id>"; true when it was one of ours. */
function schedBellMarkRead(int $userId, string $batchKey): bool
{
    if (!preg_match('/^schedule:(\d+)$/', $batchKey, $m)) {
        return false;
    }
    $pdo = $userId > 0 && function_exists('db') ? db() : null;
    if ($pdo === null) {
        return true;
    }
    try {
        $pdo->prepare('UPDATE scheduling_notifications SET is_read = 1, read_at = NOW()
                        WHERE id = ? AND recipient_user_id = ? AND is_read = 0')
            ->execute([(int) $m[1], $userId]);
    } catch (Throwable $e) {
        error_log('SMS2 Class Schedule bell mark-read: ' . $e->getMessage());
    }
    return true;
}

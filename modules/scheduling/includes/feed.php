<?php
/**
 * SMS 2 - Class Schedule - the private calendar feed (API phase), used by ics.php.
 * A calendar app (Google, Outlook, Apple) reads ics.php?t=<token> without signing in, so the
 * token is the only key: 48 hex characters, stored as a SHA-256 hash only (P25 shows the full
 * link once). A link works while it is not revoked, its owner's account is active and the owner
 * has a faculty record. What the feed carries follows the owner's P25 settings.
 */
declare(strict_types=1);

/** The feed a token opens: [token_id, teacher_id, last_used_at, include], or null (bad, unknown or revoked). */
function schedFeedLookup(string $token): ?array
{
    if (!preg_match('/^[0-9a-f]{48}$/', $token)) {
        return null;
    }
    $row = schedDbRows(
        "SELECT t.id, t.last_used_at, t.include_substitute, t.include_proctor, t.include_room_section, f.id AS teacher_id
           FROM scheduling_calendar_tokens t
           JOIN users u ON u.id = t.user_id AND u.status = 'active'
           JOIN scheduling_faculty f ON f.user_id = t.user_id
          WHERE t.token_hash = ? AND t.scope = 'faculty' AND t.revoked_at IS NULL
          LIMIT 1",
        [hash('sha256', $token)]
    )[0] ?? null;
    if ($row === null) {
        return null;
    }
    return [
        'token_id' => (int) $row['id'],
        'teacher_id' => (int) $row['teacher_id'],
        'last_used_at' => $row['last_used_at'] === null ? null : (string) $row['last_used_at'],
        'include' => ['classes' => true, 'substitute' => (bool) $row['include_substitute'],
                      'proctor' => (bool) $row['include_proctor'], 'room_section' => (bool) $row['include_room_section']],
    ];
}

/**
 * Records that a calendar app read the link (shown on P25 as "last used"). Calendar apps poll
 * often, so the time is written at most once every 10 minutes.
 */
function schedFeedTouch(array $feed, string $now): bool
{
    if ($feed['last_used_at'] !== null && strtotime($feed['last_used_at']) > strtotime($now) - 600) {
        return false;
    }
    $stmt = schedDb()->prepare('UPDATE scheduling_calendar_tokens SET last_used_at = ? WHERE id = ?');
    $stmt->execute([$now, $feed['token_id']]);
    return true;
}

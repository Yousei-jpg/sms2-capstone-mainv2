<?php
/**
 * SMS 2 - Class Schedule - e-mail of the notices and deadline reminders (API phase, slice 5).
 *
 * The design sends e-mail for deadlines, returns and publishing (Sitemap, "Notification").
 * A notice saved with email_status 'pending' (schedNotifyUsers(..., true)) is sent by the
 * job worker with the system's mailer (smsSendMail(): the SMTP of System Settings → Notifications / Email):
 *   sent     emailed_at is set;
 *   pending  a send that failed is tried again on the next pass (email_attempts, email_error),
 *            at most SCHED_MAIL_MAX_ATTEMPTS times; a server problem (cannot connect, sign-in
 *            refused) stops the pass and does not count against the e-mail;
 *   failed   no valid address, the account is not active, SCHED_MAIL_MAX_ATTEMPTS failed
 *            sends, or still waiting after SCHED_MAIL_MAX_AGE_DAYS (too late to help).
 * While SMTP is not set up the e-mails wait and are not tried.
 *
 * The links in an e-mail are full addresses: the site address (SMS2_APP_URL in the
 * environment or SMS2_LOCAL_APP_URL in config/local.php, e.g. https://sms2.bcp.edu.ph,
 * without the folder) + the notice's link; without it http://localhost.
 *
 * Deadline reminders (schedDeadlineReminders()): for each deadline of the open term, a
 * notice (with e-mail) 3 or 2 days before and on the last day (the day before, or the day
 * itself), only to whoever still has work left: the Admin while time blocks or rooms are not
 * set up, each teacher who has not submitted availability, each Staff member with sections
 * not submitted, the Academic Officers while items wait for review or the schedule is not
 * published. A reminder is not sent twice for the same deadline date.
 */
declare(strict_types=1);

require_once __DIR__ . '/page-data.php';
require_once __DIR__ . '/actions.php';
require_once dirname(__DIR__, 3) . '/includes/mail.php';

const SCHED_MAIL_MAX_ATTEMPTS = 3;
const SCHED_MAIL_MAX_AGE_DAYS = 7;
const SCHED_MAIL_PER_PASS = 30;
/** The page each deadline reminder opens. */
const SCHED_REMINDER_PAGES = [
    'setup_data' => 'index.php',
    'faculty_availability' => 'pages/availability-preferences.php',
    'staff_drafts' => 'pages/section-assignment-tool.php',
    'officer_review' => 'pages/approval-queue.php',
    'publishing' => 'pages/publish-schedule.php',
];

// ================================================================ e-mail of the notices

/** The site address for links in e-mails (scheme and host, no folder, no trailing slash). */
function schedMailOrigin(): string
{
    $url = (string) (getenv('SMS2_APP_URL') ?: (defined('SMS2_LOCAL_APP_URL') ? SMS2_LOCAL_APP_URL : ''));
    $url = rtrim(trim($url), '/');
    return preg_match('~^https?://[^/\s]+$~i', $url) ? $url : 'http://localhost';
}

/** A notice's link as a full address, or null. */
function schedMailLink(?string $link): ?string
{
    $link = trim((string) $link);
    if ($link === '') {
        return null;
    }
    if (preg_match('~^https?://~i', $link)) {
        return $link;
    }
    return schedMailOrigin() . '/' . ltrim($link, '/');
}

/** [subject, html, text] of a notice's e-mail. */
function schedMailMessage(array $n): array
{
    $name = trim((string) ($n['full_name'] ?? '')) ?: 'there';
    $link = schedMailLink($n['link_url'] ?? null);
    $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $footer = 'This e-mail is a notice from the Class Schedule module of SMS 2, ' . INSTITUTION . '.';
    $html = '<div style="font-family:Segoe UI,Arial,sans-serif;line-height:1.5;color:#0f172a;">'
        . '<p>Hi ' . $h($name) . ',</p>'
        . '<p style="font-size:16px;"><strong>' . $h((string) $n['title']) . '</strong></p>'
        . '<p>' . nl2br($h((string) $n['message'])) . '</p>'
        . ($link !== null ? '<p><a href="' . $h($link) . '" style="display:inline-block;padding:10px 16px;background:#294ecb;color:#fff;text-decoration:none;border-radius:8px;font-weight:700;">Open in SMS 2</a></p>'
            . '<p style="word-break:break-all;color:#64748b;font-size:13px;">' . $h($link) . '</p>' : '')
        . '<p style="color:#64748b;font-size:13px;">' . $h($footer) . '</p>'
        . '</div>';
    $text = 'Hi ' . $name . ",\n\n" . $n['title'] . "\n\n" . $n['message'] . "\n\n"
        . ($link !== null ? 'Open in SMS 2: ' . $link . "\n\n" : '') . $footer . "\n";
    return ['Class Schedule: ' . $n['title'], $html, $text];
}

/** SMTP is set up in System Settings. */
function schedMailReady(): bool
{
    return trim(smsSetting('smtp_host', '')) !== '';
}

/**
 * Sends the waiting e-mails, oldest first, at most $limit. $send = fn(to, subject, html, text):
 * ['ok' => bool, 'error' => string] (default smsSendMail(); the checker passes its own).
 * Returns one item per notice: ['id', 'status' => sent | retry | failed | waiting, 'note'].
 */
function schedMailPending(int $limit = SCHED_MAIL_PER_PASS, ?callable $send = null): array
{
    $out = [];
    // Too late to help: still waiting after SCHED_MAIL_MAX_AGE_DAYS (created_at is the database clock).
    foreach (schedDbRows(
        "SELECT id FROM scheduling_notifications
          WHERE email_status = 'pending' AND created_at < NOW() - INTERVAL " . SCHED_MAIL_MAX_AGE_DAYS . ' DAY ORDER BY id') as $old) {
        schedDbExec("UPDATE scheduling_notifications SET email_status = 'failed', email_error = ? WHERE id = ? AND email_status = 'pending'",
            ['Not sent within ' . SCHED_MAIL_MAX_AGE_DAYS . ' days.', (int) $old['id']]);
        $out[] = ['id' => (int) $old['id'], 'status' => 'failed', 'note' => 'Not sent within ' . SCHED_MAIL_MAX_AGE_DAYS . ' days.'];
    }
    $waiting = (int) (schedDbRow("SELECT COUNT(*) AS n FROM scheduling_notifications WHERE email_status = 'pending'")['n'] ?? 0);
    if ($waiting === 0) {
        return $out;
    }
    if ($send === null) {
        if (!schedMailReady()) {
            $out[] = ['id' => 0, 'status' => 'waiting', 'note' => 'E-mail is not set up (System Settings → Notifications / Email): '
                . $waiting . ' e-mail' . ($waiting === 1 ? ' waits' : 's wait') . '.'];
            return $out;
        }
        $send = 'smsSendMail';
    }
    $rows = schedDbRows(
        "SELECT n.id, n.title, n.message, n.link_url, n.email_attempts, n.recipient_user_id, u.email, u.full_name, u.status
           FROM scheduling_notifications n JOIN users u ON u.id = n.recipient_user_id
          WHERE n.email_status = 'pending'
          ORDER BY n.id
          LIMIT " . max(1, $limit));
    $fail = static function (int $id, string $why) use (&$out): void {
        schedDbExec("UPDATE scheduling_notifications SET email_status = 'failed', email_error = ? WHERE id = ?", [mb_substr($why, 0, 255), $id]);
        $out[] = ['id' => $id, 'status' => 'failed', 'note' => $why];
    };
    foreach ($rows as $n) {
        $id = (int) $n['id'];
        $to = trim((string) $n['email']);
        if ($n['status'] !== 'active') {
            $fail($id, 'The account of user #' . (int) $n['recipient_user_id'] . ' is not active.');
            continue;
        }
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $fail($id, 'User #' . (int) $n['recipient_user_id'] . ' has no valid e-mail address.');
            continue;
        }
        [$subject, $html, $text] = schedMailMessage($n);
        $r = $send($to, $subject, $html, $text);
        if (!empty($r['ok'])) {
            schedDbExec("UPDATE scheduling_notifications SET email_status = 'sent', email_error = NULL, emailed_at = NOW() WHERE id = ?", [$id]);
            $out[] = ['id' => $id, 'status' => 'sent', 'note' => 'to user #' . (int) $n['recipient_user_id'] . ': ' . $n['title']];
            continue;
        }
        $error = trim((string) ($r['error'] ?? '')) ?: 'The mail server did not take the e-mail.';
        if (preg_match('/^(SMTP connect failed|SMTP STARTTLS|SMTP authentication failed|Email is not configured)/', $error)) {
            // The server, not this e-mail: try again next pass, and stop this one.
            schedDbExec('UPDATE scheduling_notifications SET email_error = ? WHERE id = ?', [mb_substr($error, 0, 255), $id]);
            $out[] = ['id' => $id, 'status' => 'retry', 'note' => rtrim($error, '.') . '. The other e-mails wait for the next pass.'];
            break;
        }
        $tries = (int) $n['email_attempts'] + 1;
        if ($tries >= SCHED_MAIL_MAX_ATTEMPTS) {
            schedDbExec('UPDATE scheduling_notifications SET email_attempts = ? WHERE id = ?', [$tries, $id]);
            $fail($id, $error);
            continue;
        }
        schedDbExec('UPDATE scheduling_notifications SET email_attempts = ?, email_error = ? WHERE id = ?', [$tries, mb_substr($error, 0, 255), $id]);
        $out[] = ['id' => $id, 'status' => 'retry', 'note' => $error . ' (try ' . $tries . ' of ' . SCHED_MAIL_MAX_ATTEMPTS . ')'];
    }
    return $out;
}

// ================================================================ deadline reminders

/**
 * The deadline reminders due today (see the file comment). Returns one item per deadline
 * that reminded someone: ['type', 'title', 'users'].
 */
function schedDeadlineReminders(): array
{
    $term = schedDbCurrentTerm();
    if ($term === null) {
        return [];
    }
    $today = schedToday();
    $out = [];
    foreach (schedDbTermDeadlines() as $d) {
        if ($d['due_date'] === '') {
            continue;
        }
        $days = (int) round((strtotime($d['due_date']) - strtotime($today)) / 86400);
        if ($days < 0 || $days > 3) {
            continue;
        }
        $when = date('D, j M', strtotime($d['due_date']));
        $phase = $d['phase'];
        if ($days >= 2) {
            $title = 'Deadline reminder: ' . $phase;
            $titles = [$title];
            $rel = 'in ' . $days . ' days';
        } else {
            $title = ($days === 1 ? 'Deadline tomorrow: ' : 'Deadline today: ') . $phase;
            $titles = ['Deadline tomorrow: ' . $phase, 'Deadline today: ' . $phase];
            $rel = $days === 1 ? 'tomorrow' : 'today';
        }
        $lead = $phase . ' closes ' . $when . ' (' . $rel . '). ';
        $link = schedModuleUrl(SCHED_REMINDER_PAGES[$d['deadline_type']]);
        $told = 0;
        foreach (schedReminderRecipients($d['deadline_type']) as $uid => $detail) {
            $seen = schedDbRow(
                "SELECT id FROM scheduling_notifications
                  WHERE recipient_user_id = ? AND category = 'deadline' AND title IN (" . implode(', ', array_fill(0, count($titles), '?')) . ')
                    AND message LIKE ? LIMIT 1',
                array_merge([$uid], $titles, ['%closes ' . $when . ' (%']));
            if ($seen === null) {
                $told += schedNotifyUsers([$uid], 'deadline', $title, $lead . $detail, $link, true);
            }
        }
        if ($told > 0) {
            $out[] = ['type' => $d['deadline_type'], 'title' => $title, 'users' => $told];
        }
    }
    return $out;
}

/** user id => what is still to do, for whoever still has work left before the deadline. */
function schedReminderRecipients(string $type): array
{
    $termId = schedDbTermId();
    $scheduleId = schedDbScheduleId();
    $usersOf = static fn(string $role): array => array_map('intval', array_column(schedDbRows(
        "SELECT id FROM users WHERE status = 'active' AND role_key = ? ORDER BY id", [$role]), 'id'));
    switch ($type) {
        case 'setup_data':
            $todo = [];
            foreach (schedDbSetupChecklist() as $item) {
                if (!$item['done'] && in_array($item['task'], ['Time blocks', 'Rooms'], true)) {
                    $todo[] = $item['task'];
                }
            }
            return $todo === [] ? [] : array_fill_keys($usersOf('sms_admin'), 'Still to set up: ' . implode(', ', $todo) . '.');
        case 'faculty_availability':
            $ids = array_map('intval', array_column(schedDbRows(
                "SELECT f.user_id FROM scheduling_faculty f
                   JOIN users u ON u.id = f.user_id AND u.status = 'active'
                   LEFT JOIN scheduling_availability_submissions a ON a.faculty_id = f.id AND a.term_id = ?
                  WHERE f.status = 'active' AND (a.id IS NULL OR a.status = 'draft')
                  ORDER BY f.user_id", [$termId]), 'user_id'));
            return array_fill_keys($ids, 'Your availability and preferences are not submitted yet.');
        case 'staff_drafts':
            $mine = [];
            foreach (schedDbRows(
                "SELECT sec.assigned_staff_id AS uid, sec.code
                   FROM scheduling_sections sec
                   JOIN users u ON u.id = sec.assigned_staff_id AND u.status = 'active'
                   LEFT JOIN scheduling_section_submissions s ON s.section_id = sec.id AND s.schedule_id = ?
                  WHERE sec.term_id = ? AND (s.id IS NULL OR s.status IN ('in_progress', 'returned'))
                  ORDER BY sec.assigned_staff_id, sec.code", [$scheduleId, $termId]) as $r) {
                $mine[(int) $r['uid']][] = (string) $r['code'];
            }
            $out = [];
            foreach ($mine as $uid => $codes) {
                $n = count($codes);
                $out[$uid] = $n . ' of your sections ' . ($n === 1 ? 'is' : 'are') . ' not submitted yet: '
                    . implode(', ', array_slice($codes, 0, 5)) . ($n > 5 ? ' and ' . ($n - 5) . ' more' : '') . '.';
            }
            return $out;
        case 'officer_review':
            $sections = (int) schedDbRow("SELECT COUNT(*) AS n FROM scheduling_section_submissions WHERE schedule_id = ? AND status = 'submitted'",
                [$scheduleId])['n'];
            $special = (int) schedDbRow("SELECT COUNT(*) AS n FROM scheduling_special_classes WHERE term_id = ? AND status = 'pending'",
                [$termId])['n'];
            if ($sections + $special === 0) {
                return [];
            }
            $what = array_filter([
                $sections ? $sections . ' section' . ($sections === 1 ? '' : 's') : '',
                $special ? $special . ' special class request' . ($special === 1 ? '' : 's') : '',
            ]);
            return array_fill_keys($usersOf('academic_officer'), implode(' and ', $what) . ' wait' . ($sections + $special === 1 ? 's' : '') . ' for review.');
        case 'publishing':
            $status = (string) (schedDbRow('SELECT status FROM scheduling_schedules WHERE id = ?', [$scheduleId])['status'] ?? '');
            return $status === 'draft' ? array_fill_keys($usersOf('academic_officer'), 'The schedule is not published yet.') : [];
    }
    return [];
}

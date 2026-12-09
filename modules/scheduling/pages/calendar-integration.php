<?php
/**
 * SMS 2 - Class Schedule - Calendar Integration (P25, mockup p45)
 *
 * Put the teaching schedule in a phone or Google calendar. Own data only.
 *   Download .ics   one-time iCalendar file (RFC 5545) of the published classes.
 *   Google Calendar subscribes Google to the private link (leaves SMS 2).
 *   Private link    token link that always serves the latest published schedule;
 *                   Reset makes a new token and the old link stops at once. Only a hash of
 *                   the token is stored, so the full link is shown once, right after Make link
 *                   or Reset link; afterwards the page shows it masked (last 4 characters).
 * ?download=ics returns the file (only after the schedule is published).
 * The subscription endpoint is ics.php (API phase, slice 1).
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../includes/scheduling.php';

$teacherId = schedCurrentTeacherId();
$teacher = schedTeacher($teacherId);
$published = schedIsPublished();
$feed = $teacher ? schedCalendarFeed($teacherId) : null;

// The .ics download, sent before any page output.
if (($_GET['download'] ?? '') === 'ics' && schedAccess('calendar-integration') !== null && $teacher && $published) {
    $term = schedCurrentTerm();
    $name = 'bcp-schedule-' . preg_replace('/[^a-z0-9]+/', '-', strtolower(($term['academic_year'] ?? '') . '-' . ($term['semester'] ?? ''))) . '.ics';
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Cache-Control: private, no-store');
    echo schedTeacherIcs($teacherId, $feed['include'] ?? ['classes' => true, 'substitute' => true, 'proctor' => true, 'room_section' => true]);
    exit;
}

$pageTitle    = 'Calendar Integration';
$activeModule = 'scheduling';
$activePage   = 'calendar-integration';
$breadcrumbs  = [
    ['label' => 'Class Schedule', 'url' => BASE_URL . '/modules/scheduling/index.php'],
    ['label' => 'Calendar Integration', 'url' => null],
];
$pageBannerIcon = 'ti-calendar-share';
$pageBannerDescription = 'Put your teaching schedule in your phone or Google calendar.';

schedPreflight('calendar-integration');
schedHandlePost('calendar-integration', [
    'make_link' => 'schedActMakeFeedLink',
    'reset_link' => 'schedActResetFeedLink',
    'save_feed' => 'schedActSaveFeedSettings',
]);
require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
schedAssets();
renderBreadcrumbs($breadcrumbs);
schedRequirePage('calendar-integration');

$due = schedDeadline('publishing');
// The stored token is a hash, so the link is shown masked: only its last 4 characters.
$feedUrl = $feed ? rtrim((string) (defined('APP_URL') ? APP_URL : ''), '/') . BASE_URL . '/modules/scheduling/ics.php?t=' : '';
if ($feed && !preg_match('#^https?://#', $feedUrl)) {
    $feedUrl = (isset($_SERVER['HTTP_HOST']) ? ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . $_SERVER['HTTP_HOST']) : '')
        . BASE_URL . '/modules/scheduling/ics.php?t=';
}
// Right after Make link / Reset link the full link is shown once (the session keeps it for that one page).
$newToken = (string) ($_SESSION['sched_new_feed_token'] ?? '');
unset($_SESSION['sched_new_feed_token']);
$showFull = $feed && $newToken !== '' && substr($newToken, -4) === $feed['token_hint'];
$feedUrl .= $feed ? ($showFull ? $newToken : str_repeat('•', 12) . $feed['token_hint']) : '';
$include = $feed['include'] ?? ['classes' => true, 'substitute' => true, 'proctor' => true, 'room_section' => true];
?>

<div class="sched-page">
<?php if (!$teacher): ?>
    <div class="alert alert-warning sched-alert" role="status">Your account is not linked to a faculty record yet. Ask the Admin to link it.</div>
<?php else: ?>
<?php if (!$published): ?>
    <div class="alert alert-info sched-alert d-flex gap-2" role="status"><?= smsIcon('ti-info-circle', ['aria-hidden' => 'true']) ?>
        <span>Calendars carry <strong>published</strong> classes only. The schedule is not published yet<?= $due ? ' (due ' . e(schedShortDate($due['due_date'])) . ')' : '' ?>:
            you can subscribe now and the classes appear when it is published.</span></div>
<?php endif; ?>

<section class="card sched-card" aria-labelledby="sched-cal-ics-h">
    <div class="card-body d-flex flex-wrap flex-md-nowrap align-items-center gap-3">
        <span class="sched-cal-icon is-ics"><?= smsIcon('ti-file-download', ['aria-hidden' => 'true']) ?></span>
        <div class="flex-grow-1">
            <h2 class="h6 mb-1" id="sched-cal-ics-h">Download .ics file</h2>
            <p class="small text-muted mb-0">A one-time copy of this term's classes for any calendar app. It does not update by itself.</p>
        </div>
        <?php if ($published): ?>
            <a class="btn btn-light flex-shrink-0" href="<?= e((string) schedPageUrl('calendar-integration', ['download' => 'ics'])) ?>"><?= smsIcon('ti-download', ['aria-hidden' => 'true']) ?> Download</a>
        <?php else: ?>
            <span class="d-inline-block" tabindex="0" title="Available when the schedule is published"><button type="button" class="btn btn-light" disabled><?= smsIcon('ti-download', ['aria-hidden' => 'true']) ?> Download</button></span>
        <?php endif; ?>
    </div>
</section>

<section class="card sched-card" aria-labelledby="sched-cal-g-h">
    <div class="card-body d-flex flex-wrap flex-md-nowrap align-items-center gap-3">
        <span class="sched-cal-icon is-google"><?= smsIcon('ti-brand-google', ['aria-hidden' => 'true']) ?></span>
        <div class="flex-grow-1">
            <h2 class="h6 mb-1" id="sched-cal-g-h">Add to Google Calendar</h2>
            <p class="small text-muted mb-0">Subscribes Google Calendar to your private link, so changes appear automatically (Google refreshes every few hours). Do it right after you make or reset your link, while the full link is shown.</p>
        </div>
        <?php if (!schedUsesDatabase()): ?>
        <button type="button" class="btn btn-primary flex-shrink-0" <?= $feed ? '' : 'disabled' ?>
                data-sched-action="Preview only: Google Calendar opens with your private link right after you make or reset it, once the calendar feed is live (API phase).">
            <?= smsIcon('ti-plus', ['aria-hidden' => 'true']) ?> Add to Google Calendar</button>
        <?php elseif ($showFull): ?>
        <a class="btn btn-primary flex-shrink-0" target="_blank" rel="noopener noreferrer"
           href="<?= e('https://calendar.google.com/calendar/r?cid=' . rawurlencode((string) preg_replace('#^https?://#', 'webcal://', $feedUrl))) ?>">
            <?= smsIcon('ti-plus', ['aria-hidden' => 'true']) ?> Add to Google Calendar</a>
        <?php else: ?>
        <span class="d-inline-block flex-shrink-0" tabindex="0" title="<?= $feed ? 'Reset your link: the full link is needed and it is shown only right after you make or reset it' : 'Make your private link first' ?>">
            <button type="button" class="btn btn-primary" disabled><?= smsIcon('ti-plus', ['aria-hidden' => 'true']) ?> Add to Google Calendar</button></span>
        <?php endif; ?>
    </div>
</section>

<section class="card sched-card" aria-labelledby="sched-cal-link-h">
    <div class="card-body">
        <div class="sched-card-head"><h2 id="sched-cal-link-h"><?= smsIcon('ti-link', ['aria-hidden' => 'true']) ?> Private subscription link</h2></div>
        <?php if ($feed): ?>
            <?php if ($showFull): ?>
                <div class="alert alert-warning sched-alert d-flex gap-2" role="status"><?= smsIcon('ti-eye', ['aria-hidden' => 'true']) ?>
                    <span>This is your full link. <strong>Copy it now</strong>: it is shown only this once.</span></div>
            <?php endif; ?>
            <div class="d-flex flex-wrap gap-2">
                <label class="visually-hidden" for="calLink"><?= $showFull ? 'Subscription link' : 'Subscription link (hidden except its last 4 characters)' ?></label>
                <input class="form-control font-monospace flex-grow-1 w-auto" id="calLink" value="<?= e($feedUrl) ?>" readonly>
                <?php if ($showFull): ?>
                    <button type="button" class="btn btn-primary" data-sched-copy="#calLink"><?= smsIcon('ti-copy', ['aria-hidden' => 'true']) ?> Copy</button>
                <?php endif; ?>
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#schedResetLinkModal"><?= smsIcon('ti-refresh', ['aria-hidden' => 'true']) ?> Reset link</button>
            </div>
            <p class="small text-muted mt-2 mb-0">For your safety SMS 2 keeps only a fingerprint of the link, so the full link is shown once, right after you make or reset it.
                Lost it? Reset the link and subscribe again (the old one stops at once).</p>
            <p class="small text-muted mt-1 mb-0">Use the link in Outlook or Apple Calendar (“Subscribe to calendar”). Anyone with the link can see your schedule — reset it if it was shared.
                The Super Admin can also revoke it. Made <?= e(schedShortDate(substr($feed['created_at'], 0, 10))) ?><?= $feed['last_used_at'] ? ' · last used ' . e(schedWhen($feed['last_used_at'])) : ' · not used yet' ?>.</p>
        <?php else: ?>
            <p class="text-muted">You don't have a private link yet.</p>
            <?= schedActionButton('make_link', [], 'Preview only: your private link is not made yet.', 'btn btn-primary', 'Make my link',
                smsIcon('ti-link', ['aria-hidden' => 'true']) . ' Make my link') ?>
        <?php endif; ?>
    </div>
</section>

<section class="card sched-card" aria-labelledby="sched-cal-inc-h">
    <div class="card-body">
        <div class="sched-card-head"><h2 id="sched-cal-inc-h"><?= smsIcon('ti-list-check', ['aria-hidden' => 'true']) ?> What the feed includes</h2></div>
        <form method="post" novalidate data-no-loader <?= schedFormMode('Preview only: your feed settings are not saved yet.') ?>>
            <?= csrfField() ?><?= schedActionField('save_feed') ?>
            <div class="d-flex flex-wrap gap-2 mb-3">
                <?php foreach (['classes' => 'Published classes', 'substitute' => 'Substitute duties (dated)', 'proctor' => 'Proctor duties (exams)', 'room_section' => 'Room and section in each event'] as $k => $label): ?>
                    <div class="form-check sched-check-pill">
                        <input class="form-check-input" type="checkbox" id="inc_<?= e($k) ?>" name="include[]" value="<?= e($k) ?>" <?= !empty($include[$k]) ? 'checked' : '' ?><?= $k === 'classes' ? ' disabled title="Always in the feed"' : '' ?>>
                        <label class="form-check-label" for="inc_<?= e($k) ?>"><?= e($label) ?></label>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="submit" class="btn btn-light btn-sm" <?= $feed ? '' : 'disabled' ?>><?= smsIcon('ti-device-floppy', ['aria-hidden' => 'true']) ?> Save</button>
            <span class="small text-muted ms-2"><?= $feed ? 'Leave days are removed from your classes; the substitute sees them instead.' : 'Make your private link first: these settings belong to it.' ?></span>
        </form>
    </div>
</section>

<div class="d-flex flex-wrap gap-2">
    <?= schedPageLink('my-teaching-schedule', 'Back to My Schedule', 'btn btn-light btn-sm') ?>
</div>

<?php if ($feed): ?>
<div class="modal fade" id="schedResetLinkModal" tabindex="-1" aria-labelledby="schedResetLinkTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="post" novalidate data-no-loader data-sched-close
              <?= schedFormMode('Preview only: your link is not reset yet. When it is, the old link stops working at once.') ?>>
            <div class="modal-header">
                <h2 class="modal-title h5 d-flex align-items-center gap-2" id="schedResetLinkTitle"><?= smsIcon('ti-refresh', ['aria-hidden' => 'true', 'class' => 'text-danger']) ?> Reset link</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?= csrfField() ?><?= schedActionField('reset_link') ?>
                <p class="mb-2">Make a new private link?</p>
                <ul class="sched-effects mb-0">
                    <li><?= smsIcon('ti-link-off', ['aria-hidden' => 'true']) ?><span>The old link stops working at once, in every calendar that uses it.</span></li>
                    <li><?= smsIcon('ti-refresh', ['aria-hidden' => 'true']) ?><span>Subscribe again with the new link (Google Calendar: remove the old calendar first).</span></li>
                    <li><?= smsIcon('ti-eye', ['aria-hidden' => 'true']) ?><span>The new link is shown once: copy it before you leave the page.</span></li>
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger"><?= smsIcon('ti-refresh', ['aria-hidden' => 'true']) ?> Reset link</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>

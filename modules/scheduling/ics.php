<?php
/**
 * SMS 2 - Class Schedule - private calendar feed (API phase).
 *   GET ics.php?t=<token>  →  text/calendar (RFC 5545) of the link owner's published classes,
 *   substitute duties and proctor duties, as set on P25 Calendar Integration.
 * No sign-in: calendar apps cannot sign in, so the secret token is the key (includes/feed.php).
 * A wrong, reset or revoked link gets the same 404 answer, so a guess learns nothing.
 * Only the database has links; with the sample data every link answers 404.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/includes/page-data.php';
require_once __DIR__ . '/includes/feed.php';

header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'HEAD') {
    http_response_code(405);
    header('Allow: GET, HEAD');
    header('Content-Type: text/plain; charset=utf-8');
    echo "Use GET.\n";
    exit;
}

$feed = schedUsesDatabase() ? schedFeedLookup(is_string($_GET['t'] ?? null) ? $_GET['t'] : '') : null;
if ($feed === null) {
    http_response_code(404);
    header('Cache-Control: no-store');
    header('Content-Type: text/plain; charset=utf-8');
    echo "This calendar link does not work. It may have been reset: make a new one in SMS 2 (Class Schedule, Calendar Integration).\n";
    exit;
}

$body = schedTeacherIcs($feed['teacher_id'], $feed['include']);
schedFeedTouch($feed, date('Y-m-d H:i:s'));
header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: inline; filename="bcp-teaching-schedule.ics"');
header('Cache-Control: private, max-age=900');
header('Content-Length: ' . strlen($body));
if ($method === 'GET') {
    echo $body;
}

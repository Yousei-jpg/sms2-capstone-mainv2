<?php
/**
 * The start of the Class Schedule CLI tools (worker.php, fm-events.php): a web request gets
 * 404, then config/config.php is loaded. The links in the notices these tools send must be
 * the site's web address, as a web request makes them, but config.php reads the site folder
 * from SCRIPT_NAME, which a CLI run does not have. So SCRIPT_NAME is set first: a copy under
 * XAMPP's htdocs is served at /<its folder>, any other copy at the web root (the container's
 * /var/www/html). SMS2_BASE_URL, APP_BASE_URL and SMS2_LOCAL_BASE_URL still come first.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$_SERVER['SCRIPT_NAME'] = (preg_match('~/htdocs(/[^/].*)$~i', str_replace('\\', '/', dirname(__DIR__, 3)), $schedSite) ? $schedSite[1] : '')
    . '/modules/scheduling/tools/' . basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? 'cli.php'));
unset($schedSite);
require dirname(__DIR__, 3) . '/config/config.php';

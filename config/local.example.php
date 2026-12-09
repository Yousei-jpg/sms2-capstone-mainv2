<?php
/**
 * Optional machine-specific settings.
 *
 * Copy this file to config/local.php only on the computer that needs custom
 * values. Keep config/local.php private if it contains real passwords.
 */

// Optional: Cursor API key for AI document analysis and scheduling helpers.
// Prefer storage/keys/cursor_api_key (gitignored) instead of committing a real key.
// define('CURSOR_API_KEY', '');

define('SMS2_LOCAL_BASE_URL', '/sms2_system');

// Optional: the site address for links in e-mails, scheme and host only (no folder), used by the
// Class Schedule e-mail notices. On a host, the SMS2_APP_URL environment variable does the same.
// define('SMS2_LOCAL_APP_URL', 'https://sms2.example.edu.ph');

// Main SMS2 database.
define('DB_HOST', 'localhost');
define('DB_NAME', 'sms2_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Optional module databases. These default to the main DB host/user/password.
define('CRAD_DB_NAME', 'crad_db');
define('STUDENT_PORTAL_DB_NAME', 'student_portal_db');
define('REPORTS_DB_NAME', 'reports_db');
define('USERMGMT_DB_NAME', 'user_management_db');

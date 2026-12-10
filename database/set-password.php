<?php
/**
 * Sets a new password for one account, typed in the terminal (never on the command line,
 * never saved anywhere but as a hash). For a forgotten or lost temporary password.
 *
 *     php database/set-password.php <username>
 *
 * Changes sms2_db, and sms2_demo too when it exists (the Class Schedule demo copies its
 * accounts from sms2_db, so both keep the same password). A copy that names its own databases
 * in config/local.php (SMS2_DEMO_SOURCE_DB / SMS2_DEMO_DB, as the USB setup does) changes those. The account is unlocked, its
 * failed sign-ins cleared, and the sign-in throttle of this computer (login_throttles) is
 * cleared too; it does not have to change the password at the next sign-in.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$username = trim((string) ($argv[1] ?? ''));
if ($username === '') {
    fwrite(STDERR, "Usage: php database/set-password.php <username>\n");
    exit(2);
}

require_once __DIR__ . '/../config/database.php';

$server = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$source = getenv('SMS2_DEMO_SOURCE_DB') ?: 'sms2_db';
$databases = array_values(array_filter([$source, getenv('SMS2_DEMO_DB') ?: 'sms2_demo'],
    static fn(string $db): bool => $server->query("SHOW DATABASES LIKE '" . $db . "'")->fetchColumn() !== false));

$found = [];
foreach ($databases as $db) {
    $st = $server->prepare('SELECT id, role_key, status FROM `' . $db . '`.users WHERE username = ?');
    $st->execute([$username]);
    if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
        $found[$db] = $row;
    }
}
if (!$found) {
    fwrite(STDERR, "No account \"$username\" in " . implode(' or ', $databases) . ".\n");
    exit(1);
}
$first = reset($found);
echo "Account \"$username\" (" . $first['role_key'] . ', ' . $first['status'] . ') in ' . implode(' and ', array_keys($found)) . ".\n";

$min = 8;
try {
    $v = $server->query('SELECT setting_value FROM `' . $source . "`.system_settings WHERE setting_key = 'min_password_length'")->fetchColumn();
    if ($v !== false && (int) $v > 0) {
        $min = (int) $v;
    }
} catch (Throwable $e) {
    // No settings table: keep 8.
}

$ask = static function (string $prompt): string {
    echo $prompt;
    if (DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec')) {
        @shell_exec('stty -echo 2>/dev/null');
    }
    $line = fgets(STDIN);
    if (DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec')) {
        @shell_exec('stty echo 2>/dev/null');
        echo "\n";
    }
    return rtrim((string) $line, "\r\n");
};
echo "Type it where nobody can read your screen.\n";
$password = $ask("New password (at least $min characters): ");
if (mb_strlen($password) < $min) {
    fwrite(STDERR, "Too short: at least $min characters. Nothing changed.\n");
    exit(1);
}
if ($ask('Type it again: ') !== $password) {
    fwrite(STDERR, "The two did not match. Nothing changed.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
foreach (array_keys($found) as $db) {
    $server->prepare('UPDATE `' . $db . '`.users
                         SET password_hash = ?, password_changed_at = NOW(), must_change_password = 0,
                             failed_login_attempts = 0, locked_until = NULL
                       WHERE username = ?')->execute([$hash, $username]);
    try {
        $server->exec('DELETE FROM `' . $db . '`.login_throttles');   // wrong tries before this: start again
    } catch (Throwable $e) {
        // No throttle table in this database.
    }
}
echo "Done: \"$username\" signs in with the new password in " . implode(' and ', array_keys($found)) . ".\n";

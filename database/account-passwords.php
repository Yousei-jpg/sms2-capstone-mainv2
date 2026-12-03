<?php
/**
 * Passwords for seeded accounts. They never live in the repository.
 *
 * Optional private file (Git ignores everything in storage/keys/):
 *
 *     storage/keys/account-passwords.php
 *     <?php
 *     return [
 *         'superadmin' => 'a strong password',
 *         'registrar'  => 'another strong password',
 *     ];
 *
 * An account with no entry in that file gets a random temporary password.
 * The seed script prints it once and the user must change it at first sign-in.
 */
declare(strict_types=1);

/** @return array<string, string> username => password */
function smsSeedPasswordMap(): array
{
    static $map = null;
    if ($map === null) {
        $file = dirname(__DIR__) . '/storage/keys/account-passwords.php';
        $loaded = is_file($file) ? require $file : [];
        $map = is_array($loaded) ? $loaded : [];
    }
    return $map;
}

/** A random password with upper case, lower case, a digit and a symbol. */
function smsRandomTemporaryPassword(int $length = 14): string
{
    $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!@#$%*-_'];
    $all = implode('', $sets);
    $chars = [];
    foreach ($sets as $set) {
        $chars[] = $set[random_int(0, strlen($set) - 1)];
    }
    while (count($chars) < $length) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }
    return implode('', $chars);
}

/**
 * @return array{0: string, 1: bool} [password, isTemporary]
 */
function smsSeedPassword(string $username): array
{
    $map = smsSeedPasswordMap();
    $password = $map[$username] ?? '';
    if (is_string($password) && $password !== '') {
        return [$password, false];
    }
    return [smsRandomTemporaryPassword(), true];
}

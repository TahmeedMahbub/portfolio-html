<?php
/**
 * Manage dashboard users.
 *   php bin/admin.php create <username>     (prompts for a password)
 *   php bin/admin.php password <username>   (reset a password; signs out existing sessions)
 *   php bin/admin.php list
 *   php bin/admin.php delete <username>
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_DIR . '/admin/auth.php';

function prompt_password(string $label): string
{
    $env = getenv('ADMIN_PASSWORD');           // non-interactive use (CI, scripts)
    if ($env !== false && $env !== '') {
        return $env;
    }
    fwrite(STDOUT, $label);
    if (DIRECTORY_SEPARATOR === '/') {
        @system('stty -echo');
    }
    $pw = rtrim((string) fgets(STDIN), "\r\n");
    if (DIRECTORY_SEPARATOR === '/') {
        @system('stty echo');
    }
    fwrite(STDOUT, "\n");
    return $pw;
}

$cmd = $argv[1] ?? '';
$user = strtolower(trim($argv[2] ?? ''));

try {
    switch ($cmd) {
        case 'create':
        case 'password':
            if ($user === '') {
                throw new InvalidArgumentException('Username required.');
            }
            $pw = prompt_password('Password: ');
            $pw2 = getenv('ADMIN_PASSWORD') ? $pw : prompt_password('Repeat password: ');
            if (($problem = admin_password_problem($pw, $pw2, $user)) !== null) {
                throw new InvalidArgumentException($problem);
            }
            if ($cmd === 'create') {
                admin_create($user, $pw);
                echo "Admin '$user' created.\n";
            } else {
                $n = db_exec('UPDATE an_admins SET password_hash = ?, password_changed_at = ? WHERE username = ?', [
                    password_hash($pw, PASSWORD_DEFAULT), date('Y-m-d H:i:s', time() + 1), $user,
                ]);
                echo $n ? "Password updated for '$user'.\n" : "No such admin '$user'.\n";
            }
            break;
        case 'list':
            foreach (db_all('SELECT username, created_at, last_login_at, last_login_ip FROM an_admins ORDER BY id') as $r) {
                printf("%-24s created %s  last login %s %s\n", $r['username'], $r['created_at'], $r['last_login_at'] ?? 'never', $r['last_login_ip'] ?? '');
            }
            break;
        case 'delete':
            $n = db_exec('DELETE FROM an_admins WHERE username = ?', [$user]);
            echo $n ? "Deleted '$user'.\n" : "No such admin '$user'.\n";
            break;
        default:
            fwrite(STDERR, "Usage: php bin/admin.php create|password|delete <username> | list\n");
            exit(1);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}

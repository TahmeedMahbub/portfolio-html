<?php
/**
 * Minimal migration runner: applies database/migrations/*.sql in name order,
 * recording each in an_migrations. Used by bin/migrate.php and the web setup.
 */

declare(strict_types=1);

/** @return string[] names of the migrations applied in this run */
function migrate_run(): array
{
    $pdo = db();
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS an_migrations (
            version VARCHAR(191) NOT NULL PRIMARY KEY,
            applied_at DATETIME NOT NULL
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $done = array_flip(array_column(db_all('SELECT version FROM an_migrations'), 'version'));

    $files = glob(APP_ROOT . '/database/migrations/*.sql') ?: [];
    sort($files, SORT_STRING);
    $applied = [];
    foreach ($files as $file) {
        $version = basename($file, '.sql');
        if (isset($done[$version])) {
            continue;
        }
        foreach (migrate_split((string) file_get_contents($file)) as $statement) {
            $pdo->exec($statement);
        }
        db_exec('INSERT INTO an_migrations (version, applied_at) VALUES (?, ?)', [$version, now()]);
        app_log('info', 'Migration applied', ['version' => $version]);
        $applied[] = $version;
    }
    return $applied;
}

/** @return string[] pending migration names */
function migrate_pending(): array
{
    try {
        $done = array_flip(array_column(db_all('SELECT version FROM an_migrations'), 'version'));
    } catch (PDOException $e) {
        $done = [];
    }
    $pending = [];
    foreach (glob(APP_ROOT . '/database/migrations/*.sql') ?: [] as $file) {
        if (!isset($done[basename($file, '.sql')])) {
            $pending[] = basename($file, '.sql');
        }
    }
    sort($pending);
    return $pending;
}

/** Split a SQL file into statements (no stored procedures in our migrations). */
function migrate_split(string $sql): array
{
    $lines = [];
    foreach (preg_split('/\R/', $sql) ?: [] as $line) {
        if (preg_match('/^\s*--/', $line)) {
            continue;
        }
        $lines[] = $line;
    }
    $out = [];
    foreach (preg_split('/;\s*(?:\R|$)/', implode("\n", $lines)) ?: [] as $stmt) {
        if (trim($stmt) !== '') {
            $out[] = trim($stmt);
        }
    }
    return $out;
}

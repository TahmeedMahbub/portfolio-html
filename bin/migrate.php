<?php
/**
 * Apply pending database migrations.
 *   php bin/migrate.php            apply
 *   php bin/migrate.php --status   list pending migrations
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_DIR . '/lib/migrate.php';

if (in_array('--status', $argv, true)) {
    $pending = migrate_pending();
    echo $pending ? "Pending:\n  " . implode("\n  ", $pending) . "\n" : "Up to date.\n";
    exit(0);
}
$applied = migrate_run();
echo $applied ? "Applied:\n  " . implode("\n  ", $applied) . "\n" : "Nothing to migrate; database is up to date.\n";

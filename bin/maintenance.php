<?php
/**
 * Scheduled housekeeping. Run daily from cron, e.g.
 *   15 3 * * * /usr/bin/php /home/USER/owner.hishabiz.com/bin/maintenance.php
 *
 * - deletes analytics older than DATA_RETENTION_DAYS
 * - expires geo cache and rate-limit rows
 * - retries failed / pending geolocation lookups (up to 40 per run)
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_DIR . '/lib/maintenance.php';

$pruned = analytics_prune(config_int('DATA_RETENTION_DAYS', 730));
$geo = analytics_geo_retry(40);
printf("Pruned %d sessions. Geo retried %d, resolved %d.\n", $pruned, $geo['tried'], $geo['ok']);

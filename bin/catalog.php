<?php

// The local catalog from the command line (src/CatalogUpdater.php, src/CatalogBackfill.php):
//   php bin/catalog.php scheduled        refresh when catalog.refresh_days says so, then backfill
//   php bin/catalog.php refresh [--force]
//   php bin/catalog.php backfill [--all]
// start.sh runs "scheduled" once at start and then every hour.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\CatalogBackfill;
use Studstash\CatalogUpdater;
use Studstash\Config;
use Studstash\Library;
use Studstash\Log;

$config = Config::load();
$log = new Log('php://stdout');
if ($config->error !== null) {
    $log->line('config', 'ERROR: ' . $config->error);
}
$library = new Library($config->dataDir, $config->publicPrefix(), $log);
$updater = CatalogUpdater::fromConfig($config, $log);
$flag = in_array('--force', $argv, true) || in_array('--all', $argv, true);
switch ($argv[1] ?? '') {
    case 'scheduled':
        $updater->scheduled($config, $library);
        break;
    case 'refresh':
        $r = $updater->refresh($flag);
        if ($r['ok']) {
            (new CatalogBackfill($library, $updater->catalog, $log))->run();
        }
        exit($r['ok'] || $r['result'] === 'wait' ? 0 : 1);
    case 'backfill':
        (new CatalogBackfill($library, $updater->catalog, $log))->run($flag);
        break;
    default:
        fwrite(STDERR, "usage: php bin/catalog.php scheduled|refresh [--force]|backfill [--all]\n");
        exit(2);
}

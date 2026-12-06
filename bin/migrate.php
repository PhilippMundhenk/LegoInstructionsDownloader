<?php

// Moves set folders of earlier versions into sets/lego/ (src/Migrator.php). Run at container start:
//   php bin/migrate.php [data folder]

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\Library;
use Studstash\Log;
use Studstash\Migrator;

$env = getenv();
if (isset($argv[1]) && $argv[1] !== '') {
    $env['STUDSTASH_DATA_DIR'] = $argv[1];
}
$config = Config::load($env);
$log = new Log('php://stdout');
if ($config->error !== null) {
    $log->line('config', 'ERROR: ' . $config->error);
}
(new Migrator(new Library($config->dataDir, $config->publicPrefix(), $log), $log))->run();

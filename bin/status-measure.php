<?php

// Measures the slow part of the status page (disk use, problems of the sets, #123) into
// cache/status.json; started in the background by status.php when the last measurement is old.
//   php bin/status-measure.php [data folder]

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\Health;
use Studstash\Log;

set_time_limit(0);
$env = getenv();
if (($argv[1] ?? '') !== '') {
    $env['STUDSTASH_DATA_DIR'] = $argv[1];
}
$config = Config::load($env);
Health::fromConfig($config, new Log($config->logFile()))->measure();

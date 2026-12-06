<?php

// Runs the download queue (src/QueueWorker.php) until no job is waiting:
//   php bin/queue.php [data folder]
// Started in the background by the app after a job was added, and by start.sh at start (jobs that
// were running when the container stopped are queued again). Only one worker runs at a time.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\Log;
use Studstash\QueueWorker;

set_time_limit(0);
$env = getenv();
if (($argv[1] ?? '') !== '') {
    $env['STUDSTASH_DATA_DIR'] = $argv[1];
}
$config = Config::load($env);
$log = new Log($config->logFile());
QueueWorker::fromConfig($config, $log)->run();

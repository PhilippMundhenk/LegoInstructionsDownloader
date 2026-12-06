<?php

// JSON endpoints of the import (#28): import-api.php?action=preview|apply. Logic in src/ImportApi.php.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\Import;
use Studstash\ImportApi;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\Queue;
use Studstash\RebrickableSets;

set_time_limit(0);
// any failure becomes a JSON answer with a message, never an empty HTTP 500 (#117)
$response = Studstash\ApiGuard::run(function (): Studstash\Response {
    $config = Config::load();
    $log = new Log($config->logFile());
    $queue = new Queue($config->dataDir, $log);
    $import = new Import(new Library($config->dataDir, $config->publicPrefix(), $log), new RebrickableSets($config->dataDir . '/catalog/rebrickable/sets.csv'), $queue);
    $wake = $config->get('queue', 'autostart') === true ? fn (): bool => Queue::spawnWorker($config->dataDir) : null;
    return (new ImportApi($import, $log, Mode::fromConfig($config), $wake))->handle(
        (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        (string) ($_GET['action'] ?? ''),
        $_POST,
        $_SERVER,
        $_FILES,
        $_COOKIE,
    );
});
Studstash\ApiGuard::send($response);

<?php

// JSON endpoints of the manual part corrections (#47): parts-api.php?action=…. Logic in src/PartsApi.php.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Catalog;
use Studstash\Config;
use Studstash\Integration;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\PartNumbers;
use Studstash\PartsApi;
use Studstash\PhotoParts;
use Studstash\Queue;

// any failure becomes a JSON answer with a message, never an empty HTTP 500 (#117)
$response = Studstash\ApiGuard::run(function (): Studstash\Response {
    $config = Config::load();
    $log = new Log($config->logFile());
    $catalog = new Catalog($config->dataDir);
    $wake = $config->get('queue', 'autostart') === true ? fn (): bool => Queue::spawnWorker($config->dataDir) : null;
    return (new PartsApi(new Library($config->dataDir, $config->publicPrefix(), $log), $catalog, $log, null, Mode::fromConfig($config), PhotoParts::fromConfig($config, $catalog), PartNumbers::fromConfig($config, $log), $wake, Integration::fromConfig($config)))->handle(
        (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        (string) ($_GET['action'] ?? ''),
        $_GET,
        $_POST,
        $_SERVER,
        $_FILES,
        $_COOKIE,
    );
});
Studstash\ApiGuard::send($response);

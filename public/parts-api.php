<?php

// JSON endpoints of the manual part corrections (#47): parts-api.php?action=…. Logic in src/PartsApi.php.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Catalog;
use Studstash\Config;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\PartsApi;

// any failure becomes a JSON answer with a message, never an empty HTTP 500 (#117)
$response = Studstash\ApiGuard::run(function (): Studstash\Response {
    $config = Config::load();
    $log = new Log($config->logFile());
    return (new PartsApi(new Library($config->dataDir, $config->publicPrefix(), $log), new Catalog($config->dataDir), $log, null, Mode::fromConfig($config)))->handle(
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

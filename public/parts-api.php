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

$config = Config::load();
$log = new Log($config->logFile());
$response = (new PartsApi(new Library($config->dataDir, $config->publicPrefix(), $log), new Catalog($config->dataDir), $log, null, Mode::fromConfig($config)))->handle(
    (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    (string) ($_GET['action'] ?? ''),
    $_GET,
    $_POST,
    $_SERVER,
    $_FILES,
    $_COOKIE,
);
http_response_code($response->status);
header('Content-Type: ' . $response->contentType);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
echo $response->body;

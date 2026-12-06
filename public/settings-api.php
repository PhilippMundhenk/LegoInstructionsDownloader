<?php

// JSON endpoints of the settings page (#90): settings-api.php?action=set|pin. Logic in src/SettingsApi.php.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\Log;
use Studstash\Mode;
use Studstash\SettingsApi;

$config = Config::load();
$response = (new SettingsApi($config, Mode::fromConfig($config), new Log($config->logFile())))->handle(
    (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    (string) ($_GET['action'] ?? ''),
    $_POST,
    $_SERVER,
    $_COOKIE,
);
http_response_code($response->status);
header('Content-Type: ' . $response->contentType);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
foreach ($response->headers as $line) {
    header($line, false);
}
echo $response->body;

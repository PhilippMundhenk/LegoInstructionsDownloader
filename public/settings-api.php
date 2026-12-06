<?php

// JSON endpoints of the settings page (#90): settings-api.php?action=set|pin. Logic in src/SettingsApi.php.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\Log;
use Studstash\Mode;
use Studstash\SettingsApi;

// any failure becomes a JSON answer with a message, never an empty HTTP 500 (#117)
$response = Studstash\ApiGuard::run(function (): Studstash\Response {
    $config = Config::load();
    return (new SettingsApi($config, Mode::fromConfig($config), new Log($config->logFile())))->handle(
        (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        (string) ($_GET['action'] ?? ''),
        $_POST,
        $_SERVER,
        $_COOKIE,
    );
});
Studstash\ApiGuard::send($response);

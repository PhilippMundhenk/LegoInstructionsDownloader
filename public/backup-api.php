<?php

// JSON endpoint of the restore (#34): backup-api.php?action=restore. Logic in src/BackupApi.php.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Backup;
use Studstash\BackupApi;
use Studstash\Config;
use Studstash\Log;
use Studstash\Mode;

// any failure becomes a JSON answer with a message, never an empty HTTP 500 (#117)
$response = Studstash\ApiGuard::run(function (): Studstash\Response {
    $config = Config::load();
    return (new BackupApi(new Backup($config->dataDir, new Log($config->logFile())), Mode::fromConfig($config)))->handle(
        (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        (string) ($_GET['action'] ?? ''),
        $_POST,
        $_SERVER,
        $_FILES,
        $_COOKIE,
    );
});
Studstash\ApiGuard::send($response);

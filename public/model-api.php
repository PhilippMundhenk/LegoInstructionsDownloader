<?php

// The 3D model endpoints (#42): model-api.php?action=…. Logic in src/ModelApi.php.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\ModelApi;

$response = ModelApi::fromConfig(Config::load())->handle(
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
foreach ($response->headers as $line) {
    header($line);
}
echo $response->body;

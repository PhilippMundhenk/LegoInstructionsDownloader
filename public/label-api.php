<?php

// The label endpoints (#35): label-api.php?action=…. Logic in src/LabelApi.php; 404 while labels are off.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\LabelApi;

$response = LabelApi::fromConfig(Config::load())->handle(
    (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    (string) ($_GET['action'] ?? ''),
    $_GET,
    $_POST,
    $_SERVER,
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

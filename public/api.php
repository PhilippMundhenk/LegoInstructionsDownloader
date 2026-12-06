<?php

// JSON endpoints: api.php?action=download|delete|rename|sold|add|brand|mode|brands|backfill|sources|variants|log|health. Logic lives in src/Api.php.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Api;
use Studstash\Config;
use Studstash\I18n;

set_time_limit(0);
[$locale] = I18n::resolve([], $_COOKIE, (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
$response = Api::fromConfig(Config::load(), new I18n($locale))->handle(
    (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    (string) ($_GET['action'] ?? ''),
    ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' ? $_GET : $_POST,
    $_SERVER,
    $_FILES,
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

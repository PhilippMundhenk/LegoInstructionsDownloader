<?php

// JSON endpoints: api.php?action=download|delete|rename|sold|add|brand|mode|brands|backfill|sources|variants|log|health. Logic lives in src/Api.php.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Api;
use Studstash\Config;
use Studstash\I18n;

set_time_limit(0);
// any failure becomes a JSON answer with a message, never an empty HTTP 500 (#117)
$response = Studstash\ApiGuard::run(function (): Studstash\Response {
    [$locale] = I18n::resolve([], $_COOKIE, (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
    return Api::fromConfig(Config::load(), new I18n($locale))->handle(
        (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        (string) ($_GET['action'] ?? ''),
        ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' ? $_GET : $_POST,
        $_SERVER,
        $_FILES,
        $_COOKIE,
    );
});
Studstash\ApiGuard::send($response);

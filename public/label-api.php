<?php

// The label endpoints (#35): label-api.php?action=…. Logic in src/LabelApi.php; 404 while labels are off.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\ApiGuard;
use Studstash\Config;
use Studstash\LabelApi;
use Studstash\Response;

// any failure becomes a JSON answer with a message, never an empty HTTP 500 (#117)
ApiGuard::send(ApiGuard::run(fn (): Response => LabelApi::fromConfig(Config::load())->handle(
    (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    (string) ($_GET['action'] ?? ''),
    $_GET,
    $_POST,
    $_SERVER,
    $_COOKIE,
)));

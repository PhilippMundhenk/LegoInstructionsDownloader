<?php

// The source simulator for PHP's built-in server:
//   php -S 127.0.0.1:8865 tools/source-sim/router.php
// Simulator.php holds the logic and is covered by tests/php/SimulatorTest.php.

declare(strict_types=1);

require __DIR__ . '/Simulator.php';

$response = (new Studstash\SourceSim\Simulator(__DIR__ . '/sets.json'))->handle(
    (string) $_SERVER['REQUEST_METHOD'],
    (string) $_SERVER['REQUEST_URI'],
    'http://' . $_SERVER['HTTP_HOST'],
    (string) file_get_contents('php://input'),
    getallheaders(),
);
http_response_code($response[0]);
header('Content-Type: ' . $response[1]);
foreach ($response[3] ?? [] as $name => $value) {
    header("$name: $value");
}
echo $response[2];

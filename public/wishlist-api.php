<?php

// JSON endpoints of the wishlist (#27): wishlist-api.php?action=list|add|remove|got. Logic in src/WishlistApi.php.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\Queue;
use Studstash\RebrickableSets;
use Studstash\Wishlist;
use Studstash\WishlistApi;

// any failure becomes a JSON answer with a message, never an empty HTTP 500 (#117)
$response = Studstash\ApiGuard::run(function (): Studstash\Response {
    $config = Config::load();
    $log = new Log($config->logFile());
    $wake = $config->get('queue', 'autostart') === true ? fn (): bool => Queue::spawnWorker($config->dataDir) : null;
    return (new WishlistApi(
        new Wishlist($config->dataDir, $log),
        new Library($config->dataDir, $config->publicPrefix(), $log),
        new RebrickableSets($config->dataDir . '/catalog/rebrickable/sets.csv'),
        new Queue($config->dataDir, $log),
        $log,
        Mode::fromConfig($config),
        $wake,
    ))->handle(
        (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        (string) ($_GET['action'] ?? ''),
        $_POST,
        $_SERVER,
        $_COOKIE,
        $_GET,
    );
});
Studstash\ApiGuard::send($response);

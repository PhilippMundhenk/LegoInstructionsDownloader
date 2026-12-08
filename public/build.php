<?php

// What can be built from the parts in the house (#22). Logic and markup live in src/ (BuildIndex, Buildable, Mocs, BuildPage, templates/build.php).

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\BuildPage;
use Studstash\Catalog;
use Studstash\Config;
use Studstash\I18n;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\PartsLibrary;
use Studstash\Queue;
use Studstash\RebrickableMocs;

$config = Config::load();
$log = new Log($config->logFile());
if ($config->error !== null) {
    $log->line('config', 'ERROR: ' . $config->error);
}
[$locale, $store] = I18n::resolve($_GET, $_COOKIE, (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
if ($store) {
    setcookie('lang', $locale, ['expires' => time() + 365 * 24 * 3600, 'path' => '/', 'samesite' => 'Lax']);
}
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; object-src 'none'; frame-ancestors 'none'; base-uri 'none'");
$version = (string) max(array_map(fn (string $f): int => @filemtime(__DIR__ . "/$f") ?: 1, ['js/chrome.js', 'js/parts.js', 'js/corrections.js', 'css/main.css', 'css/parts.css', 'css/corrections.css', 'css/loose.css', 'css/build.css']));
$catalog = new Catalog($config->dataDir);
$sets = new Library($config->dataDir, $config->publicPrefix(), $log);
// the MOCs from Rebrickable with the user's key (#144): the queue worker fetches what is missing
$wake = $config->get('queue', 'autostart') === true ? fn (): bool => Queue::spawnWorker($config->dataDir) : null;
echo BuildPage::render(new PartsLibrary($sets, $catalog), $sets, $catalog, new I18n($locale), $_COOKIE, $_GET, $version, Mode::fromConfig($config), RebrickableMocs::fromConfig($config, $log), $wake);

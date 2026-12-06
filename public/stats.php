<?php

// Collection statistics (#30). Logic and markup live in src/ (Stats, StatsPage, templates/stats.php).

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Catalog;
use Studstash\Config;
use Studstash\I18n;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\Stats;
use Studstash\StatsPage;

$config = Config::load();
$log = new Log($config->logFile());
[$locale, $store] = I18n::resolve($_GET, $_COOKIE, (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
if ($store) {
    setcookie('lang', $locale, ['expires' => time() + 365 * 24 * 3600, 'path' => '/', 'samesite' => 'Lax']);
}
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; object-src 'none'; frame-ancestors 'none'; base-uri 'none'");
$version = (string) max(array_map(fn (string $f): int => @filemtime(__DIR__ . "/$f") ?: 1, ['js/chrome.js', 'css/main.css', 'css/stats.css']));
$library = new Library($config->dataDir, $config->publicPrefix(), $log);
echo StatsPage::render(new Stats($library, new Catalog($config->dataDir)), new I18n($locale), $_COOKIE, $version, Mode::fromConfig($config));

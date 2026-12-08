<?php

// Every minifigure in the house (#31). Logic and markup live in src/ (Minifigures, MinifigsPage, templates/minifigs.php).

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Catalog;
use Studstash\Config;
use Studstash\I18n;
use Studstash\Library;
use Studstash\Log;
use Studstash\MinifigsPage;
use Studstash\Mode;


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
$version = (string) max(array_map(fn (string $f): int => @filemtime(__DIR__ . "/$f") ?: 1, ['js/chrome.js', 'js/parts.js', 'js/minifigs.js', 'js/photo-parts.js', 'css/main.css', 'css/loose.css', 'css/parts.css', 'css/corrections.css']));
$catalog = new Catalog($config->dataDir);
$sets = new Library($config->dataDir, $config->publicPrefix(), $log);
echo MinifigsPage::render($sets, $catalog, new I18n($locale), $_COOKIE, $version, $config->publicPrefix(), Mode::fromConfig($config), (new Studstash\Tags($sets))->filter($_GET['tag'] ?? ''), Studstash\PhotoParts::fromConfig($config, $catalog));

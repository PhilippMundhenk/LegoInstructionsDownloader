<?php

// The 3D view of one of a set's LDraw models (#42, #203: ?id=<set>&n=<model>), drawn by the bundled three.js. Logic and markup live in
// src/ (ModelPage, templates/model.php), the script in js/model.js.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\I18n;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\ModelPage;

$config = Config::load();
$log = new Log($config->logFile());
[$locale, $store] = I18n::resolve($_GET, $_COOKIE, (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
if ($store) {
    setcookie('lang', $locale, ['expires' => time() + 365 * 24 * 3600, 'path' => '/', 'samesite' => 'Lax']);
}
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; object-src 'none'; frame-ancestors 'none'; base-uri 'none'");
$version = (string) max(array_map(fn (string $f): int => @filemtime(__DIR__ . "/$f") ?: 1, ['js/chrome.js', 'js/model.js', 'css/main.css', 'css/model.css']));
[$status, $html] = ModelPage::render(new Library($config->dataDir, $config->publicPrefix(), $log), new I18n($locale), $_COOKIE, $version, (string) ($_GET['id'] ?? ''), Mode::fromConfig($config), (int) ($_GET['n'] ?? 0));
http_response_code($status);
echo $html;

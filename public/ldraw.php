<?php

// The LDraw parts library and the list of OMR models for the 3D view (#42). Logic and markup live in
// src/ (ModelPage::library, templates/ldraw.php), the script in js/ldraw.js.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\I18n;
use Studstash\LdrawLibrary;
use Studstash\Log;
use Studstash\Mode;
use Studstash\ModelPage;
use Studstash\OmrClient;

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
$version = (string) max(array_map(fn (string $f): int => @filemtime(__DIR__ . "/$f") ?: 1, ['js/chrome.js', 'js/ldraw.js', 'css/main.css', 'css/model.css']));
echo ModelPage::library(new LdrawLibrary($config->dataDir, $log), OmrClient::fromConfig($config, $log), new I18n($locale), $_COOKIE, $version, Mode::fromConfig($config));

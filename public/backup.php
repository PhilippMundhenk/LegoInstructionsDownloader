<?php

// Backup and restore (#34). Logic and markup live in src/ (BackupPage, templates/backup.php).

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Backup;
use Studstash\BackupPage;
use Studstash\Config;
use Studstash\I18n;
use Studstash\Log;
use Studstash\Mode;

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
$version = (string) max(array_map(fn (string $f): int => @filemtime(__DIR__ . "/$f") ?: 1, ['js/chrome.js', 'js/backup.js', 'css/main.css', 'css/backup.css']));
echo BackupPage::render(new Backup($config->dataDir, $log), new I18n($locale), $_COOKIE, $version, Mode::fromConfig($config));

<?php

// The settings page (#90): every key of config.json. Logic and markup live in src/ (SettingsPage, templates/settings.php).

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\I18n;
use Studstash\Mode;
use Studstash\SettingsPage;

$config = Config::load();
[$locale, $store] = I18n::resolve($_GET, $_COOKIE, (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
if ($store) {
    setcookie('lang', $locale, ['expires' => time() + 365 * 24 * 3600, 'path' => '/', 'samesite' => 'Lax']);
}
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; object-src 'none'; frame-ancestors 'none'; base-uri 'none'");
$version = (string) max(array_map(fn (string $f): int => @filemtime(__DIR__ . "/$f") ?: 1, ['js/chrome.js', 'js/settings.js', 'css/main.css']));
echo SettingsPage::render($config, new I18n($locale), $_COOKIE, $version, Mode::fromConfig($config));

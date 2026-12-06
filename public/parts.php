<?php

// The parts library page. Logic and markup live in src/ (PartsLibrary, PartsPage, templates/parts.php).

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Catalog;
use Studstash\Config;
use Studstash\I18n;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\PartsLibrary;
use Studstash\PartsPage;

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
$version = (string) max(array_map(fn (string $f): int => @filemtime(__DIR__ . "/$f") ?: 1, ['js/chrome.js', 'js/parts.js', 'css/main.css', 'css/parts.css']));
$catalog = new Catalog($config->dataDir);
$library = new PartsLibrary(new Library($config->dataDir, $config->publicPrefix(), $log), $catalog);
$tag = $library->tags()->filter($_GET['tag'] ?? '');
if (($_GET['fragment'] ?? '') === '1') {
    // the filters and "Show more" (#121): the matching rows as JSON
    Studstash\ApiGuard::send(Studstash\ApiGuard::run(fn (): Studstash\Response => PartsPage::fragment($library, $catalog, new I18n($locale), $tag, $_GET), $log));
    exit;
}
echo PartsPage::render($library, $catalog, new I18n($locale), $_COOKIE, $version, (string) ($_GET['set'] ?? ''), Mode::fromConfig($config), $tag, $_GET);

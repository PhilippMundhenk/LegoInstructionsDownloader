<?php

// The instructions viewer (#25): one set's PDF in the page, drawn by the bundled pdf.js. Logic and
// markup live in src/ (ViewerPage, templates/viewer.php), the script in js/viewer.js.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\I18n;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\ViewerPage;

$config = Config::load();
$log = new Log($config->logFile());
[$locale, $store] = I18n::resolve($_GET, $_COOKIE, (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
if ($store) {
    setcookie('lang', $locale, ['expires' => time() + 365 * 24 * 3600, 'path' => '/', 'samesite' => 'Lax']);
}
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
// pdf.js decodes JPEG 2000 and JBIG2 images with WebAssembly: that is what 'wasm-unsafe-eval' allows (no eval of text)
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; script-src 'self' 'wasm-unsafe-eval'; worker-src 'self'; object-src 'none'; frame-ancestors 'none'; base-uri 'none'");
$version = (string) max(array_map(fn (string $f): int => @filemtime(__DIR__ . "/$f") ?: 1, ['js/chrome.js', 'js/viewer.js', 'css/main.css', 'css/viewer.css']));
[$status, $html] = ViewerPage::render(new Library($config->dataDir, $config->publicPrefix(), $log), new I18n($locale), $_COOKIE, $version, (string) ($_GET['id'] ?? ''), (string) ($_GET['doc'] ?? '1'), Mode::fromConfig($config));
http_response_code($status);
echo $html;

<?php

// The wishlist (#27). Logic and markup live in src/ (WishlistPage, templates/wishlist.php).

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\I18n;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\Queue;
use Studstash\RebrickableSets;
use Studstash\Wishlist;
use Studstash\WishlistPage;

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
$share = ($_GET['share'] ?? '') === '1' || str_ends_with((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), 'wishlist-share.php');
$version = (string) max(array_map(fn (string $f): int => @filemtime(__DIR__ . "/$f") ?: 1, ['js/chrome.js', 'js/wishlist.js', 'css/main.css', 'css/wishlist.css']));
$library = new Library($config->dataDir, $config->publicPrefix(), $log);
$wishlist = new Wishlist($config->dataDir, $log);
$chosen = $wishlist->forList((string) ($_GET['list'] ?? Wishlist::DEFAULT));
$args = [$chosen->exists() ? $chosen : $wishlist, $library, new RebrickableSets($config->dataDir . '/catalog/rebrickable/sets.csv'), new Queue($config->dataDir, $log), new I18n($locale), $_COOKIE, $version];
echo $share ? WishlistPage::renderShare(...$args) : WishlistPage::render(...$args, mode: Mode::fromConfig($config));

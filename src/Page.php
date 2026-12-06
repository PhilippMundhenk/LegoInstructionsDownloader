<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the collection page from src/templates/index.php. */
final class Page
{
    /** @param array<string, string> $cookie */
    public static function index(Library $library, I18n $i18n, array $cookie, string $assetVersion): string
    {
        $sets = $library->list();
        $diag = $sets === [] ? $library->diagnose() : null;
        // sold sets are hidden unless the show_sold cookie says otherwise; rendering that here
        // avoids a flash of sold cards before the script runs
        $showSold = ($cookie['show_sold'] ?? '') === '1';
        $nSold = count(array_filter($sets, fn (array $s): bool => $s['sold']));
        $nVisible = $showSold ? count($sets) : count($sets) - $nSold;
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $t = static fn (string $key, array $args = []): string => $e($i18n->t($key, $args));
        ob_start();
        include __DIR__ . '/templates/index.php';
        return (string) ob_get_clean();
    }
}

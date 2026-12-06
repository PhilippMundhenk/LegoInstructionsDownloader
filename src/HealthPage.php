<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the status page (src/templates/health.php) in the shared layout (#36); advanced mode only. */
final class HealthPage
{
    /** Keys public/js/health.js uses; they go into the page's own JSON (#health-i18n). */
    public const JS_KEYS = [
        'health.repairing', 'health.repaired', 'health.repair_failed', 'health.backfill_started',
        'health.backfill_failed', 'health.backfill_running', 'status.network_error',
        'queue.empty', 'queue.summary', 'queue.state.queued', 'queue.state.running', 'queue.state.done', 'queue.state.failed',
        'queue.files', 'queue.phase.lookup', 'queue.phase.files', 'queue.phase.storing', 'queue.attempt', 'queue.next_try',
        'queue.retry', 'queue.remove',
    ];

    /** @param array<string, string> $cookie */
    public static function render(Health $health, I18n $i18n, array $cookie, string $assetVersion, Mode $mode): string
    {
        $strings = [];
        foreach (self::JS_KEYS as $key) {
            $strings[$key] = $i18n->t($key);
        }
        // the report holds paths, sizes and log lines: it is only built for advanced mode
        $report = $mode->advanced($cookie) ? $health->report() : null;
        return Page::render('health', [
            'report' => $report,
            'strings' => $strings,
            'assetVersion' => $assetVersion,
            'size' => BackupPage::size(...),
        ], $i18n, $cookie, $assetVersion, 'status', ['js/health.js'], $i18n->t('health.title'), $mode);
    }
}

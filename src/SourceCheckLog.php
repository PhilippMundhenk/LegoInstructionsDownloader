<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The result of the last run of the source check (bin/source-check.php --record <data>) as a text
 * file in the data folder, <data>/source-check.txt, which the status page shows (#36):
 *
 *     checked: 2026-12-06T10:00:00Z
 *     ok<TAB>lego.com<TAB>10001<TAB>label<TAB>
 *     FAIL<TAB>archive.org<TAB>6080<TAB>label<TAB>problem | another problem
 *
 * The check needs the real sources; it is never run by the app itself.
 */
final class SourceCheckLog
{
    public function __construct(private readonly string $file)
    {
    }

    public static function forDataDir(string $dataDir): self
    {
        return new self($dataDir . '/source-check.txt');
    }

    /** @param list<array{source: string, set: string, label: string, ok: bool, problems: list<string>}> $results */
    public function write(array $results, ?int $time = null): bool
    {
        $text = 'checked: ' . gmdate('Y-m-d\TH:i:s\Z', $time ?? time()) . "\n";
        foreach ($results as $r) {
            $problems = str_replace(["\t", "\r", "\n"], ' ', implode(' | ', $r['problems']));
            $label = str_replace(["\t", "\r", "\n"], ' ', $r['label']);
            $text .= ($r['ok'] ? 'ok' : 'FAIL') . "\t{$r['source']}\t{$r['set']}\t$label\t$problems\n";
        }
        return AtomicFile::write($this->file, $text);
    }

    /** @return array{checked: string, results: list<array{ok: bool, source: string, set: string, label: string, problems: list<string>}>}|null */
    public function read(): ?array
    {
        $lines = @file($this->file, FILE_IGNORE_NEW_LINES);
        if ($lines === false || !preg_match('/^checked: (\S+)$/', $lines[0] ?? '', $m)) {
            return null;
        }
        $results = [];
        foreach (array_slice($lines, 1) as $line) {
            $cols = explode("\t", $line);
            if (count($cols) >= 3 && in_array($cols[0], ['ok', 'FAIL'], true)) {
                $results[] = [
                    'ok' => $cols[0] === 'ok',
                    'source' => $cols[1],
                    'set' => $cols[2],
                    'label' => $cols[3] ?? '',
                    'problems' => array_values(array_filter(explode(' | ', $cols[4] ?? ''), fn (string $p): bool => $p !== '')),
                ];
            }
        }
        return ['checked' => $m[1], 'results' => $results];
    }
}

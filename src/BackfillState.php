<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Where the backfill (#49) stands, one tab-separated line per set in <data>/backfill.tsv:
 *
 *     id    status    date    attempts    note
 *
 * status is done, missing (no instructions found; tried again after backfill.retry_days),
 * error
 * (tried again at the next run, up to MAX_ATTEMPTS times) or queued (a job of the download queue
 * is on it; the worker writes the outcome here). The file only remembers what was checked,
 * so deleting it makes the backfill look at every set again; it never holds data of a set.
 */
final class BackfillState
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(private readonly string $file)
    {
    }

    /** @return array<string, array{status: string, date: string, attempts: int, note: string}> */
    public function read(): array
    {
        $rows = [];
        foreach (@file($this->file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $cols = explode("\t", $line);
            if (count($cols) >= 4 && SetId::parse($cols[0]) !== null && in_array($cols[1], ['done', 'missing', 'error', 'queued'], true)) {
                $rows[$cols[0]] = ['status' => $cols[1], 'date' => $cols[2], 'attempts' => (int) $cols[3], 'note' => $cols[4] ?? ''];
            }
        }
        return $rows;
    }

    /** @param array<string, array{status: string, date: string, attempts: int, note: string}> $rows */
    public function write(array $rows): bool
    {
        $text = "id\tstatus\tdate\tattempts\tnote\n";
        foreach ($rows as $id => $row) {
            $note = str_replace(["\t", "\r", "\n"], ' ', mb_substr($row['note'], 0, 200));
            $text .= "$id\t{$row['status']}\t{$row['date']}\t{$row['attempts']}\t$note\n";
        }
        return AtomicFile::write($this->file, $text);
    }

    /** @return array{done: int, missing: int, error: int} */
    public function counts(): array
    {
        $counts = ['done' => 0, 'missing' => 0, 'error' => 0];
        foreach ($this->read() as $row) {
            if (isset($counts[$row['status']])) {
                $counts[$row['status']]++;
            }
        }
        return $counts;
    }
}

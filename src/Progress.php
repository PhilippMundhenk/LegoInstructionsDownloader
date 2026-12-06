<?php

declare(strict_types=1);

namespace Studstash;

/**
 * What a download of one set is doing right now (#57), in <data>/cache/progress/<brand>-<number>.txt:
 *
 *     phase: files
 *     done: 2
 *     total: 5
 *     updated: 1796500000
 *
 * phase is lookup, files or storing; done and total count files. The file is removed when the
 * download ends; one that was not updated for STALE seconds belongs to a download that died.
 */
final class Progress
{
    public const STALE = 300;

    public static function file(string $dataDir, SetId $id): string
    {
        return "$dataDir/cache/progress/{$id->brand}-{$id->number}.txt";
    }

    public static function write(string $dataDir, SetId $id, string $phase, int $done, int $total): void
    {
        $file = self::file($dataDir, $id);
        $dir = dirname($file);
        if (is_dir($dir) || @mkdir($dir, 0777, true) || is_dir($dir)) {
            AtomicFile::write($file, "phase: $phase\ndone: $done\ntotal: $total\nupdated: " . time() . "\n");
        }
    }

    /** @return array{phase: string, done: int, total: int}|null null when nothing is running */
    public static function read(string $dataDir, SetId $id, ?int $now = null): ?array
    {
        $meta = Meta::read(self::file($dataDir, $id));
        if ($meta === null || ($now ?? time()) - (int) $meta->get('updated') > self::STALE) {
            return null;
        }
        return ['phase' => (string) $meta->get('phase'), 'done' => (int) $meta->get('done'), 'total' => (int) $meta->get('total')];
    }

    public static function clear(string $dataDir, SetId $id): void
    {
        @unlink(self::file($dataDir, $id));
    }
}

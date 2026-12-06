<?php

declare(strict_types=1);

namespace Studstash;

/**
 * What the status page and the health check show (#36): the version, the data folder and its
 * disk use, the local catalog, the backfills, the last source check that was recorded here, the
 * latest log lines and the sets with problems (an empty or broken folder, no instructions found,
 * a number with several variants). Everything is read from the data folder; nothing is changed
 * here except by repair(), which removes files that are certainly broken so a download can replace them.
 */
final class Health
{
    /** Problem kinds. A set can have more than one. */
    public const KINDS = ['empty', 'broken', 'no_instructions', 'variant', 'invalid_name'];

    /** Kinds a new download can fix (LEGO sets only, the other brands have no online source). */
    private const REPAIRABLE = ['empty', 'broken', 'no_instructions'];

    private const LEGACY_NUMBER = '/^[0-9]{1,8}$/';

    public function __construct(
        private readonly Library $library,
        private readonly Log $log,
        private readonly string $version,
        private readonly ?Backfill $backfill = null,
        private readonly ?CatalogUpdater $catalog = null,
        private readonly ?Queue $queue = null,
    ) {
    }

    public static function fromConfig(Config $config, Log $log): self
    {
        return new self(
            new Library($config->dataDir, $config->publicPrefix(), $log),
            $log,
            Version::current(),
            Backfill::fromConfig($config, $log),
            CatalogUpdater::fromConfig($config, $log),
            new Queue($config->dataDir, $log),
        );
    }

    /**
     * The quick answer for monitoring (api.php?action=health): the app runs and its data folder
     * can be written.
     *
     * @return array{ok: bool, version: string, data: string}
     */
    public function ping(): array
    {
        $dir = $this->library->dataDir;
        $data = !is_dir($dir) ? 'missing' : (is_writable($dir) ? 'ok' : 'read-only');
        return ['ok' => $data === 'ok', 'version' => $this->version, 'data' => $data];
    }

    /** @return array<string, mixed> */
    public function report(): array
    {
        $dir = $this->library->dataDir;
        $scan = $this->scan();
        $total = is_dir($dir) ? self::treeSize($dir) : 0;
        $catalogBytes = self::treeSize("$dir/catalog");
        $largest = $scan['sizes'];
        arsort($largest);
        $free = is_dir($dir) ? @disk_free_space($dir) : false;
        $all = is_dir($dir) ? @disk_total_space($dir) : false;
        $backfill = $this->backfill?->status() ?? ['counts' => ['done' => 0, 'missing' => 0, 'error' => 0], 'ambiguous' => [], 'running' => false];
        $catalog = $this->catalog?->status();
        $queue = $this->queue?->status(0) ?? ['running' => false, 'counts' => ['queued' => 0, 'running' => 0, 'done' => 0, 'failed' => 0]];
        $problems = $scan['problems'];
        foreach ($backfill['ambiguous'] as $id) {
            if (!self::has($problems, $id, 'variant')) {
                $problems[] = ['id' => $id, 'kind' => 'variant', 'detail' => '', 'repairable' => false];
            }
        }
        usort($problems, fn (array $a, array $b): int => array_search($a['kind'], self::KINDS, true) <=> array_search($b['kind'], self::KINDS, true) ?: strnatcmp($a['id'], $b['id']));
        return [
            'version' => $this->version,
            'data' => [
                'dir' => $dir,
                'status' => $this->ping()['data'],
                'bytes' => $total,
                'sets_bytes' => array_sum($scan['sizes']),
                'catalog_bytes' => $catalogBytes,
                'free' => $free === false ? null : (int) $free,
                'total' => $all === false ? null : (int) $all,
                'largest' => array_map(fn (string $id, int $bytes): array => ['id' => $id, 'bytes' => $bytes], array_slice(array_keys($largest), 0, 5), array_slice(array_values($largest), 0, 5)),
                'sets' => count($scan['sizes']),
            ],
            'catalog' => [
                'available' => $catalog['available'] ?? false,
                'date' => $catalog['downloaded'] ?? null,
                'running' => $catalog['running'] ?? false,
                'last_error' => $catalog['last_error'] ?? null,
                'sets' => $scan['catalog'],
            ],
            'backfill' => ['running' => $backfill['running'], 'counts' => $backfill['counts']],
            'queue' => ['running' => $queue['running'], 'counts' => $queue['counts']],
            'source_check' => SourceCheckLog::forDataDir($dir)->read(),
            'log' => $this->logLines(25),
            'problems' => $problems,
        ];
    }

    /** @return list<string> the newest $n log lines, oldest first */
    public function logLines(int $n): array
    {
        $text = trim((string) $this->log->tail(65536));
        return $text === '' ? [] : array_slice(explode("\n", $text), -$n);
    }

    /**
     * Files of a set folder that are certainly broken: empty PDFs and pictures, and PDFs that do not start
     * like a PDF. A download replaces them; nothing else is ever removed.
     *
     * @param list<string> $files names in $dir
     * @return list<string>
     */
    public static function brokenFiles(string $dir, array $files): array
    {
        $broken = [];
        foreach ($files as $file) {
            $path = "$dir/$file";
            if (is_link($path) || $file === 'set.txt') {
                continue;
            }
            if (!preg_match('/\.(pdf|png|jpe?g)$/i', $file)) {
                continue;
            }
            if (@filesize($path) === 0 || (preg_match('/\.pdf$/i', $file) && @file_get_contents($path, false, null, 0, 4) !== '%PDF')) {
                $broken[] = $file;
            }
        }
        return $broken;
    }

    /**
     * Removes the broken files of a set so that a new download replaces them.
     *
     * @return int how many files were removed
     */
    public function removeBroken(SetId $id): int
    {
        $dir = $this->library->dirOf($id);
        if ($dir === null) {
            return 0;
        }
        $lock = Lock::acquire($this->library->dataDir, $id->path());
        $removed = 0;
        foreach (self::brokenFiles($dir, Files::list($dir)) as $file) {
            if (@unlink("$dir/$file")) {
                $removed++;
                $this->log->line($id->id(), "repair: removed the broken file $file");
            }
        }
        $lock?->release();
        return $removed;
    }

    /**
     * One pass over the set folders: sizes, problems and what the catalog backfill did.
     *
     * @return array{sizes: array<string, int>, problems: list<array{id: string, kind: string, detail: string, repairable: bool}>, catalog: array{matched: int, ambiguous: int, unknown: int, pending: int}}
     */
    private function scan(): array
    {
        $out = ['sizes' => [], 'problems' => [], 'catalog' => ['matched' => 0, 'ambiguous' => 0, 'unknown' => 0, 'pending' => 0]];
        $data = $this->library->dataDir;
        $dirs = [];
        foreach (self::entries("$data/sets") as $brand) {
            foreach (self::entries("$data/sets/$brand") as $number) {
                $dirs["$brand/$number"] = "$data/sets/$brand/$number";
            }
        }
        foreach (self::entries($data) as $entry) {
            if (preg_match(self::LEGACY_NUMBER, $entry) && !isset($dirs["lego/$entry"])) {
                $dirs["lego/$entry"] = "$data/$entry";
            }
        }
        foreach ($dirs as $name => $dir) {
            $out['sizes'][$name] = self::treeSize($dir);
            $id = SetId::parse($name);
            if ($id === null) {
                $out['problems'][] = ['id' => $name, 'kind' => 'invalid_name', 'detail' => '', 'repairable' => false];
                continue;
            }
            $lego = $id->brand === 'lego';
            $files = Files::list($dir);
            $add = function (string $kind, string $detail = '') use (&$out, $id, $lego): void {
                $out['problems'][] = ['id' => $id->id(), 'kind' => $kind, 'detail' => $detail, 'repairable' => $lego && in_array($kind, self::REPAIRABLE, true)];
            };
            if ($files === []) {
                $add('empty');
                continue;
            }
            $meta = $this->library->meta($dir, $id);
            if ($meta === null) {
                $add('broken', 'set.txt');
                continue;
            }
            $broken = self::brokenFiles($dir, $files);
            $listed = array_values(array_diff($meta->all('instruction'), $files));
            if ($broken !== [] || $listed !== []) {
                $add('broken', implode(', ', array_slice(array_merge($broken, $listed), 0, 3)));
            }
            if ($lego && Files::pdfs($files) === []) {
                $add('no_instructions');
            }
            if ($lego) {
                $out['catalog'][match (true) {
                    preg_match('/^\S+-[0-9]+$/', (string) $meta->get('catalog')) === 1 => 'matched',
                    str_starts_with((string) $meta->get('catalog'), 'ambiguous') => 'ambiguous',
                    $meta->get('catalog') === 'none' => 'unknown',
                    default => 'pending',
                }]++;
            }
        }
        return $out;
    }

    /** @param list<array{id: string, kind: string, detail: string, repairable: bool}> $problems */
    private static function has(array $problems, string $id, string $kind): bool
    {
        foreach ($problems as $p) {
            if ($p['id'] === $id && $p['kind'] === $kind) {
                return true;
            }
        }
        return false;
    }

    /** The bytes of a folder and everything in it, links not followed. */
    private static function treeSize(string $dir): int
    {
        $total = 0;
        foreach (@scandir($dir) ?: [] as $entry) {
            $path = "$dir/$entry";
            if ($entry === '.' || $entry === '..' || is_link($path)) {
                continue;
            }
            $total += is_dir($path) ? self::treeSize($path) : (int) @filesize($path);
        }
        return $total;
    }

    /** @return list<string> visible sub-folders of $dir */
    private static function entries(string $dir): array
    {
        $out = [];
        foreach (@scandir($dir) ?: [] as $entry) {
            if ($entry[0] !== '.' && $entry !== '@eaDir' && is_dir("$dir/$entry")) {
                $out[] = $entry;
            }
        }
        return $out;
    }
}

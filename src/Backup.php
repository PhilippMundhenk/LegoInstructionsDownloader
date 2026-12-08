<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Backup and restore of the data folder as one zip (#34): every text file of the collection (sets,
 * parts lists, corrections, loose parts and minifigures, tags, brands, configuration) and, when
 * asked for, the PDFs and pictures. The downloaded catalog, caches and locks are never part of it
 * (they can be made again), and neither is the admin PIN.
 *
 * The same rules that decide what is exported decide what may be restored: only paths of this
 * layout (docs/adr/0001-storage.md) with known file types are accepted, so an archive cannot write
 * outside the data folder or anything but data.
 */
final class Backup
{
    // ldr, mpd: a set's 3D model (#42)
    public const TEXT = ['txt', 'tsv', 'json', 'csv', 'ldr', 'mpd'];
    public const MEDIA = ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp'];
    /** The most one file in a backup may have, and all of them together. */
    public const MAX_ENTRY_BYTES = 1 << 30;
    public const MAX_TOTAL_BYTES = 8 << 30;
    /** What the manifest file of an export is called; it is not restored. */
    public const MANIFEST = 'backup.txt';
    private const FILE = '/^[\p{L}\p{N}][\p{L}\p{N} ._()+-]{0,119}$/u';
    private const SLUG = '/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/';
    /** Keys of config.json whose values are secrets; they are neither exported nor restored. */
    private const SECRET = '/pin|secret|token|password|api[_-]?key/i';

    public function __construct(private readonly string $dataDir, private readonly ?Log $log = null)
    {
    }

    /**
     * Whether a path of an archive is one that belongs in a data folder.
     *
     * @return ?array{media: bool, group: string} null when the path is not allowed; the group is
     *         the set (or other unit) that is locked while its files are written
     */
    public static function validate(string $name): ?array
    {
        if ($name === '' || strlen($name) > 300 || !mb_check_encoding($name, 'UTF-8') || preg_match('/[\x00-\x1f\x7f\\\\]/', $name) === 1) {
            return null;
        }
        $parts = explode('/', $name);
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return null;
            }
        }
        $file = (string) array_pop($parts);
        if ($parts === [] && ($file === 'config.json' || $file === self::MANIFEST || $file === 'wishlist.tsv')) {
            return ['media' => false, 'group' => $file];
        }
        $legacy = count($parts) === 1 && preg_match('/^[0-9]{1,8}$/', $parts[0]) === 1;
        $inSet = count($parts) === 3 && $parts[0] === 'sets' && SetId::parse($parts[1] . '/' . $parts[2]) !== null
            && SetId::parse($parts[1] . '/' . $parts[2])?->path() === implode('/', $parts);
        $known = match ($parts[0] ?? '') {
            'loose-parts' => count($parts) === 1 && preg_match(self::SLUG, (string) pathinfo($file, PATHINFO_FILENAME)) === 1 && strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'tsv',
            'loose-minifigs' => count($parts) === 2 && preg_match(self::SLUG, $parts[1]) === 1,
            'wishlists' => count($parts) === 1 && preg_match(self::SLUG, (string) pathinfo($file, PATHINFO_FILENAME)) === 1 && strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'tsv',
            'tags', 'brands' => count($parts) === 1 && strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'txt',
            default => $inSet || $legacy,
        };
        if (!$known || preg_match(self::FILE, $file) !== 1) {
            return null;
        }
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $media = in_array($extension, self::MEDIA, true);
        // an earlier version stored the page of lego.com in a file named like the set
        $rawPage = ($legacy || $inSet) && preg_match('/^[0-9]{1,8}$/', $file) === 1;
        if (!$media && !in_array($extension, self::TEXT, true) && !$rawPage) {
            return null;
        }
        return ['media' => $media, 'group' => $parts === [] ? $file : implode('/', array_slice($parts, 0, 3))];
    }

    /**
     * The files an export holds, in a stable order.
     *
     * @return list<array{name: string, media: bool}>
     */
    public function files(bool $media): array
    {
        $out = [];
        $add = function (string $name) use (&$out, $media): void {
            $path = $this->dataDir . '/' . $name;
            $ok = Backup::validate($name);
            if ($ok !== null && ($media || !$ok['media']) && $name !== self::MANIFEST && !is_link($path) && is_file($path)) {
                $out[] = ['name' => $name, 'media' => $ok['media']];
            }
        };
        $add('config.json');
        $add('wishlist.tsv'); // before it is moved into wishlists/ (#133)
        foreach ($this->list('') as $top) {
            if (is_link($this->dataDir . '/' . $top)) {
                continue;
            }
            $depth = match (true) {
                $top === 'sets' => 3,
                $top === 'loose-minifigs' => 2,
                in_array($top, ['loose-parts', 'tags', 'brands', 'wishlists'], true) || preg_match('/^[0-9]{1,8}$/', $top) === 1 => 1,
                default => 0,
            };
            if ($depth > 0) {
                $this->walk($top, $depth, $add);
            }
        }
        return $out;
    }

    /** @return array{files: int, bytes: int, media_files: int, media_bytes: int} what an export would hold */
    public function summary(): array
    {
        $out = ['files' => 0, 'bytes' => 0, 'media_files' => 0, 'media_bytes' => 0];
        foreach ($this->files(true) as $f) {
            $size = (int) @filesize($this->dataDir . '/' . $f['name']);
            $out[$f['media'] ? 'media_files' : 'files']++;
            $out[$f['media'] ? 'media_bytes' : 'bytes'] += $size;
        }
        return $out;
    }

    /**
     * Writes the zip.
     *
     * @return array{files: int, bytes: int}
     * @throws ZipException when it cannot be written
     */
    public function export(string $zipPath, bool $media): array
    {
        $zip = new ZipWriter($zipPath);
        $count = 0;
        foreach ($this->files($media) as $f) {
            $path = $this->dataDir . '/' . $f['name'];
            if ($f['name'] === 'config.json') {
                $json = self::withoutSecrets((string) @file_get_contents($path));
                if ($json === null) {
                    continue;
                }
                $zip->addString($f['name'], $json, (int) @filemtime($path));
            } elseif ($f['media']) {
                $zip->addFile($f['name'], $path);
            } else {
                $zip->addString($f['name'], (string) @file_get_contents($path), (int) @filemtime($path));
            }
            $count++;
        }
        $zip->addString(self::MANIFEST, "# Studstash backup, restore it on the Backup page (advanced mode)\nformat: 1\ncreated: " . gmdate('Y-m-d\TH:i:s\Z') . "\nfiles: $count\nmedia: " . ($media ? 'yes' : 'no') . "\n", time());
        $zip->close();
        return ['files' => $count, 'bytes' => (int) filesize($zipPath)];
    }

    /** config.json with every secret emptied, or null when it is not a JSON object. */
    public static function withoutSecrets(string $raw): ?string
    {
        $config = json_decode($raw, true);
        if (!is_array($config)) {
            return null;
        }
        return (string) json_encode(self::mergeSecrets($config, []), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }

    /**
     * Checks a backup and, with $apply, writes it. Nothing is overwritten unless $overwrite is true:
     * a file that exists with other content is reported as a conflict and left alone.
     *
     * @return array{ok: bool, error: ?string, kind: ?string, entries: int, new: list<string>, same: list<string>, conflicts: list<string>, written: int, skipped: int}
     */
    public function restore(string $zipPath, bool $apply, bool $overwrite): array
    {
        $result = ['ok' => false, 'error' => null, 'kind' => null, 'entries' => 0, 'new' => [], 'same' => [], 'conflicts' => [], 'written' => 0, 'skipped' => 0];
        try {
            $zip = new ZipReader($zipPath);
            $plan = $this->plan($zip, $result);
            if (is_string($plan)) {
                $result['error'] = $plan;
                $result['kind'] = 'invalid_archive';
                return $result;
            }
            $result['ok'] = true;
            if ($apply) {
                $this->write($zip, $plan, $overwrite, $result);
            }
        } catch (ZipException $e) {
            $result['ok'] = false;
            $result['error'] = 'The backup is not a usable zip archive: ' . $e->getMessage();
            $result['kind'] = 'invalid_archive';
        }
        return $result;
    }

    /**
     * Checks every entry and sorts them into new, same and conflicting.
     *
     * @param array<string, mixed> $result
     * @return string|list<array{entry: array<string, mixed>, status: string}> an error message, or the entries to write
     */
    private function plan(ZipReader $zip, array &$result): string|array
    {
        $entries = $zip->entries();
        $seen = [];
        $total = 0;
        $plan = [];
        foreach ($entries as $entry) {
            $name = $entry['name'];
            if (str_ends_with($name, '/') && $entry['size'] === 0) {
                continue;
            }
            $shown = mb_substr(preg_replace('/\p{C}/u', '?', $name) ?? '?', 0, 80);
            if (Backup::validate($name) === null || ZipReader::isLink($entry)) {
                return "The backup contains a path that is not allowed: $shown";
            }
            if (isset($seen[$name])) {
                return "The backup lists a file twice: $shown";
            }
            $seen[$name] = true;
            $total += $entry['size'];
            // a small archive that unpacks to a huge file is a bomb, not a backup
            if ($entry['size'] > self::MAX_ENTRY_BYTES || $total > self::MAX_TOTAL_BYTES || ($entry['size'] > (1 << 20) && $entry['csize'] * 1000 < $entry['size'])) {
                return "The backup is too large to restore: $shown";
            }
            if ($name === self::MANIFEST) {
                continue;
            }
            $status = $this->compare($zip, $entry);
            if ($status === null) {
                return "A folder is in the way of a file of the backup: $shown";
            }
            $result[$status === 'conflict' ? 'conflicts' : $status][] = $name;
            $plan[] = ['entry' => $entry, 'status' => $status];
        }
        $result['entries'] = count($plan);
        return $plan;
    }

    /** @return ?string new, same or conflict; null when something that is not a file is in the way */
    private function compare(ZipReader $zip, array $entry): ?string
    {
        $path = $this->dataDir . '/' . $entry['name'];
        if (is_link($path) || is_dir($path)) {
            return null;
        }
        if (!is_file($path)) {
            return 'new';
        }
        if ($entry['name'] === 'config.json') {
            $current = json_decode((string) file_get_contents($path), true);
            return $this->mergedConfig($zip, $entry) == $current ? 'same' : 'conflict';
        }
        return filesize($path) === $entry['size'] && (int) hexdec((string) hash_file('crc32b', $path)) === $entry['crc'] ? 'same' : 'conflict';
    }

    /**
     * The configuration of the backup, with the secrets of this installation (the admin PIN).
     *
     * @return array<string, mixed>
     */
    private function mergedConfig(ZipReader $zip, array $entry): array
    {
        $imported = json_decode($zip->read($entry, 1 << 20), true);
        $current = json_decode((string) @file_get_contents($this->dataDir . '/config.json'), true);
        return self::mergeSecrets(is_array($imported) ? $imported : [], is_array($current) ? $current : []);
    }

    /**
     * $config with the secret values taken from $current (empty when it has none).
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $current
     * @return array<string, mixed>
     */
    private static function mergeSecrets(array $config, array $current): array
    {
        foreach ($config as $key => $value) {
            if (preg_match(self::SECRET, (string) $key) === 1) {
                $config[$key] = is_string($current[$key] ?? null) ? $current[$key] : '';
            } elseif (is_array($value)) {
                $config[$key] = self::mergeSecrets($value, is_array($current[$key] ?? null) ? $current[$key] : []);
            }
        }
        return $config;
    }

    /**
     * @param list<array{entry: array<string, mixed>, status: string}> $plan
     * @param array<string, mixed> $result
     */
    private function write(ZipReader $zip, array $plan, bool $overwrite, array &$result): void
    {
        $lock = Lock::acquire($this->dataDir, 'backup-restore');
        foreach ($plan as ['entry' => $entry, 'status' => $status]) {
            if ($status === 'same') {
                continue;
            }
            if ($status === 'conflict' && !$overwrite) {
                $result['skipped']++;
                continue;
            }
            $path = $this->dataDir . '/' . $entry['name'];
            $group = Backup::validate($entry['name'])['group'];
            $setLock = str_starts_with($group, 'sets/') ? Lock::acquire($this->dataDir, $group) : null;
            try {
                if ($entry['name'] === 'config.json') {
                    $this->save($path, fn (): string => (string) json_encode($this->mergedConfig($zip, $entry), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
                } else {
                    $this->extract($zip, $entry, $path);
                }
                $result['written']++;
            } catch (ZipException $e) {
                $result['ok'] = false;
                $result['error'] = $e->getMessage() . ' (' . $result['written'] . ' files were restored before that)';
                $result['kind'] = 'restore_failed';
                $setLock?->release();
                break;
            }
            $setLock?->release();
        }
        $lock?->release();
        $this->log?->line('backup', sprintf('restore: %d written, %d left as they were, %d unchanged%s', $result['written'], $result['skipped'], count($result['same']), $result['ok'] ? '' : ', ERROR: ' . $result['error']));
    }

    private function save(string $path, callable $content): void
    {
        $this->prepare($path);
        if (!AtomicFile::write($path, $content())) {
            throw new ZipException('Could not write ' . basename($path));
        }
    }

    /** Unpacks one entry next to its place and moves it there, so a failure leaves no half file. */
    private function extract(ZipReader $zip, array $entry, string $path): void
    {
        $this->prepare($path);
        $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
        $out = @fopen($tmp, 'wb');
        if ($out === false) {
            throw new ZipException('Could not write ' . basename($path));
        }
        try {
            $zip->stream($entry, function (string $chunk) use ($out, $path): void {
                if (@fwrite($out, $chunk) !== strlen($chunk)) {
                    throw new ZipException('Could not write ' . basename($path) . ' (disk full?)');
                }
            }, self::MAX_ENTRY_BYTES);
            fclose($out);
            if (!@rename($tmp, $path)) {
                throw new ZipException('Could not write ' . basename($path));
            }
        } catch (ZipException $e) {
            @fclose($out);
            @unlink($tmp);
            throw $e;
        }
    }

    private function prepare(string $path): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new ZipException('Could not create the folder for ' . basename($path));
        }
    }

    /** Visits the files of a folder, going down $levels folders; links are not followed. @param callable(string): void $add */
    private function walk(string $dir, int $levels, callable $add): void
    {
        foreach ($this->list($dir) as $entry) {
            $name = "$dir/$entry";
            $path = $this->dataDir . '/' . $name;
            if (is_link($path)) {
                continue;
            }
            if (!is_dir($path)) {
                $add($name);
            } elseif ($levels > 1) {
                $this->walk($name, $levels - 1, $add);
            }
        }
    }

    /** @return list<string> visible names in a folder of the data folder, sorted */
    private function list(string $relative): array
    {
        $out = [];
        foreach (@scandir($this->dataDir . ($relative === '' ? '' : '/' . $relative)) ?: [] as $entry) {
            if ($entry[0] !== '.' && $entry !== '@eaDir') {
                $out[] = $entry;
            }
        }
        sort($out, SORT_STRING);
        return $out;
    }
}

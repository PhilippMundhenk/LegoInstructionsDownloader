<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The LDraw parts library in <data>/ldraw (#42, docs/adr/0006-3d-viewer.md). It is never part of the
 * image: an advanced-mode button downloads LDraw.org's complete.zip (about 137 MB, CC BY 4.0), which
 * stays packed. library.tsv indexes its part files (name, offset, sizes, checksum), so a part is read
 * straight out of the zip; LDConfig.ldr (the colours) is copied next to it. library.txt says when and
 * from where it came, progress.txt what a running download does and how the last one ended.
 */
final class LdrawLibrary
{
    /** The largest single part file read from the library. */
    public const MAX_PART_BYTES = 8 << 20;
    /** The largest library accepted (the real one is about 137 MB). */
    public const MAX_ZIP_BYTES = 1 << 30;

    public function __construct(private readonly string $dataDir, private readonly ?Log $log = null)
    {
    }

    /** The configured download URL (ldraw.library_url), or the default when it is not an http(s) URL. */
    public static function url(Config $config): string
    {
        $url = trim((string) $config->get('ldraw', 'library_url'));
        return preg_match('#^https?://[^\s/]+/\S*$#', $url) ? $url : (string) Config::DEFAULTS['ldraw']['library_url'];
    }

    public function dir(): string
    {
        return $this->dataDir . '/ldraw';
    }

    public function available(): bool
    {
        return is_file($this->dir() . '/complete.zip') && is_file($this->dir() . '/library.tsv');
    }

    /** The colour table (LDConfig.ldr) from the library or from an OMR model, null without one. */
    public function colours(): ?string
    {
        $text = @file_get_contents($this->dir() . '/LDConfig.ldr');
        return is_string($text) && $text !== '' ? $text : null;
    }

    /** Keeps a colour table that came with an OMR model, unless one is there already. */
    public function keepColours(string $text): void
    {
        if ($this->colours() === null && str_contains($text, '!COLOUR') && (is_dir($this->dir()) || @mkdir($this->dir(), 0777, true))) {
            AtomicFile::write($this->dir() . '/LDConfig.ldr', $text);
        }
    }

    /** @return array<string, mixed> what the 3D models page shows */
    public function status(): array
    {
        $meta = Meta::read($this->dir() . '/library.txt');
        $progress = Meta::read($this->dir() . '/progress.txt');
        $running = $progress?->get('state') === 'running';
        if ($running) {
            // a download that died leaves "running" behind; the lock tells the truth
            $probe = Lock::acquire($this->dataDir, 'ldraw-library', false);
            $running = $probe === null;
            $probe?->release();
        }
        return [
            'available' => $this->available(),
            'downloaded' => $this->available() ? $meta?->get('downloaded') : null,
            'files' => (int) ($meta?->get('files') ?? 0),
            'bytes' => (int) ($meta?->get('bytes') ?? 0),
            'running' => $running,
            'last_error' => $progress?->get('state') === 'failed' ? $progress->get('error') : null,
            'colours' => $this->colours() !== null,
        ];
    }

    /**
     * Downloads the library from $url into a hidden file, indexes it and swaps it in; a failed
     * download leaves the previous library as it was.
     *
     * @return array{ok: bool, error: ?string}
     */
    public function download(HttpClient $http, string $url): array
    {
        if (!is_dir($this->dir()) && !@mkdir($this->dir(), 0777, true) && !is_dir($this->dir())) {
            return ['ok' => false, 'error' => 'Cannot create the ldraw folder, check the permissions of the data folder'];
        }
        $lock = Lock::acquire($this->dataDir, 'ldraw-library', false);
        if ($lock === null) {
            return ['ok' => false, 'error' => 'The parts library is already being downloaded'];
        }
        $tmp = $this->dir() . '/.download-' . bin2hex(random_bytes(4));
        try {
            $this->progress('running');
            // null is success
            $error = $http->downloadAll([$url => "$tmp.zip"])[$url];
            if ($error === null) {
                $error = $this->index("$tmp.zip", "$tmp.tsv");
            }
            if ($error === null && (!@rename("$tmp.zip", $this->dir() . '/complete.zip') || !@rename("$tmp.tsv", $this->dir() . '/library.tsv'))) {
                $error = 'Cannot move the parts library into place';
            }
            if ($error !== null) {
                $this->progress('failed', $error);
                $this->log?->line('ldraw', "parts library from $url failed: $error");
                return ['ok' => false, 'error' => $error];
            }
            $files = count(file($this->dir() . '/library.tsv') ?: []);
            $meta = Meta::parse('');
            $meta->set('downloaded', gmdate('Y-m-d\TH:i:s\Z'));
            $meta->set('url', $url);
            $meta->set('files', (string) $files);
            $meta->set('bytes', (string) filesize($this->dir() . '/complete.zip'));
            $meta->set('license', 'CC BY 4.0, LDraw.org Parts Library');
            AtomicFile::write($this->dir() . '/library.txt', $meta->toString());
            $this->progress('done');
            $this->log?->line('ldraw', "parts library from $url: $files files");
            return ['ok' => true, 'error' => null];
        } finally {
            @unlink("$tmp.zip");
            @unlink("$tmp.tsv");
            $lock->release();
        }
    }

    /**
     * A function that gives the text of a library file by its LDrawLoader key (LdrawPacker::key),
     * looked up as given and below parts/, p/ and models/; null when the library does not have it.
     *
     * @return \Closure(string): ?string
     */
    public function resolver(): \Closure
    {
        if (!$this->available()) {
            return static fn (string $name): ?string => null;
        }
        $index = [];
        foreach (file($this->dir() . '/library.tsv', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $f = explode("\t", $line);
            if (count($f) === 7) {
                $index[$f[0]] = ['name' => $f[0], 'method' => (int) $f[1], 'flags' => 0, 'crc' => (int) $f[2], 'csize' => (int) $f[3], 'size' => (int) $f[4], 'offset' => (int) $f[5], 'attr' => (int) $f[6]];
            }
        }
        $zip = null;
        return function (string $name) use ($index, &$zip): ?string {
            foreach (['', 'parts/', 'p/', 'models/'] as $prefix) {
                $entry = $index[$prefix . $name] ?? null;
                if ($entry === null) {
                    continue;
                }
                try {
                    $zip ??= new ZipReader($this->dir() . '/complete.zip', false);
                    return $zip->read($entry, self::MAX_PART_BYTES);
                } catch (ZipException $e) {
                    $this->log?->line('ldraw', "$name: {$e->getMessage()}");
                    return null;
                }
            }
            return null;
        };
    }

    /** Starts bin/ldraw.php in the background; nothing from a request goes into the command. */
    public static function spawn(string $dataDir, string $what): bool
    {
        $script = escapeshellarg(dirname(__DIR__) . '/bin/ldraw.php');
        $job = $what === 'omr' ? 'omr' : 'library';
        exec('php ' . $script . ' ' . $job . ' ' . escapeshellarg($dataDir) . ' >/dev/null 2>&1 &', $output, $code);
        return $code === 0;
    }

    /** Writes the index of the part files of a downloaded zip; an error or null. */
    private function index(string $zipPath, string $indexPath): ?string
    {
        if ((int) @filesize($zipPath) > self::MAX_ZIP_BYTES) {
            return 'The parts library is larger than ' . (self::MAX_ZIP_BYTES >> 20) . ' MB';
        }
        try {
            $zip = new ZipReader($zipPath);
            $lines = '';
            foreach ($zip->entries() as $e) {
                $name = strtolower($e['name']);
                if (!str_starts_with($name, 'ldraw/') || ZipReader::isLink($e) || !preg_match('#^ldraw/[a-z0-9_./ -]+\.(dat|ldr|mpd)$#', $name) || str_contains($name, '..')) {
                    continue;
                }
                if ($name === 'ldraw/ldconfig.ldr') {
                    AtomicFile::write($this->dir() . '/LDConfig.ldr', $zip->read($e, self::MAX_PART_BYTES));
                }
                $lines .= implode("\t", [substr($name, 6), $e['method'], $e['crc'], $e['csize'], $e['size'], $e['offset'], $e['attr']]) . "\n";
            }
        } catch (ZipException $e) {
            return 'The parts library is not a usable zip file: ' . $e->getMessage();
        }
        if ($lines === '') {
            return 'The zip file has no LDraw parts (no ldraw/ folder)';
        }
        return AtomicFile::write($indexPath, $lines) ? null : 'Cannot write the index of the parts library';
    }

    private function progress(string $state, ?string $error = null): void
    {
        $meta = Meta::parse('');
        $meta->set('state', $state);
        $meta->set('changed', gmdate('Y-m-d\TH:i:s\Z'));
        $meta->set('error', $error);
        AtomicFile::write($this->dir() . '/progress.txt', $meta->toString());
    }
}

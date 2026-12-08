<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Downloads Rebrickable's CSV dumps into <data>/catalog/rebrickable (docs/adr/0002-catalog-index.md):
 * all tables into a hidden folder next to it, unpacked, checked and indexed there, then swapped
 * in by rename. A failed refresh leaves the previous catalog as it was. progress.txt next to the
 * catalog says what a running refresh does and how the last one ended.
 */
final class CatalogUpdater
{
    /** Rebrickable's terms: automated downloads of the dumps at most once a day (docs/SOURCES.md). */
    public const MIN_SECONDS_BETWEEN_DOWNLOADS = 86400;

    public readonly Catalog $catalog;

    /** @var \Closure(): int */
    private readonly \Closure $clock;
    private readonly bool $limited;

    /**
     * @param ?\Closure(): int $clock  the time source (tests simulate the clock), default time()
     * @param ?bool $limit  enforce the once-a-day limit; null: only when $baseUrl is on rebrickable.com
     *                      (a mirror or the test simulator is not covered by their terms)
     */
    public function __construct(
        private readonly string $dataDir,
        private readonly HttpClient $http,
        private readonly string $baseUrl,
        private readonly Log $log,
        ?\Closure $clock = null,
        ?bool $limit = null,
    ) {
        $this->catalog = new Catalog($dataDir);
        $this->clock = $clock ?? static fn (): int => time();
        $host = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
        $this->limited = $limit ?? ($host === 'rebrickable.com' || str_ends_with($host, '.rebrickable.com'));
    }

    /**
     * Seconds until the next download of the dumps is allowed (0: now). Counts every attempt, also a
     * failed one, and the last download recorded in the catalog's meta.txt.
     */
    public function waitSeconds(): int
    {
        if (!$this->limited) {
            return 0;
        }
        $last = 0;
        $meta = $this->catalog->available() ? $this->catalog->meta() : null;
        $last = max($last, (int) strtotime((string) ($meta?->get('downloaded') ?? '')));
        $attempt = Meta::read(dirname($this->catalog->dir()) . '/last-download.txt');
        $last = max($last, (int) strtotime((string) ($attempt?->get('time') ?? '')));
        return max(0, $last + self::MIN_SECONDS_BETWEEN_DOWNLOADS - ($this->clock)());
    }

    /** The configured dump URL, or the default when it is not an http(s) URL. */
    public static function baseUrl(Config $config): string
    {
        $url = rtrim((string) $config->get('catalog', 'base_url'), '/');
        return preg_match('#^https?://[^\s]+$#', $url) ? $url : Config::DEFAULTS['catalog']['base_url'];
    }

    public static function fromConfig(Config $config, Log $log): self
    {
        return new self($config->dataDir, new HttpClient($config->httpTimeout()), self::baseUrl($config), $log);
    }

    /**
     * The scheduled run (bin/catalog.php, hourly from start.sh): refreshes when catalog.refresh_days
     * says so, then fills sets not yet checked against the catalog when catalog.backfill is on.
     *
     * @return array{refresh: ?array{ok: bool, result: string, error: ?string}, backfill: ?array<string, int>}
     */
    public function scheduled(Config $config, Library $library): array
    {
        $refresh = $this->due((int) $config->get('catalog', 'refresh_days')) ? $this->refresh() : null;
        // a catalog of an earlier version has no build index yet (#22): build it once
        $built = BuildIndex::ensure($this->catalog);
        if ($built !== null) {
            $this->log->line('catalog', 'build index: ' . number_format($built) . ' sets');
        }
        $backfill = $config->get('catalog', 'backfill') === true
            ? (new CatalogBackfill($library, $this->catalog, $this->log))->run()
            : null;
        return ['refresh' => $refresh, 'backfill' => $backfill];
    }

    /**
     * Downloads the dumps unless they are unchanged since the last refresh (HEAD, Last-Modified)
     * and $force is false.
     *
     * @return array{ok: bool, result: 'updated'|'current'|'busy'|'failed'|'wait', error: ?string, next?: string}
     */
    public function refresh(bool $force = false): array
    {
        $parent = dirname($this->catalog->dir());
        if (!is_dir($this->dataDir) || (!is_dir($parent) && !@mkdir($parent, 0777, true))) {
            return $this->failed("cannot create $parent, check the permissions of the data folder");
        }
        $lock = Lock::acquire($this->dataDir, 'catalog', false);
        if ($lock === null) {
            return ['ok' => false, 'result' => 'busy', 'error' => 'A catalog refresh is already running'];
        }
        try {
            return $this->locked($force, $parent);
        } finally {
            $lock->release();
        }
    }

    /**
     * What the status page shows: the installed catalog, a running refresh and the last error.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $meta = $this->catalog->meta();
        $progress = Meta::read(dirname($this->catalog->dir()) . '/progress.txt');
        $running = $progress?->get('state') === 'running';
        if ($running) {
            // a crashed refresh leaves "running" behind; the lock tells the truth
            $probe = Lock::acquire($this->dataDir, 'catalog', false);
            $running = $probe === null;
            $probe?->release();
        }
        $rows = [];
        foreach (array_keys(CatalogIndex::TABLES) as $table) {
            $rows[$table] = (int) ($meta?->get("rows_$table") ?? 0);
        }
        return [
            'available' => $this->catalog->available(),
            'downloaded' => $this->catalog->date(),
            'checked' => $meta?->get('checked'),
            'source' => $this->baseUrl,
            'rows' => $rows,
            'running' => $running,
            'step' => $running ? $progress?->get('step') : null,
            'last_error' => $progress?->get('state') === 'failed' ? $progress->get('error') : null,
        ];
    }

    /** True when $days > 0 and the catalog is missing or older than $days days. */
    public function due(int $days, ?int $now = null): bool
    {
        if ($days <= 0) {
            return false;
        }
        $checked = $this->catalog->available() ? strtotime((string) ($this->catalog->meta()?->get('checked') ?? '')) : false;
        return $checked === false || ($now ?? time()) - $checked >= $days * 86400;
    }

    /** @return array{ok: bool, result: string, error: ?string, next?: string} */
    private function locked(bool $force, string $parent): array
    {
        $tables = array_keys(CatalogIndex::TABLES);
        $this->progress('running', 'checking');
        $modified = [];
        $old = $this->catalog->available() ? $this->catalog->meta() : null;
        $changed = $force || $old === null;
        foreach ($tables as $table) {
            $head = $this->http->head($this->url($table));
            if ($head['status'] !== 200) {
                return $this->failed('cannot reach ' . $this->url($table) . ' (' . ($head['error'] !== '' ? $head['error'] : 'HTTP ' . $head['status']) . ')');
            }
            $modified[$table] = $head['headers']['last-modified'] ?? '';
            $changed = $changed || $modified[$table] === '' || $modified[$table] !== $old?->get("modified_$table");
        }
        if (!$changed) {
            $old->set('checked', gmdate('Y-m-d\TH:i:s\Z'));
            AtomicFile::write($this->catalog->dir() . '/meta.txt', $old->toString());
            $this->progress('done', 'current');
            $this->log->line('catalog', 'dumps unchanged since ' . $old->get('downloaded') . ', nothing to do');
            return ['ok' => true, 'result' => 'current', 'error' => null];
        }
        $wait = $this->waitSeconds();
        if ($wait > 0) {
            // Rebrickable's terms: at most one download a day, also when forced or after a failure
            $when = gmdate('Y-m-d H:i', ($this->clock)() + $wait) . ' UTC';
            $this->log->line('catalog', "download skipped: Rebrickable allows one a day, next possible $when");
            $this->progress('done', 'wait');
            return ['ok' => false, 'result' => 'wait', 'error' => "Rebrickable allows downloading the dumps once a day. The next download is possible at $when.", 'next' => gmdate('Y-m-d\TH:i:s\Z', ($this->clock)() + $wait)];
        }
        AtomicFile::write("$parent/last-download.txt", "time: " . gmdate('Y-m-d\TH:i:s\Z', ($this->clock)()) . "\n");
        $tmp = "$parent/.tmp-rebrickable-" . bin2hex(random_bytes(4));
        $result = $this->build($tmp, $tables, $modified);
        if ($result !== null) {
            Files::removeTree($tmp);
            return $this->failed($result);
        }
        $target = $this->catalog->dir();
        $trash = "$parent/.old-rebrickable-" . bin2hex(random_bytes(4));
        $hadOld = is_dir($target);
        if (($hadOld && !@rename($target, $trash)) || !@rename($tmp, $target)) {
            if (is_dir($trash)) {
                @rename($trash, $target);
            }
            Files::removeTree($tmp);
            return $this->failed("cannot move the new catalog to $target");
        }
        Files::removeTree($trash);
        $this->progress('done', 'updated');
        $this->log->line('catalog', 'catalog updated from ' . $this->baseUrl);
        return ['ok' => true, 'result' => 'updated', 'error' => null];
    }

    /**
     * Downloads, unpacks and indexes every table into $tmp; null on success, else the error.
     *
     * @param list<string> $tables @param array<string, string> $modified
     */
    private function build(string $tmp, array $tables, array $modified): ?string
    {
        if (!@mkdir($tmp, 0777, true)) {
            return "cannot create $tmp";
        }
        $this->progress('running', 'downloading');
        $this->log->line('catalog', 'downloading ' . count($tables) . ' tables from ' . $this->baseUrl);
        $targets = [];
        foreach ($tables as $table) {
            $targets[$this->url($table)] = "$tmp/$table.csv.gz";
        }
        foreach ($this->http->downloadAll($targets) as $url => $error) {
            if ($error !== null) {
                return "download of $url failed: $error";
            }
        }
        $this->progress('running', 'unpacking');
        foreach ($tables as $table) {
            $error = self::gunzip("$tmp/$table.csv.gz", "$tmp/$table.csv");
            if ($error !== null) {
                return "$table.csv.gz: $error";
            }
        }
        $this->progress('running', 'indexing');
        try {
            $rows = CatalogIndex::build($tmp);
            // what every set is made of, for "what can I build" (#22)
            BuildIndex::build($tmp);
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        $now = gmdate('Y-m-d\TH:i:s\Z', ($this->clock)());
        $meta = Meta::parse("# Rebrickable CSV dumps, see index/README.txt and docs/adr/0002-catalog-index.md\n");
        $meta->set('downloaded', $now);
        $meta->set('checked', $now);
        $meta->set('source', $this->baseUrl);
        $meta->set('index_version', CatalogIndex::VERSION);
        foreach ($tables as $table) {
            $meta->set("rows_$table", (string) $rows[$table]);
            $meta->set("modified_$table", $modified[$table]);
        }
        $meta->set('credit', 'Data courtesy of Rebrickable, https://rebrickable.com');
        $this->log->line('catalog', 'indexed ' . number_format($rows['sets']) . ' sets, ' . number_format($rows['parts']) . ' parts, '
            . number_format($rows['inventory_parts']) . ' inventory lines');
        return AtomicFile::write("$tmp/meta.txt", $meta->toString()) ? null : "cannot write $tmp/meta.txt";
    }

    /** Unpacks a gzip file and removes it; null on success, else the error. */
    public static function gunzip(string $gz, string $target): ?string
    {
        $in = @fopen($gz, 'rb');
        if ($in === false) {
            return 'cannot read the download';
        }
        $magic = fread($in, 2);
        fclose($in);
        if ($magic !== "\x1f\x8b") {
            return 'not a gzip file';
        }
        $in = @fopen("compress.zlib://$gz", 'rb');
        $out = @fopen($target, 'wb');
        $copied = $in !== false && $out !== false ? @stream_copy_to_stream($in, $out) : false;
        is_resource($in) && fclose($in);
        is_resource($out) && fclose($out);
        @unlink($gz);
        return $copied === false ? 'cannot unpack' : null;
    }

    private function url(string $table): string
    {
        return "{$this->baseUrl}/$table.csv.gz";
    }

    private function progress(string $state, string $step, ?string $error = null): void
    {
        $meta = Meta::parse('');
        $meta->set('state', $state);
        $meta->set('step', $step);
        $meta->set('time', gmdate('Y-m-d\TH:i:s\Z'));
        if ($error !== null) {
            $meta->set('error', $error);
        }
        AtomicFile::write(dirname($this->catalog->dir()) . '/progress.txt', $meta->toString());
    }

    /** @return array{ok: false, result: 'failed', error: string} */
    private function failed(string $error): array
    {
        $this->log->line('catalog', "ERROR: $error");
        if (is_dir(dirname($this->catalog->dir()))) {
            $this->progress('failed', 'failed', $error);
        }
        return ['ok' => false, 'result' => 'failed', 'error' => $error];
    }
}

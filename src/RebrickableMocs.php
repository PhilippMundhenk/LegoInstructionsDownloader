<?php

declare(strict_types=1);

namespace Studstash;

/**
 * MOCs from Rebrickable with the user's own API key (#144, docs/adr/0005-buildable.md), as plain
 * text files below mocs/rebrickable/:
 *
 *   alternates/<set_num>.tsv   the MOCs built from an owned set: `# fetched: <date>`, then
 *                              moc <TAB> name <TAB> year <TAB> pieces <TAB> designer <TAB> url
 *   parts/<MOC-n>.tsv          a MOC's parts in the parts.tsv format (PartsInventory), with
 *                              `# name`, `# designer`, `# url`, `# year`, `# fetched`
 *   index.tsv                  every fetched MOC in the format of the build index (BuildIndex),
 *                              plus designer and url, so Buildable compares them like sets
 *   state.txt                  last run, last error, wait_until after a long 429
 *
 * The queue worker calls sync() whenever no set download waits: a few requests at a time, about one
 * per second (RebrickableApi). A set's list of MOCs is fetched again after REFRESH_DAYS; a MOC's
 * parts are fetched once. Rebrickable's terms allow any use of the API and ask for a statement
 * that the data comes from Rebrickable; MOC pictures may not be used, so none are fetched.
 */
final class RebrickableMocs
{
    /** A MOC number as Rebrickable writes it. */
    public const NUM = '/^MOC-[0-9]{1,9}$/';

    /** A set's list of MOCs is fetched again after this many days. */
    public const REFRESH_DAYS = 30;

    /** After a 401 nothing is asked again for an hour, unless the key changes. */
    private const KEY_RETRY = 3600;

    public function __construct(
        private readonly string $dataDir,
        private readonly ?RebrickableApi $api = null,
        private readonly ?Log $log = null,
        /** a short fingerprint of the key (never the key), so a new key is tried at once */
        private readonly string $keyHash = '',
    ) {
    }

    public static function fromConfig(Config $config, ?Log $log = null): self
    {
        $key = (string) $config->get('rebrickable', 'api_key');
        return new self($config->dataDir, $key === '' ? null : RebrickableApi::fromConfig($config), $log, $key === '' ? '' : substr(hash('sha256', $key), 0, 12));
    }

    public function dir(): string
    {
        return $this->dataDir . '/mocs/rebrickable';
    }

    public function index(): string
    {
        return $this->dir() . '/index.tsv';
    }

    /** Whether an API key is set. */
    public function enabled(): bool
    {
        return $this->api !== null;
    }

    /** @return array<string, string> last_run, error (unauthorized, throttled, error or empty), message, wait_until, key */
    public function state(): array
    {
        $meta = Meta::parse((string) @file_get_contents($this->dir() . '/state.txt'));
        $out = [];
        foreach (['last_run', 'error', 'message', 'wait_until', 'key'] as $k) {
            $out[$k] = (string) $meta->get($k);
        }
        return $out;
    }

    /**
     * What is still to fetch for these sets: sets without a current list of MOCs, MOCs without parts.
     *
     * @param list<string> $sets catalog set numbers owned
     * @return array{sets: list<string>, mocs: list<string>, known: int}
     */
    public function todo(array $sets, ?int $now = null): array
    {
        $now ??= time();
        $stale = [];
        $mocs = [];
        foreach (array_unique($sets) as $set) {
            $file = $this->dir() . '/alternates/' . self::fileName($set) . '.tsv';
            if (!is_file($file) || $now - (int) filemtime($file) > self::REFRESH_DAYS * 86400) {
                $stale[] = $set;
            }
            foreach (is_file($file) ? $this->alternatesOf($file) : [] as $row) {
                $mocs[$row['moc']] = true;
            }
        }
        $missing = array_values(array_filter(array_keys($mocs), fn (string $m): bool => !is_file($this->dir() . "/parts/$m.tsv")));
        return ['sets' => $stale, 'mocs' => $missing, 'known' => count($mocs)];
    }

    /** Whether sync() has something to do now: a key, work, and no pause after an error. */
    public function pending(array $sets, ?int $now = null): bool
    {
        $now ??= time();
        if ($this->api === null) {
            return false;
        }
        $state = $this->state();
        if ((int) $state['wait_until'] > $now && $state['key'] === $this->keyHash) {
            return false;
        }
        $todo = $this->todo($sets, $now);
        return $todo['sets'] !== [] || $todo['mocs'] !== [];
    }

    /**
     * Fetches up to $budget lists: first the MOCs of owned sets, then their parts.
     *
     * @param list<string> $sets catalog set numbers owned
     * @return array{requests: int, fetched: int, error: string}
     */
    public function sync(array $sets, int $budget = 10, ?int $now = null): array
    {
        $now ??= time();
        $out = ['requests' => 0, 'fetched' => 0, 'error' => ''];
        if ($this->api === null || !$this->pending($sets, $now)) {
            return $out;
        }
        foreach (['alternates', 'parts'] as $dir) {
            if (!is_dir($this->dir() . "/$dir") && !@mkdir($this->dir() . "/$dir", 0777, true)) {
                return ['error' => 'Could not create mocs/rebrickable/'] + $out;
            }
        }
        $todo = $this->todo($sets, $now);
        $start = $this->api->requests;
        $error = '';
        $message = '';
        foreach ($todo['sets'] as $set) {
            if ($out['fetched'] >= $budget) {
                break;
            }
            $r = $this->api->alternates($set);
            // not found or not shared: an empty list, not asked again
            if (!in_array($r['status'], ['ok', 'not_found', 'forbidden'], true)) {
                [$error, $message] = [$r['status'], $r['error']];
                break;
            }
            $lines = '';
            foreach ($r['rows'] as $m) {
                $lines .= implode("\t", array_map(fn (string $v): string => str_replace(["\t", "\n"], ' ', $v), [$m['moc'], $m['name'], $m['year'], (string) $m['pieces'], $m['designer'], $m['url']])) . "\n";
            }
            AtomicFile::write($this->dir() . '/alternates/' . self::fileName($set) . '.tsv', '# fetched: ' . gmdate('Y-m-d', $now) . "\n$lines");
            $out['fetched']++;
        }
        $todo = $error === '' ? $this->todo($sets, $now) : ['mocs' => []];
        $info = $this->alternatesInfo();
        $added = false;
        foreach ($todo['mocs'] as $moc) {
            if ($out['fetched'] >= $budget) {
                break;
            }
            $r = $this->api->mocParts($moc);
            // not found or not shared: an empty list, not asked again
            if (!in_array($r['status'], ['ok', 'not_found', 'forbidden'], true)) {
                [$error, $message] = [$r['status'], $r['error']];
                break;
            }
            $m = $info[$moc] ?? ['name' => $moc, 'designer' => '', 'url' => '', 'year' => ''];
            $rows = array_map(fn (array $p): array => $p + ['spare' => false, 'kind' => 'part'], $r['rows']);
            PartsInventory::write($this->dir() . "/parts/$moc.tsv", ['name' => $m['name'], 'designer' => $m['designer'], 'url' => $m['url'], 'year' => $m['year'], 'fetched' => gmdate('Y-m-d', $now)], $rows);
            $out['fetched']++;
            $added = true;
        }
        if ($added || !is_file($this->index())) {
            $this->buildIndex();
        }
        $out['requests'] = $this->api->requests - $start;
        $out['error'] = $error;
        $wait = match ($error) {
            'unauthorized' => $now + self::KEY_RETRY,
            'throttled', 'error' => $now + 600,
            default => 0,
        };
        $state = Meta::parse('');
        foreach (['last_run' => gmdate('Y-m-d\TH:i:s\Z', $now), 'error' => $error, 'message' => $message, 'wait_until' => (string) $wait, 'key' => $this->keyHash] as $k => $v) {
            $state->set($k, $v);
        }
        AtomicFile::write($this->dir() . '/state.txt', $state->toString());
        $this->log?->line('rebrickable', "MOCs: {$out['fetched']} lists in {$out['requests']} requests" . ($error !== '' ? ", stopped: $message" : ''));
        return $out;
    }

    /**
     * Writes index.tsv from parts/: one line per MOC in the build index format, then designer and url.
     *
     * @return int MOCs written
     */
    public function buildIndex(): int
    {
        $out = '';
        $count = 0;
        foreach (glob($this->dir() . '/parts/MOC-*.tsv') ?: [] as $file) {
            $list = PartsInventory::read($file);
            $items = [];
            foreach ($list['rows'] ?? [] as $r) {
                $items["{$r['part']},{$r['color']}"] = ($items["{$r['part']},{$r['color']}"] ?? 0) + $r['quantity'];
            }
            $pieces = array_sum($items);
            if ($pieces <= 0) {
                continue;
            }
            [$parts, $byPart] = BuildIndex::encode($items);
            $m = $list['meta'] ?? [];
            $clean = fn (string $k): string => str_replace("\t", ' ', (string) ($m[$k] ?? ''));
            $out .= basename($file, '.tsv') . "\t" . $clean('name') . "\t" . $clean('year') . "\t$pieces\t$parts\t$byPart\t\t0\t" . $clean('designer') . "\t" . $clean('url') . "\n";
            $count++;
        }
        if (is_dir($this->dir())) {
            AtomicFile::write($this->index(), $out);
        }
        return $count;
    }

    /** @return array<string, array{designer: string, url: string}> MOC number => designer and Rebrickable page, from index.tsv */
    public function info(): array
    {
        $out = [];
        foreach (@file($this->index(), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $f = explode("\t", $line);
            $out[$f[0]] = ['designer' => $f[8] ?? '', 'url' => $f[9] ?? ''];
        }
        return $out;
    }

    /** @return array<string, array{name: string, designer: string, url: string, year: string}> from every alternates file */
    private function alternatesInfo(): array
    {
        $out = [];
        foreach (glob($this->dir() . '/alternates/*.tsv') ?: [] as $file) {
            foreach ($this->alternatesOf($file) as $row) {
                $out[$row['moc']] = $row;
            }
        }
        return $out;
    }

    /** @return list<array{moc: string, name: string, year: string, designer: string, url: string}> */
    private function alternatesOf(string $file): array
    {
        $out = [];
        foreach (@file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $f = explode("\t", $line);
            if (preg_match(self::NUM, $f[0])) {
                $out[] = ['moc' => $f[0], 'name' => $f[1] ?? '', 'year' => $f[2] ?? '', 'designer' => $f[4] ?? '', 'url' => $f[5] ?? ''];
            }
        }
        return $out;
    }

    /** A set number as a file name: letters, digits, dot and dash only. */
    private static function fileName(string $set): string
    {
        return (string) preg_replace('/[^A-Za-z0-9.-]/', '_', $set);
    }
}

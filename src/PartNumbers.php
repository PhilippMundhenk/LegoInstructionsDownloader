<?php

declare(strict_types=1);

namespace Studstash;

/**
 * BrickLink part numbers that differ from Rebrickable's (#162). The Rebrickable CSV dumps have no
 * BrickLink column, so the pairs are learned and kept in one text file, part-numbers.tsv:
 *
 *     # bricklink <TAB> Rebrickable part <TAB> source <TAB> date
 *     3626cpb2417  3626cpb2417  api  2026-12-08     (part "-": asked, Rebrickable has no such part)
 *
 * Sources, in this order: a BrickLink XML import whose item names both numbers (`import`: the
 * REMARKS line "Rebrickable part X" of an item that carries both numbers), and, with the
 * user's own Rebrickable key, `external_ids` from the API (`api`). A number nobody could
 * match is looked up again only after RETRY_DAYS. The numbers a search wants answered wait in
 * part-numbers-wanted.txt (one per line) until the queue worker has asked Rebrickable, at its pace.
 */
final class PartNumbers
{
    /** What a part number looks like: letters, digits, dot, dash; at least one digit is checked by valid(). */
    public const NUMBER = '/^[0-9A-Za-z][0-9A-Za-z._-]{0,31}$/';

    public const RETRY_DAYS = 30;

    /** A failed lookup is shown for this long (seconds), then tried again. */
    private const ERROR_SECONDS = 3600;

    public function __construct(
        private readonly string $dataDir,
        private readonly ?RebrickableApi $api = null,
        private readonly ?Log $log = null,
    ) {
    }

    public static function fromConfig(Config $config, ?Log $log = null): self
    {
        $key = (string) $config->get('rebrickable', 'api_key');
        return new self($config->dataDir, $key === '' ? null : RebrickableApi::fromConfig($config), $log);
    }

    /** Whether the Rebrickable API can be asked (a key is set). */
    public function enabled(): bool
    {
        return $this->api !== null;
    }

    /** A number worth looking up: one token with a digit. */
    public static function valid(string $number): bool
    {
        return preg_match(self::NUMBER, $number) === 1 && preg_match('/[0-9]/', $number) === 1;
    }

    private function file(): string
    {
        return $this->dataDir . '/part-numbers.tsv';
    }

    private function wantedFile(): string
    {
        return $this->dataDir . '/part-numbers-wanted.txt';
    }

    /** @return list<array{bricklink: string, part: string, source: string, date: string}> */
    public function rows(): array
    {
        $out = [];
        foreach (@file($this->file(), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $f = explode("\t", $line) + ['', '', '', ''];
            if ($f[0] !== '' && $f[1] !== '') {
                $out[] = ['bricklink' => $f[0], 'part' => $f[1], 'source' => $f[2], 'date' => $f[3]];
            }
        }
        return $out;
    }

    /** @return list<string> the Rebrickable parts known under a BrickLink number */
    public function lookup(string $bricklink): array
    {
        $out = [];
        foreach ($this->rows() as $r) {
            if (strcasecmp($r['bricklink'], $bricklink) === 0 && $r['part'] !== '-') {
                $out[] = $r['part'];
            }
        }
        return array_values(array_unique($out));
    }

    /** Whether a lookup of this number found nothing and is not due again. */
    public function checkedNone(string $bricklink, ?int $now = null): bool
    {
        $now ??= time();
        foreach ($this->rows() as $r) {
            if (strcasecmp($r['bricklink'], $bricklink) === 0 && $r['part'] === '-') {
                $at = strtotime($r['date'] . ' UTC');
                return $at !== false && $now - $at < self::RETRY_DAYS * 86400;
            }
        }
        return false;
    }

    /** Remembers that a BrickLink number belongs to a Rebrickable part ('-': none); a pair is kept once. */
    public function record(string $bricklink, string $part, string $source, ?int $now = null): void
    {
        if (!preg_match(self::NUMBER, $bricklink) || ($part !== '-' && !preg_match(self::NUMBER, $part))) {
            return;
        }
        $known = $this->lookup($bricklink);
        // a known pair stays as it is (an import is not overwritten by the API); none never replaces a part
        if ($part === '-' ? $known !== [] : in_array($part, $known, true)) {
            return;
        }
        // the same pair is written once, and a real part replaces "none"
        $rows = array_values(array_filter($this->rows(), fn (array $r): bool => strcasecmp($r['bricklink'], $bricklink) !== 0 || ($r['part'] !== '-' && $r['part'] !== $part && $part !== '-')));
        $rows[] = ['bricklink' => $bricklink, 'part' => $part, 'source' => $source, 'date' => gmdate('Y-m-d', $now ?? time())];
        $text = "# bricklink, Rebrickable part, source (import or api), date; part - means Rebrickable has no such part\n";
        foreach ($rows as $r) {
            $text .= implode("\t", $r) . "\n";
        }
        AtomicFile::write($this->file(), $text);
    }

    /**
     * The pairs a BrickLink XML names (REMARKS "Rebrickable part X" on an item whose ITEMID differs),
     * kept for the parts X the catalog knows. Returns how many were new.
     */
    public function learnFromXml(string $content, Catalog $catalog): int
    {
        if (!str_starts_with(ltrim($content), '<') || stripos($content, '<!DOCTYPE') !== false || stripos($content, '<!ENTITY') !== false) {
            return 0;
        }
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($content, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($xml === false) {
            return 0;
        }
        $new = 0;
        foreach ($xml->xpath('//ITEM') ?: [] as $item) {
            $bl = trim((string) $item->ITEMID);
            if (strtoupper(trim((string) $item->ITEMTYPE)) !== 'P' || !preg_match('/Rebrickable part ([0-9A-Za-z][0-9A-Za-z._-]{0,31})/', (string) $item->REMARKS, $m) || strcasecmp($bl, $m[1]) === 0) {
                continue;
            }
            if ($catalog->part($m[1]) !== null && !in_array($m[1], $this->lookup($bl), true)) {
                $this->record($bl, $m[1], 'import');
                $new++;
            }
        }
        return $new;
    }

    /**
     * The picker's search with BrickLink numbers: parts known under the typed number come first (with
     * `bricklink` set); with no part found at all, `lookup` says what became of the number.
     *
     * @param list<array<string, mixed>> $parts the catalog's answer
     * @return array{parts: list<array<string, mixed>>, lookup: ?string}
     *   lookup: null (nothing to say), queued (asking Rebrickable), nokey, unknown (nobody knows it), failed
     */
    public function augment(Catalog $catalog, string $query, array $parts, ?int $now = null): array
    {
        $query = trim($query);
        if (!self::valid($query)) {
            return ['parts' => $parts, 'lookup' => null];
        }
        $have = array_column($parts, 'part_num');
        $categories = null;
        $mapped = [];
        foreach ($this->lookup($query) as $num) {
            $p = $catalog->part($num);
            if ($p === null || in_array($num, $have, true)) {
                continue;
            }
            $categories ??= $catalog->categories();
            $mapped[] = $p + ['category' => $categories[$p['cat_id']] ?? '', 'color_id' => null, 'element' => null, 'bricklink' => $query];
        }
        $parts = array_merge($mapped, $parts);
        if ($parts !== []) {
            return ['parts' => $parts, 'lookup' => null];
        }
        if ($this->checkedNone($query, $now)) {
            return ['parts' => $parts, 'lookup' => $this->api === null ? 'nokey' : 'unknown'];
        }
        if ($this->api === null) {
            return ['parts' => $parts, 'lookup' => 'nokey'];
        }
        if ($this->failed($now) !== '') {
            return ['parts' => $parts, 'lookup' => 'failed'];
        }
        $this->want($query);
        return ['parts' => $parts, 'lookup' => 'queued'];
    }

    /** @return list<string> */
    public function wanted(): array
    {
        $out = [];
        foreach (@file($this->wantedFile(), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (preg_match(self::NUMBER, $line) === 1) {
                $out[] = $line;
            }
        }
        return array_values(array_unique($out));
    }

    public function want(string $bricklink): void
    {
        if (!self::valid($bricklink) || in_array($bricklink, $this->wanted(), true)) {
            return;
        }
        $wanted = $this->wanted();
        // a search box makes a request per keystroke pause: the list stays short
        if (count($wanted) < 200) {
            $wanted[] = $bricklink;
            AtomicFile::write($this->wantedFile(), implode("\n", $wanted) . "\n");
        }
    }

    public function pending(): bool
    {
        return $this->api !== null && $this->wanted() !== [];
    }

    /** The message of a lookup that failed within the last hour, or ''. */
    public function failed(?int $now = null): string
    {
        $meta = Meta::parse((string) @file_get_contents($this->dataDir . '/part-numbers-error.txt'));
        return ($now ?? time()) - (int) $meta->get('at') < self::ERROR_SECONDS ? (string) $meta->get('message') : '';
    }

    /**
     * Asks Rebrickable for the wanted numbers, a few at a time (the queue worker calls this while no
     * set waits). Every part in an answer is kept with all its BrickLink numbers, so one request can
     * answer later searches too.
     *
     * @return array{fetched: int, error: string}
     */
    public function sync(int $budget = 5, ?int $now = null): array
    {
        $out = ['fetched' => 0, 'error' => ''];
        if ($this->api === null) {
            return $out;
        }
        $wanted = $this->wanted();
        // one request for up to 100 numbers (`part_nums=`): most BrickLink numbers are Rebrickable's own too (#194)
        if (count($wanted) > 1) {
            $batch = $this->api->partsByNumbers(array_slice($wanted, 0, 100));
            if ($batch['status'] !== 'ok') {
                return $this->stop($batch, $wanted, $out, $now);
            }
            foreach ($batch['parts'] as $part => $ids) {
                $part = (string) $part;
                foreach (array_merge([$part], $ids) as $id) {
                    $this->record($id, $part, 'api', $now);
                    $wanted = array_values(array_diff($wanted, [$id]));
                }
                $out['fetched']++;
            }
        }
        foreach ($wanted as $i => $bl) {
            if ($out['fetched'] >= $budget) {
                break;
            }
            $r = $this->api->partsByBricklink($bl);
            if ($r['status'] !== 'ok') {
                return $this->stop($r, $wanted, $out, $now);
            }
            if ($r['parts'] === []) {
                $this->record($bl, '-', 'api', $now);
            }
            foreach ($r['parts'] as $part => $ids) {
                $part = (string) $part;
                $this->record($bl, $part, 'api', $now);
                foreach ($ids as $id) {
                    $this->record($id, $part, 'api', $now);
                }
            }
            unset($wanted[$i]);
            $out['fetched']++;
        }
        if ($out['error'] === '') {
            @unlink($this->dataDir . '/part-numbers-error.txt');
        }
        AtomicFile::write($this->wantedFile(), $wanted === [] ? '' : implode("\n", $wanted) . "\n");
        $this->log?->line('rebrickable', "BrickLink numbers: {$out['fetched']} looked up" . ($out['error'] !== '' ? ", stopped: {$out['error']}" : ''));
        return $out;
    }

    /**
     * A failed or throttled request ends the run and remembers why (shown for an hour).
     *
     * @param array{status: string, error: string} $r @param list<string> $wanted @param array{fetched: int, error: string} $out
     * @return array{fetched: int, error: string}
     */
    private function stop(array $r, array $wanted, array $out, ?int $now): array
    {
        $out['error'] = $r['status'];
        $state = Meta::parse('');
        $state->set('at', (string) ($now ?? time()));
        $state->set('message', $r['error']);
        AtomicFile::write($this->dataDir . '/part-numbers-error.txt', $state->toString());
        AtomicFile::write($this->wantedFile(), $wanted === [] ? '' : implode("\n", $wanted) . "\n");
        $this->log?->line('rebrickable', "BrickLink numbers: {$out['fetched']} looked up, stopped: {$out['error']}");
        return $out;
    }
}

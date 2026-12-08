<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Rebrickable's API v3 with the user's own key (#144): the MOCs that use a set's parts
 * (`lego/sets/{set}/alternates/`; a MOC's parts list is not open to ordinary keys, #178). The key goes in
 * the `Authorization: key …` header, never in a URL, a log line or an error message. Rebrickable
 * allows about one request per second: calls are spaced by $intervalMs, and a 429 waits the seconds
 * it names ("Expected available in N seconds") before trying again, at most MAX_WAIT in total.
 */
class RebrickableApi
{
    /** The longest a 429 is waited out within one call, in seconds; longer waits end the call. */
    public const MAX_WAIT = 120;

    /** Requests made so far (each page and each retry counts). */
    public int $requests = 0;

    private float $last = 0.0;

    /**
     * @param ?\Closure(float): void $sleep waits that many seconds (tests pass a fake)
     */
    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly string $key,
        private readonly int $intervalMs = 1100,
        private readonly int $timeout = 30,
        private readonly ?\Closure $sleep = null,
        private readonly int $maxWait = self::MAX_WAIT,
    ) {
    }

    public static function fromConfig(Config $config): self
    {
        $base = $config->baseUrl('rebrickable', 'base_url');
        // the real Rebrickable gets at most one request per second; a mirror or the simulator the pause of http.delay_ms
        $interval = str_ends_with((string) parse_url($base, PHP_URL_HOST), 'rebrickable.com') ? max(1100, $config->httpDelayMs()) : $config->httpDelayMs();
        return new self($base, (string) $config->get('rebrickable', 'api_key'), $interval, $config->httpTimeout());
    }

    /**
     * The MOCs built from a set's parts.
     *
     * @return array{status: string, rows: list<array{moc: string, name: string, year: string, pieces: int, designer: string, url: string}>, error: string}
     *   status ok, unauthorized, forbidden, not_found, throttled or error
     */
    public function alternates(string $setNum): array
    {
        $r = $this->all('/api/v3/lego/sets/' . rawurlencode($setNum) . '/alternates/');
        $rows = [];
        foreach ($r['results'] as $m) {
            $num = (string) ($m['set_num'] ?? '');
            if (!preg_match(RebrickableMocs::NUM, $num)) {
                continue;
            }
            $url = (string) ($m['moc_url'] ?? '');
            $rows[] = [
                'moc' => $num,
                'name' => Meta::clean((string) ($m['name'] ?? '')),
                'year' => preg_match('/^\d{4}$/', (string) ($m['year'] ?? '')) ? (string) $m['year'] : '',
                'pieces' => (int) ($m['num_parts'] ?? 0),
                'designer' => Meta::clean((string) ($m['designer_name'] ?? '')),
                'url' => preg_match('#^https://[^\s"<>]+$#', $url) ? $url : '',
            ];
        }
        return ['status' => $r['status'], 'rows' => $rows, 'error' => $r['error']];
    }

    /**
     * Rebrickable's parts for a BrickLink number (#142): `lego/parts/?bricklink_id=…`.
     *
     * @return array{status: string, parts: list<string>, error: string}
     */
    public function byBrickLink(string $bricklinkId): array
    {
        [$status, $data, $error] = $this->get($this->baseUrl . '/api/v3/lego/parts/?bricklink_id=' . rawurlencode($bricklinkId));
        $parts = [];
        foreach ((array) ($data['results'] ?? []) as $row) {
            if (is_array($row) && is_string($row['part_num'] ?? null) && preg_match('/^[A-Za-z0-9._-]{1,40}$/', $row['part_num'])) {
                $parts[] = $row['part_num'];
            }
        }
        return ['status' => $status, 'parts' => $parts, 'error' => $error];
    }

    /**
     * The parts Rebrickable lists under a BrickLink number (#162): `lego/parts/?bricklink_id=` with the
     * part details, whose `external_ids` give every BrickLink number of each part.
     *
     * @return array{status: string, parts: array<string, list<string>>, error: string} Rebrickable part => its BrickLink numbers
     */
    public function partsByBricklink(string $bricklink): array
    {
        [$status, $data, $error] = $this->get($this->baseUrl . '/api/v3/lego/parts/?inc_part_details=1&page_size=20&bricklink_id=' . rawurlencode($bricklink));
        if ($status !== 'ok') {
            return ['status' => $status, 'parts' => [], 'error' => $error];
        }
        $parts = [];
        foreach ((array) ($data['results'] ?? []) as $row) {
            $num = is_array($row) ? (string) ($row['part_num'] ?? '') : '';
            if (!preg_match(PartNumbers::NUMBER, $num)) {
                continue;
            }
            $ids = [];
            foreach ((array) (($row['external_ids'] ?? [])['BrickLink'] ?? []) as $id) {
                if (is_string($id) && preg_match(PartNumbers::NUMBER, $id)) {
                    $ids[] = $id;
                }
            }
            $parts[$num] = $ids;
        }
        return ['status' => 'ok', 'parts' => $parts, 'error' => ''];
    }

    /**
     * Every page of a list.
     *
     * @return array{status: string, results: list<array<string, mixed>>, error: string}
     */
    private function all(string $path): array
    {
        $results = [];
        $url = $this->baseUrl . $path . '?page_size=1000';
        for ($pages = 0; $url !== null && $pages < 50; $pages++) {
            [$status, $data, $error] = $this->get($url);
            if ($status !== 'ok') {
                return ['status' => $status, 'results' => [], 'error' => $error];
            }
            foreach ((array) ($data['results'] ?? []) as $row) {
                if (is_array($row)) {
                    $results[] = $row;
                }
            }
            // "next" is followed on our own base only: its path and query
            $next = is_string($data['next'] ?? null) ? $data['next'] : '';
            $url = preg_match('#^https?://[^/]+(/api/v3/[^\s]*)$#', $next, $m) ? $this->baseUrl . $m[1] : null;
        }
        return ['status' => 'ok', 'results' => $results, 'error' => ''];
    }

    /** @return array{0: string, 1: array<string, mixed>, 2: string} status, data, error */
    private function get(string $url): array
    {
        $waited = 0;
        while (true) {
            $this->pace();
            $this->requests++;
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT => $this->timeout,
                CURLOPT_TIMEOUT => $this->timeout * 2,
                CURLOPT_USERAGENT => 'Studstash (+' . Config::PROJECT_URL . ')',
                CURLOPT_HTTPHEADER => ['Authorization: key ' . $this->key, 'Accept: application/json'],
            ]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);
            $data = json_decode(is_string($body) ? $body : '', true);
            $data = is_array($data) ? $data : [];
            if ($code === 429) {
                $seconds = preg_match('/available in (\d+) second/', (string) ($data['detail'] ?? ''), $m) ? (int) $m[1] + 1 : 60;
                if ($waited + $seconds > $this->maxWait) {
                    return ['throttled', [], "Rebrickable asks to wait $seconds s"];
                }
                $waited += $seconds;
                ($this->sleep ?? static fn (float $s) => usleep((int) ($s * 1e6)))((float) $seconds);
                continue;
            }
            // Rebrickable's own words (never the key), for the log and the contract check
            $detail = is_string($data['detail'] ?? null) ? ': ' . mb_substr(Meta::clean($data['detail']), 0, 120) : '';
            return match (true) {
                $code === 200 => ['ok', $data, ''],
                $code === 401 => ['unauthorized', [], 'Rebrickable refused the API key'],
                // a valid key, but this list is not shared (seen for MOC parts lists, #144)
                $code === 403 => ['forbidden', [], "Rebrickable does not share this list (HTTP 403$detail)"],
                $code === 404 => ['not_found', [], 'Not found on Rebrickable'],
                $code === 0 => ['error', [], 'Rebrickable did not answer: ' . $curlError],
                default => ['error', [], "Rebrickable answered HTTP $code$detail"],
            };
        }
    }

    /** Keeps $intervalMs between two requests. */
    private function pace(): void
    {
        $wait = $this->last + $this->intervalMs / 1000 - microtime(true);
        if ($wait > 0) {
            ($this->sleep ?? static fn (float $s) => usleep((int) ($s * 1e6)))($wait);
        }
        $this->last = microtime(true);
    }
}

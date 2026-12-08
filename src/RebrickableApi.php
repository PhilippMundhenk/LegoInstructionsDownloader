<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Rebrickable's API v3 with the user's own key: part lookups only (BrickLink numbers, #142, #162).
 * Never MOC data: Rebrickable's terms forbid automating it (docs/SOURCES.md, #194). The key goes in
 * the `Authorization: key …` header, never in a URL, a log line or an error message. Rebrickable
 * allows about one request per second: calls are spaced by $intervalMs, and a 429 waits the seconds
 * it names ("Expected available in N seconds"), longer each time it repeats, and ends the call after
 * MAX_THROTTLED answers or MAX_WAIT seconds in total.
 */
class RebrickableApi
{
    /** The longest a 429 is waited out within one call, in seconds; longer waits end the call. */
    public const MAX_WAIT = 120;

    /** 429 answers within one call before it gives up. */
    public const MAX_THROTTLED = 3;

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
        [$status, $data, $error] = $this->get($this->baseUrl . '/api/v3/lego/parts/?inc_part_details=1&inc_color_details=0&page_size=20&bricklink_id=' . rawurlencode($bricklink));
        if ($status !== 'ok') {
            return ['status' => $status, 'parts' => [], 'error' => $error];
        }
        return ['status' => 'ok', 'parts' => self::partsWithIds($data), 'error' => ''];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, list<string>> Rebrickable part => its BrickLink numbers
     */
    private static function partsWithIds(array $data): array
    {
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
        return $parts;
    }

    /**
     * Several parts in one request (#194): `lego/parts/?part_nums=3001,3002`, with the part details whose
     * `external_ids` give every BrickLink number. Numbers Rebrickable does not know are missing from the answer.
     *
     * @param list<string> $partNums at most 100
     * @return array{status: string, parts: array<string, list<string>>, error: string}
     */
    public function partsByNumbers(array $partNums): array
    {
        $partNums = array_values(array_filter(array_slice($partNums, 0, 100), static fn (string $n): bool => preg_match(PartNumbers::NUMBER, $n) === 1));
        if ($partNums === []) {
            return ['status' => 'ok', 'parts' => [], 'error' => ''];
        }
        [$status, $data, $error] = $this->get($this->baseUrl . '/api/v3/lego/parts/?inc_part_details=1&inc_color_details=0&page_size=100&part_nums=' . rawurlencode(implode(',', $partNums)));
        return $status === 'ok' ? ['status' => 'ok', 'parts' => self::partsWithIds($data), 'error' => ''] : ['status' => $status, 'parts' => [], 'error' => $error];
    }

    /** @return array{0: string, 1: array<string, mixed>, 2: string} status, data, error */
    private function get(string $url): array
    {
        $waited = 0;
        $throttled = 0;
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
                $seconds = (preg_match('/available in (\d+) second/', (string) ($data['detail'] ?? ''), $m) ? (int) $m[1] + 1 : 60) * (2 ** $throttled);
                if (++$throttled > self::MAX_THROTTLED || $waited + $seconds > $this->maxWait) {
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

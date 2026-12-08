<?php

declare(strict_types=1);

namespace Studstash\SourceSim;

/**
 * A fake Rebrickable API v3 for part lookups (#142, #162, #194), below /api/v3/. There is no MOC endpoint:
 * Rebrickable's terms forbid automating MOC data, so the app never calls one (a call answers 404):
 *  - GET lego/parts/?bricklink_id=…: 973pb0001c01 is 973c01, any other number none (#142);
 *  - GET lego/parts/?bricklink_id=…&inc_part_details=1: the parts under a BrickLink number (#162), with
 *    `external_ids`; the number errbl1 answers 500, a number nobody has answers an empty list;
 *  - GET lego/parts/?part_nums=3001,3002&inc_part_details=1: several parts in one request (#194).
 * Every call needs `Authorization: key sim-key`, else 401. A request with ?key= is refused (400): the key
 * belongs in the header. `part_nums=429` answers 429 ("Expected available in 1 seconds.") once per marker file.
 */
final class RebrickableApiSim
{
    public const KEY = 'sim-key';

    /** BrickLink number => Rebrickable part; a part's external_ids list every BrickLink number it has */
    private const BRICKLINK = ['3001old' => '3001', '973px5' => '973c01', '3001' => '3001'];

    public function __construct(private readonly string $markerDir = '')
    {
    }

    /** Where the 429 marker lives; tests delete it to see the 429 again. */
    public function marker(): string
    {
        return ($this->markerDir !== '' ? $this->markerDir : sys_get_temp_dir()) . '/studstash-sim-rebrickable-429';
    }

    /**
     * @param array<string, string> $headers
     * @return array{0: int, 1: string, 2: string, 3?: array<string, string>}|null null: not an API path
     */
    public function handle(string $uri, string $base, array $headers): ?array
    {
        $path = (string) parse_url($uri, PHP_URL_PATH);
        if (!str_starts_with($path, '/api/v3/')) {
            return null;
        }
        if ((array_change_key_case($headers)['authorization'] ?? '') !== 'key ' . self::KEY) {
            return self::json(401, ['detail' => 'Invalid token.']);
        }
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $page = max(1, (int) ($query['page'] ?? 1));
        // BrickLink numbers of the photo suggestions (#142): one printed torso maps to the plain one
        if ($path === '/api/v3/lego/parts/' && !isset($query['inc_part_details'])) {
            $rows = ($query['bricklink_id'] ?? '') === '973pb0001c01' ? [['part_num' => '973c01', 'name' => 'Minifig Torso', 'part_cat_id' => 60]] : [];
            return $this->page($rows, 1, 1000, "$base$path");
        }
        if (isset($query['key'])) {
            return self::json(400, ['detail' => 'The key belongs in the Authorization header']);
        }
        if ($path === '/api/v3/lego/parts/' && isset($query['part_nums'])) {
            if ($query['part_nums'] === '429' && !is_file($this->marker())) {
                touch($this->marker());
                return self::json(429, ['detail' => 'Request was throttled. Expected available in 1 seconds.']);
            }
            $results = [];
            foreach (array_unique(explode(',', (string) $query['part_nums'])) as $part) {
                if (in_array($part, self::BRICKLINK, true)) {
                    $results[] = ['part_num' => $part, 'name' => "Part $part", 'external_ids' => ['BrickLink' => array_map('strval', array_keys(array_filter(self::BRICKLINK, fn (string $p): bool => $p === $part)))]];
                }
            }
            return self::json(200, ['count' => count($results), 'next' => null, 'previous' => null, 'results' => $results]);
        }
        if ($path === '/api/v3/lego/parts/' && isset($query['bricklink_id'])) {
            $bl = (string) $query['bricklink_id'];
            if ($bl === 'errbl1') {
                return self::json(500, ['detail' => 'Server error']);
            }
            $part = self::BRICKLINK[$bl] ?? null;
            $results = $part === null ? [] : [['part_num' => $part, 'name' => "Part $part", 'external_ids' => ['BrickLink' => array_map('strval', array_keys(array_filter(self::BRICKLINK, fn (string $p): bool => $p === $part)))]]];
            return self::json(200, ['count' => count($results), 'next' => null, 'previous' => null, 'results' => $results]);
        }
        return self::json(404, ['detail' => 'Not found.']);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{0: int, 1: string, 2: string}
     */
    private function page(array $rows, int $page, int $size, string $url): array
    {
        $count = count($rows);
        return self::json(200, [
            'count' => $count,
            'next' => $page * $size < $count ? "$url?page=" . ($page + 1) : null,
            'previous' => $page > 1 ? "$url?page=" . ($page - 1) : null,
            'results' => array_slice($rows, ($page - 1) * $size, $size),
        ]);
    }

    /** @param array<string, mixed> $data @return array{0: int, 1: string, 2: string} */
    private static function json(int $status, array $data): array
    {
        return [$status, 'application/json', (string) json_encode($data, JSON_UNESCAPED_SLASHES)];
    }
}

<?php

declare(strict_types=1);

namespace Studstash\SourceSim;

/**
 * A fake Rebrickable API v3 for the MOCs of the Build tab (#144), below /api/v3/:
 *  - GET lego/parts/?bricklink_id=…: 973pb0001c01 is 973c01, any other number none (#142);
 *  - GET lego/sets/{set_num}/alternates/: the MOCs that use a set's parts, paginated like the real
 *    API ({count, next, previous, results}); 30640-1 has two pages (page_size 1);
 *  - GET lego/parts/?bricklink_id=…&inc_part_details=1: the parts under a BrickLink number (#162), with
 *    `external_ids`; the number errbl1 answers 500, a number nobody has answers an empty list;
 * Every call needs `Authorization: key sim-key`, else 401. The alternates of 429-1 answer 429
 * ("Expected available in 1 seconds.") once per marker file, then its list. Unknown sets answer 404; the
 * alternates of error-1 answer 500. A MOC's parts list is not simulated: the real API answers 403 for
 * ordinary keys (#178), so the app never asks for it.
 */
final class RebrickableApiSim
{
    public const KEY = 'sim-key';

    /** set_num => MOCs: moc_num, name, year, num_parts, designer */
    private const ALTERNATES = [
        '31099-1' => [
            ['MOC-1001', 'Tiny Tower', 2020, 6, 'Sim Designer'],
            ['MOC-1002', 'Yellow Racer', 2021, 9, 'Another Builder'],
        ],
        '30640-1' => [
            ['MOC-1003', 'Little Robot', 2019, 4, 'Sim Designer'],
            ['MOC-1004', 'Big Castle', 2023, 400, 'Castle Fan'],
        ],
        '7696-1' => [],
        '429-1' => [['MOC-1006', 'Slow Boat', 2022, 30, 'Sim Designer']],
        // the screenshots' collection
        '6080-1' => [['MOC-1005', 'Castle Gate', 2024, 16, 'Castle Fan'], ['MOC-1002', 'Yellow Racer', 2021, 9, 'Another Builder']],
        '10001-1' => [['MOC-1001', 'Tiny Tower', 2020, 6, 'Sim Designer']],
        '10002-1' => [],
    ];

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
        if ($path === '/api/v3/lego/sets/error-1/alternates/') {
            return self::json(500, ['detail' => 'Server error']);
        }
        if (preg_match('#^/api/v3/lego/sets/([\w.-]+)/alternates/$#', $path, $m) && isset(self::ALTERNATES[$m[1]])) {
            if ($m[1] === '429-1' && !is_file($this->marker())) {
                touch($this->marker());
                return self::json(429, ['detail' => 'Request was throttled. Expected available in 1 seconds.']);
            }
            $rows = array_map(fn (array $a): array => [
                'set_num' => $a[0], 'name' => $a[1], 'year' => $a[2], 'theme_id' => 0, 'num_parts' => $a[3],
                'moc_img_url' => "$base/media/mocs/{$a[0]}.jpg", 'moc_url' => "https://rebrickable.com/mocs/{$a[0]}/",
                'designer_name' => $a[4], 'designer_url' => 'https://rebrickable.com/users/' . rawurlencode($a[4]) . '/mocs/',
            ], self::ALTERNATES[$m[1]]);
            // two pages for one set, to follow "next"
            $size = $m[1] === '30640-1' ? 1 : 1000;
            return $this->page($rows, $page, $size, "$base$path");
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

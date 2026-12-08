<?php

declare(strict_types=1);

namespace Studstash\SourceSim;

/**
 * A fake Rebrickable API v3 for the MOCs of the Build tab (#144), below /api/v3/:
 *  - GET lego/sets/{set_num}/alternates/: the MOCs that use a set's parts, paginated like the real
 *    API ({count, next, previous, results}); 30640-1 has two pages (page_size 1);
 *  - GET lego/mocs/{moc_num}/parts/: a MOC's parts list.
 * Every call needs `Authorization: key sim-key`, else 401. MOC-429 answers 429 ("Expected available
 * in 1 seconds.") once per marker file, then its parts. Unknown sets and MOCs answer 404; the
 * alternates of error-1 answer 500; the parts of MOC-403 answer 403 (a list Rebrickable does not share).
 */
final class RebrickableApiSim
{
    public const KEY = 'sim-key';

    /** set_num => MOCs: moc_num, name, year, num_parts, designer */
    private const ALTERNATES = [
        '31099-1' => [
            ['MOC-1001', 'Tiny Tower', 2020, 6, 'Sim Designer'],
            ['MOC-1002', 'Yellow Racer', 2021, 9, 'Another Builder'],
            ['MOC-429', 'Slow Boat', 2022, 3, 'Sim Designer'],
            ['MOC-403', 'Premium Plane', 2024, 50, 'Paid Designer'],
        ],
        '30640-1' => [
            ['MOC-1003', 'Little Robot', 2019, 4, 'Sim Designer'],
            ['MOC-1004', 'Big Castle', 2023, 400, 'Castle Fan'],
        ],
        '7696-1' => [],
        // the screenshots' collection
        '6080-1' => [['MOC-1005', 'Castle Gate', 2024, 16, 'Castle Fan'], ['MOC-1002', 'Yellow Racer', 2021, 9, 'Another Builder']],
        '10001-1' => [['MOC-1001', 'Tiny Tower', 2020, 6, 'Sim Designer']],
        '10002-1' => [],
    ];

    /** moc_num => list of [part, colour id, quantity, spare] */
    private const PARTS = [
        'MOC-1001' => [['3001', 14, 2, false], ['3023', 1, 4, false], ['3024', 1, 1, true]],
        'MOC-1002' => [['3001', 14, 2, false], ['3003', 15, 3, false], ['3001', 4, 4, false]],
        'MOC-429' => [['3023', 71, 2, false], ['3024', 1, 1, false]],
        'MOC-1003' => [['3001', 0, 4, false]],
        'MOC-1004' => [['3001', 4, 400, false]],
        'MOC-1005' => [['3001', 4, 8, false], ['3023', 0, 4, false], ['4073', 14, 4, false]],
    ];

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
        if ($path === '/api/v3/lego/sets/error-1/alternates/') {
            return self::json(500, ['detail' => 'Server error']);
        }
        if (preg_match('#^/api/v3/lego/sets/([\w.-]+)/alternates/$#', $path, $m) && isset(self::ALTERNATES[$m[1]])) {
            $rows = array_map(fn (array $a): array => [
                'set_num' => $a[0], 'name' => $a[1], 'year' => $a[2], 'theme_id' => 0, 'num_parts' => $a[3],
                'moc_img_url' => "$base/media/mocs/{$a[0]}.jpg", 'moc_url' => "https://rebrickable.com/mocs/{$a[0]}/",
                'designer_name' => $a[4], 'designer_url' => 'https://rebrickable.com/users/' . rawurlencode($a[4]) . '/mocs/',
            ], self::ALTERNATES[$m[1]]);
            // two pages for one set, to follow "next"
            $size = $m[1] === '30640-1' ? 1 : 1000;
            return $this->page($rows, $page, $size, "$base$path");
        }
        if ($path === '/api/v3/lego/mocs/MOC-403/parts/') {
            return self::json(403, ['detail' => 'You do not have permission to perform this action.']);
        }
        if (preg_match('#^/api/v3/lego/mocs/([\w.-]+)/parts/$#', $path, $m) && isset(self::PARTS[$m[1]])) {
            if ($m[1] === 'MOC-429' && !is_file($this->marker())) {
                touch($this->marker());
                return self::json(429, ['detail' => 'Request was throttled. Expected available in 1 seconds.']);
            }
            $rows = array_map(fn (array $p): array => [
                'id' => 1, 'inv_part_id' => 1,
                'part' => ['part_num' => $p[0], 'name' => "Part {$p[0]}", 'part_cat_id' => 11, 'part_img_url' => null],
                'color' => ['id' => $p[1], 'name' => "Colour {$p[1]}", 'rgb' => '000000', 'is_trans' => false],
                'set_num' => $m[1], 'quantity' => $p[2], 'is_spare' => $p[3], 'element_id' => null, 'num_sets' => 1,
            ], self::PARTS[$m[1]]);
            return $this->page($rows, $page, 1000, "$base$path");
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

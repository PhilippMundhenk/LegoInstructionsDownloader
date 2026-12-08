<?php

declare(strict_types=1);

namespace Studstash\SourceSim;

/**
 * A fake Brickognize (#142): `POST [/<mode>]/predict/parts/` with a `query_image` file answers like
 * api.brickognize.com, with BrickLink numbers and categories. It cannot see the picture, so it
 * answers every crop with one item per region and the app keeps the one whose category fits:
 * hair 88283 (not in the synthetic catalog), head 3626c, torso 973pb0001c01 (Rebrickable's 973c01,
 * found only with an API key), legs 970c00 and a brick 3001 (no minifigure accessory).
 * Modes: /poor/ low scores, /broken/ HTTP 500, /busy/ HTTP 429, /junk/ not JSON, /slow/ answers
 * after 3 s. A request without a picture answers 422 as the real API does.
 */
final class BrickognizeSim
{
    public const SLOW_S = 3;

    private const ITEMS = [
        ['88283', 'Minifigure, Hair Mid-Length Tousled with Center Part', 'Minifigure, Hair', 0.62],
        ['3626c', 'Minifigure, Head (Plain) - Hollow Stud', 'Minifigure, Head', 0.81],
        ['973pb0001c01', 'Torso Sample Knight Pattern / Red Arms / Yellow Hands', 'Minifigure, Torso Assembly, Decor.', 0.84],
        ['970c00', 'Hips and Legs Plain', 'Minifigure, Legs', 0.79],
        ['3001', 'Brick 2 x 4', 'Brick', 0.41],
    ];

    /** @return array{0: int, 1: string, 2: string}|null null: not a Brickognize path */
    public function handle(string $method, string $uri, string $body): ?array
    {
        $path = (string) parse_url($uri, PHP_URL_PATH);
        if (!preg_match('#^/(?:(poor|broken|busy|junk|slow)/)?predict/parts/$#', $path, $m)) {
            return null;
        }
        if ($method !== 'POST') {
            return self::json(405, ['detail' => 'Method Not Allowed']);
        }
        if (!str_contains($body, 'name="query_image"')) {
            return self::json(422, ['detail' => [['loc' => ['body', 'query_image'], 'msg' => 'Field required', 'type' => 'missing']]]);
        }
        $mode = $m[1] ?? '';
        if ($mode === 'slow') {
            sleep(self::SLOW_S);
        }
        return match ($mode) {
            'broken' => self::json(500, ['detail' => 'Internal Server Error']),
            'busy' => self::json(429, ['detail' => 'Too Many Requests']),
            'junk' => [200, 'text/html', '<html>maintenance</html>'],
            default => self::json(200, [
                'listing_id' => 'qry-sim',
                'bounding_box' => ['left' => 0, 'upper' => 0, 'right' => 100, 'lower' => 100, 'image_width' => 100, 'image_height' => 100, 'score' => 0.9],
                'items' => array_map(fn (array $i): array => [
                    'id' => $i[0], 'name' => $i[1], 'img_url' => "https://example.invalid/{$i[0]}.webp",
                    'external_sites' => [['name' => 'bricklink', 'url' => "https://www.bricklink.com/v2/catalog/catalogitem.page?P={$i[0]}"]],
                    'category' => $i[2], 'type' => 'part', 'score' => $mode === 'poor' ? round($i[3] / 3, 2) : $i[3],
                ], self::ITEMS),
            ]),
        };
    }

    /** @param array<string, mixed> $data @return array{0: int, 1: string, 2: string} */
    private static function json(int $status, array $data): array
    {
        return [$status, 'application/json', (string) json_encode($data, JSON_UNESCAPED_SLASHES)];
    }
}

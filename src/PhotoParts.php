<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Part suggestions from a loose minifigure's photo (#142, docs/adr/0007-photo-part-suggestions.md).
 * The browser cuts the photo into regions (hair/headgear, head, torso, legs, accessory); each crop
 * comes here and goes to Brickognize (`POST <base_url>/predict/parts/`), only when the feature is
 * switched on in config.json. Brickognize answers with BrickLink numbers: an answer is kept when its
 * category fits the region, becomes a catalog part by the same number or by Rebrickable's
 * `bricklink_id` lookup (with the user's key, cached in photo-parts/bricklink.tsv), and gets the
 * colour the part exists in that is nearest to the crop's average colour.
 */
final class PhotoParts
{
    public const REGIONS = ['hair', 'head', 'torso', 'legs', 'accessory'];
    public const MAX_BYTES = 2 * 1024 * 1024;
    /** Below this best score a region's answer counts as poor: the fallback links are shown. */
    public const POOR = 0.5;

    /** BrickLink's category names per region (Brickognize's `category`). */
    private const BRICKLINK = [
        'hair' => '/hair|headgear/i',
        'head' => '/^minifigure, head(?!gear)/i',
        'torso' => '/torso|upper body/i',
        'legs' => '/legs|lower body|hips/i',
    ];

    /** Rebrickable's category names per region (normalized words). */
    private const REBRICKABLE = [
        'hair' => '/headwear|hair/',
        'head' => '/minifig head(?!wear)/',
        'torso' => '/upper body|torso/',
        'legs' => '/lower body|hipwear|legs/',
        'accessory' => '/minifig.*(accessor|weapon|tool|shield|neckwear)/',
    ];

    private float $last = 0.0;

    /** @param ?\Closure(float): void $sleep waits that many seconds (tests pass a fake) */
    public function __construct(
        private readonly string $dataDir,
        private readonly Catalog $catalog,
        private readonly bool $enabled,
        private readonly string $baseUrl,
        private readonly int $timeout = 20,
        private readonly int $delayMs = 1000,
        private readonly ?RebrickableApi $rebrickable = null,
        private readonly ?\Closure $sleep = null,
    ) {
    }

    public static function fromConfig(Config $config, Catalog $catalog): self
    {
        $base = rtrim((string) $config->get('photo_parts', 'base_url'), '/');
        $key = (string) $config->get('rebrickable', 'api_key');
        return new self(
            $config->dataDir,
            $catalog,
            (bool) $config->get('photo_parts', 'enabled'),
            preg_match('#^https?://[^\s/]+(/[^\s]*)?$#', $base) ? $base : (string) Config::DEFAULTS['photo_parts']['base_url'],
            max(1, (int) $config->get('photo_parts', 'timeout')),
            max(0, (int) $config->get('photo_parts', 'delay_ms')),
            $key !== '' ? RebrickableApi::fromConfig($config) : null,
        );
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /** The host the crops go to, for the note in the panel. */
    public function host(): string
    {
        return (string) parse_url($this->baseUrl, PHP_URL_HOST);
    }

    /**
     * Suggestions for one region of a photo.
     *
     * @param string $image the crop, JPEG or PNG
     * @param string $rgb the crop's average colour, six hex digits, or empty
     * @return array{ok: bool, error?: string, kind?: string, region?: string, poor?: bool,
     *   suggestions?: list<array{part: string, name: string, color: ?string, color_name: string, score: float}>,
     *   names?: list<array{name: string, score: float}>}
     */
    public function suggest(string $region, string $image, string $rgb): array
    {
        if (!in_array($region, self::REGIONS, true)) {
            return ['ok' => false, 'error' => 'Unknown region', 'kind' => 'invalid'];
        }
        if ($image === '' || strlen($image) > self::MAX_BYTES || !in_array(PartImages::type($image), ['image/jpeg', 'image/png'], true)) {
            return ['ok' => false, 'error' => 'The picture must be a JPEG or PNG of at most 2 MB', 'kind' => 'invalid'];
        }
        $rgb = preg_match('/^[0-9a-f]{6}$/i', $rgb) ? strtolower($rgb) : '';
        [$status, $items, $error] = $this->predict($region, $image);
        if ($status !== 'ok') {
            return ['ok' => false, 'error' => $error, 'kind' => $status];
        }
        $suggestions = [];
        $names = [];
        $best = 0.0;
        foreach ($items as $item) {
            $id = (string) ($item['id'] ?? '');
            $category = (string) ($item['category'] ?? '');
            $score = round(max(0.0, min(1.0, (float) ($item['score'] ?? 0))), 2);
            if ($id === '' || ($item['type'] ?? 'part') !== 'part' || !self::fitsBrickLink($region, $category)) {
                continue;
            }
            $best = max($best, $score);
            $found = false;
            foreach ($this->catalogParts($id, $region) as $part) {
                if (isset($suggestions[$part['part_num']])) {
                    continue;
                }
                $color = $this->nearestColor($part['part_num'], $rgb);
                $suggestions[$part['part_num']] = [
                    'part' => $part['part_num'], 'name' => $part['name'], 'score' => $score,
                    'color' => $color['id'] ?? null, 'color_name' => $color['name'] ?? '',
                ];
                $found = true;
            }
            if (!$found && count($names) < 3) {
                $names[] = ['name' => mb_substr(Meta::clean((string) ($item['name'] ?? $id)), 0, 120), 'score' => $score];
            }
        }
        return [
            'ok' => true,
            'region' => $region,
            'poor' => $suggestions === [] || $best < self::POOR,
            'suggestions' => array_slice(array_values($suggestions), 0, 5),
            'names' => $names,
        ];
    }

    /** True when a BrickLink category belongs to the region; an accessory is anything but a body part. */
    public static function fitsBrickLink(string $region, string $category): bool
    {
        if ($region === 'accessory') {
            foreach (self::BRICKLINK as $pattern) {
                if (preg_match($pattern, $category)) {
                    return false;
                }
            }
            return true;
        }
        return isset(self::BRICKLINK[$region]) && preg_match(self::BRICKLINK[$region], $category) === 1;
    }

    /** True when a Rebrickable category name belongs to the region. */
    public static function fitsCategory(string $region, string $name): bool
    {
        return isset(self::REBRICKABLE[$region]) && preg_match(self::REBRICKABLE[$region], TextMatch::normalize($name)) === 1;
    }

    /**
     * The catalog parts a BrickLink number stands for, in the region's categories.
     *
     * @return list<array{part_num: string, name: string, cat_id: string, material: string}>
     */
    private function catalogParts(string $bricklinkId, string $region): array
    {
        $nums = $this->catalog->part($bricklinkId) !== null ? [$bricklinkId] : $this->lookup($bricklinkId);
        $categories = $this->catalog->categories();
        return array_values(array_filter(
            $this->catalog->parts($nums),
            fn (array $p): bool => self::fitsCategory($region, $categories[$p['cat_id']] ?? ''),
        ));
    }

    /** @return list<string> Rebrickable's numbers for a BrickLink number: from the cache, else asked with the user's key */
    private function lookup(string $bricklinkId): array
    {
        if ($this->rebrickable === null || !preg_match('/^[A-Za-z0-9._-]{1,40}$/', $bricklinkId)) {
            return [];
        }
        $file = $this->dataDir . '/photo-parts/bricklink.tsv';
        $cache = [];
        foreach (@file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $f = explode("\t", $line);
            $cache[$f[0]] = $f[1] ?? '';
        }
        if (!array_key_exists($bricklinkId, $cache)) {
            $r = $this->rebrickable->byBrickLink($bricklinkId);
            if ($r['status'] !== 'ok') {
                return [];
            }
            $cache[$bricklinkId] = implode(',', $r['parts']);
            @mkdir(dirname($file), 0777, true);
            $lines = '';
            foreach ($cache as $id => $parts) {
                $lines .= "$id\t$parts\n";
            }
            AtomicFile::write($file, $lines);
        }
        return $cache[$bricklinkId] === '' ? [] : explode(',', $cache[$bricklinkId]);
    }

    /** @return ?array{id: string, name: string} the colour the part exists in nearest to the crop's colour */
    private function nearestColor(string $part, string $rgb): ?array
    {
        $all = array_filter($this->catalog->colors(), fn (array $c): bool => (int) $c['id'] >= 0 && preg_match('/^[0-9a-f]{6}$/i', $c['rgb']) === 1);
        $known = array_intersect_key($all, array_flip($this->catalog->partColors($part)));
        $candidates = $known !== [] ? $known : $all;
        if (count($known) === 1) {
            $only = reset($known);
            return ['id' => $only['id'], 'name' => $only['name']];
        }
        if ($rgb === '' || $candidates === []) {
            return null;
        }
        $want = array_map('hexdec', str_split($rgb, 2));
        $best = null;
        $bestDistance = PHP_INT_MAX;
        foreach ($candidates as $c) {
            $have = array_map('hexdec', str_split($c['rgb'], 2));
            $distance = ($want[0] - $have[0]) ** 2 + ($want[1] - $have[1]) ** 2 + ($want[2] - $have[2]) ** 2 + ($c['is_trans'] ? 10000 : 0);
            if ($distance < $bestDistance) {
                $bestDistance = $distance;
                $best = ['id' => $c['id'], 'name' => $c['name']];
            }
        }
        return $best;
    }

    /**
     * One request to Brickognize, at most one per delay_ms for the whole installation.
     *
     * @return array{0: string, 1: list<array<string, mixed>>, 2: string} status (ok, timeout, busy, error), items, error
     */
    private function predict(string $region, string $image): array
    {
        $lock = Lock::acquire($this->dataDir, 'photo-parts');
        $this->pace();
        $ch = curl_init($this->baseUrl . '/predict/parts/');
        $type = PartImages::type($image);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => ['query_image' => new \CURLStringFile($image, $region . ($type === 'image/png' ? '.png' : '.jpg'), $type)],
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => $this->timeout,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_USERAGENT => 'Studstash (+' . Config::PROJECT_URL . ')',
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($ch);
        curl_close($ch);
        $this->stamp();
        $lock?->release();
        $data = json_decode(is_string($body) ? $body : '', true);
        return match (true) {
            $errno === CURLE_OPERATION_TIMEDOUT => ['timeout', [], "Brickognize did not answer within {$this->timeout} s"],
            $code === 0 => ['error', [], 'Brickognize could not be reached'],
            $code === 429 => ['busy', [], 'Brickognize is busy. Try again in a minute.'],
            $code !== 200 => ['error', [], "Brickognize answered HTTP $code"],
            !is_array($data) || !is_array($data['items'] ?? null) => ['error', [], 'Brickognize sent an answer that is not understood'],
            default => ['ok', array_values(array_filter($data['items'], 'is_array')), ''],
        };
    }

    /** Waits until delay_ms have passed since the last request (stamped in photo-parts/last). */
    private function pace(): void
    {
        $last = (float) @file_get_contents($this->dataDir . '/photo-parts/last');
        $wait = $last + $this->delayMs / 1000 - microtime(true);
        if ($wait > 0) {
            ($this->sleep ?? static fn (float $s) => usleep((int) ($s * 1e6)))(min($wait, $this->delayMs / 1000));
        }
    }

    private function stamp(): void
    {
        @mkdir($this->dataDir . '/photo-parts', 0777, true);
        @file_put_contents($this->dataDir . '/photo-parts/last', sprintf('%.3f', microtime(true)));
    }
}

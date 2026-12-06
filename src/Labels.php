<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Labels for storage bins (#45) and set boxes (#35), an optional feature that is off by default
 * (`labeler.enabled` in config.json, STUDSTASH_LABELER_ENABLED). With `labeler.url` the labels are
 * printed through a Labeler (github.com/PhilippMundhenk/labeler, LabelerClient); without it, and
 * always as a fallback, they come as a PDF sheet (LabelSheet). When the feature is off, no page shows
 * anything about labels and label-api.php answers 404.
 *
 * A label is a title, up to three lines and an optional picture (a URL of this app).
 */
final class Labels
{
    public const MAX_LINES = 3;

    public function __construct(
        public readonly bool $enabled,
        public readonly string $url = '',
        public readonly string $token = '',
        public readonly string $printer = '',
    ) {
    }

    public static function fromConfig(Config $config): self
    {
        $url = rtrim(trim((string) $config->get('labeler', 'url')), '/');
        $printer = trim((string) $config->get('labeler', 'printer'));
        return new self(
            $config->get('labeler', 'enabled') === true,
            preg_match('#^https?://[^\s/]+(/\S*)?$#', $url) ? $url : '',
            trim((string) $config->get('labeler', 'token')),
            preg_match('/^[A-Za-z0-9._-]{1,64}$/', $printer) ? $printer : '',
        );
    }

    /** Whether labels can be sent to a Labeler (else only the PDF sheet). */
    public function canPrint(): bool
    {
        return $this->enabled && $this->url !== '';
    }

    /**
     * The label of a bin, null when it does not exist.
     *
     * @return ?array{title: string, lines: list<string>, image: ?string}
     */
    public static function forBin(Bins $bins, Catalog $catalog, string $slug): ?array
    {
        $bin = $bins->all()[$slug] ?? null;
        if ($bin === null) {
            return null;
        }
        $colors = $catalog->colors();
        $categories = $catalog->categories();
        $partNums = [];
        foreach ($bin['rules'] as $rule) {
            if ($rule['type'] === 'part') {
                $partNums[] = explode(' ', $rule['value'])[0];
            }
        }
        $parts = $catalog->parts($partNums);
        $contents = [];
        $image = null;
        foreach ($bin['rules'] as $rule) {
            [$what, $color] = array_pad(explode(' ', $rule['value'], 2), 2, null);
            $in = $color !== null ? ' ' . ($colors[$color]['name'] ?? $color) : '';
            $contents[] = match ($rule['type']) {
                'part' => trim($what . ' ' . ($parts[$what]['name'] ?? '')) . $in,
                'category' => ($categories[$what] ?? $what) . $in,
                'color' => $colors[$what]['name'] ?? $what,
                default => '…',
            };
            if ($image === null && $rule['type'] === 'part' && $color !== null) {
                $image = 'part-image.php?part=' . rawurlencode($what) . '&color=' . rawurlencode($color);
            }
        }
        $lines = array_values(array_filter([$bin['location'], implode(', ', $contents), $bin['note']], fn (string $l): bool => $l !== ''));
        return ['title' => $bin['name'], 'lines' => array_slice($lines, 0, self::MAX_LINES), 'image' => $image];
    }

    /**
     * The label of a set box, null when the set does not exist.
     *
     * @return ?array{title: string, lines: list<string>, image: ?string}
     */
    public static function forSet(Library $library, string $rawId): ?array
    {
        $id = SetId::parse($rawId);
        $dir = $id === null ? null : $library->dirOf($id);
        $info = $dir === null ? null : $library->info($dir, $id);
        if ($info === null) {
            return null;
        }
        $meta = $library->meta((string) $dir, $id);
        $tags = $meta === null ? [] : array_values(Tags::ofMeta($meta));
        $lines = array_values(array_filter([$info['title'], $info['brand'] === 'lego' ? '' : $info['brand_name'], implode(' · ', $tags)], fn (string $l): bool => $l !== ''));
        return ['title' => '#' . $info['number'], 'lines' => array_slice($lines, 0, self::MAX_LINES), 'image' => $info['image']];
    }
}

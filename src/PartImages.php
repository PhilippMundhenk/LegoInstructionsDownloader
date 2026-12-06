<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Part pictures for the parts page (public/part-image.php): the catalog names the picture of a part
 * in a colour; it is fetched once into cache/part-images/ and served from there, so the browser only
 * ever talks to Studstash. A picture that cannot be fetched is not asked for again for a week.
 */
final class PartImages
{
    /** A picture that does not exist is not asked for again for a week… */
    private const RETRY = 7 * 86400;
    /** …one that failed for a passing reason (no answer, HTTP 429 or 5xx) after an hour (#119). */
    private const RETRY_TRANSIENT = 3600;
    /** At most this many pictures are fetched from the CDN at the same time (#118). */
    public const SLOTS = 4;
    /** How long a request waits for a free slot before it answers 503 (the browser tries later). */
    public const WAIT_MS = 8000;

    public function __construct(
        private readonly string $dataDir,
        private readonly Catalog $catalog,
        private readonly HttpClient $http,
        private readonly Log $log,
        private readonly int $waitMs = self::WAIT_MS,
        /** where LDraw renders of parts live when the catalog has no URL, e.g. https://cdn.rebrickable.com (#119) */
        private readonly string $cdnBase = '',
    ) {
    }

    /** @param array<string, mixed> $get the query: part and color, or fig (a catalog minifigure, #31) */
    public function respond(array $get): Response
    {
        $part = (string) ($get['part'] ?? '');
        $color = (string) ($get['color'] ?? '');
        if (isset($get['set'])) {
            // a catalog set's picture, for the sets that can be built (#22)
            $part = (string) $get['set'];
            $color = 'set';
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $part)) {
                return new Response(400, 'invalid set', 'text/plain');
            }
        } elseif (isset($get['fig'])) {
            $part = (string) $get['fig'];
            $color = 'fig';
            if (!preg_match('/^fig-[0-9]{6}$/', $part)) {
                return new Response(400, 'invalid minifigure', 'text/plain');
            }
        } elseif (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $part) || !preg_match('/^-?[0-9]{1,6}$/', $color)) {
            return new Response(400, 'invalid part or colour', 'text/plain');
        }
        $dir = $this->dataDir . '/cache/part-images';
        $file = $dir . '/' . sha1("$part\t$color");
        clearstatcache(true, "$file.none");
        $retry = @file_get_contents("$file.none") === 'transient' ? self::RETRY_TRANSIENT : self::RETRY;
        if (is_file("$file.none") && time() - (int) filemtime("$file.none") < $retry) {
            return new Response(404, 'no picture', 'text/plain');
        }
        if (is_file("$file.img")) {
            $body = (string) file_get_contents("$file.img");
        } else {
            $slot = $this->slot($this->waitMs);
            if ($slot === null) {
                return new Response(503, 'busy, try again', 'text/plain', ['Retry-After: 5']);
            }
            try {
                // another request may have fetched it while this one waited
                $body = is_file("$file.img") ? (string) file_get_contents("$file.img") : $this->fetch($part, $color, $dir, $file);
            } finally {
                $slot->release();
            }
        }
        $type = $body === null ? null : self::type($body);
        return $type === null ? new Response(404, 'no picture', 'text/plain') : new Response(200, $body, $type);
    }

    /** image/png, image/jpeg, image/gif or image/webp by the first bytes, null for anything else. */
    public static function type(string $body): ?string
    {
        return match (true) {
            str_starts_with($body, "\x89PNG") => 'image/png',
            str_starts_with($body, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($body, 'GIF8') => 'image/gif',
            str_starts_with($body, 'RIFF') && substr($body, 8, 4) === 'WEBP' => 'image/webp',
            default => null,
        };
    }

    /** One of the SLOTS fetch slots, waiting up to $waitMs for one to come free; null when none did. */
    public function slot(int $waitMs = self::WAIT_MS): ?Lock
    {
        $until = microtime(true) + $waitMs / 1000;
        do {
            for ($i = 0; $i < self::SLOTS; $i++) {
                $lock = Lock::acquire($this->dataDir, "part-image-$i", false);
                if ($lock !== null) {
                    return $lock;
                }
            }
            usleep(100000);
        } while (microtime(true) < $until);
        return null;
    }

    /**
     * The URLs to try for a picture, in order (#119): the catalog's URL; for a part on Rebrickable's
     * CDN also its thumbnail (/media/thumbs/…/250x250p.jpg), which exists for elements whose full
     * picture is gone; then Rebrickable's LDraw render of the part in that colour.
     *
     * @return list<string>
     */
    public static function candidates(?string $url, string $part, string $color, string $cdnBase): array
    {
        $out = [];
        $origin = rtrim($cdnBase, '/');
        if ($url !== null && preg_match('#^https?://#', $url)) {
            $out[] = $url;
            // the CDN may sit below a path (a mirror, the simulator)
            if (preg_match('#^(https?://[^/]+(?:/[^?\#]*?)?)/media/(parts/[^?\#]+\.(jpg|png))$#i', $url, $m)) {
                $out[] = "{$m[1]}/media/thumbs/{$m[2]}/250x250p.{$m[3]}";
                $origin = $m[1];
            }
        }
        if (preg_match('#^https?://[^/\s]+(/\S*)?$#', $origin) && preg_match('/^-?[0-9]{1,6}$/', $color)) {
            $out[] = "$origin/media/parts/ldraw/" . rawurlencode($color) . '/' . rawurlencode($part) . '.png';
        }
        return array_values(array_unique($out));
    }

    private function fetch(string $part, string $color, string $dir, string $file): ?string
    {
        $url = match ($color) {
            'fig' => ($this->catalog->minifig($part)['img_url'] ?? '') ?: null,
            'set' => ($this->catalog->set($part)['img_url'] ?? '') ?: null,
            default => $this->catalog->partImages([[$part, $color]])["$part\t$color"] ?? null,
        };
        $urls = in_array($color, ['fig', 'set'], true) ? ($url !== null && preg_match('#^https?://#', $url) ? [$url] : []) : self::candidates($url, $part, $color, $this->cdnBase);
        $transient = false;
        $why = [];
        foreach ($urls as $candidate) {
            $response = $this->http->get($candidate);
            if ($response['status'] === 200 && self::type($response['body']) !== null) {
                if (is_dir($dir) || @mkdir($dir, 0777, true)) {
                    AtomicFile::write("$file.img", $response['body']);
                    @unlink("$file.none");
                }
                return $response['body'];
            }
            $status = $response['status'];
            $transient = $transient || $status === 0 || $status === 429 || $status >= 500;
            $why[] = ($status === 0 ? ($response['error'] !== '' ? $response['error'] : 'no answer') : "HTTP $status") . " from $candidate";
        }
        if ($urls !== []) {
            $this->log->line('parts', 'no picture for ' . $this->describe($part, $color) . ': ' . implode('; ', $why) . ($transient ? ' (tried again in an hour)' : ''));
        }
        if (is_dir($dir) || @mkdir($dir, 0777, true)) {
            file_put_contents("$file.none", $transient ? 'transient' : 'missing');
        }
        return null;
    }

    /** "43722 Wedge Plate 3 x 2 Right in Lime (27)" for the log. */
    private function describe(string $part, string $color): string
    {
        if ($color === 'fig' || $color === 'set') {
            return "$color $part";
        }
        $name = $this->catalog->parts([$part])[$part]['name'] ?? '';
        $colour = $this->catalog->colors()[$color]['name'] ?? null;
        return trim("$part $name") . ' in ' . ($colour !== null ? "$colour ($color)" : "colour $color");
    }
}

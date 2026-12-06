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
    private const RETRY = 7 * 86400;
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
        if (is_file("$file.none") && time() - (int) filemtime("$file.none") < self::RETRY) {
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

    private function fetch(string $part, string $color, string $dir, string $file): ?string
    {
        $url = match ($color) {
            'fig' => ($this->catalog->minifig($part)['img_url'] ?? '') ?: null,
            'set' => ($this->catalog->set($part)['img_url'] ?? '') ?: null,
            default => $this->catalog->partImages([[$part, $color]])["$part\t$color"] ?? null,
        };
        $response = $url !== null && preg_match('#^https?://#', $url) ? $this->http->get($url) : null;
        if ($response === null || $response['status'] !== 200 || self::type($response['body']) === null) {
            if ($url !== null) {
                $this->log->line('parts', "no picture for $part in colour $color from $url");
            }
            if (is_dir($dir) || @mkdir($dir, 0777, true)) {
                @touch("$file.none");
            }
            return null;
        }
        if (is_dir($dir) || @mkdir($dir, 0777, true)) {
            AtomicFile::write("$file.img", $response['body']);
        }
        return $response['body'];
    }
}

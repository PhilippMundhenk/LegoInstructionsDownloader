<?php

declare(strict_types=1);

namespace Studstash\SourceSim;

/**
 * A fake Labeler (github.com/PhilippMundhenk/labeler, docs/API.md there) for the labels (#35):
 * `GET <prefix>/api.php?action=status` and `POST <prefix>/api.php?action=print` with a JSON body.
 * The prefix picks the behaviour:
 *  - /labeler: a ready PT-P700 with 12 mm tape (76 px);
 *  - /labeler-busy: the printer is not ready ("Cover open"), print answers 503;
 *  - /labeler-jam: printing fails with 502 ("Cutter jammed");
 *  - /labeler-token: every action needs `Authorization: Bearer sim-token`, else 401.
 * `GET <prefix>/last` answers what the last successful print got (width, height, copies).
 */
final class LabelerSim
{
    public const TAPE_PX = 76;
    public const TOKEN = 'sim-token';

    public function __construct(private readonly string $lastFile = '')
    {
    }

    /**
     * @param array<string, string> $headers
     * @return array{0: int, 1: string, 2: string}|null null: not a Labeler path
     */
    public function handle(string $method, string $uri, string $body = '', array $headers = []): ?array
    {
        $path = (string) parse_url($uri, PHP_URL_PATH);
        if (!preg_match('#^/(labeler(?:-busy|-jam|-token)?)/(api\.php|last)$#', $path, $m)) {
            return null;
        }
        [$kind, $file] = [$m[1], $m[2]];
        if ($file === 'last') {
            return [200, 'application/json', is_file($this->last()) ? (string) file_get_contents($this->last()) : '{}'];
        }
        $headers = array_change_key_case($headers);
        if ($kind === 'labeler-token' && ($headers['authorization'] ?? '') !== 'Bearer ' . self::TOKEN) {
            return self::json(401, ['error' => 'Access token required']);
        }
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        if (($query['printer'] ?? 'pt') !== 'pt') {
            return self::json(400, ['error' => 'Unknown printer']);
        }
        $ready = $kind !== 'labeler-busy';
        return match ($query['action'] ?? '') {
            'status' => $method === 'GET' ? self::json(200, [
                'app_version' => '1.0.0', 'driver' => 'ptouch', 'max_copies' => 50,
                'printer' => ['ready' => $ready, 'connected' => true, 'message' => $ready ? '' : 'Cover open', 'model' => 'PT-P700', 'media_width_mm' => 12, 'tape_px' => self::TAPE_PX, 'dpi' => 180],
            ]) : self::json(405, ['error' => 'GET required']),
            'print' => $method === 'POST' ? $this->print($kind, $body, $ready) : self::json(405, ['error' => 'POST required']),
            default => self::json(404, ['error' => 'Unknown action']),
        };
    }

    /** @return array{0: int, 1: string, 2: string} */
    private function print(string $kind, string $body, bool $ready): array
    {
        $request = json_decode($body, true);
        $png = is_array($request) && is_string($request['png'] ?? null) ? base64_decode((string) preg_replace('#^data:image/png;base64,#', '', $request['png']), true) : false;
        if (!is_string($png) || !str_starts_with($png, "\x89PNG\r\n\x1a\n") || strlen($png) < 24) {
            return self::json(400, ['error' => 'png must be a base64 PNG']);
        }
        ['w' => $width, 'h' => $height] = (array) unpack('Nw/Nh', substr($png, 16, 8));
        if ($height > self::TAPE_PX) {
            return self::json(400, ['error' => "The label is $height px high, the tape takes " . self::TAPE_PX . ' px']);
        }
        if (!$ready) {
            return self::json(503, ['error' => 'No printer ready: Cover open']);
        }
        if ($kind === 'labeler-jam') {
            return self::json(502, ['error' => 'Cutter jammed']);
        }
        $copies = (int) ($request['copies'] ?? 1);
        $answer = ['ok' => true, 'error' => null, 'output' => '', 'notes' => [], 'width_px' => $width, 'height_px' => $height, 'length_mm' => round($width / 180 * 25.4, 1), 'copies' => $copies];
        file_put_contents($this->last(), (string) json_encode($answer));
        return self::json(200, $answer);
    }

    private function last(): string
    {
        return $this->lastFile !== '' ? $this->lastFile : sys_get_temp_dir() . '/studstash-labeler-sim-last.json';
    }

    /** @param array<string, mixed> $data @return array{0: int, 1: string, 2: string} */
    private static function json(int $status, array $data): array
    {
        return [$status, 'application/json', (string) json_encode($data)];
    }
}

<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Talks to a Labeler (github.com/PhilippMundhenk/labeler, docs/API.md there) for the labels (#35):
 * `status` says whether a printer is ready and how high a label may be (`printer.tape_px`), `print`
 * sends a black-and-white PNG. The token, when set, goes as `Authorization: Bearer`; it never
 * reaches the browser. `printer=<id>` picks one of several printers.
 */
class LabelerClient
{
    public function __construct(private readonly Labels $labels, private readonly int $timeout = 30)
    {
    }

    /**
     * @return array{ok: bool, ready: bool, tape_px: int, dpi: int, model: string, message: string}
     */
    public function status(): array
    {
        [$status, $data, $error] = $this->call('GET', 'status');
        $printer = is_array($data['printer'] ?? null) ? $data['printer'] : [];
        if ($status !== 200) {
            return ['ok' => false, 'ready' => false, 'tape_px' => 0, 'dpi' => 0, 'model' => '', 'message' => $error];
        }
        return [
            'ok' => true,
            'ready' => ($printer['ready'] ?? false) === true,
            'tape_px' => max(0, (int) ($printer['tape_px'] ?? 0)),
            'dpi' => max(0, (int) ($printer['dpi'] ?? 0)),
            'model' => (string) ($printer['model'] ?? ''),
            'message' => (string) ($printer['message'] ?? ''),
        ];
    }

    /** @return array{ok: bool, status: int, error: ?string} */
    public function print(string $png, int $copies): array
    {
        [$status, , $error] = $this->call('POST', 'print', ['png' => base64_encode($png), 'copies' => $copies]);
        return ['ok' => $status === 200, 'status' => $status, 'error' => $status === 200 ? null : $error];
    }

    /**
     * @param ?array<string, mixed> $body
     * @return array{0: int, 1: array<string, mixed>, 2: string} status (0: no answer), the JSON answer, an error text
     */
    protected function call(string $method, string $action, ?array $body = null): array
    {
        $url = $this->labels->url . '/api.php?action=' . $action . ($this->labels->printer !== '' ? '&printer=' . rawurlencode($this->labels->printer) : '');
        $headers = ['Accept: application/json'];
        if ($this->labels->token !== '') {
            $headers[] = 'Authorization: Bearer ' . $this->labels->token;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => $this->timeout,
            CURLOPT_TIMEOUT => $this->timeout * 2,
            CURLOPT_USERAGENT => 'Studstash (+' . Config::PROJECT_URL . ')',
        ]);
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string) json_encode($body));
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        $data = is_array($data) ? $data : [];
        $error = match (true) {
            $status === 0 => 'The label printer cannot be reached: ' . ($curlError !== '' ? $curlError : 'no answer'),
            $status === 401 => 'The label printer refused the access token (labeler.token)',
            is_string($data['error'] ?? null) && $data['error'] !== '' => $data['error'],
            default => "The label printer answered HTTP $status",
        };
        return [$status, $data, $error];
    }
}

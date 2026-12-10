<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The 3D model endpoints behind public/model-api.php?action=… (#42, #203):
 *  - GET `model&id=&n=` a set's model packed with every part it uses (LdrawPacker), text/plain, with
 *    the number of parts the library lacks in X-Studstash-Missing; GET `colours` LDConfig.ldr;
 *    GET `status` the parts library;
 *  - GET `file&id=&n=` the model file as it was imported, for Studbench: answered with CORS headers
 *    to the allowed Studbench origins (#197, ADR 0008), refused for other origins;
 *  - POST (X-Studstash header, same origin, advanced mode) `upload` (set_id, file `model`: adds a
 *    model after the licence check of SetModel::add), `remove` (set_id, n) and `library` (start the
 *    download of the parts library in the background).
 *
 * Nothing here fetches from the LDraw OMR (#203, docs/adr/0009-omr-by-hand.md).
 */
final class ModelApi
{
    public const CHANGES = ['upload', 'remove', 'library'];

    /**
     * @param \Closure(): bool $spawn starts bin/ldraw.php in the background
     * @param ?\Closure(string): bool $isUpload is_uploaded_file, replaceable in tests
     */
    public function __construct(
        private readonly Library $library,
        private readonly LdrawLibrary $parts,
        private readonly \Closure $spawn,
        private readonly ?Mode $mode = null,
        private readonly ?\Closure $isUpload = null,
        private readonly ?Log $log = null,
        private readonly Integration $integration = new Integration([], ''),
    ) {
    }

    public static function fromConfig(Config $config): self
    {
        $log = new Log($config->logFile());
        return new self(
            new Library($config->dataDir, $config->publicPrefix(), $log),
            new LdrawLibrary($config->dataDir, $log),
            fn (): bool => LdrawLibrary::spawn($config->dataDir),
            Mode::fromConfig($config),
            null,
            $log,
            Integration::fromConfig($config),
        );
    }

    /**
     * @param array<string, mixed> $query $_GET
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     * @param array<string, mixed> $files
     * @param array<string, mixed> $cookie
     */
    public function handle(string $method, string $action, array $query, array $post, array $server, array $files = [], array $cookie = []): Response
    {
        $n = (int) ($query['n'] ?? 0);
        if ($action === 'model') {
            return $this->model((string) ($query['id'] ?? ''), $n);
        }
        if ($action === 'file') {
            return $this->file($method, $server, (string) ($query['id'] ?? ''), $n);
        }
        if ($action === 'colours') {
            $text = $this->parts->colours();
            return $text === null ? new Response(404, "0 No colour table\n", 'text/plain; charset=utf-8') : new Response(200, $text, 'text/plain; charset=utf-8');
        }
        if ($action === 'status') {
            return Response::json(200, ['ok' => true, 'library' => $this->parts->status()]);
        }
        if (!in_array($action, self::CHANGES, true)) {
            return Response::json(404, ['ok' => false, 'error' => 'Unknown action']);
        }
        if ($method !== 'POST') {
            return Response::json(405, ['ok' => false, 'error' => 'POST required']);
        }
        if (!Api::sameOrigin($server)) {
            return Response::json(403, ['ok' => false, 'error' => 'Cross-site request refused']);
        }
        if ($this->mode !== null && !$this->mode->advanced($cookie)) {
            return Response::json(403, ['ok' => false, 'error' => 'Not allowed in simple mode. Switch to advanced mode in the menu.', 'kind' => 'simple_mode']);
        }
        $setId = trim((string) ($post['set_id'] ?? ''));
        return match ($action) {
            'upload' => $this->upload($setId, $files),
            'remove' => self::result((new SetModel($this->library, $this->log))->remove($setId, (int) ($post['n'] ?? 0))),
            default => $this->start(),
        };
    }

    private function model(string $rawId, int $n): Response
    {
        $id = SetId::parse($rawId);
        $model = $id === null ? null : (new SetModel($this->library))->find($id, max(0, $n));
        if ($id === null || $model === null) {
            return Response::json(404, ['ok' => false, 'error' => 'This set has no 3D model']);
        }
        $text = (string) @file_get_contents($model['path']);
        $packed = LdrawPacker::pack($text, $model['file'], $this->parts->resolver());
        return new Response(200, $packed['text'], 'text/plain; charset=utf-8', [
            'X-Studstash-Missing: ' . count($packed['missing']),
            'X-Studstash-Files: ' . $packed['files'],
        ]);
    }

    /**
     * The model file for Studbench (#203): same origin, or an allowed Studbench origin with CORS.
     *
     * @param array<string, mixed> $server
     */
    private function file(string $method, array $server, string $rawId, int $n): Response
    {
        $gate = $this->integration->gateExport($method, $server);
        if ($gate !== null) {
            return $gate;
        }
        $origin = Integration::crossOrigin($server);
        $cors = $origin === '' ? [] : $this->integration->headers($origin, 'GET');
        $id = SetId::parse($rawId);
        $model = $id === null ? null : (new SetModel($this->library))->find($id, max(0, $n));
        if ($id === null || $model === null) {
            return Response::json(404, ['ok' => false, 'error' => 'This set has no 3D model'], $cors);
        }
        $name = trim((string) preg_replace('/[^A-Za-z0-9 ._-]+/', '_', $model['name'] !== '' ? $model['name'] : pathinfo($model['file'], PATHINFO_FILENAME)));
        $extension = pathinfo($model['file'], PATHINFO_EXTENSION);
        return new Response(200, (string) @file_get_contents($model['path']), 'text/plain; charset=utf-8', [
            ...$cors,
            'Content-Disposition: inline; filename="' . ($name !== '' ? $name : 'model') . '.' . $extension . '"',
        ]);
    }

    /** @param array<string, mixed> $files */
    private function upload(string $setId, array $files): Response
    {
        $upload = $files['model'] ?? null;
        $error = is_array($upload) ? ($upload['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return Response::json(413, ['ok' => false, 'error' => 'The model is larger than the upload limit of the server', 'kind' => 'too_large']);
        }
        $tmp = is_array($upload) && is_string($upload['tmp_name'] ?? null) ? $upload['tmp_name'] : '';
        $name = is_array($upload) ? basename((string) ($upload['name'] ?? '')) : '';
        $isUpload = $this->isUpload ?? 'is_uploaded_file';
        if ($error !== UPLOAD_ERR_OK || $tmp === '' || !$isUpload($tmp)) {
            return Response::json(400, ['ok' => false, 'error' => 'Choose an .ldr or .mpd file first.', 'kind' => 'no_file']);
        }
        if ((int) @filesize($tmp) > SetModel::MAX_BYTES) {
            return Response::json(413, ['ok' => false, 'error' => 'The model is larger than ' . (SetModel::MAX_BYTES >> 20) . ' MB', 'kind' => 'too_large']);
        }
        return self::result((new SetModel($this->library, $this->log))->add($setId, (string) @file_get_contents($tmp), $name));
    }

    private function start(): Response
    {
        if ($this->parts->status()['running']) {
            return Response::json(409, ['ok' => false, 'error' => 'Already running', 'kind' => 'busy']);
        }
        if (!($this->spawn)()) {
            return Response::json(500, ['ok' => false, 'error' => 'Cannot start the download']);
        }
        $this->log?->line('ldraw', 'started: library');
        return Response::json(202, ['ok' => true, 'started' => 'library']);
    }

    /** @param array{ok: bool, error: ?string, status: int, kind?: ?string, n?: int} $r */
    private static function result(array $r): Response
    {
        return Response::json($r['status'], ['ok' => $r['ok'], 'error' => $r['error'], 'kind' => $r['kind'] ?? null] + (isset($r['n']) ? ['n' => $r['n']] : []));
    }
}

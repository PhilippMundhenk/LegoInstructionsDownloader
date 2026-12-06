<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The 3D model endpoints behind public/model-api.php?action=… (#42):
 *  - GET `model&id=` the set's model packed with every part it uses (LdrawPacker), text/plain, with
 *    the number of parts the library lacks in X-Studstash-Missing; GET `colours` LDConfig.ldr;
 *    GET `status` the parts library and the OMR list;
 *  - POST (X-Studstash header, same origin, advanced mode) `omr_fetch` (set_id), `upload` (set_id,
 *    file `model`), `remove` (set_id), `library` and `omr_list` (start the download in the background).
 */
final class ModelApi
{
    public const CHANGES = ['omr_fetch', 'upload', 'remove', 'library', 'omr_list'];

    /**
     * @param \Closure(string): bool $spawn starts bin/ldraw.php library|omr in the background
     * @param ?\Closure(string): bool $isUpload is_uploaded_file, replaceable in tests
     */
    public function __construct(
        private readonly Library $library,
        private readonly LdrawLibrary $parts,
        private readonly OmrClient $omr,
        private readonly \Closure $spawn,
        private readonly ?Mode $mode = null,
        private readonly ?\Closure $isUpload = null,
        private readonly ?Log $log = null,
    ) {
    }

    public static function fromConfig(Config $config): self
    {
        $log = new Log($config->logFile());
        return new self(
            new Library($config->dataDir, $config->publicPrefix(), $log),
            new LdrawLibrary($config->dataDir, $log),
            OmrClient::fromConfig($config, $log),
            fn (string $what): bool => LdrawLibrary::spawn($config->dataDir, $what),
            Mode::fromConfig($config),
            null,
            $log,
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
        if ($action === 'model') {
            return $this->model((string) ($query['id'] ?? ''));
        }
        if ($action === 'colours') {
            $text = $this->parts->colours();
            return $text === null ? new Response(404, "0 No colour table\n", 'text/plain; charset=utf-8') : new Response(200, $text, 'text/plain; charset=utf-8');
        }
        if ($action === 'status') {
            return Response::json(200, ['ok' => true, 'library' => $this->parts->status(), 'omr' => $this->omr->status()]);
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
            'omr_fetch' => $this->omrFetch($setId),
            'upload' => $this->upload($setId, $files),
            'remove' => self::result((new SetModel($this->library, $this->log))->remove($setId)),
            default => $this->start($action === 'library' ? 'library' : 'omr'),
        };
    }

    private function model(string $rawId): Response
    {
        $id = SetId::parse($rawId);
        $model = $id === null ? null : (new SetModel($this->library))->find($id);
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

    private function omrFetch(string $rawId): Response
    {
        $id = SetId::parse($rawId);
        if ($id === null || $this->library->dirOf($id) === null) {
            return Response::json($id === null ? 400 : 404, ['ok' => false, 'error' => $id === null ? 'Invalid set id: ' . $rawId : 'Set not found']);
        }
        $r = $this->omr->fetch($id);
        if (!$r['ok']) {
            return Response::json($r['kind'] === 'not_in_omr' ? 404 : 502, ['ok' => false, 'error' => $r['error'], 'kind' => $r['kind']]);
        }
        if (($r['colours'] ?? null) !== null) {
            $this->parts->keepColours($r['colours']);
        }
        $saved = (new SetModel($this->library, $this->log))->save($id->id(), $r['model'], str_ends_with(strtolower($r['file']), '.ldr') ? 'ldr' : 'mpd', [
            'source' => 'LDraw OMR', 'url' => $r['url'], 'license' => 'CC BY 4.0', 'name' => $r['file'],
        ]);
        return self::result($saved);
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
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($extension, ['ldr', 'mpd'], true)) {
            return Response::json(400, ['ok' => false, 'error' => 'Only LDraw files (.ldr, .mpd) can be used as a 3D model', 'kind' => 'not_ldraw']);
        }
        if ((int) @filesize($tmp) > SetModel::MAX_BYTES) {
            return Response::json(413, ['ok' => false, 'error' => 'The model is larger than ' . (SetModel::MAX_BYTES >> 20) . ' MB', 'kind' => 'too_large']);
        }
        return self::result((new SetModel($this->library, $this->log))->save($setId, (string) @file_get_contents($tmp), $extension, [
            'source' => 'upload', 'name' => Meta::clean($name),
        ]));
    }

    private function start(string $what): Response
    {
        $status = $what === 'library' ? $this->parts->status() : $this->omr->status();
        if ($status['running']) {
            return Response::json(409, ['ok' => false, 'error' => 'Already running', 'kind' => 'busy']);
        }
        if (!($this->spawn)($what)) {
            return Response::json(500, ['ok' => false, 'error' => 'Cannot start the download']);
        }
        $this->log?->line('ldraw', "started: $what");
        return Response::json(202, ['ok' => true, 'started' => $what]);
    }

    /** @param array{ok: bool, error: ?string, status: int} $r */
    private static function result(array $r): Response
    {
        return Response::json($r['status'], ['ok' => $r['ok'], 'error' => $r['error']]);
    }
}

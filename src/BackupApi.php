<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The restore endpoint behind public/backup-api.php?action=restore (#34). Restoring changes data, so
 * it needs POST with the X-Studstash header, the same origin and advanced mode (403 `simple_mode`),
 * like the other changes. The archive is checked first (apply=0, nothing written); apply=1 writes
 * the files that are new, and overwrite=1 also replaces the files that differ.
 */
final class BackupApi
{
    /** @param ?\Closure(string): bool $isUpload is_uploaded_file, replaceable in tests */
    public function __construct(
        private readonly Backup $backup,
        private readonly ?Mode $mode = null,
        private readonly ?\Closure $isUpload = null,
    ) {
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     * @param array<string, mixed> $files
     * @param array<string, mixed> $cookie
     */
    public function handle(string $method, string $action, array $post, array $server, array $files = [], array $cookie = []): Response
    {
        if ($action !== 'restore') {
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
        $upload = $files['archive'] ?? null;
        $error = is_array($upload) ? ($upload['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return Response::json(413, ['ok' => false, 'error' => 'The backup is larger than the upload limit of the server. Copy the data folder instead, or restore a backup without PDFs and pictures.', 'kind' => 'too_large']);
        }
        $tmp = is_array($upload) && is_string($upload['tmp_name'] ?? null) ? $upload['tmp_name'] : '';
        $isUpload = $this->isUpload ?? 'is_uploaded_file';
        if ($error !== UPLOAD_ERR_OK || $tmp === '' || !$isUpload($tmp)) {
            return Response::json(400, ['ok' => false, 'error' => 'Choose the backup zip first.', 'kind' => 'no_file']);
        }
        $apply = ($post['apply'] ?? '') === '1';
        $result = $this->backup->restore($tmp, $apply, ($post['overwrite'] ?? '') === '1');
        $status = $result['ok'] ? 200 : ($result['kind'] === 'restore_failed' ? 500 : 400);
        return Response::json($status, $result + ['applied' => $apply]);
    }
}

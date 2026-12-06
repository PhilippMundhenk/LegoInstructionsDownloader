<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The endpoints behind public/import-api.php (#28): `preview` reads a list (uploaded file or pasted
 * text) and says what is new, owned or ambiguous without writing anything; `apply` puts the chosen
 * sets in the download queue. Both need POST with the X-Studstash header, the same origin and
 * advanced mode, like every change.
 */
final class ImportApi
{
    /**
     * @param ?\Closure(): bool $wake starts the queue worker
     * @param ?\Closure(string): bool $isUpload is_uploaded_file, replaceable in tests
     */
    public function __construct(
        private readonly Import $import,
        private readonly Log $log,
        private readonly ?Mode $mode = null,
        private readonly ?\Closure $wake = null,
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
        if (!in_array($action, ['preview', 'apply'], true)) {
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
        return $action === 'preview' ? $this->preview($post, $files) : $this->apply($post);
    }

    /** @param array<string, mixed> $post @param array<string, mixed> $files */
    private function preview(array $post, array $files): Response
    {
        $text = $this->text($post, $files);
        if (is_array($text)) {
            return Response::json($text['status'], ['ok' => false, 'error' => $text['error'], 'kind' => 'input']);
        }
        $parsed = ImportParser::parse($text, trim((string) ($post['format'] ?? 'auto')));
        if ($parsed['error'] !== null) {
            return Response::json(400, ['ok' => false, 'error' => $parsed['error'], 'kind' => 'format', 'format' => $parsed['format']]);
        }
        $rows = $this->import->plan($parsed['items']);
        $counts = array_fill_keys(Import::STATUSES, 0);
        foreach ($rows as $row) {
            $counts[$row['status']]++;
        }
        $this->log->line('import', "preview of a {$parsed['format']} list: " . count($rows) . " sets, {$counts['new']} new, {$counts['owned']} owned");
        return Response::json(200, ['ok' => true, 'format' => $parsed['format'], 'items' => $rows, 'counts' => $counts, 'skipped' => $parsed['skipped'], 'bad' => $parsed['bad']]);
    }

    /** @param array<string, mixed> $post */
    private function apply(array $post): Response
    {
        $rows = $post['items'] ?? [];
        if (!is_array($rows) || $rows === []) {
            return Response::json(400, ['ok' => false, 'error' => 'Choose at least one set.', 'kind' => 'input']);
        }
        $result = $this->import->apply(array_values(array_filter($rows, 'is_string')));
        if ($result['error'] !== null) {
            return Response::json(500, ['ok' => false, 'error' => $result['error']] + $result);
        }
        if ($result['queued'] > 0 && $this->wake !== null && !($this->wake)()) {
            $this->log->line('import', 'the queue worker could not be started');
        }
        $this->log->line('import', "queued {$result['queued']} sets, {$result['skipped']} skipped, {$result['already_queued']} were queued already");
        return Response::json(200, ['ok' => true] + $result);
    }

    /**
     * The list to read: an uploaded file, else the pasted text; or an error (status and message).
     *
     * @param array<string, mixed> $post @param array<string, mixed> $files
     * @return string|array{status: int, error: string}
     */
    private function text(array $post, array $files): string|array
    {
        $upload = $files['file'] ?? null;
        $error = is_array($upload) ? ($upload['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return ['status' => 413, 'error' => 'The file is larger than the server accepts.'];
        }
        if ($error === UPLOAD_ERR_OK && is_array($upload)) {
            $tmp = (string) ($upload['tmp_name'] ?? '');
            if (!($this->isUpload ?? 'is_uploaded_file')($tmp)) {
                return ['status' => 400, 'error' => 'Not an uploaded file.'];
            }
            if ((int) @filesize($tmp) > ImportParser::MAX_BYTES) {
                return ['status' => 413, 'error' => 'The file is larger than 2 MB, too big for a set list.'];
            }
            return (string) @file_get_contents($tmp);
        }
        $text = (string) ($post['text'] ?? '');
        if (strlen($text) > ImportParser::MAX_BYTES) {
            return ['status' => 413, 'error' => 'The list is larger than 2 MB.'];
        }
        if (trim($text) === '') {
            return ['status' => 400, 'error' => 'Choose a file or paste a list first.'];
        }
        return $text;
    }
}

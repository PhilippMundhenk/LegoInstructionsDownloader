<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The endpoints behind public/api.php?action=…. Changes need POST with the X-Studstash header
 * (a cross-site form cannot send it) and, when the browser sends an Origin, the same host.
 */
final class Api
{
    /** @param \Closure(): Downloader $downloader built only when a download is asked for */
    public function __construct(
        private readonly Library $library,
        private readonly Log $log,
        private readonly I18n $i18n,
        private readonly \Closure $downloader,
    ) {
    }

    public static function fromConfig(Config $config, I18n $i18n): self
    {
        $log = new Log($config->logFile());
        if ($config->error !== null) {
            $log->line('config', 'ERROR: ' . $config->error);
        }
        $library = new Library($config->dataDir, $config->publicPrefix(), $log);
        $http = new HttpClient($config->httpTimeout());
        return new self($library, $log, $i18n, fn (): Downloader => new Downloader(
            $library,
            new LegoSource($http, $config->legoBaseUrl(), $config->legoLocale()),
            $http,
            $log,
        ));
    }

    /** @param array<string, mixed> $post @param array<string, mixed> $server */
    public function handle(string $method, string $action, array $post, array $server): Response
    {
        if ($action === 'health') {
            return Response::json(200, ['ok' => true]);
        }
        if ($action === 'log') {
            $text = $this->log->tail();
            return new Response(200, $text ?? $this->i18n->t('log.title') . "\nLog file not found: {$this->log->file}\n", 'text/plain; charset=utf-8');
        }
        if (!in_array($action, ['download', 'delete', 'rename', 'sold'], true)) {
            return Response::json(404, ['ok' => false, 'error' => 'Unknown action']);
        }
        if ($method !== 'POST') {
            return Response::json(405, ['ok' => false, 'error' => 'POST required']);
        }
        if (!self::sameOrigin($server)) {
            return Response::json(403, ['ok' => false, 'error' => 'Cross-site request refused']);
        }
        $id = trim((string) ($post['set_id'] ?? ''));
        if ($id === '') {
            return Response::json(400, ['ok' => false, 'error' => 'No set ID given']);
        }
        return match ($action) {
            'download' => $this->download($id),
            'delete' => $this->delete($id),
            'rename' => $this->rename($id, (string) ($post['name'] ?? '')),
            default => $this->sold($id, trim((string) ($post['sold'] ?? ''))),
        };
    }

    /** @param array<string, mixed> $server */
    public static function sameOrigin(array $server): bool
    {
        if (($server['HTTP_X_STUDSTASH'] ?? '') !== '1') {
            return false;
        }
        $origin = (string) ($server['HTTP_ORIGIN'] ?? '');
        if ($origin === '') {
            return true;
        }
        $host = parse_url($origin, PHP_URL_HOST);
        $port = parse_url($origin, PHP_URL_PORT);
        $originHost = is_string($host) ? $host . ($port !== null ? ":$port" : '') : '';
        return strcasecmp($originHost, (string) ($server['HTTP_HOST'] ?? '')) === 0;
    }

    private function download(string $raw): Response
    {
        $ids = [];
        foreach (array_filter(array_map('trim', explode(',', $raw))) as $part) {
            $id = SetId::parse($part);
            if ($id === null) {
                return Response::json(400, ['ok' => false, 'error' => "Invalid set id: $part"]);
            }
            $ids[$id->id()] = $id;
        }
        if ($ids === []) {
            return Response::json(400, ['ok' => false, 'error' => 'No set ID given']);
        }
        $downloader = ($this->downloader)();
        $results = [];
        $errors = [];
        foreach ($ids as $key => $id) {
            $r = $downloader->download($id);
            $results[$key] = $r['ok'];
            if (!$r['ok']) {
                $errors[] = "$key: {$r['error']}";
            }
        }
        if ($errors !== []) {
            return Response::json(500, ['ok' => false, 'error' => 'Download failed. ' . implode('; ', $errors), 'results' => $results]);
        }
        return Response::json(200, ['ok' => true, 'results' => $results]);
    }

    private function delete(string $id): Response
    {
        $r = $this->library->remove($id);
        $this->log->line('api', $r['ok'] ? "deleted set $id" : "delete failed for $id: {$r['error']}");
        return $r['ok'] ? Response::json(200, ['ok' => true]) : Response::json(400, ['ok' => false, 'error' => $r['error']]);
    }

    private function rename(string $id, string $name): Response
    {
        $r = $this->library->rename($id, $name);
        if (!$r['ok']) {
            return Response::json(400, ['ok' => false, 'error' => $r['error']]);
        }
        $this->log->line('api', "renamed set $id to '{$r['name']}'");
        return Response::json(200, ['ok' => true, 'name' => $r['name']]);
    }

    private function sold(string $id, string $sold): Response
    {
        if ($sold !== '0' && $sold !== '1') {
            return Response::json(400, ['ok' => false, 'error' => 'sold must be 0 or 1']);
        }
        $r = $this->library->setSold($id, $sold === '1');
        if (!$r['ok']) {
            return Response::json(400, ['ok' => false, 'error' => $r['error']]);
        }
        $this->log->line('api', "set $id marked " . ($r['sold'] ? 'sold' : 'not sold'));
        return Response::json(200, ['ok' => true, 'sold' => $r['sold'], 'sold_on' => $r['sold_on']]);
    }
}

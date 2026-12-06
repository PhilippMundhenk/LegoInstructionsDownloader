<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The endpoints behind public/api.php?action=…. Changes need POST with the X-Studstash header
 * (a cross-site form cannot send it) and, when the browser sends an Origin, the same host.
 */
final class Api
{
    /**
     * @param \Closure(?string): ?Downloader $downloader built only when a download is asked for; takes
     *        the name of one source or null for the whole chain, gives null for a source that is off
     * @param array<string, bool> $sources the sources and whether they are switched on
     */
    public function __construct(
        private readonly Library $library,
        private readonly Log $log,
        private readonly I18n $i18n,
        private readonly \Closure $downloader,
        private readonly array $sources = [],
        private readonly ?Variants $variants = null,
    ) {
    }

    public static function fromConfig(Config $config, I18n $i18n): self
    {
        $log = new Log($config->logFile());
        if ($config->error !== null) {
            $log->line('config', 'ERROR: ' . $config->error);
        }
        $library = new Library($config->dataDir, $config->publicPrefix(), $log);
        $http = new HttpClient($config->httpTimeout(), delayMs: $config->httpDelayMs());
        $catalog = new RebrickableSets($config->dataDir . '/catalog/rebrickable/sets.csv');
        $downloader = function (?string $only) use ($config, $http, $library, $log, $catalog): ?Downloader {
            $chain = SourceChain::fromConfig($config, $http, $log, $only);
            return $chain === null ? null : new Downloader($library, $chain, $http, $log, $catalog);
        };
        return new self($library, $log, $i18n, $downloader, SourceChain::enabled($config), new Variants($catalog, $library));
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
        if ($action === 'variants') {
            return $this->variantsAction(trim((string) ($post['set_id'] ?? '')));
        }
        if ($action === 'sources') {
            return Response::json(200, ['ok' => true, 'sources' => $this->sources]);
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
            'download' => $this->download($id, trim((string) ($post['source'] ?? ''))),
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

    /** @param string $only the name of the one source to use (advanced mode), '' for all of them */
    private function download(string $raw, string $only): Response
    {
        $ids = [];
        foreach (array_filter(array_map('trim', explode(',', $raw))) as $part) {
            $id = SetId::parse($part);
            if ($id === null) {
                return Response::json(400, ['ok' => false, 'error' => "Invalid set id: $part", 'kind' => 'invalid', 'invalid' => $part]);
            }
            $ids[$id->id()] = $id;
        }
        if ($ids === []) {
            return Response::json(400, ['ok' => false, 'error' => 'No set ID given']);
        }
        $choices = [];
        foreach ($ids as $key => $id) {
            $options = $this->variants?->choices($id) ?? [];
            if ($options !== []) {
                $choices[$key] = $options;
            }
        }
        if ($choices !== []) {
            // nothing is downloaded until the person has said which set is meant
            return Response::json(409, [
                'ok' => false,
                'needs_choice' => true,
                'error' => 'Several sets share this number, please choose one: ' . implode(', ', array_keys($choices)),
                'choices' => $choices,
            ]);
        }
        $downloader = ($this->downloader)($only === '' ? null : $only);
        if ($downloader === null) {
            return Response::json(400, ['ok' => false, 'error' => "Unknown or disabled source: $only"]);
        }
        $results = [];
        $errors = [];
        $noInstructions = [];
        $sources = [];
        $kinds = [];
        foreach ($ids as $key => $id) {
            $r = $downloader->download($id);
            $results[$key] = $r['ok'];
            if ($r['source'] !== null) {
                $sources[$key] = $r['source'];
            }
            if ($r['no_instructions']) {
                $noInstructions[] = $key;
            }
            if (!$r['ok']) {
                $errors[] = "$key: {$r['error']}";
                $kinds[$key] = self::errorKind((string) $r['error']);
            }
        }
        $extra = ['results' => $results, 'sources' => $sources, 'no_instructions' => $noInstructions];
        if ($errors !== []) {
            return Response::json(500, ['ok' => false, 'error' => 'Download failed. ' . implode('; ', $errors), 'kinds' => $kinds] + $extra);
        }
        return Response::json(200, ['ok' => true] + $extra);
    }

    /** What the catalog knows under a number, for the page to ask "which one?" (read-only). */
    private function variantsAction(string $raw): Response
    {
        $id = SetId::parse($raw);
        if ($id === null) {
            return Response::json(400, ['ok' => false, 'error' => "Invalid set id: $raw"]);
        }
        $candidates = $this->variants?->candidates($id) ?? [];
        return Response::json(200, ['ok' => true, 'id' => $id->id(), 'candidates' => $candidates, 'ambiguous' => ($this->variants?->choices($id) ?? []) !== []]);
    }

    /**
     * What a failed download means for the person who typed the number, for the add dialog's
     * plain-words message: not_found (no source knows the set), partial (the set was kept, some
     * files are missing) or failed (anything else: unreachable sources, the data folder).
     */
    public static function errorKind(string $error): string
    {
        return match (true) {
            str_starts_with($error, 'no source knows this set'), str_starts_with($error, 'no asset URLs found') => 'not_found',
            (bool) preg_match('/^\d+ of \d+ files failed/', $error) => 'partial',
            default => 'failed',
        };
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

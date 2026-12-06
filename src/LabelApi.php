<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The label endpoints behind public/label-api.php?action=… (#35). Everything answers 404 while the
 * feature is off (`labeler.enabled`).
 *  - GET `label&bin=<slug>` or `label&set=<id>`: what a label shows (title, lines, picture URL);
 *  - GET `status`: whether a Labeler is configured and its printer is ready, with the label height;
 *  - GET `sheet&bins=all|<slug>,…&sets=<id>,…`: the labels as a PDF sheet;
 *  - POST `print` (X-Studstash header, same origin, advanced mode): `png` (base64, a data: URL is
 *    fine) and `copies`, sent on to the Labeler.
 */
final class LabelApi
{
    public const MAX_PNG_BYTES = 2 << 20;
    public const MAX_COPIES = 50;
    public const MAX_SHEET = 480;

    public function __construct(
        private readonly Labels $labels,
        private readonly Library $library,
        private readonly Catalog $catalog,
        private readonly LabelerClient $client,
        private readonly ?Mode $mode = null,
        private readonly ?Log $log = null,
    ) {
    }

    public static function fromConfig(Config $config): self
    {
        $labels = Labels::fromConfig($config);
        $log = new Log($config->logFile());
        return new self($labels, new Library($config->dataDir, $config->publicPrefix(), $log), new Catalog($config->dataDir), new LabelerClient($labels, $config->httpTimeout()), Mode::fromConfig($config), $log);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     * @param array<string, mixed> $cookie
     */
    public function handle(string $method, string $action, array $query, array $post, array $server, array $cookie = []): Response
    {
        if (!$this->labels->enabled) {
            return Response::json(404, ['ok' => false, 'error' => 'Labels are switched off (labeler.enabled in config.json)']);
        }
        if ($action === 'label') {
            $label = $this->one($query);
            return $label === null ? Response::json(404, ['ok' => false, 'error' => 'No such bin or set']) : Response::json(200, ['ok' => true, 'label' => $label]);
        }
        if ($action === 'status') {
            return Response::json(200, ['ok' => true, 'can_print' => $this->labels->canPrint(), 'printer' => $this->labels->canPrint() ? $this->client->status() : null]);
        }
        if ($action === 'sheet') {
            return $this->sheet((string) ($query['bins'] ?? ''), (string) ($query['sets'] ?? ''));
        }
        if ($action !== 'print') {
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
        return $this->print((string) ($post['png'] ?? ''), (string) ($post['copies'] ?? '1'));
    }

    /** @param array<string, mixed> $query @return ?array{title: string, lines: list<string>, image: ?string} */
    private function one(array $query): ?array
    {
        if (isset($query['bin'])) {
            return Labels::forBin(new Bins($this->library->dataDir), $this->catalog, (string) $query['bin']);
        }
        return Labels::forSet($this->library, (string) ($query['set'] ?? ''));
    }

    private function sheet(string $bins, string $sets): Response
    {
        $store = new Bins($this->library->dataDir);
        $slugs = $bins === 'all' ? array_keys($store->all()) : array_filter(explode(',', $bins));
        $labels = [];
        foreach ($slugs as $slug) {
            $labels[] = Labels::forBin($store, $this->catalog, trim($slug));
        }
        foreach (array_filter(explode(',', $sets)) as $id) {
            $labels[] = Labels::forSet($this->library, trim($id));
        }
        $labels = array_values(array_filter($labels));
        if ($labels === [] || count($labels) > self::MAX_SHEET) {
            return Response::json($labels === [] ? 404 : 400, ['ok' => false, 'error' => $labels === [] ? 'No such bin or set' : 'Too many labels for one sheet']);
        }
        return new Response(200, LabelSheet::pdf($labels), 'application/pdf', ['Content-Disposition: attachment; filename="studstash-labels.pdf"']);
    }

    private function print(string $png, string $rawCopies): Response
    {
        if (!$this->labels->canPrint()) {
            return Response::json(409, ['ok' => false, 'error' => 'No label printer is configured (labeler.url); use the PDF sheet', 'kind' => 'no_printer']);
        }
        $data = base64_decode((string) preg_replace('#^data:image/png;base64,#', '', $png), true);
        if (!is_string($data) || strlen($data) > self::MAX_PNG_BYTES || !str_starts_with($data, "\x89PNG\r\n\x1a\n")) {
            return Response::json(400, ['ok' => false, 'error' => 'The label is not a PNG picture', 'kind' => 'invalid']);
        }
        $copies = preg_match('/^[0-9]{1,2}$/', $rawCopies) ? (int) $rawCopies : 0;
        if ($copies < 1 || $copies > self::MAX_COPIES) {
            return Response::json(400, ['ok' => false, 'error' => 'Copies must be 1 to ' . self::MAX_COPIES, 'kind' => 'invalid']);
        }
        $r = $this->client->print($data, $copies);
        $this->log?->line('labels', $r['ok'] ? "printed $copies label(s)" : "printing failed: {$r['error']}");
        return Response::json($r['ok'] ? 200 : 502, ['ok' => $r['ok'], 'error' => $r['error']]);
    }
}

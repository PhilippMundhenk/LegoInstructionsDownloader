<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The endpoints of the manual part corrections behind public/parts-api.php?action=… (#47): spares
 * and adjustments of a set, its missing parts (#26), storage bins (#45), loose parts lots with imports, loose minifigures, and the part search.
 * Changes need POST with the X-Studstash header and the same origin, as in Api.
 */
final class PartsApi
{
    /** @param ?\Closure(string): bool $isUpload is_uploaded_file, replaceable in tests */
    public function __construct(
        private readonly Library $library,
        private readonly Catalog $catalog,
        private readonly Log $log,
        private readonly ?\Closure $isUpload = null,
        /** simple/advanced mode (#14, #81); null: everything allowed (tests that build it by hand) */
        private readonly ?Mode $mode = null,
        /** part suggestions from a photo (#142); null: switched off */
        private readonly ?PhotoParts $photoParts = null,
        /** BrickLink numbers that differ from Rebrickable's (#162); null: not searched */
        private readonly ?PartNumbers $numbers = null,
        /** starts the queue worker, which asks Rebrickable for wanted numbers */
        private readonly ?\Closure $wake = null,
        /** Studbench by URL (#197); null: off */
        private readonly ?Integration $integration = null,
    ) {
    }

    /**
     * @param array<string, mixed> $query $_GET
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     * @param array<string, mixed> $files
     */
    /** @param array<string, mixed> $cookie */
    public function handle(string $method, string $action, array $query, array $post, array $server, array $files = [], array $cookie = []): Response
    {
        // the part picker (#134): reads only, so also open in simple mode
        if (in_array($action, ['search', 'colors', 'categories', 'browse'], true)) {
            return Response::json(200, ['ok' => true] + match ($action) {
                'search' => $this->search((string) ($query['q'] ?? '')),
                'colors' => ['colors' => $this->colorsOf((string) ($query['part'] ?? ''))],
                'categories' => ['categories' => $this->catalog->minifigCategories()],
                default => ['parts' => $this->catalog->partsInCategory((string) ($query['cat'] ?? ''))],
            });
        }
        if ($action === 'moc_import' && $this->integration !== null && ($method === 'OPTIONS' || Integration::crossOrigin($server) !== '')) {
            return $this->studbenchImport($method, $post, $server, $files);
        }
        $actions = ['spares', 'adjust_add', 'adjust_remove', 'lot_create', 'lot_delete', 'lot_add', 'lot_remove', 'lot_import', 'lot_update', 'fig_add', 'fig_update', 'fig_delete', 'fig_part_add', 'fig_part_remove', 'fig_lost', 'missing', 'bin_create', 'bin_update', 'bin_delete', 'bin_rule_add', 'bin_rule_remove', 'bins_apply', 'moc_import', 'moc_delete', 'photo_suggest'];
        if (!in_array($action, $actions, true)) {
            return Response::json(404, ['ok' => false, 'error' => 'Unknown action']);
        }
        if ($method !== 'POST') {
            return Response::json(405, ['ok' => false, 'error' => 'POST required']);
        }
        if (!Api::sameOrigin($server)) {
            return Response::json(403, ['ok' => false, 'error' => 'Cross-site request refused']);
        }
        // every correction changes data: simple mode refuses them on the server (#81)
        if ($this->mode !== null && !$this->mode->advanced($cookie)) {
            return Response::json(403, ['ok' => false, 'error' => 'Not allowed in simple mode. Switch to advanced mode in the menu.', 'kind' => 'simple_mode']);
        }
        if ($action === 'photo_suggest') {
            return $this->photoSuggest($post, $files);
        }
        $p = static fn (string $key): string => trim((string) ($post[$key] ?? ''));
        // an element ID typed as the part number becomes part and colour (#134)
        if (in_array($action, ['adjust_add', 'lot_add', 'fig_part_add'], true)) {
            $post = Elements::resolveInput($this->catalog, $post);
        }
        $corrections = new Corrections($this->library);
        $lots = new LooseParts($this->library->dataDir);
        $figs = new LooseMinifigs($this->library->dataDir, $this->catalog);
        $r = match ($action) {
            'spares' => in_array($p('count'), ['0', '1'], true) ? $corrections->setSpares($p('set_id'), $p('count') === '1') : ['ok' => false, 'error' => 'count must be 0 or 1'],
            'adjust_add' => $corrections->add($p('set_id'), $post),
            'adjust_remove' => $corrections->remove($p('set_id'), $p('index')),
            'lot_create' => $lots->create($p('name'), $p('source'), $p('date')),
            'lot_delete' => $lots->delete($p('lot')),
            'lot_add' => $lots->addPart($p('lot'), $post),
            'lot_remove' => $lots->removePart($p('lot'), $p('index')),
            'lot_import' => $this->import($lots, $post, $files),
            'lot_update' => $lots->update($p('lot'), $p('name'), $p('source'), $p('date'), $p('note')),
            'fig_add' => $this->addFig($figs, $post, $files),
            'fig_update' => $this->updateFig($figs, $p('fig'), $post, $files),
            'fig_delete' => $figs->delete($p('fig')),
            'fig_part_add' => $figs->addPart($p('fig'), $post),
            'bin_create' => (new Bins($this->library->dataDir))->create($p('name'), $p('location'), $p('note')),
            'bin_update' => (new Bins($this->library->dataDir))->update($p('bin'), $p('name'), $p('location'), $p('note')),
            'bin_delete' => (new Bins($this->library->dataDir))->delete($p('bin')),
            'bin_rule_add' => (new Bins($this->library->dataDir))->addRule($p('bin'), $post),
            'bin_rule_remove' => (new Bins($this->library->dataDir))->removeRule($p('bin'), $p('type'), $p('value')),
            'moc_import' => $this->importMoc($post, $files),
            'moc_delete' => (new Mocs($this->library->dataDir))->delete($p('moc')),
            'bins_apply' => $this->applySuggestion($p('other_name')),
            'fig_lost' => $figs->setLost($p('fig'), $p('quantity')),
            'missing' => (new MissingParts($this->library))->set($p('set_id'), $post),
            default => $figs->removePart($p('fig'), $p('index')),
        };
        $subject = $p('set_id') ?: ($p('lot') ?: ($p('fig') ?: ($p('bin') ?: ($p('moc') ?: ($r['slug'] ?? '')))));
        $this->log->line('parts', $r['ok'] ? "$action $subject" : "$action $subject refused: {$r['error']}");
        return $r['ok']
            ? Response::json(200, ['ok' => true] + (isset($r['slug']) ? ['slug' => $r['slug']] : []))
            : Response::json(400, ['ok' => false, 'error' => $r['error']]);
    }

    /**
     * The MOC import for Studbench (#197, ADR 0008), from another origin: that origin must be on the allowed
     * list and the integration token must be sent. A browser sends no mode cookie across origins, so the
     * token takes the place of advanced mode; without a token set the import is refused. The answers carry the
     * CORS headers of the allowed origin, so the page can read the reason.
     *
     * @param array<string, mixed> $post @param array<string, mixed> $server @param array<string, mixed> $files
     */
    private function studbenchImport(string $method, array $post, array $server, array $files): Response
    {
        $integration = $this->integration;
        $origin = Integration::crossOrigin($server);
        if ($integration === null || !$integration->allowed($origin)) {
            $this->log->line('parts', 'moc_import refused: origin not allowed' . ($origin !== '' ? ' (' . Meta::clean(mb_substr($origin, 0, 100)) . ')' : ''));
            return Integration::denied();
        }
        if ($method === 'OPTIONS') {
            return $integration->preflight($origin, 'POST');
        }
        $headers = $integration->headers($origin, 'POST');
        $refuse = fn (int $status, string $error, string $kind): Response => Response::json($status, ['ok' => false, 'error' => $error, 'kind' => $kind], $headers);
        if ($method !== 'POST') {
            return $refuse(405, 'POST required', 'method');
        }
        if (($server['HTTP_X_STUDSTASH'] ?? '') !== '1') {
            return $refuse(403, 'Cross-site request refused', 'cross_site');
        }
        if (!$integration->tokenMatches((string) ($server[Integration::TOKEN_HEADER] ?? ''))) {
            $this->log->line('parts', 'moc_import refused: integration token missing or wrong');
            return $refuse(403, 'Not allowed in simple mode without the integration token. Set it in the settings of Studstash and in Studbench.', 'simple_mode');
        }
        $r = $this->importMoc($post, $files);
        $this->log->line('parts', $r['ok'] ? 'moc_import ' . ($r['slug'] ?? '') . ' from Studbench' : "moc_import from Studbench refused: {$r['error']}");
        return $r['ok']
            ? Response::json(200, ['ok' => true, 'slug' => $r['slug'] ?? null], $headers)
            : $refuse(400, (string) $r['error'], 'invalid');
    }

    /**
     * Sends one crop of a loose figure's photo to Brickognize and answers with catalog parts (#142),
     * only when photo_parts.enabled is on.
     *
     * @param array<string, mixed> $post fig, region, rgb @param array<string, mixed> $files crop
     */
    private function photoSuggest(array $post, array $files): Response
    {
        if ($this->photoParts === null || !$this->photoParts->enabled()) {
            return Response::json(403, ['ok' => false, 'error' => 'Part suggestions from a photo are switched off (photo_parts.enabled in config.json)', 'kind' => 'photo_parts_off']);
        }
        $fig = trim((string) ($post['fig'] ?? ''));
        $region = trim((string) ($post['region'] ?? ''));
        if (!preg_match(LooseParts::SLUG, $fig) || !is_file($this->library->dataDir . "/loose-minifigs/$fig/minifig.txt")) {
            return Response::json(400, ['ok' => false, 'error' => 'No such minifigure']);
        }
        $file = $this->upload($files['crop'] ?? null);
        if (!is_array($file)) {
            return Response::json(400, ['ok' => false, 'error' => $file ?? 'No picture given']);
        }
        $r = $this->photoParts->suggest($region, (string) file_get_contents($file['path']), trim((string) ($post['rgb'] ?? '')));
        $this->log->line('parts', $r['ok'] ? "photo_suggest $fig $region: a crop went to " . $this->photoParts->host() : "photo_suggest $fig $region failed: {$r['error']}");
        if ($r['ok']) {
            return Response::json(200, $r);
        }
        $status = match ($r['kind'] ?? '') {
            'invalid' => 400,
            'timeout' => 504,
            'busy' => 503,
            default => 502,
        };
        return Response::json($status, $r);
    }

    /**
     * The colours a part exists in, for the picker's colour list.
     *
     * @return list<array{id: string, name: string, rgb: string}>
     */
    private function colorsOf(string $part): array
    {
        $all = $this->catalog->colors();
        $out = [];
        foreach ($this->catalog->partColors($part) as $id) {
            if (isset($all[$id])) {
                $out[] = ['id' => $id, 'name' => $all[$id]['name'], 'rgb' => $all[$id]['rgb']];
            }
        }
        usort($out, fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        return $out;
    }

    /**
     * Creates the bins of the suggested sorting scheme (#45) that do not exist yet (by name); bins
     * the user already has are never changed.
     *
     * @return array{ok: bool, error: ?string}
     */
    private function applySuggestion(string $otherName): array
    {
        $bins = new Bins($this->library->dataDir);
        $have = array_map('mb_strtolower', array_column($bins->all(), 'name'));
        $suggestion = SortingSuggestion::suggest((new PartsLibrary($this->library, $this->catalog))->totals()['rows'], $this->catalog->categories(), $this->catalog->colors(), $otherName !== '' ? $otherName : 'Everything else');
        foreach ($suggestion['bins'] as $bin) {
            if (in_array(mb_strtolower($bin['name']), $have, true)) {
                continue;
            }
            $r = $bins->create($bin['name'], '', '', $bin['rules']);
            if (!$r['ok']) {
                return ['ok' => false, 'error' => $r['error']];
            }
        }
        return ['ok' => true, 'error' => null];
    }

    /**
     * The picker's search; a number no part has is also looked for as a BrickLink number (#162).
     *
     * @return array{parts: list<array<string, mixed>>, lookup?: ?string}
     */
    private function search(string $q): array
    {
        $parts = $this->catalog->searchParts($q);
        if ($this->numbers === null) {
            return ['parts' => $parts];
        }
        $r = $this->numbers->augment($this->catalog, $q, $parts);
        if ($r['lookup'] === 'queued' && $this->wake !== null) {
            ($this->wake)();
        }
        return $r;
    }

    /**
     * A MOC's parts list from an uploaded Rebrickable CSV or BrickLink XML file (#22).
     *
     * @param array<string, mixed> $post @param array<string, mixed> $files
     * @return array{ok: bool, error: ?string, slug?: ?string}
     */
    private function importMoc(array $post, array $files): array
    {
        $file = $this->upload($files['file'] ?? null);
        if (!is_array($file)) {
            return ['ok' => false, 'error' => $file ?? 'No file given'];
        }
        $this->numbers?->learnFromXml((string) file_get_contents($file['path']), $this->catalog);
        return (new Mocs($this->library->dataDir))->import((string) file_get_contents($file['path']), $file['name'], trim((string) ($post['name'] ?? '')), trim((string) ($post['source'] ?? '')), $this->catalog->colors());
    }

    /**
     * A new lot from an uploaded BrickLink XML or Rebrickable CSV file.
     *
     * @param array<string, mixed> $post @param array<string, mixed> $files
     * @return array{ok: bool, error: ?string, slug?: ?string}
     */
    private function import(LooseParts $lots, array $post, array $files): array
    {
        $file = $this->upload($files['file'] ?? null);
        if (!is_array($file)) {
            return ['ok' => false, 'error' => $file ?? 'No file given'];
        }
        $this->numbers?->learnFromXml((string) file_get_contents($file['path']), $this->catalog);
        $rows = PartsImport::parse((string) file_get_contents($file['path']), $this->catalog->colors());
        if (is_string($rows)) {
            return ['ok' => false, 'error' => Meta::clean($file['name']) . ": $rows"];
        }
        $name = trim((string) ($post['name'] ?? ''));
        return $lots->create($name !== '' ? $name : (string) preg_replace('/\.[A-Za-z]+$/', '', $file['name']), trim((string) ($post['source'] ?? '')), trim((string) ($post['date'] ?? '')), $rows);
    }

    /**
     * @param array<string, mixed> $post @param array<string, mixed> $files
     * @return array{ok: bool, error: ?string, slug?: ?string}
     */
    private function addFig(LooseMinifigs $figs, array $post, array $files): array
    {
        $photo = $this->upload($files['photo'] ?? null);
        if (is_string($photo)) {
            return ['ok' => false, 'error' => $photo];
        }
        return $figs->add($post, $photo);
    }

    /**
     * @param array<string, mixed> $post @param array<string, mixed> $files
     * @return array{ok: bool, error: ?string}
     */
    private function updateFig(LooseMinifigs $figs, string $slug, array $post, array $files): array
    {
        $photo = $this->upload($files['photo'] ?? null);
        if (is_string($photo)) {
            return ['ok' => false, 'error' => $photo];
        }
        return $figs->update($slug, $post, $photo, ($post['remove_photo'] ?? '') === '1');
    }

    /**
     * One uploaded file: its path and name, null when none was sent, a string when it was refused.
     *
     * @return array{path: string, name: string}|string|null
     */
    private function upload(mixed $entry): array|string|null
    {
        if (!is_array($entry) || !isset($entry['tmp_name']) || (int) ($entry['error'] ?? 0) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        $name = Meta::clean((string) ($entry['name'] ?? ''));
        if ((int) ($entry['error'] ?? 0) !== UPLOAD_ERR_OK) {
            return "$name was not uploaded completely";
        }
        $path = (string) $entry['tmp_name'];
        return ($this->isUpload ?? 'is_uploaded_file')($path) ? ['path' => $path, 'name' => $name] : "$name is not an uploaded file";
    }
}

<?php

declare(strict_types=1);

namespace Studstash;

/**
 * LDraw's Official Model Repository (OMR, library.ldraw.org/omr, #42, docs/adr/0006-3d-viewer.md):
 * LDraw models of about 1,500 official LEGO sets, CC BY 4.0. It has no API, so:
 *
 *  - the list of sets comes from the pages of /omr/sets?page=N (a table: number such as "6080-1",
 *    name, link /omr/sets/<id>, number of models) and is kept in <data>/ldraw/omr-sets.tsv
 *    (number, OMR id, name), with omr.txt saying when it was fetched;
 *  - a set's page names its models (`downloadModel` with the model id, the main model first);
 *  - /webgl/omr/<model id> is what the OMR's own 3D view loads: JSON with the model as an MPD that
 *    already holds every part it uses (a data: URL) and the colour table ldconfig.ldr. That model
 *    needs no parts library.
 */
final class OmrClient
{
    /** More pages than this is not a list of sets any more. */
    public const MAX_PAGES = 400;
    /** The largest model accepted (a big set packed with its parts is a few MB). */
    public const MAX_MODEL_BYTES = 64 << 20;

    public function __construct(
        private readonly string $dataDir,
        private readonly HttpClient $http,
        private readonly string $baseUrl,
        private readonly ?Log $log = null,
    ) {
    }

    public static function fromConfig(Config $config, ?Log $log = null): self
    {
        return new self($config->dataDir, new HttpClient($config->httpTimeout(), delayMs: $config->httpDelayMs()), $config->baseUrl('ldraw', 'omr_base_url'), $log);
    }

    /** The OMR number of a set: "6080" is "6080-1", "6080-2" stays; only LEGO sets are in the OMR. */
    public static function number(SetId $id): ?string
    {
        if ($id->brand !== 'lego') {
            return null;
        }
        return $id->baseNumber() . '-' . ($id->variant() ?? '1');
    }

    /** The page of a set in the OMR, for the attribution. */
    public function pageUrl(string $omrId): string
    {
        return $this->baseUrl . '/omr/sets/' . rawurlencode($omrId);
    }

    /** @return ?array{omr: string, name: string} the set in the fetched list, null when it is not there */
    public function find(SetId $id): ?array
    {
        $number = self::number($id);
        $fh = $number === null ? false : @fopen($this->dataDir . '/ldraw/omr-sets.tsv', 'rb');
        if ($fh === false) {
            return null;
        }
        try {
            while (($line = fgets($fh)) !== false) {
                $f = explode("\t", rtrim($line, "\n"));
                if ($f[0] === $number && isset($f[1], $f[2])) {
                    return ['omr' => $f[1], 'name' => $f[2]];
                }
            }
        } finally {
            fclose($fh);
        }
        return null;
    }

    /** @return array{available: bool, fetched: ?string, sets: int, running: bool, last_error: ?string} */
    public function status(): array
    {
        $meta = Meta::read($this->dataDir . '/ldraw/omr.txt');
        $running = $meta?->get('state') === 'running';
        if ($running) {
            $probe = Lock::acquire($this->dataDir, 'ldraw-omr', false);
            $running = $probe === null;
            $probe?->release();
        }
        $available = is_file($this->dataDir . '/ldraw/omr-sets.tsv');
        return [
            'available' => $available,
            'fetched' => $available ? $meta?->get('fetched') : null,
            'sets' => (int) ($meta?->get('sets') ?? 0),
            'running' => $running,
            'last_error' => $meta?->get('state') === 'failed' ? $meta->get('error') : null,
        ];
    }

    /**
     * Fetches the list of sets page by page and replaces omr-sets.tsv; a failure keeps the old list.
     *
     * @return array{ok: bool, error: ?string, sets: int}
     */
    public function refreshList(): array
    {
        $dir = $this->dataDir . '/ldraw';
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            return ['ok' => false, 'error' => 'Cannot create the ldraw folder, check the permissions of the data folder', 'sets' => 0];
        }
        $lock = Lock::acquire($this->dataDir, 'ldraw-omr', false);
        if ($lock === null) {
            return ['ok' => false, 'error' => 'The list of LDraw models is already being fetched', 'sets' => 0];
        }
        $meta = Meta::read("$dir/omr.txt") ?? Meta::parse('');
        try {
            $meta->set('state', 'running');
            $meta->set('error', null);
            AtomicFile::write("$dir/omr.txt", $meta->toString());
            $sets = [];
            for ($page = 1; $page <= self::MAX_PAGES; $page++) {
                $r = $this->http->get($this->baseUrl . '/omr/sets?page=' . $page);
                if ($r['status'] !== 200) {
                    return $this->listFailed($meta, 'Cannot fetch the list of LDraw models (' . ($r['error'] !== '' ? $r['error'] : 'HTTP ' . $r['status']) . ')');
                }
                $rows = self::parseList($r['body']);
                $before = count($sets);
                $sets += $rows;
                if (count($sets) === $before) {
                    break;
                }
            }
            if ($sets === []) {
                return $this->listFailed($meta, 'The LDraw model list had no sets; the page may have changed');
            }
            ksort($sets, SORT_NATURAL);
            $tsv = '';
            foreach ($sets as $number => [$omr, $name]) {
                $tsv .= "$number\t$omr\t$name\n";
            }
            AtomicFile::write("$dir/omr-sets.tsv", $tsv);
            $meta->set('state', 'done');
            $meta->set('fetched', gmdate('Y-m-d\TH:i:s\Z'));
            $meta->set('sets', (string) count($sets));
            AtomicFile::write("$dir/omr.txt", $meta->toString());
            $this->log?->line('ldraw', 'OMR list: ' . count($sets) . ' sets');
            return ['ok' => true, 'error' => null, 'sets' => count($sets)];
        } finally {
            $lock->release();
        }
    }

    /**
     * The rows of one page of the set list: number => [OMR id, name]; only sets with a model.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function parseList(string $html): array
    {
        $out = [];
        preg_match_all('#<tr\b.*?</tr>#s', $html, $rows);
        foreach ($rows[0] as $row) {
            if (!preg_match('#/omr/sets/([0-9]{1,9})"#', $row, $id)) {
                continue;
            }
            $cell = static function (string $column) use ($row): string {
                return preg_match('#column\.' . preg_quote($column, '#') . '".*?<div[^>]*>(.*?)</div>#s', $row, $m)
                    ? Meta::clean(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
            };
            $number = $cell('number');
            $models = $cell('models_count');
            if (preg_match('/^[0-9]{1,8}-[0-9]{1,3}$/', $number) && ($models === '' || (int) $models > 0)) {
                $out[$number] = [$id[1], str_replace("\t", ' ', $cell('name'))];
            }
        }
        return $out;
    }

    /**
     * Fetches the main model of a set.
     *
     * @return array{ok: bool, error: ?string, kind: ?string, model?: string, file?: string, colours?: ?string, url?: string}
     */
    public function fetch(SetId $id): array
    {
        $found = $this->find($id);
        if ($found === null) {
            return ['ok' => false, 'error' => 'The LDraw OMR has no model of this set', 'kind' => 'not_in_omr'];
        }
        $url = $this->pageUrl($found['omr']);
        $page = $this->http->get($url);
        if ($page['status'] !== 200) {
            return $this->fetchFailed($url, $page);
        }
        // wire:click="mountAction('downloadModel', JSON.parse('{"model":1895}'), …)"
        if (!preg_match('#downloadModel\',\s*JSON\.parse\(\'\{\\\\u0022model\\\\u0022:([0-9]{1,9})\}#', $page['body'], $m)) {
            return ['ok' => false, 'error' => 'The OMR page of this set names no model; the page may have changed', 'kind' => 'omr_changed'];
        }
        $webgl = $this->baseUrl . '/webgl/omr/' . $m[1];
        $r = $this->http->get($webgl);
        if ($r['status'] !== 200) {
            return $this->fetchFailed($webgl, $r);
        }
        $files = json_decode($r['body'], true);
        $model = null;
        $file = null;
        $colours = null;
        foreach (is_array($files) ? $files : [] as $name => $dataUrl) {
            $text = is_string($dataUrl) ? self::dataUrl($dataUrl) : null;
            if ($text === null) {
                continue;
            }
            if (strtolower((string) $name) === 'ldconfig.ldr') {
                $colours = $text;
            } elseif ($model === null && preg_match('/\.(mpd|ldr)$/i', (string) $name)) {
                [$model, $file] = [$text, (string) $name];
            }
        }
        if ($model === null || strlen($model) > self::MAX_MODEL_BYTES || !SetModel::looksLikeLdraw($model)) {
            return ['ok' => false, 'error' => 'The OMR sent no usable model for this set', 'kind' => 'omr_changed'];
        }
        $this->log?->line('ldraw', "{$id->id()}: OMR model $file (" . strlen($model) . ' bytes)');
        return ['ok' => true, 'error' => null, 'kind' => null, 'model' => $model, 'file' => $file, 'colours' => $colours, 'url' => $url];
    }

    /** The content of a base64 data: URL, null for anything else. */
    private static function dataUrl(string $url): ?string
    {
        if (!preg_match('#^data:[a-z0-9.+/-]*(?:;[a-z0-9=.-]+)*;base64,#i', $url, $m)) {
            return null;
        }
        $text = base64_decode(substr($url, strlen($m[0])), true);
        return is_string($text) ? $text : null;
    }

    /** @param array{status: int, body: string, error: string} $r @return array{ok: bool, error: string, kind: string} */
    private function fetchFailed(string $url, array $r): array
    {
        $error = "Cannot reach $url (" . ($r['error'] !== '' ? $r['error'] : 'HTTP ' . $r['status']) . ')';
        $this->log?->line('ldraw', $error);
        return ['ok' => false, 'error' => $error, 'kind' => 'network'];
    }

    /** @return array{ok: bool, error: string, sets: int} */
    private function listFailed(Meta $meta, string $error): array
    {
        $meta->set('state', 'failed');
        $meta->set('error', $error);
        AtomicFile::write($this->dataDir . '/ldraw/omr.txt', $meta->toString());
        $this->log?->line('ldraw', $error);
        return ['ok' => false, 'error' => $error, 'sets' => 0];
    }
}

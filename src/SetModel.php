<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The LDraw models of a set (#42, #203, docs/adr/0009-omr-by-hand.md). A set can have several (an
 * official set's main model and its alternates, or the user's own): the first is model.mpd or
 * model.ldr with model.txt, as in earlier versions, the others model-2.mpd, model-3.ldr, … with
 * model-2.txt, … (key: value) saying where each came from, who made it and its licence. The files
 * stay directly in the set folder, so backups and every earlier folder keep working.
 *
 * Models are imported by the user: the LDraw OMR offers no download interface for programs, so the
 * user downloads the .mpd on library.ldraw.org and Studstash only reads its header
 * (ModelLicense): an accepted licence, or none for the user's own model; anything else is refused.
 */
final class SetModel
{
    /** The largest model file accepted. */
    public const MAX_BYTES = 64 << 20;
    /** The most models one set can have. */
    public const MAX_MODELS = 20;
    /** The set pages of the LDraw Official Model Repository; Studstash only links to them. */
    public const OMR_SET_URL = 'https://library.ldraw.org/omr/set/';

    public function __construct(private readonly Library $library, private readonly ?Log $log = null)
    {
    }

    /** Whether a text is an LDraw file: no binary data and at least one part reference (line type 1). */
    public static function looksLikeLdraw(string $text): bool
    {
        return !str_contains($text, "\0") && preg_match('/^\s*1\s+\S+(\s+-?[0-9.eE+-]+){12}\s+\S/m', $text) === 1;
    }

    /** The name of model $n's files without the extension: model, model-2, … */
    public static function stem(int $n): string
    {
        return $n === 1 ? 'model' : "model-$n";
    }

    /** The page of a set in the LDraw OMR ("6080" is 6080-1), null for other brands. */
    public static function omrUrl(SetId $id): ?string
    {
        return $id->brand === 'lego' ? self::OMR_SET_URL . rawurlencode($id->baseNumber() . '-' . ($id->variant() ?? '1')) : null;
    }

    /**
     * Every model of a set, by number.
     *
     * @return list<array{n: int, path: string, file: string, source: string, url: string, author: string, authors: list<string>, license: string, name: string, added: string}>
     */
    public function all(SetId $id): array
    {
        $dir = $this->library->dirOf($id);
        $found = [];
        foreach ($dir === null ? [] : (@scandir($dir) ?: []) as $entry) {
            if (!preg_match('/^model(?:-([0-9]{1,2}))?\.(mpd|ldr)$/', $entry, $m) || !is_file("$dir/$entry")) {
                continue;
            }
            $n = $m[1] === '' ? 1 : (int) $m[1];
            // model-1 would be the same as model; .mpd comes before .ldr, as in earlier versions
            if ($n < 1 || $n > self::MAX_MODELS || ($m[1] !== '' && $n === 1) || (isset($found[$n]) && $m[2] === 'ldr')) {
                continue;
            }
            $found[$n] = $entry;
        }
        ksort($found);
        $out = [];
        foreach ($found as $n => $file) {
            $out[] = $this->info($id, (string) $dir, $n, $file);
        }
        return $out;
    }

    /**
     * One model of a set (0: the first), null when it has none.
     *
     * @return ?array{n: int, path: string, file: string, source: string, url: string, author: string, authors: list<string>, license: string, name: string, added: string}
     */
    public function find(SetId $id, int $n = 0): ?array
    {
        foreach ($this->all($id) as $model) {
            if ($n === 0 || $model['n'] === $n) {
                return $model;
            }
        }
        return null;
    }

    /**
     * Adds a model to a set. Its header decides: an accepted licence (an OMR model), no licence
     * line (the user's own model), or refused.
     *
     * @param string $name the file name it came with
     * @return array{ok: bool, error: ?string, status: int, kind: ?string, n?: int}
     */
    public function add(string $rawId, string $text, string $name): array
    {
        $id = SetId::parse($rawId);
        $dir = $id === null ? null : $this->library->dirOf($id);
        if ($id === null || $dir === null) {
            return self::refused($id === null ? 400 : 404, $id === null ? 'Invalid set id: ' . trim($rawId) : 'Set not found', $id === null ? 'invalid' : 'not_found');
        }
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($extension, ['mpd', 'ldr'], true)) {
            return self::refused(400, 'Only LDraw files (.ldr, .mpd) can be used as a 3D model', 'not_ldraw');
        }
        if (strlen($text) > self::MAX_BYTES) {
            return self::refused(413, 'The model is larger than ' . (self::MAX_BYTES >> 20) . ' MB', 'too_large');
        }
        if (!self::looksLikeLdraw($text)) {
            return self::refused(400, 'This is not an LDraw model (.ldr or .mpd)', 'not_ldraw');
        }
        $header = ModelLicense::read($text);
        if (!$header['ok']) {
            $this->log?->line('ldraw', "{$id->id()}: model refused: {$header['error']}");
            return self::refused(422, (string) $header['error'], (string) $header['kind']);
        }
        $lock = Lock::acquire($this->library->dataDir, $id->path());
        try {
            $taken = [];
            foreach ($this->all($id) as $model) {
                if (sha1_file($model['path']) === sha1($text)) {
                    return self::refused(409, 'This set has this model already', 'duplicate');
                }
                $taken[$model['n']] = true;
            }
            $n = 1;
            while (isset($taken[$n])) {
                $n++;
            }
            if ($n > self::MAX_MODELS) {
                return self::refused(409, 'A set can have at most ' . self::MAX_MODELS . ' 3D models', 'too_many');
            }
            $meta = Meta::parse('');
            $meta->set('name', mb_substr(Meta::clean((string) preg_replace('/\.(mpd|ldr)$/i', '', $name)), 0, 200));
            $meta->set('source', $header['omr'] ? 'LDraw OMR' : 'upload');
            $meta->set('url', $header['omr'] ? self::omrUrl($id) : null);
            self::describe($meta, $header);
            $meta->set('added', gmdate('Y-m-d'));
            $meta->set('checked', gmdate('Y-m-d'));
            $file = self::stem($n) . ".$extension";
            $ok = AtomicFile::write("$dir/$file", $text) && AtomicFile::write("$dir/" . self::stem($n) . '.txt', $meta->toString());
            if (!$ok) {
                @unlink("$dir/$file");
            }
        } finally {
            $lock?->release();
        }
        $this->log?->line('ldraw', $ok ? "{$id->id()}: model $n added ($file, " . ($header['license'] !== '' ? $header['license'] : 'own model') . ')' : "{$id->id()}: cannot write $file");
        return $ok ? ['ok' => true, 'error' => null, 'status' => 200, 'kind' => null, 'n' => $n] : self::refused(500, "Cannot write $file", 'write');
    }

    /** @return array{ok: bool, error: ?string, status: int, kind: ?string} */
    public function remove(string $rawId, int $n): array
    {
        $id = SetId::parse($rawId);
        $model = $id === null || $n < 1 ? null : $this->find($id, $n);
        if ($id === null || $model === null) {
            return self::refused($id === null ? 400 : 404, $id === null ? 'Invalid set id: ' . trim($rawId) : 'This set has no such 3D model', $id === null ? 'invalid' : 'not_found');
        }
        $lock = Lock::acquire($this->library->dataDir, $id->path());
        @unlink($model['path']);
        @unlink(dirname($model['path']) . '/' . self::stem($n) . '.txt');
        $lock?->release();
        $this->log?->line('ldraw', "{$id->id()}: model $n removed");
        return ['ok' => true, 'error' => null, 'status' => 200, 'kind' => null];
    }

    /** @return array{n: int, path: string, file: string, source: string, url: string, author: string, authors: list<string>, license: string, name: string, added: string} */
    private function info(SetId $id, string $dir, int $n, string $file): array
    {
        $txt = "$dir/" . self::stem($n) . '.txt';
        $meta = Meta::read($txt);
        if ($meta === null || !$meta->has('checked')) {
            $meta = $this->backfill($id, "$dir/$file", $txt, $meta ?? Meta::parse(''));
        }
        $authors = $meta->all('author');
        return [
            'n' => $n, 'path' => "$dir/$file", 'file' => $file,
            'source' => (string) $meta->get('source'), 'url' => (string) $meta->get('url'),
            'author' => $authors[0] ?? '', 'authors' => $authors, 'license' => (string) $meta->get('license'),
            'name' => (string) ($meta->get('name') ?? ''), 'added' => (string) $meta->get('added'),
        ];
    }

    /**
     * Models of earlier versions (#42) have a model.txt without the authors of every file and with a
     * licence that was assumed, not read: the header is read once and the text file completed. A
     * model of the OMR keeps its source and address (its licence is irrevocable); a licence the file
     * does not name is dropped, so the page says "licence unknown" (#203).
     */
    private function backfill(SetId $id, string $path, string $txt, Meta $meta): Meta
    {
        $text = (int) @filesize($path) <= self::MAX_BYTES ? (string) @file_get_contents($path) : '';
        $header = ModelLicense::read($text);
        if ($header['authors'] === [] && $meta->get('author') !== null) {
            $header['authors'] = $meta->all('author');
        }
        if (($meta->get('source') ?? '') === '') {
            $meta->set('source', $header['omr'] ? 'LDraw OMR' : 'upload');
        }
        if ($meta->get('source') === 'LDraw OMR' && ($meta->get('url') ?? '') === '') {
            $meta->set('url', self::omrUrl($id));
        }
        self::describe($meta, $header);
        $meta->set('checked', gmdate('Y-m-d'));
        // no lock: add() holds the set's lock while it lists the models; the write is atomic
        if (AtomicFile::write($txt, $meta->toString())) {
            $this->log?->line('ldraw', "{$id->id()}: " . basename($txt) . ' completed from the model header');
        }
        return $meta;
    }

    /** @param array{license: string, authors: list<string>} $header */
    private static function describe(Meta $meta, array $header): void
    {
        $meta->setAll('author', $header['authors']);
        $meta->set('license', $header['license'] !== '' ? $header['license'] : null);
    }

    /** @return array{ok: false, error: string, status: int, kind: string} */
    private static function refused(int $status, string $error, string $kind): array
    {
        return ['ok' => false, 'error' => $error, 'status' => $status, 'kind' => $kind];
    }
}

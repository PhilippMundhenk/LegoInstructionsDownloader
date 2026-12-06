<?php

declare(strict_types=1);

namespace Studstash;

/**
 * A set's LDraw model (#42, docs/adr/0006-3d-viewer.md): model.mpd or model.ldr in the set folder,
 * with model.txt (key: value) saying where it came from, who made it and its licence. Models come
 * from the LDraw OMR or are uploaded (made with LeoCAD, Studio's LDraw export, …).
 */
final class SetModel
{
    public const FILES = ['model.mpd', 'model.ldr'];
    /** The largest model file accepted. */
    public const MAX_BYTES = 64 << 20;

    public function __construct(private readonly Library $library, private readonly ?Log $log = null)
    {
    }

    /** Whether a text is an LDraw file: no binary data and at least one part reference (line type 1). */
    public static function looksLikeLdraw(string $text): bool
    {
        return !str_contains($text, "\0") && preg_match('/^\s*1\s+\S+(\s+-?[0-9.eE+-]+){12}\s+\S/m', $text) === 1;
    }

    /**
     * The model of a set, null when it has none.
     *
     * @return ?array{path: string, file: string, source: string, url: string, author: string, license: string, name: string, added: string}
     */
    public function find(SetId $id): ?array
    {
        $dir = $this->library->dirOf($id);
        foreach ($dir === null ? [] : self::FILES as $file) {
            if (is_file("$dir/$file")) {
                $meta = Meta::read("$dir/model.txt");
                $info = ['path' => "$dir/$file", 'file' => $file];
                foreach (['source', 'url', 'author', 'license', 'name', 'added'] as $key) {
                    $info[$key] = (string) ($meta?->get($key) ?? '');
                }
                return $info;
            }
        }
        return null;
    }

    /**
     * Stores a model for a set, replacing an earlier one.
     *
     * @param array<string, string> $about source, url, license, name (the author comes from the file)
     * @return array{ok: bool, error: ?string, status: int}
     */
    public function save(string $rawId, string $text, string $extension, array $about): array
    {
        $id = SetId::parse($rawId);
        $dir = $id === null ? null : $this->library->dirOf($id);
        if ($id === null || $dir === null) {
            return ['ok' => false, 'error' => $id === null ? 'Invalid set id: ' . trim($rawId) : 'Set not found', 'status' => $id === null ? 400 : 404];
        }
        if (strlen($text) > self::MAX_BYTES) {
            return ['ok' => false, 'error' => 'The model is larger than ' . (self::MAX_BYTES >> 20) . ' MB', 'status' => 413];
        }
        if (!self::looksLikeLdraw($text)) {
            return ['ok' => false, 'error' => 'This is not an LDraw model (.ldr or .mpd)', 'status' => 400];
        }
        $file = $extension === 'ldr' ? 'model.ldr' : 'model.mpd';
        $meta = Meta::parse('');
        foreach (['source', 'url', 'license', 'name'] as $key) {
            if (($about[$key] ?? '') !== '') {
                $meta->set($key, mb_substr($about[$key], 0, 300));
            }
        }
        if (preg_match('/^\s*0\s+Author:\s*(.+)$/mi', $text, $m)) {
            $meta->set('author', mb_substr($m[1], 0, 200));
        }
        $meta->set('added', gmdate('Y-m-d'));
        $lock = Lock::acquire($this->library->dataDir, $id->path());
        try {
            $ok = AtomicFile::write("$dir/$file", $text) && AtomicFile::write("$dir/model.txt", $meta->toString());
            foreach (self::FILES as $other) {
                if ($ok && $other !== $file) {
                    @unlink("$dir/$other");
                }
            }
        } finally {
            $lock?->release();
        }
        $this->log?->line('ldraw', $ok ? "{$id->id()}: model saved ($file, " . ($about['source'] ?? '') . ')' : "{$id->id()}: cannot write $file");
        return $ok ? ['ok' => true, 'error' => null, 'status' => 200] : ['ok' => false, 'error' => "Cannot write $file", 'status' => 500];
    }

    /** @return array{ok: bool, error: ?string, status: int} */
    public function remove(string $rawId): array
    {
        $id = SetId::parse($rawId);
        $model = $id === null ? null : $this->find($id);
        if ($id === null || $model === null) {
            return ['ok' => false, 'error' => $id === null ? 'Invalid set id: ' . trim($rawId) : 'This set has no 3D model', 'status' => $id === null ? 400 : 404];
        }
        $lock = Lock::acquire($this->library->dataDir, $id->path());
        @unlink($model['path']);
        @unlink(dirname($model['path']) . '/model.txt');
        $lock?->release();
        $this->log?->line('ldraw', "{$id->id()}: model removed");
        return ['ok' => true, 'error' => null, 'status' => 200];
    }
}

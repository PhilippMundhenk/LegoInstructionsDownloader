<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Parts lists of MOCs and third-party sets the user imported (#22, docs/adr/0001-storage.md):
 * mocs/<slug>.tsv in the parts.tsv format with `# name`, `# source` and `# date`, imported from a
 * Rebrickable CSV or BrickLink XML file the user downloaded or bought. They are compared with the
 * parts library like catalog sets; nothing is fetched from the internet.
 */
final class Mocs
{
    public function __construct(private readonly string $dataDir)
    {
    }

    public function dir(): string
    {
        return $this->dataDir . '/mocs';
    }

    /** @return array<string, array{slug: string, name: string, source: string, date: string, rows: list<array<string, mixed>>}> by name */
    public function all(): array
    {
        $out = [];
        foreach (glob($this->dir() . '/*.tsv') ?: [] as $file) {
            $slug = basename($file, '.tsv');
            $list = preg_match(LooseParts::SLUG, $slug) ? PartsInventory::read($file) : null;
            if ($list === null) {
                continue;
            }
            $out[$slug] = [
                'slug' => $slug,
                'name' => ($list['meta']['name'] ?? '') !== '' ? $list['meta']['name'] : $slug,
                'source' => $list['meta']['source'] ?? '',
                'date' => $list['meta']['date'] ?? '',
                'rows' => $list['rows'],
            ];
        }
        uasort($out, fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        return $out;
    }

    /**
     * Imports a parts list file.
     *
     * @param array<string, array{name: string}> $colors the catalog's colours
     * @return array{ok: bool, error: ?string, slug: ?string}
     */
    public function import(string $content, string $fileName, string $name, string $source, array $colors): array
    {
        $rows = PartsImport::parse($content, $colors);
        if (is_string($rows)) {
            return ['ok' => false, 'error' => Meta::clean($fileName) . ": $rows", 'slug' => null];
        }
        $name = mb_substr(Meta::clean($name !== '' ? $name : (string) preg_replace('/\.[A-Za-z]+$/', '', $fileName)), 0, 100);
        if ($name === '') {
            return ['ok' => false, 'error' => 'The MOC needs a name', 'slug' => null];
        }
        if (!is_dir($this->dir()) && !@mkdir($this->dir(), 0777, true)) {
            return ['ok' => false, 'error' => 'Could not create mocs/', 'slug' => null];
        }
        $base = ManualSets::numberFor($name);
        $slug = $base;
        for ($n = 2; is_file($this->dir() . "/$slug.tsv"); $n++) {
            $slug = "$base-$n";
        }
        $meta = ['name' => $name, 'source' => mb_substr(Meta::clean($source), 0, 100), 'date' => gmdate('Y-m-d')];
        return PartsInventory::write($this->dir() . "/$slug.tsv", $meta, $rows, true)
            ? ['ok' => true, 'error' => null, 'slug' => $slug]
            : ['ok' => false, 'error' => 'Could not write the MOC', 'slug' => null];
    }

    /** @return array{ok: bool, error: ?string} */
    public function delete(string $slug): array
    {
        $file = $this->dir() . "/$slug.tsv";
        if (!preg_match(LooseParts::SLUG, $slug) || !is_file($file)) {
            return ['ok' => false, 'error' => 'No such MOC'];
        }
        return @unlink($file) ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'Could not delete the MOC'];
    }
}

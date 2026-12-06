<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Reads set folders written by earlier versions (docs/adr/0001-storage.md, "Old folders"):
 * v1 with data.json, v2 with name.txt (+ id.txt and the raw page), v0 with only PDFs and pictures.
 */
final class Legacy
{
    /** The set.txt content such a folder stands for; null when the folder is not a set. */
    public static function meta(string $dir, string $number, array $files): ?Meta
    {
        $hasJson = in_array('data.json', $files, true);
        $hasName = in_array('name.txt', $files, true);
        $hasAsset = (bool) preg_grep('/\.(pdf|png|jpe?g)$/i', $files);
        if (!$hasJson && !$hasName && !$hasAsset) {
            return null;
        }
        $meta = Meta::parse('');
        $meta->set('id', 'lego/' . $number);
        $meta->set('brand', 'lego');
        $meta->set('number', $number);

        $name = null;
        $allowed = null;
        if ($hasJson) {
            $json = json_decode((string) @file_get_contents($dir . '/data.json'), true);
            if (is_array($json)) {
                $name = self::titleFromJson($json);
                $allowed = self::allowedPdfs($json);
            }
        }
        if ($hasName) {
            // name.txt is how the UI renamed sets, so it wins over data.json
            $text = trim((string) @file_get_contents($dir . '/name.txt'));
            $name = $text !== '' ? $text : $name;
        }
        if ($name === null && in_array($number, $files, true)) {
            $name = LegoSource::parseName((string) @file_get_contents($dir . '/' . $number), $number);
        }
        $meta->set('name', $name ?? "Set $number");

        $image = Files::mainImage($files, $number);
        if ($image !== null) {
            $meta->set('image', $image);
        }
        if ($allowed !== null) {
            $keep = array_values(array_filter(Files::pdfs($files), fn (string $pdf): bool => isset($allowed[$pdf])));
            $meta->setAll('instruction', $keep);
        }
        $meta->set('source', 'lego.com');
        $mtime = @filemtime($dir);
        $meta->set('added', gmdate('Y-m-d', $mtime === false ? time() : $mtime));
        if (in_array('sold.txt', $files, true)) {
            $sold = (string) @file_get_contents($dir . '/sold.txt');
            $meta->set('sold', preg_match('/\d{4}-\d{2}-\d{2}/', $sold, $m) ? $m[0] : 'yes');
        }
        $meta->set('migrated_from', $hasJson ? 'data.json' : ($hasName ? 'name.txt' : 'files'));
        return $meta;
    }

    /** display_title of the cached lego.com search response, de-de first as in v1. */
    public static function titleFromJson(array $json): ?string
    {
        $locales = $json['hits']['hits'][0]['_source']['locale'] ?? null;
        if (!is_array($locales)) {
            return null;
        }
        foreach (['de-de', 'en-us', 'en-gb'] as $preferred) {
            if (!empty($locales[$preferred]['display_title'])) {
                return (string) $locales[$preferred]['display_title'];
            }
        }
        foreach ($locales as $entry) {
            if (is_array($entry) && !empty($entry['display_title'])) {
                return (string) $entry['display_title'];
            }
        }
        return null;
    }

    /**
     * The canonical PDF names of a data.json, so duplicate language copies are hidden.
     *
     * product_versions[] has one entry per region, each with its own building_instructions[]: the
     * same build with a different PDF per locale. The key is (type, sequence.element): type keeps a
     * core booklet apart from an alternative build (both can be element 1), element keeps the
     * booklets of one build apart (a 3-in-1 has core elements 1, 2 and 3). Locale copies land on
     * the same key; the first wins. Without both fields the file name is the key. Null when the
     * json has no usable product_versions (all PDFs are then shown).
     *
     * @return array<string, true>|null
     */
    public static function allowedPdfs(array $json): ?array
    {
        $versions = $json['hits']['hits'][0]['_source']['product_versions'] ?? null;
        if (!is_array($versions)) {
            return null;
        }
        $allowed = [];
        $seen = [];
        foreach ($versions as $version) {
            $instructions = is_array($version) ? ($version['building_instructions'] ?? null) : null;
            if (!is_array($instructions)) {
                continue;
            }
            foreach ($instructions as $bi) {
                $url = is_array($bi) ? ($bi['file']['url'] ?? null) : null;
                if (!is_string($url) || $url === '') {
                    continue;
                }
                $file = basename($url);
                $type = $bi['type'] ?? null;
                $element = $bi['sequence']['element'] ?? null;
                $key = (is_string($type) && $type !== '') || $element !== null
                    ? 'k:' . (is_string($type) ? $type : '') . '|' . (string) $element
                    : 'file:' . $file;
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $allowed[$file] = true;
                }
            }
        }
        return $allowed === [] ? null : $allowed;
    }
}

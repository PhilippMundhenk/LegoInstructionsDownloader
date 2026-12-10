<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Who made an LDraw model and under which licence, from its header lines (#203, docs/SOURCES.md,
 * "LDraw Official Model Repository"). Models of the OMR carry `0 Author:` and `0 !LICENSE` lines in
 * every file of the MPD. Only the licences of the LDraw.org Contributor Agreement are accepted:
 * CC BY 4.0, CC0 1.0, "CC BY 2.0 and CC BY 4.0" (older models) and CCAL 2.0 (the legacy agreement,
 * Creative Commons Attribution 2.0). Any other licence line refuses the file, and so does a model of
 * the OMR (`0 !LDRAW_ORG Model`) without one. A file with neither (the user's own model, made with
 * LeoCAD or exported from Studio) is the user's own and has no licence to show. The file itself is
 * stored byte for byte; nothing here changes it.
 */
final class ModelLicense
{
    /** The licence lines of the Contributor Agreement (without ": see CAreadme.txt") => short name. */
    public const ACCEPTED = [
        'licensed under cc by 4.0' => 'CC BY 4.0',
        'marked with cc0 1.0' => 'CC0 1.0',
        'licensed under cc by 2.0 and cc by 4.0' => 'CC BY 2.0 and CC BY 4.0',
        'redistributable under ccal version 2.0' => 'CCAL 2.0',
    ];

    /** Short name => the licences it names and their texts on creativecommons.org. */
    public const LINKS = [
        'CC BY 4.0' => ['CC BY 4.0' => 'https://creativecommons.org/licenses/by/4.0/'],
        'CC0 1.0' => ['CC0 1.0' => 'https://creativecommons.org/publicdomain/zero/1.0/'],
        'CC BY 2.0 and CC BY 4.0' => ['CC BY 2.0' => 'https://creativecommons.org/licenses/by/2.0/', 'CC BY 4.0' => 'https://creativecommons.org/licenses/by/4.0/'],
        // "CCAL version 2.0 should be read to mean CC BY 2.0" (CAreadme.txt)
        'CCAL 2.0' => ['CCAL 2.0' => 'https://creativecommons.org/licenses/by/2.0/'],
    ];

    /** At most this many authors are kept for the credit. */
    public const MAX_AUTHORS = 20;

    /**
     * Reads the header lines of a model's files. An MPD holds the model's own files (`!LDRAW_ORG
     * Model` or `Unofficial_Model`, or no such line) and may embed parts (`!LDRAW_ORG Part`,
     * `Unofficial_Part`, …): the parts keep their own, unaltered licence lines and are not checked
     * here (CAreadme.txt §4); only the model's files decide.
     *
     * @return array{ok: bool, kind: ?string, error: ?string, license: string, author: string, authors: list<string>, omr: bool}
     *         license '' for the user's own model; kind `license_refused` or `no_license` when refused
     */
    public static function read(string $text): array
    {
        /** @var list<array{type: ?string, licenses: list<string>, authors: list<string>}> $blocks */
        $blocks = [['type' => null, 'licenses' => [], 'authors' => []]];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            if (preg_match('/^\s*0\s+FILE\s/i', $line)) {
                $blocks[] = ['type' => null, 'licenses' => [], 'authors' => []];
                continue;
            }
            if (!preg_match('/^\s*0\s+(!LICENSE|Author:|!LDRAW_ORG)\s*(.*?)\s*$/i', $line, $m)) {
                continue;
            }
            $last = count($blocks) - 1;
            $value = Meta::clean($m[2]);
            $what = strtolower($m[1]);
            if ($what === '!ldraw_org') {
                $blocks[$last]['type'] ??= $value;
            } elseif ($what === 'author:') {
                if ($value !== '') {
                    $blocks[$last]['authors'][] = mb_substr($value, 0, 200);
                }
            } else {
                $blocks[$last]['licenses'][] = mb_substr($value, 0, 200);
            }
        }
        $license = null;
        $refused = null;
        $authors = [];
        $omr = false;
        foreach ($blocks as $block) {
            $isModel = $block['type'] === null || preg_match('/^(unofficial_)?model\b/i', $block['type']) === 1;
            if (!$isModel) {
                continue; // an embedded part
            }
            $omr = $omr || $block['type'] !== null;
            foreach ($block['licenses'] as $line) {
                $short = self::short($line);
                if ($short === null) {
                    $refused ??= $line;
                } else {
                    $license ??= $short;
                }
            }
            foreach ($block['authors'] as $author) {
                if (count($authors) < self::MAX_AUTHORS && !in_array($author, $authors, true)) {
                    $authors[] = $author;
                }
            }
        }
        $out = ['ok' => true, 'kind' => null, 'error' => null, 'license' => $license ?? '', 'author' => $authors[0] ?? '', 'authors' => $authors, 'omr' => $omr];
        if ($refused !== null) {
            return ['ok' => false, 'kind' => 'license_refused', 'error' => "The licence \"$refused\" is not one Studstash accepts (CC BY 4.0, CC0 1.0, CC BY 2.0 and CC BY 4.0, CCAL 2.0)"] + $out;
        }
        if ($license === null && $omr) {
            return ['ok' => false, 'kind' => 'no_license', 'error' => 'This LDraw model has no licence line, so Studstash cannot keep it'] + $out;
        }
        return $out;
    }

    /** The short name of an accepted licence line, null for any other. */
    public static function short(string $line): ?string
    {
        $key = strtolower((string) preg_replace('/\s+/', ' ', trim((string) preg_replace('/\s*:\s*see\s+\S+\s*$/i', '', $line))));
        return self::ACCEPTED[$key] ?? null;
    }

    /**
     * The licences a short name stands for, each with the address of its text; empty for an unknown one.
     *
     * @return array<string, string>
     */
    public static function links(string $short): array
    {
        return self::LINKS[$short] ?? [];
    }
}

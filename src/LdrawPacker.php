<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Turns a set's LDraw model (#42, docs/adr/0006-3d-viewer.md) into one self-contained text: the model
 * itself, then every part, sub-part and primitive it uses as an embedded `0 FILE` block (the "packed"
 * MPD form that three.js' LDrawLoader reads without asking for anything else). Files the model
 * defines itself are kept; the others come from the resolver (the parts library). A file that cannot
 * be found becomes an empty block, so the browser never searches for it, and is reported.
 */
final class LdrawPacker
{
    /** A model with more files than this is not packed further (a broken or hostile file). */
    public const MAX_FILES = 20000;

    /**
     * A file name as three.js' LDrawLoader keys it: lower case, forward slashes, `s/` below `parts/`
     * and `48/` below `p/`.
     */
    public static function key(string $name): string
    {
        $name = strtolower(str_replace('\\', '/', trim($name)));
        if (str_starts_with($name, 's/')) {
            return 'parts/' . $name;
        }
        return str_starts_with($name, '48/') ? 'p/' . $name : $name;
    }

    /**
     * The files a text refers to (line type 1), as keys, in order of appearance, without duplicates.
     *
     * @return list<string>
     */
    public static function references(string $text): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            // 1 <colour> x y z a b c d e f g h i <file>: the file is the rest of the line after 14 tokens
            if (preg_match('/^\s*1\s+(?:\S+\s+){13}(\S.*?)\s*$/', $line, $m)) {
                $out[self::key($m[1])] = true;
            }
        }
        return array_keys($out);
    }

    /**
     * The `0 FILE` blocks of a text, by key, in order; the text before the first block (an .ldr has
     * only that) under the key ''.
     *
     * @return array<string, string>
     */
    public static function blocks(string $text): array
    {
        $blocks = [];
        $current = '';
        $buffer = '';
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            if (preg_match('/^\s*0\s+FILE\s+(\S.*?)\s*$/', $line, $m)) {
                $blocks[$current] = ($blocks[$current] ?? '') . $buffer;
                $current = self::key($m[1]);
                $buffer = '';
                continue;
            }
            $buffer .= $line . "\n";
        }
        $blocks[$current] = ($blocks[$current] ?? '') . $buffer;
        if (trim($blocks['']) === '') {
            unset($blocks['']);
        }
        return $blocks;
    }

    /**
     * @param string $model the model as stored (.ldr or .mpd)
     * @param string $main the name of the main model when the text has no `0 FILE` line of its own
     * @param callable(string): ?string $resolve a key gives the file's text, or null when it is unknown
     * @return array{text: string, missing: list<string>, files: int}
     */
    public static function pack(string $model, string $main, callable $resolve): array
    {
        $blocks = self::blocks($model);
        if (isset($blocks[''])) {
            // an .ldr, or text before the first FILE line: that is the main model
            $blocks = [self::key($main) => $blocks['']] + $blocks;
            unset($blocks['']);
        }
        $queue = [];
        foreach ($blocks as $text) {
            array_push($queue, ...self::references($text));
        }
        $missing = [];
        while ($queue !== [] && count($blocks) < self::MAX_FILES) {
            $name = array_shift($queue);
            if (isset($blocks[$name])) {
                continue;
            }
            $text = $resolve($name);
            if ($text === null) {
                $missing[] = $name;
                $blocks[$name] = "0 Missing in the parts library\n";
                continue;
            }
            $blocks[$name] = str_replace(["\r\n", "\r"], "\n", $text);
            array_push($queue, ...self::references($text));
        }
        $out = '';
        foreach ($blocks as $name => $text) {
            $out .= "0 FILE $name\n" . rtrim($text, "\n") . "\n";
        }
        return ['text' => $out, 'missing' => $missing, 'files' => count($blocks)];
    }
}

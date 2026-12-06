<?php

declare(strict_types=1);

namespace Studstash;

/**
 * A "key: value" text file such as set.txt (docs/adr/0001-storage.md). Keys may repeat to form a
 * list. Order, comments and unknown keys survive a rewrite.
 */
final class Meta
{
    /** @var list<array{0: ?string, 1: string}> key and value; key null for a line kept as it is */
    private array $lines = [];

    public static function parse(string $text): self
    {
        $meta = new self();
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        foreach (preg_split('/\r\n|\n|\r/', $text) ?: [] as $line) {
            if (preg_match('/^([a-z_]+):[ \t]?(.*)$/', $line, $m)) {
                $meta->lines[] = [$m[1], trim($m[2])];
            } elseif (trim($line) !== '') {
                $meta->lines[] = [null, $line];
            }
        }
        return $meta;
    }

    public static function read(string $path): ?self
    {
        if (!is_file($path)) {
            return null;
        }
        $text = @file_get_contents($path);
        return is_string($text) ? self::parse($text) : null;
    }

    public function get(string $key): ?string
    {
        foreach ($this->lines as [$k, $v]) {
            if ($k === $key) {
                return $v;
            }
        }
        return null;
    }

    /** @return list<string> */
    public function all(string $key): array
    {
        $out = [];
        foreach ($this->lines as [$k, $v]) {
            if ($k === $key) {
                $out[] = $v;
            }
        }
        return $out;
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    /** Sets one value (null removes the key), in place of the first occurrence. */
    public function set(string $key, ?string $value): void
    {
        $this->setAll($key, $value === null ? [] : [$value]);
    }

    /** @param list<string> $values replaces every value of $key, at the place of the first one */
    public function setAll(string $key, array $values): void
    {
        if (!preg_match('/^[a-z_]+$/', $key)) {
            throw new \InvalidArgumentException("invalid key: $key");
        }
        $new = array_map(fn (string $v): array => [$key, self::clean($v)], $values);
        $out = [];
        $placed = false;
        foreach ($this->lines as $line) {
            if ($line[0] !== $key) {
                $out[] = $line;
            } elseif (!$placed) {
                array_push($out, ...$new);
                $placed = true;
            }
        }
        if (!$placed) {
            array_push($out, ...$new);
        }
        $this->lines = $out;
    }

    public function toString(): string
    {
        $text = '';
        foreach ($this->lines as [$k, $v]) {
            $text .= ($k === null ? $v : "$k: $v") . "\n";
        }
        return $text;
    }

    /** One line of text: whitespace collapsed, control characters removed. */
    public static function clean(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';
        $value = preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', '', $value) ?? '';
        return trim($value);
    }
}

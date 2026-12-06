<?php

declare(strict_types=1);

namespace Studstash;

/**
 * A set's identity, "<brand>/<number>" (docs/adr/0001-storage.md). A bare LEGO number means
 * "lego/<number>". Brand and number never contain dots or slashes, so the id is a safe path.
 */
final class SetId
{
    public const LEGO_NUMBER = '/^[0-9]{1,8}(-[0-9]{1,3})?$/';

    private function __construct(public readonly string $brand, public readonly string $number)
    {
    }

    public static function parse(string $raw): ?self
    {
        $raw = trim($raw);
        if (preg_match(self::LEGO_NUMBER, $raw)) {
            return new self('lego', $raw);
        }
        if (!preg_match('#^([a-z][a-z0-9-]{0,31})/([A-Za-z0-9][A-Za-z0-9_-]{0,63})$#', $raw, $m)) {
            return null;
        }
        if ($m[1] === 'lego' && !preg_match(self::LEGO_NUMBER, $m[2])) {
            return null;
        }
        return new self($m[1], $m[2]);
    }

    public function id(): string
    {
        return $this->brand . '/' . $this->number;
    }

    /** Folder relative to the data folder. */
    public function path(): string
    {
        return 'sets/' . $this->id();
    }

    /** The LEGO number without its variant ("6080-1" gives "6080"). */
    public function baseNumber(): string
    {
        return explode('-', $this->number, 2)[0];
    }

    public function variant(): ?string
    {
        $parts = explode('-', $this->number, 2);
        return $this->brand === 'lego' && isset($parts[1]) ? $parts[1] : null;
    }
}

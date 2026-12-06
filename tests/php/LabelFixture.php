<?php

declare(strict_types=1);

namespace Studstash\Tests;

/** A black-and-white PNG of a given size, made without GD, for the label tests (#35). */
trait LabelFixture
{
    protected static function png(int $width, int $height): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        $rows = str_repeat("\0" . str_repeat("\xFF", $width), $height);
        return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 0, 0, 0, 0))
            . $chunk('IDAT', (string) gzcompress($rows)) . $chunk('IEND', '');
    }
}

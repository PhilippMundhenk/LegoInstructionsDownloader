<?php

declare(strict_types=1);

namespace Studstash;

/** Writes a file so that readers see the old or the new content, never a part of it. */
final class AtomicFile
{
    public static function write(string $path, string $content): bool
    {
        $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $content) === false) {
            return false;
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return false;
        }
        return true;
    }
}

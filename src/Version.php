<?php

declare(strict_types=1);

namespace Studstash;

/** The version of the running app: STUDSTASH_VERSION (set when the image is built), "dev" otherwise. */
final class Version
{
    /** @param array<string, string>|null $env defaults to the process environment */
    public static function current(?array $env = null): string
    {
        $env ??= getenv();
        $version = trim((string) ($env['STUDSTASH_VERSION'] ?? ''));
        return preg_match('/^[0-9A-Za-z][0-9A-Za-z._+-]{0,40}$/', $version) ? $version : 'dev';
    }
}

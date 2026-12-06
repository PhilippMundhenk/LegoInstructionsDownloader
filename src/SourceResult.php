<?php

declare(strict_types=1);

namespace Studstash;

/** What a source found for a set: its name, the page it came from and the files to download. */
final class SourceResult
{
    /** @param list<string> $assets URLs of instructions, their thumbnails and pictures */
    public function __construct(
        public readonly ?string $name,
        public readonly string $pageUrl,
        public readonly array $assets,
    ) {
    }
}

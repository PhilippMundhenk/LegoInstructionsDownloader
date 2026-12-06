<?php

declare(strict_types=1);

namespace Studstash;

/** One set a catalog knows under a number: what the page shows when it asks "which one?". */
final class SetCandidate
{
    public function __construct(
        public readonly SetId $id,
        public readonly string $name,
        public readonly ?int $year = null,
        public readonly ?int $pieces = null,
        public readonly ?string $image = null,
    ) {
    }

    /** @return array{id: string, number: string, name: string, year: ?int, pieces: ?int, image: ?string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id->id(),
            'number' => $this->id->number,
            'name' => $this->name,
            'year' => $this->year,
            'pieces' => $this->pieces,
            'image' => $this->image,
        ];
    }
}

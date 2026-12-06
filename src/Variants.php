<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Decides when a typed number needs the question "which one?" (#16). Variants are different sets
 * (375-1 and 375-2 share a number and nothing else), so a bare number that the catalog knows under
 * several variants is not guessed. A variant typed on purpose, a bare number that already has its
 * folder and a number with at most one variant are taken as typed: a folder without a variant stays
 * without one.
 */
final class Variants
{
    public function __construct(private readonly VariantCatalog $catalog, private readonly Library $library)
    {
    }

    /** @return list<array<string, mixed>> the candidates to choose from, empty when nothing needs asking */
    public function choices(SetId $typed): array
    {
        if ($typed->brand !== 'lego' || $typed->variant() !== null || $this->library->dirOf($typed) !== null) {
            return [];
        }
        $all = $this->catalog->variants($typed->baseNumber());
        if (count($all) < 2) {
            return [];
        }
        return array_map(
            fn (SetCandidate $c): array => $c->toArray() + ['owned' => $this->library->dirOf($c->id) !== null],
            $all,
        );
    }

    /** @return list<array<string, mixed>> every variant the catalog knows for the number, to show before asking */
    public function candidates(SetId $typed): array
    {
        return $typed->brand !== 'lego' ? [] : array_map(
            fn (SetCandidate $c): array => $c->toArray() + ['owned' => $this->library->dirOf($c->id) !== null],
            $this->catalog->variants($typed->baseNumber()),
        );
    }
}

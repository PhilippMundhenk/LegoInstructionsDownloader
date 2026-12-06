<?php

declare(strict_types=1);

namespace Studstash;

/**
 * A catalog of LEGO sets that knows the variants of a number (6080-1, 6080-2) with name, year and
 * picture. RebrickableSets reads the catalog dump (#18); a richer catalog (indexes, other brands)
 * plugs in by implementing this interface.
 */
interface VariantCatalog
{
    /** @return list<SetCandidate> every variant of a base number ("375"), in variant order */
    public function variants(string $baseNumber): array;

    /** The set for an id with a variant; a bare id gives its only variant, or null when there are several. */
    public function find(SetId $id): ?SetCandidate;
}

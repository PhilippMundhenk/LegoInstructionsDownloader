<?php

declare(strict_types=1);

namespace Studstash;

/** Where a set's name, pictures and instructions come from. More sources follow in #15. */
interface Source
{
    /** Short name recorded as "source" in set.txt. */
    public function name(): string;

    /** @throws SourceException when the source cannot tell anything about the set */
    public function lookup(SetId $id): SourceResult;
}

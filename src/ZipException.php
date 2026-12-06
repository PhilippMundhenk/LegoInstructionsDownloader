<?php

declare(strict_types=1);

namespace Studstash;

/** A zip archive that cannot be written or read (or that is not safe to read). */
final class ZipException extends \RuntimeException
{
}

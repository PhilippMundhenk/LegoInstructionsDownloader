<?php

declare(strict_types=1);

namespace Studstash;

/** An exclusive flock() on <data>/locks/<name>.lock, held until release() or the end of the request. */
final class Lock
{
    /** @param resource $handle */
    private function __construct(private $handle)
    {
    }

    /**
     * Null when the lock file cannot be created (for example a read-only data folder), or, with
     * $wait false, when someone else holds the lock.
     */
    public static function acquire(string $dataDir, string $name, bool $wait = true): ?self
    {
        $path = $dataDir . '/locks/' . $name . '.lock';
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            return null;
        }
        $handle = @fopen($path, 'c');
        if ($handle === false) {
            return null;
        }
        if (!flock($handle, $wait ? LOCK_EX : LOCK_EX | LOCK_NB)) {
            fclose($handle);
            return null;
        }
        return new self($handle);
    }

    public function release(): void
    {
        if (is_resource($this->handle)) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
        }
    }
}

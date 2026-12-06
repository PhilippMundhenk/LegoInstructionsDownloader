<?php

declare(strict_types=1);

namespace Studstash;

/** The download log that the container forwards to `docker logs` and the UI shows. */
final class Log
{
    public function __construct(public readonly string $file)
    {
    }

    public function line(string $scope, string $message): void
    {
        $line = sprintf("[%s] [%s] %s\n", gmdate('Y-m-d\TH:i:s\Z'), $scope, $message);
        $flags = FILE_APPEND | (str_starts_with($this->file, 'php://') ? 0 : LOCK_EX);
        if (@file_put_contents($this->file, $line, $flags) === false) {
            error_log('[studstash] ' . rtrim($line));
        }
    }

    /** The last $max bytes, starting at a full line. Null when the file cannot be read. */
    public function tail(int $max = 262144): ?string
    {
        $size = is_file($this->file) ? filesize($this->file) : false;
        $fh = $size === false ? false : @fopen($this->file, 'rb');
        if ($fh === false) {
            return null;
        }
        $prefix = '';
        if ($size > $max) {
            fseek($fh, $size - $max);
            fgets($fh);
            $prefix = "... (truncated) ...\n";
        }
        $text = stream_get_contents($fh);
        fclose($fh);
        return $prefix . $text;
    }
}

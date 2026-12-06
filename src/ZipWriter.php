<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Writes a zip archive file by file, without the zip extension of PHP (the image does not have it)
 * and without holding it in memory: text is deflated, files that are compressed already (PDFs,
 * pictures) are stored. No zip64: an archive is at most 4 GB and 65535 files.
 */
final class ZipWriter
{
    /** @var resource */
    private $handle;
    /** @var list<array{name: string, method: int, time: int, date: int, crc: int, csize: int, size: int, offset: int}> */
    private array $entries = [];
    private int $offset = 0;

    public function __construct(private readonly string $path)
    {
        $handle = @fopen($path, 'wb');
        if ($handle === false) {
            throw new ZipException("cannot write $path");
        }
        $this->handle = $handle;
    }

    /** Adds a file from memory, deflated when that makes it smaller. */
    public function addString(string $name, string $content, int $mtime): void
    {
        $deflated = gzdeflate($content, 6);
        $method = $deflated !== false && strlen($deflated) < strlen($content) ? 8 : 0;
        $data = $method === 8 ? (string) $deflated : $content;
        $this->entry($name, $method, $mtime, (int) hexdec(hash('crc32b', $content)), strlen($data), strlen($content), $data);
    }

    /** Adds a file from the disk, stored as it is (it is read twice: for its checksum and its data). */
    public function addFile(string $name, string $file): void
    {
        $size = @filesize($file);
        $crc = @hash_file('crc32b', $file);
        $in = @fopen($file, 'rb');
        if ($size === false || $crc === false || $in === false) {
            throw new ZipException("cannot read $file");
        }
        $this->header($name, 0, (int) @filemtime($file), (int) hexdec($crc), $size, $size);
        $written = 0;
        while (!feof($in)) {
            $chunk = (string) fread($in, 1 << 20);
            $written += strlen($chunk);
            $this->put($chunk);
        }
        fclose($in);
        if ($written !== $size) {
            throw new ZipException("$file changed while it was read");
        }
    }

    public function close(): void
    {
        $start = $this->offset;
        foreach ($this->entries as $e) {
            $this->put(pack('VvvvvvvVVVvvvvvVV', 0x02014b50, (3 << 8) | 20, 20, 0x0800, $e['method'], $e['time'], $e['date'], $e['crc'], $e['csize'], $e['size'], strlen($e['name']), 0, 0, 0, 0, 0100644 << 16, $e['offset']) . $e['name']);
        }
        $count = count($this->entries);
        $this->put(pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, $this->offset - $start, $start, 0));
        if (!fclose($this->handle)) {
            throw new ZipException("cannot write {$this->path}");
        }
    }

    private function entry(string $name, int $method, int $mtime, int $crc, int $csize, int $size, string $data): void
    {
        $this->header($name, $method, $mtime, $crc, $csize, $size);
        $this->put($data);
    }

    private function header(string $name, int $method, int $mtime, int $crc, int $csize, int $size): void
    {
        if (count($this->entries) >= 65535 || $size >= 0xFFFFFFFF || $csize >= 0xFFFFFFFF || $this->offset >= 0xFFFFFFFF) {
            throw new ZipException('the archive would be too large for a zip file (4 GB or 65535 files)');
        }
        // MS-DOS time and date; zips cannot hold dates before 1980
        $t = getdate(max($mtime, 315532800));
        $time = ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2);
        $date = (($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];
        $this->entries[] = ['name' => $name, 'method' => $method, 'time' => $time, 'date' => $date, 'crc' => $crc, 'csize' => $csize, 'size' => $size, 'offset' => $this->offset];
        $this->put(pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $method, $time, $date, $crc, $csize, $size, strlen($name), 0) . $name);
    }

    private function put(string $bytes): void
    {
        if ($bytes !== '' && @fwrite($this->handle, $bytes) !== strlen($bytes)) {
            throw new ZipException("cannot write {$this->path} (disk full?)");
        }
        $this->offset += strlen($bytes);
    }
}

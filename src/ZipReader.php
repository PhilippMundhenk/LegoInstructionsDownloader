<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Reads a zip archive without the zip extension. It trusts nothing in the file: sizes are checked
 * while the data is read, an entry is never read into memory as a whole (a sink gets chunks), and
 * what it does not know (encryption, zip64, other compression) is refused.
 *
 * @phpstan-type Entry array{name: string, method: int, flags: int, crc: int, csize: int, size: int, offset: int, attr: int}
 */
final class ZipReader
{
    private const CHUNK = 1 << 20;

    /** @var resource */
    private $handle;
    /** @var list<array{name: string, method: int, flags: int, crc: int, csize: int, size: int, offset: int, attr: int}> */
    private array $entries = [];

    /** @param bool $directory false: no directory is read, entries come from an index made earlier (LdrawLibrary, #42) */
    public function __construct(private readonly string $path, bool $directory = true)
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new ZipException('cannot open the archive');
        }
        $this->handle = $handle;
        if ($directory) {
            $this->readDirectory();
        }
    }

    public function __destruct()
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    /** @return list<array{name: string, method: int, flags: int, crc: int, csize: int, size: int, offset: int, attr: int}> */
    public function entries(): array
    {
        return $this->entries;
    }

    /** Whether an entry is a symbolic link (Unix mode in the high bits of the attributes). */
    public static function isLink(array $entry): bool
    {
        return (($entry['attr'] >> 16) & 0170000) === 0120000;
    }

    /**
     * Passes the data of an entry to $sink in chunks and checks its size and checksum; at most
     * $limit bytes are produced.
     *
     * @param array{name: string, method: int, flags: int, crc: int, csize: int, size: int, offset: int, attr: int} $entry
     * @param callable(string): void $sink
     */
    public function stream(array $entry, callable $sink, int $limit): void
    {
        if ($entry['size'] > $limit) {
            throw new ZipException("{$entry['name']} is larger than the limit");
        }
        if (fseek($this->handle, $entry['offset']) !== 0 || fread($this->handle, 4) !== "PK\x03\x04") {
            throw new ZipException("{$entry['name']}: bad entry header");
        }
        $local = unpack('vversion/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnlen/velen', (string) fread($this->handle, 26));
        if ($local === false || fseek($this->handle, $entry['offset'] + 30 + $local['nlen'] + $local['elen']) !== 0) {
            throw new ZipException("{$entry['name']}: bad entry header");
        }
        $context = $entry['method'] === 8 ? inflate_init(ZLIB_ENCODING_RAW) : null;
        $hash = hash_init('crc32b');
        $left = $entry['csize'];
        $produced = 0;
        while ($left > 0) {
            $chunk = fread($this->handle, min(self::CHUNK, $left));
            if ($chunk === false || $chunk === '') {
                throw new ZipException("{$entry['name']}: the archive is cut off");
            }
            $left -= strlen($chunk);
            if ($context !== null) {
                $chunk = @inflate_add($context, $chunk, $left > 0 ? ZLIB_NO_FLUSH : ZLIB_FINISH);
                if ($chunk === false) {
                    throw new ZipException("{$entry['name']}: damaged data");
                }
            }
            $produced += strlen($chunk);
            // the declared size is a promise: more data than that is a bomb or a damaged file
            if ($produced > $entry['size'] || $produced > $limit) {
                throw new ZipException("{$entry['name']}: more data than its size says");
            }
            hash_update($hash, $chunk);
            $sink($chunk);
        }
        if ($produced !== $entry['size'] || (int) hexdec(hash_final($hash)) !== $entry['crc']) {
            throw new ZipException("{$entry['name']}: the checksum does not match, the file is damaged");
        }
    }

    /** An entry as a string; for small files only. */
    public function read(array $entry, int $limit): string
    {
        $out = '';
        $this->stream($entry, function (string $chunk) use (&$out): void {
            $out .= $chunk;
        }, $limit);
        return $out;
    }

    private function readDirectory(): void
    {
        $size = (int) fstat($this->handle)['size'];
        $tail = min($size, 22 + 65535);
        fseek($this->handle, $size - $tail);
        $data = (string) fread($this->handle, $tail);
        $at = strrpos($data, "PK\x05\x06");
        if ($size < 22 || $at === false || strlen($data) - $at < 22) {
            throw new ZipException('this is not a zip file');
        }
        $end = unpack('Vsig/vdisk/vcddisk/vcount/vtotal/Vsize/Voffset/vclen', substr($data, $at, 22));
        if ($end === false || $end['disk'] !== 0 || $end['cddisk'] !== 0 || $end['count'] !== $end['total'] || $end['count'] === 0xFFFF
            || $end['offset'] === 0xFFFFFFFF || $end['offset'] + $end['size'] > $size) {
            throw new ZipException('this zip file is not supported (split or zip64)');
        }
        fseek($this->handle, $end['offset']);
        $directory = (string) fread($this->handle, $end['size']);
        $pos = 0;
        for ($i = 0; $i < $end['count']; $i++) {
            $head = substr($directory, $pos, 46);
            $e = strlen($head) === 46 ? unpack('Vsig/vmadeby/vversion/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnlen/velen/vclen/vdisk/vinternal/Vattr/Voffset', $head) : false;
            if ($e === false || $e['sig'] !== 0x02014b50) {
                throw new ZipException('the zip directory is damaged');
            }
            $name = substr($directory, $pos + 46, $e['nlen']);
            $pos += 46 + $e['nlen'] + $e['elen'] + $e['clen'];
            if (($e['flags'] & 1) !== 0) {
                throw new ZipException('encrypted zip files are not supported');
            }
            if (!in_array($e['method'], [0, 8], true) || $e['size'] === 0xFFFFFFFF || $e['csize'] === 0xFFFFFFFF || $e['offset'] === 0xFFFFFFFF) {
                throw new ZipException("$name: this kind of zip entry is not supported");
            }
            if ($e['offset'] + 30 > $size) {
                throw new ZipException('the zip directory is damaged');
            }
            $this->entries[] = ['name' => $name, 'method' => $e['method'], 'flags' => $e['flags'], 'crc' => $e['crc'], 'csize' => $e['csize'], 'size' => $e['size'], 'offset' => $e['offset'], 'attr' => $e['attr']];
        }
    }
}

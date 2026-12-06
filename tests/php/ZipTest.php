<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\ZipException;
use Studstash\ZipReader;
use Studstash\ZipWriter;

final class ZipTest extends TestCase
{
    use ZipFixture;

    public function testWrittenArchiveIsReadBack(): void
    {
        $this->file('big.pdf', str_repeat("%PDF binary \x00\x01 ü", 5000));
        $zip = new ZipWriter("{$this->dir}/a.zip");
        $zip->addString('sets/lego/1/set.txt', str_repeat("name: Ünï\n", 300), 1700000000);
        $zip->addString('empty.txt', '', 1700000000);
        $zip->addString('tiny.txt', 'x', 100);
        $zip->addFile('sets/lego/1/big.pdf', "{$this->dir}/big.pdf");
        $zip->close();

        $reader = new ZipReader("{$this->dir}/a.zip");
        $entries = $reader->entries();
        $this->assertSame(['sets/lego/1/set.txt', 'empty.txt', 'tiny.txt', 'sets/lego/1/big.pdf'], array_column($entries, 'name'));
        $this->assertSame([8, 0, 0, 0], array_column($entries, 'method'), 'text is deflated, the rest stored');
        $this->assertSame(str_repeat("name: Ünï\n", 300), $reader->read($entries[0], 1 << 20));
        $this->assertSame('', $reader->read($entries[1], 10));
        $this->assertSame('x', $reader->read($entries[2], 10));
        $this->assertSame(file_get_contents("{$this->dir}/big.pdf"), $reader->read($entries[3], 1 << 20));
        $this->assertFalse(ZipReader::isLink($entries[0]));
        // the same archive is a valid zip for other programs
        if (class_exists(\ZipArchive::class)) {
            $other = new \ZipArchive();
            $this->assertTrue($other->open("{$this->dir}/a.zip"));
            $this->assertSame(4, $other->numFiles);
            $this->assertSame('x', $other->getFromName('tiny.txt'));
        }
    }

    public function testLimitsAndDamage(): void
    {
        $zip = new ZipWriter("{$this->dir}/a.zip");
        $zip->addString('a.txt', str_repeat('abc', 1000), 0);
        $zip->close();
        $reader = new ZipReader("{$this->dir}/a.zip");
        $entry = $reader->entries()[0];
        try {
            $reader->read($entry, 100);
            $this->fail('over the limit');
        } catch (ZipException $e) {
            $this->assertStringContainsString('larger than the limit', $e->getMessage());
        }
        $bad = [
            'checksum' => ['a.txt' => ['data' => 'hello', 'crc' => 12345]],
            'more than its size' => ['a.txt' => ['data' => 'hello world', 'size' => 5, 'csize' => 11]],
            'less than its size' => ['a.txt' => ['data' => 'hello', 'size' => 50]],
            'cut off' => ['a.txt' => ['data' => 'hello', 'csize' => 500]],
            'damaged data' => ['a.txt' => ['data' => 'not deflated at all', 'method' => 8, 'crc' => 1, 'size' => 19]],
        ];
        foreach ($bad as $why => $entries) {
            $reader = new ZipReader($this->rawZip("{$this->dir}/bad.zip", $entries));
            try {
                $reader->read($reader->entries()[0], 1 << 20);
                $this->fail($why);
            } catch (ZipException $e) {
                $this->assertNotSame('', $e->getMessage(), $why);
            }
        }
        // a header that does not lead to an entry
        $path = $this->rawZip("{$this->dir}/bad.zip", ['a.txt' => 'hello']);
        $raw = (string) file_get_contents($path);
        file_put_contents($path, 'XXXX' . substr($raw, 4));
        $reader = new ZipReader($path);
        $this->expectException(ZipException::class);
        $reader->read($reader->entries()[0], 100);
    }

    public function testBrokenHeaderAfterTheDirectoryIsRefused(): void
    {
        $path = $this->rawZip("{$this->dir}/bad.zip", ['a.txt' => 'hello']);
        $raw = (string) file_get_contents($path);
        // the local header of the entry is cut at 10 bytes of its fixed part
        file_put_contents($path, substr($raw, 0, 8) . str_repeat("\0", 24) . substr($raw, 32));
        $reader = new ZipReader($path);
        $this->expectException(ZipException::class);
        $reader->read($reader->entries()[0], 100);
    }

    /** @dataProvider unusableArchives */
    public function testArchivesThatCannotBeRead(string $name, callable $make): void
    {
        $path = $make($this);
        $this->expectException(ZipException::class);
        new ZipReader($path);
    }

    /** @return array<string, array{string, callable}> */
    public static function unusableArchives(): array
    {
        return [
            'missing file' => ['missing', fn (self $t): string => $t->dir . '/nope.zip'],
            'not a zip' => ['text', function (self $t): string {
                file_put_contents($t->dir . '/t.zip', str_repeat('hello ', 100));
                return $t->dir . '/t.zip';
            }],
            'too short' => ['short', function (self $t): string {
                file_put_contents($t->dir . '/t.zip', 'PK');
                return $t->dir . '/t.zip';
            }],
            'encrypted' => ['encrypted', fn (self $t): string => $t->rawZip($t->dir . '/t.zip', ['a.txt' => ['data' => 'x', 'flags' => 1]])],
            'other compression' => ['bzip', fn (self $t): string => $t->rawZip($t->dir . '/t.zip', ['a.txt' => ['data' => 'x', 'method' => 12]])],
            'zip64 size' => ['zip64', fn (self $t): string => $t->rawZip($t->dir . '/t.zip', ['a.txt' => ['data' => 'x', 'size' => 0xFFFFFFFF]])],
            'directory cut' => ['cut', function (self $t): string {
                $raw = (string) file_get_contents($t->rawZip($t->dir . '/t.zip', ['a.txt' => 'x']));
                // the directory entry's signature is destroyed
                $at = strpos($raw, "PK\x01\x02");
                file_put_contents($t->dir . '/t.zip', substr($raw, 0, $at) . 'XXXX' . substr($raw, $at + 4));
                return $t->dir . '/t.zip';
            }],
            'entry offset beyond the file' => ['offset', function (self $t): string {
                $raw = (string) file_get_contents($t->rawZip($t->dir . '/t.zip', ['a.txt' => 'x']));
                $at = strpos($raw, "PK\x01\x02");
                file_put_contents($t->dir . '/t.zip', substr($raw, 0, $at + 42) . pack('V', 99999) . substr($raw, $at + 46));
                return $t->dir . '/t.zip';
            }],
            'split archive' => ['split', function (self $t): string {
                $raw = (string) file_get_contents($t->rawZip($t->dir . '/t.zip', ['a.txt' => 'x']));
                $at = strrpos($raw, "PK\x05\x06");
                file_put_contents($t->dir . '/t.zip', substr($raw, 0, $at + 4) . pack('v', 1) . substr($raw, $at + 6));
                return $t->dir . '/t.zip';
            }],
        ];
    }

    public function testWriterRefusesWhatItCannotWrite(): void
    {
        try {
            new ZipWriter("{$this->dir}/no/such/folder/a.zip");
            $this->fail('folder missing');
        } catch (ZipException $e) {
            $this->assertStringContainsString('cannot write', $e->getMessage());
        }
        $zip = new ZipWriter("{$this->dir}/a.zip");
        try {
            $zip->addFile('x.pdf', "{$this->dir}/missing.pdf");
            $this->fail('file missing');
        } catch (ZipException $e) {
            $this->assertStringContainsString('cannot read', $e->getMessage());
        }
        // an archive of 4 GB cannot be written without zip64
        $offset = new \ReflectionProperty($zip, 'offset');
        $offset->setValue($zip, 0xFFFFFFFF);
        try {
            $zip->addString('late.txt', 'x', 0);
            $this->fail('too large');
        } catch (ZipException $e) {
            $this->assertStringContainsString('too large', $e->getMessage());
        }
        $zip->close();
    }

    public function testFullDiskIsAnError(): void
    {
        if (!is_writable('/dev/full')) {
            $this->markTestSkipped('no /dev/full');
        }
        $zip = new ZipWriter('/dev/full');
        $this->expectException(ZipException::class);
        $zip->addString('a.txt', str_repeat('x', 100000), 0);
        $zip->close();
    }
}

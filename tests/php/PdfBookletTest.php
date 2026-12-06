<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\PdfBooklet;
use Studstash\SourceSim\Simulator;

final class PdfBookletTest extends TestCase
{
    /** A JPEG header with the given marker, size and components; the data is not decodable. */
    private static function jpeg(int $marker, int $w, int $h, int $components): string
    {
        return "\xFF\xD8\xFF\xE0\x00\x04ab\xFF\xFF\xFF" . chr($marker) . pack('nCnnC', 8 + 3 * $components, 8, $h, $w, $components) . str_repeat("\x00", 3 * $components) . "\xFF\xD9";
    }

    public function testHeaderOfARealJpeg(): void
    {
        $this->assertSame([1, 1, 1], PdfBooklet::header((string) base64_decode(Simulator::JPEG)));
    }

    public function testHeaderReadsSizeAndComponents(): void
    {
        $this->assertSame([640, 480, 3], PdfBooklet::header(self::jpeg(0xC0, 640, 480, 3)));
        $this->assertSame([10, 20, 4], PdfBooklet::header(self::jpeg(0xC2, 10, 20, 4)));
        $this->assertSame([5, 6, 1], PdfBooklet::header("\xFF\xD8" . "junk" . substr(self::jpeg(0xC1, 5, 6, 1), 2)));
    }

    public function testHeaderRefusesWhatIsNotAJpeg(): void
    {
        $this->assertNull(PdfBooklet::header('%PDF-1.4'));
        $this->assertNull(PdfBooklet::header((string) base64_decode(Simulator::PNG)));
        $this->assertNull(PdfBooklet::header(self::jpeg(0xC0, 5, 6, 2)), 'two components');
        $this->assertNull(PdfBooklet::header(self::jpeg(0xC0, 0, 6, 3)), 'no width');
        $this->assertNull(PdfBooklet::header(substr(self::jpeg(0xC0, 5, 6, 3), 0, 16)), 'cut off inside the frame header');
        $this->assertNull(PdfBooklet::header("\xFF\xD8\xFF\xDA\x00\x08\x01\x01\x00\x00\x3F\x00"), 'scan before any frame header');
        $this->assertNull(PdfBooklet::header("\xFF\xD8\xFF\xE0\x00\x00\x00\x00"), 'segment without a length');
        $this->assertNull(PdfBooklet::header("\xFF\xD8\xFF\xC4\x00\x04ab\xFF\xE1\x00\x04cd"), 'DHT and APP1 but no frame');
    }

    public function testBookletHasOnePagePerJpegAndAValidXref(): void
    {
        $a = $this->file('a.jpg', (string) base64_decode(Simulator::JPEG));
        $b = $this->file('b.jpg', self::jpeg(0xC0, 1000, 500, 3));
        $c = $this->file('c.jpg', self::jpeg(0xC0, 100, 200, 4));
        $pdf = (string) PdfBooklet::fromJpegs([$a, $this->dir . '/missing.jpg', $this->file('not.jpg', 'text'), $b, $c]);
        $this->assertStringStartsWith("%PDF-1.4\n", $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        $this->assertStringContainsString('/Count 3', $pdf);
        $this->assertStringContainsString('/Width 1 /Height 1 /ColorSpace /DeviceGray', $pdf);
        $this->assertStringContainsString('/Width 1000 /Height 500 /ColorSpace /DeviceRGB', $pdf);
        $this->assertStringContainsString('/ColorSpace /DeviceCMYK /Decode [1 0 1 0 1 0 1 0]', $pdf);
        $this->assertStringContainsString('/MediaBox [0 0 842 421]', $pdf, 'the longer side is 842 points');
        $this->assertSame(3, substr_count($pdf, '/DCTDecode'));
        // every xref entry points at its object
        $this->assertSame(1, preg_match('/startxref\n(\d+)\n/', $pdf, $start));
        $this->assertSame('xref', substr($pdf, (int) $start[1], 4));
        preg_match_all('/(\d{10}) 00000 n /', $pdf, $entries);
        $this->assertCount(11, $entries[1]);
        foreach ($entries[1] as $i => $offset) {
            $this->assertStringStartsWith(($i + 1) . ' 0 obj', substr($pdf, (int) $offset, 12));
        }
    }

    public function testNothingUsableGivesNull(): void
    {
        $this->assertNull(PdfBooklet::fromJpegs([]));
        $this->assertNull(PdfBooklet::fromJpegs([$this->file('x.jpg', 'no')]));
    }
}

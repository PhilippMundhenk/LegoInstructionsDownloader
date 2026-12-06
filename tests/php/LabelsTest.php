<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Bins;
use Studstash\Catalog;
use Studstash\Config;
use Studstash\LabelSheet;
use Studstash\Labels;
use Studstash\Library;

final class LabelsTest extends TestCase
{
    use CatalogFixture;

    public function testSettingsFromTheConfiguration(): void
    {
        $labels = Labels::fromConfig(Config::load(['STUDSTASH_DATA_DIR' => $this->dir]));
        $this->assertFalse($labels->enabled, 'off by default');
        $this->assertFalse($labels->canPrint());
        $labels = Labels::fromConfig(Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_LABELER_ENABLED' => 'true', 'STUDSTASH_LABELER_URL' => 'http://labeler.local:8631/', 'STUDSTASH_LABELER_TOKEN' => ' t ', 'STUDSTASH_LABELER_PRINTER' => 'pt']));
        $this->assertSame([true, 'http://labeler.local:8631', 't', 'pt', true], [$labels->enabled, $labels->url, $labels->token, $labels->printer, $labels->canPrint()]);
        // only a PDF sheet: no or an unusable URL; a printer id that is not one is dropped
        $labels = Labels::fromConfig(Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_LABELER_ENABLED' => '1', 'STUDSTASH_LABELER_URL' => 'file:///etc', 'STUDSTASH_LABELER_PRINTER' => '../x']));
        $this->assertSame([true, '', '', false], [$labels->enabled, $labels->url, $labels->printer, $labels->canPrint()]);
        $this->assertSame(['enabled' => false, 'url' => '', 'token' => '', 'printer' => ''], json_decode((string) file_get_contents("{$this->dir}/config.json"), true)['labeler']);
    }

    public function testBinLabels(): void
    {
        $this->installCatalog();
        $bins = new Bins($this->dir);
        $bins->create('Red bricks', 'Shelf 2', 'top');
        $bins->addRule('red-bricks', ['part' => '3001', 'color' => '4']);
        $bins->addRule('red-bricks', ['category' => '11', 'color' => '4']);
        $bins->addRule('red-bricks', ['color' => '1']);
        $bins->addRule('red-bricks', ['part' => '9999']);
        $bins->addRule('red-bricks', ['other' => '1']);
        $bins->create('Empty');
        $catalog = new Catalog($this->dir);
        $label = Labels::forBin($bins, $catalog, 'red-bricks');
        $this->assertSame('Red bricks', $label['title']);
        $this->assertSame(['Shelf 2', 'top'], [$label['lines'][0], $label['lines'][2]]);
        foreach (['3001 Brick 2 x 4 Red', 'Bricks Red', 'Blue', '9999', '…'] as $part) {
            $this->assertContains($part, explode(', ', $label['lines'][1]));
        }
        $this->assertSame('part-image.php?part=3001&color=4', $label['image']);
        $this->assertSame(['title' => 'Empty', 'lines' => [], 'image' => null], Labels::forBin($bins, $catalog, 'empty'));
        $this->assertNull(Labels::forBin($bins, $catalog, 'nope'));
    }

    public function testSetLabels(): void
    {
        $this->file('sets/lego/10001/set.txt', "name: Plane\ntag: location=Attic\ntag: status=Built\n");
        $this->file('sets/lego/10001/10001_Prod.jpg', 'x');
        $this->file('sets/nanoblock/bird/set.txt', "name: Bird\n");
        $library = new Library($this->dir);
        $this->assertSame(['title' => '#10001', 'lines' => ['Plane', 'Attic · Built'], 'image' => '/downloads/sets/lego/10001/10001_Prod.jpg'], Labels::forSet($library, '10001'));
        $this->assertSame(['#bird', ['Bird', 'Nanoblock']], [Labels::forSet($library, 'nanoblock/bird')['title'], Labels::forSet($library, 'nanoblock/bird')['lines']]);
        $this->assertNull(Labels::forSet($library, '10002'));
        $this->assertNull(Labels::forSet($library, '../x'));
    }

    public function testPdfSheet(): void
    {
        $label = ['title' => 'Red (bricks) \\ 1', 'lines' => ['Shelf 2 · Größe', 'Very long line ' . str_repeat('x', 100), '中文'], 'image' => null];
        $pdf = LabelSheet::pdf(array_fill(0, 25, $label));
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        $this->assertStringContainsString('/Count 2', $pdf, '24 labels per page');
        $this->assertSame(25, substr_count($pdf, '(Red \\(bricks\\) \\\\ 1) Tj'));
        $this->assertStringContainsString("(Shelf 2 \xB7 Gr\xF6\xDFe) Tj", $pdf, 'Windows-1252');
        $this->assertStringContainsString('(??) Tj', $pdf, 'what Helvetica cannot show');
        $this->assertStringContainsString("x\x85) Tj", $pdf, 'cut with an ellipsis');
        $this->assertMatchesRegularExpression('/startxref\n(\d+)\n/', $pdf);
        preg_match('/startxref\n(\d+)\n/', $pdf, $m);
        $this->assertSame('xref', substr($pdf, (int) $m[1], 4));
        $this->assertStringContainsString('/Count 1', LabelSheet::pdf([]));
    }
}

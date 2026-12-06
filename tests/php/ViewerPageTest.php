<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\I18n;
use Studstash\Library;
use Studstash\ViewerPage;

final class ViewerPageTest extends TestCase
{
    /** @return array{0: int, 1: string} */
    private function render(string $id, string $doc = '1', string $locale = 'en'): array
    {
        return ViewerPage::render(new Library($this->dir), new I18n($locale), [], '7', $id, $doc);
    }

    public function testUnknownSetAndBadAddresses(): void
    {
        foreach (['9999', '../etc', '', 'lego/..%2f..'] as $id) {
            [$status, $html] = $this->render($id);
            $this->assertSame(404, $status, $id);
            $this->assertStringContainsString('This set does not exist.', $html);
            $this->assertStringNotContainsString('id="viewer"', $html);
            $this->assertStringContainsString('class="topbar"', $html, 'the error pages keep the usual chrome');
        }
    }

    public function testSetWithoutInstructionsAndUnknownInstructions(): void
    {
        $this->file('sets/lego/10004/set.txt', "name: Retired\ninstructions_missing: 2026-12-01\n");
        $this->file('sets/lego/10001/set.txt', "name: Plane\n");
        $this->file('sets/lego/10001/a.pdf', '%PDF-1.4');
        foreach ([['10004', '1'], ['10001', '2'], ['10001', '0'], ['10001', 'x'], ['10001', '1000'], ['10001', '../a']] as [$id, $doc]) {
            [$status, $html] = $this->render("lego/$id", $doc);
            $this->assertSame(404, $status, "$id $doc");
            $this->assertStringContainsString('These instructions do not exist.', $html);
            $this->assertStringNotContainsString('id="viewer"', $html);
        }
    }

    public function testPdfViewer(): void
    {
        $this->file('sets/lego/10001/set.txt', "name: <Plane> & \"co\"\ninstruction: b file.pdf\ninstruction: a.pdf\n");
        $this->file('sets/lego/10001/a.pdf', '%PDF-1.4');
        $this->file('sets/lego/10001/b file.pdf', '%PDF-1.4');
        [$status, $html] = $this->render('lego/10001', '1');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>&lt;Plane&gt; &amp; &quot;co&quot; · Studstash</title>', $html);
        $this->assertStringContainsString('id="viewer" class="viewer" data-kind="pdf" data-src="/downloads/sets/lego/10001/b%20file.pdf" data-set="lego/10001" data-doc="b file.pdf" data-tag="" data-pages="[]"', $html);
        $this->assertStringContainsString('<a class="viewer-item" href="/downloads/sets/lego/10001/b%20file.pdf" download>Download PDF</a>', $html);
        $this->assertStringContainsString('<a class="viewer-item" href="viewer.php?id=lego%2F10001&amp;doc=1" aria-current="page">Booklet 1</a>', $html);
        $this->assertStringContainsString('<a class="viewer-item" href="viewer.php?id=lego%2F10001&amp;doc=2">Booklet 2</a>', $html);
        $this->assertStringContainsString('<script src="js/viewer.js?v=7"></script>', $html);
        // the page fills the screen: no brand bar, no footer, no chrome script
        $this->assertStringNotContainsString('class="topbar"', $html);
        $this->assertStringNotContainsString('class="footer"', $html);
        $this->assertStringNotContainsString('js/chrome.js', $html);
        $this->assertStringContainsString('<span class="viewer-number">#10001</span> &lt;Plane&gt; &amp; &quot;co&quot;', $html);
        $this->assertStringContainsString('"viewer.page_of":"Page %d of %d"', $html);
        [, $second] = $this->render('lego/10001', '2');
        $this->assertStringContainsString('data-doc="a.pdf"', $second);
        [, $german] = $this->render('lego/10001', '1', 'de');
        $this->assertStringContainsString('PDF herunterladen', $german);
        $this->assertStringContainsString('Seite %d von %d', $german);
    }

    public function testSingleInstructionHasNoBookletTabs(): void
    {
        $this->file('sets/lego/10001/a.pdf', '%PDF-1.4');
        $this->file('sets/lego/10001/set.txt', "name: Plane\n");
        [, $html] = $this->render('lego/10001');
        $this->assertStringNotContainsString('viewer-docs', $html);
    }

    public function testPageScansWithoutPdfAreShownAsPictures(): void
    {
        $this->file('sets/lego/6082/set.txt', "name: Windmill\n");
        foreach (['scan-010.jpg', 'scan-002.jpg', 'scan-001.jpg', 'page-001.JPG'] as $f) {
            $this->file("sets/lego/6082/$f", 'x');
        }
        $this->file('sets/lego/6082/cover.jpg', 'x');
        [$status, $html] = $this->render('lego/6082');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('data-kind="images"', $html);
        $this->assertStringContainsString('data-pages="[&quot;/downloads/sets/lego/6082/page-001.JPG&quot;,&quot;/downloads/sets/lego/6082/scan-001.jpg&quot;,&quot;/downloads/sets/lego/6082/scan-002.jpg&quot;,&quot;/downloads/sets/lego/6082/scan-010.jpg&quot;]"', $html);
        $this->assertStringNotContainsString(' download>', $html);
        $this->assertStringNotContainsString('cover.jpg', $html);
    }

    public function testOldFolderOfAnEarlierVersion(): void
    {
        $this->file('31099/data.json', json_encode(['hits' => ['hits' => []]]));
        $this->file('31099/6308552.pdf', '%PDF-1.4');
        [$status, $html] = $this->render('31099');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('data-src="/downloads/31099/6308552.pdf"', $html);
    }
}

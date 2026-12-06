<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\HttpClient;
use Studstash\I18n;
use Studstash\LdrawLibrary;
use Studstash\Library;
use Studstash\Mode;
use Studstash\ModelPage;
use Studstash\OmrClient;
use Studstash\SetPage;

final class ModelPageTest extends TestCase
{
    private const ADVANCED = [Mode::COOKIE => 'advanced'];

    private function omr(): OmrClient
    {
        return new OmrClient($this->dir, new HttpClient(5, 0), 'http://omr.example');
    }

    public function testViewerPage(): void
    {
        $this->file('sets/lego/10001/set.txt', "name: <Plane>\n");
        [$status, $html] = ModelPage::render(new Library($this->dir), new I18n('en'), [], '3', '10001');
        $this->assertSame(404, $status);
        $this->assertStringContainsString('This set has no 3D model.', $html);
        $this->assertStringNotContainsString('id="model"', $html);
        [$status, $html] = ModelPage::render(new Library($this->dir), new I18n('en'), [], '3', '../etc');
        $this->assertSame(404, $status);
        $this->assertStringContainsString('This set does not exist.', $html);

        $this->file('sets/lego/10001/model.mpd', SetModelTest::MODEL);
        $this->file('sets/lego/10001/model.txt', "source: LDraw OMR\nurl: https://omr.example/omr/sets/1\nauthor: A <B>\nlicense: CC BY 4.0\n");
        [$status, $html] = ModelPage::render(new Library($this->dir), new I18n('en'), [], '3', 'lego/10001');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>&lt;Plane&gt; in 3D · Studstash</title>', $html);
        $this->assertStringContainsString('data-src="model-api.php?action=model&amp;id=lego%2F10001"', $html);
        $this->assertStringContainsString('Model: A &lt;B&gt;', $html);
        $this->assertStringContainsString('href="https://omr.example/omr/sets/1"', $html);
        $this->assertStringContainsString('CC BY 4.0', $html);
        $this->assertStringContainsString('"model.step_of":"Step %d of %d"', $html);
        $this->assertStringNotContainsString('id="model-remove"', $html, 'simple mode cannot remove it');
        [, $html] = ModelPage::render(new Library($this->dir), new I18n('de'), self::ADVANCED, '3', 'lego/10001');
        $this->assertStringContainsString('id="model-remove"', $html);
        $this->assertStringContainsString('3D-Modell entfernen', $html);

        // an uploaded model without author; a link that is not http is not shown
        $this->file('sets/lego/10001/model.txt', "source: upload\nname: plane.ldr\n");
        [, $html] = ModelPage::render(new Library($this->dir), new I18n('en'), [], '3', 'lego/10001');
        $this->assertStringContainsString('Model: unknown author', $html);
        $this->assertStringContainsString('uploaded (plane.ldr)', $html);
        $this->file('sets/lego/10001/model.txt', "source: LDraw OMR\nurl: javascript:alert(1)\n");
        [, $html] = ModelPage::render(new Library($this->dir), new I18n('en'), [], '3', 'lego/10001');
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function testLibraryPage(): void
    {
        $html = ModelPage::library(new LdrawLibrary($this->dir), $this->omr(), new I18n('en'), [], '3');
        $this->assertStringContainsString('Not downloaded. It is about 140 MB', $html);
        $this->assertStringContainsString('The list of models is not fetched yet.', $html);
        $this->assertStringContainsString('Switch to advanced mode in the menu to download.', $html);
        $this->assertStringNotContainsString('data-ldraw=', $html);
        $this->assertStringContainsString('CC BY 4.0', $html);

        $this->file('ldraw/complete.zip', 'x');
        $this->file('ldraw/library.tsv', "parts/3001.dat\t0\t0\t1\t1\t0\t0\n");
        $this->file('ldraw/library.txt', "downloaded: 2026-12-01T10:00:00Z\nfiles: 12345\nbytes: 141557760\n");
        $this->file('ldraw/progress.txt', "state: failed\nerror: HTTP 503\n");
        $this->file('ldraw/omr-sets.tsv', "6080-1\t502\tOld Castle\n");
        $this->file('ldraw/omr.txt', "state: done\nfetched: 2026-12-02T10:00:00Z\nsets: 1\n");
        $html = ModelPage::library(new LdrawLibrary($this->dir), $this->omr(), new I18n('en'), self::ADVANCED, '3');
        $this->assertStringContainsString('Downloaded 2026-12-01T10:00:00Z: 12,345 files, 135 MB.', $html);
        $this->assertStringContainsString('The last attempt failed: HTTP 503', $html);
        $this->assertStringContainsString('Update the parts library', $html);
        $this->assertStringContainsString('1 sets with a model (list from 2026-12-02T10:00:00Z).', $html);
        $this->assertStringContainsString('data-ldraw="omr_list"', $html);

        $this->file('ldraw/progress.txt', "state: running\n");
        $this->file('ldraw/omr.txt', "state: running\n");
        $lock = \Studstash\Lock::acquire($this->dir, 'ldraw-library', false);
        $lock2 = \Studstash\Lock::acquire($this->dir, 'ldraw-omr', false);
        $html = ModelPage::library(new LdrawLibrary($this->dir), $this->omr(), new I18n('en'), self::ADVANCED, '3');
        $lock->release();
        $lock2->release();
        $this->assertStringContainsString('Downloading …', $html);
        $this->assertStringContainsString('Fetching the list …', $html);
        $this->assertStringContainsString('data-running="1"', $html);
    }

    public function testBlockOnTheSetPage(): void
    {
        $this->file('sets/lego/6080/set.txt', "name: Old Castle\n");
        $render = fn (array $cookie): string => SetPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('en'), $cookie, '5', 'lego/6080')[1];
        $this->assertStringNotContainsString('id="set-model"', $render([]), 'simple mode without a model: nothing');
        $html = $render(self::ADVANCED);
        $this->assertStringContainsString('No 3D model yet.', $html);
        $this->assertStringContainsString('id="model-upload"', $html);
        $this->assertStringNotContainsString('data-model="omr_fetch"', $html, 'no OMR list yet');
        $this->file('ldraw/omr-sets.tsv', "6080-1\t502\tOld Castle\n");
        $this->assertStringContainsString('Get the 3D model from LDraw (Old Castle)', $render(self::ADVANCED));
        $this->file('sets/lego/6080/model.mpd', SetModelTest::MODEL);
        $this->assertStringContainsString('Get the 3D model from LDraw again (Old Castle)', $render(self::ADVANCED));
        $html = $render([]);
        $this->assertStringContainsString('href="model.php?id=lego%2F6080"', $html);
        $this->assertStringNotContainsString('id="model-upload"', $html);
        $this->assertStringContainsString('js/ldraw.js', $html);
        $block = ModelPage::block(new Library($this->dir), $this->omr(), \Studstash\SetId::parse('6080'), new I18n('en'));
        $this->assertSame('502', $block['omr']['omr']);
    }
}

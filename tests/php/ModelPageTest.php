<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\I18n;
use Studstash\LdrawLibrary;
use Studstash\Library;
use Studstash\Mode;
use Studstash\ModelPage;
use Studstash\SetId;
use Studstash\SetPage;

final class ModelPageTest extends TestCase
{
    private const ADVANCED = [Mode::COOKIE => 'advanced'];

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
        $this->file('sets/lego/10001/model.txt', "source: LDraw OMR\nurl: https://library.ldraw.org/omr/set/10001-1\nauthor: A <B>\nauthor: C\nlicense: CC BY 4.0\nname: <Main>\nchecked: 2026-12-10\n");
        [$status, $html] = ModelPage::render(new Library($this->dir), new I18n('en'), [], '3', 'lego/10001');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>&lt;Plane&gt; in 3D · Studstash</title>', $html);
        $this->assertStringContainsString('<p class="page-intro">&lt;Main&gt;</p>', $html);
        $this->assertStringContainsString('data-src="model-api.php?action=model&amp;id=lego%2F10001&amp;n=1"', $html);
        $this->assertStringContainsString('Model: A &lt;B&gt;, C', $html);
        $this->assertStringContainsString('<a href="https://creativecommons.org/licenses/by/4.0/" rel="noopener">CC BY 4.0</a>', $html);
        $this->assertStringContainsString('<a href="https://library.ldraw.org/omr/set/10001-1" rel="noopener">from the LDraw Official Model Repository</a>', $html);
        $this->assertStringContainsString('file not modified', $html);
        $this->assertStringContainsString('<a href="https://creativecommons.org/licenses/by/2.0/" rel="noopener">CC BY 2.0</a>', $html, 'the parts credit');
        $this->assertStringContainsString('"model.step_of":"Step %d of %d"', $html);
        $this->assertStringNotContainsString('id="model-remove"', $html, 'simple mode cannot remove it');
        [, $html] = ModelPage::render(new Library($this->dir), new I18n('de'), self::ADVANCED, '3', 'lego/10001');
        $this->assertStringContainsString('id="model-remove"', $html);
        $this->assertStringContainsString('data-n="1"', $html);
        $this->assertStringContainsString('Dieses 3D-Modell entfernen', $html);

        // the second model; one that does not exist
        $this->file('sets/lego/10001/model-2.ldr', SetModelTest::MODEL . "0 two\n");
        $this->file('sets/lego/10001/model-2.txt', "source: upload\nchecked: 2026-12-10\n");
        [$status, $html] = ModelPage::render(new Library($this->dir), new I18n('en'), [], '3', 'lego/10001', null, 2);
        $this->assertSame(200, $status);
        $this->assertStringContainsString('&amp;n=2"', $html);
        $this->assertStringContainsString('Model: unknown author', $html);
        $this->assertStringContainsString('your own model', $html);
        $this->assertStringNotContainsString('class="page-intro"', $html, 'no name');
        $this->assertSame(404, ModelPage::render(new Library($this->dir), new I18n('en'), [], '3', 'lego/10001', null, 3)[0]);

        // a licence without a known text, a source address that is not http
        $this->file('sets/lego/10001/model.txt', "source: LDraw OMR\nurl: javascript:alert(1)\nlicense: Something\nchecked: 2026-12-10\n");
        [, $html] = ModelPage::render(new Library($this->dir), new I18n('en'), [], '3', 'lego/10001');
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('<span class="model-license">Something</span>', $html);
        $this->assertStringContainsString('· from the LDraw Official Model Repository', $html);
        // a model the earlier automatic fetch stored without a licence in its file
        $this->file('sets/lego/10001/model.txt', "source: LDraw OMR\nchecked: 2026-12-10\n");
        [, $html] = ModelPage::render(new Library($this->dir), new I18n('en'), [], '3', 'lego/10001');
        $this->assertStringContainsString('<span class="model-license">licence unknown</span>', $html);
        $this->assertStringContainsString('Model: unknown author', $html);
    }

    public function testLibraryPage(): void
    {
        $html = ModelPage::library(new LdrawLibrary($this->dir), new I18n('en'), [], '3');
        $this->assertStringContainsString('Not downloaded. It is about 140 MB', $html);
        $this->assertStringNotContainsString('advanced mode', $html);
        $this->assertStringNotContainsString('data-ldraw=', $html);
        $this->assertStringNotContainsString('ldraw-omr', $html, 'no list of OMR models any more (#203)');
        // the library: both licences of CAreadme.txt, the trademark notice of LDraw.org
        $this->assertStringContainsString('<a href="https://creativecommons.org/licenses/by/2.0/" rel="noopener">CC BY 2.0</a> and <a href="https://creativecommons.org/licenses/by/4.0/" rel="noopener">CC BY 4.0</a>', $html);
        $this->assertStringContainsString('LDraw™ is a trademark owned and licensed by the Estate of James Jessiman', $html);

        $this->file('ldraw/complete.zip', 'x');
        $this->file('ldraw/library.tsv', "parts/3001.dat\t0\t0\t1\t1\t0\t0\n");
        $this->file('ldraw/library.txt', "downloaded: 2026-12-01T10:00:00Z\nfiles: 12345\nbytes: 141557760\n");
        $this->file('ldraw/progress.txt', "state: failed\nerror: HTTP 503\n");
        // a list of an earlier version stays where it is and is not used
        $this->file('ldraw/omr-sets.tsv', "6080-1\t502\tOld Castle\n");
        $html = ModelPage::library(new LdrawLibrary($this->dir), new I18n('en'), self::ADVANCED, '3');
        $this->assertStringContainsString('Downloaded 2026-12-01T10:00:00Z: 12,345 files, 135 MB.', $html);
        $this->assertStringContainsString('The last attempt failed: HTTP 503', $html);
        $this->assertStringContainsString('Update the parts library', $html);
        $this->assertStringNotContainsString('Old Castle', $html);

        $this->file('ldraw/progress.txt', "state: running\n");
        $lock = \Studstash\Lock::acquire($this->dir, 'ldraw-library', false);
        $html = ModelPage::library(new LdrawLibrary($this->dir), new I18n('en'), self::ADVANCED, '3');
        $lock->release();
        $this->assertStringContainsString('Downloading …', $html);
        $this->assertStringContainsString('data-running="1"', $html);
    }

    public function testNoBlanketLicenceClaim(): void
    {
        // each model names its own licence, and so does each part (#203): no text claims one for all
        foreach (glob(dirname(__DIR__, 2) . '/src/i18n/*/model.json') ?: [] as $path) {
            foreach ((array) json_decode((string) file_get_contents($path), true) as $key => $text) {
                $this->assertDoesNotMatchRegularExpression('/CC BY [0-9]|CC0 1/', (string) $text, "$path: $key");
            }
        }
        $this->assertCount(6, glob(dirname(__DIR__, 2) . '/src/i18n/*/model.json') ?: []);
    }

    public function testBlockOnTheSetPage(): void
    {
        $this->file('sets/lego/6080/set.txt', "name: Old Castle\n");
        $render = fn (array $cookie, bool $omr = false, string $studbench = ''): string => SetPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('en'), $cookie, '5', 'lego/6080', null, null, $omr, $studbench)[1];
        $this->assertStringNotContainsString('id="set-model"', $render([]), 'simple mode without a model: nothing');
        $html = $render(self::ADVANCED);
        $this->assertStringContainsString('No 3D model yet.', $html);
        $this->assertStringContainsString('id="model-upload"', $html);
        $this->assertStringContainsString('accept=".ldr,.mpd" multiple', $html);
        $this->assertStringNotContainsString('library.ldraw.org/omr', $html, 'omr.enabled is off by default');
        $html = $render(self::ADVANCED, true);
        $this->assertStringContainsString('<a id="model-omr-link" class="btn" href="https://library.ldraw.org/omr/set/6080-1" target="_blank" rel="noopener noreferrer">Find the 3D model on LDraw.org</a>', $html);
        $this->assertStringContainsString('LDraw.org offers no download for programs', $html);
        $this->assertStringNotContainsString('Open in Studbench', $html);

        $this->file('sets/lego/6080/model.mpd', ModelLicenseTest::fixture('6080-1 - Old Castle.mpd'));
        $this->file('sets/lego/6080/model-2.ldr', SetModelTest::MODEL);
        $html = $render([], true);
        $this->assertStringContainsString('href="model.php?id=lego%2F6080&amp;n=1"', $html);
        $this->assertStringContainsString('href="model.php?id=lego%2F6080&amp;n=2"', $html);
        $this->assertStringContainsString('3D model 1', $html, 'a model without a name');
        $this->assertStringContainsString('Model: Early Author [early]', $html);
        $this->assertStringContainsString('CC BY 2.0</a> and <a href="https://creativecommons.org/licenses/by/4.0/" rel="noopener">CC BY 4.0</a></span>', $html);
        $this->assertStringNotContainsString('id="model-upload"', $html);
        $this->assertStringNotContainsString('model-omr-link', $html, 'the import is advanced mode only');
        $this->assertStringNotContainsString('data-studbench', $html, 'Studbench not connected: no link and no hint');
        $this->assertStringContainsString('js/ldraw.js', $html);

        // with the Studbench connection, every model has the link
        $html = $render([], false, 'http://192.168.1.20:8080');
        $this->assertSame(2, substr_count($html, 'Open in Studbench'));
        $this->assertStringContainsString('data-studbench="http://192.168.1.20:8080" data-file="model-api.php?action=file&amp;id=lego%2F6080&amp;n=2" href="http://192.168.1.20:8080/" target="_blank" rel="noopener"', $html);

        // a model of the OMR whose licence is unknown gets no link to Studbench
        $this->file('sets/lego/6080/model-2.txt', "source: LDraw OMR\nchecked: 2026-12-10\n");
        $html = $render([], false, 'http://192.168.1.20:8080');
        $this->assertSame(1, substr_count($html, 'Open in Studbench'));
        $this->assertStringContainsString('licence unknown', $html);

        $block = ModelPage::block(new Library($this->dir), SetId::parse('cobi/2045'), new I18n('en'), true);
        $this->assertSame([[], null, ''], [$block['models'], $block['omr'], $block['studbench']], 'the OMR has LEGO sets only');
    }
}

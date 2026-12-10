<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Library;
use Studstash\Log;
use Studstash\SetId;
use Studstash\SetModel;

final class SetModelTest extends TestCase
{
    public const MODEL = "0 Sample\n0 Author: Sample Author\n1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat\n";

    private function models(): SetModel
    {
        return new SetModel(new Library($this->dir), new Log("{$this->dir}/test.log"));
    }

    public function testLooksLikeLdraw(): void
    {
        $this->assertTrue(SetModel::looksLikeLdraw(self::MODEL));
        $this->assertTrue(SetModel::looksLikeLdraw("0 x\r\n  1 16 -1.5 2e1 0 1 0 0 0 1 0 0 0 1 my part.ldr\r\n"));
        $this->assertFalse(SetModel::looksLikeLdraw("0 only comments\n2 24 0 0 0 1 1 1\n"));
        $this->assertFalse(SetModel::looksLikeLdraw(self::MODEL . "\0"));
        $this->assertFalse(SetModel::looksLikeLdraw('%PDF-1.4'));
    }

    public function testOmrUrl(): void
    {
        $this->assertSame('https://library.ldraw.org/omr/set/6080-1', SetModel::omrUrl(SetId::parse('6080')));
        $this->assertSame('https://library.ldraw.org/omr/set/6901-2', SetModel::omrUrl(SetId::parse('lego/6901-2')));
        $this->assertNull(SetModel::omrUrl(SetId::parse('cobi/2045')), 'the OMR has LEGO sets only');
    }

    public function testSeveralModelsWithTheirCredit(): void
    {
        $this->file('sets/lego/10001/set.txt', "name: Plane\n");
        $models = $this->models();
        $id = SetId::parse('10001');
        $this->assertSame([], $models->all($id));
        $this->assertNull($models->find($id));

        $r = $models->add('10001', ModelLicenseTest::fixture('10001-1 - Sample Plane.mpd'), '10001-1 - Sample Plane.mpd');
        $this->assertSame(['ok' => true, 'error' => null, 'status' => 200, 'kind' => null, 'n' => 1], $r);
        $r = $models->add('lego/10001', ModelLicenseTest::fixture('10001-1 - Sample Plane - Glider.mpd'), '10001-1 - Sample Plane - Glider.MPD');
        $this->assertSame(2, $r['n']);
        $this->assertSame(3, $models->add('10001', ModelLicenseTest::fixture('own tower.ldr'), 'own tower.ldr')['n']);
        $this->assertFileExists("{$this->dir}/sets/lego/10001/model.mpd");
        $this->assertFileExists("{$this->dir}/sets/lego/10001/model-2.mpd");
        $this->assertFileExists("{$this->dir}/sets/lego/10001/model-3.ldr");

        $all = $models->all($id);
        $this->assertSame([1, 2, 3], array_column($all, 'n'));
        $this->assertSame(['10001-1 - Sample Plane', 'LDraw OMR', 'https://library.ldraw.org/omr/set/10001-1', 'CC BY 4.0', ['Sample Author [sample]', 'Second Builder [second]']], [$all[0]['name'], $all[0]['source'], $all[0]['url'], $all[0]['license'], $all[0]['authors']]);
        $this->assertSame(['CC0 1.0', 'model-2.mpd', gmdate('Y-m-d')], [$all[1]['license'], $all[1]['file'], $all[1]['added']]);
        $this->assertSame(['own tower', 'upload', '', '', 'Kid Builder'], [$all[2]['name'], $all[2]['source'], $all[2]['url'], $all[2]['license'], $all[2]['author']]);
        $this->assertSame(2, $models->find($id, 2)['n']);
        $this->assertNull($models->find($id, 7));
        $this->assertStringContainsString('lego/10001: model 2 added (model-2.mpd, CC0 1.0)', (string) file_get_contents("{$this->dir}/test.log"));

        // the same file twice is refused; a removed number is used again
        $this->assertSame([409, 'duplicate'], [($r = $models->add('10001', ModelLicenseTest::fixture('own tower.ldr'), 'copy.ldr'))['status'], $r['kind']]);
        $this->assertSame(['ok' => true, 'error' => null, 'status' => 200, 'kind' => null], $models->remove('10001', 1));
        $this->assertFileDoesNotExist("{$this->dir}/sets/lego/10001/model.mpd");
        $this->assertFileDoesNotExist("{$this->dir}/sets/lego/10001/model.txt");
        $this->assertSame(2, $models->find($id)['n'], 'the first one left');
        $this->assertSame(1, $models->add('10001', ModelLicenseTest::fixture('6080-1 - Old Castle.mpd'), 'castle.mpd')['n']);
        $this->assertSame(404, $models->remove('10001', 9)['status']);
        $this->assertSame(404, $models->remove('10001', 0)['status']);
        $this->assertStringContainsString('lego/10001: model 1 removed', (string) file_get_contents("{$this->dir}/test.log"));
    }

    public function testTheFileIsStoredByteForByte(): void
    {
        $this->file('sets/lego/10002/set.txt', "name: Car\n");
        $text = ModelLicenseTest::fixture('10002-1 - Embedded Part.mpd');
        $crlf = str_replace("\n", "\r\n", $text);
        $models = $this->models();
        $this->assertTrue($models->add('10002', $text, '10002-1 - Embedded Part.mpd')['ok'], 'an embedded part keeps its own licence line');
        $this->assertTrue($models->add('10002', $crlf, 'crlf.mpd')['ok']);
        $this->assertSame($text, file_get_contents("{$this->dir}/sets/lego/10002/model.mpd"));
        $this->assertSame($crlf, file_get_contents("{$this->dir}/sets/lego/10002/model-2.mpd"));
    }

    public function testAtMostMaxModels(): void
    {
        $this->file('sets/lego/10001/set.txt', "name: Plane\n");
        $models = $this->models();
        for ($i = 1; $i <= SetModel::MAX_MODELS; $i++) {
            $this->assertSame($i, $models->add('10001', self::MODEL . "0 copy $i\n", "m$i.ldr")['n']);
        }
        $this->assertSame([409, 'too_many'], [($r = $models->add('10001', self::MODEL . "0 one more\n", 'x.ldr'))['status'], $r['kind']]);
    }

    public function testRefusedLicences(): void
    {
        $this->file('sets/lego/10002/set.txt', "name: Car\n");
        $models = $this->models();
        $r = $models->add('10002', ModelLicenseTest::fixture('no licence.mpd'), 'no licence.mpd');
        $this->assertSame([false, 422, 'no_license'], [$r['ok'], $r['status'], $r['kind']]);
        $r = $models->add('10002', ModelLicenseTest::fixture('not redistributable.mpd'), 'nr.mpd');
        $this->assertSame([422, 'license_refused'], [$r['status'], $r['kind']]);
        $this->assertSame([], $models->all(SetId::parse('10002')));
        $this->assertStringContainsString('lego/10002: model refused: The licence "Not redistributable', (string) file_get_contents("{$this->dir}/test.log"));
    }

    public function testModelsOfEarlierVersionsAreCompletedOnce(): void
    {
        // #42 fetched models from the OMR and wrote the licence without reading it
        $this->file('sets/lego/6080/set.txt', "name: Old Castle\n");
        $this->file('sets/lego/6080/model.mpd', ModelLicenseTest::fixture('6080-1 - Old Castle.mpd'));
        $this->file('sets/lego/6080/model.txt', "source: LDraw OMR\nurl: https://library.ldraw.org/omr/sets/502\nlicense: CC BY 4.0\nname: 6080-1.mpd\nadded: 2026-12-07\n");
        // #42 uploads without authors, and a model put there by hand without its text file
        $this->file('sets/lego/6080/model-2.ldr', self::MODEL);
        $this->file('sets/lego/6080/model-2.txt', "source: upload\nname: mine.ldr\n");
        $this->file('sets/lego/6080/model-3.mpd', ModelLicenseTest::fixture('6080-1 - Old Castle (CCAL).mpd'));
        // files that are not models of the set
        $this->file('sets/lego/6080/model-1.mpd', self::MODEL);
        $this->file('sets/lego/6080/model-99.mpd', self::MODEL);
        $this->file('sets/lego/6080/model-4.txt', "source: upload\n");
        mkdir("{$this->dir}/sets/lego/6080/model-5.ldr");
        // an .ldr next to the .mpd of the same number: the .mpd counts
        $this->file('sets/lego/6080/model-2.mpd', ModelLicenseTest::fixture('own tower.ldr'));

        $all = $this->models()->all(SetId::parse('6080'));
        $this->assertSame([1, 2, 3], array_column($all, 'n'));
        $this->assertSame(['LDraw OMR', 'https://library.ldraw.org/omr/sets/502', 'CC BY 2.0 and CC BY 4.0', ['Early Author [early]'], '2026-12-07'], [$all[0]['source'], $all[0]['url'], $all[0]['license'], $all[0]['authors'], $all[0]['added']]);
        $this->assertSame(['model-2.mpd', 'upload', 'mine.ldr', 'Kid Builder'], [$all[1]['file'], $all[1]['source'], $all[1]['name'], $all[1]['author']]);
        $this->assertSame(['LDraw OMR', 'https://library.ldraw.org/omr/set/6080-1', 'CCAL 2.0', 'Early Author'], [$all[2]['source'], $all[2]['url'], $all[2]['license'], $all[2]['author']]);
        $txt = (string) file_get_contents("{$this->dir}/sets/lego/6080/model.txt");
        $this->assertStringContainsString('checked: ' . gmdate('Y-m-d'), $txt);
        $this->assertStringContainsString('author: Early Author [early]', $txt);
        $this->assertStringContainsString('lego/6080: model.txt completed from the model header', (string) file_get_contents("{$this->dir}/test.log"));
        // read once: an edit of the text file afterwards stays
        file_put_contents("{$this->dir}/sets/lego/6080/model.txt", "source: LDraw OMR\nauthor: Edited\nchecked: 2026-12-10\n");
        $this->assertSame('Edited', $this->models()->find(SetId::parse('6080'))['author']);
    }

    public function testAnOldModelWithAnAssumedLicenceAndNoLine(): void
    {
        // an earlier version's folder with a model of the OMR whose file names no licence
        $this->file('31099/31099_Prod.jpg', 'x');
        $this->file('31099/model.ldr', self::MODEL);
        $this->file('31099/model.txt', "source: LDraw OMR\nlicense: CC BY 4.0\nauthor: Old Name\n");
        $model = $this->models()->find(SetId::parse('31099'));
        $this->assertSame(['model.ldr', 'Sample Author', '', 'LDraw OMR', 'https://library.ldraw.org/omr/set/31099-1'], [$model['file'], $model['author'], $model['license'], $model['source'], $model['url']], 'the assumed licence is not shown: licence unknown');
        $this->file('31100/31100_Prod.jpg', 'x');
        $this->file('31100/model.ldr', "0 x\n0 !LICENSE Not redistributable\n1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat\n");
        $this->file('31100/model.txt', "license: CC BY 4.0\nauthor: Old Name\n");
        $model = $this->models()->find(SetId::parse('31100'));
        $this->assertSame(['', 'Old Name', 'upload'], [$model['license'], $model['author'], $model['source']], 'a refused licence is not shown as an accepted one');
    }

    public function testRefusals(): void
    {
        $this->file('sets/lego/10001/set.txt', "name: Plane\n");
        $models = $this->models();
        $this->assertSame(400, $models->add('../x', self::MODEL, 'a.ldr')['status']);
        $this->assertSame(404, $models->add('10002', self::MODEL, 'a.ldr')['status']);
        $this->assertSame([400, 'not_ldraw'], [($r = $models->add('10001', self::MODEL, 'a.pdf'))['status'], $r['kind']]);
        $this->assertSame([400, 'not_ldraw'], [($r = $models->add('10001', 'hello', 'a.ldr'))['status'], $r['kind']]);
        $this->assertSame(413, $models->add('10001', str_repeat('0', SetModel::MAX_BYTES + 1), 'a.ldr')['status']);
        $this->assertSame(400, $models->remove('../x', 1)['status']);
        if (!self::isRoot()) {
            chmod("{$this->dir}/sets/lego/10001", 0555);
            $r = $models->add('10001', self::MODEL, 'a.mpd');
            chmod("{$this->dir}/sets/lego/10001", 0755);
            $this->assertSame([500, 'Cannot write model.mpd', 'write'], [$r['status'], $r['error'], $r['kind']]);
            $this->assertFileDoesNotExist("{$this->dir}/sets/lego/10001/model.mpd");
        }
    }
}

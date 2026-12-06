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

    public function testSaveFindReplaceRemove(): void
    {
        $this->file('sets/lego/10001/set.txt', "name: Plane\n");
        $models = $this->models();
        $id = SetId::parse('10001');
        $this->assertNull($models->find($id));
        $this->assertSame(['ok' => true, 'error' => null, 'status' => 200], $models->save('10001', self::MODEL, 'ldr', ['source' => 'upload', 'name' => 'plane.ldr', 'url' => '']));
        $model = $models->find($id);
        $this->assertSame('model.ldr', $model['file']);
        $this->assertSame(['upload', 'Sample Author', 'plane.ldr', '', ''], [$model['source'], $model['author'], $model['name'], $model['url'], $model['license']]);
        $this->assertSame(gmdate('Y-m-d'), $model['added']);
        // an OMR model replaces it: the other file goes
        $models->save('lego/10001', "0 FILE main.ldr\n" . self::MODEL, 'mpd', ['source' => 'LDraw OMR', 'url' => 'https://omr.example/omr/sets/1', 'license' => 'CC BY 4.0']);
        $this->assertFileDoesNotExist("{$this->dir}/sets/lego/10001/model.ldr");
        $model = $models->find($id);
        $this->assertSame(['model.mpd', 'LDraw OMR', 'CC BY 4.0'], [$model['file'], $model['source'], $model['license']]);
        $this->assertSame(['ok' => true, 'error' => null, 'status' => 200], $models->remove('10001'));
        $this->assertNull($models->find($id));
        $this->assertFileDoesNotExist("{$this->dir}/sets/lego/10001/model.txt");
        $this->assertSame(404, $models->remove('10001')['status']);
        $this->assertStringContainsString('lego/10001: model removed', (string) file_get_contents("{$this->dir}/test.log"));
    }

    public function testAModelWithoutItsTextFile(): void
    {
        // an earlier version's folder, with a model put there by hand
        $this->file('31099/31099_Prod.jpg', 'x');
        $this->file('31099/1100001.pdf', '%PDF-1.4');
        $this->file('31099/model.ldr', self::MODEL);
        $model = $this->models()->find(SetId::parse('31099'));
        $this->assertSame(['model.ldr', ''], [$model['file'], $model['author']]);
    }

    public function testRefusals(): void
    {
        $this->file('sets/lego/10001/set.txt', "name: Plane\n");
        $models = $this->models();
        $this->assertSame(400, $models->save('../x', self::MODEL, 'ldr', [])['status']);
        $this->assertSame(404, $models->save('10002', self::MODEL, 'ldr', [])['status']);
        $this->assertSame(400, $models->save('10001', 'hello', 'ldr', [])['status']);
        $this->assertSame(413, $models->save('10001', str_repeat('0', SetModel::MAX_BYTES + 1), 'ldr', [])['status']);
        $this->assertSame(400, $models->remove('../x')['status']);
        if (!self::isRoot()) {
            chmod("{$this->dir}/sets/lego/10001", 0555);
            $r = $models->save('10001', self::MODEL, 'mpd', []);
            chmod("{$this->dir}/sets/lego/10001", 0755);
            $this->assertSame([500, 'Cannot write model.mpd'], [$r['status'], $r['error']]);
        }
    }
}

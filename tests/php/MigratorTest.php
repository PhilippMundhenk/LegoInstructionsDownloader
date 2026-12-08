<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Library;
use Studstash\Log;
use Studstash\Migrator;

/** Ported from tests/test_migrate_resilience.sh: one failing folder never stops the others. */
final class MigratorTest extends TestCase
{
    private function run_(string $dir): array
    {
        $log = new Log("{$this->dir}/../" . basename($this->dir) . '.log');
        $result = (new Migrator(new Library($dir), $log))->run();
        $text = (string) file_get_contents($log->file);
        unlink($log->file);
        return [$result, $text];
    }

    public function testMovesEveryKindOfOldFolderAndSkipsStrayOnes(): void
    {
        $this->file('31099/data.json', self::dataJson(['de-de' => ['display_title' => 'Propellerflugzeug']]));
        $this->file('31099/6308552.pdf');
        $this->file('30640/name.txt', 'Cute Pug');
        $this->file('7696/7696', '<meta property="og:title" content="Train Station">');
        $this->file('7696/a.pdf');
        $this->file('99001/a.pdf');
        $this->file('88888/notes.doc');
        $this->file('random/stray.pdf');
        $this->file('sets/lego/1/set.txt', "name: Already new\n");

        [$result, $log] = $this->run_($this->dir);
        $this->assertSame(['migrated' => 4, 'failed' => 0], $result);
        $this->assertStringContainsString("31099 -> sets/lego/31099 'Propellerflugzeug'", $log);
        $this->assertStringContainsString('done — 4 migrated, 0 failed', $log);
        $this->assertStringContainsString("name: Train Station\n", (string) file_get_contents("{$this->dir}/sets/lego/7696/set.txt"));
        $this->assertStringContainsString("name: Set 99001\n", (string) file_get_contents("{$this->dir}/sets/lego/99001/set.txt"));
        $this->assertFileExists("{$this->dir}/sets/lego/31099/data.json", 'old marker files are kept');
        $this->assertDirectoryExists("{$this->dir}/88888");
        $this->assertDirectoryExists("{$this->dir}/random");
        $this->assertFileExists("{$this->dir}/studstash.txt");

        [$again] = $this->run_($this->dir);
        $this->assertSame(['migrated' => 0, 'failed' => 0], $again, 'idempotent');
    }

    public function testDeletesTheMocsOfRebrickableOfEarlierVersions(): void
    {
        $this->file('mocs/rebrickable/alternates/31099-1.tsv', "# fetched: 2026-12-01\nMOC-1\tx\n");
        $this->file('mocs/rebrickable/state.txt', "last_run: x\n");
        $this->file('mocs/own.tsv', "MOC-IMPORTED\n");
        [, $log] = $this->run_($this->dir);
        $this->assertDirectoryDoesNotExist("{$this->dir}/mocs/rebrickable");
        $this->assertFileExists("{$this->dir}/mocs/own.tsv", 'imported parts lists stay');
        $this->assertStringContainsString('removed mocs/rebrickable', $log);
    }

    public function testKeepsAnExistingSetTxt(): void
    {
        $this->file('5/set.txt', "name: Written in place\n");
        $this->run_($this->dir);
        $this->assertSame("name: Written in place\n", file_get_contents("{$this->dir}/sets/lego/5/set.txt"));
    }

    public function testExistingTargetLeavesTheOldFolderInPlace(): void
    {
        $this->file('31099/name.txt', 'Old');
        $this->file('sets/lego/31099/set.txt', "name: New\n");
        [$result, $log] = $this->run_($this->dir);
        $this->assertSame(['migrated' => 0, 'failed' => 1], $result);
        $this->assertStringContainsString('31099: ERROR sets/lego/31099 exists already, left in place', $log);
        $this->assertFileExists("{$this->dir}/31099/set.txt");
    }

    public function testReadOnlyFolderIsLoggedAndTheLoopGoesOn(): void
    {
        if (self::isRoot()) {
            $this->markTestSkipped('root can write everywhere');
        }
        $this->file('10000/a.pdf');
        $this->file('20000/a.pdf');
        $this->file('30000/a.pdf');
        chmod("{$this->dir}/20000", 0555);
        [$result, $log] = $this->run_($this->dir);
        // 20000 gets neither its set.txt nor moved, and still shows from its files
        $this->assertSame(['migrated' => 2, 'failed' => 1], $result);
        $this->assertMatchesRegularExpression('/20000: ERROR could not write .*set\.txt/', $log);
        $this->assertStringContainsString('20000: ERROR could not move', $log);
        $this->assertFileExists("{$this->dir}/sets/lego/30000/set.txt");
        $this->assertFileDoesNotExist("{$this->dir}/20000/set.txt");
        $this->assertSame('Set 20000', (new Library($this->dir))->list()[1]['title']);
    }

    public function testUnwritableDataFolderLeavesEverythingReadable(): void
    {
        if (self::isRoot()) {
            $this->markTestSkipped('root can write everywhere');
        }
        $this->file('10000/name.txt', 'Plane');
        chmod($this->dir, 0555);
        [$result, $log] = $this->run_($this->dir);
        $this->assertSame(['migrated' => 0, 'failed' => 1], $result);
        $this->assertStringContainsString('ERROR could not write', $log);
        $this->assertStringContainsString('10000: ERROR could not move to sets/lego/10000, left in place', $log);
        $this->assertSame(['Plane'], array_column((new Library($this->dir))->list(), 'title'));
    }

    public function testMissingDataFolder(): void
    {
        [$result, $log] = $this->run_("{$this->dir}/missing");
        $this->assertSame(['migrated' => 0, 'failed' => 0], $result);
        $this->assertStringContainsString('missing, nothing to migrate', $log);
    }
}

<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Backup;
use Studstash\Log;
use Studstash\ZipReader;

final class BackupTest extends TestCase
{
    use ZipFixture;

    /** A collection of every layout, with things that must stay out of a backup. */
    private function collection(string $root): void
    {
        $this->file('sets/lego/31099/set.txt', "name: Plane Ü\nquantity: 2\n");
        $this->file('sets/lego/31099/parts.tsv', "part\tcolor\tquantity\n3001\t4\t2\n");
        $this->file('sets/lego/31099/parts-adjust.tsv', "3001\t4\t-1\n");
        $this->file('sets/lego/31099/6000001.pdf', "%PDF-1.4 booklet\n");
        $this->file('sets/lego/31099/6000001.png', 'png');
        $this->file('sets/lego/31099/Anleitung (2) Ü.pdf', '%PDF-1.4 second');
        $this->file('sets/lego/31099/evil.php', '<?php echo 1;');
        $this->file('sets/lego/31099/.tmp-1234', 'half');
        $this->file('sets/lego/31099/set.txt.tmp-ab12', 'half');
        $this->file('sets/nanoblock/NBH-1/set.txt', "name: Tiny\n");
        $this->file('7696/7696', '<html>');
        $this->file('7696/1300001.pdf', '%PDF-1.4');
        $this->file('7696/name.txt', "Train\n");
        $this->file('loose-parts/lot-1.tsv', "# name: Lot\n3001\t4\t5\n");
        $this->file('loose-minifigs/fig-a/minifig.txt', "name: Figure\n");
        $this->file('loose-minifigs/fig-a/photo.jpg', 'jpg');
        $this->file('tags/kids.txt', "kid1\nkid2\n");
        $this->file('brands/mine.txt', "name: Mine\n");
        $this->file('catalog/rebrickable/sets.csv', 'big');
        $this->file('cache/x.txt', 'derived');
        $this->file('locks/x.lock', '');
        $this->file('backfill.tsv', "id\tstatus\n");
        $this->file('studstash.txt', "format: 1\n");
        $this->file('@eaDir/x.txt', 'synology');
        $this->file('config.json', json_encode(['http' => ['timeout' => 7], 'admin' => ['pin' => '4711'], 'catalog' => ['api_key' => 'abc', 'refresh_days' => 3]]));
        @symlink('/etc/hostname', "{$this->dir}/sets/lego/31099/link.txt");
    }

    /** @return list<string> the names in a zip */
    private function names(string $zip): array
    {
        return array_column((new ZipReader($zip))->entries(), 'name');
    }

    public function testExportHoldsTheTextFilesAndNoSecrets(): void
    {
        $this->collection($this->dir);
        $backup = new Backup($this->dir);
        $result = $backup->export("{$this->dir}/out.zip", false);
        $names = $this->names("{$this->dir}/out.zip");
        $this->assertSame($result['files'] + 1, count($names), 'the files and the manifest');
        $expected = [
            'config.json', '7696/7696', '7696/name.txt', 'brands/mine.txt', 'loose-minifigs/fig-a/minifig.txt', 'loose-parts/lot-1.tsv',
            'sets/lego/31099/parts-adjust.tsv', 'sets/lego/31099/parts.tsv', 'sets/lego/31099/set.txt', 'sets/nanoblock/NBH-1/set.txt', 'tags/kids.txt',
        ];
        $this->assertSame($expected, array_slice($names, 0, -1));
        $this->assertSame('backup.txt', end($names));
        $zip = new ZipReader("{$this->dir}/out.zip");
        $byName = array_column($zip->entries(), null, 'name');
        $config = json_decode($zip->read($byName['config.json'], 1 << 20), true);
        $this->assertSame(['http' => ['timeout' => 7], 'admin' => ['pin' => ''], 'catalog' => ['api_key' => '', 'refresh_days' => 3]], $config);
        $this->assertStringNotContainsString('4711', (string) file_get_contents("{$this->dir}/out.zip"));
        $this->assertStringContainsString('media: no', $zip->read($byName['backup.txt'], 1000));
        $this->assertSame("name: Plane Ü\nquantity: 2\n", $zip->read($byName['sets/lego/31099/set.txt'], 1000));
    }

    public function testExportWithPdfsAndPictures(): void
    {
        $this->collection($this->dir);
        $backup = new Backup($this->dir);
        $backup->export("{$this->dir}/out.zip", true);
        $names = $this->names("{$this->dir}/out.zip");
        foreach (['sets/lego/31099/6000001.pdf', 'sets/lego/31099/6000001.png', 'sets/lego/31099/Anleitung (2) Ü.pdf', '7696/1300001.pdf', 'loose-minifigs/fig-a/photo.jpg'] as $media) {
            $this->assertContains($media, $names);
        }
        foreach (['sets/lego/31099/evil.php', 'catalog/rebrickable/sets.csv', 'cache/x.txt', 'locks/x.lock', 'backfill.tsv', 'studstash.txt', '@eaDir/x.txt', 'sets/lego/31099/link.txt'] as $never) {
            $this->assertNotContains($never, $names);
        }
        $summary = $backup->summary();
        $this->assertSame([11, 5], [$summary['files'], $summary['media_files']]);
        $this->assertGreaterThan(0, $summary['bytes']);
    }

    public function testExportWithoutConfigOrWithBrokenConfig(): void
    {
        $this->file('sets/lego/1/set.txt', "name: A\n");
        $backup = new Backup($this->dir);
        $backup->export("{$this->dir}/a.zip", false);
        $this->assertSame(['sets/lego/1/set.txt', 'backup.txt'], $this->names("{$this->dir}/a.zip"));
        $this->file('config.json', '{ not json');
        $backup->export("{$this->dir}/b.zip", false);
        $this->assertSame(['sets/lego/1/set.txt', 'backup.txt'], $this->names("{$this->dir}/b.zip"), 'a damaged config is left out, not exported with secrets');
        $this->assertNull(Backup::withoutSecrets('[1'));
        $this->assertSame(1, json_decode((string) Backup::withoutSecrets('{"a":1}'), true)['a']);
    }

    /** @dataProvider paths */
    public function testWhichPathsBelongInADataFolder(string $name, bool $allowed): void
    {
        $this->assertSame($allowed, Backup::validate($name) !== null, $name);
    }

    /** @return array<string, array{string, bool}> */
    public static function paths(): array
    {
        $ok = ['config.json', 'backup.txt', 'sets/lego/31099/set.txt', 'sets/lego/6080-1/6000001.pdf', 'sets/nanoblock/NBH-1/page-001.jpg', 'sets/custom/grandmas-castle/Anleitung Ü (2).pdf',
            '31099/data.json', '7696/7696', 'sets/lego/7696/7696', '31099/1100001.png', 'loose-parts/lot-1.tsv', 'loose-minifigs/fig-a/photo.png', 'loose-minifigs/fig-a/parts.tsv', 'tags/kids.txt', 'brands/mine.txt'];
        $bad = ['', '/etc/passwd', '../x.txt', 'sets/../x.txt', 'sets/lego/31099/../../../x.txt', './config.json', 'sets//lego/1/set.txt', 'sets/lego/31099/', 'sets/lego/1/a\\b.txt',
            "sets/lego/1/a\0.txt", "sets/lego/1/a\n.txt", 'C:/x.txt', 'config.JSON.php', 'index.php', 'sets/lego/31099/evil.php', 'sets/lego/31099/evil.php.txt.exe', 'sets/lego/31099/.htaccess',
            'sets/lego/31099/.tmp-1', 'sets/lego/31099/noextension', 'sets/lego/31099/a.html', 'sets/lego/31099/a.svg', 'sets/LEGO/1/set.txt', 'sets/lego/abc/set.txt', 'sets/lego/1/sub/set.txt',
            'sets/lego/31099', 'sets/lego', 'sets/set.txt', 'catalog/rebrickable/sets.csv', 'cache/a.txt', 'locks/a.lock', 'tags/kids.tsv', 'tags/sub/kids.txt', 'brands/mine.json',
            'loose-parts/lot 1.tsv', 'loose-parts/lot-1.txt', 'loose-parts/sub/lot.tsv', 'loose-minifigs/fig-a.txt', 'loose-minifigs/-bad/minifig.txt', '0123456789/set.txt', '31099/sub/a.txt', '31099/9999999999',
            '31099/a.php', str_repeat('a', 301), "sets/lego/1/\xff\xfe.txt", 'studstash.txt', 'backfill.tsv'];
        $out = [];
        foreach ($ok as $name) {
            $out["ok $name"] = [$name, true];
        }
        foreach ($bad as $name) {
            $out['refused ' . addcslashes($name, "\0..\37") . ' ' . strlen($name)] = [$name, false];
        }
        return $out;
    }

    public function testRestoreIntoAnEmptyFolderPreviewsFirst(): void
    {
        $this->collection($this->dir);
        $zip = "{$this->dir}/out.zip";
        (new Backup($this->dir))->export($zip, true);
        $target = "{$this->dir}-restored";
        mkdir($target);
        $backup = new Backup($target, new Log("$target/log"));
        $preview = $backup->restore($zip, false, false);
        $this->assertTrue($preview['ok']);
        $this->assertSame(16, $preview['entries']);
        $this->assertCount(16, $preview['new']);
        $this->assertSame([[], 0, 0], [$preview['conflicts'], $preview['written'], $preview['skipped']]);
        $this->assertDirectoryDoesNotExist("$target/sets", 'a preview writes nothing');
        $done = $backup->restore($zip, true, false);
        $this->assertTrue($done['ok']);
        $this->assertSame(16, $done['written']);
        $this->assertSame("name: Plane Ü\nquantity: 2\n", file_get_contents("$target/sets/lego/31099/set.txt"));
        $this->assertSame('%PDF-1.4 second', file_get_contents("$target/sets/lego/31099/Anleitung (2) Ü.pdf"));
        $this->assertSame('<html>', file_get_contents("$target/7696/7696"));
        $this->assertFileDoesNotExist("$target/backup.txt");
        $this->assertSame('', json_decode((string) file_get_contents("$target/config.json"), true)['admin']['pin']);
        $this->assertStringContainsString('restore: 16 written, 0 left as they were, 0 unchanged', (string) file_get_contents("$target/log"));
        // the same backup again: everything is the same, nothing to do
        $again = $backup->restore($zip, true, true);
        $this->assertSame([16, 0, 0], [count($again['same']), $again['written'], $again['skipped']]);
        $this->assertSame([], $again['new']);
        exec('rm -rf ' . escapeshellarg($target));
    }

    public function testNothingIsOverwrittenWithoutAsking(): void
    {
        $this->file('sets/lego/1/set.txt', "name: Backed up\n");
        $this->file('sets/lego/1/parts.tsv', "a\n");
        $this->file('config.json', json_encode(['http' => ['timeout' => 7], 'admin' => ['pin' => '']]));
        (new Backup($this->dir))->export("{$this->dir}/b.zip", false);
        $this->file('sets/lego/1/set.txt', "name: Edited since\n");
        unlink("{$this->dir}/sets/lego/1/parts.tsv");
        $this->file('config.json', json_encode(['http' => ['timeout' => 99], 'admin' => ['pin' => '4711']]));
        $backup = new Backup($this->dir);

        $preview = $backup->restore("{$this->dir}/b.zip", false, false);
        $this->assertSame(['sets/lego/1/parts.tsv'], $preview['new']);
        $this->assertSame(['config.json', 'sets/lego/1/set.txt'], $preview['conflicts']);
        $kept = $backup->restore("{$this->dir}/b.zip", true, false);
        $this->assertSame([1, 2], [$kept['written'], $kept['skipped']]);
        $this->assertSame("name: Edited since\n", file_get_contents("{$this->dir}/sets/lego/1/set.txt"));
        $this->assertFileExists("{$this->dir}/sets/lego/1/parts.tsv");
        $this->assertSame(99, json_decode((string) file_get_contents("{$this->dir}/config.json"), true)['http']['timeout']);

        $replaced = $backup->restore("{$this->dir}/b.zip", true, true);
        $this->assertSame(2, $replaced['written']);
        $this->assertSame("name: Backed up\n", file_get_contents("{$this->dir}/sets/lego/1/set.txt"));
        $config = json_decode((string) file_get_contents("{$this->dir}/config.json"), true);
        $this->assertSame([7, '4711'], [$config['http']['timeout'], $config['admin']['pin']], 'the PIN of this installation stays');
        $this->assertSame([], glob("{$this->dir}/sets/lego/1/*.tmp-*"));
    }

    /** @dataProvider hostileArchives */
    public function testHostileArchivesAreRefusedWholeAndWriteNothing(string $why, array $entries): void
    {
        $this->file('sets/lego/1/set.txt', "name: Mine\n");
        $zip = $this->rawZip("{$this->dir}/h.zip", ['sets/lego/2/set.txt' => 'fine'] + $entries);
        foreach ([false, true] as $apply) {
            $result = (new Backup($this->dir))->restore($zip, $apply, true);
            $this->assertFalse($result['ok'], $why);
            $this->assertSame('invalid_archive', $result['kind'], $why);
            $this->assertNotSame('', (string) $result['error']);
        }
        $this->assertFileDoesNotExist("{$this->dir}/sets/lego/2/set.txt", 'not even the harmless files of a hostile archive');
        $this->assertFileDoesNotExist("{$this->dir}/../evil.txt");
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function hostileArchives(): array
    {
        return [
            'parent folder' => ['traversal', ['../evil.txt' => 'x']],
            'deep traversal' => ['traversal', ['sets/lego/1/../../../evil.txt' => 'x']],
            'absolute path' => ['absolute', ['/etc/cron.d/evil.txt' => 'x']],
            'backslashes' => ['backslash', ['sets\\lego\\1\\..\\..\\evil.txt' => 'x']],
            'a script' => ['script', ['sets/lego/1/shell.php' => '<?php system($_GET[0]);']],
            'a script behind a data name' => ['script', ['sets/lego/1/shell.php.txt.php' => 'x']],
            'a hidden file' => ['hidden', ['sets/lego/1/.htaccess' => 'x']],
            'outside the layout' => ['layout', ['catalog/evil.csv' => 'x', 'public/index.php' => 'x']],
            'a symbolic link' => ['link', ['sets/lego/1/link.txt' => ['data' => '/etc/passwd', 'attr' => 0120777 << 16]]],
            'the same file twice' => ['twice', ['sets/lego/3/set.txt' => 'a', 'sets/lego/3/set.txt ' => 'b', 'tags/a.txt' => 'x', 'tags//a.txt' => 'y']],
            'a file of 900 MB in a few bytes' => ['bomb', ['sets/lego/1/big.pdf' => ['data' => str_repeat('a', 10), 'size' => 900 << 20, 'csize' => 10]]],
            'a file that says it is bigger than allowed' => ['large', ['sets/lego/1/big.pdf' => ['data' => 'x', 'size' => (1 << 30) + 1, 'csize' => 1 << 30]]],
            'many files that together are too large' => ['total', array_combine(array_map(fn (int $i): string => "sets/lego/1/f$i.pdf", range(1, 9)), array_fill(0, 9, ['data' => 'x', 'size' => 1 << 30, 'csize' => 1 << 30]))],
        ];
    }

    public function testNotAZip(): void
    {
        file_put_contents("{$this->dir}/t.zip", 'this is not a zip file at all, just text ' . str_repeat('x', 100));
        $result = (new Backup($this->dir))->restore("{$this->dir}/t.zip", true, true);
        $this->assertSame(['invalid_archive', false], [$result['kind'], $result['ok']]);
        $this->assertStringContainsString('not a usable zip', (string) $result['error']);
    }

    public function testTheSameFileTwiceIsRefused(): void
    {
        $zip = $this->rawZip("{$this->dir}/t.zip", ['tags/a.txt' => 'one', 'tags/b.txt' => 'two']);
        file_put_contents($zip, str_replace('tags/b.txt', 'tags/a.txt', (string) file_get_contents($zip)));
        $result = (new Backup($this->dir))->restore($zip, true, true);
        $this->assertSame('invalid_archive', $result['kind']);
        $this->assertStringContainsString('lists a file twice', (string) $result['error']);
        $this->assertFileDoesNotExist("{$this->dir}/tags/a.txt");
    }

    public function testWhatIsInTheWayAndWhatCannotBeWritten(): void
    {
        mkdir("{$this->dir}/sets/lego/1/set.txt", 0777, true);
        $zip = $this->rawZip("{$this->dir}/h.zip", ['sets/lego/1/set.txt' => 'x']);
        $result = (new Backup($this->dir))->restore($zip, true, true);
        $this->assertSame('invalid_archive', $result['kind']);
        $this->assertStringContainsString('A folder is in the way', (string) $result['error']);
        // a damaged file in the middle: what was restored before stays, the error says so
        $this->file('tags/old.txt', 'old');
        $zip = $this->rawZip("{$this->dir}/d.zip", [
            'brands/a.txt' => 'first',
            'sets/lego/9/set.txt' => ['data' => 'hello', 'crc' => 1],
            'tags/z.txt' => 'last',
        ]);
        $result = (new Backup($this->dir))->restore($zip, true, true);
        $this->assertFalse($result['ok']);
        $this->assertSame('restore_failed', $result['kind']);
        $this->assertStringContainsString('1 files were restored before that', (string) $result['error']);
        $this->assertFileExists("{$this->dir}/brands/a.txt");
        $this->assertFileDoesNotExist("{$this->dir}/sets/lego/9/set.txt", 'no half-written file');
        $this->assertSame([], glob("{$this->dir}/sets/lego/9/*") ?: []);
        $this->assertFileDoesNotExist("{$this->dir}/tags/z.txt");
    }

    public function testUnwritableFolders(): void
    {
        if (self::isRoot()) {
            $this->markTestSkipped('root can write anywhere');
        }
        mkdir("{$this->dir}/ro");
        $zip = $this->rawZip("{$this->dir}/h.zip", ['tags/a.txt' => 'x']);
        chmod("{$this->dir}/ro", 0555);
        $result = (new Backup("{$this->dir}/ro"))->restore($zip, true, true);
        chmod("{$this->dir}/ro", 0755);
        $this->assertSame('restore_failed', $result['kind']);
        $this->assertStringContainsString('Could not create the folder', (string) $result['error']);
        mkdir("{$this->dir}/ro2/tags", 0777, true);
        chmod("{$this->dir}/ro2/tags", 0555);
        $result = (new Backup("{$this->dir}/ro2"))->restore($zip, true, true);
        chmod("{$this->dir}/ro2/tags", 0755);
        $this->assertSame('restore_failed', $result['kind']);
        $this->assertStringContainsString('Could not write a.txt', (string) $result['error']);
    }

    public function testFilesOfEarlierVersionsAndASymlinkedFolder(): void
    {
        $this->file('31099/data.json', '{"hits":[]}');
        $this->file('31099/1100001.pdf', '%PDF');
        $this->file('30640/name.txt', "Pug\n");
        $this->file('real/x.txt', 'x');
        @symlink("{$this->dir}/real", "{$this->dir}/sets");
        $this->assertSame(['30640/name.txt', '31099/data.json'], array_column((new Backup($this->dir))->files(false), 'name'));
        $this->assertSame(['30640/name.txt', '31099/1100001.pdf', '31099/data.json'], array_column((new Backup($this->dir))->files(true), 'name'));
    }

    public function testDirectoryEntriesAreSkipped(): void
    {
        $zip = $this->rawZip("{$this->dir}/d.zip", ['sets/' => '', 'sets/lego/' => '', 'tags/a.txt' => 'x']);
        $result = (new Backup($this->dir))->restore($zip, true, false);
        $this->assertSame([true, 1], [$result['ok'], $result['written']]);
    }

    public function testSizesForPeople(): void
    {
        $this->assertSame('0 B', \Studstash\BackupPage::size(0));
        $this->assertSame('1.0 KB', \Studstash\BackupPage::size(1024));
        $this->assertSame('12 KB', \Studstash\BackupPage::size(12 * 1024 + 100));
        $this->assertSame('3.4 MB', \Studstash\BackupPage::size((int) (3.4 * 1024 * 1024)));
        $this->assertSame('2000 GB', \Studstash\BackupPage::size(2000 * 1024 ** 3));
    }
}

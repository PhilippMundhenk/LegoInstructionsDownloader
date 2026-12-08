<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Buildable;
use Studstash\BuildIndex;
use Studstash\BuildPage;
use Studstash\Catalog;
use Studstash\CatalogUpdater;
use Studstash\Config;
use Studstash\HttpClient;
use Studstash\I18n;
use Studstash\Library;
use Studstash\Lock;
use Studstash\Log;
use Studstash\Mocs;
use Studstash\Mode;
use Studstash\PartImages;
use Studstash\PartsApi;
use Studstash\PartsExport;
use Studstash\PartsInventory;
use Studstash\PartsLibrary;

final class BuildableTest extends TestCase
{
    use CatalogFixture;

    private const OK = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];

    /** The parts of 31099-1, 30640-1 and 7696-1, the browser tests' collection. */
    private const OWNED = ['3001,14' => 2, '3023,1' => 4, '3024,1' => 2, '3003,15' => 3, '3001,0' => 4, '3023,71' => 2];

    private function owned(string $set): void
    {
        $this->file("sets/lego/$set/set.txt", "name: Set $set\n");
        $inv = PartsInventory::fromCatalog(new Catalog($this->dir), "$set-1");
        PartsInventory::write("{$this->dir}/sets/lego/$set/parts.tsv", $inv['meta'], $inv['rows']);
    }

    public function testTheBuildIndex(): void
    {
        $dir = $this->installCatalog();
        $this->assertFalse(BuildIndex::current($dir));
        $this->assertSame(10, BuildIndex::ensure(new Catalog($this->dir)), 'sets with parts; figures and empty sets are left out');
        $this->assertTrue(BuildIndex::current($dir));
        $this->assertNull(BuildIndex::ensure(new Catalog($this->dir)), 'already current');
        $lines = [];
        foreach (file("$dir/" . BuildIndex::FILE, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $lines[explode("\t", $line)[0]] = $line;
        }
        // minifigures as their parts, spare parts left out
        $this->assertSame("6080-1\tOld Castle\t1984\t29\t3001,4=10;3023,0=6;3062b,47=4;4073,14=3;3626c,14=2;973c01,1=2;970c00,0=2\t3001=10;3023=6;3062b=4;4073=3;3626c=2;973c01=2;970c00=2\t2\t0", $lines['6080-1']);
        // a multipack holds its sets; the latest inventory version counts
        $this->assertSame("66001-1\tSample Value Pack\t2021\t15\t3003,4=4;3024,0=8;3003,15=3\t3003=7;3024=8\t1\t0", $lines['66001-1']);
        $this->assertStringStartsWith("31099-1\tPropeller Plane\t2019\t8\t", $lines['31099-1']);
        $this->assertArrayNotHasKey('fig-000001', $lines);
        $this->assertArrayNotHasKey('10006-1', $lines);
        // no catalog, or someone else building: nothing to do
        $this->assertNull(BuildIndex::ensure(new Catalog("{$this->dir}/none")));
        unlink("$dir/build/version.txt");
        $held = Lock::acquire($this->dir, 'build-index');
        $this->assertNull(BuildIndex::ensure(new Catalog($this->dir)));
        $held?->release();
        if (!self::isRoot()) {
            \Studstash\Files::removeTree("$dir/build");
            chmod($dir, 0555);
            try {
                BuildIndex::build($dir);
                $this->fail('no exception');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('cannot create', $e->getMessage());
            } finally {
                chmod($dir, 0777);
            }
            mkdir("$dir/build");
            chmod("$dir/build", 0555);
            try {
                BuildIndex::build($dir);
                $this->fail('no exception');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('cannot write', $e->getMessage());
            } finally {
                chmod("$dir/build", 0777);
            }
        }
    }

    public function testFindSetsCachedAndInAnyColour(): void
    {
        $this->installCatalog();
        $b = new Buildable($this->dir, new Catalog($this->dir));
        $this->assertSame(['results' => [], 'checked' => 0, 'skipped' => 0, 'seconds' => 0.0, 'cached' => false, 'index' => false], $b->find(self::OWNED, ['missing' => 3]));
        BuildIndex::ensure(new Catalog($this->dir));
        $owned = ['31099-1', '30640-1', '7696-1'];
        $r = $b->find(self::OWNED, ['missing' => 3, 'exclude' => $owned]);
        $this->assertSame([false, true, 10], [$r['cached'], $r['index'], $r['checked']]);
        $this->assertSame([['set_num' => '30699-1', 'name' => 'Hedgehog Habitat', 'year' => '2020', 'pieces' => 2, 'missing' => 2, 'rows' => [['part' => '3001', 'color' => '71', 'quantity' => 2]], 'sources' => []]], $r['results']);
        $this->assertTrue($b->find(self::OWNED, ['missing' => 3, 'exclude' => $owned])['cached']);
        // any colour: the part counts in every colour; the set's first colour names it
        $any = $b->find(self::OWNED, ['missing' => 3, 'any' => true, 'exclude' => $owned])['results'];
        $this->assertSame(['30699-1' => 0, '10002-1' => 2], array_column($any, 'missing', 'set_num'));
        $this->assertSame([['part' => '3024', 'color' => '0', 'quantity' => 2]], $any[1]['rows']);
        // the owned sets themselves, complete, biggest first
        $all = $b->find(self::OWNED, ['missing' => 0, 'any' => true]);
        $this->assertSame(['31099-1', '7696-1', '30640-1', '30699-1'], array_column($all['results'], 'set_num'));
        // old cache files go
        for ($i = 0; $i < 25; $i++) {
            touch("{$this->dir}/cache/buildable/old-$i.json", time() - 1000 + $i);
        }
        $b->find(self::OWNED, ['missing' => 1]);
        $this->assertCount(20, glob("{$this->dir}/cache/buildable/*.json") ?: []);
        $this->assertFileDoesNotExist("{$this->dir}/cache/buildable/old-0.json");
    }

    public function testOneSetAndMocs(): void
    {
        $this->installCatalog();
        $catalog = new Catalog($this->dir);
        $b = new Buildable($this->dir, $catalog);
        $this->assertNull($b->missingFor('10002-1', self::OWNED, false), 'no index yet');
        BuildIndex::ensure($catalog);
        $this->assertSame([['part' => '3003', 'color' => '4', 'quantity' => 2], ['part' => '3024', 'color' => '0', 'quantity' => 4]], $b->missingFor('10002-1', self::OWNED, false));
        $this->assertSame([['part' => '3024', 'color' => '0', 'quantity' => 2]], $b->missingFor('10002-1', self::OWNED, true));
        $this->assertNull($b->missingFor('99999-1', self::OWNED, false));
        $moc = [
            ['part' => '3001', 'color' => '14', 'quantity' => 3, 'spare' => false, 'kind' => 'part'],
            ['part' => 'fig-000002', 'color' => '-', 'quantity' => 1, 'spare' => false, 'kind' => 'minifig'],
        ];
        $this->assertSame(
            [['part' => '3001', 'color' => '14', 'quantity' => 1], ['part' => '3626c', 'color' => '14', 'quantity' => 1], ['part' => '973c01', 'color' => '4', 'quantity' => 1], ['part' => '970c00', 'color' => '15', 'quantity' => 1]],
            $b->missingOf($moc, self::OWNED, false),
        );
        $this->assertSame([['part' => '3626c', 'color' => '14', 'quantity' => 1], ['part' => '973c01', 'color' => '4', 'quantity' => 1], ['part' => '970c00', 'color' => '15', 'quantity' => 1]], $b->missingOf($moc, self::OWNED, true));
        $this->assertNull($b->missingOf($moc, self::OWNED, true, 2));
        $this->assertSame(['3001,4' => 5], Buildable::owned([['part' => '3001', 'color' => '4', 'quantity' => 2], ['part' => '3001', 'color' => '4', 'quantity' => 3]]));
    }

    public function testMocFiles(): void
    {
        $mocs = new Mocs($this->dir);
        $colors = ['4' => ['name' => 'Red']];
        $this->assertStringStartsWith('b.csv: Not a Rebrickable CSV', (string) $mocs->import("nothing\n", 'b.csv', '', '', $colors)['error']);
        $this->assertSame('The MOC needs a name', $mocs->import("Part,Color,Quantity\n3001,4,1\n", '.csv', '', '', $colors)['error']);
        $this->assertSame('tower', $mocs->import("Part,Color,Quantity\n3001,4,2\n", 'Tower.csv', '', 'Designer', $colors)['slug']);
        $this->assertSame('tower-2', $mocs->import("Part,Color,Quantity\n3001,4,1\n", 'x.csv', 'Tower', '', $colors)['slug']);
        $this->file('mocs/.hidden.tsv', "part\tcolor\tquantity\n");
        $this->assertSame(['Tower', 'Tower'], array_column($mocs->all(), 'name'));
        $this->assertSame(['Designer', 2], [$mocs->all()['tower']['source'], $mocs->all()['tower']['rows'][0]['quantity']]);
        $this->assertTrue($mocs->delete('tower-2')['ok']);
        $this->assertSame('No such MOC', $mocs->delete('../tower')['error']);
        if (!self::isRoot()) {
            chmod("{$this->dir}/mocs", 0555);
            $this->assertSame('Could not write the MOC', $mocs->import("Part,Color,Quantity\n3001,4,1\n", 'y.csv', '', '', $colors)['error']);
            $this->assertSame('Could not delete the MOC', $mocs->delete('tower')['error']);
            chmod("{$this->dir}/mocs", 0777);
            chmod($this->dir, 0555);
            $this->assertSame('Could not create mocs/', (new Mocs("{$this->dir}/sub"))->import("Part,Color,Quantity\n3001,4,1\n", 'y.csv', '', '', $colors)['error']);
            chmod($this->dir, 0777);
        }
    }

    public function testApiAndSimpleMode(): void
    {
        $this->installCatalog();
        $api = new PartsApi(new Library($this->dir), new Catalog($this->dir), new Log("{$this->dir}/log"), fn (string $path): bool => str_starts_with($path, $this->dir), new Mode(''));
        $advanced = [Mode::COOKIE => 'advanced'];
        $csv = $this->file('upload-1', "Part,Color,Quantity\n3001,4,3\n");
        $files = ['file' => ['tmp_name' => $csv, 'name' => 'tower.csv', 'error' => UPLOAD_ERR_OK]];
        $this->assertSame(403, $api->handle('POST', 'moc_import', [], [], self::OK, $files)->status, 'simple mode');
        $this->assertSame(['ok' => true, 'slug' => 'tower'], $api->handle('POST', 'moc_import', [], ['source' => 'Shop'], self::OK, $files, $advanced)->data());
        $this->assertSame('No file given', $api->handle('POST', 'moc_import', [], [], self::OK, [], $advanced)->data()['error']);
        $this->assertSame(403, $api->handle('POST', 'moc_delete', [], ['moc' => 'tower'], self::OK)->status);
        $this->assertSame(['ok' => true], $api->handle('POST', 'moc_delete', [], ['moc' => 'tower'], self::OK, [], $advanced)->data());
        $this->assertStringContainsString('[parts] moc_delete tower', (string) file_get_contents("{$this->dir}/log"));
    }

    public function testPageExportAndPictures(): void
    {
        $this->assertSame(['missing' => 3, 'any' => false, 'owned' => false, 'min' => 30, 'all' => false, 'sort' => 'match', 'tag' => '', 'subs' => false], BuildPage::options([]));
        $this->assertSame(['missing' => 10, 'any' => true, 'owned' => true, 'min' => 0, 'all' => true, 'sort' => 'size', 'tag' => 'a=b', 'subs' => true], BuildPage::options(['missing' => '10', 'color' => 'any', 'owned' => '1', 'min' => '0', 'all' => '1', 'sort' => 'size', 'tag' => 'a=b', 'subs' => '1']));
        $this->assertSame([3, 30, 'match'], array_values(array_intersect_key(BuildPage::options(['missing' => '7', 'min' => '7', 'sort' => 'x']), ['missing' => 1, 'min' => 1, 'sort' => 1])));
        $library = new Library($this->dir);
        $render = fn (array $get, array $cookie = [Mode::COOKIE => 'advanced'], string $locale = 'en'): string => BuildPage::render(new PartsLibrary($library, new Catalog($this->dir)), $library, new Catalog($this->dir), new I18n($locale), $cookie, $get, '5', new Mode(''));
        $this->assertStringContainsString('Parts lists come from the local catalog.', $render([]));

        $this->installCatalog();
        foreach (['31099', '30640', '7696'] as $set) {
            $this->owned($set);
        }
        $this->file('sets/lego/30699/set.txt', "name: Sold\nsold: 2026-01-01\n");
        (new Mocs($this->dir))->import("Part,Color,Quantity\n3001,14,3\n", 'tower.csv', '', 'Shop', ['14' => ['name' => 'Yellow']]);
        (new Mocs($this->dir))->import("Part,Color,Quantity\n3001,14,1\n", 'small.csv', '', '', ['14' => ['name' => 'Yellow']]);
        $this->assertSame(['7696-1', '30640-1', '31099-1'], BuildPage::ownedSets($library), 'the sold set does not count');
        $this->assertStringContainsString('No set fits.', $render([]), 'by default sets under 30 pieces are left out');
        $this->assertFileExists($this->dir . '/' . Catalog::DIR . '/' . BuildIndex::FILE, 'the page builds the index of an older catalog');
        $html = $render(['min' => '0']);
        $this->assertStringContainsString('<a href="build.php" aria-current="page">Build</a>', $html);
        $this->assertStringContainsString('1 sets found among 10.', $html);
        $this->assertMatchesRegularExpression('/\(\d+\.\d s\)/', $html);
        $this->assertStringContainsString('<span class="part-num">30699-1</span> Hedgehog Habitat', $html);
        $this->assertStringContainsString('src="part-image.php?set=30699-1"', $html);
        $this->assertStringContainsString('href="parts-export.php?set=30699-1&amp;format=bricklink&amp;list=build"', $html);
        $this->assertStringContainsString('<option value="3" selected>Up to 3</option>', $html);
        $this->assertStringContainsString('data-action="moc_import"', $html);
        $this->assertStringContainsString('data-action="moc_delete" data-moc="tower"', $html);
        $this->assertStringContainsString('href="parts-export.php?moc=tower&amp;format=rebrickable&amp;list=build"', $html);
        $this->assertStringContainsString('<span class="build-badge">Complete</span>', $html, 'the small MOC');
        $html = $render(['missing' => '5', 'color' => 'any', 'owned' => '1', 'min' => '0'], [], 'de');
        $this->assertStringContainsString('(gespeichertes Ergebnis)', $render(['missing' => '5', 'color' => 'any', 'owned' => '1', 'min' => '0'], [], 'de'));
        $this->assertMatchesRegularExpression('/<p class="build-sources">Die meisten Teile aus Set \d+ ×\d+/', $html, 'the owned sets that supply the parts');
        $this->assertStringContainsString('<option value="0" selected>Jede Größe</option>', $html);
        $this->assertStringContainsString('parts-export.php?set=10002-1&amp;format=bricklink&amp;list=build&amp;color=any', $html);
        $this->assertStringNotContainsString('data-action="moc_import"', $html, 'simple mode');
        $this->assertStringNotContainsString('data-action="moc_delete"', $html);
        $this->assertStringContainsString('<option value="5" selected>Bis zu 5</option>', $html);
        $this->assertStringContainsString('<option value="0">Keine (nur vollständige Sets)</option>', $html);
        $none = $render(['missing' => '0', 'min' => '0']);
        $this->assertStringContainsString('No set fits.', $none);

        // a line the catalog does not know gets an empty picture tile
        $index = $this->dir . '/' . Catalog::DIR . '/' . BuildIndex::FILE;
        file_put_contents($index, "99999-1\tHand made\t2026\t1\t3001,14=1\t3001=1\n", FILE_APPEND);
        touch($index, time() + 5);
        $this->assertStringContainsString('<span class="build-img build-img--none" aria-hidden="true"><svg', $render(['missing' => '0', 'min' => '0']));
        // while another process builds the index, the page says so
        unlink(dirname($index) . '/version.txt');
        $held = Lock::acquire($this->dir, 'build-index');
        $this->assertStringContainsString('The catalog is still being prepared for this.', $render([]));
        $held?->release();
        BuildIndex::ensure(new Catalog($this->dir));

        // the wanted lists behind the export links
        $parts = new PartsLibrary($library, new Catalog($this->dir));
        $this->assertSame([['part' => '3001', 'color' => '71', 'quantity' => 2]], BuildPage::wanted(['set' => '30699-1'], $parts, $library, new Catalog($this->dir)));
        $this->assertSame([['part' => '3001', 'color' => '14', 'quantity' => 1]], BuildPage::wanted(['moc' => 'tower'], $parts, $library, new Catalog($this->dir)));
        $this->assertSame([], BuildPage::wanted(['moc' => 'tower', 'color' => 'any'], $parts, $library, new Catalog($this->dir)), 'six of 3001 in any colour');
        $this->assertNull(BuildPage::wanted(['moc' => 'nope'], $parts, $library, new Catalog($this->dir)));
        $csv = PartsExport::respond($parts, new Catalog($this->dir), 'rebrickable', null, [['part' => '3001', 'color' => '71', 'quantity' => 2]]);
        $this->assertSame("Part,Color,Quantity\n3001,71,2\n", $csv->body);

        // a set's picture comes through part-image.php like the parts'
        $this->installCatalog(base: SimServer::url());
        $images = new PartImages($this->dir, new Catalog($this->dir), new HttpClient(5, 0), new Log("{$this->dir}/log"));
        $this->assertSame([200, 'image/png'], [($r = $images->respond(['set' => '6080-1']))->status, $r->contentType]);
        $this->assertSame(404, $images->respond(['set' => '10006-1'])->status, 'no picture in the catalog');
        $this->assertSame(400, $images->respond(['set' => '../x'])->status);
    }

    public function testRealBuildsOnlySortsAndSources(): void
    {
        $dir = $this->installCatalog();
        $catalog = new Catalog($this->dir);
        BuildIndex::ensure($catalog);
        // books, a key chain under gear, a supplementary pack below a town theme, a minifigure pack
        file_put_contents("$dir/index/themes.tsv", "497\tBooks\t\n501\tGear\t\n503\tKey Chain\t501\n610\tSupplemental\t1\n611\tBricks\t610\n", FILE_APPEND);
        $line = fn (string $num, string $name, string $year, int $pieces, string $theme, string $figs): string => "$num\t$name\t$year\t$pieces\t3001,14=1;3023,1=" . ($pieces - 1) . "\t3001=1;3023=" . ($pieces - 1) . "\t$theme\t$figs\n";
        $index = "$dir/" . BuildIndex::FILE;
        file_put_contents($index, $line('90001-1', 'A Book', '2020', 40, '497', '0') . $line('90002-1', 'Key Chain', '2021', 40, '503', '0')
            . $line('90003-1', 'Pack of Bricks', '2022', 40, '611', '0') . $line('90004-1', 'Figure Pack', '2023', 40, '1', '1')
            . $line('90005-1', 'Big Truck', '2019', 50, '1', '0') . $line('90006-1', 'Apple Cart', '2024', 30, '1', '0'), FILE_APPEND);
        touch($index, time() + 5);
        $b = new Buildable($this->dir, $catalog);
        $this->assertSame(['497' => true, '501' => true, '503' => true, '610' => true, '611' => true], $b->skippedThemes());
        $owned = ['3001,14' => 2, '3023,1' => 60];
        $sources = ['3001,14' => ['lego/1' => 1, 'lego/2' => 1], '3023,1' => ['lego/1' => 10, '@lot/cup' => 50]];
        $real = $b->find($owned, ['missing' => 0, 'all' => false, 'min' => 30, 'sources' => $sources]);
        $this->assertSame(['90005-1', '90006-1'], array_column($real['results'], 'set_num'), 'biggest first, the rest left out');
        $this->assertSame(4, $real['skipped']);
        // the lot with most of the plates first; ties by name
        $this->assertSame([['@lot/cup', 49], ['lego/1', 1]], $real['results'][0]['sources']);
        $this->assertSame([['@lot/cup', 29], ['lego/1', 1]], $real['results'][1]['sources']);
        $this->assertSame(['90006-1', '90005-1'], array_column($b->find($owned, ['missing' => 0, 'all' => false, 'min' => 30, 'sort' => 'year'])['results'], 'set_num'));
        $this->assertSame(['90005-1'], array_column($b->find($owned, ['missing' => 0, 'all' => false, 'min' => 50])['results'], 'set_num'));
        $all = $b->find($owned, ['missing' => 0, 'min' => 30, 'sort' => 'name']);
        $this->assertSame(['A Book', 'Apple Cart', 'Big Truck', 'Figure Pack', 'Key Chain', 'Pack of Bricks'], array_column($all['results'], 'name'));
        $this->assertSame(0, $all['skipped']);
        $size = $b->find($owned, ['missing' => 0, 'min' => 30, 'sort' => 'size']);
        $this->assertSame('90005-1', $size['results'][0]['set_num']);
        // in any colour, a part's owners add up over its colours
        $any = $b->find($owned + ['3001,4' => 1], ['missing' => 0, 'any' => true, 'all' => false, 'min' => 50, 'sources' => $sources + ['3001,4' => ['lego/3' => 1]]]);
        $this->assertSame([['@lot/cup', 49], ['lego/1', 1]], $any['results'][0]['sources']);
        $this->assertSame(['3001,14' => ['lego/1' => 2]], Buildable::owners([['part' => '3001', 'color' => '14', 'sets' => ['lego/1' => 2]], ['part' => '3002', 'color' => '1', 'sets' => []]]));
    }

    public function testSubstitutesAndTags(): void
    {
        $dir = $this->installCatalog();
        $catalog = new Catalog($this->dir);
        $map = $catalog->substitutes();
        ksort($map);
        // prints, moulds and alternates form groups under their first name; pairs do not
        $this->assertSame(['3062a' => '3062a', '3062b' => '3062a', '3626c' => '3626c', '3626cpr0001' => '3626c', '3794a' => '3794a', '3794b' => '3794a', '973c01' => '973c01', '973pr0001c01' => '973c01'], $map);
        $this->assertSame([], (new Catalog("{$this->dir}/none"))->substitutes(), 'a catalog from before #104');
        BuildIndex::ensure($catalog);
        file_put_contents("$dir/index/part_relationships.tsv", "P\t3001pr0001\t3001\nT\t3001pat1\t3001pr0001\n", FILE_APPEND);
        $index = "$dir/" . BuildIndex::FILE;
        file_put_contents($index, "90007-1\tPrinted\t2024\t2\t3001pr0001,14=2\t3001pr0001=2\t1\t0\n90008-1\tTwo of a group\t2024\t3\t3001,14=2;3001pat1,14=1\t3001=2;3001pat1=1\t1\t0\n", FILE_APPEND);
        touch($index, time() + 5);
        $catalog = new Catalog($this->dir);
        $b = new Buildable($this->dir, $catalog);
        $owned = ['3001,14' => 2];
        $plain = $b->find($owned, ['missing' => 1]);
        $this->assertNotContains('90007-1', array_column($plain['results'], 'set_num'));
        $subs = $b->find($owned, ['missing' => 1, 'subs' => true, 'sources' => ['3001,14' => ['lego/1' => 2]]])['results'];
        $found = array_column($subs, null, 'set_num');
        $this->assertSame([0, [['lego/1', 2]]], [$found['90007-1']['missing'], $found['90007-1']['sources']], 'a print stands in for the plain brick');
        // two parts of one group share the owned pieces: one is still missing, named as the set has it
        $this->assertSame([['part' => '3001', 'color' => '14', 'quantity' => 1]], $found['90008-1']['rows']);
        $this->assertNotContains('90008-1', array_column($b->find($owned, ['missing' => 0, 'subs' => true])['results'], 'set_num'));
        $any = array_column($b->find(['3001,4' => 2], ['missing' => 0, 'subs' => true, 'any' => true])['results'], 'set_num');
        $this->assertContains('90007-1', $any);
        $this->assertSame([], $b->missingFor('90007-1', $owned, false, '', true));
        $this->assertSame([['part' => '3001pr0001', 'color' => '14', 'quantity' => 2]], $b->missingFor('90007-1', $owned, false));
        $this->assertSame([], $b->missingFor('90007-1', ['3001,0' => 2], true, '', true));
        $moc = [['part' => '3001pat1', 'color' => '14', 'quantity' => 2, 'spare' => false, 'kind' => 'part']];
        $this->assertSame([], $b->missingOf($moc, $owned, false, PHP_INT_MAX, true));
        $this->assertSame([], $b->missingOf($moc, ['3001,1' => 2], true, PHP_INT_MAX, true));
        $this->assertNull($b->missingOf($moc, [], false, 1, true));

        // only the parts of the sets with a tag; the export keeps the tag and the substitutes
        foreach (['31099', '30640', '7696'] as $set) {
            $this->owned($set);
        }
        $this->file('tags/location.txt', "name: Location\nmandatory: no\nvalue: Attic\n");
        file_put_contents("{$this->dir}/sets/lego/7696/set.txt", "tag: location=Attic\n", FILE_APPEND);
        $library = new Library($this->dir);
        $render = fn (array $get): string => BuildPage::render(new PartsLibrary($library, $catalog), $library, $catalog, new I18n('en'), [Mode::COOKIE => 'advanced'], $get, '5', new Mode(''));
        $all = $render(['min' => '0', 'missing' => '20', 'owned' => '1', 'subs' => '1']);
        $tagged = $render(['min' => '0', 'missing' => '20', 'owned' => '1', 'subs' => '1', 'tag' => 'location=Attic']);
        $this->assertStringContainsString('<option value="location=Attic" selected>Location: Attic</option>', $tagged);
        $this->assertStringContainsString('<input type="checkbox" name="subs" value="1" checked>', $tagged);
        $this->assertStringContainsString('&amp;tag=location%3DAttic&amp;subs=1', $tagged);
        $this->assertNotSame(substr_count($all, 'build-card--complete'), substr_count($tagged, 'build-card--complete'), 'fewer parts, fewer complete sets');
        $this->assertStringNotContainsString('selected>Location: Attic', $render(['min' => '0', 'tag' => 'location=Nowhere']));
        $parts = new PartsLibrary($library, $catalog);
        $this->assertNotSame(BuildPage::wanted(['set' => '31099-1'], $parts, $library, $catalog), BuildPage::wanted(['set' => '31099-1', 'tag' => 'location=Attic'], $parts, $library, $catalog));
    }

    public function testScheduledBuildsTheIndexOfAnOlderCatalog(): void
    {
        $dir = $this->installCatalog();
        $env = ['STUDSTASH_DATA_DIR' => $this->dir];
        $updater = new CatalogUpdater($this->dir, new HttpClient(5, 0), 'http://127.0.0.1:9/none', new Log("{$this->dir}/test.log"));
        $updater->scheduled(Config::load($env), new Library($this->dir));
        $this->assertTrue(BuildIndex::current($dir));
        $this->assertStringContainsString('[catalog] build index: 10 sets', (string) file_get_contents("{$this->dir}/test.log"));
    }
}

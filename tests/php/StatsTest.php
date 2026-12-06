<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Api;
use Studstash\Catalog;
use Studstash\Config;
use Studstash\I18n;
use Studstash\Library;
use Studstash\Minifigures;
use Studstash\PartsInventory;
use Studstash\Stats;
use Studstash\StatsPage;
use Studstash\Tags;

final class StatsTest extends TestCase
{
    use CatalogFixture;

    private function stats(): Stats
    {
        return new Stats(new Library($this->dir), new Catalog($this->dir));
    }

    private function set(string $id, string $text): void
    {
        $this->file("sets/$id/set.txt", $text);
    }

    private function collection(): void
    {
        $this->installCatalog();
        $tags = new Tags(new Library($this->dir));
        $tags->addGroup('Location', false);
        $tags->addValue('location', 'Basement');
        $tags->addValue('location', 'Shelf');
        $tags->addGroup('Empty group', false);
        $this->set('lego/6080', "name: Old Castle\nyear: 1984\npieces: 679\ntheme: Castle > Knights\nquantity: 2\ntag: location=Basement\n");
        $inv = PartsInventory::fromCatalog(new Catalog($this->dir), '6080-1');
        PartsInventory::write("{$this->dir}/sets/lego/6080/parts.tsv", $inv['meta'], $inv['rows']);
        $this->set('lego/10001', "name: Sample <b>Plane</b>\nyear: 2019\npieces: 128\ntheme: Town\n");
        $this->set('lego/375', "name: Sold Castle\nyear: 1978\npieces: 767\nsold: 2026-01-01\n");
        $this->set('nanoblock/NBH-1', "name: Sample Bird\n");
    }

    public function testCountsEverythingThatIsInTheHouse(): void
    {
        $this->collection();
        $s = $this->stats()->compute();
        $this->assertSame([3, 4, 679 * 2 + 128, 1], [$s['sets'], $s['copies'], $s['pieces'], $s['sold']]);
        $figs = 0;
        foreach ((new Minifigures(new Library($this->dir), new Catalog($this->dir)))->all() as $fig) {
            $figs += $fig['quantity'] - $fig['lost'];
        }
        $this->assertGreaterThan(0, $figs);
        $this->assertSame($figs, $s['minifigs']);
        $this->assertSame([['label' => 'Castle', 'count' => 1], ['label' => 'Town', 'count' => 1]], $s['by_theme']);
        $this->assertSame([['label' => '1984', 'count' => 1], ['label' => '2019', 'count' => 1]], $s['by_year']);
        $this->assertFalse($s['decades']);
        $this->assertSame([['label' => 'LEGO', 'count' => 2], ['label' => 'Nanoblock', 'count' => 1]], $s['by_brand']);
        $this->assertSame(['theme' => 1, 'year' => 1, 'pieces' => 1], $s['unknown']);
        $this->assertSame([['slug' => 'location', 'name' => 'Location', 'values' => [
            ['label' => 'Basement', 'count' => 1], ['label' => 'Shelf', 'count' => 0], ['label' => '', 'count' => 2],
        ]]], $s['by_tag'], 'a group nobody uses is left out, sets without a value are counted too');
        $this->assertSame([['lego/6080', 1984], ['lego/10001', 2019]], array_map(fn (array $r): array => [$r['id'], $r['value']], $s['oldest']));
        $this->assertSame([['lego/6080', 679], ['lego/10001', 128]], array_map(fn (array $r): array => [$r['id'], $r['value']], $s['largest']));
    }

    public function testManyYearsAreShownByDecadeAndManyThemesAreFolded(): void
    {
        for ($i = 0; $i < 22; $i++) {
            $theme = $i < 13 ? "Theme $i" : 'Theme 0';
            $this->set('lego/' . (10000 + $i), 'name: S' . $i . "\nyear: " . (1970 + $i) . "\ntheme: $theme\n");
        }
        $s = $this->stats()->compute();
        $this->assertTrue($s['decades']);
        $this->assertSame([['1970s', 10], ['1980s', 10], ['1990s', 2]], array_map(fn (array $r): array => [$r['label'], $r['count']], $s['by_year']));
        $this->assertCount(Stats::TOP_THEMES + 1, $s['by_theme']);
        $this->assertSame('Theme 0', $s['by_theme'][0]['label']);
        $this->assertSame(10, $s['by_theme'][0]['count']);
        $this->assertSame(['', 3], [$s['by_theme'][Stats::TOP_THEMES]['label'], $s['by_theme'][Stats::TOP_THEMES]['count']], 'the rest in one row');
        $this->assertSame([], $s['by_tag']);
    }

    public function testEmptyCollection(): void
    {
        $s = $this->stats()->compute();
        $this->assertSame([0, 0, 0, 0], [$s['sets'], $s['pieces'], $s['minifigs'], count($s['by_brand'])]);
        $html = StatsPage::render($this->stats(), new I18n('en'), [], '7');
        $this->assertStringContainsString('id="stats-empty"', $html);
        $this->assertStringNotContainsString('id="stats-tiles"', $html);
    }

    public function testPage(): void
    {
        $this->collection();
        $html = StatsPage::render($this->stats(), new I18n('en'), [], '7');
        $this->assertStringContainsString('<title>Statistics · Studstash</title>', $html);
        $this->assertStringContainsString('<dd data-stat="sets">3</dd>', $html);
        $this->assertStringContainsString("<dd data-stat=\"pieces\">1\u{202F}486</dd>", $html);
        $this->assertStringContainsString('aria-label="Castle: 1 sets"', $html);
        $this->assertStringContainsString('<rect x="0" y="1" width="100" height="10"', $html);
        $this->assertStringContainsString('aria-label="Shelf: 0 sets"', $html);
        $this->assertStringContainsString('aria-label="No value: 2 sets"', $html);
        $this->assertStringContainsString('Sets per Location', $html);
        $this->assertStringNotContainsString('Empty group', $html);
        $this->assertStringContainsString('1 sold sets are not counted.', $html);
        $this->assertStringContainsString('1 sets have no theme yet.', $html);
        $this->assertStringContainsString('1 sets have no piece count', $html);
        $this->assertStringContainsString('Sample &lt;b&gt;Plane&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Plane', $html);
        $this->assertStringContainsString('href="stats.php"', $html, 'footer link');
        $this->assertStringContainsString('<link rel="stylesheet" href="css/stats.css?v=7">', $html);
        $this->assertStringNotContainsString('<script src="js/stats', $html, 'no script needed');
        $de = StatsPage::render($this->stats(), new I18n('de'), [], '7');
        $this->assertStringContainsString('Sets pro Thema', $de);
    }

    public function testPageWithoutKnownThemesAndYearsAndWithDecades(): void
    {
        $this->set('lego/10001', "name: Plain\n");
        $html = StatsPage::render($this->stats(), new I18n('en'), [], '7');
        $this->assertSame(2, substr_count($html, 'Not known yet for any set.'));
        $this->assertStringNotContainsString('class="chart"><caption class="visually-hidden">Sets per theme', $html);
        for ($i = 0; $i < 22; $i++) {
            $this->set('lego/' . (20000 + $i), 'name: S' . $i . "\nyear: " . (1970 + $i) . "\ntheme: T\n");
        }
        $this->assertStringContainsString('Sets per decade', StatsPage::render($this->stats(), new I18n('en'), [], '7'));
    }

    public function testApiAction(): void
    {
        $this->collection();
        $api = Api::fromConfig(Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_LOG_FILE' => "{$this->dir}/x.log"]), new I18n('en'));
        $r = $api->handle('GET', 'stats', [], []);
        $this->assertSame([200, 3, true], [$r->status, $r->data()['sets'], $r->data()['ok']]);
    }
}

<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Bins;
use Studstash\BinsPage;
use Studstash\Catalog;
use Studstash\I18n;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\PartsApi;
use Studstash\PartsInventory;
use Studstash\PartsLibrary;
use Studstash\SetPage;
use Studstash\SortingSuggestion;

final class BinsTest extends TestCase
{
    use CatalogFixture;

    private const OK = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];

    private function owned(string $set): void
    {
        $this->file("sets/lego/$set/set.txt", "name: Set $set\n");
        $inv = PartsInventory::fromCatalog(new Catalog($this->dir), "$set-1");
        PartsInventory::write("{$this->dir}/sets/lego/$set/parts.tsv", $inv['meta'], $inv['rows']);
    }

    public function testBinsAsTextFiles(): void
    {
        $bins = new Bins($this->dir);
        $this->assertSame([], $bins->all());
        $this->assertSame('The bin needs a name', $bins->create(' ')['error']);
        $this->assertSame('red', $bins->create('Red', 'Shelf 2', "small\tparts")['slug']);
        $this->assertSame('red-2', $bins->create('Red')['slug']);
        $this->assertTrue($bins->addRule('red', ['color' => '4'])['ok']);
        $this->assertTrue($bins->addRule('red', ['part' => '3001', 'color' => '4'])['ok']);
        $this->assertTrue($bins->addRule('red', ['category' => '11', 'color' => '4'])['ok']);
        $this->assertTrue($bins->addRule('red', ['category' => '14'])['ok']);
        $this->assertTrue($bins->addRule('red', ['other' => '1'])['ok']);
        $this->assertSame('The bin already has this', $bins->addRule('red', ['color' => '4'])['error']);
        $this->assertSame('Choose a part, a category or a colour', $bins->addRule('red', [])['error']);
        $this->assertSame('Invalid part, category or colour', $bins->addRule('red', ['category' => 'bricks'])['error']);
        $this->assertSame('Invalid part, category or colour', $bins->addRule('red', ['part' => '../x'])['error']);
        $this->assertSame('No such bin', $bins->addRule('../red', ['color' => '4'])['error']);
        $today = gmdate('Y-m-d');
        $this->assertSame("name: Red\nlocation: Shelf 2\nnote: small parts\nadded: $today\ncolor: 4\npart: 3001 4\ncategory: 11 4\ncategory: 14\nother: yes\n", file_get_contents("{$this->dir}/bins/red.txt"));
        $this->assertSame(
            [['type' => 'part', 'value' => '3001 4'], ['type' => 'category', 'value' => '11 4'], ['type' => 'category', 'value' => '14'], ['type' => 'color', 'value' => '4'], ['type' => 'other', 'value' => 'yes']],
            $bins->all()['red']['rules'],
        );
        $this->assertTrue($bins->removeRule('red', 'category', '14')['ok']);
        $this->assertSame('The bin has no such line', $bins->removeRule('red', 'category', '14')['error']);
        $this->assertSame('The bin has no such line', $bins->removeRule('red', 'name', 'Red')['error']);
        $this->assertTrue($bins->update('red', 'Red parts', 'Shelf 3', '')['ok']);
        $this->assertSame('The bin needs a name', $bins->update('red', '', '', '')['error']);
        $this->assertSame(['Red', 'Red parts'], array_column($bins->all(), 'name'));
        $this->assertSame('Shelf 3', $bins->all()['red']['location']);
        // lines a person wrote by hand that make no sense are skipped; a bin without name uses its file name
        $this->file('bins/hand.txt', "part: ../x\ncolor: red\nother: no\ncategory: 11\n");
        $this->file('bins/.hidden.txt', "name: x\n");
        $this->assertSame([['type' => 'category', 'value' => '11']], $bins->all()['hand']['rules']);
        $this->assertSame('hand', $bins->all()['hand']['name']);
        $this->assertTrue($bins->delete('red-2')['ok']);
        $this->assertSame('No such bin', $bins->delete('red-2')['error']);
        if (!self::isRoot()) {
            chmod("{$this->dir}/bins", 0555);
            $this->assertSame('Could not write the bin', $bins->create('Blue')['error']);
            $this->assertSame('Could not write the bin', $bins->update('red', 'Red', '', '')['error']);
            $this->assertSame('Could not delete the bin', $bins->delete('red')['error']);
            chmod("{$this->dir}/bins", 0777);
            chmod($this->dir, 0555);
            $this->assertSame('Could not create bins/', (new Bins("{$this->dir}/sub"))->create('Blue')['error']);
            chmod($this->dir, 0777);
        }
    }

    public function testTheClosestRuleWins(): void
    {
        $bins = new Bins($this->dir);
        foreach ([['A', ['color' => '4']], ['B', ['category' => '11']], ['C', ['part' => '3001']], ['D', ['part' => '3001', 'color' => '4']], ['E', ['category' => '11', 'color' => '1']], ['F', ['other' => '1']], ['G', ['color' => '4']]] as [$name, $rule]) {
            $bins->addRule((string) $bins->create($name)['slug'], $rule);
        }
        $binOf = $bins->resolver();
        $this->assertSame(['d', 'c', 'e', 'b', 'a', 'f'], [
            $binOf('3001', '4', '11'), $binOf('3001', '1', '11'), $binOf('3003', '1', '11'),
            $binOf('3003', '4', '11'), $binOf('3023', '4', '14'), $binOf('3023', '0', '14'),
        ], 'part+colour, part, category+colour, category, colour (the first bin by name), the rest');
        $this->assertNull((new Bins("{$this->dir}/none"))->resolver()('3001', '4', '11'));
    }

    public function testSuggestionsBySize(): void
    {
        $row = fn (string $cat, string $color, int $q, string $part = 'p'): array => ['part' => "$part$cat$color", 'color' => $color, 'quantity' => $q, 'cat_id' => $cat];
        $cats = ['11' => 'Bricks', '14' => 'Plates', '53' => 'Technic Pins'];
        $colors = ['4' => ['name' => 'Red'], '1' => ['name' => 'Blue'], '0' => ['name' => 'Black'], '15' => ['name' => 'White']];

        $small = SortingSuggestion::suggest([$row('11', '4', 50), $row('11', '1', 30), $row('14', '0', 10), $row('14', '15', 5), $row('53', '14', 5)], $cats, $colors, 'Rest');
        $this->assertSame(['color', 100, 5], [$small['scheme'], $small['pieces'], $small['parts']]);
        $this->assertSame([['Red', 50], ['Blue', 30], ['Rest', 20]], array_map(fn (array $b): array => [$b['name'], $b['pieces']], $small['bins']));
        $this->assertSame([['type' => 'other', 'value' => 'yes']], $small['bins'][2]['rules']);

        $medium = SortingSuggestion::suggest([$row('11', '4', 1200), $row('14', '0', 500), $row('99', '0', 300)], $cats, $colors);
        $this->assertSame('category', $medium['scheme']);
        $this->assertSame([['Bricks', 1200], ['Plates', 500], ['Category 99', 300]], array_map(fn (array $b): array => [$b['name'], $b['pieces']], $medium['bins']));

        $large = SortingSuggestion::suggest([$row('11', '4', 9000), $row('11', '1', 4000), $row('11', '0', 100), $row('14', '15', 2000), $row('53', '0', 50)], $cats, $colors);
        $this->assertSame('category_color', $large['scheme']);
        $this->assertSame(
            [['Bricks, Red', 9000, '11 4'], ['Bricks, Blue', 4000, '11 1'], ['Bricks', 100, '11'], ['Plates, White', 2000, '14 15'], ['Technic Pins', 50, '53']],
            array_map(fn (array $b): array => [$b['name'], $b['pieces'], $b['rules'][0]['value']], $large['bins']),
        );

        $none = SortingSuggestion::suggest([], $cats, $colors);
        $this->assertSame([['name' => 'Everything else', 'pieces' => 0, 'rules' => [['type' => 'other', 'value' => 'yes']]]], $none['bins']);
        $this->assertSame('Colour 9', SortingSuggestion::suggest([$row('11', '9', 1)], [], [])['bins'][0]['name']);
    }

    public function testApplyTheSuggestionAndTheSimpleMode(): void
    {
        $this->installCatalog();
        $this->owned('6080');
        $api = new PartsApi(new Library($this->dir), new Catalog($this->dir), new Log("{$this->dir}/log"), null, new Mode(''));
        $advanced = [Mode::COOKIE => 'advanced'];
        // 6080 has under 1,500 pieces: by colour
        $this->assertSame(['ok' => true], $api->handle('POST', 'bins_apply', [], ['other_name' => 'Rest'], self::OK, [], $advanced)->data());
        $names = array_column((new Bins($this->dir))->all(), 'name');
        $this->assertSame(['Black', 'Red', 'Rest'], $names);
        // a second time creates nothing twice, and keeps what the user changed
        (new Bins($this->dir))->update('red', 'Red', 'Shelf 1', '');
        $this->assertSame(['ok' => true], $api->handle('POST', 'bins_apply', [], [], self::OK, [], $advanced)->data());
        $this->assertSame(['Black', 'Everything else', 'Red', 'Rest'], array_column((new Bins($this->dir))->all(), 'name'));
        $this->assertSame('Shelf 1', (new Bins($this->dir))->all()['red']['location']);
        $this->assertSame(['ok' => true, 'slug' => 'blue'], $api->handle('POST', 'bin_create', [], ['name' => 'Blue', 'location' => 'Box 3'], self::OK, [], $advanced)->data());
        $this->assertSame(['ok' => true], $api->handle('POST', 'bin_rule_add', [], ['bin' => 'blue', 'color' => '1'], self::OK, [], $advanced)->data());
        $this->assertSame(['ok' => true], $api->handle('POST', 'bin_rule_remove', [], ['bin' => 'blue', 'type' => 'color', 'value' => '1'], self::OK, [], $advanced)->data());
        $this->assertSame(['ok' => true], $api->handle('POST', 'bin_update', [], ['bin' => 'blue', 'name' => 'Blue things'], self::OK, [], $advanced)->data());
        $this->assertSame(['ok' => true], $api->handle('POST', 'bin_delete', [], ['bin' => 'blue'], self::OK, [], $advanced)->data());
        $this->assertStringContainsString('[parts] bin_delete blue', (string) file_get_contents("{$this->dir}/log"));
        // simple mode: refused on the server
        foreach (['bins_apply', 'bin_create', 'bin_delete', 'bin_rule_add'] as $action) {
            $r = $api->handle('POST', $action, [], ['bin' => 'red', 'name' => 'x', 'color' => '4'], self::OK);
            $this->assertSame([403, 'simple_mode'], [$r->status, $r->data()['kind']], $action);
        }
        $this->assertFileExists("{$this->dir}/bins/red.txt");
        // a bin that cannot be written stops the scheme
        if (!self::isRoot()) {
            unlink("{$this->dir}/bins/black.txt");
            chmod("{$this->dir}/bins", 0555);
            $r = $api->handle('POST', 'bins_apply', [], [], self::OK, [], $advanced);
            chmod("{$this->dir}/bins", 0777);
            $this->assertSame([400, 'Could not write the bin'], [$r->status, $r->data()['error']]);
        }
    }

    public function testPagesShowTheBins(): void
    {
        $html = BinsPage::render(new PartsLibrary(new Library($this->dir), new Catalog($this->dir)), new Catalog($this->dir), new I18n('en'), [], '5', $this->dir, new Mode(''));
        $this->assertStringContainsString('Parts lists come from the local catalog.', $html);

        $this->installCatalog();
        $this->owned('6080');
        $bins = new Bins($this->dir);
        $bins->addRule((string) $bins->create('Red', 'Shelf 2')['slug'], ['color' => '4']);
        $bins->addRule((string) $bins->create('Small bricks')['slug'], ['part' => '3062b', 'color' => '47']);
        $render = fn (array $cookie, string $locale = 'en'): string => BinsPage::render(new PartsLibrary(new Library($this->dir), new Catalog($this->dir)), new Catalog($this->dir), new I18n($locale), $cookie, '5', $this->dir, new Mode(''));
        $html = $render([Mode::COOKIE => 'advanced']);
        $this->assertStringContainsString('<a href="bins.php" aria-current="page">Bins</a>', $html);
        $this->assertStringContainsString('data-search="3001 brick 2 x 4 red"', $html);
        $this->assertStringContainsString('<div class="part-bin">Bin: Red · Shelf 2</div>', $html);
        $this->assertStringContainsString('<div class="part-bin">No bin yet</div>', $html);
        $this->assertStringContainsString('pieces in 8 different parts: a small collection. Sort by colour into 3 bins', $html);
        $this->assertStringContainsString('<span class="bin-rules"></span>', $html, "a rule that only repeats the bin name is left out (#129)");
        $this->assertStringContainsString('<span>3062b Brick Round 1 x 1, Trans-Clear</span>', $html);
        $this->assertStringContainsString('<meter class="bin-fill" min="0" max="', $html);
        $this->assertStringContainsString('Add the bins I do not have yet', $html);
        $this->assertStringContainsString('Shelf 2 · 10 pieces', $html);
        $this->assertStringContainsString('data-action="bin_rule_remove" data-bin="red" data-type="color" data-value="4"', $html);
        $this->assertStringContainsString('<script src="js/bins.js?v=5"></script>', $html);
        $simple = $render([], 'de');
        $this->assertStringContainsString('Kiste: Red · Shelf 2', $simple);
        foreach (['bins_apply', 'bin_create', 'bin_rule_add', 'bin_rule_remove', 'bin_update', 'bin_delete'] as $action) {
            $this->assertStringNotContainsString("data-action=\"$action\"", $simple, $action);
        }
        $this->assertStringContainsString('Deine Kisten', $simple);

        // the set page shows the bin of each part
        [, $set] = SetPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('en'), [Mode::COOKIE => 'advanced'], '5', 'lego/6080');
        $this->assertStringContainsString('<div class="part-bin">Bin: Red · Shelf 2</div>', $set);
        $this->assertSame(2, substr_count($set, 'class="part-bin"'), 'the red brick and the round brick');
        $bins->delete('red');
        $bins->delete('small-bricks');
        [, $set] = SetPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('en'), [Mode::COOKIE => 'advanced'], '5', 'lego/6080');
        $this->assertStringNotContainsString('class="part-bin"', $set);
    }
}

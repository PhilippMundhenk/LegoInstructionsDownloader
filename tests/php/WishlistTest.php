<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Backup;
use Studstash\Config;
use Studstash\I18n;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\Queue;
use Studstash\QueueWorker;
use Studstash\RebrickableSets;
use Studstash\SetId;
use Studstash\Wishlist;
use Studstash\WishlistApi;
use Studstash\WishlistPage;

final class WishlistTest extends TestCase
{
    use CatalogFixture;

    private const OK = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];
    private const ADMIN = [Mode::COOKIE => 'advanced'];
    private int $woken = 0;
    private bool $wakeWorks = true;

    private function wishlist(): Wishlist
    {
        return new Wishlist($this->dir, new Log("{$this->dir}/studstash.log"));
    }

    private function api(): WishlistApi
    {
        $this->installCatalog();
        $log = new Log("{$this->dir}/studstash.log");
        return new WishlistApi($this->wishlist(), new Library($this->dir), new RebrickableSets("{$this->dir}/catalog/rebrickable/sets.csv"), new Queue($this->dir, $log), $log, new Mode(''), function (): bool {
            $this->woken++;
            return $this->wakeWorks;
        });
    }

    private function call(WishlistApi $api, string $action, array $post = [], array $cookie = self::ADMIN, array $server = self::OK, string $method = 'POST'): array
    {
        $r = $api->handle($method, $action, $post, $server, $cookie);
        return [$r->status, $r->data()];
    }

    public function testStoredAsATextFile(): void
    {
        $w = $this->wishlist();
        $this->assertSame([], $w->read());
        $a = $w->add(SetId::parse('6080-1') ?? $this->fail(), "Old\tCastle\n", 'for Sam');
        $this->assertSame([true, false], [$a['ok'], $a['duplicate']]);
        $this->assertTrue($w->add(SetId::parse('6080-1') ?? $this->fail(), 'x', 'y')['duplicate']);
        $w->add(SetId::parse('10001') ?? $this->fail(), '', '');
        $text = (string) file_get_contents("{$this->dir}/wishlist.tsv");
        $this->assertSame("id\tadded\tname\tnote\nlego/6080-1\t" . gmdate('Y-m-d') . "\tOld Castle\tfor Sam\nlego/10001\t" . gmdate('Y-m-d') . "\t\t\n", $text);
        $this->assertSame(['lego/6080-1', 'lego/10001'], array_column($w->read(), 'id'));
        $this->assertFalse($w->add(SetId::parse('nanoblock/NBH-1') ?? $this->fail(), 'Bird', '')['ok']);
        $this->assertTrue($w->remove('lego/6080-1'));
        $this->assertFalse($w->remove('lego/6080-1'));
        $this->assertSame(['lego/10001'], array_column($w->read(), 'id'));
        $this->file('wishlist.tsv', "id\tadded\tname\tnote\nnot-an-id\t2026-01-01\tx\ty\nlego/10002\t2026-01-01\n");
        $this->assertSame([['id' => 'lego/10002', 'added' => '2026-01-01', 'name' => '', 'note' => '']], $w->read());
    }

    public function testAddFailsWhenTheFileCannotBeWritten(): void
    {
        $this->file('wishlist.tsv/in-the-way', 'a folder where the file should be');
        $r = $this->wishlist()->add(SetId::parse('10001') ?? $this->fail(), '', '');
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('Could not write the wishlist', (string) $r['error']);
    }

    public function testItemsKnowWhatTheCatalogAndTheQueueSay(): void
    {
        $this->installCatalog();
        $w = $this->wishlist();
        $queue = new Queue($this->dir);
        foreach (['6080-1', '10001', '10002', '10006', '375-1'] as $n) {
            $w->add(SetId::parse($n) ?? $this->fail(), $n === '10001' ? 'My plane' : '', '');
        }
        $this->file('sets/lego/10002/set.txt', "name: Tiny Car\n");
        $queue->enqueue('lego/10006', 'wishlist');
        $failed = (string) $queue->enqueue('lego/375-1', 'wishlist')['id'];
        $queue->finish($failed, false, '', 'no source knows this set', false);
        $items = $w->items(new Library($this->dir), new RebrickableSets("{$this->dir}/catalog/rebrickable/sets.csv"), $queue);
        $by = array_column($items, null, 'id');
        $this->assertSame(['Old Castle', 1984, 679, 'wanted'], [$by['lego/6080-1']['name'], $by['lego/6080-1']['year'], $by['lego/6080-1']['pieces'], $by['lego/6080-1']['state']]);
        $this->assertSame(['My plane', 'wanted'], [$by['lego/10001']['name'], $by['lego/10001']['state']]);
        $this->assertSame('owned', $by['lego/10002']['state']);
        $this->assertSame('downloading', $by['lego/10006']['state']);
        $this->assertSame(['failed', 'no source knows this set'], [$by['lego/375-1']['state'], $by['lego/375-1']['error']]);
    }

    public function testAddingIsOpenToEveryone(): void
    {
        $api = $this->api();
        $this->assertSame([200, true], [$this->call($api, 'add', ['set_id' => '10001', 'name' => 'Plane'], [])[0], true]);
        [$status, $data] = $this->call($api, 'add', ['set_id' => 'lego/10001'], []);
        $this->assertSame([200, true], [$status, $data['duplicate']]);
        [, $list] = $this->call($api, 'list', [], [], self::OK, 'GET');
        $this->assertSame(['lego/10001'], array_column($list['items'], 'id'));
        $this->assertSame('Plane', $list['items'][0]['name']);
    }

    public function testAddRefusals(): void
    {
        $api = $this->api();
        $this->file('sets/lego/10002/set.txt', "name: Tiny Car\n");
        $this->file('sets/lego/7696/set.txt', "name: Station\n");
        $this->assertSame([400, 'invalid'], [$this->call($api, 'add', ['set_id' => '../x'])[0], $this->call($api, 'add', ['set_id' => '../x'])[1]['kind']]);
        $this->assertSame('No set ID given', $this->call($api, 'add', [])[1]['error']);
        $this->assertSame('brand', $this->call($api, 'add', ['set_id' => 'nanoblock/NBH-1'])[1]['kind']);
        foreach (['10002', '10002-1', '7696-1'] as $owned) {
            $this->assertSame([409, 'owned'], [$this->call($api, 'add', ['set_id' => $owned])[0], $this->call($api, 'add', ['set_id' => $owned])[1]['kind']], $owned);
        }
        [$status, $data] = $this->call($api, 'add', ['set_id' => '375']);
        $this->assertSame([409, 'needs_choice', 2], [$status, $data['kind'], count($data['choices'])]);
        $this->assertStringContainsString('375-2 Castle, Yellow', $data['error']);
        $this->assertSame(200, $this->call($api, 'add', ['set_id' => '375-2'])[0]);
        $this->assertSame(['lego/375-2'], array_column($this->wishlist()->read(), 'id'));
        $this->file('wishlist.tsv', '');
        @unlink("{$this->dir}/wishlist.tsv");
        $this->file('wishlist.tsv/x', 'blocks the file');
        $this->assertSame([500, 'failed'], [$this->call($api, 'add', ['set_id' => '10001'])[0], $this->call($api, 'add', ['set_id' => '10001'])[1]['kind']]);
    }

    public function testRemovingAndGotItAreAdvancedMode(): void
    {
        $api = $this->api();
        $this->call($api, 'add', ['set_id' => '10001']);
        foreach (['remove', 'got'] as $action) {
            [$status, $data] = $this->call($api, $action, ['set_id' => '10001'], []);
            $this->assertSame([403, 'simple_mode'], [$status, $data['kind']], $action);
        }
        $this->assertSame(['lego/10001'], array_column($this->wishlist()->read(), 'id'));
        $this->assertSame([200, ['ok' => true, 'removed' => true]], $this->call($api, 'remove', ['set_id' => '10001']));
        $this->assertSame(['ok' => true, 'removed' => false], $this->call($api, 'remove', ['set_id' => '10001'])[1]);
    }

    public function testGotItQueuesTheDownload(): void
    {
        $api = $this->api();
        $this->call($api, 'add', ['set_id' => '10001']);
        [$status, $data] = $this->call($api, 'got', ['set_id' => '10001']);
        $this->assertSame([200, true, 1], [$status, $data['queued'], $this->woken]);
        $jobs = (new Queue($this->dir))->all();
        $this->assertSame([['lego/10001', 'wishlist']], array_map(fn (array $j): array => [$j['set'], $j['origin']], $jobs));
        $this->assertSame(['lego/10001'], array_column($this->wishlist()->read(), 'id'), 'it stays until the set has arrived');
        $this->call($api, 'got', ['set_id' => '10001']);
        $this->assertSame(1, $this->woken, 'a job that waits already needs no new worker');
        $this->assertSame(404, $this->call($api, 'got', ['set_id' => '10002'])[0]);
    }

    public function testGotItForASetThatIsOwnedAlreadyJustTakesItOff(): void
    {
        $api = $this->api();
        $this->call($api, 'add', ['set_id' => '10002']);
        $this->file('sets/lego/10002/set.txt', "name: Tiny Car\n");
        $this->assertSame([200, true], [$this->call($api, 'got', ['set_id' => '10002'])[0], $this->call($api, 'got', ['set_id' => '10002'])[0] === 404]);
        $this->assertSame([], $this->wishlist()->read());
        $this->assertSame([], (new Queue($this->dir))->all());
    }

    public function testWorkerThatCannotBeStartedAndQueueThatCannotBeWritten(): void
    {
        $api = $this->api();
        $this->call($api, 'add', ['set_id' => '10001']);
        $this->wakeWorks = false;
        $this->assertSame(200, $this->call($api, 'got', ['set_id' => '10001'])[0]);
        $this->assertStringContainsString('the queue worker could not be started', (string) file_get_contents("{$this->dir}/studstash.log"));
    }

    public function testGotItWithAQueueThatCannotBeWritten(): void
    {
        $api = $this->api();
        $this->call($api, 'add', ['set_id' => '10001']);
        $this->file('queue', 'a file in the way');
        $this->assertSame(500, $this->call($api, 'got', ['set_id' => '10001'])[0]);
    }

    public function testGuards(): void
    {
        $api = $this->api();
        $this->assertSame(404, $this->call($api, 'nope')[0]);
        $this->assertSame(405, $this->call($api, 'add', ['set_id' => '10001'], self::ADMIN, self::OK, 'GET')[0]);
        $this->assertSame(403, $this->call($api, 'add', ['set_id' => '10001'], self::ADMIN, ['HTTP_HOST' => 'x'])[0]);
        $this->assertSame(403, $this->call($api, 'add', ['set_id' => '10001'], self::ADMIN, self::OK + ['HTTP_ORIGIN' => 'https://evil.example'])[0]);
        $this->assertSame([], $this->wishlist()->read());
    }

    public function testTheWorkerTakesAnArrivedSetOffTheList(): void
    {
        $config = Config::load([
            'STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_LOG_FILE' => "{$this->dir}/studstash.log", 'STUDSTASH_LEGO_BASE_URL' => SimServer::url(),
            'STUDSTASH_SOURCES_ARCHIVE_ORG' => '0', 'STUDSTASH_HTTP_TIMEOUT' => '5', 'STUDSTASH_HTTP_DELAY_MS' => '0',
        ]);
        $w = $this->wishlist();
        $w->add(SetId::parse('10002') ?? $this->fail(), 'Tiny car', '');
        $w->add(SetId::parse('10001') ?? $this->fail(), '', '');
        (new Queue($this->dir))->enqueue('lego/10002', 'wishlist');
        $r = QueueWorker::fromConfig($config, new Log("{$this->dir}/studstash.log"))->run();
        $this->assertSame(1, $r['done']);
        $this->assertFileExists("{$this->dir}/sets/lego/10002/6000011.pdf");
        $this->assertSame(['lego/10001'], array_column($w->read(), 'id'));
    }

    public function testBackupsIncludeTheWishlist(): void
    {
        $this->wishlist()->add(SetId::parse('10001') ?? $this->fail(), '', '');
        $this->assertNotNull(Backup::validate('wishlist.tsv'));
        $this->assertContains('wishlist.tsv', array_column((new Backup($this->dir, new Log("{$this->dir}/b.log")))->files(false), 'name'));
    }

    private function render(array $cookie, string $locale = 'en', bool $share = false): string
    {
        $this->installCatalog();
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir]);
        $log = new Log("{$this->dir}/studstash.log");
        $args = [$this->wishlist(), new Library($this->dir), new RebrickableSets("{$this->dir}/catalog/rebrickable/sets.csv"), new Queue($this->dir, $log), new I18n($locale), $cookie, '7'];
        return $share ? WishlistPage::renderShare(...$args) : WishlistPage::render(...$args, mode: Mode::fromConfig($config));
    }

    public function testPage(): void
    {
        $html = $this->render([]);
        $this->assertStringContainsString('<title>Wishlist · Studstash</title>', $html);
        $this->assertStringContainsString('id="wish-empty"', $html);
        $this->assertStringContainsString('id="wish-form"', $html, 'adding is open to everybody');
        $w = $this->wishlist();
        $w->add(SetId::parse('6080-1') ?? $this->fail(), '<b>Castle</b>', '<i>for Sam</i>');
        $w->add(SetId::parse('10006') ?? $this->fail(), '', '');
        (new Queue($this->dir))->enqueue('lego/10006', 'wishlist');
        $simple = $this->render([]);
        $this->assertStringContainsString('data-id="lego/6080-1" data-state="wanted"', $simple);
        $this->assertStringContainsString('&lt;b&gt;Castle&lt;/b&gt;', $simple);
        $this->assertStringContainsString('&lt;i&gt;for Sam&lt;/i&gt;', $simple);
        $this->assertStringNotContainsString('<b>Castle', $simple);
        $this->assertStringContainsString('1984 · 679 pieces', $simple);
        $this->assertStringContainsString('data-busy="1"', $simple, 'a running download makes the page look again');
        $this->assertStringNotContainsString('id="wish-simple"', $simple);
        $this->assertStringNotContainsString('wish-got', $simple, 'no buttons that change the collection in simple mode');
        $this->assertStringNotContainsString('wish-remove', $simple);
        $this->assertStringContainsString('href="wishlist-share.php"', $simple);
        $this->assertStringContainsString('<script src="js/wishlist.js?v=7"></script>', $simple);
        $advanced = $this->render(self::ADMIN);
        $this->assertSame(1, substr_count($advanced, 'class="btn btn-primary wish-got"'), 'not for the one that is downloading');
        $this->assertSame(2, substr_count($advanced, 'class="btn wish-remove"'));
        $this->assertStringContainsString('being downloaded', $advanced);
        $this->assertStringContainsString('Wunschliste', $this->render([], 'de'));
    }

    public function testFailedStateShowsItsError(): void
    {
        $this->wishlist()->add(SetId::parse('10001') ?? $this->fail(), '', '');
        $queue = new Queue($this->dir);
        $queue->finish((string) $queue->enqueue('lego/10001', 'wishlist')['id'], false, '', '<b>no source</b>', false);
        $html = $this->render(self::ADMIN);
        $this->assertStringContainsString('download failed: &lt;b&gt;no source&lt;/b&gt;', $html);
        $this->assertStringContainsString('wish-got', $html, 'it can be tried again');
    }

    public function testSharePageIsReadOnlyAndLeavesOutOwnedSets(): void
    {
        $w = $this->wishlist();
        $w->add(SetId::parse('6080-1') ?? $this->fail(), '', '<i>for Sam</i>');
        $w->add(SetId::parse('10002') ?? $this->fail(), '', '');
        $this->file('sets/lego/10002/set.txt', "name: Tiny Car\n");
        $html = $this->render(self::ADMIN, 'en', true);
        $this->assertStringContainsString('<h1 class="wish-title">Wishlist</h1>', $html);
        $this->assertStringContainsString('<strong>6080-1</strong> Old Castle <span class="wish-facts">(1984)</span>', $html);
        $this->assertStringContainsString('&lt;i&gt;for Sam&lt;/i&gt;', $html);
        $this->assertStringNotContainsString('10002', $html, 'it arrived');
        $this->assertStringNotContainsString('<button', $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('class="topbar"', $html);
        $this->assertStringNotContainsString('js/wishlist.js', $html);
        $this->assertStringContainsString('Studstash is an independent open-source project', $html);
        $this->assertStringContainsString('Sets wanted, as of ' . gmdate('Y-m-d'), $html);
        $w->remove('lego/6080-1');
        $this->assertStringContainsString('id="wish-empty"', $this->render([], 'en', true));
    }

    public function testScriptKeysAreTranslated(): void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/public/js/wishlist.js');
        preg_match_all("/tr\\('([a-z_.]+)'/", $script, $m);
        foreach (array_unique($m[1]) as $key) {
            $this->assertContains($key, WishlistPage::JS_KEYS, "$key used in wishlist.js");
        }
        $i18n = new I18n('en');
        foreach (WishlistPage::JS_KEYS as $key) {
            $this->assertNotSame($key, $i18n->t($key));
        }
    }
}

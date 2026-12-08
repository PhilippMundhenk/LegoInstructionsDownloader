<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Backup;
use Studstash\BuildIndex;
use Studstash\BuildPage;
use Studstash\Catalog;
use Studstash\Config;
use Studstash\I18n;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\PartsInventory;
use Studstash\PartsLibrary;
use Studstash\Queue;
use Studstash\QueueWorker;
use Studstash\RebrickableApi;
use Studstash\RebrickableMocs;
use Studstash\SettingsApi;
use Studstash\SettingsPage;
use Studstash\SourceSim\RebrickableApiSim;

/** MOCs from Rebrickable with the user's own API key (#144), against the simulated API. */
final class RebrickableMocsTest extends TestCase
{
    use CatalogFixture;

    private const OK = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];
    private const SETS = ['31099-1', '30640-1', '7696-1', '99999-1'];

    /** @var list<float> */
    private array $slept = [];

    protected function setUp(): void
    {
        parent::setUp();
        @unlink((new RebrickableApiSim())->marker());
    }

    private function api(string $key = RebrickableApiSim::KEY, int $maxWait = RebrickableApi::MAX_WAIT, string $base = ''): RebrickableApi
    {
        return new RebrickableApi($base !== '' ? $base : SimServer::url(), $key, 0, 5, function (float $s): void {
            $this->slept[] = $s;
        }, $maxWait);
    }

    private function mocs(?RebrickableApi $api = null, string $keyHash = 'k1'): RebrickableMocs
    {
        return new RebrickableMocs($this->dir, $api ?? $this->api(), new Log("{$this->dir}/log"), $keyHash);
    }

    private function owned(string $set): void
    {
        $this->file("sets/lego/$set/set.txt", "name: Set $set\n");
        $inv = PartsInventory::fromCatalog(new Catalog($this->dir), "$set-1");
        PartsInventory::write("{$this->dir}/sets/lego/$set/parts.tsv", $inv['meta'], $inv['rows']);
    }

    public function testTheApi(): void
    {
        $api = $this->api();
        $alt = $api->alternates('30640-1');
        $this->assertSame('ok', $alt['status']);
        $this->assertSame(['MOC-1003', 'MOC-1004'], array_column($alt['rows'], 'moc'), 'both pages');
        $this->assertSame(['moc' => 'MOC-1003', 'name' => 'Little Robot', 'year' => '2019', 'pieces' => 4, 'designer' => 'Sim Designer', 'url' => 'https://rebrickable.com/mocs/MOC-1003/'], $alt['rows'][0]);
        $this->assertSame([['part' => '3001', 'color' => '14', 'quantity' => 2], ['part' => '3023', 'color' => '1', 'quantity' => 4]], $api->mocParts('MOC-1001')['rows'], 'spare parts left out');
        $this->assertSame('not_found', $api->alternates('99999-1')['status']);
        // a valid key, but a list Rebrickable does not share
        $this->assertSame(['forbidden', 'Rebrickable does not share this list (HTTP 403: You do not have permission to perform this action.)'], [($r = $api->mocParts('MOC-403'))['status'], $r['error']]);
        $this->assertSame(['error', 'Rebrickable answered HTTP 500: Server error'], [($r = $api->alternates('error-1'))['status'], $r['error']]);
        // 429: waits the seconds named, then answers
        $this->assertSame('ok', $api->mocParts('MOC-429')['status']);
        $this->assertContains(2.0, $this->slept);
        @unlink((new RebrickableApiSim())->marker());
        $this->assertSame(['throttled', 'Rebrickable asks to wait 2 s'], [($r = $this->api(maxWait: 1)->mocParts('MOC-429'))['status'], $r['error']]);
        $bad = $this->api('wrong')->alternates('31099-1');
        $this->assertSame(['unauthorized', 'Rebrickable refused the API key'], [$bad['status'], $bad['error']]);
        $this->assertStringNotContainsString('wrong', json_encode($bad));
        $this->assertSame('error', $this->api(base: 'http://127.0.0.1:9')->alternates('31099-1')['status']);
        // the pause between requests
        $slow = new RebrickableApi(SimServer::url(), RebrickableApiSim::KEY, 5000, 5, function (float $s): void {
            $this->slept[] = -$s;
        });
        $slow->alternates('7696-1');
        $slow->alternates('7696-1');
        $this->assertSame(2, $slow->requests);
        $this->assertNotEmpty(array_filter($this->slept, fn (float $s): bool => $s < 0));
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_REBRICKABLE_API_KEY' => 'abc']);
        $this->assertInstanceOf(RebrickableApi::class, RebrickableApi::fromConfig($config));
    }

    public function testSyncFilesIndexAndErrors(): void
    {
        $mocs = $this->mocs();
        $this->assertTrue($mocs->enabled());
        $this->assertFalse((new RebrickableMocs($this->dir))->pending(self::SETS));
        $this->assertSame(['requests' => 0, 'fetched' => 0, 'error' => ''], (new RebrickableMocs($this->dir))->sync(self::SETS));
        $this->assertTrue($mocs->pending(self::SETS));
        // a small budget: two lists per call
        $this->assertSame(2, $mocs->sync(self::SETS, 2)['fetched']);
        $this->assertSame(['sets' => ['7696-1', '99999-1'], 'mocs' => ['MOC-1001', 'MOC-1002', 'MOC-429', 'MOC-403', 'MOC-1003', 'MOC-1004'], 'known' => 6], $mocs->todo(self::SETS));
        $r = $mocs->sync(self::SETS, 50);
        $this->assertSame([8, ''], [$r['fetched'], $r['error']]);
        $this->assertFalse($mocs->pending(self::SETS));
        $this->assertFileExists("{$this->dir}/mocs/rebrickable/alternates/99999-1.tsv", 'an unknown set is not asked again');
        $this->assertFileExists("{$this->dir}/mocs/rebrickable/parts/MOC-403.tsv", 'nor a list that is not shared');
        $this->assertStringStartsWith("# fetched: ", (string) file_get_contents("{$this->dir}/mocs/rebrickable/alternates/31099-1.tsv"));
        $this->assertStringContainsString("MOC-1001\tTiny Tower\t2020\t6\tSim Designer\thttps://rebrickable.com/mocs/MOC-1001/", (string) file_get_contents("{$this->dir}/mocs/rebrickable/alternates/31099-1.tsv"));
        $parts = PartsInventory::read("{$this->dir}/mocs/rebrickable/parts/MOC-1001.tsv");
        $this->assertSame(['Tiny Tower', 'Sim Designer'], [$parts['meta']['name'], $parts['meta']['designer']]);
        $index = file("{$this->dir}/mocs/rebrickable/index.tsv", FILE_IGNORE_NEW_LINES);
        $this->assertCount(5, $index);
        $this->assertContains("MOC-1001\tTiny Tower\t2020\t6\t3001,14=2;3023,1=4\t3001=2;3023=4\t\t0\tSim Designer\thttps://rebrickable.com/mocs/MOC-1001/", $index);
        $this->assertSame(['designer' => 'Sim Designer', 'url' => 'https://rebrickable.com/mocs/MOC-1001/'], $mocs->info()['MOC-1001']);
        $this->assertSame('', $mocs->state()['error']);
        $this->assertStringContainsString('[rebrickable] MOCs: 8 lists in', (string) file_get_contents("{$this->dir}/log"));
        // a list older than REFRESH_DAYS is fetched again
        touch("{$this->dir}/mocs/rebrickable/alternates/7696-1.tsv", time() - 31 * 86400);
        $this->assertSame(['7696-1'], $mocs->todo(self::SETS)['sets']);

        // a refused key: nothing is asked again for an hour, unless the key changes
        $refused = $this->mocs($this->api('wrong'));
        $r = $refused->sync(self::SETS);
        $this->assertSame('unauthorized', $r['error']);
        $this->assertSame(['unauthorized', 'Rebrickable refused the API key'], [$refused->state()['error'], $refused->state()['message']]);
        $this->assertFalse($refused->pending(self::SETS));
        $this->assertTrue($this->mocs(keyHash: 'k2')->pending(self::SETS), 'a new key');
        $this->assertStringNotContainsString('wrong', (string) file_get_contents("{$this->dir}/log"));
        $this->assertStringNotContainsString('wrong', (string) file_get_contents("{$this->dir}/mocs/rebrickable/state.txt"));
        // a server error while fetching parts stops the run
        unlink("{$this->dir}/mocs/rebrickable/parts/MOC-1002.tsv");
        $this->assertSame('error', $this->mocs($this->api(base: 'http://127.0.0.1:9'), 'k3')->sync(self::SETS, 50, time())['error']);
        $this->assertSame('error', $this->mocs(null, 'k4')->sync(['error-1'])['error']);

        if (!self::isRoot()) {
            $other = "{$this->dir}/ro";
            mkdir($other);
            chmod($other, 0555);
            $this->assertSame('Could not create mocs/rebrickable/', (new RebrickableMocs($other, $this->api()))->sync(self::SETS)['error']);
            chmod($other, 0777);
        }
        $this->assertSame('', RebrickableMocs::fromConfig(Config::load(['STUDSTASH_DATA_DIR' => $this->dir]))->enabled() ? 'on' : '');
    }

    public function testTheBuildPageExportAndWorker(): void
    {
        $this->installCatalog();
        foreach (['31099', '30640', '7696'] as $set) {
            $this->owned($set);
        }
        $library = new Library($this->dir);
        $catalog = new Catalog($this->dir);
        BuildIndex::ensure($catalog);
        $render = function (array $get, ?RebrickableMocs $mocs, array $cookie = [Mode::COOKIE => 'advanced'], ?\Closure $wake = null) use ($library, $catalog): string {
            return BuildPage::render(new PartsLibrary($library, $catalog), $library, $catalog, new I18n('en'), $cookie, $get, '5', new Mode(''), $mocs, $wake);
        };
        // without a key: how to get one, for the adults only
        $this->assertStringContainsString('With your own free Rebrickable API key', $render([], null));
        $this->assertStringNotContainsString('id="build-rebrickable"', $render([], null, []));
        // with a key, before anything is fetched: the worker is started, the page says what it fetches
        $woken = 0;
        $html = $render([], $this->mocs(), [], function () use (&$woken): bool {
            return (bool) ++$woken;
        });
        $this->assertSame(1, $woken);
        $this->assertStringContainsString('Still fetching from Rebrickable: the MOCs of 3 sets and the parts of 0 MOCs.', $html);
        $this->assertStringContainsString('0 MOCs found among 0.', $html);

        // the queue worker fetches them while no set waits
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_REBRICKABLE_API_KEY' => RebrickableApiSim::KEY, 'STUDSTASH_REBRICKABLE_BASE_URL' => SimServer::url(), 'STUDSTASH_HTTP_DELAY_MS' => '0', 'STUDSTASH_LOG_FILE' => "{$this->dir}/log"]);
        touch((new RebrickableApiSim())->marker());
        $this->assertTrue(QueueWorker::fromConfig($config, new Log("{$this->dir}/log"))->run()['ran']);
        $this->assertFileExists("{$this->dir}/mocs/rebrickable/parts/MOC-1004.tsv");
        $mocs = RebrickableMocs::fromConfig($config);
        $html = $render(['min' => '0', 'missing' => '5'], $mocs);
        $this->assertStringContainsString('4 MOCs found among 5.', $html);
        $this->assertStringNotContainsString('Still fetching', $html);
        $this->assertStringContainsString('Tiny Tower <span class="part-num">MOC-1001</span>', $html);
        $this->assertStringContainsString('by Sim Designer · 2020 · 6 pieces', $html);
        $this->assertStringContainsString('<a href="https://rebrickable.com/mocs/MOC-1001/" rel="noopener noreferrer">Open on Rebrickable</a>', $html);
        $this->assertStringContainsString('MOC data from <a href="https://rebrickable.com/"', $html);
        $this->assertMatchesRegularExpression('/Most parts from Set \d+ ×\d+/', $html);
        $this->assertStringContainsString('parts-export.php?rb=MOC-', $html);
        $this->assertStringNotContainsString('<img class="build-img" loading="lazy" src="part-image.php?set=MOC', $html, 'MOC pictures may not be used');
        // the wanted list of a MOC
        $parts = new PartsLibrary($library, $catalog);
        $this->assertSame([['part' => '3001', 'color' => '4', 'quantity' => 4]], BuildPage::wanted(['rb' => 'MOC-1002'], $parts, $library, $catalog));
        $this->assertNull(BuildPage::wanted(['rb' => '../x'], $parts, $library, $catalog));
        $this->assertNull(BuildPage::wanted(['rb' => 'MOC-9'], $parts, $library, $catalog));

        // errors are named
        $this->mocs($this->api('wrong'))->sync(['10002-1']);
        $this->assertStringContainsString('Rebrickable refused the API key. Check it in the settings.', $render([], $mocs));
        file_put_contents("{$this->dir}/mocs/rebrickable/state.txt", "error: error\nmessage: Rebrickable answered HTTP 500\n");
        $this->assertStringContainsString('Rebrickable could not be asked: Rebrickable answered HTTP 500.', $render([], $mocs));

        // the worker's idle work in small batches, then the queue again
        $calls = 0;
        $worker = new QueueWorker(new Queue($this->dir), fn (): null => null, new Log("{$this->dir}/log"), idle: function () use (&$calls): bool {
            return ++$calls < 3;
        });
        $worker->run();
        $this->assertSame(3, $calls);
    }

    public function testTheKeyStaysSecret(): void
    {
        $key = 'samplesamplesamplesample6789';
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir]);
        $api = new SettingsApi($config, Mode::fromConfig($config), new Log("{$this->dir}/log"));
        $advanced = [Mode::COOKIE => 'advanced'];
        $this->assertSame(['ok' => true, 'value' => '', 'tail' => '6789'], $api->handle('POST', 'set', ['section' => 'rebrickable', 'key' => 'api_key', 'value' => $key], self::OK, $advanced)->data());
        $this->assertSame(400, $api->handle('POST', 'set', ['section' => 'rebrickable', 'key' => 'api_key', 'value' => 'a b'], self::OK, $advanced)->status);
        $this->assertSame(403, $api->handle('POST', 'set', ['section' => 'rebrickable', 'key' => 'api_key', 'value' => 'x'], self::OK, [])->status, 'simple mode');
        $this->assertStringNotContainsString($key, (string) file_get_contents("{$this->dir}/log"));
        $this->assertSame($key, json_decode((string) file_get_contents("{$this->dir}/config.json"), true)['rebrickable']['api_key']);
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir]);
        $html = SettingsPage::render($config, new I18n('en'), $advanced, '3', Mode::fromConfig($config));
        $this->assertStringNotContainsString($key, $html);
        $this->assertStringContainsString('type="password" value="" autocomplete="off"', $html);
        $this->assertStringContainsString('A key is saved (ends in 6789).', $html);
        $simple = SettingsPage::render($config, new I18n('en'), [], '3', Mode::fromConfig($config));
        $this->assertStringNotContainsString($key, $simple);
        $this->assertStringNotContainsString('data-secret', $simple);
        $this->assertSame(['ok' => true, 'value' => '', 'tail' => ''], $api->handle('POST', 'set', ['section' => 'rebrickable', 'key' => 'api_key', 'value' => ''], self::OK, $advanced)->data());
        $this->assertStringContainsString('No key saved.', SettingsPage::render(Config::load(['STUDSTASH_DATA_DIR' => $this->dir]), new I18n('en'), $advanced, '3', $mode = Mode::fromConfig($config)));
        // from the environment: read only, still masked
        $env = Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_REBRICKABLE_API_KEY' => $key]);
        $html = SettingsPage::render($env, new I18n('en'), $advanced, '3', $mode);
        $this->assertStringNotContainsString($key, $html);
        $this->assertStringNotContainsString('data-key="api_key" data-secret', $html);
        $this->assertSame('', SettingsPage::tail('abc'));

        // never in a backup
        file_put_contents("{$this->dir}/config.json", json_encode(['rebrickable' => ['api_key' => $key, 'base_url' => 'https://rebrickable.com']]));
        $this->assertSame(['rebrickable' => ['api_key' => '', 'base_url' => 'https://rebrickable.com']], json_decode((string) Backup::withoutSecrets((string) file_get_contents("{$this->dir}/config.json")), true));
    }

    public function testTheSimulator(): void
    {
        $sim = new RebrickableApiSim($this->dir);
        $auth = ['Authorization' => 'key ' . RebrickableApiSim::KEY];
        $this->assertNull($sim->handle('/media/x', 'http://sim', $auth));
        $this->assertSame(401, $sim->handle('/api/v3/lego/sets/31099-1/alternates/', 'http://sim', [])[0]);
        $page = json_decode($sim->handle('/api/v3/lego/sets/30640-1/alternates/?page=2', 'http://sim', $auth)[2], true);
        $this->assertSame([2, null, 'http://sim/api/v3/lego/sets/30640-1/alternates/?page=1'], [$page['count'], $page['next'], $page['previous']]);
        $this->assertSame(429, $sim->handle('/api/v3/lego/mocs/MOC-429/parts/', 'http://sim', $auth)[0]);
        $this->assertSame(200, $sim->handle('/api/v3/lego/mocs/MOC-429/parts/', 'http://sim', $auth)[0]);
        $this->assertSame(404, $sim->handle('/api/v3/lego/mocs/MOC-1/parts/', 'http://sim', $auth)[0]);
        $this->assertSame(500, $sim->handle('/api/v3/lego/sets/error-1/alternates/', 'http://sim', $auth)[0]);
        $this->assertSame(403, $sim->handle('/api/v3/lego/mocs/MOC-403/parts/', 'http://sim', $auth)[0]);
    }
}

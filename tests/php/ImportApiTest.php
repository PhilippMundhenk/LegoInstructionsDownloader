<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Config;
use Studstash\I18n;
use Studstash\Import;
use Studstash\ImportApi;
use Studstash\ImportPage;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\Queue;
use Studstash\RebrickableSets;
use Studstash\Response;

final class ImportApiTest extends TestCase
{
    use CatalogFixture;

    private const OK = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];
    private const ADMIN = [Mode::COOKIE => 'advanced'];
    private int $woken = 0;
    private ImportApi $api;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installCatalog();
        $log = new Log("{$this->dir}/studstash.log");
        $import = new Import(new Library($this->dir), new RebrickableSets("{$this->dir}/catalog/rebrickable/sets.csv"), new Queue($this->dir, $log));
        $this->api = new ImportApi($import, $log, new Mode(''), function (): bool {
            $this->woken++;
            return true;
        }, fn (string $path): bool => is_file($path));
    }

    private function call(string $action, array $post = [], array $files = [], array $server = self::OK, array $cookie = self::ADMIN, string $method = 'POST'): Response
    {
        return $this->api->handle($method, $action, $post, $server, $files, $cookie);
    }

    private function upload(string $content, int $error = UPLOAD_ERR_OK): array
    {
        return ['file' => ['tmp_name' => $this->file('upload.tmp', $content), 'error' => $error, 'name' => 'x.csv']];
    }

    public function testPreviewOfPastedText(): void
    {
        $this->file('sets/lego/10002/set.txt', "name: Tiny Car\n");
        $r = $this->call('preview', ['text' => "6080-1, 2\n10002\n375\nwhat"]);
        $this->assertSame(200, $r->status);
        $d = $r->data();
        $this->assertSame(['list', ['new' => 1, 'owned' => 1, 'choose' => 1, 'wanted' => 0], ['what']], [$d['format'], $d['counts'], $d['bad']]);
        $this->assertSame(['lego/6080', 'lego/10002', 'lego/375'], array_column($d['items'], 'id'));
        $this->assertDirectoryDoesNotExist("{$this->dir}/queue", 'a preview writes nothing');
        $this->assertStringContainsString('preview of a list list: 3 sets, 1 new, 1 owned', (string) file_get_contents("{$this->dir}/studstash.log"));
    }

    public function testPreviewOfAFileWinsOverTheText(): void
    {
        $r = $this->call('preview', ['text' => '10001', 'format' => 'rebrickable'], $this->upload("Set Number,Quantity\n10002-1,3\n"));
        $this->assertSame([200, 'rebrickable', ['lego/10002']], [$r->status, $r->data()['format'], array_column($r->data()['items'], 'id')]);
    }

    public function testPreviewRefusals(): void
    {
        $this->assertSame(400, $this->call('preview')->status);
        $this->assertSame('input', $this->call('preview', ['text' => '  '])->data()['kind']);
        $bad = $this->call('preview', ['text' => "Name\nx\n", 'format' => 'brickset']);
        $this->assertSame([400, 'format'], [$bad->status, $bad->data()['kind']]);
        $this->assertSame(413, $this->call('preview', [], $this->upload('', UPLOAD_ERR_INI_SIZE))->status);
        $this->assertSame(413, $this->call('preview', [], $this->upload(str_repeat('1', 2097153)))->status);
        $this->assertSame(413, $this->call('preview', ['text' => str_repeat('1', 2097153)])->status);
        $notUploaded = $this->api->handle('POST', 'preview', [], self::OK, ['file' => ['tmp_name' => '/nonexistent', 'error' => UPLOAD_ERR_OK]], self::ADMIN);
        $this->assertSame(400, $notUploaded->status);
    }

    public function testApplyQueuesAndWakesTheWorker(): void
    {
        $r = $this->call('apply', ['items' => ['lego/6080:2', 'lego/10001', 'lego/375', 7]]);
        $this->assertSame([200, 2, 1], [$r->status, $r->data()['queued'], $r->data()['skipped']]);
        $this->assertSame(1, $this->woken);
        $this->assertCount(2, (new Queue($this->dir))->all());
        $again = $this->call('apply', ['items' => ['lego/6080']]);
        $this->assertSame([0, 1], [$again->data()['queued'], $again->data()['already_queued']]);
        $this->assertSame(1, $this->woken, 'nothing new, no new worker');
        $this->assertSame(400, $this->call('apply', ['items' => []])->status);
        $this->assertSame(400, $this->call('apply', [])->status);
    }

    public function testApplyReportsAQueueThatCannotBeWritten(): void
    {
        $this->file('queue', 'a file in the way');
        $this->assertSame(500, $this->call('apply', ['items' => ['lego/10001']])->status);
    }

    public function testWorkerThatCannotBeStartedIsLogged(): void
    {
        $log = new Log("{$this->dir}/studstash.log");
        $import = new Import(new Library($this->dir), new RebrickableSets("{$this->dir}/catalog/rebrickable/sets.csv"), new Queue($this->dir, $log));
        $api = new ImportApi($import, $log, null, fn (): bool => false);
        $this->assertSame(200, $api->handle('POST', 'apply', ['items' => ['lego/10001']], self::OK)->status);
        $this->assertStringContainsString('the queue worker could not be started', (string) file_get_contents("{$this->dir}/studstash.log"));
    }

    public function testEveryChangeIsGuarded(): void
    {
        $this->assertSame(404, $this->call('nope')->status);
        $this->assertSame(405, $this->call('preview', [], [], self::OK, self::ADMIN, 'GET')->status);
        $this->assertSame(403, $this->call('apply', ['items' => ['lego/10001']], [], ['HTTP_HOST' => 'x'])->status, 'no header');
        $this->assertSame(403, $this->call('apply', ['items' => ['lego/10001']], [], self::OK + ['HTTP_ORIGIN' => 'https://evil.example'])->status);
        foreach (['preview', 'apply'] as $action) {
            $simple = $this->call($action, ['text' => '10001', 'items' => ['lego/10001']], [], self::OK, []);
            $this->assertSame([403, 'simple_mode'], [$simple->status, $simple->data()['kind']], $action);
        }
        $this->assertDirectoryDoesNotExist("{$this->dir}/queue");
    }

    public function testPage(): void
    {
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir]);
        $html = ImportPage::render(new I18n('en'), self::ADMIN, '7', Mode::fromConfig($config));
        $this->assertStringContainsString('<title>Import a collection · Studstash</title>', $html);
        $this->assertStringContainsString('id="import-form"', $html);
        $this->assertStringContainsString('<option value="bricklink">BrickLink XML</option>', $html);
        $this->assertStringContainsString('<script src="js/import.js?v=7"></script>', $html);
        $this->assertStringContainsString('href="import.php"', $html);
        $simple = ImportPage::render(new I18n('de'), [], '7', Mode::fromConfig($config));
        $this->assertStringContainsString('id="import-simple"', $simple);
        $this->assertStringNotContainsString('id="import-form"', $simple);
    }

    public function testScriptKeysAreTranslated(): void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/public/js/import.js');
        preg_match_all("/tr\\('([a-z_.]+)'/", $script, $m);
        foreach (array_unique($m[1]) as $key) {
            if (!str_ends_with($key, '.')) {
                $this->assertContains($key, ImportPage::JS_KEYS, "$key used in import.js");
            }
        }
        $i18n = new I18n('en');
        foreach (ImportPage::JS_KEYS as $key) {
            $this->assertNotSame($key, $i18n->t($key));
        }
    }
}

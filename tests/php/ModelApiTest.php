<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Config;
use Studstash\HttpClient;
use Studstash\LdrawLibrary;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\ModelApi;
use Studstash\OmrClient;
use Studstash\Response;
use Studstash\SourceSim\LdrawSim;

final class ModelApiTest extends TestCase
{
    private const OK = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];

    /** @var list<string> what was started in the background */
    private array $started = [];
    private bool $spawnWorks = true;

    private function api(?Mode $mode = null): ModelApi
    {
        $log = new Log("{$this->dir}/test.log");
        return new ModelApi(
            new Library($this->dir),
            new LdrawLibrary($this->dir, $log),
            new OmrClient($this->dir, new HttpClient(5, 0), SimServer::url(), $log),
            function (string $what): bool {
                $this->started[] = $what;
                return $this->spawnWorks;
            },
            $mode,
            fn (string $path): bool => str_starts_with($path, $this->dir),
            $log,
        );
    }

    /** @param array<string, mixed> $post */
    private function post(string $action, array $post = [], array $files = [], ?Mode $mode = null, array $cookie = []): Response
    {
        return $this->api($mode)->handle('POST', $action, [], $post, self::OK, $files, $cookie);
    }

    private function get(string $action, array $query = []): Response
    {
        return $this->api()->handle('GET', $action, $query, [], []);
    }

    private function upload(string $name, string $content, int $error = UPLOAD_ERR_OK): array
    {
        $path = $this->file('upload-' . bin2hex(random_bytes(3)), $content);
        return ['model' => ['name' => $name, 'tmp_name' => $path, 'error' => $error, 'size' => strlen($content)]];
    }

    public function testSimpleModeRefusesEveryChange(): void
    {
        $this->file('sets/lego/10001/set.txt', "name: Plane\n");
        foreach (ModelApi::CHANGES as $action) {
            $r = $this->post($action, ['set_id' => '10001'], $this->upload('a.ldr', SetModelTest::MODEL), new Mode(''));
            $this->assertSame([403, 'simple_mode'], [$r->status, $r->data()['kind']], $action);
        }
        $this->assertSame([], $this->started);
        $this->assertFileDoesNotExist("{$this->dir}/sets/lego/10001/model.ldr");
        $r = $this->post('upload', ['set_id' => '10001'], $this->upload('a.ldr', SetModelTest::MODEL), new Mode(''), [Mode::COOKIE => 'advanced']);
        $this->assertSame(200, $r->status);
    }

    public function testRefusals(): void
    {
        $this->assertSame(404, $this->post('nope')->status);
        $this->assertSame(405, $this->get('upload')->status);
        $this->assertSame(403, $this->api()->handle('POST', 'remove', [], [], ['HTTP_HOST' => 'x'])->status, 'no X-Studstash header');
        $this->assertSame(403, $this->api()->handle('POST', 'remove', [], [], self::OK + ['HTTP_ORIGIN' => 'https://evil.example'])->status);
    }

    public function testUploadAndServeThePackedModel(): void
    {
        $this->file('sets/lego/10001/set.txt', "name: Plane\n");
        $this->assertSame(404, $this->get('model', ['id' => '10001'])->status);
        $this->assertSame(404, $this->get('model', ['id' => '../../etc'])->status);
        $this->assertSame('no_file', $this->post('upload', ['set_id' => '10001'])->data()['kind']);
        $this->assertSame('no_file', $this->post('upload', ['set_id' => '10001'], $this->upload('a.ldr', 'x', UPLOAD_ERR_PARTIAL))->data()['kind']);
        $this->assertSame([413, 'too_large'], [($r = $this->post('upload', ['set_id' => '10001'], $this->upload('a.ldr', 'x', UPLOAD_ERR_INI_SIZE)))->status, $r->data()['kind']]);
        $this->assertSame('not_ldraw', $this->post('upload', ['set_id' => '10001'], $this->upload('a.pdf', SetModelTest::MODEL))->data()['kind']);
        // a path that was not uploaded is never read
        $files = ['model' => ['name' => 'a.ldr', 'tmp_name' => '/etc/hostname', 'error' => UPLOAD_ERR_OK, 'size' => 1]];
        $this->assertSame('no_file', $this->post('upload', ['set_id' => '10001'], $files)->data()['kind']);
        $this->assertSame(400, $this->post('upload', ['set_id' => '10001'], $this->upload('a.ldr', 'not ldraw'))->status);
        $this->assertSame(404, $this->post('upload', ['set_id' => '10002'], $this->upload('a.ldr', SetModelTest::MODEL))->status);

        $this->assertSame(200, $this->post('upload', ['set_id' => '10001'], $this->upload('My Plane.LDR', SetModelTest::MODEL))->status);
        $r = $this->get('model', ['id' => 'lego/10001']);
        $this->assertSame([200, 'text/plain; charset=utf-8'], [$r->status, $r->contentType]);
        $this->assertSame(['X-Studstash-Missing: 1', 'X-Studstash-Files: 2'], $r->headers, 'no parts library yet');
        $this->assertStringStartsWith("0 FILE model.ldr\n0 Sample\n", $r->body);

        // with the parts library the part comes along
        (new LdrawLibrary($this->dir))->download(new HttpClient(5, 0), SimServer::url() . '/library/updates/complete.zip');
        $r = $this->get('model', ['id' => 'lego/10001']);
        $this->assertSame(['X-Studstash-Missing: 0', 'X-Studstash-Files: 5'], $r->headers);
        $this->assertStringContainsString("0 FILE 3001.dat\n", $r->body);
        $this->assertSame([200, LdrawSim::COLOURS], [$this->get('colours')->status, $this->get('colours')->body]);

        $this->assertSame(200, $this->post('remove', ['set_id' => '10001'])->status);
        $this->assertSame(404, $this->post('remove', ['set_id' => '10001'])->status);
    }

    public function testFetchFromTheOmr(): void
    {
        $this->file('sets/lego/10001/set.txt', "name: Plane\n");
        $this->file('sets/lego/10002/set.txt', "name: Car\n");
        $this->assertSame(404, $this->get('colours')->status);
        $this->assertSame(400, $this->post('omr_fetch', ['set_id' => '../x'])->status);
        $this->assertSame(404, $this->post('omr_fetch', ['set_id' => '10003'])->status, 'no such set');
        $r = $this->post('omr_fetch', ['set_id' => '10001']);
        $this->assertSame([404, 'not_in_omr'], [$r->status, $r->data()['kind']], 'no list yet');
        (new OmrClient($this->dir, new HttpClient(5, 0), SimServer::url()))->refreshList();
        $this->assertSame([502, 'omr_changed'], [($r = $this->post('omr_fetch', ['set_id' => '10002']))->status, $r->data()['kind']]);
        $this->assertSame(200, $this->post('omr_fetch', ['set_id' => '10001'])->status);
        $this->assertSame(LdrawSim::COLOURS, $this->get('colours')->body, 'the colour table came with the model');
        $txt = (string) file_get_contents("{$this->dir}/sets/lego/10001/model.txt");
        $this->assertStringContainsString('source: LDraw OMR', $txt);
        $this->assertStringContainsString('author: Sample Author', $txt);
        $this->assertStringContainsString('url: ' . SimServer::url() . '/omr/sets/501', $txt);
        $r = $this->get('model', ['id' => '10001']);
        $this->assertSame(['X-Studstash-Missing: 0', 'X-Studstash-Files: 6'], $r->headers, 'a packed OMR model needs no library');
    }

    public function testStartTheDownloadsInTheBackground(): void
    {
        $status = $this->get('status')->data();
        $this->assertFalse($status['library']['available']);
        $this->assertFalse($status['omr']['available']);
        $this->assertSame([202, 'library'], [($r = $this->post('library'))->status, $r->data()['started']]);
        $this->assertSame([202, 'omr'], [($r = $this->post('omr_list'))->status, $r->data()['started']]);
        $this->assertSame(['library', 'omr'], $this->started);
        $this->spawnWorks = false;
        $this->assertSame(500, $this->post('library')->status);
        // one at a time
        $lock = \Studstash\Lock::acquire($this->dir, 'ldraw-library', false);
        $this->file('ldraw/progress.txt', "state: running\n");
        $this->assertSame([409, 'busy'], [($r = $this->post('library'))->status, $r->data()['kind']]);
        $lock->release();
    }

    public function testFromConfig(): void
    {
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_LOG_FILE' => "{$this->dir}/app.log"]);
        $this->assertSame(200, ModelApi::fromConfig($config)->handle('GET', 'status', [], [], [])->status);
    }
}

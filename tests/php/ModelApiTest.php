<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Config;
use Studstash\HttpClient;
use Studstash\Integration;
use Studstash\LdrawLibrary;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\ModelApi;
use Studstash\Response;
use Studstash\SourceSim\LdrawSim;

final class ModelApiTest extends TestCase
{
    private const OK = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];
    private const BENCH = 'http://192.168.1.20:8080';

    /** How often the download was started in the background. */
    private int $started = 0;
    private bool $spawnWorks = true;

    private function api(?Mode $mode = null, ?Integration $integration = null): ModelApi
    {
        $log = new Log("{$this->dir}/test.log");
        return new ModelApi(
            new Library($this->dir),
            new LdrawLibrary($this->dir, $log),
            function (): bool {
                $this->started++;
                return $this->spawnWorks;
            },
            $mode,
            fn (string $path): bool => str_starts_with($path, $this->dir),
            $log,
            $integration ?? new Integration([], ''),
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
            $r = $this->post($action, ['set_id' => '10001', 'n' => '1'], $this->upload('a.ldr', SetModelTest::MODEL), new Mode(''));
            $this->assertSame([403, 'simple_mode'], [$r->status, $r->data()['kind']], $action);
        }
        $this->assertSame(0, $this->started);
        $this->assertFileDoesNotExist("{$this->dir}/sets/lego/10001/model.ldr");
        $r = $this->post('upload', ['set_id' => '10001'], $this->upload('a.ldr', SetModelTest::MODEL), new Mode(''), [Mode::COOKIE => 'advanced']);
        $this->assertSame(200, $r->status);
    }

    public function testRefusals(): void
    {
        $this->assertSame(404, $this->post('nope')->status);
        // the automated OMR access of #42 is gone (#203)
        $this->assertSame(404, $this->post('omr_fetch', ['set_id' => '10001'])->status);
        $this->assertSame(404, $this->post('omr_list')->status);
        $this->assertSame(405, $this->get('upload')->status);
        $this->assertSame(403, $this->api()->handle('POST', 'remove', [], [], ['HTTP_HOST' => 'x'])->status, 'no X-Studstash header');
        $this->assertSame(403, $this->api()->handle('POST', 'remove', [], [], self::OK + ['HTTP_ORIGIN' => 'https://evil.example'])->status);
    }

    public function testImportSeveralModelsAndServeThem(): void
    {
        $this->file('sets/lego/10001/set.txt', "name: Plane\n");
        $this->assertSame(404, $this->get('model', ['id' => '10001'])->status);
        $this->assertSame(404, $this->get('model', ['id' => '../../etc'])->status);
        $this->assertSame(404, $this->get('colours')->status);
        $this->assertSame('no_file', $this->post('upload', ['set_id' => '10001'])->data()['kind']);
        $this->assertSame('no_file', $this->post('upload', ['set_id' => '10001'], $this->upload('a.ldr', 'x', UPLOAD_ERR_PARTIAL))->data()['kind']);
        $this->assertSame([413, 'too_large'], [($r = $this->post('upload', ['set_id' => '10001'], $this->upload('a.ldr', 'x', UPLOAD_ERR_INI_SIZE)))->status, $r->data()['kind']]);
        $this->assertSame('not_ldraw', $this->post('upload', ['set_id' => '10001'], $this->upload('a.pdf', SetModelTest::MODEL))->data()['kind']);
        // a path that was not uploaded is never read
        $files = ['model' => ['name' => 'a.ldr', 'tmp_name' => '/etc/hostname', 'error' => UPLOAD_ERR_OK, 'size' => 1]];
        $this->assertSame('no_file', $this->post('upload', ['set_id' => '10001'], $files)->data()['kind']);
        $this->assertSame(400, $this->post('upload', ['set_id' => '10001'], $this->upload('a.ldr', 'not ldraw'))->status);
        $this->assertSame(404, $this->post('upload', ['set_id' => '10002'], $this->upload('a.ldr', SetModelTest::MODEL))->status);
        // a refused licence says why
        $r = $this->post('upload', ['set_id' => '10001'], $this->upload('x.mpd', ModelLicenseTest::fixture('no licence.mpd')));
        $this->assertSame([422, 'no_license', 'This LDraw model has no licence line, so Studstash cannot keep it'], [$r->status, $r->data()['kind'], $r->data()['error']]);

        $r = $this->post('upload', ['set_id' => '10001'], $this->upload('My Plane.LDR', SetModelTest::MODEL));
        $this->assertSame([200, true, 1], [$r->status, $r->data()['ok'], $r->data()['n']]);
        $r = $this->post('upload', ['set_id' => '10001'], $this->upload('10001-1 - Sample Plane.mpd', ModelLicenseTest::fixture('10001-1 - Sample Plane.mpd')));
        $this->assertSame([200, 2], [$r->status, $r->data()['n']]);
        $this->assertSame([409, 'duplicate'], [($r = $this->post('upload', ['set_id' => '10001'], $this->upload('again.ldr', SetModelTest::MODEL)))->status, $r->data()['kind']]);

        $r = $this->get('model', ['id' => 'lego/10001']);
        $this->assertSame([200, 'text/plain; charset=utf-8'], [$r->status, $r->contentType]);
        $this->assertSame(['X-Studstash-Missing: 1', 'X-Studstash-Files: 2'], $r->headers, 'no parts library yet');
        $this->assertStringStartsWith("0 FILE model.ldr\n0 Sample\n", $r->body);
        $r = $this->get('model', ['id' => 'lego/10001', 'n' => '2']);
        $this->assertStringContainsString("0 Name: 10001-1 - Wing.ldr\n", $r->body);
        $this->assertSame(404, $this->get('model', ['id' => 'lego/10001', 'n' => '5'])->status);

        // with the parts library the parts come along
        (new LdrawLibrary($this->dir))->download(new HttpClient(5, 0), SimServer::url() . '/library/updates/complete.zip');
        $r = $this->get('model', ['id' => 'lego/10001']);
        $this->assertSame(['X-Studstash-Missing: 0', 'X-Studstash-Files: 5'], $r->headers);
        $this->assertStringContainsString("0 FILE 3001.dat\n", $r->body);
        $this->assertSame([200, LdrawSim::COLOURS], [$this->get('colours')->status, $this->get('colours')->body]);

        $this->assertSame(200, $this->post('remove', ['set_id' => '10001', 'n' => '1'])->status);
        $this->assertSame(404, $this->post('remove', ['set_id' => '10001', 'n' => '1'])->status);
        $this->assertSame(404, $this->post('remove', ['set_id' => '10001'])->status, 'which model must be said');
        $this->assertFileExists("{$this->dir}/sets/lego/10001/model-2.mpd");
    }

    public function testTheModelFileForStudbench(): void
    {
        $this->file('sets/lego/10001/set.txt', "name: Plane\n");
        $plane = ModelLicenseTest::fixture('10001-1 - Sample Plane.mpd');
        $this->post('upload', ['set_id' => '10001'], $this->upload('10001-1 - Sample Plane.mpd', $plane));
        $this->post('upload', ['set_id' => '10001'], $this->upload('"evil"\r\nX: y.ldr', SetModelTest::MODEL));

        // the same origin: the file as imported, no CORS
        $r = $this->api()->handle('GET', 'file', ['id' => 'lego/10001', 'n' => '1'], [], ['HTTP_HOST' => 'studstash.local']);
        $this->assertSame([200, $plane, 'text/plain; charset=utf-8'], [$r->status, $r->body, $r->contentType]);
        $this->assertSame(['Content-Disposition: inline; filename="10001-1 - Sample Plane.mpd"'], $r->headers);
        $r = $this->api()->handle('GET', 'file', ['id' => 'lego/10001', 'n' => '2'], [], []);
        $this->assertSame('Content-Disposition: inline; filename="_evil_r_nX_ y.ldr"', $r->headers[0], 'no quotes or line breaks in the header');

        // Studbench not connected: a foreign page is refused
        $foreign = ['HTTP_HOST' => 'studstash.local', 'HTTP_ORIGIN' => self::BENCH];
        $r = $this->api()->handle('GET', 'file', ['id' => 'lego/10001'], [], $foreign);
        $this->assertSame([403, 'origin_denied'], [$r->status, $r->data()['kind']]);

        // connected: CORS for exactly that origin, for the file and for a missing one
        $bench = new Integration([self::BENCH], '');
        $r = $this->api(null, $bench)->handle('GET', 'file', ['id' => 'lego/10001'], [], $foreign);
        $this->assertSame([200, $plane], [$r->status, $r->body]);
        $this->assertContains('Access-Control-Allow-Origin: ' . self::BENCH, $r->headers);
        $r = $this->api(null, $bench)->handle('GET', 'file', ['id' => 'lego/10001', 'n' => '9'], [], $foreign);
        $this->assertSame(404, $r->status);
        $this->assertContains('Access-Control-Allow-Origin: ' . self::BENCH, $r->headers);
        $this->assertSame(404, $this->api(null, $bench)->handle('GET', 'file', ['id' => '../x'], [], $foreign)->status);
        $r = $this->api(null, $bench)->handle('OPTIONS', 'file', ['id' => 'lego/10001'], [], $foreign);
        $this->assertSame(204, $r->status);
        $r = $this->api(null, $bench)->handle('GET', 'file', ['id' => 'lego/10001'], [], ['HTTP_HOST' => 'studstash.local', 'HTTP_ORIGIN' => 'http://evil.example']);
        $this->assertSame(403, $r->status);
    }

    public function testStartTheLibraryDownloadInTheBackground(): void
    {
        $status = $this->get('status')->data();
        $this->assertFalse($status['library']['available']);
        $this->assertArrayNotHasKey('omr', $status);
        $this->assertSame([202, 'library'], [($r = $this->post('library'))->status, $r->data()['started']]);
        $this->assertSame(1, $this->started);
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

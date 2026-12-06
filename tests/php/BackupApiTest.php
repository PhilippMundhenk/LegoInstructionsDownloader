<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Backup;
use Studstash\BackupApi;
use Studstash\Mode;
use Studstash\Response;

final class BackupApiTest extends TestCase
{
    use ZipFixture;

    private const OK = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];

    private function api(?Mode $mode = null): BackupApi
    {
        return new BackupApi(new Backup($this->dir), $mode, fn (string $path): bool => str_starts_with($path, $this->dir));
    }

    /** @param array<string, mixed> $post */
    private function restore(array $post, ?string $zip = null, ?Mode $mode = null, array $cookie = [], array $server = self::OK): Response
    {
        $files = $zip === null ? [] : ['archive' => ['name' => 'b.zip', 'tmp_name' => $zip, 'error' => UPLOAD_ERR_OK, 'size' => 1]];
        return $this->api($mode)->handle('POST', 'restore', $post, $server, $files, $cookie);
    }

    public function testSimpleModeRefusesRestoreOnTheServer(): void
    {
        $zip = $this->rawZip("{$this->dir}/b.zip", ['tags/a.txt' => 'x']);
        $simple = new Mode('');
        foreach ([['apply' => '0'], ['apply' => '1', 'overwrite' => '1']] as $post) {
            $r = $this->restore($post, $zip, $simple);
            $this->assertSame([403, 'simple_mode'], [$r->status, $r->data()['kind']]);
        }
        $this->assertFileDoesNotExist("{$this->dir}/tags/a.txt");
        $r = $this->restore(['apply' => '1'], $zip, $simple, [Mode::COOKIE => 'advanced']);
        $this->assertSame(200, $r->status);
        $this->assertFileExists("{$this->dir}/tags/a.txt");
        // with an admin PIN the plain cookie is not enough
        $this->assertSame(403, $this->restore(['apply' => '1'], $zip, new Mode('1234'), [Mode::COOKIE => 'advanced'])->status);
    }

    public function testRefusals(): void
    {
        $this->assertSame(404, $this->api()->handle('POST', 'nope', [], self::OK)->status);
        $this->assertSame(405, $this->api()->handle('GET', 'restore', [], self::OK)->status);
        $this->assertSame(403, $this->restore([], null, null, [], ['HTTP_HOST' => 'x'])->status, 'no X-Studstash header');
        $this->assertSame(403, $this->restore([], null, null, [], self::OK + ['HTTP_ORIGIN' => 'https://evil.example'])->status);
        $this->assertSame('no_file', $this->restore([])->data()['kind']);
        foreach ([UPLOAD_ERR_NO_FILE, UPLOAD_ERR_PARTIAL] as $error) {
            $files = ['archive' => ['name' => 'b.zip', 'tmp_name' => '', 'error' => $error, 'size' => 0]];
            $this->assertSame(400, $this->api()->handle('POST', 'restore', [], self::OK, $files)->status);
        }
        $files = ['archive' => ['name' => 'b.zip', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0]];
        $r = $this->api()->handle('POST', 'restore', [], self::OK, $files);
        $this->assertSame([413, 'too_large'], [$r->status, $r->data()['kind']]);
        // a path that was not uploaded (the server's own files) is never read
        $files = ['archive' => ['name' => 'b.zip', 'tmp_name' => '/etc/hostname', 'error' => UPLOAD_ERR_OK, 'size' => 1]];
        $this->assertSame(400, $this->api()->handle('POST', 'restore', [], self::OK, $files)->status);
        $this->assertSame(400, $this->api()->handle('POST', 'restore', [], self::OK, ['archive' => 'x'])->status);
        // without the replaceable check the PHP function decides, and says no to a plain file
        $files = ['archive' => ['name' => 'b.zip', 'tmp_name' => "{$this->dir}/x", 'error' => UPLOAD_ERR_OK, 'size' => 1]];
        $this->assertSame(400, (new BackupApi(new Backup($this->dir)))->handle('POST', 'restore', [], self::OK, $files)->status);
    }

    public function testCheckFirstThenRestore(): void
    {
        $this->file('sets/lego/1/set.txt', "name: Mine\n");
        $zip = $this->rawZip("{$this->dir}/b.zip", ['sets/lego/1/set.txt' => "name: Theirs\n", 'tags/a.txt' => 'x']);
        $check = $this->restore(['apply' => '0'], $zip);
        $this->assertSame(200, $check->status);
        $data = $check->data();
        $this->assertSame([['tags/a.txt'], ['sets/lego/1/set.txt'], false], [$data['new'], $data['conflicts'], $data['applied']]);
        $this->assertFileDoesNotExist("{$this->dir}/tags/a.txt");
        $kept = $this->restore(['apply' => '1'], $zip)->data();
        $this->assertSame([1, 1, true], [$kept['written'], $kept['skipped'], $kept['applied']]);
        $this->assertSame("name: Mine\n", file_get_contents("{$this->dir}/sets/lego/1/set.txt"));
        $this->restore(['apply' => '1', 'overwrite' => '1'], $zip);
        $this->assertSame("name: Theirs\n", file_get_contents("{$this->dir}/sets/lego/1/set.txt"));
    }

    public function testBadArchivesAreAnErrorNotACrash(): void
    {
        $hostile = $this->rawZip("{$this->dir}/h.zip", ['../evil.txt' => 'x']);
        $r = $this->restore(['apply' => '1', 'overwrite' => '1'], $hostile);
        $this->assertSame([400, false, 'invalid_archive'], [$r->status, $r->data()['ok'], $r->data()['kind']]);
        file_put_contents("{$this->dir}/t.zip", str_repeat('text ', 100));
        $this->assertSame(400, $this->restore([], "{$this->dir}/t.zip")->status);
        $broken = $this->rawZip("{$this->dir}/d.zip", ['tags/a.txt' => ['data' => 'x', 'crc' => 5]]);
        $r = $this->restore(['apply' => '1'], $broken);
        $this->assertSame([500, 'restore_failed'], [$r->status, $r->data()['kind']]);
    }
}

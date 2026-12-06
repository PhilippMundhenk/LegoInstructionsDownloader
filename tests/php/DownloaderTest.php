<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Downloader;
use Studstash\HttpClient;
use Studstash\LegoSource;
use Studstash\Library;
use Studstash\Log;
use Studstash\SetId;
use Studstash\Source;
use Studstash\SourceResult;

final class DownloaderTest extends TestCase
{
    private Library $lib;
    private Log $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->log = new Log("{$this->dir}/studstash.log");
        $this->lib = new Library($this->dir, '/downloads', $this->log);
    }

    private function downloader(?Source $source = null): Downloader
    {
        $http = new HttpClient(5, 0);
        return new Downloader($this->lib, $source ?? new LegoSource($http, SimServer::url()), $http, $this->log);
    }

    private function logText(): string
    {
        return (string) file_get_contents($this->log->file);
    }

    public function testNewSetIsAssembledAndMovedIntoPlace(): void
    {
        $r = $this->downloader()->download(SetId::parse('10001'));
        $this->assertSame(['ok' => true, 'error' => null, 'downloaded' => 8, 'failed' => 0], $r);
        $set = $this->lib->list()[0];
        $this->assertSame('Sample Propeller Plane', $set['title']);
        $this->assertSame('/downloads/sets/lego/10001/10001_Prod.jpg', $set['image']);
        $this->assertSame('/downloads/sets/lego/10001/6000001.png', $set['instructions'][0]['thumb']);
        $this->assertCount(3, $set['instructions']);
        $meta = (string) file_get_contents("{$this->dir}/sets/lego/10001/set.txt");
        $this->assertStringContainsString("source: lego.com\nsource_url: " . SimServer::url() . "/de-de/service/building-instructions/10001\n", $meta);
        $this->assertStringContainsString('added: ' . gmdate('Y-m-d'), $meta);
        $this->assertSame(['10001'], array_values(array_diff(scandir("{$this->dir}/sets/lego"), ['.', '..'])), 'no temporary folder left');
        $this->assertStringContainsString("[lego/10001] completed — 8 ok, 0 failed — 'Sample Propeller Plane'", $this->logText());
    }

    public function testDownloadAgainKeepsTheUsersNameSoldAndAddedDate(): void
    {
        $this->file('10002/name.txt', 'My car');
        $this->file('10002/sold.txt', '2026-01-01');
        $r = $this->downloader()->download(SetId::parse('10002'));
        $this->assertTrue($r['ok']);
        $meta = (string) file_get_contents("{$this->dir}/10002/set.txt");
        $this->assertStringContainsString("name: My car\n", $meta);
        $this->assertStringContainsString("sold: 2026-01-01\n", $meta);
        $this->assertFileExists("{$this->dir}/10002/6000011.pdf");
        $this->assertSame('My car', $this->lib->list()[0]['title']);
    }

    public function testPlaceholderNameIsReplaced(): void
    {
        $this->file('sets/lego/10006/set.txt', "name: Set 10006\ninstruction: old.pdf\n");
        $this->file('sets/lego/10006/old.pdf');
        $this->assertTrue($this->downloader()->download(SetId::parse('10006'))['ok']);
        $meta = (string) file_get_contents("{$this->dir}/sets/lego/10006/set.txt");
        $this->assertStringContainsString("name: Only In Og Title\n", $meta);
        $this->assertStringContainsString("instruction: old.pdf\ninstruction: 6000061.pdf\n", $meta);
    }

    public function testPartialFailureKeepsTheSetAndReports(): void
    {
        $r = $this->downloader()->download(SetId::parse('10003'));
        $this->assertSame(['ok' => false, 'error' => '1 of 5 files failed', 'downloaded' => 4, 'failed' => 1], $r);
        $this->assertStringContainsString('ERROR: ' . SimServer::url() . '/cdn/product-assets/product.bi.core.pdf/6000022.pdf: HTTP 404', $this->logText());
        $this->assertSame('Half Broken Set', $this->lib->list()[0]['title']);
    }

    public function testFailuresLeaveNoSet(): void
    {
        $cases = [
            '10007' => 'all downloads failed',
            '10004' => 'no asset URLs found: set may be retired or the page format changed',
            '99999' => 'HTTP 404',
            '10005' => 'HTTP 500',
            'nanoblock/NBH-1' => 'lego.com only has LEGO sets',
        ];
        foreach ($cases as $id => $error) {
            $r = $this->downloader()->download(SetId::parse((string) $id));
            $this->assertFalse($r['ok'], (string) $id);
            $this->assertStringContainsString($error, (string) $r['error']);
        }
        $this->assertSame([], $this->lib->list());
        $this->assertStringContainsString('[lego/10007] ERROR: all downloads failed', $this->logText());
        $this->assertSame([], array_values(array_diff(scandir("{$this->dir}/sets/lego"), ['.', '..'])));
    }

    public function testMissingDataFolder(): void
    {
        $lib = new Library("{$this->dir}/missing");
        $http = new HttpClient(1, 0);
        $r = (new Downloader($lib, new LegoSource($http, SimServer::url()), $http, $this->log))->download(SetId::parse('10001'));
        $this->assertStringContainsString('does not exist', (string) $r['error']);
    }

    public function testUnwritableDataFolder(): void
    {
        $this->file('sets', 'not a folder');
        $r = $this->downloader()->download(SetId::parse('10001'));
        $this->assertStringContainsString('cannot create', (string) $r['error']);
    }

    public function testTargetThatIsAFileIsNotOverwritten(): void
    {
        $this->file('sets/lego/10002', 'a file in the way');
        $r = $this->downloader()->download(SetId::parse('10002'));
        $this->assertStringContainsString('cannot move the download', (string) $r['error']);
        $this->assertSame('a file in the way', file_get_contents("{$this->dir}/sets/lego/10002"));
    }

    public function testUnwritableExistingSet(): void
    {
        if (self::isRoot()) {
            $this->markTestSkipped('root can write everywhere');
        }
        $this->file('sets/lego/10002/set.txt', "name: x\n");
        chmod("{$this->dir}/sets/lego/10002", 0555);
        $r = $this->downloader()->download(SetId::parse('10002'));
        $this->assertStringContainsString('cannot write', (string) $r['error']);
    }

    public function testSetTxtThatCannotBeReplaced(): void
    {
        mkdir("{$this->dir}/sets/lego/10002/set.txt/blocked", 0777, true);
        $r = $this->downloader()->download(SetId::parse('10002'));
        $this->assertStringContainsString('/set.txt', (string) $r['error']);
    }

    public function testSourceWithoutNameAndPictures(): void
    {
        $source = new class (SimServer::url()) implements Source {
            public function __construct(private string $base)
            {
            }

            public function name(): string
            {
                return 'manual-test';
            }

            public function lookup(SetId $id): SourceResult
            {
                return new SourceResult(null, 'local', [$this->base . '/cdn/product-assets/product.bi.core.pdf/6000001.pdf']);
            }
        };
        $this->assertTrue($this->downloader($source)->download(SetId::parse('custom/my-build'))['ok']);
        $set = $this->lib->list()[0];
        $this->assertSame('custom/my-build', $set['id']);
        $this->assertSame('Set my-build', $set['title']);
        $this->assertNull($set['image']);
        $this->assertStringContainsString('source: manual-test', (string) file_get_contents("{$this->dir}/sets/custom/my-build/set.txt"));
    }
}

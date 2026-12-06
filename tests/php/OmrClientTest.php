<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Config;
use Studstash\HttpClient;
use Studstash\Lock;
use Studstash\Log;
use Studstash\OmrClient;
use Studstash\SetId;
use Studstash\SourceSim\LdrawSim;

final class OmrClientTest extends TestCase
{
    private function omr(?string $base = null): OmrClient
    {
        return new OmrClient($this->dir, new HttpClient(5, 0), $base ?? SimServer::url(), new Log("{$this->dir}/test.log"));
    }

    private static function id(string $raw): SetId
    {
        return SetId::parse($raw) ?? throw new \LogicException($raw);
    }

    public function testNumbers(): void
    {
        $this->assertSame('6080-1', OmrClient::number(self::id('6080')));
        $this->assertSame('6080-2', OmrClient::number(self::id('lego/6080-2')));
        $this->assertNull(OmrClient::number(self::id('nanoblock/nbc-001')));
    }

    public function testListPagesUntilAnEmptyOne(): void
    {
        $omr = $this->omr();
        $this->assertSame(['available' => false, 'fetched' => null, 'sets' => 0, 'running' => false, 'last_error' => null], $omr->status());
        $this->assertNull($omr->find(self::id('10001')));
        $this->assertSame(['ok' => true, 'error' => null, 'sets' => 4], $omr->refreshList());
        $this->assertSame("6080-1\t502\tOld Castle\n10001-1\t501\tSample Propeller Plane\n10002-1\t503\tTiny Car\n10014-1\t505\tForest Cabin\n", file_get_contents("{$this->dir}/ldraw/omr-sets.tsv"));
        $this->assertSame(['omr' => '501', 'name' => 'Sample Propeller Plane'], $omr->find(self::id('lego/10001')));
        $this->assertNull($omr->find(self::id('10013')), 'listed without a model');
        $this->assertNull($omr->find(self::id('nanoblock/x')));
        $status = $omr->status();
        $this->assertSame([true, 4, false, null], [$status['available'], $status['sets'], $status['running'], $status['last_error']]);
        $this->assertSame(SimServer::url() . '/omr/sets/501', $omr->pageUrl('501'));
    }

    public function testParseListSkipsOtherRows(): void
    {
        $html = '<tr><td>header</td></tr>'
            . '<tr><td wire:key="x.column.number"><a href="/omr/sets/7"><div>not-a-number</div></a></td></tr>'
            . '<tr><td wire:key="x.column.number"><a href="/omr/sets/8"><div>123-1</div></a></td><td wire:key="x.column.name"><a href="/omr/sets/8"><div>A &amp; B&#9;C</div></a></td></tr>';
        $this->assertSame(['123-1' => ['8', 'A & B C']], OmrClient::parseList($html));
    }

    public function testFailedListKeepsTheOldOne(): void
    {
        $this->omr()->refreshList();
        $r = $this->omr(SimServer::url() . '/nothing')->refreshList();
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('HTTP 404', (string) $r['error']);
        $status = $this->omr()->status();
        $this->assertSame([true, 4], [$status['available'], $status['sets']]);
        $this->assertStringContainsString('HTTP 404', (string) $status['last_error']);
        // a page that has no table at all
        $r = $this->omr(SimServer::url() . '/omr/sets/501?')->refreshList();
        $this->assertFalse($r['ok']);
    }

    public function testAnEmptyListIsAFailure(): void
    {
        $sim = SimServer::url();
        $empty = new class (5, 0) extends HttpClient {
            public function get(string $url): array
            {
                return ['status' => 200, 'body' => '<html></html>', 'error' => ''];
            }
        };
        $r = (new OmrClient($this->dir, $empty, $sim))->refreshList();
        $this->assertSame('The LDraw model list had no sets; the page may have changed', $r['error']);
    }

    public function testBusyAndUnwritable(): void
    {
        $lock = Lock::acquire($this->dir, 'ldraw-omr', false);
        mkdir("{$this->dir}/ldraw");
        file_put_contents("{$this->dir}/ldraw/omr.txt", "state: running\n");
        $this->assertTrue($this->omr()->status()['running']);
        $this->assertSame('The list of LDraw models is already being fetched', $this->omr()->refreshList()['error']);
        $lock->release();
        $this->assertFalse($this->omr()->status()['running']);
        if (!self::isRoot()) {
            mkdir("{$this->dir}/ro", 0555);
            $r = (new OmrClient("{$this->dir}/ro", new HttpClient(5, 0), SimServer::url()))->refreshList();
            $this->assertStringContainsString('Cannot create the ldraw folder', (string) $r['error']);
        }
    }

    public function testFetchTheMainModelWithItsColours(): void
    {
        $omr = $this->omr();
        $this->assertSame('not_in_omr', $omr->fetch(self::id('10001'))['kind'], 'no list yet');
        $omr->refreshList();
        $r = $omr->fetch(self::id('10001'));
        $this->assertTrue($r['ok']);
        $this->assertSame('10001-1.mpd', $r['file']);
        $this->assertSame(LdrawSim::packedModel('10001', 2), $r['model']);
        $this->assertSame(LdrawSim::COLOURS, $r['colours']);
        $this->assertSame(SimServer::url() . '/omr/sets/501', $r['url']);
        $this->assertSame('not_in_omr', $omr->fetch(self::id('10013'))['kind']);
        $this->assertSame('omr_changed', $omr->fetch(self::id('10002'))['kind'], 'the page names no model');
        $r = $omr->fetch(self::id('10014'));
        $this->assertSame('network', $r['kind']);
        $this->assertStringContainsString('HTTP 500', (string) $r['error']);
    }

    public function testFetchRefusesWhatIsNotAModel(): void
    {
        file_put_contents("{$this->dir}/list.tsv", '');
        mkdir("{$this->dir}/ldraw");
        file_put_contents("{$this->dir}/ldraw/omr-sets.tsv", "1-1\t1\tA\n2-1\t2\tB\n3-1\t3\tC\n");
        $page = static fn (int $m): string => "mountAction('downloadModel', JSON.parse('{\\u0022model\\u0022:$m}')";
        $answers = [
            '/omr/sets/1' => [200, $page(11)], '/webgl/omr/11' => [200, '{"a.mpd": "data:text/plain;base64,' . base64_encode("0 no parts\n") . '", "x": 5, "b.txt": "http://x"}'],
            '/omr/sets/2' => [200, $page(12)], '/webgl/omr/12' => [200, 'not json'],
            '/omr/sets/3' => [404, ''],
        ];
        $http = new class ($answers) extends HttpClient {
            public function __construct(private readonly array $answers)
            {
                parent::__construct(5, 0);
            }

            public function get(string $url): array
            {
                [$status, $body] = $this->answers[(string) parse_url($url, PHP_URL_PATH)];
                return ['status' => $status, 'body' => $body, 'error' => ''];
            }
        };
        $omr = new OmrClient($this->dir, $http, 'http://omr.example');
        $this->assertSame('omr_changed', $omr->fetch(self::id('1'))['kind']);
        $this->assertSame('omr_changed', $omr->fetch(self::id('2'))['kind']);
        $r = $omr->fetch(self::id('3'));
        $this->assertSame(['network', 'Cannot reach http://omr.example/omr/sets/3 (HTTP 404)'], [$r['kind'], $r['error']]);
    }

    public function testFromConfig(): void
    {
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_LDRAW_OMR_BASE_URL' => 'http://omr.example']);
        $this->assertSame('http://omr.example/omr/sets/5', OmrClient::fromConfig($config)->pageUrl('5'));
    }
}

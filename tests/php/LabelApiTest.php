<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Bins;
use Studstash\BinsPage;
use Studstash\Catalog;
use Studstash\Config;
use Studstash\I18n;
use Studstash\LabelApi;
use Studstash\LabelerClient;
use Studstash\Labels;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\PartsLibrary;
use Studstash\Response;
use Studstash\SetPage;

final class LabelApiTest extends TestCase
{
    use LabelFixture;
    use CatalogFixture;

    private const OK = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];
    private const ADVANCED = [Mode::COOKIE => 'advanced'];

    private function api(Labels $labels, ?Mode $mode = null): LabelApi
    {
        return new LabelApi($labels, new Library($this->dir), new Catalog($this->dir), new LabelerClient($labels, 5), $mode, new Log("{$this->dir}/test.log"));
    }

    private static function on(string $path = '/labeler'): Labels
    {
        return new Labels(true, SimServer::url() . $path);
    }

    private function print(Labels $labels, array $post, ?Mode $mode = null, array $cookie = []): Response
    {
        return $this->api($labels, $mode)->handle('POST', 'print', [], $post, self::OK, $cookie);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->file('sets/lego/10001/set.txt', "name: Plane\n");
        (new Bins($this->dir))->create('Red', 'Shelf 2');
        (new Bins($this->dir))->create('Blue');
    }

    public function testEverythingIsGoneWhileSwitchedOff(): void
    {
        $off = new Labels(false, SimServer::url() . '/labeler');
        foreach (['label', 'status', 'sheet', 'print'] as $action) {
            $this->assertSame(404, $this->api($off)->handle('GET', $action, ['bins' => 'all'], [], self::OK)->status, $action);
        }
    }

    public function testLabelStatusAndSheet(): void
    {
        $api = $this->api(self::on());
        $this->assertSame(['title' => 'Red', 'lines' => ['Shelf 2'], 'image' => null], $api->handle('GET', 'label', ['bin' => 'red'], [], [])->data()['label']);
        $this->assertSame('#10001', $api->handle('GET', 'label', ['set' => 'lego/10001'], [], [])->data()['label']['title']);
        $this->assertSame(404, $api->handle('GET', 'label', ['bin' => '../x'], [], [])->status);
        $this->assertSame(404, $api->handle('GET', 'label', [], [], [])->status);
        $status = $api->handle('GET', 'status', [], [], [])->data();
        $this->assertSame([true, true, 76], [$status['can_print'], $status['printer']['ready'], $status['printer']['tape_px']]);
        $this->assertSame(['ok' => true, 'can_print' => false, 'printer' => null], $this->api(new Labels(true))->handle('GET', 'status', [], [], [])->data());

        $r = $api->handle('GET', 'sheet', ['bins' => 'all', 'sets' => 'lego/10001,lego/99999'], [], []);
        $this->assertSame([200, 'application/pdf'], [$r->status, $r->contentType]);
        $this->assertSame(['Content-Disposition: attachment; filename="studstash-labels.pdf"'], $r->headers);
        $this->assertSame(3, substr_count($r->body, ' re S'), 'two bins and one set');
        $this->assertSame(1, substr_count($api->handle('GET', 'sheet', ['bins' => 'blue'], [], [])->body, ' re S'));
        $this->assertSame(404, $api->handle('GET', 'sheet', ['bins' => 'nope'], [], [])->status);
        $this->assertSame(404, $api->handle('GET', 'sheet', [], [], [])->status);
        $many = implode(',', array_fill(0, LabelApi::MAX_SHEET + 1, 'red'));
        $this->assertSame(400, $api->handle('GET', 'sheet', ['bins' => $many], [], [])->status);
        $this->assertSame(404, $api->handle('GET', 'nope', [], [], [])->status);
    }

    public function testPrintRefusals(): void
    {
        $png = base64_encode(self::png(100, 76));
        $this->assertSame(405, $this->api(self::on())->handle('GET', 'print', [], [], self::OK)->status);
        $this->assertSame(403, $this->api(self::on())->handle('POST', 'print', [], ['png' => $png], ['HTTP_HOST' => 'x'])->status);
        $this->assertSame(403, $this->api(self::on())->handle('POST', 'print', [], ['png' => $png], self::OK + ['HTTP_ORIGIN' => 'https://evil.example'])->status);
        $r = $this->print(self::on(), ['png' => $png], new Mode(''));
        $this->assertSame([403, 'simple_mode'], [$r->status, $r->data()['kind']]);
        $this->assertSame([409, 'no_printer'], [($r = $this->print(new Labels(true), ['png' => $png]))->status, $r->data()['kind']]);
        $this->assertSame(400, $this->print(self::on(), ['png' => base64_encode('GIF89a')])->status);
        $this->assertSame(400, $this->print(self::on(), ['png' => '%%%'])->status);
        foreach (['0', '51', 'x', '-1'] as $copies) {
            $this->assertSame(400, $this->print(self::on(), ['png' => $png, 'copies' => $copies])->status, $copies);
        }
    }

    public function testPrintThroughTheLabeler(): void
    {
        $png = 'data:image/png;base64,' . base64_encode(self::png(100, 76));
        $this->assertSame(['ok' => true, 'error' => null], $this->print(self::on(), ['png' => $png, 'copies' => '2'], new Mode(''), self::ADVANCED)->data());
        $r = $this->print(self::on('/labeler-jam'), ['png' => $png]);
        $this->assertSame([502, 'Cutter jammed'], [$r->status, $r->data()['error']]);
        $log = (string) file_get_contents("{$this->dir}/test.log");
        $this->assertStringContainsString('[labels] printed 2 label(s)', $log);
        $this->assertStringContainsString('[labels] printing failed: Cutter jammed', $log);
    }

    public function testFromConfig(): void
    {
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_LOG_FILE' => "{$this->dir}/app.log", 'STUDSTASH_LABELER_ENABLED' => '1']);
        $this->assertSame(200, LabelApi::fromConfig($config)->handle('GET', 'label', ['bin' => 'red'], [], [])->status);
    }

    public function testLabelUiOnlyWhenSwitchedOnAndInAdvancedMode(): void
    {
        $this->installCatalog();
        $set = fn (?Labels $labels, array $cookie): string => SetPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('en'), $cookie, '1', 'lego/10001', new Mode(''), $labels)[1];
        $bins = fn (?Labels $labels, array $cookie): string => BinsPage::render(new PartsLibrary(new Library($this->dir), new Catalog($this->dir)), new Catalog($this->dir), new I18n('en'), $cookie, '1', $this->dir, new Mode(''), '', $labels);
        foreach ([[null, self::ADVANCED], [new Labels(false), self::ADVANCED], [self::on(), []]] as [$labels, $cookie]) {
            foreach ([$set($labels, $cookie), $bins($labels, $cookie)] as $html) {
                $this->assertStringNotContainsString('data-label-kind', $html);
                $this->assertStringNotContainsString('label-dialog', $html);
                $this->assertStringNotContainsString('js/labels.js', $html);
            }
        }
        $html = $set(self::on(), self::ADVANCED);
        $this->assertStringContainsString('data-label-kind="set" data-label-value="lego/10001"', $html);
        $this->assertStringContainsString('id="label-dialog"', $html);
        $this->assertStringContainsString('js/labels.js', $html);
        $this->assertStringContainsString('"labels.no_printer":"No label printer is set up.', $html);
        $html = $bins(new Labels(true), self::ADVANCED);
        $this->assertStringContainsString('data-label-kind="bin" data-label-value="red"', $html);
        $this->assertStringContainsString('label-api.php?action=sheet&amp;bins=all', $html);
    }
}

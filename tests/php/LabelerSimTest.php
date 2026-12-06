<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\SourceSim\LabelerSim;
use Studstash\SourceSim\Simulator;

final class LabelerSimTest extends TestCase
{
    use LabelFixture;

    private function sim(): LabelerSim
    {
        return new LabelerSim("{$this->dir}/last.json");
    }

    private function print(string $prefix, mixed $body, array $headers = []): array
    {
        return $this->sim()->handle('POST', "/$prefix/api.php?action=print", is_string($body) ? $body : (string) json_encode($body), $headers);
    }

    public function testStatusOfTheVariants(): void
    {
        [$status, $type, $body] = $this->sim()->handle('GET', '/labeler/api.php?action=status');
        $this->assertSame([200, 'application/json'], [$status, $type]);
        $this->assertSame(['ready' => true, 'tape_px' => 76], array_intersect_key(json_decode($body, true)['printer'], ['ready' => 1, 'tape_px' => 1]));
        $this->assertSame('Cover open', json_decode($this->sim()->handle('GET', '/labeler-busy/api.php?action=status')[2], true)['printer']['message']);
        $this->assertSame(401, $this->sim()->handle('GET', '/labeler-token/api.php?action=status')[0]);
        $this->assertSame(200, $this->sim()->handle('GET', '/labeler-token/api.php?action=status', '', ['Authorization' => 'Bearer sim-token'])[0]);
        $this->assertSame(400, $this->sim()->handle('GET', '/labeler/api.php?action=status&printer=ql')[0]);
        $this->assertSame(200, $this->sim()->handle('GET', '/labeler/api.php?action=status&printer=pt')[0]);
        $this->assertSame(405, $this->sim()->handle('POST', '/labeler/api.php?action=status')[0]);
        $this->assertSame(405, $this->sim()->handle('GET', '/labeler/api.php?action=print')[0]);
        $this->assertSame(404, $this->sim()->handle('GET', '/labeler/api.php?action=nope')[0]);
        $this->assertNull($this->sim()->handle('GET', '/other/api.php'));
    }

    public function testPrint(): void
    {
        $this->assertSame('{}', $this->sim()->handle('GET', '/labeler/last')[2]);
        [$status, , $body] = $this->print('labeler', ['png' => 'data:image/png;base64,' . base64_encode(self::png(120, 76)), 'copies' => 2]);
        $this->assertSame(200, $status);
        $this->assertSame([120, 76, 2], [json_decode($body, true)['width_px'], json_decode($body, true)['height_px'], json_decode($body, true)['copies']]);
        $this->assertSame(76, json_decode($this->sim()->handle('GET', '/labeler/last')[2], true)['height_px']);
        $this->assertSame(400, $this->print('labeler', ['png' => base64_encode(self::png(10, 77))])[0], 'higher than the tape');
        $this->assertSame(400, $this->print('labeler', 'not json')[0]);
        $this->assertSame(400, $this->print('labeler', ['png' => base64_encode('GIF89a')])[0]);
        $this->assertSame(503, $this->print('labeler-busy', ['png' => base64_encode(self::png(10, 10))])[0]);
        $this->assertSame(502, $this->print('labeler-jam', ['png' => base64_encode(self::png(10, 10))])[0]);
    }

    public function testThroughTheSimulator(): void
    {
        $sim = new Simulator(dirname(__DIR__, 2) . '/tools/source-sim/sets.json');
        $this->assertSame(200, $sim->handle('GET', '/labeler/api.php?action=status', 'http://sim')[0]);
        $this->assertSame(405, $sim->handle('POST', '/de-de/service/building-instructions/10001', 'http://sim')[0]);
        $this->assertSame(200, (new LabelerSim())->handle('GET', '/labeler/last')[0]);
    }
}

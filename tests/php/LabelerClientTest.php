<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\LabelerClient;
use Studstash\Labels;

final class LabelerClientTest extends TestCase
{
    use LabelFixture;

    private static function client(string $path, string $token = '', string $printer = ''): LabelerClient
    {
        return new LabelerClient(new Labels(true, SimServer::url() . $path, $token, $printer), 5);
    }

    public function testStatus(): void
    {
        $this->assertSame(['ok' => true, 'ready' => true, 'tape_px' => 76, 'dpi' => 180, 'model' => 'PT-P700', 'message' => ''], self::client('/labeler')->status());
        $busy = self::client('/labeler-busy')->status();
        $this->assertSame([true, false, 'Cover open'], [$busy['ok'], $busy['ready'], $busy['message']]);
        $this->assertSame('The label printer refused the access token (labeler.token)', self::client('/labeler-token')->status()['message']);
        $this->assertTrue(self::client('/labeler-token', 'sim-token')->status()['ready']);
        $this->assertSame('Unknown printer', self::client('/labeler', '', 'ql')->status()['message']);
        $this->assertTrue(self::client('/labeler', '', 'pt')->status()['ok']);
        $this->assertSame('The label printer answered HTTP 404', self::client('/nothing')->status()['message']);
        $down = (new LabelerClient(new Labels(true, 'http://127.0.0.1:9'), 2))->status();
        $this->assertFalse($down['ok']);
        $this->assertStringStartsWith('The label printer cannot be reached: ', $down['message']);
    }

    public function testPrint(): void
    {
        $this->assertSame(['ok' => true, 'status' => 200, 'error' => null], self::client('/labeler')->print(self::png(200, 76), 3));
        $this->assertSame(3, json_decode((string) file_get_contents(SimServer::url() . '/labeler/last'), true)['copies']);
        $this->assertSame(['ok' => false, 'status' => 502, 'error' => 'Cutter jammed'], self::client('/labeler-jam')->print(self::png(20, 20), 1));
        $this->assertSame(503, self::client('/labeler-busy')->print(self::png(20, 20), 1)['status']);
        $this->assertSame('The label is 90 px high, the tape takes 76 px', self::client('/labeler')->print(self::png(20, 90), 1)['error']);
    }
}

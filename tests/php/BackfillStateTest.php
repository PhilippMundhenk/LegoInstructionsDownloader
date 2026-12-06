<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\BackfillState;

final class BackfillStateTest extends TestCase
{
    public function testRoundTripAndCounts(): void
    {
        $state = new BackfillState("{$this->dir}/backfill.tsv");
        $this->assertSame([], $state->read());
        $this->assertSame(['done' => 0, 'missing' => 0, 'error' => 0], $state->counts());
        $rows = [
            'lego/6080' => ['status' => 'done', 'date' => '2026-12-06', 'attempts' => 0, 'note' => 'lego.com'],
            'lego/6083' => ['status' => 'missing', 'date' => '2026-12-06', 'attempts' => 0, 'note' => "a\tb\nc"],
            'lego/99999' => ['status' => 'error', 'date' => '2026-12-06', 'attempts' => 2, 'note' => str_repeat('x', 300)],
        ];
        $this->assertTrue($state->write($rows));
        $read = $state->read();
        $this->assertSame(['lego/6080', 'lego/6083', 'lego/99999'], array_keys($read));
        $this->assertSame('a b c', $read['lego/6083']['note'], 'no tabs or line breaks in a note');
        $this->assertSame(200, mb_strlen($read['lego/99999']['note']));
        $this->assertSame(2, $read['lego/99999']['attempts']);
        $this->assertSame(['done' => 1, 'missing' => 1, 'error' => 1], $state->counts());
        $this->assertStringStartsWith("id\tstatus\tdate\tattempts\tnote\n", (string) file_get_contents("{$this->dir}/backfill.tsv"));
    }

    public function testLinesThatAreNoRowsAreIgnored(): void
    {
        $this->file('backfill.tsv', "id\tstatus\tdate\tattempts\tnote\n../x\tdone\t2026-01-01\t0\t\nlego/1\tweird\t2026-01-01\t0\t\nlego/2\tdone\nlego/3\tdone\t2026-01-01\t0\n");
        $rows = (new BackfillState("{$this->dir}/backfill.tsv"))->read();
        $this->assertSame(['lego/3'], array_keys($rows));
        $this->assertSame('', $rows['lego/3']['note']);
    }
}

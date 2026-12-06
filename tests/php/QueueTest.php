<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Log;
use Studstash\Progress;
use Studstash\Queue;
use Studstash\SetId;

final class QueueTest extends TestCase
{
    private function queue(): Queue
    {
        return new Queue($this->dir, new Log("{$this->dir}/studstash.log"));
    }

    public function testEnqueueValidatesAndDeduplicates(): void
    {
        $q = $this->queue();
        $a = $q->enqueue('10001', 'add', '', 1000);
        $this->assertTrue($a['ok']);
        $this->assertFalse($a['duplicate']);
        $this->assertMatchesRegularExpression('/^\d{14}-[0-9a-f]{6}$/', (string) $a['id']);
        $again = $q->enqueue('lego/10001', 'import');
        $this->assertSame([true, $a['id']], [$again['duplicate'], $again['id']]);
        foreach ([['../etc', 'add', ''], ['10002', 'bogus', ''], ['10002', 'add', 'x y; rm']] as [$set, $origin, $source]) {
            $bad = $q->enqueue($set, $origin, $source);
            $this->assertFalse($bad['ok'], "$set $origin $source");
        }
        $this->assertCount(1, $q->all());
        $text = (string) file_get_contents("{$this->dir}/queue/{$a['id']}.txt");
        $this->assertStringContainsString("set: lego/10001\norigin: add\nsource: \nstate: queued\nquantity: 1\nattempts: 0\n", $text);
        $this->assertStringContainsString('[lego/10001] queued (add)', (string) file_get_contents("{$this->dir}/studstash.log"));
    }

    public function testEnqueueFailsWithoutAFolder(): void
    {
        $this->file('blocker', 'a file where the data folder should be');
        $r = (new Queue("{$this->dir}/blocker/data"))->enqueue('10001', 'add');
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('Cannot create the queue folder', (string) $r['error']);
    }

    public function testClaimRunsJobsInOrderWhenDue(): void
    {
        $q = $this->queue();
        $first = $q->enqueue('10001', 'add', '', 1000)['id'];
        $second = $q->enqueue('10002', 'add', 'lego.com', 1001)['id'];
        $late = $q->enqueue('10003', 'add', '', 5000)['id'];
        $this->assertNull($q->claim(10));
        $this->assertSame(990, $q->waitSeconds(10));
        $job = $q->claim(2000);
        $this->assertSame([$first, 'running'], [$job['id'], $job['state']]);
        $this->assertTrue($q->pending());
        $this->assertSame($second, $q->claim(2000)['id']);
        $this->assertNull($q->claim(2000), 'the third is not due');
        $this->assertSame(3000, $q->waitSeconds(2000));
        $this->assertSame('lego.com', $q->get($second)['source']);
        $this->assertNotNull($q->get($late));
    }

    public function testFinishRetriesWithBackoffThenFails(): void
    {
        $q = $this->queue();
        $id = $q->enqueue('10001', 'add')['id'];
        foreach (Queue::BACKOFF as $i => $seconds) {
            $q->claim(PHP_INT_MAX);
            $this->assertSame('queued', $q->finish($id, false, '', 'HTTP 500', true, 100));
            $job = $q->get($id);
            $this->assertSame([$i + 1, 100 + $seconds, 'HTTP 500'], [$job['attempts'], $job['next_at'], $job['error']]);
        }
        $q->claim(PHP_INT_MAX);
        $this->assertSame('failed', $q->finish($id, false, '', 'HTTP 500', true, 100));
        $this->assertSame(5, $q->get($id)['attempts']);
        $this->assertFalse($q->pending());
        $this->assertSame('gone', $q->finish('20260101000000-abcdef', true, 'ok', ''));
        $this->assertStringContainsString('queue: failed after 5 attempts: HTTP 500', (string) file_get_contents("{$this->dir}/studstash.log"));
    }

    public function testFinishFailsAtOnceWhenAskedAndSucceeds(): void
    {
        $q = $this->queue();
        $a = $q->enqueue('10001', 'add')['id'];
        $b = $q->enqueue('10002', 'add')['id'];
        $this->assertSame('failed', $q->finish($a, false, '', 'no source knows this set', false));
        $this->assertSame('done', $q->finish($b, true, 'no_instructions', ''));
        $this->assertSame(['done', 'no_instructions', 1], [$q->get($b)['state'], $q->get($b)['result'], $q->get($b)['attempts']]);
    }

    public function testRecoverRetryRemoveAndStatus(): void
    {
        $q = $this->queue();
        $a = $q->enqueue('10001', 'add', '', 1000)['id'];
        $b = $q->enqueue('10002', 'add', '', 1001)['id'];
        $c = $q->enqueue('10003', 'add', '', 1002)['id'];
        $q->claim();
        $this->assertSame(1, $q->recover());
        $this->assertSame('queued', $q->get($a)['state']);
        $q->finish($a, false, '', 'boom', false);
        $q->finish($b, true, 'ok', '');
        $status = $q->status();
        $this->assertSame(['queued' => 1, 'running' => 0, 'done' => 1, 'failed' => 1], $status['counts']);
        $this->assertSame([$c, $a, $b], array_column($status['jobs'], 'id'), 'waiting first, then failed, then done');
        $this->assertFalse($status['running']);
        $this->assertCount(1, $q->status(1)['jobs']);
        // a failed job is not put back while its set waits in another job
        $dup = $q->enqueue('10001', 'add')['id'];
        $this->assertSame(0, $q->retry($a));
        $this->assertSame(1, $q->remove($dup));
        $this->assertSame(1, $q->retry('all'));
        $this->assertSame(['queued', 0, ''], [$q->get($a)['state'], $q->get($a)['attempts'], $q->get($a)['error']]);
        $this->assertSame(0, $q->remove($a . 'x'));
        $this->assertSame(1, $q->remove($c));
        $q->claim();
        $this->assertSame(0, $q->remove($a), 'a running job cannot be removed');
        $this->assertSame(1, $q->remove('finished'));
        $this->assertNull($q->get('../x'));
    }

    public function testOneEntryPerSet(): void
    {
        $q = $this->queue();
        $old = $q->enqueue('10001', 'add', '', 1000)['id'];
        $q->finish($old, false, '', 'HTTP 500', false);
        $new = $q->enqueue('10001', 'add', '', 2000)['id'];
        $status = $q->status();
        $this->assertSame([$new], array_column($status['jobs'], 'id'), 'the waiting job hides the failed one');
        $this->assertSame(['queued' => 1, 'running' => 0, 'done' => 0, 'failed' => 0], $status['counts']);
        $q->finish($new, true, 'ok', '');
        $this->assertNull($q->get($old), 'a success removes the older failed job of the set');
        $this->assertCount(1, $q->all());
        // two finished jobs of one set (from an older version): the newer one shows
        $q->finish((string) $q->enqueue('10002', 'add', '', 3000)['id'], false, '', 'x', false);
        $this->assertSame(1, $q->status()['counts']['failed']);
    }

    public function testDropSetKeepsRunningJobs(): void
    {
        $q = $this->queue();
        $a = $q->enqueue('10001', 'add', '', 1000)['id'];
        $q->enqueue('10002', 'add', '', 1001);
        $q->finish($a, false, '', 'x', false);
        $b = $q->enqueue('10001', 'add', '', 1002)['id'];
        $this->assertSame(2, $q->dropSet('lego/10001'));
        $this->assertNull($q->get($b));
        $q->claim();
        $this->assertSame(0, $q->dropSet('lego/10002'), 'a running job finishes first');
    }

    public function testReasonsInPlainWords(): void
    {
        $job = fn (string $state, string $error = '', string $result = '', int $attempts = 0): array => ['state' => $state, 'error' => $error, 'result' => $result, 'attempts' => $attempts];
        $this->assertSame('running', Queue::reason($job('running')));
        $this->assertSame('done', Queue::reason($job('done', '', 'ok')));
        $this->assertSame('no_instructions', Queue::reason($job('done', '', 'no_instructions')));
        $this->assertSame('waiting', Queue::reason($job('queued')));
        $this->assertSame('retry', Queue::reason($job('queued', 'HTTP 500', '', 1)));
        $this->assertSame('unreachable', Queue::reason($job('failed', 'HTTP 503')));
        $this->assertSame('no_instructions', Queue::reason($job('failed', 'no asset URLs found: set may be retired')));
        $this->assertSame('unknown', Queue::reason($job('failed', 'no source knows this set')));
        $this->assertSame('partial', Queue::reason($job('failed', '2 of 5 files failed')));
        $this->assertSame('failed', Queue::reason($job('failed', 'boom')));
    }

    public function testPruneAndBrokenFiles(): void
    {
        $q = $this->queue();
        $a = $q->enqueue('10001', 'add')['id'];
        $b = $q->enqueue('10002', 'add')['id'];
        $q->finish($a, true, 'ok', '');
        $q->finish($b, false, '', 'x', false);
        $this->file('queue/notes.txt', 'ignored');
        $this->file('queue/20260101000000-abcdef.txt', "set: ../bad\nstate: queued\n");
        $this->file('queue/20260101000001-abcdef.txt', "set: lego/1\nstate: weird\n");
        $this->assertCount(2, $q->all());
        $this->assertSame(0, $q->prune());
        $this->assertSame(1, $q->prune(time() + Queue::KEEP_DONE + 5));
        $this->assertSame(1, $q->prune(time() + Queue::KEEP_FAILED + 5));
        $this->assertSame([], $q->all());
    }

    public function testTransientErrors(): void
    {
        foreach (['failed to fetch x (HTTP 500)', 'Could not resolve host: x', 'x (Connection refused)', 'Operation timed out', 'HTTP 429'] as $e) {
            $this->assertTrue(Queue::transient($e), $e);
        }
        $this->assertFalse(Queue::transient('failed to fetch x (HTTP 404)'));
    }

    public function testSpawnWorkerStartsAnotherProcess(): void
    {
        $this->assertTrue(Queue::spawnWorker($this->dir . '/does-not-exist'));
    }

    public function testProgressFiles(): void
    {
        $id = SetId::parse('10001') ?? $this->fail();
        $this->assertNull(Progress::read($this->dir, $id));
        Progress::write($this->dir, $id, 'files', 2, 5);
        $this->assertFileExists("{$this->dir}/cache/progress/lego-10001.txt");
        $this->assertSame(['phase' => 'files', 'done' => 2, 'total' => 5], Progress::read($this->dir, $id));
        $this->assertNull(Progress::read($this->dir, $id, time() + Progress::STALE + 5), 'a download that died');
        Progress::clear($this->dir, $id);
        $this->assertNull(Progress::read($this->dir, $id));
        $this->file('blocker', 'file');
        Progress::write("{$this->dir}/blocker", $id, 'files', 1, 1);
        $this->assertFileDoesNotExist("{$this->dir}/blocker/cache");
    }
}

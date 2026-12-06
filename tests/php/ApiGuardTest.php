<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\ApiGuard;
use Studstash\Log;
use Studstash\Response;

final class ApiGuardTest extends TestCase
{
    public function testAnswersPassThrough(): void
    {
        $this->assertSame(201, ApiGuard::run(fn (): Response => Response::json(201, ['ok' => true]))->status);
    }

    public function testEveryFailureBecomesJsonAndALogLine(): void
    {
        $log = new Log("{$this->dir}/test.log");
        foreach ([new \RuntimeException('disk full'), new \Error('Call to undefined function iconv()'), new \TypeError('wrong type')] as $e) {
            $r = ApiGuard::run(function () use ($e): Response {
                throw $e;
            }, $log);
            $this->assertSame([500, 'application/json'], [$r->status, $r->contentType]);
            $this->assertSame(['ok' => false, 'error' => sprintf(ApiGuard::MESSAGE, $e->getMessage()), 'kind' => 'server_error'], $r->data());
        }
        $text = (string) file_get_contents("{$this->dir}/test.log");
        $this->assertStringContainsString('[api] ERROR: Error: Call to undefined function iconv() (ApiGuardTest.php:', $text);
        $this->assertStringContainsString('ERROR: RuntimeException: disk full', $text);
    }

    public function testWithoutALogTheConfigurationsLogIsUsed(): void
    {
        $previous = getenv('STUDSTASH_DATA_DIR');
        putenv("STUDSTASH_DATA_DIR={$this->dir}");
        putenv("STUDSTASH_LOG_FILE={$this->dir}/app.log");
        try {
            $r = ApiGuard::run(fn (): Response => throw new \LogicException('boom'));
        } finally {
            putenv($previous === false ? 'STUDSTASH_DATA_DIR' : "STUDSTASH_DATA_DIR=$previous");
            putenv('STUDSTASH_LOG_FILE');
        }
        $this->assertSame(500, $r->status);
        $this->assertStringContainsString('LogicException: boom', (string) file_get_contents("{$this->dir}/app.log"));
    }

    public function testSendWritesTheBody(): void
    {
        $sent = [];
        ob_start();
        ApiGuard::send(new Response(418, '{"ok":true}', 'application/json', ['X-Test: 1']), function (string $line, bool $replace, int $code) use (&$sent): void {
            $sent[] = [$line, $replace, $code];
        });
        $this->assertSame('{"ok":true}', ob_get_clean());
        $this->assertSame([['Content-Type: application/json', true, 418], ['X-Content-Type-Options: nosniff', true, 0], ['Cache-Control: no-store', true, 0], ['X-Test: 1', false, 0]], $sent);
    }
}

<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Config;
use Studstash\Mode;

final class ModeTest extends TestCase
{
    public function testWithoutPin(): void
    {
        $mode = new Mode('');
        $this->assertFalse($mode->hasPin());
        $this->assertFalse($mode->advanced([]));
        $this->assertFalse($mode->advanced([Mode::COOKIE => 'simple']));
        $this->assertFalse($mode->advanced([Mode::COOKIE => ['advanced']]));
        $this->assertTrue($mode->advanced([Mode::COOKIE => 'advanced']));
        $this->assertTrue($mode->pinMatches('anything'));
        $this->assertSame('studstash_mode=advanced; Path=/; Max-Age=31536000; SameSite=Strict; HttpOnly', $mode->setCookie(true));
        $this->assertStringStartsWith('studstash_mode=simple;', $mode->setCookie(false));
    }

    public function testWithPin(): void
    {
        $mode = new Mode('2468');
        $this->assertTrue($mode->hasPin());
        $this->assertFalse($mode->advanced([Mode::COOKIE => 'advanced']), 'the plain cookie does not count');
        $this->assertMatchesRegularExpression('/^advanced\.[0-9a-f]{64}$/', $mode->cookieValue());
        $this->assertTrue($mode->advanced([Mode::COOKIE => $mode->cookieValue()]));
        $this->assertFalse((new Mode('9999'))->advanced([Mode::COOKIE => $mode->cookieValue()]), 'a new PIN invalidates the cookie');
        $this->assertTrue($mode->pinMatches(' 2468 '));
        $this->assertFalse($mode->pinMatches('2469'));
        $this->assertFalse($mode->pinMatches(''));
    }

    public function testFromConfigAndEnvironment(): void
    {
        $this->assertFalse(Mode::fromConfig(Config::load(['STUDSTASH_DATA_DIR' => $this->dir]))->hasPin());
        $this->assertTrue(Mode::fromConfig(Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_ADMIN_PIN' => '12']))->pinMatches('12'));
        file_put_contents("{$this->dir}/config.json", '{"admin": {"pin": 1357}}');
        $this->assertTrue(Mode::fromConfig(Config::load(['STUDSTASH_DATA_DIR' => $this->dir]))->pinMatches('1357'), 'a PIN written as a number');
    }
}

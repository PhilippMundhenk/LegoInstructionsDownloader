<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\BrickInstructionsSource;
use Studstash\HttpClient;
use Studstash\SetId;
use Studstash\SourceException;

final class BrickInstructionsSourceTest extends TestCase
{
    private function source(int $delay = 0, ?string $base = null): BrickInstructionsSource
    {
        return new BrickInstructionsSource(new HttpClient(5, 0), $base ?? SimServer::url(), $delay);
    }

    public function testListsTheScansInPageOrder(): void
    {
        $found = $this->source(7)->lookup(SetId::parse('6082-1'));
        $this->assertSame('brickinstructions.com', $this->source()->name());
        $this->assertSame('brickinstructions.com', $found->source);
        $this->assertSame('Old Windmill', $found->name);
        $this->assertSame(SimServer::url() . '/lego_instructions/set/6082', $found->pageUrl);
        $base = SimServer::url() . '/instructions/06000/6082';
        $this->assertSame(["$base/001.jpg", "$base/002.jpg", "$base/003.jpg"], $found->scans);
        $this->assertSame([], $found->assets);
        $this->assertSame(7, $found->delayMs);
        $this->assertTrue($found->hasInstructions());
    }

    public function testFailures(): void
    {
        $cases = [
            '99999' => 'failed to fetch ' . SimServer::url() . '/lego_instructions/set/99999 (HTTP 404)',
            '6091' => '(HTTP 503)',
            '6092' => 'no page scans on',
            'nanoblock/NBH-1' => 'only has LEGO sets',
        ];
        foreach ($cases as $id => $why) {
            try {
                $this->source()->lookup(SetId::parse((string) $id));
                $this->fail("no exception for $id");
            } catch (SourceException $e) {
                $this->assertStringContainsString($why, $e->getMessage(), (string) $id);
            }
        }
        $this->expectException(SourceException::class);
        $this->expectExceptionMessageMatches('/\((?!HTTP)[^)]+\)$/');
        $this->source(0, 'http://127.0.0.1:9')->lookup(SetId::parse('6082'));
    }

    public function testScansAreRebuiltOnTheConfiguredHost(): void
    {
        $html = '<a href="https://evil.example/instructions/06000/6080/002.jpg">2</a>'
            . '<img src="/instructions/06000/6080/001.jpg">'
            . '<img src="https://lego.brickinstructions.com/instructions/06000/6080/002.jpg">'
            . '<img src="/instructions/06000/6080/010.jpg"><img src="/instructions/06000/6081/001.jpg">'
            . '<img src="/instructions/06000/6080/thumb.jpg">';
        $this->assertSame([
            'https://sim.test/instructions/06000/6080/001.jpg',
            'https://sim.test/instructions/06000/6080/002.jpg',
            'https://sim.test/instructions/06000/6080/010.jpg',
        ], BrickInstructionsSource::parseScans($html, 'https://sim.test/', '6080'));
        $this->assertSame([], BrickInstructionsSource::parseScans('<html></html>', 'https://sim.test', '6080'));
        // found by the weekly check: short numbers sit in a zero-padded folder
        $this->assertSame(
            ['https://sim.test/instructions/00000/0375/001.jpg'],
            BrickInstructionsSource::parseScans('<img src="https://lego.brickinstructions.com/instructions/00000/0375/001.jpg"><img src="/instructions/00000/1375/001.jpg">', 'https://sim.test', '375'),
        );
    }

    public function testNameFromTheTitle(): void
    {
        $title = fn (string $t): string => "<html><head><title>$t</title></head></html>";
        $this->assertSame("King's Castle", BrickInstructionsSource::parseName($title('LEGO Instructions for set 6080 King&#039;s Castle, Castle - Lion Knights'), '6080'));
        $this->assertNull(BrickInstructionsSource::parseName($title('LEGO Instructions for set 375 {null}, Classic'), '375'));
        $this->assertSame('Something', BrickInstructionsSource::parseName($title('Something, Theme'), '375'));
        $this->assertNull(BrickInstructionsSource::parseName('<html>no title</html>', '375'));
    }
}

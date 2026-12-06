<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\ArchiveOrgSource;
use Studstash\HttpClient;
use Studstash\SetId;
use Studstash\SourceException;

final class ArchiveOrgSourceTest extends TestCase
{
    private function source(?string $base = null): ArchiveOrgSource
    {
        return new ArchiveOrgSource(new HttpClient(5, 0), $base ?? SimServer::url());
    }

    public function testFindsThePdfOfAnItem(): void
    {
        $found = $this->source()->lookup(SetId::parse('6081'));
        $this->assertSame('archive.org', $this->source()->name());
        $this->assertSame('archive.org', $found->source);
        $this->assertSame('LEGO 6081 Old Harbor', $found->name);
        $this->assertSame(SimServer::url() . '/details/lego-6081-old-harbor', $found->pageUrl);
        // the uploaded original only, not the derived text PDF or the picture; the name is URL-encoded
        $this->assertSame([SimServer::url() . '/download/lego-6081-old-harbor/Old%20Harbor%206081.pdf'], $found->assets);
        $this->assertTrue($found->hasInstructions());
    }

    public function testVariantsLookUpTheBaseNumber(): void
    {
        $this->assertSame('LEGO 6081 Old Harbor', $this->source()->lookup(SetId::parse('6081-2'))->name);
    }

    public function testFailures(): void
    {
        $cases = [
            '6084' => 'search request failed (HTTP 500)',
            '6085' => 'item lego-6085-no-pdf has no PDF',
            '6086' => 'no item with 6086 and LEGO in its title',
            '99999' => 'no item with 99999',
            '6087' => 'metadata request failed (HTTP 404)',
            '6091' => 'metadata answer is not JSON',
            'nanoblock/NBH-1' => 'only searched for LEGO sets',
        ];
        foreach ($cases as $id => $why) {
            try {
                $this->source()->lookup(SetId::parse((string) $id));
                $this->fail("no exception for $id");
            } catch (SourceException $e) {
                $this->assertStringContainsString($why, $e->getMessage(), (string) $id);
            }
        }
    }

    public function testNoServer(): void
    {
        $this->expectException(SourceException::class);
        $this->expectExceptionMessageMatches('/^search request failed \((?!HTTP)/');
        (new ArchiveOrgSource(new HttpClient(1, 0), 'http://127.0.0.1:9'))->lookup(SetId::parse('6081'));
    }

    public function testPickItemWantsTheWholeNumberLegoAndASafeIdentifier(): void
    {
        $docs = [
            ['identifier' => 'a', 'title' => 'LEGO 60801 Other'],
            ['identifier' => 'b', 'title' => 'Duplo 6080 Castle'],
            ['identifier' => '../etc', 'title' => 'LEGO 6080 Unsafe'],
            ['identifier' => 'good-item', 'title' => 'Lego 6080 King\'s Castle'],
        ];
        $this->assertSame('good-item', ArchiveOrgSource::pickItem($docs, '6080')['identifier']);
        $this->assertNull(ArchiveOrgSource::pickItem(array_slice($docs, 0, 3), '6080'));
        $this->assertSame('a', ArchiveOrgSource::pickItem($docs, '60801')['identifier']);
    }
}

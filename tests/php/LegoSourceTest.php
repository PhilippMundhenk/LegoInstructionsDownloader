<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\HttpClient;
use Studstash\LegoSource;
use Studstash\SetId;
use Studstash\SourceException;

/** The page patterns (ported from tests/test_fetch_regex.sh) and lookups against the simulator. */
final class LegoSourceTest extends TestCase
{
    private const BASE = 'https://www.lego.com';

    public function testInstructionUrlsIgnoreUnrelatedLinks(): void
    {
        $html = '<a href="https://www.lego.com/cdn/product-assets/product.bi.core.pdf/6308552.pdf">1</a>'
            . '<a href="https://www.lego.com/cdn/product-assets/product.bi.core.pdf/6308553.pdf">2</a>'
            . '<a href="https://www.lego.com/cdn/product-assets/product.bi.core.pdf/6308553.pdf">dup</a>'
            . '<img src="https://www.lego.com/cdn/product-assets/product.bi.core.png/6308552.png">'
            . '<a href="https://example.com/not-a-lego-asset.pdf">x</a>';
        $this->assertSame([
            'https://www.lego.com/cdn/product-assets/product.bi.core.pdf/6308552.pdf',
            'https://www.lego.com/cdn/product-assets/product.bi.core.pdf/6308553.pdf',
            'https://www.lego.com/cdn/product-assets/product.bi.core.png/6308552.png',
        ], LegoSource::parseAssets($html, self::BASE));
    }

    public function testPictureUrlsAreSplitOutOfSrcset(): void
    {
        // a lazy pattern once captured the whole srcset, and curl could not name the file
        $p = 'https://www.lego.com/cdn/product-assets/product.img.pri/';
        $html = "<img srcset=\"{$p}31099_Prod.jpg?q=80 1x, {$p}31099_Prod_2x.jpg?q=80 2x, {$p}31099_Prod_3x.jpg?q=80 3x\" />"
            . "<img src=\"{$p}31099_Box.jpg?q=90&w=400\">";
        $urls = LegoSource::parseAssets($html, self::BASE);
        $this->assertSame(["{$p}31099_Box.jpg", "{$p}31099_Prod.jpg", "{$p}31099_Prod_2x.jpg", "{$p}31099_Prod_3x.jpg"], $urls);
    }

    public function testNameIsAnchoredOnTheSetNumberNotTheFirstName(): void
    {
        $html = '{"name":"Neu","__typename":"Badge"},{"name":"SMART Play"},'
            . '{"name":"Propellerflugzeug é \"x\"","setNumber":"31099","price":1},'
            . '<meta property="og:title" content="LEGO Creator 31099">';
        $this->assertSame('Propellerflugzeug é "x"', LegoSource::parseName($html, '31099'));
    }

    public function testOgTitleFallback(): void
    {
        $this->assertSame('Cute & Pug', LegoSource::parseName('<meta property="og:title" content="Cute &amp; Pug">', '30640'));
        $this->assertSame('og', LegoSource::parseName('{"name":" ","setNumber":"1"}<meta property="og:title" content="og">', '1'));
        $this->assertNull(LegoSource::parseName('<meta property="og:title" content=" ">', '1'));
        $this->assertNull(LegoSource::parseName('<html>retired, no assets</html>', '10848'));
    }

    public function testLookupAgainstTheSimulator(): void
    {
        $source = new LegoSource(new HttpClient(5, 0), SimServer::url(), 'en-us');
        $this->assertSame('lego.com', $source->name());
        $found = $source->lookup(SetId::parse('6080-1'));
        $this->assertSame('Old Castle', $found->name);
        $this->assertSame(SimServer::url() . '/en-us/service/building-instructions/6080', $found->pageUrl);
        $this->assertCount(3, $found->assets);

        $retired = $source->lookup(SetId::parse('10004'));
        $this->assertSame([], $retired->assets);
    }

    public function testLookupFailures(): void
    {
        $source = new LegoSource(new HttpClient(5, 0), SimServer::url());
        foreach (['99999' => 'HTTP 404', '10005' => 'HTTP 500'] as $number => $why) {
            try {
                $source->lookup(SetId::parse((string) $number));
                $this->fail('no exception');
            } catch (SourceException $e) {
                $this->assertStringContainsString("($why)", $e->getMessage());
            }
        }
        try {
            (new LegoSource(new HttpClient(1, 0), 'http://127.0.0.1:9'))->lookup(SetId::parse('1'));
            $this->fail('no exception');
        } catch (SourceException $e) {
            $this->assertMatchesRegularExpression('/\((?!HTTP)[^)]+\)$/', $e->getMessage());
        }
        $this->expectException(SourceException::class);
        $this->expectExceptionMessage('lego.com only has LEGO sets');
        $source->lookup(SetId::parse('nanoblock/NBH-1'));
    }
}

<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Files;
use Studstash\Legacy;

/** Folders of earlier versions (ported from tests/run_tests.php). */
final class LegacyTest extends TestCase
{
    private function meta(string $number): ?\Studstash\Meta
    {
        return Legacy::meta("{$this->dir}/$number", $number, Files::list("{$this->dir}/$number"));
    }

    public function testV1TakesTheGermanTitleAndHidesLocaleDuplicates(): void
    {
        $this->file('40001/data.json', self::dataJson(
            ['en-us' => ['display_title' => 'Big Set US'], 'de-de' => ['display_title' => 'Big Set DE']],
            [
                ['building_instructions' => [
                    ['file' => ['url' => 'https://x/cdn/7000001.pdf'], 'sequence' => ['element' => 1]],
                    ['file' => ['url' => 'https://x/cdn/7000002.pdf'], 'sequence' => ['element' => 2]],
                ]],
                ['building_instructions' => [
                    ['file' => ['url' => 'https://x/cdn/7000011.pdf'], 'sequence' => ['element' => 1]],
                    ['file' => ['url' => 'https://x/cdn/7000012.pdf'], 'sequence' => ['element' => 2]],
                ]],
            ],
        ));
        foreach (['7000001', '7000002', '7000011', '7000012'] as $pdf) {
            $this->file("40001/$pdf.pdf");
        }
        $this->file('40001/40001_Prod.jpg');
        $meta = $this->meta('40001');
        $this->assertSame('Big Set DE', $meta->get('name'));
        $this->assertSame(['7000001.pdf', '7000002.pdf'], $meta->all('instruction'));
        $this->assertSame('40001_Prod.jpg', $meta->get('image'));
        $this->assertSame('data.json', $meta->get('migrated_from'));
        $this->assertSame('lego/40001', $meta->get('id'));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d$/', (string) $meta->get('added'));
        $this->assertNull($meta->get('sold'));
    }

    public function testNameTxtWinsOverDataJsonAndSoldTxtIsRead(): void
    {
        $this->file('31099/data.json', self::dataJson(['de-de' => ['display_title' => 'Propellerflugzeug']]));
        $this->file('31099/name.txt', "My Plane\n");
        $this->file('31099/sold.txt', "2026-09-28\n");
        $meta = $this->meta('31099');
        $this->assertSame('My Plane', $meta->get('name'));
        $this->assertSame('2026-09-28', $meta->get('sold'));
        $this->assertSame('data.json', $meta->get('migrated_from'));
        $this->assertSame([], $meta->all('instruction'));
    }

    public function testV2NameTxtAndSoldWithoutDate(): void
    {
        $this->file('30640/name.txt', "Cute Pug\n");
        $this->file('30640/sold.txt', "sold\n");
        $meta = $this->meta('30640');
        $this->assertSame('Cute Pug', $meta->get('name'));
        $this->assertSame('yes', $meta->get('sold'));
        $this->assertSame('name.txt', $meta->get('migrated_from'));
    }

    public function testEmptyNameTxtFallsBack(): void
    {
        $this->file('30641/name.txt', " \n");
        $this->assertSame('Set 30641', $this->meta('30641')->get('name'));
    }

    public function testV0TakesTheNameFromTheRawPageOrFallsBack(): void
    {
        $this->file('7696/7696', '<meta property="og:title" content="Train Station">');
        $this->file('7696/a.pdf');
        $this->assertSame('Train Station', $this->meta('7696')->get('name'));
        $this->assertSame('files', $this->meta('7696')->get('migrated_from'));
        $this->file('99001/a.png');
        $this->assertSame('Set 99001', $this->meta('99001')->get('name'));
    }

    public function testFolderWithoutMarkerOrAssetIsNoSet(): void
    {
        $this->file('12345/notes.doc');
        $this->assertNull($this->meta('12345'));
    }

    public function testMalformedDataJsonFallsBack(): void
    {
        $this->file('50001/data.json', '{not json');
        $this->assertSame('Set 50001', $this->meta('50001')->get('name'));
        $this->file('50002/data.json', '{"hits":{"hits":[{"_source":{"locale":{"de-de":{}}}}]}}');
        $this->assertSame('Set 50002', $this->meta('50002')->get('name'));
    }

    public function testTitleFromAnyLocale(): void
    {
        $this->assertSame('Plane', Legacy::titleFromJson(json_decode(self::dataJson(['en-gb' => ['display_title' => 'Plane']]), true)));
        $this->assertSame('Avion', Legacy::titleFromJson(json_decode(self::dataJson(['fr-fr' => ['display_title' => 'Avion'], 'x' => 'y']), true)));
        $this->assertSame('Avion', Legacy::titleFromJson(json_decode(self::dataJson(['x' => 'y', 'fr-fr' => ['display_title' => 'Avion']]), true)));
        $this->assertNull(Legacy::titleFromJson(['hits' => []]));
    }

    public function testAllowedPdfsWithoutProductVersions(): void
    {
        $this->assertNull(Legacy::allowedPdfs(json_decode(self::dataJson(['de-de' => ['display_title' => 'x']]), true)));
        $this->assertNull(Legacy::allowedPdfs(json_decode(self::dataJson([], []), true)));
    }

    public function testAllowedPdfsKeepsMultiBookCoresAndDropsLocaleCopies(): void
    {
        // 42164 shape: two core booklets per region
        $versions = [];
        foreach ([['1', '2'], ['3', '4']] as $pdfs) {
            $versions[] = ['building_instructions' => [
                ['file' => ['url' => "x/{$pdfs[0]}.pdf"], 'type' => 'product.bi.core', 'sequence' => ['element' => 1]],
                ['file' => ['url' => "x/{$pdfs[1]}.pdf"], 'type' => 'product.bi.core', 'sequence' => ['element' => 2]],
            ]];
        }
        $this->assertSame(['1.pdf' => true, '2.pdf' => true], Legacy::allowedPdfs(json_decode(self::dataJson([], $versions), true)));
    }

    public function testAllowedPdfsKeepsCoreAndExtraBuildsApart(): void
    {
        // 42150 shape: core and alternative build both carry element 1
        $versions = [['building_instructions' => [
            ['file' => ['url' => 'x/core.pdf'], 'type' => 'product.bi.core', 'sequence' => ['element' => 1]],
            ['file' => ['url' => 'x/extra.pdf'], 'type' => 'product.bi.additional.extra', 'sequence' => ['element' => 1]],
        ]], ['building_instructions' => [
            ['file' => ['url' => 'x/core-us.pdf'], 'type' => 'product.bi.core', 'sequence' => ['element' => 1]],
        ]]];
        $this->assertSame(['core.pdf' => true, 'extra.pdf' => true], Legacy::allowedPdfs(json_decode(self::dataJson([], $versions), true)));
    }

    public function testAllowedPdfsWithoutSequenceUsesTheFileName(): void
    {
        $versions = [
            ['building_instructions' => [['file' => ['url' => 'x/a.pdf']], ['file' => ['url' => 'x/b.pdf']]]],
            ['building_instructions' => [['file' => ['url' => 'y/a.pdf']]]],
        ];
        $this->assertSame(['a.pdf' => true, 'b.pdf' => true], Legacy::allowedPdfs(json_decode(self::dataJson([], $versions), true)));
    }

    public function testAllowedPdfsIgnoresMalformedEntries(): void
    {
        $versions = ['junk', ['building_instructions' => 'x'], ['building_instructions' => ['junk', ['file' => ['url' => '']], ['file' => []], ['file' => ['url' => 'x/ok.pdf']]]]];
        $this->assertSame(['ok.pdf' => true], Legacy::allowedPdfs(json_decode(self::dataJson([], $versions), true)));
    }
}

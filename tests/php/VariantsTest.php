<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Library;
use Studstash\RebrickableSets;
use Studstash\SetId;
use Studstash\Variants;

final class VariantsTest extends TestCase
{
    private Variants $variants;

    protected function setUp(): void
    {
        parent::setUp();
        $csv = $this->file('catalog/rebrickable/sets.csv', RebrickableSetsTest::CSV);
        $this->variants = new Variants(new RebrickableSets($csv), new Library($this->dir));
    }

    public function testSeveralVariantsAreAskedWithNameYearAndPicture(): void
    {
        $this->file('sets/lego/375-2/set.txt', "name: Mine\n");
        $choices = $this->variants->choices(SetId::parse('375'));
        $this->assertSame(['lego/375-1', 'lego/375-2', 'lego/375-3', 'lego/375-10'], array_column($choices, 'id'));
        $this->assertSame([false, true, false, false], array_column($choices, 'owned'));
        $this->assertSame(['Sample Castle, Large', 1978, 'https://img.example/375-2.jpg'], [$choices[1]['name'], $choices[1]['year'], $choices[1]['image']]);
    }

    public function testNothingIsAskedWhenTheAnswerIsKnown(): void
    {
        $this->assertSame([], $this->variants->choices(SetId::parse('375-2')), 'a variant typed on purpose');
        $this->assertSame([], $this->variants->choices(SetId::parse('9902')), 'only one variant');
        $this->assertSame([], $this->variants->choices(SetId::parse('1')), 'unknown number');
        $this->assertSame([], $this->variants->choices(SetId::parse('nanoblock/NBH-1')));
        $this->file('sets/lego/375/set.txt', "name: Folder without a variant\n");
        $this->assertSame([], $this->variants->choices(SetId::parse('375')), 'a folder without a variant keeps working');
    }

    public function testAnOldTopLevelFolderCountsToo(): void
    {
        $this->file('375/name.txt', 'Old');
        $this->assertSame([], $this->variants->choices(SetId::parse('375')));
    }

    public function testCandidatesForTheCardOfAnyNumber(): void
    {
        $this->assertCount(4, $this->variants->candidates(SetId::parse('375')));
        $this->assertCount(1, $this->variants->candidates(SetId::parse('9902-1')));
        $this->assertSame([], $this->variants->candidates(SetId::parse('nanoblock/NBH-1')));
    }
}

<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\I18n;
use Studstash\Library;
use Studstash\Mode;
use Studstash\TagsPage;

final class TagsPageTest extends TestCase
{
    public function testGroupsValuesAndUse(): void
    {
        $this->file('tags/location.txt', "name: Location <x>\nmandatory: yes\nvalue: Basement\nvalue: Kid 1\n");
        $this->file('sets/lego/1/set.txt', "name: One\ntag: location=Basement\n");
        $this->file('sets/lego/2/set.txt', "name: Two\ntag: location=Basement\n");
        $html = TagsPage::render(new Library($this->dir), new I18n('en'), [Mode::COOKIE => 'advanced'], '4');
        $this->assertStringContainsString('<h3 id="group-location" class="tag-group-name">Location &lt;x&gt;</h3>', $html);
        $this->assertStringContainsString('<span class="tag-count">2 sets</span>', $html);
        $this->assertStringContainsString('<span class="tag-count">0 sets</span>', $html);
        $this->assertStringContainsString('data-action="tag_group_mandatory" data-group="location" checked', $html);
        $this->assertStringContainsString('<form class="tag-form tag-new-group card" data-action="tag_group_add">', $html);
        $this->assertStringContainsString('<script src="js/tags.js?v=4"></script>', $html);
        $this->assertStringContainsString('<title>Tags · Studstash</title>', $html);
        $this->assertStringContainsString('"tags.confirm_group":', $html);
        $simple = TagsPage::render(new Library($this->dir), new I18n('de'), [], '4');
        $this->assertStringNotContainsString('data-action', $simple);
        $this->assertStringContainsString('<span class="tag-mandatory">Pflicht für neue Sets</span>', $simple);
    }

    public function testNoGroups(): void
    {
        $this->assertStringContainsString('No tag groups yet. They are made in advanced mode.', TagsPage::render(new Library($this->dir), new I18n('en'), [], '4'));
        $this->assertStringContainsString('No tag groups yet. Create the first one below.', TagsPage::render(new Library($this->dir), new I18n('en'), [Mode::COOKIE => 'advanced'], '4'));
    }
}

<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Library;
use Studstash\Meta;
use Studstash\Tags;

final class TagsTest extends TestCase
{
    private Tags $tags;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file('sets/lego/1/set.txt', "name: One\n");
        $this->file('sets/lego/2/set.txt', "name: Two\ntag: location=Basement\n");
        $this->file('30640/name.txt', 'Cute Pug');
        $this->tags = new Tags(new Library($this->dir));
    }

    private function setTxt(string $id): string
    {
        return (string) file_get_contents("{$this->dir}/sets/$id/set.txt");
    }

    public function testSlugsWithoutIconv(): void
    {
        $this->assertSame('raeume', Tags::slug('Räume'));
        $this->assertSame('wohnzimmer-chateau-ssss-lodz', Tags::slug(' Wohnzimmer / Château ßß Łódź '));
        $this->assertSame('', Tags::slug('中文'));
        // a name without latin letters still gets a file
        $this->assertMatchesRegularExpression('/^group-[0-9a-f]{6}$/', (string) $this->tags->addGroup('中文', false)['slug']);
    }

    /** #117: on a data folder of an earlier version, through the real endpoint code, answered as JSON */
    public function testTagGroupOnAnOldDataFolderThroughTheApi(): void
    {
        $this->file('31099/31099_Prod.jpg', 'x');
        $this->file('31099/1100001.pdf', '%PDF-1.4');
        $this->file('30640/name.txt', "Cute Pug\n");
        $api = \Studstash\Api::fromConfig(\Studstash\Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_LOG_FILE' => "{$this->dir}/app.log"]), new \Studstash\I18n('en'));
        $r = $api->handle('POST', 'tag_group_add', ['name' => 'Räume', 'mandatory' => '1'], ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'x'], [], [\Studstash\Mode::COOKIE => 'advanced']);
        $this->assertSame(200, $r->status, $r->body);
        $this->assertSame('raeume', $r->data()['slug']);
        $this->assertSame("name: Räume\nmandatory: yes\n", file_get_contents("{$this->dir}/tags/raeume.txt"));
    }

    public function testGroupsAndValues(): void
    {
        $this->assertSame([], $this->tags->groups());
        $this->assertSame(['ok' => true, 'error' => null, 'slug' => 'location'], $this->tags->addGroup(' Location ', true));
        $this->assertSame('ort-u', $this->tags->addGroup('Ort ü', false)['slug']);
        $this->assertMatchesRegularExpression('/^group-[0-9a-f]{6}$/', (string) $this->tags->addGroup('स्थान', false)['slug']);
        $this->assertSame('The tag group location exists already', $this->tags->addGroup('location', false)['error']);
        $this->assertSame('A tag group needs a name', $this->tags->addGroup("  \n", false)['error']);
        $this->assertTrue($this->tags->addValue('location', 'Basement')['ok']);
        $this->assertTrue($this->tags->addValue('location', 'Kid 1')['ok']);
        $this->assertSame('The tag basement exists already', $this->tags->addValue('location', 'basement')['error']);
        $this->assertSame('A tag needs a name', $this->tags->addValue('location', ' ')['error']);
        $this->assertSame('No tag group nope', $this->tags->addValue('nope', 'x')['error']);
        $this->assertSame('No tag group ../nope', $this->tags->addValue('../nope', 'x')['error'], 'no path traversal');
        $groups = $this->tags->groups();
        $this->assertSame(['location', 'ort-u', array_keys($groups)[2]], array_keys($groups), 'sorted by name');
        $this->assertSame(['name' => 'Location', 'mandatory' => true, 'values' => ['Basement', 'Kid 1']], $groups['location']);
        $this->assertSame("name: Location\nmandatory: yes\nvalue: Basement\nvalue: Kid 1\n", file_get_contents("{$this->dir}/tags/location.txt"));
        $this->assertTrue($this->tags->setMandatory('location', false)['ok']);
        $this->assertFalse($this->tags->groups()['location']['mandatory']);
        // files that are not groups are ignored
        $this->file('tags/Bad Name.txt', "name: x\n");
        $this->assertCount(3, $this->tags->groups());
    }

    public function testSetTags(): void
    {
        $this->tags->addGroup('Location', true);
        $this->tags->addValue('location', 'Basement');
        $this->tags->addValue('location', 'Kid 1');
        $this->tags->addGroup('Status', false);
        $this->tags->addValue('status', 'Built');
        $this->assertSame(['location' => 'Kid 1', 'status' => 'Built'], $this->tags->setTags('lego/1', ['location' => 'Kid 1', 'status' => 'Built'])['tags']);
        $this->assertStringContainsString("tag: location=Kid 1\ntag: status=Built\n", $this->setTxt('lego/1'));
        $this->assertSame(['location' => 'Kid 1'], $this->tags->setTags('lego/1', ['status' => ''])['tags'], "'' removes");
        // simple mode only adds
        $this->assertSame(['location' => 'Basement', 'status' => 'Built'], $this->tags->setTags('lego/2', ['location' => 'Kid 1', 'status' => 'Built'], true)['tags']);
        $this->assertSame('No tag group nope', $this->tags->setTags('lego/1', ['nope' => 'x'])['error']);
        $this->assertSame('No tag Attic in Location', $this->tags->setTags('lego/1', ['location' => 'Attic'])['error']);
        $this->assertSame('Set not found', $this->tags->setTags('lego/99', ['location' => 'Kid 1'])['error']);
        // an old folder gets its set.txt
        $this->assertTrue($this->tags->setTags('30640', ['location' => 'Basement'])['ok']);
        $this->assertStringContainsString('tag: location=Basement', (string) file_get_contents("{$this->dir}/30640/set.txt"));
        $this->assertSame(['location' => 'Basement', 'other' => 'x=y'], Tags::ofMeta(Meta::parse("tag: location=Basement\ntag: other=x=y\ntag: =broken\ntag: location=Second\n")));
    }

    public function testRenameAndRemoveRewriteTheSets(): void
    {
        $this->tags->addGroup('Location', true);
        $this->tags->addValue('location', 'Basement');
        $this->tags->addValue('location', 'Kid 1');
        $this->tags->setTags('lego/1', ['location' => 'Kid 1']);
        $this->assertTrue($this->tags->renameValue('location', 'Basement', 'Cellar')['ok']);
        $this->assertStringContainsString('tag: location=Cellar', $this->setTxt('lego/2'));
        $this->assertStringContainsString('tag: location=Kid 1', $this->setTxt('lego/1'), 'other values stay');
        $this->assertSame('The tag kid 1 exists already', $this->tags->renameValue('location', 'Cellar', 'kid 1')['error']);
        $this->assertSame('No tag Attic', $this->tags->renameValue('location', 'Attic', 'Loft')['error']);
        $this->assertSame('A tag needs a name', $this->tags->renameValue('location', 'Cellar', '')['error']);
        $this->assertTrue($this->tags->removeValue('location', 'Kid 1')['ok']);
        $this->assertStringNotContainsString('tag:', $this->setTxt('lego/1'));
        $this->assertSame(['Cellar'], $this->tags->groups()['location']['values']);
        $this->assertSame('No tag Kid 1', $this->tags->removeValue('location', 'Kid 1')['error']);
        $this->assertTrue($this->tags->removeGroup('location')['ok']);
        $this->assertStringNotContainsString('tag:', $this->setTxt('lego/2'));
        $this->assertFileDoesNotExist("{$this->dir}/tags/location.txt");
        $this->assertSame('No tag group location', $this->tags->removeGroup('location')['error']);
    }

    public function testWriteFailures(): void
    {
        if (self::isRoot()) {
            $this->markTestSkipped('root can write anywhere');
        }
        $this->tags->addGroup('Location', true);
        $this->tags->addValue('location', 'Basement');
        chmod("{$this->dir}/tags", 0555);
        $this->assertSame('Could not write the tag group', $this->tags->addValue('location', 'Attic')['error']);
        $this->assertSame('Could not write the tag group', $this->tags->addGroup('Status', false)['error']);
        $this->assertSame('Could not delete the tag group', $this->tags->removeGroup('location')['error']);
        chmod("{$this->dir}/tags", 0755);
        chmod("{$this->dir}/sets/lego/2", 0555);
        $this->assertSame('lego/2: Could not write set.txt', $this->tags->renameValue('location', 'Basement', 'Cellar')['error']);
        chmod("{$this->dir}/sets/lego/2", 0755);
    }
}

<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Brands;

final class BrandsTest extends TestCase
{
    public function testBuiltInBrandsAndThoseTheUserAdded(): void
    {
        $brands = new Brands($this->dir);
        $this->assertSame(['lego', 'nanoblock', 'blocki', 'cobi', 'mouldking', 'custom'], array_keys($brands->all()));
        $this->file('brands/sluban.txt', "name: Sluban\n");
        $this->file('brands/lumibricks.txt', "name: Lumibricks\n");
        $this->file('brands/lego.txt', "name: Not LEGO\n");
        $this->file('brands/Bad.txt', "name: Bad slug\n");
        $this->file('brands/noname.txt', "other: x\n");
        $this->file('brands/notes.md', "name: Not a brand file\n");
        $this->file('brands/sluban.txt.bak', "name: x\n");
        $brands = new Brands($this->dir);
        $this->assertSame(['lego', 'nanoblock', 'blocki', 'cobi', 'mouldking', 'custom', 'lumibricks', 'sluban'], array_keys($brands->all()));
        $this->assertSame('LEGO', $brands->name('lego'), 'a built-in brand cannot be renamed by a file');
        $this->assertSame('Sluban', $brands->name('sluban'));
        $this->assertNull($brands->name('nowhere'));
    }

    public function testSlugify(): void
    {
        $this->assertSame('mould-king-2', Brands::slugify('Mould King 2'));
        $this->assertSame('castle', Brands::slugify('6080 Castle'));
        $this->assertNull(Brands::slugify('123'));
        $this->assertNull(Brands::slugify('  '));
        $this->assertNull(Brands::slugify('日本'));
        $this->assertSame(32, strlen((string) Brands::slugify(str_repeat('a', 20) . ' ' . str_repeat('b', 20))));
        $this->assertSame('ab', Brands::slugify(str_repeat('a', 0) . 'ab-'));
    }

    public function testAddABrand(): void
    {
        $brands = new Brands($this->dir);
        $this->assertSame(['ok' => true, 'error' => null, 'slug' => 'sluban'], $brands->add('', ' Sluban '));
        $this->assertSame("name: Sluban\n", file_get_contents("{$this->dir}/brands/sluban.txt"));
        $this->assertSame('Sluban', $brands->name('sluban'), 'the list is read again');
        $this->assertSame(['ok' => true, 'error' => null, 'slug' => 'my-bricks'], $brands->add('my-bricks', "My\nBricks"));
        $this->assertSame('My Bricks', $brands->name('my-bricks'));
    }

    public function testBrandsThatAreRefused(): void
    {
        $brands = new Brands($this->dir);
        $this->assertFalse($brands->add('', '')['ok']);
        $this->assertFalse($brands->add('Bad Slug', 'Name')['ok']);
        $this->assertFalse($brands->add('../x', 'Name')['ok']);
        $this->assertFalse($brands->add('', '123')['ok'], 'no usable slug');
        $this->assertSame('The brand lego exists already', $brands->add('lego', 'Other LEGO')['error']);
        $this->file('brands', 'a file where the folder should be');
        $this->assertSame('Could not write the brand file', $brands->add('fine', 'Fine')['error']);
    }
}

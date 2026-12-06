<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\LooseMinifigs;
use Studstash\Meta;
use Studstash\SourceSim\Simulator;

final class LooseMinifigsTest extends TestCase
{
    use CatalogFixture;

    private function figs(): LooseMinifigs
    {
        return new LooseMinifigs($this->dir, new Catalog($this->dir));
    }

    public function testCatalogAndCustomFigures(): void
    {
        $this->installCatalog();
        $figs = $this->figs();
        $this->assertSame([], $figs->all());
        $this->assertSame('sample-knight', $figs->add(['catalog' => 'FIG-000001', 'quantity' => '2', 'date' => '2026-08'])['slug']);
        $photo = $this->file('upload.tmp', (string) base64_decode(Simulator::PNG));
        $r = $figs->add(['name' => 'Astronaut with my name', 'source' => 'LEGOLAND Minifigure Factory', 'date' => '2026-08-14', 'note' => 'birthday'], ['path' => $photo, 'name' => 'front.png']);
        $this->assertSame('astronaut-with-my-name', $r['slug']);
        $this->assertSame('sample-knight-2', $figs->add(['catalog' => 'fig-000001'])['slug']);
        $this->assertFileExists("{$this->dir}/loose-minifigs/astronaut-with-my-name/photo.png");
        $meta = Meta::read("{$this->dir}/loose-minifigs/astronaut-with-my-name/minifig.txt");
        $this->assertSame(['Astronaut with my name', '', '1', 'photo.png', 'LEGOLAND Minifigure Factory'], [$meta->get('name'), $meta->get('catalog'), $meta->get('quantity'), $meta->get('photo'), $meta->get('source')]);

        $this->assertTrue($figs->addPart('astronaut-with-my-name', ['part' => '3626c', 'color' => '14', 'quantity' => '1'])['ok']);
        $this->assertTrue($figs->addPart('astronaut-with-my-name', ['part' => '973c01', 'color' => '15', 'quantity' => '1'])['ok']);
        $all = $figs->all();
        $this->assertSame(['astronaut-with-my-name', 'sample-knight', 'sample-knight-2'], array_keys($all));
        $this->assertSame(['photo.png', 2], [$all['astronaut-with-my-name']['photo'], count($all['astronaut-with-my-name']['rows'])]);
        $this->assertSame(['Sample Knight', 'fig-000001', 2, null], [$all['sample-knight']['name'], $all['sample-knight']['catalog'], $all['sample-knight']['quantity'], $all['sample-knight']['photo']]);
        $this->assertTrue($figs->removePart('astronaut-with-my-name', '0')['ok']);
        $this->assertSame('No such line', $figs->removePart('astronaut-with-my-name', '3')['error']);
        $this->assertTrue($figs->delete('sample-knight-2')['ok']);
        $this->assertDirectoryDoesNotExist("{$this->dir}/loose-minifigs/sample-knight-2");
    }

    public function testRefusals(): void
    {
        $this->installCatalog();
        $figs = $this->figs();
        $this->assertSame('The catalog has no minifigure fig-999999', $figs->add(['catalog' => 'fig-999999'])['error']);
        $this->assertSame('The catalog has no minifigure ../x', $figs->add(['catalog' => '../x'])['error']);
        $this->assertSame('The minifigure needs a name or a catalog number', $figs->add([])['error']);
        $this->assertSame('Quantity must be a whole number from 1 to 99', $figs->add(['name' => 'x', 'quantity' => '0'])['error']);
        $this->assertSame('Date must look like 2026-08 or 2026-08-14', $figs->add(['name' => 'x', 'date' => 'soon'])['error']);
        $text = $this->file('upload.tmp', '<?php echo 1;');
        $this->assertSame('evil.png is not a JPEG or PNG picture of at most 10 MB', $figs->add(['name' => 'x'], ['path' => $text, 'name' => 'evil.png'])['error']);
        $this->assertDirectoryDoesNotExist("{$this->dir}/loose-minifigs");
        $this->assertSame('No such minifigure', $figs->delete('../sets')['error']);
        $this->assertSame('No such minifigure', $figs->addPart('nope', ['part' => '3001', 'color' => '4', 'quantity' => '1'])['error']);
        $this->assertSame('Invalid part number', $figs->addPart('nope', ['part' => '', 'color' => '4', 'quantity' => '1'])['error']);
        // a folder without minifig.txt and a minifig.txt a person wrote with a missing photo
        $this->file('loose-minifigs/empty/readme.txt');
        $this->file('loose-minifigs/hand/minifig.txt', "photo: gone.jpg\n");
        $this->assertSame(['hand'], array_keys($figs->all()));
        $this->assertSame(['hand', null, 1], [$figs->all()['hand']['name'], $figs->all()['hand']['photo'], $figs->all()['hand']['quantity']]);
        if (!self::isRoot()) {
            chmod("{$this->dir}/loose-minifigs/hand", 0555);
            $this->assertSame('Could not write parts.tsv', $figs->addPart('hand', ['part' => '3001', 'color' => '4', 'quantity' => '1'])['error']);
            chmod("{$this->dir}/loose-minifigs", 0555);
            $this->assertSame('Could not create loose-minifigs/', $figs->add(['name' => 'y'])['error']);
            $this->assertSame('Could not delete the minifigure', $figs->delete('hand')['error']);
        }
    }
}

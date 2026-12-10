<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\ModelLicense;

/** The licence check of the OMR import (#203) against the hand-written models in tests/fixtures/omr (synthetic, not from library.ldraw.org). */
final class ModelLicenseTest extends TestCase
{
    public static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/fixtures/omr/' . $name);
    }

    public function testAcceptedLicences(): void
    {
        $r = ModelLicense::read(self::fixture('10001-1 - Sample Plane.mpd'));
        $this->assertSame([true, null, 'CC BY 4.0', 'Sample Author [sample]', ['Sample Author [sample]', 'Second Builder [second]'], true], [$r['ok'], $r['kind'], $r['license'], $r['author'], $r['authors'], $r['omr']]);
        $this->assertSame('CC0 1.0', ModelLicense::read(self::fixture('10001-1 - Sample Plane - Glider.mpd'))['license']);
        $this->assertSame('CC BY 2.0 and CC BY 4.0', ModelLicense::read(self::fixture('6080-1 - Old Castle.mpd'))['license']);
        $this->assertSame('CCAL 2.0', ModelLicense::read(self::fixture('6080-1 - Old Castle (CCAL).mpd'))['license']);
        // spaces, case and line ends do not matter; the first licence is the model's
        $r = ModelLicense::read("0 FILE a.ldr\r\n0 author:   A  B \r\n0 !license licensed   under CC BY 4.0\r\n0 !LDRAW_ORG Unofficial_Model\r\n0 !LICENSE Marked with CC0 1.0 : see CAreadme.txt\r\n");
        $this->assertSame([true, 'CC BY 4.0', ['A B'], true], [$r['ok'], $r['license'], $r['authors'], $r['omr']]);
    }

    public function testTheUsersOwnModel(): void
    {
        $r = ModelLicense::read(self::fixture('own tower.ldr'));
        $this->assertSame([true, '', 'Kid Builder', false], [$r['ok'], $r['license'], $r['author'], $r['omr']]);
        $r = ModelLicense::read("0 nothing\n0 !LDRAW_ORG Part\n0 Author: \n");
        $this->assertSame([true, '', [], false], [$r['ok'], $r['license'], $r['authors'], $r['omr']], 'a part is not a model of the OMR');
    }

    public function testRefusals(): void
    {
        $r = ModelLicense::read(self::fixture('no licence.mpd'));
        $this->assertSame([false, 'no_license'], [$r['ok'], $r['kind']]);
        $this->assertSame('This LDraw model has no licence line, so Studstash cannot keep it', $r['error']);
        $r = ModelLicense::read(self::fixture('not redistributable.mpd'));
        $this->assertSame([false, 'license_refused', ''], [$r['ok'], $r['kind'], $r['license']]);
        $this->assertStringStartsWith('The licence "Not redistributable : see NonCAreadme.txt" is not one Studstash accepts', (string) $r['error']);
        // another licence in a later file of the model refuses it as well
        $r = ModelLicense::read(self::fixture('10001-1 - Sample Plane.mpd') . "0 FILE x.ldr\n0 !LDRAW_ORG Model\n0 !LICENSE Licensed under CC BY-NC 4.0\n");
        $this->assertSame([false, 'license_refused', 'CC BY 4.0'], [$r['ok'], $r['kind'], $r['license']]);
    }

    public function testEmbeddedPartsKeepTheirOwnLicence(): void
    {
        // CAreadme.txt §4: an MPD may embed (unofficial) parts; their lines are theirs, not the model's
        $r = ModelLicense::read(self::fixture('10002-1 - Embedded Part.mpd'));
        $this->assertSame([true, 'CC BY 4.0', ['Sample Author'], true], [$r['ok'], $r['license'], $r['authors'], $r['omr']]);
        // a model made only of parts' headers has no licence of its own
        $r = ModelLicense::read("0 FILE 9999.dat\n0 !LDRAW_ORG Part\n0 !LICENSE Licensed under CC BY 4.0\n0 FILE m.ldr\n0 !LDRAW_ORG Model\n");
        $this->assertSame([false, 'no_license'], [$r['ok'], $r['kind']]);
    }

    public function testAuthorsAreLimited(): void
    {
        $text = '';
        for ($i = 0; $i < ModelLicense::MAX_AUTHORS + 5; $i++) {
            $text .= "0 Author: Person $i\n0 Author: Person $i\n";
        }
        $this->assertCount(ModelLicense::MAX_AUTHORS, ModelLicense::read($text)['authors']);
    }

    public function testShortNamesAndLinks(): void
    {
        $this->assertSame('CC BY 4.0', ModelLicense::short('Licensed under CC BY 4.0 : see CAreadme.txt'));
        $this->assertNull(ModelLicense::short('Licensed under CC BY-NC 4.0'));
        $this->assertSame(['CCAL 2.0' => 'https://creativecommons.org/licenses/by/2.0/'], ModelLicense::links('CCAL 2.0'));
        $this->assertSame(['CC BY 2.0', 'CC BY 4.0'], array_keys(ModelLicense::links('CC BY 2.0 and CC BY 4.0')));
        $this->assertSame([], ModelLicense::links('unknown'));
    }
}

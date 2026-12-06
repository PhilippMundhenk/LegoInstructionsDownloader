<?php

declare(strict_types=1);

namespace Studstash\Tests;

use PHPUnit\Framework\TestCase as Base;
use Studstash\TextMatch;

final class TextMatchTest extends Base
{
    public function testNormalize(): void
    {
        $this->assertSame('hufte strasse', TextMatch::normalize("  HÜFTE   Straße "));
        $this->assertSame('e', TextMatch::normalize("e\u{0301}"), 'a decomposed accent');
        $this->assertSame('', TextMatch::normalize('   '));
        $this->assertSame(['black', 'legs'], TextMatch::words('Black  LEGS'));
        $this->assertSame([], TextMatch::words(''));
    }

    public function testWordsInAnyOrder(): void
    {
        $this->assertTrue(TextMatch::matches('Minifig Legs, Black', 'legs black'));
        $this->assertTrue(TextMatch::matches('Minifig Legs, Black', 'black legs'));
        $this->assertTrue(TextMatch::matches('3626 Minifig Head Yellow', '3626 yellow'));
        $this->assertTrue(TextMatch::matches('Minifig Hüfte', 'Hufte'), 'accents');
        $this->assertTrue(TextMatch::matches('Minifig Torso', 'tors mini'), 'partial words');
        $this->assertFalse(TextMatch::matches('Minifig Legs, Black', 'legs red'));
        $this->assertTrue(TextMatch::matches('anything', ''), 'an empty query matches everything');
        $this->assertTrue(TextMatch::matchesWords('red brick', ['brick']));
    }
}

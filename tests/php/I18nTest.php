<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\I18n;

final class I18nTest extends TestCase
{
    public function testResolveOrder(): void
    {
        $this->assertSame(['de', true], I18n::resolve(['lang' => 'de'], ['lang' => 'fr'], 'es'));
        $this->assertSame(['fr', false], I18n::resolve(['lang' => 'xx'], ['lang' => 'fr'], 'es'));
        $this->assertSame(['es', false], I18n::resolve(['lang' => ['de']], ['lang' => 'xx'], 'es-ES,es;q=0.9'));
        $this->assertSame(['en', false], I18n::resolve([], [], ''));
    }

    public function testNegotiate(): void
    {
        $this->assertSame('de', I18n::negotiate('fr;q=0.5, de;q=0.9, en;q=0.8'));
        $this->assertSame('en', I18n::negotiate('ja, ko;q=0.8'));
        $this->assertSame('de', I18n::negotiate('de-AT'));
        $this->assertSame('zh', I18n::negotiate('ZH-cn , hi ;q=0.7'));
        $this->assertSame('en', I18n::negotiate(''));
    }

    public function testTranslateWithFallbacks(): void
    {
        $de = new I18n('de');
        $this->assertSame('Löschen fehlgeschlagen. Siehe Protokoll.', $de->t('delete.failed'));
        $this->assertSame('3 Sets', $de->t('count.sets', [3]));
        $this->assertSame('no.such.key', $de->t('no.such.key'));
        $dir = $this->dir;
        file_put_contents("$dir/en.json", '{"only.en":"English %s"}');
        file_put_contents("$dir/fr.json", 'not json');
        $fr = new I18n('fr', $dir);
        $this->assertSame('English x', $fr->t('only.en', ['x']));
        $this->assertSame([], $fr->catalog('fr'));
        $this->assertSame([], $fr->catalog('hi'));
    }

    public function testEveryCatalogHasEveryEnglishKey(): void
    {
        $i18n = new I18n('en');
        $en = array_keys($i18n->catalog('en'));
        foreach (array_keys(I18n::LOCALES) as $locale) {
            $this->assertSame([], array_values(array_diff($en, array_keys($i18n->catalog($locale)))), $locale);
            foreach ($i18n->catalog($locale) as $key => $text) {
                $this->assertSame(substr_count($i18n->catalog('en')[$key], '%'), substr_count($text, '%'), "$locale $key placeholders");
            }
        }
        $this->assertSame(['en', 'de', 'es', 'fr', 'hi', 'zh'], array_keys(I18n::LOCALES));
    }

    public function testEveryLanguageHasTheSameAreasAndNoKeyTwice(): void
    {
        $i18n = new I18n('en');
        $areas = $i18n->areas('en');
        $this->assertContains('core', $areas);
        foreach (array_keys(I18n::LOCALES) as $locale) {
            $this->assertSame($areas, $i18n->areas($locale), "$locale has the same area files as en");
            $this->assertSame([], $i18n->duplicates($locale), "$locale: no key in two files");
        }
    }

    public function testAreaFilesAreMergedAndDuplicatesFound(): void
    {
        $dir = $this->dir;
        mkdir("$dir/de");
        file_put_contents("$dir/de/a.json", '{"one":"Eins","two":"Zwei (a)"}');
        file_put_contents("$dir/de/b.json", '{"two":"Zwei (b)","three":"Drei"}');
        file_put_contents("$dir/de/broken.json", 'not json');
        file_put_contents("$dir/de.json", '{"zero":"Null"}');
        $de = new I18n('de', $dir);
        $this->assertSame(['zero' => 'Null', 'one' => 'Eins', 'two' => 'Zwei (a)', 'three' => 'Drei'], $de->catalog('de'));
        $this->assertSame(['two' => ['de/a.json', 'de/b.json']], $de->duplicates('de'));
        $this->assertSame(['a', 'b', 'broken'], $de->areas('de'));
        $this->assertSame([], $de->areas('fr'));
    }

    public function testJsStringsCoverTheScriptsKeys(): void
    {
        $strings = (new I18n('en'))->jsStrings();
        $this->assertSame(I18n::JS_KEYS, array_keys($strings));
        foreach ($strings as $key => $text) {
            $this->assertNotSame($key, $text, "$key is translated");
        }
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/public/js/app.js');
        preg_match_all("/tr\\('([a-z_.]+)'/", $script, $m);
        foreach (array_unique($m[1]) as $key) {
            $this->assertContains($key, I18n::JS_KEYS, "$key used in app.js");
        }
    }
}

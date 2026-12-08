<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\I18n;
use Studstash\Library;
use Studstash\Mode;
use Studstash\Page;

final class PageTest extends TestCase
{
    private function render(array $cookie = [], string $locale = 'en', ?string $dir = null): string
    {
        // advanced mode unless the test says otherwise (#14)
        return Page::index(new Library($dir ?? $this->dir), new I18n($locale), $cookie + [Mode::COOKIE => 'advanced'], '42');
    }

    private function fixtures(): void
    {
        $this->file('31099/data.json', self::dataJson(['de-de' => ['display_title' => 'Propellerflugzeug']]));
        $this->file('31099/31099_Prod.jpg');
        $this->file('31099/6308552.pdf');
        $this->file('31099/6308552.png');
        $this->file('31099/6308553.pdf');
        $this->file('30640/name.txt', 'Cute <Pug> & "friends"');
        $this->file('30640/sold.txt', '2026-09-28');
        $this->file('sets/lego/10001/set.txt', "name: Plane\nsold: yes\nquantity: 2\n");
    }

    public function testCardsCountsAndEscaping(): void
    {
        $this->fixtures();
        $html = $this->render(['show_sold' => '1']);
        $this->assertStringContainsString('<html lang="en" data-theme="system" data-mode="advanced">', $html);
        $this->assertStringContainsString('href="css/main.css?v=42"', $html);
        $this->assertStringContainsString('<script src="js/app.js?v=42"></script>', $html);
        $this->assertStringContainsString('data-id="lego/31099" data-number="31099" data-brand="lego" data-tags="" data-title="propellerflugzeug"', $html);
        $this->assertStringContainsString('<h2 class="card-title"><a class="card-link" href="set.php?id=lego%2F30640">Cute &lt;Pug&gt; &amp; &quot;friends&quot;</a></h2>', $html);
        $this->assertStringNotContainsString('<Pug>', $html);
        $this->assertStringContainsString('src="/downloads/31099/31099_Prod.jpg"', $html);
        $this->assertStringContainsString('<img src="/downloads/31099/6308552.png" alt="">', $html);
        $this->assertStringContainsString('<span class="pdf-badge">PDF</span>', $html);
        $this->assertStringContainsString('<span class="no-image">No image</span>', $html);
        $this->assertStringContainsString('<a class="card-image-link" href="set.php?id=lego%2F31099" tabindex="-1" aria-hidden="true">', $html);
        $this->assertStringContainsString('<span class="instructions-empty">No instructions found</span>', $html);
        $this->assertStringContainsString('#30640<span class="card-sold-on"> &middot; Sold 2026-09-28</span>', $html);
        $this->assertStringContainsString('#10001</div>', $html, 'sold without a date shows no date');
        $this->assertStringContainsString('<span id="count" class="count">3 sets</span>', $html);
        $this->assertStringContainsString('<span id="sold-count" class="filter-sold-count">(2)</span>', $html);
        $this->assertStringContainsString('<ul class="cards show-sold" id="cards" data-total="3" data-sold="2">', $html);
        $this->assertStringContainsString('<p class="empty" id="empty-filtered" hidden>', $html);
        $this->assertStringContainsString('https://www.bricklink.com/v2/catalog/catalogitem.page?S=31099-1', $html);
        $this->assertStringContainsString('<option value="en" selected>English</option>', $html);
        $this->assertMatchesRegularExpression('#<script id="i18n" type="application/json">\{"rename.save":"Save".*\}</script>#', $html);
        $this->assertStringContainsString('<a href="log.php">View log</a>', $html);
        $this->assertStringContainsString('<script src="js/chrome.js?v=42"></script>', $html);
        // the app version for the service worker (#33): the same on every page, and a number
        $this->assertMatchesRegularExpression('/<meta name="app-version" content="\d{9,}">/', $html);
        $this->assertStringContainsString('content="' . Page::appVersion() . '"', $html);
        $this->assertStringContainsString('<script src="js/pwa.js?v=42"></script>', $html);
        $this->assertLessThan(strpos($html, 'js/chrome.js'), strpos($html, 'js/pwa.js'));
        $this->assertStringContainsString('<span class="brand-badge">LEGO</span>', $html);
        $this->assertStringContainsString('<span class="visually-hidden">Instructions 2 for set 31099</span>', $html);
        $this->assertStringContainsString('<a class="instruction" href="viewer.php?id=lego%2F31099&amp;doc=2">', $html);
        $this->assertStringContainsString('href="/downloads/31099/6308553.pdf" download>Download PDF 2</a>', $html);
        $this->assertStringContainsString('<a class="nav-link" href="./" aria-current="page">Sets</a>', $html);
        $this->assertStringContainsString('<title>Studstash</title>', $html);
        $this->assertStringContainsString('<h2 class="card-title"><a class="card-link" href="set.php?id=lego%2F31099">Propellerflugzeug</a></h2>', $html);
        $this->assertStringContainsString('<span class="copies-badge"><span aria-hidden="true">&times;2</span><span class="visually-hidden">2 copies</span></span>', $html);
        $this->assertSame(1, substr_count($html, 'copies-badge'), 'only the set with more than one copy');
        $this->assertStringContainsString('<dialog id="add-dialog" class="dialog" aria-labelledby="add-title" aria-busy="false">', $html);
        $this->assertStringContainsString('<label class="field-label" for="add-number">Set number or name</label>', $html);
        $this->assertStringContainsString('<span class="visually-hidden">Add a set</span>', $html);
        $this->assertStringContainsString('<p class="disclaimer">Studstash is an independent open-source project.', $html);
    }

    public function testShowSoldCookieAndOtherLanguage(): void
    {
        $this->fixtures();
        $html = $this->render(['show_sold' => '1'], 'de');
        $this->assertStringContainsString('<html lang="de" data-theme="system" data-mode="advanced">', $html);
        $this->assertStringContainsString('<ul class="cards show-sold" id="cards" data-total="3" data-sold="2">', $html);
        $this->assertStringContainsString('id="show-sold" type="checkbox" checked', $html);
        $this->assertStringContainsString('3 Sets', $html);
    }

    public function testEverythingSoldShowsTheFilteredMessage(): void
    {
        $this->file('sets/lego/1/set.txt', "name: x\nsold: 2020-01-01\n");
        $html = $this->render();
        $this->assertStringContainsString('<p class="empty" id="empty-filtered">', $html);
        $this->assertStringContainsString('0 sets', $html);
    }

    public function testEmptyStates(): void
    {
        $this->assertStringContainsString('No sets yet. Press + to add your first set.', $this->render());
        $this->assertStringContainsString('id="add-open"', $this->render(), 'the + button is there when the collection is empty');
        $this->assertStringContainsString("{$this->dir}/missing does not exist inside the container. Check your volume mount.", $this->render([], 'en', "{$this->dir}/missing"));
        $this->file('random/x');
        $this->assertStringContainsString('No set directories found — but 1 entries in', $this->render());
        if (!self::isRoot()) {
            mkdir("{$this->dir}/locked", 0000);
            $this->assertStringContainsString('exists but is not readable', $this->render([], 'en', "{$this->dir}/locked"));
        }
    }

    public function testTimeStampsAsPeopleReadThem(): void
    {
        $this->assertSame('2026-12-08 01:31', Page::when('2026-12-08T01:31:30Z'));
        $this->assertSame('yesterday', Page::when('yesterday'));
    }

    public function testThemeComesFromTheCookie(): void
    {
        $html = $this->render();
        $this->assertStringContainsString('<html lang="en" data-theme="system" data-mode="advanced">', $html);
        $this->assertStringContainsString('<meta name="color-scheme" content="light dark">', $html);
        $this->assertStringContainsString('<meta name="theme-color" content="#1E1E1E" media="(prefers-color-scheme: dark)">', $html);
        $this->assertStringContainsString('<input type="radio" name="theme" value="system" checked>', $html);
        $html = $this->render(['theme' => 'dark']);
        $this->assertStringContainsString('data-theme="dark"', $html);
        $this->assertStringContainsString('<meta name="theme-color" content="#1E1E1E">', $html);
        $this->assertStringContainsString('<input type="radio" name="theme" value="dark" checked>', $html);
        $this->assertStringContainsString('<meta name="theme-color" content="#2A6FDB">', $this->render(['theme' => 'light']));
        $this->assertSame('system', Page::theme(['theme' => '"><x']));
        $this->assertSame('system', Page::theme([]));
    }

    public function testRenderAnotherPageWithTitleAndScripts(): void
    {
        $dir = dirname(__DIR__, 2) . '/src/templates';
        $file = "$dir/test-page-" . getmypid() . '.php';
        file_put_contents($file, '<main id="main"><?= $t(\'nav.sets\') ?> <?= $e($thing) ?></main>');
        try {
            $html = Page::render(basename($file, '.php'), ['thing' => '<b>'], new I18n('de'), [], '7', 'other', ['js/other.js'], 'Teile');
        } finally {
            unlink($file);
        }
        $this->assertStringContainsString('<main id="main">Sets &lt;b&gt;</main>', $html);
        $this->assertStringContainsString('<title>Teile · Studstash</title>', $html);
        $this->assertStringContainsString('<script src="js/chrome.js?v=7"></script>' . "\n" . '<script src="js/match.js?v=7"></script>' . "\n" . '<script src="js/lists.js?v=7"></script>' . "\n" . '<script src="js/other.js?v=7"></script>', $html);
        $this->assertStringNotContainsString('aria-current', $html);
    }

    public function testSimpleModeHasNoMenusAndNoSoldFilter(): void
    {
        $this->fixtures();
        $html = $this->render([Mode::COOKIE => 'simple', 'show_sold' => '1']);
        $this->assertStringContainsString('data-mode="simple"', $html);
        $this->assertStringNotContainsString('card-menu', $html);
        $this->assertStringNotContainsString('id="show-sold"', $html);
        $this->assertStringContainsString('<ul class="cards" id="cards" data-total="1" data-sold="2">', $html, 'sold sets stay hidden');
        $this->assertStringContainsString('<input type="radio" name="mode" value="simple" checked>', $html);
        $this->assertStringNotContainsString('data-pin', $html);
        $pin = new Mode('2468');
        $html = Page::index(new Library($this->dir), new I18n('en'), [Mode::COOKIE => $pin->cookieValue()], '1', $pin);
        $this->assertStringContainsString('<fieldset class="mode-switch" data-pin="1">', $html);
        $this->assertStringContainsString('<input type="radio" name="mode" value="advanced" checked>', $html);
        $this->assertStringContainsString('id="pin-dialog"', $html);
    }

    public function testSourceChoiceAndNoInstructions(): void
    {
        $this->file('sets/lego/10004/set.txt', "name: Retired\ninstructions_missing: 2026-12-06\n");
        $page = fn (array $cookie, array $sources): string => Page::index(new Library($this->dir), new I18n('en'), $cookie, '1', null, $sources);
        $html = $page([Mode::COOKIE => 'advanced'], ['lego.com' => true, 'archive.org' => true, 'brickinstructions.com' => false]);
        $this->assertStringContainsString('<option value="archive.org">archive.org</option>', $html);
        $this->assertStringNotContainsString('brickinstructions.com</option>', $html);
        $this->assertStringContainsString('<span class="instructions-empty missing-badge">No instructions found</span>', $html);
        $this->assertStringContainsString('href="https://archive.org/search?query=lego+10004"', $html);
        $this->assertStringNotContainsString('id="add-source"', $page([Mode::COOKIE => 'advanced'], ['lego.com' => true]), 'one source: nothing to choose');
        $simple = $page([], ['lego.com' => true, 'archive.org' => true]);
        $this->assertStringNotContainsString('id="add-source"', $simple);
        $this->assertStringNotContainsString('where-to-look', $simple);
        $this->assertStringContainsString('missing-badge', $simple);
    }

    public function testBrandFilterAndAddingByHand(): void
    {
        $this->file('sets/lego/1/set.txt', "name: A\n");
        $advanced = $this->render();
        $this->assertStringNotContainsString('id="brand-filter"', $advanced, 'one brand: nothing to filter');
        $this->assertStringContainsString('<form id="manual-form"', $advanced);
        $this->assertStringContainsString('<option value="custom" selected>Other</option>', $advanced);
        $this->file('brands/acme.txt', "name: Acme <Bricks>\n");
        $this->file('sets/acme/X1/set.txt', "name: B\n");
        $html = $this->render();
        $this->assertStringContainsString('<option value="acme">Acme &lt;Bricks&gt;</option>', $html);
        $this->assertStringContainsString('<span class="brand-badge">Acme &lt;Bricks&gt;</span>', $html);
        $this->assertStringContainsString('data-brand="acme"', $html);
        $this->assertStringContainsString('id="brand-filter"', $html);
        $simpleHtml = $this->render([Mode::COOKIE => 'simple']);
        $this->assertStringContainsString('<form id="manual-form"', $simpleHtml, 'other brands are added by hand in simple mode too (#147)');
        $this->assertStringNotContainsString('<select id="manual-brand"', $simpleHtml, 'no new brands in simple mode');
        $this->assertStringContainsString('class="btn brand-chip" data-brand="custom"', $simpleHtml);
    }

    public function testTagsOnCardsAndTheTagDialog(): void
    {
        $this->file('tags/location.txt', "name: Location\nmandatory: yes\nvalue: Basement\nvalue: Kid 1\n");
        $this->file('sets/lego/1/set.txt', "name: One\ntag: location=Basement\ntag: gone=x\n");
        $this->file('sets/lego/2/set.txt', "name: Two\n");
        $html = $this->render();
        $this->assertStringContainsString('data-tags="location=Basement|gone=x"', $html);
        $this->assertStringContainsString('<li class="tag-chip"><span class="tag-chip-group">Location</span> Basement</li>', $html);
        $this->assertStringNotContainsString('> x</li>', $html, 'a tag of a removed group is not shown');
        $this->assertStringContainsString('<option value="location=Basement">Location: Basement</option>', $html);
        $this->assertStringContainsString('<button id="select-start"', $html);
        $this->assertStringContainsString('class="card-menu-item card-tags-edit"', $html);
        $this->assertStringContainsString('<select id="tag-location" class="tag-select" data-group="location">', $html);
        $this->assertMatchesRegularExpression('#<script id="tag-groups" type="application/json">\{"location":\{"name":"Location","mandatory":true#', $html);
        $simple = $this->render([Mode::COOKIE => 'simple']);
        $this->assertStringNotContainsString('select-start"', $simple);
    }

    public function testIncompleteBadge(): void
    {
        $this->file('sets/lego/1/set.txt', "name: One\n");
        $this->file('sets/lego/1/missing.tsv', "part\tcolor\tquantity\tspare\tkind\tnote\tdate\n3001\t4\t2\t0\tpart\t\t2026-12-06\n4073\t14\t1\t1\tpart\t\t2026-12-06\n");
        $this->file('sets/lego/2/set.txt', "name: Two\n");
        foreach ([[Mode::COOKIE => 'advanced'], []] as $cookie) {
            $html = $this->render($cookie);
            $this->assertStringContainsString('<a class="incomplete-badge" href="set.php?id=lego%2F1">Incomplete: 3 missing</a>', $html);
            $this->assertSame(1, substr_count($html, 'class="incomplete-badge"'));
        }
    }

    public function testBrandLabels(): void
    {
        $this->assertSame('LEGO', Page::brandLabel('lego'));
        $this->assertSame('Mould King', Page::brandLabel('mouldking'));
        $this->assertSame('Acme', Page::brandLabel('acme'));
    }
}

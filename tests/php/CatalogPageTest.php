<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\CatalogPage;
use Studstash\CatalogUpdater;
use Studstash\Config;
use Studstash\HttpClient;
use Studstash\I18n;
use Studstash\Lock;
use Studstash\Log;
use Studstash\Mode;

final class CatalogPageTest extends TestCase
{
    use CatalogFixture;

    private function render(array $env = [], string $locale = 'en', array $cookie = []): string
    {
        $config = Config::load($env + ['STUDSTASH_DATA_DIR' => $this->dir]);
        $updater = new CatalogUpdater($this->dir, new HttpClient(1, 0), 'http://sim', new Log("{$this->dir}/test.log"));
        return CatalogPage::render($updater, $config, new I18n($locale), $cookie, '7');
    }

    public function testUpdatingNeedsAdvancedMode(): void
    {
        $simple = $this->render();
        // no disabled admin button and no hint about the other mode (#130)
        $this->assertStringNotContainsString('id="catalog-refresh"', $simple);
        $this->assertStringNotContainsString('advanced mode', $simple);
        $advanced = $this->render([], 'en', [Mode::COOKIE => 'advanced']);
        $this->assertStringContainsString('type="button">Download catalog</button>', $advanced);
        $this->assertStringContainsString('data-mode="advanced"', $advanced);
    }

    public function testBeforeTheFirstDownload(): void
    {
        $html = $this->render([], 'en', [Mode::COOKIE => 'advanced']);
        $this->assertStringContainsString('<dd data-field="downloaded">Not downloaded yet</dd>', $html);
        $this->assertStringContainsString('>Download catalog</button>', $html);
        $this->assertStringContainsString('Off (catalog.refresh_days in config.json)', $html);
        $this->assertStringContainsString('href="https://rebrickable.com/"', $html);
        $this->assertStringContainsString('<script src="js/catalog.js?v=7"></script>', $html);
        $this->assertStringContainsString('<link rel="stylesheet" href="css/catalog.css?v=7">', $html);
        $this->assertStringContainsString('<title>Catalog · Studstash</title>', $html);
        // the catalog is in the navigation in advanced mode (#125)
        $this->assertStringContainsString('<a class="nav-link" href="catalog.php" aria-current="page">Catalog</a>', $this->render([], 'en', [Mode::COOKIE => 'advanced']));
        $this->assertStringContainsString('<script id="catalog-i18n" type="application/json">', $html);
        $this->assertStringContainsString('"catalog.step.indexing":"building the index…"', $html);
        $this->assertMatchesRegularExpression('#<p id="catalog-status" class="catalog-status" role="status" aria-live="polite"></p>#', $html);
    }

    public function testInstalledCatalogAndSchedule(): void
    {
        $dir = $this->installCatalog();
        file_put_contents("$dir/meta.txt", "rows_inventory_parts: 1576250\n", FILE_APPEND);
        $html = $this->render(['STUDSTASH_CATALOG_REFRESH_DAYS' => '7'], 'de', [Mode::COOKIE => 'advanced']);
        $this->assertStringContainsString('<dd data-field="downloaded">' . self::CATALOG_DATE . '</dd>', $html);
        $this->assertStringContainsString("<dd data-field=\"inventory_parts\">1\u{202F}576\u{202F}250</dd>", $html);
        $this->assertStringContainsString('Alle 7 Tage', $html);
        $this->assertStringContainsString('>Katalog aktualisieren</button>', $html);
    }

    public function testRunningAndFailed(): void
    {
        @mkdir("{$this->dir}/catalog");
        file_put_contents("{$this->dir}/catalog/progress.txt", "state: running\nstep: indexing\n");
        $lock = Lock::acquire($this->dir, 'catalog');
        $html = $this->render([], 'en', [Mode::COOKIE => 'advanced']);
        $lock?->release();
        $this->assertStringContainsString('type="button" disabled>', $html);
        $this->assertStringContainsString('Updating the catalog: building the index…', $html);
        file_put_contents("{$this->dir}/catalog/progress.txt", "state: failed\nerror: <b>HTTP 500</b>\n");
        $html = $this->render();
        $this->assertStringContainsString('class="catalog-status err"', $html);
        $this->assertStringContainsString('Update failed: &lt;b&gt;HTTP 500&lt;/b&gt;. The previous catalog is still in use.', $html);
    }

    public function testEveryPageLinksTheCatalogAndCreditsRebrickable(): void
    {
        $html = \Studstash\Page::index(new \Studstash\Library($this->dir), new I18n('en'), [Mode::COOKIE => 'advanced'], '1');
        $this->assertStringContainsString('<a class="nav-link" href="catalog.php">Catalog</a>', $html);
        $this->assertStringContainsString('Set and parts data from the downloads of <a href="https://rebrickable.com/"', $html);
    }

    public function testScriptKeysAreTranslated(): void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/public/js/catalog.js');
        preg_match_all("/tr\\('([a-z_.]+)'/", $script, $m);
        foreach (array_unique($m[1]) as $key) {
            if (!str_ends_with($key, '.')) {
                $this->assertContains($key, CatalogPage::JS_KEYS, "$key used in catalog.js");
            }
        }
        $i18n = new I18n('en');
        foreach (CatalogPage::JS_KEYS as $key) {
            $this->assertNotSame($key, $i18n->t($key));
        }
    }
}

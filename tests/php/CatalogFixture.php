<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\CatalogIndex;

/** Installs the simulator's synthetic Rebrickable tables as a built catalog in the test's data folder. */
trait CatalogFixture
{
    protected const CATALOG_DATE = '2026-12-05T07:12:00Z';

    /** @return string the catalog folder */
    protected function installCatalog(string $date = self::CATALOG_DATE, string $base = 'http://sim'): string
    {
        $dir = $this->dir . '/' . Catalog::DIR;
        @mkdir($dir, 0777, true);
        foreach (glob(dirname(__DIR__, 2) . '/tools/source-sim/rebrickable/*.csv') ?: [] as $csv) {
            file_put_contents("$dir/" . basename($csv), str_replace('{base}', $base, (string) file_get_contents($csv)));
        }
        CatalogIndex::build($dir);
        file_put_contents("$dir/meta.txt", "downloaded: $date\nchecked: $date\nindex_version: " . CatalogIndex::VERSION . "\nrows_sets: 11\n");
        return $dir;
    }
}

<?php

// Measures the local catalog on the full Rebrickable dumps (docs/adr/0002-catalog-index.md):
// download + unpack + index, the index build alone, sizes, and lookup times against a full scan.
//   php tools/catalog-bench.php DATA_DIR [BASE_URL]
// Run by .github/workflows/catalog-bench.yml; prints a Markdown table.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Catalog;
use Studstash\CatalogIndex;
use Studstash\CatalogUpdater;
use Studstash\HttpClient;
use Studstash\Log;
use Studstash\SetId;

ini_set('memory_limit', '1G');
$data = rtrim($argv[1] ?? '', '/');
if ($data === '' || (!is_dir($data) && !mkdir($data, 0777, true))) {
    fwrite(STDERR, "usage: php tools/catalog-bench.php DATA_DIR [BASE_URL]\n");
    exit(2);
}
$base = $argv[2] ?? 'https://cdn.rebrickable.com/media/downloads';
$rows = [];
$row = static function (string $what, string $value) use (&$rows): void {
    $rows[] = "| $what | $value |";
    fwrite(STDERR, "$what: $value\n");
};
$ms = static fn (float $s): string => sprintf('%.2f ms', $s * 1000);
$du = static function (string $path): int {
    $n = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $f) {
        $n += $f->getSize();
    }
    return $n;
};
$mb = static fn (int $b): string => sprintf('%.1f MB', $b / 1e6);

$updater = new CatalogUpdater($data, new HttpClient(60), $base, new Log('php://stderr'));
$t = microtime(true);
$r = $updater->refresh(true);
if ($r['result'] === 'wait') {
    // Rebrickable allows one download a day (#192): use the catalog of today's earlier run
    $row('Refresh: download, unpack, index (11 tables)', 'skipped, downloaded less than 24 h ago (Rebrickable terms)');
} elseif ($r['ok']) {
    $row('Refresh: download, unpack, index (11 tables)', sprintf('%.1f s', microtime(true) - $t));
} else {
    fwrite(STDERR, "refresh failed: {$r['error']}\n");
    exit(1);
}
$dir = "$data/" . Catalog::DIR;
memory_reset_peak_usage();
$t = microtime(true);
$counts = CatalogIndex::build($dir);
$row('Index build alone', sprintf('%.1f s, peak memory %s', microtime(true) - $t, $mb(memory_get_peak_usage(true))));
$csv = 0;
foreach (glob("$dir/*.csv") ?: [] as $f) {
    $csv += (int) filesize($f);
}
$row('Unpacked CSV files', $mb($csv));
$row('Index files', $mb($du("$dir/index")) . ' in ' . iterator_count(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$dir/index", FilesystemIterator::SKIP_DOTS))) . ' files');
$row('Rows', sprintf('%s sets, %s parts, %s inventories, %s inventory lines', number_format($counts['sets']), number_format($counts['parts']), number_format($counts['inventories']), number_format($counts['inventory_parts'])));

// sample set numbers straight from the dump
$sample = [];
$fh = fopen("$dir/sets.csv", 'rb');
fgets($fh);
while (($line = fgets($fh)) !== false) {
    $sample[] = strstr($line, ',', true);
}
fclose($fh);
mt_srand(18);
$pick = static fn (int $n): array => array_map(fn () => $sample[mt_rand(0, count($sample) - 1)], range(1, $n));

$catalog = new Catalog($data);
$t = microtime(true);
foreach ($pick(1000) as $num) {
    $catalog->set($num);
}
$row('Set lookup by number (average of 1,000)', $ms((microtime(true) - $t) / 1000));
$t = microtime(true);
$n = 0;
foreach ($pick(200) as $num) {
    $n += count($catalog->inventory($num)['rows'] ?? []);
}
$row("Parts inventory of a set (average of 200, $n lines)", $ms((microtime(true) - $t) / 200));
foreach (['10179-1', '6080-1'] as $big) {
    $t = microtime(true);
    $inv = $catalog->inventory($big);
    $row("Parts inventory of $big (" . count($inv['rows'] ?? []) . ' lines)', $ms(microtime(true) - $t));
}
$t = microtime(true);
$match = $catalog->match(SetId::parse('375'));
$row('Variant match of 375 (' . implode(', ', $match['variants']) . ')', $ms(microtime(true) - $t));
$t = microtime(true);
for ($i = 0; $i < 1000; $i++) {
    $catalog->part('3001');
    $catalog->partImage('3001', '4');
}
$row('Part + picture lookup (average of 1,000)', $ms((microtime(true) - $t) / 1000));

// the baseline the index avoids: scan inventories.csv and inventory_parts.csv for one set
$t = microtime(true);
$ids = [];
foreach (CatalogIndex::rows("$dir/inventories.csv", ['id', 'set_num']) as $r) {
    if ($r['set_num'] === '10179-1') {
        $ids[$r['id']] = true;
    }
}
$found = 0;
foreach (CatalogIndex::rows("$dir/inventory_parts.csv", ['inventory_id']) as $r) {
    $found += isset($ids[$r['inventory_id']]) ? 1 : 0;
}
$row("Without index: scan the CSVs for 10179-1 ($found lines)", sprintf('%.1f s', microtime(true) - $t));

echo "| Measurement | Result |\n| --- | --- |\n" . implode("\n", $rows) . "\n";
echo "\nPHP " . PHP_VERSION . ', ' . php_uname('s') . ' ' . php_uname('m') . ', ' . gmdate('Y-m-d') . "\n";

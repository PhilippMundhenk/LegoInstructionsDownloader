<?php

// Times the pages that grow with the collection (#121 parts page, #122 loose parts page, #123
// status page) on a synthetic collection of a real household's size: 300 sets, about 3,000
// different parts in 11,000 pieces, a catalog of 4,000 parts. Prints a Markdown table.
//   php tools/collection-bench.php DATA_DIR [ROUNDS]
// The data folder is made on the first run and kept. Synthetic data only.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Catalog;
use Studstash\CatalogIndex;
use Studstash\Config;
use Studstash\Health;
use Studstash\HealthPage;
use Studstash\I18n;
use Studstash\Library;
use Studstash\Log;
use Studstash\LoosePage;
use Studstash\Mode;
use Studstash\PartsLibrary;
use Studstash\PartsPage;

$data = rtrim($argv[1] ?? '', '/');
$rounds = max(1, (int) ($argv[2] ?? 3));
if ($data === '') {
    fwrite(STDERR, "usage: php tools/collection-bench.php DATA_DIR [ROUNDS]\n");
    exit(2);
}

const SETS = 300;
const CATALOG_PARTS = 4000;
const COLORS = 60;

if (!is_file("$data/.bench-made")) {
    @mkdir("$data/catalog/rebrickable", 0777, true);
    $dir = "$data/catalog/rebrickable";
    $csv = static function (string $file, array $lines) use ($dir): void {
        file_put_contents("$dir/$file.csv", implode("\n", $lines) . "\n");
    };
    $csv('themes', ['id,name,parent_id', '1,Bench Town,']);
    $colors = ['id,name,rgb,is_trans,num_parts,num_sets,y1,y2'];
    for ($c = 0; $c < COLORS; $c++) {
        $colors[] = sprintf('%d,Colour %d,%06X,False,1,1,2000,2026', $c, $c, ($c * 2654435) & 0xFFFFFF);
    }
    $csv('colors', $colors);
    $cats = ['id,name'];
    for ($k = 1; $k <= 40; $k++) {
        $cats[] = "$k,Category $k";
    }
    $csv('part_categories', $cats);
    $parts = ['part_num,name,part_cat_id,part_material'];
    for ($p = 0; $p < CATALOG_PARTS; $p++) {
        $parts[] = sprintf('b%d,Bench Part %d x %d,%d,Plastic', 1000 + $p, $p % 9 + 1, $p % 7 + 1, $p % 40 + 1);
    }
    $csv('parts', $parts);
    $sets = ['set_num,name,year,theme_id,num_parts,img_url'];
    $inventories = ['id,version,set_num'];
    $invParts = ['inventory_id,part_num,color_id,quantity,is_spare,img_url'];
    $elements = ['element_id,part_num,color_id,design_id'];
    mt_srand(42);
    for ($s = 1; $s <= SETS; $s++) {
        $number = 90000 + $s;
        $sets[] = "$number-1,Bench Set $s,2020,1,40,https://cdn.invalid/media/sets/$number-1.jpg";
        $inventories[] = "$s,1,$number-1";
        $tsv = "# parts of bench set $s\npart\tcolor\tquantity\tspare\tkind\n";
        for ($r = 0; $r < 38; $r++) {
            $part = 'b' . (1000 + mt_rand(0, 299));
            $color = (string) mt_rand(0, 10);
            $q = mt_rand(1, 2);
            $invParts[] = "$s,$part,$color,$q,False,https://cdn.invalid/media/parts/elements/$part-$color.jpg";
            $tsv .= "$part\t$color\t$q\t0\tpart\n";
        }
        @mkdir("$data/sets/lego/$number", 0777, true);
        file_put_contents("$data/sets/lego/$number/set.txt", "id: lego/$number\nname: Bench Set $s\n");
        file_put_contents("$data/sets/lego/$number/parts.tsv", $tsv);
        file_put_contents("$data/sets/lego/$number/$number.pdf", '%PDF-1.4');
    }
    $csv('sets', $sets);
    $csv('inventories', $inventories);
    $csv('inventory_parts', $invParts);
    $csv('elements', $elements);
    $csv('minifigs', ['fig_num,name,num_parts,img_url']);
    $csv('inventory_minifigs', ['inventory_id,fig_num,quantity']);
    $csv('inventory_sets', ['inventory_id,set_num,quantity']);
    CatalogIndex::build($dir);
    file_put_contents("$dir/meta.txt", "downloaded: 2026-12-01T00:00:00Z\nchecked: 2026-12-01T00:00:00Z\nindex_version: " . CatalogIndex::VERSION . "\nrows_sets: " . SETS . "\n");
    // a log of a few thousand lines, as a server that runs for months has
    $log = '';
    for ($i = 0; $i < 20000; $i++) {
        $log .= "[2026-12-01T00:00:00Z] [bench] line $i of the log\n";
    }
    file_put_contents("$data/studstash.log", $log);
    touch("$data/.bench-made");
}

$env = ['STUDSTASH_DATA_DIR' => $data, 'STUDSTASH_LOG_FILE' => "$data/studstash.log"];
$config = Config::load($env);
$i18n = new I18n('en');
$mode = new Mode('');
$cookie = [Mode::COOKIE => 'advanced'];
$time = static function (callable $f) use ($rounds): array {
    $times = [];
    $size = 0;
    for ($i = 0; $i < $rounds; $i++) {
        $start = hrtime(true);
        $out = $f();
        $times[] = (hrtime(true) - $start) / 1e6;
        $size = is_string($out) ? strlen($out) : $size;
    }
    sort($times);
    return [$times[intdiv(count($times), 2)], $size];
};
$library = new Library($data, '/downloads');
$catalog = new Catalog($data);
$rows = [
    'library list (300 sets)' => $time(fn () => $library->list()),
    'parts library totals, nothing cached' => $time(function () use ($library, $catalog, $data) {
        array_map('unlink', glob("$data/cache/parts-totals-*.json") ?: []);
        return (new PartsLibrary($library, $catalog))->totals();
    }),
    'parts library totals, cached' => $time(fn () => (new PartsLibrary($library, $catalog))->totals()),
    'parts page (PartsPage::render)' => $time(fn (): string => PartsPage::render(new PartsLibrary($library, $catalog), $catalog, $i18n, $cookie, '1', '', $mode)),
    'loose parts page, empty (LoosePage::render)' => $time(fn (): string => LoosePage::render($data, '/downloads', $catalog, $i18n, $cookie, '1', $mode)),
    'status page (HealthPage::render)' => $time(fn (): string => HealthPage::render(Health::fromConfig($config, new Log("$data/studstash.log")), $i18n, $cookie, '1', $mode)),
];
$totals = (new PartsLibrary($library, $catalog))->totals();
printf("Synthetic collection: %d sets, %d different parts, %d pieces; median of %d runs, PHP %s\n\n", SETS, count($totals['rows']), array_sum(array_column($totals['rows'], 'quantity')), $rounds, PHP_VERSION);
echo "| What | Time | HTML |\n| --- | ---: | ---: |\n";
foreach ($rows as $what => [$ms, $bytes]) {
    printf("| %s | %.0f ms | %s |\n", $what, $ms, $bytes > 0 ? number_format($bytes / 1024, 0) . ' KB' : '');
}

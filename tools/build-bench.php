<?php

// Measures "what can I build" (#22, docs/adr/0005-buildable.md) on the full Rebrickable dumps:
// the build index (time, memory, size) and searches for synthetic collections of different sizes.
//   php tools/build-bench.php DATA_DIR      (after tools/catalog-bench.php filled DATA_DIR)
// Run by .github/workflows/catalog-bench.yml; prints a Markdown table.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Buildable;
use Studstash\BuildIndex;
use Studstash\Catalog;

ini_set('memory_limit', '1G');
$data = rtrim($argv[1] ?? '', '/');
$catalog = new Catalog($data);
if ($data === '' || !$catalog->available()) {
    fwrite(STDERR, "usage: php tools/build-bench.php DATA_DIR (with a catalog)\n");
    exit(2);
}
$row = static function (string $what, string $value): void {
    echo "| $what | $value |\n";
    fwrite(STDERR, "$what: $value\n");
};
echo "\n" . PHP_OS . ' ' . php_uname('m') . ', PHP ' . PHP_VERSION . "\n\n| Measurement | Result |\n| --- | --- |\n";
$dir = $catalog->dir();
memory_reset_peak_usage();
$t = microtime(true);
$sets = BuildIndex::build($dir);
$row('Build index (two passes over contents/)', sprintf('%.1f s, peak memory %.1f MB', microtime(true) - $t, memory_get_peak_usage(true) / 1e6));
$row('Build index size', sprintf('%s sets, %.1f MB', number_format($sets), filesize("$dir/" . BuildIndex::FILE) / 1e6));

// synthetic collections: the parts of N sets drawn with a fixed seed from the build index
$lines = file("$dir/" . BuildIndex::FILE, FILE_IGNORE_NEW_LINES) ?: [];
mt_srand(22);
$collections = [];
foreach ([10, 50, 300] as $n) {
    $owned = [];
    $picked = [];
    for ($i = 0; $i < $n; $i++) {
        $f = explode("\t", $lines[mt_rand(0, count($lines) - 1)]);
        $picked[] = $f[0];
        foreach (explode(';', $f[4]) as $item) {
            [$key, $qty] = explode('=', $item);
            $owned[$key] = ($owned[$key] ?? 0) + (int) $qty;
        }
    }
    $collections[$n] = [$owned, $picked];
}
// MOCs from Rebrickable (#144): 5,000 synthetic MOCs in the MOC index format, made of catalog sets' parts
$mocFile = sys_get_temp_dir() . '/bench-mocs-' . getmypid() . '.tsv';
$mocLines = '';
for ($i = 1; $i <= 5000; $i++) {
    $f = explode("\t", $lines[mt_rand(0, count($lines) - 1)]);
    $mocLines .= "MOC-$i\tMOC $i\t2024\t{$f[3]}\t{$f[4]}\t{$f[5]}\t\t0\tDesigner\thttps://rebrickable.com/mocs/MOC-$i/\n";
}
file_put_contents($mocFile, $mocLines);
unset($mocLines);
// the samples are drawn: the index is no longer held, so the peak below is the search's
unset($lines, $f);
gc_collect_cycles();
$base = memory_get_usage(true);
foreach ($collections as $n => [$owned, $picked]) {
    $pieces = array_sum($owned);
    foreach ([[0, false], [5, false], [20, false], [5, true]] as [$max, $ignore]) {
        $b = new Buildable(sys_get_temp_dir() . '/bench-' . getmypid(), $catalog);
        memory_reset_peak_usage();
        $t = microtime(true);
        $r = $b->find($owned, ['missing' => $max, 'any' => $ignore, 'exclude' => $picked]);
        $s = microtime(true) - $t;
        $t = microtime(true);
        $b->find($owned, ['missing' => $max, 'any' => $ignore, 'exclude' => $picked]);
        $row(
            sprintf('%d sets owned (%s pieces, %s part/colour pairs), up to %d missing%s', $n, number_format($pieces), number_format(count($owned)), $max, $ignore ? ', any colour' : ''),
            sprintf('%.2f s, %d found, %.1f MB memory; cached %.1f ms', $s, count($r['results']), (memory_get_peak_usage(true) - $base) / 1e6, (microtime(true) - $t) * 1000),
        );
    }
}

// the page's default since #144: real builds only (no books, gear, packs; at least 30 pieces), the
// owned sets that supply the parts named; and the MOC index with 5,000 MOCs
foreach ($collections as $n => [$owned, $picked]) {
    $sources = [];
    foreach ($owned as $key => $qty) {
        $sources[$key] = ['set-a' => intdiv($qty + 1, 2), 'set-b' => intdiv($qty, 2)];
    }
    $cases = [
        ['sets', ['all' => false, 'min' => 30, 'exclude' => $picked]],
        ['sets with substitutes', ['all' => false, 'min' => 30, 'exclude' => $picked, 'subs' => true]],
        ['5,000 MOCs', ['file' => $mocFile, 'min' => 30]],
        ['5,000 MOCs, any colour', ['file' => $mocFile, 'min' => 30, 'any' => true]],
        ['5,000 MOCs with substitutes', ['file' => $mocFile, 'min' => 30, 'subs' => true]],
    ];
    foreach ($cases as [$what, $options]) {
        $b = new Buildable(sys_get_temp_dir() . '/bench-' . getmypid(), $catalog);
        memory_reset_peak_usage();
        $t = microtime(true);
        $r = $b->find($owned, ['missing' => 5, 'sources' => $sources] + $options);
        $s = microtime(true) - $t;
        $row(
            sprintf('%d sets owned, up to 5 missing, real builds only: %s', $n, $what),
            sprintf('%.2f s, %d found (%d left out), %.1f MB memory', $s, count($r['results']), $r['skipped'], (memory_get_peak_usage(true) - $base) / 1e6),
        );
    }
}
@unlink($mocFile);
$t = microtime(true);
$groups = (new Catalog($data))->substitutes();
$row('Substitute groups from part_relationships (once per search with substitutes)', sprintf('%s parts in %s groups, %.2f s', number_format(count($groups)), number_format(count(array_unique($groups))), microtime(true) - $t));

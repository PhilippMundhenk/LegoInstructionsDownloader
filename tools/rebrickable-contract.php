<?php

// The weekly contract check of Rebrickable's API (#144): do the two calls the Build tab uses still
// answer in the shape RebrickableApi reads? Uses the key in STUDSTASH_REBRICKABLE_API_KEY (the
// repository secret REBRICKABLE_API_KEY in .github/workflows/rebrickable-contract.yml) and never
// prints it. Writes results in the format of bin/source-check.php, so tools/source-check-report.sh
// opens or closes "Source check failed: Rebrickable API".
//   php tools/rebrickable-contract.php --json results.json [base url]
// Exit 0 when every check passed, 1 when one failed, 2 without a key.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\RebrickableApi;

$key = (string) getenv('STUDSTASH_REBRICKABLE_API_KEY');
$json = ($argv[1] ?? '') === '--json' ? (string) ($argv[2] ?? '') : '';
$base = rtrim((string) ($argv[3] ?? 'https://rebrickable.com'), '/');
if ($key === '') {
    fwrite(STDERR, "No API key in STUDSTASH_REBRICKABLE_API_KEY: nothing checked.\n");
    exit(2);
}
$api = new RebrickableApi($base, $key, 1500);
$results = [];
$check = static function (string $set, string $label, array $problems) use (&$results): void {
    $results[] = ['source' => 'Rebrickable API', 'set' => $set, 'label' => $label, 'ok' => $problems === [], 'problems' => $problems];
    echo ($problems === [] ? 'ok  ' : 'FAIL') . "  $set  $label" . ($problems === [] ? '' : ': ' . implode('; ', $problems)) . "\n";
};

// a 3-in-1 set with many alternate builds and MOCs on Rebrickable
$alt = $api->alternates('31099-1');
$problems = $alt['status'] === 'ok' ? [] : ["status {$alt['status']}: {$alt['error']}"];
if ($alt['status'] === 'ok') {
    if (count($alt['rows']) < 2) {
        $problems[] = 'fewer than 2 MOCs with a MOC number (set_num MOC-…)';
    }
    $first = $alt['rows'][0] ?? null;
    foreach (['name', 'pieces', 'url', 'designer'] as $field) {
        if ($first !== null && in_array($first[$field], ['', 0], true)) {
            $problems[] = "the first MOC has no $field";
        }
    }
}
$check('31099-1', 'lego/sets/{set}/alternates/ lists MOCs with name, size, designer and page', $problems);

// some MOCs' lists are not shared (403, e.g. premium MOCs): the first of up to five that answers
$problems = [];
$moc = '';
foreach (array_slice(array_column($alt['rows'], 'moc'), 0, 5) as $num) {
    $parts = $api->mocParts($num);
    echo "      $num: {$parts['status']}" . ($parts['error'] !== '' ? " ({$parts['error']})" : '') . ', ' . count($parts['rows']) . " parts\n";
    if ($parts['status'] === 'ok' && $parts['rows'] !== []) {
        $moc = $num;
        $problems = [];
        break;
    }
    $problems[] = "$num: status {$parts['status']}" . ($parts['error'] !== '' ? ": {$parts['error']}" : ', no parts');
    if ($parts['status'] === 'unauthorized') {
        break;
    }
}
$check($moc !== '' ? $moc : 'MOC', 'lego/mocs/{moc}/parts/ lists the parts of a MOC (one of the first five)', $moc !== '' ? [] : ($problems ?: ['no MOC from the first call']));

// a wrong key must be refused, not answered
$wrong = (new RebrickableApi($base, 'studstash-contract-check-wrong-key', 1500))->alternates('31099-1');
$check('31099-1', 'a wrong key is refused (401)', $wrong['status'] === 'unauthorized' ? [] : ["status {$wrong['status']} instead of unauthorized"]);

if ($json !== '') {
    file_put_contents($json, json_encode(['results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
}
exit(in_array(false, array_column($results, 'ok'), true) ? 1 : 0);

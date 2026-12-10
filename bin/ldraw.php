<?php

// The download of the LDraw parts library for the 3D models (#42), started in the background by
// model-api.php:
//   php bin/ldraw.php library [data folder]   the LDraw parts library (ldraw.library_url)
// The LDraw OMR is never fetched (#203, docs/adr/0009-omr-by-hand.md): its models are imported by hand.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\HttpClient;
use Studstash\LdrawLibrary;
use Studstash\Log;

set_time_limit(0);
$env = getenv();
if (($argv[2] ?? '') !== '') {
    $env['STUDSTASH_DATA_DIR'] = $argv[2];
}
$config = Config::load($env);
$log = new Log($config->logFile());
// the library is about 137 MB: a long timeout for the one file
$r = (new LdrawLibrary($config->dataDir, $log))->download(new HttpClient(max(120, $config->httpTimeout())), LdrawLibrary::url($config));
fwrite($r['ok'] ? STDOUT : STDERR, ($r['ok'] ? 'ok' : $r['error']) . "\n");
exit($r['ok'] ? 0 : 1);

<?php

// Downloads for the 3D models (#42), started in the background by model-api.php:
//   php bin/ldraw.php library [data folder]   the LDraw parts library (ldraw.library_url)
//   php bin/ldraw.php omr [data folder]       the list of sets of the LDraw OMR (ldraw.omr_base_url)

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Config;
use Studstash\HttpClient;
use Studstash\LdrawLibrary;
use Studstash\Log;
use Studstash\OmrClient;

set_time_limit(0);
$env = getenv();
if (($argv[2] ?? '') !== '') {
    $env['STUDSTASH_DATA_DIR'] = $argv[2];
}
$config = Config::load($env);
$log = new Log($config->logFile());
if (($argv[1] ?? '') === 'omr') {
    $r = OmrClient::fromConfig($config, $log)->refreshList();
} else {
    // the library is about 137 MB: a long timeout for the one file
    $r = (new LdrawLibrary($config->dataDir, $log))->download(new HttpClient(max(120, $config->httpTimeout())), LdrawLibrary::url($config));
}
fwrite($r['ok'] ? STDOUT : STDERR, ($r['ok'] ? 'ok' : $r['error']) . "\n");
exit($r['ok'] ? 0 : 1);

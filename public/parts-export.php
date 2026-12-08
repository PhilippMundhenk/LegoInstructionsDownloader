<?php

// The parts library as a Rebrickable CSV or BrickLink XML download (src/PartsExport.php).

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\BuildPage;
use Studstash\Catalog;
use Studstash\Config;
use Studstash\Integration;
use Studstash\Library;
use Studstash\Log;
use Studstash\MissingParts;
use Studstash\PartsExport;
use Studstash\PartsLibrary;

$config = Config::load();
$catalog = new Catalog($config->dataDir);
$sets = new Library($config->dataDir, $config->publicPrefix(), new Log($config->logFile()));
$library = new PartsLibrary($sets, $catalog);
$integration = Integration::fromConfig($config);
// Studbench by URL (#197): preflight, and a refusal for a cross-origin request from an address that is not allowed
$origin = Integration::crossOrigin($_SERVER);
$gate = $integration->gateExport((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $_SERVER);
if ($gate !== null) {
    Studstash\ApiGuard::send($gate);
    exit;
}
$format = (string) ($_GET['format'] ?? '');
// list=missing: the wanted list of all incomplete sets (#26)
$missing = ($_GET['list'] ?? '') === 'missing' ? new MissingParts($sets) : null;
// list=build: what one set (set=) or MOC (moc=) misses to be built (#22)
$build = ($_GET['list'] ?? '') === 'build';
$rows = $build ? BuildPage::wanted($_GET, $library, $sets, $catalog) : null;
$response = $build && $rows === null
    ? new Studstash\Response(404, 'no such set or MOC', 'text/plain')
    : PartsExport::respond($library, $catalog, $format, $missing, $rows, $library->tags()->filter($_GET['tag'] ?? ''));
http_response_code($response->status);
header('Content-Type: ' . $response->contentType);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
if ($origin !== '') {
    foreach ($integration->headers($origin, 'GET') as $line) {
        header($line, false);
    }
}
if ($response->status === 200 && $format !== 'json') {
    header('Content-Disposition: attachment; filename="studstash-' . ($build ? 'wanted' : ($missing !== null ? 'missing' : 'parts')) . '-' . gmdate('Y-m-d') . ($format === 'bricklink' ? '.xml"' : '.csv"'));
}
echo $response->body;

<?php

// The parts library as a Rebrickable CSV or BrickLink XML download (src/PartsExport.php).

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\BuildPage;
use Studstash\Catalog;
use Studstash\Config;
use Studstash\Library;
use Studstash\Log;
use Studstash\MissingParts;
use Studstash\PartsExport;
use Studstash\PartsLibrary;

$config = Config::load();
$catalog = new Catalog($config->dataDir);
$sets = new Library($config->dataDir, $config->publicPrefix(), new Log($config->logFile()));
$library = new PartsLibrary($sets, $catalog);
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
if ($response->status === 200) {
    header('Content-Disposition: attachment; filename="studstash-' . ($build ? 'wanted' : ($missing !== null ? 'missing' : 'parts')) . '-' . gmdate('Y-m-d') . ($format === 'bricklink' ? '.xml"' : '.csv"'));
}
echo $response->body;

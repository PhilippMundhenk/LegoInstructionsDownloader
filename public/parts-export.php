<?php

// The parts library as a Rebrickable CSV or BrickLink XML download (src/PartsExport.php).

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Catalog;
use Studstash\Config;
use Studstash\Library;
use Studstash\Log;
use Studstash\PartsExport;
use Studstash\PartsLibrary;

$config = Config::load();
$catalog = new Catalog($config->dataDir);
$library = new PartsLibrary(new Library($config->dataDir, $config->publicPrefix(), new Log($config->logFile())), $catalog);
$format = (string) ($_GET['format'] ?? '');
$response = PartsExport::respond($library, $catalog, $format);
http_response_code($response->status);
header('Content-Type: ' . $response->contentType);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
if ($response->status === 200) {
    header('Content-Disposition: attachment; filename="studstash-parts-' . gmdate('Y-m-d') . ($format === 'bricklink' ? '.xml"' : '.csv"'));
}
echo $response->body;

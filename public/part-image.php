<?php

// A part's picture, fetched once from the catalog's URL and served from cache/ (src/PartImages.php).

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Catalog;
use Studstash\CatalogUpdater;
use Studstash\Config;
use Studstash\HttpClient;
use Studstash\Log;
use Studstash\PartImages;

$config = Config::load();
// short timeouts, no retries: a slow CDN must not hold the PHP workers for long (#118)
$http = new HttpClient(min(4, $config->httpTimeout()), 0, maxSeconds: 10);
// the CDN of the catalog, for the LDraw renders of parts the catalog has no picture of (#119)
$cdn = (string) preg_replace('#^(https?://[^/]+).*$#', '$1', CatalogUpdater::baseUrl($config));
$response = (new PartImages($config->dataDir, new Catalog($config->dataDir), $http, new Log($config->logFile()), PartImages::WAIT_MS, $cdn))->respond($_GET);
http_response_code($response->status);
header('Content-Type: ' . $response->contentType);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: ' . ($response->status === 200 ? 'public, max-age=604800' : 'no-store'));
foreach ($response->headers as $line) {
    header($line);
}
echo $response->body;

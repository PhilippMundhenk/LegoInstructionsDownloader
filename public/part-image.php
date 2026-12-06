<?php

// A part's picture, fetched once from the catalog's URL and served from cache/ (src/PartImages.php).

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Catalog;
use Studstash\Config;
use Studstash\HttpClient;
use Studstash\Log;
use Studstash\PartImages;

$config = Config::load();
$response = (new PartImages($config->dataDir, new Catalog($config->dataDir), new HttpClient($config->httpTimeout(), 0), new Log($config->logFile())))->respond($_GET);
http_response_code($response->status);
header('Content-Type: ' . $response->contentType);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: ' . ($response->status === 200 ? 'public, max-age=604800' : 'no-store'));
echo $response->body;

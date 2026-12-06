<?php

// The backup as a zip download (#34): the text files of the collection and the configuration without
// the admin PIN; media=1 adds the PDFs and pictures. Reading only, so it is allowed in simple mode.
// Logic in src/Backup.php.

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Studstash\Backup;
use Studstash\Config;
use Studstash\Log;
use Studstash\ZipException;

$config = Config::load();
$log = new Log($config->logFile());
$media = ($_GET['media'] ?? '') === '1';
$tmp = tempnam(sys_get_temp_dir(), 'studstash-backup-');
@set_time_limit(0);
try {
    if ($tmp === false) {
        throw new ZipException('no temporary file');
    }
    $result = (new Backup($config->dataDir, $log))->export($tmp, $media);
    $log->line('backup', sprintf('export: %d files, %d bytes%s', $result['files'], $result['bytes'], $media ? ', with PDFs and pictures' : ''));
    header('Content-Type: application/zip');
    header('Content-Length: ' . $result['bytes']);
    header('Content-Disposition: attachment; filename="studstash-backup-' . gmdate('Y-m-d') . ($media ? '-with-media' : '') . '.zip"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    readfile($tmp);
} catch (ZipException $e) {
    $log->line('backup', 'ERROR: export failed: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'The backup could not be made: ' . $e->getMessage() . "\n";
} finally {
    if (is_string($tmp)) {
        @unlink($tmp);
    }
}

<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Downloads a set from a source into its folder (docs/adr/0001-storage.md, "Writes and locking"):
 * a new set is assembled in a hidden folder and renamed into place; an existing set gets the files
 * and an updated set.txt that keeps the user's name, sold date and tags.
 */
final class Downloader
{
    public function __construct(
        private readonly Library $library,
        private readonly Source $source,
        private readonly HttpClient $http,
        private readonly Log $log,
    ) {
    }

    /** @return array{ok: bool, error: ?string, downloaded: int, failed: int} */
    public function download(SetId $id): array
    {
        $scope = $id->id();
        $data = $this->library->dataDir;
        if (!is_dir($data)) {
            return $this->fail($scope, "data folder '$data' does not exist");
        }
        $this->log->line($scope, 'looking up on ' . $this->source->name());
        try {
            $found = $this->source->lookup($id);
        } catch (SourceException $e) {
            return $this->fail($scope, $e->getMessage());
        }
        $this->log->line($scope, 'discovered ' . count($found->assets) . ' asset URLs');
        if ($found->assets === []) {
            return $this->fail($scope, 'no asset URLs found: set may be retired or the page format changed');
        }

        $brandDir = "$data/sets/{$id->brand}";
        $tmp = "$brandDir/.tmp-{$id->number}-" . bin2hex(random_bytes(4));
        if (!@mkdir($tmp, 0777, true)) {
            return $this->fail($scope, "cannot create $tmp, check the permissions of the data folder");
        }
        $lock = Lock::acquire($data, $id->path());
        $targets = [];
        foreach ($found->assets as $url) {
            $targets[$url] = $tmp . '/' . basename((string) parse_url($url, PHP_URL_PATH));
        }
        $results = $this->http->downloadAll($targets);
        $failed = 0;
        foreach ($results as $url => $error) {
            if ($error !== null) {
                $failed++;
                $this->log->line($scope, "ERROR: $url: $error");
            }
        }
        $downloaded = count($results) - $failed;
        $result = $downloaded === 0
            ? $this->fail($scope, 'all downloads failed')
            : $this->store($id, $tmp, $found, $downloaded, $failed);
        Files::removeTree($tmp);
        $lock?->release();
        return $result;
    }

    /** @return array{ok: bool, error: ?string, downloaded: int, failed: int} */
    private function store(SetId $id, string $tmp, SourceResult $found, int $downloaded, int $failed): array
    {
        $scope = $id->id();
        $files = Files::list($tmp);
        $existing = $this->library->dirOf($id);
        $meta = ($existing === null ? null : $this->library->meta($existing, $id)) ?? Meta::parse('');
        $today = gmdate('Y-m-d');
        $meta->set('id', $id->id());
        $meta->set('brand', $id->brand);
        $meta->set('number', $id->number);
        if (($meta->get('name') ?? '') === '' || $meta->get('name') === "Set {$id->number}") {
            $meta->set('name', $found->name ?? "Set {$id->number}");
        }
        $image = Files::mainImage($files, $id->baseNumber());
        if ($image !== null) {
            $meta->set('image', $image);
        }
        $instructions = array_values(array_unique(array_merge($meta->all('instruction'), Files::pdfs($files))));
        $meta->setAll('instruction', $instructions);
        $meta->set('source', $this->source->name());
        $meta->set('source_url', $found->pageUrl);
        $meta->set('added', $meta->get('added') ?? $today);
        $meta->set('updated', $today);

        if ($existing === null) {
            $target = $this->library->dataDir . '/' . $id->path();
            if (!$this->library->save($tmp, $meta) || !@rename($tmp, $target)) {
                return $this->fail($scope, "cannot move the download to $target");
            }
        } else {
            foreach ($files as $file) {
                if (!@rename("$tmp/$file", "$existing/$file")) {
                    return $this->fail($scope, "cannot write $existing/$file");
                }
            }
            if (!$this->library->save($existing, $meta)) {
                return $this->fail($scope, "cannot write $existing/set.txt");
            }
        }
        $this->log->line($scope, "completed — $downloaded ok, $failed failed — '" . $meta->get('name') . "'");
        return ['ok' => $failed === 0, 'error' => $failed === 0 ? null : "$failed of " . ($downloaded + $failed) . ' files failed', 'downloaded' => $downloaded, 'failed' => $failed];
    }

    /** @return array{ok: false, error: string, downloaded: 0, failed: 0} */
    private function fail(string $scope, string $error): array
    {
        $this->log->line($scope, "ERROR: $error");
        return ['ok' => false, 'error' => $error, 'downloaded' => 0, 'failed' => 0];
    }
}

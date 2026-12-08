<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Moves set folders of earlier versions (<data>/<number>/) to sets/lego/<number>/ with a set.txt.
 * Runs at container start; idempotent; one failing folder never stops the others.
 */
final class Migrator
{
    public function __construct(private readonly Library $library, private readonly Log $log)
    {
    }

    /** @return array{migrated: int, failed: int} */
    public function run(): array
    {
        $data = $this->library->dataDir;
        if (!is_dir($data)) {
            $this->log->line('migrate', "data folder '$data' missing, nothing to migrate");
            return ['migrated' => 0, 'failed' => 0];
        }
        $lock = Lock::acquire($data, 'migrate');
        if (!$this->library->ensureFormat()) {
            $this->log->line('migrate', "ERROR could not write $data/studstash.txt, check the permissions of the data folder");
        }
        $migrated = 0;
        $failed = 0;
        foreach (@scandir($data) ?: [] as $entry) {
            if (!preg_match('/^[0-9]{1,8}$/', $entry) || !is_dir("$data/$entry")) {
                continue;
            }
            $result = $this->migrate($entry);
            $migrated += $result === true ? 1 : 0;
            $failed += $result === false ? 1 : 0;
        }
        // Rebrickable's terms forbid automating MOC data (#194): the alternates of earlier versions are deleted
        if (is_dir("$data/mocs/rebrickable")) {
            Files::removeTree("$data/mocs/rebrickable");
            $this->log->line('migrate', 'removed mocs/rebrickable (MOC data from Rebrickable is no longer fetched, #194)');
        }
        $this->log->line('migrate', "done — $migrated migrated, $failed failed");
        $lock?->release();
        return ['migrated' => $migrated, 'failed' => $failed];
    }

    /** True when moved, false on an error, null when the folder is no set. */
    private function migrate(string $number): ?bool
    {
        $data = $this->library->dataDir;
        $dir = "$data/$number";
        $id = SetId::parse($number);
        $meta = $this->library->meta($dir, $id);
        if ($meta === null) {
            return null;
        }
        if (!is_file("$dir/set.txt") && !$this->library->save($dir, $meta)) {
            // keep going: the set still shows from its old files, and moving it may work
            $this->log->line('migrate', "$number: ERROR could not write $dir/set.txt, check the permissions of the data folder");
        }
        $target = $data . '/' . $id->path();
        if (file_exists($target)) {
            $this->log->line('migrate', "$number: ERROR sets/lego/$number exists already, left in place");
            return false;
        }
        if ((!is_dir(dirname($target)) && !@mkdir(dirname($target), 0777, true)) || !@rename($dir, $target)) {
            $this->log->line('migrate', "$number: ERROR could not move to sets/lego/$number, left in place");
            return false;
        }
        $this->log->line('migrate', "$number -> sets/lego/$number '" . $meta->get('name') . "'");
        return true;
    }
}

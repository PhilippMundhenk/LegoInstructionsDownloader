<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Files;

/** A temporary data folder per test, removed afterwards. */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/studstash-test-' . getmypid() . '-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        exec('chmod -R u+rwx ' . escapeshellarg($this->dir) . ' 2>/dev/null');
        Files::removeTree($this->dir);
    }

    /** Creates a file (and its folders) below the data folder. */
    protected function file(string $relative, string $content = ''): string
    {
        $path = $this->dir . '/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
        return $path;
    }

    protected static function isRoot(): bool
    {
        return function_exists('posix_geteuid') && posix_geteuid() === 0;
    }

    /** A cached lego.com search response as v1 stored it in data.json. */
    protected static function dataJson(array $locales, ?array $versions = null): string
    {
        $source = ['locale' => $locales];
        if ($versions !== null) {
            $source['product_versions'] = $versions;
        }
        return (string) json_encode(['hits' => ['hits' => [['_source' => $source]]]]);
    }
}

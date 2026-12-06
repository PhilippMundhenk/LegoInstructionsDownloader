<?php

declare(strict_types=1);

namespace Studstash\Tests;

/** Builds zip files by hand, also damaged and hostile ones that ZipWriter would never write. */
trait ZipFixture
{
    /**
     * @param array<string, string|array{data?: string, method?: int, flags?: int, attr?: int, crc?: int, size?: int, csize?: int}> $entries
     *        name => content, or a map that overrides single header fields
     */
    protected function rawZip(string $path, array $entries): string
    {
        $out = '';
        $directory = '';
        foreach ($entries as $name => $spec) {
            $spec = is_array($spec) ? $spec : ['data' => $spec];
            $content = $spec['data'] ?? '';
            $method = $spec['method'] ?? 0;
            $data = $method === 8 ? (string) gzdeflate($content) : $content;
            $crc = $spec['crc'] ?? (int) hexdec(hash('crc32b', $content));
            $size = $spec['size'] ?? strlen($content);
            $csize = $spec['csize'] ?? strlen($data);
            $flags = $spec['flags'] ?? 0;
            $offset = strlen($out);
            $out .= pack('VvvvvvVVVvv', 0x04034b50, 20, $flags, $method, 0, 0x21, $crc, $csize, $size, strlen($name), 0) . $name . $data;
            $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, $flags, $method, 0, 0x21, $crc, $csize, $size, strlen($name), 0, 0, 0, 0, $spec['attr'] ?? 0, $offset) . $name;
        }
        $end = pack('VvvvvVVv', 0x06054b50, 0, 0, count($entries), count($entries), strlen($directory), strlen($out), 0);
        file_put_contents($path, $out . $directory . $end);
        return $path;
    }
}

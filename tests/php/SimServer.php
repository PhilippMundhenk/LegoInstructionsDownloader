<?php

declare(strict_types=1);

namespace Studstash\Tests;

/** Starts tools/source-sim on PHP's built-in server once per test run. */
final class SimServer
{
    private static ?string $url = null;

    public static function url(): string
    {
        if (self::$url !== null) {
            return self::$url;
        }
        $port = (int) (getenv('SIM_PORT') ?: 8866);
        $root = dirname(__DIR__, 2);
        $process = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:$port", "$root/tools/source-sim/router.php"],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        register_shutdown_function(static function () use ($process): void {
            proc_terminate($process);
        });
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ($socket !== false) {
                fclose($socket);
                break;
            }
            usleep(50000);
        }
        return self::$url = "http://127.0.0.1:$port";
    }
}

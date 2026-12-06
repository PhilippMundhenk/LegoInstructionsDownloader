<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The last line of defence of the JSON endpoints (#117): whatever goes wrong inside a handler (an
 * exception, a missing PHP function, a type error) is logged and answered as JSON with a message in
 * plain words, never as an empty HTTP 500 that the page cannot read.
 */
final class ApiGuard
{
    public const MESSAGE = 'Something went wrong on the server: %s. The details are in the log.';

    /** @param callable(): Response $handler */
    public static function run(callable $handler, ?Log $log = null, string $scope = 'api'): Response
    {
        try {
            return $handler();
        } catch (\Throwable $e) {
            $log ??= self::log();
            $where = basename($e->getFile()) . ':' . $e->getLine();
            $log?->line($scope, 'ERROR: ' . get_class($e) . ': ' . $e->getMessage() . " ($where)");
            return Response::json(500, ['ok' => false, 'error' => sprintf(self::MESSAGE, $e->getMessage()), 'kind' => 'server_error']);
        }
    }

    /** The log of the configuration, when even that can be read. */
    private static function log(): ?Log
    {
        try {
            return new Log(Config::load()->logFile());
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Sends a response the way every endpoint does: status, type, the usual headers, the body.
     *
     * @param ?\Closure(string, bool, int): void $header header(), replaceable in tests
     */
    public static function send(Response $response, ?\Closure $header = null): void
    {
        $header ??= static function (string $line, bool $replace, int $code): void {
            header($line, $replace, $code);
        };
        $header('Content-Type: ' . $response->contentType, true, $response->status);
        $header('X-Content-Type-Options: nosniff', true, 0);
        $header('Cache-Control: no-store', true, 0);
        foreach ($response->headers as $line) {
            $header($line, false, 0);
        }
        echo $response->body;
    }
}

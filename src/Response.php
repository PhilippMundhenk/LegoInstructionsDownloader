<?php

declare(strict_types=1);

namespace Studstash;

/** An HTTP response, built by the API and sent by public/api.php. */
final class Response
{
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly string $contentType = 'application/json',
        /** @var list<string> extra header lines, e.g. Set-Cookie */
        public readonly array $headers = [],
    ) {
    }

    /** @param list<string> $headers */
    public static function json(int $status, array $data, array $headers = []): self
    {
        return new self($status, (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'application/json', $headers);
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return (array) json_decode($this->body, true);
    }
}

<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The Studbench integration by URL (#197, docs/adr/0008-studbench-integration.md). Studbench runs on
 * another origin (another port or host on the LAN) and reads the parts library and sends a MOC parts
 * list. Browsers only allow that when Studstash answers with CORS headers, so exactly two endpoints
 * do, and only for the exact origins in `integrations.studbench_origins` (empty = off):
 * the read-only parts export and the MOC import. The import also needs the integration token.
 */
final class Integration
{
    /** The header that carries the integration token. */
    public const TOKEN_HEADER = 'HTTP_X_STUDSTASH_TOKEN';

    /** @param list<string> $origins normalized, see normalize() */
    public function __construct(private readonly array $origins, private readonly string $token)
    {
    }

    public static function fromConfig(Config $config): self
    {
        $origins = [];
        foreach ((array) $config->get('integrations', 'studbench_origins') as $origin) {
            $normal = is_string($origin) ? self::normalize($origin) : null;
            if ($normal !== null) {
                $origins[] = $normal;
            }
        }
        return new self(array_values(array_unique($origins)), trim((string) $config->get('integrations', 'studbench_token')));
    }

    /** An origin as browsers send it (scheme://host[:port], lower case, no path), or null when it is not one. */
    public static function normalize(string $origin): ?string
    {
        $origin = strtolower(rtrim(trim($origin), '/'));
        return preg_match('#^https?://[a-z0-9.\-\[\]:]+$#', $origin) === 1 ? $origin : null;
    }

    /** The first allowed Studbench address, '' when Studbench is not connected: "Open in Studbench" links there (#203). */
    public function studbench(): string
    {
        return $this->origins[0] ?? '';
    }

    public function enabled(): bool
    {
        return $this->origins !== [];
    }

    public function allowed(string $origin): bool
    {
        // exact: no wildcards, no sub-domains, no "null" origin
        return $this->enabled() && in_array($origin, $this->origins, true);
    }

    /** True when the integration token is set and $sent equals it. */
    public function tokenMatches(string $sent): bool
    {
        return $this->token !== '' && $sent !== '' && hash_equals($this->token, $sent);
    }

    /**
     * The Origin of a cross-origin request, '' for a same-origin one (no Origin, or the host of this request).
     *
     * @param array<string, mixed> $server
     */
    public static function crossOrigin(array $server): string
    {
        $origin = trim((string) ($server['HTTP_ORIGIN'] ?? ''));
        if ($origin === '') {
            return '';
        }
        $host = parse_url($origin, PHP_URL_HOST);
        $port = parse_url($origin, PHP_URL_PORT);
        $originHost = is_string($host) ? $host . ($port !== null ? ":$port" : '') : '';
        return strcasecmp($originHost, (string) ($server['HTTP_HOST'] ?? '')) === 0 ? '' : $origin;
    }

    /**
     * The CORS headers for an allowed origin: none credentials, one origin, only what Studbench needs.
     *
     * @return list<string>
     */
    public function headers(string $origin, string $methods): array
    {
        return $this->allowed($origin) ? [
            "Access-Control-Allow-Origin: $origin",
            "Access-Control-Allow-Methods: $methods, OPTIONS",
            'Access-Control-Allow-Headers: Content-Type, X-Studstash, X-Studstash-Token',
            'Access-Control-Max-Age: 600',
            'Vary: Origin',
        ] : [];
    }

    /** The answer for an origin that is not allowed. */
    public static function denied(): Response
    {
        return Response::json(403, ['ok' => false, 'error' => 'This address is not allowed to use Studstash. Add it to the allowed Studbench addresses in the settings.', 'kind' => 'origin_denied']);
    }

    /**
     * The gate of the read-only export: the answer of a preflight or of a refused origin, null when
     * the request may go on (same origin, or an allowed one).
     *
     * @param array<string, mixed> $server
     */
    public function gateExport(string $method, array $server): ?Response
    {
        $origin = self::crossOrigin($server);
        if ($method === 'OPTIONS') {
            return $this->preflight($origin, 'GET');
        }
        return $origin !== '' && !$this->allowed($origin) ? self::denied() : null;
    }

    /** The answer to an OPTIONS preflight: 204 with the CORS headers, or the refusal. */
    public function preflight(string $origin, string $method): Response
    {
        return $origin !== '' && $this->allowed($origin)
            ? new Response(204, '', 'text/plain', $this->headers($origin, $method))
            : self::denied();
    }
}

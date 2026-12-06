<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Simple and advanced mode (#14). Simple mode is the default: add sets, browse, open instructions,
 * nothing that deletes or changes data. Advanced mode is remembered per browser in a cookie.
 *
 * Without an admin PIN (`admin.pin` in config.json or STUDSTASH_ADMIN_PIN, empty by default) the
 * cookie only says "advanced". With a PIN the cookie carries an HMAC of the PIN, so it cannot be
 * made by hand, and a changed PIN sends every browser back to simple mode. The server checks the
 * mode on every change (Api), not only the page.
 */
final class Mode
{
    public const COOKIE = 'studstash_mode';

    public function __construct(private readonly string $pin)
    {
    }

    public static function fromConfig(Config $config): self
    {
        return new self(trim((string) $config->get('admin', 'pin')));
    }

    public function hasPin(): bool
    {
        return $this->pin !== '';
    }

    /** @param array<string, mixed> $cookie */
    public function advanced(array $cookie): bool
    {
        $value = $cookie[self::COOKIE] ?? '';
        return is_string($value) && hash_equals($this->cookieValue(), $value);
    }

    public function pinMatches(string $pin): bool
    {
        return !$this->hasPin() || hash_equals($this->pin, trim($pin));
    }

    /** The cookie value of advanced mode. */
    public function cookieValue(): string
    {
        return $this->hasPin() ? 'advanced.' . hash_hmac('sha256', 'studstash advanced mode', $this->pin) : 'advanced';
    }

    /** The Set-Cookie header for a mode; HttpOnly, the page learns the mode from the server. */
    public function setCookie(bool $advanced): string
    {
        $value = $advanced ? $this->cookieValue() : 'simple';
        return self::COOKIE . "=$value; Path=/; Max-Age=" . (365 * 24 * 3600) . '; SameSite=Strict; HttpOnly';
    }
}

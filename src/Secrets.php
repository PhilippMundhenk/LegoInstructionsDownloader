<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The one list of secret configuration keys (#179). A secret is never shown again (only its last four
 * characters), never logged, not on the status page and not in a backup. Every place that handles
 * configuration asks here.
 */
final class Secrets
{
    /** Keys of Config::DEFAULTS ("section.key") whose value is a secret. */
    public const KEYS = ['rebrickable.api_key', 'labeler.token', 'admin.pin', 'integrations.studbench_token'];

    /** Names of keys that look like a secret, in config.json at any depth (used by the backup). */
    public const NAME_PATTERN = '/pin|secret|token|password|api[_-]?key/i';

    public static function isSecret(string $section, string $key): bool
    {
        return in_array("$section.$key", self::KEYS, true);
    }

    public static function looksSecret(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, $name) === 1;
    }

    /** The last four characters of a secret, or '' when none is set or it is too short to show. */
    public static function tail(string $secret): string
    {
        return strlen($secret) > 4 ? substr($secret, -4) : '';
    }
}

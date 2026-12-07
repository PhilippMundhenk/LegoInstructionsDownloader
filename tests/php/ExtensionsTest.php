<?php

declare(strict_types=1);

namespace Studstash\Tests;

/**
 * Every PHP function and class the app uses comes from PHP itself or from an extension the image
 * installs (#117: iconv() was called but the image had no php83-iconv, an empty HTTP 500).
 * The development image has more extensions than the container, so tests alone never notice.
 */
final class ExtensionsTest extends TestCase
{
    /** Built into Alpine's php83 package itself. */
    private const CORE = ['core', 'date', 'filter', 'hash', 'json', 'libxml', 'pcre', 'random', 'reflection', 'spl', 'standard'];

    /** @return list<string> extensions from the Dockerfile's php83-* packages */
    private static function installed(): array
    {
        preg_match_all('/\bphp83-([a-z0-9_]+)\b/', (string) file_get_contents(dirname(__DIR__, 2) . '/Dockerfile'), $m);
        return array_values(array_diff(array_unique($m[1]), ['cli', 'cgi']));
    }

    public function testEveryFunctionAndClassComesFromAnInstalledExtension(): void
    {
        $allowed = [...self::CORE, ...self::installed()];
        $this->assertContains('simplexml', $allowed);
        $this->assertContains('gd', $allowed, 'thumbnails (#124) need GD in the image');
        $root = dirname(__DIR__, 2);
        $files = [...(glob("$root/src/*.php") ?: []), ...(glob("$root/src/templates/*.php") ?: []), ...(glob("$root/public/*.php") ?: []), ...(glob("$root/bin/*.php") ?: [])];
        $missing = [];
        foreach ($files as $file) {
            foreach (self::used((string) file_get_contents($file)) as [$kind, $name]) {
                $extension = $kind === 'function' ? (new \ReflectionFunction($name))->getExtensionName() : (new \ReflectionClass($name))->getExtensionName();
                if (is_string($extension) && !in_array(strtolower($extension), $allowed, true)) {
                    $missing[] = basename($file) . ": $name ($extension)";
                }
            }
        }
        $this->assertSame([], array_values(array_unique($missing)), 'add the php83-* package to the Dockerfile or do without');
    }

    public function testTheScannerFindsCallsAndClasses(): void
    {
        $code = '<?php namespace X; $a = strlen("a"); $b = new \\ArrayObject([]); $o->strlen(); A::strlen(); function strlen2() {} \\ArrayIterator::class; new Local(); $c = local_fn();';
        $this->assertSame([['function', 'strlen'], ['class', 'ArrayObject'], ['class', 'ArrayIterator']], self::used($code));
    }

    /** @return list<array{0: string, 1: string}> global functions called and global classes named */
    private static function used(string $code): array
    {
        $tokens = array_values(array_filter(token_get_all($code), fn ($t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
        $out = [];
        foreach ($tokens as $i => $t) {
            if (!is_array($t) || !in_array($t[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true)) {
                continue;
            }
            $prev = $tokens[$i - 1] ?? null;
            $next = $tokens[$i + 1] ?? null;
            $name = ltrim($t[1], '\\');
            $prevKind = is_array($prev) ? $prev[0] : $prev;
            if ($next === '(' && !in_array($prevKind, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST], true) && function_exists($name)) {
                $out[] = ['function', $name];
            } elseif ($t[0] === T_NAME_FULLY_QUALIFIED && !str_contains($name, '\\') && (class_exists($name) || interface_exists($name))) {
                $out[] = ['class', $name];
            }
        }
        return $out;
    }
}

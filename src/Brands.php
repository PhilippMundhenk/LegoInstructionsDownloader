<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The brands a set can have (docs/adr/0001-storage.md): the built-in ones and those the person
 * added, one file brands/<slug>.txt each with a "name:" line. Brand slugs are folder names, so
 * they are validated like set numbers.
 */
final class Brands
{
    public const SLUG = '/^[a-z][a-z0-9-]{0,31}$/';

    /** @var array<string, string> slug => display name */
    public const BUILT_IN = [
        'lego' => 'LEGO',
        'nanoblock' => 'Nanoblock',
        'blocki' => 'Blocki',
        'cobi' => 'Cobi',
        'mouldking' => 'Mould King',
        'custom' => 'Other',
    ];

    /** @var ?array<string, string> */
    private ?array $all = null;

    public function __construct(private readonly string $dataDir)
    {
    }

    /** @return array<string, string> slug => display name, the built-in brands first */
    public function all(): array
    {
        if ($this->all === null) {
            $this->all = self::BUILT_IN;
            $added = [];
            foreach (Files::list($this->dataDir . '/brands') as $file) {
                $slug = (string) preg_replace('/\.txt$/', '', $file);
                $name = $file === "$slug.txt" ? (Meta::read($this->dataDir . "/brands/$file")?->get('name') ?? '') : '';
                if (preg_match(self::SLUG, $slug) && $name !== '' && !isset(self::BUILT_IN[$slug])) {
                    $added[$slug] = $name;
                }
            }
            ksort($added);
            $this->all += $added;
        }
        return $this->all;
    }

    public function name(string $slug): ?string
    {
        return $this->all()[$slug] ?? null;
    }

    /** A slug for a name: "Mould King 2" gives "mould-king-2"; null when nothing usable is left. */
    public static function slugify(string $name): ?string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
        $slug = ltrim(substr($slug, 0, 32), '0123456789-');
        $slug = rtrim($slug, '-');
        return preg_match(self::SLUG, $slug) ? $slug : null;
    }

    /** @return array{ok: bool, error: ?string, slug: ?string} */
    public function add(string $slug, string $name): array
    {
        $name = mb_substr(Meta::clean($name), 0, 60);
        $slug = $slug === '' ? (self::slugify($name) ?? '') : $slug;
        if ($name === '' || !preg_match(self::SLUG, $slug)) {
            return ['ok' => false, 'error' => 'A brand needs a name and a short id of letters, digits and dashes', 'slug' => null];
        }
        if ($this->name($slug) !== null) {
            return ['ok' => false, 'error' => "The brand $slug exists already", 'slug' => $slug];
        }
        $dir = $this->dataDir . '/brands';
        if ((!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) || !AtomicFile::write("$dir/$slug.txt", "name: $name\n")) {
            return ['ok' => false, 'error' => 'Could not write the brand file', 'slug' => $slug];
        }
        $this->all = null;
        return ['ok' => true, 'error' => null, 'slug' => $slug];
    }
}

<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The user's storage bins (#45, docs/adr/0001-storage.md): bins/<slug>.txt in the set.txt format
 * with name, location, note and what goes in:
 *
 *   part: 3001          part: 3001 4      a part, in any colour or in one colour
 *   category: 11        category: 11 4    a part category, in any colour or in one colour
 *   color: 4                              every part of a colour
 *   other: yes                            everything no other bin takes
 *
 * A part goes into the bin whose rule fits it most closely (part and colour, part, category and
 * colour, category, colour, other); on a tie the first bin by name wins.
 */
final class Bins
{
    public const DIR = 'bins';

    /** How closely a rule fits, by kind; higher wins. */
    private const SCORE = ['part+color' => 5, 'part' => 4, 'category+color' => 3, 'category' => 2, 'color' => 1, 'other' => 0];

    private const PART = '[A-Za-z0-9][A-Za-z0-9._-]{0,63}';
    private const COLOR = '-?[0-9]{1,6}';

    public function __construct(private readonly string $dataDir)
    {
    }

    public function dir(): string
    {
        return $this->dataDir . '/' . self::DIR;
    }

    /**
     * @return array<string, array{slug: string, name: string, location: string, note: string, rules: list<array{type: string, value: string}>}>
     *         by slug, sorted by name
     */
    public function all(): array
    {
        $out = [];
        foreach (glob($this->dir() . '/*.txt') ?: [] as $file) {
            $slug = basename($file, '.txt');
            $meta = preg_match(LooseParts::SLUG, $slug) ? Meta::read($file) : null;
            if ($meta === null) {
                continue;
            }
            $rules = [];
            foreach (['part', 'category', 'color', 'other'] as $type) {
                foreach ($meta->all($type) as $value) {
                    if (self::valid($type, $value)) {
                        $rules[] = ['type' => $type, 'value' => $value];
                    }
                }
            }
            $out[$slug] = [
                'slug' => $slug,
                'name' => ($meta->get('name') ?? '') !== '' ? (string) $meta->get('name') : $slug,
                'location' => (string) $meta->get('location'),
                'note' => (string) $meta->get('note'),
                'rules' => $rules,
            ];
        }
        uasort($out, fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']) ?: strcmp($a['slug'], $b['slug']));
        return $out;
    }

    /**
     * A new bin; with $rules already filled (from a suggested scheme).
     *
     * @param list<array{type: string, value: string}> $rules
     * @return array{ok: bool, error: ?string, slug: ?string}
     */
    public function create(string $name, string $location = '', string $note = '', array $rules = []): array
    {
        $name = mb_substr(Meta::clean($name), 0, 100);
        if ($name === '') {
            return ['ok' => false, 'error' => 'The bin needs a name', 'slug' => null];
        }
        $base = ManualSets::numberFor($name);
        $slug = $base;
        for ($n = 2; is_file($this->file($slug)); $n++) {
            $slug = "$base-$n";
        }
        if (!is_dir($this->dir()) && !@mkdir($this->dir(), 0777, true)) {
            return ['ok' => false, 'error' => 'Could not create bins/', 'slug' => null];
        }
        $meta = Meta::parse('');
        $meta->set('name', $name);
        $meta->set('location', mb_substr(Meta::clean($location), 0, 100));
        $meta->set('note', mb_substr(Meta::clean($note), 0, 200));
        foreach ($rules as $rule) {
            $meta->setAll($rule['type'], [...$meta->all($rule['type']), $rule['value']]);
        }
        $meta->set('added', gmdate('Y-m-d'));
        return AtomicFile::write($this->file($slug), $meta->toString())
            ? ['ok' => true, 'error' => null, 'slug' => $slug]
            : ['ok' => false, 'error' => 'Could not write the bin', 'slug' => null];
    }

    /** @return array{ok: bool, error: ?string} */
    public function update(string $slug, string $name, string $location, string $note): array
    {
        $name = mb_substr(Meta::clean($name), 0, 100);
        if ($name === '') {
            return ['ok' => false, 'error' => 'The bin needs a name'];
        }
        return $this->edit($slug, function (Meta $meta) use ($name, $location, $note): ?string {
            $meta->set('name', $name);
            $meta->set('location', mb_substr(Meta::clean($location), 0, 100));
            $meta->set('note', mb_substr(Meta::clean($note), 0, 200));
            return null;
        });
    }

    /**
     * Adds what goes into a bin from a form: a part (with an optional colour), else a category (with
     * an optional colour), else a colour, else "everything else" (other=1).
     *
     * @param array<string, mixed> $input part, category, color, other
     * @return array{ok: bool, error: ?string}
     */
    public function addRule(string $slug, array $input): array
    {
        $rule = self::rule($input);
        if (is_string($rule)) {
            return ['ok' => false, 'error' => $rule];
        }
        return $this->edit($slug, function (Meta $meta) use ($rule): ?string {
            if (in_array($rule['value'], $meta->all($rule['type']), true)) {
                return 'The bin already has this';
            }
            $meta->setAll($rule['type'], [...$meta->all($rule['type']), $rule['value']]);
            return null;
        });
    }

    /** @return array{ok: bool, error: ?string} */
    public function removeRule(string $slug, string $type, string $value): array
    {
        return $this->edit($slug, function (Meta $meta) use ($type, $value): ?string {
            if (!in_array($type, ['part', 'category', 'color', 'other'], true) || !in_array($value, $meta->all($type), true)) {
                return 'The bin has no such line';
            }
            $meta->setAll($type, array_values(array_filter($meta->all($type), fn (string $v): bool => $v !== $value)));
            return null;
        });
    }

    /** @return array{ok: bool, error: ?string} */
    public function delete(string $slug): array
    {
        if (!preg_match(LooseParts::SLUG, $slug) || !is_file($this->file($slug))) {
            return ['ok' => false, 'error' => 'No such bin'];
        }
        return @unlink($this->file($slug)) ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'Could not delete the bin'];
    }

    /**
     * Which bin a part goes into.
     *
     * @return \Closure(string, string, string): ?string part, colour id, category id => bin slug
     */
    public function resolver(): \Closure
    {
        $index = [];
        foreach ($this->all() as $slug => $bin) {
            foreach ($bin['rules'] as $r) {
                $parts = explode(' ', $r['value']);
                $kind = $r['type'] === 'other' ? 'other' : $r['type'] . (count($parts) === 2 ? '+color' : '');
                $key = $kind . "\t" . ($r['type'] === 'other' ? '' : $r['value']);
                $index[$key] ??= $slug;
            }
        }
        return static function (string $part, string $color, string $cat) use ($index): ?string {
            foreach (["part+color\t$part $color", "part\t$part", "category+color\t$cat $color", "category\t$cat", "color\t$color", "other\t"] as $key) {
                if (isset($index[$key])) {
                    return $index[$key];
                }
            }
            return null;
        };
    }

    /** @return array{type: string, value: string}|string the rule, or why it was refused */
    public static function rule(array $input): array|string
    {
        $part = trim((string) ($input['part'] ?? ''));
        $category = trim((string) ($input['category'] ?? ''));
        $color = trim((string) ($input['color'] ?? ''));
        $suffix = $color !== '' ? " $color" : '';
        $rule = match (true) {
            $part !== '' => ['type' => 'part', 'value' => $part . $suffix],
            $category !== '' => ['type' => 'category', 'value' => $category . $suffix],
            $color !== '' => ['type' => 'color', 'value' => $color],
            ($input['other'] ?? '') === '1' => ['type' => 'other', 'value' => 'yes'],
            default => null,
        };
        if ($rule === null) {
            return 'Choose a part, a category or a colour';
        }
        return self::valid($rule['type'], $rule['value']) ? $rule : 'Invalid part, category or colour';
    }

    private static function valid(string $type, string $value): bool
    {
        return (bool) match ($type) {
            'part' => preg_match('/^' . self::PART . '( ' . self::COLOR . ')?$/', $value),
            'category' => preg_match('/^[0-9]{1,6}( ' . self::COLOR . ')?$/', $value),
            'color' => preg_match('/^' . self::COLOR . '$/', $value),
            default => $value === 'yes',
        };
    }

    private function file(string $slug): string
    {
        return $this->dir() . "/$slug.txt";
    }

    /**
     * Rewrites a bin's file under its lock.
     *
     * @param \Closure(Meta): ?string $change returns why it refused, or null
     * @return array{ok: bool, error: ?string}
     */
    private function edit(string $slug, \Closure $change): array
    {
        if (!preg_match(LooseParts::SLUG, $slug) || !is_file($this->file($slug))) {
            return ['ok' => false, 'error' => 'No such bin'];
        }
        $lock = Lock::acquire($this->dataDir, "bins/$slug");
        $meta = Meta::read($this->file($slug)) ?? Meta::parse('');
        $error = $change($meta);
        if ($error === null && !AtomicFile::write($this->file($slug), $meta->toString())) {
            $error = 'Could not write the bin';
        }
        $lock?->release();
        return ['ok' => $error === null, 'error' => $error];
    }
}

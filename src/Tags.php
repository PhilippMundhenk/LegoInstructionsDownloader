<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Tag groups and the tags of sets (#20, docs/adr/0001-storage.md, "Tags"). A group is
 * tags/<slug>.txt with `name`, `mandatory: yes|no` and one `value` line per value; a set carries
 * one `tag: <group>=<value>` line per group in its set.txt. Removing or renaming a value or a group
 * rewrites the sets that use it, each under its lock.
 */
final class Tags
{
    public const SLUG = '/^[a-z0-9][a-z0-9-]{0,39}$/';
    public const MAX = 60;

    public function __construct(private readonly Library $library)
    {
    }

    /** @return array<string, array{name: string, mandatory: bool, values: list<string>}> slug => group, by name */
    public function groups(): array
    {
        $out = [];
        foreach (glob($this->dir() . '/*.txt') ?: [] as $file) {
            $slug = basename($file, '.txt');
            $meta = Meta::read($file);
            if ($meta === null || !preg_match(self::SLUG, $slug)) {
                continue;
            }
            $out[$slug] = ['name' => $meta->get('name') ?? $slug, 'mandatory' => $meta->get('mandatory') === 'yes', 'values' => $meta->all('value')];
        }
        uasort($out, fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        return $out;
    }

    /**
     * The tags the sets that are not sold carry, for the tag filter of the parts pages (#100): value
     * "group=value" (as on the collection page) => label "Group name: value", by value.
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        $groups = $this->groups();
        $out = [];
        foreach ($this->library->list() as $set) {
            if ($set['sold']) {
                continue;
            }
            foreach ($set['tags'] as $group => $value) {
                if (isset($groups[$group])) {
                    $out["$group=$value"] = $groups[$group]['name'] . ': ' . $value;
                }
            }
        }
        ksort($out);
        return $out;
    }

    /** The filter from ?tag=: itself when some set carries that tag, else '' (no filter). */
    public function filter(mixed $raw): string
    {
        return is_string($raw) && isset($this->options()[$raw]) ? $raw : '';
    }

    /** Whether a set (Library::list() entry) carries the tag "group=value"; no filter matches all. @param array<string, mixed> $set */
    public static function matches(array $set, string $filter): bool
    {
        if ($filter === '') {
            return true;
        }
        $pos = strpos($filter, '=');
        return $pos > 0 && ($set['tags'][substr($filter, 0, $pos)] ?? null) === substr($filter, $pos + 1);
    }

    /** @return array<string, string> group => value of a set's set.txt (lines of unknown groups too) */
    public static function ofMeta(Meta $meta): array
    {
        $tags = [];
        foreach ($meta->all('tag') as $line) {
            $pos = strpos($line, '=');
            if ($pos > 0) {
                $tags[substr($line, 0, $pos)] ??= substr($line, $pos + 1);
            }
        }
        return $tags;
    }

    /** @return array{ok: bool, error: ?string, slug: ?string} */
    public function addGroup(string $name, bool $mandatory): array
    {
        $name = mb_substr(Meta::clean($name), 0, self::MAX);
        $slug = self::slug($name);
        if ($name === '') {
            return ['ok' => false, 'error' => 'A tag group needs a name', 'slug' => null];
        }
        $slug = preg_match(self::SLUG, $slug) ? $slug : 'group-' . substr(md5($name), 0, 6);
        if (isset($this->groups()[$slug])) {
            return ['ok' => false, 'error' => "The tag group $name exists already", 'slug' => $slug];
        }
        $meta = Meta::parse('');
        $meta->set('name', $name);
        $meta->set('mandatory', $mandatory ? 'yes' : 'no');
        return $this->write($slug, $meta) ? ['ok' => true, 'error' => null, 'slug' => $slug] : ['ok' => false, 'error' => 'Could not write the tag group', 'slug' => null];
    }

    /**
     * A file name for a group name: "Wohnzimmer Äpfel" gives "wohnzimmer-apfel". Plain PHP: the
     * image has no iconv extension (#117: iconv() there was an undefined function, an empty HTTP 500).
     */
    public static function slug(string $name): string
    {
        $name = strtr(mb_strtolower($name), [
            // as iconv's transliteration did before (#117), so names of existing groups give the same file
            'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss', 'æ' => 'ae', 'ø' => 'o', 'œ' => 'oe', 'å' => 'a', 'ł' => 'l', 'đ' => 'd', 'ð' => 'd', 'þ' => 'th',
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ā' => 'a', 'ą' => 'a', 'ç' => 'c', 'ć' => 'c', 'č' => 'c', 'ď' => 'd',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ę' => 'e', 'ě' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ñ' => 'n', 'ń' => 'n', 'ň' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ő' => 'o', 'ř' => 'r', 'ś' => 's', 'š' => 's',
            'ť' => 't', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ů' => 'u', 'ű' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ź' => 'z', 'ż' => 'z', 'ž' => 'z',
        ]);
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', $name), '-');
    }

    /** @return array{ok: bool, error: ?string} */
    public function setMandatory(string $group, bool $mandatory): array
    {
        return $this->update($group, fn (Meta $m): ?string => $m->set('mandatory', $mandatory ? 'yes' : 'no'));
    }

    /** @return array{ok: bool, error: ?string} */
    public function addValue(string $group, string $value): array
    {
        $value = mb_substr(Meta::clean($value), 0, self::MAX);
        if ($value === '') {
            return ['ok' => false, 'error' => 'A tag needs a name'];
        }
        return $this->update($group, function (Meta $m) use ($value): ?string {
            $values = $m->all('value');
            if (in_array(mb_strtolower($value), array_map('mb_strtolower', $values), true)) {
                return "The tag $value exists already";
            }
            $m->setAll('value', [...$values, $value]);
            return null;
        });
    }

    /** Renames a value in the group and in every set that has it. @return array{ok: bool, error: ?string} */
    public function renameValue(string $group, string $old, string $new): array
    {
        $new = mb_substr(Meta::clean($new), 0, self::MAX);
        if ($new === '') {
            return ['ok' => false, 'error' => 'A tag needs a name'];
        }
        $r = $this->update($group, function (Meta $m) use ($old, $new): ?string {
            $values = $m->all('value');
            if (!in_array($old, $values, true)) {
                return "No tag $old";
            }
            if ($old !== $new && in_array(mb_strtolower($new), array_map('mb_strtolower', $values), true)) {
                return "The tag $new exists already";
            }
            $m->setAll('value', array_map(fn (string $v): string => $v === $old ? $new : $v, $values));
            return null;
        });
        return $r['ok'] ? $this->rewriteSets($group, $old, $new) : $r;
    }

    /** Removes a value from the group and from every set. @return array{ok: bool, error: ?string} */
    public function removeValue(string $group, string $value): array
    {
        $r = $this->update($group, function (Meta $m) use ($value): ?string {
            $values = $m->all('value');
            if (!in_array($value, $values, true)) {
                return "No tag $value";
            }
            $m->setAll('value', array_values(array_diff($values, [$value])));
            return null;
        });
        return $r['ok'] ? $this->rewriteSets($group, $value, null) : $r;
    }

    /** Removes a group and its tags from every set. @return array{ok: bool, error: ?string} */
    public function removeGroup(string $group): array
    {
        if (!isset($this->groups()[$group])) {
            return ['ok' => false, 'error' => "No tag group $group"];
        }
        if (!@unlink($this->dir() . "/$group.txt")) {
            return ['ok' => false, 'error' => 'Could not delete the tag group'];
        }
        return $this->rewriteSets($group, null, null);
    }

    /**
     * Sets the tags of a set: group => value, '' removes the group's tag. With $onlyAdd (simple mode)
     * a tag the set has already is never changed or removed.
     *
     * @param array<string, string> $assign
     * @return array{ok: bool, error: ?string, tags: array<string, string>}
     */
    public function setTags(string $rawId, array $assign, bool $onlyAdd = false): array
    {
        $groups = $this->groups();
        foreach ($assign as $group => $value) {
            if (!isset($groups[$group])) {
                return ['ok' => false, 'error' => "No tag group $group", 'tags' => []];
            }
            if ($value !== '' && !in_array($value, $groups[$group]['values'], true)) {
                return ['ok' => false, 'error' => "No tag $value in {$groups[$group]['name']}", 'tags' => []];
            }
        }
        $tags = [];
        $error = $this->library->change($rawId, function (Meta $meta) use ($assign, $onlyAdd, &$tags): void {
            $tags = self::ofMeta($meta);
            foreach ($assign as $group => $value) {
                if ($onlyAdd && isset($tags[$group])) {
                    continue;
                }
                if ($value === '') {
                    unset($tags[$group]);
                } else {
                    $tags[$group] = $value;
                }
            }
            $meta->setAll('tag', array_map(fn (string $g, string $v): string => "$g=$v", array_keys($tags), $tags));
        });
        return ['ok' => $error === null, 'error' => $error, 'tags' => $error === null ? $tags : []];
    }

    /** @param \Closure(Meta): ?string $change @return array{ok: bool, error: ?string} */
    private function update(string $group, \Closure $change): array
    {
        $meta = preg_match(self::SLUG, $group) ? Meta::read($this->dir() . "/$group.txt") : null;
        if ($meta === null) {
            return ['ok' => false, 'error' => "No tag group $group"];
        }
        $error = $change($meta);
        if ($error !== null) {
            return ['ok' => false, 'error' => $error];
        }
        return $this->write($group, $meta) ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'Could not write the tag group'];
    }

    /** Every set with $group=$old gets $new (null removes the tag; $old null: any value). @return array{ok: bool, error: ?string} */
    private function rewriteSets(string $group, ?string $old, ?string $new): array
    {
        foreach ($this->library->list() as $set) {
            $current = $set['tags'][$group] ?? null;
            if ($current === null || ($old !== null && $current !== $old)) {
                continue;
            }
            $error = $this->library->change($set['id'], function (Meta $meta) use ($group, $new): void {
                $tags = self::ofMeta($meta);
                if ($new === null) {
                    unset($tags[$group]);
                } else {
                    $tags[$group] = $new;
                }
                $meta->setAll('tag', array_map(fn (string $g, string $v): string => "$g=$v", array_keys($tags), $tags));
            });
            if ($error !== null) {
                return ['ok' => false, 'error' => "{$set['id']}: $error"];
            }
        }
        return ['ok' => true, 'error' => null];
    }

    private function write(string $slug, Meta $meta): bool
    {
        $dir = $this->dir();
        return (is_dir($dir) || @mkdir($dir, 0777, true) || is_dir($dir)) && AtomicFile::write("$dir/$slug.txt", $meta->toString());
    }

    private function dir(): string
    {
        return $this->library->dataDir . '/tags';
    }
}

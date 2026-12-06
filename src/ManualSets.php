<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Adds a set by hand (#21): a brand without an online catalog, or a LEGO set no source has. The
 * instructions are uploaded PDFs and photos of a paper booklet (JPEG; they become one PDF, in the
 * order they were sent), plus an optional cover picture. The set is built in a hidden folder and
 * renamed into place like a download, with "source: manual".
 */
final class ManualSets
{
    public const MAX_FILES = 60;

    public function __construct(
        private readonly Library $library,
        private readonly Log $log,
        private readonly int $maxFileBytes = 100 * 1024 * 1024,
    ) {
    }

    /** A set number made from a name: "Grandma's Castle" gives "grandma-s-castle". */
    public static function numberFor(string $name): string
    {
        $number = trim(substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-'), 0, 40), '-');
        return $number === '' ? 'set' : $number;
    }

    /**
     * @param list<array{path: string, name: string}> $documents PDFs and JPEG photos, in order
     * @param ?array{path: string, name: string} $cover a JPEG or PNG picture of the set
     * @return array{ok: bool, error: ?string, status: int, id: ?string}
     */
    public function add(SetId $id, string $name, array $documents, ?array $cover): array
    {
        $name = mb_substr(Meta::clean($name), 0, 200);
        if ($name === '') {
            return $this->refuse(400, 'A set needs a name');
        }
        if (!is_dir($this->library->dataDir)) {
            return $this->refuse(500, 'The data folder does not exist');
        }
        if (count($documents) > self::MAX_FILES) {
            return $this->refuse(400, 'Too many files, at most ' . self::MAX_FILES);
        }
        $pdfs = [];
        $photos = [];
        foreach ($documents as $file) {
            $kind = $this->kind($file);
            if ($kind === 'pdf') {
                $pdfs[] = $file['path'];
            } elseif ($kind === 'jpeg') {
                $photos[] = $file['path'];
            } else {
                return $this->refuse(400, $kind === 'png' ? 'Photos of the booklet must be JPEG files, PNG is only accepted as the cover' : $kind);
            }
        }
        $coverKind = $cover === null ? null : $this->kind($cover);
        if ($cover !== null && !in_array($coverKind, ['jpeg', 'png'], true)) {
            return $this->refuse(400, $coverKind === 'pdf' ? 'The cover must be a JPEG or PNG picture' : (string) $coverKind);
        }

        $dir = $this->library->dataDir . '/sets/' . $id->brand;
        $tmp = "$dir/.tmp-{$id->number}-" . bin2hex(random_bytes(4));
        if (!@mkdir($tmp, 0777, true)) {
            return $this->refuse(500, 'Cannot create the set folder, check the permissions of the data folder');
        }
        $lock = Lock::acquire($this->library->dataDir, $id->path());
        $result = $this->library->dirOf($id) !== null
            ? $this->refuse(409, "The set {$id->id()} exists already")
            : $this->build($id, $name, $tmp, $pdfs, $photos, $cover === null ? null : ['path' => $cover['path'], 'ext' => $coverKind === 'png' ? 'png' : 'jpg']);
        Files::removeTree($tmp);
        $lock?->release();
        return $result;
    }

    /**
     * @param list<string> $pdfs
     * @param list<string> $photos
     * @param ?array{path: string, ext: string} $cover
     * @return array{ok: bool, error: ?string, status: int, id: ?string}
     */
    private function build(SetId $id, string $name, string $tmp, array $pdfs, array $photos, ?array $cover): array
    {
        $meta = Meta::parse('');
        foreach (['id' => $id->id(), 'brand' => $id->brand, 'number' => $id->number, 'name' => $name] as $key => $value) {
            $meta->set($key, $value);
        }
        $instructions = [];
        foreach ($pdfs as $i => $path) {
            $file = 'instruction-' . ($i + 1) . '.pdf';
            if (!@copy($path, "$tmp/$file")) {
                return $this->refuse(500, "Cannot write $file");
            }
            $instructions[] = $file;
        }
        $image = null;
        if ($photos !== []) {
            foreach ($photos as $i => $path) {
                if (!@copy($path, sprintf('%s/page-%03d.jpg', $tmp, $i + 1))) {
                    return $this->refuse(500, 'Cannot write the photos');
                }
            }
            $booklet = PdfBooklet::fromJpegs($photos);
            if ($booklet === null || !AtomicFile::write("$tmp/booklet.pdf", $booklet) || !@copy($photos[0], "$tmp/booklet.jpg")) {
                return $this->refuse(500, 'Cannot make a booklet of the photos');
            }
            $instructions[] = 'booklet.pdf';
            $image = 'booklet.jpg';
        }
        if ($cover !== null) {
            $image = "cover.{$cover['ext']}";
            if (!@copy($cover['path'], "$tmp/$image")) {
                return $this->refuse(500, 'Cannot write the cover picture');
            }
        }
        $meta->set('image', $image);
        $meta->setAll('instruction', $instructions);
        $today = gmdate('Y-m-d');
        $meta->set('source', 'manual');
        $meta->set('added', $today);
        $meta->set('updated', $today);
        $target = $this->library->dataDir . '/' . $id->path();
        if (!$this->library->save($tmp, $meta) || !@rename($tmp, $target)) {
            return $this->refuse(500, "Cannot move the set to $target");
        }
        $this->log->line($id->id(), 'added by hand: ' . count($pdfs) . ' PDFs, ' . count($photos) . " photos — '$name'");
        return ['ok' => true, 'error' => null, 'status' => 200, 'id' => $id->id()];
    }

    /** "pdf", "jpeg", "png", or the reason the file is refused. @param array{path: string, name: string} $file */
    private function kind(array $file): string
    {
        $label = mb_substr(Meta::clean(basename($file['name'])), 0, 80);
        $size = @filesize($file['path']);
        $head = $size === false ? false : @file_get_contents($file['path'], false, null, 0, 65536);
        if ($head === false || $size === 0) {
            return "$label cannot be read or is empty";
        }
        if ($size > $this->maxFileBytes) {
            return "$label is larger than " . intdiv($this->maxFileBytes, 1048576) . ' MB';
        }
        return match (true) {
            str_starts_with($head, '%PDF') => 'pdf',
            str_starts_with($head, "\x89PNG") => 'png',
            PdfBooklet::header((string) @file_get_contents($file['path'])) !== null => 'jpeg',
            default => "$label is neither a PDF nor a JPEG photo",
        };
    }

    /** @return array{ok: false, error: string, status: int, id: null} */
    private function refuse(int $status, string $error): array
    {
        return ['ok' => false, 'error' => $error, 'status' => $status, 'id' => null];
    }
}

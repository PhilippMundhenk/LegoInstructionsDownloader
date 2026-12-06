<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The pages of the 3D models (#42, docs/adr/0006-3d-viewer.md): the viewer of one set's model
 * (public/model.php, templates/model.php, js/model.js) and the page of the LDraw parts library and
 * the OMR list (public/ldraw.php, templates/ldraw.php, js/ldraw.js). The 3D block of the set page
 * (templates/set-model.php) gets its variables from block().
 */
final class ModelPage
{
    /** Keys js/model.js and js/ldraw.js use; they go into the page's own JSON (#model-i18n). */
    public const JS_KEYS = [
        'model.loading', 'model.failed', 'model.no_webgl', 'model.step_of', 'model.missing', 'model.working',
        'model.error', 'model.confirm_remove', 'model.started', 'status.network_error',
    ];

    /**
     * @param array<string, string> $cookie
     * @return array{0: int, 1: string}
     */
    public static function render(Library $library, I18n $i18n, array $cookie, string $assetVersion, string $rawId, ?Mode $mode = null): array
    {
        $id = SetId::parse($rawId);
        $dir = $id === null ? null : $library->dirOf($id);
        $set = $dir === null ? null : $library->info($dir, $id);
        $model = $set === null ? null : (new SetModel($library))->find($id);
        $html = Page::render('model', [
            'set' => $set, 'model' => $model, 'strings' => self::strings($i18n), 'assetVersion' => $assetVersion,
        ], $i18n, $cookie, $assetVersion, 'sets', ['js/model.js'], $set === null ? $i18n->t('model.not_found') : $i18n->t('model.title', [$set['title']]), $mode);
        return [$model === null ? 404 : 200, $html];
    }

    /** @param array<string, string> $cookie */
    public static function library(LdrawLibrary $parts, OmrClient $omr, I18n $i18n, array $cookie, string $assetVersion, ?Mode $mode = null): string
    {
        return Page::render('ldraw', [
            'library' => $parts->status(), 'omr' => $omr->status(), 'strings' => self::strings($i18n), 'assetVersion' => $assetVersion,
        ], $i18n, $cookie, $assetVersion, 'catalog', ['js/ldraw.js'], $i18n->t('model.library_title'), $mode);
    }

    /**
     * What the set page shows about a set's 3D model.
     *
     * @return array{model: ?array<string, string>, omr: ?array{omr: string, name: string}, strings: array<string, string>}
     */
    public static function block(Library $library, OmrClient $omr, SetId $id, I18n $i18n): array
    {
        return ['model' => (new SetModel($library))->find($id), 'omr' => $omr->find($id), 'strings' => self::strings($i18n)];
    }

    /** @return array<string, string> */
    private static function strings(I18n $i18n): array
    {
        $out = [];
        foreach (self::JS_KEYS as $key) {
            $out[$key] = $i18n->t($key);
        }
        return $out;
    }
}

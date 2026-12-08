<?php
/**
 * The tag filter of the parts area (#100): the select of the collection page (#tag-filter, values
 * "group=value") as a field of the page's filter bar (#157); public/js/parts.js submits its form on
 * change. With $inForm it is a field of the page's own GET form, otherwise its own form. Shown when
 * sets carry tags.
 *
 * @var array<string, string> $tagOptions "group=value" => label
 * @var string $tag the chosen one or ''
 * @var ?bool $inForm the page's filter form holds it
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
if ($tagOptions === []) {
    return;
}
$field = '<label class="parts-field"><span class="section-title">' . $t('tags.filter') . '</span><select id="tag-filter" name="tag"><option value="">' . $t('tags.filter_all') . '</option>';
foreach ($tagOptions as $key => $label) {
    $field .= '<option value="' . $e($key) . '"' . ($key === $tag ? ' selected' : '') . '>' . $e($label) . '</option>';
}
$field .= '</select></label>';
// inside the page's own filter form the field is one more filter; otherwise its own GET form, laid out
// as a field of the filter bar (display: contents)
echo ($inForm ?? false) ? $field : '<form class="parts-tag-form" method="get">' . $field . '</form>';

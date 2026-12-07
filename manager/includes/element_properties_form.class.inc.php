<?php

require_once __DIR__ . '/element_properties.class.inc.php';
require_once __DIR__ . '/element_types.class.inc.php';
require_once __DIR__ . '/field_row.class.inc.php';

/**
 * 要素の編集画面のプロパティの表（設定値の表示・編集）と、保存のときのフォームの読み取り。
 * 定義と設定値の扱いは EvoElementProperties、仕様は assets/docs/element-manifest.md
 *
 * フォームの名前: prop_value[名前]（list-multi は prop_value[名前][]）・prop_default[名前]（既定値を使う）・
 * prop_remove[名前]（定義に無い設定を消す）・prop_form（この表を出した印）。
 * manifest_path はフォームから受けない（DB の値を読む）
 */
final class EvoElementPropertiesForm
{
    /** プロパティの表を持つ種類か（manifest.json に properties を書ける種類） */
    public static function hasProperties(string $type): bool
    {
        $manifest = EvoElementTypes::manifest($type);
        return $manifest !== null && in_array('properties', $manifest['keys'], true);
    }

    /**
     * 編集画面の表（table）の中に置く行の HTML を返す。出す物が無ければ空文字。
     *
     * - プロパティを持つ種類: 状態の知らせ・識別子・版・パス・プロパティの行・定義に無い設定
     * - ほかの種類（チャンク・テンプレート・TV）: パスと版（manifest.json と結びついているときだけ）
     *
     * @param string $type EvoElementTypes の種類
     * @param array $row DB から読んだ要素の行（properties・manifest_path・version）。差し戻された入力を重ねたものを渡さない
     * @param array $input 差し戻された入力（prop_value など。画面の $content）。無ければ空
     * @param string $heading プロパティの見出し（言語ファイルの文）
     */
    public static function render(string $type, array $row, array $input = [], string $heading = ''): string
    {
        $info = EvoElementProperties::inspect($row);
        $version = trim((string) ($row['version'] ?? ''));
        if ($info['manifest'] && $version === '') {
            $version = $info['manifest']->version();
        }
        $html = '';

        if ($info['path'] !== '' || $version !== '') {
            $html .= self::metaRows($info, $version);
        }
        if (!self::hasProperties($type)) {
            return $html;
        }

        $html .= self::stateRow($info);
        $editable = $info['state'] !== 'manifest_error';
        $rows = $editable
            ? self::definitionRows($info, $input) . self::unknownRows($info, $input)
            : self::readOnlyRows($info);
        if ($rows === '') {
            return $html;
        }
        // 見出しの行に、表を出した印（prop_form）を入れる。印が無い送信は、保存でプロパティを変えない
        return $html . '<tr><td colspan="2"><strong>' . hsc($heading) . '</strong>'
            . ($editable ? '<input type="hidden" name="prop_form" value="1">' : '') . '</td></tr>' . $rows;
    }

    /**
     * 保存のとき、フォームから新しい properties 列の文字列を作る。
     *
     * $id の行（DB）の properties・manifest_path を読み、定義と今の設定値を決める。manifest_path は POST を見ない。
     * properties が null なら、列を書き換えない（表を出していない・新規・manifest.json を読めない状態・書き換える物が無い）。
     * errors は画面へ戻すときの文（空なら保存してよい）
     *
     * @return array{properties: ?string, errors: string[]}
     */
    public static function fromPost(string $type, int $id): array
    {
        $none = ['properties' => null, 'errors' => []];
        $definition = EvoElementTypes::get($type);
        if (!self::hasProperties($type) || !$definition || $id <= 0 || !postv('prop_form')) {
            return $none;
        }
        $row = db()->getRow(db()->select('properties,manifest_path', "[+prefix+]{$definition['table']}", where('id', '=', (int) $id)));
        if (!$row) {
            return $none;
        }
        $info = EvoElementProperties::inspect($row);
        if ($info['state'] === 'none' || $info['state'] === 'manifest_error') {
            return $none;
        }

        $posted = [];
        foreach (self::postedArray('prop_value') as $name => $value) {
            if (is_array($value)) {
                // list-multi は、何も選ばなくても送られる空の hidden を除く
                $value = array_values(array_filter($value, static function ($item) {
                    return $item !== '';
                }));
            }
            $posted[$name] = $value;
        }
        $result = EvoElementProperties::valuesFromForm(
            $info['definitions'],
            $info['values'],
            $posted,
            self::postedArray('prop_default'),
            self::postedArray('prop_remove')
        );
        if ($result['errors']) {
            $messages = [lang('element_prop_error_head')];
            foreach ($result['errors'] as $error) {
                $label = $info['definitions'][$error['name']]['label'] ?? $error['name'];
                $messages[] = sprintf(lang('element_prop_error_' . $error['code']), $label);
            }
            return ['properties' => null, 'errors' => $messages];
        }
        $definitions = $info['state'] === 'definitions' ? $info['definitions'] : null;
        return ['properties' => EvoElementProperties::encode($result['values'], $definitions), 'errors' => []];
    }

    /** POST の配列の欄を、名前（文字列）をキーにして返す。配列でなければ空 */
    private static function postedArray(string $key): array
    {
        $posted = postv($key, []);
        if (!is_array($posted)) {
            return [];
        }
        $result = [];
        foreach ($posted as $name => $value) {
            $result[(string) $name] = $value;
        }
        return $result;
    }

    /** 識別子・版・パスを、読むだけの行で出す */
    private static function metaRows(array $info, string $version): string
    {
        $html = '';
        if ($info['manifest']) {
            $html .= EvoFieldRow::render([
                'field' => 'manifest-identifier',
                'label' => hsc(lang('element_manifest_identifier')),
                'body' => hsc($info['manifest']->identifier()),
            ]);
        }
        if ($version !== '') {
            $html .= EvoFieldRow::render([
                'field' => 'manifest-version',
                'label' => hsc(lang('element_manifest_version')),
                'body' => hsc($version),
            ]);
        }
        if ($info['path'] !== '') {
            $html .= EvoFieldRow::render([
                'field' => 'manifest-path',
                'label' => hsc(lang('element_manifest_path')),
                'body' => '<code>' . hsc($info['path']) . '</code>',
            ]);
        }
        return $html;
    }

    /** 状態の知らせ（manifest.json が読めない・manifest.json が無い・定義が無い）。正しい状態と何も無い状態は出さない */
    private static function stateRow(array $info): string
    {
        switch ($info['state']) {
            case 'manifest_error':
                $reasons = [];
                foreach ($info['errors'] as $error) {
                    $reasons[] = ($error['path'] !== '' ? $error['path'] . ' ' : '') . $error['message'];
                }
                $body = '<span class="warning">' . hsc(sprintf(lang('element_manifest_error'), implode(' / ', $reasons))) . '</span>';
                break;
            case 'definitions':
                $body = hsc(lang('element_manifest_missing'));
                break;
            case 'values_only':
                $body = '<span class="warning">' . hsc(lang('element_prop_definitions_lost')) . '</span>';
                break;
            default:
                return '';
        }
        return EvoFieldRow::render(['field' => 'manifest-state', 'label' => '', 'body' => $body]);
    }

    /** 定義ごとの行 */
    private static function definitionRows(array $info, array $input): string
    {
        if ($info['state'] !== 'manifest' && $info['state'] !== 'definitions') {
            return '';
        }
        $returned = !empty($input['prop_form']);
        $html = '';
        $i = 0;
        foreach ($info['definitions'] as $name => $definition) {
            $name = (string) $name;
            $i++;
            $hasValue = array_key_exists($name, $info['values']);
            $default = array_key_exists('default', $definition) ? $definition['default'] : null;
            $current = $hasValue ? $info['values'][$name] : $default;
            $useDefault = !$hasValue;
            if ($returned) {
                $useDefault = !empty($input['prop_default'][$name]);
                if (isset($input['prop_value'][$name])) {
                    $current = $input['prop_value'][$name];
                } elseif (!$useDefault && ($definition['type'] ?? 'string') === 'list-multi') {
                    $current = [];
                }
            }
            $controlId = "prop-value-{$i}";
            $label = hsc($definition['label']);
            if (!empty($definition['required'])) {
                $label .= ' <span class="warning" title="' . hsc(lang('required_field')) . '">*</span>';
            }
            $type = $definition['type'] ?? 'string';
            if ($type !== 'list-multi') {
                $label = '<label for="' . $controlId . '">' . $label . '</label>';
            }
            $html .= EvoFieldRow::render([
                'field' => 'prop-' . $name,
                'label' => $label,
                'body' => self::control($name, $definition, $current, $default, $useDefault, $controlId),
                'help' => hsc((string) ($definition['description'] ?? '')),
            ]);
        }
        return $html;
    }

    /**
     * 入力欄と「既定値を使う」。既定値を使うときは入力欄に既定値を出し、触れなくする（disabled）。
     * 「既定値を使う」を押したときの切り替えは element-properties.js（EvoPropertyDefaults）
     *
     * @param mixed $current 欄に出す値（文字列・整数・list-multi は文字列の配列。無ければ null）
     * @param mixed $default 既定値（定義に無ければ null）
     */
    private static function control(
        string $name,
        array $definition,
        $current,
        $default,
        bool $useDefault,
        string $controlId
    ): string {
        $type = $definition['type'] ?? 'string';
        $options = (array) ($definition['options'] ?? []);
        $field = 'prop_value[' . hsc($name) . ']';
        $disabled = $useDefault ? ' disabled' : '';
        $text = is_array($current) ? implode(',', $current) : (string) ($current ?? '');

        switch ($type) {
            case 'textarea':
                $control = '<textarea id="' . $controlId . '" name="' . $field . '" style="width:300px;height:4em;"' . $disabled . '>'
                    . hsc($text) . '</textarea>';
                break;
            case 'integer':
                $control = '<input id="' . $controlId . '" type="text" inputmode="numeric" name="' . $field . '" value="' . hsc($text)
                    . '" class="inputBox" style="width:100px;"' . $disabled . '>';
                break;
            case 'list':
                $control = self::selectControl($controlId, $field, $options, $text, $default !== null, $disabled);
                break;
            case 'list-multi':
                $control = self::choicesControl($field, $options, is_array($current) ? $current : self::splitChoices($text), $disabled);
                break;
            default:
                $control = '<input id="' . $controlId . '" type="text" name="' . $field . '" value="' . hsc($text)
                    . '" class="inputBox" style="width:300px;"' . $disabled . '>';
        }

        $defaultJson = json_encode(
            $default === null ? null : (is_array($default) ? array_values(array_map('strval', $default)) : (string) $default),
            JSON_UNESCAPED_UNICODE
        );
        return '<div data-prop data-default="' . hsc($defaultJson) . '">'
            . '<div data-prop-controls>' . $control . '</div>'
            . '<label class="clickable-label"><input type="checkbox" name="prop_default[' . hsc($name) . ']" value="1"'
            . ($useDefault ? ' checked' : '') . ' data-prop-use-default> ' . hsc(lang('element_prop_use_default')) . '</label>'
            . '</div>';
    }

    /** 1 つ選ぶ。今の値が選択肢に無いときは、その値を選択肢に足して選んだままにする（保存しても変わらない） */
    private static function selectControl(string $controlId, string $field, array $options, string $value, bool $hasDefault, string $disabled): string
    {
        $html = '<select id="' . $controlId . '" name="' . $field . '" style="width:300px;"' . $disabled . '>';
        if (!$hasDefault && !in_array('', $options, true) && $value === '') {
            // 既定値が無く未設定のとき、先頭の選択肢を選んでいるように見せない
            $html .= '<option value="" selected></option>';
        } elseif (!in_array($value, array_map('strval', $options), true)) {
            $shown = $value === '' ? lang('element_prop_empty') : $value;
            $html .= '<option value="' . hsc($value) . '" selected>' . hsc(sprintf(lang('element_prop_not_listed'), $shown)) . '</option>';
        }
        foreach ($options as $option) {
            $option = (string) $option;
            $html .= '<option value="' . hsc($option) . '"' . ($option === $value ? ' selected' : '') . '>' . hsc($option) . '</option>';
        }
        return $html . '</select>';
    }

    /** いくつか選ぶ。今の値に選択肢に無い項目があるときは、その項目も選んだ形で足す */
    private static function choicesControl(string $field, array $options, array $selected, string $disabled): string
    {
        $options = array_map('strval', $options);
        $selected = array_map('strval', $selected);
        // 何も選ばなかったことが分かるように、空の項目を先に送る（保存の処理が取り除く）
        $html = '<input type="hidden" name="' . $field . '[]" value=""' . $disabled . '>';
        foreach (array_merge($options, array_diff($selected, $options)) as $option) {
            $label = in_array($option, $options, true) ? hsc($option) : hsc(sprintf(lang('element_prop_not_listed'), $option));
            $html .= '<div><label><input type="checkbox" name="' . $field . '[]" value="' . hsc($option) . '"'
                . (in_array($option, $selected, true) ? ' checked' : '') . $disabled . '> ' . $label . '</label></div>';
        }
        return $html;
    }

    /** カンマ区切りの文字列を、項目の配列にする（差し戻された入力が配列でないとき） */
    private static function splitChoices(string $text): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $text)), static function ($item) {
            return $item !== '';
        }));
    }

    /** 定義に無い設定の行（名前と値と、消すチェック） */
    private static function unknownRows(array $info, array $input): string
    {
        if (!$info['unknown'] || $info['state'] === 'manifest_error') {
            return '';
        }
        $html = EvoFieldRow::render([
            'field' => 'prop-unknown',
            'label' => hsc(lang('element_prop_unknown')),
            'body' => '',
            'help' => hsc(lang('element_prop_unknown_help')),
        ]);
        foreach ($info['unknown'] as $name => $value) {
            $name = (string) $name;
            $checked = !empty($input['prop_remove'][$name]);
            $html .= EvoFieldRow::render([
                'field' => 'prop-unknown-' . $name,
                'label' => hsc($name),
                'body' => '<code>' . hsc(self::display($value)) . '</code> '
                    . '<label class="clickable-label"><input type="checkbox" name="prop_remove[' . hsc($name) . ']" value="1"'
                    . ($checked ? ' checked' : '') . '> ' . hsc(lang('element_prop_remove')) . '</label>',
            ]);
        }
        return $html;
    }

    /** manifest.json を読めないとき: 今の設定値を名前と値で出す（保存しても変えない） */
    private static function readOnlyRows(array $info): string
    {
        $html = '';
        foreach (EvoElementProperties::effective($info['definitions'], $info['values']) as $name => $value) {
            $html .= EvoFieldRow::render([
                'field' => 'prop-' . $name,
                'label' => hsc($name),
                'body' => '<code>' . hsc($value) . '</code>',
            ]);
        }
        return $html;
    }

    /** @param mixed $value */
    private static function display($value): string
    {
        return is_array($value) ? implode(',', $value) : (string) $value;
    }
}

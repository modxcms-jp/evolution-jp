<?php

require_once __DIR__ . '/element_properties.class.inc.php';
require_once __DIR__ . '/element_types.class.inc.php';
require_once __DIR__ . '/field_row.class.inc.php';

/**
 * 要素の編集画面のプロパティの表（設定値の表示・編集）と、保存のときのフォームの読み取り。
 * 定義と設定値の扱いは EvoElementProperties、仕様は assets/docs/element-manifest.md
 *
 * フォームの名前: prop_value[名前]（list-multi は prop_value[名前][]）・prop_remove[名前]（定義に無い設定を消す）・
 * prop_form（この表を出した印）。manifest_path はフォームから受けない（DB の値を読む）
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
     * 要素そのものの情報（識別子・バージョン・manifest.json の場所）の行の HTML を返す。編集画面の表（table）の中の
     * カテゴリー・説明の近くに置く（スニペット・プラグイン・モジュールは「設定」タブ。プロパティの表には含めない）。
     * manifest.json と結びついているか、バージョンがあるときだけ出す。無ければ空文字。
     *
     * @param string $type EvoElementTypes の種類
     * @param array $row DB から読んだ要素の行（properties・manifest_path・version）
     */
    public static function render(string $type, array $row): string
    {
        $info = EvoElementProperties::inspect($row);
        return self::metaRows($info, self::versionOf($info, $row));
    }

    /**
     * プロパティを持つ種類（スニペット・プラグイン・モジュール）の「プロパティ」タブ（tab-page）を返す。出す物が無ければ空文字。
     *
     * 中身は、先頭に状態の知らせ（manifest.json を読めない・設定値だけが残っている）、表にプロパティの行・定義に無い設定。
     * $leadingRows は表の先頭に置く行（プラグインとスニペットの「パラメーターの取り込み」）。
     * 識別子・バージョン・パスは含めない（render()）。知らせ・行・$leadingRows のどれも無ければタブを出さない
     *
     * @param string $type EvoElementTypes の種類
     * @param array $row DB から読んだ要素の行（properties・manifest_path・version）。差し戻された入力を重ねたものを渡さない
     * @param array $input 差し戻された入力（prop_value など。画面の $content）。無ければ空
     * @param string $leadingRows 表の先頭に置く行の HTML
     */
    public static function tab(string $type, array $row, array $input = [], string $leadingRows = ''): string
    {
        $info = EvoElementProperties::inspect($row);
        $editable = self::hasProperties($type) && in_array($info['state'], ['manifest', 'definitions', 'values_only'], true);
        $rows = $leadingRows;
        if (self::hasProperties($type)) {
            $rows .= $info['state'] === 'manifest_error'
                ? self::readOnlyRows($info)
                : self::definitionRows($info, $input) . self::unknownRows($info, $input);
        }
        $notice = self::hasProperties($type) ? self::notice($info) : '';
        if ($rows === '' && $notice === '') {
            return '';
        }
        // 表を出した印（prop_form）。印が無い送信は、保存でプロパティを変えない
        return '<div class="tab-page" id="tabProps"><h2 class="tab">' . hsc(lang('settings_properties')) . '</h2>'
            . $notice
            . ($editable ? '<input type="hidden" name="prop_form" value="1">' : '')
            . ($rows !== '' ? '<table>' . $rows . '</table>' : '')
            . '</div>';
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

        $result = EvoElementProperties::valuesFromForm(
            $info['definitions'],
            $info['values'],
            self::cleanPosted(self::postedArray('prop_value')),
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

    /**
     * 送られた prop_value から、list-multi の空の項目を除く。list-multi は何も選ばなくても送られるように、
     * 空の hidden を先に付けている（choicesControl()）。保存（fromPost()）と、差し戻しの表示（definitionRows()）の両方で通す
     *
     * @param array<string, mixed> $values 名前 => 文字列か、list-multi の文字列の配列
     */
    private static function cleanPosted(array $values): array
    {
        foreach ($values as $name => $value) {
            if (is_array($value)) {
                $values[$name] = array_values(array_filter($value, static function ($item) {
                    return is_string($item) && $item !== '';
                }));
            }
        }
        return $values;
    }

    /** バージョンの列が空なら、manifest.json の version を使う */
    private static function versionOf(array $info, array $row): string
    {
        $version = trim((string) ($row['version'] ?? ''));
        if ($version === '' && $info['manifest']) {
            $version = $info['manifest']->version();
        }
        return $version;
    }

    /** 識別子・バージョン・パスを、読むだけの行で出す。manifest.json と結びついていなくても、バージョンかパスがあれば出す */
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

    /**
     * 状態の知らせを、タブの先頭に出す。manifest.json を読めないとき（manifest_error）と、定義が失われて設定値だけが残っているとき
     * （values_only）だけ。manifest.json が無く DB に定義がある状態（definitions）は、利用者にできることが無いので出さない。
     * 表の外の段落で、バージョンの行の説明に見えないようにする
     */
    private static function notice(array $info): string
    {
        switch ($info['state']) {
            case 'manifest_error':
                $reasons = [];
                foreach ($info['errors'] as $error) {
                    $reasons[] = ($error['path'] !== '' ? $error['path'] . ' ' : '') . $error['message'];
                }
                return '<p class="warning" role="status">'
                    . hsc(sprintf(lang('element_manifest_error'), $info['path'], implode(' / ', $reasons))) . '</p>';
            case 'values_only':
                return '<p class="warning" role="status">' . hsc(lang('element_prop_definitions_lost')) . '</p>';
        }
        return '';
    }

    /** 定義ごとの行 */
    private static function definitionRows(array $info, array $input): string
    {
        $html = '';
        $returned = !empty($input['prop_form']);
        $inputValues = $returned && is_array($input['prop_value'] ?? null) ? self::cleanPosted($input['prop_value']) : [];
        $i = 0;
        foreach ($info['definitions'] as $name => $definition) {
            $name = (string) $name;
            $i++;
            $default = array_key_exists('default', $definition) ? $definition['default'] : null;
            $current = $default;
            if (array_key_exists($name, $info['values'])) {
                $current = $info['values'][$name];
            }
            if (array_key_exists($name, $inputValues)) {
                // 差し戻されたときは、送られた値をそのまま出す
                $current = $inputValues[$name];
            }
            $type = $definition['type'] ?? 'string';
            $controlId = "prop-value-{$i}";
            $label = hsc($definition['label']);
            if (!empty($definition['required'])) {
                $label .= ' <span class="warning" title="' . hsc(lang('required_field')) . '">*</span>';
            }
            if ($type !== 'list-multi') {
                $label = '<label for="' . $controlId . '">' . $label . '</label>';
            }
            $changed = !self::sameAsDefault($type, $current, $default);
            $html .= EvoFieldRow::render([
                'field' => 'prop-' . $name,
                'label' => $label,
                'label_extra' => self::resetButton($changed),
                'body' => self::control($name, $definition, $current, $default, $controlId, $changed),
                'help' => hsc((string) ($definition['description'] ?? '')),
            ]);
        }
        return $html;
    }

    /**
     * 値が既定値と同じか（element-properties.js の比べ方と同じ。保存の比べ方は EvoElementProperties::valuesFromForm()）。
     * list-multi は並びを問わず集合で、ほかは改行を LF にそろえて比べる。既定値が無いときは、空を同じとする
     *
     * @param mixed $value
     * @param mixed $default
     */
    private static function sameAsDefault(string $type, $value, $default): bool
    {
        $normalize = static function ($v) use ($type): string {
            if ($type === 'list-multi') {
                $items = is_array($v) ? $v : explode(',', (string) $v);
                $items = array_unique(array_filter(array_map('trim', array_map('strval', $items)), 'strlen'));
                sort($items);
                return implode("\n", $items);
            }
            return str_replace(["\r\n", "\r"], "\n", is_array($v) ? implode(',', $v) : (string) ($v ?? ''));
        };
        return $normalize($value) === $normalize($default);
    }

    /** 既定値に戻すボタン。既定値と違うときだけ出す（element-properties.js が切り替える）。アイコンは CSS（forms.css の .evo-prop-reset） */
    private static function resetButton(bool $changed): string
    {
        $label = hsc(lang('element_prop_reset'));
        return ' <button type="button" class="evo-prop-reset" data-prop-reset title="' . $label . '" aria-label="' . $label . '"'
            . ($changed ? '' : ' hidden') . '></button>';
    }

    /**
     * 入力欄と、既定値の知らせ。入力欄はいつも触れる。既定値と違うときだけ、既定値を灰色で出す（既定値に戻すボタンと同じ条件）。
     * 値が既定値と違うかの切り替えと、ボタンを押したときの戻しは element-properties.js（EvoPropertyDefaults）
     *
     * @param mixed $current 欄に出す値（文字列・整数・list-multi は文字列の配列。無ければ null）
     * @param mixed $default 既定値（定義に無ければ null）
     */
    private static function control(string $name, array $definition, $current, $default, string $controlId, bool $changed): string
    {
        $type = $definition['type'] ?? 'string';
        $options = (array) ($definition['options'] ?? []);
        $field = 'prop_value[' . hsc($name) . ']';
        $text = is_array($current) ? implode(',', $current) : (string) ($current ?? '');

        switch ($type) {
            case 'textarea':
                // 開始タグの直後の改行は読み飛ばされるので、先頭の改行が消えないように 1 つ足す
                $control = '<textarea id="' . $controlId . '" name="' . $field . '" style="width:300px;height:4em;">' . "\n"
                    . hsc($text) . '</textarea>';
                break;
            case 'integer':
                $control = '<input id="' . $controlId . '" type="text" inputmode="numeric" name="' . $field . '" value="' . hsc($text)
                    . '" class="inputBox" style="width:100px;">';
                break;
            case 'list':
                $control = self::selectControl($controlId, $field, $options, $text, $default !== null);
                break;
            case 'list-multi':
                $control = self::choicesControl($field, $options, is_array($current) ? $current : self::splitChoices($text));
                break;
            default:
                $control = '<input id="' . $controlId . '" type="text" name="' . $field . '" value="' . hsc($text)
                    . '" class="inputBox" style="width:300px;">';
        }

        $defaultJson = json_encode(
            $default === null ? null : (is_array($default) ? array_values(array_map('strval', $default)) : (string) $default),
            JSON_UNESCAPED_UNICODE
        );
        $hint = '';
        if ($default !== null) {
            $shown = is_array($default) ? implode(', ', $default) : (string) $default;
            $hint = '<div class="form-text" data-prop-default-hint' . ($changed ? '' : ' hidden') . '>'
                . hsc(sprintf(lang('element_prop_default'), $shown === '' ? lang('element_prop_empty') : $shown)) . '</div>';
        }
        return '<div data-prop data-type="' . hsc($type) . '" data-default="' . hsc($defaultJson) . '">'
            . '<div data-prop-controls>' . $control . '</div>' . $hint . '</div>';
    }

    /** 1 つ選ぶ。今の値が選択肢に無いときは、その値を選択肢に足して選んだままにする（保存しても変わらない） */
    private static function selectControl(string $controlId, string $field, array $options, string $value, bool $hasDefault): string
    {
        $html = '<select id="' . $controlId . '" name="' . $field . '" style="width:300px;">';
        if (!$hasDefault && !in_array('', $options, true)) {
            // 既定値が無いときは、未設定に戻せるように空の選択肢を置く（未設定のとき、先頭の選択肢を選んでいるように見せない）
            $html .= '<option value=""' . ($value === '' ? ' selected' : '') . '></option>';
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
    private static function choicesControl(string $field, array $options, array $selected): string
    {
        $options = array_map('strval', $options);
        $selected = array_map('strval', $selected);
        // 何も選ばなかったことが分かるように、空の項目を先に送る（cleanPosted() が取り除く）
        $html = '<input type="hidden" name="' . $field . '[]" value="">';
        foreach (array_merge($options, array_diff($selected, $options)) as $option) {
            $label = in_array($option, $options, true) ? hsc($option) : hsc(sprintf(lang('element_prop_not_listed'), $option));
            $html .= '<div><label><input type="checkbox" name="' . $field . '[]" value="' . hsc($option) . '"'
                . (in_array($option, $selected, true) ? ' checked' : '') . '> ' . $label . '</label></div>';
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
        $html = '';
        foreach ($info['unknown'] as $name => $value) {
            $name = (string) $name;
            $checked = !empty($input['prop_remove'][$name]);
            $html .= EvoFieldRow::render([
                'field' => 'prop-unknown-' . $name,
                'label' => hsc($name),
                'body' => '<code>' . hsc(self::display($value)) . '</code> '
                    . '<label class="clickable-label"><input type="checkbox" name="prop_remove[' . hsc($name) . ']" value="1"'
                    . ($checked ? ' checked' : '') . '> ' . hsc(lang('element_prop_remove')) . '</label>',
                'help' => hsc(lang('element_prop_unknown_help')),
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

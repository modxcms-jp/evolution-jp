<?php

require_once __DIR__ . '/element_body.class.inc.php';
require_once __DIR__ . '/element_file.class.inc.php';
require_once __DIR__ . '/element_properties.class.inc.php';
require_once __DIR__ . '/element_types.class.inc.php';
require_once __DIR__ . '/field_row.class.inc.php';

/**
 * 要素の編集画面のプロパティの表（設定値の表示・編集）と、保存のときのフォームの読み取り。
 * 定義と設定値の扱いは EvoElementProperties、仕様は assets/docs/element-manifest.md
 *
 * フォームの名前: prop_value[名前]（list-multi は prop_value[名前][]。定義の無い設定値＝追加のパラメーターも同じ）・
 * prop_remove[名前]（manifest.json の無い要素の、DB の定義の行を消す）・prop_new_name[]・prop_new_value[]（足す名前と値の組）・
 * prop_form（この表を出した印）。manifest_path はフォームから受けない（DB の値を読む）
 */
final class EvoElementPropertiesForm
{
    /** list の選択肢がこの数以下なら、セレクトでなくラジオボタンにする */
    private const RADIO_MAX_OPTIONS = 3;

    /** プロパティの表を持つ種類か（manifest.json に properties を書ける種類） */
    public static function hasProperties(string $type): bool
    {
        $manifest = EvoElementTypes::manifest($type);
        return $manifest !== null && in_array('properties', $manifest['keys'], true);
    }

    /**
     * 要素そのものの情報（識別子・バージョン・manifest.json の場所・作成日時・更新日時）の行の HTML を返す。編集画面の表（table）の中の
     * カテゴリー・説明の近くに置く（スニペット・プラグイン・モジュールは「設定」タブ。プロパティの表には含めない）。
     * 識別子・バージョン・場所の行は、manifest.json と結びついているか、バージョンがあるときだけ出す。
     * 作成日時・更新日時の行は、timestampRows() の条件（記録する種類の、保存済みの要素）で出す。どちらも無ければ空文字。
     *
     * @param string $type EvoElementTypes の種類
     * @param array $row DB から読んだ要素の行（全部の列）。新規は空の配列
     */
    public static function render(string $type, array $row): string
    {
        $info = EvoElementProperties::inspect($row);
        $version = self::versionOf($info, $row);
        // ファイルにも保存している要素は、識別子と中身の表示だけに manifest.json を使う
        if (EvoElementFile::isMirrored($row)) {
            try {
                $info['manifest'] = EvoElementFile::manifest($info['path']);
            } catch (EvoElementManifestException $e) {
                // 読めないことは、ファイルへの保存の行が表示する
            }
        }
        return self::metaRows($info, $version)
            . self::timestampRows($type, $row)
            . self::fileRow($type, $row, $info);
    }

    /**
     * 作成日時・更新日時の行（記録する種類で、保存済みの行だけ。新規の画面には出さない）。
     * 作成日時が 0（記録が無い）なら行ごと出さない。更新日時は 0 なら「-」。読み取り専用で開いた画面にも出す
     */
    private static function timestampRows(string $type, array $row): string
    {
        if (!EvoElementTypes::hasTimestamps($type) || (int) ($row['id'] ?? 0) < 1) {
            return '';
        }
        $html = '';
        foreach (['createdon', 'editedon'] as $field) {
            $time = (int) ($row[$field] ?? 0);
            if ($time === 0 && $field === 'createdon') {
                continue;
            }
            $html .= EvoFieldRow::render([
                'field' => $field,
                'label' => hsc(lang($field)),
                'body' => hsc($time ? evo()->toDateFormat($time) : '-'),
            ]);
        }
        return $html;
    }

    /**
     * 「ファイルへの保存」の行。データベースだけか、ファイルにも保存しているかを出し、保存できる人にはボタンも出す。
     * 新規の画面と、同梱・外から入れたスニペット・プラグイン・モジュール・テンプレート変数（assets/elements/ の外の
     * manifest.json が読める行）には出さない。内容の違いは fileNotice() が出す。ボタンの処理は a=137
     */
    private static function fileRow(string $type, array $row, array $info): string
    {
        $definition = EvoElementTypes::get($type);
        $id = (int) ($row['id'] ?? 0);
        if (!$definition || $id < 1) {
            return '';
        }
        $readOnly = manager()->isElementFormReadOnly($type);
        if (EvoElementFile::isMirrored($row)) {
            return self::fileFieldRow(
                hsc(sprintf(lang('element_file_same'), dirname($info['path']) . '/'))
                    . ($readOnly ? '' : ' ' . self::fileButton($type, $id, 'stop', true)),
                lang('element_file_same_help')
            );
        }
        if ($readOnly || ($info['state'] === 'manifest' && !in_array($type, ['chunk', 'template'], true))) {
            return '';
        }
        $path = EvoElementManifestWriter::relativePath($type, (string) ($row[$definition['name_field']] ?? ''), $id);
        return self::fileFieldRow(
            hsc(lang('element_file_none')) . ' ' . self::fileButton($type, $id, 'start'),
            sprintf(lang('element_file_start_help'), dirname($path) . '/')
        );
    }

    /**
     * ファイルと DB の内容が違うときの知らせと、どちらかにそろえるボタン。どのタブからも見えるように、編集画面のタブの上に置く。
     * 同じとき・ファイルに保存していないときは空文字
     */
    public static function fileNotice(string $type, array $row): string
    {
        $differences = EvoElementFile::isMirrored($row) ? EvoElementFile::differences($type, $row) : [];
        if (!$differences) {
            return '';
        }
        $buttons = manager()->isElementFormReadOnly($type)
            ? ''
            : ' ' . self::fileButton($type, (int) $row['id'], 'import', true) . ' ' . self::overwriteButton();
        return '<div class="errmsg" role="status" data-field="element-file-differs"><strong>'
            . hsc(sprintf(lang('element_file_differs'), implode(lang('element_file_separator'), $differences)))
            . '</strong>' . $buttons . '<br>' . hsc(lang('element_file_differs_help')) . '</div>';
    }

    private static function fileButton(string $type, int $id, string $op, bool $confirm = false): string
    {
        $url = 'index.php?' . http_build_query(['a' => 137, 'element_type' => $type, 'id' => $id, 'op' => $op], '', '&');
        return '<input type="button" value="' . hsc(lang("element_file_{$op}")) . '" data-evo-post data-href="' . hsc($url) . '"'
            . ($confirm ? ' data-evo-confirm="' . hsc(hsc(lang("confirm_element_file_{$op}"))) . '"' : '') . '>';
    }

    /** 「ファイルを上書きする」。確認のあと、この画面の保存としてフォームを送る（element-manifest-view.js） */
    private static function overwriteButton(): string
    {
        return '<input type="button" value="' . hsc(lang('element_file_overwrite')) . '" data-element-file-overwrite'
            . ' data-evo-confirm="' . hsc(hsc(lang('confirm_element_file_overwrite'))) . '">';
    }

    private static function fileFieldRow(string $body, string $help): string
    {
        return EvoFieldRow::render([
            'field' => 'element-file',
            'label' => hsc(lang('element_file_label')),
            'body' => $body,
            'help' => hsc($help),
        ]);
    }

    /**
     * 「本体」の行。同梱の要素の本体を、同梱のファイルと DB のどちらから実行しているかと、切り替えるボタン（a=153。
     * 保存できる人の、保存済みの行にだけ出す）。編集画面は「メイン」タブの本体の欄の上に置く。同梱でない要素は空文字。
     * ファイルを実行する行で本体のファイルを読めないときは、実行できないことを出す
     *
     * @param string $type snippet・plugin・module
     * @param array $row DB から読んだ要素の行。新規は空の配列。差し戻された入力を重ねたものを渡さない
     */
    public static function bodyRow(string $type, array $row): string
    {
        if ((string) ($row['manifest_path'] ?? '') === '') {
            return '';
        }
        $isFile = EvoElementBody::isFileRow($row);
        $manifest = EvoElementProperties::inspect($row)['manifest'];
        if ($manifest && ($manifest->type() !== $type || !EvoElementBody::isBundled($manifest))) {
            return '';
        }
        if (!$manifest || ($isFile && EvoElementBody::fileBody($row) === null)) {
            return $isFile ? self::bodyFieldRow(hsc(lang('element_body_unreadable'))) : '';
        }
        if ($isFile) {
            $text = lang('element_body_file');
            $help = lang('element_body_file_help');
        } else {
            try {
                $state = EvoElementBody::state($manifest, (string) ($row[EvoElementTypes::manifest($type)['body_field']] ?? ''));
            } catch (EvoElementManifestException $e) {
                evo()->logEvent(0, 3, $e->getMessage(), 'Element body');
                return '';
            }
            $text = lang('element_body_' . $state);
            $help = lang('element_body_db_help');
        }

        $body = hsc($text);
        $id = (int) ($row['id'] ?? 0);
        if ($id > 0 && !manager()->isElementFormReadOnly($type)) {
            $source = $isFile ? EvoElementBody::SOURCE_DB : EvoElementBody::SOURCE_FILE;
            $url = 'index.php?' . http_build_query(['a' => 153, 'element_type' => $type, 'id' => $id, 'source' => $source], '', '&');
            $body .= ' <input type="button" value="' . hsc(lang("element_body_to_{$source}")) . '" data-evo-post'
                . ' data-href="' . hsc($url) . '" data-evo-confirm="' . hsc(lang("confirm_element_body_to_{$source}")) . '">';
        }
        return self::bodyFieldRow($body, hsc($help));
    }

    private static function bodyFieldRow(string $body, string $help = ''): string
    {
        return EvoFieldRow::render([
            'field' => 'element-body',
            'label' => hsc(lang('element_body_label')),
            'body' => $body,
            'help' => $help,
        ]);
    }

    /** 同梱の要素が、同梱のファイルでなく DB の本体で動いているときの印（一覧の説明の欄） */
    public static function bodySourceBadge(array $row): string
    {
        if (($row['body_source'] ?? null) !== EvoElementBody::SOURCE_DB || (string) ($row['manifest_path'] ?? '') === '') {
            return '';
        }
        try {
            $manifest = EvoElementProperties::manifest((string) $row['manifest_path']);
        } catch (EvoElementManifestException $e) {
            return '';
        }
        if (!EvoElementBody::isBundled($manifest)) {
            return '';
        }
        return ' <span class="warning" title="' . hsc(lang('element_body_db_help')) . '">' . hsc(lang('element_body_db_short')) . '</span>';
    }

    /**
     * プロパティを持つ種類（スニペット・プラグイン・モジュール）の「プロパティ」タブ（tab-page）を返す。新規作成の画面でも出す。
     *
     * 中身は、manifest.json を読めないとき（manifest_error）だけ、先頭の知らせと、設定値を名前と値で出す読むだけの行。
     * それ以外は、表にプロパティの行（定義のある行。manifest.json の無い要素の定義の行には「削除」を付ける）と、
     * 「追加のパラメーター」（定義の無い設定値の編集と、名前と値を追加する行）を置く。
     * $leadingRows は表の先頭に置く行（プラグインとスニペットの「パラメーターの取り込み」）。
     * 識別子・バージョン・パスは含めない（render()）
     *
     * @param string $type EvoElementTypes の種類
     * @param array $row DB から読んだ要素の行（properties・manifest_path・version）。新規は空の配列。差し戻された入力を重ねたものを渡さない
     * @param array $input 差し戻された入力（prop_value など。画面の $content）。無ければ空
     * @param string $leadingRows 表の先頭に置く行の HTML
     */
    public static function tab(string $type, array $row, array $input = [], string $leadingRows = ''): string
    {
        if (!self::hasProperties($type)) {
            return '';
        }
        $info = EvoElementProperties::inspect($row);
        $editable = $info['state'] !== 'manifest_error';
        if ($editable) {
            $sections = self::definitionSections($info, $input, $leadingRows);
            $sections[] = self::extraSection($type, $info, $input);
        } else {
            $sections = [['title' => '', 'intro' => '', 'rows' => $leadingRows . self::readOnlyRows($info)]];
        }
        // システム設定と同じ組み方: 小見出し（h3.settings-section）ごとに表（table.settings-table）を分ける。小見出しの無い行は見出しを出さない
        $body = '';
        foreach ($sections as $section) {
            if ($section['rows'] === '') {
                continue;
            }
            $body .= ($section['title'] !== '' ? '<h3 class="settings-section">' . hsc($section['title']) . "</h3>\n" : '')
                . ($section['intro'] !== '' ? '<p class="form-text">' . hsc($section['intro']) . "</p>\n" : '')
                . '<table class="settings-table">' . $section['rows'] . "</table>\n";
        }
        // 表を出した印（prop_form）。印が無い送信は、保存でプロパティを変えない
        return '<div class="tab-page" id="tabProps"><h2 class="tab">' . hsc(lang('settings_properties')) . '</h2>'
            . self::notice($info)
            . ($editable ? '<input type="hidden" name="prop_form" value="1">' : '')
            . $body
            . '</div>';
    }

    /**
     * 保存のとき、フォームから新しい properties 列の文字列を作る。
     *
     * $id の行（DB）の properties・manifest_path を読み、定義と今の設定値を決める。manifest_path は POST を見ない。
     * $id が 0 なら新規で、定義も設定値も空として扱う。
     * properties が null なら、列を書き換えない（表を出していない・manifest.json を読めない状態）。
     * errors は画面へ戻すときの文（空なら保存してよい）
     *
     * @return array{properties: ?string, errors: string[]}
     */
    public static function fromPost(string $type, int $id): array
    {
        $none = ['properties' => null, 'errors' => []];
        $definition = EvoElementTypes::get($type);
        if (!self::hasProperties($type) || !$definition || $id < 0 || !postv('prop_form')) {
            return $none;
        }
        $row = [];
        if ($id > 0) {
            $row = db()->getRow(db()->select('properties,manifest_path', "[+prefix+]{$definition['table']}", where('id', '=', (int) $id)));
            if (!$row) {
                return $none;
            }
        }
        $info = EvoElementProperties::inspect($row);
        if ($info['state'] === 'manifest_error') {
            return $none;
        }

        // 定義を DB に持つ要素は、「削除」を付けた定義の行を、定義ごと（値も）消す
        $definitions = $info['definitions'];
        $remove = self::postedArray('prop_remove');
        if ($info['state'] === 'definitions') {
            foreach ($remove as $name => $flag) {
                if (!empty($flag)) {
                    unset($definitions[$name]);
                }
            }
        }
        $added = [];
        $newValues = self::postedList('prop_new_value');
        foreach (self::postedList('prop_new_name') as $i => $newName) {
            $added[] = ['name' => $newName, 'value' => $newValues[$i] ?? ''];
        }

        $result = EvoElementProperties::valuesFromForm(
            $definitions,
            $info['values'],
            self::cleanPosted(self::postedArray('prop_value')),
            $remove,
            $added
        );
        if ($result['errors']) {
            $messages = [lang('element_prop_error_head')];
            foreach ($result['errors'] as $error) {
                $label = $info['definitions'][$error['name']]['label'] ?? $error['name'];
                $messages[] = sprintf(lang('element_prop_error_' . $error['code']), $label, EvoElementManifest::propertyNameMaxLength());
            }
            return ['properties' => null, 'errors' => $messages];
        }
        $keptDefinitions = $info['state'] === 'definitions' ? $definitions : null;
        // DocBlock の取り込みは manifest_path が空の要素だけ。JS はコードの欄を離れるたびに DocBlock を送るので、
        // ファイルにも保存している要素で取り込むと、読み込んだ定義が古い DocBlock に戻る
        $pasted = $info['path'] !== '' ? [] : EvoElementProperties::definitionsFromLegacy(self::pastedLegacy());
        if ($pasted) {
            // 貼り付けた DocBlock の @properties が定義になる。同じ画面で送られた値は、新しい定義の既定値と違うものだけ残す
            $kept = EvoElementProperties::adaptValues(EvoElementProperties::encode($result['values'], $keptDefinitions), $pasted);
            return [
                'properties' => EvoElementProperties::encode($kept, $pasted),
                'errors' => [],
            ];
        }
        return ['properties' => EvoElementProperties::encode($result['values'], $keptDefinitions), 'errors' => []];
    }

    /**
     * プラグインの編集画面で DocBlock を貼り付けたときに、JS が入れる @properties の行（hidden の legacy_properties）。
     * 旧形式の文字列のまま受け、読むのは EvoElementProperties::definitionsFromLegacy() の 1 か所。文字列でなければ空
     */
    private static function pastedLegacy(): string
    {
        return trim(post_strvar('legacy_properties'));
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

    /** POST の配列の欄を、文字列の並びにして返す（足す行の名前と値）。配列でなければ空 */
    private static function postedList(string $key): array
    {
        $posted = postv($key, []);
        return is_array($posted) ? array_map(static function ($value) {
            return is_string($value) ? $value : '';
        }, array_values($posted)) : [];
    }

    /**
     * 送られた prop_value から、list-multi の空の項目を除く（list-multi の options に空文字は置けない前提。EvoElementManifest::checkProperty()）。list-multi は何も選ばなくても送られるように、
     * 空の hidden を先に付けている（choicesControl()）。保存（fromPost()）と、差し戻しの表示（definitionSections()）の両方で通す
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

    /**
     * 要素の一覧に添える、「このバージョンでは動かない」の知らせ（manifest.json の requires を満たさないときだけ。それ以外は空文字）。
     * 先頭に空白を付けて返す。$row は manifest_path を持つ DB の行
     */
    public static function unsupportedBadge(array $row): string
    {
        if ((string) ($row['manifest_path'] ?? '') === '') {
            return '';
        }
        $info = EvoElementProperties::inspect(['manifest_path' => $row['manifest_path']]);
        if (!$info['unmet']) {
            return '';
        }
        return ' <span class="warning" title="' . hsc(self::unmetMessage($info['unmet'])) . '">' . hsc(lang('element_requires_unmet_short')) . '</span>';
    }

    /** requires を満たさないことの文（画面の 3 か所が同じ文を使う） */
    private static function unmetMessage(array $unmet): string
    {
        $described = EvoElementProperties::describeUnmet($unmet);
        return sprintf(lang('element_requires_unmet'), $described['required'], $described['current']);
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
        if ($info['unmet']) {
            $html .= EvoFieldRow::render([
                'field' => 'manifest-requires',
                'label' => hsc(lang('element_requires')),
                'body' => '<span class="warning">' . hsc(self::unmetMessage($info['unmet'])) . '</span>',
            ]);
        }
        if ($info['path'] !== '') {
            // 読めたときは、場所を押すと中身をダイアログで見せる（読んだ文字列をページに埋め込み、element-properties.js が表示する）。
            // 読めないとき（manifest_error）は文字のまま（理由はプロパティのタブの知らせに出る）
            $code = '<code>' . hsc($info['path']) . '</code>';
            $body = $info['manifest'] && $info['manifest']->source() !== ''
                ? '<button type="button" class="evo-link-button" data-manifest-view title="' . hsc(lang('element_manifest_view')) . '">' . $code . '</button>'
                    . '<template data-manifest-source>' . hsc($info['manifest']->source()) . '</template>'
                : $code;
            $html .= EvoFieldRow::render([
                'field' => 'manifest-path',
                'label' => hsc(lang('element_manifest_path')),
                'body' => $body,
            ]);
        }
        return $html;
    }

    /**
     * 状態の知らせを、タブの先頭に出す。manifest.json を読めないとき（manifest_error）と、requires を満たさないとき。
     * 表の外の段落で、バージョンの行の説明に見えないようにする
     */
    private static function notice(array $info): string
    {
        if ($info['unmet']) {
            return '<p class="warning" role="status">' . hsc(self::unmetMessage($info['unmet'])) . '</p>';
        }
        if ($info['state'] !== 'manifest_error') {
            return '';
        }
        $reasons = [];
        foreach ($info['errors'] as $error) {
            $reasons[] = ($error['path'] !== '' ? $error['path'] . ' ' : '') . $error['message'];
        }
        return '<p class="warning" role="status">'
            . hsc(sprintf(lang('element_manifest_error'), $info['path'], implode(' / ', $reasons))) . '</p>';
    }

    /**
     * 定義ごとの行を、小見出し（定義の group）ごとのまとまりにして返す。プロパティの並び順のまま、group が前の行と変わったところで分ける。
     * group の無い行は小見出しを出さない。$leadingRows は先頭のまとまり（小見出しなし）に入れる
     *
     * @return array<int, array{title: string, intro: string, rows: string}>
     */
    private static function definitionSections(array $info, array $input, string $leadingRows): array
    {
        $sections = $leadingRows !== '' ? [['title' => '', 'intro' => '', 'rows' => $leadingRows]] : [];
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
            if ($type !== 'list-multi' && !self::usesRadio($definition)) {
                $label = '<label for="' . $controlId . '">' . $label . '</label>';
            }
            if ($definition['label'] !== $name) {
                $label .= ' <code class="evo-prop-name">' . hsc($name) . '</code>';
            }
            $changed = self::differsFromDefault($type, $current, $default);
            $title = (string) ($definition['group'] ?? '');
            if (!$sections || $sections[count($sections) - 1]['title'] !== $title) {
                $sections[] = ['title' => $title, 'intro' => '', 'rows' => ''];
            }
            $sections[count($sections) - 1]['rows'] .= EvoFieldRow::render([
                'field' => 'prop-' . $name,
                'label' => $label,
                'label_extra' => self::resetButton($changed),
                'body' => self::control($name, $definition, $current, $default, $controlId, $changed)
                    . ($info['state'] === 'definitions' ? self::removeCheckbox($name, !empty($input['prop_remove'][$name])) : ''),
                'help' => hsc((string) ($definition['description'] ?? '')),
            ]);
        }
        return $sections;
    }

    /**
     * 値が既定値と違うか（既定値に戻すボタンと「既定値: …」を出す条件）。比べ方は保存と同じ EvoElementProperties::sameValue()
     * （element-properties.js も同じ比べ方）。既定値が無いときは、空でなければ違う
     *
     * @param mixed $value
     * @param mixed $default
     */
    private static function differsFromDefault(string $type, $value, $default): bool
    {
        if ($default === null) {
            return !($value === null || $value === '' || $value === []);
        }
        return !EvoElementProperties::sameValue($type, $value, $default);
    }

    /** 既定値に戻すボタン。既定値と違うときだけ出す（element-properties.js が切り替える）。アイコンは CSS（.icon-button に forms.css の .evo-prop-reset を重ねる） */
    private static function resetButton(bool $changed): string
    {
        $label = hsc(lang('element_prop_reset'));
        return ' <button type="button" class="icon-button evo-prop-reset" data-prop-reset title="' . $label . '" aria-label="' . $label . '"'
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
        // 既定値が無い欄を空にしておくと、何も渡さない（未設定）ことが分かるように「未設定」と薄く出す
        // 定義に placeholder があれば、それを出す（何が使われるかを示す。実行時には渡さない）
        $placeholder = $default === null
            ? ' placeholder="' . hsc((string) ($definition['placeholder'] ?? '') !== '' ? $definition['placeholder'] : lang('element_prop_unset')) . '"'
            : '';
        // string は 1 行の入力欄。値か既定値に改行があるときだけ、改行が壊れないように textarea にする
        if ($type === 'string' && (strpos($text, "\n") !== false || strpos((string) (is_array($default) ? '' : $default), "\n") !== false)) {
            $type = 'textarea';
        }

        switch ($type) {
            case 'textarea':
                // 開始タグの直後の改行は読み飛ばされるので、先頭の改行が消えないように 1 つ足す
                $control = '<textarea id="' . $controlId . '" name="' . $field . '"' . $placeholder . ' style="height:4em;">' . "\n"
                    . hsc($text) . '</textarea>';
                break;
            case 'integer':
                $control = '<input id="' . $controlId . '" type="text" inputmode="numeric" name="' . $field . '"' . $placeholder
                    . ' value="' . hsc($text) . '">';
                break;
            case 'list':
                // 選択肢が少ないとき（はい・いいえなど）は、システム設定と同じラジオボタンにする
                $control = self::usesRadio($definition)
                    ? self::radioControl($field, $options, $text, $default !== null)
                    : self::selectControl($controlId, $field, $options, $text, $default !== null);
                break;
            case 'list-multi':
                $control = self::choicesControl($field, $options, is_array($current) ? $current : self::splitChoices($text));
                break;
            default:
                $control = '<input id="' . $controlId . '" type="text" name="' . $field . '"' . $placeholder
                    . ' value="' . hsc($text) . '">';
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

    /** list の選択肢が少ないとき（RADIO_MAX_OPTIONS 以下）は、セレクトでなくラジオボタンで出す。見出しの label の for も、これで決める */
    private static function usesRadio(array $definition): bool
    {
        return ($definition['type'] ?? 'string') === 'list' && count((array) ($definition['options'] ?? [])) <= self::RADIO_MAX_OPTIONS;
    }

    /**
     * 1 つ選ぶ（ラジオボタン。EvoSettingsForm::radio() と同じ形）。既定値が無いときは、先頭に「未設定」（空の値）を置く。
     * 今の値が選択肢に無いときは、その値を「選択肢にありません」の付いたラジオにして選んだままにする（保存しても変わらない）
     */
    private static function radioControl(string $field, array $options, string $value, bool $hasDefault): string
    {
        $listed = array_map('strval', $options);
        $items = [];
        $item = static function (string $optionValue, string $label) use ($field, $value): string {
            return '<label><input type="radio" name="' . $field . '" value="' . hsc($optionValue) . '"'
                . ($optionValue === $value ? ' checked' : '') . '> ' . hsc($label) . '</label>';
        };
        if (!$hasDefault && !in_array('', $listed, true)) {
            $items[] = $item('', lang('element_prop_unset'));
        }
        if (!in_array($value, $listed, true) && !($value === '' && !$hasDefault)) {
            $items[] = $item($value, sprintf(lang('element_prop_not_listed'), $value === '' ? lang('element_prop_empty') : $value));
        }
        foreach ($listed as $option) {
            $items[] = $item($option, $option === '' ? lang('element_prop_empty') : $option);
        }
        return implode("\n", $items) . "\n";
    }

    /** 1 つ選ぶ（セレクト）。今の値が選択肢に無いときは、その値を選択肢に足して選んだままにする（保存しても変わらない） */
    private static function selectControl(string $controlId, string $field, array $options, string $value, bool $hasDefault): string
    {
        $html = '<select id="' . $controlId . '" name="' . $field . '">';
        $listed = array_map('strval', $options);
        if (!$hasDefault && !in_array('', $listed, true)) {
            // 既定値が無いときは、未設定に戻せるように空の選択肢を置く（未設定のとき、先頭の選択肢を選んでいるように見せない）
            $html .= '<option value=""' . ($value === '' ? ' selected' : '') . '>' . hsc(lang('element_prop_unset')) . '</option>';
        }
        if (!in_array($value, $listed, true) && !($value === '' && !$hasDefault)) {
            // 今の値が選択肢に無いときは、その値を選択肢に足す（空の選択肢とは別。どちらも要る場合がある）
            $shown = $value === '' ? lang('element_prop_empty') : $value;
            $html .= '<option value="' . hsc($value) . '" selected>' . hsc(sprintf(lang('element_prop_not_listed'), $shown)) . '</option>';
        }
        foreach ($options as $option) {
            $option = (string) $option;
            $html .= '<option value="' . hsc($option) . '"' . ($option === $value ? ' selected' : '') . '>' . hsc($option === '' ? lang('element_prop_empty') : $option) . '</option>';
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

    /** 「削除」のチェック（manifest.json の無い要素の、DB の定義の行） */
    private static function removeCheckbox(string $name, bool $checked): string
    {
        return '<div><label class="clickable-label"><input type="checkbox" name="prop_remove[' . hsc($name) . ']" value="1"'
            . ($checked ? ' checked' : '') . '> ' . hsc(lang('element_prop_remove')) . '</label></div>';
    }

    /**
     * 「追加のパラメーター」のまとまり: 小見出しと説明（小見出しの下）、定義の無い設定値（名前は読むだけ。値は小さな textarea）、
     * 名前と値を追加する行。値を空にして保存すると消える。「行を追加する」の動きは element-properties.js
     *
     * @return array{title: string, intro: string, rows: string}
     */
    private static function extraSection(string $type, array $info, array $input): array
    {
        $returned = !empty($input['prop_form']);
        $inputValues = $returned && is_array($input['prop_value'] ?? null) ? $input['prop_value'] : [];
        $html = '';
        foreach ($info['unknown'] as $name => $value) {
            $name = (string) $name;
            $text = isset($inputValues[$name]) && is_string($inputValues[$name]) ? $inputValues[$name] : self::display($value);
            // 名前に ] を含むものは、prop_value[名前] の形で送れないので、読むだけにする（送らない。保存しても値は残る）
            $body = strpos($name, ']') === false
                ? self::smallTextarea('prop_value[' . hsc($name) . ']', $text)
                : '<pre class="evo-prop-readonly">' . hsc($text) . '</pre>';
            $html .= EvoFieldRow::render([
                'field' => 'prop-extra-' . $name,
                'label' => hsc($name),
                'body' => $body,
            ]);
        }

        $names = $returned && is_array($input['prop_new_name'] ?? null) ? array_values($input['prop_new_name']) : [];
        $texts = $returned && is_array($input['prop_new_value'] ?? null) ? array_values($input['prop_new_value']) : [];
        $pairs = '';
        $count = max(1, count($names), count($texts));
        for ($i = 0; $i < $count; $i++) {
            $newName = is_string($names[$i] ?? null) ? $names[$i] : '';
            $newText = is_string($texts[$i] ?? null) ? $texts[$i] : '';
            $pairs .= '<div data-prop-add-pair><input type="text" name="prop_new_name[]" value="' . hsc($newName)
                . '" placeholder="' . hsc(lang('element_prop_add_name')) . '" maxlength="' . EvoElementManifest::propertyNameMaxLength() . '" class="field-fixed-width" style="width:150px;"> '
                . self::smallTextarea('prop_new_value[]', $newText, hsc(lang('element_prop_add_value'))) . '</div>';
        }
        $html .= EvoFieldRow::render([
            'field' => 'prop-add',
            'label' => hsc(lang('element_prop_add_label')),
            'body' => '<div data-prop-add-list>' . $pairs . '</div>'
                . '<button type="button" class="button" data-prop-add-button>' . hsc(lang('element_prop_add_row')) . '</button>',
        ]);
        return ['title' => lang('element_prop_extra'), 'intro' => lang('element_prop_extra_help_' . $type), 'rows' => $html];
    }

    /** 値の欄（小さな textarea。改行を含む値が、触らずに保存しても壊れないようにする） */
    private static function smallTextarea(string $field, string $text, string $placeholder = ''): string
    {
        // 開始タグの直後の改行は読み飛ばされるので、先頭の改行が消えないように 1 つ足す
        return '<textarea name="' . $field . '"' . ($placeholder !== '' ? ' placeholder="' . $placeholder . '"' : '')
            . ' rows="1" style="height:2.5em;vertical-align:top;">' . "\n" . hsc($text) . '</textarea>';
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

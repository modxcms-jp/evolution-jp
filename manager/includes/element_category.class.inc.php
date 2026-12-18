<?php

/**
 * エレメントのカテゴリー（カテゴリー一覧 a=143・名前の変更 a=502）の取得と名前の変更の 1 か所。
 *
 * - rows(): カテゴリーごとの、種類ごとのエレメントの数（今の利用者が管理できる種類だけ）
 * - nameError(): 名前の確かめ（DB に触れない）。空・長すぎ・同じ名前がほかにある
 * - rename(): 名前を確かめて保存する
 *
 * 作成は要素の保存（ManagerAPI::resolveElementCategory()）、削除は ManagerAPI::deleteCategory()。
 * 状態を持たない静的クラス。
 */
final class EvoElementCategory
{
    /** 一覧の列に並べる種類の順 */
    public const TYPES = ['template', 'tmplvar', 'chunk', 'snippet', 'plugin', 'module'];

    /** 列の見出しに使う、種類ごとの言語キー */
    public const LABELS = [
        'template' => 'template',
        'tmplvar' => 'tmplvars',
        'chunk' => 'chunk',
        'snippet' => 'snippet',
        'plugin' => 'plugin',
        'module' => 'module',
    ];

    /** categories.category の最大の文字数（列の varchar(45)。編集画面の入力欄の maxlength と同じ） */
    public const NAME_MAX_LENGTH = 45;

    /**
     * 名前の確かめ。DB に触れない
     *
     * @param string $name 前後の空白を落とした名前
     * @param string[] $otherNames 自分以外のカテゴリーの名前（完全に同じ文字列を重複とする。要素の保存の checkCategory() と同じ）
     * @return string 通れば空文字、通らなければ言語キー
     */
    public static function nameError(string $name, array $otherNames): string
    {
        if ($name === '') {
            return 'category_name_empty';
        }
        if (mb_strlen($name, 'UTF-8') > self::NAME_MAX_LENGTH) {
            return 'category_name_too_long';
        }
        if (in_array($name, $otherNames, true)) {
            return 'category_name_duplicate';
        }
        return '';
    }

    /**
     * カテゴリーの一覧。名前の順
     *
     * @param string[] $types 数える種類（TYPES の中。今の利用者が管理できるもの）
     * @return array[] 各行 ['id' => int, 'name' => string, 'counts' => [種類 => 数]]
     */
    public static function rows(array $types): array
    {
        $rows = [];
        $rs = db()->select('id, category', '[+prefix+]categories', '', 'category ASC, id ASC');
        while ($row = db()->getRow($rs)) {
            $rows[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['category'],
                'counts' => array_fill_keys($types, 0),
            ];
        }
        foreach ($types as $type) {
            $definition = EvoElementTypes::get($type);
            if ($definition === null) {
                throw new InvalidArgumentException("Unknown element type: {$type}");
            }
            $rs = db()->select('category', "[+prefix+]{$definition['table']}");
            while ($row = db()->getRow($rs)) {
                $id = (int) $row['category'];
                if (isset($rows[$id])) {
                    $rows[$id]['counts'][$type]++;
                }
            }
        }
        return array_values($rows);
    }

    /**
     * 名前を変えて保存する。確かめに通らなければ保存しない
     *
     * @param int $id カテゴリーの id
     * @param string $name 送られた名前（前後の空白はここで落とす）
     * @return string 保存したら空文字、保存しなかったら言語キー（category_name_*・category_not_found）
     */
    public static function rename(int $id, string $name): string
    {
        $name = manager()->normalizeElementName($name);
        $others = [];
        $found = false;
        $rs = db()->select('id, category', '[+prefix+]categories');
        while ($row = db()->getRow($rs)) {
            if ((int) $row['id'] === $id) {
                $found = true;
                continue;
            }
            $others[] = (string) $row['category'];
        }
        if (!$found) {
            return 'category_not_found';
        }
        $error = self::nameError($name, $others);
        if ($error !== '') {
            return $error;
        }
        db()->update(
            ['category' => db()->escape($name)],
            '[+prefix+]categories',
            sprintf("id='%d'", $id)
        );
        return '';
    }
}

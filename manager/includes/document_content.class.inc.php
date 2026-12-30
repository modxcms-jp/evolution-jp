<?php

/**
 * 文書の中身（題名・本文などの項目と、テンプレート変数の値）の範囲と、文書からの読み出し・項目の書き込み。下書きと変更履歴が使う。
 * エイリアス・親・テンプレート・公開の状態は中身に含めない（通常の保存で変える）。
 * 値の整形・権限・イベント・キャッシュの消去は呼び出し側が受け持つ。公開側の要求からも使う。状態を持たない静的クラス。
 */
final class EvoDocumentContent
{
    /** 中身に含む文書の項目 */
    public const FIELDS = [
        'pagetitle',
        'longtitle',
        'description',
        'introtext',
        'content',
        'menutitle',
        'link_attributes',
    ];

    /**
     * 今の中身。項目は FIELDS の順、TV は ID の順（同じ内容なら同じ配列になる）。文書が無ければ null。
     * tmplvars は、テンプレートに割り当てた TV の ID => 値。値の行が無い（既定値のまま）TV は null
     *
     * @return array{template: int, fields: array<string, string>, tmplvars: array<int, ?string>}|null
     */
    public static function read(int $docid): ?array
    {
        $row = db()->table('site_content')->where('id', $docid)->first(array_merge(['template'], self::FIELDS));
        if (!$row) {
            return null;
        }
        $tmplvars = [];
        foreach (db()->run(
            'SELECT tv.id, cv.value FROM [+prefix+]site_tmplvar_templates tt'
            . ' INNER JOIN [+prefix+]site_tmplvars tv ON tv.id=tt.tmplvarid'
            . ' LEFT JOIN [+prefix+]site_tmplvar_contentvalues cv ON cv.tmplvarid=tv.id AND cv.contentid=?'
            . ' WHERE tt.templateid=? ORDER BY tv.id, cv.id',
            [$docid, (int)$row['template']]
        ) as $tmplvar) {
            $tmplvars[(int)$tmplvar['id']] = $tmplvar['value'];
        }
        $fields = [];
        foreach (self::FIELDS as $name) {
            $fields[$name] = (string)$row[$name];
        }
        return ['template' => (int)$row['template'], 'fields' => $fields, 'tmplvars' => $tmplvars];
    }

    /**
     * 中身の項目を文書へ書く。渡さなかった項目は変えない。editedon は今の時刻になる。
     * TV は、このあとに DocAPI::saveTmplvars() で書く（@@EVAL の既定値が、書いたあとの文書を読めるように）
     *
     * @param array $fields 項目名 => 値。FIELDS にない項目は書かない
     * @param array $extra 一緒に書く、中身でない列（editedby など）
     * @return bool 書けたら true。SQL のエラーは、ふつうはその場で処理が終わるが、エラー報告（error_reporting）が 0 のときは false で戻る
     */
    public static function writeFields(int $docid, array $fields, array $extra = []): bool
    {
        evo()->loadExtension('DocAPI');
        $fields = array_intersect_key($fields, array_flip(self::FIELDS)) + $extra;
        return evo()->doc->update($fields, $docid, '', false) !== false;
    }
}

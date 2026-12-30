<?php

/**
 * 文書の中身（題名・本文などの項目と、テンプレート変数の値）の範囲と、文書への書き込み。下書きが使う。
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
     * 中身を文書へ書く。渡さなかった項目と TV は変えない。editedon は今の時刻になる
     *
     * @param array $fields 項目名 => 値。FIELDS にない項目は書かない
     * @param array $tmplvars TV の ID => 値。false は値の行を消す（DocAPI::saveTmplvars() に渡す形）
     * @param array $extra 一緒に書く、中身でない列（editedby など）
     * @return bool 書けたら true。SQL のエラーは、ふつうはその場で処理が終わるが、エラー報告（error_reporting）が 0 のときは false で戻る
     */
    public static function write(int $docid, array $fields, array $tmplvars, array $extra = []): bool
    {
        evo()->loadExtension('DocAPI');
        $fields = array_intersect_key($fields, array_flip(self::FIELDS)) + $extra;
        if (evo()->doc->update($fields, $docid, '', false) === false) {
            return false;
        }
        return !$tmplvars || evo()->doc->saveTmplvars($docid, $tmplvars);
    }
}

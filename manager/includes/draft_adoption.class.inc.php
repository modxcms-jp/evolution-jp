<?php

require_once __DIR__ . '/document_content.class.inc.php';
require_once __DIR__ . '/document_revision.class.inc.php';
require_once __DIR__ . '/draft_store.class.inc.php';

/**
 * 下書きに入れる値の規則と、下書きを文書へ採用する処理（今すぐ採用・予約の受け付け・予約の時刻の採用）。
 * 流れと失敗の理由のコードは assets/docs/drafts.md。下書きの行の読み書きは EvoDraftStore が持つ。
 * 予約の時刻の採用は公開側の要求で動くので、管理画面だけの関数を呼ばず、壊れた行で止まらない。
 *
 * 採用できない理由は ['code' => …, 'message' => …]（too_long は 'field' も）の配列で返し、無ければ []（DocAPI::tooLongReason() と同じ形）。
 * 権限の確かめ・警告の表示・画面の移動は呼び出し側が受け持つ。状態を持たない静的クラス。
 */
final class EvoDraftAdoption
{
    private const WRITE_FAILED = 'The document could not be updated.';

    /**
     * 下書きに入れる値を整える（下書きの保存と採用の共通の規則）。
     * $doc は今の文書の行（type を読む）、$fields は下書きの値。EvoDocumentContent::FIELDS の項目（前後の空白を除く。配列は捨てる）と、
     * TV（tv<数字>・tv<数字>_prefix）のキーだけを残す。種類は下書きでなく今の文書の行から取る。
     * 題名が空なら、ウェブリンクは untitled_weblink、ほかは untitled_resource にする。
     * DB は書かない（読むのは、ウェブリンクの本文の URL から文書の ID を引くときだけ）
     *
     * @return array{0: array, 1: array} [値, 理由]
     */
    public static function normalize(array $doc, array $fields): array
    {
        $values = [];
        foreach ($fields as $key => $value) {
            $key = (string)$key;
            if (in_array($key, EvoDocumentContent::FIELDS, true)) {
                if (!is_array($value)) {
                    $values[$key] = trim((string)$value);
                }
            } elseif (preg_match('/\Atv[0-9]+(_prefix)?\z/', $key)) {
                $values[$key] = $value;
            }
        }

        $isReference = array_get($doc, 'type') === 'reference';
        if (isset($values['pagetitle']) && $values['pagetitle'] === '') {
            $values['pagetitle'] = lang($isReference ? 'untitled_weblink' : 'untitled_resource');
        }
        if ($isReference && isset($values['content'])) {
            $values['content'] = self::docApi()->referenceContentForSave($values['content']);
        }

        return [$values, self::docApi()->tooLongReason($values)];
    }

    /**
     * normalize() を通したフォームの値から、EvoDraftStore::save() に渡す値を作る。$doc は今の文書の行（template を読む）。
     * TV は通常の保存と同じ範囲に絞る。テンプレートに無い TV と、今の利用者が変えられない TV は落とす。
     * 選ばなかった複数選択の TV は、採用で空にできるよう空文字で残す（下書きに項目が無いことは「変えない」の意味にするため）。
     * テンプレートにあって今の利用者が変えられない TV は、$existing（保存済みの下書き）の値を引き継ぐ。
     * 既定値と同じ値は空にする（通常の保存で行を作らないのと同じ。既定値が @@EVAL ならここ＝管理画面で評価して比べ、
     * 予約の時刻の採用＝公開側では評価しない）
     */
    public static function valuesForSave(array $doc, array $fields, array $existing): array
    {
        $values = self::joinTmplvarValues($fields);
        $template = array_get($doc, 'template', 0);
        $editable = [];
        foreach (self::docApi()->templateTmplvars($template) as $tmplvar) {
            $key = 'tv' . $tmplvar['id'];
            $editable[$key] = true;
            if (!isset($values[$key]) && in_array($tmplvar['type'], DocAPI::MULTI_VALUE_TV_TYPES, true)) {
                $values[$key] = '';
            }
        }
        foreach (array_keys($values) as $key) {
            if (!isset($editable[$key]) && !in_array($key, EvoDocumentContent::FIELDS, true)) {
                unset($values[$key]);
            }
        }
        $existing = self::joinTmplvarValues($existing);
        foreach (self::docApi()->templateTmplvars($template, false) as $tmplvar) {
            $key = 'tv' . $tmplvar['id'];
            if (!isset($editable[$key]) && isset($existing[$key])) {
                $values[$key] = $existing[$key];
            }
            if (isset($values[$key]) && self::docApi()->tmplvarValueForSave($tmplvar, $values[$key]) === false) {
                $values[$key] = '';
            }
        }
        return $values;
    }

    /**
     * 下書きの TV の値を、下書きの画面・プレビューに出す値にする。空は既定値（$defaultText）。
     * 下書きの保存で、既定値と同じ値は空にしてある。採用すると行が無くなり既定値になるので、それと同じに出す
     */
    public static function tmplvarDisplayValue($value, $defaultText)
    {
        return $value === '' ? $defaultText : $value;
    }

    /**
     * 採用を予約する。採用できない下書き（列の長さを超える古い下書きなど）は予約しない。下書きが無ければ何もしない
     *
     * @return array 予約できない理由。無ければ []
     */
    public static function schedule(int $docid, int $pubDate): array
    {
        $reason = self::prepare($docid, EvoDraftStore::content($docid))[1];
        if (!$reason) {
            EvoDraftStore::schedule($docid, $pubDate);
        }
        return $reason;
    }

    /**
     * 今すぐ採用する。文書へ書き、下書きの行を消し、キャッシュを消して OnDocPublished（draftManual）を出す。
     * 下書きが無いか空のときは、文書を更新せずイベントも出さない
     *
     * @return array 採用できない理由。無ければ []
     */
    public static function adoptNow(int $docid): array
    {
        $row = EvoDraftStore::find($docid);
        $draft = $row ? EvoDraftStore::decode($row) : [];
        if (!$draft) {
            return [];
        }
        [$values, $reason] = self::prepare($docid, $draft);
        if ($reason) {
            return $reason;
        }
        $recorded = EvoDocumentRevision::before($docid);
        if (!self::write($docid, $values, [], true)) {
            self::log($docid, 3, self::WRITE_FAILED, 'interrupted');
            return ['code' => 'interrupted', 'message' => lang('draft_adopt_failed_interrupted')];
        }
        $recorded = EvoDocumentRevision::after($docid, 'draft', (int)evo()->getLoginUserID()) && $recorded;
        if (!$recorded) {
            manager()->notice(lang('revision_record_failed'));
        }
        EvoDraftStore::deleteUnchanged($row);
        evo()->clearCache();
        $params = ['docid' => $docid, 'type' => 'draftManual'];
        evo()->invokeEvent('OnDocPublished', $params);
        return [];
    }

    /**
     * 時刻の来た予約を採用する。採用できない下書きは失敗の状態にし、理由をシステムログに残して次へ進む。
     * キャッシュの消去と OnDocPublished は、呼び出し側（DocumentParser::updatePublishStatus()）がまとめて行う
     *
     * @return int[] 採用した文書の ID
     */
    public static function adoptDue(int $now): array
    {
        $adopted = [];
        foreach (EvoDraftStore::dueIds($now) as $docid) {
            $row = EvoDraftStore::claimDue($docid, $now);
            if ($row && self::adoptClaimed($docid, $row)) {
                $adopted[] = $docid;
            }
        }
        return $adopted;
    }

    /**
     * 失敗した行（EvoDraftStore の行）の理由を、画面に出す文にする。知らないコードは interrupted と同じ文
     */
    public static function failureMessage(array $row): string
    {
        $code = $row['failure_code'];
        if ($code === 'too_long') {
            $docApi = self::docApi();
            if (isset(DocAPI::FIELD_LENGTH_LIMITS[$row['failure_field']])) {
                return $docApi->tooLongMessage($row['failure_field']);
            }
        }
        return lang('draft_adopt_failed_' . (in_array($code, ['deleted', 'unreadable'], true) ? $code : 'interrupted'));
    }

    /**
     * TV の値を、保存する 1 つの文字列にする。複数選択は '||' でつなぎ、URL 型は接頭辞（tv<数字>_prefix）をつないで、接頭辞のキーを除く
     */
    public static function joinTmplvarValues(array $fields): array
    {
        $values = [];
        foreach ($fields as $key => $value) {
            if (!preg_match('/\Atv[0-9]+(_prefix)?\z/', (string)$key, $m)) {
                $values[$key] = $value;
            } elseif (is_array($value)) {
                $values[$key] = implode('||', $value);
            } elseif (!isset($m[1])) {
                $values[$key] = isset($fields[$key . '_prefix']) ? normalize_url_tv_value($value, $fields[$key . '_prefix']) : $value;
            }
        }
        return $values;
    }

    // 取った行を採用する。行の片付けか、失敗の理由の記録まで行う。採用したら true
    private static function adoptClaimed(int $docid, array $row): bool
    {
        $draft = EvoDraftStore::decode($row);
        if ($draft === false) {
            self::fail($docid, ['code' => 'unreadable', 'message' => 'The draft could not be read.']);
            return false;
        }
        if (!$draft) {
            EvoDraftStore::finishClaim($row);
            return false;
        }
        // 文書の行が無いときは、次の prepare() の doc_missing に任せる
        if (db()->table('site_content')->where('id', $docid)->value('deleted') === '1') {
            self::fail($docid, ['code' => 'deleted', 'message' => 'The document is in the trash.'], 2);
            return false;
        }
        [$values, $reason] = self::prepare($docid, $draft);
        if ($reason) {
            if ($reason['code'] === 'doc_missing') {
                // 文書が外から消されていた。どの画面からも開けない行なので消す
                EvoDraftStore::delete($docid);
                self::log($docid, 2, 'The document of the draft does not exist.', 'doc_missing');
                return false;
            }
            self::fail($docid, $reason);
            return false;
        }
        // 操作する人がいないので、下書きを最後に保存した利用者にする（editedon は採用の時刻になる）。
        // 公開側で動くので、TV の既定値の @@EVAL は評価しない（既定値と同じ値は、下書きの保存で空にしてある）
        EvoDocumentRevision::before($docid);
        if (!self::write($docid, $values, ['editedby' => (int)$row['editedby']], false)) {
            self::fail($docid, ['code' => 'interrupted', 'message' => self::WRITE_FAILED]);
            return false;
        }
        EvoDocumentRevision::after($docid, 'scheduled', (int)$row['editedby']);
        EvoDraftStore::finishClaim($row);
        return true;
    }

    /**
     * 採用する値を決める。今の文書の行を読んで normalize() を通す。下書きが空なら [[], []]、文書の行が無ければ理由 doc_missing
     *
     * @return array{0: array, 1: array} [値, 理由]
     */
    private static function prepare(int $docid, array $draft): array
    {
        $doc = db()->table('site_content')->where('id', $docid)->first(['type']);
        if (!$doc) {
            return [[], ['code' => 'doc_missing', 'message' => lang('error_no_results')]];
        }
        return $draft ? self::normalize($doc, $draft) : [[], []];
    }

    /**
     * 採用する値を文書へ書く。書くのは文書の中身の項目と $extra、文書の今のテンプレートにある TV だけ（無い TV の値は捨てる）。
     * TV は通常の保存と同じ規則（tmplvarValueForSave()）で保存する。キャッシュは消さない
     *
     * @return bool 書けたら true。SQL のエラーは、ふつうはその場で処理が終わるが、エラー報告（error_reporting）が 0 のときは false で戻る
     */
    private static function write(int $docid, array $values, array $extra, bool $evaluateEvalDefault): bool
    {
        if (!EvoDocumentContent::writeFields($docid, $values, $extra)) {
            return false;
        }

        $docApi = self::docApi();
        $template = db()->table('site_content')->where('id', $docid)->value('template');
        $tmplvars = [];
        foreach ($docApi->templateTmplvars($template, false) as $tmplvar) {
            $key = 'tv' . $tmplvar['id'];
            if (array_key_exists($key, $values)) {
                $tmplvars[$tmplvar['id']] = $docApi->tmplvarValueForSave($tmplvar, $values[$key], $evaluateEvalDefault);
            }
        }
        return !$tmplvars || $docApi->saveTmplvars($docid, $tmplvars);
    }

    private static function fail(int $docid, array $reason, int $logType = 3): void
    {
        EvoDraftStore::markFailed($docid, $reason['code'], (string)($reason['field'] ?? ''));
        self::log($docid, $logType, $reason['message'], $reason['code']);
    }

    private static function log(int $docid, int $type, string $message, string $code): void
    {
        evo()->logEvent(0, $type, $message, $type === 2 ? 'Draft update skipped' : 'Draft update failed', [
            'docid' => $docid,
            'reason' => $code,
        ]);
    }

    private static function docApi(): DocAPI
    {
        evo()->loadExtension('DocAPI');
        return evo()->doc;
    }
}

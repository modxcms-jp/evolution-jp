<?php

/**
 * 管理画面の編集画面の「戻り先」を決める 1 か所。
 * 保存したあとどの画面へ戻るか、入力エラーでどの画面へ差し戻すかを、画面の種類ごとの表（SCREENS）から決める。
 * processor が画面の番号（a）を書き写さないための部品。
 *
 * 引数の名前と値（ここを正とする）:
 * - after_save: 保存後の行き先。new（続けて新規作成）/ stay（この画面＝続けて編集）/ close（閉じる）。
 *   文書の下書きだけは save_draft / save_scheduled も受ける（呼び出し側が $extra で渡す）
 * - mode: 新規か更新か。new / edit（ユーザーのプロフィールだけ profile）
 * - refresh: 保存後に読み直すもの。tree（ツリー）/ menu（メニュー）/ all（ツリーとメニュー）/ page（管理画面ごと。トップへ移る。本体の保存は付けない）/ reload（戻り先の画面を管理画面ごと読み直す。<head> に出るプラグインの出力と、自分のユーザー設定を反映するため）。
 *   受け口は shell.js の EvoShell.refresh()。ただし reload だけは、応答の差し込みの前に request() が見る（あとから別の画面へ移っていれば、その移動先の応答のときに読み直す）。refresh() に来たとき（画面の script からの直接の呼び出し）は今のページを読み直す
 *
 * refresh は呼び出し側が $extra で渡す。
 *
 * ChildDocumentListState と同じく、状態を持たない静的クラス。
 * URL はエスケープ前の文字列で返す（HTML に出すときは呼び出し側で hsc() する）。
 */
final class EvoFormFlow
{
    /**
     * 編集画面の種類ごとの画面の番号。new: 新規、edit: 更新、profile: プロフィール、close: 閉じたあとの一覧
     */
    private const SCREENS = [
        'chunk' => ['new' => 77, 'edit' => 78, 'close' => 140],
        'snippet' => ['new' => 23, 'edit' => 22, 'close' => 141],
        'template' => ['new' => 19, 'edit' => 16, 'close' => 138],
        'tmplvar' => ['new' => 300, 'edit' => 301, 'close' => 139],
        'plugin' => ['new' => 101, 'edit' => 102, 'close' => 142],
        'module' => ['new' => 107, 'edit' => 108, 'close' => 106],
        // カテゴリー一覧。カテゴリーの名前の変更・削除のあとの戻り先
        'category' => ['close' => 143],
        'role' => ['new' => 38, 'edit' => 35, 'close' => 86],
        'user' => ['new' => 11, 'edit' => 12, 'profile' => 74, 'close' => 75],
        'web_user' => ['new' => 87, 'edit' => 88, 'close' => 99],
        'document' => ['new' => 4, 'edit' => 27],
        'weblink' => ['new' => 72, 'edit' => 27],
    ];

    /** 保存後の行き先として受ける値 */
    private const AFTER_SAVE = ['new', 'stay', 'close'];

    /**
     * 種類の表を返す。表に無い種類は書き間違いなので、その場で止める
     *
     * @return int[] mode => 画面の番号
     */
    private static function screens(string $kind): array
    {
        if (!isset(self::SCREENS[$kind])) {
            throw new InvalidArgumentException("Unknown form kind: {$kind}");
        }
        return self::SCREENS[$kind];
    }

    /**
     * 種類と mode の画面の番号。mode が空文字か close なら close の番号。
     * 表に無い mode と、close の無い種類（文書）の close は InvalidArgumentException
     */
    public static function screen(string $kind, string $mode): int
    {
        $screens = self::screens($kind);
        if ($mode === '') {
            $mode = 'close';
        }
        if (!isset($screens[$mode])) {
            throw new InvalidArgumentException("Unknown form mode: {$kind}/{$mode}");
        }
        return $screens[$mode];
    }

    /** index.php への URL。エスケープ前の文字列 */
    public static function url(array $query): string
    {
        return 'index.php?' . http_build_query($query, '', '&');
    }

    /**
     * 閉じたあとの画面（SCREENS の close。エレメントは種類ごとの一覧）の URL。エスケープ前の文字列。
     * 保存して閉じる・削除・キャンセルの戻り先は、画面の番号を書かずにこれで作る
     *
     * @param array $extra 足す引数（キー => 値）
     */
    public static function closeUrl(string $kind, array $extra = []): string
    {
        return self::url(['a' => self::screen($kind, 'close')] + $extra);
    }

    /**
     * POST の mode を、その種類の表にある new・edit・profile だけ受ける。
     * それ以外（送られていない・許可していない値）は空文字
     */
    public static function postedMode(string $kind): string
    {
        return post_choicevar('mode', self::modes($kind), '');
    }

    /**
     * 画面側の mode。今開いている画面（manager()->action）が、その種類の表のどの値か。
     * フォームの hidden の mode に出す。どれでもなければ空文字
     */
    public static function mode(string $kind): string
    {
        $mode = array_search((int)manager()->action, self::screens($kind), true);
        return $mode === false || $mode === 'close' ? '' : $mode;
    }

    /**
     * その種類で mode として受ける値（close を除く）
     *
     * @return string[]
     */
    private static function modes(string $kind): array
    {
        return array_values(array_diff(array_keys(self::screens($kind)), ['close']));
    }

    /**
     * POST の保存後の行き先。new / stay / close と $extra のどれか（許可していない値・無いときは close）
     *
     * @param string[] $extra 文書の下書きなど、種類だけが追加で受ける値
     */
    public static function postedAfterSave(array $extra = []): string
    {
        return post_choicevar('after_save', array_merge(self::AFTER_SAVE, $extra), 'close');
    }

    /**
     * 画面の選択欄の既定。GET（保存後の戻り）か POST（文書の再表示）の after_save。
     * 許可していない値・無いときは空文字
     *
     * @param string[] $extra 文書の下書きなど、種類だけが追加で受ける値
     */
    public static function requestedAfterSave(array $extra = []): string
    {
        return any_choicevar('after_save', array_merge(self::AFTER_SAVE, $extra), '');
    }

    /**
     * 編集画面のタブを開いたときに復元するか。
     * 設定 remember_last_tab が 2 ならいつも、1 なら「この画面」で戻ったとき（GET の after_save=stay）だけ
     */
    public static function rememberTab(): bool
    {
        $setting = (int)config('remember_last_tab');
        return $setting === 2
            || ($setting === 1 && get_choicevar('after_save', ['stay'], '') === 'stay');
    }

    /**
     * 更新ボタンの右につなげて出す、保存後の行き先の選択欄の HTML。li.primary の中の a のすぐ後ろに置く。引数は afterSaveOptions() と同じ
     */
    public static function afterSaveSelect(string $selected, bool $withNew, array $extra = []): string
    {
        $label = hsc(lang('after_save'));
        return sprintf(
            '<select id="after_save" class="after-save" name="after_save" title="%s" aria-label="%s">%s</select>',
            $label,
            $label,
            self::afterSaveOptions($selected, $withNew, $extra)
        );
    }

    /**
     * 選択欄の option の HTML（エスケープ済み）。順は new（$withNew のときだけ）・stay・$extra・close。
     * $selected が出した選択肢に無ければ（空のときも）、defaultAfterSave() を選ぶ
     *
     * @param bool $withNew 「次の作成」を出すか
     * @param string[] $extra 値 => 文言。文書の下書きなど、種類だけが追加で出す選択肢
     */
    private static function afterSaveOptions(string $selected, bool $withNew, array $extra = []): string
    {
        $options = [];
        if ($withNew) {
            $options['new'] = lang('stay_new');
        }
        $options['stay'] = lang('stay');
        $options += $extra;
        $options['close'] = lang('close');
        if (!isset($options[$selected])) {
            $selected = self::defaultAfterSave();
        }

        $html = [];
        foreach ($options as $value => $label) {
            $html[] = sprintf(
                '<option value="%s"%s>%s</option>',
                hsc($value),
                (string)$value === $selected ? ' selected="selected"' : '',
                hsc($label)
            );
        }
        return implode("\n", $html);
    }

    /**
     * 選択欄で初めに選ぶ保存後の行き先。システム設定 after_save_default（stay か close。既定値は default.config.php）。
     * 「次の作成」は選択肢に出ない画面があるので、既定にしない
     */
    public static function defaultAfterSave(): string
    {
        return self::stayOrClose((string)config('after_save_default')) ?: 'close';
    }

    /** 文書の選択欄の既定。セッションに記録した stay か close。無いときは defaultAfterSave() */
    public static function documentAfterSaveDefault(): string
    {
        return self::stayOrClose((string)sessionv('saveAfter', '')) ?: self::defaultAfterSave();
    }

    /** stay か close ならそのまま、それ以外は空文字 */
    private static function stayOrClose(string $afterSave): string
    {
        return in_array($afterSave, ['stay', 'close'], true) ? $afterSave : '';
    }

    /** 文書の保存後の選択を記録する。new は記録しない（前の選択を保つ） */
    public static function rememberDocumentAfterSave(string $afterSave): void
    {
        if ($afterSave !== 'new') {
            sessionv('*saveAfter', $afterSave);
        }
    }

    /**
     * 保存後の URL。new は新規の画面、stay は編集の画面（id 付き）、それ以外は close の画面。
     * $extra（refresh など）はどの場合にも付ける。並びは a・id・$extra・after_save
     *
     * @param array $extra 足す引数（キー => 値）
     */
    public static function afterSaveUrl(string $kind, int $id, string $afterSave, array $extra = []): string
    {
        if ($afterSave === 'stay') {
            $query = ['a' => self::screen($kind, 'edit'), 'id' => $id];
        } elseif ($afterSave === 'new') {
            $query = ['a' => self::screen($kind, 'new')];
        } else {
            return self::closeUrl($kind, $extra);
        }
        return self::url($query + $extra + ['after_save' => $afterSave]);
    }

    /**
     * 保存できたことを知らせて（manager()->notice()）、保存後の画面へ移る（afterSaveUrl() と同じ行き先）。
     * 保存の processor は header('Location: ' . afterSaveUrl(...)) を書かず、これを呼ぶ。止める（exit）のは呼び出し側
     *
     * @param array $extra 足す引数（キー => 値）
     */
    public static function redirectAfterSave(string $kind, int $id, string $afterSave, array $extra = []): void
    {
        self::noticeSaved();
        header('Location: ' . self::afterSaveUrl($kind, $id, $afterSave, $extra));
    }

    /** 「保存しました」の知らせを積む。行き先を自分で決める保存（文書・下書き・システム設定・プロフィール）は、移る前にこれを呼ぶ */
    public static function noticeSaved(): void
    {
        manager()->notice(lang('notice_saved'));
    }

    /**
     * 入力エラーの差し戻し先の URL。mode が edit なら id を付ける。
     * mode が空なら close の画面へ戻す。選んだ行き先（after_save）はいつも引き継ぐ
     * （文書の選択欄の既定はセッションにも左右されるので、既定との比較で省かない）
     */
    public static function formUrl(string $kind, string $mode, int $id, string $afterSave): string
    {
        $query = ['a' => self::screen($kind, $mode)];
        if ($mode === 'edit') {
            $query['id'] = $id;
        }
        $query['after_save'] = $afterSave;
        return self::url($query);
    }
}

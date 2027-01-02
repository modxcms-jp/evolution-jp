<?php
require_once MODX_CORE_PATH . 'form_flow.class.inc.php';
require_once MODX_CORE_PATH . 'field_row.class.inc.php';
require_once MODX_CORE_PATH . 'password_policy.class.inc.php';
require_once MODX_CORE_PATH . 'error_reporting.class.inc.php';
require_once MODX_CORE_PATH . 'element_types.class.inc.php';
require_once MODX_CORE_PATH . 'element_trash.class.inc.php';

$this->manager = new ManagerAPI;

/*
* MODx Manager API Class
* Written by Raymond Irving 2005
*
*/

// Content manager wrapper class
class ManagerAPI
{
    /**
     * TV の制限（site_tmplvar_access.documentgroup）で「どの文書グループにも属さない制限」を表す値。
     * 文書グループの id（AUTO_INCREMENT で 1 から）には使われないので、どの利用者グループからも届かず、管理者だけが使える。
     * 文書グループを消したとき、そのグループだけに限っていた TV の制限をこの値に移す（deleteDocumentGroup()）。
     * 消したグループの id のまま残すと、id の再利用で新しいグループに結びつくため
     */
    public const TMPLVAR_ACCESS_NO_GROUP = 0;

    /**
     * エレメントの種類。キーは OPERATION_PERMISSIONS の 'element.<種類>.manage'・'element.<種類>.save' に対応する
     * （TV はテンプレートの権限に従う）
     */
    private const ELEMENT_TYPES = ['template', 'tmplvar', 'snippet', 'chunk', 'plugin', 'module'];

    /**
     * 本文の画面を移らずに送る操作の番号。ツリーから（145: 移動・削除を元に戻す、146: リソースを置く、147: リソースの名前を変える、148: エレメントの名前を変える）と、
     * 変更履歴のタブから（154: 一覧と比較、155: 復元と削除）、本文に重ねて出すシステム設定から（17: 表示、30: 保存、118: 言語の文面の読み込み）。
     * active_users は利用者ごとに 1 行で、ふつうの要求はその行を今の action と id で置き換える。この操作で置き換えると、
     * 本文で編集しているリソース・エレメントの編集中の印が消え、ほかの人が同じものを開けてしまうので、置き換えない（recordActiveUser()）
     */
    public const PANE_KEEPING_ACTIONS = [17, 30, 118, 145, 146, 147, 148, 154, 155];

    /** シェルがモーダルで開く画面 [index.php?a=2&open=<名前> の名前 => 画面の番号] */
    public const MODAL_SCREENS = ['settings' => 17];

    /**
     * 操作 → 必要なロールの権限。ロールの権限の組み合わせの正（can() が引く）。
     * 'all' はすべて、'any' はどれか 1 つ（両方あれば、'all' のすべてと 'any' のどれか）。
     * 'any_operation' は、この表のほかの操作のどれか 1 つが通ること（種類ごとの組み合わせを写さずに束ねる）。
     * 文書の操作の組み合わせは、処理（manager/processors/ と manager/actions/ の先頭の確かめ）が今求めるものに合わせてある。
     * 通る経路が複数ある操作は、すべての経路の条件を合わせたもの
     */
    private const OPERATION_PERMISSIONS = [
        // 文書を見る（編集画面と表示画面の入口 documentEditorDenial()、ツリー・検索など文書を並べる画面の入口。ROUTE_OPERATIONS）。
        // view_document はロールの編集画面でオンに固定されている
        'document.view' => ['all' => ['view_document']],
        // 文書。編集画面（a=27）を開く入口の edit_document は、処理が見る view_document（ロールの編集画面で外せない）とは別に入口の条件として持つ
        'document.edit' => ['all' => ['edit_document']],
        'document.save' => ['all' => ['save_document']],
        // 新規作成（a=4・72 の保存 a=5 は save_document と、新規のとき new_document を求める）
        'document.create' => ['all' => ['new_document', 'save_document']],
        // 複製（a=94）
        'document.duplicate' => ['all' => ['new_document', 'save_document']],
        // 移動。画面 a=51 は move・save、処理 a=52 は move・edit を求め、a=51 から a=52 へ続けて通る（公開の権限は要らない）
        'document.move' => ['all' => ['move_document', 'save_document', 'edit_document']],
        // ツリーでの名前の変更（a=147）と、過去の内容の復元（a=155）。編集画面を開いて保存するのと同じ権限。公開済みのリソースでも、公開の権限は要らない
        'document.rename' => ['all' => ['edit_document', 'save_document']],
        // 公開・非公開（a=61・62、一括の a=121 の publish・unpublish）
        'document.publish' => ['all' => ['save_document', 'publish_document']],
        // 削除・元に戻す（a=6・63、一括の a=121 の delete）
        'document.delete' => ['all' => ['delete_document']],
        // モジュール。実行（a=112。execute_module.processor.php）。グループの絞り込みは canExecuteModule() が合わせる
        'module.execute' => ['all' => ['exec_module']],
        // 文書グループのアクセスの設定。管理側（a=40・41）と Web 側（a=91・92）。
        // 両側に結びつきのある文書グループの削除は両方が要る（documentGroupDeleteDenial()）
        'access.manager' => ['all' => ['access_permissions']],
        'access.web' => ['all' => ['web_access_permissions']],
        // 管理ユーザー・Web ユーザー・ロール。一覧（a=75・99・86）の先頭の確かめは edit_*、
        // 一覧の入口は、押した先（a=11・87・38 の画面、削除の処理 a=12・90・37 など）が求める権限に合わせる
        'role.edit' => ['all' => ['edit_role']],
        'role.create' => ['all' => ['new_role']],
        'user.edit' => ['all' => ['edit_user']],
        'user.create' => ['all' => ['new_user']],
        'user.delete' => ['all' => ['delete_user']],
        'webuser.edit' => ['all' => ['edit_web_user']],
        'webuser.create' => ['all' => ['new_web_user']],
        'webuser.delete' => ['all' => ['delete_web_user']],
        // テンプレート・TV の複製（処理 a=96 は new_template、a=304 は edit_template を求める）
        'template.duplicate' => ['all' => ['new_template']],
        'tmplvar.duplicate' => ['all' => ['edit_template']],
        // 種類ごとの一覧（a=138〜142）とモジュール管理（a=106）を開く（新規作成か編集のどちらか）
        'element.template.manage' => ['any' => ['new_template', 'edit_template']],
        'element.tmplvar.manage' => ['any' => ['new_template', 'edit_template']],
        'element.snippet.manage' => ['any' => ['new_snippet', 'edit_snippet']],
        'element.chunk.manage' => ['any' => ['new_chunk', 'edit_chunk']],
        'element.plugin.manage' => ['any' => ['new_plugin', 'edit_plugin']],
        'element.module.manage' => ['any' => ['new_module', 'edit_module']],
        // カテゴリー一覧（a=143）を開く。テンプレート・スニペット・チャンク・プラグインのどれかを管理できる（モジュールは a=106）
        'element.manager.open' => ['any_operation' => [
            'element.template.manage', 'element.snippet.manage', 'element.chunk.manage', 'element.plugin.manage',
        ]],
        // エレメントのゴミ箱（a=149・150）。扱える種類は、削除の権限で画面と処理が絞る（EvoElementTrashList::types()）
        'element.trash.open' => ['any' => [
            'delete_template', 'delete_snippet', 'delete_chunk', 'delete_plugin', 'delete_module',
        ]],
        // 自分のプロフィール（a=74）の設定
        'user.profile' => ['all' => ['change_password']],
        // 自分の API トークンの発行と取り消し（a=151・152）
        'user.api_tokens' => ['all' => ['issue_api_token']],
        // エレメントの保存（既存のものの保存）。TV はテンプレートの権限を使う（EvoElementTypes の tmplvar）
        'element.template.save' => ['all' => ['save_template']],
        'element.tmplvar.save' => ['all' => ['save_template']],
        'element.snippet.save' => ['all' => ['save_snippet']],
        'element.chunk.save' => ['all' => ['save_chunk']],
        'element.plugin.save' => ['all' => ['save_plugin']],
        'element.module.save' => ['all' => ['save_module']],
        // モジュールの依存（リソース）の管理（a=113）。編集画面の入口（edit_module）と、依存を書き換える保存の権限（save_module）
        'element.module.dependencies' => ['all' => ['edit_module', 'save_module']],
        // エレメントの新規作成の保存。新規の画面と同じ new_*（EvoElementTypes の permissions.new）と、保存の save_*
        'element.template.create' => ['all' => ['new_template', 'save_template']],
        'element.tmplvar.create' => ['all' => ['new_template', 'save_template']],
        'element.snippet.create' => ['all' => ['new_snippet', 'save_snippet']],
        'element.chunk.create' => ['all' => ['new_chunk', 'save_chunk']],
        'element.plugin.create' => ['all' => ['new_plugin', 'save_plugin']],
        'element.module.create' => ['all' => ['new_module', 'save_module']],
    ];

    /**
     * ロールの権限の依存の表。権限 => 直接要る権限（どれも 1 でなければ、その権限は 1 にできない）。
     * 先の先は引く側がたどる（publish_document は save_document を、save_document は edit_document を要るので 3 つ要る）。
     * ロールの値の正（正規化は normalizeRolePermissions()）。ロールの保存の処理・ロールの編集画面（data-requires）・
     * マイグレーションの 3 か所が同じ表を読む。向きは「足さずに外す」。要る権限が無ければ、依存する権限を 0 にする。
     * 辺を足したら、既存のロールをそろえるマイグレーションをもう 1 本足す。
     * 処理の条件（OPERATION_PERMISSIONS と各処理の先頭の確かめ）は、この表とは別に明示のまま持つ
     */
    private const PERMISSION_DEPENDENCIES = [
        'save_document' => ['edit_document'],
        'publish_document' => ['save_document'],
        'move_document' => ['save_document'],
        'delete_document' => ['edit_document'],
        'empty_trash' => ['delete_document'],
        'new_document' => ['edit_document'],
        'new_template' => ['edit_template'],
        'save_template' => ['edit_template'],
        'delete_template' => ['edit_template'],
        'new_snippet' => ['edit_snippet'],
        'save_snippet' => ['edit_snippet'],
        'delete_snippet' => ['edit_snippet'],
        'new_chunk' => ['edit_chunk'],
        'save_chunk' => ['edit_chunk'],
        'delete_chunk' => ['edit_chunk'],
        'new_plugin' => ['edit_plugin'],
        'save_plugin' => ['edit_plugin'],
        'delete_plugin' => ['edit_plugin'],
        'new_module' => ['edit_module'],
        'save_module' => ['edit_module'],
        'delete_module' => ['edit_module'],
        'new_user' => ['edit_user'],
        'save_user' => ['edit_user'],
        'delete_user' => ['edit_user'],
        'new_web_user' => ['edit_web_user'],
        'save_web_user' => ['edit_web_user'],
        'delete_web_user' => ['edit_web_user'],
        'new_role' => ['edit_role'],
        'save_role' => ['edit_role'],
        'delete_role' => ['edit_role'],
        'delete_eventlog' => ['view_eventlog'],
        'save_password' => ['change_password'],
        'issue_api_token' => ['change_password'],
    ];

    /**
     * 画面・断片の入口 → 開くのに要る操作（OPERATION_PERMISSIONS のキー）。
     * manager/index.php が振り分けの前に canOpenRoute() で 1 回だけ確かめる。キーは a の値、シェルの部品は「1/<f の値>」。
     * ここに無い入口は、それぞれの画面・処理の先頭で確かめる（エレメントの編集画面は openElementForm() など）
     */
    private const ROUTE_OPERATIONS = [
        '1/nodes' => 'document.view', // ツリーの断片
        '1/search_results' => 'document.view', // サイドバーの検索の結果
        '1/theme' => 'user.profile', // 自分の管理画面のテーマを選ぶ
        '71' => 'document.view', // 検索
        '138' => 'element.template.manage', // テンプレート一覧
        '139' => 'element.tmplvar.manage', // テンプレート変数一覧
        '140' => 'element.chunk.manage', // チャンク一覧
        '141' => 'element.snippet.manage', // スニペット一覧
        '142' => 'element.plugin.manage', // プラグイン一覧
        '143' => 'element.manager.open', // カテゴリー一覧
        '149' => 'element.trash.open', // エレメントのゴミ箱
        '150' => 'element.trash.open', // エレメントのゴミ箱の操作
        '151' => 'user.api_tokens', // 自分の API トークンの一覧と発行
        '152' => 'user.api_tokens', // API トークンの発行と取り消しの処理
        '154' => 'document.view', // リソースの変更履歴のタブの中身。文書ごとの確かめは処理の先頭で行う
        '155' => 'document.rename', // リソースの過去の内容の復元と、履歴の削除。文書ごとの確かめは処理の先頭で行う
    ];

    /** @var array|null モジュールの ID → その利用者がグループ経由で実行できるか（グループの指定があるモジュールだけ） */
    private $moduleGroupAccessCache;
    /** @var array|null [設定値, 範囲の中の文書の ID の配列, その array_flip（判定用の集合）]（設定値が変わったら作り直す） */
    private $allowedDocIdsCache;
    /** @var array|null [設定値, 許可した親の祖先の ID の配列] */
    private $allowedAncestorIdsCache;

    public $action; // action directive

    /** @var array|null recordActiveUser() が置き換える前の active_users の行（無かったときは空の配列、置き換えていなければ null） */
    private $previousActiveUser = null;

    public function __construct()
    {
        global $action;
        $this->action = $action; // set action directive
    }

    /**
     * アップデート待ち（未適用のマイグレーションがある、または DB の settings_version が本体のバージョンと違う）かどうか。
     * 判定の正本は EvoMigrator::updatePending()。
     * 戻す先の install/ があるかは見ない（呼び出し側が、ある・無いで案内を分ける）
     *
     * @return bool
     */
    public function isUpdatePending(): bool
    {
        require_once MODX_CORE_PATH . 'migrator.class.inc.php';
        return (new EvoMigrator())->updatePending();
    }

    // check for saved form
    public function hasFormValues()
    {
        if (sessionv('mgrFormValues.' . $this->action) !== null) {
            return true;
        }

        if (sessionv('mgrFormValues') !== null) {
            unset($_SESSION['mgrFormValues']);
        }

        return false;
    }

    /**
     * 要素（チャンク・スニペット・テンプレート・TV・プラグイン・モジュール）の名前を正規化する。
     * 前後の Unicode の空白（半角空白・改行・全角スペースなど）を落とす。
     * 文字列でない値と不正な UTF-8 は空文字として扱う
     *
     * @param mixed $name
     * @return string
     */
    public function normalizeElementName($name): string
    {
        if (!is_string($name)) {
            return '';
        }
        return (string)preg_replace('/^[\s\x{3000}]+|[\s\x{3000}]+$/u', '', $name);
    }

    /**
     * 要素の保存で、正規化した名前を返す。空なら保存せず、入力を残して新規・編集の画面へ差し戻して終了する
     *
     * @param mixed $name 送信された名前
     * @param string $typeLabel 種別名（$_lang['chunk'] など）
     * @param string $kind 要素の種類（EvoFormFlow の表のキー。chunk・snippet・template・tmplvar・plugin・module）
     * @param int $id 編集対象の id（新規は 0。0 以外なら編集画面へ id を付けて戻す）
     * @return string
     */
    public function requireElementName($name, $typeLabel, string $kind, $id = 0): string
    {
        $name = $this->normalizeElementName($name);
        if ($name !== '') {
            return $name;
        }
        $this->redirectToElementForm(
            sprintf(lang('element_name_required'), $typeLabel),
            $kind,
            $id
        );
        exit; // redirectToElementForm() は戻らない
    }

    /**
     * 編集画面の保存で、本体の列を書くか。新規と、送られた本体（post）がある DB の本体の行は書く。
     * 同梱のファイルを実行する行は、本体の欄を送らないので書かない。それでも本体が送られたとき
     * （切り替える前に開いた画面からの保存など）は、何も保存せず理由を出して編集画面へ戻す（戻らない）。
     * 逆に、ファイルを実行していたときに開いた画面からの保存は本体を送らないので、DB の本体を空で上書きしない
     *
     * @param string $type snippet・plugin・module
     * @param int $id 編集する行の id（新規は 0）
     */
    public function elementBodyIsSaved(string $type, int $id): bool
    {
        if (!$id) {
            return true;
        }
        require_once MODX_CORE_PATH . 'element_body.class.inc.php';
        $row = db()->table(EvoElementTypes::get($type)['table'])->where('id', $id)->first();
        $posted = postv('post') !== null;
        if ($row && EvoElementBody::isFileRow($row)) {
            if ($posted) {
                $this->redirectToElementForm(lang('element_body_save_refused'), $type, $id);
            }
            return false;
        }
        return $posted;
    }

    /**
     * 要素の保存を中断し、入力を残して新規・編集の画面へ差し戻して終了する。
     * 入力は差し戻し先の画面の番号で残す（新規は new、編集は edit + id）。
     * 編集画面側は restoreElementFormValues() が id の一致を確かめて読む。
     * 戻り先の URL（保存後の行き先の引き継ぎを含む）は EvoFormFlow::formUrl() が決める
     *
     * @param string $message 画面に出すメッセージ（生の文字列。出力時にエスケープされる）
     * @param string $kind 要素の種類（EvoFormFlow の表のキー）
     * @param int $id 編集対象の id（新規は 0）
     * @return void 戻らない（webAlertAndQuit() が出力して終了する。@return never 相当）
     */
    public function redirectToElementForm($message, string $kind, $id = 0): void
    {
        $mode = $id ? 'edit' : 'new';
        // 戻った画面は、読み込んだ行の id（新規は 0）と入力の id が一致したときだけ入力を重ねる
        $this->saveFormValues(EvoFormFlow::screen($kind, $mode), ['id' => (int)$id]);
        evo()->webAlertAndQuit($message, EvoFormFlow::formUrl($kind, $mode, (int)$id, EvoFormFlow::postedAfterSave()));
        exit;
    }

    /**
     * 差し戻す画面のために、送られた入力（POST）をセッションに残す
     *
     * @param int $id 残す先の画面の番号（0 なら今の画面）
     * @param array $override POST の値の代わりに残す値（キー => 値）
     */
    public function saveFormValues($id = 0, array $override = [])
    {
        $posted = postv();
        if (!$posted) {
            return false;
        }
        $actionId = $id ?: $this->action;
        // パスワードは差し戻さない（セッションに平文を残さない）
        $values = array_diff_key(array_merge($posted, $override), array_flip(EvoPasswordPolicy::FORM_FIELDS));
        $_SESSION['mgrFormValues'][$actionId] = $values;
        return true;
    }

    /**
     * 入力エラーで編集画面（4: 新規、72: ウェブリンク、27・131: 更新）へ戻すときの URL。
     * 差し戻した入力（saveFormValues）の template を newtemplate で渡し（131 は今の文書のテンプレートを使うので渡さない）、
     * 戻った画面がそのテンプレートの TV を読めるようにする。親（parent）は差し戻した入力で上書きされる
     */
    public function formReturnUrl($action, $id = 0, $template = 0): string
    {
        $url = sprintf('index.php?a=%d', (int)$action);
        if ((int)$id > 0) {
            $url .= sprintf('&id=%d', (int)$id);
        }
        if ((int)$template > 0) {
            $url .= sprintf('&newtemplate=%d', (int)$template);
        }
        return $url;
    }

    /**
     * 日付の入力欄（value 属性）に入れる値を返す。出力用にエスケープ済み。
     * 数値（保存済みの時刻）は日付の書式に直し（0 は日付なしとして空）、
     * 差し戻された入力（解釈できない日付を含む）は文字列のまま返す
     *
     * @param int|string|null $value 時刻の数値、または差し戻された入力の文字列
     * @param string $mode toDateFormat() の書式（日付だけなら 'dateOnly'）
     */
    public function dateInputValue($value, string $mode = ''): string
    {
        if (!is_scalar($value) && $value !== null) {
            return '';
        }
        if ($value === null || $value === '' || is_int($value) || preg_match('/^-?[0-9]+$/', (string)$value)) {
            if ((int)$value === 0) {
                return '';
            }
            return (string)evo()->toDateFormat($value, $mode);
        }
        return hsc($value);
    }

    /**
     * 差し戻された日付の入力を、解釈できればタイムスタンプに、できなければ入力の文字列のまま返す。
     * dateInputValue() で入力欄に出すと、解釈できない入力は打ったとおりに残る
     *
     * @param mixed $value 差し戻された入力
     * @return int|mixed
     */
    public function restoredDateValue($value)
    {
        $timestamp = evo()->parseDateInput($value);
        return $timestamp === null ? $value : $timestamp;
    }

    /**
     * 要素の編集画面で、差し戻された入力があれば $content に重ねて返す。
     * フォームの項目名を画面が読む形に直す（categoryid → category、post → $codeKey、
     * チェックボックスは 0/1）。差し戻しでなければ $content をそのまま返す
     *
     * @param array $content DB から読んだ値
     * @param string $codeKey コードの項目名（plugincode など）。フォームの post をここへ写す。無ければ空文字
     * @param string[] $checkboxes チェックボックスの項目名（disabled など）
     * @param string[] $lists チェックボックスの複数選択の項目名（sysevents・user_groups など）。
     *                        未選択だと送信されないので、差し戻しのときは空配列にして DB の値と区別する
     * @return array
     */
    public function restoreElementFormValues(array $content, string $codeKey = '', array $checkboxes = [], array $lists = []): array
    {
        if (!$this->hasFormValues()) {
            return $content;
        }
        $values = $this->loadFormValues();
        // 別の要素（新規か id が違う）向けの入力は混ぜない
        if ((int)($values['id'] ?? 0) !== (int)($content['id'] ?? 0)) {
            return $content;
        }
        if (isset($values['categoryid'])) {
            $values['category'] = $values['categoryid'];
        }
        if ($codeKey !== '' && isset($values['post'])) {
            $values[$codeKey] = $values['post'];
        }
        foreach ($checkboxes as $name) {
            $values[$name] = !empty($values[$name]) ? 1 : 0;
        }
        foreach ($lists as $name) {
            $values[$name] = (array)($values[$name] ?? []);
        }
        $this->markFormRestored();
        return array_merge($content, $values);
    }

    /** @var bool この応答の画面に、保存されていない入力を重ねたか */
    private $formRestored = false;

    /**
     * loadFormValues() の入力を画面に重ねたら呼ぶ。画面の documentDirty が true になり、保存せずに移るときに確認が出る
     * （evoRenderPaneFooterExtras() が出力する）
     */
    public function markFormRestored(): void
    {
        $this->formRestored = true;
    }

    public function isFormRestored(): bool
    {
        return $this->formRestored;
    }

    // saveFormValues() でセッションに残した入力を読み出す。画面に重ねたら markFormRestored() を呼ぶ
    public function loadFormValues()
    {
        if (!$this->hasFormValues()) {
            return [];
        }

        $values = sessionv('mgrFormValues', []);
        unset($_SESSION['mgrFormValues']);

        return $values[$this->action];
    }

    public function get_alias_from_title($id = 0, $pagetitle = '')
    {
        if ($id === '') {
            $id = 0;
        }

        $alias = '';
        $pagetitle = trim($pagetitle);
        if ($pagetitle !== '') {
            $alias = strtolower(evo()->stripAlias($pagetitle));
        }

        if (config('allow_duplicate_alias')) {
            return '';
        }

        if ($alias === '') {
            return '';
        }

        $rs = db()->select(
            'id',
            '[+prefix+]site_content',
            sprintf("id<>%d AND alias='%s'", (int) $id, db()->escape($alias))
        );
        if (db()->count($rs)) {
            $c = 2;
            $_ = $alias;
            while (
                0 < db()->count(
                    db()->select(
                        'id',
                        '[+prefix+]site_content',
                        sprintf("id<>%d AND alias='%s'", (int) $id, db()->escape($_))
                    )
                )
            ) {
                $_ = $alias;
                $_ .= '_' . $c;
                $c++;
            }
            $alias = $_;
        }

        return $alias;
    }

    /**
     * 「フォルダ内の連番」（automatic_alias=2）のエイリアスを返す。同じ親の数字のエイリアスの最大値に 1 を足し、
     * 重複の確かめ（DocAPI::findDuplicateAlias()）に当たる番号は飛ばす
     */
    public function get_alias_num_in_folder($id = '0', $parent = '0')
    {
        $max = db()->getValue(
            db()->select(
                'MAX(cast(alias as SIGNED))',
                '[+prefix+]site_content',
                sprintf(
                    "id<>%d AND parent=%d AND alias REGEXP '^[0-9]+$'",
                    (int)$id,
                    (int)$parent
                )
            )
        );
        evo()->loadExtension('DocAPI');
        $number = (int)$max + 1;
        while (evo()->doc->findDuplicateAlias($id, (string)$number, $parent)) {
            $number++;
        }
        return $number;
    }

    public function modx_move_uploaded_file($tmp_path, $target_path)
    {
        return evo()->move_uploaded_file($tmp_path, $target_path);
    }

    public function remove_locks($action = 'all', $limit_time = 120)
    {
        $limit_time = time() - $limit_time;
        if ($action === 'all') {
            $action = '';
        } else {
            $action = (int)$action;
            $action = "action={$action} and";
        }
        db()->delete(
            '[+prefix+]active_users',
            sprintf('%s lasthit < %s', $action, $limit_time)
        );
    }

    /**
     * 今の利用者が開いている画面（action と id）を active_users に記録する。編集画面なら、これが「編集中」の印になる。
     * 権限や編集中のほかの人を確かめるより前に動くので、画面を開けずに断ったときは restoreActiveUser() で戻す。
     */
    public function recordActiveUser(): void
    {
        $userId = (int) evo()->getLoginUserID();
        $now = (int) serverv('REQUEST_TIME', time());
        if (in_array((int) $this->action, self::PANE_KEEPING_ACTIONS, true)) {
            // 本文の画面を移らない操作。編集中の印を残し、最後に使った時刻だけを進める
            db()->table('active_users')->where('internalKey', $userId)->update(['lasthit' => $now]);
            return;
        }

        $previous = db()->table('active_users')->where('internalKey', $userId)->first();
        $this->replaceActiveUser([
            'internalKey' => $userId,
            'username'    => (string) sessionv('mgrShortname'),
            'lasthit'     => $now,
            'action'      => (int) $this->action,
            // 読み取り専用で開いた画面は編集中の id を記録しない（保存できる人が開けなくなるため。editLockedBy() が id で探す）
            'id'          => $this->isReadOnlyElementEditScreen() ? 0 : any_intvar('id'),
            'ip'          => (string) real_ip(),
        ]);
        $this->previousActiveUser = $previous ?? [];
    }

    /**
     * この要求で recordActiveUser() が置き換えた行を、置き換える前に戻す（前の行が無ければ消す）。
     * 断られた人が「編集中」に数えられ、先に開いている人が復元や開き直しを断られるのを防ぐ。errorHandler::dumpError() が呼ぶ
     */
    public function restoreActiveUser(): void
    {
        if ($this->previousActiveUser === null) {
            return;
        }
        if ($this->previousActiveUser) {
            $this->replaceActiveUser($this->previousActiveUser);
        } else {
            db()->table('active_users')->where('internalKey', (int) evo()->getLoginUserID())->delete();
        }
        $this->previousActiveUser = null;
    }

    private function replaceActiveUser(array $row): void
    {
        db()->run(
            'REPLACE INTO [+prefix+]active_users (internalKey, username, lasthit, id, action, ip) VALUES (?, ?, ?, ?, ?, ?)',
            [$row['internalKey'], $row['username'], $row['lasthit'], $row['id'], $row['action'], $row['ip']]
        );
    }

    /**
     * 編集中のほかの利用者を探す（active_users に、自分以外でそのアクションの行があるか）。
     *
     * @param int $action 編集の画面のアクション番号
     * @param int|null $id 編集している対象の id。null なら id を問わない（システム設定のように対象が 1 つの画面）
     * @return string 最初に見つかった利用者の username。いなければ空文字
     */
    public function editLockedBy(int $action, ?int $id = null): string
    {
        $where = [
            where('action', '=', (int) $action),
            and_where('internalKey', '!=', (int) evo()->getLoginUserID()),
        ];
        if ($id !== null) {
            $where[] = and_where('id', '=', (int) $id);
        }
        $row = db()->getRow(db()->select('username', '[+prefix+]active_users', $where, '', 1));
        return $row ? (string) $row['username'] : '';
    }

    /**
     * 未公開の文書の編集画面を開けるか。view_unpublished が無い利用者は、自分が最後に編集したものだけを開ける。
     * 保存（a=5）が使う。ID で確かめるときは canOpenUnpublishedAll()
     *
     * @param mixed $published 文書の published
     * @param mixed $editedby 文書の editedby
     */
    public function canOpenUnpublished($published, $editedby): bool
    {
        return $published || evo()->hasPermission('view_unpublished') || evo()->getLoginUserID() == $editedby;
    }

    /**
     * canOpenUnpublished() を、複数の文書について 1 回の問い合わせで確かめる。1 つでも開けなければ false。
     * 編集・下書き・表示の画面（documentEditorDenial()）・名前の変更と履歴の復元（canChangeDocumentContent()）・移動（moveDenial()）・子孫も含めた複製（a=94）が使う
     *
     * @param int[] $docIds
     */
    public function canOpenUnpublishedAll(array $docIds): bool
    {
        if (!$docIds || evo()->hasPermission('view_unpublished')) {
            return true;
        }
        $rs = db()->select(
            'published, editedby',
            '[+prefix+]site_content',
            sprintf('id IN (%s)', implode(',', array_map('intval', $docIds)))
        );
        while ($row = db()->getRow($rs)) {
            if (!$this->canOpenUnpublished($row['published'], $row['editedby'])) {
                return false;
            }
        }
        return true;
    }

    /**
     * editLockedBy() を、複数の対象について 1 回の問い合わせで引く（一覧からのまとめての操作が使う）。
     * 自分の行は除く。同じ id を複数の利用者が開いているときは、最初に見つかった利用者
     *
     * @param int $action 編集の画面のアクション番号
     * @param int[] $ids 編集している対象の id
     * @return array<int, string> id => 利用者の username（編集中のものだけ）
     */
    public function editLocks(int $action, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $rs = db()->select(
            'id, username',
            '[+prefix+]active_users',
            sprintf("action='%d' AND internalKey!=%d AND id IN (%s)", $action, (int) evo()->getLoginUserID(), implode(',', $ids))
        );
        $locks = [];
        while ($row = db()->getRow($rs)) {
            if (!isset($locks[(int) $row['id']])) {
                $locks[(int) $row['id']] = (string) $row['username'];
            }
        }
        return $locks;
    }

    /**
     * 管理画面の利用者のパスワードを保存用のハッシュにする（作り方は EvoPasswordPolicy::hash()）
     */
    public function hashPassword($password)
    {
        return EvoPasswordPolicy::hash((string) $password);
    }

    /**
     * 新しいパスワードが決まりに合うかを確かめる（決まりは EvoPasswordPolicy::check()）。
     * 戻り値は '' (問題なし) か、利用者に見せるエラー文（HTML。言語ファイルの文）
     *
     * @param string[] $context 推測されやすい値（ログイン名・メールアドレス・氏名など）。サイト名はここで足す
     */
    public function passwordError($password, array $context = [])
    {
        $context[] = (string) config('site_name');
        $reason = EvoPasswordPolicy::check((string) $password, $context);
        if ($reason === '') {
            return '';
        }
        return sprintf(
            lang('password_error_' . $reason),
            EvoPasswordPolicy::MIN_LENGTH,
            EvoPasswordPolicy::MAX_BYTES
        ) . ($reason === 'common' || $reason === 'context' ? ' ' . lang('password_advice') : '');
    }

    public function getHashType($db_value = '')
    { // password_hash | md5 | sha256 | v1 | phpass
        $db_value = (string) $db_value;
        $info = password_get_info($db_value);
        if (!empty($info['algo'])) {
            return 'password_hash';
        }

        $c = substr($db_value, 0, 1);
        if ($c === '$') {
            return 'phpass';
        }

        if (strlen($db_value) === 32) {
            return 'md5';
        }

        if (strlen($db_value) === 64 && ctype_xdigit($db_value)) {
            return 'sha256';
        }

        if ($c !== '$' && strpos($db_value, '>') !== false) {
            return 'v1';
        }

        return 'unknown';
    }

    public function genV1Hash($password, $seed = '1')
    { // $seed is user_id basically
        $algorithm = config('pwd_hash_algo') ?: 'UNCRYPT';

        $salt = md5($password . $seed);

        switch ($algorithm) {
            case 'BLOWFISH_Y':
                $salt = '$2y$07$' . substr($salt, 0, 22);
                break;
            case 'BLOWFISH_A':
                $salt = '$2a$07$' . substr($salt, 0, 22);
                break;
            case 'SHA512':
                $salt = '$6$' . substr($salt, 0, 16);
                break;
            case 'SHA256':
                $salt = '$5$' . substr($salt, 0, 16);
                break;
            case 'MD5':
                $salt = '$1$' . substr($salt, 0, 8);
                break;
            case 'UNCRYPT':
                break;
        }

        if ($algorithm !== 'UNCRYPT') {
            $password = sha1($password) . crypt($password, $salt);
        } else {
            $password = sha1($salt . $password);
        }

        $result = sprintf(
            '%s>%s%s',
            strtolower($algorithm),
            md5($salt . $password),
            substr(md5($salt), 0, 8)
        );

        return $result;
    }

    public function getV1UserHashAlgorithm($uid)
    {
        $user = db()->getObject('manager_users', "id='{$uid}'");

        if (strpos($user->password, '>') === false) {
            return 'NOSALT';
        }

        return strtoupper(
            substr(
                $user->password,
                0,
                strpos($user->password, '>')
            )
        );
    }

    public function setView($action)
    {
        require_once MODX_CORE_PATH . 'manager_actions.class.inc.php';
        if (!empty(EvoManagerActions::definition($action)['remember'])) {
            if (sessionv('current_request_uri')) {
                $_SESSION['previous_request_uri'] = sessionv('current_request_uri');
            }
            $_SESSION['current_request_uri'] = serverv('REQUEST_URI');
        }
    }

    public function ab($ph)
    {
        return html_tag(
            '<li>',
            [],
            html_tag(
                '<a>',
                [
                    'href' => '#',
                    'onclick' => $ph['onclick']
                ],
                $ph['label']
            )
        );
    }

    public function newCategory($newCat)
    {
        $newCatid = db()->insert(
            ['category' => db()->escape($newCat)],
            '[+prefix+]categories'
        );

        if (!$newCatid) {
            return 0;
        }
        return $newCatid;
    }

    //check if new category already exists
    public function checkCategory($newCat = '')
    {
        $rs = db()->select(
            'id,category',
            '[+prefix+]categories',
            '',
            'category'
        );

        if (!$rs) {
            return 0;
        }

        while ($row = db()->getRow($rs)) {
            if ((string)$row['category'] === (string)$newCat) {
                return $row['id'];
            }
        }
        return 0;
    }

    /**
     * 要素の保存で使うカテゴリの id を返す。新しいカテゴリ名が空でなければ、同じ名前を探し、無ければ作る。
     * 名前の確かめ（空・重複・予約名）をすべて通ったあと、insert・update の直前に呼ぶ（差し戻しでカテゴリを残さないため）。
     *
     * @param mixed $categoryId 送信された categoryid（to_intvar() で読む。0 以下や整数の形でない値は 0）
     * @param mixed $newCategory 送信された newcategory（生の値。エスケープしない）
     */
    public function resolveElementCategory($categoryId, $newCategory): int
    {
        $name = $this->normalizeElementName($newCategory);
        if ($name === '') {
            return to_intvar($categoryId);
        }
        $id = $this->checkCategory($name);
        if ($id) {
            return (int)$id;
        }
        return (int)$this->newCategory($name);
    }

    //Get all categories
    public function getCategories()
    {
        $rs = db()->select(
            'id, category',
            '[+prefix+]categories',
            '',
            'category'
        );

        if (!$rs) {
            return [];
        }

        $resourceArray = [];
        // pixelchutes
        while ($row = db()->getRow($rs)) {
            $resourceArray[] = [
                'id' => $row['id'],
                'category' => stripslashes($row['category'])
            ];
        }
        return $resourceArray;
    }

    /**
     * 要素の編集画面のカテゴリの選択（select）の option 一式を返す。
     * 「カテゴリーなし」(0)・既存のカテゴリ・「>> カテゴリー作成」(-1) の順。
     * $selectedId と値が一致する option に selected を付ける（-1 は差し戻した画面で新しいカテゴリを戻すときに使う）。
     *
     * @param mixed $selectedId 選ぶ option の値
     * @return string エスケープ済みの HTML
     */
    public function elementCategoryOptions($selectedId): string
    {
        $selectedId = (int)$selectedId;
        $options = [[0, lang('no_category')]];
        foreach ($this->getCategories() as $row) {
            $options[] = [(int)$row['id'], $row['category']];
        }
        $options[] = [-1, '>> ' . lang('new_category')];

        $html = '';
        foreach ($options as [$id, $label]) {
            $html .= sprintf(
                '<option value="%d"%s>%s</option>',
                $id,
                $id === $selectedId ? ' selected="selected"' : '',
                hsc($label)
            );
        }
        return $html;
    }

    /**
     * カテゴリーを削除し、中のエレメントはカテゴリーなし（0）にする
     *
     * @return bool カテゴリーを実際に消したか（id が無い・すでに無いときは false）
     */
    public function deleteCategory($catId = 0): bool
    {
        if (!$catId) {
            return false;
        }

        $resetTables = [
            'site_plugins',
            'site_snippets',
            'site_htmlsnippets',
            'site_templates',
            'site_tmplvars',
            'site_modules'
        ];

        foreach ($resetTables as $table_name) {
            db()->update(
                ['category' => '0'],
                '[+prefix+]' . $table_name,
                sprintf("category='%d'", $catId)
            );
        }

        db()->delete(
            '[+prefix+]categories',
            sprintf("id='%d'", $catId)
        );
        return db()->getAffectedRows() > 0;
    }

    /**
     * エレメントの新規・編集の画面を開く前の確かめをして、編集する行を読み込む。
     * 権限が無い・新規でも編集でもない画面はエラー 3、id が正しくないときはエラー 2、行が無いときはエラー 7、
     * ほかの利用者が編集中のときはエラー 5 の画面を出して止まる。
     * 編集中のほかの人を確かめるのは、保存できる人が開くときだけ。読み取り専用で開く人は止めない。
     *
     * @param string $type EvoElementTypes の種類
     * @param string $lockLabel 編集中のメッセージ（lock_msg）に出す種類の名前
     * @return array 読み込んだ行。新規の画面では、URL に id が付いていても読まずに空の配列
     */
    public function openElementForm(string $type, string $lockLabel): array
    {
        $def = EvoElementTypes::get($type);
        if (!$def) {
            throw new InvalidArgumentException("Unknown element type: {$type}");
        }

        $mode = EvoFormFlow::mode($type);
        if ($mode === '' || !evo()->hasPermission($def['permissions'][$mode])) {
            alert()->setError(3);
            alert()->dumpError();
        }

        if ($mode === 'new') {
            return [];
        }

        abort_if_invalid_id(anyv('id'), true);
        $id = any_intvar('id');

        // 読み取り専用で開く人は保存できないので、編集中のほかの人に止められない
        $username = $this->isElementFormReadOnly($type)
            ? ''
            : $this->editLockedBy(EvoFormFlow::screen($type, 'edit'), $id);
        if ($username !== '') {
            alert()->setError(5, sprintf(lang('lock_msg'), $username, $lockLabel));
            alert()->dumpError();
        }

        $row = db()->getRow(db()->select('*', "[+prefix+]{$def['table']}", where('id', '=', $id)));
        if (!$row) {
            alert()->setError(7);
            alert()->dumpError();
        }
        return $row;
    }

    /**
     * エレメントを id で 1 件削除する。行と関連テーブルの行をゴミ箱へ移し（EvoElementTrash）、削除の前後のイベントを呼ぶ。
     * 権限の確かめとキャッシュの削除は呼び出し側で行う。
     *
     * @param string $type EvoElementTypes の種類
     * @param int $id エレメントの id
     * @param int|null $trashId 受け取るゴミ箱の行の id（「元に戻す」の控え用。移した行が無ければ 0）
     * @return bool ゴミ箱へ移せたら true（行が無い id も true）
     */
    public function deleteElement($type, $id, &$trashId = null)
    {
        $def = EvoElementTypes::get($type);
        $id = (int) $id;
        if (!$def || $id < 1) {
            return false;
        }

        $params = ['id' => $id];
        evo()->invokeEvent($def['events']['before_delete'], $params);

        $trashId = EvoElementTrash::trash($type, $id);
        if ($trashId === null) {
            return false;
        }

        $params = ['id' => $id];
        evo()->invokeEvent($def['events']['after_delete'], $params);
        return true;
    }

    /**
     * エレメントを id で 1 件複製する（関連テーブルの行も写す）。
     * 権限の確かめは呼び出し側で行う。
     *
     * @param string $type EvoElementTypes の種類
     * @param int $id 複製元の id
     * @return int|false 新しい id。複製元が無いときは 0、SQL が通らなかったときは false
     */
    public function duplicateElement($type, $id)
    {
        $def = EvoElementTypes::get($type);
        $id = (int) $id;
        if (!$def || $id < 1) {
            return 0;
        }

        $table = "[+prefix+]{$def['table']}";
        $source = db()->getRow(db()->select('*', $table, where('id', '=', $id)));
        if (!$source) {
            return 0;
        }

        $row = array_intersect_key($source, array_flip($def['copy_fields']));
        $nameField = $def['name_field'];
        $number = 1;
        do {
            $name = $this->duplicateTitle($source[$nameField], EvoElementTypes::NAME_MAX_LENGTH, $number++);
        } while ($this->elementNameExists($type, $name));
        $row[$nameField] = $name;
        if (isset($def['guid_field'])) {
            $row[$def['guid_field']] = $this->createGuid();
        }

        $row += EvoElementTypes::stampFields($type, true);
        $newId = (int) db()->insert(db()->escape($row), $table);
        if (!$newId) {
            return false;
        }

        foreach ($def['relations'] as $relation) {
            if ($relation['copy'] === null) {
                continue;
            }
            $relationTable = "[+prefix+]{$relation['table']}";
            $rs = db()->select('*', $relationTable, where($relation['key'], '=', $id));
            while ($related = db()->getRow($rs)) {
                $copy = array_intersect_key($related, array_flip($relation['copy']));
                $copy[$relation['key']] = $newId;
                if (db()->insert(db()->escape($copy), $relationTable) === false) {
                    return false;
                }
            }
        }

        return $newId;
    }

    /**
     * 複製したエレメント・文書に付ける名前（「コピー - 元の名前」）。列の長さに収まるよう、元の名前の末尾を切り詰める。
     *
     * @param string $title 元の名前
     * @param int $maxLength 名前の列の長さ（文字数）
     * @param int $number 2 以上なら末尾に「 (2)」のように付ける
     */
    public function duplicateTitle(string $title, int $maxLength, int $number = 1): string
    {
        $format = lang('duplicate_title_string') . ($number > 1 ? " ({$number})" : '');
        $room = $maxLength - mb_strlen(str_replace('[+title+]', '', $format), 'UTF-8');
        return str_replace('[+title+]', mb_substr($title, 0, $room, 'UTF-8'), $format);
    }

    /**
     * 同じ名前のエレメントがすでにあるか。
     *
     * @param string $type EvoElementTypes の種類
     * @param string $name 確かめる名前（生の値。エスケープしない）
     * @param int $exceptId 数えない id（更新のときの自分。新規は 0）
     * @param array $among 列 => 値。この値を持つ行の間でだけ確かめる（プラグインは有効なものどうしだけ）
     */
    public function elementNameExists($type, $name, $exceptId = 0, array $among = []): bool
    {
        $def = EvoElementTypes::get($type);
        if (!$def) {
            throw new InvalidArgumentException("Unknown element type: {$type}");
        }

        $where = [where($def['name_field'], '=', db()->escape($name))];
        if ((int) $exceptId) {
            $where[] = and_where('id', '!=', (int) $exceptId);
        }
        foreach ($among as $field => $value) {
            $where[] = and_where($field, '=', db()->escape($value));
        }
        return db()->getValue(db()->select('COUNT(id)', "[+prefix+]{$def['table']}", $where)) > 0;
    }

    /**
     * テンプレート変数に使えない名前か。文書の列（site_content）と同じ名前は使えない。
     * getDocumentObject() は文書の列と同じ名前の TV を読み飛ばすので、このサイトの実際の列で判定する。
     */
    public function isReservedTmplvarName(string $name): bool
    {
        $columns = db()->getTableMetaData(evo()->getFullTableName('site_content'));
        return is_array($columns) && array_key_exists($name, $columns);
    }

    /**
     * エレメントの名前を変えたとき、文書・テンプレート・チャンク・テンプレート変数の値の中のタグを新しい名前に書き換える。
     *
     * @param string[] $forms タグの形。名前の位置を %s にした sprintf() の書式（'{{%s}}'・'[*%s:' など）
     * @param string $oldName 前の名前（生の値。エスケープしない）
     * @param string $newName 新しい名前（生の値。エスケープしない）
     */
    public function renameElementTags(array $forms, $oldName, $newName): void
    {
        $columns = [
            'site_content' => 'content',
            'site_templates' => 'content',
            'site_htmlsnippets' => 'snippet',
            'site_tmplvar_contentvalues' => 'value',
        ];
        foreach ($forms as $form) {
            foreach ($columns as $table => $column) {
                db()->update(
                    sprintf(
                        "%s=REPLACE(%s,'%s','%s')",
                        $column,
                        $column,
                        db()->escape(sprintf($form, $oldName)),
                        db()->escape(sprintf($form, $newName))
                    ),
                    "[+prefix+]{$table}"
                );
            }
        }
    }

    /**
     * モジュールの GUID を作る
     */
    public function createGuid()
    {
        return md5(uniqid(getmypid() . mt_rand() . (float) microtime() * 1000000, true));
    }

    /**
     *    System Alert Message Queue Display file
     *    Written By Raymond Irving, April, 2005
     *
     *    Used to display system alert messages inside the browser
     *
     */

    public function sysAlert($sysAlertMsgQueque = '')
    {
        if (!$sysAlertMsgQueque) {
            $sysAlertMsgQueque = evo()->SystemAlertMsgQueque;
            if (!$sysAlertMsgQueque) {
                return '';
            }
        }

        if (!is_array($sysAlertMsgQueque)) {
            $sysAlertMsgQueque = [$sysAlertMsgQueque];
        }

        unset($_SESSION['SystemAlertMsgQueque']);
        $_SESSION['SystemAlertMsgQueque'] = [];

        $alerts = [];
        foreach ($sysAlertMsgQueque as $_) {
            $alerts[] = $_;
        }

        // アラートは意図して HTML を含む（system.event の alert() が組み立てる）。差し込む値は呼び出し側でエスケープする。
        // ここでは <script> 内の JS 文字列リテラルとして安全に埋め込む（js_literal()）。
        // 埋め込んだ値の中が再び置換されないよう、parseText() ではなく strtr() で一度だけ置換する
        return strtr(
            file_get_contents(MODX_MANAGER_PATH . 'media/style/common/sysalert.tpl'),
            [
                '[+alerts+]' => js_literal(implode('<hr />', $alerts)),
                '[+title+]' => js_literal(lang('sys_alert'))
            ]
        );
    }

    /**
     * 次に描く画面で出す知らせ（トースト、manager/media/script/evo-notice.js）を積む。
     * 保存のあとの移動（リダイレクト）をまたいで残すため、セッションに置く。出すのは renderNotices()。
     * 決まりは assets/docs/manager-notice.md
     *
     * @param string $message 文字として出す（HTML にしない）
     * @param array $action 知らせの中に表示するボタン（「元に戻す」など）。['label' => ボタンの文字, 'post' => 押したときに POST する URL]。
     *     ボタンを持つ知らせは 10 秒で消える（なければ 3 秒）
     */
    public function notice(string $message, array $action = []): void
    {
        if ($message === '') {
            return;
        }
        $queue = sessionv('ManagerNoticeQueue', []);
        $queue[] = $action
            ? ['message' => $message, 'action' => ['label' => (string)$action['label'], 'post' => (string)$action['post']]]
            : $message;
        sessionv('*ManagerNoticeQueue', $queue);
    }

    /**
     * 次に描く画面で出す警告のダイアログ（EvoDialog。manager/media/script/evo-dialog.js）を積む。
     * 読ませたい説明に使う（トーストは 3 秒で消える）。出すのは renderNotices()。決まりは assets/docs/manager-notice.md
     *
     * @param string $message HTML として出す。値は呼び出し側で hsc() してから渡す
     * @param string $title 文字として出す
     */
    public function noticeDialog(string $message, string $title = ''): void
    {
        if ($message === '') {
            return;
        }
        $queue = sessionv('ManagerNoticeQueue', []);
        $queue[] = ['dialog' => $message, 'title' => $title];
        sessionv('*ManagerNoticeQueue', $queue);
    }

    /**
     * 積んだ知らせを出す <script>（無ければ空文字）。出したものはセッションから消す。
     * ページ全体の応答でもシェルの部分の応答でも通る evoRenderPaneFooterExtras()（helpers.php）から呼ぶ
     */
    public function renderNotices(): string
    {
        // 知らせを読まずに残す応答（出しても、読み直しや移動、別の部分の応答で消える）:
        // - 管理画面ごと読み直す画面（refresh=page。読み直した先で出す）
        // - 断片を差し込まずに、その画面を管理画面ごと読み直す応答（シェルの断片で refresh=reload。プラグインの保存のあとなど）。読み直した画面で出す。全体の読み込みならその場で出す
        // - シェルの部品（ツリーなど）の再取得（a=1）。本文ではないので、読むと知らせが消える
        $refresh = get_choicevar('refresh', ['page', 'reload'], '');
        if ($refresh === 'page' || ($refresh === 'reload' && evoIsPaneResponse()) || (int)$this->action === 1) {
            return '';
        }
        // 移動の応答（保存の processor が Location を付けたあと、index.php の後処理がここへ来る）では出さない。
        // ブラウザは移動の応答の本文を捨てるので、ここで読むと知らせが消える。移った先の画面で出す
        foreach (headers_list() as $header) {
            if (stripos($header, 'Location:') === 0) {
                return '';
            }
        }
        $queue = sessionv('ManagerNoticeQueue', []);
        if (!$queue) {
            return '';
        }
        sessionv('*ManagerNoticeQueue', []);

        $calls = [];
        foreach ($queue as $message) {
            if (!is_array($message)) {
                $calls[] = sprintf('EvoNotice.show(%s);', js_literal($message));
            } elseif (isset($message['dialog'])) {
                $calls[] = sprintf(
                    'EvoDialog.alert(%s, %s, null, {icon: "warning"});',
                    js_literal($message['dialog']),
                    js_literal($message['title'])
                );
            } else {
                $calls[] = sprintf(
                    'EvoNotice.show(%s, {action: %s});',
                    js_literal($message['message']),
                    js_value($message['action'])
                );
            }
        }
        return "<script type=\"text/javascript\">\n    Evo.ready(function () {\n        "
            . implode("\n        ", $calls)
            . "\n    });\n</script>\n";
    }

    /**
     * ロールが access_permissions と web_access_permissions の両方を持つか（管理者）。
     * バックアップの復元・ファイルブラウザー・モジュールの実行・ユーザーの削除などに使う。
     * 文書グループの絞り込みの判定は、意味を表す bypassesDocumentGroups() を呼ぶ（#1338）
     *
     * @return bool
     */
    public function isAdmin()
    {
        if (!hasPermission('access_permissions')) {
            return false;
        }

        if (!hasPermission('web_access_permissions')) {
            return false;
        }

        return true;
    }

    /**
     * ロールの権限の依存の表（権限 => 直接要る権限の配列）。ロールの編集画面が data-requires 属性を作るのに使う
     *
     * @return array<string, string[]>
     */
    public function permissionDependencies(): array
    {
        return self::PERMISSION_DEPENDENCIES;
    }

    /**
     * ロールの権限を依存の表に合わせる（足さずに外す）。
     * 表にある権限で、値が 1 なのに要る権限のどれかが 1 でない（無いキーも 1 でないとみなす）ものを 0 にし、
     * 変わらなくなるまで繰り返す。表に無いキー（name・description など）は触らない。DB には触れない。
     * 使う場所は、ロールの保存の処理・マイグレーション。ロールの編集画面は同じ表を data-requires で JS に渡す
     *
     * @param array $permissions 権限名 => 値（1 か 0）。ほかのキーを含んでよい
     * @return array{permissions: array, removed: string[]} そろえた配列と、外した権限名（表の順）
     */
    public function normalizeRolePermissions(array $permissions): array
    {
        $removed = [];
        do {
            $changed = false;
            foreach (self::PERMISSION_DEPENDENCIES as $permission => $requires) {
                if ((int)($permissions[$permission] ?? 0) !== 1) {
                    continue;
                }
                foreach ($requires as $required) {
                    if ((int)($permissions[$required] ?? 0) !== 1) {
                        $permissions[$permission] = 0;
                        $removed[$permission] = true;
                        $changed = true;
                        break;
                    }
                }
            }
        } while ($changed);
        return [
            'permissions' => $permissions,
            'removed' => array_values(array_filter(
                array_keys(self::PERMISSION_DEPENDENCIES),
                static function ($permission) use ($removed) {
                    return isset($removed[$permission]);
                }
            )),
        ];
    }

    /**
     * 値が 1 の権限のうち、ログイン中の人が持たないものを 0 にする（管理者でない人だけ。管理者なら何も変えない）。
     * 権限でないキー（name・description など）は触らない。DB には触れない。使う場所はロールの保存の処理
     *
     * @param array $permissions 権限名 => 値（1 か 0）。ほかのキーを含んでよい
     * @return array{permissions: array, removed: string[]} 外した後の配列と、外した権限名
     */
    public function limitRolePermissions(array $permissions): array
    {
        $removed = [];
        if (!$this->isAdmin()) {
            foreach ($this->permissionsNotHeld($permissions) as $permission) {
                $permissions[$permission] = 0;
                $removed[] = $permission;
            }
        }
        return ['permissions' => $permissions, 'removed' => $removed];
    }

    /**
     * 権限の値が管理者のロールのものか（isAdmin() と同じ決まりを、ログイン中の人でなくロールの行に当てる）
     *
     * @param array $role user_roles の 1 行
     */
    public static function isAdminRole(array $role): bool
    {
        return (int)($role['access_permissions'] ?? 0) === 1 && (int)($role['web_access_permissions'] ?? 0) === 1;
    }

    /**
     * ログインできる管理者（ブロック中の人を除く）が、このユーザーだけか
     */
    public function isLastAdminUser(int $userId): bool
    {
        $admins = $this->activeAdminRoles();
        return $admins !== [] && array_diff_key($admins, [$userId => true]) === [];
    }

    /**
     * ログインできる管理者（ブロック中の人を除く）が、このロールの利用者だけか
     */
    public function isLastAdminRole(int $roleId): bool
    {
        $admins = $this->activeAdminRoles();
        return $admins !== [] && array_diff($admins, [$roleId]) === [];
    }

    /**
     * @return array<int, int> ログインできる管理者の ID => ロールの ID
     */
    private function activeAdminRoles(): array
    {
        $rs = db()->select(
            'ua.internalKey, ua.role',
            '[+prefix+]user_attributes ua INNER JOIN [+prefix+]user_roles r ON r.id=ua.role',
            'r.access_permissions=1 AND r.web_access_permissions=1 AND NOT ' . userBlockedSqlCondition('ua')
        );
        $admins = [];
        while ($row = db()->getRow($rs)) {
            $admins[(int)$row['internalKey']] = (int)$row['role'];
        }
        return $admins;
    }

    /**
     * ロールを人に渡せるか（値が 1 の権限を、ログイン中の人がすべて持つか）。管理者はすべて渡せる。
     * 管理者でない人には、行が空のときは false。
     * DB には触れないので、一覧は読んだ行をそのまま渡す。
     * canEditRole()・canManageUser() もこの判定に従う。直接使うのはユーザーの保存の処理・編集画面のロールの選択肢
     *
     * @param array $role user_roles の 1 行
     */
    public function canGrantRole(array $role): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        return $role !== [] && $this->permissionsNotHeld($role) === [];
    }

    /**
     * ロールを保存・削除してよいか。管理者でない人は、自分のロールと、渡せないロールが false。
     * 使う場所はロールの保存・削除の処理と編集画面
     *
     * @param array $role user_roles の 1 行
     */
    public function canEditRole(array $role): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        if ((int)($role['id'] ?? 0) === (int)sessionv('mgrRole')) {
            return false;
        }
        return $this->canGrantRole($role);
    }

    /**
     * 管理ユーザーを変更・削除してよいか。管理者でない人は、ほかの人については、相手の今のロールを渡せるときだけ true。
     * 自分は true（ロールと所属は、ユーザーの保存の処理がそれぞれ守る）。相手のロールの行が無ければ true。
     * 使う場所はユーザーの保存・削除の処理、編集画面、一覧
     *
     * @param int|null $roleId 相手のロール。渡さなければ user_attributes から読む
     */
    public function canManageUser(int $userId, ?int $roleId = null): bool
    {
        if ($this->isAdmin() || $userId === (int)evo()->getLoginUserID()) {
            return true;
        }
        if ($roleId === null) {
            $roleId = (int)db()->getValue(
                db()->select('role', '[+prefix+]user_attributes', sprintf('internalKey=%d', $userId))
            );
        }
        // 一覧が行ごとに呼ぶので、ロールの行はリクエストの中で 1 回だけ読む
        static $roles = [];
        if (!isset($roles[$roleId])) {
            $roles[$roleId] = $this->getMgrPermissions($roleId);
        }
        return $roles[$roleId] === [] || $this->canGrantRole($roles[$roleId]);
    }

    /**
     * 値が 1 の権限のうち、ログイン中の人が持たないもの
     *
     * @return string[]
     */
    private function permissionsNotHeld(array $permissions): array
    {
        $notHeld = [];
        foreach ($permissions as $permission => $value) {
            if (in_array($permission, ['id', 'name', 'description'], true) || (int)$value !== 1) {
                continue;
            }
            if (!hasPermission($permission)) {
                $notHeld[] = $permission;
            }
        }
        return $notHeld;
    }

    /**
     * 操作に必要なロールの権限を、OPERATION_PERMISSIONS の表から引いて判定する。
     * 操作の名前は表のキー（'document.move' など）。表は権限の組み合わせだけを持つので、
     * 範囲・文書グループが要る操作は、呼ぶ側が canAccessDocument() などを合わせる
     *
     * @param string $operation OPERATION_PERMISSIONS のキー
     * @return bool
     * @throws InvalidArgumentException 知らない操作のとき
     */
    public function can(string $operation): bool
    {
        if (!isset(self::OPERATION_PERMISSIONS[$operation])) {
            throw new InvalidArgumentException("Unknown operation: {$operation}");
        }
        $rule = self::OPERATION_PERMISSIONS[$operation];
        foreach ($rule['all'] ?? [] as $permission) {
            if (!hasPermission($permission)) {
                return false;
            }
        }
        if (isset($rule['any_operation'])) {
            foreach ($rule['any_operation'] as $other) {
                if ($this->can($other)) {
                    return true;
                }
            }
            return false;
        }
        if (!isset($rule['any'])) {
            return true;
        }
        foreach ($rule['any'] as $permission) {
            if (hasPermission($permission)) {
                return true;
            }
        }
        return false;
    }

    /**
     * 画面・断片の入口を開けるか（ROUTE_OPERATIONS の表。表に無い入口は true）
     *
     * @param int $action a の値
     * @param string $frame a=1 のときの f の値（シェルの部品）
     * @return bool
     */
    public function canOpenRoute(int $action, string $frame = ''): bool
    {
        $key = $action === 1 ? "1/{$frame}" : (string)$action;
        $operation = self::ROUTE_OPERATIONS[$key] ?? null;
        return $operation === null || $this->can($operation);
    }

    /**
     * エレメントを保存してよいか。既存のものの保存は element.<種類>.save、新規の保存は
     * 新規の画面と同じ権限も要る element.<種類>.create（表の OPERATION_PERMISSIONS）。
     * 使う場所: エレメント 6 種の保存の処理（manager/processors/ の save_*.processor.php）。画面の読み取り専用の判定は isElementFormReadOnly()
     *
     * @param string $type EvoElementTypes の種類（template・tmplvar・snippet・chunk・plugin・module）
     * @param string $mode EvoFormFlow::postedMode() の値（new・edit）
     * @return bool
     */
    public function canSaveElement(string $type, string $mode): bool
    {
        return $this->can($mode === 'new' ? "element.{$type}.create" : "element.{$type}.save");
    }

    /**
     * エレメントの編集画面を、読み取り専用で出すか（今の画面の mode で、保存の処理が断る権限のとき）。
     * 使う場所: エレメント 6 種の編集画面（manager/actions/element/mutate_*.dynamic.php）の
     * EvoElementReadonly.apply() を呼ぶかの判定。新規の画面は element.<種類>.create、編集の画面は element.<種類>.save。
     * ほかに openElementForm()（編集中のほかの人を確かめるか）と isReadOnlyElementEditScreen() が使う
     *
     * @param string $type EvoElementTypes の種類（template・tmplvar・snippet・chunk・plugin・module）
     * @return bool
     */
    public function isElementFormReadOnly(string $type): bool
    {
        return !$this->canSaveElement($type, EvoFormFlow::mode($type));
    }

    /**
     * 今開いている画面が、エレメントの編集画面を読み取り専用で出す画面か（isElementFormReadOnly() を、画面から種類を引いて呼ぶ）。
     * 使う場所: 管理画面の各要求で active_users に「編集中の id」を記録するとき（recordActiveUser()）。
     * 読み取り専用の閲覧は編集中として記録しない（editLockedBy() に数えられない）
     *
     * @return bool
     */
    public function isReadOnlyElementEditScreen(): bool
    {
        foreach (array_keys(EvoElementTypes::all()) as $type) {
            if (EvoFormFlow::mode($type) === 'edit') {
                return $this->isElementFormReadOnly($type);
            }
        }
        return false;
    }

    /**
     * その種類のエレメントの管理を開けるか（新規作成か編集のどちらかの権限がある）。
     * 使う場所: 種類ごとの一覧の入口（a=138〜142。ROUTE_OPERATIONS）、カテゴリー一覧（a=143）に数を出す種類
     * （category_list.static.php）、サイドバーのモジュールの区画（ManagerSidebar）、ダッシュボードのモジュールのアイコン
     * （main/welcome.static.php）、モジュール管理（a=106。element/modules.static.php）の画面。
     * exec_module だけのロールは a=106 を開けず、サイドバーのモジュールの区画から実行する
     *
     * @param string $type ELEMENT_TYPES の値（template・tmplvar・snippet・chunk・plugin・module）
     * @return bool
     * @throws InvalidArgumentException 知らない種類のとき
     */
    public function canManageElement($type)
    {
        if (!in_array($type, self::ELEMENT_TYPES, true)) {
            throw new InvalidArgumentException("Unknown element type: {$type}");
        }
        return $this->can("element.{$type}.manage");
    }

    /**
     * カテゴリー一覧（a=143）を開けるか。
     * テンプレート・スニペット・チャンク・プラグインのどれかを管理できる（モジュールは別の入口 a=106）。
     * a=143 の入口（ROUTE_OPERATIONS）と同じ操作を見る。メニューの項目も canOpenRoute() で出し分ける
     *
     * @return bool
     */
    public function canOpenElementManager()
    {
        return $this->can('element.manager.open');
    }

    /**
     * テンプレート・スニペット・チャンク・プラグイン・モジュールのどれかを保存できるか。
     * 使う場所: カテゴリーの削除（delete_category.processor.php）・名前の変更（rename_category.processor.php）と、カテゴリー一覧（a=143）の変更・削除の欄
     *
     * @return bool
     */
    public function canSaveAnyElement()
    {
        foreach (self::ELEMENT_TYPES as $type) {
            if ($this->can("element.{$type}.save")) {
                return true;
            }
        }
        return false;
    }

    /**
     * そのモジュールを実行してよいか。実行（a=112）の処理・サイドバーのモジュールの区画・ダッシュボード・
     * モジュール管理の一覧の実行のメニューがこの判定を使う（#1408・#1357）。
     * exec_module を持つこと。そのうえで、管理者（isAdmin()）は全部、それ以外は use_udperms が有効なときだけ、
     * モジュールのグループ（site_module_access）で絞る。グループの指定が無いモジュールは誰でも、
     * 指定があれば所属者だけ。use_udperms が無効のときに絞らないのは、グループを付け外しする欄と保存が
     * 有効なときだけ働くので、有効だった時期の結びつきが見えないまま効き始めないようにするため
     *
     * @param int $moduleId
     * @return bool
     */
    public function canExecuteModule(int $moduleId): bool
    {
        if (!$this->can('module.execute')) {
            return false;
        }
        if ($this->isAdmin() || evo()->config('use_udperms') != 1) {
            return true;
        }
        $access = $this->moduleGroupAccess();
        return !isset($access[$moduleId]) || $access[$moduleId];
    }

    /**
     * 実行してよいモジュールの一覧（無効のモジュールは含めない）。canExecuteModule() で絞る。
     * 使う場所: サイドバーのモジュールの区画（ManagerSidebar）・ダッシュボード（main/welcome.static.php）
     *
     * @return array[] id・name・icon の行の配列（editedon の新しい順）
     */
    public function getExecutableModules(): array
    {
        if (!$this->can('module.execute')) {
            return [];
        }
        $rs = db()->select(
            'id, name, icon',
            '[+prefix+]site_modules',
            'disabled != 1',
            'editedon DESC'
        );
        $modules = [];
        while ($row = db()->getRow($rs)) {
            if ($this->canExecuteModule((int)$row['id'])) {
                $modules[] = $row;
            }
        }
        return $modules;
    }

    /**
     * グループの指定があるモジュールについて、ログイン中の利用者がどれかのグループに所属しているか。
     * グループの指定が無いモジュールのキーは無い。リクエスト内でキャッシュする
     *
     * @return bool[] モジュールの ID => 所属しているか
     */
    private function moduleGroupAccess(): array
    {
        if ($this->moduleGroupAccessCache !== null) {
            return $this->moduleGroupAccessCache;
        }
        $rs = db()->select(
            'sma.module, sma.usergroup, mg.member',
            '[+prefix+]site_module_access sma'
            . ' LEFT JOIN [+prefix+]member_groups mg ON mg.user_group = sma.usergroup AND mg.member = '
            . (int)evo()->getLoginUserID()
        );
        $access = [];
        while ($row = db()->getRow($rs)) {
            $moduleId = (int)$row['module'];
            $access[$moduleId] = ($access[$moduleId] ?? false) || ($row['usergroup'] && $row['member']);
        }
        return $this->moduleGroupAccessCache = $access;
    }

    /**
     * 文書グループの「衝突」の知らせを出すか。
     * 出すグループがあるのに、利用者がどれにも所属していない（そのため選べるグループが無い）。
     * 管理者（isAdmin()）は対象外で、グループの権限（access_permissions・web_access_permissions）の
     * どちらかを持つときだけ。
     * 使う場所: 文書の編集画面（mutate_content.dynamic.php）。
     * use_udperms が有効なときだけ呼ぶ前提（ここでは use_udperms を見ない）
     *
     * @return bool
     */
    public function hasDocumentGroupCollision()
    {
        if ($this->isAdmin()) {
            return false;
        }
        $access = $this->documentGroupAccess();
        if ($access['yes'] != 0 || $access['no'] <= 0) {
            return false;
        }
        return hasPermission('access_permissions') || hasPermission('web_access_permissions');
    }

    // get user's document groups
    public function getMgrDocgroups($uid = 0)
    {
        if (!$uid) {
            $uid = evo()->getLoginUserID();
        }

        $rs = db()->select(
            'uga.documentgroup as documentgroup',
            [
                '[+prefix+]member_groups ug',
                'INNER JOIN [+prefix+]membergroup_access uga ON uga.membergroup=ug.user_group'
            ],
            sprintf("ug.member='%s'", $uid)
        );

        if (!db()->count($rs)) {
            return [];
        }

        $documentgroup = [];
        while ($row = db()->getRow($rs)) {
            $documentgroup[] = $row['documentgroup'];
        }
        return $documentgroup;
    }

    // get permissions of the role（ロールが無ければ空配列＝権限なし）
    public function getMgrPermissions($role)
    {
        $row = db()->getRow(
            db()->select('*', '[+prefix+]user_roles', sprintf("id='%d'", $role))
        );
        if (!$row) {
            return [];
        }
        return $row;
    }

    /**
     * パスワードのハッシュの指紋。セッション（mgrPasswordStamp）に持たせ、パスワードを変えたとき、
     * ほかの端末のセッションを切るために refreshMgrPermissions() が比べる（自分のパスワードを変えたときは、続けるセッションの指紋を save_password.processor.php が、ログアウトへ進むセッションの指紋を save_user.functions.php の updateUser() が入れ直す）
     */
    public static function passwordStamp(string $passwordHash): string
    {
        return substr(hash('sha256', $passwordHash), 0, 16);
    }

    /**
     * ロール設定の変更をログインし直さずに反映するため、管理画面のリクエストごとにロールの権限を読み直す。
     * ユーザーが削除された・管理者がブロックした（期限つきを含む）ときは、管理画面のセッションを破棄して false を返す。
     * 失敗回数による一時ロック（blockeduntil が未来で、failedlogincount が failed_login_attempts 以上。isTemporaryLoginLock()）は、ログインを止めるだけで、開いているセッションは切らない（管理者が自分で解除できるように）
     *
     * @return bool 続けてよいとき true。セッションを破棄したとき false
     */
    public function refreshMgrPermissions($uid = 0)
    {
        if (!$uid) {
            $uid = sessionv('mgrInternalKey', 0);
        }
        $row = db()->getRow(
            db()->select(
                'mu.id, mu.password, ua.role, ua.blocked, ua.blockeduntil, ua.blockedafter, ua.failedlogincount',
                [
                    '[+prefix+]manager_users mu',
                    'LEFT JOIN [+prefix+]user_attributes ua ON ua.internalKey=mu.id'
                ],
                sprintf("mu.id='%d'", (int)$uid)
            )
        );
        if (!$row || isUserBlockedByAdmin($row)) {
            session_unset();
            @session_destroy();
            return false;
        }
        // ログイン状態を維持するトークンで始まったセッション（行が取り消されたら切る）と、パスワードの変更（ほかの端末のセッションを切る）
        $stamp = self::passwordStamp((string) $row['password']);
        $savedStamp = sessionv('mgrPasswordStamp');
        if (sessionv('mgrLoginTokenId')) {
            require_once MODX_CORE_PATH . 'remember_login.class.inc.php';
        }
        if (
            (sessionv('mgrLoginTokenId') && !EvoRememberLogin::sessionStillValid())
            || ($savedStamp && $savedStamp !== $stamp)
        ) {
            session_unset();
            @session_destroy();
            return false;
        }
        if (!$savedStamp) {
            sessionv('*mgrPasswordStamp', $stamp);
        }
        // 属性の行が無いユーザーはロールが無いので、権限は今のまま
        if ($row['role'] === null) {
            return true;
        }
        sessionv('*mgrRole', $row['role']);
        sessionv('*mgrPermissions', $this->getMgrPermissions($row['role']));
        return true;
    }

    public function getMemberGroups($uid = 0)
    {
        if (!$uid) {
            $uid = evo()->getLoginUserID();
        }

        $rs = db()->select(
            'user_group,name',
            [
                '[+prefix+]member_groups ug',
                'INNER JOIN [+prefix+]membergroup_names ugnames ON ug.user_group=ugnames.id'
            ],
            preg_match('@^[1-9][0-9]*$@', $uid) ? sprintf("ug.member='%d'", $uid) : ''
        );

        if (!db()->count($rs)) {
            return [];
        }

        $group = [];
        while ($row = db()->getRow($rs)) {
            $group[$row['user_group']] = $row['name'];
        }

        return $group;
    }

    /**
     * 1 つの文書の非公開の印（privatemgr・privateweb）を、実際の所属から求め直す。
     * id が 0 や空だと setMgrDocsAsPrivate()・setWebDocsAsPrivate() は全文書を計算するので、
     * その落とし穴をここで防ぎ、正の id のときだけ行う。
     */
    public function refreshDocumentPrivateFlags($docId)
    {
        $docId = (int)$docId;
        if ($docId < 1) {
            return;
        }
        $this->setWebDocsAsPrivate($docId);
        $this->setMgrDocsAsPrivate($docId);
    }

    /**
     * 管理側の非公開の印（privatemgr）を計算し直す
     *
     * 文書が付く文書グループのどれかに、管理側のユーザーグループへのアクセス
     * （membergroup_access）の結びつきがあれば 1、無ければ 0 にする。
     * 0 と 1 は 1 回の UPDATE で書くので、計算の途中で非公開の文書の印が 0 に戻る間はない。
     *
     * @param int|string $docid 正の id ならその文書だけ。正の整数にならない値（0 以下・空・数字でない文字列）は全文書
     * @return string 印を 1 にした文書の id のカンマ区切り（無ければ ''）
     */
    public function setMgrDocsAsPrivate($docid = '')
    {
        return $this->recalcPrivateFlag(
            'privatemgr',
            'membergroup_access',
            'mga',
            (int)$docid
        );
    }

    /**
     * Web 側の非公開の印（privateweb）を計算し直す
     *
     * 文書が付く文書グループのどれかに、Web 側のユーザーグループへのアクセス
     * （webgroup_access）の結びつきがあれば 1、無ければ 0 にする。
     * 0 と 1 は 1 回の UPDATE で書くので、計算の途中で非公開の文書の印が 0 に戻る間はない。
     *
     * @param int|string $docid 正の id ならその文書だけ。正の整数にならない値（0 以下・空・数字でない文字列）は全文書
     * @return string 印を 1 にした文書の id のカンマ区切り（無ければ ''）
     */
    public function setWebDocsAsPrivate($docid = '')
    {
        return $this->recalcPrivateFlag(
            'privateweb',
            'webgroup_access',
            'wga',
            (int)$docid
        );
    }

    /**
     * 非公開の印の列を 1 回の UPDATE で書き直す
     *
     * 結びつきのある文書を派生表にして LEFT JOIN で 1 回の UPDATE にする。派生表は site_content を
     * 読まない（更新する表は副問い合わせで読めないため）。IN (副問い合わせ) の形にすると、
     * MySQL 5.7 では文書 1 行ごとに副問い合わせを走らせて遅くなる。1 件のときは派生表も
     * その文書の結びつきだけに絞る。
     * JOIN 付きの UPDATE は db()->update() の想定する使い方ではないため、db()->query() で流す。
     * $column・$accessTable・$alias は呼び出し元が固定で渡す。$docid は (int) 済みの値。
     */
    private function recalcPrivateFlag($column, $accessTable, $alias, $docid)
    {
        if ($docid > 0) {
            $linkedDocs = sprintf(' AND dg.document = %d', $docid);
            $where = sprintf('sc.id = %d', $docid);
        } else {
            $linkedDocs = '';
            $where = sprintf('(sc.%s = 1 OR x.document IS NOT NULL)', $column);
        }

        db()->query(
            db()->replaceFullTableName(
                sprintf(
                    'UPDATE [+prefix+]site_content sc'
                    . ' LEFT JOIN (SELECT DISTINCT dg.document FROM [+prefix+]document_groups dg'
                    . ' INNER JOIN [+prefix+]%s %s ON %s.documentgroup = dg.document_group'
                    . ' WHERE %s.id > 0%s) x ON x.document = sc.id'
                    . ' SET sc.%s = IF(x.document IS NULL, 0, 1) WHERE %s',
                    $accessTable,
                    $alias,
                    $alias,
                    $alias,
                    $linkedDocs,
                    $column,
                    $where
                )
            )
        );

        // 戻り値（印が付いた id）は UPDATE の後に求める
        $rs = db()->select(
            'id',
            '[+prefix+]site_content',
            $docid > 0
                ? sprintf('id = %d AND %s = 1', $docid, $column)
                : sprintf('%s = 1', $column)
        );
        return implode(',', db()->getColumn('id', $rs) ?: []);
    }

    /**
     * 文書グループを消したときに起きること。削除の確認の表示（access_permissions.inc.php）と、
     * 削除してよいかの判定（documentGroupDeleteDenial()）が使う。
     *
     * - manager・web: そのグループに、管理側（membergroup_access）・Web 側（webgroup_access）の
     *   ユーザーグループの結びつきがあるか
     * - privateDocs: 消すと非公開でなくなる文書の数。非公開の印（recalcPrivateFlag()）と同じ定義で、
     *   そのグループで非公開になっている側について、同じ側の結びつきのあるほかのグループに入っていない文書
     * - tmplvars: そのグループだけに限った TV があるか。消すと、その TV は管理者だけが使えるようになる
     *   （制限を TMPLVAR_ACCESS_NO_GROUP に移す。deleteDocumentGroup()）
     *
     * @param int $groupId
     * @return array{manager: bool, web: bool, privateDocs: int, tmplvars: bool}
     */
    public function documentGroupDeletionImpact($groupId)
    {
        $groupId = (int)$groupId;
        $impact = ['manager' => false, 'web' => false, 'privateDocs' => 0, 'tmplvars' => false];
        if ($groupId <= 0) {
            return $impact;
        }

        $impact['tmplvars'] = (bool)db()->getValue(
            db()->select('id', '[+prefix+]site_tmplvar_access', $this->tmplvarOnlyRestrictedToCondition($groupId), '', 1)
        );

        $sides = [];
        foreach (['manager' => 'membergroup_access', 'web' => 'webgroup_access'] as $side => $accessTable) {
            $impact[$side] = (bool)db()->getValue(
                db()->select('id', "[+prefix+]{$accessTable}", sprintf('documentgroup=%d', $groupId), '', 1)
            );
            if ($impact[$side]) {
                // この側で、ほかのグループの結びつきが無い（消すと非公開でなくなる）
                $sides[] = sprintf(
                    'NOT EXISTS (SELECT 1 FROM [+prefix+]document_groups dg2'
                    . ' INNER JOIN [+prefix+]%s a ON a.documentgroup = dg2.document_group'
                    . ' WHERE dg2.document = dg.document AND dg2.document_group <> %d)',
                    $accessTable,
                    $groupId
                );
            }
        }
        if (!$sides) {
            return $impact;
        }

        $impact['privateDocs'] = (int)db()->getValue(
            db()->query(
                db()->replaceFullTableName(
                    sprintf(
                        'SELECT COUNT(DISTINCT dg.document) FROM [+prefix+]document_groups dg'
                        . ' INNER JOIN [+prefix+]site_content sc ON sc.id = dg.document'
                        . ' WHERE dg.document_group = %d AND (%s)',
                        $groupId,
                        implode(' OR ', $sides)
                    )
                )
            )
        );
        return $impact;
    }

    /**
     * 文書グループを削除してよいか。管理側・Web 側の結びつきのある側の権限（表の access.manager・access.web）が
     * すべて要る。片方の権限だけの人が、もう片方の制限まで外さないため。どちらの結びつきも無ければ、どちらかの権限でよい
     * （呼び出し元の画面・処理の先頭が、その画面の側の権限を確かめている）
     *
     * @param int $groupId
     * @return string 止める理由。空なら削除できる
     */
    public function documentGroupDeleteDenial($groupId)
    {
        $impact = $this->documentGroupDeletionImpact($groupId);
        // 結びつきのある側ごとに、足りない権限の名前（ロールの編集画面の表記）を集める
        $missing = [];
        if ($impact['manager'] && !$this->can('access.manager')) {
            $missing[] = lang('role_access_persmissions');
        }
        if ($impact['web'] && !$this->can('access.web')) {
            $missing[] = lang('role_web_access_persmissions');
        }
        return $missing ? sprintf(lang('access_permissions_delete_group_needs'), implode(' / ', $missing)) : '';
    }

    /**
     * グループの名前に使えない理由を返す（使えるなら空文字）。作る・名前を変える前に、画面の処理が確かめる
     *
     * @param string $table    グループの表（membergroup_names・webgroup_names・documentgroup_names）。リクエストの値を渡さない
     * @param int    $exceptId 名前を変えるグループの ID（新しく作るときは 0）
     */
    public function groupNameError(string $table, string $name, int $exceptId = 0): string
    {
        if (trim($name) === '') {
            return lang('access_permissions_group_name_required');
        }
        $used = db()->table($table)->where('name', $name)->where('id', '<>', $exceptId)->exists();
        return $used ? sprintf(lang('access_permissions_group_name_in_use'), $name) : '';
    }

    /**
     * site_tmplvar_access の行のうち、そのグループだけに限った TV（ほかの文書グループの制限の行が無い）の行を選ぶ条件。
     * 消すとき（deleteDocumentGroup()）と、消すと起きること（documentGroupDeletionImpact()）が使う
     */
    private function tmplvarOnlyRestrictedToCondition($groupId)
    {
        return sprintf(
            'documentgroup=%1$d AND tmplvarid NOT IN (SELECT tmplvarid FROM (SELECT tmplvarid FROM %2$s WHERE documentgroup NOT IN (%1$d, %3$d)) x)',
            (int)$groupId,
            db()->getFullTableName('site_tmplvar_access'),
            self::TMPLVAR_ACCESS_NO_GROUP
        );
    }

    /**
     * 文書グループの TV の制限を外す。そのグループだけに限っていた TV は、制限を TMPLVAR_ACCESS_NO_GROUP に移し
     * （管理者だけが使える。全員に開かない）、ほかのグループの制限もある TV は、そのグループの行だけを消す
     */
    private function detachTmplvarAccess($groupId)
    {
        $table = '[+prefix+]site_tmplvar_access';
        $ok = db()->update(
            ['documentgroup' => self::TMPLVAR_ACCESS_NO_GROUP],
            $table,
            $this->tmplvarOnlyRestrictedToCondition($groupId)
        );
        // 移す前から TMPLVAR_ACCESS_NO_GROUP の行があった TV は、重なった行を 1 つにする
        $full = db()->getFullTableName('site_tmplvar_access');
        $ok = db()->query(sprintf(
            'DELETE t1 FROM %1$s t1 INNER JOIN %1$s t2 ON t1.tmplvarid = t2.tmplvarid AND t1.id > t2.id'
            . ' WHERE t1.documentgroup = %2$d AND t2.documentgroup = %2$d',
            $full,
            self::TMPLVAR_ACCESS_NO_GROUP
        )) && $ok;
        return db()->delete($table, sprintf('documentgroup=%d', (int)$groupId)) && $ok;
    }

    /**
     * 文書グループを削除する
     *
     * 文書グループは管理側・Web 側で共通の表なので、どちらの画面から消しても
     * 文書グループの id を持つ表（manager/includes/setup/create_tables.sql）のうち
     * document_groups・documentgroup_names・membergroup_access・webgroup_access の行を消す。
     * TV の制限（site_tmplvar_access）は detachTmplvarAccess() で外す。そのグループだけに限っていた TV は
     * 管理者だけが使える制限（TMPLVAR_ACCESS_NO_GROUP）になり、全員に開かない。必要なら TV の編集画面で制限を付け直す。
     * そのグループに付いていた文書があれば、privatemgr / privateweb を全件で計算し直し、
     * 印ごとキャッシュされたページを消すためページキャッシュも消す。
     * 権限の確かめ（documentGroupDeleteDenial()）は呼び出し側が先に行う
     *
     * @param int $groupId
     * @return bool 失敗したら false
     */
    public function deleteDocumentGroup($groupId)
    {
        $groupId = (int)$groupId;
        if ($groupId <= 0) {
            return false;
        }

        // 削除の後では分からなくなるので、このグループに付いた文書があるかを先に確かめる
        $hasDocuments = (bool)db()->getValue(
            db()->select(
                'document',
                '[+prefix+]document_groups',
                sprintf('document_group=%d', $groupId),
                '',
                1
            )
        );

        $result = true;
        $targets = [
            ['[+prefix+]documentgroup_names', 'id'],
            ['[+prefix+]document_groups', 'document_group'],
            ['[+prefix+]membergroup_access', 'documentgroup'],
            ['[+prefix+]webgroup_access', 'documentgroup'],
        ];
        foreach ($targets as [$table, $column]) {
            if (!db()->delete($table, sprintf('%s=%d', $column, $groupId))) {
                $result = false;
            }
        }
        if (!$this->detachTmplvarAccess($groupId)) {
            $result = false;
        }

        if ($hasDocuments) {
            $this->setMgrDocsAsPrivate();
            $this->setWebDocsAsPrivate();
            evo()->clearCache(['target' => 'pagecache']);
        }

        return $result;
    }

    public function getStylePath()
    {
        return MODX_MANAGER_PATH . 'media/style/';
    }

    /**
     * リソースの祖先 ID を近い順に返す。削除済みの文書も、削除済みの祖先もたどる。
     * getParentIds() と違い、深さの上限やエイリアスのキャッシュに頼らず DB の parent を直接たどる。
     * 既に循環しているデータでも止まるよう、一度たどった ID に戻ったら打ち切る。
     * 使い分けは assets/docs/method-index.md の「文書の木をたどる」
     *
     * @param int $id
     * @return int[]
     */
    public function getAncestorIds($id)
    {
        $id = (int)$id;
        $visited = [$id];
        $ancestors = [];
        while ($id) {
            $id = (int)db()->getValue(
                db()->select('parent', '[+prefix+]site_content', sprintf('id=%d', $id))
            );
            if (!$id || in_array($id, $visited, true)) {
                break;
            }
            $visited[] = $id;
            $ancestors[] = $id;
        }
        return $ancestors;
    }

    /**
     * $parentId を $docIds の親にできないとき、その理由を表示用のメッセージで返す。親にできるなら空文字。
     * ルート（0）はいつでも親にできる。
     * 画面側（ツリーの JS やダイアログ）でも弾いているが、リクエストを直接送られても
     * 循環や存在しない親を保存しないよう、保存処理はこれで確かめる
     *
     * @param int[] $docIds 親を変えるリソース。新規作成なら空配列
     * @param int $parentId
     * @return string
     */
    public function invalidParentMessage(array $docIds, $parentId)
    {
        $parentId = (int)$parentId;
        if (!$parentId) {
            return '';
        }
        $docIds = array_map('intval', $docIds);
        if (in_array($parentId, $docIds, true)) {
            // 言語ファイルの文字列は JS の alert() 向けに \n を含むため、改行へ戻す
            return stripcslashes(lang('illegal_parent_self'));
        }
        $exists = db()->getValue(
            db()->select('COUNT(id)', '[+prefix+]site_content', sprintf('id=%d', $parentId))
        );
        if (!$exists) {
            return sprintf(lang('parent_not_found'), $parentId);
        }
        if (array_intersect($docIds, $this->getAncestorIds($parentId))) {
            return stripcslashes(lang('illegal_parent_child'));
        }
        return '';
    }

    /**
     * $docIds の親を $parentId に変えられないとき、その理由を表示用の文言で返す。変えられるなら空文字。
     * 循環と存在（invalidParentMessage()）、ドキュメントグループ（evo()->checkPermissions()）、
     * 許可するリソースの範囲（isInAllowedParents()）の順に確かめる。
     * 親がルート（0）のときは、文書グループの確認の代わりに canPlaceAtRoot() で決める。
     * 編集画面の保存のように親が変わらないこともある処理では、親が変わるときだけ呼ぶ
     * （範囲の頂点の文書の今の親は範囲の外なので、呼ぶと保存できなくなる）。
     * 兄弟の並び順も書き換える並べ替え（a=146）は、親が変わらなくても呼ぶ（範囲の頂点の文書は並べ替えられない）。
     *
     * @param int[] $docIds 親を変える文書。新規作成・取り込みなら空配列
     * @param int $parentId 新しい親の ID（並べ替えでは今の親）
     * @return string
     */
    public function parentChangeDeniedMessage(array $docIds, $parentId)
    {
        $parentId = (int)$parentId;
        $message = $this->invalidParentMessage($docIds, $parentId);
        if ($message) {
            return $message;
        }
        // ルートへの変更は、文書グループへのアクセスではなく「ルートに置いてよいか」で決める
        if ($parentId === 0) {
            return $this->canUseRootAsParent() ? '' : lang('access_permission_parent_denied');
        }
        if (!$this->isDocumentInScope($parentId)) {
            return lang('access_permission_parent_denied');
        }
        return '';
    }

    /**
     * $docIds を今の親 $currentParentId から $parentId へ移せないとき、その理由を返す。移せるなら message は空文字。
     * 移動（a=52）・ツリーのドラッグ（a=146）・移動の取り消し（EvoDocumentUndo）が、DocAPI の move() の前に確かめる（ロールの権限は呼び出し側）。
     * 循環と存在（invalidParentMessage()）、移す文書を操作できるか（isDocumentInScope()）、未公開なら編集画面を開けるか
     * （canOpenUnpublishedAll()）、親が変わるときは移動先に置けるか（parentChangeDeniedMessage()）の順に確かめる
     *
     * @param int[] $docIds 移す文書
     * @param int $parentId 移動先
     * @param int $currentParentId 今の親
     * @return array ['message' => 理由, 'forbidden' => 移す文書を操作する権限がないとき true（権限の画面で知らせる）]
     */
    public function moveDenial(array $docIds, $parentId, $currentParentId)
    {
        $message = $this->invalidParentMessage($docIds, $parentId);
        if ($message !== '') {
            return ['message' => $message, 'forbidden' => false];
        }
        foreach ($docIds as $docId) {
            if (!$this->isDocumentInScope($docId)) {
                return ['message' => lang('access_permission_denied'), 'forbidden' => true];
            }
        }
        if (!$this->canOpenUnpublishedAll($docIds)) {
            return ['message' => lang('access_permission_denied'), 'forbidden' => true];
        }
        if ((int)$currentParentId === (int)$parentId) {
            return ['message' => '', 'forbidden' => false];
        }
        return ['message' => $this->parentChangeDeniedMessage($docIds, $parentId), 'forbidden' => false];
    }

    /**
     * 文書が、許可するリソースの範囲の中か。判定は isInAllowedParents() と同じ（範囲の判定の正）。
     * $id が 0 のときは、リクエストの pid を見る（pid が無ければ true）。
     * 外部のコードが使うことがあるので残している。新しいコードは isInAllowedParents() を使う
     *
     * @param int $id
     * @return bool
     */
    public function isAllowed($id)
    {
        if (!$id) {
            // pid が送られたかどうかだけを見る（'0'・空は無いものと同じ）
            if (!anyv('pid')) {
                return true;
            }

            // 形式違い・配列は 0（ルート）になり、ルートが許可の一覧に無ければ拒否される
            $id = any_intvar('pid');
        }

        return $this->isInAllowedParents($id);
    }

    /**
     * ツリー・一覧に出してよい文書か。範囲の中か、範囲の頂点の祖先（そこへたどる途中の文書）なら true。
     * 表示用で、行ごとに呼ばれるため DB に問い合わせず、getUserAllowedDocs() の集合（リクエスト内でキャッシュ）で判定する。
     * ルート（0 以下）は常に true。リクエストの値は読まない。保存の判定は鮮度が要るので isInAllowedParents() を使う
     *
     * @param int $id
     * @return bool
     */
    public function isContainAllowed($id)
    {
        $id = (int)$id;
        return $id <= 0
            || $this->isInAllowedDocs($id)
            || in_array($id, $this->allowedParentAncestorIds(), true);
    }

    /**
     * 文書が、許可するリソースの範囲の中か（範囲の頂点の祖先は含まない）。isInAllowedParents() と同じ答えを、
     * 行ごとに DB へ問い合わせずに、getUserAllowedDocs() の集合（リクエスト内でキャッシュ）で返す。
     * 表示用（ツリーの行を動かせるかの印）。保存の判定は鮮度が要るので isInAllowedParents() を使う
     *
     * @param int $id
     * @return bool
     */
    public function isInAllowedDocs($id): bool
    {
        if (!evo()->conf_var('allowed_parents')) {
            return true;
        }
        $allowed = $this->getAllowedParentIds();
        if (in_array(0, $allowed, true)) {
            return true;
        }
        if (!$allowed) {
            return false;
        }
        $this->getUserAllowedDocs();
        return isset($this->allowedDocIdsCache[2][(int)$id]);
    }

    /**
     * 文書が、ログイン中の利用者の「許可するリソース」（allowed_parents）の範囲の中かを返す。
     * 文書を変える処理から、確かめる文書や作成先・移動先の親の ID を明示して呼ぶ。リクエストの値は読まない。
     * 設定が空なら常に true。設定があるのに正しい ID が 1 つも無いときは false。
     * 一覧に 0（ルート）が含まれていれば、サイト全体を許可する設定として常に true（制限なし）。
     * 一覧に 0 が無いとき、ルート（0）は範囲の外（false）。存在しない ID は、設定に書いた ID そのものでなければ範囲の外。
     * 存在の確認は呼ぶ側で行う。
     * 削除済みの文書も、親をたどって判定する。
     *
     * @param int $id 文書の ID（作成先・移動先の親を確かめるときは親の ID）
     * @return bool
     */
    public function isInAllowedParents($id)
    {
        if (!evo()->conf_var('allowed_parents')) {
            return true;
        }
        $allowed = $this->getAllowedParentIds();
        if (!$allowed) {
            return false;
        }
        if (in_array(0, $allowed, true)) {
            return true;
        }
        $id = (int)$id;
        if ($id <= 0) {
            return false;
        }
        if (in_array($id, $allowed, true)) {
            return true;
        }
        return (bool)array_intersect($allowed, $this->getAncestorIds($id));
    }

    /**
     * 「許可するリソース」の設定値を、0 と正の整数の配列にして返す（空白・カンマ・| 区切り）
     * 0 か、正の整数の書式（先頭が 0 でない半角数字だけ）に当たる値だけを採る。0 はルート（サイト全体）を表す。
     *
     * @return int[]
     */
    private function getAllowedParentIds()
    {
        $setting = trim((string)evo()->conf_var('allowed_parents'));
        if ($setting === '') {
            return [];
        }
        $ids = [];
        foreach (preg_split('@[\s,|]+@', $setting) as $v) {
            if (!preg_match('@^(0|[1-9][0-9]*)$@', $v)) {
                continue;
            }
            $v = (int)$v;
            if (!in_array($v, $ids, true)) {
                $ids[] = $v;
            }
        }
        return $ids;
    }

    /**
     * 範囲の中の文書の ID の一覧（許可するリソースに書いた ID と、その子孫すべて）。
     * isInAllowedParents() と同じ基準（深さの上限なし・削除済みも含む）。
     * 一覧の大きさが問題になる絞り込みには allowedDocsCondition() を使う
     *
     * @return int[]|string 制限なし（設定が空、または 0 を含む）なら []、正しい ID が 1 つも無いなら ''、
     *                      それ以外は範囲の中の ID の配列
     */
    public function getUserAllowedDocs()
    {
        $setting = (string)evo()->conf_var('allowed_parents');
        if ($setting === '') {
            return [];
        }
        $parents = $this->getAllowedParentIds();
        if (!$parents) {
            return '';
        }
        if (in_array(0, $parents, true)) {
            return [];
        }
        if ($this->allowedDocIdsCache === null || $this->allowedDocIdsCache[0] !== $setting) {
            $ids = $this->collectAllowedDocIds();
            $this->allowedDocIdsCache = [$setting, $ids, array_flip($ids)];
        }
        return $this->allowedDocIdsCache[1];
    }

    /**
     * 範囲の中の文書だけに絞る SQL の条件式（前に AND は付けない）。制限なし（設定が空、または 0 を含む）なら空文字。
     * 結果は isInAllowedParents() が true になる文書と同じ。
     * 祖先をたどる条件を SQL で書くと深さが固定になるため、許可した親から子孫の ID を集めて IN で絞る
     *
     * @param string $alias site_content の別名（呼ぶ側の固定の文字列。別名が無い問い合わせは空）
     * @return string
     * @throws InvalidArgumentException $alias が識別子でないとき
     */
    public function allowedDocsCondition($alias = 'sc')
    {
        $alias = (string)$alias;
        if ($alias !== '' && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
            throw new InvalidArgumentException('Invalid table alias');
        }
        if (!evo()->conf_var('allowed_parents') || in_array(0, $this->getAllowedParentIds(), true)) {
            return '';
        }
        $ids = array_map('intval', (array)$this->getUserAllowedDocs());
        return sprintf(
            '%sid IN (%s)',
            $alias === '' ? '' : $alias . '.',
            $ids ? implode(',', $ids) : '0'
        );
    }

    /**
     * 許可した親から、子孫を深さの上限なし・削除済みも含めて集める（循環しても止まる）
     *
     * @return int[]
     */
    private function collectAllowedDocIds()
    {
        $found = [];
        $level = array_map('intval', $this->getAllowedParentIds());
        foreach ($level as $id) {
            if ($id > 0) {
                $found[$id] = true;
            }
        }
        while ($level) {
            $rs = db()->select(
                'id',
                '[+prefix+]site_content',
                sprintf('parent IN (%s)', implode(',', $level))
            );
            $level = [];
            while ($row = db()->getRow($rs)) {
                $child = (int)$row['id'];
                if (!isset($found[$child])) {
                    $found[$child] = true;
                    $level[] = $child;
                }
            }
        }
        return array_keys($found);
    }

    /**
     * 許可した親それぞれの祖先の ID（範囲の頂点へたどる途中の文書。ツリーに出す・初期に開くために使う）。
     * 深さの上限なしで DB の parent をたどる
     *
     * @return int[]
     */
    public function allowedParentAncestorIds()
    {
        $setting = (string)evo()->conf_var('allowed_parents');
        if ($setting === '') {
            return [];
        }
        if ($this->allowedAncestorIdsCache === null || $this->allowedAncestorIdsCache[0] !== $setting) {
            $ids = [];
            foreach ($this->getAllowedParentIds() as $parent) {
                foreach ($this->getAncestorIds($parent) as $ancestor) {
                    $ids[$ancestor] = $ancestor;
                }
            }
            $this->allowedAncestorIdsCache = [$setting, array_values($ids)];
        }
        return $this->allowedAncestorIdsCache[1];
    }

    // udperms_allowroot の設定（向き A の材料）。ルートに置けるかの判定には canPlaceAtRoot() を使う。
    // udperms_allowroot は文書グループの設定の 1 つなので、文書グループの絞り込みと同じ管理者の判定を使う
    public function isAllowroot()
    {
        return $this->bypassesDocumentGroups() || (bool)evo()->config('udperms_allowroot');
    }

    /**
     * 文書をルート（親が 0）に置いてよいか。ルートに置く入口（新規・保存での親の変更・移動・複製・
     * 親の選択・作成のボタン）は、すべてこの判定を使う。
     *
     * 考え方（向き B）: udperms_allowroot は文書グループの設定の 1 つで、use_udperms が有効なときだけ効く
     * （設定の画面でも有効なときだけ見える）。use_udperms が無効なら誰でもルートに置ける。
     * 向き A（use_udperms に関係なく udperms_allowroot で決める）に切り替えるなら、この 1 行だけを
     * isAllowroot() にすればよい。
     *
     * 許可するリソースの範囲（isInAllowedParents(0)）は別の判定なので、ここには混ぜない。
     *
     * @return bool
     */
    public function canPlaceAtRoot()
    {
        return evo()->config('use_udperms') != 1 || $this->isAllowroot();
    }

    // PHP の設定から求めたアップロードサイズの上限（バイト数）。無制限なら 0
    public function getUploadMaxsize()
    {
        $limits = [];
        foreach (['upload_max_filesize', 'post_max_size', 'memory_limit'] as $key) {
            $bytes = ini_size_to_bytes(ini_get($key));
            if ($bytes > 0) {
                $limits[] = $bytes;
            }
        }
        return $limits ? min($limits) : 0;
    }

    /**
     * この利用者が付け外ししてよい文書グループ（画面と保存処理、ddAutoFolders の共通の判定）
     * 変えてよいグループは、権限が無い側の非公開のグループを除き、
     * 管理者でなければ出すグループのどれかに所属している場合に限る
     *
     * @return array ids: 変えてよいグループの id（キー）／ yes・no: 出すグループのうち、所属している数・いない数
     */
    public function documentGroupAccess()
    {
        $rs = db()->select(
            'id, private_memgroup, private_webgroup',
            '[+prefix+]documentgroup_names'
        );
        $ids = [];
        $yes = 0;
        $no = 0;
        while ($row = db()->getRow($rs)) {
            if (!evo()->hasPermission('access_permissions') && $row['private_memgroup'] == 1) {
                continue;
            }
            if (!evo()->hasPermission('web_access_permissions') && $row['private_webgroup'] == 1) {
                continue;
            }
            $groupId = (int)$row['id'];
            $ids[$groupId] = true;
            if ($this->countDocumentGroupMembership($groupId) > 0) {
                ++$yes;
            } else {
                ++$no;
            }
        }
        if (!$this->isAdmin() && !$yes && $no) {
            $ids = [];
        }
        return ['ids' => $ids, 'yes' => $yes, 'no' => $no];
    }

    // 利用者が文書グループ $groupId にアクセスできる、マネージャーグループとウェブグループの数の合計
    private function countDocumentGroupMembership($groupId)
    {
        $groupId = (int)$groupId;
        $userId = (int)sessionv('mgrInternalKey');
        $mgr = db()->getValue(
            db()->select(
                'COUNT(mg.id)',
                '[+prefix+]membergroup_access mga, [+prefix+]member_groups mg',
                sprintf(
                    'mga.membergroup=mg.user_group AND mga.documentgroup=%d AND mg.member=%d',
                    $groupId,
                    $userId
                )
            )
        );
        $web = db()->getValue(
            db()->select(
                'COUNT(mg.id)',
                '[+prefix+]webgroup_access mga, [+prefix+]web_groups mg',
                sprintf(
                    'mga.webgroup=mg.webgroup AND mga.documentgroup=%d AND mg.webuser=%d',
                    $groupId,
                    $userId
                )
            )
        );
        return (int)$mgr + (int)$web;
    }

    /**
     * 送られてきた「グループの id,印」（例: 1,new）から、グループの id を取り出す
     *
     * @param string $valuePair
     * @return int
     */
    public function postedDocumentGroupId($valuePair)
    {
        return (int)strtok((string)$valuePair, ',');
    }

    /**
     * 選んだ文書グループのうち、この利用者が変えてよいものの id の一覧。文書グループの権限（use_udperms）が有効でないときは空。
     * $selected を省くと、送られた文書グループ（document_groups）を使う。このとき「すべての文書グループ」（chkalldocs）が
     * on のときと、配列でないときは空。文字列と整数でない要素は無いものとして扱う
     *
     * @param array|null $access documentGroupAccess() の結果。すでに持っていれば渡して問い合わせを省く
     * @param array|null $selected 選んだ文書グループの id
     * @return int[]
     */
    public function postedChangeableDocumentGroupIds($access = null, ?array $selected = null)
    {
        if (evo()->config('use_udperms') != 1 || ($selected === null && postv('chkalldocs') === 'on')) {
            return [];
        }
        $selected = $selected ?? postv('document_groups');
        if (!is_array($selected)) {
            return [];
        }
        $access = $access ?: $this->documentGroupAccess();
        $groupIds = [];
        foreach ($selected as $valuePair) {
            if (!is_string($valuePair) && !is_int($valuePair)) {
                continue;
            }
            $groupId = $this->postedDocumentGroupId($valuePair);
            if ($groupId && isset($access['ids'][$groupId])) {
                $groupIds[$groupId] = $groupId;
            }
        }
        return array_values($groupIds);
    }

    /**
     * 新規の文書に付く文書グループの id。
     * 変えてよいグループ（documentGroupAccess() の ids）は選んだ値（$selected。省くと送られた値）に従い、
     * 変えてよくないグループは親から引き継ぐ（親の守りを子に伝える。ids が空ならすべて引き継ぐ）。
     * use_udperms が無効、または親が 0 で送られた値も無いときは空
     *
     * @param int $parentId 親の文書（0 は引き継ぎなし）
     * @param array|null $access documentGroupAccess() の結果。すでに持っていれば渡して問い合わせを省く
     * @param int[]|null $selected 選んだ文書グループの id。省くと送られた値
     * @return int[] 文書グループの id（昇順）
     */
    public function newDocumentGroupIds($parentId, $access = null, ?array $selected = null)
    {
        if (evo()->config('use_udperms') != 1) {
            return [];
        }
        $parentId = (int)$parentId;
        $access = $access ?: $this->documentGroupAccess();
        $groups = [];
        foreach ($this->postedChangeableDocumentGroupIds($access, $selected) as $groupId) {
            $groups[(int)$groupId] = true;
        }
        if ($parentId) {
            foreach ($this->currentDocumentGroupIds($parentId) as $groupId) {
                if (!isset($access['ids'][$groupId])) {
                    $groups[$groupId] = true;
                }
            }
        }
        $groups = array_keys($groups);
        sort($groups);
        return $groups;
    }

    /**
     * 更新後の文書に付く文書グループの id。
     * 変えてよいグループは選んだ値（$selected。省くと送られた値）に置き換え、変えてよくないグループは今付いているものを残す。
     * use_udperms が無効のときは今付いているものをそのまま返す（保存では変えない）
     *
     * @param int $docId 更新する文書
     * @param array|null $access documentGroupAccess() の結果。すでに持っていれば渡して問い合わせを省く
     * @param int[]|null $current currentDocumentGroupIds() の結果。すでに持っていれば渡して問い合わせを省く
     * @param int[]|null $selected 選んだ文書グループの id。省くと送られた値
     * @return int[] 文書グループの id（昇順）
     */
    public function updatedDocumentGroupIds($docId, $access = null, $current = null, ?array $selected = null)
    {
        $current = $current ?? $this->currentDocumentGroupIds($docId);
        if (evo()->config('use_udperms') != 1) {
            return $current;
        }
        $access = $access ?: $this->documentGroupAccess();
        $groups = [];
        foreach ($current as $groupId) {
            if (!isset($access['ids'][$groupId])) {
                $groups[$groupId] = true;
            }
        }
        foreach ($this->postedChangeableDocumentGroupIds($access, $selected) as $groupId) {
            $groups[(int)$groupId] = true;
        }
        $groups = array_keys($groups);
        sort($groups);
        return $groups;
    }

    /**
     * 文書に今付いている文書グループの id
     *
     * @param int $docId
     * @return int[] 昇順、重複なし
     */
    public function currentDocumentGroupIds($docId)
    {
        $groups = [];
        $rs = db()->select(
            'DISTINCT document_group',
            '[+prefix+]document_groups',
            sprintf('document=%d', (int)$docId),
            'document_group'
        );
        while ($row = db()->getRow($rs)) {
            $groups[] = (int)$row['document_group'];
        }
        return $groups;
    }

    /**
     * 文書グループの絞り込みを受けない管理者か（#1338）。受けないのは isAdmin() の人だけ。
     * use_udperms は見ない（公開側の判定にも使うため）。管理画面の絞り込みは restrictsByDocumentGroups() を通す
     *
     * @return bool
     */
    public function bypassesDocumentGroups()
    {
        return $this->isAdmin();
    }

    /**
     * ログイン中の利用者の所属（セッション mgrDocgroups）を、重複のない正の整数の配列で返す。
     * mgrDocgroups は管理画面のリクエストごとに accesscontrol.inc.php が読み直す
     *
     * @return int[]
     */
    public function userMgrDocumentGroupIds()
    {
        $ids = array_filter(array_map('intval', (array)sessionv('mgrDocgroups', [])), function ($id) {
            return $id > 0;
        });
        return array_values(array_unique($ids));
    }

    /**
     * 管理画面で文書を文書グループで絞るか。use_udperms が 1 で、管理者でないとき
     *
     * @return bool
     */
    public function restrictsByDocumentGroups()
    {
        return evo()->config('use_udperms') == 1 && !$this->bypassesDocumentGroups();
    }

    /**
     * 文書グループで絞るときの SQL の条件式（前に AND は付けない）。絞らないときは空文字。
     * 「届く」文書: privatemgr=0、または所属のグループに入っている文書。
     * privatemgr の列で見るこの式と、保存前の集合で見る canOpenWithDocumentGroups() の定義は同じ
     * （所属のグループはすべて管理側で非公開）。privatemgr の印が実際の所属と合わない経路は #1353。
     * 結合に頼らない副問い合わせなので、どの問い合わせにも入れられる
     *
     * @param string $alias site_content の別名（呼ぶ側の固定の文字列。別名が無い問い合わせは空）
     * @return string
     * @throws InvalidArgumentException $alias が識別子でないとき
     */
    public function documentAccessCondition($alias = 'sc')
    {
        $alias = (string)$alias;
        if ($alias !== '' && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
            throw new InvalidArgumentException('Invalid table alias');
        }
        if (!$this->restrictsByDocumentGroups()) {
            return '';
        }
        $a = $alias === '' ? '' : $alias . '.';
        $groupIds = $this->userMgrDocumentGroupIds();
        if (!$groupIds) {
            return "{$a}privatemgr=0";
        }
        return sprintf(
            '(%sprivatemgr=0 OR %sid IN (SELECT document FROM %s WHERE document_group IN (%s)))',
            $a,
            $a,
            db()->getFullTableName('document_groups'),
            implode(',', $groupIds)
        );
    }

    /**
     * 文書を、この利用者が文書グループの面で管理画面で扱ってよいか。絞らないなら true。
     * 絞るとき（restrictsByDocumentGroups() が真のとき）に限り、存在しない文書は false。
     * 絞らないときは id によらず true（checkPermissions() の修正前と同じ）
     *
     * @param int|string $docId
     * @return bool
     */
    public function canAccessDocument($docId)
    {
        $cond = $this->documentAccessCondition('sc');
        if ($cond === '') {
            return true;
        }
        $rs = db()->select(
            'COUNT(sc.id)',
            '[+prefix+]site_content sc',
            sprintf('sc.id=%d AND %s', (int)$docId, $cond)
        );
        return (int)db()->getValue($rs) === 1;
    }

    /**
     * 文書グループの権限（checkPermissions()）と許可するリソースの範囲（isInAllowedParents()）で、その文書を操作できるか。
     * 文書の状態を変える処理（ゴミ箱へ移す・戻す・公開・非公開・完全に削除）が、DocAPI を呼ぶ前に確かめる
     *
     * @param int|string $docId
     * @return bool
     */
    public function isDocumentInScope($docId)
    {
        $docId = (int)$docId;
        return evo()->checkPermissions($docId) && $this->isInAllowedParents($docId);
    }

    /**
     * ゴミ箱へ移す・戻すときに一緒に動く文書（DocAPI の trashCheck()・restoreCheck() が返す children と、戻すときの ancestors）が、
     * すべて操作できる範囲（isDocumentInScope()）の中かを確かめる。DocAPI の trash()・restore() は利用者の権限を見ないので、
     * 選んだ文書の確かめとは別に、ここで止める。管理画面のゴミ箱の操作（a=6・a=63・a=121）と Doc Manager の一括変更が使う
     *
     * @param array $plan trashCheck()・restoreCheck() の戻り値
     * @return string 止める理由（範囲の外の文書の ID つき）。空なら操作できる
     */
    public function movedDocumentsDenial(array $plan)
    {
        foreach (array_merge($plan['children'] ?? [], $plan['ancestors'] ?? []) as $otherId) {
            if (!$this->isDocumentInScope($otherId)) {
                return sprintf('%s (ID:%d)', lang('access_permission_denied'), $otherId);
            }
        }
        return '';
    }

    /**
     * isDocumentInScope() を SQL の条件式にしたもの。文書グループ（documentAccessCondition()）と
     * 許可するリソースの範囲（allowedDocsCondition()）の両方で絞る（前に AND は付けない。絞らないときは空文字）。
     * 文書を並べる画面（予約の一覧・システム情報の最近の文書など）が、開けない文書を出さないために使う
     *
     * @param string $alias site_content の別名（呼ぶ側の固定の文字列。別名が無い問い合わせは空）
     * @return string
     * @throws InvalidArgumentException $alias が識別子でないとき
     */
    public function documentScopeCondition($alias = 'sc')
    {
        $conds = array_filter([
            $this->documentAccessCondition($alias),
            $this->allowedDocsCondition($alias),
        ], 'strlen');
        return $conds ? '(' . implode(') AND (', $conds) . ')' : '';
    }

    /**
     * 今の利用者が開ける文書だけに絞る SQL の条件式（絞らないときは 1=1）。documentScopeCondition() に、
     * 未公開の文書の条件（canOpenUnpublished() と同じく、view_unpublished が無い利用者は自分が最後に編集したものだけ）を足したもの。
     * 題名から編集画面へ進める一覧（コマンドパレット・ダッシュボード）と、管理画面のユーザー向けの API の一覧
     * （EvoApiManagerDocuments::index()）が使う
     *
     * @param string $alias site_content の別名
     */
    public function visibleDocumentsCondition(string $alias = 'sc'): string
    {
        $condition = $this->documentScopeCondition($alias) ?: '1=1';
        if (evo()->hasPermission('view_unpublished')) {
            return $condition;
        }
        return "{$condition} AND ({$alias}.published=1 OR {$alias}.editedby=" . (int)evo()->getLoginUserID() . ')';
    }

    /**
     * 文書を公開してよいか（publish_document などの権限は呼ぶ側で確かめる）。
     * view_unpublished が無い利用者は、自分が公開した文書（publishedby）だけを公開し直せる
     *
     * @param int|string $docId
     * @return bool
     */
    public function canPublishDocument($docId)
    {
        if (evo()->hasPermission('view_unpublished')) {
            return true;
        }
        $publishedBy = db()->getValue(db()->select('publishedby', '[+prefix+]site_content', 'id=' . (int)$docId));
        return $publishedBy !== false && $publishedBy !== null && (int)$publishedBy === (int)evo()->getLoginUserID();
    }

    /**
     * 文書の編集画面（a=27・131・132）と表示画面（a=3）を開けない理由を返す。開けるなら空文字。
     * 理由の順は、許可するリソースの範囲（isInAllowedParents()）、view_document の権限、文書グループ（canAccessDocument()）、
     * 未公開の文書を開けるか（canOpenUnpublishedAll()。保存されている値で見る）。
     * 入口は理由ごとにエラーの出し方を変える。リクエストの値は読まない
     *
     * @param int|string $docId
     * @return string 'invalid_id'|'out_of_range'|'no_permission'|'document_group'|'unpublished'|''
     */
    public function documentEditorDenial($docId)
    {
        $docId = (int)$docId;
        if ($docId <= 0) {
            return 'invalid_id';
        }
        if (!$this->isInAllowedParents($docId)) {
            return 'out_of_range';
        }
        if (!$this->can('document.view')) {
            return 'no_permission';
        }
        if (!$this->canAccessDocument($docId)) {
            return 'document_group';
        }
        if (!$this->canOpenUnpublishedAll([$docId])) {
            return 'unpublished';
        }
        return '';
    }

    /**
     * 文書の編集画面を、この利用者が開けるか（documentEditorDenial() が空か）。
     * 保存できるかは save_document（呼ぶ側が見る）。QuickManager のボタンの表示と TV の保存、
     * 下書きの保存・採用・削除・予約の取り消し（a=128・129・130・134）と採用の画面（a=133）が使う
     *
     * @param int|string $docId
     * @return bool
     */
    public function canOpenDocumentEditor($docId)
    {
        return $this->documentEditorDenial($docId) === '';
    }

    /**
     * 編集画面を通らずに、文書の中身を変えてよいか（編集画面を開いて保存できる利用者と同じ条件）。
     * 下書きのある文書は、公開の権限が無ければ編集画面を開けない（DocumentMenu の「編集」を隠す条件と同じ）。
     * ツリーでの名前の変更（a=147）・変更履歴の復元と削除（a=155）・更新の API が使う。ゴミ箱の中か・ほかの人が編集中かは呼ぶ側が見る
     */
    public function canChangeDocumentContent(int $docId): bool
    {
        require_once MODX_CORE_PATH . 'draft_store.class.inc.php';
        return $this->can('document.rename')
            && $this->isDocumentInScope($docId)
            && $this->canOpenUnpublishedAll([$docId])
            && (evo()->hasPermission('publish_document') || !EvoDraftStore::find($docId));
    }

    /**
     * 親の下に文書を新規作成する画面（a=4 に pid を付けたもの）を、この利用者が開けるか。
     * 新規作成の権限（can('document.create')。保存 a=5 が求める new_document と save_document）、
     * 許可するリソースの範囲（isInAllowedParents()。保存の処理と同じ）、親の文書グループ（canAccessDocument()）を見る。
     * 親が 0 以下（ルート）のときは、保存の処理と同じく canPlaceAtRoot() と、ルートが許可するリソースの範囲の中にあるか（isInAllowedParents(0)）の両方を見る。
     * リクエストの値は読まない。メニュー・ダッシュボード・ツリー・文書一覧・QuickManager（追加ボタンとカスタムの「new」ボタン）・
     * 保存後の「続けて新規」（save_resource.processor.php）・作成の API が使う
     *
     * @param int|string $parentId
     * @return bool
     */
    public function canCreateDocumentUnder($parentId)
    {
        if (!$this->can('document.create')) {
            return false;
        }
        $parentId = (int)$parentId;
        if ($parentId <= 0) {
            return $this->canUseRootAsParent();
        }
        return $this->isInAllowedParents($parentId) && $this->canAccessDocument($parentId);
    }

    /**
     * ルート（親が 0）を親にできるか。ルートに置いてよい（canPlaceAtRoot()）うえで、
     * ルートが許可するリソースの範囲の中にある（isInAllowedParents(0)）ときだけ true。
     * 新規作成・移動・インポートなど、ルートを親にする入口の判定の正。new_document は見ない
     *
     * @return bool
     */
    public function canUseRootAsParent()
    {
        return $this->canPlaceAtRoot() && $this->isInAllowedParents(0);
    }

    /**
     * 文書グループで絞るときの、TV（テンプレート変数）の SQL の条件式（前に AND は付けない）。絞らないときは空文字。
     * TV のアクセスの判定の正はここ（編集画面・保存・QuickManager が使う）。
     * 絞るかどうかは文書の判定と同じ restrictsByDocumentGroups()（#1338）。
     * 「届く」TV: site_tmplvar_access に行が無い、または所属のグループの行がある。
     * 副問い合わせは外側の行を参照しない（相関なし）。別名があってもなくても同じ式で、
     * どの問い合わせにも入れられる。site_tmplvar_access.tmplvarid は NOT NULL
     * （manager/includes/setup/create_tables.sql）なので、NOT IN が NULL で崩れることは無い
     *
     * @param string $alias site_tmplvars の別名（呼ぶ側の固定の文字列。別名が無い問い合わせは空）
     * @return string
     * @throws InvalidArgumentException $alias が識別子でないとき
     */
    public function tmplvarAccessCondition($alias = 'tv')
    {
        $alias = (string)$alias;
        if ($alias !== '' && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
            throw new InvalidArgumentException('Invalid table alias');
        }
        if (!$this->restrictsByDocumentGroups()) {
            return '';
        }
        $a = $alias === '' ? '' : $alias . '.';
        $table = db()->getFullTableName('site_tmplvar_access');
        $groupIds = $this->userMgrDocumentGroupIds();
        $unrestricted = sprintf('%sid NOT IN (SELECT tmplvarid FROM %s)', $a, $table);
        if (!$groupIds) {
            return $unrestricted;
        }
        return sprintf(
            '(%s OR %sid IN (SELECT tmplvarid FROM %s WHERE documentgroup IN (%s)))',
            $unrestricted,
            $a,
            $table,
            implode(',', $groupIds)
        );
    }

    /**
     * TV を、この利用者が文書グループの面で扱ってよいか。絞らないなら true。
     * 絞るとき（restrictsByDocumentGroups() が真のとき）に限り、存在しない TV は false
     *
     * @param int|string $tmplvarId
     * @return bool
     */
    public function canAccessTmplvar($tmplvarId)
    {
        $cond = $this->tmplvarAccessCondition('tv');
        if ($cond === '') {
            return true;
        }
        $rs = db()->select(
            'COUNT(tv.id)',
            '[+prefix+]site_tmplvars tv',
            sprintf('tv.id=%d AND %s', (int)$tmplvarId, $cond)
        );
        return (int)db()->getValue($rs) === 1;
    }

    /**
     * 文書グループの集合が付いた文書を、この利用者が管理画面で開けるか（#1318）。
     * 絞らない（restrictsByDocumentGroups() が false）、または集合が届く（管理側で非公開のグループが
     * 無い、または利用者の所属と重なる）とき true。documentAccessCondition() と同じ定義を、
     * 保存前の集合に当てたもの
     *
     * @param int[] $groupIds 文書に付く文書グループの id
     * @return bool
     */
    public function canOpenWithDocumentGroups($groupIds)
    {
        if (!$this->restrictsByDocumentGroups()) {
            return true;
        }
        $private = $this->mgrPrivateDocumentGroupIds($groupIds);
        return !$private || (bool)array_intersect($private, $this->userMgrDocumentGroupIds());
    }

    /**
     * 文書グループのうち、管理側で非公開のもの（membergroup_access に行があるもの）の id。
     * setMgrDocsAsPrivate() が privatemgr=1 を付ける定義と同じ
     *
     * @param int[] $groupIds
     * @return int[]
     */
    public function mgrPrivateDocumentGroupIds($groupIds)
    {
        $groupIds = array_unique(array_filter(array_map('intval', (array)$groupIds)));
        if (!$groupIds) {
            return [];
        }
        $rs = db()->select(
            'DISTINCT mga.documentgroup',
            '[+prefix+]membergroup_access mga',
            sprintf('mga.documentgroup IN (%s)', implode(',', $groupIds))
        );
        return array_map('intval', db()->getColumn('documentgroup', $rs) ?: []);
    }

    /**
     * 新規の文書に文書グループを付ける（付けるグループは newDocumentGroupIds() の規則）。
     *
     * @param int $docId 付ける先の新規の文書
     * @param int $parentId 親の文書（0 は引き継ぎなし）
     * @param array|null $access documentGroupAccess() の結果。すでに持っていれば渡して問い合わせを省く
     * @param int[]|null $selected 選んだ文書グループの id。省くと送られた値
     * @return int[] 付けた文書グループの id（昇順）。DB の書き込みの失敗は DBAPI の既定（messageQuit）に任せる
     */
    public function setNewDocumentGroups($docId, $parentId, $access = null, ?array $selected = null)
    {
        $docId = (int)$docId;
        $groups = $this->newDocumentGroupIds($parentId, $access, $selected);
        if (!$groups || !$docId) {
            return [];
        }
        $values = [];
        foreach ($groups as $groupId) {
            $values[] = sprintf('(%d,%d)', $groupId, $docId);
        }
        db()->query(
            sprintf(
                'INSERT INTO %s (document_group, document) VALUES %s',
                evo()->getFullTableName('document_groups'),
                implode(',', $values)
            )
        );
        return $groups;
    }

    public function getTplModule()
    {
        ob_start();
        include_once(MODX_MANAGER_PATH . 'actions/header.inc.php');
        echo '[+content+]';
        include_once(MODX_MANAGER_PATH . 'actions/footer.inc.php');
        return ob_get_clean();
    }

    public function loadDatePicker($path)
    {
        include_once($path);
        $dp = new DATEPICKER();
        return evo()->mergeSettingsContent($dp->getDP());
    }
}

<?php
require_once MODX_CORE_PATH . 'form_flow.class.inc.php';
require_once MODX_CORE_PATH . 'field_row.class.inc.php';
require_once MODX_CORE_PATH . 'password_policy.class.inc.php';
require_once MODX_CORE_PATH . 'error_reporting.class.inc.php';
require_once MODX_CORE_PATH . 'element_types.class.inc.php';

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

    public $action; // action directive

    /** @var array|null recordActiveUser() が置き換える前の active_users の行（無かったときは空の配列、置き換えていなければ null） */
    private $previousActiveUser = null;

    public function __construct()
    {
        global $action;
        $this->action = $action; // set action directive
    }

    /**
     * アップデート待ち（未適用のマイグレーションがある）かどうか。判定の正本は EvoMigrator::hasPending()。
     * 戻す先の install/ があるかは見ない（呼び出し側が、ある・無いで案内を分ける）
     *
     * @return bool
     */
    public function isUpdatePending(): bool
    {
        require_once MODX_CORE_PATH . 'migrator.class.inc.php';
        return (new EvoMigrator())->hasPending();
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
        if (!$_POST) {
            return false;
        }
        $actionId = $id ?: $this->action;
        // パスワードは差し戻さない（セッションに平文を残さない）
        $values = array_diff_key(array_merge($_POST, $override), array_flip(EvoPasswordPolicy::FORM_FIELDS));
        $_SESSION['mgrFormValues'][$actionId] = $values;
        return true;
    }

    /**
     * 入力エラーで編集画面（4: 新規、72: ウェブリンク、27・131: 更新）へ戻すときの URL。
     * 差し戻した入力（saveFormValues）の template を newtemplate で渡し、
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
     * @param string[] $checkboxes チェックボックスの項目名（locked など）
     * @param string[] $lists チェックボックスの複数選択の項目名（sysevents・user_groups など）。
     *                        未選択だと送信されないので、差し戻しのときは空配列にして DB の値と区別する
     * @return array
     */
    public function restoreElementFormValues(array $content, string $codeKey = '', array $checkboxes = ['locked'], array $lists = []): array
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
        $previous = db()->getRow(
            db()->select('*', '[+prefix+]active_users', where('internalKey', '=', $userId), '', 1)
        );
        $this->replaceActiveUser([
            'internalKey' => $userId,
            'username'    => (string) sessionv('mgrShortname'),
            'lasthit'     => (int) serverv('REQUEST_TIME', time()),
            'action'      => (int) $this->action,
            'id'          => request_intvar('id'),
            'ip'          => (string) real_ip(),
        ]);
        $this->previousActiveUser = $previous ?: [];
    }

    /**
     * この要求で recordActiveUser() が置き換えた行を、置き換える前に戻す（前の行が無ければ消す）。
     * 断られた人が「編集中」に数えられ、先に開いている人が開き直しを断られるのを防ぐ。errorHandler::dumpError() が呼ぶ
     */
    public function restoreActiveUser(): void
    {
        if ($this->previousActiveUser === null) {
            return;
        }
        if ($this->previousActiveUser) {
            $this->replaceActiveUser($this->previousActiveUser);
        } else {
            db()->delete('[+prefix+]active_users', where('internalKey', '=', (int) evo()->getLoginUserID()));
        }
        $this->previousActiveUser = null;
    }

    private function replaceActiveUser(array $row): void
    {
        // DBAPI は値を呼び出し側で安全化する取り決め。SQL を組み立てる直前にまとめてエスケープする
        db()->query(sprintf(
            "REPLACE INTO %s (internalKey, username, lasthit, id, action, ip) VALUES (%d, '%s', %d, %d, %d, '%s')",
            evo()->getFullTableName('active_users'),
            $row['internalKey'],
            db()->escape($row['username']),
            $row['lasthit'],
            $row['id'],
            $row['action'],
            db()->escape($row['ip'])
        ));
    }

    /**
     * 編集中のほかの利用者を探す（active_users に、自分以外でそのアクションの行があるか）。
     *
     * @param int $action 編集の画面のアクション番号
     * @param int|null $id 編集している対象の id。null なら id を問わない（グローバル設定のように対象が 1 つの画面）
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
     * 編集・下書き・表示の画面と下書きの処理・移動（a=52）・子孫も含めた複製（a=94）が使う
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
    { // password_hash | md5 | v1 | phpass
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
        $actions = explode(
            ',',
            '10,100,101,102,106,107,108,11,112,113,114,115,117,74,12,120,13,131,16,17,18,19,2,200,22,23,26,27,28,29,3,300,301,31,35,38,4,40,51,53,59,70,71,72,75,76,77,78,81,83,84,86,87,88,9,91,93,95,99,998,999'
        );
        if (in_array($action, $actions)) {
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
            ['class' => $ph['label'] == lang('cancel') ? 'mutate' : ''],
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

    //Delete category & associations
    public function deleteCategory($catId = 0)
    {
        if (!$catId) {
            return;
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
    }

    /**
     * エレメントの新規・編集の画面を開く前の確かめをして、編集する行を読み込む。
     * 権限が無い・新規でも編集でもない画面・行が無いときはエラー 3、id が正しくないときはエラー 2、
     * ほかの利用者が編集中のときはエラー 5 の画面を出して止まる。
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

        abort_if_invalid_id('id', true);
        $id = request_intvar('id');

        $username = $this->editLockedBy(EvoFormFlow::screen($type, 'edit'), $id);
        if ($username !== '') {
            alert()->setError(5, sprintf(lang('lock_msg'), $username, $lockLabel));
            alert()->dumpError();
        }

        $row = db()->getRow(db()->select('*', "[+prefix+]{$def['table']}", where('id', '=', $id)));
        if (!$row) {
            alert()->setError(3);
            alert()->dumpError();
        }
        return $row;
    }

    /**
     * エレメントを id で 1 件削除する（関連テーブルの行も消し、削除の前後のイベントを呼ぶ）。
     * 権限の確かめとキャッシュの削除は呼び出し側で行う。
     *
     * @param string $type EvoElementTypes の種類
     * @param int $id エレメントの id
     * @return bool 削除の SQL がすべて通ったら true
     */
    public function deleteElement($type, $id)
    {
        $def = EvoElementTypes::get($type);
        $id = (int) $id;
        if (!$def || $id < 1) {
            return false;
        }

        $params = ['id' => $id];
        evo()->invokeEvent($def['events']['before_delete'], $params);

        if (!db()->delete("[+prefix+]{$def['table']}", where('id', '=', $id))) {
            return false;
        }
        foreach ($def['relations'] as $relation) {
            if (!db()->delete("[+prefix+]{$relation['table']}", where($relation['key'], '=', $id))) {
                return false;
            }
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
        $row[$nameField] = str_replace('[+title+]', $source[$nameField], lang('duplicate_title_string'));
        if (isset($def['guid_field'])) {
            $row[$def['guid_field']] = $this->createGuid();
        }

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
     */
    public function notice(string $message): void
    {
        if ($message === '') {
            return;
        }
        $queue = sessionv('ManagerNoticeQueue', []);
        $queue[] = $message;
        sessionv('*ManagerNoticeQueue', $queue);
    }

    /**
     * 積んだ知らせを出す <script>（無ければ空文字）。出したものはセッションから消す。
     * ページ全体の応答でもシェルの部分の応答でも通る evoRenderPaneFooterExtras()（helpers.php）から呼ぶ
     */
    public function renderNotices(): string
    {
        // 知らせを読まずに残す応答（出しても、読み直しや移動、別の部分の応答で消える）:
        // - 管理画面ごと読み直す画面（refresh=page。グローバル設定の保存のあとの待ちの画面など）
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
            $calls[] = sprintf('EvoNotice.show(%s);', js_literal($message));
        }
        return "<script type=\"text/javascript\">\n    Evo.ready(function () {\n        "
            . implode("\n        ", $calls)
            . "\n    });\n</script>\n";
    }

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
                'mu.id, ua.role, ua.blocked, ua.blockeduntil, ua.blockedafter, ua.failedlogincount',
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
     * 文書グループを削除してよいか。管理側・Web 側の結びつきのある側の権限（access_permissions・web_access_permissions）が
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
        if ($impact['manager'] && !hasPermission('access_permissions')) {
            $missing[] = lang('role_access_persmissions');
        }
        if ($impact['web'] && !hasPermission('web_access_permissions')) {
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
        $used = db()->count(db()->select('id', '[+prefix+]' . $table, [
            where('name', '=', db()->escape($name)),
            and_where('id', '!=', $exceptId),
        ], '', 1));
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
     * 文書グループの id を持つ表（install/sql/create_tables.sql）のうち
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
     * リソースの祖先 ID を近い順に返す。
     * getParentIds() と違い、深さの上限やエイリアスのキャッシュに頼らず DB の parent を直接たどる。
     * 既に循環しているデータでも止まるよう、一度たどった ID に戻ったら打ち切る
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
     * 親が今の親から変わるときだけ呼ぶ（範囲の頂点の文書の今の親は範囲の外のため）。
     *
     * @param int[] $docIds 親を変える文書
     * @param int $parentId 新しい親の ID
     * @return string
     */
    public function parentChangeDeniedMessage(array $docIds, $parentId)
    {
        $parentId = (int)$parentId;
        $message = $this->invalidParentMessage($docIds, $parentId);
        if ($message) {
            return $message;
        }
        if (!evo()->checkPermissions($parentId) || !$this->isInAllowedParents($parentId)) {
            return lang('access_permission_parent_denied');
        }
        return '';
    }

    public function isAllowed($id)
    {
        global $modx;

        if (!$id) {
            // pid が送られたかどうかだけを見る（'0'・空は無いものと同じ）
            if (!anyv('pid')) {
                return true;
            }

            // 形式違い・配列は 0（ルート）になり、ルートが許可の一覧に無ければ下で拒否される
            $id = request_intvar('pid');
        }

        if (!evo()->conf_var('allowed_parents')) {
            return true;
        }

        if (!isset(evo()->user_allowed_docs)) {
            evo()->user_allowed_docs = $this->getUserAllowedDocs();
        }

        if (!in_array($id, (array)evo()->user_allowed_docs)) {
            return false;
        }

        return true;
    }

    public function isContainAllowed($id)
    {
        if ($this->isAllowed($id)) {
            return true;
        }

        $childlen = evo()->getChildIds($id);
        if (!$childlen) {
            return false;
        }

        foreach ($childlen as $child) {
            if (in_array($child, (array)evo()->user_allowed_docs)) {
                return true;
            }
        }
        return false;
    }

    /**
     * 文書が、ログイン中の利用者の「許可するリソース」（allowed_parents）の範囲の中かを返す。
     * 文書を変える処理から、確かめる文書や作成先・移動先の親の ID を明示して呼ぶ。リクエストの値は読まない。
     * 設定が空なら常に true（画面の側の isAllowed() と同じ基準）。設定があるのに正しい ID が 1 つも無いときは false。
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

    public function getUserAllowedDocs()
    {
        global $modx;

        $modx->user_allowed_docs = [];
        $allowed_parents = $this->getAllowedParentIds();

        if (!$allowed_parents) {
            return '';
        }

        // 0（ルート）を含むときは getChildIds(0) がサイト全体を返す（修正前と同じ）
        $_ = [];
        foreach ($allowed_parents as $parent) {
            $children = evo()->getChildIds($parent);
            $_[] = $parent;
            foreach ($children as $child) {
                $_[] = $child;
            }
        }
        $modx->user_allowed_docs = $_;
        return $modx->user_allowed_docs;
    }

    /**
     * allowed_parents の範囲の中の文書だけに絞る SQL の条件式（前に AND は付けない）。制限なし（設定が空、または 0 を含む）なら空文字。
     * 範囲は getUserAllowedDocs() の一覧と同じ（許可した親と、その子孫。削除済みとその下を除き、10 階層まで）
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
     * 文書グループの制限を受けない利用者か（checkPermissions() と同じ基準。管理者か save_role）
     *
     * @return bool
     */
    public function bypassesDocumentGroups()
    {
        return $this->isAdmin() || evo()->hasPermission('save_role');
    }

    /**
     * 管理画面で文書を文書グループで絞るか。use_udperms が 1 で、制限を受けない利用者でないとき
     *
     * @return bool
     */
    public function restrictsByDocumentGroups()
    {
        return evo()->config('use_udperms') == 1 && !$this->bypassesDocumentGroups();
    }

    /**
     * 文書グループで絞るときの SQL の条件式（前に AND は付けない）。絞らないときは空文字。
     * 「届く」文書: privatemgr=0、または所属のグループ（セッション mgrDocgroups）に入っている文書。
     * 1 件の判定 checkPermissions() と同じ基準。結合に頼らない副問い合わせなので、どの問い合わせにも入れられる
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
        $groupIds = array_values(array_unique(array_filter(
            array_map('intval', (array)sessionv('mgrDocgroups', [])),
            function ($id) {
                return $id > 0;
            }
        )));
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
     * 文書グループの権限（checkPermissions()）と許可するリソースの範囲（isInAllowedParents()）で、その文書を操作できるか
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
     * ゴミ箱へ移す・戻すときに一緒に動く文書（docDeleteCheck() が返す children と、戻すときに一緒に戻す子孫）が、
     * すべて操作できる範囲（isDocumentInScope()）の中かを確かめる。選んだ文書の確かめとは別に、ここで止める。
     * 管理画面のゴミ箱の操作（a=6・a=63・a=121）が使う
     *
     * @param array $plan ['children' => 一緒に動く子孫の ID, 'ancestors' => 一緒に戻す先祖の ID（1.3 系では使わない）]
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
     * 文書を並べる画面（検索・予約の一覧・システム情報の最近の文書など）が、開けない文書を出さないために使う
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
     * エレメントを保存してよいか。既存のものの保存は保存の権限（EvoElementTypes の permissions.save）、
     * 新規の保存は新規の画面と同じ権限（permissions.new）も要る（新規の画面を開けない人が、保存の処理へ直接送って新規に作れないように）
     *
     * @param string $type EvoElementTypes の種類（template・tmplvar・snippet・chunk・plugin・module）
     * @param string $mode EvoFormFlow::postedMode() の値（new・edit）
     * @return bool
     */
    public function canSaveElement($type, $mode)
    {
        $permissions = EvoElementTypes::get($type)['permissions'];
        if (!evo()->hasPermission($permissions['save'])) {
            return false;
        }
        return $mode !== 'new' || evo()->hasPermission($permissions['new']);
    }

    // ルート直下にリソースを作ってよいか
    public function isAllowroot()
    {
        return evo()->hasPermission('save_role') || (bool)evo()->config('udperms_allowroot');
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
     * 送られた文書グループ（document_groups）のうち、この利用者が変えてよいものの id の一覧。
     * 文書グループの権限（use_udperms）が有効でないとき、「すべての文書グループ」（chkalldocs）が on のとき、
     * 配列でないときは空。文字列でない要素は無いものとして扱う
     *
     * @param array|null $access documentGroupAccess() の結果。すでに持っていれば渡して問い合わせを省く
     * @return int[]
     */
    public function postedChangeableDocumentGroupIds($access = null)
    {
        if (evo()->config('use_udperms') != 1 || postv('chkalldocs') === 'on') {
            return [];
        }
        $posted = postv('document_groups');
        if (!is_array($posted)) {
            return [];
        }
        $access = $access ?: $this->documentGroupAccess();
        $groupIds = [];
        foreach ($posted as $valuePair) {
            if (!is_string($valuePair)) {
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
     * 変えてよいグループ（documentGroupAccess() の ids）は送られた値に従い、
     * 変えてよくないグループは親から引き継ぐ（親の守りを子に伝える。ids が空ならすべて引き継ぐ）。
     * use_udperms が無効、または親が 0 で送られた値も無いときは空
     *
     * @param int $parentId 親の文書（0 は引き継ぎなし）
     * @param array|null $access documentGroupAccess() の結果。すでに持っていれば渡して問い合わせを省く
     * @return int[] 文書グループの id（昇順）
     */
    public function newDocumentGroupIds($parentId, $access = null)
    {
        if (evo()->config('use_udperms') != 1) {
            return [];
        }
        $parentId = (int)$parentId;
        $access = $access ?: $this->documentGroupAccess();
        $groups = [];
        foreach ($this->postedChangeableDocumentGroupIds($access) as $groupId) {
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
     * 変えてよいグループは送られた値に置き換え、変えてよくないグループは今付いているものを残す。
     * use_udperms が無効のときは今付いているものをそのまま返す（保存では変えない）
     *
     * @param int $docId 更新する文書
     * @param array|null $access documentGroupAccess() の結果。すでに持っていれば渡して問い合わせを省く
     * @param int[]|null $current currentDocumentGroupIds() の結果。すでに持っていれば渡して問い合わせを省く
     * @return int[] 文書グループの id（昇順）
     */
    public function updatedDocumentGroupIds($docId, $access = null, $current = null)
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
        foreach ($this->postedChangeableDocumentGroupIds($access) as $groupId) {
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
     * 文書グループの集合が付いた文書を、この利用者が管理画面で開けるか。
     * 編集画面が文書を開くときの 2 つの確認を、そのまま式にしたもの。
     * - 到達できる（$reachable）: 集合に管理側で非公開のグループ（membergroup_access に行がある。
     *   setMgrDocsAsPrivate() と同じ定義。これが privatemgr=1 の元）が無い、または利用者の所属
     *   （sessionv('mgrDocgroups')）と重なる
     * - checkPermissions()（document.parser.subparser.trait.php）: save_role があるか、$reachable
     * - db_value()（mutate_content/functions.php）: isAdmin()、所属が空、または $reachable のとき絞り込みを省く
     * 両方を通ったときだけ true。use_udperms が 1 でなければ常に true。
     * 2 つの確認の食い違い自体は #1338 で 1 か所にまとめる。
     * sessionv('mgrDocgroups') は、管理画面のリクエストで accesscontrol.inc.php が読み直す値が前提
     * （管理画面のリクエストで使う）
     *
     * @param int[] $groupIds 文書に付く文書グループの id
     * @return bool
     */
    public function canOpenWithDocumentGroups($groupIds)
    {
        if (evo()->config('use_udperms') != 1) {
            return true;
        }
        $private = $this->mgrPrivateDocumentGroupIds($groupIds);
        $mine = array_map('intval', (array)sessionv('mgrDocgroups', []));
        $reachable = !$private || (bool)array_intersect($private, $mine);

        $passCheckPermissions = evo()->hasPermission('save_role') || $reachable;
        $passDbValue = $this->isAdmin() || !$mine || $reachable;
        return $passCheckPermissions && $passDbValue;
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
     * @return int[] 付けた文書グループの id（昇順）。DB の書き込みの失敗は DBAPI の既定（messageQuit）に任せる
     */
    public function setNewDocumentGroups($docId, $parentId, $access = null)
    {
        $docId = (int)$docId;
        $groups = $this->newDocumentGroupIds($parentId, $access);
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

<?php

trait DocumentParserAuthUserTrait
{
    private function token_auth()
    {
        $authToken = get_strvar('auth_token');
        if (!$authToken) {
            return null;
        }
        if (!$this->db) {
            $this->loadExtension('DBAPI');
        }
        $rs = db()->select(
            'user',
            '[+prefix+]user_settings',
            [
                where('setting_name', '=', 'auth_token'),
                'AND',
                where('setting_value', '=', db()->escape($authToken))
            ]
        );
        if (!$rs) {
            return false;
        }
        $userid = db()->getValue($rs);
        // トークンに一致するユーザーがいなければ、セッションに触れる前に終える
        if (!$userid) {
            $this->recordLoginAttempt('invalid_token', 0, '');
            return false;
        }
        $user = $this->getUserINfo($userid);
        if (!$user) {
            $this->recordLoginAttempt('invalid_token', 0, '');
            return false;
        }

        // フォームのログインと同じ確かめ（ブロック・IP・曜日）を通らなければ、セッションを作らない
        $denial = managerLoginDenialReason($userid);
        if ($denial) {
            $this->recordLoginAttempt($denial, (int) $userid, (string) $user['username']);
            return false;
        }

        require_once MODX_CORE_PATH . 'manager_login.class.inc.php';
        EvoManagerLogin::establish($user);

        EvoManagerLogin::rememberUsername((string) $user['username'], (bool) get_strvar('rememberme'));

        $this->recordLoginAttempt('auth_token', (int) $userid, (string) $user['username']);
    }

    /**
     * セッションが切れた管理画面の GET の要求を、ログイン状態の維持の cookie でログインし直す（#1893）。
     * cookie の名前の式の正本は EvoRememberLogin::cookieName()。クラスを読まずに判定するため、ここにも書く
     */
    private function rememberLogin()
    {
        if (sessionv('mgrValidated') || !is_get()) {
            return;
        }
        if (cookiev('__Secure-' . session_name() . '_remember') === null) {
            return;
        }
        require_once MODX_CORE_PATH . 'remember_login.class.inc.php';
        EvoRememberLogin::attempt();
    }

    /**
     * token_auth() のログインの試みをログイン履歴に残す（トークンが無い要求では、記録のクラスを読まない）。
     * 設定を読む前に動くので、古い行の削除（EvoLoginLog::prune()）はここでは呼ばない
     */
    private function recordLoginAttempt($reason, $internalKey, $username)
    {
        require_once MODX_CORE_PATH . 'login_log.class.inc.php';
        EvoLoginLog::record($reason, $internalKey, $username);
    }

    // check for manager login session
    public function isLoggedIn($context = 'mgr')
    {
        if (stripos($context, 'm') === 0) {
            return $this->session('mgrValidated');
        }
        if (stripos($context, 'w') === 0) {
            return $this->session('webValidated');
        }
        return false;
    }

    public function getUserFromName($username)
    {
        // 2 つの表に同じ名前の列 id がある。ユーザーの ID は manager_users.id なので、後ろに書いて読む
        $field = 'ua.*, mu.id, mu.username, mu.password';
        $from = [
            '[+prefix+]manager_users mu',
            'LEFT JOIN [+prefix+]user_attributes ua ON ua.internalKey=mu.id'
        ];
        $rs = db()->select(
            $field,
            $from,
            sprintf("BINARY mu.username='%s'", db()->escape($username))
        );

        $total = db()->count($rs);

        if (!$total && config('login_by') !== 'username' && strpos($username, '@') !== false) {
            $rs = db()->select(
                $field,
                $from,
                sprintf("BINARY ua.email='%s'", db()->escape($username))
            );
            $total = db()->count($rs);
        }

        if ($total != 1) {
            return false;
        }

        return db()->getRow($rs);
    }

    public function checkSession()
    {
        return $this->isLoggedin();
    }

    private function verifyBearerToken() {
        // エクスポートは専用のヘッダー X-Evo-Export-Token で送る（Authorization は Basic 認証に使うため）。
        // 無ければ、これまでどおり Authorization: Bearer を見る。本体のエクスポートはもう送らないが、saveBearerToken() は public で、
        // 外部のツールが発行して Bearer で取りに来ている場合があるので残す（Basic 認証の場所では Authorization が使えない点に注意）
        $token = trim((string)serverv('HTTP_X_EVO_EXPORT_TOKEN'));
        if ($token === '') {
            $auth = $this->getAuthorizationHeader();
            if ($auth === '' || !preg_match('/Bearer\s+(.+)/', $auth, $matches)) {
                return false;
            }
            $token = $matches[1];
        }

        $rs = db()->select(
            'setting_value',
            '[+prefix+]system_settings',
            where('setting_name', '=', 'bearer_token')
        );
        $hashedBearerToken = db()->getValue($rs);
        if (!$hashedBearerToken) {
            return false;
        }

        $rs = db()->select(
            'setting_value',
            '[+prefix+]system_settings',
            where('setting_name', '=', 'bearer_token_expire')
        );
        $bearerTokenExpire = db()->getValue($rs);
        if (!$bearerTokenExpire || $bearerTokenExpire < request_time()) {
            return false;
        }

        return hash_equals((string)$hashedBearerToken, hash('sha256', $token));
    }

    /**
     * リクエストの Authorization ヘッダーを返す。無ければ空文字列。
     * getallheaders() は送られたとおりの大文字小文字で返すので、名前は区別せずに探す。
     * PHP-FPM などでは Authorization が PHP に渡らず、$_SERVER にだけ入ることがある。
     */
    public function getAuthorizationHeader()
    {
        if (function_exists('getallheaders')) {
            foreach ((array)getallheaders() as $name => $value) {
                if (strcasecmp($name, 'authorization') === 0 && $value !== '') {
                    return (string)$value;
                }
            }
        }
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            $value = serverv($key);
            if ($value) {
                return (string)$value;
            }
        }
        return '';
    }

    /**
     * ベアラートークンを取り消す（期限を過去にし、ハッシュを空にする）。
     */
    public function revokeBearerToken()
    {
        db()->save(
            ['setting_name' => 'bearer_token', 'setting_value' => ''],
            '[+prefix+]system_settings',
            where('setting_name', '=', 'bearer_token')
        );
        db()->save(
            ['setting_name' => 'bearer_token_expire', 'setting_value' => request_time() - 1],
            '[+prefix+]system_settings',
            where('setting_name', '=', 'bearer_token_expire')
        );
    }

    public function saveBearerToken($token, $expire = null)
    {
        // トークンは乱数なので、遅いハッシュは要らず sha256 で保存する
        $hashedToken = hash('sha256', (string)$token);
        if (!$expire) {
            $expire = request_time() + 60 * 60 * 24 * 30; // 30 days
        }

        db()->save(
            ['setting_name' => 'bearer_token', 'setting_value' => $hashedToken],
            '[+prefix+]system_settings',
            where('setting_name', '=', 'bearer_token')
        );
        db()->save(
            ['setting_name' => 'bearer_token_expire', 'setting_value' => $expire],
            '[+prefix+]system_settings',
            where('setting_name', '=', 'bearer_token_expire')
        );
    }

    # Returns true if user has the currect permission
    function hasPermission($key = null)
    {

        if ($this->session('mgrPermissions')) {
            if (!$key) {
                return print_r(sessionv('mgrPermissions'), true);
            }
            return ($this->session('mgrPermissions.' . $key) == 1);
        }
        return false;
    }

    /**
     * 公開側で、管理画面にログイン中の利用者が文書グループの絞り込みを受けないか（#1338）。
     * 定義は ManagerAPI::bypassesDocumentGroups()。ログインしていない閲覧では ManagerAPI を読み込まない。
     * 公開側の privateweb の判定に使い、use_udperms は見ない（管理画面側は ManagerAPI::documentAccessCondition()）。
     * 外すのは開いたページだけで、一覧・埋め込みには使わない（webDocumentAccessCondition()）
     *
     * @return bool
     */
    public function managerBypassesDocumentGroups()
    {
        return (bool)$this->isLoggedIn('mgr') && manager()->bypassesDocumentGroups();
    }

    /**
     * 公開側で見せてよい文書の条件（SQL の式。条件なしは空文字）。公開側の取得の関数はすべてこれを使う。
     * Web 側で非公開でない文書と、所属するグループの文書に絞る。
     * 管理画面にログイン中の管理者にも同じ条件を使い、今開いているページを 1 件で読むときだけ外す
     * （一覧や埋め込みに非公開の文書を混ぜると、訪問者の見る画面と変わり、ページのキャッシュにも入る）
     *
     * @param string $alias site_content の別名。document_groups は dg で結合しておく。空なら結合なしで、所属は見ない
     * @param int|string $docid 1 件だけを読むときの文書の ID
     */
    public function webDocumentAccessCondition(string $alias = 'sc', $docid = 0): string
    {
        if (
            (int)$docid > 0
            && (int)$docid === (int)$this->documentIdentifier
            && $this->managerBypassesDocumentGroups()
        ) {
            return '';
        }
        if ($alias === '') {
            return 'privateweb=0';
        }
        $condition = "{$alias}.privateweb=0";
        $groups = $this->getUserDocGroups();
        if (!$groups) {
            return $condition;
        }
        return sprintf('(%s OR dg.document_group IN (%s))', $condition, implode(',', array_map('intval', $groups)));
    }

    # returns the virtual relative path to the cache folder
    # Returns current user id
    public function getLoginUserID($context = '')
    {
        if ($context && sessionv("{$context}Validated")) {
            return sessionv("{$context}InternalKey");
        }

        if ($this->isFrontend() && sessionv('webValidated')) {
            return sessionv('webInternalKey');
        }

        if ($this->isBackend() && sessionv('mgrValidated')) {
            return sessionv('mgrInternalKey', 0);
        }

        return false;
    }

    # Returns an array of document groups that current user is assigned to.
    # This function will first return the web user doc groups when running from frontend otherwise it will return manager user's docgroup
    # Set $resolveIds to true to return the document group names
    public function getUserDocGroups($resolveIds = false)
    {
        $dg = []; // add so
        $dgn = [];

        if (sessionv('webDocgroups') && sessionv('webValidated') && $this->isFrontend()) {
            $dg = sessionv('webDocgroups');
            if (sessionv('webDocgrpNames')) {
                $dgn = sessionv('webDocgrpNames'); //add so
            }
        }

        if (
            sessionv('mgrDocgroups') && sessionv('mgrValidated')
            && ($this->isBackend() || config('allow_mgr2web'))
        ) {
            $dg = array_merge($dg, sessionv('mgrDocgroups'));
            if (sessionv('mgrDocgrpNames')) {
                $dgn = array_merge($dgn, sessionv('mgrDocgrpNames'));
            }
        }

        if (!$resolveIds) {
            return $dg;
        }

        if (!$dg || $dgn) {
            return $dgn; // add so
        }

        if (!$dg || !is_array($dg)) {
            return false;
        }

        $ds = db()->select(
            'name',
            '[+prefix+]documentgroup_names',
            where_in('id', $dg)
        );

        $dgn = [];
        $i = 1;
        while ($row = db()->getRow($ds)) {
            $dgn[$i] = $row['name'];
            $i++;
        }
        // cache docgroup names to session
        if ($this->isFrontend()) {
            $_SESSION['webDocgrpNames'] = $dgn;
        } else {
            $_SESSION['mgrDocgrpNames'] = $dgn;
        }
        return $dgn;
    }

    public function getDocGroups()
    {
        return $this->getUserDocGroups();
    }

    public function changePassword($o, $n)
    {
        return $this->changeWebUserPassword($o, $n);
    }

    # Change current web user's password - returns true if successful, oterhwise return error message
    function changeWebUserPassword($oldPwd, $newPwd)
    {
        if (sessionv('webValidated') != 1) {
            return false;
        }

        $uid = evo()->getLoginUserID();
        $ds = db()->select('id,username,password', '[+prefix+]web_users', "`id`='{$uid}'");
        $total = db()->count($ds);
        if ($total != 1) {
            return false;
        }

        $row = db()->getRow($ds);
        if ($row['password'] == md5($oldPwd)) {
            if (strlen($newPwd) < 6) {
                return 'Password is too short!';
            }
            if ($newPwd == '') {
                return "You didn't specify a password for this user!";
            }

            $f = [];
            $f['password'] = md5($newPwd);
            $f['cachepwd'] = '';
            $f = db()->escape($f);
            db()->update($f, '[+prefix+]web_users', "id='{$uid}'");
            // 外すのは失敗回数による一時ロックだけ。管理者が付けたブロックには触らない
            $attributes = db()->getRow(
                db()->select(
                    'blockeduntil, failedlogincount',
                    '[+prefix+]web_user_attributes',
                    sprintf("internalKey='%d'", $uid)
                )
            );
            if (isTemporaryLoginLock($attributes)) {
                db()->update(
                    ['failedlogincount' => 0, 'blockeduntil' => 0],
                    '[+prefix+]web_user_attributes',
                    sprintf("internalKey='%d'", $uid)
                );
            }
            // invoke OnWebChangePassword event
            $tmp = [
                'userid' => $row['id'],
                'username' => $row['username'],
                'userpassword' => $newPwd
            ];
            evo()->invokeEvent('OnWebChangePassword', $tmp);
            return true;
        }

        return 'Incorrect password.';
    }

    // 文書グループの絞り込みの判定の正は ManagerAPI（bypassesDocumentGroups()・canAccessDocument()。#1338）
    function checkPermissions($docid = false, $duplicateDoc = false)
    {
        // 配列など文字列・数値でない値（id[]=1 を渡したときなど）は、権限があるとみなさない
        if (is_array($docid) || is_object($docid)) {
            return false;
        }
        if (is_string($docid) && strpos($docid, ',') !== false) {
            $docid = substr($docid, 0, strpos($docid, ','));
        }

        $allowroot = evo()->config('udperms_allowroot');

        if (manager()->bypassesDocumentGroups()) {
            return true;
        }

        if ($docid == 0 && $allowroot == 1) {
            return true;
        }

        if (!evo()->config('use_udperms')) {
            return true;
        }

        if ($docid === false) {
            return false;
        }
        // 呼び出し元がリクエスト値をそのまま渡すことがあるため、SQL へ入れる前に整数へ揃える
        $docid = (int) $docid;

        $rs = db()->select('parent', '[+prefix+]site_content', "id='{$docid}'");
        $parent = db()->getValue($rs);
        if ($duplicateDoc == true && $parent == 0 && !manager()->canPlaceAtRoot()) {
            return false; // ルートに置けないときは、ルートの文書の複製も止める
        }

        return manager()->canAccessDocument($docid);
    }

    # returns true if the current web user is a member the specified groups
    function isMemberOfWebGroup($groupNames = [])
    {
        if (!is_array($groupNames)) {
            return false;
        }

        // check cache
        $grpNames = sessionv('webUserGroupNames', false);
        if (!is_array($grpNames)) {
            $uid = evo()->getLoginUserID();
            $from = '[+prefix+]webgroup_names wgn' .
                " INNER JOIN [+prefix+]web_groups wg ON wg.webgroup=wgn.id AND wg.webuser='{$uid}'";
            $rs = db()->select('wgn.name', $from);
            $grpNames = db()->getColumn('name', $rs);

            // save to cache
            $_SESSION['webUserGroupNames'] = $grpNames;
        }
        foreach ($groupNames as $k => $v) {
            if (in_array(trim($v), $grpNames, true)) {
                return true;
            }
        }
        return false;
    }

    # Returns a record for the web user
    function getWebUserInfo($uid)
    {
        // 属性の表にも列 id がある。ユーザーの ID は web_users.id なので、後ろに書いて読む
        $field = 'wua.*, wu.id, wu.username, wu.password';
        $from = '[+prefix+]web_users wu INNER JOIN [+prefix+]web_user_attributes wua ON wua.internalkey=wu.id';
        $rs = db()->select($field, $from, 'wu.id=' . (int)$uid);
        $limit = db()->count($rs);
        if ($limit == 1) {
            $row = db()->getRow($rs);
            if (!$row['usertype']) {
                $row['usertype'] = 'web';
            }
            return $row;
        }
        return false;
    }

    # Returns a record for the manager user
    function getUserInfo($uid)
    {
        $rs = db()->select(
            // 属性の表にも列 id がある。ユーザーの ID は manager_users.id なので、後ろに書いて読む
            'attrib.*, user.id, user.username, user.password',
            [
                '[+prefix+]manager_users user',
                'INNER JOIN [+prefix+]user_attributes attrib ON attrib.internalKey=user.id'
            ],
            'user.id=' . (int)$uid
        );
        if (db()->count($rs) == 1) {
            $row = db()->getRow($rs);
            if (!isset($row['usertype'])) {
                $row['usertype'] = 'manager';
            }
            if (!isset($row['failedlogins'])) {
                $row['failedlogins'] = 0;
            }
            return $row;
        }
        return false;
    }

    # Returns current user name
    function getLoginUserName($context = '')
    {
        if ($context && evo()->session($context . 'Validated')) {
            return evo()->session($context . 'Shortname');
        }

        if (evo()->isFrontend() && evo()->session('webValidated')) {
            return evo()->session('webShortname');
        }

        if (evo()->isBackend() && evo()->session('mgrValidated')) {
            return evo()->session('mgrShortname');
        }

        return false;
    }

    # Returns current login user type - web or manager
    function getLoginUserType()
    {
        if (evo()->isFrontend() && evo()->session('webValidated')) {
            return 'web';
        }

        if (evo()->isBackend() && evo()->session('mgrValidated')) {
            return 'manager';
        }

        return '';
    }

    function genTokenString($seed = '')
    {
        static $tokenString = null;
        if ($tokenString) {
            return $tokenString;
        }
        if (!$seed) {
            $seed = md5(mt_rand());
        }
        $_ = str_split($seed, 5);
        $p = [];
        foreach ($_ as $v) {
            $p[] = base_convert($v, 16, 36);
        }
        $tokenString = substr(
            implode('', $p),
            0,
            12
        );
        return $tokenString;
    }
}

<?php

trait DocumentParserSubParserTrait
{

    function clearCache($params = [])
    {
        global $modx;

        if (!is_array($params) && preg_match('@^[1-9][0-9]*$@', $params)) {
            $docid = $params;
            if ($modx->config('cache_type') == 2) {
                $url = evo()->config('base_url') . $modx->makeUrl($docid, '', '', 'root_rel');
                $filename = hash('crc32b', $url);
            } else {
                $filename = "docid_{$docid}";
            }

            require_once MODX_CORE_PATH . 'filesystem.class.inc.php';
            $_ = ['pages', 'pc', 'smartphone', 'tablet', 'mobile'];
            $failedPaths = [];
            foreach ($_ as $uaType) {
                $page_cache_path = MODX_CACHE_PATH . "{$uaType}/{$filename}.pageCache.php";
                if (!Filesystem::unlinkIfExists($page_cache_path)) {
                    $failedPaths[] = $page_cache_path;
                }
            }
            // 消せなかったときは、消去を止めずに 1 件だけログに残す
            if ($failedPaths) {
                $this->logEvent(0, 2, 'Some cache files could not be deleted.', 'Cache clear', [
                    'count' => count($failedPaths),
                    'paths' => $failedPaths,
                ]);
            }
        }

        if (opendir(MODX_CACHE_PATH) === false) {
            return false;
        }

        if (is_string($params) && $params === 'full') {
            $params = [];
            $params['showReport'] = false;
            $params['target'] = 'pagecache,sitecache';
        }

        $showReport = !empty($params['showReport']) ? $params['showReport'] : false;
        $target = !empty($params['target']) ? $params['target'] : 'pagecache,sitecache';

        include_once MODX_CORE_PATH . 'cache_sync.class.php';
        $sync = new synccache();
        $sync->setCachepath(MODX_CACHE_PATH);
        $sync->setReport($showReport);
        $sync->setTarget($target);
        if (!empty($params['reflectDueSchedules'])) {
            $sync->reflectDueSchedules();
        }
        $sync->emptyCache(); // first empty the cache

        return true;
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

    function setCacheRefreshTime($unixtime = 0)
    {
        if ($unixtime == 0) {
            return;
        }
        if (!db()->isConnected() || !db()->tableExists('[+prefix+]system_settings')) {
            return;
        }
        include_once MODX_CORE_PATH . 'cache_sync.class.php';
        $cache = new synccache();
        $cache->setCacheRefreshTime($unixtime);
        $cache->publishBasicConfig();
    }

    function setOption($key, $value = '')
    {
        global $modx;

        $modx->config[$key] = $value;
    }

    function getOption($key, $default = null, $options = null, $skipEmpty = false)
    {
        global $modx;

        $option = $default;

        if (strpos($key, ',') !== false) {
            $key = explode(',', $key);
        }
        if (is_array($key)) {
            if (!is_array($option)) {
                $default = $option;
                $option = [];
            }
            foreach ($key as $k) {
                $k = trim($k);
                $option[$k] = $this->getOption($k, $default, $options);
            }
            return $option;
        }

        if (is_string($key) && $key) {
            if (is_array($options) && array_key_exists($key,
                    $options) && (!$skipEmpty || ($skipEmpty && $options[$key] !== ''))) {
                return $options[$key];
            }
            if (is_array($modx->config) && array_key_exists($key,
                    $modx->config) && (!$skipEmpty || ($skipEmpty && $modx->config[$key] !== ''))) {
                return $modx->config[$key];
            }
        }
        return $option;
    }

    function regOption($key, $value = '')
    {
        global $modx;

        $modx->config[$key] = $value;
        $f['setting_name'] = $key;
        $f['setting_value'] = db()->escape($value);
        $key = db()->escape($key);
        $rs = db()->select('*', '[+prefix+]system_settings', "setting_name='{$key}'");

        if (db()->count($rs) == 0) {
            db()->insert($f, '[+prefix+]system_settings');
            $diff = $modx->db->getAffectedRows();
            if (!$diff) {
                $modx->messageQuit('Error while inserting new option into database.', $modx->db->lastQuery);
                exit();
            }
        } else {
            db()->update($f, '[+prefix+]system_settings', "setting_name='{$key}'");
        }

        $modx->getSettings();
    }
}

if (!class_exists('SubParser')) {
    /**
     * @deprecated Use DocumentParser methods directly.
     */
    class SubParser
    {
        use DocumentParserSubParserTrait;
    }
}

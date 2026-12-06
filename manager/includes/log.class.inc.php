<?php

class logHandler
{
    // manager_log の列の長さ（文字数。install/sql/create_tables.sql の定義と同じ）。
    // 厳格な SQL モードでは長すぎる値の INSERT が SQL のエラー（500）になるので、書く前に切り詰める
    const USERNAME_MAX = 255;
    const ITEMID_MAX = 10;
    const ITEMNAME_MAX = 255;
    const MESSAGE_MAX = 255;

    // Single variable for a log entry
    public $entry = [];

    public function __construct()
    {
    }

    function logError($msg)
    {
        include_once MODX_CORE_PATH . 'error.class.inc.php';
        $e = new errorHandler;
        alert()->setError(9, "Logging error: " . $msg);
        alert()->dumpError();
    }

    public function initAndWriteLog(
        $msg = '',
        $internalKey = '',
        $username = '',
        $action = '',
        $itemid = '',
        $itemname = ''
    )
    {
        $this->setEntry($msg, $internalKey, $username, $itemname);
        // action・itemid が渡されたらそれを使う。空なら今のリクエストの a・id
        $this->writeToLog(
            $action !== '' ? $action : request_intvar('a'),
            $itemid !== '' ? $itemid : request_textvar('id', 'x')
        );
    }

    public function writeToLog($action_id = 0, $item_id = 'x')
    {
        global $modx;

        if ($this->entry['internalKey'] == '') {
            $this->logError('internalKey not set.');
            return;
        }
        if ($this->entry['msg'] == '') {
            include_once(MODX_CORE_PATH . 'actionlist.inc.php');
            $this->entry['msg'] = getAction($action_id, $this->entry['itemid']??'');
            if ($this->entry['msg'] == '') {
                $this->logError("couldn't find message to write to log.");
                return;
            }
        }

        $insert_id = db()->insert(
            db()->escape([
                'timestamp' => time(),
                'internalKey' => $this->entry['internalKey'],
                'username' => $this->fitColumn($this->entry['username'], self::USERNAME_MAX),
                'action' => (int)$action_id,
                'itemid' => $this->fitColumn($item_id, self::ITEMID_MAX),
                'itemname' => $this->fitColumn($this->entry['itemName'], self::ITEMNAME_MAX),
                'message' => $this->fitColumn($this->entry['msg'], self::MESSAGE_MAX)
            ]),
            '[+prefix+]manager_log'
        );
        if (!$insert_id) {
            $this->logError("Couldn't save log to table! " . db()->getLastError());
            return;
        }

        if (($insert_id % (int)$modx->conf_var('manager_log_trim', 100)) !== 0) {
            return;
        }

        $modx->rotate_log(
            'manager_log',
            (int)$modx->conf_var('manager_log_limit', 2000),
            (int)$modx->conf_var('manager_log_trim', 100)
        );
    }

    /**
     * 列の長さ（文字数）に収める。不正な UTF-8 は置き換え、超えるときは末尾を省いて … を付ける。
     * db()->escape() に渡す前の生の値で行う（エスケープしたあとで切ると、バックスラッシュの途中で切れる）
     */
    private function fitColumn($value, $max)
    {
        $value = mb_scrub((string)$value, 'UTF-8');
        if (mb_strlen($value, 'UTF-8') <= $max) {
            return $value;
        }
        return mb_substr($value, 0, $max - 1, 'UTF-8') . '…';
    }

    private function setEntry($msg = '', $internalKey = '', $username = '', $itemname = '')
    {
        global $modx;

        $this->entry['msg'] = $msg;    // writes testmessage to the object

        // User Credentials
        if ($internalKey != '') {
            $this->entry['internalKey'] = $internalKey;
        } else {
            $this->entry['internalKey'] = evo()->getLoginUserID();
        }
        if ($username != '') {
            $this->entry['username'] = $username;
        } else {
            $this->entry['username'] = evo()->getLoginUserName();
        }

        if ($itemname != '') {
            $this->entry['itemName'] = $itemname;
        } else {
            $this->entry['itemName'] = sessionv('itemname', '-');
        }    // writes the id to the object
    }
}

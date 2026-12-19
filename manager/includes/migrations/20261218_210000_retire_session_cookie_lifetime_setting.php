<?php

/**
 * 使われていない設定 session.cookie.lifetime の行を消す。
 * セッションに値を書くだけで、読む処理がなかった。行が無ければ何もしない。
 */
return static function (EvoMigrationHelper $m) {
    if (!$m->hasSetting('session.cookie.lifetime')) {
        return;
    }
    $m->log('Removing retired setting session.cookie.lifetime', ['value' => (string)$m->setting('session.cookie.lifetime')]);
    $m->deleteSetting('session.cookie.lifetime');
};

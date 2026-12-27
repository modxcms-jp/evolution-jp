<?php

/**
 * 管理操作ログの表に、操作と時刻の索引を足す。ダッシュボードが、期間の中のリソースの保存を数えるのに使う
 */
return static function (EvoMigrationHelper $m) {
    if ($m->addIndex('manager_log', 'action_time', ['action', 'timestamp'])) {
        $m->log('Added the index', ['table' => 'manager_log', 'index' => 'action_time']);
    }
};

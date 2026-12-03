<?php

/**
 * 改名した CLI のコマンド db:backup（manager/includes/cli/commands/db-backup.php）を消す。後継は db:snapshot。
 * 上書きで更新したサイトに残ると db:backup が動き続け、cron などで呼んでいても改名に気づけない。
 * 消すと db:backup は「Unknown command」で終了コード 1 になる。
 *
 * 消すのは、過去の版が配布していたファイル（EvoRetiredFiles の一覧）だけ。2 回目は、消すものが無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    $m->removeRetiredFiles('cli_db_backup');
};

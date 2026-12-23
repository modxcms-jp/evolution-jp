<?php

/**
 * パーサーの古いトレイト（manager/includes/traits/document.parser.subparser.trait.php）を消す（#2059）。
 * 中のメソッドは責務ごとのトレイトへ移り、新しい版は読まない。上書きで更新したサイトには、古い版の中身のまま残る。
 *
 * 消すのは EvoRetiredFiles の一覧のファイルだけ。2 回目は、消すものが無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    $m->removeRetiredFiles('parser_subparser_trait_2059');
};

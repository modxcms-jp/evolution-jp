<?php

/**
 * 完全に削除した文書の下書きの行（site_revision の element='resource' で、elmid が site_content に無いもの）を消す。
 * #1816 より前の完全な削除は下書きの行を消さなかったので、古いサイトに残っている。
 * 予約の下書きなら、時刻が来たときに存在しない ID へ TV の行を足し、ID を使い回す設定では次に作った文書に付く。
 * 今の完全な削除（DocAPI::purge()）は下書きの行も消すので、新しくはできない。2 回目は消すものが無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    if (!$m->tableExists('site_revision')) {
        return;
    }
    $revision = $m->table('site_revision');
    $content = $m->table('site_content');
    $orphans = $m->rows(
        "SELECT COUNT(*) AS n FROM {$revision} r LEFT JOIN {$content} c ON c.id = r.elmid"
        . " WHERE r.element = 'resource' AND c.id IS NULL"
    );
    $count = (int)($orphans[0]['n'] ?? 0);
    if ($count === 0) {
        return;
    }
    $m->exec(
        "DELETE r FROM {$revision} r LEFT JOIN {$content} c ON c.id = r.elmid"
        . " WHERE r.element = 'resource' AND c.id IS NULL"
    );
    $m->log('Removed drafts of documents that no longer exist', ['table' => 'site_revision', 'rows' => $count]);
};

<?php

/**
 * 文書の非公開の印（site_content の privatemgr・privateweb）を、今の結びつきから全件で求め直す。
 *
 * 以前の文書グループの削除（1.2 系から 1.3.0J まで）は、結びつきの行を消しても印を求め直さなかった。
 * そのため、消したグループだけで非公開だった文書が、印だけ残って非公開のままになっている（公開側で誰にも見えず、
 * 管理画面でも管理者のほかは開けない）ことがある。#1834
 *
 * 求め方は ManagerAPI の setMgrDocsAsPrivate()・setWebDocsAsPrivate()（文書グループの削除・保存と同じ 1 か所）。
 * 印は結びつきから求める値なので、何度流しても同じ結果になる（トランザクションに頼らず、MyISAM でも流し直せる）。
 * 正しいサイトでは値は変わらない。印の付いた文書の数が変われば、側ごとの前後の数をシステムログに残す。
 *
 * 動きが変わる点: 過去に消したグループのせいで非公開扱いだった文書は、公開側で見えるように・管理画面で開けるようになる
 * （assets/docs/deprecations.md）。
 * ページキャッシュは、ランナーが消さない決まりなので、呼び出し側（インストーラ・php evo migrate）が消す。
 */
return static function (EvoMigrationHelper $m) {
    foreach (['site_content', 'document_groups', 'membergroup_access', 'webgroup_access'] as $table) {
        if (!$m->tableExists($table)) {
            return;
        }
    }

    $content = $m->table('site_content');
    $count = static function () use ($m, $content) {
        $rows = $m->rows(sprintf('SELECT SUM(privatemgr) AS mgr, SUM(privateweb) AS web FROM %s', $content));
        return ['privatemgr' => (int)($rows[0]['mgr'] ?? 0), 'privateweb' => (int)($rows[0]['web'] ?? 0)];
    };

    $before = $count();
    manager()->setWebDocsAsPrivate();
    manager()->setMgrDocsAsPrivate();
    $after = $count();

    if ($before !== $after) {
        $m->log('Recalculated document private flags', ['before' => $before, 'after' => $after]);
    }
};

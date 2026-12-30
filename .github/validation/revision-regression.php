<?php

// 変更履歴（EvoDocumentRevision・EvoRevisionStore）の記録の回帰テスト。smoke-revisions.js から呼ばれる。これだけを流すとき:
//   docker exec -w /var/www/html <名前>-app php .github/validation/revision-regression.php
// サイトの直下をカレントディレクトリにして動かす（smoke-revisions.js は、このファイルをサイトの外へ写して呼ぶ）。
// 検証環境のサイトの DB に、ID 99979・99980 の文書・TV・下書きと、書き込みを失敗させるトリガーを作り、終わったら消す。結果は 1 行に 1 件（PASS / FAIL）。
// 失敗が 1 件でもあれば終了コード 1 を返す
if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

define('EVO_CLI', true);
define('MODX_API_MODE', true);
require getcwd() . '/manager/includes/cli/bootstrap.php';
require_once MODX_CORE_PATH . 'draft_adoption.class.inc.php';
evo()->loadExtension('DocAPI');

const REV_ID = 99979;
const REV_OTHER = 99980;

$failed = 0;
$check = function (string $name, $actual, $expected) use (&$failed) {
    $ok = $actual === $expected;
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok ? '' : ' -- ' . json_encode($actual, JSON_UNESCAPED_UNICODE)) . "\n";
};
$clean = function () {
    db()->query('DROP TRIGGER IF EXISTS revision_regression_reject', false);
    foreach ([REV_ID, REV_OTHER] as $id) {
        EvoRevisionStore::deleteAll('document', $id);
        EvoDraftStore::delete($id);
        db()->table('site_tmplvar_contentvalues')->where('contentid', $id)->delete();
        db()->table('site_tmplvar_templates')->where('tmplvarid', $id)->delete();
        db()->table('site_tmplvars')->where('id', $id)->delete();
        db()->table('site_content')->where('id', $id)->delete();
    }
};
$create = function () use ($clean) {
    $clean();
    foreach ([REV_ID, REV_OTHER] as $id) {
        db()->run("INSERT INTO [+prefix+]site_content (id, pagetitle, content, template, published, editedby) VALUES (?, 'before', 'body', ?, 1, 7)", [$id, REV_ID]);
        db()->run("INSERT INTO [+prefix+]site_tmplvars (id, name, type, default_text) VALUES (?, ?, 'text', 'default')", [$id, "revision_regression_{$id}"]);
    }
    db()->run('INSERT INTO [+prefix+]site_tmplvar_templates (tmplvarid, templateid) VALUES (?, ?)', [REV_ID, REV_ID]);
};
$set = function (array $row, int $id = REV_ID) {
    db()->table('site_content')->where('id', $id)->update($row);
};
$edit = function (array $row, int $userId = 3, int $id = REV_ID) use ($set) {
    $before = EvoDocumentRevision::before($id);
    $set($row, $id);
    return [$before, EvoDocumentRevision::after($id, 'edit', $userId)];
};
// 古い順の「きっかけ:変更者:題名」
$history = function (int $id = REV_ID) {
    $list = [];
    foreach (array_reverse(EvoRevisionStore::all('document', $id)) as $row) {
        $content = EvoRevisionStore::decode(EvoRevisionStore::find((int)$row['id'])['content']);
        $list[] = "{$row['source']}:{$row['createdby']}:{$content['fields']['pagetitle']}";
    }
    return $list;
};
$tmplvars = function () {
    return EvoRevisionStore::decode(EvoRevisionStore::latest('document', REV_ID)['content'])['tmplvars'];
};
$keep = evo()->config['revision_keep'] ?? null;

try {
    evo()->config['revision_keep'] = '20';
    $create();
    $edit(['pagetitle' => 'one']);
    $check('前からある文書を編集すると、前の内容（変更者は不明）と新しい内容が残る', $history(), ['initial:0:before', 'edit:3:one']);
    $edit(['pagetitle' => 'one']);
    $edit(['published' => 0, 'menuindex' => 9, 'editedby' => 5]);
    $check('中身が変わらない保存・公開の切り替え・並べ替えでは増えない', count($history()), 2);
    $set(['pagetitle' => 'direct', 'editedby' => 5]);
    $edit(['pagetitle' => 'two']);
    $check('履歴を通らない変更は、次の保存の前に external（変更者は不明）で残る', array_slice($history(), 2), ['external:0:direct', 'edit:3:two']);

    $check('既定値のままの TV は null で残り、割り当ての無い TV は残らない', $tmplvars(), [REV_ID => null]);
    evo()->doc->saveTmplvars(REV_ID, [REV_ID => 'value']);
    EvoDocumentRevision::after(REV_ID, 'edit', 3);
    $check('TV だけの変更も残る', [$tmplvars(), count($history())], [[REV_ID => 'value'], 5]);
    db()->run('INSERT INTO [+prefix+]site_tmplvar_templates (tmplvarid, templateid) VALUES (?, ?)', [REV_OTHER, REV_ID]);
    EvoDocumentRevision::before(REV_ID);
    $check('あとから割り当てた TV は、次の保存の前の記録から入る', $tmplvars(), [REV_ID => 'value', REV_OTHER => null]);

    $create();
    $text = "絵文字😀 '引用\" \\ </script> [[Snippet]] [*pagetitle*]\r\n改行";
    $edit(['content' => $text]);
    $edit(['content' => $text]);
    $check('引用符・改行・タグ・絵文字がそのまま残り、同じ内容なら増えない', [
        EvoRevisionStore::decode(EvoRevisionStore::latest('document', REV_ID)['content'])['fields']['content'],
        count($history()),
    ], [db()->table('site_content')->where('id', REV_ID)->value('content'), 2]);

    // 名前の変更・下書きの採用
    $create();
    evo()->doc->rename(REV_ID, 'pagetitle', 'renamed');
    $check('名前の変更で残る', array_slice($history(), 1), ['rename:' . (int)evo()->getLoginUserID() . ':renamed']);
    EvoDraftStore::save(REV_ID, ['pagetitle' => 'adopted', 'tv' . REV_ID => 'draft tv']);
    EvoDraftAdoption::adoptNow(REV_ID);
    $check('下書きの今すぐの採用で、TV も含めて 1 件残る', [array_slice($history(), 2), $tmplvars()], [['draft:' . (int)evo()->getLoginUserID() . ':adopted'], [REV_ID => 'draft tv']]);
    EvoDraftStore::save(REV_ID, ['pagetitle' => 'reserved']);
    db()->table('site_drafts')->where('docid', REV_ID)->update(['editedby' => 8]);
    EvoDraftAdoption::schedule(REV_ID, 1000);
    EvoDraftAdoption::adoptDue(2000);
    $check('予約の採用で残り、変更者は下書きを最後に保存した人になる', array_slice($history(), 3), ['scheduled:8:reserved']);

    // 件数
    $create();
    $edit(['pagetitle' => 'other'], 3, REV_OTHER);
    evo()->config['revision_keep'] = '3';
    for ($i = 1; $i <= 6; $i++) {
        $edit(['pagetitle' => "t{$i}"]);
    }
    $check('設定が 3 なら、今の内容と過去の 3 件が残る。ほかの文書は減らない', [$history(), count($history(REV_OTHER))], [['edit:3:t3', 'edit:3:t4', 'edit:3:t5', 'edit:3:t6'], 2]);
    evo()->config['revision_keep'] = '1';
    $edit(['pagetitle' => 't7']);
    $check('設定が 1 でも、直前の内容が残る', $history(), ['edit:3:t6', 'edit:3:t7']);
    evo()->config['revision_keep'] = '0';
    $edit(['pagetitle' => 't8']);
    $check('設定が 0 なら増えず、残っている記録は消えない', $history(), ['edit:3:t6', 'edit:3:t7']);
    EvoDocumentRevision::after(REV_ID, 'create', 3);
    $check('設定が 0 でも、新規作成のときは、同じ ID の古い記録を消す', $history(), []);
    evo()->config['revision_keep'] = '20';
    $edit(['pagetitle' => 'old']);
    EvoDocumentRevision::after(REV_ID, 'create', 3);
    $check('新規作成のときは、同じ ID の古い記録を消して 1 件目を残す', $history(), ['create:3:old']);

    // 完全な削除
    $set(['deleted' => 1]);
    evo()->doc->purge([REV_ID, REV_OTHER]);
    $check('完全に削除すると、その文書の履歴だけが消える', [$history(), count($history(REV_OTHER))], [[], 2]);

    // 復元。$restore は、戻す項目を省くと戻せるすべて。返り値は理由のコード
    $value = function (string $column) {
        return db()->table('site_content')->where('id', REV_ID)->value($column);
    };
    $tv = function (int $id = REV_ID) {
        return db()->table('site_tmplvar_contentvalues')->where('contentid', REV_ID)->where('tmplvarid', $id)->first(['value'])['value'] ?? null;
    };
    $revision = function (int $index) {
        return (int)array_reverse(EvoRevisionStore::all('document', REV_ID))[$index]['id'];
    };
    $keys = function (int $id) {
        return EvoDocumentRevision::restorableKeys(REV_ID, EvoRevisionStore::decode(EvoRevisionStore::find($id)['content']), EvoDocumentContent::read(REV_ID));
    };
    $restore = function (int $id, ?array $fields = null, ?string $hash = null) use ($keys) {
        return EvoDocumentRevision::restore($id, $fields ?? $keys($id), $hash ?? EvoDocumentRevision::hash(EvoDocumentContent::read(REV_ID)), 5)['code'] ?? '';
    };
    $prepare = function () use ($create, $set) {
        $create();
        evo()->config['revision_keep'] = 20;
        EvoDocumentRevision::before(REV_ID);
        db()->run('INSERT INTO [+prefix+]site_tmplvar_contentvalues (tmplvarid, contentid, value) VALUES (?, ?, ?)', [REV_ID, REV_ID, 'new tv']);
        $set(['pagetitle' => 'after', 'content' => 'new body', 'alias' => 'after-alias', 'published' => 0]);
        EvoDocumentRevision::after(REV_ID, 'edit', 3);
    };
    $prepare();
    $result = $restore($revision(0), ['pagetitle']);
    $check('題名だけを選ぶと、題名だけが戻る', [$result, $value('pagetitle'), $value('content'), $tv()], ['', 'before', 'new body', 'new tv']);
    $result = $restore($revision(0));
    $check('すべてを戻すと、既定値だった TV は行が無くなり、エイリアスと公開の状態は変わらない', [$result, $value('content'), $tv(), $value('alias'), (int)$value('published')], ['', 'body', null, 'after-alias', 0]);
    $latest = EvoRevisionStore::latest('document', REV_ID);
    $check('復元は restore として残り、元の記録を指す', [$latest['source'], (int)$latest['createdby'], (int)$latest['restored_from']], ['restore', 5, $revision(0)]);
    $result = $restore($revision(1));
    $check('復元の前の記録を選んで、もう一度戻せる', [$result, $value('pagetitle'), $value('content'), $tv()], ['', 'after', 'new body', 'new tv']);

    $prepare();
    db()->run('INSERT INTO [+prefix+]site_tmplvar_templates (tmplvarid, templateid) VALUES (?, ?)', [REV_OTHER, REV_ID]);
    db()->run('INSERT INTO [+prefix+]site_tmplvar_contentvalues (tmplvarid, contentid, value) VALUES (?, ?, ?)', [REV_OTHER, REV_ID, 'assigned later']);
    $result = $restore($revision(0));
    $check('記録したあとに割り当てた TV の値は、復元しても変わらない', [$result, $tv(REV_OTHER), $tv()], ['', 'assigned later', null]);
    $check('戻せない項目と、空の選択は断る', [$restore($revision(1), ['template']), $restore($revision(1), ['tv' . REV_OTHER]), $restore($revision(1), [])], ['invalid_fields', 'invalid_fields', 'invalid_fields']);

    $prepare();
    $edit(['content' => '<p>html body</p>', 'pagetitle' => 'page']);
    $edit(['type' => 'reference', 'content' => 'https://example.com/', 'pagetitle' => 'link']);
    $result = [$restore($revision(2)), $restore($revision(2), ['content'])];
    $check('ウェブリンクに変えたあとは、HTML の本文を戻さない', [$result, $value('pagetitle'), $value('content')], [['', 'invalid_fields'], 'page', 'https://example.com/']);

    // テンプレートを変えたあと。両方のテンプレートにある TV だけが戻る
    $prepare();
    db()->run('INSERT INTO [+prefix+]site_tmplvar_templates (tmplvarid, templateid) VALUES (?, ?)', [REV_OTHER, REV_ID]);
    db()->run('INSERT INTO [+prefix+]site_tmplvar_contentvalues (tmplvarid, contentid, value) VALUES (?, ?, ?)', [REV_OTHER, REV_ID, 'other tv']);
    EvoDocumentRevision::before(REV_ID);
    db()->run('INSERT INTO [+prefix+]site_tmplvar_templates (tmplvarid, templateid) VALUES (?, ?)', [REV_OTHER, REV_OTHER]);
    db()->run('DELETE FROM [+prefix+]site_tmplvar_contentvalues WHERE contentid=?', [REV_ID]);
    $edit(['template' => REV_OTHER, 'pagetitle' => 'moved']);
    $result = $restore($revision(2));
    $check('テンプレートを変えたあとは、両方のテンプレートにある TV だけが戻る', [$result, (int)$value('template'), $value('pagetitle'), $tv(), $tv(REV_OTHER)], ['', REV_OTHER, 'after', null, 'other tv']);

    $prepare();
    $hash = EvoDocumentRevision::hash(EvoDocumentContent::read(REV_ID));
    $set(['content' => 'changed by another user']);
    $before = $history();
    $check('画面を開いたあとに内容が変わっていたら、断って何も変えない', [$restore($revision(0), ['pagetitle'], $hash), $value('pagetitle'), $value('content'), $history() === $before], ['changed', 'after', 'changed by another user', true]);
    $result = $restore($revision(0), ['content']);
    $check('記録していない今の内容は、復元の前に残す', [$result, array_slice($history(), -2)], ['', ['external:0:after', 'restore:5:after']]);

    // イベント。プラグインが変えた値は、中身の範囲だけを使う
    $prepare();
    $events = evo()->pluginEvent;
    $cache = evo()->pluginCache;
    $code = 'global $revisionEvents; $revisionEvents[] = $modx->event->name . ":" . $mode . ":" . $id;'
        . ' if ($modx->event->name === "OnBeforeDocFormSave") { $modx->event->params["doc_vars"]["longtitle"] = "by plugin"; }';
    evo()->pluginEvent = ['OnBeforeDocFormSave' => ['revision_regression'], 'OnDocFormSave' => ['revision_regression']];
    evo()->pluginCache = ['revision_regression' => $code, 'revision_regressionProps' => ''];
    $GLOBALS['revisionEvents'] = [];
    $refused = [$restore($revision(0), ['pagetitle'], 'old hash'), $GLOBALS['revisionEvents']];
    $result = $restore($revision(0), ['pagetitle']);
    evo()->pluginEvent = $events;
    evo()->pluginCache = $cache;
    $check('断るときはイベントを出さず、復元では前後に 1 回ずつ出す', [$refused, $result, $GLOBALS['revisionEvents']], [['changed', []], '', ['OnBeforeDocFormSave:upd:' . REV_ID, 'OnDocFormSave:upd:' . REV_ID]]);

    // 途中で失敗したとき
    foreach (['site_tmplvar_contentvalues' => 'NEW.contentid', 'site_revisions' => 'NEW.target_id'] as $table => $column) {
        $prepare();
        $restore($revision(0));
        $before = $history();
        db()->query(sprintf(
            "CREATE TRIGGER revision_regression_reject BEFORE INSERT ON %s FOR EACH ROW
            BEGIN IF %s=%d THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='rejected by the test'; END IF; END",
            evo()->getFullTableName($table),
            $column,
            REV_ID
        ));
        evo()->error_reporting = 0;
        $result = $restore($revision(1));
        evo()->error_reporting = 1;
        $check("{$table} に書けないと、文書も TV も履歴も復元の前のまま", [$result, $value('pagetitle'), $value('content'), $tv(), $history() === $before], ['failed', 'before', 'body', null, true]);
    }

    // 件数の上限
    $prepare();
    evo()->config['revision_keep'] = 1;
    $first = $restore($revision(0));
    $second = $restore($revision(0));
    $check('過去 1 件の設定でも、復元して、その復元を取り消せる', [$first, $second, $value('pagetitle')], ['', '', 'after']);
    evo()->config['revision_keep'] = 0;
    $check('記録しない設定では復元できない', [$restore($revision(0)), $value('pagetitle')], ['disabled', 'after']);

    // 履歴の削除
    $check('今の内容と同じ最新の 1 件は消せない', [EvoDocumentRevision::delete(REV_ID, $revision(1)), count($history())], [0, 2]);
    $set(['content' => 'personal data removed']);
    $check('記録しない設定で、ページから消した内容は、最新の記録も含めてすべて消せる', [EvoDocumentRevision::delete(REV_ID), $history()], [2, []]);
    evo()->config['revision_keep'] = 20;
    $prepare();
    $edit(['pagetitle' => 'third']);
    $count = EvoDocumentRevision::delete(REV_ID, $revision(1));
    $result = $restore($revision(0));
    $check('途中の 1 件を消しても、ほかの記録へ戻せる', [$count, $result, $value('pagetitle')], [1, '', 'before']);
    $count = EvoDocumentRevision::delete(REV_ID);
    $check('すべて消すと、今の内容の 1 件だけが残る', [$count, $history()], [2, ['restore:5:before']]);

    // 履歴を書けないとき
    foreach ([1, 0] as $reporting) {
        $create();
        db()->query(sprintf(
            "CREATE TRIGGER revision_regression_reject BEFORE INSERT ON %s FOR EACH ROW
            BEGIN IF NEW.target_id=%d THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='rejected by the test'; END IF; END",
            evo()->getFullTableName('site_revisions'),
            REV_ID
        ));
        evo()->error_reporting = $reporting;
        $result = $edit(['pagetitle' => 'saved']);
        evo()->error_reporting = 1;
        $check("履歴を書けなくても文書は書け、失敗が分かる（error_reporting={$reporting}）", [$result, db()->table('site_content')->where('id', REV_ID)->value('pagetitle')], [[false, false], 'saved']);
    }
    $check('文書が無ければ何も残さない', [$clean(), EvoDocumentRevision::before(REV_ID), $history()], [null, true, []]);
} finally {
    evo()->config['revision_keep'] = $keep;
    $clean();
    evo()->clearCache();
}
exit($failed ? 1 : 0);

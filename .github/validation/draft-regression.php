<?php

// 下書きの行（EvoDraftStore）の、採用と編集がぶつかったときの結果の回帰テスト。smoke-drafts.js から呼ばれる。これだけを流すとき:
//   docker exec -w /var/www/html <名前>-app php .github/validation/draft-regression.php
// サイトの直下をカレントディレクトリにして動かす（smoke-drafts.js は、このファイルをサイトの外へ写して呼ぶ）。
// 検証環境のサイトの DB に、ID 99989 の文書・TV・下書き・プラグインと、書き込みを失敗させるトリガーを作り、終わったら消す。結果は 1 行に 1 件（PASS / FAIL）。
// 失敗が 1 件でもあれば終了コード 1 を返す
if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

define('EVO_CLI', true);
define('MODX_API_MODE', true);
require getcwd() . '/manager/includes/cli/bootstrap.php';
require_once MODX_CORE_PATH . 'draft_adoption.class.inc.php';

const DRAFT_ID = 99989;
const DRAFT_NOW = 2000;

// 子のプロセス: 渡された時刻まで待ち、行を取れたら 1 を出す
if (($argv[1] ?? '') === 'claim') {
    db()->run('SELECT 1 AS n');
    usleep(max(0, (int)(((float)$argv[2] - microtime(true)) * 1000000)));
    echo EvoDraftStore::claimDue(DRAFT_ID, DRAFT_NOW) ? 1 : 0;
    exit;
}

$failed = 0;
$check = function (string $name, $actual, $expected) use (&$failed) {
    $ok = $actual === $expected;
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok ? '' : ' -- ' . json_encode($actual, JSON_UNESCAPED_UNICODE)) . "\n";
};
$state = function () {
    $row = EvoDraftStore::find(DRAFT_ID);
    return $row ? implode('|', [$row['status'], $row['failure_code'], $row['pub_date'], EvoDraftStore::content(DRAFT_ID)['pagetitle'] ?? '']) : null;
};
$start = function (int $pubDate = 1000) {
    EvoDraftStore::delete(DRAFT_ID);
    EvoDraftStore::save(DRAFT_ID, ['pagetitle' => 'old']);
    if ($pubDate) {
        EvoDraftStore::schedule(DRAFT_ID, $pubDate);
    }
};
$recreate = function () {
    EvoDraftStore::delete(DRAFT_ID);
    EvoDraftStore::save(DRAFT_ID, ['pagetitle' => 'old']);
};

$removeDocument = function () {
    db()->query('DROP TRIGGER IF EXISTS draft_regression_reject');
    db()->table('site_plugin_events')->where('pluginid', DRAFT_ID)->delete();
    db()->table('site_plugins')->where('id', DRAFT_ID)->delete();
    db()->table('site_tmplvar_contentvalues')->where('contentid', DRAFT_ID)->delete();
    db()->table('site_tmplvar_templates')->where('tmplvarid', DRAFT_ID)->delete();
    db()->table('site_tmplvars')->where('id', DRAFT_ID)->delete();
    db()->table('site_content')->where('id', DRAFT_ID)->delete();
};
// 文書と TV と、OnDocPublished を数えるプラグインを作る
$createDocument = function () use ($removeDocument) {
    $removeDocument();
    db()->run("INSERT INTO [+prefix+]site_content (id, pagetitle, content, template) VALUES (?, 'before', '', ?)", [DRAFT_ID, DRAFT_ID]);
    db()->run("INSERT INTO [+prefix+]site_tmplvars (id, name, type, default_text) VALUES (?, 'draft_regression', 'text', '')", [DRAFT_ID]);
    db()->run('INSERT INTO [+prefix+]site_tmplvar_templates (tmplvarid, templateid) VALUES (?, ?)', [DRAFT_ID, DRAFT_ID]);
    db()->run("INSERT INTO [+prefix+]site_plugins (id, name, plugincode, properties) VALUES (?, 'draft_regression', ?, '')", [DRAFT_ID, '$GLOBALS["published"]++;']);
    db()->run("INSERT INTO [+prefix+]site_plugin_events (pluginid, evtid) SELECT ?, id FROM [+prefix+]system_eventnames WHERE name='OnDocPublished'", [DRAFT_ID]);
    evo()->clearCache();
    // 動いているこのプロセスにも読ませる
    evo()->pluginEvent['OnDocPublished'] = ['draft_regression'];
};
// $table への、この文書の書き込みを DB で失敗させる
$rejectWrite = function (string $table) {
    db()->query(sprintf(
        "CREATE TRIGGER draft_regression_reject BEFORE %s ON %s FOR EACH ROW
        BEGIN IF NEW.%s=%d THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='rejected by the test'; END IF; END",
        $table === 'site_content' ? 'UPDATE' : 'INSERT',
        evo()->getFullTableName($table),
        $table === 'site_content' ? 'id' : 'contentid',
        DRAFT_ID
    ));
};

try {
    // エラー報告が 0 のサイトでは、SQL のエラーで処理が止まらない
    $published = 0;
    $createDocument();
    EvoDraftStore::save(DRAFT_ID, ['pagetitle' => 'new', 'tv' . DRAFT_ID => 'value']);
    $check('今すぐ採用: 書けたら下書きは消え、採用のイベントが出る', [EvoDraftAdoption::adoptNow(DRAFT_ID), $state(), $published], [[], null, 1]);
    $createDocument();
    db()->table('site_tmplvars')->where('id', DRAFT_ID)->update(['default_text' => "@@EVAL return db()->getValue('pagetitle', '[+prefix+]site_content', 'id=" . DRAFT_ID . "');"]);
    EvoDraftStore::save(DRAFT_ID, ['pagetitle' => 'new', 'tv' . DRAFT_ID => 'new']);
    EvoDraftAdoption::adoptNow(DRAFT_ID);
    $check('今すぐ採用: @@EVAL の既定値は、採用したあとの文書を読む（既定値と同じなので、TV の行は作らない）', db()->table('site_tmplvar_contentvalues')->where('contentid', DRAFT_ID)->count(), 0);
    // default_text は NULL を許す列（SQL で直接作った TV）。警告が画面に出ると、保存後の画面に移れない
    evo()->loadExtension('DocAPI');
    $errors = [];
    set_error_handler(function ($level, $message) use (&$errors) {
        $errors[] = $message;
        return true;
    });
    $value = evo()->doc->tmplvarValueForSave(['default_text' => null], 'value');
    restore_error_handler();
    $check('TV の値: 既定値が NULL でも、警告を出さずに値を保存する', [$value, $errors], ['value', []]);
    $check(
        'TV の値: 既定値と数値として等しいだけの値は保存し、同じ値は保存しない',
        [
            evo()->doc->tmplvarValueForSave(['default_text' => '1'], '1.0'),
            evo()->doc->tmplvarValueForSave(['default_text' => '1'], '1'),
            evo()->doc->tmplvarValueForSave(['default_text' => '@@EVAL return 1;'], '1'),
        ],
        ['1.0', false, false]
    );
    foreach (['site_content' => '文書', 'site_tmplvar_contentvalues' => 'TV'] as $table => $label) {
        foreach (['今すぐ採用', '予約の採用'] as $name) {
            $published = 0;
            $createDocument();
            $rejectWrite($table);
            EvoDraftStore::delete(DRAFT_ID);
            EvoDraftStore::save(DRAFT_ID, ['pagetitle' => 'old', 'tv' . DRAFT_ID => 'value']);
            evo()->error_reporting = 0;
            if ($name === '今すぐ採用') {
                $result = EvoDraftAdoption::adoptNow(DRAFT_ID)['code'] ?? '';
                $expected = ['interrupted', 'draft||0|old', 0];
            } else {
                EvoDraftStore::schedule(DRAFT_ID, 1000);
                $result = EvoDraftAdoption::adoptDue(DRAFT_NOW);
                $expected = [[], 'failed|interrupted|1000|old', 0];
            }
            evo()->error_reporting = 1;
            $check("{$name}: {$label}を書けなければ、下書きは残り、採用のイベントは出ない", [$result, $state(), $published], $expected);
        }
    }
    $removeDocument();

    // 予約の採用: 取ってから片付けるまでの間の操作
    $claimCases = [
        '何もしなければ消える' => [function () {}, null],
        '保存し直した中身は、ふつうの下書きで残る' => [function () {
            EvoDraftStore::cancelSchedule(DRAFT_ID);
            EvoDraftStore::save(DRAFT_ID, ['pagetitle' => 'new']);
        }, 'draft||1000|new'],
        '消して作り直した下書きは、同じ中身でも残る' => [$recreate, 'draft||0|old'],
        '予約し直した下書きは残る' => [function () {
            EvoDraftStore::schedule(DRAFT_ID, 3000);
        }, 'scheduled||3000|old'],
        '消した下書きは消えたまま' => [function () {
            EvoDraftStore::delete(DRAFT_ID);
        }, null],
    ];
    foreach ($claimCases as $name => [$operation, $expected]) {
        $start();
        $row = EvoDraftStore::claimDue(DRAFT_ID, DRAFT_NOW);
        $operation();
        EvoDraftStore::finishClaim($row);
        $check("予約の採用の途中: {$name}", $state(), $expected);
    }

    $start();
    EvoDraftStore::claimDue(DRAFT_ID, DRAFT_NOW);
    $check('予約の採用: 途中で止まると、理由 interrupted が残り、次は取れない', [$state(), EvoDraftStore::dueIds(DRAFT_NOW), EvoDraftStore::claimDue(DRAFT_ID, DRAFT_NOW)], ['failed|interrupted|1000|old', [], null]);
    EvoDraftStore::schedule(DRAFT_ID, 3000);
    EvoDraftStore::markFailed(DRAFT_ID, 'too_long', 'pagetitle');
    $check('予約の採用: 取ったあとに予約し直した行には、失敗の理由を書かない', $state(), 'scheduled||3000|old');
    $check('予約の採用: 時刻の来ていない予約は取れない', EvoDraftStore::claimDue(DRAFT_ID, DRAFT_NOW), null);

    // 今すぐ採用: 読んでから消すまでの間の操作
    $adoptCases = [
        '何もしなければ消える' => [function () {}, null],
        '保存し直した下書きは残る' => [function () {
            EvoDraftStore::save(DRAFT_ID, ['pagetitle' => 'new']);
        }, 'draft||0|new'],
        '予約された下書きは残る' => [function () {
            EvoDraftStore::schedule(DRAFT_ID, 3000);
        }, 'scheduled||3000|old'],
    ];
    foreach ($adoptCases as $name => [$operation, $expected]) {
        $start(0);
        $row = EvoDraftStore::find(DRAFT_ID);
        $operation();
        EvoDraftStore::deleteUnchanged($row);
        $check("今すぐ採用の途中: {$name}", $state(), $expected);
    }
    $start();
    EvoDraftStore::deleteUnchanged(EvoDraftStore::find(DRAFT_ID));
    $check('今すぐ採用: 予約中の下書きも消える', $state(), null);
    $start();
    EvoDraftStore::claimDue(DRAFT_ID, DRAFT_NOW);
    EvoDraftStore::markFailed(DRAFT_ID, 'too_long', 'pagetitle');
    EvoDraftStore::deleteUnchanged(EvoDraftStore::find(DRAFT_ID));
    $check('今すぐ採用: 失敗した下書きも消える', $state(), null);

    // CLI の書き戻し
    $start();
    $row = EvoDraftStore::find(DRAFT_ID);
    $first = EvoDraftStore::replaceContent($row, ['pagetitle' => 'cli']);
    $second = EvoDraftStore::replaceContent($row, ['pagetitle' => 'late']);
    $check('中身の入れ替え: 読んだあとに変わった行は変えず、予約は残る', [$first, $second, $state()], [true, false, 'scheduled||1000|cli']);

    // 別々の接続から同時に取る
    $winners = [];
    for ($round = 0; $round < 5; $round++) {
        $start();
        $at = sprintf('%.3F', microtime(true) + 1.5);
        $children = [];
        for ($i = 0; $i < 8; $i++) {
            $child = proc_open([PHP_BINARY, __FILE__, 'claim', $at], [1 => ['pipe', 'w']], $pipes);
            $children[] = [$child, $pipes[1]];
        }
        $claimed = 0;
        foreach ($children as [$child, $pipe]) {
            $claimed += (int)stream_get_contents($pipe);
            fclose($pipe);
            proc_close($child);
        }
        $winners[] = $claimed;
    }
    $check('予約の採用: 8 つの接続から同時に取っても、取れるのは 1 つ', $winners, [1, 1, 1, 1, 1]);
} finally {
    EvoDraftStore::delete(DRAFT_ID);
    $removeDocument();
    evo()->clearCache();
}
exit($failed ? 1 : 0);

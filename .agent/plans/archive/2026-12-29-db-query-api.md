# ExecPlan: 値を SQL と分けて渡す DB の書き方を加える

## Purpose / Big Picture

DB に値を渡すとき、エスケープの書き忘れが起きない書き方を用意する。本体・スニペット・プラグインのどこからでも使え、今の `db()` の書き方もそのまま動く。

書き方の例:

    // 今
    $rs = db()->select('id,pagetitle', '[+prefix+]site_content', [
        where('parent', '=', (int) $parent),
        and_where('alias', '=', db()->escape($alias)),
    ], 'menuindex', 20);
    while ($row = db()->getRow($rs)) { … }

    // 新しい書き方
    $rows = db()->table('site_content')
        ->where('parent', $parent)
        ->where('alias', $alias)
        ->orderBy('menuindex')
        ->limit(20)
        ->get(['id', 'pagetitle']);
    foreach ($rows as $row) { … }

2026-12-29 に、本人が次のように決めた。

1. **範囲**: 上の例のような組み立てまでにする。行をオブジェクトとして扱うところ（ORM）は含めない。先に使い慣れてから、要るかを決める
2. **作り方**: 自作する。Laravel の部品を同梱すると、配布 zip が約 2 MB 増えてほぼ倍になり、サイトが自分で入れた同じ部品ともぶつかる
3. **移し方**: この計画では、書き方を加えるところまでにする。既存のコードは移さない

## Progress

- [x] (2026-12-29) 今の `db()` の作りと使われ方の調査、ライブラリの大きさの実測
- [x] (2026-12-29) M1: 値を分けて SQL を実行する `db()->run()` と、例外
- [x] (2026-12-29) M2: 組み立ての `db()->table()`
- [x] (2026-12-29) M3: 文書と、決まりの更新

## Surprises & Discoveries

- 本体の `db()` の呼び出しは約 1,300 か所、`db()->escape()` を含む行は 271。一括の書き換えは確かめきれない量になる
- 整数の 0 を文字列の列と比べると、数字で始まらない値の全部に一致する。`where()` の値は文字列で渡すことにした
- PDO は、値が `?` より多いと、余りを黙って捨てて実行する。例外にした
- サーバー側に渡す方式では、`FLOAT`・`DOUBLE` の値だけ表し方が変わる（14 桁に丸まる）。本体のテーブルには無い型
- 1 回あたりの時間は約 1.0 ミリ秒で、今の `db()` の約 0.3 ミリ秒より長い（準備と実行の 2 往復になるため）
- `where_in()` は値を中でエスケープし、`where()` はしない。新しい書き方では、どちらも値をそのまま渡す
- 配布 zip にしたときの大きさ（依存を含む）: `illuminate/database` 8 は 2.1 MB、10 は 2.0 MB、12 は 2.3 MB。PHP 7.4 で動くのは 8 だけで、更新が終わっている

## Decision Log

- 2026-12-29 / Claude / 名前は Laravel のクエリビルダーに合わせる（`table`・`where`・`whereIn`・`orderBy`・`limit`・`get`・`first`・`value`・`insert`・`update`・`delete`）。覚え直しが少なく、将来 ORM を入れるときも書き方が変わらない
- 2026-12-29 / Claude / 失敗は例外（`EvoDbException`）にする。今の `db()` は、エラーの画面を出して処理を止める。例外なら、呼び出し側が捕まえて続けられ、捕まえなければ今と同じくシステムログに残って止まる
- 2026-12-29 / Claude / 値は、PDO のエミュレーションでなく、DB サーバーのプリペアドステートメントで渡す。SQL の文字列に値が入る場面が無くなる。今の `db()` の接続の設定は変えず、文ごとに指定する
- 2026-12-29 / Claude / 条件の無い `update()`・`delete()` は例外にする。今の `db()->delete()` は、条件が空だとテーブルを空にする。全行を対象にするときは `whereAll()` を書く
- 2026-12-29 / Claude / 列とテーブルの名前は、英数字と「_」だけを受け付け、違えば例外にする。並び順にリクエストの値を渡しても SQL にならない
- 2026-12-29 / Claude / `where('col', null)` は `IS NULL` にする。`whereIn('col', [])` は 0 件にする。今の `where_in()` は空の配列で条件が消え、全件が対象になる
- 2026-12-29 / Claude / 結合や集計は、組み立てを増やさず `db()->run()` に SQL を書く
- 2026-12-29 / Claude / エラーの記録には、SQL と値の個数だけを残す。値にはパスワードのハッシュや個人の情報が入りうる

## Outcomes & Retrospective

`db()->run()` と `db()->table()` を加えた（PR #2529）。書き方の正本は `assets/docs/database.md`。既存のコードは移していない。

## Context and Orientation

- `manager/includes/extenders/dbapi/DBAPI.php`: 今の `db()`。値はエスケープしない取り決め
- `manager/includes/extenders/dbapi/` の `EvoPdoMysqlDriver`: PDO での接続と実行。`EvoDbResult`: 結果
- `manager/includes/extenders/ex_dbapi.php`: `where()`・`where_in()` などの関数
- プリペアドステートメント: SQL の値の場所を `?` で書き、値を別に渡す方法。値が SQL の一部として解釈されない

## Plan of Work

M1 で実行の土台を作り、M2 で組み立てを載せる。どちらも足すだけで、今の `db()` のメソッドの動きは変えない。M3 で「新しく書くコードはこちらを使う」という決まりにする。M1〜M3 は 1 つの PR にまとめる。

加えるメソッド:

- `db()->run(string $sql, array $values = [])`: 値を分けて実行する。`[+prefix+]` は今と同じく置き換える。行を返す SQL は行の配列、ほかは変わった行数を返す
- `db()->table(string $name)`: 組み立てを始める。接頭辞は自動で付く
  - 条件: `where(列, 値)`・`where(列, 比べ方, 値)`・`whereIn(列, 配列)`・`whereNotIn(列, 配列)`・`whereAll()`
  - 並びと件数: `orderBy(列, 'asc' か 'desc')`・`limit(件数)`・`offset(件数)`
  - 読む: `get(列の配列)`・`first(列の配列)`・`value(列)`・`column(列)`・`count()`・`exists()`
  - 書く: `insert(配列)`（新しい id を返す）・`update(配列)`・`delete()`（変わった行数を返す）

値は、今と同じくすべて文字列で返す。大きな結果を 1 行ずつ読むときは、今の `db()->select()` を使う。

## Concrete Steps

1. M1: `EvoPdoMysqlDriver` に値つきの実行を加え、`DBAPI::run()` と `manager/includes/extenders/dbapi/DbException.php` を作る。`.github/validation/db-regression.php` に、引用符・バックスラッシュ・絵文字・`null`・整数・`LIMIT ?` の往復を足す。期待: PHP 7.4 と MySQL 5.7、標準の環境、PHP 8.6 で同じ結果
2. M2: `manager/includes/extenders/dbapi/Query.php` を作る。SQL と値を組み立てる部分は DB に触れないので、`tests/Unit/QueryTest.php` で確かめる。期待: 名前に記号を入れると例外、条件の無い `delete()` は例外
3. M3: `assets/docs/database.md` を作り、`AGENTS.md` の「DB操作のセキュリティ」を直す

どの段階でも、`node .github/validation/tag-regression.js` と `node .github/validation/smoke.js` を通す。

## Validation and Acceptance

- `' OR 1=1 -- ` のような値を渡しても、その文字列と同じ値の行だけが見つかる
- 今の `db()` を使うスニペットとプラグインが、変わらずに動く
- 配布 zip の増え方が 10 KB 以内

## Idempotence and Recovery

M1・M2 は足すだけなので、外しても今のコードは動く。DB の構造は変えない。

## Artifacts and Notes

- Issue: #2484
- ブランチ（計画書だけ。Issue に紐づけない）: docs/plan-2484-query-api
- 前の段階: #677（`db()` の中を PDO に替えた）

## Interfaces and Dependencies

- PHP の `pdo_mysql`。今と同じで、新しい依存は無い
- `db()` に `run`・`table` という名前のメソッドは今は無い

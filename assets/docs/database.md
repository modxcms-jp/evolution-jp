# DB の読み書き

新しく書くコードは、値を SQL と分けて渡す `db()->table()` と `db()->run()` を使う。値のエスケープは要らない。

以前からある `db()->select()` などもそのまま使えるが、こちらは値をエスケープしない（下の「以前からある API のエスケープ」）。

## 1 つのテーブルを読み書きする: `db()->table()`

テーブル名には接頭辞を付けない。

```php
$rows = db()->table('site_content')
    ->where('parent', $parent)
    ->where('published', 1)
    ->orderBy('menuindex')
    ->limit(20)
    ->get(['id', 'pagetitle']);
foreach ($rows as $row) {
    echo hsc($row['pagetitle']);
}

$id = db()->table('categories')->insert(['category' => $name]);
db()->table('categories')->where('id', $id)->update(['category' => $newName]);
db()->table('categories')->where('id', $id)->delete();
```

条件（重ねると AND でつながる）:

| 書き方 | 意味 |
| --- | --- |
| `where('id', 5)` | 等しい |
| `where('menuindex', '>=', 5)` | 比べ方は `=`・`!=`・`<>`・`<`・`<=`・`>`・`>=`・`like`・`not like` |
| `where('alias', '!=', 'x')` | 違う。値が NULL の行は含まない |
| `where('alias', null)`・`where('alias', '!=', null)` | `IS NULL`・`IS NOT NULL` |
| `whereIn('id', $ids)` | どれかと同じ。空の配列なら 0 件 |
| `whereNotIn('id', $ids)` | どれとも違う。値が NULL の行は含まない。空の配列なら条件を足さない |
| `whereAll()` | 全行を `update()`・`delete()` するとき。条件の無い `update()`・`delete()` は例外になる |

並びと件数は `orderBy('列', 'desc')`（重ねられる）・`limit(件数)`・`offset(飛ばす件数)`。

読む:

| メソッド | 返すもの |
| --- | --- |
| `get(['id', …])` | 行の配列。列を省くと全部の列 |
| `first(['id', …])` | 最初の行。無ければ `null` |
| `value('列')` | 最初の行の値。行が無ければ `null` |
| `column('列')` | その列の値の配列 |
| `count()`・`exists()` | 条件に合う行の数・あるか（`limit()` は使わない） |

書く: `insert()` は新しい id、`update()` は値が変わった行の数、`delete()` は消した行の数を返す。

## ほかの SQL: `db()->run()`

結合・集計・OR などは、値の場所を `?` で書いた SQL を渡す。`[+prefix+]` はテーブル名に置き換わる。

```php
$rows = db()->run(
    'SELECT c.id, c.pagetitle, u.username FROM [+prefix+]site_content AS c'
    . ' LEFT JOIN [+prefix+]manager_users AS u ON u.id = c.createdby'
    . ' WHERE c.pagetitle LIKE ? OR c.id = ? ORDER BY c.id LIMIT ?',
    ["%{$word}%", $id, 20]
);
```

`IN` は、値の数だけ `?` を並べる。値の数が `?` の数と違えば例外になる。

```php
$marks = implode(',', array_fill(0, count($ids), '?')); // $ids が空なら SQL を流さない
$rows = db()->run("SELECT id FROM [+prefix+]site_content WHERE id IN ({$marks})", $ids);
```

行を返す SQL は行の配列を、ほかは変わった行の数を返す。`?` を書けるのは値の場所だけで、列名やテーブル名には使えない。SQL の文字列に、リクエストの値を埋め込まない。

## 決まり

- 列名は半角の英数字と `_` だけを受け付け、ほかは例外にする。並び替えの列をリクエストで受け取るときも SQL は混ざらないが、読ませたくない列で並べられないように、使える列の一覧と照らす
- 1 つの問い合わせごとに `db()->table()` から書く。変数に入れて使い回すと、条件が前の問い合わせの分に重なる
- id などの数は、`get_intvar()` のような型つきヘルパーで取り出してから渡す。数の列に数字でない文字列を渡すと、MySQL は 0 と比べる（`where('parent', 'abc')` が最上位の文書に一致する）
- 読んだ値は、文字列か `null` になる。`db()->select()` と違うのは `FLOAT`・`DOUBLE` の列の表し方だけ（桁の多い値は 14 桁に丸まる。本体のテーブルにこの型の列は無い）
- `where()` と `whereIn()` の値は文字列にして渡す。MySQL は、整数の 0 と文字列の列を比べると、数字で始まらない値の全部に一致させるため。`run()` は渡した型のまま送るので、文字列の列と比べる値は `(string)` にする
- `like` の値の `%` と `_` は、任意の文字の意味になる。文字そのものを探すときは `addcslashes($word, '%_\\')` を通す
- 結果はすべてメモリーに読む（`db()->select()` も、受け取った結果の全体をメモリーに持つ）。大きな表の全行を処理するときは `foreach (db()->stream($sql) as $row)` で 1 行ずつ読む。値を分けて渡せないので、値の要らない SQL だけに使う。読み終えるか `foreach` を抜けるまで、ほかの SQL は実行できない

## 以前からある API のエスケープ

新しく書くコードは、上の `db()->table()`・`db()->run()` を使う（値が SQL と分かれるので、エスケープは要らない）。この節は、残っている以前からある API の呼び出しを読む・直すときの決まり。

`db()->select()`・`insert()`・`update()` などは、渡した値をエスケープしない。使うときは、呼び出し側で、DB 操作の直前に `db()->escape()` か `(int)` で安全化してから渡す。

- 書き込み: `db()->insert(db()->escape($data), $table)` / `db()->update(db()->escape($data), $table, $where)`
- 条件も同じ: `where('id', '=', (int) $id)` / `where('name', '=', db()->escape($name))`（ヘルパー関数の `where()`。`db()->table()` の `where()` ではない）。`$field`・`$op` にリクエストの値を渡さない
- `where_in()` / `and_where_in()` は取り決めから外れて、各値を内部でエスケープしている（実装時の揃え漏れ。外部のコードが前提にしている可能性があるので残す）。エスケープ済みの値を渡さない（二重エスケープになる）。同じ作りのヘルパーを増やさない
- 以前からある API に、値を内部で無害化する処理は足さない（二重エスケープになるため）
- 変数宣言時の個別エスケープと、`compact()` 関数は使わない

## 失敗

失敗は `EvoDbException` になる。捕まえなければ、ほかの例外と同じくシステムログに残って処理が止まる。`getCode()` は DB のエラー番号（重複は 1062）。ログには SQL と値の個数を残し、渡した値は残さない（DB が返すエラーの文に値が入ることはある）。

```php
try {
    db()->table('documentgroup_names')->insert(['name' => $name]);
} catch (EvoDbException $e) {
    if ($e->getCode() !== 1062) {
        throw $e;
    }
}
```

## 実装

`manager/includes/extenders/dbapi/` の `DBAPI.php`（`run()`・`table()`）、`Query.php`（組み立て）、`PdoMysqlDriver.php`（`execute()`）。値は、DB サーバーのプリペアドステートメントで渡す。

確かめるテストは `tests/Unit/QueryTest.php`（組み立てる SQL）と、`db()` の回帰テストの `run`・`table`（`testing.md`）。

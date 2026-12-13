# 単体テスト（PHPUnit）

グローバルの状態を持たないクラスと関数の単体テストを `tests/` に置く。DB・`$modx` を使うものはここでは確かめない（DB と HTTP の確認は別の仕組み）。

## 実行

リポジトリの直下で、Docker の公式イメージを使う（ホストの PHP に頼らない）。

```
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app composer:2 install
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit
```

`php:7.4-cli` を `php:8.5-cli` などに替えれば、ほかの版でも動かせる。

- PHPUnit は 9.6 系。9.6 は Life Support（新しい PHP に合わせる変更だけ。バグ修正は 2024-02 で終了）で、PHP 7.3 以上が対象。`composer.json` の `config.platform.php` を 7.4.33 にして lock を作る。上げる先は 12（PHP 8.3 以上）で、そのとき `@dataProvider` を `#[DataProvider]` の属性に替える。PHP 8.3 への引き上げ（#2115）の後に行う
- テストのコードも PHP 7.4 で動く書き方にする（`match`・名前付き引数・属性など PHP 8 の構文は使わない）。data provider は `public static function`
- CI は `.github/workflows/phpunit.yml`。すべての PR と main への push で、下限（7.4）と上限（8.5）の 2 本を回す
- PHP の警告・非推奨・notice は例外になり、テストが失敗する（`phpunit.xml.dist` の `convert*ToExceptions`）

## 置き場所と書き方

- `tests/bootstrap.php`: 必要なファイルだけを `require_once` する。`$modx` を作らない。読むだけで DB・`$modx` に触れるファイルは足さない
- `tests/Unit/<対象>Test.php`: クラス名は `<対象>Test`、テストは `test…` のメソッド
- `exit` する関数（`base_path()` など）をテストしない。`exit` に当たると PHPUnit が黙って止まる。`tests/ExitGuard.php` が終わりの目印を立て、目印が無いまま終わると終了コード 1 にする
- モック（DBAPI・DocumentParser など）は作らない。作り直しの予定がある部分に合わせると、後で無駄になる
- ファイルを使う処理（`EvoHtaccess` など）は、`sys_get_temp_dir()` に一時のディレクトリを作り、`tearDown()` で消す
- 過去に直した不具合の再発を防ぐテストから足す。クラスのコメントに Issue 番号を書く（何が壊れていたかが分かる）

## 配布 zip に入れない

`/tests/`・`/vendor/`・`/composer.json`・`/composer.lock`・`/phpunit.xml.dist` は `.gitattributes` の `export-ignore` で配布 zip から外す。`composer.json` は開発用の依存だけを書く。

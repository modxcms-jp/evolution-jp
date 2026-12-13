# 単体テスト（PHPUnit）

グローバルの状態を持たないクラスと関数の単体テストを `tests/` に置く。DB・`$modx` を使うものはここでは確かめない（DB と HTTP の確認は別の仕組み）。

## 実行

```
composer install
vendor/bin/phpunit
```

Docker では、`php:7.4-cli` などの公式イメージで `vendor/bin/phpunit` を動かす。`composer install` は `composer:2` のイメージで行う。

- PHPUnit は 9.6 系。PHP 7.4 以上で動くため、`composer.json` の `config.platform.php` を 7.4.33 にして lock を作る。PHP 8.3 への引き上げ後に版を上げる
- テストのコードも PHP 7.4 で動く書き方にする（`match`・名前付き引数・`str_contains()` の直接の使用などの PHP 8 の機能は使わない）
- CI は `.github/workflows/phpunit.yml`。すべての PR と main への push で、PHP 7.4・8.1・8.4 を回す

## 置き場所と書き方

- `tests/bootstrap.php`: 必要なファイルだけを `require_once` する。`$modx` を作らない。読むだけで DB・`$modx` に触れるファイルは足さない
- `tests/Unit/<対象>Test.php`: クラス名は `<対象>Test`、テストは `test…` のメソッド
- モック（DBAPI・DocumentParser など）は作らない。作り直しの予定がある部分に合わせると、後で無駄になる
- ファイルを使う処理（`EvoHtaccess` など）は、`sys_get_temp_dir()` に一時のディレクトリを作り、`tearDown()` で消す
- 過去に直した不具合の再発を防ぐテストから足す。クラスのコメントに Issue 番号を書く（何が壊れていたかが分かる）

## 配布 zip に入れない

`/tests/`・`/vendor/`・`/composer.json`・`/composer.lock`・`/phpunit.xml.dist` は `.gitattributes` の `export-ignore` で配布 zip から外す。`composer.json` は開発用の依存だけを書く。

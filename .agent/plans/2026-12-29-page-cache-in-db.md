# ExecPlan: ページのキャッシュを、URL をキーにして DB に置く

## Purpose / Big Picture

URL で表を 1 行引けば、リソース ID・オブジェクト情報・本文がそろうようにする。キャッシュにたどり着くまでの処理（エイリアスから ID を求める、ファイルの名前とフォルダーを組み立てる、先頭の行を照合する）を減らし、仕組みを短く説明できる形にする。

「保存したら全部消す」という今の考え方は変えない。

## Progress

- [x] (2026-12-29) 今の処理の調査と計測
- [ ] M0: 前後を比べる計測のスクリプトを入れ、修正前の値を記録する
- [ ] M1: 標準の方式（`cache_type=1`）のページのキャッシュを DB に移す
- [ ] M2: キャッシュがあるときに要らない問い合わせを減らす
- [ ] M3: ページの多いフォルダーで、キャッシュが無いときの表示を軽くする
- [ ] M4: 文書を直し、Issue の残りの到達条件を片付ける

## Surprises & Discoveries

- キャッシュがあるトップページの表示で、DB への問い合わせが 6 回ある（サンプルサイト）。`migrations`、`settings_version`、`site_snippets` の全件（本文を含む）、`type='reference'` のリソース、エイリアスと親子関係が 2 回。下層のページでは、`system_cache` から URL に対応する ID を引く問い合わせが加わる
- 38KB のページで、DB は書き込み約 0.4 ms、ファイルは読み取り 0.004 ms・書き込み約 0.2 ms（手元の Docker。EFS などのネットワークのファイルシステムでは測っていない）
- DB から主キーで 1 行読む時間は、1,000 件でも 1 万件（約 380MB。`innodb_buffer_pool_size` は 128MB）でも変わらない。初めて読む行は中央値 1〜3 ms、もう一度読む行は 0.1〜0.6 ms
- キャッシュがある表示の内訳（サーバーの中、中央値、下層のページ）。合計 7.8 ms のうち、スニペットの全件の読み込み 2.3 ms、クラスの読み込み 2.1 ms、出力の仕上げ 1.1 ms、アップデート待ちの判定と DB への接続 1.0 ms、URL から ID を求める 0.4 ms、キャッシュのファイルを読む 0.1 ms。ページを DB に置くだけでは速さはほとんど変わらず、速くするのは M2
- 今も、304 を返すときと、フルページキャッシュ（`cache_type=2`）の早い返しのほかは、キャッシュがあっても DB につながる
- 1 つのフォルダーに置くページの数を変えて測った（中央値）

  | 項目 | 小さいとき | 1 万ページ・1 万件 |
  | --- | --- | --- |
  | キャッシュなしの表示（記事をメニューに出さない） | 35 ms（100 ページ） | 93 ms |
  | キャッシュなしの表示（記事をすべてメニューに出す） | 36 ms（100 ページ） | 530 ms |
  | `clearCache()`（ファイル） | 47 ms（1,000 件） | 560〜790 ms |
  | 同じ件数の表の `TRUNCATE` | 6 ms（1,000 件） | 19 ms |

- キャッシュありの表示は、ページの数でほとんど変わらない（内訳のどの処理も、件数に応じて増えない）
- キャッシュなしが遅くなるのは、ページを組み立てる処理の中。すべてメニューに出すときは、Wayfinder が 1 万件を全部の列つきで 2 回読む問い合わせが約 280 ms を占める。メニューに出さないときの約 60 ms の増えた分は、内訳をまだ測っていない（子の ID を 1 万件読む問い合わせが 3 本あることは分かっている）
- 兄弟の別名をまとめて読む処理（`setAliasListingByParent()`）は 1 ms 未満で、原因ではない
- `clearCache(<ID>)` は 1 ページのファイルを消したあと、続けて全部を消す

## Decision Log

- 2026-12-29 / 本人 / ページのキャッシュを、URL をキーにして DB に置く。穴を 1 つずつ塞ぐ改善ではなく、今の時代に合ったシンプルな方向で進める
- 2026-12-29 / 本人 / `temp/cache/` のページのファイルを直接読む・消す外部のコードとの互換は考えない。公式な決まりではないため
- 2026-12-29 / 本人 / 列は、キー・URL・リソース ID・作った日時・かかった時間・オブジェクト情報・本文の 7 つにする。列にするのは、それで探す・消す・並べるものだけ。TV などはオブジェクト情報にまとめて持つ
- 2026-12-29 / 本人 / 移すのは標準の方式だけ。`cache_type=2` は、DB につながずに返すことが利点なので、ファイルのまま残す
- 2026-12-29 / Claude / 表示された回数と、使ったチャンク・スニペットの記録は持たない。前者は表示のたびに書き込みが起き、後者は漏れると古いページが残る
- 2026-12-29 / Claude / 前の版の計画にあったロックと世代の番号はやめる。表示の途中で保存されたとき、古いページが保存されることはこの案でも起こりうるが、まれで、次の保存で消えるので受け入れる
- 2026-12-29 / Claude / 前の版の計画にあった「設定の保存で既定値を DB に入れない」は、ページのキャッシュと関係がないので外す

- 2026-12-29 / 本人 / 改善の前後で、効果を測って比べられるようにする

## Outcomes & Retrospective

## Context and Orientation

- 読み取り: `DocumentParser::executeParser()` が `getDocumentIdentifier()` で URL から ID を求め、`prepareResponse()` が `getCache()` でファイルを読む（`manager/includes/traits/document.parser.request-response.trait.php`・`document.parser.cache-config.trait.php`）
- 書き込み: `postProcess()`。オブジェクト情報（`documentObject`。文書グループと読み込む JS を含む）と本文を、区切りの文字列でつないで 1 つのファイルにする
- 消去: `clearCache()` → `synccache::emptyCache()`（`manager/includes/cache_sync.class.php`）
- `system_cache`: 今の用途は、URL に対応する ID（`docid_by_uri`）だけ
- フルページキャッシュ: `index.php` の早い返しがファイルを読む。クエリ付きの URL と `[!…!]` を含むページは、標準の方式で扱われる
- 文書: `assets/docs/cache-mechanism.md`・`migrations.md`・`database.md`

## Plan of Work

M0 では、100 ページと 1 万ページのサイトを作り、上の表の項目・表示の処理ごとの内訳・問い合わせの回数を測るスクリプトを `.github/validation/` に入れる。修正前のコードで測った値をここに記録し、M1〜M3 の PR には前後の表を載せる。CI では動かさない（時間の値は環境で変わるため）。

M1 では、表 `page_cache` を足す。

| 列 | 型 | 中身 |
| --- | --- | --- |
| `cache_key` | `char(64)`、主キー | URL・ログイン中の会員の ID・端末の種類をつないだもののハッシュ（sha256） |
| `url` | `text` | 計測用のパラメータを除いた URL。人が見て分かるように持つ |
| `document_id` | `int`、索引 | リソース ID |
| `created_at` | `int` | 作った日時 |
| `build_ms` | `int` | ページを作るのにかかった時間 |
| `document` | `mediumblob`、NULL 可 | オブジェクト情報（`serialize()`） |
| `content` | `mediumblob`、NULL 可 | 本文 |

`blob` にするのは、UTF-8 以外の文字コードのサイトでも、書いたものをそのまま読めるようにするため。

読み書きと消去は 1 つのクラス（`manager/includes/page_cache.class.inc.php`）にまとめ、`DocumentParser` からはそれを呼ぶ。流れは次のとおり。

1. URL でキーを作り、1 行を引く
2. 行があれば、`document_id` を `documentIdentifier` にする。無ければ、今までどおりエイリアスから求める
3. `OnWebPageInit` を呼ぶ。プラグインが `documentIdentifier` を変えたときは、引いた行を使わない
4. `content` があれば、文書グループの確認と `OnLoadWebPageCache` を今と同じ順で行い、返す
5. 無ければページを作り、`postProcess()` で行を書く（同じキーの行は置き換える）

- クエリ付きの URL も、今と同じく本文ごとキャッシュする
- キャッシュしないページは、`document` と `content` を NULL にして ID だけの行を持つ。これで `docid_by_uri` が要らなくなる。この ID だけの行は、クエリ付きの URL では書かない（検索のように値が変わり続ける URL で、行ばかり増えるのを避ける）
- エラーページ（404・403・503）は、今と同じく種類ごとに 1 行だけ持つ。URL ごとに持つと、存在しない URL へのアクセスで行が増え続ける
- 書き込みに失敗したとき（`max_allowed_packet` を超えたなど）は、`db()->run()` の例外を受けてログに残し、表示は続ける
- 消去は `TRUNCATE`。バックアップでは、`system_cache` と同じく構造だけを入れる
- `system_cache` の表は残す。使わなくなったあとに消すかは、M1 の PR で本人に確かめる

M2 では、上の「Surprises & Discoveries」の 6 回を減らす。キャッシュがある表示で最も時間を使うスニペットの全件の読み込みから始める。スニペットは、最初に使うときに読む。ただし `$modx->snippetCache` は public で、`isset()` で見る処理が `ex_modifiers.php` などにあるので、読み込みの前に見られる所を洗い出してから行う。参照のリソースとエイリアスは、呼んでいる所を特定し、URL を作るときまで読まない形にできるかを確かめる。`migrations` と `settings_version` はアップデート待ちの判定（`update_guard.php`）で、更新の途中に公開側を守るものなので、減らせなければ残す。

M3 では、まず M0 のスクリプトで、記事をメニューに出さないときに増える約 60 ms の内訳を測る。Wayfinder（`assets/snippets/wayfinder/`）と `getChildIds()` で、使わない子まで読む所を直す。1 万件をすべてメニューに出す場合は、作り方の問題なので対象にしない。

M4 では、`cache-mechanism.md` を新しい形に書き直し、設定の正本と読み込みの順も書く。#535 の到達条件のうち「キャッシュの置き場所を差し替えられる」は、置き場所を DB に決めるので外す。

## Concrete Steps

1. M0: 計測のスクリプトを作り、修正前の値を記録する。期待: 2 回流して、中央値の差が 1 割ほどに収まる
2. M1: `manager/includes/setup/create_tables.sql` とマイグレーションに表を足す。`page_cache.class.inc.php` を作り、上のトレイト 2 つ・`cache_sync.class.php`・`backup_manager.class.inc.php`・`migrator.class.inc.php` の表の一覧を直す。期待: 同じページを 2 回開くと、2 回目は `page_cache` の 1 行だけで返り、`temp/cache/pages/` に `docid_*.pageCache.php` ができない
3. M2: 一般ログ（`general_log`）で、キャッシュがあるページの問い合わせを数える。期待: 修正前の 6 回より減り、残ったものの理由を PR に書ける。キャッシュありの表示の内訳から、スニペットの読み込みの時間がなくなる
4. M3: 内訳を測って分かった所を直す。期待: 記事をメニューに出さない 1 万ページのフォルダーで、キャッシュなしの表示が 100 ページのときに近づく。サンプルサイトのメニューとパンくずの出力は変わらない
5. M4: 文書を直し、`doc-ref-lint.php` を流す

どの段階でも、`node .github/validation/smoke.js` と `node .github/validation/tag-regression.js` を通す。

## Validation and Acceptance

- 同じ URL の 2 回目の表示が、1 回目と同じ内容になる（`[!…!]` を含むページ、`regClientScript()` を使うページを含む）
- リソースを保存すると、次の表示で新しい内容になる
- 会員だけのページのキャッシュが、ログインしていない人や、別の文書グループの会員に出ない
- エイリアスを変えると、新しい URL で開け、元の URL は 404 になる
- 存在しない URL を続けて開いても、`page_cache` の行が増え続けない
- 1.3.x からのアップデートと新規インストールの両方で表ができ、MySQL 5.7 と標準の環境の MariaDB で動く
- 100 ページと 1 万ページのどちらでも、キャッシュがあるときの表示の時間が修正前より遅くならない
- 1 万件のキャッシュの消去が、修正前より速い

## Idempotence and Recovery

段階ごとに PR を分ける。表の中身は消してもよく、次の表示で作り直される。M1 を戻すときは、コードを戻せば元のファイルのキャッシュで動き、表は残っていても害が無い。

## Artifacts and Notes

- Issue: #535
- ブランチ（計画書だけ。Issue に紐づけない）: docs/plan-535-cache-rebuild
- 済んだ段階: フルページキャッシュの対象の判定（PR #2515）

## Interfaces and Dependencies

- イベント（`OnWebPageInit`・`OnLoadWebPageCache`・`OnBeforeSaveWebPageCache`・`OnBeforeCacheUpdate`・`OnCacheUpdate`）の名前・順・渡す値は変えない
- `clearCache()` の引数、設定 `cache_type`・`cache_ttl`・`individual_cache` の意味は変えない
- `temp/cache/` の設定とプラグインのファイル（`config.siteCache.idx.php` など）は変えない

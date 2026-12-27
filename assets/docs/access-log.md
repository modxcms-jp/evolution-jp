# アクセスログ

公開側のページが、訪問者のブラウザーに表示されたことを、1 回につき 1 行で残す仕組み。HTTP のリクエストをすべて残すものではない（それは Web サーバーのログの役目）。

| 役割 | クラス |
| --- | --- |
| 値を整える・記録する・古い行を消す | `EvoAccessLog`（`manager/includes/access_log.class.inc.php`） |
| ブラウザーからの知らせを受け取る | `EvoAccessBeacon`（`manager/includes/access_beacon.class.inc.php`）と `assets/js/evo-view.js` |
| 集計する | `EvoAccessAnalytics`（`manager/includes/access_analytics.class.inc.php`） |

## 設定

グローバル設定の「サイト」タブの「アクセスログ」にある。

| 設定 | キー | 既定 |
| --- | --- | --- |
| アクセスログを記録 | `track_visitors` | いいえ |
| アクセスログの保存日数 | `access_log_keep_days` | 90（0 で削除しない） |
| IPアドレスを記録 | `access_log_ip` | いいえ |
| 訪問者を識別する | `access_log_visitor` | いいえ |

プラグイン向けのイベント `OnLogPageHit` も、`track_visitors` で動く。PHP がページを出力するときに呼ぶので、フルページキャッシュと 304 の応答では呼ばれない。アクセスログの行とは数が合わない。

## 記録の流れ

1. `outputContent()` が、ページの `</body>` の前に `assets/js/evo-view.js` を足す
2. ページが表示されると、このスクリプトがリソースの ID・URL のパス・リンク元を `index.php?get=evo-view` へ POST する
3. `EvoAccessBeacon::handleRequest()` が確かめ、`EvoAccessLog::record()` が 1 行を書く

PHP がページを作ったときに書かないのは、フルページキャッシュ（`cache_type=2`）と 304 の応答が、DB につながずに終わるため。ブラウザーから知らせると、キャッシュの方式を変えても数が変わらず、キャッシュの速さも落ちない。

残さないもの:

- 管理画面にログイン中の人の表示
- 「記録しない」にしたリソース（`donthit`）、公開していないリソース、ない ID
- 404 以外のエラーページ（403・503 など）、転送、HTML でない文書、`</body>` の無い出力、画像などのファイル
- JavaScript を動かさないボットと、JavaScript を切っている人。広告ブロッカーなどが送信を止めることもある
- ほかのサイトのページから送られたもの（`Sec-Fetch-Site`、無ければ `Origin` で見る）

プログラムで作った偽の送信は防ぎきれない。目安の数字として扱う。

## 表 access_log

| 列 | 内容 |
| --- | --- |
| `accessed_at` | 日時（サイトのタイムゾーン） |
| `document_id` | リソースの ID。見つからなかったページと、完全に削除したリソースは `NULL` |
| `path` | URL のパス。`?` より後ろは残さない。フレンドリー URL を使わないサイトの `index.php?id=数字` だけは残す |
| `status_code` | 200 か 404（プラグインから記録したものは、渡した値） |
| `referer` | リンク元。サイトの中のページは `/` から始まるパス、ほかのサイトは URL。どちらも `?` より後ろは残さない。無ければ空 |
| `user_agent` | ユーザーエージェント |
| `ip_address` | IP アドレス（IPv4・IPv6）。`REMOTE_ADDR` だけを使う。設定が「いいえ」なら `NULL` |
| `visitor_id` | 訪問者の識別子（32 桁の 16 進）。設定が「いいえ」なら `NULL` |
| `is_bot` | ボットと名乗ったもの（User-Agent で見る）と、User-Agent の無いものは 1 |

`NULL` は「記録していない」、空文字は「記録したが、値が無かった」を表す。

- パスは、メールアドレスやトークンが入りうるクエリを捨ててから残す。パスそのものに秘密の値を入れるページは、「記録しない」にする
- 日ごとの集計の表は持たない。集計は SQL で行う。索引 `status_accessed`（ステータス・日時・ボット・リソース）だけで、日ごととリソースごとの件数が出る
- `site_content` と結ぶ集計は、先にリソースごとの件数へまとめてから結ぶ（`EvoAccessAnalytics::perDocument()`）。1 行ずつ結ぶと、100 万行で数十秒かかることがある
- 容量の目安は 1 行およそ 300 バイト。1 日 1,000 表示・90 日で約 9 万行、30 MB ほど
- アクセスの非常に多いサイトは対象にしない。外部のアクセス解析か、独自の仕組みを使う

## 訪問者の識別子

「訪問者を識別する」が「はい」のとき、知らせの応答で cookie `evo_visitor` を渡す（1 年間、HttpOnly、SameSite=Lax）。値は乱数で、ほかの情報と結び付けない。「いいえ」に戻すと、次に来たときに cookie も消す。

PHP のセッションには書かない。書くと、cookie を返さないボットの知らせのたびにセッションのファイルが残り、増え続ける。

## 削除

- 保存日数を過ぎた行は、記録のついでに少しずつ消す（およそ 100 回に 1 回、1000 行まで）。cron は要らない
- 全部を消すときは、「バックアップ」の画面の表の一覧で、`access_log` のレコード数を押す（`settings` の権限が要る）
- リソースを完全に削除すると、その行の `document_id` を `NULL` にする。行は残す。ID が別のリソースに使われても、前の記録は付いてこない
- スナップショットには表の構造だけを入れる。復元しても、復元先の記録は消えない（`backup.md`）

## スニペットやプラグインから使う

集計を読む。`$visible` には、見せてよいリソースの条件を `site_content` の別名 `sc` で渡す。省くと絞らない。公開側に出すときは、公開中で、会員だけに見せるものでないことを必ず条件に入れる。

```php
// よく読まれているページ（30 日間の上位 5 件）。スニペットは [!…!] でなく [[…]] で呼び、キャッシュさせる
$items = '';
foreach (EvoAccessAnalytics::popular(30, 5, request_time(), 'sc.published=1 AND sc.privateweb=0') as $row) {
    $items .= sprintf('<li><a href="[~%d~]">%s</a></li>', $row['id'], hsc($row['pagetitle']));
}
return "<ul>{$items}</ul>";
```

用意していない集計は、SQL で書く。ボットを除くには `is_bot=0` を付ける。

```php
// ほかのサイトからの、リンク元の多い順
$rs = db()->select(
    'referer, COUNT(*) AS total',
    EvoAccessLog::TABLE,
    "accessed_at>='" . EvoAccessLog::firstDay(30, request_time()) . "' AND is_bot=0 AND referer LIKE 'http%' GROUP BY referer",
    'total DESC',
    10
);
```

ページの表示でないアクセス（ダウンロードなど）は、`EvoAccessLog::record()` で残す。設定が「いいえ」なら何もしない。IP アドレスなどを残すかどうかも、設定に従う。ログイン中の人を除くかどうかは、呼び出し側で決める。

```php
EvoAccessLog::record(['path' => '/files/catalog.pdf', 'document_id' => 12]);
```

`status_code` が 200 の行は、日ごとの表示回数にも入る。

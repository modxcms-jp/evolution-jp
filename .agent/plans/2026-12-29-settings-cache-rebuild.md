# ExecPlan: キャッシュの作り直しで、消えた瞬間と古い内容の書き戻しをなくす

## Purpose / Big Picture

保存や予約公開でキャッシュを作り直すあいだも、訪問者の表示が遅くならず、直したはずのページが古いまま残らないようにする。設定の正本がどこかも、1 つの決まりにする。

## Progress

- [x] (2026-12-29) 設定の置き場所・読み込みの順・作り直しの処理の調査
- [ ] M1: キャッシュを「消してから作る」のをやめ、置き換える
- [ ] M2: 作り直しを 1 つの処理だけに限る（ロック）
- [ ] M3: 作り直しより前に始まったリクエストが、古いページを保存しないようにする
- [ ] M4: 設定の保存で、既定値を DB に入れない（本人の確認を得てから行う）
- [ ] M5: 設定の正本と読み込みの順を文書に書き、Issue の残りを片付ける

## Surprises & Discoveries

- サイトのキャッシュの消去は、`temp/cache/` の中身を全部消してから作り直す（`manager/includes/cache_sync.class.php` の `emptyCache()`）。消えているあいだのリクエストは、早い返しが使えず、`siteCache.idx.php` が無いので `getSettings()` の中で自分でも作り直しを始める
- 書き込みは一時ファイルに書いて `rename` する形（`saveToFile()`）なので、書きかけのファイルを読むことは無い。問題は「無い時間があること」と「同時に走ること」
- 予約の時刻を過ぎると、`basicConfig.php` が書き直されるまでに来たリクエストのすべてが、予約の反映とキャッシュの消去を行う（`updatePublishStatus()`）。イベント `OnDocPublished` は、先に反映したリクエストだけが出す
- `postProcess()` は、作り直しがあったかを見ずにページを保存する。作り直しの前に始まって後に終わったリクエストがあると、古い内容のページが次の消去まで残る
- 設定画面を一度保存すると、画面に無い既定値も DB の行になる（`save_settings.processor.php` の `postv() + $default_config`）。`getSettings()` のコメントにある「行は足さない（既定の変更が届かなくなるため）」と食い違う

## Decision Log

- 2026-12-29 / Claude / APCu や DB への置き場所の差し替えは行わない。公開側の早い返しは `basicConfig.php` を OPcache から読むだけで、DB に置くと接続が要る。APCu は無いサーバーがあり、無いときの代わりの経路を持つことになる。今の問題の原因は置き場所ではなく、「消してから作る」と「同時に走る」こと。Issue の到達条件「キャッシュの置き場所を差し替えられる」は、このため外す（本人の確認を得る）
- 2026-12-29 / Claude / ロックは `flock` にする。ログ（`log_file.class.inc.php`）・サイトのエクスポート（`site_export_job.class.inc.php`）と同じ方法で、処理が落ちても自動で外れるので、有効期限は要らない。ロックのファイルは、消去で消えないように `temp/` の直下に置く
- 2026-12-29 / Claude / 保存による作り直しは、ロックが空くのを待ってから必ず行う。待っているあいだに他の処理が作り直していても省かない（自分の変更を読む前に作られた可能性があるため）。予約の反映は、ロックを取れなければ行わず、そのまま表示へ進む
- 2026-12-29 / Claude / M3 の判定に `recent_update` は使わない。入るのは消去の時刻ではなく、保存のリクエストが始まった時刻なので、保存を始めてから消去するまでに読まれた古い内容を見分けられない（PR #2520 のレビューの指摘）
- 2026-12-29 / Claude / M4 は、既存のサイトの DB の行を消さない。値が既定と同じでも、本人が選んだ値かもしれないため

## Outcomes & Retrospective

## Context and Orientation

- 設定: システム設定は DB の `system_settings` が正本。`temp/cache/config.siteCache.idx.php` はその写しで、公開側だけが読む。管理画面は毎回 DB を読む。`manager/includes/default.config.php` は、DB に行が無い設定を補う既定値
- `temp/cache/basicConfig.php`: 公開側の早い返し（`index.php`）と条件付き GET が、DB につながずに読む少数の値。`publishBasicConfig()` が書く
- `temp/cache/siteCache.idx.php`・`plugin.siteCache.idx.php`: プラグインのイベントの登録など。無いとプラグインが動かない
- ページのキャッシュ: `temp/cache/<pages・pc など>/*.pageCache.php`。`postProcess()` が書く
- 作り直しの入口: `DocumentParser::clearCache()` → `synccache::emptyCache()`。予約の反映は `updatePublishStatus()`（`manager/includes/traits/document.parser.cache-config.trait.php`）
- 文書: `assets/docs/cache-mechanism.md`・`global-settings.md`

## Plan of Work

表示に関わる M1〜M3 を先に進める。M1 だけでは、作り直しのあいだに古い設定で作られたページが保存されやすくなるので、M1 と M3 は同じリリースに入れる。PR は段階ごとに分け、前の段階のブランチを base にして積む。

M1 では、サイトのキャッシュの消去で、これから書き直すファイル（`config.siteCache.idx.php`・`siteCache.idx.php`・`plugin.siteCache.idx.php`・`basicConfig.php`）と、内容の変わらない `siteManager.php`・`.htaccess` を残す。残したファイルは `saveToFile()` の `rename` で置き換わる。それ以外（ページのキャッシュ、使わなくなったファイル）は今までどおり消す。書けなかったときに古いファイルが残ると気付けないので、書き込みの失敗はログに残っているかを確かめ、無ければ足す。

M2 では、`emptyCache()` と、`getSettings()` の中の作り直しと、予約の反映をロックで囲む。同じ処理の中で `clearCache()` が入れ子で呼ばれても固まらないように、ロックは 1 つの処理で 1 回だけ取る。ロックのファイルを作れないときは、黙って続けず、ログに残してから作り直す。

M3 では、作り直しの世代の番号で判定する。番号は M2 のロックのファイルの中身として持つ。

- 作り直す側: 排他ロックを取ったら、ページのキャッシュを消す前に番号を 1 つ進める
- 公開側: `executeParser()` の最初、DB の内容を読む前に番号を控える。`postProcess()` で保存するときは、共有ロックを待たずに取り、番号が控えと同じときだけ保存する。ロックを取れない（作り直しの最中）、または番号が違えば保存しない

内容の DB への書き込みは作り直しより前に終わっているので、番号が進んだあとに始まったリクエストは、必ず新しい内容を読む。番号のファイルは PHP として読み込まないので、OPcache の影響を受けない。早い返しでは番号を読まない。

M4 では、設定の保存を「画面から届いた値だけを保存する」に変える。画面に無い既定値に頼っている処理（`settings_version`、アップデーター、`config()` を通さず DB を直接読む処理）を洗い出してから行う。

M5 では、上の「Context and Orientation」の内容を決まりとして `cache-mechanism.md` に書く。あわせて、早い返しが `cache_ttl` を見ないこと（`cache_ttl` は設定画面にも既定値にも無い）を、文書に書くか、直すかを決める。

## Concrete Steps

1. M1: `manager/includes/cache_sync.class.php` の `emptyCache()`・`purgeCacheFiles()` を直す。`php evo.php cache:clear` を繰り返しながら、別の処理で 4 つのファイルの有無を見続ける。期待: 修正前は「無い」が見つかり、修正後は 0 回
2. M2: 同じファイルと `document.parser.cache-config.trait.php` を直す。公開日が過ぎた文書を用意し、同時に 20 のリクエストを送る。期待: `OnCacheUpdate` の回数が、修正前は複数、修正後は 1 回。応答は 20 件とも 200
3. M3: `document.parser.request-response.trait.php` の `postProcess()` を直す。3 秒待つスニペットのあるページを開き、待っているあいだに本文を変えて保存する。期待: 次の表示が、修正前は古い本文、修正後は新しい本文。続けて、保存を始めてから DB に書くまでに 3 秒かかる場合（試験用のプラグインで待たせる）に、そのあいだに始めた表示が消去のあとに終わる順序でも確かめる。期待は同じ
4. M4: `manager/processors/save_settings.processor.php` を直す。新しく入れたサイトで設定を 1 度保存し、行の数を数える。期待: 画面に無い設定の行が増えない
5. M5: 文書を直し、`doc-ref-lint.php` を流す

どの段階でも、`node .github/validation/smoke.js` と `node .github/validation/tag-regression.js` を通す。

## Validation and Acceptance

- リソースを保存し続けているあいだに公開側を開いても、エラーも、プラグインの動かないページも出ない
- 予約の時刻に同時に開かれても、キャッシュの作り直しは 1 回で済む
- 表示の途中で本文が直されても、次の表示は新しい本文になる
- 公開側の早い返しで読み込むファイルの数が増えない

## Idempotence and Recovery

段階ごとに PR を分けるので、問題があればその段階だけを戻せる。DB の構造は変えない。ロックのファイルは残っていても害が無く、消してもよい。

## Artifacts and Notes

- Issue: #535
- ブランチ（計画書だけ。Issue に紐づけない）: docs/plan-535-cache-rebuild
- 済んだ段階: フルページキャッシュの対象の判定（PR #2515）
- 関係する Issue: #184（作り直しの取り合い。閉じて #535 にまとめた）

## Interfaces and Dependencies

- イベント `OnBeforeCacheUpdate`・`OnCacheUpdate` は残し、名前も渡す値も変えない
- `temp/cache/` のファイルの名前、`$GLOBALS` の変数、`config()` の戻り値は変えない

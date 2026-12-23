# ExecPlan: DocumentParser を責務ごとのトレイトに分け直す

## Purpose / Big Picture

パーサー本体の 2 ファイル（`manager/includes/document.parser.class.inc.php` 7,253 行と `manager/includes/traits/document.parser.subparser.trait.php` 3,367 行。2026-12-18 の main `56c690f0c` で数えた）を、責務ごとのトレイト 11 本へ移す。直す場所を探す・差分を読む・AI が実装するときに、開くファイルが責務で決まるようにする。外から見た `$modx` の API（メソッドの名前・可視性・static・引数・既定値・処理）は変えない。

## Progress

- [x] (2026-07-14) 初版（対応表・11 本の構成・段階の順）
- [x] (2026-10-13) 自己レビュー: 比べる道具を grep から PHP の Reflection に替えた
- [x] (2026-12-18) main `56c690f0c` で対応表を作り直した（336 メソッド。消えた 14・増えた 69 を反映）。#1893・#2089・#2074 との並走、着手の条件、PR の分け方、今の検証の道具（`.github/validation/`・`.github/scripts/`・`tests/`）に合わせた
- [x] (2026-12-18) 本人の判断: 1.3.x へ持っていく直しの扱い。(a) に決まった（#2059 のコメント）
- [x] (2026-12-18) 着手の条件 1・2: #1893 の PR がすべて main に入った
- [x] (2026-12-23) main `fa7b7ca74` で対応表を突き合わせた（340 メソッド。増えた 4 を足した）
- [x] (2026-12-23) PR 1: 下ごしらえ（`recDebugInfo()` のファイル名の判定）・段階 0・段階 1 `tv`・段階 2 `log-error`・段階 3 `utility` と `misc`
- [x] (2026-12-23) PR 2: 段階 0・段階 4 `url-alias`・段階 5 `document-tree`・段階 6 `element-exec`
- [x] (2026-12-23) PR 3: 段階 0・段階 7 `tag-parse`・段階 8 `request-response`（#2074 の実装より前に main へ）
- [x] (2026-12-23) PR 4: 段階 0・段階 9 `auth-user`・段階 10 `cache-config`・段階 11 subparser のトレイトの廃止と片付け（`Closes #2059`）

## Surprises & Discoveries

- (2026-07-14) `DocumentParserSubParserTrait` は「責務」ではなく「使う頻度が低い関数」という基準で切り出したもの（コミット `211420ad9`）。責務が混ざっているのはそのため。
- (2026-07-14) PHP のトレイトは、使うクラスへ平らに展開される。トレイト A の private メソッドを、トレイト B やクラスの本体から呼べる。可視性を変えずに、メソッドを移すだけで分けられる。
- (2026-12-18) 2026-10-13 の 282 メソッドが 336 になった（本体 241・subparser 95）。Reflection（下の道具）で数えた。
  - 消えた 14: `checkCache`・`checkPreview`・`getAbsolutePath`・`getAliasPath`・`getBaseTime`・`getCachePath`・`getUaType`（`38673f4d4`、2026-11-08。使われていないコードの削除）、`getAliasFromID`（`5182e975d`、2026-11-17）、`input_get`・`input_post`・`input_any`・`input_cookie`（`f56ac1ec5`、2026-11-06）、`is_int`（`102cd4699`、2026-11-06）、`mapErrorReportingLevelToMask`（`8728c397c`、2026-11-22。`EvoErrorReporting` へ移った）。
  - 増えた 69（本体に残す `__get`・`__call`・`__construct`・`loadExtension` は除く）: 下の対応表に入れた。まとまりは、展開の循環の検出（`withExpansion` など 17。タグの解析）、要素の実行の確かめ（`refuseElement` など 7）、文書のプレビューの下書き（`storePreviewDraft` など 7）、`@FILE` の束縛とサイトのパスの解決（`resolveSitePath` など 8）、言語ファイル（`getLexicon` など 4）、設定とタイムゾーン（`systemConfig` など 5）、Bearer トークン（`revokeBearerToken` など 3）、ファイルの権限（`newFilePermissions` など 4）、URL（`friendlyUrlSuffix` など 5）。
  - 2026-10-13 の対応表で「本体」「sub」と書いた行は、消えた 14 を除き、今も同じファイルにある（`56c690f0c` で突き合わせた）。
- (2026-12-18) クラスの定数 `PAGE_CACHE_GUARD`・`PASS_PREPROCESSES` はトレイトへ移せない（トレイトの定数は PHP 8.2 から。下限は 7.4）。本体に残し、トレイトのメソッドからは今と同じ `self::` で読む。`PASS_PREPROCESSES` はメソッドの名前を文字列で持つ（`'withoutConditionalTagsContent'` など）が、`$this->{$name}()` で呼ぶので置き場所に関係しない。
- (2026-12-18) 本体とトレイトに同じ名前のメソッドがあると、エラーにならず本体の側が黙って勝つ（トレイトどうしの重なりだけが Fatal error）。移したあと本体から消し忘れても、起動・`compose` の確かめでは気づけない。下の道具の `placement` で重なりを出す。
- (2026-12-18) `__FILE__`・`__DIR__`・`__LINE__`・`__METHOD__`・`__CLASS__` は、2 ファイルのメソッドの中で使っていない（`__FUNCTION__` はメソッド名なので移しても同じ）。ただし `recDebugInfo()`（subparser）は、バックトレースの行を「呼び出し元のファイル名が `document.parser.class.inc.php` を含むか」で見分けて `file` を消している。移したあとはトレイトのファイルから呼ぶ行が増え、デバッグの記録（`$modx->debug` のときだけ）に `file` が残る。PR 1 の下ごしらえで判定を広げる（Decision Log）。
- (2026-12-18) docs から subparser のファイルを指している所が 4 つある: `assets/docs/drafts.md:66`（`updateDraft()`）、`assets/docs/password-policy.md:52`（`changeWebUserPassword()`）、`assets/docs/core-issues.md:44`（`logEvent`）・`:144`（文書の取得の関数）。本体のファイルを指すのは `AGENTS.md:134`（DocumentParser の節）、`assets/docs/architecture.md`、`assets/docs/permissions.md:254`、`assets/docs/testing.md:63`、`assets/docs/core-issues.md:100`・`:162`。コードのコメントでは `assets/plugins/tinymce7/js/tag-assist.js:269`（`_getSplitPosition` の写し）。`doc-ref-lint` はファイルの有無だけを見るので、メソッドの置き場所の古さには気づかない。
- (2026-12-18) 上書きで更新したサイトには、消した `document.parser.subparser.trait.php` が残る。どこからも読まれないが、`assets/docs/migrations.md` の決まり（「配布から外したファイルは、一覧に足して消す」）に従い、`EvoRetiredFiles` とマイグレーションで消す。
- (2026-12-18) release/1.3.x へは、12-07 からの 11 日でパーサーの 2 ファイルを直すコミットが約 10 件入っている（`git log --since=2026-12-07 origin/release/1.3.x -- <2 ファイル>`）。分けたあとは、main の直しを cherry-pick すると、移した先のファイルと元のファイルが合わず衝突する。
- (2026-12-18) `smoke.js` が見るのは、表側のトップ・管理画面のシェル・メール・パスワードの再設定だけ。段階ごとの画面の確かめには足りないので、作業用の巡回のスクリプト（Concrete Steps）を足して使う。
- (2026-12-18) #1893 の PR 1（#2291、ブランチ `refactor/1893-manager-login`）でも、メソッドの一覧（シグネチャ）は main と同じ。変わるのは `token_auth()` の中身だけ。#1893 の PR 2 は `token_auth()` の 1 行を消し、`getSettings()` に `$this->rememberLogin();` を足し、`token_auth()` の後ろに private の `rememberLogin()` を足す（#1893 の ExecPlan `.agent/plans/2026-12-17-remember-login-token.md` の段階 2・3。そのブランチにある）。PR 3・4 はパーサーに触れない。

- (2026-12-23) main `fa7b7ca74` では 340 メソッド。対応表に無いのは `friendlyUrlUsesId`・`undeletedDocumentId`・`getIdFromUriPath`・`rememberLogin` の 4 つで、消えたものは無い。写しの上で全段階を通しで移し、`signatures`・`bodies` に差が無く、`lines` の差が足した宣言の行だけになることを先に確かめた。

## Decision Log

- 2026-12-23 (Claude): 移す作業は手で切り貼りせず、PHP の字句解析（`token_get_all()`）でメソッドを直前のコメントごと切り出すスクリプト（作業用。リポジトリに入れない）で行う。写し間違いが起きず、途中で main が進んでも同じ手順でやり直せる。
- 2026-12-23 (Claude): `smoke.js` の通し（約 6 分）は段階ごとでなく、PR の最後の段階で 1 回流す。段階ごとには、一覧の比較・構文・lint・`patrol.js`・`tag-regression.js`・`evo.php health:check`・システムログを見る。移しただけであることは `bodies` の比較で決まり、画面の確かめは組み合わせの壊れを見るためのものなので。
- 2026-12-23 (Claude): `AGENTS.md`・`architecture.md` は段階 8 でなく PR 4 で直す。書くトレイトの一覧が、実際のファイルとそろうのが PR 4 のため。
- 2026-12-23 (Claude): PR 4 は、紐づけたブランチ `refactor/2059-parser-traits` でなく、続きの `refactor/2059-parser-traits-4` から `Closes #2059` で出す。紐づけたブランチは 2026-12-18 の main から分かれていて、積んだ PR の先頭に使えないため。base が main に切り替わってからマージすれば、本文の `Closes` で Issue は閉じる。
- 2026-12-23 (Claude): 増えた 4 つの置き場所。`friendlyUrlUsesId`・`undeletedDocumentId`・`getIdFromUriPath` は URL から文書を引く処理なので `url-alias`、`rememberLogin` は前に決めたとおり `auth-user`。
- 2026-12-23 (Claude): #1893 が済んだので PR 4 の待ちは無い。PR は計画どおり 4 本に分け、前の PR のブランチを base にして積む。

- 2026-07-14 (yamamoto/Claude): 別のクラスへ切り出さず、トレイトに分ける。`$modx` の public メソッドは管理画面の処理・プラグイン・モジュールから広く直接呼ばれ、約 100 個の public のプロパティをすべてのメソッドが共有している。トレイトなら同じオブジェクトの状態を共有したまま、ファイルだけを分けられる。
- 2026-07-14 (yamamoto/Claude): 責務のトレイト 9 本と受け皿 2 本（`utility` = 責務を持たない薄い道具、`misc` = 分けられない古いもの。将来の非推奨の候補）の 11 本にする。
- 2026-07-14 (yamamoto、本人の判断): `@deprecated` の `SubParser` クラス（subparser のファイルの末尾）の互換は保たない。リポジトリに直接使う所は無く、外にあっても考えなくてよいと本人が明示した。ファイルごと消す。`loadExtension('subparser')` の `case 'subparser': return true;` は残す（`manager/includes/tmplvars.inc.php` などが `loadExtension('SubParser')` を呼ぶ）。
- 2026-07-14 (yamamoto/Claude): 置き場所の決まり。(1) 対応表にあるメソッドは表に従う。(2) 1 つのトレイトからだけ呼ばれる private のメソッドは、呼ぶ側と同じトレイトに置く。(3) は 2026-12-18 に改めた（下）。表と違う置き場所にしたら Decision Log に書く。
- 2026-12-18 (Claude): 決まり (3) を「複数のトレイトから呼ばれる private・protected のメソッドは、扱う対象の責務のトレイトに置く。`utility` へ寄せるのは、対象の責務が無い汎用のもの（ファイル・文字列・日付）だけ」に改めた。旧 (3)（複数から呼ばれるものは `utility`）のままだと、`aliasPathBelow`（URL）・`insertedValue`（タグの解析）・`managerBypassesDocumentGroups`（権限）などが `utility` に集まり、受け皿が責務の混ざった塊に戻る。トレイトの間の呼び出しは問題なく動く。
- 2026-12-18 (Claude): 増えた 69 の置き場所のうち、迷うものの判断。
  - 文書のプレビュー: 下書きを置く・読む・消す（`storePreviewDraft`・`loadPreviewDraft`・`purgePreviewDrafts`・`previewDraftPolicy`）は文書のデータなので `document-tree`（`getDocumentObject()`・`updateDraft()` と同じ）。要求の値を見る `isPreviewRequest`・`hasPreviewParam`・`hasPreviewDraftParam` は `request-response`。
  - `@FILE` の束縛の確かめ（`findBindFile`・`getBindDenyDirs`・`isBindDeniedPath`・`resolveBindFilePath`・`resolveBindDirPath`）は `tv`（`atBindFile()` と同じ）。サイトの下のパスの解決（`resolveSitePath`・`resolvePathUnderRoot`・`resolveFileUnderDir`）は、修飾子（`ex_modifiers.php`）や Ditto・Wayfinder も使う汎用のものなので `utility`。
  - 言語ファイル（`getLexicon`・`readLexiconFile`・`languageFile`・`isLanguageCode`）は、`loadLexicon` と同じ `utility`。
  - `breakTagDelimiters`・`breakTagDelimitersRecursive` はタグの記号を崩す処理なので `tag-parse`（呼ぶ側の `sanitize_gpc` は `request-response`）。`resetExpansions` も展開の状態なので `tag-parse`（呼ぶ側は `sendForward`）。
  - `managerBypassesDocumentGroups` は文書グループの権限の判定なので `auth-user`（`getUserDocGroups` と同じ）。
  - `ensureDir`（protected。`mkdir` の道具）は `utility`、`isNotFoundResponse`（protected。応答の状態）は `request-response`。
- 2026-12-18 (Claude): トレイトは 11 本のまま増やさない（Issue の到達条件）。プレビューの下書き・パスの解決・言語ファイルは独立したトレイトにもできるが、上の置き場所で責務は読める。必要になったら、この分割のあとに、そのまとまりだけを動かす。
- 2026-12-18 (Claude): PR 1 の最初のコミットで、`recDebugInfo()` のファイル名の判定を、本体と `manager/includes/traits/document.parser.*.trait.php` の両方に当たる形にする（例: `preg_match('~/manager/includes/(traits/)?document\.parser\.[a-z.-]+\.php$~', $file)`）。移したあともデバッグの記録が今と同じ形になる。subparser のファイルから呼ぶ行も `file` が消えるようになるが、デバッグの記録だけの差なので受け入れる。段階のコミットを「移しただけ」に保つため、段階 1 とは別のコミットにする。
- 2026-12-18 (Claude): 上書きで更新したサイトに残る `document.parser.subparser.trait.php` は、段階 11 で `EvoRetiredFiles::groups()` に足し、新しいマイグレーションの `removeRetiredFiles()` で消す（`assets/docs/migrations.md` の決まり）。`SubParser` クラスを消すことは `assets/docs/deprecations.md` の「1.4 で消した・変えたもの」に書き、PR 4 に `breaking change` のラベルを付ける（`.github/codex-pr-rules.md`）。
- 2026-12-18 (Claude): 着手の条件と順。
  - PR 1〜3 は、#2291（#1893 の PR 1）が main に入ってから始める。#2291 は同じファイルの `token_auth()` を書き換える。先に入れておけば、基準の一覧（段階 0）がその変更を含み、#2291 の側も大きな移動の上に積み直さずに済む。PR 1〜3 は `token_auth()`・`getSettings()` とその近くのメソッドを動かさない（近くにあるのは `auth-user` と `cache-config` のものだけ。一番近い `get_static_pages`・`setSiteCache` も `token_auth()` の差分の範囲から離れている）ので、#1893 の PR 2 と並んで進んでも、git の 3 方向のマージで衝突しない見込み。
  - PR 4（`auth-user`・`cache-config` と subparser の廃止）は、#1893 の PR 2 が main に入ってから始める。PR 2 が `token_auth()`・`getSettings()` を直し、`rememberLogin()` を足す。先に移すと、#1893 の側が直しを移した先のファイルへ手で当て直すことになる。`rememberLogin()` は決まり (2) で `auth-user` に置く。#1893 の PR 3・4 はパーサーに触れないので待たない。
  - #2074（タグのパーサーの刷新）は保留中。`parseDocumentSource()` を含む PR 3 を、#2074 の実装より前に main へ入れる。#2074 が先に動き出したら、PR 3 を PR 2 より先に出す（段階 7・8 は段階 1〜6 に依存しない。重なるのは本体の先頭の `require_once` と `use` の行だけ）。
  - #2089（PR #2292）はパーサーに触れない（PR のファイルの一覧で確かめた）。順の制約は無い。
  - #1357（権限の作りの見直し、1.4）が `checkPermissions()`・`managerBypassesDocumentGroups()` を直す作業を始めていたら、PR 4 はその PR のマージを待つ。
- 2026-12-18 (Claude): PR は 4 本。1 本に段階 2〜3 個（移す行は 1 本あたり 2,500〜3,000 行）。移しただけの差分は `git diff --color-moved` で読めるが、1 本に全部を入れると Codex のレビューと手元の確かめが重くなる。段階ごとの 11 本は、着手の条件（#1893）の境目と合わない。PR 1〜3 は Issue に紐づけないブランチから `Refs #2059` で出し、PR 4 を紐づけたブランチ `refactor/2059-parser-traits` から `Closes #2059` で出す（2026-12-23 に `-4` へ改めた。紐づけたブランチの PR は、本文が `Refs` でもマージで Issue を閉じるため）。前の PR がマージ前なら、次の PR はそのブランチを base にして積む。
- 2026-12-18 (Claude): 比べる道具（下の `parser-methods.php`）はリポジトリに入れず、作業用のディレクトリに置く。Issue の対象外に「テストを新しく作ること」があり、分割が終われば使わない。基準の一覧は、PR ごとに、その PR の base のコミットで作り直す（main が進むと、ほかの PR がメソッドを足すため）。
- 2026-12-18 (Claude): 要求ごとに読むファイルが 11 本増える（`require_once`）。OPcache があれば差は無く、無くても読む行の合計は同じで、増えるのはファイルを開く回数だけ。条件付き GET の早い返し（`index.php:82-` の `conditional_get.inc.php`）はパーサーを読む前に返るので影響しない。段階 11 で表側の応答の時間を前後で測り、差が揺れの範囲に収まることを確かめる。
- 2026-12-18 (Claude): docs とコードのコメントのファイルの名前は、そのメソッドを移す段階のコミットで直す（段階 11 で一度に直すと、途中の main で docs が古くなる）。`AGENTS.md` の DocumentParser の節と `assets/docs/architecture.md` は、段階 8（`executeParser()` などを移す）で直す（2026-12-23 に PR 4 へ改めた）。

### 本人の判断（2026-12-18 に (a) に決まった）

1. 分けたあと、release/1.3.x へ持っていくパーサーの直しをどうするか。今は週に数件、main の直しを cherry-pick している。分けたあとの main の直しは、移した先のファイルの差分になるので、1.3.x の元のファイルへは cherry-pick で当たらない。
   - (a) 推奨: 予定どおり main だけを分ける。1.3.x へ持っていくときは、衝突したメソッドの差分を、1.3.x の元のファイルの同じメソッドへ手で当てる（メソッドの本文は移す前と同じなので、当てる場所は名前で決まる）。手間は直し 1 件ごとに数分増える。
   - (b) 1.3.x の保守でパーサーの直しを持っていかなくなるまで、着手を待つ。手間は増えないが、#2074 も同じだけ待つ。
   - (c) release/1.3.x にも同じ分割を入れ、構造をそろえる。cherry-pick はそのまま通るが、保守のブランチに約 1 万行の移動が入り、「大きい修正は main で 1 週使ってから」の扱いになる。

## Outcomes & Retrospective

2026-12-23 に完了した。PR は 4 本（#2395〜#2398）で、Issue #2059 は閉じた。

- できたこと: 本体は 359 行（定数・プロパティ・`__get`・`__call`・`__construct`・`loadExtension`）になり、336 メソッドが 11 本のトレイトに分かれた。全段階で `signatures`・`bodies` に差は無い。
- 1.3.3J のコードと DB に PR 4 のコードを上書きし、`php evo.php migrate` で上げた。古いトレイトは消え、`migrate:status` は 49 applied・0 pending、2 回目は変化なし、`verify-upgrade` も通った。消せない権限のときの知らせは確かめていない（既存の `removeRetiredFiles()` の処理をそのまま使う）。
- 学び: docs の直しをメソッドの名前で探したため、ファイルの名前だけを書いた説明が古いまま残った。自己レビューで見つけて直した。自己レビューは PR 1〜3 を出したあとになった。
- 表側のトップと 404 の応答の中央値（50 回）は、main が 4.7 / 4.8 ms、分けたあとが 4.6 / 4.9 ms で、差は揺れの範囲（OPcache が有効な検証環境）。

## Context and Orientation

`DocumentParser` は、公開側の表示と管理画面の両方で使う中心のクラス。グローバルの `$modx`（`evo()` で取る）の正体で、スニペット・プラグイン・管理画面のコードが直接メソッドを呼ぶ。

- `manager/includes/document.parser.class.inc.php`: クラスの本体（7,253 行・241 メソッド）。先頭で `initialize.inc.php` などと `traits/document.parser.subparser.trait.php` を `require_once` し、クラスの最初で `use DocumentParserSubParserTrait;` と書く。定数 2 つ、プロパティ（約 100）、`__get`・`__call`・`__construct`・`loadExtension` と、要求の処理から道具までのメソッドが同居している。
- `manager/includes/traits/document.parser.subparser.trait.php`: 今あるただ 1 つのトレイト（3,367 行・95 メソッド）。末尾で `if (!class_exists('SubParser'))` の中に `@deprecated` の `SubParser` クラスを定義している。この計画で消す。
- 本体を読む入口: `index.php:158`、`manager/index.php:38`、`manager/includes/cli/bootstrap.php:74`（`php evo.php` が `new DocumentParser` する）、`install/` の 4 ファイル、`manager/media/browser/evo/` の 2 ファイル、`assets/plugins/tinymce7/` の 2 ファイルなど。どれも本体のファイルだけを読むので、トレイトの `require_once` を本体の先頭に足せば足りる（オートローダーは無い）。
- 移したあとの本体に残るもの: 定数、プロパティ、`__get`・`__call`・`__construct`・`loadExtension`（約 900 行の見込み）。

DocumentParser の処理への影響: `executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()` を含むほぼすべてのメソッドが、置かれるファイルだけ変わる。呼ぶ順・処理・シグネチャ・可視性は変えない。キャッシュの作り・鍵・無効化の条件も変わらない。

用語:

- トレイト (trait): PHP の言語の機能。`trait 名前 { メソッド }` と書いたものを、クラスの中で `use 名前;` と書くと、そのメソッドがクラス自身のメソッドとして働く。
- Reflection: PHP が持つ、クラスのメソッドの一覧や引数を実行中に調べる仕組み（`ReflectionClass`）。
- 段階 0 の基準の一覧: 移す前のメソッドの「シグネチャ」「本文のハッシュ」「置き場所」と、2 ファイルの行の並べ替え。移したあとに同じものを作って比べる。
- スニペット・チャンク・TV（テンプレート変数）・プラグイン: サイトの部品。スニペットは PHP のコード片、チャンクは HTML の断片、TV は文書に付ける追加の項目、プラグインはイベントで動く PHP。

## Plan of Work

方針は「処理を変えず、メソッドを移すだけ」。段階ごとに新しいトレイトのファイルを 1 本（段階 3 は 2 本）作り、対応表のメソッドを本体と subparser から、直前のコメント（doc コメントと `//` のコメント）ごと切り取って貼る。書き換えない。本体には `require_once` と `use` を 1 行ずつ足す。PR 1 の最初にだけ、`recDebugInfo()` の判定を直す 1 コミットを置く（Decision Log）。

新しいファイルの決まり（今の subparser に合わせる）:

- 置き場所: `manager/includes/traits/`
- ファイル名: `document.parser.<責務>.trait.php`（例: `document.parser.tv.trait.php`）
- トレイト名: `DocumentParser<責務>Trait`（例: `DocumentParserTvTrait`。`url-alias` は `DocumentParserUrlAliasTrait`）
- 中身: `<?php`、空行、`trait DocumentParser<責務>Trait`、`{`、メソッド、`}`。名前空間と `use` の宣言は書かない。メソッドの並びは、本体から来たものを本体での順に、続けて subparser から来たものを subparser での順に（下の表の並び）
- 本体の先頭: 今の `require_once(__DIR__ . '/traits/document.parser.subparser.trait.php');` の下に、段階の順で `require_once(__DIR__ . '/traits/document.parser.<責務>.trait.php');` を足す。クラスの `use DocumentParserSubParserTrait;` の下に `use DocumentParser<責務>Trait;` を 1 行ずつ足す

### 対応表（置き場所の正本。`56c690f0c` で作り直した）

「本体」は `document.parser.class.inc.php`、「sub」は subparser のトレイト。並びは今のファイルの中の順。数はメソッドの数と、移す行の合計（メソッドの宣言から閉じ括弧まで）。

1. 段階 1 `document.parser.tv.trait.php` — `DocumentParserTvTrait`（36・約 1,270 行）
   本体: columnNames, getTemplateVar, getTemplateVars, getTemplateVarOutput, tvProcessor
   sub: ProcessTVCommand, splitTVCommand, getExtention, decodeParamValue, parseInput, getUnixtimeFromDateString, renderFormElement, rendarFormText, rendarFormTextarea, rendarFormUrl, rendarFormDate, rendarFormSelect, rendarFormCheckbox, rendarFormRadio, rendarFormImage, rendarFormFile, rendarFormHidden, rendarFormCustom, custom_tv_tpl, ParseInputOptions, splitOption, isSelected, resolveBindFilePath, resolveBindDirPath, isBindDeniedPath, getBindDenyDirs, findBindFile, atBind, atBindFile, atBindUrl, atBindInclude

2. 段階 2 `document.parser.log-error.trait.php` — `DocumentParserLogErrorTrait`（11・約 735 行）
   本体: addLogEntry, phpError
   sub: sendmail, isHtmlMail, rotate_log, addLog, logEvent, messageQuit, recDebugInfo, get_backtrace, normalizeLogMessage

3. 段階 3 `document.parser.utility.trait.php` — `DocumentParserUtilityTrait`（受け皿。41・約 780 行）
   本体: join, getMicroTime, isBackend, isFrontend, toDateFormat, toTimeStamp, parseDateInput, mb_strftime, getFullTableName, getManagerPath, stripTags, nicesize, ensureDir, saveToFile, setBaseTime, isInt, htmlspecialchars, hsc, newFilePermissions, newFolderPermissions, newPermissions, move_uploaded_file, sanitizeUploadedFilename, sanitizeFilename, resizeImage, server, server_var, session, session_var, global_var, html_tag, real_ip
   sub: getMimeType, loadLexicon, isLanguageCode, languageFile, getLexicon, readLexiconFile, resolveSitePath, resolvePathUnderRoot, resolveFileUnderDir

   段階 3 `document.parser.misc.trait.php` — `DocumentParserMiscTrait`（受け皿・将来の非推奨の候補。10・約 75 行）
   本体: dbConnect, dbQuery, recordCount, fetchRow, affectedRows, insertId, dbClose, putChunk
   sub: snapshot, getVersionData

4. 段階 4 `document.parser.url-alias.trait.php` — `DocumentParserUrlAliasTrait`（20・約 700 行）
   本体: getAliasListing, aliasPathUnderParent, aliasPathBelow, setAliasListingByParent, getParentID, setParentIDByParent, getUltimateParentId, _getReferenceListing, makeUrl, friendlyUrlSuffix, rewriteUrls, makeLinkTagUrl, isLinkTagAfterPath, stripAlias, getIdFromAlias, getIdFromUrl, friendlyUrlUsesId, undeletedDocumentId, getIdFromUriPath
   sub: setAliasListing

5. 段階 5 `document.parser.document-tree.trait.php` — `DocumentParserDocumentTreeTrait`（26・約 1,005 行）
   本体: getDocumentObject, getParentIds, hasChildren, getSiblingIds, getSiblings, getChildIds, collectChildIds, buildChildIds, getDocuments, getDocument, getField, getPageInfo, getParent, doc, get_docfield_type
   sub: getDocumentChildrenTVars, getDocumentChildrenTVarOutput, getAllChildren, getActiveChildren, getDocumentChildren, previewDraftPolicy, storePreviewDraft, loadPreviewDraft, purgePreviewDrafts, updateDraft, setdocumentMap

6. 段階 6 `document.parser.element-exec.trait.php` — `DocumentParserElementExecTrait`（36・約 985 行）
   本体: evalPlugin, castBooleanParams, evalSnippet, lastElementError, resolveErrorReportingLevel, enterErrorContext, leaveErrorContext, shouldProcessBufferedError, processBufferedError, handleElementThrowable, evalSnippets, enterSnippet, leaveSnippet, runSnippet, _get_snip_result, getParamsFromString, _getSplitPosition, _split_snip_call, _getSnippetObject, setSnippetCache, getPluginCache, removeAllEventListener, invokeEvent, getPluginCode, getPluginProperties, setPluginCache, runtimeProperties, refuseElement, elementRow, parseProperties, addSnippet, addChunk
   sub: getSnippetId, getSnippetName, addEventListener, removeEventListener

7. 段階 7 `document.parser.tag-parse.trait.php` — `DocumentParserTagParseTrait`（58・約 1,470 行）
   本体: breakTagDelimiters, getTagsFromContent, _getTagsFromContent, escaped_content, mergeDocumentContent, splitKeyAndFilter, getReadableValue, _contextValue, inheritDocId, mergeSettingsContent, withExpansion, insertedValue, forgetInsertedValues, insertedTrailTo, withCachedSnippetTags, preprocessPass, withoutConditionalTagsContent, parsableTags, reportExpansionCycle, resetExpansions, noteExpansionCrossing, withChunkExpansion, mergeChunkContent, mergePlaceholderContent, mergeCommentedTagsContent, ignoreCommentedTagsContent, escapeLiteralTagsContent, mergeConditionalTagsContent, _prepareCTag, _parseCTagCMD, mergeBenchmarkContent, _getSGVar, breakTagDelimitersRecursive, splitRawModifier, isSuperGlobalAccessor, superGlobalName, matchSuperGlobal, fetchSuperGlobalValue, convertBracketToDot, getSuperGlobalSource, parseDocumentSource, getChunk, hasChunk, _return_chunk_value, parseChunk, parseText, parseList, ph, setPh, getPlaceholder, setPlaceholder, toPlaceholders, toPlaceholder, applyFilter, addFilter, cleanUpMODXTags, parsePlaceholder
   sub: mergeInlineFilter

8. 段階 8 `document.parser.request-response.trait.php` — `DocumentParserRequestResponseTrait`（49・約 1,280 行）
   本体: isPreviewRequest, hasPreviewParam, hasPreviewDraftParam, executeParser, useDocCacheForQuery, treatRequestUri, removeTrackingParameters, getDocumentIdentifier, _treatAliasPath, getRequestQ, sanitizeVars, setUaType, genQsHash, prepareResponse, _getTemplateCode, mergeScripts, normalizeSiteStartUrl, outputContent, RecoveryEscapedTags, _getEscapedTags, parseNonCachedSnippets, postProcess, logPostProcessThrowable, normalizeTraceFrames, sanitize_gpc, flattenToString, get_static_pages, checkSiteStatus, mergeRegisteredClientScripts, mergeRegisteredClientStartupScripts, getRegisteredClientScripts, getRegisteredClientStartupScripts, gotoSetup, reload, output
   sub: sendRedirect, sendForward, sendUnavailablePage, isNotFoundResponse, exitIfErrorPageFailed, sendErrorPage, sendUnauthorizedPage, regClientCSS, regClientScript, regClientStartupHTMLBlock, regClientHTMLBlock, regClientStartupScript, webAlertAndQuit, getPreviewObject

9. 段階 9 `document.parser.auth-user.trait.php` — `DocumentParserAuthUserTrait`（24・約 550 行）
   本体: token_auth, rememberLogin, recordLoginAttempt, isLoggedIn, getUserFromName, checkSession, verifyBearerToken, getAuthorizationHeader, revokeBearerToken, saveBearerToken, hasPermission, managerBypassesDocumentGroups, getLoginUserID, getUserDocGroups, getDocGroups, changePassword
   sub: changeWebUserPassword, checkPermissions, isMemberOfWebGroup, getWebUserInfo, getUserInfo, getLoginUserName, getLoginUserType, genTokenString

10. 段階 10 `document.parser.cache-config.trait.php` — `DocumentParserCacheConfigTrait`（25・約 650 行）
    本体: saveDBCache, getDBCache, purgeDBCache, getSiteCache, setSiteCache, loadSettingsIfEmpty, defaultSettings, isTimezoneName, applySiteTimezone, getSettings, getWebUserSettings, getUserConfig, getCache, updatePublishStatus, getConfig, config, systemConfig, setConfig, saveConfig, conf_var
    sub: clearCache, setCacheRefreshTime, setOption, getOption, regOption

本体に残す: `__get`, `__call`, `__construct`, `loadExtension`。合計 336 + 4 = 340（`fa7b7ca74` の全メソッド）。

PR の base で、この表に無いメソッドが増えていたら（段階 0 の `placement` で見つける）、決まり (2)・(3) で置き場所を決め、表と Decision Log に足してから移す。表にあって base に無いメソッドは、表から消して Surprises に書く。

### PR と段階

- PR 1（`Refs #2059`、ブランチ `refactor/2059-parser-traits-1`、base main）: 下ごしらえのコミット、段階 1・2・3
- PR 2（`Refs #2059`、ブランチ `refactor/2059-parser-traits-2`）: 段階 4・5・6
- PR 3（`Refs #2059`、ブランチ `refactor/2059-parser-traits-3`）: 段階 7・8
- PR 4（`Closes #2059`、ブランチ `refactor/2059-parser-traits-4`）: 段階 9・10・11（`AGENTS.md`・`architecture.md` の DocumentParser の記述もここで直す）

段階の順は、依存の少ない小さな責務から始め、本丸の `tag-parse`・`request-response` を PR 3 にまとめ、#1893 と重なる `auth-user`・`cache-config` を最後に回す。1 段階 = 1 コミット。

## Concrete Steps

以下、リポジトリ（作業ツリー）のルートで実行する。`<work>` はリポジトリの外の作業用ディレクトリ（例: `~/work/evo-2059`）。PHP はホストのものを使わず、`php:7.4-cli`（下限）の公式イメージで動かす。

### 準備: 比べる道具（PR ごとに 1 回）

`<work>/parser-methods.php` を次の内容で作る。`DocumentParser` を読み込んで、3 つの一覧のどれかを出す。

    <?php
    // php parser-methods.php <リポジトリのルート> <signatures|bodies|placement>
    // signatures: 全メソッドのシグネチャ（可視性・static・参照返し・名前・引数・既定値・戻り値の型）
    // bodies    : 「メソッド名<TAB>doc コメントと本文の行の sha1」。移しただけなら変わらない
    // placement : 「メソッド名<TAB>置き場所（DocumentParser かトレイト名）」。2 か所にあれば DUPLICATE の行を足す
    $root = rtrim($argv[1], '/');
    $mode = $argv[2] ?? 'signatures';
    define('MODX_API_MODE', true);
    define('MODX_BASE_PATH', $root . '/');
    define('MODX_BASE_URL', '/');
    define('MODX_SITE_URL', 'http://localhost/');
    require $root . '/manager/includes/document.parser.class.inc.php';
    $class = new ReflectionClass('DocumentParser');
    $typeName = function (ReflectionType $t) {
        return ($t->allowsNull() && $t->getName() !== 'mixed' ? '?' : '') . $t->getName();
    };
    $lines = [];
    if ($mode === 'signatures') {
        foreach ($class->getMethods() as $m) {
            $params = [];
            foreach ($m->getParameters() as $p) {
                $params[] = ($p->hasType() ? $typeName($p->getType()) . ' ' : '')
                    . ($p->isPassedByReference() ? '&' : '') . ($p->isVariadic() ? '...' : '')
                    . '$' . $p->getName()
                    . ($p->isDefaultValueAvailable() ? ' = ' . json_encode($p->getDefaultValue()) : '');
            }
            $lines[] = implode(' ', Reflection::getModifierNames($m->getModifiers())) . ' '
                . ($m->returnsReference() ? '&' : '') . $m->getName()
                . '(' . implode(', ', $params) . ')'
                . ($m->hasReturnType() ? ': ' . $typeName($m->getReturnType()) : '');
        }
    } elseif ($mode === 'bodies') {
        foreach ($class->getMethods() as $m) {
            $src = file($m->getFileName());
            $body = implode('', array_slice($src, $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));
            $lines[] = $m->getName() . "\t" . sha1((string)$m->getDocComment() . "\n" . $body);
        }
    } else {
        $seen = [];
        foreach ($class->getMethods() as $m) {
            if ($m->getFileName() === $class->getFileName()) {
                $seen[$m->getName()][] = 'DocumentParser';
            }
        }
        foreach ($class->getTraits() as $trait) {
            foreach ($trait->getMethods() as $m) {
                $seen[$m->getName()][] = $trait->getName();
            }
        }
        foreach ($seen as $name => $where) {
            $lines[] = $name . "\t" . implode(',', $where);
            if (count($where) > 1) {
                $lines[] = 'DUPLICATE ' . $name;
            }
        }
    }
    sort($lines);
    echo implode("\n", $lines), "\n";

一覧を出すコマンド（`<label>` は `before` か `after`）:

    for mode in signatures bodies placement; do
      docker run --rm -v "$PWD":/app:ro -v <work>:/w php:7.4-cli \
        php -d display_errors=stderr /w/parser-methods.php /app $mode > <work>/$mode-<label>.txt
    done
    cat manager/includes/document.parser.class.inc.php manager/includes/traits/*.php \
      | sed -e 's/[[:space:]]*$//' -e '/^$/d' | sort > <work>/lines-<label>.txt

期待: 標準エラーに何も出ず、`signatures` と `bodies` は同じ行数（`56c690f0c` では 336 行）。`placement` に `DUPLICATE` が無い。`56c690f0c` での `signatures` の sha1 は参考に `<work>` に残しておく。

検証環境は `.claude/skills/adaptive-validation-runner/references/environment.md` の「起動からスモークテストまで」で立て、サンプルサイトを入れておく（`setup-site.js --sample --editor`）。コンテナの名前は `evo-validate-app`（`EVO_VALIDATE_NAME` を変えたらそれに合わせる）。

作業用の巡回のスクリプト `<work>/patrol.js`（リポジトリに入れない）を作る。`lib.js` の `login()` で管理画面に入り、次の URL を開いて、HTTP のステータスと、本文に `Fatal error`・`Parse error`・`Warning:`・`Deprecated:`・`MODX Parse Error` が無いことを確かめ、1 行ずつ `PASS`/`FAIL` を出す。

- 表側: `/`（200）、トップの本文にある同じサイトのリンクを最大 20 件（200）、`/no-such-page-2059`（404）
- 管理画面: `index.php?a=2`（ダッシュボード）、`a=3&id=1`（文書の情報）、`a=27&id=1`（文書の編集。TV の入力欄）、`a=120`（文書の一覧）、`a=114`（システムログ）、`a=17`（グローバル設定）、`a=70`（予約の一覧）

実行は `NODE_PATH=<work>/pw/node_modules node <work>/patrol.js`。スクリプトの先頭で `require('<リポジトリのルート>/.github/validation/lib')` を読む。

### 下ごしらえ（PR 1 の最初のコミット）

1. 編集: `manager/includes/traits/document.parser.subparser.trait.php` の `recDebugInfo()` の `strpos(array_get($v, 'file', ''), 'document.parser.class.inc.php') !== false` を、本体とパーサーのトレイトの両方に当たる判定にする（Decision Log）。
2. 確かめ: `php -l`（7.4）。`$modx->debug` を立てる設定は無いので、検証環境に `OnWebPageInit` で `evo()->debug = true;` とするだけの一時のプラグインを作り、表側のトップを 1 回開く。`php evo.php log:tail --lines=3 --json` の、題名が `Debug log` の記録の `backtrace` に、本体から呼んだ `DBAPI` などの行の `file` が出ない（main と同じ）。確かめたらプラグインを消す。
3. コミット: `refactor(parser): デバッグ情報のバックトレースで、パーサーのトレイトから呼ぶ行もファイル名を省く`

### 段階 0: 基準の一覧（PR ごとに、その PR の base の上で。下ごしらえのある PR 1 はそのコミットのあと）

1. 準備の一覧を `<label>` = `before` で出す。
2. `cut -f1 <work>/placement-before.txt` を上の対応表と突き合わせ、表に無いメソッド・表にあって無いメソッドを Decision Log・Surprises に書き、表を直す（計画のファイルの変更なので、その PR の最初のコミットに含める）。
3. 検証環境で `node .github/validation/tag-regression.js` と `NODE_PATH=<work>/pw/node_modules node .github/validation/smoke.js` と `patrol.js` を流し、すべて通ることを確かめる（base で通らないものがあれば、分割の前の問題として切り分ける）。

### 段階 1〜10 の共通の手順（段階ごとに繰り返す）

1. 編集: `manager/includes/traits/document.parser.<責務>.trait.php` を作り、対応表のその段階のメソッドを、直前の doc コメントと `//` のコメントごと切り取って貼る。インデント（スペース 4 つ）を含め、1 文字も書き換えない。
2. 編集: `manager/includes/document.parser.class.inc.php` の先頭に `require_once`、クラスの最初に `use` を足す（Plan of Work の決まり）。
3. 構文: 新しいファイルと本体と subparser を `docker run --rm -v "$PWD":/app:ro php:7.4-cli php -l /app/<パス>` で確かめる。検証環境（PHP 8.4）でも `docker exec -w /var/www/html evo-validate-app php -l <パス>`。期待: すべて `No syntax errors detected`。
4. 一覧の比較: 準備の一覧を `<label>` = `after` で出し、比べる。

       diff <work>/signatures-before.txt <work>/signatures-after.txt
       diff <work>/bodies-before.txt <work>/bodies-after.txt
       diff <work>/lines-before.txt <work>/lines-after.txt
       grep -c DUPLICATE <work>/placement-after.txt
       grep -P '\tDocumentParser<責務>Trait$' <work>/placement-after.txt | cut -f1 | sort > <work>/moved.txt

   期待: `signatures` と `bodies` は差が無い（可視性・引数・本文・doc コメントが移す前と同じ）。`lines` の差は、足した行（`> <?php`、`> trait DocumentParser<責務>Trait`、`> {`、`> }`、`> use DocumentParser<責務>Trait;`、`> require_once(__DIR__ . '/traits/document.parser.<責務>.trait.php');`）だけ。`DUPLICATE` は 0。`moved.txt` は、対応表のその段階のメソッド名を並べ替えたものと一致する。

5. 置き場所の参照: その段階で移したメソッドの名前で、docs とコードのコメントの古い置き場所を探し、移した先のファイルに直す。

       grep -rnE "document\.parser\.(class\.inc|subparser\.trait)\.php" AGENTS.md assets/docs .claude/skills .codex/skills manager assets/plugins/tinymce7/js \
         --include=*.md --include=*.php --include=*.js | grep -E "<移したメソッド名を | でつないだもの>"

   期待: 移したメソッドの置き場所を本体・subparser と書いた行が残らない（`.agent/plans/` の過去の計画は直さない）。

6. リポジトリの lint（CI と同じもの）:

       docker run --rm -v "$PWD":/app:ro -w /app php:7.4-cli php .github/scripts/security-lint.php
       docker run --rm -v "$PWD":/app:ro -w /app php:7.4-cli php .github/scripts/doc-ref-lint.php

   期待: どちらも `0 violations`。security-lint は `manager/includes/` の下を見るので、移したコードの行末の `// security-lint: ignore` もそのまま効く。

7. 全体の起動と画面: コードを替えてから 3 秒待ち（OPcache が古いファイルを返すため。`lib.js` の `waitForCodeReload()` と同じ理由）、検証環境で次を流す。

       docker exec -w /var/www/html evo-validate-app php evo.php help
       docker exec -w /var/www/html evo-validate-app php evo.php health:check
       NODE_PATH=<work>/pw/node_modules node .github/validation/smoke.js
       node .github/validation/tag-regression.js
       NODE_PATH=<work>/pw/node_modules node <work>/patrol.js
       docker exec -w /var/www/html evo-validate-app php evo.php log:tail --level=error --lines=20

   期待: `help` がコマンドの一覧を出す（`new DocumentParser` ができた）。`health:check` が段階 0 と同じ結果。`smoke.js`・`tag-regression.js`（`testing.md` の決まりで、パーサーを変える PR は手元で流す）・`patrol.js` がすべて `PASS`、終了コード 0。システムログの error が段階 0 から増えていない。下の段階ごとの確かめも行う。

8. コミット（Artifacts and Notes のメッセージ）。次の段階へ。

### 段階ごとの確かめ（共通の手順 7 に足す）

- 段階 1 `tv`: `patrol.js` の `a=27&id=1` で TV の入力欄が描かれる。サンプルサイトに TV が無ければ、管理画面で種類の違う TV（テキスト・日付・チェックボックス・画像）を 1 つずつ作ってテンプレートに割り当て、編集画面で欄が出ること、`@FILE` の束縛の値が表側に出ることを見る。
- 段階 2 `log-error`: `smoke.js` のメールの確認（`sendmail()`）が通る。`a=114` にログが並ぶ。存在しないスニペットを呼ぶ文書を開いたあと `php evo.php log:tail --lines=5` に記録が増える。
- 段階 3 `utility`・`misc`: 管理画面が日本語で出る（`getLexicon()`）。ファイルピッカーで画像を 1 つ上げられる（`move_uploaded_file()`・`newFilePermissions()`）。
- 段階 4 `url-alias`: `patrol.js` のリンクの巡回（フレンドリー URL の解決と `[~id~]` の書き換え）。`tag-regression.js` のリンクのタグのケース。
- 段階 5 `document-tree`: 管理画面のツリーが開く。文書の編集画面の「プレビュー」で、保存していない本文が出る（`storePreviewDraft()`・`loadPreviewDraft()`）。`tag-regression.js` の Ditto のケース。予約の採用（`updateDraft()`）は `assets/docs/drafts.md` の手順で 1 件。
- 段階 6 `element-exec`: `tag-regression.js` のスニペット・eForm のケース。文書を保存して、`OnDocFormSave` などのプラグインが動く（サンプルのプラグインの出力やログで見る）。
- 段階 7 `tag-parse`: `tag-regression.js` の全ケース（循環・修飾子・条件分岐・プレースホルダー）。
- 段階 8 `request-response`: `patrol.js` の 404、非公開の文書の未認可のページ、ウェブリンクの文書の転送、表側の 2 回目の取得（ページキャッシュ）。`tag-regression.js` の `cached` の比較。
- 段階 9 `auth-user`: 管理画面のログアウト（`a=8`）とログイン、権限の弱いユーザー（`setup-site.js --editor` のもの）で権限の無い画面が断られる、HTML 出力（`a=83`。Bearer トークンの発行・照合・取り消し）。#1893 の PR 2 が入っていれば、その計画の段階 3 の自動のログインの確かめを 1 つ。
- 段階 10 `cache-config`: 「サイトをリフレッシュ」（`a=26`）と `php evo.php cache:clear` のあと表側が出る。グローバル設定を 1 つ変えて保存し、`[(設定名)]` の出力が変わる。

### 段階 11: subparser のトレイトを消し、片付ける

1. 段階 10 のあと、`manager/includes/traits/document.parser.subparser.trait.php` にメソッドが残っていないことを確かめる（`placement-after.txt` に `DocumentParserSubParserTrait` が無い）。
2. 削除: そのファイル（末尾の `SubParser` クラスごと）。編集: 本体からその `require_once` と `use DocumentParserSubParserTrait;` を消す。`loadExtension()` の `case 'subparser':` は残す。
3. 上書きで更新したサイトの片付け: `manager/includes/retired_files.class.inc.php` の `groups()` に、`dir` = `manager/includes/traits/`、`files` = `document.parser.subparser.trait.php` の組を足し（名前は `parser_subparser_trait_2059` など）、`manager/includes/migrations/<日時>_remove_parser_subparser_trait.php` で `$m->removeRetiredFiles('<その名前>')` を呼ぶ（`20261126_120000_remove_old_file_browser.php` と同じ形。`assets/docs/migrations.md` の「ファイル」）。
4. docs: `assets/docs/deprecations.md` の「1.4 で消した・変えたもの」に `SubParser` クラスと subparser のトレイトのファイルを消したことを書く（代わり: `evo()` のメソッドをそのまま呼ぶ）。共通の手順 5 の grep で、`document.parser.subparser.trait.php` を指す行が `.agent/plans/` 以外に残っていないこと。
5. 確かめ: 共通の手順 3・6・7。加えて、

       grep -rn "DocumentParserSubParserTrait" --include=*.php .
       ls manager/includes/traits/

   期待: grep は何も出ない。`traits/` に 11 本のファイルだけがある。`loadExtension('SubParser')` が `true` を返す（`docker exec -w /var/www/html evo-validate-app php -r "define('MODX_API_MODE', true); include 'index.php'; var_dump(evo()->loadExtension('SubParser'));"`）。

6. アップデートの確かめ: `references/upgrade-fixtures.md`（adaptive-validation-runner スキル）の「古い版のコードから上げる」で main の 1 つ前のコードから上げ、`php evo.php migrate:status` が新しいマイグレーションを済みにし、`manager/includes/traits/document.parser.subparser.trait.php` が消えている。消せない権限にしたときは、システムログと設定の確認の画面に出る。
7. 応答の時間: 段階 0（PR 1 の base）と段階 11 のあとで、表側のトップを `curl -s -o /dev/null -w '%{time_total}\n'` で 50 回取り、中央値の差が揺れの範囲（数 ms）に収まる。
8. 単体テスト（`assets/docs/testing.md` の「実行」）:

       docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit

   期待: 段階 0 と同じ数のテストが通る（パーサーのテストは無いが、`tests/bootstrap.php` が読むファイルが壊れていないことを見る）。PR 1〜3 でも PR を出す前に 1 回流す。

### PR を出す

PR ごとに、最後の段階の確かめのあと、`.github/codex-pr-rules.md` に従ってタイトルと本文を書く。本文の `確認手順` には、段階 0 と最後の段階の `signatures`・`bodies` の差が無いこと（行数）、`lines` の差が足した行だけであること、`smoke.js`・`tag-regression.js`・`patrol.js`・PHPUnit の結果を書く。レビューの案内として `git diff --color-moved=dimmed-zebra --color-moved-ws=allow-indentation-change origin/main...` を添える。PR 1〜3 は紐づけないブランチを `git push origin HEAD:refs/heads/refactor/2059-parser-traits-<n>` で作って出す。

## Validation and Acceptance

PR 4 のマージで、次がすべて見えれば完了。

1. `manager/includes/traits/` にトレイトが 11 本あり、`document.parser.subparser.trait.php` が無い。本体は定数・プロパティ・`__get`・`__call`・`__construct`・`loadExtension` だけ（359 行）。
2. PR 1 の段階 0 から PR 4 の段階 11 まで、各 PR の `signatures` と `bodies` の差が無い（メソッドの集合・可視性・引数・本文が分ける前と同じ。PR の間に main で変わったメソッドは、その PR の base の一覧で比べている）。`placement` の `DUPLICATE` が 0。
3. `php evo.php help` がコマンドの一覧を出し、`smoke.js`・`tag-regression.js`・`patrol.js` がすべて通る。
4. 公開側のトップ・フレンドリー URL のページ・404、管理画面のログイン・ダッシュボード・文書の編集（TV の欄）・システムログ・グローバル設定が、分ける前と同じに動く。
5. 1.3 の版から上げたサイトで、残っていた `document.parser.subparser.trait.php` がアップデートで消える。
6. `loadExtension('SubParser')` を呼ぶ古いプラグインがそのまま動く（`true` が返る）。

満たしたら、実装と検証の完了を告げ、本人の確認を取ってから `.agent/PLANS.md` の「完了処理プロトコル」（#2059 が閉じたことの確認、`archive/` への移動）を行う。

## Idempotence and Recovery

- 段階ごとに 1 コミットなので、問題があれば `git revert <コミット>`（push 前なら、そのコミットを作り直す）で戻せる。移しただけなので、戻してやり直しても DB やキャッシュに何も残らない。
- 途中で止めたときの現在地: `ls manager/includes/traits/` で作ったトレイトを数え、Progress と突き合わせる。`<work>` の `before` の一覧が消えていたら、その PR の base のコミットを別の作業ツリー（`git worktree add <work>/base <base のコミット>`）に出して、準備のコマンドを `/app` をそこに向けて流せば作り直せる。
- main が進んでから再開するときは、ブランチを main に積み直し（衝突は本体の先頭の `require_once`・`use` の並びだけの見込み）、段階 0 からやり直す。積み直しで main 側の直しが移す前のメソッドに入っていたら、その直しを移した先のメソッドへ当て、`bodies` の比較は積み直したあとの base で取り直す。
- マイグレーション（段階 11）は、消すファイルが無ければ何もしない。2 回流しても同じ。

## Artifacts and Notes

- Issue: #2059
- PR: PR 1 は #2395、PR 2 は #2396、PR 3 は #2397、PR 4 は #2398
- ブランチ: `refactor/2059-parser-traits`（`gh issue develop` で Issue に紐づけ済み。計画の最初の記録だけに使った）。PR 1〜4 は紐づけないブランチ `refactor/2059-parser-traits-1`〜`-4`
- 対象: `manager/includes/document.parser.class.inc.php`、`manager/includes/traits/`（`document.parser.subparser.trait.php` は消す）、`manager/includes/retired_files.class.inc.php`、`manager/includes/migrations/`
- 直す docs: `AGENTS.md`（DocumentParser の節）、`assets/docs/architecture.md`、`drafts.md`、`password-policy.md`、`permissions.md`、`core-issues.md`、`testing.md`、`deprecations.md`
- 検証の道具: `.github/validation/smoke.js`・`tag-regression.js`・`lib.js`、`.github/scripts/security-lint.php`・`doc-ref-lint.php`、`tests/`（PHPUnit）、作業用の `<work>/parser-methods.php`・`<work>/patrol.js`
- 関係する計画: #1893 `.agent/plans/2026-12-17-remember-login-token.md`（ブランチ `feat/1893-remember-login-token`。PR 1 は #2291）
- 想定するコミット:
  - 下ごしらえ: `refactor(parser): デバッグ情報のバックトレースで、パーサーのトレイトから呼ぶ行もファイル名を省く`
  - 段階 1: `refactor(parser): TV の処理を DocumentParserTvTrait に移す`
  - 段階 2: `refactor(parser): ログとエラーの処理を DocumentParserLogErrorTrait に移す`
  - 段階 3: `refactor(parser): 汎用の道具を DocumentParserUtilityTrait と DocumentParserMiscTrait に移す`
  - 段階 4: `refactor(parser): URL と別名の処理を DocumentParserUrlAliasTrait に移す`
  - 段階 5: `refactor(parser): 文書の取得と文書の木を DocumentParserDocumentTreeTrait に移す`
  - 段階 6: `refactor(parser): 要素の実行を DocumentParserElementExecTrait に移す`
  - 段階 7: `refactor(parser): タグの解析を DocumentParserTagParseTrait に移す`
  - 段階 8: `refactor(parser): 要求と応答の処理を DocumentParserRequestResponseTrait に移す`
  - 段階 9: `refactor(parser): 認証と利用者の処理を DocumentParserAuthUserTrait に移す`
  - 段階 10: `refactor(parser): キャッシュと設定の処理を DocumentParserCacheConfigTrait に移す`
  - 段階 11: `refactor(parser): subparser のトレイトを消し、上書きで更新したサイトからも消す`

## Interfaces and Dependencies

- 外に見えるのは `$modx`（`evo()`）の public メソッドで、名前・シグネチャ・処理は変えない。スニペット・プラグイン・モジュール・管理画面からの呼び出しはそのまま動く。`DocumentParser` を継承するコードも、メソッドの集合が同じなので影響しない。
- 変わるもの: PHP のエラーの画面やシステムログに出るファイル名と行番号（移した先のトレイトのファイルになる）。`SubParser` クラスが無くなる（本人の判断）。
- トレイトの読み込みは本体の先頭の `require_once`（オートローダーは無い）。extenders（`DBAPI`・`ManagerAPI` など）の仕組みは変えない。
- 依存（GitHub の blocked by には載せない。順の条件）: PR 1〜3 は #2291 のあと、PR 4 は #1893 の PR 2 のあと。#2074 は PR 3 のあと。
- 動作要件の下限（PHP 7.4）: トレイトに定数・`readonly`・列挙を使わない。比べる道具も `php:7.4-cli` で動かす。

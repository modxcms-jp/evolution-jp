# ExecPlan: エレメントの削除をゴミ箱にし、戻せるようにする

## Purpose / Big Picture

エレメント（テンプレート・テンプレート変数（TV）・チャンク・スニペット・プラグイン・モジュール）を削除しても、すぐには失われず、ゴミ箱の画面か、削除の直後の知らせの「元に戻す」から戻せるようにする。間違えて消したエレメントを、スナップショット全体を復元せずに取り返せる。

用語:

- **ゴミ箱へ移す**: エレメントの行と関連の行を、元のテーブルからゴミ箱用のテーブルへ移すこと。元のテーブルからは消える
- **戻す**: ゴミ箱の行を、同じ ID で元のテーブルへ書き戻すこと
- **完全に消す**: ゴミ箱の行を消すこと。戻せない
- **関連の行**: エレメントの ID を持つほかのテーブルの行。`EvoElementTypes` の `relations` が定義する（プラグインのイベント、TV の割り当て・値・文書グループの制限、テンプレートの TV の割り当て、モジュールの依存・グループ）

## Progress

- [x] (2026-12-28) 今のコードの調査と、置き場所・消す時期・同梱のエレメントの扱いの決定
- [x] (2026-12-28) 計画の作成
- [x] (2026-12-28) M1: ゴミ箱のテーブルと `EvoElementTrash`、削除の入口の切り替え
- [x] (2026-12-28) M2: ゴミ箱の画面（a=149）、戻す・完全に消す・空にする（a=150）
- [x] (2026-12-28) M3: 知らせの「元に戻す」（控えは `EvoUndoStore` に共通化）
- [ ] M4: アップデートでの同梱のエレメントの扱い

## Surprises & Discoveries

- 削除の処理は、すでに `ManagerAPI::deleteElement()`（`manager/includes/extenders/ex_managerapi.php`）の 1 か所にまとまっている。呼ぶのは、編集画面の削除（`manager/processors/element/delete_element.processor.php`）、一覧のまとめての操作（`EvoElementOperation::run()`）、設定の確認の TemplateSwitcher の削除（`manager/includes/mutate_settings.ajax.php`）の 3 つ
- エレメントのテーブルを読む所は本体と同梱の拡張で約 60 か所あり、ほとんどが生の SQL
- 削除したエレメントを指す、ほかのモジュールの依存（`site_module_depobj.resource`）は、今も消えずに残る。ID が変わらなければ、戻したときに結びつきも元に戻る
- `site_tmplvar_templates` は、テンプレートと TV の両方の `relations` に入っている。テンプレートと TV を両方ゴミ箱へ入れると、割り当ての行は先に入れた側だけが持つ
- エレメントのテーブルの名前の列に UNIQUE は無い。重複は保存の処理が確かめている
- MySQL 5.7 の InnoDB は、再起動のあとに AUTO_INCREMENT を最大の ID から数え直す。末尾の ID のエレメントを消して再起動すると、同じ ID が新しいエレメントに付くことがある
- アップデーターは、マイグレーションより前の DB でエレメントの見立て（`EvoElementInstaller::plan()`）を作る。初めて 1.4 に上げるサイトでは、その時点でゴミ箱のテーブルが無い

- 開発中の `main` のサイトは、`settings_version` が同じで未適用のマイグレーションも無いとアップデート待ちにならず、2 つのテーブルが作られない。そのあいだ、削除は失敗して元の行が残る
- 利用を絞る関連（`site_tmplvar_access`・`site_module_access`）は、1 件も行が無いと全員に開く。相手が無くなった行を落とすだけでは、戻したエレメントが開いてしまう
- テストで ID を 99900 番台に明示して行を作ると、そのあとの自動採番も 99900 番台になる。検証の DB で、後片付け（ID の範囲で削除）に手で作った行が巻き込まれた
- 狭い幅では、右上の操作ボタンの帯が画面の見出しに重なる。ゴミ箱の画面は「ゴミ箱を空にする」を帯に置かず、表の上の行に置いた（今見ている種類だけを空にすることも分かる）
- エレメントツリーは、POST の応答の画面が種類ごとの一覧なら行と「ゴミ箱 (件数)」を取り直すので、「元に戻す」のための追加の読み直しは要らなかった

## Decision Log

- **置き場所はゴミ箱用のテーブル**（2026-12-28、本人）: 元のテーブルの行は「今使えるもの」だけ、という決まりを保つ。2026-12-20 の計画（ブランチ `feat/2327-element-trash`、未 push）は、元のテーブルに削除の印の列を足す案を推奨していたが、約 60 か所の読み取りすべてに条件が要り、1 か所の漏れで削除したプラグインが動く。リソースは、ゴミ箱に入れてもツリーの元の場所に見せるので印の列が合うが、エレメントに要るのは一覧・戻す・完全に消すだけ
- **完全に消すのは手だけ**（2026-12-28、本人）: 日数での自動の削除は入れない
- **ゴミ箱にある同梱のエレメントは、アップデートで入れ直さない**（2026-12-28、本人）: オプション画面に「ゴミ箱にあります」と示してチェックを外しておき、チェックを入れたときだけ、戻してから更新する。完全に消したものは、今と同じく入り直す
- **名前はふさがない**: ゴミ箱と同じ名前のエレメントを新しく作れる。そのあいだは戻せず、理由を示して止める。別名で戻すことはしない（名前で呼ぶタグが、気づかないうちに外れるため）。同じ名前の確かめは、保存と同じ `ManagerAPI::elementNameExists()` を使う。プラグインは、今の保存と同じく、有効なものどうしだけを重複とみなす
- **ID が使われていたら戻さない**: 別の ID では戻さない。モジュールの依存などの結びつきが、別のエレメントを指すため
- **関連の行は 1 行ずつ持つ**: 値の多い TV では数千行になる。1 つの JSON に固めると、1 回の SQL の大きさの上限（`max_allowed_packet`）に当たりうる
- **行の中身は JSON で持つ**: 6 種類の元のテーブルと同じ形の控えのテーブルを 6 組作ると、列を足すたびに 2 か所を直すことになる。戻すときは、今ある列だけを書き、増えた列は既定値に任せる。列の名前や意味を変えるマイグレーションは、ゴミ箱の行も直す（`assets/docs/migrations.md` に決まりとして書く）
- **関連の行の相手が完全に無くなっていたら、その行だけ戻さない**: 例は、TV の値のリソースが完全に消えていた場合。相手がゴミ箱にあるときは書き戻す（使う側は JOIN で引くので、相手が戻るまで効かない）。戻さなかった件数は知らせに出す
- **利用を絞る行が 1 件も戻らないときは、相手が 0 の行を残す**: 0 はどのグループにも許さない値（`ManagerAPI::TMPLVAR_ACCESS_NO_GROUP` と同じ扱い。文書グループの削除と同じく、全員に開かない）。定義は `target` の `restricts`
- **完全に消すときは、相手を戻して書いた行も消す**: テンプレートと TV の片方を戻すと、ゴミ箱にあるもう片方を指す割り当ての行が元の表に書かれる。`purge()` は、同じ ID のエレメントが元の表にもゴミ箱にも無ければ、その行を消す
- **無い ID の削除は何も変えない**: `deleteElement()` は今までどおり true とイベントを返すが、関連の行には触れない（ゴミ箱のエレメントを指す行を消さないため）
- **親のテンプレートは、子を一緒に選んだまとめての削除なら断らない**（`EvoElementOperation::templateParents()`）
- **削除のイベントは、ゴミ箱へ移すときに今と同じ順で出す**: `OnBeforeSnipFormDelete`・`OnSnipFormDelete` など。元のテーブルから行が消える時点は今と同じ。戻す・完全に消すのイベントは足さない（使う人がいない）
- **権限は種類ごとの削除の権限**: 今も削除の権限で完全に消せるので、できることが増えるロールは無い
- **使用中の確かめは今のまま**: リソースが使っているテンプレートと既定のテンプレートは、ゴミ箱へ移せない。加えて、ほかのテンプレートの親になっているテンプレートも断る（今は消せて、子を使うページの外枠が消える）。値のある TV の確認は残し、文を「値もゴミ箱へ移します」に直す。戻すまで公開側に値が出なくなるため
- **親のテンプレートは定義の `parent_field` で扱う**: 親がゴミ箱にある子は戻さず、親が完全に消えていれば親なし（0）で戻す。まとめて戻すときは親を先にする（`EvoElementTrash::restoreOrder()`）
- **完全に消すログは、種類ごとの削除の番号で書く**: 戻すのは a=150 の番号（ダッシュボードの「最近の操作」で「復元」になる）。完全な削除を同じ番号にすると「復元」と出るため
- **知らせの「元に戻す」は a=150 の `op=undo`**: 戻す処理・権限・CSRF・記録をゴミ箱の画面と 1 つにする。控えはゴミ箱の行の id だけで、種類は URL の `type` を権限の確かめに使い、違う種類の行は「ゴミ箱に無い」になる
- **一部が戻せないときは、戻せるものを戻す**: ゴミ箱の画面の「元に戻す」と同じ（リソースの「元に戻す」の、全件を確かめてから戻す形にはしない）
- **編集画面の削除の知らせは一覧と同じ文**: これまで知らせの無かった編集画面の削除にも「1 件の〜を削除しました。」を出す。設定の確認の TemplateSwitcher の削除には付けない

## Outcomes & Retrospective

## Context and Orientation

削除の入口は `manager/index.php` の a=21（テンプレート）・303（TV）・25（スニペット）・80（チャンク）・104（プラグイン）・110（モジュール）と、一覧からの a=144。どれも `ManagerAPI::deleteElement($type, $id)` を呼ぶ。この関数は、削除の前のイベント、本体の行の削除、`relations` の行の削除、削除の後のイベントを順に行う。権限・編集中の確かめ・キャッシュの消去・管理操作ログは、呼び出し側が受け持つ。

種類ごとの違い（テーブル・名前の列・権限・イベント・関連）は `EvoElementTypes`（`manager/includes/element_types.class.inc.php`）にある。まとめての操作は `EvoElementOperation`（`manager/includes/element_operation.class.inc.php`）、種類ごとの一覧は `EvoElementList`、左のエレメントの木は `ElementTreeView`。

リソースの「元に戻す」は `EvoDocumentUndo`（`manager/includes/document_undo.class.inc.php`）と a=145。戻す情報をセッションに置き、ブラウザには 1 回だけ使える番号だけを渡す。知らせの部品の決まりは `assets/docs/manager-notice.md`。

公開側の処理（`executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()`）は変えない。元のテーブルから行が消えるので、公開側から見た動きは今の削除と同じになる。キャッシュは、ゴミ箱へ移したあとと戻したあとに `evo()->clearCache()` で消す。

## Plan of Work

処理を新しいクラス `EvoElementTrash` に集め、`deleteElement()` はそれを呼ぶ入口にする。画面・知らせ・アップデーターは、このクラスだけを使う。PR はマイルストーンごとに分け、M1〜M3 を積んで、そろってからマージする。M1 だけを入れると、戻す画面の無いままゴミ箱に溜まるため。

テーブルは 2 つ。

    element_trash
      id          int(10) AUTO_INCREMENT 主キー
      type        varchar(20)   EvoElementTypes のキー
      element_id  int(10)       元の ID
      name        varchar(50)   一覧と重複の表示に使う名前
      data        longtext      元の行（JSON）
      deletedon   int(20)
      deletedby   int(10)
      KEY (type, element_id)
    element_trash_relations
      id          int(10) AUTO_INCREMENT 主キー
      trash_id    int(10)
      table_name  varchar(64)   接頭辞なし
      data        longtext      関連の行（JSON）
      KEY (trash_id)

移す・戻すは、トランザクションの中で「書く → 件数を確かめる → 元を消す」の順に行う。どこかで失敗したら取り消して、理由を返す。InnoDB でないテーブルが残るサイトでも、書いてから消す順なので、失われずに二重に残る側へ倒れる。JSON にできない行（文字コードが壊れた値など）があれば、消さずに止める。

## Concrete Steps

**M1: テーブルと `EvoElementTrash`、削除の入口**

1. `manager/includes/setup/create_tables.sql` に 2 つのテーブルを足し、`EvoMigrator::coreTables()` に加える。表を作るマイグレーションは作らない（`assets/docs/migrations.md`）
2. `manager/includes/element_trash.class.inc.php` を作る。`trash()`・`restore()`・`purge()`・`problems()`・`rows()`・`counts()`・`find()` を持つ。exit・出力・リダイレクトはしない
3. `EvoElementTypes` の `relations` に、相手のテーブルと列を表す `target` を足す（例: `site_tmplvar_contentvalues` は `contentid` → `site_content`）。戻すときの相手の確かめは、種類の分岐を書かずにこの定義で行う。`site_module_depobj` の `resource` は `type` の値で相手のテーブルが変わり、今も相手の無い行が残るので、`target` は無し（null）にして、そのまま書き戻す。複合の主キーを持つ関連は、すでに同じ行があれば書かない
4. `ManagerAPI::deleteElement()` を `EvoElementTrash::trash()` の呼び出しにする。イベントの順は変えない
5. テンプレートの親の確かめを `EvoElementOperation` の `CHECKS` に足し、`manager/processors/template/delete_template.processor.php` も同じ判定を使う
6. `manager/includes/backup_manager.class.inc.php` の `contentTables()` には足さない。「コンテンツのみ」はチャンク・テンプレート・TV だけを戻すので、足すとスニペットなどで、ゴミ箱と元のテーブルの時点が食い違う。全体のスナップショットには自動で入る
7. 単体テスト: 関連の行の選り分け、今ある列だけを書く処理、`target` のキーが全部の `relations` にあること（null を含む）

コミットの単位: 「feat(db): エレメントのゴミ箱のテーブルを足す」「feat(core): エレメントの削除をゴミ箱へ移す処理にする」「fix(manager): 親になっているテンプレートの削除を断る」

**M2: ゴミ箱の画面**

1. 画面 a=149（`manager/actions/element/element_trash.static.php`）と、処理 a=150（`manager/processors/element/element_trash.processor.php`）を足す。着手の時点で番号が空いているかを確かめる。a=150 は POST だけを受け、CSRF の対象（`manager/includes/csrf_token.php`）に入れる
2. 種類のタブと件数、表（名前・カテゴリー・削除した日時・削除した人）、「戻す」「完全に消す」「ゴミ箱を空にする」を置く。表は `DataTable`、選択の帯は `EvoListSelection`、確認は `EvoDialog` を使う（`assets/docs/manager-components.md`）。見えるのは、削除の権限を持つ種類だけ
3. 入口は、種類ごとの一覧とモジュール管理の上の「ゴミ箱 (3)」のリンク（0 件なら出さない）と、エレメントの木のメニュー
4. 戻せないときは、エレメントごとに理由を示す（同じ名前がある・ID が使われている・ほかの人が先に戻した）。まとめて戻すときは、戻せるものだけを戻す
5. 管理操作ログに、1 件ごとに ID と名前を書く
6. 言語ファイル（日本語・英語）、`assets/docs/permissions.md`、`assets/docs/method-index.md`、`assets/docs/migrations.md`、`assets/docs/deprecations.md` を直す

コミットの単位: 「feat(manager): エレメントのゴミ箱の画面を足す」「docs: エレメントのゴミ箱の決まりを書く」

**M3: 知らせの「元に戻す」**

1. 控えの出し入れ（`remember()`・`take()`・`putBack()`）を `EvoDocumentUndo` から共通のクラスへ移す。戻す処理は、リソースとエレメントのクラスに残す
2. エレメントの削除（1 件・まとめて）のあとの知らせに「元に戻す」を付ける。控えに持つのはゴミ箱の行の ID だけで、戻す処理は `EvoElementTrash::restore()`
3. `assets/docs/manager-notice.md` を直す

コミットの単位: 「refactor(manager): 元に戻すの控えを共通のクラスに移す」「feat(manager): エレメントの削除に「元に戻す」を付ける」

**M4: アップデートでの同梱のエレメント**

1. `EvoElementInstaller::compare()` は、元のテーブルに無く、ゴミ箱に同じ種類・名前があれば `user_trashed` を返す。ゴミ箱のテーブルが無いとき（初めて 1.4 に上げるとき）は `new` のまま
2. `EvoSetup::selectedByDefault()` で `user_trashed` を外す。CLI のアップデートも同じ判定を通ることを確かめる
3. `install/actions/options.php` に「ゴミ箱にあります」を出し、選ばれたら戻してから更新する。同じ名前のものがゴミ箱に 2 つ以上あれば、いちばん新しいものを戻す
4. `assets/docs/element-manifest.md` を直す

コミットの単位: 「feat(install): ゴミ箱にある同梱のエレメントを、アップデートで入れ直さない」

## Validation and Acceptance

Docker の検証環境で、次を確かめる（`adaptive-validation-runner` スキル）。DB は標準の MariaDB と、動作要件の下限の MySQL 5.7 の両方で行う。

- 6 種類それぞれを削除すると、一覧・公開側から消え、ゴミ箱に出る。戻すと、行の全部の列と関連の行が、削除の前と一致する（前後の SELECT を diff で比べる）
- プラグインを戻すと、同じイベントと実行順で動く。TV を戻すと、リソースに入力した値が公開側に出る
- 値が 1 万件ある TV を削除して戻せる。かかった時間を記録する
- ゴミ箱と同じ名前のチャンクを作ると保存でき、古いほうの「戻す」は理由を示して止まる。新しいほうの名前を変えると戻せる
- ID が使われているときに、理由を示して止まる
- テンプレートと TV を、両方の順で削除し、両方の順で戻しても、割り当てが元どおりになる
- TV の値のリソースを完全に消してから TV を戻すと、残りの値だけが戻り、戻さなかった件数が知らせに出る
- 途中で SQL を失敗させると、元のテーブルにエレメントが残る
- 削除の権限が無いロールでは、ゴミ箱の画面・処理が断る。GET での処理は 405、CSRF のトークンが無ければ断る
- 削除のあとの「元に戻す」で戻る。2 回目は何も変わらない
- 同梱のスニペットをゴミ箱に入れてアップデートすると、入り直さない。チェックを入れると戻って更新される。1.3.x からのアップデートも通る
- 新規インストールと、アップデートした既存のサイトで、テーブルの形が一致する

各マイルストーンの終わりに、PHPUnit（PHP 7.4）、`.github/scripts/` の lint、`.github/validation/smoke.js` を通す。

## Idempotence and Recovery

テーブルは `create_tables.sql` の `CREATE TABLE IF NOT EXISTS` が作るので、流し直せる。M1〜M3 は積んだ PR のままにし、そろうまで `main` に入れない。途中でやめるときは、PR を閉じれば `main` は今の動きのまま。検証の DB は、始める前にスナップショットを取る。

## Artifacts and Notes

- Issue: #2327
- 計画のブランチ: `docs/2327-element-trash-plan`
- 前の計画: ブランチ `feat/2327-element-trash` の `9fecdcb8a`（ローカルだけ。印の列の案）
- 関係する Issue: #2289（リソースの「元に戻す」、済み）、#2328（エレメントをツリーに載せる。残りはこの Issue の完了を待つ）、#586（エレメントの正本をファイルへ移す）

サイトに影響すること（`assets/docs/deprecations.md` とリリースノートに書く）:

- `manager()->deleteElement()` は、完全に消す代わりにゴミ箱へ移す。元のテーブルから行が消えるのは同じなので、テーブルを直接読むコードには影響しない
- 削除したエレメントの中身が、完全に消すまで DB に残る。全体のスナップショットにも入る
- ゴミ箱にある同梱のエレメントは、アップデートで戻らなくなる
- ほかのテンプレートの親になっているテンプレートは、削除できなくなる

## Interfaces and Dependencies

`EvoElementTrash`（すべて static）:

- `trash(string $type, int $id): ?int` — ゴミ箱へ移して、ゴミ箱の行の id を返す（行が無ければ 0、失敗は null）。イベントは出さない（`deleteElement()` が出す）
- `problems(int[] $trashIds): array` — 戻せない理由。空なら戻せる
- `restore(int $trashId): array` — 戻す。戻したエレメントの種類・ID・名前と、戻さなかった関連の行の件数を返す
- `purge(int[] $trashIds): bool` — 完全に消す
- `rows()`・`counts()`・`find(string $type, string $name)` — 画面とアップデーターが使う読み取り

権限・CSRF・キャッシュの消去・管理操作ログは、今の削除と同じく呼び出し側が受け持つ。外部のライブラリは足さない。

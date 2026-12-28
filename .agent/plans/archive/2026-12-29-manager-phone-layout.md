# ExecPlan: 管理画面を、スマートフォンでは内容の閲覧と編集を優先する形にする

## Purpose / Big Picture

画面の幅が 640px 未満のとき、縦の帯・枠と余白・折り返したタブとボタン列が占めている場所を、内容の閲覧と編集に回す。PC の表示は変えない。

## Progress

- [x] (2026-12-28) M1: ヘッダーのボタンで、縦の帯とサイドバーをまとめて開け閉めする
- [x] (2026-12-28) M2: 枠線・角の丸み・背景を減らし、左右の余白を 1 重にする
- [x] (2026-12-28) M3: 見出しと操作ボタンを 1 行にまとめ、使う回数の少ない操作をメニューに入れる
- [x] (2026-12-28) M4: タブを下線の見た目にし、1 段に入らないときはタブの一覧のメニューで切り替える

## Surprises & Discoveries

- 管理画面には、本文のすべての `<select>` に「未保存」の印を付ける処理（`header.inc.php`）と、フォームの中の入力欄をまとめて押せなくする処理（`element-readonly.js`）がある。タブの切り替えに `<select>` を足すと巻き込まれる
- 共通のメニューは、document まで届いたクリックで閉じる。ボタンのクリックから `openItems()` を呼ぶと、開いた直後に閉じるので、`bindItemsButton()` を足した

## Decision Log

- 2026-12-28（本人）: PR を段階ごとに積み、すべて重ねた状態を見てから、マージするかを決める。合わなければ段階ごとに取り消せるようにする
- 2026-12-28（AI）: 対象は画面の幅 640px 未満で、PC の細いウィンドウも含める。判定が 1 つで済み、ウィンドウを細くして確かめられる。端末の種類では分けない
- 2026-12-28（AI）: 幅の判定は `sidebar.js` の `phoneQuery` が持ち、`body` に `is-phone` を付ける。サイドバーを出さないので本文の幅は画面の幅と同じになり、本文の幅で決める `is-narrow`（`shell.js` の `NARROW_PANE`、640px）も同時に当たる
- 2026-12-28（AI）: 余白だけを詰めた前回の案（#2506 の中で取り消した）は、枠と見出しの帯が残って箱が端に貼り付いて見えた。枠・背景・余白を一緒に外す
- 2026-12-28（AI）: タブの切り替えは、`<select>` でなくボタンと共通のメニューにする。上の「Surprises」の 1 つめの理由による
- 2026-12-28（AI）: 「キャンセル」も、1 行に入らないときは「…」に入れる。ヘッダーのボタンとホームからも、ほかの画面へ移れるため

## Outcomes & Retrospective

- 4 段階を PR #2509〜#2512 に積み、全部を見てからマージした
- 幅 402px と 360px の各 106 画面で、横のはみ出し・部品の重なり・JS のエラーは無かった。幅 1280px と 800px の見た目は、変更前と同じだった（違いは時刻や件数など動く値だけ）
- 計画と違えた点: タブの切り替えは `<select>` でなく、ボタンと共通のメニューにした。`<select>` は「未保存」の判定と読み取り専用の処理に巻き込まれるため
- 残り: 実機での確認はしていない

## Context and Orientation

管理画面のシェルは `manager/actions/header.inc.php` が描く。ヘッダーは `manager/frames/menu.php`、縦の帯（アクティビティバー）は `manager/frames/activity_bar.php`、サイドバーの開閉は `manager/media/script/sidebar.js`、配置は `manager/media/style/common/shell.css`。本文は `#mainPane`、右上の操作ボタンは `#actions`、タブは `manager/media/script/tabpane.js`。狭い幅の規則は `manager/media/style/common/narrow.css` に集める（`assets/docs/manager-narrow.md`）。

## Plan of Work

どの段階も、今ある部品に `is-phone` のときの見え方を足す。画面ごとの CSS と、スマートフォン専用の HTML は作らない。操作ボタンとタブは、元の要素を押す形にして、処理を複製しない（ManagerManager・QuickManager などが元の要素に手を加えるため）。

## Concrete Steps

- M1: `menu.php`・`sidebar.js`・`shell.css`・`topmenu.css`・`tree.css`。幅 402px で、帯が消えて本文が画面の幅になり、ヘッダーのボタンで画面の 88% の板が開き、外側を押すと閉じる
- M2: `narrow.css`。同じ幅で、入力欄が画面の端から 12px の所に並び、囲む枠が無い
- M3: `shell.js`・`action-buttons.css`・`shell.css`。見出しと「更新」と「…」が 1 行に並ぶ
- M4: `tabpane.js`・`tabs.css`。システム設定ではタブの一覧を開くボタン、投稿画面では下線のタブになる

## Validation and Acceptance

段階ごとに、幅 360px・402px で全画面の横のはみ出しが無いこと、内容が始まる位置が上がること、幅 1280px の画面写真が変わらないことを確かめる。最後に、RevoStyle を除く 6 テーマの見た目とスモークを確かめる。

## Idempotence and Recovery

DB は変えない。段階ごとにブランチと PR を分けて積む。取り消すときは、上の段階の PR から順に戻す。

## Artifacts and Notes

- Issue: #2508
- ブランチ: `feat/2508-phone-menu`（M1）、`feat/2508-phone-flat`（M2）、`feat/2508-phone-actions`（M3）、`feat/2508-phone-tabs`（M4）

## Interfaces and Dependencies

`body.is-phone` は管理画面の中だけで使う。言語キー `sidebar` を足す。

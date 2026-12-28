# ExecPlan: 管理画面を狭い幅でも崩れず使えるようにする

## Purpose / Big Picture

タブレットやウィンドウの分割で本文が狭くなっても、管理画面の表とフォームが画面の外へはみ出さず、読めて操作できるようにする。

## Progress

- [x] (2026-12-28) 着手前の計測（全画面 × 幅 1280・768・480・375）
- [x] (2026-12-28) M1: 本文の幅の判定（`is-narrow`）と、フォームの行の縦積み
- [x] (2026-12-28) M2: 一覧の表（`DataTable`）のカード表示と、手書きの表の枠の中の横スクロール
- [x] (2026-12-28) M3: ファイルマネージャーのリスト表示の 2 段表示
- [x] (2026-12-28) M4: 文書とスモークの検査、全画面の計測のやり直し

## Surprises & Discoveries

- 幅 768px（本文 710px）ではみ出すのは、カテゴリー一覧・バックアップ・システム情報の詳細・phpinfo だけ。480px（本文 422px）では、設定の画面・ユーザーの編集・多くの一覧がはみ出し、フォームの見出しの列は 22〜50px まで縮む
- 原因はフォームの行の部品（`EvoFieldRow`）と一覧の表の部品（`DataTable`）にほぼ集まっていて、画面ごとの手当ては少ない

- `theme-base.css` の `thead { height: 18px !important }` は `@layer` の中の `!important` なので、層の外から上書きできない。広い幅では中身の高さに負けて効いていなかったので消した（全画面の画像の比較で、幅 1280px と 800px の表示は変わらない）
- phpinfo の画面は、枠の `div.phpinfoReport` を出力バッファの中で出していたため、本文の抜き出しで枠ごと消え、見た目の指定が効いていなかった。枠を外で出すように直した

## Decision Log

- 2026-12-28（本人の提案）: 一覧の表とファイルマネージャーのリストは、狭いとき 1 件ずつのカードで見せる。代替案の「優先度の低い列を隠す」は、隠した値を見る手段が無くなる
- 2026-12-28（AI）: 縦に数値を見比べる手書きの表（バックアップ、システム情報のテーブル一覧など）はカードにせず、枠の中だけを横にスクロールさせる
- 2026-12-28（AI）: 画面全体の判定は、`shell.js` が `#mainPane` の幅を測って付ける class `is-narrow`（640px 未満）にする。ブラウザの幅では、ツリーを広げて本文が狭い場合を拾えない。`#mainPane` をコンテナクエリの入れ物にすると、版によっては中の `position: fixed`（右上の操作ボタン、エディターの全画面）の基準が本文に変わるので使わない。自分の枠の中で完結する部品（ダッシュボード、ファイルマネージャー）は、これまでどおりコンテナクエリを使う
- 2026-12-28（AI）: カードの値に添える列の名前は、サイト側の表（`DataTableSettings`）には出さない。サイトの HTML を変えないため
- 2026-12-28（AI）: スマートフォンの幅で「一覧でたどる」形（Issue のコメントの 3 つ目）は、この計画に含めない

## Outcomes & Retrospective

- 狭い幅では、フォームの行が縦に積まれ、一覧の表がカードで表示される。PR #2506 でマージした
- 決まりは `assets/docs/manager-narrow.md` にまとめた
- 残り: スマートフォンで余白と枠が何重にも重なる問題は、#2508 に分けた

## Context and Orientation

本文は `#mainPane`。`manager/media/script/shell.js` の `syncActions()` が、本文の幅と右上の操作ボタンの幅を `ResizeObserver` で測っている。幅 1024px 未満ではサイドバーが本文に重なる引き出しになる（`assets/docs/manager-shell.md`）。フォームの行は `manager/media/style/common/field_row.tpl`、表は `manager/includes/controls/data_table.class.php`、共通の CSS は `manager/includes/helpers.php` の一覧の順に読まれる。

## Plan of Work

狭いときの共通の規則は `manager/media/style/common/narrow.css` の 1 か所に集め、`#mainPane.is-narrow` の下に書く。テーマには狭い幅の規則を書かない。`DataTable` は、管理画面の表のセルに列の名前を `data-label` 属性で出し、見出しにする列に class を付ける。CSS がそれを使ってカードにする。

## Concrete Steps

- M1: `shell.js`・`narrow.css`・`helpers.php`。480px で設定の画面を開くと、見出しが欄の上に出て、はみ出しが 0 になる
- M2: `data_table.class.php` と、名前が先頭に無い一覧の列の定義、`bkmanager.static.php`・`sysinfo.static.php`・`phpinfo.static.php`
- M3: `filebrowser.css`
- M4: `assets/docs/manager-narrow.md` を新しく作り、`manager-shell.md`・`data-table.md`・`manager-components.md`・`AGENTS.md` の一覧から参照する。`.github/validation/smoke.js` に検査を足す

## Validation and Acceptance

全画面を幅 1280・1024・768・480・375 で開き、本文が横にスクロールしないこと、1280px の表示が変わらないことを確かめる。一覧はカードのまま、並べ替え・行の選択・右クリックのメニューが使えること。RevoStyle を除く 6 テーマで見る。サイト側の `:datagrid` の HTML が変わらないこと。

## Idempotence and Recovery

DB は変えない。段階ごとにコミットを分け、途中で止まっても前の段階だけで成り立つ。

## Artifacts and Notes

- Issue: #1347
- ブランチ: `feat/1347-narrow-layout`

## Interfaces and Dependencies

`DataTable` の列の定義に `cardTitle`、オプションに `cards` を足す。どちらも省略できる。

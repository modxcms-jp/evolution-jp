# 管理画面の狭い幅の決まり

タブレットやウィンドウの分割で画面が狭いときの、並べ方の決まり。狭い幅でも崩れずに使えることを目指し、スマートフォンでの操作は主な用途にしないが、Galaxy S25 相当（幅 360px）と iPhone 17 相当（幅 402px）で、等倍のまま横にはみ出さずに読めるようにする。

## 幅の境目

| 対象 | 境目 | 決める場所 |
| --- | --- | --- |
| サイドバー（本文に重ねる引き出しにする） | 画面の幅 1024px | `sidebar.js` の `drawerQuery`（`manager-shell.md` の「狭い幅での引き出し」） |
| 右上の操作ボタン（見出しの下に移す） | 見出しの文字とボタンの実際の幅 | `shell.js` の `syncActions()`（`manager-shell.md`） |
| 本文の中の表とフォーム | 本文（`#mainPane`）の幅 640px | `shell.js` の `NARROW_PANE`。狭いあいだ `#mainPane` に `is-narrow` を付ける |
| 自分の枠の中で完結する部品（ダッシュボードのカード、検索、ファイルブラウザ） | 部品の幅 | 部品の CSS の `@container` |

- 本文の幅で決めるのは、ツリーを広げていると、広い画面でも本文が狭くなるため。画面の幅の `@media` を足さない
- 単独で開く画面の `<head>` には `<meta name="viewport" content="width=device-width, initial-scale=1">` を置く。無いと、スマートフォンは約 980px の幅で描いて縮め、狭い幅の規則が効かない。窓を狭めるだけでは気づけないので、ブラウザーの端末の表示（デバイスモード）でも確かめる
- `#mainPane` は `@container` の入れ物にしない。ブラウザーの版によっては、中の `position: fixed`（右上の操作ボタン、エディターの全画面）の基準が画面から本文に変わるため

## 本文が狭いときの並べ方

規則は `manager/media/style/common/narrow.css` の 1 か所に集める。画面ごと・テーマごとに狭い幅の規則を書かない。

| 対象 | 狭いとき | 画面の側ですること |
| --- | --- | --- |
| フォームの行（`EvoFieldRow`、`.settings-table` などの設定の表） | 見出しを欄の上に置く | なし |
| 横の余白（`#mainPane`・`.tab-page`・`.section`・`.sectionBody`） | 枠ごとに重ねず、いちばん外の枠を本文の端まで広げて 8px の 1 重にする。枠の左右の線と角の丸みは消す | なし。箱は `.section > .sectionBody` か `.tab-page` で作る（`theme-spacing.md` の「横の余白」） |
| 一覧の表（`DataTable`） | 1 行を 1 枚のカードにする | ふつうは無し。見出しの列を選ぶときは `cardTitle`（`data-table.md` の「狭い幅のカード」） |
| 縦に数値を見比べる手書きの表（バックアップのテーブル一覧など） | 枠の中だけを横にスクロールさせる | 表を `<div class="table-scroll">` で包む |
| 割り付けに使っている手書きの表 | セルを縦に積む | 表に `class="stack-when-narrow"` を付ける。新しい画面では表で割り付けない |
| 切れ目の無い長い値を出す表 | どこでも折り返す | 表に `class="wrap-anywhere"` を付ける |

`.table-scroll` と `.wrap-anywhere` は、広い幅でも効く。

シェルの外の別ウィンドウ（エレメントセレクターなど、`#mainPane` の無い画面）には、`is-narrow` の規則は効かない。

## ファイルマネージャーのリスト表示

一覧の枠（`.evo-fb-main`）が 652px より狭いとき、1 件を「名前」と「更新日時・種類・サイズ」の 2 段にする（`manager/media/browser/evo/filebrowser.css` の `@container evo-fb-main`）。列の見出しは、並べ替えのボタンとして残す。652px は、列の幅の変数（`--evo-fb-col-*`）と余白の合計から決めた値なので、列を足すときは見直す。

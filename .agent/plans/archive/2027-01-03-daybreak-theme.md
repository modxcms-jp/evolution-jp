# ExecPlan: daisyUI ベースの管理画面テーマ「Daybreak」の試作

## Purpose / Big Picture

部品の見た目を自前で育て続けるより、daisyUI（Tailwind CSS のプラグインの部品集。MIT）に任せたほうが管理画面の実装がシンプルになるかを、テーマを 1 つ試作して、数字と見た目で判断できるようにする。明るさ（ライト・ダーク・OS に合わせる）もここで初めて入れる。

## Progress

- [x] (2027-01-02) M0: ビルドの確認
- [x] (2027-01-02) M1: 配色と橋渡しだけのテーマ。ログイン画面、スタイルガイドの「明るさ」
- [x] (2027-01-02) M2: 設定 `manager_color_scheme` と、ユーザーのメニューの切り替え
- [x] (2027-01-02) M3: スタイルガイドの見本と、チャンクの編集の組み直し
- [x] (2027-01-02) M4: 計測（下の Artifacts）
- [x] (2027-01-02) TinyMCE 7 の枠を、暗い配色では `oxide-dark` にする（本文は明るいまま）
- [x] (2027-01-02) 配色に Corporate（明るい）と Business（暗い）を足す
- [x] (2027-01-02) チャンクの編集を元の HTML に戻す（組み直した形は、Daybreak 以外のテーマでタブや入力欄が崩れるため。組み直した版は e550684b4 にある）
- [x] (2027-01-02) 本人が案 1（daisyUI を標準の部品にする）を選ぶ
- [x] (2027-01-02) 部品の CSS を `common/daisyui.css` に移し、全 8 テーマで描けるようにする
- [x] (2027-01-02) ボタンと、チェックボックス・トグル・ラジオを移す（#2763）
- [x] (2027-01-02) 入力欄・セレクト・説明の吹き出しを移す（#2769）
- [x] (2027-01-02) タブとバッジを移し、タブを全テーマで下線の形にそろえる（#2771）
- [x] (2027-01-02) 表・ページ送り・セクションの形を全テーマでそろえる（#2773）
- [x] (2027-01-02) メニュー・ダイアログ・知らせ・検索パレットの形をそろえ、見本にしか使わない部品を外す（#2775）
- [x] (2027-01-03) 検索の更新日の欄を自前のカレンダーに替え（#2779）、件数と検索の条件をバッジにそろえる（#2781）
- [x] (2027-01-03) 8 本の PR を main に入れる

## Surprises & Discoveries

- daisyUI 5.8.3 の接頭辞の処理は、小数（`89.9999%`）を `89.d-9999%` に壊す。`build.mjs` で直している
- Preflight を読まないと `box-sizing: border-box` が無く、`d-card-body` などが余白のぶんだけはみ出す。部品を広げるときは、`d-*` に限った指定が要る
- daisyUI の入力欄は幅が `clamp(3rem, 20rem, 100%)` で、並べると場所を取る。操作ボタンの中の選択欄などは幅を足す必要がある
- 公式の dark の primary は、文字との対比が 4.13:1。選んでいないタブの文字も 4.5:1 に届かない。配色と `layout.css` で直した
- 狭い幅の操作ボタンの折りたたみ（`shell.js`・`narrow.css`）は `.actionButtons > li` を前提にしている。ボタンを並べるだけの HTML では折りたたまれず、見出しが押しつぶされる
- `#welcomePane` はどの画面にも残っていない。AuroraFlow・SoftSlate・RevoClassic・RevoStyle に、効かない規則が残っている

## Decision Log

- 2027-01-02 / 本人: 配色は daisyUI の light・dark、置き場所はドラフト PR（評価が終わるまで main に入れない）、名前は Daybreak
- 2027-01-02 / 本人: 配色は OS に合わせる・ライト・ダーク・Corporate・Business。Nord・Winter・Silk・Dim・Night・Dracula も試して外した。「OS に合わせる」は light と dark の組のまま
- 2027-01-02 / 本人: 案 1。daisyUI を標準の部品にし、画面を順に移す
- 2027-01-02 / 本人: テーマの個性は配色・背景の模様・地の透け具合。ほかは daisyUI でそろえてよい。トグルも全テーマでそろえる
- 2027-01-02 / AI: HTML に `d-` のクラスを足さず、`@apply` で今のクラスに daisyUI の見た目を付ける。47 の画面と外部のモジュールを書き換えずに済むため
- 2027-01-02 / AI: 既存テーマには daisyUI の値を書き足さず、`common/src/theme-tokens.css` が今の変数から作る。テーマごとに同じ値を 2 重に持たないため
- 2027-01-02 / AI: 作った `style.css` をコミットし、CI で作り直して比べる。利用者と開発環境に Node を求めないため
- 2027-01-02 / AI: 接頭辞 `d-` を付け、Preflight と配置用の Tailwind のクラスは使わない。`h2.tab`・`table.grid` と外部のモジュールを壊さないため
- 2027-01-02 / AI: 行とタブの新しい形は、指定した画面だけで使う（`fieldset`・`data-tab-style="daisyui"`）。当初は共通の部品を一斉に変えて広がりを見る計画だったが、全画面が崩れて比べられなくなるので、対象の画面の数で見積もった

## Outcomes & Retrospective

変数の橋渡しだけ（M1・M2）で、ほとんどの画面が明暗の両方で読めるようになった。HTML の組み直し（M3）は、部品の見た目の CSS を減らせる一方、配置の CSS・狭い幅の対応・既存テーマの対応が新しく要る。次の 3 つから選ぶ。

1. daisyUI を標準の部品にし、画面を順に移す。部品の CSS を `common/` に置き、テーマは値だけを持つ
2. 配色と明るさの仕組みだけ採り、部品は今の共通 CSS を育てる
3. 採用しない（直書きの色の修正だけ残す）

**結果: 本人が 1 を選んだ。** AI の推奨は 2 だった。欲しかった見た目と明暗は M1・M2 でほぼ得られ、既存テーマと外部のプラグインに影響しない。1 は、操作ボタンとセクションを PHP の部品にまとめたあとなら、小さな手間で選び直せる。

2027-01-03 に、土台（#2750）と部品（#2764・#2770・#2772・#2774・#2776・#2780・#2782）がすべて main に入り、#2288 を閉じた。見た目は daisyUI、動きは今の仕組みのままで、画面の HTML はほとんど変えていない。テーマに残したのは、配色・背景の模様・地の透け具合・ログイン画面の飾り。

- 手書きの CSS は 10,114 行から 8,997 行に減った（Daybreak を除く）
- 1 画面が読む CSS は 66.0KB から 72.1KB に増えた（AuroraFlow のダッシュボード、コメント込みの gzip）。始める前より減らす目標には届かなかった
- 操作ボタンの HTML を PHP の部品にまとめる案は、今のクラスに見た目を付ける方法にしたので要らなくなった
- `@apply` は、daisyUI の `.d-btn:is(…)` のように元のクラスに付く規則を写さない。無効なリンク（`a.disabled`）はレビューで気付いて直した

## Context and Orientation

- 部品の素材は `manager/media/style/common/src/`、出力は `manager/media/style/common/daisyui.css`。テーマの素材は `manager/media/style/Daybreak/src/`、出力は `manager/media/style/Daybreak/style.css`。道具は `.github/scripts/build-manager-theme/`
- 変数の契約と明るさの決まりは `assets/docs/theme-variables.md`

## Plan of Work

配色（`src/schemes/`）を `src/bridge.css` で今の変数に渡し、HTML を変えずに全画面へ効かせる。そのうえで 1 画面だけ HTML を daisyUI の部品に組み直し、2 つの進め方の差を測る。

## Concrete Steps

    (cd .github/scripts/build-manager-theme && npm ci --ignore-scripts)
    node .github/scripts/build-manager-theme/build.mjs common
    node .github/scripts/build-manager-theme/build.mjs Daybreak
    node .github/scripts/build-manager-theme/build.mjs Daybreak --check

## Validation and Acceptance

- ユーザーのメニューの「配色」で、ページを読み直さずに明暗が替わり、読み直しても残る。対応しないテーマでは「配色」が出ない
- スタイルガイド（`a=201`）で、共通の部品が選んだテーマの配色で描かれる

## Idempotence and Recovery

ビルドは何度行っても同じ出力になる。採用しないときは、ドラフト PR を閉じる。

## Artifacts and Notes

- Issue: なし（部品を移す作業は段階ごとの Issue に分ける）
- 親の Issue: #2288
- PR: #2750
- ブランチ: `feat/2288-daybreak`

計測（2027-01-02、main の 6be145669 と比較）:

| 測ったこと | 結果 |
| --- | --- |
| 手書きの CSS（`src/`） | 約 300 行（空行を除く）。うち橋渡しが大半。SoftSlate の `style.css` は 428 行・15KB |
| `style.css`（部品を含む試作の時点） | 84KB。配布用に空白を除くと 67KB、zip の中では約 11KB。共通へ移したあとは、`daisyui.css` 70KB（gzip 9.9KB）とテーマ 18KB（3.1KB） |
| 配布 zip | 2,206,765 → 2,223,061 バイト（+16KB） |
| チャンクの編集の HTML（要素の数・深さ・クラスの種類・style 属性） | 111・9・23・9 → 101・7・36・4 |
| チャンクの編集の PHP | 350 → 316 行 |
| プロパティのタブの高さ | 303px → 607px（項目名が欄の上に付くため） |
| 全画面を移すとき消せる見込みの共通 CSS | forms・tables・tabs・sections・action-buttons の計 801 行・34KB（外部が使う古いクラスを残すなら一部だけ） |
| 直す PHP・tpl（`actionButtons`・`sectionBody`・入力欄の直書き） | 62・68・84 ファイル。行の部品を使うのは 22 ファイル |
| 文字の対比 | 明暗それぞれ 9 画面で、測れた文字はすべて 4.5:1 以上（画像やグラデーションの上の文字は測っていない） |
| 暗い配色で残った問題 | 幅 390px のチャンクの編集で操作ボタンと見出しが重なる |

## Interfaces and Dependencies

- `tailwindcss`・`@tailwindcss/cli` 4.3.5、`daisyui` 5.8.3（ビルドのときだけ。版は `package-lock.json` で固定）
- 動作ブラウザーは Chrome 111・Safari 16.4・Firefox 128 以上

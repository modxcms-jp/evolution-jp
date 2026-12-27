# ダッシュボード

管理画面のダッシュボード（a=2、`manager/actions/main/welcome.static.php`）のカードと、画面の差し替えの決まり。使い方の正本は `ManagerDashboard`（`manager/includes/controls/dashboard.class.php`）の docblock。

## カード

標準のカードは `ManagerDashboardCards::register()`（`manager/includes/controls/dashboard_cards.class.php`）の表 1 か所で、並び・置く場所・権限を決める。サイトの状況を見せるカードの中身は `ManagerDashboardSiteCards`（`manager/includes/controls/dashboard_site_cards.class.php`）にある。枠と見出しは `.section`（`theme-variables.md` の「セクション」）をそのまま使う。

足す・直すときの決まり:

- 出すものが無いカードは空を返す。枠ごと出なくなる。「ありません」とだけ書いたカードを出さない
- 権限は、同じ情報を見せる元の画面と同じものを確かめる。リソースの題名・件数は `manager()->visibleDocumentsCondition()` で絞る（文書グループ・許可するリソースの範囲・未公開）
- 中身に入れる値は `hsc()` する。カードはタグの解析の後に差し込むので、`hsc_for_tpl()` は要らない
- 元の画面がある一覧は、少しだけ見せて、続きは元の画面へのリンク（`link`）にする
- 例外と PHP の警告は、そのカードだけを「表示できませんでした」にし、システムログ（source は `Dashboard`）に残す

## グラフ

`ManagerDashboardChart`（`manager/includes/controls/dashboard_chart.class.php`）が PHP で SVG を描く。JS もライブラリも使わない。

- 使い分け: 全体に占める割合は `donut()`、日ごとの件数は `bars()`
- 色は `manager/media/style/common/dashboard.css` の `--chart-*`。主な色（`--color-primary`）と、どのテーマの主な色とも見分けられる色で作ってある。色を足すときは、7 テーマの主な色との組で、色覚の違いでも見分けられることを計算で確かめる
- 色だけに頼らない。割合は凡例に件数を、推移は「数値を表で見る」に同じ数値を出す

## 管理操作ログからの集計

更新の推移・よく使うフォルダー・最近の管理操作は、`EvoManagerLogReader`（`manager/includes/manager_log_reader.class.inc.php`）で読む。`manager_log` を読む SQL をカードに書かない。

- ログは件数の上限（`manager_log_limit`。既定は 2000 件）で古い行から消える。期間の途中からしか残っていなければ、残っている最初の日からを見せ、日数も書く
- 新規の保存はログに ID が残らないので、よく使うフォルダーは、作成者（`createdby`）でも数える
- 「更新の推移」は、管理操作ログの権限（`logs`）が無い利用者には、自分の保存だけを出す

## 画面の差し替え

テンプレートは、次の順で最初に見つかったものを使う。

1. プラグインが `OnManagerWelcomePrerender` で `$modx->event->vars['tpl']` に入れた HTML
2. 設定 `manager_welcome_tpl`（チャンクの名前・サイトの根からのファイルのパス・`@` で始まる指定）
3. テーマの `welcome.tpl`
4. `manager/media/style/common/welcome.tpl`

使えるプレースホルダ:

| プレースホルダ | 中身 |
| --- | --- |
| `[+dashboard+]` | カード全部。1 枚で置いたものは除く |
| `[+dashboard.<名前>+]` | カード 1 枚。出すものが無ければ空 |
| `[+OnManagerWelcomePrerender+]`・`[+OnManagerWelcomeHome+]`・`[+OnManagerWelcomeRender+]` | プラグインの出力。後の 2 つは、テンプレートに置かなければ `[+dashboard+]` の中のカードになる |
| `[+iconNewDoc+]` などのアイコン、`[+tabYourInfo+]`・`[+tabOnlineUser+]` のタブ | カードにする前のダッシュボードの部品（`manager/media/style/common/welcome.php`。テーマの `welcome.php` で置き換えられる）。標準の画面では使わない |

タブ（`[+tabYourInfo+]` など）は、テンプレートが `WebFXTabPane` を `tpPane` の名前で作っていることが前提。

# ダッシュボード

管理画面のダッシュボード（a=2、`manager/actions/main/welcome.static.php`）のカードと、画面の差し替えの決まり。使い方の正本は `ManagerDashboard`（`manager/includes/controls/dashboard.class.php`）の docblock。

## カード

標準のカードは `ManagerDashboardCards::register()`（`manager/includes/controls/dashboard_cards.class.php`）の表 1 か所で、並び・置く場所・権限を決める。枠と見出しは `.section`（`theme-variables.md` の「セクション」）をそのまま使う。

足す・直すときの決まり:

- 出すものが無いカードは空を返す。枠ごと出なくなる。「ありません」とだけ書いたカードを出さない
- 権限は、同じ情報を見せる元の画面と同じものを確かめる。リソースの題名・件数は `manager()->visibleDocumentsCondition()` で絞る（文書グループ・許可するリソースの範囲・未公開）
- 中身に入れる値は `hsc()` する。カードはタグの解析の後に差し込むので、`hsc_for_tpl()` は要らない
- 元の画面がある一覧は、少しだけ見せて、続きは元の画面へのリンク（`link`）にする
- 例外と PHP の警告は、そのカードだけを「表示できませんでした」にし、システムログ（source は `Dashboard`）に残す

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

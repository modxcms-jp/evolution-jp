# ダッシュボード

管理画面のダッシュボード（a=2、`manager/actions/main/welcome.static.php`）のカードと、画面の差し替えの決まり。使い方の正本は `ManagerDashboard`（`manager/includes/controls/dashboard.class.php`）の docblock。

## カード

標準のカードは `ManagerDashboardCards::register()`（`manager/includes/controls/dashboard_cards.class.php`）の表 1 か所で、並び・置く場所・権限を決める。サイトの状況を見せるカードの中身は `ManagerDashboardSiteCards`（`manager/includes/controls/dashboard_site_cards.class.php`）にある。地・枠・影の色は、テーマの `.section` の変数（`theme-variables.md` の「セクション」）から取る。

置く場所（`place`）で優先順位を付ける。

| `place` | 使いどころ |
| --- | --- |
| `bar` | いちばん上の、操作のボタンの行（ショートカット）。枠も見出しも無い。右端に「表示設定」が並ぶ。警告やウェルカムが出入りしても、位置が動かない |
| `top` | その下の全幅。新しいバージョンの知らせ、気づいてほしい警告、初めて使う人への案内（ウェルカム）だけ |
| `main`（既定） | 3 列のカード。はじめの 3 枚は、数字・図・割合の帯で、サイトの様子がひと目で分かるもの。次の 3 枚は一覧 |
| `info` | その下の、補足のカード。自分の情報・システム情報など、毎日は見ないもの |
| `bottom` | いちばん下の全幅 |

- `main` と `info` のカードは、行ごとに高さがそろう。並べる一覧の行数をそろえ（5 行まで）、カードの中に大きな余白を作らない
- 最後の行の余りは、残りのカードで分けて埋める（`manager/media/style/common/dashboard.css` の `.dashboard__cards`）。権限や設定でカードが減っても、片側に空白を残さない
- 開いた直後に見える範囲（幅 1280px・高さ 900px の画面）に、`main` のはじめの 6 枚までを収める
- 長い題名や URL は 1 行に収めて「…」で切り、全体は `title` 属性で見せる
- 見出しの画像（`icon`）は、`manager/media/style/common/images/icons/dashboard/` の 1 色の SVG。テーマの色で塗るので、ファイルの色は使われない
- 画面の題名（`h1`）は、読み上げのために残し、見た目には出さない（`manager/media/style/common/welcome.tpl` の `dashboard-title`）

足す・直すときの決まり:

- 出すものが無いカードは空を返す。枠ごと出なくなる。「ありません」とだけ書いたカードを出さない
- 権限は、同じ情報を見せる元の画面と同じものを確かめる。リソースの題名・件数は `manager()->visibleDocumentsCondition()` で絞る（文書グループ・許可するリソースの範囲・未公開）
- 中身に入れる値は `hsc()` する。カードはタグの解析の後に差し込むので、`hsc_for_tpl()` は要らない
- 元の画面がある一覧は、少しだけ見せて、続きは元の画面へのリンク（`link`）にする
- 例外と PHP の警告は、そのカードだけを「表示できませんでした」にし、システムログ（source は `Dashboard`）に残す

## 表示設定

利用者は「表示設定」で、自分のダッシュボードに出すカードを選べる。隠したカードの名前だけを、個人の設定 `dashboard_hidden`（`user_settings`。`,` 区切り）に保存する。後から増えたカードは、はじめから出る。

- 隠せないカードは `hideable` を `false` にする（題名の無いカードは、はじめから隠せない）。標準ではエラーと設定の警告（`attention`）と、新しいバージョンの知らせ（`update`）だけ（気づけなくなるため）
- 新しいバージョンの知らせは、カードごとではなく行ごとに × で閉じる。閉じたタグを個人の設定 `dashboard_update_closed` に保存し、次のバージョンが出れば再び出る（`online-update.md` の「新しいバージョンの知らせ」）
- `closable` を `true` にすると、見出しに × が付く。隠したあとは「表示設定」から戻せる
- テンプレートに `[+dashboard.<名前>+]` で 1 枚ずつ置いたカードは、選ぶ対象にしない

## プラグインからカードを足す

イベント `OnManagerWelcomePrerender` のプラグインに、変数 `$dashboard`（`ManagerDashboard`）を渡す。`add()` で足すと、標準のカードと同じ枠・権限の扱い・「表示設定」で出る。標準のカードと同じ名前で足すと、置き換わる。

```php
$dashboard->add('orders', [
    'title' => '未対応の注文',
    'allowed' => evo()->hasPermission('exec_module'),
    'link' => ['url' => 'index.php?a=112&id=3', 'label' => '一覧を見る'],
    'body' => function () {
        $count = (int)db()->getValue(db()->select('COUNT(*)', '[+prefix+]my_orders', 'done=0'));
        return $count ? '<p>' . $count . '件あります。</p>' : '';
    },
]);
```

- 名前は、ほかのプラグインと重ならないものにする（英小文字で始め、英小文字・数字・`_`・`-` で書く）
- `update` は本体の新しいバージョンの知らせが使う名前なので、使わない
- `body` は、カードを出すときだけ呼ばれる。集計は `body` の中に書き、隠している人の画面で走らせない
- `body` が返した HTML は、タグとして解析しない。スニペットなどを使うときは `evo()->parseDocumentSource()` を通して返す

## グラフ

`ManagerDashboardChart`（`manager/includes/controls/dashboard_chart.class.php`）が PHP で SVG を描く。JS もライブラリも使わない。

- 推移のグラフの上には、合計の数字を置く
- 使い分け: 全体に占める割合は `donut()`、保存した回数のような日ごとの量は `bars()`
- 色は `manager/media/style/common/dashboard.css` の `--chart-*`。リンクの色（`--color-link`）と、どのテーマのリンクの色とも見分けられる色で作ってある（`--color-primary` は、テーマによって暗く沈むので使わない）。色を足すときは、7 テーマのリンクの色との組で、色覚の違いでも見分けられることを計算で確かめる
- 色だけに頼らない。割合は凡例に件数を、推移は「数値をすべて見る」に同じ数値を出す

## 管理操作ログからの集計

更新の推移・よく使うフォルダー・最近の管理操作は、`EvoManagerLogReader`（`manager/includes/manager_log_reader.class.inc.php`）で読む。`manager_log` を読む SQL をカードに書かない。

- ログは件数の上限（`manager_log_limit`。既定は 2000 件）で古い行から消える。期間の途中からしか残っていなければ、残っている最初の日からを見せ、日数も書く
- 新規の保存はログに ID が残らないので、よく使うフォルダーは、作成者（`createdby`）でも数える
- 「更新の推移」は、管理操作ログの権限（`logs`）が無い利用者には、自分の保存だけを出す

## アクセスの情報

公開側のページの表示回数は、本体では数えない。サイトの HTML に、数えるためのスクリプトなどを足さないため。見せたいサイトは、モジュールやプラグインで集計し、「プラグインからカードを足す」の方法でカードにする。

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

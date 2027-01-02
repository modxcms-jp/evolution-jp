<?php
/**
 * スタイルガイドの見本の本体（a=202）。a=201 の iframe の中に出す。header を通さず、完全な HTML を返す。
 * theme で指定したテーマの CSS で描く（この要求の中だけ設定を差し替える。DB の設定は変わらない）。
 * proposal=1 のときは、目盛りの案（common/foundation-proposal.css）をテーマの後に重ねる。
 * daisyui=1 のときは、daisyUI の部品の見本（styleguide_daisyui.inc.php）を出す。見えるのは、部品を持つテーマ（Daybreak）だけ。
 * 部品のマークアップは、今の画面と同じ書き方にする（今のガタつきがそのまま見えるように）。
 */
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!evo()->hasPermission('settings')) {
    exit;
}
require_once MODX_CORE_PATH . 'settings_form.class.inc.php';

$theme = get_choicevar('theme', array_keys(EvoSettingsForm::themes()), '');
if ($theme !== '') {
    evo()->setConfig('manager_theme', $theme);
    // アイコンの画像（style('icons_*')）も、そのテーマのものにする
    include MODX_MANAGER_PATH . 'media/style/' . $theme . '/style.php';
}
$scheme = get_choicevar('scheme', array_keys(EvoSettingsForm::colorSchemes()), '');
if ($scheme !== '') {
    evo()->setConfig('manager_color_scheme', $scheme);
}
$proposal = get_boolvar('proposal');
// 本文の文字の大きさ（見本の中だけで --font-size-base を差し替える）
$font = get_choicevar('font', ['12', '13', '14'], '');
?>
<!DOCTYPE html>
<html lang="<?= globalv('modx_lang_attribute', 'en') ?>">
<head>
    <meta charset="<?= hsc(evo()->config('modx_charset')) ?>">
    <title><?= lang('styleguide_title') ?></title>
    <?= manager_theme_stylesheets() ?>
    <link rel="stylesheet" href="<?= manager_asset('media/style/common/shell.css') ?>">
    <?php if ($proposal) { ?>
        <link rel="stylesheet" href="<?= manager_asset('media/style/common/foundation-proposal.css') ?>">
    <?php } ?>
    <link rel="stylesheet" href="<?= manager_asset('media/style/common/styleguide.css') ?>">
    <script src="<?= manager_asset('media/script/tabpane.js') ?>"></script>
</head>
<body id="mainpane" class="styleguide-sample<?= $font !== '' ? ' sg-font-' . $font : '' ?>">
<main id="mainPane">
<?php
if (get_boolvar('daisyui')) {
    include __DIR__ . '/styleguide_daisyui.inc.php';
    echo "</main>\n</body>\n</html>";
    return;
}
?>

<h1>見出し 1（h1）: リソースを編集</h1>

<!-- ボタン -->
<h2 class="sg-title">ボタン</h2>
<div id="actions-sample">
    <ul class="actionButtons">
        <li class="primary"><a href="#">更新</a></li>
        <li><a href="#">複製</a></li>
        <li><a href="#">削除</a></li>
        <li><a href="#">キャンセル</a></li>
    </ul>
</div>
<p class="sg-row">
    <button type="button" class="button primary">主ボタン（.button.primary）</button>
    <button type="button" class="button">ボタン（.button）</button>
    <button type="button">素の button</button>
    <input type="submit" value="input[type=submit]">
    <input type="button" value="input[type=button]">
</p>

<!-- 入力欄 -->
<h2 class="sg-title">入力欄</h2>
<p class="sg-row">
    <input type="text" value="text">
    <input type="password" value="password">
    <input type="search" value="search">
    <input type="email" value="mail@example.com">
    <input type="number" value="10">
</p>
<p class="sg-row">
    <select><option>select</option><option>2</option></select>
    <input type="text" class="DatePicker" value="2026/11/14 10:00:00">
    <label><input type="checkbox" checked> checkbox</label>
    <label><input type="radio" name="sg-radio" checked> radio</label>
    <label><input type="radio" name="sg-radio"> radio</label>
</p>
<p class="sg-row">
    <textarea rows="3" cols="40">textarea</textarea>
</p>
<p class="sg-row">
    <input type="search" value="検索欄とボタンを並べる">
    <button type="submit" class="button primary">検索</button>
    <input type="submit" value="送信">
</p>

<!-- 高さの比較 -->
<h2 class="sg-title">高さの比較（本文の文字の大きさから計算した高さ・一段上・今のテーマの値）</h2>
<div class="sectionBody">
    <div class="sg-size-calc">
        <p class="sg-size-caption">計算した高さ（本文の 1 行の高さ ＋ 上下 4px × 2 ＋ 枠 1px × 2 を 4px の目盛りに切り上げ）</p>
        <p class="sg-row">
            <label>ラベル</label>
            <input type="text" value="text">
            <select><option>select</option></select>
            <input type="text" class="DatePicker" value="2026/11/14 10:00:00">
            <input type="search" value="検索欄">
            <button type="submit" class="button primary">検索</button>
            <input type="submit" value="送信">
        </p>
        <div class="form-row">
            <label class="form-label">ファイルの URL</label>
            <div class="form-field">
                <div class="input-group">
                    <span class="input-group-text">http://localhost/</span>
                    <input type="text" value="content/">
                    <button type="button" class="button">リセット</button>
                </div>
                <div class="form-text">上の置き場所を、ブラウザから開くときの URL です。</div>
            </div>
        </div>
    </div>
    <div class="sg-size-up">
        <p class="sg-size-caption">一段上（計算した高さ ＋ 4px）</p>
        <p class="sg-row">
            <label>ラベル</label>
            <input type="text" value="text">
            <select><option>select</option></select>
            <input type="text" class="DatePicker" value="2026/11/14 10:00:00">
            <input type="search" value="検索欄">
            <button type="submit" class="button primary">検索</button>
            <input type="submit" value="送信">
        </p>
        <div class="form-row">
            <label class="form-label">ファイルの URL</label>
            <div class="form-field">
                <div class="input-group">
                    <span class="input-group-text">http://localhost/</span>
                    <input type="text" value="content/">
                    <button type="button" class="button">リセット</button>
                </div>
                <div class="form-text">上の置き場所を、ブラウザから開くときの URL です。</div>
            </div>
        </div>
    </div>
    <div class="sg-size-now">
        <p class="sg-size-caption">今のテーマの値（--control-height）</p>
        <p class="sg-row">
            <label>ラベル</label>
            <input type="text" value="text">
            <select><option>select</option></select>
            <input type="text" class="DatePicker" value="2026/11/14 10:00:00">
            <input type="search" value="検索欄">
            <button type="submit" class="button primary">検索</button>
            <input type="submit" value="送信">
        </p>
        <div class="form-row">
            <label class="form-label">ファイルの URL</label>
            <div class="form-field">
                <div class="input-group">
                    <span class="input-group-text">http://localhost/</span>
                    <input type="text" value="content/">
                    <button type="button" class="button">リセット</button>
                </div>
                <div class="form-text">上の置き場所を、ブラウザから開くときの URL です。</div>
            </div>
        </div>
    </div>
</div>

<!-- ラベルと入力欄の行 -->
<h2 class="sg-title">ラベルと入力欄の行</h2>
<div class="section">
    <div class="sectionHeader">リソース編集の欄（field_row.tpl）</div>
    <div class="sectionBody">
        <?php
        // 実際の投稿画面と同じ関数（mutate_content/functions.php の renderFieldTr()・tooltip()・clearDateButton()）で組み立てる。
        // 画面の組み方を直せば、この見本も同じになる。幅などの規則が同じく当たるよう、投稿画面と同じ form#mutate で包む
        include_once MODX_MANAGER_PATH . 'actions/document/mutate_content/functions.php';
        $help = 'この欄の説明です。';
        $dateNote = hsc(config('datetime_format')) . ' HH:MM:SS';
        ?>
        <form id="mutate" onsubmit="return false;">
        <table>
            <?= renderFieldTr('', 'リソース名', '<input type="text" class="field-fixed-width" value="Home">' . tooltip($help)) ?>
            <?= renderFieldTr('', '公開開始日時', '<input type="text" class="DatePicker imeoff" id="pub_date" value="2026/11/14 10:00:00">' . clearDateButton('pub_date') . tooltip($help), '', $dateNote) ?>
            <?= renderFieldTr('', '公開終了日時', '<input type="text" class="DatePicker imeoff" id="unpub_date" value="">' . clearDateButton('unpub_date') . tooltip($help), '', $dateNote) ?>
            <?= renderFieldTr('', 'リソースタイプ', '<select name="type" class="field-fixed-width"><option>ウェブページ</option><option>ウェブリンク</option></select>' . tooltip($help)) ?>
            <?= renderFieldTr('', 'コンテンツタイプ', '<select name="contentType" class="field-fixed-width"><option>text/html</option></select>' . tooltip($help)) ?>
            <?= renderFieldTr('', '表示の方法', '<select name="content_dispo" class="field-fixed-width"><option>ブラウザ内に通常表示</option></select>' . tooltip($help)) ?>
        </table>
        </form>
    </div>
</div>
<div class="section">
    <div class="sectionHeader">ユーザー編集の表（table.user-edit-table）</div>
    <div class="sectionBody">
        <table class="user-edit-table">
            <?= EvoFieldRow::render([
                'label' => 'ユーザー名',
                'body' => '<input type="text" class="field-fixed-width" value="admin">',
            ]) ?>
            <?= EvoFieldRow::render([
                'label' => 'メールアドレス',
                'body' => '<input type="text" class="field-fixed-width" value="admin@example.com">',
            ]) ?>
        </table>
    </div>
</div>
<div class="section">
    <div class="sectionHeader">システム設定の表（settings_form）</div>
    <div class="sectionBody">
        <h3 class="settings-section">サイト</h3>
        <table class="settings-table">
            <?= EvoFieldRow::render([
                'field' => 'site_name',
                'label' => 'サイト名',
                'body' => '<input type="text" value="My MODX Site"><div class="comment">サイトの名前を入れます。</div>',
            ]) ?>
            <?= EvoFieldRow::render([
                'field' => 'site_status',
                'label' => 'サイトの状態',
                'body' => '<label><input type="radio" name="sg-status" checked> 公開</label> <label><input type="radio" name="sg-status"> 非公開</label>',
            ]) ?>
        </table>
    </div>
</div>

<div class="section">
    <div class="sectionHeader">システム設定のファイルの欄（既定値・リセット・前に付く文字）</div>
    <div class="sectionBody">
        <?php if (!$proposal) { ?>
            <!-- 今の書き方（EvoSettingsForm が EvoFieldRow に渡す縦並びの行。path と、before の付いた text と同じ。
                 既定値に戻すボタンは label_extra。画面では reset.js が、値が既定値と違うときだけ出す） -->
            <div class="settings-screen">
                <?= EvoFieldRow::render([
                    'field' => 'rb_base_dir',
                    'label' => 'ファイルの置き場所',
                    'label_extra' => '<button type="button" class="icon-button setting-reset" title="既定値に戻す" aria-label="既定値に戻す">'
                        . '<svg viewBox="0 0 16 16" width="1em" height="1em" aria-hidden="true" focusable="false">'
                        . '<path d="M6 2.5 2.5 6 6 9.5M2.5 6H9a4 4 0 0 1 0 8H6" fill="none" stroke="currentColor"'
                        . ' stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>',
                    'help' => 'ファイルブラウザで扱うファイルを置く場所です。サーバーの中の位置で書きます。',
                    'body' => '既定値 [(base_path)]content/ (/var/www/html/content/)<br/>
                        <input type="text" name="rb_base_dir" value="[(base_path)]files/" maxlength="255" />',
                    'stacked' => true,
                ]) ?>
                <?= EvoFieldRow::render([
                    'field' => 'rb_base_url',
                    'label' => 'ファイルの URL',
                    'help' => '上の置き場所を、ブラウザから開くときの URL です。',
                    'body' => 'http://localhost/<input type="text" name="rb_base_url" value="content/" maxlength="255" />',
                    'stacked' => true,
                ]) ?>
            </div>
        <?php } else { ?>
            <!-- 案の書き方: 行の部品（ラベルの列と欄の列）、前に付く文字とボタンをつなぐ input-group、説明文の form-text -->
            <div class="form-row">
                <label class="form-label" for="rb_base_dir">ファイルの置き場所</label>
                <div class="form-field">
                    <div class="input-group">
                        <input type="text" name="rb_base_dir" value="[(base_path)]content/" maxlength="255" id="rb_base_dir" />
                        <button type="button" class="button">リセット</button>
                    </div>
                    <div class="form-text">ファイルブラウザで扱うファイルを置く場所です。サーバーの中の位置で書きます。<br>既定値: [(base_path)]content/ (/var/www/html/content/)</div>
                </div>
            </div>
            <div class="form-row">
                <label class="form-label" for="rb_base_url">ファイルの URL</label>
                <div class="form-field">
                    <div class="input-group">
                        <span class="input-group-text">http://localhost/</span>
                        <input type="text" name="rb_base_url" value="content/" maxlength="255" id="rb_base_url" />
                    </div>
                    <div class="form-text">上の置き場所を、ブラウザから開くときの URL です。</div>
                </div>
            </div>
            <div class="form-row">
                <label class="form-label" for="sg_site_name">サイト名</label>
                <div class="form-field">
                    <input type="text" id="sg_site_name" value="My MODX Site" />
                </div>
            </div>
            <div class="form-row is-check">
                <span class="form-label">サイトの状態</span>
                <div class="form-field">
                    <label><input type="radio" name="sg-status2" checked> 公開</label>
                    <label><input type="radio" name="sg-status2"> 非公開</label>
                </div>
            </div>
        <?php } ?>
    </div>
</div>

<!-- タブ -->
<h2 class="sg-title">タブ</h2>
<div class="sectionBody">
    <div class="tab-pane" id="sgTabs">
        <div class="tab-page" id="sgTab1">
            <h2 class="tab">一般</h2>
            <p>タブの中の段落です。</p>
            <div class="section">
                <div class="sectionHeader">タブの中のセクション</div>
                <div class="sectionBody"><p>本体の箱です。</p></div>
            </div>
        </div>
        <div class="tab-page" id="sgTab2">
            <h2 class="tab">ページ設定</h2>
            <p>2 つ目のタブです。</p>
        </div>
    </div>
</div>
<script>
    (function () {
        const pane = new WebFXTabPane(document.getElementById('sgTabs'), false);
        pane.addTabPage(document.getElementById('sgTab1'));
        pane.addTabPage(document.getElementById('sgTab2'));
    })();
</script>

<!-- 表 -->
<h2 class="sg-title">表とページ送り</h2>
<div class="section">
    <div class="sectionBody">
        <table class="grid">
            <thead>
                <tr><th class="is-shrink">ID</th><th>名前</th><th class="is-center">状態</th><th>更新日時</th></tr>
            </thead>
            <tbody>
                <tr><td>1</td><td><a href="#">Home</a></td><td class="is-center">公開</td><td>2026/11/14 10:00</td></tr>
                <tr><td>2</td><td><a href="#">新着情報</a></td><td class="is-center">非公開</td><td>2026/11/13 09:30</td></tr>
                <tr><td>3</td><td><a href="#">お問い合わせ</a></td><td class="is-center">公開</td><td>2026/11/12 18:20</td></tr>
            </tbody>
        </table>
        <div class="pagination">
            <ul>
                <li><a href="#">&laquo;</a></li>
                <li><span>1</span></li>
                <li><a href="#" aria-current="page">2</a></li>
                <li><a href="#">3</a></li>
                <li><a href="#">&raquo;</a></li>
            </ul>
        </div>
    </div>
</div>

<!-- メッセージ -->
<h2 class="sg-title">メッセージ</h2>
<p><span class="success">保存しました（.success）</span></p>
<p><span class="warning">確かめてください（.warning）</span></p>
<p><span class="fail">保存できませんでした（.fail）</span></p>

<!-- 文字 -->
<h2 class="sg-title">文字の大きさ</h2>
<div class="sectionBody">
    <h1>見出し 1（h1）</h1>
    <h2>見出し 2（h2）</h2>
    <h3>見出し 3（h3）</h3>
    <h4>見出し 4（h4）</h4>
    <h5>見出し 5（h5）</h5>
    <h6>見出し 6（h6）</h6>
    <p>本文の段落です。管理画面の多くの説明文はこの大きさで書かれています。</p>
    <p><small>小さい文字（small）です。</small> <span class="comment">補足の文字（.comment）です。</span></p>
</div>

</main>
<script>
    // 入力欄・セレクト・ボタンの横に、測った高さを小さく出す（ガタつきを数字でも見えるようにする）
    window.addEventListener('load', function () {
        const targets = document.querySelectorAll(
            '.sg-row :is(input, select, textarea, button), .actionButtons a, :is(.settings-table, .user-edit-table) :is(input, select), .form-row .input-group'
        );
        targets.forEach(function (el) {
            if (el.type === 'checkbox' || el.type === 'radio') {
                return;
            }
            const badge = document.createElement('span');
            badge.className = 'sg-dim';
            badge.textContent = Math.round(el.getBoundingClientRect().height) + 'px';
            if (el.classList.contains('input-group')) {
                el.append(badge);
            } else {
                el.after(badge);
            }
        });
    });
</script>
</body>
</html>

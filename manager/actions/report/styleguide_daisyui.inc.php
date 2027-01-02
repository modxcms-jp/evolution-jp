<?php
/**
 * スタイルガイドの見本（a=202）の、daisyUI の部品の版。styleguide_sample.static.php と同じ並びで、d- の付くクラスだけで書く
 */
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
?>
<h1>見出し 1（h1）: リソースを編集</h1>

<h2 class="sg-title">ボタン</h2>
<div class="sample-row">
    <button type="button" class="d-btn d-btn-sm d-btn-primary">更新</button>
    <button type="button" class="d-btn d-btn-sm">複製</button>
    <button type="button" class="d-btn d-btn-sm d-btn-error d-btn-outline">削除</button>
    <button type="button" class="d-btn d-btn-sm d-btn-ghost">キャンセル</button>
    <button type="button" class="d-btn d-btn-sm" disabled>押せない</button>
</div>

<h2 class="sg-title">入力欄</h2>
<div class="sample-row">
    <input type="text" class="d-input d-input-sm" value="text">
    <select class="d-select d-select-sm"><option>select</option><option>2</option></select>
    <label><input type="checkbox" class="d-checkbox d-checkbox-sm" checked> checkbox</label>
    <label><input type="radio" class="d-radio d-radio-sm" name="sg-radio" checked> radio</label>
    <label><input type="checkbox" class="d-toggle d-toggle-sm" checked> toggle</label>
</div>
<p><textarea class="d-textarea d-textarea-sm" rows="3">textarea</textarea></p>
<div class="d-join">
    <input type="search" class="d-input d-input-sm d-join-item" value="検索欄とボタンをつなげる">
    <button type="button" class="d-btn d-btn-sm d-btn-primary d-join-item">検索</button>
</div>

<h2 class="sg-title">ラベルと入力欄の行</h2>
<div class="d-card d-card-border d-card-sm editor-card">
    <div class="d-card-body">
        <h3 class="d-card-title">サイト</h3>
        <?= EvoFieldRow::render([
            'fieldset' => true,
            'label' => 'サイト名',
            'body' => '<input type="text" class="d-input d-input-sm" value="My MODX Site">',
            'help' => 'サイトの名前を入れます。',
        ]) ?>
        <?= EvoFieldRow::render([
            'fieldset' => true,
            'label' => 'サイトの状態',
            'body' => '<label><input type="radio" class="d-radio d-radio-sm" name="sg-status" checked> 公開</label>'
                . ' <label><input type="radio" class="d-radio d-radio-sm" name="sg-status"> 非公開</label>',
        ]) ?>
    </div>
</div>

<h2 class="sg-title">タブ</h2>
<div class="d-card d-card-border d-card-sm editor-card">
    <div class="tab-pane d-card-body" id="sgTabs" data-tab-style="daisyui">
        <div class="tab-page" id="sgTab1"><h2 class="tab">一般</h2><p>タブの中の段落です。</p></div>
        <div class="tab-page" id="sgTab2"><h2 class="tab">ページ設定</h2><p>2 つ目のタブです。</p></div>
    </div>
</div>

<h2 class="sg-title">表</h2>
<table class="d-table d-table-sm">
    <thead>
        <tr><th>ID</th><th>名前</th><th>状態</th><th>更新日時</th></tr>
    </thead>
    <tbody>
        <tr><td>1</td><td><a href="#">Home</a></td><td><span class="d-badge d-badge-sm d-badge-success">公開</span></td><td>2026/11/14 10:00</td></tr>
        <tr><td>2</td><td><a href="#">新着情報</a></td><td><span class="d-badge d-badge-sm d-badge-neutral">非公開</span></td><td>2026/11/13 09:30</td></tr>
        <tr><td>3</td><td><a href="#">お問い合わせ</a></td><td><span class="d-badge d-badge-sm d-badge-warning">予約</span></td><td>2026/11/12 18:20</td></tr>
    </tbody>
</table>

<h2 class="sg-title">メッセージ</h2>
<p class="d-alert d-alert-success d-alert-soft">保存しました</p>
<p class="d-alert d-alert-warning d-alert-soft">確かめてください</p>
<p class="d-alert d-alert-error d-alert-soft">保存できませんでした</p>

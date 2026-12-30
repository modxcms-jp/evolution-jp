<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

if (!evo()->hasPermission('save_document')) {
    alert()->setError(3);
    alert()->dumpError();
}

// 保存の画面（新規・更新）以外から来た値は止める。id は、新規なら無くてよいが、送られたなら正の整数で、更新では必須
$mode = EvoFormFlow::postedMode('document');
$postedId = postv('id');
$hasPostedId = $postedId !== null && $postedId !== '' && $postedId !== '0';
if ($mode === '' || ($hasPostedId && !post_intvar('id')) || ($mode === 'edit' && !post_intvar('id'))) {
    alert()->setError(2);
    alert()->dumpError();
}

// 保存の画面で選んだ「保存後」を、次に文書の画面を開いたときの既定として覚える
$afterSave = EvoFormFlow::postedAfterSave();
EvoFormFlow::rememberDocumentAfterSave($afterSave);

require_once MODX_CORE_PATH . 'document_save.class.inc.php';
include_once MODX_CORE_PATH . 'controls/resource_tree.class.php';
// 保存のイベントのプラグインから、編集画面の関数を呼べるようにする
include_once MODX_BASE_PATH . 'manager/actions/document/mutate_content/functions.php';
evo()->loadExtension('DocAPI');

$form = evo()->doc->initValue(evo()->doc->fixTvNest(postv()));
// docid() が OnDocFormSave のあいだ返すグローバル変数
$id = $form['id'];
$clearCache = !empty($form['syncsite']);

if ($mode === 'new') {
    $result = EvoDocumentSave::create($form, null, $clearCache);
    $treeBefore = null;
} else {
    $treeBefore = ResourceTree::nodeState((int)$id);
    $result = EvoDocumentSave::update((int)$id, $form, null, $clearCache);
}
if (!empty($result['warning'])) {
    echo $result['warning'];
}
if ($result['reason']) {
    quitSave($result['reason'], $mode);
}

// OnDocFormSave のプラグインが変えた値も拾うよう、すべて終えてから DB の値で比べる
$refreshTree = $mode === 'new' || ResourceTree::nodeState($result['id']) !== $treeBefore;
goNextAction($result['id'], $result['values']['parent'], $afterSave, $result['values']['type'], $refreshTree);
return;


// 保存を止めた理由（EvoDocumentSave の reason）を知らせて終わる
function quitSave(array $reason, string $mode): void
{
    $message = $reason['message'];
    switch ($reason['code']) {
        case 'forbidden':
            alert()->setError(3, $message);
            alert()->dumpError();
        case 'document_not_found':
            alert()->setError(7);
            alert()->dumpError();
        case 'access_denied':
            evo()->webAlertAndQuit($message, 'index.php?a=2');
        case 'current_not_found':
            evo()->webAlertAndQuit(
                $message,
                EvoFormFlow::url(['a' => EvoFormFlow::screen('document', 'edit'), 'id' => post_intvar('id')])
            );
        case 'internal_error':
            evo()->webAlertAndQuit($message);
    }
    // そのほかは、入力を残して保存の画面へ戻す。画面の番号は、新規なら送られた種類（type）で決める
    // （設定タブで種類を変えたあとの差し戻しも、その種類の画面へ戻る）
    $screen = EvoFormFlow::screen(post_strvar('type') === 'reference' ? 'weblink' : 'document', $mode);
    evo()->manager->saveFormValues($screen);
    $url = evo()->manager->formReturnUrl($screen, post_intvar('id'), post_intvar('template'));
    if ($reason['code'] === 'duplicate_alias') {
        // 戻った画面の選択欄の既定は直前の保存の選択（セッション）とは限らないので、close も含めて引き継ぐ
        $url .= '&after_save=' . EvoFormFlow::postedAfterSave();
    }
    evo()->webAlertAndQuit($message, $url);
}

// 保存後の行き先（after_save: new・stay・close）に従って移動し、保存できたことを知らせる（manager()->notice()）。
// $refreshTree が true なら、行き先にリソースツリーを読み直す合図（refresh=tree）を付ける
function goNextAction($id, $parent, $afterSave, $type, bool $refreshTree)
{
    // 保存した URL が実在のファイル・フォルダーとぶつかるなら、次の画面で警告のダイアログを出す（保存は通す）
    require_once MODX_CORE_PATH . 'url_path_conflict.class.inc.php';
    EvoUrlPathConflict::noticeForDocuments([(int)$id]);
    EvoFormFlow::noticeSaved();
    include_once MODX_CORE_PATH . 'controls/child_document_list_state.class.php';
    $refresh = $refreshTree ? ['refresh' => 'tree'] : [];
    // ルートに新規作成できない利用者は、「続けて新規」を「続けて編集」に戻す
    if ($afterSave === 'new' && (int)$parent <= 0 && !manager()->canCreateDocumentUnder(0)) {
        $afterSave = 'stay';
    }
    if ($afterSave === 'new' && ChildDocumentListState::canOpen((int) $parent)) {
        $kind = $type === 'document' ? 'document' : 'weblink';
        header('Location: ' . EvoFormFlow::url([
            'a' => EvoFormFlow::screen($kind, 'new'),
            'pid' => $parent,
            'after_save' => 'new',
        ] + $refresh));
        return;
    }
    if ($afterSave === 'stay') {
        header('Location: ' . EvoFormFlow::url([
            'a' => EvoFormFlow::screen('document', 'edit'),
            'id' => $id,
            'after_save' => 'stay',
        ] + $refresh));
        return;
    }
    if ($parent) {
        header('Location: ' . ChildDocumentListState::returnUrl((int) $parent, $refreshTree));
        return;
    }
    header('Location: ' . EvoFormFlow::url(['a' => 3, 'id' => $id] + $refresh));
}

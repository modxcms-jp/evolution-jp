<?php
// Action 133
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

// 「下書きを採用」のボタンと同じく、公開の権限も求める
if (!evo()->hasPermission('save_document') || !evo()->hasPermission('publish_document')) {
    alert()->setError(3);
    alert()->dumpError();
}

$docid = post_intvar('id') ?: get_intvar('id');
if (!$docid) {
    alert()->setError(2);
    alert()->dumpError();
}
// 下書きの画面（a=131）・採用の処理（a=129）と同じ条件
if (!manager()->canOpenDocumentEditor($docid)) {
    alert()->setError(3, lang('access_permission_denied'));
    alert()->dumpError();
}

include_once(MODX_MANAGER_PATH . 'actions/document/mutate_content/functions.php');
require_once MODX_CORE_PATH . 'draft_store.class.inc.php';

$ph['id'] = $docid;
$ph['lang_cancel'] = lang('cancel');

$tpl = getTplDraft();
$ph['title'] = lang('publish_draft');
$ph['lang_saved'] = lang('draft_saved');
$ph['lang_publish_now'] = lang('draft_publish_now');
$ph['lang_publish_reserve'] = lang('draft_publish_reserve');
$ph['lang_publish_submit'] = lang('draft_publish_submit');
// 日付のエラーで差し戻されたときの入力（差し戻しの id が同じときだけ）
$restored = [];
if (manager()->hasFormValues()) {
    $restored = manager()->loadFormValues();
    if ((int)array_get($restored, 'id', 0) !== (int)$docid) {
        $restored = [];
    } else {
        manager()->markFormRestored();
    }
}
$reserve = array_get($restored, 'publishoption') === 'reserve';
$ph['checked_now'] = $reserve ? '' : ' checked';
$ph['checked_reserve'] = $reserve ? ' checked' : '';
$ph['pubdate_display'] = $reserve ? 'block' : 'none';
$ph['fieldDraftPub_date'] = fieldDraftPub_date($docid, $restored);
$ph['id'] = $docid;
$ph['script_src'] = hsc(manager_asset('media/script/publish-draft.js'));

echo $modx->parseText($tpl, $ph);


function fieldDraftPub_date($docid, $restored = [])
{
    global $modx;

    // 前に指定した日時（予約中・取り消したあと・失敗したあと）を初期値にする
    $draftRow = EvoDraftStore::find((int)$docid);
    $pub_date = $draftRow ? (int)$draftRow['pub_date'] : 0;
    $tpl[] = '<input type="text" id="pub_date" name="pub_date" class="DatePicker imeoff" value="[+pub_date+]" />';
    $tpl[] = clearDateButton('pub_date');
    $tpl = implode("\n", $tpl);
    // 日付のエラーで差し戻されたときは、入力した日付を欄に残す
    if (isset($restored['pub_date'])) {
        $ph['pub_date'] = manager()->dateInputValue(trim((string)$restored['pub_date']));
    } else {
        $ph['pub_date'] = $pub_date ? evo()->toDateFormat($pub_date) : evo()->toDateFormat(time());
    }
    $body = $modx->parseText($tpl, $ph);
    return renderFieldTr('', lang('draft_data_publishdate'), $body, '', hsc(config('datetime_format')) . ' HH:MM:SS');
}

function getTplDraft()
{
    $tpl = <<< EOT
<script src="[+script_src+]"></script>
<form name="mutate" id="mutate" method="post" enctype="multipart/form-data" action="index.php" onsubmit="documentDirty=false;">
	<input type="hidden" name="a" value="129" />
	<input type="hidden" name="id" value="[+id+]" />
	<h1>[+title+]</h1>
    <div id="actions">
    <ul class="actionButtons">
        <li>
        <a href="javascript:void(0)" onclick="EvoShell.go('index.php?a=131&id=[+id+]');">
        [+lang_cancel+]
        </a>
        </li>
    </ul>
    </div>
    <div class="section">
    <div class="sectionBody">
	<p class="okmsg">
	[+lang_saved+]
	</p>
		<div>
			<label><input name="publishoption" type="radio" value="now"[+checked_now+] /> [+lang_publish_now+]</label><br />
			<label><input name="publishoption" type="radio" value="reserve"[+checked_reserve+] /> [+lang_publish_reserve+]</label>
		</div>
		<div id="pubdate" style="display:[+pubdate_display+];">
			<table>
				[+fieldDraftPub_date+]
			</table>
		</div>
		<ul class="actionButtons">
			<li class="primary" id="save">
			<a href="javascript:void(0)" onclick="documentDirty=false;document.mutate.submit();">
			[+lang_publish_submit+]
			</a>
			</li>
		</ul>
    </div>
    </div>
</form>
EOT;
    return $tpl;
}

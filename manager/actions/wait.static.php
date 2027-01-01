<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
$ph['_lang_cleaningup'] = lang('cleaningup');
$ph['_lang_actioncomplete'] = lang('actioncomplete');

// 本体の保存は refresh=page を付けない。付けて開かれたときは、管理画面ごと読み直す
if (get_choicevar('refresh', ['page'], '') === 'page') {
    $ph['reload'] = "EvoShell.refresh('page');";
} else {
    $ph['reload'] = 'EvoShell.navigate("index.php?a=2");';
}

$tpl = get_tpl();
echo $modx->parseText($tpl, $ph);

function get_tpl()
{
    $tpl = <<< EOT
<h1>[+_lang_cleaningup+]</h1>
<div class="section">
<div class="sectionBody">
	<p>[+_lang_actioncomplete+]</p>
	<script type="text/javascript">
	function goHome()
	{
		[+reload+]
	}
	x=window.setTimeout('goHome()',300);
	</script>
</div>
</div>
EOT;
    return $tpl;
}

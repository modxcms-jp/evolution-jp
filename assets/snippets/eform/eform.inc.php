<?php
# eForm - Electronic Form Snippet
# Original created by: Raymond Irving 15-Dec-2004.
# Extended by: Jelle Jager (TobyL) September 2006

// 関数の定義は二重に宣言しないよう、別ファイルを一度だけ読む
require_once __DIR__ . '/eform.functions.inc.php';

// 引数の既定値は manifest.json の default が渡す。渡っていなければ、下で組み立てる $params を空にして、
// eForm() の入口の守りに止めさせる（1.2 系の本体は、このファイルを読んで eForm() を直接呼ぶ）
if (!array_key_exists('formid', (array) event()->params)) {
    $params = [];
    return;
}

$GLOBALS['optionsName'] = 'eform'; // 書式を書く疑似属性の名前
$GLOBALS['efPostBack'] = false;

// 引数名の大文字小文字の揺れをそろえる
if (isset($eformOnValidate)) $eFormOnValidate = $eformOnValidate;
if (isset($eformOnBeforeMailSent)) $eFormOnBeforeMailSent = $eformOnBeforeMailSent;
if (isset($eformOnMailSent)) $eFormOnMailSent = $eformOnMailSent;
if (isset($eformOnBeforeFormMerge)) $eFormOnBeforeFormMerge = $eformOnBeforeFormMerge;
if (isset($eformOnBeforeFormParse)) $eFormOnBeforeFormParse = $eformOnBeforeFormParse;
if (isset($eFormCSS)) $cssStyle = $eFormCSS;

$from = isset($from) ? $from : config('emailsender');
$vericode = (isset($vericode)) ? $vericode : '';
# 廃止した引数の名前を集める（警告は eForm() が送信のときに残す）
$removedParams = [];
foreach (['mobile', 'mobiletext', 'sendAsHtml', 'reportAbuse', 'sendirect'] as $removedName) {
    if (isset($$removedName)) {
        $removedParams[] = $removedName;
    }
}

$params = [
    'removedParams' => $removedParams,
    'snipPath' => $snipPath,//includes $snip_dir
    'snipFolder' => $snip_dir,

    'vericode' => $vericode,
    'formid' => $formid,
    'from' => $from,
    'fromname' => isset($fromname) ? $fromname : config('site_name'),
    'to' => isset($to) ? $to : config('emailsender'),
    'cc' => isset($cc) ? $cc : '',
    'bcc' => isset($bcc) ? $bcc : '',
    'subject' => isset($subject) ? $subject : '',
    'ccsender' => $ccsender,
    'mselector' => isset($mailselector) ? $mailselector : 0,
    'autosender' => isset($autosender) ? $autosender : $from,
    'autotext' => isset($automessage) ? $automessage : '',
    'category' => isset($category) ? $category : 0,
    'keywords' => isset($keywords) ? $keywords : '',
    'gid' => isset($gotoid) ? $gotoid : $modx->documentIdentifier,
    'noemail' => $noemail,
    'saveform' => (bool) $saveform,
    'tpl' => isset($tpl) ? $tpl : '',
    'report' => isset($report) ? $report : '',
    'allowhtml' => $allowhtml,
    'replyto' => isset($replyto) ? $replyto : '',
    'thankyou' => isset($thankyou) ? $thankyou : '',
    'isDebug' => $debug,
    'disclaimer' => isset($disclaimer) ? $disclaimer : '',
    // 既定はテキストで送る（1）。HTML で送るときは &sendAsText=`0`。既定は manifest.json の default
    'sendAsText' => $sendAsText,
    'sessionVars' => isset($sessionVars) ? $sessionVars : false,
    'postOverides' => $postOverides,
    'eFormOnBeforeMailSent' => isset($eFormOnBeforeMailSent) ? $eFormOnBeforeMailSent : '',
    'eFormOnMailSent' => isset($eFormOnMailSent) ? $eFormOnMailSent : '',
    'eFormOnValidate' => isset($eFormOnValidate) ? $eFormOnValidate : '',
    'eFormOnBeforeFormMerge' => isset($eFormOnBeforeFormMerge) ? $eFormOnBeforeFormMerge : '',
    'eFormOnBeforeFormParse' => isset($eFormOnBeforeFormParse) ? $eFormOnBeforeFormParse : '',
    'cssStyle' => isset($cssStyle) ? $cssStyle : '',
    'jScript' => isset($jScript) ? $jScript : '',
    'submitLimit' => is_numeric($submitLimit) ? $submitLimit * 60 : 0,
    'protectSubmit' => $protectSubmit,
    'requiredClass' => $requiredClass,
    'invalidClass' => $invalidClass,
    'runSnippet' => (isset($runSnippet) && !is_numeric($runSnippet)) ? $runSnippet : '',
    'autoSenderName' => isset($autoSenderName) ? $autoSenderName : '',
    'version' => isset($version) ? $version : ''
];

// 言語は、呼び出しに書いたときだけ渡す（eForm() が、書いたかどうかで管理画面の言語を使うか、ファイルが無いときに警告するかを決める）
if (isset($language)) {
    $params['language'] = $language;
}

// PHx 対応: (( )) を [+ +] に直す
foreach ($params as $key => $val) {
    $params[$key] = str_replace(['((', '))'], ['[+', '+]'], $val);
}


// 既定値の組み立て（上）は呼ぶたびに必要なので、このファイルは include で読む

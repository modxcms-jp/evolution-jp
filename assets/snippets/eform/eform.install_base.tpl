//<?php
/**
 * eForm
 * 
 * メール送信フォームなどに使える多機能フォームプロセッサー
 *
 * &sendAsText: メールの形式。既定（書かないとき）は 1 で、通知・控え・自動返信をすべてテキストで送る。
 *   HTML で送るときは &sendAsText=`0` を書く。report を含む値（report など）は通知と控えだけ、
 *   autotext を含む値は自動返信だけをテキストにし、ほかは HTML で送る
 *
 * @category 	snippet
 * @version 	1.5.0.1
 * @license 	http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)
 * @internal	@modx_category Forms
 * @internal    @installset base, sample
 */

return include MODX_BASE_PATH . 'assets/snippets/eform/snippet.eform.php';

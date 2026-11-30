//<?php
/**
 * TopicPath
 *
 * カスタマイズの自由度が高いパン屑リスト
 *
 * &showUnpublished=1（既定）: 非公開の文書を表示しているとき（view_unpublished 権限での確認時）は、
 *   非公開の文書もパン屑に含める。0 で常に非公開の文書を除外する
 *
 * &jsonld=1: パン屑の HTML の後ろに構造化データ（JSON-LD の BreadcrumbList）を付ける。既定は 0（出さない）。
 *   HTML と同じ段を、&order=r でもトップから出す。&limit で画面の段を省略（topicGap）したときも、全段を出す。
 *   段が 2 つに満たないとき、パン屑を出さないページでは出さない。
 *   "@id" は「そのページの URL#breadcrumb」。head の WebPage から次のように参照できる
 *     "breadcrumb": {"@id": "そのページの URL#breadcrumb"}
 *   microdata テーマと併用したときは、パン屑が二重になるので JSON-LD を出さず、システムログに警告を残す。
 *   手書きの構造化データですでに出しているときは、二重に出さないよう &jsonld を付けない。
 *   同じページで TopicPath を 2 回呼ぶときは、片方だけに &jsonld を付ける。
 *   新しく構造化データを使うなら、microdata テーマより JSON-LD をすすめる
 *
 * &stopIds=ID,ID: パン屑をその文書の手前で止める（その文書と、その下の段を出さない）。
 *   &stopIDs は非推奨の旧表記（使うとシステムログに警告を残す）。&stopIds に書き換える
 *
 * 書式（&tpl…）の中では [+url+]・[+title+]・[+desc+] と文書のフィールドのほか、
 * [+position+]（階層の位置。トップが 1。段を省略しても、&order=r でも変わらない）が使える
 *
 * @category	snippet
 * @version 	2.3.0.1
 * @license 	http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)
 * @internal	@properties &theme=Theme;list;simple,list,ol,bootstrap,bootstrap5,microdata,raw;simple
 * @internal	@modx_category Navigation
 * @internal    @installset base, sample
 * @author  	yamamoto https://kyms.jp
 */

include_once MODX_BASE_PATH . 'assets/snippets/topicpath/topicpath.class.inc.php';
$topicpath = new TopicPath();
return $topicpath->getTopicPath();

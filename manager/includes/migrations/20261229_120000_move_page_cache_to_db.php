<?php

/**
 * ページのキャッシュの置き場所が、ファイルから表 page_cache に変わった。表は create_tables.sql が作り、
 * 前のファイルは最後のキャッシュの後片付けで消えるので、ここでは何も変えない。
 * 本体のバージョンが同じままファイルだけを新しくしたサイトを、アップデート待ちにして表を作らせるために置く
 */
return static function (EvoMigrationHelper $m) {
    $m->log('The page cache is stored in the page_cache table');
};

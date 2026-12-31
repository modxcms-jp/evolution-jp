<?php
// ルールは、チャンクか外部ファイルのどちらかに書く。
//
// チャンク: 名前をプロパティの Configuration Chunk に入れる（既定は mm_rules）。<?php は書かない。
// 外部ファイル: assets/app/managermanager/mm_rules.inc.php に置き、そのパスを Configuration Chunk に入れる。
//   先頭に <?php を書く。default.mm_rules.inc.php をコピーして始められる。
// 自作のウィジェット: assets/app/managermanager/widgets/<名前>/<名前>.php に置く。
//
// このフォルダー（assets/plugins/managermanager/）はアップデートで上書きされるので、サイトのファイルを置かない。

// ルールが出力する JS は Evo.ready() の中で動く。共通の部品は assets/plugins/managermanager/mm.js（window.MM）

// You don't need to change anything else from here onwards
//-------------------------------------------------------

// Run the main code
$mm_path = config('base_path') . 'assets/plugins/managermanager/mm.inc.php';
include_once($mm_path);
$mm = new MANAGERMANAGER();
$mm->run();

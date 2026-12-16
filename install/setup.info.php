<?php

// 入れられる要素と、入れるかどうかの見立てを作る（EvoSetup::elementPlan()）。
// オプション画面（install/actions/options.php）と、実行の段（install/instprocessor.php）の新規インストールが
// $elementInstaller と $elementPlan を読む。アップデートの実行の段は、EvoSetup::upgrade() が同じ見立てを作る。
// 版が同じ要素（status が same）は、候補に出さない。
// 読めずに外した要素（notices() の kind が SKIPPED）は、実行の段が結果の画面に出す

$elementInstaller = new EvoElementInstaller();
$elementPlan = (new EvoSetup('log_install_event'))->elementPlan($elementInstaller, (bool) sessionv('is_upgradeable'));

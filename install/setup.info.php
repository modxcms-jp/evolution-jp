<?php

// 入れられる要素と、入れるかどうかの見立てを作る（EvoElementInstaller）。
// オプション画面（install/actions/options.php）と実行の段（install/instprocessor.php）が $elementInstaller と $elementPlan を読む。
// 版が同じ要素（status が same）は、候補に出さない。
// 読めずに外した要素（notices() の kind が SKIPPED）は、実行の段が結果の画面に出す

$elementInstaller = new EvoElementInstaller();
$elementCatalog = $elementInstaller->catalog();
foreach ($elementInstaller->notices() as $notice) {
    log_install_event($notice['message'], ['type' => $notice['type']] + $notice['context']);
}
$elementPlan = array_values(array_filter(
    $elementInstaller->plan($elementCatalog, (bool) sessionv('is_upgradeable')),
    static function (array $item) {
        return $item['status'] !== 'same';
    }
));

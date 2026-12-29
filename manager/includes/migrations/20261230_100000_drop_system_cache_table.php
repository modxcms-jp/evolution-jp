<?php

/**
 * 使わなくなった表 system_cache を消す（ページのキャッシュは page_cache に置く）。
 * 中身は作り直せるキャッシュだけなので、行があっても消す
 */
return static function (EvoMigrationHelper $m) {
    if ($m->dropTableIfExists('system_cache')) {
        $m->log('Dropped the unused system_cache table');
    }
};

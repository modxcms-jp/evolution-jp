<?php

require_once __DIR__ . '/migrator.class.inc.php';
require_once __DIR__ . '/setup.class.inc.php';

/**
 * DB のアップデートが途中で止まる条件を、サイトの今の状態から調べる（何も変えない）。
 * php evo.php migrate・system:upgrade と、画面の「アップデート診断」が使う。文は呼ぶ側が作る
 */
final class EvoUpgradeDbCheck
{
    /**
     * 当たった問題を、InnoDB → $afterInnodb → utf8mb4 の選択 → config.inc.php の書き込み、の順に返す。
     * 次の確かめは次の 1 件を取り出すときに行うので、最初の 1 件で止めれば、後ろは調べない。
     *
     * 1 件は kind と、その値:
     * innodb（tables: InnoDB でない本体の表）、innodb_unavailable、utf8mb4_unknown（error: DB のエラー）、
     * utf8mb4（convert: 変換する表、align: 照合順序も変わる表）、config_not_writable
     *
     * @param bool|null $convertUtf8mb4 utf8mb4 へ変換するかの選択。選んでいなければ null
     * @param bool $convertInnodb InnoDB への変換を選んでいるか。真なら、InnoDB が使えるかだけを見る
     * @param callable|null $afterInnodb 問題の 1 件か null を返す確かめ
     */
    public static function problems(?bool $convertUtf8mb4, bool $convertInnodb, ?callable $afterInnodb = null): Generator
    {
        // InnoDB でない本体の表が残っていれば、upgrade() も同じ確かめで中断する。一覧を読めないときは止めない（upgrade() も同じ）
        $prefix = (string) db()->table_prefix;
        $nonInnodbTables = EvoMigrator::nonInnodbCoreTables($prefix);
        if ($nonInnodbTables) {
            if (!$convertInnodb) {
                yield ['kind' => 'innodb', 'tables' => $nonInnodbTables];
            } elseif (!(new EvoInnodbConverter())->isAvailable()) {
                yield ['kind' => 'innodb_unavailable'];
            }
        }

        if ($afterInnodb !== null) {
            $problem = $afterInnodb();
            if ($problem !== null) {
                yield $problem;
            }
        }

        // utf8mb4 への変換は時間がかかり、text 系の列の型が広がって戻せないので、文字セットが utf8mb4 でない表があるときは選ばせる。
        // 照合順序だけが違う表しか無ければ選ばせない（変換しても何も変えない）。選び方は EvoMigrator::utf8mb4Plan()
        $plan = EvoSetup::utf8mb4Plan($prefix);
        if ($plan === null) {
            yield ['kind' => 'utf8mb4_unknown', 'error' => db()->getLastError()];
        } elseif ($plan['convert'] && $convertUtf8mb4 === null) {
            yield ['kind' => 'utf8mb4', 'convert' => $plan['convert'], 'align' => $plan['align']];
        }

        if (!EvoSetup::configWritable()) {
            yield ['kind' => 'config_not_writable'];
        }
    }
}

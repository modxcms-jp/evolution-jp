<?php

/**
 * 全ロールの権限を、権限の依存の表（ManagerAPI の PERMISSION_DEPENDENCIES）に合わせる（#1357）。
 *
 * 要る権限が無い権限は、足さずに外す（例: edit_document の無いロールの save_document・delete_document）。
 * 外したロールの id・名前・権限は、ロールごとにシステムログ（警告）へ（EvoMigrationHelper::removeUnmetRolePermissions()）、
 * 最後にまとめてシステム設定 role_permission_removals（JSON）へ残す。
 * 設定の確認（ダッシュボード）が設定を読んで、ロールを開ける人に知らせる。
 *
 * `assets/docs/migrations.md` の「利用者の設定を上書きしない」の例外（依存に合わない権限を外す）。
 * 値を問わず表のとおりに当てる。配布した既定のロールは表に合うので外れない（入れ替わった古い Editor は 20261207_135900 が先に直す）。
 * 外れるものが無ければ何も書かない（流し直しても、前の回の設定とログを消さない）。外したあとは表に合うので、何度流しても同じ結果になる。
 */
return static function (EvoMigrationHelper $m) {
    $removals = $m->removeUnmetRolePermissions();
    if (!$removals) {
        return;
    }
    $m->saveSetting(
        'role_permission_removals',
        json_encode($removals, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
    );
};

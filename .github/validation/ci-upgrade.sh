#!/usr/bin/env bash
# 古い版の DB をアップグレードして、今の新規インストールと比べる（utf8mb3・utf8mb4 の両方）。
# 使い方: bash .github/validation/ci-upgrade.sh [タグの一覧ファイル（既定 .github/validation/upgrade-tags.txt）]
# リポジトリのルートで、setup-site.js のあと（新規インストール直後）に 1 回だけ実行する。
# 前提:
# - 比べる元（ref.tsv）は、実行の最初に 1 回だけ取って全タグで使い回す。途中でサイトの設定を変える処理を挟まない
# - EVO_VALIDATE_NAME は呼び出し側が渡す
# - 失敗したタグは集めて、最後にまとめて終了コード 1 にする（1 つ落ちても残りを流す）
# 手順は references/upgrade-fixtures.md（スキル）と同じ。2 回目の migrate で変化が無いことも確かめる。
# どのタグも本体の php evo.php migrate（EvoSetup::upgrade()。Web のアップデーターと同じ手順）で上げ、上げたあとを
# verify-upgrade で確かめ、新規インストールとの表の違いも比べる。record-migrations が、そのタグのコードが記録していた
# マイグレーションを入れられるかで、付けるオプションが変わる:
# - 1.3.0J 以降（マイグレーションのランナーを持つ版）: 記録を入れてから上げる
# - 1.2 系以前（記録が無い DB）: --convert-innodb を付けて上げる（MyISAM で作られた 1.0.0J〜1.1.0J の表を InnoDB へ変換する。
#   InnoDB の表だけのタグでは何もしない）
# - 1.3.0J の utf8mb3 だけは、続けて --convert-utf8mb4 で上げる脚も通す（upgrade_with_conversion。Web のアップデーターの既定）
set -euo pipefail

list="${1:-.github/validation/upgrade-tags.txt}"
work="${EVO_WORK_DIR:-${RUNNER_TEMP:?RUNNER_TEMP が無い}/work}"
mkdir -p "$work"
export EVO_WORK_DIR="$work"
# utf8mb4 への変換の枝を通すタグ（マイグレーションのランナーが入った最初の版）
conversion_tag="1.3.0J"
uf() { node .github/validation/upgrade-fixture.js "$@"; }

# アプリのコンテナで本体の CLI を流す（EVO_APP_CONTAINER が無ければ lib.js と同じ <EVO_VALIDATE_NAME>-app）
evo() { docker exec -w /var/www/html "${EVO_APP_CONTAINER:-${EVO_VALIDATE_NAME:?EVO_VALIDATE_NAME が無い}-app}" php evo.php "$@"; }
# キャッシュの索引を消す（1.2 系以前のサイトは、ファイルを差し替えた直後は今の版の索引を持たないので、起動処理が古い DB から作り直す）
drop_cache_index() { docker exec -w /var/www/html "${EVO_APP_CONTAINER:-${EVO_VALIDATE_NAME:?EVO_VALIDATE_NAME が無い}-app}" sh -c 'rm -f temp/cache/*.idx.php'; }

# php evo.php migrate（EvoSetup::upgrade()）で上げて確かめる。3 つ目以降の引数は migrate にそのまま足す。
# utf8mb3 のフィクスチャは変換を見送る
# （変換は text 系の列を広げ、新規インストールの形と列の型が変わるため、diff の対象にならない。変換はこの脚では確かめず、upgrade_with_conversion で確かめる）
upgrade_with_cli() {
    local tag="$1" charset="$2" second rc=0
    shift 2
    local options=("$@")
    if [ "$charset" = "utf8mb3" ]; then
        options+=(--skip-utf8mb4)
    fi
    evo migrate ${options[@]+"${options[@]}"} || rc=$?
    if [ "$rc" -ne 0 ]; then
        echo "::error::${tag} ${charset}: php evo.php migrate が失敗した（終了コード ${rc}）"
        return 1
    fi
    uf verify-upgrade "${tag} ${charset}"
    uf snapshot "$work/after.tsv"
    uf diff "$work/ref.tsv" "$work/after.tsv"

    rc=0
    second="$(evo migrate)" || rc=$?
    echo "$second"
    if [ "$rc" -ne 0 ] || [ "$second" != "Nothing to migrate." ]; then
        echo "::error::${tag} ${charset}: 2 回目の php evo.php migrate で変化があった"
        return 1
    fi
}

# Web のアップデーターの既定（utf8mb4 へ変換する）の枝。utf8mb3 の 1.3.0J だけで通す。
# 変換は text 系の列を広げ、新規インストールと列の型が変わるので、表の差（diff）は取らない
upgrade_with_conversion() {
    local tag="$1" charset="$2" second rc=0
    evo migrate --convert-utf8mb4 || rc=$?
    if [ "$rc" -ne 0 ]; then
        echo "::error::${tag} ${charset} 変換あり: php evo.php migrate --convert-utf8mb4 が失敗した（終了コード ${rc}）"
        return 1
    fi
    uf verify-upgrade "${tag} ${charset} 変換あり"
    uf verify-utf8mb4 "${tag} ${charset} 変換あり"

    rc=0
    second="$(evo migrate)" || rc=$?
    echo "$second"
    if [ "$rc" -ne 0 ] || [ "$second" != "Nothing to migrate." ]; then
        echo "::error::${tag} ${charset} 変換あり: 2 回目の php evo.php migrate で変化があった"
        return 1
    fi
}

upgrade_tag() {
    local tag="$1" charset suffix rc
    for charset in utf8mb3 utf8mb4; do
        suffix=""
        if [ "$charset" = "utf8mb4" ]; then
            suffix="-utf8mb4"
        fi
        echo "-- ${tag} ${charset}"
        uf build "$tag" --charset "$charset"
        uf load "$work/fixture-${tag}${suffix}.sql"

        rc=0
        uf record-migrations "$tag" || rc=$?
        if [ "$rc" -eq 0 ]; then
            # ファイルだけを入れ替えた状態でも、キャッシュを消せる（新しい版で増えた表がまだ無い）
            evo cache:clear
            echo "-- 本体の php evo.php migrate で上げる"
            upgrade_with_cli "$tag" "$charset"
        elif [ "$rc" -eq 2 ]; then
            echo "-- 本体の php evo.php migrate --convert-innodb で上げる"
            drop_cache_index
            upgrade_with_cli "$tag" "$charset" --convert-innodb
        else
            echo "::error::${tag} ${charset}: マイグレーションの記録を入れられなかった"
            return 1
        fi
        uf snapshot "$work/after2.tsv"
        uf diff "$work/after.tsv" "$work/after2.tsv"

        # 3 本目: utf8mb3 のサイトを、アップデーターの既定どおり utf8mb4 へ変換して上げる
        if [ "$rc" -eq 0 ] && [ "$charset" = "utf8mb3" ] && [ "$tag" = "$conversion_tag" ]; then
            echo "-- ${tag} ${charset}: utf8mb4 へ変換して上げる"
            uf load "$work/fixture-${tag}${suffix}.sql"
            uf record-migrations "$tag"
            upgrade_with_conversion "$tag" "$charset"
        fi
    done
}

uf snapshot "$work/ref.tsv"

failed=()
while read -r tag; do
    case "$tag" in ''|'#'*) continue ;; esac
    echo "::group::${tag}"
    set +e
    ( set -euo pipefail; upgrade_tag "$tag" )
    rc=$?
    set -e
    echo "::endgroup::"
    if [ "$rc" -ne 0 ]; then
        echo "::error::${tag}: アップグレードの確認に失敗した"
        failed+=("$tag")
    fi
done < "$list"

if [ "${#failed[@]}" -gt 0 ]; then
    echo "失敗したタグ: ${failed[*]}" >&2
    exit 1
fi
echo "すべてのタグで成功"

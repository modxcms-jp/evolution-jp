#!/usr/bin/env bash
# 古い版の DB をアップグレードして、今の新規インストールと比べる（utf8mb3・utf8mb4 の両方）。
# 使い方: bash .github/validation/ci-upgrade.sh [タグの一覧ファイル（既定 .github/validation/upgrade-tags.txt）]
# リポジトリのルートで、setup-site.js のあと（新規インストール直後）に 1 回だけ実行する。
# 前提:
# - 比べる元（ref.tsv）は、実行の最初に 1 回だけ取って全タグで使い回す。途中でサイトの設定を変える処理を挟まない
# - EVO_VALIDATE_NAME は呼び出し側が渡す
# - 失敗したタグは集めて、最後にまとめて終了コード 1 にする（1 つ落ちても残りを流す）
# 手順は references/upgrade-fixtures.md（スキル）と同じ。2 回目の migrate で変化が無いことも確かめる。
set -euo pipefail

list="${1:-.github/validation/upgrade-tags.txt}"
work="${EVO_WORK_DIR:-${RUNNER_TEMP:?RUNNER_TEMP が無い}/work}"
mkdir -p "$work"
export EVO_WORK_DIR="$work"
uf() { node .github/validation/upgrade-fixture.js "$@"; }

upgrade_tag() {
    local tag="$1" charset suffix second
    for charset in utf8mb3 utf8mb4; do
        suffix=""
        if [ "$charset" = "utf8mb4" ]; then
            suffix="-utf8mb4"
        fi
        echo "-- ${tag} ${charset}"
        uf build "$tag" --charset "$charset"
        uf load "$work/fixture-${tag}${suffix}.sql"
        uf migrate
        uf create-tables
        uf snapshot "$work/after.tsv"
        uf diff "$work/ref.tsv" "$work/after.tsv"

        second="$(uf migrate)"
        echo "$second"
        if [ "$second" != "Nothing to migrate." ]; then
            echo "::error::${tag} ${charset}: 2 回目の migrate で変化があった"
            return 1
        fi
        uf snapshot "$work/after2.tsv"
        uf diff "$work/after.tsv" "$work/after2.tsv"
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

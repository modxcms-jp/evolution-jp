#!/usr/bin/env bash
# 古い版の DB をアップグレードして、今の新規インストールと比べる（utf8mb3・utf8mb4 の両方）。
# 使い方: bash .github/validation/ci-upgrade.sh <リリースのタグ（例: 1.2.3J）>
# リポジトリのルートで、setup-site.js のあとに実行する（EVO_VALIDATE_NAME は呼び出し側が渡す）。
# 手順は references/upgrade-fixtures.md（スキル）と同じ。2 回目の migrate で変化が無いことも確かめる。
set -euo pipefail

tag="${1:?使い方: ci-upgrade.sh <タグ>}"
work="${EVO_WORK_DIR:-${RUNNER_TEMP:?RUNNER_TEMP が無い}/work}"
mkdir -p "$work"
export EVO_WORK_DIR="$work"
uf() { node .github/validation/upgrade-fixture.js "$@"; }

uf snapshot "$work/ref.tsv"

for charset in utf8mb3 utf8mb4; do
    suffix=""
    if [ "$charset" = "utf8mb4" ]; then
        suffix="-utf8mb4"
    fi
    echo "::group::${tag} ${charset}"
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
        exit 1
    fi
    uf snapshot "$work/after2.tsv"
    uf diff "$work/after.tsv" "$work/after2.tsv"
    echo "::endgroup::"
done

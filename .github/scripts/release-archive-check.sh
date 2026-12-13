#!/usr/bin/env bash
# 配布物に必ず入っているべきファイル（release-required-files.txt）が、
# zip に入っているかを確かめる（Issue #1811）。
#
# 実行: bash .github/scripts/release-archive-check.sh [zip のパス] [--root=<ルート>]
# zip を省くと、現在の HEAD から配布 zip と同じ作り方（build-release-zip.sh）で作って確かめる。
# 欠けがなければ "0 violations" と出して終了コード 0、あれば 1 で終わる。
# 確かめた項目数も出す。一覧に項目が 1 つもないとき（何も見ていない）は終了コード 2 で終わる。
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
list="${root}/.github/scripts/release-required-files.txt"

zip=""
for arg in "$@"; do
    case "$arg" in
        --root=*) root="${arg#--root=}"; list="${root}/.github/scripts/release-required-files.txt" ;;
        --*) echo "知らない引数です: ${arg}" >&2; exit 2 ;;
        *) [ -z "$zip" ] || { echo "知らない引数です: ${arg}" >&2; exit 2; }; zip="$arg" ;;
    esac
done
if [ ! -f "$list" ]; then
    echo "必須ファイルの一覧がありません: ${list}" >&2
    exit 2
fi

if [ -z "$zip" ]; then
    tmp="$(mktemp -d)"
    trap 'rm -rf "$tmp"' EXIT
    zip="${tmp}/evo.zip"
    bash "$(dirname "${BASH_SOURCE[0]}")/build-release-zip.sh" HEAD "$zip"
fi

entries="$(zipinfo -1 "$zip")"
violations=0
checked=0
while IFS= read -r path; do
    case "$path" in ''|'#'*) continue ;; esac
    checked=$((checked + 1))
    if ! grep -Fxq -- "$path" <<<"$entries"; then
        echo "missing  ${path}"
        violations=$((violations + 1))
    fi
done <"$list"

if [ "$checked" -eq 0 ]; then
    echo "必須ファイルの一覧に項目がありません: ${list}" >&2
    exit 2
fi

echo "checked ${checked} paths"
echo "${violations} violations"
[ "$violations" -eq 0 ]

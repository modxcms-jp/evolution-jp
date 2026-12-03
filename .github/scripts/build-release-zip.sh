#!/usr/bin/env bash
# 配布 zip を作る（release.yml と release-archive-check.sh が使う。作り方はここだけに書く）。
#
# 実行: bash .github/scripts/build-release-zip.sh <ref> <出力する zip のパス>
#
# git archive の zip を、いちばん強い圧縮（-9）で作り、フォルダーの項目を外す（#1675）。
# フォルダーの項目は、展開すればファイルのパスから作られるので要らない（空のフォルダーは git が持たない）。
# 項目 1 つごとに 100 バイトあまりの見出しがかかるので、外すと zip が小さくなる。
# zip -d は残る項目を圧縮し直さずに写すので、ファイルの中身・権限・zip の注釈（コミットの ID）は変わらない。
set -euo pipefail

ref="$1"
out="$2"
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

git -C "$root" archive --format=zip -9 "$ref" -o "$out"
zip -q -d "$out" '*/'

#!/usr/bin/env bash
# 配布 zip を作る（release.yml と release-archive-check.sh が使う。作り方はここだけに書く）。
#
# 実行: bash .github/scripts/build-release-zip.sh <ref> <出力する zip のパス>
# 要る物: git・zip・unzip・node・npm
#
# 1. git archive の zip を、いちばん強い圧縮（-9）で作る。
# 2. 配布する JS・CSS からコメントと空白だけを落とし、zip の同じ項目を差し替える。
#    対象は assets/plugins/*/tinymce/ 以下と .min.js・.min.css を除く .js・.css。
#    落とす処理は strip-release-assets/（esbuild）。失敗したファイルがあれば zip づくりを失敗させる。
#    読みやすいソースはリポジトリにある。
# 3. フォルダーの項目を外す（#1675）。展開すればファイルのパスから作られるので要らない
#    （空のフォルダーは git が持たない）。項目 1 つごとに 100 バイトあまりの見出しがかかるので、外すと小さくなる。
#
# 差し替えた項目は、zip の属性が unix の権限（644）になり、拡張の日時（UT）を持たない。日時（2 秒刻み）は元と同じ。
# 差し替えと外すのは、残る項目を圧縮し直さずに写す。対象外の項目の中身・権限・日時と zip の注釈（コミットの ID）は変わらない。
set -euo pipefail

ref="$1"
out="$(realpath -m "$2")"
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
tool="$root/.github/scripts/strip-release-assets"

for cmd in zip unzip node npm; do
    command -v "$cmd" >/dev/null || { echo "build-release-zip.sh: $cmd が見つかりません（配布 zip を作るのに要ります）" >&2; exit 1; }
done

work="$(mktemp -d)"
trap 'status=$?; rm -rf "$work"; [ "$status" -eq 0 ] || rm -f "$out"' EXIT

# zip の日時は時刻帯を持たないので、git archive・展開・差し替えのどれも同じ時刻帯（UTC）にそろえる
export TZ=UTC

git -C "$root" archive --format=zip -9 "$ref" -o "$out"

unzip -Z1 "$out" > "$work/entries.txt"
# 対象が無いと grep は 1 を返す（対象が無いのは構わない）。grep 自身の失敗（2 以上）は止める
grep -E '\.(js|css)$' "$work/entries.txt" \
    | grep -vE '\.min\.(js|css)$|^assets/plugins/[^/]+/tinymce/' \
    > "$work/targets.txt" || [ $? -eq 1 ]

if [ -s "$work/targets.txt" ]; then
    mkdir "$work/site" "$work/tool"
    unzip -q "$out" -d "$work/site"
    cp "$tool/package.json" "$tool/package-lock.json" "$tool/strip.mjs" "$work/tool/"
    (cd "$work/tool" && npm ci --loglevel=error --ignore-scripts --no-audit --no-fund)
    (cd "$work/tool" && node strip.mjs "$work/site" "$work/targets.txt")
    umask 022
    (cd "$work/site" && zip -q -9 -X "$out" -@ < "$work/targets.txt")
fi

zip -q -d "$out" '*/'

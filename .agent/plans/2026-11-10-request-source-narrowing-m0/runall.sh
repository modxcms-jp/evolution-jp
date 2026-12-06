#!/bin/bash
# 全シナリオを 2 回流す（記録と、揺れの確認）。
# 使い方: OUT=<リポジトリの外の出力先> runall.sh
# 検証環境の名前・アドレス（EVO_VALIDATE_NAME・EVO_BIND_IP）と Playwright の場所（NODE_PATH）は呼ぶ側で渡す
S=$(cd "$(dirname "$0")" && pwd)
OUT=${OUT:?OUT に出力先のディレクトリを渡す}
cd "$(git -C "$S" rev-parse --show-toplevel)" || exit 1
mkdir -p "$OUT"
rm -rf "$OUT/run1.d" "$OUT/run2.d"
node "$S/1070-scenarios.js" --out "$OUT/run1.tsv" --detail "$OUT/run1.d" > "$OUT/run1.log" 2>&1
node "$S/1070-scenarios.js" --out "$OUT/run2.tsv" --detail "$OUT/run2.d" > "$OUT/run2.log" 2>&1
echo finished > "$OUT/runall.done"

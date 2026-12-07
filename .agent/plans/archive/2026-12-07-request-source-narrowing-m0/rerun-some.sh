#!/bin/bash
# 指定したシナリオだけ 2 回流し直し、runall.sh の結果（OUT の run1・run2）の該当の行を差し替える。
# 使い方: OUT=<runall.sh と同じ出力先> rerun-some.sh <シナリオ名のカンマ区切り>
S=$(cd "$(dirname "$0")" && pwd)
OUT=${OUT:?OUT に runall.sh と同じ出力先を渡す}
cd "$(git -C "$S" rev-parse --show-toplevel)" || exit 1
for run in 1 2; do
  rm -rf "$OUT/part$run.d"
  node "$S/1070-scenarios.js" --scenario "$1" --out "$OUT/part$run.tsv" --detail "$OUT/part$run.d" > "$OUT/part$run.log" 2>&1
  python3 -I "$S/splice.py" "$OUT/part$run.tsv" "$OUT/run$run.tsv" "$OUT/part$run.d" "$OUT/run$run.d"
done
echo finished > "$OUT/rerun-some.done"

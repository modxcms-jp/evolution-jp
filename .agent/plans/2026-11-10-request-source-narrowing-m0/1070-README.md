# #1070 M0 の記録の使い方（修正前の main の動き）

ファイル（すべてこのディレクトリ `.agent/plans/2026-11-10-request-source-narrowing-m0/`。結果の出力（TSV と中身）はリポジトリの外に置く）

| ファイル | 役目 |
| --- | --- |
| `1070-scenarios.json` | シナリオの定義（名前・段階・判定表の番号・メソッド・path・クエリ・本文・ユーザー・前提・narrow）。`1070-gen.js` が作る |
| `1070-gen.js` | シナリオの表（JS）。直したら `node 1070-gen.js` で JSON を書き直す |
| `1070-scenarios.js` | 流すスクリプト（Playwright。`scripts/lib.js` の `login()`、`page.request`、リダイレクトは追わない） |
| `1070-seed.sql` | シナリオの前提のデータ（ゴミ箱の文書・下書き・グループ・Web ユーザーなど）。`setup-site.js --sample --editor` の直後に流す |
| `1070-fixture.sql` | seed を流したあとの DB の控え。各シナリオ（各型）の前に流し込む |
| `1070-m0.tsv` | M0（main 750453613）の結果。中身（正規化した本文・フォームの欄・ファイル・テーブルごとのハッシュ・DB のダンプ。約 50MB）は置いていないので、差が出たシナリオは main で `--scenario` を付けて流し直し、`--detail` の中身を `diff` で見る |
| `runall.sh`・`rerun-some.sh` | 全部を 2 回流す・一部を流し直して差し替える（`OUT=<出力先>` を渡す） |
| `cmp.py`・`cover.py`・`splice.py` | 2 つの TSV の比較・判定表の行の網羅の確認・流し直した行の差し替え |

## 環境の立て方（M0 と同じ。`adaptive-validation-runner` の手順）

リポジトリのルート（作業ツリー）で。名前とアドレスは並走するほかの検証と重ならないものにする（M0 は `v1070m0` / `127.0.0.40`）。

    EVO_VALIDATE_NAME=v1070m0 EVO_BIND_IP=127.0.0.40 docker compose -f compose.yml -f .claude/skills/adaptive-validation-runner/scripts/compose.validation.yml up -d --build
    EVO_VALIDATE_NAME=v1070m0 EVO_BIND_IP=127.0.0.40 NODE_PATH=<pw>/node_modules node .claude/skills/adaptive-validation-runner/scripts/setup-site.js --sample --editor
    EVO_VALIDATE_NAME=v1070m0 EVO_BIND_IP=127.0.0.40 NODE_PATH=<pw>/node_modules node .claude/skills/adaptive-validation-runner/scripts/smoke.js

`temp/cache` が root 所有で作られていると、インストーラの確認が通らない。そのときは `docker exec -u root <名前>-app chown -R www-data:www-data /var/www/html/temp/cache` で直してから `setup-site.js` をやり直す。

## 作り直し（fixture が無いとき）

    docker exec -i v1070m0-db mariadb -uuser -ppassword evodb < 1070-seed.sql
    docker exec v1070m0-db mariadb-dump -uuser -ppassword evodb > 1070-fixture.sql

（`1070-seed.sql` はインストール直後の DB 向け。2 回流すと主キーが重なって止まる）

## 流し方

    EVO_VALIDATE_NAME=v1070m0 EVO_BIND_IP=127.0.0.40 NODE_PATH=<pw>/node_modules \
      node .agent/plans/2026-11-10-request-source-narrowing-m0/1070-scenarios.js [--stage M2,M3] [--scenario 名前,前方一致*] [--variants V1,V2,V2a,V3,V0] \
                                    --out <tsv> --detail <dir> [--show] [--list]

- `--stage` 段階で絞る（シナリオの `stage`。判定表の段階）。M2〜M7 の PR の確認は、その段階と、前の段階の V1 を流す
- `--scenario` 名前で絞る（`m3-doc-*` のように末尾 `*` で前方一致、カンマで複数）
- `--variants` 型で絞る。既定は全部。段階の確認は、次のように使い分ける
  - V1: 画面と同じ形。M0 と完全に同じこと
  - V2: narrow の get / post の値をもう一方の場所へ移した形。絞ったあとは V0 と同じ結果になる
  - V2a: narrow の any の値をもう一方の場所へ移した形。M0 と同じ
  - V3: すべてのキーと同じ名前の cookie を足した形。V1 と同じ
  - V0: narrow の get / post の値（と `drop`）を取り除いた形（値が無いとき）
- `--out` 結果の TSV（必須。リポジトリの外）。段階の結果は `1070-m2.tsv` のように別名にする
- `--detail` 中身の置き場所（必須。リポジトリの外）。段階の結果は `1070-m2.d` のように別にする
- `--show` 1 件ごとに状態・本文の先頭を標準出力へ出す
- `--list` 流さずにシナリオの一覧（段階・名前・ユーザー・リクエスト・判定表の番号）を出す

シナリオの前に毎回、DB を `1070-fixture.sql` から戻し、`temp/cache/*.php` を消し、`fs: true` のシナリオは `content/` のファイルも標準の状態に戻す。管理画面の要求は断片の要求（`X-Evo-Shell: 1`）で送る（`pane: false` のシナリオは完全な HTML）。

## 結果の比べ方

TSV の列は `scenario, variant, status, location, body_hash, body_len, forms_hash, db_hash, files_hash, setcookie, note`。M0 と段階の TSV を同じ列で突き合わせる。

    diff <(cut -f1-10 1070-m0.tsv | sort) <(cut -f1-10 1070-m2.tsv | sort)

違った行の中身は、main で流し直した中身と比べる: `diff <出力先>/main.d/<シナリオ>__<型>.txt <出力先>/1070-m2.d/<シナリオ>__<型>.txt`（テーブルごとのハッシュの節で、どのテーブルが違うかが分かる）。

後の段階の期待:

- V1・V2a・V3: M0 と同じ
- V2: M0 の V0 と同じ（ただし narrow が get / post の値だけのシナリオ）。V2 の結果は「値が無い」の結果に一致するはず
- 値を取り除いても対象が広がる操作（`m5-remove-one` の `id`。any に決めたので変わらない。`m6-manage-*` の `folder`）は、V0 の `files_hash`・`db_hash` で広がりを見る

## 注意

- ログイン・ログアウトを伴うシナリオ（`dirtySession: true`）は、終わったあとに入り直す。
- インストーラのシナリオ（`m7-install-*`）は、`install/install-config.php` を一時的に置き、終わったら消す（途中で止まったら `docker exec -w /var/www/html <名前>-app rm -f install/install-config.php`）。
- 検証環境を止めるとき: `EVO_VALIDATE_NAME=v1070m0 EVO_BIND_IP=127.0.0.40 docker compose -f compose.yml -f .claude/skills/adaptive-validation-runner/scripts/compose.validation.yml down -v`（`-v` は DB も消す。fixture は DB の外のファイルなので残る）。

## 下準備の要求

各変種の前に、ログイン済みの利用者で `a=76` を 1 回開く（セッションの previous_request_uri を前のシナリオから切り離すため。これが無いと V3 が V1 と食い違う）。`prime: false` で省ける。

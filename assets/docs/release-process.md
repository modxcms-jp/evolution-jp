# リリース手順

Evolution CMS JP Edition のリリースパッケージを作成し、GitHub Release として公開する手順。

## 基本手順

### 1. 開始前チェックとリリース準備PR

リリーススキルの開始前チェックとバージョン入力後の安全確認を完了してから、`origin/main` を基準にリリース準備ブランチを作成する。開始前チェックで、そのリリースの系列のマイルストーンに残る開いた Issue・PR（下の「マイルストーン」）、未コミット変更、`main` の未 push コミット、対象バージョンの既存タグなどが見つかった場合は、原因と対象を提示してここで保留する。

`main` へ直接コミットせず、次のようにリリース準備PRを作成する。

```bash
VERSION="1.4.0"
BRANCH="chore/release-${VERSION}"

git fetch origin main
git switch -c "${BRANCH}" origin/main
```

1. `manager/includes/version.inc.php` の `$modx_version` を新しいバージョンへ更新
2. `$modx_release_date` をリリース日へ更新
3. `git diff --check` と対象ファイルの差分を確認
4. ユーザー確認後、次の形式でコミット

```bash
git diff --check
git diff -- manager/includes/version.inc.php
git add manager/includes/version.inc.php
git commit -m "chore(release): バージョンを 1.4.0 に更新"
```

コミット後、ユーザー確認を取ってリリース準備ブランチを push し、`main` 宛てのPRを作成する。PRがマージされるまでタグ作成へ進まない。

### 2. PRマージ後のリリースタグ作成

PRマージ後、リリース対象をマージ後の `origin/main` に固定する。ローカルの作業ブランチやPRの元コミットにタグを付けない。

```bash
VERSION="1.4.0"
RELEASE_DATE="2026-05-13"
VERSION_FILE="manager/includes/version.inc.php"

git fetch origin main
git switch main
git merge --ff-only origin/main

if [[ -n "$(git status --porcelain)" ]]; then
    echo "作業ツリーに未コミット変更があります"
    exit 1
fi

MAIN_SHA="$(git rev-parse origin/main)"
if [[ "$(git rev-parse HEAD)" != "${MAIN_SHA}" ]]; then
    echo "HEAD が origin/main と一致しません"
    exit 1
fi

rg -q --fixed-strings "\$modx_version = '${VERSION}'" "${VERSION_FILE}"
rg -q --fixed-strings "\$modx_release_date = '${RELEASE_DATE}'" "${VERSION_FILE}"
git log -1 --format='%H%n%s'

# ユーザー確認後にタグ作成（例: release-1.4.0）
git tag "release-${VERSION}" "${MAIN_SHA}"

# タグを push
git push origin "release-${VERSION}"
```

保護された `main` へ通常のコミット push は行わない。PRマージ済みの `origin/main` を取得してタグを付けるだけにする。

### 3. GitHub Actions の自動実行

タグが push されると `.github/workflows/release.yml` が自動実行される。

**処理内容:**

1. リポジトリをチェックアウト
2. `.github/scripts/build-release-zip.sh` で、タグのコミットから zip ファイルを作成（`git archive` をいちばん強い圧縮で作り、JS・CSS のコメントと空白を落とし、フォルダーの項目を外す）
3. `.gitattributes` の `export-ignore` に従って、配布対象外のファイルを除外
4. `evo-release-1.4.0.zip` を作成し、必須ファイル（`.github/scripts/release-required-files.txt`）が入っているかを確認（欠けていればここで止まる）
5. GitHub Release を**ドラフト状態**で自動作成し、zip ファイルを添付（リリースノートは手順4で明示した比較範囲から生成して適用）

リリースパッケージの生成方式は `git archive` です。作り方（圧縮の強さ・JS・CSS のコメントと空白を落とす・フォルダーの項目を外す）は `.github/scripts/build-release-zip.sh` だけに書き、`release.yml` と `release-archive-check.sh` が使います。配布対象外のパスは `.github/workflows/release.yml` ではなく、リポジトリルートの `.gitattributes` に `export-ignore` を追加して管理します。

配布 zip の `.js`・`.css` は、コメントと空白だけを落としています（グローバルの名前は変えない。esbuild が衝突を避けるため一部のローカル名は変わる（`el` → `el2` など）。`undefined` → `void 0` などの書き換えもある。`/*! */` のコメントは残すので、出典・ライセンスのコメントはこの形で書く）。`assets/plugins/*/tinymce/` 以下と `.min.js`・`.min.css` は対象外です。読みやすいソースはリポジトリにあります。落とす処理は `.github/scripts/strip-release-assets/`（esbuild。版は `package-lock.json` で固定し、zip を作るたびに `npm ci` で入れる）で、zip を作る環境に node 20.19 以上（22 系は 22.7 以上）と npm が要ります。esbuild が失敗したファイルや、落としたあとに `node --check` が通らない `.js` があると、zip づくりは失敗します。

### 4. リリースノートの生成と適用

GitHub Actions はリリースノートを自動生成しない。完了後、確認済みの比較範囲からAIにリリースノートを生成させ、ドラフトリリースに適用する。

#### リリースノートの生成

リリースノートの比較範囲は、タグの作成日時から推測せず、今回のタグと比較対象のタグを明示する。候補一覧は参考として使い、最終的な `PREV_TAG` はユーザーが確認する。

```bash
# 比較対象の候補をバージョン順に表示（自動選択しない）
git tag --list 'release-*' --sort=-v:refname

# 前回リリースタグがある場合は、ユーザーが確認したタグを設定
PREV_TAG="release-1.3.0J"
CURR_TAG="release-1.4.0"

# 前回タグがある場合だけ、タグと祖先関係を確認
if [[ -n "${PREV_TAG:-}" ]]; then
    git rev-parse --verify "refs/tags/${PREV_TAG}^{commit}"
    git rev-parse --verify "refs/tags/${CURR_TAG}^{commit}"
    git merge-base --is-ancestor "${PREV_TAG}" "${CURR_TAG}"
else
    BASE_REF="<比較開始コミット>"
    git rev-parse --verify "${BASE_REF}^{commit}"
    git rev-parse --verify "refs/tags/${CURR_TAG}^{commit}"
fi

# 前回タグまたは比較開始コミットから今回タグまでの変更コミット一覧
BASE_REF="${PREV_TAG:-${BASE_REF}}"
git log "${BASE_REF}..${CURR_TAG}" --oneline

# 変更規模
git diff "${BASE_REF}..${CURR_TAG}" --stat | tail -3

# 前回リリースのノート形式を参照（前回タグがある場合のみ）
if [[ -n "${PREV_TAG:-}" ]]; then
    gh release view "${PREV_TAG}"
fi
```

適切な前回リリースタグが存在しない場合は、作成日時順の別タグを代用せず、ユーザーが確認したコミットを `BASE_REF` に設定して比較する。`PREV_TAG` が設定されている場合だけタグの存在確認、祖先関係確認、`gh release view "${PREV_TAG}"` を実行する。

#### リリースノートの構成

大きな機能追加を伴うリリース（例: 1.4.0）と修正版（例: 1.3.4J）で、構成を分ける。

- 大きな機能追加を伴うリリース: 下の構成のすべてを使う（例: `gh release view release-1.2.0J`）
- 修正版: 「主な変更点（ハイライト）」を省き、概要・機能改善・バグ修正・開発規模・アップデート時の注意で構成する（例: `gh release view release-1.3.4J`）。項目が少ないので、ハイライトを付けると、概要・ハイライト・各項目で同じ内容を 3 回説明することになる

大きな機能追加を伴うリリースの構成:

```markdown
## 概要
（1〜2 文でバージョンの位置付けを説明。続けて、影響の大きい変更の短い一覧と「アップグレード時の注意」へのリンク）

---

## 主な変更点（ハイライト）
（箇条書きで 3〜5 項目を目安。大型の版は増えてよい）

---

## 新機能・改善内容
（セクションごとに詳述）

---

## バグ修正
（修正内容を説明）

---

## 開発規模
（ファイル変更数・追加行数・削除行数）

---

## アップグレード時の注意
（必要な場合のみ記載。アップデートの手順はノートに書かず、modx.jp の[アップデート方法](https://modx.jp/docs/update.html)へ案内する。差し替える場所（`manager/`・`index.php` など）を並べない（そこだけ上書きする人が出る）。書くのは、その版に特有の注意（廃止した機能、既定値の変更、互換に影響する変更、上げる前に控えるもの、前の系のサポート終了日）。冒頭で、運用者が読む節と、拡張を作る人が読む節を案内する）
```

**注意事項:**
- `(skill)` / `(agent)` スコープのコミットや `.agent/`、`.claude/`、`.codex/` 配下のみを変更するコミットはリリースノートに記載しない（開発者向け内部変更のため）
- `chore`、`docs` プレフィックスのコミットは除外する
- 読者は、CMS の運用者・Web 制作者・システム管理者・開発者。技術文書として簡潔で落ち着いた日本語で書き、一般的な IT・Web の用語を平易な言葉に置き換えない（例: 「jQuery への依存を廃止」「折りたたみ式のセクション」「マイグレーション方式」「ログレベル」）
- 前の版（比較の起点のタグ）と比べて、新機能・既存機能の改善・不具合の修正・内部の刷新・互換に影響する変更を区別する。今のコードにあることだけを根拠に新機能と書かない（前からある機能を新しいものとして書かない）。別の系で先に出した変更は、その旨が分かるようにする
- 利用者から見た変化を書き、内部の作り（「同じ定義から描く」など）は開発者向けの項目に回す。独立した変更（frameset の廃止と jQuery の廃止など）は分けて書く
- 「必ず」「すべて」などの言い切りは、実装の保証があるときだけ。条件や例外がある機能は、条件を書く。トレードオフや制限事項は隠さず書く
- 互換に影響する変更・廃止した機能・既定値の変更は省かない。軽い修正や内部の整理はまとめるか省く
- セキュリティへの配慮は前向きに伝えてよい。攻撃の手順や悪用の条件は書かず、非公開のアドバイザリにも触れない

コミット一覧を抽出するときは、内部変更だけのコミットが混ざらないように以下のようにフィルタする:

```bash
# 上の確認済みのタグまたは比較開始コミットを使う（作成日時順から自動取得しない）
# PREV_TAG="release-1.3.0J"
# BASE_REF="<比較開始コミット>"
# CURR_TAG="release-1.4.0"

BASE_REF="${PREV_TAG:-${BASE_REF}}"
git log "${BASE_REF}..${CURR_TAG}" --format='__COMMIT__%H%x09%s' --name-only | awk '
BEGIN {
    RS="__COMMIT__"
    FS="\n"
}
NR == 1 {
    next
}
{
    header = $1
    sub(/^\n/, "", header)
    split(header, parts, "\t")
    hash = substr(parts[1], 1, 7)
    subject = parts[2]
    internalOnly = 1

    for (i = 2; i <= NF; i++) {
        if ($i == "") {
            continue
        }
        if ($i !~ /^(\.agent\/|\.claude\/|\.codex\/)/) {
            internalOnly = 0
        }
    }

    if (subject ~ /^Merge pull request/) {
        next
    }
    if (subject ~ /^(chore|docs)(\(|:)/) {
        next
    }
    if (subject ~ /^(feat|fix|refactor|perf|style|test|ci|chore|docs)\((skill|skills|agent|agents|claude|codex)\):/) {
        next
    }
    if (internalOnly) {
        next
    }

    print hash " " subject
}'
```

#### ドラフトリリースへの適用

生成したリリースノートをユーザーが確認・編集した後、`gh` コマンドで適用する:

```bash
gh release edit <タグ名> --notes "$(cat <<'EOF'
## 概要
...（リリースノート本文）...
EOF
)"
```

### 5. ドラフト確認と公開

タグ push 後は、Actions の成功とドラフト Release の内容を確認してから公開する。公開前に問題が見つかった場合は「Publish release」を押さず、修正方針を決める。

#### Actions の完了確認

```bash
# 対象タグのワークフロー実行を一覧表示し、対象の run ID を確認
gh run list --workflow release.yml --limit 10

# 対象の run ID を指定して完了まで待機（成功以外は終了コード 1）
gh run watch <run-id> --exit-status
```

`Build Release Package` が `success` になったことを確認する。失敗した場合は、ZIPやReleaseの確認へ進まず、Actionsのログを調査する。

#### ドラフト Release とZIPの確認

```bash
VERSION="1.4.0"
TAG="release-${VERSION}"
CHECK_DIR=$(mktemp -d)
ZIP_PATH="${CHECK_DIR}/evo-${TAG}.zip"

# ドラフト状態、タグ、添付ファイルを確認
gh release view "${TAG}" --json isDraft,tagName,assets,url

# GitHub Release のZIPを取得
gh release download "${TAG}" --pattern "evo-${TAG}.zip" --dir "${CHECK_DIR}"

# 必須ファイルを確認（一覧は .github/scripts/release-required-files.txt。欠けがあれば終了コード 1）
bash .github/scripts/release-archive-check.sh "${ZIP_PATH}" || exit 1

# 配布対象外のパスが含まれていないことを確認（該当時は終了）
if unzip -Z1 "${ZIP_PATH}" | rg '(^|/)(\.github|\.agent|\.agents|\.claude|\.codex|\.vscode|\.work|docs|custom-instructions|manager/docker)(/|$)|(^|/)(\.gitignore|\.gitkeep|\.editorconfig|\.coderabbit\.yaml|\.gitattributes|AGENTS\.md|CLAUDE\.md|compose\.yml|readme[^/]*|README[^/]*)$'; then
    echo '配布対象外のパスが含まれています'
    exit 1
fi

# 確認後に一時ファイルを削除
rm -rf "${CHECK_DIR}"
```

`gh release view` の `isDraft` が `true` であること、添付ZIPが1つ存在すること、必須ファイルが含まれること、配布対象外のパスが含まれないことを確認する。

公開する前に、modx.jp のダウンロードページを告知まで止めるかを確認する。ダウンロードページは公開した Release を自動で表示するため、止める場合は、公式サイトのリポジトリ（`modxcms-jp/modxjp`）の手順で固定を済ませてから公開する。

問題がなければ Releases 画面または `gh release edit "${TAG}" --draft=false` で公開する。

## 除外ファイル一覧

リリースパッケージから除外されるファイル・ディレクトリの正本は [.gitattributes](../../.gitattributes) の `export-ignore` の行である。`.git/` は `git archive` の仕様で常に含まれない。

### 除外設定の追加方法

除外ファイル・ディレクトリを追加する場合は、リポジトリルートの `.gitattributes` を編集する。

```gitattributes
新しい除外パターン export-ignore
```

**パターンの書き方:**

| パターン | 説明 | 例 |
|---------|------|-----|
| `filename export-ignore` | ファイル名 | `AGENTS.md export-ignore` |
| `dirname/ export-ignore` | ディレクトリ | `manager/docker/ export-ignore` |
| `**/dirname/ export-ignore` | すべての階層のディレクトリ | `**/docs/ export-ignore` |
| `*.ext export-ignore` | 拡張子パターン | `*.log export-ignore` |
| `prefix* export-ignore` | プレフィックスパターン | `readme* export-ignore` |
| `path/to/file export-ignore` | 相対パス | `temp/cache/ export-ignore` |

**追加例:**

```gitattributes
# テストファイルを除外
**/test/ export-ignore
**/tests/ export-ignore
*.test.php export-ignore

# 開発用ファイルを除外
.env export-ignore
.env.local export-ignore
composer.json export-ignore
composer.lock export-ignore
package.json export-ignore
package-lock.json export-ignore

# ログ・キャッシュを除外
*.log export-ignore
temp/cache/ export-ignore
temp/backup/ export-ignore
```

**注意事項:**

- パターンの末尾に `export-ignore` を記述する
- ディレクトリを除外する場合は末尾に `/` を付ける（例: `dist/`）
- `**/` は「すべての階層」を意味する（例: `**/docs/` は `assets/docs/` も `manager/media/docs/` も除外）

## トラブルシューティング

### タグの命名規則

- **必須形式**: `release-*`（例: `release-1.4.0`）
- 形式が異なるとワークフローが実行されない

### GitHub Actions が失敗した場合

#### 1. ビルドログの確認

```
GitHub リポジトリ → Actions タブ → 失敗したワークフロー → ログを確認
```

#### 2. タグの削除と再作成

```bash
# ローカルのタグを削除
git tag -d release-1.4.0

# リモートのタグを削除（GitHub Release も削除される）
git push --delete origin release-1.4.0

# 修正後、再度タグを作成して push
git tag release-1.4.0
git push origin release-1.4.0
```

#### 3. 手動でワークフローを再実行

GitHub の Actions タブから失敗したワークフローを開き、「Re-run jobs」をクリック。

### リリースパッケージの内容確認

ローカルでリリースパッケージの内容を事前確認する場合:

```bash
# 現在のコミットから、Actions と同じ方式で zip を作成（zip・unzip・node・npm が要る）
bash .github/scripts/build-release-zip.sh HEAD evo-test.zip

# 大きさをバイトで確かめる（基準は下の「zip の大きさの基準」）
stat -c %s evo-test.zip

# zip の内容を確認
unzip -l evo-test.zip

# 必須ファイルが入っているか確認（一覧は .github/scripts/release-required-files.txt）
bash .github/scripts/release-archive-check.sh evo-test.zip

# 確認後に zip を削除
rm evo-test.zip
```

### よくある問題

#### Q. タグを push したのにワークフローが実行されない

**原因:**

- タグ名が `release-*` 形式ではない
- `.github/workflows/release.yml` が該当ブランチに存在しない

**対応:**

```bash
# タグ名を確認
git tag -l

# ワークフローファイルの存在確認
ls -la .github/workflows/release.yml
```

#### Q. zip ファイルが想定より大きい

**zip の大きさの基準:** 1.9 MiB（1,992,294 バイト）。小さくまとまっていることを CMS の長所として保つための目安で、超えてもリリースは止めない。上の「リリースパッケージの内容確認」の手順（`build-release-zip.sh` で作って `stat -c %s`）でバイト数を測って比べる。1 MiB は 1,048,576 バイトで、Actions の概要の「MiB」の列と同じ単位。大きく増える変更は、PR を作る前に main との差を測っておく。

**原因:**

- 除外設定が正しく適用されていない
- 不要なファイルがリポジトリに含まれている

**対応:**

1. ローカルで `git archive` を実行して内容確認（上記手順参照）
2. 除外パターンを `.gitattributes` に追加

#### Q. リリースノートを後から編集したい

**対応:**

GitHub の Releases ページから該当リリースを開き、「Edit release」で編集可能。

## バージョニング規則

- **メジャーリリース**: `release-2.0.0`（破壊的変更を含む）
- **マイナーリリース**: `release-1.4.0`（機能追加、下位互換性あり）
- **パッチリリース**: `release-1.4.1`（バグ修正のみ）

### 末尾の J

本体のバージョンの末尾の `J`（`1.3.0J`）は、1.4.0 からやめる。`1.3.0J` は SemVer ではなく、`version_compare()` は `1.3.0J` を `1.3.0` より古いとみなす。

| 系 | 書き方 | 例 |
| --- | --- | --- |
| 1.4 以降（`main`） | `J` なし。`version.inc.php` の `$modx_version`・タグ・配布 zip の名前をそろえる | `1.4.0`・`release-1.4.0`・`evo-release-1.4.0.zip` |
| 1.3 系の修正版（`release/1.3.x`）・それ以前 | `J` を付けたまま | `1.3.2J`・`release-1.3.2J`・`evo-release-1.3.2J.zip` |

- タグと zip の名前は `J` の有無で処理を分けていない（`main` の `release.yml`・`build-release-zip.sh` も、`git archive` で直接 zip を作る `release/1.3.x` の `release.yml` も、タグ名をそのまま使う）
- 本体の版を比べる処理は、`J` の有無のどちらでも読めるようにし、`J` を外す所は 1 か所にまとめる（`EvoVersionRequirement::withoutJ()`（`manager/includes/version_requirement.class.inc.php`）が正で、manifest.json の `requires` の比べもこれを使う。`.github/scripts/element-version-lint.php` の `coreVersionOf()` も、このファイルを読み込んで呼ぶ）

`manager/includes/version.inc.php` の `$modx_version` は、開発中から次に出す版の番号にしておく（`main` は `1.4.0`、`release/1.3.x` は次の修正版の `1.3.3J`）。リリースを出したら、すぐ次の番号に上げる。`$modx_release_date` はリリースのときに更新する。正式版の前の版は配布しない（タグも GitHub の Release も作らない）。

## リリース前チェックリスト

- [ ] `manager/includes/version.inc.php` のバージョン番号更新
- [ ] ローカルでの動作確認（インストール・アップグレード）
- [ ] DB を変えた版はマイグレーションを足し、`manager/includes/setup/create_tables.sql` にも同じ変更を入れた。古い DB のコードが新しいファイルで動かなくなる版（入れ替えが必須の版）は、入れ替えのマイグレーションを足した。そうでない要素の本体・manifest.json の変更は `version` を上げた（書き方は [`migrations.md`](migrations.md) の「同梱の要素の manifest.json」）
- [ ] テストケースの実行
- [ ] 新しいマイグレーションを、古い版の DB から確かめた（[`upgrade-fixtures.md`](../../.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md) の道具で）
- [ ] 前の版の DB から `/install/` でアップデートし、同梱の要素の DB のコードが新しくなることを確かめた（新規インストールではなくアップデートで。決まりは [`migrations.md`](migrations.md) の「同梱の要素の manifest.json」）
- [ ] そのリリースのマイルストーン（`1.3.x` など）に、開いた Issue・PR が残っていない（残っていれば、入れるか次へ回すかを決める。下の「マイルストーン」）
- [ ] ドキュメントの更新
- [ ] リリースノートの準備（GitHub Release の説明文）。「アップグレード時の注意」は手順を書かずに modx.jp の[アップデート方法](https://modx.jp/docs/update.html)へ案内する。そのページが新しい版の動き（アップデーターの画面の流れ・メンテナンス表示の解ける時点・要る権限など）と合っているかをコードで照合し、食い違えば公開の前に modx.jp 側で直す

## 保守ブランチ（1.3 系・1.2 系）

main は次の版（1.4）の開発に使う。公開した版の修正版は、版ごとの保守ブランチから出す。

| ブランチ | 版 | 持っていくもの | 期間 |
| --- | --- | --- | --- |
| `main` | 次の版（1.4）の開発 | すべて | — |
| `release/1.3.x` | 1.3 系の修正版（1.3.1J など） | main で直した安全修正と不具合の修正 | 次の版の公開まで（期限は公開のときに決める） |
| `release/1.2.x` | 1.2 系の修正版 | 重大な脆弱性の修正だけ | 2027-02-28 まで |

`release/1.3.x` は、2026-11-28 の main の先端（`8f3d47bca`。`release-1.3.0J` のタグとの違いは `README.md`・`SECURITY.md` の文書だけ）から作った。保守ブランチへの変更も PR で行い、直接 push しない（ルールセットで `release/*` の削除・強制 push を止め、PR 経由に限っている。タグ `release-*` も削除と付け替えを止めている。main のマージには Lint を必須のチェックにしている）。

### 1.3 系へ持っていく範囲

- 持っていく: 安全修正と不具合の修正（main の PR の type が `fix` のもの）。利用者から見た動きが変わる修正（`仕様変更` のラベル）も、不具合の修正なら持っていく
- 持っていかない: 新機能・仕様の変更だけのもの・リファクタ・1.4 で消した機能の整理（type が `feat`・`refactor`・`perf`・`chore` のもの）。文書（`docs`）は、1.3 系の動きの説明が変わるものだけ
- 修正が 1.4 だけの作り（`ManagerAPI` の権限の判定など）に依存して、そのままでは当たらないときは、1.3 系の作りに合わせて書き直す。書き直せないとき・直し方が main と大きく変わるときは、PR を作らずに本人に返す
- 新機能でも、運用上の問題への手当てなどで、本人の判断で持っていくことがある（例: システムログの保存日数、#1933）。そのときは PR の本文に、本来は持っていかない種類であることと、本人の判断であることを書く

### 持っていく手順

1. main の PR をマージしたあと、`origin/release/1.3.x` から作業ブランチ（例: `fix/<番号>-<短い名前>-1.3`）を作る
2. main のマージコミットを `git cherry-pick -x -m 1 <マージコミット>` で当てる（squash でマージした PR は `-m 1` を付けない）。衝突したら、1.3 系の作りに合わせて解く
3. 1.3 系の動作要件（`README.md`。PHP 7.4 以上）の範囲で動くことを、adaptive-validation-runner の手順で `release/1.3.x` の上で確かめる
4. `release/1.3.x` 宛ての PR を作る。タイトルは main の PR と同じにして、先頭に `[1.3] ` を付ける。本文に main の PR の番号を書く（`Closes` は書かない。Issue は main の PR で閉じる）

### 1.3 系の修正版のリリース

1.3 系の修正版は、リリーストレイン方式で毎週月曜に出す（1.3.2J の 2026-12-14 から）。

- その月曜までに `release/1.3.x` にマージしたものを載せる。間に合わないものは待たずに次の週の便に回す
- main で直した不具合は、マージしたら早めに持っていく（上の「持っていく手順」）。互いに依存する修正が続くものや動きが変わるものは、main で 1 週ほど使ってから次の便に載せてよい
- その週に `release/1.3.x` へ入ったものが無ければ出さない
- 系列のマイルストーン `1.3.x` の期日は、次の月曜にする

1. `release/1.3.x` 宛てに、`manager/includes/version.inc.php` の `$modx_release_date` をリリース日にする PR を作ってマージする（`$modx_version` は前の便を出したときに上げてある）
2. 上の「基本手順」の 2 以降を、`main` を `release/1.3.x` と読み替えて行う（タグは `release/1.3.x` の先端に `release-1.3.1J` のように打つ。リリースノートの比較の起点は、前の 1.3 系のタグ）
3. 系列のマイルストーンの期日を次の月曜へ動かす（「リリース後の対応」の 4）
4. `release/1.3.x` 宛てに、`$modx_version` を次の修正版の番号（例: `1.3.4J`）に上げる PR を作ってマージする
5. `main` 宛てに、アップグレードの検証に使うタグの一覧を出した版に差し替える PR を作る（「リリース後の対応」の 5）

## マイルストーン

タスクの状態・時期・依存は GitHub の Issue で表す。リポジトリの中に、タスクの一覧や状態を書いたファイルは置かない。

- マイルストーンは系列ごとに 1 つ置く（`1.3.x`・`1.4`。次の系列は `1.5`）。版ごとには作らない
- 期日は、その系列の次のリリースの予定日にする（例: `1.3.x` は 1.3.1J の予定日）。予定が決まっていなければ期日を付けない
- 時期の決まった Issue と、保守ブランチへ持っていく PR（`[1.3]` の PR）にだけ、マイルストーンを付ける。時期の決まっていない Issue には付けない（「いつか」の扱い）
- リリースの前に、そのマイルストーンの開いた Issue・PR を見る。残っていれば、入れるのを待つか、マイルストーンを外して次へ回すかを決める
- リリースのあとは、マイルストーンを閉じずに期日を次の予定日へ動かす（「リリース後の対応」の 4）。閉じるのは、その系列の保守を終えるとき（例: 1.4 の公開で `1.3.x` の保守を終えたとき）だけ
- 長い計画のまとまり（例: ルーティング計画 #2060）は、親の Issue の sub-issue にし、順は依存（blocked by）で表す。依存先が閉じれば、止まっている扱いは自動で外れる
- 状態のラベルは使わない。進行中かどうかは Project 7「evolution-jp 開発」の Status（下の「Project の Status」）を正本とし、次に着手する候補の条件は exec-plan-runner スキルの `/next-task` を正本とする
- 非公開で扱うセキュリティ修正は公開の Issue やマイルストーンに載せない（先に直す決まりは `AGENTS.md` の判断優先順位、進め方は下の「セキュリティ修正のリリース」）

### Project の Status

Project 7「evolution-jp 開発」（org `modxcms-jp`）の Status は、Issue の進み具合を表す。Issue は、作ったときに Project の自動化（Auto-add to project）で Project に入る。

- 未対応: 着手すると決めていない（既定）
- 対応中: 着手すると決めた。決めた時点で付け、PR の前の実装・検証の間も付けておく。PR を Issue に紐づけたときも、Project の自動化で付く
- 完了: Issue を閉じたときに、Project の自動化で付く

途中でやめて手を離すときは、未対応に戻す。止まって人に返すだけのときは、対応中のままにする。

Status は `gh project item-edit` で変える。ID は引いて使う。

```bash
project_id=$(gh project view 7 --owner modxcms-jp --format json --jq .id)
# Status の欄の ID と、選択肢（未対応・対応中・完了）の ID
gh project field-list 7 --owner modxcms-jp --format json \
  --jq '.fields[] | select(.name == "Status") | {id, options}'
# Issue の項目 ID
gh api graphql -f query='{repository(owner:"modxcms-jp",name:"evolution-jp"){issue(number:<番号>){projectItems(first:10){nodes{id project{number}}}}}}' \
  --jq '.data.repository.issue.projectItems.nodes[] | select(.project.number == 7) | .id'
gh project item-edit --id <項目ID> --project-id "$project_id" --field-id <Status の欄の ID> --single-select-option-id <選択肢の ID>
```

対応中の Issue の番号は、`gh project item-list 7 --owner modxcms-jp --format json --limit 200 --query 'status:対応中' --jq '[.items[].content.number]'` で一度に取れる。

## セキュリティ修正のリリース

非公開のセキュリティアドバイザリで扱う修正は、公開の Issue・PR を使わずに進める。報告の窓口は `SECURITY.md`、修正の進め方（一時的な非公開フォークとフォーク内の PR）は `.claude/skills/advisory-runner/SKILL.md` を正本とする。ここには、アドバイザリを作ってから公開するまでの順序だけを書く。

1. アドバイザリを下書きにする。報告の窓口から届いた報告は受付（triage）の状態なので、Security タブで受け入れて下書きにする。自分で見つけたときは、新しく下書きを作る。影響する版（画面の Affected versions）を書く
2. 修正を advisory-runner で一時フォークの PR として作る。対象の版ごとに 1 本（main は `main` 宛て、1.3 系は `release/1.3.x` 宛て、1.2 系は `release/1.2.x` 宛て）
3. フォーク内の PR を確かめ、アドバイザリの画面からマージする。マージした時点で修正は公開の履歴に入るので、ここからアドバイザリの公開までを同じ日に行う
4. 版を上げてタグを作り、リリースを公開する。main は上の「基本手順」に、1.3 系は「1.3 系の修正版のリリース」に従う。1.2 系は、版を上げる PR を `release/1.2.x` 宛てに作ってマージしてから、`release/1.2.x` ブランチの `assets/docs/release-process.md` に従ってタグとリリースを行う（ZIP の作り方が main と違う）
5. アドバイザリの修正済みの版（画面の Patched versions）にリリースした版を書き、アドバイザリを公開する。CVE は必須にしない。取得する場合は、アドバイザリが下書きのうちに申請しておく
6. リリース告知では、アドバイザリへのリンクを添えてアップデートを呼びかける。悪用の手順は書かない

## リリース後の対応

1. リリース告知（modx.jp、フォーラム、SNS など）。modx.jp のダウンロードページやお知らせ記事の更新は、公式サイトのリポジトリ（`modxcms-jp/modxjp`）の手順に従う
2. 公開した版の保守ブランチ（`release/<版>.x`）を作り、上の「保守ブランチ」の表を直す
3. サポートする版が変わったら（1.3.0J の公開など）、`SECURITY.md` の「サポートする版」を直す。前の系のサポート終了日を決めている（#856 など）ときは、その日付をリリースノートの「前の系から上げる場合」と `SECURITY.md` に書き、modx.jp の告知・ダウンロードページにも入れる
4. 出した版の系列のマイルストーン（例: `1.3.x`）の期日を、次のリリースの予定日へ動かす。予定が決まっていなければ期日を外す。マイルストーンは閉じない（閉じるのは、その系列の保守を終えるときだけ。下の「マイルストーン」）

   ```bash
   # マイルストーンの番号を調べる
   gh api repos/modxcms-jp/evolution-jp/milestones --jq '.[]|[.number,.title]'
   # 期日を動かす
   gh api -X PATCH repos/modxcms-jp/evolution-jp/milestones/<番号> -f due_on=<YYYY-MM-DD>T00:00:00Z
   # 期日を外す（JSON の null を送る）
   gh api -X PATCH repos/modxcms-jp/evolution-jp/milestones/<番号> -F due_on=null
   ```

5. `main` の `.github/validation/upgrade-tags.txt`（夜間のアップグレードの検証に使うタグの一覧）で、出した版の系列の最後の行を、出した版に差し替える（例: `1.3.2J` → `1.3.4J`。系列の最初の版なら行を足す）。`release/1.3.x` から出したときも、`main` 宛ての PR で直す

## 参考リンク

- GitHub Actions ワークフロー: [.github/workflows/release.yml](../../.github/workflows/release.yml)

#!/usr/bin/env bash
# CI（.github/workflows/nightly-validation.yml）の検証ジョブの準備。リポジトリのルートで実行する。
#
# - Playwright を、版を固定して $RUNNER_TEMP/pw（リポジトリの外）に入れる
# - 後続のステップへ NODE_PATH・EVO_UID・EVO_GID を渡す（EVO_UID・EVO_GID は compose.validation.yml のビルド引数）
# - EVO_FAILURE_DIR も渡す（失敗したときの記録の置き場所。lib.js の recordFailure() とワークフローの成果物が使う）
# - EVO_PHP_VERSION があれば、その版の PHP の Dockerfile を作り、EVO_DOCKERFILE で後続のステップへ渡す
#   （temp/ に置く。manager/docker/Dockerfile の FROM だけを変える。references/environment.md の「ほかの PHP の版で検証するとき」）
set -euo pipefail

# Playwright の版の正本はここ（references/environment.md はこの値を指す）
playwright_version="1.49.1"

pw="${RUNNER_TEMP:?RUNNER_TEMP が無い}/pw"
mkdir -p "$pw"
(
    cd "$pw"
    npm init -y >/dev/null
    npm install --no-audit --no-fund "playwright@${playwright_version}"
    npx playwright install --with-deps chromium
)

{
    echo "NODE_PATH=${pw}/node_modules"
    echo "EVO_UID=$(id -u)"
    echo "EVO_GID=$(id -g)"
    echo "EVO_FAILURE_DIR=${RUNNER_TEMP}/failure"
} >> "${GITHUB_ENV:?GITHUB_ENV が無い}"

if [ -n "${EVO_PHP_VERSION:-}" ]; then
    case "$EVO_PHP_VERSION" in
        [0-9].[0-9]) ;;
        *) echo "EVO_PHP_VERSION は MAJOR.MINOR の形（例: 7.4）: ${EVO_PHP_VERSION}" >&2; exit 1 ;;
    esac
    # ビルドの基準（リポジトリのルート）の外に置くと、compose のビルドが読み込みを拒む。git の管理の外の temp/ に置く
    dockerfile="temp/Dockerfile.php${EVO_PHP_VERSION}"
    # FROM php:<版>-apache の行を名指しで置き換える（何行目かには頼らない）
    sed -E "s/^FROM php:[^ ]+-apache\$/FROM php:${EVO_PHP_VERSION}-apache/" manager/docker/Dockerfile > "$dockerfile"
    # 置き換えたあとに FROM が 1 行だけで、値が期待どおりであること
    if [ "$(grep -c '^FROM ' "$dockerfile")" != "1" ] || ! grep -qx "FROM php:${EVO_PHP_VERSION}-apache" "$dockerfile"; then
        echo "Dockerfile の FROM を php:${EVO_PHP_VERSION}-apache に置き換えられなかった" >&2
        exit 1
    fi
    # PHP 7.4 は Debian 11。apt のリポジトリがアーカイブへ移り、deb.debian.org のままでは apt-get install が 404 で止まる
    if [ "$EVO_PHP_VERSION" = "7.4" ]; then
        sed -i '/^FROM /a RUN sed -i "s|deb.debian.org|archive.debian.org|" /etc/apt/sources.list' "$dockerfile"
    fi
    echo "EVO_DOCKERFILE=${dockerfile}" >> "$GITHUB_ENV"
fi

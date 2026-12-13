#!/usr/bin/env bash
# CI（.github/workflows/nightly-validation.yml）の検証ジョブの準備。リポジトリのルートで実行する。
#
# - Playwright を、版を固定して $RUNNER_TEMP/pw（リポジトリの外）に入れる
# - 後続のステップへ NODE_PATH・EVO_UID・EVO_GID を渡す（EVO_UID・EVO_GID は compose.validation.yml のビルド引数）
# - EVO_PHP_VERSION があれば、その版の PHP の Dockerfile を作り、EVO_DOCKERFILE で後続のステップへ渡す
#   （manager/docker/Dockerfile の FROM だけを変える。references/environment.md の「ほかの PHP の版で検証するとき」）
set -euo pipefail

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
} >> "${GITHUB_ENV:?GITHUB_ENV が無い}"

if [ -n "${EVO_PHP_VERSION:-}" ]; then
    dockerfile="${RUNNER_TEMP}/Dockerfile.php${EVO_PHP_VERSION}"
    sed "1s/.*/FROM php:${EVO_PHP_VERSION}-apache/" manager/docker/Dockerfile > "$dockerfile"
    # PHP 7.4 は Debian 11。apt のリポジトリがアーカイブへ移り、deb.debian.org のままでは apt-get install が 404 で止まる
    if [ "$EVO_PHP_VERSION" = "7.4" ]; then
        sed -i '1a RUN sed -i "s|deb.debian.org|archive.debian.org|" /etc/apt/sources.list' "$dockerfile"
    fi
    echo "EVO_DOCKERFILE=${dockerfile}" >> "$GITHUB_ENV"
fi

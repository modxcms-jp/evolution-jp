#!/usr/bin/env bash
# インストール直後のサイトの確認: 公開側の表示 → ログインを含むスモーク → health:check → migrate:status（pending 0）。
# リポジトリのルートで、setup-site.js のあとに実行する（EVO_VALIDATE_NAME・NODE_PATH は呼び出し側が渡す）。
set -euo pipefail

app="${EVO_VALIDATE_NAME:-evo-validate}-app"
base="http://${EVO_BIND_IP:-127.0.0.1}:${EVO_HTTP_PORT:-80}"

echo "== 公開側の表示"
body="$(curl -fsS -H 'Accept-Language: ja' "${base}/")"
if ! grep -qi '</html>' <<<"$body"; then
    echo "公開側のトップが HTML として終わっていない" >&2
    exit 1
fi

echo "== スモーク（ログインを含む）"
node .github/validation/smoke.js

echo "== health:check"
docker exec -w /var/www/html "$app" php evo.php health:check

echo "== migrate:status"
status="$(docker exec -w /var/www/html "$app" php evo.php migrate:status)"
echo "$status"
if ! grep -Eq ', 0 pending$' <<<"$status"; then
    echo "未適用のマイグレーションがある" >&2
    exit 1
fi

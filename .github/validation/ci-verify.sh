#!/usr/bin/env bash
# インストール直後のサイトの確認: 公開側の表示 → ログインを含むスモーク → health:check → migrate:status（pending 0）。
# リポジトリのルートで、setup-site.js のあとに実行する（EVO_VALIDATE_NAME・NODE_PATH は呼び出し側が渡す）。
set -euo pipefail

app="${EVO_VALIDATE_NAME:-evo-validate}-app"
base="http://${EVO_BIND_IP:-127.0.0.1}:${EVO_HTTP_PORT:-80}"

echo "== 版"
php_version="$(docker exec "$app" php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
db="${EVO_VALIDATE_NAME:-evo-validate}-db"
db_version="$(docker exec "$db" sh -c 'c=mariadb; command -v mariadb >/dev/null 2>&1 || c=mysql; "$c" -uuser -ppassword evodb -N -e "SELECT VERSION()"')"
echo "PHP ${php_version} / DB ${db_version}"
if [ -n "${EVO_PHP_VERSION:-}" ] && [ "$php_version" != "$EVO_PHP_VERSION" ]; then
    echo "PHP の版が期待と違う（期待 ${EVO_PHP_VERSION}、実際 ${php_version}）" >&2
    exit 1
fi
# EVO_DB_IMAGE が mysql:5.7 のように MAJOR.MINOR の版なら、DB の版もそれで始まること
db_image="${EVO_DB_IMAGE:-}"
db_tag="${db_image##*:}"
if [[ "$db_image" == mysql:* && "$db_tag" =~ ^[0-9]+\.[0-9]+$ && "$db_version" != "${db_tag}"* ]]; then
    echo "DB の版が期待と違う（期待 ${EVO_DB_IMAGE}、実際 ${db_version}）" >&2
    exit 1
fi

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

# 警告の有無は構成で変わるので、最後まで動いて件数が出ることだけを見る
echo "== config:check"
config_check="$(docker exec -w /var/www/html "$app" php evo.php config:check || true)"
echo "$config_check"
grep -q ' warning(s)$' <<< "$config_check"

echo "== migrate:status"
status="$(docker exec -w /var/www/html "$app" php evo.php migrate:status)"
echo "$status"
if ! grep -Eq ', 0 pending$' <<<"$status"; then
    echo "未適用のマイグレーションがある" >&2
    exit 1
fi

#!/usr/bin/env bash
# php evo.php system:upgrade の成功・失敗・巻き戻しを場面ごとに流し、出力・終了コード・残るファイル・DB を書き出す。
# 処理を移す前後で 2 回流し、結果のディレクトリを diff -r で比べる（動きが変わっていないことの確かめ）。
#
# 使い方: bash .github/validation/system-upgrade-scenarios.sh <サイトのディレクトリ> <検証環境の名前> <結果のディレクトリ> [--fetch] [--only=<場面>,...]
#
# <サイトのディレクトリ> は使い捨ての clone。場面ごとに、中身を消して初めの状態へ戻し、DB も作り直す。用意のしかた:
#   git clone --no-hardlinks --separate-git-dir=<作業用>/site.git <リポジトリ> <作業用>/site
#   git -C <作業用>/site checkout --detach <コミット>
#   （<作業用>/site で）検証環境を起動して setup-site.js --sample --editor でインストールする
#   touch <作業用>/site/.upgrade-scenarios-disposable
# この目印が無い・app コンテナがそのディレクトリをマウントしていないときは、何も変えずに止まる。
# 初めの状態（インストールで増えたファイルと DB）は、初回に <サイトのディレクトリ>.state/ へ控えて使い回す。
# 移したあとのコードを比べるときは、サイトで git checkout してから、同じ引数（結果の場所だけ変える）で流す。
# 配布物の zip は、そのときのサイトの HEAD から作る。
#
# 2 つの結果を比べられるように、files.txt は初めの状態と配布物との差だけを書く（本体のファイルが増えても変わらない）。
# 信号の場面（sigint・shutdown・rollback-incomplete）は、pcntl を足した使い捨てのイメージ <検証環境の名前>-pcntl を作って流す。
# 期待と違う場面があれば NG を出して終了コード 1。
# --fetch を付けると、GitHub へ通信する場面 fetch も流す。--only は場面を選ぶ（調べるとき用）。
# 所要時間は <結果のディレクトリ>.times に書く（diff の対象にしないため、結果の外）。
# 必要なもの: docker・git・python3・curl・script（util-linux）
set -euo pipefail
umask 022

usage() { echo "usage: $0 <site-dir> <env-name> <result-dir> [--fetch] [--only=a,b]" >&2; exit 2; }
die() { echo "error: $*" >&2; exit 1; }

[ $# -ge 3 ] || usage
site_arg="$1"; name="$2"; result_arg="$3"; shift 3
fetch=0; only=""
for arg in "$@"; do
    case "$arg" in
        --fetch) fetch=1 ;;
        --only=*) only="${arg#--only=}" ;;
        *) usage ;;
    esac
done

here="$(cd "$(dirname "$0")" && pwd)"
helper="$here/system-upgrade-scenarios.py"
app="$name-app"
db="$name-db"
marker=".upgrade-scenarios-disposable"

# ---- 使い捨てのサイトかの確かめ（ここを通るまで、何も消さない） ----
[ -d "$site_arg" ] || die "no such directory: $site_arg"
site="$(cd "$site_arg" && pwd -P)"
[ -f "$site/$marker" ] || die "$site/$marker is missing. This script deletes and restores the directory; run it only on a throwaway clone."
[ -f "$site/.git" ] || die "$site/.git must be a file (clone with --separate-git-dir)."
gitdir="$(git -C "$site" rev-parse --absolute-git-dir)"
case "$gitdir" in */worktrees/*) die "$site is a git worktree, not a clone." ;; esac
mounted="$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/var/www/html"}}{{.Source}}{{end}}{{end}}' "$app")" || die "container $app is not found"
[ "$mounted" = "$site" ] || die "$app mounts '$mounted', not $site"

[ ! -e "$result_arg" ] || [ -z "$(ls -A "$result_arg")" ] || die "the result directory is not empty: $result_arg"
mkdir -p "$result_arg"
result="$(cd "$result_arg" && pwd -P)"
case "$result/" in "$site"/*) die "the result directory must be outside the site" ;; esac
times="$result.times"
: > "$times"

state="$site.state"
work="$state/run"
scn="$work/scn"
url="http://$(docker port "$app" 8080/tcp | head -n1)"

py() { python3 -I "$helper" "$@"; }
sql() { docker exec -i "$db" mariadb -uroot -ppassword -N evodb -e "$1"; }
in_app() { docker exec -w /var/www/html "$app" "$@"; }

pcntl_container="$name-pcntl"
pcntl_started=0
lock_pid=""
cleanup() {
    rc=$?
    [ "$pcntl_started" = 0 ] || docker rm -f "$pcntl_container" >/dev/null 2>&1 || true
    [ -z "$lock_pid" ] || { rm -f "$work/hold"; in_app rm -f /tmp/evo-scn-hold || true; wait "$lock_pid" || true; }
    exit "$rc"
}
trap cleanup EXIT

# ---- 初めの状態 ----
clear_site() {
    # ほかのユーザーの場面で root が作ったファイルと、書けなくした場面を戻してから消す
    docker exec -u root "$app" find /var/www/html -xdev -user root -exec chown -h www-data:www-data {} +
    find "$site" -xdev -type d ! -perm -u+w -exec chmod u+w {} +
    find "$site" -mindepth 1 -maxdepth 1 ! -name .git -exec rm -rf {} +
}

mkdir -p "$state"
if [ ! -f "$state/extras.tar" ]; then
    echo "初回: インストールで増えたファイルと DB を控える ($state)"
    [ -f "$site/manager/includes/config.inc.php" ] || die "the site is not installed"
    dirty="$(git -C "$site" status --porcelain | grep -v "^?? $marker\$" | grep -v '^?? \.htaccess$' || true)"
    [ -z "$dirty" ] || die "tracked files are modified in the site: $dirty"
    (cd "$site" && python3 -I -c '
import os, subprocess, sys
tracked = set(subprocess.check_output(["git", "ls-files", "-z"]).decode().split("\0"))
dirs = {"/".join(p.split("/")[:i]) for p in tracked for i in range(1, len(p.split("/")))}
for d, subdirs, files in os.walk("."):
    for n in sorted(subdirs + files):
        p = os.path.normpath(os.path.join(d, n))
        if p == ".git" or p in tracked or p in dirs or p.startswith(("temp/logs/", "temp/upgrade", "temp/backup/pre-upgrade-")):
            continue
        sys.stdout.write(p + "\0")
') > "$state/extras.list"
    tar -C "$site" --null --no-recursion -T "$state/extras.list" -cpf "$state/extras.tar.tmp"
    docker exec "$db" mariadb-dump -uroot -ppassword evodb > "$state/db.sql"
    mv "$state/extras.tar.tmp" "$state/extras.tar"
fi

rm -rf "$work"
mkdir -p "$scn" "$work/package"
clear_site
git -C "$site" checkout -q -f HEAD -- .
tar -C "$site" -xpf "$state/extras.tar"
tar -C "$site" -cpf "$work/base.tar" --exclude=./.git .
py scan "$site" > "$work/base.json"

git -C "$site" archive --format=tar HEAD | tar -C "$work/package" -xf -
py zips "$work/package" "$scn"
py scan "$work/package" fixed-modes > "$work/package.json"
cat > "$scn/usr1.php" <<'PHP'
<?php
// SIGUSR1 で、差し替えの最中の Fatal と同じように処理を終わらせる（auto_prepend_file）
if (function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGUSR1, static function () {
        exit(255);
    });
}
PHP
docker exec -u root "$app" rm -rf /tmp/evo-scn
docker cp -q "$scn" "$app":/tmp/evo-scn
docker exec -u root "$app" chmod -R a+rX /tmp/evo-scn

php_version="$(in_app php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')"
echo "PHP $php_version / $(git -C "$site" rev-parse --short HEAD)"
# 差し替えの途中で終了したとき（shutdown・rollback-incomplete）の終了コードは、7.4 では 255 になる
ended_code=1
[ "$php_version" != 7.4 ] || ended_code=255

reset_site() {
    clear_site
    tar -C "$site" -xpf "$work/base.tar"
    sql 'drop database evodb; create database evodb'
    docker exec -i "$db" mariadb -uroot -ppassword evodb < "$state/db.sql"
}

# pcntl のある使い捨てのコンテナ（信号の場面で使う）
start_pcntl() {
    [ "$pcntl_started" = 0 ] || return 0
    local image network id tag
    image="$(docker inspect -f '{{.Config.Image}}' "$app")"
    id="$(docker inspect -f '{{.Image}}' "$app")"
    tag="$pcntl_container:${id:7:12}"
    if ! docker image inspect "$tag" >/dev/null 2>&1; then
        echo "pcntl を足したイメージを作る ($tag)"
        printf 'FROM %s\nUSER root\nRUN docker-php-ext-install pcntl\nUSER www-data\n' "$image" \
            | docker build -q -t "$tag" - >/dev/null
    fi
    network="$(docker inspect -f '{{range $k, $v := .NetworkSettings.Networks}}{{$k}}{{end}}' "$app")"
    docker run -d --rm --name "$pcntl_container" --network "$network" -w /var/www/html \
        -v "$site":/var/www/html -v "$scn":/tmp/evo-scn:ro -v "$site/manager/docker/php.ini":/usr/local/etc/php/php.ini:ro \
        --entrypoint sleep "$tag" infinity >/dev/null
    pcntl_started=1
}

# ---- 場面の結果 ----
dir=""
rc=0
snapshot_before() {
    py scan "$site" > "$work/before.json"
}

# コマンドを流して stdout・stderr・終了コードを $dir に置く
upgrade() {
    rc=0
    in_app php evo.php system:upgrade "$@" < /dev/null > "$work/stdout" 2> "$work/stderr" || rc=$?
}

record() {
    local f http
    for f in stdout stderr; do
        py normalize < "$work/$f" > "$dir/$f.txt"
    done
    echo "$rc" > "$dir/exitcode.txt"
    py scan "$site" > "$work/now.json"
    py report "$work/base.json" "$work/package.json" "$work/now.json" > "$dir/files.txt"
    py changed "$work/before.json" "$work/now.json" > "$dir/changed.txt"
    if [ -d "$site/temp/upgrade" ]; then
        (cd "$site/temp/upgrade" && find . -mindepth 1 -maxdepth 3 ! -path '*/backup/*/*' ! -path '*/package/*' | LC_ALL=C sort) \
            | py normalize > "$dir/upgrade-dir.txt"
    else
        echo '(no temp/upgrade)' > "$dir/upgrade-dir.txt"
    fi
    {
        echo '[migrations]'
        sql 'select id from modx_migrations order by id'
        echo '[settings_version]'
        sql "select setting_value from modx_system_settings where setting_name='settings_version'"
    } > "$dir/db.txt"
    # 前の場面の OPcache と realpath キャッシュ（120 秒。manager/ をリンクにした場面が残ると 500 になる）を捨てる
    docker exec -u root "$app" apache2ctl graceful >/dev/null 2>&1
    sleep 1
    http="$(curl -s -o /dev/null -w '%{http_code}' -H 'Accept-Language: ja' --max-time 60 "$url/" || true)"
    echo "$http" > "$dir/http.txt"
}

failed=0
# check <期待する終了コード> <stdout か stderr にあるはずの文>...
check() {
    local expected="$1" text problems=""
    shift
    [ "$rc" = "$expected" ] || problems="exit $rc (expected $expected)"
    for text in "$@"; do
        grep -qF -- "$text" "$dir/stdout.txt" "$dir/stderr.txt" || problems="$problems; no '$text'"
    done
    verdict "$problems"
}
# check_that <説明> <コマンド>...: 追加の確かめ
check_that() {
    local label="$1"
    shift
    "$@" >/dev/null 2>&1 || verdict "$label"
}
verdict() {
    if [ -n "$1" ]; then
        echo "NG $current: ${1#; }" | tee -a "$result/summary.txt"
        failed=1
    fi
}
unchanged() { check_that 'files changed' grep -qx '(none)' "$dir/changed.txt"; }

current=""
scenario() {
    current="$1"
    if [ -n "$only" ] && [[ ",$only," != *",$current,"* ]]; then
        return 1
    fi
    dir="$result/$current"
    mkdir -p "$dir"
    started=$(date +%s.%N)
    reset_site
    echo "== $current"
}
finish() {
    python3 -I -c "print(f'$current {$(date +%s.%N) - $started:.1f}')" >> "$times"
    grep -q "^NG $current:" "$result/summary.txt" 2>/dev/null || echo "OK $current" >> "$result/summary.txt"
}

zips_in=/tmp/evo-scn
ok=(--zip="$zips_in/ok.zip" --yes --driver=php)

user_files() {
    echo 'my snippet' > "$site/assets/snippets/my_snippet.txt"
    echo '# user htaccess of manager' > "$site/manager/.htaccess"
    local theme
    theme="$(find "$site/manager/media/style" -mindepth 1 -maxdepth 1 -type d ! -name common | LC_ALL=C sort | head -n1)"
    echo '<?php // user theme config' > "$theme/config.php"
    mkdir "$site/manager/media/style/MyTheme"
    echo 'body { color: #333; }' > "$site/manager/media/style/MyTheme/style.css"
}
# 利用者のファイルが残っているか（初めの状態からの差に、消えた・変わったものとして出ないか）
kept() {
    local file
    for file in assets/snippets/my_snippet.txt manager/.htaccess manager/media/style/MyTheme/style.css; do
        check_that "$file is gone" test -f "$site/$file"
    done
    check_that 'theme config.php is gone' sh -c "grep -qs 'user theme config' '$site'/manager/media/style/*/config.php"
}

# ---- 成功 ----
if scenario success; then
    user_files; snapshot_before
    upgrade "${ok[@]}"; record
    check 0 'Upgrade finished: '; kept
    finish
fi

if scenario success-options; then
    user_files; snapshot_before
    upgrade "${ok[@]}" --backup-zip --base-url=/; record
    check 0 'Upgrade finished: ' 'Zip of the site files: '; kept
    zip_file="$(find "$site/temp/upgrade" -name 'site-files-*.zip')"
    if [ -n "$zip_file" ]; then
        py zipcheck "$zip_file" "$work/base.json" > "$dir/backup-zip.txt"
        stat -c 'mode %a' "$zip_file" >> "$dir/backup-zip.txt"
    else
        verdict 'no zip of the site files'
    fi
    finish
fi

if scenario no-install; then
    rm -rf "$site/install"; snapshot_before
    upgrade "${ok[@]}"; record
    check 0 'Upgrade finished: '
    check_that 'install/ was created' test ! -e "$site/install"
    finish
fi

if scenario same-version; then
    upgrade "${ok[@]}"
    [ "$rc" = 0 ] || die 'same-version: the first upgrade failed'
    snapshot_before
    upgrade "${ok[@]}"; record
    check 1 'which is not newer'; unchanged
    finish
fi

# ---- 巻き戻し ----
for place in assets:assets/snippets/upgrade_probe.txt root:upgrade_probe.txt; do
    if scenario "rollback-${place%%:*}"; then
        mkdir "$site/${place#*:}"; snapshot_before
        upgrade "${ok[@]}"; record
        check 1 'Replaced manager/' 'Not a regular file' 'Rolled back.'
        finish
    fi
done

if scenario migrate-fail; then
    snapshot_before
    upgrade --zip="$zips_in/fail.zip" --yes --driver=php; record
    check 1 'the database update did not finish'
    check_that 'public side is not 503' grep -qx 503 "$dir/http.txt"
    check_that 'backup/ is gone' sh -c "ls -d '$site'/temp/upgrade/*/backup"
    finish
fi

# ---- 確認の問い合わせ ----
if scenario not-interactive; then
    snapshot_before
    upgrade --zip="$zips_in/ok.zip" --driver=php; record
    check 1 'Refusing to continue'
    finish
fi

if scenario answer-no; then
    snapshot_before
    rc=0
    : > "$work/stdout"
    : > "$work/stderr"
    # 端末を作り、問い合わせが出てから n を打つ（stderr も端末の出力にまとまる）
    {
        for _ in $(seq 600); do
            grep -qF 'Continue? [y/N]' "$work/stdout" && break
            sleep 0.2
        done
        printf 'n\r'
    } | script -qfec "docker exec -it -w /var/www/html $app php evo.php system:upgrade --zip=$zips_in/ok.zip --driver=php" /dev/null \
        > "$work/stdout" || rc=$?
    record
    check 1 'Aborted.'
    check_that 'the work directory remains' sh -c "! ls -d '$site'/temp/upgrade/*/"
    finish
fi

# ---- 差し替えの前に止まる（配布物） ----
for case in 'evil:Unsafe entry in zip' 'php:needs PHP 99.0.0' 'broken:Cannot open the zip' 'missing:Zip not found'; do
    if scenario "stop-zip-${case%%:*}"; then
        snapshot_before
        upgrade --zip="$zips_in/${case%%:*}.zip" --yes --driver=php; record
        check 1 "${case#*:}"
        check_that 'the work directory remains' sh -c "! ls -d '$site'/temp/upgrade/*/"
        check_that 'escape.txt was written' sh -c "test -z \"\$(find '$site' -name escape.txt)\""
        finish
    fi
done

# ---- 差し替えの前に止まる（サイトの状態） ----
stop_site() {
    upgrade "${ok[@]}"; record
    check 1 "$1"; unchanged
}

if scenario stop-site-pending; then
    sql "update modx_system_settings set setting_value='1.3.0J' where setting_name='settings_version'"
    snapshot_before; stop_site 'unfinished update'; finish
fi
if scenario stop-site-myisam; then
    sql 'alter table modx_site_htmlsnippets engine=MyISAM'
    snapshot_before; stop_site 'site_htmlsnippets'
    check_that 'the work directory remains' sh -c "! ls -d '$site'/temp/upgrade/*/"
    finish
fi
if scenario stop-site-unwritable; then
    chmod 555 "$site/assets/snippets"
    snapshot_before; stop_site 'not writable by this user'; finish
fi
if scenario stop-site-link-file; then
    echo 'linked' > "$site/assets/upgrade_link_target.txt"
    ln -s ../upgrade_link_target.txt "$site/assets/snippets/upgrade_probe.txt"
    snapshot_before; stop_site 'symbolic links'; finish
fi
if scenario stop-site-link-manager; then
    mv "$site/manager" "$site/manager_real"
    ln -s manager_real "$site/manager"
    snapshot_before; stop_site 'manager/ is a symbolic link'; finish
fi
if scenario stop-site-other-user; then
    snapshot_before
    rc=0
    docker exec -u root -w /var/www/html "$app" php evo.php system:upgrade "${ok[@]}" \
        < /dev/null > "$work/stdout" 2> "$work/stderr" || rc=$?
    record
    check 1 'not by the user running this command'; unchanged
    finish
fi

if scenario stale-workdir; then
    stale="$site/temp/upgrade/20200101-000000-00000000000000000000000000000000"
    keep="$site/temp/upgrade/20200102-000000-11111111111111111111111111111111"
    mkdir -p "$stale" "$keep/backup"
    echo stale > "$stale/package.zip"
    echo keep > "$keep/backup/keep.txt"
    snapshot_before
    upgrade "${ok[@]}"; record
    check 0 'Upgrade finished: '
    check_that 'the old work directory remains' test ! -e "$stale"
    check_that 'the work directory with backup/ was removed' test -f "$keep/backup/keep.txt"
    finish
fi

if scenario locked; then
    mkdir -p "$site/temp/upgrade"
    in_app sh -c 'touch /tmp/evo-scn-hold'
    : > "$work/hold"
    in_app php -r '$h = fopen("temp/upgrade/.lock", "c"); if (!flock($h, LOCK_EX)) { exit(1); } echo "locked\n";
        for ($i = 0; $i < 3000 && file_exists("/tmp/evo-scn-hold"); $i++) { usleep(100000); clearstatcache(); }' > "$work/hold" &
    lock_pid=$!
    for _ in $(seq 100); do grep -q locked "$work/hold" && break; sleep 0.1; done
    grep -q locked "$work/hold" || die 'locked: could not take the lock'
    snapshot_before
    stop_site 'Another php evo.php system:upgrade is running.'
    in_app rm -f /tmp/evo-scn-hold
    wait "$lock_pid"
    lock_pid=""
    finish
fi

# ---- 信号 ----
# run_signal <INT|USR1> <移すか(0|1)>: slow.zip を流し、assets/ の書き込みの途中で信号を送る。
# 当たった瞬間を確かめるため、プロセスを SIGSTOP で止めてから、途中であることを見て、信号を送り、再開する。
# 負荷が高いと止めるのが間に合わないことがあるので、外れたら初めの状態に戻して 3 回まで試す
run_signal() {
    local signal="$1" move="$2" attempt
    start_pcntl
    for attempt in 1 2 3; do
        [ "$attempt" = 1 ] || { echo "   signal missed; retry $attempt"; reset_site; }
        signal_once "$signal" "$move"
        [ "$hit" != hit ] || break
    done
    echo "signal $signal during the replacement: $hit" > "$dir/signal.txt"
    record
    check_that 'the signal missed the replacement' test "$hit" = hit
}

hit="miss"
signal_once() {
    local signal="$1" move="$2" prepend=() pid="" runner watcher count backup
    hit="miss"
    [ "$signal" != USR1 ] || prepend=(-d auto_prepend_file=/tmp/evo-scn/usr1.php)
    snapshot_before
    rc=0
    docker exec -w /var/www/html "$pcntl_container" php "${prepend[@]}" evo.php system:upgrade \
        --zip="$zips_in/slow.zip" --yes --driver=php < /dev/null > "$work/stdout" 2> "$work/stderr" &
    runner=$!
    # 最初の 1 個ができたらすぐ止める（間に合わせるため、待つ間は sleep しない）
    docker exec "$pcntl_container" timeout 120 sh -c '
        until pid=$(pidof php); do sleep 0.05; done
        while [ ! -e /var/www/html/assets/upgrade_slow/0000.txt ]; do [ -d /proc/$pid ] || exit 1; done
        kill -STOP $pid && echo $pid' > "$work/pid" &
    watcher=$!
    if wait "$watcher"; then
        pid="$(cat "$work/pid")"
        count="$(find "$site/assets/upgrade_slow" -type f | wc -l)"
        if [ "$count" -lt 5000 ] && grep -qF 'Replacing the files.' "$work/stdout" \
            && ! grep -qE '^Wrote [0-9]+ file\(s\) under assets/' "$work/stdout"; then
            hit="hit"
            if [ "$move" = 1 ]; then
                backup="$(find "$site/temp/upgrade" -mindepth 3 -maxdepth 3 -path '*/backup/manager')"
                [ -n "$backup" ] || die 'backup/manager is not found'
                mv "$backup" "$backup.moved"
            fi
            docker exec "$pcntl_container" sh -c "kill -$signal $pid; kill -CONT $pid"
        else
            docker exec "$pcntl_container" sh -c "kill -CONT $pid"
        fi
    fi
    wait "$runner" || rc=$?
}

if scenario sigint; then
    run_signal INT 0
    check 0 'Upgrade finished: '
    finish
fi
if scenario shutdown; then
    run_signal USR1 0
    check "$ended_code" 'The process ended during the replacement.' 'Rolled back.'
    finish
fi
if scenario rollback-incomplete; then
    run_signal USR1 1
    check "$ended_code" 'Rollback incomplete.' 'backup/manager is missing'
    finish
fi

# ---- GitHub からの取得（--fetch のときだけ） ----
if [ "$fetch" = 1 ]; then
    for case in 'fetch:' 'fetch-old-tag:--tag=release-1.3.0J'; do
        if scenario "${case%%:*}"; then
            sed -i "s/^\(\s*\$modx_version\s*=\s*\)'[^']*'/\1'1.3.1J'/" "$site/manager/includes/version.inc.php"
            sql "update modx_system_settings set setting_value='1.3.1J' where setting_name='settings_version'"
            snapshot_before
            # mysqldump の無い検証環境では、既定の --driver のままだと取得の前に止まる
            args=(--driver=php)
            [ -z "${case#*:}" ] || args+=("${case#*:}")
            upgrade "${args[@]}"; record
            if [ -z "${case#*:}" ]; then
                # 1.3.4J までの zip には modx_php_min が無いので、確認の問い合わせより前に止まる
                check 1 'SHA-256 verified.' 'does not declare the minimum PHP version'
            else
                check 1 'is not newer than the installed version'
            fi
            unchanged
            finish
        fi
    done
fi

reset_site
echo "total(wall, with preparation) $SECONDS" >> "$times"
[ -f "$result/summary.txt" ] || die 'no scenario ran'
echo
cat "$result/summary.txt"
echo "results: $result  times: $times"
exit "$failed"

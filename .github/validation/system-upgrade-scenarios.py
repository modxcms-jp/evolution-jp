#!/usr/bin/env python3
"""system-upgrade-scenarios.sh の補助（検証用の zip・ファイルの一覧・結果の整形）。直接は使わない。

一覧は、初めの状態（base）と配布物（package）との差だけを出す。処理をクラスへ移すと本体のファイルが
変わるので、中身のハッシュを並べると、移す前後の結果を比べられないため。
"""
import hashlib
import json
import os
import re
import stat
import sys
import zipfile

NEW_VERSION = '1.4.99'
SLOW_FILES = 5000
SKIP = ('.git', 'temp/logs', 'temp/cache')


def zips(source, out):
    """git archive を展開したもの（source）を 1.4.99 の配布物にして、場面ごとの zip を out に作る。"""
    version_file = os.path.join(source, 'manager/includes/version.inc.php')
    with open(version_file, encoding='utf-8') as handle:
        version = handle.read()
    version, count = re.subn(r"(?m)^(\s*\$modx_version\s*=\s*)(['\"])[^'\"]*\2", r"\g<1>'%s'" % NEW_VERSION, version)
    if count != 1:
        sys.exit('version.inc.php の modx_version を書き換えられない')
    write(version_file, version)
    write(os.path.join(source, 'manager/includes/migrations/20991231_000000_upgrade_probe.php'), migration('return;'))
    write(os.path.join(source, 'assets/snippets/upgrade_probe.txt'), 'upgrade probe (assets)\n')
    write(os.path.join(source, 'upgrade_probe.txt'), 'upgrade probe (root)\n')

    entries = {}
    for directory, _, files in os.walk(source):
        for name in files:
            path = os.path.join(directory, name)
            with open(path, 'rb') as handle:
                entries[os.path.relpath(path, source)] = handle.read()

    def build(name, extra):
        merged = dict(entries)
        merged.update(extra)
        with zipfile.ZipFile(os.path.join(out, name), 'w', zipfile.ZIP_DEFLATED) as archive:
            for path in sorted(merged):
                info = zipfile.ZipInfo(path, date_time=(2026, 1, 1, 0, 0, 0))
                info.compress_type = zipfile.ZIP_DEFLATED
                info.external_attr = (stat.S_IFREG | 0o644) << 16
                archive.writestr(info, merged[path])

    build('ok.zip', {})
    build('fail.zip', {'manager/includes/migrations/20991231_000000_upgrade_probe.php':
                       migration("throw new RuntimeException('upgrade probe: this migration fails');").encode()})
    build('evil.zip', {'../escape.txt': b'escape\n'})
    build('php.zip', {'manager/includes/version.inc.php':
                      re.sub(r"(?m)^(\s*\$modx_php_min\s*=\s*)(['\"])[^'\"]*\2", r"\g<1>'99.0.0'", version).encode()})
    build('slow.zip', {'assets/upgrade_slow/%04d.txt' % i: b'slow %d\n' % i for i in range(SLOW_FILES)})
    write(os.path.join(out, 'broken.zip'), 'this is not a zip\n')


def migration(body):
    return "<?php\n\nreturn static function () {\n    %s\n};\n" % body


def write(path, text):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, 'w', encoding='utf-8') as handle:
        handle.write(text)


def sha(path):
    digest = hashlib.sha256()
    with open(path, 'rb') as handle:
        # config.inc.php は書き直した時刻（$lastInstallTime）が入るので、その値を除いて比べる
        if re.search(r'(^|/)manager[^/]*/includes/config\.inc\.php$', path):  # 名前を変えた manager_real/ なども含む
            digest.update(re.sub(rb'(\$lastInstallTime\s*=\s*)[0-9]+', rb'\g<1>0', handle.read()))
        for chunk in iter(lambda: handle.read(65536), b''):
            digest.update(chunk)
    return digest.hexdigest()


def scan(root, fixed_modes=False):
    """{相対パス: [種類, 権限, ハッシュかリンク先]}。fixed_modes は配布物用（system:upgrade が 0644・0755 にそろえる）。"""
    result = {}

    def walk(rel):
        for name in sorted(os.listdir(os.path.join(root, rel))):
            path = rel + name
            if path in SKIP:
                continue
            full = os.path.join(root, path)
            info = os.lstat(full)
            mode = '%04o' % stat.S_IMODE(info.st_mode)
            if stat.S_ISLNK(info.st_mode):
                result[path] = ['link', '-', os.readlink(full)]
            elif stat.S_ISDIR(info.st_mode):
                result[path] = ['dir', '0755' if fixed_modes else mode, '-']
                walk(path + '/')
            else:
                try:
                    digest = sha(full)
                except PermissionError:
                    digest = 'unreadable'
                result[path] = ['file', '0644' if fixed_modes else mode, digest]

    walk('')
    return result


def load(path):
    with open(path, encoding='utf-8') as handle:
        return json.load(handle)


def volatile(path):
    """流すたびに中身が変わるもの（zip の中の時刻・DB のスナップショットの日時）。"""
    return (path.startswith('temp/upgrade/') and path.endswith('.zip')) or path.startswith('temp/backup/pre-upgrade-')


def masked(text):
    """パスに入る日時と乱数を置き換える。一覧のハッシュは、比べるために残す。"""
    text = re.sub(r'(?<=pre-upgrade-)[0-9]{4}-[0-9]{2}-[0-9]{2}-[0-9]{6}', '<DATETIME>', text)
    text = re.sub(r'[0-9]{8}-[0-9]{6}-[0-9a-f]{32}', '<WORK>', text)
    return re.sub(r'(?<![0-9a-f])[0-9a-f]{32}(?![0-9a-f])', '<TOKEN>', text)


def emit(rows):
    """[(パス, 行)] を出す。1 つのフォルダーに 100 を超えて並ぶもの（slow.zip の 5,000 個）は、件数とハッシュの 1 行にする。"""
    folders = {}
    for path, line in rows:
        folders.setdefault(os.path.dirname(path), []).append(line)
    done = set()
    for path, line in rows:
        folder = os.path.dirname(path)
        if len(folders[folder]) <= 100:
            print(masked(line))
        elif folder not in done:
            done.add(folder)
            digest = hashlib.sha256('\n'.join(folders[folder]).encode()).hexdigest()
            print(masked('%s/* (%d entries) %s' % (folder, len(folders[folder]), digest)))


def describe(path, entry, ref_path, base, package):
    kind, mode, value = entry
    if kind == 'link':
        return '%s link -> %s' % (path, value)
    if kind == 'dir':
        return '%s/ %s' % (path, mode)
    if volatile(path):
        label = '<VOLATILE>'
    elif base.get(ref_path, [None, None, None])[2] == value:
        label = '=base'
    elif package.get(ref_path, [None, None, None])[2] == value:
        label = '=package'
    else:
        label = value
    return '%s %s %s' % (path, mode, label)


def top_missing(missing, present):
    """無くなったパスのうち、親も無いものは親の 1 行にまとめる。"""
    gone = set(missing)
    lines = []
    for path in sorted(gone):
        parts = path.split('/')
        if any('/'.join(parts[:i]) in gone for i in range(1, len(parts))):
            continue
        lines.append(path + ('/ (whole tree)' if any(p.startswith(path + '/') for p in present) else ''))
    return lines


def report(base_file, package_file, now_file):
    base, package, now = load(base_file), load(package_file), load(now_file)

    works = sorted({p.split('/')[2] for p in now if re.match(r'temp/upgrade/[0-9]{8}-[0-9]{6}-[0-9a-f]{32}(/|$)', p)})
    label = {name: '<WORK%d>' % (i + 1) for i, name in enumerate(works)}

    def shown(path):
        for name, text in label.items():
            path = path.replace(name, text)
        return path

    # 作業用のディレクトリの中の backup/・package/ は、写し元（base・配布物）との差だけを出す
    mirrors = {}
    site = {}
    for path, entry in now.items():
        # 場面 stop-site-link-manager が名前を変えた manager/ も、写しとして比べる
        if path == 'manager_real' or path.startswith('manager_real/'):
            mirrors.setdefault(('manager_real', 'backup'), {})['manager' + path[len('manager_real'):]] = (path, entry)
            continue
        match = re.match(r'(temp/upgrade/[^/]+/(backup|package))/(.+)$', path)
        if not match:
            site[path] = entry
            continue
        root, kind, rel = match.groups()
        if kind == 'backup':
            if rel == 'root':
                continue
            rel = re.sub(r'^root/', '', rel)
        rel = re.sub(r'^manager\.moved(?=/|$)', 'manager', rel)
        mirrors.setdefault((root, kind), {})[rel] = (path[len(root) + 1:], entry)

    added = [p for p in site if p not in base]
    removed = [p for p in base if p not in site]
    changed = [p for p in site if p in base and site[p] != base[p]]

    print('[site: added]')
    emit([(shown(p), shown(describe(p, site[p], p, base, package))) for p in sorted(added)])
    print('[site: changed]')
    emit([(shown(p), shown(describe(p, site[p], p, base, package))) for p in sorted(changed)])
    print('[site: removed]')
    emit([(shown(line), shown(line)) for line in top_missing(removed, base)])

    for (root, kind), files in sorted(mirrors.items()):
        reference = base if kind == 'backup' else package
        print('[%s vs %s]' % (shown(root), 'base' if kind == 'backup' else 'package'))
        tops = sorted({rel.split('/')[0] for rel in files})
        print('entries: ' + ' '.join(files[t][0] if t in files else t for t in tops))
        emit([(shown(files[rel][0]), shown(describe(files[rel][0], files[rel][1], rel, base, package)))
              for rel in sorted(files) if reference.get(rel) != files[rel][1]])
        # backup/assets・backup/root は上書きした分だけなので、欠けは manager/ と install/ だけを見る
        whole = [t for t in tops if kind == 'package' or t in ('manager', 'install')]
        missing = [p for p in reference if p.split('/')[0] in whole and p not in files]
        for line in top_missing(missing, reference):
            print(masked('missing: ' + line))


def changed(before_file, now_file):
    """コマンドが変えたパス。作業用のディレクトリの置き場所（temp/upgrade/ と、その保護のファイル）は、
    差し替えの前に止まるときも作られるので数えない（files.txt には出る）。"""
    before, now = load(before_file), load(now_file)
    skeleton = ('temp/upgrade', 'temp/upgrade/.htaccess', 'temp/upgrade/index.html', 'temp/upgrade/.lock')
    added = [p for p in now if p not in before and p not in skeleton]
    removed = [p for p in before if p not in now]
    modified = [p for p in now if p in before and now[p] != before[p]]
    if not (added or removed or modified):
        print('(none)')
        return
    # 本体のファイルの数で行が変わらないように、作ったフォルダー・無くなったフォルダーは 1 行にまとめる
    for mark, paths, others in (('+', added, now), ('-', removed, before)):
        for line in top_missing(paths, others):
            print(masked('%s %s' % (mark, line)))
    for path in sorted(modified):
        print(masked('* ' + path))


def zipcheck(zip_file, base_file):
    """--backup-zip の zip の中身を、初めの状態と比べる。"""
    base = load(base_file)
    with zipfile.ZipFile(zip_file) as archive:
        names = {n.rstrip('/') for n in archive.namelist() if not n.endswith('/')}
    files = {p for p, e in base.items() if e[0] != 'dir'} | {'.git'}
    print('[in the site but not in the zip]')
    missing = files - names
    dirs = {p for p, e in base.items() if e[0] == 'dir'}
    whole = {d for d in dirs
             if any(f.startswith(d + '/') for f in missing) and not any(n.startswith(d + '/') for n in names)}
    for path in sorted(whole | missing):
        parts = path.split('/')
        if not any('/'.join(parts[:i]) in whole for i in range(1, len(parts))):
            print(path + ('/' if path in whole else ''))
    print('[in the zip but not in the initial site]')
    for name in sorted(names - files):
        print(name)


def normalize():
    """日時・乱数・ハッシュ・バイト数・所要時間・絶対パスを、決まった文字に置き換える。"""
    text = sys.stdin.buffer.read().decode('utf-8', 'replace').replace('\r', '')
    for pattern, replacement in (
        (r'[0-9]{8}-[0-9]{6}-[0-9a-f]{32}', '<WORK>'),
        (r'\b[0-9a-f]{64}\b', '<SHA256>'),
        (r'\b[0-9a-f]{32}\b', '<TOKEN>'),
        (r'[0-9]{4}-[0-9]{2}-[0-9]{2}[ T_-]?[0-9]{2}[:-]?[0-9]{2}[:-]?[0-9]{2}', '<DATETIME>'),
        (r'\b[0-9][0-9,]* bytes\b', '<N> bytes'),
        # --backup-zip に入るファイルの数は、本体のファイルが増えると変わる（中身は zip の一覧で比べる）
        (r'\(<?[0-9]+>? files, <N> bytes', '(<N> files, <N> bytes'),
        (r'zip of the site files \([0-9]+ files\)', 'zip of the site files (<N> files)'),
        (r'\b[0-9]+(\.[0-9]+)? ?(ms|sec|seconds|s)\b', '<TIME>'),
        (r'/var/www/html', '<SITE>'),
        (r'/tmp/evo-scn', '<SCN>'),
    ):
        text = re.sub(pattern, replacement, text)
    sys.stdout.write(text)


if __name__ == '__main__':
    command, args = sys.argv[1], sys.argv[2:]
    if command == 'zips':
        zips(*args)
    elif command == 'scan':
        json.dump(scan(args[0], len(args) > 1 and args[1] == 'fixed-modes'), sys.stdout)
    elif command == 'report':
        report(*args)
    elif command == 'changed':
        changed(*args)
    elif command == 'zipcheck':
        zipcheck(*args)
    elif command == 'normalize':
        normalize()
    else:
        sys.exit('unknown command: ' + command)

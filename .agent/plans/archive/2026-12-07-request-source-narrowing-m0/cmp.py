import sys, csv, collections
COLS = ['status', 'location', 'body_hash', 'body_len', 'forms_hash', 'db_hash', 'files_hash', 'setcookie']
def load(p):
    rows = {}
    for r in csv.DictReader(open(p, encoding='utf8'), delimiter='\t', quoting=csv.QUOTE_NONE):
        rows[(r['scenario'], r['variant'])] = r
    return rows
mode = sys.argv[1]
if mode == 'v3':
    a = load(sys.argv[2])
    n = 0
    for (s, v), r in sorted(a.items()):
        if v != 'V3':
            continue
        b = a.get((s, 'V1'))
        d = [c for c in COLS if r[c] != b[c]]
        if d:
            n += 1
            print('V3!=V1', s, d)
    print('V3 differing:', n)
elif mode == 'v1':
    a = load(sys.argv[2])
    for (s, v), r in sorted(a.items()):
        if v == 'V1' and (r['status'] == 'ERR' or int(r['status'] or 0) >= 400):
            print('V1', s, r['status'], r['note'][:100])
elif mode == 'rerun':
    a = load(sys.argv[2]); b = load(sys.argv[3])
    n = 0
    for k in sorted(set(a) | set(b)):
        if k not in a or k not in b:
            print('only one side', k); n += 1; continue
        d = [c for c in COLS if a[k][c] != b[k][c]]
        if d:
            n += 1
            print('DIFF', k, d)
    print('runs:', len(a), len(b), 'differing:', n)
elif mode == 'summary':
    a = load(sys.argv[2])
    c = collections.Counter((v, r['status']) for (s, v), r in a.items())
    for k in sorted(c):
        print(k, c[k])
elif mode == 'v2v0':
    a = load(sys.argv[2])
    for (s, v), r in sorted(a.items()):
        if v == 'V2':
            b1 = a[(s, 'V1')]
            b0 = a.get((s, 'V0'))
            d1 = [c for c in COLS if r[c] != b1[c]]
            d0 = [c for c in COLS if b0 and r[c] != b0[c]]
            print('V2', s, 'vsV1', d1, 'vsV0', d0 if b0 else 'no V0')
elif mode == 'v2a':
    a = load(sys.argv[2])
    for (s, v), r in sorted(a.items()):
        if v == 'V2a':
            b1 = a[(s, 'V1')]
            d1 = [c for c in COLS if r[c] != b1[c]]
            print('V2a', s, 'vsV1', d1)

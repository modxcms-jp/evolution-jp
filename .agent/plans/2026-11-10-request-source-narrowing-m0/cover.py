import re, json, collections, os
HERE = os.path.dirname(os.path.abspath(__file__))
inv = open(os.path.join(HERE, '..', '2026-11-10-request-source-narrowing-inventory.md'), encoding='utf8').read()
ids = re.findall(r'^\| (M\d-\d\d) \|', inv, re.M)
sc = json.load(open(os.path.join(HERE, '1070-scenarios.json'), encoding='utf8'))
cov = collections.defaultdict(list)
for s in sc:
    for r in s['rows']:
        cov[r].append(s['name'])
miss = [i for i in ids if i not in cov]
print('rows in inventory:', len(ids), 'covered:', len(ids) - len(miss), 'missing:', miss)
unknown = [r for r in cov if r not in ids]
print('unknown row ids in scenarios:', unknown)
bystage = collections.Counter(s['stage'] for s in sc)
print('scenarios:', len(sc), dict(sorted(bystage.items())))
for i in ids:
    if len(cov[i]) == 0:
        print('MISSING', i)
# 行ごとのシナリオ数の少ないもの
print('single-scenario rows:', [i for i in ids if len(cov[i]) == 1][:80])

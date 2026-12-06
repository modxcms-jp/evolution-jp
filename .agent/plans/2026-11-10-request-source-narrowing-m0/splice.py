import sys, csv, shutil, os, glob
new_tsv, old_tsv, new_d, old_d = sys.argv[1:5]
def read(p):
    lines = open(p, encoding='utf8').read().rstrip('\n').split('\n')
    return lines[0], lines[1:]
h, new = read(new_tsv)
h2, old = read(old_tsv)
key = lambda l: tuple(l.split('\t')[:2])
newmap = {key(l): l for l in new}
out = [newmap.get(key(l), l) for l in old]
missing = [k for k in newmap if k not in {key(l) for l in old}]
assert not missing, missing
open(old_tsv, 'w', encoding='utf8').write(h + '\n' + '\n'.join(out) + '\n')
for f in glob.glob(os.path.join(new_d, '*.txt')):
    shutil.copy(f, os.path.join(old_d, os.path.basename(f)))
print('spliced', len(newmap), 'rows into', old_tsv)

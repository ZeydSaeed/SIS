import collections
import json
import re
import sys

text = open(sys.argv[1], encoding='utf-8', errors='replace').read()
d = json.loads(text[text.rfind('{"tool"'):].strip().splitlines()[0])
print({k: v for k, v in d.items() if not isinstance(v, list)})
items = [x for v in d.values() if isinstance(v, list) for x in v]
groups = collections.defaultdict(list)
for f in items:
    msg = re.sub(r'\d+', 'N', f['message'].split('\n')[0])[:110]
    groups[msg].append(f['test'].rsplit(chr(92), 1)[-1])
for msg, tests in sorted(groups.items(), key=lambda kv: -len(kv[1])):
    print(f'[{len(tests)}] {msg}')
    for t in tests[: int(sys.argv[2]) if len(sys.argv) > 2 else 4]:
        print('      ', t)

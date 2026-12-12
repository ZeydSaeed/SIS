"""Summarise an AuthzSweepTest JSON output: status counts per persona, 5xx, and suspicious accepts.

python scripts/quality/sweep_report.py <sweep.json>
"""
import collections
import json
import sys

rows = json.load(open(sys.argv[1], encoding='utf-8'))
by = collections.defaultdict(collections.Counter)
for x in rows:
    by[x['persona']][str(x['status'])] += 1
for persona, counts in by.items():
    print(persona, dict(sorted(counts.items())))


def accepted(x):
    """A write that the app treated as done: 2xx, or a redirect without validation errors / error flash."""
    s = x['status']
    if not isinstance(s, int):
        return False
    flash = x.get('flash') or {}
    if 200 <= s < 300:
        return True
    if 300 <= s < 400:
        return not flash.get('errors') and not flash.get('error')
    return False


print('--- 5xx / exceptions')
for x in rows:
    if str(x['status']).startswith('5') or x['status'] == 'EXC':
        print(' ', x['persona'], x.get('method', 'GET'), x['uri'], '|', (x['error'] or '')[:260])

print('--- accepted writes by personas that should be refused')
for x in rows:
    if x['persona'] in ('noroles_s1', 'admin_s2_forged_header_s1', 'admin_s2_on_s1_ids', 'teacher_s1', 'viewer_s1') and accepted(x):
        f = x.get('flash') or {}
        print(' ', x['persona'], x.get('method'), x['uri'], x['status'], 'success=', f.get('success'))

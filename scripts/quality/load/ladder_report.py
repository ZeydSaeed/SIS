"""Summarise a ladder.sh output directory: throughput, latency percentiles, error rate per VU level, and per page.

python scripts/quality/load/ladder_report.py <out-dir>
"""
import glob
import json
import os
import re
import sys

out = sys.argv[1]
files = sorted(glob.glob(os.path.join(out, 'vus-*.json')), key=lambda f: int(re.search(r'vus-(\d+)', f).group(1)))
print('%5s %8s %8s %8s %8s %8s %8s %8s' % ('VUs', 'req/s', 'reqs', 'p50 ms', 'p90 ms', 'p95 ms', 'p99 ms', 'errors'))
pages = {}
for f in files:
    vus = int(re.search(r'vus-(\d+)', f).group(1))
    m = json.load(open(f, encoding='utf-8'))['metrics']
    d = m['http_req_duration']
    err = m.get('page_errors', {}).get('value', 0)
    reqs = m['http_reqs']
    print('%5d %8.1f %8d %8.0f %8.0f %8.0f %8.0f %7.2f%%' % (vus, reqs['rate'], reqs['count'], d['med'], d['p(90)'], d['p(95)'], d['p(99)'], 100 * err))
    for k, v in m.items():
        if k.startswith('page__') and 'med' in v:
            pages.setdefault(k, {})[vus] = (v['med'], v['p(95)'])
levels = [int(re.search(r'vus-(\d+)', f).group(1)) for f in files]
print()
print('%-26s ' % 'page p50 / p95 (ms)' + ' '.join('%13s' % ('VUs %d' % v) for v in levels))
for page, by in sorted(pages.items()):
    print('%-26s ' % page[5:] + ' '.join('%13s' % ('%d / %d' % by[v] if v in by else '-') for v in levels))

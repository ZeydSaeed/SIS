"""Summarise a QA page sweep (JSONL from page-sweep.spec.ts): per project totals and the pages behind each finding.

python scripts/quality/e2e/sweep_summary.py test-results/qa-page-sweep.jsonl
"""
import collections
import json
import sys

sys.stdout.reconfigure(encoding='utf-8')

rows = [json.loads(line) for line in open(sys.argv[1], encoding='utf-8') if line.strip()]
by = collections.defaultdict(list)
for r in rows:
    by[r['project']].append(r)

for project, items in by.items():
    n = len(items)
    def count(pred):
        return sum(1 for r in items if pred(r))
    print(f'== {project}: {n} pages')
    print(f'  status >= 400        : {count(lambda r: r["status"] >= 400)}')
    print(f'  uncaught JS errors   : {count(lambda r: r["pageErrors"])}')
    print(f'  console errors       : {count(lambda r: r["consoleErrors"])}')
    print(f'  failed requests      : {count(lambda r: r["failedRequests"])}')
    print(f'  not dir=rtl          : {count(lambda r: r["dir"] != "rtl")}   lang values: {sorted({str(r["lang"]) for r in items})}')
    print(f'  horizontal overflow  : {count(lambda r: r["overflowX"] > 1)}')
    print(f'  unnamed controls     : {count(lambda r: r["unnamed"] > 0)} pages, {sum(r["unnamed"] for r in items)} controls')
    print(f'  placeholder-only     : {count(lambda r: r["placeholderOnly"] > 0)} pages, {sum(r["placeholderOnly"] for r in items)} fields')
    print(f'  images without alt   : {sum(r["imagesNoAlt"] for r in items)}')
    print(f'  duplicate ids        : {count(lambda r: r["duplicateIds"])}')
    print(f'  low-contrast text    : {count(lambda r: r["lowContrast"] > 0)} pages, {sum(r["lowContrast"] for r in items)} elements (of {sum(r["textChecked"] for r in items)} checked)')
    print(f'  focus not visible    : {count(lambda r: r["focusInvisible"] > 0)} pages, {sum(r["focusInvisible"] for r in items)} of {sum(r["focusStops"] for r in items)} stops')
    print(f'  no <main>            : {count(lambda r: r["main"] == 0)}')
    loads = sorted(r['loadMs'] for r in items)
    print(f'  load ms p50/p95/max  : {loads[len(loads)//2]} / {loads[int(len(loads)*0.95)-1]} / {loads[-1]}')

def show(title, pred, fmt, limit=12):
    hits = [r for r in rows if pred(r)]
    if not hits:
        return
    print(f'\n-- {title} ({len(hits)})')
    for r in hits[:limit]:
        print(f'  [{r["project"]}] {r["url"]}: {fmt(r)}')

show('uncaught JS errors', lambda r: r['pageErrors'], lambda r: r['pageErrors'][:2])
show('console errors', lambda r: r['consoleErrors'], lambda r: r['consoleErrors'][:2])
show('failed requests', lambda r: r['failedRequests'], lambda r: r['failedRequests'][:3])
show('horizontal overflow (px)', lambda r: r['overflowX'] > 1, lambda r: r['overflowX'])
show('unnamed controls', lambda r: r['unnamed'] > 0, lambda r: f'{r["unnamed"]} e.g. {r["unnamedExamples"][:3]}')
show('duplicate ids', lambda r: r['duplicateIds'], lambda r: r['duplicateIds'][:4])
show('low contrast', lambda r: r['lowContrast'] > 0, lambda r: f'{r["lowContrast"]} e.g. {r["lowContrastExamples"][:2]}')
show('focus not visible', lambda r: r['focusInvisible'] > 0, lambda r: f'{r["focusInvisible"]}/{r["focusStops"]} e.g. {r["focusExamples"][:2]}')

#!/usr/bin/env python3
"""Build docs/url-inventory.csv from a public REST snapshot of the old site.

Usage: python3 -I build_inventory.py <rest-data-dir> <out-csv>
Inputs (from fetch_rest.py): knowledge_base.json, doc_category.json, doc_tag.json,
docs.json, sm_*.xml (sitemaps). Read-only; no requests are made here.
"""
import csv, json, re, sys, os
from urllib.parse import urlparse

src, out = sys.argv[1], sys.argv[2]
load = lambda n: json.load(open(os.path.join(src, n), encoding='utf-8'))
kbs, cats, tags, docs = load('knowledge_base.json'), load('doc_category.json'), load('doc_tag.json'), load('docs.json')
cat_by_id = {c['id']: c for c in cats}

def sitemap(name):
    p = os.path.join(src, f'sm_{name}.xml')
    return set(re.findall(r'<loc>([^<]*)</loc>', open(p).read())) if os.path.exists(p) else set()
sm = set().union(*(sitemap(n) for n in ('docs', 'doc_category', 'knowledge_base', 'doc_tag')))

def depth(c):
    d = 0
    while c['parent']:
        c = cat_by_id[c['parent']]; d += 1
    return d

def kb_of_cat(c):
    return ','.join(s for s in c['meta'].get('doc_category_knowledge_base', []) if s)

rows = []
def add(url, typ, oid='', kb='', parent='', dep='', count='', note=''):
    rows.append(dict(url=url, path=urlparse(url).path, type=typ, object_id=oid, kb=kb, parent_id=parent,
                     depth=dep, count=count, in_sitemap='yes' if url in sm else 'no', note=note))

add('https://flexium.hu/dokumentacio/', 'docs_root', note='post type archive (has_archive=dokumentacio)')
for k in sorted(kbs, key=lambda k: k['meta'].get('kb_order', 0)):
    add(k['link'], 'kb_home', k['id'], k['slug'], count=k['count'])
for c in sorted(cats, key=lambda c: (kb_of_cat(c), depth(c), c['doc_category_order'], c['id'])):
    add(c['link'], 'category', c['id'], kb_of_cat(c) or '(none)', c['parent'] or '', depth(c), c['count'],
        'no KB assigned -> /non-knowledgebase/' if not kb_of_cat(c) else '')
for t in tags:
    add(t['link'], 'tag', t['id'], count=t['count'])
kb_slug = {k['id']: k['slug'] for k in kbs}
for d in sorted(docs, key=lambda d: d['link']):
    note = []
    if len(d['doc_category']) > 1:
        note.append('multi-category: ' + '|'.join(str(i) for i in d['doc_category']))
    if not d['doc_category']:
        note.append('no category -> uncategorized')
    add(d['link'], 'doc', d['id'], ','.join(kb_slug[i] for i in d['knowledge_base']) or '(none)',
        d['doc_category'][0] if d['doc_category'] else '', count='', note='; '.join(note))
# KB archive pagination: Yoast emits rel=next and self-canonical; pages exist up to ceil(count/10)
for k in kbs:
    pages = -(-k['count'] // 10)
    for n in range(2, pages + 1):
        add(f"{k['link']}page/{n}/", 'kb_home_paged', k['id'], k['slug'], note='duplicate of KB home content; rel=next chain')

with open(out, 'w', newline='', encoding='utf-8') as f:
    w = csv.DictWriter(f, fieldnames=list(rows[0].keys()))
    w.writeheader(); w.writerows(rows)
print(len(rows), 'rows ->', out)

#!/usr/bin/env python3
"""Turn a fetch_rest.py snapshot into the trimmed, committed discovery data.

Usage: python3 -I export_snapshot.py <rest-data-dir> <out-dir>
Writes: knowledge-bases.json, categories.json, docs-index.csv, category-tree.md
"""
import csv
import json
import os
import sys

src, out = sys.argv[1], sys.argv[2]
os.makedirs(out, exist_ok=True)
load = lambda n: json.load(open(os.path.join(src, n), encoding='utf-8'))
kbs, cats, docs = load('knowledge_base.json'), load('doc_category.json'), load('docs.json')
by_id = {c['id']: c for c in cats}
kb_slug = {k['id']: k['slug'] for k in kbs}


def kb_of(c):
    return [s for s in c['meta'].get('doc_category_knowledge_base', []) if s]


def chain(cid):
    path = []
    while cid:
        path.append(by_id[cid]['slug'])
        cid = by_id[cid]['parent']
    return '/'.join(reversed(path))


with open(os.path.join(out, 'knowledge-bases.json'), 'w', encoding='utf-8') as f:
    json.dump([{k: kb[k] for k in ('id', 'slug', 'name', 'description', 'count', 'link', 'meta')} for kb in kbs],
              f, ensure_ascii=False, indent=1)

trimmed = []
for c in sorted(cats, key=lambda c: c['id']):
    trimmed.append({
        'id': c['id'], 'slug': c['slug'], 'name': c['name'], 'parent': c['parent'],
        'count_direct': c['count'], 'description': c['description'],
        'doc_category_order': c['doc_category_order'],
        'term_meta': c['meta'],                       # raw BetterDocs term meta as exposed by REST
        'icon_url': c.get('thumbnail'),
        'kb': kb_of(c), 'path': chain(c['id']), 'link': c['link'],
    })
with open(os.path.join(out, 'categories.json'), 'w', encoding='utf-8') as f:
    json.dump(trimmed, f, ensure_ascii=False, indent=1)

with open(os.path.join(out, 'docs-index.csv'), 'w', newline='', encoding='utf-8') as f:
    w = csv.writer(f)
    w.writerow(['id', 'slug', 'title', 'status', 'kb', 'doc_category_ids_rest_order', 'url_category_id',
                'modified', 'word_count', 'betterdocs_total_views', 'iawp_total_views',
                'reactions_happy', 'reactions_normal', 'reactions_sad', 'link'])
    for d in sorted(docs, key=lambda d: d['id']):
        path = d['link'].rstrip('/').split('/')[5:-1]
        url_cat = next((i for i in d['doc_category'] if chain(i) == '/'.join(path)), '')
        r = d.get('reactions') or {}
        w.writerow([d['id'], d['slug'], d['title']['rendered'], d['status'],
                    ','.join(kb_slug[i] for i in d['knowledge_base']),
                    '|'.join(map(str, d['doc_category'])), url_cat, d['modified'], d.get('word_count', ''),
                    d.get('total_views', ''), d['meta'].get('iawp_total_views', ''),
                    r.get('happy', ''), r.get('normal', ''), r.get('sad', ''), d['link']])

# Human-readable tree, ordered like the front end (doc_category_order, then name)
children = {}
for c in cats:
    children.setdefault(c['parent'], []).append(c)
docs_per_cat = {}
for d in docs:
    for i in d['doc_category']:
        docs_per_cat[i] = docs_per_cat.get(i, 0) + 1
lines = ['# doc_category tree (snapshot)', '',
         'Format: `id` slug - name (direct docs) [KB meta]. Order: doc_category_order ASC.', '']


def walk(parent, depth, kb_filter):
    for c in sorted(children.get(parent, []), key=lambda c: (c['doc_category_order'], c['name'])):
        kbm = kb_of(c)
        if depth == 0 and kb_filter is not None and kb_filter not in kbm:
            continue
        if depth == 0 and kb_filter is None and kbm:
            continue
        flag = '' if kbm else ' **[no KB]**'
        lines.append(f"{'  ' * depth}- `{c['id']}` {c['slug']} - {c['name']} ({docs_per_cat.get(c['id'], 0)}){flag}")
        walk(c['id'], depth + 1, kb_filter)


for kb in kbs:
    lines += [f"## {kb['name']} (`{kb['slug']}`, id {kb['id']})", '']
    walk(0, 0, kb['slug'])
    lines.append('')
lines += ['## Top-level categories without KB', '']
walk(0, 0, None)
with open(os.path.join(out, 'category-tree.md'), 'w', encoding='utf-8') as f:
    f.write('\n'.join(lines) + '\n')
print('ok')

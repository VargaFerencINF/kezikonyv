#!/usr/bin/env python3
"""Read-only snapshot of the old site's public docs data (REST API + sitemaps).

Usage: python3 -I fetch_rest.py <out-dir> [base-url]
Writes: types.json, taxonomies.json, knowledge_base.json, doc_category.json,
doc_tag.json, docs.json, pages.json, posts.json, sm_<name>.xml

Only GET requests against public endpoints. Be gentle with the live server:
it returned 503 at ~1 req/s during discovery (see docs/DISCOVERY.md, risks).
"""
import json
import os
import sys
import time
import urllib.request

OUT = sys.argv[1]
SITE = sys.argv[2] if len(sys.argv) > 2 else 'https://flexium.hu'
UA = {'User-Agent': 'discovery-client/1.0'}
os.makedirs(OUT, exist_ok=True)


def get(url):
    with urllib.request.urlopen(urllib.request.Request(url, headers=UA), timeout=90) as r:
        return r.read(), dict(r.headers)


def get_json(path):
    body, headers = get(SITE + '/wp-json' + path)
    return json.loads(body), headers


def paged(path):
    items, page = [], 1
    sep = '&' if '?' in path else '?'
    while True:
        data, h = get_json(f'{path}{sep}per_page=100&page={page}')
        items += data
        if page >= int(h.get('X-WP-TotalPages', '1')):
            return items
        page += 1
        time.sleep(1)


def dump(name, data):
    with open(os.path.join(OUT, name), 'w', encoding='utf-8') as f:
        json.dump(data, f, ensure_ascii=False, indent=1)


dump('types.json', get_json('/wp/v2/types')[0])
dump('taxonomies.json', get_json('/wp/v2/taxonomies')[0])
for name in ('knowledge_base', 'doc_category', 'doc_tag', 'docs', 'pages', 'posts'):
    items = paged(f'/wp/v2/{name}')
    dump(f'{name}.json', items)
    print(name, len(items))
for sm in ('docs', 'doc_category', 'knowledge_base', 'doc_tag'):
    body, _ = get(f'{SITE}/{sm}-sitemap.xml')
    with open(os.path.join(OUT, f'sm_{sm}.xml'), 'wb') as f:
        f.write(body)
    time.sleep(1)

#!/usr/bin/env python3
"""Offline JSON-LD check of docs pages against the schema.org vocabulary
and Google's structured data rules for the types Flexium Docs prints.

    curl -sSL -o /tmp/vocab.jsonld https://schema.org/version/latest/schemaorg-current-https.jsonld
    python3 tools/schema-validate.py /tmp/vocab.jsonld URL [URL …]

Checks every node of every application/ld+json block:
- @type is a schema.org type, every property exists and is allowed on the
  type (domainIncludes, inherited from the super types);
- @id references point to a node of the graph;
- Google: Article family (headline; author, datePublished, dateModified,
  image recommended), BreadcrumbList (ListItem position, name, item except
  on the last), ItemList (ListItem position + url). Google's SearchAction
  "query-input" is accepted.
Exit code 1 when there is an error. Nothing is sent anywhere.
"""

import json
import re
import sys
import urllib.request

SCHEMA = 'schema:'


def load_vocab(path):
    data = json.load(open(path, encoding='utf-8'))
    types, props = {}, {}
    for node in data['@graph']:
        kind = node.get('@type')
        kind = kind if isinstance(kind, list) else [kind]
        nid = node.get('@id', '')
        if not nid.startswith(SCHEMA):
            continue
        name = nid[len(SCHEMA):]
        if 'rdfs:Class' in kind:
            subs = node.get('rdfs:subClassOf', [])
            subs = subs if isinstance(subs, list) else [subs]
            types[name] = [s['@id'][len(SCHEMA):] for s in subs if s.get('@id', '').startswith(SCHEMA)]
        if 'rdf:Property' in kind:
            dom = node.get('schema:domainIncludes', [])
            dom = dom if isinstance(dom, list) else [dom]
            props[name] = {d['@id'][len(SCHEMA):] for d in dom}
    return types, props


def ancestors(types, name, seen=None):
    seen = seen or set()
    if name in seen or name not in types:
        return seen
    seen.add(name)
    for parent in types[name]:
        ancestors(types, parent, seen)
    return seen


def check(url, types, props):
    html = urllib.request.urlopen(url).read().decode('utf-8', 'replace')
    blocks = re.findall(r'<script type="application/ld\+json"[^>]*>(.*?)</script>', html, re.S)
    errors, warnings, summary = [], [], []
    if not blocks:
        errors.append('no JSON-LD')
    for block in blocks:
        data = json.loads(block)
        nodes = data.get('@graph', [data])
        ids = {n.get('@id') for n in nodes if isinstance(n, dict)}

        def walk(node, path):
            if isinstance(node, list):
                for i, item in enumerate(node):
                    walk(item, '%s[%d]' % (path, i))
                return
            if not isinstance(node, dict):
                return
            if set(node) == {'@id'}:
                if node['@id'] not in ids:
                    errors.append('%s: @id %s not in the graph' % (path, node['@id']))
                return
            kinds = node.get('@type')
            if kinds is None:
                # Untyped structured value (e.g. a SearchAction target): only walk it.
                for key, value in node.items():
                    walk(value, path + '.' + key)
                return
            kinds = kinds if isinstance(kinds, list) else [kinds]
            allowed = set()
            for kind in kinds:
                if kind not in types:
                    errors.append('%s: unknown type %s' % (path, kind))
                allowed |= ancestors(types, kind)
            for key, value in node.items():
                if key.startswith('@'):
                    continue
                if key == 'query-input':  # Google's SearchAction extension
                    continue
                if key not in props:
                    errors.append('%s: unknown property %s' % (path, key))
                elif not (props[key] & allowed):
                    errors.append('%s: %s not allowed on %s' % (path, key, '/'.join(kinds)))
                walk(value, path + '.' + key)
            google(node, kinds, allowed, path, errors, warnings)

        for i, node in enumerate(nodes):
            kinds = node.get('@type')
            summary.append('/'.join(kinds) if isinstance(kinds, list) else kinds)
            walk(node, '@graph[%d]' % i)
    return summary, errors, warnings


def google(node, kinds, allowed, path, errors, warnings):
    if 'Article' in allowed:
        # Google lists no required Article property; these are the recommended ones.
        if 'headline' not in node:
            errors.append('%s: Article without headline' % path)
        for key in ('datePublished', 'dateModified', 'author'):
            if key not in node:
                warnings.append('%s: Article without %s (recommended)' % (path, key))
        if len(str(node.get('headline', ''))) > 110:
            warnings.append('%s: headline over 110 characters' % path)
        if 'image' not in node:
            warnings.append('%s: Article without image (recommended)' % path)
    if 'BreadcrumbList' in kinds:
        items = node.get('itemListElement', [])
        if len(items) < 2:
            errors.append('%s: BreadcrumbList with fewer than 2 items' % path)
        for i, item in enumerate(items):
            position = item.get('position')
            if str(position) == str(i + 1) and not isinstance(position, int):
                warnings.append('%s: ListItem %d position is text (schema.org allows it; Rank Math prints all values as text)' % (path, i))
            elif position != i + 1:
                errors.append('%s: ListItem %d position %s' % (path, i, position))
            if not item.get('name'):
                errors.append('%s: ListItem %d without name' % (path, i))
            if not item.get('item') and i < len(items) - 1:
                errors.append('%s: ListItem %d without item' % (path, i))
    if 'ItemList' in kinds:
        for i, item in enumerate(node.get('itemListElement', [])):
            if str(item.get('position')) != str(i + 1) or not item.get('url'):
                errors.append('%s: ItemList entry %d needs position and url' % (path, i))


def main():
    if len(sys.argv) < 3:
        print(__doc__)
        sys.exit(2)
    types, props = load_vocab(sys.argv[1])
    failed = False
    for url in sys.argv[2:]:
        summary, errors, warnings = check(url, types, props)
        print('%s\n  types: %s' % (url, ', '.join(summary)))
        for e in errors:
            print('  ERROR', e)
        for w in warnings:
            print('  warning', w)
        print('  %s (%d errors, %d warnings)' % ('OK' if not errors else 'FAILED', len(errors), len(warnings)))
        failed = failed or bool(errors)
    sys.exit(1 if failed else 0)


if __name__ == '__main__':
    main()

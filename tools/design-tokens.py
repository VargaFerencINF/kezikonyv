#!/usr/bin/env python3
"""Replace the brand colour literals of the design CSS with --fxd-* tokens.

The mockup CSS (designs/*.html) is copied into assets/css/ unchanged; this
step then swaps its colour literals for custom properties defined once on
`.fx-docs` (assets/css/fx-docs.css), so the brand can be changed in one
place. Visual output stays identical (same values). Run it again after
dropping in a new mockup version:

    python3 tools/design-tokens.py          # rewrite assets/css/fx-docs*.css
    python3 tools/design-tokens.py --check  # list literals left (exit 1 if any)

Neutral colours (white, black and their alpha variants, transparent) stay
literal. rgba() of a tokenized colour becomes rgb(var(--fxd-*-rgb) / alpha).
Only rules whose selector contains "fx-docs" (and @keyframes steps) are
touched: the tokens are defined on .fx-docs. The print stylesheet is left alone.
"""

import glob
import os
import re
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
CSS = sorted(f for f in glob.glob(os.path.join(ROOT, 'assets/css/fx-docs*.css')) if 'print' not in f)
BASE = os.path.join(ROOT, 'assets/css/fx-docs.css')

# Token => value. The first block exists in the mockups' .fx-docs rule; the
# rest is added to it by this script.
HEX_TOKENS = {
    # mockup tokens
    '--fxd-brand': '#662d91',
    '--fxd-brand-dark': '#4e2270',
    '--fxd-deep': '#3b1857',
    '--fxd-pink': '#f163a3',
    '--fxd-ink': '#1a1a2e',
    '--fxd-ink-strong': '#150a22',
    '--fxd-sub': '#6b7280',
    '--fxd-body': '#4b5563',
    '--fxd-tint': '#faf6fa',
    '--fxd-tint-2': '#f5ebf5',
    '--fxd-edge': '#efe2f3',
    '--fxd-line': '#ece4f0',
    '--fxd-lav': '#e3cdf4',
    '--fxd-hover-line': '#dcc6ec',
    # added (values used as literals in the mockup CSS)
    '--fxd-line-soft': '#f1e9f5',
    '--fxd-line-soft-2': '#efe4f5',
    '--fxd-hover-edge': '#d9bfec',
    '--fxd-lav-2': '#e9daf3',
    '--fxd-lav-3': '#c9aedd',
    '--fxd-lav-4': '#b79bcb',
    '--fxd-icon': '#a882c4',
    '--fxd-muted': '#b9a4cc',
    '--fxd-icon-gray': '#98a2b3',
    '--fxd-sky': '#dfe7ef',
    '--fxd-danger': '#c21f6a',
    # plugin additions
    '--fxd-mark': '#f7e3f0',
    '--fxd-error-bg': '#fdecf3',
    '--fxd-error': '#8a1446',
    '--fxd-success-bg': '#eaf7ef',
    '--fxd-success': '#14532d',
}
RGB_TOKENS = {
    '--fxd-brand-rgb': (102, 45, 145),
    '--fxd-shadow-rgb': (46, 14, 70),
    '--fxd-overlay-rgb': (20, 6, 32),
    '--fxd-shade-rgb': (26, 16, 40),
    '--fxd-photo-shadow-rgb': (20, 30, 50),
}
ORIGINAL = list(HEX_TOKENS)[:14]

COLOR = re.compile(r'#[0-9a-fA-F]{3,8}\b|rgba?\(\s*\d+\s*,\s*\d+\s*,\s*\d+\s*(?:,\s*[\d.]+\s*)?\)')
NEUTRAL = re.compile(r'^(#fff(fff)?|#000(000)?|rgba?\((255,255,255|0,0,0)(,[\d.]+)?\))$', re.I)
RULE = re.compile(r'([^{}]+)\{([^{}]*)\}')


def expand(hex_value):
    h = hex_value.lower()
    if len(h) == 4:
        h = '#' + ''.join(c * 2 for c in h[1:])
    return h


HEX_LOOKUP = {expand(v): k for k, v in HEX_TOKENS.items()}
RGB_LOOKUP = {v: k for k, v in RGB_TOKENS.items()}


def replacement(literal):
    """Token expression for a colour literal, or None (neutral / unknown)."""
    compact = literal.replace(' ', '').lower()
    if NEUTRAL.match(compact):
        return None
    if compact.startswith('#'):
        token = HEX_LOOKUP.get(expand(compact))
        return 'var(%s)' % token if token else None
    parts = compact[compact.index('(') + 1:-1].split(',')
    rgb = tuple(int(x) for x in parts[:3])
    token = RGB_LOOKUP.get(rgb)
    if not token:
        hex_token = HEX_LOOKUP.get('#%02x%02x%02x' % rgb)
        return ('var(%s)' % hex_token) if hex_token and len(parts) == 3 else None
    alpha = parts[3] if len(parts) == 4 else '1'
    return 'rgb(var(%s) / %s)' % (token, alpha)


def root_span(text):
    """Start/end of the declaration block of the mockup's .fx-docs{} rule."""
    match = re.search(r'(^|\n)\.fx-docs\{', text)
    start = match.end()
    return start, text.index('}', start)


def process(path, check):
    text = open(path, encoding='utf-8').read()
    skip = root_span(text) if path == BASE else (0, 0)
    left = []
    out = []
    pos = 0
    for rule in RULE.finditer(text):
        if skip[0] <= rule.start(2) <= skip[1]:
            continue
        selector, body = rule.group(1), rule.group(2)
        # Never touch colours inside url(...) (SVG data URIs).
        urls = [u.span() for u in re.finditer(r'url\([^)]*\)', body)]

        def swap(m):
            if any(a <= m.start() < b for a, b in urls):
                return m.group(0)
            new = replacement(m.group(0))
            if new is None:
                if not NEUTRAL.match(m.group(0).replace(' ', '')):
                    left.append(m.group(0))
                return m.group(0)
            # @keyframes steps resolve var() on the animated element.
            keyframe = re.match(r'^\s*((from|to|[\d.]+%)\s*,?\s*)+$', selector.split(';')[-1].split('{')[-1])
            if 'fx-docs' not in selector and not keyframe:
                left.append(m.group(0) + ' (selector outside .fx-docs)')
                return m.group(0)
            return new

        new_body = COLOR.sub(swap, body)
        out.append(text[pos:rule.start(2)])
        out.append(new_body)
        pos = rule.end(2)
    out.append(text[pos:])
    result = ''.join(out)

    if path == BASE:
        start, end = root_span(result)
        block = result[start:end]
        missing = [k for k in list(HEX_TOKENS)[len(ORIGINAL):] if k + ':' not in block]
        missing_rgb = [k for k in RGB_TOKENS if k + ':' not in block]
        if missing or missing_rgb:
            extra = ';'.join('%s:%s' % (k, HEX_TOKENS[k]) for k in missing)
            extra_rgb = ';'.join('%s:%d %d %d' % ((k,) + RGB_TOKENS[k]) for k in missing_rgb)
            addition = '\n  /* tokens added by tools/design-tokens.py */\n  ' + ';'.join(x for x in (extra, extra_rgb) if x) + ';'
            semicolon = '' if block.rstrip().endswith(';') else ';'
            result = result[:end].rstrip() + semicolon + addition + '\n' + result[end:]

    if check:
        return left, result != text
    if result != text:
        open(path, 'w', encoding='utf-8').write(result)
    return left, result != text


def main():
    check = '--check' in sys.argv
    problems = 0
    for path in CSS:
        left, changed = process(path, check)
        name = os.path.relpath(path, ROOT)
        if check and changed:
            print('%s: literals that can be tokenized' % name)
            problems += 1
        for item in sorted(set(left)):
            print('%s: literal left: %s' % (name, item))
            problems += 1
        if not check:
            print('%s: %s' % (name, 'updated' if changed else 'unchanged'))
    if check:
        print('OK' if problems == 0 else '%d problem(s)' % problems)
        sys.exit(1 if problems else 0)


if __name__ == '__main__':
    main()

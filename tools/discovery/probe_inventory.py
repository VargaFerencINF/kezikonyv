#!/usr/bin/env python3
"""Probe every URL of an inventory CSV on the live site (read-only GET, first 16 KB only).

Adds: http_status, redirect_to, canonical, robots, title, body_class_hint.
Usage: python3 -I probe_inventory.py <in.csv> <out.csv> [delay_seconds=3]
Run off-peak only. Pages are 1.2-2 MB each and the live server returned 503 under ~1 req/s.
Intended for the Phase 4 parity check against the beta site, not for hammering production.
"""
import csv, re, sys, time, http.client
from urllib.parse import urlparse

inp, out = sys.argv[1], sys.argv[2]
delay = float(sys.argv[3]) if len(sys.argv) > 3 else 3.0  # live server 503s at ~1 req/s
UA = 'discovery-client/1.0'

def probe(url):
    u = urlparse(url)
    for attempt in range(3):
        try:
            c = http.client.HTTPSConnection(u.netloc, timeout=60)
            c.request('GET', u.path + (('?' + u.query) if u.query else ''), headers={'User-Agent': UA})
            r = c.getresponse()
            head = r.read(16384).decode('utf-8', 'replace')
            c.close()
            return r.status, r.getheader('Location') or '', head
        except Exception as e:  # connection resets happen (security plugin); back off
            time.sleep(5 * (attempt + 1))
            err = str(e)
    return 0, 'ERROR ' + err, ''

rows = list(csv.DictReader(open(inp, encoding='utf-8')))
for i, row in enumerate(rows):
    st, loc, head = probe(row['url'])
    can = re.search(r'<link rel="?canonical"? href="?([^" >]+)', head)
    rob = re.search(r"<meta name=.?robots.? content=.([^'\"]+)", head)
    tit = re.search(r'<title>([^<]*)</title>', head)
    row.update(http_status=st, redirect_to=loc, canonical=can.group(1) if can else '',
               robots=rob.group(1) if rob else '', title=tit.group(1) if tit else '')
    print(i, st, row['url'], flush=True)
    time.sleep(delay)
with open(out, 'w', newline='', encoding='utf-8') as f:
    w = csv.DictWriter(f, fieldnames=list(rows[0].keys()))
    w.writeheader(); w.writerows(rows)

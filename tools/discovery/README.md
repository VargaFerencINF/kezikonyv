# Discovery tools (Phase 1)

Development helpers. Not part of the plugin build. All of them are **read-only** against the old site.

| Script | Runs where | What it does |
|---|---|---|
| `fetch_rest.py <out-dir>` | anywhere | Public REST + sitemap snapshot of the docs data (GET only, 1 s pause between pages). |
| `export_snapshot.py <rest-dir> <out-dir>` | anywhere | Trims the snapshot into `docs/discovery-data/`. |
| `build_inventory.py <rest-dir> <out.csv>` | anywhere | Builds `docs/url-inventory.csv` from the snapshot. |
| `probe_inventory.py <in.csv> <out.csv> [delay]` | anywhere | GETs every URL (first 16 KB, no redirects) and records status, redirect, canonical, robots, title. Default 3 s between requests. Meant for the beta site (Phase 4 parity); the live server 503s under load. |
| `server-discovery.sh /path/to/wp [out]` | on the server / staging | WP-CLI `list`/`get`, `eval-file server-discovery.php`, and the SELECT blocks of `server-discovery.sql`. Writes TSV/JSON/CSV files into one folder. Secrets in `betterdocs_settings` are redacted; wp-config is never read. |
| `server-discovery.sql` | DB export | Same queries for use without WP-CLI: replace `{P}` with the table prefix. |

Regenerate the committed data:

```bash
python3 -I tools/discovery/fetch_rest.py /tmp/fx-rest
python3 -I tools/discovery/export_snapshot.py /tmp/fx-rest docs/discovery-data
python3 -I tools/discovery/build_inventory.py /tmp/fx-rest docs/url-inventory.csv
```

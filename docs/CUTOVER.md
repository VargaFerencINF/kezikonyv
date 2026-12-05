# Cutover runbook

Flexium Docs replaces BetterDocs on flexium.hu. The new site is built separately (beta) and never runs BetterDocs; the old site is only read from and never changed, so **rollback = pointing the domain back**.

The two plugins must never be active on the same site: they register the same post type (`docs`), taxonomies (`doc_category`, `doc_tag`, `knowledge_base`) and URLs. While BetterDocs (free or Pro) is active, Flexium Docs stays in **standby** and registers nothing (see the end of this file).

Dry run: every step below was run on a fresh copy of the beta site with the real export of 2026-11-30 (results and timings in `docs/CHANGELOG.md` › Phase 12). Commands run with WP-CLI on the **new** site unless marked *old site*.

## Roles and timing

| When | What | Who |
|---|---|---|
| T−7 days | Rehearsal on the beta site (steps 1–6), visual check, sign-off | developer + content owner |
| T−1 day | Announce the docs editing freeze on the old site | content owner |
| T0 | Steps 1–9 (about 30 minutes plus DNS) | developer |
| T+1 hour, T+1 day, T+7 days | Post-launch checks (step 10) | developer |

Docs keep being written on the old site until the freeze. From the final export on, **docs are edited only on the new site**. If something is written on the old site after the export, import again (step 4): changed docs are updated; docs already edited on the new site are kept and reported as conflicts.

## 1. Backup (old site)

- Full backup of the old site: files and database (host panel or `wp db export`). Keep it until T+30 days.
- Backup of the new site before the final import (`wp db export before-import.sql`).

## 2. Export from the old site (old site, read-only)

1. **BetterDocs export** (`.xml`, WordPress WXR, the same kind of file as `betterdocs.2026-11-30.xml`). It holds personal data (author e-mails): store it outside any repository and delete it after the cutover.
2. **Docs index** (modification dates and old addresses: the export has no modification dates). With WP-CLI on the old server, read-only:

   ```bash
   wp post list --post_type=docs --post_status=publish --fields=ID,post_modified_gmt,url --format=csv > docs-index.csv
   ```

   Without WP-CLI: `tools/discovery` (public REST, polite pace) writes `docs-index.csv` with the same columns. Never crawl the live site faster than 1 request / 3 s (it returns 503 at ~1 req/s).
3. **Uploads**: copy `wp-content/uploads/` of the old site (e.g. `rsync -a` or SFTP) to the new site. BetterDocs exports contain no media; 202 docs show images from `/wp-content/uploads/`.

## 3. Prepare the new site

```bash
wp fx-docs preflight              # what is still missing
wp fx-docs demo reset --yes       # the demo content must go before the import
wp option update date_format 'Y.m.d.'   # as on the old site: "2025.12.18."
wp option update WPLANG hu_HU     # if not Hungarian yet
```

Do **not** install or activate BetterDocs or Google XML Sitemaps on the new site. Yoast SEO or Rank Math may be active (Flexium Docs feeds them).

## 4. Import

```bash
wp fx-docs import-betterdocs betterdocs.xml --docs-index=docs-index.csv --dry-run
wp fx-docs import-betterdocs betterdocs.xml --docs-index=docs-index.csv --media=local
```

- Dry run first: it reports what is created / updated / unchanged / edited here, and the warnings.
- `--media=local` points `https://flexium.hu/wp-content/uploads/…` images to the copied files of the new site (only those that exist; the rest keep the old address and `preflight` counts them). When the new site runs on the same domain, `--media=keep` (default) also works after the switch.
- Alternative without SSH: Docs → Import, upload a `.zip` of `betterdocs.xml` + `docs-index.csv` (raw `.xml` is usually over the upload limit).
- Real export: 310 docs, 97 categories, 2 KBs in 15 s.
- Repeat it as often as needed; `--force` overwrites docs edited on the new site since their last import (only on purpose).

After the import:

- Set the **category icons** again (20 categories had icons) and the **KB header images** (both KBs had one): the old attachment ids do not exist on the new site. Docs → Categories, Docs → Knowledge bases.
- Check the **landing groups** of both KBs (Docs → Knowledge bases → edit) and the **order** (Docs → Order).

## 5. Old addresses

```bash
wp rewrite flush
wp fx-docs import-redirects --inventory=docs/url-inventory.csv --source=https://flexium.hu/ > old-urls.csv
wp fx-docs parity --csv=old-urls.csv --failures-only
```

Expected: `All 439 URLs as expected.` Every old docs address answers 200 (same address) or 301 to its new address: docs (full category chain → own category), categories under `non-knowledgebase`, the 29 KB pagination pages (→ KB home), renamed docs (`_wp_old_slug`), the old `/docs/…` base, `?p={old id}`, `…/feed/`, numeric page suffixes. The router does this; there is no redirect table to maintain.

New docs written after the inventory (2026-11-29) are covered by the same rules; for a full list, regenerate `docs/url-inventory.csv` from the docs index (`tools/discovery`).

## 6. Links on the rest of the site

```bash
wp fx-docs link-audit --source=flexium.hu
```

Lists links in pages, posts, menus and widgets that point to docs addresses which redirect or lead nowhere (home page, module pages, footer menu). Update them to the listed target. The importer already rewrote the links inside the docs (`[link_from_postid]`, absolute old addresses).

## 7. Visual check

Both KBs (Kézikönyv, Tudásbázis) at 375, 768 and 1440 px wide: docs root, KB home, a top-level category, a sub-category, a long doc (TOC), a doc with images and a table, search results (`?fx_docs_s=`), a 404. Compare with `docs/screens/phase12/`.

## 8. Launch checklist

```bash
wp fx-docs preflight --launch
```

Must end without failures: active mode, no demo, docs and rewrite rules present, search index complete, permalinks, Hungarian, date format, **search engines allowed** (Settings › Reading), **HTTPS**, no Google XML Sitemaps. Warnings left must be understood (e.g. category icons).

## 9. Switch

1. Freeze: no edits on the old site any more.
2. If docs changed since the import: repeat steps 2.1–2.2, 4 and 5.
3. Point the domain (DNS or vhost) to the new site; keep the old site reachable under a private host name for comparison.
4. On the new site: `wp option update home https://flexium.hu` and `siteurl` if the beta ran under another host name, then `wp search-replace 'https://beta-host' 'https://flexium.hu' --skip-columns=guid` (dry run first) and `wp cache flush`.
5. `wp fx-docs parity --csv=old-urls.csv --base-url=https://flexium.hu --failures-only` against the live domain (new site, 439 requests; the old server is not touched).

## 10. After the launch

- **T+1 hour:** `wp fx-docs preflight --launch`, a few searches in both KBs, a "Hasznos volt?" vote and a help form message (check the mail arrives).
- **Search Console:** submit the sitemap (`/wp-sitemap.xml`, or Yoast's `/sitemap_index.xml`); watch Coverage and 404s for a week. With Yoast, optionally set the docs title template to `%%title%% %%sep%% %%fx_docs_kb%% %%sep%% %%sitename%%`.
- **404 log** (Redirection plugin or server log): any docs-like 404 → `wp fx-docs resolve <path>` shows why; report it.
- **Statistics** (Docs → Statistics): views and searches start counting from the launch; zero-result searches show missing content.
- After 30 days: delete the export and the docs index (personal data); keep the old site backup as long as the retention policy says.

## Rollback

The old site is never modified. To roll back: point the domain back to the old site (step 9.3 in reverse). Docs written on the new site in the meantime must be copied back by hand (list them with `wp post list --post_type=docs --orderby=modified --fields=ID,post_title,post_modified`), so decide within the first day.

## If you see the standby notice

- **"BetterDocs is active"**: deactivate BetterDocs Pro, then BetterDocs. Flexium Docs switches on by itself on the next page load.
- **"FX_DOCS_FORCE_STANDBY is set"**: remove `define( 'FX_DOCS_FORCE_STANDBY', true );` from `wp-config.php`.
- Check the mode with `wp fx-docs status`.

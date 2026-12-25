#!/usr/bin/env bash
# Flexium Docs smoke test (WP-CLI). Phase 2 scope: bootstrap, BetterDocs guard,
# settings stores, uninstall, PHP notices.
#
# Usage:
#   WP_PATH=/path/to/test/wordpress tests/smoke.sh [--force]
#
# Requirements on the test site:
#   - the plugin installed as wp-content/plugins/flexium-docs (copy or symlink)
#   - WP_DEBUG and WP_DEBUG_LOG on (default log: wp-content/debug.log)
#   - optional: BetterDocs installed (not active) for the parallel mode checks
#
# The test WRITES to the site (activates/deactivates plugins, settings, a temp
# term, uninstall). It refuses to run unless the site URL is localhost, *.test,
# *.local or *.localhost, or --force is given.
set -uo pipefail

WP_PATH="${WP_PATH:?set WP_PATH to the test WordPress path}"
WP_BIN="${WP_BIN:-wp}"
FORCE="${1:-}"
HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(dirname "$HERE")"

w() { $WP_BIN --path="$WP_PATH" --allow-root "$@"; }

pass=0; fail=0
record() { # reads PASS/FAIL lines from stdin
	while IFS= read -r line; do
		echo "  $line"
		case "$line" in PASS*) pass=$((pass + 1)) ;; FAIL*) fail=$((fail + 1)) ;; esac
	done
}
assert() { # assert <name> <command...>
	local name="$1"; shift
	if "$@" > /dev/null 2>&1; then echo "PASS $name"; else echo "FAIL $name"; fi
}
scenario() { echo "== $1"; record < <(w eval-file "$HERE/smoke-assertions.php" "$1" 2>&1); }

# --- safety ---------------------------------------------------------------
url="$(w option get siteurl 2>/dev/null)"
host="$(printf '%s' "$url" | sed -E 's#^[a-z]+://([^/:]+).*#\1#')"
case "$host" in
	localhost | 127.0.0.1 | *.test | *.local | *.localhost) ;;
	*) [ "$FORCE" = "--force" ] || { echo "Refusing to run on $url (not a local test site). Use --force to override."; exit 2; } ;;
esac

content_dir="$(w eval 'echo WP_CONTENT_DIR;')"
log="$content_dir/debug.log"
has_bd=0; w plugin is-installed betterdocs 2>/dev/null && has_bd=1

echo "Site: $url | BetterDocs installed: $has_bd"

# --- lint -----------------------------------------------------------------
echo "== php -l"
lint_errors="$(find "$ROOT" -name '*.php' -not -path "$ROOT/vendor/*" -not -path "$ROOT/tools/*" -print0 \
	| xargs -0 -n1 php -l 2>&1 | grep -v '^No syntax errors')"
if [ -n "$lint_errors" ]; then
	record < <(printf '%s\n' "$lint_errors" | sed 's/^/FAIL lint: /')
else
	record < <(echo "PASS php -l")
fi

# --- clean start ----------------------------------------------------------
w plugin deactivate flexium-docs betterdocs betterdocs-pro >/dev/null 2>&1
w option delete fx_docs_settings fx_docs_version fx_docs_flush_rewrite_rules >/dev/null 2>&1
: > "$log" 2>/dev/null

# --- active mode ----------------------------------------------------------
echo "== activate alone"
record < <(assert "activates without BetterDocs" w plugin activate flexium-docs)
scenario active
if command -v python3 >/dev/null 2>&1; then
	record < <(assert "design CSS uses the --fxd-* colour tokens (tools/design-tokens.py --check)" python3 "$HERE/../tools/design-tokens.py" --check)
fi
scenario settings
scenario kb_settings

# --- data model (Phase 3) ---------------------------------------------------
echo "== data model fixture"
w eval-file "$HERE/smoke-assertions.php" dm_cleanup >/dev/null 2>&1
w eval-file "$HERE/smoke-assertions.php" dm_seed 2>&1 | sed 's/^/  /'
expected_tree="$(cat <<'TREE'
## FXS Kézikönyv (`fxs-kezikonyv`)

- fxs-panel - Panel általános működése (3)
  - fxs-kod-definiciok-panel - Kód-definíciók (1) **[no KB]**
  - fxs-oktato-videok-panel - Oktató videók (0)
- fxs-beszamolok - Beszámolók (2)
- fxs-penzugy - Pénzügy (0)
  - fxs-bank - Bank (1) **[no KB]**
    - fxs-kod-definiciok-bank - Kód-definíciók (2) **[no KB]**
TREE
)"
actual_tree="$(w fx-docs tree --kb=fxs-kezikonyv --hide-ids --fresh 2>&1 | sed -n '/^## /,$p')"
if [ "$actual_tree" = "$expected_tree" ]; then
	record < <(echo "PASS wp fx-docs tree output (markdown, --hide-ids)")
else
	record < <(printf 'FAIL wp fx-docs tree output:\n%s\n' "$(diff <(echo "$expected_tree") <(echo "$actual_tree"))")
fi
record < <(assert "wp fx-docs tree --format=json is valid JSON" bash -c "$WP_BIN --path='$WP_PATH' --allow-root fx-docs tree --kb=fxs-kezikonyv --docs --format=json | php -r 'json_decode(stream_get_contents(STDIN), false, 512, JSON_THROW_ON_ERROR);'")
record < <(assert "wp fx-docs tree rejects unknown KB" bash -c "! $WP_BIN --path='$WP_PATH' --allow-root fx-docs tree --kb=nope-xyz")
scenario dm_verify
scenario dm_cleanup

# --- demo database (Phase 3b) ------------------------------------------------
had_demo="$(w post list --post_type=fx_doc --post_status=any --meta_key=_fx_docs_demo --format=count 2>/dev/null)"
scenario demo
record < <(assert "wp fx-docs demo seed / urls / reset --yes" bash -c "$WP_BIN --path='$WP_PATH' --allow-root fx-docs demo seed >/dev/null && [ \"\$($WP_BIN --path='$WP_PATH' --allow-root fx-docs demo urls --format=csv | wc -l)\" = 47 ] && $WP_BIN --path='$WP_PATH' --allow-root fx-docs demo reset --yes >/dev/null")

# --- BetterDocs import (Phase 11b): synthetic export, demo content removed ---
scenario import
record < <(assert "wp fx-docs import-betterdocs --dry-run (fixture)" bash -c "$WP_BIN --path='$WP_PATH' --allow-root fx-docs import-betterdocs '$HERE/fixtures/betterdocs-export.xml' --docs-index='$HERE/fixtures/betterdocs-docs-index.csv' --dry-run | grep -q 'create 3, update 0, unchanged 0, conflict 0'")

# --- parallel mode next to BetterDocs (Phase 13) ------------------------------
if [ "$has_bd" = 1 ]; then
	echo "== activate next to BetterDocs"
	record < <(assert "BetterDocs activates next to Flexium Docs" w plugin activate betterdocs)
	w eval 'flush_rewrite_rules( false );' >/dev/null 2>&1
	scenario parallel_betterdocs
	record < <(assert "status command reports active" bash -c "$WP_BIN --path='$WP_PATH' --allow-root fx-docs status --format=json | grep -q '\"mode\":\"active\"'")
	w plugin deactivate betterdocs >/dev/null 2>&1
	scenario parallel_reset
	echo "== activate Flexium Docs while BetterDocs is already active"
	w plugin deactivate flexium-docs >/dev/null 2>&1
	w plugin activate betterdocs >/dev/null 2>&1
	record < <(assert "activates cleanly when BetterDocs is active" w plugin activate flexium-docs)
	w eval 'flush_rewrite_rules( false );' >/dev/null 2>&1
	scenario parallel_betterdocs
	w plugin deactivate betterdocs >/dev/null 2>&1
	scenario parallel_reset
else
	echo "  SKIP BetterDocs checks (betterdocs not installed)"
fi

# --- forced standby ---------------------------------------------------------
echo "== FX_DOCS_FORCE_STANDBY"
record < <(w --exec="define('FX_DOCS_FORCE_STANDBY', true);" eval-file "$HERE/smoke-assertions.php" standby_forced 2>&1)

# --- content reset (Docs → Import "Start over") -----------------------------
scenario content_reset
w fx-docs demo seed >/dev/null 2>&1

# --- uninstall ------------------------------------------------------------
echo "== uninstall (files are kept: --skip-delete)"
w eval-file "$HERE/smoke-assertions.php" uninstall_seed >/dev/null 2>&1
w plugin deactivate flexium-docs >/dev/null 2>&1
record < <(assert "uninstall runs" w plugin uninstall flexium-docs --skip-delete)
record < <(assert "plugin files still present" test -f "$content_dir/plugins/flexium-docs/flexium-docs.php")
scenario uninstall_verify
w plugin activate flexium-docs >/dev/null 2>&1

# --- PHP notices ------------------------------------------------------------
echo "== debug.log"
if [ -f "$log" ] && grep -Eqi 'flexium-docs|fx_docs|Flexium\\\\Docs' "$log"; then
	record < <(grep -Ei 'flexium-docs|fx_docs|Flexium\\\\Docs' "$log" | head -20 | sed 's/^/FAIL notice: /')
else
	record < <(echo "PASS no PHP notices/warnings from Flexium Docs")
fi

# --- templates (Phase 5) -------------------------------------------------------
echo "== templates"
w fx-docs demo seed >/dev/null 2>&1
scenario templates
scenario components
scenario search
scenario shortcodes
scenario seo
scenario admin
scenario import_guard
scenario performance
scenario landing
scenario health
scenario pdf
scenario icons
scenario security
scenario classic
scenario editor_qa
scenario gxs
scenario index_status
scenario fixes_189
# HTTP checks need a running site: FX_DOCS_SMOKE_URL=http://localhost:8890
if [ -n "${FX_DOCS_SMOKE_URL:-}" ]; then
	echo "== HTTP (${FX_DOCS_SMOKE_URL})"
	record < <(assert "wp fx-docs parity --demo" w fx-docs parity --demo --base-url="$FX_DOCS_SMOKE_URL")
	for path in /dokumentacio/ /dokumentacio/kezikonyv/ /dokumentacio/tudasbazis/ /dokumentacio/kezikonyv/penzugy/ /dokumentacio/kezikonyv/bank/ /dokumentacio/kezikonyv/beszamolok/altalanos-szuresi-feltetelek/ /dokumentacio/cimke/nyomtatas/; do
		html="$(curl -s "$FX_DOCS_SMOKE_URL$path")"
		h1="$(printf '%s' "$html" | grep -o '<h1' | wc -l)"
		css="$(printf '%s' "$html" | grep -c "id='fx-docs-css'")"
		if [ "$h1" = 1 ] && [ "$css" = 1 ]; then record < <(echo "PASS $path: one H1, docs CSS loaded"); else record < <(echo "FAIL $path: h1=$h1 css=$css"); fi
	done
	# Phase 6: doc page components.
	doc="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/kezikonyv/beszamolok/altalanos-szuresi-feltetelek/")"
	for needle in 'id="s05-tartalomjegyzek"' 'href="#arvizturo-tukorfurogep"' 'id="pelda-2"' 'class="batterdocs-anchor"' 'data-slot="reading-time"' 'data-fx-docs-print' 'data-fx-docs-helpful' 'id="betterdocs-feedback-form"' 'id="s09-kapcsolodo"' "id='fx-docs-print-css'" 'window.fxDocsConfig'; do
		if grep -qF -- "$needle" <<<"$doc"; then record < <(echo "PASS doc page has $needle"); else record < <(echo "FAIL doc page misses $needle"); fi
	done
	# 1.3.0: sidebar categories open in place; KB home title without "Archives" / post type label.
	cat_page="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/kezikonyv/beszamolok/")"
	if [ "$(grep -o 'class="fxc-cat-tg"' <<<"$cat_page" | wc -l)" = "$(grep -o 'class="fxc-cat[ "]' <<<"$cat_page" | wc -l)" ] && grep -qF 'fx-docs-tree-page' <<<"$cat_page" && grep -qF 'sidebar-expand.js' <<<"$cat_page"; then record < <(echo "PASS sidebar: every category has a toggle and an in-place tree"); else record < <(echo "FAIL sidebar in-place trees"); fi
	if grep -qE '<title>Kézikönyv \| [^|<]+</title>' <<<"$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/kezikonyv/")"; then record < <(echo "PASS KB home title: {KB} | {site}"); else record < <(echo "FAIL KB home title"); fi
	# 1.4.0: KB home with the clean hero; hub design; print-only parts of the doc page.
	kb_home="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/kezikonyv/")"
	if grep -qF 'fx-docs-hero-clean' <<<"$kb_home" && ! grep -qF 'class="fxd-card"' <<<"$kb_home"; then record < <(echo "PASS KB home: clean hero with the search, no folder card"); else record < <(echo "FAIL KB home hero"); fi
	w eval 'fx_docs()->kb_settings()->update( get_term_by( "slug", "tudasbazis", Flexium\Docs\Content\Taxonomies::KB ), array( "layout" => "hub" ) );' >/dev/null 2>&1
	hub="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/tudasbazis/")"
	w eval 'fx_docs()->kb_settings()->update( get_term_by( "slug", "tudasbazis", Flexium\Docs\Content\Taxonomies::KB ), array( "layout" => "manual" ) );' >/dev/null 2>&1
	if grep -qF 'fx-docs-hub' <<<"$hub" && grep -qF 'class="fx-hub-cat"' <<<"$hub" && [ "$(grep -o '<h1' <<<"$hub" | wc -l)" = 1 ] && ! grep -qF 'betterdocs-articles-list' <<<"$hub"; then record < <(echo "PASS hub design: category rows without docs, one H1"); else record < <(echo "FAIL hub design"); fi
	# 1.7.1: a doc written in the classic editor (no block markup): TOC, heading anchors, embed, video icon in the list.
	classic_id="$(w post create --post_type=fx_doc --post_status=publish --post_title='FX smoke klasszikus' --post_name=fx-smoke-klasszikus --post_content="$(printf 'Bevezető.\n\n<h2>Első lépés</h2>\nSzöveg.\n<h2>Második lépés</h2>\nhttps://www.youtube.com/watch?v=sgGg9yIsOJ4\n\n<h2>Harmadik lépés</h2>\nVége.')" --porcelain 2>/dev/null)"
	if [ -n "$classic_id" ]; then
		w post term set "$classic_id" fx_doc_category beszamolok >/dev/null 2>&1
		w post term set "$classic_id" fx_knowledge_base kezikonyv >/dev/null 2>&1
		classic="$(curl -s "$(w post url "$classic_id" 2>/dev/null)")"
		classic_list="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/kezikonyv/beszamolok/")"
		if grep -qF 's05-tartalomjegyzek' <<<"$classic" && grep -qF 'id="elso-lepes"' <<<"$classic" && grep -qF '<iframe' <<<"$classic" && grep -qE 'fxc-doc--video" href="[^"]*fx-smoke-klasszikus' <<<"$classic_list"; then record < <(echo "PASS classic editor doc: TOC, anchors, video embed and video icon"); else record < <(echo "FAIL classic editor doc"); fi
		w post delete "$classic_id" --force >/dev/null 2>&1
	fi
	# 1.7.0: cacheable pages: no nonce in the HTML of the docs pages.
	if ! grep -q 'nonce' <<<"$doc" && ! grep -q 'nonce' <<<"$kb_home" && ! grep -q 'nonce' <<<"$cat_page"; then record < <(echo "PASS docs pages carry no nonce (page cache safe)"); else record < <(echo "FAIL a docs page prints a nonce"); fi
	token_headers="$(curl -s -D - -o /dev/null "$FX_DOCS_SMOKE_URL/wp-json/flexium-docs/v1/token")"
	if grep -qi '^cache-control:.*no-store' <<<"$token_headers"; then record < <(echo "PASS token route: no-store over HTTP"); else record < <(echo "FAIL token route cache headers"); fi
	# 1.6.0: KB home designs explorer and bento; icon-set icons in the cards.
	w eval 'foreach ( array( "kezikonyv" => "explorer", "tudasbazis" => "bento" ) as $s => $l ) { fx_docs()->kb_settings()->update( get_term_by( "slug", $s, Flexium\Docs\Content\Taxonomies::KB ), array( "layout" => $l ) ); }' >/dev/null 2>&1
	explorer="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/kezikonyv/")"
	bento="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/tudasbazis/")"
	w eval 'foreach ( array( "kezikonyv", "tudasbazis" ) as $s ) { fx_docs()->kb_settings()->update( get_term_by( "slug", $s, Flexium\Docs\Content\Taxonomies::KB ), array( "layout" => "manual" ) ); }' >/dev/null 2>&1
	if grep -qF 'fx-docs-x' <<<"$explorer" && grep -qF 'data-fx-docs-explorer-nav' <<<"$explorer" && grep -qF 'class="fx-x-doc' <<<"$explorer" && grep -qF "id='fx-docs-layouts-css'" <<<"$explorer" && grep -qF 'kb-explorer.js' <<<"$explorer" && [ "$(grep -o '<h1' <<<"$explorer" | wc -l)" = 1 ]; then record < <(echo "PASS explorer design: side navigation, docs in category cards, own CSS / JS, one H1"); else record < <(echo "FAIL explorer design"); fi
	if grep -qF 'fx-docs-b' <<<"$bento" && grep -qF 'class="fx-b-card' <<<"$bento" && grep -qF 'class="fx-b-hero"' <<<"$bento" && grep -qF "id='fx-docs-layouts-css'" <<<"$bento" && ! grep -qF 'kb-explorer.js' <<<"$bento" && ! grep -qF 'class="fx-x-doc' <<<"$bento" && [ "$(grep -o '<h1' <<<"$bento" | wc -l)" = 1 ]; then record < <(echo "PASS bento design: hero and category tiles, no doc lists, one H1"); else record < <(echo "FAIL bento design"); fi
	if grep -qF 'fx-docs-cat-ic--svg' <<<"$kb_home" && ! grep -qF "id='fx-docs-layouts-css'" <<<"$kb_home"; then record < <(echo "PASS manual design: icon-set icons as inline SVG, no layouts CSS"); else record < <(echo "FAIL manual design icons / CSS"); fi
	pdf_type="$(curl -s -o /dev/null -w '%{content_type}' "$FX_DOCS_SMOKE_URL/dokumentacio/kezikonyv/beszamolok/altalanos-szuresi-feltetelek/?fx_docs_pdf=1")"
	if [ "$pdf_type" = "application/pdf" ] && grep -qF 'data-fx-docs-pdf' <<<"$doc"; then record < <(echo "PASS doc page: PDF button and download"); else record < <(echo "FAIL PDF download ($pdf_type)"); fi
	if grep -qF 'fx-docs-print-brand' <<<"$doc" && grep -qF 'fx-docs-print-foot' <<<"$doc"; then record < <(echo "PASS doc page has the print header and source line"); else record < <(echo "FAIL doc page print parts"); fi
	short="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/kezikonyv/bank/kod-definiciok-bank/banki-kodok/")"
	if grep -qF 's05-tartalomjegyzek' <<<"$short"; then record < <(echo "FAIL TOC on a doc with too few headings"); else record < <(echo "PASS no TOC below toc_min_headings"); fi
	# Phase 7: results page.
	results="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/kezikonyv/?fx_docs_s=z%C3%A1rol%C3%A1s")"
	for needle in 'noindex' 'class="fx-docs-result"' '<mark>zárolás</mark>' 'name="fx_docs_s"' 'id="fx-docs-search-js"'; do
		if grep -qF -- "$needle" <<<"$results"; then record < <(echo "PASS results page has $needle"); else record < <(echo "FAIL results page misses $needle"); fi
	done
	status="$(curl -s -o /dev/null -w '%{http_code}' "$FX_DOCS_SMOKE_URL/wp-json/flexium-docs/v1/search?q=nyomtatas&kb=tudasbazis")"
	if [ "$status" = 200 ]; then record < <(echo "PASS REST search over HTTP"); else record < <(echo "FAIL REST search over HTTP ($status)"); fi
	# Phase 8: shortcodes on a normal page (assets in the head, no raw text).
	sc_page="$(w post create --post_type=page --post_status=publish --post_title='FX smoke shortcodes' --post_content='[fx_docs_search] [fx_docs_category_grid kb="kezikonyv"] [betterdocs_category_list] [betterdocs_popular_articles]' --porcelain 2>/dev/null)"
	if [ -n "$sc_page" ]; then
		sc_html="$(curl -s "$(w post url "$sc_page" 2>/dev/null)")"
		sc_head="${sc_html%%</head>*}"
		if grep -qF "id='fx-docs-css'" <<<"$sc_head" && grep -qF "id='fx-docs-category-css'" <<<"$sc_head"; then record < <(echo "PASS shortcode page: docs CSS in the head"); else record < <(echo "FAIL shortcode page: docs CSS not in the head"); fi
		if [ "$(grep -o 'fx-docs-embed--' <<<"$sc_html" | wc -l)" = 4 ] && ! grep -q '\[\(fx_docs\|betterdocs\)_' <<<"$sc_html"; then record < <(echo "PASS shortcode page: 4 embeds, no raw shortcodes"); else record < <(echo "FAIL shortcode page embeds"); fi
		w post delete "$sc_page" --force >/dev/null 2>&1
	fi
	# Phase 9: theme overrides over HTTP ({theme}/flexium-docs/single.php and parts/updated.php).
	theme_dir="$(w eval 'echo get_stylesheet_directory();' 2>/dev/null)"
	if [ -n "$theme_dir" ] && [ -d "$theme_dir" ]; then
		own_dir=0; [ -d "$theme_dir/flexium-docs" ] || own_dir=1
		mkdir -p "$theme_dir/flexium-docs/parts"
		{ cat "$HERE/../templates/single.php"; printf '\n?>\n<!-- fx-smoke-single-override -->\n'; } > "$theme_dir/flexium-docs/single.php"
		{ cat "$HERE/../templates/parts/updated.php"; printf '\n<span class="fx-smoke-part-override"></span>\n'; } > "$theme_dir/flexium-docs/parts/updated.php"
		ov="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/kezikonyv/beszamolok/altalanos-szuresi-feltetelek/")"
		if grep -qF 'fx-smoke-single-override' <<<"$ov" && [ "$(grep -o 'fx-smoke-part-override' <<<"$ov" | wc -l)" = 2 ] && [ "$(grep -o '<h1' <<<"$ov" | wc -l)" = 1 ]; then record < <(echo "PASS theme override: single.php and parts/updated.php from the theme"); else record < <(echo "FAIL theme override not used"); fi
		rm -f "$theme_dir/flexium-docs/single.php" "$theme_dir/flexium-docs/parts/updated.php"
		[ "$own_dir" = 1 ] && rm -rf "$theme_dir/flexium-docs"
		ov="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/kezikonyv/beszamolok/altalanos-szuresi-feltetelek/")"
		if ! grep -qF 'fx-smoke-' <<<"$ov"; then record < <(echo "PASS plugin templates again after removing the override"); else record < <(echo "FAIL override still active"); fi
	fi
	# Phase 10: SEO head, robots, JSON-LD, sitemaps.
	doc_html="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/kezikonyv/beszamolok/altalanos-szuresi-feltetelek/")"
	if grep -qF '<title>Általános szűrési feltételek | Kézikönyv |' <<<"$doc_html" && grep -qF '"@type":"TechArticle"' <<<"$doc_html" && grep -qF '"@type":"BreadcrumbList"' <<<"$doc_html" && grep -qF '<meta name="description"' <<<"$doc_html"; then record < <(echo "PASS doc: title {doc} | {KB} | {site}, description, TechArticle + BreadcrumbList"); else record < <(echo "FAIL doc SEO head"); fi
	# The lightbox has no <img> in the HTML (page-cache lazy loaders would hijack it; single.js makes it).
	if grep -q '<dialog class="fxa-lb"' <<<"$doc_html" && ! grep -qE '<dialog class="fxa-lb"[^>]*>.*<img' <<<"$doc_html"; then record < <(echo "PASS doc: image lightbox without a lazy-loadable <img>"); else record < <(echo "FAIL doc: lightbox markup"); fi
	cat_html="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/kezikonyv/penzugy/")"
	if grep -qF '<link rel="canonical" href="'"$FX_DOCS_SMOKE_URL"'/dokumentacio/kezikonyv/penzugy/"' <<<"$cat_html" && grep -qF '"@type":"CollectionPage"' <<<"$cat_html" && ! grep -q "noindex" <<<"${cat_html%%</head>*}"; then record < <(echo "PASS category: indexable, canonical, CollectionPage"); else record < <(echo "FAIL category SEO head"); fi
	tag_head="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/cimke/nyomtatas/")"; tag_head="${tag_head%%</head>*}"
	if grep -q "noindex, follow" <<<"$tag_head" && ! grep -q "ld+json" <<<"$tag_head"; then record < <(echo "PASS tag archive: noindex, no JSON-LD (index_tags off)"); else record < <(echo "FAIL tag archive robots"); fi
	w eval 'fx_docs()->settings()->update( array( "index_categories" => false ) );' >/dev/null 2>&1
	cat_head="$(curl -s "$FX_DOCS_SMOKE_URL/dokumentacio/kezikonyv/penzugy/")"; cat_head="${cat_head%%</head>*}"
	sm_index="$(curl -s "$FX_DOCS_SMOKE_URL/wp-sitemap.xml")"
	if grep -q "noindex, follow" <<<"$cat_head" && ! grep -q "fx_doc_category" <<<"$sm_index"; then record < <(echo "PASS index_categories off: category noindex and out of the sitemap"); else record < <(echo "FAIL index_categories off"); fi
	w eval 'fx_docs()->settings()->update( array( "index_categories" => true ) );' >/dev/null 2>&1
	sm_bad=0; sm_count=0
	for sm in $(curl -s "$FX_DOCS_SMOKE_URL/wp-sitemap.xml" | grep -o '<loc>[^<]*</loc>' | sed 's/<[^>]*>//g'); do
		for u in $(curl -s "$sm" | grep -o '<loc>[^<]*</loc>' | sed 's/<[^>]*>//g' | grep '/dokumentacio/'); do
			sm_count=$((sm_count + 1))
			st="$(curl -s -o /dev/null -w '%{http_code}' "$u")"
			[ "$st" = 200 ] || { sm_bad=$((sm_bad + 1)); echo "  sitemap URL $u -> $st"; }
		done
	done
	if [ "$sm_count" -gt 20 ] && [ "$sm_bad" = 0 ]; then record < <(echo "PASS sitemaps: $sm_count docs URLs, all 200 without redirect (root, KBs, categories, docs)"); else record < <(echo "FAIL sitemaps: $sm_bad of $sm_count docs URLs not 200"); fi
	home_css="$(curl -s "$FX_DOCS_SMOKE_URL/" | grep -c "fx-docs")"
	if [ "$home_css" = 0 ]; then record < <(echo "PASS no docs assets on the site home page"); else record < <(echo "FAIL docs assets on the home page ($home_css)"); fi
else
	echo "  SKIP HTTP checks (set FX_DOCS_SMOKE_URL)"
fi

# --- restore -------------------------------------------------------------------
if [ "${had_demo:-0}" != "0" ]; then
	w fx-docs demo seed >/dev/null 2>&1 && echo "(demo database restored)"
fi

echo
echo "Result: $pass passed, $fail failed"
[ "$fail" -eq 0 ]

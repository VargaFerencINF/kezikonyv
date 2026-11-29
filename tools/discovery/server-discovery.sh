#!/usr/bin/env bash
# Flexium Docs - Phase 1 server-side discovery. READ-ONLY.
#
# Collects what the public REST API cannot show (settings, meta keys, rewrite
# rules, redirects, analytics tables). Runs only `wp ... list/get`, `wp eval-file`
# of a read-only script, and SELECT/SHOW queries. Nothing is written to the DB.
#
# Usage (on the server, or on a staging copy):
#   bash server-discovery.sh /path/to/wordpress [out-dir]
# Then zip the out-dir and send it back. betterdocs_settings is redacted
# (keys/tokens/licence); wp-config secrets are never read.
set -uo pipefail

WP_PATH="${1:?usage: server-discovery.sh /path/to/wordpress [out-dir]}"
HERE="$(cd "$(dirname "$0")" && pwd)"
OUT="${2:-$PWD/fx-docs-discovery-$(date +%Y%m%d-%H%M)}"
mkdir -p "$OUT"
ERR="$OUT/_errors.txt"
: > "$ERR"

w() { wp --path="$WP_PATH" "$@"; }
run() { # run <outfile> <wp args...>
	local f="$1"; shift
	if ! w "$@" > "$OUT/$f" 2>>"$ERR"; then echo "FAILED: wp $*" >> "$ERR"; fi
}

echo "== environment"
run env_wp_info.txt --info
run env_core_version.txt core version --extra
php -v > "$OUT/env_php_cli.txt" 2>&1
run env_plugins.csv plugin list --fields=name,status,version,update_version --format=csv
run env_mu_plugins.csv plugin list --status=must-use --fields=name,version --format=csv
run env_themes.csv theme list --fields=name,status,version,parent --format=csv
run env_permalink.txt option get permalink_structure
run env_cache_type.txt cache type
run env_home_siteurl.txt option list --search=*url --fields=option_name,option_value --format=csv

echo "== registered objects, settings, URL inventory (read-only PHP)"
run server-discovery-php.log eval-file "$HERE/server-discovery.php" "$OUT"

echo "== terms"
run kb_terms.json term list knowledge_base --fields=term_id,slug,name,description,count,parent --format=json
run doc_category_terms.json term list doc_category --fields=term_id,slug,name,parent,count --format=json
run doc_tag_terms.json term list doc_tag --fields=term_id,slug,name,parent,count --format=json

echo "== rewrite rules"
run rewrite_all.csv rewrite list --format=csv
grep -Ei 'dokumentacio|docs|knowledge|doc_category|doc_tag|non-knowledgebase' "$OUT/rewrite_all.csv" > "$OUT/rewrite_docs.csv" 2>>"$ERR"

echo "== SQL blocks"
PREFIX="$(w db prefix 2>>"$ERR")"
PREFIX="${PREFIX:-wp_}"
awk -v P="$PREFIX" -v OUT="$OUT" '
	/^-- @out / { if (q != "") { print q > (OUT "/.sql_" f) } f = $3; q = ""; next }
	/^--/ { next }
	{ gsub(/\{P\}/, P); q = q $0 "\n" }
	END { if (q != "") print q > (OUT "/.sql_" f) }
' "$HERE/server-discovery.sql"
for qf in "$OUT"/.sql_*; do
	name="$(basename "$qf" | sed 's/^\.sql_//')"
	if ! w db query < "$qf" > "$OUT/$name" 2>>"$ERR"; then echo "FAILED: sql $name" >> "$ERR"; fi
	rm -f "$qf"
done

echo "Done. Output: $OUT"
echo "Errors (missing tables are expected if a plugin is not installed):"
cat "$ERR"

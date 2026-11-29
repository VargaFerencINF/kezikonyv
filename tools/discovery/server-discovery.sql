-- Flexium Docs - Phase 1 server-side discovery queries. READ-ONLY (SELECT / SHOW only).
--
-- Used by server-discovery.sh (each block runs separately and is saved to the
-- named file). Can also be run by hand against a DB export: replace {P} with
-- the table prefix (usually wp_).
--
-- Block format: a line "-- @out <file>" starts a block; the query follows.

-- @out env_mysql.tsv
SELECT VERSION() AS mysql_version, @@character_set_database AS db_charset, @@collation_database AS db_collation;

-- @out env_terms_collation.tsv
-- Collation decides how BetterDocs sorts category names for the doc URL (see DISCOVERY.md 5.4).
SELECT TABLE_NAME, TABLE_COLLATION FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('{P}terms', '{P}posts', '{P}termmeta', '{P}postmeta');

-- @out kb_terms_meta.tsv
SELECT t.term_id, t.slug, t.name, tt.count, tm.meta_key, LEFT(tm.meta_value, 500) AS meta_value
FROM {P}terms t JOIN {P}term_taxonomy tt ON tt.term_id = t.term_id AND tt.taxonomy = 'knowledge_base'
LEFT JOIN {P}termmeta tm ON tm.term_id = t.term_id ORDER BY t.term_id, tm.meta_key;

-- @out category_meta_keys.tsv
-- Every term meta key used on doc_category / doc_tag / knowledge_base, with counts and a sample.
SELECT tt.taxonomy, tm.meta_key, COUNT(*) AS n, COUNT(DISTINCT tm.term_id) AS terms,
       LEFT(MIN(tm.meta_value), 200) AS sample_min, LEFT(MAX(tm.meta_value), 200) AS sample_max
FROM {P}termmeta tm JOIN {P}term_taxonomy tt ON tt.term_id = tm.term_id
WHERE tt.taxonomy IN ('doc_category', 'doc_tag', 'knowledge_base')
GROUP BY tt.taxonomy, tm.meta_key ORDER BY tt.taxonomy, tm.meta_key;

-- @out category_meta_all.tsv
SELECT t.term_id, t.slug, tt.parent, tt.count, tm.meta_key, LEFT(tm.meta_value, 2000) AS meta_value
FROM {P}terms t JOIN {P}term_taxonomy tt ON tt.term_id = t.term_id AND tt.taxonomy = 'doc_category'
LEFT JOIN {P}termmeta tm ON tm.term_id = t.term_id ORDER BY t.term_id, tm.meta_key;

-- @out category_ids.tsv
-- term_id vs term_taxonomy_id (they can differ; matters for importers and _docs_order).
SELECT t.term_id, tt.term_taxonomy_id, tt.taxonomy, t.slug, t.term_group FROM {P}terms t
JOIN {P}term_taxonomy tt ON tt.term_id = t.term_id
WHERE tt.taxonomy IN ('doc_category', 'doc_tag', 'knowledge_base') ORDER BY tt.taxonomy, t.term_id;

-- @out docs_status_counts.tsv
SELECT post_status, COUNT(*) AS n FROM {P}posts WHERE post_type = 'docs' GROUP BY post_status;

-- @out docs_per_kb_status.tsv
SELECT COALESCE(t.slug, '(no KB term)') AS kb, p.post_status, COUNT(DISTINCT p.ID) AS n
FROM {P}posts p
LEFT JOIN {P}term_relationships tr ON tr.object_id = p.ID
LEFT JOIN {P}term_taxonomy tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'knowledge_base'
LEFT JOIN {P}terms t ON t.term_id = tt.term_id
WHERE p.post_type = 'docs' AND (tt.taxonomy = 'knowledge_base' OR tt.taxonomy IS NULL)
GROUP BY kb, p.post_status ORDER BY kb, p.post_status;

-- @out docs_postmeta_keys.tsv
SELECT pm.meta_key, COUNT(*) AS n, COUNT(DISTINCT pm.post_id) AS posts,
       LEFT(MIN(pm.meta_value), 120) AS sample_min, LEFT(MAX(pm.meta_value), 120) AS sample_max
FROM {P}postmeta pm JOIN {P}posts p ON p.ID = pm.post_id AND p.post_type = 'docs'
GROUP BY pm.meta_key ORDER BY pm.meta_key;

-- @out docs_menu_order.tsv
SELECT menu_order, COUNT(*) AS n FROM {P}posts WHERE post_type = 'docs' GROUP BY menu_order ORDER BY menu_order;

-- @out docs_multi_category.tsv
SELECT p.ID, p.post_name, p.post_status, GROUP_CONCAT(t.term_id ORDER BY t.name, t.term_id) AS cat_ids_by_name,
       GROUP_CONCAT(t.name ORDER BY t.name, t.term_id SEPARATOR ' | ') AS cat_names
FROM {P}posts p JOIN {P}term_relationships tr ON tr.object_id = p.ID
JOIN {P}term_taxonomy tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'doc_category'
JOIN {P}terms t ON t.term_id = tt.term_id
WHERE p.post_type = 'docs' GROUP BY p.ID HAVING COUNT(*) > 1 ORDER BY p.ID;

-- @out docs_yoast_primary_category.tsv
SELECT post_id, meta_key, meta_value FROM {P}postmeta
WHERE meta_key LIKE '_yoast_wpseo_primary_%' AND post_id IN (SELECT ID FROM {P}posts WHERE post_type = 'docs');

-- @out docs_old_slugs.tsv
-- _wp_old_slug drives WordPress' automatic 301 for renamed docs (e.g. /crm/ -> /crm-altalanosan/).
SELECT pm.post_id, p.post_name AS current_slug, p.post_status, pm.meta_key, pm.meta_value
FROM {P}postmeta pm JOIN {P}posts p ON p.ID = pm.post_id
WHERE pm.meta_key IN ('_wp_old_slug', '_wp_old_date') AND p.post_type = 'docs' ORDER BY pm.post_id;

-- @out content_betterdocs_shortcodes.tsv
-- Raw shortcodes and blocks in any post type, any status except revisions/auto-drafts.
SELECT ID, post_type, post_status, post_name,
       (LENGTH(post_content) - LENGTH(REPLACE(post_content, '[betterdocs', ''))) / LENGTH('[betterdocs') AS shortcodes,
       (LENGTH(post_content) - LENGTH(REPLACE(post_content, 'wp:betterdocs/', ''))) / LENGTH('wp:betterdocs/') AS blocks
FROM {P}posts
WHERE post_type NOT IN ('revision') AND post_status <> 'auto-draft'
  AND (post_content LIKE '%[betterdocs%' OR post_content LIKE '%wp:betterdocs/%')
ORDER BY post_type, ID;

-- @out content_betterdocs_shortcode_names.tsv
-- First shortcode name per post (MySQL 8+: REGEXP_SUBSTR). Remove this block on MySQL 5.7.
SELECT ID, post_type, REGEXP_SUBSTR(post_content, '\\[betterdocs[a-z_\\-]*[^\\]]*\\]') AS first_shortcode
FROM {P}posts WHERE post_type <> 'revision' AND post_content LIKE '%[betterdocs%';

-- @out content_docs_links_legacy.tsv
-- Content that links to legacy doc URL shapes (/docs/..., ?p=, ?docs=).
SELECT ID, post_type, post_status, post_name FROM {P}posts
WHERE post_type NOT IN ('revision') AND post_status <> 'auto-draft'
  AND (post_content LIKE '%flexium.hu/docs/%' OR post_content LIKE '%post_type=docs%' OR post_content LIKE '%?docs=%');

-- @out elementor_betterdocs_widgets.tsv
-- Elementor documents whose data uses BetterDocs widgets (pages, templates, docs).
SELECT p.ID, p.post_type, p.post_status, p.post_title,
       (SELECT meta_value FROM {P}postmeta WHERE post_id = p.ID AND meta_key = '_elementor_template_type' LIMIT 1) AS template_type
FROM {P}posts p JOIN {P}postmeta pm ON pm.post_id = p.ID AND pm.meta_key = '_elementor_data'
WHERE pm.meta_value LIKE '%betterdocs%' AND p.post_type <> 'revision' ORDER BY p.post_type, p.ID;

-- @out elementor_doc_templates.tsv
-- Theme Builder templates and their display conditions.
SELECT p.ID, p.post_title, p.post_status, tt.meta_value AS template_type, c.meta_value AS conditions
FROM {P}posts p
JOIN {P}postmeta tt ON tt.post_id = p.ID AND tt.meta_key = '_elementor_template_type'
LEFT JOIN {P}postmeta c ON c.post_id = p.ID AND c.meta_key = '_elementor_conditions'
WHERE p.post_type = 'elementor_library' ORDER BY tt.meta_value, p.ID;

-- @out elementor_builder_docs.tsv
SELECT p.ID, p.post_name, p.post_status FROM {P}posts p
JOIN {P}postmeta pm ON pm.post_id = p.ID AND pm.meta_key = '_elementor_edit_mode' AND pm.meta_value = 'builder'
WHERE p.post_type = 'docs';

-- @out tables_betterdocs.tsv
SHOW TABLES LIKE '{P}betterdocs%';

-- @out tables_other_analytics.tsv
SHOW TABLES LIKE '{P}independent_analytics%';

-- @out bd_analytics_summary.tsv
SELECT COUNT(*) AS rows_n, COUNT(DISTINCT post_id) AS docs, MIN(created_at) AS first_day, MAX(created_at) AS last_day,
       SUM(impressions) AS impressions, SUM(unique_visit) AS unique_visits, SUM(happy) AS happy, SUM(normal) AS normal, SUM(sad) AS sad
FROM {P}betterdocs_analytics;

-- @out bd_search_summary.tsv
SELECT COUNT(DISTINCT k.id) AS keywords, COUNT(l.id) AS log_rows, SUM(l.count) AS searches,
       SUM(l.not_found_count) AS not_found, MIN(l.created_at) AS first_day, MAX(l.created_at) AS last_day
FROM {P}betterdocs_search_keyword k LEFT JOIN {P}betterdocs_search_log l ON l.keyword_id = k.id;

-- @out bd_search_top.tsv
SELECT k.keyword, SUM(l.count) AS searches, SUM(l.not_found_count) AS not_found
FROM {P}betterdocs_search_keyword k JOIN {P}betterdocs_search_log l ON l.keyword_id = k.id
GROUP BY k.id ORDER BY searches DESC LIMIT 100;

-- @out redirection_docs_rules.tsv
-- Redirection plugin rules touching the docs area (table missing => no rows, error is logged).
SELECT i.id, i.url, i.match_url, i.regex, i.action_type, i.action_code, LEFT(i.action_data, 500) AS action_data,
       i.status, i.last_count, i.last_access, g.name AS grp
FROM {P}redirection_items i LEFT JOIN {P}redirection_groups g ON g.id = i.group_id
WHERE i.url LIKE '%dokumentacio%' OR i.url LIKE '%docs%' OR i.action_data LIKE '%dokumentacio%'
ORDER BY i.id;

-- @out redirection_404_docs.tsv
SELECT url, COUNT(*) AS hits, MAX(created) AS last_seen FROM {P}redirection_404
WHERE url LIKE '%dokumentacio%' OR url LIKE '/docs%' GROUP BY url ORDER BY hits DESC LIMIT 200;

-- @out roles_caps_docs.tsv
SELECT option_value FROM {P}options WHERE option_name = '{P}user_roles';

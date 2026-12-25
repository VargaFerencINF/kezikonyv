<?php
/**
 * Assertions for tests/smoke.sh. Run through WP-CLI:
 *   wp eval-file tests/smoke-assertions.php <scenario>
 *
 * Prints one "PASS <name>" or "FAIL <name>: <detail>" line per check.
 * Scenarios write only to a test site (smoke.sh refuses other sites).
 *
 * @package Flexium\Docs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- test script, runs inside WP-CLI eval-file scope.

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Taxonomies;

defined( 'ABSPATH' ) || exit;

$scenario = $args[0] ?? '';

$check = static function ( string $name, bool $ok, string $detail = '' ): void {
	WP_CLI::line( ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok || '' === $detail ? '' : ': ' . $detail ) );
};

$json = static fn( $value ): string => (string) wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

// Simulates an admin screen and returns the printed admin notices.
$notices_for = static function ( string $screen_id, string $role ): string {
	require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
	require_once ABSPATH . 'wp-admin/includes/screen.php';

	$login = 'fx_smoke_' . $role;
	$user  = get_user_by( 'login', $login );
	$uid   = $user ? $user->ID : wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => wp_generate_password(),
			'role'       => $role,
		)
	);
	wp_set_current_user( (int) $uid );
	set_current_screen( $screen_id );

	ob_start();
	do_action( 'admin_notices' );
	return (string) ob_get_clean();
};

$cleanup_users = static function (): void {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( array( 'administrator', 'subscriber' ) as $role ) {
		$user = get_user_by( 'login', 'fx_smoke_' . $role );
		if ( $user ) {
			wp_delete_user( $user->ID );
		}
	}
};

switch ( $scenario ) {
	case 'active':
		$check( 'mode is active', ! fx_docs_is_standby(), fx_docs()->guard()->reason() );
		$check( 'version option stored', FX_DOCS_VERSION === get_option( 'fx_docs_version' ), (string) get_option( 'fx_docs_version' ) );
		$check( 'settings option exists and autoloads', false !== get_option( 'fx_docs_settings', false ) );
		$check( 'docs context false until routing exists', false === fx_docs_is_docs_context() );
		$check( 'no standby notice when active', ! str_contains( $notices_for( 'plugins', 'administrator' ), 'fx-docs' ) );
		$cleanup_users();
		break;

	case 'settings':
		$store    = fx_docs()->settings();
		$defaults = $store->defaults();
		$check( 'URL defaults (base, fallback category segment, tag base)', 'dokumentacio' === $defaults['docs_base'] && 'egyeb' === $defaults['uncategorized_segment'] && 'cimke' === $defaults['tag_base'] && ! isset( $defaults['non_kb_segment'] ), $json( $defaults ) );

		$store->update(
			array(
				'docs_base' => 'Dokumentáció Árvíztűrő',
				'tag_base'  => '   ',
				'unknown'   => 'dropped',
			)
		);
		$stored = get_option( 'fx_docs_settings' );
		$check( 'slug sanitized (accents folded)', 'dokumentacio-arvizturo' === fx_docs_get_setting( 'docs_base' ), (string) fx_docs_get_setting( 'docs_base' ) );
		$check( 'empty slug falls back to default', 'cimke' === fx_docs_get_setting( 'tag_base' ), (string) fx_docs_get_setting( 'tag_base' ) );
		$check( 'unknown keys are not stored', is_array( $stored ) && ! array_key_exists( 'unknown', $stored ), $json( $stored ) );
		$check( 'untouched keys keep defaults', 'egyeb' === fx_docs_get_setting( 'uncategorized_segment' ) );

		update_option( 'fx_docs_settings', array() );
		$check( 'reset restores defaults', 'dokumentacio' === fx_docs_get_setting( 'docs_base' ) );
		break;

	case 'kb_settings':
		$registered_here = false;
		if ( ! taxonomy_exists( Taxonomies::KB ) ) {
			register_taxonomy( Taxonomies::KB, array(), array( 'public' => false ) );
			$registered_here = true;
		}

		$inserted = wp_insert_term( 'FX Smoke KB', Taxonomies::KB, array( 'slug' => 'fx-smoke-kb' ) );
		$term_id  = is_wp_error( $inserted ) ? (int) ( $inserted->get_error_data() ?? 0 ) : (int) $inserted['term_id'];
		$kb_store = fx_docs()->kb_settings();

		$defaults = fx_docs_get_kb_settings( $term_id );
		$check( 'kb defaults', array() === $defaults['landing_groups'] && 0 === $defaults['docs_per_card'] && array( 2, 3, 4 ) === $defaults['toc_levels'] && true === $defaults['components']['toc'], $json( $defaults ) );

		$kb_store->update(
			$term_id,
			array(
				'landing_groups'   => array(
					array(
						'label'    => '<b>Rendszer</b>',
						'term_ids' => array( 346, '342', 346, 'x', 0 ),
					),
					array(
						'label'    => 'Általános',
						'term_ids' => '330,350,342',
					),
					array(
						'label'    => '',
						'term_ids' => array( 1 ),
					),
				),
				'docs_per_card'    => -5,
				'card_title_tag'   => 'script',
				'toc_levels'       => array( 1, 2, 3, 9 ),
				'reading_wpm'      => 5,
				'components'       => array(
					'print' => '0',
					'bogus' => true,
				),
				'unknown'          => 1,
				'toc_min_headings' => '3',
			)
		);
		$got = fx_docs_get_kb_settings( 'fx-smoke-kb' );
		$check(
			'landing groups sanitized (tags stripped, ids deduped across groups, empty label dropped)',
			array(
				array(
					'label'    => 'Rendszer',
					'icon'     => '',
					'term_ids' => array( 346, 342 ),
				),
				array(
					'label'    => 'Általános',
					'icon'     => '',
					'term_ids' => array( 330, 350 ),
				),
			) === $got['landing_groups'],
			$json( $got['landing_groups'] )
		);
		$check( 'negative limit clamped to 0', 0 === $got['docs_per_card'], (string) $got['docs_per_card'] );
		$check( 'invalid heading tag falls back to h2', 'h2' === $got['card_title_tag'], $got['card_title_tag'] );
		$check( 'toc levels limited to 2-6', array( 2, 3 ) === $got['toc_levels'], $json( $got['toc_levels'] ) );
		$check( 'reading speed clamped', 50 === $got['reading_wpm'], (string) $got['reading_wpm'] );
		$check( 'component switched off, others stay on, unknown dropped', false === $got['components']['print'] && true === $got['components']['toc'] && ! isset( $got['components']['bogus'] ), $json( $got['components'] ) );
		$check( 'numeric string coerced', 3 === $got['toc_min_headings'] );
		$raw = get_term_meta( $term_id, '_fx_docs_kb_settings', true );
		$check( 'stored as _fx_docs_kb_settings term meta without unknown keys', is_array( $raw ) && ! isset( $raw['unknown'] ), $json( $raw ) );
		$check( 'non-KB term is rejected', null === $kb_store->resolve( 1 ) && false === $kb_store->update( 1, array( 'docs_per_card' => 3 ) ) );

		wp_delete_term( $term_id, Taxonomies::KB );
		if ( $registered_here ) {
			unregister_taxonomy( Taxonomies::KB );
		}
		break;

	/*
	 * Phase 3: data model. dm_seed builds a small fixture that mirrors the
	 * tricky cases of the old site; dm_verify checks it; dm_cleanup removes it.
	 * Slugs are prefixed fxs- so they never collide with demo or real data.
	 */
	case 'dm_seed':
		$ids  = array();
		$term = static function ( string $name, string $slug, string $taxonomy, int $parent_id = 0 ) use ( &$ids ): int {
			$result = wp_insert_term(
				$name,
				$taxonomy,
				array(
					'slug'   => $slug,
					'parent' => $parent_id,
				)
			);
			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}
			$ids['terms'][ $slug ] = (int) $result['term_id'];
			return (int) $result['term_id'];
		};

		$kb1 = $term( 'FXS Kézikönyv', 'fxs-kezikonyv', Taxonomies::KB );
		$kb2 = $term( 'FXS Tudásbázis', 'fxs-tudasbazis', Taxonomies::KB );
		update_term_meta( $kb1, 'kb_order', 1 );       // BetterDocs key.
		update_term_meta( $kb2, '_fx_docs_order', 2 ); // Our key.

		$panel = $term( 'Panel általános működése', 'fxs-panel', Taxonomies::CATEGORY );
		$video = $term( 'Oktató videók', 'fxs-oktato-videok-panel', Taxonomies::CATEGORY, $panel );
		$besz  = $term( 'Beszámolók', 'fxs-beszamolok', Taxonomies::CATEGORY );
		$penz  = $term( 'Pénzügy', 'fxs-penzugy', Taxonomies::CATEGORY );
		$bank  = $term( 'Bank', 'fxs-bank', Taxonomies::CATEGORY, $penz );
		$kod_a = $term( 'Kód-definíciók', 'fxs-kod-definiciok-bank', Taxonomies::CATEGORY, $bank );
		$kod_b = $term( 'Kód-definíciók', 'fxs-kod-definiciok-panel', Taxonomies::CATEGORY, $panel );
		$lic   = $term( 'Licenc', 'fxs-licenc', Taxonomies::CATEGORY );
		$over  = $term( 'Felülírt', 'fxs-felulirt', Taxonomies::CATEGORY );
		$altal = $term( 'Általános modulok', 'fxs-altalanos-modulok', Taxonomies::CATEGORY );

		// BetterDocs-style meta (note the leading empty string, as on the old site).
		foreach ( array( $panel, $video, $penz ) as $cat_id ) {
			update_term_meta( $cat_id, 'doc_category_knowledge_base', array( '', 'fxs-kezikonyv' ) );
		}
		update_term_meta( $altal, 'doc_category_knowledge_base', array( 'fxs-tudasbazis' ) );
		update_term_meta( $panel, 'doc_category_order', 30 );
		update_term_meta( $penz, 'doc_category_order', 120 );
		// Our meta.
		update_term_meta( $besz, '_fx_docs_kb', $kb1 );
		update_term_meta( $besz, '_fx_docs_order', 50 );
		// Explicit "no KB" must win over the BetterDocs value.
		update_term_meta( $over, 'doc_category_knowledge_base', array( 'fxs-kezikonyv' ) );
		update_term_meta( $over, '_fx_docs_kb', 0 );

		$att               = wp_insert_attachment(
			array(
				'post_title'     => 'fxs icon',
				'post_mime_type' => 'image/svg+xml',
				'post_status'    => 'inherit',
			)
		);
		$ids['attachment'] = $att;
		update_term_meta( $panel, 'doc_category_image-id', (string) $att ); // BetterDocs key.
		update_term_meta( $besz, '_fx_docs_icon_id', $att );                 // Our key.

		$doc = static function ( string $title, array $cats, array $kbs, string $status = 'publish' ) use ( &$ids ): int {
			$id = wp_insert_post(
				array(
					'post_type'    => PostTypes::POST_TYPE,
					'post_title'   => $title,
					'post_name'    => 'fxs-' . sanitize_title( $title ),
					'post_status'  => $status,
					'post_content' => '<p>Smoke fixture.</p>',
				)
			);
			wp_set_object_terms( $id, $cats, Taxonomies::CATEGORY );
			wp_set_object_terms( $id, $kbs, Taxonomies::KB );
			$ids['docs'][ $title ] = $id;
			return $id;
		};

		$d_besz   = $doc( 'Beszámolók nyomtatása', array( $panel, $besz ), array( $kb1 ) );
		$d_nyomt  = $doc( 'Nyomtatás', array( $panel ), array( $kb1 ) );
		$d_deep   = $doc( 'Banki kódok', array( $kod_a ), array( $kb1 ) );
		$d_tud    = $doc( 'CRM', array( $altal ), array() );
		$d_bank   = $doc( 'Bankszámlák', array( $bank ), array() );
		$d_tie    = $doc( 'Visszáru okok', array( $kod_b, $kod_a ), array( $kb1 ) );
		$d_draft  = $doc( 'Vázlat', array( $panel ), array( $kb1 ), 'draft' );
		$d_frozen = $doc( 'Fagyasztott', array( $panel, $besz ), array( $kb1 ) );
		update_post_meta( $d_frozen, '_fx_docs_url_category', $panel );
		// BetterDocs doc order in Panel: Nyomtatás, then Beszámolók nyomtatása.
		update_term_meta( $panel, '_docs_order', $d_nyomt . ',' . $d_besz );

		update_option( 'fx_smoke_dm', $ids, false );
		WP_CLI::line( 'SEEDED ' . count( $ids['terms'] ) . ' terms, ' . count( $ids['docs'] ) . ' docs' );
		break;

	case 'dm_verify':
		$ids   = get_option( 'fx_smoke_dm' );
		$t     = $ids['terms'];
		$d     = $ids['docs'];
		$att   = (int) $ids['attachment'];
		$kb1   = $t['fxs-kezikonyv'];
		$kb2   = $t['fxs-tudasbazis'];
		$names = static fn( array $nodes ): array => array_map( static fn( $n ) => $n['slug'], $nodes );

		// Registration (same as BetterDocs).
		$pt = get_post_type_object( PostTypes::POST_TYPE );
		$check( 'docs post type: rest base, custom caps, block editor', PostTypes::POST_TYPE === $pt->rest_base && 'edit_docs' === $pt->cap->edit_posts && 'publish_docs' === $pt->cap->publish_posts && use_block_editor_for_post_type( PostTypes::POST_TYPE ) );
		$taxes_ok = true;
		foreach ( array( Taxonomies::CATEGORY, Taxonomies::TAG, Taxonomies::KB ) as $tax ) {
			$o        = get_taxonomy( $tax );
			$taxes_ok = $taxes_ok && $o && $o->hierarchical && $tax === $o->rest_base && $o->show_admin_column && 'edit_docs' === $o->cap->assign_terms;
		}
		$check( 'taxonomies: hierarchical, rest base, admin column, assign cap', $taxes_ok );
		$check( 'term caps match BetterDocs', 'manage_doc_terms' === get_taxonomy( Taxonomies::CATEGORY )->cap->manage_terms && 'manage_knowledge_base_terms' === get_taxonomy( Taxonomies::KB )->cap->manage_terms );
		$check( 'roles have doc caps (editor full, author publish, contributor edit)', get_role( 'editor' )->has_cap( 'manage_knowledge_base_terms' ) && get_role( 'author' )->has_cap( 'publish_docs' ) && ! get_role( 'author' )->has_cap( 'manage_doc_terms' ) && get_role( 'contributor' )->has_cap( 'edit_docs' ) && ! get_role( 'contributor' )->has_cap( 'publish_docs' ) );

		// Meta with BetterDocs fallback.
		$check( 'category KB from BetterDocs meta (leading empty slug ignored)', $kb1 === fx_docs_get_kb_for_category( $t['fxs-panel'] )?->term_id );
		$check( 'category KB from our meta', $kb1 === fx_docs_get_kb_for_category( $t['fxs-beszamolok'] )?->term_id );
		$check( 'explicit "no KB" (our meta 0) wins over BetterDocs meta', null === fx_docs_get_kb_for_category( $t['fxs-felulirt'] ) );
		$check( 'sub-category without KB: none explicit, inherited for display', null === fx_docs_get_kb_for_category( $t['fxs-bank'] ) && $kb1 === fx_docs_get_kb_for_category( $t['fxs-kod-definiciok-bank'], true )?->term_id );
		$check( 'icon from BetterDocs key and from our key', $att === fx_docs_get_category_icon_id( $t['fxs-panel'] ) && $att === fx_docs_get_category_icon_id( $t['fxs-beszamolok'] ) && 0 === fx_docs_get_category_icon_id( $t['fxs-licenc'] ) );
		$check( 'KB order: BetterDocs kb_order and our key', array( 'fxs-kezikonyv', 'fxs-tudasbazis' ) === array_values( array_filter( wp_list_pluck( fx_docs_get_knowledge_bases(), 'slug' ), static fn( $s ) => str_starts_with( $s, 'fxs-' ) ) ) );

		// Doc relations.
		$check( 'URL category = first by name (Beszámolók before Panel)', $t['fxs-beszamolok'] === fx_docs_get_doc_url_category( $d['Beszámolók nyomtatása'] )?->term_id );
		$check( 'URL category: same names → lowest term id', min( $t['fxs-kod-definiciok-bank'], $t['fxs-kod-definiciok-panel'] ) === fx_docs_get_doc_url_category( $d['Visszáru okok'] )?->term_id );
		$check( 'URL category: frozen meta wins when still assigned', $t['fxs-panel'] === fx_docs_get_doc_url_category( $d['Fagyasztott'] )?->term_id );
		$check( 'doc KB from own KB term', $kb1 === fx_docs_get_doc_kb( $d['Banki kódok'] )?->term_id );
		$check( 'doc KB via URL category when doc has no KB term', $kb2 === fx_docs_get_doc_kb( $d['CRM'] )?->term_id );
		$check( 'doc KB via inherited category KB', $kb1 === fx_docs_get_doc_kb( $d['Bankszámlák'] )?->term_id );

		// Tree.
		fx_docs()->tree()->flush();
		$tree1 = fx_docs_get_kb_tree( 'fxs-kezikonyv' );
		$check( 'KB tree roots ordered (30, 50, 120)', array( 'fxs-panel', 'fxs-beszamolok', 'fxs-penzugy' ) === $names( $tree1 ), $json( $names( $tree1 ) ) );
		$check( 'other KB tree is separate', array( 'fxs-altalanos-modulok' ) === $names( fx_docs_get_kb_tree( $kb2 ) ) );
		$unassigned = array_values( array_filter( $names( fx_docs()->tree()->unassigned() ), static fn( $s ) => str_starts_with( $s, 'fxs-' ) ) );
		$check( 'unassigned roots (no KB, explicit none)', array( 'fxs-felulirt', 'fxs-licenc' ) === $unassigned, $json( $unassigned ) );
		$penz = fx_docs_get_category_node( $t['fxs-penzugy'] );
		$check( 'sub-category without KB stays inside its parent', 'fxs-bank' === $penz['children'][0]['slug'] && 0 === $penz['children'][0]['kb'] && 2 === $penz['children'][0]['children'][0]['depth'] );
		// Pénzügy subtree: Bankszámlák (Bank), Banki kódok + Visszáru okok (Bank › Kód-definíciók).
		$check( 'counts: direct and unique subtree total', 0 === $penz['count'] && 3 === $penz['total'], $penz['count'] . '/' . $penz['total'] );
		$check( 'multi-category doc counted once per subtree', 4 === fx_docs_get_category_node( $ids['terms']['fxs-panel'] )['total'], (string) fx_docs_get_category_node( $ids['terms']['fxs-panel'] )['total'] );
		$panel = fx_docs_get_category_node( $t['fxs-panel'] );
		$check( 'doc order: unlisted first, then saved BetterDocs order; drafts excluded', array( $d['Fagyasztott'], $d['Nyomtatás'], $d['Beszámolók nyomtatása'] ) === $panel['docs'], $json( $panel['docs'] ) );
		$check( 'children sorted (same order → name)', array( 'fxs-kod-definiciok-panel', 'fxs-oktato-videok-panel' ) === $names( $panel['children'] ), $json( $names( $panel['children'] ) ) );
		$check( 'tree is cached in a transient', is_array( get_transient( 'fx_docs_category_forest' ) ) );

		// Invalidation.
		update_term_meta( $t['fxs-penzugy'], '_fx_docs_order', 10 );
		$check( 'order change invalidates the cache', 'fxs-penzugy' === fx_docs_get_kb_tree( 'fxs-kezikonyv' )[0]['slug'] );
		delete_term_meta( $t['fxs-penzugy'], '_fx_docs_order' );
		wp_update_post(
			array(
				'ID'          => $d['Vázlat'],
				'post_status' => 'publish',
			)
		);
		$check( 'publishing a doc invalidates the cache', in_array( $d['Vázlat'], fx_docs_get_category_node( $t['fxs-panel'] )['docs'], true ) );
		wp_update_post(
			array(
				'ID'          => $d['Vázlat'],
				'post_status' => 'draft',
			)
		);
		wp_set_object_terms( $d['CRM'], array( $t['fxs-altalanos-modulok'], $t['fxs-licenc'] ), Taxonomies::CATEGORY );
		$check( 'term assignment invalidates the cache', 1 === fx_docs_get_category_node( $t['fxs-licenc'] )['count'] );
		wp_set_object_terms( $d['CRM'], array( $t['fxs-altalanos-modulok'] ), Taxonomies::CATEGORY );
		wp_update_term( $t['fxs-licenc'], Taxonomies::CATEGORY, array( 'name' => 'Licenc (átnevezve)' ) );
		$check( 'term edit invalidates the cache', 'Licenc (átnevezve)' === fx_docs_get_category_node( $t['fxs-licenc'] )['name'] );

		// Admin save handler: writes our keys only, needs nonce + capability.
		$admin_id = (int) get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		)[0];
		wp_set_current_user( $admin_id );
		$fields = new Flexium\Docs\Admin\TermFields( fx_docs()->meta(), fx_docs()->relations() );
		$_POST  = array(
			'fx_docs_term_nonce' => wp_create_nonce( 'fx_docs_term_fields' ),
			'fx_docs_kb'         => (string) $kb2,
			'fx_docs_order'      => '7',
			'fx_docs_icon_id'    => (string) $att,
		);
		$fields->save_category( $t['fxs-panel'] );
		$check( 'admin save writes our keys', $kb2 === (int) get_term_meta( $t['fxs-panel'], '_fx_docs_kb', true ) && 7 === (int) get_term_meta( $t['fxs-panel'], '_fx_docs_order', true ) && $att === (int) get_term_meta( $t['fxs-panel'], '_fx_docs_icon_id', true ) );
		$check( 'admin save leaves BetterDocs keys untouched', array( '', 'fxs-kezikonyv' ) === get_term_meta( $t['fxs-panel'], 'doc_category_knowledge_base', true ) && '30' === get_term_meta( $t['fxs-panel'], 'doc_category_order', true ) );
		$_POST['fx_docs_term_nonce'] = 'bad';
		$_POST['fx_docs_order']      = '99';
		$fields->save_category( $t['fxs-panel'] );
		$check( 'bad nonce: nothing saved', 7 === (int) get_term_meta( $t['fxs-panel'], '_fx_docs_order', true ) );
		$sub                         = $notices_for( 'dashboard', 'subscriber' ); // Creates and switches to the smoke subscriber.
		$_POST['fx_docs_term_nonce'] = wp_create_nonce( 'fx_docs_term_fields' );
		$fields->save_category( $t['fxs-panel'] );
		$check( 'no capability: nothing saved', 7 === (int) get_term_meta( $t['fxs-panel'], '_fx_docs_order', true ) );
		$_POST = array();
		wp_set_current_user( $admin_id );
		$check( 'list column shows inherited KB', str_contains( $fields->category_column_content( '', 'fx_docs_kb', $t['fxs-bank'] ), 'FXS Kézikönyv' ) );

		// Docs list filters.
		set_current_screen( 'edit-docs' );
		$list = new Flexium\Docs\Admin\DocsList();
		ob_start();
		$list->filters( PostTypes::POST_TYPE, 'top' );
		$html = (string) ob_get_clean();
		$check( 'docs list: KB and category dropdowns', 1 === preg_match( '/name=[\'"]' . Taxonomies::KB . '[\'"]/', $html ) && str_contains( $html, 'value="fxs-tudasbazis"' ) && 1 === preg_match( '/name=[\'"]' . Taxonomies::CATEGORY . '[\'"]/', $html ) );
		$check( 'docs list: "all" value is dropped from the query', array( 'post_type' => PostTypes::POST_TYPE ) === $list->drop_empty_filters( array( 'post_type' => PostTypes::POST_TYPE, Taxonomies::KB => '0', Taxonomies::CATEGORY => '0' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$filtered = get_posts(
			array(
				'post_type'    => PostTypes::POST_TYPE,
				Taxonomies::KB => 'fxs-kezikonyv',
				'fields'       => 'ids',
				'orderby'      => 'ID',
				'order'        => 'ASC',
			)
		);
		$expected = array( $d['Beszámolók nyomtatása'], $d['Nyomtatás'], $d['Banki kódok'], $d['Visszáru okok'], $d['Fagyasztott'] );
		sort( $expected );
		$check( 'filtering by KB query var works', $expected === $filtered, $json( $filtered ) );

		// REST exposes our meta to editors.
		$request = new WP_REST_Request( 'GET', '/wp/v2/' . PostTypes::POST_TYPE . '/' . $d['Fagyasztott'] );
		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );
		$check( 'REST: docs endpoint with _fx_docs_url_category meta', 200 === $response->get_status() && $t['fxs-panel'] === ( $response->get_data()['meta']['_fx_docs_url_category'] ?? null ) );
		$request = new WP_REST_Request( 'GET', '/wp/v2/' . Taxonomies::CATEGORY . '/' . $t['fxs-beszamolok'] );
		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );
		$check( 'REST: doc_category endpoint with our meta', 200 === $response->get_status() && $kb1 === ( $response->get_data()['meta']['_fx_docs_kb'] ?? null ) );
		$cleanup_users();
		break;

	case 'dm_cleanup':
		// Works without the stored ids too (e.g. after a crashed seed): every
		// fixture object has the fxs- prefix.
		$ids     = get_option( 'fx_smoke_dm', array() );
		$doc_ids = array_merge(
			array_map( 'intval', (array) ( $ids['docs'] ?? array() ) ),
			get_posts(
				array(
					'post_type'   => PostTypes::POST_TYPE,
					'post_status' => 'any',
					'numberposts' => -1,
					'fields'      => 'ids',
				)
			)
		);
		foreach ( array_unique( $doc_ids ) as $doc_id ) {
			if ( str_starts_with( (string) get_post_field( 'post_name', $doc_id ), 'fxs-' ) ) {
				wp_delete_post( $doc_id, true );
			}
		}
		foreach ( array( Taxonomies::CATEGORY, Taxonomies::KB ) as $taxonomy ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'orderby'    => 'term_id',
					'order'      => 'DESC',
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $fixture_term ) {
				if ( str_starts_with( $fixture_term->slug, 'fxs-' ) ) {
					wp_delete_term( $fixture_term->term_id, $taxonomy );
				}
			}
		}
		foreach ( get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => -1,
				'title'       => 'fxs icon',
				'fields'      => 'ids',
			)
		) as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}
		delete_option( 'fx_smoke_dm' );
		$check( 'fixture removed', ! get_term_by( 'slug', 'fxs-panel', Taxonomies::CATEGORY ) && ! get_term_by( 'slug', 'fxs-kezikonyv', Taxonomies::KB ) );
		break;

	/*
	 * Phase 3b: demo database. Seeds, checks every demo object against the
	 * expected old-site URL (derived from the data model), checks the safety
	 * rules, then removes the demo again (smoke.sh re-seeds if it was there).
	 */
	case 'demo':
		$seeder = new Flexium\Docs\Demo\Seeder( fx_docs()->meta(), fx_docs()->kb_settings(), fx_docs()->tree() );
		$seeder->reset();

		// A real (unmarked) object outside the demo must survive everything.
		$real_doc = wp_insert_post(
			array(
				'post_type'   => PostTypes::POST_TYPE,
				'post_title'  => 'FXS real doc',
				'post_name'   => 'fxs-real-doc',
				'post_status' => 'publish',
			)
		);

		$counts = $seeder->seed();
		$check(
			'seed counts (7 files, 2 KBs, 10 categories, 11 docs, 1 tag)',
			array(
				'attachments'     => 7,
				'knowledge_bases' => 2,
				'categories'      => 10,
				'docs'            => 11,
				'tags'            => 1,
			) === $counts,
			$json( $counts )
		);
		$seeder->seed();
		$marked = static fn( string $type ): int => count(
			get_posts(
				array(
					'post_type'   => $type,
					'post_status' => 'any',
					'numberposts' => -1,
					'fields'      => 'ids',
					'meta_key'    => '_fx_docs_demo', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				)
			)
		);
		$check( 'second seed is idempotent (no duplicates)', 11 === $marked( PostTypes::POST_TYPE ) && 7 === $marked( 'attachment' ) && 10 === count( get_terms( array( 'taxonomy' => Taxonomies::CATEGORY, 'hide_empty' => false, 'meta_key' => '_fx_docs_demo' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.DB.SlowDBQuery.slow_db_query_meta_key

		// Canonical URLs: get_permalink() / get_term_link() return the expected paths.
		$path_of  = static fn( string $url ): string => (string) wp_parse_url( $url, PHP_URL_PATH );
		$mismatch = array();
		foreach ( Flexium\Docs\Demo\DemoData::categories() as $slug => $def ) {
			$got = $path_of( (string) get_term_link( get_term_by( 'slug', $slug, Taxonomies::CATEGORY ) ) );
			if ( $got !== $def['expected_path'] ) {
				$mismatch[] = "$slug: $got";
			}
		}
		$published = 0;
		foreach ( Flexium\Docs\Demo\DemoData::docs() as $slug => $def ) {
			if ( '' === $def['expected_path'] ) {
				continue;
			}
			++$published;
			$got = $path_of( (string) get_permalink( get_page_by_path( $slug, OBJECT, PostTypes::POST_TYPE ) ) );
			if ( $got !== $def['expected_path'] ) {
				$mismatch[] = "$slug: $got";
			}
		}
		$check( 'get_permalink / get_term_link give the expected KB / category / doc URLs (20 objects)', array() === $mismatch && 10 === $published, $json( $mismatch ) );
		$check( 'KB, root and tag links', '/dokumentacio/kezikonyv/' === $path_of( (string) get_term_link( get_term_by( 'slug', 'kezikonyv', Taxonomies::KB ) ) ) && '/dokumentacio/' === $path_of( (string) get_post_type_archive_link( PostTypes::POST_TYPE ) ) && '/dokumentacio/cimke/nyomtatas/' === $path_of( (string) get_term_link( get_term_by( 'slug', 'nyomtatas', Taxonomies::TAG ) ) ) );
		$draft = get_page_by_path( 'keszletkezeles-vazlat', OBJECT, PostTypes::POST_TYPE );
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$sample = get_sample_permalink( $draft->ID );
		$check( 'draft keeps the core preview link; editor sample permalink has %postname%', str_contains( (string) get_permalink( $draft ), 'p=' . $draft->ID ) && str_ends_with( (string) $sample[0], '/dokumentacio/kezikonyv/panel/%postname%/' ) && 'keszletkezeles-vazlat' === $sample[1], $json( $sample ) );
		$check( 'URL check list: 3 pages + 10 categories + 10 docs + 1 tag + 15 redirects + 7 not found', 46 === count( Flexium\Docs\Demo\Seeder::expected_urls() ) );

		// Router: every check resolves as expected (HTTP-only checks excluded).
		$router = fx_docs()->router();
		$wrong  = array();
		foreach ( Flexium\Docs\Demo\DemoData::url_checks() as $row ) {
			if ( ! str_ends_with( $row['path'], '/' ) ) {
				continue; // Trailing slash redirect is WordPress' job (HTTP check).
			}
			$r  = $router->resolve_path( $row['path'] );
			$ok = match ( $row['status'] ) {
				200     => $r->is_page() && ( '' === $row['slug'] || ( $r->target instanceof WP_Post ? $r->target->post_name : $r->target->slug ) === $row['slug'] ),
				301     => Flexium\Docs\Routing\Resolution::REDIRECT === $r->type && $path_of( $r->redirect ) === $row['target'],
				default => Flexium\Docs\Routing\Resolution::NOT_FOUND === $r->type,
			};
			if ( ! $ok ) {
				$wrong[] = $row['path'] . ' → ' . $r->type . ' ' . $r->redirect . ' (' . $r->reason . ')';
			}
		}
		$check( 'router resolves all 45 path checks (200 / 301 / 404)', array() === $wrong, $json( $wrong ) );
		$check( 'router query vars: doc → singular docs, category → doc_category', array( 'post_type' => PostTypes::POST_TYPE, PostTypes::POST_TYPE => 'nyomtatas', 'name' => 'nyomtatas' ) === $router->resolve( 'kezikonyv/panel/nyomtatas' )->query_vars && array( Taxonomies::CATEGORY => 'panel' ) === $router->resolve( 'kezikonyv/panel' )->query_vars ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$kb_ids  = wp_list_pluck( fx_docs_get_knowledge_bases(), 'slug' );
		$groups  = fx_docs_get_kb_settings( 'kezikonyv' )['landing_groups'];
		$g_names = array_map( static fn( $g ) => $g['label'] . ':' . implode( ',', array_map( static fn( $id ) => get_term( $id )->slug, $g['term_ids'] ) ), $groups );
		$check( 'KB order and landing groups', array( 'kezikonyv', 'tudasbazis' ) === array_values( array_intersect( $kb_ids, array( 'kezikonyv', 'tudasbazis' ) ) ) && array( 'Rendszer:panel,beszamolok', 'Modulok:penzugy' ) === $g_names, $json( $g_names ) );

		$panel = get_term_by( 'slug', 'panel', Taxonomies::CATEGORY );
		$img   = fx_docs_get_category_icon( $panel );
		$check( 'category icon: SVG attachment with file and size', str_contains( $img, '.svg' ) && str_contains( $img, 'width="64"' ) && file_exists( get_attached_file( fx_docs_get_category_icon_id( $panel ) ) ), $img );
		$node = fx_docs_get_category_node( $panel->term_id );
		$check( 'manual doc order and draft excluded', array( 'beszamolok-nyomtatasa', 'nyomtatas' ) === array_map( static fn( $id ) => get_post_field( 'post_name', $id ), $node['docs'] ) );
		$check( 'parent without direct docs counts its subtree', 0 === fx_docs_get_category_node( get_term_by( 'slug', 'penzugy', Taxonomies::CATEGORY )->term_id )['count'] && 3 === fx_docs_get_category_node( get_term_by( 'slug', 'penzugy', Taxonomies::CATEGORY )->term_id )['total'] );

		$long = get_page_by_path( 'altalanos-szuresi-feltetelek', OBJECT, PostTypes::POST_TYPE );
		$check( 'long doc: 12 headings (5 h2, 5 h3, 2 h4), duplicate and accented ones', 12 === preg_match_all( '/<h[2-4][ >]/', $long->post_content ) && 2 === substr_count( $long->post_content, '>Példa</h3>' ) && str_contains( $long->post_content, 'Árvíztűrő' ) );
		$crm = get_page_by_path( 'crm-altalanosan', OBJECT, PostTypes::POST_TYPE );
		$check( 'image doc: image block points to the demo attachment; old slug stored', 1 === preg_match( '/wp-image-(\d+)/', $crm->post_content, $m ) && 'attachment' === get_post_type( (int) $m[1] ) && array( 'crm' ) === get_post_meta( $crm->ID, '_wp_old_slug', false ) );
		$check( 'block content parses (no freeform blocks)', array() === array_filter( parse_blocks( $long->post_content . $crm->post_content ), static fn( $b ) => null === $b['blockName'] && '' !== trim( $b['innerHTML'] ) ) );

		// Reset removes demo objects only.
		$removed = $seeder->reset();
		$check(
			'reset removes every demo object',
			array(
				'docs'            => 11,
				'categories'      => 10,
				'knowledge_bases' => 2,
				'tags'            => 1,
				'attachments'     => 7,
			) === $removed && ! get_term_by( 'slug', 'kezikonyv', Taxonomies::KB ),
			$json( $removed )
		);
		$check( 'reset keeps non-demo content', 'publish' === get_post_status( $real_doc ) );

		// Conflict protection: a real category with a demo slug blocks seeding.
		$real_cat = wp_insert_term( 'Beszámolók (valódi)', Taxonomies::CATEGORY, array( 'slug' => 'beszamolok' ) );
		try {
			$seeder->seed();
			$threw = false;
		} catch ( RuntimeException $e ) {
			$threw = str_contains( $e->getMessage(), 'doc_category: beszamolok' );
		}
		$check( 'seed refuses when a demo slug is taken by real content, writes nothing', $threw && ! get_term_by( 'slug', 'kezikonyv', Taxonomies::KB ) && ! get_term_by( 'slug', 'panel', Taxonomies::CATEGORY ) );

		wp_delete_term( (int) $real_cat['term_id'], Taxonomies::CATEGORY );
		wp_delete_post( $real_doc, true );
		break;

	/*
	 * Phase 5: templates. Needs the demo database (smoke.sh seeds it).
	 */
	case 'templates':
		$loader = new Flexium\Docs\Templates\Loader( fx_docs()->settings() );
		$check( 'templates found in the plugin', str_ends_with( $loader::locate( 'single.php' ), 'templates/single.php' ) && str_ends_with( $loader::locate( 'parts/sidebar.php' ), 'templates/parts/sidebar.php' ) && '' === $loader::locate( 'nope.php' ) );

		// Theme override: {theme}/flexium-docs/single.php wins.
		$dir = get_stylesheet_directory() . '/flexium-docs';
		$own = ! is_dir( $dir );
		wp_mkdir_p( $dir );
		file_put_contents( $dir . '/single.php', '<?php // fx smoke override' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$check( 'theme override takes precedence', $dir . '/single.php' === $loader::locate( 'single.php' ) );
		$filter = static fn( $path, $file ) => 'single.php' === $file ? '/tmp/custom.php' : $path;
		add_filter( 'fx_docs_template_path', $filter, 10, 2 );
		$check( 'fx_docs_template_path filter', '/tmp/custom.php' === $loader::locate( 'single.php' ) );
		remove_filter( 'fx_docs_template_path', $filter, 10 );
		wp_delete_file( $dir . '/single.php' );
		if ( $own ) {
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}

		$view   = fx_docs_view();
		$kb     = get_term_by( 'slug', 'kezikonyv', Taxonomies::KB );
		$groups = $view->groups( $kb );
		$check( 'landing groups with icons; other KB without groups gets one unlabeled group', array( 'Rendszer:monitor-cog', 'Modulok:blocks' ) === array_map( static fn( $g ) => $g['label'] . ':' . $g['icon'], $groups ) && array( '' ) === wp_list_pluck( $view->groups( get_term_by( 'slug', 'tudasbazis', Taxonomies::KB ) ), 'label' ), $json( wp_list_pluck( $groups, 'label' ) ) );
		$saved_groups = fx_docs()->kb_settings()->get( $kb )['landing_groups'];
		fx_docs()->kb_settings()->update( $kb, array( 'landing_groups' => array_slice( $saved_groups, 0, 1 ) ) );
		$check( 'home page: categories without a tab are left out while the KB has tabs; the sidebar keeps them', array( 'Rendszer' ) === wp_list_pluck( $view->groups( $kb, true ), 'label' ) && array( 'fxd-g-1-rendszer', 'fxd-g-rest' ) === wp_list_pluck( $view->groups( $kb ), 'id' ), $json( wp_list_pluck( $view->groups( $kb, true ), 'label' ) ) );
		fx_docs()->kb_settings()->update( $kb, array( 'landing_groups' => array() ) );
		$check( 'home page without tabs shows every category', array( '' ) === wp_list_pluck( $view->groups( $kb, true ), 'label' ) );
		fx_docs()->kb_settings()->update( $kb, array( 'landing_groups' => $saved_groups ) );

		$doc = get_page_by_path( 'nyomtatas', OBJECT, PostTypes::POST_TYPE );
		$adj = $view->adjacent( $doc );
		$check( 'prev / next follow the category doc order', 'beszamolok-nyomtatasa' === $adj['prev']?->post_name && null === $adj['next'] );
		$bank = get_term_by( 'slug', 'bank', Taxonomies::CATEGORY );
		$side = $view->sidebar( $kb, $bank->term_id );
		$check( 'sidebar marks the top-level ancestor as current', get_term_by( 'slug', 'penzugy', Taxonomies::CATEGORY )->term_id === $side['current_root'] );
		$check( 'video doc detected', $view->is_video( get_page_by_path( 'panelek-szerkezete', OBJECT, PostTypes::POST_TYPE ) ) && ! $view->is_video( $doc ) );
		$check( 'header image from the KB setting', str_contains( $view->header_image( $kb ), 'fx-docs-demo-hero' ) );

		fx_docs()->kb_settings()->update( $kb, array( 'components' => array( 'sidebar' => false ) ) );
		$check( 'component toggle per KB', false === $view->component( 'sidebar', $kb ) && true === $view->component( 'search', $kb ) );
		fx_docs()->kb_settings()->update( $kb, array( 'components' => array( 'sidebar' => true ) ) );

		$icon = Flexium\Docs\Front\Icons::svg( 'folder', 20 );
		$kept = wp_kses( $icon, Flexium\Docs\Front\Icons::allowed_html() );
		$check( 'icons: kses keeps the SVG intact', str_starts_with( $icon, '<svg' ) && strtolower( $kept ) === strtolower( $icon ), $kept );
		break;

	case 'components':
		$styled = Flexium\Docs\Front\SingleComponents::important_link_styles( '<a style="color: #fff; text-decoration: none; background-color: #6b2d90" href="#">x</a><a style="color:#000 !important">y</a>' );
		$check( 'inline link colours of the content win over the doc CSS (!important added once)', '<a style="color: #fff !important; text-decoration: none !important; background-color: #6b2d90" href="#">x</a><a style="color:#000 !important">y</a>' === $styled, $styled );
		$toc = new Flexium\Docs\Front\Toc();
		$check( 'TOC id: Hungarian accents folded', 'arvizturo-tukorfurogep' === $toc::slugify( 'Árvíztűrő  tükörfúrógép!' ) && 'szakasz' === $toc::slugify( '???' ) );
		$html = '<h2>Példa</h2><p id="pelda-2">x</p><h3 class="a">Példa</h3><h4 id="sajat">Saját id</h4><h5>Kimarad</h5><h2> </h2><h2>Kód &amp; <em>minta</em></h2>';
		$out  = $toc->process( $html, array( 2, 3, 4 ), 42, 'https://example.com/doc/' );
		$ids  = wp_list_pluck( $toc->headings( 42 ), 'id' );
		$check( 'TOC ids: deduped, existing ids kept and never reused', array( 'pelda', 'pelda-3', 'sajat', 'kod-minta' ) === $ids, $json( $ids ) );
		$check( 'TOC: levels filtered, empty headings skipped, text decoded', 4 === count( $toc->headings( 42 ) ) && 'Kód & minta' === $toc->headings( 42 )[3]['text'] && str_contains( $out, '<h5>Kimarad</h5>' ) );
		$check( 'TOC: heading gets id + copy-link anchor', str_contains( $out, '<h3 id="pelda-3" class="a">Példa <a href="#pelda-3" class="batterdocs-anchor" data-clipboard-text="https://example.com/doc/#pelda-3"' ) );
		$check( 'TOC: no levels, no change', $html === $toc->process( $html, array(), 43 ) && array() === $toc->headings( 43 ) );

		$single = fx_docs()->service( 'single' );
		$check( 'word count: UTF-8, markup and block comments ignored', 5 === $single::word_count( '<!-- wp:paragraph --><p>Árvíztűrő <strong>tükör-fúrógép</strong> 2024 x&nbsp;y</p><!-- /wp:paragraph -->' ) );
		$long = new WP_Post(
			(object) array(
				'ID'           => 0,
				'post_content' => str_repeat( 'szó ', 450 ),
			)
		);
		$check( 'reading time: ceil(words / wpm), at least 1', 3 === $single->reading_time( $long ) && 1 === $single->reading_time( new WP_Post( (object) array( 'post_content' => '' ) ) ) );

		$kb   = get_term_by( 'slug', 'kezikonyv', Taxonomies::KB );
		$doc  = get_page_by_path( 'nyomtatas', OBJECT, PostTypes::POST_TYPE );
		$long = get_page_by_path( 'altalanos-szuresi-feltetelek', OBJECT, PostTypes::POST_TYPE );
		$rel  = static fn( WP_Post $d ): array => wp_list_pluck( $single->related( $d, $kb ), 'post_name' );
		$check( 'related: shared tag first, then the URL category, never itself', array( 'beszamolok-nyomtatasa' ) === $rel( $doc ) && array( 'beszamolok-nyomtatasa' ) === $rel( $long ), $json( $rel( $doc ) ) );
		$check( 'related: single-doc category gives none', array() === $rel( get_page_by_path( 'banki-kodok', OBJECT, PostTypes::POST_TYPE ) ) );
		wp_set_object_terms( $long->ID, 'nyomtatas', Taxonomies::TAG, true );
		$check( 'related: cache invalidated by a tag change', array( 'beszamolok-nyomtatasa', 'altalanos-szuresi-feltetelek' ) === $rel( $doc ), $json( $rel( $doc ) ) );
		wp_remove_object_terms( $long->ID, 'nyomtatas', Taxonomies::TAG );
		$check( 'related: tag removal invalidates again', array( 'beszamolok-nyomtatasa' ) === $rel( $doc ), $json( $rel( $doc ) ) );
		fx_docs()->kb_settings()->update( $kb, array( 'related_limit' => 0 ) );
		$check( 'related: limit 0 turns it off', array() === $rel( $doc ) );
		fx_docs()->kb_settings()->update( $kb, array( 'related_limit' => 6 ) );

		// REST: vote, duplicate, message, help form.
		global $wpdb;
		$table = Flexium\Docs\Data\Schema::table( 'feedback' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test setup.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE post_id = %d', $table, $doc->ID ) );
		delete_post_meta( $doc->ID, '_fx_docs_feedback_yes' );
		delete_post_meta( $doc->ID, '_fx_docs_feedback_no' );
		add_filter( 'fx_docs_rate_limit', '__return_zero' );
		$_SERVER['REMOTE_ADDR']     = '192.0.2.10';
		$_SERVER['HTTP_USER_AGENT'] = 'fx-smoke';
		do_action( 'rest_api_init', rest_get_server() );
		$rest  = static function ( string $route, array $body ) {
			$request = new WP_REST_Request( 'POST', '/flexium-docs/v1' . $route );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
			return rest_do_request( $request );
		};
		$nonce = wp_create_nonce( 'fx_docs_feedback' );

		$r = $rest(
			'/feedback',
			array(
				'doc_id' => $doc->ID,
				'vote'   => 'yes',
			)
		);
		$check( 'REST vote without nonce: 403', 403 === $r->get_status() );
		$r = $rest(
			'/feedback',
			array(
				'doc_id' => $doc->ID,
				'vote'   => 'maybe',
				'nonce'  => $nonce,
			)
		);
		$check( 'REST vote: invalid value 400', 400 === $r->get_status() );
		$r    = $rest(
			'/feedback',
			array(
				'doc_id' => $doc->ID,
				'vote'   => 'no',
				'nonce'  => $nonce,
			)
		);
		$vote = $r->get_data();
		$hash = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT visitor_hash FROM %i WHERE id = %d', $table, $vote['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$check(
			'REST vote stored (201, counters, row without IP)',
			201 === $r->get_status() && array(
				'yes' => 0,
				'no'  => 1,
			) === $vote['counts'] && 64 === strlen( $hash ),
			$json( $vote )
		);
		$r = $rest(
			'/feedback',
			array(
				'doc_id' => $doc->ID,
				'vote'   => 'yes',
				'nonce'  => $nonce,
			)
		);
		$check( 'REST vote: one per visitor and doc (409)', 409 === $r->get_status() );
		$_SERVER['REMOTE_ADDR'] = '192.0.2.11';
		$r                      = $rest(
			'/feedback',
			array(
				'doc_id' => $doc->ID,
				'vote'   => 'yes',
				'nonce'  => $nonce,
			)
		);
		$check(
			'REST vote: another visitor counts',
			201 === $r->get_status() && array(
				'yes' => 1,
				'no'  => 1,
			) === $r->get_data()['counts']
		);
		$r = $rest(
			'/feedback/' . $vote['id'] . '/message',
			array(
				'token'   => 'nope',
				'message' => 'x',
				'nonce'   => $nonce,
			)
		);
		$check( 'REST message: wrong token 403', 403 === $r->get_status() );
		$r = $rest(
			'/feedback/' . $vote['id'] . '/message',
			array(
				'token'   => $vote['token'],
				'message' => 'Hiányzik egy <b>példa</b>.',
				'nonce'   => $nonce,
			)
		);
		$check( 'REST message saved once, sanitized', 200 === $r->get_status() && 'Hiányzik egy példa.' === $wpdb->get_var( $wpdb->prepare( 'SELECT message FROM %i WHERE id = %d', $table, $vote['id'] ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$r = $rest(
			'/feedback/' . $vote['id'] . '/message',
			array(
				'token'   => $vote['token'],
				'message' => 'again',
				'nonce'   => $nonce,
			)
		);
		$check( 'REST message: second one 409', 409 === $r->get_status() );
		$r = $rest(
			'/feedback',
			array(
				'doc_id' => get_page_by_path( 'keszletkezeles-vazlat', OBJECT, PostTypes::POST_TYPE )->ID,
				'vote'   => 'yes',
				'nonce'  => $nonce,
			)
		);
		$check( 'REST vote on a draft: 404', 404 === $r->get_status() );
		fx_docs()->kb_settings()->update( $kb, array( 'components' => array( 'feedback' => false ) ) );
		$r = $rest(
			'/feedback',
			array(
				'doc_id' => $doc->ID,
				'vote'   => 'yes',
				'nonce'  => $nonce,
			)
		);
		$check( 'REST vote with the component off: 403', 403 === $r->get_status() );
		fx_docs()->kb_settings()->update( $kb, array( 'components' => array( 'feedback' => true ) ) );
		remove_filter( 'fx_docs_rate_limit', '__return_zero' );
		add_filter( 'fx_docs_rate_limit', static fn() => 1 );
		$_SERVER['REMOTE_ADDR'] = '192.0.2.12';
		$rest(
			'/feedback',
			array(
				'doc_id' => $doc->ID,
				'vote'   => 'yes',
				'nonce'  => $nonce,
			)
		);
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE post_id = %d', $table, $doc->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$r = $rest(
			'/feedback',
			array(
				'doc_id' => $doc->ID,
				'vote'   => 'yes',
				'nonce'  => $nonce,
			)
		);
		$check( 'REST rate limit: 429', 429 === $r->get_status() );
		remove_all_filters( 'fx_docs_rate_limit' );
		add_filter( 'fx_docs_rate_limit', '__return_zero' );

		$mails = array();
		$catch = static function ( $short, $atts ) use ( &$mails ) {
			$mails[] = $atts;
			return true;
		};
		add_filter( 'pre_wp_mail', $catch, 10, 2 );
		fx_docs()->settings()->update( array( 'help_email' => 'support@example.com' ) );
		$form = array(
			'doc_id'  => $doc->ID,
			'name'    => 'Teszt Elek',
			'email'   => 'elek@example.com',
			'message' => 'Hogyan nyomtatok?',
			'nonce'   => $nonce,
		);
		$r    = $rest( '/help', $form );
		$mail = $mails[0] ?? array();
		$check( 'REST help: e-mail to the setting, Reply-To the visitor', 200 === $r->get_status() && 1 === count( $mails ) && 'support@example.com' === $mail['to'] && str_contains( implode( "\n", (array) $mail['headers'] ), 'Reply-To: Teszt Elek <elek@example.com>' ) && str_contains( $mail['message'], (string) get_permalink( $doc ) ), $json( $mail ) );
		$r = $rest( '/help', array_merge( $form, array( 'website' => 'http://spam' ) ) );
		$check( 'REST help: honeypot pretends success, sends nothing', 200 === $r->get_status() && 1 === count( $mails ) );
		$r = $rest( '/help', array_merge( $form, array( 'email' => 'nope' ) ) );
		$check( 'REST help: invalid e-mail 400 with field errors', 400 === $r->get_status() && isset( $r->get_data()['data']['fields']['email'] ) && 1 === count( $mails ) );
		fx_docs()->settings()->update( array( 'help_email' => '' ) );
		$rest( '/help', $form );
		$check( 'REST help: falls back to the admin e-mail', get_option( 'admin_email' ) === ( $mails[1]['to'] ?? '' ) );
		remove_filter( 'pre_wp_mail', $catch, 10 );
		remove_all_filters( 'fx_docs_rate_limit' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE post_id = %d', $table, $doc->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		delete_post_meta( $doc->ID, '_fx_docs_feedback_yes' );
		delete_post_meta( $doc->ID, '_fx_docs_feedback_no' );
		break;

	case 'search':
		$n = 'Flexium\Docs\Search\Normalizer';
		$check( 'normalizer: Hungarian accents and case folded', 'zarolas' === $n::normalize( 'ZÁROLÁS' ) && 'arvizturo tukorfurogep' === $n::normalize( 'Árvíztűrő  tükörfúrógép!' ) );
		$check( 'normalizer: fold keeps the length', mb_strlen( 'Őrült Ügy, ÁFA-kód' ) === mb_strlen( $n::fold( 'Őrült Ügy, ÁFA-kód' ) ) );
		$check( 'normalizer: terms (unique, 1-letter dropped)', array( 'banki', 'kod' ) === $n::terms( 'Banki a kód banki' ) && array() === $n::terms( ' !? ' ) );
		$hl = Flexium\Docs\Search\Highlighter::highlight( 'A zárolás <b> és Zárolt', array( 'zarol' ) );
		$check( 'highlighter: accent-free match, escaped output', 'A <mark>zárol</mark>ás &lt;b&gt; és <mark>Zárol</mark>t' === $hl, $hl );

		$index = fx_docs()->service( 'search_index' );
		$index->rebuild();
		$published = (int) wp_count_posts( PostTypes::POST_TYPE )->publish;
		$check( 'index: every published doc, nothing else', $published === $index->count(), $index->count() . ' / ' . $published );

		$ids = static function ( string $q, $kb = null, int $limit = 10 ): array {
			return wp_list_pluck( fx_docs_search( $q, $kb, $limit )['results'], 'id' );
		};
		$z1  = $ids( 'zarolas' );
		$check( 'search: zarolas = zárolás = ZÁROLÁS', 2 === count( $z1 ) && $z1 === $ids( 'zárolás' ) && $z1 === $ids( 'ZÁROLÁS' ), $json( $z1 ) );
		$kb1 = get_term_by( 'slug', 'kezikonyv', Taxonomies::KB );
		$kb2 = get_term_by( 'slug', 'tudasbazis', Taxonomies::KB );
		$crm = get_page_by_path( 'crm-altalanosan', OBJECT, PostTypes::POST_TYPE );
		$bk  = get_page_by_path( 'banki-kodok', OBJECT, PostTypes::POST_TYPE );
		$check( 'search: KB scope (both KBs)', array( $bk->ID ) === $ids( 'zárolás', $kb1 ) && array( $crm->ID ) === $ids( 'zárolás', 'tudasbazis' ) && array() === $ids( 'ügyfélkapcsolat', $kb1 ) && array( $crm->ID ) === $ids( 'ügyfélkapcsolat', $kb2 ) );
		$names = array_map( static fn( $id ) => get_post_field( 'post_name', $id ), $ids( 'nyomtatás' ) );
		$check( 'search ranking: exact title > title match > body', array( 'nyomtatas', 'beszamolok-nyomtatasa', 'altalanos-szuresi-feltetelek' ) === $names, $json( $names ) );
		$check( 'search: infix match in compounds (szamla → Bankszámlák)', in_array( get_page_by_path( 'bankszamlak', OBJECT, PostTypes::POST_TYPE )->ID, $ids( 'szamla' ), true ) );
		$check( 'search: headings count (Relatív dátumok)', array( get_page_by_path( 'altalanos-szuresi-feltetelek', OBJECT, PostTypes::POST_TYPE )->ID ) === $ids( 'relativ datum' ) );
		$check( 'search: shorter than 2 characters gives nothing', array() === $ids( 'a' ) && 0 === fx_docs_search( ' ' )['total'] );
		$res  = fx_docs_search( 'zárolás', $kb1 );
		$item = $res['results'][0];
		$check( 'search result: url, path, highlighted snippet', get_permalink( $bk ) === $item['url'] && array( 'Kézikönyv', 'Pénzügy', 'Bank', 'Kód-definíciók' ) === $item['path'] && str_contains( $item['snippet'], '<mark>zárolás</mark>' ), $json( $item ) );
		$check( 'search: limit and total', 1 === count( fx_docs_search( 'nyomtatas', null, 1 )['results'] ) && 3 === fx_docs_search( 'nyomtatas', null, 1 )['total'] );

		// Index follows edits.
		$draft = get_page_by_path( 'keszletkezeles-vazlat', OBJECT, PostTypes::POST_TYPE );
		$check( 'index: draft not searchable', array() === $ids( 'keszletkezeles vazlat' ) );
		wp_update_post(
			array(
				'ID'         => $bk->ID,
				'post_title' => 'Banki kódok frissítve',
			)
		);
		$check( 'index: title change found right away (cache invalidated)', array( $bk->ID ) === $ids( 'frissitve' ) );
		wp_update_post(
			array(
				'ID'         => $bk->ID,
				'post_title' => 'Banki kódok',
			)
		);
		wp_set_object_terms( $bk->ID, 'nyomtatas', Taxonomies::TAG, true );
		$check( 'index: tag names searchable', in_array( $bk->ID, $ids( 'nyomtatas' ), true ) );
		wp_remove_object_terms( $bk->ID, 'nyomtatas', Taxonomies::TAG );
		$check( 'index: tag removal re-indexes', ! in_array( $bk->ID, $ids( 'nyomtatas' ), true ) );
		wp_trash_post( $bk->ID );
		$check( 'index: trashed doc removed', array() === $ids( 'banki kodok' ) );
		wp_untrash_post( $bk->ID );
		wp_publish_post( $bk->ID );
		$check( 'index: restored doc back', array( $bk->ID ) === $ids( 'banki kodok' ) );
		wp_update_post(
			array(
				'ID'            => $bk->ID,
				'post_password' => 'x',
			)
		);
		$check( 'index: password-protected doc not searchable', array() === $ids( 'banki kodok' ) );
		wp_update_post(
			array(
				'ID'            => $bk->ID,
				'post_password' => '',
			)
		);

		// A doc without own KB inherits it from its category: moving the
		// category to the other KB moves the doc in the index too.
		$parent = get_term_by( 'slug', 'penzugy', Taxonomies::CATEGORY );
		wp_remove_object_terms( $bk->ID, $kb1->term_id, Taxonomies::KB );
		$check( 'index: KB inherited from the category', array( $bk->ID ) === $ids( 'banki kodok', $kb1 ) );
		fx_docs()->meta()->set_category_kb( $parent->term_id, $kb2->term_id );
		$check( 'index: category KB change re-syncs the KB ids', array( $bk->ID ) === $ids( 'banki kodok', $kb2 ) && array() === $ids( 'banki kodok', $kb1 ) );
		fx_docs()->meta()->set_category_kb( $parent->term_id, $kb1->term_id );
		wp_set_object_terms( $bk->ID, $kb1->term_id, Taxonomies::KB, true );
		$check( 'index: and back', array( $bk->ID ) === $ids( 'banki kodok', $kb1 ) );

		// REST + log.
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Flexium\Docs\Data\Schema::table( 'search_log' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		add_filter( 'fx_docs_rate_limit', '__return_zero' );
		$_SERVER['REMOTE_ADDR'] = '192.0.2.20';
		do_action( 'rest_api_init', rest_get_server() );
		$get  = static function ( array $params ) {
			$request = new WP_REST_Request( 'GET', '/flexium-docs/v1/search' );
			$request->set_query_params( $params );
			return rest_do_request( $request );
		};
		$r    = $get(
			array(
				'q'  => 'ZÁROLÁS',
				'kb' => 'kezikonyv',
			)
		);
		$data = $r->get_data();
		$check( 'REST search: 200, KB scoped, more_url to the results page', 200 === $r->get_status() && 1 === $data['total'] && $bk->ID === $data['results'][0]['id'] && str_contains( $data['more_url'], '/dokumentacio/kezikonyv/?fx_docs_s=' ), $json( $data ) );
		$check(
			'REST search: unknown KB 400, missing q 400',
			400 === $get(
				array(
					'q'  => 'x',
					'kb' => 'nope',
				)
			)->get_status() && 400 === $get( array() )->get_status()
		);
		$check( 'REST search: no KB = every KB', 2 === $get( array( 'q' => 'zarolas' ) )->get_data()['total'] );
		$post = static function ( array $body ) {
			$request = new WP_REST_Request( 'POST', '/flexium-docs/v1/search/log' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
			return rest_do_request( $request );
		};
		$check( 'REST search log: nonce required', 403 === $post( array( 'q' => 'zarolas' ) )->get_status() );
		$nonce = wp_create_nonce( 'fx_docs_feedback' );
		$post(
			array(
				'q'     => 'Zárolás',
				'kb'    => 'kezikonyv',
				'nonce' => $nonce,
			)
		);
		$post(
			array(
				'q'     => 'ZAROLAS',
				'kb'    => 'kezikonyv',
				'nonce' => $nonce,
			)
		);
		$post(
			array(
				'q'     => 'nincs ilyen szo',
				'nonce' => $nonce,
			)
		);
		$top = fx_docs()->search_log()->top( 1 );
		$check( 'search log: normalized, aggregated per day and KB, result counts', array( 'zarolas', $kb1->term_id, 2, 1 ) === array_values( $top[0] ) && 'nincs ilyen szo' === ( fx_docs()->search_log()->top( 1, true )[0]['query_norm'] ?? '' ), $json( $top ) );
		$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', Flexium\Docs\Data\Schema::table( 'search_log' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$check( 'search log: no personal data columns', array() === array_intersect( array( 'ip', 'user_id', 'visitor_hash', 'user_agent' ), (array) $columns ), $json( $columns ) );
		remove_all_filters( 'fx_docs_rate_limit' );
		add_filter( 'fx_docs_rate_limit', static fn( $limit, $action ) => 'search' === $action ? 1 : 0, 10, 2 );
		$get( array( 'q' => 'bank' ) );
		$check( 'REST search: rate limited (429)', 429 === $get( array( 'q' => 'bank' ) )->get_status() );
		remove_all_filters( 'fx_docs_rate_limit' );

		// D1: work list of searches without results.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Flexium\Docs\Data\Schema::table( 'search_log' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$slog = fx_docs()->search_log();
		$kbid = (int) get_term_by( 'slug', 'kezikonyv', Taxonomies::KB )->term_id;
		foreach ( array( 'szamla sztorno', 'szamla sztorno', 'sztorno szamla', 'leltar' ) as $q ) {
			$slog->record( $q, $kbid, 0 );
		}
		$slog->record( 'nyomtatas', $kbid, 3 );
		delete_option( Flexium\Docs\Admin\SearchPage::HANDLED_OPTION );
		$work = Flexium\Docs\Admin\SearchPage::missing_rows( 30, 0 );
		$check( 'no-result work list: word order merged, found queries left out', 2 === count( $work ) && 'szamla sztorno' === $work[0]['query'] && 3 === $work[0]['searches'] && array( 'sztorno szamla' ) === $work[0]['variants'] && 'leltar' === $work[1]['query'], $json( $work ) );
		update_option( Flexium\Docs\Admin\SearchPage::HANDLED_OPTION, array( $kbid . '|leltar' => gmdate( 'Y-m-d' ) ) );
		$check( 'no-result work list: handled hidden (shown on request)', 1 === count( Flexium\Docs\Admin\SearchPage::missing_rows( 30, 0 ) ) && 2 === count( Flexium\Docs\Admin\SearchPage::missing_rows( 30, 0, true ) ) );
		delete_option( Flexium\Docs\Admin\SearchPage::HANDLED_OPTION );

		// D2: synonym dictionary.
		$syn = Flexium\Docs\Search\Synonyms::class;
		delete_option( $syn::OPTION );
		delete_option( $syn::HISTORY_OPTION );
		$syn::reset();
		$check( 'synonyms: unknown word finds nothing before', 0 === fx_docs_search( 'printing' )['total'] );
		$syn::save(
			array(
				array( 'terms' => 'nyomtatás, printing' ),
				array( 'terms' => 'bizonylat, számla, invoice' ),
				array( 'terms' => 'egyetlen' ),
			)
		);
		$check( 'synonyms: groups of one word dropped', 2 === count( $syn::groups() ) );
		$check( 'synonyms: a synonym finds the docs of the other word', fx_docs_search( 'printing' )['total'] > 0 && fx_docs_search( 'printing' )['total'] === fx_docs_search( 'nyomtatás' )['total'] );
		$check( 'synonyms: a word with a suffix matches (számlát → számla)', fx_docs_search( 'számlát' )['total'] > 0 && in_array( 'szamla', $syn::expand( 'szamlat', 0 )['terms']['szamlat'] ?? array(), true ) );
		$syn::save(
			array(
				array(
					'terms'  => 'rövid, rövidítés hosszú',
					'oneway' => true,
				),
			)
		);
		$check( 'synonyms: one-way groups only expand the first word', array() !== $syn::expand( 'rovid', 0 )['terms'] && array() === $syn::expand( 'rovidites hosszu', 0 )['phrases'] );
		$check( 'synonyms: history kept for restore', 2 === count( $syn::history() ) && $syn::restore( 0 ) && 2 === count( $syn::groups() ) );
		$csv    = $syn::to_csv();
		$parsed = $syn::parse( "Válasz:\n```csv\n" . $csv . "\n;*;=;leltár | inventory\n;nincs-ilyen-kb;=;alma | körte\n```" );
		$check( 'synonyms: CSV round trip unchanged, AI block parsed, unknown KB reported', 2 === $syn::diff( $syn::parse( $csv )['groups'] )['same'] && 3 === count( $parsed['groups'] ) && 1 === count( $parsed['errors'] ), $json( $parsed ) );
		$diff = $syn::diff( $parsed['groups'], true );
		$check( 'synonyms: import diff (1 new, 2 same)', 1 === count( $diff['add'] ) && 2 === $diff['same'] && array() === $diff['remove'] );
		$check( 'synonyms: only chosen changes applied', 2 === $syn::apply( $diff, array() ) && 3 === $syn::apply( $diff, array( 'add:0' ) ) );
		$check( 'synonyms: AI package has the task, context and the CSV block', str_contains( $syn::ai_package( array( 'docs' => array( 'Nyomtatás' ) ) ), '```csv' ) );
		$syn::save(
			array(
				array( 'terms' => 'termék, cikk' ),
				array( 'terms' => 'termékdíj, környezetvédelmi díj' ),
			)
		);
		$check(
			'synonyms: the closest group word wins (termékdíj is not widened by termék)',
			array( 'kornyezetvedelmi dij' ) === ( $syn::expand( 'termekdij', 0 )['terms']['termekdij'] ?? null ) && in_array( 'cikk', $syn::expand( 'termekek', 0 )['terms']['termekek'] ?? array(), true ),
			$json( $syn::expand( 'termekdij', 0 ) )
		);
		delete_option( $syn::OPTION );
		delete_option( $syn::HISTORY_OPTION );
		$syn::reset();
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Flexium\Docs\Data\Schema::table( 'search_log' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		break;

	case 'shortcodes':
		foreach ( array_keys( Flexium\Docs\Front\Shortcodes::TAGS ) as $tag ) {
			$check( "shortcode [$tag] registered", shortcode_exists( $tag ) );
		}
		$html = do_shortcode( '[fx_docs_search kb="tudasbazis" placeholder="Keress itt"]' );
		$check( 'search: embed wrapper, KB, placeholder, our input name', str_contains( $html, 'fx-docs-embed--search' ) && str_contains( $html, 'data-kb="tudasbazis"' ) && str_contains( $html, 'placeholder="Keress itt"' ) && str_contains( $html, 'name="fx_docs_s"' ) );

		$grid = do_shortcode( '[fx_docs_category_grid kb="kezikonyv" columns="2"]' );
		$check( 'grid: every top-level category of the KB, column class', 3 === substr_count( $grid, 'betterdocs-single-category-wrapper' ) && str_contains( $grid, 'fx-docs-cols-2' ) );
		$grid = do_shortcode( '[fx_docs_category_grid terms="penzugy,panel" show_icon="false" show_count="no" nested="false" limit="1" title_tag="h4"]' );
		preg_match_all( '/<h4 class="betterdocs-category-title">([^<]+)</', $grid, $m );
		$check( 'grid: terms in the given order, h4', array( 'Pénzügy', 'Panel általános működése' ) === $m[1], $json( $m[1] ) );
		$check( 'grid: show_icon / show_count / nested off', ! str_contains( $grid, 'betterdocs-category-icon' ) && ! str_contains( $grid, 'betterdocs-category-items-counts' ) && ! str_contains( $grid, 'betterdocs-nested-category-wrapper' ) );
		$check( 'grid: limit="1" → one doc + More link', 1 === substr_count( $grid, 'fa-file-alt' ) && 2 === substr_count( $grid, 'betterdocs-category-link-btn' ), (string) substr_count( $grid, 'fa-file-alt' ) );
		$grid = do_shortcode( '[fx_docs_category_grid kb="kezikonyv" orderby="name" order="desc" show_docs="false"]' );
		preg_match_all( '/class="betterdocs-category-title">([^<]+)</', $grid, $m );
		$check( 'grid: orderby name desc, show_docs off', array( 'Pénzügy', 'Panel általános működése', 'Beszámolók' ) === $m[1] && ! str_contains( $grid, 'betterdocs-articles-list' ), $json( $m[1] ) );
		$check( 'grid: unknown terms / KB give nothing', '' === do_shortcode( '[fx_docs_category_grid terms="nincs-ilyen"]' ) );

		$list = do_shortcode( '[fx_docs_category_list kb="kezikonyv"]' );
		$check( 'list: top-level categories with counts and nested sub-categories', 3 === substr_count( $list, 'class="fxc-cat"' ) && str_contains( $list, 'fxc-pill' ) && str_contains( $list, '>Bank<' ) && str_contains( $list, 'fx-docs-embed--list' ) );
		$check( 'list: nested="false" show_count="false"', ! str_contains( do_shortcode( '[fx_docs_category_list kb="kezikonyv" nested="false" show_count="false"]' ), 'fxc-tree' ) && ! str_contains( do_shortcode( '[fx_docs_category_list kb="kezikonyv" show_count="false"]' ), 'fxc-pill' ) );

		$view = fx_docs_view();
		$kb   = get_term_by( 'slug', 'kezikonyv', Taxonomies::KB );
		$top  = get_page_by_path( 'penztar', OBJECT, PostTypes::POST_TYPE );
		update_post_meta( $top->ID, '_fx_docs_views', 999 );
		update_option( Flexium\Docs\Search\Index::VERSION_OPTION, (string) ( (int) get_option( Flexium\Docs\Search\Index::VERSION_OPTION ) + 1 ) );
		$pop = wp_list_pluck( $view->popular( $kb, 3 ), 'ID' );
		$check( 'popular: most viewed first, KB scoped, limit', 3 === count( $pop ) && $top->ID === $pop[0] && array() === array_diff( $pop, wp_list_pluck( array_filter( array_map( 'get_post', $pop ), static fn( $p ) => 'kezikonyv' === fx_docs()->relations()->doc_url_kb( $p )?->slug ), 'ID' ) ), $json( $pop ) );
		$check( 'popular: current doc excluded', ! in_array( $top->ID, wp_list_pluck( $view->popular( $kb, 3, $top->ID ), 'ID' ), true ) );
		$html = do_shortcode( '[fx_docs_popular kb="kezikonyv" limit="2" title="Top"]' );
		$check( 'popular shortcode: title, 2 items, own box id', str_contains( $html, '<span>Top</span>' ) && 2 === substr_count( $html, '<li>' ) && str_contains( $html, 'data-slot="popular-docs"' ) && ! str_contains( $html, 's09-kapcsolodo' ) );
		delete_post_meta( $top->ID, '_fx_docs_views' );

		$doc  = get_page_by_path( 'nyomtatas', OBJECT, PostTypes::POST_TYPE );
		$html = do_shortcode( '[fx_docs_feedback doc="' . $doc->ID . '"]' );
		$check( 'feedback: vote + help form for the given doc', str_contains( $html, 'data-fx-docs-helpful data-doc="' . $doc->ID . '"' ) && str_contains( $html, 'betterdocs-feedback-form' ) && str_contains( $html, 'name="doc_id" value="' . $doc->ID . '"' ) );
		$html = do_shortcode( '[fx_docs_feedback doc="' . $doc->ID . '" vote="false"]' );
		$check( 'feedback: vote="false"', ! str_contains( $html, 'data-fx-docs-helpful' ) && str_contains( $html, 'betterdocs-feedback-form' ) );
		$draft = get_page_by_path( 'keszletkezeles-vazlat', OBJECT, PostTypes::POST_TYPE );
		$check( 'feedback: draft or missing doc renders nothing', '' === do_shortcode( '[fx_docs_feedback doc="' . $draft->ID . '"]' ) && '' === do_shortcode( '[fx_docs_feedback]' ) );

		// BetterDocs aliases.
		$compat = fx_docs()->service( 'compat_bd_sc' );
		foreach ( array_keys( Flexium\Docs\Compat\BetterDocsShortcodes::tags() ) as $tag ) {
			$check( "BetterDocs alias [$tag] registered", shortcode_exists( $tag ) );
		}
		$native = $compat->translate(
			'betterdocs_category_grid',
			array(
				'column'                  => '2',
				'nested_subcategory'      => 'false',
				'posts_per_page'          => '-1',
				'multiple_knowledge_base' => 'true',
				'kb_slug'                 => 'tudasbazis',
				'masonry'                 => 'true',
			)
		);
		$check(
			'compat: grid attributes mapped',
			array(
				'columns' => '2',
				'nested'  => 'false',
				'limit'   => '',
				'kb'      => 'tudasbazis',
			) == $native, // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- order-independent comparison.
			$json( $native )
		);
		$check(
			'compat: kb_slug ignored without multiple_knowledge_base',
			! isset(
				$compat->translate(
					'betterdocs_category_grid',
					array(
						'kb_slug'                 => 'x',
						'multiple_knowledge_base' => 'false',
					)
				)['kb']
			)
		);
		$check(
			'compat: category box = cards without docs, feedback form = help only',
			'false' === $compat->translate( 'betterdocs_category_box', array() )['show_docs'] && array(
				'vote' => 'false',
				'help' => 'true',
			) === $compat->translate( 'betterdocs_feedback_form', array() )
		);
		$out = do_shortcode( '[betterdocs_search_form placeholder="Keresés"] [betterdocs_category_grid] [betterdocs_category_box] [betterdocs_category_list] [betterdocs_popular_articles post_per_page="2"] [betterdocs_feedback_form]' );
		$check( 'compat: no raw BetterDocs shortcode text', ! str_contains( $out, '[betterdocs' ) && 5 === substr_count( $out, 'fx-docs-embed--' ), (string) substr_count( $out, 'fx-docs-embed--' ) );
		$check( 'assets: shortcodes detected in content (aliases too)', array( 'search', 'grid', 'popular' ) === fx_docs()->service( 'shortcodes' )->kinds_in( 'a [fx_docs_search] [betterdocs_category_box] [betterdocs_popular_articles] [other]' ) );

		foreach ( array_keys( Flexium\Docs\Compat\BetterDocsShortcodes::tags() ) as $tag ) {
			remove_shortcode( $tag );
		}
		fx_docs()->settings()->update( array( 'betterdocs_shortcodes' => false ) );
		$compat->add_shortcodes();
		$check( 'compat: setting off → aliases not registered', ! shortcode_exists( 'betterdocs_category_grid' ) );
		fx_docs()->settings()->update( array( 'betterdocs_shortcodes' => true ) );
		add_shortcode( 'betterdocs_category_grid', static fn() => 'other plugin' );
		$compat->add_shortcodes();
		$check( 'compat: a tag owned by other code is left alone', 'other plugin' === do_shortcode( '[betterdocs_category_grid]' ) );
		break;

	case 'seo':
		$settings = fx_docs()->settings();
		$check( 'SEO settings: categories indexed, tags not, own output on, "|" separator', true === $settings->get( 'index_categories' ) && false === $settings->get( 'index_tags' ) && true === $settings->get( 'seo_output' ) && '|' === $settings->get( 'title_separator' ) );
		$lead = Flexium\Docs\Seo\Context::lead( '<h2>Cím</h2><p>Első bekezdés.</p><ul><li>pont</li></ul><p>Második &amp; bekezdés.</p>' );
		$check( 'description: paragraphs only, no headings or lists', 'Első bekezdés. Második & bekezdés.' === $lead, $lead );
		$sitemaps = fx_docs()->service( 'seo_sitemaps' );
		$check( 'sitemaps: tags excluded by default, categories kept', array( Taxonomies::TAG ) === $sitemaps->excluded_taxonomies() );
		$settings->update( array( 'index_categories' => false ) );
		$check(
			'sitemaps: categories excluded when not indexed',
			in_array( Taxonomies::CATEGORY, $sitemaps->excluded_taxonomies(), true ) && ! isset(
				$sitemaps->core_taxonomies(
					array(
						Taxonomies::CATEGORY => 1,
						Taxonomies::KB       => 1,
					)
				)[ Taxonomies::CATEGORY ]
			)
		);
		$settings->update( array( 'index_categories' => true ) );
		$args = $sitemaps->core_term_args( array( 'hide_empty' => true ), Taxonomies::CATEGORY );
		$check( 'sitemaps: categories by subtree (no direct docs is fine), empty subtrees excluded', false === $args['hide_empty'] && array() === $args['exclude'] );
		$empty = wp_insert_term( 'FX smoke üres', Taxonomies::CATEGORY );
		$check( 'sitemaps: a category without any doc is excluded', in_array( (int) $empty['term_id'], $sitemaps->empty_category_ids(), true ) );
		wp_delete_term( (int) $empty['term_id'], Taxonomies::CATEGORY );
		$check( 'SEO plugin detection: none on the test site', '' === Flexium\Docs\Seo\Head::seo_plugin() && fx_docs()->service( 'seo_head' )->enabled() );
		add_filter( 'fx_docs_seo_output', '__return_false' );
		$check( 'fx_docs_seo_output filter turns the own output off', false === fx_docs()->service( 'seo_head' )->enabled() );
		remove_filter( 'fx_docs_seo_output', '__return_false' );
		$check( 'Yoast / Rank Math filters registered', has_filter( 'wpseo_robots' ) && has_filter( 'wpseo_breadcrumb_links' ) && has_filter( 'wpseo_schema_article_type' ) && has_filter( 'rank_math/frontend/robots' ) && has_filter( 'rank_math/json_ld' ) && has_filter( 'wpseo_sitemap_exclude_taxonomy' ) );
		$type = fx_docs()->service( 'seo_plugins' )->yoast_article_type( 'None', (object) array( 'object_sub_type' => PostTypes::POST_TYPE ) );
		$check( 'Yoast: docs are TechArticle, other types untouched', 'TechArticle' === $type && 'Article' === fx_docs()->service( 'seo_plugins' )->yoast_article_type( 'Article', (object) array( 'object_sub_type' => 'post' ) ) );
		break;

	case 'admin':
		global $wpdb;
		$make_user = static function ( string $role ): int {
			$login = 'fx_smoke_' . $role;
			$user  = get_user_by( 'login', $login );
			return $user ? (int) $user->ID : (int) wp_insert_user(
				array(
					'user_login' => $login,
					'user_pass'  => wp_generate_password(),
					'user_email' => $login . '@example.com',
					'role'       => $role,
				)
			);
		};
		$editor    = $make_user( 'editor' );
		$author    = $make_user( 'author' );
		$check( 'capabilities: editor can order and see statistics, not change settings', user_can( $editor, Flexium\Docs\Rest\OrderController::capability() ) && user_can( $editor, Flexium\Docs\Admin\StatsPage::capability() ) && ! user_can( $editor, Flexium\Docs\Admin\SettingsPage::capability() ) );
		$check( 'capabilities: author can neither order nor see statistics', ! user_can( $author, Flexium\Docs\Rest\OrderController::capability() ) && ! user_can( $author, Flexium\Docs\Admin\StatsPage::capability() ) );

		do_action( 'rest_api_init', rest_get_server() );
		$order  = static function ( array $body ) {
			$request = new WP_REST_Request( 'POST', '/flexium-docs/v1/order' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
			return rest_do_request( $request );
		};
		$cat    = static fn( string $slug ) => get_term_by( 'slug', $slug, Taxonomies::CATEGORY );
		$doc    = static fn( string $slug ) => get_page_by_path( $slug, OBJECT, PostTypes::POST_TYPE );
		$kb     = get_term_by( 'slug', 'kezikonyv', Taxonomies::KB );
		$roots  = static fn() => wp_list_pluck( fx_docs_get_kb_tree( $kb ), 'slug' );
		$before = $roots();

		wp_set_current_user( $author );
		$check( 'REST order: author gets 403', 403 === $order( array( 'categories' => array( '0' => array( $cat( 'penzugy' )->term_id ) ) ) )->get_status() );
		wp_set_current_user( 0 );
		$check( 'REST order: visitor gets 401', 401 === $order( array( 'categories' => array() ) )->get_status() );

		wp_set_current_user( $editor );
		$new = array_reverse( $before );
		$ids = array_map( static fn( $slug ) => $cat( $slug )->term_id, $new );
		$r   = $order( array( 'categories' => array( '0' => array_merge( $ids, array( $cat( 'bank' )->term_id ) ) ) ) );
		$check( 'REST order: editor reorders top-level categories; a child sent as top-level is ignored', 200 === $r->get_status() && 3 === $r->get_data()['saved']['categories'] && $new === $roots(), $json( $roots() ) );
		$beszamolok = $cat( 'beszamolok' );
		$docs_now   = fx_docs_get_category_node( $beszamolok->term_id )['docs'];
		$r          = $order( array( 'docs' => array( (string) $beszamolok->term_id => array_merge( array_reverse( $docs_now ), array( $doc( 'crm-altalanosan' )->ID ) ) ) ) );
		$check( 'REST order: docs reordered; a doc of another category is ignored', 200 === $r->get_status() && array_reverse( $docs_now ) === fx_docs_get_category_node( $beszamolok->term_id )['docs'] && 2 === $r->get_data()['saved']['docs'] );
		$check( 'REST order: only our meta keys written', '' === get_term_meta( $beszamolok->term_id, '_docs_order', true ) || get_term_meta( $beszamolok->term_id, '_docs_order', true ) !== implode( ',', array_reverse( $docs_now ) ) );
		$check( 'REST order: editor may reorder knowledge bases (has the KB capability)', 200 === $order( array( 'kbs' => wp_list_pluck( fx_docs_get_knowledge_bases(), 'term_id' ) ) )->get_status() );
		$groups_before = fx_docs()->kb_settings()->get( $kb )['landing_groups'];
		$first         = array_map( 'intval', $groups_before[0]['term_ids'] );
		$r             = $order( array( 'groups' => array( $kb->term_id . ':0' => array_reverse( $first ) ) ) );
		$check( 'REST order: landing group order saved to the group', 200 === $r->get_status() && array_reverse( $first ) === array_map( 'intval', fx_docs()->kb_settings()->get( $kb )['landing_groups'][0]['term_ids'] ) );
		$r = $order( array( 'groups' => array( $kb->term_id . ':0' => array( $cat( 'penzugy' )->term_id ) ) ) );
		$check( 'REST order: a category from another group is refused', 0 === $r->get_data()['saved']['groups'] && array_reverse( $first ) === array_map( 'intval', fx_docs()->kb_settings()->get( $kb )['landing_groups'][0]['term_ids'] ) );
		$order( array( 'groups' => array( $kb->term_id . ':0' => $first ) ) );
		$order( array( 'categories' => array( '0' => array_map( static fn( $slug ) => $cat( $slug )->term_id, $before ) ) ) );
		$order( array( 'docs' => array( (string) $beszamolok->term_id => $docs_now ) ) );
		wp_set_current_user( 0 );

		// View counter.
		$counter = fx_docs()->service( 'views' );
		$table   = Flexium\Docs\Data\Schema::table( 'views' );
		$nyomtat = $doc( 'nyomtatas' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE post_id = %d', $table, $nyomtat->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		delete_post_meta( $nyomtat->ID, '_fx_docs_views' );
		$counter->record( $nyomtat->ID, $kb->term_id );
		$counter->record( $nyomtat->ID, $kb->term_id );
		$day = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT views FROM %i WHERE post_id = %d AND day = %s', $table, $nyomtat->ID, gmdate( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$check( 'views: one row per doc and day, total meta', 2 === $day && 2 === (int) get_post_meta( $nyomtat->ID, '_fx_docs_views', true ) );
		$check( 'views: bots and empty user agents are not counted', Flexium\Docs\Analytics\ViewCounter::is_bot( 'Mozilla/5.0 (compatible; Googlebot/2.1)' ) && Flexium\Docs\Analytics\ViewCounter::is_bot( '' ) && Flexium\Docs\Analytics\ViewCounter::is_bot( 'Mozilla/5.0 HeadlessChrome/130' ) && ! Flexium\Docs\Analytics\ViewCounter::is_bot( 'Mozilla/5.0 (Windows NT 10.0) Firefox/130.0' ) );
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Firefox/130.0';
		add_filter( 'fx_docs_rate_limit', '__return_zero' );
		$request = new WP_REST_Request( 'POST', '/flexium-docs/v1/view' );
		$request->set_param( 'doc_id', $nyomtat->ID );
		$draft_request = new WP_REST_Request( 'POST', '/flexium-docs/v1/view' );
		$draft_request->set_param( 'doc_id', $doc( 'keszletkezeles-vazlat' )->ID );
		$check( 'REST view: counted for a published doc, not for a draft', true === rest_do_request( $request )->get_data()['counted'] && false === rest_do_request( $draft_request )->get_data()['counted'] );
		remove_filter( 'fx_docs_rate_limit', '__return_zero' );
		fx_docs()->settings()->update( array( 'track_views' => false ) );
		$check( 'views: setting off → nothing counted', false === rest_do_request( $request )->get_data()['counted'] );
		fx_docs()->settings()->update( array( 'track_views' => true ) );

		// Statistics.
		$stats = new Flexium\Docs\Analytics\Stats( gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ), gmdate( 'Y-m-d' ), $kb->term_id );
		$top   = $stats->top_docs( 50 );
		$check( 'stats: today\'s views per doc', in_array( $nyomtat->ID, array_map( static fn( $row ) => $row['post']->ID, $top ), true ) && $stats->summary()['views'] >= 3 );
		$check( 'stats: invalid dates fall back, reversed range swapped', array( 'from', 'to', 'kb' ) === array_keys( ( new Flexium\Docs\Analytics\Stats( 'x', '2020-13-40' ) )->range() ) && '2024-01-01' === ( new Flexium\Docs\Analytics\Stats( '2024-02-01', '2024-01-01' ) )->range()['from'] );
		$check( 'CSV: formulas from visitor text neutralized', "'=HYPERLINK(1)" === Flexium\Docs\Admin\StatsPage::csv_cell( '=HYPERLINK(1)' ) && 'Normál' === Flexium\Docs\Admin\StatsPage::csv_cell( 'Normál' ) && 5 === Flexium\Docs\Admin\StatsPage::csv_cell( 5 ) );
		$rows = ( new Flexium\Docs\Admin\StatsPage( fx_docs()->relations() ) )->csv_rows( $stats, 'docs' );
		$check( 'CSV: header row + docs', array( 'doc_id', 'title', 'url', 'views', 'votes', 'helpful_percent' ) === $rows[0] && count( $rows ) > 1 );

		// URL category box.
		$multi = $doc( 'beszamolok-nyomtatasa' );
		$box   = new Flexium\Docs\Admin\UrlCategoryBox( fx_docs()->meta(), fx_docs()->relations() );
		wp_set_current_user( $editor );
		$_POST = array(
			'fx_docs_url_category_nonce' => wp_create_nonce( 'fx_docs_url_category' ),
			'fx_docs_url_category'       => (string) $cat( 'panel' )->term_id,
		);
		$box->save( $multi->ID, $multi );
		$check( 'URL category box: editor picks the other category → new address', str_contains( (string) get_permalink( $multi->ID ), '/panel/beszamolok-nyomtatasa/' ), get_permalink( $multi->ID ) );
		$_POST['fx_docs_url_category'] = (string) $cat( 'bank' )->term_id;
		$box->save( $multi->ID, $multi );
		$check( 'URL category box: a category the doc is not in → automatic', 0 === fx_docs()->meta()->doc_url_category_id( $multi->ID ) && str_contains( (string) get_permalink( $multi->ID ), '/beszamolok/beszamolok-nyomtatasa/' ) );
		$_POST['fx_docs_url_category_nonce'] = 'bad';
		$_POST['fx_docs_url_category']       = (string) $cat( 'panel' )->term_id;
		$box->save( $multi->ID, $multi );
		$check( 'URL category box: bad nonce changes nothing', 0 === fx_docs()->meta()->doc_url_category_id( $multi->ID ) );
		$_POST = array();
		wp_set_current_user( 0 );

		// Settings page fields map to real settings; blocks.
		$page = new Flexium\Docs\Admin\SettingsPage( fx_docs()->settings(), fx_docs()->kb_settings(), fx_docs()->relations() );
		$check( 'settings page: every field is a setting', array() === array_diff( array_keys( $page->global_fields() ), array_keys( fx_docs()->settings()->schema() ) ) && array() === array_diff( array_keys( Flexium\Docs\Admin\SettingsPage::component_labels() ), Flexium\Docs\Settings\KbSettings::COMPONENTS ) );
		$check( 'blocks registered and rendered through the shortcodes', WP_Block_Type_Registry::get_instance()->is_registered( 'flexium-docs/search' ) && str_contains( do_blocks( '<!-- wp:flexium-docs/category-grid {"kb":"kezikonyv","columns":2,"align":"wide"} /-->' ), 'class="alignwide wp-block-flexium-docs-category-grid"' ) && str_contains( do_blocks( '<!-- wp:flexium-docs/search {"kb":"tudasbazis"} /-->' ), 'data-kb="tudasbazis"' ) );
		fx_docs()->settings()->update( array( 'blocks' => false ) );
		$check( 'blocks: setting off', false === fx_docs()->service( 'blocks' )->enabled() );
		fx_docs()->settings()->update( array( 'blocks' => true ) );

		wp_delete_user( $editor );
		wp_delete_user( $author );
		// 1.3.0: plugin updates from GitHub releases.
		$release = array(
			'tag_name'     => 'v99.0.0',
			'html_url'     => 'https://github.com/x/y/releases/tag/v99.0.0',
			'body'         => "## Új\n- **Gyorsabb** `import`\n<script>x</script>",
			'published_at' => '2026-12-05T10:00:00Z',
			'assets'       => array(
				array(
					'name'                 => 'flexium-docs-99.0.0.zip',
					'browser_download_url' => 'https://github.com/VargaFerencINF/kezikonyv/releases/download/v99.0.0/flexium-docs-99.0.0.zip',
				),
			),
		);
		$parsed  = Flexium\Docs\Update\GitHubUpdater::parse( $release );
		$check( 'updater: release parsed (version, zip asset)', is_array( $parsed ) && '99.0.0' === $parsed['version'] && str_ends_with( $parsed['package'], 'flexium-docs-99.0.0.zip' ), $json( $parsed ) );
		$check( 'updater: drafts, pre-releases and releases without the zip are ignored', null === Flexium\Docs\Update\GitHubUpdater::parse( array_merge( $release, array( 'draft' => true ) ) ) && null === Flexium\Docs\Update\GitHubUpdater::parse( array_merge( $release, array( 'prerelease' => true ) ) ) && null === Flexium\Docs\Update\GitHubUpdater::parse( array_merge( $release, array( 'assets' => array() ) ) ) );
		$notes = Flexium\Docs\Update\GitHubUpdater::markdown( (string) $release['body'] );
		$check( 'updater: release notes as safe HTML', '<h4>Új</h4><ul><li><strong>Gyorsabb</strong> <code>import</code></li></ul><p>&lt;script&gt;x&lt;/script&gt;</p>' === $notes, $notes );
		$mock = static function ( $pre, $args, $url ) use ( &$release ) {
			return str_contains( (string) $url, 'api.github.com/repos/' ) ? array(
				'headers'  => array(),
				'body'     => (string) wp_json_encode( $release ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
			) : $pre;
		};
		add_filter( 'pre_http_request', $mock, 10, 3 );
		$updater = new Flexium\Docs\Update\GitHubUpdater( fx_docs()->settings() );
		$updater->flush();
		$base  = plugin_basename( FX_DOCS_FILE );
		$newer = $updater->inject( (object) array( 'checked' => array( $base => FX_DOCS_VERSION ) ) );
		$updater->flush();
		$release['tag_name'] = 'v' . FX_DOCS_VERSION;
		$same                = $updater->inject( (object) array( 'checked' => array( $base => FX_DOCS_VERSION ) ) );
		remove_filter( 'pre_http_request', $mock, 10 );
		$updater->flush();
		$check( 'updater: a newer release is offered with its zip', isset( $newer->response[ $base ] ) && '99.0.0' === $newer->response[ $base ]->new_version && str_ends_with( (string) $newer->response[ $base ]->package, '.zip' ), $json( $newer ) );
		$check( 'updater: the installed version is listed as up to date (auto-update toggle)', ! isset( $same->response[ $base ] ) && isset( $same->no_update[ $base ] ), $json( $same ) );
		$info = $updater->info( false, 'plugin_information', (object) array( 'slug' => 'flexium-docs' ) );
		$check( 'updater: "View details" answers for our slug only', is_object( $info ) && 'flexium-docs' === $info->slug && false === $updater->info( false, 'plugin_information', (object) array( 'slug' => 'akismet' ) ) );
		$updater->flush();
		break;

	case 'parallel_betterdocs':
		// Phase 13: BetterDocs active → Flexium Docs active in parallel mode, own objects.
		$check( 'active next to BetterDocs (no standby)', ! fx_docs_is_standby() && '' === fx_docs()->guard()->reason(), fx_docs()->guard()->reason() );
		$check( 'parallel mode forced and stored', Flexium\Docs\Compat\ParallelMode::forced() && Flexium\Docs\Compat\ParallelMode::active( fx_docs()->settings() ) && true === fx_docs_get_setting( 'parallel_mode' ) );
		$check( 'docs under the test base', 'dokumentacio-teszt' === fx_docs()->urls()->base() && '/dokumentacio-teszt/' === wp_parse_url( (string) get_post_type_archive_link( PostTypes::POST_TYPE ), PHP_URL_PATH ) );
		$check( 'both data models registered side by side', post_type_exists( 'docs' ) && post_type_exists( PostTypes::POST_TYPE ) && taxonomy_exists( 'doc_category' ) && taxonomy_exists( Taxonomies::CATEGORY ) && taxonomy_exists( Taxonomies::KB ) );
		$check( 'BetterDocs keeps its own post type', 'docs' !== PostTypes::POST_TYPE && get_post_type_object( 'docs' ) !== get_post_type_object( PostTypes::POST_TYPE ) );
		$check( 'no old-base rules and no sitemaps in parallel mode', array() === fx_docs()->router()->legacy_bases() && fx_docs()->service( 'seo_sitemaps' )->docs_excluded() && array( Taxonomies::KB, Taxonomies::CATEGORY, Taxonomies::TAG ) === fx_docs()->service( 'seo_sitemaps' )->excluded_taxonomies() );
		global $shortcode_tags;
		$ours = array_filter( array_keys( Flexium\Docs\Compat\BetterDocsShortcodes::tags() ), static fn( string $tag ): bool => isset( $shortcode_tags[ $tag ] ) && is_array( $shortcode_tags[ $tag ] ) && $shortcode_tags[ $tag ][0] instanceof Flexium\Docs\Compat\BetterDocsShortcodes );
		$check( 'no BetterDocs shortcode taken over in parallel mode', array() === $ours, $json( array_values( $ours ) ) );
		$rules = (array) get_option( 'rewrite_rules', array() );
		$check( 'no rewrite rule of ours on the BetterDocs base', ! isset( $rules['^dokumentacio(?:/(.*?))?/?$'] ) && ! isset( $rules['^docs(?:/(.*?))?/?$'] ) );
		( new Flexium\Docs\Admin\ParallelNotice( fx_docs()->settings() ) )->register();
		$admin = $notices_for( 'edit-' . PostTypes::POST_TYPE, 'administrator' );
		$check( 'parallel notice on the docs screens', str_contains( $admin, '/dokumentacio-teszt/' ) && str_contains( $admin, 'BetterDocs' ), $admin );
		$check( 'no parallel notice on unrelated screens', ! str_contains( $notices_for( 'edit-post', 'administrator' ), 'dokumentacio-teszt' ) );
		$cleanup_users();
		break;

	case 'parallel_reset':
		// After BetterDocs is gone the stored switch stays on until turned off.
		$check( 'switch stays on after BetterDocs is deactivated', ! Flexium\Docs\Compat\ParallelMode::forced() && Flexium\Docs\Compat\ParallelMode::active( fx_docs()->settings() ) );
		fx_docs()->settings()->update( array( 'parallel_mode' => false ) );
		$check( 'switch off: docs back on the docs base', 'dokumentacio' === fx_docs()->urls()->base() && array( 'docs', 'dokumentacio-teszt' ) === fx_docs()->router()->legacy_bases() );
		break;

	case 'standby_forced':
		$check( 'standby forced by constant', fx_docs_is_standby() && 'forced' === fx_docs()->guard()->reason(), fx_docs()->guard()->reason() );
		$check( 'forced notice text', str_contains( fx_docs()->guard()->notice_html(), 'FX_DOCS_FORCE_STANDBY' ) );
		break;

	case 'uninstall_seed':
		$smoke_post_id = wp_insert_post(
			array(
				'post_title'  => 'FX smoke post',
				'post_status' => 'draft',
			)
		);
		$smoke_term    = wp_insert_term( 'FX smoke term', 'category' );
		$term_id       = is_wp_error( $smoke_term ) ? (int) $smoke_term->get_error_data() : (int) $smoke_term['term_id'];
		update_post_meta( $smoke_post_id, '_fx_docs_smoke', 1 );
		update_term_meta( $term_id, '_fx_docs_smoke', 1 );
		// Real content with its structure: kept by uninstall (a reinstall
		// brings it back unchanged); caches and user meta go.
		$kb_term  = wp_insert_term( 'FX smoke kept KB', Taxonomies::KB );
		$cat_term = wp_insert_term( 'FX smoke kept category', Taxonomies::CATEGORY );
		$kept_doc = wp_insert_post(
			array(
				'post_type'   => PostTypes::POST_TYPE,
				'post_title'  => 'FX smoke kept doc',
				'post_status' => 'publish',
			)
		);
		update_term_meta( $cat_term['term_id'], '_fx_docs_kb', $kb_term['term_id'] );
		update_term_meta( $cat_term['term_id'], '_fx_docs_icon', 'flexium:forint' );
		update_post_meta( $kept_doc, '_fx_docs_url_category', $cat_term['term_id'] );
		update_post_meta( $kept_doc, '_fx_docs_health', array( array( 'code' => 'short_doc' ) ) );
		update_user_meta( 1, '_fx_docs_smoke_user', 1 );
		update_option( 'fx_smoke_kept', array( $kept_doc, $cat_term['term_id'], $kb_term['term_id'] ) );
		set_transient( 'fx_docs_smoke', 1, HOUR_IN_SECONDS );
		// Sentinels shaped like BetterDocs data: must survive our uninstall.
		update_post_meta( $smoke_post_id, '_betterdocs_meta_views', 7 );
		update_term_meta( $term_id, 'doc_category_order', 5 );
		update_term_meta( $term_id, '_docs_order', '1,2,3' );
		update_option( 'betterdocs_smoke_sentinel', 1 );
		update_option( 'fx_smoke_ids', array( $smoke_post_id, $term_id ) );
		// Demo objects are our own data: uninstall must remove them.
		( new Flexium\Docs\Demo\Seeder( fx_docs()->meta(), fx_docs()->kb_settings(), fx_docs()->tree() ) )->seed();
		WP_CLI::line( "SEEDED $smoke_post_id $term_id" );
		break;

	case 'uninstall_verify':
		list( $smoke_post_id, $term_id ) = get_option( 'fx_smoke_ids' );
		$check( 'own options removed', false === get_option( 'fx_docs_settings', false ) && false === get_option( 'fx_docs_version', false ) );
		$check( 'own transient removed', false === get_transient( 'fx_docs_smoke' ) );
		list( $kept_doc, $kept_cat, $kept_kb ) = get_option( 'fx_smoke_kept' );
		$check( 'docs content and its structure meta kept (reinstall brings it back)', null !== get_post( $kept_doc ) && (int) $kept_kb === (int) get_term_meta( $kept_cat, '_fx_docs_kb', true ) && 'flexium:forint' === get_term_meta( $kept_cat, '_fx_docs_icon', true ) && (int) $kept_cat === (int) get_post_meta( $kept_doc, '_fx_docs_url_category', true ) );
		$check( 'cache meta and user meta removed', '' === get_post_meta( $kept_doc, '_fx_docs_health', true ) && '' === get_user_meta( 1, '_fx_docs_smoke_user', true ) );
		$check( 'BetterDocs-like post meta kept', '7' === get_post_meta( $smoke_post_id, '_betterdocs_meta_views', true ) );
		$check( 'BetterDocs-like term meta kept', '5' === get_term_meta( $term_id, 'doc_category_order', true ) && '1,2,3' === get_term_meta( $term_id, '_docs_order', true ) );
		$check( 'BetterDocs-like option kept', '1' === (string) get_option( 'betterdocs_smoke_sentinel' ) );
		$check( 'posts and terms kept', null !== get_post( $smoke_post_id ) && null !== get_term( $term_id ) );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test assertion.
		$demo_left = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_name IN ('nyomtatas','crm-altalanosan','keszletkezeles-vazlat') OR post_title LIKE 'Demo ikon:%'" );
		$left      = array_filter( array( 'feedback', 'search', 'search_log' ), static fn( $t ) => null !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'fx_docs_' . $t ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$check( 'own tables dropped', array() === $left, implode( ',', $left ) );
		$check( 'demo docs, files and terms removed by uninstall', 0 === $demo_left && null === term_exists( 'kezikonyv' ) && null === term_exists( 'kod-definiciok-bank' ), (string) $demo_left );

		wp_delete_post( $smoke_post_id, true );
		wp_delete_term( $term_id, 'category' );
		delete_option( 'betterdocs_smoke_sentinel' );
		delete_option( 'fx_smoke_ids' );
		wp_delete_post( $kept_doc, true );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE term_id IN (%d, %d)", $kept_cat, $kept_kb ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test cleanup, taxonomies are not registered after uninstall.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN (SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id IN (%d, %d))", $kept_cat, $kept_kb ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test cleanup.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->term_taxonomy} WHERE term_id IN (%d, %d)", $kept_cat, $kept_kb ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test cleanup.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->terms} WHERE term_id IN (%d, %d)", $kept_cat, $kept_kb ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test cleanup.
		delete_option( 'fx_smoke_kept' );
		break;

	case 'import':
		// BetterDocs export import (Phase 11b) on a site without demo content.
		$fixtures = __DIR__ . '/fixtures/';
		$importer = fx_docs()->importer();
		$meta     = fx_docs()->meta();
		$host     = 'bd-fixture.example';
		// Category icon and KB header image: attachments of "the same site".
		$icon_id  = wp_insert_attachment(
			array(
				'post_title'     => 'FX smoke icon',
				'post_mime_type' => 'image/png',
				'post_status'    => 'inherit',
			)
		);
		$kbimg_id = wp_insert_attachment(
			array(
				'post_title'     => 'FX smoke KB image',
				'post_mime_type' => 'image/png',
				'post_status'    => 'inherit',
			)
		);
		$fixture  = get_temp_dir() . 'fx-smoke-export.xml';
		file_put_contents( $fixture, str_replace( array( '__ICON_ID__', '__KB_IMAGE_ID__' ), array( (string) $icon_id, (string) $kbimg_id ), (string) file_get_contents( $fixtures . 'betterdocs-export.xml' ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$source  = Flexium\Docs\Import\Source::open( $fixture, get_temp_dir(), $fixtures . 'betterdocs-docs-index.csv' );
		$index   = $source->index();
		$options = array(
			'modified' => $index['modified'],
			'links'    => $index['links'],
			'batch'    => 2,
		);
		$run_all = static function ( $file, array $opts ) use ( $importer ): array {
			$reader = new Flexium\Docs\Import\WxrReader( $file );
			$cursor = 'terms';
			$total  = array();
			$steps  = array();
			$guard  = 0;
			while ( 'done' !== $cursor && $guard++ < 20 ) {
				$step = $importer->run( $reader, $opts, $cursor );
				if ( is_wp_error( $step ) ) {
					$total['error'] = $step->get_error_message();
					break;
				}
				$steps[] = $cursor;
				foreach ( $step['stats'] as $key => $count ) {
					$total[ $key ] = ( $total[ $key ] ?? 0 ) + (int) $count;
				}
				$cursor = $step['cursor'];
			}
			$total['steps'] = implode( ',', $steps );
			return $total;
		};

		$reader = new Flexium\Docs\Import\WxrReader( $source->xml );
		$check( 'reader: site, 7 terms, 4 items', 'https://bd-fixture.example/' === $reader->site()['base_url'] && 7 === count( $reader->terms() ) && 4 === count( $reader->items() ) );
		$check( 'docs index: 2 dates (local → GMT), 2 links', 2 === count( $index['modified'] ) && 2 === count( $index['links'] ) );

		$plan = $importer->plan( $reader, $options );
		$check( 'dry run: 3 docs to create, KB / categories / tag to create', 3 === $plan['docs']['create'] && 2 === ( $plan['terms'][ Taxonomies::KB ]['create'] ?? 0 ) && 3 === ( $plan['terms'][ Taxonomies::CATEGORY ]['create'] ?? 0 ) && 1 === ( $plan['terms'][ Taxonomies::TAG ]['create'] ?? 0 ), $json( $plan ) );
		$check( 'dry run: FAQ category and FAQ post skipped, 1 link, 1 image', 1 === ( $plan['skipped']['betterdocs_faq_category'] ?? 0 ) && 1 === ( $plan['skipped']['betterdocs_faq'] ?? 0 ) && 1 === $plan['links'] && 1 === $plan['images'], $json( $plan ) );
		$check( 'dry run writes nothing', null === term_exists( 'kb-a', Taxonomies::KB ) && null === get_page_by_path( 'alpha', OBJECT, PostTypes::POST_TYPE ) );

		// A BetterDocs doc that carries an import id (e.g. from an old version
		// of this plugin) must never be matched or changed.
		$foreign = wp_insert_post(
			array(
				'post_type'    => 'docs',
				'post_status'  => 'publish',
				'post_title'   => 'BetterDocs Alpha',
				'post_name'    => 'alpha',
				'post_content' => 'untouched',
			)
		);
		update_post_meta( $foreign, '_fx_docs_import_id', $host . ':101' );
		$stats = $run_all( $source->xml, $options );
		$check( 'a BetterDocs doc with the same import id and slug is left alone', 'docs' === get_post_type( $foreign ) && 'BetterDocs Alpha' === get_the_title( $foreign ) && 'untouched' === get_post_field( 'post_content', $foreign ) && 3 === ( $stats['docs_created'] ?? 0 ) );
		$check( 'old id lookups ignore BetterDocs docs', $foreign !== Flexium\Docs\Import\Importer::post_for_old_id( 101 ) );
		wp_delete_post( $foreign, true );
		$check( 'import runs in steps (terms, 2 doc batches, finalize)', 'terms,docs:0,docs:2,finalize' === $stats['steps'], $json( $stats ) );
		$check( 'import counts', 3 === ( $stats['docs_created'] ?? 0 ) && 2 === ( $stats[ Taxonomies::KB . '_created' ] ?? 0 ) && 3 === ( $stats[ Taxonomies::CATEGORY . '_created' ] ?? 0 ) && 3 === ( $stats['links'] ?? 0 ) && 0 === ( $stats['links_missing'] ?? 0 ), $json( $stats ) );

		$alpha = get_page_by_path( 'alpha', OBJECT, PostTypes::POST_TYPE );
		$beta  = get_page_by_path( 'beta', OBJECT, PostTypes::POST_TYPE );
		$gamma = get_page_by_path( 'gamma', OBJECT, PostTypes::POST_TYPE );
		$kb_a  = get_term_by( 'slug', 'kb-a', Taxonomies::KB );
		$kb_b  = get_term_by( 'slug', 'kb-b', Taxonomies::KB );
		$par   = get_term_by( 'slug', 'cat-parent', Taxonomies::CATEGORY );
		$child = get_term_by( 'slug', 'cat-child', Taxonomies::CATEGORY );
		$cat_b = get_term_by( 'slug', 'cat-b', Taxonomies::CATEGORY );
		$check( 'docs and terms exist', $alpha && $beta && $gamma && $kb_a && $kb_b && $par && $child && $cat_b );
		if ( ! ( $alpha && $beta && $gamma && $kb_a && $kb_b && $par && $child && $cat_b ) ) {
			break;
		}
		$path = static fn( $url ): string => (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		$check( 'KB order from kb_order', 2 === $meta->term_order( $kb_a ) && 1 === $meta->term_order( $kb_b ) );
		$check( 'category parent and KB (empty KB list inherits)', $child->parent === $par->term_id && $kb_a->term_id === ( $meta->category_kb( $par->term_id )->term_id ?? 0 ) && $kb_b->term_id === ( $meta->category_kb( $cat_b->term_id )->term_id ?? 0 ) );
		$check( 'doc URL: KB, own category slug, doc', '/dokumentacio/kb-a/cat-child/alpha/' === $path( get_permalink( $alpha ) ), $path( get_permalink( $alpha ) ) );
		$check( 'URL category from the old URL (beats name order)', $par->term_id === $meta->doc_url_category_id( $beta->ID ), (string) $meta->doc_url_category_id( $beta->ID ) );
		$check( 'URL category by name (accent folded) without old URL', $cat_b->term_id === $meta->doc_url_category_id( $gamma->ID ) );
		$check( 'per-category doc order remapped', array( $gamma->ID, $beta->ID ) === array_map( 'intval', $meta->category_docs_order( $cat_b->term_id ) ), $json( $meta->category_docs_order( $cat_b->term_id ) ) );
		$check( '[link_from_postid] rewritten to the new permalink', false === strpos( $alpha->post_content, 'link_from_postid' ) && false !== strpos( $alpha->post_content, 'href="' . get_permalink( $beta ) . '"' ) );
		$check( 'absolute old category / doc links rewritten', false !== strpos( $alpha->post_content, (string) get_term_link( $cat_b ) ) && false !== strpos( get_post_field( 'post_content', $beta->ID ), (string) get_permalink( $alpha ) ) );
		$check( 'images keep the old address (media=keep)', false !== strpos( $alpha->post_content, 'https://bd-fixture.example/wp-content/uploads/2026/01/fx-fixture-pic.png' ) );
		$check( 'modification date from the docs index', '2026-02-12 01:40:09' === get_post_field( 'post_modified', $alpha->ID ), (string) get_post_field( 'post_modified', $alpha->ID ) );
		$check( 'meta: Yoast, old slug and views copied, others not', 'Alpha description from Yoast.' === get_post_meta( $alpha->ID, '_yoast_wpseo_metadesc', true ) && 'alpha-old' === get_post_meta( $alpha->ID, '_wp_old_slug', true ) && 42 === (int) get_post_meta( $alpha->ID, '_fx_docs_views', true ) && '' === get_post_meta( $alpha->ID, '_unrelated_meta', true ) );
		$check( 'Yoast primary category id remapped (key of our taxonomy)', $par->term_id === (int) get_post_meta( $beta->ID, '_yoast_wpseo_primary_' . Taxonomies::CATEGORY, true ) && '' === get_post_meta( $beta->ID, '_yoast_wpseo_primary_doc_category', true ) );
		$check( 'tag assigned', has_term( 'tag-x', Taxonomies::TAG, $gamma ) );
		$check( 'category icon and KB header image taken over when the attachment exists', $icon_id === $meta->category_icon_id( $cat_b->term_id ) && $kbimg_id === (int) fx_docs()->kb_settings()->get( $kb_a )['hero_image_id'] && 0 === $meta->category_icon_id( $child->term_id ) && 1 === ( $stats['icons'] ?? 0 ) && 1 === ( $stats['kb_images'] ?? 0 ), $json( $stats ) );
		$check( 'dry run counted the found images and warned about the missing one', 2 === $plan['term_images'] && (bool) preg_grep( '/^1 /', (array) $plan['warnings'] ), $json( $plan['warnings'] ) );
		$check( 'unknown author falls back to an administrator', user_can( (int) $alpha->post_author, 'manage_options' ), (string) $alpha->post_author );
		$check( 'import ids stored', $host . ':101' === get_post_meta( $alpha->ID, '_fx_docs_import_id', true ) && $host . ':23' === get_term_meta( $cat_b->term_id, '_fx_docs_import_id', true ) );
		$check( 'imported docs are searchable', in_array( $alpha->ID, array_map( 'intval', wp_list_pluck( (array) ( fx_docs_search( 'alpha lead', 'kb-a' )['results'] ?? array() ), 'id' ) ), true ) );
		$check( 'SEO: Yoast noindex and description honored', Flexium\Docs\Seo\Context::yoast_noindex( $gamma->ID ) && ! Flexium\Docs\Seo\Context::yoast_noindex( $alpha->ID ) && 'Alpha description from Yoast.' === Flexium\Docs\Seo\Context::yoast_description( $alpha ) );
		$sitemap_args = apply_filters( 'wp_sitemaps_posts_query_args', array(), PostTypes::POST_TYPE );
		$check(
			'core sitemap leaves out Yoast noindex docs',
			! in_array(
				$gamma->ID,
				get_posts(
					array_merge(
						$sitemap_args,
						array(
							'post_type'      => PostTypes::POST_TYPE,
							'fields'         => 'ids',
							'posts_per_page' => -1,
						)
					)
				),
				true
			)
		);

		// Compat: [link_from_postid] left in content.
		$compat = fx_docs()->service( 'compat_link' );
		// The filter only touches our own docs (never BetterDocs or other content).
		$other_id        = wp_insert_post(
			array(
				'post_type'   => 'post',
				'post_status' => 'draft',
				'post_title'  => 'FX smoke link_from_postid',
			)
		);
		$GLOBALS['post'] = get_post( $other_id );
		$raw             = 'x <a href="https://[link_from_postid id=102 withHttp=true]">b</a>';
		$check( 'compat [link_from_postid] left alone outside our docs', $compat && $raw === $compat->filter( $raw ) );
		wp_delete_post( $other_id, true );
		$GLOBALS['post'] = $alpha;
		$check( 'compat [link_from_postid] filter (old id → permalink, scheme replaced)', $compat && 'x <a href="' . esc_url( get_permalink( $beta ) ) . '">b</a>' === $compat->filter( 'x <a href="https://[link_from_postid id= 102 withHttp=true]">b</a>' ) );
		$check( 'compat [link_from_postid] unknown id → #', $compat && '#' === $compat->url( 999999 ) );
		$check( 'old post id → imported doc (?p= redirects)', $beta->ID === Flexium\Docs\Import\Importer::post_for_old_id( 102 ) && 0 === Flexium\Docs\Import\Importer::post_for_old_id( 999999 ) );

		// Re-import: idempotent.
		$again = $run_all( $source->xml, $options );
		$check( 're-import: everything unchanged, nothing created', 3 === ( $again['docs_unchanged'] ?? 0 ) && 0 === ( $again['docs_created'] ?? 0 ) && 0 === ( $again[ Taxonomies::CATEGORY . '_created' ] ?? 0 ), $json( $again ) );
		// 1.8.3: the docs index date is not part of the change detection: once
		// with, once without the index (or with new dates) changes nothing.
		$dates_before = wp_list_pluck(
			get_posts(
				array(
					'post_type'   => PostTypes::POST_TYPE,
					'numberposts' => -1,
					'post_status' => 'any',
					'orderby'     => 'ID',
				)
			),
			'post_modified_gmt',
			'ID'
		);
		$no_index     = $run_all( $source->xml, array_merge( $options, array( 'modified' => array() ) ) );
		$new_dates    = $run_all( $source->xml, array_merge( $options, array( 'modified' => array_map( static fn(): string => '2030-01-01 00:00:00', $options['modified'] ) ) ) );
		$dates_after  = wp_list_pluck(
			get_posts(
				array(
					'post_type'   => PostTypes::POST_TYPE,
					'numberposts' => -1,
					'post_status' => 'any',
					'orderby'     => 'ID',
				)
			),
			'post_modified_gmt',
			'ID'
		);
		$check( 're-import without the docs index or with new dates: nothing updated, dates kept', 3 === ( $no_index['docs_unchanged'] ?? 0 ) && 3 === ( $new_dates['docs_unchanged'] ?? 0 ) && $dates_before === $dates_after, $json( array( $no_index, $new_dates ) ) );
		// A hash stored before 1.8.3 (it included the index date) still counts as unchanged.
		$old_hash = md5( (string) wp_json_encode( array( 'x' ) ) );
		update_post_meta( $alpha->ID, Flexium\Docs\Import\Importer::HASH_META, $old_hash );
		$legacy = $run_all( $source->xml, $options );
		$check( 'a changed hash really means an update (control)', 1 === ( $legacy['docs_updated'] ?? 0 ) + ( $legacy['docs_conflict'] ?? 0 ), $json( $legacy ) );
		$meta->set_category_icon_id( $cat_b->term_id, $kbimg_id );
		$run_all( $source->xml, $options );
		$check( 're-import keeps an icon set here since', $kbimg_id === $meta->category_icon_id( $cat_b->term_id ) );
		$meta->set_category_icon_id( $cat_b->term_id, $icon_id );
		$check(
			're-import keeps one doc per slug',
			1 === count(
				get_posts(
					array(
						'post_type'   => PostTypes::POST_TYPE,
						'name'        => 'alpha',
						'post_status' => 'any',
						'fields'      => 'ids',
					)
				)
			)
		);

		// Changed source + local edit → conflict; force overwrites.
		wp_update_post(
			array(
				'ID'         => $alpha->ID,
				'post_title' => 'Alpha (edited here)',
			)
		);
		$changed = get_temp_dir() . 'fx-smoke-export-changed.xml';
		file_put_contents( $changed, str_replace( array( '<title><![CDATA[Alpha]]>', '<title><![CDATA[Beta]]>' ), array( '<title><![CDATA[Alpha 2]]>', '<title><![CDATA[Beta 2]]>' ), (string) file_get_contents( $source->xml ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$plan2 = $importer->plan( new Flexium\Docs\Import\WxrReader( $changed ), $options );
		$check( 'changed export: 1 update, 1 conflict (edited here), 1 unchanged', 1 === $plan2['docs']['update'] && 1 === $plan2['docs']['conflict'] && 1 === $plan2['docs']['unchanged'], $json( $plan2['docs'] ) );
		$run_all( $changed, $options );
		$check( 'conflict keeps the local edit, update applied', 'Alpha (edited here)' === get_the_title( $alpha->ID ) && 'Beta 2' === get_the_title( $beta->ID ) );
		$run_all( $changed, array_merge( $options, array( 'force' => true ) ) );
		$check( 'force overwrites the local edit', 'Alpha 2' === get_the_title( $alpha->ID ) );
		wp_delete_file( $changed );

		// Merge (default): the structure built here stays, new content is added.
		$check( 'merge is the default mode', 'merge' === $importer->plan( $reader, $options )['mode'] );
		wp_update_term( $cat_b->term_id, Taxonomies::CATEGORY, array( 'name' => 'Ármány (itt)' ) );
		$meta->set_term_order( $cat_b->term_id, 7 );
		$meta->set_category_docs_order( $cat_b->term_id, array( $beta->ID, $gamma->ID ) );
		$meta->set_doc_url_category_id( $beta->ID, $cat_b->term_id );
		wp_set_object_terms( $gamma->ID, array( $cat_b->term_id, $par->term_id ), Taxonomies::CATEGORY );
		$grown = get_temp_dir() . 'fx-smoke-export-grown.xml';
		$xml   = (string) file_get_contents( $source->xml ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$xml   = str_replace( '<![CDATA[103,102]]>', '<![CDATA[103,104,102]]>', $xml );
		$xml   = str_replace( '<p>Gamma text.</p>', '<p>Gamma text v2.</p>', $xml );
		$xml   = str_replace( '<wp:term><wp:term_id>31</wp:term_id>', '<wp:term><wp:term_id>24</wp:term_id><wp:term_taxonomy><![CDATA[doc_category]]></wp:term_taxonomy><wp:term_slug><![CDATA[cat-new]]></wp:term_slug><wp:term_parent><![CDATA[]]></wp:term_parent><wp:term_name><![CDATA[Új]]></wp:term_name><wp:termmeta><wp:meta_key><![CDATA[doc_category_order]]></wp:meta_key><wp:meta_value><![CDATA[0]]></wp:meta_value></wp:termmeta><wp:termmeta><wp:meta_key><![CDATA[doc_category_knowledge_base]]></wp:meta_key><wp:meta_value><![CDATA[a:1:{i:0;s:4:"kb-b";}]]></wp:meta_value></wp:termmeta></wp:term>' . "\n" . '<wp:term><wp:term_id>31</wp:term_id>', $xml );
		$item  = static fn( int $id, string $slug, string $category, string $kb ): string => '<item><title><![CDATA[' . ucfirst( $slug ) . ']]></title><dc:creator><![CDATA[nobody-here]]></dc:creator><content:encoded><![CDATA[<p>' . $slug . ' text.</p>]]></content:encoded><excerpt:encoded><![CDATA[]]></excerpt:encoded><wp:post_id>' . $id . '</wp:post_id><wp:post_date><![CDATA[2025-04-01 10:00:00]]></wp:post_date><wp:post_date_gmt><![CDATA[2025-04-01 10:00:00]]></wp:post_date_gmt><wp:comment_status><![CDATA[closed]]></wp:comment_status><wp:post_name><![CDATA[' . $slug . ']]></wp:post_name><wp:status><![CDATA[publish]]></wp:status><wp:post_parent>0</wp:post_parent><wp:menu_order>0</wp:menu_order><wp:post_type><![CDATA[docs]]></wp:post_type><wp:post_password><![CDATA[]]></wp:post_password><category domain="doc_category" nicename="' . $category . '"><![CDATA[' . $category . ']]></category><category domain="knowledge_base" nicename="' . $kb . '"><![CDATA[' . $kb . ']]></category></item>' . "\n";
		$xml   = str_replace( '<item><title><![CDATA[FAQ item]]>', $item( 104, 'delta', 'cat-b', 'kb-b' ) . $item( 105, 'epsilon', 'cat-new', 'kb-b' ) . '<item><title><![CDATA[FAQ item]]>', $xml );
		file_put_contents( $grown, $xml ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$plan3 = $importer->plan( new Flexium\Docs\Import\WxrReader( $grown ), $options );
		$check( 'merge dry run: 2 new docs, 1 new category, existing terms kept, new top-level category warned', 2 === $plan3['docs']['create'] && 1 === ( $plan3['terms'][ Taxonomies::CATEGORY ]['create'] ?? 0 ) && 3 === ( $plan3['terms'][ Taxonomies::CATEGORY ]['keep'] ?? 0 ) && 0 === ( $plan3['terms'][ Taxonomies::CATEGORY ]['update'] ?? 0 ) && 1 === $plan3['new_roots'] && (bool) preg_grep( '/Landing page|Főoldal/u', (array) $plan3['warnings'] ), $json( $plan3 ) );
		$merged  = $run_all( $grown, $options );
		$delta   = get_page_by_path( 'delta', OBJECT, PostTypes::POST_TYPE );
		$epsilon = get_page_by_path( 'epsilon', OBJECT, PostTypes::POST_TYPE );
		$cat_new = get_term_by( 'slug', 'cat-new', Taxonomies::CATEGORY );
		$cat_b   = get_term( $cat_b->term_id, Taxonomies::CATEGORY );
		$check( 'merge: new docs and category created, counted', $delta && $epsilon && $cat_new && 2 === ( $merged['docs_created'] ?? 0 ) && 1 === ( $merged[ Taxonomies::CATEGORY . '_created' ] ?? 0 ) && 3 === ( $merged[ Taxonomies::CATEGORY . '_kept' ] ?? 0 ) && 1 === ( $merged['new_roots'] ?? 0 ), $json( $merged ) );
		if ( $delta && $epsilon && $cat_new ) {
			$check( 'merge keeps the name and order of an existing category', 'Ármány (itt)' === $cat_b->name && 7 === $meta->term_order( $cat_b ) );
			$check( 'merge: new category gets its KB and goes after its siblings', $kb_b->term_id === ( $meta->category_kb( $cat_new->term_id )->term_id ?? 0 ) && $meta->term_order( $cat_new ) > 7 && has_term( $cat_new->term_id, Taxonomies::CATEGORY, $epsilon ), (string) $meta->term_order( $cat_new ) );
			$check( 'merge keeps the doc order built here, the new doc follows its source neighbour', array( $beta->ID, $gamma->ID, $delta->ID ) === array_map( 'intval', $meta->category_docs_order( $cat_b->term_id ) ), $json( $meta->category_docs_order( $cat_b->term_id ) ) );
			$check( 'merge keeps the categories and URL category of existing docs', has_term( $par->term_id, Taxonomies::CATEGORY, $gamma->ID ) && $cat_b->term_id === $meta->doc_url_category_id( $beta->ID ) && $cat_b->term_id === $meta->doc_url_category_id( $delta->ID ) );
			$check( 'merge updates the text of a doc changed at the source', false !== strpos( (string) get_post_field( 'post_content', $gamma->ID ), 'Gamma text v2.' ) );
			$check( 'insert_after_neighbours: after the source predecessor, else first', array( 9, 1, 2, 5, 3 ) === Flexium\Docs\Import\Importer::insert_after_neighbours( array( 1, 2, 3 ), array( 9, 1, 2, 5, 3 ), array( 9, 5 ) ) );
			// Sync: the export sets the structure again.
			$run_all( $grown, array_merge( $options, array( 'mode' => 'sync' ) ) );
			$check( 'sync mode restores the source structure', 'Ármány' === get_term( $cat_b->term_id, Taxonomies::CATEGORY )->name && ! has_term( $par->term_id, Taxonomies::CATEGORY, $gamma->ID ) && array( $gamma->ID, $delta->ID, $beta->ID ) === array_map( 'intval', $meta->category_docs_order( $cat_b->term_id ) ), $json( $meta->category_docs_order( $cat_b->term_id ) ) );
		}
		wp_delete_file( $grown );

		// media=local: source uploads address → this site when the file exists.
		$uploads = wp_get_upload_dir();
		wp_mkdir_p( $uploads['basedir'] . '/2026/01' );
		file_put_contents( $uploads['basedir'] . '/2026/01/fx-fixture-pic.png', 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$media = array();
		// A link already rewritten to the test base must stay as it is on a
		// repeated import (it used to become /dokumentacio/-teszt/…).
		$again = $importer->rewrite_links( '<a href="https://bd-fixture.example/dokumentacio-teszt/kezikonyv/x/y/">a</a> <a href="https://bd-fixture.example/dokumentacio">b</a>', array(), array(), array(), 'bd-fixture.example' );
		$check( 'import: links to the test base are not rewritten again, the bare base still is', str_contains( $again, 'https://bd-fixture.example/dokumentacio-teszt/kezikonyv/x/y/' ) && ! str_contains( $again, '/-teszt/' ) && ! str_contains( $again, 'href="https://bd-fixture.example/dokumentacio"' ), $again );
		$html = Flexium\Docs\Import\Importer::rewrite_uploads( '<img src="https://bd-fixture.example/wp-content/uploads/2026/01/fx-fixture-pic.png"><img src="https://bd-fixture.example/wp-content/uploads/2026/01/missing.png">', $host, $media );
		$check( 'media=local rewrites existing files, keeps missing ones', 1 === ( $media['media_local'] ?? 0 ) && 1 === ( $media['media_missing'] ?? 0 ) && false !== strpos( $html, $uploads['baseurl'] . '/2026/01/fx-fixture-pic.png' ) && false !== strpos( $html, 'bd-fixture.example/wp-content/uploads/2026/01/missing.png' ) );
		wp_delete_file( $uploads['basedir'] . '/2026/01/fx-fixture-pic.png' );

		// REST import step: administrators only, needs an uploaded job.
		wp_set_current_user( 0 );
		$anon_req = new WP_REST_Request( 'POST', '/flexium-docs/v1/import/step' );
		$anon_req->set_param( 'cursor', 'terms' );
		$anon = rest_do_request( $anon_req );
		$check( 'REST import step refuses visitors', in_array( $anon->get_status(), array( 401, 403 ), true ), (string) $anon->get_status() );
		$admin_id = (int) ( get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		)[0] ?? 0 );
		wp_set_current_user( $admin_id );
		$req = new WP_REST_Request( 'POST', '/flexium-docs/v1/import/step' );
		$req->set_param( 'cursor', 'terms' );
		$check( 'REST import step without upload → 404', 404 === rest_do_request( $req )->get_status() );
		$req->set_param( 'cursor', '../etc' );
		$check( 'REST import step rejects invalid cursor', 400 === rest_do_request( $req )->get_status() );
		wp_set_current_user( 0 );

		// Clean up: everything this import created.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test cleanup.
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_fx_docs_import_id' AND meta_value LIKE %s", $host . ':%' ) ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
		foreach ( array( Taxonomies::TAG, Taxonomies::CATEGORY, Taxonomies::KB ) as $taxonomy ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test cleanup.
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->termmeta} WHERE meta_key = '_fx_docs_import_id' AND meta_value LIKE %s", $host . ':%' ) ) as $id ) {
				wp_delete_term( (int) $id, $taxonomy );
			}
		}
		delete_option( 'fx_docs_import_last' );
		wp_delete_attachment( $icon_id, true );
		wp_delete_attachment( $kbimg_id, true );
		wp_delete_file( $fixture );
		fx_docs()->tree()->flush();
		$check( 'fixture import cleaned up', null === get_page_by_path( 'alpha', OBJECT, PostTypes::POST_TYPE ) && null === term_exists( 'kb-a', Taxonomies::KB ) && null === term_exists( 'cat-b', Taxonomies::CATEGORY ) );
		break;

	case 'import_guard':
		// With the demo content on the site the import refuses to run.
		$reader = new Flexium\Docs\Import\WxrReader( __DIR__ . '/fixtures/betterdocs-export.xml' );
		$check( 'import refuses while demo content is present', is_wp_error( fx_docs()->importer()->run( $reader, array(), 'terms' ) ) );
		$plan = fx_docs()->importer()->plan( $reader );
		$check( 'dry run warns about the demo content', (bool) preg_grep( '/demo/i', (array) $plan['warnings'] ) );
		break;

	case 'performance':
		// Lists of docs: permalinks of a whole KB after View::prime() cost no queries (Phase 12).
		global $wpdb;
		wp_cache_flush();
		$kb                                     = get_term_by( 'slug', 'kezikonyv', Taxonomies::KB );
		$GLOBALS['wp_query']->queried_object    = $kb;
		$GLOBALS['wp_query']->queried_object_id = $kb ? $kb->term_id : 0;
		$GLOBALS['wp_query']->is_tax            = true;
		$view                                   = fx_docs_view();
		$ref                                    = new ReflectionProperty( $view, 'primed_kb' );
		$ref->setValue( $view, false );
		$ids = array();
		foreach ( fx_docs()->tree()->kb_tree( $kb ) as $node ) {
			$ids = array_merge( $ids, $view->subtree_doc_ids( $node ) );
		}
		$view->prime( array() );
		// Docs in several categories without a frozen URL category ask the
		// database for the name order (old-site rule): one query each.
		$allowed = 0;
		foreach ( $ids as $id ) {
			$cats     = get_the_terms( $id, Taxonomies::CATEGORY );
			$allowed += is_array( $cats ) && count( $cats ) > 1 && 0 === fx_docs()->meta()->doc_url_category_id( $id ) ? 1 : 0;
		}
		$before = $wpdb->num_queries;
		foreach ( $ids as $id ) {
			get_permalink( $id );
			get_the_title( $id );
		}
		foreach ( fx_docs()->tree()->kb_tree( $kb ) as $node ) {
			get_term_link( (int) $node['id'], Taxonomies::CATEGORY );
		}
		$check( 'KB docs and categories: links cost no queries after prime() (' . count( $ids ) . ' docs)', count( $ids ) > 5 && $wpdb->num_queries - $before <= $allowed, ( $wpdb->num_queries - $before ) . ' queries, ' . $allowed . ' allowed' );
		// Base switch (parallel mode off): links in our docs follow, nothing else changes.
		$link   = home_url( '/dokumentacio-teszt/kezikonyv/panel/nyomtatas/' );
		$ours   = wp_insert_post(
			array(
				'post_type'    => PostTypes::POST_TYPE,
				'post_status'  => 'draft',
				'post_title'   => 'FX smoke base switch',
				'post_content' => '<a href="' . $link . '">a</a> <a href="/dokumentacio-teszt/kezikonyv/">b</a>',
			)
		);
		$theirs = wp_insert_post(
			array(
				'post_type'    => 'post',
				'post_status'  => 'draft',
				'post_title'   => 'FX smoke base switch (post)',
				'post_content' => '<a href="' . $link . '">a</a>',
			)
		);
		$count  = Flexium\Docs\Routing\Router::rewrite_content_links( 'dokumentacio-teszt', 'dokumentacio' );
		$check( 'base switch rewrites links in our docs only', 1 <= $count && '<a href="' . home_url( '/dokumentacio/kezikonyv/panel/nyomtatas/' ) . '">a</a> <a href="/dokumentacio/kezikonyv/">b</a>' === get_post_field( 'post_content', $ours ) && str_contains( get_post_field( 'post_content', $theirs ), '/dokumentacio-teszt/' ) );
		wp_delete_post( $ours, true );
		wp_delete_post( $theirs, true );
		break;

	case 'landing':
		// Phase 14: landing page editor (REST): tabs, categories, header image.
		$kb     = get_term_by( 'slug', 'kezikonyv', Taxonomies::KB );
		$other  = get_term_by( 'slug', 'tudasbazis', Taxonomies::KB );
		$before = fx_docs()->kb_settings()->get( $kb );
		$roots  = array_map( 'intval', wp_list_pluck( fx_docs()->tree()->kb_tree( $kb ), 'id' ) );
		$alien  = (int) ( wp_list_pluck( fx_docs()->tree()->kb_tree( $other ), 'id' )[0] ?? 0 );
		$users  = array();
		foreach ( array( 'editor', 'author' ) as $role ) {
			$users[ $role ] = wp_insert_user(
				array(
					'user_login' => 'fx_smoke_landing_' . $role,
					'user_pass'  => wp_generate_password(),
					'role'       => $role,
				)
			);
		}
		$call   = static function ( string $route, array $body, int $user ) {
			wp_set_current_user( $user );
			$request = new WP_REST_Request( 'POST', '/flexium-docs/v1/landing/' . $route );
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
			return rest_do_request( $request );
		};
		$groups = array(
			array(
				'label'    => 'Első fül',
				'icon'     => 'blocks',
				'term_ids' => array( $roots[1] ?? 0, $alien, 999999 ),
			),
			array(
				'label'    => '',
				'icon'     => '',
				'term_ids' => array( $roots[0] ?? 0 ),
			),
			array(
				'label'    => '<b>Második</b>',
				'icon'     => 'nincs-ilyen',
				'term_ids' => array( $roots[0] ?? 0 ),
			),
		);
		$check( 'landing save refused for visitors and authors', in_array( $call( (string) $kb->term_id, array( 'groups' => $groups ), 0 )->get_status(), array( 401, 403 ), true ) && 403 === $call( (string) $kb->term_id, array( 'groups' => $groups ), $users['author'] )->get_status() );
		$r     = $call( (string) $kb->term_id, array( 'groups' => $groups ), $users['editor'] );
		$saved = fx_docs()->kb_settings()->get( $kb )['landing_groups'];
		$check(
			'editor saves tabs: other KB / unknown ids dropped, unnamed tab dropped, tags stripped, unknown icon cleared',
			200 === $r->get_status() && 2 === count( $saved ) && array( $roots[1] ) === array_map( 'intval', $saved[0]['term_ids'] ) && 'Második' === $saved[1]['label'] && '' === $saved[1]['icon'] && array( $roots[0] ) === array_map( 'intval', $saved[1]['term_ids'] ),
			$json( $saved )
		);
		$check( 'home page follows the saved tabs', array( 'Első fül', 'Második' ) === array_slice( wp_list_pluck( fx_docs_view()->groups( $kb ), 'label' ), 0, 2 ) );
		$check(
			'header image: only attachments',
			200 === $call(
				(string) $kb->term_id,
				array(
					'groups'        => $groups,
					'hero_image_id' => $roots[0],
				),
				$users['editor']
			)->get_status() && 0 === (int) fx_docs()->kb_settings()->get( $kb )['hero_image_id']
		);
		$check( 'unknown knowledge base → 404', 404 === $call( '999999', array( 'groups' => array() ), $users['editor'] )->get_status() );

		// 1.4.0: design of the home page (layout).
		$r_hub = $call(
			(string) $kb->term_id,
			array(
				'groups' => $groups,
				'layout' => 'hub',
			),
			$users['editor']
		);
		$check( 'editor switches the KB home design to hub', 200 === $r_hub->get_status() && 'hub' === fx_docs()->kb_settings()->get( $kb )['layout'] && 'hub' === ( $r_hub->get_data()['layout'] ?? '' ) );
		$check(
			'unknown design refused',
			400 === $call(
				(string) $kb->term_id,
				array(
					'groups' => $groups,
					'layout' => 'magazine',
				),
				$users['editor']
			)->get_status()
		);
		$check(
			'layout sanitizing: unknown → manual, popular limit 0-30',
			array(
				'layout'        => 'manual',
				'popular_limit' => 30,
			) === fx_docs()->kb_settings()->sanitize(
				array(
					'layout'        => 'x',
					'popular_limit' => 99,
				)
			)
		);
		fx_docs()->kb_settings()->update( $kb, array( 'layout' => 'manual' ) );

		// New category straight from the editor.
		$created = $call( $kb->term_id . '/category', array( 'name' => 'FX smoke új kategória' ), $users['editor'] );
		$new_id  = (int) ( $created->get_data()['id'] ?? 0 );
		$check( 'editor creates a top-level category in the KB', 201 === $created->get_status() && $new_id > 0 && $kb->term_id === ( fx_docs()->meta()->category_kb( $new_id )->term_id ?? 0 ) && in_array( $new_id, array_map( 'intval', wp_list_pluck( fx_docs()->tree()->kb_tree( $kb ), 'id' ) ), true ), $json( $created->get_data() ) );
		$check( 'category creation refused for authors, empty name rejected', 403 === $call( $kb->term_id . '/category', array( 'name' => 'x' ), $users['author'] )->get_status() && 400 === $call( $kb->term_id . '/category', array( 'name' => '   ' ), $users['editor'] )->get_status() );
		$home_groups = fx_docs_view()->groups( $kb );
		$last_group  = end( $home_groups );
		$check( 'new category without tab is listed under "Categories" on the home page', in_array( $new_id, array_map( 'intval', wp_list_pluck( $last_group['nodes'], 'id' ) ), true ) );

		// Restore.
		wp_set_current_user( 0 );
		wp_delete_term( $new_id, Taxonomies::CATEGORY );
		fx_docs()->kb_settings()->update(
			$kb,
			array(
				'landing_groups' => $before['landing_groups'],
				'hero_image_id'  => $before['hero_image_id'],
			)
		);
		fx_docs()->tree()->flush();
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $users as $user_id ) {
			wp_delete_user( (int) $user_id );
		}
		$check( 'landing settings restored', $before['landing_groups'] === fx_docs()->kb_settings()->get( $kb )['landing_groups'] );
		break;

	case 'health':
		// D3: link and content health check.
		$checker = fx_docs()->health_checker();
		$target  = get_page_by_path( 'beszamolok-nyomtatasa', OBJECT, PostTypes::POST_TYPE );
		$uploads = wp_get_upload_dir();
		$content = '<h1>Saját H1</h1><p>' . str_repeat( 'szó ', 10 ) . '</p>'
			. '<p><a href="' . home_url( '/dokumentacio/kezikonyv/nincs-ilyen-oldal/' ) . '">rossz</a> '
			. '<a href="/dokumentacio/beszamolok-nyomtatasa/#reszlet">régi cím</a> '
			. '<a href="' . esc_url( (string) get_permalink( $target ) ) . '">jó</a> <a href="https://example.org/x">külső</a> <a href="#horgony">horgony</a></p>'
			. '<h2>Rész</h2><h4>Ugrás</h4><h3> </h3>'
			. '<img src="' . $uploads['baseurl'] . '/2001/01/nincs-ilyen-kep.png" alt="">'
			. '<img src="https://cdn.example.org/kep.png" alt="Kép">'
			. '[betterdocs_category_grid]';
		$doc_id  = wp_insert_post(
			array(
				'post_type'    => PostTypes::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'FX smoke health',
				'post_content' => $content,
			)
		);
		$stored  = (array) get_post_meta( $doc_id, Flexium\Docs\Health\Checker::META, true );
		$codes   = array_count_values( array_column( $stored, 'code' ) );
		$check( 'health: saving a doc checks it', array() !== $stored && (int) get_post_meta( $doc_id, Flexium\Docs\Health\Checker::TIME_META, true ) > 0 );
		$check( 'health: broken and redirecting docs links found, good / external / anchor links not', 1 === ( $codes['link_broken'] ?? 0 ) && 1 === ( $codes['link_redirect'] ?? 0 ) && ! isset( $codes['link_unpublished'] ), $json( $codes ) );
		$check( 'health: missing upload, external image, missing alt', 1 === ( $codes['image_missing'] ?? 0 ) && 1 === ( $codes['image_external'] ?? 0 ) && 1 === ( $codes['image_alt'] ?? 0 ), $json( $codes ) );
		$check( 'health: shortcode, H1, skipped and empty heading', 1 === ( $codes['shortcode_left'] ?? 0 ) && 1 === ( $codes['heading_h1'] ?? 0 ) && 1 === ( $codes['heading_skip'] ?? 0 ) && 1 === ( $codes['heading_empty'] ?? 0 ), $json( $codes ) );
		$check( 'health: no category, no description, short doc', isset( $codes['no_category'], $codes['no_description'], $codes['short_doc'] ), $json( $codes ) );
		$modified = get_post_field( 'post_modified_gmt', $doc_id );
		$fixed    = $checker->fix( get_post( $doc_id ) );
		$after    = (string) get_post_field( 'post_content', $doc_id );
		$check( 'health: fix rewrites the redirecting link (fragment kept), date unchanged', 1 === $fixed && str_contains( $after, (string) get_permalink( $target ) . '#reszlet' ) && ! str_contains( $after, '/dokumentacio/beszamolok-nyomtatasa/' ) && $modified === get_post_field( 'post_modified_gmt', $doc_id ), $after );
		$check( 'health: fix fires fx_docs_doc_fixed (page cache purge of the doc)', 1 === did_action( 'fx_docs_doc_fixed' ) && false !== has_action( 'fx_docs_doc_fixed' ) );
		$findings = (array) get_post_meta( $doc_id, Flexium\Docs\Health\Checker::META, true );
		$broken   = array_values( array_filter( $findings, static fn( $f ) => 'link_broken' === $f['code'] ) );
		update_post_meta( $doc_id, Flexium\Docs\Health\Checker::IGNORED, array( Flexium\Docs\Health\Checker::key( $broken[0] ) ) );
		$check( 'health: ignored findings hidden', count( Flexium\Docs\Health\Checker::visible( $findings, $doc_id ) ) === count( $findings ) - 1 && ! isset( array_count_values( array_column( Flexium\Docs\Health\Checker::visible( $findings, $doc_id ), 'code' ) )['link_broken'] ) );
		$totals = $checker->run_all();
		$check( 'health: full run counts every doc and stores the time', $totals['docs'] >= 12 && $totals['error'] >= 1 && ! empty( get_option( Flexium\Docs\Health\Checker::LAST )['time'] ), $json( $totals ) );
		$dupe = wp_insert_post(
			array(
				'post_type'   => PostTypes::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => get_the_title( $target ),
			)
		);
		wp_set_object_terms( $dupe, wp_get_object_terms( $target->ID, Taxonomies::KB, array( 'fields' => 'ids' ) ), Taxonomies::KB );
		$checker2 = new Flexium\Docs\Health\Checker( fx_docs()->router(), fx_docs()->relations(), fx_docs()->meta() );
		$check( 'health: duplicate title in the same KB', in_array( 'title_duplicate', array_column( $checker2->check( get_post( $dupe ) ), 'code' ), true ) );
		wp_delete_post( $dupe, true );
		wp_delete_post( $doc_id, true );
		$check( 'health: category findings (empty / without icon) listed', is_array( $checker->categories() ) );
		// A doc that was never checked has no stored findings: the page, the docs list column and the dashboard widget must not fail.
		$unchecked = (int) get_posts(
			array(
				'post_type'   => PostTypes::POST_TYPE,
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		)[0];
		$kept_meta = get_post_meta( $unchecked, Flexium\Docs\Health\Checker::META, true );
		delete_post_meta( $unchecked, Flexium\Docs\Health\Checker::META );
		update_post_meta( $unchecked, Flexium\Docs\Health\Checker::IGNORED, '' );
		wp_set_current_user(
			(int) ( get_users(
				array(
					'role'   => 'administrator',
					'number' => 1,
					'fields' => 'ID',
				)
			)[0] ?? 1 )
		);
		require_once ABSPATH . 'wp-admin/includes/template.php';
		$page = new Flexium\Docs\Admin\HealthPage( fx_docs()->health_checker() );
		ob_start();
		try {
			$page->rows();
			$page->column_value( 'fx_docs_health', $unchecked );
			$page->render_widget();
			$page->render();
			$survived = true;
		} catch ( Throwable $e ) {
			$survived = $e->getMessage();
		}
		$out = (string) ob_get_clean();
		$check( 'health: never-checked doc does not break the page, the docs list and the dashboard', true === $survived && array() === Flexium\Docs\Health\Checker::stored( $unchecked ) && str_contains( $out, 'fx-docs-health-cards' ), is_string( $survived ) ? $survived : '' );
		delete_post_meta( $unchecked, Flexium\Docs\Health\Checker::IGNORED );
		if ( is_array( $kept_meta ) ) {
			update_post_meta( $unchecked, Flexium\Docs\Health\Checker::META, $kept_meta );
		}
		wp_set_current_user( 0 );
		wp_clear_scheduled_hook( Flexium\Docs\Health\Monitor::CRON_HOOK );
		fx_docs()->service( 'health' )->schedule();
		$check( 'health: daily event scheduled from the admin', false !== wp_next_scheduled( Flexium\Docs\Health\Monitor::CRON_HOOK ) );
		wp_clear_scheduled_hook( Flexium\Docs\Health\Monitor::CRON_HOOK );
		break;

	case 'pdf':
		// D5: own PDF export.
		add_filter( 'fx_docs_pdf_remote_images', '__return_false' );
		$exporter = fx_docs()->service( 'pdf' );
		$doc      = get_page_by_path( 'altalanos-szuresi-feltetelek', OBJECT, PostTypes::POST_TYPE );
		$check( 'pdf: library and fonts bundled', Flexium\Docs\Pdf\Exporter::available() && is_readable( FX_DOCS_DIR . 'assets/fonts/pdf/Inter-Regular.ttf' ) );
		$exporter->purge( $doc->ID );
		$file = $exporter->file( $doc );
		$head = is_string( $file ) ? (string) file_get_contents( $file, false, null, 0, 8 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$check( 'pdf: a published doc is exported and stored', null !== $file && str_starts_with( $head, '%PDF' ) && filesize( $file ) > 20000 && str_contains( (string) $file, '/fx-docs-pdf/' . $doc->ID . '-' ), (string) $file );
		$check( 'pdf: second request served from the cache', $file === $exporter->file( $doc ) );
		$probe    = wp_insert_post(
			array(
				'post_type'    => PostTypes::POST_TYPE,
				'post_status'  => 'draft',
				'post_title'   => 'FX smoke pdf',
				'post_content' => '<p><strong>Cikk-kód:</strong> az azonosító</p><p><strong>Név</strong>: a teljes név</p><figure class="wp-block-embed is-provider-youtube wp-block-embed-youtube"><div class="wp-block-embed__wrapper"><iframe title="Bemutató videó" src="https://www.youtube.com/embed/sgGg9yIsOJ4?feature=oembed"></iframe></div></figure><h2>Első rész</h2><p>x</p><h3>Alrész</h3><div class="wp-block-spacer" style="height:40px"></div><script>alert(1)</script><a class="batterdocs-anchor" href="#a">#</a>',
			)
		);
		$prepared = $exporter->content( get_post( $probe ) );
		$html     = $prepared['html'];
		$check( 'pdf: "Name: text" paragraphs become a field table', str_contains( $html, '<table class="fields">' ) && str_contains( $html, '<td class="f-l">Cikk-kód</td>' ) && str_contains( $html, '<td class="f-l">Név</td>' ), $html );
		$check( 'pdf: YouTube embed becomes a card with link and QR code', str_contains( $html, 'class="video"' ) && str_contains( $html, 'https://www.youtube.com/watch?v=sgGg9yIsOJ4' ) && str_contains( $html, 'type="QR"' ) && str_contains( $html, 'Bemutató videó' ) && ! str_contains( $html, '<iframe' ), $html );
		$check( 'pdf: scripts, spacers and heading anchors removed; sections and bookmarks', ! str_contains( $html, '<script' ) && ! str_contains( $html, 'wp-block-spacer' ) && ! str_contains( $html, 'batterdocs-anchor' ) && array( 'Első rész' ) === $prepared['sections'] && 2 === substr_count( $html, '<bookmark' ), $json( $prepared['sections'] ) );
		$draft = $exporter->file( get_post( $probe ) );
		$check( 'pdf: an unpublished doc is built on the fly (not cached under a stable name)', null !== $draft && str_contains( (string) $draft, '-preview-' ) );
		if ( null !== $draft ) {
			wp_delete_file( $draft );
		}
		wp_delete_post( $probe, true );
		$check(
			'pdf: saving the doc removes its stored PDF',
			( static function () use ( $doc, $file ): bool {
				wp_update_post( array( 'ID' => $doc->ID ) );
				return ! file_exists( (string) $file );
			} )()
		);
		$check( 'pdf: video URLs recognised (YouTube watch / short / embed, Vimeo)', 'https://www.youtube.com/watch?v=abcdefghijk' === ( Flexium\Docs\Pdf\Exporter::video( 'https://youtu.be/abcdefghijk' )['url'] ?? '' ) && 'Vimeo' === ( Flexium\Docs\Pdf\Exporter::video( 'https://player.vimeo.com/video/123' )['service'] ?? '' ) && null === Flexium\Docs\Pdf\Exporter::video( 'https://example.org/v' ) );
		remove_all_filters( 'fx_docs_pdf_remote_images' );
		break;

	case 'icons':
		// D4: icon sets (own Flexium icons, Lucide of flexium.hu, Tabler) for categories and tabs.
		$lib = Flexium\Docs\Front\IconLibrary::class;
		$check( 'icons: library icon known, unknown and malformed refused', $lib::exists( 'lucide:truck' ) && str_contains( $lib::inner( 'lucide:truck' ), '<circle' ) && ! $lib::exists( 'lucide:nincs-ilyen' ) && ! $lib::exists( 'truck' ) && '' === $lib::inner( 'lucide:../x' ) );
		$check( 'icons: sanitize keeps library and template icons, drops the rest', 'lucide:truck' === $lib::sanitize( ' LUCIDE:Truck ' ) && 'folder' === $lib::sanitize( 'folder' ) && '' === $lib::sanitize( 'lucide:nincs-ilyen' ) && '' === $lib::sanitize( '<script>' ) && '' === $lib::sanitize( array( 'x' ) ) );
		$svg  = Flexium\Docs\Front\Icons::svg( 'lucide:warehouse', 20 );
		$kept = wp_kses( $svg, Flexium\Docs\Front\Icons::allowed_html() );
		$check( 'icons: library SVG (stroke 2, 24 grid) survives kses', str_contains( $svg, 'stroke-width="2"' ) && str_contains( $svg, 'width="20"' ) && str_replace( ' />', '/>', strtolower( $kept ) ) === strtolower( $svg ), $kept );
		$pick   = json_decode( (string) file_get_contents( FX_DOCS_DIR . 'assets/icons/icons.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$values = array_column( (array) ( $pick['icons'] ?? array() ), 0 );
		$check( 'icons: picker data with every icon, the site icons first-class and known', count( $values ) > 5000 && 143 === count( (array) $pick['site'] ) && array() === array_diff( (array) $pick['site'], $values ) && array_reduce( (array) $pick['site'], static fn( bool $ok, string $v ): bool => $ok && $lib::exists( $v ), true ) );
		$rows = array_column( (array) $pick['icons'], null, 0 );
		$check( 'icons: Hungarian keywords and vocabulary in the picker data', str_contains( (string) ( $rows['lucide:warehouse'][2] ?? '' ), 'raktár' ) && str_contains( (string) ( $rows['flexium:file-forint'][2] ?? '' ), 'számla' ) && str_contains( (string) ( $pick['vocab']['invoice'] ?? '' ), 'számla' ) && str_contains( (string) ( $pick['vocab']['forklift'] ?? '' ), 'targonca' ) );
		$by_set = array();
		foreach ( $values as $value ) {
			$by_set[ strstr( $value, ':', true ) ][] = substr( (string) strstr( $value, ':' ), 1 );
		}
		$check( 'icons: three sets; Tabler without brands, "-off" variants and Lucide duplicates', array( 'flexium', 'lucide', 'tabler' ) === array_keys( $by_set ) && count( $by_set['flexium'] ) >= 60 && count( $by_set['tabler'] ) > 3000 && array() === array_intersect( $by_set['tabler'], $by_set['lucide'] ) && array() === preg_grep( '/^brand-|-off$/', $by_set['tabler'] ) && (int) ( $pick['sets']['tabler']['count'] ?? 0 ) === count( $by_set['tabler'] ) );
		$check( 'icons: own and Tabler icons render, survive kses and sanitize', array_reduce( array( 'flexium:forint', 'flexium:file-forint-x', 'tabler:building-warehouse', 'tabler:currency-forint' ), static fn( bool $ok, string $v ): bool => $ok && $lib::exists( $v ) && $v === $lib::sanitize( strtoupper( $v ) ) && strtolower( str_replace( ' />', '/>', (string) wp_kses( Flexium\Docs\Front\Icons::svg( $v, 24 ), Flexium\Docs\Front\Icons::allowed_html() ) ) ) === strtolower( Flexium\Docs\Front\Icons::svg( $v, 24 ) ), true ) && '' === $lib::sanitize( 'other:truck' ) && '' === $lib::sanitize( 'tabler:brand-github' ) && '' === $lib::inner( 'tabler:../../x' ) );
		$check( 'icons: every own icon on the 24 grid, stroke only, no foreign markup', array_reduce( $by_set['flexium'], static fn( bool $ok, string $n ): bool => $ok && 1 !== preg_match( '/<(?!\/?(path|circle|rect|ellipse|line|polyline)\b)|style=|href|on[a-z]+=/', $lib::inner( 'flexium:' . $n ) ), true ) );

		$meta = fx_docs()->meta();
		$besz = get_term_by( 'slug', 'beszamolok', Taxonomies::CATEGORY );
		$pen  = get_term_by( 'slug', 'penzugy', Taxonomies::CATEGORY );
		$check( 'icons: demo seed gives a category an icon-set icon', 'lucide:chart-pie' === $meta->category_icon( $besz->term_id ) && 0 === $meta->category_icon_id( $besz->term_id ) );
		$img_before = $meta->category_icon_id( $pen->term_id );
		$meta->set_category_icon( $pen->term_id, 'lucide:wallet' );
		$node = fx_docs()->tree()->node( $pen->term_id );
		$check( 'icons: choosing an icon-set icon clears the image and reaches the cached tree', 'lucide:wallet' === ( $node['icon'] ?? '' ) && 0 === $meta->category_icon_id( $pen->term_id ) && $img_before > 0 );
		$html = fx_docs_view()->category_icon( $node, 24, 'betterdocs-category-icon-img' );
		$check( 'icons: category icon printed as inline SVG with the card class', str_starts_with( $html, '<svg class="betterdocs-category-icon-img fx-docs-cat-ic fx-docs-cat-ic--svg"' ), $html );
		$check( 'icons: fx_docs_get_category_icon() gives the SVG for an icon-set icon', str_starts_with( fx_docs_get_category_icon( $pen ), '<svg' ) );
		$meta->set_category_icon( $pen->term_id, 'lucide:nincs-ilyen' );
		$check( 'icons: unknown icon not stored', '' === $meta->category_icon( $pen->term_id ) );
		$meta->set_category_icon_id( $pen->term_id, $img_before );
		$node = fx_docs()->tree()->node( $pen->term_id );
		$check( 'icons: image icon again; the default icon as SVG only when asked', str_starts_with( fx_docs_view()->category_icon( $node ), '<img' ) && str_starts_with( fx_docs_view()->category_icon( array( 'icon_id' => 0 ), 24, '', true ), '<svg' ) && str_starts_with( fx_docs_view()->category_icon( array( 'icon_id' => 0 ) ), '<img' ) );
		$health = array_filter( fx_docs()->health_checker()->categories(), static fn( array $f ): bool => ( $f['term'] instanceof WP_Term ? $f['term']->term_id : 0 ) === $besz->term_id && 'category_icon' === ( $f['code'] ?? '' ) );
		$check( 'icons: health check does not report a category with an icon-set icon', array() === $health );

		// Tabs and the landing editor.
		$kb     = get_term_by( 'slug', 'kezikonyv', Taxonomies::KB );
		$before = fx_docs()->kb_settings()->get( $kb );
		$roots  = array_map( 'intval', wp_list_pluck( fx_docs()->tree()->kb_tree( $kb ), 'id' ) );
		$admin  = (int) ( get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		)[0] ?? 1 );
		wp_set_current_user( $admin );
		$request = new WP_REST_Request( 'POST', '/flexium-docs/v1/landing/' . $kb->term_id );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body(
			(string) wp_json_encode(
				array(
					'groups'         => array(
						array(
							'label'    => 'Ikon',
							'icon'     => 'lucide:truck',
							'term_ids' => $roots,
						),
						array(
							'label'    => 'Rossz',
							'icon'     => 'lucide:nincs-ilyen',
							'term_ids' => array(),
						),
					),
					'category_icons' => array(
						(string) $roots[0] => 'lucide:rocket',
						'999999'           => 'lucide:rocket',
					),
				)
			)
		);
		$r     = rest_do_request( $request );
		$saved = (array) ( $r->get_data()['groups'] ?? array() );
		$check( 'icons: landing editor saves tab icons (library) and drops unknown ones', 200 === $r->get_status() && 'lucide:truck' === ( $saved[0]['icon'] ?? '' ) && '' === ( $saved[1]['icon'] ?? 'x' ), $json( $r->get_data() ) );
		$check( 'icons: landing editor sets the icon of the KB\'s own categories only', 'lucide:rocket' === $meta->category_icon( $roots[0] ) && 'lucide:rocket' === ( Flexium\Docs\Rest\LandingController::category_data( $roots[0] )['glyph'] ?? '' ) && str_starts_with( (string) Flexium\Docs\Rest\LandingController::category_data( $roots[0] )['glyphSvg'], '<svg' ) );
		$check( 'icons: tab icon printed from the library', str_contains( Flexium\Docs\Front\Icons::svg( fx_docs_view()->groups( $kb, true )[0]['icon'], 16 ), '<svg' ) );
		$meta->set_category_icon( $roots[0], '' );
		fx_docs()->kb_settings()->update( $kb, array( 'landing_groups' => $before['landing_groups'] ) );
		wp_set_current_user( 0 );

		// 1.6.0: KB home designs explorer and bento.
		$check( 'layouts: four designs, unknown falls back to manual', array( 'manual', 'hub', 'explorer', 'bento' ) === Flexium\Docs\Settings\KbSettings::LAYOUTS && 'bento' === fx_docs()->kb_settings()->sanitize( array( 'layout' => 'bento' ) )['layout'] && 'manual' === fx_docs()->kb_settings()->sanitize( array( 'layout' => 'nope' ) )['layout'] );
		$recent = fx_docs_view()->recent( $kb, 50 );
		$dates  = array_map( static fn( WP_Post $d ): string => $d->post_modified_gmt, $recent );
		$sorted = $dates;
		rsort( $sorted );
		$ids = fx_docs_view()->kb_doc_ids( $kb );
		$check( 'layouts: recently updated docs of the KB, newest first; unique doc ids', array() !== $recent && $sorted === $dates && count( $ids ) === count( array_unique( $ids ) ) && count( $recent ) === count( $ids ) );
		break;

	case 'security':
		// 1.7.0: page cache compatibility and hardening.
		wp_set_current_user( 0 );
		$visitor = Flexium\Docs\Support\Visitor::class;
		$request = new WP_REST_Request( 'GET', '/flexium-docs/v1/token' );
		$r       = rest_do_request( $request );
		$token   = (string) ( $r->get_data()['nonce'] ?? '' );
		$headers = $r->get_headers();
		$check( 'token: fresh nonce, never cached', 200 === $r->get_status() && '' !== $token && str_contains( (string) ( $headers['Cache-Control'] ?? '' ), 'no-store' ), $json( $headers ) );
		$probe = new WP_REST_Request( 'POST', '/flexium-docs/v1/search/log' );
		$probe->set_param( 'nonce', $token );
		$bad = new WP_REST_Request( 'POST', '/flexium-docs/v1/search/log' );
		$bad->set_param( 'nonce', 'nincs' );
		$check( 'token: accepted by the public routes, a wrong one refused', true === $visitor::check_nonce( $probe ) && is_wp_error( $visitor::check_nonce( $bad ) ) );

		$_SERVER['REMOTE_ADDR']     = '198.51.100.7';
		$_SERVER['HTTP_USER_AGENT'] = 'smoke-a';
		$limit                      = static fn(): int => 2;
		add_filter( 'fx_docs_rate_limit', $limit );
		$visitor::rate_limited( 'smoke', 2 );
		$_SERVER['HTTP_USER_AGENT'] = 'smoke-b';
		$visitor::rate_limited( 'smoke', 2 );
		$_SERVER['HTTP_USER_AGENT'] = 'smoke-c';
		$check( 'rate limit: per IP address, a new user agent does not reset it', is_wp_error( $visitor::rate_limited( 'smoke', 2 ) ) );
		remove_filter( 'fx_docs_rate_limit', $limit );
		add_filter( 'fx_docs_global_rate_limit', $limit );
		$visitor::global_limited( 'smoke', 2 );
		$_SERVER['REMOTE_ADDR'] = '198.51.100.8';
		$visitor::global_limited( 'smoke', 2 );
		$check( 'rate limit: site-wide cap over all addresses', is_wp_error( $visitor::global_limited( 'smoke', 2 ) ) );
		remove_filter( 'fx_docs_global_rate_limit', $limit );
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%fx_docs_rl%smoke%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$uploads = wp_get_upload_dir();
		$check( 'uploads path: no way out with ../ (also URL-encoded)', null === Flexium\Docs\Health\Checker::upload_file( $uploads['baseurl'] . '/..%2F..%2Fwp-config.php', $uploads ) && null === Flexium\Docs\Health\Checker::upload_file( $uploads['baseurl'] . '/2026/../../x.png', $uploads ) && null !== Flexium\Docs\Health\Checker::upload_file( $uploads['baseurl'] . '/2026/12/kep.png', $uploads ) );

		$check( 'synonyms: no spreadsheet formulas in the words', array( 'cmd', 'számla' ) === Flexium\Docs\Search\Synonyms::split_terms( '=cmd|+számla' ) );

		$release                                    = array(
			'tag_name' => 'v99.0.0',
			'assets'   => array(
				array(
					'name'                 => 'flexium-docs-99.0.0.zip',
					'browser_download_url' => 'https://evil.example/flexium-docs-99.0.0.zip',
				),
			),
		);
		$other                                      = $release;
		$other['assets'][0]['browser_download_url'] = 'https://github.com/someone/else/releases/download/v99.0.0/flexium-docs-99.0.0.zip';
		$check( 'updater: only the release asset of our repository is installed', null === Flexium\Docs\Update\GitHubUpdater::parse( $release ) && null === Flexium\Docs\Update\GitHubUpdater::parse( $other ) );

		add_filter( 'fx_docs_pdf_remote_images', '__return_true' );
		$pdf  = fx_docs()->service( 'pdf' );
		$doc  = wp_insert_post(
			array(
				'post_type'    => PostTypes::POST_TYPE,
				'post_status'  => 'draft',
				'post_title'   => 'FX smoke pdf security',
				'post_content' => '<p style="background:url(http://127.0.0.1/x.png)">a</p><p><img src="http://127.0.0.1/secret.png" alt=""><img src="' . $uploads['baseurl'] . '/..%2F..%2Fwp-config.php" alt=""></p><iframe src="http://127.0.0.1/"></iframe><object data="http://127.0.0.1/"></object><link rel="stylesheet" href="http://127.0.0.1/x.css"><svg><image href="http://127.0.0.1/y.png"/></svg>', // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- test content, not output.
			)
		);
		$html = $pdf->content( get_post( $doc ) )['html'];
		$check( 'pdf: no outside resources reach the PDF engine (local network images, frames, objects, CSS url(), SVG)', ! str_contains( $html, '127.0.0.1' ) && ! str_contains( $html, 'wp-config' ) && ! str_contains( $html, '<iframe' ) && ! str_contains( $html, '<object' ) && ! str_contains( $html, '<svg' ), $html );
		wp_delete_post( $doc, true );
		remove_all_filters( 'fx_docs_pdf_remote_images' );

		// Page cache: every docs URL is purged once after a change, then at most once a minute.
		if ( ! function_exists( 'w3tc_flush_url' ) ) {
			/**
			 * Stand-in of W3 Total Cache's URL purge.
			 *
			 * @param string $url URL.
			 */
			function w3tc_flush_url( $url ) { // phpcs:ignore Universal.Files.SeparateFunctionsFromOO
				$GLOBALS['fx_smoke_w3tc'][] = $url;
			}
		}
		$GLOBALS['fx_smoke_w3tc'] = array();
		delete_transient( 'fx_docs_cache_purged' );
		wp_clear_scheduled_hook( Flexium\Docs\Compat\PageCache::CRON_HOOK );
		$cache = fx_docs()->service( 'page_cache' );
		$besz  = get_page_by_path( 'altalanos-szuresi-feltetelek', OBJECT, PostTypes::POST_TYPE );
		wp_update_post( array( 'ID' => $besz->ID ) );
		$cache->maybe_purge();
		$purged = (array) $GLOBALS['fx_smoke_w3tc'];
		$kb     = get_term_link( 'kezikonyv', Taxonomies::KB );
		$check( 'page cache: a saved doc purges the docs root, KB homes, categories and docs', in_array( get_permalink( $besz ), $purged, true ) && in_array( $kb, $purged, true ) && in_array( get_term_link( 'penzugy', Taxonomies::CATEGORY ), $purged, true ) && count( $purged ) >= 15, count( $purged ) . ' URLs' );
		$GLOBALS['fx_smoke_w3tc'] = array();
		$cache->mark();
		$cache->maybe_purge();
		$check( 'page cache: a second change within a minute is purged once, a bit later', array() === $GLOBALS['fx_smoke_w3tc'] && false !== wp_next_scheduled( Flexium\Docs\Compat\PageCache::CRON_HOOK ) );
		wp_clear_scheduled_hook( Flexium\Docs\Compat\PageCache::CRON_HOOK );
		delete_transient( 'fx_docs_cache_purged' );
		break;

	case 'classic':
		// 1.7.1: docs written in the classic editor (no block markup).
		$view = fx_docs_view();
		$doc  = static fn( string $content ): WP_Post => new WP_Post(
			(object) array(
				'ID'           => 0,
				'post_type'    => PostTypes::POST_TYPE,
				'post_content' => $content,
			)
		);
		$check( 'classic: a YouTube link alone on its line, [embed] or an iframe is a video doc', $view->is_video( $doc( "Bevezető.\n\nhttps://www.youtube.com/watch?v=sgGg9yIsOJ4\n\nVége." ) ) && $view->is_video( $doc( '[embed]https://youtu.be/sgGg9yIsOJ4[/embed]' ) ) && $view->is_video( $doc( '<iframe src="https://player.vimeo.com/video/1"></iframe>' ) ) );
		$check( 'classic: a YouTube link inside a sentence is not a video doc', ! $view->is_video( $doc( 'Lásd: https://www.youtube.com/watch?v=x a részletekért.' ) ) );
		$id = wp_insert_post(
			array(
				'post_type'    => PostTypes::POST_TYPE,
				'post_status'  => 'draft',
				'post_title'   => 'FX smoke classic',
				'post_content' => "Bevezető.\n\n<h2>Első lépés</h2>\n<strong>Cikk-kód:</strong> az azonosító\n\n<strong>Megnevezés:</strong> a neve\n<h3>Részletek</h3>\nhttps://www.youtube.com/watch?v=sgGg9yIsOJ4\n\n<h2>Második lépés</h2>\nSzöveg.\n<h2>Harmadik lépés</h2>\nVége.",
			)
		);
		add_filter( 'fx_docs_pdf_remote_images', '__return_false' );
		$pdf = fx_docs()->service( 'pdf' )->content( get_post( $id ) );
		remove_all_filters( 'fx_docs_pdf_remote_images' );
		$check( 'classic: PDF has the sections, the field table and the video card', array( 'Első lépés', 'Második lépés', 'Harmadik lépés' ) === $pdf['sections'] && str_contains( $pdf['html'], 'class="fields"' ) && str_contains( $pdf['html'], 'class="video"' ), $json( $pdf['sections'] ) );
		wp_delete_post( $id, true );
		break;

	case 'editor_qa':
		// 1.8.1: findings of the editor walkthrough.
		$kk       = get_term_by( 'slug', 'kezikonyv', Taxonomies::KB );
		$tb       = get_term_by( 'slug', 'tudasbazis', Taxonomies::KB );
		$pen      = get_term_by( 'slug', 'penzugy', Taxonomies::CATEGORY );
		$mod      = get_term_by( 'slug', 'altalanos-modulok', Taxonomies::CATEGORY );
		$mk       = static function ( string $title, array $cats, array $kbs ): int {
			$id = (int) wp_insert_post(
				array(
					'post_type'    => PostTypes::POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_content' => 'Próba szöveg.',
				)
			);
			wp_set_object_terms( $id, $cats, Taxonomies::CATEGORY );
			wp_set_object_terms( $id, $kbs, Taxonomies::KB );
			return $id;
		};
		$ok_id    = $mk( 'FX smoke same KB', array( $pen->term_id ), array( $kk->term_id ) );
		$wrong_id = $mk( 'FX smoke other KB', array( $mod->term_id ), array( $kk->term_id ) );
		$codes    = static fn( int $id ): array => array_column( fx_docs()->health_checker()->check( get_post( $id ) ), 'code' );
		$check( 'editor: health check warns when the category belongs to another knowledge base', in_array( 'kb_mismatch', $codes( $wrong_id ), true ) && ! in_array( 'kb_mismatch', $codes( $ok_id ), true ) && 'warning' === Flexium\Docs\Health\Checker::labels()['kb_mismatch'][0] );

		// "Preview changes" of a published doc keeps the preview flag.
		$router = fx_docs()->router();
		$path   = trim( (string) wp_parse_url( (string) get_permalink( $ok_id ), PHP_URL_PATH ), '/' );
		$path   = substr( $path, strlen( trim( (string) wp_parse_url( home_url( '/' . fx_docs()->settings()->get( 'docs_base' ) ), PHP_URL_PATH ), '/' ) ) + 1 );
		$vars   = $router->filter_request(
			array(
				Flexium\Docs\Routing\Router::QUERY_VAR => $path,
				'preview'                              => 'true',
			)
		);
		$plain  = $router->filter_request( array( Flexium\Docs\Routing\Router::QUERY_VAR => $path ) );
		$check( 'editor: preview flag kept on a doc address, not added without it', 'true' === ( $vars['preview'] ?? '' ) && ( $vars[ PostTypes::POST_TYPE ] ?? '' ) === get_post( $ok_id )->post_name && ! isset( $plain['preview'] ), $json( $vars ) );

		// Classic editor and list notices name docs.
		$msgs = apply_filters( 'post_updated_messages', array() );
		$bulk = apply_filters( 'bulk_post_updated_messages', array(), array( 'trashed' => 2 ) );
		$check( 'editor: save and bulk notices for docs', isset( $msgs[ PostTypes::POST_TYPE ][6], $bulk[ PostTypes::POST_TYPE ]['trashed'] ) && str_contains( (string) $bulk[ PostTypes::POST_TYPE ]['trashed'], '%s' ) );
		// 1.8.2: special characters in names reach JSON / scripts as plain text.
		$amp = wp_insert_term( 'FX smoke Pénzügy & Bank', Taxonomies::CATEGORY );
		fx_docs()->meta()->set_category_kb( (int) $amp['term_id'], $kk->term_id );
		$amp_doc = $mk( 'FX smoke Ár & „idézet”', array( (int) $amp['term_id'] ), array( $kk->term_id ) );
		$item    = fx_docs()->search()->item( get_post( $amp_doc ), array( 'ar' ) );
		$check( 'editor: search result path and landing data without HTML entities', in_array( 'FX smoke Pénzügy & Bank', $item['path'], true ) && 'FX smoke Pénzügy & Bank' === Flexium\Docs\Rest\LandingController::category_data( (int) $amp['term_id'] )['name'], $json( $item['path'] ) );
		$plain = Flexium\Docs\Seo\Schema::plain(
			array(
				'name' => 'Pénzügy &amp; Bank',
				'x'    => array( 'headline' => 'Ár &#038; &#8222;idézet&#8221;' ),
			)
		);
		$check( 'editor: JSON-LD strings decoded', 'Pénzügy & Bank' === $plain['name'] && 'Ár & „idézet”' === $plain['x']['headline'] );
		wp_delete_post( $amp_doc, true );
		wp_delete_term( (int) $amp['term_id'], Taxonomies::CATEGORY );

		// Relative image addresses (imported `../pictures/x.png`) are errors; fixed from the media library.
		$att = wp_insert_attachment(
			array(
				'post_title'     => 'FX smoke buttUndo',
				'post_mime_type' => 'image/png',
				'post_status'    => 'inherit',
			)
		);
		update_post_meta( $att, '_wp_attached_file', '2022/08/fxsmoke-buttUndo.png' );
		$rel_id = (int) wp_insert_post(
			array(
				'post_type'    => PostTypes::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'FX smoke relative image',
				'post_content' => '<p><img src="../pictures/fxsmoke-buttUndo.png" alt="Mégse"> <img src="pictures/fxsmoke-nincs.png" alt="x"> <img src="/wp-content/uploads/a.png" alt="y"></p>',
			)
		);
		$found  = array_values( array_filter( fx_docs()->health_checker()->check( get_post( $rel_id ) ), static fn( array $f ): bool => 'image_relative' === $f['code'] ) );
		$check( 'editor: relative image addresses reported as errors, the fix points to the media file', 2 === count( $found ) && 'error' === $found[0]['severity'] && str_ends_with( (string) ( $found[0]['fix']['to'] ?? '' ), '/2022/08/fxsmoke-buttUndo.png' ) && empty( $found[1]['fix'] ), $json( $found ) );
		$fixed = fx_docs()->health_checker()->fix( get_post( $rel_id ) );
		$check( 'editor: fix rewrites the image address', 1 === $fixed && str_contains( get_post( $rel_id )->post_content, '/2022/08/fxsmoke-buttUndo.png' ) && ! str_contains( get_post( $rel_id )->post_content, '../pictures/fxsmoke-buttUndo.png' ) );
		wp_delete_post( $rel_id, true );
		wp_delete_attachment( $att, true );

		wp_delete_post( $ok_id, true );
		wp_delete_post( $wrong_id, true );
		break;

	case 'content_reset':
		// 1.8.4: fresh start before the final import.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- BetterDocs-shaped sentinels and table counts in a test.
		global $wpdb;
		$sentinel = wp_insert_post(
			array(
				'post_type'   => 'docs',
				'post_title'  => 'FX smoke BetterDocs sentinel',
				'post_status' => 'publish',
			)
		);
		$bd_term  = $wpdb->insert(
			$wpdb->terms,
			array(
				'name' => 'FX smoke BD cat',
				'slug' => 'fx-smoke-bd-cat',
			)
		) ? (int) $wpdb->insert_id : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- BetterDocs-shaped term without BetterDocs.
		$wpdb->insert(
			$wpdb->term_taxonomy,
			array(
				'term_id'  => $bd_term,
				'taxonomy' => 'doc_category',
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$trashed = (int) wp_insert_post(
			array(
				'post_type'   => PostTypes::POST_TYPE,
				'post_title'  => 'FX smoke trashed doc',
				'post_status' => 'trash',
			)
		);
		$draft   = (int) wp_insert_post(
			array(
				'post_type'   => PostTypes::POST_TYPE,
				'post_title'  => 'FX smoke draft doc',
				'post_status' => 'draft',
			)
		);
		$wpdb->insert(
			$wpdb->prefix . 'fx_docs_views',
			array(
				'post_id' => $draft,
				'day'     => gmdate( 'Y-m-d' ),
				'kb_id'   => 0,
				'views'   => 3,
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$own_kb  = wp_insert_term( 'FX smoke reset KB', Taxonomies::KB );
		$own_cat = wp_insert_term( 'FX smoke reset category', Taxonomies::CATEGORY );
		wp_insert_term( 'FX smoke reset child', Taxonomies::CATEGORY, array( 'parent' => (int) $own_cat['term_id'] ) );
		wp_insert_term( 'FX smoke reset tag', Taxonomies::TAG );
		fx_docs()->meta()->set_category_kb( (int) $own_cat['term_id'], (int) $own_kb['term_id'] );
		$settings_before = get_option( 'fx_docs_settings' );
		$synonyms_before = get_option( 'fx_docs_synonyms' );
		$counts          = Flexium\Docs\Import\ContentReset::counts();
		$check( 'reset: counts every doc (drafts and trash too), category and KB', $counts['docs'] >= 2 && $counts['categories'] >= 2 && $counts['tags'] >= 1 && $counts['knowledge_bases'] >= 1, $json( $counts ) );
		$removed = Flexium\Docs\Import\ContentReset::run();
		$left    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", PostTypes::POST_TYPE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$terms   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ('fx_doc_category','fx_doc_tag','fx_knowledge_base')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$views   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}fx_docs_views" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$index   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}fx_docs_search" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$check( 'reset: no doc, term, statistic or index row left', 0 === $left && 0 === $terms && 0 === $views && 0 === $index && $removed['docs'] === $counts['docs'] && null === get_post( $trashed ) && null === get_post( $draft ), $json( array( $left, $terms, $views, $index, $removed ) ) );
		$check( 'reset: settings, synonyms and BetterDocs data kept', $settings_before === get_option( 'fx_docs_settings' ) && $synonyms_before === get_option( 'fx_docs_synonyms' ) && null !== get_post( $sentinel ) && 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = 'doc_category'", $bd_term ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$check(
			'reset: import no longer blocked, nothing to count',
			array(
				'docs'            => 0,
				'categories'      => 0,
				'tags'            => 0,
				'knowledge_bases' => 0,
			) === Flexium\Docs\Import\ContentReset::counts() && false === get_option( 'fx_docs_import_last' )
		);
		wp_delete_post( $sentinel, true );
		$wpdb->delete( $wpdb->term_taxonomy, array( 'term_id' => $bd_term ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $wpdb->terms, array( 'term_id' => $bd_term ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		break;

	case 'gxs':
		// 1.8.5: Google XML Sitemaps integration (works on the filters alone).
		$gxs                      = fx_docs()->service( 'compat_gxs' );
		$settings                 = fx_docs()->settings();
		$stored                   = array(
			'sm_in_customtypes' => array( 'docs', PostTypes::POST_TYPE ),
			'sm_in_tax'         => array( 'doc_category', Taxonomies::CATEGORY ),
			'sm_b_exclude'      => array( 999999 ),
		);
		$doc_id                   = (int) get_posts(
			array(
				'post_type'   => PostTypes::POST_TYPE,
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		)[0];
		$stored['sm_b_exclude'][] = $doc_id;
		$before                   = $settings->get( 'parallel_mode' );
		$settings->update( array( 'parallel_mode' => false ) );
		$live = $gxs->options( $stored );
		$check( 'gxs: live mode adds the docs, KBs and indexable categories (not noindexed tags), keeps the rest', in_array( PostTypes::POST_TYPE, $live['sm_in_customtypes'], true ) && in_array( 'docs', $live['sm_in_customtypes'], true ) && in_array( Taxonomies::KB, $live['sm_in_tax'], true ) && in_array( Taxonomies::CATEGORY, $live['sm_in_tax'], true ) && ! in_array( Taxonomies::TAG, $live['sm_in_tax'], true ) && in_array( 'doc_category', $live['sm_in_tax'], true ), $json( $live ) );
		$check( 'gxs: stored doc exclusions dropped (rebuilt from noindex on every build), others kept', array( 999999 ) === $live['sm_b_exclude'] );
		update_post_meta( $doc_id, '_yoast_wpseo_meta-robots-noindex', '1' );
		$check( 'gxs: Yoast noindex docs excluded, tags excluded as taxonomy', in_array( $doc_id, $gxs->exclude_post_ids( array( 5 ) ), true ) && in_array( 5, $gxs->exclude_post_ids( array( 5 ) ), true ) && in_array( Taxonomies::TAG, $gxs->exclude_taxonomies( array() ), true ) && array() === $gxs->exclude_post_types( array() ) );
		delete_post_meta( $doc_id, '_yoast_wpseo_meta-robots-noindex' );
		$check( 'gxs: doc back once its noindex is removed', ! in_array( $doc_id, $gxs->exclude_post_ids( array() ), true ) );
		$settings->update( array( 'parallel_mode' => true ) );
		$test = $gxs->options( $stored );
		$check( 'gxs: parallel mode lists nothing of the docs, even when ticked', ! in_array( PostTypes::POST_TYPE, $test['sm_in_customtypes'], true ) && array( 'doc_category' ) === $test['sm_in_tax'] && array( PostTypes::POST_TYPE ) === $gxs->exclude_post_types( array() ) && array() === array_diff( array( Taxonomies::KB, Taxonomies::CATEGORY, Taxonomies::TAG ), $gxs->exclude_taxonomies( array() ) ) );
		$settings->update( array( 'parallel_mode' => (bool) $before ) );
		$cat = get_term_by( 'slug', 'penzugy', Taxonomies::CATEGORY );
		$row = (object) array(
			'term_id'  => $cat->term_id,
			'taxonomy' => Taxonomies::CATEGORY,
			'slug'     => $cat->slug,
		);
		$check( 'gxs: term links from raw rows are the docs URLs', get_term_link( $cat ) === apply_filters( 'term_link', home_url( '/?fx_doc_category=' . $cat->slug ), $row, Taxonomies::CATEGORY ) );
		break;

	case 'index_status':
		// 1.8.8: docs kept out of search engines (Yoast noindex) listed and switched from the docs list.
		wp_set_current_user( 1 );
		$status = new Flexium\Docs\Admin\IndexStatus();
		$doc_id = (int) get_posts(
			array(
				'post_type'   => PostTypes::POST_TYPE,
				'post_status' => 'publish',
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		)[0];
		$before = get_post_meta( $doc_id, Flexium\Docs\Admin\IndexStatus::META_KEY, true );
		delete_post_meta( $doc_id, Flexium\Docs\Admin\IndexStatus::META_KEY );
		$in_sitemap = static function () use ( $doc_id ): bool {
			$args = apply_filters(
				'wp_sitemaps_posts_query_args',
				array(
					'post_type'      => PostTypes::POST_TYPE,
					'posts_per_page' => -1,
					'fields'         => 'ids',
				),
				PostTypes::POST_TYPE
			);
			return in_array( $doc_id, ( new WP_Query( $args ) )->posts, true );
		};
		$check( 'index: a doc without the setting is indexable and in the sitemap', ! Flexium\Docs\Admin\IndexStatus::excluded( $doc_id ) && $in_sitemap() );
		$count0 = Flexium\Docs\Admin\IndexStatus::count_excluded();
		$fired  = did_action( 'fx_docs_index_changed' );
		$check( 'index: keep out sets the Yoast noindex, fires the purge action, leaves the sitemap', 1 === Flexium\Docs\Admin\IndexStatus::set( array( $doc_id ), true ) && '1' === get_post_meta( $doc_id, Flexium\Docs\Admin\IndexStatus::META_KEY, true ) && $fired + 1 === did_action( 'fx_docs_index_changed' ) && ! $in_sitemap() && false !== has_action( 'fx_docs_index_changed' ) );
		$check( 'index: the view counts it, a second keep out changes nothing', $count0 + 1 === Flexium\Docs\Admin\IndexStatus::count_excluded() && 0 === Flexium\Docs\Admin\IndexStatus::set( array( $doc_id ), true ) );
		$views = $status->views( array( 'all' => 'All' ) );
		ob_start();
		$status->column_value( 'fx_docs_index', $doc_id );
		$cell = (string) ob_get_clean();
		$row  = $status->row_actions( array(), get_post( $doc_id ) );
		$check( 'index: view link, column badge and "let in" row action', str_contains( $views['fx_docs_noindex'] ?? '', 'fx_docs_index=excluded' ) && str_contains( $cell, 'fx-docs-index-off' ) && str_contains( $row['fx_docs_index'] ?? '', 'set=in' ), $json( array( $views, $cell, $row ) ) );
		$redirect = $status->handle_bulk( admin_url( 'edit.php?post_type=fx_doc' ), 'fx_docs_index_in', array( $doc_id ) );
		$check( 'index: bulk "let in" stores index (2), back in the sitemap, count in the redirect', '2' === get_post_meta( $doc_id, Flexium\Docs\Admin\IndexStatus::META_KEY, true ) && $in_sitemap() && str_contains( $redirect, 'fx_docs_index_n=1' ) && str_contains( $redirect, 'fx_docs_index_done=in' ), $redirect );
		$check( 'index: other bulk actions pass through untouched', 'x' === $status->handle_bulk( 'x', 'trash', array( $doc_id ) ) );
		$sub = wp_insert_user(
			array(
				'user_login' => 'fx_smoke_index_sub',
				'user_pass'  => wp_generate_password(),
				'role'       => 'subscriber',
			)
		);
		wp_set_current_user( (int) $sub );
		$check( 'index: users who may not edit the doc change nothing', 0 === Flexium\Docs\Admin\IndexStatus::set( array( $doc_id ), true ) && '2' === get_post_meta( $doc_id, Flexium\Docs\Admin\IndexStatus::META_KEY, true ) );
		wp_set_current_user( 1 );
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( (int) $sub );
		if ( '' === $before ) {
			delete_post_meta( $doc_id, Flexium\Docs\Admin\IndexStatus::META_KEY );
		} else {
			update_post_meta( $doc_id, Flexium\Docs\Admin\IndexStatus::META_KEY, $before );
		}
		break;

	case 'fixes_189':
		// 1.8.9: fixes of the five-agent review.
		wp_set_current_user( 1 );
		$cat = (int) get_terms(
			array(
				'taxonomy'   => Taxonomies::CATEGORY,
				'hide_empty' => true,
				'number'     => 1,
				'fields'     => 'ids',
			)
		)[0];

		// Drafts and auto-drafts do not flush the tree / purge the page cache.
		$flushes = did_action( 'fx_docs_tree_flushed' );
		$draft   = wp_insert_post(
			array(
				'post_type'   => PostTypes::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => 'Smoke draft 189',
			)
		);
		wp_set_object_terms( $draft, array( $cat ), Taxonomies::CATEGORY );
		wp_update_post(
			array(
				'ID'           => $draft,
				'post_content' => 'Changed draft',
			)
		);
		$auto = wp_insert_post(
			array(
				'post_type'   => PostTypes::POST_TYPE,
				'post_status' => 'auto-draft',
				'post_title'  => 'Auto Draft',
			)
		);
		$check( 'cache: saving a draft or an auto-draft does not flush the tree', $flushes === did_action( 'fx_docs_tree_flushed' ), (string) ( did_action( 'fx_docs_tree_flushed' ) - $flushes ) );
		wp_publish_post( $draft );
		$check( 'cache: publishing a doc flushes the tree', did_action( 'fx_docs_tree_flushed' ) > $flushes );
		$flushes = did_action( 'fx_docs_tree_flushed' );
		wp_update_post(
			array(
				'ID'          => $draft,
				'post_status' => 'draft',
			)
		);
		$check( 'cache: unpublishing a doc flushes the tree', did_action( 'fx_docs_tree_flushed' ) > $flushes );

		// Order: unlisted (unpublished) docs keep their place.
		$check( 'order: an unpublished doc keeps its place after a save', array( 3, 1, 9, 2 ) === Flexium\Docs\Rest\OrderController::keep_unlisted( array( 1, 9, 2, 3 ), array( 3, 1, 2 ), array( 1, 2, 3, 9 ) ) && array( 9, 2, 1 ) === Flexium\Docs\Rest\OrderController::keep_unlisted( array( 9, 1, 2 ), array( 2, 1 ), array( 1, 2, 9 ) ) && array( 2, 1 ) === Flexium\Docs\Rest\OrderController::keep_unlisted( array( 7, 1, 2 ), array( 2, 1 ), array( 1, 2 ) ) );

		// Encoded slugs resolve without a redirect loop.
		wp_update_post(
			array(
				'ID'          => $draft,
				'post_status' => 'publish',
				'post_name'   => 'teszt-日本',
			)
		);
		clean_post_cache( $draft );
		$path = (string) wp_parse_url( (string) get_permalink( $draft ), PHP_URL_PATH );
		$rel  = substr( $path, strlen( fx_docs()->urls()->root_path() ) );
		$res  = fx_docs()->router()->resolve( rawurldecode( $rel ) );
		$check( 'routing: a slug with encoded characters resolves to the doc (no redirect loop)', Flexium\Docs\Routing\Resolution::DOC === $res->type, $res->type . ' ' . $path );

		// Rate limits: fixed windows (the window number is part of the key).
		add_filter( 'fx_docs_rate_limit', static fn( $limit, $action ) => 'smoke189' === $action ? 2 : $limit, 10, 2 );
		$visitor = 'smoke-' . wp_generate_password( 6, false );
		$results = array( Flexium\Docs\Support\Visitor::rate_limited( 'smoke189', 99, $visitor ), Flexium\Docs\Support\Visitor::rate_limited( 'smoke189', 99, $visitor ), Flexium\Docs\Support\Visitor::rate_limited( 'smoke189', 99, $visitor ) );
		$window  = (int) floor( time() / 600 );
		$check( 'rate limit: counted per fixed 10-minute window', null === $results[0] && null === $results[1] && is_wp_error( $results[2] ) && 2 === (int) get_transient( 'fx_docs_rl_smoke189_' . $window . '_' . substr( $visitor, 0, 24 ) ) );

		// Results page: rate limited like the live search, no log over the limit.
		add_filter( 'fx_docs_rate_limit', static fn( $limit, $action ) => 'search' === $action ? 0 : $limit, 20, 2 );
		$open = Flexium\Docs\Search\Frontend::page_search( 'nyomtatas', null );
		remove_all_filters( 'fx_docs_rate_limit' );
		add_filter( 'fx_docs_rate_limit', static fn( $limit, $action ) => 'search' === $action ? 1 : $limit, 10, 2 );
		Flexium\Docs\Support\Visitor::rate_limited( 'search', 1 );
		$closed = Flexium\Docs\Search\Frontend::page_search( 'nyomtatas', null );
		remove_all_filters( 'fx_docs_rate_limit' );
		$check( 'search page: results within the limit, an empty "limited" page over it', empty( $open['limited'] ) && $open['total'] > 0 && ! empty( $closed['limited'] ) && 0 === (int) $closed['total'] );

		// Upgrade: purge of the page cache and the cached tree.
		set_transient( Flexium\Docs\Content\CategoryTree::CACHE_KEY, array( 'stale' ), DAY_IN_SECONDS );
		update_option( Flexium\Docs\Lifecycle::VERSION_OPTION, '1.8.8' );
		delete_option( Flexium\Docs\Compat\PageCache::PENDING_OPTION );
		Flexium\Docs\Lifecycle::maybe_upgrade();
		$check( 'upgrade: drops the cached tree and asks for a page cache purge', false === get_transient( Flexium\Docs\Content\CategoryTree::CACHE_KEY ) && (bool) get_option( Flexium\Docs\Compat\PageCache::PENDING_OPTION ) );
		delete_option( Flexium\Docs\Compat\PageCache::PENDING_OPTION );
		fx_docs()->service( 'search_index' )->rebuild();

		// Search index: one rebuild at a time.
		update_option( Flexium\Docs\Search\Index::LOCK_OPTION, time(), false );
		$locked = fx_docs()->service( 'search_index' )->rebuild();
		delete_option( Flexium\Docs\Search\Index::LOCK_OPTION );
		$check( 'search: a second rebuild while one runs does nothing', 0 === $locked && fx_docs()->service( 'search_index' )->rebuild() > 0 && ! get_option( Flexium\Docs\Search\Index::LOCK_OPTION ) );

		// Health fix: query string kept, ignored findings untouched.
		$keep = new ReflectionMethod( Flexium\Docs\Health\Checker::class, 'keep_fragment' );
		$keep->setAccessible( true );
		$check( 'health: the fix keeps ?query and #fragment of a link', 'https://x.test/dokumentacio/kb/?fx_docs_s=a#b' === $keep->invoke( null, 'https://x.test/dokumentacio-teszt/kb/?fx_docs_s=a#b', 'https://x.test/dokumentacio/kb/' ) );

		// Translations of the bulk notices.
		$pot = (string) file_get_contents( FX_DOCS_DIR . 'languages/flexium-docs.pot' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$check( 'i18n: bulk notices of the docs list are in the template', str_contains( $pot, '%s doc moved to the Trash.' ) );

		// LinkFromPostId: no fallback to posts of other types.
		$page = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Smoke page 189',
			)
		);
		$check( 'link_from_postid: an old id of another post type gives #', '#' === ( new Flexium\Docs\Compat\LinkFromPostId( fx_docs()->settings() ) )->url( (int) $page ) );

		wp_delete_post( (int) $page, true );
		wp_delete_post( (int) $draft, true );
		wp_delete_post( (int) $auto, true );
		break;

	default:
		WP_CLI::error( "Unknown scenario: $scenario" );
}

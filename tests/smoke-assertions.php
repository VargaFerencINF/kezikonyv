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
		$check( 'no standby notice when active', '' === $notices_for( 'plugins', 'administrator' ) );
		$cleanup_users();
		break;

	case 'settings':
		$store    = fx_docs()->settings();
		$defaults = $store->defaults();
		$check( 'defaults match discovery', 'dokumentacio' === $defaults['docs_base'] && 'non-knowledgebase' === $defaults['non_kb_segment'] && 'uncategorized' === $defaults['uncategorized_segment'] && 'docs-tag' === $defaults['tag_base'], $json( $defaults ) );

		$store->update(
			array(
				'docs_base' => 'Dokumentáció Árvíztűrő',
				'tag_base'  => '   ',
				'unknown'   => 'dropped',
			)
		);
		$stored = get_option( 'fx_docs_settings' );
		$check( 'slug sanitized (accents folded)', 'dokumentacio-arvizturo' === fx_docs_get_setting( 'docs_base' ), (string) fx_docs_get_setting( 'docs_base' ) );
		$check( 'empty slug falls back to default', 'docs-tag' === fx_docs_get_setting( 'tag_base' ), (string) fx_docs_get_setting( 'tag_base' ) );
		$check( 'unknown keys are not stored', is_array( $stored ) && ! array_key_exists( 'unknown', $stored ), $json( $stored ) );
		$check( 'untouched keys keep defaults', 'non-knowledgebase' === fx_docs_get_setting( 'non_kb_segment' ) );

		update_option( 'fx_docs_settings', array() );
		$check( 'reset restores defaults', 'dokumentacio' === fx_docs_get_setting( 'docs_base' ) );
		break;

	case 'kb_settings':
		$registered_here = false;
		if ( ! taxonomy_exists( 'knowledge_base' ) ) {
			register_taxonomy( 'knowledge_base', array(), array( 'public' => false ) );
			$registered_here = true;
		}

		$inserted = wp_insert_term( 'FX Smoke KB', 'knowledge_base', array( 'slug' => 'fx-smoke-kb' ) );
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
					'term_ids' => array( 346, 342 ),
				),
				array(
					'label'    => 'Általános',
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

		wp_delete_term( $term_id, 'knowledge_base' );
		if ( $registered_here ) {
			unregister_taxonomy( 'knowledge_base' );
		}
		break;

	case 'standby_betterdocs':
		$check( 'standby because of BetterDocs', fx_docs_is_standby() && 'betterdocs' === fx_docs()->guard()->reason(), fx_docs()->guard()->reason() );
		$check( 'no services booted', array() === fx_docs()->service_ids(), $json( fx_docs()->service_ids() ) );
		$check( 'docs context false in standby', false === fx_docs_is_docs_context() );
		$admin = $notices_for( 'plugins', 'administrator' );
		$check( 'admin sees standby notice on plugins screen', str_contains( $admin, 'fx-docs-standby-notice' ) && str_contains( $admin, 'docs/CUTOVER.md' ), $admin );
		$check( 'notice not shown on unrelated screens', '' === $notices_for( 'edit-post', 'administrator' ) );
		$check( 'subscriber does not see the notice', '' === $notices_for( 'dashboard', 'subscriber' ) );
		$check( 'settings readable in standby', 'dokumentacio' === fx_docs_get_setting( 'docs_base' ) );
		$cleanup_users();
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
		set_transient( 'fx_docs_smoke', 1, HOUR_IN_SECONDS );
		// Sentinels shaped like BetterDocs data: must survive our uninstall.
		update_post_meta( $smoke_post_id, '_betterdocs_meta_views', 7 );
		update_term_meta( $term_id, 'doc_category_order', 5 );
		update_term_meta( $term_id, '_docs_order', '1,2,3' );
		update_option( 'betterdocs_smoke_sentinel', 1 );
		update_option( 'fx_smoke_ids', array( $smoke_post_id, $term_id ) );
		WP_CLI::line( "SEEDED $smoke_post_id $term_id" );
		break;

	case 'uninstall_verify':
		list( $smoke_post_id, $term_id ) = get_option( 'fx_smoke_ids' );
		$check( 'own options removed', false === get_option( 'fx_docs_settings', false ) && false === get_option( 'fx_docs_version', false ) );
		$check( 'own transient removed', false === get_transient( 'fx_docs_smoke' ) );
		$check( 'own post meta removed', '' === get_post_meta( $smoke_post_id, '_fx_docs_smoke', true ) );
		$check( 'own term meta removed', '' === get_term_meta( $term_id, '_fx_docs_smoke', true ) );
		$check( 'BetterDocs-like post meta kept', '7' === get_post_meta( $smoke_post_id, '_betterdocs_meta_views', true ) );
		$check( 'BetterDocs-like term meta kept', '5' === get_term_meta( $term_id, 'doc_category_order', true ) && '1,2,3' === get_term_meta( $term_id, '_docs_order', true ) );
		$check( 'BetterDocs-like option kept', '1' === (string) get_option( 'betterdocs_smoke_sentinel' ) );
		$check( 'posts and terms kept', null !== get_post( $smoke_post_id ) && null !== get_term( $term_id ) );

		wp_delete_post( $smoke_post_id, true );
		wp_delete_term( $term_id, 'category' );
		delete_option( 'betterdocs_smoke_sentinel' );
		delete_option( 'fx_smoke_ids' );
		break;

	default:
		WP_CLI::error( "Unknown scenario: $scenario" );
}

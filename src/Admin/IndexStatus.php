<?php
/**
 * Docs list: which docs are kept out of search engines, and switching them.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Admin;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Contracts\Service;
use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * The per-doc "no index" switch is the Yoast SEO setting (`_yoast_wpseo_meta-robots-noindex`,
 * "1" = noindex, "2" = index, empty = the default of the post type); the head output
 * (`Seo\Context::indexable()`), the core sitemap and the Google XML Sitemaps integration
 * read it. This adds to Docs → All docs:
 *
 * - a view "Kept out of search engines (N)" next to All / Published / Draft;
 * - a "Search engines" column;
 * - row actions and bulk actions to keep docs out or let them in again
 *   (only docs the user may edit), followed by a page cache purge.
 *
 * Works without Yoast too: the plugin's own head and sitemaps read the same value.
 */
final class IndexStatus implements Service {

	/**
	 * Yoast SEO meta key of the per-post robots noindex setting.
	 */
	public const META_KEY = '_yoast_wpseo_meta-robots-noindex';

	/**
	 * Values of the meta.
	 */
	public const NOINDEX = '1';
	public const INDEX   = '2';

	/**
	 * List filter query var.
	 */
	public const QUERY_VAR = 'fx_docs_index';

	/**
	 * The admin-post action of the row actions.
	 */
	private const ACTION = 'fx_docs_index_set';

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'views_edit-' . PostTypes::POST_TYPE, array( $this, 'views' ) );
		add_action( 'pre_get_posts', array( $this, 'filter' ) );
		add_filter( 'manage_' . PostTypes::POST_TYPE . '_posts_columns', array( $this, 'column' ), 30 );
		add_action( 'manage_' . PostTypes::POST_TYPE . '_posts_custom_column', array( $this, 'column_value' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_filter( 'bulk_actions-edit-' . PostTypes::POST_TYPE, array( $this, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-' . PostTypes::POST_TYPE, array( $this, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'action_set' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Whether a doc is kept out of search engines.
	 *
	 * @param int $doc_id Doc id.
	 */
	public static function excluded( int $doc_id ): bool {
		return self::NOINDEX === (string) get_post_meta( $doc_id, self::META_KEY, true );
	}

	/**
	 * Keeps docs out of search engines or lets them in again.
	 *
	 * @param int[] $ids     Doc ids (docs the user may not edit are skipped).
	 * @param bool  $exclude True: keep out; false: let in.
	 * @return int Docs changed.
	 */
	public static function set( array $ids, bool $exclude ): int {
		$changed = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$post = get_post( $id );
			if ( ! $post instanceof WP_Post || PostTypes::POST_TYPE !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			if ( self::excluded( $id ) === $exclude ) {
				continue;
			}
			update_post_meta( $id, self::META_KEY, $exclude ? self::NOINDEX : self::INDEX );
			$changed[] = $id;
		}

		if ( array() !== $changed ) {
			/**
			 * Fires after docs were kept out of search engines or let in again
			 * from the docs list (the docs pages and sitemaps are purged from the
			 * page cache on it).
			 *
			 * @param int[] $ids     Changed docs.
			 * @param bool  $exclude True: kept out; false: let in.
			 */
			do_action( 'fx_docs_index_changed', $changed, $exclude );
		}

		return count( $changed );
	}

	/**
	 * Number of docs kept out of search engines (all statuses but trash).
	 */
	public static function count_excluded(): int {
		$query = new WP_Query(
			array(
				'post_type'              => PostTypes::POST_TYPE,
				'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- admin list count.
				'meta_key'               => self::META_KEY,
				'meta_value'             => self::NOINDEX, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- admin list count.
			)
		);

		return (int) $query->found_posts;
	}

	/**
	 * "Kept out of search engines (N)" view link.
	 *
	 * @param array<string, string> $views Views.
	 * @return array<string, string>
	 */
	public function views( $views ): array {
		$views = (array) $views;
		$count = self::count_excluded();
		if ( 0 === $count && ! self::filtering() ) {
			return $views;
		}
		$url   = add_query_arg(
			array(
				'post_type'     => PostTypes::POST_TYPE,
				self::QUERY_VAR => 'excluded',
			),
			admin_url( 'edit.php' )
		);
		$class = self::filtering() ? ' class="current" aria-current="page"' : '';
		/* translators: %s: number of docs. */
		$label = sprintf( __( 'Kept out of search engines %s', 'flexium-docs' ), '<span class="count">(' . number_format_i18n( $count ) . ')</span>' );

		$views['fx_docs_noindex'] = '<a href="' . esc_url( $url ) . '"' . $class . '>' . wp_kses( $label, array( 'span' => array( 'class' => true ) ) ) . '</a>';

		return $views;
	}

	/**
	 * Whether the list shows only the docs kept out of search engines.
	 */
	private static function filtering(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		return isset( $_GET[ self::QUERY_VAR ] ) && 'excluded' === sanitize_key( wp_unslash( $_GET[ self::QUERY_VAR ] ) );
	}

	/**
	 * Applies the view to the docs list query.
	 *
	 * @param WP_Query $query Query.
	 */
	public function filter( $query ): void {
		if ( ! $query instanceof WP_Query || ! is_admin() || ! $query->is_main_query() || ! self::filtering() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || 'edit-' . PostTypes::POST_TYPE !== $screen->id ) {
			return;
		}
		$query->set( 'meta_key', self::META_KEY );
		$query->set( 'meta_value', self::NOINDEX );
	}

	/**
	 * "Search engines" column.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function column( $columns ): array {
		$columns                  = (array) $columns;
		$columns['fx_docs_index'] = __( 'Search engines', 'flexium-docs' );

		return $columns;
	}

	/**
	 * Value of the "Search engines" column.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Doc id.
	 */
	public function column_value( $column, $post_id ): void {
		if ( 'fx_docs_index' !== $column ) {
			return;
		}
		if ( self::excluded( (int) $post_id ) ) {
			echo '<span class="fx-docs-badge fx-docs-index-off">' . esc_html__( 'Kept out', 'flexium-docs' ) . '</span>';
			return;
		}
		echo '<span class="fx-docs-index-on" aria-label="' . esc_attr__( 'Indexable', 'flexium-docs' ) . '">✓</span>';
	}

	/**
	 * Row action: keep out / let in.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param WP_Post               $post    Post.
	 * @return array<string, string>
	 */
	public function row_actions( $actions, $post ): array {
		$actions = (array) $actions;
		if ( ! $post instanceof WP_Post || PostTypes::POST_TYPE !== $post->post_type || 'trash' === $post->post_status || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		$exclude = ! self::excluded( $post->ID );
		$url     = wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'doc'    => $post->ID,
					'set'    => $exclude ? 'out' : 'in',
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION . '_' . $post->ID
		);

		$actions['fx_docs_index'] = '<a href="' . esc_url( $url ) . '">' . esc_html( $exclude ? __( 'Keep out of search engines', 'flexium-docs' ) : __( 'Let search engines index', 'flexium-docs' ) ) . '</a>';

		return $actions;
	}

	/**
	 * Bulk actions.
	 *
	 * @param array<string, string> $actions Bulk actions.
	 * @return array<string, string>
	 */
	public function bulk_actions( $actions ): array {
		$actions = (array) $actions;

		$actions['fx_docs_index_out'] = __( 'Keep out of search engines', 'flexium-docs' );
		$actions['fx_docs_index_in']  = __( 'Let search engines index', 'flexium-docs' );

		return $actions;
	}

	/**
	 * Runs a bulk action (the list table checked the nonce).
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param int[]  $ids      Selected docs.
	 */
	public function handle_bulk( $redirect, $action, $ids ): string {
		if ( ! in_array( $action, array( 'fx_docs_index_out', 'fx_docs_index_in' ), true ) ) {
			return (string) $redirect;
		}
		$exclude = 'fx_docs_index_out' === $action;
		$count   = self::set( array_map( 'intval', (array) $ids ), $exclude );

		return add_query_arg(
			array(
				'fx_docs_index_done' => $exclude ? 'out' : 'in',
				'fx_docs_index_n'    => $count,
			),
			remove_query_arg( array( 'fx_docs_index_done', 'fx_docs_index_n' ), (string) $redirect )
		);
	}

	/**
	 * Row action handler.
	 */
	public function action_set(): void {
		$id = isset( $_GET['doc'] ) ? absint( $_GET['doc'] ) : 0;
		check_admin_referer( self::ACTION . '_' . $id );
		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to edit this doc.', 'flexium-docs' ), 403 );
		}
		$exclude = isset( $_GET['set'] ) && 'out' === sanitize_key( wp_unslash( $_GET['set'] ) );
		$count   = self::set( array( $id ), $exclude );

		$back = wp_get_referer();
		if ( ! is_string( $back ) || '' === $back ) {
			$back = add_query_arg( 'post_type', PostTypes::POST_TYPE, admin_url( 'edit.php' ) );
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'fx_docs_index_done' => $exclude ? 'out' : 'in',
					'fx_docs_index_n'    => $count,
				),
				remove_query_arg( array( 'fx_docs_index_done', 'fx_docs_index_n' ), $back )
			)
		);
		exit;
	}

	/**
	 * Notice after a change.
	 */
	public function notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only notice.
		if ( ! isset( $_GET['fx_docs_index_done'] ) ) {
			return;
		}
		$done  = sanitize_key( wp_unslash( $_GET['fx_docs_index_done'] ) );
		$count = isset( $_GET['fx_docs_index_n'] ) ? absint( $_GET['fx_docs_index_n'] ) : 0;
		// phpcs:enable
		$text = 'out' === $done
			/* translators: %d: number of docs. */
			? _n( '%d doc kept out of search engines: noindex, and left out of the sitemap.', '%d docs kept out of search engines: noindex, and left out of the sitemap.', $count, 'flexium-docs' )
			/* translators: %d: number of docs. */
			: _n( '%d doc may be indexed again and is back in the sitemap.', '%d docs may be indexed again and are back in the sitemap.', $count, 'flexium-docs' );
		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( sprintf( $text, $count ) ) );
	}
}

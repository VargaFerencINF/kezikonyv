<?php
/**
 * Search index of the docs.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Search;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Data\Schema;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps `{prefix}fx_docs_search` in sync: one row per published,
 * non-password-protected doc with its KB id and normalized title, headings
 * (+ tag names) and body text.
 *
 * Updates: on every doc save (`wp_after_insert_post`, after terms and meta),
 * term assignment, trash / delete, and a KB re-sync of all rows when a
 * category or KB term changes (deferred to the end of the request).
 * A full rebuild runs after upgrades and with `wp fx-docs reindex`.
 */
final class Index implements Service {

	/**
	 * Set on upgrade: the index must be rebuilt.
	 */
	public const REBUILD_FLAG = 'fx_docs_search_needs_reindex';

	/**
	 * Option holding the start time of a running rebuild.
	 */
	public const LOCK_OPTION = 'fx_docs_search_rebuilding';

	/**
	 * Changes on every index write; part of the search cache keys.
	 */
	public const VERSION_OPTION = 'fx_docs_search_version';

	public const CRON_HOOK = 'fx_docs_search_reindex';

	/**
	 * Relations resolver.
	 *
	 * @var Relations
	 */
	private Relations $relations;

	/**
	 * A KB re-sync is pending for the end of the request.
	 *
	 * @var bool
	 */
	private bool $sync_pending = false;

	/**
	 * The version was bumped and not read since.
	 *
	 * @var bool
	 */
	private bool $bumped = false;

	/**
	 * Constructor.
	 *
	 * @param Relations $relations Relations resolver.
	 */
	public function __construct( Relations $relations ) {
		$this->relations = $relations;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'wp_after_insert_post', array( $this, 'on_after_insert_post' ), 20, 2 );
		add_action( 'deleted_post', array( $this, 'on_deleted_post' ), 10, 2 );
		add_action( 'trashed_post', array( $this, 'on_deleted_post' ) );
		add_action( 'set_object_terms', array( $this, 'on_set_object_terms' ), 20, 4 );
		add_action( 'deleted_term_relationships', array( $this, 'on_deleted_term_relationships' ), 20, 3 );
		foreach ( array( 'added_term_meta', 'updated_term_meta', 'deleted_term_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'on_term_meta' ), 10, 3 );
		}
		add_action( 'edited_term', array( $this, 'on_term_change' ), 10, 3 );
		add_action( 'delete_term', array( $this, 'on_term_change' ), 10, 3 );
		add_action( 'shutdown', array( $this, 'flush_pending' ) );

		add_action( self::CRON_HOOK, array( $this, 'rebuild' ) );
		add_action( 'init', array( $this, 'maybe_rebuild' ), 99 );
	}

	/*
	 * ------------------------------------------------------------------
	 * Writing
	 * ------------------------------------------------------------------
	 */

	/**
	 * Indexes one doc, or removes it when it is not searchable.
	 *
	 * @param int|WP_Post $post Doc.
	 * @return bool Whether the doc is in the index afterwards.
	 */
	public function index_post( int|WP_Post $post ): bool {
		global $wpdb;

		$post = get_post( $post );
		if ( ! $post instanceof WP_Post || PostTypes::POST_TYPE !== $post->post_type ) {
			return false;
		}

		if ( ! $this->is_searchable( $post ) ) {
			$this->remove_post( $post->ID );
			return false;
		}

		$row = $this->row( $post );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$wpdb->replace( Schema::table( 'search' ), $row, array( '%d', '%d', '%s', '%s', '%s', '%s' ) );
		$this->bump_version();

		return true;
	}

	/**
	 * Removes a doc from the index.
	 *
	 * @param int $post_id Doc id.
	 */
	public function remove_post( int $post_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		if ( $wpdb->delete( Schema::table( 'search' ), array( 'post_id' => $post_id ), array( '%d' ) ) ) {
			$this->bump_version();
		}
	}

	/**
	 * Rebuilds the whole index.
	 *
	 * @return int Indexed docs.
	 */
	public function rebuild(): int {
		global $wpdb;

		// One rebuild at a time: parallel admin requests, cron and the empty
		// index fallback of Engine would otherwise each run a full rebuild.
		$lock = (int) get_option( self::LOCK_OPTION, 0 );
		if ( $lock > time() - 5 * MINUTE_IN_SECONDS ) {
			return 0;
		}
		update_option( self::LOCK_OPTION, time(), false );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Schema::table( 'search' ) ) );

		$count = 0;
		$page  = 1;
		$batch = 0;
		do {
			$ids = get_posts(
				array(
					'post_type'        => PostTypes::POST_TYPE,
					'post_status'      => 'publish',
					'posts_per_page'   => 100,
					'paged'            => $page,
					'fields'           => 'ids',
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
				)
			);
			foreach ( $ids as $id ) {
				$count += $this->index_post( (int) $id ) ? 1 : 0;
			}
			++$page;
			$batch = count( $ids );
		} while ( 100 === $batch );

		delete_option( self::REBUILD_FLAG );
		delete_option( self::LOCK_OPTION );
		// Searches cached while the table was being refilled are stale too.
		$this->bumped = false;
		$this->bump_version();

		/**
		 * Fires after the search index was rebuilt.
		 *
		 * @param int $count Indexed docs.
		 */
		do_action( 'fx_docs_search_reindexed', $count );

		return $count;
	}

	/**
	 * Rebuild after an upgrade: in wp-admin, cron or WP-CLI requests (front
	 * end visitors never wait for it; Engine also rebuilds an empty index).
	 */
	public function maybe_rebuild(): void {
		if ( ! get_option( self::REBUILD_FLAG ) ) {
			return;
		}

		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			$this->rebuild();
		} elseif ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time(), self::CRON_HOOK );
		}
	}

	/**
	 * Re-reads the KB of every indexed doc (after category / KB changes).
	 */
	public function sync_kbs(): void {
		global $wpdb;

		$table = Schema::table( 'search' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, kb_id FROM %i', $table ), ARRAY_A );
		$changed = false;
		foreach ( (array) $rows as $row ) {
			$kb    = $this->relations->doc_url_kb( (int) $row['post_id'] );
			$kb_id = null !== $kb ? $kb->term_id : 0;
			if ( (int) $row['kb_id'] !== $kb_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
				$wpdb->update( $table, array( 'kb_id' => $kb_id ), array( 'post_id' => (int) $row['post_id'] ), array( '%d' ), array( '%d' ) );
				$changed = true;
			}
		}

		$this->sync_pending = false;
		if ( $changed ) {
			$this->bump_version();
		}
	}

	/**
	 * Runs a pending KB re-sync (end of request, or before a search).
	 */
	public function flush_pending(): void {
		if ( $this->sync_pending ) {
			$this->sync_kbs();
		}
	}

	/*
	 * ------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------
	 */

	/**
	 * Index version (cache key part).
	 */
	public function version(): string {
		$this->bumped = false;
		$version      = (string) get_option( self::VERSION_OPTION, '' );
		if ( '' === $version ) {
			$version = '1';
			add_option( self::VERSION_OPTION, $version, '', true );
		}

		return $version;
	}

	/**
	 * Number of indexed docs.
	 */
	public function count(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, cheap.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'search' ) ) );
	}

	/**
	 * Whether a doc belongs in the index.
	 *
	 * @param WP_Post $post Doc.
	 */
	public function is_searchable( WP_Post $post ): bool {
		$searchable = 'publish' === $post->post_status && '' === $post->post_password;

		/**
		 * Filters whether a doc is indexed for search.
		 *
		 * @param bool    $searchable Published and not password protected.
		 * @param WP_Post $post       Doc.
		 */
		return (bool) apply_filters( 'fx_docs_search_indexable', $searchable, $post );
	}

	/**
	 * Index row of a doc.
	 *
	 * @param WP_Post $post Doc.
	 * @return array{post_id: int, kb_id: int, title_norm: string, headings_norm: string, content_norm: string, updated_at: string}
	 */
	public function row( WP_Post $post ): array {
		$kb   = $this->relations->doc_url_kb( $post );
		$tags = wp_get_object_terms( $post->ID, Taxonomies::TAG, array( 'fields' => 'names' ) );

		$fields = array(
			'title'    => (string) $post->post_title,
			'headings' => implode( ' ', array_merge( Normalizer::headings( (string) $post->post_content ), is_array( $tags ) ? $tags : array() ) ),
			'content'  => trim( Normalizer::plain_text( (string) $post->post_content ) . ' ' . (string) $post->post_excerpt ),
		);

		/**
		 * Filters the texts indexed for a doc (before normalization), e.g. to
		 * add synonyms or custom field values.
		 *
		 * @param array{title: string, headings: string, content: string} $fields Texts.
		 * @param WP_Post                                                  $post   Doc.
		 */
		$fields = (array) apply_filters( 'fx_docs_search_index_fields', $fields, $post );

		return array(
			'post_id'       => (int) $post->ID,
			'kb_id'         => null !== $kb ? (int) $kb->term_id : 0,
			'title_norm'    => Normalizer::normalize( (string) ( $fields['title'] ?? '' ) ),
			'headings_norm' => Normalizer::normalize( (string) ( $fields['headings'] ?? '' ) ),
			'content_norm'  => Normalizer::normalize( (string) ( $fields['content'] ?? '' ) ),
			'updated_at'    => current_time( 'mysql', true ),
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Hooks
	 * ------------------------------------------------------------------
	 */

	/**
	 * Doc saved (terms and meta included).
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    Post.
	 */
	public function on_after_insert_post( $post_id, $post ): void {
		if ( $post instanceof WP_Post && PostTypes::POST_TYPE === $post->post_type && ! wp_is_post_revision( $post ) && ! wp_is_post_autosave( $post ) ) {
			$this->index_post( $post );
		}
	}

	/**
	 * Doc deleted.
	 *
	 * @param int          $post_id Post id.
	 * @param WP_Post|null $post    Post.
	 */
	public function on_deleted_post( $post_id, $post = null ): void {
		if ( ! $post instanceof WP_Post || PostTypes::POST_TYPE === $post->post_type ) {
			$this->remove_post( (int) $post_id );
		}
	}

	/**
	 * Terms of a doc changed (KB, category, tags).
	 *
	 * @param int    $object_id Object id.
	 * @param array  $terms     Terms.
	 * @param array  $tt_ids    Term taxonomy ids.
	 * @param string $taxonomy  Taxonomy.
	 */
	public function on_set_object_terms( $object_id, $terms, $tt_ids, $taxonomy ): void {
		if ( in_array( $taxonomy, array( Taxonomies::CATEGORY, Taxonomies::KB, Taxonomies::TAG ), true ) && PostTypes::POST_TYPE === get_post_type( (int) $object_id ) ) {
			$this->index_post( (int) $object_id );
		}
	}

	/**
	 * Terms removed from a doc (wp_remove_object_terms()).
	 *
	 * @param int    $object_id Object id.
	 * @param array  $tt_ids    Term taxonomy ids.
	 * @param string $taxonomy  Taxonomy.
	 */
	public function on_deleted_term_relationships( $object_id, $tt_ids, $taxonomy ): void {
		$this->on_set_object_terms( $object_id, array(), $tt_ids, $taxonomy );
	}

	/**
	 * Category KB meta changed: re-sync the KB ids at the end of the request.
	 *
	 * @param int    $meta_id   Meta id.
	 * @param int    $object_id Term id.
	 * @param string $meta_key  Meta key.
	 */
	public function on_term_meta( $meta_id, $object_id, $meta_key ): void {
		if ( in_array( $meta_key, array( '_fx_docs_kb', 'doc_category_knowledge_base' ), true ) ) {
			$this->sync_pending = true;
		}
	}

	/**
	 * Category / KB term edited (parent) or deleted.
	 *
	 * @param int    $term_id  Term id.
	 * @param int    $tt_id    Term taxonomy id.
	 * @param string $taxonomy Taxonomy.
	 */
	public function on_term_change( $term_id, $tt_id, $taxonomy ): void {
		if ( in_array( $taxonomy, array( Taxonomies::CATEGORY, Taxonomies::KB ), true ) ) {
			$this->sync_pending = true;
		} elseif ( Taxonomies::TAG === $taxonomy && 'edited_term' === current_action() ) {
			// Tag names are indexed with the doc: re-index its docs after a rename.
			$ids = get_objects_in_term( (int) $term_id, Taxonomies::TAG );
			foreach ( is_array( $ids ) ? $ids : array() as $id ) {
				$this->index_post( (int) $id );
			}
		}
	}

	/**
	 * Marks cached search results stale (once until the version is read).
	 */
	private function bump_version(): void {
		if ( $this->bumped ) {
			return;
		}
		$this->bumped = true;
		update_option( self::VERSION_OPTION, (string) ( (int) get_option( self::VERSION_OPTION, 1 ) + 1 ), true );
	}
}

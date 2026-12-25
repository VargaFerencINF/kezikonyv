<?php
/**
 * Page cache integration (W3 Total Cache and other page caches).
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Compat;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Settings\KbSettings;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps cached docs pages fresh.
 *
 * The docs pages are plain cacheable HTML: no nonce or per-visitor output
 * (the scripts fetch their nonce from GET /token), robots as a meta tag, so
 * W3 Total Cache can serve the docs root, KB homes, category and doc pages
 * from its page cache (also "Disk: Enhanced").
 *
 * What a page cache cannot know: every docs page shows the category tree
 * (sidebar, cards, counts), so a doc, a category, the order, a landing
 * page or a setting changes many pages, not only the saved one. After such
 * a change this service purges every docs URL once, at the end of the
 * request (at most once a minute; a change inside that minute is purged a
 * little later by a single cron event):
 *
 * - W3 Total Cache: w3tc_flush_url() per URL;
 * - WP Super Cache, WP Rocket, LiteSpeed Cache: their URL purge;
 * - anything else: action `fx_docs_purge_cache` with the URLs.
 *
 * A change of the docs base (parallel mode off) flushes the whole page
 * cache, since every docs address changes.
 */
final class PageCache implements Service {

	/**
	 * Option set by an upgrade: purge the docs pages on the next request.
	 */
	public const PENDING_OPTION = 'fx_docs_purge_pending';


	public const CRON_HOOK = 'fx_docs_purge_cache_later';
	private const LAST     = 'fx_docs_cache_purged';

	/**
	 * A purge is due at the end of the request.
	 *
	 * @var bool
	 */
	private bool $due = false;

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		// A version upgrade asked for a purge (Lifecycle::maybe_upgrade()).
		if ( get_option( self::PENDING_OPTION ) ) {
			delete_option( self::PENDING_OPTION );
			$this->mark();
		}
		add_action( 'fx_docs_tree_flushed', array( $this, 'mark' ) );
		add_action( 'fx_docs_landing_saved', array( $this, 'mark' ) );
		add_action( 'fx_docs_order_saved', array( $this, 'mark' ) );
		add_action( 'update_option_fx_docs_settings', array( $this, 'mark' ) );
		add_action( 'updated_term_meta', array( $this, 'on_term_meta' ), 10, 3 );
		add_action( 'added_term_meta', array( $this, 'on_term_meta' ), 10, 3 );
		add_action( 'fx_docs_base_changed', array( $this, 'flush_all' ) );
		add_action( 'fx_docs_doc_fixed', array( $this, 'purge_doc' ) );
		add_action( 'fx_docs_index_changed', array( $this, 'mark' ) );
		// Tags are not part of the category tree: a renamed or deleted tag
		// changes its archive and the tag chips of its docs.
		add_action( 'edited_term', array( $this, 'on_tag' ), 10, 3 );
		add_action( 'delete_term', array( $this, 'on_tag' ), 10, 3 );
		add_action( self::CRON_HOOK, array( $this, 'purge' ) );
		add_action( 'shutdown', array( $this, 'maybe_purge' ) );
	}

	/**
	 * Whether a page cache plugin we can purge is active.
	 */
	public static function available(): bool {
		return function_exists( 'w3tc_flush_url' ) || function_exists( 'wpsc_delete_url_cache' ) || function_exists( 'rocket_clean_files' ) || defined( 'LSCWP_V' ) || has_action( 'fx_docs_purge_cache' );
	}

	/**
	 * Purge after a tag was edited or deleted.
	 *
	 * @param int    $term_id  Term id.
	 * @param int    $tt_id    Term taxonomy id.
	 * @param string $taxonomy Taxonomy.
	 */
	public function on_tag( $term_id, $tt_id, $taxonomy ): void {
		if ( Taxonomies::TAG === $taxonomy ) {
			$this->mark();
		}
	}

	/**
	 * Marks the docs pages as changed.
	 */
	public function mark(): void {
		$this->due = true;
	}

	/**
	 * KB settings (header image, design, tabs) changed.
	 *
	 * @param int    $meta_id   Meta id.
	 * @param int    $object_id Term id.
	 * @param string $meta_key  Meta key.
	 */
	public function on_term_meta( $meta_id, $object_id, $meta_key ): void {
		if ( KbSettings::META_KEY === $meta_key ) {
			$this->mark();
		}
	}

	/**
	 * End of the request: purge now, or once a little later when a purge ran
	 * within the last minute (imports and bulk edits save many times).
	 */
	public function maybe_purge(): void {
		if ( ! $this->due || ! self::available() ) {
			return;
		}
		$this->due = false;

		if ( false !== get_transient( self::LAST ) ) {
			if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_schedule_single_event( time() + 90, self::CRON_HOOK );
			}
			return;
		}
		$this->purge();
	}

	/**
	 * Purges every docs URL from the page caches.
	 *
	 * @return int URLs purged.
	 */
	public function purge(): int {
		set_transient( self::LAST, time(), MINUTE_IN_SECONDS );

		/**
		 * Filters the docs URLs purged from the page cache after a change
		 * (return [] to turn the purge off).
		 *
		 * @param string[] $urls Docs root, KB homes, categories, tags, docs.
		 */
		$urls = array_values( array_unique( array_filter( (array) apply_filters( 'fx_docs_purge_urls', self::urls() ), 'is_string' ) ) );

		return $this->purge_urls( $urls );
	}

	/**
	 * One doc changed without a save (links fixed by the check): purge its page.
	 *
	 * @param int $doc_id Doc id.
	 */
	public function purge_doc( $doc_id ): void {
		$url = get_permalink( (int) $doc_id );
		if ( is_string( $url ) && '' !== $url && self::available() ) {
			$this->purge_urls( array( $url ) );
		}
	}

	/**
	 * Purges the given URLs from the page caches.
	 *
	 * @param string[] $urls URLs.
	 * @return int URLs purged.
	 */
	private function purge_urls( array $urls ): int {
		if ( array() === $urls ) {
			return 0;
		}

		foreach ( $urls as $url ) {
			if ( function_exists( 'w3tc_flush_url' ) ) {
				w3tc_flush_url( $url );
			}
			if ( function_exists( 'wpsc_delete_url_cache' ) ) {
				wpsc_delete_url_cache( $url );
			}
			if ( defined( 'LSCWP_V' ) ) {
				do_action( 'litespeed_purge_url', $url ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
			}
		}
		if ( function_exists( 'rocket_clean_files' ) ) {
			rocket_clean_files( $urls );
		}

		/**
		 * Fires after the docs URLs were purged (purge other caches / CDNs here).
		 *
		 * @param string[] $urls Purged URLs.
		 */
		do_action( 'fx_docs_purge_cache', $urls );

		return count( $urls );
	}

	/**
	 * Every docs address changed (new base): the whole page cache.
	 */
	public function flush_all(): void {
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( defined( 'LSCWP_V' ) ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
		}
		do_action( 'fx_docs_purge_cache', array() );
	}

	/**
	 * Docs root, KB homes, categories, tags and published docs.
	 *
	 * @return string[]
	 */
	public static function urls(): array {
		$urls = array();
		$root = get_post_type_archive_link( PostTypes::POST_TYPE );
		if ( is_string( $root ) && '' !== $root ) {
			$urls[] = $root;
		}

		foreach ( array( Taxonomies::KB, Taxonomies::CATEGORY, Taxonomies::TAG ) as $taxonomy ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$link = get_term_link( $term );
				if ( is_string( $link ) ) {
					$urls[] = $link;
				}
			}
		}

		$ids = get_posts(
			array(
				'post_type'        => PostTypes::POST_TYPE,
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		_prime_post_caches( array_map( 'intval', $ids ), true, true );
		foreach ( $ids as $id ) {
			$link = get_permalink( (int) $id );
			if ( is_string( $link ) ) {
				$urls[] = $link;
			}
		}

		return $urls;
	}
}

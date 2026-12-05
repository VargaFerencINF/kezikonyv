<?php
/**
 * `[link_from_postid id=N]` links of imported content.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Compat;

use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Import\Importer;
use Flexium\Docs\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The old site linked docs with `href="https://[link_from_postid id=N withHttp=true]"`
 * (N = post id on the old site). The BetterDocs import rewrites these to
 * permalinks; this is the safety net for content that still has them (docs
 * edited on the old site after the import, or pasted content).
 *
 * Runs on `the_content` before shortcodes: the optional scheme in front of
 * the shortcode is replaced too, so the result does not depend on what the
 * old plugin printed. Old id → doc through `_fx_docs_import_id`; an id with
 * no import record falls back to a local doc with that id. Unknown ids
 * become "#" (no broken "https://[…]" address in the page).
 */
final class LinkFromPostId implements Service {

	public const TAG = 'link_from_postid';

	private const PATTERN = '#(?:https?://)?\[link_from_postid\s+id=["\']?\s*(\d+)["\']?[^\]]*\]#i';

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Resolved ids of this request.
	 *
	 * @var array<int, string>
	 */
	private array $cache = array();

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Global settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'init' ), 20 );
	}

	/**
	 * Hooks the filter and the bare shortcode (unless other code owns the tag).
	 */
	public function init(): void {
		if ( ! $this->settings->get( 'betterdocs_shortcodes', true ) || shortcode_exists( self::TAG ) ) {
			return;
		}
		add_filter( 'the_content', array( $this, 'filter' ), 9 );
		add_shortcode( self::TAG, array( $this, 'shortcode' ) );
	}

	/**
	 * Replaces the links in content.
	 *
	 * @param string $content Content.
	 */
	public function filter( $content ): string {
		$content = (string) $content;
		if ( false === stripos( $content, '[' . self::TAG ) ) {
			return $content;
		}

		return (string) preg_replace_callback(
			self::PATTERN,
			fn( array $m ): string => esc_url( $this->url( (int) $m[1] ) ),
			$content
		);
	}

	/**
	 * The bare shortcode (outside post content, e.g. widgets).
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public function shortcode( $atts ): string {
		$id = is_array( $atts ) ? (int) trim( (string) ( $atts['id'] ?? '0' ) ) : 0;

		return esc_url( $this->url( $id ) );
	}

	/**
	 * New address of an old post id ('#' when unknown).
	 *
	 * @param int $old_id Old post id.
	 */
	public function url( int $old_id ): string {
		if ( $old_id <= 0 ) {
			return '#';
		}
		if ( isset( $this->cache[ $old_id ] ) ) {
			return $this->cache[ $old_id ];
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- per-request cache above; rare legacy content.
		$post_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s ORDER BY post_id DESC LIMIT 1",
				Importer::ID_META,
				'%:' . $wpdb->esc_like( (string) $old_id )
			)
		);
		if ( 0 === $post_id && '' === (string) get_post_meta( $old_id, Importer::ID_META, true ) && 'publish' === get_post_status( $old_id ) ) {
			$post_id = $old_id;
		}

		$url = $post_id > 0 ? (string) get_permalink( $post_id ) : '';
		$url = '' !== $url ? $url : '#';

		/**
		 * Filters the address a `[link_from_postid]` link points to.
		 *
		 * @param string $url    New address ('#' when unknown).
		 * @param int    $old_id Post id on the old site.
		 */
		$this->cache[ $old_id ] = (string) apply_filters( 'fx_docs_link_from_postid', $url, $old_id );

		return $this->cache[ $old_id ];
	}
}

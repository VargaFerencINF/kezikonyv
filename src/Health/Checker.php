<?php
/**
 * Link and content health check of the docs (D3, "mini SEO").
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Health;

use Flexium\Docs\Content\Meta;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Routing\Resolution;
use Flexium\Docs\Routing\Router;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Checks one doc and stores its findings in `_fx_docs_health` (list of
 * code, severity, detail, optional fix) with the time in
 * `_fx_docs_health_time`. No HTTP request is made: links to docs
 * addresses are resolved by the router, images are looked up in the
 * uploads folder.
 *
 * Severities: error (broken for readers), warning (works, but should be
 * fixed), notice (quality suggestion). Codes and texts: self::labels().
 */
final class Checker {

	public const META      = '_fx_docs_health';
	public const TIME_META = '_fx_docs_health_time';
	public const IGNORED   = '_fx_docs_health_ignored';
	public const LAST      = 'fx_docs_health_last';

	/**
	 * Router.
	 *
	 * @var Router
	 */
	private Router $router;

	/**
	 * Relations resolver.
	 *
	 * @var Relations
	 */
	private Relations $relations;

	/**
	 * Meta accessor.
	 *
	 * @var Meta
	 */
	private Meta $meta;

	/**
	 * Titles of the published docs per KB (duplicate check), lazily built.
	 *
	 * @var array<string, int>|null
	 */
	private ?array $titles = null;

	/**
	 * Constructor.
	 *
	 * @param Router    $router    Router.
	 * @param Relations $relations Relations resolver.
	 * @param Meta      $meta      Meta accessor.
	 */
	public function __construct( Router $router, Relations $relations, Meta $meta ) {
		$this->router    = $router;
		$this->relations = $relations;
		$this->meta      = $meta;
	}

	/**
	 * Labels of the finding codes: code => [severity, message].
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function labels(): array {
		return array(
			'link_broken'      => array( 'error', __( 'Link to a docs page that does not exist', 'flexium-docs' ) ),
			'link_redirect'    => array( 'warning', __( 'Link to an old or test address (redirects)', 'flexium-docs' ) ),
			'link_unpublished' => array( 'warning', __( 'Link to a doc that is not published', 'flexium-docs' ) ),
			'image_missing'    => array( 'error', __( 'Image file missing from the uploads folder', 'flexium-docs' ) ),
			'image_external'   => array( 'notice', __( 'Image loaded from another site', 'flexium-docs' ) ),
			'image_relative'   => array( 'error', __( 'Image with a relative address (does not load; use the media library)', 'flexium-docs' ) ),
			'image_alt'        => array( 'notice', __( 'Image without alternative text', 'flexium-docs' ) ),
			'shortcode_left'   => array( 'warning', __( 'Leftover BetterDocs shortcode in the text', 'flexium-docs' ) ),
			'heading_h1'       => array( 'warning', __( 'H1 heading inside the text (the page title is the H1)', 'flexium-docs' ) ),
			'heading_skip'     => array( 'notice', __( 'Skipped heading level', 'flexium-docs' ) ),
			'heading_empty'    => array( 'notice', __( 'Empty heading', 'flexium-docs' ) ),
			'no_category'      => array( 'warning', __( 'Doc without category', 'flexium-docs' ) ),
			'kb_mismatch'      => array( 'warning', __( 'Category belongs to another knowledge base', 'flexium-docs' ) ),
			'title_duplicate'  => array( 'warning', __( 'Another doc of the knowledge base has the same title', 'flexium-docs' ) ),
			'title_long'       => array( 'notice', __( 'Title longer than 70 characters (cut in search results)', 'flexium-docs' ) ),
			'no_description'   => array( 'notice', __( 'No description for search engines (Yoast or excerpt)', 'flexium-docs' ) ),
			'short_doc'        => array( 'notice', __( 'Very short doc (under 50 words)', 'flexium-docs' ) ),
		);
	}

	/**
	 * Findings of one doc.
	 *
	 * @param WP_Post $doc Doc.
	 * @return array<int, array{code: string, severity: string, detail: string, fix?: array{from: string, to: string}}>
	 */
	public function check( WP_Post $doc ): array {
		$content  = (string) $doc->post_content;
		$findings = array();
		$add      = static function ( string $code, string $detail = '', array $fix = array() ) use ( &$findings ): void {
			$finding = array(
				'code'     => $code,
				'severity' => self::labels()[ $code ][0] ?? 'notice',
				'detail'   => mb_substr( $detail, 0, 300, 'UTF-8' ),
			);
			if ( array() !== $fix ) {
				$finding['fix'] = $fix;
			}
			$findings[] = $finding;
		};

		// Links to docs addresses.
		$hosts = self::hosts();
		foreach ( self::attributes( $content, 'a', 'href' ) as $url ) {
			$path = self::internal_path( $url, $hosts );
			if ( null === $path ) {
				continue;
			}
			$resolution = $this->router->resolve_path( $path );
			if ( null === $resolution ) {
				continue;
			}
			if ( Resolution::REDIRECT === $resolution->type ) {
				$add(
					'link_redirect',
					$url . ' → ' . $resolution->redirect,
					array(
						'from' => $url,
						'to'   => self::keep_fragment( $url, $resolution->redirect ),
					)
				);
			} elseif ( ! $resolution->is_page() ) {
				$add( 'link_broken', $url );
			} elseif ( $resolution->target instanceof WP_Post && 'publish' !== $resolution->target->post_status ) {
				$add( 'link_unpublished', $url );
			}
		}

		// Images.
		$uploads = wp_get_upload_dir();
		foreach ( self::images( $content ) as $image ) {
			$src = $image['src'];
			if ( '' === $src || str_starts_with( $src, 'data:' ) ) {
				continue;
			}
			if ( null === $image['alt'] || '' === trim( (string) $image['alt'] ) ) {
				$add( 'image_alt', $src );
			}
			$file = self::upload_file( $src, $uploads );
			if ( null !== $file ) {
				if ( ! file_exists( $file ) ) {
					$add( 'image_missing', $src );
				}
			} elseif ( preg_match( '#^(https?:)?//#i', $src ) && null === self::internal_path( $src, $hosts ) ) {
				$add( 'image_external', $src );
			} elseif ( ! preg_match( '#^([a-z][a-z0-9+.-]*:|/)#i', $src ) ) {
				// `pictures/x.png`, `../img/x.png`: resolved against the page
				// address, so it never loads on a docs page. The fix points it
				// to the media library file of the same name, when there is
				// exactly one.
				$media = self::media_url( (string) wp_basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ) );
				$add(
					'image_relative',
					$src,
					'' !== $media ? array(
						'from' => $src,
						'to'   => $media,
					) : array()
				);
			}
		}

		// Leftover BetterDocs shortcodes.
		if ( preg_match_all( '/\[(betterdocs_[a-z_]+|link_from_postid)\b/i', $content, $m ) ) {
			$add( 'shortcode_left', implode( ', ', array_unique( array_map( 'strtolower', $m[1] ) ) ) );
		}

		// Headings.
		if ( preg_match_all( '#<h([1-6])\b[^>]*>(.*?)</h\1>#is', $content, $m, PREG_SET_ORDER ) ) {
			$last = 1;
			foreach ( $m as $heading ) {
				$level = (int) $heading[1];
				$text  = trim( wp_strip_all_tags( $heading[2] ) );
				if ( 1 === $level ) {
					$add( 'heading_h1', $text );
				} elseif ( $level > $last + 1 ) {
					$add( 'heading_skip', 'H' . $last . ' → H' . $level . ( '' !== $text ? ': ' . $text : '' ) );
				}
				if ( '' === $text ) {
					$add( 'heading_empty', 'H' . $level );
				}
				$last = max( 1, $level );
			}
		}

		// Place and SEO basics.
		if ( array() === wp_get_object_terms( $doc->ID, Taxonomies::CATEGORY, array( 'fields' => 'ids' ) ) ) {
			$add( 'no_category' );
		} else {
			// The doc's own KB differs from the KB of its URL category: the doc
			// is listed on that category page but opens under the other KB.
			$doc_kbs  = wp_get_object_terms( $doc->ID, Taxonomies::KB, array( 'fields' => 'ids' ) );
			$category = $this->relations->doc_url_category( $doc );
			$cat_kb   = null !== $category ? $this->relations->category_kb( $category, true ) : null;
			if ( is_array( $doc_kbs ) && array() !== $doc_kbs && null !== $cat_kb && ! in_array( $cat_kb->term_id, array_map( 'intval', $doc_kbs ), true ) ) {
				$add( 'kb_mismatch', $category->name . ' → ' . $cat_kb->name );
			}
		}
		$title = trim( wp_strip_all_tags( $doc->post_title ) );
		if ( mb_strlen( $title, 'UTF-8' ) > 70 ) {
			$add( 'title_long', $title );
		}
		if ( 'publish' === $doc->post_status && ( $this->titles()[ $this->title_key( $doc ) ] ?? 0 ) > 1 ) {
			$add( 'title_duplicate', $title );
		}
		$description = trim( (string) get_post_meta( $doc->ID, '_yoast_wpseo_metadesc', true ) . (string) get_post_meta( $doc->ID, 'rank_math_description', true ) . $doc->post_excerpt );
		if ( '' === $description ) {
			$add( 'no_description' );
		}
		$words = str_word_count( remove_accents( wp_strip_all_tags( strip_shortcodes( $content ) ) ) );
		if ( $words < 50 ) {
			/* translators: %d: number of words. */
			$add( 'short_doc', sprintf( _n( '%d word', '%d words', $words, 'flexium-docs' ), $words ) );
		}

		/**
		 * Filters the health findings of a doc.
		 *
		 * @param array<int, array<string, mixed>> $findings Findings: code, severity, detail, optional fix.
		 * @param WP_Post                          $doc      Doc.
		 */
		return array_values( (array) apply_filters( 'fx_docs_health_findings', $findings, $doc ) );
	}

	/**
	 * Checks a doc and stores the result.
	 *
	 * @param WP_Post $doc Doc.
	 * @return array<int, array<string, mixed>>
	 */
	public function run( WP_Post $doc ): array {
		$findings = $this->check( $doc );
		update_post_meta( $doc->ID, self::META, $findings );
		update_post_meta( $doc->ID, self::TIME_META, time() );

		return $findings;
	}

	/**
	 * Checks every doc (not trashed).
	 *
	 * @return array{docs: int, error: int, warning: int, notice: int}
	 */
	public function run_all(): array {
		$ids          = $this->doc_ids();
		$totals       = array(
			'docs'    => count( $ids ),
			'error'   => 0,
			'warning' => 0,
			'notice'  => 0,
		);
		$this->titles = null;
		foreach ( array_chunk( $ids, 100 ) as $chunk ) {
			_prime_post_caches( $chunk, true, true );
			foreach ( $chunk as $id ) {
				$doc = get_post( $id );
				if ( ! $doc instanceof WP_Post ) {
					continue;
				}
				foreach ( self::visible( $this->run( $doc ), $doc->ID ) as $finding ) {
					++$totals[ $finding['severity'] ];
				}
			}
		}
		update_option(
			self::LAST,
			array_merge( $totals, array( 'time' => time() ) ),
			false
		);

		return $totals;
	}

	/**
	 * Ids of the docs to check.
	 *
	 * @return int[]
	 */
	public function doc_ids(): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'        => PostTypes::POST_TYPE,
					'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'numberposts'      => -1,
					'fields'           => 'ids',
					'suppress_filters' => true,
					'orderby'          => 'ID',
					'order'            => 'ASC',
				)
			)
		);
	}

	/**
	 * Findings of a doc that are not ignored.
	 *
	 * @param array<int, array<string, mixed>> $findings Findings.
	 * @param int                              $doc_id   Doc id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function visible( array $findings, int $doc_id ): array {
		$ignored = array_flip( array_filter( self::ignored( $doc_id ), 'is_string' ) );
		// Only well-formed findings: a doc that was never checked has no meta
		// (get_post_meta() gives '', which must not reach the callback).
		$findings = array_filter( $findings, static fn( $f ): bool => is_array( $f ) && isset( $f['code'], $f['severity'] ) );

		return array_values( array_filter( $findings, static fn( array $f ): bool => ! isset( $ignored[ self::key( $f ) ] ) ) );
	}

	/**
	 * Stored findings of a doc that are not ignored; [] when the doc was not
	 * checked yet.
	 *
	 * @param int $doc_id Doc id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function stored( int $doc_id ): array {
		$findings = get_post_meta( $doc_id, self::META, true );

		return self::visible( is_array( $findings ) ? $findings : array(), $doc_id );
	}

	/**
	 * Ignored finding keys of a doc ([] when none).
	 *
	 * @param int $doc_id Doc id.
	 * @return string[]
	 */
	public static function ignored( int $doc_id ): array {
		$keys = get_post_meta( $doc_id, self::IGNORED, true );

		return is_array( $keys ) ? array_values( array_filter( $keys, static fn( $k ): bool => is_string( $k ) && '' !== $k ) ) : array();
	}

	/**
	 * Stable key of a finding (for "ignore").
	 *
	 * @param array<string, mixed> $finding Finding.
	 */
	public static function key( array $finding ): string {
		return (string) ( $finding['code'] ?? '' ) . ':' . substr( md5( (string) ( $finding['detail'] ?? '' ) ), 0, 10 );
	}

	/**
	 * Rewrites the redirecting links of a doc to their canonical address
	 * (modification date kept, like the link rewrite of the importer).
	 *
	 * @param WP_Post $doc Doc.
	 * @return int Links and image addresses rewritten.
	 */
	public function fix( WP_Post $doc ): int {
		global $wpdb;

		$content = (string) $doc->post_content;
		$count   = 0;
		// Findings the user chose to ignore stay as they are.
		foreach ( self::visible( $this->check( $doc ), (int) $doc->ID ) as $finding ) {
			if ( empty( $finding['fix'] ) ) {
				continue;
			}
			// The attribute value is compared decoded (attributes()): match the
			// raw form too (&amp; and other entities in the HTML).
			$raw     = (string) $finding['fix']['from'];
			$forms   = array_unique( array( $raw, esc_attr( $raw ), str_replace( '&', '&amp;', $raw ), str_replace( '&', '&#038;', $raw ) ) );
			$from    = implode( '|', array_map( static fn( string $f ): string => preg_quote( $f, '#' ), $forms ) );
			$content = (string) preg_replace_callback(
				'#((?:href|src)\s*=\s*["\'])(?:' . $from . ')(["\'])#i',
				static function ( array $m ) use ( $finding, &$count ): string {
					++$count;
					return $m[1] . esc_url( (string) $finding['fix']['to'] ) . $m[2];
				},
				$content
			);
		}
		if ( $count > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- keeps the modification date.
			$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $doc->ID ) );
			clean_post_cache( $doc->ID );
			$fresh = get_post( $doc->ID );
			if ( $fresh instanceof WP_Post ) {
				$this->run( $fresh );
			}

			/**
			 * Fires after the links of a doc were rewritten by the check
			 * (the page cache of the doc is purged on it).
			 *
			 * @param int $doc_id Doc id.
			 * @param int $count  Links and image addresses rewritten.
			 */
			do_action( 'fx_docs_doc_fixed', $doc->ID, $count );
		}

		return $count;
	}

	/**
	 * Category findings (computed live): empty categories, categories
	 * without icon.
	 *
	 * @return array<int, array{term: WP_Term, code: string}>
	 */
	public function categories(): array {
		$out   = array();
		$terms = get_terms(
			array(
				'taxonomy'   => Taxonomies::CATEGORY,
				'hide_empty' => false,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( ! $term instanceof WP_Term ) {
				continue;
			}
			$node = fx_docs()->tree()->node( (int) $term->term_id );
			if ( 0 === (int) ( $node['total'] ?? 0 ) ) {
				$out[] = array(
					'term' => $term,
					'code' => 'category_empty',
				);
			}
			if ( 0 === (int) $term->parent && 0 === $this->meta->category_icon_id( (int) $term->term_id ) && '' === $this->meta->category_icon( (int) $term->term_id ) ) {
				$out[] = array(
					'term' => $term,
					'code' => 'category_icon',
				);
			}
		}

		return $out;
	}

	/**
	 * Duplicate-title map: "kb|title" => count of published docs.
	 *
	 * @return array<string, int>
	 */
	private function titles(): array {
		if ( null === $this->titles ) {
			$this->titles = array();
			$ids          = get_posts(
				array(
					'post_type'        => PostTypes::POST_TYPE,
					'post_status'      => 'publish',
					'numberposts'      => -1,
					'suppress_filters' => true,
				)
			);
			foreach ( $ids as $post ) {
				$key                  = $this->title_key( $post );
				$this->titles[ $key ] = ( $this->titles[ $key ] ?? 0 ) + 1;
			}
		}

		return $this->titles;
	}

	/**
	 * Key of the duplicate-title map.
	 *
	 * @param WP_Post $doc Doc.
	 */
	private function title_key( WP_Post $doc ): string {
		$kb = $this->relations->doc_url_kb( $doc );

		return ( null !== $kb ? $kb->term_id : 0 ) . '|' . mb_strtolower( trim( wp_strip_all_tags( $doc->post_title ) ), 'UTF-8' );
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------
	 */

	/**
	 * Hosts that count as this site (home and site URL, with and without www).
	 *
	 * @return string[]
	 */
	public static function hosts(): array {
		$hosts = array( (string) wp_parse_url( home_url(), PHP_URL_HOST ), (string) wp_parse_url( site_url(), PHP_URL_HOST ) );

		/**
		 * Filters the hosts whose links count as links to this site (old domains).
		 *
		 * @param string[] $hosts Hosts.
		 */
		return array_values( array_unique( array_filter( (array) apply_filters( 'fx_docs_health_hosts', $hosts ) ) ) );
	}

	/**
	 * Path of an internal link (null for external, anchor or mailto links).
	 *
	 * @param string   $url   Link.
	 * @param string[] $hosts Hosts that count as this site.
	 */
	public static function internal_path( string $url, array $hosts ): ?string {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['path'] ) ) {
			return null;
		}
		if ( isset( $parts['scheme'] ) && ! in_array( strtolower( (string) $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return null;
		}
		if ( isset( $parts['host'] ) ) {
			$host = strtolower( (string) $parts['host'] );
			$ok   = false;
			foreach ( $hosts as $allowed ) {
				$allowed = strtolower( (string) $allowed );
				$ok      = $ok || $host === $allowed || 'www.' . $allowed === $host || 'www.' . $host === $allowed;
			}
			if ( ! $ok ) {
				return null;
			}
		} elseif ( ! str_starts_with( (string) $parts['path'], '/' ) ) {
			return null;
		}

		return (string) $parts['path'];
	}

	/**
	 * Values of one attribute of the given tags.
	 *
	 * @param string $html HTML.
	 * @param string $tag  Tag name.
	 * @param string $attr Attribute.
	 * @return string[]
	 */
	public static function attributes( string $html, string $tag, string $attr ): array {
		if ( ! preg_match_all( '#<' . $tag . '\b[^>]*\s' . $attr . '\s*=\s*(["\'])(.*?)\1#is', $html, $m ) ) {
			return array();
		}

		return array_values( array_unique( array_map( static fn( string $v ): string => html_entity_decode( trim( $v ), ENT_QUOTES ), $m[2] ) ) );
	}

	/**
	 * Images of the content: src and alt (null when the attribute is missing).
	 *
	 * @param string $html HTML.
	 * @return array<int, array{src: string, alt: ?string}>
	 */
	public static function images( string $html ): array {
		if ( ! preg_match_all( '#<img\b[^>]*>#is', $html, $tags ) ) {
			return array();
		}
		$out = array();
		foreach ( $tags[0] as $tag ) {
			$src   = preg_match( '#\ssrc\s*=\s*(["\'])(.*?)\1#is', $tag, $s ) ? html_entity_decode( trim( $s[2] ), ENT_QUOTES ) : '';
			$alt   = preg_match( '#\salt\s*=\s*(["\'])(.*?)\1#is', $tag, $a ) ? html_entity_decode( $a[2], ENT_QUOTES ) : null;
			$out[] = array(
				'src' => $src,
				'alt' => $alt,
			);
		}

		return $out;
	}

	/**
	 * URL of the only media library file with this file name ('' when there
	 * is none or more than one).
	 *
	 * @param string $name File name, e.g. `buttUndo.png`.
	 */
	public static function media_url( string $name ): string {
		global $wpdb;
		static $cache = array();

		if ( '' === $name || ! preg_match( '#^[^/\\\\]+\.(png|jpe?g|gif|webp|svg)$#i', $name ) ) {
			return '';
		}
		if ( ! isset( $cache[ $name ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cached per request; health runs only.
			$ids            = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND ( meta_value = %s OR meta_value LIKE %s ) LIMIT 2", $name, '%/' . $wpdb->esc_like( $name ) ) );
			$cache[ $name ] = 1 === count( $ids ) ? (string) wp_get_attachment_url( (int) $ids[0] ) : '';
		}

		return $cache[ $name ];
	}

	/**
	 * Local file of an uploads URL of this site (null if the URL is not in uploads).
	 *
	 * @param string               $src     Image URL.
	 * @param array<string, mixed> $uploads wp_get_upload_dir().
	 */
	public static function upload_file( string $src, array $uploads ): ?string {
		$path = (string) wp_parse_url( $src, PHP_URL_PATH );
		$base = (string) wp_parse_url( (string) $uploads['baseurl'], PHP_URL_PATH );
		$host = wp_parse_url( $src, PHP_URL_HOST );
		if ( '' === $path || '' === $base || ! str_starts_with( $path, trailingslashit( $base ) ) ) {
			return null;
		}
		if ( null !== $host && null === self::internal_path( $src, self::hosts() ) ) {
			return null;
		}

		$relative = rawurldecode( substr( $path, strlen( trailingslashit( $base ) ) ) );
		// No way out of the uploads folder ("../", also URL-encoded) and no NUL bytes.
		if ( str_contains( $relative, "\0" ) || in_array( '..', explode( '/', str_replace( '\\', '/', $relative ) ), true ) ) {
			return null;
		}

		return trailingslashit( (string) $uploads['basedir'] ) . $relative;
	}

	/**
	 * Redirect target with the ?query and #fragment of the original link kept.
	 *
	 * @param string $url    Original link.
	 * @param string $target Canonical address.
	 */
	private static function keep_fragment( string $url, string $target ): string {
		$query    = (string) wp_parse_url( $url, PHP_URL_QUERY );
		$fragment = (string) wp_parse_url( $url, PHP_URL_FRAGMENT );
		if ( '' !== $query && ! str_contains( $target, '?' ) ) {
			$hash   = strpos( $target, '#' );
			$target = false === $hash ? $target . '?' . $query : substr( $target, 0, $hash ) . '?' . $query . substr( $target, $hash );
		}

		return '' !== $fragment && ! str_contains( $target, '#' ) ? $target . '#' . $fragment : $target;
	}
}

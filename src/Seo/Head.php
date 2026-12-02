<?php
/**
 * Own SEO head output of the docs pages.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Seo;

use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Settings\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Robots (category / tag settings, search) always. When no SEO plugin is
 * active and `seo_output` is on, also: document title "{page} | {KB} |
 * {site}", meta description, canonical of the archives (core prints the
 * doc canonical), Open Graph / Twitter card and the JSON-LD graph.
 * With Yoast SEO or Rank Math the plugin keeps all of that (see
 * Seo\Integrations).
 */
final class Head implements Service {

	/**
	 * Page context.
	 *
	 * @var Context
	 */
	private Context $context;

	/**
	 * JSON-LD builder.
	 *
	 * @var Schema
	 */
	private Schema $schema;

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Context  $context  Page context.
	 * @param Schema   $schema   JSON-LD builder.
	 * @param Settings $settings Global settings.
	 */
	public function __construct( Context $context, Schema $schema, Settings $settings ) {
		$this->context  = $context;
		$this->schema   = $schema;
		$this->settings = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'wp_robots', array( $this, 'robots' ), 20 );
		add_filter( 'document_title_parts', array( $this, 'title_parts' ), 20 );
		add_filter( 'document_title_separator', array( $this, 'separator' ), 20 );
		add_action( 'wp_head', array( $this, 'head' ), 5 );
	}

	/**
	 * Whether this plugin prints the SEO tags (no SEO plugin, setting on).
	 */
	public function enabled(): bool {
		$enabled = (bool) $this->settings->get( 'seo_output', true ) && '' === self::seo_plugin();

		/**
		 * Filters whether Flexium Docs prints its own SEO tags (title parts,
		 * description, canonical, Open Graph, JSON-LD).
		 *
		 * @param bool   $enabled Default: setting on and no SEO plugin.
		 * @param string $plugin  Detected SEO plugin: yoast, rankmath or ''.
		 */
		return (bool) apply_filters( 'fx_docs_seo_output', $enabled, self::seo_plugin() );
	}

	/**
	 * Active SEO plugin: yoast, rankmath or ''.
	 */
	public static function seo_plugin(): string {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( class_exists( '\\RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			return 'rankmath';
		}

		return '';
	}

	/**
	 * Core robots: noindex,follow where the page may not be indexed.
	 *
	 * @param array<string, bool|string> $robots Directives.
	 * @return array<string, bool|string>
	 */
	public function robots( array $robots ): array {
		if ( '' !== $this->context->type() && ! $this->context->indexable() ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['index'] );
		}

		return $robots;
	}

	/**
	 * "{page} | {KB} | {site}".
	 *
	 * @param array<string, string> $parts Core title parts.
	 * @return array<string, string>
	 */
	public function title_parts( $parts ): array {
		if ( '' === $this->context->type() || ! $this->enabled() ) {
			return (array) $parts;
		}

		return $this->context->title_parts();
	}

	/**
	 * Title separator on docs pages.
	 *
	 * @param string $separator Core separator.
	 */
	public function separator( $separator ): string {
		if ( '' === $this->context->type() || ! $this->enabled() ) {
			return (string) $separator;
		}

		return $this->context->separator();
	}

	/**
	 * Description, canonical, Open Graph, JSON-LD.
	 */
	public function head(): void {
		$type = $this->context->type();
		if ( '' === $type || ! $this->enabled() ) {
			return;
		}

		$url         = $this->context->url();
		$description = $this->context->description();
		$title       = $this->context->name();
		$object      = $this->context->object();

		echo "\n<!-- Flexium Docs SEO -->\n";
		if ( '' !== $description ) {
			printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $description ) );
		}

		// Core prints the canonical of singular pages (rel_canonical); archives get ours.
		if ( '' !== $url && 'single' !== $type && $this->context->indexable() ) {
			printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $url ) );
		}

		if ( '' !== $url && $this->context->indexable() ) {
			$tags  = array(
				'og:locale'      => get_locale(),
				'og:type'        => 'single' === $type ? 'article' : 'website',
				'og:title'       => $title,
				'og:description' => $description,
				'og:url'         => $url,
				'og:site_name'   => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			);
			$image = $object instanceof WP_Post ? $this->schema->doc_image( $object ) : '';
			$image = '' !== $image ? $image : $this->schema->kb_image();
			if ( '' !== $image ) {
				$tags['og:image'] = $image;
			}
			if ( $object instanceof WP_Post ) {
				$tags['article:modified_time'] = get_post_modified_time( 'c', true, $object );
			}

			/**
			 * Filters the Open Graph tags of a docs page.
			 *
			 * @param array<string, string> $tags Property => content ('' = skipped).
			 * @param string                $type Page type.
			 */
			$tags = (array) apply_filters( 'fx_docs_seo_open_graph', $tags, $type );
			foreach ( $tags as $property => $content ) {
				if ( '' !== (string) $content ) {
					printf( '<meta property="%s" content="%s" />' . "\n", esc_attr( (string) $property ), esc_attr( (string) $content ) );
				}
			}
			printf( '<meta name="twitter:card" content="%s" />' . "\n", isset( $tags['og:image'] ) && '' !== $tags['og:image'] ? 'summary_large_image' : 'summary' );
		}

		$graph = $this->schema->graph();
		if ( array() !== $graph ) {
			echo '<script type="application/ld+json">' . wp_json_encode( $graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n";
		}
		echo "<!-- / Flexium Docs SEO -->\n";
	}
}

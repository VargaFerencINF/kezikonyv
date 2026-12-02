<?php
/**
 * Native shortcodes.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Front;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Templates\Loader;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Docs components for any page or post, rendered through the same template
 * parts as the docs templates:
 *
 * - [fx_docs_search kb="" placeholder=""]
 * - [fx_docs_category_grid kb="" terms="" columns="3" show_count="true" show_icon="true" nested="true" show_docs="true" limit="" title_tag="h3"]
 * - [fx_docs_category_list kb="" terms="" show_count="true" nested="true"]
 * - [fx_docs_popular kb="" limit="5" title=""]
 * - [fx_docs_feedback doc="" vote="true" help="true"]
 *
 * Every output is wrapped in `.fx-docs.fx-docs-embed` so the design CSS
 * applies; the needed assets are enqueued in the head when the queried post
 * contains the shortcode, otherwise while it renders (footer).
 */
final class Shortcodes implements Service {

	/**
	 * Shortcode tag => component kind (assets).
	 */
	public const TAGS = array(
		'fx_docs_search'        => 'search',
		'fx_docs_category_grid' => 'grid',
		'fx_docs_category_list' => 'list',
		'fx_docs_popular'       => 'popular',
		'fx_docs_feedback'      => 'feedback',
	);

	/**
	 * View data.
	 *
	 * @var View
	 */
	private View $view;

	/**
	 * Template loader (assets).
	 *
	 * @var Loader
	 */
	private Loader $loader;

	/**
	 * Extra tag => kind pairs (compatibility aliases).
	 *
	 * @var array<string, string>
	 */
	private array $aliases = array();

	/**
	 * Constructor.
	 *
	 * @param View   $view   View data.
	 * @param Loader $loader Template loader.
	 */
	public function __construct( View $view, Loader $loader ) {
		$this->view   = $view;
		$this->loader = $loader;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_shortcode( 'fx_docs_search', array( $this, 'search' ) );
		add_shortcode( 'fx_docs_category_grid', array( $this, 'category_grid' ) );
		add_shortcode( 'fx_docs_category_list', array( $this, 'category_list' ) );
		add_shortcode( 'fx_docs_popular', array( $this, 'popular' ) );
		add_shortcode( 'fx_docs_feedback', array( $this, 'feedback' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_for_queried_post' ), 20 );
	}

	/**
	 * Registers an alias tag for asset detection (used by the BetterDocs
	 * compatibility layer).
	 *
	 * @param string $tag  Shortcode tag.
	 * @param string $kind Component kind.
	 */
	public function add_alias( string $tag, string $kind ): void {
		$this->aliases[ $tag ] = $kind;
	}

	/*
	 * ------------------------------------------------------------------
	 * Shortcodes
	 * ------------------------------------------------------------------
	 */

	/**
	 * [fx_docs_search kb="" placeholder=""]: the search bar with live
	 * results. Without `kb` it searches the current KB on docs pages and
	 * every KB elsewhere.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public function search( $atts ): string {
		$atts = shortcode_atts(
			array(
				'kb'          => '',
				'placeholder' => '',
			),
			(array) $atts,
			'fx_docs_search'
		);

		$args = array( 'kb' => $this->kb( (string) $atts['kb'] ) ?? $this->view->current_kb() );
		if ( '' !== trim( (string) $atts['placeholder'] ) ) {
			$args['placeholder'] = sanitize_text_field( (string) $atts['placeholder'] );
		}

		return $this->wrap( 'search', 'search', array( $args ) );
	}

	/**
	 * [fx_docs_category_grid]: category cards like the KB landing page.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public function category_grid( $atts ): string {
		$atts = shortcode_atts(
			array(
				'kb'         => '',
				'terms'      => '',
				'columns'    => '3',
				'show_count' => 'true',
				'show_icon'  => 'true',
				'nested'     => 'true',
				'show_docs'  => 'true',
				'limit'      => '',
				'title_tag'  => 'h3',
				'orderby'    => '',
				'order'      => 'asc',
			),
			(array) $atts,
			'fx_docs_category_grid'
		);

		$kb    = $this->kb( (string) $atts['kb'] ) ?? $this->view->current_kb();
		$limit = '' === trim( (string) $atts['limit'] ) ? (int) ( $this->view->kb_settings( $kb )['docs_per_card'] ?? 0 ) : max( 0, (int) $atts['limit'] );

		return $this->wrap(
			'grid',
			'category-grid',
			array(
				array(
					'nodes'      => $this->sort( $this->view->nodes( $kb, (string) $atts['terms'] ), (string) $atts['orderby'], (string) $atts['order'] ),
					'columns'    => (int) $atts['columns'],
					'limit'      => $limit,
					'title_tag'  => (string) $atts['title_tag'],
					'show_icon'  => self::bool( $atts['show_icon'] ),
					'show_count' => self::bool( $atts['show_count'] ),
					'nested'     => self::bool( $atts['nested'] ),
					'show_docs'  => self::bool( $atts['show_docs'] ),
				),
			)
		);
	}

	/**
	 * [fx_docs_category_list]: categories as a link list.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public function category_list( $atts ): string {
		$atts = shortcode_atts(
			array(
				'kb'         => '',
				'terms'      => '',
				'show_count' => 'true',
				'nested'     => 'true',
				'orderby'    => '',
				'order'      => 'asc',
			),
			(array) $atts,
			'fx_docs_category_list'
		);

		$kb = $this->kb( (string) $atts['kb'] ) ?? $this->view->current_kb();

		return $this->wrap(
			'list',
			'category-list',
			array(
				array(
					'nodes'      => $this->sort( $this->view->nodes( $kb, (string) $atts['terms'] ), (string) $atts['orderby'], (string) $atts['order'] ),
					'show_count' => self::bool( $atts['show_count'] ),
					'nested'     => self::bool( $atts['nested'] ),
					'label'      => null !== $kb ? $kb->name : __( 'Categories', 'flexium-docs' ),
				),
			)
		);
	}

	/**
	 * [fx_docs_popular kb="" limit="5" title=""]: popular docs.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public function popular( $atts ): string {
		$atts = shortcode_atts(
			array(
				'kb'    => '',
				'limit' => '5',
				'title' => '',
			),
			(array) $atts,
			'fx_docs_popular'
		);

		$kb      = $this->kb( (string) $atts['kb'] ) ?? $this->view->current_kb();
		$current = get_queried_object();
		$docs    = $this->view->popular( $kb, max( 1, (int) $atts['limit'] ), $current instanceof WP_Post ? $current->ID : 0 );
		if ( array() === $docs ) {
			return '';
		}

		$title = '' !== trim( (string) $atts['title'] ) ? sanitize_text_field( (string) $atts['title'] ) : __( 'Popular docs', 'flexium-docs' );

		return $this->wrap(
			'popular',
			'related',
			array(
				array(
					'docs'  => $docs,
					'title' => $title,
					'id'    => wp_unique_id( 'fx-docs-pop-' ),
					'slot'  => 'popular-docs',
				),
			)
		);
	}

	/**
	 * [fx_docs_feedback doc="" vote="true" help="true"]: the "Was this
	 * helpful?" vote and / or the help form of a doc (default: the current
	 * doc). Empty on the doc's own page, which shows them already.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public function feedback( $atts ): string {
		$atts = shortcode_atts(
			array(
				'doc'  => '',
				'vote' => 'true',
				'help' => 'true',
			),
			(array) $atts,
			'fx_docs_feedback'
		);

		$current = get_queried_object();
		$doc     = '' !== trim( (string) $atts['doc'] ) ? get_post( (int) $atts['doc'] ) : ( $current instanceof WP_Post ? $current : null );
		if ( ! $doc instanceof WP_Post || PostTypes::POST_TYPE !== $doc->post_type || 'publish' !== $doc->post_status ) {
			return '';
		}

		$own_page = is_singular( PostTypes::POST_TYPE ) && $current instanceof WP_Post && $current->ID === $doc->ID;
		$kb       = fx_docs_get_doc_kb( $doc );
		$parts    = array();
		if ( self::bool( $atts['vote'] ) && $this->view->component( 'feedback', $kb ) && ! $own_page ) {
			$parts['helpful'] = array( 'doc' => $doc );
		}
		if ( self::bool( $atts['help'] ) && $this->view->component( 'help_form', $kb ) && ! $own_page ) {
			$parts['help-form'] = array( 'doc' => $doc );
		}
		if ( array() === $parts ) {
			return '';
		}

		$this->loader->enqueue_embed( 'feedback' );

		ob_start();
		foreach ( $parts as $part => $args ) {
			fx_docs_get_template_part( $part, $args );
		}

		return '<div class="fx-docs fx-docs-doc fx-docs-embed fx-docs-embed--feedback"><div class="fxa-after">' . ob_get_clean() . '</div></div>';
	}

	/*
	 * ------------------------------------------------------------------
	 * Assets
	 * ------------------------------------------------------------------
	 */

	/**
	 * Enqueues the assets of the shortcodes in the queried post's content,
	 * so the styles reach the head (no flash of unstyled content).
	 */
	public function enqueue_for_queried_post(): void {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		foreach ( $this->kinds_in( (string) $post->post_content ) as $kind ) {
			$this->loader->enqueue_embed( $kind );
		}
	}

	/**
	 * Component kinds of the docs shortcodes in a text.
	 *
	 * @param string $content Content.
	 * @return string[]
	 */
	public function kinds_in( string $content ): array {
		if ( ! str_contains( $content, '[' ) ) {
			return array();
		}

		$kinds = array();
		foreach ( array_merge( self::TAGS, $this->aliases ) as $tag => $kind ) {
			if ( has_shortcode( $content, $tag ) ) {
				$kinds[ $kind ] = true;
			}
		}

		return array_keys( $kinds );
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------
	 */

	/**
	 * Renders one template part in the embed wrapper.
	 *
	 * @param string                           $kind Component kind.
	 * @param string                           $part Template part.
	 * @param array<int, array<string, mixed>> $args Part arguments (one entry).
	 */
	private function wrap( string $kind, string $part, array $args ): string {
		$this->loader->enqueue_embed( $kind );

		$classes = array(
			'search'  => 'fx-docs fx-docs-embed fx-docs-embed--search',
			'grid'    => 'fx-docs fx-docs-embed fx-docs-embed--grid',
			'list'    => 'fx-docs fx-docs-cat fx-docs-embed fx-docs-embed--list',
			'popular' => 'fx-docs fx-docs-doc fx-docs-embed fx-docs-embed--popular',
		);

		ob_start();
		fx_docs_get_template_part( $part, $args[0] ?? array() );
		$html = trim( (string) ob_get_clean() );
		if ( '' === $html ) {
			return '';
		}

		if ( 'search' === $kind ) {
			$html = '<div class="fx-docs-sc">' . $html . '</div>';
		}

		/**
		 * Filters the HTML of a docs shortcode.
		 *
		 * @param string               $html HTML (inside the wrapper).
		 * @param string               $kind search, grid, list or popular.
		 * @param array<string, mixed> $args Template part arguments.
		 */
		$html = (string) apply_filters( 'fx_docs_shortcode_html', $html, $kind, $args[0] ?? array() );

		return '<div class="' . esc_attr( $classes[ $kind ] ?? 'fx-docs fx-docs-embed' ) . '">' . $html . '</div>';
	}

	/**
	 * KB from a slug or id ('' = none).
	 *
	 * @param string $value Slug or id.
	 */
	private function kb( string $value ): ?WP_Term {
		$value = trim( $value );
		if ( '' === $value ) {
			return null;
		}

		$term = ctype_digit( $value ) ? get_term( (int) $value, Taxonomies::KB ) : get_term_by( 'slug', sanitize_title( $value ), Taxonomies::KB );

		return $term instanceof WP_Term ? $term : null;
	}

	/**
	 * Sorts tree nodes ('' keeps the tree / given order).
	 *
	 * @param array<int, array<string, mixed>> $nodes   Nodes.
	 * @param string                           $orderby name, slug, id, count or '' (tree order).
	 * @param string                           $order   asc or desc.
	 * @return array<int, array<string, mixed>>
	 */
	private function sort( array $nodes, string $orderby, string $order ): array {
		$keys = array(
			'name'  => 'name',
			'title' => 'name',
			'slug'  => 'slug',
			'id'    => 'id',
			'count' => 'total',
		);
		$key  = $keys[ strtolower( trim( $orderby ) ) ] ?? '';
		if ( '' !== $key ) {
			usort(
				$nodes,
				static fn( array $a, array $b ): int => 'name' === $key ? strcoll( remove_accents( (string) $a[ $key ] ), remove_accents( (string) $b[ $key ] ) ) : $a[ $key ] <=> $b[ $key ]
			);
		}

		return 'desc' === strtolower( trim( $order ) ) ? array_reverse( $nodes ) : $nodes;
	}

	/**
	 * Shortcode boolean: true, 1, yes, on (anything else is false).
	 *
	 * @param mixed $value Attribute value.
	 */
	public static function bool( $value ): bool {
		return in_array( strtolower( trim( (string) $value ) ), array( 'true', '1', 'yes', 'on' ), true );
	}
}

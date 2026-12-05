<?php
/**
 * BetterDocs shortcode aliases.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Compat;

use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Front\Shortcodes;
use Flexium\Docs\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders BetterDocs shortcodes that imported content may still contain
 * through the native shortcodes, so no raw `[betterdocs_…]` text shows up.
 * Discovery found none in the public content of the old site; this is the
 * safety net for drafts, private posts and widgets.
 *
 * Active only outside parallel mode (never next to BetterDocs), when the
 * `betterdocs_shortcodes` setting is on and the tag is not taken by other
 * code. Unknown attributes are logged once per request when WP_DEBUG is on.
 */
final class BetterDocsShortcodes implements Service {

	/**
	 * BetterDocs tag => native shortcode method, component kind, attribute
	 * map (BetterDocs name => native name), attributes that are accepted
	 * but have no equivalent (layout / styling options), forced attributes.
	 */
	private const MAP = array(
		'betterdocs_search_form'      => array(
			'method' => 'search',
			'kind'   => 'search',
			'attrs'  => array(
				'placeholder' => 'placeholder',
				'kb_slug'     => 'kb',
			),
			'ignore' => array( 'heading', 'subheading', 'heading_tag', 'subheading_tag', 'enable_heading', 'category_search', 'search_button', 'search_button_text', 'popular_search', 'popular_search_title', 'number_of_docs', 'number_of_faqs', 'enable_faq_search', 'enable_docs_search', 'layout', 'multiple_knowledge_base' ),
			'force'  => array(),
		),
		'betterdocs_category_grid'    => array(
			'method' => 'category_grid',
			'kind'   => 'grid',
			'attrs'  => array(
				'terms'              => 'terms',
				'column'             => 'columns',
				'columns'            => 'columns',
				'show_count'         => 'show_count',
				'show_icon'          => 'show_icon',
				'nested_subcategory' => 'nested',
				'posts_per_page'     => 'limit',
				'kb_slug'            => 'kb',
				'title_tag'          => 'title_tag',
				'orderby'            => 'orderby',
				'order'              => 'order',
			),
			'ignore' => array( 'multiple_knowledge_base', 'masonry', 'sidebar_list', 'disable_customizer_style', 'layout_type', 'posts_orderby', 'posts_order', 'terms_orderby', 'terms_order', 'explore_more_link', 'count_text', 'count_text_singular' ),
			'force'  => array(),
		),
		'betterdocs_category_box'     => array(
			'method' => 'category_grid',
			'kind'   => 'grid',
			'attrs'  => array(
				'terms'      => 'terms',
				'column'     => 'columns',
				'columns'    => 'columns',
				'show_count' => 'show_count',
				'show_icon'  => 'show_icon',
				'kb_slug'    => 'kb',
				'title_tag'  => 'title_tag',
				'orderby'    => 'orderby',
				'order'      => 'order',
			),
			'ignore' => array( 'multiple_knowledge_base', 'disable_customizer_style', 'layout_type', 'border_bottom', 'terms_orderby', 'terms_order', 'count_text', 'count_text_singular', 'show_description' ),
			'force'  => array( 'show_docs' => 'false' ),
		),
		'betterdocs_category_list'    => array(
			'method' => 'category_list',
			'kind'   => 'list',
			'attrs'  => array(
				'terms'              => 'terms',
				'show_count'         => 'show_count',
				'nested_subcategory' => 'nested',
				'kb_slug'            => 'kb',
				'orderby'            => 'orderby',
				'order'              => 'order',
			),
			'ignore' => array( 'multiple_knowledge_base', 'disable_customizer_style', 'posts_per_page', 'title_tag', 'terms_orderby', 'terms_order' ),
			'force'  => array(),
		),
		'betterdocs_popular_articles' => array(
			'method' => 'popular',
			'kind'   => 'popular',
			'attrs'  => array(
				'post_per_page'  => 'limit',
				'posts_per_page' => 'limit',
				'title'          => 'title',
				'kb_slug'        => 'kb',
			),
			'ignore' => array( 'multiple_knowledge_base', 'title_tag', 'orderby', 'order', 'layout' ),
			'force'  => array(),
		),
		'betterdocs_feedback_form'    => array(
			'method' => 'feedback',
			'kind'   => 'feedback',
			'attrs'  => array(),
			'ignore' => array( 'title', 'button_text' ),
			'force'  => array(
				'vote' => 'false',
				'help' => 'true',
			),
		),
	);

	/**
	 * Native shortcodes.
	 *
	 * @var Shortcodes
	 */
	private Shortcodes $shortcodes;

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Unknown attributes already logged in this request.
	 *
	 * @var array<string, bool>
	 */
	private array $logged = array();

	/**
	 * Constructor.
	 *
	 * @param Shortcodes $shortcodes Native shortcodes.
	 * @param Settings   $settings   Global settings.
	 */
	public function __construct( Shortcodes $shortcodes, Settings $settings ) {
		$this->shortcodes = $shortcodes;
		$this->settings   = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'add_shortcodes' ), 20 );
	}

	/**
	 * Registers the aliases (on `init`, after other plugins registered theirs).
	 */
	public function add_shortcodes(): void {
		// Parallel mode: the BetterDocs shortcodes belong to BetterDocs, even
		// the ones it does not register (e.g. Pro-only tags without Pro).
		if ( ! $this->settings->get( 'betterdocs_shortcodes', true ) || ParallelMode::active( $this->settings ) ) {
			return;
		}

		foreach ( array_keys( self::tags() ) as $tag ) {
			if ( shortcode_exists( $tag ) ) {
				continue;
			}
			add_shortcode( $tag, array( $this, 'render' ) );
			$this->shortcodes->add_alias( $tag, self::MAP[ $tag ]['kind'] );
		}
	}

	/**
	 * Supported BetterDocs tags and the native shortcode each maps to.
	 *
	 * @return array<string, string>
	 */
	public static function tags(): array {
		$tags = array();
		foreach ( self::MAP as $tag => $map ) {
			$tags[ $tag ] = 'fx_docs_' . $map['method'];
		}

		return $tags;
	}

	/**
	 * Renders a BetterDocs shortcode through the native one.
	 *
	 * @param array<string, string>|string $atts    Attributes.
	 * @param string|null                  $content Enclosed content (unused).
	 * @param string                       $tag     Shortcode tag.
	 */
	public function render( $atts, $content = null, $tag = '' ): string {
		$map = self::MAP[ $tag ] ?? null;
		if ( null === $map ) {
			return '';
		}

		$native = $this->translate( (string) $tag, is_array( $atts ) ? $atts : array() );

		return (string) call_user_func( array( $this->shortcodes, $map['method'] ), $native );
	}

	/**
	 * Maps BetterDocs attributes to native ones. Public for tests.
	 *
	 * @param string                $tag  BetterDocs tag.
	 * @param array<string, string> $atts BetterDocs attributes.
	 * @return array<string, string>
	 */
	public function translate( string $tag, array $atts ): array {
		$map = self::MAP[ $tag ] ?? null;
		if ( null === $map ) {
			return array();
		}

		$native = array();
		foreach ( $atts as $name => $value ) {
			$name = strtolower( (string) $name );
			if ( isset( $map['attrs'][ $name ] ) ) {
				$native[ $map['attrs'][ $name ] ] = (string) $value;
			} elseif ( ! in_array( $name, $map['ignore'], true ) ) {
				$this->log_unknown( $tag, $name );
			}
		}

		// BetterDocs lists a single KB with multiple_knowledge_base="true" + kb_slug.
		if ( isset( $atts['multiple_knowledge_base'] ) && ! Shortcodes::bool( $atts['multiple_knowledge_base'] ) ) {
			unset( $native['kb'] );
		}
		if ( isset( $native['limit'] ) && (int) $native['limit'] < 0 ) {
			$native['limit'] = '';
		}

		$native = array_merge( $native, $map['force'] );

		/**
		 * Filters the native attributes a BetterDocs shortcode is rendered with.
		 *
		 * @param array<string, string> $native Native attributes.
		 * @param string                $tag    BetterDocs tag.
		 * @param array<string, string> $atts   BetterDocs attributes.
		 */
		return (array) apply_filters( 'fx_docs_betterdocs_shortcode_atts', $native, $tag, $atts );
	}

	/**
	 * Logs an unknown attribute once per request (WP_DEBUG only).
	 *
	 * @param string $tag  Tag.
	 * @param string $name Attribute.
	 */
	private function log_unknown( string $tag, string $name ): void {
		$key = $tag . ':' . $name;
		if ( isset( $this->logged[ $key ] ) || ! ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
			return;
		}
		$this->logged[ $key ] = true;

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug-only notice for site builders.
		error_log( sprintf( 'Flexium Docs: [%s] attribute "%s" is not supported and was ignored.', $tag, $name ) );
	}
}

<?php
/**
 * Template selection, theme overrides and front-end assets.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Templates;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Search\Frontend;
use Flexium\Docs\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Template files (lookup order, first match wins):
 *
 * 1. {child theme}/flexium-docs/{file}
 * 2. {parent theme}/flexium-docs/{file}
 * 3. {plugin}/templates/{file}
 *
 * | Page          | File                     |
 * |---------------|--------------------------|
 * | docs root     | archive-docs-root.php    |
 * | KB home       | kb-home.php (designs hub / explorer / bento: kb-hub.php, kb-explorer.php, kb-bento.php) |
 * | category      | category.php             |
 * | tag           | tag.php                  |
 * | single doc    | single.php               |
 *
 * Parts live in parts/ and are loaded with fx_docs_get_template_part().
 */
final class Loader implements Service {

	public const THEME_DIR = 'flexium-docs';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Page type of the current request ('' = not a docs page).
	 *
	 * @var string
	 */
	private string $page = '';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'template_include', array( $this, 'template_include' ), 99 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Page type from the main query: root, kb, category, tag, single, search
	 * (results page on the root / a KB home) or ''.
	 */
	public function page_type(): string {
		if ( is_404() ) {
			return '';
		}
		if ( is_singular( PostTypes::POST_TYPE ) ) {
			return 'single';
		}
		if ( is_tax( Taxonomies::CATEGORY ) ) {
			return 'category';
		}
		if ( is_tax( Taxonomies::KB ) ) {
			return null !== Frontend::query() ? 'search' : 'kb';
		}
		if ( is_tax( Taxonomies::TAG ) ) {
			return 'tag';
		}
		if ( is_post_type_archive( PostTypes::POST_TYPE ) && ! is_search() ) {
			return null !== Frontend::query() ? 'search' : 'root';
		}

		return '';
	}

	/**
	 * Swaps in our template on docs pages.
	 *
	 * @param string $template Template chosen by WordPress.
	 */
	public function template_include( $template ): string {
		$this->page = $this->page_type();
		$files      = array(
			'root'     => 'archive-docs-root.php',
			'kb'       => 'kb-home.php',
			'category' => 'category.php',
			'tag'      => 'tag.php',
			'single'   => 'single.php',
			'search'   => 'search.php',
		);

		if ( '' === $this->page ) {
			return (string) $template;
		}

		// KB home: the design chosen for the KB (per-KB setting `layout`).
		if ( 'kb' === $this->page ) {
			$layouts = array(
				'hub'      => 'kb-hub.php',
				'explorer' => 'kb-explorer.php',
				'bento'    => 'kb-bento.php',
			);
			$layout  = self::kb_layout();
			if ( isset( $layouts[ $layout ] ) ) {
				$files['kb'] = $layouts[ $layout ];
			}
		}

		$located = self::locate( $files[ $this->page ] );

		return '' !== $located ? $located : (string) $template;
	}

	/**
	 * Design of the current KB home (KbSettings::LAYOUTS), 'manual' by default.
	 */
	private static function kb_layout(): string {
		return (string) ( fx_docs_view()->kb_settings( fx_docs_view()->current_kb() )['layout'] ?? 'manual' );
	}

	/**
	 * Finds a template file (theme override first).
	 *
	 * @param string $file Relative file, e.g. 'single.php' or 'parts/doc-list.php'.
	 * @return string Absolute path or ''.
	 */
	public static function locate( string $file ): string {
		$file  = ltrim( $file, '/' );
		$theme = locate_template( array( self::THEME_DIR . '/' . $file ), false, false );
		$path  = '' !== $theme ? $theme : ( is_readable( FX_DOCS_DIR . 'templates/' . $file ) ? FX_DOCS_DIR . 'templates/' . $file : '' );

		/**
		 * Filters the path of a Flexium Docs template file.
		 *
		 * @param string $path Absolute path ('' when not found).
		 * @param string $file Relative template file.
		 */
		return (string) apply_filters( 'fx_docs_template_path', $path, $file );
	}

	/**
	 * Body classes on docs pages.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public function body_class( array $classes ): array {
		$page = '' !== $this->page ? $this->page : $this->page_type();
		if ( '' !== $page ) {
			$classes[] = 'fx-docs-page';
			$classes[] = 'fx-docs-page--' . $page;
		}

		return $classes;
	}

	/**
	 * Front-end assets, only on docs pages.
	 */
	public function enqueue(): void {
		$page = $this->page_type();
		if ( '' === $page || ! fx_docs_is_docs_context() ) {
			return;
		}

		$this->enqueue_base();

		$map              = array(
			'root'     => array( 'fx-docs-home', 'home' ),
			'kb'       => array( 'fx-docs-home', 'home' ),
			'category' => array( 'fx-docs-category', 'category' ),
			'tag'      => array( 'fx-docs-category', 'category' ),
			'single'   => array( 'fx-docs-single', 'single' ),
			'search'   => array( 'fx-docs-category', 'category' ),
		);
		list( $css, $js ) = $map[ $page ];

		wp_enqueue_style( $css, FX_DOCS_URL . 'assets/css/' . $css . '.css', array( 'fx-docs' ), FX_DOCS_VERSION );
		// KB home: tab switching (plugin addition) must run before the design script.
		$deps = array();
		if ( 'kb' === $page ) {
			wp_register_script(
				'fx-docs-landing-tabs',
				FX_DOCS_URL . 'assets/js/landing-tabs.js',
				array(),
				FX_DOCS_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
			$deps[] = 'fx-docs-landing-tabs';
		}
		wp_enqueue_script(
			'fx-docs-' . $js,
			FX_DOCS_URL . 'assets/js/' . $js . '.js',
			$deps,
			FX_DOCS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$this->enqueue_search();

		// KB home designs explorer and bento (plugin additions): own styles,
		// and the side navigation that follows the scrolling.
		$layout = 'kb' === $page ? self::kb_layout() : '';
		if ( in_array( $layout, array( 'explorer', 'bento' ), true ) ) {
			wp_enqueue_style( 'fx-docs-layouts', FX_DOCS_URL . 'assets/css/fx-docs-layouts.css', array( 'fx-docs', $css ), FX_DOCS_VERSION );
		}
		if ( 'explorer' === $layout ) {
			wp_enqueue_script(
				'fx-docs-kb-explorer',
				FX_DOCS_URL . 'assets/js/kb-explorer.js',
				array(),
				FX_DOCS_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}

		// Tab bar overflow hint (plugin addition) on the pages with tabs.
		if ( 'kb' === $page || 'root' === $page ) {
			wp_enqueue_script(
				'fx-docs-nav-overflow',
				FX_DOCS_URL . 'assets/js/nav-overflow.js',
				array(),
				FX_DOCS_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}

		// Sidebar: category names open their tree in place (plugin addition).
		if ( 'category' === $page || 'single' === $page ) {
			wp_enqueue_script(
				'fx-docs-sidebar-expand',
				FX_DOCS_URL . 'assets/js/sidebar-expand.js',
				array(),
				FX_DOCS_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}

		if ( 'single' === $page ) {
			$this->enqueue_single_extras();
		}

		/**
		 * Fires after the docs assets are enqueued (add theme styles here).
		 *
		 * @param string $page root, kb, category, tag or single.
		 */
		do_action( 'fx_docs_enqueue_assets', $page );
	}

	/**
	 * Print stylesheet and the script of the doc components (print button,
	 * helpful vote, help form), with its REST config.
	 *
	 * @param bool $with_print Also the print stylesheet (it hides the theme
	 *                         chrome, so doc pages only).
	 */
	private function enqueue_single_extras( bool $with_print = true ): void {
		if ( $with_print ) {
			wp_enqueue_style( 'fx-docs-print', FX_DOCS_URL . 'assets/css/fx-docs-print.css', array( 'fx-docs' ), FX_DOCS_VERSION, 'print' );
		}
		if ( wp_script_is( 'fx-docs-doc-extras' ) ) {
			return;
		}

		wp_enqueue_script(
			'fx-docs-doc-extras',
			FX_DOCS_URL . 'assets/js/doc-extras.js',
			array(),
			FX_DOCS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$config = array(
			'rest'  => esc_url_raw( rest_url( \Flexium\Docs\Rest\FeedbackController::NAMESPACE . '/' ) ),
			'nonce' => wp_create_nonce( \Flexium\Docs\Rest\FeedbackController::NONCE_ACTION ),
			'i18n'  => array(
				'thanks'      => __( 'Thank you for your feedback!', 'flexium-docs' ),
				'thanksNo'    => __( 'Thank you! What could we improve?', 'flexium-docs' ),
				'messageSent' => __( 'Thank you, we have received your message.', 'flexium-docs' ),
				'voted'       => __( 'You have already rated this article. Thank you!', 'flexium-docs' ),
				'sending'     => __( 'Sending…', 'flexium-docs' ),
				'error'       => __( 'Something went wrong. Please try again later.', 'flexium-docs' ),
				'invalid'     => __( 'Please fill in every field correctly.', 'flexium-docs' ),
			),
		);

		/**
		 * Filters the front-end config of the doc components script.
		 *
		 * @param array<string, mixed> $config REST base, nonce, strings.
		 */
		$config = (array) apply_filters( 'fx_docs_doc_script_config', $config );

		wp_add_inline_script( 'fx-docs-doc-extras', 'window.fxDocsConfig=' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Live search script (every docs page with a search bar).
	 */
	private function enqueue_search(): void {
		if ( wp_script_is( 'fx-docs-search' ) ) {
			return;
		}

		wp_enqueue_script(
			'fx-docs-search',
			FX_DOCS_URL . 'assets/js/search.js',
			array(),
			FX_DOCS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$config = array(
			'rest'     => esc_url_raw( rest_url( \Flexium\Docs\Rest\FeedbackController::NAMESPACE . '/' ) ),
			'nonce'    => wp_create_nonce( \Flexium\Docs\Support\Visitor::NONCE_ACTION ),
			'minChars' => \Flexium\Docs\Search\Engine::MIN_LENGTH,
			'limit'    => 8,
			'i18n'     => array(
				'label'     => __( 'Search results', 'flexium-docs' ),
				/* translators: %d: number of results. */
				'results'   => __( '%d results', 'flexium-docs' ),
				'one'       => __( '1 result', 'flexium-docs' ),
				'none'      => __( 'No docs match your search.', 'flexium-docs' ),
				'searching' => __( 'Searching…', 'flexium-docs' ),
				'error'     => __( 'The search is not available right now.', 'flexium-docs' ),
				/* translators: %d: number of results. */
				'all'       => __( 'All results (%d)', 'flexium-docs' ),
			),
		);

		/**
		 * Filters the front-end config of the live search script.
		 *
		 * @param array<string, mixed> $config REST base, nonce, min chars, limit, strings.
		 */
		$config = (array) apply_filters( 'fx_docs_search_script_config', $config );

		wp_add_inline_script( 'fx-docs-search', 'window.fxDocsSearch=' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Shared stylesheet (+ the Inter font when `load_font` is on).
	 */
	private function enqueue_base(): void {
		$deps = array();
		if ( $this->settings->get( 'load_font', true ) ) {
			wp_enqueue_style( 'fx-docs-font', 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google Fonts URL is versioned by its query.
			$deps[] = 'fx-docs-font';
		}

		wp_enqueue_style( 'fx-docs', FX_DOCS_URL . 'assets/css/fx-docs.css', $deps, FX_DOCS_VERSION );

		// Content width (setting; the mockups use 1240px).
		$width = max( 0, (int) $this->settings->get( 'content_width', 1440 ) );
		// --fx-docs-content-w: the doc page widens beyond it on wide screens (plugin CSS).
		wp_add_inline_style( 'fx-docs', 0 === $width ? '.fx-docs{--fx-docs-content-w:100vw}.fx-docs .fxd-in{max-width:none}' : sprintf( '.fx-docs{--fx-docs-content-w:%1$dpx}.fx-docs .fxd-in{max-width:%1$dpx}', min( 3000, max( 720, $width ) ) ) );
	}

	/**
	 * Assets of a docs component embedded outside the docs templates
	 * (shortcodes on any page). Safe to call more than once; called on
	 * `wp_enqueue_scripts` for the shortcodes found in the queried post, and
	 * again while a shortcode renders (late, footer) as a fallback.
	 *
	 * @param string $kind search, grid, list, popular or feedback.
	 */
	public function enqueue_embed( string $kind ): void {
		$this->enqueue_base();

		$css = array(
			'list'     => 'fx-docs-category',
			'popular'  => 'fx-docs-single',
			'feedback' => 'fx-docs-single',
		);
		if ( isset( $css[ $kind ] ) ) {
			wp_enqueue_style( $css[ $kind ], FX_DOCS_URL . 'assets/css/' . $css[ $kind ] . '.css', array( 'fx-docs' ), FX_DOCS_VERSION );
		}

		$script = array(
			'in_footer' => true,
			'strategy'  => 'defer',
		);
		switch ( $kind ) {
			case 'search':
				$this->enqueue_search();
				break;
			case 'grid':
				wp_enqueue_script( 'fx-docs-embed', FX_DOCS_URL . 'assets/js/embed.js', array(), FX_DOCS_VERSION, $script );
				break;
			case 'feedback':
				wp_enqueue_script( 'fx-docs-single', FX_DOCS_URL . 'assets/js/single.js', array(), FX_DOCS_VERSION, $script );
				$this->enqueue_single_extras( false );
				break;
		}

		/**
		 * Fires after the assets of an embedded docs component are enqueued.
		 *
		 * @param string $kind search, grid, list, popular or feedback.
		 */
		do_action( 'fx_docs_enqueue_embed_assets', $kind );
	}
}

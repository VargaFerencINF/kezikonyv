<?php
/**
 * Plugin Name:       Flexium Elementor Audit
 * Description:       Read-only check: which pages, templates, snippets and plugins depend on Elementor, and what would break if Elementor were switched off. Eszközök → Elementor-függőség.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            TTC-Soft Kft.
 * License:           GPL-2.0-or-later
 * Text Domain:       flexium-elementor-audit
 *
 * @package Flexium_Elementor_Audit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Elementor dependency audit. Reads only: it never writes posts, meta or options.
 */
final class Flexium_Elementor_Audit {

	const SLUG = 'flexium-elementor-audit';

	const LEVEL_CRITICAL = 'critical';
	const LEVEL_WARNING  = 'warning';
	const LEVEL_INFO     = 'info';

	/**
	 * Widgets shipped with Elementor (free). Anything else is Pro or third party.
	 *
	 * @var string[]
	 */
	const CORE_WIDGETS = array(
		'heading',
		'image',
		'text-editor',
		'video',
		'button',
		'divider',
		'spacer',
		'google_maps',
		'icon',
		'image-box',
		'icon-box',
		'star-rating',
		'image-carousel',
		'image-gallery',
		'basic-gallery',
		'icon-list',
		'counter',
		'progress',
		'testimonial',
		'tabs',
		'accordion',
		'toggle',
		'social-icons',
		'alert',
		'audio',
		'shortcode',
		'html',
		'menu-anchor',
		'sidebar',
		'read-more',
		'text-path',
		'nested-tabs',
		'nested-accordion',
		'link-in-bio',
		'contact-buttons',
		'floating-bars',
	);

	/**
	 * Common Elementor Pro widgets.
	 *
	 * @var string[]
	 */
	const PRO_WIDGETS = array(
		'form',
		'login',
		'posts',
		'portfolio',
		'gallery',
		'slides',
		'nav-menu',
		'animated-headline',
		'price-list',
		'price-table',
		'flip-box',
		'call-to-action',
		'media-carousel',
		'testimonial-carousel',
		'reviews',
		'table-of-contents',
		'countdown',
		'share-buttons',
		'blockquote',
		'template',
		'global',
		'lottie',
		'hotspot',
		'code-highlight',
		'video-playlist',
		'search-form',
		'search',
		'sitemap',
		'loop-grid',
		'loop-carousel',
		'mega-menu',
		'nested-carousel',
		'off-canvas',
		'theme-site-logo',
		'theme-site-title',
		'theme-page-title',
		'theme-post-title',
		'theme-post-content',
		'theme-post-excerpt',
		'theme-post-featured-image',
		'theme-archive-title',
		'archive-posts',
		'post-info',
		'post-navigation',
		'post-comments',
		'author-box',
		'breadcrumbs',
		'facebook-button',
		'facebook-comments',
		'facebook-embed',
		'facebook-page',
		'paypal-button',
		'stripe-button',
		'progress-tracker',
	);

	/**
	 * Elementor page templates that fall back to the theme default.
	 *
	 * @var string[]
	 */
	const PAGE_TEMPLATES = array( 'elementor_canvas', 'elementor_header_footer', 'elementor_theme' );

	/**
	 * Theme builder document types that replace parts of every page.
	 *
	 * @var string[]
	 */
	const THEME_PARTS = array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'loop-item', 'popup', 'product', 'product-archive' );

	/**
	 * Code patterns that show a plugin or theme builds on Elementor.
	 *
	 * @var string[]
	 */
	const CODE_PATTERNS = array(
		'elementor/widgets/register',
		'elementor/widgets/widgets_registered',
		'Elementor\\Widget_Base',
		'elementor/loaded',
		'elementor/init',
		'\\Elementor\\Plugin',
		'ELEMENTOR_VERSION',
	);

	/**
	 * Wire the admin page.
	 */
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'action_link' ) );
	}

	/**
	 * Tools → Elementor-függőség.
	 */
	public static function menu() {
		add_management_page(
			'Elementor-függőség',
			'Elementor-függőség',
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Shortcut on the plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public static function action_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'tools.php?page=' . self::SLUG ) ) . '">Ellenőrzés</a>' );
		return $links;
	}

	/**
	 * Admin page: intro, check button and, after a check, the report.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'flexium-elementor-audit' ) );
		}

		$run = false;
		if ( isset( $_POST['fx_ea_run'] ) ) {
			check_admin_referer( 'fx_ea_run' );
			$run = true;
		}

		echo '<div class="wrap fx-ea">';
		echo '<h1>Elementor-függőség ellenőrzése</h1>';
		echo '<p>Megmutatja, mi romlik el vagy változik meg, ha az <strong>Elementor</strong> és az <strong>Elementor Pro</strong> bővítményt kikapcsolod. Csak olvas, semmit nem módosít.</p>';
		echo '<form method="post">';
		wp_nonce_field( 'fx_ea_run' );
		echo '<p><button type="submit" name="fx_ea_run" value="1" class="button button-primary button-hero">Ellenőrzés indítása</button></p>';
		echo '</form>';

		if ( $run ) {
			$report = self::collect();
			self::styles();
			self::print_report( $report );
		}
		echo '</div>';
	}

	/**
	 * Gather every finding.
	 *
	 * @return array{findings: array<int, array<string, mixed>>, env: array<string, mixed>}
	 */
	public static function collect() {
		$findings = array();

		$findings = array_merge( $findings, self::scan_builder_posts() );
		$findings = array_merge( $findings, self::scan_page_templates() );
		$findings = array_merge( $findings, self::scan_theme_parts() );
		$findings = array_merge( $findings, self::scan_snippets() );
		$findings = array_merge( $findings, self::scan_template_shortcodes() );
		$findings = array_merge( $findings, self::scan_widgets() );
		$findings = array_merge( $findings, self::scan_code() );

		$order = array(
			self::LEVEL_CRITICAL => 0,
			self::LEVEL_WARNING  => 1,
			self::LEVEL_INFO     => 2,
		);
		usort(
			$findings,
			static function ( $a, $b ) use ( $order ) {
				$cmp = $order[ $a['level'] ] <=> $order[ $b['level'] ];
				return 0 !== $cmp ? $cmp : strcasecmp( $a['title'], $b['title'] );
			}
		);

		return array(
			'findings' => $findings,
			'env'      => array(
				'elementor'     => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '',
				'elementor_pro' => defined( 'ELEMENTOR_PRO_VERSION' ) ? ELEMENTOR_PRO_VERSION : '',
				'time'          => current_time( 'Y-m-d H:i' ),
			),
		);
	}

	/**
	 * Pages and posts built with Elementor.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function scan_builder_posts() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off read-only audit.
		$ids = $wpdb->get_col(
			"SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key = '_elementor_edit_mode' AND pm.meta_value = 'builder'
			AND p.post_status IN ('publish','private','draft','pending','future')
			AND p.post_type NOT IN ('elementor_library','elementor_snippet','revision','nav_menu_item')"
		);

		$front = (int) get_option( 'page_on_front' );
		$blog  = (int) get_option( 'page_for_posts' );
		$out   = array();

		foreach ( array_map( 'intval', $ids ) as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}

			$data    = self::elementor_data( $id );
			$widgets = array();
			$codes   = array();
			$refs    = array();
			self::walk( $data, $widgets, $codes, $refs );

			$custom = array();
			$pro    = array();
			foreach ( array_keys( $widgets ) as $type ) {
				if ( in_array( $type, self::CORE_WIDGETS, true ) ) {
					continue;
				}
				if ( in_array( $type, self::PRO_WIDGETS, true ) ) {
					$pro[] = $type;
				} else {
					$custom[] = $type;
				}
			}

			$plain = trim( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) );
			$notes = array();
			$level = self::LEVEL_WARNING;

			if ( 'publish' === $post->post_status && ( $id === $front || $id === $blog ) ) {
				$level   = self::LEVEL_CRITICAL;
				$notes[] = $id === $front ? 'Ez a kezdőlap.' : 'Ez a bejegyzések (blog) oldala.';
			}
			if ( '' === $plain ) {
				$level   = self::LEVEL_CRITICAL;
				$notes[] = 'A WordPress tartalom üres: kikapcsolás után üres lesz az oldal.';
			} else {
				$notes[] = 'Kikapcsolás után csak a mentett nyers szöveg marad (Elementor-elrendezés, stílus és widgetek nélkül).';
			}
			if ( $custom ) {
				$level   = self::LEVEL_CRITICAL;
				$notes[] = 'Saját / külső widgetek (pl. Flexium Core): ' . implode( ', ', $custom ) . '.';
			}
			if ( $pro ) {
				$notes[] = 'Elementor Pro widgetek: ' . implode( ', ', $pro ) . '.';
				if ( in_array( 'form', $pro, true ) ) {
					$level   = self::LEVEL_CRITICAL;
					$notes[] = 'Elementor űrlap van rajta: kikapcsolás után nem lehet beküldeni.';
				}
			}
			if ( $codes ) {
				$notes[] = 'Rövidkódok a widgetekben: ' . implode( ', ', array_keys( $codes ) ) . ' (ezek az Elementor nélkül eltűnnek, ha nincsenek a WordPress tartalomban).';
				if ( isset( $codes['contact-form-7'] ) && false === strpos( $post->post_content, '[contact-form-7' ) ) {
					$level   = self::LEVEL_CRITICAL;
					$notes[] = 'Contact Form 7 űrlap csak az Elementorban van: kikapcsolás után eltűnik.';
				}
			}
			if ( $refs ) {
				$notes[] = 'Beágyazott Elementor sablonok (ID): ' . implode( ', ', array_keys( $refs ) ) . '.';
			}
			if ( 'publish' !== $post->post_status ) {
				$level   = self::LEVEL_INFO;
				$notes[] = 'Nincs közzétéve (' . $post->post_status . ').';
			}

			$out[] = array(
				'level' => $level,
				'group' => 'Elementorral szerkesztett oldalak',
				'title' => self::post_label( $post ),
				'notes' => $notes,
				'view'  => 'publish' === $post->post_status ? get_permalink( $post ) : '',
				'edit'  => get_edit_post_link( $post->ID, 'raw' ),
				'meta'  => self::widget_summary( $widgets ),
			);
		}

		return $out;
	}

	/**
	 * Pages on an Elementor page template (Canvas, Full width).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function scan_page_templates() {
		$posts = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => array( 'publish', 'private', 'draft' ),
				'posts_per_page' => -1,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one-off read-only audit.
				'meta_query'     => array(
					array(
						'key'     => '_wp_page_template',
						'value'   => self::PAGE_TEMPLATES,
						'compare' => 'IN',
					),
				),
			)
		);

		$out = array();
		foreach ( $posts as $post ) {
			$out[] = array(
				'level' => 'publish' === $post->post_status ? self::LEVEL_WARNING : self::LEVEL_INFO,
				'group' => 'Elementor oldalsablon',
				'title' => self::post_label( $post ),
				'notes' => array( 'Oldalsablon: ' . get_post_meta( $post->ID, '_wp_page_template', true ) . '. Kikapcsolás után a téma alapsablonjára vált (más fejléc, lábléc, szélesség).' ),
				'view'  => 'publish' === $post->post_status ? get_permalink( $post ) : '',
				'edit'  => get_edit_post_link( $post->ID, 'raw' ),
				'meta'  => '',
			);
		}
		return $out;
	}

	/**
	 * Theme builder parts and popups with display conditions.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function scan_theme_parts() {
		$posts = get_posts(
			array(
				'post_type'      => 'elementor_library',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
			)
		);

		$out = array();
		foreach ( $posts as $post ) {
			$type = (string) get_post_meta( $post->ID, '_elementor_template_type', true );
			if ( ! in_array( $type, self::THEME_PARTS, true ) ) {
				continue;
			}
			$conditions = get_post_meta( $post->ID, '_elementor_conditions', true );
			$active     = is_array( $conditions ) && $conditions;

			$out[] = array(
				'level' => $active ? self::LEVEL_CRITICAL : self::LEVEL_INFO,
				'group' => 'Theme Builder részek és popupok',
				'title' => self::post_label( $post ) . ' (' . $type . ')',
				'notes' => $active
					? array( 'Megjelenítési feltételek: ' . implode( ', ', array_map( 'strval', $conditions ) ) . '. Kikapcsolás után ez a rész eltűnik az érintett oldalakról.' )
					: array( 'Nincs megjelenítési feltétele, valószínűleg nem használt.' ),
				'view'  => '',
				'edit'  => get_edit_post_link( $post->ID, 'raw' ),
				'meta'  => '',
			);
		}
		return $out;
	}

	/**
	 * Elementor Pro "Custom Code" snippets (tracking codes and such).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function scan_snippets() {
		$posts = get_posts(
			array(
				'post_type'      => 'elementor_snippet',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => -1,
			)
		);

		$out = array();
		foreach ( $posts as $post ) {
			$location = (string) get_post_meta( $post->ID, '_elementor_location', true );
			$out[]    = array(
				'level' => 'publish' === $post->post_status ? self::LEVEL_CRITICAL : self::LEVEL_INFO,
				'group' => 'Egyéni kódok (Elementor Pro Custom Code)',
				'title' => self::post_label( $post ),
				'notes' => array( 'Hely: ' . ( '' !== $location ? $location : 'ismeretlen' ) . '. Kikapcsolás után ez a kód (pl. követőkód, szkript) nem fut le. Tedd át a témába vagy egy kódbeszúró bővítménybe.' ),
				'view'  => '',
				'edit'  => get_edit_post_link( $post->ID, 'raw' ),
				'meta'  => '',
			);
		}
		return $out;
	}

	/**
	 * [elementor-template] shortcodes in normal content.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function scan_template_shortcodes() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off read-only audit.
		$ids = $wpdb->get_col(
			"SELECT ID FROM {$wpdb->posts}
			WHERE post_content LIKE '%[elementor-template%'
			AND post_status IN ('publish','private','draft')
			AND post_type NOT IN ('revision','elementor_library')"
		);

		$out = array();
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			$out[] = array(
				'level' => 'publish' === $post->post_status ? self::LEVEL_CRITICAL : self::LEVEL_INFO,
				'group' => 'Elementor sablon rövidkód a tartalomban',
				'title' => self::post_label( $post ),
				'notes' => array( 'Az [elementor-template] rövidkód kikapcsolás után nyers szövegként jelenik meg.' ),
				'view'  => 'publish' === $post->post_status ? get_permalink( $post ) : '',
				'edit'  => get_edit_post_link( $post->ID, 'raw' ),
				'meta'  => '',
			);
		}
		return $out;
	}

	/**
	 * Sidebar widgets that come from Elementor.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function scan_widgets() {
		$out      = array();
		$sidebars = get_option( 'sidebars_widgets', array() );
		if ( ! is_array( $sidebars ) ) {
			return $out;
		}

		foreach ( $sidebars as $sidebar => $widgets ) {
			if ( 'wp_inactive_widgets' === $sidebar || ! is_array( $widgets ) ) {
				continue;
			}
			foreach ( $widgets as $widget ) {
				if ( false === strpos( (string) $widget, 'elementor' ) ) {
					continue;
				}
				$out[] = array(
					'level' => self::LEVEL_CRITICAL,
					'group' => 'Widgetek (oldalsáv, lábléc)',
					'title' => $widget . ' – ' . $sidebar,
					'notes' => array( 'Elementor widget egy widget-területen: kikapcsolás után eltűnik.' ),
					'view'  => '',
					'edit'  => admin_url( 'widgets.php' ),
					'meta'  => '',
				);
			}
		}

		// Text / HTML widgets with an [elementor-template] shortcode.
		foreach ( array( 'widget_text', 'widget_custom_html', 'widget_block' ) as $option ) {
			$instances = get_option( $option, array() );
			if ( ! is_array( $instances ) ) {
				continue;
			}
			foreach ( $instances as $key => $instance ) {
				$blob = is_array( $instance ) ? wp_json_encode( $instance ) : '';
				if ( $blob && false !== strpos( $blob, 'elementor-template' ) ) {
					$out[] = array(
						'level' => self::LEVEL_CRITICAL,
						'group' => 'Widgetek (oldalsáv, lábléc)',
						'title' => $option . ' #' . $key,
						'notes' => array( 'A widget [elementor-template] rövidkódot tartalmaz.' ),
						'view'  => '',
						'edit'  => admin_url( 'widgets.php' ),
						'meta'  => '',
					);
				}
			}
		}

		return $out;
	}

	/**
	 * Active plugins and the theme: code that builds on Elementor.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function scan_code() {
		$out     = array();
		$plugins = (array) get_option( 'active_plugins', array() );
		$skip    = array( 'elementor/', 'elementor-pro/', self::SLUG . '/' );

		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		foreach ( $plugins as $file ) {
			$file = (string) $file;
			foreach ( $skip as $prefix ) {
				if ( 0 === strpos( $file, $prefix ) ) {
					continue 2;
				}
			}
			$main = WP_PLUGIN_DIR . '/' . $file;
			$dir  = dirname( $main );
			$hit  = WP_PLUGIN_DIR === $dir ? self::grep_file( $main ) : self::grep_dir( $dir );
			if ( ! $hit ) {
				continue;
			}
			$info  = get_plugin_data( $main, false, false );
			$name  = ! empty( $info['Name'] ) ? $info['Name'] : $file;
			$out[] = array(
				'level' => self::LEVEL_WARNING,
				'group' => 'Bővítmények és téma, amelyek az Elementorra építenek',
				'title' => $name . ' (bővítmény)',
				'notes' => array(
					'Elementor-hivatkozás: ' . $hit['pattern'] . ' – ' . $hit['file'] . ':' . $hit['line'] . '.',
					'Kikapcsolás után ennek az Elementor-része (pl. widgetek) nem működik. Nézd meg, hogy a bővítmény ezen kívül mást is csinál-e, amire szükség van.',
				),
				'view'  => '',
				'edit'  => admin_url( 'plugins.php' ),
				'meta'  => '',
			);
		}

		$dirs = array_unique( array( get_stylesheet_directory(), get_template_directory() ) );
		foreach ( $dirs as $dir ) {
			$hit = self::grep_dir( $dir );
			if ( ! $hit ) {
				continue;
			}
			$out[] = array(
				'level' => self::LEVEL_INFO,
				'group' => 'Bővítmények és téma, amelyek az Elementorra építenek',
				'title' => basename( $dir ) . ' (téma)',
				'notes' => array(
					'Elementor-hivatkozás: ' . $hit['pattern'] . ' – ' . $hit['file'] . ':' . $hit['line'] . '.',
					'A téma általában Elementor nélkül is működik; ez csak tájékoztató.',
				),
				'view'  => '',
				'edit'  => '',
				'meta'  => '',
			);
		}

		return $out;
	}

	/**
	 * First Elementor reference in a directory's PHP files.
	 *
	 * @param string $dir Directory.
	 * @return array{pattern: string, file: string, line: int}|null
	 */
	private static function grep_dir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return null;
		}
		$count = 0;
		try {
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $file ) {
				if ( ++$count > 3000 ) {
					break;
				}
				$path = $file->getPathname();
				if ( 'php' !== strtolower( (string) $file->getExtension() ) || false !== strpos( $path, '/vendor/' ) || false !== strpos( $path, '/node_modules/' ) ) {
					continue;
				}
				$hit = self::grep_file( $path, $dir );
				if ( $hit ) {
					return $hit;
				}
			}
		} catch ( Exception $e ) {
			return null;
		}
		return null;
	}

	/**
	 * First Elementor reference in one file.
	 *
	 * @param string $path File.
	 * @param string $base Base dir for the relative name.
	 * @return array{pattern: string, file: string, line: int}|null
	 */
	private static function grep_file( $path, $base = '' ) {
		if ( ! is_readable( $path ) || filesize( $path ) > 1048576 ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file, read-only.
		$text = (string) file_get_contents( $path );
		foreach ( self::CODE_PATTERNS as $pattern ) {
			$pos = strpos( $text, $pattern );
			if ( false === $pos ) {
				continue;
			}
			$rel = '' !== $base ? ltrim( substr( $path, strlen( $base ) ), '/' ) : basename( $path );
			return array(
				'pattern' => $pattern,
				'file'    => basename( '' !== $base ? $base : dirname( $path ) ) . '/' . $rel,
				'line'    => substr_count( substr( $text, 0, $pos ), "\n" ) + 1,
			);
		}
		return null;
	}

	/**
	 * Decoded _elementor_data of a post.
	 *
	 * @param int $id Post id.
	 * @return array<int, mixed>
	 */
	private static function elementor_data( $id ) {
		$raw = get_post_meta( $id, '_elementor_data', true );
		if ( is_array( $raw ) ) {
			return $raw;
		}
		$data = json_decode( (string) $raw, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Walk the element tree: widget counts, shortcodes and template references.
	 *
	 * @param array<int|string, mixed> $elements Elements.
	 * @param array<string, int>       $widgets  Widget type => count.
	 * @param array<string, int>       $codes    Shortcode tag => count.
	 * @param array<int, int>          $refs     Template id => count.
	 */
	private static function walk( $elements, &$widgets, &$codes, &$refs ) {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			if ( isset( $element['widgetType'] ) ) {
				$type             = (string) $element['widgetType'];
				$widgets[ $type ] = ( $widgets[ $type ] ?? 0 ) + 1;
			}
			if ( isset( $element['settings'] ) && is_array( $element['settings'] ) ) {
				$blob = (string) wp_json_encode( $element['settings'] );
				if ( preg_match_all( '/\[([a-z0-9_-]+)[\s\]]/i', $blob, $m ) ) {
					foreach ( $m[1] as $tag ) {
						if ( shortcode_exists( $tag ) || in_array( $tag, array( 'contact-form-7', 'elementor-template' ), true ) ) {
							$codes[ $tag ] = ( $codes[ $tag ] ?? 0 ) + 1;
						}
					}
				}
				if ( ! empty( $element['settings']['template_id'] ) ) {
					$tid          = (int) $element['settings']['template_id'];
					$refs[ $tid ] = ( $refs[ $tid ] ?? 0 ) + 1;
				}
			}
			if ( ! empty( $element['templateID'] ) ) {
				$tid          = (int) $element['templateID'];
				$refs[ $tid ] = ( $refs[ $tid ] ?? 0 ) + 1;
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				self::walk( $element['elements'], $widgets, $codes, $refs );
			}
		}
	}

	/**
	 * "Title (page, #12)".
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function post_label( $post ) {
		$type  = get_post_type_object( $post->post_type );
		$label = $type ? $type->labels->singular_name : $post->post_type;
		$title = '' !== $post->post_title ? $post->post_title : '(cím nélkül)';
		$lang  = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $post->ID ) : '';
		return $title . ' (' . $label . ( $lang ? ', ' . strtoupper( $lang ) : '' ) . ', #' . $post->ID . ')';
	}

	/**
	 * "heading ×3, contact ×1".
	 *
	 * @param array<string, int> $widgets Widget counts.
	 * @return string
	 */
	private static function widget_summary( $widgets ) {
		arsort( $widgets );
		$parts = array();
		foreach ( $widgets as $type => $count ) {
			$parts[] = $type . ' ×' . $count;
		}
		return $parts ? 'Widgetek: ' . implode( ', ', $parts ) : '';
	}

	/**
	 * Report: summary, grouped tables and a plain-text copy.
	 *
	 * @param array<string, mixed> $report Report.
	 */
	private static function print_report( $report ) {
		$labels = array(
			self::LEVEL_CRITICAL => 'Eltörik',
			self::LEVEL_WARNING  => 'Megváltozik',
			self::LEVEL_INFO     => 'Tájékoztató',
		);
		$counts = array_fill_keys( array_keys( $labels ), 0 );
		$groups = array();
		foreach ( $report['findings'] as $finding ) {
			++$counts[ $finding['level'] ];
			$groups[ $finding['group'] ][] = $finding;
		}

		$env = $report['env'];
		echo '<p class="fx-ea-env">Ellenőrizve: ' . esc_html( $env['time'] ) . ' · Elementor: ' . esc_html( $env['elementor'] ? $env['elementor'] : 'nem aktív' ) . ' · Elementor Pro: ' . esc_html( $env['elementor_pro'] ? $env['elementor_pro'] : 'nem aktív' ) . '</p>';

		if ( ! $env['elementor'] ) {
			echo '<div class="notice notice-warning inline"><p>Az Elementor most nincs bekapcsolva, ezért a widgetek és rövidkódok felismerése pontatlanabb lehet. A mentett Elementor-adatokat így is ellenőrzi.</p></div>';
		}

		echo '<div class="fx-ea-cards">';
		foreach ( $labels as $level => $label ) {
			echo '<div class="fx-ea-card fx-ea-' . esc_attr( $level ) . '"><strong>' . (int) $counts[ $level ] . '</strong><span>' . esc_html( $label ) . '</span></div>';
		}
		echo '</div>';

		if ( ! $report['findings'] ) {
			echo '<div class="notice notice-success inline"><p><strong>Nem találtam Elementor-függőséget.</strong> Az Elementor kikapcsolható.</p></div>';
			return;
		}

		echo '<p class="description"><strong>Eltörik:</strong> kikapcsolás után eltűnik vagy nem működik. <strong>Megváltozik:</strong> megmarad, de másképp néz ki. <strong>Tájékoztató:</strong> nem közzétett tartalom vagy csak jelzés.</p>';

		foreach ( $groups as $group => $items ) {
			echo '<h2>' . esc_html( $group ) . ' <span class="count">(' . count( $items ) . ')</span></h2>';
			echo '<table class="widefat striped fx-ea-table"><thead><tr><th class="fx-ea-col-level">Hatás</th><th>Elem</th><th>Mi történik kikapcsolás után</th><th class="fx-ea-col-links">Linkek</th></tr></thead><tbody>';
			foreach ( $items as $item ) {
				echo '<tr>';
				echo '<td><span class="fx-ea-badge fx-ea-' . esc_attr( $item['level'] ) . '">' . esc_html( $labels[ $item['level'] ] ) . '</span></td>';
				echo '<td><strong>' . esc_html( $item['title'] ) . '</strong>';
				if ( '' !== $item['meta'] ) {
					echo '<br><small>' . esc_html( $item['meta'] ) . '</small>';
				}
				echo '</td><td><ul class="fx-ea-notes">';
				foreach ( $item['notes'] as $note ) {
					echo '<li>' . esc_html( $note ) . '</li>';
				}
				echo '</ul></td><td>';
				if ( $item['view'] ) {
					echo '<a href="' . esc_url( $item['view'] ) . '" target="_blank" rel="noopener">Megnézem</a><br>';
				}
				if ( $item['edit'] ) {
					echo '<a href="' . esc_url( $item['edit'] ) . '" target="_blank" rel="noopener">Szerkesztés</a>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<h2>Jelentés szövegként</h2>';
		echo '<p class="description">Ezt kimásolhatod és elküldheted.</p>';
		echo '<textarea class="large-text code fx-ea-text" rows="14" readonly onclick="this.select()">' . esc_textarea( self::plain_text( $report, $labels ) ) . '</textarea>';
	}

	/**
	 * Plain-text version of the report.
	 *
	 * @param array<string, mixed>  $report Report.
	 * @param array<string, string> $labels Level labels.
	 * @return string
	 */
	private static function plain_text( $report, $labels ) {
		$lines   = array();
		$lines[] = 'Elementor-függőség – ' . $report['env']['time'];
		$lines[] = '';
		foreach ( $report['findings'] as $finding ) {
			$lines[] = '[' . $labels[ $finding['level'] ] . '] ' . $finding['group'] . ': ' . $finding['title'];
			foreach ( $finding['notes'] as $note ) {
				$lines[] = '  - ' . $note;
			}
			if ( '' !== $finding['meta'] ) {
				$lines[] = '  - ' . $finding['meta'];
			}
			if ( $finding['view'] ) {
				$lines[] = '  ' . $finding['view'];
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Small inline styles for the report.
	 */
	private static function styles() {
		echo '<style>
.fx-ea-env{color:#50575e}
.fx-ea-cards{display:flex;gap:12px;margin:16px 0}
.fx-ea-card{flex:0 0 160px;padding:14px 16px;border-radius:8px;background:#fff;border:1px solid #dcdcde;border-left-width:5px}
.fx-ea-card strong{display:block;font-size:28px;line-height:1.1}
.fx-ea-card.fx-ea-critical{border-left-color:#d63638}
.fx-ea-card.fx-ea-warning{border-left-color:#dba617}
.fx-ea-card.fx-ea-info{border-left-color:#72aee6}
.fx-ea-badge{display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;font-weight:600;white-space:nowrap;color:#fff}
.fx-ea-badge.fx-ea-critical{background:#d63638}
.fx-ea-badge.fx-ea-warning{background:#996800}
.fx-ea-badge.fx-ea-info{background:#2271b1}
.fx-ea-table{margin-bottom:24px}
.fx-ea-col-level{width:110px}.fx-ea-col-links{width:110px}
.fx-ea-notes{margin:0;padding-left:16px;list-style:disc}
.fx-ea-notes li{margin:0 0 4px}
.fx-ea h2 .count{color:#787c82;font-weight:400}
</style>';
	}
}

Flexium_Elementor_Audit::boot();

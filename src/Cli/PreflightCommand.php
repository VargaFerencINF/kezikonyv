<?php
/**
 * WP-CLI: wp fx-docs preflight
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Cli;

use Flexium\Docs\Compat\BetterDocsGuard;
use Flexium\Docs\Compat\ParallelMode;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Import\Importer;
use Flexium\Docs\Plugin;
use Flexium\Docs\Search\Index;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Launch checklist of the new site (docs/CUTOVER.md): read-only checks
 * with pass / warn / fail and the command that fixes each problem.
 */
final class PreflightCommand {

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Search index.
	 *
	 * @var Index
	 */
	private Index $index;

	/**
	 * Rows.
	 *
	 * @var array<int, array{check: string, status: string, detail: string}>
	 */
	private array $rows = array();

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 * @param Index  $index  Search index.
	 */
	public function __construct( Plugin $plugin, Index $index ) {
		$this->plugin = $plugin;
		$this->index  = $index;
	}

	/**
	 * Checks whether the site is ready to go live (nothing is changed).
	 *
	 * Fails on: standby mode, demo content, no docs, plain permalinks,
	 * missing rewrite rules, an active Google XML Sitemaps plugin. Warns on
	 * what should be fixed or confirmed before the launch.
	 *
	 * ## OPTIONS
	 *
	 * [--launch]
	 * : Launch day: "search engines discouraged" and a non-HTTPS home URL fail.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp fx-docs preflight
	 *     wp fx-docs preflight --launch
	 *
	 * @param string[]              $args       Positional arguments (unused).
	 * @param array<string, string> $assoc_args Options.
	 */
	public function __invoke( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI signature.
		global $wpdb;
		$launch = isset( $assoc_args['launch'] );

		// Plugin state.
		$this->add( 'mode', $this->plugin->is_standby() ? 'fail' : 'pass', $this->plugin->is_standby() ? 'standby: ' . $this->plugin->guard()->reason() . ' (deactivate BetterDocs)' : 'active, version ' . FX_DOCS_VERSION );
		$bd       = BetterDocsGuard::detect_betterdocs();
		$parallel = ParallelMode::active( $this->plugin->settings() );
		$this->add( 'BetterDocs', array() === $bd ? 'pass' : ( $launch ? 'fail' : 'warn' ), array() === $bd ? 'not active' : 'active: ' . implode( ', ', $bd ) . ' (parallel mode until it is removed)' );
		$this->add( 'parallel mode', $parallel ? ( $launch ? 'fail' : 'warn' ) : 'pass', $parallel ? 'on: docs under /' . $this->plugin->urls()->base() . '/, noindex (turn it off on Docs → Settings after BetterDocs is removed)' : 'off: docs under /' . $this->plugin->urls()->base() . '/' );

		// Content.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off CLI check.
		$demo = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s", '_fx_docs_demo', PostTypes::POST_TYPE ) );
		$this->add( 'demo content', 0 === $demo ? 'pass' : 'fail', 0 === $demo ? 'none' : $demo . ' demo objects (wp fx-docs demo reset --yes)' );
		$docs = (int) wp_count_posts( PostTypes::POST_TYPE )->publish;
		$kbs  = (int) wp_count_terms( array( 'taxonomy' => Taxonomies::KB ) );
		$cats = (int) wp_count_terms( array( 'taxonomy' => Taxonomies::CATEGORY ) );
		$this->add( 'content', $docs > 0 && $kbs > 0 ? 'pass' : 'fail', sprintf( '%d published docs, %d knowledge bases, %d categories', $docs, $kbs, $cats ) );
		$last = get_option( 'fx_docs_import_last' );
		$this->add( 'last import', is_array( $last ) ? 'pass' : 'warn', is_array( $last ) ? sprintf( '%s, %s', (string) $last['source'], wp_date( 'Y-m-d H:i', (int) $last['time'] ) ) : 'no BetterDocs import on this site (wp fx-docs import-betterdocs)' );

		// URLs.
		$permalinks = (string) get_option( 'permalink_structure' );
		$this->add( 'permalinks', '' !== $permalinks ? 'pass' : 'fail', '' !== $permalinks ? $permalinks : 'plain permalinks: docs URLs do not work (Settings › Permalinks)' );
		$base  = fx_docs()->urls()->base();
		$rules = (array) get_option( 'rewrite_rules', array() );
		// Rules are regular expressions: the base is stored escaped (`dokumentacio\-teszt`).
		$found = array_filter( array_keys( $rules ), static fn( $rule ): bool => str_starts_with( stripslashes( (string) $rule ), '^' . $base ) );
		$this->add( 'rewrite rules', array() !== $found ? 'pass' : 'fail', array() !== $found ? '/' . $base . '/ registered' : 'missing (wp rewrite flush)' );
		$page = get_page_by_path( $base );
		$this->add( 'docs base', null === $page ? 'pass' : 'warn', null === $page ? '/' . $base . '/' : 'a page uses /' . $base . '/: the docs win, the page is unreachable' );

		// Search.
		$indexed = $this->index->count();
		$this->add( 'search index', $indexed === $docs ? 'pass' : 'warn', sprintf( '%d of %d docs indexed', $indexed, $docs ) . ( $indexed === $docs ? '' : ' (wp fx-docs reindex)' ) );

		// Site settings the docs pages show.
		$this->add( 'language', 'hu_HU' === get_locale() ? 'pass' : 'warn', get_locale() . ( 'hu_HU' === get_locale() ? '' : ' (the old site is Hungarian: Settings › General)' ) );
		$format = (string) get_option( 'date_format' );
		$this->add( 'date format', 'Y.m.d.' === $format ? 'pass' : 'warn', $format . ( 'Y.m.d.' === $format ? '' : ' (old site: Y.m.d., e.g. 2025.12.18.)' ) );
		$public = (bool) get_option( 'blog_public' );
		$this->add( 'search engines', $public ? 'pass' : ( $launch ? 'fail' : 'warn' ), $public ? 'allowed' : 'discouraged (Settings › Reading; turn it on at launch)' );
		$https = str_starts_with( home_url(), 'https://' );
		$this->add( 'HTTPS', $https ? 'pass' : ( $launch ? 'fail' : 'warn' ), home_url() );
		$display = defined( 'WP_DEBUG_DISPLAY' ) ? (bool) WP_DEBUG_DISPLAY : true;
		$debug   = defined( 'WP_DEBUG' ) && WP_DEBUG && $display;
		$this->add( 'debug output', $debug ? 'warn' : 'pass', $debug ? 'WP_DEBUG with WP_DEBUG_DISPLAY: notices may show on pages' : 'off' );

		// SEO.
		$sitemap_plugin = self::plugin_active( 'google-sitemap-generator/sitemap.php' );
		$this->add( 'sitemaps', $sitemap_plugin ? 'fail' : 'pass', $sitemap_plugin ? 'Google XML Sitemaps is active: it lists noindexed URLs, deactivate it' : ( defined( 'WPSEO_VERSION' ) ? 'Yoast SEO' : ( class_exists( 'RankMath' ) ? 'Rank Math' : 'core wp-sitemap.xml' ) ) );

		// Content left from the old site.
		$host = (string) wp_parse_url( is_array( $last ) ? (string) $last['source'] : '', PHP_URL_HOST );
		$this->add( 'old shortcodes', 'pass', sprintf( '%d docs with [link_from_postid], %d with [betterdocs_…] (rendered by the compatibility layer)', $this->docs_like( '%[link\\_from\\_postid%' ), $this->docs_like( '%[betterdocs\\_%' ) ) );
		if ( '' !== $host && (string) wp_parse_url( home_url(), PHP_URL_HOST ) !== $host ) {
			$remote = $this->docs_like( '%://' . $host . '/wp-content/uploads/%' );
			$this->add( 'images', 0 === $remote ? 'pass' : 'warn', 0 === $remote ? 'no images on ' . $host : $remote . ' docs load images from ' . $host . ' (copy wp-content/uploads, then import again with --media=local)' );
		}
		$missing = $this->missing_uploads();
		$this->add( 'local images', 0 === $missing ? 'pass' : 'warn', 0 === $missing ? 'every image of this site\'s uploads exists' : $missing . ' image addresses of this site have no file' );

		$no_icon = 0;
		foreach ( get_terms(
			array(
				'taxonomy'   => Taxonomies::CATEGORY,
				'parent'     => 0,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		) as $term_id ) {
			$no_icon += 0 === fx_docs()->meta()->category_icon_id( (int) $term_id ) ? 1 : 0;
		}
		$this->add( 'category icons', 0 === $no_icon ? 'pass' : 'warn', 0 === $no_icon ? 'every top-level category has an icon' : $no_icon . ' top-level categories without icon (the default icon shows)' );

		$this->output( (string) ( $assoc_args['format'] ?? 'table' ) );
	}

	/**
	 * Published docs whose content matches a LIKE pattern.
	 *
	 * @param string $like Escaped LIKE pattern.
	 */
	private function docs_like( string $like ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off CLI check.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND post_content LIKE %s", PostTypes::POST_TYPE, $like ) );
	}

	/**
	 * Addresses of this site's uploads in docs whose file does not exist.
	 */
	private function missing_uploads(): int {
		global $wpdb;
		$uploads = wp_get_upload_dir();
		$baseurl = preg_replace( '#^https?:#', '', (string) $uploads['baseurl'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off CLI check.
		$contents = (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND post_content LIKE %s", PostTypes::POST_TYPE, '%' . $wpdb->esc_like( (string) $baseurl ) . '%' ) );
		$missing  = 0;
		foreach ( $contents as $content ) {
			if ( preg_match_all( '#' . preg_quote( (string) $baseurl, '#' ) . '/([^"\'\s<>()?\#]+)#i', (string) $content, $m ) ) {
				foreach ( array_unique( $m[1] ) as $path ) {
					$path     = rawurldecode( $path );
					$missing += str_contains( $path, '..' ) || ! is_file( trailingslashit( (string) $uploads['basedir'] ) . $path ) ? 1 : 0;
				}
			}
		}

		return $missing;
	}

	/**
	 * Whether a plugin is active.
	 *
	 * @param string $plugin Plugin basename.
	 */
	private static function plugin_active( string $plugin ): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( $plugin );
	}

	/**
	 * Adds a row.
	 *
	 * @param string $check  Check.
	 * @param string $status pass, warn or fail.
	 * @param string $detail Detail.
	 */
	private function add( string $check, string $status, string $detail ): void {
		$this->rows[] = array(
			'check'  => $check,
			'status' => $status,
			'detail' => $detail,
		);
	}

	/**
	 * Prints the rows and the summary; exits with 1 on a failure.
	 *
	 * @param string $format Format.
	 */
	private function output( string $format ): void {
		WP_CLI\Utils\format_items( $format, $this->rows, array( 'check', 'status', 'detail' ) );
		$fails = count( array_filter( $this->rows, static fn( array $r ): bool => 'fail' === $r['status'] ) );
		$warns = count( array_filter( $this->rows, static fn( array $r ): bool => 'warn' === $r['status'] ) );
		if ( 'table' !== $format ) {
			if ( $fails > 0 ) {
				WP_CLI::halt( 1 );
			}
			return;
		}
		if ( $fails > 0 ) {
			WP_CLI::error( sprintf( '%d failed, %d warnings.', $fails, $warns ) );
		}
		if ( $warns > 0 ) {
			WP_CLI::warning( sprintf( '%d warnings: check them before the launch.', $warns ) );
			return;
		}
		WP_CLI::success( 'Ready.' );
	}
}

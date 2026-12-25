<?php
/**
 * Plugin bootstrap and service container.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs;

use Flexium\Docs\Admin\DocsList;
use Flexium\Docs\Admin\TermFields;
use Flexium\Docs\Compat\BetterDocsGuard;
use Flexium\Docs\Compat\BetterDocsShortcodes;
use Flexium\Docs\Content\CategoryTree;
use Flexium\Docs\Content\Meta;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Data\Feedback;
use Flexium\Docs\Front\Shortcodes;
use Flexium\Docs\Front\SingleComponents;
use Flexium\Docs\Front\Toc;
use Flexium\Docs\Front\View;
use Flexium\Docs\Rest\FeedbackController;
use Flexium\Docs\Rest\SearchController;
use Flexium\Docs\Routing\Router;
use Flexium\Docs\Templates\Loader;
use Flexium\Docs\Routing\Urls;
use Flexium\Docs\Settings\KbSettings;
use Flexium\Docs\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the services and decides between standby and active mode.
 *
 * Boot order (on `plugins_loaded`, priority 1, so every other plugin file is
 * already loaded and BetterDocs can be detected reliably):
 *
 * 1. settings stores are created (always available, also in standby);
 * 2. pending upgrades run;
 * 3. the BetterDocs guard decides the mode;
 * 4. standby: only the guard's notice and the CLI status command are registered;
 *    active: the data model services (taxonomies, post type, meta, category
 *    tree; admin screens in wp-admin) and every service added through
 *    `fx_docs_services` are registered, plus `wp fx-docs tree`.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Booted services, keyed by id.
	 *
	 * @var array<string, Service>
	 */
	private array $services = array();

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Global settings store.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Per-KB settings store.
	 *
	 * @var KbSettings
	 */
	private KbSettings $kb_settings;

	/**
	 * Standby guard.
	 *
	 * @var BetterDocsGuard
	 */
	private BetterDocsGuard $guard;

	/**
	 * Data model objects; null in standby.
	 *
	 * @var Meta|null
	 */
	private ?Meta $meta = null;

	/**
	 * Relations resolver; null in standby.
	 *
	 * @var Relations|null
	 */
	private ?Relations $relations = null;

	/**
	 * Category tree; null in standby.
	 *
	 * @var CategoryTree|null
	 */
	private ?CategoryTree $tree = null;

	/**
	 * URL builder; null in standby.
	 *
	 * @var Urls|null
	 */
	private ?Urls $urls = null;

	/**
	 * Router; null in standby.
	 *
	 * @var Router|null
	 */
	private ?Router $router = null;

	/**
	 * Template view data; null in standby.
	 *
	 * @var View|null
	 */
	private ?View $view = null;

	/**
	 * Search engine; null in standby.
	 *
	 * @var Search\Engine|null
	 */
	private ?Search\Engine $search = null;

	/**
	 * Search log; null in standby.
	 *
	 * @var Search\Log|null
	 */
	private ?Search\Log $search_log = null;

	/**
	 * Health checker (D3), created on first use.
	 *
	 * @var Health\Checker|null
	 */
	private ?Health\Checker $health_checker = null;

	/**
	 * Builds the always-available stores. No hooks are added here.
	 */
	private function __construct() {
		$this->settings    = new Settings();
		$this->kb_settings = new KbSettings();
		$this->guard       = new BetterDocsGuard();
	}

	/**
	 * Returns the plugin instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Hooks the boot sequence. Called once from flexium-docs.php.
	 */
	public function init(): void {
		add_action( 'init', array( $this, 'load_textdomain' ), 0 );

		// During plugin activation and in some CLI flows the plugin file is
		// included after `plugins_loaded`; boot right away in that case.
		if ( did_action( 'plugins_loaded' ) ) {
			$this->boot();
			return;
		}

		add_action( 'plugins_loaded', array( $this, 'boot' ), 1 );
	}

	/**
	 * Runs the boot sequence once.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		Lifecycle::maybe_upgrade();

		$this->guard->evaluate();
		Compat\ParallelMode::persist( $this->settings );
		if ( is_admin() ) {
			Compat\ParallelMode::mark_live( $this->settings );
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'fx-docs status', new Cli\StatusCommand( $this ) );
		}

		if ( $this->is_standby() ) {
			$this->guard->register();

			/**
			 * Fires when Flexium Docs boots in standby mode.
			 *
			 * @param string $reason Standby reason: 'betterdocs', 'forced' or a custom value.
			 */
			do_action( 'fx_docs_standby', $this->guard->reason() );
			return;
		}

		foreach ( $this->service_definitions() as $id => $service ) {
			$service->register();
			$this->services[ $id ] = $service;
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'fx-docs tree', new Cli\TreeCommand( $this ) );
			\WP_CLI::add_command( 'fx-docs demo', new Cli\DemoCommand( new Demo\Seeder( $this->meta, $this->kb_settings, $this->tree ) ) );
			\WP_CLI::add_command( 'fx-docs resolve', new Cli\ResolveCommand( $this->router ) );
			\WP_CLI::add_command( 'fx-docs parity', new Cli\ParityCommand() );
			\WP_CLI::add_command( 'fx-docs reindex', new Cli\ReindexCommand( $this->services['search_index'] ) );
			$search_command = new Cli\SearchCommand( $this->search, $this->search_log );
			\WP_CLI::add_command( 'fx-docs search', $search_command );
			\WP_CLI::add_command( 'fx-docs search-log', array( $search_command, 'log' ) );
			$import_command = new Cli\ImportCommand( $this->importer() );
			\WP_CLI::add_command( 'fx-docs import-betterdocs', array( $import_command, 'import' ) );
			\WP_CLI::add_command( 'fx-docs import-redirects', array( $import_command, 'redirects' ) );
			\WP_CLI::add_command( 'fx-docs reset-content', array( $import_command, 'reset' ) );
			\WP_CLI::add_command( 'fx-docs preflight', new Cli\PreflightCommand( $this, $this->services['search_index'] ) );
			\WP_CLI::add_command( 'fx-docs link-audit', new Cli\LinkAuditCommand( $this->router ) );
			\WP_CLI::add_command( 'fx-docs health', new Cli\HealthCommand( $this->health_checker() ) );
		}

		/**
		 * Fires after all services are registered in active mode.
		 *
		 * @param Plugin $plugin The plugin instance.
		 */
		do_action( 'fx_docs_loaded', $this );
	}

	/**
	 * Services booted in active mode. Later phases add their services here.
	 *
	 * @return array<string, Service>
	 */
	private function service_definitions(): array {
		$this->meta       = new Meta();
		$this->relations  = new Relations( $this->meta );
		$this->tree       = new CategoryTree( $this->meta );
		$this->urls       = new Urls( $this->relations, $this->settings );
		$this->router     = new Router( $this->urls, $this->relations, $this->settings );
		$this->view       = new View( $this->tree, $this->relations, $this->kb_settings );
		$toc              = new Toc();
		$loader           = new Loader( $this->settings );
		$shortcodes       = new Shortcodes( $this->view, $loader );
		$seo_context      = new Seo\Context( $loader, $this->view, $this->relations, $this->settings );
		$seo_schema       = new Seo\Schema( $seo_context );
		$index            = new Search\Index( $this->relations );
		$this->search     = new Search\Engine( $index, $this->relations );
		$this->search_log = new Search\Log();

		$sitemaps = new Seo\Sitemaps( $this->settings );
		$services = array(
			'taxonomies'    => new Taxonomies(),
			'post_types'    => new PostTypes( $this->settings ),
			'meta'          => $this->meta,
			'category_tree' => $this->tree,
			'urls'          => $this->urls,
			'router'        => $this->router,
			'templates'     => $loader,
			'toc'           => $toc,
			'single'        => new SingleComponents( $toc, $this->view, $this->relations, $this->tree ),
			'rest_feedback' => new FeedbackController( new Feedback(), $this->relations, $this->view, $this->settings ),
			'search_index'  => $index,
			'search'        => new Search\Frontend(),
			'rest_search'   => new SearchController( $this->search, $this->search_log ),
			'shortcodes'    => $shortcodes,
			'compat_bd_sc'  => new BetterDocsShortcodes( $shortcodes, $this->settings ),
			'compat_link'   => new Compat\LinkFromPostId( $this->settings ),
			'compat_old_id' => new Compat\OldPostIds(),
			'seo_head'      => new Seo\Head( $seo_context, $seo_schema, $this->settings ),
			'seo_sitemaps'  => $sitemaps,
			'compat_gxs'    => new Compat\GoogleXmlSitemaps( $this->settings, $sitemaps ),
			'seo_plugins'   => new Seo\Integrations( $seo_context, $seo_schema ),
			'views'         => new Analytics\ViewCounter( $this->relations, $this->settings ),
			'rest_order'    => new Rest\OrderController( $this->meta, $this->tree, $this->kb_settings ),
			'rest_landing'  => new Rest\LandingController( $this->kb_settings, $this->tree, $this->meta ),
			'blocks'        => new Blocks\Blocks( $shortcodes, $this->settings ),
			'rest_import'   => new Rest\ImportController( new Import\Importer( $this->meta, $this->tree, $index ) ),
			'health'        => new Health\Monitor( $this->health_checker() ),
			'pdf'           => new Pdf\Exporter( $this->settings ),
			'page_cache'    => new Compat\PageCache(),
			'updater'       => new Update\GitHubUpdater( $this->settings ),
		);

		if ( is_admin() ) {
			$services['admin_term_fields']  = new TermFields( $this->meta, $this->relations );
			$services['admin_docs_list']    = new DocsList();
			$services['admin_index_status'] = new \Flexium\Docs\Admin\IndexStatus();
			$services['admin_kb_landing']   = new \Flexium\Docs\Admin\KbLanding( $this->kb_settings, $this->tree );
			$services['admin_stats']        = new \Flexium\Docs\Admin\StatsPage( $this->relations );
			$services['admin_search']       = new \Flexium\Docs\Admin\SearchPage( $this->relations );
			$services['admin_health']       = new \Flexium\Docs\Admin\HealthPage( $this->health_checker() );
			$services['admin_settings']     = new \Flexium\Docs\Admin\SettingsPage( $this->settings, $this->kb_settings, $this->relations );
			$services['admin_url_category'] = new \Flexium\Docs\Admin\UrlCategoryBox( $this->meta, $this->relations );
			$services['admin_landing']      = new \Flexium\Docs\Admin\LandingEditor( $this->kb_settings, $this->tree, $this->relations );
			$services['admin_order']        = new \Flexium\Docs\Admin\OrderPage( $this->tree, $this->relations, $this->view );
			$services['admin_parallel']     = new \Flexium\Docs\Admin\ParallelNotice( $this->settings );
			$services['admin_import']       = new \Flexium\Docs\Admin\ImportPage( new Import\Importer( $this->meta, $this->tree, $index ) );
		}

		/**
		 * Filters the services registered in active mode.
		 *
		 * Add a service: `$services['my_id'] = new My_Service();` (must implement
		 * Flexium\Docs\Contracts\Service). Remove one by unsetting its id.
		 *
		 * @param array<string, Service> $services Services keyed by id.
		 * @param Plugin                 $plugin   The plugin instance.
		 */
		$services = apply_filters( 'fx_docs_services', $services, $this );

		return array_filter(
			(array) $services,
			static fn( $service ): bool => $service instanceof Service
		);
	}

	/**
	 * Loads bundled translations (languages/flexium-docs-{locale}.mo).
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'flexium-docs', false, dirname( plugin_basename( FX_DOCS_FILE ) ) . '/languages' );
	}

	/**
	 * Whether the plugin runs in standby mode (nothing registered).
	 */
	public function is_standby(): bool {
		return $this->guard->is_standby();
	}

	/**
	 * Returns a booted service by id, or null.
	 *
	 * @param string $id Service id.
	 */
	public function service( string $id ): ?Service {
		return $this->services[ $id ] ?? null;
	}

	/**
	 * Ids of the booted services.
	 *
	 * @return string[]
	 */
	public function service_ids(): array {
		return array_keys( $this->services );
	}

	/**
	 * Global settings store.
	 */
	public function settings(): Settings {
		return $this->settings;
	}

	/**
	 * Per-KB settings store.
	 */
	public function kb_settings(): KbSettings {
		return $this->kb_settings;
	}

	/**
	 * Standby guard.
	 */
	public function guard(): BetterDocsGuard {
		return $this->guard;
	}

	/**
	 * Meta accessor (null in standby).
	 */
	public function meta(): ?Meta {
		return $this->meta;
	}

	/**
	 * Relations resolver (null in standby).
	 */
	public function relations(): ?Relations {
		return $this->relations;
	}

	/**
	 * Category tree (null in standby).
	 */
	public function tree(): ?CategoryTree {
		return $this->tree;
	}

	/**
	 * URL builder (null in standby).
	 */
	public function urls(): ?Urls {
		return $this->urls;
	}

	/**
	 * Template view data (null in standby).
	 */
	public function view(): ?View {
		return $this->view;
	}

	/**
	 * Router (null in standby).
	 */
	public function router(): ?Router {
		return $this->router;
	}

	/**
	 * Search engine (null in standby).
	 */
	public function search(): ?Search\Engine {
		return $this->search;
	}

	/**
	 * Link and content checker (D3).
	 */
	public function health_checker(): Health\Checker {
		if ( null === $this->health_checker ) {
			$this->health_checker = new Health\Checker( $this->router, $this->relations, $this->meta );
		}

		return $this->health_checker;
	}

	/**
	 * Search log (null in standby).
	 */
	public function search_log(): ?Search\Log {
		return $this->search_log;
	}

	/**
	 * BetterDocs importer (null in standby).
	 */
	public function importer(): ?Import\Importer {
		$index = $this->services['search_index'] ?? null;
		if ( null === $this->meta || null === $this->tree || ! $index instanceof Search\Index ) {
			return null;
		}

		return new Import\Importer( $this->meta, $this->tree, $index );
	}
}

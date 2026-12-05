<?php
/**
 * Keeps Flexium Docs in standby while BetterDocs is active.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Compat;

use Flexium\Docs\Contracts\Service;

defined( 'ABSPATH' ) || exit;

/**
 * BetterDocs registers the same post type (`docs`) and taxonomies
 * (`doc_category`, `doc_tag`, `knowledge_base`) and the same URLs that Flexium
 * Docs reproduces. Running both would make one silently overwrite the other, so
 * Flexium Docs registers nothing while BetterDocs (free or Pro) is active, or
 * while the developer constant FX_DOCS_FORCE_STANDBY is true.
 *
 * Flexium Docs never reads BetterDocs at runtime beyond this detection.
 */
final class BetterDocsGuard implements Service {

	public const REASON_FORCED     = 'forced';
	public const REASON_BETTERDOCS = 'betterdocs';

	/**
	 * Plugin basenames that count as BetterDocs.
	 */
	private const PLUGIN_BASENAMES = array(
		'betterdocs'     => 'betterdocs/betterdocs.php',
		'betterdocs-pro' => 'betterdocs-pro/betterdocs-pro.php',
	);

	/**
	 * Current standby reason; empty string = active.
	 *
	 * @var string
	 */
	private string $reason = '';

	/**
	 * Whether evaluate() ran.
	 *
	 * @var bool
	 */
	private bool $evaluated = false;

	/**
	 * Decides the mode. Call after all plugins are loaded.
	 *
	 * @return string Standby reason, empty when active.
	 */
	public function evaluate(): string {
		$reason = '';

		// BetterDocs active is no reason for standby any more (own post type and
		// taxonomies since 1.1.0): Compat\ParallelMode keeps both apart.
		if ( defined( 'FX_DOCS_FORCE_STANDBY' ) && FX_DOCS_FORCE_STANDBY ) {
			$reason = self::REASON_FORCED;
		}

		/**
		 * Filters the standby reason. Return an empty string to run in active
		 * mode, any other string to stay in standby.
		 *
		 * @param string   $reason   'forced' or ''.
		 * @param string[] $detected Detected BetterDocs components.
		 */
		$this->reason    = (string) apply_filters( 'fx_docs_standby_reason', $reason, self::detect_betterdocs() );
		$this->evaluated = true;

		return $this->reason;
	}

	/**
	 * Detects BetterDocs free and Pro.
	 *
	 * Uses the constants and classes the plugins define when their main file
	 * loads, and the active plugin lists as a fallback for setups where the
	 * plugin folder was renamed or loading failed half way.
	 *
	 * @return string[] Detected components, e.g. ['betterdocs', 'betterdocs-pro'].
	 */
	public static function detect_betterdocs(): array {
		$found = array();

		if ( defined( 'BETTERDOCS_PLUGIN_FILE' ) || defined( 'BETTERDOCS_VERSION' ) || class_exists( 'WPDeveloper\\BetterDocs\\Plugin', false ) ) {
			$found[] = 'betterdocs';
		}

		if ( defined( 'BETTERDOCS_PRO_PLUGIN_FILE' ) || defined( 'BETTERDOCS_PRO_VERSION' ) || class_exists( 'WPDeveloper\\BetterDocsPro\\Plugin', false ) ) {
			$found[] = 'betterdocs-pro';
		}

		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		foreach ( self::PLUGIN_BASENAMES as $component => $basename ) {
			if ( in_array( $basename, $active, true ) && ! in_array( $component, $found, true ) ) {
				$found[] = $component;
			}
		}

		return $found;
	}

	/**
	 * Whether the plugin is in standby.
	 */
	public function is_standby(): bool {
		if ( ! $this->evaluated ) {
			$this->evaluate();
		}

		return '' !== $this->reason;
	}

	/**
	 * Standby reason, empty when active.
	 */
	public function reason(): string {
		if ( ! $this->evaluated ) {
			$this->evaluate();
		}

		return $this->reason;
	}

	/**
	 * Registers the standby notice. Only called in standby mode.
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
	}

	/**
	 * Admin screens where the standby notice is shown.
	 *
	 * @return bool
	 */
	private function is_notice_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( null === $screen ) {
			return false;
		}

		return in_array( $screen->id, array( 'dashboard', 'plugins' ), true )
			|| \Flexium\Docs\Content\PostTypes::POST_TYPE === $screen->post_type
			|| in_array( $screen->taxonomy, array( \Flexium\Docs\Content\Taxonomies::CATEGORY, \Flexium\Docs\Content\Taxonomies::TAG, \Flexium\Docs\Content\Taxonomies::KB ), true );
	}

	/**
	 * Prints the standby notice for users who can manage plugins.
	 */
	public function render_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) || ! $this->is_notice_screen() ) {
			return;
		}

		echo wp_kses_post( $this->notice_html() );
	}

	/**
	 * Notice markup. Public so the CLI and tests can check it without a screen.
	 */
	public function notice_html(): string {
		if ( self::REASON_FORCED === $this->reason() ) {
			$message = __( 'Flexium Docs is in standby because FX_DOCS_FORCE_STANDBY is set to true (usually in wp-config.php). It does not register the docs post type, taxonomies or URLs.', 'flexium-docs' );
		} elseif ( self::REASON_BETTERDOCS === $this->reason() ) {
			$message = __( 'Flexium Docs is in standby because BetterDocs is active. To avoid conflicts it does not register the docs post type, taxonomies or URLs. Deactivate BetterDocs and BetterDocs Pro to switch Flexium Docs on.', 'flexium-docs' );
		} else {
			$message = __( 'Flexium Docs is in standby.', 'flexium-docs' );
		}

		/**
		 * Filters the URL of the cutover guide linked from the standby notice.
		 *
		 * @param string $url Default: docs/CUTOVER.md inside the plugin.
		 */
		$guide = (string) apply_filters( 'fx_docs_cutover_guide_url', FX_DOCS_URL . 'docs/CUTOVER.md' );

		return sprintf(
			'<div class="notice notice-warning fx-docs-standby-notice"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html( $message ),
			esc_url( $guide ),
			esc_html__( 'Read the cutover guide', 'flexium-docs' )
		);
	}
}

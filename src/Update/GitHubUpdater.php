<?php
/**
 * Plugin updates from the GitHub releases of the repository.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Update;

use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Settings\Settings;
use stdClass;

defined( 'ABSPATH' ) || exit;

/**
 * Feeds WordPress's own plugin updater with the latest GitHub release, so a
 * new version shows up in Plugins and Dashboard → Updates and installs with
 * "Update now" (or by auto-update) like a plugin of wordpress.org: the plugin
 * folder is replaced, the database (settings, docs, statistics) is kept.
 *
 * The release is read from the public API (`/repos/{repo}/releases/latest`,
 * drafts and pre-releases excluded) at most every 12 hours; its asset
 * `flexium-docs-{version}.zip` (built by .github/workflows/release.yml) is
 * the package. "Check again" on Dashboard → Updates skips the cache.
 * Setting `update_check` turns it off.
 */
final class GitHubUpdater implements Service {

	public const SLUG = 'flexium-docs';

	public const CACHE = 'fx_docs_update_release';

	private const TTL = 12 * HOUR_IN_SECONDS;

	private const ERROR_TTL = HOUR_IN_SECONDS;

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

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
		if ( ! $this->enabled() ) {
			return;
		}
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'inject' ) );
		add_filter( 'plugins_api', array( $this, 'info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'source_folder' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( $this, 'flush' ), 10, 0 );
		add_action( 'load-update-core.php', array( $this, 'force_check' ) );
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
	}

	/**
	 * Whether the update check runs.
	 */
	public function enabled(): bool {
		/**
		 * Filters whether new versions are looked up on GitHub.
		 *
		 * @param bool $enabled Setting `update_check` (default on).
		 */
		return (bool) apply_filters( 'fx_docs_update_check', (bool) $this->settings->get( 'update_check', true ) );
	}

	/**
	 * GitHub repository of the releases ("owner/name").
	 */
	public static function repository(): string {
		/**
		 * Filters the GitHub repository whose releases update the plugin.
		 *
		 * @param string $repository "owner/name".
		 */
		return (string) apply_filters( 'fx_docs_update_repository', 'VargaFerencINF/kezikonyv' );
	}

	/**
	 * Plugin basename (folder/file.php).
	 */
	private static function basename(): string {
		return plugin_basename( FX_DOCS_FILE );
	}

	/**
	 * The latest release: version, package URL, page, notes, date ('' values
	 * when unknown). Null when GitHub cannot be reached or has no usable
	 * release.
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array{version: string, package: string, url: string, notes: string, date: string}|null
	 */
	public function release( bool $fresh = false ): ?array {
		$cached = $fresh ? false : get_site_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return isset( $cached['version'] ) ? $cached : null;
		}

		$release = $this->fetch();
		set_site_transient( self::CACHE, null !== $release ? $release : array( 'error' => true ), null !== $release ? self::TTL : self::ERROR_TTL );

		return $release;
	}

	/**
	 * Reads the latest release from the GitHub API.
	 *
	 * @return array{version: string, package: string, url: string, notes: string, date: string}|null
	 */
	private function fetch(): ?array {
		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::repository() . '/releases/latest',
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'Flexium-Docs/' . FX_DOCS_VERSION,
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		return is_array( $data ) ? self::parse( $data ) : null;
	}

	/**
	 * Release data from a GitHub API release object.
	 *
	 * @param array<string, mixed> $data Release object.
	 * @return array{version: string, package: string, url: string, notes: string, date: string}|null
	 */
	public static function parse( array $data ): ?array {
		$version = ltrim( (string) ( $data['tag_name'] ?? '' ), 'vV' );
		if ( ! preg_match( '/^\d+(\.\d+)*([.-][0-9A-Za-z.-]+)?$/', $version ) || ! empty( $data['draft'] ) || ! empty( $data['prerelease'] ) ) {
			return null;
		}

		$package = '';
		foreach ( (array) ( $data['assets'] ?? array() ) as $asset ) {
			$name = (string) ( $asset['name'] ?? '' );
			if ( preg_match( '/^flexium-docs[-0-9.]*\.zip$/', $name ) ) {
				$package = (string) ( $asset['browser_download_url'] ?? '' );
				break;
			}
		}
		// Only the release asset of this repository on github.com is installed.
		if ( '' === $package || ! str_starts_with( strtolower( $package ), strtolower( 'https://github.com/' . self::repository() . '/releases/download/' ) ) || ! wp_http_validate_url( $package ) ) {
			return null;
		}

		return array(
			'version' => $version,
			'package' => $package,
			'url'     => (string) ( $data['html_url'] ?? '' ),
			'notes'   => (string) ( $data['body'] ?? '' ),
			'date'    => (string) ( $data['published_at'] ?? '' ),
		);
	}

	/**
	 * Update entry of the plugin.
	 *
	 * @param array{version: string, package: string, url: string, notes: string, date: string} $release Release.
	 */
	private function item( array $release ): stdClass {
		return (object) array(
			'id'            => 'github.com/' . self::repository(),
			'slug'          => self::SLUG,
			'plugin'        => self::basename(),
			'new_version'   => $release['version'],
			'url'           => $release['url'],
			'package'       => $release['package'],
			'requires'      => FX_DOCS_MIN_WP,
			'requires_php'  => FX_DOCS_MIN_PHP,
			'icons'         => array(),
			'banners'       => array(),
			'banners_rtl'   => array(),
			'compatibility' => new stdClass(),
		);
	}

	/**
	 * Adds the plugin to the update list when GitHub has a newer version
	 * (and to `no_update` otherwise, so the auto-update toggle shows).
	 *
	 * @param mixed $transient Value of the update_plugins transient.
	 * @return mixed
	 */
	public function inject( $transient ) {
		if ( ! is_object( $transient ) || ! isset( $transient->checked ) || ! is_array( $transient->checked ) ) {
			return $transient;
		}

		$release = $this->release();
		if ( null === $release ) {
			return $transient;
		}

		$installed = (string) ( $transient->checked[ self::basename() ] ?? FX_DOCS_VERSION );
		$item      = $this->item( $release );
		if ( version_compare( $release['version'], $installed, '>' ) ) {
			$transient->response                     = is_array( $transient->response ?? null ) ? $transient->response : array();
			$transient->response[ self::basename() ] = $item;
			unset( $transient->no_update[ self::basename() ] );
		} else {
			$item->new_version                        = $installed;
			$transient->no_update                     = is_array( $transient->no_update ?? null ) ? $transient->no_update : array();
			$transient->no_update[ self::basename() ] = $item;
			unset( $transient->response[ self::basename() ] );
		}

		return $transient;
	}

	/**
	 * "View details" window of Plugins / Updates.
	 *
	 * @param false|object|array<string, mixed> $result Earlier result.
	 * @param string                            $action API action.
	 * @param object                            $args   Request arguments.
	 * @return false|object|array<string, mixed>
	 */
	public function info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}

		$release = $this->release();
		$version = null !== $release ? $release['version'] : FX_DOCS_VERSION;

		return (object) array(
			'name'          => 'Flexium Docs',
			'slug'          => self::SLUG,
			'version'       => $version,
			'author'        => 'TTC-Soft Kft.',
			'homepage'      => 'https://github.com/' . self::repository(),
			'requires'      => FX_DOCS_MIN_WP,
			'requires_php'  => FX_DOCS_MIN_PHP,
			'last_updated'  => null !== $release ? $release['date'] : '',
			'download_link' => null !== $release ? $release['package'] : '',
			'sections'      => array(
				'changelog' => null !== $release && '' !== trim( $release['notes'] )
					? self::markdown( $release['notes'] )
					: '<p>' . esc_html__( 'No release notes.', 'flexium-docs' ) . '</p>',
			),
			'banners'       => array(),
		);
	}

	/**
	 * Minimal Markdown (headings, lists, bold, code, paragraphs) of the
	 * release notes as safe HTML.
	 *
	 * @param string $text Markdown.
	 */
	public static function markdown( string $text ): string {
		$html   = '';
		$list   = false;
		$para   = array();
		$end    = static function () use ( &$html, &$list, &$para ): void {
			if ( array() !== $para ) {
				$html .= '<p>' . implode( ' ', $para ) . '</p>';
				$para  = array();
			}
			if ( $list ) {
				$html .= '</ul>';
				$list  = false;
			}
		};
		$inline = static function ( string $line ): string {
			$line = esc_html( $line );
			$line = (string) preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $line );

			return (string) preg_replace( '/`([^`]+)`/', '<code>$1</code>', $line );
		};

		foreach ( preg_split( '/\R/', $text ) as $line ) {
			$line = rtrim( (string) $line );
			if ( '' === trim( $line ) ) {
				$end();
			} elseif ( preg_match( '/^#{1,6}\s+(.*)$/', $line, $m ) ) {
				$end();
				$html .= '<h4>' . $inline( $m[1] ) . '</h4>';
			} elseif ( preg_match( '/^\s*[-*]\s+(.*)$/', $line, $m ) ) {
				if ( array() !== $para ) {
					$html .= '<p>' . implode( ' ', $para ) . '</p>';
					$para  = array();
				}
				if ( ! $list ) {
					$html .= '<ul>';
					$list  = true;
				}
				$html .= '<li>' . $inline( $m[1] ) . '</li>';
			} else {
				if ( $list ) {
					$html .= '</ul>';
					$list  = false;
				}
				$para[] = $inline( trim( $line ) );
			}
		}
		$end();

		return $html;
	}

	/**
	 * Keeps the plugin folder name when the package unpacks into another
	 * folder (the release zip already holds flexium-docs/).
	 *
	 * @param string|\WP_Error $source        Unpacked folder.
	 * @param string           $remote_source Parent of it.
	 * @param object           $upgrader      Upgrader.
	 * @param array            $hook_extra    Extra data (plugin basename).
	 * @return string|\WP_Error
	 */
	public function source_folder( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;

		if ( is_wp_error( $source ) || self::basename() !== ( $hook_extra['plugin'] ?? '' ) || ! $wp_filesystem ) {
			return $source;
		}
		$folder = dirname( self::basename() );
		if ( '.' === $folder || basename( untrailingslashit( (string) $source ) ) === $folder ) {
			return $source;
		}

		$target = trailingslashit( (string) $remote_source ) . $folder . '/';

		return $wp_filesystem->move( (string) $source, $target, true ) ? $target : $source;
	}

	/**
	 * Drops the cached release (after an update, "Check again").
	 */
	public function flush(): void {
		delete_site_transient( self::CACHE );
	}

	/**
	 * Dashboard → Updates → "Check again" reads GitHub again.
	 */
	public function force_check(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Core's own read-only parameter.
		if ( isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ) ) {
			$this->flush();
		}
	}

	/**
	 * "Check for updates" link in the plugin row.
	 *
	 * @param array<int, string> $links Row links.
	 * @param string             $file  Plugin basename.
	 * @return array<int, string>
	 */
	public function row_meta( $links, $file ): array {
		$links = (array) $links;
		if ( self::basename() === $file && current_user_can( 'update_plugins' ) ) {
			$links[] = sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'update-core.php?force-check=1' ) ), esc_html__( 'Check for updates', 'flexium-docs' ) );
		}

		return $links;
	}
}

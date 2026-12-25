<?php
/**
 * Parallel (test) mode next to BetterDocs.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Compat;

use Flexium\Docs\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Flexium Docs keeps its content in its own post type and taxonomies
 * (`fx_doc`, `fx_doc_category`, `fx_doc_tag`, `fx_knowledge_base`), so it can
 * run on the same site as BetterDocs without touching its data.
 *
 * In parallel mode (setting `parallel_mode`, always on while BetterDocs is
 * active) every docs URL lives under the test base (setting `parallel_base`,
 * default `/dokumentacio-teszt/`), the pages are noindex and left out of the
 * sitemaps, and nothing answers on the BetterDocs addresses (no old-base
 * rules, no `?p=` redirects). After BetterDocs is removed, turning the switch
 * off moves the docs to the real base (`docs_base`, `/dokumentacio/`).
 *
 * While BetterDocs is active the switch is stored as on, so removing
 * BetterDocs never moves the docs by itself: the switch is turned off on
 * Docs → Settings when the new docs should take over.
 */
final class ParallelMode {

	/**
	 * Option set when the docs went live (parallel mode off, BetterDocs gone).
	 */
	public const LIVE_OPTION = 'fx_docs_live_since';

	/**
	 * Cached BetterDocs detection of this request.
	 *
	 * @var bool|null
	 */
	private static ?bool $forced = null;

	/**
	 * Whether BetterDocs is active (parallel mode cannot be turned off).
	 */
	public static function forced(): bool {
		if ( null === self::$forced ) {
			// After the go-live (parallel mode turned off with BetterDocs gone)
			// a BetterDocs that is switched on again, even briefly, no longer
			// moves the live docs back to the test base (the admin notice of
			// the guard still warns about it).
			self::$forced = ! get_option( self::LIVE_OPTION ) && array() !== BetterDocsGuard::detect_betterdocs();
		}

		return self::$forced;
	}

	/**
	 * Forgets the cached detection (tests, plugin (de)activation in one request).
	 */
	public static function reset(): void {
		self::$forced = null;
	}

	/**
	 * Whether parallel mode is on.
	 *
	 * @param Settings $settings Settings.
	 */
	public static function active( Settings $settings ): bool {
		/**
		 * Filters whether Flexium Docs runs in parallel (test) mode.
		 *
		 * @param bool $active Setting `parallel_mode`, or true while BetterDocs is active.
		 */
		return (bool) apply_filters( 'fx_docs_parallel_mode', self::forced() || (bool) $settings->get( 'parallel_mode', false ) );
	}

	/**
	 * The URL base in use: the test base in parallel mode, else `docs_base`.
	 *
	 * @param Settings $settings Settings.
	 */
	public static function base( Settings $settings ): string {
		$base = (string) $settings->get( 'docs_base', 'dokumentacio' );
		if ( ! self::active( $settings ) ) {
			return $base;
		}
		$test = (string) $settings->get( 'parallel_base', 'dokumentacio-teszt' );

		return '' !== $test && $test !== $base ? $test : $base . '-teszt';
	}

	/**
	 * Stores the switch as on while BetterDocs is active (once).
	 *
	 * @param Settings $settings Settings.
	 */
	public static function persist( Settings $settings ): void {
		if ( self::forced() && ! $settings->get( 'parallel_mode', false ) ) {
			$settings->update( array( 'parallel_mode' => true ) );
		}
	}

	/**
	 * Remembers the go-live: parallel mode is off and BetterDocs is not
	 * active. Called after the switch is turned off on Docs → Settings and
	 * once by the 1.8.9 upgrade (sites that went live before).
	 *
	 * @param Settings $settings Settings.
	 */
	public static function mark_live( Settings $settings ): void {
		if ( ! get_option( self::LIVE_OPTION ) && ! (bool) $settings->get( 'parallel_mode', false ) && array() === BetterDocsGuard::detect_betterdocs() ) {
			update_option( self::LIVE_OPTION, time(), false );
		}
	}
}

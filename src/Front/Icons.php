<?php
/**
 * Line icons used by the templates (from the Claude Design mockups).
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Front;

defined( 'ABSPATH' ) || exit;

/**
 * Inline SVG icons (lucide-style, stroke = currentColor).
 */
final class Icons {

	/**
	 * Name => [viewBox, stroke-width, inner markup].
	 */
	private const ICONS = array(
		'book'        => array( '0 0 24 24', '1.8', '<path d="M12 7v14"></path><path d="M16 12h2"></path><path d="M16 8h2"></path><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"></path><path d="M6 12h2"></path><path d="M6 8h2"></path>' ),
		'search'      => array( '0 0 24 24', '2', '<circle cx="11" cy="11" r="8"></circle><path d="m21 21-4.3-4.3"></path>' ),
		'monitor-cog' => array( '0 0 24 24', '2', '<path d="M12 17v4"></path><path d="m15.2 4.9-.9-.4"></path><path d="m15.2 7.1-.9.4"></path><path d="m16.9 3.2-.4-.9"></path><path d="m16.9 8.8-.4.9"></path><path d="m19.5 2.3-.4.9"></path><path d="m19.5 9.7-.4-.9"></path><path d="m21.7 4.5-.9.4"></path><path d="m21.7 7.5-.9-.4"></path><path d="M22 13v2a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7"></path><path d="M8 21h8"></path><circle cx="18" cy="6" r="3"></circle>' ),
		'layout-grid' => array( '0 0 24 24', '2', '<rect width="7" height="7" x="3" y="3" rx="1"></rect><rect width="7" height="7" x="14" y="3" rx="1"></rect><rect width="7" height="7" x="14" y="14" rx="1"></rect><rect width="7" height="7" x="3" y="14" rx="1"></rect>' ),
		'blocks'      => array( '0 0 24 24', '2', '<rect width="7" height="7" x="14" y="3" rx="1"></rect><path d="M10 21V8a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-5a1 1 0 0 0-1-1H3"></path>' ),
		'circle-play' => array( '0 0 24 24', '2', '<circle cx="12" cy="12" r="10"></circle><polygon points="10 8 16 12 10 16 10 8"></polygon>' ),
		'folder-open' => array( '0 0 24 24', '1.8', '<path d="m6 14 1.5-2.9A2 2 0 0 1 9.24 10H20a2 2 0 0 1 1.94 2.5l-1.54 6a2 2 0 0 1-1.95 1.5H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h3.9a2 2 0 0 1 1.69.9l.81 1.2a2 2 0 0 0 1.67.9H18a2 2 0 0 1 2 2v2"></path>' ),
		'close'       => array( '0 0 24 24', '2', '<path d="M18 6 6 18"></path><path d="m6 6 12 12"></path>' ),
		'folder'      => array( '0 0 24 24', '1.8', '<path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"></path>' ),
		'sidebar'     => array( '0 0 24 24', '2', '<rect width="18" height="18" x="3" y="3" rx="2"></rect><path d="M9 3v18"></path>' ),
		'file-text'   => array( '0 0 24 24', '1.8', '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"></path><path d="M14 2v4a2 2 0 0 0 2 2h4"></path><path d="M10 9H8"></path><path d="M16 13H8"></path><path d="M16 17H8"></path>' ),
		'calendar'    => array( '0 0 24 24', '2', '<path d="M21 7.5V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h3.5"></path><path d="M16 2v4"></path><path d="M8 2v4"></path><path d="M3 10h5"></path><path d="M17.5 17.5 16 16.3V14"></path><circle cx="16" cy="16" r="6"></circle>' ),
		'facebook'    => array( '0 0 24 24', '1.9', '<path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"></path>' ),
		'x'           => array( '0 0 24 24', '1.9', '<path d="M4 4l11.7 16H20L8.3 4z"></path><path d="M4 20l6.8-6.8"></path><path d="M20 4l-6.8 6.8"></path>' ),
		'linkedin'    => array( '0 0 24 24', '1.9', '<path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6z"></path><rect width="4" height="12" x="2" y="9"></rect><circle cx="4" cy="4" r="2"></circle>' ),
		'pinterest'   => array( '0 0 24 24', '1.9', '<circle cx="12" cy="12" r="10"></circle><path d="M10.6 20.8l1.9-8.1"></path><path d="M9.6 15.2c-1.5-.7-2.3-2-2.3-3.8 0-3 2.4-5.1 5.3-5.1 2.8 0 4.7 1.9 4.7 4.4 0 2.9-1.6 5-3.8 5-1.2 0-2-.8-1.8-1.9"></path>' ),
		'arrow-right' => array( '0 0 24 24', '2', '<path d="M5 12h14"></path><path d="m12 5 7 7-7 7"></path>' ),
		'clock'       => array( '0 0 24 24', '1.9', '<circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline>' ),
		'download'    => array( '0 0 24 24', '1.9', '<path d="M12 15V3"></path><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><path d="m7 10 5 5 5-5"></path>' ),
		'printer'     => array( '0 0 24 24', '1.9', '<path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><path d="M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6"></path><rect x="6" y="14" width="12" height="8" rx="1"></rect>' ),
		'thumbs-up'   => array( '0 0 24 24', '1.9', '<path d="M7 10v12"></path><path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88Z"></path>' ),
		'thumbs-down' => array( '0 0 24 24', '1.9', '<path d="M17 14V2"></path><path d="M9 18.12 10 14H4.17a2 2 0 0 1-1.92-2.56l2.33-8A2 2 0 0 1 6.5 2H20a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2.76a2 2 0 0 0-1.79 1.11L12 22a3.13 3.13 0 0 1-3-3.88Z"></path>' ),
		'life-buoy'   => array( '0 0 24 24', '1.8', '<circle cx="12" cy="12" r="10"></circle><path d="m4.93 4.93 4.24 4.24"></path><path d="m14.83 9.17 4.24-4.24"></path><path d="m14.83 14.83 4.24 4.24"></path><path d="m9.17 14.83-4.24 4.24"></path><circle cx="12" cy="12" r="4"></circle>' ),
		'list'        => array( '0 0 24 24', '2', '<path d="M3 12h.01"></path><path d="M3 18h.01"></path><path d="M3 6h.01"></path><path d="M8 12h13"></path><path d="M8 18h13"></path><path d="M8 6h13"></path>' ),
		'files'       => array( '0 0 24 24', '2', '<path d="M20 7h-3a2 2 0 0 1-2-2V2"></path><path d="M9 18a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h7l4 4v10a2 2 0 0 1-2 2Z"></path><path d="M3 7.6v12.8A1.6 1.6 0 0 0 4.6 22h9.8"></path>' ),
	);

	/**
	 * Icon names, also the choices of the landing group icon setting.
	 *
	 * @return string[]
	 */
	public static function names(): array {
		return array_keys( self::ICONS );
	}

	/**
	 * Whether a value is a known icon (template icon or `lucide:` icon).
	 *
	 * @param string $name Icon value.
	 */
	public static function valid( string $name ): bool {
		return IconLibrary::is_library( $name ) ? IconLibrary::exists( $name ) : in_array( $name, self::names(), true );
	}

	/**
	 * SVG markup of an icon ('' for unknown names). Decorative: aria-hidden.
	 * Names with the `lucide:` prefix come from the bundled icon set
	 * (IconLibrary), the others from the template icons below.
	 *
	 * @param string $name Icon name (`folder` or `lucide:truck`).
	 * @param int    $size Width/height in px.
	 */
	public static function svg( string $name, int $size = 20 ): string {
		/**
		 * Filters the icon set. Add or replace icons as
		 * `$icons['name'] = [ '0 0 24 24', '2', '<path d="…"/>' ]`.
		 *
		 * @param array<string, string[]> $icons Icons.
		 */
		if ( IconLibrary::is_library( $name ) ) {
			$inner = IconLibrary::inner( $name );
			if ( '' === $inner ) {
				return '';
			}
			$view_box = '0 0 24 24';
			$stroke   = '2';
		} else {
			$icons = (array) apply_filters( 'fx_docs_icons', self::ICONS );
			if ( ! isset( $icons[ $name ] ) ) {
				return '';
			}

			list( $view_box, $stroke, $inner ) = $icons[ $name ];
		}

		return sprintf(
			'<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%1$d" viewBox="%2$s" fill="none" stroke="currentColor" stroke-width="%3$s" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%4$s</svg>',
			$size,
			esc_attr( $view_box ),
			esc_attr( $stroke ),
			$inner
		);
	}

	/**
	 * Allowed markup of the icons for wp_kses().
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html(): array {
		$common = array(
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
		);

		return array(
			'svg'      => array_merge(
				$common,
				array(
					'xmlns'       => true,
					'width'       => true,
					'height'      => true,
					'viewbox'     => true,
					'aria-hidden' => true,
					'focusable'   => true,
					'class'       => true,
				)
			),
			'path'     => array_merge( $common, array( 'd' => true ) ),
			'circle'   => array_merge(
				$common,
				array(
					'cx' => true,
					'cy' => true,
					'r'  => true,
				)
			),
			'rect'     => array_merge(
				$common,
				array(
					'width'  => true,
					'height' => true,
					'x'      => true,
					'y'      => true,
					'rx'     => true,
					'ry'     => true,
				)
			),
			'ellipse'  => array_merge(
				$common,
				array(
					'cx' => true,
					'cy' => true,
					'rx' => true,
					'ry' => true,
				)
			),
			'polygon'  => array_merge( $common, array( 'points' => true ) ),
			'polyline' => array_merge( $common, array( 'points' => true ) ),
			'line'     => array_merge(
				$common,
				array(
					'x1' => true,
					'x2' => true,
					'y1' => true,
					'y2' => true,
				)
			),
		);
	}

	/**
	 * Data URI of an icon for <img src> (default category icon).
	 *
	 * @param string $name  Icon name.
	 * @param string $color Stroke colour.
	 */
	public static function data_uri( string $name, string $color = '#1a1a1a' ): string {
		$svg = str_replace( 'currentColor', $color, self::svg( $name, 48 ) );

		return 'data:image/svg+xml,' . rawurlencode( $svg );
	}
}

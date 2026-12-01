<?php
/**
 * Theme header / footer for classic and block themes.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Classic themes: get_header() / get_footer(). Block themes have no
 * header.php; the page is wrapped like a block template (wp_head,
 * header/footer template parts, wp_footer), so no deprecation notice is
 * triggered and the theme's header and footer still show.
 */
final class Theme {

	/**
	 * Whether the active theme is a block theme without a classic header.php.
	 */
	public static function is_block(): bool {
		// Not locate_template(): it falls back to wp-includes/theme-compat/header.php.
		$has_header = is_readable( get_stylesheet_directory() . '/header.php' ) || is_readable( get_template_directory() . '/header.php' );

		return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && ! $has_header;
	}

	/**
	 * Footer template part rendered before wp_head (block themes).
	 *
	 * @var string
	 */
	private static string $footer_html = '';

	/**
	 * Renders a block template part into a string.
	 *
	 * @param string $part Template part slug.
	 */
	private static function render_part( string $part ): string {
		ob_start();
		block_template_part( $part );
		$html = (string) ob_get_clean();

		// Same wrapper as core's template part block (<header> / <footer>),
		// so theme and print styles target it the usual way.
		$tag = 'footer' === $part ? 'footer' : 'header';

		return '' === trim( $html ) ? '' : '<' . $tag . ' class="wp-block-template-part">' . $html . '</' . $tag . '>';
	}

	/**
	 * Opens the page (theme header).
	 *
	 * Block themes: like core's template-canvas.php, the template parts are
	 * rendered before wp_head(), so the styles and script modules they enqueue
	 * (e.g. the navigation block's interactivity module) reach the head and the
	 * import map.
	 */
	public static function header(): void {
		if ( ! self::is_block() ) {
			get_header();
			return;
		}

		$header_html       = self::render_part( 'header' );
		self::$footer_html = self::render_part( 'footer' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
		<?php wp_body_open(); ?>
<div class="wp-site-blocks">
		<?php
		echo $header_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered block markup of the theme.
		echo '<main class="wp-block-group fx-docs-main" id="wp--skip-link--target">';
	}

	/**
	 * Closes the page (theme footer).
	 */
	public static function footer(): void {
		if ( ! self::is_block() ) {
			get_footer();
			return;
		}

		echo '</main>';
		echo self::$footer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered block markup of the theme.
		?>
</div>
		<?php wp_footer(); ?>
</body>
</html>
		<?php
	}
}

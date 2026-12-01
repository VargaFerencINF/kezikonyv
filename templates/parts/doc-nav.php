<?php
/**
 * Previous / next doc in the category (mockup: nav.docs-navigation).
 *
 * Override: {theme}/flexium-docs/parts/doc-nav.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { prev: ?WP_Post, next: ?WP_Post }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_prev = $args['prev'] ?? null;
$fx_docs_next = $args['next'] ?? null;
if ( ! $fx_docs_prev instanceof WP_Post && ! $fx_docs_next instanceof WP_Post ) {
	return;
}
?>
<nav class="docs-navigation" id="s06-navigacio" aria-label="<?php esc_attr_e( 'Docs navigation', 'flexium-docs' ); ?>" data-slot="doc-navigation">
	<?php if ( $fx_docs_prev instanceof WP_Post ) : ?>
		<a href="<?php echo esc_url( (string) get_permalink( $fx_docs_prev ) ); ?>" rel="prev"><span class="fxa-dir" aria-hidden="true"><?php fx_docs_icon( 'arrow-right', 20 ); ?></span><span><span class="fx-docs-sr"><?php esc_html_e( 'Previous:', 'flexium-docs' ); ?> </span><?php echo esc_html( get_the_title( $fx_docs_prev ) ); ?></span></a>
	<?php endif; ?>
	<?php if ( $fx_docs_next instanceof WP_Post ) : ?>
		<a href="<?php echo esc_url( (string) get_permalink( $fx_docs_next ) ); ?>" rel="next"><span><span class="fx-docs-sr"><?php esc_html_e( 'Next:', 'flexium-docs' ); ?> </span><?php echo esc_html( get_the_title( $fx_docs_next ) ); ?></span><span class="fxa-dir" aria-hidden="true"><?php fx_docs_icon( 'arrow-right', 20 ); ?></span></a>
	<?php endif; ?>
</nav>

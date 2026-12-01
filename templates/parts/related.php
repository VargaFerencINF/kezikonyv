<?php
/**
 * Related docs box in the right rail (mockup: the popular docs box, .fxa-pop).
 *
 * Override: {theme}/flexium-docs/parts/related.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { docs: WP_Post[], title: string }
 */

defined( 'ABSPATH' ) || exit;
?>
<nav class="fxa-pop betterdocs-popular-articles-wrapper" id="s09-kapcsolodo" aria-labelledby="fxa-pop-t" data-slot="related-docs">
	<p class="fxa-rail-t betterdocs-popular-articles-heading" id="fxa-pop-t"><span class="fxa-rail-ic" aria-hidden="true"><?php fx_docs_icon( 'files', 16 ); ?></span><span><?php echo esc_html( (string) ( $args['title'] ?? '' ) ); ?></span></p>
	<ul class="betterdocs-articles-list">
		<?php foreach ( (array) ( $args['docs'] ?? array() ) as $fx_docs_item ) : ?>
			<li><a href="<?php echo esc_url( (string) get_permalink( $fx_docs_item ) ); ?>"><span><?php echo esc_html( get_the_title( $fx_docs_item ) ); ?></span></a></li>
		<?php endforeach; ?>
	</ul>
</nav>

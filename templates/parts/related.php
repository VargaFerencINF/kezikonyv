<?php
/**
 * Related / popular docs box (mockup: the popular docs box, .fxa-pop): the
 * doc rail and [fx_docs_popular].
 *
 * Override: {theme}/flexium-docs/parts/related.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { docs: WP_Post[], title: string, id: string (default s09-kapcsolodo), slot: string }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_box_id = (string) ( $args['id'] ?? 's09-kapcsolodo' );
?>
<nav class="fxa-pop betterdocs-popular-articles-wrapper" id="<?php echo esc_attr( $fx_docs_box_id ); ?>" aria-labelledby="<?php echo esc_attr( $fx_docs_box_id ); ?>-t" data-slot="<?php echo esc_attr( (string) ( $args['slot'] ?? 'related-docs' ) ); ?>">
	<p class="fxa-rail-t betterdocs-popular-articles-heading" id="<?php echo esc_attr( $fx_docs_box_id ); ?>-t"><span class="fxa-rail-ic" aria-hidden="true"><?php fx_docs_icon( 'files', 16 ); ?></span><span><?php echo esc_html( (string) ( $args['title'] ?? '' ) ); ?></span></p>
	<ul class="betterdocs-articles-list">
		<?php foreach ( (array) ( $args['docs'] ?? array() ) as $fx_docs_item ) : ?>
			<li><a href="<?php echo esc_url( (string) get_permalink( $fx_docs_item ) ); ?>"><span><?php echo esc_html( get_the_title( $fx_docs_item ) ); ?></span></a></li>
		<?php endforeach; ?>
	</ul>
</nav>

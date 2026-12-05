<?php
/**
 * Hero of the KB home and the docs root: the header photo (or a soft colour
 * band) with a clean, centered search box (fixek2: no folder card, no fade,
 * as on the old site). The H1 is kept for screen readers and SEO.
 *
 * Override: {theme}/flexium-docs/parts/hero.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { title: string, kb: ?WP_Term, image: string }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_image = (string) ( $args['image'] ?? '' );
?>
<section class="fxd-hero fx-docs-hero-clean<?php echo '' === $fx_docs_image ? ' fxd-hero--nophoto' : ''; ?>" id="s01-hero">
	<?php if ( '' !== $fx_docs_image ) : ?>
		<div class="fxd-photo" aria-hidden="true"><div class="fxd-photo-img" style="background-image:url('<?php echo esc_url( $fx_docs_image ); ?>')"></div></div>
	<?php endif; ?>
	<div class="fxd-in fx-docs-hero-in">
		<h1 class="fxd-h1 fx-docs-sr"><?php echo esc_html( (string) $args['title'] ); ?></h1>
		<?php if ( fx_docs_view()->component( 'search', $args['kb'] ?? null ) ) : ?>
			<div class="fxd-search fx-docs-hero-search"><div class="fx-docs-sc" data-slot="search"><?php fx_docs_get_template_part( 'search', array( 'kb' => $args['kb'] ?? null ) ); ?></div></div>
		<?php endif; ?>
	</div>
</section>

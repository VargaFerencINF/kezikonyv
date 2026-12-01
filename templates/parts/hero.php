<?php
/**
 * Hero of the KB home and the docs root (mockup: .fxd-hero): photo, white
 * folder card with the H1 and the search.
 *
 * Override: {theme}/flexium-docs/parts/hero.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { title: string, kb: ?WP_Term, image: string }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_image = (string) ( $args['image'] ?? '' );
?>
<section class="fxd-hero<?php echo '' === $fx_docs_image ? ' fxd-hero--nophoto' : ''; ?>" id="s01-hero">
	<?php if ( '' !== $fx_docs_image ) : ?>
		<div class="fxd-photo" aria-hidden="true"><div class="fxd-photo-img" style="background-image:url('<?php echo esc_url( $fx_docs_image ); ?>')"></div></div>
	<?php endif; ?>
	<div class="fxd-in">
		<div class="fxd-card">
			<div class="fxd-card-tab" aria-hidden="true"><span class="fxd-tab-ic"><?php fx_docs_icon( 'book', 22 ); ?></span></div>
			<h1 class="fxd-h1"><?php echo esc_html( (string) $args['title'] ); ?></h1>
			<?php if ( fx_docs_view()->component( 'search', $args['kb'] ?? null ) ) : ?>
				<div class="fxd-search"><div class="fx-docs-sc" data-slot="search"><?php fx_docs_get_template_part( 'search', array( 'kb' => $args['kb'] ?? null ) ); ?></div></div>
			<?php endif; ?>
		</div>
	</div>
</section>

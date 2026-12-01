<?php
/**
 * Share links of a doc (mockup: .betterdocs-social-share).
 *
 * Override: {theme}/flexium-docs/parts/share.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { links: array<int, array{label: string, icon: string, url: string}> }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_links = (array) ( $args['links'] ?? array() );
if ( array() === $fx_docs_links ) {
	return;
}
?>
<div class="betterdocs-social-share" id="s08-megosztas" data-slot="share" role="group" aria-labelledby="fxa-share-t">
	<div class="betterdocs-social-share-heading"><p class="betterdocs-social-share-title-tag" id="fxa-share-t"><?php esc_html_e( 'Share this doc:', 'flexium-docs' ); ?></p></div>
	<ul class="betterdocs-social-share-links">
		<?php foreach ( $fx_docs_links as $fx_docs_link ) : ?>
			<li><a href="<?php echo esc_url( $fx_docs_link['url'] ); ?>" target="_blank" rel="noopener" aria-label="<?php echo esc_attr( $fx_docs_link['label'] ); ?>"><?php fx_docs_icon( $fx_docs_link['icon'], 17 ); ?></a></li>
		<?php endforeach; ?>
	</ul>
</div>

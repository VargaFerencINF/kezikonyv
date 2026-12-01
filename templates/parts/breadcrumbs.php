<?php
/**
 * Breadcrumbs (mockup: .fxc-bc).
 *
 * Override: {theme}/flexium-docs/parts/breadcrumbs.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { items: array<int, array{label: string, url: string, current: bool}> }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_items = (array) ( $args['items'] ?? array() );
if ( array() === $fx_docs_items ) {
	return;
}
?>
<nav class="fxc-bc" aria-label="<?php esc_attr_e( 'Breadcrumb', 'flexium-docs' ); ?>" data-slot="breadcrumb">
	<ol>
		<?php foreach ( $fx_docs_items as $fx_docs_item ) : ?>
			<li>
				<?php if ( $fx_docs_item['current'] && '' === $fx_docs_item['url'] ) : ?>
					<span aria-current="page"><?php echo esc_html( $fx_docs_item['label'] ); ?></span>
				<?php else : ?>
					<a href="<?php echo esc_url( $fx_docs_item['url'] ); ?>"<?php echo $fx_docs_item['current'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $fx_docs_item['label'] ); ?></a>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ol>
</nav>

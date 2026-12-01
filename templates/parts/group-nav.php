<?php
/**
 * Floating group navigation of the KB home (mockup: .fxd-nav).
 *
 * Override: {theme}/flexium-docs/parts/group-nav.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { groups: array }
 */

defined( 'ABSPATH' ) || exit;
?>
<nav class="fxd-nav" id="s02-csoport-nav" aria-label="<?php esc_attr_e( 'Category groups', 'flexium-docs' ); ?>">
	<div class="fxd-nav-pill">
		<button class="fxd-nav-search" type="button" aria-label="<?php esc_attr_e( 'Search', 'flexium-docs' ); ?>"><?php fx_docs_icon( 'search', 20 ); ?></button>
		<ul class="fxd-nav-list">
			<li class="fxd-nav-ind" aria-hidden="true"></li>
			<?php foreach ( (array) $args['groups'] as $fx_docs_group ) : ?>
				<li><a class="fxd-chip" href="#<?php echo esc_attr( $fx_docs_group['id'] ); ?>"><span class="fxd-chip-ic"><?php fx_docs_icon( $fx_docs_group['icon'], 16 ); ?></span><span class="fxd-chip-t"><?php echo esc_html( '' !== $fx_docs_group['label'] ? $fx_docs_group['label'] : __( 'Categories', 'flexium-docs' ) ); ?></span></a></li>
			<?php endforeach; ?>
		</ul>
	</div>
</nav>

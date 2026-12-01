<?php
/**
 * A sub-category on its parent's archive (recursive): level 0 = folder with
 * an H2 tab (mockup: .fxc-grp), deeper levels = nested panels with H3/H4
 * (mockup: .fxc-sub). The heading button collapses the body.
 *
 * Override: {theme}/flexium-docs/parts/subcategory.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { node: array, level: int, index: int }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_view  = fx_docs_view();
$fx_docs_node  = $args['node'];
$fx_docs_level = (int) ( $args['level'] ?? 0 );
$fx_docs_id    = 'fxc-cat-' . $fx_docs_node['slug'];
$fx_docs_docs  = $fx_docs_view->docs( $fx_docs_node['docs'] );
$fx_docs_video = array() !== $fx_docs_docs && count( array_filter( $fx_docs_docs, array( $fx_docs_view, 'is_video' ) ) ) === count( $fx_docs_docs );

$fx_docs_children = static function () use ( $fx_docs_node, $fx_docs_level ): void {
	if ( array() === $fx_docs_node['children'] ) {
		return;
	}
	echo '<div class="fxc-subs">';
	foreach ( $fx_docs_node['children'] as $fx_docs_i => $fx_docs_child ) {
		fx_docs_get_template_part(
			'subcategory',
			array(
				'node'  => $fx_docs_child,
				'level' => $fx_docs_level + 1,
				'index' => $fx_docs_i,
			)
		);
	}
	echo '</div>';
};

$fx_docs_toggle  = sprintf(
	'<button class="fxc-tg" type="button" id="%1$s-h" aria-expanded="true" aria-controls="%1$s-b"><span class="fxc-tg-t">%2$s</span><span class="fxc-chev" aria-hidden="true"></span></button>',
	esc_attr( $fx_docs_id ),
	esc_html( $fx_docs_node['name'] )
);
$fx_docs_allowed = array(
	'button' => array(
		'class'         => true,
		'type'          => true,
		'id'            => true,
		'aria-expanded' => true,
		'aria-controls' => true,
	),
	'span'   => array(
		'class'       => true,
		'aria-hidden' => true,
	),
);

if ( 0 === $fx_docs_level ) :
	?>
	<section class="fxc-grp fxc-grp--<?php echo 0 === ( (int) ( $args['index'] ?? 0 ) % 2 ) ? 'a' : 'b'; ?>" id="<?php echo esc_attr( $fx_docs_id ); ?>" data-slot="subcategory" aria-labelledby="<?php echo esc_attr( $fx_docs_id ); ?>-h">
		<div class="fxc-grp-tab"><span class="fxc-grp-ic" aria-hidden="true"><?php fx_docs_icon( $fx_docs_video ? 'circle-play' : 'folder', 20 ); ?></span><h2 class="fxc-h2"><?php echo wp_kses( $fx_docs_toggle, $fx_docs_allowed ); ?></h2><span class="fxc-pill"><?php echo esc_html( number_format_i18n( (int) $fx_docs_node['total'] ) ); ?></span></div>
		<div class="fxc-grp-body" id="<?php echo esc_attr( $fx_docs_id ); ?>-b">
			<?php fx_docs_get_template_part( 'doc-list', array( 'ids' => $fx_docs_node['docs'] ) ); ?>
			<?php $fx_docs_children(); ?>
		</div>
	</section>
	<?php
else :
	$fx_docs_tag = 1 === $fx_docs_level ? 'h3' : 'h4';
	?>
	<section class="fxc-sub" id="<?php echo esc_attr( $fx_docs_id ); ?>" data-slot="subcategory" aria-labelledby="<?php echo esc_attr( $fx_docs_id ); ?>-h">
		<div class="fxc-sub-head"><<?php echo esc_attr( $fx_docs_tag ); ?> class="fxc-h3"><?php echo wp_kses( $fx_docs_toggle, $fx_docs_allowed ); ?></<?php echo esc_attr( $fx_docs_tag ); ?>><span class="fxc-pill"><?php echo esc_html( number_format_i18n( (int) $fx_docs_node['total'] ) ); ?></span></div>
		<div class="fxc-sub-body" id="<?php echo esc_attr( $fx_docs_id ); ?>-b">
			<?php
			fx_docs_get_template_part(
				'doc-list',
				array(
					'ids'        => $fx_docs_node['docs'],
					'one_column' => true,
				)
			);
			$fx_docs_children();
			?>
		</div>
	</section>
	<?php
endif;

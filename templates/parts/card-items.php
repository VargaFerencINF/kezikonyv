<?php
/**
 * Docs and nested sub-categories inside a category card (recursive).
 * Sub-categories open and close with the landing script (mockup behaviour).
 *
 * Override: {theme}/flexium-docs/parts/card-items.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { ids: int[], children: array }
 */

defined( 'ABSPATH' ) || exit;

foreach ( fx_docs_view()->docs( (array) $args['ids'] ) as $fx_docs_doc ) :
	?>
	<li><i class="far fa-file-alt" aria-hidden="true"></i><a href="<?php echo esc_url( (string) get_permalink( $fx_docs_doc ) ); ?>"><span><?php echo esc_html( get_the_title( $fx_docs_doc ) ); ?></span></a></li>
	<?php
endforeach;

foreach ( (array) $args['children'] as $fx_docs_child ) :
	?>
	<li class="betterdocs-nested-category-wrapper" data-bd-term-id="<?php echo esc_attr( (string) $fx_docs_child['id'] ); ?>">
		<span class="betterdocs-nested-category-title"><a href="#"><?php echo esc_html( $fx_docs_child['name'] ); ?></a></span>
		<ul class="betterdocs-nested-category-list" style="display:none">
			<?php
			fx_docs_get_template_part(
				'card-items',
				array(
					'ids'      => $fx_docs_child['docs'],
					'children' => $fx_docs_child['children'],
				)
			);
			?>
		</ul>
	</li>
	<?php
endforeach;

<?php
/**
 * One landing group as a folder with an H2 tab and category cards
 * (mockup: .fxd-sec > .fxd-folder).
 *
 * Override: {theme}/flexium-docs/parts/group-folder.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { group: array, index: int, last: bool, title: string, limit: int, title_tag: string }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_group = $args['group'];
$fx_docs_index = (int) $args['index'];
$fx_docs_class = 'fxd-sec' . ( 0 === $fx_docs_index ? ' fxd-sec--first' : '' ) . ( ! empty( $args['last'] ) ? ' fxd-sec--last' : '' );
?>
<section class="<?php echo esc_attr( $fx_docs_class ); ?>" id="<?php echo esc_attr( $fx_docs_group['id'] ); ?>" aria-labelledby="<?php echo esc_attr( $fx_docs_group['id'] ); ?>-h">
	<div class="fxd-in">
		<div class="fxd-folder fxd-folder--<?php echo 0 === $fx_docs_index % 2 ? 'a' : 'b'; ?> fxd-folder--t<?php echo esc_attr( (string) ( $fx_docs_index % 4 ) ); ?>">
			<div class="fxd-tab"><span class="fxd-tab-ic" aria-hidden="true"><?php fx_docs_icon( $fx_docs_group['icon'], 22 ); ?></span><h2 class="fxd-h2" id="<?php echo esc_attr( $fx_docs_group['id'] ); ?>-h"><?php echo esc_html( (string) $args['title'] ); ?></h2></div>
			<div class="fxd-folder-body">
				<div class="fx-docs-sc">
					<div class="betterdocs-category-grid-wrapper">
						<div class="betterdocs-category-grid-inner-wrapper betterdocs-category-grid grid layout-flex">
							<?php
							foreach ( $fx_docs_group['nodes'] as $fx_docs_node ) {
								fx_docs_get_template_part(
									'category-card',
									array(
										'node'      => $fx_docs_node,
										'limit'     => (int) $args['limit'],
										'title_tag' => (string) $args['title_tag'],
									)
								);
							}
							?>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</section>

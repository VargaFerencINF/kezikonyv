<?php
/**
 * Category sidebar of category and doc pages (mockup: .fxc-side), drawer on
 * mobile. Top-level categories in landing groups; the one holding the
 * current page is open with its tree. The other categories carry their tree
 * too (closed): the toggle, and with JavaScript the name as well
 * (assets/js/sidebar-expand.js), opens it in place without loading the
 * category page; the first item of such a tree links to that page.
 *
 * Override: {theme}/flexium-docs/parts/sidebar.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { kb: WP_Term, mode: 'category'|'single', sidebar: array (View::sidebar()) }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_kb      = $args['kb'];
$fx_docs_sidebar = $args['sidebar'];
$fx_docs_mode    = (string) ( $args['mode'] ?? 'category' );
?>
<aside class="fxc-side" id="s03-kategoriak">
	<div class="fxc-side-in">
		<div class="fxc-drawer-head"><span class="fxc-drawer-ic" aria-hidden="true"><?php fx_docs_icon( 'book', 20 ); ?></span><button class="fxc-close" type="button" aria-label="<?php esc_attr_e( 'Close', 'flexium-docs' ); ?>"><?php fx_docs_icon( 'close', 20 ); ?></button></div>
		<nav class="fxc-nav" aria-label="<?php echo esc_attr( $fx_docs_kb->name ); ?>" data-slot="sidebar-categories">
			<?php foreach ( $fx_docs_sidebar['groups'] as $fx_docs_group ) : ?>
				<div class="fxc-ngrp">
					<?php if ( '' !== $fx_docs_group['label'] ) : ?>
						<p class="fxc-ngrp-t"><span class="fxc-ngrp-ic" aria-hidden="true"><?php fx_docs_icon( $fx_docs_group['icon'], 15 ); ?></span><?php echo esc_html( $fx_docs_group['label'] ); ?></p>
					<?php endif; ?>
					<ul class="fxc-cats">
						<?php foreach ( $fx_docs_group['nodes'] as $fx_docs_node ) : ?>
							<?php
							$fx_docs_is_current = $fx_docs_node['id'] === $fx_docs_sidebar['current_root'];
							$fx_docs_is_page    = $fx_docs_is_current && 'category' === $fx_docs_mode && $fx_docs_node['id'] === $fx_docs_sidebar['current_category'];
							$fx_docs_url        = get_term_link( $fx_docs_node['id'], \Flexium\Docs\Content\Taxonomies::CATEGORY );
							// The current tree keeps the mockup's id; the others get one per category.
							$fx_docs_tree_id = $fx_docs_is_current ? 'fxc-tree' : 'fxc-tree-' . $fx_docs_node['id'];
							?>
							<li class="fxc-cat<?php echo $fx_docs_is_current ? ' is-current is-open' : ''; ?>">
								<div class="fxc-cat-row">
									<a class="fxc-cat-a" href="<?php echo esc_url( is_string( $fx_docs_url ) ? $fx_docs_url : '' ); ?>"<?php echo $fx_docs_is_page ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $fx_docs_node['name'] ); ?></a>
									<span class="fxc-pill"><?php echo esc_html( number_format_i18n( (int) $fx_docs_node['total'] ) ); ?></span>
									<button class="fxc-cat-tg" type="button" aria-expanded="<?php echo $fx_docs_is_current ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $fx_docs_tree_id ); ?>" aria-label="<?php echo esc_attr( $fx_docs_node['name'] ); ?>"><span class="fxc-chev" aria-hidden="true"></span></button>
								</div>
								<ul class="fxc-tree" id="<?php echo esc_attr( $fx_docs_tree_id ); ?>">
									<?php if ( ! $fx_docs_is_current ) : ?>
										<li class="fxc-tree-g"><a class="fxc-tree-grp fx-docs-tree-page" href="<?php echo esc_url( is_string( $fx_docs_url ) ? $fx_docs_url : '' ); ?>"><?php esc_html_e( 'Open the category page', 'flexium-docs' ); ?></a></li>
									<?php endif; ?>
									<?php
									fx_docs_get_template_part(
										'sidebar-tree',
										array(
											'node'    => $fx_docs_node,
											'mode'    => $fx_docs_is_current ? ( $fx_docs_is_page ? 'anchors' : $fx_docs_mode ) : 'category',
											'sidebar' => $fx_docs_sidebar,
										)
									);
									?>
								</ul>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endforeach; ?>
		</nav>
	</div>
</aside>

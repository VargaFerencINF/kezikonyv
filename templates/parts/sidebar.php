<?php
/**
 * Category sidebar of category and doc pages (mockup: .fxc-side), drawer on
 * mobile. Top-level categories in landing groups; the one holding the
 * current page is open with its tree.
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
							?>
							<li class="fxc-cat<?php echo $fx_docs_is_current ? ' is-current is-open' : ''; ?>">
								<div class="fxc-cat-row">
									<a class="fxc-cat-a" href="<?php echo esc_url( is_string( $fx_docs_url ) ? $fx_docs_url : '' ); ?>"<?php echo $fx_docs_is_page ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $fx_docs_node['name'] ); ?></a>
									<span class="fxc-pill"><?php echo esc_html( number_format_i18n( (int) $fx_docs_node['total'] ) ); ?></span>
									<?php if ( $fx_docs_is_current ) : ?>
										<button class="fxc-cat-tg" type="button" aria-expanded="true" aria-controls="fxc-tree" aria-label="<?php echo esc_attr( $fx_docs_node['name'] ); ?>"><span class="fxc-chev" aria-hidden="true"></span></button>
									<?php endif; ?>
								</div>
								<?php if ( $fx_docs_is_current ) : ?>
									<ul class="fxc-tree" id="fxc-tree">
										<?php
										fx_docs_get_template_part(
											'sidebar-tree',
											array(
												'node'    => $fx_docs_node,
												'mode'    => $fx_docs_is_page ? 'anchors' : $fx_docs_mode,
												'sidebar' => $fx_docs_sidebar,
											)
										);
										?>
									</ul>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endforeach; ?>
		</nav>
	</div>
</aside>

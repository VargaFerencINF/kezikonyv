<?php
/**
 * Items of the open category in the sidebar (recursive).
 *
 * Modes:
 * - anchors:  on the category's own page: its docs + in-page links to the
 *             sub-category sections (scroll-spy, mockup category page);
 * - single:   on a doc page: docs + collapsible sub-categories (mockup doc page);
 * - category: on a sub-category page: docs + links to sub-category pages.
 *
 * Override: {theme}/flexium-docs/parts/sidebar-tree.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args { node: array, mode: string, sidebar: array, depth: int }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_node    = $args['node'];
$fx_docs_mode    = (string) $args['mode'];
$fx_docs_sidebar = $args['sidebar'];
$fx_docs_depth   = (int) ( $args['depth'] ?? 0 );

foreach ( fx_docs_view()->docs( $fx_docs_node['docs'] ) as $fx_docs_doc ) :
	$fx_docs_current = $fx_docs_doc->ID === $fx_docs_sidebar['current_doc'];
	?>
	<li><a class="fxc-tree-doc" href="<?php echo esc_url( (string) get_permalink( $fx_docs_doc ) ); ?>"<?php echo $fx_docs_current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( get_the_title( $fx_docs_doc ) ); ?></a></li>
	<?php
endforeach;

foreach ( $fx_docs_node['children'] as $fx_docs_child ) :
	if ( 'anchors' === $fx_docs_mode ) :
		?>
		<li class="fxc-tree-g"><a class="fxc-tree-grp<?php echo $fx_docs_depth > 0 ? ' fxc-tree-grp--sub' : ''; ?>" href="#fxc-cat-<?php echo esc_attr( $fx_docs_child['slug'] ); ?>" data-spy="fxc-cat-<?php echo esc_attr( $fx_docs_child['slug'] ); ?>"><?php echo esc_html( $fx_docs_child['name'] ); ?></a>
			<?php if ( array() !== $fx_docs_child['children'] ) : ?>
				<ul>
					<?php foreach ( $fx_docs_child['children'] as $fx_docs_grand ) : ?>
						<li><a class="fxc-tree-grp fxc-tree-grp--sub" href="#fxc-cat-<?php echo esc_attr( $fx_docs_grand['slug'] ); ?>" data-spy="fxc-cat-<?php echo esc_attr( $fx_docs_grand['slug'] ); ?>"><?php echo esc_html( $fx_docs_grand['name'] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</li>
		<?php
	elseif ( 'single' === $fx_docs_mode ) :
		$fx_docs_list_id = 'fxc-g-' . $fx_docs_child['slug'];
		?>
		<li><button class="fxc-tree-tg" type="button" aria-expanded="false" aria-controls="<?php echo esc_attr( $fx_docs_list_id ); ?>"><?php echo esc_html( $fx_docs_child['name'] ); ?><span class="fxc-chev" aria-hidden="true"></span></button>
			<ul id="<?php echo esc_attr( $fx_docs_list_id ); ?>" hidden>
				<?php
				fx_docs_get_template_part(
					'sidebar-tree',
					array(
						'node'    => $fx_docs_child,
						'mode'    => $fx_docs_mode,
						'sidebar' => $fx_docs_sidebar,
						'depth'   => $fx_docs_depth + 1,
					)
				);
				?>
			</ul>
		</li>
		<?php
	else :
		$fx_docs_is_current = $fx_docs_child['id'] === $fx_docs_sidebar['current_category'];
		$fx_docs_url        = get_term_link( $fx_docs_child['id'], \Flexium\Docs\Content\Taxonomies::CATEGORY );
		?>
		<li class="fxc-tree-g"><a class="fxc-tree-grp<?php echo $fx_docs_depth > 0 ? ' fxc-tree-grp--sub' : ''; ?><?php echo $fx_docs_is_current ? ' is-active' : ''; ?>" href="<?php echo esc_url( is_string( $fx_docs_url ) ? $fx_docs_url : '' ); ?>"<?php echo $fx_docs_is_current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $fx_docs_child['name'] ); ?></a>
			<?php if ( array() !== $fx_docs_child['children'] ) : ?>
				<ul>
					<?php
					fx_docs_get_template_part(
						'sidebar-tree',
						array(
							'node'    => array_merge( $fx_docs_child, array( 'docs' => array() ) ),
							'mode'    => $fx_docs_mode,
							'sidebar' => $fx_docs_sidebar,
							'depth'   => $fx_docs_depth + 1,
						)
					);
					?>
				</ul>
			<?php endif; ?>
		</li>
		<?php
	endif;
endforeach;

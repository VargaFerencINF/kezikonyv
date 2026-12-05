<?php
/**
 * Knowledge base home (mockup: flexium-kezikonyv-fooldal-v2.html):
 * hero with H1 + search, floating group nav, one folder per landing group
 * with category cards.
 *
 * Override: {theme}/flexium-docs/kb-home.php
 *
 * @package Flexium\Docs
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_view     = fx_docs_view();
$fx_docs_kb       = get_queried_object();
$fx_docs_settings = $fx_docs_view->kb_settings( $fx_docs_kb );
$fx_docs_groups   = $fx_docs_view->groups( $fx_docs_kb, true );
$fx_docs_image    = $fx_docs_view->header_image( $fx_docs_kb );

fx_docs_header();
?>
<div class="fx-docs fx-docs-home fx-docs--bleed" id="fx-docs-home">
	<?php
	/** Fires at the start of the KB home. */
	do_action( 'fx_docs_before_kb_home', $fx_docs_kb );

	fx_docs_get_template_part(
		'hero',
		array(
			'title' => $fx_docs_kb->name,
			'kb'    => $fx_docs_kb,
			'image' => $fx_docs_image,
		)
	);

	if ( count( $fx_docs_groups ) > 1 ) {
		fx_docs_get_template_part( 'group-nav', array( 'groups' => $fx_docs_groups ) );
	}

	$fx_docs_last = count( $fx_docs_groups ) - 1;
	foreach ( $fx_docs_groups as $fx_docs_i => $fx_docs_group ) {
		fx_docs_get_template_part(
			'group-folder',
			array(
				'group'     => $fx_docs_group,
				'index'     => $fx_docs_i,
				'last'      => $fx_docs_i === $fx_docs_last,
				'title'     => '' !== $fx_docs_group['label'] ? $fx_docs_group['label'] : __( 'Categories', 'flexium-docs' ),
				'limit'     => (int) $fx_docs_settings['docs_per_card'],
				'title_tag' => (string) $fx_docs_settings['card_title_tag'],
			)
		);
	}

	if ( array() === $fx_docs_groups ) :
		?>
		<section class="fxd-sec fxd-sec--first fxd-sec--last"><div class="fxd-in"><p class="fx-docs-empty"><?php esc_html_e( 'This knowledge base has no categories yet.', 'flexium-docs' ); ?></p></div></section>
		<?php
	endif;

	/** Fires at the end of the KB home. */
	do_action( 'fx_docs_after_kb_home', $fx_docs_kb );
	?>
</div>
<?php
fx_docs_footer();

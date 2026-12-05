<?php
/**
 * Light page header of category, tag and doc pages (mockup: .fxc-head):
 * breadcrumbs, icon + H1 (+ count), description or updated date, search,
 * and the KB header image in a folder frame.
 *
 * Override: {theme}/flexium-docs/parts/header.php
 *
 * @package Flexium\Docs
 * @var array<string, mixed> $args {
 *     title: string, icon: string, count: ?int, description: string (HTML),
 *     updated: ?WP_Post, kb: ?WP_Term, image: string, title_id: string
 * }
 */

defined( 'ABSPATH' ) || exit;

$fx_docs_view  = fx_docs_view();
$fx_docs_image = (string) ( $args['image'] ?? '' );
$fx_docs_count = $args['count'] ?? null;
// Full-width cover (setting header_cover) instead of the framed photo.
$fx_docs_cover = '' !== $fx_docs_image && (bool) fx_docs_get_setting( 'header_cover', true );
?>
<header class="fxc-head<?php echo $fx_docs_cover ? ' fxc-head--cover' : ''; ?>" id="s01-fejlec">
	<?php if ( $fx_docs_cover ) : ?>
		<div class="fx-docs-cover" aria-hidden="true" style="background-image:url('<?php echo esc_url( $fx_docs_image ); ?>')"></div>
	<?php endif; ?>
	<div class="fxd-in fxc-head-in<?php echo '' === $fx_docs_image || $fx_docs_cover ? ' fxc-head-in--nophoto' : ''; ?>">
		<div class="fxc-head-main"<?php echo ( $args['updated'] ?? null ) instanceof WP_Post ? ' data-fx-docs-url="' . esc_attr( (string) get_permalink( $args['updated'] ) ) . '"' : ''; ?>>
			<?php
			fx_docs_get_template_part( 'breadcrumbs', array( 'items' => $fx_docs_view->breadcrumbs() ) );

			/** Fires before the page title in the docs header. */
			do_action( 'fx_docs_header_before_title', $args );
			?>
			<div class="fxc-title">
				<span class="fxc-title-ic" aria-hidden="true"><?php fx_docs_icon( (string) ( $args['icon'] ?? 'folder-open' ), 26 ); ?></span>
				<h1 class="fxd-h1 fxc-h1"<?php echo ! empty( $args['title_id'] ) ? ' id="' . esc_attr( $args['title_id'] ) . '"' : ''; ?>><?php echo esc_html( (string) ( $args['title'] ?? '' ) ); ?></h1>
				<?php if ( null !== $fx_docs_count ) : ?>
					<span class="fxc-count" data-slot="category-count"><span class="fxc-count-ic" aria-hidden="true"></span><span class="fx-docs-sr"><?php esc_html_e( 'Docs:', 'flexium-docs' ); ?> </span><?php echo esc_html( number_format_i18n( (int) $fx_docs_count ) ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( ( $args['updated'] ?? null ) instanceof WP_Post ) : ?>
				<?php
				fx_docs_get_template_part( 'updated', array( 'doc' => $args['updated'] ) );

				/** Fires after the "Updated on" line of a doc header (reading time, print). */
				do_action( 'fx_docs_header_after_meta', $args );
				?>
			<?php else : ?>
				<div class="fxc-desc" data-slot="category-description"><?php echo wp_kses_post( (string) ( $args['description'] ?? '' ) ); ?></div>
			<?php endif; ?>
			<?php if ( $fx_docs_view->component( 'search', $args['kb'] ?? null ) ) : ?>
				<div class="fxc-search fx-docs-sc" data-slot="search">
					<?php fx_docs_get_template_part( 'search', array( 'kb' => $args['kb'] ?? null ) ); ?>
				</div>
			<?php endif; ?>
		</div>
		<?php if ( '' !== $fx_docs_image && ! $fx_docs_cover ) : ?>
			<div class="fxc-photo" aria-hidden="true"><span class="fxc-photo-tab"><span class="fxc-photo-tab-ic"><?php fx_docs_icon( 'book', 20 ); ?></span></span><span class="fxc-photo-img" style="background-image:url('<?php echo esc_url( $fx_docs_image ); ?>')"></span></div>
		<?php endif; ?>
	</div>
</header>

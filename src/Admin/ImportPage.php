<?php
/**
 * Docs → Import admin page.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Admin;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Import\ContentReset;
use Flexium\Docs\Import\Importer;
use Flexium\Docs\Import\Job;
use Flexium\Docs\Rest\FeedbackController;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Imports a BetterDocs export from the admin, the same way as
 * `wp fx-docs import-betterdocs`:
 * 1. upload the export (.xml or .zip) and optionally the docs index (.csv);
 * 2. check the dry-run report (what is created, updated, unchanged,
 *    edited here since the last import);
 * 3. run it in steps (REST, assets/js/admin-import.js) with progress;
 *    the uploaded files are removed at the end or on cancel.
 * Administrators only (`manage_options`).
 */
final class ImportPage implements Service {

	public const SLUG = 'fx-docs-import';

	private const CAPABILITY = 'manage_options';

	/**
	 * Importer.
	 *
	 * @var Importer
	 */
	private Importer $importer;

	/**
	 * Constructor.
	 *
	 * @param Importer $importer Importer.
	 */
	public function __construct( Importer $importer ) {
		$this->importer = $importer;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_fx_docs_import_upload', array( $this, 'upload' ) );
		add_action( 'admin_post_fx_docs_import_cancel', array( $this, 'cancel' ) );
		add_action( 'admin_post_fx_docs_content_reset', array( $this, 'reset' ) );
	}

	/**
	 * Adds the page under Docs.
	 */
	public function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::POST_TYPE,
			__( 'Import from BetterDocs', 'flexium-docs' ),
			__( 'Import', 'flexium-docs' ),
			self::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Script and styles on this page.
	 *
	 * @param string $hook Page hook.
	 */
	public function enqueue( $hook ): void {
		if ( ! str_ends_with( (string) $hook, '_page_' . self::SLUG ) ) {
			return;
		}

		wp_enqueue_style( 'fx-docs-admin', FX_DOCS_URL . 'assets/css/admin.css', array(), FX_DOCS_VERSION );
		wp_enqueue_script(
			'fx-docs-admin-import',
			FX_DOCS_URL . 'assets/js/admin-import.js',
			array(),
			FX_DOCS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			'fx-docs-admin-import',
			'window.fxDocsImport=' . wp_json_encode(
				array(
					'rest'   => esc_url_raw( rest_url( FeedbackController::NAMESPACE . '/import/step' ) ),
					'nonce'  => wp_create_nonce( 'wp_rest' ),
					'labels' => self::labels(),
					'i18n'   => array(
						'terms'    => __( 'Importing knowledge bases, categories and tags…', 'flexium-docs' ),
						/* translators: 1: docs done, 2: all docs. */
						'docs'     => __( 'Importing docs: %1$d of %2$d…', 'flexium-docs' ),
						'finalize' => __( 'Finishing: doc order, addresses, links, search index…', 'flexium-docs' ),
						'done'     => __( 'Import finished. The uploaded files were removed.', 'flexium-docs' ),
						'error'    => __( 'The import stopped:', 'flexium-docs' ),
						'retry'    => __( 'Continue', 'flexium-docs' ),
						'leave'    => __( 'The import is running. Leaving the page stops it (it can be continued).', 'flexium-docs' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Labels of the result counts.
	 *
	 * @return array<string, string>
	 */
	private static function labels(): array {
		return array(
			Taxonomies::KB . '_created'       => __( 'Knowledge bases created', 'flexium-docs' ),
			Taxonomies::KB . '_updated'       => __( 'Knowledge bases updated', 'flexium-docs' ),
			Taxonomies::CATEGORY . '_created' => __( 'Categories created', 'flexium-docs' ),
			Taxonomies::CATEGORY . '_updated' => __( 'Categories updated', 'flexium-docs' ),
			Taxonomies::TAG . '_created'      => __( 'Tags created', 'flexium-docs' ),
			Taxonomies::TAG . '_updated'      => __( 'Tags updated', 'flexium-docs' ),
			Taxonomies::KB . '_kept'          => __( 'Knowledge bases kept as they are', 'flexium-docs' ),
			Taxonomies::CATEGORY . '_kept'    => __( 'Categories kept as they are', 'flexium-docs' ),
			Taxonomies::TAG . '_kept'         => __( 'Tags kept as they are', 'flexium-docs' ),
			'new_roots'                       => __( 'New top-level categories (put them on a tab: Docs → Landing page)', 'flexium-docs' ),
			'term_errors'                     => __( 'Terms that failed', 'flexium-docs' ),
			'missing_parent'                  => __( 'Categories without their parent in the export', 'flexium-docs' ),
			'docs_created'                    => __( 'Docs created', 'flexium-docs' ),
			'docs_updated'                    => __( 'Docs updated', 'flexium-docs' ),
			'docs_unchanged'                  => __( 'Docs unchanged', 'flexium-docs' ),
			'docs_conflict'                   => __( 'Docs skipped (edited here)', 'flexium-docs' ),
			'docs_failed'                     => __( 'Docs that failed', 'flexium-docs' ),
			'doc_orders'                      => __( 'Categories with doc order', 'flexium-docs' ),
			'url_categories'                  => __( 'Docs with URL category', 'flexium-docs' ),
			'links'                           => __( 'Links rewritten', 'flexium-docs' ),
			'links_missing'                   => __( 'Links to docs not in the export', 'flexium-docs' ),
			'icons'                           => __( 'Category icons taken over', 'flexium-docs' ),
			'kb_images'                       => __( 'Knowledge base header images taken over', 'flexium-docs' ),
			'media_local'                     => __( 'Image addresses pointed to this site', 'flexium-docs' ),
			'media_missing'                   => __( 'Image addresses without a local file', 'flexium-docs' ),
		);
	}

	/**
	 * Stores the upload (admin-post.php?action=fx_docs_import_upload).
	 */
	public function upload(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to import docs.', 'flexium-docs' ), 403 );
		}
		check_admin_referer( 'fx_docs_import_upload' );

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- $_FILES entries are validated by Job::create().
		$file = isset( $_FILES['fx_docs_import_file'] ) && is_array( $_FILES['fx_docs_import_file'] ) ? $_FILES['fx_docs_import_file'] : array();
		$csv  = isset( $_FILES['fx_docs_import_index'] ) && is_array( $_FILES['fx_docs_import_index'] ) ? $_FILES['fx_docs_import_index'] : null;
		// phpcs:enable

		$error = '';
		try {
			Job::create(
				$file,
				$csv,
				array(
					'mode'   => isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'merge',
					'media'  => isset( $_POST['media'] ) ? sanitize_key( wp_unslash( $_POST['media'] ) ) : 'keep',
					'author' => isset( $_POST['author'] ) ? absint( $_POST['author'] ) : 0,
				)
			);
		} catch ( RuntimeException $e ) {
			$error = $e->getMessage();
		}
		if ( '' !== $error ) {
			set_transient( 'fx_docs_import_notice_' . get_current_user_id(), $error, MINUTE_IN_SECONDS * 5 );
		}

		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Cancels the pending import (admin-post.php?action=fx_docs_import_cancel).
	 */
	public function cancel(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to import docs.', 'flexium-docs' ), 403 );
		}
		check_admin_referer( 'fx_docs_import_cancel' );
		Job::delete();

		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Removes all docs content (admin-post.php?action=fx_docs_content_reset).
	 */
	public function reset(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to import docs.', 'flexium-docs' ), 403 );
		}
		check_admin_referer( 'fx_docs_content_reset' );

		$typed = isset( $_POST['confirm'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) ) : '';
		$key   = 'fx_docs_import_notice_' . get_current_user_id();
		if ( mb_strtolower( $typed, 'UTF-8' ) !== mb_strtolower( self::confirm_word(), 'UTF-8' ) ) {
			/* translators: %s: the word to type. */
			set_transient( $key, sprintf( __( 'Nothing was removed: type %s into the box to confirm.', 'flexium-docs' ), self::confirm_word() ), MINUTE_IN_SECONDS * 5 );
		} else {
			$removed = ContentReset::run();
			/* translators: 1: docs, 2: categories, 3: tags, 4: knowledge bases. */
			set_transient( $key . '_ok', sprintf( __( 'Removed %1$d docs, %2$d categories, %3$d tags and %4$d knowledge bases, with the statistics and the search index. You can import a fresh export now.', 'flexium-docs' ), $removed['docs'], $removed['categories'], $removed['tags'], $removed['knowledge_bases'] ), MINUTE_IN_SECONDS * 5 );
		}

		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * The word to type before the reset (translated: TÖRLÉS).
	 */
	private static function confirm_word(): string {
		return _x( 'DELETE', 'confirmation word of Start over on Docs → Import', 'flexium-docs' );
	}

	/**
	 * "Start over": removes all docs content before a fresh import.
	 */
	private function render_reset(): void {
		$counts = ContentReset::counts();
		if ( 0 === array_sum( $counts ) ) {
			return;
		}
		?>
		<div class="fx-docs-import-reset">
			<h2><?php esc_html_e( 'Start over', 'flexium-docs' ); ?></h2>
			<p>
				<?php
				/* translators: 1: docs, 2: categories, 3: tags, 4: knowledge bases. */
				echo esc_html( sprintf( __( 'Removes all %1$d docs (drafts and trash included), %2$d categories, %3$d tags and %4$d knowledge bases of Flexium Docs, with the home page tabs, icons, order, statistics and search index, so the next import starts from nothing. Kept: the settings, the synonym dictionary, the media library and everything of BetterDocs. This cannot be undone: make a backup of the database first.', 'flexium-docs' ), $counts['docs'], $counts['categories'], $counts['tags'], $counts['knowledge_bases'] ) );
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="fx_docs_content_reset">
				<?php wp_nonce_field( 'fx_docs_content_reset' ); ?>
				<label for="fx-docs-reset-confirm">
					<?php
					/* translators: %s: the word to type. */
					echo esc_html( sprintf( __( 'Type %s to confirm:', 'flexium-docs' ), self::confirm_word() ) );
					?>
				</label>
				<input type="text" id="fx-docs-reset-confirm" name="confirm" autocomplete="off" required class="regular-text">
				<?php submit_button( __( 'Delete all docs content', 'flexium-docs' ), 'delete', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Address of the page.
	 */
	private static function url(): string {
		return add_query_arg(
			array(
				'post_type' => PostTypes::POST_TYPE,
				'page'      => self::SLUG,
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Renders the page.
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to import docs.', 'flexium-docs' ), 403 );
		}

		$notice_key = 'fx_docs_import_notice_' . get_current_user_id();
		$notice     = (string) get_transient( $notice_key );
		delete_transient( $notice_key );
		$success = (string) get_transient( $notice_key . '_ok' );
		delete_transient( $notice_key . '_ok' );

		$plan = null;
		$job  = null;
		try {
			$job  = Job::current();
			$data = null !== $job ? Job::load() : null;
			$plan = null !== $data ? $this->importer->plan( $data['reader'], $data['options'] ) : null;
		} catch ( RuntimeException $e ) {
			$notice = $e->getMessage();
			Job::delete();
			$job = null;
		}
		$last = get_option( 'fx_docs_import_last' );
		?>
		<div class="wrap fx-docs-import">
			<h1><?php esc_html_e( 'Import from BetterDocs', 'flexium-docs' ); ?></h1>
			<?php if ( '' !== $notice ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>
			<?php if ( '' !== $success ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( $success ); ?></p></div>
			<?php endif; ?>
			<p class="fx-docs-import-intro"><?php esc_html_e( 'Imports the knowledge bases, categories, tags and docs of a BetterDocs export. It can be run again with a newer export: changed docs are updated, nothing is duplicated, and docs edited on this site since their import are kept unless you choose to overwrite them.', 'flexium-docs' ); ?></p>
			<?php if ( is_array( $last ) && ! empty( $last['time'] ) ) : ?>
				<p>
					<?php
					/* translators: 1: source site, 2: date and time. */
					echo esc_html( sprintf( __( 'Last import: %1$s, %2$s', 'flexium-docs' ), (string) $last['source'], wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] ) ) );
					?>
				</p>
			<?php endif; ?>

			<?php
			if ( null === $plan ) {
				$this->render_upload();
				$this->render_reset();
			} else {
				$this->render_plan( (array) $job, $plan );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Step 1: upload form.
	 */
	private function render_upload(): void {
		?>
		<h2><?php esc_html_e( '1. Upload the export', 'flexium-docs' ); ?></h2>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="fx_docs_import_upload">
			<?php wp_nonce_field( 'fx_docs_import_upload' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="fx-docs-import-file"><?php esc_html_e( 'Export file', 'flexium-docs' ); ?></label></th>
					<td>
						<input type="file" id="fx-docs-import-file" name="fx_docs_import_file" accept=".xml,.zip" required aria-describedby="fx-docs-import-file-desc">
						<p class="description" id="fx-docs-import-file-desc">
							<?php
							/* translators: %s: maximum upload size. */
							echo esc_html( sprintf( __( 'The BetterDocs export (.xml), or a .zip with the .xml and the docs index. Maximum size: %s.', 'flexium-docs' ), size_format( wp_max_upload_size() ) ) );
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="fx-docs-import-index"><?php esc_html_e( 'Docs index (optional)', 'flexium-docs' ); ?></label></th>
					<td>
						<input type="file" id="fx-docs-import-index" name="fx_docs_import_index" accept=".csv" aria-describedby="fx-docs-import-index-desc">
						<p class="description" id="fx-docs-import-index-desc"><?php esc_html_e( 'CSV with id, modified and link columns. BetterDocs exports have no modification dates; without this file the "Updated on" date of every doc becomes its publish date.', 'flexium-docs' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Existing content', 'flexium-docs' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Existing content', 'flexium-docs' ); ?></legend>
							<label><input type="radio" name="mode" value="merge" checked> <strong><?php esc_html_e( 'Extend (recommended)', 'flexium-docs' ); ?></strong></label>
							<p class="description"><?php esc_html_e( 'New knowledge bases, categories and docs are added. What is already here keeps its structure: categories, tabs, order and the places of the docs do not change; the text of a doc is updated when it changed on the old site and was not edited here.', 'flexium-docs' ); ?></p>
							<label><input type="radio" name="mode" value="sync"> <?php esc_html_e( 'Full sync', 'flexium-docs' ); ?></label>
							<p class="description"><?php esc_html_e( 'The old site wins for the structure too: names, parents and order of the categories and the categories of the docs are set again from the export.', 'flexium-docs' ); ?></p>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Images', 'flexium-docs' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Images', 'flexium-docs' ); ?></legend>
							<label><input type="radio" name="media" value="keep" checked> <?php esc_html_e( 'Keep the image addresses of the old site', 'flexium-docs' ); ?></label><br>
							<label><input type="radio" name="media" value="local"> <?php esc_html_e( 'Point them to this site (the uploads folder of the old site was copied here)', 'flexium-docs' ); ?></label>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="fx-docs-import-author"><?php esc_html_e( 'Author of unknown users', 'flexium-docs' ); ?></label></th>
					<td>
						<?php
						wp_dropdown_users(
							array(
								'name'       => 'author',
								'id'         => 'fx-docs-import-author',
								'selected'   => get_current_user_id(),
								'capability' => array( 'edit_posts' ),
							)
						);
						?>
						<p class="description"><?php esc_html_e( 'Docs keep their author when a user with the same login exists here.', 'flexium-docs' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Upload and check', 'flexium-docs' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Step 2–3: dry-run report and the run.
	 *
	 * @param array<string, mixed> $job  Job.
	 * @param array<string, mixed> $plan Dry-run report.
	 */
	private function render_plan( array $job, array $plan ): void {
		$names = array(
			Taxonomies::KB       => __( 'Knowledge bases', 'flexium-docs' ),
			Taxonomies::CATEGORY => __( 'Categories', 'flexium-docs' ),
			Taxonomies::TAG      => __( 'Tags', 'flexium-docs' ),
		);
		$docs  = (array) $plan['docs'];
		?>
		<h2><?php esc_html_e( '2. Check', 'flexium-docs' ); ?></h2>
		<p>
			<?php
			/* translators: 1: file name, 2: source site. */
			echo esc_html( sprintf( __( 'File: %1$s, exported from %2$s.', 'flexium-docs' ), (string) $job['name'], (string) $plan['source'] ) );
			?>
		</p>
		<p class="fx-docs-import-mode"><strong><?php echo esc_html( 'sync' === ( $plan['mode'] ?? 'merge' ) ? __( 'Mode: full sync (the export also sets the structure again).', 'flexium-docs' ) : __( 'Mode: extend (new content is added, the structure built here stays).', 'flexium-docs' ) ); ?></strong></p>
		<table class="widefat striped fx-docs-import-plan">
			<caption class="screen-reader-text"><?php esc_html_e( 'What the import does', 'flexium-docs' ); ?></caption>
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Content', 'flexium-docs' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'New', 'flexium-docs' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Updated', 'flexium-docs' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Unchanged', 'flexium-docs' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Edited here', 'flexium-docs' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( array_keys( $names ) as $taxonomy ) :
					if ( ! isset( $plan['terms'][ $taxonomy ] ) ) {
						continue;
					}
					$counts = (array) $plan['terms'][ $taxonomy ];
					?>
					<tr>
						<th scope="row"><?php echo esc_html( $names[ $taxonomy ] ); ?></th>
						<td class="num"><?php echo esc_html( number_format_i18n( (int) ( $counts['create'] ?? 0 ) ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( (int) ( $counts['update'] ?? 0 ) ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( (int) ( $counts['keep'] ?? 0 ) ) ); ?></td>
						<td class="num">–</td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Docs', 'flexium-docs' ); ?></th>
					<td class="num"><?php echo esc_html( number_format_i18n( (int) $docs['create'] ) ); ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( (int) $docs['update'] ) ); ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( (int) $docs['unchanged'] ) ); ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( (int) $docs['conflict'] ) ); ?></td>
				</tr>
			</tbody>
		</table>
		<ul class="fx-docs-import-facts">
			<?php foreach ( (array) $plan['skipped'] as $type => $count ) : ?>
				<?php /* translators: 1: number, 2: content type. */ ?>
				<li><?php echo esc_html( sprintf( __( 'Not imported: %1$d × %2$s', 'flexium-docs' ), (int) $count, (string) $type ) ); ?></li>
			<?php endforeach; ?>
			<?php /* translators: %d: number of links. */ ?>
			<li><?php echo esc_html( sprintf( __( 'Links between docs to rewrite: %d', 'flexium-docs' ), (int) $plan['links'] ) ); ?></li>
			<?php /* translators: %d: number of images. */ ?>
			<li><?php echo esc_html( sprintf( __( 'Images in the docs: %d', 'flexium-docs' ), (int) $plan['images'] ) ); ?></li>
			<?php /* translators: %d: number of images. */ ?>
			<li><?php echo esc_html( sprintf( __( 'Category icons and header images found on this site: %d', 'flexium-docs' ), (int) ( $plan['term_images'] ?? 0 ) ) ); ?></li>
			<?php if ( 'local' === ( $job['options']['media'] ?? '' ) ) : ?>
				<?php /* translators: %d: number of image addresses. */ ?>
				<li><?php echo esc_html( sprintf( __( 'Image addresses found in this site\'s uploads: %d', 'flexium-docs' ), (int) $plan['media'] ) ); ?></li>
			<?php endif; ?>
		</ul>
		<?php foreach ( (array) $plan['warnings'] as $warning ) : ?>
			<div class="notice notice-warning inline"><p><?php echo esc_html( (string) $warning ); ?></p></div>
		<?php endforeach; ?>

		<h2><?php esc_html_e( '3. Import', 'flexium-docs' ); ?></h2>
		<div class="fx-docs-import-run" data-fx-docs-import>
			<?php if ( (int) $docs['conflict'] > 0 ) : ?>
				<p><label><input type="checkbox" data-fx-docs-import-force> <?php esc_html_e( 'Also overwrite the docs edited on this site', 'flexium-docs' ); ?></label></p>
			<?php endif; ?>
			<p>
				<button type="button" class="button button-primary" data-fx-docs-import-start><?php esc_html_e( 'Start import', 'flexium-docs' ); ?></button>
			</p>
			<progress class="fx-docs-import-progress" max="100" value="0" hidden aria-label="<?php esc_attr_e( 'Import progress', 'flexium-docs' ); ?>"></progress>
			<p class="fx-docs-import-status" role="status" aria-live="polite"></p>
			<table class="widefat striped fx-docs-import-result" hidden>
				<caption class="screen-reader-text"><?php esc_html_e( 'Import result', 'flexium-docs' ); ?></caption>
				<tbody></tbody>
			</table>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fx-docs-import-cancel">
			<input type="hidden" name="action" value="fx_docs_import_cancel">
			<?php wp_nonce_field( 'fx_docs_import_cancel' ); ?>
			<?php submit_button( __( 'Cancel and remove the uploaded file', 'flexium-docs' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}
}

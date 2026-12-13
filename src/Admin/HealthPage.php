<?php
/**
 * Docs → Check: link and content health of the docs (D3).
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Admin;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Taxonomies;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Health\Checker;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * The findings of every doc (errors, warnings, suggestions) with filters,
 * "fix" for redirecting links, "ignore" per finding and "check now"; the
 * category findings (empty, no icon); a column in the docs list and a
 * dashboard widget with the counts. Editors may use it (capability of the
 * statistics).
 */
final class HealthPage implements Service {

	public const SLUG = 'fx-docs-health';

	/**
	 * Checker.
	 *
	 * @var Checker
	 */
	private Checker $checker;

	/**
	 * Constructor.
	 *
	 * @param Checker $checker Checker.
	 */
	public function __construct( Checker $checker ) {
		$this->checker = $checker;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 13 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'widget' ) );
		add_filter( 'manage_' . PostTypes::POST_TYPE . '_posts_columns', array( $this, 'column' ), 20 );
		add_action( 'manage_' . PostTypes::POST_TYPE . '_posts_custom_column', array( $this, 'column_value' ), 10, 2 );
		foreach ( array( 'run', 'fix', 'fixall', 'ignore', 'unignore' ) as $action ) {
			add_action( 'admin_post_fx_docs_health_' . $action, array( $this, 'action_' . $action ) );
		}
	}

	/**
	 * Severity labels.
	 *
	 * @return array<string, string>
	 */
	public static function severities(): array {
		return array(
			'error'   => __( 'Errors', 'flexium-docs' ),
			'warning' => __( 'Warnings', 'flexium-docs' ),
			'notice'  => __( 'Suggestions', 'flexium-docs' ),
		);
	}

	/**
	 * Adds the page under Docs.
	 */
	public function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::POST_TYPE,
			__( 'Check', 'flexium-docs' ),
			__( 'Check', 'flexium-docs' ),
			StatsPage::capability(),
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Admin styles on this page and the docs list.
	 *
	 * @param string $hook Page hook.
	 */
	public function enqueue( $hook ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( str_ends_with( (string) $hook, '_page_' . self::SLUG ) || ( null !== $screen && 'edit-' . PostTypes::POST_TYPE === $screen->id ) || 'index.php' === $hook ) {
			wp_enqueue_style( 'fx-docs-admin', FX_DOCS_URL . 'assets/css/admin.css', array(), FX_DOCS_VERSION );
		}
	}

	/**
	 * URL of the page.
	 *
	 * @param array<string, mixed> $args Query args.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'post_type' => PostTypes::POST_TYPE,
					'page'      => self::SLUG,
				),
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Stored findings of every checked doc (ignored ones left out).
	 *
	 * @return array<int, array{doc: WP_Post, findings: array}>
	 */
	public function rows(): array {
		$rows = array();
		$ids  = $this->checker->doc_ids();
		foreach ( array_chunk( $ids, 200 ) as $chunk ) {
			_prime_post_caches( $chunk, false, true );
			foreach ( $chunk as $id ) {
				$doc      = get_post( $id );
				$findings = Checker::stored( $id );
				if ( $doc instanceof WP_Post && array() !== $findings ) {
					$rows[] = array(
						'doc'      => $doc,
						'findings' => $findings,
					);
				}
			}
		}

		return $rows;
	}

	/**
	 * Counts per severity of the stored findings.
	 *
	 * @param array<int, array<string, mixed>> $rows rows().
	 * @return array<string, int>
	 */
	private static function counts( array $rows ): array {
		$counts = array_fill_keys( array_keys( self::severities() ), 0 );
		foreach ( $rows as $row ) {
			foreach ( $row['findings'] as $finding ) {
				if ( isset( $counts[ $finding['severity'] ] ) ) {
					++$counts[ $finding['severity'] ];
				}
			}
		}

		return $counts;
	}

	/**
	 * Renders the page.
	 */
	public function render(): void {
		if ( ! current_user_can( StatsPage::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view this page.', 'flexium-docs' ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters and notices.
		$severity = isset( $_GET['severity'] ) ? sanitize_key( wp_unslash( $_GET['severity'] ) ) : '';
		$code     = isset( $_GET['code'] ) ? sanitize_key( wp_unslash( $_GET['code'] ) ) : '';
		$done     = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		$num      = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0;
		// phpcs:enable
		$labels = Checker::labels();
		$rows   = $this->rows();
		$counts = self::counts( $rows );
		$last   = (array) get_option( Checker::LAST, array() );
		$codes  = array();
		$fixall = 0;
		foreach ( $rows as $row ) {
			foreach ( $row['findings'] as $finding ) {
				$codes[ $finding['code'] ] = ( $codes[ $finding['code'] ] ?? 0 ) + 1;
			}
			if ( array() !== array_filter( $row['findings'], static fn( array $f ): bool => ! empty( $f['fix'] ) ) ) {
				++$fixall;
			}
		}
		?>
		<div class="wrap fx-docs-admin fx-docs-health">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Check', 'flexium-docs' ); ?></h1>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fx-docs-inline">
				<?php wp_nonce_field( 'fx_docs_health_run' ); ?>
				<input type="hidden" name="action" value="fx_docs_health_run">
				<button type="submit" class="page-title-action"><?php esc_html_e( 'Check now', 'flexium-docs' ); ?></button>
			</form>
			<?php if ( $fixall > 0 ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fx-docs-inline">
					<?php wp_nonce_field( 'fx_docs_health_fixall' ); ?>
					<input type="hidden" name="action" value="fx_docs_health_fixall">
					<?php /* translators: %d: number of docs. */ ?>
					<button type="submit" class="page-title-action"><?php echo esc_html( sprintf( _n( 'Fix links and image addresses in %d doc', 'Fix links and image addresses in %d docs', $fixall, 'flexium-docs' ), $fixall ) ); ?></button>
				</form>
			<?php endif; ?>
			<hr class="wp-header-end">
			<?php
			$messages = array(
				/* translators: %d: number of docs. */
				'run'      => sprintf( __( '%d docs checked.', 'flexium-docs' ), $num ),
				/* translators: %d: number of links. */
				'fixed'    => sprintf( __( '%d links and image addresses fixed.', 'flexium-docs' ), $num ),
				/* translators: %d: number of links. */
				'fixedall' => sprintf( __( '%d links and image addresses fixed in every doc. The changed pages were also removed from the page cache.', 'flexium-docs' ), $num ),
				'ignored'  => __( 'The finding is ignored for this doc.', 'flexium-docs' ),
				'restored' => __( 'The ignored findings of the doc are shown again.', 'flexium-docs' ),
			);
			if ( isset( $messages[ $done ] ) ) {
				printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $messages[ $done ] ) );
			}
			?>
			<p class="description">
				<?php esc_html_e( 'Links to docs pages that do not exist or redirect, missing images, leftover BetterDocs shortcodes, heading order and search engine basics. Every doc is checked when it is saved and every night; nothing is fetched from the internet.', 'flexium-docs' ); ?>
				<?php if ( ! empty( $last['time'] ) ) : ?>
					<?php /* translators: %s: date and time. */ ?>
					<?php echo esc_html( sprintf( __( 'Last full check: %s.', 'flexium-docs' ), wp_date( (string) get_option( 'date_format' ) . ' H:i', (int) $last['time'] ) ) ); ?>
				<?php endif; ?>
			</p>

			<ul class="fx-docs-stats-cards fx-docs-health-cards">
				<?php foreach ( self::severities() as $key => $label ) : ?>
					<li class="fx-docs-health-<?php echo esc_attr( $key ); ?>">
						<a href="<?php echo esc_url( self::url( array( 'severity' => $key ) ) ); ?>"<?php echo $severity === $key ? ' aria-current="true"' : ''; ?>>
							<span class="fx-docs-stats-num"><?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?></span><?php echo esc_html( $label ); ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>

			<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" class="fx-docs-stats-filter">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( PostTypes::POST_TYPE ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<label><?php esc_html_e( 'Severity', 'flexium-docs' ); ?>
					<select name="severity">
						<option value=""><?php esc_html_e( 'All', 'flexium-docs' ); ?></option>
						<?php foreach ( self::severities() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"<?php selected( $severity, $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'Problem', 'flexium-docs' ); ?>
					<select name="code">
						<option value=""><?php esc_html_e( 'All', 'flexium-docs' ); ?></option>
						<?php foreach ( $labels as $key => $label ) : ?>
							<?php if ( isset( $codes[ $key ] ) ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>"<?php selected( $code, $key ); ?>><?php echo esc_html( $label[1] . ' (' . $codes[ $key ] . ')' ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
				</label>
				<?php submit_button( __( 'Filter', 'flexium-docs' ), 'secondary', '', false ); ?>
			</form>

			<?php
			$shown = 0;
			ob_start();
			foreach ( $rows as $row ) :
				$findings = array_values(
					array_filter(
						$row['findings'],
						static fn( array $f ): bool => ( '' === $severity || $f['severity'] === $severity ) && ( '' === $code || $f['code'] === $code )
					)
				);
				if ( array() === $findings ) {
					continue;
				}
				++$shown;
				$doc     = $row['doc'];
				$fixable = array() !== array_filter( $findings, static fn( array $f ): bool => ! empty( $f['fix'] ) );
				?>
				<tr>
					<td class="fx-docs-health-doc">
						<strong><a href="<?php echo esc_url( (string) get_edit_post_link( $doc->ID ) ); ?>"><?php echo esc_html( get_the_title( $doc ) ); ?></a></strong>
						<?php if ( 'publish' !== $doc->post_status ) : ?>
							<span class="fx-docs-badge"><?php echo esc_html( (string) ( get_post_status_object( $doc->post_status )->label ?? $doc->post_status ) ); ?></span>
						<?php endif; ?>
						<br><a href="<?php echo esc_url( (string) get_permalink( $doc ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'flexium-docs' ); ?></a>
						<?php if ( $fixable ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fx-docs-inline">
								<?php wp_nonce_field( 'fx_docs_health_fix' ); ?>
								<input type="hidden" name="action" value="fx_docs_health_fix">
								<input type="hidden" name="doc" value="<?php echo (int) $doc->ID; ?>">
								| <button type="submit" class="button-link"><?php esc_html_e( 'Fix links and image addresses', 'flexium-docs' ); ?></button>
							</form>
						<?php endif; ?>
						<?php if ( array() !== Checker::ignored( $doc->ID ) ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fx-docs-inline">
								<?php wp_nonce_field( 'fx_docs_health_unignore' ); ?>
								<input type="hidden" name="action" value="fx_docs_health_unignore">
								<input type="hidden" name="doc" value="<?php echo (int) $doc->ID; ?>">
								| <button type="submit" class="button-link"><?php esc_html_e( 'Show ignored', 'flexium-docs' ); ?></button>
							</form>
						<?php endif; ?>
					</td>
					<td>
						<ul class="fx-docs-health-list">
							<?php foreach ( $findings as $finding ) : ?>
								<li class="fx-docs-health-<?php echo esc_attr( $finding['severity'] ); ?>">
									<span class="fx-docs-health-sev"><?php echo esc_html( self::severities()[ $finding['severity'] ] ?? '' ); ?></span>
									<?php echo esc_html( $labels[ $finding['code'] ][1] ?? $finding['code'] ); ?>
									<?php if ( '' !== (string) ( $finding['detail'] ?? '' ) ) : ?>
										<code><?php echo esc_html( (string) $finding['detail'] ); ?></code>
									<?php endif; ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fx-docs-inline">
										<?php wp_nonce_field( 'fx_docs_health_ignore' ); ?>
										<input type="hidden" name="action" value="fx_docs_health_ignore">
										<input type="hidden" name="doc" value="<?php echo (int) $doc->ID; ?>">
										<input type="hidden" name="key" value="<?php echo esc_attr( Checker::key( $finding ) ); ?>">
										<button type="submit" class="button-link fx-docs-health-ignore"><?php esc_html_e( 'Ignore', 'flexium-docs' ); ?></button>
									</form>
								</li>
							<?php endforeach; ?>
						</ul>
					</td>
				</tr>
				<?php
			endforeach;
			$body = (string) ob_get_clean();
			?>
			<?php if ( 0 === $shown ) : ?>
				<p class="fx-docs-stats-empty"><?php echo empty( $last['time'] ) ? esc_html__( 'Not checked yet: click "Check now".', 'flexium-docs' ) : esc_html__( 'No findings. Everything looks fine.', 'flexium-docs' ); ?></p>
			<?php else : ?>
				<table class="widefat striped fx-docs-health-table">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Doc', 'flexium-docs' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Findings', 'flexium-docs' ); ?></th>
					</tr></thead>
					<tbody><?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rows escaped above. ?></tbody>
				</table>
			<?php endif; ?>

			<?php $categories = $this->checker->categories(); ?>
			<?php if ( array() !== $categories ) : ?>
				<h2><?php esc_html_e( 'Categories', 'flexium-docs' ); ?></h2>
				<ul class="fx-docs-health-list">
					<?php foreach ( $categories as $item ) : ?>
						<li class="fx-docs-health-notice">
							<a href="<?php echo esc_url( (string) get_edit_term_link( $item['term'], Taxonomies::CATEGORY ) ); ?>"><?php echo esc_html( $item['term']->name ); ?></a>:
							<?php echo esc_html( 'category_empty' === $item['code'] ? __( 'no published doc (the category is hidden on the site)', 'flexium-docs' ) : __( 'top-level category without icon', 'flexium-docs' ) ); ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Column "Check" in the docs list.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function column( $columns ): array {
		$columns                   = (array) $columns;
		$columns['fx_docs_health'] = __( 'Check', 'flexium-docs' );

		return $columns;
	}

	/**
	 * Value of the "Check" column: counts per severity.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Doc id.
	 */
	public function column_value( $column, $post_id ): void {
		if ( 'fx_docs_health' !== $column ) {
			return;
		}
		$findings = Checker::stored( (int) $post_id );
		if ( array() === $findings ) {
			echo '<span class="fx-docs-health-ok" aria-label="' . esc_attr__( 'No findings', 'flexium-docs' ) . '">✓</span>';
			return;
		}
		$counts = array();
		foreach ( $findings as $finding ) {
			$counts[ $finding['severity'] ] = ( $counts[ $finding['severity'] ] ?? 0 ) + 1;
		}
		foreach ( self::severities() as $key => $label ) {
			if ( ! empty( $counts[ $key ] ) ) {
				printf( '<span class="fx-docs-health-pill fx-docs-health-%1$s" title="%2$s">%3$d<span class="screen-reader-text"> %2$s</span></span> ', esc_attr( $key ), esc_attr( $label ), (int) $counts[ $key ] );
			}
		}
	}

	/**
	 * Dashboard widget with the counts.
	 */
	public function widget(): void {
		if ( current_user_can( StatsPage::capability() ) ) {
			wp_add_dashboard_widget( 'fx_docs_health', __( 'Docs check', 'flexium-docs' ), array( $this, 'render_widget' ) );
		}
	}

	/**
	 * Body of the dashboard widget.
	 */
	public function render_widget(): void {
		$counts = self::counts( $this->rows() );
		echo '<ul class="fx-docs-health-widget">';
		foreach ( self::severities() as $key => $label ) {
			printf( '<li class="fx-docs-health-%1$s"><a href="%2$s"><strong>%3$s</strong> %4$s</a></li>', esc_attr( $key ), esc_url( self::url( array( 'severity' => $key ) ) ), esc_html( number_format_i18n( $counts[ $key ] ) ), esc_html( $label ) );
		}
		echo '</ul>';
	}

	/**
	 * Capability check of the actions (the nonce is checked by each action).
	 */
	private function guard(): void {
		if ( ! current_user_can( StatsPage::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view this page.', 'flexium-docs' ), 403 );
		}
	}

	/**
	 * The doc of an action (must be ours and editable).
	 */
	private function posted_doc(): WP_Post {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by the caller.
		$doc = get_post( isset( $_POST['doc'] ) ? absint( $_POST['doc'] ) : 0 );
		if ( ! $doc instanceof WP_Post || PostTypes::POST_TYPE !== $doc->post_type || ! current_user_can( 'edit_post', $doc->ID ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to edit this doc.', 'flexium-docs' ), 403 );
		}

		return $doc;
	}

	/**
	 * "Check now".
	 */
	public function action_run(): void {
		$this->guard();
		check_admin_referer( 'fx_docs_health_run' );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long admin task.
		}
		$totals = $this->checker->run_all();
		wp_safe_redirect(
			self::url(
				array(
					'done' => 'run',
					'n'    => $totals['docs'],
				)
			)
		);
		exit;
	}

	/**
	 * Fixes the redirecting links of a doc.
	 */
	public function action_fix(): void {
		$this->guard();
		check_admin_referer( 'fx_docs_health_fix' );
		$count = $this->checker->fix( $this->posted_doc() );
		wp_safe_redirect(
			self::url(
				array(
					'done' => 'fixed',
					'n'    => $count,
				)
			)
		);
		exit;
	}

	/**
	 * Fixes the redirecting links and relative images of every doc the user
	 * may edit.
	 */
	public function action_fixall(): void {
		$this->guard();
		check_admin_referer( 'fx_docs_health_fixall' );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long admin task.
		}
		$count = 0;
		foreach ( $this->checker->doc_ids() as $id ) {
			$fixable = array() !== array_filter( Checker::stored( $id ), static fn( array $f ): bool => ! empty( $f['fix'] ) );
			$doc     = $fixable ? get_post( $id ) : null;
			if ( $doc instanceof WP_Post && current_user_can( 'edit_post', $doc->ID ) ) {
				$count += $this->checker->fix( $doc );
			}
		}
		wp_safe_redirect(
			self::url(
				array(
					'done' => 'fixedall',
					'n'    => $count,
				)
			)
		);
		exit;
	}

	/**
	 * Ignores one finding of a doc.
	 */
	public function action_ignore(): void {
		$this->guard();
		check_admin_referer( 'fx_docs_health_ignore' );
		$doc     = $this->posted_doc();
		$key     = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$ignored = Checker::ignored( $doc->ID );
		if ( '' !== $key && ! in_array( $key, $ignored, true ) ) {
			$ignored[] = $key;
			update_post_meta( $doc->ID, Checker::IGNORED, array_values( $ignored ) );
		}
		wp_safe_redirect( self::url( array( 'done' => 'ignored' ) ) );
		exit;
	}

	/**
	 * Shows the ignored findings of a doc again.
	 */
	public function action_unignore(): void {
		$this->guard();
		check_admin_referer( 'fx_docs_health_unignore' );
		delete_post_meta( $this->posted_doc()->ID, Checker::IGNORED );
		wp_safe_redirect( self::url( array( 'done' => 'restored' ) ) );
		exit;
	}
}

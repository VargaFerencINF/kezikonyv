<?php
/**
 * Docs → Statistics admin page.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Admin;

use Flexium\Docs\Analytics\Stats;
use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Contracts\Service;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Views, helpful votes (with the visitors' messages), top and zero-result
 * searches for a date range and KB, each table exportable as CSV.
 * Capability: `edit_others_docs` (editors), filter `fx_docs_stats_capability`.
 */
final class StatsPage implements Service {

	public const SLUG = 'fx-docs-stats';

	/**
	 * Reports that can be exported.
	 */
	private const REPORTS = array( 'docs', 'feedback', 'messages', 'searches', 'zero' );

	/**
	 * Relations resolver.
	 *
	 * @var Relations
	 */
	private Relations $relations;

	/**
	 * Constructor.
	 *
	 * @param Relations $relations Relations resolver.
	 */
	public function __construct( Relations $relations ) {
		$this->relations = $relations;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_fx_docs_stats_csv', array( $this, 'csv' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Capability needed to see the statistics.
	 */
	public static function capability(): string {
		/**
		 * Filters the capability of the docs statistics page and its CSV export.
		 *
		 * @param string $capability Default edit_others_docs (editors and admins).
		 */
		return (string) apply_filters( 'fx_docs_stats_capability', 'edit_others_docs' );
	}

	/**
	 * Adds the page under Docs.
	 */
	public function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::POST_TYPE,
			__( 'Docs statistics', 'flexium-docs' ),
			__( 'Statistics', 'flexium-docs' ),
			self::capability(),
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Admin stylesheet on this page.
	 *
	 * @param string $hook Page hook.
	 */
	public function enqueue( $hook ): void {
		if ( str_ends_with( (string) $hook, '_page_' . self::SLUG ) ) {
			wp_enqueue_style( 'fx-docs-admin', FX_DOCS_URL . 'assets/css/admin.css', array(), FX_DOCS_VERSION );
		}
	}

	/**
	 * Stats object from the request (GET from, to, kb).
	 */
	private function stats(): Stats {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only report filters.
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		$kb   = isset( $_GET['kb'] ) ? absint( $_GET['kb'] ) : 0;
		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 0;
		// phpcs:enable
		if ( $days > 0 ) {
			$from = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
			$to   = gmdate( 'Y-m-d' );
		}

		return new Stats( $from, $to, $kb );
	}

	/**
	 * Renders the page.
	 */
	public function render(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view this page.', 'flexium-docs' ), 403 );
		}

		$stats   = $this->stats();
		$range   = $stats->range();
		$summary = $stats->summary();
		$base    = admin_url( 'edit.php?post_type=' . PostTypes::POST_TYPE . '&page=' . self::SLUG );
		$kbs     = $this->relations->knowledge_bases();
		?>
		<div class="wrap fx-docs-admin fx-docs-stats">
			<h1><?php esc_html_e( 'Docs statistics', 'flexium-docs' ); ?></h1>

			<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" class="fx-docs-stats-filter">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( PostTypes::POST_TYPE ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<label><?php esc_html_e( 'From', 'flexium-docs' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $range['from'] ); ?>"></label>
				<label><?php esc_html_e( 'To', 'flexium-docs' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $range['to'] ); ?>"></label>
				<label><?php esc_html_e( 'Knowledge base', 'flexium-docs' ); ?>
					<select name="kb">
						<option value="0"><?php esc_html_e( 'All', 'flexium-docs' ); ?></option>
						<?php foreach ( $kbs as $kb ) : ?>
							<option value="<?php echo (int) $kb->term_id; ?>"<?php selected( $range['kb'], $kb->term_id ); ?>><?php echo esc_html( $kb->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<?php submit_button( __( 'Filter', 'flexium-docs' ), 'secondary', '', false ); ?>
				<span class="fx-docs-stats-presets">
					<?php foreach ( array( 7, 30, 90, 365 ) as $days ) : ?>
						<a href="
						<?php
						echo esc_url(
							add_query_arg(
								array(
									'days' => $days,
									'kb'   => $range['kb'],
								),
								$base
							)
						);
						?>
									">
							<?php
							/* translators: %d: number of days. */
							echo esc_html( sprintf( _n( 'Last %d day', 'Last %d days', $days, 'flexium-docs' ), $days ) );
							?>
						</a>
					<?php endforeach; ?>
				</span>
			</form>

			<ul class="fx-docs-stats-cards">
				<li><span class="fx-docs-stats-num"><?php echo esc_html( number_format_i18n( $summary['views'] ) ); ?></span><?php esc_html_e( 'Doc views', 'flexium-docs' ); ?></li>
				<li><span class="fx-docs-stats-num"><?php echo esc_html( null !== $summary['helpful'] ? $summary['helpful'] . '%' : '–' ); ?></span>
					<?php
					/* translators: %s: number of votes. */
					echo esc_html( sprintf( __( 'Found it helpful (%s votes)', 'flexium-docs' ), number_format_i18n( $summary['votes'] ) ) );
					?>
				</li>
				<li><span class="fx-docs-stats-num"><?php echo esc_html( number_format_i18n( $summary['searches'] ) ); ?></span><?php esc_html_e( 'Searches', 'flexium-docs' ); ?></li>
				<li><span class="fx-docs-stats-num"><?php echo esc_html( number_format_i18n( $summary['zero'] ) ); ?></span><?php esc_html_e( 'Searches without results', 'flexium-docs' ); ?></li>
			</ul>

			<?php $this->chart( $stats->daily_views() ); ?>

			<div class="fx-docs-stats-grid">
				<?php
				$this->table(
					__( 'Most viewed docs', 'flexium-docs' ),
					'docs',
					array( __( 'Doc', 'flexium-docs' ), __( 'Views', 'flexium-docs' ), __( 'Helpful', 'flexium-docs' ) ),
					array_map(
						fn( array $row ): array => array(
							$this->doc_link( $row['post'] ),
							esc_html( number_format_i18n( $row['views'] ) ),
							esc_html( null !== $row['helpful'] ? $row['helpful'] . '% (' . $row['votes'] . ')' : '–' ),
						),
						$stats->top_docs( 20 )
					),
					$range
				);

				$this->table(
					__( 'Docs rated "not helpful"', 'flexium-docs' ),
					'feedback',
					array( __( 'Doc', 'flexium-docs' ), __( 'No', 'flexium-docs' ), __( 'Yes', 'flexium-docs' ), __( 'Helpful', 'flexium-docs' ), __( 'Messages', 'flexium-docs' ) ),
					array_map(
						fn( array $row ): array => array(
							$this->doc_link( $row['post'] ),
							esc_html( (string) $row['no'] ),
							esc_html( (string) $row['yes'] ),
							esc_html( $row['helpful'] . '%' ),
							esc_html( (string) $row['messages'] ),
						),
						array_values( array_filter( $stats->feedback_docs( 20 ), static fn( array $row ): bool => $row['no'] > 0 ) )
					),
					$range
				);

				$this->table(
					__( 'Searches without results', 'flexium-docs' ),
					'zero',
					array( __( 'Search', 'flexium-docs' ), __( 'Knowledge base', 'flexium-docs' ), __( 'Times', 'flexium-docs' ) ),
					array_map(
						fn( array $row ): array => array(
							'<code>' . esc_html( $row['query'] ) . '</code>',
							esc_html( $this->kb_name( $row['kb_id'] ) ),
							esc_html( number_format_i18n( $row['searches'] ) ),
						),
						$stats->searches( true, 20 )
					),
					$range,
					__( 'Write a doc for these, or add the words to an existing one. Work list with actions: Docs → Search.', 'flexium-docs' )
				);

				$this->table(
					__( 'Top searches', 'flexium-docs' ),
					'searches',
					array( __( 'Search', 'flexium-docs' ), __( 'Knowledge base', 'flexium-docs' ), __( 'Times', 'flexium-docs' ), __( 'Results', 'flexium-docs' ) ),
					array_map(
						fn( array $row ): array => array(
							'<code>' . esc_html( $row['query'] ) . '</code>',
							esc_html( $this->kb_name( $row['kb_id'] ) ),
							esc_html( number_format_i18n( $row['searches'] ) ),
							esc_html( number_format_i18n( $row['results'] ) ),
						),
						$stats->searches( false, 20 )
					),
					$range
				);
				?>
			</div>

			<?php
			$this->table(
				__( 'Messages from "not helpful" votes', 'flexium-docs' ),
				'messages',
				array( __( 'Date', 'flexium-docs' ), __( 'Doc', 'flexium-docs' ), __( 'Vote', 'flexium-docs' ), __( 'Message', 'flexium-docs' ) ),
				array_map(
					fn( array $row ): array => array(
						esc_html( mysql2date( (string) get_option( 'date_format' ), get_date_from_gmt( $row['date'] ) ) ),
						$this->doc_link( $row['post'] ),
						esc_html( $row['vote'] ? __( 'Yes', 'flexium-docs' ) : __( 'No', 'flexium-docs' ) ),
						esc_html( $row['message'] ),
					),
					$stats->messages( 50 )
				),
				$range
			);
			?>
			<p class="description"><?php esc_html_e( 'Views are counted after the page has loaded, once per browser tab session; bots and logged-in editors are not counted (settings). Votes and searches are stored without visitor data.', 'flexium-docs' ); ?></p>
		</div>
		<?php
	}

	/**
	 * One report table with its CSV link.
	 *
	 * @param string                         $title  Title.
	 * @param string                         $report Report key (CSV).
	 * @param string[]                       $heads  Column headings.
	 * @param array<int, array<int, string>> $rows Rows of escaped HTML cells.
	 * @param array<string, mixed>           $range  Range.
	 * @param string                         $note   Optional description.
	 */
	private function table( string $title, string $report, array $heads, array $rows, array $range, string $note = '' ): void {
		$csv = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'fx_docs_stats_csv',
					'report' => $report,
					'from'   => $range['from'],
					'to'     => $range['to'],
					'kb'     => $range['kb'],
				),
				admin_url( 'admin-post.php' )
			),
			'fx_docs_stats_csv'
		);
		$id  = 'fx-docs-stats-' . $report;
		?>
		<section class="fx-docs-stats-box" aria-labelledby="<?php echo esc_attr( $id ); ?>">
			<header>
				<h2 id="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></h2>
				<a class="button button-small" href="<?php echo esc_url( $csv ); ?>"><?php esc_html_e( 'CSV export', 'flexium-docs' ); ?><span class="screen-reader-text">: <?php echo esc_html( $title ); ?></span></a>
			</header>
			<?php if ( '' !== $note ) : ?>
				<p class="description"><?php echo esc_html( $note ); ?></p>
			<?php endif; ?>
			<?php if ( array() === $rows ) : ?>
				<p class="fx-docs-stats-empty"><?php esc_html_e( 'No data in this period.', 'flexium-docs' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr>
						<?php foreach ( $heads as $i => $head ) : ?>
							<th scope="col"<?php echo $i > 0 && 'messages' !== $report ? ' class="num"' : ''; ?>><?php echo esc_html( $head ); ?></th>
						<?php endforeach; ?>
					</tr></thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<?php foreach ( $row as $i => $cell ) : ?>
									<td<?php echo $i > 0 && 'messages' !== $report ? ' class="num"' : ''; ?>><?php echo wp_kses_post( $cell ); ?></td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Bar chart of the daily views (SVG) with a table for screen readers.
	 *
	 * @param array<string, int> $days Y-m-d => views.
	 */
	private function chart( array $days ): void {
		if ( count( $days ) < 2 ) {
			return;
		}
		$max   = max( 1, max( $days ) );
		$width = 100 / count( $days );
		?>
		<figure class="fx-docs-stats-chart">
			<figcaption><?php esc_html_e( 'Views per day', 'flexium-docs' ); ?></figcaption>
			<svg viewBox="0 0 100 40" preserveAspectRatio="none" aria-hidden="true" focusable="false">
				<?php
				$i = 0;
				foreach ( $days as $day => $views ) {
					$h = 40 * $views / $max;
					printf(
						'<rect x="%1$.3f" y="%2$.3f" width="%3$.3f" height="%4$.3f"><title>%5$s: %6$d</title></rect>',
						(float) ( $i * $width + $width * 0.1 ),
						(float) ( 40 - $h ),
						(float) ( $width * 0.8 ),
						(float) $h,
						esc_html( $day ),
						(int) $views
					);
					++$i;
				}
				?>
			</svg>
			<details class="fx-docs-stats-chart-data">
				<summary><?php esc_html_e( 'Data table', 'flexium-docs' ); ?></summary>
				<table class="widefat striped">
					<thead><tr><th scope="col"><?php esc_html_e( 'Date', 'flexium-docs' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Views', 'flexium-docs' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $days as $day => $views ) : ?>
							<tr><td><?php echo esc_html( $day ); ?></td><td class="num"><?php echo esc_html( number_format_i18n( $views ) ); ?></td></tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</details>
		</figure>
		<?php
	}

	/**
	 * Doc title linked to the editor (or the doc when not editable).
	 *
	 * @param WP_Post $post Doc.
	 */
	private function doc_link( WP_Post $post ): string {
		$edit = get_edit_post_link( $post->ID, 'raw' );
		$url  = is_string( $edit ) && '' !== $edit ? $edit : (string) get_permalink( $post );

		return '<a href="' . esc_url( $url ) . '">' . esc_html( get_the_title( $post ) ) . '</a> <a class="fx-docs-stats-view" href="' . esc_url( (string) get_permalink( $post ) ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: doc title. */ __( 'View %s', 'flexium-docs' ), get_the_title( $post ) ) ) . '">↗</a>';
	}

	/**
	 * KB name by id ('' = all).
	 *
	 * @param int $kb_id KB id.
	 */
	private function kb_name( int $kb_id ): string {
		if ( 0 === $kb_id ) {
			return __( 'All', 'flexium-docs' );
		}
		$term = get_term( $kb_id, \Flexium\Docs\Content\Taxonomies::KB );

		return $term instanceof WP_Term ? $term->name : '#' . $kb_id;
	}

	/**
	 * CSV export (admin-post.php?action=fx_docs_stats_csv).
	 */
	public function csv(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to export these statistics.', 'flexium-docs' ), 403 );
		}
		check_admin_referer( 'fx_docs_stats_csv' );

		$report = isset( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : '';
		if ( ! in_array( $report, self::REPORTS, true ) ) {
			wp_die( esc_html__( 'Unknown report.', 'flexium-docs' ), 400 );
		}

		$stats = $this->stats();
		$range = $stats->range();
		$rows  = $this->csv_rows( $stats, $report );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'fx-docs-' . $report . '-' . $range['from'] . '-' . $range['to'] . '.csv' ) . '"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM for spreadsheet apps.
		foreach ( $rows as $row ) {
			fputcsv( $out, array_map( array( self::class, 'csv_cell' ), $row ), ';' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming the download.
		exit;
	}

	/**
	 * Rows (with a header row) of a CSV report. Public for tests.
	 *
	 * @param Stats  $stats  Report source.
	 * @param string $report Report key.
	 * @return array<int, array<int, string|int>>
	 */
	public function csv_rows( Stats $stats, string $report ): array {
		switch ( $report ) {
			case 'docs':
				$rows = array( array( 'doc_id', 'title', 'url', 'views', 'votes', 'helpful_percent' ) );
				foreach ( $stats->top_docs( 1000 ) as $row ) {
					$rows[] = array( $row['post']->ID, get_the_title( $row['post'] ), (string) get_permalink( $row['post'] ), $row['views'], $row['votes'], null !== $row['helpful'] ? $row['helpful'] : '' );
				}
				return $rows;
			case 'feedback':
				$rows = array( array( 'doc_id', 'title', 'url', 'votes', 'yes', 'no', 'helpful_percent', 'messages' ) );
				foreach ( $stats->feedback_docs( 1000 ) as $row ) {
					$rows[] = array( $row['post']->ID, get_the_title( $row['post'] ), (string) get_permalink( $row['post'] ), $row['votes'], $row['yes'], $row['no'], $row['helpful'], $row['messages'] );
				}
				return $rows;
			case 'messages':
				$rows = array( array( 'date_utc', 'doc_id', 'title', 'vote', 'message' ) );
				foreach ( $stats->messages( 5000 ) as $row ) {
					$rows[] = array( $row['date'], $row['post']->ID, get_the_title( $row['post'] ), $row['vote'] ? 'yes' : 'no', $row['message'] );
				}
				return $rows;
			default:
				$rows = array( array( 'search', 'knowledge base', 'searches', 'results' ) );
				foreach ( $stats->searches( 'zero' === $report, 5000 ) as $row ) {
					$rows[] = array( $row['query'], $this->kb_name( $row['kb_id'] ), $row['searches'], $row['results'] );
				}
				return $rows;
		}
	}

	/**
	 * Neutralizes spreadsheet formulas (CSV injection) in visitor text.
	 *
	 * @param string|int $value Cell.
	 * @return string|int
	 */
	public static function csv_cell( $value ) {
		if ( is_string( $value ) && '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}

		return $value;
	}
}
